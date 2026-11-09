<?php if ($approval_status === 'Not Approved' && has_access($customer_route . '/approve')): ?>
<div class="card border-success mb-3"><div class="card-body d-flex align-items-center justify-content-between flex-wrap">
<div><strong>Waiting for approval</strong><p class="mb-0 text-muted">Review this customer's details and documents, then approve the registration here.</p></div>
<form method="post" action="<?= site_url($customer_route . '/approval_action/' . (int)$id) ?>" onsubmit="return confirm('Approve this customer registration?');">
<input type="hidden" name="return_to_customer" value="1">
<?php if ($this->config->item('csrf_protection')): ?><input type="hidden" name="<?= $this->security->get_csrf_token_name() ?>" value="<?= $this->security->get_csrf_hash() ?>"><?php endif; ?>
<button class="btn btn-success" type="submit"><i class="fa fa-check"></i> Approve customer</button></form>
</div></div>
<?php endif; ?>
