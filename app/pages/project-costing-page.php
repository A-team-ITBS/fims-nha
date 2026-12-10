<?php
namespace PHPMaker2024\FIMS;
@session_start();

/*
 * project-costing-page.php — Project Costing (page ProjectCostingPage, Monitoring; API app/routes/project_costing.php → ProjectCostingService).
 * Read-only. The cost accumulated per project, rolled up Program › Sub-Program › Region › Project:
 *   Approved Budget (approved budget requests) · RFA / LAA (approved allocations) · Disbursed (DVs released / in process, split per project)
 *   · JEV / GL Cost (posted cost accounts) · % Accomplishment (IAR Infrastructure work accomplishment).
 * Click a project → its RFA / LAA, DV billings, JEVs and Statements of Work Accomplishment.
 */
$_pc_api = rtrim((string) Config('API.FIMS_URL'), '/');
$_pc_api = preg_match('~/api$~', $_pc_api) ? $_pc_api : $_pc_api . '/api';
?>

<link rel="stylesheet" href="<?php echo GetUrl('_shared/css/nha-fims.css'); ?>?v=<?php echo @filemtime(dirname(__DIR__, 2) . '/_shared/css/nha-fims.css'); ?>" />
<style>
/* page-only: the table's minimum width (everything else comes from nha-fims.css — nha-tbl-bar, nha-tree, nha-sc-plain, nha-kpi-card …) */
#pc-root .pc-tbl { min-width: 1380px; }
</style>

<div id="pc-root" class="nha-root">

    <div class="app-page-header no-print">
        <div class="app-page-header-icon">
            <svg width="22" height="22" fill="none" viewBox="0 0 24 24" stroke="#fff" stroke-width="1.8">
                <path stroke-linecap="round" stroke-linejoin="round" d="M3 21h18M5 21V10l7-5 7 5v11M9 21v-6h6v6M9 10h.01M15 10h.01"/>
            </svg>
        </div>
        <div>
            <h1 class="app-page-title">Project Costing</h1>
            <p class="app-page-subtitle">Cost accumulated per program, sub-program, region and project: approved budget, RFA / LAA, DV billings, posted JEVs, and accomplishment vs. disbursement</p>
        </div>
        <div class="app-page-header-actions">
            <button id="pc-refresh" type="button" class="nha-btn-hdr" title="Refresh">
                <svg width="13" height="13" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/></svg>
                Refresh
            </button>
        </div>
    </div>

    <div class="nha-summary">
        <div class="nha-sc nha-sc-plain"><div class="nha-sc-top"><div>
            <div class="nha-sc-label">Approved Budget</div><div class="nha-sc-val" id="pc-k-budget">—</div>
        </div></div><p class="nha-kpi-sub" id="pc-k-budget-sub">Approved budget requests (revised amount)</p></div>
        <div class="nha-sc nha-sc-plain"><div class="nha-sc-top"><div>
            <div class="nha-sc-label">RFA / LAA</div><div class="nha-sc-val" id="pc-k-rfa">—</div>
        </div></div><p class="nha-kpi-sub" id="pc-k-rfa-sub">Approved RFAs and LAAs</p></div>
        <div class="nha-sc nha-sc-plain"><div class="nha-sc-top"><div>
            <div class="nha-sc-label">Disbursed (Released)</div><div class="nha-sc-val" id="pc-k-rel">—</div>
        </div></div><p class="nha-kpi-sub" id="pc-k-rel-sub">Released DVs</p></div>
        <div class="nha-sc nha-sc-plain"><div class="nha-sc-top"><div>
            <div class="nha-sc-label">JEV / GL Cost</div><div class="nha-sc-val" id="pc-k-gl">—</div>
        </div></div><p class="nha-kpi-sub" id="pc-k-gl-sub">Posted to the General Ledger</p></div>
    </div>

    <div class="nha-filters no-print">
        <div class="nha-filter-row">
            <div class="nha-filter-group">
                <label class="nha-filter-label" for="pc-f-fy">Fiscal Year</label>
                <select id="pc-f-fy" class="nha-filter-select"><option value="">All Years</option></select>
            </div>
            <div class="nha-filter-group">
                <label class="nha-filter-label" for="pc-f-program">Program</label>
                <select id="pc-f-program" class="nha-filter-select"><option value="">All Programs</option></select>
            </div>
            <div class="nha-filter-group">
                <label class="nha-filter-label" for="pc-f-region">Region</label>
                <select id="pc-f-region" class="nha-filter-select"><option value="">All Regions</option></select>
            </div>
            <div class="nha-filter-group nha-filter-group-search">
                <label class="nha-filter-label" for="pc-f-q">Search</label>
                <div class="nha-filter-search-wrap">
                    <input id="pc-f-q" type="search" class="nha-filter-input" placeholder="Project code or name…" autocomplete="off">
                </div>
            </div>
            <div class="nha-filter-group-actions">
                <button type="button" id="pc-clear" class="nha-btn nha-btn-outline nha-btn-sm">Clear</button>
            </div>
        </div>
    </div>

    <div class="nha-table-wrap">
        <div class="nha-tbl-bar">
            <span class="nha-tbl-bar-hint" id="pc-hint">Click a project to see its RFA / LAA, DV billings, JEVs and accomplishment.</span>
            <div class="nha-tbl-bar-tools">
                <button type="button" class="nha-btn nha-btn-outline nha-btn-sm" id="pc-expand">Expand all</button>
                <button type="button" class="nha-btn nha-btn-outline nha-btn-sm" id="pc-collapse">Collapse all</button>
            </div>
        </div>
        <div class="nha-tbl-scroll">
            <table class="nha-tbl nha-tree pc-tbl">
                <thead><tr>
                    <th>Code</th>
                    <th>Program / Sub-Program / Region / Project</th>
                    <th class="text-right">Approved Budget</th>
                    <th class="text-right">RFA / LAA</th>
                    <th class="text-right">Disbursed — Released</th>
                    <th class="text-right">Disbursed — In Process</th>
                    <th class="text-right">JEV / GL Cost</th>
                    <th class="text-right">% Accomplishment</th>
                    <th class="text-center no-print">Actions</th>
                </tr></thead>
                <tbody id="pc-body"><tr><td colspan="9"><div class="nha-loader"><span class="nha-spinner-sm"></span> Loading…</div></td></tr></tbody>
            </table>
        </div>
        <p class="nha-tbl-note">
            <b>Disbursed</b>: DVs on the project's approved RFAs / LAAs (Admin Fee DVs excluded); a DV citing several projects is split by each project's share of its RFA amount.
            <b>JEV / GL Cost</b>: posted debit − credit on cost accounts (expenses 5-… and assets other than Cash / Receivables, e.g. Work-in-Process) of the project's DV JEVs and its infrastructure JEVs.
            <b>% Accomplishment</b>: the latest IAR Infrastructure Statement of Work Accomplishment (each billing's statement is cumulative) — blank when none; group rows weigh each project by its RFA / LAA.
        </p>
    </div>

    <!-- project detail -->
    <div class="nha-overlay" id="pc-overlay">
        <div class="nha-modal u-modal-w-90 u-modal-h-90" role="dialog" aria-modal="true" aria-labelledby="pc-m-title">
            <div class="nha-modal-hdr">
                <h3 class="nha-modal-title" id="pc-m-title">Project</h3>
                <button type="button" class="nha-modal-close" id="pc-m-close" aria-label="Close">&times;</button>
            </div>
            <div class="nha-modal-body" id="pc-m-body"></div>
            <div class="nha-modal-foot">
                <button type="button" class="nha-btn nha-btn-outline" id="pc-m-close2">Close</button>
            </div>
        </div>
    </div>
</div>

<script>
const PC_API = '<?php echo $_pc_api; ?>';
const $pc = id => document.getElementById(id);
const pc = { tree: [], totals: null, open: new Set(), allOpen: true, seq: 0, timer: null, detail: {}, detailPage: {} };
// project window tabs: rows per page (Accomplishment is a list of SWA cards, so fewer per page)
const PC_PAGE_SIZE = { rfa: 10, dv: 10, jev: 10, swa: 5 };

const pc_esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
const PC_DASH = '<span class="nha-text-muted">—</span>';
const PC_AMT = 'class="amt-cell u-nowrap"';
const pc_money = n => Number(n || 0).toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
const pc_amt = n => Number(n || 0) ? pc_money(n) : PC_DASH;
const pc_kpi = n => '₱ ' + pc_money(n);
// a % with a small bar (the shared coverage bar); over 100% shows red
function pc_pct(p) {
    if (p === null || p === undefined) return PC_DASH;
    const v = Number(p), w = Math.max(0, Math.min(100, v));
    return `<span class="u-nowrap"><span class="fims-coverage-bar"><span class="fims-coverage-fill fims-progress-fill d-block${v > 100 ? ' danger' : ''}" style="width:${w}%"></span></span>`
        + `<b class="u-font-mono u-text-sm">${v.toFixed(2)}%</b></span>`;
}
const pc_date = d => d ? pc_esc(String(d).slice(0, 10)) : PC_DASH;

function pc_toast(msg, type = 'info') {
    if (window.Swal) Swal.mixin({ toast: true, position: 'top-end', showConfirmButton: false, timer: 4000 }).fire({ icon: type, title: msg });
}
// `path` has no leading slash, e.g. pc_req('project-costing/filters'). The sub-folder shim (_shared/subfolder-prefix.php) adds the
// sub-folder to any quoted string that starts with a slash, so a leading slash here would request /fims-nha/api/fims-nha/project-costing/….
async function pc_req(path, params = {}) {
    const qs = new URLSearchParams(Object.entries(params).filter(([, v]) => v !== '' && v !== null && v !== undefined)).toString();
    const headers = { Accept: 'application/json' };
    const t = window.ew && window.ew.API_JWT_TOKEN;
    if (t) headers['X-Authorization'] = 'Bearer ' + t;
    const res = await fetch(PC_API + '/' + path + (qs ? '?' + qs : ''), { credentials: 'same-origin', headers });
    const json = await res.json().catch(() => ({}));
    if (!res.ok || json.success === false) throw new Error(json.message || 'HTTP ' + res.status);
    return json;
}
const pc_filters = () => ({ fiscal_year: $pc('pc-f-fy').value, program_code: $pc('pc-f-program').value, region_id: $pc('pc-f-region').value, q: $pc('pc-f-q').value.trim() });

// ── filters ──
async function pc_loadFilters() {
    try {
        const d = (await pc_req('project-costing/filters')).data;
        $pc('pc-f-fy').insertAdjacentHTML('beforeend', d.fiscal_years.map(y => `<option value="${y}">${y}</option>`).join(''));
        $pc('pc-f-program').insertAdjacentHTML('beforeend', d.programs.map(p => `<option value="${pc_esc(p.code)}">${pc_esc(p.code)} — ${pc_esc(p.name)}</option>`).join(''));
        $pc('pc-f-region').insertAdjacentHTML('beforeend', d.regions.map(r => `<option value="${pc_esc(r.id)}">${pc_esc(r.name)}</option>`).join(''));
    } catch (e) { pc_toast(e.message, 'error'); }
}

// ── summary + tree ──
async function pc_load() {
    const seq = ++pc.seq;
    $pc('pc-body').innerHTML = '<tr><td colspan="9"><div class="nha-loader"><span class="nha-spinner-sm"></span> Loading…</div></td></tr>';
    try {
        const r = await pc_req('project-costing/summary', pc_filters());
        if (seq !== pc.seq) return;
        pc.tree = r.data || [];
        pc.totals = r.totals;
        pc_kpis(r.totals, r.project_count);
        pc_render();
    } catch (e) {
        if (seq !== pc.seq) return;
        $pc('pc-body').innerHTML = `<tr><td colspan="9"><div class="nha-error">${pc_esc(e.message)}</div></td></tr>`;
    }
}
function pc_kpis(t, count) {
    $pc('pc-k-budget').textContent = pc_kpi(t.budget);
    $pc('pc-k-budget-sub').textContent = `${count} project${count === 1 ? '' : 's'} · approved budget requests`;
    $pc('pc-k-rfa').textContent = pc_kpi(t.rfa_laa);
    $pc('pc-k-rfa-sub').textContent = `RFA ₱ ${pc_money(t.rfa)} · LAA ₱ ${pc_money(t.laa)}`;
    $pc('pc-k-rel').textContent = pc_kpi(t.released);
    $pc('pc-k-rel-sub').textContent = `In process ₱ ${pc_money(t.in_process)}`;
    $pc('pc-k-gl').textContent = pc_kpi(t.gl_cost);
    $pc('pc-k-gl-sub').textContent = 'Posted cost' + (t.physical_pct !== null ? ` · ${t.physical_pct}% accomplishment` : '');
}
function pc_paths(nodes, base = '', out = []) {
    nodes.forEach(n => { const p = `${base}/${n.type}:${n.key}`; if (n.type !== 'project') { out.push(p); pc_paths(n.children || [], p, out); } });
    return out;
}
function pc_render() {
    if (!pc.tree.length) {
        const f = pc_filters(), filtered = f.fiscal_year || f.program_code || f.region_id || f.q;
        $pc('pc-body').innerHTML = `<tr><td colspan="9"><div class="nha-empty nha-empty-sm"><div class="nha-empty-title">${filtered ? 'No data available for the selected filters.' : 'No data available.'}</div></div></td></tr>`;
        return;
    }
    if (pc.allOpen) { pc.open = new Set(pc_paths(pc.tree)); pc.allOpen = false; }
    const t = pc.totals, rows = [];
    rows.push(`<tr class="nha-tree-total"><td></td><td>TOTAL</td>${pc_cells(t)}<td class="no-print"></td></tr>`);
    const walk = (nodes, d, base) => nodes.forEach(n => {
        const p = `${base}/${n.type}:${n.key}`, kids = n.type !== 'project' && (n.children || []).length, open = pc.open.has(p);
        const caret = kids ? `<svg class="nha-tree-caret${open ? ' open' : ''}" viewBox="0 0 24 24" fill="none" stroke-width="2.5"><path d="M9 6l6 6-6 6"/></svg>` : '';
        const sub = n.type === 'project'
            ? `<span class="nha-tree-sub">${pc_esc(n.office_name || n.region_name || '')} · ${n.alloc_count} RFA/LAA · ${n.dv_count} DV${n.dv_count === 1 ? '' : 's'}</span>`
            : `<span class="nha-tree-sub">${n.project_count} project${n.project_count === 1 ? '' : 's'}</span>`;
        rows.push(`<tr class="nha-tree-row${n.type === 'project' ? '' : ' nha-tree-group'}${d ? '' : ' nha-tree-d0'}${kids ? ' pc-kids' : ''}" data-path="${pc_esc(p)}" data-type="${n.type}" data-code="${pc_esc(n.key)}" tabindex="0">
            <td class="nha-tree-code">${pc_esc(n.code || '')}</td>
            <td class="nha-tree-name" style="--d:${d}">${caret}${pc_esc(n.label)}${sub}</td>${pc_cells(n)}${pc_actions(n)}</tr>`);
        if (kids && open) walk(n.children, d + 1, p);
    });
    walk(pc.tree, 0, '');
    $pc('pc-body').innerHTML = rows.join('');
}
// Actions (project rows only): the shared Actions menu (nha-tools-menu) with View → the project detail. The cell keeps its
// clicks from reaching the row; the menu is placed with fixed coordinates so the table's scrolling never clips it.
const PC_MENU_ICON = '<svg fill="currentColor" viewBox="0 0 24 24"><circle cx="12" cy="5" r="2"/><circle cx="12" cy="12" r="2"/><circle cx="12" cy="19" r="2"/></svg>';
const PC_DOWN_ICON = '<svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><path d="M6 9l6 6 6-6"/></svg>';
const PC_UP_ICON = '<svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><path d="M18 15l-6-6-6 6"/></svg>';
const PC_VIEW_ICON = '<svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>';
const pc_actions = n => n.type !== 'project' ? '<td class="no-print"></td>' : `<td class="no-print u-text-center pc-act">
    <div class="nha-tools-menu">
        <button type="button" class="nha-menu-trigger" aria-haspopup="menu" aria-expanded="false" data-menu>${PC_MENU_ICON}Actions</button>
        <div class="nha-tools-dropdown" role="menu">
            <button type="button" role="menuitem" class="nha-menu-item" data-view="${pc_esc(n.key)}">${PC_VIEW_ICON}View</button>
        </div>
    </div></td>`;
function pc_closeMenus() {
    document.querySelectorAll('#pc-root .nha-tools-dropdown.open').forEach(d => {
        d.classList.remove('open');
        d.closest('.nha-tools-menu').querySelector('.nha-menu-trigger').setAttribute('aria-expanded', 'false');
    });
}
function pc_toggleMenu(btn) {
    const drop = btn.closest('.nha-tools-menu').querySelector('.nha-tools-dropdown'), wasOpen = drop.classList.contains('open');
    pc_closeMenus();
    if (wasOpen) return;
    drop.classList.add('open');
    btn.setAttribute('aria-expanded', 'true');
    const r = btn.getBoundingClientRect(), h = drop.offsetHeight;
    drop.style.top = (r.bottom + 4 + h <= window.innerHeight - 8 ? r.bottom + 4 : Math.max(8, r.top - 4 - h)) + 'px';
    drop.style.right = (document.documentElement.clientWidth - r.right) + 'px';
}
const pc_cells = n => `<td ${PC_AMT}>${pc_amt(n.budget)}</td><td ${PC_AMT}>${pc_amt(n.rfa_laa)}</td><td ${PC_AMT}>${pc_amt(n.released)}</td>
    <td ${PC_AMT}>${pc_amt(n.in_process)}</td><td ${PC_AMT}>${pc_amt(n.gl_cost)}</td><td class="u-text-right">${pc_pct(n.physical_pct)}</td>`;

// ── project detail ──
async function pc_openProject(code) {
    $pc('pc-m-title').textContent = code;
    $pc('pc-m-body').innerHTML = '<div class="nha-loader"><span class="nha-spinner-sm"></span> Loading…</div>';
    $pc('pc-overlay').classList.add('open');
    try {
        const d = (await pc_req('project-costing/project/' + encodeURIComponent(code), { fiscal_year: $pc('pc-f-fy').value })).data;
        const p = d.project;
        pc.detail = { rfa: d.allocations, dv: d.dvs, jev: d.jevs, swa: d.swas };
        pc.detailPage = { rfa: 1, dv: 1, jev: 1, swa: 1 };
        $pc('pc-m-title').textContent = `${p.code} — ${p.label}`;
        const stat = (l, v) => `<div class="nha-kpi-card nha-kpi-static nha-sc-plain"><div class="nha-kpi-label">${l}</div><div class="nha-kpi-val nha-kpi-val-md u-font-mono">${v}</div></div>`;
        const tabs = [['rfa', `RFA / LAA (${d.allocations.length})`], ['dv', `DV Billings (${d.dvs.length})`], ['jev', `JEVs (${d.jevs.length})`], ['swa', `Accomplishment (${d.swas.length})`]];
        $pc('pc-m-body').innerHTML = `
            <div class="nha-sc nha-sc-plain mb-3"><div class="row g-2 u-text-lg u-leading-relaxed">
                ${pc_kv('Project', p.code, p.label, 'col-12')}
                ${pc_kv('Program', p.program_code, p.program_name)}${pc_kv('Sub-Program', p.sub_program_code, p.sub_program_name)}
                ${pc_kv('Region', '', p.region_name)}${p.office_name && p.office_name !== p.region_name ? pc_kv('Office', '', p.office_name) : ''}
            </div></div>
            <div class="nha-kpi-grid">
                ${stat('Approved Budget', '₱ ' + pc_money(p.budget))}${stat('RFA / LAA', '₱ ' + pc_money(p.rfa_laa))}
                ${stat('Released', '₱ ' + pc_money(p.released))}${stat('In Process', '₱ ' + pc_money(p.in_process))}
                ${stat('JEV / GL Cost', '₱ ' + pc_money(p.gl_cost))}${stat('Balance (RFA / LAA − DVs)', '₱ ' + pc_money(p.rfa_laa - p.released - p.in_process))}
                <div class="nha-kpi-card nha-kpi-static nha-sc-plain"><div class="nha-kpi-label">% Accomplishment</div><div class="mt-1">${pc_pct(p.physical_pct)}</div></div>
            </div>
            <div class="nha-tabs">${tabs.map(([k, l], i) => `<button type="button" class="nha-tab${i ? '' : ' active'}" data-tab="${k}">${l}</button>`).join('')}</div>
            <div class="nha-panel active" data-pane="rfa">${pc_pane('rfa')}</div>
            <div class="nha-panel" data-pane="dv">${pc_pane('dv')}</div>
            <div class="nha-panel" data-pane="jev">${pc_pane('jev')}</div>
            <div class="nha-panel" data-pane="swa">${pc_pane('swa')}</div>`;
    } catch (e) {
        $pc('pc-m-body').innerHTML = `<div class="nha-error">${pc_esc(e.message)}</div>`;
    }
}
// "Label: value" for the detail window's header (code in bold before the name when there is one)
const pc_kv = (label, code, name, col = 'col-md-6') => `<div class="${col}"><span class="u-font-semibold u-text-heading">${label}:</span>
    <span class="u-text-body">${code ? `<b>${pc_esc(code)}</b> — ` : ''}${pc_esc(name) || '—'}</span></div>`;
const pc_table = (head, rows, empty, pager = '') => rows.length
    ? `<div class="nha-table-wrap"><div class="nha-tbl-scroll"><table class="nha-tbl"><thead><tr>${head}</tr></thead><tbody>${rows.join('')}</tbody></table></div>${pager}</div>`
    : `<div class="nha-empty nha-empty-sm"><div class="nha-empty-text">${empty}</div></div>`;
// One tab of the project window, paged on the browser side (the project call returns every row): the tab's rows for its
// current page + the shared pager (nha-pag-wrap, as on the Administration Fee page). A JEV counts as one row with its lines.
function pc_pane(tab) {
    const list = pc.detail[tab] || [], size = PC_PAGE_SIZE[tab], last = Math.max(1, Math.ceil(list.length / size));
    const page = pc.detailPage[tab] = Math.min(Math.max(1, pc.detailPage[tab] || 1), last), from = (page - 1) * size;
    return PC_TABS[tab](list.slice(from, from + size), pc_pager(tab, page, last, from, list.length, size));
}
function pc_pager(tab, page, last, from, total, size) {
    if (!total) return '';
    const btn = (p, label, cls = '') => `<button type="button" class="nha-pag-btn${cls}" data-pc-tab="${tab}" data-pc-page="${p}">${label}</button>`;
    const nums = [];
    for (let i = Math.max(1, page - 2); i <= Math.min(last, page + 2); i++) nums.push(btn(i, i, i === page ? ' active' : ''));
    return `<div class="nha-pag-wrap"><span class="nha-pag-info">Showing <strong>${from + 1}–${Math.min(from + size, total)}</strong> of <strong>${total}</strong></span>
        <div class="nha-pag-btns">${btn(page - 1, '‹', page === 1 ? ' disabled' : '')}${nums.join('')}${btn(page + 1, '›', page === last ? ' disabled' : '')}</div></div>`;
}
const pc_badge = s => `<span class="nha-bdg nha-bdg-gray nha-bdg-xs">${pc_esc(String(s || '').replace(/_/g, ' '))}</span>`;
function pc_tabRfa(list, pager = '') {
    return pc_table('<th>No.</th><th>Type</th><th>FY</th><th>Date</th><th>Office</th><th class="text-right">Amount</th><th class="text-right">Used (DVs)</th><th class="text-right">Released</th><th class="text-right">Balance</th>',
        list.map(a => `<tr><td>${pc_esc(a.allocation_number || '—')}</td><td>${pc_badge(a.alloc_type)}</td><td>${pc_esc(a.fiscal_year)}</td><td>${pc_date(a.allocation_date)}</td>
            <td>${pc_esc(a.office)}</td><td ${PC_AMT}>${pc_money(a.amount)}</td><td ${PC_AMT}>${pc_money(a.used)}</td><td ${PC_AMT}>${pc_money(a.released)}</td>
            <td ${PC_AMT}>${pc_money(a.balance)}</td></tr>`), 'No approved RFA / LAA for this project.', pager);
}
function pc_tabDv(list, pager = '') {
    return pc_table('<th>DV No.</th><th>Date</th><th>Status</th><th>Payee</th><th>Particulars</th><th>RFA</th><th class="text-right">Gross Amount</th><th class="text-right">Project Share</th><th class="text-right">Net Amount</th><th>Date Released</th>',
        list.map(v => `<tr><td><a class="nha-btn nha-btn-outline nha-btn-xs u-nowrap" href="Voucher?dv=${encodeURIComponent(v.dv_id)}" target="_blank" rel="noopener"
                title="Open the DV in a new tab">${PC_VIEW_ICON} ${pc_esc(v.dv_no || '#' + v.dv_id)}</a></td><td>${pc_date(v.dv_date)}</td>
            <td>${pc_badge(v.status)}${v.status === 'DRAFT' ? '<div class="nha-td-xs">not counted</div>' : ''}</td><td>${pc_esc(v.payee)}</td>
            <td>${v.is_billing ? '<span class="nha-bdg nha-bdg-xs">Billing</span> ' : ''}${pc_esc(v.particulars)}</td><td>${pc_esc(v.rfa_numbers || '')}</td>
            <td ${PC_AMT}>${pc_money(v.gross_amount)}</td><td ${PC_AMT}>${pc_money(v.project_share)}</td><td ${PC_AMT}>${pc_money(v.net_amount)}</td><td>${pc_date(v.released_at)}</td></tr>`),
        'No DV on this project\'s RFAs / LAAs yet.', pager);
}
function pc_tabJev(list, pager = '') {
    const rows = [];
    list.forEach(j => {
        rows.push(`<tr class="pc-jev" data-jev="${j.jev_id}" role="button" title="Show the lines"><td>${pc_esc(j.jev_no || '#' + j.jev_id)}</td><td>${pc_badge(j.jev_type || 'STANDALONE')}</td>
            <td>${pc_date(j.jev_date)}</td><td>${pc_badge(j.status)}</td><td>${pc_esc(j.book)}</td><td>${pc_esc(j.dv_no || '—')}</td>
            <td ${PC_AMT}>${pc_money(j.total_debit)}</td><td ${PC_AMT}>${pc_money(j.total_credit)}</td>
            <td class="u-text-center"><button type="button" class="nha-btn nha-btn-outline nha-btn-xs u-nowrap" data-jev-toggle aria-expanded="false">${PC_DOWN_ICON} Show lines</button></td></tr>`);
        rows.push(`<tr class="nha-tree-detail" data-lines="${j.jev_id}" hidden><td colspan="9"><table class="nha-tbl"><thead><tr><th>Account</th><th>Description</th><th class="text-right">Debit</th><th class="text-right">Credit</th></tr></thead><tbody>
            ${(j.lines || []).map(l => `<tr><td><b>${pc_esc(l.account_code)}</b> ${pc_esc(l.account_title)}</td><td>${pc_esc(l.description)}</td>
                <td ${PC_AMT}>${Number(l.debit) ? pc_money(l.debit) : ''}</td><td ${PC_AMT}>${Number(l.credit) ? pc_money(l.credit) : ''}</td></tr>`).join('')}
            </tbody></table></td></tr>`);
    });
    return pc_table('<th>JEV No.</th><th>Type</th><th>Date</th><th>Status</th><th>Book</th><th>DV No.</th><th class="text-right">Debit</th><th class="text-right">Credit</th><th class="text-center">Lines</th>', rows,
        'No JEV for this project yet.', pager);
}
function pc_tabSwa(list, pager = '') {
    if (!list.length) return '<div class="nha-empty nha-empty-sm"><div class="nha-empty-text">No Statement of Work Accomplishment (IAR Infrastructure) for this project\'s RFAs.</div></div>';
    return list.map(s => `<div class="nha-sc nha-sc-plain mb-3">
        <div class="d-flex justify-content-between flex-wrap gap-2 mb-2"><div><b>${pc_esc(s.swa_number || 'SWA #' + s.swa_id)}</b> · RFA ${pc_esc(s.allocation_number || '—')}${s.contract ? ' · ' + pc_esc(s.contract) : ''}
            <div class="nha-td-xs">Started ${pc_date(s.date_started)} · Completion ${pc_date(s.completion_date_revised)}</div></div>
            <div>${pc_pct(s.pct)}</div></div>
        ${pc_table('<th>Work item</th><th class="text-right">Cost</th><th class="text-right">Accomplishment</th>',
            (s.items || []).map(i => `<tr><td>${pc_esc(i.description || '')}</td><td ${PC_AMT}>${pc_money(i.cost)}</td><td class="u-text-right">${pc_pct(i.accomplishment_pct)}</td></tr>`), 'No work items.')}
    </div>`).join('') + (pager ? `<div class="nha-table-wrap">${pager}</div>` : '');
}
const PC_TABS = { rfa: pc_tabRfa, dv: pc_tabDv, jev: pc_tabJev, swa: pc_tabSwa };
function pc_close() { $pc('pc-overlay').classList.remove('open'); }

// ── events ──
document.addEventListener('DOMContentLoaded', () => {
    pc_loadFilters();
    pc_load();
    ['pc-f-fy', 'pc-f-program', 'pc-f-region'].forEach(id => $pc(id).addEventListener('change', () => { pc.allOpen = true; pc_load(); }));
    $pc('pc-f-q').addEventListener('input', () => { clearTimeout(pc.timer); pc.timer = setTimeout(() => { pc.allOpen = true; pc_load(); }, 350); });
    $pc('pc-clear').addEventListener('click', () => { ['pc-f-fy', 'pc-f-program', 'pc-f-region', 'pc-f-q'].forEach(id => { $pc(id).value = ''; }); pc.allOpen = true; pc_load(); });
    $pc('pc-refresh').addEventListener('click', pc_load);
    $pc('pc-expand').addEventListener('click', () => { pc.open = new Set(pc_paths(pc.tree)); pc_render(); });
    $pc('pc-collapse').addEventListener('click', () => { pc.open.clear(); pc_render(); });
    const onRow = tr => {
        if (!tr) return;
        if (tr.dataset.type === 'project') return pc_openProject(tr.dataset.code);
        if (!tr.classList.contains('pc-kids')) return;
        const p = tr.dataset.path;
        pc.open.has(p) ? pc.open.delete(p) : pc.open.add(p);
        pc_render();
    };
    $pc('pc-body').addEventListener('click', e => {
        const trig = e.target.closest('[data-menu]'), view = e.target.closest('[data-view]');
        if (trig) return pc_toggleMenu(trig);
        if (view) { pc_closeMenus(); return pc_openProject(view.dataset.view); }
        if (e.target.closest('td.pc-act')) return;
        onRow(e.target.closest('tr.nha-tree-row'));
    });
    $pc('pc-body').addEventListener('keydown', e => {
        if (e.target.closest('td.pc-act')) return;
        if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); onRow(e.target.closest('tr.nha-tree-row')); }
    });
    document.addEventListener('mousedown', e => { if (!e.target.closest('#pc-root .nha-tools-menu')) pc_closeMenus(); });
    document.addEventListener('scroll', pc_closeMenus, true);
    window.addEventListener('resize', pc_closeMenus);
    $pc('pc-m-body').addEventListener('click', e => {
        const pg = e.target.closest('[data-pc-page]');
        if (pg) {
            if (pg.classList.contains('disabled')) return;
            pc.detailPage[pg.dataset.pcTab] = Number(pg.dataset.pcPage);
            $pc('pc-m-body').querySelector(`.nha-panel[data-pane="${pg.dataset.pcTab}"]`).innerHTML = pc_pane(pg.dataset.pcTab);
            return;
        }
        const tab = e.target.closest('.nha-tab');
        if (tab) {
            $pc('pc-m-body').querySelectorAll('.nha-tab').forEach(b => b.classList.toggle('active', b === tab));
            $pc('pc-m-body').querySelectorAll('.nha-panel').forEach(p => p.classList.toggle('active', p.dataset.pane === tab.dataset.tab));
            return;
        }
        const jev = e.target.closest('tr.pc-jev');
        const lines = jev && $pc('pc-m-body').querySelector(`tr[data-lines="${jev.dataset.jev}"]`);
        if (!lines) return;
        lines.hidden = !lines.hidden;
        const btn = jev.querySelector('[data-jev-toggle]');
        btn.setAttribute('aria-expanded', String(!lines.hidden));
        btn.innerHTML = lines.hidden ? `${PC_DOWN_ICON} Show lines` : `${PC_UP_ICON} Hide lines`;
    });
    $pc('pc-m-close').addEventListener('click', pc_close);
    $pc('pc-m-close2').addEventListener('click', pc_close);
    $pc('pc-overlay').addEventListener('click', e => { if (e.target === $pc('pc-overlay')) pc_close(); });
    document.addEventListener('keydown', e => { if (e.key === 'Escape') { pc_closeMenus(); if ($pc('pc-overlay').classList.contains('open')) pc_close(); } });
});
</script>
