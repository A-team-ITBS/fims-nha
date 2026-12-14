<?php
namespace PHPMaker2024\FIMS;
@session_start();

// Statement of Comparison of Budget and Actual Amounts (SCBAA) — one fiscal year, by RECEIPTS and
// PAYMENTS, with Original Budget / Final Budget / Actual Amounts (comparable basis) / Difference.
// Actuals are read from every POSTED JEV in fims.general_ledger; the budget columns come from
// fims.budget_line_items (Payments) and fims.fund_tracking SARO/NCA (subsidy) — see ScbaaService.php.
// Read-only. Served via GET /scbaa.
$_sb_api = rtrim((string) Config('API.FIMS_URL'), '/');
$_sb_api = preg_match('~/api$~', $_sb_api) ? $_sb_api : $_sb_api . '/api';
?>

<link rel="stylesheet" href="/_shared/css/nha-fims.css?v=<?= @filemtime($_SERVER['DOCUMENT_ROOT'] . '/_shared/css/nha-fims.css') ?>" />

<div id="sb-root" class="nha-root nha-fs">

    <!-- ── HEADER ─────────────────────────────────────────── -->
    <div class="app-page-header no-print">
        <div class="app-page-header-icon">
            <svg width="22" height="22" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                <path stroke-linecap="round" stroke-linejoin="round" d="M9 17V7m0 10a2 2 0 01-2 2H5a2 2 0 01-2-2V7a2 2 0 012-2h2a2 2 0 012 2m0 10a2 2 0 002 2h2a2 2 0 002-2M9 7a2 2 0 012-2h2a2 2 0 012 2m0 10V7m0 10a2 2 0 002 2h2a2 2 0 002-2V7a2 2 0 00-2-2h-2a2 2 0 00-2 2"/>
            </svg>
        </div>
        <div>
            <h1 class="app-page-title">Statement of Comparison of Budget and Actual Amount</h1>
            <p class="app-page-subtitle">Compares the approved budget against actual receipts and payments for the selected fiscal year.
                Actual amounts are taken from POSTED journal entries in the General Ledger. The budget columns are read from the
                approved budget line items (Payments) and SARO/NCA fund releases (Assistance and Subsidy). Receipts that have no
                budget source in the system (own-income targets) print a dash and are counted as zero in the totals.</p>
        </div>
        <div class="app-page-header-actions">
            <button id="sb-refresh" type="button" class="nha-btn-hdr" title="Refresh">
                <svg width="13" height="13" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/></svg>
                Refresh
            </button>
        </div>
    </div>

    <!-- Format menu of the Print / Export button -->
    <div id="sb-export-menu" role="menu" class="nha-pop no-print" style="display:none;">
        <button type="button" role="menuitem" class="nha-pop-item" data-format="print"><strong>Print / PDF</strong><small>Open the printable statement</small></button>
        <button type="button" role="menuitem" class="nha-pop-item" data-format="xlsx"><strong>Excel</strong><small>Download (.xlsx)</small></button>
    </div>

    <!-- Error banner -->
    <div id="sb-error" class="nha-error" style="display:none;">
        <svg fill="none" viewBox="0 0 24 24" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/></svg>
        <span id="sb-error-msg">Failed to load data.</span>
    </div>

    <!-- ── FILTERS ────────────────────────────────────────── -->
    <div class="nha-filters no-print" style="display:flex; align-items:flex-end; gap:12px;">
        <div class="nha-filter-row" style="flex:1;">
            <div class="nha-filter-group">
                <label class="nha-filter-label" for="sb-filter-fy">Fiscal Year</label>
                <select id="sb-filter-fy" class="nha-filter-select"></select>
            </div>
            <div class="nha-filter-group">
                <label class="nha-filter-label" for="sb-filter-book">Book</label>
                <select id="sb-filter-book" class="nha-filter-select">
                    <option value="">All Books (Consolidated)</option>
                </select>
            </div>
        </div>
        <button id="sb-print" type="button" class="nha-btn-hdr" title="Print or export the statement" style="white-space:nowrap;">
            <svg width="13" height="13" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M6 9V2h12v7M6 18H4a2 2 0 01-2-2v-5a2 2 0 012-2h16a2 2 0 012 2v5a2 2 0 01-2 2h-2M6 14h12v8H6v-8z"/></svg>
            Print / Export
        </button>
        <button id="sb-clear" type="button" class="nha-btn-hdr nha-btn-outline" title="Reset filters" style="white-space:nowrap;">Clear</button>
    </div>

    <!-- ── REPORT LETTERHEAD (shown only on print) ────────── -->
    <div class="nha-fs-lh nha-fs-print-only" style="display:none;">
        <table><tr>
            <td class="nha-fs-lh-l">
                <img src="/_shared/images/letterhead/nha-logo.png" alt="NHA" class="nha-fs-lh-logo">
            </td>
            <td class="nha-fs-title nha-fs-lh-c">
                <div>NATIONAL HOUSING AUTHORITY</div>
                <div>STATEMENT OF COMPARISON OF BUDGET AND ACTUAL AMOUNT</div>
                <div id="sb-title-book">CONSOLIDATED</div>
                <div class="nha-fs-title-sub"><span id="sb-report-date">—</span></div>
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
                <thead id="sb-thead">
                    <tr>
                        <th rowspan="2" style="vertical-align:bottom;">Particulars</th>
                        <th colspan="2" class="text-center">Budgeted Amounts</th>
                        <th rowspan="2" class="text-end" style="vertical-align:bottom;">Actual Amounts on Comparable Basis</th>
                        <th rowspan="2" class="text-end" style="vertical-align:bottom;">Difference Final Budget and Actual</th>
                    </tr>
                    <tr>
                        <th class="text-end">Original</th>
                        <th class="text-end">Final</th>
                    </tr>
                </thead>
                <tbody id="sb-tbody">
                    <tr><td colspan="5"><div class="nha-loader"><div class="nha-spinner-sm"></div> Loading…</div></td></tr>
                </tbody>
            </table>
        </div>
    </div>

    <!-- footnote -->
    <div id="sb-footnote" class="nha-fs-note" style="display:none; margin-top:8px; font-size:12px; color:#666;">
        <em>&mdash;</em> No budget source exists in the system for this line (own-income receipts are not budgeted as line items); it is treated as zero in the totals.
    </div>

    <!-- ── CERTIFICATION / SIGNATORIES (shown only on print) ─ -->
    <div class="nha-fs-cert nha-fs-print-only" style="display:none;">
        <table style="width:100%; margin-top:28px; border-collapse:collapse;">
            <tr>
                <td style="width:50%; padding:6px 20px; vertical-align:top;">Certified Correct:</td>
                <td style="width:50%; padding:6px 20px; vertical-align:top;">Recommending Approval:</td>
            </tr>
            <tr>
                <td style="padding:36px 20px 0; text-align:center; vertical-align:bottom;">
                    <div style="font-weight:700; border-top:1px solid #000; padding-top:4px;">Signature Over Printed Name</div>
                    <div>Officer-In-Charge</div>
                    <div>Accounting Department</div>
                </td>
                <td style="padding:36px 20px 0; text-align:center; vertical-align:bottom;">
                    <div style="font-weight:700; border-top:1px solid #000; padding-top:4px;">Signature Over Printed Name</div>
                    <div>Officer-In-Charge</div>
                    <div>Financial Services Group</div>
                </td>
            </tr>
        </table>
    </div>

</div><!-- /#sb-root -->

<script src="https://cdnjs.cloudflare.com/ajax/libs/exceljs/4.4.0/exceljs.min.js"></script>
<script>
/* ══════════════════════════════════════════════════════════════
   STATEMENT OF COMPARISON OF BUDGET AND ACTUAL AMOUNT   prefix: sb_
═══════════════════════════════════════════════════════════════ */

const SB_BASE     = <?= json_encode($_sb_api) ?>;
const SB_API      = SB_BASE + '/scbaa';
const SB_FY_API   = SB_BASE + '/fiscal_year/all';
const SB_BOOK_API = SB_BASE + '/books/all';

let sb_books = [];
let sb_lastData = null;

const $sb = id => document.getElementById(id);

function sb_authFetch(url, opts = {}) {
    const headers = { ...(opts.headers || {}) };
    const t = window.ew && window.ew.API_JWT_TOKEN;
    if (t) headers['X-Authorization'] = 'Bearer ' + t;
    return fetch(url, { credentials: 'same-origin', ...opts, headers });
}

/* Accounting format: 1,234.56 ; negatives in parentheses; null/blank budget → '' */
function sb_fmt(v, blankIfNull = false) {
    if (v === null || v === undefined || (blankIfNull && v === '')) return '';
    const n = Number(v);
    if (!isFinite(n)) return '';
    if (n === 0) return '-';
    const s = Math.abs(n).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    return n < 0 ? '(' + s + ')' : s;
}

async function sb_boot() {
    await Promise.all([sb_loadFiscalYears(), sb_loadBooks()]);
    sb_bindEvents();
    sb_load();
}
if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', sb_boot);
else sb_boot();

function sb_bindEvents() {
    $sb('sb-filter-fy').addEventListener('change', sb_load);
    $sb('sb-filter-book').addEventListener('change', sb_load);
    $sb('sb-refresh').addEventListener('click', sb_load);
    $sb('sb-clear').addEventListener('click', () => {
        const fy = $sb('sb-filter-fy');
        const cur = String(new Date().getFullYear());
        if ([...fy.options].some(o => o.value === cur)) fy.value = cur;
        else if (fy.options.length) fy.selectedIndex = 0;
        $sb('sb-filter-book').value = '';
        sb_load();
    });

    // Print / Export popup menu
    const menu = $sb('sb-export-menu');
    $sb('sb-print').addEventListener('click', (e) => {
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
            else sb_exportExcel();
        });
    });
}

async function sb_loadFiscalYears() {
    const sel = $sb('sb-filter-fy');
    const cur = new Date().getFullYear();
    try {
        const res = await sb_authFetch(SB_FY_API);
        const json = await res.json();
        const years = (json.data || json || []).map(r => r.fiscal_yr ?? r.year ?? r).filter(Boolean).map(Number);
        years.push(cur); // always offer the current year
        const uniq = [...new Set(years)].sort((a, b) => b - a);
        sel.innerHTML = uniq.map(y => `<option value="${y}">${y}</option>`).join('');
    } catch (e) {
        sel.innerHTML = `<option value="${cur}">${cur}</option>`;
    }
    sel.value = String(cur); // default to the current year
}

async function sb_loadBooks() {
    const sel = $sb('sb-filter-book');
    try {
        const res = await sb_authFetch(SB_BOOK_API);
        const json = await res.json();
        sb_books = json.data || json || [];
        sel.innerHTML = '<option value="">All Books (Consolidated)</option>' +
            sb_books.map(b => `<option value="${b.book_id}">${b.name}</option>`).join('');
    } catch (e) { /* keep default */ }
}

async function sb_load() {
    sb_hideError();
    const fy = $sb('sb-filter-fy').value;
    const bookId = $sb('sb-filter-book').value;
    $sb('sb-tbody').innerHTML = '<tr><td colspan="5"><div class="nha-loader"><div class="nha-spinner-sm"></div> Loading…</div></td></tr>';

    const qs = new URLSearchParams();
    if (fy) qs.set('fiscal_yr', fy);
    if (bookId) qs.set('book_id', bookId);

    try {
        const res = await sb_authFetch(SB_API + '?' + qs.toString());
        const json = await res.json();
        if (!json.success) throw new Error(json.message || 'Request failed');
        sb_lastData = json.data;
        sb_render(json.data);
    } catch (e) {
        sb_showError(e.message || 'Failed to load the statement.');
        $sb('sb-tbody').innerHTML = '';
    }
}

function sb_render(data) {
    const rows = data.rows || [];
    const html = rows.map(r => {
        if (r.kind === 'section') {
            return `<tr class="fims-rt-major"><td colspan="5"><strong>${r.label}</strong></td></tr>`;
        }
        if (r.kind === 'line') {
            const orig = r.no_budget ? '<span title="No budget source">&mdash;</span>' : sb_fmt(r.original);
            const fin  = r.no_budget ? '<span title="No budget source">&mdash;</span>' : sb_fmt(r.final);
            return `<tr>
                <td style="padding-left:24px;">${r.label}</td>
                <td class="text-end">${orig}</td>
                <td class="text-end">${fin}</td>
                <td class="text-end">${sb_fmt(r.actual)}</td>
                <td class="text-end">${sb_fmt(r.difference)}</td>
            </tr>`;
        }
        if (r.kind === 'total') {
            return `<tr class="fims-rt-subtotal" style="font-weight:700; border-top:1px solid #999;">
                <td style="padding-left:40px;">${r.label}</td>
                <td class="text-end">${sb_fmt(r.original)}</td>
                <td class="text-end">${sb_fmt(r.final)}</td>
                <td class="text-end">${sb_fmt(r.actual)}</td>
                <td class="text-end">${sb_fmt(r.difference)}</td>
            </tr>`;
        }
        if (r.kind === 'net') {
            return `<tr class="fims-rt-grand" style="font-weight:700; border-top:2px solid #333; border-bottom:2px double #333;">
                <td>${r.label}</td>
                <td class="text-end">${sb_fmt(r.original)}</td>
                <td class="text-end">${sb_fmt(r.final)}</td>
                <td class="text-end">${sb_fmt(r.actual)}</td>
                <td class="text-end">${sb_fmt(r.difference)}</td>
            </tr>`;
        }
        return '';
    }).join('');

    $sb('sb-tbody').innerHTML = html || '<tr><td colspan="5" class="text-center" style="padding:20px; color:#999;">No data for this period.</td></tr>';
    $sb('sb-footnote').style.display = data.has_no_budget ? 'block' : 'none';

    // Print header context
    const bookSel = $sb('sb-filter-book');
    const bookName = bookSel.value ? (bookSel.options[bookSel.selectedIndex].text || '') : 'CONSOLIDATED';
    $sb('sb-title-book').textContent = bookName.toUpperCase();
    $sb('sb-report-date').textContent = 'For the Year Ended December 31, ' + (data.fiscal_yr || '');
}

function sb_showError(msg) { $sb('sb-error-msg').textContent = msg; $sb('sb-error').style.display = 'flex'; }
function sb_hideError() { $sb('sb-error').style.display = 'none'; }

/* ── Excel export (client-side, ExcelJS) ───────────────────── */
async function sb_exportExcel() {
    if (!sb_lastData || typeof ExcelJS === 'undefined') { window.print(); return; }
    const d = sb_lastData;
    const wb = new ExcelJS.Workbook();
    const ws = wb.addWorksheet('SCBAA');
    ws.columns = [
        { width: 48 }, { width: 20 }, { width: 20 }, { width: 22 }, { width: 22 },
    ];
    const bookSel = $sb('sb-filter-book');
    const bookName = bookSel.value ? bookSel.options[bookSel.selectedIndex].text : 'Consolidated';

    const title = (t, merge) => {
        const row = ws.addRow([t]);
        ws.mergeCells(`A${row.number}:E${row.number}`);
        row.getCell(1).alignment = { horizontal: 'center' };
        row.getCell(1).font = { bold: true };
        return row;
    };
    title('NATIONAL HOUSING AUTHORITY');
    title('STATEMENT OF COMPARISON OF BUDGET AND ACTUAL AMOUNT');
    title(bookName.toUpperCase());
    title('For the Year Ended December 31, ' + (d.fiscal_yr || ''));
    ws.addRow([]);

    const hdr1 = ws.addRow(['', 'Budgeted Amounts', '', 'Actual Amounts on', 'Difference Final']);
    const hdr2 = ws.addRow(['Particulars', 'Original', 'Final', 'Comparable Basis', 'Budget and Actual']);
    [hdr1, hdr2].forEach(h => h.font = { bold: true });
    ws.mergeCells(`B${hdr1.number}:C${hdr1.number}`);
    hdr1.getCell(2).alignment = { horizontal: 'center' };

    const numFmt = '#,##0.00;(#,##0.00)';
    (d.rows || []).forEach(r => {
        if (r.kind === 'section') {
            const row = ws.addRow([r.label]);
            row.getCell(1).font = { bold: true };
            return;
        }
        const orig = r.no_budget ? '—' : (r.original ?? '');
        const fin  = r.no_budget ? '—' : (r.final ?? '');
        const row = ws.addRow(['    ' + r.label, orig, fin, r.actual ?? '', r.difference ?? '']);
        [2, 3, 4, 5].forEach(c => { if (typeof row.getCell(c).value === 'number') row.getCell(c).numFmt = numFmt; });
        if (r.kind === 'total' || r.kind === 'net') row.font = { bold: true };
        if (r.kind === 'net') row.getCell(1).value = r.label;
    });

    const buf = await wb.xlsx.writeBuffer();
    const blob = new Blob([buf], { type: 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' });
    const a = document.createElement('a');
    a.href = URL.createObjectURL(blob);
    a.download = `SCBAA_${bookName.replace(/\s+/g, '_')}_${d.fiscal_yr || ''}.xlsx`;
    a.click();
    URL.revokeObjectURL(a.href);
}
</script>
