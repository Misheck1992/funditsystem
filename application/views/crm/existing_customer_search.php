<?php $esc=function($value){return htmlspecialchars((string)$value,ENT_QUOTES,'UTF-8');};
$corporate=$kind==='corporate';
$csrf=$this->config->item('csrf_protection')?'<input type="hidden" name="'.$esc($this->security->get_csrf_token_name()).'" value="'.$esc($this->security->get_csrf_hash()).'">':'';
$t=function($k) use($terms){return isset($terms[$k])?$terms[$k]:'';}; ?>
<div class="main-content">
<div class="page-header"><h2 class="header-title">Loan for existing <?= $corporate?'business':'individual' ?></h2>
<div class="header-sub-title"><nav class="breadcrumb breadcrumb-dash"><a href="<?= site_url('Crm_leads') ?>" class="breadcrumb-item">Leads</a><span class="breadcrumb-item active">Existing customer</span></nav></div></div>
<div class="card"><div class="card-body">
<p class="text-muted">Find the customer, then capture only the loan application. Search by name, phone or <?= $corporate?'registration or tax number':'ID number' ?>.</p>
<form method="get" action="<?= site_url('Crm_leads/existing/'.$kind) ?>" class="form-inline m-b-15" style="gap:6px">
<input class="form-control form-control-sm" name="name" placeholder="Name" value="<?= $esc($t('name')) ?>" aria-label="Name">
<input class="form-control form-control-sm" name="phone" placeholder="Phone" value="<?= $esc($t('phone')) ?>" aria-label="Phone">
<input class="form-control form-control-sm" name="id_number" placeholder="<?= $corporate?'Registration / tax number':'ID number' ?>" value="<?= $esc($t('id_number')) ?>" aria-label="ID number">
<button class="btn btn-sm btn-primary" type="submit">Search</button>
</form>
<?php if($terms): ?>
<div class="table-responsive"><table class="table" id="data-table"><thead><tr><th>Name</th><th>Phone</th><th>Action</th></tr></thead><tbody>
<?php foreach($results as $r): ?>
<tr><td><?= $esc($corporate?$r->EntityName:trim($r->Firstname.' '.$r->Lastname)) ?></td><td><?= $esc($corporate?$r->phone_number:$r->PhoneNumber) ?></td>
<td><form method="post" action="<?= site_url('Crm_leads/existing/'.$kind) ?>" class="d-inline"><?= $csrf ?><input type="hidden" name="customer_id" value="<?= (int)$r->id ?>"><button class="btn btn-sm btn-primary" type="submit">Add loan application</button></form></td></tr>
<?php endforeach; ?>
</tbody></table></div>
<?php endif; ?>
</div></div></div>
