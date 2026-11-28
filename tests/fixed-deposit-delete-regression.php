<?php
ob_start(); require __DIR__ . '/fixed-deposit-number-regression.php'; ob_end_clean();
require APPPATH . 'models/Fd_transactions_model.php';
$db->query('ALTER TABLE fd_deposits ADD customer_id INT DEFAULT 1, ADD current_principal DECIMAL(18,2) DEFAULT 100, ADD accrued_interest DECIMAL(18,2) DEFAULT 0');
$db->query('CREATE TEMPORARY TABLE fd_customers (id INT PRIMARY KEY, customer_number VARCHAR(20), first_name VARCHAR(50), last_name VARCHAR(50), phone_number VARCHAR(20))');
$db->query("INSERT INTO fd_customers VALUES (1,'FDC00001','Test','Customer','123')");
$db->query('CREATE TEMPORARY TABLE fd_transactions (id INT AUTO_INCREMENT PRIMARY KEY, deposit_id INT, transaction_type VARCHAR(30), amount DECIMAL(18,2), created_at DATETIME DEFAULT CURRENT_TIMESTAMP)');
$db->query('CREATE TEMPORARY TABLE activity_logger (id INT AUTO_INCREMENT PRIMARY KEY, user_id INT, activity TEXT, activity_cate VARCHAR(50), old_data TEXT, new_data TEXT)');
class CI_Controller { public function __get($key) { return get_instance()->$key; } }
class FdRedirect extends RuntimeException {}
function redirect($route) { throw new FdRedirect($route); }
function has_access($route) { return $GLOBALS['allow_fd_delete']; }
function log_activity($event) {
    if (!empty($GLOBALS['fail_fd_audit'])) return false;
    // Match the older live helper: snapshots go straight into the DB unchanged.
    check_sales(is_string($event['old_data']) && is_string($event['new_data']), 'Controller supplies JSON strings to legacy logger');
    return get_instance()->db->insert('activity_logger',$event);
}
require APPPATH . 'controllers/Fixed_deposits.php';
$test_ci->session=new class {
    public function userdata($key) { return 72; }
    public function set_flashdata($key,$value) {}
};
$test_ci->input=new class { public $verb='post'; public function method() { return $this->verb; } };
$test_ci->load=new class { public function helper($name) {} };
$test_ci->Fd_deposits_model=$model;
$controller=(new ReflectionClass('Fixed_deposits'))->newInstanceWithoutConstructor();
$allow_fd_delete=true;
$target=$model->insert(array());
$number=$model->get_by_id($target)->deposit_number;
$db->insert('fd_transactions',array('deposit_id'=>$target,'transaction_type'=>'DEPOSIT','amount'=>999));
$transactions=new Fd_transactions_model();
check_sales($transactions->count_all()===1, 'Transaction initially counted');
$before=$model->count_all();
try { $controller->deposit_delete($target); } catch (FdRedirect $e) {}
$raw=$db->where('id',$target)->get('fd_deposits')->row();
check_sales($raw->status==='DELETED' && $raw->deposit_number===$number, 'Row and number retained with deleted status');
check_sales(!$model->get_by_id($target) && !$model->get_by_number($number), 'Deleted deposit cannot be opened for operations');
check_sales($model->count_all()===$before-1 && $model->total_rows()===$before-1, 'Deleted deposit excluded from counts');
check_sales($model->total_rows($number)===0 && !$model->get_limit_data(1000,0,$number), 'Search and paginated list exclude deleted deposit');
check_sales(count($model->get_by_customer(1))===$before-1, 'Customer deposits exclude deleted deposit');
check_sales($transactions->count_all()===0 && !$transactions->get_summary_by_type() && !$transactions->get_recent(), 'Transactions excluded from live summaries');
check_sales($db->count_all_results('fd_transactions')===1, 'Transaction history physically retained');
$audit=$db->get('activity_logger')->row();
check_sales($audit->user_id==72 && strpos($audit->activity,$number)!==false && json_decode($audit->new_data)->status==='DELETED', 'Deletion audit identifies actor and deposit');
$new=$model->insert(array());
check_sales($model->get_by_id($new)->deposit_number!==$number, 'Deleted number is never reused');
$fail_fd_audit=true;
try { $controller->deposit_delete($new); } catch (FdRedirect $e) {}
check_sales($model->get_by_id($new)->status==='ACTIVE', 'Audit failure rolls back deletion');
$allow_fd_delete=false;
try { $controller->deposit_delete($new); throw new LogicException('Expected permission failure'); } catch (RuntimeException $e) { check_sales(strpos($e->getMessage(),'access')!==false,'Permission required'); }
$allow_fd_delete=true; $test_ci->input->verb='get';
try { $controller->deposit_delete($new); throw new LogicException('Expected method failure'); } catch (RuntimeException $e) { check_sales(strpos($e->getMessage(),'Delete button')!==false,'Deletion requires POST'); }
echo "Fixed deposit soft deletion, summaries, retained numbers, audit rollback and access checks passed.\n";
