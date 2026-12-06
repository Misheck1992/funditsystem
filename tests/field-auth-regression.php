<?php
// Tablet sign-in for the Field API: tokens, sliding expiry, revoke, and access re-checked on every request.
// Real Sales_agent_customers_model and real has_access(); TEMPORARY tables in fundit_test only.
ob_start(); require __DIR__.'/fixed-deposit-number-regression.php'; ob_end_clean();
require_once BASEPATH.'core/Model.php';
require APPPATH.'libraries/Crm_rule_exception.php';
require APPPATH.'helpers/common_queries_helper.php';
require APPPATH.'models/Sales_agent_customers_model.php';
require APPPATH.'models/Access_model.php';
require APPPATH.'models/Crm_lead_model.php';
require APPPATH.'models/Crm_workflow_model.php';
require APPPATH.'models/Crm_duplicates_model.php';
require APPPATH.'libraries/Field_session.php';
require APPPATH.'libraries/Field_auth_exception.php';
require APPPATH.'models/Field_auth_model.php';

foreach (array('database/crm_gateway.sql','database/crm_field_api.sql') as $f) {
    $sql=preg_replace('/CREATE TABLE IF NOT EXISTS/','CREATE TEMPORARY TABLE',file_get_contents(dirname(__DIR__).'/'.$f));
    foreach(preg_split('/;\s*\n/',$sql) as $chunk) {
        $code=trim(preg_replace('/^\s*--.*$/m','',$chunk));
        if(strpos($code,'CREATE TEMPORARY TABLE')===0) $db->query($code);
    }
}
$db->query("CREATE TEMPORARY TABLE user_access (id INT AUTO_INCREMENT PRIMARY KEY,AccessCode VARCHAR(20),Password VARCHAR(255),Employee INT,Status VARCHAR(20),is_logged_in VARCHAR(200))");
$db->query("CREATE TEMPORARY TABLE employees (id INT PRIMARY KEY,Firstname VARCHAR(50),Lastname VARCHAR(50),Role INT,Branch INT,profile_photo VARCHAR(200))");
$db->query("CREATE TEMPORARY TABLE roles (id INT PRIMARY KEY,RoleName VARCHAR(50))");
$db->query("CREATE TEMPORARY TABLE access (id INT AUTO_INCREMENT PRIMARY KEY,roleid INT,controllerid INT)");
$db->query("CREATE TEMPORARY TABLE menuitems (id INT AUTO_INCREMENT PRIMARY KEY,mid INT,label VARCHAR(200),method VARCHAR(200),sortt INT,show_menu VARCHAR(3))");
$db->query("CREATE TEMPORARY TABLE activity_logger (id INT AUTO_INCREMENT PRIMARY KEY,user_id INT,activity TEXT,activity_cate VARCHAR(50),old_data TEXT,new_data TEXT)");
$db->query("INSERT INTO roles VALUES (3,'Sales Agent'),(4,'Loan Officer'),(5,'Teller')");
$db->query("INSERT INTO employees VALUES (7,'Field','Agent',3,1,''),(8,'Desk','Officer',4,1,'')");
$db->query("INSERT INTO user_access (AccessCode,Password,Employee,Status,is_logged_in) VALUES ('agent7',SHA1('pw'),7,'AUTHORIZED','4321'),('desk8',SHA1('pw'),8,'AUTHORIZED',NULL)");
$db->query("INSERT INTO menuitems (id,method) VALUES (50,'Crm_leads/edit')");
$db->query("INSERT INTO access (roleid,controllerid) VALUES (3,50),(4,50)");

function log_activity($data) { return get_instance()->db->insert('activity_logger',$data); }
$admin_session=new class {public $uid=9; public function userdata($k) {return $k==='user_id'?$this->uid:null;}};
$test_ci->session=$admin_session;
$test_ci->load=new class {
    public function library($n) {} public function database() {} public function helper($n) {}
    public function model($n) {
        $ci=get_instance();
        if (!isset($ci->$n)) $ci->$n=new $n();
    }
};
$test_ci->config=new class {
    private $c=array();
    public function load($f) {include APPPATH.'config/'.$f.'.php'; $this->c=array_merge($this->c,$config);}
    public function item($k) {return $this->c[$k]??null;}
};
$auth=new Field_auth_model();

function code_of(callable $fn) {
    try { $fn(); return 'none'; } catch (Field_auth_exception $e) { return $e->error_code; }
}
function row_for($token) { return get_instance()->db->where('token_hash',hash('sha256',$token))->get('crm_field_devices')->row(); }

// Sign in
$r=$auth->sign_in('agent7','pw','dev-A','Tab A');
check_sales(is_string($r['token'])&&preg_match('/^[0-9a-f]{64}$/',$r['token']),'Sign in returns a 64-char hex token');
$row=row_for($r['token']);
check_sales($row&&$row->token_hash===hash('sha256',$r['token'])&&(int)$row->user_id===7,'Only the token hash is stored');
check_sales(abs(strtotime($row->expires_at)-(time()+7*86400))<120,'Token expires in 7 days');
check_sales($r['officer']['id']===7&&$r['officer']['name']==='Field Agent'&&$r['officer']['branch_id']===1,'Sign in returns the officer');
check_sales($db->where('Employee',7)->get('user_access')->row()->is_logged_in==='4321','Sign-in leaves web login alone');
check_sales($test_ci->session===$admin_session,'Sign in restores the session it found');

// Refusals
check_sales(code_of(function() use($auth){$auth->sign_in('agent7','bad','dev-A','Tab A');})==='invalid_credentials','Wrong password refused');
check_sales(code_of(function() use($auth){$auth->sign_in('nobody','pw','dev-A','Tab A');})==='invalid_credentials','Unknown user refused');
// Any role with access to CRM leads may use the app, not only Sales Agents (an admin too).
$rd=$auth->sign_in('desk8','pw','dev-B','Tab B');
check_sales(!empty($rd['token']),'A non Sales Agent role with Crm_leads/edit signs in');
$db->query("DELETE FROM crm_field_devices WHERE user_id=8");
$db->query("DELETE FROM access WHERE roleid=4");
check_sales(code_of(function() use($auth){$auth->sign_in('desk8','pw','dev-B','Tab B');})==='not_allowed','A role without Crm_leads/edit refused');
$db->query("INSERT INTO access (roleid,controllerid) VALUES (4,50)");
$db->query("UPDATE user_access SET Status='SUSPENDED' WHERE Employee=7");
check_sales(code_of(function() use($auth){$auth->sign_in('agent7','pw','dev-A','Tab A');})==='invalid_credentials','Suspended account refused');
$db->query("UPDATE user_access SET Status='AUTHORIZED' WHERE Employee=7");
$db->query("DELETE FROM access WHERE roleid=3");
check_sales(code_of(function() use($auth){$auth->sign_in('agent7','pw','dev-A','Tab A');})==='not_allowed','No Crm_leads/edit refused');
$db->query("INSERT INTO access (roleid,controllerid) VALUES (3,50)");

// Same device signs in again: one row, old token dead
$r2=$auth->sign_in('agent7','pw','dev-A','Tab A');
check_sales($db->where('user_id',7)->where('device_id','dev-A')->count_all_results('crm_field_devices')===1,'Same device keeps one row');
check_sales(code_of(function() use($auth,$r){$auth->authenticate($r['token']);})==='invalid_credentials','Old token no longer works');

// Authenticate
$db->query("UPDATE crm_field_devices SET expires_at='".date("Y-m-d H:i:s",time()+3600)."'");
$a=$auth->authenticate($r2['token']);
check_sales(abs(strtotime(row_for($r2['token'])->expires_at)-(time()+7*86400))<120,'Authenticate slides expiry');
check_sales($a['session'] instanceof Field_session&&$a['session']->userdata('user_id')===7&&$a['session']->userdata('actor_type')==='officer'&&$a['session']->userdata('device_id')==='dev-A','Authenticate returns the officer session');
check_sales(is_array($a['session']->userdata('access'))&&count($a['session']->userdata('access'))===1,'Session carries the role access');
check_sales($test_ci->session===$admin_session,'Authenticate restores the session it found');
check_sales(code_of(function() use($auth){$auth->authenticate('');})==='invalid_credentials','Empty token refused');
check_sales(code_of(function() use($auth){$auth->authenticate(str_repeat('a',64));})==='invalid_credentials','Unknown token refused');

// Access re-checked on every request
$db->query("UPDATE user_access SET Status='SUSPENDED' WHERE Employee=7");
check_sales(code_of(function() use($auth,$r2){$auth->authenticate($r2['token']);})==='not_allowed','Suspended officer cut off');
$db->query("UPDATE user_access SET Status='AUTHORIZED' WHERE Employee=7");
$db->query("DELETE FROM access WHERE roleid=3");
check_sales(code_of(function() use($auth,$r2){$auth->authenticate($r2['token']);})==='not_allowed','Removed access cuts off the tablet');
$db->query("INSERT INTO access (roleid,controllerid) VALUES (3,50)");
$db->query("UPDATE employees SET Role=5 WHERE id=7");
check_sales(code_of(function() use($auth,$r2){$auth->authenticate($r2['token']);})==='not_allowed','Moving to a role without CRM access cuts off the tablet');
$db->query("UPDATE employees SET Role=3 WHERE id=7");
check_sales($test_ci->session===$admin_session,'A refused request restores the session');

// Expired and revoked
$db->query("UPDATE crm_field_devices SET expires_at='".date("Y-m-d H:i:s",time()-60)."'");
check_sales(code_of(function() use($auth,$r2){$auth->authenticate($r2['token']);})==='expired','Expired token refused');
$r3=$auth->sign_in('agent7','pw','dev-A','Tab A');
$auth->revoke((int)row_for($r3['token'])->id,9);
check_sales(code_of(function() use($auth,$r3){$auth->authenticate($r3['token']);})==='revoked','Revoked token refused');
check_sales((int)row_for($r3['token'])->revoked_by===9,'Revoke records who');
$r4=$auth->sign_in('agent7','pw','dev-A','Tab A');
check_sales(code_of(function() use($auth,$r4){$auth->authenticate($r4['token']);})==='none','Signing in again after a revoke works');
$r5=$auth->sign_in('agent7','pw','dev-C','Tab C');
$auth->revoke_all(7,9);
check_sales(code_of(function() use($auth,$r4){$auth->authenticate($r4['token']);})==='revoked'&&code_of(function() use($auth,$r5){$auth->authenticate($r5['token']);})==='revoked','Revoke all signs out every tablet');
$r6=$auth->sign_in('agent7','pw','dev-D','Tab D');
$auth->sign_out($r6['token']);
check_sales(code_of(function() use($auth,$r6){$auth->authenticate($r6['token']);})==='revoked','Sign out revokes this tablet');
$list=$auth->devices(array());
check_sales(count($list)===3&&$list[0]->officer_name==='Field Agent','Devices list carries the officer name');

// Events written under the officer session carry actor_type officer
$m=new Crm_lead_model(); $test_ci->Crm_lead_model=$m;
$test_ci->Sales_agent_customers_model=new Sales_agent_customers_model();
$id=$m->create_lead(array('customer_type'=>'individual','source'=>'staff','branch_id'=>1),array('Firstname'=>'Ann'),7);
check_sales($db->where('lead_id',$id)->get('crm_lead_events')->row()->actor_type==='staff','Admin session keeps the derived actor type');
$test_ci->session=$auth->session_for(7,'dev-A');
$m->save_details($id,array('Lastname'=>'B'),7);
check_sales($db->where('lead_id',$id)->where('action','saved')->get('crm_lead_events')->row()->actor_type==='officer','Officer session writes actor type officer');
echo "field auth regression: all checks passed\n";
