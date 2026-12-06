<?php
// Field API: sign-in, bootstrap, refresh, dashboard counts, scoping and error handling.
require __DIR__.'/field_api_setup.inc.php';

// Sign in
list($s,$p)=api('sign_in',array(),null,array('username'=>'agent7','password'=>'pw','device_id'=>'dev-7','device_name'=>'Tab 7'));
check_sales($s===200&&strlen($p['token'])===64&&$p['officer']['id']===7,'Sign in returns the token and officer');
$t7=$p['token'];
list($s,$p)=api('sign_in',array(),null,array('username'=>'agent7','password'=>'nope','device_id'=>'dev-7','device_name'=>'Tab 7'));
check_sales($s===401&&$p['error']['code']==='invalid_credentials'&&is_string($p['error']['message']),'Wrong password: 401 invalid_credentials in the error body');
list($s,$p)=api('sign_in',array(),null,array('username'=>'agent7','password'=>'pw','device_id'=>'dev-7'),'get');
check_sales($s===405,'Sign in needs POST');
$t8=token_for('agent8');

// Fixtures: leads owned by 7 and by 8, created through the real model under each officer's session.
$auth=new Field_auth_model();
function as_officer($uid) { get_instance()->session=(new Field_auth_model())->session_for($uid,'dev'); }
$lm=$test_ci->Crm_lead_model=new Crm_lead_model();
$test_ci->Sales_agent_customers_model=new Sales_agent_customers_model();
as_officer(7);
$mine=$lm->create_lead(array('customer_type'=>'individual','source'=>'field_app','client_ref'=>'c-mine','branch_id'=>1),array('Firstname'=>'Ann','Lastname'=>'Phiri'),7);
as_officer(8);
$theirs=$lm->create_lead(array('customer_type'=>'individual','source'=>'field_app','client_ref'=>'c-theirs','branch_id'=>1),array('Firstname'=>'Bob'),8);
$test_ci->session=$GLOBALS['admin_session'];

// Bootstrap
list($s,$p)=api('bootstrap',array(),null,array(),'get');
check_sales($s===401&&$p['error']['code']==='invalid_credentials','Bootstrap needs a token');
list($s,$p)=api('bootstrap',array(),$t7,array(),'get');
check_sales($s===200,'Bootstrap ok');
foreach (array('branches','provinces','countries','loan_products','currencies','enums','required','doc_types','upload_max_kb') as $k) check_sales(array_key_exists($k,$p['lookups']),"Lookups carry $k");
check_sales($p['lookups']['upload_max_kb']===5120,'Upload limit is 5120 KB');
check_sales($p['lookups']['branches'][0]==array('id'=>1,'code'=>'B01','name'=>'Main'),'Branches shape');
check_sales($p['lookups']['loan_products'][0]['id']===1&&$p['lookups']['loan_products'][0]['maximum_principal']===null,'Loan products with limits');
check_sales($p['lookups']['countries'][0]==array('id'=>'ZM','code'=>'894','name'=>'Zambia'),'Countries carry the name (individual Country), two-letter id (business Country) and numeric code (shareholder nationality)');
check_sales($p['lookups']['currencies']===array(array('id'=>'2','code'=>'USD'),array('id'=>'1','code'=>'ZMW')),'Currencies carry the id the admin loan form posts, and the code shown');
check_sales($p['lookups']['off_takers']===array(array('id'=>1,'name'=>'Mine Ltd','registration_number'=>'REG-1')),'Lookups list every approved off-taker as the admin loan form: id, name, registration number');
check_sales($p['lookups']['phone_field_codes']['kinPhonenumber']===array('+260','+27','+263','+265','+267','+264','+254'),'Next of kin phone codes are the admin kin picker');
check_sales($p['lookups']['phone_codes'][0]==='+260'&&$p['lookups']['phone_fields']['individual']['PhoneNumber']==='[789][0-9]{3,}'&&$p['lookups']['enum_labels']['DRIVING_LISENCE']==='Driving Licence'&&$p['lookups']['shareholder_required']['nationality']==='Nationality','Phone codes and patterns, labels and shareholder rules come from the CRM');
check_sales($p['lookups']['enums']['IDType']===array('NATIONAL_IDENTITY_CARD','PASSPORT','DRIVING_LISENCE')&&in_array('Government Entity',$p['lookups']['enums']['entity_type'],true)&&$p['lookups']['enums']['month'][0]==='January','Option lists are the admin form lists');
check_sales(in_array('signature',$p['lookups']['doc_types'],true)&&$p['lookups']['enums']['Gender']===array('MALE','FEMALE','OTHER'),'Doc types and enums from the CRM');
check_sales(isset($p['lookups']['provinces']['Lusaka']),'Provinces keyed as the admin form posts them');
$ids=array_column($p['leads'],'id');
check_sales($ids===array($mine),'Only my leads come down');
$lead=$p['leads'][0];
foreach (array('id','client_ref','reference','customer_type','applicant_kind','status','branch_id','latitude','longitude','updated_at','details','shareholders','bank_details','applications','documents','missing','comment','events','existing_customer') as $k) check_sales(array_key_exists($k,$lead),"Lead carries $k");
check_sales($lead['details']['Firstname']==='Ann'&&!isset($lead['details']['lead_id'])&&!isset($lead['details']['id']),'Details without internal keys');
check_sales(isset($lead['missing']['Gender'])&&$lead['comment']===null&&$lead['events'][0]['action']==='created'&&$lead['events'][0]['actor_name']==='Field Agent','Missing, comment and events');
$names=array_column($p['customers'],'name');
sort($names);
check_sales($names===array('Gone Away','Mine Customer','Mine Ltd'),'Only my customers come down');
$c=array_values(array_filter($p['customers'],function($c){return $c['name']==='Mine Customer';}))[0];
check_sales($c==array('id'=>1,'type'=>'individual','name'=>'Mine Customer','id_number'=>'111111/11/1','phone'=>'0977','branch'=>'1','approval_status'=>'APPROVED','category'=>null),'Customer shape');
$c=array_values(array_filter($p['customers'],function($c){return $c['name']==='Mine Ltd';}))[0];
check_sales($c['type']==='business'&&$c['category']==='off_taker','A business customer says whether it is a client or an off-taker');
foreach (array('submitted_total','submitted_month','approved_month','rejected','sent_back') as $k) check_sales(array_key_exists($k,$p['dashboard']),"Dashboard carries $k");
check_sales(is_string($p['server_time'])&&strtotime($p['server_time'])>0,'Server time given');

// Dashboard definitions
$now=date('Y-m-d H:i:s'); $last=date('Y-m-d H:i:s',strtotime('first day of last month 10:00'));
$mk=function($ref,$status,$extra=array()) use($db) {
    $db->insert('crm_leads',array_merge(array('reference'=>$ref,'customer_type'=>'individual','source'=>'field_app','status'=>$status,'officer_id'=>7,'created_by'=>7,'created_at'=>date('Y-m-d H:i:s'),'updated_at'=>date('Y-m-d H:i:s')),$extra));
    return $db->insert_id();
};
$ev=function($lead,$action,$at) use($db) {$db->insert('crm_lead_events',array('lead_id'=>$lead,'action'=>$action,'actor_type'=>'officer','actor_id'=>7,'created_at'=>$at));};
$a=$mk('LD-A','submitted'); $ev($a,'submitted',$last); $ev($a,'resubmitted',$now);
$b=$mk('LD-B','approved',array('decided_at'=>$now)); $ev($b,'submitted',$now);
$cc=$mk('LD-C','rejected',array('decided_at'=>$last)); $ev($cc,'submitted',$last);
$d=$mk('LD-D','sent_back'); $ev($d,'submitted',$now);
$o=$db->insert('crm_leads',array('reference'=>'LD-O','customer_type'=>'individual','source'=>'field_app','status'=>'rejected','officer_id'=>8,'created_by'=>8)); $ev($db->insert_id(),'submitted',$now);
list($s,$p)=api('bootstrap',array(),$t7,array(),'get');
check_sales($p['dashboard']==array('submitted_total'=>4,'submitted_month'=>2,'approved_month'=>1,'rejected'=>1,'sent_back'=>1),'Dashboard counts follow the definitions: '.json_encode($p['dashboard']));

// Refresh since
$since=$p['server_time'];
$db->query("UPDATE crm_leads SET updated_at='2020-01-01 00:00:00'");
$db->query("UPDATE crm_lead_events SET created_at='2020-01-01 00:00:00'");
list($s,$p)=api('refresh',array(),$t7,array(),'get',array('since'=>$since));
check_sales($s===200&&$p['leads']===array(),'Nothing changed: nothing comes down');
$db->query("UPDATE crm_leads SET updated_at='".date('Y-m-d H:i:s',time()+5)."' WHERE id=$mine");
list($s,$p)=api('refresh',array(),$t7,array(),'get',array('since'=>$since));
check_sales(array_column($p['leads'],'id')===array($mine),'A changed lead comes down');
check_sales(isset($p['lookups']['loan_products'],$p['lookups']['branches'],$p['lookups']['required']),'Refresh brings the current lookups (loan products, branches, rules)');
$db->query("UPDATE crm_leads SET status='deleted',deleted_at='".date('Y-m-d H:i:s',time()+5)."' WHERE id=$d");
list($s,$p)=api('refresh',array(),$t7,array(),'get',array('since'=>$since));
$del=array_values(array_filter($p['leads'],function($l) use($d){return $l['id']===$d;}));
check_sales(count($del)===1&&$del[0]==array('id'=>$d,'client_ref'=>null,'status'=>'deleted'),'A deleted lead comes down as a stub');
list($s,$p)=api('bootstrap',array(),$t7,array(),'get');
check_sales(!in_array($d,array_column($p['leads'],'id'),true),'Bootstrap leaves deleted leads out');
list($s,$p)=api('refresh',array(),$t7,array(),'get',array('since'=>'not a date'));
check_sales($s===422&&$p['error']['code']==='rule','A bad since is refused');
list($s,$p)=api('refresh',array(),$t8,array(),'get',array('since'=>'2000-01-01 00:00:00'));
check_sales(!in_array($mine,array_column($p['leads'],'id'),true),'Refresh is scoped too');

// lead_json is scoped
as_officer(7);
check_sales($test_ci->Field_sync_model->lead_json($theirs)===null&&is_array($test_ci->Field_sync_model->lead_json($mine)),'lead_json hides other officers\' leads');
$test_ci->session=$GLOBALS['admin_session'];

// Sign out
list($s,$p)=api('sign_out',array(),$t8);
check_sales($s===200&&$p==array('ok'=>true),'Sign out ok');
list($s,$p)=api('bootstrap',array(),$t8,array(),'get');
check_sales($s===401&&$p['error']['code']==='revoked','After sign out the token is revoked');

// Unexpected errors do not leak
$real=$test_ci->Field_sync_model;
$test_ci->Field_sync_model=new class { public function server_time() { throw new LogicException('SQLSTATE secret'); } };
list($s,$p)=api('bootstrap',array(),$t7,array(),'get');
check_sales($s===500&&$p['error']['code']==='server_error'&&strpos(json_encode($p),'secret')===false,'Unexpected errors: 500 with a generic message');
$test_ci->Field_sync_model=$real;
echo "field api read regression: all checks passed\n";
