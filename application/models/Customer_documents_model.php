<?php
defined('BASEPATH') OR exit('No direct script access allowed');

class Customer_documents_model extends CI_Model
{
    public function types()
    {
        return array('identity'=>'Identity document', 'address'=>'Proof of address',
            'bank_statement'=>'Bank statement', 'income'=>'Payslip / proof of income',
            'employment'=>'Employment letter', 'other'=>'Other supporting document');
    }

    public function can_upload($customer)
    {
        $uid=(int)$this->session->userdata('user_id');
        if (!$uid) return false;
        $this->load->model('Sales_agent_customers_model');
        if ($this->Sales_agent_customers_model->is_sales_agent() && (int)$customer->added_by!==$uid) return false;
        return (int)$customer->added_by===$uid || has_access('individual_customers/create')
            || has_access('Individual_customers/edit') || has_access('individual_customers/approve');
    }

    public function for_customer($id)
    {
        return $this->db->where('owner_type','individual')->where('owner_id',(int)$id)
            ->like('file_category','loan_application_', 'after')->order_by('date_added','DESC')->get('file_library')->result();
    }
}
