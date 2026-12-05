<?php $esc=function($value){return htmlspecialchars((string)$value,ENT_QUOTES,'UTF-8');};
$csrf=$this->config->item('csrf_protection')?'<input type="hidden" name="'.$esc($this->security->get_csrf_token_name()).'" value="'.$esc($this->security->get_csrf_hash()).'">':'';
$status=function($d){
    if($d->revoked_at!==null) return array('Signed out','badge-secondary');
    if(strtotime($d->expires_at)<time()) return array('Expired','badge-warning');
    return array('Active','badge-success');
};
$officers=array(); foreach($devices as $d) if($d->revoked_at===null) $officers[(int)$d->user_id]=$d->officer_name;
?>
<div class="main-content">
<div class="page-header"><h2 class="header-title">Field Tablets</h2>
<div class="header-sub-title"><nav class="breadcrumb breadcrumb-dash"><a href="<?= base_url('Admin') ?>" class="breadcrumb-item"><i class="anticon anticon-home m-r-5"></i>Home</a><span class="breadcrumb-item active">Field Tablets</span></nav></div></div>
<div class="card"><div class="card-body">
<p class="text-muted">Tablets signed in to the field app. Signing out a lost tablet stops it at its next connection, and the tablet then deletes the data stored on it.</p>
<div class="table-responsive"><table class="table table-hover">
<thead><tr><th>Officer</th><th>Tablet</th><th>Signed in</th><th>Last seen</th><th>Expires</th><th>Status</th><?php if($can_revoke): ?><th></th><?php endif; ?></tr></thead>
<tbody>
<?php if(!$devices): ?><tr><td colspan="7" class="text-muted">No tablets have signed in yet.</td></tr><?php endif; ?>
<?php foreach($devices as $d): list($label,$class)=$status($d); ?>
<tr>
<td><?= $esc($d->officer_name) ?></td>
<td><?= $esc($d->device_name ?: $d->device_id) ?></td>
<td><?= $esc($d->created_at) ?></td>
<td><?= $esc($d->last_seen_at) ?></td>
<td><?= $esc($d->expires_at) ?></td>
<td><span class="badge <?= $class ?>"><?= $esc($label) ?></span></td>
<?php if($can_revoke): ?><td><?php if($d->revoked_at===null): ?>
<form method="post" action="<?= site_url('Crm_field_devices/revoke') ?>" onsubmit="return confirm('Sign out this tablet?');"><?= $csrf ?>
<input type="hidden" name="device_id" value="<?= (int)$d->id ?>"><button type="submit" class="btn btn-sm btn-danger">Sign out</button></form>
<?php endif; ?></td><?php endif; ?>
</tr>
<?php endforeach; ?>
</tbody></table></div>
<?php if($can_revoke&&$officers): ?>
<form method="post" action="<?= site_url('Crm_field_devices/revoke') ?>" class="form-inline m-t-15" style="gap:6px" onsubmit="return confirm('Sign out every tablet of this officer?');"><?= $csrf ?>
<select class="form-control form-control-sm" name="user_id" aria-label="Officer" required><option value="">Choose an officer</option>
<?php foreach($officers as $id=>$name): ?><option value="<?= (int)$id ?>"><?= $esc($name) ?></option><?php endforeach; ?></select>
<button type="submit" class="btn btn-sm btn-outline-danger">Sign out all their tablets</button></form>
<?php endif; ?>
</div></div>
</div>
