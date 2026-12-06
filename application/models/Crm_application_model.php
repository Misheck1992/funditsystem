<?php
defined('BASEPATH') OR exit('No direct script access allowed');
require_once APPPATH . 'libraries/Crm_rule_exception.php';

// Loan applications staged on a lead. Nothing here touches the live loan tables.
class Crm_application_model extends CI_Model
{
    const FIELDS = array(
        'loan_product_id', 'amount', 'months', 'interest', 'currency', 'loan_date', 'narration',
        'processing_fee', 'off_taker', 'off_taker_lead_id', 'crb_search', 'pacra_search', 'previous_facilities', 'past_loans_comment', 'security_notes',
        'bank_statement_notes', 'about_transaction', 'risk_analysis',
    );
    const STATUSES = array('submitted', 'approved', 'rejected', 'sent_back');
    const OPEN = array('draft', 'submitted', 'sent_back');

    public function __construct()
    {
        parent::__construct();
        $this->load->model('Crm_lead_model');
    }

    private function editable_lead($lead_id)
    {
        $lead = $this->Crm_lead_model->get($lead_id);
        if (!$lead) throw new Crm_rule_exception('Lead not found.');
        $this->Crm_lead_model->assert_editable($lead);
        return $lead;
    }

    // Same limit columns as Api::apply_loan; a NULL limit means that bound is not checked.
    private function assert_within_product($values)
    {
        if (empty($values['loan_product_id'])) return;
        $product = $this->db->where('loan_product_id', (int) $values['loan_product_id'])->get('loan_products')->row();
        if (!$product) throw new Crm_rule_exception('Loan product not found.');
        $min = $product->minimum_principal;
        $max = $product->maximum_principal;
        if (isset($values['amount']) && $values['amount'] !== '') {
            $amount = (float) $values['amount'];
            if (($min !== null && $amount < (float) $min) || ($max !== null && $amount > (float) $max)) {
                throw new Crm_rule_exception('Amount must be between ' . ($min !== null ? number_format((float) $min, 2) : 'any') . ' and ' . ($max !== null ? number_format((float) $max, 2) : 'any'));
            }
        }
        $imin = $product->interest_min;
        $imax = $product->interest_max;
        if (isset($values['interest']) && $values['interest'] !== '') {
            $interest = (float) $values['interest'];
            if (($imin !== null && $interest < (float) $imin) || ($imax !== null && $interest > (float) $imax)) {
                throw new Crm_rule_exception('Interest must be between ' . ($imin !== null ? $imin . '%' : 'any') . ' and ' . ($imax !== null ? $imax . '%' : 'any'));
            }
        }
    }

    // As the admin's corporate loan form (Loan.php): an off-taker only on a business loan, and it is the id of an
    // approved corporate customer of the off_taker category.
    private function assert_off_taker($lead, $off_taker)
    {
        if ($lead->customer_type !== 'business') throw new Crm_rule_exception('An off-taker applies to business loans only.');
        $v = trim((string) $off_taker);
        $ok = ctype_digit($v) && $this->db->where(array('id' => (int) $v, 'category' => 'off_taker', 'approval_status' => 'Approved'))->count_all_results('corporate_customers') === 1;
        if (!$ok) throw new Crm_rule_exception('Choose an approved off-taker from the list.');
    }

    // An off-taker registered with the loan: a business lead of category Off-taker that the user can see, still open.
    private function assert_off_taker_lead($lead, $value)
    {
        if ($lead->customer_type !== 'business') throw new Crm_rule_exception('An off-taker applies to business loans only.');
        $id = ctype_digit(trim((string) $value)) ? (int) $value : 0;
        $other = $id && $id !== (int) $lead->id ? $this->db->where('id', $id)->get('crm_leads')->row() : null;
        $ok = $other && $other->customer_type === 'business' && !in_array($other->status, array('deleted', 'rejected'), true)
            && $this->Crm_lead_model->registers_off_taker($id) && $this->Crm_lead_model->can_access($other);
        if (!$ok) throw new Crm_rule_exception('The off-taker registration was not found. Register the off-taker again, or choose an approved one.');
        return $id;
    }

    // Loan terms are checked whenever they are given (approval divides by months), with or without a product.
    private function assert_loan_values(array $clean)
    {
        $given = function ($k) use ($clean) { return isset($clean[$k]) && $clean[$k] !== null; };
        if ($given('amount') && (!is_numeric($clean['amount']) || (float) $clean['amount'] <= 0)) {
            throw new Crm_rule_exception('Amount must be a number greater than zero.');
        }
        if ($given('months') && (!preg_match('/^\d+$/', (string) $clean['months']) || (int) $clean['months'] <= 0)) {
            throw new Crm_rule_exception('Months must be a whole number greater than zero.');
        }
        if ($given('interest') && (!is_numeric($clean['interest']) || (float) $clean['interest'] < 0)) {
            throw new Crm_rule_exception('Interest must be a number of zero or more.');
        }
    }

    public function save_application($lead_id, array $data, $application_id, $actor_id)
    {
        $actor_id = (int) $actor_id;
        // A retry of a create (same client_ref, no application id) returns the application it already made,
        // even after the lead was submitted, so a tablet resending after a lost reply is not refused.
        $retry_ref = !$application_id && isset($data['client_ref']) && $data['client_ref'] !== '' ? (string) $data['client_ref'] : null;
        if ($retry_ref !== null) {
            $dup = $this->db->where('client_ref', $retry_ref)->get('crm_loan_applications')->row();
            if ($dup) {
                $lead = $this->Crm_lead_model->get($lead_id);
                if (!$lead) throw new Crm_rule_exception('Lead not found.');
                if ((int) $dup->lead_id !== (int) $lead->id) throw new Crm_rule_exception('That client reference is already used.');
                return (int) $dup->id;
            }
        }
        $lead = $this->editable_lead($lead_id);
        $clean = array();
        foreach (self::FIELDS as $f) {
            if (!array_key_exists($f, $data)) continue;
            $v = is_string($data[$f]) ? trim($data[$f]) : $data[$f];
            $clean[$f] = $v === '' ? null : $v;
        }
        $this->assert_loan_values($clean);
        $clean = $this->Crm_lead_model->formats()->application($clean);
        // An approved off-taker, or one being registered with the loan (its own lead): one or the other, never both.
        if (isset($clean['off_taker']) && $clean['off_taker'] !== null) {
            $this->assert_off_taker($lead, $clean['off_taker']);
            $clean['off_taker_lead_id'] = null;
        } elseif (isset($clean['off_taker_lead_id']) && $clean['off_taker_lead_id'] !== null) {
            $clean['off_taker_lead_id'] = $this->assert_off_taker_lead($lead, $clean['off_taker_lead_id']);
            $clean['off_taker'] = null;
        }
        $client_ref = isset($data['client_ref']) && $data['client_ref'] !== '' ? (string) $data['client_ref'] : null;
        $existing = null;
        if ($application_id) {
            $existing = $this->db->where('id', (int) $application_id)->where('lead_id', (int) $lead->id)->get('crm_loan_applications')->row();
            if (!$existing) throw new Crm_rule_exception('Application not found.');
            if (!in_array($existing->status, Crm_lead_model::EDITABLE, true)) throw new Crm_rule_exception('This application can no longer be edited.');
        } elseif ($client_ref !== null) {
            $dup = $this->db->where('client_ref', $client_ref)->get('crm_loan_applications')->row();
            if ($dup) {
                if ((int) $dup->lead_id !== (int) $lead->id) throw new Crm_rule_exception('That client reference is already used.');
                return (int) $dup->id;
            }
        }
        $this->assert_within_product($clean + ($existing ? (array) $existing : array()));
        return $this->Crm_lead_model->atomic(function () use ($lead, $clean, $existing, $client_ref, $actor_id) {
            $now = date('Y-m-d H:i:s');
            if ($existing) {
                $id = (int) $existing->id;
                $this->db->where('id', $id)->update('crm_loan_applications', $clean + array('updated_at' => $now));
            } else {
                $this->db->insert('crm_loan_applications', $clean + array(
                    'lead_id' => (int) $lead->id, 'reference' => $this->Crm_lead_model->next_reference('LA'),
                    'client_ref' => $client_ref, 'status' => 'draft', 'created_at' => $now, 'updated_at' => $now,
                ));
                $id = (int) $this->db->insert_id();
            }
            $this->db->where('id', $lead->id)->update('crm_leads', array('updated_at' => $now));
            $this->Crm_lead_model->record_event($lead->id, 'saved', $actor_id, $lead->status, $lead->status, null, $id);
            $this->Crm_lead_model->refresh_completeness($lead->id);
            return $id;
        });
    }

    // Soft-deletes a draft application on an editable lead the user can see. Applications that have
    // been submitted (sent back included) stay; the reviewer deletes the whole lead instead.
    public function delete_application($application_id, $actor_id)
    {
        $app = $this->db->where('id', (int) $application_id)->get('crm_loan_applications')->row();
        if (!$app) throw new Crm_rule_exception('Application not found.');
        $lead = $this->editable_lead($app->lead_id);
        if ($app->status !== 'draft') throw new Crm_rule_exception('Only a draft application can be deleted.');
        $this->Crm_lead_model->atomic(function () use ($app, $lead, $actor_id) {
            $now = date('Y-m-d H:i:s');
            $this->db->where('id', (int) $app->id)->where('status', 'draft')
                ->update('crm_loan_applications', array('status' => 'deleted', 'updated_at' => $now));
            if ($this->db->affected_rows() !== 1) throw new Crm_rule_exception('This application has already been changed. Refresh and try again.');
            $this->db->where('id', (int) $lead->id)->update('crm_leads', array('updated_at' => $now));
            $this->Crm_lead_model->record_event($lead->id, 'deleted', (int) $actor_id, 'draft', 'deleted', 'Application ' . $app->reference . ' deleted', (int) $app->id);
            $this->Crm_lead_model->refresh_completeness($lead->id);
        });
    }

    public function save_statements($application_id, array $rows, $actor_id)
    {
        $app = $this->db->where('id', (int) $application_id)->get('crm_loan_applications')->row();
        if (!$app) throw new Crm_rule_exception('Application not found.');
        $lead = $this->editable_lead($app->lead_id);
        $this->Crm_lead_model->atomic(function () use ($app, $lead, $rows, $actor_id) {
            $this->db->where('application_id', (int) $app->id)->delete('crm_loan_application_statements');
            foreach ($rows as $r) {
                $r = (array) $r;
                $row = array('application_id' => (int) $app->id);
                foreach (array('month', 'year', 'credit', 'debit') as $k) {
                    $v = isset($r[$k]) && is_string($r[$k]) ? trim($r[$k]) : ($r[$k] ?? null);
                    $row[$k] = $v === '' ? null : $v;
                }
                $row = $this->Crm_lead_model->formats()->statement($row);
                $this->db->insert('crm_loan_application_statements', $row);
            }
            $this->db->where('id', $lead->id)->update('crm_leads', array('updated_at' => date('Y-m-d H:i:s')));
            $this->Crm_lead_model->record_event($lead->id, 'saved', $actor_id, $lead->status, $lead->status, null, (int) $app->id);
            $this->Crm_lead_model->refresh_completeness($lead->id);
        });
    }

    // Shared by list and counts: lead join, display name, scope and every filter except status.
    private function base_query($select, array $filters)
    {
        $this->db->from('crm_loan_applications a')->join('crm_leads l', 'l.id = a.lead_id');
        $this->db->select(str_replace('{name}', $this->Crm_lead_model->join_names('l'), $select), false);
        foreach (array('customer_type', 'source', 'branch_id', 'officer_id') as $k) {
            if (isset($filters[$k]) && $filters[$k] !== '') $this->db->where('l.' . $k, $filters[$k]);
        }
        if (isset($filters['loan_product_id']) && $filters['loan_product_id'] !== '') $this->db->where('a.loan_product_id', $filters['loan_product_id']);
        if (!empty($filters['date_from'])) $this->db->where('a.created_at >=', $filters['date_from'] . ' 00:00:00');
        if (!empty($filters['date_to'])) $this->db->where('a.created_at <=', $filters['date_to'] . ' 23:59:59');
        $this->Crm_lead_model->apply_scope('l');
    }

    public function list_applications(array $filters)
    {
        $status = $filters['status'] ?? '';
        $this->base_query('a.*, l.reference AS lead_reference, l.customer_type, l.source, l.branch_id, l.officer_id, l.applicant_kind, l.completeness, l.duplicate_flags, l.submitted_at, {name} AS customer_name', $filters);
        $this->db->where('a.status', in_array($status, self::STATUSES, true) ? $status : 'submitted');
        $rows = $this->db->order_by('a.id', 'DESC')->get()->result();
        foreach ($rows as $r) {
            $flags = $r->duplicate_flags !== null ? json_decode($r->duplicate_flags, true) : null;
            $r->duplicate_flag = !empty($flags);
        }
        return $rows;
    }

    public function counts_by_status(array $filters)
    {
        $this->base_query('a.status AS st, COUNT(*) AS n', $filters);
        $found = $this->db->where_in('a.status', self::STATUSES)->group_by('a.status')->get()->result();
        $counts = array_fill_keys(self::STATUSES, 0);
        foreach ($found as $r) $counts[$r->st] = (int) $r->n;
        $counts['all'] = array_sum($counts);
        return $counts;
    }

    public function attach_for_existing_customer($customer_type, $customer_id, array $data, array $lead, $actor_id)
    {
        return $this->Crm_lead_model->atomic(function () use ($customer_type, $customer_id, $data, $lead, $actor_id) {
            $lead_id = $this->existing_customer_lead($customer_type, $customer_id, $lead, $actor_id);
            $this->save_application($lead_id, $data, null, $actor_id);
            return $lead_id;
        });
    }

    // The open, editable existing-customer lead for this customer (created when there is none). No application is added.
    public function existing_customer_lead($customer_type, $customer_id, array $lead, $actor_id)
    {
        $customer_id = (int) $customer_id;
        $customer_type = $customer_type === 'business' ? 'business' : 'individual';
        $this->Crm_lead_model->assert_customer_visible($customer_type, $customer_id);
        $col = $customer_type === 'business' ? 'existing_corporate_id' : 'existing_individual_id';
        return $this->Crm_lead_model->atomic(function () use ($customer_type, $customer_id, $col, $lead, $actor_id) {
            $open = $this->db->where('applicant_kind', 'existing')->where($col, $customer_id)
                ->where_in('status', self::OPEN)->order_by('id')->get('crm_leads')->result();
            $lead_id = null;
            $review = null;
            foreach ($open as $cand) {
                if (!$this->Crm_lead_model->can_access($cand)) continue;
                if (in_array($cand->status, Crm_lead_model::EDITABLE, true)) { $lead_id = (int) $cand->id; break; }
                $review = $review ?: $cand;
            }
            if ($lead_id === null && $review) {
                throw new Crm_rule_exception('This customer already has an application under review (' . $review->reference . '). Wait for the decision, or ask the reviewer to send it back to add another.');
            }
            if ($lead_id === null) {
                $lead_id = (int) $this->Crm_lead_model->create_lead(array(
                    'customer_type' => $customer_type, 'applicant_kind' => 'existing', $col => $customer_id,
                ) + $lead, array(), $actor_id);
            }
            return $lead_id;
        });
    }
}
