<?php
namespace PHPMaker2024\FIMS;
@session_start();

// Closing Balance Entry — year-end Revenue/Expense sweep, mirrors opening-balance-page.php.
// Built via GET /closing_balance (preview) and POST /closing_balance (close & post).
$_cb_api = rtrim((string) Config('API.FIMS_URL'), '/');
$_cb_api = preg_match('~/api$~', $_cb_api) ? $_cb_api : $_cb_api . '/api';
?>

<link rel="stylesheet" href="<?php echo GetUrl('_shared/css/nha-fims.css'); ?>?v=<?php echo @filemtime(dirname(__DIR__, 2) . '/_shared/css/nha-fims.css'); ?>" />

<style>
    #cb-root :is(.nha-mono, .nha-amt, .u-font-mono, .fims-mono, .amt-cell, .cb-amount, .cb-status-value) { font-family: var(--font-body); font-variant-numeric: tabular-nums; } /* plain zero, no dotted-zero glyph */
    /* All colours come from the shared theme tokens (_shared/css/custom.css), which switch by themselves in dark mode. */
    /* page-only: the header, filters and page banner come from nha-fims.css; the status cards, preview table, banners, buttons
       and the Announce modal below are this page's own look (no inline styles in the markup — everything is here) */
    #cb-root .cb-header { text-align: center; margin: 0 0 20px; }
    #cb-root .cb-header .cb-title { font-weight: 700; font-size: var(--fs-lg); color: var(--afims-heading); }
    #cb-root .cb-header .cb-subtitle { font-size: var(--fs-base); color: var(--afims-text-muted); margin-top: 4px; }

    #cb-root .cb-status-bar { display: grid; grid-template-columns: repeat(3, 1fr); gap: 15px; margin-bottom: 20px; }
    @media (max-width: 760px) { #cb-root .cb-status-bar { grid-template-columns: 1fr; } }
    #cb-root .cb-status-item { background: var(--afims-surface); padding: 15px; border-radius: 10px; border: 1px solid var(--afims-border); border-left: 4px solid var(--afims-primary); }
    #cb-root .cb-status-label { font-size: var(--fs-xs); color: var(--afims-text-muted); font-weight: 700; text-transform: uppercase; letter-spacing: .04em; margin-bottom: 5px; }
    #cb-root .cb-status-value { font-size: var(--fs-lg); color: var(--afims-heading); font-weight: 700; }
    #cb-root .cb-status-value.income { color: var(--afims-success-hover); }
    #cb-root .cb-status-value.loss { color: var(--afims-danger-text); }

    #cb-root .cb-tbl-wrapper { overflow-x: auto; margin-bottom: 20px; background: var(--afims-surface); border: 1px solid var(--afims-border); border-radius: 10px; }
    #cb-root .cb-tbl-scroll { max-height: 70vh; overflow-y: auto; }
    #cb-root .cb-tbl { width: 100%; border-collapse: collapse; color: var(--afims-text); }
    #cb-root .cb-tbl thead th { background: var(--afims-heading-fill); color: var(--afims-text-on-dark); padding: 11px 12px; text-align: left; font-weight: 700; font-size: var(--fs-xs); text-transform: uppercase; letter-spacing: .04em; position: sticky; top: 0; z-index: 2; }
    #cb-root .cb-tbl tbody tr:hover td { background: var(--afims-primary-soft); }
    #cb-root .cb-tbl td { padding: 10px 12px; border-bottom: 1px solid var(--afims-border); font-size: var(--fs-base); }
    #cb-root .cb-tbl .cb-section-row td { background: var(--afims-surface-subtle); color: var(--afims-heading); font-weight: 600; }
    #cb-root .cb-tbl .cb-subtotal-row td { background: var(--afims-surface-subtle); font-weight: 600; border-top: 2px solid var(--afims-border-strong); }
    #cb-root .cb-tbl .cb-net-row td { background: var(--afims-heading-fill); color: var(--afims-text-on-dark); font-weight: 700; border-bottom: 0; }
    #cb-root .cb-tbl .cb-net-row { position: sticky; bottom: 0; z-index: 1; }
    #cb-root .cb-tbl thead th:nth-child(1) { width: 20%; }
    #cb-root .cb-tbl thead th:nth-child(2) { width: 40%; }
    #cb-root .cb-tbl thead th:nth-child(n+3) { width: 20%; text-align: right; }
    #cb-root .cb-tbl td.cb-empty { text-align: center; color: var(--afims-text-muted, #62657E); padding: 30px; }

    @media print { #cb-root .cb-tbl-scroll { max-height: none; overflow-y: visible; } }

    #cb-root .cb-amount { text-align: right; }
    #cb-root .cb-reload-group { align-self: flex-end; }
    #cb-root #cb-reload { align-self: flex-start; padding: 8px 16px; }

    #cb-root .cb-error { background: var(--afims-danger-soft); border-left: 4px solid var(--afims-danger); color: var(--afims-danger-text); padding: 12px; border-radius: 6px; margin-bottom: 15px; font-size: var(--fs-base); display: none; }
    #cb-root .cb-error.show { display: block; }
    #cb-root .cb-locked-banner.show { display: block; }
    #cb-root .cb-locked-banner { display: none; background: var(--afims-danger-soft); border-left: 4px solid var(--afims-danger); color: var(--afims-danger-text); padding: 12px; border-radius: 6px; margin-bottom: 15px; }
    #cb-root .cb-unposted-banner { display: none; background: var(--afims-danger-soft); border-left: 4px solid var(--afims-danger); color: var(--afims-danger-text); padding: 12px; border-radius: 6px; margin-bottom: 15px; font-size: var(--fs-base); }
    #cb-root .cb-unposted-banner.show { display: block; }
    #cb-root .cb-unposted-banner ul { margin: 8px 0 0; padding-left: 20px; }

    /* Closing-scheduled banner (amber) + the Announce modal */
    #cb-root .cb-schedule-banner { display: none; background: var(--afims-warning-soft, #FEF3C7); border-left: 4px solid var(--afims-warning, #F59E0B); color: var(--afims-warning-text, #92400E); padding: 12px; border-radius: 6px; margin-bottom: 15px; font-size: var(--fs-base); }
    #cb-root .cb-schedule-banner.show { display: block; }
    #cb-announce-modal.cb-modal-overlay { display: none; position: fixed; inset: 0; background: rgba(0,0,0,.45); z-index: 1000; align-items: center; justify-content: center; }
    #cb-announce-modal.cb-modal-overlay.show { display: flex; }
    #cb-announce-modal .cb-modal { background: var(--afims-surface, #fff); color: var(--afims-text, #1A1B21); width: 460px; max-width: 92vw; border-radius: 12px; padding: 22px 24px; box-shadow: 0 10px 40px rgba(0,0,0,.25); }
    #cb-announce-modal .cb-modal-title { margin: 0 0 6px; font-size: var(--fs-lg); font-weight: 700; }
    #cb-announce-modal .cb-modal-sub { margin: 0 0 16px; font-size: var(--fs-sm); color: var(--afims-text-muted, #62657E); }
    #cb-announce-modal .cb-error { display: none; margin-top: 10px; }
    #cb-announce-modal .cb-error.show { display: block; }
    #cb-announce-modal #cb-announce-date { width: 100%; }
    #cb-announce-modal .cb-modal .cb-buttons { margin-top: 16px; }   /* beats #cb-root .cb-buttons (20px) further down */

    /* Pending-approval banner (amber, like the schedule banner) + the closing-JEV preview modal */
    #cb-root .cb-pending-banner { display: none; background: var(--afims-warning-soft, #FEF3C7); border-left: 4px solid var(--afims-warning, #F59E0B); color: var(--afims-warning-text, #92400E); padding: 12px; border-radius: 6px; margin-bottom: 15px; font-size: var(--fs-base); }
    #cb-root .cb-pending-banner.show { display: block; }
    #cb-root .cb-pending-link { color: var(--afims-primary-text, #0035A9); font-weight: 600; text-decoration: none; margin-left: 6px; white-space: nowrap; }
    #cb-root .cb-pending-link:hover { text-decoration: underline; }
    #cb-jev-modal.cb-modal-overlay { display: none; position: fixed; inset: 0; background: rgba(0,0,0,.45); z-index: 1000; align-items: center; justify-content: center; }
    #cb-jev-modal.cb-modal-overlay.show { display: flex; }
    #cb-jev-modal .cb-modal.cb-modal-wide { background: var(--afims-surface, #fff); color: var(--afims-text, #1A1B21); width: 680px; max-width: 94vw; border-radius: 12px; padding: 22px 24px; box-shadow: 0 10px 40px rgba(0,0,0,.25); }
    #cb-jev-modal .cb-modal-title { margin: 0 0 6px; font-size: var(--fs-lg); font-weight: 700; }
    #cb-jev-modal .cb-modal-sub { margin: 0 0 14px; font-size: var(--fs-sm); color: var(--afims-text-muted, #62657E); }
    #cb-jev-modal .cb-jev-tbl-wrap { max-height: 46vh; overflow-y: auto; border: 1px solid var(--afims-border); border-radius: 8px; }
    #cb-jev-modal table.cb-jev-tbl { width: 100%; border-collapse: collapse; font-size: var(--fs-base); }
    #cb-jev-modal .cb-jev-tbl thead th { position: sticky; top: 0; background: var(--afims-heading-fill); color: var(--afims-text-on-dark); text-align: left; padding: 9px 12px; font-size: var(--fs-xs); text-transform: uppercase; letter-spacing: .04em; }
    #cb-jev-modal .cb-jev-tbl td { padding: 8px 12px; border-bottom: 1px solid var(--afims-border); }
    #cb-jev-modal .cb-jev-tbl .cb-amt { text-align: right; font-variant-numeric: tabular-nums; }
    #cb-jev-modal .cb-jev-tbl tfoot td { font-weight: 700; border-top: 2px solid var(--afims-border-strong); background: var(--afims-surface-subtle); }
    #cb-jev-modal .cb-error { display: none; margin-top: 10px; }
    #cb-jev-modal .cb-error.show { display: block; }
    #cb-jev-modal .cb-modal .cb-buttons { margin-top: 16px; }
    #cb-root .cb-reverse-btn { margin-left: 10px; padding: 4px 12px; border: 0; border-radius: 6px; background: var(--afims-danger); color: var(--afims-text-on-dark); cursor: pointer; font-size: var(--fs-sm); }

    #cb-root .cb-buttons { display: flex; gap: 10px; margin-top: 20px; }
    #cb-root .cb-buttons button { height: 38px; padding: 0 20px; border-radius: 8px; font-weight: 600; cursor: pointer; font-size: var(--fs-base); }
    #cb-root .cb-btn-primary { background: var(--afims-heading-fill); color: var(--afims-text-on-dark); border: 1px solid var(--afims-heading-fill); }
    #cb-root .cb-btn-primary:hover:not(:disabled) { filter: brightness(1.15); }
    #cb-root .cb-btn-primary:disabled { opacity: .5; cursor: not-allowed; }
    #cb-root .cb-btn-secondary { background: var(--afims-surface); color: var(--afims-text); border: 1px solid var(--afims-border); }
    #cb-root .cb-btn-secondary:hover { background: var(--afims-surface-subtle); }
    html.afims-dark[data-bs-theme="dark"] #cb-root .cb-btn-primary { background: var(--afims-primary); border-color: var(--afims-primary); }

    #cb-root .cb-info-box { background: var(--afims-primary-soft); border-left: 4px solid var(--afims-primary); color: var(--afims-text); padding: 12px; border-radius: 6px; margin-bottom: 15px; font-size: var(--fs-base); display: none; }
    #cb-root .cb-info-box.show { display: block; }
    #cb-root .cb-info-box.cb-success { background: var(--afims-success-soft); border-left-color: var(--afims-success); color: var(--afims-success-hover); white-space: pre-line; }

    #cb-root .cb-loading { text-align: center; padding: 60px 20px; color: var(--afims-text-muted); }
    #cb-root .cb-spinner { border: 4px solid var(--afims-primary-soft); border-top-color: var(--afims-primary); border-radius: 50%; width: 50px; height: 50px; animation: cb-spin 1s linear infinite; margin: 0 auto 20px; }
    @keyframes cb-spin { 0% { transform: rotate(0deg); } 100% { transform: rotate(360deg); } }
    /* .no-print in print comes from nha-fims.css */
</style>

<div id="cb-root" class="nha-root">

    <!-- HEADER (same banner as User Access: app-page-header in _shared/css/nha-fims.css) -->
    <div class="app-page-header no-print">
        <div class="app-page-header-icon">
            <svg width="22" height="22" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                <path stroke-linecap="round" stroke-linejoin="round" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/>
            </svg>
        </div>
        <div>
            <h1 class="app-page-title">Closing Balance Entry</h1>
            <p class="app-page-subtitle">Zero out Revenue and Expense accounts at year end and sweep the net to Government Equity.</p>
        </div>
    </div>

    <!-- INFO & STATUS -->
    <div class="cb-header no-print">
        <div class="cb-title">Closing Entry for Fiscal Year <span id="cb-fy">2026</span></div>
        <div class="cb-subtitle">Zero out Revenue &amp; Expense accounts and sweep the net to Government Equity</div>
    </div>

    <!-- ERROR BANNER -->
    <div id="cb-error" class="cb-error no-print">
        <strong>Error:</strong> <span id="cb-error-msg">Failed to load data.</span>
    </div>

    <!-- INFO BANNER -->
    <div id="cb-info" class="cb-info-box no-print show">
        ℹ️ This preview is computed live from posted General Ledger activity for the selected fiscal year/book — nothing here is typed in by hand. "Prepare Closing Entry" creates it as a draft Journal Entry Voucher; the year is closed once that JEV is approved &amp; posted.
    </div>

    <!-- SUCCESS BANNER — inline, not a JS alert() popup, which browsers can silently suppress -->
    <div id="cb-success" class="cb-info-box cb-success no-print">
        <strong>✓ Success:</strong> <span id="cb-success-msg"></span>
    </div>

    <!-- STATUS LOCKED BANNER -->
    <div id="cb-locked-banner" class="cb-locked-banner">
        <strong>Closed:</strong> This fiscal year has already been closed. <span id="cb-locked-jev"></span> To redo it, that entry must be reversed first.
        <button type="button" id="cb-reverse-btn" class="cb-reverse-btn">Reverse →</button>
    </div>

    <!-- UNPOSTED JEVs WARNING — closing is blocked until these are posted or reversed -->
    <div id="cb-unposted" class="cb-unposted-banner no-print">
        <strong>Cannot close yet:</strong> <span id="cb-unposted-msg"></span>
        <ul id="cb-unposted-list"></ul>
    </div>

    <!-- CLOSING SCHEDULED banner — set by "Announce Closing": the deadline Accounting was notified of -->
    <div id="cb-schedule-banner" class="cb-schedule-banner no-print">
        <strong>⏳ Closing announced:</strong> <span id="cb-schedule-msg"></span>
    </div>

    <!-- PENDING-APPROVAL banner — a closing JEV exists as a draft / in the approval chain, not yet posted -->
    <div id="cb-pending-banner" class="cb-pending-banner no-print">
        <strong>⏳ Closing entry pending approval:</strong> <span id="cb-pending-msg"></span>
        <a id="cb-pending-link" class="cb-pending-link" href="JournalEntryVoucher">Open in Journal Entry Vouchers →</a>
    </div>

    <!-- FILTERS -->
    <div class="nha-filters no-print">
        <div class="nha-filter-row">
            <div class="nha-filter-group">
                <label class="nha-filter-label" for="cb-filter-fy">Fiscal Year</label>
                <select id="cb-filter-fy" class="nha-filter-select"></select>
            </div>
            <div class="nha-filter-group">
                <label class="nha-filter-label" for="cb-filter-book">Book</label>
                <select id="cb-filter-book" class="nha-filter-select">
                    <option value="">Select a book…</option>
                </select>
            </div>
            <div class="nha-filter-group cb-reload-group">
                <button type="button" id="cb-reload" class="nha-btn-primary">Reload</button>
            </div>
        </div>
    </div>

    <!-- STATUS BAR -->
    <div class="cb-status-bar no-print" id="cb-status-bar">
        <div class="cb-status-item">
            <div class="cb-status-label">Total Revenue</div>
            <div class="cb-status-value" id="cb-total-revenue">0.00</div>
        </div>
        <div class="cb-status-item">
            <div class="cb-status-label">Total Expense</div>
            <div class="cb-status-value" id="cb-total-expense">0.00</div>
        </div>
        <div class="cb-status-item">
            <div class="cb-status-label">Net Income / (Loss)</div>
            <div class="cb-status-value" id="cb-net-income">0.00</div>
        </div>
    </div>

    <!-- LOADING STATE -->
    <div id="cb-loading" class="cb-loading" hidden>
        <div class="cb-spinner"></div>
        <div class="u-text-md">Loading closing preview...</div>
    </div>

    <!-- FORM TABLE -->
    <div id="cb-form" hidden>
        <div class="cb-tbl-wrapper">
            <div class="cb-tbl-scroll">
                <table class="cb-tbl">
                    <thead>
                        <tr>
                            <th>Account</th>
                            <th>Description</th>
                            <th>Current Balance</th>
                            <th>Closing Entry</th>
                        </tr>
                    </thead>
                    <tbody id="cb-tbody">
                        <!-- Rows generated by JS -->
                    </tbody>
                </table>
            </div>
        </div>

        <div class="cb-buttons no-print">
            <button type="button" id="cb-close-btn" class="cb-btn-primary" title="Review the closing entry, then create it for approval" disabled>Prepare Closing Entry →</button>
            <button type="button" id="cb-announce-btn" class="cb-btn-secondary" title="Notify Accounting that this book will be closed, and give them a deadline to post/approve pending JEVs">📢 Announce Closing</button>
            <button type="button" id="cb-cancel-btn" class="cb-btn-secondary">Cancel</button>
        </div>
    </div>

    <!-- CLOSING-JEV PREVIEW modal — shows the exact entry that will be created, before it's submitted for approval -->
    <div id="cb-jev-modal" class="cb-modal-overlay no-print">
        <div class="cb-modal cb-modal-wide">
            <h3 class="cb-modal-title">Closing Journal Entry — review before you create it</h3>
            <p class="cb-modal-sub">This is the entry that will be created as a <strong>draft</strong>. It goes through the normal JEV approval chain (Section Chief → Division Manager → Department Manager); the year is closed only once it is approved &amp; posted. Nothing is posted yet.</p>
            <div class="cb-jev-tbl-wrap">
                <table class="cb-jev-tbl">
                    <thead>
                        <tr><th>Account</th><th>Code</th><th class="cb-amt">Debit</th><th class="cb-amt">Credit</th></tr>
                    </thead>
                    <tbody id="cb-jev-lines"></tbody>
                    <tfoot>
                        <tr><td colspan="2">Total</td><td class="cb-amt" id="cb-jev-td">0.00</td><td class="cb-amt" id="cb-jev-tc">0.00</td></tr>
                    </tfoot>
                </table>
            </div>
            <div id="cb-jev-err" class="cb-error"></div>
            <div class="cb-buttons">
                <button type="button" id="cb-jev-confirm" class="cb-btn-primary">Create Closing JEV (draft) →</button>
                <button type="button" id="cb-jev-cancel" class="cb-btn-secondary">Cancel</button>
            </div>
        </div>
    </div>

    <!-- ANNOUNCE CLOSING modal — pick the target cut-off date/time, then notify Accounting -->
    <div id="cb-announce-modal" class="cb-modal-overlay no-print">
        <div class="cb-modal">
            <h3 class="cb-modal-title">Announce Closing</h3>
            <p class="cb-modal-sub">Notify Accounting that this book will be closed, with a deadline to post or approve any pending Journal Entry Vouchers first. The close itself stays a manual step.</p>
            <label class="nha-filter-label" for="cb-announce-date">Target close date &amp; time</label>
            <input type="datetime-local" id="cb-announce-date" class="nha-filter-select">
            <div id="cb-announce-err" class="cb-error"></div>
            <div class="cb-buttons">
                <button type="button" id="cb-announce-confirm" class="cb-btn-primary">Notify Accounting →</button>
                <button type="button" id="cb-announce-cancel" class="cb-btn-secondary">Cancel</button>
            </div>
        </div>
    </div>

</div>

<script>
(function() {
    'use strict';

    // State
    let accounts = [];
    let isLocked = false;
    let closingLines = [];   // the exact lines the closing entry will create (shown in the preview modal)
    let hasPending = false;  // a closing JEV is already in the approval chain for this FY/book
    const API_URL = '<?= $_cb_api ?>';
    const JWT_TOKEN = window.ew?.API_JWT_TOKEN || '';

    // DOM
    const $fy = document.getElementById('cb-filter-fy');
    const $bid = document.getElementById('cb-filter-book');
    const $reload = document.getElementById('cb-reload');
    const $loading = document.getElementById('cb-loading');
    const $form = document.getElementById('cb-form');
    const $tbody = document.getElementById('cb-tbody');
    const $error = document.getElementById('cb-error');
    const $errorMsg = document.getElementById('cb-error-msg');
    const $closeBtn = document.getElementById('cb-close-btn');
    const $cancelBtn = document.getElementById('cb-cancel-btn');
    const $reverseBtn = document.getElementById('cb-reverse-btn');
    const $totalRevenue = document.getElementById('cb-total-revenue');
    const $totalExpense = document.getElementById('cb-total-expense');
    const $netIncome = document.getElementById('cb-net-income');

    function fmt(n) {
        return (Number(n) || 0).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    }

    // Fetch fiscal years for dropdown
    async function loadFiscalYears() {
        try {
            const resp = await fetch(`${API_URL}/fiscal_year/all`, {
                headers: { 'X-Authorization': `Bearer ${JWT_TOKEN}` }
            });
            if (!resp.ok) return;
            const data = await resp.json();
            if (data.success && data.data) {
                data.data.forEach(fy => {
                    $fy.appendChild(Object.assign(document.createElement('option'), {
                        value: fy.fiscal_yr,
                        textContent: `${fy.fiscal_yr}`
                    }));
                });
                $fy.value = new Date().getFullYear();
            }
        } catch (e) {
            console.error('Failed to load fiscal years:', e);
        }
    }

    // Fetch books for dropdown
    async function loadBooks() {
        try {
            const resp = await fetch(`${API_URL}/books/all`, {
                headers: { 'X-Authorization': `Bearer ${JWT_TOKEN}` }
            });
            if (!resp.ok) return;
            const data = await resp.json();
            if (data.success && data.data) {
                data.data.forEach(book => {
                    $bid.appendChild(Object.assign(document.createElement('option'), {
                        value: book.book_id,
                        textContent: book.name
                    }));
                });
            }
        } catch (e) {
            console.error('Failed to load books:', e);
        }
    }

    // Fetch closing preview
    async function loadForm() {
        if (!$bid.value) {
            showError('Select a book to preview its closing entry.');
            return;
        }

        $loading.hidden = false;
        $form.hidden = true;
        $error.classList.remove('show');
        document.getElementById('cb-success').classList.remove('show');
        document.getElementById('cb-locked-banner').classList.remove('show');
        document.getElementById('cb-unposted').classList.remove('show');
        document.getElementById('cb-schedule-banner').classList.remove('show');
        document.getElementById('cb-pending-banner').classList.remove('show');

        try {
            const fy = $fy.value;
            const bid = $bid.value;
            const url = `${API_URL}/closing_balance?fiscal_yr=${fy}&book_id=${bid}`;

            const resp = await fetch(url, {
                headers: { 'X-Authorization': `Bearer ${JWT_TOKEN}` }
            });
            const data = await resp.json();

            if (!data.success) {
                showError(data.message || 'Failed to load closing preview.');
                return;
            }

            accounts = data.data.accounts || [];
            isLocked = data.data.is_locked || false;
            closingLines = data.data.closing_lines || [];
            const pending = data.data.pending_closing_jev || null;
            hasPending = !!pending;

            document.getElementById('cb-fy').textContent = fy;

            $totalRevenue.textContent = fmt(data.data.total_revenue);
            $totalExpense.textContent = fmt(data.data.total_expense);
            const net = Number(data.data.net_income) || 0;
            $netIncome.textContent = fmt(net) + (net < 0 ? ' (Loss)' : '');
            $netIncome.className = 'cb-status-value ' + (net >= 0 ? 'income' : 'loss');

            if (isLocked) {
                document.getElementById('cb-locked-banner').classList.add('show');
                document.getElementById('cb-locked-jev').textContent = `(${data.data.existing_closing_jev?.jev_no})`;
            }

            // A closing JEV already in the approval chain → show it, link to it, and block creating another.
            const $pend = document.getElementById('cb-pending-banner');
            if (hasPending) {
                document.getElementById('cb-pending-msg').textContent =
                    `Closing entry ${pending.jev_no} is awaiting approval (${pending.status}). Approve it to finish closing the year.`;
                $pend.classList.add('show');
            } else {
                $pend.classList.remove('show');
            }

            const unpostedCount = Number(data.data.unposted_count) || 0;
            showUnposted(data.data.unposted_jevs || [], unpostedCount);
            showSchedule(data.data.schedule, unpostedCount);

            renderTable();
            $closeBtn.disabled = isLocked || hasPending || accounts.length === 0 || unpostedCount > 0 || closingLines.length === 0;
            document.getElementById('cb-announce-btn').disabled = isLocked;  // no point announcing an already-closed book
            $loading.hidden = true;
            $form.hidden = false;
        } catch (e) {
            console.error('Load closing preview error:', e);
            showError('Failed to load closing preview.');
        }
    }

    // Warn about JEVs that are not POSTED yet: the closing is computed from posted GL activity only,
    // so closing now would leave them out. The server refuses the close too; this just explains why.
    function showUnposted(rows, count) {
        const $box = document.getElementById('cb-unposted');
        const $list = document.getElementById('cb-unposted-list');
        $list.innerHTML = '';
        if (!count) {
            $box.classList.remove('show');
            return;
        }
        document.getElementById('cb-unposted-msg').textContent =
            `${count} Journal Entry Voucher(s) for this fiscal year/book are not posted yet. Post or reverse them first, otherwise they would be left out of the closing.`;
        rows.forEach(r => {
            const li = document.createElement('li');
            li.textContent = `${r.jev_no} — ${r.status}${r.jev_date ? ' — ' + r.jev_date : ''}${r.particulars ? ' — ' + r.particulars : ''}`;
            $list.appendChild(li);
        });
        if (count > rows.length) {
            const li = document.createElement('li');
            li.textContent = `…and ${count - rows.length} more`;
            $list.appendChild(li);
        }
        $box.classList.add('show');
    }

    // Shows the amber "closing announced" banner when a deadline has been set (Announce Closing).
    function showSchedule(schedule, unpostedCount) {
        const $b = document.getElementById('cb-schedule-banner');
        if (!schedule || !schedule.target_date) { $b.classList.remove('show'); return; }
        const when = schedule.target_date_fmt || String(schedule.target_date);
        const who = schedule.announced_by_name ? ` by ${schedule.announced_by_name}` : '';
        const pending = unpostedCount > 0
            ? ` ${unpostedCount} Journal Entry Voucher(s) still need posting/approval before then.`
            : ' All Journal Entry Vouchers are posted — ready to close.';
        document.getElementById('cb-schedule-msg').textContent =
            `This book is scheduled to be closed on ${when}${who}. Accounting has been notified.${pending}`;
        $b.classList.add('show');
    }

    // ── Announce Closing: pick a target date → notify Accounting ──
    const $announceModal = document.getElementById('cb-announce-modal');
    function openAnnounce() {
        if (!$bid.value) { showError('Select a book first.'); return; }
        const err = document.getElementById('cb-announce-err');
        err.classList.remove('show'); err.textContent = '';
        // Default the picker to one week out at 5:00 PM.
        const d = new Date(); d.setDate(d.getDate() + 7); d.setHours(17, 0, 0, 0);
        const pad = n => String(n).padStart(2, '0');
        document.getElementById('cb-announce-date').value =
            `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}T${pad(d.getHours())}:${pad(d.getMinutes())}`;
        $announceModal.classList.add('show');
    }
    function closeAnnounce() { $announceModal.classList.remove('show'); }

    async function submitAnnounce() {
        const err = document.getElementById('cb-announce-err');
        const target = document.getElementById('cb-announce-date').value;
        if (!target) { err.textContent = 'Please pick a target close date and time.'; err.classList.add('show'); return; }
        const $btn = document.getElementById('cb-announce-confirm');
        $btn.disabled = true;
        try {
            const resp = await fetch(`${API_URL}/closing_balance/announce`, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'X-Authorization': `Bearer ${JWT_TOKEN}` },
                body: JSON.stringify({ fiscal_yr: $fy.value, book_id: $bid.value, target_date: target }),
            });
            const data = await resp.json();
            if (!data.success) { err.textContent = data.message || 'Failed to announce the closing.'; err.classList.add('show'); return; }
            closeAnnounce();
            const $ok = document.getElementById('cb-success');
            document.getElementById('cb-success-msg').textContent = data.message || 'Closing announced. Accounting has been notified.';
            $ok.classList.add('show');
            await loadForm();
        } catch (e) {
            err.textContent = 'Failed to announce the closing.'; err.classList.add('show');
        } finally {
            $btn.disabled = false;
        }
    }

    // Render preview table
    function renderTable() {
        $tbody.innerHTML = '';

        if (accounts.length === 0) {
            const emptyRow = document.createElement('tr');
            emptyRow.innerHTML = `<td colspan="4" class="cb-empty">No Revenue or Expense activity found for this fiscal year/book — nothing to close.</td>`;
            $tbody.appendChild(emptyRow);
            return;
        }

        let currentType = null;
        accounts.forEach(acc => {
            if (acc.account_type !== currentType) {
                currentType = acc.account_type;
                const sectionRow = document.createElement('tr');
                sectionRow.className = 'cb-section-row';
                sectionRow.innerHTML = `<td colspan="4">${currentType}</td>`;
                $tbody.appendChild(sectionRow);
            }

            const current = currentType === 'Revenue'
                ? (acc.current_credit - acc.current_debit)
                : (acc.current_debit - acc.current_credit);
            const closingLabel = acc.closing_debit > 0
                ? `Dr ${fmt(acc.closing_debit)}`
                : `Cr ${fmt(acc.closing_credit)}`;

            const row = document.createElement('tr');
            row.innerHTML = `
                <td>${acc.account_code}</td>
                <td>${acc.account_title}</td>
                <td class="cb-amount">${fmt(current)}</td>
                <td class="cb-amount">${closingLabel}</td>
            `;
            $tbody.appendChild(row);
        });

        // Net row
        const netRow = document.createElement('tr');
        netRow.className = 'cb-net-row';
        netRow.innerHTML = `
            <td colspan="2">NET INCOME / (LOSS) → GOVERNMENT EQUITY</td>
            <td class="cb-amount" colspan="2">${$netIncome.textContent}</td>
        `;
        $tbody.appendChild(netRow);
    }

    // Close the fiscal year
    // ── Closing JEV: review (preview) → create draft → approval chain ──
    const $jevModal = document.getElementById('cb-jev-modal');

    // Open the preview modal showing the exact lines the closing entry will create.
    function openJevPreview() {
        if (!closingLines.length) { showError('Nothing to close for this fiscal year/book.'); return; }
        const err = document.getElementById('cb-jev-err');
        err.classList.remove('show'); err.textContent = '';
        let td = 0, tc = 0;
        document.getElementById('cb-jev-lines').innerHTML = closingLines.map(l => {
            const d = Number(l.debit) || 0, c = Number(l.credit) || 0;
            td += d; tc += c;
            return `<tr><td>${esc(l.account_title || '—')}</td><td>${esc(l.account_code)}</td>`
                + `<td class="cb-amt">${d ? fmt(d) : '-'}</td><td class="cb-amt">${c ? fmt(c) : '-'}</td></tr>`;
        }).join('');
        document.getElementById('cb-jev-td').textContent = fmt(td);
        document.getElementById('cb-jev-tc').textContent = fmt(tc);
        $jevModal.classList.add('show');
    }
    function closeJevPreview() { $jevModal.classList.remove('show'); }

    // Confirm → create the closing entry as a DRAFT (it is NOT posted here; it enters the JEV approval chain).
    async function createClosingJev() {
        const err = document.getElementById('cb-jev-err');
        const $btn = document.getElementById('cb-jev-confirm');
        $btn.disabled = true;
        try {
            const resp = await fetch(`${API_URL}/closing_balance`, {
                method: 'POST',
                headers: { 'X-Authorization': `Bearer ${JWT_TOKEN}`, 'Content-Type': 'application/json' },
                body: JSON.stringify({ fiscal_yr: parseInt($fy.value), book_id: parseInt($bid.value) })
            });
            const data = await resp.json();
            if (!data.success) { err.textContent = data.message || 'Failed to create the closing entry.'; err.classList.add('show'); return; }
            closeJevPreview();
            await loadForm();
            showSuccess(data.message || `Closing entry ${data.data.jev_no} created as a draft — submit it for approval.`);
        } catch (e) {
            err.textContent = 'Failed to create the closing entry.'; err.classList.add('show');
        } finally {
            $btn.disabled = false;
        }
    }

    // Minimal HTML escaper for the preview rows.
    function esc(s) {
        const d = document.createElement('div');
        d.textContent = s == null ? '' : s;
        return d.innerHTML;
    }

    function showError(msg) {
        document.getElementById('cb-success').classList.remove('show');
        $errorMsg.textContent = msg;
        $error.classList.add('show');
        $loading.hidden = true;
        $form.hidden = false;
        $tbody.innerHTML = '';
        $closeBtn.disabled = true;
        document.getElementById('cb-unposted').classList.remove('show');
    }

    // Inline banner instead of alert() — browsers (and some extensions) can silently suppress
    // repeated/unwanted JS dialogs, which made successful actions look like nothing happened.
    function showSuccess(msg) {
        $error.classList.remove('show');
        document.getElementById('cb-success-msg').textContent = msg;
        document.getElementById('cb-success').classList.add('show');
    }

    // Double-click-to-confirm instead of a native confirm() dialog — see showSuccess() comment;
    // confirm() silently returning false when blocked made this button look completely dead.
    // Reverse the posted CLOSING JEV, unlocking this fiscal year/book for re-entry. The backend
    // refuses this if next year already has a posted Opening Balance carried forward from it.
    let reversePending = false;
    async function reverseClosingBalance(ev) {
        const btn = ev.currentTarget;
        if (!reversePending) {
            reversePending = true;
            const originalText = btn.textContent;
            btn.textContent = 'Click again to confirm →';
            setTimeout(() => {
                if (reversePending) {
                    reversePending = false;
                    btn.textContent = originalText;
                }
            }, 4000);
            return;
        }
        reversePending = false;
        btn.textContent = 'Reverse →';

        try {
            const resp = await fetch(`${API_URL}/closing_balance/reverse`, {
                method: 'POST',
                headers: {
                    'X-Authorization': `Bearer ${JWT_TOKEN}`,
                    'Content-Type': 'application/json'
                },
                body: JSON.stringify({ fiscal_yr: parseInt($fy.value), book_id: parseInt($bid.value) })
            });
            const data = await resp.json();
            if (data.success) {
                await loadForm();
                showSuccess(data.message);
            } else {
                showError(data.message || 'Failed to reverse the Closing Entry.');
            }
        } catch (e) {
            console.error('Reverse error:', e);
            showError('Failed to reverse the Closing Entry.');
        }
    }

    // Event listeners
    $reload.addEventListener('click', loadForm);
    $fy.addEventListener('change', loadForm);
    $bid.addEventListener('change', loadForm);
    $closeBtn.addEventListener('click', openJevPreview);
    document.getElementById('cb-jev-confirm').addEventListener('click', createClosingJev);
    document.getElementById('cb-jev-cancel').addEventListener('click', closeJevPreview);
    $jevModal.addEventListener('click', e => { if (e.target === $jevModal) closeJevPreview(); });
    $reverseBtn.addEventListener('click', reverseClosingBalance);
    $cancelBtn.addEventListener('click', () => window.history.back());
    document.getElementById('cb-announce-btn').addEventListener('click', openAnnounce);
    document.getElementById('cb-announce-confirm').addEventListener('click', submitAnnounce);
    document.getElementById('cb-announce-cancel').addEventListener('click', closeAnnounce);
    $announceModal.addEventListener('click', e => { if (e.target === $announceModal) closeAnnounce(); });

    // Init
    (async function init() {
        await Promise.all([loadFiscalYears(), loadBooks()]);
        // Pre-scope from the URL when opened from the Trial Balance's Post-Closing stage
        // (ClosingBalancePage?fiscal_yr=…&book_id=…): select the same Fiscal Year / Book and load its
        // preview straight away, so the two pages stay on the same scope.
        const qp = new URLSearchParams(location.search);
        const qfy = qp.get('fiscal_yr'), qbook = qp.get('book_id');
        if (qfy && [...$fy.options].some(o => o.value === qfy)) $fy.value = qfy;
        if (qbook && [...$bid.options].some(o => o.value === qbook)) { $bid.value = qbook; loadForm(); }
    })();
})();
</script>
