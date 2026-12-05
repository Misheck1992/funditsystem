<?php
defined('BASEPATH') OR exit('No direct script access allowed');
require_once APPPATH . 'libraries/Crm_rule_exception.php';

// Lead documents: validated uploads stored under uploads/crm/<lead reference>/.
class Crm_document_model extends CI_Model
{
    const DOC_TYPES = array(
        'id_front', 'id_back', 'photograph', 'signature',
        'company_certificate', 'proof_physical_address', 'financial_statement', 'tax_id_doc',
        'director_nrc_copies', 'articles_of_association', 'business_profile', 'pacra_printout',
        'id_file',
        'payslip', 'bank_statement', 'business_record', 'collateral_photo', 'other',
    );
    const EXTENSIONS = array('image/jpeg' => 'jpg', 'image/png' => 'png', 'application/pdf' => 'pdf');

    public function __construct()
    {
        parent::__construct();
        $this->config->load('crm');
        $this->load->model('Crm_lead_model');
    }

    protected function move_file($tmp, $dest)
    {
        return move_uploaded_file($tmp, $dest);
    }

    protected function uploads_dir()
    {
        $root = defined('FCPATH') ? FCPATH : dirname(APPPATH) . '/';
        return rtrim(str_replace(chr(92), '/', $root), '/') . '/uploads/';
    }

    public function add($lead_id, $doc_type, array $file, array $opts, $actor_id)
    {
        $actor_id = (int) $actor_id;
        $lead = $this->Crm_lead_model->get($lead_id);
        if (!$lead) throw new Crm_rule_exception('Lead not found.');
        $client_ref = isset($opts['client_ref']) && $opts['client_ref'] !== '' ? $opts['client_ref'] : null;
        if (!in_array($doc_type, self::DOC_TYPES, true)) throw new Crm_rule_exception('Invalid document type.');
        // A retry (same client_ref) returns the document it already stored, even after submit.
        if ($client_ref !== null) {
            $dup = $this->db->select('id,lead_id')->where('client_ref', $client_ref)->get('crm_lead_documents')->row();
            if ($dup) {
                if ((int) $dup->lead_id !== (int) $lead->id) throw new Crm_rule_exception('That client reference is already used.');
                return (int) $dup->id;
            }
        }
        $this->Crm_lead_model->assert_editable($lead);
        $application_id = !empty($opts['application_id']) ? (int) $opts['application_id'] : null;
        $shareholder_id = !empty($opts['shareholder_id']) ? (int) $opts['shareholder_id'] : null;
        if ($application_id !== null && !$this->db->where('id', $application_id)->where('lead_id', (int) $lead->id)->count_all_results('crm_loan_applications')) {
            throw new Crm_rule_exception('The application does not belong to this lead.');
        }
        if ($shareholder_id !== null && !$this->db->where('id', $shareholder_id)->where('lead_id', (int) $lead->id)->count_all_results('crm_lead_shareholders')) {
            throw new Crm_rule_exception('The shareholder does not belong to this lead.');
        }
        $tmp = $file['tmp_name'] ?? '';
        if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || $tmp === '' || !is_file($tmp)) {
            throw new Crm_rule_exception('The file could not be uploaded.');
        }
        $size = filesize($tmp);
        if ($size > (int) $this->config->item('crm_upload_max_kb') * 1024) {
            throw new Crm_rule_exception('The file is larger than ' . (int) $this->config->item('crm_upload_max_kb') . ' KB.');
        }
        $mime = (new finfo(FILEINFO_MIME_TYPE))->file($tmp);
        if (!in_array($mime, (array) $this->config->item('crm_upload_types'), true) || !isset(self::EXTENSIONS[$mime])) {
            throw new Crm_rule_exception('Only JPEG, PNG and PDF files are allowed.');
        }
        $dir = $this->uploads_dir() . 'crm/' . $lead->reference . '/';
        if (!is_dir($dir) && !mkdir($dir, 0755, true) && !is_dir($dir)) throw new Crm_rule_exception('The file could not be stored.');
        $name = $doc_type . '_' . bin2hex(random_bytes(4)) . '.' . self::EXTENSIONS[$mime];
        if (!$this->move_file($tmp, $dir . $name)) throw new Crm_rule_exception('The file could not be stored.');
        try {
            return $this->Crm_lead_model->atomic(function () use ($lead, $doc_type, $name, $file, $mime, $size, $application_id, $shareholder_id, $client_ref, $actor_id) {
                $this->db->insert('crm_lead_documents', array(
                    'lead_id' => (int) $lead->id,
                    'application_id' => $application_id,
                    'shareholder_id' => $shareholder_id,
                    'doc_type' => $doc_type, 'file_path' => 'crm/' . $lead->reference . '/' . $name,
                    'original_name' => isset($file['name']) ? substr(basename($file['name']), 0, 255) : null,
                    'mime' => $mime, 'size' => $size, 'client_ref' => $client_ref,
                    'uploaded_by' => $actor_id, 'created_at' => date('Y-m-d H:i:s'),
                ));
                $id = (int) $this->db->insert_id();
                $this->Crm_lead_model->record_event($lead->id, 'document_added', $actor_id, $lead->status, $lead->status, $doc_type);
                $this->Crm_lead_model->refresh_completeness($lead->id);
                return $id;
            });
        } catch (Throwable $e) {
            @unlink($dir . $name);
            @rmdir($dir);
            throw $e;
        }
    }

    // The stored file of a document on a lead the user may see: [path, mime, name], or null.
    public function file_for($document_id)
    {
        $doc = $this->db->where('id', (int) $document_id)->get('crm_lead_documents')->row();
        if (!$doc || strpos($doc->file_path, '..') !== false) return null;
        if (!$this->Crm_lead_model->get($doc->lead_id)) return null;
        return array('path' => $this->uploads_dir() . $doc->file_path, 'mime' => $doc->mime, 'name' => $doc->original_name ?: basename($doc->file_path));
    }

    public function for_lead($lead_id)
    {
        $lead = $this->Crm_lead_model->get($lead_id);
        if (!$lead) return array();
        return $this->db->where('lead_id', (int) $lead->id)->order_by('id')->get('crm_lead_documents')->result();
    }
}
