<?php
namespace PHPMaker2024\FIMS;
@session_start();

/*
 * expense-processing-page.php — Expense Processing (page ExpenseProcessingPage; API app/routes/expense_processing.php →
 * ExpenseProcessingService). Read-only. One list of the expense transactions — the DVs and JEVs that debit an expense account (5-…) —
 * each with where it is:
 *   DV row   the DV's status, its entry (the SETUP JEV Accounting makes: no. + status) and its payment (check, or the payment JEV of
 *            the check / FTLA). A DV with no entry yet is listed by its header account. Opens Voucher?dv=<id>.
 *   JEV row  a standalone JEV (not from a DV) with its status. Opens JournalEntryVoucher?view_jev=<id>&status=<code>.
 * Stages (KPI cards / filter): Draft · In Process · For Payment (DV For Treasury) · Paid / Posted · Cancelled / Rejected.
 */
$_ep_api = rtrim((string) Config('API.FIMS_URL'), '/');
$_ep_api = preg_match('~/api$~', $_ep_api) ? $_ep_api : $_ep_api . '/api';
?>

<link rel="stylesheet" href="<?php echo GetUrl('_shared/css/nha-fims.css'); ?>?v=<?php echo @filemtime(dirname(__DIR__, 2) . '/_shared/css/nha-fims.css'); ?>" />
<style>
/* page-only (everything else comes from nha-fims.css): the table's width, the clickable stage cards, the 2-line particulars */
#ep-root .ep-tbl { min-width: 1320px; }
#ep-root .ep-kpi { cursor: pointer; transition: box-shadow .15s; }
#ep-root .ep-kpi:hover, #ep-root .ep-kpi.ep-on { box-shadow: 0 0 0 2px var(--afims-primary, #0035A9) inset; }
#ep-root .ep-part { max-width: 340px; display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; overflow: hidden; }
</style>

<div id="ep-root" class="nha-root">

    <div class="app-page-header no-print">
        <div class="app-page-header-icon">
            <svg width="22" height="22" fill="none" viewBox="0 0 24 24" stroke="#fff" stroke-width="1.8">
                <path stroke-linecap="round" stroke-linejoin="round" d="M9 14l6-6m-5.5.5h.01m4.99 5h.01M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16l3.5-2 3.5 2 3.5-2 3.5 2z"/>
            </svg>
        </div>
        <div>
            <h1 class="app-page-title">Expense Processing</h1>
            <p class="app-page-subtitle">Expense DVs and JEVs (accounts 5-…) and where each one is: DV chain, entry, payment</p>
        </div>
        <div class="app-page-header-actions">
            <button id="ep-excel" type="button" class="nha-btn-hdr" title="Download the filtered list as Excel">
                <svg width="13" height="13" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M4 16v2a2 2 0 002 2h12a2 2 0 002-2v-2M7 10l5 5 5-5M12 15V3"/></svg>
                Excel
            </button>
            <button id="ep-refresh" type="button" class="nha-btn-hdr" title="Refresh">
                <svg width="13" height="13" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/></svg>
                Refresh
            </button>
        </div>
    </div>

    <div class="nha-summary">
        <div class="nha-sc nha-sc-plain ep-kpi" data-stage="IN_PROCESS" title="Show only these"><div class="nha-sc-top"><div>
            <div class="nha-sc-label">In Process</div><div class="nha-sc-val" id="ep-k-IN_PROCESS">—</div>
        </div></div><p class="nha-kpi-sub" id="ep-k-IN_PROCESS-sub">DVs in the approval chain · JEVs for review</p></div>
        <div class="nha-sc nha-sc-plain ep-kpi" data-stage="FOR_PAYMENT" title="Show only these"><div class="nha-sc-top"><div>
            <div class="nha-sc-label">For Payment</div><div class="nha-sc-val" id="ep-k-FOR_PAYMENT">—</div>
        </div></div><p class="nha-kpi-sub" id="ep-k-FOR_PAYMENT-sub">DVs with Treasury</p></div>
        <div class="nha-sc nha-sc-plain ep-kpi" data-stage="PAID" title="Show only these"><div class="nha-sc-top"><div>
            <div class="nha-sc-label">Paid / Posted</div><div class="nha-sc-val" id="ep-k-PAID">—</div>
        </div></div><p class="nha-kpi-sub" id="ep-k-PAID-sub">Released DVs · posted JEVs</p></div>
        <div class="nha-sc nha-sc-plain ep-kpi" data-stage="" title="Show all stages"><div class="nha-sc-top"><div>
            <div class="nha-sc-label">Total Expense</div><div class="nha-sc-val" id="ep-k-ALL">—</div>
        </div></div><p class="nha-kpi-sub" id="ep-k-ALL-sub">Every stage</p></div>
    </div>

    <div class="nha-filters no-print">
        <div class="nha-filter-row">
            <div class="nha-filter-group">
                <label class="nha-filter-label" for="ep-f-fy">Fiscal Year</label>
                <select id="ep-f-fy" class="nha-filter-select"><option value="">All Years</option></select>
            </div>
            <div class="nha-filter-group">
                <label class="nha-filter-label" for="ep-f-kind">Type</label>
                <select id="ep-f-kind" class="nha-filter-select">
                    <option value="">DVs and JEVs</option><option value="DV">DVs only</option><option value="JEV">JEVs only</option>
                </select>
            </div>
            <div class="nha-filter-group">
                <label class="nha-filter-label" for="ep-f-stage">Stage</label>
                <select id="ep-f-stage" class="nha-filter-select"><option value="">All Stages</option></select>
            </div>
            <div class="nha-filter-group">
                <label class="nha-filter-label" for="ep-f-group">Expense Group</label>
                <select id="ep-f-group" class="nha-filter-select"><option value="">All Groups</option></select>
            </div>
            <div class="nha-filter-group">
                <label class="nha-filter-label" for="ep-f-book">Book</label>
                <select id="ep-f-book" class="nha-filter-select"><option value="">All Books</option></select>
            </div>
            <div class="nha-filter-group">
                <label class="nha-filter-label" for="ep-f-from">Date From</label>
                <input id="ep-f-from" type="date" class="nha-filter-input">
            </div>
            <div class="nha-filter-group">
                <label class="nha-filter-label" for="ep-f-to">Date To</label>
                <input id="ep-f-to" type="date" class="nha-filter-input">
            </div>
            <div class="nha-filter-group nha-filter-group-search">
                <label class="nha-filter-label" for="ep-f-q">Search</label>
                <div class="nha-filter-search-wrap">
                    <input id="ep-f-q" type="search" class="nha-filter-input" placeholder="DV / JEV no., payee, particulars, account…" autocomplete="off">
                </div>
            </div>
            <div class="nha-filter-group-actions">
                <button type="button" id="ep-clear" class="nha-btn nha-btn-outline nha-btn-sm">Clear</button>
            </div>
        </div>
    </div>

    <div class="nha-table-wrap">
        <div class="nha-tbl-scroll">
            <table class="nha-tbl ep-tbl">
                <thead><tr>
                    <th>Type</th>
                    <th>Doc No. / Date</th>
                    <th>Payee / Particulars</th>
                    <th>Expense Account</th>
                    <th class="text-right">Amount</th>
                    <th>Status</th>
                    <th>Entry (JEV)</th>
                    <th>Payment</th>
                    <th class="text-center no-print">Actions</th>
                </tr></thead>
                <tbody id="ep-body"><tr><td colspan="9"><div class="nha-loader"><span class="nha-spinner-sm"></span> Loading…</div></td></tr></tbody>
            </table>
        </div>
        <div class="nha-pag-wrap">
            <span class="nha-pag-info">Showing <strong><span id="ep-from">0</span>–<span id="ep-to">0</span></strong> of <strong><span id="ep-total">0</span></strong> · Total <strong id="ep-sum">₱ 0.00</strong></span>
            <div id="ep-pagination" class="nha-pag-btns"></div>
        </div>
        <p class="nha-tbl-note">
            Lists the DVs and JEVs that debit an expense account (5-…). <b>DV</b>: one row per DV — its amount is the expense debits of its entry
            (the JEV Accounting makes); a DV without an entry yet is listed by its header account and gross amount. <b>Entry</b> and <b>Payment</b>
            belong to the DV (the payment is its check, or the payment JEV of its check / FTLA), so nothing is counted twice.
            <b>JEV</b>: standalone JEVs (not from a DV).
        </p>
    </div>
</div>

<script src="https://cdnjs.cloudflare.com/ajax/libs/exceljs/4.4.0/exceljs.min.js"></script>
<script>
/* ══════════════════════════════════════════════════════════════
   EXPENSE PROCESSING   prefix: ep_
═══════════════════════════════════════════════════════════════ */
const EP_API = <?= json_encode($_ep_api) ?>;
const EP_VOUCHER = <?= json_encode(GetUrl('Voucher')) ?>;             // ?dv=<dv_id> opens the DV
const EP_JEV = <?= json_encode(GetUrl('JournalEntryVoucher')) ?>;     // ?view_jev=<jev_id>&status=<code> opens the JEV
const EP_PAGE_SIZE = 20;
const $ep = id => document.getElementById(id);
const ep = { rows: [], totals: null, page: 1, seq: 0, timer: null, stages: {}, groups: {} };

const ep_esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
const EP_DASH = '<span class="nha-text-muted">—</span>';
const ep_money = n => Number(n || 0).toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
const ep_date = d => d ? ep_esc(String(d).slice(0, 10)) : EP_DASH;
// FOR_FMD_REVIEW → "For FMD Review"
const EP_UPPER = new Set(['FMD', 'JEV', 'DV', 'RM']);
const ep_label = s => String(s || '').split('_').map(w => EP_UPPER.has(w) ? w : w.charAt(0) + w.slice(1).toLowerCase()).join(' ');
const EP_STAGE_COLOR = { DRAFT: 'gray', IN_PROCESS: 'amber', FOR_PAYMENT: 'blue', PAID: 'green', CANCELLED: 'red' };
const ep_status = (status, stage) => status
    ? `<span class="nha-bdg nha-bdg-${EP_STAGE_COLOR[stage] || 'gray'}">${ep_esc(ep_label(status))}</span>`
    : EP_DASH;

function ep_toast(msg, type = 'info') {
    if (window.Swal) Swal.mixin({ toast: true, position: 'top-end', showConfirmButton: false, timer: 4000 }).fire({ icon: type, title: msg });
}
// `path` has no leading slash, e.g. ep_req('expense-processing/filters'). The sub-folder shim (_shared/subfolder-prefix.php) adds the
// sub-folder to any quoted string that starts with a slash, so a leading slash here would request /fims-nha/api/fims-nha/expense-processing/….
async function ep_req(path, params = {}) {
    const qs = new URLSearchParams(Object.entries(params).filter(([, v]) => v !== '' && v !== null && v !== undefined)).toString();
    const headers = { Accept: 'application/json' };
    const t = window.ew && window.ew.API_JWT_TOKEN;
    if (t) headers['X-Authorization'] = 'Bearer ' + t;
    const res = await fetch(EP_API + '/' + path + (qs ? '?' + qs : ''), { credentials: 'same-origin', headers });
    const json = await res.json().catch(() => ({}));
    if (!res.ok || json.success === false) throw new Error(json.message || 'HTTP ' + res.status);
    return json;
}
const ep_filters = () => ({
    fiscal_year: $ep('ep-f-fy').value, kind: $ep('ep-f-kind').value, stage: $ep('ep-f-stage').value, group: $ep('ep-f-group').value,
    book_id: $ep('ep-f-book').value, date_from: $ep('ep-f-from').value, date_to: $ep('ep-f-to').value, q: $ep('ep-f-q').value.trim(),
});

// ── filters ──
async function ep_loadFilters() {
    try {
        const d = (await ep_req('expense-processing/filters')).data;
        $ep('ep-f-fy').insertAdjacentHTML('beforeend', d.fiscal_years.map(y => `<option value="${y}">${y}</option>`).join(''));
        if (d.fiscal_years.length) $ep('ep-f-fy').value = String(d.fiscal_years[0]);   // the latest year with DVs / JEVs
        $ep('ep-f-stage').insertAdjacentHTML('beforeend', d.stages.map(s => `<option value="${ep_esc(s.code)}">${ep_esc(s.name)}</option>`).join(''));
        $ep('ep-f-group').insertAdjacentHTML('beforeend', d.groups.map(g => `<option value="${ep_esc(g.code)}">${ep_esc(g.code)} ${ep_esc(g.name)}</option>`).join(''));
        $ep('ep-f-book').insertAdjacentHTML('beforeend', d.books.map(b => `<option value="${b.id}">${ep_esc(b.name)}</option>`).join(''));
        d.stages.forEach(s => { ep.stages[s.code] = s.name; });
        d.groups.forEach(g => { ep.groups[g.code] = g.name; });
    } catch (e) { ep_toast(e.message, 'error'); }
}

// ── list ──
async function ep_load() {
    const seq = ++ep.seq;
    $ep('ep-body').innerHTML = '<tr><td colspan="9"><div class="nha-loader"><span class="nha-spinner-sm"></span> Loading…</div></td></tr>';
    try {
        const r = await ep_req('expense-processing/list', ep_filters());
        if (seq !== ep.seq) return;
        ep.rows = r.data || [];
        ep.totals = r.totals;
        ep.page = 1;
        ep_kpis();
        ep_render();
    } catch (e) {
        if (seq !== ep.seq) return;
        $ep('ep-body').innerHTML = `<tr><td colspan="9"><div class="nha-error">${ep_esc(e.message)}</div></td></tr>`;
    }
}

function ep_kpis() {
    const t = ep.totals || { count: 0, amount: 0, stages: {} };
    const put = (key, c) => {
        $ep(`ep-k-${key}`).textContent = '₱ ' + ep_money(c.amount);
        $ep(`ep-k-${key}-sub`).textContent = `${c.count} transaction${c.count === 1 ? '' : 's'}`;
    };
    ['IN_PROCESS', 'FOR_PAYMENT', 'PAID'].forEach(k => put(k, t.stages[k] || { count: 0, amount: 0 }));
    put('ALL', t);
    const stage = $ep('ep-f-stage').value;
    document.querySelectorAll('#ep-root .ep-kpi').forEach(c => c.classList.toggle('ep-on', c.dataset.stage === stage));
}

function ep_row(r) {
    const isDv = r.kind === 'DV';
    const tags = [r.admin_fee ? 'Admin Fee' : '', r.payroll ? 'Payroll' : '', !isDv && r.jev_type === 'PAYMENT' ? 'Payment' : '']
        .filter(Boolean).map(t => `<div class="u-text-xs u-text-muted">${t}</div>`).join('');
    const type = `<span class="nha-bdg nha-bdg-${isDv ? 'navy' : 'purple'}">${r.kind}</span>${tags}`;
    const doc = `<b class="nha-mono u-nowrap">${ep_esc(r.doc_no || '#' + r.id)}</b><div class="u-text-xs u-text-muted">${ep_date(r.date)}${r.book_name ? ' · ' + ep_esc(r.book_name) : ''}</div>`;
    const who = `${r.payee ? `<b>${ep_esc(r.payee)}</b>` : ''}<div class="ep-part u-text-sm">${ep_esc(r.particulars || '')}</div>`;
    const acct = `<span class="nha-mono">${ep_esc(r.account_code || '')}</span> ${ep_esc(r.account_title || '')}
        <div class="u-text-xs u-text-muted">${ep_esc(r.group)} ${ep_esc(r.group_name)}${isDv && !r.has_entry ? ' · header account (no entry yet)' : ''}</div>`;
    const amt = `<b>${ep_money(r.amount)}</b>${isDv && r.net !== null && Number(r.net) !== Number(r.amount) ? `<div class="u-text-xs u-text-muted">net ${ep_money(r.net)}</div>` : ''}`;
    const entry = isDv
        ? (r.jev_no ? `<span class="nha-mono u-nowrap">${ep_esc(r.jev_no)}</span><div>${ep_status(r.jev_status, r.jev_status === 'POSTED' ? 'PAID' : (r.jev_status === 'REVERSED' ? 'CANCELLED' : 'IN_PROCESS'))}</div>` : EP_DASH)
        : `<span class="u-text-xs u-text-muted">${ep_esc(ep_label(r.source_module || ''))}</span>`;
    const pay = [];
    if (r.check_no) pay.push(`<div class="u-nowrap">Check <b class="nha-mono">${ep_esc(r.check_no)}</b></div>`);
    if (r.ftla_no) pay.push(`<div class="u-nowrap">FTLA <b class="nha-mono">${ep_esc(r.ftla_no)}</b></div>`);
    if (r.pay_jev_no) pay.push(`<div class="u-nowrap u-text-xs u-text-muted">JEV ${ep_esc(r.pay_jev_no)}${r.pay_jev_status ? ' · ' + ep_esc(ep_label(r.pay_jev_status)) : ''}</div>`);
    const href = isDv
        ? `${EP_VOUCHER}?dv=${encodeURIComponent(r.id)}`
        : `${EP_JEV}?view_jev=${encodeURIComponent(r.id)}&status=${encodeURIComponent(r.status || '')}`;
    return `<tr>
        <td>${type}</td>
        <td>${doc}</td>
        <td>${who}</td>
        <td>${acct}</td>
        <td class="amt-cell u-nowrap">${amt}</td>
        <td>${ep_status(r.status, r.stage)}</td>
        <td>${entry}</td>
        <td>${isDv ? (pay.join('') || EP_DASH) : EP_DASH}</td>
        <td class="text-center no-print"><a class="nha-btn nha-btn-outline nha-btn-xs u-nowrap" href="${href}" target="_blank" rel="noopener" title="Open the ${r.kind} in a new tab">Open ${r.kind}</a></td>
    </tr>`;
}

function ep_render() {
    const total = ep.rows.length;
    $ep('ep-sum').textContent = '₱ ' + ep_money(ep.totals ? ep.totals.amount : 0);
    if (!total) {
        ep_pager(0);
        $ep('ep-body').innerHTML = `<tr><td colspan="9"><div class="nha-empty nha-empty-sm"><span class="nha-empty-title">No expense DVs or JEVs for these filters.</span>
            <div class="nha-empty-text">Lists DVs and JEVs that debit an expense account (5-…). A DV without an entry yet is listed by its header account.</div></div></td></tr>`;
        return;
    }
    ep_pager(total);
    const start = (ep.page - 1) * EP_PAGE_SIZE;
    $ep('ep-body').innerHTML = ep.rows.slice(start, start + EP_PAGE_SIZE).map(ep_row).join('');
}

function ep_pager(total) {
    const last = Math.max(1, Math.ceil(total / EP_PAGE_SIZE));
    ep.page = Math.min(Math.max(1, ep.page), last);
    $ep('ep-from').textContent  = total ? (ep.page - 1) * EP_PAGE_SIZE + 1 : 0;
    $ep('ep-to').textContent    = Math.min(ep.page * EP_PAGE_SIZE, total);
    $ep('ep-total').textContent = total;
    const box = $ep('ep-pagination');
    if (last <= 1) { box.innerHTML = ''; return; }
    const btn = (p, label, cls = '') => `<button type="button" class="nha-pag-btn${cls}" data-page="${p}">${label}</button>`;
    const pages = [];
    for (let i = Math.max(1, ep.page - 2); i <= Math.min(last, ep.page + 2); i++) pages.push(btn(i, i, i === ep.page ? ' active' : ''));
    box.innerHTML = btn(ep.page - 1, '‹', ep.page === 1 ? ' disabled' : '') + pages.join('') + btn(ep.page + 1, '›', ep.page === last ? ' disabled' : '');
    box.querySelectorAll('[data-page]').forEach(b => b.addEventListener('click', () => {
        const p = Number(b.dataset.page);
        if (p >= 1 && p <= last && p !== ep.page) { ep.page = p; ep_render(); }
    }));
}

// ── Excel: the filtered rows (every page) ──
async function ep_excel() {
    if (!window.ExcelJS) { ep_toast('The Excel library did not load — check the internet connection.', 'error'); return; }
    if (!ep.rows.length) { ep_toast('Nothing to export for these filters.', 'info'); return; }
    const wb = new ExcelJS.Workbook();
    const ws = wb.addWorksheet('Expense Processing');
    const f = ep_filters();
    ws.addRow(['NATIONAL HOUSING AUTHORITY']).font = { bold: true, size: 13 };
    ws.addRow(['EXPENSE PROCESSING — expense DVs and JEVs (accounts 5-…)']).font = { bold: true };
    ws.addRow([[f.fiscal_year ? 'FY ' + f.fiscal_year : 'All years', f.kind || 'DVs and JEVs', f.stage ? ep.stages[f.stage] : 'All stages',
        f.group ? f.group + ' ' + (ep.groups[f.group] || '') : 'All groups', f.date_from || f.date_to ? `${f.date_from || '…'} to ${f.date_to || '…'}` : '',
        f.q ? `search "${f.q}"` : ''].filter(Boolean).join(' · ')]);
    ws.addRow([]);
    const head = ws.addRow(['Type', 'Doc No.', 'Date', 'Book', 'Payee', 'Particulars', 'Account', 'Account Title', 'Group', 'Amount', 'Status', 'Stage',
        'Entry JEV', 'Entry Status', 'Check No.', 'FTLA No.', 'Payment JEV']);
    head.font = { bold: true, color: { argb: 'FFFFFFFF' } };
    head.eachCell(c => { c.fill = { type: 'pattern', pattern: 'solid', fgColor: { argb: 'FF000E3E' } }; });
    ep.rows.forEach(r => ws.addRow([r.kind, r.doc_no, r.date ? String(r.date).slice(0, 10) : '', r.book_name || '', r.payee || '', r.particulars || '',
        r.account_code || '', r.account_title || '', `${r.group} ${r.group_name}`, Number(r.amount), ep_label(r.status), ep.stages[r.stage] || r.stage,
        r.kind === 'DV' ? (r.jev_no || '') : '', r.kind === 'DV' ? ep_label(r.jev_status) : '', r.check_no || '', r.ftla_no || '', r.pay_jev_no || '']));
    const tot = ws.addRow(['TOTAL', '', '', '', '', '', '', '', '', Number(ep.totals.amount)]);
    tot.font = { bold: true };
    ws.getColumn(10).numFmt = '#,##0.00';
    [8, 16, 12, 14, 28, 50, 14, 34, 26, 16, 22, 16, 16, 18, 12, 18, 16].forEach((w, i) => { ws.getColumn(i + 1).width = w; });
    const buf = await wb.xlsx.writeBuffer();
    const a = document.createElement('a');
    a.href = URL.createObjectURL(new Blob([buf], { type: 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' }));
    a.download = `Expense-Processing${f.fiscal_year ? '-FY' + f.fiscal_year : ''}.xlsx`;
    a.click();
    setTimeout(() => URL.revokeObjectURL(a.href), 1000);
}

// ── wiring ──
(async function ep_init() {
    ['ep-f-fy', 'ep-f-kind', 'ep-f-stage', 'ep-f-group', 'ep-f-book', 'ep-f-from', 'ep-f-to'].forEach(id => $ep(id).addEventListener('change', ep_load));
    $ep('ep-f-q').addEventListener('input', () => { clearTimeout(ep.timer); ep.timer = setTimeout(ep_load, 350); });
    $ep('ep-clear').addEventListener('click', () => {
        ['ep-f-kind', 'ep-f-stage', 'ep-f-group', 'ep-f-book', 'ep-f-from', 'ep-f-to', 'ep-f-q'].forEach(id => { $ep(id).value = ''; });
        ep_load();
    });
    $ep('ep-refresh').addEventListener('click', ep_load);
    $ep('ep-excel').addEventListener('click', () => ep_excel().catch(e => ep_toast('Excel export failed: ' + e.message, 'error')));
    document.querySelectorAll('#ep-root .ep-kpi').forEach(c => c.addEventListener('click', () => { $ep('ep-f-stage').value = c.dataset.stage; ep_load(); }));
    await ep_loadFilters();
    ep_load();
})();
</script>
