<?php
namespace PHPMaker2024\FIMS;
@session_start();

// Balance Sheet (Statement of Financial Position) — position as of a fiscal year-end, built from
// every JEV that was approved and POSTED to fims.general_ledger, via GET /balance_sheet
// (BalanceSheetService.php). Laid out like the Trial Balance page: centered print title, then
// Current/Non-Current Assets, Current/Non-Current Liabilities and Net Assets/Equity, each grouped
// by chart-of-accounts group (e.g. "1-01 Cash and Cash Equivalents"), with the prior year-end and
// the Increase/(Decrease) beside it. Read-only.
$_bs_api = rtrim((string) Config('API.FIMS_URL'), '/');
$_bs_api = preg_match('~/api$~', $_bs_api) ? $_bs_api : $_bs_api . '/api';
?>

<link rel="stylesheet" href="/_shared/css/nha-fims.css?v=<?= @filemtime($_SERVER['DOCUMENT_ROOT'] . '/_shared/css/nha-fims.css') ?>" />


<style>
    /* Everything here comes from _shared/css/nha-fims.css: the financial statement kit (nha-fs-*, nha-pop*, nha-ms-*,
       nha-xp-*) and the report table (fims-report-table*). No page-only rules are needed. */
</style>

<div id="bs-root" class="nha-root nha-fs">

    <!-- ── HEADER ─────────────────────────────────────────── -->
    <!-- same banner as User Access: app-page-header (styled by the global _shared/css/nha-fims.css) -->
    <div class="app-page-header no-print">
        <div class="app-page-header-icon">
            <svg width="22" height="22" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                <path stroke-linecap="round" stroke-linejoin="round" d="M12 3v18M5 7h14M5 7l-2.5 6a3 3 0 005 0L5 7zm14 0l-2.5 6a3 3 0 005 0L19 7z"/>
            </svg>
        </div>
        <div>
            <h1 class="app-page-title">Balance Sheet</h1>
            <p class="app-page-subtitle">Statement of Financial Position as of the end of the selected fiscal year. It adds up every
                Journal Entry Voucher that was approved and posted to the General Ledger, so a voucher still in review does not appear here.</p>
        </div>
        <div class="app-page-header-actions">
            <a href="BalanceSheetPrintHistoryPage" class="nha-btn-hdr" title="See every time this report was printed or downloaded, and check whether figures changed since">
                <svg width="13" height="13" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                Print History
            </a>
            <button id="bs-refresh" type="button" class="nha-btn-hdr" title="Refresh">
                <svg width="13" height="13" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/></svg>
                Refresh
            </button>
        </div>
    </div>

    <!-- Format menu of the Print / Export button (fixed, so the banner's rounded corners can't clip it) -->
    <div id="bs-export-menu" role="menu" class="nha-pop no-print" style="display:none;">
        <button type="button" role="menuitem" class="nha-pop-item" data-format="pdf"><strong>PDF</strong><small>Preview, then print or download</small></button>
        <button type="button" role="menuitem" class="nha-pop-item" data-format="xlsx"><strong>Excel</strong><small>Preview, then download (.xlsx)</small></button>
    </div>

    <!-- ── PRINT / EXPORT PREVIEW ─────────────────────────── -->
    <div id="bs-overlay" class="nha-overlay no-print">
        <div class="nha-modal nha-modal-xl" role="dialog" aria-modal="true" aria-labelledby="bs-x-title">
            <div class="nha-modal-hdr">
                <h3 class="nha-modal-title" id="bs-x-title">Balance Sheet</h3>
                <button type="button" class="nha-modal-close" id="bs-x-close" aria-label="Close">&times;</button>
            </div>
            <div class="nha-modal-body">
                <div class="nha-xp-bar">
                    <span class="nha-xp-info" id="bs-x-info"></span>
                    <span class="nha-xp-actions">
                        <button type="button" class="nha-btn nha-btn-outline" id="bs-x-print" disabled>Print</button>
                        <button type="button" class="nha-btn nha-btn-primary" id="bs-x-download" disabled>Download</button>
                    </span>
                </div>
                <div class="nha-xp-stage">
                    <div class="nha-xp-msg" id="bs-x-msg">Loading preview&hellip;</div>
                    <iframe class="nha-xp-frame" id="bs-x-frame" title="Balance Sheet PDF preview" hidden></iframe>
                    <div class="nha-xp-sheet" id="bs-x-sheet" hidden></div>
                </div>
                <div class="nha-xp-err" id="bs-x-err" role="alert" hidden></div>
            </div>
        </div>
    </div>

    <div id="bs-sample" class="nha-fs-alert nha-fs-alert-warn no-print" style="display:none;">
        <strong>Sample data.</strong> These figures are made up to show the layout. They are not from the General Ledger.
    </div>

    <!-- Error banner -->
    <div id="bs-error" class="nha-error" style="display:none;">
        <svg fill="none" viewBox="0 0 24 24" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/></svg>
        <span id="bs-error-msg">Failed to load data.</span>
    </div>

    <!-- Verify banner (shown only when opened from the Print History page with ?verifyLog=ID): compares the live
         figures against the snapshot saved when this copy was printed, and reports whether anything changed since. -->
    <div id="bs-verify" class="no-print" style="display:none;"></div>

    <!-- ── FILTERS ────────────────────────────────────────── -->
    <div class="nha-filters no-print" style="display:flex; align-items:flex-end; gap:12px;">
        <div class="nha-filter-row" style="flex:1;">
            <div class="nha-filter-group">
                <label class="nha-filter-label" for="bs-filter-fy">Fiscal Year</label>
                <select id="bs-filter-fy" class="nha-filter-select"></select>
            </div>
            <div class="nha-filter-group">
                <label class="nha-filter-label" for="bs-filter-book">Book</label>
                <select id="bs-filter-book" class="nha-filter-select">
                    <option value="">All Books</option>
                </select>
            </div>
            <div class="nha-filter-group">
                <label class="nha-filter-label">Period Covered</label>
                <div style="display:flex; gap:8px; align-items:center;">
                    <input type="date" id="bs-filter-period-from" class="nha-filter-select" style="flex:1;">
                    <span style="color:#999;">−</span>
                    <input type="date" id="bs-filter-period-to" class="nha-filter-select" style="flex:1;">
                </div>
            </div>
            <div class="nha-filter-group">
                <label class="nha-filter-label" for="bs-filter-view">View</label>
                <select id="bs-filter-view" class="nha-filter-select">
                    <option value="consolidated" selected>Consolidated</option>
                    <option value="detailed">Detailed</option>
                    <option value="condensed">Condensed</option>
                </select>
            </div>
            <!-- kept for JS (balanced/difference status) but no longer shown -->
            <span id="bs-status-group" style="display:none;"><span id="bs-badge" class="nha-bdg nha-bdg-gray">—</span></span>
        </div>
        <button id="bs-print-alt" type="button" class="nha-btn-hdr" title="Print or export the Balance Sheet" style="white-space:nowrap;">
            <svg width="13" height="13" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M6 9V2h12v7M6 18H4a2 2 0 01-2-2v-5a2 2 0 012-2h16a2 2 0 012 2v5a2 2 0 01-2 2h-2M6 14h12v8H6v-8z"/></svg>
            Print
        </button>
        <button id="bs-clear" type="button" class="nha-btn-hdr nha-btn-outline" title="Reset the filters to their defaults" style="white-space:nowrap;">
            Clear
        </button>
    </div>

    <div id="bs-diff" class="nha-fs-alert nha-fs-alert-danger no-print" style="display:none;"></div>
    <p id="bs-filter-note" class="nha-fs-hint no-print" style="display:none;"></p>

    <!-- ── REPORT TITLE (shown only on print) ────────────── -->
    <div class="nha-fs-lh nha-fs-print-only" style="display:none;">
        <table><tr>
            <td class="nha-fs-lh-l">
                <img src="/_shared/images/letterhead/nha-logo.png" alt="NHA" class="nha-fs-lh-logo">
            </td>
            <td class="nha-fs-title nha-fs-lh-c">
                <div>NATIONAL HOUSING AUTHORITY</div>
                <div id="bs-title-line2">STATEMENT OF FINANCIAL POSITION</div>
                <div id="bs-title-line3">MAIN OFFICE</div>
                <div class="nha-fs-title-sub"><span id="bs-report-date">—</span></div>
                <div id="bs-title-filter" class="nha-fs-title-sub" style="display:none;"></div>
                <div id="bs-title-peso" class="nha-fs-title-sub" style="display:none;">(In Philippine Peso)</div>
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
                <thead id="bs-thead">
                    <tr>
                        <th>Account Title</th>
                        <th class="text-end" id="bs-th-cur">Current Year</th>
                        <th class="text-end" id="bs-th-prev">Prior Year</th>
                        <th class="text-end">Increase / (Decrease)</th>
                    </tr>
                </thead>
                <tbody id="bs-tbody">
                    <tr><td colspan="4"><div class="nha-loader"><div class="nha-spinner-sm"></div> Loading…</div></td></tr>
                </tbody>
            </table>
        </div>
    </div>

    <!-- ── CERTIFICATION (shown only on print) ───────────── -->
    <div class="nha-fs-cert nha-fs-print-only" style="display:none;">
        <p>I HEREBY CERTIFY that the foregoing Statement of Financial Position is a true and
            complete statement of the assets, liabilities and equity as shown in the books of accounts, prepared and
            presented in conformity with International Public Sector Accounting Standards (IPSAS).</p>
        <!-- Signatory blocks: Certified Correct (Accounting) · Approved by (Financial Services) · Approved by (General Manager) -->
        <table class="nha-fs-sigs" style="width:100%;margin-top:18px;">
            <tr>
                <td style="width:50%;vertical-align:top;padding:4px 10px 28px;">
                    <div style="font-weight:700;margin-bottom:40px;">Certified Correct:</div>
                    <div style="font-weight:700;text-transform:uppercase;border-top:1px solid #000;padding-top:3px;display:inline-block;min-width:220px;">&nbsp;</div>
                    <div>Officer-In-Charge, Accounting Department</div>
                </td>
                <td style="width:50%;vertical-align:top;padding:4px 10px 28px;">
                    <div style="font-weight:700;margin-bottom:40px;">Approved by:</div>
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

</div><!-- /#bs-root -->

<script src="https://cdnjs.cloudflare.com/ajax/libs/exceljs/4.4.0/exceljs.min.js"></script>
<script>
/* ══════════════════════════════════════════════════════════════
   BALANCE SHEET   prefix: bs_
═══════════════════════════════════════════════════════════════ */

const BS_BASE     = <?= json_encode($_bs_api) ?>;
const BS_API      = BS_BASE + '/balance_sheet';
const BS_CONS_API = BS_BASE + '/balance_sheet/consolidated';
const BS_FY_API   = BS_BASE + '/fiscal_year/all';
const BS_BOOK_API = BS_BASE + '/books/all';
const BS_FILTERS_API = BS_BASE + '/balance_sheet/filters';
let bs_books = [];        // [{book_id, name}] — labels the report title
let bs_useSample = false; // sample-data preview, toggled from the console (see bs_bindEvents)
let bs_loadSeq = 0;       // only the latest bs_load() renders (ticking several boxes fires several loads)
let bs_periodTimer = null; // debounce timer for the Period Covered date inputs

const $bs = id => document.getElementById(id);

function bs_authFetch(url, opts = {}) {
    const headers = { ...(opts.headers || {}) };
    const t = window.ew && window.ew.API_JWT_TOKEN;
    if (t) headers['X-Authorization'] = 'Bearer ' + t;
    return fetch(url, { credentials: 'same-origin', ...opts, headers });
}

const BS_LOG_API = BS_BASE + '/balance-sheet/print-log';

async function bs_boot() {
    await Promise.all([bs_loadFiscalYears(), bs_loadBooks()]);
    bs_bindEvents();
    bs_applyUrlFilters();     // verify mode (opened from Print History) seeds the filters from the URL
    await bs_load();
    bs_maybeVerify();         // …then, if ?verifyLog=ID, compare the live figures against the printed snapshot
}
if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', bs_boot);
else bs_boot();

/* Reset the filters to their defaults: current (or latest) fiscal year, All Books, no Period, Consolidated. */
function bs_clearFilters() {
    const fy = $bs('bs-filter-fy');
    const now = String(new Date().getFullYear());
    const hasNow = [...fy.options].some(o => o.value === now);
    fy.value = hasNow ? now : (fy.options[0]?.value ?? now);
    $bs('bs-filter-book').value = '';
    $bs('bs-filter-period-from').value = '';
    $bs('bs-filter-period-to').value = '';
    $bs('bs-filter-view').value = 'consolidated';
    bs_syncBookFilter();
    bs_load();
}

function bs_bindEvents() {
    $bs('bs-refresh')?.addEventListener('click', bs_load);
    $bs('bs-filter-fy')?.addEventListener('change', bs_load);
    $bs('bs-filter-book')?.addEventListener('change', bs_load);
    $bs('bs-filter-view')?.addEventListener('change', () => { bs_syncBookFilter(); bs_load(); });
    bs_syncBookFilter();

    // Period Covered: a change on either date reloads (debounced)
    const bs_periodChanged = () => { clearTimeout(bs_periodTimer); bs_periodTimer = setTimeout(bs_load, 350); };
    $bs('bs-filter-period-from')?.addEventListener('change', bs_periodChanged);
    $bs('bs-filter-period-to')?.addEventListener('change', bs_periodChanged);

    // Clear: reset every filter to its default, then reload.
    $bs('bs-clear')?.addEventListener('click', bs_clearFilters);

    // Print / Export: the header button's menu (PDF | Excel) → the preview modal.
    // The filter-row Print button opens the same menu.
    $bs('bs-export')?.addEventListener('click', e => { e.stopPropagation(); bs_toggleMenu($bs('bs-export-menu').style.display === 'none'); });
    $bs('bs-print-alt')?.addEventListener('click', e => { e.stopPropagation(); bs_toggleMenu($bs('bs-export-menu').style.display === 'none'); });
    $bs('bs-export-menu')?.addEventListener('click', e => {
        e.stopPropagation();
        const item = e.target.closest('.nha-pop-item');
        if (!item) return;
        bs_toggleMenu(false);
        bs_openExport(item.dataset.format);
    });
    document.addEventListener('click', () => bs_toggleMenu(false));
    window.addEventListener('scroll', () => bs_toggleMenu(false), true);
    window.addEventListener('resize', () => bs_toggleMenu(false));
    $bs('bs-x-close')?.addEventListener('click', bs_closeExport);
    $bs('bs-overlay')?.addEventListener('click', e => { if (e.target === $bs('bs-overlay')) bs_closeExport(); });
    $bs('bs-x-print')?.addEventListener('click', bs_printPdf);
    $bs('bs-x-download')?.addEventListener('click', bs_downloadFile);
    document.addEventListener('keydown', e => {
        if (e.key === 'Escape' && $bs('bs-overlay').classList.contains('open')) { e.preventDefault(); bs_closeExport(); }
    });

    /* Sample preview has no button: type `balance_sheet = true` in the browser console to show
       made-up figures, `balance_sheet = false` to go back to live data. */
    Object.defineProperty(window, 'balance_sheet', {
        configurable: true,
        get: () => bs_useSample,
        set: v => {
            bs_useSample = !!v;
            $bs('bs-sample').style.display = bs_useSample ? 'block' : 'none';
            bs_load();
        },
    });
}

/* Consolidated lays every book out as its own column, so picking one Book to filter down to
   doesn't apply — grey the control out instead of pretending it still does something. */
function bs_syncBookFilter() {
    const isConsolidated = $bs('bs-filter-view').value === 'consolidated';
    const sel = $bs('bs-filter-book');
    sel.disabled = isConsolidated;
    sel.closest('.nha-filter-group').style.opacity = isConsolidated ? 0.5 : 1;
}

/* A balance sheet is "as of" one year-end, so there is no "All Years" option: default to the
   current year when it exists, otherwise the latest fiscal year on file. */
async function bs_loadFiscalYears() {
    const sel = $bs('bs-filter-fy');
    let years = [];
    try {
        const res  = await bs_authFetch(BS_FY_API);
        if (!res.ok) throw new Error('HTTP ' + res.status);
        const json = await res.json();
        if (!json.success) throw new Error(json.message || 'Failed to load fiscal years.');
        years = (json.data ?? []).map(r => Number(r.fiscal_yr)).filter(Boolean);
    } catch (e) {
        bs_showError('Fiscal years: ' + e.message);
    }
    const now = new Date().getFullYear();
    if (!years.length) years = [now];
    years = [...new Set(years)].sort((a, b) => b - a);
    sel.innerHTML = years.map(y => `<option value="${y}">${y}</option>`).join('');
    sel.value = String(years.includes(now) ? now : years[0]);
}

async function bs_loadBooks() {
    const sel = $bs('bs-filter-book');
    try {
        const res  = await bs_authFetch(BS_BOOK_API);
        if (!res.ok) throw new Error('HTTP ' + res.status);
        const json = await res.json();
        if (!json.success) throw new Error(json.message || 'Failed to load books.');
        bs_books = json.data ?? [];
        sel.innerHTML = '<option value="">All Books</option>' +
            bs_books.map(r => `<option value="${bs_esc(r.book_id)}">${bs_esc(r.name)}</option>`).join('');
    } catch (e) {
        bs_showError('Books: ' + e.message);
    }
}

/* The filter line under the table title and in the PDF / Excel title block, e.g.
   "Period: 01/01/2026 – 03/31/2026" — from the Period Covered inputs. */
function bs_filterText(d) {
    const from = $bs('bs-filter-period-from')?.value;
    const to   = $bs('bs-filter-period-to')?.value;
    if (!from && !to) return '';
    const fmt = s => s ? new Date(s + 'T00:00:00').toLocaleDateString('en-PH', { year: 'numeric', month: '2-digit', day: '2-digit' }) : '…';
    return 'Period: ' + fmt(from) + ' – ' + fmt(to);
}

/* Shows / hides the filter note and the title's filter line for the data just rendered. */
function bs_renderFilterNote(d) {
    const text = bs_filterText(d);
    const note = $bs('bs-filter-note'), line = $bs('bs-title-filter');
    line.textContent = text;
    line.style.display = text ? 'block' : 'none';
    note.textContent = text ? 'Filtered by ' + text + '.' : '';
    note.style.display = text ? 'block' : 'none';
}

/* Balanced → green "Balanced"; otherwise red "Difference" + the difference box. While a GL Account
   filter is on, the Status group is hidden (bs_renderFilterNote) and no difference box is shown. */
function bs_setBadge(d) {
    const badge = $bs('bs-badge'), diff = $bs('bs-diff');
    if (d.balanced) {
        badge.className = 'nha-bdg nha-bdg-green';
        badge.textContent = 'Balanced';
    } else {
        // Difference chip + banner hidden on request — show nothing when out of balance.
        badge.className = 'nha-bdg nha-bdg-gray';
        badge.textContent = '—';
        diff.style.display = 'none';
    }
}

/* ── Load ──────────────────────────────────────────────────── */
async function bs_load() {
    const my = ++bs_loadSeq;
    window.PagePreloader?.show();
    bs_hideError();
    const fy   = $bs('bs-filter-fy').value;
    const book = $bs('bs-filter-book').value;
    const view = $bs('bs-filter-view').value || 'consolidated';
    const periodFrom = $bs('bs-filter-period-from').value;
    const periodTo   = $bs('bs-filter-period-to').value;
    const addFilters = params => {
        if (periodFrom) params.set('period_from', periodFrom);
        if (periodTo)   params.set('period_to', periodTo);
    };
    try {
        if (view === 'consolidated') {
            let data;
            if (bs_useSample) {
                data = bs_sampleConsolidatedData(Number(fy) || new Date().getFullYear());
            } else {
                const params = new URLSearchParams();
                if (fy) params.set('fiscal_yr', fy);
                addFilters(params);
                const res  = await bs_authFetch(`${BS_CONS_API}?${params}`);
                if (!res.ok) throw new Error('HTTP ' + res.status);
                const json = await res.json();
                if (my !== bs_loadSeq) return;               // a newer load has started
                if (!json.success) throw new Error(json.message || 'Failed to load the Consolidated Statement of Financial Position.');
                data = json.data;
            }
            bs_renderTitle(data.fiscal_yr, null, 'consolidated');
            bs_renderConsolidated(data);
            bs_renderFilterNote(data);
        } else {
            let data;
            if (bs_useSample) {
                data = bs_applyViewMode(bs_sampleData(Number(fy) || new Date().getFullYear()), view);
            } else {
                const params = new URLSearchParams();
                if (fy) params.set('fiscal_yr', fy);
                if (book) params.set('book_id', book);
                params.set('view_mode', view);
                addFilters(params);
                const res  = await bs_authFetch(`${BS_API}?${params}`);
                if (!res.ok) throw new Error('HTTP ' + res.status);
                const json = await res.json();
                if (my !== bs_loadSeq) return;               // a newer load has started
                if (!json.success) throw new Error(json.message || 'Failed to load the Balance Sheet.');
                data = json.data;
            }
            bs_renderTitle(data.fiscal_yr, book, view);
            bs_renderSingleThead();
            bs_render(data);
            bs_renderFilterNote(data);
        }
    } catch (e) {
        if (my !== bs_loadSeq) return;
        bs_renderFilterNote(null);
        if (view === 'consolidated') bs_renderConsolidated(null, Number(fy) || new Date().getFullYear());
        else { bs_renderSingleThead(); bs_render(null, Number(fy) || new Date().getFullYear()); }
        bs_showError('Could not load data: ' + e.message);
    } finally {
        if (my === bs_loadSeq) window.PagePreloader?.hide();
    }
}

/* An account row's title as a link to that account's General Ledger, on this page's Fiscal year / Book
   (general-ledger-page.php reads these parameters). Computed rows (Net Value-…) have no account_code: plain text. */
function bs_accountTitleHtml(title, code, bookId) {
    if (!code || bs_useSample) return bs_esc(title);
    const p = new URLSearchParams({ account_code: code, account_title: title || '' });
    const fy = $bs('bs-filter-fy').value;
    if (fy) p.set('fiscal_yr', fy);
    if (bookId) p.set('book_id', bookId);
    return `<a href="${bs_esc('GeneralLedgerPage?' + p)}" title="Open this account's General Ledger" style="color:inherit;text-decoration:underline dotted;">${bs_esc(title)}</a>`;
}

function bs_renderTitle(fiscalYr, bookId, view) {
    const fy = Number(fiscalYr);
    const d = new Date(fy, 11, 31);
    const dateText = d.toLocaleDateString('en-PH', { month: 'long', day: 'numeric', year: 'numeric' });
    const line2 = $bs('bs-title-line2'), line3 = $bs('bs-title-line3'), peso = $bs('bs-title-peso');
    if (view === 'consolidated') {
        line2.innerHTML = 'Consolidated STATEMENTS OF FINANCIAL POSITION';
        line3.style.display = 'none';
        peso.style.display = 'block';
        $bs('bs-report-date').textContent = 'As at ' + dateText;
    } else {
        // COA format: "<Detailed|Condensed> STATEMENTS OF FINANCIAL POSITION" / "As at December 31, <fy> and <fy-1>" / "(In Philippine Peso)"
        const prefix = view === 'detailed' ? 'Detailed ' : (view === 'condensed' ? 'Condensed ' : '');
        line2.textContent = prefix + 'STATEMENTS OF FINANCIAL POSITION';
        line3.style.display = 'none';
        peso.style.display = 'block';
        $bs('bs-report-date').textContent = 'As at December 31, ' + fy + ' and ' + (fy - 1);
    }
}

/* The single-entity table always has the same 5 columns, so just restore them — rebuilt because
   bs_renderConsolidated() replaces the whole <thead> with one column per book. */
function bs_renderSingleThead() {
    $bs('bs-thead').innerHTML = `<tr>
        <th>Account Title</th>
        <th class="text-end" id="bs-th-cur">Current Year</th>
        <th class="text-end" id="bs-th-prev">Prior Year</th>
        <th class="text-end">INCREASE (DECREASE)</th>
    </tr>`;
}

/* ── Consolidated table (multi-entity: one column per fims.books entity + TOTAL) ──────────── */
function bs_renderConsolidated(d, fallbackFy) {
    const tbody = $bs('bs-tbody');
    const badge = $bs('bs-badge'), diff = $bs('bs-diff');
    diff.style.display = 'none';

    // Main Office and CISFA are shown as ONE column (CISFA folds into Main Office); the TOTAL column is
    // unaffected since it already sums every book. mergeMap: source book_id → the column it folds into.
    let books = d ? d.books.slice() : [];
    const mergeMap = {};
    const main  = books.find(b => /main office/i.test(b.name || ''));
    const cisfa = books.find(b => /cisfa/i.test(b.name || ''));
    if (main && cisfa) {
        mergeMap[cisfa.book_id] = main.book_id;
        books = books.filter(b => b.book_id !== cisfa.book_id)
                     .map(b => b.book_id === main.book_id ? { ...b, name: main.name + ' / ' + cisfa.name } : b);
    }
    // A display column's value = its own book plus any book folded into it.
    const colValue = (byBook, bookId) => {
        let v = Number(byBook?.[bookId] ?? 0);
        for (const src in mergeMap) if (String(mergeMap[src]) === String(bookId)) v += Number(byBook?.[src] ?? 0);
        return v;
    };

    const colCount = 1 + books.length + 1; // Account Title, one per (display) book, TOTAL

    $bs('bs-thead').innerHTML = `<tr>
        <th>Accounts</th>
        ${books.map(b => `<th class="text-end">${bs_esc(b.name)}</th>`).join('')}
        <th class="text-end">TOTAL</th>
    </tr>`;

    if (!d || !d.sections || !d.sections.length) {
        tbody.innerHTML = `<tr><td colspan="${colCount}"><div class="nha-empty nha-empty-sm"><span class="nha-empty-title">Nothing posted yet for this fiscal year.</span></div></td></tr>`;
        badge.className = 'nha-bdg nha-bdg-gray';
        badge.textContent = '—';
        return;
    }

    const html = [];
    const amounts = byBook => books.map(b => `<td class="text-end nha-mono fims-report-table-num">${bs_peso(colValue(byBook, b.book_id))}</td>`).join('');
    const row = (cls, title, byBook, total, code) => {
        const isAccount = cls === 'fims-report-table-row';
        const netValue = isAccount && /^Net Value-/.test(String(title || ''));
        const contra = isAccount && !netValue && /^(Accumulated Depreciation|Allowance for Impairment)/i.test(String(title || ''));
        const extra = contra ? ' fims-report-table-contra-row' : (netValue ? ' fims-report-table-netvalue-row' : '');
        const label = isAccount && !netValue && Number(total) ? bs_accountTitleHtml(title, code, '') : bs_esc(title);
        return `<tr class="${cls}${extra}"><td>${label}</td>${amounts(byBook)}<td class="text-end nha-mono fims-report-table-num">${bs_peso(total)}</td></tr>`;
    };
    const grand = (title, byBook, total) =>
        `<tr class="fims-report-table-grand-row"><td>${bs_esc(title)}</td>${amounts(byBook)}<td class="text-end nha-mono fims-report-table-num">${bs_peso(total)}</td></tr>`;

    d.sections.forEach(s => {
        html.push(`<tr class="fims-report-table-major-row"><td colspan="${colCount}">${bs_esc(s.label)}</td></tr>`);
        s.groups.forEach(g => {
            html.push(row('fims-report-table-group-row', g.group_title, g.by_book, g.total));
            g.subgroups.forEach(sg => {
                if (sg.group_title) html.push(row('fims-report-table-subgroup-row', sg.group_title, sg.by_book, sg.total));
                sg.accounts.forEach(a => html.push(row('fims-report-table-row', a.account_title, a.by_book, a.total, a.account_code)));
            });
        });
        if (s.key === 'equity' && (d.net_surplus_deficit.total || Object.values(d.net_surplus_deficit.by_book).some(v => v))) {
            html.push(row('fims-report-table-row', 'Net Surplus / (Deficit), not yet closed', d.net_surplus_deficit.by_book, d.net_surplus_deficit.total));
        }
        html.push(row('fims-report-table-subtotal-row', 'Total ' + s.label, s.subtotal_by_book, s.subtotal_total));

        if (s.key === 'non_current_assets')      html.push(grand('Total Assets', d.totals.total_assets_by_book, d.totals.total_assets));
        if (s.key === 'non_current_liabilities') html.push(grand('Total Liabilities', d.totals.total_liabilities_by_book, d.totals.total_liabilities));
        if (s.key === 'equity') {
            const combined = {};
            books.forEach(b => { combined[b.book_id] = colValue(d.totals.total_liabilities_by_book, b.book_id) + colValue(d.totals.total_equity_by_book, b.book_id); });
            html.push(grand('Total Liabilities and Net Assets / Equity', combined, d.totals.total_liabilities_and_equity));
        }
    });
    tbody.innerHTML = html.join('');

    bs_setBadge(d);
}

/* ── Table ─────────────────────────────────────────────────── */
function bs_render(d, fallbackFy) {
    const tbody = $bs('bs-tbody');
    const fy    = d ? d.fiscal_yr : fallbackFy;

    // Condensed carries a "Notes" column (COA format), inserted after Account Title → 5 columns; detailed has 4.
    const isCondensed = d && d.view_mode === 'condensed';
    const nCols = isCondensed ? 5 : 4;
    $bs('bs-thead').innerHTML = `<tr>
        <th>Account Title</th>
        ${isCondensed ? '<th class="text-center">Notes</th>' : ''}
        <th class="text-end" id="bs-th-cur">${d ? fy : 'Current Year'}</th>
        <th class="text-end" id="bs-th-prev">${d ? (fy - 1) : 'Prior Year'}</th>
        <th class="text-end">INCREASE (DECREASE)</th>
    </tr>`;

    const badge = $bs('bs-badge'), diff = $bs('bs-diff');
    diff.style.display = 'none';

    // "condensed" deliberately comes back with every account stripped, so presence of a
    // section is enough here — groups.length alone would wrongly read as empty in that mode.
    const hasData = d && d.sections && d.sections.length > 0;
    if (!d || !hasData) {
        tbody.innerHTML = `<tr><td colspan="${nCols}"><div class="nha-empty nha-empty-sm"><span class="nha-empty-title">Nothing posted yet for this fiscal year.</span></div></td></tr>`;
        badge.className = 'nha-bdg nha-bdg-gray';
        badge.textContent = '—';
        return;
    }

    const html = [];
    // The Notes cell (condensed only) sits between the title and the amounts; empty on non-group rows.
    const noteCell = note => isCondensed ? `<td class="text-center fims-report-table-note">${bs_esc(note || '')}</td>` : '';
    const amounts = (cur, prev) => `
        <td class="text-end nha-mono fims-report-table-num">${bs_peso(cur)}</td>
        <td class="text-end nha-mono fims-report-table-num">${bs_peso(prev)}</td>
        <td class="text-end nha-mono fims-report-table-num">${bs_peso(cur - prev)}</td>`;
    const row = (cls, title, cur, prev, code, note) => {
        const isAccount = cls === 'fims-report-table-row';
        const netValue = isAccount && /^Net Value-/.test(String(title || ''));
        const contra = isAccount && !netValue && /^(Accumulated Depreciation|Allowance for Impairment)/i.test(String(title || ''));
        const extra = contra ? ' fims-report-table-contra-row' : (netValue ? ' fims-report-table-netvalue-row' : '');
        const label = isAccount && !netValue && (Number(cur) || Number(prev)) ? bs_accountTitleHtml(title, code, d.book_id) : bs_esc(title);
        return `<tr class="${cls}${extra}"><td>${label}</td>${noteCell(note)}${amounts(cur, prev)}</tr>`;
    };
    const grand = (title, cur, prev) =>
        `<tr class="fims-report-table-grand-row"><td>${bs_esc(title)}</td>${noteCell('')}${amounts(cur, prev)}</tr>`;
    // COA hierarchy: a top-level band (ASSETS / LIABILITIES / NET ASSETS / EQUITY), with each
    // Current / Non-Current split as a bold sub-section header (no amounts) beneath it.
    const band   = label => `<tr class="fims-report-table-major-row"><td colspan="${nCols}">${bs_esc(label)}</td></tr>`;
    const subhdr = label => `<tr class="fims-report-table-subgroup-row"><td>${bs_esc(label)}</td>${noteCell('')}<td></td><td></td><td></td></tr>`;

    // In Condensed the groups ARE the leaf line items (COA shows them title-case, normal weight, like
    // account rows under "Current Assets"); in Detailed a group is a bold header above its accounts.
    const groupCls = isCondensed ? 'fims-report-table-row' : 'fims-report-table-group-row';

    const t = d.totals;
    const bySect = {};
    d.sections.forEach(s => { bySect[s.key] = s; });

    // Each Current/Non-Current section: its sub-header, its groups (and subgroups/accounts in Detailed), then its total.
    const emitSection = key => {
        const s = bySect[key];
        if (!s) return;
        html.push(subhdr(s.label));
        s.groups.forEach(g => {
            html.push(row(groupCls, g.group_title, g.balance, g.prev_balance, null, g.note));
            g.subgroups.forEach(sg => {
                if (sg.group_title) html.push(row('fims-report-table-subgroup-row', sg.group_title, sg.balance, sg.prev_balance));
                sg.accounts.forEach(a => html.push(row('fims-report-table-row', a.account_title, a.balance, a.prev_balance, a.account_code)));
            });
        });
        html.push(row('fims-report-table-subtotal-row', 'Total ' + s.label, s.subtotal, s.prev_subtotal));
    };

    // ── ASSETS ──
    html.push(band('ASSETS'));
    emitSection('current_assets');
    emitSection('non_current_assets');
    html.push(grand('Total Assets', t.total_assets, t.prev_total_assets));

    // ── LIABILITIES ──
    html.push(band('LIABILITIES'));
    emitSection('current_liabilities');
    emitSection('non_current_liabilities');
    html.push(grand('Total Liabilities', t.total_liabilities, t.prev_total_liabilities));

    // Net Assets = Total Assets − Total Liabilities (equals total equity, since Assets = Liabilities + Equity).
    html.push(row('fims-report-table-subtotal-row', 'Net Assets (Total Assets less Total Liabilities)',
        t.total_assets - t.total_liabilities, t.prev_total_assets - t.prev_total_liabilities));

    // ── NET ASSETS / EQUITY ──
    html.push(band('NET ASSETS / EQUITY'));
    const eq = bySect['equity'];
    if (eq) {
        eq.groups.forEach(g => {
            html.push(row(groupCls, g.group_title, g.balance, g.prev_balance, null, g.note));
            g.subgroups.forEach(sg => {
                if (sg.group_title) html.push(row('fims-report-table-subgroup-row', sg.group_title, sg.balance, sg.prev_balance));
                sg.accounts.forEach(a => html.push(row('fims-report-table-row', a.account_title, a.balance, a.prev_balance, a.account_code)));
            });
        });
    }
    if (d.net_surplus_deficit.balance || d.net_surplus_deficit.prev_balance) {
        html.push(row('fims-report-table-row', 'Net Surplus / (Deficit), not yet closed', d.net_surplus_deficit.balance, d.net_surplus_deficit.prev_balance));
    }
    html.push(grand('Total Net Assets / Equity', t.total_equity, t.prev_total_equity));

    tbody.innerHTML = html.join('');

    bs_setBadge(d);
}

/* Mirrors BalanceSheetService::build()'s view-mode stripping, client-side, so "Preview sample
   data" reflects the View toggle too instead of always showing the fully detailed sample.
   Condensed keeps the groups (COA format: group totals + a Notes column), dropping only the
   subgroups/accounts under them. */
function bs_applyViewMode(data, view) {
    data.view_mode = view;
    data.sections.forEach(s => {
        if (view !== 'detailed') s.groups.forEach(g => { g.subgroups = []; });
    });
    return data;
}

/* Mirrors BalanceSheetService::withNetValueRows() — inserts a computed "Net Value-{title}" row
   right after any contra account (Accumulated Depreciation / Allowance for Impairment), for both
   sample builders below. */
function bs_withNetValue(accounts, balanceOf, addBalances, makeRow) {
    const out = [];
    let prev = null;
    accounts.forEach(a => {
        out.push(a);
        if (prev && /^(Accumulated Depreciation|Allowance for Impairment)/i.test(String(a.account_title || ''))) {
            out.push(makeRow('Net Value-' + prev.account_title, addBalances(balanceOf(prev), balanceOf(a))));
        }
        prev = a;
    });
    return out;
}

/* ── Sample figures for the Consolidated view (layout preview only; same shape as GET
   /balance_sheet/consolidated) — reuses bs_sampleData()'s single-entity figures as "Main Office"
   and makes up small CISFA/NGC/MPLC figures so the multi-column layout has something to show. */
function bs_sampleConsolidatedData(fy) {
    const books = [
        { book_id: 1, name: 'Main Office' },
        { book_id: 2, name: 'CISFA' },
        { book_id: 3, name: 'NGC' },
        { book_id: 4, name: 'MPLC / PPMO' },
    ];
    const factor = { 1: 1, 2: 0.03, 3: 0.025, 4: 0.005 };
    const byBook = v => Object.fromEntries(books.map(b => [b.book_id, Math.round(v * factor[b.book_id])]));

    const base = bs_sampleData(fy);
    const pivotAccount = a => {
        const by_book = byBook(a.balance);
        return { account_code: a.account_code, account_title: a.account_title, by_book, total: Object.values(by_book).reduce((t, v) => t + v, 0) };
    };
    const sections = base.sections.map(s => ({
        key: s.key, label: s.label, type: s.type,
        groups: s.groups.map(g => {
            const subgroups = g.subgroups.map(sg => {
                const accounts = sg.accounts.map(pivotAccount);
                const sgByBook = byBook(sg.balance);
                return { group_code: sg.group_code, group_title: sg.group_title, accounts, by_book: sgByBook, total: Object.values(sgByBook).reduce((t, v) => t + v, 0) };
            });
            const gByBook = byBook(g.balance);
            return { group_code: g.group_code, group_title: g.group_title, subgroups, by_book: gByBook, total: Object.values(gByBook).reduce((t, v) => t + v, 0) };
        }),
        subtotal_by_book: byBook(s.subtotal), subtotal_total: Object.values(byBook(s.subtotal)).reduce((t, v) => t + v, 0),
    }));

    const surplusByBook = byBook(base.net_surplus_deficit.balance);
    const sumByType = type => {
        const out = Object.fromEntries(books.map(b => [b.book_id, 0]));
        sections.filter(s => s.type === type).forEach(s => books.forEach(b => { out[b.book_id] += s.subtotal_by_book[b.book_id]; }));
        return out;
    };
    const total = byBookObj => Object.values(byBookObj).reduce((t, v) => t + v, 0);
    const assetsByBook = sumByType('asset'), liabByBook = sumByType('liability'), equityByBook = sumByType('equity');
    const assets = total(assetsByBook), liab = total(liabByBook), equity = total(equityByBook);

    return {
        fiscal_yr: fy, books, sections,
        net_surplus_deficit: { by_book: surplusByBook, total: total(surplusByBook) },
        totals: {
            total_assets: assets, total_liabilities: liab, total_equity: equity, total_liabilities_and_equity: liab + equity,
            total_assets_by_book: assetsByBook, total_liabilities_by_book: liabByBook, total_equity_by_book: equityByBook,
        },
        balanced: Math.abs(assets - (liab + equity)) < 0.005, difference: assets - (liab + equity),
    };
}

/* ── Sample figures (layout preview only; same shape as GET /balance_sheet) ── */
function bs_sampleData(fy) {
    const balanceOf   = a => ({ balance: a.balance, prev_balance: a.prev_balance });
    const addBalances = (a, b) => ({ balance: a.balance + b.balance, prev_balance: a.prev_balance + b.prev_balance });
    const makeRow     = (title, bal) => ({ account_code: '', account_title: title, balance: bal.balance, prev_balance: bal.prev_balance });

    const acct = (code, title, b, p) => ({ account_code: code, account_title: title, balance: b, prev_balance: p });
    const sub  = (code, title, accts) => {
        accts = bs_withNetValue(accts, balanceOf, addBalances, makeRow);
        return {
            group_code: code, group_title: title, accounts: accts,
            balance: accts.filter(a => a.account_code).reduce((s, a) => s + a.balance, 0),
            prev_balance: accts.filter(a => a.account_code).reduce((s, a) => s + a.prev_balance, 0),
        };
    };
    const grp  = (code, title, subs) => ({
        group_code: code, group_title: title, subgroups: subs,
        balance: subs.reduce((s, sg) => s + sg.balance, 0), prev_balance: subs.reduce((s, sg) => s + sg.prev_balance, 0),
    });
    const sec = (key, label, type, groups) => ({
        key, label, type, groups,
        subtotal: groups.reduce((s, g) => s + g.balance, 0), prev_subtotal: groups.reduce((s, g) => s + g.prev_balance, 0),
    });
    const ca  = sec('current_assets', 'Current Assets', 'asset', [
        grp('1-01', 'Cash and Cash Equivalents', [
            sub('1-01-01', 'Cash on Hand', [acct('1-01-01-020', 'Petty Cash', 150000, 120000)]),
            sub('1-01-02', 'Cash in Bank-Local Currency', [acct('1-01-02-040', 'Cash in Bank - Local Currency, Current Account', 48250000, 39100000)]),
        ]),
        grp('1-03', 'Receivables', [
            sub('1-03-01', 'Loans and Receivable Accounts', [
                acct('1-03-01-010', 'Accounts Receivable', 12800000, 14350000),
                acct('1-03-01-012', 'Allowance for Impairment-Accounts Receivable', -500000, -480000),
                acct('1-03-03-010', 'Loans Receivable - Others', 96400000, 101200000),
            ]),
        ]),
        grp('1-04', 'Inventories', [sub('1-04-04', 'Supplies and Materials Inventory', [acct('1-04-04-010', 'Office Supplies Inventory', 1900000, 1650000)])]),
    ]);
    const nca = sec('non_current_assets', 'Non-Current Assets', 'asset', [
        grp('1-06', 'Property, Plant and Equipment', [
            sub('1-06-04', 'Buildings and Other Structures', [
                acct('1-06-04-010', 'Buildings', 210000000, 210000000),
                acct('1-06-04-011', 'Accumulated Depreciation - Buildings', -48500000, -43200000),
            ]),
            sub('1-06-05', 'Machinery and Equipment', [acct('1-06-05-020', 'Office Equipment', 9600000, 8900000)]),
        ]),
    ]);
    const cl  = sec('current_liabilities', 'Current Liabilities', 'liability', [
        grp('2-01', 'Financial Liabilities', [sub('', '', [acct('2-01-01-010', 'Accounts Payable', 18900000, 16400000)])]),
        grp('2-02', 'Inter-Agency Payables', [sub('', '', [acct('2-02-01-010', 'Due to BIR', 2100000, 1850000)])]),
    ]);
    const ncl = sec('non_current_liabilities', 'Non-Current Liabilities', 'liability', [
        grp('2-06', 'Provisions', [sub('', '', [acct('2-06-01-010', 'Leave Benefits Payable', 7400000, 6900000)])]),
    ]);
    const eq  = sec('equity', 'Net Assets / Equity', 'equity', [
        grp('3-01', 'Government Equity', [sub('', '', [acct('3-01-01-010', 'Accumulated Surplus/(Deficit)', 280200000, 306970000)])]),
    ]);
    const surplus = { balance: 22000000, prev_balance: 0 };
    eq.subtotal += surplus.balance; eq.prev_subtotal += surplus.prev_balance;

    const sections = [ca, nca, cl, ncl, eq];
    const sum = (type, f) => sections.filter(s => s.type === type).reduce((t, s) => t + s[f], 0);
    const a = sum('asset', 'subtotal'), l = sum('liability', 'subtotal'), e = sum('equity', 'subtotal');
    return {
        fiscal_yr: fy, prev_year: fy - 1, book_id: null, sections, net_surplus_deficit: surplus,
        totals: {
            total_assets: a, total_liabilities: l, total_equity: e, total_liabilities_and_equity: l + e,
            prev_total_assets: sum('asset', 'prev_subtotal'),
            prev_total_liabilities: sum('liability', 'prev_subtotal'),
            prev_total_equity: sum('equity', 'prev_subtotal'),
        },
        balanced: Math.abs(a - (l + e)) < 0.005, difference: a - (l + e),
    };
}

/* ── Excel export ──────────────────────────────────────────── */
/* Built from the table currently on screen, so it matches whichever View (Consolidated / Detailed / Condensed)
   is showing, including the one-column-per-book layout. Row classes decide the styling; amounts are parsed
   back from the "₱ 1,234.00" / "(₱ 1,234.00)" text into real numbers. */
function bs_parseAmount(text) {
    const t = String(text || '').trim();
    if (!/\d/.test(t)) return null;
    const n = Number(t.replace(/[^0-9.]/g, ''));
    return /^\(/.test(t) ? -n : n;
}

const BS_CERT = 'I HEREBY CERTIFY that the foregoing Statement of Financial Position is a true and complete statement of the assets, liabilities and equity as shown in the books of accounts, prepared and presented in conformity with International Public Sector Accounting Standards (IPSAS).';

/* The table on screen as data — the ONE source the PDF payload, the Excel preview and the Excel workbook are all made from, so
   the three can't disagree. rows[]: { cls (the row's classes), major (a colspan section band), title, values (amounts, null = blank) }. */
function bs_sheetModel() {
    const text = el => el.textContent.trim();
    const head = [...document.querySelectorAll('#bs-thead th')].map(text);
    const notesIdx = head.indexOf('Notes');   // the Condensed sheet's text column, or -1
    const titleLines = [
        { text: 'NATIONAL HOUSING AUTHORITY', bold: true },
        { text: text($bs('bs-title-line2')), bold: true },
    ];
    if ($bs('bs-title-line3').style.display !== 'none') titleLines.push({ text: text($bs('bs-title-line3')), bold: true });
    titleLines.push({ text: text($bs('bs-report-date')), bold: false });
    if ($bs('bs-title-filter').style.display !== 'none') titleLines.push({ text: text($bs('bs-title-filter')), bold: false });
    if ($bs('bs-title-peso').style.display !== 'none') titleLines.push({ text: text($bs('bs-title-peso')), bold: false });

    const rows = [...document.querySelectorAll('#bs-tbody tr')].map(tr => {
        const cells = [...tr.cells];
        // The Notes column (condensed) stays a string; every other column is parsed back to a number.
        const values = cells.slice(1).map((c, i) => (notesIdx !== -1 && i + 1 === notesIdx) ? (text(c) || null) : bs_parseAmount(c.textContent));
        return { cls: tr.className, major: cells.length === 1, title: text(cells[0]), values };
    });
    return { head, nCols: head.length, notesIdx, titleLines: titleLines.filter(l => l.text), rows };
}

/* The row's kind, as the server's BalanceSheetPrintService names it. "group-row" is also inside "subgroup-row", so that is tested first. */
function bs_rowKind(r) {
    if (r.major) return 'major';
    if (/grand-row/.test(r.cls)) return 'grand';
    if (/subtotal-row/.test(r.cls)) return 'subtotal';
    if (/subgroup-row/.test(r.cls)) return 'subgroup';
    if (/group-row/.test(r.cls)) return 'group';
    if (/netvalue-row/.test(r.cls)) return 'netvalue';
    if (/contra-row/.test(r.cls)) return 'contra';
    return 'account';
}

/* ══════════════════════════════════════════════════════════════
   PRINT AUDIT TRAIL  — record each explicit Print / Download, and (verify mode) check a printed
   copy against the live figures. Snapshot = the exact figures on screen; the server hashes them so
   a later edit to a voucher shows up as a difference. Backed by app/routes/balance_sheet_print_log.php.
═══════════════════════════════════════════════════════════════ */

/* The figures on screen as the snapshot the audit trail stores — the SAME model the PDF/Excel use,
   so what is logged is exactly what is printed. { title_lines, columns, rows:[{kind,title,values}] }. */
function bs_snapshot() {
    const m = bs_sheetModel();
    return {
        title_lines: m.titleLines,
        columns: m.head,
        rows: m.rows.map(r => ({ kind: bs_rowKind(r), title: r.title, values: r.values })),
    };
}

/* Record one print / download. Never blocks or breaks the actual print — any failure is swallowed. */
async function bs_recordPrint(action) {
    try {
        if (!bs_hasData()) return;
        const payload = {
            report_type:  'BS',
            report_title: [$bs('bs-title-line2').textContent, $bs('bs-report-date').textContent].filter(Boolean).join(' — '),
            fiscal_year:  $bs('bs-filter-fy').value || null,
            book_id:      $bs('bs-filter-book').value || null,
            view_mode:    $bs('bs-filter-view').value || null,
            period_from:  $bs('bs-filter-period-from').value || null,
            period_to:    $bs('bs-filter-period-to').value || null,
            format:       bs_x.format === 'xlsx' ? 'xlsx' : 'pdf',
            action:       action,
            snapshot:     bs_snapshot(),
        };
        await bs_authFetch(BS_LOG_API, {
            method: 'POST', headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify(payload),
        });
    } catch (e) { /* audit logging must never interrupt printing */ }
}

/* Verify mode: the Print History page links here with ?verifyLog=ID plus the filters that copy was
   printed with, so the same figures re-render before we compare. */
function bs_verifyParams() { return new URLSearchParams(window.location.search); }

function bs_applyUrlFilters() {
    const p = bs_verifyParams();
    if (!p.get('verifyLog')) return;
    const set = (id, v) => { const el = $bs(id); if (el && v != null) el.value = v; };
    if (p.get('vmode'))     set('bs-filter-view', p.get('vmode'));   // "vmode" not "view" (PHPMaker reserves ?view=)
    if (p.get('fiscal_yr')) set('bs-filter-fy', p.get('fiscal_yr'));
    if (p.get('book_id'))   set('bs-filter-book', p.get('book_id'));
    set('bs-filter-period-from', p.get('period_from') || '');
    set('bs-filter-period-to',   p.get('period_to') || '');
    bs_syncBookFilter();
}

async function bs_maybeVerify() {
    const id = bs_verifyParams().get('verifyLog');
    if (!id) return;
    if (!bs_hasData()) { bs_showVerify('warn', 'There are no figures for these filters, so this printed copy can’t be compared.'); return; }
    try {
        const res = await bs_authFetch(`${BS_LOG_API}/${encodeURIComponent(id)}/verify`, {
            method: 'POST', headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ snapshot: bs_snapshot() }),
        });
        const json = await res.json();
        if (!json.success) throw new Error(json.message || 'Verification failed.');
        bs_showVerifyResult(json.data);
    } catch (e) {
        bs_showVerify('warn', 'Could not check this printed copy: ' + e.message);
    }
}

function bs_showVerify(kind, html) {
    const el = $bs('bs-verify');
    const style = kind === 'ok'
        ? 'background:#e8f5e9;border:1px solid #66bb6a;color:#1b5e20;'
        : (kind === 'danger' ? 'background:#fdecea;border:1px solid #ef5350;color:#b71c1c;'
                             : 'background:#fff8e1;border:1px solid #ffca28;color:#8a6d00;');
    el.setAttribute('style', style + 'display:block;border-radius:8px;padding:12px 14px;margin:0 0 12px;font-size:13px;line-height:1.5;');
    el.innerHTML = html;
}

function bs_showVerifyResult(d) {
    const who  = d.printed_by_name ? bs_esc(d.printed_by_name) : 'someone';
    const when = d.printed_at ? new Date(String(d.printed_at).replace(' ', 'T')).toLocaleString('en-PH') : 'an earlier date';
    if (d.status === 'unchanged') {
        bs_showVerify('ok', `<strong>✓ Unchanged.</strong> These figures still match the copy printed by ${who} on ${when}.`);
        return;
    }
    const diffs = Array.isArray(d.differences) ? d.differences : [];
    const rows = diffs.map(x =>
        `<tr>
            <td style="padding:3px 8px;border-top:1px solid #f0c0bc;">${bs_esc(x.title)}</td>
            <td style="padding:3px 8px;border-top:1px solid #f0c0bc;">${bs_esc(x.column)}</td>
            <td style="padding:3px 8px;border-top:1px solid #f0c0bc;text-align:right;white-space:nowrap;">${bs_esc(x.printed)}</td>
            <td style="padding:3px 8px;border-top:1px solid #f0c0bc;text-align:right;white-space:nowrap;">${bs_esc(x.current)}</td>
        </tr>`).join('');
    bs_showVerify('danger',
        `<strong>⚠ Figures changed.</strong> The numbers below differ from the copy printed by ${who} on ${when}.`
        + (rows ? `<table style="width:100%;border-collapse:collapse;margin-top:8px;font-size:12px;">
            <thead><tr style="text-align:left;">
                <th style="padding:3px 8px;">Account</th><th style="padding:3px 8px;">Column</th>
                <th style="padding:3px 8px;text-align:right;">Printed</th><th style="padding:3px 8px;text-align:right;">Now</th>
            </tr></thead><tbody>${rows}</tbody></table>` : ''));
}

/* ── Print / Export: menu → preview → Print / Download ─────────────────────────────────────────
   PDF   — the server renders it (POST /print/bs → PrintService 'BS', Dompdf, like the other printed forms) from the table on
           screen; the preview IS that PDF, so Print and Download give exactly what is shown. Landscape when the View has more
           than 4 columns (Consolidated), as the Excel sheet is.
   Excel — built here with ExcelJS from the same model (bs_buildWorkbook); the preview draws that sheet. */
const BS_PRINT_API = BS_BASE + '/print/bs';
const bs_x = { format: 'pdf', seq: 0, file: null, url: null };   // file = { blob, filename } shown in the preview

function bs_toggleMenu(open) {
    const menu = $bs('bs-export-menu'), btn = $bs('bs-print-alt') || $bs('bs-export');
    if (!menu || !btn) return;
    if (!open) { menu.style.display = 'none'; btn.setAttribute('aria-expanded', 'false'); return; }
    menu.style.display = '';
    const r = btn.getBoundingClientRect(), w = menu.offsetWidth || 230, h = menu.offsetHeight || 90;
    menu.style.left = Math.max(8, Math.min(r.right - w, window.innerWidth - w - 8)) + 'px';
    menu.style.top  = (r.bottom + 6 + h > window.innerHeight ? Math.max(8, r.top - h - 6) : r.bottom + 6) + 'px';
    btn.setAttribute('aria-expanded', 'true');
}

/* The file name stem both formats share: Balance-Sheet_<year>_<view> (the server builds the same one for the PDF). */
function bs_fileStem() { return `Balance-Sheet_${$bs('bs-filter-fy').value}_${$bs('bs-filter-view').value}`; }

/* There is a loaded table to export (not loading, not the "nothing posted" message). */
function bs_hasData() {
    return !!document.querySelector('#bs-tbody tr') && !document.querySelector('#bs-tbody .nha-empty') && !document.querySelector('#bs-tbody .nha-loader');
}

/* The signatory blocks printed under the certification (COA Statement of Financial Position):
   Certified Correct (Accounting) · Approved by (Financial Services) · Approved by (General Manager).
   Titles only — the name line is left blank to be signed. */
const BS_SIGNATORIES = [
    { role: 'Certified Correct:', name: '', title: 'Officer-In-Charge, Accounting Department' },
    { role: 'Approved by:',       name: '', title: 'Officer-In-Charge, Financial Services Group' },
    { role: 'Approved by:',       name: '', title: 'General Manager' },
];

/* What the server prints: the table on screen. */
function bs_printPayload() {
    const m = bs_sheetModel();
    const payload = {
        fiscal_yr: $bs('bs-filter-fy').value,
        view: $bs('bs-filter-view').value,
        lines: m.titleLines,
        columns: m.head,
        rows: m.rows.map(r => ({ kind: bs_rowKind(r), title: r.title, values: r.values })),
        signatories: BS_SIGNATORIES,
    };
    // Condensed has a narrow, centered "Notes" text column after the Account Title; tell the PDF so.
    if (m.notesIdx !== -1) {
        payload.aligns  = m.head.map((_, i) => i === 0 ? 'left' : (i === m.notesIdx ? 'center' : 'right'));
        const amtCols = m.nCols - 2;                                  // columns other than Account Title and Notes
        payload.widths = m.head.map((_, i) => i === 0 ? 40 : (i === m.notesIdx ? 8 : (52 / amtCols)));
    }
    return payload;
}

function bs_xState(msg, err) {
    $bs('bs-x-msg').hidden = !msg;
    if (msg) $bs('bs-x-msg').textContent = msg;
    $bs('bs-x-err').hidden = !err;
    if (err) $bs('bs-x-err').textContent = err;
}
function bs_xReady(on) {
    $bs('bs-x-print').disabled = $bs('bs-x-download').disabled = !on;
}
function bs_releaseFile() {
    if (bs_x.url) URL.revokeObjectURL(bs_x.url);
    bs_x.url = null; bs_x.file = null;
}

async function bs_openExport(format) {
    if (!bs_hasData()) { bs_showError('Nothing to export — no postings for this fiscal year.'); return; }
    if (format === 'xlsx' && !window.ExcelJS) { bs_showError('Excel library failed to load. Check your internet connection and reload.'); return; }
    bs_hideError();

    const my = ++bs_x.seq;
    bs_releaseFile();
    bs_x.format = format === 'xlsx' ? 'xlsx' : 'pdf';
    const pdf = bs_x.format === 'pdf';
    const view = $bs('bs-filter-view').selectedOptions?.[0]?.textContent || '';
    $bs('bs-x-title').textContent = 'Balance Sheet — ' + (pdf ? 'PDF' : 'Excel');
    $bs('bs-x-info').textContent = [view, $bs('bs-report-date').textContent].filter(Boolean).join(' · ');
    $bs('bs-x-print').hidden = !pdf;                       // an Excel file is downloaded, not printed
    $bs('bs-x-download').textContent = pdf ? 'Download PDF' : 'Download Excel';
    bs_xReady(false);
    $bs('bs-x-frame').hidden = true; $bs('bs-x-frame').removeAttribute('src');
    $bs('bs-x-sheet').hidden = true;
    bs_xState('Loading preview…', '');
    $bs('bs-overlay').classList.add('open');

    try {
        if (pdf) await bs_loadPdf(my); else await bs_loadExcel(my);
    } catch (e) {
        if (my !== bs_x.seq) return;                       // closed or reopened while loading
        bs_xState('The preview could not be loaded.', e.message);
    }
}

function bs_closeExport() {
    bs_x.seq++;
    $bs('bs-overlay').classList.remove('open');
    $bs('bs-x-frame').hidden = true; $bs('bs-x-frame').removeAttribute('src');
    $bs('bs-x-sheet').innerHTML = '';
    bs_releaseFile();
}

async function bs_loadPdf(my) {
    const res = await bs_authFetch(BS_PRINT_API, {
        method: 'POST', headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify(Object.assign(bs_printPayload(), { format: 'pdf' })),
    });
    let json = null; try { json = await res.json(); } catch (e) { /* not JSON */ }
    if (!res.ok || !json || json.success === false) throw new Error((json && json.message) || ('HTTP ' + res.status));
    if (my !== bs_x.seq) return;

    const bin = atob(json.data), bytes = new Uint8Array(bin.length);
    for (let i = 0; i < bin.length; i++) bytes[i] = bin.charCodeAt(i);
    bs_x.file = { blob: new Blob([bytes], { type: json.mime || 'application/pdf' }), filename: json.filename || (bs_fileStem() + '.pdf') };
    bs_x.url  = URL.createObjectURL(bs_x.file.blob);

    $bs('bs-x-frame').src = bs_x.url + '#toolbar=0&navpanes=0';   // the viewer's own toolbar is hidden: Print / Download are above
    $bs('bs-x-frame').hidden = false;
    bs_xState('', '');
    bs_xReady(true);
}

async function bs_loadExcel(my) {
    const buf = await bs_buildWorkbook().xlsx.writeBuffer();
    if (my !== bs_x.seq) return;
    bs_x.file = { blob: new Blob([buf], { type: 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' }), filename: bs_fileStem() + '.xlsx' };
    $bs('bs-x-sheet').innerHTML = bs_excelPreviewHtml();
    $bs('bs-x-sheet').hidden = false;
    bs_xState('', '');
    bs_xReady(true);
}

/* Print the PDF shown in the preview; if the browser won't print from the frame, open it in a tab (its viewer prints). */
function bs_printPdf() {
    const frame = $bs('bs-x-frame');
    try {
        frame.contentWindow.focus();
        frame.contentWindow.print();
    } catch (e) {
        if (bs_x.url) window.open(bs_x.url, '_blank');
    }
    bs_recordPrint('print');   // audit trail: this is an explicit print
}

function bs_downloadFile() {
    if (!bs_x.file) return;
    const a = document.createElement('a');
    const url = URL.createObjectURL(bs_x.file.blob);
    a.href = url;
    a.download = bs_x.file.filename;
    document.body.appendChild(a);
    a.click();
    a.remove();
    setTimeout(() => URL.revokeObjectURL(url), 1000);
    bs_recordPrint('download');   // audit trail: this is an explicit download (PDF or Excel)
}

/* The Excel preview: the sheet bs_buildWorkbook() writes (same model, same row order and styling rules), drawn as a spreadsheet —
   keep the two in step. Amounts: zero "-", negative in brackets (the workbook's number format). */
function bs_excelPreviewHtml() {
    const m = bs_sheetModel(), n = m.nCols, notesIdx = m.notesIdx;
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
    const merged = (text, style = '') => row(`<td colspan="${n}" style="${style}">${bs_esc(text)}</td>`);
    const blank = () => row('<td></td>'.repeat(n));

    m.titleLines.forEach(l => merged(l.text, 'text-align:center;' + (l.bold ? 'font-weight:700;' : '')));
    blank();
    const hd = 'background:#D9E1F2;font-weight:700;border:1px solid #000;';
    row(m.head.map((h, i) => `<td style="${hd}text-align:${i === 0 ? 'center' : (i === notesIdx ? 'center' : 'right')};">${bs_esc(h)}</td>`).join(''));

    m.rows.forEach(r => {
        if (r.major) { merged(r.title, 'background:#EDEDED;font-weight:700;'); return; }
        const kind = bs_rowKind(r);
        const total = kind === 'subtotal' || kind === 'grand';
        const titleStyle = (kind === 'group' ? 'font-weight:700;' : '')
            + (kind === 'subgroup' || kind === 'account' || kind === 'contra' || kind === 'netvalue' ? 'padding-left:16px;' : '');
        const rowStyle = (kind === 'netvalue' ? 'font-style:italic;' : '')
            + (total ? 'font-weight:700;border-top:1px solid #000;' + (kind === 'grand' ? 'border-bottom:3px double #000;' : '') : '');
        const cellStyle = total ? 'font-weight:700;border-top:1px solid #000;' + (kind === 'grand' ? 'border-bottom:3px double #000;' : '') : '';
        // The Notes column is centered text; amount columns are right-aligned (class "n").
        row(`<td style="${titleStyle}${total ? cellStyle : ''}">${bs_esc(r.title)}</td>`
            + r.values.map((v, vi) => (vi + 1 === notesIdx)
                ? `<td style="text-align:center;${cellStyle}">${num(v)}</td>`
                : `<td class="n" style="${cellStyle}">${num(v)}</td>`).join(''), rowStyle);
    });

    blank();
    merged(BS_CERT, 'height:48px;vertical-align:top;white-space:normal;');
    blank();
    // Signatory blocks: two per row (column A + a right column), a trailing odd block in column A.
    const sLeft = 1, sRight = Math.max(3, n - 1);
    const sigCells = map => { let c = ''; for (let i = 1; i <= n; i++) { const mm = map[i]; c += `<td style="${mm ? (mm.style || '') : ''}">${mm ? mm.text : ''}</td>`; } return c; };
    for (let i = 0; i < BS_SIGNATORIES.length; i += 2) {
        const pair = [BS_SIGNATORIES[i], BS_SIGNATORIES[i + 1]].filter(Boolean);
        const cols = pair.length === 2 ? [sLeft, sRight] : [sLeft];
        const roleMap = {}, nameMap = {}, titleMap = {};
        pair.forEach((s, k) => {
            roleMap[cols[k]]  = { text: bs_esc(s.role), style: 'font-weight:700;' };
            nameMap[cols[k]]  = { text: s.name ? bs_esc(s.name) : '&nbsp;', style: 'border-top:1px solid #000;font-weight:700;' };
            titleMap[cols[k]] = { text: bs_esc(s.title) };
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
function bs_buildWorkbook() {
    const { head: headCells, nCols, notesIdx, titleLines, rows } = bs_sheetModel();
    const notesCol = notesIdx === -1 ? -1 : notesIdx + 1;   // 1-based ExcelJS column of the Notes text column

    // Detailed / Condensed print portrait (one tall column of figures); only Consolidated spreads wide.
    const bsvView = $bs('bs-filter-view').value;
    const orientation = (bsvView === 'detailed' || bsvView === 'condensed') ? 'portrait' : (nCols > 4 ? 'landscape' : 'portrait');
    const wb = new ExcelJS.Workbook();
    const ws = wb.addWorksheet('Balance Sheet', {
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
        if (/group-row/.test(cls) && !/subgroup/.test(cls)) r.getCell(1).font = { bold: true };
        if (/subgroup-row/.test(cls)) r.getCell(1).alignment = { indent: 1 };
        if (/^fims-report-table-row/.test(cls)) r.getCell(1).alignment = { indent: /subgroup/.test(cls) ? 2 : 1 };
        if (/netvalue-row/.test(cls)) r.font = { italic: true };
        if (isSub || isGrand) {
            r.eachCell(c => { c.font = { bold: true }; c.border = { top: thin, bottom: isGrand ? { style: 'double' } : undefined }; });
        }
    });

    ws.addRow([]);
    const cert = ws.addRow([BS_CERT]);
    ws.mergeCells(cert.number, 1, cert.number, nCols);
    cert.getCell(1).alignment = { wrapText: true, vertical: 'top' };
    cert.height = 48;
    ws.addRow([]);
    // Signatory blocks (Certified Correct / Approved by …): two per row, in column A and a right column;
    // a trailing odd block in column A. Each block = role label, a blank signing gap, a name line, the title.
    const leftCol = 1, rightCol = Math.max(3, nCols - 1);
    const at = (r, c, v) => { const cell = ws.getRow(r).getCell(c); cell.value = v; return cell; };
    for (let i = 0; i < BS_SIGNATORIES.length; i += 2) {
        const pair = [BS_SIGNATORIES[i], BS_SIGNATORIES[i + 1]].filter(Boolean);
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
function bs_peso(v) {
    const n = Number(v || 0);
    const s = '₱ ' + Math.abs(n).toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    return n < -0.005 ? `<span class="fims-report-table-neg">(${s})</span>` : s;
}
function bs_esc(text) {
    if (text === null || text === undefined) return '';
    const d = document.createElement('div');
    d.textContent = text;
    return d.innerHTML.replace(/"/g, '&quot;');
}
function bs_showError(msg) { $bs('bs-error').style.display = 'flex'; $bs('bs-error-msg').textContent = msg; }
function bs_hideError()    { $bs('bs-error').style.display = 'none'; }
</script>
