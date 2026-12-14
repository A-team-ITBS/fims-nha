<?php
namespace PHPMaker2024\FIMS;
@session_start();

/*
 * income-expense-monitoring-page.php — Income and Expense Monitoring (page IncomeExpenseMonitoringPage; API
 * app/routes/income_expense_monitoring.php → IncomeExpenseMonitoringService). Read-only, GL-based.
 * Total revenue, expenses and surplus / (deficit) per departmental book — the 17 regional offices (their districts roll up) and the
 * head-office staff departments (under their groups) — and per book (Main Office, CISFA, NGC, MPLC / PPMO), with the consolidated
 * total on top. Same figures as the Income Statement (posted GL, revenue 4-… / expenses 5-…, subsidy 4-03 apart, Closing Entry out).
 * Click an office or a book → its revenue / expense accounts and its JEVs.
 */
$_iem_api = rtrim((string) Config('API.FIMS_URL'), '/');
$_iem_api = preg_match('~/api$~', $_iem_api) ? $_iem_api : $_iem_api . '/api';
?>

<link rel="stylesheet" href="<?php echo GetUrl('_shared/css/nha-fims.css'); ?>?v=<?php echo @filemtime(dirname(__DIR__, 2) . '/_shared/css/nha-fims.css'); ?>" />
<style>
/* page-only: the table's minimum width (everything else comes from nha-fims.css — nha-tbl-bar, nha-tree, nha-sc-plain, nha-tools-menu …) */
#iem-root .iem-tbl { min-width: 1180px; }
</style>

<div id="iem-root" class="nha-root">

    <div class="app-page-header no-print">
        <div class="app-page-header-icon">
            <svg width="22" height="22" fill="none" viewBox="0 0 24 24" stroke="#fff" stroke-width="1.8">
                <path stroke-linecap="round" stroke-linejoin="round" d="M3 3v18h18M7 15l4-4 3 3 5-6"/>
            </svg>
        </div>
        <div>
            <h1 class="app-page-title">Income and Expense Monitoring</h1>
            <p class="app-page-subtitle">Total revenue, expenses and surplus / (deficit) per departmental book (17 regional offices and the staff departments) and per book, from the posted General Ledger</p>
        </div>
        <div class="app-page-header-actions">
            <button id="iem-excel" type="button" class="nha-btn-hdr" title="Preview, then download both views as Excel (.xlsx)">
                <svg width="13" height="13" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M4 16v2a2 2 0 002 2h12a2 2 0 002-2v-2M7 10l5 5 5-5M12 15V3"/></svg>
                Excel
            </button>
            <button id="iem-refresh" type="button" class="nha-btn-hdr" title="Refresh">
                <svg width="13" height="13" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/></svg>
                Refresh
            </button>
        </div>
    </div>

    <div class="nha-summary">
        <div class="nha-sc nha-sc-plain"><div class="nha-sc-top"><div>
            <div class="nha-sc-label">Total Revenue</div><div class="nha-sc-val" id="iem-k-rev">—</div>
        </div></div><p class="nha-kpi-sub" id="iem-k-rev-sub">Accounts 4-…, subsidy not included</p></div>
        <div class="nha-sc nha-sc-plain"><div class="nha-sc-top"><div>
            <div class="nha-sc-label">Total Expenses</div><div class="nha-sc-val" id="iem-k-exp">—</div>
        </div></div><p class="nha-kpi-sub" id="iem-k-exp-sub">Accounts 5-…</p></div>
        <div class="nha-sc nha-sc-plain"><div class="nha-sc-top"><div>
            <div class="nha-sc-label">Subsidy Income</div><div class="nha-sc-val" id="iem-k-sub">—</div>
        </div></div><p class="nha-kpi-sub" id="iem-k-sub-sub">Assistance and subsidy (4-03)</p></div>
        <div class="nha-sc nha-sc-plain"><div class="nha-sc-top"><div>
            <div class="nha-sc-label">Surplus / (Deficit)</div><div class="nha-sc-val" id="iem-k-sur">—</div>
        </div></div><p class="nha-kpi-sub" id="iem-k-sur-sub">After subsidy</p></div>
    </div>

    <div class="nha-filters no-print">
        <div class="nha-filter-row">
            <div class="nha-filter-group">
                <label class="nha-filter-label" for="iem-f-fy">Fiscal Year</label>
                <select id="iem-f-fy" class="nha-filter-select"></select>
            </div>
            <div class="nha-filter-group">
                <label class="nha-filter-label" for="iem-f-from">From</label>
                <select id="iem-f-from" class="nha-filter-select"></select>
            </div>
            <div class="nha-filter-group">
                <label class="nha-filter-label" for="iem-f-to">To</label>
                <select id="iem-f-to" class="nha-filter-select"></select>
            </div>
            <div class="nha-filter-group">
                <label class="nha-filter-label" for="iem-f-book">Book</label>
                <select id="iem-f-book" class="nha-filter-select"><option value="">All Books</option></select>
            </div>
            <div class="nha-filter-group">
                <label class="nha-filter-label" for="iem-f-show">Show</label>
                <select id="iem-f-show" class="nha-filter-select">
                    <option value="">All offices</option>
                    <option value="posted">Offices with postings only</option>
                </select>
            </div>
            <div class="nha-filter-group nha-filter-group-search">
                <label class="nha-filter-label" for="iem-f-q">Search</label>
                <div class="nha-filter-search-wrap">
                    <input id="iem-f-q" type="search" class="nha-filter-input" placeholder="Office name or code…" autocomplete="off">
                </div>
            </div>
            <div class="nha-filter-group-actions">
                <button type="button" id="iem-clear" class="nha-btn nha-btn-outline nha-btn-sm">Clear</button>
            </div>
        </div>
    </div>

    <div class="nha-tabs no-print" role="tablist">
        <button type="button" class="nha-tab active" data-view="office" role="tab">By Office (Departmental)</button>
        <button type="button" class="nha-tab" data-view="book" role="tab">By Book</button>
    </div>

    <div class="nha-table-wrap">
        <div class="nha-tbl-bar">
            <span class="nha-tbl-bar-hint" id="iem-hint">Click an office to see its revenue and expense accounts and its JEVs.</span>
            <div class="nha-tbl-bar-tools" id="iem-tree-tools">
                <button type="button" class="nha-btn nha-btn-outline nha-btn-sm" id="iem-expand">Expand all</button>
                <button type="button" class="nha-btn nha-btn-outline nha-btn-sm" id="iem-collapse">Collapse all</button>
            </div>
        </div>
        <div class="nha-tbl-scroll">
            <table class="nha-tbl nha-tree iem-tbl">
                <thead><tr>
                    <th>Code</th>
                    <th id="iem-th-name">Office</th>
                    <th class="text-right">Revenue</th>
                    <th class="text-right">Expenses</th>
                    <th class="text-right">Surplus / (Deficit) Before Subsidy</th>
                    <th class="text-right">Subsidy Income</th>
                    <th class="text-right">Surplus / (Deficit)</th>
                    <th class="text-center no-print">Actions</th>
                </tr></thead>
                <tbody id="iem-body"><tr><td colspan="8"><div class="nha-loader"><span class="nha-spinner-sm"></span> Loading…</div></td></tr></tbody>
            </table>
        </div>
        <p class="nha-tbl-note" id="iem-note"></p>
    </div>

    <!-- ── EXCEL PREVIEW (same layout as the Income Statement's export preview: nha-xp-*) ── -->
    <div id="iem-xp-overlay" class="nha-overlay no-print">
        <div class="nha-modal nha-modal-xl u-modal-w-90" role="dialog" aria-modal="true" aria-labelledby="iem-xp-title">
            <div class="nha-modal-hdr">
                <h3 class="nha-modal-title" id="iem-xp-title">Income and Expense Monitoring — Excel</h3>
                <button type="button" class="nha-modal-close" id="iem-xp-close" aria-label="Close">&times;</button>
            </div>
            <div class="nha-modal-body">
                <div class="nha-xp-bar">
                    <span class="nha-xp-info" id="iem-xp-info"></span>
                    <span class="nha-xp-actions">
                        <button type="button" class="nha-btn nha-btn-primary" id="iem-xp-download" disabled>Download Excel</button>
                    </span>
                </div>
                <div class="nha-tabs" id="iem-xp-tabs" role="tablist" aria-label="Sheets"></div>
                <div class="nha-xp-stage">
                    <div class="nha-xp-msg" id="iem-xp-msg">Loading preview&hellip;</div>
                    <div class="nha-xp-sheet" id="iem-xp-sheet" hidden></div>
                </div>
                <div class="nha-xp-err" id="iem-xp-err" role="alert" hidden></div>
            </div>
        </div>
    </div>

    <!-- office / book detail -->
    <div class="nha-overlay" id="iem-overlay">
        <div class="nha-modal u-modal-w-90 u-modal-h-90" role="dialog" aria-modal="true" aria-labelledby="iem-m-title">
            <div class="nha-modal-hdr">
                <h3 class="nha-modal-title" id="iem-m-title">Office</h3>
                <button type="button" class="nha-modal-close" id="iem-m-close" aria-label="Close">&times;</button>
            </div>
            <div class="nha-modal-body" id="iem-m-body"></div>
            <div class="nha-modal-foot">
                <button type="button" class="nha-btn nha-btn-outline" id="iem-m-close2">Close</button>
            </div>
        </div>
    </div>
</div>

<script src="https://cdnjs.cloudflare.com/ajax/libs/exceljs/4.4.0/exceljs.min.js"></script>
<script>
const IEM_API = <?= json_encode($_iem_api) ?>;
const IEM_JEV = <?= json_encode(GetUrl('JournalEntryVoucher')) ?>;   // ?view_jev=<jev_id>&status=<code> opens the JEV
const $iem = id => document.getElementById(id);
const iem = { data: null, view: 'office', open: new Set(), allOpen: true, seq: 0, timer: null };
const IEM_MONTHS = ['January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'];

const iem_esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
const IEM_DASH = '<span class="nha-text-muted">—</span>';
const iem_money = n => Number(n || 0).toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
// an amount; a negative one (a deficit, or a contra balance) in ( ) and red; zero as a dash
const iem_amt = n => { const v = Number(n || 0); return Math.abs(v) < 0.005 ? IEM_DASH : (v < 0 ? `<span class="u-text-danger">(${iem_money(-v)})</span>` : iem_money(v)); };
const iem_kpi = n => { const v = Number(n || 0); return '₱ ' + (v < 0 ? `(${iem_money(-v)})` : iem_money(v)); };
const iem_date = d => d ? iem_esc(String(d).slice(0, 10)) : IEM_DASH;

function iem_toast(msg, type = 'info') {
    if (window.Swal) Swal.mixin({ toast: true, position: 'top-end', showConfirmButton: false, timer: 4000 }).fire({ icon: type, title: msg });
}
// `path` has no leading slash, e.g. iem_req('income-expense-monitoring/filters'). The sub-folder shim (_shared/subfolder-prefix.php) adds
// the sub-folder to any quoted string that starts with a slash, so a leading slash here would request /fims-nha/api/fims-nha/….
async function iem_req(path, params = {}) {
    const qs = new URLSearchParams(Object.entries(params).filter(([, v]) => v !== '' && v !== null && v !== undefined)).toString();
    const headers = { Accept: 'application/json' };
    const t = window.ew && window.ew.API_JWT_TOKEN;
    if (t) headers['X-Authorization'] = 'Bearer ' + t;
    const res = await fetch(IEM_API + '/' + path + (qs ? '?' + qs : ''), { credentials: 'same-origin', headers });
    const json = await res.json().catch(() => ({}));
    if (!res.ok || json.success === false) throw new Error(json.message || 'HTTP ' + res.status);
    return json;
}
const iem_filters = () => ({ fiscal_year: $iem('iem-f-fy').value, month_from: $iem('iem-f-from').value, month_to: $iem('iem-f-to').value, book_id: $iem('iem-f-book').value });
const iem_periodText = p => `FY ${p.fiscal_year}` + (p.month_from === 1 && p.month_to === 12 ? '' : ` · ${IEM_MONTHS[p.month_from - 1]}${p.month_to !== p.month_from ? ' – ' + IEM_MONTHS[p.month_to - 1] : ''}`);

// ── filters ──
async function iem_loadFilters() {
    const months = IEM_MONTHS.map((m, i) => `<option value="${i + 1}">${m}</option>`).join('');
    $iem('iem-f-from').innerHTML = months;
    $iem('iem-f-to').innerHTML = months;
    $iem('iem-f-to').value = '12';
    try {
        const d = (await iem_req('income-expense-monitoring/filters')).data;
        $iem('iem-f-fy').innerHTML = d.fiscal_years.map(y => `<option value="${y}">${y}</option>`).join('');
        $iem('iem-f-book').insertAdjacentHTML('beforeend', d.books.map(b => `<option value="${b.id}">${iem_esc(b.name)}</option>`).join(''));
    } catch (e) {
        $iem('iem-f-fy').innerHTML = `<option value="${new Date().getFullYear()}">${new Date().getFullYear()}</option>`;
        iem_toast(e.message, 'error');
    }
}

// ── summary ──
async function iem_load() {
    const seq = ++iem.seq;
    $iem('iem-body').innerHTML = '<tr><td colspan="8"><div class="nha-loader"><span class="nha-spinner-sm"></span> Loading…</div></td></tr>';
    try {
        const r = await iem_req('income-expense-monitoring/summary', iem_filters());
        if (seq !== iem.seq) return;
        iem.data = r.data;
        iem_kpis();
        iem_note();
        iem_render();
    } catch (e) {
        if (seq !== iem.seq) return;
        iem.data = null;
        $iem('iem-body').innerHTML = `<tr><td colspan="8"><div class="nha-error">${iem_esc(e.message)}</div></td></tr>`;
        $iem('iem-note').innerHTML = '';
    }
}
function iem_kpis() {
    const t = iem.data.totals, p = iem.data.period;
    $iem('iem-k-rev').textContent = iem_kpi(t.revenue);
    $iem('iem-k-rev-sub').textContent = `${iem_periodText(p)} · accounts 4-…, subsidy not included`;
    $iem('iem-k-exp').textContent = iem_kpi(t.expenses);
    $iem('iem-k-sub').textContent = iem_kpi(t.subsidy);
    $iem('iem-k-sur').textContent = iem_kpi(t.surplus);
    $iem('iem-k-sur-sub').textContent = `After subsidy · before subsidy ${iem_kpi(t.surplus_before_subsidy)}`;
}
function iem_note() {
    const d = iem.data, parts = [
        '<b>Source</b>: the posted General Ledger, the same figures as the Income Statement: revenue = accounts 4-… (credit − debit) without Subsidy Income (4-03), expenses = accounts 5-… (debit − credit); the year\'s Closing Entry is left out.',
        '<b>Office</b>: the responsibility center on the JEV line; a district counts in its regional office, a department in its group.',
    ];
    const u = d.unassigned;
    if (u.lines) parts.push(`<b>No office on the entry</b>: ${u.lines} posted line${u.lines === 1 ? '' : 's'} (revenue ₱ ${iem_money(u.revenue)}, subsidy ₱ ${iem_money(u.subsidy)}, expenses ₱ ${iem_money(u.expenses)}) have no responsibility center — counted in the totals and the books, not in any office.`);
    const pd = d.pending;
    if (pd.lines) parts.push(`<b>Not posted yet</b>: ${pd.jevs} JEV${pd.jevs === 1 ? '' : 's'} of this period (revenue ₱ ${iem_money(pd.revenue)}, subsidy ₱ ${iem_money(pd.subsidy)}, expenses ₱ ${iem_money(pd.expenses)}) are still in draft or review — not counted until posted.`);
    if (d.closing.length) parts.push(`<b>Closing Entry left out</b>: ${d.closing.map(c => iem_esc(c.jev_no) + (c.book_name ? ' (' + iem_esc(c.book_name) + ')' : '')).join(', ')}.`);
    $iem('iem-note').innerHTML = parts.join(' ');
}

// ── the table: offices (a tree) or books ──
const iem_q = () => $iem('iem-f-q').value.trim().toLowerCase();
// the tree after the search and "with postings only": a node stays when it (or a node under it) matches
function iem_filterTree(nodes) {
    const q = iem_q(), postedOnly = $iem('iem-f-show').value === 'posted';
    const keep = n => {
        const kids = iem_filterTree(n.children || []);
        const self = (!q || `${n.code} ${n.label}`.toLowerCase().includes(q)) && (!postedOnly || n.lines > 0);
        if (n.type === 'section') return kids.length ? { ...n, children: kids } : null;
        if (self) return { ...n, children: q ? (n.children || []).filter(c => !postedOnly || c.lines > 0) : kids };
        return kids.length ? { ...n, children: kids } : null;
    };
    return nodes.map(keep).filter(Boolean);
}
function iem_paths(nodes, base = '', out = []) {
    nodes.forEach(n => { const p = `${base}/${n.type}:${n.key}`; if ((n.children || []).length) { out.push(p); iem_paths(n.children, p, out); } });
    return out;
}
const iem_cells = n => `<td class="amt-cell u-nowrap">${iem_amt(n.revenue)}</td><td class="amt-cell u-nowrap">${iem_amt(n.expenses)}</td>
    <td class="amt-cell u-nowrap">${iem_amt(n.surplus_before_subsidy)}</td><td class="amt-cell u-nowrap">${iem_amt(n.subsidy)}</td>
    <td class="amt-cell u-nowrap"><b>${iem_amt(n.surplus)}</b></td>`;
// the detail scope of a row (none for a section)
const iem_scope = n => ({ office: `rc:${n.key}`, own: `own:${n.key}`, none: '__none', book: `book:${n.key}`, total: 'all' }[n.type] || '');
const IEM_MENU_ICON = '<svg fill="currentColor" viewBox="0 0 24 24"><circle cx="12" cy="5" r="2"/><circle cx="12" cy="12" r="2"/><circle cx="12" cy="19" r="2"/></svg>';
const IEM_VIEW_ICON = '<svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>';
const iem_actions = n => {
    const scope = iem_scope(n);
    if (!scope) return '<td class="no-print"></td>';
    return `<td class="no-print u-text-center iem-act"><div class="nha-tools-menu">
        <button type="button" class="nha-menu-trigger" aria-haspopup="menu" aria-expanded="false" data-menu>${IEM_MENU_ICON}Actions</button>
        <div class="nha-tools-dropdown" role="menu">
            <button type="button" role="menuitem" class="nha-menu-item" data-view="${iem_esc(scope)}">${IEM_VIEW_ICON}View</button>
        </div></div></td>`;
};
const iem_totalRow = () => { const t = { ...iem.data.totals, type: 'total', key: 'all' };
    return `<tr class="nha-tree-total nha-tree-row" data-scope="all" tabindex="0"><td></td><td>TOTAL — CONSOLIDATED</td>${iem_cells(t)}${iem_actions(t)}</tr>`; };
function iem_render() {
    if (!iem.data) return;
    const office = iem.view === 'office';
    $iem('iem-th-name').textContent = office ? 'Office' : 'Book';
    $iem('iem-tree-tools').hidden = !office;
    $iem('iem-hint').textContent = office
        ? 'Click an office to see its revenue and expense accounts and its JEVs. A regional office includes its district offices; a group includes its departments.'
        : 'Click a book to see its revenue and expense accounts and its JEVs.';
    const rows = [iem_totalRow()];
    if (!office) {
        iem.data.books.forEach(b => rows.push(`<tr class="nha-tree-row" data-scope="${iem_esc(iem_scope(b))}" tabindex="0">
            <td class="nha-tree-code">${iem_esc(b.code)}</td><td class="nha-tree-name" style="--d:0">${iem_esc(b.label)}
            <span class="nha-tree-sub">${b.lines} posted line${b.lines === 1 ? '' : 's'}</span></td>${iem_cells(b)}${iem_actions(b)}</tr>`));
        $iem('iem-body').innerHTML = rows.join('');
        return;
    }
    const tree = iem_filterTree(iem.data.offices);
    if (iem.allOpen) { iem.open = new Set(iem_paths(iem.data.offices)); iem.allOpen = false; }   // fully open: every responsibility center shows
    const forceOpen = !!iem_q();
    const walk = (nodes, d, base) => nodes.forEach(n => {
        const p = `${base}/${n.type}:${n.key}`, kids = (n.children || []).length, open = forceOpen || iem.open.has(p);
        const caret = kids ? `<svg class="nha-tree-caret${open ? ' open' : ''}" viewBox="0 0 24 24" fill="none" stroke-width="2.5"><path d="M9 6l6 6-6 6"/></svg>` : '';
        const sub = n.type === 'section' ? `${n.office_count} office${n.office_count === 1 ? '' : 's'}`
            : n.type === 'none' ? 'Lines with no responsibility center'
            : [n.office_type, `${n.lines} posted line${n.lines === 1 ? '' : 's'}`].filter(Boolean).join(' · ');
        rows.push(`<tr class="nha-tree-row${kids ? ' nha-tree-group' : ''}${d ? '' : ' nha-tree-d0'}" data-path="${iem_esc(p)}" data-kids="${kids ? 1 : ''}"
            data-scope="${iem_esc(iem_scope(n))}" tabindex="0">
            <td class="nha-tree-code">${iem_esc(n.code || '')}</td>
            <td class="nha-tree-name" style="--d:${d}">${caret}${iem_esc(n.label)}<span class="nha-tree-sub">${iem_esc(sub)}</span></td>${iem_cells(n)}${iem_actions(n)}</tr>`);
        if (kids && open) walk(n.children, d + 1, p);
    });
    walk(tree, 0, '');
    if (!tree.length) rows.push('<tr><td colspan="8"><div class="nha-empty nha-empty-sm"><div class="nha-empty-title">No office matches the search.</div></div></td></tr>');
    $iem('iem-body').innerHTML = rows.join('');
}

// ── Actions menu (fixed position so the scrolling table never clips it) ──
function iem_closeMenus() {
    document.querySelectorAll('#iem-root .nha-tools-dropdown.open').forEach(d => {
        d.classList.remove('open');
        d.closest('.nha-tools-menu').querySelector('.nha-menu-trigger').setAttribute('aria-expanded', 'false');
    });
}
function iem_toggleMenu(btn) {
    const drop = btn.closest('.nha-tools-menu').querySelector('.nha-tools-dropdown'), wasOpen = drop.classList.contains('open');
    iem_closeMenus();
    if (wasOpen) return;
    drop.classList.add('open');
    btn.setAttribute('aria-expanded', 'true');
    const r = btn.getBoundingClientRect(), h = drop.offsetHeight;
    drop.style.top = (r.bottom + 4 + h <= window.innerHeight - 8 ? r.bottom + 4 : Math.max(8, r.top - 4 - h)) + 'px';
    drop.style.right = (document.documentElement.clientWidth - r.right) + 'px';
}

// ── detail: one office / book / everything ──
async function iem_open(scope) {
    $iem('iem-m-title').textContent = 'Loading…';
    $iem('iem-m-body').innerHTML = '<div class="nha-loader"><span class="nha-spinner-sm"></span> Loading…</div>';
    $iem('iem-overlay').classList.add('open');
    try {
        const d = (await iem_req('income-expense-monitoring/detail', { ...iem_filters(), scope })).data;
        const t = d.totals, book = $iem('iem-f-book');
        $iem('iem-m-title').textContent = d.label;
        const stat = (l, v) => `<div class="nha-kpi-card nha-kpi-static nha-sc-plain"><div class="nha-kpi-label">${l}</div><div class="nha-kpi-val nha-kpi-val-md u-font-mono">${v}</div></div>`;
        $iem('iem-m-body').innerHTML = `
            <p class="u-text-sm u-text-muted mb-2">${iem_esc(iem_periodText(d.period))} · ${book.value ? iem_esc(book.options[book.selectedIndex].text) : 'All books'} · posted General Ledger</p>
            <div class="nha-kpi-grid">
                ${stat('Revenue', iem_kpi(t.revenue))}${stat('Expenses', iem_kpi(t.expenses))}${stat('Surplus / (Deficit) Before Subsidy', iem_kpi(t.surplus_before_subsidy))}
                ${stat('Subsidy Income', iem_kpi(t.subsidy))}${stat('Surplus / (Deficit)', iem_kpi(t.surplus))}
            </div>
            <div class="nha-tabs"><button type="button" class="nha-tab active" data-tab="acc">Accounts (${d.accounts.length})</button>
                <button type="button" class="nha-tab" data-tab="jev">JEVs (${d.jevs.length}${d.jevs_more ? '+' : ''})</button></div>
            <div class="nha-panel active" data-pane="acc">${iem_tabAccounts(d.accounts)}</div>
            <div class="nha-panel" data-pane="jev">${iem_tabJevs(d.jevs, d.jevs_more)}</div>`;
    } catch (e) {
        $iem('iem-m-title').textContent = 'Income and Expense';
        $iem('iem-m-body').innerHTML = `<div class="nha-error">${iem_esc(e.message)}</div>`;
    }
}
const iem_table = (head, rows, empty) => rows.length
    ? `<div class="nha-table-wrap"><div class="nha-tbl-scroll"><table class="nha-tbl"><thead><tr>${head}</tr></thead><tbody>${rows.join('')}</tbody></table></div></div>`
    : `<div class="nha-empty nha-empty-sm"><div class="nha-empty-text">${empty}</div></div>`;
// Revenue, Subsidy Income, Expenses — each with its chart groups (4-02 Service and Business Income …) and accounts
function iem_tabAccounts(list) {
    const rows = [];
    [['revenue', 'Revenue'], ['subsidy', 'Subsidy Income'], ['expenses', 'Expenses']].forEach(([kind, title]) => {
        const acc = list.filter(a => a.kind === kind);
        if (!acc.length) return;
        rows.push(`<tr class="u-font-semibold"><td colspan="2">${title}</td><td class="amt-cell u-nowrap">${iem_amt(acc.reduce((s, a) => s + Number(a.amount), 0))}</td><td></td></tr>`);
        [...new Set(acc.map(a => a.group_code))].forEach(g => {
            const ga = acc.filter(a => a.group_code === g);
            rows.push(`<tr><td colspan="4" class="u-text-sm u-text-muted"><b>${iem_esc(g)}</b> ${iem_esc(ga[0].group_title)}</td></tr>`);
            ga.forEach(a => rows.push(`<tr><td class="u-font-mono u-nowrap">${iem_esc(a.account_code)}</td><td>${iem_esc(a.account_title)}</td>
                <td class="amt-cell u-nowrap">${iem_amt(a.amount)}</td><td class="u-text-right">${a.lines}</td></tr>`));
        });
    });
    return iem_table('<th>Account</th><th>Title</th><th class="text-right">Amount</th><th class="text-right">Lines</th>', rows, 'No posted revenue or expense for this period.');
}
function iem_tabJevs(list, more) {
    const rows = list.map(j => `<tr>
        <td class="u-nowrap"><a class="nha-btn nha-btn-outline nha-btn-xs u-nowrap" href="${IEM_JEV}?view_jev=${encodeURIComponent(j.jev_id)}&status=${encodeURIComponent(j.status || '')}"
            target="_blank" rel="noopener" title="Open the JEV in a new tab">${IEM_VIEW_ICON} ${iem_esc(j.jev_no || '#' + j.jev_id)}</a>
            ${j.jev_type ? `<div class="nha-td-xs">${iem_esc(j.jev_type)}</div>` : ''}</td>
        <td>${iem_date(j.posting_date)}</td><td>${iem_esc(j.book_name || '')}</td><td class="u-nowrap">${j.rc_ids ? iem_esc(j.rc_ids) : IEM_DASH}</td>
        <td>${iem_esc(j.particulars || '')}</td>
        <td class="amt-cell u-nowrap">${iem_amt(j.revenue)}</td><td class="amt-cell u-nowrap">${iem_amt(j.expenses)}</td><td class="amt-cell u-nowrap">${iem_amt(j.subsidy)}</td></tr>`);
    return (more ? '<p class="u-text-sm u-text-muted mb-2">The latest 500 JEVs are listed; narrow the period to see the rest.</p>' : '')
        + iem_table('<th>JEV No.</th><th>Posting Date</th><th>Book</th><th>Office (RC)</th><th>Particulars</th><th class="text-right">Revenue</th><th class="text-right">Expenses</th><th class="text-right">Subsidy</th>',
            rows, 'No posted JEV with revenue or expense for this period.');
}
function iem_close() { $iem('iem-overlay').classList.remove('open'); }

/* ── Excel: menu-less, the same flow as the Income Statement's export — Excel → preview → Download Excel ──────────────────
   iem_sheetModel() is the ONE source the preview and the workbook are both made from, so the two can't disagree. Two sheets:
   By Office (every office of the tree as on screen — the search / "Show" applied — fully expanded) and By Book. Same styling as
   the Income Statement's workbook: centred title lines, a #D9E1F2 header, amounts #,##0.00 with ( ) for negatives and "-" for
   zero, the TOTAL row bold with a top rule and a double bottom rule, sections in a grey band, offices indented by level. */
const IEM_NUM = '#,##0.00;(#,##0.00);"-"';
const iem_xp = { seq: 0, file: null, model: null, sheet: 0 };
const iem_amounts = n => [n.revenue, n.expenses, n.surplus_before_subsidy, n.subsidy, n.surplus].map(Number);
function iem_sheetModel() {
    const d = iem.data, book = $iem('iem-f-book');
    const sub = `${iem_periodText(d.period)} · ${book.value ? book.options[book.selectedIndex].text : 'All books'} · posted General Ledger`;
    const head = name => ['Code', name, 'Revenue', 'Expenses', 'Surplus / (Deficit) Before Subsidy', 'Subsidy Income', 'Surplus / (Deficit)'];
    const titles = label => [
        { text: 'NATIONAL HOUSING AUTHORITY', bold: true },
        { text: 'INCOME AND EXPENSE MONITORING', bold: true },
        { text: label, bold: true },
        { text: sub, bold: false },
        { text: '(In Philippine Peso)', bold: false },
    ];
    const total = { kind: 'grand', code: '', title: 'TOTAL — CONSOLIDATED', depth: 0, values: iem_amounts(d.totals) };
    const office = [total];
    const walk = (nodes, depth) => nodes.forEach(n => {
        const kids = n.children || [];
        office.push({ kind: n.type === 'section' ? 'section' : (kids.length ? 'group' : 'line'), code: n.code || '', title: n.label, depth, values: iem_amounts(n) });
        walk(kids, depth + 1);
    });
    walk(iem_filterTree(d.offices), 0);
    const books = [total, ...d.books.map(b => ({ kind: 'line', code: b.code || '', title: b.label, depth: 0, values: iem_amounts(b) }))];
    return {
        stem: `Income-Expense-Monitoring_FY${d.period.fiscal_year}` + (d.period.month_from === 1 && d.period.month_to === 12 ? '' : `_M${d.period.month_from}-${d.period.month_to}`),
        info: sub,
        sheets: [
            { name: 'By Office', titleLines: titles('BY OFFICE (DEPARTMENTAL)'), head: head('Office'), rows: office },
            { name: 'By Book', titleLines: titles('BY BOOK'), head: head('Book'), rows: books },
        ],
    };
}
function iem_buildWorkbook(m) {
    const wb = new ExcelJS.Workbook(), thin = { style: 'thin' };
    const fill = argb => ({ type: 'pattern', pattern: 'solid', fgColor: { argb } });
    m.sheets.forEach(sh => {
        const n = sh.head.length;
        const ws = wb.addWorksheet(sh.name, { pageSetup: { paperSize: 9, orientation: 'landscape', fitToPage: true, fitToWidth: 1, fitToHeight: 0 } });
        ws.columns = sh.head.map((_, i) => ({ width: i === 0 ? 22 : (i === 1 ? 58 : 20) }));
        sh.titleLines.forEach(l => {
            const r = ws.addRow([l.text]);
            ws.mergeCells(r.number, 1, r.number, n);
            r.getCell(1).alignment = { horizontal: 'center' };
            r.getCell(1).font = { bold: l.bold, size: 11 };
        });
        ws.addRow([]);
        const hd = ws.addRow(sh.head);
        hd.eachCell((c, i) => {
            c.font = { bold: true };
            c.fill = fill('FFD9E1F2');
            c.border = { top: thin, bottom: thin, left: thin, right: thin };
            c.alignment = { horizontal: i > 2 ? 'right' : 'center', vertical: 'middle', wrapText: true };
        });
        sh.rows.forEach(row => {
            const r = ws.addRow([row.code, row.title, ...row.values]);
            for (let i = 3; i <= n; i++) r.getCell(i).numFmt = IEM_NUM;
            r.getCell(2).alignment = { indent: row.depth };
            if (row.kind === 'grand') r.eachCell(c => { c.font = { bold: true }; c.border = { top: thin, bottom: { style: 'double' } }; });
            if (row.kind === 'section') r.eachCell({ includeEmpty: true }, c => { c.font = { bold: true }; c.fill = fill('FFEDEDED'); });
            if (row.kind === 'group') r.eachCell(c => { c.font = { bold: true }; });
        });
        ws.views = [{ state: 'frozen', ySplit: hd.number }];
    });
    return wb;
}
// The preview: one sheet of the workbook drawn as a spreadsheet (row numbers, column letters) — keep in step with iem_buildWorkbook()
function iem_xpSheetHtml(sh) {
    const n = sh.head.length;
    const num = v => Math.abs(v) < 0.005 ? '-' : (v < 0 ? `(${iem_money(-v)})` : iem_money(v));
    const out = [];
    let rn = 0;
    const row = cells => { rn++; out.push(`<tr><td class="rn">${rn}</td>${cells}</tr>`); };
    sh.titleLines.forEach(l => row(`<td colspan="${n}" style="text-align:center;${l.bold ? 'font-weight:700;' : ''}">${iem_esc(l.text)}</td>`));
    row('<td></td>'.repeat(n));
    const hd = 'background:#D9E1F2;font-weight:700;border:1px solid #000;white-space:normal;';
    row(sh.head.map((h, i) => `<td style="${hd}text-align:${i > 1 ? 'right' : 'center'};">${iem_esc(h)}</td>`).join(''));
    sh.rows.forEach(r => {
        const st = r.kind === 'grand' ? 'font-weight:700;border-top:1px solid #000;border-bottom:3px double #000;'
            : r.kind === 'section' ? 'font-weight:700;background:#EDEDED;'
            : r.kind === 'group' ? 'font-weight:700;' : '';
        row(`<td style="${st}">${iem_esc(r.code)}</td><td style="${st}padding-left:${6 + r.depth * 14}px;">${iem_esc(r.title)}</td>`
            + r.values.map(v => `<td class="n" style="${st}">${num(v)}</td>`).join(''));
    });
    const cols = ['<col style="width:34px">', ...sh.head.map((_, i) => `<col style="width:${i === 0 ? 150 : (i === 1 ? 380 : 140)}px">`)].join('');
    const letters = sh.head.map((_, i) => `<th>${String.fromCharCode(65 + i)}</th>`).join('');
    return `<table class="nha-xp-xl"><colgroup>${cols}</colgroup><thead><tr><th></th>${letters}</tr></thead><tbody>${out.join('')}</tbody></table>`;
}
function iem_xpState(msg, err) {
    $iem('iem-xp-msg').hidden = !msg;
    if (msg) $iem('iem-xp-msg').textContent = msg;
    $iem('iem-xp-err').hidden = !err;
    if (err) $iem('iem-xp-err').textContent = err;
}
function iem_xpShow(i) {
    iem_xp.sheet = i;
    $iem('iem-xp-tabs').querySelectorAll('.nha-tab').forEach(b => b.classList.toggle('active', Number(b.dataset.sheet) === i));
    $iem('iem-xp-sheet').innerHTML = iem_xpSheetHtml(iem_xp.model.sheets[i]);
    $iem('iem-xp-sheet').hidden = false;
    $iem('iem-xp-sheet').closest('.nha-xp-stage').scrollTop = 0;
}
async function iem_openExcel() {
    if (!iem.data) { iem_toast('Nothing to export yet.', 'info'); return; }
    if (!window.ExcelJS) { iem_toast('The Excel library did not load — check the internet connection and reload.', 'error'); return; }
    const my = ++iem_xp.seq;
    iem_xp.file = null;
    iem_xp.model = iem_sheetModel();
    $iem('iem-xp-info').textContent = iem_xp.model.info;
    $iem('iem-xp-tabs').innerHTML = iem_xp.model.sheets.map((sh, i) => `<button type="button" class="nha-tab" role="tab" data-sheet="${i}">${iem_esc(sh.name)}</button>`).join('');
    $iem('iem-xp-download').disabled = true;
    $iem('iem-xp-sheet').hidden = true;
    iem_xpState('Loading preview…', '');
    $iem('iem-xp-overlay').classList.add('open');
    try {
        const buf = await iem_buildWorkbook(iem_xp.model).xlsx.writeBuffer();
        if (my !== iem_xp.seq) return;   // closed or reopened while building
        iem_xp.file = { blob: new Blob([buf], { type: 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' }), filename: iem_xp.model.stem + '.xlsx' };
        iem_xpShow(iem.view === 'book' ? 1 : 0);   // opens on the sheet of the tab on screen
        iem_xpState('', '');
        $iem('iem-xp-download').disabled = false;
    } catch (e) {
        if (my !== iem_xp.seq) return;
        iem_xpState('The preview could not be loaded.', e.message);
    }
}
function iem_closeExcel() {
    iem_xp.seq++;
    $iem('iem-xp-overlay').classList.remove('open');
    $iem('iem-xp-sheet').innerHTML = '';
    iem_xp.file = null;
}
function iem_downloadExcel() {
    if (!iem_xp.file) return;
    const a = document.createElement('a'), url = URL.createObjectURL(iem_xp.file.blob);
    a.href = url;
    a.download = iem_xp.file.filename;
    document.body.appendChild(a); a.click(); a.remove();
    setTimeout(() => URL.revokeObjectURL(url), 1000);
}

// ── events ──
document.addEventListener('DOMContentLoaded', async () => {
    await iem_loadFilters();
    iem_load();
    ['iem-f-fy', 'iem-f-from', 'iem-f-to', 'iem-f-book'].forEach(id => $iem(id).addEventListener('change', iem_load));
    $iem('iem-f-show').addEventListener('change', iem_render);
    $iem('iem-f-q').addEventListener('input', () => { clearTimeout(iem.timer); iem.timer = setTimeout(iem_render, 250); });
    $iem('iem-clear').addEventListener('click', () => {
        $iem('iem-f-fy').selectedIndex = 0;
        $iem('iem-f-from').value = '1'; $iem('iem-f-to').value = '12';
        ['iem-f-book', 'iem-f-show', 'iem-f-q'].forEach(id => { $iem(id).value = ''; });
        iem.allOpen = true;
        iem_load();
    });
    $iem('iem-refresh').addEventListener('click', iem_load);
    $iem('iem-excel').addEventListener('click', iem_openExcel);
    $iem('iem-xp-download').addEventListener('click', iem_downloadExcel);
    $iem('iem-xp-close').addEventListener('click', iem_closeExcel);
    $iem('iem-xp-overlay').addEventListener('click', e => { if (e.target === $iem('iem-xp-overlay')) iem_closeExcel(); });
    $iem('iem-xp-tabs').addEventListener('click', e => { const b = e.target.closest('[data-sheet]'); if (b) iem_xpShow(Number(b.dataset.sheet)); });
    $iem('iem-expand').addEventListener('click', () => { if (iem.data) { iem.open = new Set(iem_paths(iem.data.offices)); iem_render(); } });
    $iem('iem-collapse').addEventListener('click', () => { iem.open.clear(); iem_render(); });
    document.querySelectorAll('#iem-root > .nha-tabs .nha-tab').forEach(b => b.addEventListener('click', () => {
        document.querySelectorAll('#iem-root > .nha-tabs .nha-tab').forEach(x => x.classList.toggle('active', x === b));
        iem.view = b.dataset.view;
        iem_render();
    }));
    // a row with offices under it opens / closes; any other row (an office, a book, TOTAL) opens its detail
    const onRow = tr => {
        if (!tr) return;
        if (tr.dataset.kids) {
            const p = tr.dataset.path;
            iem.open.has(p) ? iem.open.delete(p) : iem.open.add(p);
            return iem_render();
        }
        if (tr.dataset.scope) iem_open(tr.dataset.scope);
    };
    $iem('iem-body').addEventListener('click', e => {
        const trig = e.target.closest('[data-menu]'), view = e.target.closest('[data-view]');
        if (trig) return iem_toggleMenu(trig);
        if (view) { iem_closeMenus(); return iem_open(view.dataset.view); }
        if (e.target.closest('td.iem-act')) return;
        onRow(e.target.closest('tr.nha-tree-row'));
    });
    $iem('iem-body').addEventListener('keydown', e => {
        if (e.target.closest('td.iem-act')) return;
        if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); onRow(e.target.closest('tr.nha-tree-row')); }
    });
    document.addEventListener('mousedown', e => { if (!e.target.closest('#iem-root .nha-tools-menu')) iem_closeMenus(); });
    document.addEventListener('scroll', iem_closeMenus, true);
    window.addEventListener('resize', iem_closeMenus);
    $iem('iem-m-body').addEventListener('click', e => {
        const tab = e.target.closest('.nha-tab');
        if (!tab) return;
        $iem('iem-m-body').querySelectorAll('.nha-tab').forEach(b => b.classList.toggle('active', b === tab));
        $iem('iem-m-body').querySelectorAll('.nha-panel').forEach(p => p.classList.toggle('active', p.dataset.pane === tab.dataset.tab));
    });
    $iem('iem-m-close').addEventListener('click', iem_close);
    $iem('iem-m-close2').addEventListener('click', iem_close);
    $iem('iem-overlay').addEventListener('click', e => { if (e.target === $iem('iem-overlay')) iem_close(); });
    document.addEventListener('keydown', e => { if (e.key === 'Escape') { iem_closeMenus(); if ($iem('iem-overlay').classList.contains('open')) iem_close(); if ($iem('iem-xp-overlay').classList.contains('open')) iem_closeExcel(); } });
});
</script>
