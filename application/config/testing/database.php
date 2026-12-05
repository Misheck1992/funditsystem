<?php
defined('BASEPATH') OR exit('No direct script access allowed');

// CI_ENV=testing only: the Field API smoke test (mobile/scripts/api-smoke.ts) runs against
// fundit_fieldtest, a schema-only copy with seeded test rows (database/field_api_test_setup.sql).
// It never points at live_fundit, and it leaves application/config/database.php alone.
$active_group = 'default';
$query_builder = TRUE;

$db['default'] = array(
	'dsn'	=> '',
	'hostname' => 'localhost',
	'username' => 'root',
	'password' => '',
	'database' => 'fundit_fieldtest',
	'dbdriver' => 'mysqli',
	'dbprefix' => '',
	'pconnect' => FALSE,
	'db_debug' => TRUE,
	'cache_on' => FALSE,
	'cachedir' => '',
	'char_set' => 'utf8',
	'dbcollat' => 'utf8_general_ci',
	'swap_pre' => '',
	'encrypt' => FALSE,
	'compress' => FALSE,
	'stricton' => FALSE,
	'failover' => array(),
	'save_queries' => TRUE
);
