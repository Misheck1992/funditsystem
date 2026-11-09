<?php
function log_activity($data){
    $ci =& get_instance();
    $ci->load->database();
    $ci->load->model('Activity_logger_model');
    $ci->load->helper('audit_display');

    if (!isset($data['user_id'])) {
        $data['user_id'] = (int) $ci->session->userdata('user_id');
    }
    if (!isset($data['old_data'])) $data['old_data'] = '{}';
    if (!isset($data['new_data'])) $data['new_data'] = '{}';
    if (!isset($data['system_time'])) $data['system_time'] = date('Y-m-d H:i:s');
    if (empty($data['activity_cate']) && preg_match('/logged in|login/i', (string) ($data['activity'] ?? ''))) {
        $data['activity_cate'] = 'logging';
    }
    if (empty($data['activity_cate'])) $data['activity_cate'] = 'activity';
    $context = array();
    $ip = $ci->input->ip_address();
    if ($ip) $context[] = 'IP: ' . $ip;
    $method = isset($_SERVER['REQUEST_METHOD']) ? $_SERVER['REQUEST_METHOD'] : '';
    $route = $ci->uri->uri_string();
    if ($method !== '' || $route !== '') {
        $context[] = 'Request: ' . trim($method . ' /' . ltrim($route, '/'));
    }
    if (!empty($context)) {
        $data['activity'] = rtrim((string) ($data['activity'] ?? ''), ' .') . ' [' . implode('; ', $context) . ']';
    }

    $actor = $ci->db->select('employees.Firstname, employees.Lastname, roles.RoleName')
        ->from('employees')->join('roles', 'roles.id=employees.Role', 'left')
        ->where('employees.id', (int) $data['user_id'])->get()->row();
    $after = audit_snapshot($data['new_data']);
    if (!is_array($after)) $after = empty($after) ? array() : array('recorded_value'=>$after);
    $after['_audit_context'] = array('actor'=>$actor ? trim($actor->Firstname . ' ' . $actor->Lastname) : null,
        'role'=>$actor ? $actor->RoleName : '', 'ip'=>$ip,
        'request'=>trim($method . ' /' . ltrim($route, '/')), 'timezone'=>date_default_timezone_get(),
        'recorded_at'=>date('Y-m-d H:i:s'));
    $data['old_data'] = json_encode(audit_snapshot($data['old_data']), JSON_INVALID_UTF8_SUBSTITUTE);
    $data['new_data'] = json_encode($after, JSON_INVALID_UTF8_SUBSTITUTE);

    return $ci->db->insert('activity_logger', $data);
}
function log_crud($data){
    $ci =& get_instance();
    $ci->load->database();
    $ci->load->model('Crud_logger_model');
    return $ci->db->insert('crud_logger', $data);
}
function auth_logger($data){
    $ci =& get_instance();
    $ci->load->database();
    return $ci->db->insert('approval_edits', $data);
}
function get_all_table_with_key($table,$field,$key){
    $ci =& get_instance();
    $ci->load->database();
    $sql="SELECT * FROM $table WHERE $field='$key'";
    return $ci->db->query($sql)->result();
}
