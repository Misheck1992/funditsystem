Loan settlement receipt fix — 22 October 2026

Upload the following files together, preserving their paths:

- application/controllers/Loan.php
- application/models/Payement_schedules_model.php
- application/helpers/loan_settlement_helper.php

Keep these views from the earlier settlement fixes deployed:

- application/views/loan/view.php
- application/views/loan/loan_repayment_view.php

No database migration or deletion of historical transactions is needed.

Cause: new_pay() inserted a randomly referenced BLT repayment record, then the
controller inserted the same payment under the actual transfer reference. These
different references defeated reference-only deduplication. Some historical
records also use the scheduled contract amount instead of the settlement cash.

The model now supports suppressing its receipt when the calling controller owns
the receipt. Closed-loan summaries reconcile against loan-account debits whose
reference matches a repayment and whose credit counterpart belongs to a collection
account. Deposits into loan savings, synthetic allocations and reversal entries
are not added as extra collections. Separate actual transfers remain separate.
When no matching cash ledger history exists, legacy receipt/schedule fallback is
retained; such loans need record reconciliation if those legacy records disagree.

After upload, refresh both Loan Details and Loan Repayment for INVOD000231-26.
Compare Payments Made and Total Collected to actual posted transfers. The original
contract remains 180,000; it must not be added to cash settlement collections.
For example, if the sole collection transfer is 150,000, collected must be
150,000, interest/charges above the 150,000 principal must be zero, and the
contract reduction must be 30,000. Do not assume this amount without checking
the live transfer history.

Read-only queries for investigation (no customer personal details):

```sql
SELECT r.transaction_id, r.ref, r.transaction_type, r.payment_number,
       r.amount, r.date_stamp
FROM transactions r JOIN loan l ON l.loan_id=r.loan_id
WHERE l.loan_number='INVOD000231-26'
ORDER BY r.date_stamp,r.transaction_id;

SELECT t.transaction_id,t.credit,t.debit,t.system_time,
       EXISTS(SELECT 1 FROM `transaction` rev
              WHERE rev.transaction_id=CONCAT('REV-',t.transaction_id)) AS is_reversed
FROM `transaction` t
WHERE t.account_number='INVOD000231-26'
ORDER BY t.system_time,t.transaction_id;
```

Regression checks:

```text
php tests/payment-receipt-regression.php
php tests/loan-settlement-summary-regression.php
```

The tests and this document do not need uploading to the live server.
