<?php
ob_start(); require __DIR__ . '/sales-agent-customers-regression.php'; ob_end_clean();
require APPPATH . 'helpers/audit_display_helper.php';
require APPPATH . 'helpers/logger_helper.php';
require APPPATH . 'models/Activity_logger_model.php';
$test_ci->db->query('CREATE TEMPORARY TABLE activity_logger (id INT AUTO_INCREMENT PRIMARY KEY, user_id VARCHAR(200), activity TEXT, activity_cate VARCHAR(50), old_data TEXT, new_data TEXT, system_time DATETIME, server_time DATETIME DEFAULT CURRENT_TIMESTAMP)');
$test_ci->load = new class {
    public function database() {}
    public function model($name) {}
    public function helper($name) {}
};
$test_ci->input = new class {
    public function ip_address() { return '127.0.0.1'; }
    public function get($key, $clean=false) { return null; }
};
$test_ci->uri = new class { public function uri_string() { return 'access/addmenu'; } };
$_SERVER['REQUEST_METHOD']='POST';
check_sales(log_activity(array('user_id'=>103, 'activity'=>'Updated role access', 'activity_cate'=>'updating',
    'old_data'=>array('permissions'=>array('Admin'), 'password'=>'old-secret'),
    'new_data'=>array('permissions'=>array('Admin','Sales_agent_customers'), 'password'=>'new-secret'))), 'Structured audit event saved');
$model = new Activity_logger_model();
$rows = $model->get_all();
$event = audit_event($rows[0]);
check_sales($event['actor'] !== '' && $event['role'] === 'Manager', 'Actor name and role recorded');
$test_ci->db->where('id',103)->update('employees', array('Firstname'=>'Renamed later'));
$renamed = $model->get_all();
check_sales(audit_event($renamed[0])['actor']===$event['actor'], 'Recorded actor survives later employee rename');
check_sales($event['request'] === 'POST /access/addmenu' && $event['ip'] === '127.0.0.1', 'Request context separated');
check_sales(count($event['changes']) === 1 && $event['changes'][0]['field']==='Permissions', 'Only actual readable changes shown');
check_sales(strpos($rows[0]->new_data,'new-secret') === false, 'Sensitive data redacted before persistence');
$legacy = (object) array('id'=>9,'user_id'=>103,'actor_name'=>'Historical user','activity'=>'logged in the system [IP: 1.2.3.4; Request: POST /Auth/authenticate]', 'activity_cate'=>'','old_data'=>'{}','new_data'=>'{}','server_time'=>'2026-11-05 10:00:00');
$old = audit_event($legacy);
check_sales($old['category']==='Sign in' && $old['ip']==='1.2.3.4' && $old['description']==='logged in the system', 'Legacy login decoded without invented changes');
$legacy_data = (array) $legacy;
unset($legacy_data['actor_name']);
$test_ci->db->insert('activity_logger', $legacy_data);
check_sales(count($model->get_all_filter('logging','',''))===1, 'Legacy uncategorized logins match login filter');
function site_url($path) { return '/'.$path; }
$activity_logger_data=$rows;
$render = function () use ($activity_logger_data) { ob_start(); require APPPATH . 'views/activity_logger/activity_logger_list.php'; return ob_get_clean(); };
$bound = $render->bindTo($test_ci, null);
$html=$bound();
check_sales(strpos($html,'Recorded changes')!==false && strpos($html,'new-secret')===false, 'Audit view renders structured changes safely');
echo "Audit capture, redaction, legacy login filters and readable rendering passed.\n";
