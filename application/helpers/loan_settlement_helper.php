<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/** One receipt per payment reference, preserving separate schedule allocations. */
function loan_settlement_receipts($transactions)
{
    $groups = array();
    foreach ($transactions as $index => $transaction) {
        $type = (int) $transaction->transaction_type;
        if (!in_array($type, array(3, 4, 5), true)
            && !($type === 1 && strpos((string) ($transaction->ref ?? ''), 'BLT.') === 0)) continue;
        $ref = trim((string) ($transaction->ref ?? ''));
        // Missing references cannot safely be matched by amount or date alone.
        $key = $ref !== '' ? 'ref:' . $ref : 'row:' . $index;
        $groups[$key][] = $transaction;
    }
    $receipts = array();
    foreach ($groups as $rows) {
        $headers = array_filter($rows, function ($row) {
            return in_array((int) $row->transaction_type, array(4, 5), true);
        });
        // A payoff/close receipt is the payment total; its schedule allocations
        // describe that same payment and must not be added to the total again.
        $candidates = $headers ? $headers : $rows;
        $seen = array();
        foreach ($candidates as $row) {
            $identity = json_encode(array((int) $row->transaction_type,
                (int) ($row->payment_number ?? 0), number_format((float) $row->amount, 2, '.', ''),
                substr((string) ($row->date_stamp ?? ''), 0, 10)));
            if (isset($seen[$identity])) continue;
            $seen[$identity] = true;
            $receipts[] = $row;
        }
    }
    return $receipts;
}

/** Summarize recorded collections without treating PAID as a cash amount. */
function loan_settlement_summary($loan, $payments, $transactions = array(), $collection_receipts = null)
{
    $paid = 0.0;
    $outstanding = 0.0;
    $completed = 0;
    $manual = false;
    $settled_on = null;
    $maturity = null;
    $valid_date = function ($value) {
        $value = substr((string) $value, 0, 10);
        return preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)
            && checkdate((int) substr($value, 5, 2), (int) substr($value, 8, 2), (int) substr($value, 0, 4)) ? $value : null;
    };
    foreach ($payments as $payment) {
        $amount = max(0, (float) ($payment->paid_amount ?? 0));
        $paid += $amount;
        if ($payment->status === 'PAID') {
            $completed++;
        } else {
            $outstanding += max(0, (float) $payment->amount - $amount);
        }
        $due = $valid_date($payment->payment_schedule ?? null);
        if ($due && (!$maturity || $due > $maturity)) $maturity = $due;
        $date = $valid_date($payment->paid_date ?? null);
        if ($date && ($amount > 0 || $payment->status === 'PAID') && (!$settled_on || $date > $settled_on)) $settled_on = $date;
    }
    $receipt_total = 0.0;
    $manual_total = 0.0;
    $manual_date = null;
    $receipt_date = null;
    $has_repayment_receipt = false;
    $receipts = loan_settlement_receipts($transactions);
    // The cash ledger carries the actual transfer amount. Legacy BLT rows can
    // repeat a controller receipt under a different reference or contract value.
    // Never merge separate cash transfers merely because their amounts match.
    if ($collection_receipts !== null) {
        $types_by_ref = array();
        foreach ($receipts as $receipt) {
            $ref = (string) ($receipt->ref ?? '');
            $types_by_ref[$ref] = max($types_by_ref[$ref] ?? 3, (int) $receipt->transaction_type);
        }
        $receipts = array();
        foreach ($collection_receipts as $receipt) {
            if (!empty($receipt->is_reversed)) continue;
            $cash_receipt = clone $receipt;
            $cash_receipt->transaction_type = $types_by_ref[(string) $receipt->ref] ?? 3;
            $receipts[] = $cash_receipt;
        }
        // An empty reconciled ledger is still authoritative (e.g. reversals).
        $has_repayment_receipt = true;
    }
    foreach ($receipts as $transaction) {
        $type = (int) $transaction->transaction_type;
        // Type 1 normally represents fees; BLT receipts are a legacy bullet repayment.
        if (!in_array($type, array(3, 4, 5), true)
            && !($type === 1 && strpos((string) ($transaction->ref ?? ''), 'BLT.') === 0)) continue;
        $receipt_total += (float) $transaction->amount;
        $has_repayment_receipt = true;
        $date = $valid_date($transaction->date_stamp ?? null);
        if ($date && (!$receipt_date || $date > $receipt_date)) $receipt_date = $date;
        if ((int) $transaction->transaction_type === 5) {
            $manual = true;
            $manual_total += (float) $transaction->amount;
            if ($date && (!$manual_date || $date > $manual_date)) $manual_date = $date;
        }
    }
    $closed = $loan->loan_status === 'CLOSED';
    // Historical closure paths can zero or inflate schedule paid_amount. Cash
    // receipts are authoritative whenever available, including ordinary type 3.
    if ($closed && $has_repayment_receipt) {
        $paid = $receipt_total;
        if ($receipt_date) $settled_on = $receipt_date;
    }
    if (!$settled_on) $settled_on = $valid_date($loan->closed_date ?? null);
    return array(
        'total_collected' => round($paid, 2),
        'manual_collected' => round($manual_total, 2),
        'prior_collected' => round(max(0, $receipt_total - $manual_total), 2),
        'manual_payment_date' => $manual_date,
        'interest_collected' => round(max(0, $paid - (float) $loan->loan_principal), 2),
        'contract_reduction' => round(max(0, (float) $loan->loan_amount_total - $paid), 2),
        'outstanding' => $closed ? 0.0 : round($outstanding, 2),
        'installments_completed' => $completed,
        'settlement_date' => $closed ? $settled_on : null,
        'maturity_date' => $maturity,
        'is_early' => $closed && $settled_on && $maturity && $settled_on < $maturity,
        'is_manual' => $closed && $manual,
    );
}
