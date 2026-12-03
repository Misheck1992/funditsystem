<?php
defined('BASEPATH') OR exit('No direct script access allowed');

// Domain error for the CRM gateway. Controllers catch it and show getMessage() via flashdata.
class Crm_rule_exception extends RuntimeException
{
    public $details;

    public function __construct($message, array $details = array())
    {
        parent::__construct($message);
        $this->details = $details;
    }
}
