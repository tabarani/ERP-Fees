<?php
/**
 * ERP Fees - Dashboard
 *
 * Fee billing overview: Finance invoices and expenses waiting to sync,
 * already-posted journals and quick links to the module pages.
 */

// Module Bootstrap
if ($session->has("username") == FALSE) {
    header("Location: {$session->get('absoluteURL')}/index.php");
    exit;
}

require_once __DIR__ . '/lib/db.php';
require_once __DIR__ . '/lib/ui.php';

accounting_require_action(__FILE__);

$gibbonAccountingPDO = $connection2;
$page->breadcrumbs->add(__m('ERP Fees'));

$absoluteURL = $session->get('absoluteURL');
$link = function ($path) use ($absoluteURL) {
    return $absoluteURL . '/index.php?q=/modules/ERP Fees/' . $path;
};

$kpis = [
    'invoicesPending' => null,
    'invoicesPosted' => null,
    'expensesPending' => null,
    'expensesPosted' => null,
    'mappedCategories' => 0,
    'totalCategories' => 0,
];
$coreReady = false;
$recent = [];

try {
    // Core module folder is "ERP Core" after the rename, "Accounting" before it.
    $coreReady = is_file(__DIR__.'/../ERP Core/lib/posting_api.php')
        || is_file(__DIR__.'/../Accounting/lib/posting_api.php');

    $kpis['invoicesPending'] = (int) accounting_query($gibbonAccountingPDO,
        "SELECT COUNT(*) FROM gibbonFinanceInvoice fi
         WHERE fi.status IN ('Issued','Paid','Paid - Partial') AND fi.invoiceIssueDate IS NOT NULL
           AND fi.paidAmount > 0
           AND NOT EXISTS (SELECT 1 FROM gibbonAccountingSourceLedger sl
                            WHERE sl.sourceTable = 'gibbonFinanceInvoice'
                              AND sl.sourceID = fi.gibbonFinanceInvoiceID)"
    )->fetchColumn();

    $kpis['invoicesPosted'] = (int) accounting_query($gibbonAccountingPDO,
        "SELECT COUNT(*) FROM gibbonAccountingSourceLedger WHERE sourceTable = 'gibbonFinanceInvoice'"
    )->fetchColumn();

    $kpis['expensesPending'] = (int) accounting_query($gibbonAccountingPDO,
        "SELECT COUNT(*) FROM gibbonFinanceExpense fe
         WHERE fe.status = 'Paid' AND fe.paymentDate IS NOT NULL AND fe.paymentAmount > 0
           AND NOT EXISTS (SELECT 1 FROM gibbonAccountingSourceLedger sl
                            WHERE sl.sourceTable = 'gibbonFinanceExpense'
                              AND sl.sourceID = fe.gibbonFinanceExpenseID)"
    )->fetchColumn();

    $kpis['expensesPosted'] = (int) accounting_query($gibbonAccountingPDO,
        "SELECT COUNT(*) FROM gibbonAccountingSourceLedger WHERE sourceTable = 'gibbonFinanceExpense'"
    )->fetchColumn();

    $kpis['mappedCategories'] = (int) accounting_query($gibbonAccountingPDO,
        "SELECT COUNT(*) FROM gibbonAccountingMapFeeCategory"
    )->fetchColumn();

    $kpis['totalCategories'] = (int) accounting_query($gibbonAccountingPDO,
        "SELECT COUNT(*) FROM gibbonFinanceFeeCategory"
    )->fetchColumn();

    $recent = accounting_query($gibbonAccountingPDO,
        "SELECT sl.sourceTable, sl.sourceID, j.journalNo, j.journalDate, j.description
         FROM gibbonAccountingSourceLedger sl
         JOIN gibbonAccountingJournal j ON j.gibbonAccountingJournalID = sl.gibbonAccountingJournalID
         WHERE sl.sourceTable IN ('gibbonFinanceInvoice','gibbonFinanceExpense')
         ORDER BY sl.gibbonAccountingJournalID DESC
         LIMIT 10"
    )->fetchAll();
} catch (Throwable $e) {
    echo accounting_handle_exception(
        'ERP Fees dashboard load failed',
        $e,
        __m('Some dashboard figures could not be loaded.')
    );
}
?>
<style>
    .fees-dash-grid { display:flex; flex-wrap:wrap; gap:1rem; margin:1rem 0; }
    .fees-card { flex:1 1 200px; min-width:200px; background:#fff; border-radius:8px;
                 box-shadow:0 1px 4px rgba(0,0,0,0.10); padding:1rem 1.25rem;
                 border-top:3px solid #1565c0; }
    .fees-card h4 { margin:0 0 6px; font-size:0.8em; text-transform:uppercase;
                    letter-spacing:0.05em; color:#78909c; }
    .fees-card .fees-value { font-size:1.5em; font-weight:700; color:#263238; }
    .fees-card.fees-ok { border-top-color:#2e7d32; }
    .fees-card.fees-warn { border-top-color:#f57f17; }
    .fees-quick-links { display:flex; flex-wrap:wrap; gap:0.6rem; margin:1rem 0; }
    .fees-quick-links a { display:inline-block; padding:8px 16px; background:#f5f7fa;
                          border:1px solid #dde3ea; border-radius:6px; text-decoration:none;
                          color:#1565c0; font-weight:600; font-size:0.9em; }
    .fees-quick-links a:hover { background:#e3f2fd; }
    .fees-section { background:#fff; border-radius:8px; box-shadow:0 1px 4px rgba(0,0,0,0.10);
                    padding:1rem 1.25rem; margin:1rem 0; }
    .fees-table { width:100%; border-collapse:collapse; }
    .fees-table th { text-align:start; padding:8px; background:#f5f7fa; font-size:0.82em;
                     text-transform:uppercase; letter-spacing:0.04em; color:#607d8b;
                     border-bottom:2px solid #dde3ea; }
    .fees-table td { padding:8px; border-bottom:1px solid #eef1f4; }
</style>

<?php accounting_page_open(__m('ERP Fees')); ?>

<?php if (!$coreReady): ?>
    <div class="error"><?php echo __m('ERP Fees needs the Accounting core module (with lib/posting_api.php) installed.'); ?></div>
<?php endif; ?>

<div class="fees-dash-grid">
    <div class="fees-card <?php echo ($kpis['invoicesPending'] ?? 0) === 0 ? 'fees-ok' : 'fees-warn'; ?>">
        <h4><?php echo __m('Invoices To Sync'); ?></h4>
        <div class="fees-value"><?php echo $kpis['invoicesPending'] === null ? '?' : number_format($kpis['invoicesPending']); ?></div>
        <small style="color:#78909c;"><?php echo number_format((int) $kpis['invoicesPosted']).' '.__m('already posted'); ?></small>
    </div>
    <div class="fees-card <?php echo ($kpis['expensesPending'] ?? 0) === 0 ? 'fees-ok' : 'fees-warn'; ?>">
        <h4><?php echo __m('Expenses To Sync'); ?></h4>
        <div class="fees-value"><?php echo $kpis['expensesPending'] === null ? '?' : number_format($kpis['expensesPending']); ?></div>
        <small style="color:#78909c;"><?php echo number_format((int) $kpis['expensesPosted']).' '.__m('already posted'); ?></small>
    </div>
    <div class="fees-card <?php echo ($kpis['totalCategories'] > 0 && $kpis['mappedCategories'] >= $kpis['totalCategories']) ? 'fees-ok' : 'fees-warn'; ?>">
        <h4><?php echo __m('Fee Categories Mapped'); ?></h4>
        <div class="fees-value"><?php echo number_format($kpis['mappedCategories']).' / '.number_format($kpis['totalCategories']); ?></div>
        <small style="color:#78909c;"><?php echo __m('Unmapped categories post to default revenue (4000)'); ?></small>
    </div>
</div>

<div class="fees-quick-links">
    <a href="<?php echo $link('sync.php'); ?>"><?php echo __m('Run Finance Sync'); ?></a>
    <a href="<?php echo $link('mappings/fee.php'); ?>"><?php echo __m('Fee Category Mapping'); ?></a>
</div>

<div class="fees-section">
    <h3 style="margin-top:0;"><?php echo __m('Recently Posted'); ?></h3>
    <?php if (empty($recent)): ?>
        <p style="color:#78909c;"><?php echo __m('Nothing posted yet. Run Finance Sync to post invoices and expenses to the ledger.'); ?></p>
    <?php else: ?>
        <table class="fees-table">
            <thead>
                <tr>
                    <th><?php echo __m('Journal'); ?></th>
                    <th><?php echo __m('Date'); ?></th>
                    <th><?php echo __m('Source'); ?></th>
                    <th><?php echo __m('Description'); ?></th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($recent as $row): ?>
                    <tr>
                        <td>#<?php echo (int) $row['journalNo']; ?></td>
                        <td><?php echo htmlspecialchars($row['journalDate']); ?></td>
                        <td><?php echo htmlspecialchars($row['sourceTable']).' #'.(int) $row['sourceID']; ?></td>
                        <td><?php echo htmlspecialchars($row['description']); ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    <?php endif; ?>
</div>
