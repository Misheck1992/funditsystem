<?php
defined('BASEPATH') OR exit('No direct script access allowed');

class Loan_deletion_model extends CI_Model
{
    public function eligible_sql($alias = 'loan')
    {
        // disbursed_date defaults to CURRENT_TIMESTAMP on creation, so it cannot
        // establish that funds were released. Use status, flag and amount instead.
        return "UPPER($alias.loan_status) IN ('CREATED','INITIATED','RECOMMENDED','APPROVED_FIRST','APPROVED_SECOND','APPROVED','CLIENT_SIGNED','REJECTED')
            AND LOWER(COALESCE(TRIM($alias.disbursed),'no')) IN ('no','')
            AND COALESCE($alias.disbursed_amount,0)=0";
    }

    public function candidates()
    {
        return $this->db->query("SELECT loan.*, p.product_name,
            CASE WHEN loan.customer_type='individual' THEN CONCAT_WS(' ',ic.Firstname,ic.Lastname)
                 WHEN loan.customer_type IN ('institution','corporate') THEN cc.EntityName ELSE g.group_name END AS customer_name
            FROM loan LEFT JOIN loan_products p ON p.loan_product_id=loan.loan_product
            LEFT JOIN individual_customers ic ON ic.id=loan.loan_customer AND loan.customer_type='individual'
            LEFT JOIN corporate_customers cc ON cc.id=loan.loan_customer AND loan.customer_type IN ('institution','corporate')
            LEFT JOIN `groups` g ON g.group_id=loan.loan_customer AND loan.customer_type='group'
            WHERE " . $this->eligible_sql() . ' ORDER BY loan.loan_id DESC')->result();
    }

    public function soft_delete($id, $reason)
    {
        $this->load->helper('logger');
        $this->db->trans_begin();
        $before = $this->db->query('SELECT * FROM loan WHERE loan_id=? FOR UPDATE', array((int)$id))->row();
        if (!$before) { $this->db->trans_rollback(); return false; }
        $this->db->where('loan_id',(int)$id)->where($this->eligible_sql(), null, false)->where('loan.loan_status !=', 'DELETED')->update('loan', array('loan_status'=>'DELETED'));
        if ($this->db->affected_rows() !== 1) { $this->db->trans_rollback(); return false; }
        $snapshot = array('loan_id'=>$before->loan_id,'loan_number'=>$before->loan_number,'customer_id'=>$before->loan_customer,
            'customer_type'=>$before->customer_type,'principal'=>$before->loan_principal,'loan_status'=>$before->loan_status);
        $after=$snapshot; $after['loan_status']='DELETED'; $after['reason']=$reason;
        $logged=log_activity(array('user_id'=>$this->session->userdata('user_id'), 'activity_cate'=>'deletion',
            'activity'=>'Deleted undisbursed loan ' . $before->loan_number . ' (#' . $before->loan_id . '). Reason: ' . $reason,
            'old_data'=>json_encode($snapshot, JSON_INVALID_UTF8_SUBSTITUTE),'new_data'=>json_encode($after, JSON_INVALID_UTF8_SUBSTITUTE)));
        if (!$logged || !$this->db->trans_status()) { $this->db->trans_rollback(); return false; }
        $this->db->trans_commit();
        return true;
    }
}
