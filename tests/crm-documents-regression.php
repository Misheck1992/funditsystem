<?php
// Bootstrap shared with the lead tests: temp CRM tables, stub session/config/log_activity.
ob_start(); require __DIR__.'/crm-leads-regression.php'; ob_end_clean();
require APPPATH.'models/Crm_document_model.php';
$test_ci->Crm_lead_model=$m; $GLOBALS['audit_fail']=false;
$d=new class extends Crm_document_model {
    protected function move_file($tmp,$dest) {return copy($tmp,$dest);}
};
$tmpdir=sys_get_temp_dir().'/crm_doc_test_'.uniqid(); mkdir($tmpdir);
$jpeg=$tmpdir.'/a.jpg';
file_put_contents($jpeg,base64_decode('/9j/4AAQSkZJRgABAQEASABIAAD/2wBDAP//////////////////////////////////////////////////////////////////////////////////////wgALCAABAAEBAREA/8QAFBABAAAAAAAAAAAAAAAAAAAAAP/aAAgBAQABPxA='));
$fake=$tmpdir.'/b.jpg'; file_put_contents($fake,"<?php echo 'x';");
$big=$tmpdir.'/c.pdf'; file_put_contents($big,"%PDF-1.4\n".str_repeat('a',5121*1024));
$f=function($p,$n) {return array('name'=>$n,'type'=>'image/jpeg','tmp_name'=>$p,'size'=>filesize($p),'error'=>0);};
$root=dirname(APPPATH).'/uploads/crm/';
$lead=null;
try {
    $lid=$m->create_lead(array('customer_type'=>'individual','source'=>'staff','branch_id'=>1),array('Firstname'=>'Ann'),5);
    $lead=$m->get($lid);
    check_sales(isset($m->refresh_completeness($lid)['missing']['doc:id_front']),'id_front missing before upload');
    $id=$d->add($lid,'id_front',$f($jpeg,'nrc.jpg'),array('client_ref'=>'up1'),5);
    $row=$db->where('id',$id)->get('crm_lead_documents')->row();
    check_sales(strpos($row->file_path,'crm/'.$lead->reference.'/id_front_')===0&&substr($row->file_path,-4)==='.jpg'&&file_exists(dirname(APPPATH).'/uploads/'.$row->file_path),'Valid jpeg stored under uploads/crm/<ref>');
    check_sales($row->mime==='image/jpeg'&&$row->original_name==='nrc.jpg'&&(int)$row->uploaded_by===5,'Metadata stored');
    check_sales(!isset($m->refresh_completeness($lid)['missing']['doc:id_front']),'Completeness loses doc:id_front');
    check_sales($db->where('action','document_added')->count_all_results('crm_lead_events')===1&&$db->where('activity_cate','crm_document_added')->count_all_results('activity_logger')===1,'document_added event and audit');
    check_sales($d->add($lid,'id_front',$f($jpeg,'nrc.jpg'),array('client_ref'=>'up1'),5)===$id&&$db->count_all('crm_lead_documents')===1,'Same client_ref returns same row');
    check_sales(count($d->for_lead($lid))===1,'for_lead lists documents');
    foreach (array('php disguised as jpg'=>array('id_back',$f($fake,'x.jpg')),'oversize'=>array('id_back',$f($big,'x.pdf')),'bad type'=>array('selfie',$f($jpeg,'s.jpg'))) as $label=>$a) {
        try {$d->add($lid,$a[0],$a[1],array(),5); throw new LogicException($label);} catch(Crm_rule_exception $e) {check_sales(true,"Rejected: $label");}
    }
    $bad=$f($jpeg,'x.jpg'); $bad['error']=1;
    try {$d->add($lid,'id_back',$bad,array(),5); throw new LogicException('upload error');} catch(Crm_rule_exception $e) {}
    check_sales($db->count_all('crm_lead_documents')===1,'Rejected uploads leave no rows');
    $other=$m->create_lead(array('customer_type'=>'individual','source'=>'staff','branch_id'=>1),array('Firstname'=>'Bob'),5);
    $oref=$m->get($other)->reference;
    $db->insert('crm_lead_shareholders',array('lead_id'=>$other,'first_name'=>'S'));
    $osh=$db->insert_id();
    $db->insert('crm_loan_applications',array('lead_id'=>$other,'reference'=>'LA-X-1','status'=>'draft'));
    $oapp=$db->insert_id();
    foreach (array('foreign application'=>array('application_id'=>$oapp),'foreign shareholder'=>array('shareholder_id'=>$osh),'client_ref on another lead'=>array('client_ref'=>'up1')) as $label=>$o) {
        try {$d->add($label==='client_ref on another lead'?$other:$lid,'id_back',$f($jpeg,'b.jpg'),$o,5); throw new LogicException($label);} catch(Crm_rule_exception $e) {check_sales(true,"Rejected: $label");}
    }
    try {$d->add($lid,'selfie',$f($jpeg,'b.jpg'),array('client_ref'=>'up1'),5); throw new LogicException('retry bad type');} catch(Crm_rule_exception $e) {}
    check_sales(!is_dir($root.$oref)&&$db->count_all('crm_lead_documents')===1,'Failed uploads leave no row or empty folder');
    $okid=$d->add($other,'id_back',$f($jpeg,'b.jpg'),array('shareholder_id'=>$osh,'application_id'=>$oapp),5);
    check_sales((int)$db->where('id',$okid)->get('crm_lead_documents')->row()->shareholder_id===(int)$osh,'Own shareholder/application accepted');
    $db->where('id',$lid)->update('crm_leads',array('status'=>'submitted'));
    try {$d->add($lid,'id_back',$f($jpeg,'b.jpg'),array(),5); throw new LogicException('submitted');} catch(Crm_rule_exception $e) {check_sales($e->getMessage()==='This lead can no longer be edited.','Submitted lead rejects uploads');}
    $db->where('id',$lid)->update('crm_leads',array('status'=>'draft'));
    $GLOBALS['audit_fail']=true;
    try {$d->add($lid,'id_back',$f($jpeg,'b.jpg'),array(),5); throw new LogicException('audit');} catch(Crm_rule_exception $e) {}
    $GLOBALS['audit_fail']=false;
    check_sales($db->count_all('crm_lead_documents')===2&&count(glob($root.$lead->reference.'/*'))===1,'Audit failure rolls back row and file');
} finally {
    if(isset($oref)) {foreach(glob($root.$oref.'/*')?:array() as $x) unlink($x); @rmdir($root.$oref);}
    if($lead) {foreach(glob($root.$lead->reference.'/*')?:array() as $x) unlink($x); @rmdir($root.$lead->reference);}
    @rmdir($root);
    foreach(glob($tmpdir.'/*') as $x) unlink($x); rmdir($tmpdir);
}
echo "CRM document model passed.\n";
