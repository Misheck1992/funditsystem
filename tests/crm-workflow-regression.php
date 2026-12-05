<?php
// Bootstrap shared with the application tests (leads, documents, applications models and stubs).
ob_start(); require __DIR__.'/crm-applications-regression.php'; ob_end_clean();
$w=$test_ci->Crm_workflow_model; $GLOBALS['audit_fail']=false; $GLOBALS['uid']=5; $GLOBALS['agent']=false;
$db->query('DELETE FROM crm_leads'); $db->query('DELETE FROM crm_loan_applications'); $db->query('DELETE FROM crm_lead_events');
function throws_rule($fn,$label,$needle=null) {
    try {$fn();} catch(Crm_rule_exception $e) {check_sales($needle===null||stripos($e->getMessage(),$needle)!==false,$label.' (message: '.$e->getMessage().')'); return $e;}
    throw new RuntimeException($label.' did not throw');
}
function status_of($table,$id) {return get_instance()->db->where('id',$id)->get($table)->row()->status;}
function events($lid,$action) {return get_instance()->db->where('lead_id',$lid)->where('action',$action)->count_all_results('crm_lead_events');}

$lid=$m->create_lead(array('customer_type'=>'individual','source'=>'staff','branch_id'=>1),array('Firstname'=>'Ann'),5);
$aid=$a->save_application($lid,array('loan_product_id'=>1,'amount'=>10000,'months'=>12,'interest'=>10,'currency'=>'ZMW','loan_date'=>'2026-01-01'),null,5);
$e=throws_rule(function() use($w,$lid){$w->submit($lid,5);},'Incomplete submit','Complete the missing items');
check_sales(!empty($e->details['missing'])&&status_of('crm_leads',$lid)==='draft','Missing details given, still draft');

$m->save_details($lid,array('Title'=>'Ms','Firstname'=>'Ann','Lastname'=>'Banda','Gender'=>'F','DateOfBirth'=>'1990-01-01','PhoneNumber'=>'099','Province'=>'P','City'=>'C','Profession'=>'X','SourceOfIncome'=>'Y','GrossMonthlyIncome'=>1,'IDType'=>'NATIONAL_IDENTITY_CARD','IDNumber'=>'1'),5);
foreach(array('id_front','photograph') as $t) $db->insert('crm_lead_documents',array('lead_id'=>$lid,'doc_type'=>$t,'file_path'=>'crm/x/'.$t.'.jpg'));
// no non-deleted application => blocked even at 100%
$db->where('id',$aid)->update('crm_loan_applications',array('status'=>'deleted'));
throws_rule(function() use($w,$lid){$w->submit($lid,5);},'Submit without application','Complete the missing items');
$db->where('id',$aid)->update('crm_loan_applications',array('status'=>'draft'));
$w->submit($lid,5);
$l=$db->where('id',$lid)->get('crm_leads')->row();
check_sales($l->status==='submitted'&&$l->submitted_at!==null&&status_of('crm_loan_applications',$aid)==='submitted','Submit moves lead and application');
check_sales(events($lid,'submitted')===1&&$db->where('activity_cate','crm_submitted')->count_all_results('activity_logger')===1,'Submitted event and audit');
throws_rule(function() use($w,$lid){$w->submit($lid,5);},'Second submit','already');

throws_rule(function() use($w,$lid){$w->send_back($lid,'   ',5);},'Blank send back');
check_sales(status_of('crm_leads',$lid)==='submitted','Blank send back changes nothing');
$GLOBALS['audit_fail']=true;
throws_rule(function() use($w,$lid){$w->send_back($lid,'Fix ID',5);},'Audit failure');
$GLOBALS['audit_fail']=false;
check_sales(status_of('crm_leads',$lid)==='submitted'&&status_of('crm_loan_applications',$aid)==='submitted'&&events($lid,'sent_back')===0,'Audit failure rolls back send back');
$w->send_back($lid,' Fix ID ',5);
$l=$db->where('id',$lid)->get('crm_leads')->row();
check_sales($l->status==='sent_back'&&$l->sent_back_reason==='Fix ID'&&(int)$l->sent_back_by===5&&$l->sent_back_at!==null&&status_of('crm_loan_applications',$aid)==='sent_back'&&events($lid,'sent_back')===1,'Send back stores comment, applications follow');
$w->submit($lid,5);
check_sales(events($lid,'resubmitted')===1&&status_of('crm_loan_applications',$aid)==='submitted','Resubmit event');

// race: status changed underneath
$db->where('id',$lid)->update('crm_leads',array('status'=>'approved'));
throws_rule(function() use($w,$lid){$w->reject($lid,'No',5);},'Reject of approved lead');
check_sales(status_of('crm_leads',$lid)==='approved'&&events($lid,'rejected')===0,'Race: nothing changed');
$db->where('id',$lid)->update('crm_leads',array('status'=>'submitted'));
throws_rule(function() use($w,$lid){$w->reject($lid,' ',5);},'Blank reason');
$w->reject($lid,'Bad docs',5);
$l=$db->where('id',$lid)->get('crm_leads')->row();
check_sales($l->status==='rejected'&&$l->reject_reason==='Bad docs'&&(int)$l->decided_by===5&&$l->decided_at!==null&&status_of('crm_loan_applications',$aid)==='rejected','Reject stores reason');
throws_rule(function() use($w,$lid){$w->reject($lid,'Again',5);},'Second reject');
check_sales(events($lid,'rejected')===1,'Only one rejected event');
throws_rule(function() use($w,$lid){$w->delete($lid,'x',5);},'Delete of rejected lead');

// delete
$d=$m->create_lead(array('customer_type'=>'individual','source'=>'staff','branch_id'=>1),array('Firstname'=>'Del'),5);
$da=$a->save_application($d,array('amount'=>5),null,5);
$db->where('id',$da)->update('crm_loan_applications',array('status'=>'draft'));
check_sales(in_array($d,array_map(function($x){return (int)$x->id;},$m->list_leads(array()))),'Visible before delete');
throws_rule(function() use($w,$d){$w->delete($d,'',5);},'Blank delete reason');
$w->delete($d,'Duplicate',5);
$l=$db->where('id',$d)->get('crm_leads')->row();
check_sales($l&&$l->status==='deleted'&&$l->deleted_at!==null&&(int)$l->deleted_by===5&&status_of('crm_loan_applications',$da)==='deleted','Delete is soft');
check_sales($l->delete_reason==='Duplicate','Delete stores the reason');
check_sales(!in_array($d,array_map(function($x){return (int)$x->id;},$m->list_leads(array('status'=>'deleted')))),'Hidden from list_leads');
check_sales(!in_array($da,array_map(function($x){return (int)$x->id;},$a->list_applications(array()))),'Hidden from list_applications');

// linked business lead
$ind=$m->create_lead(array('customer_type'=>'individual','source'=>'staff','branch_id'=>1),array('Firstname'=>'Own'),5);
$bus=$m->create_lead(array('customer_type'=>'business','source'=>'staff','branch_id'=>1,'linked_lead_id'=>$ind),array('EntityName'=>'Biz'),5);
$bref=$db->where('id',$bus)->get('crm_leads')->row()->reference;
throws_rule(function() use($w,$ind){$w->delete($ind,'x',5);},'Delete blocked by linked lead',$bref);
check_sales(status_of('crm_leads',$ind)==='draft','Blocked delete changed nothing');
$db->where('id',$ind)->update('crm_leads',array('status'=>'submitted'));
throws_rule(function() use($w,$ind){$w->reject($ind,'x',5);},'Reject blocked by linked lead',$bref);
check_sales($db->where('id',$bus)->get('crm_leads')->row()->linked_lead_id!==null,'Link kept when blocked');
$w->reject($ind,'x',5,true);
check_sales(status_of('crm_leads',$ind)==='rejected'&&$db->where('id',$bus)->get('crm_leads')->row()->linked_lead_id===null,'Confirmed reject clears link');
check_sales($db->where('lead_id',$bus)->count_all_results('crm_lead_events')>=2,'Event recorded on business lead');

// visibility
$GLOBALS['uid']=6; $GLOBALS['agent']=true;
throws_rule(function() use($w,$bus){$w->delete($bus,'x',6);},'Hidden lead','Lead not found');
$GLOBALS['uid']=5; $GLOBALS['agent']=false;
echo "CRM workflow model passed.\n";
