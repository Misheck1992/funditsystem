<?php
ob_start(); require __DIR__ . '/sales-agent-customers-regression.php'; ob_end_clean();
define('FCPATH',dirname(__DIR__) . '/');
function show_404() { throw new RuntimeException('Not found'); }
class DocumentRedirect extends RuntimeException {}
function redirect($path) { throw new DocumentRedirect($path); }
function log_activity($data) {}
require APPPATH . 'models/Customer_documents_model.php';
require APPPATH . 'controllers/Customer_documents.php';
$db->query('CREATE TEMPORARY TABLE file_library (id INT AUTO_INCREMENT PRIMARY KEY, owner_type VARCHAR(50),owner_id INT,
 file_category VARCHAR(50),file_type VARCHAR(100),file_name VARCHAR(255),file_path VARCHAR(255),file_size INT,is_public INT,
 added_by INT,description TEXT,date_added TIMESTAMP DEFAULT CURRENT_TIMESTAMP)');
$test_ci->session=new class {
    public $flash=array();
    public function userdata($key) { return $key==='user_id' ? 102 : null; }
    public function set_flashdata($key,$value) { $this->flash[$key]=$value; }
};
$test_ci->input=new class {
    public $type='bank_statement';
    public function method() { return 'post'; }
    public function post($key) { return $key==='document_type' ? $this->type : null; }
};
$test_ci->load=new class {
    public function model($name,$alias=null) { get_instance()->{$alias ?: $name}=new $name(); }
    public function library($name,$config) {
        get_instance()->upload=new class($config) {
            private $config;
            public function __construct($config) { $this->config=$config; }
            public function do_upload($name) { file_put_contents($this->config['upload_path'] . 'test-document.pdf','%PDF-1.4 test'); return true; }
            public function data() { return array('full_path'=>$this->config['upload_path'] . 'test-document.pdf','file_name'=>'test-document.pdf','client_name'=>'Bank statement.pdf','file_type'=>'application/pdf'); }
        };
    }
};
$customer_id=999900000 + random_int(1,99999);
$directory=FCPATH . 'uploads/customer_documents/individual/' . $customer_id;
if (is_dir($directory)) throw new RuntimeException('Test directory already exists');
$db->insert('individual_customers',array('id'=>$customer_id,'added_by'=>102,'Firstname'=>'Document Test'));
$controller=new Customer_documents();
try {
    try { $controller->upload($customer_id); } catch (DocumentRedirect $e) {}
    $file=$db->get('file_library')->row();
    check_sales($file && (int)$file->owner_id===$customer_id && (int)$file->is_public===0,'Uploaded documents are private and customer-linked');
    check_sales($file->file_category==='loan_application_bank_statement' && !empty($test_ci->session->flash['success']),'Document type and success feedback saved');
    $test_ci->input->type='executable';
    $rejected=false;
    try { $controller->upload($customer_id); } catch (RuntimeException $e) { $rejected=strpos($e->getMessage(),'valid document type')!==false; }
    check_sales($rejected,'Unknown document types rejected');
    $test_ci->input->type='identity';
    $rejected=false;
    try { $controller->upload(1); } catch (RuntimeException $e) { $rejected=strpos($e->getMessage(),'cannot access')!==false; }
    check_sales($rejected,'Sales agent cannot upload to another creator customer');
} finally {
    if (is_file($directory . '/test-document.pdf')) unlink($directory . '/test-document.pdf');
    if (is_dir($directory)) rmdir($directory);
}
echo "Customer document controller passed ownership, metadata and type checks.\n";
