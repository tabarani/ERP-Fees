<?php
/**
 * UI & Helper Functions for Accounting Module (Enhanced)
 * Combines legacy gacc_* functions with modern accounting_* functions
 */

/*
 * Gibbon passes $guid, $session, $connection2, $page, ... into module pages
 * as local variables (index.php -> View::fetchFromFile -> extract()). This
 * file is require'd from a page's top-level scope, so those locals are
 * visible here at include time: capture them once so the helper functions
 * below (which run in their own scope) always have a reliable handle on the
 * current request, no matter which scope the page was rendered from.
 */
if (!isset($GLOBALS['__acc_guid']) && isset($guid) && is_string($guid) && $guid !== '') {
    $GLOBALS['__acc_guid'] = $guid;
}
if (!isset($GLOBALS['__acc_session']) && isset($session) && is_object($session)) {
    $GLOBALS['__acc_session'] = $session;
}
if (!isset($GLOBALS['__acc_pdo']) && isset($connection2) && is_object($connection2)) {
    $GLOBALS['__acc_pdo'] = $connection2;
}


/*
 * __m() is Gibbon's module-domain translator. Fall back to the core __()
 * (or the plain string) so these helpers never fatal if it is missing.
 */
if (!function_exists('__m')) {
    function __m($text, $params = [], $domain = null) {
        if (function_exists('__')) {
            return $params ? __($text, $params) : __($text);
        }
        return $params ? strtr($text, $params) : $text;
    }
}

// ===========================
// LEGACY FUNCTIONS (gacc_*)
// ===========================
function gacc_param($key, $default=null) {
    if (isset($_POST[$key])) return trim($_POST[$key]);
    if (isset($_GET[$key]))  return trim($_GET[$key]);
    return $default;
}
function gacc_h($s) { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }
function gacc_money($n) { return number_format((float)$n, 2); }
function gacc_head($title='Accounting') {
    accounting_page_open(function_exists('__m') ? __m($title) : $title);
}
function gacc_foot() {
    accounting_page_close();
}

/* Figure out the router target (q) for the current page */
function gacc_self_q() {
    if (!empty($_GET['q'])) return $_GET['q'];
    $file = basename($_SERVER['PHP_SELF']);
    return '/modules/ERP Fees/'.$file;
}

/* Open/close a GET form that goes through the Gibbon router */
function gacc_form_open_get() {
    echo "<form method='get' action='index.php' class='no-print' style='margin:0 0 15px'>";
    echo "<input type='hidden' name='q' value='".gacc_h(gacc_self_q())."'>";
}
function gacc_form_close() {
    echo "</form>";
}

/* Date filters (GET) */
function gacc_filter_dates() {
    $from = gacc_h(gacc_param('from', date('Y-m-01')));
    $to   = gacc_h(gacc_param('to', date('Y-m-d')));
    gacc_form_open_get();
    echo __m('From') . ": <input type='date' name='from' value='{$from}'> ";
    echo __m('To') . ": <input type='date' name='to' value='{$to}'> ";
    echo '<button>' . __m('Apply') . '</button>';
    gacc_form_close();
}
function gacc_filter_asof() {
    $asof = gacc_h(gacc_param('asof', date('Y-m-d')));
    gacc_form_open_get();
    echo __m('As of') . ": <input type='date' name='asof' value='{$asof}'> ";
    echo '<button>' . __m('Apply') . '</button>';
    gacc_form_close();
}

// ==============================
// MODERN FUNCTIONS (accounting_*)
// ==============================

if (!function_exists('accounting_trans')) {
    function accounting_trans(string $english, ?string $arabic = null): string {
        if (function_exists('__')) {
            $translation = __m($english);
            if (is_string($translation) && $translation !== '') {
                return $translation;
            }
        }
        
        if ($arabic !== null && $arabic !== '' && accounting_is_arabic_locale()) {
            return $arabic;
        }
        
        return $english;
    }
}

if (!function_exists('accounting_session_i18n')) {
    /**
     * Current i18n record from the Gibbon session, e.g.
     * ['code' => 'ar_SA', 'rtl' => 'Y']. Resolves the language across
     * Gibbon versions: the injected Session service, the guid-keyed
     * $_SESSION array (found by scan, so the guid is not required),
     * and legacy key fallbacks.
     */
    function accounting_session_i18n(): array {
        $info = ['code' => '', 'rtl' => ''];

        // Modern Gibbon: the Session service injected into module pages.
        $session = $GLOBALS['__acc_session'] ?? ($GLOBALS['session'] ?? null);
        if (is_object($session) && method_exists($session, 'get')) {
            $i18n = $session->get('i18n');
            if (is_array($i18n)) {
                $info['code'] = (string)($i18n['code'] ?? '');
                $info['rtl']  = (string)($i18n['rtl'] ?? '');
            }
        }

        // $_SESSION[$guid]['i18n'] - scan, so the guid key is not needed.
        if ($info['code'] === '' && !empty($_SESSION)) {
            foreach ($_SESSION as $value) {
                if (is_array($value) && isset($value['i18n']['code'])) {
                    $info['code'] = (string)$value['i18n']['code'];
                    $info['rtl']  = (string)($value['i18n']['rtl'] ?? '');
                    break;
                }
            }
        }

        // Legacy fallbacks.
        if ($info['code'] === '') {
            $guid = $GLOBALS['__acc_guid'] ?? ($GLOBALS['guid'] ?? null);
            if (is_string($guid) && $guid !== '' && isset($_SESSION[$guid]['i18n']['code'])) {
                $info['code'] = (string)$_SESSION[$guid]['i18n']['code'];
                $info['rtl']  = (string)($_SESSION[$guid]['i18n']['rtl'] ?? '');
            } else {
                $info['code'] = (string)($_SESSION['gibboni18nCode'] ?? $_SESSION['language'] ?? '');
            }
        }

        return $info;
    }
}

if (!function_exists('accounting_is_rtl')) {
    /**
     * True when the current UI language renders right-to-left. Uses the
     * authoritative rtl flag Gibbon keeps in the session (set from the
     * gibboni18n table), with a language-code check as fallback.
     */
    function accounting_is_rtl(): bool {
        $i18n = accounting_session_i18n();
        if ($i18n['rtl'] === 'Y') return true;
        $code = strtolower($i18n['code']);
        return (bool)preg_match('/^(ar|he|fa|ur|ps|ku|sd)/', $code);
    }
}

if (!function_exists('accounting_is_arabic_locale')) {
    function accounting_is_arabic_locale(): bool {
        static $isArabic = null;
        if ($isArabic !== null) return $isArabic;

        $code = strtolower(accounting_session_i18n()['code']);
        $isArabic = (stripos($code, 'ar') === 0);
        return $isArabic;
    }
}

if (!function_exists('accounting_escape')) {
    function accounting_escape($value): string {
        return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
    }
}

if (!function_exists('accounting_query')) {
    function accounting_query(PDO $pdo, string $sql, array $parameters = []): PDOStatement {
        $statement = $pdo->prepare($sql);
        $statement->execute($parameters);
        return $statement;
    }
}

if (!function_exists('accounting_get')) {
    function accounting_get(string $key, $default = null) {
        return $_GET[$key] ?? $default;
    }
}

if (!function_exists('accounting_post')) {
    function accounting_post(string $key, $default = null) {
        return $_POST[$key] ?? $default;
    }
}

if (!function_exists('accounting_is_post')) {
    function accounting_is_post(): bool {
        return ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';
    }
}

if (!function_exists('accounting_render_alert')) {
    function accounting_render_alert(string $message, string $type = 'info'): string {
        $classes = [
            'success' => 'success',
            'warning' => 'warning',
            'error'   => 'error',
            'info'    => 'message',
        ];
        $class = $classes[$type] ?? $classes['info'];
        return '<div class="'.$class.'" style="margin:10px 0;padding:10px;border-inline-start:4px solid;background:#f5f5f5;">'.
               accounting_escape($message).'</div>';
    }
}

// =====================================================================
// PAGE CHROME: RTL-aware wrapper, shared styling, sibling-tab nav
// =====================================================================

if (!function_exists('accounting_dir')) {
    /** Text direction for the current UI language. */
    function accounting_dir(): string {
        return accounting_is_rtl() ? 'rtl' : 'ltr';
    }
}

if (!function_exists('accounting_absolute_url')) {
    function accounting_absolute_url(): string {
        $session = $GLOBALS['__acc_session'] ?? ($GLOBALS['session'] ?? null);
        if (is_object($session) && method_exists($session, 'get')) {
            $url = $session->get('absoluteURL');
            if (is_string($url) && $url !== '') return rtrim($url, '/');
        }

        // Fallback: derive the base path from the router script location,
        // which also works when Gibbon lives in a subdirectory.
        $script = str_replace('\\', '/', (string)($_SERVER['SCRIPT_NAME'] ?? '/index.php'));
        return rtrim(dirname($script), '/');
    }
}

if (!function_exists('accounting_action_url')) {
    /** Router link for a module-relative entry path (e.g. budget/entry.php). */
    function accounting_action_url(string $entryPath): string {
        return accounting_absolute_url() . '/index.php?q=/modules/ERP Fees/' . ltrim($entryPath, '/');
    }
}

if (!function_exists('accounting_actions_registry')) {
    /** All action rows declared by the module manifest (cached). */
    function accounting_actions_registry(): array {
        static $rows = null;
        if ($rows !== null) return $rows;
        $rows = [];
        $manifest = __DIR__ . '/../manifest.php';
        if (is_file($manifest)) {
            $actionRows = [];
            include $manifest;
            if (is_array($actionRows)) $rows = $actionRows;
        }
        return $rows;
    }
}

if (!function_exists('accounting_current_module_path')) {
    /** Module-relative path of the page being served (e.g. budget/dashboard.php). */
    function accounting_current_module_path(): string {
        $q = (string)($_GET['q'] ?? '');
        if (preg_match('#/modules/ERP Fees/(.+)$#', $q, $m)) return $m[1];
        $self = str_replace('\\', '/', (string)($_SERVER['PHP_SELF'] ?? ''));
        if (preg_match('#/modules/ERP Fees/(.+)$#', $self, $m)) return $m[1];
        return '';
    }
}

if (!function_exists('accounting_tab_labels')) {
    /**
     * Friendly per-page labels for actions whose URLList holds several
     * pages, so each page gets its own distinct tab. Values are msgids.
     */
    function accounting_tab_labels(): array {
        return [
            'ksa/eosb/dashboard.php'  => 'EOSB Dashboard',
            'ksa/eosb/provision.php'  => 'Monthly Provision',
            'ksa/eosb/settlement.php' => 'Settlement',
            'ksa/eosb/config.php'     => 'EOSB Configuration',
            'ksa/vat/settings.php'    => 'VAT Settings',
            'ksa/vat/rates.php'       => 'VAT Rates',
            'ksa/vat/rules.php'       => 'Nationality Rules',
            'ksa/vat/invoice.php'     => 'Fee Invoice Calculator',
            'ksa/vat/returns.php'     => 'VAT Returns',
            'ksa/gosi/settings.php'   => 'GOSI Settings',
            'ksa/gosi/reports.php'     => 'GOSI Reports',
            'payroll/add_employee.php'     => 'Add Employee',
            'payroll/edit_employee.php'    => 'Edit Employee',
            'payroll/import_gibbon_staff.php' => 'Import Staff',
        ];
    }
}

if (!function_exists('accounting_tabs')) {
    /**
     * Horizontal tab bar with the sibling actions of the current page
     * (same manifest category), so users can jump between related screens.
     */
    function accounting_tabs(): string {
        $registry = accounting_actions_registry();
        if (empty($registry)) return '';

        $current = accounting_current_module_path();
        if ($current === '') return '';

        $match = null;
        foreach ($registry as $action) {
            $urls = array_filter(array_map('trim', explode(',', (string)($action['URLList'] ?? ''))));
            if (in_array($current, $urls, true) || ($action['entryURL'] ?? '') === $current) {
                $match = $action;
                break;
            }
        }
        if ($match === null) return '';

        $category = (string)($match['category'] ?? '');
        $siblings = [];
        foreach ($registry as $action) {
            if ((string)($action['category'] ?? '') !== $category) continue;
            if (empty($action['entryURL'])) continue;
            $siblings[] = $action;
        }
        if (count($siblings) < 2) return '';

        usort($siblings, function ($a, $b) {
            return ((float)$a['precedence']) <=> ((float)$b['precedence']);
        });

        $currentFirst = strtok($current, '?');
        $labels = accounting_tab_labels();
        $navLabel = function_exists('__m') ? __m('Related pages') : 'Related pages';
        // Smooth in-module navigation: Gibbon v29 ships HTMX globally and its own
        // main-menu Home link uses hx-boost against #content-wrap (re-initialising
        // page scripts via htmx.onLoad). Reuse that exact mechanism so switching
        // tabs swaps only the content region instead of a full page reload.
        $boost = ' hx-boost="true" hx-target="#content-wrap" hx-select="#content-wrap"'
               . ' hx-swap="outerHTML show:no-scroll swap:0s"';
        $html = '<nav class="acc-tabs" aria-label="'.accounting_escape($navLabel).'">';
        foreach ($siblings as $action) {
            $entry = (string)$action['entryURL'];
            $urls = array_filter(array_map('trim', explode(',', (string)($action['URLList'] ?? ''))));

            // Pages this tab group exposes: the entry page always, plus any
            // extra URL that has a dedicated friendly label (multi-page actions).
            $tabPages = [$entry];
            foreach ($urls as $url) {
                if ($url !== $entry && isset($labels[$url])) $tabPages[] = $url;
            }

            foreach ($tabPages as $pagePath) {
                $moduleFile = __DIR__ . '/../' . $pagePath;
                if (!is_file($moduleFile) || !accounting_can_access($moduleFile)) continue;

                $active = ($pagePath === $currentFirst);
                $msgid = $labels[$pagePath] ?? (string)$action['name'];
                $label = function_exists('__m') ? __m($msgid) : $msgid;
                $html .= '<a href="'.accounting_escape(accounting_action_url($pagePath)).'"'.$boost
                       . ($active ? ' class="acc-tab-active" aria-current="page"' : '') . '>'
                       . accounting_escape($label) . '</a>';
            }
        }
        $html .= '</nav>';
        return $html;
    }
}

if (!function_exists('accounting_chrome_css')) {
    function accounting_chrome_css(): string {
        return <<<'CSS'
.acc-page { margin:0; }
.acc-page[dir=rtl] { text-align:right; font-family:"Segoe UI",Tahoma,Arial,sans-serif; }
.acc-page[dir=rtl] table th, .acc-page[dir=rtl] table td { text-align:right; }
.acc-page[dir=rtl] .acc-num, .acc-page[dir=rtl] td.acc-num, .acc-page[dir=rtl] th.acc-num { direction:ltr; unicode-bidi:embed; }
.acc-page-title { margin:10px 0 16px; font-family:inherit; }
.acc-tabs { display:flex; flex-wrap:wrap; gap:6px; margin:0 0 18px; padding:0 0 0; border-bottom:2px solid #dde3ea; }
.acc-tabs a { padding:8px 14px; border-radius:6px 6px 0 0; background:#f5f7fa; color:#455a64; text-decoration:none; font-weight:600; font-size:0.88em; border:1px solid #dde3ea; border-bottom:none; white-space:nowrap; }
.acc-tabs a:hover:not(.acc-tab-active) { background:#e3f2fd; }
.acc-tabs a.acc-tab-active { background:#1565c0; color:#fff; border-color:#1565c0; }
.acc-grid { display:flex; flex-wrap:wrap; gap:1rem; margin:1rem 0; }
.acc-card { flex:1 1 200px; min-width:200px; background:#fff; border-radius:8px; box-shadow:0 1px 4px rgba(0,0,0,0.10); padding:1rem 1.25rem; border-block-start:3px solid #1565c0; }
.acc-card h3, .acc-card h4 { margin:0 0 6px; font-size:0.85em; text-transform:uppercase; letter-spacing:0.05em; color:#78909c; }
.acc-card .acc-value { font-size:1.5em; font-weight:700; color:#263238; }
.acc-card.acc-ok { border-block-start-color:#2e7d32; }
.acc-card.acc-warn { border-block-start-color:#c62828; }
.acc-toolbar { display:flex; flex-wrap:wrap; gap:8px; align-items:center; margin:0 0 16px; }
.acc-btn { display:inline-flex; align-items:center; gap:6px; padding:8px 16px; border:1px solid #ccd3da; border-radius:6px; background:#f5f7fa; color:#37474f; font-weight:600; font-size:0.9em; cursor:pointer; text-decoration:none; line-height:1.2; }
.acc-btn:hover { background:#e3f2fd; border-color:#90caf9; }
.acc-btn-primary { background:#1565c0; color:#fff; border-color:#1565c0; }
.acc-btn-primary:hover { background:#0d47a1; border-color:#0d47a1; }
.acc-empty { padding:24px; text-align:center; color:#78909c; background:#f5f7fa; border:1px dashed #ccd3da; border-radius:8px; margin:12px 0; }
@media print {
  .acc-tabs, .no-print, .acc-no-print, .acc-toolbar, .acc-print-frame { display:none !important; }
  button, input, select, textarea, .acc-btn { display:none !important; }
  .acc-page { margin:0 !important; padding:0 !important; }
  .acc-card { box-shadow:none !important; border:1px solid #ccd3da !important; break-inside:avoid; }
  .acc-page-title { break-after:avoid; }
  tr, img { break-inside:avoid; }
  a[href]:after { content:"" !important; }
}
CSS;
    }
}

if (!function_exists('accounting_print_script')) {
    /**
     * Module-wide print helper, injected once per page by
     * accounting_page_open(). Exposes accountingPrint(selector, title) which
     * prints ONLY the chosen subtree (default .acc-page) inside a clean,
     * chrome-free iframe: Gibbon's navbar/sidebar and the module tabs/buttons
     * are never part of the printout. It copies the page's own <style> and
     * <link rel=stylesheet> sheets so report-specific CSS (e.g. the payslip)
     * is preserved, and honours the current direction/language for RTL.
     */
    function accounting_print_script(): string {
        return <<<'JS'
<script>
function accountingPrint(selector, title) {
    selector = selector || '.acc-page';
    var src = document.querySelector(selector);
    if (!src) { window.print(); return; }
    var styles = '', links = '', i, nodes;
    nodes = document.getElementsByTagName('style');
    for (i = 0; i < nodes.length; i++) { styles += nodes[i].innerHTML; }
    nodes = document.querySelectorAll('link[rel="stylesheet"]');
    for (i = 0; i < nodes.length; i++) { links += '<link rel="stylesheet" href="' + nodes[i].href + '">'; }
    var dir = src.getAttribute('dir') || document.documentElement.getAttribute('dir') || 'ltr';
    var lang = document.documentElement.getAttribute('lang') || 'en';
    var frame = document.createElement('iframe');
    frame.className = 'acc-print-frame';
    frame.setAttribute('aria-hidden', 'true');
    frame.style.cssText = 'position:fixed;right:0;bottom:0;width:0;height:0;border:0;';
    document.body.appendChild(frame);
    var doc = frame.contentWindow.document;
    doc.open();
    doc.write('<!DOCTYPE html><html lang="' + lang + '" dir="' + dir + '"><head><meta charset="utf-8">'
        + '<title>' + (title || document.title) + '</title>' + links
        + '<style>' + styles + '</style>'
        + '<style>@media print{.acc-tabs,.no-print,.acc-no-print,.acc-toolbar,.acc-print-frame,button,input,select,textarea,.acc-btn{display:none!important;}}'
        + 'html,body{margin:0!important;padding:0!important;background:#fff!important;}'
        + '.acc-page{margin:0!important;padding:0!important;}</style>'
        + '</head><body>' + src.outerHTML + '</body></html>');
    doc.close();
    var printed = false;
    function accDoPrint() {
        if (printed) return;
        printed = true;
        try { frame.contentWindow.focus(); frame.contentWindow.print(); }
        catch (e) { window.print(); }
        setTimeout(function () { if (frame.parentNode) { frame.parentNode.removeChild(frame); } }, 1500);
    }
    frame.onload = function () { setTimeout(accDoPrint, 120); };
    setTimeout(accDoPrint, 800);
}
</script>
JS;
    }
}

if (!function_exists('accounting_print_button')) {
    /**
     * Renders a consistent Print button that prints just $selector (default
     * the whole module content area) via accountingPrint(). $label is passed
     * through __m() so it localises; $title sets the printed document title.
     */
    function accounting_print_button(string $selector = '.acc-page', string $label = 'Print', string $title = ''): string {
        $text = function_exists('__m') ? __m($label) : $label;
        $onclick = 'accountingPrint(' . json_encode($selector) . ($title !== '' ? ', ' . json_encode($title) : '') . ')';
        return '<button type="button" class="acc-btn acc-btn-primary no-print" onclick="' . accounting_escape($onclick) . '">'
             . '<span aria-hidden="true">&#128424;&#65039;</span> ' . accounting_escape($text) . '</button>';
    }
}

if (!function_exists('accounting_nav_boost_script')) {
    /**
     * Progressive enhancement for smooth, reload-free navigation across the
     * whole module. Gibbon v29 ships HTMX globally, re-initialises page scripts
     * on every swap via htmx.onLoad (resources/assets/js/core.js), and its own
     * main-menu Home link uses hx-boost against #content-wrap. We reuse that
     * exact mechanism: boost in-module navigation links (tabs already carry the
     * attributes server-side; this covers table actions and other internal
     * links) so clicking them swaps just the content region.
     *
     * Safety rails - an unboosted full reload is always the fallback:
     *  - only <a> links are boosted; forms keep normal submits (file uploads,
     *    POST/redirect flows and flash messages stay exactly as before)
     *  - downloads are skipped (export=csv, [download], [target])
     *  - links leaving /modules/ERP Fees/ are skipped
     *  - anchors that already carry any hx-* attribute are left untouched
     *  - complete no-op when HTMX is not present
     * The listener is bound once (window flag survives #content-wrap swaps), so
     * re-execution of this inline script on each swap cannot stack listeners.
     */
    function accounting_nav_boost_script(): string {
        return <<<'JS'
<script>
(function () {
    if (typeof htmx === 'undefined') return;
    var SWAP = 'outerHTML show:no-scroll swap:0s';
    function boostIn(scope) {
        var root = scope || document;
        if (!root.querySelectorAll) return;
        var links = root.querySelectorAll('#content-wrap a[href], .acc-page a[href]');
        for (var i = 0; i < links.length; i++) {
            var a = links[i];
            if (a.getAttribute('hx-boost') !== null) continue;
            if (a.hasAttribute('target') || a.hasAttribute('download')) continue;
            var href = a.getAttribute('href') || '';
            if (!href || href.charAt(0) === '#') continue;
            if (/^(mailto:|tel:|javascript:|data:)/i.test(href)) continue;
            if (/[?&]export=csv/i.test(href)) continue;
            if (href.indexOf('/modules/ERP Fees/') === -1) continue;
            var managed = false;
            for (var j = 0; j < a.attributes.length; j++) {
                if (a.attributes[j].name.indexOf('hx-') === 0) { managed = true; break; }
            }
            if (managed) continue;
            a.setAttribute('hx-boost', 'true');
            a.setAttribute('hx-target', '#content-wrap');
            a.setAttribute('hx-select', '#content-wrap');
            a.setAttribute('hx-swap', SWAP);
        }
        try { htmx.process(root); } catch (e) {}
    }
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', function () { boostIn(document); });
    } else {
        boostIn(document);
    }
    if (!window.__accNavBoostBound) {
        window.__accNavBoostBound = true;
        document.body.addEventListener('htmx:afterSettle', function () { boostIn(document); });
    }
})();
</script>
JS;
    }
}

if (!function_exists('accounting_page_open')) {
    /**
     * Opens the RTL-aware page wrapper (direction follows the UI language),
     * prints the page title and the sibling-tab navigation. The wrapper is
     * closed automatically on shutdown or via accounting_page_close().
     */
    function accounting_page_open(string $title = '', bool $withTabs = true): void {
        if (!empty($GLOBALS['__acc_chrome_open'])) return;
        $GLOBALS['__acc_chrome_open'] = true;

        $dir = accounting_dir();
        echo '<style>' . accounting_chrome_css() . '</style>';
        echo accounting_print_script();
        echo accounting_nav_boost_script();
        echo '<div class="acc-page' . ($dir === 'rtl' ? ' acc-rtl' : '') . '" dir="' . $dir . '">';
        if ($title !== '') {
            echo '<h2 class="acc-page-title">' . accounting_escape($title) . '</h2>';
        }
        if ($withTabs) echo accounting_tabs();

        register_shutdown_function('accounting_page_close');
    }
}

if (!function_exists('accounting_page_close')) {
    function accounting_page_close(): void {
        if (empty($GLOBALS['__acc_chrome_open'])) return;
        $GLOBALS['__acc_chrome_open'] = false;
        echo '</div>';
    }
}

if (!function_exists('accounting_should_export_csv')) {
    function accounting_should_export_csv(): bool {
        return strtolower((string)accounting_get('export', '')) === 'csv';
    }
}

if (!function_exists('accounting_export_link')) {
    function accounting_export_link(array $params = []): string {
        $query = array_merge($_GET, $params);
        return '?'.http_build_query($query, '', '&', PHP_QUERY_RFC3986);
    }
}

if (!function_exists('accounting_export_csv')) {
    function accounting_export_csv(string $filename, array $columns, array $rows): void {
        if (strtolower(substr($filename, -4)) !== '.csv') {
            $filename .= '.csv';
        }
        
        if (!headers_sent()) {
            header('Content-Type: text/csv; charset=UTF-8');
            header('Content-Disposition: attachment; filename="'.$filename.'"');
            header('Pragma: no-cache');
            header('Expires: 0');
        }
        
        $output = fopen('php://output', 'wb');
        if ($output === false) {
            throw new RuntimeException('Unable to open output stream for CSV export.');
        }
        
        $headerRow = array_map(static function($column) {
            return (string)($column['label'] ?? $column['key'] ?? '');
        }, $columns);
        fputcsv($output, $headerRow);
        
        foreach ($rows as $row) {
            $line = [];
            foreach ($columns as $column) {
                $value = '';
                if (isset($column['value']) && is_callable($column['value'])) {
                    $value = $column['value']($row, $column);
                } elseif (isset($column['key']) && is_array($row) && array_key_exists($column['key'], $row)) {
                    $value = $row[$column['key']];
                }
                
                if (is_float($value)) {
                    $value = number_format($value, 2, '.', '');
                } elseif (is_array($value)) {
                    $value = json_encode($value, JSON_UNESCAPED_UNICODE);
                }
                
                $line[] = (string)$value;
            }
            fputcsv($output, $line);
        }
        
        fclose($output);
        exit;
    }
}

if (!function_exists('accounting_module_path')) {
    function accounting_module_path(string $absoluteFile): string {
        $file = basename($absoluteFile);
        if (strpos($file, '.php') === false) {
            return '/modules/ERP Fees/'.$file;
        }
        
        $realFile = realpath($absoluteFile) ?: $absoluteFile;
        $moduleRoot = realpath(__DIR__.'/..') ?: dirname(__DIR__);
        
        if ($moduleRoot !== false) {
            $moduleRoot = rtrim(str_replace('\\', '/', $moduleRoot), '/');
            $realFileNormalised = str_replace('\\', '/', $realFile);
            
            if (strpos($realFileNormalised, $moduleRoot) === 0) {
                $relative = substr($realFileNormalised, strlen($moduleRoot));
                return '/modules/ERP Fees'.($relative ?: '/'.$file);
            }
        }
        
        return '/modules/ERP Fees/'.$file;
    }
}

if (!function_exists('accounting_can_access')) {
    function accounting_can_access(string $absoluteFile): bool {
        if (!function_exists('isActionAccessible')) {
            return true;
        }

        $guid = $GLOBALS['__acc_guid'] ?? ($GLOBALS['guid'] ?? null);
        if (!is_string($guid) || $guid === '') return true;

        $connection = $GLOBALS['__acc_pdo'] ?? ($GLOBALS['connection2'] ?? $GLOBALS['pdo'] ?? $GLOBALS['gibbonAccountingPDO'] ?? null);
        if (!($connection instanceof PDO)) return true;

        return isActionAccessible($guid, $connection, accounting_module_path($absoluteFile)) === true;
    }
}

if (!function_exists('accounting_require_action')) {
    function accounting_require_action(string $absoluteFile): void {
        if (!accounting_can_access($absoluteFile)) {
            http_response_code(403);
            echo accounting_render_alert(
                accounting_trans('You do not have access to this action.', 'ليس لديك حق الوصول إلى هذا الإجراء.'),
                'error'
            );
            exit;
        }
    }
}

if (!function_exists('accounting_page_guard')) {
    /**
     * One-line security gate for module pages: requires a logged-in user,
     * then enforces the Gibbon action permission for this file.
     */
    function accounting_page_guard(string $absoluteFile): void {
        $session = $GLOBALS['__acc_session'] ?? ($GLOBALS['session'] ?? null);
        if (is_object($session) && method_exists($session, 'has') && $session->has('username') == false) {
            header('Location: ' . $session->get('absoluteURL') . '/index.php');
            exit;
        }
        accounting_require_action($absoluteFile);
    }
}

if (!function_exists('accounting_log_exception')) {
    function accounting_log_exception(string $context, Throwable $exception): void {
        error_log($context.': '.$exception->getMessage());
    }
}

if (!function_exists('accounting_handle_exception')) {
    function accounting_handle_exception(string $context, Throwable $exception, string $publicMessage, string $type = 'error'): string {
        accounting_log_exception($context, $exception);
        return accounting_render_alert($publicMessage, $type);
    }
}
