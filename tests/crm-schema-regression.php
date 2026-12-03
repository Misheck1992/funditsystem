<?php
ob_start(); require __DIR__.'/fixed-deposit-number-regression.php'; ob_end_clean();
$p='test_crm_'.bin2hex(random_bytes(5));
try {
    $db->query("CREATE TABLE {$p}_individual_customers (id INT PRIMARY KEY)");
    $db->query("CREATE TABLE {$p}_corporate_customers (id INT PRIMARY KEY)");
    $db->query("CREATE TABLE {$p}_menu (id INT AUTO_INCREMENT PRIMARY KEY,label VARCHAR(100),icon VARCHAR(50),parent INT,sort INT,active INT,roll INT NULL,type VARCHAR(20),link VARCHAR(100) NULL,menu_type_id INT)");
    $db->query("CREATE TABLE {$p}_menuitems (id INT AUTO_INCREMENT PRIMARY KEY,mid INT,method VARCHAR(100),label VARCHAR(100),sortt INT,show_menu VARCHAR(10))");
    $sql=file_get_contents(dirname(__DIR__).'/database/crm_gateway.sql');
    // crm_lead_id (a column) and quoted crm_ method literals are values, not tables.
    $sql=preg_replace('/(?<![\'\w])(crm_(?!lead_id\b)[a-z_]+)\b|\b(individual_customers|corporate_customers|menu|menuitems)\b/',$p.'_$1$2',$sql);
    $statements=array();
    foreach(preg_split('/;\s*\n/',$sql) as $chunk) {
        $code=trim(preg_replace('/^\s*--.*$/m','',$chunk));
        if($code!=='') $statements[]=$code;
    }
    foreach(array(1,2) as $run) foreach($statements as $statement) $db->query($statement);
    $items=$db->where('mid',(int)$db->get($p.'_menu')->row()->id)->get($p.'_menuitems')->result();
    check_sales(count($items)===7,'CRM menu items added once');
    $by=array(); foreach($items as $i) $by[$i->method]=$i;
    check_sales($by['Crm_leads/index']->show_menu==='Yes'&&$by['Crm_applications/index']->show_menu==='Yes'&&$by['Crm_leads/edit']->show_menu==='No'&&(int)$by['Crm_leads/index']->sortt===1&&(int)$by['Crm_applications/index']->sortt===2,'Visible and hidden CRM menu items configured');
    check_sales($db->where('label','CRM')->where('menu_type_id',1)->count_all_results($p.'_menu')===1,'CRM menu group added once');
    foreach(array('individual_customers','corporate_customers') as $t) {
        $n=$db->query("SELECT COUNT(*) c FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=? AND COLUMN_NAME='crm_lead_id'",array($p.'_'.$t))->row()->c;
        check_sales((int)$n===1,"crm_lead_id exists once on $t");
    }
    $db->query("SET SESSION sql_mode='STRICT_ALL_TABLES'");
    $db->db_debug=false;
    $leads=$p.'_crm_leads';
    $insert=function($ref,$client,$status)use($db,$leads){
        return $db->query("INSERT INTO $leads (reference,client_ref,customer_type,source,status) VALUES (?,?,?,?,?)",array($ref,$client,'individual','staff',$status));
    };
    check_sales($insert('LD-2611-00001','uuid-1','draft')!==false,'Lead inserts');
    check_sales($insert('LD-2611-00002','uuid-1','draft')===false,'client_ref is unique');
    check_sales($insert('LD-2611-00003',null,'draft')!==false&&$insert('LD-2611-00004',null,'draft')!==false,'client_ref may be null repeatedly');
    check_sales($insert('LD-2611-00005','uuid-5','pending')===false,'Invalid status rejected');
    $db->db_debug=true;
} finally {
    $db->db_debug=true;
    $db->query("SET FOREIGN_KEY_CHECKS=0");
    $names=$db->query("SELECT TABLE_NAME n FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME LIKE '".$p."\\_%'")->result();
    foreach($names as $t) $db->query("DROP TABLE IF EXISTS `{$t->n}`");
}
echo "CRM schema, repeatable menu SQL, customer back reference and unique/enum constraints passed.\n";
