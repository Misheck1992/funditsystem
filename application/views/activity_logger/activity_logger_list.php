<?php
$esc = function ($v) { return htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8'); };
$display = function ($v) { return $v === null ? 'Not recorded' : (is_array($v) ? json_encode($v, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) : (string) $v); };
$filters = array();
foreach (array('status','from','to') as $key) {
    $v = $this->input->get($key, true);
    $filters[$key] = is_string($v) ? $v : '';
}
$categories = array(''=>'All activities','logging'=>'Sign in','customer_portal_login'=>'Customer portal sign in',
    'fd_self_service'=>'Fixed deposits','customer_registration'=>'Customer registration','customer_approval'=>'Customer approval',
    'customer_review'=>'Customer review','group_registration'=>'Group registration','group_approval'=>'Group approval',
    'loan_registration'=>'Loan registration','loan_recomendation'=>'Loan recommendation','loan_approval'=>'Loan approval',
    'loan_disbursement'=>'Loan disbursement','loan_repayment'=>'Loan repayment','adding'=>'Create','updating'=>'Update','deletion'=>'Delete');
?>
<style>
.audit-trail .audit-filters{display:flex;gap:15px;align-items:flex-end;flex-wrap:wrap}
.audit-trail .audit-table{width:100%;table-layout:fixed}
.audit-trail .audit-table td,.audit-trail .audit-table th{white-space:normal;overflow-wrap:anywhere;vertical-align:top;padding:14px}
.audit-trail small{display:block;color:#68768a;margin-top:5px}
.audit-trail pre{white-space:pre-wrap;overflow-wrap:anywhere;font-size:12px;max-height:240px;overflow:auto}
.audit-trail details{margin-top:10px}
.audit-trail .audit-context{font-size:12px;color:#68768a}
@media(max-width:767px){.audit-trail .audit-table{min-width:750px}}
</style>
<div class="main-content audit-trail">
<div class="page-header"><h2 class="header-title">Audit trail</h2></div>
<div class="card"><div class="card-body">
<form action="<?= site_url('Activity_logger/filteractivity') ?>" method="get" class="audit-filters">
<div><label for="audit-category">Activity</label><select class="form-control" id="audit-category" name="status">
<?php foreach ($categories as $value=>$label): ?><option value="<?= $esc($value) ?>" <?= $filters['status']===$value?'selected':'' ?>><?= $esc($label) ?></option><?php endforeach; ?>
</select></div>
<div><label for="audit-from">From</label><input class="form-control" id="audit-from" type="date" name="from" value="<?= $esc($filters['from']) ?>"></div>
<div><label for="audit-to">To</label><input class="form-control" id="audit-to" type="date" name="to" value="<?= $esc($filters['to']) ?>"></div>
<button class="btn btn-primary" name="search" value="filter">Filter</button><a class="btn btn-light" href="<?= site_url('Activity_logger') ?>">Reset</a>
</form></div></div>
<div class="card"><div class="card-body"><div class="table-responsive">
<table id="data-table" class="table audit-table" data-order='[[0,"desc"]]'><thead><tr>
<th style="width:18%">Recorded at</th><th style="width:19%">Performed by</th><th style="width:16%">Activity</th><th style="width:47%">Details</th>
</tr></thead><tbody>
<?php foreach ($activity_logger_data as $row): $event = audit_event($row); ?>
<tr><td><?= $esc($event['recorded_at'] ?: 'Not recorded') ?>
<small><?= $esc($event['timezone'] ?: 'Server time · timezone not recorded') ?></small>
<small>Event #<?= (int) $row->id ?></small></td>
<td><?= $esc($event['actor']) ?><small><?= $esc($event['role']) ?></small><small>User ID: <?= (int) $row->user_id ?></small></td>
<td><?= $esc($event['category']) ?></td>
<td><?= nl2br($esc($event['description'])) ?>
<div class="audit-context"><?php if ($event['ip']): ?>IP: <?= $esc($event['ip']) ?><br><?php endif; ?><?= $esc($event['request']) ?></div>
<?php if ($event['changes'] || $event['before'] || $event['after']): ?>
<details><summary>Recorded changes</summary>
<?php if ($event['changes']): foreach ($event['changes'] as $change): ?>
<strong><?= $esc($change['field']) ?></strong><div>Before<pre><?= $esc($display($change['before'])) ?></pre></div><div>After<pre><?= $esc($display($change['after'])) ?></pre></div>
<?php endforeach; else: ?>
<div>Before<pre><?= $esc($display($event['before'])) ?></pre></div><div>After<pre><?= $esc($display($event['after'])) ?></pre></div>
<?php endif; ?></details>
<?php else: ?><small>No field changes recorded for this event.</small><?php endif; ?>
<?php if ($event['system_time'] && $event['system_time'] !== $event['recorded_at']): ?><small>Application time: <?= $esc($event['system_time']) ?></small><?php endif; ?>
</td></tr>
<?php endforeach; ?>
</tbody></table></div></div></div></div>
