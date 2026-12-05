<?php
defined('BASEPATH') OR exit('No direct script access allowed');
class Login_otp_mailer
{
    private $error='';
    private $error_code='';

    public function get_error() { return $this->error; }
    public function get_error_code() { return $this->error_code; }

    protected function fail($code)
    {
        $messages=array(
            'SMTP_PASSWORD_MISSING'=>'Email OTP is not configured: the password for the OTP mailbox is missing. Use WhatsApp or contact your administrator.',
            'SMTP_CONFIG_INVALID'=>'The email OTP server settings are invalid. Use WhatsApp or contact your administrator.',
            'SMTP_AUTH_FAILED'=>'The OTP email mailbox login was rejected. Ask your administrator to check its username and password, or use WhatsApp.',
            'SMTP_TLS_FAILED'=>'The server could not verify the secure email connection. Use WhatsApp or ask your administrator to check its TLS certificates.',
            'SMTP_CONNECTION_FAILED'=>'The server could not connect to the email service. Use WhatsApp or contact your administrator.',
            'SMTP_REJECTED'=>'The email server rejected the sender or recipient address. Use WhatsApp or contact your administrator.',
            'SMTP_LIMITED'=>'The email service is temporarily limiting messages. Try later or use WhatsApp.',
            'RECIPIENT_INVALID'=>'Your registered email address is invalid. Use WhatsApp or ask an administrator to correct your staff profile.',
            'SMTP_SEND_FAILED'=>'The email service could not accept the verification message. Use WhatsApp or contact your administrator.'
        );
        $this->error_code=$code;
        $this->error=$messages[$code]??$messages['SMTP_SEND_FAILED'];
        // Do not log SMTP transcripts, credentials, recipients or OTP message bodies.
        log_message('error','Staff email OTP delivery failed: '.$code);
        return false;
    }

    protected function classify_failure($diagnostic)
    {
        if (preg_match('/certificate[^\r\n]{0,120}(?:fail|verify|invalid|expired|match)|SSL operation failed|TLS[^\r\n]{0,60}(?:fail|error)|unable to enable crypto|failed to enable crypto|socket transport.*ssl|OpenSSL.*(?:error|fail)/i',$diagnostic)) return 'SMTP_TLS_FAILED';
        if (preg_match('/\b53[0458]\b|authenticate (?:username|password)|could not authenticate|authentication (?:failed|unsuccessful)|failed to send AUTH LOGIN|invalid (?:login|credentials)/i',$diagnostic)) return 'SMTP_AUTH_FAILED';
        if (preg_match('/timed out|connection refused|unable to connect|failed to connect|could not connect|no connection could be made|network is unreachable|getaddrinfo|php_network_getaddresses|could not resolve/i',$diagnostic)) return 'SMTP_CONNECTION_FAILED';
        if (preg_match('/\b(?:421|450|451|452)\b|quota|rate.limit|too many/i',$diagnostic)) return 'SMTP_LIMITED';
        if (preg_match('/\b55[0-4]\b|recipient.*reject|sender.*reject|relay.*denied/i',$diagnostic)) return 'SMTP_REJECTED';
        return 'SMTP_SEND_FAILED';
    }
    protected function client()
    {
        if (!class_exists('CI_Email')) require_once BASEPATH.'libraries/Email.php';
        return new CI_Email();
    }
    public function send($address, $code)
    {
        $this->error=''; $this->error_code='';
        $ci =& get_instance();
        $ci->config->load('two_factor');
        $user=trim((string)$ci->config->item('otp_smtp_user'));
        $password=$ci->config->item('otp_smtp_password');
        if (!$password) {
            // Reuse the configured password only when it belongs to the OTP mailbox.
            $settings=$ci->db->get_where('settings',array('settings_id'=>1))->row();
            if ($settings && strcasecmp(trim((string)$settings->email_user),$user)===0) $password=$settings->email_pass;
        }
        if (!$password || $password==='REPLACE_WITH_MAILBOX_PASSWORD') return $this->fail('SMTP_PASSWORD_MISSING');
        if (!filter_var($address,FILTER_VALIDATE_EMAIL)) return $this->fail('RECIPIENT_INVALID');
        $host=trim((string)$ci->config->item('otp_smtp_host'));
        $port=(int)$ci->config->item('otp_smtp_port');
        if ($host==='' || !filter_var($user,FILTER_VALIDATE_EMAIL) || !in_array($port,array(465,587),true)) return $this->fail('SMTP_CONFIG_INVALID');
        $email=$this->client();
        $email->initialize(array('protocol'=>'smtp','smtp_host'=>$host,'smtp_port'=>$port,
            'smtp_crypto'=>$port===465?'ssl':'tls','smtp_user'=>$user,'smtp_pass'=>$password,'smtp_timeout'=>20,
            'mailtype'=>'text','charset'=>'utf-8','newline'=>"\r\n",'crlf'=>"\r\n"));
        $email->from($user,'Fundit sign-in verification');
        $email->to($address);
        $email->subject('Your Fundit sign-in code');
        $email->message("Your Fundit sign-in code is: ".$code."\n\nThis code expires in 10 minutes and can be used once.\nIf you did not attempt to sign in, do not share this code.");
        // Other legacy mail helpers disable verification globally; OTP must verify TLS.
        $old=stream_context_get_options(stream_context_get_default());
        stream_context_set_default(array('ssl'=>array('verify_peer'=>true,'verify_peer_name'=>true,'allow_self_signed'=>false,'peer_name'=>$host)));
        $warning='';
        set_error_handler(function($severity,$message)use(&$warning){$warning.=' '.(string)$message;return true;},E_WARNING|E_USER_WARNING);
        try {
            if ($email->send(false)) return true;
            // An empty include list excludes subject, headers and message body.
            $diagnostic=method_exists($email,'print_debugger') ? (string)$email->print_debugger(array()) : '';
            return $this->fail($this->classify_failure($warning.' '.$diagnostic));
        } catch (Throwable $e) {
            return $this->fail($this->classify_failure($warning.' '.$e->getMessage()));
        } finally {
            restore_error_handler();
            stream_context_set_default(array('ssl'=>array_merge(array('verify_peer'=>true,'verify_peer_name'=>true,'allow_self_signed'=>false,'peer_name'=>null),$old['ssl']??array())));
        }
    }
}
