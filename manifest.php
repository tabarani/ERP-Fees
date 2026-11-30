<?php
/*
ERP Fees - student fee billing sync for Gibbon.
Add-on module of the ERP family. Requires the Accounting core module
(ledger, chart of accounts, fiscal periods) with lib/posting_api.php,
and Gibbon's Finance module (invoices, expenses).
*/

$name = 'ERP Fees';
$description = 'Fee billing: map Finance fee categories to revenue accounts and post Finance invoices and expenses into the Accounting core ledger through its posting API.';
$entryURL = 'dashboard.php';
$type = 'Additional';
$category = 'Accounting';
$version = '1.0.2';
$author = 'NBS / Mustafa';
$url = 'https://nbs.edu.mr';

// Adopts the existing gibbonAccountingMapFeeCategory data when the
// Accounting module already created it (CREATE TABLE IF NOT EXISTS = no-op).
// The cross-module foreign key to gibbonAccountingCoa is intentionally not
// declared here: the table may be installed before the Accounting core.
$moduleTables[] = "CREATE TABLE IF NOT EXISTS `gibbonAccountingMapFeeCategory` (
  `gibbonAccountingMapFeeCategoryID` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `gibbonFinanceFeeCategoryID` INT UNSIGNED NOT NULL,
  `revenueCoaID` INT UNSIGNED NOT NULL,
  UNIQUE KEY `uk_fee_cat` (`gibbonFinanceFeeCategoryID`),
  INDEX `idx_fee_map_coa` (`revenueCoaID`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;";

$actionRows[] = [
    'name' => 'ERP Fees - Dashboard',
    'precedence' => '170',
    'category' => 'ERP Fees',
    'description' => 'Fee billing overview and sync status',
    'URLList' => 'dashboard.php',
    'entryURL' => 'dashboard.php',
    'defaultPermissionAdmin' => 'Y',
    'defaultPermissionTeacher' => 'N',
    'defaultPermissionStudent' => 'N',
    'defaultPermissionParent' => 'N',
    'defaultPermissionSupport' => 'N',
    'categoryPermissionStaff' => 'Y',
    'categoryPermissionStudent' => 'N',
    'categoryPermissionParent' => 'N',
    'categoryPermissionOther' => 'N',
];

$actionRows[] = [
    'name' => 'ERP Fees - Fee Category Mapping',
    'precedence' => '171',
    'category' => 'ERP Fees',
    'description' => 'Map Finance fee categories to revenue accounts',
    'URLList' => 'mappings/fee.php',
    'entryURL' => 'mappings/fee.php',
    'defaultPermissionAdmin' => 'Y',
    'defaultPermissionTeacher' => 'N',
    'defaultPermissionStudent' => 'N',
    'defaultPermissionParent' => 'N',
    'defaultPermissionSupport' => 'N',
    'categoryPermissionStaff' => 'Y',
    'categoryPermissionStudent' => 'N',
    'categoryPermissionParent' => 'N',
    'categoryPermissionOther' => 'N',
];

$actionRows[] = [
    'name' => 'ERP Fees - Finance Sync',
    'precedence' => '172',
    'category' => 'ERP Fees',
    'description' => 'Post Finance invoices and expenses to the ledger (dry run supported)',
    'URLList' => 'sync.php',
    'entryURL' => 'sync.php',
    'defaultPermissionAdmin' => 'Y',
    'defaultPermissionTeacher' => 'N',
    'defaultPermissionStudent' => 'N',
    'defaultPermissionParent' => 'N',
    'defaultPermissionSupport' => 'N',
    'categoryPermissionStaff' => 'N',
    'categoryPermissionStudent' => 'N',
    'categoryPermissionParent' => 'N',
    'categoryPermissionOther' => 'N',
];
