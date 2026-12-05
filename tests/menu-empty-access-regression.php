<?php
// Exercise real menu rendering without a database or live permissions changes.
function &get_instance(){return $GLOBALS['menu_ci'];}
function base_url(){return 'http://localhost/funditsystem/';}
$menu_ci=new stdClass();
$menu_ci->load=new class {public function database(){} public function library($name){} public function model($name){}};
$menu_ci->session=new class {public $access; public function userdata($key){return $this->access;}};
$menu_ci->db=new class {
    public $queries=array();
    public function query($sql){
        $this->queries[]=$sql;
        if(strpos($sql,'IN ()')!==false)throw new RuntimeException('Empty IN clause');
        if(stripos($sql,'COUNT(*) as tt')!==false)$rows=array((object)array('tt'=>1));
        elseif(stripos($sql,'FROM menuitems')!==false)$rows=array((object)array('id'=>7,'method'=>'test/allowed','label'=>'Allowed action'),(object)array('id'=>8,'method'=>'test/denied','label'=>'Denied action'));
        else $rows=array((object)array('id'=>43,'icon'=>'fa fa-users','label'=>'Users'));
        return new class($rows){private $rows;public function __construct($rows){$this->rows=$rows;}public function row(){return $this->rows[0];}public function result(){return $this->rows;}};
    }
};
require dirname(__DIR__).'/application/helpers/menu_helper.php';
set_error_handler(function($severity,$message,$file,$line){throw new ErrorException($message,0,$severity,$file,$line);});
foreach(array(null,false,'',array(),array(null,'invalid',array('controllerid'=>0),(object)array('controllerid'=>''))) as $access){
    $menu_ci->session->access=$access;
    if(display_menu_admin(0,1,0)!==''||count($menu_ci->db->queries)!==0)throw new RuntimeException('Empty or invalid grants must not query or render role menus');
}
$menu_ci->session->access=array((object)array('controllerid'=>'7'),array('controllerid'=>7),(object)array('controllerid'=>'7) OR 1=1'));
$html=display_menu_admin(0,1,0);
if(strpos($html,'Allowed action')===false||strpos($html,'Denied action')!==false)throw new RuntimeException('Only assigned items should render');
if(strpos(implode("\n",$menu_ci->db->queries),'IN (7)')===false)throw new RuntimeException('IDs must be validated and deduplicated');
restore_error_handler();
echo "Empty/missing/malformed access lists and assigned-only menu rendering passed.\n";
