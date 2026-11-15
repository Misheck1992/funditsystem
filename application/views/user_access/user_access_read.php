<?php
$esc = function ($value) { return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8'); };
$employee_name = $employee_details ? trim(($employee_details->Firstname ?? '') . ' ' . ($employee_details->Lastname ?? '')) : '';
?>
<div class="main-content">
    <div class="page-header"><h2 class="header-title">User details</h2></div>
    <div class="card"><div class="card-body">
        <div class="table-responsive"><table class="table">
            <tbody>
                <tr><th>Username</th><td><?= $esc($AccessCode) ?></td></tr>
                <tr><th>Employee</th><td><?= $esc($employee_name ?: 'Employee #' . $Employee) ?></td></tr>
                <tr><th>Employee ID</th><td><?= (int) $Employee ?></td></tr>
                <tr><th>Email</th><td><?= $esc($employee_details->EmailAddress ?? 'Not recorded') ?></td></tr>
                <tr><th>Status</th><td><?= $esc($Status) ?></td></tr>
            </tbody>
        </table></div>
        <a href="<?= site_url('user_access') ?>" class="btn btn-light">Back to users</a>
    </div></div>
</div>
