<?php
namespace PHPMaker2024\FIMS;
@session_start();

// Index of Payment (utilities) — per-vendor billing history: a utility company is a
// fims.vendors row (vendor_type = 'SERVICE_PROVIDER'); every DV paid to it is read as a
// line of its billing history (DV#/date/particulars/dept-project, gross, withholding tax
// 2% FT / 2% EWT / 5% VAT, net amount). No utility-account table — there is no UI anywhere
// yet to maintain account-level metadata (customer account no., meter readings), so none of
// that is modeled. Withholding tax is read live from the DV's ATC lines — see
// IndexOfPaymentService.php. Read-only. Served via GET /IndexOfPaymentPage.
$_ip_api = rtrim((string) Config('API.FIMS_URL'), '/');
$_ip_api = preg_match('~/api$~', $_ip_api) ? $_ip_api : $_ip_api . '/api';
?>

<link rel="stylesheet" href="/_shared/css/nha-fims.css?v=<?= @filemtime($_SERVER['DOCUMENT_ROOT'] . '/_shared/css/nha-fims.css') ?>" />

<style>
@media print {
    #ip-root .no-print { display: none !important; }
    #ip-root .nha-fs-print-only { display: block !important; }
    #ip-root .nha-tbl-scroll, #ip-root .nha-table-wrap { overflow: visible !important; box-shadow: none !important; border: 0 !important; }
    #ip-root .fims-report-table { border-collapse: collapse !important; width: 100%; font-size: 10px; }
    #ip-root .fims-report-table th,
    #ip-root .fims-report-table td { border: 1px solid #000 !important; padding: 2px 6px !important; background: #fff !important; color: #000 !important; }
    #ip-root .fims-report-table thead th { text-align: center; font-weight: 700; vertical-align: middle; }
    #ip-root .ip-amt { text-align: right; white-space: nowrap; }
    #ip-root tr.ip-total td { font-weight: 700; }
}
#ip-root .ip-amt { text-align: right; white-space: nowrap; }
#ip-root .fims-report-table td.ip-code { white-space: nowrap; }
#ip-root table.ip-header { width: 100%; border-collapse: collapse; margin-bottom: 14px; }
#ip-root table.ip-header th, #ip-root table.ip-header td { border: 1px solid #ddd; padding: 4px 8px; font-size: 12px; }
#ip-root table.ip-header th { background: #f3f3f3; text-align: left; width: 220px; }
</style>

<div id="ip-root" class="nha-root nha-fs">

    <div class="app-page-header no-print">
        <div class="app-page-header-icon">
            <svg width="22" height="22" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                <path stroke-linecap="round" stroke-linejoin="round" d="M13 10V3L4 14h7v7l9-11h-7z"/>
            </svg>
        </div>
        <div>
            <h1 class="app-page-title">Index of Payment</h1>
            <p class="app-page-subtitle">Per-utility-vendor billing history — DV#, date, department/project, particulars,
                withholding tax (2% FT / 2% EWT / 5% VAT), and net amount; withholding tax is read live from each DV's ATC lines.</p>
        </div>
        <div class="app-page-header-actions">
            <button id="ip-refresh" type="button" class="nha-btn-hdr" title="Refresh">
                <svg width="13" height="13" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/></svg>
                Refresh
            </button>
        </div>
    </div>

    <div id="ip-error" class="nha-error" style="display:none;">
        <svg fill="none" viewBox="0 0 24 24" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/></svg>
        <span id="ip-error-msg">Failed to load data.</span>
    </div>

    <!-- ── FILTERS ────────────────────────────────────────── -->
    <div class="nha-filters no-print" style="display:flex; align-items:flex-end; gap:12px;">
        <div class="nha-filter-row" style="flex:1;">
            <div class="nha-filter-group" style="min-width:320px;">
                <label class="nha-filter-label" for="ip-filter-vendor">Utility Vendor</label>
                <select id="ip-filter-vendor" class="nha-filter-select"></select>
            </div>
        </div>
        <button id="ip-print" type="button" class="nha-btn-hdr" title="Print or export the report" style="white-space:nowrap;">
            <svg width="13" height="13" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M6 9V2h12v7M6 18H4a2 2 0 01-2-2v-5a2 2 0 012-2h16a2 2 0 012 2v5a2 2 0 01-2 2h-2M6 14h12v8H6v-8z"/></svg>
            Print / Export
        </button>
    </div>

    <!-- Format menu of the Print / Export button -->
    <div id="ip-export-menu" role="menu" class="nha-pop no-print" style="display:none;">
        <button type="button" role="menuitem" class="nha-pop-item" data-format="print"><strong>Print / PDF</strong><small>Open the printable statement</small></button>
        <button type="button" role="menuitem" class="nha-pop-item" data-format="xlsx"><strong>Excel</strong><small>Download (.xlsx)</small></button>
    </div>

    <div id="ip-empty" class="nha-fs-note" style="display:none; padding:24px; text-align:center; color:#888;">No utility vendor selected, or the vendor has no DVs yet.</div>

    <div id="ip-content" style="display:none;">

        <!-- ── LETTERHEAD (print only) ─────────────────────── -->
        <div class="nha-fs-lh nha-fs-print-only" style="display:none;">
            <table><tr>
                <td class="nha-fs-lh-l"><img src="/_shared/images/letterhead/nha-logo.png" alt="NHA" class="nha-fs-lh-logo"></td>
                <td class="nha-fs-title nha-fs-lh-c">
                    <div>NATIONAL HOUSING AUTHORITY</div>
                    <div>INDEX OF PAYMENT</div>
                    <div id="ip-title-vendor">&mdash;</div>
                </td>
                <td class="nha-fs-lh-r">
                    <img src="/_shared/images/letterhead/pambansang-pabahay.png" alt="" class="nha-fs-lh-seal">
                    <img src="/_shared/images/letterhead/bagong-pilipinas.png" alt="" class="nha-fs-lh-seal">
                </td>
            </tr></table>
        </div>

        <!-- ── VENDOR HEADER ────────────────────────────────── -->
        <table class="ip-header">
            <tr><th>Utility Vendor</th><td id="ip-h-vendor">&mdash;</td></tr>
            <tr><th>TIN No.</th><td id="ip-h-tin">&mdash;</td></tr>
        </table>

        <!-- ── BILLING TABLE ────────────────────────────────── -->
        <div class="nha-table-wrap fims-report-table-wrap">
            <div class="nha-tbl-scroll fims-report-table-scroll">
                <table class="nha-tbl fims-report-table">
                    <thead>
                        <tr>
                            <th style="vertical-align:bottom;">DV#</th>
                            <th style="vertical-align:bottom;">Date</th>
                            <th style="vertical-align:bottom;">Department / Project</th>
                            <th style="vertical-align:bottom;">Particulars</th>
                            <th class="text-end" style="vertical-align:bottom;">Gross</th>
                            <th class="text-end" style="vertical-align:bottom;">2% FT</th>
                            <th class="text-end" style="vertical-align:bottom;">2% EWT</th>
                            <th class="text-end" style="vertical-align:bottom;">5% VAT</th>
                            <th class="text-end" style="vertical-align:bottom;">Net Amount</th>
                        </tr>
                    </thead>
                    <tbody id="ip-tbody">
                        <tr><td colspan="9"><div class="nha-loader"><div class="nha-spinner-sm"></div> Loading…</div></td></tr>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

</div><!-- /#ip-root -->

<script src="https://cdnjs.cloudflare.com/ajax/libs/exceljs/4.4.0/exceljs.min.js"></script>
<script>
/* ══════════════════════════════════════════════════════════════
   INDEX OF PAYMENT   prefix: ip_
═══════════════════════════════════════════════════════════════ */

const IP_BASE        = <?= json_encode($_ip_api) ?>;
const IP_API         = IP_BASE + '/index_of_payment';
const IP_VENDORS_API = IP_BASE + '/index_of_payment/vendors';

let ip_lastData = null;

const $ip = id => document.getElementById(id);

function ip_authFetch(url, opts = {}) {
    const headers = { ...(opts.headers || {}) };
    const t = window.ew && window.ew.API_JWT_TOKEN;
    if (t) headers['X-Authorization'] = 'Bearer ' + t;
    return fetch(url, { credentials: 'same-origin', ...opts, headers });
}

function ip_fmt(v) {
    if (v === null || v === undefined || v === '') return '';
    const n = Number(v);
    if (!isFinite(n)) return '';
    if (n === 0) return '-';
    const s = Math.abs(n).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    return n < 0 ? '(' + s + ')' : s;
}

function ip_date(v) {
    if (!v) return '';
    const d = new Date(v);
    if (isNaN(d.getTime())) return v;
    return d.toLocaleDateString('en-US', { year: 'numeric', month: 'short', day: 'numeric' });
}

async function ip_boot() {
    await ip_loadVendors();
    ip_bindEvents();
    if ($ip('ip-filter-vendor').value) ip_load();
}
if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', ip_boot);
else ip_boot();

function ip_bindEvents() {
    $ip('ip-filter-vendor').addEventListener('change', ip_load);
    $ip('ip-refresh').addEventListener('click', ip_load);

    // Print / Export popup menu
    const menu = $ip('ip-export-menu');
    $ip('ip-print').addEventListener('click', (e) => {
        e.stopPropagation();
        if (menu.style.display === 'block') { menu.style.display = 'none'; return; }
        menu.style.visibility = 'hidden';
        menu.style.display = 'block';
        const r = e.currentTarget.getBoundingClientRect();
        menu.style.top = (r.bottom + 4) + 'px';
        menu.style.left = Math.max(8, Math.min(r.right - menu.offsetWidth, window.innerWidth - menu.offsetWidth - 8)) + 'px';
        menu.style.visibility = 'visible';
    });
    document.addEventListener('click', () => { menu.style.display = 'none'; });
    menu.querySelectorAll('.nha-pop-item').forEach(btn => {
        btn.addEventListener('click', () => {
            menu.style.display = 'none';
            if (btn.dataset.format === 'print') ip_printDocument();
            else ip_exportExcel();
        });
    });
}

async function ip_loadVendors() {
    const sel = $ip('ip-filter-vendor');
    try {
        const res = await ip_authFetch(IP_VENDORS_API);
        const json = await res.json();
        if (!json.success) throw new Error(json.message || 'Failed to load utility vendors');
        const rows = json.data || [];
        sel.innerHTML = '<option value="">Select a utility vendor…</option>' +
            rows.map(r => `<option value="${r.vendor_id}">${r.vendor_name}</option>`).join('');
    } catch (e) {
        sel.innerHTML = '<option value="">Failed to load utility vendors</option>';
    }
}

async function ip_load() {
    ip_hideError();
    const vendorId = $ip('ip-filter-vendor').value;
    if (!vendorId) {
        $ip('ip-content').style.display = 'none';
        $ip('ip-empty').style.display = 'block';
        return;
    }
    $ip('ip-empty').style.display = 'none';
    $ip('ip-content').style.display = 'block';
    $ip('ip-tbody').innerHTML = '<tr><td colspan="9"><div class="nha-loader"><div class="nha-spinner-sm"></div> Loading…</div></td></tr>';

    try {
        const res = await ip_authFetch(IP_API + '?vendor_id=' + encodeURIComponent(vendorId));
        const json = await res.json();
        if (!json.success) throw new Error(json.message || 'Request failed');
        ip_lastData = json.data;
        ip_render(json.data);
    } catch (e) {
        ip_lastData = null;
        ip_showError(e.message || 'Failed to load the report.');
        $ip('ip-tbody').innerHTML = '';
    }
}

/* Shared by the on-screen table, the print document and the Excel export. */
function ip_buildRowsHTML(d) {
    const t = d.totals;
    let rows = (d.bills || []).map(b => `<tr>
        <td class="ip-code">${b.dv_no || ''}</td>
        <td class="ip-code">${ip_date(b.dv_date)}</td>
        <td>${b.dept_project || ''}</td>
        <td>${b.particulars || ''}</td>
        <td class="ip-amt">${ip_fmt(b.gross)}</td>
        <td class="ip-amt">${ip_fmt(b.ft)}</td>
        <td class="ip-amt">${ip_fmt(b.ewt)}</td>
        <td class="ip-amt">${ip_fmt(b.vat)}</td>
        <td class="ip-amt">${ip_fmt(b.net)}</td>
    </tr>`).join('');

    if (!d.bills || !d.bills.length) {
        rows = '<tr><td colspan="9" class="text-center" style="color:#999;">No DVs recorded yet.</td></tr>';
    } else {
        rows += `<tr class="ip-total fims-rt-subtotal" style="font-weight:700; border-top:2px solid #333;">
            <td colspan="4">TOTAL</td>
            <td class="ip-amt">${ip_fmt(t.gross)}</td>
            <td class="ip-amt">${ip_fmt(t.ft)}</td>
            <td class="ip-amt">${ip_fmt(t.ewt)}</td>
            <td class="ip-amt">${ip_fmt(t.vat)}</td>
            <td class="ip-amt">${ip_fmt(t.net)}</td>
        </tr>`;
    }
    return rows;
}

function ip_render(d) {
    const v = d.vendor;

    $ip('ip-h-vendor').textContent = v.vendor_name || '—';
    $ip('ip-h-tin').textContent = v.tin || '—';
    $ip('ip-title-vendor').textContent = (v.vendor_name || '').toUpperCase();

    $ip('ip-tbody').innerHTML = ip_buildRowsHTML(d);
}

function ip_showError(msg) { $ip('ip-error-msg').textContent = msg; $ip('ip-error').style.display = 'flex'; }
function ip_hideError() { $ip('ip-error').style.display = 'none'; }

/* ── Print / PDF: render a self-contained document in a hidden iframe and print it ── */
const IP_TABLE_HEADER_HTML = `
    <tr>
        <th>DV#</th><th>Date</th><th>Department / Project</th><th>Particulars</th>
        <th>Gross</th><th>2% FT</th><th>2% EWT</th><th>5% VAT</th><th>Net Amount</th>
    </tr>`;

function ip_buildPrintHTML(d) {
    const v = d.vendor;
    return `<!doctype html><html><head><meta charset="utf-8"><title>Index of Payment ${v.vendor_name || ''}</title>
    <style>
        @page { size: landscape; margin: 10mm; }
        * { box-sizing: border-box; }
        body { font-family: Arial, Helvetica, sans-serif; color:#000; font-size:10px; margin:0; }
        .lh { display:flex; align-items:center; justify-content:space-between; margin-bottom:10px; }
        .lh .c { text-align:center; flex:1; line-height:1.35; padding:0 10px; }
        .lh .c .t1 { font-weight:700; }
        .lh > img { height:54px; }
        .lh .seals img { height:46px; margin-left:4px; }
        table.info { border-collapse:collapse; width:100%; margin-bottom:12px; }
        table.info th, table.info td { border:1px solid #ccc; padding:3px 8px; font-size:10px; }
        table.info th { background:#f3f3f3; text-align:left; width:220px; }
        table.t { border-collapse:collapse; width:100%; }
        table.t th, table.t td { border:1px solid #000; padding:3px 6px; vertical-align:middle; white-space:nowrap; }
        table.t thead th { text-align:center; font-weight:700; }
        table.t td.ip-amt { text-align:right; }
        tr.ip-total td { font-weight:700; }
    </style></head><body>
    <div class="lh">
        <img src="/_shared/images/letterhead/nha-logo.png" alt="">
        <div class="c">
            <div class="t1">NATIONAL HOUSING AUTHORITY</div>
            <div class="t1">INDEX OF PAYMENT</div>
            <div>${(v.vendor_name || '').toUpperCase()}</div>
        </div>
        <div class="seals"><img src="/_shared/images/letterhead/pambansang-pabahay.png" alt=""><img src="/_shared/images/letterhead/bagong-pilipinas.png" alt=""></div>
    </div>
    <table class="info">
        <tr><th>Utility Vendor</th><td>${v.vendor_name || '—'}</td></tr>
        <tr><th>TIN No.</th><td>${v.tin || '—'}</td></tr>
    </table>
    <table class="t"><thead>${IP_TABLE_HEADER_HTML}</thead><tbody>${ip_buildRowsHTML(d)}</tbody></table>
    </body></html>`;
}

function ip_printDocument() {
    if (!ip_lastData) { window.print(); return; }
    const old = document.getElementById('ip-print-frame');
    if (old) old.remove();
    const f = document.createElement('iframe');
    f.id = 'ip-print-frame';
    f.setAttribute('aria-hidden', 'true');
    f.style.cssText = 'position:fixed; right:0; bottom:0; width:0; height:0; border:0; visibility:hidden;';
    document.body.appendChild(f);
    const doc = f.contentWindow.document;
    doc.open();
    doc.write(ip_buildPrintHTML(ip_lastData));
    doc.close();

    const go = () => { try { f.contentWindow.focus(); f.contentWindow.print(); } catch (e) { /* ignore */ } };
    const imgs = [...doc.images];
    let pending = imgs.filter(i => !i.complete).length;
    if (!pending) { setTimeout(go, 150); return; }
    imgs.forEach(i => { if (!i.complete) i.onload = i.onerror = () => { if (--pending <= 0) setTimeout(go, 100); }; });
    setTimeout(go, 1500); // safety fallback if an image never resolves
}

/* ── Excel export (client-side, ExcelJS) ── */
async function ip_exportExcel() {
    if (!ip_lastData || typeof ExcelJS === 'undefined') { window.print(); return; }
    const d = ip_lastData;
    const v = d.vendor;
    const t = d.totals;
    const wb = new ExcelJS.Workbook();
    const ws = wb.addWorksheet('Index of Payment');
    ws.columns = [
        { width: 16 }, { width: 13 }, { width: 28 }, { width: 36 },
        { width: 14 }, { width: 11 }, { width: 11 }, { width: 11 }, { width: 14 },
    ];
    const numFmt = '#,##0.00;(#,##0.00)';
    const thin = { style: 'thin', color: { argb: 'FF000000' } };
    const boxAll = { top: thin, left: thin, bottom: thin, right: thin };

    const centerTitle = (text, bold = true) => {
        const row = ws.addRow([text]);
        ws.mergeCells(`A${row.number}:I${row.number}`);
        row.getCell(1).alignment = { horizontal: 'center' };
        row.getCell(1).font = { bold, size: 11 };
        return row;
    };
    centerTitle('NATIONAL HOUSING AUTHORITY');
    centerTitle('INDEX OF PAYMENT');
    centerTitle((v.vendor_name || '').toUpperCase(), false);
    ws.addRow([]);

    const h1 = ws.addRow(['DV#', 'Date', 'Department / Project', 'Particulars', 'Gross', '2% FT', '2% EWT', '5% VAT', 'Net Amount']);
    h1.eachCell(c => {
        c.font = { bold: true, size: 10, color: { argb: 'FFFFFFFF' } };
        c.alignment = { horizontal: 'center', vertical: 'middle', wrapText: true };
        c.fill = { type: 'pattern', pattern: 'solid', fgColor: { argb: 'FF000E3E' } };
    });

    (d.bills || []).forEach(b => {
        const row = ws.addRow([b.dv_no || '', b.dv_date || '', b.dept_project || '', b.particulars || '', b.gross, b.ft, b.ewt, b.vat, b.net]);
        [5, 6, 7, 8, 9].forEach(col => { const cell = row.getCell(col); if (typeof cell.value === 'number') cell.numFmt = numFmt; });
    });

    const total = ws.addRow(['TOTAL', '', '', '', t.gross, t.ft, t.ewt, t.vat, t.net]);
    total.font = { bold: true };
    [5, 6, 7, 8, 9].forEach(col => { total.getCell(col).numFmt = numFmt; });

    for (let r = h1.number; r <= total.number; r++) {
        for (let col = 1; col <= 9; col++) ws.getCell(r, col).border = boxAll;
    }

    const buf = await wb.xlsx.writeBuffer();
    const blob = new Blob([buf], { type: 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' });
    const link = document.createElement('a');
    link.href = URL.createObjectURL(blob);
    link.download = `IndexOfPayment_${(v.vendor_name || '').replace(/\s+/g, '_')}.xlsx`;
    link.click();
    URL.revokeObjectURL(link.href);
}
</script>
