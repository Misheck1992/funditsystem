<?php
// Bootstrap shared with the lead tests: temp CRM tables, stub session/config/log_activity.
ob_start(); require __DIR__.'/crm-leads-regression.php'; ob_end_clean();
require APPPATH.'models/Crm_application_model.php';
$test_ci->Crm_lead_model=$m; $GLOBALS['audit_fail']=false; $GLOBALS['uid']=5; $GLOBALS['agent']=false;
$db->query('CREATE TEMPORARY TABLE loan_products (loan_product_id INT PRIMARY KEY, minimum_principal DECIMAL(15,2), maximum_principal DECIMAL(15,2), interest_min FLOAT, interest_max FLOAT)');
$db->query('INSERT INTO loan_products VALUES (1,1000,50000,5,20)');
$db->query('INSERT INTO loan_products VALUES (2,NULL,NULL,NULL,NULL),(3,NULL,1000,NULL,NULL)');
$a=new Crm_application_model();
$ym=date('ym');
$lid=$m->create_lead(array('customer_type'=>'individual','source'=>'staff','branch_id'=>1),array('Firstname'=>'Ann','Lastname'=>'Banda'),5);
$data=array('loan_product_id'=>1,'amount'=>10000,'months'=>12,'interest'=>10,'currency'=>'ZMW','loan_date'=>'2026-01-01','client_ref'=>'app1');
$aid=$a->save_application($lid,$data,null,5);
$row=$db->where('id',$aid)->get('crm_loan_applications')->row();
check_sales(preg_match('/^LA-\d{4}-\d{5}$/',$row->reference)&&$row->status==='draft'&&(int)$row->lead_id===$lid,'LA reference and draft status');
check_sales($db->where('application_id',$aid)->where('action','saved')->count_all_results('crm_lead_events')===1,'Saved event carries application id');
check_sales($a->save_application($lid,$data,null,5)===$aid&&$db->count_all('crm_loan_applications')===1,'Retry client_ref returns one row');
check_sales(!isset($m->refresh_completeness($lid)['missing']['amount']),'Completeness sees the application');
foreach (array('amount over max'=>array('amount'=>50001),'amount under min'=>array('amount'=>10),'interest over max'=>array('interest'=>21),'interest under min'=>array('interest'=>1)) as $label=>$o) {
    try {$a->save_application($lid,$o+$data,$aid,5); throw new LogicException($label);} catch(Crm_rule_exception $e) {check_sales(true,$label);}
}
try {$a->save_application($lid,array('loan_product_id'=>99)+$data,$aid,5); throw new LogicException('bad product');} catch(Crm_rule_exception $e) {}
// Loan values are validated whenever they are given, with or without a product.
foreach (array('zero months'=>array('months'=>0),'negative months'=>array('months'=>-3),'fractional months'=>array('months'=>'1.5'),'text months'=>array('months'=>'six'),
    'zero amount'=>array('amount'=>0),'negative amount'=>array('amount'=>-5),'text amount'=>array('amount'=>'lots'),'text amount, no product'=>array('loan_product_id'=>'','amount'=>'lots'),
    'negative interest'=>array('interest'=>-1),'text interest'=>array('interest'=>'ten')) as $label=>$o) {
    try {$a->save_application($lid,$o+$data,$aid,5); throw new LogicException($label);} catch(Crm_rule_exception $e) {check_sales(true,'Rejected: '.$label);}
}
$napps=$db->count_all('crm_loan_applications');
try {$a->save_application($lid,array('months'=>0,'loan_product_id'=>''),null,5); throw new LogicException('new app zero months');} catch(Crm_rule_exception $e) {}
check_sales($db->count_all('crm_loan_applications')===$napps,'Invalid new application is not created');
check_sales((float)$db->where('id',$aid)->get('crm_loan_applications')->row()->amount===10000.0,'Rejected values not saved');
$a->save_application($lid,array('amount'=>12000),$aid,5);
check_sales((float)$db->where('id',$aid)->get('crm_loan_applications')->row()->amount===12000.0&&(int)$db->where('id',$aid)->get('crm_loan_applications')->row()->months===12,'Update changes only given fields');
$a->save_statements($aid,array(array('month'=>'January','year'=>'2026','credit'=>100,'debit'=>50),array('month'=>'February','year'=>'2026','credit'=>10,'debit'=>5)),5);
$a->save_statements($aid,array(array('month'=>'March','year'=>'2026','credit'=>1,'debit'=>1)),5);
check_sales($db->where('application_id',$aid)->count_all_results('crm_loan_application_statements')===1,'Statements replaced');

$a->save_application($lid,array('loan_product_id'=>2,'amount'=>999999,'interest'=>99),$aid,5);
check_sales((float)$db->where('id',$aid)->get('crm_loan_applications')->row()->amount===999999.0,'NULL limits accept any amount and interest');
$a->save_application($lid,array('loan_product_id'=>3,'amount'=>500,'interest'=>99),$aid,5);
try {$a->save_application($lid,array('amount'=>1001),$aid,5); throw new LogicException('max only');} catch(Crm_rule_exception $e) {check_sales(true,'Only-max product rejects above max');}
$a->save_application($lid,array('loan_product_id'=>1,'amount'=>12000,'interest'=>10),$aid,5);

// Admin formats: the application holds what the admin loan form posts.
$fa=$a->save_application($lid,array('currency'=>'usd','crb_search'=>'Yes','pacra_search'=>'No','previous_facilities'=>'No','processing_fee'=>'2.5','client_ref'=>'fmt-app'),null,5);
$fr=$db->where('id',$fa)->get('crm_loan_applications')->row();
check_sales($fr->currency==='146'&&$fr->crb_search==='Yes'&&$fr->pacra_search==='No'&&$fr->previous_facilities==='No','Currency stored as its id; CRB, PACRA and previous facilities as Yes/No');
check_sales($db->where('id',$aid)->get('crm_loan_applications')->row()->currency==='159','A currency given as a code is stored as its id');
foreach (array(
    'unknown currency'=>array(array('currency'=>'XYZ'),'Currency'),
    'currency id that does not exist'=>array(array('currency'=>'999'),'Currency'),
    'CRB search not Yes/No'=>array(array('crb_search'=>'Maybe'),'CRB'),
    'PACRA search not Yes/No'=>array(array('pacra_search'=>'yes'),'PACRA'),
    'previous facilities as free text'=>array(array('previous_facilities'=>'Two loans with Zanaco'),'Previous facilities'),
    'loan date in another format'=>array(array('loan_date'=>'01/12/2026'),'Loan date'),
    'negative processing fee'=>array(array('processing_fee'=>'-1'),'Processing fee'),
) as $label=>$case) throws_rule(function() use($a,$lid,$fa,$case){$a->save_application($lid,$case[0],$fa,5);},'Application refuses '.$label,$case[1]);
$a->save_statements($fa,array(array('month'=>'November','year'=>'2026','credit'=>'900','debit'=>'400')),5);
check_sales($db->where('application_id',$fa)->get('crm_loan_application_statements')->row()->month==='November','Statement month as the admin names it');
foreach (array('short month'=>array(array('month'=>'Nov'),'month'),'two-digit year'=>array(array('month'=>'May','year'=>'26'),'year'),'a future year'=>array(array('month'=>'May','year'=>(string)((int)date('Y')+1)),'year'),'text credit'=>array(array('month'=>'May','credit'=>'lots'),'credit')) as $label=>$case) {
    throws_rule(function() use($a,$fa,$case){$a->save_statements($fa,array($case[0]),5);},'Statement refuses '.$label,$case[1]);
}
$db->where('application_id',$fa)->delete('crm_loan_application_statements'); $db->where('id',$fa)->delete('crm_loan_applications'); // later checks count this lead's applications
// Off-taker as the admin's corporate loan form: business loans only, an approved off-taker's id.
$db->query("ALTER TABLE corporate_customers ADD COLUMN category VARCHAR(20) NULL");
$db->query("INSERT INTO corporate_customers (id,EntityName,approval_status,added_by,category) VALUES (801,'Buyer Ltd','Approved',5,'off_taker'),(802,'Pending Buyer','Not Approved',5,'off_taker'),(803,'Client Co','Approved',5,'client')");
$ob=$m->create_lead(array('customer_type'=>'business','source'=>'staff','branch_id'=>1),array('EntityName'=>'Seller Ltd'),5);
$oa=$a->save_application($ob,array('off_taker'=>'801','client_ref'=>'ot1'),null,5);
check_sales($db->where('id',$oa)->get('crm_loan_applications')->row()->off_taker==='801','A business loan takes an approved off-taker by id');
foreach (array('not approved'=>'802','a client'=>'803','a name'=>'Buyer Ltd','unknown'=>'999') as $label=>$v) {
    throws_rule(function() use($a,$ob,$oa,$v){$a->save_application($ob,array('off_taker'=>$v),$oa,5);},"Off-taker refused: $label",'off-taker');
}
throws_rule(function() use($a,$lid){$a->save_application($lid,array('off_taker'=>'801','client_ref'=>'ot2'),null,5);},'An individual loan takes no off-taker','business');
// Existing customer attach
$x1=$a->attach_for_existing_customer('individual',1,array('client_ref'=>'e1')+$data,array('source'=>'staff','branch_id'=>1),5);
$x2=$a->attach_for_existing_customer('individual',1,array('client_ref'=>'e2')+$data,array('source'=>'staff','branch_id'=>1),5);
check_sales($x1===$x2&&$db->where('lead_id',$x1)->count_all_results('crm_loan_applications')===2&&$db->where('applicant_kind','existing')->count_all_results('crm_leads')===1,'Existing customer: same lead, two applications');
try {$a->attach_for_existing_customer('individual',99,$data,array('source'=>'staff'),5); throw new LogicException('missing customer');} catch(Crm_rule_exception $e) {}
$db->query("INSERT INTO individual_customers VALUES (4,504,'Rej','','Ected','096','','Rejected',5)");
$nl=$db->count_all('crm_leads');
try {$a->attach_for_existing_customer('individual',4,$data,array('source'=>'staff'),5); throw new LogicException('rejected customer');} catch(Crm_rule_exception $e) {check_sales(stripos($e->getMessage(),'Rejected')!==false,'Rejected customer refused');}
try {$m->create_lead(array('customer_type'=>'individual','applicant_kind'=>'existing','existing_individual_id'=>4,'source'=>'staff'),array(),5); throw new LogicException('rejected lead');} catch(Crm_rule_exception $e) {}
check_sales($db->count_all('crm_leads')===$nl,'No lead for a Rejected customer');

// Listing and counts
$db->where('lead_id',$lid)->update('crm_loan_applications',array('status'=>'submitted'));
$db->where('id',$lid)->update('crm_leads',array('status'=>'submitted','duplicate_flags'=>json_encode(array('phone'))));
$list=$a->list_applications(array());
check_sales(count($list)===1&&$list[0]->customer_name==='Ann Banda'&&$list[0]->duplicate_flag===true,'List defaults to submitted, name from details, duplicate flag');
$xa=$db->where('lead_id',$x1)->order_by('id')->get('crm_loan_applications')->result();
$db->where('id',$xa[0]->id)->update('crm_loan_applications',array('status'=>'submitted'));
$l2=$a->list_applications(array('customer_type'=>'individual'));
$names=array_map(function($r){return $r->customer_name;},$l2);
check_sales(count($l2)===2&&in_array('Test Customer',$names,true),'Existing lead name from live customer');
$db->where('id',$xa[0]->id)->update('crm_loan_applications',array('status'=>'sent_back'));
$c=$a->counts_by_status(array());
check_sales($c['submitted']===1&&$c['sent_back']===1&&$c['approved']===0&&$c['rejected']===0&&$c['all']===2,'counts_by_status');
check_sales(count($a->list_applications(array('status'=>'sent_back')))===1&&count($a->list_applications(array('loan_product_id'=>2)))===0,'Status and product filters');
check_sales(array_values(array_filter($m->list_leads(array()),function($l){return $l->applicant_kind==='existing';}))[0]->customer_name==='Test Customer','list_leads names existing leads');

// Scope
$GLOBALS['uid']=6; $GLOBALS['agent']=true;
check_sales(count($a->list_applications(array()))===0&&$a->counts_by_status(array())['all']===0,'Other agent sees no applications');
try {$a->save_application($lid,array('amount'=>1500),$aid,6); throw new LogicException('scope');} catch(Crm_rule_exception $e) {}
$GLOBALS['uid']=5; $GLOBALS['agent']=false;
try {$a->save_application($lid,array('amount'=>1500),$aid,5); throw new LogicException('submitted');} catch(Crm_rule_exception $e) {check_sales($e->getMessage()==='This lead can no longer be edited.','Submitted lead rejects applications');}
try {$a->save_statements($aid,array(),5); throw new LogicException('submitted stmts');} catch(Crm_rule_exception $e) {}
$GLOBALS['audit_fail']=true;
$n=$db->count_all('crm_loan_applications');
try {$a->save_application($x1,array('client_ref'=>'zz')+$data,null,5); throw new LogicException('audit');} catch(Crm_rule_exception $e) {}
$GLOBALS['audit_fail']=false;
check_sales($db->count_all('crm_loan_applications')===$n,'Audit failure rolls back');
$db->where('id',$x1)->update('crm_leads',array('status'=>'submitted'));
$leads=$db->count_all('crm_leads'); $apps=$db->count_all('crm_loan_applications'); $xref=$m->get($x1)->reference;
$threw=false;
try {$a->attach_for_existing_customer('individual',1,array('client_ref'=>'e3')+$data,array('source'=>'staff','branch_id'=>1),5);}
catch(Crm_rule_exception $e) {$threw=true; check_sales(strpos($e->getMessage(),$xref)!==false&&strpos($e->getMessage(),'under review')!==false,'Message names the lead reference');}
check_sales($threw,'Submitted open lead makes attach throw');
check_sales($db->count_all('crm_leads')===$leads&&$db->count_all('crm_loan_applications')===$apps,'Submitted open lead: no new lead or application');
$db->where('id',$x1)->update('crm_leads',array('status'=>'sent_back'));
check_sales($a->attach_for_existing_customer('individual',1,array('client_ref'=>'e4')+$data,array('source'=>'staff','branch_id'=>1),5)===$x1,'Sent-back open lead accepts another application');
// Deleting a draft application: scoped, editable lead only, guarded, with an event.
$dl=$m->create_lead(array('customer_type'=>'individual','source'=>'staff','branch_id'=>1),array('Firstname'=>'Del'),5);
$d1=$a->save_application($dl,array('amount'=>100,'months'=>2),null,5);
$d2=$a->save_application($dl,array('amount'=>200,'months'=>2),null,5);
$GLOBALS['uid']=6; $GLOBALS['agent']=true;
try {$a->delete_application($d1,6); throw new LogicException('agent delete');} catch(Crm_rule_exception $e) {check_sales($e->getMessage()==='Lead not found.','Other agent cannot delete the application');}
$GLOBALS['uid']=5; $GLOBALS['agent']=false;
$a->delete_application($d1,5);
check_sales($db->where('id',$d1)->get('crm_loan_applications')->row()->status==='deleted'&&$db->where('id',$d2)->get('crm_loan_applications')->row()->status==='draft','Only the chosen application is deleted (soft)');
check_sales($db->where('lead_id',$dl)->where('application_id',$d1)->where('action','deleted')->count_all_results('crm_lead_events')===1&&$db->where('id',$dl)->get('crm_leads')->row()->status==='draft','Event recorded, lead stays draft');
try {$a->delete_application($d1,5); throw new LogicException('twice');} catch(Crm_rule_exception $e) {check_sales(true,'Second delete refused');}
try {$a->delete_application($x1==0?0:$xa[0]->id,5); throw new LogicException('sent back app');} catch(Crm_rule_exception $e) {check_sales(true,'Non-draft application cannot be deleted');}
$db->where('id',$dl)->update('crm_leads',array('status'=>'submitted'));
try {$a->delete_application($d2,5); throw new LogicException('submitted lead');} catch(Crm_rule_exception $e) {check_sales($e->getMessage()==='This lead can no longer be edited.','Submitted lead: application cannot be deleted');}
$GLOBALS['audit_fail']=true; $db->where('id',$dl)->update('crm_leads',array('status'=>'draft'));
try {$a->delete_application($d2,5); throw new LogicException('audit');} catch(Crm_rule_exception $e) {}
$GLOBALS['audit_fail']=false;
check_sales($db->where('id',$d2)->get('crm_loan_applications')->row()->status==='draft','Audit failure rolls back the delete');
echo "CRM application model passed.\n";
