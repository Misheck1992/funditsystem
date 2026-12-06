<?php
defined('BASEPATH') OR exit('No direct script access allowed');
require_once APPPATH . 'libraries/Crm_rule_exception.php';

// Lead staging: create/save/scope/completeness. Nothing here touches live customer tables.
class Crm_lead_model extends CI_Model
{
    const EDITABLE = array('draft', 'sent_back');
    private $in_tx = false;
    private $columns = array();
    private $formats;

    public function __construct()
    {
        parent::__construct();
        $this->config->load('crm');
    }

    private function uid()
    {
        return (int) $this->session->userdata('user_id');
    }

    private function is_agent()
    {
        $this->load->model('Sales_agent_customers_model');
        return (bool) $this->Sales_agent_customers_model->is_sales_agent();
    }

    // Runs $work in one transaction (joins an open one). Any failure rolls back and rethrows.
    public function atomic($work)
    {
        if ($this->in_tx) return $work();
        $this->db->trans_begin();
        $this->in_tx = true;
        try {
            $result = $work();
            $this->in_tx = false;
            if ($this->db->trans_status() === false) throw new Crm_rule_exception('The change could not be saved.');
            $this->db->trans_commit();
            return $result;
        } catch (Throwable $e) {
            $this->in_tx = false;
            $this->db->trans_rollback();
            throw $e;
        }
    }

    // Delegates to Crm_workflow_model::record_event, the one implementation. The workflow model is
    // loaded lazily here because it loads this model in its constructor (avoids a load cycle).
    public function record_event($lead_id, $action, $actor_id, $from = null, $to = null, $comment = null, $application_id = null)
    {
        // A Field API request says who is acting (an officer on a tablet); otherwise derive it from the source.
        $actor_type = $this->session->userdata('actor_type');
        if (!in_array($actor_type, array('officer', 'website', 'staff'), true)) {
            $lead = $this->db->select('source')->where('id', (int) $lead_id)->get('crm_leads')->row();
            $types = array('website' => 'website', 'field_app' => 'officer');
            $actor_type = $lead ? ($types[$lead->source] ?? 'staff') : 'staff';
        }
        $this->load->model('Crm_workflow_model');
        $this->Crm_workflow_model->record_event($lead_id, $action, $from, $to, $comment, $actor_type, $actor_id, $application_id);
    }

    public function next_reference($prefix)
    {
        return $this->atomic(function () use ($prefix) {
            $period = date('ym');
            $this->db->query('INSERT IGNORE INTO crm_sequences (name, period, `last_value`) VALUES (?, ?, 0)', array($prefix, $period));
            $row = $this->db->query('SELECT period, `last_value` FROM crm_sequences WHERE name = ? FOR UPDATE', array($prefix))->row();
            $next = $row->period === $period ? (int) $row->last_value + 1 : 1;
            $this->db->query('UPDATE crm_sequences SET period = ?, `last_value` = ? WHERE name = ?', array($period, $next, $prefix));
            return sprintf('%s-%s-%05d', $prefix, $period, $next);
        });
    }

    public function can_access($lead)
    {
        if (!$this->is_agent()) return true;
        $uid = $this->uid();
        return (int) $lead->officer_id === $uid || (int) $lead->created_by === $uid;
    }

    // Query-builder form of can_access for crm_leads aliased $alias.
    public function apply_scope($alias = 'l')
    {
        if (!$this->is_agent()) return;
        $uid = $this->uid();
        $this->db->group_start()->where($alias . '.officer_id', $uid)->or_where($alias . '.created_by', $uid)->group_end();
    }

    public function assert_editable($lead)
    {
        if (!in_array($lead->status, self::EDITABLE, true)) throw new Crm_rule_exception('This lead can no longer be edited.');
    }

    private function detail_table($type)
    {
        return $type === 'business' ? 'crm_lead_businesses' : 'crm_lead_individuals';
    }

    private function detail_columns($table)
    {
        if (!isset($this->columns[$table])) {
            $this->columns[$table] = array_values(array_diff($this->db->list_fields($table), array('id', 'lead_id')));
        }
        return $this->columns[$table];
    }

    // The admin forms' values and formats (libraries/Crm_formats.php).
    public function formats()
    {
        if ($this->formats === null) {
            require_once APPPATH . 'libraries/Crm_formats.php';
            $this->formats = new Crm_formats();
        }
        return $this->formats;
    }

    private function clean($row, $table)
    {
        $out = array();
        foreach ($this->detail_columns($table) as $col) {
            if (!array_key_exists($col, $row)) continue;
            $v = is_string($row[$col]) ? trim($row[$col]) : $row[$col];
            $out[$col] = $v === '' ? null : $v;
        }
        return $out;
    }

    private function find_lead($lead_id)
    {
        $lead = $this->db->where('id', (int) $lead_id)->get('crm_leads')->row();
        if (!$lead || !$this->can_access($lead)) throw new Crm_rule_exception('Lead not found.');
        return $lead;
    }

    public function create_lead(array $lead, array $details, $actor_id)
    {
        $actor_id = (int) $actor_id;
        if (!empty($lead['client_ref'])) {
            // A retry returns the lead it already made, but only to someone who may see it.
            $dup = $this->db->where('client_ref', $lead['client_ref'])->get('crm_leads')->row();
            if ($dup) {
                if (!$this->can_access($dup)) throw new Crm_rule_exception('Lead not found.');
                return (int) $dup->id;
            }
        }
        $type = $lead['customer_type'] ?? '';
        if (!in_array($type, array('individual', 'business'), true)) throw new Crm_rule_exception('Invalid customer type.');
        $kind = $lead['applicant_kind'] ?? 'new';
        $existing_individual = $existing_corporate = null;
        if ($kind === 'existing') {
            $existing_individual = $type === 'individual' ? (int) ($lead['existing_individual_id'] ?? 0) : null;
            $existing_corporate = $type === 'business' ? (int) ($lead['existing_corporate_id'] ?? 0) : null;
            $this->assert_customer_visible($type, $type === 'individual' ? $existing_individual : $existing_corporate);
        }
        return $this->atomic(function () use ($lead, $details, $actor_id, $type, $kind, $existing_individual, $existing_corporate) {
            $now = date('Y-m-d H:i:s');
            $row = array(
                'reference' => $this->next_reference('LD'),
                'client_ref' => $lead['client_ref'] ?? null,
                'customer_type' => $type, 'applicant_kind' => $kind,
                'existing_individual_id' => $existing_individual, 'existing_corporate_id' => $existing_corporate,
                'source' => $lead['source'] ?? 'staff', 'status' => 'draft',
                'branch_id' => $lead['branch_id'] ?? null,
                'officer_id' => isset($lead['officer_id']) ? (int) $lead['officer_id'] : $actor_id,
                'created_by' => $actor_id,
                'linked_lead_id' => $lead['linked_lead_id'] ?? null,
                'created_at' => $now, 'updated_at' => $now,
            );
            foreach (array('latitude', 'longitude', 'captured_at', 'device_id') as $k) {
                if (isset($lead[$k]) && $lead[$k] !== '') $row[$k] = $lead[$k];
            }
            $this->db->insert('crm_leads', $row);
            $id = (int) $this->db->insert_id();
            if ($kind !== 'existing') {
                $table = $this->detail_table($type);
                $this->db->insert($table, array('lead_id' => $id) + $this->formats()->details($type, $this->clean($details, $table)));
            }
            $this->record_event($id, 'created', $actor_id, null, 'draft');
            $this->refresh_completeness($id);
            if ($kind !== 'existing' && $details) {
                $this->load->model('Crm_duplicates_model');
                $this->Crm_duplicates_model->refresh($id);
            }
            return $id;
        });
    }

    // The live customer must exist, be visible to the user and not be Rejected (approval refuses those).
    public function assert_customer_visible($type, $id)
    {
        $table = $type === 'individual' ? 'individual_customers' : 'corporate_customers';
        $id = (int) $id;
        if ($id > 0) {
            if ($this->is_agent()) $this->db->where($table . '.added_by', $this->uid());
            $row = $this->db->select('id, approval_status')->where($table . '.id', $id)->get($table)->row();
            if ($row && strcasecmp(trim((string) $row->approval_status), 'Rejected') === 0) {
                throw new Crm_rule_exception('This customer is Rejected and cannot take a new loan.');
            }
            if ($row) return;
        }
        throw new Crm_rule_exception('The selected existing customer was not found.');
    }

    public function save_details($lead_id, array $details, $actor_id)
    {
        $lead = $this->find_lead($lead_id);
        $this->assert_editable($lead);
        if ($lead->applicant_kind === 'existing') throw new Crm_rule_exception('An existing-customer lead has no details of its own.');
        $this->atomic(function () use ($lead, $details, $actor_id) {
            $table = $this->detail_table($lead->customer_type);
            $data = $this->formats()->details($lead->customer_type, $this->clean($details, $table));
            if ($this->db->where('lead_id', $lead->id)->count_all_results($table)) {
                if ($data) $this->db->where('lead_id', $lead->id)->update($table, $data);
            } else {
                $this->db->insert($table, array('lead_id' => (int) $lead->id) + $data);
            }
            $this->db->where('id', $lead->id)->update('crm_leads', array('updated_at' => date('Y-m-d H:i:s')));
            $this->record_event($lead->id, 'saved', $actor_id, $lead->status, $lead->status);
            $this->refresh_completeness($lead->id);
            // Lazy load: keeps the duplicates model out of this model's constructor.
            $this->load->model('Crm_duplicates_model');
            $this->Crm_duplicates_model->refresh($lead->id);
        });
    }

    private function replace_rows($lead_id, array $rows, $actor_id, $table)
    {
        $lead = $this->find_lead($lead_id);
        $this->assert_editable($lead);
        $this->atomic(function () use ($lead, $rows, $actor_id, $table) {
            $this->db->where('lead_id', $lead->id)->delete($table);
            foreach ($rows as $row) {
                $this->db->insert($table, array('lead_id' => (int) $lead->id) + $this->clean((array) $row, $table));
            }
            $this->db->where('id', $lead->id)->update('crm_leads', array('updated_at' => date('Y-m-d H:i:s')));
            $this->record_event($lead->id, 'saved', $actor_id, $lead->status, $lead->status);
            $this->refresh_completeness($lead->id);
        });
    }

    public function set_branch($lead_id, $branch_id, $actor_id)
    {
        $lead = $this->find_lead($lead_id);
        $this->assert_editable($lead);
        $branch_id = (int) $branch_id;
        if ($branch_id && !$this->db->where('id', $branch_id)->count_all_results('branches')) throw new Crm_rule_exception('The selected branch was not found.');
        if ((int) $lead->branch_id === $branch_id) return;
        $this->atomic(function () use ($lead, $branch_id, $actor_id) {
            $this->db->where('id', $lead->id)->update('crm_leads', array('branch_id' => $branch_id ?: null, 'updated_at' => date('Y-m-d H:i:s')));
            $this->record_event($lead->id, 'saved', $actor_id, $lead->status, $lead->status);
            $this->refresh_completeness($lead->id);
        });
    }
    // Where the visit took place (the field app's GPS). captured_at is the first capture; a retake moves the point.
    public function set_location($lead_id, $lat, $lng, $actor_id)
    {
        $lead = $this->find_lead($lead_id);
        $this->assert_editable($lead);
        if (!is_numeric($lat) || !is_numeric($lng) || $lat < -90 || $lat > 90 || $lng < -180 || $lng > 180) {
            throw new Crm_rule_exception('The location is not valid.');
        }
        $this->atomic(function () use ($lead, $lat, $lng, $actor_id) {
            $now = date('Y-m-d H:i:s');
            $this->db->where('id', $lead->id)->update('crm_leads', array(
                'latitude' => round((float) $lat, 7), 'longitude' => round((float) $lng, 7),
                'captured_at' => $lead->captured_at ?: $now, 'updated_at' => $now,
            ));
            $this->record_event($lead->id, 'saved', $actor_id, $lead->status, $lead->status, 'Location captured');
        });
    }

    // Front-controller uploads folder; document paths are stored relative to it.
    protected function uploads_root()
    {
        $root = defined('FCPATH') ? FCPATH : dirname(APPPATH) . '/';
        return rtrim(str_replace(chr(92), '/', $root), '/') . '/uploads/';
    }

    // Shareholders are updated in place, keyed by each row's 'id' (blank = new), because
    // crm_lead_documents.shareholder_id points at them. Rows left out are removed, and so are
    // their documents (rows now, files after commit): a removed shareholder's ID file must not
    // reach the live customer.
    public function save_shareholders($lead_id, array $rows, $actor_id)
    {
        $lead = $this->find_lead($lead_id);
        $this->assert_editable($lead);
        $table = 'crm_lead_shareholders';
        $files = $this->atomic(function () use ($lead, $rows, $actor_id, $table) {
            $current = array();
            foreach ($this->db->select('id')->where('lead_id', (int) $lead->id)->get($table)->result() as $r) $current[(int) $r->id] = true;
            $kept = array();
            foreach ($rows as $row) {
                $row = (array) $row;
                $sid = isset($row['id']) && $row['id'] !== '' && $row['id'] !== null ? (int) $row['id'] : 0;
                $data = $this->formats()->shareholder($this->clean($row, $table));
                if ($sid) {
                    if (!isset($current[$sid]) || isset($kept[$sid])) throw new Crm_rule_exception('The shareholder does not belong to this lead.');
                    if ($data) $this->db->where('id', $sid)->where('lead_id', (int) $lead->id)->update($table, $data);
                    $kept[$sid] = true;
                } else {
                    $this->db->insert($table, array('lead_id' => (int) $lead->id) + $data);
                }
            }
            $removed = array_keys(array_diff_key($current, $kept));
            $files = array();
            if ($removed) {
                $docs = $this->db->where('lead_id', (int) $lead->id)->where_in('shareholder_id', $removed)->get('crm_lead_documents')->result();
                foreach ($docs as $d) $files[] = $d->file_path;
                if ($docs) $this->db->where('lead_id', (int) $lead->id)->where_in('shareholder_id', $removed)->delete('crm_lead_documents');
                $this->db->where('lead_id', (int) $lead->id)->where_in('id', $removed)->delete($table);
            }
            $this->db->where('id', $lead->id)->update('crm_leads', array('updated_at' => date('Y-m-d H:i:s')));
            $comment = $removed ? 'Removed ' . count($removed) . ' shareholder(s) and ' . count($files) . ' of their document(s)' : null;
            $this->record_event($lead->id, 'saved', $actor_id, $lead->status, $lead->status, $comment);
            $this->refresh_completeness($lead->id);
            return $files;
        });
        $root = $this->uploads_root();
        foreach ($files as $path) {
            // Stored paths are relative to uploads/ and created by Crm_document_model; never follow '..'.
            if (strpos($path, '..') === false && is_file($root . $path)) @unlink($root . $path);
        }
    }

    public function save_bank_details($lead_id, array $rows, $actor_id)
    {
        $this->replace_rows($lead_id, $rows, $actor_id, 'crm_lead_bank_details');
    }

    public function get($lead_id)
    {
        $lead = $this->db->where('id', (int) $lead_id)->get('crm_leads')->row();
        if (!$lead || !$this->can_access($lead)) return null;
        $lead->details = $this->db->where('lead_id', $lead->id)->get($this->detail_table($lead->customer_type))->row();
        $lead->shareholders = $this->db->where('lead_id', $lead->id)->order_by('id')->get('crm_lead_shareholders')->result();
        $lead->bank_details = $this->db->where('lead_id', $lead->id)->order_by('id')->get('crm_lead_bank_details')->result();
        $lead->documents = $this->db->where('lead_id', $lead->id)->order_by('id')->get('crm_lead_documents')->result();
        $lead->applications = $this->db->where('lead_id', $lead->id)->order_by('id')->get('crm_loan_applications')->result();
        foreach ($lead->applications as $app) {
            $app->statements = $this->db->where('application_id', $app->id)->order_by('id')->get('crm_loan_application_statements')->result();
        }
        $lead->events = $this->db->where('lead_id', $lead->id)->order_by('id')->get('crm_lead_events')->result();
        if ($lead->applicant_kind === 'existing') {
            $table = $lead->customer_type === 'individual' ? 'individual_customers' : 'corporate_customers';
            $cid = $lead->customer_type === 'individual' ? $lead->existing_individual_id : $lead->existing_corporate_id;
            $lead->customer = $this->db->where('id', (int) $cid)->get($table)->row();
        }
        return $lead;
    }

    // Joins the name sources onto a query on crm_leads and returns the display-name SQL:
    // staged details for new leads, the live customer row for existing leads.
    public function join_names($alias = 'l')
    {
        $this->db->join('crm_lead_individuals ci', "ci.lead_id = $alias.id", 'left')
            ->join('crm_lead_businesses cb', "cb.lead_id = $alias.id", 'left')
            ->join('individual_customers li', "$alias.applicant_kind = 'existing' AND li.id = $alias.existing_individual_id", 'left')
            ->join('corporate_customers lc', "$alias.applicant_kind = 'existing' AND lc.id = $alias.existing_corporate_id", 'left');
        return "COALESCE(NULLIF(TRIM(CONCAT_WS(' ', ci.Firstname, ci.Lastname)), ''), cb.EntityName, "
            . "NULLIF(TRIM(CONCAT_WS(' ', li.Firstname, li.Lastname)), ''), lc.EntityName)";
    }

    public function list_leads(array $filters)
    {
        $this->db->select('l.*, ' . $this->join_names('l') . ' AS customer_name', false)->from('crm_leads l');
        $status = $filters['status'] ?? '';
        $this->db->where_in('l.status', in_array($status, self::EDITABLE, true) ? array($status) : self::EDITABLE);
        foreach (array('customer_type', 'source', 'branch_id', 'officer_id') as $k) {
            if (isset($filters[$k]) && $filters[$k] !== '') $this->db->where('l.' . $k, $filters[$k]);
        }
        if (!empty($filters['date_from'])) $this->db->where('l.created_at >=', $filters['date_from'] . ' 00:00:00');
        if (!empty($filters['date_to'])) $this->db->where('l.created_at <=', $filters['date_to'] . ' 23:59:59');
        $this->apply_scope('l');
        return $this->db->order_by('l.id', 'DESC')->get()->result();
    }

    public function refresh_completeness($lead_id)
    {
        $lead = $this->get_unscoped($lead_id);
        $required = $this->config->item('crm_required');
        $details = $lead->details ?: new stdClass();
        $missing = array();
        $total = 0;
        if ($lead->applicant_kind !== 'existing') {
            // Shareholders and directors are not required for an off-taker (it buys; it does not borrow).
            $off_taker = $lead->customer_type === 'business' && isset($details->category) && $details->category === 'off_taker';
            foreach ($required[$lead->customer_type] as $key => $label) {
                if ($off_taker && strpos($key, 'shareholders:') === 0) continue;
                $total++;
                if (!$this->satisfied($key, $lead, $details)) $missing[$key] = $label;
            }
            // As the admin's corporate form: every shareholder row carries all of the admin's required details.
            if ($lead->customer_type === 'business') {
                $total++;
                $need = (array) $this->config->item('crm_shareholder_required');
                foreach ($lead->shareholders as $h) {
                    foreach (array_keys($need) as $k) {
                        if (!isset($h->$k) || trim((string) $h->$k) === '') { $missing['shareholder_details'] = 'Shareholder details (' . implode(', ', $need) . ')'; break 2; }
                    }
                }
            }
            // As the admin's customer form: the ID's expiry date is required for any ID type but a national ID card.
            $id_type = isset($details->IDType) ? trim((string) $details->IDType) : '';
            if ($lead->customer_type === 'individual' && $id_type !== '' && $id_type !== 'NATIONAL_IDENTITY_CARD') {
                $total++;
                if (!$this->satisfied('ExpiryDate', $lead, $details)) $missing['ExpiryDate'] = 'Expiry date';
            }
        }
        $open = array_filter($lead->applications, function ($a) { return in_array($a->status, array('draft', 'sent_back'), true); });
        if ($lead->applicant_kind === 'existing' || $open) {
            foreach ($required['application'] as $key => $label) {
                $total++;
                $ok = (bool) $open;
                foreach ($open as $app) if (!isset($app->$key) || trim((string) $app->$key) === '') $ok = false;
                if (!$ok) $missing[$key] = $label;
            }
        }
        $pct = $total ? (int) floor(($total - count($missing)) * 100 / $total) : 100;
        $this->db->where('id', (int) $lead_id)->update('crm_leads', array(
            'completeness' => $pct, 'missing_fields' => json_encode($missing),
        ));
        return array('completeness' => $pct, 'missing' => $missing);
    }

    // A business lead that registers an off-taker (category Off-taker): no shareholders and no loan needed.
    public function registers_off_taker($lead_id)
    {
        $row = $this->db->select('b.category')->from('crm_leads l')->join('crm_lead_businesses b', 'b.lead_id = l.id')
            ->where('l.id', (int) $lead_id)->where('l.customer_type', 'business')->get()->row();
        return $row && $row->category === 'off_taker';
    }

    private function satisfied($key, $lead, $details)
    {
        if ($key === 'branch_id') return !empty($lead->branch_id);
        if (strpos($key, 'doc:') === 0) {
            foreach ($lead->documents as $d) if ($d->doc_type === substr($key, 4) && !$d->shareholder_id) return true;
            return false;
        }
        if (strpos($key, 'shareholders:') === 0) return count($lead->shareholders) >= (int) substr($key, 13);
        return isset($details->$key) && trim((string) $details->$key) !== '';
    }

    // Completeness runs after an authorised write, so it reads the lead without the visibility check.
    private function get_unscoped($lead_id)
    {
        $lead = $this->db->where('id', (int) $lead_id)->get('crm_leads')->row();
        $lead->details = $this->db->where('lead_id', $lead->id)->get($this->detail_table($lead->customer_type))->row();
        $lead->shareholders = $this->db->where('lead_id', $lead->id)->get('crm_lead_shareholders')->result();
        $lead->documents = $this->db->where('lead_id', $lead->id)->get('crm_lead_documents')->result();
        $lead->applications = $this->db->where('lead_id', $lead->id)->get('crm_loan_applications')->result();
        return $lead;
    }
}
