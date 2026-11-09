<?php
define('BASEPATH', dirname(__DIR__) . '/system/');
require dirname(__DIR__) . '/application/helpers/loan_settlement_helper.php';
function expect_settlement($condition, $message) { if (!$condition) throw new RuntimeException($message); }
$loan = (object) array('loan_status'=>'CLOSED','loan_principal'=>350000,'loan_amount_total'=>399000);
$payment = (object) array('status'=>'PAID','partial_paid'=>'YES','amount'=>399000,'paid_amount'=>374500,'paid_date'=>'2026-09-12','payment_schedule'=>'2026-10-12');
$summary = loan_settlement_summary($loan, array($payment));
expect_settlement($summary['total_collected'] === 374500.0, 'Do not count contractual amount or double-count partial flags');
expect_settlement($summary['interest_collected'] === 24500.0, 'Only actual collections above principal are realized');
expect_settlement($summary['contract_reduction'] === 24500.0, 'Show contract reduction separately');
expect_settlement($summary['is_early'] && $summary['settlement_date'] === '2026-09-12', 'Detect closure before maturity');
expect_settlement($summary['outstanding'] === 0.0, 'Discharged future interest is not outstanding on a closed loan');
$payment->paid_amount = 399000;
$payment->paid_date = '2026-10-12';
$summary = loan_settlement_summary($loan, array($payment));
expect_settlement(!$summary['is_early'] && $summary['interest_collected'] === 49000.0, 'Full maturity settlement remains correct');
$payment->paid_date = '2026-11-12';
expect_settlement(!loan_settlement_summary($loan, array($payment))['is_early'], 'Late settlement must not be early');
$payment->paid_date = '0000-00-00';
expect_settlement(loan_settlement_summary($loan, array($payment))['settlement_date'] === null, 'Do not fabricate missing closure dates');
$loan->loan_status = 'ACTIVE';
$payment->status = 'NOT PAID';
$payment->paid_amount = 10000;
$summary = loan_settlement_summary($loan, array($payment));
expect_settlement($summary['total_collected'] === 10000.0 && $summary['outstanding'] === 389000.0, 'Active partial payments remain correct');
$loan->loan_status = 'CLOSED';
$payment->status = 'PAID';
$payment->paid_amount = 0;
$receipts = array(
    (object) array('transaction_type'=>1,'ref'=>'FEE','amount'=>999,'date_stamp'=>'2026-09-01'),
    (object) array('transaction_type'=>3,'amount'=>10000,'date_stamp'=>'2026-09-01'),
    (object) array('transaction_type'=>5,'amount'=>350000,'date_stamp'=>'2026-09-12'),
);
$summary = loan_settlement_summary($loan, array($payment), $receipts);
expect_settlement($summary['is_manual'] && $summary['total_collected'] === 360000.0, 'Manual close includes prior and closing receipts, excluding fees');
expect_settlement($summary['is_early'], 'Manual early closure date comes from the actual receipt');

// Optional read-only verification against the local database.
if (in_array('--database', $argv, true)) {
    $db = new mysqli('localhost', 'root', '', 'fundit_test');
    $loans = $db->query("SELECT * FROM loan WHERE loan_status='CLOSED'");
    $count = 0;
    $early = 0;
    foreach ($loans as $row) {
        $record = (object) $row;
        $id = (int) $record->loan_id;
        $payments = array();
        $transactions = array();
        $result = $db->query('SELECT * FROM payement_schedules WHERE loan_id=' . $id);
        while ($p = $result->fetch_object()) $payments[] = $p;
        $result = $db->query('SELECT * FROM transactions WHERE loan_id=' . $id . ' AND transaction_type IN (1,3,4,5)');
        while ($t = $result->fetch_object()) $transactions[] = $t;
        $summary = loan_settlement_summary($record, $payments, $transactions);
        if ($summary['is_early']) $early++;
        expect_settlement($summary['total_collected'] >= 0, 'Collections must be nonnegative');
        $count++;
    }
    echo "Read-only database check: $count closed loans, $early early closures.\n";
}
echo "Passed: early, maturity, late, missing dates, active partial and manual settlement scenarios.\n";

// Exercise the actual Loan Details card calculation that previously used amount
// instead of paid_amount and produced the negative balance in the screenshot.
$loan = (object) array('loan_status'=>'CLOSED','loan_principal'=>350000,'loan_amount_total'=>399000);
$payments = array((object) array('status'=>'PAID','partial_paid'=>'NO','amount'=>399000,'paid_amount'=>374500,'principal'=>350000,'paid_date'=>'2026-09-18','payment_schedule'=>'2026-10-24'));
$settlement_summary = loan_settlement_summary($loan, $payments);
$loan_status = 'CLOSED';
$loan_principal = 350000;
$loan_interest_amount = 49000;
$loan_amount_total = 399000;
$total_paid_interest = 24500;
$calculation_type = 'Bullet Payment';
$acrued = array();
$view = file_get_contents(dirname(__DIR__) . '/application/views/loan/view.php');
$start = strpos($view, '// Calculate totals');
$end = strpos($view, '?>', $start);
expect_settlement($start !== false && $end !== false, 'Loan Details calculation block must exist');
$calculation = substr($view, $start, $end - $start);
eval($calculation);
expect_settlement($total_paid === 374500.0 && $display_total === 374500.0 && $display_interest === 24500.0 && $remaining_balance === 0.0, 'Loan Details screenshot regression');
$payments[0]->paid_amount = 350000;
$settlement_summary = loan_settlement_summary($loan, $payments);
eval($calculation);
expect_settlement($display_interest === 0.0 && $remaining_balance === 0.0, 'Principal-only settlement must not resurrect contractual interest');
echo "Passed: Loan Details cards show actual collections and zero closed balance.\n";

$loan = (object) array('loan_status'=>'CLOSED','loan_principal'=>180000,'loan_amount_total'=>205200);
$payment = (object) array('status'=>'PAID','amount'=>205200,'paid_amount'=>0,'paid_date'=>'2025-03-07','payment_schedule'=>'2025-03-01');
$receipts = array(
    (object) array('ref'=>'FCL-example','transaction_type'=>3,'payment_number'=>1,'amount'=>209400,'date_stamp'=>'2025-03-07'),
    (object) array('ref'=>'FCL-example','transaction_type'=>5,'payment_number'=>0,'amount'=>209400,'date_stamp'=>'2025-03-07'),
);
$summary = loan_settlement_summary($loan, array($payment), $receipts);
expect_settlement($summary['total_collected'] === 209400.0 && $summary['manual_collected'] === 209400.0, 'Closing receipt and its allocation must be counted once');
expect_settlement($summary['prior_collected'] === 0.0 && $summary['interest_collected'] === 29400.0, 'Rollover charges above contract must not duplicate the payment');
// Duplicated receipt rows must not double collections or the closing analysis.
$receipts[] = clone $receipts[1];
expect_settlement(loan_settlement_summary($loan, array($payment), $receipts)['total_collected'] === 209400.0, 'Duplicate closing receipt');
// Equal amounts on the same day with distinct references remain separate payments.
$receipts[] = (object) array('ref'=>'separate-payment','transaction_type'=>3,'payment_number'=>1,'amount'=>209400,'date_stamp'=>'2025-03-07');
expect_settlement(loan_settlement_summary($loan, array($payment), $receipts)['total_collected'] === 418800.0, 'Never merge separate references by amount and date');
$allocations = array(
    (object) array('ref'=>'payment-A','transaction_type'=>3,'payment_number'=>1,'amount'=>5000,'date_stamp'=>'2025-03-01'),
    (object) array('ref'=>'payment-A','transaction_type'=>3,'payment_number'=>2,'amount'=>5000,'date_stamp'=>'2025-03-01'),
);
expect_settlement(count(loan_settlement_receipts($allocations)) === 2, 'Preserve distinct installment allocations for one payment');
$receipts = array((object) array('ref'=>'payoff-A','transaction_type'=>4,'amount'=>190000,'date_stamp'=>'2025-02-07'));
$payment->paid_amount = 205200;
expect_settlement(loan_settlement_summary($loan, array($payment), $receipts)['total_collected'] === 190000.0, 'Payoff cash must override legacy schedules marked paid at maturity value');
echo "Passed: duplicate references, rollover-inclusive closure, distinct payments and legacy payoff receipts.\n";

// Exact live receipt evidence supplied for INVODis00035-25: one repayment,
// plus a later zero-value type 1 fee. No type 5 manual-close receipt exists.
$loan = (object) array('loan_status'=>'CLOSED','loan_principal'=>180000,'loan_amount_total'=>205200);
$receipts = array(
    (object) array('transaction_id'=>141,'ref'=>'BLT.20260508.206','transaction_type'=>3,'payment_number'=>1,'amount'=>209400,'date_stamp'=>'2025-03-06 00:00:00'),
    (object) array('transaction_id'=>39,'ref'=>'CF.20251027.622','transaction_type'=>1,'payment_number'=>0,'amount'=>0,'date_stamp'=>'2025-10-27 09:08:18'),
);
foreach (array(0, 209400, 418800) as $stored_paid) {
    $payment = (object) array('status'=>'PAID','amount'=>205200,'paid_amount'=>$stored_paid,'paid_date'=>'2025-03-07','payment_schedule'=>'2025-03-01');
    $summary = loan_settlement_summary($loan, array($payment), $receipts);
    expect_settlement($summary['total_collected'] === 209400.0, 'Live loan must count its single repayment once regardless of schedule history');
    expect_settlement(!$summary['is_manual'], 'Zeroed schedule is not proof of manual closure');
    expect_settlement($summary['interest_collected'] === 29400.0 && $summary['outstanding'] === 0.0, 'Live loan charges and outstanding');
    expect_settlement($summary['settlement_date'] === '2025-03-06', 'Use the recorded repayment date, not a later zero fee or rewritten schedule date');
}
echo "Passed: live INVODis00035-25 receipt regression.\n";
