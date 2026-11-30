<?php
/**
 * ERP Fees Module Version
 *
 * Version 1.0.0 - Initial release
 * ===============================
 * - Finance Sync (sync.php): posts Finance invoices and paid expenses to the
 *   Accounting core ledger through lib/posting_api.php (idempotent, one
 *   journal per source document). Replaces the Accounting module's old
 *   tools/backfill.php.
 * - Invoice revenue is credited per fee category using the Fee Category
 *   Mapping; unmapped categories fall back to default revenue (4000).
 * - Fee Category Mapping (mappings/fee.php): moved from the Accounting core,
 *   existing mappings are adopted (same table).
 * - Dashboard: invoices/expenses pending vs posted, mapping coverage,
 *   recently posted journals.
 *
 * Requires: Accounting core module with lib/posting_api.php (PR #30) and
 * Gibbon's Finance module.
 */

$moduleVersion = '1.0.2';
$coreVersion = '';
