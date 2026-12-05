<?php
defined('BASEPATH') OR exit('No direct script access allowed');
require_once APPPATH . 'libraries/Field_session.php';
require_once APPPATH . 'libraries/Field_auth_exception.php';
require_once APPPATH . 'helpers/crm_helper.php';

// "Field tablets": who is signed in to the field app on which tablet, and remote sign-out of a lost one.
// A signed-out tablet is refused at its next request and wipes its own data.
class Crm_field_devices extends CI_Controller
{
    public function __construct()
    {
        parent::__construct();
        if (!$this->session->userdata('user_id')) { show_error('Please sign in.', 403); return; }
        $this->load->model('Field_auth_model');
    }

    public function index()
    {
        $this->require_access('index');
        $this->page('crm/field_devices', array(
            'devices' => $this->Field_auth_model->devices(array()),
            'can_revoke' => has_access('Crm_field_devices/revoke'),
        ));
    }

    // POST device_id (one tablet) or user_id (every tablet of that officer).
    public function revoke()
    {
        $this->require_access('revoke');
        if (strtolower((string) $this->input->method()) !== 'post') redirect('Crm_field_devices');
        $by = (int) $this->session->userdata('user_id');
        $device = (int) $this->input->post('device_id');
        $user = (int) $this->input->post('user_id');
        if ($device > 0) {
            $this->Field_auth_model->revoke($device, $by);
            $this->session->set_flashdata('success', crm_flash_text('The tablet was signed out. It will clear its data the next time it connects.'));
        } elseif ($user > 0) {
            $this->Field_auth_model->revoke_all($user, $by);
            $this->session->set_flashdata('success', crm_flash_text("All of this officer's tablets were signed out."));
        } else {
            $this->session->set_flashdata('error', crm_flash_text('Choose a tablet to sign out.'));
        }
        redirect('Crm_field_devices');
    }

    private function require_access($action)
    {
        if (!has_access('Crm_field_devices/' . $action)) {
            show_error('You do not have permission to ' . ($action === 'index' ? 'view field tablets' : 'sign out field tablets') . '.', 403);
        }
    }

    private function page($view, array $data)
    {
        $row = $this->db->select('id')->where('label', 'CRM')->where('menu_type_id', 1)->get('menu')->row();
        $this->load->view('admin/header', array('toggles' => $row ? (int) $row->id : ''));
        $this->load->view($view, $data);
        $this->load->view('admin/footer');
    }
}
