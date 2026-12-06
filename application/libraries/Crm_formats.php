<?php
defined('BASEPATH') OR exit('No direct script access allowed');
require_once APPPATH . 'libraries/Crm_rule_exception.php';

/**
 * The values and formats the admin's own customer and loan forms store, applied to CRM data:
 * on every save (so the officer hears at once) and again at approval (so nothing older slips
 * into the live tables). Each method takes only the fields given, returns them in the admin's
 * format, and throws Crm_rule_exception for a value the admin form would not have stored.
 *
 *  - option fields: one of the admin form's options (config crm_enums / crm_field_lists);
 *  - phones: the admin's country code + number, stored as +260971234567;
 *  - Country: the country name for individuals, the two-letter geo_countries.id for businesses;
 *  - shareholder nationality: the geo_countries.code, as the admin's shareholder select posts it;
 *  - currency: currencies.currency_id, as the admin loan form posts it (a currency code is turned into its id);
 *  - dates: YYYY-MM-DD.
 */
class Crm_formats
{
    const DATES = array(
        'individual' => array('DateOfBirth' => 'Date of birth', 'IssueDate' => 'Issue date', 'ExpiryDate' => 'Expiry date'),
        'business' => array('DateOfIncorporation' => 'Date of incorporation', 'financial_year_end' => 'Financial year end'),
        'application' => array('loan_date' => 'Loan date'),
    );
    const EMAILS = array(
        'individual' => array('EmailAddress' => 'Email address', 'kinEmailaddress' => 'Next of kin email'),
        'business' => array('contact_email' => 'Contact email'),
        'shareholder' => array('email_address' => 'Shareholder email'),
    );
    const LABELS = array(
        'Title' => 'Title', 'Gender' => 'Gender', 'marital' => 'Marital status', 'ResidentialStatus' => 'Residential status',
        'IDType' => 'ID type', 'entity_type' => 'Entity type', 'category' => 'Category', 'nature_of_business' => 'Nature of business',
        'industry_sector' => 'Industry sector', 'title' => 'Shareholder title', 'gender' => 'Shareholder gender',
        'idtype' => 'Shareholder ID type', 'previous_facilities' => 'Previous facilities', 'crb_search' => 'CRB search',
        'pacra_search' => 'PACRA search', 'month' => 'Statement month', 'PhoneNumber' => 'Phone number',
        'kinPhonenumber' => 'Next of kin phone', 'phone_number' => 'Phone number',
    );
    // shareholders.phone_number is varchar(20) in the live table.
    const SHAREHOLDER_PHONE_MAX = 20;

    private $countries = null;

    private function ci() { return get_instance(); }
    private function config($key) { return $this->ci()->config->item($key); }

    private static function blank($v) { return $v === null || trim((string) $v) === ''; }

    private static function fail($message) { throw new Crm_rule_exception($message); }

    /** Lead details (crm_lead_individuals / crm_lead_businesses row), $type 'individual' or 'business'. */
    public function details($type, array $data)
    {
        $this->lists($type, $data);
        foreach ((array) ($this->config('crm_phone_fields')[$type] ?? array()) as $field => $pattern) {
            if (array_key_exists($field, $data) && !self::blank($data[$field])) $data[$field] = $this->phone($field, $data[$field], $pattern);
        }
        $this->dates($type, $data);
        $this->emails($type, $data);
        if (array_key_exists('Country', $data) && !self::blank($data['Country'])) {
            $data['Country'] = $type === 'business' ? $this->country('id', $data['Country']) : $this->country('name', $data['Country']);
        }
        if ($type === 'individual' && isset($data['GrossMonthlyIncome']) && !self::blank($data['GrossMonthlyIncome']) && !is_numeric($data['GrossMonthlyIncome'])) {
            self::fail('Monthly income must be a number.');
        }
        foreach (array('casual_employees' => 'Casual employees', 'permanent_employees' => 'Permanent employees') as $f => $label) {
            if ($type === 'business' && isset($data[$f]) && !self::blank($data[$f]) && !preg_match('/^\d+$/', trim((string) $data[$f]))) {
                self::fail($label . ' must be a whole number.');
            }
        }
        return $data;
    }

    /** One shareholder row. */
    public function shareholder(array $row)
    {
        $this->lists('shareholder', $row);
        $this->emails('shareholder', $row);
        if (isset($row['nationality']) && !self::blank($row['nationality'])) $row['nationality'] = $this->country('code', $row['nationality']);
        if (isset($row['phone_number']) && !self::blank($row['phone_number']) && strlen(trim((string) $row['phone_number'])) > self::SHAREHOLDER_PHONE_MAX) {
            self::fail('Shareholder phone must be at most ' . self::SHAREHOLDER_PHONE_MAX . ' characters.');
        }
        if (isset($row['percentage_value']) && !self::blank($row['percentage_value'])
            && (!is_numeric($row['percentage_value']) || (float) $row['percentage_value'] < 0 || (float) $row['percentage_value'] > 100)) {
            self::fail('Share % must be a number from 0 to 100.');
        }
        return $row;
    }

    /** Loan application values (Crm_application_model::FIELDS). */
    public function application(array $data)
    {
        $this->lists('application', $data);
        $this->dates('application', $data);
        if (array_key_exists('currency', $data) && !self::blank($data['currency'])) $data['currency'] = $this->currency($data['currency']);
        if (isset($data['processing_fee']) && !self::blank($data['processing_fee']) && (!is_numeric($data['processing_fee']) || (float) $data['processing_fee'] < 0)) {
            self::fail('Processing fee (%) must be a number of zero or more.');
        }
        return $data;
    }

    /** One bank statement month. */
    public function statement(array $row)
    {
        $this->lists('statement', $row);
        if (isset($row['year']) && !self::blank($row['year']) && !preg_match('/^\d{4}$/', trim((string) $row['year']))) self::fail('Statement year must be four digits.');
        if (isset($row['year']) && !self::blank($row['year']) && (int) $row['year'] > (int) date('Y')) self::fail('Statement year cannot be in the future.');
        foreach (array('credit' => 'Credit', 'debit' => 'Debit') as $f => $label) {
            if (isset($row[$f]) && !self::blank($row[$f]) && !is_numeric($row[$f])) self::fail('Statement ' . strtolower($label) . ' must be a number.');
        }
        return $row;
    }

    /** The admin form's phone: code from the list + number matching the admin input pattern. Returns +<code><number>. */
    public function phone($field, $value, $pattern)
    {
        $label = self::LABELS[$field] ?? $field;
        $v = preg_replace('/[\s\-().]/', '', (string) $value);
        $codes = (array) ($this->config('crm_phone_field_codes')[$field] ?? $this->config('crm_phone_codes'));
        $offered = $codes;
        usort($codes, function ($a, $b) { return strlen($b) - strlen($a); });
        foreach ($codes as $code) {
            if (strpos($v, $code) !== 0) continue;
            if (preg_match('/^' . $pattern . '$/', substr($v, strlen($code)))) return $v;
            break;
        }
        self::fail($label . ' "' . $value . '" is not accepted. Choose the country code (' . implode(', ', $offered) . ') and enter the number after it, e.g. +260971234567.');
    }

    private function lists($group, array $data)
    {
        $enums = (array) $this->config('crm_enums');
        foreach ((array) ($this->config('crm_field_lists')[$group] ?? array()) as $field => $list) {
            if (!array_key_exists($field, $data) || self::blank($data[$field])) continue;
            $allowed = $enums[$list] ?? array();
            if (!in_array((string) $data[$field], $allowed, true)) {
                self::fail((self::LABELS[$field] ?? $field) . ' "' . $data[$field] . '" is not accepted. Use one of: ' . implode(', ', $allowed) . '.');
            }
        }
    }

    private function dates($group, array $data)
    {
        foreach (self::DATES[$group] ?? array() as $field => $label) {
            if (!array_key_exists($field, $data) || self::blank($data[$field])) continue;
            $d = DateTime::createFromFormat('!Y-m-d', (string) $data[$field]);
            if (!$d || $d->format('Y-m-d') !== (string) $data[$field]) self::fail($label . ' must be a date (YYYY-MM-DD).');
        }
    }

    private function emails($group, array $data)
    {
        foreach (self::EMAILS[$group] ?? array() as $field => $label) {
            if (!array_key_exists($field, $data) || self::blank($data[$field])) continue;
            if (!filter_var(trim((string) $data[$field]), FILTER_VALIDATE_EMAIL)) self::fail($label . ' "' . $data[$field] . '" is not a valid email address.');
        }
    }

    // geo_countries: name (individual Country), id = two-letter code (business Country), code = numeric code (shareholder nationality).
    private function country($column, $value)
    {
        if ($this->countries === null) $this->countries = $this->ci()->db->select('name, id, code')->get('geo_countries')->result();
        $v = trim((string) $value);
        foreach ($this->countries as $c) {
            if (strcasecmp((string) $c->$column, $v) === 0) return (string) $c->$column;
        }
        $what = array('name' => 'a country name', 'id' => 'a two-letter country code', 'code' => 'a country code')[$column];
        self::fail('Country "' . $value . '" is not accepted. Choose ' . $what . ' from the list.');
    }

    // The admin loan form posts currencies.currency_id; a currency code is accepted and turned into its id.
    private function currency($value)
    {
        $v = trim((string) $value);
        $db = $this->ci()->db;
        $row = ctype_digit($v)
            ? $db->select('currency_id')->where('currency_id', (int) $v)->get('currencies')->row()
            : $db->select('currency_id')->where('currency_code', strtoupper($v))->get('currencies')->row();
        if (!$row) self::fail('Currency "' . $value . '" is not accepted. Choose a currency from the list.');
        return (string) $row->currency_id;
    }
}
