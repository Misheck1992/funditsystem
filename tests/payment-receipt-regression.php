<?php
define('BASEPATH', dirname(__DIR__) . '/system/');
class CI_Model { public $db; public $session; public function __construct() {} }
require dirname(__DIR__) . '/application/models/Payement_schedules_model.php';
require dirname(__DIR__) . '/application/helpers/loan_settlement_helper.php';
function verify_receipt($condition, $message) { if (!$condition) throw new RuntimeException($message); }
class PaymentDbStub {
    public $receipts = array();
    public $schedule;
    public function __construct() {
        $this->schedule = (object) array('amount'=>180000,'paid_amount'=>0,'is_bullet_payment'=>1);
    }
    public function select($value) { return $this; }
    public function from($value) { return $this; }
    public function where($key, $value) { return $this; }
    public function get() { return $this; }
    public function row() { return $this->schedule; }
    public function update($table, $data) {
        if ($table === 'payement_schedules') foreach ($data as $key=>$value) $this->schedule->$key = $value;
        return true;
    }
    public function insert($table, $data) {
        if ($table === 'transactions') $this->receipts[] = (object) $data;
        return true;
    }
}
class PaymentSessionStub { public function userdata($key) { return 1; } }
foreach (array(false, true) as $record_receipt) {
    $model = new Payement_schedules_model();
    $model->db = new PaymentDbStub();
    $model->session = new PaymentSessionStub();
    verify_receipt($model->new_pay(231,1,150000,'2026-07-30',150000,$record_receipt), 'Bullet settlement failed');
    verify_receipt(count($model->db->receipts) === ($record_receipt ? 1 : 0), 'Model must not duplicate controller receipt');
    verify_receipt((float) $model->db->schedule->paid_amount === 150000.0, 'Store settlement cash, not contract amount');
}
$loan = (object) array('loan_status'=>'CLOSED','loan_principal'=>150000,'loan_amount_total'=>180000);
$payment = (object) array('status'=>'PAID','amount'=>180000,'paid_amount'=>150000,'paid_date'=>'2026-07-30','payment_schedule'=>'2026-09-03');
$transactions = array(
    (object) array('ref'=>'BLT.legacy','transaction_type'=>3,'amount'=>180000,'date_stamp'=>'2026-07-30'),
    (object) array('ref'=>'TR-real','transaction_type'=>3,'amount'=>150000,'date_stamp'=>'2026-07-30'),
);
$cash = array((object) array('ref'=>'TR-real','amount'=>150000,'date_stamp'=>'2026-07-30','is_reversed'=>0));
$summary = loan_settlement_summary($loan,array($payment),$transactions,$cash);
verify_receipt($summary['total_collected'] === 150000.0, 'Legacy BLT contract allocation must not inflate actual cash to 330000');
verify_receipt($summary['interest_collected'] === 0.0 && $summary['contract_reduction'] === 30000.0, 'Principal-only settlement analysis');
verify_receipt($summary['is_early'] && $summary['outstanding'] === 0.0, 'Settlement classification');
$cash[] = (object) array('ref'=>'TR-other','amount'=>150000,'date_stamp'=>'2026-07-30','is_reversed'=>0);
verify_receipt(loan_settlement_summary($loan,array($payment),$transactions,$cash)['total_collected'] === 300000.0, 'Two genuine cash transfers must never be collapsed');
$cash[1]->is_reversed = 1;
verify_receipt(loan_settlement_summary($loan,array($payment),$transactions,$cash)['total_collected'] === 150000.0, 'Reversed cash transfer excluded');
echo "Passed: single receipt writer, legacy BLT duplicates, cash settlement, separate and reversed transfers.\n";
