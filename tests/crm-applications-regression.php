<?php
// Bootstrap shared with the lead tests: temp CRM tables, stub session/config/log_activity.
ob_start(); require __DIR__.'/crm-leads-regression.php'; ob_end_clean();
require APPPATH.'models/Crm_application_model.php';
$test_ci->Crm_lead_model=$m; $GLOBALS['audit_fail']=false; $GLOBALS['uid']=5; $GLOBALS['agent']=false;
$db->query('CREATE TEMPORARY TABLE loan_products (id INT PRIMARY KEY, minimum_principal DECIMAL(15,2), maximum_principal DECIMAL(15,2), interest_min FLOAT, interest_max FLOAT)');
$db->query('INSERT INTO loan_products VALUES (1,1000,50000,5,20)');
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
check_sales((float)$db->where('id',$aid)->get('crm_loan_applications')->row()->amount===10000.0,'Rejected values not saved');
$a->save_application($lid,array('amount'=>12000),$aid,5);
check_sales((float)$db->where('id',$aid)->get('crm_loan_applications')->row()->amount===12000.0&&(int)$db->where('id',$aid)->get('crm_loan_applications')->row()->months===12,'Update changes only given fields');
$a->save_statements($aid,array(array('month'=>'Jan','year'=>'2026','credit'=>100,'debit'=>50),array('month'=>'Feb','year'=>'2026','credit'=>10,'debit'=>5)),5);
$a->save_statements($aid,array(array('month'=>'Mar','year'=>'2026','credit'=>1,'debit'=>1)),5);
check_sales($db->where('application_id',$aid)->count_all_results('crm_loan_application_statements')===1,'Statements replaced');

// Existing customer attach
$x1=$a->attach_for_existing_customer('individual',1,array('client_ref'=>'e1')+$data,array('source'=>'staff','branch_id'=>1),5);
$x2=$a->attach_for_existing_customer('individual',1,array('client_ref'=>'e2')+$data,array('source'=>'staff','branch_id'=>1),5);
check_sales($x1===$x2&&$db->where('lead_id',$x1)->count_all_results('crm_loan_applications')===2&&$db->where('applicant_kind','existing')->count_all_results('crm_leads')===1,'Existing customer: same lead, two applications');
try {$a->attach_for_existing_customer('individual',99,$data,array('source'=>'staff'),5); throw new LogicException('missing customer');} catch(Crm_rule_exception $e) {}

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
echo "CRM application model passed.\n";
