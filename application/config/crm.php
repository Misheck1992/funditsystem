<?php
defined('BASEPATH') OR exit('No direct script access allowed');

// Completeness rules for the CRM gateway (spec section 10). Key => label.
// Plain keys are staging column names; branch_id is a lead column;
// doc:<type> needs an uploaded document; shareholders:1 needs one shareholder row.
$config['crm_required']['individual'] = array(
    'Title' => 'Title', 'Firstname' => 'First name', 'Lastname' => 'Last name', 'Gender' => 'Gender',
    'DateOfBirth' => 'Date of birth', 'EmailAddress' => 'Email address', 'PhoneNumber' => 'Phone number',
    'Country' => 'Country', 'Province' => 'Province',
    'City' => 'City', 'Profession' => 'Profession', 'SourceOfIncome' => 'Source of income',
    'GrossMonthlyIncome' => 'Gross monthly income', 'branch_id' => 'Branch',
    'IDType' => 'ID type', 'IDNumber' => 'ID number', 'IssueDate' => 'Issue date',
    'doc:id_front' => 'ID document (front)', 'doc:photograph' => 'Photograph',
);
$config['crm_required']['business'] = array(
    'EntityName' => 'Entity name', 'entity_type' => 'Entity type', 'category' => 'Category', 'DateOfIncorporation' => 'Date of incorporation',
    'TaxIdentificationNumber' => 'Tax identification number', 'Country' => 'Country',
    'branch_id' => 'Branch', 'contact_email' => 'Contact email', 'phone_number' => 'Phone number',
    'shareholders:1' => 'At least one shareholder', 'doc:company_certificate' => 'Company certificate',
);
$config['crm_required']['application'] = array(
    'loan_product_id' => 'Loan product', 'amount' => 'Amount', 'months' => 'Months',
    'interest' => 'Interest', 'currency' => 'Currency', 'loan_date' => 'Loan date',
);
$config['crm_upload_max_kb'] = 5120;
$config['crm_upload_types'] = array('image/jpeg', 'image/png', 'application/pdf');

// Every shareholder row needs these, as the admin's corporate form (corporate_customers_form.php) requires them.
$config['crm_shareholder_required'] = array(
    'title' => 'Title', 'first_name' => 'First name', 'last_name' => 'Last name', 'gender' => 'Gender',
    'nationality' => 'Nationality', 'phone_number' => 'Phone', 'email_address' => 'Email', 'idtype' => 'ID type',
    'idnumber' => 'ID number', 'percentage_value' => 'Share %',
);

// The admin forms' option lists, value for value (individual_customers_form.php, corporate_customers_form.php,
// loan/loan_application.php), so a converted customer or loan holds exactly what the admin would store.
// The lead forms and the field app offer these; saving and approval refuse anything else.
$config['crm_enums'] = array(
    'Title' => array('Mr', 'Mrs', 'Miss', 'Dr', 'Rev'),
    'Gender' => array('MALE', 'FEMALE', 'OTHER'),
    'marital' => array('Single', 'Married', 'Separated', 'Divorced', 'Widowed'),
    'ResidentialStatus' => array('Owned', 'Rented'),
    // The admin form's three ID types, spelt as the live proofofidentity.IDType enum spells them.
    'IDType' => array('NATIONAL_IDENTITY_CARD', 'PASSPORT', 'DRIVING_LISENCE'),
    'entity_type' => array('Sole Proprietorship', 'Partnership', 'Limited Company', 'Government Entity', 'Non Government Entity'),
    'category' => array('client', 'off_taker'),
    'nature_of_business' => array('Agriculture', 'Mining', 'Manufacturing', 'Construction', 'Retail Trade', 'Wholesale Trade',
        'Transportation', 'Hospitality', 'Financial Services', 'Real Estate', 'Information Technology', 'Healthcare', 'Education',
        'Energy', 'Telecommunications', 'Media', 'Professional Services', 'Food & Beverage', 'Textile & Clothing', 'Import/Export',
        'Non-profit Organization', 'Other'),
    'industry_sector' => array('Agriculture', 'Mining', 'Manufacturing', 'Construction', 'Wholesale Trade', 'Retail Trade',
        'Transportation', 'Information Technology', 'Finance', 'Real Estate', 'Professional Services', 'Education', 'Healthcare',
        'Arts', 'Hospitality', 'Public Administration', 'Energy', 'Telecommunications', 'Media', 'Other'),
    'shareholder_title' => array('Mr', 'Mrs', 'Miss', 'Dr', 'Prof', 'Rev', 'Bishop', 'Other'),
    'shareholder_gender' => array('male', 'female'),
    'shareholder_idtype' => array('NATIONAL_IDENTITY_CARD', 'PASSPORT', 'WORK_PERMIT', 'DRIVER_LICENSE', 'NONE'),
    'yes_no' => array('Yes', 'No'),
    'month' => array('January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'),
);
// How the admin forms show the coded values.
$config['crm_enum_labels'] = array(
    'MALE' => 'Male', 'FEMALE' => 'Female', 'OTHER' => 'Other', 'male' => 'Male', 'female' => 'Female',
    'NATIONAL_IDENTITY_CARD' => 'National ID', 'PASSPORT' => 'Passport', 'DRIVING_LISENCE' => 'Driving Licence',
    'WORK_PERMIT' => 'Work Permit', 'DRIVER_LICENSE' => "Driver's License", 'NONE' => 'None',
    'client' => 'Client', 'off_taker' => 'Off taker',
);
// Which list each field takes its value from.
$config['crm_field_lists'] = array(
    'individual' => array('Title' => 'Title', 'Gender' => 'Gender', 'marital' => 'marital', 'ResidentialStatus' => 'ResidentialStatus', 'IDType' => 'IDType'),
    'business' => array('entity_type' => 'entity_type', 'category' => 'category', 'nature_of_business' => 'nature_of_business', 'industry_sector' => 'industry_sector'),
    'shareholder' => array('title' => 'shareholder_title', 'gender' => 'shareholder_gender', 'idtype' => 'shareholder_idtype'),
    'application' => array('previous_facilities' => 'yes_no', 'crb_search' => 'yes_no', 'pacra_search' => 'yes_no'),
    'statement' => array('month' => 'month'),
);
// Phones as the admin builds them: the country code chosen from this list, then the number typed after it,
// stored together without spaces (+260971234567). Pattern = the admin input's pattern for the part after the code.
$config['crm_phone_codes'] = array('+260', '+27', '+263', '+265', '+258', '+267', '+264', '+243', '+255', '+254');
// A phone whose admin picker offers fewer codes than crm_phone_codes (individual_customers_form.php kin_phone_country_code).
$config['crm_phone_field_codes'] = array(
    'kinPhonenumber' => array('+260', '+27', '+263', '+265', '+267', '+264', '+254'),
);
$config['crm_phone_fields'] = array(
    'individual' => array('PhoneNumber' => '[789][0-9]{3,}', 'kinPhonenumber' => '[0-9]{4,}'),
    'business' => array('phone_number' => '[789][0-9]{3,}'),
);
