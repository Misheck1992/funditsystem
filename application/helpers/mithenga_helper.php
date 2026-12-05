<?php
defined('BASEPATH') OR exit('No direct script access allowed');

function normalize_mithenga_phone($phone, $country_code = '260')
{
    $raw_phone = trim((string) $phone);
    $international = strpos($raw_phone, '+') === 0;
    $phone = preg_replace('/\D+/', '', $raw_phone);
    $country_code = preg_replace('/\D+/', '', (string) $country_code);
    if ($phone === '') return '';
    // An explicit + already supplies the country code, regardless of its length.
    if ($international) return $phone;
    if (strpos($phone, '00') === 0) return substr($phone, 2);
    if (strpos($phone, '0') === 0) return $country_code . ltrim($phone, '0');
    if (strlen($phone) === 9) return $country_code . $phone;
    return $phone;
}

function mithenga_send_result($http_code, $response, $to)
{
    $result=array('success'=>false,'message_id'=>null,'to'=>$to,'http_code'=>(int)$http_code,'error'=>null,'error_code'=>null);
    $decoded=json_decode((string)$response,true);
    $code=is_array($decoded) ? ($decoded['code']??($decoded['error']['code']??null)) : null;
    if (is_string($code) && preg_match('/^[A-Z][A-Z0-9_]{0,63}$/D',$code)) $result['error_code']=$code;
    $status=is_array($decoded) ? strtolower((string)($decoded['status']??'')) : '';
    $error=is_array($decoded) && (!empty($decoded['error']) || ($decoded['success']??null)===false || in_array($status,array('failed','error','rejected'),true));
    $id=is_array($decoded) ? ($decoded['messageId']??($decoded['message_id']??($decoded['data']['messageId']??($decoded['data']['message_id']??($decoded['data']['id']??($decoded['id']??null)))))) : null;
    if ($http_code>=200 && $http_code<300 && !$error && (is_string($id)||is_int($id)) && (string)$id!=='') {
        $result['success']=true; $result['message_id']=$id;
        return $result;
    }
    $message=is_array($decoded) ? ($decoded['error']??($decoded['message']??'')) : '';
    $result['error']=is_string($message)&&$message!=='' ? $message : 'Mithenga returned HTTP '.(int)$http_code.'.';
    if (!$result['error_code']) $result['error_code']=is_array($decoded)?'PROVIDER_REJECTED':'INVALID_RESPONSE';
    return $result;
}

function send_mithenga_whatsapp($phone, $message, $options = array())
{
    if (!function_exists('curl_init')) {
        return array('success' => FALSE, 'message_id' => NULL, 'to' => '', 'http_code' => 0, 'error' => 'PHP cURL extension is not enabled.', 'error_code'=>'CURL_MISSING');
    }
    $ci =& get_instance();
    $ci->config->load('mithenga', TRUE);
    $settings = $ci->config->item('mithenga');
    $settings=is_array($settings)?$settings:array();
    $api_key = trim((string)($settings['mithenga_api_key']??''));
    $account_id = (int) ($options['account_id'] ?? ($settings['mithenga_account_id']??0));
    $base_url = rtrim((string)($settings['mithenga_base_url']??'https://mithenga.com/api/v1'), '/');
    $to = normalize_mithenga_phone($phone, $settings['mithenga_default_country_code']??'260');
    $result = array('success' => FALSE, 'message_id' => NULL, 'to' => $to, 'http_code' => 0, 'error' => NULL, 'error_code'=>NULL);

    if ($api_key === '') {
        $result['error'] = 'MITHENGA_API_KEY is not configured.';
        $result['error_code'] = 'API_KEY_MISSING';
        return $result;
    }
    $template=isset($options['template']) && is_array($options['template']) ? $options['template'] : null;
    if ($account_id <= 0 || $to === '' || (!$template && trim((string) $message) === '')) {
        $result['error'] = 'Mithenga account, recipient, or message is invalid.';
        $result['error_code'] = 'INVALID_REQUEST';
        return $result;
    }

    $payload=array('to'=>$to);
    if ($template) $payload['template']=$template;
    else $payload['text']=trim((string)$message);
    $ch = curl_init($base_url . '/accounts/' . $account_id . '/messages/send');
    curl_setopt_array($ch, array(
        CURLOPT_POST => TRUE,
        CURLOPT_POSTFIELDS => json_encode($payload),
        CURLOPT_HTTPHEADER => array('X-API-Key: ' . $api_key, 'Content-Type: application/json', 'Accept: application/json'),
        CURLOPT_RETURNTRANSFER => TRUE,
        CURLOPT_CONNECTTIMEOUT => 5,
        CURLOPT_TIMEOUT => max(1, (int) ($settings['mithenga_timeout']??15)),
        CURLOPT_SSL_VERIFYPEER => TRUE,
        CURLOPT_SSL_VERIFYHOST => 2,
    ));
    if (PHP_OS_FAMILY==='Windows' && defined('CURLSSLOPT_NATIVE_CA')) curl_setopt($ch,CURLOPT_SSL_OPTIONS,CURLSSLOPT_NATIVE_CA);
    $response = curl_exec($ch);
    $curl_error = curl_error($ch);
    $result['http_code'] = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($response === FALSE) {
        $result['error'] = $curl_error ?: 'Mithenga request failed.';
        $result['error_code'] = stripos((string)$curl_error,'SSL')!==false ? 'TLS_ERROR' : 'TRANSPORT_ERROR';
        return $result;
    }
    return mithenga_send_result($result['http_code'],$response,$to);
}

function send_mithenga_whatsapp_bulk($messages)
{
    if (!function_exists('curl_init')) {
        return array('success' => FALSE, 'results' => array(), 'http_code' => 0, 'error' => 'PHP cURL extension is not enabled.');
    }
    $ci =& get_instance();
    $ci->config->load('mithenga', TRUE);
    $settings = $ci->config->item('mithenga');
    $prepared = array();
    foreach ((array) $messages as $message) {
        $to = normalize_mithenga_phone(isset($message['to']) ? $message['to'] : '', $settings['mithenga_default_country_code']);
        $text = trim(isset($message['text']) ? $message['text'] : '');
        if ($to !== '' && $text !== '') $prepared[] = array('to' => $to, 'text' => $text);
    }
    $result = array('success' => FALSE, 'results' => array(), 'http_code' => 0, 'error' => NULL);
    if (empty($settings['mithenga_api_key']) || empty($prepared)) {
        $result['error'] = empty($prepared) ? 'No valid WhatsApp messages supplied.' : 'MITHENGA_API_KEY is not configured.';
        return $result;
    }
    $url = rtrim($settings['mithenga_base_url'], '/') . '/accounts/' . (int) $settings['mithenga_account_id'] . '/messages/send-bulk';
    $ch = curl_init($url);
    curl_setopt_array($ch, array(CURLOPT_POST => TRUE, CURLOPT_POSTFIELDS => json_encode(array('messages' => $prepared)), CURLOPT_HTTPHEADER => array('X-API-Key: ' . trim($settings['mithenga_api_key']), 'Content-Type: application/json', 'Accept: application/json'), CURLOPT_RETURNTRANSFER => TRUE, CURLOPT_CONNECTTIMEOUT => 5, CURLOPT_TIMEOUT => max(15, (int) $settings['mithenga_timeout'] * count($prepared))));
    $response = curl_exec($ch);
    $curl_error = curl_error($ch);
    $result['http_code'] = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    if ($response === FALSE) { $result['error'] = $curl_error ?: 'Mithenga bulk request failed.'; return $result; }
    $decoded = json_decode($response, TRUE);
    if ($result['http_code'] >= 200 && $result['http_code'] < 300 && isset($decoded['results'])) { $result['success'] = TRUE; $result['results'] = $decoded['results']; return $result; }
    $result['error'] = !empty($decoded['message']) ? $decoded['message'] : 'Mithenga returned HTTP ' . $result['http_code'] . '.';
    return $result;
}

function mithenga_phone_for_email($email)
{
    $ci =& get_instance();
    $email = strtolower(trim((string) $email));
    if ($email === '' || strpos($email, ',') !== FALSE) return '';
    $row = $ci->db->select('PhoneNumber')->where('LOWER(TRIM(EmailAddress))', $email)->get('employees')->row();
    if ($row && !empty($row->PhoneNumber)) return $row->PhoneNumber;
    $row = $ci->db->select('PhoneNumber')->where('LOWER(TRIM(EmailAddress))', $email)->get('individual_customers')->row();
    if ($row && !empty($row->PhoneNumber)) return $row->PhoneNumber;
    $row = $ci->db->select('phone_number')->where('LOWER(TRIM(contact_email))', $email)->get('corporate_customers')->row();
    return $row && !empty($row->phone_number) ? $row->phone_number : '';
}

function mithenga_text_from_email($subject, $html)
{
    $text = preg_replace('/<\s*br\s*\/?\s*>/i', PHP_EOL, (string) $html);
    $text = preg_replace('/<\/\s*(p|div|h[1-6]|tr|li)\s*>/i', PHP_EOL, $text);
    $text = html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    $text = preg_replace('/[ \t]+/', ' ', $text);
    $text = preg_replace('/\R{3,}/', PHP_EOL . PHP_EOL, $text);
    return '*' . trim((string) $subject) . '*' . PHP_EOL . PHP_EOL . trim($text);
}

function mithenga_reset_signature($employee_id, $reset_code, $expires)
{
    $ci =& get_instance();
    $ci->config->load('mithenga', TRUE);
    $settings = $ci->config->item('mithenga');
    return hash_hmac('sha256', $employee_id . '|' . $reset_code . '|' . $expires, $settings['mithenga_api_key']);
}

function verify_mithenga_reset_signature($employee_id, $reset_code, $expires, $signature)
{
    if ((int) $expires < time() || empty($signature)) return FALSE;
    return hash_equals(mithenga_reset_signature($employee_id, $reset_code, $expires), (string) $signature);
}
