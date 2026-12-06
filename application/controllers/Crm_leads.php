<?php
defined('BASEPATH') OR exit('No direct script access allowed');
require_once APPPATH . 'libraries/Crm_rule_exception.php';
require_once APPPATH . 'helpers/crm_helper.php';

// Back-office leads: drafts that can be saved, left and resumed (spec section 8).
class Crm_leads extends CI_Controller
{
    const INDIVIDUAL_STEPS = array(
        'personal' => 'Personal', 'contacts' => 'Contacts & address', 'employment' => 'Employment',
        'kin' => 'Next of kin', 'bank' => 'Bank', 'kyc' => 'KYC & documents',
        'application' => 'Loan application', 'review' => 'Review & submit',
    );
    const BUSINESS_STEPS = array(
        'entity' => 'Entity', 'address' => 'Address & contacts', 'shareholders' => 'Shareholders',
        'documents' => 'Documents', 'application' => 'Loan application', 'review' => 'Review & submit',
    );
    // Same list as the live customer forms; bank_branch posts one of these keys.
    const PROVINCES = array(
        'Central' => 'Central Province', 'Copperbelt' => 'Copperbelt Province', 'Eastern' => 'Eastern Province',
        'Luapula' => 'Luapula Province', 'Lusaka' => 'Lusaka Province', 'Muchinga' => 'Muchinga Province',
        'Northern' => 'Northern Province', 'North-Western' => 'North-Western Province',
        'Southern' => 'Southern Province', 'Western' => 'Western Province',
    );
    const EXISTING_STEPS = array('application' => 'Loan application', 'review' => 'Review & submit');
    const DETAIL_STEPS = array('personal', 'contacts', 'employment', 'kin', 'kyc', 'entity', 'address');
    const APPLICATION_FIELDS = array(
        'loan_product_id', 'amount', 'months', 'interest', 'currency', 'loan_date', 'narration',
        'processing_fee', 'off_taker', 'crb_search', 'pacra_search', 'previous_facilities', 'past_loans_comment', 'security_notes',
        'bank_statement_notes', 'about_transaction', 'risk_analysis',
    );

    public function __construct()
    {
        parent::__construct();
        if (!$this->session->userdata('user_id')) { show_error('Please sign in.', 403); return; }
        $method = isset($this->router) ? $this->router->fetch_method() : 'index';
        $permission = $method === 'index' ? 'Crm_leads/index' : 'Crm_leads/edit';
        if (!has_access($permission)) { show_error('You do not have permission to manage CRM leads.', 403); return; }
        $this->load->model('Crm_lead_model');
        $this->load->model('Crm_application_model');
        $this->load->model('Crm_document_model');
        $this->load->model('Crm_workflow_model');
        $this->load->model('Sales_agent_customers_model');
        $this->config->load('crm');
    }

    private function uid()
    {
        return (int) $this->session->userdata('user_id');
    }

    private function is_post()
    {
        return strtolower((string) $this->input->method()) === 'post';
    }

    // Looks the CRM menu group up by label so the sidebar opens on it.
    private function menu_toggle()
    {
        $row = $this->db->select('id')->where('label', 'CRM')->where('menu_type_id', 1)->get('menu')->row();
        return $row ? (int) $row->id : '';
    }

    // Anything other than a rule refusal (a database error under mysqli exceptions, a PHP Error) is logged
    // and shown as one generic message. Every write runs in one transaction, so nothing was saved.
    private function unexpected(Throwable $e, $action)
    {
        log_message('error', 'CRM leads ' . $action . ' failed: ' . get_class($e) . ': ' . $e->getMessage());
        $this->session->set_flashdata('error', crm_flash_text('Something went wrong; nothing was changed.'));
    }

    private function page($view, array $data)
    {
        $this->load->view('admin/header', array('toggles' => $this->menu_toggle()));
        $this->load->view($view, $data);
        $this->load->view('admin/footer');
    }

    private function steps_for($lead)
    {
        if ($lead->applicant_kind === 'existing') return self::EXISTING_STEPS;
        return $lead->customer_type === 'business' ? self::BUSINESS_STEPS : self::INDIVIDUAL_STEPS;
    }

    private function officers()
    {
        return $this->db->select('id, Firstname, Lastname')->order_by('Firstname')->get('employees')->result();
    }

    public function index()
    {
        $filters = array();
        foreach (array('customer_type', 'source', 'branch_id', 'officer_id', 'date_from', 'date_to', 'status') as $k) {
            $v = $this->input->get($k, true);
            if (is_string($v) && $v !== '') $filters[$k] = $v;
        }
        $this->page('crm/leads_list', array(
            'leads' => $this->Crm_lead_model->list_leads($filters), 'filters' => $filters,
            'branches' => $this->db->order_by('BranchName')->get('branches')->result(), 'officers' => $this->officers(),
            // A draft is deleted from the review screen, which needs both keys.
            'can_delete' => has_access('Crm_applications/delete') && has_access('Crm_applications/index'),
        ));
    }

    public function create($type = '')
    {
        if (!$this->is_post() || !in_array($type, array('individual', 'business'), true)) redirect('Crm_leads');
        try {
            $id = $this->Crm_lead_model->create_lead(array('customer_type' => $type, 'source' => 'staff'), array(), $this->uid());
        } catch (Crm_rule_exception $e) {
            $this->session->set_flashdata('error', crm_flash_text($e->getMessage()));
            redirect('Crm_leads');
        } catch (Throwable $e) {
            $this->unexpected($e, 'create');
            redirect('Crm_leads');
        }
        redirect('Crm_leads/edit/' . (int) $id . '/' . ($type === 'business' ? 'entity' : 'personal'));
    }

    public function edit($id = 0, $step = '')
    {
        $lead = $this->Crm_lead_model->get($id);
        if (!$lead) {
            $this->session->set_flashdata('error', crm_flash_text('Lead not found.'));
            redirect('Crm_leads');
        }
        $steps = $this->steps_for($lead);
        if (!isset($steps[$step])) $step = key($steps);
        if ($this->is_post()) $this->save_step($lead, $step);
        $this->page('crm/lead_form', array(
            'lead' => $lead, 'step' => $step, 'steps' => $steps,
            'documents' => $lead->documents, 'application' => $this->current_application($lead),
            'branches' => $this->db->order_by('BranchName')->get('branches')->result(),
            'products' => $this->db->order_by('product_name')->get('loan_products')->result(),
            'countries' => $this->db->order_by('name')->get('geo_countries')->result(),
            'currencies' => $this->db->select('currency_id, currency_code')->order_by('currency_code')->get('currencies')->result(),
            // As the admin's corporate loan form (Loan.php): approved off-takers, business loans only.
            'off_takers' => $lead->customer_type === 'business'
                ? $this->db->select('id, EntityName, RegistrationNumber')->where('category', 'off_taker')->where('approval_status', 'Approved')->order_by('id', 'DESC')->get('corporate_customers')->result()
                : array(),
            'missing' => $this->flash_missing($lead),
        ));
    }

    // The application being edited: ?app=<id>, else the first open one, else none (a blank form).
    private function current_application($lead)
    {
        if ((string) $this->input->get('app') === '0') return null;
        $wanted = (int) $this->input->get('app');
        foreach ($lead->applications as $app) if ((int) $app->id === $wanted) return $app;
        foreach ($lead->applications as $app) if (in_array($app->status, Crm_lead_model::EDITABLE, true)) return $app;
        return null;
    }

    private function flash_missing($lead)
    {
        $missing = $this->session->flashdata('crm_missing');
        if (is_array($missing) && $missing) return $missing;
        $stored = json_decode((string) $lead->missing_fields, true);
        return is_array($stored) ? $stored : array();
    }

    private function save_step($lead, $step)
    {
        $id = (int) $lead->id;
        $post = self::join_phones($this->input->post(null, true) ?: array());
        $back = 'Crm_leads/edit/' . $id . '/' . $step;
        if (!in_array($step, array_merge(self::DETAIL_STEPS, array('bank', 'shareholders', 'application')), true)) redirect($back);
        try {
            if (in_array($step, self::DETAIL_STEPS, true)) {
                // Details and branch are one save: both or neither.
                $this->Crm_lead_model->atomic(function () use ($id, $post) {
                    $this->Crm_lead_model->save_details($id, $post, $this->uid());
                    if (array_key_exists('branch_id', $post)) $this->Crm_lead_model->set_branch($id, $post['branch_id'], $this->uid());
                });
            } elseif ($step === 'bank') {
                $this->Crm_lead_model->save_bank_details($id, $this->bank_rows($post), $this->uid());
            } elseif ($step === 'shareholders') {
                $this->Crm_lead_model->save_shareholders($id, $this->shareholder_rows($post), $this->uid());
            } elseif ($step === 'application') {
                $app_id = $this->save_application($lead, $post);
                $back .= '?app=' . $app_id;
            }
            $this->session->set_flashdata('success', crm_flash_text('Draft saved'));
        } catch (Crm_rule_exception $e) {
            $this->session->set_flashdata('error', crm_flash_text($e->getMessage()));
        } catch (Throwable $e) {
            $this->unexpected($e, 'save ' . $step);
        }
        redirect($back);
    }

    private function save_application($lead, array $post)
    {
        $data = array_intersect_key($post, array_flip(self::APPLICATION_FIELDS));
        $application_id = (int) ($post['application_id'] ?? 0);
        // Application and its statements are one save: both or neither.
        return $this->Crm_lead_model->atomic(function () use ($lead, $data, $application_id, $post) {
            $app_id = (int) $this->Crm_application_model->save_application($lead->id, $data, $application_id ?: null, $this->uid());
            $this->Crm_application_model->save_statements($app_id, $this->rows($post, array('month', 'year', 'credit', 'debit')), $this->uid());
            return $app_id;
        });
    }

    // The phone widgets post <field>__code and <field>__number; the admin form stores them joined (+260971234567).
    public static function join_phones(array $post)
    {
        foreach (array_keys($post) as $key) {
            if (substr($key, -8) !== '__number') continue;
            $field = substr($key, 0, -8);
            $number = trim((string) $post[$key]);
            $post[$field] = $number === '' ? '' : trim((string) ($post[$field . '__code'] ?? '')) . $number;
            unset($post[$key], $post[$field . '__code']);
        }
        return $post;
    }

    // Turns parallel array fields (name[]) into row arrays and drops rows with every field blank.
    private function rows(array $post, array $columns)
    {
        $rows = array();
        $count = 0;
        foreach ($columns as $col) $count = max($count, is_array($post[$col] ?? null) ? count($post[$col]) : 0);
        for ($i = 0; $i < $count; $i++) {
            $row = array();
            $filled = false;
            foreach ($columns as $col) {
                $v = is_array($post[$col] ?? null) && isset($post[$col][$i]) ? trim((string) $post[$col][$i]) : '';
                $row[$col] = $v;
                if ($v !== '') $filled = true;
            }
            if ($filled) $rows[] = $row;
        }
        return $rows;
    }

    private function bank_rows(array $post)
    {
        $rows = $this->rows($post, array('account_name', 'account_number', 'bank_name', 'bank_branch'));
        foreach ($rows as $row) {
            if ($row['bank_branch'] !== '' && !isset(self::PROVINCES[$row['bank_branch']])) throw new Crm_rule_exception('Choose a valid province for every bank account.');
        }
        return $rows;
    }

    private function shareholder_rows(array $post)
    {
        $fields = array('title', 'first_name', 'last_name', 'gender', 'nationality', 'phone_number', 'email_address', 'full_address', 'idtype', 'idnumber', 'percentage_value');
        // id[] keys each row to its stored shareholder; a row whose fields are all cleared is a removal.
        $rows = array_values(array_filter($this->rows($post, array_merge(array('id'), $fields)), function ($row) use ($fields) {
            foreach ($fields as $f) if ($row[$f] !== '') return true;
            return false;
        }));
        $allowed = (array) $this->config->item('crm_enums')['shareholder_gender'];
        foreach ($rows as $row) {
            if (!in_array($row['gender'], $allowed, true)) throw new Crm_rule_exception('Choose the gender of every shareholder.');
        }
        return $rows;
    }

    public function upload($id = 0)
    {
        if (!$this->is_post()) redirect('Crm_leads');
        $lead = $this->Crm_lead_model->get((int) $id);
        $steps = $lead ? $this->steps_for($lead) : array();
        $step = (string) $this->input->post('step', true);
        if (!isset($steps[$step])) $step = $lead && $lead->customer_type === 'business' ? 'documents' : 'kyc';
        $back = 'Crm_leads/edit/' . (int) $id . '/' . $step;
        try {
            $file = $_FILES['file'] ?? null;
            if (!is_array($file)) throw new Crm_rule_exception('Choose a file to upload.');
            $this->Crm_document_model->add((int) $id, (string) $this->input->post('doc_type', true), $file, array(
                'application_id' => $this->input->post('application_id', true),
                'shareholder_id' => $this->input->post('shareholder_id', true),
            ), $this->uid());
            $this->session->set_flashdata('success', crm_flash_text('Document uploaded'));
        } catch (Crm_rule_exception $e) {
            $this->session->set_flashdata('error', crm_flash_text($e->getMessage()));
        } catch (Throwable $e) {
            $this->unexpected($e, 'upload');
        }
        redirect($back);
    }

    public function submit($id = 0)
    {
        if (!$this->is_post()) redirect('Crm_leads');
        $back = 'Crm_leads/edit/' . (int) $id . '/review';
        try {
            $this->Crm_workflow_model->submit((int) $id, $this->uid());
        } catch (Crm_rule_exception $e) {
            $this->session->set_flashdata('error', crm_flash_text($e->getMessage()));
            if (!empty($e->details['missing'])) $this->session->set_flashdata('crm_missing', $e->details['missing']);
            redirect($back);
        } catch (Throwable $e) {
            $this->unexpected($e, 'submit');
            redirect($back);
        }
        $this->session->set_flashdata('success', crm_flash_text('Lead submitted for review.'));
        redirect('Crm_leads');
    }

    // Deletes a draft application from the application step (posted application_id).
    public function delete_application($id = 0)
    {
        if (!$this->is_post()) redirect('Crm_leads');
        try {
            $this->Crm_application_model->delete_application((int) $this->input->post('application_id'), $this->uid());
            $this->session->set_flashdata('success', crm_flash_text('Application deleted'));
        } catch (Crm_rule_exception $e) {
            $this->session->set_flashdata('error', crm_flash_text($e->getMessage()));
        } catch (Throwable $e) {
            $this->unexpected($e, 'delete application');
        }
        redirect('Crm_leads/edit/' . (int) $id . '/application?app=0');
    }

    // Loan for an existing customer: search the live customers the user may see, then attach.
    public function existing($kind = '')
    {
        if (!in_array($kind, array('individual', 'corporate'), true)) redirect('Crm_leads');
        $type = $kind === 'corporate' ? 'business' : 'individual';
        if ($this->is_post()) {
            // Only finds or creates the lead; the application step saves the new application (app=0).
            try {
                $lead_id = $this->Crm_application_model->existing_customer_lead(
                    $type, (int) $this->input->post('customer_id'), array('source' => 'staff'), $this->uid());
            } catch (Crm_rule_exception $e) {
                $this->session->set_flashdata('error', crm_flash_text($e->getMessage()));
                redirect('Crm_leads/existing/' . $kind);
            } catch (Throwable $e) {
                $this->unexpected($e, 'existing customer');
                redirect('Crm_leads/existing/' . $kind);
            }
            redirect('Crm_leads/edit/' . (int) $lead_id . '/application?app=0');
        }
        $terms = array();
        foreach (array('name', 'phone', 'id_number') as $k) {
            $v = trim((string) $this->input->get($k, true));
            if ($v !== '') $terms[$k] = $v;
        }
        $this->page('crm/existing_customer_search', array(
            'kind' => $kind, 'terms' => $terms, 'results' => $terms ? $this->search_customers($kind, $terms) : array(),
        ));
    }

    private function search_customers($kind, array $terms)
    {
        $table = $kind === 'corporate' ? 'corporate_customers' : 'individual_customers';
        $this->Sales_agent_customers_model->restrict_customers($table);
        $this->db->from($table);
        // Rejected customers cannot take a new loan (approval refuses them), so they are not offered.
        $this->db->where("($table.approval_status IS NULL OR $table.approval_status <> 'Rejected')", null, false);
        if (isset($terms['name'])) {
            if ($kind === 'corporate') $this->db->like('EntityName', $terms['name']);
            else $this->db->like("CONCAT_WS(' ', Firstname, Lastname)", $terms['name']);
        }
        if (isset($terms['phone'])) $this->db->like($kind === 'corporate' ? 'phone_number' : 'PhoneNumber', $terms['phone']);
        if (isset($terms['id_number'])) {
            if ($kind === 'corporate') {
                $this->db->group_start()->like('RegistrationNumber', $terms['id_number'])->or_like('TaxIdentificationNumber', $terms['id_number'])->group_end();
            } else {
                $this->db->where('ClientId IN (SELECT ClientId FROM proofofidentity WHERE IDNumber LIKE ' . $this->db->escape('%' . $this->db->escape_like_str($terms['id_number']) . '%') . ')', null, false);
            }
        }
        return $this->db->limit(50)->get()->result();
    }
}
