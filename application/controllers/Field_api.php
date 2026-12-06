<?php
defined('BASEPATH') OR exit('No direct script access allowed');
require_once APPPATH . 'libraries/Crm_rule_exception.php';
require_once APPPATH . 'libraries/Field_auth_exception.php';
require_once APPPATH . 'libraries/Field_session.php';
require_once APPPATH . 'controllers/Crm_leads.php'; // Crm_leads::PROVINCES, the admin's province list

// JSON API for the Field Officer tablet app. Separate from Api.php, the public website API.
// Every call except sign_in carries "Authorization: Bearer <token>". For that request the officer's
// Field_session replaces the admin session, so the CRM models apply the same scoping, permissions and
// audit as the admin pages. Errors always come back as {"error":{"code","message","details"}}.
class Field_api extends CI_Controller
{
    private $officer = null;

    public function __construct()
    {
        parent::__construct();
        $this->load->model('Field_auth_model');
        $this->load->model('Crm_lead_model');
        $this->load->model('Crm_document_model');
        $this->load->model('Crm_application_model');
        $this->load->model('Crm_workflow_model');
        $this->load->model('Field_sync_model');
        $this->config->load('crm');
    }

    public function sign_in()
    {
        $this->run('post', false, function () {
            $b = $this->body();
            return $this->Field_auth_model->sign_in(
                (string) ($b['username'] ?? ''), (string) ($b['password'] ?? ''),
                (string) ($b['device_id'] ?? ''), (string) ($b['device_name'] ?? '')
            );
        });
    }

    public function sign_out()
    {
        $this->run('post', true, function () {
            $this->Field_auth_model->sign_out($this->bearer());
            return array('ok' => true);
        });
    }

    public function bootstrap()
    {
        $this->run('get', true, function () {
            $time = $this->Field_sync_model->server_time();
            return array(
                'server_time' => $time,
                'lookups' => $this->Field_sync_model->lookups(),
                'leads' => $this->Field_sync_model->leads(),
                'customers' => $this->Field_sync_model->customers(),
                'dashboard' => $this->Field_sync_model->dashboard(),
            );
        });
    }

    public function refresh()
    {
        $this->run('get', true, function () {
            $time = $this->Field_sync_model->server_time();
            return array(
                'server_time' => $time,
                'leads' => $this->Field_sync_model->leads((string) $this->input->get('since')),
                'customers' => $this->Field_sync_model->customers(),
                'dashboard' => $this->Field_sync_model->dashboard(),
                // Every sync brings the current lists, so a new loan product or branch reaches signed-in tablets.
                'lookups' => $this->Field_sync_model->lookups(),
            );
        });
    }

    public function lead_create()
    {
        $this->run('post', true, function () {
            $b = $this->body();
            $id = $this->Crm_lead_model->create_lead(array(
                'customer_type' => (string) ($b['customer_type'] ?? ''), 'source' => 'field_app',
                'client_ref' => $this->client_ref($b['client_ref'] ?? null),
                'branch_id' => isset($b['branch_id']) && $b['branch_id'] !== '' ? (int) $b['branch_id'] : null,
                'device_id' => $this->officer()['session']->userdata('device_id'),
            ), $this->assoc($b['details'] ?? array()), $this->officer_id());
            return array('lead' => $this->lead_json($id));
        });
    }

    public function lead_details($id = 0)
    {
        $this->edit_lead($id, function ($b) use ($id) {
            $this->Crm_lead_model->save_details($id, $this->assoc($b['details'] ?? array()), $this->officer_id());
        });
    }

    public function lead_shareholders($id = 0)
    {
        $this->edit_lead($id, function ($b) use ($id) {
            $this->Crm_lead_model->save_shareholders($id, $this->shareholder_rows($b['rows'] ?? array()), $this->officer_id());
        });
    }

    public function lead_bank($id = 0)
    {
        $this->edit_lead($id, function ($b) use ($id) {
            $this->Crm_lead_model->save_bank_details($id, $this->bank_rows($b['rows'] ?? array()), $this->officer_id());
        });
    }

    public function lead_branch($id = 0)
    {
        $this->edit_lead($id, function ($b) use ($id) {
            $this->Crm_lead_model->set_branch($id, $b['branch_id'] ?? null, $this->officer_id());
        });
    }

    public function lead_location($id = 0)
    {
        $this->run('post', true, function () use ($id) {
            $b = $this->body();
            $this->visible($id);
            $this->Crm_lead_model->set_location($id, $b['latitude'] ?? null, $b['longitude'] ?? null, $this->officer_id());
            return array('lead' => $this->lead_json($id));
        });
    }

    public function application_save($lead_id = 0)
    {
        $this->run('post', true, function () use ($lead_id) {
            $b = $this->body();
            $lead = $this->visible($lead_id);
            $data = $this->assoc($b['data'] ?? array());
            if (array_key_exists('off_taker', $data)) $this->check_off_taker($lead, $data['off_taker']);
            // An off-taker registered on the tablet with this loan is named by that lead's client_ref.
            if (array_key_exists('off_taker_lead_ref', $data)) {
                $ref = trim((string) $data['off_taker_lead_ref']);
                $data['off_taker_lead_id'] = $ref === '' ? null : $this->off_taker_lead_id($ref);
                unset($data['off_taker_lead_ref']);
            }
            $app_id = !empty($b['application_id']) ? (int) $b['application_id'] : null;
            if ($app_id) {
                $base = $this->base($b);
                $this->Crm_lead_model->atomic(function () use ($lead_id, $app_id, $base, $data) {
                    $row = $this->db->query('SELECT updated_at FROM crm_loan_applications WHERE id = ? AND lead_id = ? FOR UPDATE', array($app_id, (int) $lead_id))->row();
                    if (!$row) throw new Field_not_found();
                    if ((string) $row->updated_at !== $base) throw new Field_conflict($this->lead_json($lead_id));
                    $this->Crm_application_model->save_application($lead_id, $data, $app_id, $this->officer_id());
                });
            } else {
                $data['client_ref'] = $this->client_ref($b['client_ref'] ?? null);
                $this->Crm_application_model->save_application($lead_id, $data, null, $this->officer_id());
            }
            return array('lead' => $this->lead_json($lead_id));
        });
    }

    public function application_delete($application_id = 0)
    {
        $this->run('post', true, function () use ($application_id) {
            $lead_id = $this->application_lead($application_id);
            $this->Crm_application_model->delete_application($application_id, $this->officer_id());
            return array('lead' => $this->lead_json($lead_id));
        });
    }

    public function application_statements($application_id = 0)
    {
        $this->run('post', true, function () use ($application_id) {
            $b = $this->body();
            $lead_id = $this->application_lead($application_id);
            $rows = array();
            foreach ((array) ($b['rows'] ?? array()) as $r) {
                $r = (array) $r;
                $row = array();
                foreach (array('month', 'year', 'credit', 'debit') as $k) $row[$k] = trim((string) ($r[$k] ?? ''));
                if (implode('', $row) !== '') $rows[] = $row;
            }
            $this->Crm_application_model->save_statements($application_id, $rows, $this->officer_id());
            return array('lead' => $this->lead_json($lead_id));
        });
    }

    // Multipart: file, doc_type, client_ref, application_id?, shareholder_id?
    public function document_upload($lead_id = 0)
    {
        $this->run('post', true, function () use ($lead_id) {
            $this->visible($lead_id);
            $opts = array('client_ref' => $this->client_ref($this->input->post('client_ref')));
            foreach (array('application_id', 'shareholder_id') as $k) {
                if ((string) $this->input->post($k) !== '') $opts[$k] = (int) $this->input->post($k);
            }
            $this->Crm_document_model->add($lead_id, (string) $this->input->post('doc_type'), $_FILES['file'] ?? array(), $opts, $this->officer_id());
            return array('lead' => $this->lead_json($lead_id));
        });
    }

    public function lead_submit($id = 0)
    {
        $this->run('post', true, function () use ($id) {
            $lead = $this->visible($id);
            // A resend after a lost reply may find the lead already submitted, or even decided
            // (approved/rejected): report it as it is, so the tablet's queue does not stick on it.
            if (in_array($lead->status, array('draft', 'sent_back'), true)) $this->Crm_workflow_model->submit($id, $this->officer_id(), 'officer');
            return array('lead' => $this->lead_json($id));
        });
    }

    public function repeat_loan()
    {
        $this->run('post', true, function () {
            $b = $this->body();
            $ref = $this->client_ref($b['client_ref'] ?? null);
            $dup = $this->db->select('id')->where('client_ref', $ref)->get('crm_leads')->row();
            if ($dup) {
                $this->visible($dup->id);
                return array('lead' => $this->lead_json($dup->id));
            }
            $id = $this->Crm_application_model->existing_customer_lead(
                (string) ($b['customer_type'] ?? ''), (int) ($b['customer_id'] ?? 0),
                array('source' => 'field_app', 'client_ref' => $ref, 'device_id' => $this->officer()['session']->userdata('device_id')),
                $this->officer_id()
            );
            return array('lead' => $this->lead_json($id));
        });
    }

    // Streams one of the officer's documents; never a redirect to the public uploads folder.
    public function document($document_id = 0)
    {
        $file = null;
        $this->run('get', true, function () use ($document_id, &$file) {
            $file = $this->Crm_document_model->file_for($document_id);
            if (!$file || !is_file($file['path'])) throw new Field_not_found();
            return null;
        });
        if ($file && is_file($file['path'])) $this->send_file($file['path'], $file['mime'], $file['name']);
    }

    // Edits that carry base_updated_at: refused with 409 and the server copy if the lead changed since.
    private function edit_lead($id, callable $save)
    {
        $this->run('post', true, function () use ($id, $save) {
            $b = $this->body();
            $base = $this->base($b);
            $this->visible($id);
            $this->Crm_lead_model->atomic(function () use ($id, $base, $save, $b) {
                $row = $this->db->query('SELECT updated_at FROM crm_leads WHERE id = ? FOR UPDATE', array((int) $id))->row();
                if ((string) $row->updated_at !== $base) throw new Field_conflict($this->lead_json($id));
                $save($b);
            });
            return array('lead' => $this->lead_json($id));
        });
    }

    // As the admin's loan form: an off-taker belongs on a business loan only. In the field app it must
    // also be an approved off-taker the officer registered, never one picked from the whole company's list.
    private function check_off_taker($lead, $off_taker)
    {
        $value = trim((string) $off_taker);
        if ($value === '') return;
        if ($lead->customer_type !== 'business') throw new Crm_rule_exception('An off-taker applies to business loans only.');
        // As the admin loan form: any approved off-taker.
        $ok = ctype_digit($value) && $this->db->where(array('id' => (int) $value, 'category' => 'off_taker', 'approval_status' => 'Approved'))
            ->count_all_results('corporate_customers') === 1;
        if (!$ok) throw new Crm_rule_exception('Choose an approved off-taker from the list.');
    }

    private function off_taker_lead_id($client_ref)
    {
        $row = $this->db->select('id')->where('client_ref', $client_ref)->get('crm_leads')->row();
        if (!$row) throw new Crm_rule_exception('The off-taker registration has not reached Fundit yet. It is sent first; try again.');
        return (int) $row->id;
    }

    private function visible($lead_id)
    {
        $lead = $this->Crm_lead_model->get((int) $lead_id);
        if (!$lead || $lead->status === 'deleted') throw new Field_not_found();
        return $lead;
    }

    private function application_lead($application_id)
    {
        $app = $this->db->select('lead_id')->where('id', (int) $application_id)->get('crm_loan_applications')->row();
        if (!$app) throw new Field_not_found();
        $this->visible($app->lead_id);
        return (int) $app->lead_id;
    }

    private function lead_json($id)
    {
        return $this->Field_sync_model->lead_json($id);
    }

    private function base(array $b)
    {
        $base = (string) ($b['base_updated_at'] ?? '');
        if ($base === '') throw new Crm_rule_exception('base_updated_at is required for an edit.');
        return $base;
    }

    private function client_ref($ref)
    {
        $ref = is_string($ref) ? trim($ref) : '';
        if ($ref === '' || strlen($ref) > 64) throw new Crm_rule_exception('A client reference (1 to 64 characters) is required.');
        return $ref;
    }

    private function assoc($v)
    {
        return is_array($v) ? $v : array();
    }

    // Same row rules as the admin Leads page (Crm_leads::bank_rows): trimmed, empty rows dropped, province checked.
    private function bank_rows($rows)
    {
        $out = array();
        foreach ((array) $rows as $r) {
            $r = (array) $r;
            $row = array();
            foreach (array('account_name', 'account_number', 'bank_name', 'bank_branch') as $k) $row[$k] = trim((string) ($r[$k] ?? ''));
            if (implode('', $row) === '') continue;
            if ($row['bank_branch'] !== '' && !isset(Crm_leads::PROVINCES[$row['bank_branch']])) throw new Crm_rule_exception('Choose a valid province for every bank account.');
            $out[] = $row;
        }
        return $out;
    }

    // Same row rules as the admin Leads page (Crm_leads::shareholder_rows), keyed by id.
    private function shareholder_rows($rows)
    {
        $fields = array('title', 'first_name', 'last_name', 'gender', 'nationality', 'phone_number', 'email_address', 'full_address', 'idtype', 'idnumber', 'percentage_value');
        $allowed = (array) $this->config->item('crm_enums')['shareholder_gender'];
        $out = array();
        foreach ((array) $rows as $r) {
            $r = (array) $r;
            $row = array('id' => trim((string) ($r['id'] ?? '')));
            $filled = false;
            foreach ($fields as $f) {
                $row[$f] = trim((string) ($r[$f] ?? ''));
                if ($row[$f] !== '') $filled = true;
            }
            if (!$filled) continue;
            if (!in_array($row['gender'], $allowed, true)) throw new Crm_rule_exception('Choose the gender of every shareholder.');
            $out[] = $row;
        }
        return $out;
    }

    // Runs one API call: method check, authentication, then $work; maps every failure to the error body.
    protected function run($http, $authenticated, callable $work)
    {
        try {
            if (strtolower((string) $this->input->method()) !== $http) {
                $this->fail('method_not_allowed', 'Use ' . strtoupper($http) . ' for this call.', 405);
                return;
            }
            if ($authenticated) $this->officer();
            $result = $work();
            if ($result !== null) $this->emit(200, $result);
        } catch (Field_auth_exception $e) {
            $status = $e->error_code === 'not_allowed' ? 403 : 401;
            $this->fail($e->error_code, $e->getMessage(), $status);
        } catch (Field_conflict $e) {
            $this->fail('conflict', $e->getMessage(), 409, array('server' => $e->server));
        } catch (Field_not_found $e) {
            $this->fail('not_found', $e->getMessage(), 404);
        } catch (Crm_rule_exception $e) {
            if (in_array($e->getMessage(), array('Lead not found.', 'Application not found.', 'The selected existing customer was not found.'), true)) {
                $this->fail('not_found', 'Not found.', 404);
            } else {
                $this->fail('rule', $e->getMessage(), 422, $e->details ?? null);
            }
        } catch (Throwable $e) {
            log_message('error', 'Field API: ' . get_class($e) . ': ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine());
            $this->fail('server_error', 'Something went wrong on the server. Nothing was changed.', 500);
        }
    }

    // Authenticates the bearer token and makes the officer's session the one every model reads.
    protected function officer()
    {
        if ($this->officer === null) {
            $auth = $this->Field_auth_model->authenticate($this->bearer());
            $ci =& get_instance();
            $ci->session = $auth['session'];
            $this->officer = $auth;
        }
        return $this->officer;
    }

    protected function officer_id()
    {
        return (int) $this->officer()['session']->userdata('user_id');
    }

    protected function bearer()
    {
        $h = $_SERVER['HTTP_AUTHORIZATION'] ?? ($_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '');
        if ($h === '' && function_exists('getallheaders')) {
            foreach (getallheaders() as $k => $v) if (strcasecmp($k, 'Authorization') === 0) $h = $v;
        }
        return preg_match('/^Bearer\s+(\S+)$/i', trim((string) $h), $m) ? $m[1] : '';
    }

    protected function body()
    {
        $data = json_decode((string) $this->raw_body(), true);
        return is_array($data) ? $data : array();
    }

    protected function raw_body()
    {
        return file_get_contents('php://input');
    }

    protected function fail($code, $message, $status, $details = null)
    {
        $this->emit($status, array('error' => array('code' => $code, 'message' => $message, 'details' => $details)));
    }

    protected function send_file($path, $mime, $name)
    {
        http_response_code(200);
        header('Content-Type: ' . ($mime ?: 'application/octet-stream'));
        header('Content-Length: ' . filesize($path));
        header('Content-Disposition: inline; filename="' . str_replace(array('"', "\r", "\n"), '', (string) $name) . '"');
        header('Cache-Control: private, no-store');
        readfile($path);
    }

    protected function emit($status, $payload)
    {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        echo json_encode($payload);
    }
}

// The record changed on the server since the tablet last saw it (HTTP 409); carries the server's copy.
class Field_conflict extends RuntimeException
{
    public $server;

    public function __construct($server)
    {
        parent::__construct('This record was changed elsewhere since you opened it.');
        $this->server = $server;
    }
}

class Field_not_found extends RuntimeException
{
    public function __construct()
    {
        parent::__construct('Not found.');
    }
}
