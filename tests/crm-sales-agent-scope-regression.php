<?php
// The real Sales Agent check runs a query. It must not disturb a query that is being built when scoping
// is applied (list_leads, list_applications, counts_by_status, restrict_customers). The other CRM tests
// stub the check, which hid this: a real Sales Agent got "No tables used" on the Leads and Loan Applications lists.
require __DIR__.'/field_api_setup.inc.php';
$test_ci->Sales_agent_customers_model=new Sales_agent_customers_model();
$lm=$test_ci->Crm_lead_model=new Crm_lead_model();
$am=$test_ci->Crm_application_model=new Crm_application_model();
$test_ci->session=(new Field_auth_model())->session_for(7,'d');
$mine=$lm->create_lead(array('customer_type'=>'individual','source'=>'staff','branch_id'=>1),array('Firstname'=>'Ann'),7);
$test_ci->session=(new Field_auth_model())->session_for(8,'d');
$lm->create_lead(array('customer_type'=>'individual','source'=>'staff','branch_id'=>1),array('Firstname'=>'Bob'),8);
$test_ci->session=(new Field_auth_model())->session_for(7,'d');

$rows=$lm->list_leads(array());
check_sales(array_map('intval',array_column($rows,'id'))===array($mine),'A real Sales Agent lists only their own leads');
check_sales(is_array($am->list_applications(array())),'A real Sales Agent can list applications');
check_sales(is_array($am->counts_by_status(array())),'A real Sales Agent gets application counts');
$db->select('c.id')->from('individual_customers c');
$test_ci->Sales_agent_customers_model->restrict_customers('c');
$ids=array_map('intval',array_column($db->get()->result(),'id'));
sort($ids);
check_sales($ids===array(1,3),'restrict_customers keeps the query being built');
$test_ci->session=(new Field_auth_model())->session_for(9,'d');
check_sales(count($lm->list_leads(array()))===2,'A non-agent still sees every lead');
echo "crm sales agent scope regression: all checks passed\n";
