<?php
// Loan Applications list, review screen and actions. Reuses the leads-pages harness (temporary tables, stubs).
ob_start(); require __DIR__.'/crm-leads-pages-regression.php'; ob_end_clean();
$GLOBALS['uid']=9; $GLOBALS['agent']=false; $GLOBALS['allow']=true; $GLOBALS['allowed']=null; $GLOBALS['flash']=array(); $GLOBALS['post']=array(); $GLOBALS['get']=array(); $GLOBALS['method']='post';
// has_access from the leads harness answers $GLOBALS['allow']; per-route grants are layered through the same switch.
$GLOBALS['calls']=array();
$test_ci->Crm_workflow_model=new class extends Crm_workflow_model {
    public $throw=null;
    public function send_back($id,$comment,$actor){$GLOBALS['calls'][]=array('send_back',$id,$comment,$actor); if($this->throw) throw $this->throw;}
    public function reject($id,$reason,$actor,$unlink=false){$GLOBALS['calls'][]=array('reject',$id,$reason,$actor,$unlink); if($this->throw) throw $this->throw;}
    public function delete($id,$reason,$actor,$unlink=false){$GLOBALS['calls'][]=array('delete',$id,$reason,$actor,$unlink); if($this->throw) throw $this->throw;}
};
$test_ci->Crm_approval_model=new class {
    public $throw=null;
    public function approve($id,$reviewer,array $options=array()){$GLOBALS['calls'][]=array('approve',$id,$reviewer,$options); if($this->throw) throw $this->throw; return array('customer_type'=>'individual','customer_id'=>42,'loan_ids'=>array(500,501));}
};
$test_ci->Crm_workflow_model->Crm_lead_model=$m;
require APPPATH.'controllers/Crm_applications.php';
$run=function($fn) {try {$fn(); return null;} catch(Redirected $r) {return $r->getMessage();}};
$denied=function($fn) {try {$fn(); return false;} catch(RuntimeException $e) {return !($e instanceof Redirected);}};

$db->query("INSERT INTO loan_products VALUES (1,'Salary Advance',NULL,NULL,NULL,NULL)");
$db->query('CREATE TEMPORARY TABLE employees (id INT PRIMARY KEY,Firstname VARCHAR(50),Lastname VARCHAR(50),Role INT)');
$db->query("INSERT INTO employees VALUES (5,'Cap','Turer',2),(9,'Rev','Iewer',2)");
// A submitted lead captured by user 5, reviewed by user 9.
$lid=$m->create_lead(array('customer_type'=>'individual','source'=>'staff','officer_id'=>5),array('Firstname'=>'Rev','Lastname'=>'Iew <i>','PhoneNumber'=>'+260977000111','IDType'=>'NATIONAL_IDENTITY_CARD','IDNumber'=>'555555/55/5','EmailAddress'=>'r@x.zm'),5);
$m->save_bank_details($lid,array(array('account_name'=>'Rev','account_number'=>'9','bank_name'=>'Zanaco','bank_branch'=>'Lusaka')),5);
$aid=$test_ci->Crm_application_model->save_application($lid,array('loan_product_id'=>1,'amount'=>5000,'months'=>6,'interest'=>10,'currency'=>'ZMW','loan_date'=>'2026-12-01'),null,5);
$test_ci->Crm_application_model->save_statements($aid,array(array('month'=>'November','year'=>'2026','credit'=>100,'debit'=>50)),5);
$db->where('id',$aid)->update('crm_loan_applications',array('status'=>'submitted'));
$db->where('id',$lid)->update('crm_leads',array('status'=>'submitted','branch_id'=>1,'latitude'=>-15.4167,'longitude'=>28.2833,'submitted_at'=>'2026-12-01 09:00:00'));
$db->insert('crm_lead_documents',array('lead_id'=>$lid,'doc_type'=>'id_front','file_path'=>'crm/LD/id_front_ab12.jpg','original_name'=>'front.jpg','mime'=>'image/jpeg','size'=>9,'uploaded_by'=>5));
$db->insert('crm_lead_documents',array('lead_id'=>$lid,'application_id'=>$aid,'doc_type'=>'bank_statement','file_path'=>'crm/LD/stmt_cd34.pdf','original_name'=>'stmt.pdf','mime'=>'application/pdf','size'=>9,'uploaded_by'=>5));

// Every action checks its own permission and never reaches the model without it.
$GLOBALS['allow']=false;
foreach(array('approve','send_back','reject','delete') as $act) {
    $GLOBALS['calls']=array(); $GLOBALS['asked']=array(); $GLOBALS['post']=array('comment'=>'c','reason'=>'r');
    $c=new Crm_applications();
    check_sales($denied(function() use($c,$act,$lid){$c->$act($lid);}),"$act refused without permission");
    check_sales(!$GLOBALS['calls']&&in_array('Crm_applications/'.$act,$GLOBALS['asked']),"$act checked its own key and did not call the model");
}
$GLOBALS['asked']=array();
check_sales($denied(function() use($c,$lid){$c->view($lid);})&&in_array('Crm_applications/index',$GLOBALS['asked']),'View needs Crm_applications/index');
check_sales($denied(function() {(new Crm_applications())->index();}),'Index needs permission');
$GLOBALS['allow']=true;
$c=new Crm_applications();

// Actions refuse GET.
$GLOBALS['method']='get'; $GLOBALS['calls']=array();
check_sales($run(function() use($c,$lid){$c->approve($lid);})==='Crm_applications'&&!$GLOBALS['calls'],'Approve refuses GET');
$GLOBALS['method']='post';

// Sales Agent cannot see another agent's lead: view bounces, actions never reach the model.
$GLOBALS['agent']=true; $GLOBALS['uid']=6; $GLOBALS['calls']=array(); $GLOBALS['flash']=array();
$c=new Crm_applications();
check_sales($run(function() use($c,$lid){$c->view($lid);})==='Crm_applications'&&$GLOBALS['flash']['error']==='Lead not found.','Agent viewing another agent lead is denied');
foreach(array('approve','send_back','reject','delete') as $act) {
    $GLOBALS['post']=array('comment'=>'c','reason'=>'r'); $GLOBALS['flash']=array();
    $run(function() use($c,$act,$lid){$c->$act($lid);});
    check_sales(!$GLOBALS['calls']&&!empty($GLOBALS['flash']['error']),"Agent $act on another agent lead is denied before the model");
}
$GLOBALS['agent']=false; $GLOBALS['uid']=9; $c=new Crm_applications();

// Approve: success names the customer and loans; options pass through.
$GLOBALS['calls']=array(); $GLOBALS['flash']=array(); $GLOBALS['post']=array('use_existing_customer_id'=>'3','override_reason'=>'  ');
check_sales($run(function() use($c,$lid){$c->approve($lid);})==='Crm_applications','Approve redirects to the list');
check_sales($GLOBALS['calls'][0][0]==='approve'&&$GLOBALS['calls'][0][1]===$lid&&$GLOBALS['calls'][0][2]===9&&$GLOBALS['calls'][0][3]['use_existing_customer_id']==='3','Approve passes id, reviewer and options');
check_sales(strpos($GLOBALS['flash']['success'],'42')!==false&&strpos($GLOBALS['flash']['success'],'500')!==false&&strpos($GLOBALS['flash']['success'],'501')!==false,'Success message names the customer and loan numbers');
// Duplicate refusal returns to the review screen with its message.
$test_ci->Crm_approval_model->throw=new Crm_rule_exception('This applicant matches Bob "B".',array('duplicates'=>array((object)array('customer_id'=>3))));
$GLOBALS['flash']=array();
check_sales($run(function() use($c,$lid){$c->approve($lid);})==='Crm_applications/view/'.$lid&&$GLOBALS['flash']['error']==='This applicant matches Bob &quot;B&quot;.','Duplicate refusal redirects to view with the message');
$test_ci->Crm_approval_model->throw=new Crm_rule_exception('You cannot approve a lead you captured.');
check_sales($run(function() use($c,$lid){$c->approve($lid);})==='Crm_applications/view/'.$lid,'Other refusals also return to the review screen');
$test_ci->Crm_approval_model->throw=null;

// Flash messages are HTML-escaped: toastr inserts them as HTML.
$db->query("INSERT INTO individual_customers VALUES (42,900,'<img src=x onerror=alert(1)>','','Evil',NULL,NULL,'APPROVED',5)");
$GLOBALS['calls']=array(); $GLOBALS['flash']=array(); $GLOBALS['post']=array();
$run(function() use($c,$lid){$c->approve($lid);});
check_sales(strpos($GLOBALS['flash']['success'],'&lt;img')!==false&&strpos($GLOBALS['flash']['success'],'<img')===false,'Approved message escapes the customer name');
$test_ci->Crm_approval_model->throw=new Crm_rule_exception('Gender "<script>alert(1)</script>" is not allowed.'); $GLOBALS['flash']=array();
$run(function() use($c,$lid){$c->approve($lid);});
check_sales(strpos($GLOBALS['flash']['error'],'&lt;script&gt;')!==false&&strpos($GLOBALS['flash']['error'],'<script')===false,'Rule exception message is escaped');
$test_ci->Crm_approval_model->throw=null;

// Send back, reject, delete.
$GLOBALS['calls']=array(); $GLOBALS['post']=array('comment'=>'Fix ID');
check_sales($run(function() use($c,$lid){$c->send_back($lid);})==='Crm_applications'&&$GLOBALS['calls'][0]===array('send_back',$lid,'Fix ID',9),'Send back passes the comment');
$GLOBALS['calls']=array(); $GLOBALS['post']=array('reason'=>'Fraud','unlink_confirmed'=>'1');
$run(function() use($c,$lid){$c->reject($lid);});
check_sales($GLOBALS['calls'][0]===array('reject',$lid,'Fraud',9,true),'Reject passes reason and unlink confirmation');
$GLOBALS['calls']=array(); $GLOBALS['post']=array('reason'=>'Dup');
$run(function() use($c,$lid){$c->delete($lid);});
check_sales($GLOBALS['calls'][0]===array('delete',$lid,'Dup',9,false),'Delete passes reason, unlink defaults false');
$test_ci->Crm_workflow_model->throw=new Crm_rule_exception('A reason is required to reject a lead.'); $GLOBALS['flash']=array();
check_sales($run(function() use($c,$lid){$c->reject($lid);})==='Crm_applications/view/'.$lid&&$GLOBALS['flash']['error']!=='','Rule refusal on reject returns to the review screen');
$test_ci->Crm_workflow_model->throw=null;

// Unexpected errors in the actions become a generic message on the review screen.
foreach (array('approve'=>$test_ci->Crm_approval_model,'send_back'=>$test_ci->Crm_workflow_model,'reject'=>$test_ci->Crm_workflow_model,'delete'=>$test_ci->Crm_workflow_model) as $act=>$model) {
    $model->throw=new Error('Deadlock found when trying to get lock'); $GLOBALS['flash']=array(); $GLOBALS['post']=array('comment'=>'c','reason'=>'r');
    $url=$run(function() use($c,$act,$lid){$c->$act($lid);});
    $model->throw=null;
    check_sales($url==='Crm_applications/view/'.$lid&&$GLOBALS['flash']['error']==='Something went wrong; nothing was changed.',"Unexpected error on $act shows the generic message");
}
// Index: tabs, counts, default tab, All merges.
$test_ci->load=new class {public $r; public function helper($n) {} public function model($n) {} public function view($v,$d=array()) {$GLOBALS['views'][]=array($v,$d);}};
$GLOBALS['views']=array(); $GLOBALS['get']=array();
$c->index();
$d=$GLOBALS['views'][1][1];
check_sales($d['tab']==='submitted'&&count($d['rows'])===1&&$d['counts']['submitted']===1&&$d['counts']['all']===1,'Index defaults to the submitted tab with counts');
$GLOBALS['views']=array(); $GLOBALS['get']=array('tab'=>'all'); $c->index();
check_sales(count($GLOBALS['views'][1][1]['rows'])===1,'All tab lists every status');
$GLOBALS['views']=array(); $GLOBALS['get']=array('tab'=>'bogus'); $c->index();
check_sales($GLOBALS['views'][1][1]['tab']==='submitted','Unknown tab falls back to submitted');

// Review screen data and rendering.
$GLOBALS['views']=array(); $GLOBALS['get']=array();
$c->view($lid);
check_sales($GLOBALS['views'][1][0]==='crm/review','View renders crm/review');
$rd=$GLOBALS['views'][1][1];
check_sales(isset($rd['lead'])&&isset($rd['dup'])&&$rd['can']['approve']===true&&$rd['can']['reject']===true,'View passes lead, duplicates and the granted actions');
check_sales($rd['agent_view']===false,'Reviewer is not given the agent view');
$GLOBALS['agent']=true; $GLOBALS['uid']=5; $GLOBALS['views']=array();
$c->view($lid);
check_sales($GLOBALS['views'][1][1]['agent_view']===true,'Sales Agent gets the agent view');
$GLOBALS['agent']=false; $GLOBALS['uid']=9;
set_error_handler(function($severity,$message,$file,$line){throw new ErrorException($message,0,$severity,$file,$line);},E_WARNING|E_NOTICE);
$render2=function($file,$data){extract($data); ob_start(); require APPPATH.'views/'.$file; return ob_get_clean();};
$view2=function($data) use($test_ci,$render2){$b=$render2->bindTo($test_ci,null); return $b('crm/review.php',$data);};
$clean=$rd; $clean['dup']=array('blocking'=>array(),'warnings'=>array(),'open_leads'=>array());
$html=$view2($clean);
check_sales(strpos($html,'maps.google.com/?q=-15.4167,28.2833')!==false,'GPS links to Google Maps');
check_sales(strpos($html,'/uploads/crm/LD/id_front_ab12.jpg')!==false&&strpos($html,'<img')!==false&&strpos($html,'stmt_cd34.pdf')!==false,'Documents shown as thumbnails and links');
check_sales(strpos($html,'Iew <i>')===false&&strpos($html,'Iew &lt;i&gt;')!==false,'Applicant values are escaped');
check_sales(strpos($html,'Lusaka')!==false&&strpos($html,'Zanaco')!==false&&strpos($html,'Nov')!==false&&strpos($html,'History')!==false,'Bank, statements and history shown');
check_sales(strpos($html,'Use existing customer')===false&&strpos($html,'name="override_reason"')===false,'No duplicate choices on a clean lead');
check_sales(strpos($html,'Crm_applications/approve/'.$lid)!==false&&strpos($html,'Crm_applications/send_back/'.$lid)!==false&&strpos($html,'Crm_applications/reject/'.$lid)!==false&&strpos($html,'Crm_applications/delete/'.$lid)!==false,'All four action forms shown when granted');
$nogrant=$clean; $nogrant['can']=array('approve'=>false,'send_back'=>true,'reject'=>false,'delete'=>false);
$h2=$view2($nogrant);
check_sales(strpos($h2,'Crm_applications/approve/')===false&&strpos($h2,'Crm_applications/reject/')===false&&strpos($h2,'Crm_applications/send_back/'.$lid)!==false,'Buttons appear only for granted actions');
// Flagged lead: choices per blocking match plus the override reason.
$flag=$clean; $flag['dup']=array('blocking'=>array((object)array('customer_type'=>'individual','customer_id'=>3,'name'=>'Bob <b>','match_on'=>'IDNumber','approval_status'=>'Approved'),(object)array('customer_type'=>'individual','customer_id'=>4,'name'=>'Bobby','match_on'=>'IDNumber','approval_status'=>'Not Approved')),'warnings'=>array((object)array('customer_type'=>'individual','customer_id'=>8,'name'=>'Fam','match_on'=>'phone','approval_status'=>'Approved')),'open_leads'=>array((object)array('lead_id'=>2,'reference'=>'LD-2612-00009','name'=>'Open One','match_on'=>'phone')));
$h3=$view2($flag);
check_sales(substr_count($h3,'name="use_existing_customer_id"')===2&&strpos($h3,'Use existing customer')!==false&&strpos($h3,'name="override_reason"')!==false,'Flagged lead: one Use existing customer choice per match and an override reason');
check_sales(strpos($h3,'Bob <b>')===false&&strpos($h3,'LD-2612-00009')!==false&&strpos($h3,'individual_customers/read/8')!==false,'Duplicate panel escapes names and lists warnings and open leads');
// Sales Agents see only how many matches there are, never other people's names or references.
$ag=$flag; $ag['agent_view']=true;
$h3a=$view2($ag);
check_sales(strpos($h3a,'Bob')===false&&strpos($h3a,'Fam')===false&&strpos($h3a,'Open One')===false&&strpos($h3a,'LD-2612-00009')===false&&strpos($h3a,'individual_customers/read/')===false&&strpos($h3a,'name="use_existing_customer_id"')===false,'Agent view hides duplicate names, references and links');
check_sales(strpos($h3a,'4 possible matches')!==false&&strpos($h3a,'a reviewer will check')!==false,'Agent view shows the match count');
// Rejected blocking match: no use-existing choice for it.
$rej=$flag; $rej['dup']['blocking'][0]->approval_status='Rejected';
check_sales(substr_count($view2($rej),'name="use_existing_customer_id"')===1,'A Rejected match cannot be chosen');
// Existing-customer lead.
$exl=clone $rd['lead']; $exl->applicant_kind='existing'; $exl->existing_individual_id=1; $exl->details=null; $exl->customer=(object)array('id'=>1,'Firstname'=>'Test','Lastname'=>'Customer','PhoneNumber'=>'099','EmailAddress'=>'','approval_status'=>'Approved');
$exd=$clean; $exd['lead']=$exl;
$h4=$view2($exd);
check_sales(strpos($h4,'Already a customer')!==false&&strpos($h4,'individual_customers/read/1')!==false&&strpos($h4,'Duplicate check')===false&&strpos($h4,'name="override_reason"')===false,'Existing lead shows the Already a customer banner and no duplicate panel');
// List view renders tabs, counts and escaped names.
$lrow=(object)array('id'=>3,'lead_id'=>5,'reference'=>'LA-2612-00003','lead_reference'=>'LD-2612-00005','customer_name'=>'<u>X</u>','applicant_kind'=>'new','customer_type'=>'individual','loan_product_id'=>1,'amount'=>5000,'currency'=>'ZMW','months'=>6,'source'=>'staff','officer_id'=>5,'submitted_at'=>'2026-12-01 09:00:00','created_at'=>'','status'=>'submitted','duplicate_flag'=>true,'completeness'=>80);
$lh=$render2('crm/applications_list.php',array('tab'=>'submitted','tabs'=>Crm_applications::TABS,'rows'=>array($lrow),'filters'=>array('source'=>'staff'),'counts'=>array('submitted'=>1,'approved'=>0,'rejected'=>0,'sent_back'=>2,'all'=>3),'branches'=>array(),'officers'=>array(),'products'=>array((object)array('loan_product_id'=>1,'product_name'=>'Salary Advance'))));
check_sales(strpos($lh,'Pending review')!==false&&strpos($lh,'id="data-table"')!==false&&strpos($lh,'Possible duplicate')!==false&&strpos($lh,'&lt;u&gt;')!==false&&strpos($lh,'Crm_applications/view/5')!==false&&strpos($lh,'Salary Advance')!==false,'List renders tabs, flag, escaped name, review link');
// Closed lead: no decision forms.
$closed=$clean; $closed['lead']=clone $rd['lead']; $closed['lead']->status='approved'; $closed['can']=array('approve'=>false,'send_back'=>false,'reject'=>false,'delete'=>false);
$h5=$view2($closed);
check_sales(strpos($h5,'Crm_applications/approve/')===false&&strpos($h5,'Crm_applications/reject/')===false&&strpos($h5,'Crm_applications/send_back/')===false&&strpos($h5,'Crm_applications/delete/')===false,'Closed lead shows no decision forms');
// Controller computes can: an approved lead gets no actions even with every permission.
$db->where('id',$lid)->update('crm_leads',array('status'=>'approved')); $GLOBALS['views']=array(); $GLOBALS['get']=array();
$test_ci->load=new class {public function helper($n) {} public function model($n) {} public function view($v,$d=array()) {$GLOBALS['views'][]=array($v,$d);}};
$c->view($lid);
check_sales(!in_array(true,$GLOBALS['views'][1][1]['can'],true),'View grants no actions for a non-submitted lead');
$db->where('id',$lid)->update('crm_leads',array('status'=>'submitted'));
// Existing-customer record shows whitelisted fields only.
$exl2=clone $rd['lead']; $exl2->applicant_kind='existing'; $exl2->existing_individual_id=1; $exl2->customer=(object)array('id'=>1,'ClientId'=>501,'Firstname'=>'Test','Lastname'=>'Customer','PhoneNumber'=>'099','added_by'=>'SECRETOFFICER','kinFullname'=>'SECRETKIN','approval_status'=>'Approved');
$ex2=$clean; $ex2['lead']=$exl2; $ex2['customer_id_doc']=(object)array('IDType'=>'NATIONAL_IDENTITY_CARD','IDNumber'=>'123456/78/9');
$h6=$view2($ex2);
check_sales(strpos($h6,'Customer')!==false&&strpos($h6,'123456/78/9')!==false&&strpos($h6,'SECRETOFFICER')===false&&strpos($h6,'SECRETKIN')===false,'Existing customer shows whitelisted fields only');
restore_error_handler();
// Draft and sent-back leads can be opened and deleted from the review screen (real workflow model).
$stub_wf=$test_ci->Crm_workflow_model; $real_wf=new Crm_workflow_model(); $real_wf->Crm_lead_model=$m; $test_ci->Crm_workflow_model=$real_wf;
$test_ci->load=new class {public function helper($n) {} public function model($n) {} public function view($v,$d=array()) {$GLOBALS['views'][]=array($v,$d);}};
foreach (array('draft','sent_back') as $st) {
    $GLOBALS['uid']=5;
    $dl=$m->create_lead(array('customer_type'=>'individual','source'=>'staff'),array('Firstname'=>'Drop'),5);
    $db->where('id',$dl)->update('crm_leads',array('status'=>$st));
    $GLOBALS['uid']=9; $GLOBALS['views']=array(); $GLOBALS['get']=array(); $GLOBALS['method']='get';
    $c->view($dl);
    $vd=$GLOBALS['views'][1][1];
    check_sales($vd['can']['delete']===true&&$vd['can']['approve']===false,"View of a $st lead offers delete only");
    $GLOBALS['method']='post'; $GLOBALS['post']=array('reason'=>'Abandoned'); $GLOBALS['flash']=array();
    check_sales($run(function() use($c,$dl){$c->delete($dl);})==='Crm_applications'&&$db->where('id',$dl)->get('crm_leads')->row()->status==='deleted'&&$db->where('id',$dl)->get('crm_leads')->row()->delete_reason==='Abandoned',"Delete works on a $st lead");
}
$test_ci->Crm_workflow_model=$stub_wf;
echo "CRM applications pages passed.\n";
