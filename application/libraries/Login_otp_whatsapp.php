<?php
defined('BASEPATH') OR exit('No direct script access allowed');
class Login_otp_whatsapp
{
    private $error='';
    private $account_id=0;
    protected function request($phone,$options)
    {
        // Mark the validated digits as international so the transport never adds
        // its default country code a second time.
        return send_mithenga_whatsapp('+'.$phone,'',$options);
    }
    protected function deliver($phone,$code)
    {
        $ci =& get_instance();
        $ci->config->load('two_factor');
        $this->account_id=(int)$ci->config->item('otp_whatsapp_account_id');
        $template=(string)$ci->config->item('otp_whatsapp_template');
        $language=(string)$ci->config->item('otp_whatsapp_language');
        if ($this->account_id<1 || $template==='' || $language==='') return array('success'=>false,'error_code'=>'OTP_CONFIG_MISSING');
        return $this->request($phone,array('account_id'=>$this->account_id,'template'=>array(
            'name'=>$template,'language'=>$language,'components'=>array(
                array('type'=>'body','parameters'=>array(array('type'=>'text','text'=>$code))),
                array('type'=>'button','sub_type'=>'url','index'=>'0','parameters'=>array(array('type'=>'text','text'=>$code)))
            ))));
    }
    public function get_error()
    {
        return $this->error;
    }
    public function send($phone,$code)
    {
        $ci =& get_instance();
        $this->error='';
        $ci->load->helper('mithenga');
        $phone=trim((string)$phone);
        if (strpos($phone,'+')===0 || strpos($phone,'00')===0) {
            $phone=normalize_mithenga_phone($phone);
        }
        if (!preg_match('/^[1-9][0-9]{9,14}$/D',(string)$phone) || !preg_match('/^[0-9]{6}$/D',(string)$code)) return false;
        $result=$this->deliver($phone,$code);
        if (is_array($result) && !empty($result['success'])) return true;
        $http=(int)($result['http_code']??0);
        $error_code=(string)($result['error_code']??'UNKNOWN_FAILURE');
        if (!preg_match('/^[A-Z][A-Z0-9_]{0,63}$/D',$error_code)) $error_code='UNKNOWN_FAILURE';
        $messages=array(
            'INSUFFICIENT_CREDIT'=>'WhatsApp messaging credit is insufficient. Use email or ask an administrator to top up.',
            'INVALID_API_KEY'=>'WhatsApp authentication failed. Ask an administrator to check the Mithenga API key.',
            'API_KEY_MISSING'=>'WhatsApp is not configured. Use email or contact your administrator.',
            'CURL_MISSING'=>'WhatsApp support is not enabled on the server. Use email or contact your administrator.',
            'TLS_ERROR'=>'The server could not establish a secure WhatsApp connection. Use email or contact your administrator.',
            'OTP_CONFIG_MISSING'=>'The WhatsApp OTP sender or template is not configured. Use email or contact your administrator.',
            'WINDOW_CLOSED'=>'WhatsApp requires an approved verification template. Contact your administrator.',
            'TEMPLATE_REQUIRED'=>'WhatsApp requires an approved verification template. Contact your administrator.'
        );
        $this->error=$messages[$error_code]??'WhatsApp rejected the verification message (HTTP '.$http.', '.$error_code.'). Use email or contact your administrator.';
        // Never log the request, OTP, API key, recipient or raw provider body.
        log_message('error','WhatsApp OTP delivery failed: account='.$this->account_id.' http='.$http.' code='.$error_code);
        return false;
    }
}
