<?php
// End to end: real Crm_leads and Crm_applications controllers on the real CRM models, from a new lead to the
// live customer and loan. Only Loan_model::add_loan and the mail/SMS helpers are stubbed. Temporary tables only;
// uploaded and copied files live under a throwaway root, never the project's uploads folder.
ob_start(); require __DIR__.'/crm-leads-pages-regression.php'; ob_end_clean();
require APPPATH.'models/Crm_approval_model.php';
require APPPATH.'controllers/Crm_applications.php';
restore_error_handler();

// Live tables approval writes, with the live NOT NULL columns.
foreach (array('individual_customers','proofofidentity','corporate_customers','branches') as $t) $db->query("DROP TEMPORARY TABLE $t");
$db->query("CREATE TEMPORARY TABLE individual_customers (id INT AUTO_INCREMENT PRIMARY KEY,ClientId INT NOT NULL,Title VARCHAR(20),Firstname VARCHAR(50),Middlename VARCHAR(50),Lastname VARCHAR(50),
  Gender VARCHAR(10),DateOfBirth DATE,EmailAddress VARCHAR(60) NOT NULL DEFAULT '',PhoneNumber VARCHAR(50),kinFullname VARCHAR(50) NOT NULL DEFAULT '',kinPhonenumber VARCHAR(50) NOT NULL DEFAULT '',kinEmailaddress VARCHAR(50) NOT NULL DEFAULT '',
  AddressLine1 VARCHAR(250),AddressLine2 VARCHAR(250),AddressLine3 VARCHAR(200),village VARCHAR(200),chiefta VARCHAR(100),marital VARCHAR(50) NOT NULL DEFAULT '',Province VARCHAR(200),City VARCHAR(200),district VARCHAR(100),
  Country VARCHAR(100) NOT NULL DEFAULT '',plot_number VARCHAR(50) NOT NULL DEFAULT '',ResidentialStatus VARCHAR(200),Profession VARCHAR(250),SourceOfIncome VARCHAR(250),GrossMonthlyIncome DECIMAL(18,2),Branch VARCHAR(200) NOT NULL,
  customer_type VARCHAR(20) NOT NULL DEFAULT 'group',approval_status VARCHAR(20) NOT NULL DEFAULT 'Not Approved',added_by VARCHAR(200),registered_as_sales_agent TINYINT NOT NULL DEFAULT 0,crm_lead_id INT NULL)");
$db->query("CREATE TEMPORARY TABLE proofofidentity (id INT AUTO_INCREMENT PRIMARY KEY,IDType VARCHAR(40) NOT NULL,IDNumber VARCHAR(40) NOT NULL,IssueDate DATE,ExpiryDate DATE,DocImageURL VARCHAR(250) NOT NULL DEFAULT '',ClientId INT NOT NULL,
  photograph VARCHAR(200) NOT NULL DEFAULT '',signature VARCHAR(200) NOT NULL DEFAULT '',Id_back VARCHAR(200) NOT NULL DEFAULT '',id_front VARCHAR(200) NOT NULL DEFAULT '')");
$db->query("CREATE TEMPORARY TABLE corporate_customers (id INT AUTO_INCREMENT PRIMARY KEY,EntityName VARCHAR(250) NOT NULL,DateOfIncorporation DATE,RegistrationNumber VARCHAR(50),entity_type VARCHAR(40),nature_of_business VARCHAR(100) NOT NULL DEFAULT '',
  industry_sector VARCHAR(100) NOT NULL DEFAULT '',street VARCHAR(50),city_town VARCHAR(50) NOT NULL DEFAULT '',province VARCHAR(50),postal_code VARCHAR(50),website VARCHAR(100),financial_year_end DATE,casual_employees INT DEFAULT 0,permanent_employees INT DEFAULT 0,
  ClientId VARCHAR(255) NOT NULL,TaxIdentificationNumber VARCHAR(100),company_certificate VARCHAR(200),tax_id_doc VARCHAR(200),proof_physical_address VARCHAR(100),financial_statement VARCHAR(100),director_nrc_copies VARCHAR(255),
  articles_of_association VARCHAR(255),business_profile VARCHAR(255),pacra_printout VARCHAR(255),Country VARCHAR(2) NOT NULL,Branch VARCHAR(255) NOT NULL,category VARCHAR(20),phone_number VARCHAR(50),contact_email VARCHAR(50),
  business_info TEXT,key_management_info TEXT,approval_status VARCHAR(20) NOT NULL DEFAULT 'Not Approved',added_by INT NOT NULL,linked_individual_id INT NULL,registered_as_sales_agent TINYINT NOT NULL DEFAULT 0,crm_lead_id INT NULL)");
$db->query("CREATE TEMPORARY TABLE account (account_id INT AUTO_INCREMENT PRIMARY KEY,client_id VARCHAR(200) NOT NULL,account_number VARCHAR(200) NOT NULL,balance DECIMAL(18,2) NOT NULL,account_type INT NOT NULL,account_type_product INT,account_status VARCHAR(10) NOT NULL DEFAULT 'Pending',added_by VARCHAR(200) NOT NULL)");
$db->query("CREATE TEMPORARY TABLE bank_details (id INT AUTO_INCREMENT PRIMARY KEY,customer_id INT NOT NULL,account_name VARCHAR(50) NOT NULL,account_number VARCHAR(50) NOT NULL,bank_name VARCHAR(50) NOT NULL,bank_branch INT)");
$db->query("CREATE TEMPORARY TABLE shareholders (id INT AUTO_INCREMENT PRIMARY KEY,title VARCHAR(20) NOT NULL DEFAULT '',corporate_id INT NOT NULL,first_name VARCHAR(100) NOT NULL,last_name VARCHAR(100) NOT NULL,gender VARCHAR(10) NOT NULL,nationality VARCHAR(100) NOT NULL DEFAULT '',
  phone_number VARCHAR(20) NOT NULL DEFAULT '',email_address VARCHAR(100) NOT NULL DEFAULT '',full_address TEXT,added_by INT NOT NULL,idnumber VARCHAR(200),idtype VARCHAR(50),idfile VARCHAR(100))");
$db->query("CREATE TEMPORARY TABLE corporate_shareholders (id INT AUTO_INCREMENT PRIMARY KEY,corporate_id INT NOT NULL,shareholder_id INT NOT NULL,percentage_value FLOAT NOT NULL)");
$db->query("CREATE TEMPORARY TABLE file_library (id INT AUTO_INCREMENT PRIMARY KEY,owner_type VARCHAR(50) NOT NULL,owner_id INT NOT NULL,file_category VARCHAR(50) NOT NULL,file_type VARCHAR(100) NOT NULL,file_name VARCHAR(255) NOT NULL,
  file_path VARCHAR(255) NOT NULL,file_size INT NOT NULL,is_public TINYINT DEFAULT 0,added_by INT NOT NULL,description TEXT,tags VARCHAR(255))");
$db->query("CREATE TEMPORARY TABLE bank_statements (statement_id INT AUTO_INCREMENT PRIMARY KEY,loan_id INT NOT NULL,statement_type VARCHAR(20) DEFAULT 'corporate',credit DECIMAL(18,2) NOT NULL,debit DECIMAL(18,2) NOT NULL,month VARCHAR(20) NOT NULL,year INT NOT NULL,file VARCHAR(200),added_by INT NOT NULL,date_added DATETIME)");
$db->query("CREATE TEMPORARY TABLE loan (loan_id INT PRIMARY KEY,loan_number VARCHAR(30),loan_customer INT,customer_type VARCHAR(20),loan_status VARCHAR(20) NOT NULL DEFAULT 'INITIATED')");
$db->query("CREATE TEMPORARY TABLE loan_files (file_id INT AUTO_INCREMENT PRIMARY KEY,loan_id VARCHAR(200) NOT NULL,file_name VARCHAR(200) NOT NULL,real_file VARCHAR(200) NOT NULL)");
$db->query("CREATE TEMPORARY TABLE branches (id INT PRIMARY KEY,Code VARCHAR(200) NOT NULL,BranchName VARCHAR(255))");
$db->query("INSERT INTO branches VALUES (1,'LSK01','Lusaka')");
$db->query("CREATE TEMPORARY TABLE roles (id INT PRIMARY KEY,RoleName VARCHAR(50))");
$db->query("INSERT INTO roles VALUES (2,'Loan Officer')");
$db->query("CREATE TEMPORARY TABLE employees (id INT PRIMARY KEY,Firstname VARCHAR(50),Lastname VARCHAR(50),Role INT)");
$db->query("INSERT INTO employees VALUES (7,'Cap','Turer',2),(9,'Rev','Iewer',2)");
$db->query("INSERT INTO loan_products VALUES (1,'Salary Advance',NULL,NULL,NULL,NULL)");

// Stubs: add_loan (the real one writes schedules and accounts) and notifications.
$GLOBALS['next_loan']=700; $GLOBALS['loan_calls']=array(); $GLOBALS['mails']=array(); $GLOBALS['sms']=array();
$test_ci->Loan_model=new class {
    public function add_loan($loan_number,$lamount,$lmonths,$interest,$product_id,$ldate,$loan_customer,$customer_type,$worthness_file,$narration,$added_by,$method,$fee_amount,$currency,$offtaker,$processing_fee,$appraisal_data=array()) {
        $per_month=$lamount/(int)$lmonths;
        $id=$GLOBALS['next_loan']++;
        $GLOBALS['loan_calls'][]=compact('lamount','lmonths','loan_customer','customer_type','added_by');
        get_instance()->db->query("INSERT INTO loan (loan_id,loan_number,loan_customer,customer_type,loan_status) VALUES (?,?,?,?,'CREATED')",array($id,'TL'.$id.'/26',$loan_customer,$customer_type));
        return array('loan_id'=>$id,'loan_number'=>'TL'.$id.'/26');
    }
};
function send_loan_application_email($to,$name,$loan_number,$amount) {$GLOBALS['mails'][]=compact('to','loan_number');}
function send_sms($to,$text) {$GLOBALS['sms'][]=compact('to','text');}

// Real models; only the file root moves to a throwaway folder.
$GLOBALS['root']=str_replace(chr(92),'/',sys_get_temp_dir()).'/crm_e2e_test_'.uniqid().'/';
mkdir($GLOBALS['root'].'uploads',0777,true);
$test_ci->Crm_document_model=new class extends Crm_document_model {
    protected function move_file($tmp,$dest) {return copy($tmp,$dest);}
    protected function uploads_dir() {return $GLOBALS['root'].'uploads/';}
};
$test_ci->Crm_approval_model=new class extends Crm_approval_model {protected function site_root() {return $GLOBALS['root'];}};
$real_wf=new Crm_workflow_model(); $real_wf->Crm_lead_model=$m; $test_ci->Crm_workflow_model=$real_wf;
$test_ci->load=new class {public function helper($n) {} public function model($n) {} public function view($v,$d=array()) {$GLOBALS['views'][]=array($v,$d);}};
$GLOBALS['allow']=true; $GLOBALS['agent']=false;
$leads=new Crm_leads(); $apps=new Crm_applications();
$run=function($fn) {try {$fn(); return null;} catch(Redirected $r) {return $r->getMessage();}};
$send=function($fn,array $data) use($run) {$GLOBALS['method']='post'; $GLOBALS['get']=array(); $GLOBALS['post']=$data; $GLOBALS['flash']=array(); return $run($fn);};
$jpeg=$GLOBALS['root'].'src.jpg';
file_put_contents($jpeg,base64_decode('/9j/4AAQSkZJRgABAQEASABIAAD/2wBDAP//////////////////////////////////////////////////////////////////////////////////////wgALCAABAAEBAREA/8QAFBABAAAAAAAAAAAAAAAAAAAAAP/aAAgBAQABPxA='));
$pdf=$GLOBALS['root'].'src.pdf'; file_put_contents($pdf,"%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF");
$upload=function($lead_id,$doc_type,$step,$file,array $extra=array()) use($leads,$send) {
    $_FILES=array('file'=>array('name'=>basename($file),'tmp_name'=>$file,'error'=>UPLOAD_ERR_OK,'size'=>filesize($file)));
    $url=$send(function() use($leads,$lead_id){$leads->upload($lead_id);},array('doc_type'=>$doc_type,'step'=>$step)+$extra);
    $_FILES=array();
    check_sales(($GLOBALS['flash']['success']??'')==='Document uploaded',"Upload $doc_type (".($GLOBALS['flash']['error']??'').')');
    return $url;
};
$saved=function($label) {check_sales(($GLOBALS['flash']['success']??'')==='Draft saved',$label.' saved ('.($GLOBALS['flash']['error']??'').')');};
$lead_row=function($id) use($db) {return $db->where('id',$id)->get('crm_leads')->row();};

try {
    // ---- Individual: capture, submit, send back, fix, resubmit, approve ----
    $GLOBALS['uid']=7;
    $url=$send(function() use($leads){$leads->create('individual');},array());
    check_sales(preg_match('#^Crm_leads/edit/(\d+)/personal$#',$url,$mm)===1,'Individual lead created');
    $il=(int)$mm[1];
    $send(function() use($leads,$il){$leads->edit($il,'personal');},array('Title'=>'Mrs','Firstname'=>'Ann','Lastname'=>'Banda','Gender'=>'FEMALE','DateOfBirth'=>'1990-01-01','branch_id'=>'1')); $saved('Personal');
    $send(function() use($leads,$il){$leads->edit($il,'contacts');},array('PhoneNumber'=>'+260 966 555 444','EmailAddress'=>'ann@example.com','Country'=>'Zambia','Province'=>'Lusaka','City'=>'Lusaka')); $saved('Contacts');
    $send(function() use($leads,$il){$leads->edit($il,'employment');},array('Profession'=>'Teacher','SourceOfIncome'=>'Salary','GrossMonthlyIncome'=>'5000')); $saved('Employment');
    $send(function() use($leads,$il){$leads->edit($il,'kyc');},array('IDType'=>'NATIONAL_IDENTITY_CARD','IDNumber'=>'123456/78/1','IssueDate'=>'2015-01-01')); $saved('KYC');
    $send(function() use($leads,$il){$leads->edit($il,'bank');},array('account_name'=>array('Ann Banda'),'account_number'=>array('0011'),'bank_name'=>array('Zanaco'),'bank_branch'=>array('Lusaka'))); $saved('Bank');
    $upload($il,'id_front','kyc',$jpeg);
    $upload($il,'photograph','kyc',$jpeg);
    $url=$send(function() use($leads,$il){$leads->edit($il,'application');},array('application_id'=>'','loan_product_id'=>'1','amount'=>'10000','months'=>'12','interest'=>'10','currency'=>'ZMW','loan_date'=>'2026-12-01','month'=>array('November'),'year'=>array('2026'),'credit'=>array('900'),'debit'=>array('400')));
    $saved('Application');
    check_sales(preg_match('#\?app=(\d+)$#',$url,$am)===1,'Application step returns to the saved application');
    $ia=(int)$am[1];
    check_sales((int)$lead_row($il)->completeness===100,'Individual lead complete ('.$lead_row($il)->missing_fields.')');
    check_sales($send(function() use($leads,$il){$leads->submit($il);},array())==='Crm_leads'&&$lead_row($il)->status==='submitted','Individual lead submitted');

    $GLOBALS['uid']=9;
    check_sales($send(function() use($apps,$il){$apps->send_back($il);},array('comment'=>'City is wrong'))==='Crm_applications'&&$lead_row($il)->status==='sent_back','Reviewer sends it back');
    $GLOBALS['uid']=7;
    $send(function() use($leads,$il){$leads->edit($il,'contacts');},array('City'=>'Kafue')); $saved('Fix after send back');
    check_sales($send(function() use($leads,$il){$leads->submit($il);},array())==='Crm_leads'&&$lead_row($il)->status==='submitted','Lead resubmitted');
    check_sales($db->where('lead_id',$il)->where('action','resubmitted')->count_all_results('crm_lead_events')===1,'Resubmitted event');

    $GLOBALS['uid']=9;
    $url=$send(function() use($apps,$il){$apps->approve($il);},array());
    check_sales($url==='Crm_applications'&&$lead_row($il)->status==='approved','Individual approved ('.($GLOBALS['flash']['error']??'').')');
    $ic=$db->where('crm_lead_id',$il)->get('individual_customers')->row();
    check_sales($ic&&$ic->Firstname==='Ann'&&$ic->City==='Kafue'&&$ic->Branch==='LSK01'&&$ic->approval_status==='Approved','Live individual customer carries the corrected data');
    $poi=$db->where('ClientId',$ic->ClientId)->get('proofofidentity')->row();
    check_sales($poi&&strpos($poi->id_front,'/')===false&&strpos($poi->photograph,'/')===false&&is_file($GLOBALS['root'].'uploads/'.$poi->photograph)&&$poi->IDNumber==='123456/78/1'&&is_file($GLOBALS['root'].'uploads/'.$poi->id_front),'Uploaded ID front and photograph reach proofofidentity');
    $iloan=$db->where('loan_customer',$ic->id)->where('customer_type','individual')->get('loan')->row();
    check_sales($iloan&&$iloan->loan_status==='INITIATED'&&(int)$db->where('id',$ia)->get('crm_loan_applications')->row()->converted_loan_id===(int)$iloan->loan_id,'Loan created at INITIATED and linked to the application');
    check_sales($db->where('loan_id',$iloan->loan_id)->count_all_results('bank_statements')===1&&$db->where('customer_id',$ic->id)->count_all_results('bank_details')===1,'Statements and bank details copied');
    check_sales(strpos($GLOBALS['flash']['success'],(string)$iloan->loan_id)!==false&&count($GLOBALS['mails'])===1,'Success message names the loan; customer emailed');

    // ---- Business: shareholders + ID file, re-save shareholders, approve ----
    $GLOBALS['uid']=7;
    $url=$send(function() use($leads){$leads->create('business');},array());
    check_sales(preg_match('#^Crm_leads/edit/(\d+)/entity$#',$url,$mm)===1,'Business lead created');
    $bl=(int)$mm[1];
    $send(function() use($leads,$bl){$leads->edit($bl,'entity');},array('EntityName'=>'Acme Ltd','entity_type'=>'Limited Company','category'=>'client','DateOfIncorporation'=>'2015-03-01','RegistrationNumber'=>'RC-9001','TaxIdentificationNumber'=>'TPIN-9001','Country'=>'ZM','branch_id'=>'1')); $saved('Entity');
    $send(function() use($leads,$bl){$leads->edit($bl,'address');},array('contact_email'=>'acme@example.com','phone_number'=>'+260 977 123456','city_town'=>'Lusaka')); $saved('Address');
    $holders=array('id'=>array('',''),'title'=>array('Mr','Mrs'),'first_name'=>array('Sam','Sue'),'last_name'=>array('Phiri','Zulu'),'gender'=>array('male','female'),'nationality'=>array('894','894'),'phone_number'=>array('0977000001','0977000002'),'email_address'=>array('sam@acme.com','sue@acme.com'),'full_address'=>array('',''),'idtype'=>array('NATIONAL_IDENTITY_CARD','PASSPORT'),'idnumber'=>array('111','222'),'percentage_value'=>array('60','40'));
    $send(function() use($leads,$bl){$leads->edit($bl,'shareholders');},$holders); $saved('Shareholders');
    $sh=$m->get($bl)->shareholders;
    check_sales(count($sh)===2,'Two shareholders staged');
    $upload($bl,'id_file','shareholders',$pdf,array('shareholder_id'=>(string)$sh[0]->id));
    $upload($bl,'company_certificate','documents',$pdf);
    // Re-save the shareholders step as the form posts it: ids included, one detail changed.
    $holders['id']=array((string)$sh[0]->id,(string)$sh[1]->id); $holders['last_name'][0]='Phiri-Banda';
    $send(function() use($leads,$bl){$leads->edit($bl,'shareholders');},$holders); $saved('Shareholders re-save');
    $sh2=$m->get($bl)->shareholders;
    check_sales((int)$sh2[0]->id===(int)$sh[0]->id&&$sh2[0]->last_name==='Phiri-Banda','Re-save keeps the shareholder row');
    check_sales($db->where('lead_id',$bl)->where('shareholder_id',$sh[0]->id)->where('doc_type','id_file')->count_all_results('crm_lead_documents')===1,'ID file still points at the shareholder');
    $url=$send(function() use($leads,$bl){$leads->edit($bl,'application');},array('application_id'=>'','loan_product_id'=>'1','amount'=>'25000','months'=>'6','interest'=>'12','currency'=>'ZMW','loan_date'=>'2026-12-01'));
    $saved('Business application');
    check_sales((int)$lead_row($bl)->completeness===100,'Business lead complete ('.$lead_row($bl)->missing_fields.')');
    check_sales($send(function() use($leads,$bl){$leads->submit($bl);},array())==='Crm_leads'&&$lead_row($bl)->status==='submitted','Business lead submitted');

    $GLOBALS['uid']=9;
    $url=$send(function() use($apps,$bl){$apps->approve($bl);},array());
    check_sales($url==='Crm_applications'&&$lead_row($bl)->status==='approved','Business approved ('.($GLOBALS['flash']['error']??'').')');
    $co=$db->where('crm_lead_id',$bl)->get('corporate_customers')->row();
    check_sales($co&&$co->EntityName==='Acme Ltd'&&strpos((string)$co->company_certificate,'/')===false&&is_file($GLOBALS['root'].'uploads/Acme Ltd/'.$co->company_certificate),'Corporate customer with company certificate, filed in uploads/<entity name>/ as the admin does');
    $live=$db->where('corporate_id',$co->id)->order_by('id')->get('shareholders')->result();
    $idfile=$db->where('lead_id',$bl)->where('doc_type','id_file')->get('crm_lead_documents')->row()->file_path;
    check_sales(count($live)===2&&$live[0]->last_name==='Phiri-Banda'&&is_file($GLOBALS['root'].'uploads/Acme Ltd/'.$live[0]->idfile)&&file_get_contents($GLOBALS['root'].'uploads/Acme Ltd/'.$live[0]->idfile)===file_get_contents($GLOBALS['root'].'uploads/'.$idfile)&&$live[1]->idfile===null,'shareholders.idfile set for the shareholder whose ID file was uploaded');
    check_sales($db->where('corporate_id',$co->id)->count_all_results('corporate_shareholders')===2,'corporate_shareholders linked');
    check_sales(count($GLOBALS['loan_calls'])===2&&$GLOBALS['loan_calls'][1]['customer_type']==='institution','Institution loan created');
} finally {
    $_FILES=array();
    if (is_dir($GLOBALS['root'])) {
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($GLOBALS['root'],FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST) as $f) $f->isDir()?rmdir($f->getPathname()):unlink($f->getPathname());
        rmdir($GLOBALS['root']);
    }
}
echo "CRM end to end passed.\n";
