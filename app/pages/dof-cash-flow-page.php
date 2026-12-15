<?php
namespace PHPMaker2024\FIMS;
@session_start();

// DOF Statement of Cash Flow (treasury, cash-basis) — one month, Beginning Balance + Cash Inflow
// (Operating / Other Receipts) − Cash Outflow (Current / Other Current Expenditures, Reversions,
// Dividends, Capital Expenditures) → Ending Balance. Actuals are read from every POSTED JEV in
// fims.general_ledger for the chosen month; lines with no mapped account print a dash. Read-only.
// Served via GET /dof/cash-flow. See DofCashFlowService.php.
$_dcf_api = rtrim((string) Config('API.FIMS_URL'), '/');
$_dcf_api = preg_match('~/api$~', $_dcf_api) ? $_dcf_api : $_dcf_api . '/api';
?>

<link rel="stylesheet" href="/_shared/css/nha-fims.css?v=<?= @filemtime($_SERVER['DOCUMENT_ROOT'] . '/_shared/css/nha-fims.css') ?>" />

<div id="dcf-root" class="nha-root nha-fs">

    <!-- ── HEADER ─────────────────────────────────────────── -->
    <div class="app-page-header no-print">
        <div class="app-page-header-icon">
            <svg width="22" height="22" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                <path stroke-linecap="round" stroke-linejoin="round" d="M3 10h18M7 15h1m4 0h1m-7 4h12a3 3 0 003-3V8a3 3 0 00-3-3H6a3 3 0 00-3 3v8a3 3 0 003 3z"/>
            </svg>
        </div>
        <div>
            <h1 class="app-page-title">Statement of Cash Flow <span style="font-weight:500; color:#888;">(DOF Format)</span></h1>
            <p class="app-page-subtitle">The Department of Finance / Bureau of the Treasury cash-basis monthly cash-flow report:
                Beginning Balance, cash inflows (operating and other receipts), cash outflows (current, other current and capital
                expenditures), and Ending Balance. Amounts are taken from POSTED journal entries in the General Ledger for the
                selected month. Lines that have no mapped account in the system print a dash and are counted as zero.</p>
        </div>
        <div class="app-page-header-actions">
            <button id="dcf-refresh" type="button" class="nha-btn-hdr" title="Refresh">
                <svg width="13" height="13" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/></svg>
                Refresh
            </button>
        </div>
    </div>

    <!-- Format menu of the Print / Export button -->
    <div id="dcf-export-menu" role="menu" class="nha-pop no-print" style="display:none;">
        <button type="button" role="menuitem" class="nha-pop-item" data-format="print"><strong>Print / PDF</strong><small>Open the printable statement</small></button>
        <button type="button" role="menuitem" class="nha-pop-item" data-format="xlsx"><strong>Excel</strong><small>Download (.xlsx)</small></button>
    </div>

    <!-- Error banner -->
    <div id="dcf-error" class="nha-error" style="display:none;">
        <svg fill="none" viewBox="0 0 24 24" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/></svg>
        <span id="dcf-error-msg">Failed to load data.</span>
    </div>

    <!-- ── FILTERS ────────────────────────────────────────── -->
    <div class="nha-filters no-print" style="display:flex; align-items:flex-end; gap:12px;">
        <div class="nha-filter-row" style="flex:1;">
            <div class="nha-filter-group">
                <label class="nha-filter-label" for="dcf-filter-month">Month</label>
                <select id="dcf-filter-month" class="nha-filter-select"></select>
            </div>
            <div class="nha-filter-group">
                <label class="nha-filter-label" for="dcf-filter-fy">Year</label>
                <select id="dcf-filter-fy" class="nha-filter-select"></select>
            </div>
            <div class="nha-filter-group">
                <label class="nha-filter-label" for="dcf-filter-book">Book</label>
                <select id="dcf-filter-book" class="nha-filter-select">
                    <option value="">All Books (Consolidated)</option>
                </select>
            </div>
        </div>
        <button id="dcf-print" type="button" class="nha-btn-hdr" title="Print or export the statement" style="white-space:nowrap;">
            <svg width="13" height="13" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M6 9V2h12v7M6 18H4a2 2 0 01-2-2v-5a2 2 0 012-2h16a2 2 0 012 2v5a2 2 0 01-2 2h-2M6 14h12v8H6v-8z"/></svg>
            Print / Export
        </button>
        <button id="dcf-clear" type="button" class="nha-btn-hdr nha-btn-outline" title="Reset filters" style="white-space:nowrap;">Clear</button>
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
                <div>STATEMENT OF CASH FLOW</div>
                <div id="dcf-title-book">CONSOLIDATED</div>
                <div class="nha-fs-title-sub"><span id="dcf-report-date">—</span></div>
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
                <thead id="dcf-thead">
                    <tr>
                        <th style="width:60%;">Particulars</th>
                        <th class="text-end">Amount</th>
                        <th class="text-end">Total</th>
                    </tr>
                </thead>
                <tbody id="dcf-tbody">
                    <tr><td colspan="3"><div class="nha-loader"><div class="nha-spinner-sm"></div> Loading…</div></td></tr>
                </tbody>
            </table>
        </div>
    </div>

    <!-- footnote -->
    <div id="dcf-footnote" class="nha-fs-note" style="display:none; margin-top:8px; font-size:12px; color:#666;">
        <em>&mdash;</em> No account is mapped in the system for this line yet; it is treated as zero in the totals.
    </div>

    <!-- ── CERTIFICATION / SIGNATORIES (shown only on print) ─ -->
    <div class="nha-fs-cert nha-fs-print-only" style="display:none;">
        <table style="width:100%; margin-top:28px; border-collapse:collapse;">
            <tr>
                <td style="width:50%; padding:6px 20px; vertical-align:top;">Certified Correct:</td>
                <td style="width:50%; padding:6px 20px; vertical-align:top;">Approved By:</td>
            </tr>
            <tr>
                <td style="padding:36px 20px 0; text-align:center; vertical-align:bottom;">
                    <div style="font-weight:700; border-top:1px solid #000; padding-top:4px;">Signature Over Printed Name</div>
                    <div>Department Manager</div>
                    <div>Accounting Department</div>
                </td>
                <td style="padding:36px 20px 0; text-align:center; vertical-align:bottom;">
                    <div style="font-weight:700; border-top:1px solid #000; padding-top:4px;">Signature Over Printed Name</div>
                    <div>General Manager</div>
                </td>
            </tr>
        </table>
    </div>

</div><!-- /#dcf-root -->

<script src="https://cdnjs.cloudflare.com/ajax/libs/exceljs/4.4.0/exceljs.min.js"></script>
<script>
/* ══════════════════════════════════════════════════════════════
   DOF STATEMENT OF CASH FLOW   prefix: dcf_
═══════════════════════════════════════════════════════════════ */

const DCF_BASE     = <?= json_encode($_dcf_api) ?>;
const DCF_API      = DCF_BASE + '/dof/cash-flow';
const DCF_FY_API   = DCF_BASE + '/fiscal_year/all';
const DCF_BOOK_API = DCF_BASE + '/books/all';

const DCF_MONTHS = ['January','February','March','April','May','June','July','August','September','October','November','December'];

let dcf_books = [];
let dcf_lastData = null;

const $dcf = id => document.getElementById(id);

function dcf_authFetch(url, opts = {}) {
    const headers = { ...(opts.headers || {}) };
    const t = window.ew && window.ew.API_JWT_TOKEN;
    if (t) headers['X-Authorization'] = 'Bearer ' + t;
    return fetch(url, { credentials: 'same-origin', ...opts, headers });
}

/* Accounting format: 1,234.56 ; negatives in parentheses; zero → '-' */
function dcf_fmt(v) {
    if (v === null || v === undefined || v === '') return '';
    const n = Number(v);
    if (!isFinite(n)) return '';
    if (n === 0) return '-';
    const s = Math.abs(n).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    return n < 0 ? '(' + s + ')' : s;
}

async function dcf_boot() {
    dcf_loadMonths();
    await Promise.all([dcf_loadFiscalYears(), dcf_loadBooks()]);
    dcf_bindEvents();
    dcf_load();
}
if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', dcf_boot);
else dcf_boot();

function dcf_loadMonths() {
    const sel = $dcf('dcf-filter-month');
    const now = new Date().getMonth(); // 0-based
    sel.innerHTML = DCF_MONTHS.map((m, i) => `<option value="${i + 1}"${i === now ? ' selected' : ''}>${m}</option>`).join('');
}

function dcf_bindEvents() {
    $dcf('dcf-filter-month').addEventListener('change', dcf_load);
    $dcf('dcf-filter-fy').addEventListener('change', dcf_load);
    $dcf('dcf-filter-book').addEventListener('change', dcf_load);
    $dcf('dcf-refresh').addEventListener('click', dcf_load);
    $dcf('dcf-clear').addEventListener('click', () => {
        $dcf('dcf-filter-fy').value = new Date().getFullYear();
        $dcf('dcf-filter-month').value = new Date().getMonth() + 1;
        $dcf('dcf-filter-book').value = '';
        dcf_load();
    });

    const menu = $dcf('dcf-export-menu');
    $dcf('dcf-print').addEventListener('click', (e) => {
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
            else dcf_exportExcel();
        });
    });
}

async function dcf_loadFiscalYears() {
    const sel = $dcf('dcf-filter-fy');
    const cur = new Date().getFullYear();
    try {
        const res = await dcf_authFetch(DCF_FY_API);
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

async function dcf_loadBooks() {
    const sel = $dcf('dcf-filter-book');
    try {
        const res = await dcf_authFetch(DCF_BOOK_API);
        const json = await res.json();
        dcf_books = json.data || json || [];
        sel.innerHTML = '<option value="">All Books (Consolidated)</option>' +
            dcf_books.map(b => `<option value="${b.book_id}">${b.name}</option>`).join('');
    } catch (e) { /* keep default */ }
}

async function dcf_load() {
    dcf_hideError();
    const month = $dcf('dcf-filter-month').value;
    const fy = $dcf('dcf-filter-fy').value;
    const bookId = $dcf('dcf-filter-book').value;
    $dcf('dcf-tbody').innerHTML = '<tr><td colspan="3"><div class="nha-loader"><div class="nha-spinner-sm"></div> Loading…</div></td></tr>';

    const qs = new URLSearchParams();
    if (fy) qs.set('fiscal_yr', fy);
    if (month) qs.set('month', month);
    if (bookId) qs.set('book_id', bookId);

    try {
        const res = await dcf_authFetch(DCF_API + '?' + qs.toString());
        const json = await res.json();
        if (!json.success) throw new Error(json.message || 'Request failed');
        dcf_lastData = json.data;
        dcf_render(json.data);
    } catch (e) {
        dcf_showError(e.message || 'Failed to load the statement.');
        $dcf('dcf-tbody').innerHTML = '';
    }
}

function dcf_render(data) {
    const rows = data.rows || [];
    const html = rows.map(r => {
        switch (r.kind) {
            case 'begin':
                return `<tr class="fims-rt-major" style="font-weight:600;">
                    <td>${r.label}</td><td></td><td class="text-end">${dcf_fmt(r.amount)}</td></tr>`;
            case 'heading':
                return `<tr class="fims-rt-major"><td colspan="3"><strong>${r.label}</strong></td></tr>`;
            case 'group':
                return `<tr><td style="padding-left:24px; font-style:italic;">${r.label}:</td><td></td><td></td></tr>`;
            case 'line': {
                const amt = r.no_source ? '<span title="No account mapped">&mdash;</span>' : dcf_fmt(r.amount);
                return `<tr><td style="padding-left:44px;">${r.label}</td><td class="text-end">${amt}</td><td></td></tr>`;
            }
            case 'subtotal':
                return `<tr style="border-top:1px solid #ccc;"><td style="padding-left:24px;">${r.label}</td><td></td><td class="text-end">${dcf_fmt(r.amount)}</td></tr>`;
            case 'total':
                return `<tr class="fims-rt-subtotal" style="font-weight:700; border-top:1px solid #999;"><td>${r.label}</td><td></td><td class="text-end">${dcf_fmt(r.amount)}</td></tr>`;
            case 'available':
                return `<tr style="font-weight:700;"><td>${r.label}</td><td></td><td class="text-end">${dcf_fmt(r.amount)}</td></tr>`;
            case 'ending':
                return `<tr class="fims-rt-grand" style="font-weight:700; border-top:2px solid #333; border-bottom:2px double #333;"><td>${r.label}</td><td></td><td class="text-end">${dcf_fmt(r.amount)}</td></tr>`;
            default:
                return '';
        }
    }).join('');

    $dcf('dcf-tbody').innerHTML = html || '<tr><td colspan="3" class="text-center" style="padding:20px; color:#999;">No data for this period.</td></tr>';
    $dcf('dcf-footnote').style.display = data.has_no_source ? 'block' : 'none';

    const bookSel = $dcf('dcf-filter-book');
    const bookName = bookSel.value ? (bookSel.options[bookSel.selectedIndex].text || '') : 'CONSOLIDATED';
    $dcf('dcf-title-book').textContent = bookName.toUpperCase();
    $dcf('dcf-report-date').textContent = 'For the Month of ' + (DCF_MONTHS[(data.month || 1) - 1] || '') + ' ' + (data.fiscal_yr || '');
}

function dcf_showError(msg) { $dcf('dcf-error-msg').textContent = msg; $dcf('dcf-error').style.display = 'flex'; }
function dcf_hideError() { $dcf('dcf-error').style.display = 'none'; }

/* ── Excel export (client-side, ExcelJS) ───────────────────── */
async function dcf_exportExcel() {
    if (!dcf_lastData || typeof ExcelJS === 'undefined') { window.print(); return; }
    const d = dcf_lastData;
    const wb = new ExcelJS.Workbook();
    const ws = wb.addWorksheet('Cash Flow');
    ws.columns = [{ width: 54 }, { width: 22 }, { width: 22 }];
    const bookSel = $dcf('dcf-filter-book');
    const bookName = bookSel.value ? bookSel.options[bookSel.selectedIndex].text : 'Consolidated';

    const title = (t) => {
        const row = ws.addRow([t]);
        ws.mergeCells(`A${row.number}:C${row.number}`);
        row.getCell(1).alignment = { horizontal: 'center' };
        row.getCell(1).font = { bold: true };
    };
    title('OFFICE OF THE PRESIDENT');
    title('NATIONAL HOUSING AUTHORITY');
    title('STATEMENT OF CASH FLOW');
    title(bookName.toUpperCase());
    title('For the Month of ' + (DCF_MONTHS[(d.month || 1) - 1] || '') + ' ' + (d.fiscal_yr || ''));
    ws.addRow([]);

    const numFmt = '#,##0.00;(#,##0.00)';
    (d.rows || []).forEach(r => {
        let label = r.label, col = 3, bold = false, indent = '';
        if (r.kind === 'group') { label += ':'; indent = '  '; }
        else if (r.kind === 'line') { col = 2; indent = '    '; }
        else if (r.kind === 'subtotal') { indent = '  '; }
        else if (r.kind === 'begin' || r.kind === 'total' || r.kind === 'available' || r.kind === 'ending') bold = true;

        const cells = [indent + label, '', ''];
        if (r.kind !== 'heading' && r.kind !== 'group') {
            cells[col - 1] = r.no_source ? '—' : (r.amount ?? '');
        }
        const row = ws.addRow(cells);
        [2, 3].forEach(c => { if (typeof row.getCell(c).value === 'number') row.getCell(c).numFmt = numFmt; });
        if (bold || r.kind === 'heading') row.font = { bold: true };
    });

    const buf = await wb.xlsx.writeBuffer();
    const blob = new Blob([buf], { type: 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' });
    const a = document.createElement('a');
    a.href = URL.createObjectURL(blob);
    a.download = `DOF_CashFlow_${bookName.replace(/\s+/g, '_')}_${d.fiscal_yr || ''}_${String(d.month || '').padStart(2, '0')}.xlsx`;
    a.click();
    URL.revokeObjectURL(a.href);
}
</script>
