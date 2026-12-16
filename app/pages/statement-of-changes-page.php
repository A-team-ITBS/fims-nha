<?php
namespace PHPMaker2024\FIMS;
@session_start();

// Statement of Changes in Net Assets/Equity — read-only. Shows opening balance,
// changes during the period (surplus/deficit, dividends, adjustments), and closing balance.
// Built from GL posting data via GET /statement_of_changes (single-entity) and
// /statement_of_changes/consolidated (multi-entity).
$_sc_api = rtrim((string) Config('API.FIMS_URL'), '/');
$_sc_api = preg_match('~/api$~', $_sc_api) ? $_sc_api : $_sc_api . '/api';
?>

<link rel="stylesheet" href="/_shared/css/nha-fims.css?v=<?= @filemtime($_SERVER['DOCUMENT_ROOT'] . '/_shared/css/nha-fims.css') ?>" />


<style>
    /* The page uses the financial statement kit of _shared/css/nha-fims.css (nha-fs-*, nha-pop*, nha-xp-*) and the
       report table (fims-report-table*). Only the SCNAE tab (this page's own) has rules here: one block per entity,
       its name above the table, indented lines, the gap between the two years, the empty message. */
    #sc-root .sc-eq-entity { margin: 0 0 22px; }
    #sc-root .sc-eq-name { margin: 0 0 6px; padding: 0 4px; font-size: var(--fs-md); font-weight: var(--fw-bold); color: var(--afims-heading, #000E3E); }
    #sc-root .sc-eq-label { padding-left: 24px; }
    #sc-root .sc-eq-gap > td { height: 10px; }
    #sc-root .sc-eq-empty { padding: 16px; }
    /* Period Covered: two date inputs with a dash between them, sized like the other filter controls */
    #sc-root .sc-period { display: flex; align-items: center; gap: 6px; }
    #sc-root .sc-period input { width: 150px; }
    #sc-root .sc-period-dash { color: var(--afims-text-muted); }
</style>

<div id="sc-root" class="nha-root nha-fs">

    <!-- ── HEADER ─────────────────────────────────────────── -->
    <!-- same banner as User Access: app-page-header (styled by the global _shared/css/nha-fims.css) -->
    <div class="app-page-header no-print">
        <div class="app-page-header-icon">
            <svg width="22" height="22" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                <path stroke-linecap="round" stroke-linejoin="round" d="M12 3v18M5 7h14M5 7l-2.5 6a3 3 0 005 0L5 7zm14 0l-2.5 6a3 3 0 005 0L19 7z"/>
            </svg>
        </div>
        <div>
            <h1 class="app-page-title">Statement of Changes in Net Assets/Equity</h1>
            <p class="app-page-subtitle">The equity components (Accumulated Surplus, Government Equity, Contributed Capital) rolled forward —
                the opening balance, the changes during the year and the closing balance — for the selected fiscal year and the year before it,
                based on approved and posted Journal Entry Vouchers.</p>
        </div>
        <div class="app-page-header-actions">
            <a href="StatementOfChangesPrintHistoryPage" class="nha-btn-hdr" title="See every time this report was printed or downloaded, and check whether figures changed since">
                <svg width="13" height="13" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                Print History
            </a>
            <button id="sc-refresh" type="button" class="nha-btn-hdr" title="Refresh">
                <svg width="13" height="13" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/></svg>
                Refresh
            </button>
            <button id="sc-export" type="button" class="nha-btn-hdr" title="Print or export the Statement of Changes — PDF or Excel" aria-haspopup="true" aria-expanded="false">
                <svg width="13" height="13" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M6 9V2h12v7M6 18H4a2 2 0 01-2-2v-5a2 2 0 012-2h16a2 2 0 012 2v5a2 2 0 01-2 2h-2M6 14h12v8H6v-8z"/></svg>
                Print / Export &#9662;
            </button>
        </div>
    </div>

    <!-- Format menu of the Print / Export button (fixed, so the banner's rounded corners can't clip it) -->
    <div id="sc-export-menu" role="menu" class="nha-pop no-print" style="display:none;">
        <button type="button" role="menuitem" class="nha-pop-item" data-format="pdf"><strong>PDF</strong><small>Preview, then print or download</small></button>
        <button type="button" role="menuitem" class="nha-pop-item" data-format="xlsx"><strong>Excel</strong><small>Preview, then download (.xlsx)</small></button>
    </div>

    <!-- ── PRINT / EXPORT PREVIEW ─────────────────────────── -->
    <div id="sc-overlay" class="nha-overlay no-print">
        <div class="nha-modal nha-modal-xl" role="dialog" aria-modal="true" aria-labelledby="sc-x-title">
            <div class="nha-modal-hdr">
                <h3 class="nha-modal-title" id="sc-x-title">Statement of Changes in Net Assets/Equity</h3>
                <button type="button" class="nha-modal-close" id="sc-x-close" aria-label="Close">&times;</button>
            </div>
            <div class="nha-modal-body">
                <div class="nha-xp-bar">
                    <span class="nha-xp-info" id="sc-x-info"></span>
                    <span class="nha-xp-actions">
                        <button type="button" class="nha-btn nha-btn-outline" id="sc-x-print" disabled>Print</button>
                        <button type="button" class="nha-btn nha-btn-primary" id="sc-x-download" disabled>Download</button>
                    </span>
                </div>
                <div class="nha-xp-stage">
                    <div class="nha-xp-msg" id="sc-x-msg">Loading preview&hellip;</div>
                    <iframe class="nha-xp-frame" id="sc-x-frame" title="Statement of Changes PDF preview" hidden></iframe>
                    <div class="nha-xp-sheet" id="sc-x-sheet" hidden></div>
                </div>
                <div class="nha-xp-err" id="sc-x-err" role="alert" hidden></div>
            </div>
        </div>
    </div>


    <!-- Error banner -->
    <div id="sc-error" class="nha-error" style="display:none;">
        <svg fill="none" viewBox="0 0 24 24" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/></svg>
        <span id="sc-error-msg">Failed to load data.</span>
    </div>

    <!-- Verify banner (shown only when opened from the Print History page with ?verifyLog=ID): compares the live
         figures against the snapshot saved when this copy was printed, and reports whether anything changed since. -->
    <div id="sc-verify" class="no-print" style="display:none;"></div>

    <!-- ── FILTERS ────────────────────────────────────────── -->
    <div class="nha-filters no-print">
        <div class="nha-filter-row">
            <div class="nha-filter-group">
                <label class="nha-filter-label" for="sc-filter-fy">Fiscal Year</label>
                <select id="sc-filter-fy" class="nha-filter-select"></select>
            </div>
            <div class="nha-filter-group">
                <label class="nha-filter-label" for="sc-filter-book">Book</label>
                <select id="sc-filter-book" class="nha-filter-select">
                    <option value="">All Books</option>
                </select>
            </div>
            <!-- Period Covered: date range used only for the printed "For the Period …" line; it does not change the computed figures. -->
            <div class="nha-filter-group-fixed">
                <label class="nha-filter-label" for="sc-filter-from">Period Covered</label>
                <div class="sc-period">
                    <input type="date" id="sc-filter-from" class="nha-filter-select" aria-label="Period covered — from">
                    <span class="sc-period-dash">–</span>
                    <input type="date" id="sc-filter-to" class="nha-filter-select" aria-label="Period covered — to">
                </div>
            </div>
            <!-- View mirrors the entity scope (Consolidated = every book, or a single book); kept in step with Book. -->
            <div class="nha-filter-group">
                <label class="nha-filter-label" for="sc-filter-view">View</label>
                <select id="sc-filter-view" class="nha-filter-select">
                    <option value="">Consolidated</option>
                </select>
            </div>
            <div class="nha-filter-group-actions">
                <button type="button" id="sc-print" class="nha-btn nha-btn-primary">
                    <svg fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M6 9V2h12v7M6 18H4a2 2 0 01-2-2v-5a2 2 0 012-2h16a2 2 0 012 2v5a2 2 0 01-2 2h-2M6 14h12v8H6v-8z"/></svg>
                    Print
                </button>
                <button type="button" id="sc-clear" class="nha-btn nha-btn-outline">Clear</button>
            </div>
        </div>
    </div>

    <!-- ── REPORT TITLE (shown only on print) ────────────── -->
    <div class="nha-fs-lh nha-fs-print-only" style="display:none;">
        <table><tr>
            <td class="nha-fs-lh-l">
                <img src="/_shared/images/letterhead/nha-logo.png" alt="NHA" class="nha-fs-lh-logo">
            </td>
            <td class="nha-fs-title nha-fs-lh-c">
                <div>NATIONAL HOUSING AUTHORITY</div>
                <div id="sc-title-line2">STATEMENT OF CHANGES IN NET ASSETS/EQUITY</div>
                <div id="sc-title-line3">MAIN OFFICE</div>
                <div class="nha-fs-title-sub"><span id="sc-report-date">—</span></div>
                <div id="sc-title-peso" class="nha-fs-title-sub" style="display:none;">(In Philippine Peso)</div>
            </td>
            <td class="nha-fs-lh-r">
                <img src="/_shared/images/letterhead/pambansang-pabahay.png" alt="Pambansang Pabahay" class="nha-fs-lh-seal">
                <img src="/_shared/images/letterhead/bagong-pilipinas.png" alt="Bagong Pilipinas" class="nha-fs-lh-seal">
            </td>
        </tr></table>
    </div>

    <!-- ── SCNAE: equity components as columns, current year above prior year, one block per entity ── -->
    <div id="sc-pane-scnae">
        <p class="nha-fs-hint" id="sc-eq-hint"></p>
        <div id="sc-eq-wrap">
            <div class="nha-loader"><div class="nha-spinner-sm"></div> Loading…</div>
        </div>
    </div>

    <!-- ── CERTIFICATION (shown only on print) ───────────── -->
    <div class="nha-fs-cert nha-fs-print-only" style="display:none;">
        <p>I HEREBY CERTIFY that the foregoing Statement of Changes in Net Assets/Equity is a true and
            complete statement of the changes in the net assets/equity as shown in the books of accounts, prepared and
            presented in conformity with International Public Sector Accounting Standards (IPSAS).</p>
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
                    <div>Group Manager, Financial Services Group</div>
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

</div><!-- /#sc-root -->

<script src="https://cdnjs.cloudflare.com/ajax/libs/exceljs/4.4.0/exceljs.min.js"></script>
<script>
/* ══════════════════════════════════════════════════════════════
   STATEMENT OF CHANGES IN NET ASSETS/EQUITY   prefix: sc_
═══════════════════════════════════════════════════════════════ */

const SC_BASE = <?= json_encode($_sc_api) ?>;
const SC_EQUITY_API = SC_BASE + '/statement_of_changes/equity';
const SC_FY_API   = SC_BASE + '/fiscal_year/all';
const SC_BOOK_API = SC_BASE + '/books/all';

let sc_books = [];
let sc_eqData = null;        // the last-loaded /statement_of_changes/equity payload
let sc_eqEntities = [];      // the entities actually shown (Consolidated + active books)

/* The signatory blocks printed under the certification (the audited NHA SCNAE):
   Certified Correct (Accounting) · Recommending Approval (Financial Services) · Approved by (General Manager).
   Titles only — the name line is left blank to be signed. */
const SC_SIGNATORIES = [
    { role: 'Certified Correct:',     name: '', title: 'Officer-In-Charge, Accounting Department' },
    { role: 'Recommending Approval:', name: '', title: 'Group Manager, Financial Services Group' },
    { role: 'Approved by:',           name: '', title: 'General Manager' },
];

const $sc = id => document.getElementById(id);

function sc_authFetch(url, opts = {}) {
    const headers = { ...(opts.headers || {}) };
    const t = window.ew && window.ew.API_JWT_TOKEN;
    if (t) headers['X-Authorization'] = 'Bearer ' + t;
    return fetch(url, { credentials: 'same-origin', ...opts, headers });
}

const SC_LOG_API = SC_BASE + '/statement-of-changes/print-log';

async function sc_boot() {
    await Promise.all([sc_loadFiscalYears(), sc_loadBooks()]);
    sc_bindEvents();
    sc_applyUrlFilters();     // verify mode (opened from Print History) seeds the filters from the URL
    await sc_load();
    sc_maybeVerify();         // …then, if ?verifyLog=ID, compare the live figures against the printed snapshot
}

if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', sc_boot);
else sc_boot();

/* The page shows one statement: the SCNAE roll-forward (equity components as columns, current year above the
   prior year, one block per entity). The Fiscal Year / Book filters and Refresh drive it; Print / Export builds
   the same statement as a PDF or Excel. */
const sc_tab = 'scnae';

function sc_bindEvents() {
    $sc('sc-refresh')?.addEventListener('click', sc_load);
    $sc('sc-filter-fy')?.addEventListener('change', sc_load);
    // Book and View pick the same entity scope — keep them in step, then reload.
    $sc('sc-filter-book')?.addEventListener('change', () => { $sc('sc-filter-view').value = $sc('sc-filter-book').value; sc_load(); });
    $sc('sc-filter-view')?.addEventListener('change', () => { $sc('sc-filter-book').value = $sc('sc-filter-view').value; sc_load(); });
    // Period Covered only sets the printed "For the Period …" line — no reload, just refresh the date line.
    $sc('sc-filter-from')?.addEventListener('change', sc_syncPeriod);
    $sc('sc-filter-to')?.addEventListener('change', sc_syncPeriod);
    // The filter bar's Print button is a shortcut to the PDF export.
    $sc('sc-print')?.addEventListener('click', () => sc_openExport('pdf'));
    $sc('sc-clear')?.addEventListener('click', sc_clearFilters);

    // Print / Export: the header button's menu (PDF | Excel) → the preview modal
    $sc('sc-export')?.addEventListener('click', e => { e.stopPropagation(); sc_toggleMenu($sc('sc-export-menu').style.display === 'none'); });
    $sc('sc-export-menu')?.addEventListener('click', e => {
        e.stopPropagation();
        const item = e.target.closest('.nha-pop-item');
        if (!item) return;
        sc_toggleMenu(false);
        sc_openExport(item.dataset.format);
    });
    document.addEventListener('click', () => sc_toggleMenu(false));
    window.addEventListener('scroll', () => sc_toggleMenu(false), true);
    window.addEventListener('resize', () => sc_toggleMenu(false));
    $sc('sc-x-close')?.addEventListener('click', sc_closeExport);
    $sc('sc-overlay')?.addEventListener('click', e => { if (e.target === $sc('sc-overlay')) sc_closeExport(); });
    $sc('sc-x-print')?.addEventListener('click', sc_printPdf);
    $sc('sc-x-download')?.addEventListener('click', sc_downloadFile);
    document.addEventListener('keydown', e => {
        if (e.key === 'Escape' && $sc('sc-overlay').classList.contains('open')) { e.preventDefault(); sc_closeExport(); }
    });
}

async function sc_loadFiscalYears() {
    const sel = $sc('sc-filter-fy');
    let years = [];
    try {
        const res = await sc_authFetch(SC_FY_API);
        if (!res.ok) throw new Error('HTTP ' + res.status);
        const json = await res.json();
        if (!json.success) throw new Error(json.message || 'Failed to load fiscal years.');
        years = (json.data ?? []).map(r => Number(r.fiscal_yr)).filter(Boolean);
    } catch (e) {
        sc_showError('Fiscal years: ' + e.message);
    }
    const now = new Date().getFullYear();
    if (!years.length) years = [now];
    years = [...new Set(years)].sort((a, b) => b - a);
    sel.innerHTML = years.map(y => `<option value="${y}">${y}</option>`).join('');
    sel.value = String(years.includes(now) ? now : years[0]);
}

async function sc_loadBooks() {
    const bookSel = $sc('sc-filter-book'), viewSel = $sc('sc-filter-view');
    try {
        const res = await sc_authFetch(SC_BOOK_API);
        if (!res.ok) throw new Error('HTTP ' + res.status);
        const json = await res.json();
        if (!json.success) throw new Error(json.message || 'Failed to load books.');
        sc_books = json.data ?? [];
        const opts = sc_books.filter(b => b.book_id !== undefined && b.name).map(r =>
            `<option value="${sc_esc(r.book_id)}">${sc_esc(r.name)}</option>`
        ).join('');
        // Book and View are the same entity scope: "" = all books (Consolidated), or one book. Kept in step.
        bookSel.innerHTML = '<option value="">All Books</option>' + opts;
        viewSel.innerHTML = '<option value="">Consolidated</option>' + opts;
    } catch (e) {
        sc_showError('Books: ' + e.message);
    }
}

/* "September 1, 2026" from a <input type=date> value ("2026-09-01"); '' when empty/invalid. */
function sc_fmtDate(v) {
    const m = /^(\d{4})-(\d{2})-(\d{2})$/.exec(String(v || ''));
    if (!m) return '';
    const months = ['January','February','March','April','May','June','July','August','September','October','November','December'];
    return `${months[Number(m[2]) - 1]} ${Number(m[3])}, ${m[1]}`;
}

/* The "For the Period …" line: the chosen Period Covered when set, else the fiscal-year default
   (the SCNAE's figures are always the full fiscal year and the year before it). */
function sc_periodLine(fy) {
    const from = sc_fmtDate($sc('sc-filter-from').value);
    const to   = sc_fmtDate($sc('sc-filter-to').value);
    if (from && to) return `For the Period ${from} to ${to}`;
    if (from)       return `For the Period From ${from}`;
    if (to)         return `For the Period Ended ${to}`;
    return `For the Period Ended December 31, ${fy} and ${fy - 1}`;
}

/* Period Covered changed: refresh the on-screen hint and the print date line (no data reload). */
function sc_syncPeriod() {
    const fy = Number($sc('sc-filter-fy').value) || new Date().getFullYear();
    const line = sc_periodLine(fy);
    $sc('sc-eq-hint').textContent = `${line} · current year shown above the prior year · amounts in Philippine Peso`;
    $sc('sc-report-date').textContent = line;
}

/* Clear: back to the default fiscal year, All Books / Consolidated, and no Period Covered. */
function sc_clearFilters() {
    const fySel = $sc('sc-filter-fy');
    const now = String(new Date().getFullYear());
    fySel.value = [...fySel.options].some(o => o.value === now) ? now : (fySel.options[0]?.value || '');
    $sc('sc-filter-book').value = '';
    $sc('sc-filter-view').value = '';
    $sc('sc-filter-from').value = '';
    $sc('sc-filter-to').value = '';
    sc_load();
}

async function sc_load() {
    window.PagePreloader?.show();
    sc_hideError();
    const fy = $sc('sc-filter-fy').value;
    const book = $sc('sc-filter-book').value;
    try { await sc_loadEquity(Number(fy) || new Date().getFullYear(), book); }
    catch (e) { sc_showError(e.message); }
    finally { window.PagePreloader?.hide(); }
}

/* Print letterhead: consolidated (no book picked) shows "(In Philippine Peso)" and no entity line;
   a single book shows its name on the third line, same as the other financial statements. */
function sc_renderTitle(fy, bookId) {
    const line3 = $sc('sc-title-line3'), peso = $sc('sc-title-peso');
    if (bookId) {
        const book = sc_books.find(b => String(b.book_id) === String(bookId));
        line3.textContent = book ? book.name.toUpperCase() : 'MAIN OFFICE';
        line3.style.display = 'block';
        peso.style.display = 'none';
    } else {
        line3.style.display = 'none';
        peso.style.display = 'block';
    }
    $sc('sc-report-date').textContent = 'For the Year Ended December 31, ' + fy;
}

/* ── SCNAE statement ───────────────────────────────────────── */
/* GET /statement_of_changes/equity → { columns, entities: [{ name, has_activity, periods: [current year, prior year] }] }.
   Consolidated view: the Consolidated block, then every book that has any balance or movement. A picked book: just that book. */
async function sc_loadEquity(fy, book) {
    const params = new URLSearchParams({ fiscal_yr: fy });
    if (book) params.set('book_id', book);
    const res = await sc_authFetch(`${SC_EQUITY_API}?${params}`);
    if (!res.ok) throw new Error('HTTP ' + res.status);
    const json = await res.json();
    if (!json.success) throw new Error(json.message || 'Failed to load data.');

    const d = json.data;
    const periodLine = sc_periodLine(fy);
    $sc('sc-eq-hint').textContent = `${periodLine} · current year shown above the prior year · amounts in Philippine Peso`;
    // Consolidated (no Book picked): the audited NHA layout — the "Consolidated" block (every book summed)
    // followed by one block per entity book that has activity (Main Office, CISFA, NGC, MPLC/PPMO). With only
    // Main Office posting today this reads as "Consolidated" + "Main Office", mirroring the audited
    // "Consolidated" + "NHA" sections. Picking a Book shows just that book.
    const entities = (d.entities || []).filter(e => book ? true : (!e.book_id || e.has_activity));

    // Remember what is on screen so Print / Export (PDF + Excel) builds the same equity-column
    // statement, and set the print letterhead title (the Period Covered line, like the audited SCNAE).
    sc_eqData = d;
    sc_eqEntities = entities;
    sc_renderTitle(fy, book);
    $sc('sc-title-line2').textContent = 'STATEMENT OF CHANGES IN NET ASSETS/EQUITY';
    $sc('sc-report-date').textContent = periodLine;

    $sc('sc-eq-wrap').innerHTML = entities.length
        ? entities.map(e => sc_equityBlock(e, d.columns)).join('')
        : '<div class="nha-table-wrap fims-report-table-wrap"><p class="text-center sc-eq-empty">No data available.</p></div>';
}

function sc_equityAmt(v) {
    if (v === null || v === undefined || Math.abs(v) < 0.005) return '-';
    const s = new Intl.NumberFormat('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 }).format(Math.abs(v));
    return v < 0 ? `<span class="fims-report-table-neg">(${s})</span>` : s;
}

function sc_equityBlock(entity, columns) {
    const span = columns.length + 2;                              // label + one per equity column + Total
    const cells = v => columns.map(c => `<td class="text-end fims-report-table-num">${sc_equityAmt(v[c.key])}</td>`).join('')
        + `<td class="text-end fims-report-table-num">${sc_equityAmt(v.total)}</td>`;
    const head = '<th></th>' + columns.map(c => `<th class="text-end">${sc_esc(c.label)}<br><span style="font-weight:400;font-size:.85em;">(Note 21)</span></th>`).join('') + '<th class="text-end">Total</th>';

    const body = (entity.periods || []).map((p, i) => {
        const rows = [];
        if (i > 0) rows.push(`<tr class="sc-eq-gap"><td colspan="${span}"></td></tr>`);
        rows.push(`<tr class="fims-report-table-subtotal-row"><td>${sc_esc(p.opening_label)}</td>${cells(p.opening)}</tr>`);
        rows.push(`<tr class="fims-report-table-group-row"><td colspan="${span}">${sc_esc(p.changes_label)}</td></tr>`);
        (p.rows || []).forEach(r => {
            rows.push(r.type === 'label'
                ? `<tr class="fims-report-table-row"><td colspan="${span}" class="sc-eq-label u-italic">${sc_esc(r.label)}</td></tr>`
                : `<tr class="fims-report-table-row"><td class="sc-eq-label">${sc_esc(r.label)}</td>${cells(r)}</tr>`);
        });
        rows.push(`<tr class="fims-report-table-grand-row"><td>${sc_esc(p.closing_label)}</td>${cells(p.closing)}</tr>`);
        return rows.join('');
    }).join('');

    return `<div class="sc-eq-entity">
        <div class="sc-eq-name">${sc_esc(entity.name)}</div>
        <div class="nha-table-wrap fims-report-table-wrap"><div class="nha-tbl-scroll fims-report-table-scroll">
            <table class="nha-tbl fims-report-table"><thead><tr>${head}</tr></thead><tbody>${body}</tbody></table>
        </div></div>
    </div>`;
}

const SC_CERT = 'I HEREBY CERTIFY that the foregoing Statement of Changes in Net Assets/Equity is a true and complete statement of the changes in the net assets/equity as shown in the books of accounts, prepared and presented in conformity with International Public Sector Accounting Standards (IPSAS).';

/* ── Print / Export: menu → preview → Print / Download ─────────────────────────────────────────
   PDF   — the server renders it (POST /print/sc → PrintService 'SC', Dompdf, like the other printed forms) from the SCNAE
           statement on screen; the preview IS that PDF, so Print and Download give exactly what is shown.
   Excel — built here with ExcelJS from the same model (sc_buildWorkbook); the preview draws that sheet. */
const SC_PRINT_API = SC_BASE + '/print/sc';
const sc_x = { format: 'pdf', seq: 0, file: null, url: null };   // file = { blob, filename } shown in the preview

function sc_toggleMenu(open) {
    const menu = $sc('sc-export-menu'), btn = $sc('sc-export');
    if (!menu || !btn) return;
    if (!open) { menu.style.display = 'none'; btn.setAttribute('aria-expanded', 'false'); return; }
    menu.style.display = '';
    const r = btn.getBoundingClientRect(), w = menu.offsetWidth || 230, h = menu.offsetHeight || 90;
    menu.style.left = Math.max(8, Math.min(r.right - w, window.innerWidth - w - 8)) + 'px';
    menu.style.top  = (r.bottom + 6 + h > window.innerHeight ? Math.max(8, r.top - h - 6) : r.bottom + 6) + 'px';
    btn.setAttribute('aria-expanded', 'true');
}

/* The file name stem both formats share: Statement-of-Changes_<year> (the server builds the same one for the PDF). */
function sc_fileStem() { return `Statement-of-Changes_${$sc('sc-filter-fy').value}`; }

/* There is a loaded statement to export (not still loading, not the "No data available." message). */
function sc_hasData() {
    return !!sc_eqData && sc_eqEntities.length > 0;
}

/* What the server prints: the SCNAE equity-column statement on screen (one block per entity,
   current year above prior year). */
function sc_printPayload() {
    return sc_scnaePrintPayload();
}

/* ── SCNAE export ───────────────────────────────────────────────────────────────────
   The audited NHA Statement of Changes in Net Assets/Equity: one block per entity (Consolidated,
   then each active book), the current year's roll-forward above the prior year's, the equity
   components as columns + Total, and the three signatory blocks. Built from the data on screen
   (sc_eqData / sc_eqEntities) so the PDF, the Excel and the page can't disagree.

   Row kinds map onto BalanceSheetPrintService's: the entity name is a `major` band, the opening
   balance a `subtotal`, "CHANGES IN…" a `group` header, "Add/(Deduct):" / "Adjustments:" labels
   `account` lines (no amounts), the movement lines `detail`, the closing balance a `grand` row. */
function sc_numOrNull(v) {
    return (v === null || v === undefined) ? null : Number(v);
}

function sc_scnaeExportModel() {
    const d = sc_eqData || { columns: [] };
    const fy = Number($sc('sc-filter-fy').value) || new Date().getFullYear();
    const book = $sc('sc-filter-book').value;
    const bookName = book ? (sc_books.find(b => String(b.book_id) === String(book))?.name || '') : '';

    const titleLines = [
        { text: 'NATIONAL HOUSING AUTHORITY', bold: true },
        { text: 'STATEMENT OF CHANGES IN NET ASSETS/EQUITY', bold: true },
    ];
    if (bookName) titleLines.push({ text: bookName.toUpperCase(), bold: true });
    titleLines.push({ text: sc_periodLine(fy), bold: false });
    titleLines.push({ text: '(In Philippine Peso)', bold: false });

    const cols = d.columns || [];
    const columns = ['', ...cols.map(c => c.label + ' (Note 21)'), 'Total'];
    const nAmt = cols.length + 1;                                  // equity columns + Total
    const blank = Array(nAmt).fill(null);
    const valsOf = v => [...cols.map(c => sc_numOrNull(v[c.key])), sc_numOrNull(v.total)];

    const rows = [];
    sc_eqEntities.forEach(e => {
        rows.push({ kind: 'major', title: e.name, values: blank.slice() });
        (e.periods || []).forEach(p => {
            rows.push({ kind: 'subtotal', title: p.opening_label, values: valsOf(p.opening) });
            rows.push({ kind: 'group', title: p.changes_label, values: blank.slice() });
            (p.rows || []).forEach(r => rows.push(r.type === 'label'
                ? { kind: 'account', title: r.label, values: blank.slice() }
                : { kind: 'detail', title: r.label, values: valsOf(r) }));
            rows.push({ kind: 'grand', title: p.closing_label, values: valsOf(p.closing) });
        });
    });

    return { titleLines, columns, rows, signatories: SC_SIGNATORIES };
}

function sc_scnaePrintPayload() {
    const m = sc_scnaeExportModel();
    return {
        fiscal_yr: $sc('sc-filter-fy').value,
        lines: m.titleLines,
        columns: m.columns,
        rows: m.rows,
        signatories: m.signatories,
    };
}

/* ══════════════════════════════════════════════════════════════
   PRINT AUDIT TRAIL  — record each explicit Print / Download, and (verify mode) check a printed
   copy against the live figures. Snapshot = the exact figures on screen; the server hashes them so
   a later edit to a voucher shows up as a difference. Backed by app/routes/statement_of_changes_print_log.php.
═══════════════════════════════════════════════════════════════ */

/* The figures on screen as the snapshot the audit trail stores — the SAME model the PDF/Excel use
   (sc_scnaeExportModel), so what is logged is exactly what is printed. */
function sc_snapshot() {
    const m = sc_scnaeExportModel();
    return { title_lines: m.titleLines, columns: m.columns, rows: m.rows };
}

/* Record one print / download. Never blocks or breaks the actual print — any failure is swallowed. */
async function sc_recordPrint(action) {
    try {
        if (!sc_hasData()) return;
        const payload = {
            report_type:  'SC',
            report_title: ['STATEMENT OF CHANGES IN NET ASSETS/EQUITY', $sc('sc-report-date').textContent].filter(Boolean).join(' — '),
            fiscal_year:  $sc('sc-filter-fy').value || null,
            book_id:      $sc('sc-filter-book').value || null,
            view_mode:    null,                                  // SCNAE has no detailed/condensed view; scope is the Book
            period_from:  $sc('sc-filter-from').value || null,
            period_to:    $sc('sc-filter-to').value || null,
            format:       sc_x.format === 'xlsx' ? 'xlsx' : 'pdf',
            action:       action,
            snapshot:     sc_snapshot(),
        };
        await sc_authFetch(SC_LOG_API, {
            method: 'POST', headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify(payload),
        });
    } catch (e) { /* audit logging must never interrupt printing */ }
}

/* Verify mode: the Print History page links here with ?verifyLog=ID plus the filters that copy was
   printed with, so the same figures re-render before we compare. */
function sc_verifyParams() { return new URLSearchParams(window.location.search); }

function sc_applyUrlFilters() {
    const p = sc_verifyParams();
    if (!p.get('verifyLog')) return;
    const set = (id, v) => { const el = $sc(id); if (el && v != null) el.value = v; };
    if (p.get('fiscal_yr')) set('sc-filter-fy', p.get('fiscal_yr'));
    if (p.get('book_id')) { set('sc-filter-book', p.get('book_id')); set('sc-filter-view', p.get('book_id')); }  // Book and View mirror each other
    set('sc-filter-from', p.get('period_from') || '');
    set('sc-filter-to',   p.get('period_to') || '');
}

async function sc_maybeVerify() {
    const id = sc_verifyParams().get('verifyLog');
    if (!id) return;
    if (!sc_hasData()) { sc_showVerify('warn', 'There are no figures for these filters, so this printed copy can’t be compared.'); return; }
    try {
        const res = await sc_authFetch(`${SC_LOG_API}/${encodeURIComponent(id)}/verify`, {
            method: 'POST', headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ snapshot: sc_snapshot() }),
        });
        const json = await res.json();
        if (!json.success) throw new Error(json.message || 'Verification failed.');
        sc_showVerifyResult(json.data);
    } catch (e) {
        sc_showVerify('warn', 'Could not check this printed copy: ' + e.message);
    }
}

function sc_showVerify(kind, html) {
    const el = $sc('sc-verify');
    const style = kind === 'ok'
        ? 'background:#e8f5e9;border:1px solid #66bb6a;color:#1b5e20;'
        : (kind === 'danger' ? 'background:#fdecea;border:1px solid #ef5350;color:#b71c1c;'
                             : 'background:#fff8e1;border:1px solid #ffca28;color:#8a6d00;');
    el.setAttribute('style', style + 'display:block;border-radius:8px;padding:12px 14px;margin:0 0 12px;font-size:13px;line-height:1.5;');
    el.innerHTML = html;
}

function sc_showVerifyResult(d) {
    const who  = d.printed_by_name ? sc_esc(d.printed_by_name) : 'someone';
    const when = d.printed_at ? new Date(String(d.printed_at).replace(' ', 'T')).toLocaleString('en-PH') : 'an earlier date';
    if (d.status === 'unchanged') {
        sc_showVerify('ok', `<strong>✓ Unchanged.</strong> These figures still match the copy printed by ${who} on ${when}.`);
        return;
    }
    const diffs = Array.isArray(d.differences) ? d.differences : [];
    const rows = diffs.map(x =>
        `<tr>
            <td style="padding:3px 8px;border-top:1px solid #f0c0bc;">${sc_esc(x.title)}</td>
            <td style="padding:3px 8px;border-top:1px solid #f0c0bc;">${sc_esc(x.column)}</td>
            <td style="padding:3px 8px;border-top:1px solid #f0c0bc;text-align:right;white-space:nowrap;">${sc_esc(x.printed)}</td>
            <td style="padding:3px 8px;border-top:1px solid #f0c0bc;text-align:right;white-space:nowrap;">${sc_esc(x.current)}</td>
        </tr>`).join('');
    sc_showVerify('danger',
        `<strong>⚠ Figures changed.</strong> The numbers below differ from the copy printed by ${who} on ${when}.`
        + (rows ? `<table style="width:100%;border-collapse:collapse;margin-top:8px;font-size:12px;">
            <thead><tr style="text-align:left;">
                <th style="padding:3px 8px;">Line</th><th style="padding:3px 8px;">Column</th>
                <th style="padding:3px 8px;text-align:right;">Printed</th><th style="padding:3px 8px;text-align:right;">Now</th>
            </tr></thead><tbody>${rows}</tbody></table>` : ''));
}

function sc_xState(msg, err) {
    $sc('sc-x-msg').hidden = !msg;
    if (msg) $sc('sc-x-msg').textContent = msg;
    $sc('sc-x-err').hidden = !err;
    if (err) $sc('sc-x-err').textContent = err;
}
function sc_xReady(on) {
    $sc('sc-x-print').disabled = $sc('sc-x-download').disabled = !on;
}
function sc_releaseFile() {
    if (sc_x.url) URL.revokeObjectURL(sc_x.url);
    sc_x.url = null; sc_x.file = null;
}

async function sc_openExport(format) {
    if (!sc_hasData()) { sc_showError('Nothing to export — no data loaded.'); return; }
    if (format === 'xlsx' && !window.ExcelJS) { sc_showError('Excel library failed to load. Check your internet connection and reload.'); return; }
    sc_hideError();

    const my = ++sc_x.seq;
    sc_releaseFile();
    sc_x.format = format === 'xlsx' ? 'xlsx' : 'pdf';
    const pdf = sc_x.format === 'pdf';
    const book = $sc('sc-filter-book').selectedOptions?.[0]?.textContent || '';
    $sc('sc-x-title').textContent = 'Statement of Changes in Net Assets/Equity — ' + (pdf ? 'PDF' : 'Excel');
    $sc('sc-x-info').textContent = [book, $sc('sc-report-date').textContent].filter(Boolean).join(' · ');
    $sc('sc-x-print').hidden = !pdf;                       // an Excel file is downloaded, not printed
    $sc('sc-x-download').textContent = pdf ? 'Download PDF' : 'Download Excel';
    sc_xReady(false);
    $sc('sc-x-frame').hidden = true; $sc('sc-x-frame').removeAttribute('src');
    $sc('sc-x-sheet').hidden = true;
    sc_xState('Loading preview…', '');
    $sc('sc-overlay').classList.add('open');

    try {
        if (pdf) await sc_loadPdf(my); else await sc_loadExcel(my);
    } catch (e) {
        if (my !== sc_x.seq) return;                       // closed or reopened while loading
        sc_xState('The preview could not be loaded.', e.message);
    }
}

function sc_closeExport() {
    sc_x.seq++;
    $sc('sc-overlay').classList.remove('open');
    $sc('sc-x-frame').hidden = true; $sc('sc-x-frame').removeAttribute('src');
    $sc('sc-x-sheet').innerHTML = '';
    sc_releaseFile();
}

async function sc_loadPdf(my) {
    const res = await sc_authFetch(SC_PRINT_API, {
        method: 'POST', headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify(Object.assign(sc_printPayload(), { format: 'pdf' })),
    });
    let json = null; try { json = await res.json(); } catch (e) { /* not JSON */ }
    if (!res.ok || !json || json.success === false) throw new Error((json && json.message) || ('HTTP ' + res.status));
    if (my !== sc_x.seq) return;

    const bin = atob(json.data), bytes = new Uint8Array(bin.length);
    for (let i = 0; i < bin.length; i++) bytes[i] = bin.charCodeAt(i);
    sc_x.file = { blob: new Blob([bytes], { type: json.mime || 'application/pdf' }), filename: json.filename || (sc_fileStem() + '.pdf') };
    sc_x.url  = URL.createObjectURL(sc_x.file.blob);

    $sc('sc-x-frame').src = sc_x.url + '#toolbar=0&navpanes=0';   // the viewer's own toolbar is hidden: Print / Download are above
    $sc('sc-x-frame').hidden = false;
    sc_xState('', '');
    sc_xReady(true);
}

async function sc_loadExcel(my) {
    const buf = await sc_buildWorkbook().xlsx.writeBuffer();
    if (my !== sc_x.seq) return;
    sc_x.file = { blob: new Blob([buf], { type: 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' }), filename: sc_fileStem() + '.xlsx' };
    $sc('sc-x-sheet').innerHTML = sc_excelPreviewHtml();
    $sc('sc-x-sheet').hidden = false;
    sc_xState('', '');
    sc_xReady(true);
}

/* Print the PDF shown in the preview; if the browser won't print from the frame, open it in a tab (its viewer prints). */
function sc_printPdf() {
    const frame = $sc('sc-x-frame');
    try {
        frame.contentWindow.focus();
        frame.contentWindow.print();
    } catch (e) {
        if (sc_x.url) window.open(sc_x.url, '_blank');
    }
    sc_recordPrint('print');   // audit trail: this is an explicit print
}

function sc_downloadFile() {
    if (!sc_x.file) return;
    const a = document.createElement('a');
    const url = URL.createObjectURL(sc_x.file.blob);
    a.href = url;
    a.download = sc_x.file.filename;
    document.body.appendChild(a);
    a.click();
    a.remove();
    setTimeout(() => URL.revokeObjectURL(url), 1000);
    sc_recordPrint('download');   // audit trail: this is an explicit download (PDF or Excel)
}

/* The Excel preview: the sheet sc_buildWorkbook() writes (same model, same row order and styling),
   drawn as a spreadsheet — keep the two in step. */
function sc_excelPreviewHtml() {
    const m = sc_scnaeExportModel(), n = m.columns.length;
    const num = v => {
        if (v === null || v === undefined) return '';
        if (Math.abs(v) < 0.005) return '-';
        const s = Math.abs(v).toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
        return v < 0 ? `(${s})` : s;
    };
    const out = [];
    let rn = 0;
    const row = (cells, trStyle = '') => { rn++; out.push(`<tr style="${trStyle}"><td class="rn">${rn}</td>${cells}</tr>`); };
    const merged = (text, style = '') => row(`<td colspan="${n}" style="${style}">${sc_esc(text)}</td>`);
    const blank = () => row('<td></td>'.repeat(n));

    m.titleLines.forEach(l => merged(l.text, 'text-align:center;' + (l.bold ? 'font-weight:700;' : '')));
    blank();
    const hd = 'background:#D9E1F2;font-weight:700;border:1px solid #000;';
    row(m.columns.map((h, i) => `<td style="${hd}text-align:${i > 0 ? 'right' : 'left'};">${sc_esc(h)}</td>`).join(''));

    m.rows.forEach(r => {
        if (r.kind === 'major') { merged(r.title, 'background:#EDEDED;font-weight:700;'); return; }
        const total = r.kind === 'subtotal' || r.kind === 'grand';
        const rule = total ? 'font-weight:700;border-top:1px solid #000;' + (r.kind === 'grand' ? 'border-bottom:3px double #000;' : '') : '';
        const pad = r.kind === 'detail' ? 'padding-left:30px;' : (r.kind === 'account' ? 'padding-left:16px;' : '');
        const bold = r.kind === 'group' ? 'font-weight:700;' : '';
        row(`<td style="${pad}${bold}white-space:normal;${rule}">${sc_esc(r.title)}</td>` + r.values.map(v => `<td class="n" style="${rule}">${num(v)}</td>`).join(''));
    });

    blank();
    merged(SC_CERT, 'height:48px;vertical-align:top;white-space:normal;');
    blank();
    // Signatory blocks: two per row, a trailing odd block in column A.
    const sLeft = 1, sRight = Math.max(3, n - 1);
    const sigCells = map => { let c = ''; for (let i = 1; i <= n; i++) { const mm = map[i]; c += `<td style="${mm ? (mm.style || '') : ''}">${mm ? mm.text : ''}</td>`; } return c; };
    for (let i = 0; i < m.signatories.length; i += 2) {
        const pair = [m.signatories[i], m.signatories[i + 1]].filter(Boolean);
        const colsIdx = pair.length === 2 ? [sLeft, sRight] : [sLeft];
        const roleMap = {}, nameMap = {}, titleMap = {};
        pair.forEach((s, k) => {
            roleMap[colsIdx[k]]  = { text: sc_esc(s.role), style: 'font-weight:700;' };
            nameMap[colsIdx[k]]  = { text: s.name ? sc_esc(s.name) : '&nbsp;', style: 'border-top:1px solid #000;font-weight:700;' };
            titleMap[colsIdx[k]] = { text: sc_esc(s.title) };
        });
        row(sigCells(roleMap));
        blank(); blank();
        row(sigCells(nameMap));
        row(sigCells(titleMap));
        blank();
    }

    const colEls = ['<col style="width:34px">', ...m.columns.map((_, i) => `<col style="width:${i === 0 ? 300 : 130}px">`)].join('');
    const letters = m.columns.map((_, i) => `<th>${String.fromCharCode(65 + i)}</th>`).join('');
    return `<table class="nha-xp-xl"><colgroup>${colEls}</colgroup><thead><tr><th></th>${letters}</tr></thead><tbody>${out.join('')}</tbody></table>`;
}

/* The three signatory blocks (Certified Correct / Recommending Approval / Approved by) written into a
   worksheet: two per row (column A + a right column), a trailing odd block in column A — so the Excel
   matches the on-screen certification and the PDF. */
function sc_writeSignatories(ws, nCols, thin) {
    ws.addRow([]);
    const leftCol = 1, rightCol = Math.max(3, nCols - 1);
    const at = (r, c, v) => { const cell = ws.getRow(r).getCell(c); cell.value = v; return cell; };
    for (let i = 0; i < SC_SIGNATORIES.length; i += 2) {
        const pair = [SC_SIGNATORIES[i], SC_SIGNATORIES[i + 1]].filter(Boolean);
        const colsIdx = pair.length === 2 ? [leftCol, rightCol] : [leftCol];
        const roleRow = ws.addRow([]).number;
        pair.forEach((s, k) => { at(roleRow, colsIdx[k], s.role).font = { bold: true }; });
        ws.addRow([]); ws.addRow([]);                              // signing space
        const nameRow = ws.addRow([]).number;
        pair.forEach((s, k) => { const c = at(nameRow, colsIdx[k], s.name || ''); c.font = { bold: true }; c.border = { top: thin }; });
        const titleRow = ws.addRow([]).number;
        pair.forEach((s, k) => { at(titleRow, colsIdx[k], s.title); });
        ws.addRow([]);
    }
}

/* ── Excel workbook ────────────────────────────────────────── */
function sc_buildWorkbook() {
    const { titleLines, columns, rows, signatories } = sc_scnaeExportModel();
    const nCols = columns.length;

    const wb = new ExcelJS.Workbook();
    const ws = wb.addWorksheet('Changes in Net Assets', {
        pageSetup: { paperSize: 9, orientation: nCols > 5 ? 'landscape' : 'portrait', fitToPage: true, fitToWidth: 1, fitToHeight: 0 },
    });
    ws.columns = columns.map((_, i) => ({ width: i === 0 ? 46 : 20 }));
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

    const head = ws.addRow(columns);
    head.eachCell((c, i) => {
        c.font = { bold: true };
        c.fill = fill('FFD9E1F2');
        c.border = { top: thin, bottom: thin, left: thin, right: thin };
        c.alignment = { horizontal: i > 1 ? 'right' : 'left', wrapText: true };
    });

    rows.forEach(({ kind, title: rowTitle, values }) => {
        if (kind === 'major') {
            const m = ws.addRow([rowTitle]);
            ws.mergeCells(m.number, 1, m.number, nCols);
            m.getCell(1).font = { bold: true };
            m.getCell(1).fill = fill('FFEDEDED');
            return;
        }
        const r = ws.addRow([rowTitle, ...values]);
        for (let i = 2; i <= nCols; i++) r.getCell(i).numFmt = NUM;
        if (kind === 'group')    r.getCell(1).font = { bold: true };
        if (kind === 'account')  r.getCell(1).alignment = { indent: 1, wrapText: true };
        if (kind === 'detail')   r.getCell(1).alignment = { indent: 2, wrapText: true };
        if (kind === 'subtotal' || kind === 'grand') {
            r.eachCell(c => { c.font = { bold: true }; c.border = { top: thin, bottom: kind === 'grand' ? { style: 'double' } : undefined }; });
        }
    });

    ws.addRow([]);
    const cert = ws.addRow([SC_CERT]);
    ws.mergeCells(cert.number, 1, cert.number, nCols);
    cert.getCell(1).alignment = { wrapText: true, vertical: 'top' };
    cert.height = 48;
    sc_writeSignatories(ws, nCols, thin);

    ws.views = [{ state: 'frozen', ySplit: head.number }];

    return wb;
}

function sc_showError(msg) {
    const err = $sc('sc-error');
    if (err) {
        $sc('sc-error-msg').textContent = msg;
        err.style.display = 'block';
    }
}

function sc_hideError() {
    const err = $sc('sc-error');
    if (err) err.style.display = 'none';
}

function sc_esc(s) {
    const div = document.createElement('div');
    div.textContent = s;
    return div.innerHTML;
}
</script>
