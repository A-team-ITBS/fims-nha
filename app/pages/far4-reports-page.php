<?php
namespace PHPMaker2024\FIMS;
@session_start();

// far4-reports-page.php — FAR 4 Reports (PHPMaker page Far4Reportspage, view views/Far4Reportspage.php; Reports menu).
// DBM FAR No. 4: Monthly Report of Disbursements (checks and ADA per bank account vs. the NCA received) — read-only.
// API: GET {API.FIMS_URL}/far_report/far4?fiscal_year=YYYY&month=1-12 (app/routes/far_report.php → FarReportService::fetchFar4).
// Print / Export: PDF = POST {API.FIMS_URL}/print/far4 (Far4PrintService); Excel = built here (ExcelJS) — both shown in a preview first.
// Look: the shared kit of _shared/css/nha-fims.css, as the Trial Balance page (fims-report-table*, nha-summary, nha-xp-*).
// Tables behind each figure: system_docs/general/FAR-ERD.md.
$_far_api = rtrim((string) Config('API.FIMS_URL'), '/');
$_far_api = preg_match('~/api$~', $_far_api) ? $_far_api : $_far_api . '/api';
?>

<link rel="stylesheet" href="/_shared/css/nha-fims.css?v=<?= @filemtime($_SERVER['DOCUMENT_ROOT'] . '/_shared/css/nha-fims.css') ?>" />

<style>
    /* The page uses the kit of _shared/css/nha-fims.css (nha-fs, nha-summary, nha-filters, fims-report-table*, nha-pop*, nha-xp-*), as the
       Trial Balance page does; the kit carries the dark theme too. This page only adds: a centred two-row column heading (the kit pins every
       header cell to the top, which would stack the second row on the first, so the heading scrolls with the table here), and the wider
       Excel preview (11 columns, two-line cells that keep their line break). */
    #far-root table.fims-report-table thead th { position: static; }
    #far-root table.fims-report-table thead tr.far-grp th { text-align: center; border-bottom: 1px solid rgba(255,255,255,.25); }
    #far-root table.fims-report-table thead tr:nth-child(2) th { text-align: right; }
    #far-root table.nha-xp-xl { min-width: 1300px; }
    #far-root table.nha-xp-xl td.rn { width: 34px; }
    #far-root table.nha-xp-xl td { white-space: nowrap; }
    #far-root table.nha-xp-xl td.w { white-space: pre-line; }
</style>

<div id="far-root" class="nha-root nha-fs">

    <!-- ── HEADER ─────────────────────────────────────────── -->
    <!-- same banner as User Access: app-page-header (styled by the global _shared/css/nha-fims.css) -->
    <div class="app-page-header no-print">
        <div class="app-page-header-icon">
            <svg width="22" height="22" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8"><path stroke-linecap="round" stroke-linejoin="round" d="M9 17v-6m4 6V7m4 10v-3M5 21h14a2 2 0 002-2V5a2 2 0 00-2-2H5a2 2 0 00-2 2v14a2 2 0 002 2z"/></svg>
        </div>
        <div>
            <h1 class="app-page-title">FAR 4 · Monthly Disbursements</h1>
            <p class="app-page-subtitle">DBM Financial Accountability Report No. 4: the payments made in a month (checks and ADA) for each bank account, compared with the cash allocation (NCA) received.</p>
        </div>
        <div class="app-page-header-actions">
            <button id="far-refresh" type="button" class="nha-btn-hdr" title="Refresh">
                <svg width="13" height="13" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/></svg>
                Refresh
            </button>
        </div>
    </div>

    <!-- Format menu of the Print / Export button (fixed, so the banner's rounded corners can't clip it) -->
    <div id="far-export-menu" role="menu" class="nha-pop no-print" style="display:none;">
        <button type="button" role="menuitem" class="nha-pop-item" data-format="pdf"><strong>PDF</strong><small>Preview, then print or download</small></button>
        <button type="button" role="menuitem" class="nha-pop-item" data-format="xlsx"><strong>Excel</strong><small>Preview, then download (.xlsx)</small></button>
    </div>

    <!-- ── PRINT / EXPORT PREVIEW ─────────────────────────── -->
    <div id="far-overlay" class="nha-overlay no-print">
        <div class="nha-modal nha-modal-xl" role="dialog" aria-modal="true" aria-labelledby="far-x-title">
            <div class="nha-modal-hdr">
                <h3 class="nha-modal-title" id="far-x-title">FAR 4</h3>
                <button type="button" class="nha-modal-close" id="far-x-close" aria-label="Close">&times;</button>
            </div>
            <div class="nha-modal-body">
                <div class="nha-xp-bar">
                    <span class="nha-xp-info" id="far-x-info"></span>
                    <span class="nha-xp-actions">
                        <button type="button" class="nha-btn nha-btn-outline" id="far-x-print" disabled>Print</button>
                        <button type="button" class="nha-btn nha-btn-primary" id="far-x-download" disabled>Download</button>
                    </span>
                </div>
                <div class="nha-xp-stage">
                    <div class="nha-xp-msg" id="far-x-msg">Loading preview&hellip;</div>
                    <iframe class="nha-xp-frame" id="far-x-frame" title="FAR 4 PDF preview" hidden></iframe>
                    <div class="nha-xp-sheet" id="far-x-sheet" hidden></div>
                </div>
                <div class="nha-xp-err" id="far-x-err" role="alert" hidden></div>
            </div>
        </div>
    </div>

    <!-- Error banner -->
    <div id="far-error" class="nha-error" style="display:none;">
        <svg fill="none" viewBox="0 0 24 24" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/></svg>
        <span id="far-error-msg">Failed to load data.</span>
    </div>

    <!-- ── FILTERS ────────────────────────────────────────── -->
    <div class="nha-filters no-print" style="display:flex; align-items:flex-end; gap:12px;">
        <div class="nha-filter-row" style="flex:1;">
            <div class="nha-filter-group">
                <label class="nha-filter-label" for="far-fy">Fiscal Year</label>
                <select id="far-fy" class="nha-filter-select"></select>
            </div>
            <div class="nha-filter-group">
                <label class="nha-filter-label" for="far-month">Month</label>
                <select id="far-month" class="nha-filter-select"></select>
            </div>
        </div>
        <button id="far-export" type="button" class="nha-btn-hdr" title="Print or export FAR 4 — PDF or Excel" aria-haspopup="true" aria-expanded="false" style="white-space:nowrap;">
            <svg width="13" height="13" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M6 9V2h12v7M6 18H4a2 2 0 01-2-2v-5a2 2 0 012-2h16a2 2 0 012 2v5a2 2 0 01-2 2h-2M6 14h12v8H6v-8z"/></svg>
            Print / Export &#9662;
        </button>
    </div>

    <!-- ── SUMMARY CARDS ──────────────────────────────────── -->
    <div class="nha-summary" id="far-cards"></div>

    <!-- ── REPORT TABLE ───────────────────────────────────── -->
    <div class="nha-table-wrap fims-report-table-wrap">
        <div class="nha-tbl-scroll fims-report-table-scroll">
            <table class="nha-tbl fims-report-table">
                <thead>
                    <tr class="far-grp"><th rowspan="2" style="text-align:left;">Bank Account</th><th rowspan="2" class="text-end">NCA Received</th><th colspan="2">Paid this month by</th>
                        <th colspan="4">Paid this month for</th><th rowspan="2" class="text-end">Total this Month</th><th rowspan="2" class="text-end">Paid Year to Date</th><th rowspan="2" class="text-end">NCA Balance</th></tr>
                    <tr><th class="text-end">Check</th><th class="text-end">ADA</th><th class="text-end">PS</th><th class="text-end">MOOE</th><th class="text-end">CO</th><th class="text-end">Others</th></tr>
                </thead>
                <tbody id="far-tbody">
                    <tr><td colspan="11"><div class="nha-loader"><div class="nha-spinner-sm"></div> Loading…</div></td></tr>
                </tbody>
                <tfoot id="far-tfoot"></tfoot>
            </table>
        </div>
    </div>
    <p class="nha-fs-hint">NCA balance = NCAs received up to the month's end − everything paid from January to the month's end.</p>
</div>

<script src="https://cdnjs.cloudflare.com/ajax/libs/exceljs/4.4.0/exceljs.min.js"></script>
<script>
const FAR_BASE = <?= json_encode($_far_api) ?>;
const FAR_API = FAR_BASE + '/far_report/far4';
const FAR_PRINT_API = FAR_BASE + '/print/far4';
const $far = id => document.getElementById(id);
const FAR_MONTHS = ['January','February','March','April','May','June','July','August','September','October','November','December'];
/* The table / sheet: 11 columns — Bank account · NCA received · Check · ADA · PS · MOOE · CO · Others · Total this month · Paid year to date · NCA balance */
const FAR_N = 11;
const FAR_MONEY_COLS = [1, 2, 3, 4, 5, 6, 7, 8, 9, 10];

/* ── Helpers ─────────────────────────────────────────── */
function far_esc(v) { return String(v ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c])); }
/* ₱ 1,234.00 — a negative in brackets */
function far_peso(v) {
    const n = Number(v || 0), s = '₱ ' + Math.abs(n).toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    return n < 0 ? '(' + s + ')' : s;
}
/* an empty amount shows "-" instead of ₱ 0.00, as on the Trial Balance; a negative one is red */
const far_pesoOrDash = v => Math.abs(Number(v || 0)) < 0.005 ? '-' : (Number(v) < 0 ? `<span class="fims-report-table-neg">${far_peso(v)}</span>` : far_peso(v));
const far_num = v => `<td class="text-end nha-mono fims-report-table-num">${far_pesoOrDash(v)}</td>`;
function far_card(color, label, value, sub) {
    return `<div class="nha-sc nha-sc-${color}"><div class="nha-sc-top"><div>
        <div class="nha-sc-label">${far_esc(label)}</div><div class="nha-sc-val">${far_esc(value)}</div></div></div>
        <p class="nha-kpi-sub">${far_esc(sub)}</p></div>`;
}
function far_empty(cols, msg = 'No data for the selected period.') {
    return `<tr><td colspan="${cols}"><div class="nha-empty nha-empty-sm"><span class="nha-empty-title">${far_esc(msg)}</span></div></td></tr>`;
}
function far_showError(msg) { $far('far-error').style.display = 'flex'; $far('far-error-msg').textContent = msg; }
function far_hideError()    { $far('far-error').style.display = 'none'; }
function far_authFetch(url, opts = {}) {
    const headers = { ...(opts.headers || {}) };
    const t = window.ew && window.ew.API_JWT_TOKEN;
    if (t) headers['X-Authorization'] = 'Bearer ' + t;
    return fetch(url, { credentials: 'same-origin', ...opts, headers });
}
const far_fetch = url => far_authFetch(url).then(r => r.json());

/* ── Boot ─────────────────────────────────────────────── */
function far_boot() {
    const now = new Date();
    const y = now.getFullYear();
    $far('far-fy').innerHTML = [y + 1, y, y - 1, y - 2].map(v => `<option value="${v}"${v === y ? ' selected' : ''}>${v}</option>`).join('');
    $far('far-month').innerHTML = FAR_MONTHS.map((m, i) => `<option value="${i + 1}"${i === now.getMonth() ? ' selected' : ''}>${m}</option>`).join('');

    ['far-fy', 'far-month'].forEach(id => $far(id).addEventListener('change', far_load));
    $far('far-refresh').addEventListener('click', far_load);
    far_bindExport();
    far_load();
}
if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', far_boot);
else far_boot();

/* ── Load ─────────────────────────────────────────────── */
let far_seq = 0;
async function far_load() {
    const seq = ++far_seq;
    window.PagePreloader?.show();
    far_hideError();
    $far('far-tbody').innerHTML = `<tr><td colspan="${FAR_N}"><div class="nha-loader"><div class="nha-spinner-sm"></div> Loading…</div></td></tr>`;
    $far('far-tfoot').innerHTML = '';
    try {
        const json = await far_fetch(FAR_API + '?' + new URLSearchParams({ fiscal_year: $far('far-fy').value, month: $far('far-month').value }));
        if (seq !== far_seq) return;   // a newer request (another month / refresh) is already running
        if (!json || !json.success) throw new Error(json?.message || 'Could not load the report.');
        far_render4(json);
    } catch (e) {
        if (seq !== far_seq) return;
        far_last = { fiscal_year: $far('far-fy').value, month: $far('far-month').value, data: [], details: [], totals: {} };   // nothing to export after a failed load
        $far('far-cards').innerHTML = '';
        $far('far-tbody').innerHTML = far_empty(FAR_N, 'Nothing to show.');
        far_showError('Could not load data: ' + e.message);
    } finally {
        if (seq === far_seq) window.PagePreloader?.hide();
    }
}

/* ── FAR 4 ────────────────────────────────────────────── */
let far_last = { fiscal_year: '', month: '', data: [], details: [], totals: {} };   // last loaded report, reused by the PDF / Excel export
function far_render4(json) {
    far_last = json;
    const t = json.totals || {};
    $far('far-cards').innerHTML =
        far_card('blue', 'NCA Received', far_peso(t.nca_received), 'Up to the month\'s end') +
        far_card('navy', 'Paid this Month', far_peso(t.total_month), `Checks ${far_peso(t.checks)} · ADA ${far_peso(t.ada)}`) +
        far_card('amber', 'Paid Year to Date', far_peso(t.disbursed_to_date), 'January to the month\'s end') +
        far_card('green', 'NCA Balance', far_peso(t.nca_balance), 'Cash allocation still available');

    const cols = r => far_num(r.nca_received) + far_num(r.checks) + far_num(r.ada) + far_num(r.ps) + far_num(r.mooe) + far_num(r.co) + far_num(r.others)
        + far_num(r.total_month) + far_num(r.disbursed_to_date) + far_num(r.nca_balance);
    const rows = json.data || [];
    if (!rows.length) { $far('far-tbody').innerHTML = far_empty(FAR_N); return; }

    let html = rows.map(r => `<tr class="fims-report-table-row"><td><div class="nha-td-bold">${far_esc(r.account_name || r.bank_name || '—')}</div>
        <div class="nha-td-sub nha-mono">${far_esc(r.account_number || '')}</div></td>${cols(r)}</tr>`).join('');

    const det = json.details || [];
    if (det.length) {
        html += `<tr class="fims-report-table-major-row"><td colspan="${FAR_N}">Payments this month (${det.length})</td></tr>` +
            det.map(d => `<tr class="fims-report-table-row"><td colspan="2"><span class="nha-bdg nha-bdg-${d.mode === 'CHECK' ? 'blue' : 'teal'}">${d.mode === 'CHECK' ? 'Check' : 'ADA'}</span>
                <span class="nha-mono">${far_esc(d.doc_no)}</span> · ${far_esc(d.doc_date)}</td>
                <td colspan="4">${far_esc(d.payee || '—')}<div class="nha-td-sub">DV ${far_esc(d.dv_no || '—')}</div></td>
                <td colspan="2"><span class="nha-bdg nha-bdg-gray">${far_esc(d.object_class)}</span></td>
                ${far_num(d.amount)}<td colspan="2"></td></tr>`).join('');
    }
    $far('far-tbody').innerHTML = html;
    $far('far-tfoot').innerHTML = `<tr class="fims-report-table-total-row"><td>Total</td>${cols(t)}</tr>`;
}

/* ── Print / Export: menu → preview → Print / Download ─────────────────────────────────────────
   PDF   — the server renders it (POST /print/far4 → PrintService 'FAR4' → Far4PrintService, Dompdf, A4 landscape); the preview IS
           that PDF, so Print and Download give exactly what is shown.
   Excel — built here with ExcelJS from far_sheet(); the preview draws the SAME sheet model, so the two cannot drift.
   Look follows the GAD FAR export: title block, a two-row heading coloured by group (by lavender, for orange, total red, balance teal),
   a purple PAYMENTS THIS MONTH banner and a purple TOTAL row. */
const far_x = { format: 'pdf', seq: 0, file: null, url: null };   // file = { blob, filename } shown in the preview

function far_bindExport() {
    $far('far-export').addEventListener('click', e => { e.stopPropagation(); far_toggleMenu($far('far-export-menu').style.display === 'none'); });
    $far('far-export-menu').addEventListener('click', e => {
        e.stopPropagation();
        const item = e.target.closest('.nha-pop-item');
        if (!item) return;
        far_toggleMenu(false);
        far_openExport(item.dataset.format);
    });
    document.addEventListener('click', () => far_toggleMenu(false));
    window.addEventListener('scroll', () => far_toggleMenu(false), true);
    window.addEventListener('resize', () => far_toggleMenu(false));
    $far('far-x-close').addEventListener('click', far_closeExport);
    $far('far-overlay').addEventListener('click', e => { if (e.target === $far('far-overlay')) far_closeExport(); });
    $far('far-x-print').addEventListener('click', far_printPdf);
    $far('far-x-download').addEventListener('click', far_downloadFile);
    document.addEventListener('keydown', e => {
        if (e.key === 'Escape' && $far('far-overlay').classList.contains('open')) { e.preventDefault(); far_closeExport(); }
    });
}

function far_toggleMenu(open) {
    const menu = $far('far-export-menu'), btn = $far('far-export');
    if (!open) { menu.style.display = 'none'; btn.setAttribute('aria-expanded', 'false'); return; }
    menu.style.display = '';
    const r = btn.getBoundingClientRect(), w = menu.offsetWidth || 230, h = menu.offsetHeight || 90;
    menu.style.left = Math.max(8, Math.min(r.right - w, window.innerWidth - w - 8)) + 'px';
    menu.style.top  = (r.bottom + 6 + h > window.innerHeight ? Math.max(8, r.top - h - 6) : r.bottom + 6) + 'px';
    btn.setAttribute('aria-expanded', 'true');
}

/* The file name stem both formats share: FAR-4_<year>-<month> (the server builds the same one for the PDF). */
const far_fileStem = () => 'FAR-4_' + (far_last.fiscal_year || $far('far-fy').value) + '-' + String(far_last.month || $far('far-month').value).padStart(2, '0');
const far_period = () => FAR_MONTHS[(far_last.month || $far('far-month').value) - 1] + ' ' + (far_last.fiscal_year || $far('far-fy').value);

function far_xState(msg, err) {
    $far('far-x-msg').hidden = !msg;
    if (msg) $far('far-x-msg').textContent = msg;
    $far('far-x-err').hidden = !err;
    if (err) $far('far-x-err').textContent = err;
}
function far_xReady(on) { $far('far-x-print').disabled = $far('far-x-download').disabled = !on; }
function far_releaseFile() {
    if (far_x.url) URL.revokeObjectURL(far_x.url);
    far_x.url = null; far_x.file = null;
}

async function far_openExport(format) {
    if (!(far_last.data || []).length) { alert('Nothing to export — FAR 4 has no disbursements or NCA for this period.'); return; }
    if (format === 'xlsx' && !window.ExcelJS) { alert('Excel library failed to load. Check your internet connection and reload.'); return; }

    const my = ++far_x.seq;
    far_releaseFile();
    far_x.format = format === 'xlsx' ? 'xlsx' : 'pdf';
    const pdf = far_x.format === 'pdf';
    $far('far-x-title').textContent = 'FAR 4 — ' + (pdf ? 'PDF' : 'Excel');
    $far('far-x-info').textContent = 'For the month of ' + far_period();
    $far('far-x-print').hidden = !pdf;                       // an Excel file is downloaded, not printed
    $far('far-x-download').textContent = pdf ? 'Download PDF' : 'Download Excel';
    far_xReady(false);
    $far('far-x-frame').hidden = true; $far('far-x-frame').removeAttribute('src');
    $far('far-x-sheet').hidden = true;
    far_xState('Loading preview…', '');
    $far('far-overlay').classList.add('open');

    try {
        if (pdf) await far_loadPdf(my); else await far_loadExcel(my);
    } catch (e) {
        if (my !== far_x.seq) return;                        // closed or reopened while loading
        far_xState('The preview could not be loaded.', e.message);
    }
}

function far_closeExport() {
    far_x.seq++;
    $far('far-overlay').classList.remove('open');
    $far('far-x-frame').hidden = true; $far('far-x-frame').removeAttribute('src');
    $far('far-x-sheet').innerHTML = '';
    far_releaseFile();
}

async function far_loadPdf(my) {
    const res = await far_authFetch(FAR_PRINT_API, {
        method: 'POST', headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ fiscal_year: far_last.fiscal_year, month: far_last.month, rows: far_last.data, details: far_last.details || [], format: 'pdf' }),
    });
    let json = null; try { json = await res.json(); } catch (e) { /* not JSON */ }
    if (!res.ok || !json || json.success === false) throw new Error((json && json.message) || ('HTTP ' + res.status));
    if (my !== far_x.seq) return;

    const bin = atob(json.data), bytes = new Uint8Array(bin.length);
    for (let i = 0; i < bin.length; i++) bytes[i] = bin.charCodeAt(i);
    far_x.file = { blob: new Blob([bytes], { type: json.mime || 'application/pdf' }), filename: json.filename || (far_fileStem() + '.pdf') };
    far_x.url  = URL.createObjectURL(far_x.file.blob);

    $far('far-x-frame').src = far_x.url + '#toolbar=0&navpanes=0';   // the viewer's own toolbar is hidden: Print / Download are above
    $far('far-x-frame').hidden = false;
    far_xState('', '');
    far_xReady(true);
}

async function far_loadExcel(my) {
    const buf = await far_buildWorkbook().xlsx.writeBuffer();
    if (my !== far_x.seq) return;
    far_x.file = { blob: new Blob([buf], { type: 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' }), filename: far_fileStem() + '.xlsx' };
    $far('far-x-sheet').innerHTML = far_excelPreviewHtml();
    $far('far-x-sheet').hidden = false;
    far_xState('', '');
    far_xReady(true);
}

/* Print the PDF shown in the preview; if the browser won't print from the frame, open it in a tab (its viewer prints). */
function far_printPdf() {
    const frame = $far('far-x-frame');
    try {
        frame.contentWindow.focus();
        frame.contentWindow.print();
    } catch (e) {
        if (far_x.url) window.open(far_x.url, '_blank');
    }
}

function far_downloadFile() {
    if (!far_x.file) return;
    const a = document.createElement('a');
    const url = URL.createObjectURL(far_x.file.blob);
    a.href = url;
    a.download = far_x.file.filename;
    document.body.appendChild(a);
    a.click();
    a.remove();
    setTimeout(() => URL.revokeObjectURL(url), 1000);
}

/* ── The sheet (shared by the Excel file and its preview) ───────────────────────────────────── */
const FAR_KIND = {   // the GAD FAR export's looks: purple title, coloured group heading, purple banner and total
    org:   { b: 1, sz: 12, color: '4A148C', h: 'center' },
    title: { b: 1, sz: 14, color: '4A148C', h: 'center' },
    sub:   { i: 1, sz: 10, color: '6B7280', h: 'center' },
    meta:  { sz: 10, color: '333333', h: 'left' },
    blank: {},
    head:  { b: 1, sz: 10, color: '1A237E', fill: 'E8EAF6', h: 'center', box: 1, wrap: 1 },
    sect:  { b: 1, sz: 11, color: 'FFFFFF', fill: '4A148C', h: 'left', box: 1 },
    item:  { sz: 10, box: 1, wrap: 1 },
    det:   { sz: 9, box: 1, wrap: 1 },
    total: { b: 1, sz: 11, color: 'FFFFFF', fill: '4A148C', box: 1 },
};
const FAR_ROW_H = { org: 18, title: 22, head: 20, sect: 18, item: 28, det: 28, total: 20 };
/* column → heading colours: by (Check, ADA) lavender · for (PS … Others) orange · Total / Year to date red · NCA balance teal */
const FAR_HEAD_FILL = c => c === 2 || c === 3 ? { fill: 'E8EAF6', color: '283593' } : c >= 4 && c <= 7 ? { fill: 'FFF3E0', color: 'E65100' }
    : c === 8 || c === 9 ? { fill: 'FFEBEE', color: 'C62828' } : c === 10 ? { fill: 'E0F2F1', color: '00695C' } : null;
/* Look of one cell: { b, i, sz, color, fill, h, box, wrap } from its row kind + column. */
function far_cellStyle(kind, c) {
    const st = { ...(FAR_KIND[kind] || {}) };
    if (kind === 'item' || kind === 'total') st.h = c === 0 ? 'left' : 'right';
    if (kind === 'det') st.h = c === 8 ? 'right' : (c === 6 ? 'center' : 'left');
    if (kind === 'head' && c === 0) st.h = 'left';
    return st;
}

/* The report as a grid: { grid[r][c], kinds[r], merges [[r1, c1, r2, c2]] (0-based, inclusive), over {"r,c": style override}, headEnd }. */
function far_sheet() {
    const rows = far_last.data || [], det = far_last.details || [], t = far_last.totals || {}, N = FAR_N;
    const grid = [], kinds = [], merges = [], over = {};
    const add = (kind, cells) => { const r = cells.slice(); while (r.length < N) r.push(''); grid.push(r); kinds.push(kind); return grid.length - 1; };
    const band = (kind, text) => { const r = add(kind, [text]); merges.push([r, 0, r, N - 1]); };
    const money = (...v) => v.map(x => Number(x || 0));

    band('org', 'NATIONAL HOUSING AUTHORITY');
    band('title', 'MONTHLY REPORT OF DISBURSEMENTS');
    band('sub', 'FAR No. 4   |   For the month of ' + far_period());
    band('meta', 'Agency: NATIONAL HOUSING AUTHORITY');   // the GAD export's meta line (its Department / Operating Unit come from a config table this app doesn't have)
    add('blank', []);

    // two-row heading: Bank Account / NCA Received / Total / Year to date / Balance span both rows; "by" spans Check + ADA, "for" spans PS … Others
    const h1 = add('head', ['Bank Account', 'NCA Received', 'Paid this month by', '', 'Paid this month for', '', '', '', 'Total this Month', 'Paid Year to Date', 'NCA Balance']);
    const h2 = add('head', ['', '', 'Check', 'ADA', 'PS', 'MOOE', 'CO', 'Others', '', '', '']);
    [[h1, 0, h2, 0], [h1, 1, h2, 1], [h1, 2, h1, 3], [h1, 4, h1, 7], [h1, 8, h2, 8], [h1, 9, h2, 9], [h1, 10, h2, 10]].forEach(m => merges.push(m));
    [h1, h2].forEach(r => { for (let c = 0; c < N; c++) { const f = FAR_HEAD_FILL(c); if (f) over[r + ',' + c] = f; } });

    rows.forEach(r => add('item', [
        (r.account_name || r.bank_name || '—') + (r.account_number ? '\n' + r.account_number : ''),
        ...money(r.nca_received, r.checks, r.ada, r.ps, r.mooe, r.co, r.others, r.total_month, r.disbursed_to_date, r.nca_balance),
    ]));

    if (det.length) {
        band('sect', 'PAYMENTS THIS MONTH (' + det.length + ')');
        det.forEach(d => {
            const i = add('det', [(d.mode === 'CHECK' ? 'Check' : 'ADA') + ' ' + (d.doc_no || '') + ' · ' + (d.doc_date || ''), '',
                (d.payee || '—') + '\nDV ' + (d.dv_no || '—'), '', '', '', d.object_class || '', '', Number(d.amount || 0), '', '']);
            merges.push([i, 0, i, 1], [i, 2, i, 5], [i, 6, i, 7], [i, 9, i, 10]);
        });
    }
    add('total', ['TOTAL', ...money(t.nca_received, t.checks, t.ada, t.ps, t.mooe, t.co, t.others, t.total_month, t.disbursed_to_date, t.nca_balance)]);

    return { grid, kinds, merges, over, headEnd: h2 + 1 };
}

/* ── Excel workbook (ExcelJS) ──────────────────────────────── */
function far_buildWorkbook() {
    const S = far_sheet();
    const wb = new ExcelJS.Workbook();
    const ws = wb.addWorksheet('FAR 4', {
        pageSetup: { paperSize: 9, orientation: 'landscape', fitToPage: true, fitToWidth: 1, fitToHeight: 0 },   // 9 = A4
    });
    ws.columns = [{ width: 34 }, { width: 16 }, { width: 14 }, { width: 14 }, { width: 14 }, { width: 14 }, { width: 14 }, { width: 14 }, { width: 16 }, { width: 18 }, { width: 18 }];
    const NUM = '#,##0.00;(#,##0.00);"-"';
    const thin = { style: 'thin', color: { argb: 'FFBFC7DB' } };

    S.grid.forEach((vals, r) => {
        const kind = S.kinds[r];
        const row = ws.addRow(vals);
        if (FAR_ROW_H[kind]) row.height = FAR_ROW_H[kind];
        vals.forEach((v, c) => {
            const st = { ...far_cellStyle(kind, c), ...(S.over[r + ',' + c] || {}) };
            const cell = row.getCell(c + 1);
            cell.font = { name: 'Calibri', size: st.sz || 10, bold: !!st.b, italic: !!st.i, ...(st.color ? { color: { argb: 'FF' + st.color } } : {}) };
            if (st.fill) cell.fill = { type: 'pattern', pattern: 'solid', fgColor: { argb: 'FF' + st.fill } };
            cell.alignment = { horizontal: st.h, vertical: kind === 'item' || kind === 'det' ? 'top' : 'middle', wrapText: !!st.wrap };
            if (st.box) cell.border = { top: thin, bottom: thin, left: thin, right: thin };
            if (typeof v === 'number') cell.numFmt = NUM;
        });
    });
    S.merges.forEach(([r1, c1, r2, c2]) => ws.mergeCells(r1 + 1, c1 + 1, r2 + 1, c2 + 1));
    ws.views = [{ state: 'frozen', ySplit: S.headEnd }];   // the header rows stay put
    return wb;
}

/* The Excel preview: the sheet model drawn as a spreadsheet (merged cells, fills, borders, number format as the file has them). */
function far_excelPreviewHtml() {
    const S = far_sheet();
    const money = v => {
        if (Math.abs(v) < 0.005) return '-';
        const s = Math.abs(v).toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
        return v < 0 ? `(${s})` : s;
    };
    const span = {}, covered = new Set();
    S.merges.forEach(([r1, c1, r2, c2]) => {
        span[r1 + ',' + c1] = [r2 - r1 + 1, c2 - c1 + 1];
        for (let r = r1; r <= r2; r++) for (let c = c1; c <= c2; c++) if (r !== r1 || c !== c1) covered.add(r + ',' + c);
    });
    const css = (st, kind) => [
        st.fill && 'background:#' + st.fill, st.color && 'color:#' + st.color, st.b && 'font-weight:700', st.i && 'font-style:italic',
        st.sz && 'font-size:' + st.sz + 'pt', st.h && 'text-align:' + st.h, st.box && 'border:1px solid #BFC7DB',
        kind === 'item' || kind === 'det' ? 'vertical-align:top' : (st.h === 'center' && 'vertical-align:middle'),
        kind === 'head' && 'height:26px', kind === 'title' && 'height:26px',
    ].filter(Boolean).join(';');

    const body = S.grid.map((vals, r) => {
        const kind = S.kinds[r];
        const cells = vals.map((v, c) => {
            if (covered.has(r + ',' + c)) return '';
            const [rs, cs] = span[r + ',' + c] || [1, 1];
            const isNum = typeof v === 'number';
            const st = { ...far_cellStyle(kind, c), ...(S.over[r + ',' + c] || {}) };
            const cls = (isNum ? 'n ' : '') + ((kind === 'item' || kind === 'det') && typeof v === 'string' && v.includes('\n') ? 'w' : '');
            return `<td${rs > 1 ? ` rowspan="${rs}"` : ''}${cs > 1 ? ` colspan="${cs}"` : ''}${cls.trim() ? ` class="${cls.trim()}"` : ''} style="${css(st, kind)}">${isNum ? money(v) : far_esc(v)}</td>`;
        }).join('');
        return `<tr><td class="rn">${r + 1}</td>${cells}</tr>`;
    }).join('');

    const widths = [200, 110, 90, 90, 90, 90, 90, 90, 110, 120, 120];
    const letters = widths.map((_, c) => `<th>${String.fromCharCode(65 + c)}</th>`).join('');
    return `<table class="nha-xp-xl"><colgroup><col style="width:34px">${widths.map(w => `<col style="width:${w}px">`).join('')}</colgroup>`
        + `<thead><tr><th></th>${letters}</tr></thead><tbody>${body}</tbody></table>`;
}
</script>
