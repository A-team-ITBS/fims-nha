<?php
namespace PHPMaker2024\FIMS;
@session_start();

// Journals — four special journals, tabbed: GJ (General Journal, every posted line in
// fims.general_ledger via fims.v_journals), CKDJ (Check Disbursements Journal, fims.checks),
// ADADJ (Advice to Debit Account Disbursement Journal, fims.ada_releases) and CRDJ (Cash Receipts
// Journal, fims.official_receipts/official_receipt_lines). Read-only — see
// GeneralLedgerService.php and system_docs/ERD/README.md §2.8. Separate module from General
// Ledger (per-account ledger card), Subsidiary Ledger (per-SL-code ledger card) and Trial Balance
// (totals per account).
$_jr_api = rtrim((string) Config('API.FIMS_URL'), '/');
$_jr_api = preg_match('~/api$~', $_jr_api) ? $_jr_api : $_jr_api . '/api';
?>

<link rel="stylesheet" href="/_shared/css/nha-fims.css?v=<?= @filemtime($_SERVER['DOCUMENT_ROOT'] . '/_shared/css/nha-fims.css') ?>" />

<style>
    /* Journals — page-only styles (restyled 2026-12-17). Layout, spacing, type size / weight, cursor and the muted
       colours are u-* classes on the elements. Kept here: the tab button reset, its padding (9px has no token) and the
       colour / underline that change with .active; the tab panels shown by .active; widths with no utility; and the
       2px line above each new receipt in CRDJ (a u-border-2 would also thicken the row's 1px bottom border). */
    #jr-root .jr-tab-btn {
        appearance: none; border: none; background: none; padding: 9px 16px;
        color: var(--afims-text-muted, #62657E);
        border-bottom: 2px solid transparent; margin-bottom: -1px;
    }
    #jr-root .jr-tab-btn.active { color: var(--afims-brand, #1B2B6B); border-bottom-color: var(--afims-brand, #1B2B6B); }
    #jr-root .jr-tab-panel { display: none; }
    #jr-root .jr-tab-panel.active { display: block; }

    #jr-root .jr-filter-acct { width: 160px; }
    /* Period Covered: the group sizes to its two fixed-width date inputs (u-flex-none) so it can't overflow onto Search. */
    #jr-root .jr-period input[type="date"] { width: 140px; }

    #jr-root .nha-tbl tbody tr.jr-or-first { border-top: 2px solid var(--afims-border, #E2E4ED); }
</style>

<div id="jr-root" class="nha-root">

    <!-- ── HEADER ─────────────────────────────────────────── -->
    <!-- same banner as User Access (app-page-header in _shared/css/nha-fims.css) -->
    <div class="app-page-header no-print">
        <div class="app-page-header-icon">
            <svg width="22" height="22" fill="none" viewBox="0 0 24 24" stroke="#fff" stroke-width="1.8">
                <path stroke-linecap="round" stroke-linejoin="round" d="M9 7h6m-6 4h6m-6 4h4M5 3h14a2 2 0 012 2v14a2 2 0 01-2 2H5a2 2 0 01-2-2V5a2 2 0 012-2z"/>
            </svg>
        </div>
        <div>
            <h1 class="app-page-title">Journals</h1>
            <p class="app-page-subtitle">The General, Check Disbursements, ADA Disbursements and Cash Receipts journals — read-only.</p>
        </div>
        <div class="app-page-header-actions">
            <button id="jr-refresh" type="button" class="nha-btn-hdr" title="Refresh">
                <svg width="13" height="13" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/></svg>
                Refresh
            </button>
        </div>
    </div>

    <!-- ── TABS ───────────────────────────────────────────── -->
    <div class="jr-tabs no-print u-flex u-gap-4 u-m-0 u-mb-14 u-border-b">
        <button type="button" class="jr-tab-btn u-cursor-pointer u-text-base u-font-semibold active" data-tab="gj">GJ</button>
        <button type="button" class="jr-tab-btn u-cursor-pointer u-text-base u-font-semibold" data-tab="ckdj">CKDJ</button>
        <button type="button" class="jr-tab-btn u-cursor-pointer u-text-base u-font-semibold" data-tab="adadj">ADADJ</button>
        <button type="button" class="jr-tab-btn u-cursor-pointer u-text-base u-font-semibold" data-tab="crdj">CRDJ</button>
    </div>

    <!-- Error banner (shared across tabs) -->
    <div id="jr-error" class="nha-error u-flex" hidden>
        <svg fill="none" viewBox="0 0 24 24" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/></svg>
        <span id="jr-error-msg">Failed to load data.</span>
    </div>

    <!-- ══ GJ — General Journal ══ -->
    <div id="jr-panel-gj" class="jr-tab-panel active">
        <p class="nha-hint no-print u-m-0 u-mb-14 u-text-muted u-text-base">
            The book of original entry — every posted Journal Entry Voucher line, in order. Read-only;
            posting happens automatically when Accounting approves a Disbursement Voucher.
        </p>

        <div class="nha-filters no-print">
            <div class="nha-filter-row">
                <div class="nha-filter-group">
                    <label class="nha-filter-label">Fiscal Year</label>
                    <select id="jr-filter-fy" class="nha-filter-select">
                        <option value="">All Years</option>
                    </select>
                </div>
                <div class="nha-filter-group">
                    <label class="nha-filter-label">Book</label>
                    <select id="jr-filter-book" class="nha-filter-select"><option value="">All Books</option></select>
                </div>
                <div class="nha-filter-group">
                    <label class="nha-filter-label">Account Code</label>
                    <input type="text" id="jr-filter-account" class="nha-filter-select jr-filter-acct" placeholder="e.g. 2-01-01-010">
                </div>
                <div class="nha-filter-group jr-filter-period u-flex-none u-min-w-0">
                    <label class="nha-filter-label">Period Covered</label>
                    <div class="jr-period u-flex u-items-center u-gap-6">
                        <input type="date" id="jr-filter-from" class="nha-filter-select u-flex-none" title="From date">
                        <span class="jr-period-dash u-text-muted">–</span>
                        <input type="date" id="jr-filter-to" class="nha-filter-select u-flex-none" title="To date">
                    </div>
                </div>
                <div class="nha-filter-group nha-filter-group-search">
                    <label class="nha-filter-label">Search</label>
                    <div class="nha-filter-search-wrap">
                        <svg class="nha-filter-search-icon" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/>
                        </svg>
                        <input type="text" id="jr-filter-search" class="nha-filter-input" placeholder="JEV number or DV number…">
                    </div>
                </div>
                <div class="nha-filter-group u-ml-auto u-self-end">
                    <button type="button" class="nha-btn" id="jr-print-gj" title="Print the General Journal in the NGAS sheet format for the current filters">
                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="u-mr-6"><path stroke-linecap="round" stroke-linejoin="round" d="M6 9V2h12v7M6 18H4a2 2 0 01-2-2v-5a2 2 0 012-2h16a2 2 0 012 2v5a2 2 0 01-2 2h-2m-12 0v4h12v-4m-12 0h12"/></svg>
                        Print
                    </button>
                </div>
            </div>
        </div>

        <div class="nha-table-wrap">
            <div class="nha-tbl-scroll">
                <table class="nha-tbl">
                    <thead>
                        <tr>
                            <th>Date Transacted</th>
                            <th>JEV No.</th>
                            <th>Source Module</th>
                            <th>Doc Ref No.</th>
                            <th>DV Number</th>
                            <th>Account No.</th>
                            <th>Account Description</th>
                            <th>SL Code</th>
                            <th>Particulars</th>
                            <th>Entry Side</th>
                            <th class="text-end">Amount</th>
                        </tr>
                    </thead>
                    <tbody id="jr-tbody">
                        <tr><td colspan="11"><div class="nha-loader"><div class="nha-spinner-sm"></div> Loading…</div></td></tr>
                    </tbody>
                </table>
            </div>
        </div>
        <div class="nha-pag-wrap">
            <span class="nha-pag-info">Showing <strong><span id="jr-from">0</span>–<span id="jr-to">0</span></strong> of <strong><span id="jr-total">0</span></strong></span>
            <div id="jr-pagination" class="nha-pag-btns"></div>
        </div>
    </div>

    <!-- ══ CKDJ — Check Disbursements Journal ══ -->
    <div id="jr-panel-ckdj" class="jr-tab-panel">
        <p class="nha-hint no-print u-m-0 u-mb-14 u-text-muted u-text-base">
            Every check issued against a Disbursement Voucher, oldest first.
        </p>
        <div class="nha-filters no-print">
            <div class="nha-filter-row">
                <div class="nha-filter-group">
                    <label class="nha-filter-label">Fiscal Year</label>
                    <select id="ckdj-filter-fy" class="nha-filter-select"><option value="">All Years</option></select>
                </div>
                <div class="nha-filter-group">
                    <label class="nha-filter-label">Book</label>
                    <select id="ckdj-filter-book" class="nha-filter-select"><option value="">All Books</option></select>
                </div>
                <div class="nha-filter-group">
                    <label class="nha-filter-label">Account Code</label>
                    <input type="text" id="ckdj-filter-account" class="nha-filter-select jr-filter-acct" placeholder="e.g. 2-01-01-010">
                </div>
                <div class="nha-filter-group jr-filter-period u-flex-none u-min-w-0">
                    <label class="nha-filter-label">Period Covered</label>
                    <div class="jr-period u-flex u-items-center u-gap-6">
                        <input type="date" id="ckdj-filter-from" class="nha-filter-select u-flex-none" title="From date">
                        <span class="jr-period-dash u-text-muted">–</span>
                        <input type="date" id="ckdj-filter-to" class="nha-filter-select u-flex-none" title="To date">
                    </div>
                </div>
                <div class="nha-filter-group nha-filter-group-search">
                    <label class="nha-filter-label">Search</label>
                    <div class="nha-filter-search-wrap">
                        <svg class="nha-filter-search-icon" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/>
                        </svg>
                        <input type="text" id="ckdj-filter-search" class="nha-filter-input" placeholder="Check number, DV number or payee…">
                    </div>
                </div>
                <div class="nha-filter-group u-ml-auto u-self-end">
                    <button type="button" class="nha-btn" id="ckdj-print" title="Print the Check Disbursements Journal in the NGAS register format for the current filters">
                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="u-mr-6"><path stroke-linecap="round" stroke-linejoin="round" d="M6 9V2h12v7M6 18H4a2 2 0 01-2-2v-5a2 2 0 012-2h16a2 2 0 012 2v5a2 2 0 01-2 2h-2m-12 0v4h12v-4m-12 0h12"/></svg>
                        Print
                    </button>
                </div>
            </div>
        </div>
        <div class="nha-table-wrap">
            <div class="nha-tbl-scroll">
                <table class="nha-tbl">
                    <thead>
                        <tr>
                            <th>Check Date</th>
                            <th>Check Number</th>
                            <th>DV Number</th>
                            <th>JEV Number</th>
                            <th>Payee</th>
                            <th>Bank Account</th>
                            <th class="text-end">Amount</th>
                            <th>Status</th>
                        </tr>
                    </thead>
                    <tbody id="ckdj-tbody">
                        <tr><td colspan="8"><div class="nha-loader"><div class="nha-spinner-sm"></div> Loading…</div></td></tr>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- ══ ADADJ — Advice to Debit Account Disbursement Journal ══ -->
    <div id="jr-panel-adadj" class="jr-tab-panel">
        <p class="nha-hint no-print u-m-0 u-mb-14 u-text-muted u-text-base">
            Every payment released via Advice to Debit Account instead of a physical check, oldest first.
        </p>
        <div class="nha-filters no-print">
            <div class="nha-filter-row">
                <div class="nha-filter-group">
                    <label class="nha-filter-label">Fiscal Year</label>
                    <select id="adadj-filter-fy" class="nha-filter-select"><option value="">All Years</option></select>
                </div>
                <div class="nha-filter-group">
                    <label class="nha-filter-label">Book</label>
                    <select id="adadj-filter-book" class="nha-filter-select"><option value="">All Books</option></select>
                </div>
                <div class="nha-filter-group">
                    <label class="nha-filter-label">Account Code</label>
                    <input type="text" id="adadj-filter-account" class="nha-filter-select jr-filter-acct" placeholder="e.g. 2-01-01-010">
                </div>
                <div class="nha-filter-group jr-filter-period u-flex-none u-min-w-0">
                    <label class="nha-filter-label">Period Covered</label>
                    <div class="jr-period u-flex u-items-center u-gap-6">
                        <input type="date" id="adadj-filter-from" class="nha-filter-select u-flex-none" title="From date">
                        <span class="jr-period-dash u-text-muted">–</span>
                        <input type="date" id="adadj-filter-to" class="nha-filter-select u-flex-none" title="To date">
                    </div>
                </div>
                <div class="nha-filter-group nha-filter-group-search">
                    <label class="nha-filter-label">Search</label>
                    <div class="nha-filter-search-wrap">
                        <svg class="nha-filter-search-icon" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/>
                        </svg>
                        <input type="text" id="adadj-filter-search" class="nha-filter-input" placeholder="ADA number, DV number or payee…">
                    </div>
                </div>
                <div class="nha-filter-group u-ml-auto u-self-end">
                    <button type="button" class="nha-btn" id="adadj-print" title="Print the Advice to Debit Account Disbursements Journal in the NGAS register format for the current filters">
                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="u-mr-6"><path stroke-linecap="round" stroke-linejoin="round" d="M6 9V2h12v7M6 18H4a2 2 0 01-2-2v-5a2 2 0 012-2h16a2 2 0 012 2v5a2 2 0 01-2 2h-2m-12 0v4h12v-4m-12 0h12"/></svg>
                        Print
                    </button>
                </div>
            </div>
        </div>
        <div class="nha-table-wrap">
            <div class="nha-tbl-scroll">
                <table class="nha-tbl">
                    <thead>
                        <tr>
                            <th>ADA Date</th>
                            <th>ADA Number</th>
                            <th>DV Number</th>
                            <th>JEV Number</th>
                            <th>Payee</th>
                            <th>Region</th>
                            <th>Bank Account</th>
                            <th class="text-end">Amount</th>
                            <th>Status</th>
                        </tr>
                    </thead>
                    <tbody id="adadj-tbody">
                        <tr><td colspan="9"><div class="nha-loader"><div class="nha-spinner-sm"></div> Loading…</div></td></tr>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- ══ CRDJ — Cash Receipts Journal ══ -->
    <div id="jr-panel-crdj" class="jr-tab-panel">
        <p class="nha-hint no-print u-m-0 u-mb-14 u-text-muted u-text-base">
            Every Official Receipt issued by a collecting officer, oldest first. Not yet posted to
            the General Ledger — a later Journal Entry Voucher journalizes the eventual bank deposit.
        </p>
        <div class="nha-filters no-print">
            <div class="nha-filter-row">
                <div class="nha-filter-group">
                    <label class="nha-filter-label">Fiscal Year</label>
                    <select id="crdj-filter-fy" class="nha-filter-select"><option value="">All Years</option></select>
                </div>
                <div class="nha-filter-group">
                    <label class="nha-filter-label">Book</label>
                    <select id="crdj-filter-book" class="nha-filter-select"><option value="">All Books</option></select>
                </div>
                <div class="nha-filter-group">
                    <label class="nha-filter-label">Account Code</label>
                    <input type="text" id="crdj-filter-account" class="nha-filter-select jr-filter-acct" placeholder="e.g. 2-01-01-010">
                </div>
                <div class="nha-filter-group jr-filter-period u-flex-none u-min-w-0">
                    <label class="nha-filter-label">Period Covered</label>
                    <div class="jr-period u-flex u-items-center u-gap-6">
                        <input type="date" id="crdj-filter-from" class="nha-filter-select u-flex-none" title="From date">
                        <span class="jr-period-dash u-text-muted">–</span>
                        <input type="date" id="crdj-filter-to" class="nha-filter-select u-flex-none" title="To date">
                    </div>
                </div>
                <div class="nha-filter-group nha-filter-group-search">
                    <label class="nha-filter-label">Search</label>
                    <div class="nha-filter-search-wrap">
                        <svg class="nha-filter-search-icon" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/>
                        </svg>
                        <input type="text" id="crdj-filter-search" class="nha-filter-input" placeholder="OR number, payor or collecting officer…">
                    </div>
                </div>
                <div class="nha-filter-group u-ml-auto u-self-end">
                    <button type="button" class="nha-btn" id="crdj-print" title="Print the Cash Receipts Register in the NGAS pivot format for the current filters">
                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="u-mr-6"><path stroke-linecap="round" stroke-linejoin="round" d="M6 9V2h12v7M6 18H4a2 2 0 01-2-2v-5a2 2 0 012-2h16a2 2 0 012 2v5a2 2 0 01-2 2h-2m-12 0v4h12v-4m-12 0h12"/></svg>
                        Print
                    </button>
                </div>
            </div>
        </div>
        <div class="nha-table-wrap">
            <div class="nha-tbl-scroll">
                <table class="nha-tbl">
                    <thead>
                        <tr>
                            <th>OR Date</th>
                            <th>OR Number</th>
                            <th>Collecting Officer</th>
                            <th>Payor</th>
                            <th>Credited Account</th>
                            <th class="text-end">Amount</th>
                            <th class="text-end">OR Total</th>
                        </tr>
                    </thead>
                    <tbody id="crdj-tbody">
                        <tr><td colspan="7"><div class="nha-loader"><div class="nha-spinner-sm"></div> Loading…</div></td></tr>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

</div><!-- /#jr-root -->

<script>
/* ══════════════════════════════════════════════════════════════
   JOURNALS   prefix: jr_
═══════════════════════════════════════════════════════════════ */

const JR_BASE = <?= json_encode($_jr_api) ?>;
const JR_API  = JR_BASE + '/general_ledger';
const JR_FY_API = JR_BASE + '/fiscal_year/all';
const JR_BOOK_API = JR_BASE + '/books/all';

const JR_PAGE_SIZE = 25;
let jr_page = 1;
let jr_searchTimer = null;
let jr_activeTab = 'gj';
const jr_tabLoaded = { gj: false, ckdj: false, adadj: false, crdj: false };

const $jr = id => document.getElementById(id);

function jr_authFetch(url, opts = {}) {
    const headers = { ...(opts.headers || {}) };
    const t = window.ew && window.ew.API_JWT_TOKEN;
    if (t) headers['X-Authorization'] = 'Bearer ' + t;
    return fetch(url, { credentials: 'same-origin', ...opts, headers });
}

async function jr_boot() {
    await Promise.all([
        jr_loadFiscalYears(['jr-filter-fy', 'ckdj-filter-fy', 'adadj-filter-fy', 'crdj-filter-fy']),
        jr_loadBooks(['jr-filter-book', 'ckdj-filter-book', 'adadj-filter-book', 'crdj-filter-book']),
    ]);
    jr_bindEvents();
    jr_load();
    jr_tabLoaded.gj = true;
}
if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', jr_boot);
else jr_boot();

function jr_bindEvents() {
    document.querySelectorAll('.jr-tab-btn').forEach(btn => {
        btn.addEventListener('click', () => jr_switchTab(btn.dataset.tab));
    });

    $jr('jr-refresh')?.addEventListener('click', () => jr_reloadActiveTab());
    $jr('jr-print-gj')?.addEventListener('click', jr_printGJ);
    $jr('jr-filter-fy')?.addEventListener('change', () => { jr_page = 1; jr_load(); });
    $jr('jr-filter-book')?.addEventListener('change', () => { jr_page = 1; jr_load(); });
    $jr('jr-filter-account')?.addEventListener('input', () => {
        clearTimeout(jr_searchTimer);
        jr_searchTimer = setTimeout(() => { jr_page = 1; jr_load(); }, 400);
    });
    $jr('jr-filter-from')?.addEventListener('change', () => { jr_page = 1; jr_load(); });
    $jr('jr-filter-to')?.addEventListener('change', () => { jr_page = 1; jr_load(); });
    $jr('jr-filter-search')?.addEventListener('input', () => {
        clearTimeout(jr_searchTimer);
        jr_searchTimer = setTimeout(() => { jr_page = 1; jr_load(); }, 400);
    });

    $jr('ckdj-filter-fy')?.addEventListener('change', ckdj_load);
    $jr('ckdj-filter-book')?.addEventListener('change', ckdj_load);
    $jr('ckdj-filter-from')?.addEventListener('change', ckdj_load);
    $jr('ckdj-filter-to')?.addEventListener('change', ckdj_load);
    $jr('ckdj-filter-search')?.addEventListener('input', () => { clearTimeout(jr_searchTimer); jr_searchTimer = setTimeout(ckdj_load, 400); });
    $jr('ckdj-print')?.addEventListener('click', ckdj_print);
    $jr('adadj-filter-fy')?.addEventListener('change', adadj_load);
    $jr('adadj-filter-book')?.addEventListener('change', adadj_load);
    $jr('adadj-filter-from')?.addEventListener('change', adadj_load);
    $jr('adadj-filter-to')?.addEventListener('change', adadj_load);
    $jr('adadj-filter-search')?.addEventListener('input', () => { clearTimeout(jr_searchTimer); jr_searchTimer = setTimeout(adadj_load, 400); });
    $jr('adadj-print')?.addEventListener('click', adadj_print);
    $jr('crdj-filter-fy')?.addEventListener('change', crdj_load);
    $jr('crdj-filter-book')?.addEventListener('change', crdj_load);
    $jr('crdj-filter-from')?.addEventListener('change', crdj_load);
    $jr('crdj-filter-to')?.addEventListener('change', crdj_load);
    $jr('crdj-filter-search')?.addEventListener('input', () => { clearTimeout(jr_searchTimer); jr_searchTimer = setTimeout(crdj_load, 400); });
    $jr('crdj-print')?.addEventListener('click', crdj_print);
}

/* ── Tabs ──────────────────────────────────────────────────── */
function jr_switchTab(tab) {
    jr_activeTab = tab;
    document.querySelectorAll('.jr-tab-btn').forEach(b => b.classList.toggle('active', b.dataset.tab === tab));
    document.querySelectorAll('.jr-tab-panel').forEach(p => p.classList.toggle('active', p.id === `jr-panel-${tab}`));
    jr_hideError();
    if (!jr_tabLoaded[tab]) {
        jr_tabLoaded[tab] = true;
        jr_reloadActiveTab();
    }
}
function jr_reloadActiveTab() {
    if (jr_activeTab === 'gj') { jr_page = 1; jr_load(); }
    else if (jr_activeTab === 'ckdj') ckdj_load();
    else if (jr_activeTab === 'adadj') adadj_load();
    else if (jr_activeTab === 'crdj') crdj_load();
}

/* Fiscal years come from fims.fiscal_year via GET /fiscal_year/all → {success, data:[{fiscal_yr}]}. One fetch, reused to populate every tab's fiscal-year <select>. */
async function jr_loadFiscalYears(selectIds) {
    try {
        const res  = await jr_authFetch(JR_FY_API);
        if (!res.ok) throw new Error('HTTP ' + res.status);
        const json = await res.json();
        if (!json.success) throw new Error(json.message || 'Failed to load fiscal years.');
        const options = '<option value="">All Years</option>' +
            (json.data ?? []).map(r => `<option value="${jr_esc(r.fiscal_yr)}">${jr_esc(r.fiscal_yr)}</option>`).join('');
        // Default the fiscal-year filter to the current year when that year exists in the list,
        // so each journal opens on this year's book rather than "All Years".
        const currentYr = String(new Date().getFullYear());
        selectIds.forEach(id => {
            const sel = $jr(id);
            if (!sel) return;
            sel.innerHTML = options;
            if ([...sel.options].some(o => o.value === currentYr)) sel.value = currentYr;
        });
    } catch (e) {
        jr_showError('Fiscal years: ' + e.message);
    }
}

/* Books come from fims.books via GET /books/all → {success, data:[{book_id, code, name}]}. One fetch, reused to populate every tab's Book <select>. */
async function jr_loadBooks(selectIds) {
    try {
        const res  = await jr_authFetch(JR_BOOK_API);
        if (!res.ok) throw new Error('HTTP ' + res.status);
        const json = await res.json();
        if (!json.success) throw new Error(json.message || 'Failed to load books.');
        const options = '<option value="">All Books</option>' +
            (json.data ?? []).map(r => `<option value="${jr_esc(r.book_id)}">${jr_esc(r.name)}</option>`).join('');
        selectIds.forEach(id => { const sel = $jr(id); if (sel) sel.innerHTML = options; });
    } catch (e) {
        jr_showError('Books: ' + e.message);
    }
}

/* ── Load ──────────────────────────────────────────────────── */
async function jr_load() {
    window.PagePreloader?.show();
    jr_hideError();
    try {
        const search = $jr('jr-filter-search').value.trim();
        const params = new URLSearchParams({
            page            : jr_page,
            limit           : JR_PAGE_SIZE,
            fiscal_yr       : $jr('jr-filter-fy').value,
            book_id : $jr('jr-filter-book').value,
            account_code    : $jr('jr-filter-account').value.trim(),
        });
        const dFrom = $jr('jr-filter-from').value, dTo = $jr('jr-filter-to').value;
        if (dFrom) params.set('date_from', dFrom);
        if (dTo)   params.set('date_to', dTo);
        // One free-text box covers both jev_no and dv_no — try dv_no only if it looks like one
        // (JEV numbers are JEV-..., DV numbers are not), otherwise send it as jev_no.
        if (search) params.set(/^JEV-/i.test(search) ? 'jev_no' : 'dv_no', search);

        const res  = await jr_authFetch(`${JR_API}/journals?${params}`);
        if (!res.ok) throw new Error('HTTP ' + res.status);
        const json = await res.json();
        if (!json.success) throw new Error(json.message || 'Failed to load the Journals register.');

        jr_renderTable(json.data ?? []);
        jr_renderPagination(json.pagination ?? {});
    } catch (e) {
        jr_renderTable([]);
        jr_showError('Could not load data: ' + e.message);
    } finally {
        window.PagePreloader?.hide();
    }
}

/* ── Table ─────────────────────────────────────────────────── */
/* GJ mirrors the raw NGAS "JEV Listing" sheet — Account No./Account Description as two columns
   (there's no per-account header to fold them into here, unlike General Ledger/Subsidiary Ledger),
   and one Entry Side (Dr/Cr) + one Amount column instead of separate Debit/Credit — exactly one of
   r.debit/r.credit is ever non-zero. */
function jr_renderTable(rows) {
    const tbody = $jr('jr-tbody');
    if (!rows.length) {
        tbody.innerHTML = '<tr><td colspan="11"><div class="nha-empty nha-empty-sm"><span class="nha-empty-title">No posted journal entries found.</span></div></td></tr>';
        return;
    }
    tbody.innerHTML = rows.map(r => {
        const isDebit = Number(r.debit) > 0;
        const amount  = isDebit ? r.debit : r.credit;
        return `<tr>
        <td class="nha-td-date">${jr_fmtDate(r.posting_date)}</td>
        <td class="nha-mono">${jr_esc(r.jev_no) || '—'}</td>
        <td>${jr_esc(r.source_module) || '—'}</td>
        <td class="nha-mono">${jr_esc(r.doc_ref_no) || '—'}</td>
        <td class="nha-mono">${jr_esc(r.dv_no) || '—'}</td>
        <td class="nha-mono">${jr_esc(r.account_code)}</td>
        <td>${jr_esc(r.account_title) || '—'}</td>
        <td>${jr_esc(r.sl_code) || '—'}</td>
        <td>${jr_esc(r.description) || jr_esc(r.sl_name) || '—'}</td>
        <td>${isDebit ? 'DEBIT' : 'CREDIT'}</td>
        <td class="text-end nha-mono">${jr_peso(amount)}</td>
    </tr>`;
    }).join('');
}

/* ── Pagination ────────────────────────────────────────────── */
function jr_renderPagination(p) {
    const { current_page = 1, last_page = 1, total = 0, per_page = JR_PAGE_SIZE } = p;
    $jr('jr-from').textContent  = total > 0 ? (current_page - 1) * per_page + 1 : 0;
    $jr('jr-to').textContent    = total > 0 ? Math.min(current_page * per_page, total) : 0;
    $jr('jr-total').textContent = total;

    const box = $jr('jr-pagination');
    if (last_page <= 1) { box.innerHTML = ''; return; }
    const pages = [];
    for (let i = Math.max(1, current_page - 2); i <= Math.min(last_page, current_page + 2); i++) {
        pages.push(`<button class="nha-pag-btn${i === current_page ? ' active' : ''}" onclick="jr_goTo(${i})">${i}</button>`);
    }
    box.innerHTML =
        `<button class="nha-pag-btn${current_page === 1 ? ' disabled' : ''}" onclick="jr_goTo(${current_page - 1})">‹</button>` +
        pages.join('') +
        `<button class="nha-pag-btn${current_page === last_page ? ' disabled' : ''}" onclick="jr_goTo(${current_page + 1})">›</button>`;
}
function jr_goTo(page) { if (page >= 1) { jr_page = page; jr_load(); } }

/* ── Formatters ────────────────────────────────────────────── */
function jr_peso(v) {
    return '₱ ' + Number(v || 0).toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
}
function jr_fmtDate(s) {
    if (!s) return '—';
    const d = new Date(String(s).slice(0, 10) + 'T00:00:00');
    return isNaN(d) ? '—' : d.toLocaleDateString('en-PH', { month: 'short', day: '2-digit', year: 'numeric' });
}
function jr_esc(text) {
    if (text === null || text === undefined) return '';
    const d = document.createElement('div');
    d.textContent = text;
    return d.innerHTML.replace(/"/g, '&quot;');
}
function jr_showError(msg) { $jr('jr-error').hidden = false; $jr('jr-error-msg').textContent = msg; }
function jr_hideError()    { $jr('jr-error').hidden = true; }

/* ══════════════════════════════════════════════════════════════
   GJ — General Journal print  (NGAS "GENERAL JOURNAL" sheet)
   Pulls every posted line for the CURRENT filters (unpaged — one big
   limit), groups the lines back into their JEVs (Orig / JEV No. /
   Particulars print once per JEV, each account line carries its own
   Account Code + Debit/Credit) and opens a print-ready window.
═══════════════════════════════════════════════════════════════ */
async function jr_printGJ() {
    window.PagePreloader?.show();
    jr_hideError();
    try {
        const search = $jr('jr-filter-search').value.trim();
        const params = new URLSearchParams({
            page         : 1,
            limit        : 100000,              // unpaged — the whole filtered register
            fiscal_yr    : $jr('jr-filter-fy').value,
            book_id      : $jr('jr-filter-book').value,
            account_code : $jr('jr-filter-account').value.trim(),
        });
        const dFrom = $jr('jr-filter-from').value, dTo = $jr('jr-filter-to').value;
        if (dFrom) params.set('date_from', dFrom);
        if (dTo)   params.set('date_to', dTo);
        if (search) params.set(/^JEV-/i.test(search) ? 'jev_no' : 'dv_no', search);

        const res  = await jr_authFetch(`${JR_API}/journals?${params}`);
        if (!res.ok) throw new Error('HTTP ' + res.status);
        const json = await res.json();
        if (!json.success) throw new Error(json.message || 'Failed to load the Journals register.');

        const rows = json.data ?? [];
        if (!rows.length) { jr_showError('Nothing to print for the current filters.'); return; }
        jr_writeGJPrint(rows);
    } catch (e) {
        jr_showError('Could not prepare the print: ' + e.message);
    } finally {
        window.PagePreloader?.hide();
    }
}

/* Plain grouped amount (no peso sign — matches the printed sheet); blank for zero. */
function jr_amt(v) {
    const n = Number(v || 0);
    return n ? n.toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 }) : '';
}

/* Period caption: single month → "MARCH 2024", otherwise a date range; falls back to the selected fiscal year. */
function jr_gjPeriod(rows, fy) {
    const ds = rows.map(r => r.posting_date).filter(Boolean).map(s => String(s).slice(0, 10)).sort();
    if (!ds.length) return fy ? String(fy) : '';
    const first = new Date(ds[0] + 'T00:00:00'), last = new Date(ds[ds.length - 1] + 'T00:00:00');
    const mY = d => d.toLocaleDateString('en-PH', { month: 'long', year: 'numeric' }).toUpperCase();
    return mY(first) === mY(last)
        ? mY(first)
        : first.toLocaleDateString('en-PH', { month: 'short', day: '2-digit', year: 'numeric' }) +
          ' – ' + last.toLocaleDateString('en-PH', { month: 'short', day: '2-digit', year: 'numeric' });
}

/* Report period caption: if the Period Covered dates are set they win (an explicit range the user
   asked for), otherwise it's derived from the data's own min/max dates. `prefix` is the tab id stem
   (jr/ckdj/adadj/crdj), `dateField` the row's date column. */
function jr_printPeriod(prefix, rows, dateField) {
    const from = $jr(prefix + '-filter-from')?.value || '';
    const to   = $jr(prefix + '-filter-to')?.value || '';
    const fy   = $jr(prefix + '-filter-fy')?.value || '';
    const dates = (from || to)
        ? [from, to].filter(Boolean).map(s => ({ posting_date: s }))
        : rows.map(r => ({ posting_date: r[dateField] }));
    return jr_gjPeriod(dates, fy);
}

function jr_writeGJPrint(rows) {
    const bookSel = $jr('jr-filter-book');
    const period  = jr_printPeriod('jr', rows, 'posting_date');
    const bookName = bookSel.value ? bookSel.options[bookSel.selectedIndex].text : '';

    // Fold the per-line rows back into their JEVs (rows arrive ordered by posting_date, gl_id).
    const groups = [];
    let cur = null;
    rows.forEach(r => {
        const key = r.jev_no || ('#' + (r.dv_no || ''));
        if (!cur || cur._key !== key) {
            cur = { _key: key, orig: r.source_module || '', jev_no: r.jev_no || '', lines: [] };
            groups.push(cur);
        }
        cur.lines.push(r);
    });

    let totDr = 0, totCr = 0, body = '';
    groups.forEach(g => {
        // Orig / JEV No. print once per JEV. Particulars is per line (a JEV can bundle several
        // distinct entries, each with its own narrative) but collapses when a line just repeats the
        // text directly above it — so a single-narrative JEV still shows its particulars only once.
        let prevDesc = null;
        g.lines.forEach((r, i) => {
            const dr = Number(r.debit) || 0, cr = Number(r.credit) || 0;
            totDr += dr; totCr += cr;
            const desc = r.description || r.sl_name || '';
            const showDesc = desc && desc !== prevDesc;
            prevDesc = desc;
            body += `<tr${i === 0 ? ' class="jgrp"' : ''}>
                <td class="orig">${i === 0 ? jr_esc(g.orig) : ''}</td>
                <td class="jev">${i === 0 ? jr_esc(g.jev_no) : ''}</td>
                <td class="part">${showDesc ? jr_esc(desc) : ''}</td>
                <td class="code">${jr_esc(r.account_code) || ''}</td>
                <td class="amt">${jr_amt(dr)}</td>
                <td class="amt">${jr_amt(cr)}</td>
            </tr>`;
        });
    });

    const totFmt = v => Number(v || 0).toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 });

    const html = `<!doctype html><html><head><meta charset="utf-8"><title>General Journal${period ? ' — ' + jr_esc(period) : ''}</title>
<style>
 @page { size: portrait; margin: 14mm 12mm; }
 * { box-sizing: border-box; }
 body { font-family: 'Times New Roman', Times, serif; color: #000; margin: 0; }
 .bar { position: sticky; top: 0; background: #2f3336; padding: 10px 24px; display: flex; justify-content: flex-end; gap: 10px; }
 .bar button { background: #1a73e8; color: #fff; border: 0; border-radius: 8px; padding: 9px 16px; font-weight: 600; font-size: 14px; cursor: pointer; }
 .page { padding: 18px 26px 32px; }
 .ttl { text-align: center; font-size: 15px; font-weight: bold; letter-spacing: .5px; border-top: 2px solid #000; border-bottom: 1px solid #000; padding: 4px 0; }
 .org { text-align: center; font-weight: bold; margin-top: 10px; font-size: 13px; }
 .per { text-align: center; font-size: 13px; }
 .book { text-align: center; font-size: 11px; font-style: italic; color: #333; }
 .sheet { text-align: right; font-size: 12px; margin: 8px 0 2px; }
 table { width: 100%; border-collapse: collapse; font-size: 11px; }
 th, td { border: 1px solid #000; padding: 3px 5px; vertical-align: top; }
 thead th { text-align: center; font-weight: bold; background: #f0f0f0; }
 .orig { width: 7%; }
 .jev { width: 11%; white-space: nowrap; }
 .part { width: 44%; }
 .code { width: 12%; white-space: nowrap; }
 .amt { width: 13%; text-align: right; white-space: nowrap; font-variant-numeric: tabular-nums; }
 tr.jgrp td { border-top: 1px solid #000; }
 tfoot td { font-weight: bold; border-top: 2px solid #000; }
 .grp-amt { color: #000; }
 @media print { .bar { display: none; } .page { padding: 0; } thead { display: table-header-group; } }
</style></head><body>
<div class="bar"><button id="p">Print</button></div>
<div class="page">
  <div class="ttl">GENERAL JOURNAL</div>
  <div class="org">NATIONAL HOUSING AUTHORITY</div>
  ${period ? `<div class="per">${jr_esc(period)}</div>` : ''}
  ${bookName ? `<div class="book">${jr_esc(bookName)}</div>` : ''}
  <div class="sheet">Sheet No. ______</div>
  <table>
    <thead>
      <tr>
        <th rowspan="2" class="orig">Orig</th>
        <th rowspan="2" class="jev">JEV No.</th>
        <th rowspan="2" class="part">Particulars</th>
        <th rowspan="2" class="code">Account Code</th>
        <th colspan="2">Amount</th>
      </tr>
      <tr><th class="amt">Debit</th><th class="amt">Credit</th></tr>
    </thead>
    <tbody>${body}</tbody>
    <tfoot>
      <tr>
        <td colspan="4" style="text-align:right;">TOTAL</td>
        <td class="amt">${totFmt(totDr)}</td>
        <td class="amt">${totFmt(totCr)}</td>
      </tr>
    </tfoot>
  </table>
</div>
<script>document.getElementById('p').onclick=function(){window.print();};<\/script>
</body></html>`;

    const w = window.open('', '_blank');
    if (!w) { jr_showError('Please allow pop-ups for this site to print the General Journal.'); return; }
    w.document.open();
    w.document.write(html);
    w.document.close();
}

/* ══════════════════════════════════════════════════════════════
   CKDJ — Check Disbursements Journal   prefix: ckdj_
═══════════════════════════════════════════════════════════════ */
async function ckdj_load() {
    window.PagePreloader?.show();
    jr_hideError();
    try {
        const params = new URLSearchParams();
        const fy = $jr('ckdj-filter-fy').value;
        if (fy) params.set('fiscal_yr', fy);
        const book = $jr('ckdj-filter-book').value;
        if (book) params.set('book_id', book);
        const search = $jr('ckdj-filter-search').value.trim();
        if (search) params.set('search', search);
        const dFrom = $jr('ckdj-filter-from').value, dTo = $jr('ckdj-filter-to').value;
        if (dFrom) params.set('date_from', dFrom);
        if (dTo)   params.set('date_to', dTo);

        const res  = await jr_authFetch(`${JR_API}/ckdj?${params}`);
        if (!res.ok) throw new Error('HTTP ' + res.status);
        const json = await res.json();
        if (!json.success) throw new Error(json.message || 'Failed to load the Check Disbursements Journal.');

        ckdj_renderTable(json.data ?? []);
    } catch (e) {
        ckdj_renderTable([]);
        jr_showError('Could not load data: ' + e.message);
    } finally {
        window.PagePreloader?.hide();
    }
}
function ckdj_renderTable(rows) {
    const tbody = $jr('ckdj-tbody');
    if (!rows.length) {
        tbody.innerHTML = '<tr><td colspan="8"><div class="nha-empty nha-empty-sm"><span class="nha-empty-title">No checks issued.</span></div></td></tr>';
        return;
    }
    tbody.innerHTML = rows.map(r => `<tr>
        <td class="nha-td-date">${jr_fmtDate(r.check_date)}</td>
        <td class="nha-mono">${jr_esc(r.check_number) || '—'}</td>
        <td class="nha-mono">${jr_esc(r.dv_number) || '—'}</td>
        <td class="nha-mono">${jr_esc(r.jev_no) || '—'}</td>
        <td>${jr_esc(r.payee) || '—'}</td>
        <td>${jr_esc(r.bank_account_name) || '—'}${r.bank_account_number ? ' (' + jr_esc(r.bank_account_number) + ')' : ''}</td>
        <td class="text-end nha-mono">${jr_peso(r.amount)}</td>
        <td>${jr_esc(r.status) || '—'}</td>
    </tr>`).join('');
}

/* ══════════════════════════════════════════════════════════════
   CKDJ — Check Disbursements Journal print  (NGAS register sheet)
   The on-screen CKDJ list is check-level only; this print needs the
   per-account Debit/Credit distribution, so it joins each check's JEV
   to its posted lines (fetched from v_journals for the same filters).
   Cash in Bank + Due to BIR get their own columns; everything else
   expands into SUNDRY rows. Closes with a SUNDRY recapitulation and a
   Certified-Correct block, mirroring the NHA worksheet.
═══════════════════════════════════════════════════════════════ */
const CKDJ_BIR_CODE = '2-02-01-010';
const ckdj_isCash = l => /cash in bank/i.test(l.account_title || '') || /^1-01-0[12]/.test(l.account_code || '');
const ckdj_isBir  = l => /due to bir/i.test(l.account_title || '') || (l.account_code || '') === CKDJ_BIR_CODE;

async function ckdj_print() {
    window.PagePreloader?.show();
    jr_hideError();
    try {
        // 1) the checks for the current filters (check-level: serial, date, payee, dv, jev, bank)
        const cp = new URLSearchParams();
        const fy = $jr('ckdj-filter-fy').value;      if (fy)   cp.set('fiscal_yr', fy);
        const bk = $jr('ckdj-filter-book').value;    if (bk)   cp.set('book_id', bk);
        const sr = $jr('ckdj-filter-search').value.trim(); if (sr) cp.set('search', sr);
        const df = $jr('ckdj-filter-from').value;    if (df)   cp.set('date_from', df);
        const dt = $jr('ckdj-filter-to').value;      if (dt)   cp.set('date_to', dt);

        const cRes = await jr_authFetch(`${JR_API}/ckdj?${cp}`);
        if (!cRes.ok) throw new Error('HTTP ' + cRes.status);
        const cJson = await cRes.json();
        if (!cJson.success) throw new Error(cJson.message || 'Failed to load the Check Disbursements Journal.');
        const checks = cJson.data ?? [];
        if (!checks.length) { jr_showError('Nothing to print for the current filters.'); return; }

        // 2) the posted journal lines for the same fiscal year / book, mapped JEV → [lines]
        const jp = new URLSearchParams({ page: 1, limit: 100000 });
        if (fy) jp.set('fiscal_yr', fy);
        if (bk) jp.set('book_id', bk);
        const jRes = await jr_authFetch(`${JR_API}/journals?${jp}`);
        const jJson = jRes.ok ? await jRes.json() : { data: [] };
        const jevMap = {};
        (jJson.data ?? []).forEach(l => { (jevMap[l.jev_no] ??= []).push(l); });

        ckdj_writePrint(checks, jevMap);
    } catch (e) {
        jr_showError('Could not prepare the print: ' + e.message);
    } finally {
        window.PagePreloader?.hide();
    }
}

function ckdj_writePrint(checks, jevMap) {
    const bookSel = $jr('ckdj-filter-book');
    const bookName = bookSel.value ? bookSel.options[bookSel.selectedIndex].text : '';
    const period = jr_printPeriod('ckdj', checks, 'check_date');

    // One bank only if every check shares it — otherwise leave the header bank blank.
    const banks = [...new Set(checks.map(c => (c.bank_name || '') + '|' + (c.bank_account_number || '')).filter(s => s !== '|'))];
    let bankName = '', bankAcct = '';
    if (banks.length === 1) { [bankName, bankAcct] = banks[0].split('|'); }

    const num = v => { const n = Number(v || 0); return n ? n.toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 }) : ''; };
    const tot = { cashCr: 0, birCr: 0, sunCr: 0, birDr: 0, sunDr: 0 };
    const recap = {}; // account_code → { title, dr, cr }
    const addRecap = (l, side, amt) => {
        const k = l.account_code || l.account_title || '—';
        (recap[k] ??= { code: l.account_code || '', title: l.account_title || '', dr: 0, cr: 0 })[side] += amt;
    };

    let body = '';
    checks.forEach(c => {
        const lines = jevMap[c.jev_no] || [];
        let cashCr = 0, birCr = 0, birDr = 0;
        const sunCr = [], sunDr = [];
        lines.forEach(l => {
            const dr = Number(l.debit) || 0, cr = Number(l.credit) || 0;
            if (cr > 0) {
                if (ckdj_isCash(l)) cashCr += cr;
                else if (ckdj_isBir(l)) birCr += cr;
                else { sunCr.push(l); addRecap(l, 'cr', cr); }
            }
            if (dr > 0) {
                if (ckdj_isBir(l)) birDr += dr;
                else { sunDr.push(l); addRecap(l, 'dr', dr); }
            }
        });
        // No posted lines (sparse demo data): fall back to the check amount as the cash credit.
        if (!lines.length) cashCr = Number(c.amount) || 0;

        tot.cashCr += cashCr; tot.birCr += birCr; tot.birDr += birDr;
        sunCr.forEach(l => tot.sunCr += Number(l.credit) || 0);
        sunDr.forEach(l => tot.sunDr += Number(l.debit) || 0);

        const span = Math.max(1, sunCr.length, sunDr.length);
        for (let i = 0; i < span; i++) {
            const scL = sunCr[i], sdL = sunDr[i];
            body += '<tr>';
            if (i === 0) {
                const fx = (cls, val) => `<td class="${cls}" rowspan="${span}">${val}</td>`;
                body +=
                    fx('c', jr_fmtDate(c.check_date)) +
                    fx('c mono', jr_esc(c.jev_no) || '') +
                    fx('c mono', jr_esc(c.dv_number) || '') +
                    fx('c mono', jr_esc(c.check_number) || '') +
                    fx('c', jr_fmtDate(c.check_date)) +
                    fx('nm', jr_esc(c.payee) || '') +
                    fx('amt', num(cashCr)) +
                    fx('amt', num(birCr));
            }
            body +=
                `<td class="st">${scL ? jr_esc(scL.account_title) : ''}</td>` +
                `<td class="c mono">${scL ? jr_esc(scL.account_code) : ''}</td>` +
                `<td class="amt">${scL ? num(scL.credit) : ''}</td>`;
            if (i === 0) body += `<td class="amt" rowspan="${span}">${num(birDr)}</td>`;
            body +=
                `<td class="st">${sdL ? jr_esc(sdL.account_title) : ''}</td>` +
                `<td class="c mono">${sdL ? jr_esc(sdL.account_code) : ''}</td>` +
                `<td class="amt">${sdL ? num(sdL.debit) : ''}</td>`;
            body += '</tr>';
        }
    });

    const totFmt = v => Number(v || 0).toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    const recapRows = Object.values(recap)
        .sort((a, b) => (a.code || '').localeCompare(b.code || ''))
        .map(r => `<tr><td>${jr_esc(r.title) || '—'}</td><td class="c mono">${jr_esc(r.code)}</td><td class="amt">${r.dr ? totFmt(r.dr) : '-'}</td><td class="amt">${r.cr ? totFmt(r.cr) : '-'}</td></tr>`)
        .join('');
    const recapDr = Object.values(recap).reduce((s, r) => s + r.dr, 0);
    const recapCr = Object.values(recap).reduce((s, r) => s + r.cr, 0);

    const html = `<!doctype html><html><head><meta charset="utf-8"><title>Check Disbursements Journal${period ? ' — ' + jr_esc(period) : ''}</title>
<style>
 @page { size: landscape; margin: 10mm; }
 * { box-sizing: border-box; }
 body { font-family: 'Times New Roman', Times, serif; color: #000; margin: 0; }
 .bar { position: sticky; top: 0; background: #2f3336; padding: 10px 24px; display: flex; justify-content: flex-end; gap: 10px; }
 .bar button { background: #1a73e8; color: #fff; border: 0; border-radius: 8px; padding: 9px 16px; font-weight: 600; font-size: 14px; cursor: pointer; }
 .page { padding: 16px 22px 28px; }
 .ttl { text-align: center; font-size: 14px; font-weight: bold; }
 .sub { text-align: center; font-size: 12px; }
 .meta { display: flex; justify-content: space-between; font-size: 11px; margin-top: 8px; }
 .meta b { font-weight: bold; }
 table.reg { width: 100%; border-collapse: collapse; font-size: 9.5px; margin-top: 6px; }
 table.reg th, table.reg td { border: 1px solid #000; padding: 2px 3px; vertical-align: top; }
 table.reg thead th { text-align: center; font-weight: bold; background: #f0f0f0; }
 .c { text-align: center; white-space: nowrap; }
 .mono { font-family: 'Courier New', monospace; }
 .nm { width: 120px; }
 .st { width: 90px; }
 .amt { text-align: right; white-space: nowrap; font-variant-numeric: tabular-nums; }
 tfoot td { font-weight: bold; border-top: 2px solid #000; }
 .foot { display: flex; justify-content: space-between; margin-top: 20px; gap: 40px; }
 table.recap { border-collapse: collapse; font-size: 10px; }
 table.recap th, table.recap td { border: 1px solid #000; padding: 2px 8px; }
 table.recap th { text-align: center; font-weight: bold; }
 .cc { text-align: center; font-size: 11px; min-width: 240px; }
 .cc .sig { margin-top: 44px; font-weight: bold; border-top: 1px solid #000; padding-top: 2px; }
 .cc .lbl { font-size: 10px; }
 @media print { .bar { display: none; } .page { padding: 0; } thead { display: table-header-group; } }
</style></head><body>
<div class="bar"><button id="p">Print</button></div>
<div class="page">
  <div class="ttl">Check Disbursements Journal</div>
  <div class="sub">Agency: National Housing Authority</div>
  ${period ? `<div class="sub">Month/Year: ${jr_esc(period)}</div>` : ''}
  <div class="meta">
    <div>${bookName ? `<b>Fund:</b> ${jr_esc(bookName)}` : ''}</div>
    <div style="text-align:right;">
      ${bankName ? `<div><b>Bank Name:</b> ${jr_esc(bankName)}</div>` : ''}
      ${bankAcct ? `<div><b>Account No.:</b> ${jr_esc(bankAcct)}</div>` : ''}
    </div>
  </div>
  <table class="reg">
    <thead>
      <tr>
        <th rowspan="3">DATE</th><th rowspan="3">JEV NO.</th><th rowspan="3">DV NO.</th>
        <th colspan="2">Checks</th>
        <th rowspan="3">Name of Disbursing<br>Officer / Payee</th>
        <th colspan="5">CREDIT</th>
        <th colspan="4">DEBIT</th>
      </tr>
      <tr>
        <th rowspan="2">Serial No.</th><th rowspan="2">Date</th>
        <th rowspan="2">Cash in Bank<br>1-01-02-020</th>
        <th rowspan="2">Due to BIR<br>${CKDJ_BIR_CODE}</th>
        <th colspan="3">SUNDRY</th>
        <th rowspan="2">Due to BIR<br>${CKDJ_BIR_CODE}</th>
        <th colspan="3">SUNDRY</th>
      </tr>
      <tr>
        <th>Account Title</th><th>Acct. Code</th><th>Amount</th>
        <th>Account Title</th><th>Acct. Code</th><th>Amount</th>
      </tr>
    </thead>
    <tbody>${body}</tbody>
    <tfoot>
      <tr>
        <td colspan="6" class="amt">TOTAL</td>
        <td class="amt">${totFmt(tot.cashCr)}</td>
        <td class="amt">${totFmt(tot.birCr)}</td>
        <td colspan="2"></td>
        <td class="amt">${totFmt(tot.sunCr)}</td>
        <td class="amt">${totFmt(tot.birDr)}</td>
        <td colspan="2"></td>
        <td class="amt">${totFmt(tot.sunDr)}</td>
      </tr>
    </tfoot>
  </table>
  <div class="foot">
    <div>
      <div style="font-weight:bold;font-size:11px;margin-bottom:4px;">Recapitulation: SUNDRY ACCOUNTS</div>
      <table class="recap">
        <thead><tr><th>Account Title</th><th>Account Code</th><th>Dr</th><th>Cr</th></tr></thead>
        <tbody>${recapRows || '<tr><td colspan="4" style="text-align:center;">No sundry accounts.</td></tr>'}</tbody>
        <tfoot><tr><td colspan="2" style="text-align:right;font-weight:bold;">TOTAL</td><td class="amt">${totFmt(recapDr)}</td><td class="amt">${totFmt(recapCr)}</td></tr></tfoot>
      </table>
    </div>
    <div class="cc">
      Certified Correct:
      <div class="sig">&nbsp;</div>
      <div class="lbl">Disbursing Officer</div>
      <div class="sig">&nbsp;</div>
      <div class="lbl">Date</div>
    </div>
  </div>
</div>
<script>document.getElementById('p').onclick=function(){window.print();};<\/script>
</body></html>`;

    const w = window.open('', '_blank');
    if (!w) { jr_showError('Please allow pop-ups for this site to print the Check Disbursements Journal.'); return; }
    w.document.open();
    w.document.write(html);
    w.document.close();
}

/* ══════════════════════════════════════════════════════════════
   ADADJ — Advice to Debit Account Disbursement Journal   prefix: adadj_
═══════════════════════════════════════════════════════════════ */
async function adadj_load() {
    window.PagePreloader?.show();
    jr_hideError();
    try {
        const params = new URLSearchParams();
        const fy = $jr('adadj-filter-fy').value;
        if (fy) params.set('fiscal_yr', fy);
        const book = $jr('adadj-filter-book').value;
        if (book) params.set('book_id', book);
        const search = $jr('adadj-filter-search').value.trim();
        if (search) params.set('search', search);
        const dFrom = $jr('adadj-filter-from').value, dTo = $jr('adadj-filter-to').value;
        if (dFrom) params.set('date_from', dFrom);
        if (dTo)   params.set('date_to', dTo);

        const res  = await jr_authFetch(`${JR_API}/adadj?${params}`);
        if (!res.ok) throw new Error('HTTP ' + res.status);
        const json = await res.json();
        if (!json.success) throw new Error(json.message || 'Failed to load the Advice to Debit Account Disbursement Journal.');

        adadj_renderTable(json.data ?? []);
    } catch (e) {
        adadj_renderTable([]);
        jr_showError('Could not load data: ' + e.message);
    } finally {
        window.PagePreloader?.hide();
    }
}
function adadj_renderTable(rows) {
    const tbody = $jr('adadj-tbody');
    if (!rows.length) {
        tbody.innerHTML = '<tr><td colspan="9"><div class="nha-empty nha-empty-sm"><span class="nha-empty-title">No ADAs released.</span></div></td></tr>';
        return;
    }
    tbody.innerHTML = rows.map(r => `<tr>
        <td class="nha-td-date">${jr_fmtDate(r.ada_date)}</td>
        <td class="nha-mono">${jr_esc(r.ada_no) || '—'}</td>
        <td class="nha-mono">${jr_esc(r.dv_number) || '—'}</td>
        <td class="nha-mono">${jr_esc(r.jev_no) || '—'}</td>
        <td>${jr_esc(r.payee) || '—'}</td>
        <td>${jr_esc(r.region) || '—'}</td>
        <td>${jr_esc(r.bank_account_name) || '—'}${r.bank_account_number ? ' (' + jr_esc(r.bank_account_number) + ')' : ''}</td>
        <td class="text-end nha-mono">${jr_peso(r.amount)}</td>
        <td>${jr_esc(r.status) || '—'}</td>
    </tr>`).join('');
}

/* ══════════════════════════════════════════════════════════════
   ADADJ — Advice to Debit Account Disbursements Journal print
   (NGAS register sheet). Same join strategy as the CKDJ print: the ADA
   list is release-level, so each ADA's JEV is joined to its posted
   lines for the Credit/Debit pivot. Credit → Cash in Bank, CA / Due to
   Other Funds; Debit → Adv. to SDO / Adv. for OPEX, plus Region and
   Bank Acct. FTLA / RFA / RADAI / Disbursing Officer have no column in
   fims.ada_releases, so those cells print blank (as the demo does).
═══════════════════════════════════════════════════════════════ */
const ADADJ_DUE_OTHER = '2-03-01-050';   // Due to Other Funds
const ADADJ_SDO_CODE  = '1-99-01-030';   // Advances to Special Disbursing Officer
const adadj_isDueOther = l => /due to other funds/i.test(l.account_title || '') || (l.account_code || '') === ADADJ_DUE_OTHER;
const adadj_isSdo      = l => /special disbursing officer|advances? to sdo/i.test(l.account_title || '') || (l.account_code || '') === ADADJ_SDO_CODE;

async function adadj_print() {
    window.PagePreloader?.show();
    jr_hideError();
    try {
        const ap = new URLSearchParams();
        const fy = $jr('adadj-filter-fy').value;      if (fy) ap.set('fiscal_yr', fy);
        const bk = $jr('adadj-filter-book').value;    if (bk) ap.set('book_id', bk);
        const sr = $jr('adadj-filter-search').value.trim(); if (sr) ap.set('search', sr);
        const df = $jr('adadj-filter-from').value;    if (df) ap.set('date_from', df);
        const dt = $jr('adadj-filter-to').value;      if (dt) ap.set('date_to', dt);

        const aRes = await jr_authFetch(`${JR_API}/adadj?${ap}`);
        if (!aRes.ok) throw new Error('HTTP ' + aRes.status);
        const aJson = await aRes.json();
        if (!aJson.success) throw new Error(aJson.message || 'Failed to load the ADA Disbursements Journal.');
        const adas = aJson.data ?? [];
        if (!adas.length) { jr_showError('Nothing to print for the current filters.'); return; }

        const jp = new URLSearchParams({ page: 1, limit: 100000 });
        if (fy) jp.set('fiscal_yr', fy);
        if (bk) jp.set('book_id', bk);
        const jRes = await jr_authFetch(`${JR_API}/journals?${jp}`);
        const jJson = jRes.ok ? await jRes.json() : { data: [] };
        const jevMap = {};
        (jJson.data ?? []).forEach(l => { (jevMap[l.jev_no] ??= []).push(l); });

        adadj_writePrint(adas, jevMap);
    } catch (e) {
        jr_showError('Could not prepare the print: ' + e.message);
    } finally {
        window.PagePreloader?.hide();
    }
}

function adadj_writePrint(adas, jevMap) {
    const bookSel = $jr('adadj-filter-book');
    const bookName = bookSel.value ? bookSel.options[bookSel.selectedIndex].text : '';
    const period = jr_printPeriod('adadj', adas, 'ada_date');

    const banks = [...new Set(adas.map(a => (a.bank_name || '') + '|' + (a.bank_account_number || '')).filter(s => s !== '|'))];
    let bankName = '', bankAcct = '';
    if (banks.length === 1) { [bankName, bankAcct] = banks[0].split('|'); }

    const num = v => { const n = Number(v || 0); return n ? n.toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 }) : ''; };
    const tot = { cash: 0, due: 0, sdo: 0, opex: 0 };

    let body = '';
    adas.forEach(a => {
        const lines = jevMap[a.jev_no] || [];
        let cash = 0, due = 0, sdo = 0, opex = 0, particulars = '';
        lines.forEach(l => {
            const dr = Number(l.debit) || 0, cr = Number(l.credit) || 0;
            if (!particulars && (l.description || l.sl_name)) particulars = l.description || l.sl_name;
            if (cr > 0) { if (adadj_isDueOther(l)) due += cr; else cash += cr; }
            if (dr > 0) { if (adadj_isSdo(l)) sdo += dr; else opex += dr; }
        });
        // Sparse demo data: Dr advance / Cr cash for the ADA amount.
        if (!lines.length) { cash = Number(a.amount) || 0; opex = Number(a.amount) || 0; }

        tot.cash += cash; tot.due += due; tot.sdo += sdo; tot.opex += opex;

        body += `<tr>
            <td class="c">${jr_fmtDate(a.ada_date)}</td>
            <td class="c mono">${jr_esc(a.jev_no) || ''}</td>
            <td class="c mono">${jr_esc(a.ada_no) || ''}</td>
            <td class="c"></td><td class="c"></td>
            <td class="c"></td><td class="c"></td>
            <td class="nm"></td>
            <td class="nm">${jr_esc(a.payee) || ''}</td>
            <td class="part">${jr_esc(particulars)}</td>
            <td class="amt">${num(cash)}</td>
            <td class="amt">${num(due)}</td>
            <td class="amt">${num(sdo)}</td>
            <td class="amt">${num(opex)}</td>
            <td class="c">${jr_esc(a.region) || ''}</td>
            <td class="c mono">${jr_esc(a.bank_account_number) || ''}</td>
        </tr>`;
    });

    const totFmt = v => Number(v || 0).toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 });

    const html = `<!doctype html><html><head><meta charset="utf-8"><title>ADA Disbursements Journal${period ? ' — ' + jr_esc(period) : ''}</title>
<style>
 @page { size: landscape; margin: 10mm; }
 * { box-sizing: border-box; }
 body { font-family: 'Times New Roman', Times, serif; color: #000; margin: 0; }
 .bar { position: sticky; top: 0; background: #2f3336; padding: 10px 24px; display: flex; justify-content: flex-end; gap: 10px; }
 .bar button { background: #1a73e8; color: #fff; border: 0; border-radius: 8px; padding: 9px 16px; font-weight: 600; font-size: 14px; cursor: pointer; }
 .page { padding: 16px 22px 28px; }
 .ttl { text-align: center; font-size: 14px; font-weight: bold; letter-spacing: .5px; }
 .sub { text-align: center; font-size: 12px; font-weight: bold; }
 .per { text-align: center; font-size: 12px; }
 .bankblk { font-size: 11px; margin-top: 8px; }
 .bankblk b { font-weight: bold; }
 table.reg { width: 100%; border-collapse: collapse; font-size: 9px; margin-top: 6px; }
 table.reg th, table.reg td { border: 1px solid #000; padding: 2px 3px; vertical-align: top; }
 table.reg thead th { text-align: center; font-weight: bold; background: #f0f0f0; }
 .c { text-align: center; white-space: nowrap; }
 .mono { font-family: 'Courier New', monospace; }
 .nm { width: 90px; }
 .part { width: 230px; }
 .amt { text-align: right; white-space: nowrap; font-variant-numeric: tabular-nums; }
 tfoot td { font-weight: bold; border-top: 2px solid #000; }
 @media print { .bar { display: none; } .page { padding: 0; } thead { display: table-header-group; } }
</style></head><body>
<div class="bar"><button id="p">Print</button></div>
<div class="page">
  <div class="ttl">ADVICE TO DEBIT ACCOUNT DISBURSEMENTS JOURNAL</div>
  <div class="sub">NATIONAL HOUSING AUTHORITY</div>
  ${period ? `<div class="per">${jr_esc(period)}</div>` : ''}
  <div class="bankblk">
    ${bankAcct ? `<div><b>Bank Account:</b> ${jr_esc(bankName ? bankName + ' ' : '')}${jr_esc(bankAcct)}</div>` : ''}
    ${bankName ? `<div><b>Bank Name :</b> ${jr_esc(bankName)}</div>` : ''}
    ${bookName ? `<div><b>Fund:</b> ${jr_esc(bookName)}</div>` : ''}
  </div>
  <table class="reg">
    <thead>
      <tr>
        <th rowspan="3">DATE</th><th rowspan="3">J E V<br>No.</th><th rowspan="3">RADAI<br>No.</th>
        <th colspan="2">FTLA</th><th colspan="2">RFA</th>
        <th rowspan="3">Name of Disbursing<br>Officer / Cashier</th>
        <th rowspan="3">PAYEE</th><th rowspan="3">Particulars</th>
        <th colspan="2">CREDIT</th>
        <th colspan="4">DEBIT</th>
      </tr>
      <tr>
        <th rowspan="2">No.</th><th rowspan="2">Date</th>
        <th rowspan="2">No.</th><th rowspan="2">Date</th>
        <th>Cash in Bank, CA</th><th>Due to Other Funds</th>
        <th>Adv. to SDO</th><th>Adv. For OPEX</th>
        <th rowspan="2">Region</th><th rowspan="2">Bank Acct</th>
      </tr>
      <tr>
        <th>1-01-02-020</th><th>${ADADJ_DUE_OTHER}</th>
        <th>${ADADJ_SDO_CODE}</th><th>1-99-01-010</th>
      </tr>
    </thead>
    <tbody>${body}</tbody>
    <tfoot>
      <tr>
        <td colspan="10" class="amt">TOTAL</td>
        <td class="amt">${totFmt(tot.cash)}</td>
        <td class="amt">${totFmt(tot.due)}</td>
        <td class="amt">${totFmt(tot.sdo)}</td>
        <td class="amt">${totFmt(tot.opex)}</td>
        <td colspan="2"></td>
      </tr>
    </tfoot>
  </table>
</div>
<script>document.getElementById('p').onclick=function(){window.print();};<\/script>
</body></html>`;

    const w = window.open('', '_blank');
    if (!w) { jr_showError('Please allow pop-ups for this site to print the ADA Disbursements Journal.'); return; }
    w.document.open();
    w.document.write(html);
    w.document.close();
}

/* ══════════════════════════════════════════════════════════════
   CRDJ — Cash Receipts Journal   prefix: crdj_
   One API row per credited (SUNDRY) line; grouped here so an OR's header
   cells (date/number/officer/payor/total) only print once, on its first line.
═══════════════════════════════════════════════════════════════ */
async function crdj_load() {
    window.PagePreloader?.show();
    jr_hideError();
    try {
        const params = new URLSearchParams();
        const fy = $jr('crdj-filter-fy').value;
        if (fy) params.set('fiscal_yr', fy);
        const book = $jr('crdj-filter-book').value;
        if (book) params.set('book_id', book);
        const search = $jr('crdj-filter-search').value.trim();
        if (search) params.set('search', search);
        const dFrom = $jr('crdj-filter-from').value, dTo = $jr('crdj-filter-to').value;
        if (dFrom) params.set('date_from', dFrom);
        if (dTo)   params.set('date_to', dTo);

        const res  = await jr_authFetch(`${JR_API}/crdj?${params}`);
        if (!res.ok) throw new Error('HTTP ' + res.status);
        const json = await res.json();
        if (!json.success) throw new Error(json.message || 'Failed to load the Cash Receipts Journal.');

        crdj_renderTable(json.data ?? []);
    } catch (e) {
        crdj_renderTable([]);
        jr_showError('Could not load data: ' + e.message);
    } finally {
        window.PagePreloader?.hide();
    }
}
function crdj_renderTable(rows) {
    const tbody = $jr('crdj-tbody');
    if (!rows.length) {
        tbody.innerHTML = '<tr><td colspan="7"><div class="nha-empty nha-empty-sm"><span class="nha-empty-title">No receipts issued.</span></div></td></tr>';
        return;
    }
    let lastReceiptId = null;
    tbody.innerHTML = rows.map(r => {
        const isFirstLine = r.receipt_id !== lastReceiptId;
        lastReceiptId = r.receipt_id;
        return `<tr${isFirstLine ? ' class="jr-or-first"' : ''}>
            <td class="nha-td-date">${isFirstLine ? jr_fmtDate(r.or_date) : ''}</td>
            <td class="nha-mono">${isFirstLine ? (jr_esc(r.or_no) || '—') : ''}</td>
            <td>${isFirstLine ? (jr_esc(r.collecting_officer) || '—') : ''}</td>
            <td>${isFirstLine ? (jr_esc(r.payor_name) || '—') : ''}</td>
            <td title="${jr_esc(r.credit_account_title)}">${jr_esc(r.credit_account_code)}${r.credit_account_title ? ' — ' + jr_esc(r.credit_account_title) : ''}</td>
            <td class="text-end nha-mono">${jr_peso(r.amount)}</td>
            <td class="text-end nha-mono">${isFirstLine ? jr_peso(r.total_amount) : ''}</td>
        </tr>`;
    }).join('');
}

/* ══════════════════════════════════════════════════════════════
   CRDJ — Cash Receipts Register print  (NGAS pivot sheet)
   The API returns one row per credited line; here each receipt is
   folded back into a single register row — its deposit account becomes
   a DEBIT column, each credited account a CREDIT column (columns are
   built dynamically from whatever accounts appear). Rows are grouped by
   Collecting Officer with a subtotal each, then a Grand Total. JEV# /
   Balance / Account No. have no source in fims.official_receipts, so
   those cells print blank. Receipts aren't posted to the GL, so there
   is no JEV number — matching the on-screen note.
═══════════════════════════════════════════════════════════════ */
async function crdj_print() {
    window.PagePreloader?.show();
    jr_hideError();
    try {
        const params = new URLSearchParams();
        const fy = $jr('crdj-filter-fy').value;      if (fy) params.set('fiscal_yr', fy);
        const bk = $jr('crdj-filter-book').value;    if (bk) params.set('book_id', bk);
        const sr = $jr('crdj-filter-search').value.trim(); if (sr) params.set('search', sr);
        const df = $jr('crdj-filter-from').value;    if (df) params.set('date_from', df);
        const dt = $jr('crdj-filter-to').value;      if (dt) params.set('date_to', dt);

        const res  = await jr_authFetch(`${JR_API}/crdj?${params}`);
        if (!res.ok) throw new Error('HTTP ' + res.status);
        const json = await res.json();
        if (!json.success) throw new Error(json.message || 'Failed to load the Cash Receipts Register.');

        const rows = json.data ?? [];
        if (!rows.length) { jr_showError('Nothing to print for the current filters.'); return; }
        crdj_writePrint(rows);
    } catch (e) {
        jr_showError('Could not prepare the print: ' + e.message);
    } finally {
        window.PagePreloader?.hide();
    }
}

function crdj_writePrint(rows) {
    const bookSel = $jr('crdj-filter-book');
    const bookName = bookSel.value ? bookSel.options[bookSel.selectedIndex].text : '';
    const period = jr_printPeriod('crdj', rows, 'or_date');

    // Fold the per-line rows back into one object per receipt.
    const receipts = {};
    rows.forEach(r => {
        const rec = receipts[r.receipt_id] ??= {
            or_no: r.or_no || '', or_date: r.or_date, officer: r.collecting_officer || '',
            projects: r.payor_name || '', debitCode: r.debit_account_code || '',
            debitTitle: r.debit_account_title || '', total: Number(r.total_amount) || 0, credits: {},
        };
        if (r.credit_account_code) {
            const c = rec.credits[r.credit_account_code] ??= { title: r.credit_account_title || '', amt: 0 };
            c.amt += Number(r.amount) || 0;
        }
    });
    const recList = Object.values(receipts);

    // Dynamic columns: every distinct deposit (debit) account, every distinct credited account.
    const debitCols = {}, creditCols = {};
    recList.forEach(rec => {
        if (rec.debitCode) debitCols[rec.debitCode] = rec.debitTitle;
        Object.entries(rec.credits).forEach(([code, c]) => { creditCols[code] = c.title; });
    });
    const dCodes = Object.keys(debitCols).sort();
    const cCodes = Object.keys(creditCols).sort();

    // Group by Collecting Officer; within a group, by date.
    recList.sort((a, b) => (a.officer || '').localeCompare(b.officer || '') || String(a.or_date || '').localeCompare(String(b.or_date || '')));

    const num = v => { const n = Number(v || 0); return n ? n.toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 }) : ''; };
    const totFmt = v => Number(v || 0).toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    const zero = () => ({ d: Object.fromEntries(dCodes.map(c => [c, 0])), c: Object.fromEntries(cCodes.map(c => [c, 0])) });
    const grand = zero();

    const totalRow = (label, t) =>
        `<tr class="subtot">
            <td colspan="6" class="rlbl">${jr_esc(label)}</td>
            ${dCodes.map(c => `<td class="amt">${t.d[c] ? totFmt(t.d[c]) : '-'}</td>`).join('')}
            ${cCodes.map(c => `<td class="amt">${t.c[c] ? totFmt(t.c[c]) : '-'}</td>`).join('')}
        </tr>`;

    let body = '';
    let curOfficer = null, sub = null;
    recList.forEach(rec => {
        if (curOfficer !== rec.officer) {
            if (sub) body += totalRow((curOfficer || '—') + ' Total', sub);
            curOfficer = rec.officer; sub = zero();
        }
        if (rec.debitCode) { sub.d[rec.debitCode] += rec.total; grand.d[rec.debitCode] += rec.total; }
        Object.entries(rec.credits).forEach(([code, c]) => { sub.c[code] += c.amt; grand.c[code] += c.amt; });

        body += `<tr>
            <td class="c"></td>
            <td class="amt"></td>
            <td class="c">${jr_fmtDate(rec.or_date)}</td>
            <td>${jr_esc(rec.officer)}</td>
            <td>${jr_esc(rec.projects)}</td>
            <td class="c"></td>
            ${dCodes.map(code => `<td class="amt">${rec.debitCode === code ? num(rec.total) : ''}</td>`).join('')}
            ${cCodes.map(code => `<td class="amt">${rec.credits[code] ? num(rec.credits[code].amt) : ''}</td>`).join('')}
        </tr>`;
    });
    if (sub) body += totalRow((curOfficer || '—') + ' Total', sub);
    body += totalRow('Grand Total', grand);

    const acctHead = (code, title) => `<th class="ach">${jr_esc(title) || '—'}<br><span class="code">${jr_esc(code)}</span></th>`;

    const html = `<!doctype html><html><head><meta charset="utf-8"><title>Cash Receipts Register${period ? ' — ' + jr_esc(period) : ''}</title>
<style>
 @page { size: landscape; margin: 8mm; }
 * { box-sizing: border-box; }
 body { font-family: 'Times New Roman', Times, serif; color: #000; margin: 0; }
 .bar { position: sticky; top: 0; background: #2f3336; padding: 10px 24px; display: flex; justify-content: flex-end; gap: 10px; z-index: 5; }
 .bar button { background: #1a73e8; color: #fff; border: 0; border-radius: 8px; padding: 9px 16px; font-weight: 600; font-size: 14px; cursor: pointer; }
 .page { padding: 14px 18px 24px; }
 .ttl { text-align: center; font-size: 14px; font-weight: bold; }
 .sub { text-align: center; font-size: 11px; }
 .scroll { overflow-x: auto; margin-top: 8px; }
 table.reg { border-collapse: collapse; font-size: 8px; width: 100%; }
 table.reg th, table.reg td { border: 1px solid #000; padding: 1px 3px; vertical-align: top; }
 table.reg thead th { text-align: center; font-weight: bold; background: #f0f0f0; }
 th.ach { min-width: 58px; } th.ach .code { font-weight: normal; font-family: 'Courier New', monospace; }
 .c { text-align: center; white-space: nowrap; }
 .amt { text-align: right; white-space: nowrap; font-variant-numeric: tabular-nums; }
 tr.subtot td { font-weight: bold; background: #f7f7f7; border-top: 1.5px solid #000; }
 tr.subtot .rlbl { text-align: right; }
 .foot { display: flex; justify-content: space-between; margin-top: 34px; font-size: 11px; gap: 30px; }
 .foot .blk { text-align: center; flex: 1; }
 .foot .nm { margin-top: 40px; font-weight: bold; border-top: 1px solid #000; padding-top: 2px; }
 @media print { .bar { display: none; } .page { padding: 0; } .scroll { overflow: visible; } thead { display: table-header-group; } }
</style></head><body>
<div class="bar"><button id="p">Print</button></div>
<div class="page">
  <div class="ttl">CASH RECEIPTS REGISTER</div>
  <div class="sub">National Housing Authority</div>
  ${period ? `<div class="sub">${jr_esc(period)}</div>` : ''}
  ${bookName ? `<div class="sub">${jr_esc(bookName)}</div>` : ''}
  <div class="scroll">
  <table class="reg">
    <thead>
      <tr>
        <th rowspan="2">JEV#</th><th rowspan="2">Balance<br>(Deposit)</th><th rowspan="2">Date</th>
        <th rowspan="2">Collecting Officer</th><th rowspan="2">Projects</th><th rowspan="2">Account No.</th>
        ${dCodes.length ? `<th colspan="${dCodes.length}">DEBIT</th>` : ''}
        ${cCodes.length ? `<th colspan="${cCodes.length}">CREDIT</th>` : ''}
      </tr>
      <tr>
        ${dCodes.map(c => acctHead(c, debitCols[c])).join('')}
        ${cCodes.map(c => acctHead(c, creditCols[c])).join('')}
      </tr>
    </thead>
    <tbody>${body}</tbody>
  </table>
  </div>
  <div class="foot">
    <div class="blk">PREPARED BY:<div class="nm">&nbsp;</div><div>Accounting Processor</div></div>
    <div class="blk">REVIEWED BY:<div class="nm">&nbsp;</div><div>Chief Corporate Accountant</div></div>
    <div class="blk">CERTIFIED CORRECT:<div class="nm">&nbsp;</div><div>Division Manager</div></div>
  </div>
</div>
<script>document.getElementById('p').onclick=function(){window.print();};<\/script>
</body></html>`;

    const w = window.open('', '_blank');
    if (!w) { jr_showError('Please allow pop-ups for this site to print the Cash Receipts Register.'); return; }
    w.document.open();
    w.document.write(html);
    w.document.close();
}
</script>
