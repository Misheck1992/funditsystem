<?php $esc=function($value){return htmlspecialchars((string)$value,ENT_QUOTES,'UTF-8');};
$csrf=$this->config->item('csrf_protection')?'<input type="hidden" name="'.$esc($this->security->get_csrf_token_name()).'" value="'.$esc($this->security->get_csrf_hash()).'">':'';
$existing=$lead->applicant_kind==='existing';
$business=$lead->customer_type==='business';
$label=function($k){return ucfirst(trim(preg_replace('/(?<=[a-z])(?=[A-Z])|_/',' ',$k)));};
$person=function($id) use($people){return $id?($people[(int)$id] ?? '#'.(int)$id):'';};
$live=function($type,$id){return site_url(($type==='business'?'corporate_customers/read/':'individual_customers/read/').(int)$id);};
$kv=function($row,array $skip=array()) use($esc,$label){
    $out='<table class="table table-sm"><tbody>';
    foreach((array)$row as $k=>$v){ if(in_array($k,array_merge(array('id','lead_id','application_id'),$skip),true)||$v===null||$v===''||!is_scalar($v)) continue; $out.='<tr><th style="width:35%">'.$esc($label($k)).'</th><td>'.$esc($v).'</td></tr>'; }
    return $out.'</tbody></table>';
};
// Images show as thumbnails that open the full file; PDFs and other files as links.
$docs_html=function(array $list) use($esc,$label){
    if(!$list) return '<p class="text-muted">No documents.</p>';
    $out='<div class="d-flex flex-wrap" style="gap:12px">';
    foreach($list as $d){
        $url=base_url('uploads/'.$d->file_path); $name=$d->original_name?:basename($d->file_path);
        $thumb=strpos((string)$d->mime,'image/')===0?'<img src="'.$esc($url).'" alt="'.$esc($name).'" style="max-height:90px;max-width:120px;border:1px solid #ddd">':'<i class="anticon anticon-file-pdf" style="font-size:40px"></i>';
        $out.='<div class="text-center"><a href="'.$esc($url).'" target="_blank" rel="noopener">'.$thumb.'<br><small>'.$esc($label($d->doc_type)).'</small><br><small class="text-muted">'.$esc($name).'</small></a></div>';
    }
    return $out.'</div>';
};
$lead_docs=array(); $share_docs=array(); $app_docs=array();
foreach($lead->documents as $d){
    if($d->application_id) $app_docs[(int)$d->application_id][]=$d; elseif($d->shareholder_id) $share_docs[(int)$d->shareholder_id][]=$d; else $lead_docs[]=$d;
}
$status_label=ucfirst(str_replace('_',' ',$lead->status));
$blocking=$dup['blocking']??array(); $warnings=$dup['warnings']??array(); $open_leads=$dup['open_leads']??array();
$agent_view=!empty($agent_view); $match_count=count($blocking)+count($warnings)+count($open_leads);
$match_note=$match_count.' possible match'.($match_count===1?'':'es').' &mdash; a reviewer will check.';
?>
<div class="main-content">
<div class="page-header"><h2 class="header-title">Review <?= $esc($lead->reference) ?> <span class="badge badge-secondary"><?= $esc($status_label) ?></span></h2>
<div class="header-sub-title"><nav class="breadcrumb breadcrumb-dash"><a href="<?= base_url('Admin') ?>" class="breadcrumb-item"><i class="anticon anticon-home m-r-5"></i>Home</a><a href="<?= site_url('Crm_applications') ?>" class="breadcrumb-item">CRM loan applications</a><span class="breadcrumb-item active">Review</span></nav></div></div>

<?php if($existing): $cust=$lead->customer; $cid=$business?$lead->existing_corporate_id:$lead->existing_individual_id; ?>
<div class="alert alert-info"><strong>Already a customer.</strong> This is a loan for a live customer; the record below is read-only and only the loan application is reviewed.
<a href="<?= $esc($live($lead->customer_type,$cid)) ?>">Open the customer record</a></div>
<div class="card"><div class="card-body"><h5>Customer</h5>
<?php if($cust): $shown=array(); $fields=$business
 ?array('EntityName','RegistrationNumber','TaxIdentificationNumber','phone_number','contact_email','street','city_town','province','category','approval_status')
 :array('Title','Firstname','Middlename','Lastname','Gender','DateOfBirth','PhoneNumber','EmailAddress','AddressLine1','Province','City','Branch','approval_status');
 foreach($fields as $fk) if(isset($cust->$fk)) $shown[$fk]=$cust->$fk;
 if(!$business&&!empty($customer_id_doc)){ $shown['IDType']=$customer_id_doc->IDType; $shown['IDNumber']=$customer_id_doc->IDNumber; } ?><?= $kv($shown) ?><?php else: ?><p class="text-muted">The customer record was not found.</p><?php endif; ?></div></div>
<?php else: ?>
<div class="card"><div class="card-body"><h5><?= $business?'Business':'Applicant' ?> details</h5>
<?= $lead->details?$kv($lead->details):'<p class="text-muted">No details captured.</p>' ?>
<p><strong>Source:</strong> <?= $esc(str_replace('_',' ',ucfirst($lead->source))) ?> &middot; <strong>Branch:</strong> <?= $esc($branches[(int)$lead->branch_id] ?? '') ?> &middot; <strong>Officer:</strong> <?= $esc($person($lead->officer_id)) ?> &middot; <strong>Completeness:</strong> <?= (int)$lead->completeness ?>%</p>
<?php if($lead->latitude!==null&&$lead->longitude!==null): ?><p><strong>Location:</strong> <a href="<?= $esc('https://maps.google.com/?q='.(float)$lead->latitude.','.(float)$lead->longitude) ?>" target="_blank" rel="noopener"><?= (float)$lead->latitude ?>, <?= (float)$lead->longitude ?></a></p><?php endif; ?>
<?php if(!$business): ?><h6>Next of kin</h6>
<p><?= $esc($lead->details->kinFullname ?? '') ?> <?= $esc($lead->details->kinPhonenumber ?? '') ?> <?= $esc($lead->details->kinEmailaddress ?? '') ?></p><?php endif; ?>
</div></div>
<div class="card"><div class="card-body"><h5>KYC documents and photos</h5><?= $docs_html($lead_docs) ?></div></div>
<?php if(!$business): ?>
<div class="card"><div class="card-body"><h5>Bank details</h5>
<table class="table table-sm"><thead><tr><th>Account name</th><th>Account number</th><th>Bank</th><th>Province</th></tr></thead><tbody>
<?php foreach($lead->bank_details as $b): ?><tr><td><?= $esc($b->account_name) ?></td><td><?= $esc($b->account_number) ?></td><td><?= $esc($b->bank_name) ?></td><td><?= $esc($b->bank_branch) ?></td></tr>
<?php endforeach; if(!$lead->bank_details): ?><tr><td colspan="4" class="text-muted">None captured.</td></tr><?php endif; ?></tbody></table></div></div>
<?php else: ?>
<div class="card"><div class="card-body"><h5>Shareholders</h5>
<?php foreach($lead->shareholders as $s): ?><div class="m-b-10"><strong><?= $esc(trim($s->title.' '.$s->first_name.' '.$s->last_name)) ?></strong> (<?= $esc($s->percentage_value) ?>%)
<?= $kv($s,array('title','first_name','last_name','percentage_value')) ?><?= $docs_html($share_docs[(int)$s->id] ?? array()) ?></div>
<?php endforeach; if(!$lead->shareholders): ?><p class="text-muted">None captured.</p><?php endif; ?></div></div>
<?php endif; ?>
<?php endif; ?>

<?php if(!$existing): ?>
<div class="card"><div class="card-body"><h5>Duplicate check</h5>
<?php if(!$blocking&&!$warnings&&!$open_leads): ?><p class="text-muted">No matching customers or open leads.</p><?php endif; ?>
<?php if($agent_view): if($match_count): ?><p><?= $match_note ?></p><?php endif; else: ?>
<?php foreach(array('Blocking matches (same identity document)'=>$blocking,'Warnings (shared phone or email)'=>$warnings) as $title=>$list): if(!$list) continue; ?>
<h6><?= $esc($title) ?></h6><ul>
<?php foreach($list as $m): ?><li><a href="<?= $esc($live($m->customer_type,$m->customer_id)) ?>"><?= $esc($m->name) ?></a> &mdash; matches on <?= $esc($m->match_on) ?> (<?= $esc($m->approval_status) ?>)</li><?php endforeach; ?></ul>
<?php endforeach; ?>
<?php if($open_leads): ?><h6>Other open leads</h6><ul>
<?php foreach($open_leads as $o): ?><li><a href="<?= site_url('Crm_applications/view/'.(int)$o->lead_id) ?>"><?= $esc($o->reference) ?></a> <?= $esc($o->name) ?> &mdash; matches on <?= $esc($o->match_on) ?></li><?php endforeach; ?></ul><?php endif; ?>
<?php endif; ?>
</div></div>
<?php endif; ?>

<div class="card"><div class="card-body"><h5>Loan application<?= count($lead->applications)>1?'s':'' ?></h5>
<?php foreach($lead->applications as $a): ?>
<div class="border rounded p-3 m-b-15"><strong><?= $esc($a->reference) ?></strong> <span class="badge badge-secondary"><?= $esc(ucfirst(str_replace('_',' ',$a->status))) ?></span>
<p><?= $esc($products[(int)$a->loan_product_id] ?? '') ?> &middot; <?= $esc(number_format((float)$a->amount,2)) ?> <?= $esc($a->currency) ?> over <?= (int)$a->months ?> months at <?= $esc($a->interest) ?>% &middot; loan date <?= $esc($a->loan_date) ?></p>
<?= $kv($a,array('reference','client_ref','loan_product_id','amount','months','interest','currency','loan_date','status','lead_id','created_at','updated_at','converted_loan_id')) ?>
<h6>Bank statements</h6>
<table class="table table-sm"><thead><tr><th>Month</th><th>Year</th><th>Credit</th><th>Debit</th></tr></thead><tbody>
<?php foreach($a->statements as $s): ?><tr><td><?= $esc($s->month) ?></td><td><?= $esc($s->year) ?></td><td><?= $esc($s->credit) ?></td><td><?= $esc($s->debit) ?></td></tr>
<?php endforeach; if(!$a->statements): ?><tr><td colspan="4" class="text-muted">None.</td></tr><?php endif; ?></tbody></table>
<h6>Supporting documents</h6><?= $docs_html($app_docs[(int)$a->id] ?? array()) ?></div>
<?php endforeach; if(!$lead->applications): ?><p class="text-muted">No loan application.</p><?php endif; ?></div></div>

<?php if($can['approve']||$can['send_back']||$can['reject']||$can['delete']): ?>
<div class="card"><div class="card-body"><h5>Decision</h5>
<?php if($self_captured&&$lead->status==='submitted'): ?><div class="alert alert-warning">You captured this lead, so someone else must approve it.</div><?php endif; ?>
<?php if($can['approve']): ?>
<form method="post" action="<?= site_url('Crm_applications/approve/'.(int)$lead->id) ?>" class="m-b-20"><?= $csrf ?>
<?php if($blocking&&$agent_view): ?>
<div class="alert alert-warning"><?= $match_note ?></div>
<?php elseif($blocking): ?>
<div class="alert alert-warning"><strong>This applicant matches an existing customer.</strong> Use the existing customer, or give a reason that this is not the same person.
<?php foreach($blocking as $m): ?><div class="radio"><?php if($m->approval_status==='Rejected'): ?><em><?= $esc($m->name) ?> is a Rejected customer; reject this lead instead.</em>
<?php else: ?><label><input type="radio" name="use_existing_customer_id" value="<?= (int)$m->customer_id ?>"> Use existing customer: <?= $esc($m->name) ?> (<?= $esc($m->approval_status) ?>, matches on <?= $esc($m->match_on) ?>)</label><?php endif; ?></div>
<?php endforeach; ?>
<a href="#" onclick="$('input[name=use_existing_customer_id]').prop('checked',false);return false;">Clear choice</a>
<div class="form-group m-t-10"><label for="override_reason">Override reason (not the same person)</label>
<textarea class="form-control" id="override_reason" name="override_reason" rows="2"></textarea></div></div>
<?php endif; ?>
<button type="submit" class="btn btn-success"><?= $existing?'Approve loan':'Approve' ?></button></form>
<?php endif; ?>
<?php if($can['send_back']): ?>
<form method="post" action="<?= site_url('Crm_applications/send_back/'.(int)$lead->id) ?>" class="m-b-20"><?= $csrf ?>
<div class="form-group"><label for="sb_comment">Send back: comment for the capturer</label><textarea class="form-control" id="sb_comment" name="comment" rows="2" required></textarea></div>
<button type="submit" class="btn btn-warning">Send back</button></form>
<?php endif; ?>
<?php foreach(array('reject'=>array('Reject','btn-danger'),'delete'=>array('Delete','btn-outline-danger')) as $act=>$meta): if(!$can[$act]) continue; ?>
<form method="post" action="<?= site_url('Crm_applications/'.$act.'/'.(int)$lead->id) ?>" class="m-b-20"><?= $csrf ?>
<div class="form-group"><label for="<?= $act ?>_reason"><?= $esc($meta[0]) ?>: reason</label><textarea class="form-control" id="<?= $act ?>_reason" name="reason" rows="2" required></textarea></div>
<?php if(!empty($linked_open)): ?><div class="checkbox"><label><input type="checkbox" name="unlink_confirmed" value="1"> Business lead <?= $esc($linked_open[0]->reference) ?> is linked to this lead; unlink it</label></div><?php endif; ?>
<button type="submit" class="btn <?= $meta[1] ?>"><?= $esc($meta[0]) ?></button></form>
<?php endforeach; ?>
</div></div>
<?php endif; ?>

<div class="card"><div class="card-body"><h5>History</h5>
<table class="table table-sm"><thead><tr><th>When</th><th>Action</th><th>Status</th><th>By</th><th>Comment</th></tr></thead><tbody>
<?php foreach($lead->events as $e): ?><tr><td><?= $esc($e->created_at) ?></td><td><?= $esc(ucfirst(str_replace('_',' ',$e->action))) ?></td>
<td><?= $esc(trim(($e->from_status?:'').' '.($e->to_status?'→ '.$e->to_status:''))) ?></td><td><?= $esc($e->actor_type==='staff'?$person($e->actor_id):ucfirst($e->actor_type)) ?></td><td><?= $esc($e->comment) ?></td></tr>
<?php endforeach; ?></tbody></table></div></div>
</div>
