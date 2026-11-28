<?php
defined('BASEPATH') OR exit('No direct script access allowed');
class Delete_loans extends CI_Controller
{
    public function __construct()
    {
        parent::__construct();
        if (!$this->session->userdata('user_id')) { show_error('Please sign in.',403); return; }
        if (!has_access('Delete_loans/index')) { show_error('You do not have permission to delete loans.',403); return; }
        $this->load->model('Loan_deletion_model','loan_deletion');
    }
    public function index()
    {
        $data['loans']=$this->loan_deletion->candidates();
        $this->load->view('admin/header');
        $this->load->view('loan/delete_loans',$data);
        $this->load->view('admin/footer');
    }
    public function delete($id)
    {
        if ($this->input->method() !== 'post') { show_error('Deletion requires a POST request.',405); return; }
        $reason=$this->input->post('reason',true);
        if (!is_string($reason) || trim($reason)==='' || strlen($reason)>1000) {
            $this->session->set_flashdata('error','Enter a deletion reason of up to 1,000 characters.');
        } elseif ($this->loan_deletion->soft_delete($id,trim($reason))) {
            $this->session->set_flashdata('success','Loan deleted successfully.');
        } else {
            $this->session->set_flashdata('error','Loan could not be deleted. It may already be deleted or have been disbursed.');
        }
        redirect('Delete_loans');
    }
}
