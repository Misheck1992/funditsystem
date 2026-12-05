<?php


class Login extends CI_Controller
{
	public function  __construct()
	{
		parent:: __construct();
		$this->load->helper('form');
		$this->load->library('form_validation');
//		$this->load->model('Users_model');
	}
	public function index(){
		$this->load->view('login');
	}
	public function auth(){
        // All staff authentication uses the password + email OTP flow.
        redirect('Auth');
	}
	public function logout(){
		$this->session->sess_destroy();
		redirect(base_url().'login/index');
	}

}
