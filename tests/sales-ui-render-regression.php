<?php
ob_start(); require __DIR__ . '/sales-agent-customers-regression.php'; ob_end_clean();
function base_url($path='') { return 'file:///' . str_replace('\\','/',dirname(__DIR__)) . '/' . $path; }
function site_url($path) { return 'http://localhost/funditsystem/' . $path; }
class SalesPreviewRenderer {
    public $session;
    public function __construct() { $this->session=new class { public function userdata($key) { return 'James'; } }; }
    public function render($view,$data) {
        extract($data); ob_start(); include APPPATH . 'views/' . $view . '.php'; return ob_get_clean();
    }
}
$renderer=new SalesPreviewRenderer();
$session->id=102;
$dashboard=$model->dashboard();
$dashboard['customer_stats']=$model->report(array(),true)['stats'];
$dashboard['currencies']=array(1=>'ZMW');
$dashboard_html=$renderer->render('admin/sales_agent_dashboard',$dashboard);
check_sales(strpos($dashboard_html,'Awaiting approval')!==false && strpos($dashboard_html,'sales-workspace')!==false,'Dashboard renders customer approval metrics');
$data=$model->report(array(),false);
$data+=array('filters'=>array_fill_keys(array('type','agent','branch','from','to','q','status'),''),'own'=>false,'page'=>1,
    'agents'=>array((object)array('id'=>102,'name'=>'Agent Two')),'branches'=>array((object)array('branch'=>'1'),(object)array('branch'=>'2')),
    'branch_names'=>array('1'=>'Lusaka','2'=>'Kitwe'));
$report_html=$renderer->render('sales_agent_customers/index',$data);
check_sales(strpos($report_html,'Export PDF')!==false && strpos($report_html,'Approval status: Approved')!==false,'Tracking report renders approved-only status and exports');
if (in_array('--preview',$argv,true)) {
    $directory=__DIR__ . '/artifacts'; if (!is_dir($directory)) mkdir($directory);
    foreach (array('sales-dashboard'=>$dashboard_html,'sales-report'=>$report_html) as $name=>$html) {
        $wrapper='<!DOCTYPE html><html><head><meta charset="utf-8"><link rel="stylesheet" href="' . base_url('admin_assets/css/app.min.css') . '"><style>body{background:#f4f6fb}.main-content{padding:30px!important}</style></head><body>' . $html . '</body></html>';
        file_put_contents($directory . '/' . $name . '.html',$wrapper);
    }
}
echo "Both sales screens rendered successfully with current customer and loan fixtures.\n";
