# ERP Fees — Architecture

ERP Fees is the bridge between Gibbon's core **Finance** module (operational
billing: invoices, expenses, receipts) and the ERP Core **ledger** (the
accounting system of record). Cross-repo picture: Accounting_module
[docs/ERP_ARCHITECTURE.md](https://github.com/tabarani/Accounting_module/blob/main/docs/ERP_ARCHITECTURE.md).

## Responsibilities

- Fee-category to revenue-account mapping
  (`gibbonAccountingMapFeeCategory`): which ledger revenue account each
  Finance fee category posts to.
- Finance Sync: reads issued invoices and paid expenses from Finance and
  posts them as journals — DR accounts-receivable / CR mapped revenue for
  invoices, DR expense / CR bank for expenses.
- Dashboard: sync status at a glance.

## How sync stays safe

- Idempotent per source row: before posting, the sync checks
  `accounting_api_posted_journal($pdo, 'gibbonFinanceInvoice', $id)`; a
  re-run skips what is already posted. Finance and the ledger never
  double-count.
- All writes go through ERP Core's `lib/posting_api.php`, included with a
  tolerant path lookup (`modules/ERP Core` first, `modules/Accounting`
  fallback) so the module survives the core rename in either merge order.
- Dry-run mode previews what would post before anything is written.
- Invoice credit lines are grouped by mapped fee category
  (`gibbonFinanceInvoiceFee` -> `gibbonFinanceFee` -> mapping). When the sum
  does not add up, the sync falls back to a single default-revenue (4000)
  line so posting never blocks on an unmapped category.

## Settings and permissions

The fee mapping page follows the shared settings conventions: one row per
Finance fee category, validated account picks, sensible default (unmapped
categories fall back to default revenue), permission-gated behind the
module's own actions.

## Tables

- `gibbonAccountingMapFeeCategory` — `gibbonFinanceFeeCategoryID` ->
  `revenueCoaID` (and related mapping columns).
