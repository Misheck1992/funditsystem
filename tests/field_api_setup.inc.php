<?php
// Shared setup for the Field API tests (not a test itself: the runner only picks up tests/field-*.php).
// Real CRM models, real Field_auth_model, real has_access() and Sales Agent check; TEMPORARY tables only.
ob_start(); require __DIR__.'/fixed-deposit-number-regression.php'; ob_end_clean();
require APPPATH.'libraries/Crm_rule_exception.php';
require APPPATH.'helpers/common_queries_helper.php';
require APPPATH.'helpers/crm_helper.php';
foreach (array('Sales_agent_customers_model','Access_model','Crm_lead_model','Crm_duplicates_model','Crm_workflow_model',
    'Crm_application_model','Crm_document_model','Field_auth_model','Field_sync_model') as $mdl) require_once APPPATH.'models/'.$mdl.'.php';
require_once APPPATH.'libraries/Field_session.php';
require_once APPPATH.'libraries/Field_auth_exception.php';

foreach (array('database/crm_gateway.sql','database/crm_field_api.sql') as $f) {
    $sql=preg_replace('/CREATE TABLE IF NOT EXISTS/','CREATE TEMPORARY TABLE',file_get_contents(dirname(__DIR__).'/'.$f));
    foreach(preg_split('/;\s*\n/',$sql) as $chunk) {
        $code=trim(preg_replace('/^\s*--.*$/m','',$chunk));
        if(strpos($code,'CREATE TEMPORARY TABLE')===0) $db->query($code);
    }
}
$db->query("CREATE TEMPORARY TABLE user_access (id INT AUTO_INCREMENT PRIMARY KEY,AccessCode VARCHAR(20),Password VARCHAR(255),Employee INT,Status VARCHAR(20),is_logged_in VARCHAR(200))");
$db->query("CREATE TEMPORARY TABLE employees (id INT PRIMARY KEY,Firstname VARCHAR(50),Lastname VARCHAR(50),Role INT,Branch INT,profile_photo VARCHAR(200))");
$db->query("CREATE TEMPORARY TABLE roles (id INT PRIMARY KEY,RoleName VARCHAR(50))");
$db->query("CREATE TEMPORARY TABLE access (id INT AUTO_INCREMENT PRIMARY KEY,roleid INT,controllerid INT)");
$db->query("CREATE TEMPORARY TABLE menuitems (id INT AUTO_INCREMENT PRIMARY KEY,mid INT,label VARCHAR(200),method VARCHAR(200),sortt INT,show_menu VARCHAR(3))");
$db->query("CREATE TEMPORARY TABLE activity_logger (id INT AUTO_INCREMENT PRIMARY KEY,user_id INT,activity TEXT,activity_cate VARCHAR(50),old_data TEXT,new_data TEXT)");
$db->query('CREATE TEMPORARY TABLE individual_customers (id INT PRIMARY KEY,ClientId INT,Firstname VARCHAR(50),Middlename VARCHAR(50),Lastname VARCHAR(50),PhoneNumber VARCHAR(30),EmailAddress VARCHAR(100),Branch VARCHAR(200),approval_status VARCHAR(20),added_by VARCHAR(200))');
$db->query('CREATE TEMPORARY TABLE proofofidentity (id INT AUTO_INCREMENT PRIMARY KEY,IDType VARCHAR(30),IDNumber VARCHAR(40),ClientId INT)');
$db->query('CREATE TEMPORARY TABLE corporate_customers (id INT PRIMARY KEY,EntityName VARCHAR(100),RegistrationNumber VARCHAR(100),TaxIdentificationNumber VARCHAR(100),phone_number VARCHAR(30),contact_email VARCHAR(100),Branch VARCHAR(255),approval_status VARCHAR(20),added_by INT,category VARCHAR(20))');
$db->query('CREATE TEMPORARY TABLE branches (id INT PRIMARY KEY,Code VARCHAR(10),BranchName VARCHAR(50))');
$db->query('CREATE TEMPORARY TABLE loan_products (loan_product_id INT PRIMARY KEY,product_name VARCHAR(50),minimum_principal DECIMAL(18,2) NULL,maximum_principal DECIMAL(18,2) NULL,interest_min DECIMAL(8,2) NULL,interest_max DECIMAL(8,2) NULL)');
$db->query('CREATE TEMPORARY TABLE geo_countries (name VARCHAR(100) NOT NULL,id VARCHAR(2) NOT NULL,abv3 CHAR(3),code CHAR(3),slug VARCHAR(100))');
$db->query('CREATE TEMPORARY TABLE currencies (currency_id INT PRIMARY KEY,currency_code VARCHAR(5),currency_name VARCHAR(50))');

$db->query("INSERT INTO roles VALUES (3,'Sales Agent'),(4,'Loan Officer')");
$db->query("INSERT INTO employees VALUES (7,'Field','Agent',3,1,''),(8,'Other','Agent',3,1,''),(9,'Rev','Iewer',4,1,'')");
$db->query("INSERT INTO user_access (AccessCode,Password,Employee,Status) VALUES ('agent7',SHA1('pw'),7,'AUTHORIZED'),('agent8',SHA1('pw'),8,'AUTHORIZED'),('rev9',SHA1('pw'),9,'AUTHORIZED')");
$db->query("INSERT INTO menuitems (id,method) VALUES (50,'Crm_leads/edit')");
$db->query("INSERT INTO access (roleid,controllerid) VALUES (3,50),(4,50)");
$db->query("INSERT INTO branches VALUES (1,'B01','Main')");
$db->query("INSERT INTO loan_products VALUES (1,'Salary Advance',NULL,NULL,NULL,NULL)");
$db->query("INSERT INTO geo_countries VALUES ('Zambia','ZM','ZMB','894','zambia')");
$db->query("INSERT INTO currencies VALUES (1,'ZMW','Zambian Kwacha'),(2,'USD','US Dollar')");
$db->query("INSERT INTO individual_customers VALUES (1,501,'Mine','','Customer','0977','', '1','APPROVED','7'),(2,502,'Theirs','','Person','0966','','1','APPROVED','8'),(3,503,'Gone','','Away','0955','','1','Rejected','7')");
$db->query("INSERT INTO proofofidentity (IDType,IDNumber,ClientId) VALUES ('NATIONAL_IDENTITY_CARD','111111/11/1',501)");
$db->query("INSERT INTO corporate_customers VALUES (1,'Mine Ltd','REG-1','TIN','0211','a@b.c','1','APPROVED',7,'off_taker')");

function log_activity($data) { return get_instance()->db->insert('activity_logger',$data); }
$GLOBALS['logged']=array();
class CI_Controller { public function __construct() {} public function __get($name) {return get_instance()->$name;} }
$GLOBALS['admin_session']=new class {public $uid=9; public function userdata($k) {return $k==='user_id'?$this->uid:null;} public function set_flashdata($k,$v) {} public function flashdata($k) {return null;}};
$test_ci->session=$GLOBALS['admin_session'];
$test_ci->load=new class {
    public function library($n) {} public function database() {} public function helper($n) {}
    public function model($n) {
        $ci=get_instance();
        if (!isset($ci->$n)) $ci->$n=new $n();
    }
};
$test_ci->config=new class {
    private $c=array();
    public function load($f) {include APPPATH.'config/'.$f.'.php'; $this->c=array_merge($this->c,$config);}
    public function item($k) {return $this->c[$k]??null;}
};
$test_ci->input=new class {
    public function get($k=null,$x=null) {return $k===null?$GLOBALS['get']:($GLOBALS['get'][$k]??null);}
    public function post($k=null,$x=null) {return $k===null?$GLOBALS['post']:($GLOBALS['post'][$k]??null);}
    public function method() {return $GLOBALS['http'];}
};
require APPPATH.'controllers/Field_api.php';
class Test_field_api extends Field_api {
    protected function emit($status, $payload) { $GLOBALS['resp']=array($status,$payload); }
    protected function raw_body() { return json_encode($GLOBALS['body']); }
    protected function send_file($path, $mime, $name) { $GLOBALS['resp']=array(200,array('file'=>$path,'mime'=>$mime,'name'=>$name)); }
}
$GLOBALS['get']=array(); $GLOBALS['post']=array(); $GLOBALS['body']=array(); $GLOBALS['http']='get';

// Calls one Field API method as a tablet would; returns [status, payload as array].
function api($method, array $args=array(), $token=null, array $body=array(), $http='post', array $get=array()) {
    $GLOBALS['body']=$body; $GLOBALS['get']=$get; $GLOBALS['http']=$http; $GLOBALS['resp']=null;
    $_SERVER['HTTP_AUTHORIZATION']=$token===null?'':'Bearer '.$token;
    get_instance()->session=$GLOBALS['admin_session'];
    $c=new Test_field_api();
    call_user_func_array(array($c,$method),$args);
    get_instance()->session=$GLOBALS['admin_session'];
    $r=$GLOBALS['resp'];
    return array($r[0], json_decode(json_encode($r[1]),true));
}
function token_for($user) { list($s,$p)=api('sign_in',array(),null,array('username'=>$user,'password'=>'pw','device_id'=>'dev-'.$user,'device_name'=>'Tab')); return $p['token']; }
