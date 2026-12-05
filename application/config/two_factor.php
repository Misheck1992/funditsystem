<?php
defined('BASEPATH') OR exit('No direct script access allowed');
$config['otp_smtp_host'] = 'mail.fundit-zm.com';
$config['otp_smtp_port'] = 465;
$config['otp_smtp_user'] = 'funditotp@fundit-zm.com';
$config['otp_smtp_password'] = getenv('FUNDIT_OTP_SMTP_PASSWORD') ?: '';
// Dedicated Fundit sender and its approved authentication template.
$config['otp_whatsapp_account_id'] = (int)(getenv('FUNDIT_OTP_WHATSAPP_ACCOUNT_ID') ?: 36);
$config['otp_whatsapp_template'] = getenv('FUNDIT_OTP_WHATSAPP_TEMPLATE') ?: 'sygenius_otp';
$config['otp_whatsapp_language'] = getenv('FUNDIT_OTP_WHATSAPP_LANGUAGE') ?: 'en';
// Optional server-only override; *.local.php is excluded from Git.
if (is_file(__DIR__ . '/two_factor.local.php')) require __DIR__ . '/two_factor.local.php';
