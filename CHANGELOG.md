# Changelog

All notable changes to ERP Fees are documented in this file.
Format based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/).

## [1.0.2]

### Fixed

- Finance Sync credit lines: `gibbonFinanceInvoiceFee` stores the line amount
  in column `fee`, not `amount` (verified against Gibbon v29.0.00 schema and
  core code). The mapped per-category revenue split now works.

## [1.0.1]

### Fixed

- Tolerate the ERP Core rename: core-path lookup tries `modules/ERP Core`
  first, then `modules/Accounting` (works in either merge order with
  Accounting_module#36).
- `version.php` now sets `$moduleVersion` so the Gibbon update prompt fires;
  `CHANGEDB.php` stub added.

## [1.0.0]

### Added

- Fee-category to revenue-account mapping.
- Finance Sync (invoices + expenses) with dry-run and per-row idempotency.
- Dashboard.
