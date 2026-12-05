<?php
// Admin "Field tablets" page: list signed-in tablets and sign them out remotely. Real has_access().
require __DIR__.'/field_api_setup.inc.php';
require APPPATH.'controllers/Crm_field_devices.php';
class Redirected extends RuntimeException {}
function redirect($url) { throw new Redirected($url); }
function site_url($p='') { return '/'.$p; }
function base_url($p='') { return '/'.$p; }
$GLOBALS['flash']=array(); $GLOBALS['html']='';
// Renders the CRM view for real (header and footer skipped), as the CI loader would.
$test_ci->load=new class {
    public function library($n) {} public function database() {} public function helper($n) {}
    public function model($n) { $ci=get_instance(); if (!isset($ci->$n)) $ci->$n=new $n(); }
    public function view($v,$d=array()) {
        if (strpos($v,'admin/')===0) return;
        extract($d); ob_start(); include APPPATH.'views/'.$v.'.php'; $GLOBALS['html'].=ob_get_clean();
    }
    public function __get($n) { return get_instance()->$n; }
};
$db->query("INSERT INTO menuitems (id,method) VALUES (60,'Crm_field_devices/index'),(61,'Crm_field_devices/revoke')");
$db->query("CREATE TEMPORARY TABLE menu (id INT,label VARCHAR(50),menu_type_id INT)");
// The reviewer's admin session, with flash support, built from role 4's real access rows.
function admin_as($uid) {
    $s=(new Field_auth_model())->session_for($uid,'web');
    get_instance()->session=new class($s) {
        private $s; public function __construct($s) {$this->s=$s;}
        public function userdata($k=null) {return $k==='actor_type'?null:$this->s->userdata($k);}
        public function set_flashdata($k,$v) {$GLOBALS['flash'][$k]=$v;}
        public function flashdata($k) {return $GLOBALS['flash'][$k]??null;}
    };
}
$auth=new Field_auth_model();
$r7=$auth->sign_in('agent7','pw','dev-1','<b>Tab</b> one');
$r7b=$auth->sign_in('agent7','pw','dev-2','Tab two');
$r8=$auth->sign_in('agent8','pw','dev-3','Tab three');
$row=function($token) use($db) {return $db->where('token_hash',hash('sha256',$token))->get('crm_field_devices')->row();};
$code=function($token) use($auth) {try {$auth->authenticate($token); return 'ok';} catch(Field_auth_exception $e) {return $e->error_code;}};
$run=function($fn) {try {$fn(); return null;} catch(Redirected $r) {return $r->getMessage();}};

// No permission: refused
admin_as(9);
try { (new Crm_field_devices())->index(); throw new LogicException('index should need permission'); }
catch (RuntimeException $e) { check_sales(!($e instanceof LogicException)&&strpos($e->getMessage(),'permission')!==false,'The page needs Crm_field_devices/index'); }

// With permission: the list, escaped
$db->query("INSERT INTO access (roleid,controllerid) VALUES (4,60)");
admin_as(9);
$GLOBALS['html']='';
(new Crm_field_devices())->index();
check_sales(strpos($GLOBALS['html'],'Field Agent')!==false&&strpos($GLOBALS['html'],'Other Agent')!==false,'Lists each officer\'s tablets');
check_sales(strpos($GLOBALS['html'],'<b>Tab</b>')===false&&strpos($GLOBALS['html'],'&lt;b&gt;Tab&lt;/b&gt;')!==false,'Device names are escaped');
check_sales(strpos($GLOBALS['html'],'Crm_field_devices/revoke')===false,'No sign-out buttons without the revoke permission');

// Revoke needs its own permission and POST
$GLOBALS['http']='post'; $GLOBALS['post']=array('device_id'=>$row($r7['token'])->id);
try { (new Crm_field_devices())->revoke(); throw new LogicException('revoke should need permission'); }
catch (RuntimeException $e) { check_sales(!($e instanceof LogicException),'Revoke needs Crm_field_devices/revoke'); }
check_sales($code($r7['token'])==='ok','Nothing revoked without permission');
$db->query("INSERT INTO access (roleid,controllerid) VALUES (4,61)");
admin_as(9);
$GLOBALS['http']='get';
$run(function(){(new Crm_field_devices())->revoke();});
check_sales($code($r7['token'])==='ok','A GET revokes nothing');
$GLOBALS['html']='';
$GLOBALS['http']='get';
(new Crm_field_devices())->index();
check_sales(strpos($GLOBALS['html'],'Crm_field_devices/revoke')!==false,'Sign-out buttons shown with the revoke permission');

// Revoke one tablet
$GLOBALS['http']='post'; $GLOBALS['post']=array('device_id'=>$row($r7['token'])->id);
$url=$run(function(){(new Crm_field_devices())->revoke();});
check_sales($url!==null&&$code($r7['token'])==='revoked'&&$code($r7b['token'])==='ok'&&(int)$row($r7['token'])->revoked_by===9,'One tablet signed out');
check_sales(isset($GLOBALS['flash']['success']),'A success message is shown');

// Revoke all of one officer's tablets
$GLOBALS['post']=array('user_id'=>7);
$run(function(){(new Crm_field_devices())->revoke();});
check_sales($code($r7b['token'])==='revoked'&&$code($r8['token'])==='ok','All of one officer\'s tablets signed out, others untouched');
$GLOBALS['post']=array();
$run(function(){(new Crm_field_devices())->revoke();});
check_sales(isset($GLOBALS['flash']['error'])&&$code($r8['token'])==='ok','A revoke with nothing chosen does nothing');

// Status shown
$GLOBALS['http']='get'; $GLOBALS['html']='';
(new Crm_field_devices())->index();
check_sales(substr_count($GLOBALS['html'],'Signed out')>=2&&strpos($GLOBALS['html'],'Active')!==false,'Status shown per tablet');
echo "field devices page regression: all checks passed\n";
