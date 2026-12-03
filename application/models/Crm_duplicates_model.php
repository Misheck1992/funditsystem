<?php
defined('BASEPATH') OR exit('No direct script access allowed');

// Duplicate detection for a lead. Read-only against the live customer tables.
// Live columns are not normalised, so SQL only narrows (a superset), PHP decides.
class Crm_duplicates_model extends CI_Model
{
    const OPEN = array('draft', 'submitted', 'sent_back');
    const MIN_ID_LENGTH = 4;
    const PHONE_LENGTH = 9;

    public function normalise_phone($phone)
    {
        $d = preg_replace('/\D+/', '', (string) $phone);
        if (strpos($d, '260') === 0) $d = substr($d, 3);
        if (strpos($d, '0') === 0) $d = substr($d, 1);
        return substr($d, -self::PHONE_LENGTH);
    }

    public function normalise_id($id)
    {
        return preg_replace('/[^A-Z0-9]/', '', strtoupper((string) $id));
    }

    private function normalise_email($email)
    {
        $e = strtolower(trim((string) $email));
        return strlen($e) >= 5 && strpos($e, '@') !== false ? $e : '';
    }

    // One check: label, qualified column, kind (id|phone|email), normalised value ('' = unusable).
    private function check($label, $col, $kind, $raw)
    {
        $val = $kind === 'id' ? $this->normalise_id($raw) : ($kind === 'phone' ? $this->normalise_phone($raw) : $this->normalise_email($raw));
        if ($kind === 'id' && strlen($val) < self::MIN_ID_LENGTH) $val = '';
        if ($kind === 'phone' && strlen($val) < self::PHONE_LENGTH) $val = '';
        return array('label' => $label, 'col' => $col, 'kind' => $kind, 'val' => $val);
    }

    private function usable(array $checks)
    {
        return array_values(array_filter($checks, function ($c) { return $c['val'] !== ''; }));
    }

    // OR-group that narrows a query to a superset of the rows that could match.
    private function narrow(array $checks)
    {
        $this->db->group_start();
        foreach ($checks as $c) {
            if ($c['kind'] === 'email') {
                $this->db->or_where('LOWER(TRIM(' . $c['col'] . ')) =', $c['val']);
            } else {
                $needle = $c['kind'] === 'phone' ? substr($c['val'], -6) : $c['val'];
                $this->db->or_where($c['col'] . ' LIKE', '%' . implode('%', str_split($needle)) . '%');
            }
        }
        $this->db->group_end();
    }

    // Labels of the checks this row really satisfies, comparing normalised values.
    private function matched($row, array $checks)
    {
        $hit = array();
        foreach ($checks as $c) {
            $field = substr($c['col'], strrpos($c['col'], '.') + 1);
            $raw = isset($row->$field) ? $row->$field : '';
            $val = $c['kind'] === 'id' ? $this->normalise_id($raw) : ($c['kind'] === 'phone' ? $this->normalise_phone($raw) : $this->normalise_email($raw));
            if ($val !== '' && $val === $c['val']) $hit[$c['label']] = true;
        }
        return array_keys($hit);
    }

    private function empty_result()
    {
        return array('blocking' => array(), 'warnings' => array(), 'open_leads' => array());
    }

    public function find($lead_id)
    {
        $result = $this->empty_result();
        $lead = $this->db->where('id', (int) $lead_id)->get('crm_leads')->row();
        if (!$lead || $lead->applicant_kind === 'existing') return $result;
        $business = $lead->customer_type === 'business';
        $d = $this->db->where('lead_id', $lead->id)->get($business ? 'crm_lead_businesses' : 'crm_lead_individuals')->row();
        if (!$d) return $result;

        if ($business) {
            $ids = array(
                $this->check('RegistrationNumber', 'c.RegistrationNumber', 'id', $d->RegistrationNumber),
                $this->check('TaxIdentificationNumber', 'c.TaxIdentificationNumber', 'id', $d->TaxIdentificationNumber),
            );
            $contact = array(
                $this->check('phone', '%s.phone_number', 'phone', $d->phone_number),
                $this->check('email', '%s.contact_email', 'email', $d->contact_email),
            );
        } else {
            $ids = array($this->check('IDNumber', 'p.IDNumber', 'id', $d->IDNumber));
            $contact = array(
                $this->check('phone', '%s.PhoneNumber', 'phone', $d->PhoneNumber),
                $this->check('email', '%s.EmailAddress', 'email', $d->EmailAddress),
            );
        }
        $ids = $this->usable($ids);
        $contact = $this->usable($contact);

        $blocked = array();
        if ($ids) $blocked = $this->live_blocking($business, $ids, $result);
        if ($contact) $this->live_warnings($contact, $blocked, $result);
        $this->open_leads($lead, $business, $ids, $contact, $result);
        return $result;
    }

    private function live_blocking($business, array $checks, array &$result)
    {
        $seen = array();
        if ($business) {
            $this->db->from('corporate_customers c');
            $this->narrow($checks);
            foreach ($this->db->get()->result() as $row) {
                $hit = $this->matched($row, $checks);
                if ($hit && !isset($seen['business:' . $row->id])) {
                    $seen['business:' . $row->id] = true;
                    $result['blocking'][] = $this->customer('business', $row->id, $row->EntityName, $hit, $row->approval_status);
                }
            }
        } else {
            $this->db->select('c.id, c.Firstname, c.Middlename, c.Lastname, c.approval_status, p.IDNumber')
                ->from('individual_customers c')->join('proofofidentity p', 'p.ClientId = c.ClientId');
            $this->narrow($checks);
            foreach ($this->db->get()->result() as $row) {
                $hit = $this->matched($row, $checks);
                if ($hit && !isset($seen['individual:' . $row->id])) {
                    $seen['individual:' . $row->id] = true;
                    $result['blocking'][] = $this->customer('individual', $row->id, $this->full_name($row), $hit, $row->approval_status);
                }
            }
        }
        return $seen;
    }

    private function live_warnings(array $contact, array $blocked, array &$result)
    {
        $tables = array(
            'individual' => array('individual_customers', array('phone' => 'PhoneNumber', 'email' => 'EmailAddress')),
            'business' => array('corporate_customers', array('phone' => 'phone_number', 'email' => 'contact_email')),
        );
        foreach ($tables as $type => $spec) {
            $checks = array();
            foreach ($contact as $c) {
                $c['col'] = 'c.' . $spec[1][$c['label']];
                $checks[] = $c;
            }
            $this->db->select('c.*')->from($spec[0] . ' c');
            $this->narrow($checks);
            foreach ($this->db->get()->result() as $row) {
                $hit = $this->matched($row, $checks);
                if (!$hit || isset($blocked[$type . ':' . $row->id])) continue;
                $name = $type === 'business' ? $row->EntityName : $this->full_name($row);
                $result['warnings'][] = $this->customer($type, $row->id, $name, $hit, $row->approval_status);
            }
        }
    }

    private function open_leads($lead, $business, array $ids, array $contact, array &$result)
    {
        $tables = array(
            'crm_lead_individuals' => array('IDNumber' => 'IDNumber', 'phone' => 'PhoneNumber', 'email' => 'EmailAddress'),
            'crm_lead_businesses' => array('RegistrationNumber' => 'RegistrationNumber', 'TaxIdentificationNumber' => 'TaxIdentificationNumber', 'phone' => 'phone_number', 'email' => 'contact_email'),
        );
        $found = array();
        foreach ($tables as $table => $cols) {
            $checks = array();
            foreach (array_merge($ids, $contact) as $c) {
                if (!isset($cols[$c['label']])) continue;
                $c['col'] = 'd.' . $cols[$c['label']];
                $checks[] = $c;
            }
            if (!$checks) continue;
            $this->db->select('d.*, l.id AS lead_pk, l.reference AS lead_reference')
                ->from($table . ' d')->join('crm_leads l', 'l.id = d.lead_id')
                ->where('l.id !=', (int) $lead->id)->where_in('l.status', self::OPEN);
            $this->narrow($checks);
            foreach ($this->db->get()->result() as $row) {
                $hit = $this->matched($row, $checks);
                if (!$hit || isset($found[$row->lead_pk])) continue;
                $found[$row->lead_pk] = true;
                $name = $table === 'crm_lead_businesses' ? $row->EntityName : $this->full_name($row);
                $result['open_leads'][] = (object) array(
                    'lead_id' => (int) $row->lead_pk, 'reference' => $row->lead_reference,
                    'name' => $name, 'match_on' => implode(', ', $hit),
                );
            }
        }
    }

    private function full_name($row)
    {
        return trim(preg_replace('/\s+/', ' ', ($row->Firstname ?? '') . ' ' . ($row->Middlename ?? '') . ' ' . ($row->Lastname ?? '')));
    }

    private function customer($type, $id, $name, array $hit, $status)
    {
        return (object) array('customer_type' => $type, 'customer_id' => (int) $id, 'name' => $name,
            'match_on' => implode(', ', $hit), 'approval_status' => $status);
    }

    // Stores the flags on the lead; runs inside the caller's transaction.
    public function refresh($lead_id)
    {
        $result = $this->find($lead_id);
        $this->db->where('id', (int) $lead_id)->update('crm_leads', array('duplicate_flags' => json_encode($result)));
        return $result;
    }
}
