<?php
error_reporting(E_ALL & ~E_DEPRECATED);
define('BASEPATH', dirname(__DIR__) . '/system/');
define('APPPATH', dirname(__DIR__) . '/application/');
define('ENVIRONMENT', 'testing');
function log_message($level, $message) {}
function is_php($version) { return version_compare(PHP_VERSION, $version, '>='); }
function load_class($name, $directory) { throw new RuntimeException(json_encode($GLOBALS['db']->error())); }
function show_error($message) { throw new RuntimeException((string) $message); }
function &get_instance() { return $GLOBALS['test_ci']; }
function check_sales($condition, $message) { if (!$condition) throw new RuntimeException($message); }
require BASEPATH . 'database/DB.php';
require BASEPATH . 'core/Model.php';
$db = DB(array('hostname'=>'127.0.0.1','username'=>'root','password'=>'','database'=>'fundit_test',
    'dbdriver'=>'mysqli','db_debug'=>true,'char_set'=>'utf8mb4','dbcollat'=>'utf8mb4_unicode_ci','query_builder'=>true));
$test_ci = (object) array('db'=>$db);
require APPPATH . 'models/Fd_deposits_model.php';
$db->query("CREATE TEMPORARY TABLE fd_deposits (id INT AUTO_INCREMENT PRIMARY KEY, deposit_number VARCHAR(20) NOT NULL UNIQUE, status VARCHAR(20) DEFAULT 'ACTIVE')");
$model = new Fd_deposits_model();
check_sales($model->generate_deposit_number()==='FDD00001', 'Empty table starts at FDD00001');
$first=$model->insert(array('deposit_number'=>'USER-SUPPLIED'));
check_sales($model->get_by_id($first)->deposit_number==='FDD00001', 'Save generates the number, ignoring posted values');
$second=$model->insert(array('deposit_number'=>'FDD00001'));
check_sales($model->get_by_id($second)->deposit_number==='FDD00002', 'Stale form number cannot create duplicate');
$db->query("INSERT INTO fd_deposits (id,deposit_number) VALUES (500,'FDD00125'),(501,'MANUAL-999')");
check_sales($model->generate_deposit_number()==='FDD00126', 'Sequence uses deposit number, not row ID or manual references');
$third=$model->insert(array());
check_sales($model->get_by_id($third)->deposit_number==='FDD00126', 'New deposit continues existing number sequence');
$db->query("INSERT INTO fd_deposits (deposit_number) VALUES ('FDD99999')");
check_sales($model->generate_deposit_number()==='FDD100000', 'Sequence grows beyond five digits');
echo "Automatic fixed deposit numbering passed.\n";
