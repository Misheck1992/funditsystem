<?php
defined('BASEPATH') OR exit('No direct script access allowed');

function audit_safe_data($value)
{
    if (is_object($value)) $value = (array) $value;
    if (!is_array($value)) return $value;
    foreach ($value as $key => $item) {
        $value[$key] = preg_match('/password|passwd|secret|token|authorization|cookie|pin_code/i', (string) $key)
            ? '[redacted]' : audit_safe_data($item);
    }
    return $value;
}

function audit_snapshot($value)
{
    if (is_string($value)) {
        $decoded = json_decode($value, true);
        if (json_last_error() === JSON_ERROR_NONE) $value = $decoded;
    }
    return audit_safe_data($value);
}

function audit_event($row)
{
    $before = audit_snapshot($row->old_data ?? null);
    $after = audit_snapshot($row->new_data ?? null);
    $context = is_array($after) ? ($after['_audit_context'] ?? array()) : array();
    if (is_array($after)) unset($after['_audit_context']);
    $description = trim((string) ($row->activity ?? ''));
    $ip = $context['ip'] ?? '';
    $request = $context['request'] ?? '';
    if (preg_match('/\s*\[IP: ([^;\]]+)(?:; Request: ([^\]]+))?\]\s*$/', $description, $match)) {
        $ip = $ip ?: $match[1];
        $request = $request ?: ($match[2] ?? '');
        $description = trim(substr($description, 0, -strlen($match[0])));
    }
    $category = trim((string) ($row->activity_cate ?? ''));
    if ($category === '' && preg_match('/logged in|login/i', $description)) $category = 'logging';
    $labels = array('logging'=>'Sign in', 'adding'=>'Create', 'updating'=>'Update', 'deletion'=>'Delete',
        'loan_recomendation'=>'Loan recommendation', 'customer_approval'=>'Customer approval');
    $changes = array();
    if (is_array($before) && is_array($after)) {
        foreach (array_unique(array_merge(array_keys($before), array_keys($after))) as $key) {
            if (($before[$key] ?? null) !== ($after[$key] ?? null)) {
                $changes[] = array('field'=>ucwords(str_replace('_', ' ', $key)),
                    'before'=>$before[$key] ?? null, 'after'=>$after[$key] ?? null);
            }
        }
    }
    return array('actor'=>$context['actor'] ?? ($row->actor_name ?? 'Unknown actor'),
        'role'=>$context['role'] ?? '', 'category'=>$labels[$category] ?? ($category ? ucwords(str_replace('_', ' ', $category)) : 'Uncategorized'),
        'description'=>$description ?: 'No description recorded', 'ip'=>$ip, 'request'=>$request,
        'recorded_at'=>$context['recorded_at'] ?? ($row->server_time ?? ''), 'system_time'=>$row->system_time ?? '',
        'timezone'=>$context['timezone'] ?? '', 'before'=>$before, 'after'=>$after, 'changes'=>$changes);
}
