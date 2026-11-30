<?php
/**
 * Entry-point access guard for the Accounting module.
 *
 * Module pages are only reachable in two legitimate ways:
 *   1. Through the Gibbon router (index.php?q=/modules/ERP Fees/...),
 *      where Gibbon core is bootstrapped and enforces login plus the
 *      action permissions registered in manifest.php.
 *   2. From the command line (cron workers such as tools/worker.php).
 *
 * Any other web request that hits a module file directly
 * (e.g. /modules/ERP Fees/tools/worker.php or
 * /modules/ERP Fees/dashboard.php) bypasses Gibbon's authentication
 * and is denied here.
 */

if (!function_exists('accounting_guard_entry')) {
    /**
     * Deny the current request unless it is a legitimate entry point.
     *
     * @param bool $allowCli Allow command-line execution (cron/workers).
     */
    function accounting_guard_entry(bool $allowCli = true): void
    {
        if (PHP_SAPI === 'cli') {
            if (!$allowCli) {
                fwrite(STDERR, "Accounting: this script cannot be run from the command line.\n");
                exit(1);
            }
            return;
        }

        // Web request: only allow it when Gibbon core bootstrapped this
        // request (the router loads functions.php, so isActionAccessible
        // exists) AND the user has an active Gibbon session.
        $coreLoaded = function_exists('isActionAccessible');
        $guid = $GLOBALS['guid'] ?? null;
        $loggedIn = false;
        if ($coreLoaded && $guid !== null) {
            $session = $_SESSION[$guid] ?? null;
            if (is_array($session) && !empty($session['username'])) {
                $loggedIn = true;
            }
        }

        if (!$coreLoaded || !$loggedIn) {
            http_response_code(403);
            header('Content-Type: text/plain; charset=UTF-8');
            echo 'Access denied. Open this page through Gibbon (index.php?q=/modules/ERP Fees/...).';
            exit;
        }
    }
}
