<?php
// Exercise the real CI_Loader: models loaded inside a view are attached to the
// controller after the loader has copied controller properties into view scope.
ob_start();
require __DIR__ . '/sales-agent-customers-regression.php';
ob_end_clean();
define('VIEWPATH', APPPATH . 'views/');
function &is_loaded() { static $classes=array(); return $classes; }
function site_url($path) { return 'http://localhost/funditsystem/' . $path; }
function base_url($path) { return site_url($path); }
require BASEPATH . 'core/Loader.php';
$header=file_get_contents(VIEWPATH . 'admin/header.php');
if (!preg_match('/<\?php\s+\$header_ci.*?<!-- Side Nav END -->/s', $header, $match)) throw new RuntimeException('Header navigation block not found');
$file=tempnam(sys_get_temp_dir(),'sales-header-');
file_put_contents($file,$match[0]);
set_error_handler(function ($severity,$message,$file,$line) {
    if (error_reporting() & $severity) throw new ErrorException($message,0,$severity,$file,$line);
    return false;
});
try {
    foreach (array('', 'sales_customers', 'Sales_agent_customers_model') as $preloaded) {
        unset($test_ci->sales_customers,$test_ci->Sales_agent_customers_model);
        $loader=new CI_Loader();
        $test_ci->load=$loader;
        if ($preloaded!=='') $loader->model('Sales_agent_customers_model',$preloaded);
        $session->id=103; $tracking_permission=true;
        set_tracking_permission(true);
        $html=$loader->file($file,true);
        check_sales(strpos($html,'Sales Agent Customers')!==false,'Authorized senior sees tracking navigation');
        check_sales(strpos($html,'File Library')!==false,'Other roles retain File Library navigation');
        $session->id=102;
        $agent_html=$loader->file($file,true);
        check_sales(strpos($agent_html,'Sales Agent Customers')!==false,'Granted tracking permission is honored for Sales Agents');
        check_sales(strpos($agent_html,'File Library')===false,'Sales agent never sees File Library navigation');
        $session->id=103; $tracking_permission=false;
        set_tracking_permission(false);
        check_sales(strpos($loader->file($file,true),'Sales Agent Customers')===false,'Senior without permission does not see tracking navigation');
    }
    if (!preg_match('/<\?php \$customer_success_message.*?<\?php endif; \?>/s',$header,$banner)) throw new RuntimeException('Success banner not found');
    file_put_contents($file,$banner[0]);
    $session->success='Customer created successfully <script>test</script>';
    $html=$loader->file($file,true);
    check_sales(strpos($html,'alert-success')!==false && strpos($html,'Customer created successfully')!==false,'Success banner renders without JavaScript');
    check_sales(strpos($html,'<script>')===false,'Success message is escaped');
    $session->success=null;
    check_sales(trim($loader->file($file,true))==='','No success banner without flash message');
} finally {
    restore_error_handler();
    unlink($file);
}
echo "Real CodeIgniter header rendering passed with absent, aliased and default model names.\n";
