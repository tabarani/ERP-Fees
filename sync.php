<?php
/**
 * ERP Fees - Finance Sync
 *
 * Posts Gibbon Finance invoices and paid expenses into the Accounting core
 * ledger through the core's public posting API (lib/posting_api.php).
 * Replaces the Accounting module's old tools/backfill.php.
 *
 * Invoices: DR Accounts Receivable (1100) / CR revenue per fee-category
 *           mapping (ERP Fees - Fee Category Mapping), fallback 4000.
 * Expenses: DR expense (5000) / CR bank (1000).
 */

use Gibbon\Forms\Form;

// Module Bootstrap
if ($session->has("username") == FALSE) { header("Location: {$session->get('absoluteURL')}/index.php"); }
if (isActionAccessible($guid, $connection2, '/modules/ERP Fees/sync.php') == FALSE) {
    $page->addError(__('You do not have access to this action.'));
} else {
    require_once __DIR__.'/lib/db.php';
    require_once __DIR__.'/lib/ui.php';

    // Core module folder is "ERP Core" after the rename, "Accounting" before it.
    $coreApi = __DIR__.'/../ERP Core/lib/posting_api.php';
    if (!is_file($coreApi)) {
        $coreApi = __DIR__.'/../Accounting/lib/posting_api.php';
    }
    if (!is_file($coreApi)) {
        $page->addError(__('ERP Fees needs the Accounting core module (with lib/posting_api.php) installed.'));
        return;
    }
    require_once $coreApi;

    $gibbonAccountingPDO = $connection2;
    $page->breadcrumbs->add(__('Finance Sync'));
    accounting_page_open(__m('Finance Sync'));

    if (!accounting_api_available($gibbonAccountingPDO)) {
        echo '<div class="error">'.__('Accounting core tables are missing. Install or update the Accounting module first.').'</div>';
        return;
    }

    // Configuration
    $from = accounting_get('from', date('Y-01-01'));
    $to = accounting_get('to', date('Y-m-d'));
    $doInv = accounting_get('doInv', '') === '1';
    $doExp = accounting_get('doExp', '') === '1';
    $dryRun = accounting_get('dry', '') === '1';

    // Filter form
    $form = Form::create('filterForm', $session->get('absoluteURL').'/index.php?q=/modules/ERP Fees/sync.php');
    $form->setTitle(__('Sync Options'));

    $row = $form->addRow();
        $row->addLabel('from', __('From Date'));
        $row->addDate('from')->setValue($from);

    $row = $form->addRow();
        $row->addLabel('to', __('To Date'));
        $row->addDate('to')->setValue($to);

    $row = $form->addRow();
        $row->addLabel('options', __('Process'));
        $col = $row->addColumn();
        $col->addCheckbox('doInv')->description(__('Invoices (Revenue)'))->setValue('1')->checked($doInv);
        $col->addCheckbox('doExp')->description(__('Expenses'))->setValue('1')->checked($doExp);

    $row = $form->addRow();
        $row->addLabel('dry', __('Dry Run'));
        $row->addCheckbox('dry')->description(__('Preview only - do not post to the ledger'))->setValue('1')->checked($dryRun);

    $row = $form->addRow();
        $row->addFooter();
        $row->addSubmit();

    echo $form->getOutput();

    if (!$doInv && !$doExp) {
        echo '<div class="message">'.__('Select at least one option to process.').'</div>';
        return;
    }

    echo '<hr style="margin: 2rem 0;">';

    $feesync_msg = function ($msg, $type = 'info') {
        $colors = ['info' => '#2196F3', 'success' => '#4CAF50', 'warning' => '#FF9800', 'error' => '#f44336'];
        $color = $colors[$type] ?? $colors['info'];
        return '<div style="padding:0.5rem; margin:0.5rem 0; border-inline-start:4px solid '.$color.'; background:#f9f9f9;">'.htmlspecialchars($msg).'</div>';
    };

    // Revenue credit lines for one invoice, grouped by mapped fee category.
    // Falls back to a single default-revenue (4000) line.
    $feesync_invoice_credit_lines = function (PDO $pdo, int $invoiceID, float $amount) {
        $lines = accounting_query($pdo,
            "SELECT COALESCE(m.revenueCoaID, 0) AS coaID, SUM(fif.amount) AS total
             FROM gibbonFinanceInvoiceFee fif
             LEFT JOIN gibbonFinanceFee ff ON ff.gibbonFinanceFeeID = fif.gibbonFinanceFeeID
             LEFT JOIN gibbonAccountingMapFeeCategory m ON m.gibbonFinanceFeeCategoryID = ff.gibbonFinanceFeeCategoryID
             WHERE fif.gibbonFinanceInvoiceID = :id
             GROUP BY COALESCE(m.revenueCoaID, 0)",
            [':id' => $invoiceID]
        )->fetchAll();

        $sum = 0.0;
        foreach ($lines as $l) { $sum += (float) $l['total']; }
        if (count($lines) === 0 || abs($sum - $amount) > 0.01) {
            return [['account' => '4000', 'memo' => 'Revenue - Invoice #'.$invoiceID, 'credit' => $amount]];
        }
        $out = [];
        foreach ($lines as $l) {
            $credit = (float) $l['total'];
            if ($credit <= 0) { continue; }
            if ((int) $l['coaID'] > 0) {
                $out[] = ['coaID' => (int) $l['coaID'], 'memo' => 'Revenue - Invoice #'.$invoiceID, 'credit' => $credit];
            } else {
                $out[] = ['account' => '4000', 'memo' => 'Revenue (unmapped category) - Invoice #'.$invoiceID, 'credit' => $credit];
            }
        }
        return count($out) > 0 ? $out : [['account' => '4000', 'memo' => 'Revenue - Invoice #'.$invoiceID, 'credit' => $amount]];
    };

    // =============================
    // PROCESS INVOICES
    // =============================
    if ($doInv) {
        echo '<h3>'.__('Processing Invoices').'</h3>';

        $invoices = accounting_query($gibbonAccountingPDO,
            "SELECT gibbonFinanceInvoiceID, invoiceIssueDate, paidAmount, status
             FROM gibbonFinanceInvoice
             WHERE invoiceIssueDate BETWEEN :from AND :to
               AND status IN ('Issued', 'Paid', 'Paid - Partial')
               AND invoiceIssueDate IS NOT NULL
             ORDER BY invoiceIssueDate, gibbonFinanceInvoiceID",
            [':from' => $from, ':to' => $to]
        )->fetchAll();

        if (count($invoices) == 0) {
            echo $feesync_msg('No invoices found in date range.', 'warning');
        } else {
            $posted = 0;
            $skipped = 0;

            foreach ($invoices as $inv) {
                $invID = (int) $inv['gibbonFinanceInvoiceID'];
                $amount = (float) $inv['paidAmount'];
                $date = $inv['invoiceIssueDate'];

                if ($amount <= 0) {
                    echo $feesync_msg("Invoice #{$invID}: Skipped (zero amount)", 'warning');
                    $skipped++;
                    continue;
                }
                if (accounting_api_posted_journal($gibbonAccountingPDO, 'gibbonFinanceInvoice', $invID) !== null) {
                    echo $feesync_msg("Invoice #{$invID}: Already posted", 'info');
                    $skipped++;
                    continue;
                }

                $lines = array_merge(
                    [['account' => '1100', 'memo' => 'Invoice #'.$invID, 'debit' => $amount]],
                    $feesync_invoice_credit_lines($gibbonAccountingPDO, $invID, $amount)
                );

                if ($dryRun) {
                    echo $feesync_msg("Invoice #{$invID}: Would post ".number_format($amount, 2)." [DRY RUN]", 'info');
                    $posted++;
                    continue;
                }

                $gibbonAccountingPDO->beginTransaction();
                try {
                    list($journalID, $journalNo) = accounting_api_post_journal($gibbonAccountingPDO, [
                        'sourceModule' => 'ERPFees',
                        'sourceTable' => 'gibbonFinanceInvoice',
                        'sourceID' => $invID,
                        'date' => $date,
                        'description' => 'Invoice #'.$invID,
                        'createdBy' => $session->get('gibbonPersonID'),
                        'lines' => $lines,
                    ]);
                    $gibbonAccountingPDO->commit();
                    echo $feesync_msg("Invoice #{$invID}: Posted (J#{$journalNo}), Amount: ".number_format($amount, 2), 'success');
                    $posted++;
                } catch (Throwable $e) {
                    if ($gibbonAccountingPDO->inTransaction()) { $gibbonAccountingPDO->rollBack(); }
                    echo $feesync_msg("Invoice #{$invID}: Error - ".$e->getMessage(), 'error');
                    $skipped++;
                }
            }

            echo $feesync_msg("Invoices: {$posted} ".($dryRun ? 'previewed' : 'posted').", {$skipped} skipped", $posted > 0 ? 'success' : 'warning');
        }
    }

    // =============================
    // PROCESS EXPENSES
    // =============================
    if ($doExp) {
        echo '<h3>'.__('Processing Expenses').'</h3>';

        $expenses = accounting_query($gibbonAccountingPDO,
            "SELECT gibbonFinanceExpenseID, paymentDate, paymentAmount, title
             FROM gibbonFinanceExpense
             WHERE paymentDate BETWEEN :from AND :to
               AND status = 'Paid'
               AND paymentDate IS NOT NULL
               AND paymentAmount IS NOT NULL
             ORDER BY paymentDate, gibbonFinanceExpenseID",
            [':from' => $from, ':to' => $to]
        )->fetchAll();

        if (count($expenses) == 0) {
            echo $feesync_msg('No paid expenses found in date range.', 'warning');
        } else {
            $posted = 0;
            $skipped = 0;

            foreach ($expenses as $exp) {
                $expID = (int) $exp['gibbonFinanceExpenseID'];
                $amount = (float) $exp['paymentAmount'];
                $date = $exp['paymentDate'];
                $title = $exp['title'];

                if ($amount <= 0) {
                    echo $feesync_msg("Expense #{$expID}: Skipped (zero amount)", 'warning');
                    $skipped++;
                    continue;
                }
                if (accounting_api_posted_journal($gibbonAccountingPDO, 'gibbonFinanceExpense', $expID) !== null) {
                    echo $feesync_msg("Expense #{$expID}: Already posted", 'info');
                    $skipped++;
                    continue;
                }

                if ($dryRun) {
                    echo $feesync_msg("Expense #{$expID}: Would post ".number_format($amount, 2)." [DRY RUN]", 'info');
                    $posted++;
                    continue;
                }

                $gibbonAccountingPDO->beginTransaction();
                try {
                    list($journalID, $journalNo) = accounting_api_post_journal($gibbonAccountingPDO, [
                        'sourceModule' => 'ERPFees',
                        'sourceTable' => 'gibbonFinanceExpense',
                        'sourceID' => $expID,
                        'date' => $date,
                        'description' => substr($title, 0, 100),
                        'createdBy' => $session->get('gibbonPersonID'),
                        'lines' => [
                            ['account' => '5000', 'memo' => substr($title, 0, 100), 'debit' => $amount],
                            ['account' => '1000', 'memo' => 'Payment - '.substr($title, 0, 80), 'credit' => $amount],
                        ],
                    ]);
                    $gibbonAccountingPDO->commit();
                    echo $feesync_msg("Expense #{$expID}: Posted (J#{$journalNo}), Amount: ".number_format($amount, 2), 'success');
                    $posted++;
                } catch (Throwable $e) {
                    if ($gibbonAccountingPDO->inTransaction()) { $gibbonAccountingPDO->rollBack(); }
                    echo $feesync_msg("Expense #{$expID}: Error - ".$e->getMessage(), 'error');
                    $skipped++;
                }
            }

            echo $feesync_msg("Expenses: {$posted} ".($dryRun ? 'previewed' : 'posted').", {$skipped} skipped", $posted > 0 ? 'success' : 'warning');
        }
    }
}
