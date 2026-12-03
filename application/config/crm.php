<?php
defined('BASEPATH') OR exit('No direct script access allowed');

// Completeness rules for the CRM gateway (spec section 10). Key => label.
// Plain keys are staging column names; branch_id is a lead column;
// doc:<type> needs an uploaded document; shareholders:1 needs one shareholder row.
$config['crm_required']['individual'] = array(
    'Title' => 'Title', 'Firstname' => 'First name', 'Lastname' => 'Last name', 'Gender' => 'Gender',
    'DateOfBirth' => 'Date of birth', 'PhoneNumber' => 'Phone number', 'Province' => 'Province',
    'City' => 'City', 'Profession' => 'Profession', 'SourceOfIncome' => 'Source of income',
    'GrossMonthlyIncome' => 'Gross monthly income', 'branch_id' => 'Branch',
    'IDType' => 'ID type', 'IDNumber' => 'ID number',
    'doc:id_front' => 'ID document (front)', 'doc:photograph' => 'Photograph',
);
$config['crm_required']['business'] = array(
    'EntityName' => 'Entity name', 'category' => 'Category', 'DateOfIncorporation' => 'Date of incorporation',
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

// Values the live enum columns accept (read from the live schema). Approval refuses anything else;
// the lead forms offer exactly these. Key => array(allowed values).
$config['crm_enums'] = array(
    'Gender' => array('MALE', 'FEMALE', 'OTHER'),                                  // individual_customers.Gender
    'IDType' => array('DRIVING_LISENCE', 'NATIONAL_IDENTITY_CARD', 'PASSPORT', 'WORK_PERMIT',
        'VOTER_REGISTRATION', 'PUBLIC_STATE_OFFICIAL_LETTER', 'DEFAULT'),          // proofofidentity.IDType
    'shareholder_gender' => array('male', 'female'),                               // shareholders.gender
    'entity_type' => array('Sole Proprietorship', 'Partnership', 'Limited Company'), // corporate_customers.entity_type
    'category' => array('client', 'off_taker'),                                    // corporate_customers.category
);
// corporate_customers.Country is varchar(2): a two-letter country code.
$config['crm_business_country_length'] = 2;
