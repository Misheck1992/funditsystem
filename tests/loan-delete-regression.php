<?php
ob_start(); require __DIR__.'/fixed-deposit-number-regression.php'; ob_end_clean();
require APPPATH.'models/Loan_deletion_model.php';
require APPPATH.'models/Loan_model.php';
require APPPATH.'models/Transactions_model.php';
$db->query("CREATE TEMPORARY TABLE loan (loan_id INT PRIMARY KEY,loan_number VARCHAR(50),loan_customer INT DEFAULT 1,customer_type VARCHAR(20) DEFAULT 'individual',loan_product INT DEFAULT 1,loan_added_by INT DEFAULT 72,loan_principal DECIMAL(18,2) DEFAULT 100,loan_status VARCHAR(30),disbursed VARCHAR(10) DEFAULT 'No',disbursed_date DATETIME NULL,disbursed_amount DECIMAL(18,2) DEFAULT 0)");
$db->query('CREATE TEMPORARY TABLE loan_products (loan_product_id INT PRIMARY KEY, product_name VARCHAR(50))');
$db->query("INSERT INTO loan_products VALUES (1,'Test product')");
$db->query('CREATE TEMPORARY TABLE employees (id INT PRIMARY KEY)');
$db->query('INSERT INTO employees VALUES (72)');
$db->query('CREATE TEMPORARY TABLE individual_customers (id INT PRIMARY KEY,Firstname VARCHAR(50),Lastname VARCHAR(50))');
$db->query("INSERT INTO individual_customers VALUES (1,'Test','Customer')");
$db->query('CREATE TEMPORARY TABLE corporate_customers (id INT PRIMARY KEY,EntityName VARCHAR(100))');
$db->query('CREATE TEMPORARY TABLE `groups` (group_id INT PRIMARY KEY,group_name VARCHAR(100))');
$db->query('CREATE TEMPORARY TABLE transactions (transaction_id INT PRIMARY KEY, loan_id INT, amount DECIMAL(18,2))');
$db->query('CREATE TEMPORARY TABLE activity_logger (id INT AUTO_INCREMENT PRIMARY KEY,user_id INT,activity TEXT,activity_cate VARCHAR(50),old_data TEXT,new_data TEXT)');
$test_ci->load=new class { public function helper($name) {} };
$test_ci->session=new class {public function userdata($key) {return 72;}};
function log_activity($data) {
    if(!empty($GLOBALS['audit_fail'])) return false;
    check_sales(is_string($data['old_data'])&&is_string($data['new_data']),'Legacy logger receives JSON snapshots');
    return get_instance()->db->insert('activity_logger',$data);
}
$delete=new Loan_deletion_model(); $loans=new Loan_model(); $transactions=new Transactions_model();
foreach(array('CREATED','INITIATED','RECOMMENDED','APPROVED_FIRST','APPROVED_SECOND','APPROVED','CLIENT_SIGNED','REJECTED','ACTIVE','CLOSED','WRITTEN_OFF','DELETED') as $i=>$status) {
    $db->insert('loan',array('loan_id'=>$i+1,'loan_number'=>'TEST'.($i+1),'loan_status'=>$status));
}
check_sales(count($delete->candidates())===8,'Only pending or rejected never-disbursed loans listed');
// Real schema assigns a disbursement timestamp even to pending applications.
$db->where_in('loan_id',array(1,2,3,4,5,6,7,8))->update('loan',array('disbursed_date'=>'2026-11-27 13:27:14'));
check_sales(count($delete->candidates())===8,'Creation-time disbursed_date does not hide undisbursed loans');
foreach(array(array('loan_id'=>30,'disbursed'=>'Yes'),array('loan_id'=>32,'disbursed_amount'=>10)) as $row) {
    $row['loan_status']='APPROVED'; $row['loan_number']='EVIDENCE'.$row['loan_id']; $db->insert('loan',$row);
    check_sales(!$delete->soft_delete($row['loan_id'],'Incorrect'),'Disbursement evidence blocks deletion');
}
check_sales(!$delete->soft_delete(9,'Incorrect')&&!$delete->soft_delete(10,'Incorrect'),'Active and closed loans cannot be deleted');
$db->insert('transactions',array('transaction_id'=>1,'loan_id'=>1,'amount'=>5));
check_sales($delete->soft_delete(1,'Wrong customer'),'Eligible loan deleted');
check_sales($db->where('loan_id',1)->get('loan')->row()->loan_status==='DELETED','Loan physically retained with deleted status');
check_sales(!$loans->get_by_id(1),'Deleted loan detail lookup hidden');
foreach($loans->get_user_loan_individual(1) as $loan) check_sales($loan->loan_status!=='DELETED','Customer profile excludes deleted loans');
check_sales(!$transactions->get_all(),'Deleted loan transaction excluded from activity');
check_sales($db->count_all('transactions')===1,'Transaction history retained');
$audit=$db->get('activity_logger')->row();
check_sales($audit->user_id==72&&json_decode($audit->new_data)->loan_status==='DELETED','Audit records actor and status');
check_sales(!$delete->soft_delete(1,'Again'),'Repeat deletion refused');
$audit_fail=true;
check_sales(!$delete->soft_delete(2,'Incorrect')&&$loans->get_by_id(2)->loan_status==='INITIATED','Audit failure rolls back deletion');
class CI_Controller { public function __construct() {} public function __get($name) {return get_instance()->$name;} }
function has_access($route) {return $GLOBALS['allow_delete_page']??false;}
require APPPATH.'controllers/Delete_loans.php';
$allow_delete_page=false;
try {new Delete_loans(); throw new LogicException('Permission should be required');} catch(RuntimeException $e) {check_sales(strpos($e->getMessage(),'permission')!==false,'Delete page permission enforced');}
function base_url($path='') {return '/'.$path;}
function get_all($table) {return array();}
$test_ci->Loan_products_model=new class {public function get_by_id($id) {return null;}};
$test_ci->Individual_customers_model=new class {public function get_by_id($id) {return (object)array('Firstname'=>'Test','Lastname'=>'Customer');}};
$loan_data=array((object)array('loan_id'=>2,'loan_number'=>'MISSING-PRODUCT','customer_type'=>'individual','loan_product'=>999,'loan_customer'=>1,'loan_date'=>'2026-01-01','loan_principal'=>100,'loan_period'=>2,'period_type'=>'Monthly','loan_interest'=>7,'loan_amount_total'=>114,'loan_status'=>'ACTIVE','loan_added_date'=>'2026-01-01'));
set_error_handler(function($severity,$message,$file,$line){throw new ErrorException($message,0,$severity,$file,$line);},E_WARNING|E_NOTICE);
$render=function()use($loan_data){ob_start();require APPPATH.'views/loan/un_paid_loans.php';return ob_get_clean();};
$bound=$render->bindTo($test_ci,null); $html=$bound(); restore_error_handler();
check_sales(strpos($html,'Product unavailable')!==false&&strpos($html,'MISSING-PRODUCT')!==false,'Unpaid list handles missing product without warnings or hiding loan');
$prefix='test_loan_menu_'.bin2hex(random_bytes(6));
try {
    // MySQL cannot reference a temporary table twice in the INSERT SELECT.
    $db->query("CREATE TABLE {$prefix}_parent (id INT PRIMARY KEY)");
    $db->query("INSERT INTO {$prefix}_parent VALUES (23)");
    $db->query("CREATE TABLE {$prefix}_items (id INT AUTO_INCREMENT PRIMARY KEY,mid INT,method VARCHAR(100),label VARCHAR(100),sortt INT,show_menu VARCHAR(10))");
    $db->query("INSERT INTO {$prefix}_items (mid,method) VALUES (23,'loan/track')");
    $menu_sql=file_get_contents(dirname(__DIR__).'/database/delete_loans_menu.sql');
    $menu_sql=preg_replace('/\bmenuitems\b/',$prefix.'_items',$menu_sql);
    $menu_sql=preg_replace('/\bmenu\b/',$prefix.'_parent',$menu_sql);
    $db->query($menu_sql); $db->query($menu_sql);
    $menu=$db->where('method','Delete_loans/index')->get($prefix.'_items')->result();
    check_sales(count($menu)===1&&(int)$menu[0]->mid===23&&$menu[0]->show_menu==='Yes','Menu SQL is repeatable and places Delete Loan in Loan Information');
} finally {
    $db->query("DROP TABLE IF EXISTS {$prefix}_items");
    $db->query("DROP TABLE IF EXISTS {$prefix}_parent");
}
echo "Undisbursed loan deletion, disbursement safeguards, hidden rows, retained history and atomic audit passed.\n";
