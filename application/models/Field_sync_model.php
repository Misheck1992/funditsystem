<?php
defined('BASEPATH') OR exit('No direct script access allowed');
require_once APPPATH . 'libraries/Crm_rule_exception.php';
// The province list lives on the admin Leads controller; read the constant from there so the two never differ.
require_once APPPATH . 'controllers/Crm_leads.php';
require_once APPPATH . 'models/Crm_document_model.php';

// What the Field API sends down to a tablet: the lists the forms need, the officer's leads and customers,
// and the officer's counts. Everything is read through the CRM models' own scoping, under the officer's
// request session (Field_session), so a tablet sees exactly what the officer would see in the admin.
class Field_sync_model extends CI_Model
{
    public function __construct()
    {
        parent::__construct();
        $this->config->load('crm');
        $this->load->model('Crm_lead_model');
    }

    public function server_time()
    {
        return date('Y-m-d H:i:s');
    }

    public function lookups()
    {
        $branches = array();
        foreach ($this->db->select('id, Code, BranchName')->order_by('BranchName')->get('branches')->result() as $b) {
            $branches[] = array('id' => (int) $b->id, 'code' => $b->Code, 'name' => $b->BranchName);
        }
        $products = array();
        foreach ($this->db->select('loan_product_id, product_name, minimum_principal, maximum_principal, interest_min, interest_max')
            ->order_by('product_name')->get('loan_products')->result() as $p) {
            $products[] = array(
                'id' => (int) $p->loan_product_id, 'name' => $p->product_name,
                'minimum_principal' => $this->num($p->minimum_principal), 'maximum_principal' => $this->num($p->maximum_principal),
                'interest_min' => $this->num($p->interest_min), 'interest_max' => $this->num($p->interest_max),
            );
        }
        $countries = array();
        // name: an individual's Country; id: a business's Country (two letters); code: a shareholder's nationality.
        foreach ($this->db->select('id, code, name')->order_by('name')->get('geo_countries')->result() as $c) {
            $countries[] = array('id' => (string) $c->id, 'code' => (string) $c->code, 'name' => $c->name);
        }
        // The admin loan form posts the id and shows the code.
        $currencies = array();
        foreach ($this->db->select('currency_id, currency_code')->order_by('currency_code')->get('currencies')->result() as $c) {
            $currencies[] = array('id' => (string) $c->currency_id, 'code' => $c->currency_code);
        }
        // As the admin loan form: every approved off-taker, newest first, shown as "Name - Registration number".
        $off_takers = array();
        foreach ($this->db->select('id, EntityName, RegistrationNumber')->where('category', 'off_taker')->where('approval_status', 'Approved')
            ->order_by('id', 'DESC')->get('corporate_customers')->result() as $o) {
            $off_takers[] = array('id' => (int) $o->id, 'name' => $o->EntityName, 'registration_number' => $o->RegistrationNumber);
        }
        return array(
            'off_takers' => $off_takers,
            'branches' => $branches,
            'provinces' => Crm_leads::PROVINCES,
            'countries' => $countries,
            'loan_products' => $products,
            'currencies' => $currencies,
            'enums' => $this->config->item('crm_enums'),
            'enum_labels' => $this->config->item('crm_enum_labels'),
            'phone_codes' => $this->config->item('crm_phone_codes'),
            'phone_fields' => $this->config->item('crm_phone_fields'),
            'phone_field_codes' => $this->config->item('crm_phone_field_codes'),
            'shareholder_required' => $this->config->item('crm_shareholder_required'),
            'required' => $this->config->item('crm_required'),
            'doc_types' => Crm_document_model::DOC_TYPES,
            'upload_max_kb' => (int) $this->config->item('crm_upload_max_kb'),
        );
    }

    // Every lead the officer can see, except deleted ones. With $since (a server_time from an earlier
    // call), only leads that changed since then, and deleted ones as stubs so the tablet can drop them.
    public function leads($since = null)
    {
        if ($since !== null && !$this->valid_time($since)) throw new Crm_rule_exception('Invalid since time.');
        $this->db->select('l.id, l.client_ref, l.status')->from('crm_leads l');
        $this->Crm_lead_model->apply_scope('l');
        if ($since === null) {
            $this->db->where('l.status !=', 'deleted');
        } else {
            $s = $this->db->escape($since);
            $this->db->where("(l.updated_at >= $s OR l.deleted_at >= $s
                OR EXISTS (SELECT 1 FROM crm_lead_events e WHERE e.lead_id = l.id AND e.created_at >= $s))", null, false);
        }
        $rows = $this->db->order_by('l.id')->get()->result();
        $out = array();
        foreach ($rows as $r) {
            if ($r->status === 'deleted') {
                $out[] = array('id' => (int) $r->id, 'client_ref' => $r->client_ref, 'status' => 'deleted');
                continue;
            }
            $json = $this->lead_json($r->id);
            if ($json !== null) $out[] = $json;
        }
        return $out;
    }

    // The officer's own customers (added_by), with just enough to pick one for a repeat loan.
    public function customers()
    {
        $uid = (int) $this->session->userdata('user_id');
        $out = array();
        $rows = $this->db->select("c.id, c.Firstname, c.Lastname, c.PhoneNumber, c.Branch, c.approval_status,
            (SELECT p.IDNumber FROM proofofidentity p WHERE p.ClientId = c.ClientId ORDER BY p.id DESC LIMIT 1) AS id_number", false)
            ->from('individual_customers c')->where('c.added_by', (string) $uid)->order_by('c.id')->get()->result();
        foreach ($rows as $c) {
            $out[] = array(
                'id' => (int) $c->id, 'type' => 'individual', 'name' => trim($c->Firstname . ' ' . $c->Lastname),
                'id_number' => $c->id_number, 'phone' => $c->PhoneNumber, 'branch' => $c->Branch, 'approval_status' => $c->approval_status,
                'category' => null,
            );
        }
        $rows = $this->db->select('id, EntityName, RegistrationNumber, phone_number, Branch, approval_status, category')
            ->where('added_by', $uid)->order_by('id')->get('corporate_customers')->result();
        foreach ($rows as $c) {
            $out[] = array(
                'id' => (int) $c->id, 'type' => 'business', 'name' => $c->EntityName,
                'id_number' => $c->RegistrationNumber, 'phone' => $c->phone_number, 'branch' => $c->Branch, 'approval_status' => $c->approval_status,
                // client or off_taker: the app offers the officer's approved off-takers on business loans.
                'category' => $c->category,
            );
        }
        return $out;
    }

    // Counts for "My performance" (spec §9), over leads where the officer is officer_id or created_by.
    public function dashboard()
    {
        $uid = (int) $this->session->userdata('user_id');
        $own = '(l.officer_id = ' . $uid . ' OR l.created_by = ' . $uid . ')';
        $month = date('Y-m-01 00:00:00');
        $first = $this->db->query("SELECT l.id, MIN(e.created_at) AS first_at FROM crm_leads l
            JOIN crm_lead_events e ON e.lead_id = l.id AND e.action IN ('submitted','resubmitted')
            WHERE $own GROUP BY l.id")->result();
        $month_count = 0;
        foreach ($first as $f) if ($f->first_at >= $month) $month_count++;
        $one = function ($sql, $params = array()) {
            return (int) $this->db->query($sql, $params)->row()->n;
        };
        return array(
            'submitted_total' => count($first),
            'submitted_month' => $month_count,
            'approved_month' => $one("SELECT COUNT(*) AS n FROM crm_leads l WHERE $own AND l.status = 'approved' AND l.decided_at >= ?", array($month)),
            'rejected' => $one("SELECT COUNT(*) AS n FROM crm_leads l WHERE $own AND l.status = 'rejected'"),
            'sent_back' => $one("SELECT COUNT(*) AS n FROM crm_leads l WHERE $own AND l.status = 'sent_back'"),
        );
    }

    // The Lead shape of the Field API contract, or null when the officer cannot see it.
    public function lead_json($lead_id)
    {
        $lead = $this->Crm_lead_model->get($lead_id);
        if (!$lead || $lead->status === 'deleted') return null;
        $strip = function ($row) {
            $a = (array) $row;
            unset($a['lead_id']);
            return $a;
        };
        $details = $lead->details ? (array) $lead->details : array();
        unset($details['id'], $details['lead_id']);
        $applications = array();
        foreach ($lead->applications as $app) {
            if ($app->status === 'deleted') continue;
            $a = (array) $app;
            unset($a['lead_id'], $a['converted_loan_id']);
            $a['id'] = (int) $a['id'];
            // The off-taker being registered with this loan, by the tablet's own reference for that lead.
            $a['off_taker_lead_ref'] = null;
            if (!empty($a['off_taker_lead_id'])) {
                $ot = $this->db->select('client_ref')->where('id', (int) $a['off_taker_lead_id'])->get('crm_leads')->row();
                $a['off_taker_lead_ref'] = $ot ? $ot->client_ref : null;
                $a['off_taker_lead_id'] = (int) $a['off_taker_lead_id'];
            }
            $a['statements'] = array_map(function ($s) {
                $s = (array) $s;
                unset($s['application_id']);
                return $s;
            }, $app->statements);
            $applications[] = $a;
        }
        $documents = array();
        foreach ($lead->documents as $d) {
            $documents[] = array(
                'id' => (int) $d->id, 'client_ref' => $d->client_ref, 'doc_type' => $d->doc_type,
                'application_id' => $d->application_id === null ? null : (int) $d->application_id,
                'shareholder_id' => $d->shareholder_id === null ? null : (int) $d->shareholder_id,
                'file_name' => $d->original_name,
            );
        }
        $events = array();
        $rows = $this->db->select("e.action, e.comment, e.created_at, CONCAT_WS(' ', em.Firstname, em.Lastname) AS actor_name", false)
            ->from('crm_lead_events e')->join('employees em', 'em.id = e.actor_id', 'left')
            ->where('e.lead_id', (int) $lead->id)->order_by('e.id')->get()->result();
        foreach ($rows as $e) {
            $events[] = array('action' => $e->action, 'comment' => $e->comment, 'at' => $e->created_at, 'actor_name' => $e->actor_name);
        }
        $existing = null;
        if ($lead->applicant_kind === 'existing' && !empty($lead->customer)) {
            $c = $lead->customer;
            $existing = array(
                'type' => $lead->customer_type, 'id' => (int) $c->id,
                'name' => $lead->customer_type === 'individual' ? trim($c->Firstname . ' ' . $c->Lastname) : $c->EntityName,
            );
        }
        $missing = $lead->missing_fields ? json_decode($lead->missing_fields, true) : array();
        return array(
            'id' => (int) $lead->id, 'client_ref' => $lead->client_ref, 'reference' => $lead->reference,
            'customer_type' => $lead->customer_type, 'applicant_kind' => $lead->applicant_kind, 'status' => $lead->status,
            'branch_id' => $lead->branch_id === null ? null : (int) $lead->branch_id,
            'latitude' => $this->num($lead->latitude), 'longitude' => $this->num($lead->longitude),
            'updated_at' => $lead->updated_at,
            'details' => $details,
            'shareholders' => array_map(function ($r) use ($strip) {
                $a = $strip($r);
                $a['id'] = (int) $a['id'];
                return $a;
            }, $lead->shareholders),
            'bank_details' => array_map($strip, $lead->bank_details),
            'applications' => $applications,
            'documents' => $documents,
            'missing' => $missing ?: (object) array(),
            'comment' => $lead->status === 'sent_back' ? $lead->sent_back_reason : null,
            'events' => $events,
            'existing_customer' => $existing,
        );
    }

    private function num($v)
    {
        return $v === null ? null : $v + 0;
    }

    private function valid_time($s)
    {
        $d = DateTime::createFromFormat('Y-m-d H:i:s', (string) $s);
        return $d && $d->format('Y-m-d H:i:s') === $s;
    }
}
