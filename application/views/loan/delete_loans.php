<?php $esc=function($value){return htmlspecialchars((string)$value,ENT_QUOTES,'UTF-8');}; ?>
<div class="main-content">
<div class="page-header"><h2 class="header-title">Delete Loan</h2></div>
<div class="card"><div class="card-body">
<p class="text-muted">Only loans that have never been disbursed are listed. Deletion retains the loan and its audit history.</p>
<div class="table-responsive"><table class="table" id="data-table"><thead><tr><th>Loan number</th><th>Product</th><th>Customer</th><th>Principal</th><th>Status</th><th>Action</th></tr></thead><tbody>
<?php foreach($loans as $loan): ?>
<tr><td><?= $esc($loan->loan_number) ?></td><td><?= $esc($loan->product_name ?: 'Product unavailable') ?></td><td><?= $esc($loan->customer_name ?: ucfirst($loan->customer_type).' #'.$loan->loan_customer) ?></td><td><?= $esc($loan->currency ?? '') ?> <?= number_format($loan->loan_principal,2) ?></td><td><?= $esc($loan->loan_status) ?></td>
<td><a class="btn btn-sm btn-light" href="<?= site_url('loan/view/'.(int)$loan->loan_id) ?>">View</a>
<form method="post" action="<?= site_url('Delete_loans/delete/'.(int)$loan->loan_id) ?>" class="d-inline-flex" style="gap:6px" onsubmit="return confirm('Delete this undisbursed loan? It will be removed from normal pages and totals.');">
<?php if($this->config->item('csrf_protection')): ?><input type="hidden" name="<?= $this->security->get_csrf_token_name() ?>" value="<?= $this->security->get_csrf_hash() ?>"><?php endif; ?>
<input class="form-control form-control-sm" name="reason" placeholder="Reason for deletion" aria-label="Reason for deletion" maxlength="1000" required>
<button class="btn btn-sm btn-danger" type="submit">Delete</button></form></td></tr>
<?php endforeach; ?>
</tbody></table></div></div></div></div>
