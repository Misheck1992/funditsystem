<?php $esc = function ($v) { return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); }; ?>
<link rel="stylesheet" href="<?= base_url('admin_assets/css/sales-workspace.css?v=3') ?>">
<div class="main-content sales-workspace">
    <div class="sales-hero"><h2>Sales Agent Customers</h2><span class="sales-live">● Live</span></div>
    <div class="sales-toolbar sales-exports">
        <a class="btn btn-outline-primary" href="<?= $esc(site_url('Sales_agent_customers') . '?' . http_build_query(array_merge($filters, array('export'=>'pdf')))) ?>">Export PDF</a>
        <a class="btn btn-outline-success" href="<?= $esc(site_url('Sales_agent_customers') . '?' . http_build_query(array_merge($filters, array('export'=>'excel')))) ?>">Export Excel</a>
    </div>
    <form method="get" class="card card-body mb-3" id="sales-filters">
        <div class="row">
            <div class="col-md-2"><label>Customer type</label><select name="type" class="form-control">
                <?php foreach (array(''=>'All types','individual'=>'Individual','corporate'=>'Corporate') as $v=>$label): ?>
                <option value="<?= $esc($v) ?>" <?= $filters['type']===$v?'selected':'' ?>><?= $label ?></option><?php endforeach; ?>
            </select></div>
            <div class="col-md-2"><label>Registered by</label><select name="agent" class="form-control" <?= $own?'disabled':'' ?>>
                <option value=""><?= $own?'You':'All sales agents' ?></option>
                <?php foreach ($agents as $agent): ?><option value="<?= (int)$agent->id ?>" <?= $filters['agent']==$agent->id?'selected':'' ?>><?= $esc($agent->name) ?></option><?php endforeach; ?>
            </select></div>
            <div class="col-md-2"><label>Branch</label><select name="branch" class="form-control"><option value="">All branches</option>
                <?php foreach ($branches as $b): ?><option value="<?= $esc($b->branch) ?>" <?= $filters['branch']===(string)$b->branch?'selected':'' ?>><?= $esc($branch_names[(string)$b->branch]) ?></option><?php endforeach; ?>
            </select></div>
            <div class="col-md-2"><label>Approval status</label><input class="form-control" value="Approved" readonly aria-label="Approval status: Approved"></div>
            <div class="col-md-2"><label>Registered from</label><input class="form-control" type="date" name="from" value="<?= $esc($filters['from']) ?>"></div>
            <div class="col-md-2"><label>Registered to</label><input class="form-control" type="date" name="to" value="<?= $esc($filters['to']) ?>"></div>
        </div>
        <div class="row mt-3"><div class="col-md-6"><label>Name or phone</label><input class="form-control" name="q" value="<?= $esc($filters['q']) ?>" maxlength="150"></div>
        <div class="col-md-6 mt-4"><button class="btn btn-primary">Apply filters</button> <a class="btn btn-light" href="<?= site_url('Sales_agent_customers') ?>">Reset</a></div></div>
    </form>
    <div id="sales-results" aria-live="polite">
        <p class="sales-freshness">Updated <?= date('H:i') ?></p>
        <div class="row sales-metrics">
            <?php foreach (array('total'=>'Approved customers','individuals'=>'Individuals','corporates'=>'Corporates','agents'=>'Agents') as $key=>$label): ?>
            <div class="col-6 col-lg-3"><div class="card card-body"><small><?= $label ?></small><h3><?= number_format($stats[$key]) ?></h3></div></div><?php endforeach; ?>
        </div>
        <details class="card"><summary>Agent performance</summary><div class="card-body"><div class="table-responsive"><table class="table"><thead><tr><th>Registered by</th><th>Individual</th><th>Corporate</th><th>Total</th></tr></thead><tbody>
            <?php foreach ($performance as $p): ?><tr><td><?= $esc($p->agent_name) ?></td><td><?= (int)$p->individuals ?></td><td><?= (int)$p->corporates ?></td><td><?= (int)$p->total ?></td></tr><?php endforeach; ?>
            <?php if (!$performance): ?><tr><td colspan="4">No registrations match these filters.</td></tr><?php endif; ?>
        </tbody></table></div></div></details>
        <div class="card card-body"><h4>Customers</h4><div class="table-responsive"><table class="table"><thead><tr><th>Name</th><th>Type</th><th>Phone</th><th>Registered by</th><th>Registration date</th><th>Branch</th><th>Status</th></tr></thead><tbody>
            <?php foreach ($customers as $c): ?><tr><td><?= $esc($c->name) ?></td><td><?= $esc(ucfirst($c->customer_type)) ?></td><td><?= $esc($c->phone ?: '—') ?></td><td><?= $esc($c->agent_name) ?></td><td><?= $esc($c->registered_at) ?></td><td><?= $esc($branch_names[(string)$c->branch] ?? $c->branch) ?></td><td><?= $esc($c->approval_status) ?></td></tr><?php endforeach; ?>
            <?php if (!$customers): ?><tr><td colspan="7">No customers match these filters.</td></tr><?php endif; ?>
        </tbody></table></div>
        <div>Page <?= $page ?> of <?= max(1, (int)ceil($stats['total']/50)) ?> · <?= (int)$stats['total'] ?> customers
        <?php foreach (array($page-1=>'Previous', $page+1=>'Next') as $target=>$label): if ($target < 1 || ($target-1)*50 >= $stats['total']) continue; ?>
            <a class="btn btn-light" href="<?= $esc(site_url('Sales_agent_customers') . '?' . http_build_query(array_merge($filters, array('page'=>$target)))) ?>"><?= $label ?></a>
        <?php endforeach; ?></div></div>
    </div>
</div>
<script>
(function () {
    let busy = false;
    setInterval(async function () {
        if (document.hidden || busy) return;
        busy = true;
        try {
            const response = await fetch(window.location.href, {credentials: 'same-origin', cache: 'no-store'});
            if (!response.ok) return;
            const doc = new DOMParser().parseFromString(await response.text(), 'text/html');
            const results = doc.getElementById('sales-results');
            const currentPerformance = document.querySelector('#sales-results details');
            const nextPerformance = results && results.querySelector('details');
            if (currentPerformance && nextPerformance) nextPerformance.open = currentPerformance.open;
            if (results) document.getElementById('sales-results').replaceWith(results);
        } catch (error) { /* Keep the last successful figures until the next refresh. */ }
        finally { busy = false; }
    }, 30000);
})();
</script>
