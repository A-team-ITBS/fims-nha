<?php
namespace PHPMaker2024\FIMS;
@session_start();

// DOF Statement of Financial Operations (Table 31) — the BTr GOCC summary, In Million Pesos, with
// For-the-Month and Year-to-Date ACTUAL columns. Receipts / current / capital expenditures roll up
// from POSTED JEVs; Internal Cash Generation and Financing Deficit/Surplus are computed. Lines with
// no mapped account print a dash. Read-only. Served via GET /dof/financial-operations.
// See DofOperationsService.php.
$_dfo_api = rtrim((string) Config('API.FIMS_URL'), '/');
$_dfo_api = preg_match('~/api$~', $_dfo_api) ? $_dfo_api : $_dfo_api . '/api';
?>

<link rel="stylesheet" href="/_shared/css/nha-fims.css?v=<?= @filemtime($_SERVER['DOCUMENT_ROOT'] . '/_shared/css/nha-fims.css') ?>" />

<div id="dfo-root" class="nha-root nha-fs">

    <!-- ── HEADER ─────────────────────────────────────────── -->
    <div class="app-page-header no-print">
        <div class="app-page-header-icon">
            <svg width="22" height="22" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                <path stroke-linecap="round" stroke-linejoin="round" d="M9 17v-2m3 2v-4m3 4v-6m2 10H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/>
            </svg>
        </div>
        <div>
            <h1 class="app-page-title">Statement of Financial Operations <span style="font-weight:500; color:#888;">(Table 31)</span></h1>
            <p class="app-page-subtitle">The Bureau of the Treasury GOCC summary, in million pesos: Total Receipts, Current Expenditures and
                Capital Expenditures, then the computed Internal Cash Generation and Financing Deficit/Surplus, plus External and Net
                Domestic Financing. Actuals are taken from POSTED journal entries in the General Ledger — the For-the-Month column
                covers the selected month, Year to Date runs from January 1 to the end of that month. Lines with no mapped account
                print a dash.</p>
        </div>
        <div class="app-page-header-actions">
            <button id="dfo-refresh" type="button" class="nha-btn-hdr" title="Refresh">
                <svg width="13" height="13" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/></svg>
                Refresh
            </button>
        </div>
    </div>

    <!-- Format menu of the Print / Export button -->
    <div id="dfo-export-menu" role="menu" class="nha-pop no-print" style="display:none;">
        <button type="button" role="menuitem" class="nha-pop-item" data-format="print"><strong>Print / PDF</strong><small>Open the printable statement</small></button>
        <button type="button" role="menuitem" class="nha-pop-item" data-format="xlsx"><strong>Excel</strong><small>Download (.xlsx)</small></button>
    </div>

    <!-- Error banner -->
    <div id="dfo-error" class="nha-error" style="display:none;">
        <svg fill="none" viewBox="0 0 24 24" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/></svg>
        <span id="dfo-error-msg">Failed to load data.</span>
    </div>

    <!-- ── FILTERS ────────────────────────────────────────── -->
    <div class="nha-filters no-print" style="display:flex; align-items:flex-end; gap:12px;">
        <div class="nha-filter-row" style="flex:1;">
            <div class="nha-filter-group">
                <label class="nha-filter-label" for="dfo-filter-month">Month</label>
                <select id="dfo-filter-month" class="nha-filter-select"></select>
            </div>
            <div class="nha-filter-group">
                <label class="nha-filter-label" for="dfo-filter-fy">Year</label>
                <select id="dfo-filter-fy" class="nha-filter-select"></select>
            </div>
            <div class="nha-filter-group">
                <label class="nha-filter-label" for="dfo-filter-book">Book</label>
                <select id="dfo-filter-book" class="nha-filter-select">
                    <option value="">All Books (Consolidated)</option>
                </select>
            </div>
        </div>
        <button id="dfo-print" type="button" class="nha-btn-hdr" title="Print or export the statement" style="white-space:nowrap;">
            <svg width="13" height="13" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M6 9V2h12v7M6 18H4a2 2 0 01-2-2v-5a2 2 0 012-2h16a2 2 0 012 2v5a2 2 0 01-2 2h-2M6 14h12v8H6v-8z"/></svg>
            Print / Export
        </button>
        <button id="dfo-clear" type="button" class="nha-btn-hdr nha-btn-outline" title="Reset filters" style="white-space:nowrap;">Clear</button>
    </div>

    <!-- ── REPORT LETTERHEAD (shown only on print) ────────── -->
    <div class="nha-fs-lh nha-fs-print-only" style="display:none;">
        <table><tr>
            <td class="nha-fs-lh-l">
                <img src="/_shared/images/letterhead/nha-logo.png" alt="NHA" class="nha-fs-lh-logo">
            </td>
            <td class="nha-fs-title nha-fs-lh-c">
                <div>OFFICE OF THE PRESIDENT</div>
                <div>NATIONAL HOUSING AUTHORITY</div>
                <div>Table 31: Statement of Financial Operations</div>
                <div id="dfo-title-book">CONSOLIDATED</div>
                <div class="nha-fs-title-sub"><span id="dfo-report-date">—</span></div>
                <div class="nha-fs-title-sub">(In Million Pesos)</div>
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
                <thead id="dfo-thead">
                    <tr>
                        <th rowspan="2" style="vertical-align:bottom; width:52%;">Particulars</th>
                        <th colspan="2" class="text-center">ACTUAL (In Million Pesos)</th>
                    </tr>
                    <tr>
                        <th class="text-end">For the Month</th>
                        <th class="text-end">Year to Date</th>
                    </tr>
                </thead>
                <tbody id="dfo-tbody">
                    <tr><td colspan="3"><div class="nha-loader"><div class="nha-spinner-sm"></div> Loading…</div></td></tr>
                </tbody>
            </table>
        </div>
    </div>

    <!-- footnote -->
    <div id="dfo-footnote" class="nha-fs-note" style="display:none; margin-top:8px; font-size:12px; color:#666;">
        <em>&mdash;</em> No account is mapped in the system for this line yet; it is treated as zero in the totals.
    </div>

    <!-- ── CERTIFICATION / SIGNATORIES (shown only on print) ─ -->
    <div class="nha-fs-cert nha-fs-print-only" style="display:none;">
        <table style="width:100%; margin-top:28px; border-collapse:collapse;">
            <tr>
                <td style="width:33%; padding:6px 20px; vertical-align:top;">Certified Correct:</td>
                <td style="width:34%; padding:6px 20px; vertical-align:top;">Recommending Approval:</td>
                <td style="width:33%; padding:6px 20px; vertical-align:top;">Approved By:</td>
            </tr>
            <tr>
                <td style="padding:36px 20px 0; text-align:center; vertical-align:bottom;">
                    <div style="font-weight:700; border-top:1px solid #000; padding-top:4px;">Signature Over Printed Name</div>
                    <div>Department Manager</div>
                    <div>Accounting Department</div>
                </td>
                <td style="padding:36px 20px 0; text-align:center; vertical-align:bottom;">
                    <div style="font-weight:700; border-top:1px solid #000; padding-top:4px;">Signature Over Printed Name</div>
                    <div>Group Manager</div>
                    <div>Financial Services Group</div>
                </td>
                <td style="padding:36px 20px 0; text-align:center; vertical-align:bottom;">
                    <div style="font-weight:700; border-top:1px solid #000; padding-top:4px;">Signature Over Printed Name</div>
                    <div>General Manager</div>
                </td>
            </tr>
        </table>
    </div>

</div><!-- /#dfo-root -->

<script src="https://cdnjs.cloudflare.com/ajax/libs/exceljs/4.4.0/exceljs.min.js"></script>
<script>
/* ══════════════════════════════════════════════════════════════
   DOF STATEMENT OF FINANCIAL OPERATIONS (TABLE 31)   prefix: dfo_
═══════════════════════════════════════════════════════════════ */

const DFO_BASE     = <?= json_encode($_dfo_api) ?>;
const DFO_API      = DFO_BASE + '/dof/financial-operations';
const DFO_FY_API   = DFO_BASE + '/fiscal_year/all';
const DFO_BOOK_API = DFO_BASE + '/books/all';

const DFO_MONTHS = ['January','February','March','April','May','June','July','August','September','October','November','December'];
const DFO_MILLION = 1000000;

let dfo_books = [];
let dfo_lastData = null;

const $dfo = id => document.getElementById(id);

function dfo_authFetch(url, opts = {}) {
    const headers = { ...(opts.headers || {}) };
    const t = window.ew && window.ew.API_JWT_TOKEN;
    if (t) headers['X-Authorization'] = 'Bearer ' + t;
    return fetch(url, { credentials: 'same-origin', ...opts, headers });
}

/* Million-peso format: raw pesos ÷ 1,000,000, 3 decimals; negatives in parentheses; zero → '-' */
function dfo_fmtM(v) {
    if (v === null || v === undefined || v === '') return '';
    const n = Number(v) / DFO_MILLION;
    if (!isFinite(n)) return '';
    if (Math.abs(n) < 0.0005) return '-';
    const s = Math.abs(n).toLocaleString('en-US', { minimumFractionDigits: 3, maximumFractionDigits: 3 });
    return n < 0 ? '(' + s + ')' : s;
}

async function dfo_boot() {
    dfo_loadMonths();
    await Promise.all([dfo_loadFiscalYears(), dfo_loadBooks()]);
    dfo_bindEvents();
    dfo_load();
}
if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', dfo_boot);
else dfo_boot();

function dfo_loadMonths() {
    const sel = $dfo('dfo-filter-month');
    const now = new Date().getMonth();
    sel.innerHTML = DFO_MONTHS.map((m, i) => `<option value="${i + 1}"${i === now ? ' selected' : ''}>${m}</option>`).join('');
}

function dfo_bindEvents() {
    $dfo('dfo-filter-month').addEventListener('change', dfo_load);
    $dfo('dfo-filter-fy').addEventListener('change', dfo_load);
    $dfo('dfo-filter-book').addEventListener('change', dfo_load);
    $dfo('dfo-refresh').addEventListener('click', dfo_load);
    $dfo('dfo-clear').addEventListener('click', () => {
        $dfo('dfo-filter-fy').value = new Date().getFullYear();
        $dfo('dfo-filter-month').value = new Date().getMonth() + 1;
        $dfo('dfo-filter-book').value = '';
        dfo_load();
    });

    const menu = $dfo('dfo-export-menu');
    $dfo('dfo-print').addEventListener('click', (e) => {
        e.stopPropagation();
        const r = e.currentTarget.getBoundingClientRect();
        menu.style.top = (r.bottom + 4) + 'px';
        menu.style.left = Math.max(8, r.right - menu.offsetWidth) + 'px';
        menu.style.display = menu.style.display === 'none' ? 'block' : 'none';
    });
    document.addEventListener('click', () => { menu.style.display = 'none'; });
    menu.querySelectorAll('.nha-pop-item').forEach(btn => {
        btn.addEventListener('click', () => {
            menu.style.display = 'none';
            if (btn.dataset.format === 'print') window.print();
            else dfo_exportExcel();
        });
    });
}

async function dfo_loadFiscalYears() {
    const sel = $dfo('dfo-filter-fy');
    const cur = new Date().getFullYear();
    try {
        const res = await dfo_authFetch(DFO_FY_API);
        const json = await res.json();
        const years = (json.data || json || []).map(r => r.fiscal_yr ?? r.year ?? r).filter(Boolean);
        // Always include the current year so it can be the default selection, even if it has no data yet.
        const uniq = [...new Set([...years, cur])].sort((a, b) => b - a);
        sel.innerHTML = uniq.map(y => `<option value="${y}">${y}</option>`).join('');
    } catch (e) {
        sel.innerHTML = `<option value="${cur}">${cur}</option>`;
    }
    sel.value = cur; // default to the current year
}

async function dfo_loadBooks() {
    const sel = $dfo('dfo-filter-book');
    try {
        const res = await dfo_authFetch(DFO_BOOK_API);
        const json = await res.json();
        dfo_books = json.data || json || [];
        sel.innerHTML = '<option value="">All Books (Consolidated)</option>' +
            dfo_books.map(b => `<option value="${b.book_id}">${b.name}</option>`).join('');
    } catch (e) { /* keep default */ }
}

async function dfo_load() {
    dfo_hideError();
    const month = $dfo('dfo-filter-month').value;
    const fy = $dfo('dfo-filter-fy').value;
    const bookId = $dfo('dfo-filter-book').value;
    $dfo('dfo-tbody').innerHTML = '<tr><td colspan="3"><div class="nha-loader"><div class="nha-spinner-sm"></div> Loading…</div></td></tr>';

    const qs = new URLSearchParams();
    if (fy) qs.set('fiscal_yr', fy);
    if (month) qs.set('month', month);
    if (bookId) qs.set('book_id', bookId);

    try {
        const res = await dfo_authFetch(DFO_API + '?' + qs.toString());
        const json = await res.json();
        if (!json.success) throw new Error(json.message || 'Request failed');
        dfo_lastData = json.data;
        dfo_render(json.data);
    } catch (e) {
        dfo_showError(e.message || 'Failed to load the statement.');
        $dfo('dfo-tbody').innerHTML = '';
    }
}

function dfo_render(data) {
    const rows = data.rows || [];
    const html = rows.map(r => {
        const marker = r.num ? `<span style="display:inline-block; min-width:28px;">${r.num}</span>` : '';
        const month = r.no_source ? '<span title="No account mapped">&mdash;</span>' : dfo_fmtM(r.month);
        const ytd   = r.no_source ? '<span title="No account mapped">&mdash;</span>' : dfo_fmtM(r.ytd);

        if (r.kind === 'branch') {
            const bold = r.roman ? 'font-weight:700;' : 'font-weight:600;';
            const pad = 12 + (r.level || 0) * 18;
            return `<tr style="${bold}${r.roman ? ' border-top:1px solid #bbb;' : ''}">
                <td style="padding-left:${pad}px;">${marker}${r.label}</td>
                <td class="text-end">${dfo_fmtM(r.month)}</td>
                <td class="text-end">${dfo_fmtM(r.ytd)}</td></tr>`;
        }
        if (r.kind === 'computed') {
            return `<tr class="fims-rt-grand" style="font-weight:700; border-top:2px solid #333; border-bottom:1px solid #333;">
                <td>${marker}${r.label}</td>
                <td class="text-end">${dfo_fmtM(r.month)}</td>
                <td class="text-end">${dfo_fmtM(r.ytd)}</td></tr>`;
        }
        // leaf
        const pad = 12 + (r.level || 0) * 18;
        return `<tr>
            <td style="padding-left:${pad}px;">${marker}${r.label}</td>
            <td class="text-end">${month}</td>
            <td class="text-end">${ytd}</td></tr>`;
    }).join('');

    $dfo('dfo-tbody').innerHTML = html || '<tr><td colspan="3" class="text-center" style="padding:20px; color:#999;">No data for this period.</td></tr>';
    $dfo('dfo-footnote').style.display = data.has_no_source ? 'block' : 'none';

    const bookSel = $dfo('dfo-filter-book');
    const bookName = bookSel.value ? (bookSel.options[bookSel.selectedIndex].text || '') : 'CONSOLIDATED';
    $dfo('dfo-title-book').textContent = bookName.toUpperCase();
    $dfo('dfo-report-date').textContent = 'For the Month of ' + (DFO_MONTHS[(data.month || 1) - 1] || '') + ' ' + (data.fiscal_yr || '');
}

function dfo_showError(msg) { $dfo('dfo-error-msg').textContent = msg; $dfo('dfo-error').style.display = 'flex'; }
function dfo_hideError() { $dfo('dfo-error').style.display = 'none'; }

/* ── Excel export (client-side, ExcelJS) — values in million pesos ───────── */
async function dfo_exportExcel() {
    if (!dfo_lastData || typeof ExcelJS === 'undefined') { window.print(); return; }
    const d = dfo_lastData;
    const wb = new ExcelJS.Workbook();
    const ws = wb.addWorksheet('Financial Operations');
    ws.columns = [{ width: 52 }, { width: 20 }, { width: 20 }];
    const bookSel = $dfo('dfo-filter-book');
    const bookName = bookSel.value ? bookSel.options[bookSel.selectedIndex].text : 'Consolidated';

    const title = (t) => {
        const row = ws.addRow([t]);
        ws.mergeCells(`A${row.number}:C${row.number}`);
        row.getCell(1).alignment = { horizontal: 'center' };
        row.getCell(1).font = { bold: true };
    };
    title('OFFICE OF THE PRESIDENT');
    title('NATIONAL HOUSING AUTHORITY');
    title('Table 31: Statement of Financial Operations');
    title(bookName.toUpperCase());
    title('For the Month of ' + (DFO_MONTHS[(d.month || 1) - 1] || '') + ' ' + (d.fiscal_yr || ''));
    title('(In Million Pesos)');
    ws.addRow([]);

    const h = ws.addRow(['Particulars', 'For the Month', 'Year to Date']);
    h.font = { bold: true };

    const numFmt = '#,##0.000;(#,##0.000)';
    const toM = v => (v === null || v === undefined || v === '') ? '' : Number(v) / DFO_MILLION;
    (d.rows || []).forEach(r => {
        const label = (r.num ? r.num + ' ' : '') + r.label;
        const indent = '  '.repeat((r.level || 0) + (r.kind === 'computed' ? 0 : 1));
        const month = r.no_source ? '—' : toM(r.month);
        const ytd   = r.no_source ? '—' : toM(r.ytd);
        const row = ws.addRow([indent + label, month, ytd]);
        [2, 3].forEach(c => { if (typeof row.getCell(c).value === 'number') row.getCell(c).numFmt = numFmt; });
        if (r.kind === 'branch' || r.kind === 'computed') row.font = { bold: true };
    });

    const buf = await wb.xlsx.writeBuffer();
    const blob = new Blob([buf], { type: 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' });
    const a = document.createElement('a');
    a.href = URL.createObjectURL(blob);
    a.download = `DOF_FinancialOperations_${bookName.replace(/\s+/g, '_')}_${d.fiscal_yr || ''}_${String(d.month || '').padStart(2, '0')}.xlsx`;
    a.click();
    URL.revokeObjectURL(a.href);
}
</script>
