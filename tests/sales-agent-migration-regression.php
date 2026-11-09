<?php
// Uses uniquely named fixture tables; never changes application customer tables.
$db=new mysqli('127.0.0.1','root','','fundit_test');
$prefix='sales_migration_' . bin2hex(random_bytes(4)) . '_';
$names=array('individual_customers','corporate_customers','employees','roles','menuitems','menu');
$tables=array();
foreach ($names as $name) $tables[$name]=$prefix . $name;
$script=file_get_contents(dirname(__DIR__) . '/database/sales_agent_customers.sql');
$script=preg_replace_callback('/\b(individual_customers|corporate_customers|employees|roles|menuitems|menu)\b/',
    function ($match) use ($tables) { return $tables[$match[1]]; }, $script);
function run_sales_migration($db,$script) {
    $db->multi_query($script);
    do { if ($result=$db->store_result()) $result->free(); } while ($db->more_results() && $db->next_result());
}
try {
    foreach (array('individual_customers','corporate_customers') as $name) {
        $db->query('CREATE TABLE ' . $tables[$name] . ' (added_by INT, CreatedOn TIMESTAMP DEFAULT CURRENT_TIMESTAMP)');
    }
    // Reproduce the reported partial installation: column exists, index is missing.
    $db->query('ALTER TABLE ' . $tables['corporate_customers'] . ' ADD registered_as_sales_agent TINYINT NOT NULL DEFAULT 0');
    $db->query('CREATE TABLE ' . $tables['employees'] . ' (id INT, Role INT)');
    $db->query('CREATE TABLE ' . $tables['roles'] . ' (id INT, RoleName VARCHAR(80))');
    $db->query('CREATE TABLE ' . $tables['menu'] . ' (id INT)');
    $db->query('CREATE TABLE ' . $tables['menuitems'] . ' (mid INT, method VARCHAR(200), label VARCHAR(200), sortt INT, show_menu VARCHAR(10))');
    $db->query('INSERT INTO ' . $tables['menu'] . ' VALUES (1)');
    $db->query('INSERT INTO ' . $tables['employees'] . ' VALUES (1,1)');
    $db->query('INSERT INTO ' . $tables['roles'] . " VALUES (1,'Sales Agent')");
    foreach (array('individual_customers','corporate_customers') as $name) $db->query('INSERT INTO ' . $tables[$name] . ' (added_by) VALUES (1)');
    run_sales_migration($db,$script);
    run_sales_migration($db,$script);
    foreach (array('individual_customers','corporate_customers') as $name) {
        $table=$tables[$name];
        $column=$db->query("SHOW COLUMNS FROM $table LIKE 'registered_as_sales_agent'");
        $index=$db->query("SHOW INDEX FROM $table WHERE Key_name='idx_sales_registration'");
        if ($column->num_rows!==1 || $index->num_rows!==3) throw new RuntimeException('Missing column or composite index');
        if ((int)$db->query("SELECT registered_as_sales_agent FROM $table")->fetch_row()[0]!==1) throw new RuntimeException('Backfill failed');
    }
    if ((int)$db->query('SELECT COUNT(*) FROM ' . $tables['menuitems'])->fetch_row()[0]!==1) throw new RuntimeException('Duplicate permission entry');
    echo "Migration passed for fresh, partially installed, and repeated installations.\n";
} finally {
    foreach (array_reverse($tables) as $table) $db->query("DROP TABLE IF EXISTS $table");
}
