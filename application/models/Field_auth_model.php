<?php
defined('BASEPATH') OR exit('No direct script access allowed');

// Tablet sign-ins for the Field API. The password check is the admin's own
// (User_access_model::login_user: AccessCode, sha1, AUTHORIZED); any role with Crm_leads/edit (Sales Agent, admin, ...)
// may use a tablet, and that is re-checked on every request. Tokens are 32 random bytes; only their
// sha256 is stored. A token lives 7 days from its last use.
class Field_auth_model extends CI_Model
{
    const TTL = 604800; // 7 days

    public function sign_in($username, $password, $device_id, $device_name)
    {
        $device_id = trim((string) $device_id);
        if ($device_id === '' || strlen($device_id) > 100) {
            throw new Field_auth_exception('invalid_credentials', 'This tablet could not be identified.');
        }
        $user = $this->db->select('user_access.Employee, employees.Firstname, employees.Lastname, employees.Branch')
            ->from('user_access')
            ->join('employees', 'employees.id=user_access.Employee')
            ->join('roles', 'roles.id=employees.Role')
            ->where('user_access.AccessCode', (string) $username)
            ->where('user_access.Password', sha1((string) $password))
            ->where('user_access.Status', 'AUTHORIZED')
            ->get()->row();
        if (!$user) throw new Field_auth_exception('invalid_credentials', 'Wrong username or password.');
        $employee_id = (int) $user->Employee;
        $this->assert_allowed($employee_id, $device_id);

        $token = bin2hex(random_bytes(32));
        $now = date('Y-m-d H:i:s');
        $row = array(
            'token_hash' => hash('sha256', $token), 'device_name' => substr((string) $device_name, 0, 100),
            'created_at' => $now, 'last_seen_at' => $now, 'expires_at' => $this->expiry(),
            'revoked_at' => null, 'revoked_by' => null,
        );
        $existing = $this->db->select('id')->where('user_id', $employee_id)->where('device_id', $device_id)
            ->get('crm_field_devices')->row();
        if ($existing) {
            $this->db->where('id', $existing->id)->update('crm_field_devices', $row);
        } else {
            $this->db->insert('crm_field_devices', $row + array('user_id' => $employee_id, 'device_id' => $device_id));
        }
        return array(
            'token' => $token,
            'expires_at' => $row['expires_at'],
            'officer' => array(
                'id' => $employee_id,
                'name' => trim($user->Firstname . ' ' . $user->Lastname),
                'branch_id' => $user->Branch === null ? null : (int) $user->Branch,
            ),
        );
    }

    // Returns ['user' => employee row, 'device' => device row, 'session' => Field_session] and slides the expiry.
    public function authenticate($bearer)
    {
        $bearer = (string) $bearer;
        if (!preg_match('/^[0-9a-f]{64}$/', $bearer)) throw new Field_auth_exception('invalid_credentials', 'Please sign in.');
        $device = $this->db->where('token_hash', hash('sha256', $bearer))->get('crm_field_devices')->row();
        if (!$device) throw new Field_auth_exception('invalid_credentials', 'Please sign in.');
        if ($device->revoked_at !== null) throw new Field_auth_exception('revoked', 'This tablet was signed out. Please sign in again.');
        if (strtotime($device->expires_at) < time()) throw new Field_auth_exception('expired', 'Your sign-in ran out. Please sign in again.');

        $user = $this->db->select('employees.*')->from('user_access')
            ->join('employees', 'employees.id=user_access.Employee')
            ->where('user_access.Employee', (int) $device->user_id)
            ->where('user_access.Status', 'AUTHORIZED')->get()->row();
        if (!$user) throw new Field_auth_exception('not_allowed', 'Your account cannot use the field app.');
        $session = $this->assert_allowed((int) $device->user_id, $device->device_id);

        $now = date('Y-m-d H:i:s');
        $this->db->where('id', $device->id)->update('crm_field_devices', array('last_seen_at' => $now, 'expires_at' => $this->expiry()));
        return array('user' => $user, 'device' => $device, 'session' => $session);
    }

    public function sign_out($bearer)
    {
        $this->db->where('token_hash', hash('sha256', (string) $bearer))->where('revoked_at IS NULL', null, false)
            ->update('crm_field_devices', array('revoked_at' => date('Y-m-d H:i:s'), 'revoked_by' => null));
    }

    public function revoke($device_row_id, $by)
    {
        $this->db->where('id', (int) $device_row_id)->where('revoked_at IS NULL', null, false)
            ->update('crm_field_devices', array('revoked_at' => date('Y-m-d H:i:s'), 'revoked_by' => (int) $by));
    }

    public function revoke_all($user_id, $by)
    {
        $this->db->where('user_id', (int) $user_id)->where('revoked_at IS NULL', null, false)
            ->update('crm_field_devices', array('revoked_at' => date('Y-m-d H:i:s'), 'revoked_by' => (int) $by));
    }

    public function devices(array $filters)
    {
        $this->db->select("d.id, d.user_id, d.device_id, d.device_name, d.created_at, d.last_seen_at, d.expires_at, d.revoked_at,
            CONCAT_WS(' ', e.Firstname, e.Lastname) AS officer_name", false)
            ->from('crm_field_devices d')->join('employees e', 'e.id=d.user_id', 'left');
        if (!empty($filters['user_id'])) $this->db->where('d.user_id', (int) $filters['user_id']);
        return $this->db->order_by('d.last_seen_at', 'DESC')->order_by('d.id', 'DESC')->get()->result();
    }

    // The session a tablet request runs under: what the admin login would set, plus the actor type.
    public function session_for($employee_id, $device_id)
    {
        $e = $this->db->select('employees.id, employees.Firstname, employees.Lastname, employees.Role, roles.RoleName, user_access.AccessCode')
            ->from('employees')->join('roles', 'roles.id=employees.Role', 'left')
            ->join('user_access', 'user_access.Employee=employees.id', 'left')
            ->where('employees.id', (int) $employee_id)->get()->row();
        $this->load->model('Access_model');
        $access = $e ? $this->Access_model->get_all_acces($e->Role) : array();
        return new Field_session(array(
            'user_id' => (int) $employee_id, 'role' => $e ? $e->Role : null, 'access' => $access,
            'username' => $e ? $e->AccessCode : null, 'Firstname' => $e ? $e->Firstname : null,
            'Lastname' => $e ? $e->Lastname : null, 'RoleName' => $e ? $e->RoleName : null,
            'actor_type' => 'officer', 'device_id' => (string) $device_id,
        ));
    }

    // Runs the permission check as the officer, then puts back whatever session was there. Any role with
    // access to CRM leads (Crm_leads/edit) may use the app: Sales Agents, and admins or other staff too.
    private function assert_allowed($employee_id, $device_id)
    {
        $session = $this->session_for($employee_id, $device_id);
        $ci =& get_instance();
        $previous = $ci->session ?? null;
        $ci->session = $session;
        try {
            $ok = has_access('Crm_leads/edit');
        } finally {
            $ci->session = $previous;
        }
        if (!$ok) throw new Field_auth_exception('not_allowed', 'Your role needs access to CRM leads (Crm_leads/edit) to use the field app. Ask an administrator to grant it in Access.');
        return $session;
    }

    private function expiry()
    {
        return date('Y-m-d H:i:s', time() + self::TTL);
    }
}
