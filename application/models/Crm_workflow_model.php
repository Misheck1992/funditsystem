<?php
defined('BASEPATH') OR exit('No direct script access allowed');
require_once APPPATH . 'libraries/Crm_rule_exception.php';

// Lead workflow transitions. Each is one guarded update inside a transaction; applications follow the lead.
class Crm_workflow_model extends CI_Model
{
    public function __construct()
    {
        parent::__construct();
        $this->load->model('Crm_lead_model');
    }

    // The one place that records a lead event: crm_lead_events row plus the audit log.
    // Throws when the audit write fails so the surrounding transaction rolls back.
    public function record_event($lead_id, $action, $from, $to, $comment, $actor_type, $actor_id, $application_id = null)
    {
        $lead = $this->db->select('reference')->where('id', (int) $lead_id)->get('crm_leads')->row();
        $this->db->insert('crm_lead_events', array(
            'lead_id' => (int) $lead_id, 'application_id' => $application_id, 'action' => $action,
            'from_status' => $from, 'to_status' => $to, 'comment' => $comment,
            'actor_type' => $actor_type, 'actor_id' => (int) $actor_id, 'created_at' => date('Y-m-d H:i:s'),
        ));
        $ok = log_activity(array(
            'user_id' => (int) $actor_id,
            'activity' => 'CRM lead ' . ($lead ? $lead->reference : $lead_id) . ': ' . $action,
            'activity_cate' => 'crm_' . $action,
            'old_data' => json_encode(array('status' => $from)),
            'new_data' => json_encode(array('status' => $to, 'comment' => $comment)),
        ));
        if ($ok === false) throw new Crm_rule_exception('The action could not be audited, so nothing was saved.');
    }

    private function visible_lead($lead_id)
    {
        $lead = $this->Crm_lead_model->get($lead_id);
        if (!$lead) throw new Crm_rule_exception('Lead not found.');
        return $lead;
    }

    private function require_text($text, $message)
    {
        $text = trim((string) $text);
        if ($text === '') throw new Crm_rule_exception($message);
        return $text;
    }

    // Guarded status change on the lead; $extra holds the audit columns. Exactly one row must change.
    private function move_lead($lead_id, array $from, $to, array $extra)
    {
        $this->db->where('id', (int) $lead_id)->where_in('status', $from)
            ->update('crm_leads', array('status' => $to, 'updated_at' => date('Y-m-d H:i:s')) + $extra);
        if ($this->db->affected_rows() !== 1) throw new Crm_rule_exception('This lead has already been actioned or changed. Refresh and try again.');
    }

    private function move_applications($lead_id, array $from, $to)
    {
        $this->db->where('lead_id', (int) $lead_id)->where_in('status', $from)
            ->update('crm_loan_applications', array('status' => $to, 'updated_at' => date('Y-m-d H:i:s')));
    }

    private function assert_status($lead, array $allowed, $message)
    {
        if (!in_array($lead->status, $allowed, true)) throw new Crm_rule_exception($message);
    }

    // Open business leads that name this lead as their linked individual.
    private function open_linked($lead_id)
    {
        return $this->db->where('linked_lead_id', (int) $lead_id)->where_in('status', array('draft', 'submitted', 'sent_back'))
            ->get('crm_leads')->result();
    }

    private function resolve_links($lead, $unlink_confirmed, $actor_id)
    {
        $linked = $this->open_linked($lead->id);
        if (!$linked) return;
        if (!$unlink_confirmed) {
            throw new Crm_rule_exception('Business lead ' . $linked[0]->reference . ' is linked to this lead. Confirm to unlink it first.');
        }
        foreach ($linked as $biz) {
            $this->db->where('id', (int) $biz->id)->update('crm_leads', array('linked_lead_id' => null, 'updated_at' => date('Y-m-d H:i:s')));
            $this->record_event($biz->id, 'saved', $biz->status, $biz->status, 'Unlinked from lead ' . $lead->reference, 'staff', $actor_id);
        }
    }

    public function submit($lead_id, $actor_id, $actor_type = 'staff')
    {
        $lead = $this->visible_lead($lead_id);
        if ($lead->status === 'submitted') throw new Crm_rule_exception('This lead is already submitted.');
        $this->assert_status($lead, array('draft', 'sent_back'), 'This lead can no longer be submitted.');
        $this->Crm_lead_model->atomic(function () use ($lead, $actor_id, $actor_type) {
            $check = $this->Crm_lead_model->refresh_completeness($lead->id);
            $missing = $check['missing'];
            $apps = $this->db->where('lead_id', (int) $lead->id)->where('status !=', 'deleted')->count_all_results('crm_loan_applications');
            // Registering an off-taker asks for no loan of its own.
            if (!$apps && $this->Crm_lead_model->registers_off_taker($lead->id)) $apps = 1;
            if ($check['completeness'] < 100 || !$apps) {
                if (!$apps) $missing['application'] = 'At least one loan application';
                throw new Crm_rule_exception('Complete the missing items before submitting.', array('missing' => $missing));
            }
            $now = date('Y-m-d H:i:s');
            $this->move_lead($lead->id, array('draft', 'sent_back'), 'submitted', array('submitted_at' => $now));
            $this->move_applications($lead->id, array('draft', 'sent_back'), 'submitted');
            $this->record_event($lead->id, $lead->status === 'sent_back' ? 'resubmitted' : 'submitted', $lead->status, 'submitted', null, $actor_type, $actor_id);
        });
    }

    public function send_back($lead_id, $comment, $actor_id)
    {
        $lead = $this->visible_lead($lead_id);
        $comment = $this->require_text($comment, 'A comment is required to send a lead back.');
        $this->assert_status($lead, array('submitted'), 'Only a submitted lead can be sent back.');
        $this->Crm_lead_model->atomic(function () use ($lead, $comment, $actor_id) {
            $this->move_lead($lead->id, array('submitted'), 'sent_back', array(
                'sent_back_at' => date('Y-m-d H:i:s'), 'sent_back_by' => (int) $actor_id, 'sent_back_reason' => $comment,
            ));
            $this->move_applications($lead->id, array('submitted'), 'sent_back');
            $this->record_event($lead->id, 'sent_back', 'submitted', 'sent_back', $comment, 'staff', $actor_id);
        });
    }

    public function reject($lead_id, $reason, $actor_id, $unlink_confirmed = false)
    {
        $lead = $this->visible_lead($lead_id);
        $reason = $this->require_text($reason, 'A reason is required to reject a lead.');
        $this->assert_status($lead, array('submitted'), 'Only a submitted lead can be rejected.');
        $this->Crm_lead_model->atomic(function () use ($lead, $reason, $actor_id, $unlink_confirmed) {
            $this->move_lead($lead->id, array('submitted'), 'rejected', array(
                'decided_at' => date('Y-m-d H:i:s'), 'decided_by' => (int) $actor_id, 'reject_reason' => $reason,
            ));
            $this->resolve_links($lead, $unlink_confirmed, $actor_id);
            $this->move_applications($lead->id, array('submitted'), 'rejected');
            $this->record_event($lead->id, 'rejected', 'submitted', 'rejected', $reason, 'staff', $actor_id);
        });
    }

    public function delete($lead_id, $reason, $actor_id, $unlink_confirmed = false)
    {
        $lead = $this->visible_lead($lead_id);
        $reason = $this->require_text($reason, 'A reason is required to delete a lead.');
        $this->assert_status($lead, array('draft', 'sent_back', 'submitted'), 'This lead can no longer be deleted.');
        $this->Crm_lead_model->atomic(function () use ($lead, $reason, $actor_id, $unlink_confirmed) {
            $this->move_lead($lead->id, array('draft', 'sent_back', 'submitted'), 'deleted', array(
                'deleted_at' => date('Y-m-d H:i:s'), 'deleted_by' => (int) $actor_id, 'delete_reason' => $reason,
            ));
            $this->resolve_links($lead, $unlink_confirmed, $actor_id);
            $this->move_applications($lead->id, array('draft', 'sent_back', 'submitted'), 'deleted');
            $this->record_event($lead->id, 'deleted', $lead->status, 'deleted', $reason, 'staff', $actor_id);
        });
    }
}
