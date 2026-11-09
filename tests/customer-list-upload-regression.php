<?php
// Standalone checks: php tests/customer-list-upload-regression.php
define('BASEPATH', dirname(__DIR__) . '/system/');
#[AllowDynamicProperties]
class CI_Controller { public function __construct() {} }
class CI_Model { public function __construct() {} }
function base_url($path) { return 'https://example.test/' . $path; }
function html_escape($value) { return htmlspecialchars($value, ENT_QUOTES, 'UTF-8'); }
function show_error($message, $status, $heading) { throw new RuntimeException($message, $status); }
function check($condition, $message) { if (!$condition) throw new RuntimeException($message); }
require dirname(__DIR__) . '/application/models/Individual_customers_model.php';
require dirname(__DIR__) . '/application/controllers/Individual_customers.php';
require dirname(__DIR__) . '/application/controllers/Corporate_customers.php';
require BASEPATH . 'libraries/Upload.php';

class CustomerModelSpy extends Individual_customers_model {
    public $arguments;
    public function get_filter_rows($q,$status,$user,$country,$gender,$from,$to) { return 30; }
    public function get_filter($limit,$q,$status,$user,$country,$gender,$from,$to,$start = 0) {
        $this->arguments = func_get_args();
        return array();
    }
}
class InputStub {
    public $values = array();
    public function get($key, $clean = false) { return $this->values[$key] ?? null; }
}
class PaginationStub {
    public $config;
    public function initialize($config) { $this->config = $config; }
    public function create_links() { return ''; }
}
class LoaderStub {
    public function library($name) {}
    public function view($name, $data = array()) {}
}
$controller = (new ReflectionClass('Individual_customers'))->newInstanceWithoutConstructor();
$controller->input = new InputStub();
$controller->load = new LoaderStub();
$controller->pagination = new PaginationStub();
$controller->Individual_customers_model = new CustomerModelSpy();
$cases = array(
    array(),
    array('start'=>10),
    array('q'=>'Client 123','status'=>'Approved','user'=>'7','country'=>'ZM','gender'=>'FEMALE','from'=>'2026-01-01','to'=>'2026-10-09','start'=>20),
    array('start'=>-10),
);
foreach ($cases as $values) {
    $controller->input->values = $values;
    $controller->index();
    $expected = array(10);
    foreach (array('q','status','user','country','gender','from','to') as $key) $expected[] = $values[$key] ?? null;
    $expected[] = max(0, (int) ($values['start'] ?? 0));
    check($controller->Individual_customers_model->arguments === $expected, 'Customer filters or page offset are misaligned');
    check($controller->pagination->config['reuse_query_string'] === true, 'Pagination must preserve filters');
}

$upload = (new ReflectionClass('CI_Upload'))->newInstanceWithoutConstructor();
$upload->max_size = Corporate_customers::MAX_UPLOAD_SIZE_KB;
foreach (array(2048=>true, 10240=>true, 102400=>true, 102401=>false) as $size=>$allowed) {
    $upload->file_size = $size;
    check($upload->is_allowed_filesize() === $allowed, 'Upload size boundary failed at ' . $size . ' KB');
}
$upload->max_size = 0;
check($upload->is_allowed_filesize(), 'Unlimited uploads must retain their existing behavior');

// Exercise PHP's discarded-form guard before any model is loaded.
$limit = ini_get('post_max_size');
$bytes = (float) $limit;
switch (strtolower(substr($limit, -1))) {
    case 'g': $bytes *= 1024;
    case 'm': $bytes *= 1024;
    case 'k': $bytes *= 1024;
}
check($bytes > 0, 'Run this test with a nonzero post_max_size');
$_SERVER['REQUEST_METHOD'] = 'POST';
$_SERVER['CONTENT_LENGTH'] = $bytes + 1;
try {
    new Corporate_customers();
    throw new RuntimeException('Oversized request was not rejected');
} catch (RuntimeException $error) {
    check($error->getCode() === 413, 'Oversized request must return HTTP 413');
}
echo "Passed: customer filters, pagination, 100 MB upload boundaries, oversized request guard.\n";
