<?php $esc=function($value){return htmlspecialchars((string)$value,ENT_QUOTES,'UTF-8');};
$f=function($k) use($filters){return isset($filters[$k])?$filters[$k]:'';};
$csrf=$this->config->item('csrf_protection')?'<input type="hidden" name="'.$esc($this->security->get_csrf_token_name()).'" value="'.$esc($this->security->get_csrf_hash()).'">':'';
$new=function($url,$label,$class) use($csrf){return '<form method="post" action="'.site_url($url).'" class="d-inline">'.$csrf.'<button type="submit" class="btn btn-sm '.$class.'">'.$label.'</button></form>';};
?>
<div class="main-content">
<div class="page-header"><h2 class="header-title">Leads</h2>
<div class="header-sub-title"><nav class="breadcrumb breadcrumb-dash"><a href="<?= base_url('Admin') ?>" class="breadcrumb-item"><i class="anticon anticon-home m-r-5"></i>Home</a><span class="breadcrumb-item active">CRM leads</span></nav></div></div>
<div class="card"><div class="card-body">
<div class="m-b-15">
<?= $new('Crm_leads/create/individual','New individual lead','btn-primary') ?>
<?= $new('Crm_leads/create/business','New business lead','btn-primary') ?>
<a class="btn btn-sm btn-light" href="<?= site_url('Crm_leads/existing/individual') ?>">Loan for existing individual</a>
<a class="btn btn-sm btn-light" href="<?= site_url('Crm_leads/existing/corporate') ?>">Loan for existing business</a>
</div>
<form method="get" action="<?= site_url('Crm_leads') ?>" class="form-inline m-b-15" style="gap:6px">
<select class="form-control form-control-sm" name="customer_type" aria-label="Type"><option value="">All types</option>
<?php foreach(array('individual'=>'Individual','business'=>'Business') as $v=>$l): ?><option value="<?= $esc($v) ?>" <?= $f('customer_type')===$v?'selected':'' ?>><?= $esc($l) ?></option><?php endforeach; ?></select>
<select class="form-control form-control-sm" name="source" aria-label="Source"><option value="">All sources</option>
<?php foreach(array('staff'=>'Staff','field_app'=>'Field app','website'=>'Website') as $v=>$l): ?><option value="<?= $esc($v) ?>" <?= $f('source')===$v?'selected':'' ?>><?= $esc($l) ?></option><?php endforeach; ?></select>
<select class="form-control form-control-sm" name="branch_id" aria-label="Branch"><option value="">All branches</option>
<?php foreach($branches as $b): ?><option value="<?= (int)$b->id ?>" <?= (string)$f('branch_id')===(string)$b->id?'selected':'' ?>><?= $esc($b->BranchName) ?></option><?php endforeach; ?></select>
<select class="form-control form-control-sm" name="officer_id" aria-label="Officer"><option value="">All officers</option>
<?php foreach($officers as $o): ?><option value="<?= (int)$o->id ?>" <?= (string)$f('officer_id')===(string)$o->id?'selected':'' ?>><?= $esc(trim($o->Firstname.' '.$o->Lastname)) ?></option><?php endforeach; ?></select>
<select class="form-control form-control-sm" name="status" aria-label="Status"><option value="">Draft and sent back</option>
<?php foreach(array('draft'=>'Draft','sent_back'=>'Sent back') as $v=>$l): ?><option value="<?= $esc($v) ?>" <?= $f('status')===$v?'selected':'' ?>><?= $esc($l) ?></option><?php endforeach; ?></select>
<input type="date" class="form-control form-control-sm" name="date_from" value="<?= $esc($f('date_from')) ?>" aria-label="From">
<input type="date" class="form-control form-control-sm" name="date_to" value="<?= $esc($f('date_to')) ?>" aria-label="To">
<button class="btn btn-sm btn-secondary" type="submit">Filter</button>
</form>
<div class="table-responsive"><table class="table" id="data-table"><thead><tr><th>Reference</th><th>Name</th><th>Type</th><th>Source</th><th>Officer</th><th>Branch</th><th>Completeness</th><th>Status</th><th>Last updated</th><th>Action</th></tr></thead><tbody>
<?php
$branch_names=array(); foreach($branches as $b) $branch_names[(int)$b->id]=$b->BranchName;
$officer_names=array(); foreach($officers as $o) $officer_names[(int)$o->id]=trim($o->Firstname.' '.$o->Lastname);
foreach($leads as $lead):
$missing=json_decode((string)$lead->missing_fields,true); $missing=is_array($missing)?$missing:array();
$pct=(int)$lead->completeness; ?>
<tr><td><?= $esc($lead->reference) ?></td>
<td><?= $esc($lead->customer_name ?: '(not named yet)') ?>
<?php if($lead->applicant_kind==='existing'):
 $live=$lead->customer_type==='business'?'corporate_customers/read/'.(int)$lead->existing_corporate_id:'individual_customers/read/'.(int)$lead->existing_individual_id; ?>
 <a class="badge badge-info" href="<?= site_url($live) ?>">Already a customer</a><?php endif; ?></td>
<td><?= $esc(ucfirst($lead->customer_type)) ?></td><td><?= $esc(str_replace('_',' ',ucfirst($lead->source))) ?></td>
<td><?= $esc($officer_names[(int)$lead->officer_id] ?? '') ?></td><td><?= $esc($branch_names[(int)$lead->branch_id] ?? '') ?></td>
<td><div class="progress" style="min-width:90px"><div class="progress-bar" role="progressbar" style="width:<?= $pct ?>%" aria-valuenow="<?= $pct ?>" aria-valuemin="0" aria-valuemax="100"><?= $pct ?>%</div></div><small class="text-muted"><?= count($missing) ?> missing</small></td>
<td><?php if($lead->status==='sent_back'): ?><span class="badge badge-warning" title="<?= $esc($lead->sent_back_reason) ?>">Sent back</span><?php else: ?><span class="badge badge-secondary">Draft</span><?php endif; ?></td>
<td><?= $esc($lead->updated_at) ?></td>
<td><a class="btn btn-sm btn-light" href="<?= site_url('Crm_leads/edit/'.(int)$lead->id) ?>">Continue</a>
<?php if(!empty($can_delete)): ?><a class="btn btn-sm btn-outline-danger" href="<?= site_url('Crm_applications/view/'.(int)$lead->id) ?>">Review / delete</a><?php endif; ?></td></tr>
<?php endforeach; ?>
</tbody></table></div></div></div></div>
