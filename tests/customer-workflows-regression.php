<?php
ob_start(); require __DIR__ . '/sales-agent-customers-regression.php'; ob_end_clean();
function site_url($path) { return 'http://localhost/funditsystem/' . $path; }
function base_url($path='') { return site_url($path); }
function set_value($field,$default='') { return $_POST[$field] ?? $default; }
function get_all_by_id($table,$field,$value) { return array(); }
function get_by_id($table,$field,$value) { return (object)array('customer_approval'=>'No'); }
$workflow_audit = array();
function log_activity($data) { $GLOBALS['workflow_audit'][] = $data; }
class CustomerRedirect extends RuntimeException {}
function redirect($target) { throw new CustomerRedirect($target); }
require APPPATH . 'controllers/Individual_customers.php';
require APPPATH . 'controllers/Corporate_customers.php';
require BASEPATH . 'libraries/Form_validation.php';
$test_ci->input=new class {
    public function post($key,$clean=false) { return $_POST[$key] ?? null; }
    public function method() { return 'post'; }
};
$test_ci->session=new class {
    public $flash=array();
    public function userdata($key) { return $key==='user_id' ? 102 : ''; }
    public function set_flashdata($key,$value) { $this->flash[$key]=$value; }
};
$test_ci->load=new class {
    public $views=array();
    public function helper($name) {}
    public function model($name,$alias=null) {}
    public function library($name,$config=null) {}
    public function view($name,$data=null,$return=false) { $this->views[]=$name; return ''; }
};
$test_ci->lang=new class {
    private $messages=array();
    public function load($file) { $lang=array(); require BASEPATH . 'language/english/' . $file . '_lang.php'; $this->messages=$lang; }
    public function line($name) { return $this->messages[$name] ?? false; }
};
$test_ci->toaster=new class {
    public function success($message) { get_instance()->session->set_flashdata('success',$message); }
    public function error($message) { get_instance()->session->set_flashdata('error',$message); }
};
$customer_store=new class {
    public $rows=array(); public $fail=false;
    public function count_it() { return count($this->rows); }
    public function insert($data) { if ($this->fail) return false; $this->rows[]=$data; return count($this->rows); }
};
$test_ci->Corporate_customers_model=clone $customer_store;
$test_ci->Individual_customers_model=clone $customer_store;
$generic_insert=new class { public function insert($data) { return 1; } };
foreach (array('Account_model','Proofofidentity_model','Bank_model','File_folders_model','File_library_model','File_folder_mapping_model') as $name) $test_ci->$name=$generic_insert;
$test_ci->Access_model=new class { public function assets($a,$id) {} };
$individual=(new ReflectionClass('Individual_customers'))->newInstanceWithoutConstructor();
$corporate=(new ReflectionClass('Corporate_customers'))->newInstanceWithoutConstructor();
$company='Registration Test ' . bin2hex(random_bytes(4));
$directory=APPPATH . '../uploads/' . $company;
$valid_corporate=array('EntityName'=>$company,'DateOfIncorporation'=>'2020-01-01','TaxIdentificationNumber'=>'TPIN1',
    'Country'=>'ZM','Branch'=>'1','contact_email'=>'customer@example.com','phone_country_code'=>'+260','phone_number_input'=>'971234567',
    'category'=>'client','entity_type'=>'Limited Company','financial_year_end'=>'');
$_FILES=array();
try {
    $_POST=$valid_corporate;
    $test_ci->form_validation=new CI_Form_validation();
    try { $corporate->create_act(); throw new RuntimeException('Expected success redirect'); }
    catch (CustomerRedirect $e) { check_sales($e->getMessage()===site_url('corporate_customers'),'Corporate success returns to customer list, including no shareholder input'); }
    check_sales(count($test_ci->Corporate_customers_model->rows)===1,'Valid corporate creation saves a record');
    check_sales($test_ci->Corporate_customers_model->rows[0]['financial_year_end']===null,'Blank optional DATE must be NULL');
    check_sales(!empty($test_ci->session->flash['success']),'Corporate success message set');
    check_sales(count($workflow_audit)===1 && $workflow_audit[0]['new_data']['customer_id']===1, 'Corporate registration audit identifies saved customer');
    $_POST=$valid_corporate; $_POST['contact_email']='invalid';
    $test_ci->form_validation=new CI_Form_validation(); $test_ci->load->views=array();
    $corporate->create_act();
    check_sales(count($test_ci->Corporate_customers_model->rows)===1 && $test_ci->form_validation->error_string()!=='','Corporate validation fails without inserting and exposes errors');
    $_POST=array('Title'=>'Mr','Firstname'=>'New','Lastname'=>'Customer','Gender'=>'Male','DateOfBirth'=>'1990-01-01',
        'EmailAddress'=>'new@example.com','phone_country_code'=>'+260','phone_number_input'=>'971234567',
        'Province'=>'Province','City'=>'City','Profession'=>'Employee','SourceOfIncome'=>'Salary','GrossMonthlyIncome'=>'1000','Branch'=>'1');
    $test_ci->form_validation=new CI_Form_validation();
    try { $individual->create_action(); throw new RuntimeException('Expected individual redirect'); }
    catch (CustomerRedirect $e) { check_sales($e->getMessage()===site_url('individual_customers'),'Individual success returns to customer list'); }
    check_sales(count($test_ci->Individual_customers_model->rows)===1 && !empty($test_ci->session->flash['success']),'Individual creation succeeds without optional bank rows');
    $test_ci->Individual_customers_model->fail=true;
    $audit_count = count($workflow_audit);
    $test_ci->form_validation=new CI_Form_validation();
    $individual->create_action();
    check_sales(!empty($test_ci->session->flash['error']),'Failed insert produces error feedback');
    check_sales(count($workflow_audit)===$audit_count, 'Failed registration must not create a successful registration event');
} finally {
    if (is_dir($directory)) rmdir($directory); // Only the empty, uniquely named test folder.
}
echo "Real registration controllers passed valid, invalid and failed-save flows.\n";
$test_ci->Individual_customers_model=new Individual_customers_model();
$test_ci->Corporate_customers_model=(new ReflectionClass('Corporate_customers_model'))->newInstanceWithoutConstructor();
$test_ci->Account_model=new class { public function update_approval($id,$data) {} };
foreach (array($individual,$corporate) as $approver) {
    $tracking_permission=false; $denied=false;
    try { $approver->approval_action(1000); } catch (RuntimeException $e) { $denied=strpos($e->getMessage(),'permission')!==false; }
    check_sales($denied,'Approval requires existing approval permission');
    $tracking_permission=true;
    $_POST=array('return_to_customer'=>'1');
    try { $approver->approval_action(1000); throw new RuntimeException('Expected detail redirect'); }
    catch (CustomerRedirect $e) { check_sales(strpos($e->getMessage(),'/1000')!==false,'Detail approval returns to same customer'); }
}
check_sales($db->where('id',1000)->get('individual_customers')->row()->approval_status==='Approved','Individual detail approval saved');
check_sales($db->where('id',1000)->get('corporate_customers')->row()->approval_status==='Approved','Corporate detail approval saved');
echo "Individual and corporate detail approvals passed permission and status checks.\n";
