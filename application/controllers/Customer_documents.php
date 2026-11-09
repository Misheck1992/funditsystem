<?php
defined('BASEPATH') OR exit('No direct script access allowed');

class Customer_documents extends CI_Controller
{
    public function __construct()
    {
        parent::__construct();
        if (!$this->session->userdata('user_id')) { show_error('Please sign in.',401); }
        $this->load->model('Individual_customers_model');
        $this->load->model('Customer_documents_model','documents');
        $this->load->model('Sales_agent_customers_model');
    }

    private function customer($id)
    {
        $customer=$this->Individual_customers_model->get_by_id((int)$id);
        if (!$customer) show_404();
        if ($this->Sales_agent_customers_model->is_sales_agent()
            && (int)$customer->added_by!==(int)$this->session->userdata('user_id')) show_error('You cannot access this customer.',403);
        return $customer;
    }

    public function upload($id)
    {
        if ($this->input->method()!=='post') show_error('Submit the document upload form.',405);
        $customer=$this->customer($id);
        if (!$this->documents->can_upload($customer)) show_error('You do not have permission to upload customer documents.',403);
        $type=$this->input->post('document_type');
        $types=$this->documents->types();
        if (!is_string($type) || !isset($types[$type])) show_error('Select a valid document type.',400);
        $directory=FCPATH . 'uploads/customer_documents/individual/' . (int)$id . '/';
        if (!is_dir($directory) && !mkdir($directory,0755,true)) show_error('Could not create the document folder.',500);
        $this->load->library('upload',array('upload_path'=>$directory,'allowed_types'=>'pdf|jpg|jpeg|png|doc|docx|xls|xlsx',
            'max_size'=>10240,'encrypt_name'=>true));
        if (!$this->upload->do_upload('document')) {
            $this->session->set_flashdata('error',strip_tags($this->upload->display_errors('', '')));
        } else {
            $file=$this->upload->data();
            $saved=$this->db->insert('file_library',array('owner_type'=>'individual','owner_id'=>(int)$id,
                'file_category'=>'loan_application_' . $type,'file_type'=>$file['file_type'],
                'file_name'=>$file['client_name'],'file_path'=>'uploads/customer_documents/individual/' . (int)$id . '/' . $file['file_name'],
                'file_size'=>(int)filesize($file['full_path']),'is_public'=>0,
                'added_by'=>(int)$this->session->userdata('user_id'),'description'=>$types[$type]));
            if ($saved) {
                log_activity(array('user_id'=>(int)$this->session->userdata('user_id'),'activity'=>'Uploaded ' . $types[$type] . ' for customer ' . (int)$id,'activity_cate'=>'customer_document'));
                $this->session->set_flashdata('success','Customer document uploaded successfully.');
            } else {
                unlink($file['full_path']);
                $this->session->set_flashdata('error','Could not save the document. Please try again.');
            }
        }
        redirect('individual_customers/view/' . (int)$id . '#customer-documents');
    }

    public function download($id)
    {
        $file=$this->db->where('id',(int)$id)->where('owner_type','individual')
            ->like('file_category','loan_application_', 'after')->get('file_library')->row();
        if (!$file) show_404();
        $customer=$this->customer($file->owner_id);
        if (!$this->documents->can_upload($customer) && !has_access('Individual_customers')) show_error('You cannot access these documents.',403);
        $root=realpath(FCPATH . 'uploads/customer_documents/individual/' . (int)$file->owner_id);
        $path=realpath(FCPATH . $file->file_path);
        if (!$root || !$path || strpos($path,$root . DIRECTORY_SEPARATOR)!==0 || !is_file($path)) show_404();
        $this->load->helper('download');
        force_download($file->file_name,file_get_contents($path));
    }
}
