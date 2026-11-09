<?php
// Runs real controller exports using the temporary fixtures from the model suite.
ob_start();
require __DIR__ . '/sales-agent-customers-regression.php';
ob_end_clean();
// Reproduce the server notices even though the legacy fixture bootstrap excludes
// general PHP 8.4 dynamic-property deprecations.
set_error_handler(function ($severity, $message, $file, $line) {
    if ($severity === E_DEPRECATED && (strpos($message, 'Passing null') !== false || strpos($message, 'strftime') !== false)) {
        throw new ErrorException($message, 0, $severity, $file, $line);
    }
    return false;
});
$test_ci->input = new class {
    public $format='excel';
    public function get($key, $clean=false) {
        return array('export'=>$this->format,'agent'=>'102','type'=>'corporate','status'=>'Not Approved')[$key] ?? null;
    }
};
$test_ci->load = new class {
    public function model($name, $alias=null) {
        $object = $name === 'Branches_model' ? new class {
            public function get_name_by_reference($reference) { return 'Branch ' . $reference; }
        } : new Sales_agent_customers_model();
        get_instance()->{$alias ?: $name}=$object;
    }
    public function library($name) {
        require_once APPPATH . 'libraries/' . $name . '.php';
        get_instance()->{strtolower($name)}=new $name();
    }
    public function view($name, $data, $return=false) {
        extract($data);
        ob_start(); require APPPATH . 'views/' . $name . '.php'; return ob_get_clean();
    }
};
$session->id=103;
$controller=new Sales_agent_customers();
ob_start(); $controller->index(); $xlsx=ob_get_clean();
check_sales(substr($xlsx,0,2)==='PK','Excel response must be a real XLSX archive');
$temp=tempnam(sys_get_temp_dir(),'sales-export-');
try {
    file_put_contents($temp,$xlsx);
    $zip=new ZipArchive(); check_sales($zip->open($temp, ZipArchive::CHECKCONS)===true,'XLSX archive passes consistency checks');
    $text='';
    for ($i=0;$i<$zip->numFiles;$i++) if (substr($zip->getNameIndex($i),-4)==='.xml') {
        $xml=$zip->getFromIndex($i);
        $document=new DOMDocument();
        check_sales($document->loadXML($xml), 'Every XLSX XML part must parse');
        $text.=$xml;
    }
    $zip->close();
    check_sales(strpos($text,'Other Company')!==false && strpos($text,'Own Company')===false && strpos($text,'Offtaker')===false,'Excel exports match agent/type filters');
    check_sales(strpos($text,'New Pending Company')===false,'Report exports enforce Approved even if status parameter requests pending');
} finally { unlink($temp); }
$test_ci->input->format='pdf';
ob_start(); $controller->index(); $pdf=ob_get_clean();
check_sales(substr($pdf,0,5)==='%PDF-', 'PDF response must be a valid PDF document');
check_sales(strpos($pdf,'%%EOF')!==false,'PDF export finishes successfully');
check_sales(strpos($pdf,'A PHP Error was encountered')===false,'PDF contains no PHP error output');
restore_error_handler();
echo "Real controller PDF and XLSX exports passed, including filtered Excel content.\n";
