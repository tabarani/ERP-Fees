<?php
/**
 * Database Connection Helper for Accounting Module
 * Creates or reuses PDO connection and stores in $GLOBALS['gibbonAccountingPDO']
 */

// Define constants for database operations
if (!defined('ACCOUNTING_DB_CHARSET')) {
    define('ACCOUNTING_DB_CHARSET', 'utf8mb4');
}

if (!defined('ACCOUNTING_DB_ATTR_ERRMODE')) {
    define('ACCOUNTING_DB_ATTR_ERRMODE', PDO::ERRMODE_EXCEPTION);
}

if (!defined('ACCOUNTING_DB_ATTR_DEFAULT_FETCH_MODE')) {
    define('ACCOUNTING_DB_ATTR_DEFAULT_FETCH_MODE', PDO::FETCH_ASSOC);
}

// Only load config once
if (!defined('GIBBON_ACCOUNTING_DB_LOADED_CONFIG')) {
    define('GIBBON_ACCOUNTING_DB_LOADED_CONFIG', true);

    // Load config.php to get database credentials
    $configPath = dirname(__DIR__, 3) . '/config.php';
    if (!file_exists($configPath)) {
        // Fallback path
        $alt = (isset($_SERVER['DOCUMENT_ROOT']) ? rtrim($_SERVER['DOCUMENT_ROOT'], '/').'/sis/config.php' : null);
        if ($alt && file_exists($alt)) {
            $configPath = $alt;
        } else {
            die('Accounting: cannot locate config.php at '.$configPath);
        }
    }
    require_once $configPath;
}

// Always try to get or create connection (run every time file is included)
if (!isset($GLOBALS['gibbonAccountingPDO']) || !($GLOBALS['gibbonAccountingPDO'] instanceof PDO)) {
    
    // Try to reuse existing PDO connections
    if (isset($GLOBALS['connection2']) && $GLOBALS['connection2'] instanceof PDO) {
        // Gibbon's standard connection (most common)
        $GLOBALS['gibbonAccountingPDO'] = $GLOBALS['connection2'];
    } elseif (isset($GLOBALS['pdo']) && $GLOBALS['pdo'] instanceof PDO) {
        // Alternative PDO connection
        $GLOBALS['gibbonAccountingPDO'] = $GLOBALS['pdo'];
    } else {
        // Create new PDO connection from config.php variables
        $server = $GLOBALS['databaseServer']   ?? null;
        $name   = $GLOBALS['databaseName']     ?? null;
        $user   = $GLOBALS['databaseUsername'] ?? null;
        $pass   = $GLOBALS['databasePassword'] ?? null;

        if (!$server || !$name || !$user) {
            die('Accounting: DB credentials not found in config.php.');
        }

        try {
            $dsn = "mysql:host={$server};dbname={$name};charset=" . ACCOUNTING_DB_CHARSET;
            $GLOBALS['gibbonAccountingPDO'] = new PDO($dsn, $user, $pass, [
                PDO::ATTR_ERRMODE            => ACCOUNTING_DB_ATTR_ERRMODE,
                PDO::ATTR_DEFAULT_FETCH_MODE => ACCOUNTING_DB_ATTR_DEFAULT_FETCH_MODE,
            ]);
        } catch (Throwable $e) {
            die('Accounting: PDO connection failed — ' . htmlspecialchars($e->getMessage()));
        }
    }
}

// Always export to local scope
$gibbonAccountingPDO = $GLOBALS['gibbonAccountingPDO'] ?? null;

// Enforce that this file is only reached via the Gibbon router (web, logged
// in) or the CLI (cron workers). Direct web hits to module files are denied.
require_once __DIR__.'/auth.php';
accounting_guard_entry(true);
