<?php
namespace PHPMaker2024\FIMS;
@session_start();

// Statement of Cash Flows — one fiscal year's cash inflows/outflows grouped into Operating,
// Investing and Financing Activities, built from every JEV approved and POSTED to
// fims.general_ledger, via GET /cash_flow (CashFlowService.php). Laid out like the printed NHA
// form: Particulars / Note / Current Year / Previous Year, ending with the Cash and Cash
// Equivalents roll-forward (Beginning + Net Increase/(Decrease) = Ending). Read-only.

// Sub-route: /CashFlowPage/setup renders the editable Detailed-line layout manager instead of the report.
if (preg_match('~/CashFlowPage/setup~i', (string) ($_SERVER['REQUEST_URI'] ?? ''))) {
    include __DIR__ . '/cash-flow-line-setup-page.php';
    return;
}

$_cf_api = rtrim((string) Config('API.FIMS_URL'), '/');
$_cf_api = preg_match('~/api$~', $_cf_api) ? $_cf_api : $_cf_api . '/api';
?>

<link rel="stylesheet" href="/_shared/css/nha-fims.css?v=<?= @filemtime($_SERVER['DOCUMENT_ROOT'] . '/_shared/css/nha-fims.css') ?>" />


<style>
    /* Everything here comes from _shared/css/nha-fims.css: the financial statement kit (nha-fs-*, nha-pop*, nha-xp-*)
       and the report table (fims-report-table*). No page-only rules are needed. */
</style>

<div id="cf-root" class="nha-root nha-fs">

    <!-- ── HEADER ─────────────────────────────────────────── -->
    <!-- same banner as User Access: app-page-header (styled by the global _shared/css/nha-fims.css) -->
    <div class="app-page-header no-print">
        <div class="app-page-header-icon">
            <svg width="22" height="22" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                <path stroke-linecap="round" stroke-linejoin="round" d="M4 19V5m4 14v-8m4 8V9m4 10V7m4 12V3"/>
            </svg>
        </div>
        <div>
            <h1 class="app-page-title">Statement of Cashflow</h1>
            <p class="app-page-subtitle">Statement of Cash Flows for the selected fiscal year, by Operating, Investing and Financing Activities.
                Indirect Method (reconciliation from Net Income) is shown by default; choose Direct Method for the actual cash flows line by line. A few printed lines (Bayanihan Act BTr refund, Expropriated Account closure, and most project-specific
                disbursement lines) have no dedicated account in the chart of accounts yet and print at 0 rather than being dropped.</p>
        </div>
        <div class="app-page-header-actions">
            <a href="CashFlowPrintHistoryPage" class="nha-btn-hdr" title="See every time this report was printed or downloaded, and check whether figures changed since">
                <svg width="13" height="13" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                Print History
            </a>
            <a href="/CashFlowPage/setup" class="nha-btn-hdr" title="Add, edit or delete the statement's lines">
                <svg width="13" height="13" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M4 6h16M4 12h16M4 18h10"/></svg>
                Manage lines
            </a>
            <button id="cf-refresh" type="button" class="nha-btn-hdr" title="Refresh">
                <svg width="13" height="13" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/></svg>
                Refresh
            </button>
        </div>
    </div>

    <!-- Format menu of the Print / Export button (fixed, so the banner's rounded corners can't clip it) -->
    <div id="cf-export-menu" role="menu" class="nha-pop no-print" style="display:none;">
        <button type="button" role="menuitem" class="nha-pop-item" data-format="pdf"><strong>PDF</strong><small>Preview, then print or download</small></button>
        <button type="button" role="menuitem" class="nha-pop-item" data-format="xlsx"><strong>Excel</strong><small>Preview, then download (.xlsx)</small></button>
    </div>

    <!-- ── PRINT / EXPORT PREVIEW ─────────────────────────── -->
    <div id="cf-overlay" class="nha-overlay no-print">
        <div class="nha-modal nha-modal-xl" role="dialog" aria-modal="true" aria-labelledby="cf-x-title">
            <div class="nha-modal-hdr">
                <h3 class="nha-modal-title" id="cf-x-title">Statement of Cash Flows</h3>
                <button type="button" class="nha-modal-close" id="cf-x-close" aria-label="Close">&times;</button>
            </div>
            <div class="nha-modal-body">
                <div class="nha-xp-bar">
                    <span class="nha-xp-info" id="cf-x-info"></span>
                    <span class="nha-xp-actions">
                        <button type="button" class="nha-btn nha-btn-outline" id="cf-x-print" disabled>Print</button>
                        <button type="button" class="nha-btn nha-btn-primary" id="cf-x-download" disabled>Download</button>
                    </span>
                </div>
                <div class="nha-xp-stage">
                    <div class="nha-xp-msg" id="cf-x-msg">Loading preview&hellip;</div>
                    <iframe class="nha-xp-frame" id="cf-x-frame" title="Statement of Cash Flows PDF preview" hidden></iframe>
                    <div class="nha-xp-sheet" id="cf-x-sheet" hidden></div>
                </div>
                <div class="nha-xp-err" id="cf-x-err" role="alert" hidden></div>
            </div>
        </div>
    </div>

    <div id="cf-sample" class="nha-fs-alert nha-fs-alert-warn no-print" style="display:none;">
        <strong>Sample data.</strong> These figures are made up to show the layout. They are not from the General Ledger.
    </div>

    <!-- Error banner -->
    <div id="cf-error" class="nha-error" style="display:none;">
        <svg fill="none" viewBox="0 0 24 24" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/></svg>
        <span id="cf-error-msg">Failed to load data.</span>
    </div>

    <!-- Verify banner (shown only when opened from the Print History page with ?verifyLog=ID): compares the live
         figures against the snapshot saved when this copy was printed, and reports whether anything changed since. -->
    <div id="cf-verify" class="no-print" style="display:none;"></div>

    <!-- ── FILTERS ────────────────────────────────────────── -->
    <div class="nha-filters no-print" style="display:flex; align-items:flex-end; gap:12px;">
        <div class="nha-filter-row" style="flex:1;">
            <div class="nha-filter-group">
                <label class="nha-filter-label" for="cf-filter-fy">Fiscal Year</label>
                <select id="cf-filter-fy" class="nha-filter-select"></select>
            </div>
            <div class="nha-filter-group">
                <label class="nha-filter-label" for="cf-filter-book">Book</label>
                <select id="cf-filter-book" class="nha-filter-select">
                    <option value="">All Books</option>
                </select>
            </div>
            <div class="nha-filter-group">
                <label class="nha-filter-label">Period Covered</label>
                <div style="display:flex; gap:8px; align-items:center;">
                    <input type="date" id="cf-filter-period-from" class="nha-filter-select" style="flex:1;">
                    <span style="color:#999;">−</span>
                    <input type="date" id="cf-filter-period-to" class="nha-filter-select" style="flex:1;">
                </div>
            </div>
            <div class="nha-filter-group">
                <label class="nha-filter-label" for="cf-filter-view">View</label>
                <select id="cf-filter-view" class="nha-filter-select">
                    <option value="consolidated" selected>Consolidated</option>
                    <option value="detailed">Detailed</option>
                    <option value="condensed">Condensed</option>
                </select>
            </div>
            <div class="nha-filter-group">
                <label class="nha-filter-label" for="cf-filter-method">Method</label>
                <select id="cf-filter-method" class="nha-filter-select">
                    <option value="indirect" selected>Indirect Method</option>
                    <option value="direct">Direct Method</option>
                </select>
            </div>
        </div>
        <button id="cf-print-alt" type="button" class="nha-btn-hdr" title="Print or export the Statement of Cash Flows" style="white-space:nowrap;">
            <svg width="13" height="13" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M6 9V2h12v7M6 18H4a2 2 0 01-2-2v-5a2 2 0 012-2h16a2 2 0 012 2v5a2 2 0 01-2 2h-2M6 14h12v8H6v-8z"/></svg>
            Print
        </button>
        <button id="cf-clear" type="button" class="nha-btn-hdr nha-btn-outline" title="Reset the filters to their defaults" style="white-space:nowrap;">
            Clear
        </button>
    </div>

    <!-- ── REPORT TITLE (shown only on print) ────────────── -->
    <div class="nha-fs-lh nha-fs-print-only" style="display:none;">
        <table><tr>
            <td class="nha-fs-lh-l">
                <img src="/_shared/images/letterhead/nha-logo.png" alt="NHA" class="nha-fs-lh-logo">
            </td>
            <td class="nha-fs-title nha-fs-lh-c">
                <div>NATIONAL HOUSING AUTHORITY</div>
                <div>STATEMENTS OF CASH FLOW</div>
                <div id="cf-title-book">MAIN OFFICE</div>
                <div class="nha-fs-title-sub"><span id="cf-report-date">—</span></div>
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
                <thead id="cf-thead">
                    <tr>
                        <th>Particulars</th>
                        <th>Note</th>
                        <th class="text-end" id="cf-th-cur">Current Year</th>
                        <th class="text-end" id="cf-th-prev">Previous Year</th>
                    </tr>
                </thead>
                <tbody id="cf-tbody">
                    <tr><td colspan="4"><div class="nha-loader"><div class="nha-spinner-sm"></div> Loading…</div></td></tr>
                </tbody>
            </table>
        </div>
    </div>

    <!-- ── CERTIFICATION (shown only on print) ───────────── -->
    <div class="nha-fs-cert nha-fs-print-only" style="display:none;">
        <p>I HEREBY CERTIFY that the foregoing Statement of Cash Flows is a true and
            complete statement of the cash receipts and disbursements as shown in the books of accounts, prepared
            and presented in conformity with International Public Sector Accounting Standards (IPSAS).</p>
        <div class="nha-fs-cert-sig">
            <div class="nha-fs-cert-line">Signature Over Printed Name</div>
            <div>Head of Accounting Department</div>
        </div>
    </div>

</div><!-- /#cf-root -->

<script src="https://cdnjs.cloudflare.com/ajax/libs/exceljs/4.4.0/exceljs.min.js"></script>
<script>
/* ══════════════════════════════════════════════════════════════
   STATEMENT OF CASH FLOWS   prefix: cf_
═══════════════════════════════════════════════════════════════ */

const CF_BASE     = <?= json_encode($_cf_api) ?>;
const CF_API      = CF_BASE + '/cash_flow';
const CF_CONS_API   = CF_BASE + '/cash_flow/consolidated';
const CF_DETAIL_API = CF_BASE + '/cash_flow/detailed';
const CF_FY_API   = CF_BASE + '/fiscal_year/all';
const CF_BOOK_API = CF_BASE + '/books/all';
let cf_books = [];
let cf_useSample = false;
let cf_method = 'indirect';       // 'indirect' (default) or 'direct' — matches #cf-filter-method
let cf_view   = 'consolidated';   // 'consolidated' (one column per office + TOTAL) or 'detailed' (one book, printed Cash Inflows/Outflows breakdown, Current/Previous Year)

/* Signatory blocks printed under the Consolidated statement's certification, matching the printed
   NHA form (Certified Correct · Recommending Approval · Approved by). Titles only — the name line is
   left blank to be signed. */
const CF_SIGNATORIES = [
    { role: 'Certified Correct:',      name: '', title: 'Officer-in-Charge, Accounting Department' },
    { role: 'Recommending Approval:',  name: '', title: 'Officer-in-Charge, Financial Services Group' },
    { role: 'Approved by:',            name: '', title: 'General Manager' },
];

const $cf = id => document.getElementById(id);

function cf_authFetch(url, opts = {}) {
    const headers = { ...(opts.headers || {}) };
    const t = window.ew && window.ew.API_JWT_TOKEN;
    if (t) headers['X-Authorization'] = 'Bearer ' + t;
    return fetch(url, { credentials: 'same-origin', ...opts, headers });
}

const CF_LOG_API = CF_BASE + '/cash-flow/print-log';

async function cf_boot() {
    await Promise.all([cf_loadFiscalYears(), cf_loadBooks()]);
    cf_bindEvents();
    cf_applyUrlFilters();     // verify mode (opened from Print History) seeds the filters from the URL
    cf_syncBookFilter();
    await cf_load();
    cf_maybeVerify();         // …then, if ?verifyLog=ID, compare the live figures against the printed snapshot
}
if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', cf_boot);
else cf_boot();

/* Consolidated lays every office out as its own column (so one Book does not apply → Book is dimmed);
   Detailed is the single-entity printed Direct-method form (so Method does not apply → Method is dimmed). */
function cf_syncBookFilter() {
    const consolidated = cf_view === 'consolidated';
    const detailed = cf_view === 'detailed';
    const book = $cf('cf-filter-book'), method = $cf('cf-filter-method');
    book.disabled = consolidated;
    book.closest('.nha-filter-group').style.opacity = consolidated ? 0.5 : 1;
    method.disabled = detailed;
    method.closest('.nha-filter-group').style.opacity = detailed ? 0.5 : 1;
}

/* Reset every filter to its default (current/latest year, All Books, no Period, Consolidated, Indirect), then reload. */
function cf_clearFilters() {
    const fy = $cf('cf-filter-fy');
    const now = new Date().getFullYear();
    const opts = [...fy.options].map(o => o.value);
    fy.value = opts.includes(String(now)) ? String(now) : (opts[0] || '');
    $cf('cf-filter-book').value = '';
    $cf('cf-filter-period-from').value = '';
    $cf('cf-filter-period-to').value = '';
    $cf('cf-filter-view').value = 'consolidated';
    $cf('cf-filter-method').value = 'indirect';
    cf_view = 'consolidated';
    cf_method = 'indirect';
    cf_syncBookFilter();
    cf_load();
}

function cf_bindEvents() {
    $cf('cf-refresh')?.addEventListener('click', cf_load);
    $cf('cf-filter-view').addEventListener('change', e => {
        cf_view = e.target.value;
        cf_syncBookFilter();
        cf_load();
    });
    $cf('cf-filter-method').addEventListener('change', e => {
        cf_method = e.target.value;
        cf_load();
    });
    $cf('cf-filter-fy').addEventListener('change', cf_load);
    $cf('cf-filter-book').addEventListener('change', cf_load);

    // Period Covered: reload a short moment after the dates change (so typing both ends is one load).
    let cf_periodTimer;
    const cf_periodChanged = () => { clearTimeout(cf_periodTimer); cf_periodTimer = setTimeout(cf_load, 350); };
    $cf('cf-filter-period-from')?.addEventListener('change', cf_periodChanged);
    $cf('cf-filter-period-to')?.addEventListener('change', cf_periodChanged);
    $cf('cf-clear')?.addEventListener('click', cf_clearFilters);

    // Print / Export: the filter-bar "Print" button opens the menu (PDF | Excel).
    $cf('cf-print-alt')?.addEventListener('click', e => { e.stopPropagation(); cf_toggleMenu($cf('cf-export-menu').style.display === 'none'); });
    $cf('cf-export-menu')?.addEventListener('click', e => {
        e.stopPropagation();
        const item = e.target.closest('.nha-pop-item');
        if (!item) return;
        cf_toggleMenu(false);
        cf_openExport(item.dataset.format);
    });
    document.addEventListener('click', () => cf_toggleMenu(false));
    window.addEventListener('scroll', () => cf_toggleMenu(false), true);
    window.addEventListener('resize', () => cf_toggleMenu(false));
    $cf('cf-x-close')?.addEventListener('click', cf_closeExport);
    $cf('cf-overlay')?.addEventListener('click', e => { if (e.target === $cf('cf-overlay')) cf_closeExport(); });
    $cf('cf-x-print')?.addEventListener('click', cf_printPdf);
    $cf('cf-x-download')?.addEventListener('click', cf_downloadFile);
    document.addEventListener('keydown', e => {
        if (e.key === 'Escape' && $cf('cf-overlay').classList.contains('open')) { e.preventDefault(); cf_closeExport(); }
    });
    /* Sample preview has no button: type `cash_flow = true` in the browser console to show
       made-up figures, `cash_flow = false` to go back to live data. */
    Object.defineProperty(window, 'cash_flow', {
        configurable: true,
        get: () => cf_useSample,
        set: v => {
            cf_useSample = !!v;
            $cf('cf-sample').style.display = cf_useSample ? 'block' : 'none';
            cf_load();
        },
    });
}

async function cf_loadFiscalYears() {
    const sel = $cf('cf-filter-fy');
    let years = [];
    try {
        const res  = await cf_authFetch(CF_FY_API);
        if (!res.ok) throw new Error('HTTP ' + res.status);
        const json = await res.json();
        if (!json.success) throw new Error(json.message || 'Failed to load fiscal years.');
        years = (json.data ?? []).map(r => Number(r.fiscal_yr)).filter(Boolean);
    } catch (e) {
        cf_showError('Fiscal years: ' + e.message);
    }
    const now = new Date().getFullYear();
    if (!years.length) years = [now];
    years = [...new Set(years)].sort((a, b) => b - a);
    sel.innerHTML = years.map(y => `<option value="${y}">${y}</option>`).join('');
    sel.value = String(years.includes(now) ? now : years[0]);
}

async function cf_loadBooks() {
    const sel = $cf('cf-filter-book');
    try {
        const res  = await cf_authFetch(CF_BOOK_API);
        if (!res.ok) throw new Error('HTTP ' + res.status);
        const json = await res.json();
        if (!json.success) throw new Error(json.message || 'Failed to load books.');
        cf_books = json.data ?? [];
        sel.innerHTML = '<option value="">All Books</option>' +
            cf_books.map(r => `<option value="${cf_esc(r.book_id)}">${cf_esc(r.name)}</option>`).join('');
    } catch (e) {
        cf_showError('Books: ' + e.message);
    }
}


/* ── Load ──────────────────────────────────────────────────── */
let cf_loadSeq = 0;   // guards against overlapping loads (e.g. a quick View switch) rendering out of order
async function cf_load() {
    const mySeq = ++cf_loadSeq;
    const fresh = () => mySeq === cf_loadSeq;   // still the latest load?
    window.PagePreloader?.show();
    cf_hideError();
    const fy   = $cf('cf-filter-fy').value;
    const book = $cf('cf-filter-book')?.value || '';
    const periodFrom = $cf('cf-filter-period-from')?.value || '';
    const periodTo   = $cf('cf-filter-period-to')?.value || '';
    const addPeriod = params => { if (periodFrom) params.set('period_from', periodFrom); if (periodTo) params.set('period_to', periodTo); };
    try {
        if (cf_view === 'consolidated') {
            let data;
            if (cf_useSample) {
                data = cf_sampleConsolidatedData(Number(fy) || new Date().getFullYear());
            } else {
                const params = new URLSearchParams();
                if (fy) params.set('fiscal_yr', fy);
                if (cf_method) params.set('method', cf_method);
                addPeriod(params);
                const res  = await cf_authFetch(`${CF_CONS_API}?${params}`);
                if (!res.ok) throw new Error('HTTP ' + res.status);
                const json = await res.json();
                if (!json.success) throw new Error(json.message || 'Failed to load the Consolidated Statement of Cash Flows.');
                data = json.data;
            }
            if (!fresh()) return;
            cf_renderTitle(data.fiscal_yr, null);
            cf_renderConsolidated(data);
            return;
        }

        if (cf_view === 'detailed') {
            // Detailed view (the printed Cash Inflows / Cash Outflows breakdown, single entity, year-over-year).
            const params = new URLSearchParams();
            if (fy) params.set('fiscal_yr', fy);
            if (book) params.set('book_id', book);
            addPeriod(params);
            const res  = await cf_authFetch(`${CF_DETAIL_API}?${params}`);
            if (!res.ok) throw new Error('HTTP ' + res.status);
            const json = await res.json();
            if (!json.success) throw new Error(json.message || 'Failed to load the Detailed Statement of Cash Flows.');
            if (!fresh()) return;
            cf_renderTitle(json.data.fiscal_yr, book);
            cf_renderDetailed(json.data);
            return;
        }

        // Condensed view (the standard flat statement: Particulars · Note · Current / Previous Year),
        // honouring Method (Direct = the named cash-flow lines; Indirect = the Net-Income reconciliation).
        const params = new URLSearchParams();
        if (fy) params.set('fiscal_yr', fy);
        if (book) params.set('book_id', book);
        if (cf_method) params.set('method', cf_method);
        addPeriod(params);
        const res  = await cf_authFetch(`${CF_API}?${params}`);
        if (!res.ok) throw new Error('HTTP ' + res.status);
        const json = await res.json();
        if (!json.success) throw new Error(json.message || 'Failed to load the Statement of Cash Flows.');
        if (!fresh()) return;
        cf_renderTitle(json.data.fiscal_yr, book);
        cf_render(json.data);
    } catch (e) {
        if (!fresh()) return;
        if (cf_view === 'consolidated') cf_renderConsolidated(null, Number(fy) || new Date().getFullYear());
        else if (cf_view === 'detailed') cf_renderDetailed(null, Number(fy) || new Date().getFullYear());
        else cf_render(null, Number(fy) || new Date().getFullYear());
        cf_showError('Could not load data: ' + e.message);
    } finally {
        if (fresh()) window.PagePreloader?.hide();
    }
}

function cf_renderTitle(fiscalYr, bookId) {
    const periodFrom = $cf('cf-filter-period-from')?.value || '';
    const periodTo   = $cf('cf-filter-period-to')?.value || '';
    if (cf_view === 'consolidated') {
        $cf('cf-title-book').textContent = 'CONSOLIDATED';
    } else {
        const book = cf_books.find(b => String(b.book_id) === String(bookId));
        $cf('cf-title-book').textContent = book ? book.name.toUpperCase() : 'MAIN OFFICE';
    }
    if (periodFrom || periodTo) {
        const fmt = s => s ? new Date(s + 'T00:00:00').toLocaleDateString('en-US', { year: 'numeric', month: 'long', day: 'numeric' }) : '…';
        $cf('cf-report-date').textContent = 'For the Period ' + fmt(periodFrom) + ' to ' + fmt(periodTo);
    } else if (cf_view === 'consolidated') {
        $cf('cf-report-date').textContent = 'For the Year Ended December 31, ' + fiscalYr;
    } else {
        $cf('cf-report-date').textContent = 'For the Year Ended December 31, ' + fiscalYr + ' and ' + (fiscalYr - 1);
    }
}

/* Restore the single-book header (Particulars · Note · Current Year · Previous Year); the Consolidated
   view replaces the whole <thead> with one column per office, so it must be put back on return. */
function cf_renderSingleThead() {
    $cf('cf-thead').innerHTML = `<tr>
        <th>Particulars</th>
        <th>Note</th>
        <th class="text-end" id="cf-th-cur">Current Year</th>
        <th class="text-end" id="cf-th-prev">Previous Year</th>
    </tr>`;
}

/* ── Table ─────────────────────────────────────────────────── */
function cf_render(d, fallbackFy) {
    cf_renderSingleThead();
    const tbody = $cf('cf-tbody');
    const fy    = d ? d.fiscal_yr : fallbackFy;
    $cf('cf-th-cur').textContent  = String(fy);
    $cf('cf-th-prev').textContent = String(fy - 1);

    if (!d) {
        tbody.innerHTML = '<tr><td colspan="4"><div class="nha-empty nha-empty-sm"><span class="nha-empty-title">Nothing posted yet for this fiscal year.</span></div></td></tr>';
        return;
    }

    const html = [];
    const line = l => `<tr class="fims-report-table-row${l.indent ? ' fims-report-table-indent-row' : ''}"><td>${cf_esc(l.label)}</td><td></td>${cf_amt(l.cur)}${cf_amt(l.prev)}</tr>`;
    const subtotal = (label, cur, prev) => `<tr class="fims-report-table-subtotal-row"><td colspan="2">${cf_esc(label)}</td>${cf_amt(cur)}${cf_amt(prev)}</tr>`;
    const grand = (label, cur, prev) => `<tr class="fims-report-table-grand-row fims-report-table-normalcase"><td colspan="2">${cf_esc(label)}</td>${cf_amt(cur)}${cf_amt(prev)}</tr>`;

    // INDIRECT METHOD: Render reconciliation from Net Income
    if (cf_method === 'indirect' && d.operating_reconciliation) {
        const rec = d.operating_reconciliation;
        html.push(`<tr class="fims-report-table-major-row"><td colspan="4">RECONCILIATION: Net Income to Operating Cash Flow</td></tr>`);
        html.push(line({label: rec.net_income.label, cur: rec.net_income.cur, prev: rec.net_income.prev, indent: false}));
        html.push(`<tr class="fims-report-table-row"><td colspan="4">Adjustments for non-cash items:</td></tr>`);
        (rec.adjustments || []).forEach(a => html.push(line({label: a.label, cur: a.cur, prev: a.prev, indent: true})));
        html.push(subtotal('Net Cash from Operating Activities', rec.operating_cf_cur, rec.operating_cf_prev));
        html.push(`<tr class="fims-report-table-major-row"><td colspan="4">CASH FLOWS FROM INVESTING ACTIVITIES</td></tr>`);
        html.push(line({label: 'Net Cash from Investing Activities', cur: d.investing_cf_cur, prev: d.investing_cf_prev, indent: false}));
        html.push(`<tr class="fims-report-table-major-row"><td colspan="4">CASH FLOWS FROM FINANCING ACTIVITIES</td></tr>`);
        html.push(line({label: 'Net Cash from Financing Activities', cur: d.financing_cf_cur, prev: d.financing_cf_prev, indent: false}));
    } else {
        // DIRECT METHOD: Render by section with line items
        const sectionSubtotalLabel = {
            operating: 'Net cash provided by (used in) operating activities',
            investing: 'Net Cash Provided by (Used in) Investing Activities',
            financing: 'Net Cash Provided by (Used in) Financing Activities',
        };

        d.sections.forEach(s => {
            html.push(`<tr class="fims-report-table-major-row"><td colspan="4">${cf_esc(s.label)}</td></tr>`);
            let disbHeaderShown = false;
            s.lines.forEach(l => {
                if (l.indent && !disbHeaderShown) {
                    html.push('<tr class="fims-report-table-row"><td colspan="4">Disbursements made for:</td></tr>');
                    disbHeaderShown = true;
                }
                html.push(line(l));
            });
            html.push(subtotal(sectionSubtotalLabel[s.key] || ('Net cash — ' + s.label), s.subtotal_cur, s.subtotal_prev));
        });
    }

    const t = d.totals;
    html.push(grand('Net Increase/(Decrease) in Cash and Cash Equivalents', t.net_increase_cur, t.net_increase_prev));
    html.push(`<tr class="fims-report-table-row"><td colspan="2">Add: Cash and Cash Equivalents - Beginning</td>${cf_amt(t.beginning_cur)}${cf_amt(t.beginning_prev)}</tr>`);
    html.push(grand('Cash and Cash Equivalents, Ending', t.ending_cur, t.ending_prev));

    tbody.innerHTML = html.join('');
}

/* ── Consolidated table (one column per office book + TOTAL) ─────────────────────────────
   One year only; each office column equals that book's single-book view and TOTAL is their sum.
   Direct method prints the named cash-flow lines (the image); Indirect prints the reconciliation. */
function cf_renderConsolidated(d, fallbackFy) {
    const tbody = $cf('cf-tbody');
    const books = d ? d.books : [];
    const colCount = 1 + books.length + 1; // Particulars, one per office, TOTAL

    $cf('cf-thead').innerHTML = `<tr>
        <th>Particulars</th>
        ${books.map(b => `<th class="text-end">${cf_esc(b.name)}</th>`).join('')}
        <th class="text-end">TOTAL</th>
    </tr>`;

    if (!d || (!d.sections && !d.operating_reconciliation)) {
        tbody.innerHTML = `<tr><td colspan="${colCount}"><div class="nha-empty nha-empty-sm"><span class="nha-empty-title">Nothing posted yet for this fiscal year.</span></div></td></tr>`;
        return;
    }

    const html = [];
    const amounts = byBook => books.map(b => `<td class="text-end nha-mono fims-report-table-num">${cf_peso(byBook[b.book_id] ?? 0)}</td>`).join('');
    const major = label => `<tr class="fims-report-table-major-row"><td colspan="${colCount}">${cf_esc(label)}</td></tr>`;
    const full  = label => `<tr class="fims-report-table-row"><td colspan="${colCount}">${cf_esc(label)}</td></tr>`;
    const line  = (cls, label, byBook, total) => `<tr class="${cls}"><td>${cf_esc(label)}</td>${amounts(byBook)}<td class="text-end nha-mono fims-report-table-num">${cf_peso(total)}</td></tr>`;

    if (d.operating_reconciliation && !d.sections) {
        // INDIRECT METHOD: reconciliation from Net Income, per office
        const rec = d.operating_reconciliation;
        html.push(major('RECONCILIATION: Net Income to Operating Cash Flow'));
        html.push(line('fims-report-table-row', rec.net_income.label, rec.net_income.by_book, rec.net_income.total));
        html.push(full('Adjustments for non-cash items:'));
        (rec.adjustments || []).forEach(a => html.push(line('fims-report-table-row fims-report-table-indent-row', a.label, a.by_book, a.total)));
        html.push(line('fims-report-table-subtotal-row', 'Net Cash from Operating Activities', rec.operating_cf.by_book, rec.operating_cf.total));
        html.push(major('CASH FLOWS FROM INVESTING ACTIVITIES'));
        html.push(line('fims-report-table-row', 'Net Cash from Investing Activities', d.investing_cf.by_book, d.investing_cf.total));
        html.push(major('CASH FLOWS FROM FINANCING ACTIVITIES'));
        html.push(line('fims-report-table-row', 'Net Cash from Financing Activities', d.financing_cf.by_book, d.financing_cf.total));
    } else {
        // DIRECT METHOD: named cash-flow lines per office (the printed layout)
        const sectionSubtotalLabel = {
            operating: 'Net cash provided by (used in) operating activities',
            investing: 'Net Cash Provided by (Used in) Investing Activities',
            financing: 'Net Cash Provided by (Used in) Financing Activities',
        };
        d.sections.forEach(s => {
            html.push(major(s.label));
            let disbHeaderShown = false;
            s.lines.forEach(l => {
                if (l.indent && !disbHeaderShown) { html.push(full('Disbursements made for:')); disbHeaderShown = true; }
                html.push(line('fims-report-table-row' + (l.indent ? ' fims-report-table-indent-row' : ''), l.label, l.by_book, l.total));
            });
            html.push(line('fims-report-table-subtotal-row', sectionSubtotalLabel[s.key] || ('Net cash — ' + s.label), s.subtotal_by_book, s.subtotal_total));
        });
    }

    const t = d.totals;
    html.push(line('fims-report-table-grand-row fims-report-table-normalcase', 'Net Increase/(Decrease) in Cash and Cash Equivalents', t.net_increase_by_book, t.net_increase_total));
    html.push(line('fims-report-table-row', 'Add: Cash and Cash Equivalents - Beginning', t.beginning_by_book, t.beginning_total));
    html.push(line('fims-report-table-grand-row fims-report-table-normalcase', 'Cash and Cash Equivalents, Ending', t.ending_by_book, t.ending_total));

    tbody.innerHTML = html.join('');
}

/* ── Detailed table (printed "Detailed Statements of Cash Flow": Cash Inflows / Cash Outflows groups,
   single entity, Current Year + Previous Year) ──────────────────────────────────────────────────────
   The server hands back an ordered list of render rows (kind + label + the two amounts); this maps each
   kind to the report's row classes. */
function cf_renderDetailed(d, fallbackFy) {
    const tbody = $cf('cf-tbody');
    const fy    = d ? d.fiscal_yr : fallbackFy;
    const prev  = fy - 1;

    $cf('cf-thead').innerHTML = `<tr>
        <th>Particulars</th>
        <th class="text-end">${fy}</th>
        <th class="text-end">${prev}</th>
    </tr>`;

    if (!d || !d.rows || !d.rows.length) {
        tbody.innerHTML = '<tr><td colspan="3"><div class="nha-empty nha-empty-sm"><span class="nha-empty-title">Nothing posted yet for this fiscal year.</span></div></td></tr>';
        return;
    }

    const clsFor = {
        subtotal:      'fims-report-table-subtotal-row',
        section_total: 'fims-report-table-subtotal-row',
        grand:         'fims-report-table-grand-row fims-report-table-normalcase',
    };
    const html = d.rows.map(r => {
        if (r.kind === 'major')    return `<tr class="fims-report-table-major-row"><td colspan="3">${cf_esc(r.label)}</td></tr>`;
        if (r.kind === 'group')    return `<tr class="fims-report-table-group-row"><td colspan="3">${cf_esc(r.label)}</td></tr>`;
        if (r.kind === 'subgroup') return `<tr class="fims-report-table-subgroup-row"><td colspan="3">${cf_esc(r.label)}</td></tr>`;
        const cls = clsFor[r.kind] || ('fims-report-table-row' + (r.indent >= 2 ? ' fims-report-table-indent-row' : ''));
        return `<tr class="${cls}"><td>${cf_esc(r.label)}</td>${cf_amt(r.cur)}${cf_amt(r.prev)}</tr>`;
    });
    tbody.innerHTML = html.join('');
}

/* Sample consolidated figures (console `cash_flow = true`): spreads the single-book sample across the
   four offices just to preview the layout — always the Direct-method shape. */
function cf_sampleConsolidatedData(fy) {
    const base = cf_sampleData(fy);
    const books = [
        { book_id: 1, name: 'Main Office' },
        { book_id: 2, name: 'CISFA' },
        { book_id: 3, name: 'NGC' },
        { book_id: 4, name: 'MPLC / PPMO' },
    ];
    const shares = { 1: 0.6, 2: 0.1, 3: 0.2, 4: 0.1 };
    const spread = v => {
        const o = {};
        books.forEach(b => o[b.book_id] = Math.round(v * shares[b.book_id] * 100) / 100);
        return o;
    };
    const sum = o => Object.values(o).reduce((a, c) => a + c, 0);
    const sections = base.sections.map(s => {
        const lines = s.lines.map(l => { const bb = spread(l.cur); return { key: l.key, label: l.label, indent: l.indent, by_book: bb, total: sum(bb) }; });
        const sub = spread(s.subtotal_cur);
        return { key: s.key, label: s.label, lines, subtotal_by_book: sub, subtotal_total: sum(sub) };
    });
    const roll = v => { const bb = spread(v); return { by_book: bb, total: sum(bb) }; };
    const net = roll(base.totals.net_increase_cur), beg = roll(base.totals.beginning_cur), end = roll(base.totals.ending_cur);
    return {
        fiscal_yr: fy, books, sections,
        totals: {
            net_increase_by_book: net.by_book, net_increase_total: net.total,
            beginning_by_book: beg.by_book, beginning_total: beg.total,
            ending_by_book: end.by_book, ending_total: end.total,
        },
    };
}

/* ── Sample figures (layout preview only; same shape as GET /cash_flow) ── */
function cf_sampleData(fy) {
    const l = (key, label, cur, prev, indent = false) => ({ key, label, cur, prev, indent });
    const sec = (key, label, lines) => ({
        key, label, lines,
        subtotal_cur: lines.reduce((s, x) => s + x.cur, 0),
        subtotal_prev: lines.reduce((s, x) => s + x.prev, 0),
    });

    const operating = sec('operating', 'CASH FLOWS FROM OPERATING ACTIVITIES', [
        l('subsidy_ng', 'Subsidy from National Government', 5531211983, 5102340112),
        l('trust_fund_borrowed', 'Cash borrowed from (reverted to) trust funds', 12500000, -3200000),
        l('collections_awardees', 'Collections from awardees/beneficiaries', 847392104, 790115223),
        l('other_collections', 'Other collections', 44050438, 43342390),
        l('interest_earned', 'Interest earned on savings/time deposit', 3184512, 2910044),
        l('trust_fund_received', 'Trust Fund received from other agencies', 9800000, 7250000),
        l('cash_donations', 'Cash Donations Received', 0, 150000),
        l('btr_refund_ra11469', 'Refund from BTr re: Remittance in compliance to RA No. 11469 (Bayanihan to Heal as One Act)', 0, 0),
        l('expropriated_closure', 'Proceeds from Closure of Expropriated Account', 0, 0),
        l('cash_paid_suppliers', 'Cash paid to suppliers and employees', -1040110483, -1038551436),
        l('disb_calamity', 'Various calamity projects', 0, 0, true),
        l('disb_resettlement', 'Various resettlement projects', -62400000, -58100000, true),
        l('disb_marawi', 'Rehabilitation of most affected areas in Marawi City', 0, 0, true),
        l('disb_afp_pnp', 'AFP/PNP Housing', 0, 0, true),
        l('disb_relocation', 'Northrail/Southrail/North Triangle Relocation Projects', 0, 0, true),
        l('disb_other_housing', 'Other housing programs/projects', -18750000, -15400000, true),
        l('remittances_trust', 'Remittances to other agencies under Trust Agreement', -9800000, -7250000),
        l('financial_expenses', 'Financial expenses', -129193, -118785),
    ]);
    const investing = sec('investing', 'CASH FLOWS FROM INVESTING ACTIVITIES', [
        l('purchase_ppe', 'Purchase of property and equipment', -29120671, -29069283),
        l('sale_unserviceable', 'Collections on sale of unserviceable property', 145412, 145412),
    ]);
    const financing = sec('financing', 'CASH FLOWS FROM FINANCING ACTIVITIES', [
        l('dividends_paid', 'Dividends paid to the National Government', -5000000, -4500000),
    ]);

    const netCur  = operating.subtotal_cur + investing.subtotal_cur + financing.subtotal_cur;
    const netPrev = operating.subtotal_prev + investing.subtotal_prev + financing.subtotal_prev;
    const beginCur  = 612300000;
    const beginPrev = beginCur - netPrev;

    return {
        fiscal_yr: fy, prev_year: fy - 1, book_id: null,
        sections: [operating, investing, financing],
        totals: {
            net_increase_cur: netCur, net_increase_prev: netPrev,
            beginning_cur: beginCur, beginning_prev: beginPrev,
            ending_cur: beginCur + netCur, ending_prev: beginPrev + netPrev,
        },
    };
}

/* ── Excel / PDF ───────────────────────────────────────────── */
/* Both are built from the table currently on screen. Rows come in three shapes: a full-width row (1 cell: a section header or
   "Disbursements made for:"), a subtotal / grand-total / "Add:" row whose label spans the Note column too (3 cells), and a normal
   line (4 cells). Amounts are parsed back from the displayed text ("1,234.00", "(1,234.00)", "-" for zero) into real numbers. */
function cf_parseAmount(text) {
    const t = String(text || '').trim();
    if (t === '-' || t === '') return 0;
    if (!/\d/.test(t)) return null;
    const n = Number(t.replace(/[^0-9.]/g, ''));
    return /^\(/.test(t) ? -n : n;
}

const CF_CERT = 'I HEREBY CERTIFY that the foregoing Statement of Cash Flows is a true and complete statement of the cash receipts and disbursements as shown in the books of accounts, prepared and presented in conformity with International Public Sector Accounting Standards (IPSAS).';

/* The table on screen as data — the ONE source the PDF payload, the Excel preview and the Excel workbook are all made from, so
   the three can't disagree. rows[]: { cls (the row's classes), major (a full-width row), title, note, values ([current, previous]; null = blank) }. */
function cf_sheetModel() {
    const text = el => el.textContent.trim();
    const head = ['Particulars', 'Note', text($cf('cf-th-cur')), text($cf('cf-th-prev'))];
    const titleLines = [
        { text: 'NATIONAL HOUSING AUTHORITY', bold: true },
        { text: 'STATEMENTS OF CASH FLOW', bold: true },
        { text: text($cf('cf-title-book')), bold: true },
        { text: text($cf('cf-report-date')), bold: false },
    ];
    const rows = [...document.querySelectorAll('#cf-tbody tr')].map(tr => {
        const cells = [...tr.cells], n = cells.length;
        return {
            cls: tr.className,
            major: n === 1,
            title: text(cells[0]),
            note: n >= 4 ? text(cells[1]) : '',
            values: n === 1 ? [] : [cf_parseAmount(cells[n - 2].textContent), cf_parseAmount(cells[n - 1].textContent)],
        };
    });
    return { head, nCols: head.length, titleLines: titleLines.filter(l => l.text), rows };
}

/* The row's kind, as the server's print form names it (BalanceSheetPrintService). "Disbursements made for:" is a full-width row that is
   not a section band, so it prints as an ordinary line; the disbursement lines under it are `detail` (one level deeper). */
function cf_rowKind(r) {
    if (/major-row/.test(r.cls)) return 'major';
    if (/subgroup-row/.test(r.cls)) return 'subgroup';                                   // test before group (its class contains "group-row")
    if (/group-row/.test(r.cls)) return 'group';
    if (/grand-row/.test(r.cls)) return /normalcase/.test(r.cls) ? 'total' : 'grand';   // the page prints these in normal case
    if (/subtotal-row/.test(r.cls)) return 'subtotal';
    if (/indent-row/.test(r.cls)) return 'detail';
    return 'account';
}

/* ── Consolidated export: the on-screen multi-office table as data ─────────────────────────────
   Like cf_sheetModel() but column-agnostic (Particulars + one column per office + TOTAL, no Note
   column): the head is read from the live <thead>, every cell after the first is an amount. The PDF
   payload, Excel preview and workbook are all built from this, so the three can't disagree. */
function cf_sheetModelCons() {
    const text = el => el.textContent.trim();
    const head = [...document.querySelectorAll('#cf-thead th')].map(text);
    const office = text($cf('cf-title-book'));
    const titleLines = [
        { text: 'NATIONAL HOUSING AUTHORITY', bold: true },
        { text: cf_view === 'detailed' ? 'DETAILED STATEMENTS OF CASH FLOW' : 'CONSOLIDATED STATEMENTS OF CASH FLOW', bold: true },
    ];
    if (cf_view === 'detailed' && office && office !== 'CONSOLIDATED') titleLines.push({ text: office, bold: true });
    titleLines.push({ text: text($cf('cf-report-date')), bold: false });
    const rows = [...document.querySelectorAll('#cf-tbody tr')].map(tr => {
        const cells = [...tr.cells];
        return {
            cls: tr.className,
            major: cells.length === 1,
            title: text(cells[0]),
            values: cells.length === 1 ? [] : cells.slice(1).map(c => cf_parseAmount(c.textContent)),
        };
    });
    return { head, nCols: head.length, titleLines: titleLines.filter(l => l.text), rows };
}

/* What the server prints for the Consolidated view: the table on screen, one amount column per office
   (left title, the rest right-aligned, split evenly) and the printed form's signatory blocks. */
function cf_printPayloadCons() {
    const m = cf_sheetModelCons();
    return {
        fiscal_yr: $cf('cf-filter-fy').value,
        view: cf_view,
        lines: m.titleLines,
        columns: m.head,
        rows: m.rows.map(r => ({ kind: cf_rowKind(r), title: r.title, values: r.major ? [] : r.values })),
        widths: m.head.map((_, i) => i === 0 ? 34 : Math.round((66 / (m.nCols - 1)) * 100) / 100),
        aligns: m.head.map((_, i) => i === 0 ? 'left' : 'right'),
        signatories: CF_SIGNATORIES,
    };
}

/* ── Print / Export: menu → preview → Print / Download ─────────────────────────────────────────
   PDF   — the server renders it (POST /print/cf → PrintService 'CF', Dompdf, like the other printed forms) from the table on
           screen; the preview IS that PDF, so Print and Download give exactly what is shown.
   Excel — built here with ExcelJS from the same model (cf_buildWorkbook); the preview draws that sheet. */
const CF_PRINT_API = CF_BASE + '/print/cf';
const cf_x = { format: 'pdf', seq: 0, file: null, url: null };   // file = { blob, filename } shown in the preview

function cf_toggleMenu(open) {
    const menu = $cf('cf-export-menu'), btn = $cf('cf-print-alt') || $cf('cf-export');
    if (!menu || !btn) return;
    if (!open) { menu.style.display = 'none'; btn.setAttribute('aria-expanded', 'false'); return; }
    menu.style.display = '';
    const r = btn.getBoundingClientRect(), w = menu.offsetWidth || 230, h = menu.offsetHeight || 90;
    menu.style.left = Math.max(8, Math.min(r.right - w, window.innerWidth - w - 8)) + 'px';
    menu.style.top  = (r.bottom + 6 + h > window.innerHeight ? Math.max(8, r.top - h - 6) : r.bottom + 6) + 'px';
    btn.setAttribute('aria-expanded', 'true');
}

/* The file name stem both formats share: Statement-of-Cash-Flows_<year> (the server builds the same one for the PDF). */
function cf_fileStem() {
    const stem = cf_view === 'consolidated' ? 'Consolidated-Statement-of-Cash-Flows'
        : (cf_view === 'detailed' ? 'Detailed-Statement-of-Cash-Flows'
        : (cf_view === 'condensed' ? 'Condensed-Statement-of-Cash-Flows' : 'Statement-of-Cash-Flows'));
    return `${stem}_${$cf('cf-filter-fy').value}`;
}

/* There is a loaded table to export (not loading, not the "nothing posted" message). */
function cf_hasData() {
    return !!document.querySelector('#cf-tbody tr') && !document.querySelector('#cf-tbody .nha-empty') && !document.querySelector('#cf-tbody .nha-loader');
}

/* What the server prints for the Condensed view: the table on screen, keeping the blank Note column,
   plus the printed form's signatory blocks. The Note column is always blank on the page, so it is sent as blank. */
function cf_printPayload() {
    const m = cf_sheetModel();
    return {
        fiscal_yr: $cf('cf-filter-fy').value,
        view: 'condensed',
        lines: m.titleLines,
        columns: m.head,
        rows: m.rows.map(r => ({ kind: cf_rowKind(r), title: r.title, values: r.major ? [] : [null, ...r.values] })),
        signatories: CF_SIGNATORIES,
    };
}

/* ══════════════════════════════════════════════════════════════
   PRINT AUDIT TRAIL  — record each explicit Print / Download, and (verify mode) check a printed
   copy against the live figures. Snapshot = the exact figures on screen; the server hashes them so
   a later edit to a voucher shows up as a difference. Backed by app/routes/cash_flow_print_log.php.
   The Cash Flow report varies by View (consolidated/detailed/condensed) AND Method (indirect/direct),
   so both are stored and restored in verify mode — the figures (and therefore the checksum) change with them.
═══════════════════════════════════════════════════════════════ */

/* The figures on screen as the snapshot the audit trail stores — the SAME models the PDF/Excel use
   (cf_sheetModel for condensed, cf_sheetModelCons for consolidated/detailed), so what is logged is
   exactly what is printed. `method`/`view` ride along so Print History can re-open the same report. */
function cf_snapshot() {
    if (cf_view === 'condensed') {
        const m = cf_sheetModel();
        return {
            view: cf_view, method: cf_method, title_lines: m.titleLines, columns: m.head,
            rows: m.rows.map(r => ({ kind: cf_rowKind(r), title: r.title, values: r.major ? [] : [null, ...r.values] })),
        };
    }
    const m = cf_sheetModelCons();
    return {
        view: cf_view, method: cf_method, title_lines: m.titleLines, columns: m.head,
        rows: m.rows.map(r => ({ kind: cf_rowKind(r), title: r.title, values: r.major ? [] : r.values })),
    };
}

/* Record one print / download. Never blocks or breaks the actual print — any failure is swallowed. */
async function cf_recordPrint(action) {
    try {
        if (!cf_hasData()) return;
        const payload = {
            report_type:  'CF',
            report_title: ['STATEMENTS OF CASH FLOW', $cf('cf-title-book').textContent, $cf('cf-report-date').textContent].filter(Boolean).join(' — '),
            fiscal_year:  $cf('cf-filter-fy').value || null,
            book_id:      (cf_view === 'consolidated' ? '' : $cf('cf-filter-book').value) || null,
            view_mode:    cf_view || null,
            period_from:  $cf('cf-filter-period-from').value || null,
            period_to:    $cf('cf-filter-period-to').value || null,
            format:       cf_x.format === 'xlsx' ? 'xlsx' : 'pdf',
            action:       action,
            snapshot:     cf_snapshot(),
        };
        await cf_authFetch(CF_LOG_API, {
            method: 'POST', headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify(payload),
        });
    } catch (e) { /* audit logging must never interrupt printing */ }
}

/* Verify mode: the Print History page links here with ?verifyLog=ID plus the View / Method / Book /
   Year / Period that copy was printed with, so the same figures re-render before we compare. */
function cf_verifyParams() { return new URLSearchParams(window.location.search); }

function cf_applyUrlFilters() {
    const p = cf_verifyParams();
    if (!p.get('verifyLog')) return;
    if (p.get('fiscal_yr')) $cf('cf-filter-fy').value = p.get('fiscal_yr');
    if (p.get('book_id'))   $cf('cf-filter-book').value = p.get('book_id');
    if (p.get('vmode'))   { cf_view = p.get('vmode'); $cf('cf-filter-view').value = cf_view; }      // "vmode" not "view" (PHPMaker reserves ?view=)
    if (p.get('method'))  { cf_method = p.get('method'); $cf('cf-filter-method').value = cf_method; }
    $cf('cf-filter-period-from').value = p.get('period_from') || '';
    $cf('cf-filter-period-to').value   = p.get('period_to') || '';
}

async function cf_maybeVerify() {
    const id = cf_verifyParams().get('verifyLog');
    if (!id) return;
    if (!cf_hasData()) { cf_showVerify('warn', 'There are no figures for these filters, so this printed copy can’t be compared.'); return; }
    try {
        const res = await cf_authFetch(`${CF_LOG_API}/${encodeURIComponent(id)}/verify`, {
            method: 'POST', headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ snapshot: cf_snapshot() }),
        });
        const json = await res.json();
        if (!json.success) throw new Error(json.message || 'Verification failed.');
        cf_showVerifyResult(json.data);
    } catch (e) {
        cf_showVerify('warn', 'Could not check this printed copy: ' + e.message);
    }
}

function cf_showVerify(kind, html) {
    const el = $cf('cf-verify');
    const style = kind === 'ok'
        ? 'background:#e8f5e9;border:1px solid #66bb6a;color:#1b5e20;'
        : (kind === 'danger' ? 'background:#fdecea;border:1px solid #ef5350;color:#b71c1c;'
                             : 'background:#fff8e1;border:1px solid #ffca28;color:#8a6d00;');
    el.setAttribute('style', style + 'display:block;border-radius:8px;padding:12px 14px;margin:0 0 12px;font-size:13px;line-height:1.5;');
    el.innerHTML = html;
}

function cf_showVerifyResult(d) {
    const who  = d.printed_by_name ? cf_esc(d.printed_by_name) : 'someone';
    const when = d.printed_at ? new Date(String(d.printed_at).replace(' ', 'T')).toLocaleString('en-PH') : 'an earlier date';
    if (d.status === 'unchanged') {
        cf_showVerify('ok', `<strong>✓ Unchanged.</strong> These figures still match the copy printed by ${who} on ${when}.`);
        return;
    }
    const diffs = Array.isArray(d.differences) ? d.differences : [];
    const rows = diffs.map(x =>
        `<tr>
            <td style="padding:3px 8px;border-top:1px solid #f0c0bc;">${cf_esc(x.title)}</td>
            <td style="padding:3px 8px;border-top:1px solid #f0c0bc;">${cf_esc(x.column)}</td>
            <td style="padding:3px 8px;border-top:1px solid #f0c0bc;text-align:right;white-space:nowrap;">${cf_esc(x.printed)}</td>
            <td style="padding:3px 8px;border-top:1px solid #f0c0bc;text-align:right;white-space:nowrap;">${cf_esc(x.current)}</td>
        </tr>`).join('');
    cf_showVerify('danger',
        `<strong>⚠ Figures changed.</strong> The numbers below differ from the copy printed by ${who} on ${when}.`
        + (rows ? `<table style="width:100%;border-collapse:collapse;margin-top:8px;font-size:12px;">
            <thead><tr style="text-align:left;">
                <th style="padding:3px 8px;">Particulars</th><th style="padding:3px 8px;">Column</th>
                <th style="padding:3px 8px;text-align:right;">Printed</th><th style="padding:3px 8px;text-align:right;">Now</th>
            </tr></thead><tbody>${rows}</tbody></table>` : ''));
}

function cf_xState(msg, err) {
    $cf('cf-x-msg').hidden = !msg;
    if (msg) $cf('cf-x-msg').textContent = msg;
    $cf('cf-x-err').hidden = !err;
    if (err) $cf('cf-x-err').textContent = err;
}
function cf_xReady(on) {
    $cf('cf-x-print').disabled = $cf('cf-x-download').disabled = !on;
}
function cf_releaseFile() {
    if (cf_x.url) URL.revokeObjectURL(cf_x.url);
    cf_x.url = null; cf_x.file = null;
}

async function cf_openExport(format) {
    if (!cf_hasData()) { cf_showError('Nothing to export — no data for this fiscal year.'); return; }
    if (format === 'xlsx' && !window.ExcelJS) { cf_showError('Excel library failed to load. Check your internet connection and reload.'); return; }
    cf_hideError();

    const my = ++cf_x.seq;
    cf_releaseFile();
    cf_x.format = format === 'xlsx' ? 'xlsx' : 'pdf';
    const pdf = cf_x.format === 'pdf';
    const book = cf_view === 'consolidated' ? 'Consolidated (all offices)' : ($cf('cf-filter-book').selectedOptions?.[0]?.textContent || '');
    const titlePrefix = cf_view === 'consolidated' ? 'Consolidated Statement of Cash Flows — ' : (cf_view === 'detailed' ? 'Detailed Statement of Cash Flows — ' : (cf_view === 'condensed' ? 'Condensed Statement of Cash Flows — ' : 'Statement of Cash Flows — '));
    $cf('cf-x-title').textContent = titlePrefix + (pdf ? 'PDF' : 'Excel');
    $cf('cf-x-info').textContent = [book, $cf('cf-report-date').textContent].filter(Boolean).join(' · ');
    $cf('cf-x-print').hidden = !pdf;                       // an Excel file is downloaded, not printed
    $cf('cf-x-download').textContent = pdf ? 'Download PDF' : 'Download Excel';
    cf_xReady(false);
    $cf('cf-x-frame').hidden = true; $cf('cf-x-frame').removeAttribute('src');
    $cf('cf-x-sheet').hidden = true;
    cf_xState('Loading preview…', '');
    $cf('cf-overlay').classList.add('open');

    try {
        if (pdf) await cf_loadPdf(my); else await cf_loadExcel(my);
    } catch (e) {
        if (my !== cf_x.seq) return;                       // closed or reopened while loading
        cf_xState('The preview could not be loaded.', e.message);
    }
}

function cf_closeExport() {
    cf_x.seq++;
    $cf('cf-overlay').classList.remove('open');
    $cf('cf-x-frame').hidden = true; $cf('cf-x-frame').removeAttribute('src');
    $cf('cf-x-sheet').innerHTML = '';
    cf_releaseFile();
}

async function cf_loadPdf(my) {
    // Condensed keeps its Note column (single-book payload); Consolidated and Detailed use the column-agnostic payload.
    const payload = cf_view === 'condensed' ? cf_printPayload() : cf_printPayloadCons();
    const res = await cf_authFetch(CF_PRINT_API, {
        method: 'POST', headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify(Object.assign(payload, { format: 'pdf' })),
    });
    let json = null; try { json = await res.json(); } catch (e) { /* not JSON */ }
    if (!res.ok || !json || json.success === false) throw new Error((json && json.message) || ('HTTP ' + res.status));
    if (my !== cf_x.seq) return;

    const bin = atob(json.data), bytes = new Uint8Array(bin.length);
    for (let i = 0; i < bin.length; i++) bytes[i] = bin.charCodeAt(i);
    cf_x.file = { blob: new Blob([bytes], { type: json.mime || 'application/pdf' }), filename: json.filename || (cf_fileStem() + '.pdf') };
    cf_x.url  = URL.createObjectURL(cf_x.file.blob);

    $cf('cf-x-frame').src = cf_x.url + '#toolbar=0&navpanes=0';   // the viewer's own toolbar is hidden: Print / Download are above
    $cf('cf-x-frame').hidden = false;
    cf_xState('', '');
    cf_xReady(true);
}

async function cf_loadExcel(my) {
    // Condensed keeps its Note column (single-book workbook); Consolidated and Detailed use the column-agnostic one.
    const cons = cf_view !== 'condensed';
    const buf = await (cons ? cf_buildWorkbookCons() : cf_buildWorkbook()).xlsx.writeBuffer();
    if (my !== cf_x.seq) return;
    cf_x.file = { blob: new Blob([buf], { type: 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' }), filename: cf_fileStem() + '.xlsx' };
    $cf('cf-x-sheet').innerHTML = cons ? cf_excelPreviewHtmlCons() : cf_excelPreviewHtml();
    $cf('cf-x-sheet').hidden = false;
    cf_xState('', '');
    cf_xReady(true);
}

/* Print the PDF shown in the preview; if the browser won't print from the frame, open it in a tab (its viewer prints). */
function cf_printPdf() {
    const frame = $cf('cf-x-frame');
    try {
        frame.contentWindow.focus();
        frame.contentWindow.print();
    } catch (e) {
        if (cf_x.url) window.open(cf_x.url, '_blank');
    }
    cf_recordPrint('print');   // audit trail: this is an explicit print
}

function cf_downloadFile() {
    if (!cf_x.file) return;
    const a = document.createElement('a');
    const url = URL.createObjectURL(cf_x.file.blob);
    a.href = url;
    a.download = cf_x.file.filename;
    document.body.appendChild(a);
    a.click();
    a.remove();
    setTimeout(() => URL.revokeObjectURL(url), 1000);
    cf_recordPrint('download');   // audit trail: this is an explicit download (PDF or Excel)
}

/* How far the workbook indents a row's label (alignment.indent): disbursement lines 3, other lines 1, subtotals / totals 0. */
function cf_indent(cls) { return /indent-row/.test(cls) ? 3 : (/^fims-report-table-row/.test(cls) ? 1 : 0); }

/* The Excel preview: the sheet cf_buildWorkbook() writes (same model, same row order and styling rules), drawn as a spreadsheet —
   keep the two in step. Amounts: zero "-", negative in brackets (the workbook's number format). */
function cf_excelPreviewHtml() {
    const m = cf_sheetModel(), n = m.nCols;
    const num = v => {
        if (v === null || v === undefined) return '';
        if (Math.abs(v) < 0.005) return '-';
        const s = Math.abs(v).toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
        return v < 0 ? `(${s})` : s;
    };
    const out = [];
    let rn = 0;
    const row = (cells, trStyle = '') => { rn++; out.push(`<tr style="${trStyle}"><td class="rn">${rn}</td>${cells}</tr>`); };
    const merged = (text, style = '') => row(`<td colspan="${n}" style="${style}">${cf_esc(text)}</td>`);
    const blank = () => row('<td></td>'.repeat(n));

    m.titleLines.forEach(l => merged(l.text, 'text-align:center;' + (l.bold ? 'font-weight:700;' : '')));
    blank();
    const hd = 'background:#D9E1F2;font-weight:700;border:1px solid #000;';
    row(m.head.map((h, i) => `<td style="${hd}text-align:${i > 1 ? 'right' : 'center'};">${cf_esc(h)}</td>`).join(''));

    m.rows.forEach(r => {
        if (r.major) {
            if (/major-row/.test(r.cls)) merged(r.title, 'background:#EDEDED;font-weight:700;');
            else merged(r.title, 'padding-left:' + (cf_indent(r.cls) * 9 + 6) + 'px;');
            return;
        }
        const kind = cf_rowKind(r);
        const total = kind === 'subtotal' || kind === 'grand' || kind === 'total';
        const rule = total ? 'font-weight:700;border-top:1px solid #000;' + (kind !== 'subtotal' ?'border-bottom:3px double #000;' : '') : '';
        row(`<td style="padding-left:${cf_indent(r.cls) * 9 + 6}px;white-space:normal;vertical-align:top;${rule}">${cf_esc(r.title)}</td>`
            + `<td style="${rule}">${cf_esc(r.note)}</td>`
            + r.values.map(v => `<td class="n" style="vertical-align:top;${rule}">${num(v)}</td>`).join(''));
    });

    blank();
    merged(CF_CERT, 'height:48px;vertical-align:top;white-space:normal;');
    blank();
    // Signatory blocks (Certified Correct / Recommending Approval / Approved by): two per row, in column A and a right column.
    const sLeft = 1, sRight = Math.max(3, n - 1);
    const sigCells = map => { let c = ''; for (let i = 1; i <= n; i++) { const mm = map[i]; c += `<td style="${mm ? (mm.style || '') : ''}">${mm ? mm.text : ''}</td>`; } return c; };
    for (let i = 0; i < CF_SIGNATORIES.length; i += 2) {
        const pair = [CF_SIGNATORIES[i], CF_SIGNATORIES[i + 1]].filter(Boolean);
        const cols = pair.length === 2 ? [sLeft, sRight] : [sLeft];
        const roleMap = {}, nameMap = {}, titleMap = {};
        pair.forEach((s, k) => {
            roleMap[cols[k]]  = { text: cf_esc(s.role), style: 'font-weight:700;' };
            nameMap[cols[k]]  = { text: s.name ? cf_esc(s.name) : '&nbsp;', style: 'border-top:1px solid #000;font-weight:700;' };
            titleMap[cols[k]] = { text: cf_esc(s.title) };
        });
        row(sigCells(roleMap));
        blank(); blank();
        row(sigCells(nameMap));
        row(sigCells(titleMap));
        blank();
    }

    const widths = [400, 56, 140, 140];
    const cols = ['<col style="width:34px">', ...m.head.map((_, i) => `<col style="width:${widths[i] || 140}px">`)].join('');
    const letters = m.head.map((_, i) => `<th>${String.fromCharCode(65 + i)}</th>`).join('');
    return `<table class="nha-xp-xl"><colgroup>${cols}</colgroup><thead><tr><th></th>${letters}</tr></thead><tbody>${out.join('')}</tbody></table>`;
}

/* ── Excel workbook ────────────────────────────────────────── */
function cf_buildWorkbook() {
    const { head: headCells, nCols, titleLines, rows } = cf_sheetModel();

    const wb = new ExcelJS.Workbook();
    const ws = wb.addWorksheet('Cash Flows', {
        pageSetup: { paperSize: 9, orientation: 'portrait', fitToPage: true, fitToWidth: 1, fitToHeight: 0 },
    });
    ws.columns = [{ width: 70 }, { width: 8 }, { width: 22 }, { width: 22 }];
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
        c.alignment = { horizontal: i > 2 ? 'right' : 'center', wrapText: true };
    });

    rows.forEach(({ cls, major, title: rowTitle, note, values }) => {
        if (major) { // full-width row: section header, or "Disbursements made for:"
            const m = ws.addRow([rowTitle]);
            ws.mergeCells(m.number, 1, m.number, nCols);
            if (/major-row/.test(cls)) {
                m.getCell(1).font = { bold: true };
                m.getCell(1).fill = fill('FFEDEDED');
            } else {
                m.getCell(1).alignment = { indent: 1 };
            }
            return;
        }
        const r = ws.addRow([rowTitle, note, ...values]);
        r.getCell(3).numFmt = NUM;
        r.getCell(4).numFmt = NUM;
        r.getCell(1).alignment = { indent: cf_indent(cls), wrapText: true, vertical: 'top' };
        if (/subtotal-row|grand-row/.test(cls)) {
            r.eachCell(c => { c.font = { bold: true }; c.border = { top: thin, bottom: /grand-row/.test(cls) ? { style: 'double' } : undefined }; });
        }
    });

    ws.addRow([]);
    const cert = ws.addRow([CF_CERT]);
    ws.mergeCells(cert.number, 1, cert.number, nCols);
    cert.getCell(1).alignment = { wrapText: true, vertical: 'top' };
    cert.height = 48;
    ws.addRow([]);
    // Signatory blocks (Certified Correct / Recommending Approval / Approved by): two per row, column A and a right column.
    const leftCol = 1, rightCol = Math.max(3, nCols - 1);
    const at = (r, c, v) => { const cell = ws.getRow(r).getCell(c); cell.value = v; return cell; };
    for (let i = 0; i < CF_SIGNATORIES.length; i += 2) {
        const pair = [CF_SIGNATORIES[i], CF_SIGNATORIES[i + 1]].filter(Boolean);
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

/* ── Consolidated Excel: preview + workbook (column-agnostic, mirrors cf_excelPreviewHtml /
   cf_buildWorkbook but with one amount column per office and the printed-form signatory blocks). ── */
function cf_excelPreviewHtmlCons() {
    const m = cf_sheetModelCons(), n = m.nCols;
    const num = v => {
        if (v === null || v === undefined) return '';
        if (Math.abs(v) < 0.005) return '-';
        const s = Math.abs(v).toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
        return v < 0 ? `(${s})` : s;
    };
    const out = [];
    let rn = 0;
    const row = (cells, trStyle = '') => { rn++; out.push(`<tr style="${trStyle}"><td class="rn">${rn}</td>${cells}</tr>`); };
    const merged = (text, style = '') => row(`<td colspan="${n}" style="${style}">${cf_esc(text)}</td>`);
    const blank = () => row('<td></td>'.repeat(n));

    m.titleLines.forEach(l => merged(l.text, 'text-align:center;' + (l.bold ? 'font-weight:700;' : '')));
    blank();
    const hd = 'background:#D9E1F2;font-weight:700;border:1px solid #000;';
    row(m.head.map((h, i) => `<td style="${hd}text-align:${i === 0 ? 'left' : 'right'};">${cf_esc(h)}</td>`).join(''));

    m.rows.forEach(r => {
        if (r.major) {
            if (/major-row/.test(r.cls)) merged(r.title, 'background:#EDEDED;font-weight:700;');
            else merged(r.title, 'padding-left:' + (cf_indent(r.cls) * 9 + 6) + 'px;');
            return;
        }
        const kind = cf_rowKind(r);
        const total = kind === 'subtotal' || kind === 'grand' || kind === 'total';
        const rule = total ? 'font-weight:700;border-top:1px solid #000;' + (kind !== 'subtotal' ? 'border-bottom:3px double #000;' : '') : '';
        row(`<td style="padding-left:${cf_indent(r.cls) * 9 + 6}px;white-space:normal;vertical-align:top;${rule}">${cf_esc(r.title)}</td>`
            + r.values.map(v => `<td class="n" style="vertical-align:top;${rule}">${num(v)}</td>`).join(''));
    });

    blank();
    merged(CF_CERT, 'height:48px;vertical-align:top;white-space:normal;');
    blank();
    const sLeft = 1, sRight = Math.max(3, n - 1);
    const sigCells = map => { let c = ''; for (let i = 1; i <= n; i++) { const mm = map[i]; c += `<td style="${mm ? (mm.style || '') : ''}">${mm ? mm.text : ''}</td>`; } return c; };
    for (let i = 0; i < CF_SIGNATORIES.length; i += 2) {
        const pair = [CF_SIGNATORIES[i], CF_SIGNATORIES[i + 1]].filter(Boolean);
        const cols = pair.length === 2 ? [sLeft, sRight] : [sLeft];
        const roleMap = {}, nameMap = {}, titleMap = {};
        pair.forEach((s, k) => {
            roleMap[cols[k]]  = { text: cf_esc(s.role), style: 'font-weight:700;' };
            nameMap[cols[k]]  = { text: s.name ? cf_esc(s.name) : '&nbsp;', style: 'border-top:1px solid #000;font-weight:700;' };
            titleMap[cols[k]] = { text: cf_esc(s.title) };
        });
        row(sigCells(roleMap));
        blank(); blank();
        row(sigCells(nameMap));
        row(sigCells(titleMap));
        blank();
    }

    const cols = ['<col style="width:34px">', ...m.head.map((_, i) => `<col style="width:${i === 0 ? 360 : 150}px">`)].join('');
    const letters = m.head.map((_, i) => `<th>${String.fromCharCode(65 + i)}</th>`).join('');
    return `<table class="nha-xp-xl"><colgroup>${cols}</colgroup><thead><tr><th></th>${letters}</tr></thead><tbody>${out.join('')}</tbody></table>`;
}

function cf_buildWorkbookCons() {
    const { head: headCells, nCols, titleLines, rows } = cf_sheetModelCons();
    const wb = new ExcelJS.Workbook();
    const ws = wb.addWorksheet('Consolidated Cash Flows', {
        pageSetup: { paperSize: 9, orientation: nCols > 4 ? 'landscape' : 'portrait', fitToPage: true, fitToWidth: 1, fitToHeight: 0 },
    });
    ws.columns = headCells.map((_, i) => ({ width: i === 0 ? 62 : 20 }));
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
        c.alignment = { horizontal: i === 1 ? 'left' : 'right', wrapText: true };
    });

    rows.forEach(({ cls, major, title: rowTitle, values }) => {
        if (major) { // full-width row: section header, or "Disbursements made for:"
            const m = ws.addRow([rowTitle]);
            ws.mergeCells(m.number, 1, m.number, nCols);
            if (/major-row/.test(cls)) {
                m.getCell(1).font = { bold: true };
                m.getCell(1).fill = fill('FFEDEDED');
            } else {
                m.getCell(1).alignment = { indent: 1 };
            }
            return;
        }
        const r = ws.addRow([rowTitle, ...values]);
        for (let i = 2; i <= nCols; i++) r.getCell(i).numFmt = NUM;
        r.getCell(1).alignment = { indent: cf_indent(cls), wrapText: true, vertical: 'top' };
        if (/subtotal-row|grand-row/.test(cls)) {
            r.eachCell(c => { c.font = { bold: true }; c.border = { top: thin, bottom: /grand-row/.test(cls) ? { style: 'double' } : undefined }; });
        }
    });

    ws.addRow([]);
    const cert = ws.addRow([CF_CERT]);
    ws.mergeCells(cert.number, 1, cert.number, nCols);
    cert.getCell(1).alignment = { wrapText: true, vertical: 'top' };
    cert.height = 48;
    ws.addRow([]);
    const leftCol = 1, rightCol = Math.max(3, nCols - 1);
    const at = (r, c, v) => { const cell = ws.getRow(r).getCell(c); cell.value = v; return cell; };
    for (let i = 0; i < CF_SIGNATORIES.length; i += 2) {
        const pair = [CF_SIGNATORIES[i], CF_SIGNATORIES[i + 1]].filter(Boolean);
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
function cf_amt(v) {
    return `<td class="text-end nha-mono fims-report-table-num">${cf_peso(v)}</td>`;
}
function cf_peso(v) {
    const n = Number(v || 0);
    if (n === 0) return '-';
    const s = Math.abs(n).toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    return n < -0.005 ? `<span class="fims-report-table-neg">(${s})</span>` : s;
}
function cf_esc(text) {
    if (text === null || text === undefined) return '';
    const d = document.createElement('div');
    d.textContent = text;
    return d.innerHTML.replace(/"/g, '&quot;');
}
function cf_showError(msg) { $cf('cf-error').style.display = 'flex'; $cf('cf-error-msg').textContent = msg; }
function cf_hideError()    { $cf('cf-error').style.display = 'none'; }
</script>
