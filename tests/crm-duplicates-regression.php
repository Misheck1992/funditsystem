<?php
ob_start(); require __DIR__.'/fixed-deposit-number-regression.php'; ob_end_clean();
require APPPATH.'libraries/Crm_rule_exception.php';
require APPPATH.'models/Crm_lead_model.php';
require APPPATH.'models/Crm_duplicates_model.php';
$sql=file_get_contents(dirname(__DIR__).'/database/crm_gateway.sql');
$sql=preg_replace('/CREATE TABLE IF NOT EXISTS/','CREATE TEMPORARY TABLE',$sql);
foreach(preg_split('/;\s*\n/',$sql) as $chunk) {
    $code=trim(preg_replace('/^\s*--.*$/m','',$chunk));
    if(strpos($code,'CREATE TEMPORARY TABLE')===0) $db->query($code);
}
$db->query('CREATE TEMPORARY TABLE individual_customers (id INT PRIMARY KEY,ClientId INT,Firstname VARCHAR(50),Middlename VARCHAR(50),Lastname VARCHAR(50),PhoneNumber VARCHAR(30),EmailAddress VARCHAR(100),approval_status VARCHAR(20),added_by INT)');
$db->query('CREATE TEMPORARY TABLE proofofidentity (id INT AUTO_INCREMENT PRIMARY KEY,IDType VARCHAR(30),IDNumber VARCHAR(40),ClientId INT)');
$db->query('CREATE TEMPORARY TABLE corporate_customers (id INT PRIMARY KEY,EntityName VARCHAR(100),RegistrationNumber VARCHAR(100),TaxIdentificationNumber VARCHAR(100),phone_number VARCHAR(30),contact_email VARCHAR(100),approval_status VARCHAR(20),added_by INT)');
$db->query('CREATE TEMPORARY TABLE activity_logger (id INT AUTO_INCREMENT PRIMARY KEY,user_id INT,activity TEXT,activity_cate VARCHAR(50),old_data TEXT,new_data TEXT)');
$GLOBALS['uid']=5; $GLOBALS['agent']=false;
function log_activity($data) {return get_instance()->db->insert('activity_logger',$data);}
$test_ci->session=new class {public function userdata($key) {return $GLOBALS['uid'];}};
$test_ci->Sales_agent_customers_model=new class {public function is_sales_agent() {return $GLOBALS['agent'];}};
$test_ci->config=new class {
    private $c=array();
    public function load($f) {include APPPATH.'config/'.$f.'.php'; $this->c=array_merge($this->c,$config);}
    public function item($k) {return $this->c[$k]??null;}
};
$test_ci->load=new class {public function helper($n) {} public function model($n) {}};
$m=new Crm_lead_model();
require APPPATH.'models/Crm_workflow_model.php';
$d=new Crm_duplicates_model();
$test_ci->Crm_lead_model=$m; $test_ci->Crm_duplicates_model=$d;
$test_ci->Crm_workflow_model=new Crm_workflow_model(); $test_ci->Crm_workflow_model->Crm_lead_model=$m;

check_sales($d->normalise_phone('0977 123 456')==='977123456'&&$d->normalise_phone('+260977123456')==='977123456'&&$d->normalise_phone('977123456')==='977123456','Phone normalised');
check_sales($d->normalise_id('123456/10/1')==='123456101'&&$d->normalise_id('ab-12 c')==='AB12C','ID normalised');

$db->query("INSERT INTO individual_customers VALUES (1,501,'Ann','M','Banda','0977 111 222','ann@x.com','APPROVED',5),(2,502,'Bob','','Phiri','+260977123456','bob@x.com','Not Approved',5),(3,503,'Cy','','Zulu','12345','','APPROVED',5)");
$db->query("INSERT INTO proofofidentity (IDType,IDNumber,ClientId) VALUES ('NRC','123456101',501),('NRC','',502),('NRC','',503)");
$db->query("INSERT INTO corporate_customers VALUES (1,'Acme Ltd','RC-1','1002003004','0211 555 666','info@acme.com','APPROVED',5)");

// id match is blocking
$a=$m->create_lead(array('customer_type'=>'individual','source'=>'staff','branch_id'=>1),array('Firstname'=>'Ann','IDNumber'=>'123456/10/1'),5);
$f=$d->find($a);
check_sales(count($f['blocking'])===1&&count($f['warnings'])===0&&$f['blocking'][0]->customer_id===1&&$f['blocking'][0]->customer_type==='individual'&&$f['blocking'][0]->match_on==='IDNumber'&&$f['blocking'][0]->approval_status==='APPROVED','ID match gives one blocking, customer id reported');
$flags=json_decode($db->where('id',$a)->get('crm_leads')->row()->duplicate_flags,true);
check_sales(count($flags['blocking'])===1&&$flags['blocking'][0]['customer_id']===1,'create_lead with a duplicate ID stores a blocking flag');
$m->save_details($a,array('IDNumber'=>'999999999'),5);
$flags=json_decode($db->where('id',$a)->get('crm_leads')->row()->duplicate_flags,true);
check_sales(count($flags['blocking'])===0,'save_details refreshes flags');
$m->save_details($a,array('IDNumber'=>'123456/10/1'),5);
$flags=json_decode($db->where('id',$a)->get('crm_leads')->row()->duplicate_flags,true);
check_sales(count($flags['blocking'])===1,'save_details refresh finds blocking');

// phone only: warning, not blocking
$p=$m->create_lead(array('customer_type'=>'individual','source'=>'staff'),array('Firstname'=>'Pat','PhoneNumber'=>'+260977123456'),5);
$f=$d->find($p);
check_sales(count($f['blocking'])===0&&count($f['warnings'])===1&&$f['warnings'][0]->customer_id===2&&$f['warnings'][0]->match_on==='phone','Phone only gives a warning');

// short phone / empty ID never match
$s=$m->create_lead(array('customer_type'=>'individual','source'=>'staff'),array('PhoneNumber'=>'+2609123','IDNumber'=>'') /* valid for the admin form, too short to compare */,5);
$f=$d->find($s);
check_sales(!$f['blocking']&&!$f['warnings']&&!$f['open_leads'],'Short phone and empty ID never match');

// business TIN
$b=$m->create_lead(array('customer_type'=>'business','source'=>'staff'),array('EntityName'=>'Acme 2','TaxIdentificationNumber'=>'1002-003-004'),5);
$f=$d->find($b);
check_sales(count($f['blocking'])===1&&$f['blocking'][0]->customer_type==='business'&&$f['blocking'][0]->match_on==='TaxIdentificationNumber'&&$f['blocking'][0]->customer_id===1,'Business TIN blocks');
$db->where('lead_id',$b)->update('crm_lead_businesses',array('TaxIdentificationNumber'=>null,'RegistrationNumber'=>'rc-1'));
check_sales(count($d->find($b)['blocking'])===0,'Too-short registration number never matches');
$db->where('lead_id',$b)->update('crm_lead_businesses',array('RegistrationNumber'=>'rc-1','phone_number'=>'+260211555666'));
$f=$d->find($b);
check_sales(count($f['blocking'])===0&&count($f['warnings'])===1&&$f['warnings'][0]->customer_type==='business','Business phone warns');

// email: case and whitespace insensitive, through the real query builder
$em=$m->create_lead(array('customer_type'=>'individual','source'=>'staff'),array('Firstname'=>'Em','EmailAddress'=>'  ANN@X.com '),5);
$f=$d->find($em);
check_sales(count($f['blocking'])===0&&count($f['warnings'])===1&&$f['warnings'][0]->customer_id===1&&$f['warnings'][0]->match_on==='email','Individual email warns despite case and whitespace');
$db->query("UPDATE corporate_customers SET contact_email='  Info@ACME.com  ' WHERE id=1");
$eb=$m->create_lead(array('customer_type'=>'business','source'=>'staff'),array('EntityName'=>'Mail Co','contact_email'=>' info@acme.COM'),5);
$f=$d->find($eb);
check_sales(count($f['blocking'])===0&&count($f['warnings'])===1&&$f['warnings'][0]->customer_type==='business'&&$f['warnings'][0]->match_on==='email','Business email warns despite case and whitespace');

// open leads
$o=$m->create_lead(array('customer_type'=>'individual','source'=>'staff'),array('Firstname'=>'Dup','Lastname'=>'Lead','IDNumber'=>'123456101'),5);
$f=$d->find($a);
check_sales(count($f['open_leads'])===1&&$f['open_leads'][0]->lead_id===$o&&$f['open_leads'][0]->match_on==='IDNumber'&&preg_match('/^LD-/',$f['open_leads'][0]->reference),'Other draft lead with same ID listed');
$db->where('id',$o)->update('crm_leads',array('status'=>'approved'));
check_sales(count($d->find($a)['open_leads'])===0,'Final lead not listed');
$db->where('id',$o)->update('crm_leads',array('status'=>'deleted'));
check_sales(count($d->find($a)['open_leads'])===0,'Deleted lead not listed');
$db->where('id',$o)->update('crm_leads',array('status'=>'sent_back'));
check_sales(count($d->find($a)['open_leads'])===1&&count($d->find($o)['open_leads'])===1,'Sent-back lead listed, symmetric');

// existing lead: nothing
$e=$m->create_lead(array('customer_type'=>'individual','applicant_kind'=>'existing','existing_individual_id'=>1,'source'=>'staff'),array(),5);
$f=$d->find($e);
check_sales($f===array('blocking'=>array(),'warnings'=>array(),'open_leads'=>array()),'Existing lead has no flags');
$f=$d->refresh($e);
check_sales($f['blocking']===array()&&$db->where('id',$e)->get('crm_leads')->row()->duplicate_flags!==null,'refresh stores result');
echo "CRM duplicates passed.\n";
