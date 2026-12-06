<?php
// Approval: the one path from a CRM lead into the live customer and loan tables. Temporary tables only.
ob_start(); require __DIR__.'/crm-workflow-regression.php'; ob_end_clean();
require APPPATH.'models/Crm_approval_model.php';
$GLOBALS['audit_fail']=false; $GLOBALS['uid']=9; $GLOBALS['agent']=false;
$GLOBALS['loan_fail']=false; $GLOBALS['mail_fail']=false; $GLOBALS['mails']=array(); $GLOBALS['sms']=array(); $GLOBALS['loan_calls']=array();
foreach (array('crm_leads','crm_lead_individuals','crm_lead_businesses','crm_lead_shareholders','crm_lead_bank_details','crm_lead_documents','crm_loan_applications','crm_loan_application_statements','crm_lead_events','activity_logger') as $t) $db->query("DELETE FROM $t");
foreach (array('individual_customers','proofofidentity','corporate_customers') as $t) $db->query("DROP TEMPORARY TABLE $t");
$db->query("CREATE TEMPORARY TABLE individual_customers (id INT AUTO_INCREMENT PRIMARY KEY,ClientId INT NOT NULL,Title VARCHAR(20),Firstname VARCHAR(50),Middlename VARCHAR(50),Lastname VARCHAR(50),
  Gender VARCHAR(10),DateOfBirth DATE,EmailAddress VARCHAR(60) NOT NULL,PhoneNumber VARCHAR(50),kinFullname VARCHAR(50) NOT NULL,kinPhonenumber VARCHAR(50) NOT NULL,kinEmailaddress VARCHAR(50) NOT NULL,
  AddressLine1 VARCHAR(250),AddressLine2 VARCHAR(250),AddressLine3 VARCHAR(200),village VARCHAR(200),chiefta VARCHAR(100),marital VARCHAR(50) NOT NULL,Province VARCHAR(200),City VARCHAR(200),district VARCHAR(100),
  Country VARCHAR(100) NOT NULL,plot_number VARCHAR(50) NOT NULL,ResidentialStatus VARCHAR(200),Profession VARCHAR(250),SourceOfIncome VARCHAR(250),GrossMonthlyIncome DECIMAL(18,2),Branch VARCHAR(200) NOT NULL,
  customer_type VARCHAR(20) NOT NULL DEFAULT 'group',approval_status VARCHAR(20) NOT NULL DEFAULT 'Not Approved',added_by VARCHAR(200),registered_as_sales_agent TINYINT NOT NULL DEFAULT 0,crm_lead_id INT NULL)");
$db->query("CREATE TEMPORARY TABLE proofofidentity (id INT AUTO_INCREMENT PRIMARY KEY,IDType VARCHAR(40) NOT NULL,IDNumber VARCHAR(40) NOT NULL,IssueDate DATE,ExpiryDate DATE,DocImageURL VARCHAR(250) NOT NULL,ClientId INT NOT NULL,
  photograph VARCHAR(200) NOT NULL,signature VARCHAR(200) NOT NULL,Id_back VARCHAR(200) NOT NULL,id_front VARCHAR(200) NOT NULL)");
$db->query("CREATE TEMPORARY TABLE corporate_customers (id INT AUTO_INCREMENT PRIMARY KEY,EntityName VARCHAR(250) NOT NULL,DateOfIncorporation DATE,RegistrationNumber VARCHAR(50),entity_type VARCHAR(40),nature_of_business VARCHAR(100) NOT NULL,
  industry_sector VARCHAR(100) NOT NULL,street VARCHAR(50),city_town VARCHAR(50) NOT NULL,province VARCHAR(50),postal_code VARCHAR(50),website VARCHAR(100),financial_year_end DATE,casual_employees INT DEFAULT 0,permanent_employees INT DEFAULT 0,
  ClientId VARCHAR(255) NOT NULL,TaxIdentificationNumber VARCHAR(100),company_certificate VARCHAR(200),tax_id_doc VARCHAR(200),proof_physical_address VARCHAR(100),financial_statement VARCHAR(100),director_nrc_copies VARCHAR(255),
  articles_of_association VARCHAR(255),business_profile VARCHAR(255),pacra_printout VARCHAR(255),Country VARCHAR(2) NOT NULL,Branch VARCHAR(255) NOT NULL,category VARCHAR(20),phone_number VARCHAR(50),contact_email VARCHAR(50),
  business_info TEXT,key_management_info TEXT,approval_status VARCHAR(20) NOT NULL DEFAULT 'Not Approved',added_by INT NOT NULL,linked_individual_id INT NULL,registered_as_sales_agent TINYINT NOT NULL DEFAULT 0,crm_lead_id INT NULL)");
$db->query("CREATE TEMPORARY TABLE account (account_id INT AUTO_INCREMENT PRIMARY KEY,client_id VARCHAR(200) NOT NULL,account_number VARCHAR(200) NOT NULL,balance DECIMAL(18,2) NOT NULL,account_type INT NOT NULL,account_type_product INT,account_status VARCHAR(10) NOT NULL DEFAULT 'Pending',added_by VARCHAR(200) NOT NULL)");
$db->query("CREATE TEMPORARY TABLE bank_details (id INT AUTO_INCREMENT PRIMARY KEY,customer_id INT NOT NULL,account_name VARCHAR(50) NOT NULL,account_number VARCHAR(50) NOT NULL,bank_name VARCHAR(50) NOT NULL,bank_branch INT)");
$db->query("CREATE TEMPORARY TABLE shareholders (id INT AUTO_INCREMENT PRIMARY KEY,title VARCHAR(20) NOT NULL,corporate_id INT NOT NULL,first_name VARCHAR(100) NOT NULL,last_name VARCHAR(100) NOT NULL,gender VARCHAR(10) NOT NULL,nationality VARCHAR(100) NOT NULL,
  phone_number VARCHAR(20) NOT NULL,email_address VARCHAR(100) NOT NULL,full_address TEXT,added_by INT NOT NULL,idnumber VARCHAR(200),idtype VARCHAR(50),idfile VARCHAR(100))");
$db->query("CREATE TEMPORARY TABLE corporate_shareholders (id INT AUTO_INCREMENT PRIMARY KEY,corporate_id INT NOT NULL,shareholder_id INT NOT NULL,percentage_value FLOAT NOT NULL)");
$db->query("CREATE TEMPORARY TABLE file_library (id INT AUTO_INCREMENT PRIMARY KEY,owner_type VARCHAR(50) NOT NULL,owner_id INT NOT NULL,file_category VARCHAR(50) NOT NULL,file_type VARCHAR(100) NOT NULL,file_name VARCHAR(255) NOT NULL,
  file_path VARCHAR(255) NOT NULL,file_size INT NOT NULL,is_public TINYINT DEFAULT 0,added_by INT NOT NULL,description TEXT,tags VARCHAR(255))");
$db->query("CREATE TEMPORARY TABLE bank_statements (statement_id INT AUTO_INCREMENT PRIMARY KEY,loan_id INT NOT NULL,statement_type VARCHAR(20) DEFAULT 'corporate',credit DECIMAL(18,2) NOT NULL,debit DECIMAL(18,2) NOT NULL,month VARCHAR(20) NOT NULL,year INT NOT NULL,file VARCHAR(200),added_by INT NOT NULL,date_added DATETIME)");
$db->query("CREATE TEMPORARY TABLE loan (loan_id INT PRIMARY KEY,loan_customer INT,customer_type VARCHAR(20),loan_status VARCHAR(20) NOT NULL DEFAULT 'INITIATED')");
$db->query("CREATE TEMPORARY TABLE loan_files (file_id INT AUTO_INCREMENT PRIMARY KEY,loan_id VARCHAR(200) NOT NULL,file_name VARCHAR(200) NOT NULL,real_file VARCHAR(200) NOT NULL)");
$db->query("CREATE TEMPORARY TABLE branches (id INT PRIMARY KEY,Code VARCHAR(200) NOT NULL,BranchName VARCHAR(255))");
$db->query("INSERT INTO branches VALUES (1,'LSK01','Lusaka'),(2,'NDL01','Ndola')");
$db->query("CREATE TEMPORARY TABLE roles (id INT PRIMARY KEY,RoleName VARCHAR(50))");
$db->query("INSERT INTO roles VALUES (2,'Loan Officer'),(3,' sales agent ')");
$db->query("CREATE TEMPORARY TABLE employees (id INT PRIMARY KEY,Role INT)");
$db->query("INSERT INTO employees VALUES (7,3),(8,2),(9,2)");

// Stub Loan_model: the real add_loan writes loan, trail, schedules and account rows on this connection.
$test_ci->Loan_model=new class {
    public function add_loan($loan_number,$lamount,$lmonths,$interest,$product_id,$ldate,$loan_customer,$customer_type,$worthness_file,$narration,$added_by,$method,$fee_amount,$currency,$offtaker,$processing_fee,$appraisal_data=array()) {
        $GLOBALS['loan_calls'][]=compact('lamount','lmonths','interest','product_id','ldate','loan_customer','customer_type','narration','added_by','currency','processing_fee','offtaker','appraisal_data');
        if (!empty($GLOBALS['loan_fail'])) return 'Invalid loan product.';
        $per_month=$lamount/(int)$lmonths; // the real add_loan divides by the term
        $id=$GLOBALS['next_loan']++;
        get_instance()->db->query("INSERT INTO loan (loan_id,loan_customer,customer_type,loan_status) VALUES (?,?,?,'CREATED')",array($id,$loan_customer,$customer_type));
        return array('loan_id'=>$id,'loan_number'=>'TL'.$id.'/26');
    }
};
function send_loan_application_email($to,$name,$loan_number,$amount) {
    // Like the real helper when its settings row cannot be read: a half-built query is left behind, then it fails.
    if (!empty($GLOBALS['mail_fail'])) {get_instance()->db->from('settings')->where('settings_id',1); throw new RuntimeException('SMTP down');}
    $GLOBALS['mails'][]=compact('to','name','loan_number','amount');
}
function send_sms($to,$text) {$GLOBALS['sms'][]=compact('to','text');}
$GLOBALS['next_loan']=500;
// Files live under a throwaway root, never the project's uploads folder.
$GLOBALS['root']=str_replace(chr(92),'/',sys_get_temp_dir()).'/crm_approval_test_'.uniqid().'/';
mkdir($GLOBALS['root'].'uploads/crm',0777,true);
$ap=new class extends Crm_approval_model {protected function site_root() {return $GLOBALS['root'];}};
$test_ci->Crm_approval_model=$ap;
function put_file($path) {$f=$GLOBALS['root'].'uploads/'.$path; if(!is_dir(dirname($f))) mkdir(dirname($f),0777,true); file_put_contents($f,'data:'.$path);}
// Every file approval has written: anything under uploads/ except the CRM's own uploads/crm/.
function customer_copies() {$d=$GLOBALS['root'].'uploads'; $out=array(); foreach(new RecursiveIteratorIterator(new RecursiveDirectoryIterator($d,FilesystemIterator::SKIP_DOTS)) as $f) {$p=str_replace(chr(92),'/',$f->getPathname()); if(strpos($p,$d.'/crm/')!==0) $out[]=$p;} sort($out); return $out;}
function uploaded($rel) {$f=$GLOBALS['root'].'uploads/'.$rel; return is_file($f)?file_get_contents($f):null;}
function count_of($t) {return get_instance()->db->count_all($t);}
function snapshot() {$s=array(); foreach (array('individual_customers','proofofidentity','corporate_customers','account','bank_details','shareholders','corporate_shareholders','file_library','bank_statements','loan','loan_files') as $t) $s[$t]=count_of($t); return $s;}
function lead_row($id) {return get_instance()->db->where('id',$id)->get('crm_leads')->row();}

// A complete, submitted new individual lead captured by officer 7.
function individual_lead($idnumber,array $extra=array(),$officer=7,$branch=1) {
    global $m,$a,$w,$db;
    $GLOBALS['uid']=$officer;
    $lid=$m->create_lead(array('customer_type'=>'individual','source'=>'staff','branch_id'=>$branch),$extra+array('Title'=>'Mrs','Country'=>'Zambia','Firstname'=>'Ann','Lastname'=>'Banda','Gender'=>'FEMALE','DateOfBirth'=>'1990-01-01',
        'PhoneNumber'=>'+260 966 555 444','EmailAddress'=>'ann@example.com','Province'=>'Lusaka','City'=>'Lusaka','Profession'=>'Teacher','SourceOfIncome'=>'Salary','GrossMonthlyIncome'=>5000,
        'IDType'=>'NATIONAL_IDENTITY_CARD','IDNumber'=>$idnumber,'IssueDate'=>'2015-01-01'),$officer);
    $ref=lead_row($lid)->reference;
    foreach (array('id_front','id_back','photograph','signature','payslip') as $t) put_file("crm/$ref/{$t}_ab12.jpg");
    put_file("crm/$ref/collateral_photo_cd34.jpg");
    foreach (array('id_front','id_back','photograph','signature','payslip') as $t) $db->insert('crm_lead_documents',array('lead_id'=>$lid,'doc_type'=>$t,'file_path'=>"crm/$ref/{$t}_ab12.jpg",'original_name'=>"$t.jpg",'mime'=>'image/jpeg','size'=>1234,'uploaded_by'=>$officer));
    $m->save_bank_details($lid,array(array('account_name'=>'Ann Banda','account_number'=>'0011','bank_name'=>'Zanaco','bank_branch'=>4)),$officer);
    $aid=$a->save_application($lid,array('loan_product_id'=>1,'amount'=>10000,'months'=>12,'interest'=>10,'currency'=>'ZMW','loan_date'=>'2026-12-01','narration'=>'Stock','crb_search'=>'Yes','pacra_search'=>'No','previous_facilities'=>'No','processing_fee'=>150,'security_notes'=>'Car','risk_analysis'=>'Low'),null,$officer);
    $a->save_statements($aid,array(array('month'=>'November','year'=>'2026','credit'=>900,'debit'=>400)),$officer);
    $db->insert('crm_lead_documents',array('lead_id'=>$lid,'application_id'=>$aid,'doc_type'=>'collateral_photo','file_path'=>"crm/$ref/collateral_photo_cd34.jpg",'original_name'=>'car.jpg','mime'=>'image/jpeg','size'=>99,'uploaded_by'=>$officer));
    $w->submit($lid,$officer);
    $GLOBALS['uid']=9;
    return array($lid,$aid);
}

// 1. Complete new individual lead
list($lid,$aid)=individual_lead('111111/11/1');
$l1ref=lead_row($lid)->reference;
$GLOBALS['loan_calls']=array();
$r=$ap->approve($lid,9);
$c=$db->get('individual_customers')->result();
check_sales(count($c)===1&&$r['customer_type']==='individual'&&$r['customer_id']===(int)$c[0]->id&&$r['loan_ids']===array(500),'Approve returns the new customer and loan');
$c=$c[0];
check_sales($c->approval_status==='Approved'&&(int)$c->added_by===7&&(int)$c->crm_lead_id===$lid&&$c->Branch==='LSK01'&&$c->customer_type==='individual'&&(int)$c->registered_as_sales_agent===1&&$c->Firstname==='Ann'&&$c->Profession==='Teacher','Customer row: approved, officer, lead link, branch code, sales agent flag');
$p=$db->where('ClientId',$c->ClientId)->get('proofofidentity')->row();
check_sales($p&&(int)$c->ClientId>0&&$p->IDNumber==='111111/11/1','proofofidentity linked by ClientId');
// KYC files as the admin's upload stores them: a file name directly under uploads/.
foreach (array('photograph'=>'photograph','id_front'=>'id_front','Id_back'=>'id_back','signature'=>'signature') as $col=>$t) {
    check_sales(preg_match('/^[0-9a-f]{16}\.jpg$/',$p->$col)&&uploaded($p->$col)==="data:crm/$l1ref/{$t}_ab12.jpg","KYC $col copied under uploads/ by file name, as the admin stores it");
}
check_sales($c->PhoneNumber==='+260966555444'&&$c->Country==='Zambia','Phone and country in the admin format');
$acc=$db->where('client_id',$c->id)->get('account')->row();
check_sales($acc&&$acc->account_status==='Active'&&(int)$acc->account_type===1&&(int)$acc->account_type_product===2,'Savings account created Active');
check_sales($db->where('customer_id',$c->id)->count_all_results('bank_details')===1,'Bank details copied');
$fl=$db->where('owner_type','individual')->where('owner_id',$c->id)->get('file_library')->result();
check_sales(count($fl)===1&&$fl[0]->file_category==='loan_application_income'&&$fl[0]->file_name==='payslip.jpg'&&(int)$fl[0]->is_public===0
    &&preg_match('#^uploads/customer_documents/individual/'.$c->id.'/[0-9a-f]{32}\.jpg$#',$fl[0]->file_path),'Other customer documents in file_library, in the Customer_documents folder');
check_sales(is_file($GLOBALS['root'].$fl[0]->file_path)&&file_get_contents($GLOBALS['root'].$fl[0]->file_path)==='data:crm/'.$l1ref.'/payslip_ab12.jpg'&&is_file($GLOBALS['root'].'uploads/crm/'.$l1ref.'/payslip_ab12.jpg'),'Document copied (source kept) where Customer_documents::download serves it');
$call=$GLOBALS['loan_calls'][0];
check_sales($call['currency']==='159'&&$call['appraisal_data']['crb_search']==='Yes'&&$call['appraisal_data']['pacra_search']==='No'&&$call['appraisal_data']['previous_facilities']==='No','add_loan gets the currency id and the CRB, PACRA and previous facilities answers, as Loan::create_act passes them');
check_sales(count($GLOBALS['loan_calls'])===1&&(int)$call['added_by']===7&&$call['customer_type']==='individual'&&(int)$call['loan_customer']===(int)$c->id&&(int)$call['product_id']===1&&(float)$call['lamount']===10000.0&&$call['appraisal_data']['security_notes']==='Car'&&$call['appraisal_data']['risk_analysis']==='Low','add_loan called with officer, type and appraisal');
check_sales($db->where('loan_id',500)->get('loan')->row()->loan_status==='INITIATED','Loan status set to INITIATED');
$bs=$db->where('loan_id',500)->get('bank_statements')->result();
check_sales(count($bs)===1&&$bs[0]->statement_type==='personal'&&(float)$bs[0]->credit===900.0&&$bs[0]->month==='November'&&(int)$bs[0]->year===2026,'Statements copied to bank_statements');
$lf=$db->where('loan_id',500)->get('loan_files')->result();
$lfl=$db->where('owner_type','loan')->where('owner_id',500)->get('file_library')->result();
check_sales(count($lf)===1&&$lf[0]->real_file==='TL500/26/car.jpg'&&$lf[0]->file_name==='car.jpg'&&uploaded('TL500/26/car.jpg')==="data:crm/$l1ref/collateral_photo_cd34.jpg"&&count($lfl)===1&&$lfl[0]->file_path==='uploads/TL500/26/car.jpg','Application documents copied into the loan number folder, as Loan::create_act stores them');
$l=lead_row($lid);
check_sales($l->status==='approved'&&(int)$l->decided_by===9&&$l->decided_at!==null&&(int)$l->converted_individual_id===(int)$c->id,'Lead approved and linked');
$app=$db->where('id',$aid)->get('crm_loan_applications')->row();
check_sales($app->status==='approved'&&(int)$app->converted_loan_id===500,'Application approved with converted_loan_id');
$ev=$db->where('lead_id',$lid)->where('action','approved')->get('crm_lead_events')->result();
$evc=json_decode($ev[0]->comment,true);
check_sales(count($ev)===1&&$ev[0]->actor_type==='staff'&&(int)$ev[0]->actor_id===9&&(int)$evc['customer_id']===(int)$c->id&&$evc['loan_ids']===array(500)&&$evc['used_existing']===false&&$evc['override_reason']===null,'Approved event with details');
check_sales($db->where('activity_cate','crm_approved')->count_all_results('activity_logger')===1,'Approval audited');
check_sales(count($GLOBALS['mails'])===1&&$GLOBALS['mails'][0]['to']==='ann@example.com'&&count($GLOBALS['sms'])===0,'Email notification when an email exists');

// Review Focus 1: approve twice
$before=snapshot();
throws_rule(function() use($ap,$lid){$ap->approve($lid,9);},'Second approve');
check_sales(snapshot()===$before&&count_of('individual_customers')===1,'Second approve writes nothing');

// 2. Reviewer captured the lead
list($own,)=individual_lead('222222/22/2');
$before=snapshot();
throws_rule(function() use($ap,$own){$ap->approve($own,7);},'Officer approves own lead','You cannot approve a lead you captured.');
$db->where('id',$own)->update('crm_leads',array('officer_id'=>8));
throws_rule(function() use($ap,$own){$ap->approve($own,7);},'Creator approves lead','You cannot approve a lead you captured.');
check_sales(snapshot()===$before&&lead_row($own)->status==='submitted','Refused approval writes nothing');

// 3. Blocking duplicate
$db->query("INSERT INTO individual_customers (id,ClientId,Firstname,Lastname,PhoneNumber,Profession,EmailAddress,Branch,approval_status,added_by) VALUES (50,9050,'Bea','Mwale','0977000111','','','LSK01','Not Approved',8)");
$db->query("INSERT INTO proofofidentity (IDType,IDNumber,ClientId) VALUES ('NATIONAL_IDENTITY_CARD','DUP-1001',9050)");
$db->query("INSERT INTO account (client_id,account_number,balance,account_type,account_type_product,account_status,added_by) VALUES (50,'3000019',0,1,2,'Pending',8)");
list($dup,)=individual_lead('dup1001',array('PhoneNumber'=>'+260955123123','Profession'=>'Nurse'));
$db->where('lead_id',$dup)->update('crm_lead_individuals',array('EmailAddress'=>null)); // a lead captured before email was required
$before=snapshot();
$e=throws_rule(function() use($ap,$dup){$ap->approve($dup,9);},'Blocking duplicate without a choice');
$ids=array_map(function($d){return (int)$d->customer_id;},$e->details['duplicates']??array());
check_sales(in_array(50,$ids,true)&&snapshot()===$before&&lead_row($dup)->status==='submitted','Duplicates returned, nothing written');
throws_rule(function() use($ap,$dup){$ap->approve($dup,9,array('use_existing_customer_id'=>1));},'Existing id that is not a match');
check_sales(snapshot()===$before,'Wrong existing id writes nothing');
$GLOBALS['loan_calls']=array(); $GLOBALS['sms']=array(); $GLOBALS['mails']=array();
$r=$ap->approve($dup,9,array('use_existing_customer_id'=>50));
$b=$db->where('id',50)->get('individual_customers')->row();
check_sales($r['customer_id']===50&&count_of('individual_customers')===$before['individual_customers'],'Use existing: no new customer');
check_sales($b->Profession==='Nurse'&&$b->PhoneNumber==='0977000111'&&$b->approval_status==='Approved'&&(int)$b->crm_lead_id===$dup,'Blank field filled, set field kept, Not Approved became Approved');
check_sales($db->where('client_id',50)->get('account')->row()->account_status==='Active','Existing customer account activated');
check_sales((int)$GLOBALS['loan_calls'][0]['loan_customer']===50&&(int)lead_row($dup)->converted_individual_id===50,'Loan for the existing customer');
$evc=json_decode($db->where('lead_id',$dup)->where('action','approved')->get('crm_lead_events')->row()->comment,true);
check_sales($evc['used_existing']===true&&isset($evc['filled']['Profession'])&&$evc['filled']['Profession']==='Nurse'&&!isset($evc['filled']['PhoneNumber']),'Filled fields logged in the event');
check_sales(count($GLOBALS['mails'])===0&&count($GLOBALS['sms'])===1&&$GLOBALS['sms'][0]['to']==='0977000111','SMS when the customer has no email');

list($twin,)=individual_lead('DUP 1001',array('Firstname'=>'Ben'));
$n=count_of('individual_customers');
$ap->approve($twin,9,array('override_reason'=>'  Twin brother, different person  '));
check_sales(count_of('individual_customers')===$n+1&&$db->where('crm_lead_id',$twin)->get('individual_customers')->row()->Firstname==='Ben','Override creates a new customer');
$evc=json_decode($db->where('lead_id',$twin)->where('action','approved')->get('crm_lead_events')->row()->comment,true);
check_sales($evc['override_reason']==='Twin brother, different person'&&$evc['used_existing']===false,'Override reason in the event');

// 4. Matched customer is Rejected
$db->query("INSERT INTO individual_customers (id,ClientId,Firstname,Lastname,EmailAddress,Branch,approval_status,added_by) VALUES (60,9060,'Rex','Tembo','','LSK01','Rejected',8)");
$db->query("INSERT INTO proofofidentity (IDType,IDNumber,ClientId) VALUES ('NATIONAL_IDENTITY_CARD','REJ-2002',9060)");
list($rej,)=individual_lead('REJ2002');
$before=snapshot();
foreach (array(array(),array('override_reason'=>'Not him'),array('use_existing_customer_id'=>60)) as $opt) {
    throws_rule(function() use($ap,$rej,$opt){$ap->approve($rej,9,$opt);},'Rejected match','Rejected');
}
check_sales(snapshot()===$before&&lead_row($rej)->status==='submitted','Rejected match writes nothing');

// 5. Existing-customer lead
$db->query("INSERT INTO individual_customers (id,ClientId,Firstname,Lastname,EmailAddress,Branch,approval_status,added_by) VALUES (70,9070,'Old','Client','old@example.com','LSK01','Approved',8)");
$GLOBALS['uid']=7;
$ex=$a->attach_for_existing_customer('individual',70,array('loan_product_id'=>1,'amount'=>2000,'months'=>6,'interest'=>10,'currency'=>'ZMW','loan_date'=>'2026-12-01'),array('source'=>'staff','branch_id'=>1),7);
$w->submit($ex,7);
$GLOBALS['uid']=9; $GLOBALS['loan_calls']=array();
$n=count_of('individual_customers'); $np=count_of('proofofidentity');
$r=$ap->approve($ex,9);
check_sales($r['customer_id']===70&&count_of('individual_customers')===$n&&count_of('proofofidentity')===$np&&(int)$GLOBALS['loan_calls'][0]['loan_customer']===70&&lead_row($ex)->status==='approved','Existing lead: loan for the existing customer, no customer insert');

// 6. Business lead linked to an unapproved individual lead
$GLOBALS['uid']=7;
$ind=$m->create_lead(array('customer_type'=>'individual','source'=>'staff','branch_id'=>1),array('Firstname'=>'Own'),7);
$bus=$m->create_lead(array('customer_type'=>'business','source'=>'staff','branch_id'=>2,'linked_lead_id'=>$ind),array('EntityName'=>'Biz Ltd','RegistrationNumber'=>'RC-77','contact_email'=>'biz@example.com','Country'=>'ZM','phone_number'=>'+260977000222'),7);
$m->save_bank_details($bus,array(array('account_name'=>'Biz Ltd','account_number'=>'777','bank_name'=>'Zanaco','bank_branch'=>4)),7);
$bapp=$a->save_application($bus,array('loan_product_id'=>1,'amount'=>20000,'months'=>12,'interest'=>10,'currency'=>'ZMW','loan_date'=>'2026-12-01'),null,7);
$GLOBALS['uid']=9;
$db->where('id',$bus)->update('crm_leads',array('status'=>'submitted')); $db->where('id',$bapp)->update('crm_loan_applications',array('status'=>'submitted'));
$before=snapshot();
throws_rule(function() use($ap,$bus){$ap->approve($bus,9);},'Linked lead not approved',lead_row($ind)->reference);
check_sales(snapshot()===$before&&lead_row($bus)->status==='submitted','Unapproved link writes nothing');

// Business lead whose linked individual lead is approved: corporate customer, shareholders, documents
$db->where('id',$bus)->update('crm_leads',array('linked_lead_id'=>$lid));
$bref=lead_row($bus)->reference;
$db->insert('crm_lead_shareholders',array('lead_id'=>$bus,'title'=>'Mr','first_name'=>'Sam','last_name'=>'Phiri','gender'=>'male','percentage_value'=>60));
$sh=$db->insert_id();
foreach (array('company_certificate','business_profile','business_record','id_file') as $t) put_file("crm/$bref/{$t}_ef56.pdf");
foreach (array(array('company_certificate',null),array('business_profile',null),array('business_record',null),array('id_file',$sh)) as $d)
    $db->insert('crm_lead_documents',array('lead_id'=>$bus,'shareholder_id'=>$d[1],'doc_type'=>$d[0],'file_path'=>"crm/$bref/{$d[0]}_ef56.pdf",'original_name'=>$d[0].'.pdf','mime'=>'application/pdf','size'=>10,'uploaded_by'=>7));
$GLOBALS['loan_calls']=array(); $GLOBALS['mails']=array(); $nb=count_of('bank_details');
$r=$ap->approve($bus,9);
check_sales(count_of('bank_details')===$nb,'Business bank details are not copied to bank_details');
$co=$db->where('crm_lead_id',$bus)->get('corporate_customers')->row();
check_sales($r['customer_type']==='corporate'&&$co&&$r['customer_id']===(int)$co->id&&$co->approval_status==='Approved'&&$co->Branch==='2'&&(int)$co->added_by===7&&(int)$co->linked_individual_id===(int)lead_row($lid)->converted_individual_id&&(int)$co->registered_as_sales_agent===1,'Corporate customer created, linked individual resolved');
check_sales(preg_match('/^\d{3,4}company_certificate\.pdf$/',$co->company_certificate)&&uploaded('Biz Ltd/'.$co->company_certificate)==="data:crm/$bref/company_certificate_ef56.pdf"
    &&preg_match('/^\d{3,4}business_profile\.pdf$/',$co->business_profile)&&$co->EntityName==='Biz Ltd'&&$co->ClientId!=='','Corporate documents copied into uploads/<entity name>/ and stored by file name, as Corporate_customers::create_act does');
check_sales($co->Country==='ZM'&&$co->phone_number==='+260977000222','Business country and phone in the admin format');
$s=$db->where('corporate_id',$co->id)->get('shareholders')->row();
$cs=$db->where('corporate_id',$co->id)->get('corporate_shareholders')->row();
check_sales($s&&$s->first_name==='Sam'&&preg_match('/^\d+_id_file\.pdf$/',$s->idfile)&&uploaded('Biz Ltd/'.$s->idfile)==="data:crm/$bref/id_file_ef56.pdf"&&$cs&&(int)$cs->shareholder_id===(int)$s->id&&(float)$cs->percentage_value===60.0,'Shareholders and corporate_shareholders');
check_sales($db->where('owner_type','corporate')->where('owner_id',$co->id)->count_all_results('file_library')===1,'Other business documents in file_library');
check_sales($GLOBALS['loan_calls'][0]['customer_type']==='institution'&&(int)lead_row($bus)->converted_corporate_id===(int)$co->id&&$GLOBALS['mails'][0]['to']==='biz@example.com','Institution loan, lead converted, email sent');

// Review Focus 4: failures roll everything back
list($f1,$f1a)=individual_lead('333333/33/3');
$before=snapshot(); $ev=count_of('crm_lead_events'); $copies=customer_copies();
$GLOBALS['loan_fail']=true;
throws_rule(function() use($ap,$f1){$ap->approve($f1,9);},'Loan failure','Invalid loan product.');
$GLOBALS['loan_fail']=false;
check_sales(snapshot()===$before&&lead_row($f1)->status==='submitted'&&$db->where('id',$f1a)->get('crm_loan_applications')->row()->status==='submitted'&&count_of('crm_lead_events')===$ev,'Loan failure rolls back the customer and the lead');
// A PHP Error from add_loan (months 0 staged before validation existed) becomes a rule refusal and rolls back.
$db->where('id',$f1a)->update('crm_loan_applications',array('months'=>0));
throws_rule(function() use($ap,$f1){$ap->approve($f1,9);},'Division by zero in add_loan','Application');
$db->where('id',$f1a)->update('crm_loan_applications',array('months'=>12));
check_sales(snapshot()===$before&&lead_row($f1)->status==='submitted'&&count_of('crm_lead_events')===$ev&&customer_copies()===$copies,'Error in add_loan rolls back the approval');
$GLOBALS['audit_fail']=true;
throws_rule(function() use($ap,$f1){$ap->approve($f1,9);},'Audit failure');
$GLOBALS['audit_fail']=false;
check_sales(snapshot()===$before&&lead_row($f1)->status==='submitted'&&count_of('crm_lead_events')===$ev,'Audit failure rolls back the approval');
check_sales(customer_copies()===$copies,'Rolled-back approvals leave no copied files');

// A notification failure never undoes approval
$GLOBALS['mail_fail']=true;
$r=$ap->approve($f1,9);
$GLOBALS['mail_fail']=false;
check_sales(strpos($db->get_compiled_select('crm_leads',false),'settings')===false,'A failed notification leaves no half-built query for the next one'); $db->reset_query();
check_sales(lead_row($f1)->status==='approved'&&count($r['loan_ids'])===1&&$db->where('loan_id',$r['loan_ids'][0])->count_all_results('loan')===1,'Notification failure leaves the approval in place');

// Sales agents cannot approve leads outside their scope
list($hid,)=individual_lead('444444/44/4',array(),8);
$GLOBALS['agent']=true; $GLOBALS['uid']=9;
throws_rule(function() use($ap,$hid){$ap->approve($hid,9);},'Out-of-scope lead','Lead not found');
$GLOBALS['agent']=false;
// Existing-customer lead whose live customer is Rejected
$db->query("INSERT INTO individual_customers (id,ClientId,Firstname,Lastname,EmailAddress,Branch,approval_status,added_by) VALUES (80,9080,'Rita','Rej','','LSK01','Approved',8)");
$GLOBALS['uid']=7;
$exr=$a->attach_for_existing_customer('individual',80,array('loan_product_id'=>1,'amount'=>2000,'months'=>6,'interest'=>10,'currency'=>'ZMW','loan_date'=>'2026-12-01'),array('source'=>'staff','branch_id'=>1),7);
$w->submit($exr,7);
$GLOBALS['uid']=9;
$db->where('id',80)->update('individual_customers',array('approval_status'=>'Rejected'));
$before=snapshot();
throws_rule(function() use($ap,$exr){$ap->approve($exr,9);},'Existing customer Rejected','Rejected');
check_sales(snapshot()===$before&&lead_row($exr)->status==='submitted','Rejected existing customer writes nothing');

// Branch missing or unknown
list($nob,)=individual_lead('555555/55/5');
$db->where('id',$nob)->update('crm_leads',array('branch_id'=>null));
$before=snapshot();
throws_rule(function() use($ap,$nob){$ap->approve($nob,9);},'Missing branch','Choose a branch');
$db->where('id',$nob)->update('crm_leads',array('branch_id'=>99));
throws_rule(function() use($ap,$nob){$ap->approve($nob,9);},'Unknown branch','no longer exists');
check_sales(snapshot()===$before&&lead_row($nob)->status==='submitted','Branch refusals write nothing');

// Values the live enums would not accept
list($bad,)=individual_lead('666666/66/6');
$db->where('lead_id',$bad)->update('crm_lead_individuals',array('Gender'=>'F')); // older data saved before the admin rules
$before=snapshot();
throws_rule(function() use($ap,$bad){$ap->approve($bad,9);},'Bad gender','Gender "F"');
check_sales(snapshot()===$before&&lead_row($bad)->status==='submitted','Enum refusal writes nothing');
$db->where('lead_id',$bad)->update('crm_lead_individuals',array('Gender'=>'FEMALE'));
$db->where('lead_id',$bus)->update('crm_lead_businesses',array('Country'=>'Zambia'));
$db->where('id',$bus)->update('crm_leads',array('status'=>'submitted'));
throws_rule(function() use($ap,$bus){$ap->approve($bus,9);},'Bad business country','Country "Zambia"');
$db->where('id',$bus)->update('crm_leads',array('status'=>'approved'));

// Staged bank_branch holds a province key; the live column is INT, so only numeric values are copied
list($pv,)=individual_lead('777777/77/7');
$db->where('lead_id',$pv)->update('crm_lead_bank_details',array('bank_branch'=>'Lusaka'));
$db->insert('crm_lead_bank_details',array('lead_id'=>$pv,'account_name'=>'Second','account_number'=>'22','bank_name'=>'Zanaco','bank_branch'=>'7'));
$ap->approve($pv,9);
$pc=$db->where('crm_lead_id',$pv)->get('individual_customers')->row();
$pb=$db->where('customer_id',$pc->id)->order_by('id')->get('bank_details')->result();
check_sales(count($pb)===2&&(string)$pb[0]->bank_branch==='0'&&(int)$pb[1]->bank_branch===7,'bank_branch as the admin form leaves it: a province key becomes 0 in the INT column, numbers stay');

// An off-taker registered with a loan: its own business lead (category Off-taker), no shareholders, no loan of its own;
// approved first, and the loan then takes its customer id.
$GLOBALS['uid']=7;
$otd=array('EntityName'=>'Fresh Buyer','entity_type'=>'Limited Company','category'=>'off_taker','DateOfIncorporation'=>'2020-01-01','TaxIdentificationNumber'=>'TIN-9',
    'Country'=>'ZM','contact_email'=>'buy@example.com','phone_number'=>'+260977000333','RegistrationNumber'=>'RC-OT');
$ot=$m->create_lead(array('customer_type'=>'business','source'=>'staff','branch_id'=>2),$otd,7);
$otref=lead_row($ot)->reference;
put_file("crm/$otref/company_certificate_aa11.pdf");
$db->insert('crm_lead_documents',array('lead_id'=>$ot,'doc_type'=>'company_certificate','file_path'=>"crm/$otref/company_certificate_aa11.pdf",'original_name'=>'cert.pdf','mime'=>'application/pdf','size'=>10,'uploaded_by'=>7));
$c=$m->refresh_completeness($ot);
check_sales($c['completeness']===100&&!isset($c['missing']['shareholders:1']),'An off-taker needs no shareholder or director');
$plain=$m->create_lead(array('customer_type'=>'business','source'=>'staff','branch_id'=>2),array('category'=>'client','EntityName'=>'Plain Co')+$otd,7);
check_sales(isset($m->refresh_completeness($plain)['missing']['shareholders:1']),'A client business still needs a shareholder');
$w->submit($ot,7);
check_sales(lead_row($ot)->status==='submitted','An off-taker registration is submitted with no loan of its own');
$bl=$m->create_lead(array('customer_type'=>'business','source'=>'staff','branch_id'=>2),array('EntityName'=>'Borrow Co','RegistrationNumber'=>'RC-B','category'=>'client','contact_email'=>'b@example.com','Country'=>'ZM','phone_number'=>'+260977000444'),7);
$blapp=$a->save_application($bl,array('loan_product_id'=>1,'amount'=>20000,'months'=>12,'interest'=>10,'currency'=>'ZMW','loan_date'=>'2026-12-01','off_taker_lead_id'=>$ot),null,7);
check_sales((int)$db->where('id',$blapp)->get('crm_loan_applications')->row()->off_taker_lead_id===$ot,'The loan names the off-taker being registered');
throws_rule(function() use($a,$bl,$blapp,$plain){$a->save_application($bl,array('off_taker_lead_id'=>$plain),$blapp,7);},'A client business lead named as off-taker','off-taker registration');
$GLOBALS['uid']=9;
$db->where('id',$bl)->update('crm_leads',array('status'=>'submitted')); $db->where('id',$blapp)->update('crm_loan_applications',array('status'=>'submitted'));
$before=snapshot();
throws_rule(function() use($ap,$bl){$ap->approve($bl,9);},'Loan approved before its off-taker',"Approve the off-taker lead $otref first");
check_sales(snapshot()===$before&&lead_row($bl)->status==='submitted','A loan waiting for its off-taker writes nothing');
$r=$ap->approve($ot,9);
$otc=$db->where('crm_lead_id',$ot)->get('corporate_customers')->row();
check_sales($otc->category==='off_taker'&&$otc->approval_status==='Approved'&&$r['loan_ids']===array(),'The off-taker becomes an approved off-taker customer, with no loan');
$GLOBALS['loan_calls']=array();
$ap->approve($bl,9);
check_sales(count($GLOBALS['loan_calls'])===1&&$GLOBALS['loan_calls'][0]['offtaker']===(int)$otc->id&&$db->where('id',$blapp)->get('crm_loan_applications')->row()->off_taker===(string)$otc->id,'The loan takes the new off-taker customer');

foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($GLOBALS['root'],FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST) as $f) $f->isDir()?rmdir($f->getPathname()):unlink($f->getPathname());
rmdir($GLOBALS['root']);
echo "CRM approval model passed.\n";
