<?php $esc=function($value){return htmlspecialchars((string)$value,ENT_QUOTES,'UTF-8');};
$f=function($k) use($filters){return isset($filters[$k])?$filters[$k]:'';};
$branch_names=array(); foreach($branches as $b) $branch_names[(int)$b->id]=$b->BranchName;
$officer_names=array(); foreach($officers as $o) $officer_names[(int)$o->id]=trim($o->Firstname.' '.$o->Lastname);
$product_names=array(); foreach($products as $p) $product_names[(int)$p->loan_product_id]=$p->product_name;
$tab_url=function($t) use($filters){return site_url('Crm_applications/index').'?'.http_build_query(array('tab'=>$t)+$filters);};
?>
<div class="main-content">
<div class="page-header"><h2 class="header-title">Loan Applications</h2>
<div class="header-sub-title"><nav class="breadcrumb breadcrumb-dash"><a href="<?= base_url('Admin') ?>" class="breadcrumb-item"><i class="anticon anticon-home m-r-5"></i>Home</a><span class="breadcrumb-item active">CRM loan applications</span></nav></div></div>
<div class="card"><div class="card-body">
<ul class="nav nav-tabs m-b-15">
<?php foreach($tabs as $key=>$label): ?>
<li class="nav-item"><a class="nav-link <?= $tab===$key?'active':'' ?>" href="<?= $esc($tab_url($key)) ?>"><?= $esc($label) ?> <span class="badge badge-pill badge-secondary"><?= (int)($counts[$key]??0) ?></span></a></li>
<?php endforeach; ?>
</ul>
<form method="get" action="<?= site_url('Crm_applications/index') ?>" class="form-inline m-b-15" style="gap:6px">
<input type="hidden" name="tab" value="<?= $esc($tab) ?>">
<select class="form-control form-control-sm" name="customer_type" aria-label="Type"><option value="">All types</option>
<?php foreach(array('individual'=>'Individual','business'=>'Business') as $v=>$l): ?><option value="<?= $esc($v) ?>" <?= $f('customer_type')===$v?'selected':'' ?>><?= $esc($l) ?></option><?php endforeach; ?></select>
<select class="form-control form-control-sm" name="source" aria-label="Source"><option value="">All sources</option>
<?php foreach(array('staff'=>'Staff','field_app'=>'Field app','website'=>'Website') as $v=>$l): ?><option value="<?= $esc($v) ?>" <?= $f('source')===$v?'selected':'' ?>><?= $esc($l) ?></option><?php endforeach; ?></select>
<select class="form-control form-control-sm" name="branch_id" aria-label="Branch"><option value="">All branches</option>
<?php foreach($branches as $b): ?><option value="<?= (int)$b->id ?>" <?= (string)$f('branch_id')===(string)$b->id?'selected':'' ?>><?= $esc($b->BranchName) ?></option><?php endforeach; ?></select>
<select class="form-control form-control-sm" name="officer_id" aria-label="Officer"><option value="">All officers</option>
<?php foreach($officers as $o): ?><option value="<?= (int)$o->id ?>" <?= (string)$f('officer_id')===(string)$o->id?'selected':'' ?>><?= $esc(trim($o->Firstname.' '.$o->Lastname)) ?></option><?php endforeach; ?></select>
<select class="form-control form-control-sm" name="loan_product_id" aria-label="Product"><option value="">All products</option>
<?php foreach($products as $p): ?><option value="<?= (int)$p->loan_product_id ?>" <?= (string)$f('loan_product_id')===(string)$p->loan_product_id?'selected':'' ?>><?= $esc($p->product_name) ?></option><?php endforeach; ?></select>
<input type="date" class="form-control form-control-sm" name="date_from" value="<?= $esc($f('date_from')) ?>" aria-label="From">
<input type="date" class="form-control form-control-sm" name="date_to" value="<?= $esc($f('date_to')) ?>" aria-label="To">
<button class="btn btn-sm btn-secondary" type="submit">Filter</button>
</form>
<div class="table-responsive"><table class="table" id="data-table"><thead><tr><th>Application</th><th>Applicant</th><th>Type</th><th>Product</th><th>Amount</th><th>Months</th><th>Source</th><th>Officer</th><th>Submitted</th><th>Status</th><th>Duplicate</th><th>Completeness</th><th>Action</th></tr></thead><tbody>
<?php foreach($rows as $r): $pct=(int)$r->completeness; ?>
<tr><td><?= $esc($r->reference) ?><br><small class="text-muted"><?= $esc($r->lead_reference) ?></small></td>
<td><?= $esc($r->customer_name ?: '(not named)') ?><?php if($r->applicant_kind==='existing'): ?> <span class="badge badge-info">Already a customer</span><?php endif; ?></td>
<td><?= $esc(ucfirst($r->customer_type)) ?></td>
<td><?= $esc($product_names[(int)$r->loan_product_id] ?? '') ?></td>
<td><?= $esc(number_format((float)$r->amount,2)) ?> <?= $esc($r->currency) ?></td><td><?= (int)$r->months ?></td>
<td><?= $esc(str_replace('_',' ',ucfirst($r->source))) ?></td><td><?= $esc($officer_names[(int)$r->officer_id] ?? '') ?></td>
<td><?= $esc($r->submitted_at ?? $r->created_at) ?></td>
<td><span class="badge badge-secondary"><?= $esc(str_replace('_',' ',ucfirst($r->status))) ?></span></td>
<td><?php if($r->duplicate_flag): ?><span class="badge badge-warning">Possible duplicate</span><?php endif; ?></td>
<td><?= $pct ?>%</td>
<td><a class="btn btn-sm btn-light" href="<?= site_url('Crm_applications/view/'.(int)$r->lead_id) ?>">Review</a></td></tr>
<?php endforeach; ?>
</tbody></table></div></div></div></div>
