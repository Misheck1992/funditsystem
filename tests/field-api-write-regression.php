<?php
// Field API writes: lead, details, shareholders, location, application, documents, submit, repeat loans,
// client_ref retries, stale-edit conflicts, scoping, and the full lifecycle through to approval.
require __DIR__.'/field_api_setup.inc.php';
require_once APPPATH.'models/Crm_approval_model.php';
// The live tables approval writes (same definitions as tests/crm-end-to-end-regression.php).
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
$db->query("INSERT INTO individual_customers (id,ClientId,Firstname,Lastname,PhoneNumber,Branch,approval_status,added_by) VALUES (1,501,'Mine','Customer','0977','LSK01','Approved','7'),(2,502,'Theirs','Person','0966','LSK01','Approved','8'),(3,503,'Gone','Away','0955','LSK01','Rejected','7')");
$db->query("INSERT INTO proofofidentity (IDType,IDNumber,ClientId) VALUES ('NATIONAL_IDENTITY_CARD','111111/11/1',501)");
$GLOBALS['next_loan']=700;
$test_ci->Loan_model=new class {
    public function add_loan($loan_number,$lamount,$lmonths,$interest,$product_id,$ldate,$loan_customer,$customer_type,$worthness_file,$narration,$added_by,$method,$fee_amount,$currency,$offtaker,$processing_fee,$appraisal_data=array()) {
        $per_month=$lamount/(int)$lmonths;
        $id=$GLOBALS['next_loan']++;
        get_instance()->db->query("INSERT INTO loan (loan_id,loan_number,loan_customer,customer_type,loan_status) VALUES (?,?,?,?,'INITIATED')",array($id,'TL'.$id,$loan_customer,$customer_type));
        return array('loan_id'=>$id,'loan_number'=>'TL'.$id);
    }
};
function send_sms($to,$text) {}

// Files go to a throwaway root, never the project's uploads folder.
$GLOBALS['root']=str_replace(chr(92),'/',sys_get_temp_dir()).'/field_api_test_'.uniqid().'/';
mkdir($GLOBALS['root'].'uploads',0777,true);
$test_ci->Crm_document_model=new class extends Crm_document_model {
    protected function move_file($tmp,$dest) {return copy($tmp,$dest);}
    protected function uploads_dir() {return $GLOBALS['root'].'uploads/';}
};
$test_ci->Crm_approval_model=new class extends Crm_approval_model {protected function site_root() {return $GLOBALS['root'];}};
$jpeg=$GLOBALS['root'].'src.jpg';
file_put_contents($jpeg,base64_decode('/9j/4AAQSkZJRgABAQEASABIAAD/2wBDAP//////////////////////////////////////////////////////////////////////////////////////wgALCAABAAEBAREA/8QAFBABAAAAAAAAAAAAAAAAAAAAAP/aAAgBAQABPxA='));
function upload($lead_id,$token,array $fields) {
    $_FILES=array('file'=>array('name'=>'photo.jpg','tmp_name'=>$GLOBALS['jpeg'],'error'=>UPLOAD_ERR_OK,'size'=>filesize($GLOBALS['jpeg'])));
    $GLOBALS['post']=$fields;
    $r=api('document_upload',array($lead_id),$token);
    $GLOBALS['post']=array(); $_FILES=array();
    return $r;
}

try {
$t7=token_for('agent7'); $t8=token_for('agent8');
$full=array('Title'=>'Mrs','Firstname'=>'Ann','Lastname'=>'Phiri','Gender'=>'FEMALE','DateOfBirth'=>'1990-01-01','PhoneNumber'=>'+260971234567',
    'Province'=>'Lusaka','City'=>'Lusaka','Profession'=>'Teacher','SourceOfIncome'=>'Salary','GrossMonthlyIncome'=>'9000',
    'IDType'=>'NATIONAL_IDENTITY_CARD','IDNumber'=>'222222/22/2','IssueDate'=>'2015-01-01','EmailAddress'=>'ann@example.com','Country'=>'Zambia','AddressLine1'=>'Plot 1');

// Create
list($s,$p)=api('lead_create',array(),$t7,array('client_ref'=>'r1','customer_type'=>'individual','details'=>array('Firstname'=>'Ann')));
check_sales($s===200&&$p['lead']['client_ref']==='r1'&&$p['lead']['status']==='draft','lead_create returns the lead');
$id=$p['lead']['id'];
$row=$db->where('id',$id)->get('crm_leads')->row();
check_sales($row->source==='field_app'&&$row->device_id==='dev-agent7'&&(int)$row->officer_id===7,'Lead from the field app, with device and officer');
check_sales($db->where('lead_id',$id)->get('crm_lead_events')->row()->actor_type==='officer','Events say an officer acted');
list($s,$p)=api('lead_create',array(),$t7,array('client_ref'=>'r1','customer_type'=>'individual','details'=>array()));
check_sales($s===200&&$p['lead']['id']===$id&&$db->count_all('crm_leads')===1,'client_ref retry returns the same lead');
list($s,$p)=api('lead_create',array(),$t8,array('client_ref'=>'r1','customer_type'=>'individual','details'=>array()));
check_sales($s===404&&$p['error']['code']==='not_found','Another officer\'s client_ref is not found');
list($s,$p)=api('lead_create',array(),$t7,array('client_ref'=>'r2','customer_type'=>'robot','details'=>array()));
check_sales($s===422&&$p['error']['code']==='rule','A rule refusal is 422');
list($s,$p)=api('lead_create',array(),$t7,array('client_ref'=>'r1','customer_type'=>'individual'),'get');
check_sales($s===405,'Writes need POST');

// Details with the stale-edit check
$base=$db->where('id',$id)->get('crm_leads')->row()->updated_at;
list($s,$p)=api('lead_details',array($id),$t7,array('base_updated_at'=>'2001-01-01 00:00:00','details'=>array('Lastname'=>'X')));
check_sales($s===409&&$p['error']['code']==='conflict'&&$p['error']['details']['server']['id']===$id,'A stale edit is a 409 with the server copy');
check_sales($db->where('lead_id',$id)->get('crm_lead_individuals')->row()->Lastname===null,'A stale edit changes nothing');
list($s,$p)=api('lead_details',array($id),$t7,array('details'=>array('Lastname'=>'X')));
check_sales($s===422,'An edit without base_updated_at is refused');
list($s,$p)=api('lead_details',array($id),$t7,array('base_updated_at'=>$base,'details'=>$full));
check_sales($s===200&&$p['lead']['details']['Lastname']==='Phiri','Details saved');
list($s,$p)=api('lead_branch',array($id),$t7,array('base_updated_at'=>$p['lead']['updated_at'],'branch_id'=>1));
check_sales($s===200&&$p['lead']['branch_id']===1,'Branch saved');
list($s,$p)=api('lead_bank',array($id),$t7,array('base_updated_at'=>$p['lead']['updated_at'],'rows'=>array(array('account_name'=>'Ann','account_number'=>'1','bank_name'=>'ZB','bank_branch'=>'Lusaka'))));
check_sales($s===200&&count($p['lead']['bank_details'])===1,'Bank details saved');

// Location
list($s,$p)=api('lead_location',array($id),$t7,array('latitude'=>7.5,'longitude'=>200));
check_sales($s===422,'An impossible location is refused');
list($s,$p)=api('lead_location',array($id),$t7,array('latitude'=>-15.4,'longitude'=>28.3));
$row=$db->where('id',$id)->get('crm_leads')->row();
check_sales($s===200&&abs($p['lead']['latitude']+15.4)<0.0001&&$row->captured_at!==null,'Location saved, captured_at set');

// Documents
list($s,$p)=upload($id,$t7,array('doc_type'=>'id_front','client_ref'=>'d1'));
check_sales($s===200&&count($p['lead']['documents'])===1&&$p['lead']['documents'][0]['client_ref']==='d1','Document uploaded');
list($s,$p)=upload($id,$t7,array('doc_type'=>'x','client_ref'=>'d9'));
check_sales($s===422,'Unknown document type refused');
list($s,$p)=upload($id,$t7,array('doc_type'=>'photograph','client_ref'=>'d2'));
list($s,$p)=upload($id,$t7,array('doc_type'=>'id_front','client_ref'=>'d1'));
check_sales($s===200&&count($p['lead']['documents'])===2,'Document client_ref retry does not duplicate');

// Application
list($s,$p)=api('application_save',array($id),$t7,array('client_ref'=>'a1','data'=>array('loan_product_id'=>1,'amount'=>1000,'months'=>6,'interest'=>10,'currency'=>'ZMW','loan_date'=>date('Y-m-d'))));
check_sales($s===200&&count($p['lead']['applications'])===1,'Application saved');
$app=$p['lead']['applications'][0];
list($s,$p)=api('application_save',array($id),$t7,array('client_ref'=>'a1','data'=>array('amount'=>5)));
check_sales($s===200&&count($p['lead']['applications'])===1&&$p['lead']['applications'][0]['amount']==1000,'Application client_ref retry returns the same application');
list($s,$p)=api('application_save',array($id),$t7,array('application_id'=>$app['id'],'base_updated_at'=>'2001-01-01 00:00:00','data'=>array('amount'=>2000)));
check_sales($s===409,'A stale application edit is a 409');
list($s,$p)=api('application_save',array($id),$t7,array('client_ref'=>'a2','data'=>array('months'=>0)));
check_sales($s===422,'Months 0 refused by the CRM rules');
list($s,$p)=api('application_save',array($id),$t7,array('client_ref'=>'a3','data'=>array('amount'=>50)));
$a3=end($p['lead']['applications'])['id'];
list($s,$p)=api('application_delete',array($a3),$t7);
check_sales($s===200&&count($p['lead']['applications'])===1,'Draft application deleted');
list($s,$p)=api('application_statements',array($app['id']),$t7,array('rows'=>array(array('month'=>'January','year'=>'2026','credit'=>100,'debit'=>50))));
check_sales($s===200&&count($p['lead']['applications'][0]['statements'])===1,'Statements saved');

// Scope: officer 8 cannot reach any of it
$before=json_encode($db->where('id',$id)->get('crm_leads')->row());
$calls=array(
    array('lead_details',array($id),array('base_updated_at'=>$base,'details'=>array('Lastname'=>'Hack'))),
    array('lead_branch',array($id),array('base_updated_at'=>$base,'branch_id'=>1)),
    array('lead_bank',array($id),array('base_updated_at'=>$base,'rows'=>array())),
    array('lead_shareholders',array($id),array('base_updated_at'=>$base,'rows'=>array())),
    array('lead_location',array($id),array('latitude'=>1,'longitude'=>1)),
    array('application_save',array($id),array('client_ref'=>'h1','data'=>array())),
    array('application_delete',array($app['id']),array()),
    array('application_statements',array($app['id']),array('rows'=>array())),
    array('lead_submit',array($id),array()),
);
foreach ($calls as $c) {
    list($s,$p)=api($c[0],$c[1],$t8,$c[2]);
    check_sales($s===404&&$p['error']['code']==='not_found',"$c[0] on another officer's lead is 404 (got $s)");
}
list($s,$p)=upload($id,$t8,array('doc_type'=>'id_back','client_ref'=>'h2'));
check_sales($s===404,'Upload to another officer\'s lead is 404');
$doc=$db->where('client_ref','d1')->get('crm_lead_documents')->row();
list($s,$p)=api('document',array($doc->id),$t8,array(),'get');
check_sales($s===404,'Another officer\'s document is 404');
check_sales(json_encode($db->where('id',$id)->get('crm_leads')->row())===$before&&$db->where('lead_id',$id)->get('crm_lead_individuals')->row()->Lastname==='Phiri','Nothing changed by officer 8');

// Document download
list($s,$p)=api('document',array($doc->id),$t7,array(),'get');
check_sales($s===200&&$p['mime']==='image/jpeg'&&is_file($p['file'])&&strpos($p['file'],$GLOBALS['root'])===0,'My document streams from the stored file');

// Submit, retry, send back, resubmit, approve
list($s,$p)=api('lead_create',array(),$t7,array('client_ref'=>'r3','customer_type'=>'individual','details'=>array('Firstname'=>'Half')));
list($s,$p)=api('lead_submit',array($p['lead']['id']),$t7);
check_sales($s===422&&isset($p['error']['details']['missing']['Lastname']),'Submitting an incomplete lead lists what is missing');
list($s,$p)=api('lead_submit',array($id),$t7);
check_sales($s===200&&$p['lead']['status']==='submitted','Lead submitted');
check_sales($db->where('lead_id',$id)->where('action','submitted')->get('crm_lead_events')->row()->actor_type==='officer','Submit recorded as the officer');
list($s,$p)=api('lead_submit',array($id),$t7);
check_sales($s===200&&$p['lead']['status']==='submitted','A repeated submit returns the submitted lead');
list($s,$p)=upload($id,$t7,array('doc_type'=>'id_front','client_ref'=>'d1'));
check_sales($s===200,'Document client_ref retry after submit returns the lead');
list($s,$p)=api('application_save',array($id),$t7,array('client_ref'=>'a1','data'=>array()));
check_sales($s===200,'Application client_ref retry after submit returns the lead');
list($s,$p)=api('lead_create',array(),$t7,array('client_ref'=>'r1','customer_type'=>'individual','details'=>array()));
check_sales($s===200&&$p['lead']['id']===$id,'Lead client_ref retry after submit returns the lead');

$wf=$test_ci->Crm_workflow_model; $since=date('Y-m-d H:i:s',time()-1);
$wf->send_back($id,'Photo is blurred',9);
list($s,$p)=api('refresh',array(),$t7,array(),'get',array('since'=>$since));
$l=array_values(array_filter($p['leads'],function($l) use($id){return $l['id']===$id;}))[0];
check_sales($l['status']==='sent_back'&&$l['comment']==='Photo is blurred','The officer sees the send-back and its comment');
list($s,$p)=api('lead_details',array($id),$t7,array('base_updated_at'=>$l['updated_at'],'details'=>array('City'=>'Kitwe')));
check_sales($s===200,'The officer edits a sent-back lead');
list($s,$p)=api('lead_submit',array($id),$t7);
check_sales($s===200&&$p['lead']['status']==='submitted'&&$db->where('lead_id',$id)->where('action','resubmitted')->count_all_results('crm_lead_events')===1,'Resubmitted');
$test_ci->Crm_approval_model->approve($id,9,array());
list($s,$p)=api('refresh',array(),$t7,array(),'get',array('since'=>$since));
$l=array_values(array_filter($p['leads'],function($l) use($id){return $l['id']===$id;}))[0];
check_sales($l['status']==='approved'&&$p['dashboard']['approved_month']===1,'The officer sees the approval and it counts');
list($s,$p)=api('lead_details',array($id),$t7,array('base_updated_at'=>$l['updated_at'],'details'=>array('City'=>'Ndola')));
check_sales($s===422,'An approved lead cannot be edited');
list($s,$p)=api('lead_submit',array($id),$t7);
check_sales($s===200&&$p['lead']['status']==='approved','A submit resent after approval returns the lead as it is (nothing left stuck on the tablet)');

// Repeat loans
list($s,$p)=api('repeat_loan',array(),$t7,array('client_ref'=>'rl1','customer_type'=>'individual','customer_id'=>1));
check_sales($s===200&&$p['lead']['applicant_kind']==='existing'&&$p['lead']['existing_customer']['id']===1,'Repeat loan for my customer');
$rl=$p['lead']['id'];
check_sales($db->where('id',$rl)->get('crm_leads')->row()->client_ref==='rl1','Repeat loan keeps its client_ref');
list($s,$p)=api('repeat_loan',array(),$t7,array('client_ref'=>'rl1','customer_type'=>'individual','customer_id'=>1));
check_sales($s===200&&$p['lead']['id']===$rl,'Repeat loan retry returns the same lead');
list($s,$p)=api('repeat_loan',array(),$t7,array('client_ref'=>'rl2','customer_type'=>'individual','customer_id'=>2));
check_sales($s===404,'Another officer\'s customer is not found');
list($s,$p)=api('repeat_loan',array(),$t7,array('client_ref'=>'rl3','customer_type'=>'individual','customer_id'=>3));
check_sales($s===422,'A Rejected customer is refused');

// Shareholders come back with ids
list($s,$p)=api('lead_create',array(),$t7,array('client_ref'=>'b1','customer_type'=>'business','details'=>array('EntityName'=>'Biz')));
$b=$p['lead'];
list($s,$p)=api('lead_shareholders',array($b['id']),$t7,array('base_updated_at'=>$b['updated_at'],'rows'=>array(array('first_name'=>'S','last_name'=>'H','gender'=>'male','percentage_value'=>100))));
check_sales($s===200&&is_int($p['lead']['shareholders'][0]['id']),'Shareholders come back with ids');
list($s,$p)=upload($b['id'],$t7,array('doc_type'=>'id_file','client_ref'=>'s1','shareholder_id'=>$p['lead']['shareholders'][0]['id']));
check_sales($s===200&&$p['lead']['documents'][0]['shareholder_id']===$p['lead']['shareholders'][0]['id'],'A shareholder document can name its shareholder');

// Off-taker: business loans only, and any approved off-taker, as the admin's corporate loan form offers.
$db->query("INSERT INTO corporate_customers (id,EntityName,Country,Branch,category,approval_status,added_by) VALUES (9001,'My Offtaker','ZM','1','off_taker','Approved',7),(9002,'Their Offtaker','ZM','1','off_taker','Approved',8),(9003,'Pending Offtaker','ZM','1','off_taker','Not Approved',7),(9004,'My Client','ZM','1','client','Approved',7)");
list($s,$p)=api('lead_create',array(),$t7,array('client_ref'=>'oi','customer_type'=>'individual','details'=>array('Firstname'=>'Ind')));
list($s,$p)=api('application_save',array($p['lead']['id']),$t7,array('client_ref'=>'o1','data'=>array('off_taker'=>9001)));
check_sales($s===422,'An individual loan takes no off-taker');
foreach (array('9003'=>'a not yet approved','9004'=>'a client (not an off-taker) as','Acme'=>'a typed') as $ot=>$what) {
    list($s,$p)=api('application_save',array($b['id']),$t7,array('client_ref'=>'o-'.$ot,'data'=>array('off_taker'=>$ot)));
    check_sales($s===422,"A business loan refuses $what off-taker");
}
list($s,$p)=api('application_save',array($b['id']),$t7,array('client_ref'=>'o2','data'=>array('off_taker'=>9001)));
$o2=array_values(array_filter($p['lead']['applications'],function($a){return $a['client_ref']==='o2';}));
check_sales($s===200&&count($o2)===1&&(string)$o2[0]['off_taker']==='9001',"A business loan takes an approved off-taker");
list($s,$p)=api('application_save',array($b['id']),$t7,array('client_ref'=>'o3','data'=>array('off_taker'=>9002)));
check_sales($s===200,"A business loan takes an approved off-taker another officer registered");
// An off-taker registered on the tablet with the loan: its own business lead (category Off-taker), named by client_ref.
list($s,$p)=api('lead_create',array(),$t7,array('client_ref'=>'ot-lead','customer_type'=>'business','details'=>array('EntityName'=>'New Buyer','category'=>'off_taker')));
$otl=$p['lead']['id'];
list($s,$p)=api('application_save',array($b['id']),$t7,array('client_ref'=>'o4','data'=>array('off_taker'=>'','off_taker_lead_ref'=>'ot-lead')));
$o4=array_values(array_filter($p['lead']['applications'],function($a){return $a['client_ref']==='o4';}));
check_sales($s===200&&$o4[0]['off_taker_lead_ref']==='ot-lead'&&$o4[0]['off_taker_lead_id']===$otl&&$o4[0]['off_taker']===null,'A loan names an off-taker being registered, by its lead reference');
list($s,$p)=api('application_save',array($b['id']),$t7,array('application_id'=>$o4[0]['id'],'base_updated_at'=>$o4[0]['updated_at'],'data'=>array('off_taker'=>9001)));
$o4=array_values(array_filter($p['lead']['applications'],function($a){return $a['client_ref']==='o4';}));
check_sales($s===200&&$o4[0]['off_taker_lead_ref']===null&&(string)$o4[0]['off_taker']==='9001','Choosing an approved off-taker drops the registration link');
list($s,$p)=api('application_save',array($b['id']),$t7,array('client_ref'=>'o5','data'=>array('off_taker_lead_ref'=>'no-such-lead')));
check_sales($s===422,'A registration that has not arrived is refused');
list($s,$p)=api('lead_create',array(),$t7,array('client_ref'=>'client-lead','customer_type'=>'business','details'=>array('EntityName'=>'Not a buyer','category'=>'client')));
list($s,$p)=api('application_save',array($b['id']),$t7,array('client_ref'=>'o6','data'=>array('off_taker_lead_ref'=>'client-lead')));
check_sales($s===422,'A business lead that is not an off-taker cannot be named as one');
echo "field api write regression: all checks passed\n";
} finally {
    $it=new RecursiveIteratorIterator(new RecursiveDirectoryIterator($GLOBALS['root'],FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($it as $f) $f->isDir()?rmdir($f->getPathname()):unlink($f->getPathname());
    rmdir($GLOBALS['root']);
}
