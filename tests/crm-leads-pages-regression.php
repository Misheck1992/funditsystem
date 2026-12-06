<?php
ob_start(); require __DIR__.'/fixed-deposit-number-regression.php'; ob_end_clean();
require APPPATH.'libraries/Crm_rule_exception.php';
foreach(array('Crm_lead_model','Crm_duplicates_model','Crm_workflow_model','Crm_application_model','Crm_document_model') as $mdl) require APPPATH.'models/'.$mdl.'.php';
$sql=file_get_contents(dirname(__DIR__).'/database/crm_gateway.sql');
$sql=preg_replace('/CREATE TABLE IF NOT EXISTS/','CREATE TEMPORARY TABLE',$sql);
foreach(preg_split('/;\s*\n/',$sql) as $chunk) {
    $code=trim(preg_replace('/^\s*--.*$/m','',$chunk));
    if(strpos($code,'CREATE TEMPORARY TABLE')===0) $db->query($code);
}
$db->query('CREATE TEMPORARY TABLE individual_customers (id INT PRIMARY KEY,ClientId INT,Firstname VARCHAR(50),Middlename VARCHAR(50),Lastname VARCHAR(50),PhoneNumber VARCHAR(30),EmailAddress VARCHAR(100),approval_status VARCHAR(20),added_by INT)');
$db->query("INSERT INTO individual_customers VALUES (1,501,'Test','','Customer','099','','APPROVED',5),(2,502,'Other','','Person','098','','APPROVED',6)");
$db->query('CREATE TEMPORARY TABLE proofofidentity (id INT AUTO_INCREMENT PRIMARY KEY,IDType VARCHAR(30),IDNumber VARCHAR(40),ClientId INT)');
$db->query('CREATE TEMPORARY TABLE corporate_customers (id INT PRIMARY KEY,EntityName VARCHAR(100),RegistrationNumber VARCHAR(100),TaxIdentificationNumber VARCHAR(100),phone_number VARCHAR(30),contact_email VARCHAR(100),approval_status VARCHAR(20),added_by INT)');
$db->query('CREATE TEMPORARY TABLE branches (id INT PRIMARY KEY,Code VARCHAR(10),BranchName VARCHAR(50))');
$db->query("INSERT INTO branches VALUES (1,'B01','Main')");
$db->query('CREATE TEMPORARY TABLE menu (id INT,label VARCHAR(50),menu_type_id INT)');
$db->query("INSERT INTO menu VALUES (77,'CRM',1),(78,'CRM',2)");
$db->query('CREATE TEMPORARY TABLE loan_products (loan_product_id INT PRIMARY KEY,product_name VARCHAR(50),minimum_principal DECIMAL(18,2) NULL,maximum_principal DECIMAL(18,2) NULL,interest_min DECIMAL(8,2) NULL,interest_max DECIMAL(8,2) NULL)');
$db->query('CREATE TEMPORARY TABLE geo_countries (name VARCHAR(100) NOT NULL,id VARCHAR(2) NOT NULL,abv3 CHAR(3),code CHAR(3),slug VARCHAR(100))');
$db->query("INSERT INTO geo_countries VALUES ('Zambia','ZM','ZMB','894','zambia'),('Malawi','MW','MWI','454','malawi')");
$db->query('CREATE TEMPORARY TABLE currencies (currency_id INT PRIMARY KEY,currency_code CHAR(3) NOT NULL,currency_name VARCHAR(100))');
$db->query("INSERT INTO currencies VALUES (146,'USD','US Dollar'),(159,'ZMW','Zambian Kwacha')");
$db->query('CREATE TEMPORARY TABLE activity_logger (id INT AUTO_INCREMENT PRIMARY KEY,user_id INT,activity TEXT,activity_cate VARCHAR(50),old_data TEXT,new_data TEXT)');
$GLOBALS['uid']=5; $GLOBALS['agent']=false; $GLOBALS['allow']=false; $GLOBALS['flash']=array(); $GLOBALS['views']=array(); $GLOBALS['post']=array(); $GLOBALS['method']='get'; $GLOBALS['get']=array();
function log_activity($data) { return get_instance()->db->insert('activity_logger',$data); }
class CI_Controller { public function __construct() {} public function __get($name) {return get_instance()->$name;} }
function has_access($route) {$GLOBALS['asked'][]=$route; return $GLOBALS['allow'];}
class Redirected extends RuntimeException {}
function redirect($url) { throw new Redirected($url); }
function site_url($p='') {return '/'.$p;}
function base_url($p='') {return '/'.$p;}
function get_all($t) {return array();}
$test_ci->session=new class {
    public function userdata($key) {return $GLOBALS['uid'];}
    public function set_flashdata($k,$v) {$GLOBALS['flash'][$k]=$v;}
    public function flashdata($k) {return $GLOBALS['flash'][$k]??null;}
};
$test_ci->Sales_agent_customers_model=new class {
    public function is_sales_agent() {return $GLOBALS['agent'];}
    public function restrict_customers($table) {if($GLOBALS['agent']) get_instance()->db->where($table.'.added_by',(int)$GLOBALS['uid']);}
};
$test_ci->config=new class {
    private $c=array();
    public function load($f) {include APPPATH.'config/'.$f.'.php'; $this->c=array_merge($this->c,$config);}
    public function item($k) {return $this->c[$k]??null;}
};
$test_ci->security=new class {public function get_csrf_token_name() {return 'csrf';} public function get_csrf_hash() {return 'h';}};
$test_ci->input=new class {
    public function method() {return $GLOBALS['method'];}
    public function post($k=null,$x=null) {return $k===null?$GLOBALS['post']:($GLOBALS['post'][$k]??null);}
    public function get($k=null,$x=null) {return $k===null?$GLOBALS['get']:($GLOBALS['get'][$k]??null);}
};
$test_ci->load=new class {
    public function helper($n) {} public function model($n) {}
    public function view($v,$d=array()) {$GLOBALS['views'][]=array($v,$d);}
};
$test_ci->config->load('crm');
$m=new Crm_lead_model();
$test_ci->Crm_lead_model=$m; $test_ci->Crm_duplicates_model=new Crm_duplicates_model(); $test_ci->Crm_workflow_model=new Crm_workflow_model();
$test_ci->Crm_application_model=new Crm_application_model(); $test_ci->Crm_document_model=new Crm_document_model();
$test_ci->Crm_workflow_model->Crm_lead_model=$m;
require APPPATH.'controllers/Crm_leads.php';

// Permission: nothing is reachable without the menu permission.
try {new Crm_leads(); throw new LogicException('Permission should be required');} catch(RuntimeException $e) {check_sales(strpos($e->getMessage(),'permission')!==false,'Leads permission enforced');}
check_sales(in_array('Crm_leads/index',$GLOBALS['asked']),'Index checks Crm_leads/index');
$GLOBALS['allow']=true;
$c=new Crm_leads();
$run=function($fn) {try {$fn(); return null;} catch(Redirected $r) {return $r->getMessage();}};

// Create: POST only, staff draft, lands on the first step.
$GLOBALS['method']='get';
check_sales($run(function() use($c){$c->create('individual');})==='Crm_leads','Create refuses GET');
$GLOBALS['method']='post';
$url=$run(function() use($c){$c->create('individual');});
check_sales(preg_match('#^Crm_leads/edit/(\d+)/personal$#',$url,$mm)===1,'Create redirects to the first step');
$id=(int)$mm[1];
$lead=$m->get($id);
check_sales($lead->source==='staff'&&$lead->status==='draft'&&$lead->customer_type==='individual','Staff draft created');
check_sales(preg_match('#^Crm_leads/edit/\d+/entity$#',$run(function() use($c){$c->create('business');}))===1,'Business lead starts on entity');
check_sales($run(function() use($c){$c->create('bogus');})==='Crm_leads','Unknown type refused');

// Edit: GET renders the step; POST saves and stays; branch is stored on the lead.
$GLOBALS['method']='get'; $GLOBALS['views']=array();
$c->edit($id,'personal');
check_sales(count($GLOBALS['views'])===3&&$GLOBALS['views'][1][0]==='crm/lead_form'&&$GLOBALS['views'][1][1]['step']==='personal','Edit renders the step in the admin template');
check_sales($GLOBALS['views'][0][1]['toggles']===77,'Sidebar opens on the CRM menu looked up by label');
$GLOBALS['method']='post'; $GLOBALS['post']=array('Firstname'=>'Ann','Lastname'=>'Banda','Gender'=>'FEMALE','branch_id'=>'1','approval_status'=>'APPROVED');
$url=$run(function() use($c,$id){$c->edit($id,'personal');});
$lead=$m->get($id);
check_sales($url==="Crm_leads/edit/$id/personal"&&$GLOBALS['flash']['success']==='Draft saved','Save stays on the step with Draft saved');
check_sales($lead->details->Firstname==='Ann'&&(int)$lead->branch_id===1,'Details and branch saved');
$GLOBALS['post']=array('PhoneNumber__code'=>'+260','PhoneNumber__number'=>'971 234 567','kinPhonenumber__code'=>'+260','kinPhonenumber__number'=>'');
$run(function() use($c,$id){$c->edit($id,'personal');});
check_sales($m->get($id)->details->PhoneNumber==='+260971234567'&&$m->get($id)->details->kinPhonenumber===null,'Code and number are joined as the admin joins them; an empty number clears the phone');
$GLOBALS['post']=array('account_name'=>array('Ann','',''),'account_number'=>array('123','',''),'bank_name'=>array('ZB','',''),'bank_branch'=>array('Lusaka','',''));
$run(function() use($c,$id){$c->edit($id,'bank');});
check_sales(count($m->get($id)->bank_details)===1&&$m->get($id)->bank_details[0]->bank_branch==='Lusaka','Bank rows saved with province, blank rows skipped');
$GLOBALS['flash']=array(); $GLOBALS['post']['bank_branch']=array('Narnia','','');
$run(function() use($c,$id){$c->edit($id,'bank');});
check_sales(!empty($GLOBALS['flash']['error'])&&$m->get($id)->bank_details[0]->bank_branch==='Lusaka','Unknown bank province refused, nothing written');
// Upload redirect step is whitelisted.
$GLOBALS['flash']=array(); $GLOBALS['post']=array('step'=>'../../evil','doc_type'=>'id_front'); $_FILES=array();
check_sales($run(function() use($c,$id){$c->upload($id);})==='Crm_leads/edit/'.$id.'/kyc','Upload redirect step whitelisted');
$GLOBALS['post']['step']='bank';
check_sales($run(function() use($c,$id){$c->upload($id);})==='Crm_leads/edit/'.$id.'/bank','Upload redirect keeps a valid step');
$GLOBALS['post']=array('loan_product_id'=>'','amount'=>'1000','months'=>'6','interest'=>'5','currency'=>'ZMW','loan_date'=>'2026-12-01','month'=>array('January'),'year'=>array('2026'),'credit'=>array('10'),'debit'=>array('5'));
$url=$run(function() use($c,$id){$c->edit($id,'application');});
$lead=$m->get($id);
check_sales(count($lead->applications)===1&&count($lead->applications[0]->statements)===1&&strpos($url,'application')!==false,'Application and statements saved');

// Shareholders step posts id[] so re-saving keeps the rows (and the ID files that point at them).
$GLOBALS['method']='post'; $GLOBALS['flash']=array();
$shl=$m->create_lead(array('customer_type'=>'business','source'=>'staff'),array('EntityName'=>'Keep Co'),5);
$GLOBALS['post']=array('id'=>array('',''),'title'=>array('Mr','Mrs'),'first_name'=>array('Sam','Sue'),'last_name'=>array('P','Q'),'gender'=>array('male','female'),'nationality'=>array('',''),'phone_number'=>array('',''),'email_address'=>array('',''),'full_address'=>array('',''),'idtype'=>array('',''),'idnumber'=>array('',''),'percentage_value'=>array('60','40'));
$run(function() use($c,$shl){$c->edit($shl,'shareholders');});
$shs=$m->get($shl)->shareholders;
check_sales(count($shs)===2&&$GLOBALS['flash']['success']==='Draft saved','Shareholders saved through the step');
$GLOBALS['post']['id']=array((string)$shs[0]->id,(string)$shs[1]->id); $GLOBALS['post']['first_name']=array('Samuel','');
$GLOBALS['post']['last_name'][1]=''; $GLOBALS['post']['gender'][1]=''; $GLOBALS['post']['percentage_value'][1]=''; $GLOBALS['post']['title'][1]='';
$run(function() use($c,$shl){$c->edit($shl,'shareholders');});
$shs2=$m->get($shl)->shareholders;
check_sales(count($shs2)===1&&(int)$shs2[0]->id===(int)$shs[0]->id&&$shs2[0]->first_name==='Samuel','Re-save keeps the shareholder id; a cleared row is removed');
// Submit: incomplete lead shows the missing list on the review step.
$GLOBALS['flash']=array(); $GLOBALS['post']=array();
$url=$run(function() use($c,$id){$c->submit($id);});
check_sales($url==="Crm_leads/edit/$id/review"&&!empty($GLOBALS['flash']['error'])&&isset($GLOBALS['flash']['crm_missing']['doc:id_front']),'Submit lists missing items on review');

// Visibility: a Sales Agent never sees another agent's lead.
$GLOBALS['uid']=6; $GLOBALS['agent']=true; $GLOBALS['flash']=array(); $GLOBALS['views']=array();
$GLOBALS['method']='get';
$url=$run(function() use($c,$id){$c->edit($id,'personal');});
check_sales($url==='Crm_leads'&&$GLOBALS['flash']['error']==='Lead not found.'&&!$GLOBALS['views'],'Agent denied another agent lead (GET)');
$GLOBALS['method']='post'; $GLOBALS['post']=array('Firstname'=>'Hacked');
$run(function() use($c,$id){$c->edit($id,'personal');});
$run(function() use($c,$id){$c->submit($id);});
$docs_before=$db->count_all('crm_lead_documents'); $leads_before=$db->count_all('crm_leads');
$tmp=tempnam(sys_get_temp_dir(),'crm'); file_put_contents($tmp,'%PDF-1.4 test');
$_FILES=array('file'=>array('name'=>'a.pdf','tmp_name'=>$tmp,'error'=>UPLOAD_ERR_OK,'size'=>13));
$GLOBALS['post']=array('doc_type'=>'id_front','step'=>'kyc'); $GLOBALS['flash']=array();
$run(function() use($c,$id){$c->upload($id);});
check_sales($GLOBALS['flash']['error']==='Lead not found.'&&$db->count_all('crm_lead_documents')===$docs_before&&is_file($tmp),'Agent cannot upload to another agent lead');
$GLOBALS['post']=array('customer_id'=>'1'); $GLOBALS['flash']=array();
$run(function() use($c){$c->existing('individual');});
check_sales(!empty($GLOBALS['flash']['error'])&&$db->count_all('crm_leads')===$leads_before&&$db->count_all('crm_loan_applications')===1,'Agent cannot attach another agent customer');
unlink($tmp); $_FILES=array();
$GLOBALS['uid']=5; $GLOBALS['agent']=false;
check_sales($m->get($id)->details->Firstname==='Ann'&&$m->get($id)->status==='draft','Agent cannot save or submit another agent lead');

// Existing customer: search is scoped, POST attaches and opens the application step.
$db->query("INSERT INTO individual_customers VALUES (3,503,'Rej','','Person','097','','Rejected',5)");
$GLOBALS['method']='get'; $GLOBALS['views']=array(); $GLOBALS['get']=array('name'=>'Person');
$c->existing('individual');
$found=$GLOBALS['views'][1][1]['results']??null;
check_sales(is_array($found)&&count($found)===1&&(int)$found[0]->id===2,'Existing search finds by name');
$GLOBALS['agent']=true; $GLOBALS['views']=array();
$c->existing('individual');
check_sales(count($GLOBALS['views'][1][1]['results'])===0,'Sales Agent search limited to own customers');
$GLOBALS['agent']=false; $GLOBALS['method']='post'; $GLOBALS['post']=array('customer_id'=>'3'); $GLOBALS['flash']=array(); $leads_before=$db->count_all('crm_leads');
$run(function() use($c){$c->existing('individual');});
check_sales(!empty($GLOBALS['flash']['error'])&&$db->count_all('crm_leads')===$leads_before,'Rejected customer cannot be attached');
$GLOBALS['agent']=false; $GLOBALS['method']='post'; $GLOBALS['post']=array('customer_id'=>'1');
$url=$run(function() use($c){$c->existing('individual');});
$apps_before=$db->count_all('crm_loan_applications');
check_sales(preg_match('#^Crm_leads/edit/(\d+)/application\?app=0$#',$url,$mm)===1&&$m->get((int)$mm[1])->applicant_kind==='existing','Existing customer lead opens on a new application form');
$url2=$run(function() use($c){$c->existing('individual');});
check_sales($url2===$url&&$db->count_all('crm_loan_applications')===$apps_before&&!$m->get((int)$mm[1])->applications,'Existing customer POST adds no blank application, repeat clicks reuse the lead');
$xl=(int)$mm[1];
// The application step creates the application; a draft can be deleted again.
$GLOBALS['post']=array('application_id'=>'','loan_product_id'=>'','amount'=>'800','months'=>'3','interest'=>'5','currency'=>'ZMW','loan_date'=>'2026-12-01');
$run(function() use($c,$xl){$c->edit($xl,'application');});
$xapp=$m->get($xl)->applications;
check_sales(count($xapp)===1&&$xapp[0]->status==='draft','Application step saves the new application');
$GLOBALS['post']=array('application_id'=>(string)$xapp[0]->id); $GLOBALS['flash']=array();
$durl=$run(function() use($c,$xl){$c->delete_application($xl);});
check_sales($durl==="Crm_leads/edit/$xl/application?app=0"&&$GLOBALS['flash']['success']==='Application deleted'&&$m->get($xl)->applications[0]->status==='deleted','Draft application deleted from the application step');
$GLOBALS['flash']=array();
$run(function() use($c,$xl){$c->delete_application($xl);});
check_sales(!empty($GLOBALS['flash']['error']),'Deleting it again is refused');
$GLOBALS['method']='get';
check_sales($run(function() use($c,$xl){$c->delete_application($xl);})==='Crm_leads','Delete application refuses GET');
$GLOBALS['method']='post';

// Unexpected errors (e.g. mysqli exceptions) in POST handlers become a generic message, not an error page.
$boom=new class {public $real; public function __call($n,$args) {if($n==='get') return $this->real->get(...$args); throw new Error('Lost connection to MySQL');}};
$boom->real=$m;
$saved=array('Crm_lead_model'=>$test_ci->Crm_lead_model,'Crm_application_model'=>$test_ci->Crm_application_model,'Crm_document_model'=>$test_ci->Crm_document_model,'Crm_workflow_model'=>$test_ci->Crm_workflow_model);
$generic='Something went wrong; nothing was changed.';
$GLOBALS['method']='post'; $GLOBALS['get']=array();
$tmpu=tempnam(sys_get_temp_dir(),'crm'); file_put_contents($tmpu,'%PDF-1.4 test');
$_FILES=array('file'=>array('name'=>'a.pdf','tmp_name'=>$tmpu,'error'=>UPLOAD_ERR_OK,'size'=>13));
foreach (array(
    'create'=>array('Crm_lead_model',function() use($c){$c->create('individual');},'Crm_leads'),
    'save step'=>array('Crm_lead_model',function() use($c,$id){$c->edit($id,'personal');},"Crm_leads/edit/$id/personal"),
    'upload'=>array('Crm_document_model',function() use($c,$id){$c->upload($id);},"Crm_leads/edit/$id/kyc"),
    'submit'=>array('Crm_workflow_model',function() use($c,$id){$c->submit($id);},"Crm_leads/edit/$id/review"),
    'existing'=>array('Crm_application_model',function() use($c){$c->existing('individual');},'Crm_leads/existing/individual'),
    'delete application'=>array('Crm_application_model',function() use($c,$id){$c->delete_application($id);},"Crm_leads/edit/$id/application?app=0"),
) as $label=>$case) {
    $test_ci->{$case[0]}=$boom; $GLOBALS['flash']=array(); $GLOBALS['post']=array('Firstname'=>'X','doc_type'=>'id_front','step'=>'kyc','customer_id'=>'1','application_id'=>'1');
    $url=$run($case[1]);
    $test_ci->{$case[0]}=$saved[$case[0]];
    check_sales($url===$case[2]&&($GLOBALS['flash']['error']??'')===$generic,"Unexpected error on $label shows the generic message");
}
unlink($tmpu); $_FILES=array();
// Index offers Review / delete only to users who may view and delete applications.
$GLOBALS['method']='get'; $GLOBALS['views']=array(); $GLOBALS['get']=array(); $GLOBALS['asked']=array();
$db->query('CREATE TEMPORARY TABLE employees (id INT PRIMARY KEY,Firstname VARCHAR(50),Lastname VARCHAR(50))');
$c->index();
$db->query('DROP TEMPORARY TABLE employees');
check_sales($GLOBALS['views'][1][1]['can_delete']===true&&in_array('Crm_applications/delete',$GLOBALS['asked'],true),'Index passes can_delete from Crm_applications/delete');
// Views.
set_error_handler(function($severity,$message,$file,$line){throw new ErrorException($message,0,$severity,$file,$line);},E_WARNING|E_NOTICE);
$render=function($file,$data){extract($data); ob_start(); require APPPATH.'views/'.$file; return ob_get_clean();};
$view=function($file,$data) use($test_ci,$render){$b=$render->bindTo($test_ci,null); return $b($file,$data);};
$test_ci->load=new class {public $r; public function helper($n) {} public function model($n) {} public function view($v,$d=array()) {echo ($this->r)($v.'.php',$d);}};
$test_ci->load->r=$view;
$base=array('reference'=>'LD-2612-00001','customer_type'=>'individual','source'=>'staff','officer_id'=>5,'branch_id'=>1,'completeness'=>40,'missing_fields'=>json_encode(array('Lastname'=>'Last name','doc:id_front'=>'ID')),'updated_at'=>'2026-12-01 10:00:00','status'=>'draft','applicant_kind'=>'new','existing_individual_id'=>null,'existing_corporate_id'=>null,'sent_back_reason'=>null);
$leads=array(
    (object)($base+array('id'=>1,'customer_name'=>'<script>alert(1)</script>')),
    (object)(array('id'=>2,'reference'=>'LD-2612-00002','status'=>'sent_back','sent_back_reason'=>'Fix the ID "number"','customer_name'=>'Sent Back Co')+$base),
    (object)(array('id'=>3,'reference'=>'LD-2612-00003','applicant_kind'=>'existing','existing_individual_id'=>7,'customer_name'=>'Existing Person')+$base),
);
$html=$view('crm/leads_list.php',array('leads'=>$leads,'filters'=>array(),'branches'=>array((object)array('id'=>1,'BranchName'=>'Main')),'officers'=>array()));
$htmld=$view('crm/leads_list.php',array('leads'=>$leads,'filters'=>array(),'branches'=>array(),'officers'=>array(),'can_delete'=>true));
check_sales(strpos($htmld,'Crm_applications/view/1')!==false&&strpos($htmld,'Review / delete')!==false,'Review / delete link shown with the delete permission');
check_sales(strpos($html,'Review / delete')===false,'No Review / delete link without the permission');
// Every step of both lead kinds renders without warnings and posts to the step URL.
$bi=$m->get($id);
$bid=$m->create_lead(array('customer_type'=>'business','source'=>'staff'),array('EntityName'=>'Acme <b>'),5);
$bl=$m->get($bid); $bl->shareholders=array((object)array('id'=>3,'title'=>'','first_name'=>'Sh','last_name'=>'Areholder','gender'=>'male','nationality'=>'','phone_number'=>'','email_address'=>'','full_address'=>'','idtype'=>'','idnumber'=>'','percentage_value'=>'100'));
$common=array('documents'=>array(),'application'=>null,'branches'=>array((object)array('id'=>1,'BranchName'=>'Main')),'products'=>array((object)array('loan_product_id'=>1,'product_name'=>'P')),'countries'=>array((object)array('name'=>'Zambia','id'=>'ZM','code'=>'894')),'currencies'=>array((object)array('currency_id'=>159,'currency_code'=>'ZMW')),'missing'=>array('Lastname'=>'Last name'));
foreach(array(array($bi,array('personal','contacts','employment','kin','bank','kyc','application','review')),array($bl,array('entity','address','shareholders','documents','application','review'))) as $pair) {
    foreach($pair[1] as $st) {
        $out=$view('crm/lead_form.php',array('lead'=>$pair[0],'step'=>$st,'steps'=>array($st=>$st))+$common);
        check_sales(strpos($out,'LD-')!==false,"Step $st renders");
        if(!in_array($st,array('review','documents'),true)) check_sales(strpos($out,'Crm_leads/edit/'.$pair[0]->id.'/'.$st)!==false,"Step $st form posts to its URL");
    }
}
// The steps offer the admin forms' own choices and formats.
$step_html=function($lead,$st) use($view,$common){return $view('crm/lead_form.php',array('lead'=>$lead,'step'=>$st,'steps'=>array($st=>$st))+$common);};
$h=$step_html($bi,'personal');
check_sales(strpos($h,'name="PhoneNumber__code"')!==false&&strpos($h,'<option value="+265"')!==false&&strpos($h,'name="PhoneNumber__number"')!==false,'Phone: country code picker and number, as the admin form');
$h=$step_html($bi,'kin');
check_sales(strpos($h,'name="kinPhonenumber__code"')!==false&&strpos($h,'<option value="+254"')!==false&&strpos($h,'<option value="+258"')===false&&strpos($h,'<option value="+243"')===false,'Next of kin phone: the admin kin picker seven codes');
$h=$step_html($bi,'kyc');
check_sales(strpos($h,'value="DRIVING_LISENCE"')!==false&&strpos($h,'Driving Licence')!==false&&strpos($h,'WORK_PERMIT')===false,'ID types: the admin form\'s three, spelt as the live table accepts');
$h=$step_html($bl,'entity');
check_sales(strpos($h,'<option value="ZM"')!==false&&strpos($h,'value="894"')===false&&strpos($h,'Government Entity')!==false,'Business country posts the two-letter code; admin entity types offered');
$h=$step_html($bl,'shareholders');
check_sales(strpos($h,'<select class="form-control" name="nationality[]"')!==false&&strpos($h,'<option value="894"')!==false&&strpos($h,'value="DRIVER_LICENSE"')!==false&&strpos($h,'value="Bishop"')!==false,'Shareholder nationality, ID type and title are the admin form\'s selects');
$h=$step_html($bi,'application');
check_sales(strpos($h,'<option value="159"')!==false&&strpos($h,'name="crb_search"')!==false&&strpos($h,'name="pacra_search"')!==false&&preg_match('/<select[^>]*name="previous_facilities"/',$h)&&strpos($h,'Processing Fee (%)')!==false&&strpos($h,'<option value="January"')!==false,'Application: currency by id, CRB/PACRA/previous facilities Yes/No, fee in %, month names');
$y=(int)date('Y');
check_sales(preg_match('/<select[^>]*name="year\[\]"/',$h)&&strpos($h,'<option value="'.$y.'"')<strpos($h,'<option value="'.($y-1).'"')&&strpos($h,'<option value="'.($y-9).'"')!==false&&strpos($h,'<option value="'.($y+1).'"')===false,'Statement year: a list from this year back ten years, newest first');
$draft_app=(object)array('id'=>44,'reference'=>'LA-2612-00044','status'=>'draft','statements'=>array());
$appview=$view('crm/lead_form.php',array('lead'=>$bi,'step'=>'application','steps'=>array('application'=>'A'),'application'=>$draft_app)+$common);
check_sales(strpos($appview,'Crm_leads/delete_application/'.$bi->id)!==false&&strpos($appview,'Delete this application')!==false,'Draft application shows a delete button');
$sub_app=clone $draft_app; $sub_app->status='submitted';
check_sales(strpos($view('crm/lead_form.php',array('lead'=>$bi,'step'=>'application','steps'=>array('application'=>'A'),'application'=>$sub_app)+$common),'Delete this application')===false,'No delete button for a non-draft application');
check_sales(strpos($view('crm/lead_form.php',array('lead'=>$bl,'step'=>'shareholders','steps'=>array('shareholders'=>'S'))+$common),'name="id[]" value="3"')!==false,'Shareholder rows carry their id');
$shview=$view('crm/lead_form.php',array('lead'=>$bl,'step'=>'shareholders','steps'=>array('shareholders'=>'S'))+$common);
check_sales(strpos($shview,'not required')===false&&strpos($shview,'at least one shareholder')!==false,'Shareholder help text matches the completeness rule');
check_sales(strpos($view('crm/lead_form.php',array('lead'=>$bl,'step'=>'entity','steps'=>array('entity'=>'E'))+$common),'Acme <b>')===false,'Detail values are escaped');
$exist=$view('crm/existing_customer_search.php',array('kind'=>'individual','terms'=>array('name'=>'x'),'results'=>array((object)array('id'=>2,'Firstname'=>'<i>','Lastname'=>'P','PhoneNumber'=>'0'))));
check_sales(strpos($exist,'&lt;i&gt;')!==false,'Existing search escapes names');
restore_error_handler();
check_sales(strpos($html,'LD-2612-00002')!==false&&strpos($html,'Sent back')!==false&&strpos($html,'Already a customer')!==false,'List shows reference, Sent back and Already a customer');
check_sales(strpos($html,'individual_customers/read/7')!==false,'Already a customer links to the live record');
check_sales(strpos($html,'<script>alert(1)</script>')===false&&strpos($html,'&lt;script&gt;')!==false,'Lead name escaped');
check_sales(strpos($html,'Fix the ID &quot;number&quot;')!==false&&strpos($html,'id="data-table"')!==false,'Comment escaped in tooltip, DataTable id present');
echo "CRM leads pages passed.\n";
