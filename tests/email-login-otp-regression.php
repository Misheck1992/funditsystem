<?php
ob_start(); require __DIR__.'/fixed-deposit-number-regression.php'; ob_end_clean();
require APPPATH.'models/User_access_model.php';
require APPPATH.'models/Login_otp_model.php';
require APPPATH.'helpers/mithenga_helper.php';
$db->query('CREATE TEMPORARY TABLE user_access (Employee INT PRIMARY KEY,AccessCode VARCHAR(100),Password VARCHAR(255),Status VARCHAR(30),is_logged_in VARCHAR(100))');
$db->query('CREATE TEMPORARY TABLE employees (id INT PRIMARY KEY,Firstname VARCHAR(100),Lastname VARCHAR(100),EmailAddress VARCHAR(254),Role INT,profile_photo VARCHAR(255),server_date DATETIME)');
$db->query('CREATE TEMPORARY TABLE roles (id INT PRIMARY KEY,RoleName VARCHAR(100))');
$db->query("INSERT INTO roles VALUES (2,'Administrator')");
$db->query("INSERT INTO employees VALUES (72,'Test','User','staff@example.test',2,'avatar.png','2026-01-01 00:00:00')");
$db->query("ALTER TABLE employees ADD PhoneNumber VARCHAR(30) DEFAULT '+260971234567'");
$db->insert('user_access',array('Employee'=>72,'AccessCode'=>'testuser','Password'=>sha1('Correct123!'),'Status'=>'AUTHORIZED','is_logged_in'=>'No'));
$schema=file_get_contents(dirname(__DIR__).'/database/email_login_otp.sql');
$db->query(str_replace('CREATE TABLE IF NOT EXISTS','CREATE TEMPORARY TABLE',$schema));
class TestLoginOtp extends Login_otp_model { public $clock; protected function now() {return $this->clock;} }
class CI_Controller { public function __construct() {} public function __get($key) {return get_instance()->$key;} }
class OtpRedirect extends RuntimeException {}
function redirect($route) { throw new OtpRedirect($route); }
function log_activity($event) {$GLOBALS['otp_audit'][]=$event; return true;}
require APPPATH.'controllers/Auth.php';
require APPPATH.'controllers/Login.php';
$otp=new TestLoginOtp(); $otp->clock=time();
$test_ci->User_access_model=new User_access_model();
$test_ci->session=new class {
    public $values=array(); public $flash=array(); public $regenerations=0;
    public function userdata($key) {return $this->values[$key]??null;}
    public function set_userdata($key,$value=null) {if(is_array($key))$this->values=array_merge($this->values,$key);else $this->values[$key]=$value;}
    public function unset_userdata($keys) {foreach((array)$keys as $key)unset($this->values[$key]);}
    public function sess_regenerate($destroy=false) {$this->regenerations++;}
    public function set_flashdata($key,$value) {$this->flash[$key]=$value;}
    public function flashdata($key) {return $this->flash[$key]??null;}
};
$test_ci->input=new class {public $post=array(); public function post($key,$clean=false){return $this->post[$key]??null;} public function method(){return 'post';}};
$mail=new class {public $sent=array(); public $fail=false; public function send($to,$code){$this->sent[]=array('to'=>$to,'code'=>$code);return !$this->fail;}};
$whatsapp=clone $mail;
$test_ci->load=new class {
    public function helper($name){}
    public function model($name,$alias=null){if($name==='Login_otp_model')get_instance()->login_otp=$GLOBALS['otp'];}
    public function library($name){if($name==='Login_otp_mailer')get_instance()->login_otp_mailer=$GLOBALS['mail'];if($name==='Login_otp_whatsapp')get_instance()->login_otp_whatsapp=$GLOBALS['whatsapp'];}
};
$test_ci->Sytem_date_model=new class {public function get_active(){return (object)array('s_date'=>'2026-11-30');}};
$test_ci->Access_model=new class {public function get_all_acces($role){return array((object)array('controllerid'=>1));}};
$test_ci->output=new class {public function set_header($value){}};
$auth=(new ReflectionClass('Auth'))->newInstanceWithoutConstructor();
function auth_call($method){try{$GLOBALS['auth']->$method();return '';}catch(OtpRedirect $e){return $e->getMessage();}}
function fresh_login($channel='email',$send=true){
    $ci=get_instance();$ci->session->values=array();$GLOBALS['otp']->clock=time();
    $ci->db->query('DELETE FROM auth_login_otps');$GLOBALS['mail']->fail=false;$GLOBALS['whatsapp']->fail=false;
    $ci->input->post=array('username'=>'testuser','password'=>'Correct123!');
    $before=count($GLOBALS['mail']->sent)+count($GLOBALS['whatsapp']->sent);
    $route=auth_call('authenticate');
    check_sales(count($GLOBALS['mail']->sent)+count($GLOBALS['whatsapp']->sent)===$before&&!$ci->session->userdata('user_id'),'Password step only presents delivery choice; no OTP or authenticated session created yet');
    if(!$send)return $route;
    $ci->input->post=array('channel'=>$channel,'otp_csrf'=>$ci->session->userdata('pending_email_login')['csrf']);
    return auth_call('otp_resend');
}
check_sales(fresh_login()==='Auth/otp','Password success redirects to OTP');
check_sales(!$test_ci->session->userdata('user_id')&&!$test_ci->session->userdata('access'),'Password alone grants no authenticated session or permissions');
check_sales($db->get('user_access')->row()->is_logged_in==='No','Password alone does not mark account logged in');
$pending=$test_ci->session->userdata('pending_email_login');$code=end($mail->sent)['code'];
$stored=$db->get('auth_login_otps')->row();
check_sales($stored->code_hash!==$code&&hash_equals($stored->code_hash,hash_hmac('sha256',$code,$pending['secret'])),'DB stores keyed code hash, not plaintext OTP');
$test_ci->input->post=array('otp_csrf'=>$pending['csrf'],'code'=>$code==='000000'?'000001':'000000');
check_sales(auth_call('otp_verify')==='Auth/otp'&&!$test_ci->session->userdata('user_id'),'Incorrect code cannot authenticate');
$test_ci->input->post['code']=$code;
check_sales(auth_call('otp_verify')==='admin/index'&&(int)$test_ci->session->userdata('user_id')===72,'Correct OTP completes login');
check_sales($test_ci->session->regenerations>=2&&!$test_ci->session->userdata('pending_email_login'),'Session rotates and pending state clears on success');
$test_ci->session->values=array('pending_email_login'=>$pending);
check_sales(auth_call('otp_verify')==='Auth/otp'&&!$test_ci->session->userdata('user_id'),'Consumed code cannot be replayed');
fresh_login();$pending=$test_ci->session->userdata('pending_email_login');$code=end($mail->sent)['code'];$otp->clock+=601;
$test_ci->input->post=array('otp_csrf'=>$pending['csrf'],'code'=>$code);
check_sales(auth_call('otp_verify')==='Auth/otp'&&!$test_ci->session->userdata('user_id'),'Expired OTP rejected');
fresh_login();$old=$test_ci->session->userdata('pending_email_login');$oldcode=end($mail->sent)['code'];
$test_ci->input->post=array('channel'=>'email','otp_csrf'=>$old['csrf']);$sendcount=count($mail->sent);
check_sales(auth_call('otp_resend')==='Auth/otp'&&count($mail->sent)===$sendcount,'Resend cooldown enforced');
check_sales($test_ci->session->userdata('pending_email_login')['secret']===$old['secret'],'Early resend preserves usable original challenge');
$otp->clock+=61;
check_sales(auth_call('otp_resend')==='Auth/otp'&&count($mail->sent)===$sendcount+1,'Resend after cooldown sends fresh code');
check_sales(!$otp->verify(72,$old['secret'],$oldcode)['ok'],'Resend invalidates old challenge');
fresh_login();$pending=$test_ci->session->userdata('pending_email_login');$correct=end($mail->sent)['code'];
$wrong=$correct==='111111'?'222222':'111111';
for($i=0;$i<5;$i++)check_sales(!$otp->verify(72,$pending['secret'],$wrong)['ok'],'Wrong guess rejected');
check_sales(!$otp->verify(72,$pending['secret'],$correct)['ok'],'Five wrong guesses lock challenge');
$otp->clock+=61;$account=$test_ci->User_access_model->login_with_password('testuser','Correct123!');
check_sales(!$otp->issue($account,bin2hex(random_bytes(32)),'123456')['ok'],'Resend cannot reset failed-attempt limit');
fresh_login();$pending=$test_ci->session->userdata('pending_email_login');$code=end($mail->sent)['code'];
$db->where('Employee',72)->update('user_access',array('Status'=>'DISABLED'));
$test_ci->input->post=array('otp_csrf'=>$pending['csrf'],'code'=>$code);
check_sales(auth_call('otp_verify')==='Auth'&&!$test_ci->session->userdata('user_id'),'Disabled account rejected even after correct OTP');
$db->where('Employee',72)->update('user_access',array('Status'=>'AUTHORIZED'));
fresh_login();$pending=$test_ci->session->userdata('pending_email_login');$otp->clock+=61;
$db->where('Employee',72)->update('user_access',array('Password'=>sha1('Changed123!')));
$test_ci->input->post=array('channel'=>'email','otp_csrf'=>$pending['csrf']);
check_sales(auth_call('otp_resend')==='Auth'&&!$test_ci->session->userdata('pending_email_login'),'Password change cancels pending resend authorization');
$db->where('Employee',72)->update('user_access',array('Password'=>sha1('Correct123!')));
fresh_login();$pending=$test_ci->session->userdata('pending_email_login');
$test_ci->input->post=array('otp_csrf'=>'forged','code'=>end($mail->sent)['code']);
try{auth_call('otp_verify');throw new LogicException('CSRF should fail');}catch(RuntimeException $e){check_sales(strpos($e->getMessage(),'session is invalid')!==false,'OTP CSRF nonce required');}
$db->query('DELETE FROM auth_login_otps');$test_ci->session->values=array();$mail->fail=true;
$test_ci->input->post=array('username'=>'testuser','password'=>'Correct123!');
check_sales(auth_call('authenticate')==='Auth/otp','Password step works before mail is sent');
$pending=$test_ci->session->userdata('pending_email_login');
$test_ci->input->post=array('channel'=>'email','otp_csrf'=>$pending['csrf']);
check_sales(auth_call('otp_resend')==='Auth/otp'&&!$test_ci->session->userdata('user_id')&&!$test_ci->session->userdata('pending_email_login')['code_sent'],'Mail failure cannot authenticate and preserves channel choice');
check_sales($db->get('auth_login_otps')->row()->consumed_at!==null,'Failed-delivery code invalidated');
$legacy=(new ReflectionClass('Login'))->newInstanceWithoutConstructor();
try{$legacy->auth();}catch(OtpRedirect $e){check_sales($e->getMessage()==='Auth','Legacy password-only route redirects to OTP login');}
$test_ci->input->post=array('employeeid'=>72,'password'=>'Hacked123!');
check_sales(auth_call('reset_password_user')==='Auth/forget_password','Unverified password reset cannot bypass login');
echo "Email OTP login gating, expiry, replay, resends, throttling, account changes, CSRF and fail-closed mail delivery passed.\n";
require APPPATH.'libraries/Login_otp_mailer.php';
$test_ci->config=new class {
    public $values=array('otp_smtp_user'=>'funditotp@fundit-zm.com','otp_smtp_password'=>'test-only-password',
        'otp_smtp_host'=>'mail.fundit-zm.com','otp_smtp_port'=>465);
    public function load($name){}
    public function item($key){return $this->values[$key]??false;}
};
$fake_email=new class {
    public $config; public $recipient; public $body;
    public $success=true;public $diagnostic='';
    public function initialize($config){$this->config=$config;}
    public function from($address,$name){}
    public function to($address){$this->recipient=$address;}
    public function subject($subject){}
    public function message($body){$this->body=$body;}
    public function send($clear){
        $options=stream_context_get_options(stream_context_get_default());
        check_sales($options['ssl']['verify_peer']&&$options['ssl']['verify_peer_name']&&!$options['ssl']['allow_self_signed'],'OTP TLS verification enforced even after insecure legacy mail');
        return $this->success;
    }
    public function print_debugger($include){check_sales($include===array(),'SMTP diagnostic excludes OTP body, subject and headers');return $this->diagnostic;}
};
class TestOtpMailer extends Login_otp_mailer {protected function client(){return $GLOBALS['fake_email'];}}
$mailer=new TestOtpMailer();
stream_context_set_default(array('ssl'=>array('verify_peer'=>false,'verify_peer_name'=>false,'allow_self_signed'=>true)));
check_sales($mailer->send('staff@example.test','123456'),'Dedicated OTP mailer reports email transport success');
check_sales($fake_email->config['smtp_port']===465&&$fake_email->config['smtp_crypto']==='ssl'&&$fake_email->recipient==='staff@example.test'&&strpos($fake_email->body,'123456')!==false,'OTP uses specified secure SMTP mailbox and email body');
$db->query('CREATE TEMPORARY TABLE settings (settings_id INT,email_user VARCHAR(254),email_pass VARCHAR(255))');
$db->query("INSERT INTO settings VALUES (1,'other@example.test','unrelated-test-password')");
$test_ci->config->values['otp_smtp_password']='';
check_sales(!$mailer->send('staff@example.test','123456'),'Missing OTP password cannot fall back to a different mailbox');
check_sales($mailer->get_error_code()==='SMTP_PASSWORD_MISSING','Missing mailbox password has a distinct safe error');
$test_ci->config->values['otp_smtp_password']='test-only-password';$fake_email->success=false;
foreach(array(
    array('SMTP_AUTH_FAILED','250-AUTH LOGIN PLAIN; 250 STARTTLS; 535 Incorrect authentication data. Password: test-only-password OTP: 123456'),
    array('SMTP_TLS_FAILED','SSL operation failed: certificate verify failed'),
    array('SMTP_CONNECTION_FAILED','Connection timed out'),
    array('SMTP_REJECTED','250-AUTH LOGIN PLAIN; 250 STARTTLS; 550 Sender rejected'),
    array('SMTP_LIMITED','250-AUTH LOGIN PLAIN; 250 STARTTLS; 452 Daily quota exceeded')
) as $case){
    $fake_email->diagnostic=$case[1];
    check_sales(!$mailer->send('staff@example.test','123456')&&$mailer->get_error_code()===$case[0],'SMTP failure classified without mistaking advertised capabilities for errors');
    check_sales(strpos($mailer->get_error(),'123456')===false&&strpos($mailer->get_error(),'test-only-password')===false,'SMTP diagnostics do not expose OTPs or passwords');
}
$fake_email->success=true;
function base_url($path=''){return '/'.$path;}
function site_url($path=''){return '/'.$path;}
$pending=array('csrf'=>'test-csrf','secret'=>'must-not-render-secret','code_sent'=>true,'channel'=>'email');$destinations=array('email'=>'Email · s***@example.test','whatsapp'=>'WhatsApp · +260 ••• 4567');
$view=function()use($pending,$destinations){ob_start();require APPPATH.'views/auth/email_otp.php';return ob_get_clean();};
$view_object=new CI_Controller();$bound=$view->bindTo($view_object,CI_Controller::class);$html=$bound();
check_sales(strpos($html,'Verify and sign in')!==false&&strpos($html,'must-not-render-secret')===false,'OTP form renders without exposing challenge secret');
echo "OTP SMTP configuration, TLS enforcement, missing-password failure and verification UI passed.\n";
$email_before=count($mail->sent);
check_sales(fresh_login('whatsapp',false)==='Auth/otp','WhatsApp option available after password check');
$pending=$test_ci->session->userdata('pending_email_login');
$test_ci->input->post=array('channel'=>'whatsapp','otp_csrf'=>$pending['csrf'],'phone'=>'265999999999','email'=>'attacker@example.test');
check_sales(auth_call('otp_resend')==='Auth/otp'&&count($mail->sent)===$email_before,'WhatsApp selection does not send email');
$pending=$test_ci->session->userdata('pending_email_login');$delivered=end($whatsapp->sent);
check_sales($delivered['to']==='260971234567','Posted destination ignored; code goes only to registered staff phone');
$test_ci->input->post=array('otp_csrf'=>$pending['csrf'],'code'=>$delivered['code']);
check_sales(auth_call('otp_verify')==='admin/index'&&(int)$test_ci->session->userdata('user_id')===72,'WhatsApp OTP completes login');
$audit=end($GLOBALS['otp_audit']);check_sales(strpos($audit['activity'],'whatsapp OTP')!==false,'Login audit records selected channel');
fresh_login();$old=$test_ci->session->userdata('pending_email_login');$oldcode=end($mail->sent)['code'];
$otp->clock+=61;$test_ci->input->post=array('channel'=>'whatsapp','otp_csrf'=>$old['csrf']);
check_sales(auth_call('otp_resend')==='Auth/otp','User can switch from email to WhatsApp after cooldown');
check_sales(!$otp->verify(72,$old['secret'],$oldcode)['ok'],'Switching delivery channel invalidates old code');
$current=$test_ci->session->userdata('pending_email_login');
check_sales($current['channel']==='whatsapp','Chosen channel retained for verification');
$db->where('id',72)->update('employees',array('PhoneNumber'=>'+260971111111'));
$test_ci->input->post=array('otp_csrf'=>$current['csrf'],'code'=>end($whatsapp->sent)['code']);
check_sales(auth_call('otp_verify')==='Auth'&&!$test_ci->session->userdata('user_id'),'Changing registered phone invalidates pending verification');
$db->where('id',72)->update('employees',array('PhoneNumber'=>'+260971234567','EmailAddress'=>''));
check_sales(fresh_login('whatsapp')==='Auth/otp','Staff without email can use registered WhatsApp number');
$pending=$test_ci->session->userdata('pending_email_login');
$test_ci->input->post=array('otp_csrf'=>$pending['csrf'],'code'=>end($whatsapp->sent)['code']);
check_sales(auth_call('otp_verify')==='admin/index','WhatsApp-only profile can authenticate');
$db->where('id',72)->update('employees',array('PhoneNumber'=>'','EmailAddress'=>'staff@example.test'));
fresh_login('email',false);$pending=$test_ci->session->userdata('pending_email_login');
$test_ci->input->post=array('channel'=>'whatsapp','otp_csrf'=>$pending['csrf']);
check_sales(auth_call('otp_resend')==='Auth/otp'&&$db->count_all('auth_login_otps')===0,'Cannot select WhatsApp without a registered phone');
$test_ci->input->post=array('channel'=>'sms','otp_csrf'=>$pending['csrf']);
check_sales(auth_call('otp_resend')==='Auth/otp'&&$db->count_all('auth_login_otps')===0,'Unsupported channel refused');
$db->where('id',72)->update('employees',array('PhoneNumber'=>'+260971234567'));
fresh_login('whatsapp',false);$pending=$test_ci->session->userdata('pending_email_login');$whatsapp->fail=true;
$test_ci->input->post=array('channel'=>'whatsapp','otp_csrf'=>$pending['csrf']);
check_sales(auth_call('otp_resend')==='Auth/otp'&&!$test_ci->session->userdata('user_id')&&!$test_ci->session->userdata('pending_email_login')['code_sent'],'WhatsApp failure leaves login unauthenticated and channel selector accessible');
check_sales($db->get('auth_login_otps')->row()->consumed_at!==null,'Failed WhatsApp delivery invalidates code');
fresh_login('email',false);$pending=$test_ci->session->userdata('pending_email_login');
$test_ci->input->post=array('otp_csrf'=>$pending['csrf'],'code'=>'123456');
check_sales(auth_call('otp_verify')==='Auth/otp'&&!$test_ci->session->userdata('user_id'),'Verification before selecting and sending a code cannot log in');
require APPPATH.'libraries/Login_otp_whatsapp.php';
class TestOtpWhatsApp extends Login_otp_whatsapp {
    public $last; public $success=true;
    protected function deliver($phone,$message){$this->last=array($phone,$message);return array('success'=>$this->success);}
}
$sender=new TestOtpWhatsApp();
check_sales($sender->send('260971234567','123456')&&strpos($sender->last[1],'123456')!==false,'WhatsApp OTP sender forwards code through existing Mithenga transport');
$sender->success=false;check_sales(!$sender->send('260971234567','123456'),'Mithenga failure is not reported as delivery success');
check_sales(!$sender->send('invalid','123456'),'WhatsApp sender rejects invalid phone');
echo "Email/WhatsApp selection, registered-recipient binding, switching, delivery failure, phone changes and WhatsApp-only login passed.\n";
foreach(array('+265990426170','00265990426170','265990426170',' +265 990 426 170 ') as $number){
    check_sales(normalize_mithenga_phone($number)==='265990426170','Existing Malawi country code is preserved');
    $sender->success=true;
    check_sales($sender->send($number,'123456')&&$sender->last[0]==='265990426170','OTP sender accepts international +, 00 and digits-only formats');
}
check_sales(normalize_mithenga_phone('+260971234567')==='260971234567'&&normalize_mithenga_phone('0971234567')==='260971234567','Zambian and local default formats remain supported');
$db->where('id',72)->update('employees',array('PhoneNumber'=>'+265990426170'));
fresh_login('whatsapp');
check_sales(end($whatsapp->sent)['to']==='265990426170','Full OTP login sends to registered +265 number without replacing its country code');
$pending=$test_ci->session->userdata('pending_email_login');
$test_ci->input->post=array('otp_csrf'=>$pending['csrf'],'code'=>end($whatsapp->sent)['code']);
check_sales(auth_call('otp_verify')==='admin/index','International-number WhatsApp OTP verifies successfully');
echo "International WhatsApp +265 recipient normalization, sending and OTP verification passed.\n";
foreach(array(array('messageId'=>'top-id'),array('data'=>array('id'=>'nested-id')),array('message_id'=>'other-id')) as $response){
    check_sales(mithenga_send_result(201,json_encode($response),'265990426170')['success'],'Accepted gateway response IDs are recognized');
}
$failure=mithenga_send_result(402,json_encode(array('error'=>'Insufficient balance','code'=>'INSUFFICIENT_CREDIT')),'265990426170');
check_sales(!$failure['success']&&$failure['error_code']==='INSUFFICIENT_CREDIT'&&$failure['error']==='Insufficient balance','Provider error field and code are retained');
check_sales(!mithenga_send_result(200,'{"success":false,"messageId":"not-delivered"}','265990426170')['success'],'Explicit provider failure cannot be mistaken for success');
check_sales(!mithenga_send_result(200,'not-json','265990426170')['success'],'Invalid gateway response fails closed');
$test_ci->config->values['otp_whatsapp_account_id']=36;
$test_ci->config->values['otp_whatsapp_template']='sygenius_otp';
$test_ci->config->values['otp_whatsapp_language']='en';
class TestOtpTemplateWhatsApp extends Login_otp_whatsapp {
    public $phone;public $options;public $response=array('success'=>true,'message_id'=>'gateway-id');
    protected function request($phone,$options){$this->phone=$phone;$this->options=$options;return $this->response;}
}
$template_sender=new TestOtpTemplateWhatsApp();
check_sales($template_sender->send('+265990426170','123456'),'Template sender accepts international recipient');
check_sales($template_sender->phone==='265990426170'&&$template_sender->options['account_id']===36,'Dedicated Fundit sender overrides unrelated global account');
$template=$template_sender->options['template'];
check_sales($template['name']==='sygenius_otp'&&$template['language']==='en','Approved authentication template and language selected');
check_sales($template['components'][0]['parameters'][0]['text']==='123456'&&$template['components'][1]['parameters'][0]['text']==='123456','Code is supplied to both body and copy-code button');
$template_sender->response=array('success'=>false,'http_code'=>402,'error_code'=>'INSUFFICIENT_CREDIT','error'=>'Sensitive response 123456 test-api-key');
check_sales(!$template_sender->send('265990426170','123456')&&strpos($template_sender->get_error(),'credit')!==false,'Insufficient credit produces actionable delivery error');
check_sales(strpos($template_sender->get_error(),'123456')===false&&strpos($template_sender->get_error(),'test-api-key')===false,'OTP and API key are never exposed in delivery error');
echo "Dedicated Fundit account, approved OTP template, gateway response parsing and safe delivery diagnostics passed.\n";
