<?php


class Auth extends CI_Controller
{
public function __construct()
{
	parent::__construct();
	$this->load->library('form_validation');
	$this->load->helper('mithenga');
	$this->load->model('User_access_model');
	$this->load->model('Sytem_date_model');
	$this->load->model('Access_model');
	$this->load->model('Loan_model');
    $this->load->model('Districts_model');
    $this->load->model('Activity_logger_model');
}
//function load login page
public function index(){
    $this->output->set_header('X-Content-Type-Options: nosniff');
	$this->load->view('login');
}
    public function forget_password(){
        $this->output->set_header('X-Content-Type-Options: nosniff');

        $this->load->view('forget');
    }
public  function list_auth(){
    $menu_toggle['toggles'] = 23;
    $this->load->view('admin/header', $menu_toggle);
    $this->load->view('admin/auth_list');
    $this->load->view('admin/footer');
}
    public function auth_action(){
        $id = $this->input->post('id');
        $row = get_by_id('approval_edits','approval_edits',$id);
        if ($row) {
if($this->input->post('approval')=='recommend'){
    $state = "recommended";
    $state_date = "recommended_date";
    $state_by = "recommended_by";
    $state_comment = "recommend_comment";
}else{
    $state = "Approved";
    $state_date = "approved_date";
    $state_by = "approved_by";
    $state_comment = "approval_comment";
}


            $data = array(

                'state' =>$state ,
                $state_date => date('Y-m-d'),
                $state_by => $this->session->userdata('user_id'),
                $state_comment => $this->input->post('comment')

            );
            $data_reject = array(

                'state' => 'rejected',
                'rejected_date' => date('Y-m-d'),
                'rejected_by' => $this->session->userdata('user_id'),
                'rejected_comment' => $this->input->post('comment')

            );
            $this->Access_model->update_auth($row->id,$data);
            if($row->type=='Loan edit' && $this->input->post('approval') =="approve"){
//                $this->Employees_model->insert(json_decode($row->new_data));
                $this->toaster->success('Success, approval succeeded');
                $this->list_auth();
            }else{
                $this->toaster->success('Success, action succeeded');
                $this->list_auth();
            }
        } else {
            $this->session->set_flashdata('message', 'Record Not Found');
            $this->list_auth();
        }

    }
public  function auth_data($id){

$row = get_by_id('approval_edits','approval_edits',$id);
    if ($row) {
        $data = array(
            'id' => $id,
            'type' => $row->type,
            'old_info' => json_decode($row->old_info),
            'new_info' => json_decode($row->new_info),
            'state' => $row->state,

            'stamp' => $row->stamp,
            'Initiated_by' => $row->Initiated_by,

        );
        $menu_toggle['toggles'] = 23;
        $this->load->view('admin/header', $menu_toggle);
        $this->load->view('admin/auth_action',$data);
        $this->load->view('admin/footer');
    } else {
       echo "Not found";
    }

}
    public function reset_password_get_info(){
        $this->output->set_header('X-Content-Type-Options: nosniff');

            $result = $this->User_access_model->check_user_email($this->input->post('useremail'));


            if(!empty($result)){
                $randomValue =str_pad(random_int(0, 999999), 6, '0', STR_PAD_LEFT);

                $data = array(

                    'reset_code' =>   $randomValue,

                );
                $updateresult = $this->User_access_model->update_auth($result['Employee'], $data);



                    $to=$result['EmailAddress'];
                   
                    $body= "Your password reset code is ".$randomValue;
                    


                    $sendemail = send_email($to, $body);
                    if($sendemail){

                        $data = array(

                            'employeeid' => set_value('employeeid', $result['Employee']),
                            'acccesscode' => set_value('acccesscode', $result['AccessCode']),
                        );

                        $this->load->view('forget_code', $data);


                    }




            }
            else{
                $this->session->set_flashdata('error','Sorry the email you is not available on our database you contact the admin');
                $this->forget_password();
            }


    }
    public function reset_password_get_code()
    {
        $reset_code=$this->input->post('resetcode');
        if (!is_string($reset_code) || !preg_match('/^[0-9]{6}$/D',$reset_code)) {
            $this->session->set_flashdata('error','Enter a valid password reset code.');
            redirect('Auth/forget_password'); return;
        }


        $result = $this->User_access_model->check_user_code($this->input->post('resetcode'),$this->input->post('employeeid'),$this->input->post('acccesscode'));

        if(!empty($result)){

            $this->session->set_userdata('legacy_password_reset',array('employee'=>(int)$result['Employee'],
                'code'=>(string)$this->input->post('resetcode'),'expires'=>time()+600));
            $data = array(

                'employeeid' => set_value('employeeid', $result['Employee']),
                'acccesscode' => set_value('acccesscode', $result['AccessCode']),
            );

            $this->load->view('forget_reset_password', $data);


        }
        else{
            $this->load->view('forget');
        }


    }

    public function reset_password_user()
    {
        $this->output->set_header('X-Content-Type-Options: nosniff');
        $link_reset = $this->session->userdata('admin_password_reset');
        if (is_array($link_reset)) {
            $employee_id = (int) $this->input->post('employeeid', TRUE);
            $password = (string) $this->input->post('password', TRUE);
            $confirmation = (string) $this->input->post('confirm_password', TRUE);
            $account = $this->User_access_model->check_user_code($link_reset['code'], $employee_id, '');
            $valid_link = $employee_id === (int) $link_reset['employee'] && $account
                && verify_mithenga_reset_signature($employee_id, $link_reset['code'], $link_reset['expires'], $link_reset['signature']);
            $valid_password = strlen($password) >= 8
                && preg_match('/[a-z]/', $password) && preg_match('/[A-Z]/', $password)
                && preg_match('/\d/', $password) && preg_match('/[@$!%*?&]/', $password);

            if (!$valid_link || $password !== $confirmation || !$valid_password) {
                $this->session->unset_userdata('admin_password_reset');
                $this->session->set_flashdata('error', 'The reset link is invalid or the password does not meet the required rules.');
                redirect(site_url('Auth/forget_password'));
                return;
            }
            $this->User_access_model->update_auth($employee_id, array('Password' => sha1($password), 'reset_code' => NULL, 'is_logged_in' => 'No'));
            $this->session->unset_userdata('admin_password_reset');
            $this->session->set_flashdata('message', 'Your password was changed successfully. You can now sign in.');
            redirect(site_url('Auth'));
            return;
        }

        $verified_reset=$this->session->userdata('legacy_password_reset');
        if (!is_array($verified_reset) || time()>=$verified_reset['expires']
            || (int)$this->input->post('employeeid')!==$verified_reset['employee']
            || !$this->User_access_model->check_user_code($verified_reset['code'],$verified_reset['employee'],'')) {
            $this->session->set_flashdata('error','Verify your password reset code before changing your password.');
            redirect('Auth/forget_password');
            return;
        }
        $dd = get_by_id('employees', 'id', $this->input->post('employeeid'));

        $hashedPassword = password_hash($this->input->post('password', TRUE), PASSWORD_BCRYPT);
        $result = $this->User_access_model->check_user_email($dd->EmailAddress);

        $data = array(
            'Password' => $hashedPassword,
            'reset_code' => NULL,
            'is_logged_in' => 'No',
        );


        $this->User_access_model->update_auth($this->input->post('employeeid'), $data);



        $this->session->unset_userdata('legacy_password_reset');
        $result['Password']=$hashedPassword;
        $this->start_otp_login($result);
    }

    public function password_reset_link()
    {
        $employee_id = (int) $this->input->get('employee', TRUE);
        $reset_code = (string) $this->input->get('code', TRUE);
        $expires = (int) $this->input->get('expires', TRUE);
        $signature = (string) $this->input->get('signature', TRUE);
        $account = $this->User_access_model->check_user_code($reset_code, $employee_id, '');

        if (!$account || !verify_mithenga_reset_signature($employee_id, $reset_code, $expires, $signature)) {
            $this->session->set_flashdata('error', 'This password reset link is invalid, expired, or has already been used.');
            redirect(site_url('Auth/forget_password'));
            return;
        }
        $this->session->set_userdata('admin_password_reset', array(
            'employee' => $employee_id,
            'code' => $reset_code,
            'expires' => $expires,
            'signature' => $signature,
        ));
        $this->load->view('forget_reset_password', array(
            'employeeid' => $employee_id,
            'acccesscode' => $account['AccessCode'],
        ));
    }

    public function complete_password_reset_link()
    {
        $employee_id = (int) $this->input->post('employeeid', TRUE);
        $reset_code = (string) $this->input->post('reset_code', TRUE);
        $expires = (int) $this->input->post('expires', TRUE);
        $signature = (string) $this->input->post('signature', TRUE);
        $password = (string) $this->input->post('password', TRUE);
        $confirmation = (string) $this->input->post('confirm_password', TRUE);
        $account = $this->User_access_model->check_user_code($reset_code, $employee_id, '');

        if (!$account || !verify_mithenga_reset_signature($employee_id, $reset_code, $expires, $signature)) {
            $this->session->set_flashdata('error', 'This password reset link is invalid, expired, or has already been used.');
            redirect(site_url('Auth/forget_password'));
            return;
        }
        $valid_password = strlen($password) >= 8
            && preg_match('/[a-z]/', $password) && preg_match('/[A-Z]/', $password)
            && preg_match('/\d/', $password) && preg_match('/[@$!%*?&]/', $password);
        if ($password !== $confirmation || !$valid_password) {
            $this->session->set_flashdata('error', 'Use at least 8 characters with uppercase, lowercase, a number, and a symbol.');
            redirect(site_url('Auth/forget_password'));
            return;
        }
        $this->User_access_model->update_auth($employee_id, array(
            'Password' => sha1($password),
            'reset_code' => NULL,
            'is_logged_in' => 'No',
        ));
        $this->session->set_flashdata('message', 'Your password was changed successfully. You can now sign in.');
        redirect(site_url('Auth'));
    }

function update_state(){
	$this->Loan_model->update_defaulters();
}
	public function logout(){
		$this->User_access_model->update($this->session->userdata('user_id'),array('is_logged_in'=>'No'));
		$this->session->sess_destroy();
		$this->index();
	}
    public function authenticate()
    {
        if ($this->input->method()!=='post') { show_error('Sign in using the login form.',405); return; }
        $result=$this->User_access_model->login_with_password($this->input->post('username'),$this->input->post('password'));
        if (!$result) {
            $this->session->set_flashdata('error','Username or password is incorrect.');
            redirect('Auth'); return;
        }
        $this->start_otp_login($result);
    }

    private function start_otp_login($account)
    {
        $this->session->unset_userdata(array('user_id','rand_id','username','Firstname','Lastname','RoleName','role','profile_photo','stamp','system_date','access'));
        $this->session->unset_userdata('pending_email_login');
        $this->session->sess_regenerate(true);
        $email=(string)($account['EmailAddress']??'');
        $phone=$this->otp_phone($account);
        if (!filter_var($email,FILTER_VALIDATE_EMAIL) && $phone==='') {
            $this->session->set_flashdata('error','Your account needs a valid email address or WhatsApp phone number. Please contact your administrator.');
            redirect('Auth'); return;
        }
        $this->session->set_userdata('pending_email_login',array('employee'=>(int)$account['Employee'],
            'secret'=>'','code_sent'=>false,'channel'=>filter_var($email,FILTER_VALIDATE_EMAIL)?'email':'whatsapp',
            'csrf'=>bin2hex(random_bytes(32)),'email'=>$email,'phone'=>$phone,
            'password_fingerprint'=>hash('sha256',$account['Password']),'expires'=>time()+600));
        redirect('Auth/otp');
    }

    private function otp_phone($account)
    {
        $this->load->helper('mithenga');
        $phone=normalize_mithenga_phone($account['PhoneNumber']??'');
        return preg_match('/^[1-9][0-9]{9,14}$/D',$phone) ? $phone : '';
    }

    private function otp_account_matches($pending,$account)
    {
        return $account && strcasecmp((string)$account['Status'],'AUTHORIZED')===0
            && hash_equals($pending['password_fingerprint'],hash('sha256',$account['Password']))
            && strcasecmp(trim($pending['email']),trim((string)($account['EmailAddress']??'')))===0
            && ($pending['phone']??'')===$this->otp_phone($account);
    }

    public function otp()
    {
        $this->output->set_header('Cache-Control: no-store, private');
        $pending=$this->session->userdata('pending_email_login');
        if (!is_array($pending)) { redirect('Auth'); return; }
        $destinations=array();
        if (filter_var($pending['email'],FILTER_VALIDATE_EMAIL)) {
            $parts=explode('@',$pending['email'],2);
            $destinations['email']='Email · '.substr($parts[0],0,1).'***@'.$parts[1];
        }
        if (!empty($pending['phone'])) $destinations['whatsapp']='WhatsApp · +'.substr($pending['phone'],0,3).' ••• '.substr($pending['phone'],-4);
        $this->load->view('auth/email_otp',array('pending'=>$pending,'destinations'=>$destinations));
    }

    private function otp_request()
    {
        if ($this->input->method()!=='post') { show_error('Verification requires the form.',405); return false; }
        $pending=$this->session->userdata('pending_email_login');
        $csrf=$this->input->post('otp_csrf');
        if (!is_array($pending) || !is_string($csrf) || !hash_equals($pending['csrf'],$csrf)) {
            show_error('Verification session is invalid. Please sign in again.',403); return false;
        }
        if (time()>=$pending['expires']) {
            $this->session->unset_userdata('pending_email_login');
            $this->session->set_flashdata('error','Your verification session expired. Please sign in again.');
            redirect('Auth'); return false;
        }
        $this->load->model('Login_otp_model','login_otp');
        return $pending;
    }

    public function otp_verify()
    {
        $pending=$this->otp_request(); if (!$pending) return;
        if (empty($pending['code_sent'])) {
            $this->session->set_flashdata('error','Choose a delivery method and send a code first.');
            redirect('Auth/otp'); return;
        }
        $verified=$this->login_otp->verify($pending['employee'],$pending['secret'],$this->input->post('code'));
        if (!$verified['ok']) {
            log_activity(array('user_id'=>$pending['employee'],'activity_cate'=>'logging','activity'=>'Sign-in OTP verification failed.'));
            $this->session->set_flashdata('error',$verified['message']); redirect('Auth/otp'); return;
        }
        $account=$this->User_access_model->check_user($pending['employee']);
        $result=$account ? (array)$account : array();
        $challenge=$verified['challenge'];
        if (!$this->otp_account_matches($pending,$result)
            || !hash_equals($challenge->password_fingerprint,hash('sha256',$result['Password']))
            || strcasecmp(trim($challenge->email),trim((string)($result['EmailAddress']??'')))!==0) {
            $this->session->unset_userdata('pending_email_login');
            $this->session->set_flashdata('error','Your account changed during sign-in. Please sign in again.');
            redirect('Auth'); return;
        }
        $this->complete_otp_login($result,$pending['channel']);
    }

    public function otp_resend()
    {
        $pending=$this->otp_request(); if (!$pending) return;
        $account=$this->User_access_model->check_user($pending['employee']);
        if (!$this->otp_account_matches($pending,$account ? (array)$account : array())) {
            $this->session->unset_userdata('pending_email_login');
            $this->session->set_flashdata('error','Your account changed. Please sign in again.');
            redirect('Auth'); return;
        }
        // Only a verified password may initiate another code, and only within
        // the original 10-minute challenge window. Resetting credentials cancels it.
        if (time()>=$pending['expires']) {
            $this->session->set_flashdata('error','Your verification session expired. Sign in again.');
            $this->session->unset_userdata('pending_email_login'); redirect('Auth'); return;
        }
        $channel=$this->input->post('channel');
        if (!is_string($channel) || !in_array($channel,array('email','whatsapp'),true)
            || ($channel==='email'&&!filter_var($pending['email'],FILTER_VALIDATE_EMAIL))
            || ($channel==='whatsapp'&&empty($pending['phone']))) {
            $this->session->set_flashdata('error','Select an available delivery method using your registered contact details.');
            redirect('Auth/otp'); return;
        }
        $secret=bin2hex(random_bytes(32));
        $code=str_pad((string)random_int(0,999999),6,'0',STR_PAD_LEFT);
        $issued=$this->login_otp->issue((array)$account,$secret,$code);
        if (!$issued['ok']) {
            $this->session->set_flashdata('error',$issued['message']); redirect('Auth/otp'); return;
        }
        $delivery_error='';
        try {
            if ($channel==='whatsapp') {
                $this->load->library('Login_otp_whatsapp');
                $sent=$this->login_otp_whatsapp->send($pending['phone'],$code);
                if (!$sent && method_exists($this->login_otp_whatsapp,'get_error')) $delivery_error=$this->login_otp_whatsapp->get_error();
            } else {
                $this->load->library('Login_otp_mailer');
                $sent=$this->login_otp_mailer->send($pending['email'],$code);
                if (!$sent && method_exists($this->login_otp_mailer,'get_error')) $delivery_error=$this->login_otp_mailer->get_error();
            }
        } catch (Throwable $e) { $sent=false; }
        $pending['channel']=$channel; $pending['code_sent']=(bool)$sent;
        $pending['secret']=$sent ? $secret : ''; $pending['csrf']=bin2hex(random_bytes(32));
        if (!$sent) {
            $this->login_otp->invalidate($pending['employee'],$secret);
            log_message('error','Staff sign-in OTP delivery failed via '.$channel.'.');
            $this->session->set_flashdata('error',($delivery_error ?: 'We could not send your code by '.($channel==='whatsapp'?'WhatsApp':'email').'. Try the other method or contact your administrator.').' Please wait 60 seconds before retrying.');
        } else {
            $pending['expires']=time()+600;
            log_activity(array('user_id'=>$pending['employee'],'activity_cate'=>'logging','activity'=>'Sign-in code sent via '.$channel.'. Login not yet completed.'));
        }
        $this->session->set_userdata('pending_email_login',$pending);
        redirect('Auth/otp');
    }

    public function otp_cancel()
    {
        $pending=$this->otp_request(); if (!$pending) return;
        $this->login_otp->invalidate($pending['employee'],$pending['secret']);
        $this->session->unset_userdata('pending_email_login');
        redirect('Auth');
    }

    private function complete_otp_login($result, $channel)
    {
        $rand_id=random_int(100000,999999);
        $updated=$this->db->where('Employee',$result['Employee'])->where('Status','AUTHORIZED')->where('Password',$result['Password'])->update('user_access',array('is_logged_in'=>$rand_id));
        if (!$updated || $this->db->affected_rows()!==1) { show_error('Sign-in could not be completed. Please try again.',503); return; }
        $sdate=$this->Sytem_date_model->get_active();
        $access=$this->Access_model->get_all_acces($result['Role']);
        $this->session->sess_regenerate(true);
        $this->session->unset_userdata('pending_email_login');
        $this->session->set_userdata(array('rand_id'=>$rand_id,'username'=>$result['AccessCode'],'user_id'=>$result['Employee'],
            'Firstname'=>$result['Firstname'],'Lastname'=>$result['Lastname'],'RoleName'=>$result['RoleName'],'role'=>$result['Role'],
            'profile_photo'=>$result['profile_photo'],'stamp'=>$result['server_date'],'system_date'=>$sdate ? $sdate->s_date : date('Y-m-d'),'access'=>$access));
        log_activity(array('user_id'=>$result['Employee'],'activity_cate'=>'logging','activity'=>'Logged in after password and '.$channel.' OTP verification.'));
        $this->session->set_flashdata('success','You have signed in successfully.');
        redirect('admin/index');
    }


    public function excel()
    {
        $this->load->helper('exportexcel');
        $namaFile = "districts.xls";
        $judul = "districts";
        $tablehead = 0;
        $tablebody = 1;
        $nourut = 1;
        //penulisan header
        header("Pragma: public");
        header("Expires: 0");
        header("Cache-Control: must-revalidate, post-check=0,pre-check=0");
        header("Content-Type: application/force-download");
        header("Content-Type: application/octet-stream");
        header("Content-Type: application/download");
        header("Content-Disposition: attachment;filename=" . $namaFile . "");
        header("Content-Transfer-Encoding: binary ");

        xlsBOF();

        $kolomhead = 0;
        xlsWriteLabel($tablehead, $kolomhead++, "No");
        xlsWriteLabel($tablehead, $kolomhead++, "District Name");
        xlsWriteLabel($tablehead, $kolomhead++, "District Code");
        xlsWriteLabel($tablehead, $kolomhead++, "Parent");
        xlsWriteLabel($tablehead, $kolomhead++, "Rcode");

        foreach ($this->Districts_model->get_all() as $data) {
            $kolombody = 0;

            //ubah xlsWriteLabel menjadi xlsWriteNumber untuk kolom numeric
            xlsWriteNumber($tablebody, $kolombody++, $nourut);
            xlsWriteLabel($tablebody, $kolombody++, $data->district_name);
            xlsWriteLabel($tablebody, $kolombody++, $data->district_code);
            xlsWriteNumber($tablebody, $kolombody++, $data->parent);
            xlsWriteLabel($tablebody, $kolombody++, $data->rcode);

            $tablebody++;
            $nourut++;
        }

        xlsEOF();
        exit();
    }
}
