# ERP Fees (Gibbon module)

Student fee billing for Gibbon, part of the ERP family. Posts Finance
invoices and paid expenses into the Accounting core ledger through the
core's public posting API.

## Requires
- **Accounting** core module with `lib/posting_api.php` (ERP split PR #30).
- Gibbon's **Finance** module (invoices, expenses, fee categories).

## Install
1. Download this repo as a zip (Code > Download ZIP) and rename the extracted
   folder to `ERP Fees`.
2. Place it in `modules/` (or upload via ModuleHub) and install it from
   **System Admin > Manage Modules**.
3. Give roles access in **User Admin > Manage Permissions** (category
   "ERP Fees").
4. If you still run the Accounting core's old Backfill: update the
   Accounting module to 3.3.0 (its cleanup PR removes the old Backfill,
   the dead Backfill Mapper action and the old fee mapping page). Your
   mappings and already-posted journals carry over unchanged.

## Pages
- **ERP Fees > Dashboard**: pending vs posted invoices/expenses, mapping
  coverage, recent journals.
- **ERP Fees > Fee Category Mapping**: map each Finance fee category to a
  revenue account.
- **ERP Fees > Finance Sync**: posts invoices (DR 1100 AR / CR mapped
  revenue) and paid expenses (DR 5000 / CR 1000) with a dry-run preview.
  Idempotent: one journal per invoice/expense, safe to re-run.

## Data safety
No Finance or Accounting table is dropped or altered. The mapping table
`gibbonAccountingMapFeeCategory` is adopted as-is.
