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
#pc-root .nha-summary { grid-template-columns: repeat(4, 1fr); }
/* the cards have no coloured left stripe on this page: a plain border all round */
#pc-root .nha-summary .nha-sc { border-left: 1px solid var(--bdr, var(--afims-border, #E4ECF2)); }
@media (max-width: 900px) { #pc-root .nha-summary { grid-template-columns: repeat(2, 1fr); } }
#pc-root .pc-toolbar { display: flex; align-items: center; justify-content: space-between; gap: 10px; flex-wrap: wrap; padding: 10px 14px; border-bottom: 1px solid var(--afims-border, #E4ECF2); }
#pc-root .pc-hint { font-size: 12px; color: var(--afims-text-muted, #62657E); }
#pc-root .pc-tools { display: flex; gap: 6px; align-items: center; }
#pc-root .pc-tools select { height: 30px; font-size: 12px; border: 1px solid var(--afims-border, #E4ECF2); border-radius: 6px; padding: 0 8px; background: var(--afims-surface, #fff); color: inherit; }
#pc-root .pc-tbl { min-width: 1280px; }
#pc-root .pc-tbl thead th { white-space: normal; line-height: 1.3; vertical-align: middle; }
#pc-root .pc-tbl thead th.text-end { text-align: right; }
#pc-root .pc-num { font-family: 'IBM Plex Mono', monospace; font-size: 12px; text-align: right; white-space: nowrap; min-width: 110px; }
#pc-root .pc-dash { color: var(--afims-text-disabled, #A9AAB8); }
#pc-root .pc-code { white-space: nowrap; font-family: 'IBM Plex Mono', monospace; font-size: 12px; width: 150px; }
#pc-root .pc-name { position: relative; line-height: 1.45; padding-left: calc(var(--d, 0) * 16px + 22px); min-width: 280px; }
#pc-root .pc-caret { position: absolute; left: calc(var(--d, 0) * 16px); top: 2px; width: 14px; height: 14px; transition: transform .15s; stroke: currentColor; }
#pc-root .pc-caret.open { transform: rotate(90deg); }
#pc-root .pc-sub { display: block; font-size: 11.5px; font-weight: 400; color: var(--afims-text-muted, #62657E); margin-top: 2px; }
#pc-root .pc-row.pc-kids { cursor: pointer; }
#pc-root .pc-row:not(.pc-t-project) > td { font-weight: 600; color: var(--afims-heading, #000E3E); }
#pc-root .pc-row.pc-d0 > td { font-weight: 700; background: var(--afims-surface-subtle, #F4F7FA); }
#pc-root .pc-row.pc-t-project { cursor: pointer; }
#pc-root .pc-row.pc-t-project:hover > td { background: var(--afims-primary-soft, #E6EBF6); }
#pc-root .pc-total > td { font-weight: 700; background: var(--afims-surface-subtle, #F4F7FA); border-bottom: 2px solid var(--afims-border, #E4ECF2); }
#pc-root .pc-pct { display: flex; align-items: center; gap: 6px; justify-content: flex-end; min-width: 120px; }
#pc-root .pc-bar { flex: 0 0 60px; height: 6px; border-radius: 3px; background: var(--afims-border, #E4ECF2); overflow: hidden; }
#pc-root .pc-bar > span { display: block; height: 100%; background: var(--afims-primary, #0035A9); }
#pc-root .pc-bar.over > span { background: #dc2626; }
#pc-root .pc-pct b { font-family: 'IBM Plex Mono', monospace; font-size: 12px; font-weight: 600; min-width: 48px; text-align: right; }
#pc-root .pc-note { margin: 0; padding: 10px 14px; font-size: 11.5px; line-height: 1.5; color: var(--afims-text-muted, #62657E); border-top: 1px solid var(--afims-border, #E4ECF2); }
/* modal */
#pc-root .pc-head-grid { display: grid; grid-template-columns: repeat(4, 1fr); gap: 10px; margin-bottom: 14px; }
@media (max-width: 760px) { #pc-root .pc-head-grid { grid-template-columns: repeat(2, 1fr); } }
#pc-root .pc-stat { border: 1px solid var(--afims-border, #E4ECF2); border-radius: 8px; padding: 8px 10px; }
#pc-root .pc-stat small { display: block; font-size: 11px; color: var(--afims-text-muted, #62657E); text-transform: uppercase; letter-spacing: .03em; }
#pc-root .pc-stat b { font-family: 'IBM Plex Mono', monospace; font-size: 13px; }
#pc-root .pc-meta { font-size: 12.5px; color: var(--afims-text-muted, #62657E); margin-bottom: 12px; line-height: 1.6; }
#pc-root .pc-tabs { margin-bottom: 10px; }
#pc-root .pc-tabpane { display: none; }
#pc-root .pc-tabpane.active { display: block; }
#pc-root .pc-mtbl td, #pc-root .pc-mtbl th { font-size: 12.5px; }
#pc-root .pc-jev-lines { display: none; }
#pc-root .pc-jev-lines.open { display: table-row; }
#pc-root .pc-jev-lines td { background: var(--afims-surface-subtle, #F4F7FA); }
#pc-root .pc-swa { border: 1px solid var(--afims-border, #E4ECF2); border-radius: 8px; padding: 10px 12px; margin-bottom: 12px; }
#pc-root .pc-swa-hd { display: flex; justify-content: space-between; gap: 10px; flex-wrap: wrap; margin-bottom: 8px; font-size: 12.5px; }
#pc-root .pc-empty-tab { padding: 18px; text-align: center; color: var(--afims-text-muted, #62657E); font-size: 13px; }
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
        <div class="nha-sc nha-sc-navy"><div class="nha-sc-top"><div>
            <div class="nha-sc-label">Approved Budget</div><div class="nha-sc-val" id="pc-k-budget">—</div>
        </div></div><p class="nha-kpi-sub" id="pc-k-budget-sub">Approved budget requests (revised amount)</p></div>
        <div class="nha-sc nha-sc-teal"><div class="nha-sc-top"><div>
            <div class="nha-sc-label">RFA / LAA</div><div class="nha-sc-val" id="pc-k-rfa">—</div>
        </div></div><p class="nha-kpi-sub" id="pc-k-rfa-sub">Approved RFAs and LAAs</p></div>
        <div class="nha-sc nha-sc-green"><div class="nha-sc-top"><div>
            <div class="nha-sc-label">Disbursed (Released)</div><div class="nha-sc-val" id="pc-k-rel">—</div>
        </div></div><p class="nha-kpi-sub" id="pc-k-rel-sub">Released DVs</p></div>
        <div class="nha-sc nha-sc-amber"><div class="nha-sc-top"><div>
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
            <div class="nha-filter-group" style="flex:2">
                <label class="nha-filter-label" for="pc-f-q">Search</label>
                <div class="nha-filter-search-wrap">
                    <input id="pc-f-q" type="search" class="nha-filter-input" placeholder="Project code or name…" autocomplete="off">
                </div>
            </div>
            <div class="nha-filter-group" style="flex:0 0 auto; align-self:flex-end">
                <button type="button" id="pc-clear" class="nha-btn nha-btn-outline nha-btn-sm">Clear</button>
            </div>
        </div>
    </div>

    <div class="nha-table-wrap">
        <div class="pc-toolbar">
            <span class="pc-hint" id="pc-hint">Click a project to see its RFA / LAA, DV billings, JEVs and accomplishment.</span>
            <div class="pc-tools">
                <select id="pc-unit" aria-label="Amount unit">
                    <option value="1">Full amount</option>
                    <option value="1000">In thousands</option>
                    <option value="1000000">In millions</option>
                </select>
                <button type="button" class="nha-btn nha-btn-outline nha-btn-sm" id="pc-expand">Expand all</button>
                <button type="button" class="nha-btn nha-btn-outline nha-btn-sm" id="pc-collapse">Collapse all</button>
            </div>
        </div>
        <div class="nha-tbl-scroll">
            <table class="nha-tbl pc-tbl">
                <thead><tr>
                    <th>Code</th>
                    <th>Program / Sub-Program / Region / Project</th>
                    <th class="text-end">Approved Budget</th>
                    <th class="text-end">RFA / LAA</th>
                    <th class="text-end">Disbursed — Released</th>
                    <th class="text-end">Disbursed — In Process</th>
                    <th class="text-end">JEV / GL Cost</th>
                    <th class="text-end">% Accomplishment</th>
                </tr></thead>
                <tbody id="pc-body"><tr><td colspan="8"><div class="nha-loader"><span class="nha-spinner-sm"></span> Loading…</div></td></tr></tbody>
            </table>
        </div>
        <p class="pc-note">
            <b>Disbursed</b>: DVs on the project's approved RFAs / LAAs (Admin Fee DVs excluded); a DV citing several projects is split by each project's share of its RFA amount.
            <b>JEV / GL Cost</b>: posted debit − credit on cost accounts (expenses 5-… and assets other than Cash / Receivables, e.g. Work-in-Process) of the project's DV JEVs and its infrastructure JEVs.
            <b>% Accomplishment</b>: the latest IAR Infrastructure Statement of Work Accomplishment (each billing's statement is cumulative) — blank when none; group rows weigh each project by its RFA / LAA.
        </p>
    </div>

    <!-- project detail -->
    <div class="nha-overlay" id="pc-overlay">
        <div class="nha-modal u-modal-xl u-modal-h-80" role="dialog" aria-modal="true" aria-labelledby="pc-m-title">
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
const pc = { tree: [], totals: null, open: new Set(), allOpen: true, unit: 1, seq: 0, timer: null };

const pc_esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
const pc_money = n => Number(n || 0).toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
function pc_amt(n) {
    const v = Number(n || 0);
    if (!v) return '<span class="pc-dash">—</span>';
    if (pc.unit === 1) return pc_money(v);
    return (v / pc.unit).toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
}
const pc_kpi = n => '₱ ' + pc_money(n);
function pc_pct(p, cls = '') {
    if (p === null || p === undefined) return '<span class="pc-dash">—</span>';
    const v = Number(p), w = Math.max(0, Math.min(100, v));
    return `<div class="pc-pct"><div class="pc-bar ${cls}${v > 100 ? ' over' : ''}"><span style="width:${w}%"></span></div><b>${v.toFixed(2)}%</b></div>`;
}
const pc_date = d => d ? pc_esc(String(d).slice(0, 10)) : '<span class="pc-dash">—</span>';

function pc_toast(msg, type = 'info') {
    if (window.Swal) Swal.mixin({ toast: true, position: 'top-end', showConfirmButton: false, timer: 4000 }).fire({ icon: type, title: msg });
}
async function pc_req(path, params = {}) {
    const qs = new URLSearchParams(Object.entries(params).filter(([, v]) => v !== '' && v !== null && v !== undefined)).toString();
    const headers = { Accept: 'application/json' };
    const t = window.ew && window.ew.API_JWT_TOKEN;
    if (t) headers['X-Authorization'] = 'Bearer ' + t;
    const res = await fetch(PC_API + path + (qs ? '?' + qs : ''), { credentials: 'same-origin', headers });
    const json = await res.json().catch(() => ({}));
    if (!res.ok || json.success === false) throw new Error(json.message || 'HTTP ' + res.status);
    return json;
}
const pc_filters = () => ({ fiscal_year: $pc('pc-f-fy').value, program_code: $pc('pc-f-program').value, region_id: $pc('pc-f-region').value, q: $pc('pc-f-q').value.trim() });

// ── filters ──
async function pc_loadFilters() {
    try {
        const d = (await pc_req('/project-costing/filters')).data;
        $pc('pc-f-fy').insertAdjacentHTML('beforeend', d.fiscal_years.map(y => `<option value="${y}">${y}</option>`).join(''));
        $pc('pc-f-program').insertAdjacentHTML('beforeend', d.programs.map(p => `<option value="${pc_esc(p.code)}">${pc_esc(p.code)} — ${pc_esc(p.name)}</option>`).join(''));
        $pc('pc-f-region').insertAdjacentHTML('beforeend', d.regions.map(r => `<option value="${pc_esc(r.id)}">${pc_esc(r.name)}</option>`).join(''));
    } catch (e) { pc_toast(e.message, 'error'); }
}

// ── summary + tree ──
async function pc_load() {
    const seq = ++pc.seq;
    $pc('pc-body').innerHTML = '<tr><td colspan="8"><div class="nha-loader"><span class="nha-spinner-sm"></span> Loading…</div></td></tr>';
    try {
        const r = await pc_req('/project-costing/summary', pc_filters());
        if (seq !== pc.seq) return;
        pc.tree = r.data || [];
        pc.totals = r.totals;
        pc_kpis(r.totals, r.project_count);
        pc_render();
    } catch (e) {
        if (seq !== pc.seq) return;
        $pc('pc-body').innerHTML = `<tr><td colspan="8"><div class="nha-error">${pc_esc(e.message)}</div></td></tr>`;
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
        $pc('pc-body').innerHTML = '<tr><td colspan="8"><div class="nha-empty">No projects match the filters.</div></td></tr>';
        return;
    }
    if (pc.allOpen) { pc.open = new Set(pc_paths(pc.tree)); pc.allOpen = false; }
    const t = pc.totals, rows = [];
    rows.push(`<tr class="pc-total"><td></td><td>TOTAL</td>${pc_cells(t)}</tr>`);
    const walk = (nodes, d, base) => nodes.forEach(n => {
        const p = `${base}/${n.type}:${n.key}`, kids = n.type !== 'project' && (n.children || []).length, open = pc.open.has(p);
        const caret = kids ? `<svg class="pc-caret${open ? ' open' : ''}" viewBox="0 0 24 24" fill="none" stroke-width="2.5"><path d="M9 6l6 6-6 6"/></svg>` : '';
        const sub = n.type === 'project'
            ? `<span class="pc-sub">${pc_esc(n.office_name || n.region_name || '')} · ${n.alloc_count} RFA/LAA · ${n.dv_count} DV${n.dv_count === 1 ? '' : 's'}</span>`
            : `<span class="pc-sub">${n.project_count} project${n.project_count === 1 ? '' : 's'}</span>`;
        rows.push(`<tr class="pc-row pc-d${d} pc-t-${n.type}${kids ? ' pc-kids' : ''}" data-path="${pc_esc(p)}" data-type="${n.type}" data-code="${pc_esc(n.key)}" tabindex="0">
            <td class="pc-code">${pc_esc(n.code || '')}</td>
            <td class="pc-name" style="--d:${d}">${caret}${pc_esc(n.label)}${sub}</td>${pc_cells(n)}</tr>`);
        if (kids && open) walk(n.children, d + 1, p);
    });
    walk(pc.tree, 0, '');
    $pc('pc-body').innerHTML = rows.join('');
}
const pc_cells = n => `<td class="pc-num">${pc_amt(n.budget)}</td><td class="pc-num">${pc_amt(n.rfa_laa)}</td><td class="pc-num">${pc_amt(n.released)}</td>
    <td class="pc-num">${pc_amt(n.in_process)}</td><td class="pc-num">${pc_amt(n.gl_cost)}</td><td>${pc_pct(n.physical_pct)}</td>`;

// ── project detail ──
async function pc_openProject(code) {
    $pc('pc-m-title').textContent = code;
    $pc('pc-m-body').innerHTML = '<div class="nha-loader"><span class="nha-spinner-sm"></span> Loading…</div>';
    $pc('pc-overlay').classList.add('open');
    try {
        const d = (await pc_req('/project-costing/project/' + encodeURIComponent(code), { fiscal_year: $pc('pc-f-fy').value })).data;
        const p = d.project;
        $pc('pc-m-title').textContent = `${p.code} — ${p.label}`;
        const stat = (l, v) => `<div class="pc-stat"><small>${l}</small><b>${v}</b></div>`;
        const tabs = [['rfa', `RFA / LAA (${d.allocations.length})`], ['dv', `DV Billings (${d.dvs.length})`], ['jev', `JEVs (${d.jevs.length})`], ['swa', `Accomplishment (${d.swas.length})`]];
        $pc('pc-m-body').innerHTML = `
            <div class="pc-meta"><b>${pc_esc(p.program_code)}</b> ${pc_esc(p.program_name)} › <b>${pc_esc(p.sub_program_code)}</b> ${pc_esc(p.sub_program_name)}<br>
                Region: ${pc_esc(p.region_name)}${p.office_name ? ' · Office: ' + pc_esc(p.office_name) : ''}</div>
            <div class="pc-head-grid">
                ${stat('Approved Budget', '₱ ' + pc_money(p.budget))}${stat('RFA / LAA', '₱ ' + pc_money(p.rfa_laa))}
                ${stat('Released', '₱ ' + pc_money(p.released))}${stat('In Process', '₱ ' + pc_money(p.in_process))}
                ${stat('JEV / GL Cost', '₱ ' + pc_money(p.gl_cost))}${stat('Balance (RFA / LAA − DVs)', '₱ ' + pc_money(p.rfa_laa - p.released - p.in_process))}
                <div class="pc-stat"><small>% Accomplishment</small>${pc_pct(p.physical_pct)}</div>
            </div>
            <div class="nha-tabs pc-tabs">${tabs.map(([k, l], i) => `<button type="button" class="nha-tab${i ? '' : ' active'}" data-tab="${k}">${l}</button>`).join('')}</div>
            <div class="pc-tabpane active" data-pane="rfa">${pc_tabRfa(d.allocations)}</div>
            <div class="pc-tabpane" data-pane="dv">${pc_tabDv(d.dvs)}</div>
            <div class="pc-tabpane" data-pane="jev">${pc_tabJev(d.jevs)}</div>
            <div class="pc-tabpane" data-pane="swa">${pc_tabSwa(d.swas)}</div>`;
    } catch (e) {
        $pc('pc-m-body').innerHTML = `<div class="nha-error">${pc_esc(e.message)}</div>`;
    }
}
const pc_table = (head, rows, empty) => rows.length
    ? `<div class="nha-table-wrap"><div class="nha-tbl-scroll"><table class="nha-tbl pc-mtbl"><thead><tr>${head}</tr></thead><tbody>${rows.join('')}</tbody></table></div></div>`
    : `<div class="pc-empty-tab">${empty}</div>`;
const pc_badge = s => `<span class="nha-bdg nha-bdg-gray nha-bdg-xs">${pc_esc(String(s || '').replace(/_/g, ' '))}</span>`;
function pc_tabRfa(list) {
    return pc_table('<th>No.</th><th>Type</th><th>FY</th><th>Date</th><th>Office</th><th class="text-end">Amount</th><th class="text-end">Used (DVs)</th><th class="text-end">Released</th><th class="text-end">Balance</th>',
        list.map(a => `<tr><td>${pc_esc(a.allocation_number || '—')}</td><td>${pc_badge(a.alloc_type)}</td><td>${pc_esc(a.fiscal_year)}</td><td>${pc_date(a.allocation_date)}</td>
            <td>${pc_esc(a.office)}</td><td class="pc-num">${pc_money(a.amount)}</td><td class="pc-num">${pc_money(a.used)}</td><td class="pc-num">${pc_money(a.released)}</td>
            <td class="pc-num">${pc_money(a.balance)}</td></tr>`), 'No approved RFA / LAA for this project.');
}
function pc_tabDv(list) {
    return pc_table('<th>DV No.</th><th>Date</th><th>Status</th><th>Payee</th><th>Particulars</th><th>RFA</th><th class="text-end">Gross</th><th class="text-end">Project Share</th><th class="text-end">Net</th><th>Released</th>',
        list.map(v => `<tr><td><a href="Voucher?dv=${encodeURIComponent(v.dv_id)}" target="_blank" rel="noopener">${pc_esc(v.dv_no || '#' + v.dv_id)}</a></td><td>${pc_date(v.dv_date)}</td>
            <td>${pc_badge(v.status)}${v.status === 'DRAFT' ? '<div class="pc-sub">not counted</div>' : ''}</td><td>${pc_esc(v.payee)}</td>
            <td>${v.is_billing ? '<span class="nha-bdg nha-bdg-xs">Billing</span> ' : ''}${pc_esc(v.particulars)}</td><td>${pc_esc(v.rfa_numbers || '')}</td>
            <td class="pc-num">${pc_money(v.gross_amount)}</td><td class="pc-num">${pc_money(v.project_share)}</td><td class="pc-num">${pc_money(v.net_amount)}</td><td>${pc_date(v.released_at)}</td></tr>`),
        'No DV on this project\'s RFAs / LAAs yet.');
}
function pc_tabJev(list) {
    const rows = [];
    list.forEach(j => {
        rows.push(`<tr class="pc-jev" data-jev="${j.jev_id}" style="cursor:pointer" title="Show the lines"><td>${pc_esc(j.jev_no || '#' + j.jev_id)}</td><td>${pc_badge(j.jev_type || 'STANDALONE')}</td>
            <td>${pc_date(j.jev_date)}</td><td>${pc_badge(j.status)}</td><td>${pc_esc(j.book)}</td><td>${pc_esc(j.dv_no || '—')}</td>
            <td class="pc-num">${pc_money(j.total_debit)}</td><td class="pc-num">${pc_money(j.total_credit)}</td></tr>`);
        rows.push(`<tr class="pc-jev-lines" data-lines="${j.jev_id}"><td colspan="8"><table class="nha-tbl pc-mtbl"><thead><tr><th>Account</th><th>Description</th><th class="text-end">Debit</th><th class="text-end">Credit</th></tr></thead><tbody>
            ${(j.lines || []).map(l => `<tr><td><b>${pc_esc(l.account_code)}</b> ${pc_esc(l.account_title)}</td><td>${pc_esc(l.description)}</td>
                <td class="pc-num">${Number(l.debit) ? pc_money(l.debit) : ''}</td><td class="pc-num">${Number(l.credit) ? pc_money(l.credit) : ''}</td></tr>`).join('')}
            </tbody></table></td></tr>`);
    });
    return pc_table('<th>JEV No.</th><th>Type</th><th>Date</th><th>Status</th><th>Book</th><th>DV No.</th><th class="text-end">Debit</th><th class="text-end">Credit</th>', rows,
        'No JEV for this project yet.');
}
function pc_tabSwa(list) {
    if (!list.length) return '<div class="pc-empty-tab">No Statement of Work Accomplishment (IAR Infrastructure) for this project\'s RFAs.</div>';
    return list.map(s => `<div class="pc-swa">
        <div class="pc-swa-hd"><div><b>${pc_esc(s.swa_number || 'SWA #' + s.swa_id)}</b> · RFA ${pc_esc(s.allocation_number || '—')}${s.contract ? ' · ' + pc_esc(s.contract) : ''}
            <div class="pc-sub">Started ${pc_date(s.date_started)} · Completion ${pc_date(s.completion_date_revised)}</div></div>
            <div style="min-width:180px">${pc_pct(s.pct)}</div></div>
        ${pc_table('<th>Work item</th><th class="text-end">Cost</th><th class="text-end">Accomplishment</th>',
            (s.items || []).map(i => `<tr><td>${pc_esc(i.description || '')}</td><td class="pc-num">${pc_money(i.cost)}</td><td>${pc_pct(i.accomplishment_pct)}</td></tr>`), 'No work items.')}
    </div>`).join('');
}
function pc_close() { $pc('pc-overlay').classList.remove('open'); }

// ── events ──
document.addEventListener('DOMContentLoaded', () => {
    try { pc.unit = Number(localStorage.getItem('pc_unit')) || 1; } catch (e) {}
    $pc('pc-unit').value = String(pc.unit);
    pc_loadFilters();
    pc_load();
    ['pc-f-fy', 'pc-f-program', 'pc-f-region'].forEach(id => $pc(id).addEventListener('change', () => { pc.allOpen = true; pc_load(); }));
    $pc('pc-f-q').addEventListener('input', () => { clearTimeout(pc.timer); pc.timer = setTimeout(() => { pc.allOpen = true; pc_load(); }, 350); });
    $pc('pc-clear').addEventListener('click', () => { ['pc-f-fy', 'pc-f-program', 'pc-f-region', 'pc-f-q'].forEach(id => { $pc(id).value = ''; }); pc.allOpen = true; pc_load(); });
    $pc('pc-refresh').addEventListener('click', pc_load);
    $pc('pc-unit').addEventListener('change', e => { pc.unit = Number(e.target.value) || 1; try { localStorage.setItem('pc_unit', pc.unit); } catch (err) {} pc_render(); });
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
    $pc('pc-body').addEventListener('click', e => onRow(e.target.closest('tr.pc-row')));
    $pc('pc-body').addEventListener('keydown', e => { if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); onRow(e.target.closest('tr.pc-row')); } });
    $pc('pc-m-body').addEventListener('click', e => {
        const tab = e.target.closest('.nha-tab');
        if (tab) {
            $pc('pc-m-body').querySelectorAll('.nha-tab').forEach(b => b.classList.toggle('active', b === tab));
            $pc('pc-m-body').querySelectorAll('.pc-tabpane').forEach(p => p.classList.toggle('active', p.dataset.pane === tab.dataset.tab));
            return;
        }
        const jev = e.target.closest('tr.pc-jev');
        if (jev) $pc('pc-m-body').querySelector(`tr[data-lines="${jev.dataset.jev}"]`)?.classList.toggle('open');
    });
    $pc('pc-m-close').addEventListener('click', pc_close);
    $pc('pc-m-close2').addEventListener('click', pc_close);
    $pc('pc-overlay').addEventListener('click', e => { if (e.target === $pc('pc-overlay')) pc_close(); });
    document.addEventListener('keydown', e => { if (e.key === 'Escape' && $pc('pc-overlay').classList.contains('open')) pc_close(); });
});
</script>
