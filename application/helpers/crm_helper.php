<?php
defined('BASEPATH') OR exit('No direct script access allowed');

if (!function_exists('crm_flash_text')) {
    // Flash messages reach toastr as HTML and can carry user-entered values, so CRM escapes them once, here.
    function crm_flash_text($message)
    {
        return htmlspecialchars((string) $message, ENT_QUOTES, 'UTF-8');
    }
}
