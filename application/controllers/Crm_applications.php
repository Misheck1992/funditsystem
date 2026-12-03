<?php
defined('BASEPATH') OR exit('No direct script access allowed');
require_once APPPATH . 'libraries/Crm_rule_exception.php';
require_once APPPATH . 'helpers/crm_helper.php';

// Back-office loan applications: the review queue and the approve / send back / reject / delete actions (spec section 8).
class Crm_applications extends CI_Controller
{
    const TABS = array('submitted' => 'Pending review', 'approved' => 'Approved', 'rejected' => 'Rejected', 'sent_back' => 'Sent back', 'all' => 'All');
    const FILTERS = array('customer_type', 'source', 'branch_id', 'officer_id', 'loan_product_id', 'date_from', 'date_to');

    public function __construct()
    {
        parent::__construct();
        if (!$this->session->userdata('user_id')) { show_error('Please sign in.', 403); return; }
        $this->load->model('Crm_lead_model');
        $this->load->model('Crm_application_model');
        $this->load->model('Crm_workflow_model');
        $this->load->model('Crm_duplicates_model');
        $this->load->model('Crm_approval_model');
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

    // Each page and action checks its own menu permission.
    private function require_access($action)
    {
        if (!has_access('Crm_applications/' . $action)) {
            show_error('You do not have permission to ' . str_replace('_', ' ', $action) . ' CRM loan applications.', 403);
            return false;
        }
        return true;
    }

    private function menu_toggle()
    {
        $row = $this->db->select('id')->where('label', 'CRM')->where('menu_type_id', 1)->get('menu')->row();
        return $row ? (int) $row->id : '';
    }

    private function page($view, array $data)
    {
        $this->load->view('admin/header', array('toggles' => $this->menu_toggle()));
        $this->load->view($view, $data);
        $this->load->view('admin/footer');
    }

    public function index()
    {
        $this->require_access('index');
        $tab = (string) $this->input->get('tab', true);
        if (!isset(self::TABS[$tab])) $tab = 'submitted';
        $filters = array();
        foreach (self::FILTERS as $k) {
            $v = $this->input->get($k, true);
            if (is_string($v) && $v !== '') $filters[$k] = $v;
        }
        if ($tab === 'all') {
            $rows = array();
            foreach (Crm_application_model::STATUSES as $status) {
                $rows = array_merge($rows, $this->Crm_application_model->list_applications($filters + array('status' => $status)));
            }
            usort($rows, function ($a, $b) { return (int) $b->id - (int) $a->id; });
        } else {
            $rows = $this->Crm_application_model->list_applications($filters + array('status' => $tab));
        }
        $this->page('crm/applications_list', array(
            'tab' => $tab, 'tabs' => self::TABS, 'rows' => $rows, 'filters' => $filters,
            'counts' => $this->Crm_application_model->counts_by_status($filters),
            'branches' => $this->db->order_by('BranchName')->get('branches')->result(),
            'officers' => $this->officers(),
            'products' => $this->db->order_by('product_name')->get('loan_products')->result(),
        ));
    }

    private function officers()
    {
        return $this->db->select('id, Firstname, Lastname')->order_by('Firstname')->get('employees')->result();
    }

    public function view($id = 0)
    {
        $this->require_access('index');
        $lead = $this->Crm_lead_model->get((int) $id);
        if (!$lead) {
            $this->session->set_flashdata('error', crm_flash_text('Lead not found.'));
            redirect('Crm_applications');
        }
        $uid = $this->uid();
        $submitted = $lead->status === 'submitted';
        $granted = function ($action) { return (bool) has_access('Crm_applications/' . $action); };
        $names = array();
        foreach ($this->officers() as $o) $names[(int) $o->id] = trim($o->Firstname . ' ' . $o->Lastname);
        $branches = array();
        foreach ($this->db->get('branches')->result() as $b) $branches[(int) $b->id] = $b->BranchName;
        $products = array();
        foreach ($this->db->get('loan_products')->result() as $p) $products[(int) $p->loan_product_id] = $p->product_name;
        $this->page('crm/review', array(
            'lead' => $lead,
            'can' => array(
                'approve' => $submitted && $granted('approve'),
                'send_back' => $submitted && $granted('send_back'),
                'reject' => $submitted && $granted('reject'),
                'delete' => in_array($lead->status, array('draft', 'sent_back', 'submitted'), true) && $granted('delete'),
            ),
            'self_captured' => $uid === (int) $lead->created_by || $uid === (int) $lead->officer_id,
            // Sales Agents see duplicate counts only: the matches are other agents' customers and leads.
            'agent_view' => (bool) $this->Sales_agent_customers_model->is_sales_agent(),
            'customer_id_doc' => $this->id_document($lead),
            'dup' => $this->duplicates($lead),
            'linked_open' => $this->db->where('linked_lead_id', (int) $lead->id)->where_in('status', array('draft', 'submitted', 'sent_back'))->get('crm_leads')->result(),
            'people' => $names, 'branches' => $branches, 'products' => $products,
        ));
    }

    // ID document of the live individual an existing lead points at (shown read-only).
    private function id_document($lead)
    {
        if ($lead->applicant_kind !== 'existing' || $lead->customer_type !== 'individual' || empty($lead->customer->ClientId)) return null;
        return $this->db->select('IDType, IDNumber')->where('ClientId', $lead->customer->ClientId)->get('proofofidentity')->row();
    }

    // Live matches for a submitted new applicant; for closed leads the flags stored at the time.
    private function duplicates($lead)
    {
        $empty = array('blocking' => array(), 'warnings' => array(), 'open_leads' => array());
        if ($lead->applicant_kind === 'existing') return $empty;
        if ($lead->status === 'submitted') return (array) $this->Crm_duplicates_model->refresh($lead->id) + $empty;
        $stored = json_decode((string) $lead->duplicate_flags);
        return is_object($stored) ? (array) $stored + $empty : $empty;
    }

    // Loads the lead for an action; a lead the user may not see behaves like a missing one.
    private function action_lead($action, $id)
    {
        if (!$this->require_access($action)) return null;
        if (!$this->is_post()) redirect('Crm_applications');
        $lead = $this->Crm_lead_model->get((int) $id);
        if (!$lead) {
            $this->session->set_flashdata('error', crm_flash_text('Lead not found.'));
            redirect('Crm_applications');
        }
        return $lead;
    }

    // A rule refusal shows its own message; anything else (a database error under mysqli exceptions,
    // a PHP Error) is logged and shown as one generic message. Each action is one transaction.
    private function refuse(Throwable $e, $id, $action = '')
    {
        if ($e instanceof Crm_rule_exception) {
            $this->session->set_flashdata('error', crm_flash_text($e->getMessage()));
        } else {
            log_message('error', 'CRM applications ' . $action . ' failed for lead ' . (int) $id . ': ' . get_class($e) . ': ' . $e->getMessage());
            $this->session->set_flashdata('error', crm_flash_text('Something went wrong; nothing was changed.'));
        }
        redirect('Crm_applications/view/' . (int) $id);
    }

    public function approve($id = 0)
    {
        $lead = $this->action_lead('approve', $id);
        try {
            $done = $this->Crm_approval_model->approve((int) $lead->id, $this->uid(), array(
                'use_existing_customer_id' => $this->input->post('use_existing_customer_id', true),
                'override_reason' => $this->input->post('override_reason', true),
            ));
        } catch (Throwable $e) {
            $this->refuse($e, $lead->id, 'approve');
        }
        $this->session->set_flashdata('success', crm_flash_text($this->approved_message($done)));
        redirect('Crm_applications');
    }

    private function approved_message(array $done)
    {
        $business = $done['customer_type'] === 'business';
        $cid = (int) $done['customer_id'];
        $row = $this->db->where('id', $cid)->get($business ? 'corporate_customers' : 'individual_customers')->row();
        $name = $row ? ($business ? $row->EntityName : trim($row->Firstname . ' ' . $row->Lastname)) : '';
        $numbers = array();
        foreach ((array) $done['loan_ids'] as $loan_id) {
            $loan = $this->db->table_exists('loan') ? $this->db->select('loan_number')->where('loan_id', (int) $loan_id)->get('loan')->row() : null;
            $numbers[] = $loan && !empty($loan->loan_number) ? $loan->loan_number : '#' . (int) $loan_id;
        }
        return 'Approved. Customer ' . ($name !== '' ? $name . ' ' : '') . '(#' . $cid . ') is ready; loan ' . implode(', ', $numbers) . ' started at INITIATED.';
    }

    public function send_back($id = 0)
    {
        $lead = $this->action_lead('send_back', $id);
        try {
            $this->Crm_workflow_model->send_back((int) $lead->id, (string) $this->input->post('comment', true), $this->uid());
        } catch (Throwable $e) {
            $this->refuse($e, $lead->id, 'send_back');
        }
        $this->session->set_flashdata('success', crm_flash_text('Lead ' . $lead->reference . ' sent back to the capturer.'));
        redirect('Crm_applications');
    }

    public function reject($id = 0)
    {
        $lead = $this->action_lead('reject', $id);
        try {
            $this->Crm_workflow_model->reject((int) $lead->id, (string) $this->input->post('reason', true), $this->uid(), (bool) $this->input->post('unlink_confirmed'));
        } catch (Throwable $e) {
            $this->refuse($e, $lead->id, 'reject');
        }
        $this->session->set_flashdata('success', crm_flash_text('Lead ' . $lead->reference . ' rejected.'));
        redirect('Crm_applications');
    }

    public function delete($id = 0)
    {
        $lead = $this->action_lead('delete', $id);
        try {
            $this->Crm_workflow_model->delete((int) $lead->id, (string) $this->input->post('reason', true), $this->uid(), (bool) $this->input->post('unlink_confirmed'));
        } catch (Throwable $e) {
            $this->refuse($e, $lead->id, 'delete');
        }
        $this->session->set_flashdata('success', crm_flash_text('Lead ' . $lead->reference . ' deleted.'));
        redirect('Crm_applications');
    }
}
