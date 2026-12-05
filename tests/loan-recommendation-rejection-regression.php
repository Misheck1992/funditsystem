<?php
// Test the controller's rejection policy without changing real loans.
define('BASEPATH', dirname(__DIR__).'/system/');
define('APPPATH', dirname(__DIR__).'/application/');
class CI_Controller {}
function has_access($route) { return in_array($route, $GLOBALS['grants'], true); }
require dirname(__DIR__).'/application/controllers/Loan.php';
$controller = (new ReflectionClass('Loan'))->newInstanceWithoutConstructor();
$policy = new ReflectionMethod('Loan', 'can_reject_pending_loan');
$policy->setAccessible(true);
$cases = array(
    array(array('Loan/recommend'), 'INITIATED', 'No', 0, true),
    array(array(), 'INITIATED', 'No', 0, false),
    array(array('loan/approved'), 'INITIATED', 'No', 0, false),
    array(array('Loan/recommend'), 'APPROVED', 'No', 0, false),
    array(array('loan/unified_approval'), 'INITIATED', 'No', 0, true),
    array(array('loan/approved'), 'CLIENT_SIGNED', 'No', 0, true),
    array(array('loan/unified_approval'), 'RECOMMENDED', 'No', 0, true),
    array(array('loan/unified_approval'), 'ACTIVE', 'Yes', 100, false),
    array(array('Loan/recommend'), 'INITIATED', 'Yes', 0, false),
    array(array('Loan/recommend'), 'INITIATED', 'No', 100, false),
    array(array('loan/unified_approval'), 'DELETED', 'No', 0, false),
    array(array('loan/unified_approval'), 'REJECTED', 'No', 0, false)
);
foreach ($cases as $case) {
    list($GLOBALS['grants'], $status, $disbursed, $amount, $expected) = $case;
    $loan = (object) array('loan_status'=>$status, 'disbursed'=>$disbursed, 'disbursed_amount'=>$amount);
    if ($policy->invoke($controller, $loan) !== $expected) throw new RuntimeException('Unexpected rejection permission for '.$status);
}
if ($policy->invoke($controller, null)) throw new RuntimeException('Missing loan accepted');
echo "Recommendation rejection permissions and disbursed/deleted loan guards passed.\n";
