<?php
// The admin forms post values the live columns accept, the same values the CRM and field app use
// (config/crm.php crm_enums). Checks the form source, since these views need a full CI page to render.
function check_sales($condition, $message) { if (!$condition) throw new RuntimeException($message); }
$views = dirname(__DIR__) . '/application/views/';
$individual = file_get_contents($views . 'individual_customers/individual_customers_form.php');
check_sales(strpos($individual, 'value="DRIVING_LISENCE"') !== false && strpos($individual, 'DRIVING_LICENCE') === false,
    'Individual form: driving licence posts DRIVING_LISENCE, the value proofofidentity.IDType accepts');
foreach (array('corporate_customers/corporate_customers_form.php', 'corporate_customers/corporate_edit.php') as $f) {
    $src = file_get_contents($views . $f);
    check_sales(preg_match('/<option value="<\?php echo \$item->id; \?>"/', $src) === 1 && strpos($src, '$item->code') === false,
        "$f: business Country posts the two-letter geo_countries.id (the column is varchar(2)), not the numeric code");
}
echo "admin form values regression: all checks passed\n";
