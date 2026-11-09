<?php $esc = function ($v) { return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); }; ?>
<!DOCTYPE html><html><head><meta charset="utf-8"><style>
body{font-family:DejaVu Sans,sans-serif;font-size:9px;color:#213a56} table{border-collapse:collapse;width:100%;margin-bottom:16px}th,td{border:1px solid #ccc;padding:5px;text-align:left}th{background:#edf2f8}tr{page-break-inside:avoid}h1{font-size:18px}
</style></head><body>
<h1>Sales Agent Customers</h1><p>Generated <?= date('d M Y H:i:s') ?></p>
<p><?php foreach ($filters as $key=>$value): ?><?= $esc(ucfirst($key)) ?>: <?= $esc($value === '' ? 'All' : $value) ?> &nbsp; <?php endforeach; ?></p>
<p>Total customers: <?= (int)$stats['total'] ?> | Individuals: <?= (int)$stats['individuals'] ?> | Corporates: <?= (int)$stats['corporates'] ?> | Sales agents: <?= (int)$stats['agents'] ?></p>
<h2>Performance by agent</h2><table><thead><tr><th>Registered by</th><th>Individuals</th><th>Corporates</th><th>Total</th></tr></thead><tbody>
<?php foreach ($performance as $p): ?><tr><td><?= $esc($p->agent_name) ?></td><td><?= (int)$p->individuals ?></td><td><?= (int)$p->corporates ?></td><td><?= (int)$p->total ?></td></tr><?php endforeach; ?>
</tbody></table>
<h2>Customers</h2><table><thead><tr><th>Name</th><th>Type</th><th>Phone</th><th>Registered by</th><th>Registration date</th><th>Branch</th><th>Status</th></tr></thead><tbody>
<?php foreach ($customers as $c): ?><tr><td><?= $esc($c->name) ?></td><td><?= $esc($c->customer_type) ?></td><td><?= $esc($c->phone) ?></td><td><?= $esc($c->agent_name) ?></td><td><?= $esc($c->registered_at) ?></td><td><?= $esc($branch_names[(string)$c->branch] ?? $c->branch) ?></td><td><?= $esc($c->approval_status) ?></td></tr><?php endforeach; ?>
<?php if (!$customers): ?><tr><td colspan="7">No customers match these filters.</td></tr><?php endif; ?>
</tbody></table></body></html>
