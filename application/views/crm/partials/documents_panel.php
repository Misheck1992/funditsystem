<?php // Uploads post to Crm_leads/upload/<id> (multipart); stored files are listed with their download links.
$types=array(
    'kyc'=>array('id_front'=>'ID front','id_back'=>'ID back','photograph'=>'Photograph','signature'=>'Signature'),
    'documents'=>array('company_certificate'=>'Company certificate','proof_physical_address'=>'Proof of physical address','financial_statement'=>'Financial statement','tax_id_doc'=>'Tax ID document','director_nrc_copies'=>'Director NRC copies','articles_of_association'=>'Articles of association','business_profile'=>'Business profile','pacra_printout'=>'PACRA printout'),
    'shareholders'=>array('id_file'=>'Shareholder ID file'),
    'application'=>array('payslip'=>'Payslip','bank_statement'=>'Bank statement','business_record'=>'Business record','collateral_photo'=>'Collateral photo','other'=>'Other'),
);
$doc_types=$types[$step];
$editable=in_array($lead->status,array('draft','sent_back'),true);
$app_id=($step==='application' && $application)?(int)$application->id:0;
?>
<div class="card m-t-15"><div class="card-body"><h5>Documents</h5>
<table class="table table-sm"><thead><tr><th>Type</th><th>File</th><th>Uploaded</th></tr></thead><tbody>
<?php $shown=0; foreach($documents as $d): if(!isset($doc_types[$d->doc_type])) continue; if($step==='application' && (int)$d->application_id!==$app_id) continue; $shown++; ?>
<tr><td><?= $esc($doc_types[$d->doc_type]) ?></td><td><a href="<?= base_url('uploads/'.$d->file_path) ?>" target="_blank" rel="noopener"><?= $esc($d->original_name ?: basename($d->file_path)) ?></a></td><td><?= $esc($d->created_at) ?></td></tr>
<?php endforeach; if(!$shown): ?><tr><td colspan="3" class="text-muted">Nothing uploaded yet.</td></tr><?php endif; ?>
</tbody></table>
<?php if($editable && !($step==='application' && !$app_id)): ?>
<form method="post" enctype="multipart/form-data" action="<?= site_url('Crm_leads/upload/'.(int)$lead->id) ?>" class="form-inline" style="gap:6px">
<?= $csrf ?><input type="hidden" name="step" value="<?= $esc($step) ?>">
<?php if($app_id): ?><input type="hidden" name="application_id" value="<?= $app_id ?>"><?php endif; ?>
<select class="form-control form-control-sm" name="doc_type" aria-label="Document type"><?php foreach($doc_types as $v=>$l): ?><option value="<?= $esc($v) ?>"><?= $esc($l) ?></option><?php endforeach; ?></select>
<?php if($step==='shareholders'): ?><select class="form-control form-control-sm" name="shareholder_id" aria-label="Shareholder"><option value="">Shareholder</option><?php foreach($lead->shareholders as $s): ?><option value="<?= (int)$s->id ?>"><?= $esc(trim($s->first_name.' '.$s->last_name)) ?></option><?php endforeach; ?></select><?php endif; ?>
<input type="file" name="file" class="form-control form-control-sm" accept="image/jpeg,image/png,application/pdf" required>
<button type="submit" class="btn btn-sm btn-primary">Upload</button></form>
<small class="text-muted">JPEG, PNG or PDF, up to <?= (int)$this->config->item('crm_upload_max_kb') ?> KB.</small>
<?php elseif($editable): ?><p class="text-muted">Save the application first, then attach supporting documents.</p><?php endif; ?>
</div></div>
