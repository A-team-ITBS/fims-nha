<?php
namespace PHPMaker2024\FIMS;
@session_start();

// DOF Net Domestic Financing (Annex A-5) — a debt/borrowings schedule: loans/bonds-payable balances
// at three dates (Beg. of Year, Previous Month, Current Month) and the flows between them (For the
// Month, Year to Date). Balances are read from POSTED JEVs + Opening Balances for the mapped
// liability accounts; unmapped lines print a dash. Read-only. Served via GET /dof/net-domestic-financing.
// See DofFinancingService.php.
$_dfn_api = rtrim((string) Config('API.FIMS_URL'), '/');
$_dfn_api = preg_match('~/api$~', $_dfn_api) ? $_dfn_api : $_dfn_api . '/api';
?>

<link rel="stylesheet" href="/_shared/css/nha-fims.css?v=<?= @filemtime($_SERVER['DOCUMENT_ROOT'] . '/_shared/css/nha-fims.css') ?>" />

<div id="dfn-root" class="nha-root nha-fs">

    <!-- ── HEADER ─────────────────────────────────────────── -->
    <div class="app-page-header no-print">
        <div class="app-page-header-icon">
            <svg width="22" height="22" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                <path stroke-linecap="round" stroke-linejoin="round" d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/>
            </svg>
        </div>
        <div>
            <h1 class="app-page-title">Net Domestic Financing <span style="font-weight:500; color:#888;">(Annex A-5)</span></h1>
            <p class="app-page-subtitle">The Bureau of the Treasury GOCC debt/borrowings schedule: outstanding loans- and bonds-payable
                balances at the beginning of the year, the previous month and the current month, plus the net borrowing/(repayment)
                flows for the month and year-to-date. Balances are read from the mapped liability accounts in the General Ledger and
                Opening Balances. The detailed per-institution lines that have no account mapped in the system print a dash.</p>
        </div>
        <div class="app-page-header-actions">
            <button id="dfn-refresh" type="button" class="nha-btn-hdr" title="Refresh">
                <svg width="13" height="13" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/></svg>
                Refresh
            </button>
        </div>
    </div>

    <!-- Format menu of the Print / Export button -->
    <div id="dfn-export-menu" role="menu" class="nha-pop no-print" style="display:none;">
        <button type="button" role="menuitem" class="nha-pop-item" data-format="print"><strong>Print / PDF</strong><small>Open the printable statement</small></button>
        <button type="button" role="menuitem" class="nha-pop-item" data-format="xlsx"><strong>Excel</strong><small>Download (.xlsx)</small></button>
    </div>

    <!-- Error banner -->
    <div id="dfn-error" class="nha-error" style="display:none;">
        <svg fill="none" viewBox="0 0 24 24" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/></svg>
        <span id="dfn-error-msg">Failed to load data.</span>
    </div>

    <!-- ── FILTERS ────────────────────────────────────────── -->
    <div class="nha-filters no-print" style="display:flex; align-items:flex-end; gap:12px;">
        <div class="nha-filter-row" style="flex:1;">
            <div class="nha-filter-group">
                <label class="nha-filter-label" for="dfn-filter-month">Month</label>
                <select id="dfn-filter-month" class="nha-filter-select"></select>
            </div>
            <div class="nha-filter-group">
                <label class="nha-filter-label" for="dfn-filter-fy">Year</label>
                <select id="dfn-filter-fy" class="nha-filter-select"></select>
            </div>
            <div class="nha-filter-group">
                <label class="nha-filter-label" for="dfn-filter-book">Book</label>
                <select id="dfn-filter-book" class="nha-filter-select">
                    <option value="">All Books (Consolidated)</option>
                </select>
            </div>
        </div>
        <button id="dfn-print" type="button" class="nha-btn-hdr" title="Print or export the statement" style="white-space:nowrap;">
            <svg width="13" height="13" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M6 9V2h12v7M6 18H4a2 2 0 01-2-2v-5a2 2 0 012-2h16a2 2 0 012 2v5a2 2 0 01-2 2h-2M6 14h12v8H6v-8z"/></svg>
            Print / Export
        </button>
        <button id="dfn-clear" type="button" class="nha-btn-hdr nha-btn-outline" title="Reset filters" style="white-space:nowrap;">Clear</button>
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
                <div>Annex A-5: Net Domestic Financing</div>
                <div id="dfn-title-book">CONSOLIDATED</div>
                <div class="nha-fs-title-sub"><span id="dfn-report-date">—</span></div>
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
                <thead id="dfn-thead">
                    <tr>
                        <th rowspan="2" style="vertical-align:bottom; width:34%;">Particulars</th>
                        <th colspan="3" class="text-center">Amounts Outstanding</th>
                        <th colspan="2" class="text-center">Flows</th>
                    </tr>
                    <tr>
                        <th class="text-end">Beg. of the Year</th>
                        <th class="text-end">Previous Month</th>
                        <th class="text-end">Current Month</th>
                        <th class="text-end">For the Month</th>
                        <th class="text-end">Year to Date</th>
                    </tr>
                </thead>
                <tbody id="dfn-tbody">
                    <tr><td colspan="6"><div class="nha-loader"><div class="nha-spinner-sm"></div> Loading…</div></td></tr>
                </tbody>
            </table>
        </div>
    </div>

    <!-- footnote -->
    <div id="dfn-footnote" class="nha-fs-note" style="display:none; margin-top:8px; font-size:12px; color:#666;">
        <em>&mdash;</em> No account is mapped in the system for this line yet; it is treated as zero.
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

</div><!-- /#dfn-root -->

<script src="https://cdnjs.cloudflare.com/ajax/libs/exceljs/4.4.0/exceljs.min.js"></script>
<script>
/* ══════════════════════════════════════════════════════════════
   DOF NET DOMESTIC FINANCING (ANNEX A-5)   prefix: dfn_
═══════════════════════════════════════════════════════════════ */

const DFN_BASE     = <?= json_encode($_dfn_api) ?>;
const DFN_API      = DFN_BASE + '/dof/net-domestic-financing';
const DFN_FY_API   = DFN_BASE + '/fiscal_year/all';
const DFN_BOOK_API = DFN_BASE + '/books/all';

const DFN_MONTHS = ['January','February','March','April','May','June','July','August','September','October','November','December'];

let dfn_books = [];
let dfn_lastData = null;

const $dfn = id => document.getElementById(id);

function dfn_authFetch(url, opts = {}) {
    const headers = { ...(opts.headers || {}) };
    const t = window.ew && window.ew.API_JWT_TOKEN;
    if (t) headers['X-Authorization'] = 'Bearer ' + t;
    return fetch(url, { credentials: 'same-origin', ...opts, headers });
}

function dfn_fmt(v) {
    if (v === null || v === undefined || v === '') return '';
    const n = Number(v);
    if (!isFinite(n)) return '';
    if (n === 0) return '-';
    const s = Math.abs(n).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    return n < 0 ? '(' + s + ')' : s;
}

async function dfn_boot() {
    dfn_loadMonths();
    await Promise.all([dfn_loadFiscalYears(), dfn_loadBooks()]);
    dfn_bindEvents();
    dfn_load();
}
if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', dfn_boot);
else dfn_boot();

function dfn_loadMonths() {
    const sel = $dfn('dfn-filter-month');
    const now = new Date().getMonth();
    sel.innerHTML = DFN_MONTHS.map((m, i) => `<option value="${i + 1}"${i === now ? ' selected' : ''}>${m}</option>`).join('');
}

function dfn_bindEvents() {
    $dfn('dfn-filter-month').addEventListener('change', dfn_load);
    $dfn('dfn-filter-fy').addEventListener('change', dfn_load);
    $dfn('dfn-filter-book').addEventListener('change', dfn_load);
    $dfn('dfn-refresh').addEventListener('click', dfn_load);
    $dfn('dfn-clear').addEventListener('click', () => {
        $dfn('dfn-filter-fy').value = new Date().getFullYear();
        $dfn('dfn-filter-month').value = new Date().getMonth() + 1;
        $dfn('dfn-filter-book').value = '';
        dfn_load();
    });

    const menu = $dfn('dfn-export-menu');
    $dfn('dfn-print').addEventListener('click', (e) => {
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
            else dfn_exportExcel();
        });
    });
}

async function dfn_loadFiscalYears() {
    const sel = $dfn('dfn-filter-fy');
    const cur = new Date().getFullYear();
    try {
        const res = await dfn_authFetch(DFN_FY_API);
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

async function dfn_loadBooks() {
    const sel = $dfn('dfn-filter-book');
    try {
        const res = await dfn_authFetch(DFN_BOOK_API);
        const json = await res.json();
        dfn_books = json.data || json || [];
        sel.innerHTML = '<option value="">All Books (Consolidated)</option>' +
            dfn_books.map(b => `<option value="${b.book_id}">${b.name}</option>`).join('');
    } catch (e) { /* keep default */ }
}

async function dfn_load() {
    dfn_hideError();
    const month = $dfn('dfn-filter-month').value;
    const fy = $dfn('dfn-filter-fy').value;
    const bookId = $dfn('dfn-filter-book').value;
    $dfn('dfn-tbody').innerHTML = '<tr><td colspan="6"><div class="nha-loader"><div class="nha-spinner-sm"></div> Loading…</div></td></tr>';

    const qs = new URLSearchParams();
    if (fy) qs.set('fiscal_yr', fy);
    if (month) qs.set('month', month);
    if (bookId) qs.set('book_id', bookId);

    try {
        const res = await dfn_authFetch(DFN_API + '?' + qs.toString());
        const json = await res.json();
        if (!json.success) throw new Error(json.message || 'Request failed');
        dfn_lastData = json.data;
        dfn_render(json.data);
    } catch (e) {
        dfn_showError(e.message || 'Failed to load the statement.');
        $dfn('dfn-tbody').innerHTML = '';
    }
}

function dfn_dash(r, key) { return r.no_source ? '<span title="No account mapped">&mdash;</span>' : dfn_fmt(r[key]); }

function dfn_render(data) {
    const rows = data.rows || [];
    const html = rows.map(r => {
        if (r.kind === 'heading') {
            return `<tr class="fims-rt-major"><td colspan="6"><strong>${r.label}</strong></td></tr>`;
        }
        if (r.kind === 'subheading') {
            return `<tr><td colspan="6" style="padding-left:${12 + (r.indent || 1) * 12}px; font-style:italic;">${r.label}</td></tr>`;
        }
        const pad = 12 + (r.indent || 1) * 16;
        return `<tr>
            <td style="padding-left:${pad}px;">${r.label}</td>
            <td class="text-end">${dfn_dash(r, 'beg_year')}</td>
            <td class="text-end">${dfn_dash(r, 'prev_month')}</td>
            <td class="text-end">${dfn_dash(r, 'curr_month')}</td>
            <td class="text-end">${dfn_dash(r, 'flow_month')}</td>
            <td class="text-end">${dfn_dash(r, 'flow_ytd')}</td>
        </tr>`;
    }).join('');

    $dfn('dfn-tbody').innerHTML = html || '<tr><td colspan="6" class="text-center" style="padding:20px; color:#999;">No data for this period.</td></tr>';
    $dfn('dfn-footnote').style.display = data.has_no_source ? 'block' : 'none';

    const bookSel = $dfn('dfn-filter-book');
    const bookName = bookSel.value ? (bookSel.options[bookSel.selectedIndex].text || '') : 'CONSOLIDATED';
    $dfn('dfn-title-book').textContent = bookName.toUpperCase();
    $dfn('dfn-report-date').textContent = 'For the Month of ' + (DFN_MONTHS[(data.month || 1) - 1] || '') + ' ' + (data.fiscal_yr || '');
}

function dfn_showError(msg) { $dfn('dfn-error-msg').textContent = msg; $dfn('dfn-error').style.display = 'flex'; }
function dfn_hideError() { $dfn('dfn-error').style.display = 'none'; }

/* ── Excel export (client-side, ExcelJS) ───────────────────── */
async function dfn_exportExcel() {
    if (!dfn_lastData || typeof ExcelJS === 'undefined') { window.print(); return; }
    const d = dfn_lastData;
    const wb = new ExcelJS.Workbook();
    const ws = wb.addWorksheet('Net Domestic Financing');
    ws.columns = [{ width: 44 }, { width: 18 }, { width: 18 }, { width: 18 }, { width: 18 }, { width: 18 }];
    const bookSel = $dfn('dfn-filter-book');
    const bookName = bookSel.value ? bookSel.options[bookSel.selectedIndex].text : 'Consolidated';

    const title = (t) => {
        const row = ws.addRow([t]);
        ws.mergeCells(`A${row.number}:F${row.number}`);
        row.getCell(1).alignment = { horizontal: 'center' };
        row.getCell(1).font = { bold: true };
    };
    title('OFFICE OF THE PRESIDENT');
    title('NATIONAL HOUSING AUTHORITY');
    title('Annex A-5: Net Domestic Financing');
    title(bookName.toUpperCase());
    title('For the Month of ' + (DFN_MONTHS[(d.month || 1) - 1] || '') + ' ' + (d.fiscal_yr || ''));
    ws.addRow([]);

    const h1 = ws.addRow(['', 'Amounts Outstanding', '', '', 'Flows', '']);
    const h2 = ws.addRow(['Particulars', 'Beg. of the Year', 'Previous Month', 'Current Month', 'For the Month', 'Year to Date']);
    [h1, h2].forEach(h => h.font = { bold: true });
    ws.mergeCells(`B${h1.number}:D${h1.number}`); ws.mergeCells(`E${h1.number}:F${h1.number}`);
    h1.getCell(2).alignment = { horizontal: 'center' }; h1.getCell(5).alignment = { horizontal: 'center' };

    const numFmt = '#,##0.00;(#,##0.00)';
    (d.rows || []).forEach(r => {
        if (r.kind === 'heading') { const row = ws.addRow([r.label]); row.font = { bold: true }; return; }
        if (r.kind === 'subheading') { const row = ws.addRow(['  ' + r.label]); row.getCell(1).font = { italic: true }; return; }
        const vals = r.no_source ? ['—', '—', '—', '—', '—'] : [r.beg_year, r.prev_month, r.curr_month, r.flow_month, r.flow_ytd];
        const row = ws.addRow(['    ' + r.label, ...vals]);
        [2, 3, 4, 5, 6].forEach(c => { if (typeof row.getCell(c).value === 'number') row.getCell(c).numFmt = numFmt; });
    });

    const buf = await wb.xlsx.writeBuffer();
    const blob = new Blob([buf], { type: 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' });
    const a = document.createElement('a');
    a.href = URL.createObjectURL(blob);
    a.download = `DOF_NetDomesticFinancing_${bookName.replace(/\s+/g, '_')}_${d.fiscal_yr || ''}_${String(d.month || '').padStart(2, '0')}.xlsx`;
    a.click();
    URL.revokeObjectURL(a.href);
}
</script>
