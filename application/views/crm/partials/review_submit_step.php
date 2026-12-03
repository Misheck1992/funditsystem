<?php // Review: what is still missing, a short summary, and Submit (disabled until complete).
$complete=empty($missing) && !empty($lead->applications);
?>
<div class="form-card"><div class="form-card-header"><i class="fa fa-check-circle"></i> Review & submit</div><div class="form-card-body">
<p>Completeness: <strong><?= (int)$lead->completeness ?>%</strong></p>
<?php if($missing): ?><div class="alert alert-warning"><strong>Complete these before submitting:</strong><ul class="m-b-0">
<?php foreach($missing as $key=>$label): ?><li><?= $esc($label) ?></li><?php endforeach; ?></ul></div>
<?php elseif(empty($lead->applications)): ?><div class="alert alert-warning">Add at least one loan application before submitting.</div>
<?php else: ?><div class="alert alert-success">Everything required is filled in.</div><?php endif; ?>
<ul>
<?php if(!$existing && $details): ?><li>Applicant: <?= $esc(trim(($details->Firstname ?? '').' '.($details->Lastname ?? '').($details->EntityName ?? ''))) ?></li><?php endif; ?>
<li>Documents uploaded: <?= count($documents) ?></li>
<?php foreach($lead->applications as $app): ?><li>Application <?= $esc($app->reference) ?>: <?= $esc($app->currency) ?> <?= $esc($app->amount) ?> over <?= $esc($app->months) ?> months (<?= $esc($app->status) ?>)</li><?php endforeach; ?>
</ul>
<form method="post" action="<?= site_url('Crm_leads/submit/'.(int)$lead->id) ?>" onsubmit="return confirm('Submit this lead for review? You will not be able to edit it unless it is sent back.');">
<?= $csrf ?>
<button type="submit" class="btn btn-success" <?= ($complete && in_array($lead->status,array('draft','sent_back'),true))?'':'disabled' ?>>Submit for review</button>
</form></div></div>
