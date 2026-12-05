<?php
defined('BASEPATH') OR exit('No direct script access allowed');
class Login_otp_model extends CI_Model
{
    protected function now() { return time(); }

    public function issue($account, $secret, $code)
    {
        $now=$this->now(); $employee=(int)$account['Employee'];
        $this->db->trans_begin();
        // Serialize issuance and verification per account across browser sessions.
        $lock=$this->db->query('SELECT Employee FROM user_access WHERE Employee=? FOR UPDATE',array($employee))->row();
        if (!$lock) { $this->db->trans_rollback(); return array('ok'=>false,'message'=>'Account unavailable.'); }
        $recent=$this->db->query('SELECT COUNT(*) AS sent, MAX(issued_at) AS last_sent, COALESCE(SUM(attempts),0) AS attempts FROM auth_login_otps WHERE employee_id=? AND issued_at>=?',array($employee,$now-900))->row();
        if ($recent->sent>=5 || $recent->attempts>=5 || ($recent->last_sent!==null && $now-(int)$recent->last_sent<60)) {
            $this->db->trans_rollback();
            return array('ok'=>false,'message'=>'Please wait before requesting another code. Codes are limited to one per minute and five per 15 minutes; five incorrect attempts also require a 15-minute wait.');
        }
        $this->db->where('employee_id',$employee)->where('consumed_at',null)->update('auth_login_otps',array('consumed_at'=>$now));
        $saved=$this->db->insert('auth_login_otps',array('employee_id'=>$employee,'token_hash'=>hash('sha256',$secret),
            'code_hash'=>hash_hmac('sha256',$code,$secret),'email'=>(string)($account['EmailAddress']??''),
            'password_fingerprint'=>hash('sha256',$account['Password']),'issued_at'=>$now,'expires_at'=>$now+600));
        if (!$saved || !$this->db->trans_status()) { $this->db->trans_rollback(); return array('ok'=>false,'message'=>'Unable to create a verification code.'); }
        $this->db->trans_commit();
        return array('ok'=>true);
    }

    public function verify($employee, $secret, $code)
    {
        $now=$this->now();
        $this->db->trans_begin();
        $this->db->query('SELECT Employee FROM user_access WHERE Employee=? FOR UPDATE',array((int)$employee));
        $row=$this->db->query('SELECT * FROM auth_login_otps WHERE employee_id=? AND token_hash=? FOR UPDATE',array((int)$employee,hash('sha256',$secret)))->row();
        $attempts=$this->db->query('SELECT COALESCE(SUM(attempts),0) AS total FROM auth_login_otps WHERE employee_id=? AND issued_at>=?',array((int)$employee,$now-900))->row();
        if (!$row || $row->consumed_at!==null || $now>=(int)$row->expires_at || (int)$attempts->total>=5) {
            $this->db->trans_rollback(); return array('ok'=>false,'message'=>'This code has expired or is no longer valid. Sign in again to request a new code.');
        }
        $correct=is_string($code) && preg_match('/^[0-9]{6}$/D',$code) && hash_equals($row->code_hash,hash_hmac('sha256',$code,$secret));
        $changes=array();
        if ($correct) $changes['consumed_at']=$now;
        else { $changes['attempts']=(int)$row->attempts+1; if ((int)$attempts->total+1>=5) $changes['consumed_at']=$now; }
        $this->db->where('id',$row->id)->update('auth_login_otps',$changes);
        if (!$this->db->trans_status()) { $this->db->trans_rollback(); return array('ok'=>false,'message'=>'Verification could not be completed.'); }
        $this->db->trans_commit();
        return $correct ? array('ok'=>true,'challenge'=>$row) : array('ok'=>false,'message'=>'Incorrect verification code. Five incorrect attempts require a 15-minute wait.');
    }

    public function invalidate($employee, $secret)
    {
        return $this->db->where('employee_id',(int)$employee)->where('token_hash',hash('sha256',$secret))
            ->where('consumed_at',null)->update('auth_login_otps',array('consumed_at'=>$this->now()));
    }
}
