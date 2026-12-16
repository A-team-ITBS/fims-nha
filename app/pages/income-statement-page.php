<?php
namespace PHPMaker2024\FIMS;
@session_start();

// Income Statement (Statement of Financial Performance) — one fiscal year's Revenue less
// Expenses, built from every JEV that was approved and POSTED to fims.general_ledger, via
// GET /income_statement (IncomeStatementService.php). Laid out like the Balance Sheet page:
// centered print title, then Revenue, Current Operating Expenses, Other Non-Operating
// Income/(Loss), Discounts and Rebates, Losses and Subsidy Income, each grouped by chart-of-
// accounts group (e.g. "4-02 Service and Business Income"), with the prior year beside it and
// a running Surplus/(Deficit) after each milestone. Read-only.
$_is_api = rtrim((string) Config('API.FIMS_URL'), '/');
$_is_api = preg_match('~/api$~', $_is_api) ? $_is_api : $_is_api . '/api';
?>

<link rel="stylesheet" href="/_shared/css/nha-fims.css?v=<?= @filemtime($_SERVER['DOCUMENT_ROOT'] . '/_shared/css/nha-fims.css') ?>" />


<style>
    /* Everything else comes from _shared/css/nha-fims.css: the financial statement kit (nha-fs-*, nha-pop*, nha-xp-*)
       and the report table (fims-report-table*). The one page-only rule: the COA Statement of Financial
       Performance shows its section bands and group headers in Title Case ("Revenue", "Service and Business
       Income"), not the shared report table's UPPERCASE — scoped to #is-root so other reports keep theirs. */
    #is-root table.fims-report-table tbody tr.fims-report-table-major-row td,
    #is-root table.fims-report-table tbody tr.fims-report-table-group-row td { text-transform: none; }
</style>

<div id="is-root" class="nha-root nha-fs">

    <!-- ── HEADER ─────────────────────────────────────────── -->
    <!-- same banner as User Access: app-page-header (styled by the global _shared/css/nha-fims.css) -->
    <div class="app-page-header no-print">
        <div class="app-page-header-icon">
            <svg width="22" height="22" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                <path stroke-linecap="round" stroke-linejoin="round" d="M4 19V5m4 14v-8m4 8V9m4 10V7m4 12V3"/>
            </svg>
        </div>
        <div>
            <h1 class="app-page-title">Income Statement</h1>
            <p class="app-page-subtitle">Statement of Financial Performance for the selected fiscal year. It adds up every Journal Entry Voucher
                that was approved and posted to the General Ledger, so a voucher still in review does not appear here.</p>
        </div>
        <div class="app-page-header-actions">
            <a href="IncomeStatementPrintHistoryPage" class="nha-btn-hdr" title="See every time this report was printed or downloaded, and check whether figures changed since">
                <svg width="13" height="13" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                Print History
            </a>
            <button id="is-refresh" type="button" class="nha-btn-hdr" title="Refresh">
                <svg width="13" height="13" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/></svg>
                Refresh
            </button>
        </div>
    </div>

    <!-- Format menu of the Print / Export button (fixed, so the banner's rounded corners can't clip it) -->
    <div id="is-export-menu" role="menu" class="nha-pop no-print" style="display:none;">
        <button type="button" role="menuitem" class="nha-pop-item" data-format="pdf"><strong>PDF</strong><small>Preview, then print or download</small></button>
        <button type="button" role="menuitem" class="nha-pop-item" data-format="xlsx"><strong>Excel</strong><small>Preview, then download (.xlsx)</small></button>
    </div>

    <!-- ── PRINT / EXPORT PREVIEW ─────────────────────────── -->
    <div id="is-overlay" class="nha-overlay no-print">
        <div class="nha-modal nha-modal-xl" role="dialog" aria-modal="true" aria-labelledby="is-x-title">
            <div class="nha-modal-hdr">
                <h3 class="nha-modal-title" id="is-x-title">Income Statement</h3>
                <button type="button" class="nha-modal-close" id="is-x-close" aria-label="Close">&times;</button>
            </div>
            <div class="nha-modal-body">
                <div class="nha-xp-bar">
                    <span class="nha-xp-info" id="is-x-info"></span>
                    <span class="nha-xp-actions">
                        <button type="button" class="nha-btn nha-btn-outline" id="is-x-print" disabled>Print</button>
                        <button type="button" class="nha-btn nha-btn-primary" id="is-x-download" disabled>Download</button>
                    </span>
                </div>
                <div class="nha-xp-stage">
                    <div class="nha-xp-msg" id="is-x-msg">Loading preview&hellip;</div>
                    <iframe class="nha-xp-frame" id="is-x-frame" title="Income Statement PDF preview" hidden></iframe>
                    <div class="nha-xp-sheet" id="is-x-sheet" hidden></div>
                </div>
                <div class="nha-xp-err" id="is-x-err" role="alert" hidden></div>
            </div>
        </div>
    </div>

    <div id="is-sample" class="nha-fs-alert nha-fs-alert-warn no-print" style="display:none;">
        <strong>Sample data.</strong> These figures are made up to show the layout. They are not from the General Ledger.
    </div>

    <!-- Error banner -->
    <div id="is-error" class="nha-error" style="display:none;">
        <svg fill="none" viewBox="0 0 24 24" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/></svg>
        <span id="is-error-msg">Failed to load data.</span>
    </div>

    <!-- Verify banner (shown only when opened from the Print History page with ?verifyLog=ID): compares the live
         figures against the snapshot saved when this copy was printed, and reports whether anything changed since. -->
    <div id="is-verify" class="no-print" style="display:none;"></div>

    <!-- ── FILTERS ────────────────────────────────────────── -->
    <div class="nha-filters no-print" style="display:flex; align-items:flex-end; gap:12px;">
        <div class="nha-filter-row" style="flex:1;">
            <div class="nha-filter-group">
                <label class="nha-filter-label" for="is-filter-fy">Fiscal Year</label>
                <select id="is-filter-fy" class="nha-filter-select"></select>
            </div>
            <div class="nha-filter-group">
                <label class="nha-filter-label" for="is-filter-book">Book</label>
                <select id="is-filter-book" class="nha-filter-select">
                    <option value="">All Books</option>
                </select>
            </div>
            <div class="nha-filter-group">
                <label class="nha-filter-label">Period Covered</label>
                <div style="display:flex; gap:8px; align-items:center;">
                    <input type="date" id="is-filter-period-from" class="nha-filter-select" style="flex:1;">
                    <span style="color:#999;">−</span>
                    <input type="date" id="is-filter-period-to" class="nha-filter-select" style="flex:1;">
                </div>
            </div>
            <div class="nha-filter-group">
                <label class="nha-filter-label" for="is-filter-view">View</label>
                <select id="is-filter-view" class="nha-filter-select">
                    <option value="consolidated" selected>Consolidated</option>
                    <option value="detailed">Detailed</option>
                    <option value="condensed">Condensed</option>
                </select>
            </div>
        </div>
        <button id="is-print-alt" type="button" class="nha-btn-hdr" title="Print or export the Income Statement" style="white-space:nowrap;">
            <svg width="13" height="13" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M6 9V2h12v7M6 18H4a2 2 0 01-2-2v-5a2 2 0 012-2h16a2 2 0 012 2v5a2 2 0 01-2 2h-2M6 14h12v8H6v-8z"/></svg>
            Print
        </button>
        <button id="is-clear" type="button" class="nha-btn-hdr nha-btn-outline" title="Reset the filters to their defaults" style="white-space:nowrap;">
            Clear
        </button>
    </div>
    <p id="is-filter-note" class="nha-fs-hint no-print" style="display:none;"></p>

    <!-- ── REPORT TITLE (shown only on print) ────────────── -->
    <div class="nha-fs-lh nha-fs-print-only" style="display:none;">
        <table><tr>
            <td class="nha-fs-lh-l">
                <img src="/_shared/images/letterhead/nha-logo.png" alt="NHA" class="nha-fs-lh-logo">
            </td>
            <td class="nha-fs-title nha-fs-lh-c">
                <div>NATIONAL HOUSING AUTHORITY</div>
                <div id="is-title-line2">STATEMENT OF FINANCIAL PERFORMANCE</div>
                <div id="is-title-line3">MAIN OFFICE</div>
                <div class="nha-fs-title-sub"><span id="is-report-date">—</span></div>
                <div id="is-title-filter" class="nha-fs-title-sub" style="display:none;"></div>
                <div id="is-title-peso" class="nha-fs-title-sub" style="display:none;">(In Philippine Peso)</div>
            </td>
            <td class="nha-fs-lh-r">
                <img src="/_shared/images/letterhead/pambansang-pabahay.png" alt="Pambansang Pabahay" class="nha-fs-lh-seal">
                <img src="/_shared/images/letterhead/bagong-pilipinas.png" alt="Bagong Pilipinas" class="nha-fs-lh-seal">
            </td>
        </tr></table>
    </div>

    <!-- ── TABLE ──────────────────────────────────────────── -->
    <div class="nha-table-wrap fims-report-table-wrap">
        <div class="nha-tbl-scroll fims-report-table-scroll">
            <table class="nha-tbl fims-report-table">
                <thead id="is-thead">
                    <tr>
                        <th>Particulars</th>
                        <th class="text-end" id="is-th-cur">Current Year</th>
                        <th class="text-end" id="is-th-prev">Prior Year</th>
                        <th class="text-end">Increase / (Decrease)</th>
                    </tr>
                </thead>
                <tbody id="is-tbody">
                    <tr><td colspan="4"><div class="nha-loader"><div class="nha-spinner-sm"></div> Loading…</div></td></tr>
                </tbody>
            </table>
        </div>
    </div>

    <!-- ── CERTIFICATION (shown only on print) ───────────── -->
    <div class="nha-fs-cert nha-fs-print-only" style="display:none;">
        <p>I HEREBY CERTIFY that the foregoing Statement of Financial Performance is a true and
            complete statement of the revenue earned and expenses incurred as shown in the books of accounts, prepared
            and presented in conformity with International Public Sector Accounting Standards (IPSAS).</p>
        <!-- Signatory blocks: Certified Correct (Accounting) · Recommending Approval (Financial Services) · Approved by (General Manager) -->
        <table class="nha-fs-sigs" style="width:100%;margin-top:18px;">
            <tr>
                <td style="width:50%;vertical-align:top;padding:4px 10px 28px;">
                    <div style="font-weight:700;margin-bottom:40px;">Certified Correct:</div>
                    <div style="font-weight:700;text-transform:uppercase;border-top:1px solid #000;padding-top:3px;display:inline-block;min-width:220px;">&nbsp;</div>
                    <div>Officer-In-Charge, Accounting Department</div>
                </td>
                <td style="width:50%;vertical-align:top;padding:4px 10px 28px;">
                    <div style="font-weight:700;margin-bottom:40px;">Recommending Approval:</div>
                    <div style="font-weight:700;text-transform:uppercase;border-top:1px solid #000;padding-top:3px;display:inline-block;min-width:220px;">&nbsp;</div>
                    <div>Officer-In-Charge, Financial Services Group</div>
                </td>
            </tr>
            <tr>
                <td colspan="2" style="text-align:center;vertical-align:top;padding:4px 10px 28px;">
                    <div style="font-weight:700;margin-bottom:40px;">Approved by:</div>
                    <div style="font-weight:700;text-transform:uppercase;border-top:1px solid #000;padding-top:3px;display:inline-block;min-width:220px;">&nbsp;</div>
                    <div>General Manager</div>
                </td>
            </tr>
        </table>
    </div>

</div><!-- /#is-root -->

<script src="https://cdnjs.cloudflare.com/ajax/libs/exceljs/4.4.0/exceljs.min.js"></script>
<script>
/* ══════════════════════════════════════════════════════════════
   INCOME STATEMENT   prefix: is_
═══════════════════════════════════════════════════════════════ */

const IS_BASE     = <?= json_encode($_is_api) ?>;
const IS_API      = IS_BASE + '/income_statement';
const IS_CONS_API = IS_BASE + '/income_statement/consolidated';
const IS_FY_API   = IS_BASE + '/fiscal_year/all';
const IS_BOOK_API = IS_BASE + '/books/all';
let is_books = [];        // [{book_id, name}] — labels the report title
let is_useSample = false; // sample-data preview, toggled from the console (see is_bindEvents)
let is_periodTimer = null; // debounce timer for the Period Covered date inputs

// Section order + the running "Surplus/(Deficit)" checkpoint grand row shown right after it.
const IS_SECTION_META = {
    revenue:                    { subtotalLabel: 'Total Revenue' },
    current_operating_expenses: { subtotalLabel: 'Current Operating Expenses', grandAfter: { label: 'Surplus (Deficit) from Current Operations', key: 'surplus_from_operations' } },
    other_non_operating_income: { subtotalLabel: 'Total Other Non-Operating Income/(Loss)' },
    discounts_and_rebates:      { subtotalLabel: 'Total Discounts and Rebates' },
    losses:                     { subtotalLabel: 'Total Losses', grandAfter: { label: 'Surplus (Deficit) Before Subsidy', key: 'surplus_before_subsidy' } },
    subsidy_income:             { subtotalLabel: 'Net Subsidy', grandAfter: { label: 'Surplus (Deficit) After Subsidy', key: 'surplus_after_subsidy' } },
};

const $is = id => document.getElementById(id);

function is_authFetch(url, opts = {}) {
    const headers = { ...(opts.headers || {}) };
    const t = window.ew && window.ew.API_JWT_TOKEN;
    if (t) headers['X-Authorization'] = 'Bearer ' + t;
    return fetch(url, { credentials: 'same-origin', ...opts, headers });
}

const IS_LOG_API = IS_BASE + '/income-statement/print-log';

async function is_boot() {
    await Promise.all([is_loadFiscalYears(), is_loadBooks()]);
    is_bindEvents();
    is_applyUrlFilters();     // verify mode (opened from Print History) seeds the filters from the URL
    await is_load();
    is_maybeVerify();         // …then, if ?verifyLog=ID, compare the live figures against the printed snapshot
}
if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', is_boot);
else is_boot();

/* Reset the filters to their defaults: current (or latest) fiscal year, All Books, no Period, Consolidated. */
function is_clearFilters() {
    const fy = $is('is-filter-fy');
    const now = String(new Date().getFullYear());
    const hasNow = [...fy.options].some(o => o.value === now);
    fy.value = hasNow ? now : (fy.options[0]?.value ?? now);
    $is('is-filter-book').value = '';
    $is('is-filter-period-from').value = '';
    $is('is-filter-period-to').value = '';
    $is('is-filter-view').value = 'consolidated';
    is_syncBookFilter();
    is_load();
}

function is_bindEvents() {
    $is('is-refresh')?.addEventListener('click', is_load);
    $is('is-filter-fy')?.addEventListener('change', is_load);
    $is('is-filter-book')?.addEventListener('change', is_load);
    $is('is-filter-view')?.addEventListener('change', () => { is_syncBookFilter(); is_load(); });
    is_syncBookFilter();

    // Period Covered: a change on either date reloads (debounced)
    const is_periodChanged = () => { clearTimeout(is_periodTimer); is_periodTimer = setTimeout(is_load, 350); };
    $is('is-filter-period-from')?.addEventListener('change', is_periodChanged);
    $is('is-filter-period-to')?.addEventListener('change', is_periodChanged);

    // Clear: reset every filter to its default, then reload.
    $is('is-clear')?.addEventListener('click', is_clearFilters);

    // Print / Export: the header button's menu (PDF | Excel) → the preview modal. The filter-row Print button opens the same menu.
    $is('is-export')?.addEventListener('click', e => { e.stopPropagation(); is_toggleMenu($is('is-export-menu').style.display === 'none'); });
    $is('is-print-alt')?.addEventListener('click', e => { e.stopPropagation(); is_toggleMenu($is('is-export-menu').style.display === 'none'); });
    $is('is-export-menu')?.addEventListener('click', e => {
        e.stopPropagation();
        const item = e.target.closest('.nha-pop-item');
        if (!item) return;
        is_toggleMenu(false);
        is_openExport(item.dataset.format);
    });
    document.addEventListener('click', () => is_toggleMenu(false));
    window.addEventListener('scroll', () => is_toggleMenu(false), true);
    window.addEventListener('resize', () => is_toggleMenu(false));
    $is('is-x-close')?.addEventListener('click', is_closeExport);
    $is('is-overlay')?.addEventListener('click', e => { if (e.target === $is('is-overlay')) is_closeExport(); });
    $is('is-x-print')?.addEventListener('click', is_printPdf);
    $is('is-x-download')?.addEventListener('click', is_downloadFile);
    document.addEventListener('keydown', e => {
        if (e.key === 'Escape' && $is('is-overlay').classList.contains('open')) { e.preventDefault(); is_closeExport(); }
    });

    /* Sample preview has no button: type `income_statement = true` in the browser console to show
       made-up figures, `income_statement = false` to go back to live data. */
    Object.defineProperty(window, 'income_statement', {
        configurable: true,
        get: () => is_useSample,
        set: v => {
            is_useSample = !!v;
            $is('is-sample').style.display = is_useSample ? 'block' : 'none';
            is_load();
        },
    });
}

/* Consolidated lays every book out as its own column, so picking one Book to filter down to
   doesn't apply — grey the control out instead of pretending it still does something. */
function is_syncBookFilter() {
    const isConsolidated = $is('is-filter-view').value === 'consolidated';
    const sel = $is('is-filter-book');
    sel.disabled = isConsolidated;
    sel.closest('.nha-filter-group').style.opacity = isConsolidated ? 0.5 : 1;
}

async function is_loadFiscalYears() {
    const sel = $is('is-filter-fy');
    let years = [];
    try {
        const res  = await is_authFetch(IS_FY_API);
        if (!res.ok) throw new Error('HTTP ' + res.status);
        const json = await res.json();
        if (!json.success) throw new Error(json.message || 'Failed to load fiscal years.');
        years = (json.data ?? []).map(r => Number(r.fiscal_yr)).filter(Boolean);
    } catch (e) {
        is_showError('Fiscal years: ' + e.message);
    }
    const now = new Date().getFullYear();
    if (!years.length) years = [now];
    years = [...new Set(years)].sort((a, b) => b - a);
    sel.innerHTML = years.map(y => `<option value="${y}">${y}</option>`).join('');
    sel.value = String(years.includes(now) ? now : years[0]);
}

async function is_loadBooks() {
    const sel = $is('is-filter-book');
    try {
        const res  = await is_authFetch(IS_BOOK_API);
        if (!res.ok) throw new Error('HTTP ' + res.status);
        const json = await res.json();
        if (!json.success) throw new Error(json.message || 'Failed to load books.');
        is_books = json.data ?? [];
        sel.innerHTML = '<option value="">All Books</option>' +
            is_books.map(r => `<option value="${is_esc(r.book_id)}">${is_esc(r.name)}</option>`).join('');
    } catch (e) {
        is_showError('Books: ' + e.message);
    }
}

/* ── Load ──────────────────────────────────────────────────── */
async function is_load() {
    window.PagePreloader?.show();
    is_hideError();
    const fy   = $is('is-filter-fy').value;
    const book = $is('is-filter-book').value;
    const view = $is('is-filter-view').value || 'consolidated';
    const periodFrom = $is('is-filter-period-from').value;
    const periodTo   = $is('is-filter-period-to').value;
    const addFilters = params => {
        if (periodFrom) params.set('period_from', periodFrom);
        if (periodTo)   params.set('period_to', periodTo);
    };
    try {
        if (view === 'consolidated') {
            let data;
            if (is_useSample) {
                data = is_sampleConsolidatedData(Number(fy) || new Date().getFullYear());
            } else {
                const params = new URLSearchParams();
                if (fy) params.set('fiscal_yr', fy);
                addFilters(params);
                const res  = await is_authFetch(`${IS_CONS_API}?${params}`);
                if (!res.ok) throw new Error('HTTP ' + res.status);
                const json = await res.json();
                if (!json.success) throw new Error(json.message || 'Failed to load the Consolidated Statement of Financial Performance.');
                data = json.data;
            }
            is_mergeConsolidatedBooks(data, 'Main Office', 'CISFA', 'Main Office / CISFA');
            is_renderTitle(data.fiscal_yr, null, 'consolidated');
            is_renderConsolidated(data);
            is_renderFilterNote(data);
        } else {
            let data;
            if (is_useSample) {
                data = is_applyViewMode(is_sampleData(Number(fy) || new Date().getFullYear()), view);
            } else {
                const params = new URLSearchParams();
                if (fy) params.set('fiscal_yr', fy);
                if (book) params.set('book_id', book);
                params.set('view_mode', view);
                addFilters(params);
                const res  = await is_authFetch(`${IS_API}?${params}`);
                if (!res.ok) throw new Error('HTTP ' + res.status);
                const json = await res.json();
                if (!json.success) throw new Error(json.message || 'Failed to load the Income Statement.');
                data = json.data;
            }
            is_renderTitle(data.fiscal_yr, book, view);
            is_renderSingleThead();
            is_render(data);
            is_renderFilterNote(data);
        }
    } catch (e) {
        is_renderFilterNote(null);
        if (view === 'consolidated') is_renderConsolidated(null, Number(fy) || new Date().getFullYear());
        else { is_renderSingleThead(); is_render(null, Number(fy) || new Date().getFullYear()); }
        is_showError('Could not load data: ' + e.message);
    } finally {
        window.PagePreloader?.hide();
    }
}

/* The filter line under the table title and in the PDF / Excel title block, e.g.
   "Period: 01/01/2026 – 03/31/2026" — from the Period Covered inputs. */
function is_filterText(d) {
    const from = $is('is-filter-period-from')?.value;
    const to   = $is('is-filter-period-to')?.value;
    if (!from && !to) return '';
    const fmt = s => s ? new Date(s + 'T00:00:00').toLocaleDateString('en-PH', { year: 'numeric', month: '2-digit', day: '2-digit' }) : '…';
    return 'Period: ' + fmt(from) + ' – ' + fmt(to);
}

/* Shows / hides the filter note and the title's filter line for the data just rendered. */
function is_renderFilterNote(d) {
    const text = is_filterText(d);
    const note = $is('is-filter-note'), line = $is('is-title-filter');
    line.textContent = text;
    line.style.display = text ? 'block' : 'none';
    note.textContent = text ? 'Filtered by ' + text + '.' : '';
    note.style.display = text ? 'block' : 'none';
}

/* An account row's title as a link to that account's General Ledger, on this page's Fiscal year / Book
   (general-ledger-page.php reads these parameters). */
function is_accountTitleHtml(title, code, bookId) {
    if (!code || is_useSample) return is_esc(title);
    const p = new URLSearchParams({ account_code: code, account_title: title || '' });
    const fy = $is('is-filter-fy').value;
    if (fy) p.set('fiscal_yr', fy);
    if (bookId) p.set('book_id', bookId);
    return `<a href="${is_esc('GeneralLedgerPage?' + p)}" title="Open this account's General Ledger" style="color:inherit;text-decoration:underline dotted;">${is_esc(title)}</a>`;
}

function is_renderTitle(fiscalYr, bookId, view) {
    const fy = Number(fiscalYr);
    const line2 = $is('is-title-line2'), line3 = $is('is-title-line3'), peso = $is('is-title-peso');
    if (view === 'consolidated') {
        line2.innerHTML = 'Consolidated STATEMENTS OF FINANCIAL PERFORMANCE';
        line3.style.display = 'none';
        peso.style.display = 'block';
        $is('is-report-date').textContent = 'For the Year Ended December 31, ' + fy;
    } else {
        // COA format: "<Detailed|Condensed> STATEMENTS OF FINANCIAL PERFORMANCE" / "For the Period Ended December 31, <fy> and <fy-1>" / "(In Philippine Peso)"
        const prefix = view === 'detailed' ? 'Detailed ' : (view === 'condensed' ? 'Condensed ' : '');
        line2.textContent = prefix + 'STATEMENTS OF FINANCIAL PERFORMANCE';
        line3.style.display = 'none';
        peso.style.display = 'block';
        $is('is-report-date').textContent = 'For the Period Ended December 31, ' + fy + ' and ' + (fy - 1);
    }
}

/* The single-entity table always has the same 5 columns, so just restore them — rebuilt because
   is_renderConsolidated() replaces the whole <thead> with one column per book. */
function is_renderSingleThead() {
    $is('is-thead').innerHTML = `<tr>
        <th>Particulars</th>
        <th class="text-end" id="is-th-cur">Current Year</th>
        <th class="text-end" id="is-th-prev">Prior Year</th>
        <th class="text-end">INCREASE (DECREASE)</th>
    </tr>`;
}

/* Combine two of the consolidated columns into one (NHA presents Main Office and CISFA together):
   the kept book absorbs the merged book's figures in every per-book map, the merged book's column is
   dropped, and the kept column is relabelled. The TOTAL column is unchanged (it already sums all books).
   Matched by name so it survives book_id changes; a no-op if either book is absent. */
function is_mergeConsolidatedBooks(d, keepName, mergeName, label) {
    if (!d || !Array.isArray(d.books)) return d;
    const keepBook  = d.books.find(b => b.name === keepName);
    const mergeBook = d.books.find(b => b.name === mergeName);
    if (!keepBook || !mergeBook) return d;
    const keepId = String(keepBook.book_id), mergeId = String(mergeBook.book_id);

    d.books = d.books.filter(b => b.book_id !== mergeBook.book_id);
    if (label) keepBook.name = label;

    // Fold the merged book into the kept book in every { book_id: amount } map, then drop it.
    const fold = obj => {
        if (!obj || typeof obj !== 'object') return;
        if (Array.isArray(obj)) { obj.forEach(fold); return; }
        Object.keys(obj).forEach(k => {
            const v = obj[k];
            if ((k === 'by_book' || k.endsWith('_by_book')) && v && typeof v === 'object') {
                v[keepId] = (Number(v[keepId]) || 0) + (Number(v[mergeId]) || 0);
                delete v[mergeId];
            } else if (v && typeof v === 'object') {
                fold(v);
            }
        });
    };
    fold(d);
    return d;
}

/* ── Consolidated table (multi-entity: one column per fims.books entity + TOTAL) ──────────── */
function is_renderConsolidated(d, fallbackFy) {
    const tbody = $is('is-tbody');

    const books = d ? d.books : [];
    const colCount = 1 + books.length + 1; // Particulars, one per book, TOTAL

    $is('is-thead').innerHTML = `<tr>
        <th>Particulars</th>
        ${books.map(b => `<th class="text-end">${is_esc(b.name)}</th>`).join('')}
        <th class="text-end">TOTAL</th>
    </tr>`;

    if (!d || !d.sections || !d.sections.length) {
        tbody.innerHTML = `<tr><td colspan="${colCount}"><div class="nha-empty nha-empty-sm"><span class="nha-empty-title">Nothing posted yet for this fiscal year.</span></div></td></tr>`;
        return;
    }

    const html = [];
    const amounts = byBook => books.map(b => `<td class="text-end nha-mono fims-report-table-num">${is_peso(byBook[b.book_id] ?? 0)}</td>`).join('');
    const row = (cls, title, byBook, total) =>
        `<tr class="${cls}"><td>${is_esc(title)}</td>${amounts(byBook)}<td class="text-end nha-mono fims-report-table-num">${is_peso(total)}</td></tr>`;
    const grand = (title, byBook, total) =>
        `<tr class="fims-report-table-grand-row"><td>${is_esc(title)}</td>${amounts(byBook)}<td class="text-end nha-mono fims-report-table-num">${is_peso(total)}</td></tr>`;

    d.sections.forEach(s => {
        const meta = IS_SECTION_META[s.key] || {};
        html.push(`<tr class="fims-report-table-major-row"><td colspan="${colCount}">${is_esc(s.label)}</td></tr>`);
        s.groups.forEach(g => {
            html.push(row('fims-report-table-group-row', g.group_title, g.by_book, g.total));
            g.subgroups.forEach(sg => {
                if (sg.group_title) html.push(row('fims-report-table-subgroup-row', sg.group_title, sg.by_book, sg.total));
                sg.accounts.forEach(a => html.push(Number(a.total)
                    ? `<tr class="fims-report-table-row"><td>${is_accountTitleHtml(a.account_title, a.account_code, '')}</td>${amounts(a.by_book)}<td class="text-end nha-mono fims-report-table-num">${is_peso(a.total)}</td></tr>`
                    : row('fims-report-table-row', a.account_title, a.by_book, a.total)));
            });
        });
        html.push(row('fims-report-table-subtotal-row', meta.subtotalLabel || ('Total ' + s.label), s.subtotal_by_book, s.subtotal_total));
        if (meta.grandAfter) {
            html.push(grand(meta.grandAfter.label, d.totals[meta.grandAfter.key + '_by_book'], d.totals[meta.grandAfter.key]));
        }
    });
    tbody.innerHTML = html.join('');
}

/* ── Table ─────────────────────────────────────────────────── */
function is_render(d, fallbackFy) {
    const tbody = $is('is-tbody');
    const fy    = d ? d.fiscal_yr : fallbackFy;

    // Condensed carries a "Notes" column (COA format), inserted after Particulars → 5 columns; detailed has 4.
    const isCondensed = d && d.view_mode === 'condensed';
    const nCols = isCondensed ? 5 : 4;
    $is('is-thead').innerHTML = `<tr>
        <th>Particulars</th>
        ${isCondensed ? '<th class="text-center">Notes</th>' : ''}
        <th class="text-end" id="is-th-cur">${d ? fy : 'Current Year'}</th>
        <th class="text-end" id="is-th-prev">${d ? (fy - 1) : 'Prior Year'}</th>
        <th class="text-end">INCREASE (DECREASE)</th>
    </tr>`;

    const hasData = d && d.sections && d.sections.length > 0;
    if (!d || !hasData) {
        tbody.innerHTML = `<tr><td colspan="${nCols}"><div class="nha-empty nha-empty-sm"><span class="nha-empty-title">Nothing posted yet for this fiscal year.</span></div></td></tr>`;
        return;
    }

    const html = [];
    // The Notes cell (condensed only) sits between the title and the amounts; empty except on group lines.
    const noteCell = note => isCondensed ? `<td class="text-center fims-report-table-note">${is_esc(note || '')}</td>` : '';
    const amounts = (cur, prev) => `
        <td class="text-end nha-mono fims-report-table-num">${is_peso(cur)}</td>
        <td class="text-end nha-mono fims-report-table-num">${is_peso(prev)}</td>
        <td class="text-end nha-mono fims-report-table-num">${is_peso(cur - prev)}</td>`;
    const row = (cls, title, cur, prev, note) =>
        `<tr class="${cls}"><td>${is_esc(title)}</td>${noteCell(note)}${amounts(cur, prev)}</tr>`;
    // A group header in Condensed: its Note, no amounts (the subgroup lines beneath carry them).
    const headerRow = (title, note) =>
        `<tr class="fims-report-table-group-row"><td>${is_esc(title)}</td>${noteCell(note)}<td></td><td></td><td></td></tr>`;
    const grand = (title, cur, prev) =>
        `<tr class="fims-report-table-grand-row"><td>${is_esc(title)}</td>${noteCell('')}${amounts(cur, prev)}</tr>`;

    // A condensed group "expands" (header + subgroup lines + "Total <group>") when it has 2+ titled
    // subgroups. When a section has only one such group its "Total <group>" would just repeat the
    // section total alongside it, so it is suppressed and the section flows straight to its total.
    // Every standard line item is listed, including those that are zero in both years (shown as 0.00).
    const is_expands = g => (g.subgroups || []).filter(sg => sg.group_title).length >= 2;

    d.sections.forEach(s => {
        const meta = IS_SECTION_META[s.key] || {};
        const expandingCount = isCondensed ? s.groups.filter(is_expands).length : 0;
        html.push(`<tr class="fims-report-table-major-row"><td colspan="${nCols}">${is_esc(s.label)}</td></tr>`);
        s.groups.forEach(g => {
            if (isCondensed) {
                // COA Condensed: a group with two or more titled subgroups prints as a header (its Note)
                // + one line per subgroup + a "Total <group>"; a group that is a single line (one/empty
                // subgroup) prints as that one line, carrying the Note and the amounts. Zero lines are kept.
                const subs = (g.subgroups || []).filter(sg => sg.group_title);
                if (subs.length >= 2) {
                    html.push(headerRow(g.group_title, g.note));
                    subs.forEach(sg => html.push(row('fims-report-table-row', sg.group_title, sg.balance, sg.prev_balance)));
                    if (expandingCount > 1) html.push(row('fims-report-table-subtotal-row', 'Total ' + g.group_title, g.balance, g.prev_balance));
                } else {
                    // A one-line group (one/empty subgroup) sits at the group level too — same row style as a
                    // header, but carrying the note AND the amounts (there are no subgroup lines beneath it).
                    html.push(row('fims-report-table-group-row', g.group_title, g.balance, g.prev_balance, g.note));
                }
            } else {
                html.push(row('fims-report-table-group-row', g.group_title, g.balance, g.prev_balance));
                g.subgroups.forEach(sg => {
                    if (sg.group_title) html.push(row('fims-report-table-subgroup-row', sg.group_title, sg.balance, sg.prev_balance));
                    sg.accounts.forEach(a => html.push((Number(a.balance) || Number(a.prev_balance))
                        ? `<tr class="fims-report-table-row"><td>${is_accountTitleHtml(a.account_title, a.account_code, d.book_id)}</td>${amounts(a.balance, a.prev_balance)}</tr>`
                        : row('fims-report-table-row', a.account_title, a.balance, a.prev_balance)));
                });
            }
        });
        html.push(row('fims-report-table-subtotal-row', meta.subtotalLabel || ('Total ' + s.label), s.subtotal, s.prev_subtotal));
        if (meta.grandAfter) {
            html.push(grand(meta.grandAfter.label, d.totals[meta.grandAfter.key], d.totals['prev_' + meta.grandAfter.key]));
        }
    });
    tbody.innerHTML = html.join('');
}

/* The Notes-to-Financial-Statements number shown in the Condensed view's Notes column, keyed by
   the normalized group title — mirrors IncomeStatementService::NOTE_MAP so the sample preview
   carries the same numbers as live data. */
const IS_NOTE_MAP = {
    serviceandbusinessincome:             '24',
    personnelservices:                    '25',
    maintenanceandotheroperatingexpenses: '26',
    financialexpenses:                    '27',
    assistancesubsidycontribution:        '28',
    noncashexpenses:                      '29',
    gains:                                '30',
    othernonoperatingincome:              '30',
    discountsandrebates:                  '30',
    losses:                               '30',
    assistanceandsubsidyfrom:             '31',
};
const is_noteKey = t => String(t || '').toLowerCase().replace(/[^a-z0-9]/g, '');

/* Mirrors IncomeStatementService::build()'s view-mode stripping, client-side, so "Preview sample
   data" reflects the View toggle too instead of always showing the fully detailed sample.
   Condensed keeps the groups and their subgroups (COA format: subgroup lines + a Notes column),
   dropping only the accounts under them. */
function is_applyViewMode(data, view) {
    data.view_mode = view;
    data.sections.forEach(s => {
        s.groups.forEach(g => {
            if (view === 'condensed') {
                g.subgroups.forEach(sg => { sg.accounts = []; });
                g.note = IS_NOTE_MAP[is_noteKey(g.group_title)] || '';
            } else if (view !== 'detailed') {
                g.subgroups = [];
            }
        });
    });
    return data;
}

/* ── Sample figures (layout preview only; same shape as GET /income_statement) ── */
function is_sampleData(fy) {
    const acct = (code, title, b, p) => ({ account_code: code, account_title: title, balance: b, prev_balance: p });
    const sub  = (code, title, accts) => ({
        group_code: code, group_title: title, accounts: accts,
        balance: accts.reduce((s, a) => s + a.balance, 0), prev_balance: accts.reduce((s, a) => s + a.prev_balance, 0),
    });
    const grp  = (code, title, subs) => ({
        group_code: code, group_title: title, subgroups: subs,
        balance: subs.reduce((s, sg) => s + sg.balance, 0), prev_balance: subs.reduce((s, sg) => s + sg.prev_balance, 0),
    });
    const sec = (key, label, groups) => ({
        key, label, groups,
        subtotal: groups.reduce((s, g) => s + g.balance, 0), prev_subtotal: groups.reduce((s, g) => s + g.prev_balance, 0),
    });

    const revenue = sec('revenue', 'Revenue', [
        grp('4-02', 'Service and Business Income', [
            sub('4-02-01', 'Service Income', [
                acct('4-02-01-010', 'Permit Fees', 63948.15, 63548.15),
                acct('4-02-01-130', 'Processing Fees', 44050438.29, 43342390.47),
            ]),
            sub('4-02-02', 'Business Income', [
                acct('4-02-02-050', 'Rent/Lease Income', 384347208.54, 378217101.08),
                acct('4-02-02-160', 'Sales Revenue', 477145293.44, 414715713.15),
            ]),
        ]),
        grp('4-04', 'Shares, Donations and Grants', [sub('', '', [acct('4-04-02-010', 'Donations in Cash', 0, 0)])]),
    ]);
    const opex = sec('current_operating_expenses', 'Less: Current Operating Expenses', [
        grp('5-01', 'Personnel Services', [
            sub('5-01-01', 'Salaries and Wages', [acct('5-01-01-010', 'Salaries and Wages-Regular', 998938336.09, 998506906.09)]),
        ]),
        grp('5-02', 'Maintenance and Other Operating Expenses', [
            sub('5-02-04', 'Utility Expenses', [acct('5-02-04-020', 'Electricity Expenses', 41172147.85, 40044530.96)]),
        ]),
        grp('5-03', 'Financial Expenses', [sub('', '', [acct('5-03-01-040', 'Bank Charges', 129192.54, 118785.00)])]),
        grp('5-02-14', 'Assistance/Subsidy/Contribution', [sub('', '', [acct('5-02-14-990', 'Assistance/Subsidies/Contribution-Others', 0, 0)])]),
        grp('5-05', 'Non-Cash Expenses', [
            sub('5-05-01', 'Depreciation', [acct('5-05-01-050', 'Depreciation-Machinery and Equipment', 29120670.58, 29069283.22)]),
            sub('5-05-03', 'Impairment Loss', [acct('5-05-03-020', 'Impairment Loss-Loans and Receivables', 384834335.62, 340748457.16)]),
        ]),
    ]);
    const nonOp = sec('other_non_operating_income', 'Add: Other Non-Operating Income/(Loss)', [
        grp('4-05', 'Gains', [sub('', '', [acct('4-05-01-170', 'Gain on Sale of Unserviceable Property', 145411.97, 145411.97)])]),
        grp('4-06', 'Other Non-Operating Income', [sub('', '', [acct('4-06-99-990', 'Miscellaneous Income', 18718277.64, 12707829.36)])]),
    ]);
    const discounts = sec('discounts_and_rebates', 'Less: Discounts and Rebates', [
        grp('5-05-05', 'Discounts and Rebates', [sub('', '', [acct('5-05-05-020', 'Rebates', 56768232.31, 51093479.69)])]),
    ]);
    const losses = sec('losses', 'Less: Losses', [
        grp('5-05-04', 'Losses', [sub('', '', [acct('5-05-04-080', 'Loss on Sale of Assets', 102959.36, 102959.36)])]),
    ]);
    const subsidy = sec('subsidy_income', 'Add (Deduct): Subsidy Income', [
        grp('4-03', 'Assistance and Subsidy from', [sub('', '', [acct('4-03-01-010', 'Subsidy from National Government', 5531211983.00, 5531211983.00)])]),
    ]);

    const sections = [revenue, opex, nonOp, discounts, losses, subsidy];
    const surplusFromOps       = revenue.subtotal - opex.subtotal;
    const surplusBeforeSubsidy = surplusFromOps + nonOp.subtotal - discounts.subtotal - losses.subtotal;
    const surplusAfterSubsidy  = surplusBeforeSubsidy + subsidy.subtotal;
    const prevSurplusFromOps       = revenue.prev_subtotal - opex.prev_subtotal;
    const prevSurplusBeforeSubsidy = prevSurplusFromOps + nonOp.prev_subtotal - discounts.prev_subtotal - losses.prev_subtotal;
    const prevSurplusAfterSubsidy  = prevSurplusBeforeSubsidy + subsidy.prev_subtotal;

    return {
        fiscal_yr: fy, prev_year: fy - 1, book_id: null, sections,
        totals: {
            surplus_from_operations: surplusFromOps, surplus_before_subsidy: surplusBeforeSubsidy, surplus_after_subsidy: surplusAfterSubsidy,
            prev_surplus_from_operations: prevSurplusFromOps, prev_surplus_before_subsidy: prevSurplusBeforeSubsidy, prev_surplus_after_subsidy: prevSurplusAfterSubsidy,
        },
    };
}

/* ── Sample figures for the Consolidated view (layout preview only; same shape as GET
   /income_statement/consolidated) — reuses is_sampleData()'s single-entity figures as "Main
   Office" and makes up small CISFA/NGC/MPLC figures so the multi-column layout has something to show. */
function is_sampleConsolidatedData(fy) {
    const books = [
        { book_id: 1, name: 'Main Office' },
        { book_id: 2, name: 'CISFA' },
        { book_id: 3, name: 'NGC' },
        { book_id: 4, name: 'MPLC / PPMO' },
    ];
    const factor = { 1: 1, 2: 0.03, 3: 0.025, 4: 0.005 };
    const byBook = v => Object.fromEntries(books.map(b => [b.book_id, Math.round(v * factor[b.book_id])]));
    const sumByBook = byBookObj => Object.values(byBookObj).reduce((t, v) => t + v, 0);

    const base = is_sampleData(fy);
    const pivotAccount = a => {
        const by_book = byBook(a.balance);
        return { account_code: a.account_code, account_title: a.account_title, by_book, total: sumByBook(by_book) };
    };
    const sections = base.sections.map(s => ({
        key: s.key, label: s.label,
        groups: s.groups.map(g => {
            const subgroups = g.subgroups.map(sg => {
                const accounts = sg.accounts.map(pivotAccount);
                const sgByBook = byBook(sg.balance);
                return { group_code: sg.group_code, group_title: sg.group_title, accounts, by_book: sgByBook, total: sumByBook(sgByBook) };
            });
            const gByBook = byBook(g.balance);
            return { group_code: g.group_code, group_title: g.group_title, subgroups, by_book: gByBook, total: sumByBook(gByBook) };
        }),
        subtotal_by_book: byBook(s.subtotal), subtotal_total: sumByBook(byBook(s.subtotal)),
    }));

    const byKey = key => sections.find(s => s.key === key);
    const surplusFromOpsByBook = Object.fromEntries(books.map(b => [b.book_id,
        (byKey('revenue').subtotal_by_book[b.book_id] ?? 0) - (byKey('current_operating_expenses').subtotal_by_book[b.book_id] ?? 0)]));
    const surplusBeforeSubsidyByBook = Object.fromEntries(books.map(b => [b.book_id,
        surplusFromOpsByBook[b.book_id]
        + (byKey('other_non_operating_income').subtotal_by_book[b.book_id] ?? 0)
        - (byKey('discounts_and_rebates').subtotal_by_book[b.book_id] ?? 0)
        - (byKey('losses').subtotal_by_book[b.book_id] ?? 0)]));
    const surplusAfterSubsidyByBook = Object.fromEntries(books.map(b => [b.book_id,
        surplusBeforeSubsidyByBook[b.book_id] + (byKey('subsidy_income').subtotal_by_book[b.book_id] ?? 0)]));

    return {
        fiscal_yr: fy, books, sections,
        totals: {
            surplus_from_operations: sumByBook(surplusFromOpsByBook),
            surplus_before_subsidy: sumByBook(surplusBeforeSubsidyByBook),
            surplus_after_subsidy: sumByBook(surplusAfterSubsidyByBook),
            surplus_from_operations_by_book: surplusFromOpsByBook,
            surplus_before_subsidy_by_book: surplusBeforeSubsidyByBook,
            surplus_after_subsidy_by_book: surplusAfterSubsidyByBook,
        },
    };
}

/* ── Excel export ──────────────────────────────────────────── */
/* Built from the table currently on screen, so it matches whichever View (Consolidated / Detailed / Condensed)
   is showing, including the one-column-per-book layout. Row classes decide the styling; amounts are parsed
   back from the "₱ 1,234.00" / "(₱ 1,234.00)" text into real numbers. */
function is_parseAmount(text) {
    const t = String(text || '').trim();
    if (!/\d/.test(t)) return null;
    const n = Number(t.replace(/[^0-9.]/g, ''));
    return /^\(/.test(t) ? -n : n;
}

const IS_CERT = 'I HEREBY CERTIFY that the foregoing Statement of Financial Performance is a true and complete statement of the revenue earned and expenses incurred as shown in the books of accounts, prepared and presented in conformity with International Public Sector Accounting Standards (IPSAS).';

/* The table on screen as data — the ONE source the PDF payload, the Excel preview and the Excel workbook are all made from, so
   the three can't disagree. rows[]: { cls (the row's classes), major (a colspan section band), title, values (amounts, null = blank) }. */
function is_sheetModel() {
    const text = el => el.textContent.trim();
    const head = [...document.querySelectorAll('#is-thead th')].map(text);
    const notesIdx = head.indexOf('Notes');   // the Condensed sheet's text column, or -1
    const titleLines = [
        { text: 'NATIONAL HOUSING AUTHORITY', bold: true },
        { text: text($is('is-title-line2')), bold: true },
    ];
    if ($is('is-title-line3').style.display !== 'none') titleLines.push({ text: text($is('is-title-line3')), bold: true });
    titleLines.push({ text: text($is('is-report-date')), bold: false });
    if ($is('is-title-filter').style.display !== 'none') titleLines.push({ text: text($is('is-title-filter')), bold: false });
    if ($is('is-title-peso').style.display !== 'none') titleLines.push({ text: text($is('is-title-peso')), bold: false });

    const rows = [...document.querySelectorAll('#is-tbody tr')].map(tr => {
        const cells = [...tr.cells];
        // The Notes column (condensed) stays a string; every other column is parsed back to a number.
        const values = cells.slice(1).map((c, i) => (notesIdx !== -1 && i + 1 === notesIdx) ? (text(c) || null) : is_parseAmount(c.textContent));
        return { cls: tr.className, major: cells.length === 1, title: text(cells[0]), values };
    });
    return { head, nCols: head.length, notesIdx, titleLines: titleLines.filter(l => l.text), rows };
}

/* The row's kind, as the server's print form names it (BalanceSheetPrintService). "group-row" is also inside "subgroup-row", so that is tested first.
   The grand rows here are the running "Surplus (Deficit)" checkpoints. */
function is_rowKind(r) {
    if (r.major) return 'major';
    if (/grand-row/.test(r.cls)) return 'grand';
    if (/subtotal-row/.test(r.cls)) return 'subtotal';
    if (/subgroup-row/.test(r.cls)) return 'subgroup';
    if (/group-row/.test(r.cls)) return 'group';
    return 'account';
}

/* ══════════════════════════════════════════════════════════════
   PRINT AUDIT TRAIL  — record each explicit Print / Download, and (verify mode) check a printed
   copy against the live figures. Snapshot = the exact figures on screen; the server hashes them so
   a later edit to a voucher shows up as a difference. Backed by app/routes/income_statement_print_log.php.
═══════════════════════════════════════════════════════════════ */

/* The figures on screen as the snapshot the audit trail stores — the SAME model the PDF/Excel use,
   so what is logged is exactly what is printed. { title_lines, columns, rows:[{kind,title,values}] }. */
function is_snapshot() {
    const m = is_sheetModel();
    return {
        title_lines: m.titleLines,
        columns: m.head,
        rows: m.rows.map(r => ({ kind: is_rowKind(r), title: r.title, values: r.values })),
    };
}

/* Record one print / download. Never blocks or breaks the actual print — any failure is swallowed. */
async function is_recordPrint(action) {
    try {
        if (!is_hasData()) return;
        const payload = {
            report_type:  'IS',
            report_title: [$is('is-title-line2').textContent, $is('is-report-date').textContent].filter(Boolean).join(' — '),
            fiscal_year:  $is('is-filter-fy').value || null,
            book_id:      $is('is-filter-book').value || null,
            view_mode:    $is('is-filter-view').value || null,
            period_from:  $is('is-filter-period-from').value || null,
            period_to:    $is('is-filter-period-to').value || null,
            format:       is_x.format === 'xlsx' ? 'xlsx' : 'pdf',
            action:       action,
            snapshot:     is_snapshot(),
        };
        await is_authFetch(IS_LOG_API, {
            method: 'POST', headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify(payload),
        });
    } catch (e) { /* audit logging must never interrupt printing */ }
}

/* Verify mode: the Print History page links here with ?verifyLog=ID plus the filters that copy was
   printed with, so the same figures re-render before we compare. */
function is_verifyParams() { return new URLSearchParams(window.location.search); }

function is_applyUrlFilters() {
    const p = is_verifyParams();
    if (!p.get('verifyLog')) return;
    const set = (id, v) => { const el = $is(id); if (el && v != null) el.value = v; };
    if (p.get('vmode'))     set('is-filter-view', p.get('vmode'));   // "vmode" not "view" (PHPMaker reserves ?view=)
    if (p.get('fiscal_yr')) set('is-filter-fy', p.get('fiscal_yr'));
    if (p.get('book_id'))   set('is-filter-book', p.get('book_id'));
    set('is-filter-period-from', p.get('period_from') || '');
    set('is-filter-period-to',   p.get('period_to') || '');
    is_syncBookFilter();
}

async function is_maybeVerify() {
    const id = is_verifyParams().get('verifyLog');
    if (!id) return;
    if (!is_hasData()) { is_showVerify('warn', 'There are no figures for these filters, so this printed copy can’t be compared.'); return; }
    try {
        const res = await is_authFetch(`${IS_LOG_API}/${encodeURIComponent(id)}/verify`, {
            method: 'POST', headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ snapshot: is_snapshot() }),
        });
        const json = await res.json();
        if (!json.success) throw new Error(json.message || 'Verification failed.');
        is_showVerifyResult(json.data);
    } catch (e) {
        is_showVerify('warn', 'Could not check this printed copy: ' + e.message);
    }
}

function is_showVerify(kind, html) {
    const el = $is('is-verify');
    const style = kind === 'ok'
        ? 'background:#e8f5e9;border:1px solid #66bb6a;color:#1b5e20;'
        : (kind === 'danger' ? 'background:#fdecea;border:1px solid #ef5350;color:#b71c1c;'
                             : 'background:#fff8e1;border:1px solid #ffca28;color:#8a6d00;');
    el.setAttribute('style', style + 'display:block;border-radius:8px;padding:12px 14px;margin:0 0 12px;font-size:13px;line-height:1.5;');
    el.innerHTML = html;
}

function is_showVerifyResult(d) {
    const who  = d.printed_by_name ? is_esc(d.printed_by_name) : 'someone';
    const when = d.printed_at ? new Date(String(d.printed_at).replace(' ', 'T')).toLocaleString('en-PH') : 'an earlier date';
    if (d.status === 'unchanged') {
        is_showVerify('ok', `<strong>✓ Unchanged.</strong> These figures still match the copy printed by ${who} on ${when}.`);
        return;
    }
    const diffs = Array.isArray(d.differences) ? d.differences : [];
    const rows = diffs.map(x =>
        `<tr>
            <td style="padding:3px 8px;border-top:1px solid #f0c0bc;">${is_esc(x.title)}</td>
            <td style="padding:3px 8px;border-top:1px solid #f0c0bc;">${is_esc(x.column)}</td>
            <td style="padding:3px 8px;border-top:1px solid #f0c0bc;text-align:right;white-space:nowrap;">${is_esc(x.printed)}</td>
            <td style="padding:3px 8px;border-top:1px solid #f0c0bc;text-align:right;white-space:nowrap;">${is_esc(x.current)}</td>
        </tr>`).join('');
    is_showVerify('danger',
        `<strong>⚠ Figures changed.</strong> The numbers below differ from the copy printed by ${who} on ${when}.`
        + (rows ? `<table style="width:100%;border-collapse:collapse;margin-top:8px;font-size:12px;">
            <thead><tr style="text-align:left;">
                <th style="padding:3px 8px;">Particulars</th><th style="padding:3px 8px;">Column</th>
                <th style="padding:3px 8px;text-align:right;">Printed</th><th style="padding:3px 8px;text-align:right;">Now</th>
            </tr></thead><tbody>${rows}</tbody></table>` : ''));
}

/* ── Print / Export: menu → preview → Print / Download ─────────────────────────────────────────
   PDF   — the server renders it (POST /print/is → PrintService 'IS', Dompdf, like the other printed forms) from the table on
           screen; the preview IS that PDF, so Print and Download give exactly what is shown. Landscape when the View has more
           than 4 columns (Consolidated), as the Excel sheet is.
   Excel — built here with ExcelJS from the same model (is_buildWorkbook); the preview draws that sheet. */
const IS_PRINT_API = IS_BASE + '/print/is';
const is_x = { format: 'pdf', seq: 0, file: null, url: null };   // file = { blob, filename } shown in the preview

function is_toggleMenu(open) {
    const menu = $is('is-export-menu'), btn = $is('is-print-alt') || $is('is-export');
    if (!menu || !btn) return;
    if (!open) { menu.style.display = 'none'; btn.setAttribute('aria-expanded', 'false'); return; }
    menu.style.display = '';
    const r = btn.getBoundingClientRect(), w = menu.offsetWidth || 230, h = menu.offsetHeight || 90;
    menu.style.left = Math.max(8, Math.min(r.right - w, window.innerWidth - w - 8)) + 'px';
    menu.style.top  = (r.bottom + 6 + h > window.innerHeight ? Math.max(8, r.top - h - 6) : r.bottom + 6) + 'px';
    btn.setAttribute('aria-expanded', 'true');
}

/* The file name stem both formats share: Income-Statement_<year>_<view> (the server builds the same one for the PDF). */
function is_fileStem() { return `Income-Statement_${$is('is-filter-fy').value}_${$is('is-filter-view').value}`; }

/* There is a loaded table to export (not loading, not the "nothing posted" message). */
function is_hasData() {
    return !!document.querySelector('#is-tbody tr') && !document.querySelector('#is-tbody .nha-empty') && !document.querySelector('#is-tbody .nha-loader');
}

/* The signatory blocks printed under the certification (COA Statement of Financial Performance):
   Certified Correct (Accounting) · Recommending Approval (Financial Services) · Approved by (General Manager).
   Titles only — the name line is left blank to be signed. */
const IS_SIGNATORIES = [
    { role: 'Certified Correct:',     name: '', title: 'Officer-In-Charge, Accounting Department' },
    { role: 'Recommending Approval:', name: '', title: 'Officer-In-Charge, Financial Services Group' },
    { role: 'Approved by:',           name: '', title: 'General Manager' },
];

/* What the server prints: the table on screen. */
function is_printPayload() {
    const m = is_sheetModel();
    const payload = {
        fiscal_yr: $is('is-filter-fy').value,
        view: $is('is-filter-view').value,
        lines: m.titleLines,
        columns: m.head,
        rows: m.rows.map(r => ({ kind: is_rowKind(r), title: r.title, values: r.values })),
        signatories: IS_SIGNATORIES,
    };
    // Condensed has a narrow, centered "Notes" text column after the Particulars; tell the PDF so.
    if (m.notesIdx !== -1) {
        payload.aligns = m.head.map((_, i) => i === 0 ? 'left' : (i === m.notesIdx ? 'center' : 'right'));
        const amtCols = m.nCols - 2;                                  // columns other than Particulars and Notes
        payload.widths = m.head.map((_, i) => i === 0 ? 40 : (i === m.notesIdx ? 8 : (52 / amtCols)));
    }
    return payload;
}

function is_xState(msg, err) {
    $is('is-x-msg').hidden = !msg;
    if (msg) $is('is-x-msg').textContent = msg;
    $is('is-x-err').hidden = !err;
    if (err) $is('is-x-err').textContent = err;
}
function is_xReady(on) {
    $is('is-x-print').disabled = $is('is-x-download').disabled = !on;
}
function is_releaseFile() {
    if (is_x.url) URL.revokeObjectURL(is_x.url);
    is_x.url = null; is_x.file = null;
}

async function is_openExport(format) {
    if (!is_hasData()) { is_showError('Nothing to export — no postings for this fiscal year.'); return; }
    if (format === 'xlsx' && !window.ExcelJS) { is_showError('Excel library failed to load. Check your internet connection and reload.'); return; }
    is_hideError();

    const my = ++is_x.seq;
    is_releaseFile();
    is_x.format = format === 'xlsx' ? 'xlsx' : 'pdf';
    const pdf = is_x.format === 'pdf';
    const view = $is('is-filter-view').selectedOptions?.[0]?.textContent || '';
    $is('is-x-title').textContent = 'Income Statement — ' + (pdf ? 'PDF' : 'Excel');
    $is('is-x-info').textContent = [view, $is('is-report-date').textContent].filter(Boolean).join(' · ');
    $is('is-x-print').hidden = !pdf;                       // an Excel file is downloaded, not printed
    $is('is-x-download').textContent = pdf ? 'Download PDF' : 'Download Excel';
    is_xReady(false);
    $is('is-x-frame').hidden = true; $is('is-x-frame').removeAttribute('src');
    $is('is-x-sheet').hidden = true;
    is_xState('Loading preview…', '');
    $is('is-overlay').classList.add('open');

    try {
        if (pdf) await is_loadPdf(my); else await is_loadExcel(my);
    } catch (e) {
        if (my !== is_x.seq) return;                       // closed or reopened while loading
        is_xState('The preview could not be loaded.', e.message);
    }
}

function is_closeExport() {
    is_x.seq++;
    $is('is-overlay').classList.remove('open');
    $is('is-x-frame').hidden = true; $is('is-x-frame').removeAttribute('src');
    $is('is-x-sheet').innerHTML = '';
    is_releaseFile();
}

async function is_loadPdf(my) {
    const res = await is_authFetch(IS_PRINT_API, {
        method: 'POST', headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify(Object.assign(is_printPayload(), { format: 'pdf' })),
    });
    let json = null; try { json = await res.json(); } catch (e) { /* not JSON */ }
    if (!res.ok || !json || json.success === false) throw new Error((json && json.message) || ('HTTP ' + res.status));
    if (my !== is_x.seq) return;

    const bin = atob(json.data), bytes = new Uint8Array(bin.length);
    for (let i = 0; i < bin.length; i++) bytes[i] = bin.charCodeAt(i);
    is_x.file = { blob: new Blob([bytes], { type: json.mime || 'application/pdf' }), filename: json.filename || (is_fileStem() + '.pdf') };
    is_x.url  = URL.createObjectURL(is_x.file.blob);

    $is('is-x-frame').src = is_x.url + '#toolbar=0&navpanes=0';   // the viewer's own toolbar is hidden: Print / Download are above
    $is('is-x-frame').hidden = false;
    is_xState('', '');
    is_xReady(true);
}

async function is_loadExcel(my) {
    const buf = await is_buildWorkbook().xlsx.writeBuffer();
    if (my !== is_x.seq) return;
    is_x.file = { blob: new Blob([buf], { type: 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' }), filename: is_fileStem() + '.xlsx' };
    $is('is-x-sheet').innerHTML = is_excelPreviewHtml();
    $is('is-x-sheet').hidden = false;
    is_xState('', '');
    is_xReady(true);
}

/* Print the PDF shown in the preview; if the browser won't print from the frame, open it in a tab (its viewer prints). */
function is_printPdf() {
    const frame = $is('is-x-frame');
    try {
        frame.contentWindow.focus();
        frame.contentWindow.print();
    } catch (e) {
        if (is_x.url) window.open(is_x.url, '_blank');
    }
    is_recordPrint('print');   // audit trail: this is an explicit print
}

function is_downloadFile() {
    if (!is_x.file) return;
    const a = document.createElement('a');
    const url = URL.createObjectURL(is_x.file.blob);
    a.href = url;
    a.download = is_x.file.filename;
    document.body.appendChild(a);
    a.click();
    a.remove();
    setTimeout(() => URL.revokeObjectURL(url), 1000);
    is_recordPrint('download');   // audit trail: this is an explicit download (PDF or Excel)
}

/* The Excel preview: the sheet is_buildWorkbook() writes (same model, same row order and styling rules), drawn as a spreadsheet —
   keep the two in step. Amounts: zero "-", negative in brackets (the workbook's number format). */
function is_excelPreviewHtml() {
    const m = is_sheetModel(), n = m.nCols, notesIdx = m.notesIdx;
    const num = v => {
        if (v === null || v === undefined) return '';
        if (typeof v === 'string') return v;               // the Notes column (text), not an amount
        if (Math.abs(v) < 0.005) return '-';
        const s = Math.abs(v).toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
        return v < 0 ? `(${s})` : s;
    };
    const out = [];
    let rn = 0;
    const row = (cells, trStyle = '') => { rn++; out.push(`<tr style="${trStyle}"><td class="rn">${rn}</td>${cells}</tr>`); };
    const merged = (text, style = '') => row(`<td colspan="${n}" style="${style}">${is_esc(text)}</td>`);
    const blank = () => row('<td></td>'.repeat(n));

    m.titleLines.forEach(l => merged(l.text, 'text-align:center;' + (l.bold ? 'font-weight:700;' : '')));
    blank();
    const hd = 'background:#D9E1F2;font-weight:700;border:1px solid #000;';
    row(m.head.map((h, i) => `<td style="${hd}text-align:${(i === 0 || i === notesIdx) ? 'center' : 'right'};">${is_esc(h)}</td>`).join(''));

    m.rows.forEach(r => {
        if (r.major) { merged(r.title, 'background:#EDEDED;font-weight:700;'); return; }
        const kind = is_rowKind(r);
        const total = kind === 'subtotal' || kind === 'grand';
        const rule = total ? 'font-weight:700;border-top:1px solid #000;' + (kind === 'grand' ? 'border-bottom:3px double #000;' : '') : '';
        // as the workbook: group title bold, subgroup indented one level, account lines two
        const titleStyle = (kind === 'group' ? 'font-weight:700;' : '') + (kind === 'subgroup' ? 'padding-left:16px;' : '') + (kind === 'account' ? 'padding-left:30px;' : '') + rule;
        // The Notes column is centered text; amount columns are right-aligned (class "n").
        row(`<td style="${titleStyle}">${is_esc(r.title)}</td>`
            + r.values.map((v, vi) => (vi + 1 === notesIdx)
                ? `<td style="text-align:center;${rule}">${num(v)}</td>`
                : `<td class="n" style="${rule}">${num(v)}</td>`).join(''));
    });

    blank();
    merged(IS_CERT, 'height:48px;vertical-align:top;white-space:normal;');
    blank();
    // Signatory blocks: two per row (column A + a right column), a trailing odd block in column A.
    const sLeft = 1, sRight = Math.max(3, n - 1);
    const sigCells = map => { let c = ''; for (let i = 1; i <= n; i++) { const mm = map[i]; c += `<td style="${mm ? (mm.style || '') : ''}">${mm ? mm.text : ''}</td>`; } return c; };
    for (let i = 0; i < IS_SIGNATORIES.length; i += 2) {
        const pair = [IS_SIGNATORIES[i], IS_SIGNATORIES[i + 1]].filter(Boolean);
        const cols = pair.length === 2 ? [sLeft, sRight] : [sLeft];
        const roleMap = {}, nameMap = {}, titleMap = {};
        pair.forEach((s, k) => {
            roleMap[cols[k]]  = { text: is_esc(s.role), style: 'font-weight:700;' };
            nameMap[cols[k]]  = { text: s.name ? is_esc(s.name) : '&nbsp;', style: 'border-top:1px solid #000;font-weight:700;' };
            titleMap[cols[k]] = { text: is_esc(s.title) };
        });
        row(sigCells(roleMap));
        blank(); blank();
        row(sigCells(nameMap));
        row(sigCells(titleMap));
        blank();
    }

    const cols = ['<col style="width:34px">', ...m.head.map((_, i) => `<col style="width:${i === 0 ? 380 : (i === notesIdx ? 56 : 140)}px">`)].join('');
    const letters = m.head.map((_, i) => `<th>${String.fromCharCode(65 + i)}</th>`).join('');
    return `<table class="nha-xp-xl"><colgroup>${cols}</colgroup><thead><tr><th></th>${letters}</tr></thead><tbody>${out.join('')}</tbody></table>`;
}

/* ── Excel workbook ────────────────────────────────────────── */
function is_buildWorkbook() {
    const { head: headCells, nCols, notesIdx, titleLines, rows } = is_sheetModel();
    const notesCol = notesIdx === -1 ? -1 : notesIdx + 1;   // 1-based ExcelJS column of the Notes text column

    // Detailed / Condensed print portrait (one tall column of figures); only Consolidated spreads wide.
    const isvView = $is('is-filter-view').value;
    const orientation = (isvView === 'detailed' || isvView === 'condensed') ? 'portrait' : (nCols > 4 ? 'landscape' : 'portrait');
    const wb = new ExcelJS.Workbook();
    const ws = wb.addWorksheet('Income Statement', {
        pageSetup: { paperSize: 9, orientation, fitToPage: true, fitToWidth: 1, fitToHeight: 0 },
    });
    ws.columns = headCells.map((_, i) => ({ width: i === 0 ? 58 : (i === notesIdx ? 8 : 20) }));
    const NUM = '#,##0.00;(#,##0.00);"-"';
    const thin = { style: 'thin' };
    const fill = argb => ({ type: 'pattern', pattern: 'solid', fgColor: { argb } });

    const title = (text, bold = true) => {
        if (!text) return;
        const r = ws.addRow([text]);
        ws.mergeCells(r.number, 1, r.number, nCols);
        r.getCell(1).alignment = { horizontal: 'center' };
        r.getCell(1).font = { bold, size: 11 };
    };
    titleLines.forEach(l => title(l.text, l.bold));
    ws.addRow([]);

    const head = ws.addRow(headCells);
    head.eachCell((c, i) => {
        c.font = { bold: true };
        c.fill = fill('FFD9E1F2');
        c.border = { top: thin, bottom: thin, left: thin, right: thin };
        c.alignment = { horizontal: (i === 1 || i === notesCol) ? 'center' : 'right', wrapText: true };
    });

    rows.forEach(({ cls, major, title: rowTitle, values }) => {
        if (major) { // major section header (colspan)
            const m = ws.addRow([rowTitle]);
            ws.mergeCells(m.number, 1, m.number, nCols);
            m.getCell(1).font = { bold: true };
            m.getCell(1).fill = fill('FFEDEDED');
            return;
        }
        const r = ws.addRow([rowTitle, ...values]);
        // Amount columns get the number format; the Notes column stays text, centered.
        for (let i = 2; i <= nCols; i++) {
            if (i === notesCol) { r.getCell(i).alignment = { horizontal: 'center' }; continue; }
            r.getCell(i).numFmt = NUM;
        }

        const isGrand = /grand-row/.test(cls), isSub = /subtotal-row/.test(cls);
        // Condensed hierarchy: group lines (headers + one-line groups) indent 1, subgroup detail lines indent 2.
        if (/group-row/.test(cls) && !/subgroup/.test(cls)) { r.getCell(1).font = { bold: true }; if (notesIdx !== -1) r.getCell(1).alignment = { indent: 1 }; }
        if (/subgroup-row/.test(cls)) r.getCell(1).alignment = { indent: 1 };
        if (/^fims-report-table-row/.test(cls)) r.getCell(1).alignment = { indent: 2 };
        if (isSub || isGrand) {
            r.eachCell(c => { c.font = { bold: true }; c.border = { top: thin, bottom: isGrand ? { style: 'double' } : undefined }; });
        }
    });

    ws.addRow([]);
    const cert = ws.addRow([IS_CERT]);
    ws.mergeCells(cert.number, 1, cert.number, nCols);
    cert.getCell(1).alignment = { wrapText: true, vertical: 'top' };
    cert.height = 48;
    ws.addRow([]);
    // Signatory blocks (Certified Correct / Recommending Approval / Approved by): two per row, in column A
    // and a right column; a trailing odd block in column A. Each block = role label, a blank signing gap,
    // a name line, the title.
    const leftCol = 1, rightCol = Math.max(3, nCols - 1);
    const at = (r, c, v) => { const cell = ws.getRow(r).getCell(c); cell.value = v; return cell; };
    for (let i = 0; i < IS_SIGNATORIES.length; i += 2) {
        const pair = [IS_SIGNATORIES[i], IS_SIGNATORIES[i + 1]].filter(Boolean);
        const cols = pair.length === 2 ? [leftCol, rightCol] : [leftCol];
        const roleRow = ws.addRow([]).number;
        pair.forEach((s, k) => { at(roleRow, cols[k], s.role).font = { bold: true }; });
        ws.addRow([]); ws.addRow([]);                              // signing space
        const nameRow = ws.addRow([]).number;
        pair.forEach((s, k) => { const c = at(nameRow, cols[k], s.name || ''); c.font = { bold: true }; c.border = { top: thin }; });
        const titleRow = ws.addRow([]).number;
        pair.forEach((s, k) => { at(titleRow, cols[k], s.title); });
        ws.addRow([]);
    }

    ws.views = [{ state: 'frozen', ySplit: head.number }];

    return wb;
}

/* ── Formatters ────────────────────────────────────────────── */
/* Negative amounts print in parentheses, the usual financial-statement convention. */
function is_peso(v) {
    const n = Number(v || 0);
    const s = '₱ ' + Math.abs(n).toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    return n < -0.005 ? `<span class="fims-report-table-neg">(${s})</span>` : s;
}
function is_esc(text) {
    if (text === null || text === undefined) return '';
    const d = document.createElement('div');
    d.textContent = text;
    return d.innerHTML.replace(/"/g, '&quot;');
}
function is_showError(msg) { $is('is-error').style.display = 'flex'; $is('is-error-msg').textContent = msg; }
function is_hideError()    { $is('is-error').style.display = 'none'; }
</script>
