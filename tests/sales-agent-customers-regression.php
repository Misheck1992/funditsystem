<?php
// Uses connection-local temporary tables only; no application data is changed.
error_reporting(E_ALL & ~E_DEPRECATED);
define('BASEPATH', dirname(__DIR__) . '/system/');
define('APPPATH', dirname(__DIR__) . '/application/');
define('ENVIRONMENT', 'testing');
function log_message($level, $message) {}
function is_php($version) { return version_compare(PHP_VERSION, $version, '>='); }
function load_class($name, $directory) { throw new RuntimeException(json_encode($GLOBALS['db']->error()) . ' SQL: ' . $GLOBALS['db']->last_query()); }
function show_error($message) { throw new RuntimeException(is_array($message) ? implode(' ', $message) : $message); }
function &get_instance() { return $GLOBALS['test_ci']; }
function has_access($method) { return $GLOBALS['tracking_permission'] ?? false; }
function set_tracking_permission($allow) {
    $db=$GLOBALS['db'];
    $db->query('DELETE FROM access');
    if ($allow) $db->query('INSERT INTO access (roleid,controllerid) VALUES (1,2),(2,2)');
}
require BASEPATH . 'database/DB.php';
require BASEPATH . 'core/Model.php';
$db = DB(array('hostname'=>'127.0.0.1','username'=>'root','password'=>'','database'=>'fundit_test',
    'dbdriver'=>'mysqli','db_debug'=>true,'char_set'=>'utf8mb4','dbcollat'=>'utf8mb4_unicode_ci','query_builder'=>true));
$session = new class {
    public $id=101;
    public $success=null;
    public function userdata($key) { return $key==='user_id' ? $this->id : null; }
    public function flashdata($key) { return $key==='success' ? $this->success : null; }
};
$test_ci = (object)array('db'=>$db, 'session'=>$session);
require APPPATH . 'models/Sales_agent_customers_model.php';
$model = new Sales_agent_customers_model();
function check_sales($condition, $message) { if (!$condition) throw new RuntimeException($message); }
foreach (array(
    'roles'=>'id INT, RoleName VARCHAR(80)',
    'employees'=>'id INT, Firstname VARCHAR(80), Lastname VARCHAR(80), Role INT',
    'individual_customers'=>"id INT, Firstname VARCHAR(80), Middlename VARCHAR(80), Lastname VARCHAR(80), PhoneNumber VARCHAR(40), Branch VARCHAR(30), CreatedOn TIMESTAMP DEFAULT CURRENT_TIMESTAMP, added_by INT, approval_status VARCHAR(30)",
    'corporate_customers'=>"id INT, EntityName VARCHAR(80), phone_number VARCHAR(40), Branch VARCHAR(30), CreatedOn TIMESTAMP DEFAULT CURRENT_TIMESTAMP, added_by INT, approval_status VARCHAR(30), category VARCHAR(30)",
    'loan'=>"loan_id INT, loan_customer INT, customer_type VARCHAR(30), loan_status VARCHAR(30), loan_product INT, currency INT, loan_principal DECIMAL(18,2), loan_added_by INT",
    'loan_products'=>'loan_product_id INT, product_name VARCHAR(80)',
    'payement_schedules'=>'loan_id INT, principal DECIMAL(18,2), principal_paid DECIMAL(18,2), interest DECIMAL(18,2), paid_amount DECIMAL(18,2), amount DECIMAL(18,2), payment_schedule DATE',
    'menu'=>'id INT',
    'access'=>'roleid INT, controllerid INT',
    'menuitems'=>'id INT AUTO_INCREMENT PRIMARY KEY, mid INT, method VARCHAR(200), label VARCHAR(200), sortt INT, show_menu VARCHAR(10)'
) as $table=>$columns) $db->query("CREATE TEMPORARY TABLE `$table` ($columns)");
$db->query("INSERT INTO roles VALUES (1,'Sales Agent'),(2,'Manager')");
$db->query("INSERT INTO employees VALUES (101,'Agent','One',1),(102,'Agent','Two',1),(103,'Manager','One',2)");
$db->query("INSERT INTO menu VALUES(1)");
$db->query("INSERT INTO menuitems (id,method) VALUES (1,'Sales_agent_customers/index'),(2,'/sales_agent_customers/')");
$db->query("INSERT INTO individual_customers VALUES
    (1,'Own','','Customer','111','1',NOW(),101,'Approved'),
    (2,'Other','','Customer','222','2',NOW(),102,'Approved'),
    (3,'Manager','','Customer','333','1',NOW(),103,'Approved'),
    (4,'Pending','','Customer','444','1',NOW(),101,'Not Approved')");
// Corporate ID 1 deliberately overlaps individual ID 1.
$db->query("INSERT INTO corporate_customers VALUES
    (1,'Other Company','555','2',NOW(),102,'Approved','client'),
    (2,'Own Company','666','1',NOW(),101,'Approved','client'),
    (3,'Limbe Leaf','777','1',NOW(),101,'Not Approved','off_taker')");
$migration = file_get_contents(dirname(__DIR__) . '/database/sales_agent_customers.sql');
$migration = preg_replace('/^--.*$/m', '', $migration);
// information_schema does not expose connection-local temporary tables. Install
// their fixture columns directly; the rerunnable DDL has a separate regression test.
foreach (array('individual_customers','corporate_customers') as $table) {
    $db->query("ALTER TABLE $table ADD registered_as_sales_agent TINYINT NOT NULL DEFAULT 0");
}
foreach (explode(';', $migration) as $sql) {
    // MySQL cannot reference a temporary insert target twice; production menuitems is permanent.
    $sql=trim($sql);
    if (strpos($sql, 'UPDATE ')===0) $db->query($sql);
}
check_sales($model->is_sales_agent(), 'Sales role must be resolved from database');
$tracking_permission=true;
set_tracking_permission(true);
check_sales($model->can_track(), 'Tracking permission applies to Sales Agents when granted');
$report = $model->report(array('status'=>'Approved'), true);
check_sales((int)$report['stats']['total']===2, 'Approved filter excludes pending registrations');
check_sales((int)$model->report(array(),true)['stats']['corporates']===2, 'Corporate totals include off-takers');
check_sales((int)$model->report(array(),true)['stats']['pending']===2, 'Pending total includes individual and off-taker');
check_sales(count($model->report(array('type'=>'corporate','status'=>'Not Approved','q'=>'Limbe Leaf'),true)['customers'])===1, 'Limbe Leaf pending off-taker appears in tracking');
check_sales((int)$report['stats']['individuals']===1 && (int)$report['stats']['corporates']===1, 'Both customer types included');
check_sales((int)$model->report(array('status'=>'Approved','agent'=>102), true)['stats']['total']===2, 'Cannot override own scope with agent filter');
check_sales((int)$model->report(array('status'=>'Approved'), false)['stats']['total']===4, 'Manager sees all sales agent customers only');
check_sales((int)$model->report(array('status'=>'Approved','branch'=>'2','type'=>'corporate','agent'=>102), false)['stats']['total']===1, 'Combined filters');
check_sales((int)$model->report(array('from'=>date('Y-m-d'),'to'=>date('Y-m-d'),'q'=>'666'), true)['stats']['total']===1, 'Inclusive dates and corporate phone search');
check_sales((int)$model->report(array('q'=>"' OR 1=1 --"), true)['stats']['total']===0, 'Search must remain escaped');
$db->query("INSERT INTO loan_products VALUES(1,'SME')");
$db->query("INSERT INTO loan VALUES
    (1,1,'individual','ACTIVE',1,1,100,103),
    (2,1,'institution','ACTIVE',1,1,999,101),
    (3,2,'corporate','CLOSED',1,1,200,103),
    (4,2,'individual','CLOSED',1,1,999,101),
    (5,1,'group','ACTIVE',1,1,999,101)");
$db->query("INSERT INTO payement_schedules VALUES(1,100,20,10,25,110,CURDATE()),(2,999,0,20,0,1019,CURDATE())");
$dashboard=$model->dashboard();
check_sales(count($dashboard['statuses'])===2, 'Only owned customer loan statuses');
check_sales(array_sum(array_column($dashboard['portfolio'],'principal'))==300, 'Use customer creator, not loan officer or overlapping IDs');
check_sales((float)$dashboard['outstanding'][0]->amount===85.0, 'Outstanding includes only own principal and accrued interest');
$session->id=103;
check_sales(!$model->is_sales_agent(), 'Manager role is not sales');
check_sales($model->can_track(), 'Senior officer with tracking permission can track');
$tracking_permission=false;
set_tracking_permission(false);
check_sales(!$model->can_track(), 'Senior officer without permission cannot track');
$tracking_permission=true;
set_tracking_permission(true);
$db->query("UPDATE employees SET Role=2 WHERE id=101");
check_sales((int)$model->report(array('status'=>'Approved'), false)['stats']['total']===4, 'Historical registration survives role change');
// Execute actual customer model insertion/edit paths, without corporate schema setup.
require APPPATH . 'models/Individual_customers_model.php';
require APPPATH . 'models/Corporate_customers_model.php';
$test_ci->load = new class {
    public function model($name, $alias = null) {
        $instance = new Sales_agent_customers_model();
        get_instance()->{$alias ?: $name} = $instance;
    }
};
$session->id=102;
foreach (array('Individual_customers_model'=>'individual_customers', 'Corporate_customers_model'=>'corporate_customers') as $class=>$table) {
    $customer_model=(new ReflectionClass($class))->newInstanceWithoutConstructor();
    $customer_model->insert(array('id'=>20, 'added_by'=>102, 'approval_status'=>'Approved'));
    $registered=$db->query("SELECT * FROM $table WHERE id=20")->row();
    check_sales((int)$registered->registered_as_sales_agent===1, 'New sales registration role snapshot');
    $session->id=103;
    $customer_model->update(20,array('added_by'=>103,'registered_as_sales_agent'=>0,'CreatedOn'=>'2000-01-01','approval_status'=>'Rejected'));
    $edited=$db->query("SELECT * FROM $table WHERE id=20")->row();
    check_sales((int)$edited->added_by===102 && (int)$edited->registered_as_sales_agent===1 && $edited->CreatedOn===$registered->CreatedOn, 'Edits must preserve original creator, date and role snapshot');
    $customer_model->insert(array('id'=>21,'added_by'=>103,'registered_as_sales_agent'=>1));
    check_sales((int)$db->query("SELECT registered_as_sales_agent FROM $table WHERE id=21")->row()->registered_as_sales_agent===0, 'Non-sales registration cannot forge sales attribution');
    $session->id=102;
}
// Exercise the existing customer lists and loan filters, including exports.
require APPPATH . 'models/Loan_model.php';
$db->query("ALTER TABLE individual_customers ADD Gender VARCHAR(20), ADD DateOfBirth DATE,
    ADD EmailAddress VARCHAR(80), ADD marital VARCHAR(30), ADD Country VARCHAR(10)");
$db->query("CREATE TEMPORARY TABLE geo_countries (code VARCHAR(10), name VARCHAR(80))");
$individual_model = new Individual_customers_model();
$corp_model = (new ReflectionClass('Corporate_customers_model'))->newInstanceWithoutConstructor();
$loan_model = new Loan_model();
$session->id=102;
$listed=$individual_model->get_filter(50, '', '', '', '', '', '', '', 0);
check_sales(count($listed)===2 && array_unique(array_column($listed,'added_by'))==array(102), 'Existing individual list is own-only');
check_sales($individual_model->get_filter_rows('', '', 101, '', '', '', '')===0, 'Individual count cannot be expanded by agent filter');
check_sales(count($individual_model->get_filter_export('', '', '', '', '', '', ''))===2, 'Existing individual exports are own-only');
$corporates=$corp_model->get_all();
check_sales(count($corporates)===2 && array_unique(array_column($corporates,'added_by'))==array(102), 'Existing corporate list is own-only');
$loans=$loan_model->get_all('');
check_sales(array_column($loans,'loan_id')==array(4,2), 'Loan tracking uses customer ownership across both types');
check_sales(count($loan_model->get_filter('All','All','ACTIVE','',''))===1, 'Filtered loan tracking remains own-only');
check_sales(count($loan_model->get_filter(103,'All','CLOSED','',''))===0, 'Loan officer filter cannot reveal another agent customer');
$session->id=103;
check_sales(count($loan_model->get_all(''))===5, 'Senior loan lists retain existing scope');
// Exports include all matching registrations, including pending registrations and >50 rows.
for ($i=100; $i<155; $i++) $db->insert('individual_customers',array('id'=>$i,'Firstname'=>'Export','Lastname'=>(string)$i,'added_by'=>102,'registered_as_sales_agent'=>1,'approval_status'=>'Approved'));
$all=$model->report(array(),false,1,true);
check_sales(count($all['customers'])===(int)$all['stats']['total'] && count($all['customers'])>50, 'Export contains every matching row');
check_sales(count($model->report(array(),false,1)['customers'])===50, 'Screen pagination remains 50');
$filtered_export=$model->report(array('agent'=>102,'type'=>'corporate'),false,1,true);
check_sales(count($filtered_export['customers'])===2, 'Export includes all corporate categories for the selected agent');
$session->id=102;
$before=(int)$model->report(array(),true)['stats']['total'];
$individual_model->insert(array('id'=>1000,'Firstname'=>'New Pending','Lastname'=>'Individual','added_by'=>102,'approval_status'=>'Not Approved'));
$corp_model->insert(array('id'=>1000,'EntityName'=>'New Pending Company','category'=>'client','added_by'=>102,'approval_status'=>'Not Approved'));
check_sales(in_array(1000,array_column($individual_model->get_filter(50,'','','','','','','',0),'id')),'New pending individual appears on customer list');
check_sales(in_array(1000,array_column($corp_model->get_all(),'id')),'New pending corporate appears on customer list');
check_sales((int)$model->report(array(),true)['stats']['total']===$before+2,'Dashboard counts include new pending customers');
// Test the actual controller gate for report and exports.
class CI_Controller {
    public function __construct() {}
    public function __get($key) { return get_instance()->$key; }
}
require APPPATH . 'controllers/Sales_agent_customers.php';
$session->id=102;
$tracking_permission=false;
set_tracking_permission(false);
$denied=false;
try { new Sales_agent_customers(); } catch (RuntimeException $e) { $denied=strpos($e->getMessage(),'access')!==false; }
check_sales($denied, 'Controller rejects users without tracking permission');
$tracking_permission=true;
set_tracking_permission(true);
new Sales_agent_customers();
$session->id=103;
new Sales_agent_customers();
echo "Sales agent reports, filters, SQL migration, ownership and dashboard regression checks passed.\n";
