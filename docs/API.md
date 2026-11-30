# ERP Fees — Integration Surface

ERP Fees exposes no HTTP API of its own. Its integration points:

## Inbound: Gibbon core Finance (read)

Reads `gibbonFinanceInvoice` (+ `gibbonFinanceInvoiceFee` line items via
`gibbonFinanceFee` and its category) and `gibbonFinanceExpense` for the
selected date range. Statuses synced: `Issued`, `Paid`, `Paid - Partial`.

## Outbound: ERP Core posting API

`modules/ERP Core/lib/posting_api.php` (fallback `modules/Accounting/...`):

- `accounting_api_post_journal($pdo, $args)` with
  `sourceModule => 'ERPFees'`, `sourceTable => 'gibbonFinanceInvoice'` (or
  expense), `sourceID => <row id>` — idempotent per source row.
- `accounting_api_posted_journal($pdo, $table, $id)` — pre-check, skip if
  posted.

## Tables (for integrators)

| Table | Key columns |
| --- | --- |
| `gibbonAccountingMapFeeCategory` | `gibbonFinanceFeeCategoryID`, `revenueCoaID` |

Finance-side data stays in Gibbon's own tables; ERP Fees writes nothing to
them.
