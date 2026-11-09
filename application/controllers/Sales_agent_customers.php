<?php
defined('BASEPATH') OR exit('No direct script access allowed');

class Sales_agent_customers extends CI_Controller
{
    public function __construct()
    {
        parent::__construct();
        if (!$this->session->userdata('user_id')) { redirect('auth/logout'); exit; }
        $this->load->model('Sales_agent_customers_model', 'sales_customers');
        if (!$this->sales_customers->can_track()) {
            show_error('You do not have access to Sales Agent Customers.', 403);
        }
    }

    public function index()
    {
        $own = false;
        $filters = array();
        foreach (array('type','agent','branch','from','to','q','status') as $key) {
            $value = $this->input->get($key, true);
            $filters[$key] = is_string($value) ? trim($value) : '';
        }
        // This report and its exports always contain approved registrations only.
        $filters['status'] = 'Approved';
        if (!in_array($filters['type'], array('', 'individual', 'corporate'), true)) show_error('Invalid customer type.', 400);
        foreach (array('from','to') as $key) {
            if ($filters[$key] !== '' && (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $filters[$key]) || date('Y-m-d', strtotime($filters[$key])) !== $filters[$key])) show_error('Invalid registration date.', 400);
        }
        if ($filters['from'] && $filters['to'] && $filters['from'] > $filters['to']) show_error('The start date must precede the end date.', 400);
        $page = max(1, (int) $this->input->get('page'));
        $export = $this->input->get('export');
        if ($export !== null && !in_array($export, array('pdf', 'excel'), true)) show_error('Invalid export format.', 400);
        $data = $this->sales_customers->report($filters, false, $page, $export !== null);
        $data['filters'] = $filters; $data['own'] = $own; $data['page'] = $page;
        $data['agents'] = $this->db->query("SELECT DISTINCT e.id, CONCAT_WS(' ',e.Firstname,e.Lastname) AS name
            FROM employees e JOIN (" . $this->sales_customers->customers_sql() . ") c ON c.added_by=e.id
            WHERE c.registered_as_sales_agent=1" . ($own ? ' AND e.id=' . (int) $this->session->userdata('user_id') : '') . ' ORDER BY name')->result();
        $data['branches'] = $this->db->query('SELECT DISTINCT c.branch FROM (' . $this->sales_customers->customers_sql() .
            ') c WHERE c.registered_as_sales_agent=1' . ($own ? ' AND c.added_by=' . (int) $this->session->userdata('user_id') : '') . ' ORDER BY c.branch')->result();
        $this->load->model('Branches_model');
        $data['branch_names'] = array();
        foreach ($data['branches'] as $branch) $data['branch_names'][(string)$branch->branch] = $this->Branches_model->get_name_by_reference($branch->branch);
        if ($export === 'pdf') {
            $this->load->library('Pdf');
            $html = $this->load->view('sales_agent_customers/report', $data, true);
            $this->pdf->createPDF($html, 'Sales_Agent_Customers_' . date('Y-m-d'), true, 'A4', 'landscape');
            return;
        }
        if ($export === 'excel') {
            require_once APPPATH . 'third_party/Spout/Autoloader/autoload.php';
            $writer = \Box\Spout\Writer\WriterFactory::create(\Box\Spout\Common\Type::XLSX);
            $writer->openToBrowser('Sales_Agent_Customers_' . date('Y-m-d') . '.xlsx');
            $writer->addRow(array('Sales Agent Customers', 'Generated', date('Y-m-d H:i:s')));
            foreach ($filters as $key => $value) $writer->addRow(array('Filter: ' . $key, $value === '' ? 'All' : $value));
            $writer->addRow(array('Total customers', (int)$data['stats']['total'], 'Individuals', (int)$data['stats']['individuals'], 'Corporates', (int)$data['stats']['corporates']));
            $writer->addRow(array('Registered by', 'Individuals', 'Corporates', 'Total'));
            foreach ($data['performance'] as $agent) $writer->addRow(array($agent->agent_name, (int)$agent->individuals, (int)$agent->corporates, (int)$agent->total));
            $writer->addRow(array('Customer', 'Type', 'Phone', 'Registered by', 'Registration date', 'Branch', 'Approval status'));
            foreach ($data['customers'] as $customer) $writer->addRow(array($customer->name, $customer->customer_type, (string)$customer->phone,
                (string)$customer->agent_name, $customer->registered_at, (string)($data['branch_names'][(string)$customer->branch] ?? $customer->branch), $customer->approval_status));
            $writer->close();
            return;
        }
        $this->load->view('admin/header');
        $this->load->view('sales_agent_customers/index', $data);
        $this->load->view('admin/footer');
    }
}
