<?php
defined('BASEPATH') OR exit('No direct script access allowed');
require_once APPPATH . 'libraries/Crm_rule_exception.php';
require_once APPPATH . 'libraries/Field_auth_exception.php';
require_once APPPATH . 'libraries/Field_session.php';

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
        $this->load->model('Field_sync_model');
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
            );
        });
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
            $this->emit(200, $work());
        } catch (Field_auth_exception $e) {
            $status = $e->error_code === 'not_allowed' ? 403 : 401;
            $this->fail($e->error_code, $e->getMessage(), $status);
        } catch (Field_conflict $e) {
            $this->fail('conflict', $e->getMessage(), 409, array('server' => $e->server));
        } catch (Field_not_found $e) {
            $this->fail('not_found', $e->getMessage(), 404);
        } catch (Crm_rule_exception $e) {
            if ($e->getMessage() === 'Lead not found.') {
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
