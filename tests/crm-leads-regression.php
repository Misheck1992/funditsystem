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
$db->query("INSERT INTO individual_customers VALUES (1,501,'Test','','Customer','099','','APPROVED',5)");
$db->query('CREATE TEMPORARY TABLE proofofidentity (id INT AUTO_INCREMENT PRIMARY KEY,IDType VARCHAR(30),IDNumber VARCHAR(40),ClientId INT)');
$db->query('CREATE TEMPORARY TABLE corporate_customers (id INT PRIMARY KEY,EntityName VARCHAR(100),RegistrationNumber VARCHAR(100),TaxIdentificationNumber VARCHAR(100),phone_number VARCHAR(30),contact_email VARCHAR(100),approval_status VARCHAR(20),added_by INT)');
$db->query('CREATE TEMPORARY TABLE activity_logger (id INT AUTO_INCREMENT PRIMARY KEY,user_id INT,activity TEXT,activity_cate VARCHAR(50),old_data TEXT,new_data TEXT)');
$GLOBALS['uid']=5; $GLOBALS['agent']=false; $GLOBALS['audit_fail']=false;
function log_activity($data) {
    if(!empty($GLOBALS['audit_fail'])) return false;
    return get_instance()->db->insert('activity_logger',$data);
}
$test_ci->session=new class {public function userdata($key) {return $GLOBALS['uid'];}};
$test_ci->Sales_agent_customers_model=new class {
    public function is_sales_agent() {return $GLOBALS['agent'];}
    public function restrict_customers($table) {if($GLOBALS['agent']) get_instance()->db->where($table.'.added_by',(int)$GLOBALS['uid']);}
};
$test_ci->config=new class {
    private $c=array();
    public function load($f) {include APPPATH.'config/'.$f.'.php'; $this->c=array_merge($this->c,$config);}
    public function item($k) {return $this->c[$k]??null;}
};
$test_ci->load=new class {public function helper($n) {} public function model($n) {}};
$m=new Crm_lead_model();
require APPPATH.'models/Crm_workflow_model.php';
$test_ci->Crm_duplicates_model=new Crm_duplicates_model(); $test_ci->Crm_lead_model=$m; $test_ci->Crm_workflow_model=new Crm_workflow_model(); $test_ci->Crm_workflow_model->Crm_lead_model=$m;
$ym=date('ym');
check_sales($m->next_reference('LD')==="LD-$ym-00001"&&$m->next_reference('LD')==="LD-$ym-00002",'References increment');
$db->query("UPDATE crm_sequences SET period='0001'");
check_sales($m->next_reference('LD')==="LD-$ym-00001",'Period change resets the counter');
check_sales($m->next_reference('LA')==="LA-$ym-00001",'Prefixes count separately');

$base=array('customer_type'=>'individual','source'=>'staff','client_ref'=>'abc','branch_id'=>1);
$id=$m->create_lead($base,array('Firstname'=>'Ann'),5);
$lead=$db->where('id',$id)->get('crm_leads')->row();
check_sales($lead->status==='draft'&&preg_match('/^LD-\d{4}-\d{5}$/',$lead->reference)&&(int)$lead->officer_id===5&&(int)$lead->created_by===5,'Lead created as draft with officer');
check_sales($db->where('lead_id',$id)->where('action','created')->count_all_results('crm_lead_events')===1,'Created event written');
check_sales($db->where('activity_cate','crm_created')->count_all_results('activity_logger')===1,'Created audited');
check_sales($m->create_lead($base,array(),5)===$id&&$db->count_all('crm_leads')===1,'Same client_ref returns same lead');
$r=$m->refresh_completeness($id);
check_sales($r['completeness']<100&&isset($r['missing']['Lastname'])&&isset($r['missing']['doc:id_front'])&&!isset($r['missing']['Firstname']),'Completeness lists missing');
check_sales((int)$db->where('id',$id)->get('crm_leads')->row()->completeness===$r['completeness'],'Completeness stored');
$m->save_details($id,array('Lastname'=>'Banda','approval_status'=>'APPROVED'),5);
check_sales($m->get($id)->details->Lastname==='Banda'&&!isset($m->get($id)->details->approval_status),'Unknown detail keys ignored');
check_sales($db->where('action','saved')->count_all_results('crm_lead_events')===1,'Saved event written');
$m->save_shareholders($id,array(array('first_name'=>'A','percentage_value'=>50),array('first_name'=>'B','percentage_value'=>50)),5);
$m->save_shareholders($id,array(array('first_name'=>'C','percentage_value'=>100)),5);
check_sales(count($m->get($id)->shareholders)===1,'Shareholders replaced');
$m->save_bank_details($id,array(array('account_name'=>'X','account_number'=>'1','bank_name'=>'B','bank_branch'=>2)),5);
check_sales(count($m->get($id)->bank_details)===1,'Bank details replaced');
$lead=$m->get($id);
check_sales(is_array($lead->documents)&&is_array($lead->applications)&&count($lead->events)>=3,'get() loads children');

$GLOBALS['uid']=6; $GLOBALS['agent']=true;
check_sales($m->get($id)===null&&count($m->list_leads(array()))===0,'Other agent cannot see the lead');
$GLOBALS['agent']=false;
check_sales($m->get($id)!==null&&count($m->list_leads(array()))===1&&count($m->list_leads(array('officer_id'=>9)))===0,'Non-agent sees and filters');
$GLOBALS['uid']=5;

$ex=$m->create_lead(array('customer_type'=>'individual','applicant_kind'=>'existing','existing_individual_id'=>1,'source'=>'staff','branch_id'=>1),array(),5);
check_sales($db->where('lead_id',$ex)->count_all_results('crm_lead_individuals')===0&&$m->get($ex)->customer->Firstname==='Test','Existing lead has no detail row');
try {$m->create_lead(array('customer_type'=>'individual','applicant_kind'=>'existing','existing_individual_id'=>99,'source'=>'staff'),array(),5); throw new LogicException('missing');} catch(Crm_rule_exception $e) {}
$db->where('id',$id)->update('crm_leads',array('status'=>'submitted'));
try {$m->assert_editable($m->get($id)); throw new LogicException('editable');} catch(Crm_rule_exception $e) {check_sales($e->getMessage()==='This lead can no longer be edited.','Submitted lead not editable');}
try {$m->save_details($id,array('Firstname'=>'Z'),5); throw new LogicException('editable');} catch(Crm_rule_exception $e) {}
$before=$db->count_all('crm_leads');
$GLOBALS['audit_fail']=true;
try {$m->create_lead(array('customer_type'=>'individual','source'=>'staff','client_ref'=>'zzz'),array('Firstname'=>'Q'),5); throw new LogicException('audit');} catch(Crm_rule_exception $e) {}
check_sales($db->count_all('crm_leads')===$before&&$db->count_all('crm_lead_individuals')===1+0&&$db->count_all('crm_lead_events')>0,'Audit failure rolls back');
// Shareholders are updated in place by id: documents keep pointing at them; a removed shareholder's documents are deleted.
$GLOBALS['audit_fail']=false;
$sroot=str_replace(chr(92),'/',sys_get_temp_dir()).'/crm_sh_test_'.uniqid().'/';
$ms=new class extends Crm_lead_model {protected function uploads_root() {return $GLOBALS['sroot'];}};
$GLOBALS['sroot']=$sroot;
$sb=$m->create_lead(array('customer_type'=>'business','source'=>'staff','branch_id'=>1),array('EntityName'=>'Sh Co'),5);
$ms->save_shareholders($sb,array(array('first_name'=>'P','gender'=>'male'),array('first_name'=>'Q','gender'=>'female')),5);
$hs=$m->get($sb)->shareholders; $sp=(int)$hs[0]->id; $sq=(int)$hs[1]->id;
mkdir($sroot.'crm/SH',0777,true); file_put_contents($sroot.'crm/SH/p.pdf','p'); file_put_contents($sroot.'crm/SH/q.pdf','q');
$db->insert('crm_lead_documents',array('lead_id'=>$sb,'shareholder_id'=>$sp,'doc_type'=>'id_file','file_path'=>'crm/SH/p.pdf'));
$db->insert('crm_lead_documents',array('lead_id'=>$sb,'shareholder_id'=>$sq,'doc_type'=>'id_file','file_path'=>'crm/SH/q.pdf'));
$ms->save_shareholders($sb,array(array('id'=>$sp,'first_name'=>'P2','gender'=>'male'),array('id'=>'','first_name'=>'R','gender'=>'male')),5);
$hs=$m->get($sb)->shareholders;
check_sales(count($hs)===2&&(int)$hs[0]->id===$sp&&$hs[0]->first_name==='P2'&&$hs[1]->first_name==='R','Kept shareholder updated in place, new one inserted, missing one removed');
$sdocs=$db->where('lead_id',$sb)->get('crm_lead_documents')->result();
check_sales(count($sdocs)===1&&(int)$sdocs[0]->shareholder_id===$sp,'Kept shareholder keeps its document; removed shareholder document row deleted');
check_sales(is_file($sroot.'crm/SH/p.pdf')&&!is_file($sroot.'crm/SH/q.pdf'),'Removed shareholder file deleted, kept one stays');
$sx=$m->create_lead(array('customer_type'=>'business','source'=>'staff','branch_id'=>1),array('EntityName'=>'Other Co'),5);
$ms->save_shareholders($sx,array(array('first_name'=>'X','gender'=>'male')),5);
$foreign=(int)$m->get($sx)->shareholders[0]->id;
try {$ms->save_shareholders($sb,array(array('id'=>$foreign,'first_name'=>'Hijack','gender'=>'male')),5); throw new LogicException('foreign shareholder');} catch(Crm_rule_exception $e) {check_sales(true,'Foreign shareholder id refused');}
check_sales($m->get($sx)->shareholders[0]->first_name==='X'&&count($m->get($sb)->shareholders)===2,'Foreign id refusal changes nothing');
$GLOBALS['audit_fail']=true;
try {$ms->save_shareholders($sb,array(array('id'=>$sp,'first_name'=>'P3','gender'=>'male')),5); throw new LogicException('audit');} catch(Crm_rule_exception $e) {}
$GLOBALS['audit_fail']=false;
check_sales(count($m->get($sb)->shareholders)===2&&$m->get($sb)->shareholders[0]->first_name==='P2'&&is_file($sroot.'crm/SH/p.pdf'),'Audit failure rolls back shareholder changes and keeps files');
unlink($sroot.'crm/SH/p.pdf'); rmdir($sroot.'crm/SH'); rmdir($sroot.'crm'); rmdir($sroot);
$db->where('lead_id',$sb)->delete('crm_lead_documents'); // tests that build on this file count documents from zero
// ID expiry, as the admin's customer form: not asked for a national ID card, required for any other ID type.
$xid=$m->create_lead(array('customer_type'=>'individual','source'=>'staff','client_ref'=>'expiry','branch_id'=>1),array('Firstname'=>'Exp'),5);
check_sales(!isset($m->refresh_completeness($xid)['missing']['ExpiryDate']),'No ID type yet: no expiry asked');
$m->save_details($xid,array('IDType'=>'NATIONAL_IDENTITY_CARD'),5);
check_sales(!isset($m->refresh_completeness($xid)['missing']['ExpiryDate']),'A national ID card needs no expiry date');
$m->save_details($xid,array('IDType'=>'PASSPORT'),5);
check_sales(($m->refresh_completeness($xid)['missing']['ExpiryDate'] ?? null)==='Expiry date','A passport needs its expiry date');
$m->save_details($xid,array('ExpiryDate'=>'2030-01-01'),5);
check_sales(!isset($m->refresh_completeness($xid)['missing']['ExpiryDate']),'Expiry date given: no longer missing');
echo "CRM lead model passed.\n";
