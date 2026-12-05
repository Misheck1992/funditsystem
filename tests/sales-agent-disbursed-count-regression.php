<?php
ob_start(); require __DIR__.'/fixed-deposit-number-regression.php'; ob_end_clean();
require APPPATH.'models/Sales_agent_customers_model.php';
$test_ci->session=new class {public $id=72;public function userdata($key){return $this->id;}};
$db->query('CREATE TEMPORARY TABLE individual_customers (id INT PRIMARY KEY, added_by INT)');
$db->query('CREATE TEMPORARY TABLE corporate_customers (id INT PRIMARY KEY, added_by INT)');
$db->query('INSERT INTO individual_customers VALUES (1,72),(2,73)');
$db->query('INSERT INTO corporate_customers VALUES (1,73),(2,72)');
$db->query('CREATE TEMPORARY TABLE loan (loan_id INT PRIMARY KEY,loan_customer INT,customer_type VARCHAR(20),loan_status VARCHAR(30),disbursed VARCHAR(10),loan_added_by INT)');
$cases=array(
    array(1,'individual','ACTIVE','Yes',73), array(1,'individual','CLOSED','Yes',73),
    array(2,'institution','ACTIVE','Yes',73), array(2,'corporate','WRITTEN_OFF','Yes',73),
    array(1,'individual','APPROVED','No',72),array(1,'individual','DELETED','Yes',72),
    array(2,'individual','ACTIVE','Yes',72),array(1,'corporate','ACTIVE','Yes',72),
    array(1,'group','ACTIVE','Yes',72),array(1,'individual','ACTIVE','No',73)
);
foreach($cases as $i=>$case)$db->insert('loan',array('loan_id'=>$i+1,'loan_customer'=>$case[0],'customer_type'=>$case[1],'loan_status'=>$case[2],'disbursed'=>$case[3],'loan_added_by'=>$case[4]));
$model=new Sales_agent_customers_model();
check_sales($model->count_disbursed_loans()===5,'Own customer disbursed loans counted across statuses and customer types, regardless of loan officer');
$test_ci->session->id=99;
check_sales($model->count_disbursed_loans()===0,'Agent without own customers sees zero');
function base_url($path=''){return '/'.$path;}
function site_url($path=''){return '/'.$path;}
foreach(array(5,0) as $disbursed_count){
    $statuses=$portfolio=$outstanding=$currencies=array();
    $customer_stats=array('total'=>2,'pending'=>0,'approved'=>2,'rejected'=>0,'individuals'=>1,'corporates'=>1);
    $render=function()use($disbursed_count,$statuses,$portfolio,$outstanding,$currencies,$customer_stats){ob_start();require APPPATH.'views/admin/sales_agent_dashboard.php';return ob_get_clean();};
    $bound=$render->bindTo($test_ci,null);$html=$bound();
    check_sales(strpos($html,'Disbursed loans</span><h3>'.$disbursed_count.'</h3>')!==false,'Dashboard displays disbursed metric even when zero');
}
echo "Sales-agent disbursed loan ownership, lifecycle statuses, deleted exclusions and zero count passed.\n";
