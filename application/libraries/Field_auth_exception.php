<?php
defined('BASEPATH') OR exit('No direct script access allowed');

// A tablet sign-in or token refused. error_code is one of:
// invalid_credentials, not_allowed, expired, revoked.
class Field_auth_exception extends RuntimeException
{
    public $error_code;

    public function __construct($code, $message)
    {
        parent::__construct($message);
        $this->error_code = $code;
    }
}
