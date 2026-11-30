<?php
/*
Gibbon: the flexible, open school platform
Founded by Ross Parker at ICHK Secondary. Built by Ross Parker, Sandra Kuipers and the Gibbon community (https://gibbonedu.org/about/)
Copyright © 2010, Gibbon Foundation
Gibbon™, Gibbon Education Ltd. (Hong Kong)

This program is free software: you can redistribute it and/or modify
it under the terms of the GNU General Public License as published by
the Free Software Foundation, either version 3 of the License, or
(at your option) any later version.

Accounting Module - Fee Category to Revenue Account Mapping
*/

use Gibbon\Forms\Form;
use Gibbon\Services\Format;
use Gibbon\Tables\DataTable;

// Module Bootstrap
if ($session->has("username")==FALSE) { header("Location: {$session->get('absoluteURL')}/index.php");}
if (isActionAccessible($guid, $connection2, '/modules/ERP Fees/mappings/fee.php')==FALSE) {
    $page->addError(__('You do not have access to this action.'));
} else {
    // Load accounting library
    require_once dirname(__DIR__).'/lib/db.php';
    require_once dirname(__DIR__).'/lib/ui.php';
    
    $page->breadcrumbs->add(__('Fee Category Mappings'));
    
    $alerts = [];
    
    // Handle form submission
    if (accounting_is_post()) {
        $submitted = accounting_post('map', []);
        
        $gibbonAccountingPDO->beginTransaction();
        try {
            foreach ($submitted as $feeId => $coaId) {
                $fee = (int)$feeId;
                $coa = (int)$coaId;
                
                if ($fee <= 0) {
                    continue;
                }
                
                if ($coa <= 0) {
                    // Remove mapping
                    accounting_query(
                        $gibbonAccountingPDO,
                        'DELETE FROM gibbonAccountingMapFeeCategory WHERE gibbonFinanceFeeCategoryID = :fee',
                        [':fee' => $fee]
                    );
                } else {
                    // Insert or update mapping
                    accounting_query(
                        $gibbonAccountingPDO,
                        'INSERT INTO gibbonAccountingMapFeeCategory (gibbonFinanceFeeCategoryID, revenueCoaID)
                         VALUES (:fee, :coa)
                         ON DUPLICATE KEY UPDATE revenueCoaID = VALUES(revenueCoaID)',
                        [
                            ':fee' => $fee,
                            ':coa' => $coa,
                        ]
                    );
                }
            }
            
            $gibbonAccountingPDO->commit();
            $alerts[] = accounting_render_alert(__('Mappings saved successfully.'), 'success');
        } catch (Throwable $exception) {
            $gibbonAccountingPDO->rollBack();
            $alerts[] = accounting_render_alert($exception->getMessage(), 'error');
        }
    }
    
    // Fetch fee categories from Finance module
    $categories = accounting_query(
        $gibbonAccountingPDO,
        'SELECT gibbonFinanceFeeCategoryID, name FROM gibbonFinanceFeeCategory ORDER BY name'
    )->fetchAll();
    
    // Fetch revenue accounts
    $accounts = accounting_query(
        $gibbonAccountingPDO,
        'SELECT gibbonAccountingCoaID, code, name FROM gibbonAccountingCoa 
         WHERE accountType = "INCOME" AND isActive = 1 ORDER BY code'
    )->fetchAll();
    
    // Fetch current mappings
    $currentMap = accounting_query(
        $gibbonAccountingPDO,
        'SELECT gibbonFinanceFeeCategoryID, revenueCoaID FROM gibbonAccountingMapFeeCategory'
    )->fetchAll(PDO::FETCH_KEY_PAIR);
    
    $accountLookup = [];
    foreach ($accounts as $account) {
        $accountLookup[(int)$account['gibbonAccountingCoaID']] = $account;
    }
    
    // Export CSV functionality
    if (accounting_should_export_csv()) {
        $exportRows = [];
        foreach ($categories as $category) {
            $selected = $currentMap[$category['gibbonFinanceFeeCategoryID']] ?? null;
            $accountLabel = '';
            if ($selected && isset($accountLookup[(int)$selected])) {
                $accountLabel = $accountLookup[(int)$selected]['code'].' - '.$accountLookup[(int)$selected]['name'];
            } else {
                $accountLabel = __('Unassigned');
            }
            
            $exportRows[] = [
                'category' => $category['name'],
                'account' => $accountLabel,
            ];
        }
        
        accounting_export_csv(
            'fee_category_mappings',
            [
                ['key' => 'category', 'label' => __('Fee Category')],
                ['key' => 'account', 'label' => __('Revenue Account')],
            ],
            $exportRows
        );
    }
    
    accounting_page_open(__m('Fee Category Mappings'));
    echo implode('', $alerts);
    
    if (count($categories) == 0) {
        echo '<div class="warning">'.__('No fee categories found in the Finance module.').'</div>';
    } else {
        echo '<div class="linkTop">';
        echo '<a href="'.accounting_export_link(['export' => 'csv']).'">'.__('Export to CSV').'</a>';
        echo '</div>';
        
        $form = Form::create('feeMapForm', $session->get('absoluteURL').'/index.php?q=/modules/ERP Fees/mappings/fee.php');
        $form->setTitle(__('Map Fee Categories'));
        $form->setDescription(__('Map each Finance fee category to a revenue account in the general ledger.'));
        
        // Build account options
        $accountOptions = ['' => __('Unassigned')];
        foreach ($accounts as $account) {
            $accountOptions[$account['gibbonAccountingCoaID']] = $account['code'].' - '.$account['name'];
        }
        
        foreach ($categories as $category) {
            $selected = $currentMap[$category['gibbonFinanceFeeCategoryID']] ?? '';
            
            $row = $form->addRow();
            $row->addLabel('map['.$category['gibbonFinanceFeeCategoryID'].']', $category['name']);
            $select = $row->addSelect('map['.$category['gibbonFinanceFeeCategoryID'].']');
            $select->fromArray($accountOptions);
            if ($selected) {
                $select->selected($selected);
            }
        }
        
        $row = $form->addRow();
        $row->addFooter();
        $row->addSubmit();
        
        echo $form->getOutput();
    }
}

