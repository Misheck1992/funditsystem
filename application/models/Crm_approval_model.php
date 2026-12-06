<?php
defined('BASEPATH') OR exit('No direct script access allowed');
require_once APPPATH . 'libraries/Crm_rule_exception.php';

// Approval: the only code that turns a CRM lead into live customer and loan rows (spec section 7).
// Everything up to the event runs in one transaction; notifications run after commit.
class Crm_approval_model extends CI_Model
{
    const INDIVIDUAL_COLUMNS = array(
        'Title', 'Firstname', 'Middlename', 'Lastname', 'Gender', 'DateOfBirth', 'EmailAddress', 'PhoneNumber',
        'marital', 'kinFullname', 'kinPhonenumber', 'kinEmailaddress', 'AddressLine1', 'AddressLine2', 'AddressLine3',
        'Country', 'Province', 'City', 'district', 'chiefta', 'village', 'plot_number', 'ResidentialStatus',
        'Profession', 'SourceOfIncome', 'GrossMonthlyIncome',
    );
    const BUSINESS_COLUMNS = array(
        'EntityName', 'DateOfIncorporation', 'RegistrationNumber', 'entity_type', 'category', 'nature_of_business',
        'industry_sector', 'TaxIdentificationNumber', 'street', 'city_town', 'province', 'postal_code', 'Country',
        'phone_number', 'contact_email', 'website', 'financial_year_end', 'casual_employees', 'permanent_employees',
        'key_management_info', 'business_info',
    );
    // CRM doc_type => proofofidentity column.
    const KYC_COLUMNS = array('id_front' => 'id_front', 'id_back' => 'Id_back', 'photograph' => 'photograph', 'signature' => 'signature');
    const BUSINESS_DOC_COLUMNS = array(
        'company_certificate', 'proof_physical_address', 'financial_statement', 'tax_id_doc',
        'director_nrc_copies', 'articles_of_association', 'business_profile', 'pacra_printout',
    );
    // CRM doc_type => Customer_documents_model::types() key (file_category loan_application_<key>).
    const LIBRARY_CATEGORIES = array(
        'id_front' => 'identity', 'id_back' => 'identity', 'photograph' => 'identity', 'signature' => 'identity',
        'id_file' => 'identity', 'director_nrc_copies' => 'identity', 'proof_physical_address' => 'address',
        'bank_statement' => 'bank_statement', 'payslip' => 'income', 'financial_statement' => 'income',
    );
    const LIBRARY_LABELS = array(
        'identity' => 'Identity document', 'address' => 'Proof of address', 'bank_statement' => 'Bank statement',
        'income' => 'Payslip / proof of income', 'employment' => 'Employment letter', 'other' => 'Other supporting document',
    );

    // Files copied during the current approval; removed again if it rolls back.
    private $copied = array();

    public function __construct()
    {
        parent::__construct();
        $this->config->load('crm');
        $this->load->model('Crm_lead_model');
        $this->load->model('Crm_workflow_model');
        $this->load->model('Crm_duplicates_model');
        $this->load->model('Loan_model');
    }

    public function approve($lead_id, $reviewer_id, array $options = array())
    {
        $reviewer_id = (int) $reviewer_id;
        $use_existing = isset($options['use_existing_customer_id']) && $options['use_existing_customer_id'] !== '' ? (int) $options['use_existing_customer_id'] : null;
        $override = trim((string) ($options['override_reason'] ?? ''));
        $override = $override === '' ? null : $override;

        $this->copied = array();
        try {
            $done = $this->Crm_lead_model->atomic(function () use ($lead_id, $reviewer_id, $use_existing, $override) {
                return $this->convert((int) $lead_id, $reviewer_id, $use_existing, $override);
            });
        } catch (Throwable $e) {
            foreach ($this->copied as $file) if (is_file($file)) @unlink($file);
            $this->copied = array();
            throw $e;
        }
        $this->copied = array();
        $this->notify($done['customer_type'], $done['customer_id'], $done['loans']);
        return array(
            'customer_type' => $done['customer_type'],
            'customer_id' => $done['customer_id'],
            'loan_ids' => array_column($done['loans'], 'loan_id'),
        );
    }

    private function convert($lead_id, $reviewer_id, $use_existing, $override)
    {
        // 1. Lock the lead; a concurrent approval waits here, then sees the new status.
        $lead = $this->db->query('SELECT * FROM crm_leads WHERE id = ? FOR UPDATE', array($lead_id))->row();
        if (!$lead || !$this->Crm_lead_model->can_access($lead)) throw new Crm_rule_exception('Lead not found.');
        if ($lead->status !== 'submitted') throw new Crm_rule_exception('Only a submitted lead can be approved. This lead is ' . str_replace('_', ' ', $lead->status) . '.');
        // 2. Nobody approves a lead they captured.
        if ($reviewer_id <= 0) throw new Crm_rule_exception('A signed-in reviewer is required to approve a lead.');
        if ($reviewer_id === (int) $lead->created_by || $reviewer_id === (int) $lead->officer_id) {
            throw new Crm_rule_exception('You cannot approve a lead you captured.');
        }
        $business = $lead->customer_type === 'business';
        // 3. A business registered by an individual needs that individual's lead approved first.
        $linked_individual_id = $lead->linked_individual_id !== null ? (int) $lead->linked_individual_id : null;
        if ($business && $lead->linked_lead_id) {
            $linked = $this->db->where('id', (int) $lead->linked_lead_id)->get('crm_leads')->row();
            if (!$linked || $linked->status !== 'approved') {
                throw new Crm_rule_exception('Approve the linked individual lead ' . ($linked ? $linked->reference : '#' . (int) $lead->linked_lead_id) . ' first.');
            }
            $linked_individual_id = (int) $linked->converted_individual_id;
        }
        // 3b. An off-taker registered with a loan is approved first; the loan then takes its customer id.
        $pending = $this->db->where('lead_id', (int) $lead->id)->where('status', 'submitted')->where('off_taker_lead_id IS NOT NULL', null, false)
            ->get('crm_loan_applications')->result();
        foreach ($pending as $app) {
            $ot = $this->db->where('id', (int) $app->off_taker_lead_id)->get('crm_leads')->row();
            if (!$ot || $ot->status !== 'approved' || !$ot->converted_corporate_id) {
                throw new Crm_rule_exception('Approve the off-taker lead ' . ($ot ? $ot->reference : '#' . (int) $app->off_taker_lead_id) . ' first: loan ' . $app->reference . ' names it as its off-taker.');
            }
            $this->db->where('id', (int) $app->id)->update('crm_loan_applications', array('off_taker' => (string) (int) $ot->converted_corporate_id));
        }
        // 4. Duplicates (new applicants only), after the staged values are known to fit the live columns.
        $used_existing = false;
        $customer_id = null;
        if ($lead->applicant_kind === 'existing') {
            $customer_id = $this->existing_customer($lead);
        } else {
            $this->assert_branch($lead);
            $this->assert_live_values($lead);
            $blocking = $this->Crm_duplicates_model->find($lead->id)['blocking'];
            foreach ($blocking as $match) {
                if ($match->approval_status === 'Rejected') {
                    throw new Crm_rule_exception('This applicant matches ' . $match->name . ', a Rejected customer. Reject this lead instead.', array('duplicates' => $blocking));
                }
            }
            if ($use_existing !== null) {
                $ids = array_map(function ($m) { return (int) $m->customer_id; }, $blocking);
                if (!in_array($use_existing, $ids, true)) throw new Crm_rule_exception('The selected customer is not one of the matches for this lead.', array('duplicates' => $blocking));
                $used_existing = true;
                $customer_id = $use_existing;
                $override = null;
            } elseif ($blocking && $override === null) {
                throw new Crm_rule_exception('This applicant matches an existing customer. Use the existing customer, or give a reason to override.', array('duplicates' => $blocking));
            } elseif (!$blocking) {
                $override = null;
            }
        }
        // 5. Customer.
        $docs = $this->db->where('lead_id', (int) $lead->id)->order_by('id')->get('crm_lead_documents')->result();
        $filled = array();
        if ($customer_id !== null) {
            if ($used_existing) $filled = $this->fill_existing($lead, $customer_id);
            $this->library_documents($business, $customer_id, $this->customer_documents($docs), $reviewer_id);
        } else {
            $customer_id = $business
                ? $this->insert_corporate($lead, $docs, $linked_individual_id, $reviewer_id)
                : $this->insert_individual($lead, $docs, $reviewer_id);
        }
        // 6. Loans.
        $loans = $this->create_loans($lead, $business, $customer_id, $docs, $reviewer_id);
        // 7. Lead, applications, event.
        $col = $business ? 'converted_corporate_id' : 'converted_individual_id';
        $now = date('Y-m-d H:i:s');
        $update = array('status' => 'approved', 'decided_at' => $now, 'decided_by' => $reviewer_id, $col => $customer_id, 'updated_at' => $now);
        if ($business && $linked_individual_id) $update['linked_individual_id'] = $linked_individual_id;
        $this->db->where('id', (int) $lead->id)->where('status', 'submitted')->update('crm_leads', $update);
        if ($this->db->affected_rows() !== 1) throw new Crm_rule_exception('This lead has already been actioned or changed. Refresh and try again.');
        $comment = array('customer_id' => $customer_id, 'loan_ids' => array_column($loans, 'loan_id'), 'used_existing' => $used_existing, 'override_reason' => $override);
        if ($filled) $comment['filled'] = $filled;
        $this->Crm_workflow_model->record_event($lead->id, 'approved', 'submitted', 'approved', json_encode($comment), 'staff', $reviewer_id);

        return array('customer_type' => $business ? 'corporate' : 'individual', 'customer_id' => $customer_id, 'loans' => $loans);
    }

    private function existing_customer($lead)
    {
        $business = $lead->customer_type === 'business';
        $id = (int) ($business ? $lead->existing_corporate_id : $lead->existing_individual_id);
        $row = $id > 0 ? $this->db->select('id, approval_status')->where('id', $id)->get($business ? 'corporate_customers' : 'individual_customers')->row() : null;
        if (!$row) throw new Crm_rule_exception('The existing customer on this lead was not found.');
        if ($row->approval_status === 'Rejected') throw new Crm_rule_exception('The existing customer on this lead is Rejected. Reject this lead instead.');
        return $id;
    }

    private function assert_branch($lead)
    {
        if (empty($lead->branch_id)) throw new Crm_rule_exception('Choose a branch for this lead before approving it.');
        if (!$this->db->where('id', (int) $lead->branch_id)->count_all_results('branches')) {
            throw new Crm_rule_exception('The branch on this lead (#' . (int) $lead->branch_id . ') no longer exists. Choose another branch before approving.');
        }
    }

    private function assert_value($field, $value, array $allowed)
    {
        if (self::blank($value) || in_array((string) $value, $allowed, true)) return;
        throw new Crm_rule_exception($field . ' "' . $value . '" is not accepted. Use one of: ' . implode(', ', $allowed) . '.');
    }

    // Everything bound for the live tables is checked again against the admin forms' values and formats
    // (libraries/Crm_formats.php), so data saved before a rule existed cannot slip through.
    private function assert_live_values($lead)
    {
        $formats = $this->Crm_lead_model->formats();
        if ($lead->applicant_kind !== 'existing') {
            $formats->details($lead->customer_type, (array) $this->details($lead));
            if ($lead->customer_type === 'business') {
                foreach ($this->db->where('lead_id', (int) $lead->id)->get('crm_lead_shareholders')->result() as $h) $formats->shareholder((array) $h);
            }
        }
        foreach ($this->db->where('lead_id', (int) $lead->id)->where('status', 'submitted')->get('crm_loan_applications')->result() as $app) {
            $formats->application((array) $app);
            foreach ($this->db->where('application_id', (int) $app->id)->get('crm_loan_application_statements')->result() as $st) $formats->statement((array) $st);
        }
    }

    private function details($lead)
    {
        $table = $lead->customer_type === 'business' ? 'crm_lead_businesses' : 'crm_lead_individuals';
        $row = $this->db->where('lead_id', (int) $lead->id)->get($table)->row();
        if (!$row) throw new Crm_rule_exception('This lead has no applicant details.');
        return $row;
    }

    private static function blank($v)
    {
        return $v === null || trim((string) $v) === '' || $v === '0000-00-00';
    }

    // Copies the listed columns that have a value. Omitted columns take the table default.
    private function pick($source, array $columns)
    {
        $out = array();
        foreach ($columns as $c) {
            if (isset($source->$c) && !self::blank($source->$c)) $out[$c] = $source->$c;
        }
        return $out;
    }

    private function branch_code($branch_id)
    {
        $row = $this->db->select('Code')->where('id', (int) $branch_id)->get('branches')->row();
        return $row ? $row->Code : null;
    }

    // Same check as Sales_agent_customers_model::is_sales_agent, for the lead's officer instead of the session user.
    private function officer_is_sales_agent($officer_id)
    {
        if ($officer_id <= 0) return 0;
        $role = $this->db->select('roles.RoleName')->from('employees')->join('roles', 'roles.id = employees.Role')
            ->where('employees.id', $officer_id)->get()->row();
        return $role && strcasecmp(trim($role->RoleName), 'Sales Agent') === 0 ? 1 : 0;
    }

    private function insert_row($table, array $row)
    {
        if (!$this->db->insert($table, $row)) throw new Crm_rule_exception('The approval could not be saved.');
        return (int) $this->db->insert_id();
    }

    // Use existing customer: fill only blank live columns from the lead, approve a Not Approved customer.
    private function fill_existing($lead, $customer_id)
    {
        $business = $lead->customer_type === 'business';
        $table = $business ? 'corporate_customers' : 'individual_customers';
        $live = $this->db->where('id', $customer_id)->get($table)->row();
        $staged = $this->pick($this->details($lead), $business ? self::BUSINESS_COLUMNS : self::INDIVIDUAL_COLUMNS);
        $staged['Branch'] = $business ? ($lead->branch_id ? (string) (int) $lead->branch_id : null) : $this->branch_code($lead->branch_id);
        $staged['crm_lead_id'] = (int) $lead->id;
        $filled = array();
        foreach ($staged as $col => $value) {
            if ($value === null || !property_exists($live, $col) || !self::blank($live->$col)) continue;
            $filled[$col] = $value;
        }
        $update = $filled;
        if ($live->approval_status === 'Not Approved') $update['approval_status'] = 'Approved';
        if ($update) $this->db->where('id', $customer_id)->update($table, $update);
        if (!$business && $live->approval_status === 'Not Approved') {
            // As Individual_customers::approval_action does.
            $this->db->where('client_id', $customer_id)->update('account', array('account_status' => 'Active'));
        }
        return $filled;
    }

    private function insert_individual($lead, array $docs, $reviewer_id)
    {
        $d = $this->details($lead);
        $officer = (int) $lead->officer_id;
        $client_id = $this->individual_client_id();
        $row = $this->pick($d, self::INDIVIDUAL_COLUMNS) + array(
            'ClientId' => $client_id, 'approval_status' => 'Approved', 'customer_type' => 'individual',
            'Branch' => (string) $this->branch_code($lead->branch_id), 'added_by' => $officer,
            'registered_as_sales_agent' => $this->officer_is_sales_agent($officer), 'crm_lead_id' => (int) $lead->id,
        );
        $id = $this->insert_row('individual_customers', $row);

        // Savings account as Individual_customers::create_action numbers it, Active because the customer is approved.
        $ct = $this->db->where('account_type', 1)->count_all_results('account') + 1;
        $this->insert_row('account', array(
            'client_id' => $id, 'account_number' => (300000 + $ct) . rand(0, 9999), 'balance' => 0,
            'account_type' => 1, 'account_type_product' => 2, 'added_by' => $officer, 'account_status' => 'Active',
        ));

        $kyc = $this->pick($d, array('IDType', 'IDNumber', 'IssueDate', 'ExpiryDate'));
        // As the admin's KYC upload: a generated file name directly under uploads/, stored as the bare name.
        foreach ($this->latest_by_type($docs, array_keys(self::KYC_COLUMNS)) as $type => $doc) {
            $kyc[self::KYC_COLUMNS[$type]] = $this->copy_upload($doc, '', bin2hex(random_bytes(8)) . $this->extension($doc));
        }
        $this->insert_row('proofofidentity', $kyc + array('ClientId' => $client_id));

        $this->copy_bank_details($lead, $id);
        $this->library_documents(false, $id, $this->customer_documents($docs, array_keys(self::KYC_COLUMNS)), $reviewer_id);
        return $id;
    }

    private function insert_corporate($lead, array $docs, $linked_individual_id, $reviewer_id)
    {
        $d = $this->details($lead);
        $officer = (int) $lead->officer_id;
        $row = $this->pick($d, self::BUSINESS_COLUMNS);
        foreach (array('casual_employees', 'permanent_employees') as $c) $row[$c] = isset($row[$c]) ? (int) $row[$c] : 0;
        // As Corporate_customers::create_act: uploads/<EntityName>/<rand><original name>, stored as the bare name.
        $entity_dir = $this->entity_folder($d->EntityName);
        foreach ($this->latest_by_type($docs, self::BUSINESS_DOC_COLUMNS) as $type => $doc) {
            $row[$type] = $this->copy_upload($doc, $entity_dir, rand(100, 1000) . $this->safe_name($doc));
        }
        $row += array(
            'ClientId' => $this->corporate_client_id(), 'approval_status' => 'Approved',
            'Branch' => (string) (int) $lead->branch_id, 'added_by' => $officer,
            'registered_as_sales_agent' => $this->officer_is_sales_agent($officer), 'crm_lead_id' => (int) $lead->id,
        );
        if ($linked_individual_id) $row['linked_individual_id'] = $linked_individual_id;
        $id = $this->insert_row('corporate_customers', $row);

        $id_files = array();
        foreach ($docs as $doc) {
            if ($doc->shareholder_id && $doc->doc_type === 'id_file') $id_files[(int) $doc->shareholder_id] = $doc;
        }
        $holders = $this->db->where('lead_id', (int) $lead->id)->order_by('id')->get('crm_lead_shareholders')->result();
        foreach ($holders as $h) {
            $sh = $this->pick($h, array('title', 'first_name', 'last_name', 'gender', 'nationality', 'phone_number', 'email_address', 'full_address', 'idtype', 'idnumber'));
            // As the admin's shareholder upload: uploads/<EntityName>/<time>_<original name>, stored as the bare name.
            if (isset($id_files[(int) $h->id])) $sh['idfile'] = $this->copy_upload($id_files[(int) $h->id], $entity_dir, time() . '_' . $this->safe_name($id_files[(int) $h->id]));
            $sid = $this->insert_row('shareholders', $sh + array('corporate_id' => $id, 'added_by' => $officer));
            $this->insert_row('corporate_shareholders', array('corporate_id' => $id, 'shareholder_id' => $sid, 'percentage_value' => (float) $h->percentage_value));
        }
        // bank_details is keyed to individual customers only; a business's bank details stay in the CRM.
        $placed = array_values(array_map(function ($d) { return (int) $d->id; }, $id_files));
        $this->library_documents(true, $id, $this->customer_documents($docs, self::BUSINESS_DOC_COLUMNS, $placed), $reviewer_id);
        return $id;
    }

    // Same generator as Individual_customers::create_action; proofofidentity joins on it, so it must be unused.
    private function individual_client_id()
    {
        do {
            $id = (int) (rand(100, 1000) . rand(100, 9999));
            $used = $this->db->where('ClientId', $id)->count_all_results('individual_customers')
                + $this->db->where('ClientId', $id)->count_all_results('proofofidentity');
        } while ($used);
        return $id;
    }

    // Same numbering as Corporate_customers::create_act, stepped past any value already taken.
    private function corporate_client_id()
    {
        $id = 2010000 + $this->db->count_all('individual_customers') + $this->db->count_all('corporate_customers') + 1;
        while ($this->db->where('ClientId', (string) $id)->count_all_results('corporate_customers')) $id++;
        return (string) $id;
    }

    private function copy_bank_details($lead, $customer_id)
    {
        foreach ($this->db->where('lead_id', (int) $lead->id)->order_by('id')->get('crm_lead_bank_details')->result() as $b) {
            $row = array('customer_id' => $customer_id) + $this->pick($b, array('account_name', 'account_number', 'bank_name'));
            // The admin form posts a province key into this INT column, which MySQL stores as 0; store the same.
            $row['bank_branch'] = (int) $b->bank_branch;
            $this->insert_row('bank_details', $row);
        }
    }

    // Latest lead-level document (no application, no shareholder) per type.
    private function latest_by_type(array $docs, array $types)
    {
        $out = array();
        foreach ($docs as $doc) {
            if (!$doc->application_id && !$doc->shareholder_id && in_array($doc->doc_type, $types, true)) $out[$doc->doc_type] = $doc;
        }
        return $out;
    }

    // Documents that belong to the customer but were not placed in a column: older copies of column
    // types, other lead-level types, and shareholder files other than the one stored on the shareholder.
    private function customer_documents(array $docs, array $column_types = array(), array $placed_ids = array())
    {
        $placed = array_map(function ($d) { return (int) $d->id; }, $this->latest_by_type($docs, $column_types));
        $placed = array_merge(array_values($placed), $placed_ids);
        return array_values(array_filter($docs, function ($d) use ($placed) {
            return !$d->application_id && !in_array((int) $d->id, $placed, true);
        }));
    }

    // file_library rows against the customer, in the columns Customer_documents writes.
    private function library_documents($business, $customer_id, array $docs, $reviewer_id)
    {
        foreach ($docs as $doc) {
            $cat = self::LIBRARY_CATEGORIES[$doc->doc_type] ?? 'other';
            // Individuals: Customer_documents::download only serves uploads/customer_documents/individual/<id>/,
            // so the file is copied there. Corporate rows keep the uploads/ path, which Files_controller reads.
            $path = $business ? 'uploads/' . $doc->file_path : $this->copy_to_customer_folder($doc, $customer_id);
            $this->insert_row('file_library', array(
                'owner_type' => $business ? 'corporate' : 'individual', 'owner_id' => $customer_id,
                'file_category' => 'loan_application_' . $cat, 'file_type' => (string) $doc->mime,
                'file_name' => $doc->original_name ?: basename($doc->file_path), 'file_path' => $path,
                'file_size' => (int) $doc->size, 'is_public' => 0, 'added_by' => (int) ($doc->uploaded_by ?: $reviewer_id),
                'description' => self::LIBRARY_LABELS[$cat],
            ));
        }
    }

    // Front-controller directory (FCPATH): stored paths such as uploads/... are relative to it.
    protected function site_root()
    {
        $root = defined('FCPATH') ? FCPATH : dirname(APPPATH) . '/';
        return rtrim(str_replace(chr(92), '/', $root), '/') . '/';
    }

    // Copies (never moves) a CRM file into the customer's document folder; returns the stored path.
    private function copy_to_customer_folder($doc, $customer_id)
    {
        $root = $this->site_root();
        $source = $root . 'uploads/' . $doc->file_path;
        if (!is_file($source)) throw new Crm_rule_exception('The file for document "' . ($doc->original_name ?: $doc->doc_type) . '" is missing. Upload it again before approving.');
        $folder = 'uploads/customer_documents/individual/' . (int) $customer_id . '/';
        if (!is_dir($root . $folder) && !mkdir($root . $folder, 0755, true)) throw new Crm_rule_exception('Could not create the customer document folder.');
        $ext = strtolower(pathinfo($doc->file_path, PATHINFO_EXTENSION));
        $relative = $folder . bin2hex(random_bytes(16)) . ($ext !== '' ? '.' . $ext : '');
        if (!copy($source, $root . $relative)) throw new Crm_rule_exception('Could not copy document "' . ($doc->original_name ?: $doc->doc_type) . '".');
        $this->copied[] = $root . $relative;
        return $relative;
    }

    private function extension($doc)
    {
        $ext = strtolower(pathinfo($doc->original_name ?: $doc->file_path, PATHINFO_EXTENSION));
        return $ext !== '' ? '.' . $ext : '';
    }

    // The original file name as CodeIgniter's upload class would keep it: no spaces or odd characters.
    private function safe_name($doc)
    {
        $name = preg_replace('/[^A-Za-z0-9._-]/', '_', basename(str_replace(chr(92), '/', $doc->original_name ?: $doc->file_path)));
        return trim($name, '.') !== '' ? $name : 'file' . $this->extension($doc);
    }

    // The admin keeps a business's files in uploads/<EntityName>/ (Corporate_customers::create_act).
    private function entity_folder($entity_name)
    {
        $folder = trim(basename(str_replace(chr(92), '/', (string) $entity_name)), " .");
        if ($folder === '') throw new Crm_rule_exception('The business needs a name before its documents can be filed.');
        return $folder . '/';
    }

    /**
     * Copies (never moves) a CRM file to uploads/<folder><name>, as the admin's own upload would have placed it.
     * An existing file is never overwritten: like CodeIgniter's upload, a number is added to the name.
     * Returns the bare file name, or "<folder><name>" when $with_folder (loan files keep the folder).
     */
    private function copy_upload($doc, $folder, $name, $with_folder = false)
    {
        $root = $this->site_root() . 'uploads/';
        $source = $root . $doc->file_path;
        if (strpos($doc->file_path, '..') !== false || !is_file($source)) {
            throw new Crm_rule_exception('The file for document "' . ($doc->original_name ?: $doc->doc_type) . '" is missing. Upload it again before approving.');
        }
        if (strpos($folder, '..') !== false) throw new Crm_rule_exception('The document folder is not valid.');
        if ($folder !== '' && !is_dir($root . $folder) && !mkdir($root . $folder, 0755, true)) throw new Crm_rule_exception('Could not create the document folder.');
        $base = pathinfo($name, PATHINFO_FILENAME);
        $ext = pathinfo($name, PATHINFO_EXTENSION);
        $final = $name;
        for ($i = 1; file_exists($root . $folder . $final); $i++) $final = $base . $i . ($ext !== '' ? '.' . $ext : '');
        if (!copy($source, $root . $folder . $final)) throw new Crm_rule_exception('Could not copy document "' . ($doc->original_name ?: $doc->doc_type) . '".');
        $this->copied[] = $root . $folder . $final;
        return $with_folder ? $folder . $final : $final;
    }

    private function create_loans($lead, $business, $customer_id, array $docs, $reviewer_id)
    {
        $officer = (int) $lead->officer_id;
        $loans = array();
        $apps = $this->db->where('lead_id', (int) $lead->id)->where('status', 'submitted')->order_by('id')->get('crm_loan_applications')->result();
        foreach ($apps as $app) {
            // Appraisal fields as Loan::create_act builds $appraisal_data; the currency as its id (older rows may hold the code).
            $app_values = $this->Crm_lead_model->formats()->application((array) $app);
            $appraisal = array();
            foreach (array('crb_search', 'pacra_search', 'previous_facilities', 'past_loans_comment', 'security_notes', 'bank_statement_notes', 'about_transaction', 'risk_analysis') as $k) {
                $appraisal[$k] = $app->$k;
            }
            try {
                $result = $this->Loan_model->add_loan(
                    '', $app->amount, $app->months, $app->interest, $app->loan_product_id, $app->loan_date,
                    $customer_id, $business ? 'institution' : 'individual', null, $app->narration, $officer,
                    null, 0, $app_values['currency'], is_numeric($app->off_taker) ? (int) $app->off_taker : null,
                    $app->processing_fee !== null ? $app->processing_fee : 0, $appraisal
                );
            } catch (Crm_rule_exception $e) {
                throw $e;
            } catch (Throwable $e) {
                // PHP Errors too (e.g. DivisionByZeroError): the surrounding atomic() rolls back on the rethrow.
                log_message('error', 'CRM approval: add_loan failed for application ' . $app->reference . ': ' . $e->getMessage());
                throw new Crm_rule_exception('Application ' . $app->reference . ': the loan could not be created (' . $e->getMessage() . ').');
            }
            if (!is_array($result)) throw new Crm_rule_exception((string) $result);
            $loan_id = (int) $result['loan_id'];
            $this->db->where('loan_id', $loan_id)->update('loan', array('loan_status' => 'INITIATED'));

            $stmts = $this->db->where('application_id', (int) $app->id)->order_by('id')->get('crm_loan_application_statements')->result();
            foreach ($stmts as $s) {
                $this->insert_row('bank_statements', array(
                    'loan_id' => $loan_id, 'statement_type' => $business ? 'corporate' : 'personal',
                    'credit' => (float) $s->credit, 'debit' => (float) $s->debit, 'month' => (string) $s->month,
                    'year' => $s->year ? (int) $s->year : (int) date('Y'), 'added_by' => $officer, 'date_added' => date('Y-m-d H:i:s'),
                ));
            }
            foreach ($docs as $doc) {
                if ((int) $doc->application_id !== (int) $app->id) continue;
                // As Loan::create_act: uploads/<loan number>/<file name>; real_file = <loan number>/<file name>.
                $real = $this->copy_upload($doc, $result['loan_number'] . '/', $this->safe_name($doc), true);
                $name = basename($real);
                $this->insert_row('loan_files', array('loan_id' => $loan_id, 'file_name' => $name, 'real_file' => $real));
                $this->insert_row('file_library', array(
                    'owner_type' => 'loan', 'owner_id' => $loan_id,
                    'file_category' => $doc->doc_type === 'bank_statement' ? 'bank_statement' : 'loan_files',
                    'file_type' => (string) $doc->mime, 'file_name' => $name, 'file_path' => 'uploads/' . $real,
                    'file_size' => (int) $doc->size, 'is_public' => 1, 'added_by' => (int) ($doc->uploaded_by ?: $reviewer_id),
                    'description' => 'loan file for loan', 'tags' => '',
                ));
            }
            $this->db->where('id', (int) $app->id)->where('status', 'submitted')
                ->update('crm_loan_applications', array('status' => 'approved', 'converted_loan_id' => $loan_id, 'updated_at' => date('Y-m-d H:i:s')));
            if ($this->db->affected_rows() !== 1) throw new Crm_rule_exception('Application ' . $app->reference . ' has changed. Refresh and try again.');
            $loans[] = array('loan_id' => $loan_id, 'loan_number' => $result['loan_number'], 'amount' => $app->amount);
        }
        return $loans;
    }

    // After commit. Email when the customer has one, otherwise SMS. Never throws.
    private function notify($customer_type, $customer_id, array $loans)
    {
        try {
            $business = $customer_type === 'corporate';
            $c = $this->db->where('id', (int) $customer_id)->get($business ? 'corporate_customers' : 'individual_customers')->row();
            if (!$c) return;
            $email = trim((string) ($business ? $c->contact_email : $c->EmailAddress));
            $phone = trim((string) ($business ? $c->phone_number : $c->PhoneNumber));
            $name = $business ? $c->EntityName : trim($c->Firstname . ' ' . $c->Lastname);
            foreach ($loans as $loan) {
                if ($email !== '' && function_exists('send_loan_application_email')) {
                    send_loan_application_email($email, $name, $loan['loan_number'], (float) $loan['amount']);
                } elseif ($phone !== '' && function_exists('send_sms')) {
                    send_sms($phone, 'Dear ' . $name . ', your loan application ' . $loan['loan_number'] . ' has been received and is being processed.');
                }
            }
        } catch (Throwable $e) {
            log_message('error', 'CRM approval notification failed for ' . $customer_type . ' ' . (int) $customer_id . ': ' . $e->getMessage());
            // A helper that failed half way may leave a query half built; it must not leak into the next query.
            $this->db->reset_query();
        }
    }
}
