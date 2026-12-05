<?php
$esc = function ($v) { return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); };
$counts = array(); foreach ($statuses as $row) $counts[$row->status] = (int)$row->count;
$money = function ($id, $amount) use ($currencies, $esc) { return $esc($currencies[$id] ?? ('Currency ' . $id)) . ' ' . number_format((float)$amount, 2); };
$totals = array();
foreach ($portfolio as $p) {
    if (!isset($totals[$p->currency])) $totals[$p->currency] = array('INITIATED'=>0,'ACTIVE'=>0,'CLOSED'=>0,'DISBURSED'=>0);
    if (isset($totals[$p->currency][$p->status])) $totals[$p->currency][$p->status] += $p->principal;
    if (in_array($p->status, array('ACTIVE','CLOSED','WRITTEN_OFF','DEFAULTED'))) $totals[$p->currency]['DISBURSED'] += $p->principal;
}
?>
<link rel="stylesheet" href="<?= base_url('admin_assets/css/sales-workspace.css?v=3') ?>">
<div class="main-content sales-workspace">
    <div class="sales-hero"><h2>Hi, <?= $esc($this->session->userdata('Firstname')) ?></h2><span class="sales-live">● Live</span></div>
    <div class="sales-toolbar">
    <a class="btn btn-success" href="<?= site_url('individual_customers/create') ?>">+ Individual</a>
    <a class="btn btn-outline-primary" href="<?= site_url('corporate_customers/create') ?>">+ Corporate</a>
    <a class="btn btn-light" href="<?= site_url('Individual_customers') ?>">Individuals</a>
    <a class="btn btn-light" href="<?= site_url('corporate_customers/index') ?>">Corporates</a>
    <a class="btn btn-light" href="<?= site_url('loan/track') ?>">Loans</a>
    </div>
    <div id="sales-dashboard">
    <p class="sales-freshness">Updated <?= date('H:i') ?></p>
    <div class="row sales-metrics">
        <?php foreach (array('total'=>'Customers','pending'=>'Awaiting approval','approved'=>'Approved','rejected'=>'Rejected','disbursed'=>'Disbursed loans') as $key=>$label): ?>
        <div class="col-6 col-lg"><div class="card card-body"><span><?= $label ?></span><h3><?= number_format($key==='disbursed' ? ($disbursed_count ?? 0) : $customer_stats[$key]) ?></h3><?php if ($key==='total'): ?><small><?= (int)$customer_stats['individuals'] ?> individual · <?= (int)$customer_stats['corporates'] ?> corporate</small><?php endif; ?></div></div><?php endforeach; ?>
    </div>
    <?php if ($portfolio): ?>
    <h4>Loans</h4><div class="row sales-metrics">
    <?php foreach (array('INITIATED'=>'Recommendation','RECOMMENDED'=>'Approval','APPROVED'=>'Client signing','CLIENT_SIGNED'=>'Disbursement','ACTIVE'=>'Active','CLOSED'=>'Closed','WRITTEN_OFF'=>'Written off','REJECTED'=>'Rejected') as $status=>$label): if (empty($counts[$status])) continue; ?>
        <div class="col-md-3"><div class="card card-body"><small><?= $label ?></small><h3><?= $counts[$status] ?? 0 ?></h3></div></div>
    <?php endforeach; ?></div>
    <div class="card card-body"><h4>Quick Stats</h4><div class="table-responsive"><table class="table"><thead><tr><th>Currency</th><th>Initiated principal</th><th>Total disbursed principal</th><th>Active principal</th><th>Closed principal</th><th>Outstanding (principal + accrued interest)</th></tr></thead><tbody>
    <?php foreach ($totals as $currency=>$amounts): $balance=0; foreach ($outstanding as $o) if ($o->currency==$currency) $balance=$o->amount; ?>
        <tr><td><?= $esc($currencies[$currency] ?? $currency) ?></td><?php foreach (array('INITIATED','DISBURSED','ACTIVE','CLOSED') as $key): ?><td><?= $money($currency, $amounts[$key]) ?></td><?php endforeach; ?><td><?= $money($currency,$balance) ?></td></tr>
    <?php endforeach; ?>
    <?php if (!$totals): ?><tr><td colspan="6">Your customers have no loans yet.</td></tr><?php endif; ?>
    </tbody></table></div></div>
    <div class="card card-body"><h4>Product Active Portfolio</h4><div class="table-responsive"><table class="table"><thead><tr><th>Product</th><th>Active loans</th><th>Principal</th></tr></thead><tbody>
        <?php $has_active=false; foreach ($portfolio as $p): if ($p->status!=='ACTIVE') continue; $has_active=true; ?><tr><td><?= $esc($p->product_name) ?></td><td><?= (int)$p->count ?></td><td><?= $money($p->currency,$p->principal) ?></td></tr><?php endforeach; ?>
        <?php if (!$has_active): ?><tr><td colspan="3">Your customers have no active loans.</td></tr><?php endif; ?>
    </tbody></table></div></div>
    <?php else: ?><div class="card card-body sales-empty"><i class="bi bi-bank"></i><h4>No loans yet</h4></div><?php endif; ?>
    </div>
</div>
<script>
(function () {
    let busy = false;
    setInterval(async function () {
        if (document.hidden || busy) return;
        busy = true;
        try {
            const response = await fetch(location.href, {credentials:'same-origin', cache:'no-store'});
            if (!response.ok) return;
            const doc = new DOMParser().parseFromString(await response.text(), 'text/html');
            const dashboard = doc.getElementById('sales-dashboard');
            if (dashboard) document.getElementById('sales-dashboard').replaceWith(dashboard);
        } catch (error) { /* Retry next interval. */ } finally { busy = false; }
    }, 30000);
})();
</script>
