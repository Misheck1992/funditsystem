<?php
defined('BASEPATH') OR exit('No direct script access allowed');

class Sales_agent_customers_model extends CI_Model
{
    public function is_sales_agent()
    {
        // A plain query, not the query builder: callers apply scoping while building their own query,
        // and a builder query here would merge into theirs.
        $role = $this->db->query('SELECT roles.RoleName FROM employees JOIN roles ON roles.id = employees.Role WHERE employees.id = ?',
            array((int) $this->session->userdata('user_id')))->row();
        return $role && strcasecmp(trim($role->RoleName), 'Sales Agent') === 0;
    }

    public function can_track()
    {
        // Read the current role grants, including either equivalent index route.
        // Multiple menu entries can point to this page; any assigned entry counts.
        return (bool) $this->db->query("SELECT 1 AS allowed FROM employees e
            JOIN access a ON a.roleid=e.Role
            JOIN menuitems mi ON mi.id=a.controllerid
            WHERE e.id=? AND LOWER(TRIM(BOTH '/' FROM TRIM(mi.method)))
                IN ('sales_agent_customers', 'sales_agent_customers/index') LIMIT 1",
            array((int)$this->session->userdata('user_id')))->row();
    }

    // Call before building a query: checking the role also executes a DB query.
    public function restrict_customers($table)
    {
        if ($this->is_sales_agent()) $this->db->where($table . '.added_by', (int)$this->session->userdata('user_id'));
    }

    public function restrict_loans($alias = 'loan')
    {
        if ($this->is_sales_agent()) $this->db->where($this->loan_scope($alias), null, false);
    }

    public function customers_sql()
    {
        return "SELECT id, 'individual' AS customer_type, CONCAT_WS(' ', Firstname, Middlename, Lastname) AS name,
            PhoneNumber AS phone, Branch AS branch, CreatedOn AS registered_at, added_by, approval_status,
            registered_as_sales_agent FROM individual_customers
            UNION ALL SELECT id, 'corporate', EntityName, phone_number, Branch, CreatedOn, added_by, approval_status,
            registered_as_sales_agent FROM corporate_customers";
    }

    public function filtered($filters, $own = false)
    {
        $sql = ' FROM (' . $this->customers_sql() . ') c LEFT JOIN employees e ON e.id=c.added_by WHERE ' .
            ($own ? '1=1' : 'c.registered_as_sales_agent=1');
        $params = array();
        if ($own || !empty($filters['agent'])) {
            $sql .= ' AND c.added_by=?';
            $params[] = $own ? (int)$this->session->userdata('user_id') : (int)$filters['agent'];
        }
        foreach (array('type' => 'customer_type', 'branch' => 'branch', 'status' => 'approval_status') as $key => $column) {
            if (!empty($filters[$key])) { $sql .= ' AND c.' . $column . '=?'; $params[] = $filters[$key]; }
        }
        if (!empty($filters['from'])) { $sql .= ' AND c.registered_at >= ?'; $params[] = $filters['from'] . ' 00:00:00'; }
        if (!empty($filters['to'])) { $sql .= ' AND c.registered_at < ?'; $params[] = date('Y-m-d', strtotime($filters['to'] . ' +1 day')); }
        if (!empty($filters['q'])) {
            $sql .= " AND (c.name LIKE ? ESCAPE '!' OR c.phone LIKE ? ESCAPE '!')";
            $params[] = '%' . $this->db->escape_like_str($filters['q']) . '%';
            $params[] = end($params);
        }
        return array($sql, $params);
    }

    public function report($filters, $own = false, $page = 1, $export = false)
    {
        list($sql, $params) = $this->filtered($filters, $own);
        $stats = $this->db->query("SELECT COUNT(*) AS total,
            COALESCE(SUM(c.customer_type='individual'),0) AS individuals,
            COALESCE(SUM(c.customer_type='corporate'),0) AS corporates,
            COALESCE(SUM(c.approval_status='Not Approved'),0) AS pending,
            COALESCE(SUM(c.approval_status='Approved'),0) AS approved,
            COALESCE(SUM(c.approval_status='Rejected'),0) AS rejected,
            COUNT(DISTINCT c.added_by) AS agents,
            COALESCE(SUM(DATE(c.registered_at)=CURDATE()),0) AS today,
            COALESCE(SUM(c.registered_at >= DATE_FORMAT(CURDATE(), '%Y-%m-01')),0) AS this_month" . $sql, $params)->row_array();
        $offset = max(0, ((int)$page - 1) * 50);
        $rows = $this->db->query("SELECT c.*, CONCAT_WS(' ', e.Firstname, e.Lastname) AS agent_name" . $sql .
            " ORDER BY c.registered_at DESC, c.customer_type, c.id DESC" . ($export ? '' : " LIMIT 50 OFFSET $offset"), $params)->result();
        $performance = $this->db->query("SELECT c.added_by, CONCAT_WS(' ', e.Firstname, e.Lastname) AS agent_name,
            COUNT(*) AS total, SUM(c.customer_type='individual') AS individuals, SUM(c.customer_type='corporate') AS corporates" . $sql .
            ' GROUP BY c.added_by, e.Firstname, e.Lastname ORDER BY total DESC', $params)->result();
        return array('stats' => $stats, 'customers' => $rows, 'performance' => $performance);
    }

    // Ownership depends on the customer's creator, never the loan officer.
    public function loan_scope($alias = 'l')
    {
        $uid = (int) $this->session->userdata('user_id');
        return "$alias.loan_status <> 'DELETED' AND (($alias.customer_type='individual' AND EXISTS (SELECT 1 FROM individual_customers sc
            WHERE sc.id=$alias.loan_customer AND sc.added_by=$uid)) OR
            ($alias.customer_type IN ('institution','corporate') AND EXISTS (SELECT 1 FROM corporate_customers sc
            WHERE sc.id=$alias.loan_customer AND sc.added_by=$uid)))";
    }

    public function dashboard()
    {
        $scope = $this->loan_scope();
        $statuses = $this->db->query("SELECT UPPER(l.loan_status) AS status, COUNT(*) AS count
            FROM loan l WHERE $scope GROUP BY UPPER(l.loan_status)")->result();
        $portfolio = $this->db->query("SELECT p.product_name, l.currency, UPPER(l.loan_status) AS status,
            COUNT(*) AS count, SUM(l.loan_principal) AS principal FROM loan l
            LEFT JOIN loan_products p ON p.loan_product_id=l.loan_product WHERE $scope
            GROUP BY p.product_name, l.currency, UPPER(l.loan_status)")->result();
        $outstanding = $this->db->query("SELECT l.currency, COALESCE(SUM(
            GREATEST(ps.principal-ps.principal_paid,0) + CASE WHEN DATE(ps.payment_schedule)<=CURDATE()
            THEN GREATEST(ps.interest-GREATEST(ps.paid_amount-ps.principal_paid,0),0) ELSE 0 END),0) AS amount
            FROM payement_schedules ps JOIN loan l ON l.loan_id=ps.loan_id
            WHERE UPPER(l.loan_status)='ACTIVE' AND ps.amount>ps.paid_amount AND $scope GROUP BY l.currency")->result();
        return array('statuses' => $statuses, 'portfolio' => $portfolio, 'outstanding' => $outstanding,
            'disbursed_count' => $this->count_disbursed_loans());
    }

    public function count_disbursed_loans()
    {
        $scope = $this->loan_scope();
        // Include completed facilities as well as active loans. Historical imports
        // may have an operational status without the disbursed flag being set.
        $row = $this->db->query("SELECT COUNT(*) AS total FROM loan l WHERE $scope
            AND (LOWER(TRIM(COALESCE(l.disbursed,'')))='yes'
                OR UPPER(l.loan_status) IN ('ACTIVE','CLOSED','WRITTEN_OFF','DEFAULTED','DISBURSED'))")->row();
        return (int) $row->total;
    }
}
