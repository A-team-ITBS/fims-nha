<?php

namespace PHPMaker2024\FIMS;

@session_start();
$_cobr_api = Config('API.FIMS_URL');
?>

<?php /* The shared theme, linked the way every other custom page links it (GetUrl adds the app's base path; the version comes from the file
          next to this page, so a changed stylesheet is never served stale). */ ?>
<link rel="stylesheet" href="<?php echo GetUrl('_shared/css/nha-fims.css'); ?>?v=<?php echo @filemtime(dirname(__DIR__, 2).'/_shared/css/nha-fims.css'); ?>" />
<style>
#cobr-root .nha-summary { grid-template-columns: repeat(4, 1fr); }
@media (max-width: 900px) { #cobr-root .nha-summary { grid-template-columns: repeat(2, 1fr); } }

/* the form sits in one card: the filters, the four reports, the buttons */
#cobr-root .cobr-card { padding: 18px 20px 20px; }
#cobr-root .cobr-card .nha-filters { margin: 0 0 18px; padding: 0; background: transparent; border: 0; box-shadow: none; }
#cobr-root .cobr-card .nha-filter-row + .nha-filter-row { margin-top: 14px; }
#cobr-root .cobr-sec { display: flex; align-items: center; gap: 10px; margin: 0 0 10px; font-size: 10.5px; font-weight: 700; letter-spacing: .05em; text-transform: uppercase; color: var(--afims-text-muted, #62657E); }
#cobr-root .cobr-sec::after { content: ''; flex: 1; height: 1px; background: var(--afims-border, #E4ECF2); }
#cobr-root .cobr-fy { display: inline-flex; align-items: center; gap: 6px; margin: 0 0 12px; padding: 4px 12px; border-radius: 999px; font-size: 12px; font-weight: 600; background: var(--afims-primary-soft, #E6EBF6); color: var(--afims-primary-text, #0035A9); }
#cobr-root .cobr-fy svg { width: 13px; height: 13px; stroke: currentColor; fill: none; }
#cobr-root .cobr-hint { min-height: 16px; margin: -10px 0 18px; font-size: 11.5px; color: var(--afims-text-muted, #62657E); }
/* Detail lists levels as long as "Uses by Component, Sub-Component, Program, Sub-Program and Project": it takes the room that is left and cuts the text, never the row */
#cobr-root .cobr-depth-group { flex: 1 1 300px; min-width: 0; }
#cobr-root #cobr-f-depth { width: 100%; max-width: 100%; text-overflow: ellipsis; }

/* the reports, one to pick */
#cobr-root .cobr-comps { display: grid; grid-template-columns: repeat(auto-fit, minmax(320px, 1fr)); gap: 8px; margin: 0 0 18px; }
#cobr-root .cobr-comp { display: flex; align-items: flex-start; gap: 10px; padding: 10px 12px; border: 1px solid var(--afims-border, #E4ECF2); border-radius: 9px; cursor: pointer; }
#cobr-root .cobr-comp:hover { background: var(--afims-surface-subtle, #F4F7FA); }
#cobr-root .cobr-comp.on { border-color: var(--afims-heading-fill, #000E3E); background: var(--afims-surface-subtle, #F4F7FA); box-shadow: 0 0 0 1px var(--afims-heading-fill, #000E3E) inset; }
#cobr-root .cobr-comp input { margin-top: 3px; accent-color: var(--afims-heading-fill, #000E3E); }
#cobr-root .cobr-comp strong { display: block; font-size: 13px; color: var(--afims-heading, #000E3E); }
#cobr-root .cobr-comp small { display: block; margin-top: 2px; font-size: 11.5px; line-height: 1.45; color: var(--afims-text-muted, #62657E); }
#cobr-root .cobr-actions { display: flex; justify-content: flex-end; gap: 10px; }
</style>

<div id="cobr-root" class="nha-root">

    <!-- ── HEADER ─────────────────────────────────────────── -->
    <!-- same banner as the other pages (app-page-header in _shared/css/nha-fims.css) -->
    <div class="app-page-header no-print">
        <div class="app-page-header-icon">
            <svg width="22" height="22" fill="none" viewBox="0 0 24 24" stroke="#fff" stroke-width="1.8">
                <path stroke-linecap="round" stroke-linejoin="round" d="M9 17v-2m3 2v-4m3 4v-6m2 10H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/>
            </svg>
        </div>
        <div>
            <h1 class="app-page-title">Corporate Operating Budget (COB) Report</h1>
            <p class="app-page-subtitle">Generate the Corporate Operating Budget reports from the approved COB — preview, then export to PDF or Excel</p>
        </div>
        <div class="app-page-header-actions">
            <button id="cobr-refresh" type="button" class="nha-btn-hdr" title="Refresh">
                <svg width="13" height="13" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/></svg>
                Refresh
            </button>
        </div>
    </div>

    <!-- ── KPI CARDS (what the filters chosen below cover) ──── -->
    <div class="nha-summary">
        <div class="nha-sc nha-sc-navy">
            <div class="nha-sc-top"><div>
                <div class="nha-sc-label">Approved Requests</div>
                <div class="nha-sc-val" id="cobr-kpi-requests">—</div>
            </div></div>
            <p class="nha-kpi-sub" id="cobr-kpi-requests-sub">Matches the chosen filters</p>
        </div>
        <div class="nha-sc nha-sc-teal">
            <div class="nha-sc-top"><div>
                <div class="nha-sc-label">Revised Amount</div>
                <div class="nha-sc-val" id="cobr-kpi-revised">—</div>
            </div></div>
            <p class="nha-kpi-sub">Approved Amount net of Amendment / Realignment</p>
        </div>
        <div class="nha-sc nha-sc-green">
            <div class="nha-sc-top"><div>
                <div class="nha-sc-label">Available for Earmarking</div>
                <div class="nha-sc-val" id="cobr-kpi-available">—</div>
            </div></div>
            <p class="nha-kpi-sub">Revised Amount less Outstanding CBA, RFA Approved and LAA Issued</p>
        </div>
        <div class="nha-sc nha-sc-amber">
            <div class="nha-sc-top"><div>
                <div class="nha-sc-label">Remaining Balance</div>
                <div class="nha-sc-val" id="cobr-kpi-remaining">—</div>
            </div></div>
            <p class="nha-kpi-sub">Revised Amount less Outstanding CBA, RFA Approved and LAA Issued</p>
        </div>
    </div>

    <!-- ── REPORT CONFIGURATION ───────────────────────────── -->
    <div class="nha-table-wrap cobr-card no-print">
        <div class="cobr-fy"><svg viewBox="0 0 24 24" stroke-width="2"><rect x="3" y="4" width="18" height="18" rx="2"/><path d="M16 2v4M8 2v4M3 10h18"/></svg><span id="cobr-fy-label">Fiscal year</span></div>

        <p class="cobr-sec">Report Configuration</p>
        <div class="nha-filters">
            <div class="nha-filter-row">
                <div class="nha-filter-group">
                    <label class="nha-filter-label" for="cobr-f-fy">Fiscal Year</label>
                    <select id="cobr-f-fy" class="nha-filter-select"><option value="">All Years</option></select>
                </div>
                <div class="nha-filter-group">
                    <label class="nha-filter-label" for="cobr-f-fund">Type of Fund</label>
                    <select id="cobr-f-fund" class="nha-filter-select"><option value="">All Types of Fund</option></select>
                </div>
                <div class="nha-filter-group">
                    <label class="nha-filter-label" for="cobr-f-component">Component</label>
                    <select id="cobr-f-component" class="nha-filter-select"><option value="">All Components</option></select>
                </div>
                <div class="nha-filter-group">
                    <label class="nha-filter-label" for="cobr-f-region">Region</label>
                    <select id="cobr-f-region" class="nha-filter-select"><option value="">All Regions</option></select>
                </div>
                <div class="nha-filter-group">
                    <label class="nha-filter-label" for="cobr-f-program">Program</label>
                    <select id="cobr-f-program" class="nha-filter-select"><option value="">All Programs</option></select>
                </div>
            </div>
            <div class="nha-filter-row">
                <div class="nha-filter-group nha-filter-group-search">
                    <label class="nha-filter-label" for="cobr-f-search">Search</label>
                    <div class="nha-filter-search-wrap">
                        <svg class="nha-filter-search-icon" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/>
                        </svg>
                        <input type="text" id="cobr-f-search" class="nha-filter-input" placeholder="Search request ref, program, project, account, office…" autocomplete="off">
                        <button class="nha-filter-clear-btn" id="cobr-f-search-clear" hidden type="button" aria-label="Clear search">×</button>
                    </div>
                </div>
                <div class="nha-filter-group">
                    <label class="nha-filter-label" for="cobr-f-unit">Number Format</label>
                    <select id="cobr-f-unit" class="nha-filter-select">
                        <option value="full">Full Amount</option>
                        <option value="thousand">Thousands (K)</option>
                        <option value="million">Millions (M)</option>
                        <option value="billion">Billions (B)</option>
                    </select>
                </div>
                <div class="nha-filter-group cobr-depth-group">
                    <label class="nha-filter-label" for="cobr-f-depth" id="cobr-f-depth-lbl">Detail</label>
                    <select id="cobr-f-depth" class="nha-filter-select"></select>
                </div>
            </div>
        </div>
        <p class="cobr-hint" id="cobr-detail-hint"></p>

        <p class="cobr-sec">Report</p>
        <div class="cobr-comps" id="cobr-comps" role="radiogroup" aria-label="Report"></div>

        <div class="cobr-actions">
            <button type="button" id="cobr-reset" class="nha-btn nha-btn-outline">Reset</button>
            <button type="button" id="cobr-preview" class="nha-btn nha-btn-primary" disabled>Preview Report</button>
        </div>
    </div>

<?php
// "Preview Report": the report on screen — the PDF look or the Excel look — with Export to PDF and Export to Excel.
// window.cobReportPreview.open(params) — GET /cob/report (CobReportService).
include __DIR__.'/readone/cob-report-preview-readone.php';
?>

</div><!-- /#cobr-root -->

<script>
/* ══════════════════════════════════════════════════════════════
   CORPORATE OPERATING BUDGET (COB) REPORT   prefix: cobr_   (read-only, nothing is saved)
   The page that generates the COB reports — the COB page (cob-page.php) only monitors. Backed by CobService / CobReportService → app/routes/cob.php:
     GET /cob/filters   the options of the filter drop-downs
     GET /cob/summary   the KPI cards, for the filters chosen here
   and, for Preview Report, GET /cob/report (readone/cob-report-preview-readone.php → window.cobReportPreview): the report as JSON (both previews: the PDF look and
   the Excel look), and as a PDF or an Excel file. A report is built from the Approved budget requests, with the same filters and the same Number Format the page has chosen
   at the moment Preview Report is pressed; there is no history.

   The reports (key = the server's layout_by): Sources and Uses of Funds, Uses of Funds Per Component, Uses of Funds Per Region — and the DBM Submission, which is commented out of
   COBR_REPORTS for now. Detail says how deep a report goes; for the DBM Submission it names the sheet (COB per Component / per Region / per Program) — the server's `extra`.
   The server decides what each user may see (their RC and the RCs below it; FMD and administrators see all) — nothing here can widen it.
═══════════════════════════════════════════════════════════════ */

const COBR_API = '<?php echo $_cobr_api; ?>' + '/cob';
const COBR_UNIT_STORE = 'cobr.amountUnit';        // this page's own Number Format
const COBR_PAGE_UNIT_STORE = 'cob.amountUnit';    // the COB page's — only read, so a first visit starts at the unit the user already works in
const COBR_UNITS = ['full', 'thousand', 'million', 'billion'];
// the id of each filter control -> the query-string key the API reads (the COB page's own filters)
const COBR_FILTER_IDS = { 'cobr-f-fy': 'fiscal_yr', 'cobr-f-fund': 'type_of_fund_id', 'cobr-f-component': 'component_id', 'cobr-f-region': 'region_id', 'cobr-f-program': 'program_code' };

/* The reports, in the order shown (the first is the one the page opens on). `options` is what the Detail list offers: [value, label, hint], shallowest first — a level means "down to it", so a
   program with no Sub-Program simply has no Sub-Program row. `def` = the option it opens on. A `sheet` report (the DBM Submission) has no depth: its option IS the sheet (`extra`). The server's
   CobReportService::LAYOUTS / EXTRAS say the same, longhand. */
const COBR_REPORTS = [
    { id: 'fund_source', name: 'Sources and Uses of Funds', pickLabel: 'Detail', def: 1,
      desc: 'The board presentation’s summary — Sources by fund source, Uses by Component and Sub-Component',
      options: [
        ['0', 'Uses by Component', 'Fund sources, then Capital Outlay (Project Related, Other Capital Outlay) and COE'],
        ['1', 'Uses by Component and Sub-Component', 'As in the board presentation — down to Project Development, Housing Support … MOOE'],
        ['2', 'Uses by Component, Sub-Component, Program and Sub-Program', 'Also the programs and sub-programs under each Capital Outlay sub-component (COE has none)'],
        ['3', 'Uses by Component, Sub-Component, Program, Sub-Program and Project', 'Also the projects under them'],
      ] },
    { id: 'component', name: 'Uses of Funds Per Component', pickLabel: 'Detail', def: 1,
      desc: 'The Uses of Funds table on its own — TOTAL, Capital Outlay (Project Related, Other Capital Outlay) and COE',
      options: [
        ['0', 'Component', 'TOTAL, then Capital Outlay (Project Related, Other Capital Outlay) and COE'],
        ['1', 'Component and Sub-Component', 'Down to Project Development, Housing Support … Personnel Services, MOOE'],
        ['2', 'Component, Sub-Component, Program and Sub-Program', 'Also the programs and sub-programs under each Capital Outlay sub-component (COE has none)'],
        ['3', 'Component, Sub-Component, Program, Sub-Program and Project', 'Also the projects under them'],
      ] },
    { id: 'region', name: 'Uses of Funds Per Region', pickLabel: 'Detail', def: 0,
      desc: 'The Regional Offices under a TOTAL row, optionally down to the program, sub-program and project',
      options: [
        ['0', 'Regional Office', 'TOTAL, then one row per regional office'],
        ['1', 'Regional Office + Program', 'Offices split by program'],
        ['2', 'Regional Office + Program + Sub-Program', 'Programs split by sub-program'],
        ['3', 'Regional Office + Program + Sub-Program + Projects', 'Down to the projects'],
      ] },
    // DBM Submission is switched off for now — take the comment markers off to bring it back (the server, GET /cob/report?layout_by=dbm&extra=…, still serves it, and the page's
    // `sheet` handling below is ready for it).
    /*
    { id: 'dbm', name: 'DBM Submission', pickLabel: 'Sheet', sheet: true, def: 0,
      desc: 'The COB as sent to the DBM — Proposed Budget, Beginning Balance, New Funds and Accounts Payable',
      options: [
        ['dbm_component', 'COB per Component', 'Capital Outlay (Project Related, Other Capital Outlay) and COE by Sub-Component — Project Development as New Works and Carry-over Works'],
        ['dbm_region', 'COB per Region', 'The same, with Project Development split by regional office'],
        ['dbm_program', 'COB per Program', 'The same, with Project Development, Housing Support and Land Acquisition/Assembly split by program and sub-program'],
      ] },
    */
];

const cobr_state = {
    reportId: COBR_REPORTS[0].id,
    unit: 'full',
    picks: {},              // report id -> the Detail / Sheet chosen on it (kept while the page is open)
    filters: { fiscal_yr: '', type_of_fund_id: '', component_id: '', region_id: '', program_code: '', search: '' },
    defaultFiscalYr: '',
    searchTimer: null,      // the typing pause before the Search box reloads the cards
    seq: 0,                 // the newest summary request number; an older answer is dropped
    busy: 0,
};

const $cobr = id => document.getElementById(id);
const cobr_esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
const cobr_report = () => COBR_REPORTS.find(r => r.id === cobr_state.reportId) || COBR_REPORTS[0];

/* ── Amounts: the KPI cards show full pesos, whatever the Number Format of the report ── */
const cobr_peso = v => '₱ ' + Number(v || 0).toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 });

/* ── Toast / busy / request ────────────────────────────────── */
function cobr_toast(msg, type = 'info') {
    if (!window.Swal) return;
    const icon = ['success', 'error', 'warning', 'info', 'question'].includes(type) ? type : 'info';
    Swal.mixin({ toast: true, position: 'top-end', showConfirmButton: false, timer: 4000, timerProgressBar: true }).fire({ icon, title: msg });
}
function cobr_busy(on) {
    cobr_state.busy = Math.max(0, cobr_state.busy + (on ? 1 : -1));
    if (on && cobr_state.busy === 1) window.PagePreloader?.show();
    if (!on && cobr_state.busy === 0) window.PagePreloader?.hide();
}
// `path` is given WITHOUT a leading slash ('filters', 'summary') and joined with '/' here — a standalone '/filters' string would be rewritten by
// _shared/subfolder-prefix.php on a sub-folder deployment (see cob-page.php). A '/' after a '+' is left alone.
async function cobr_request(path, params) {
    const qs = params ? '?' + new URLSearchParams(params) : '';
    const res = await fetch(COBR_API + '/' + path + qs, { credentials: 'same-origin', headers: { Accept: 'application/json' } });
    let json = null;
    try { json = await res.json(); } catch (e) { /* not JSON */ }
    if (!res.ok || !json || json.success === false) throw new Error((json && json.message) || ('HTTP ' + res.status));
    return json;
}
// The filters that are set, plus central=1: the server honours it only for the central review RC (FMD), so it widens nothing for anyone else.
function cobr_filterParams() {
    const p = { central: '1' };
    for (const [k, v] of Object.entries(cobr_state.filters)) if (v !== '' && v != null) p[k] = v;
    return p;
}

/* ── Boot ──────────────────────────────────────────────────── */
async function cobr_boot() {
    try {
        const u = localStorage.getItem(COBR_UNIT_STORE) || localStorage.getItem(COBR_PAGE_UNIT_STORE);
        if (u && COBR_UNITS.includes(u)) cobr_state.unit = u;
    } catch (e) { /* storage may be blocked */ }
    $cobr('cobr-f-unit').value = cobr_state.unit;
    cobr_bindEvents();
    cobr_renderReports();
    cobr_renderDetail();
    await cobr_loadOptions(true);
}
if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', cobr_boot); else cobr_boot();

function cobr_bindEvents() {
    $cobr('cobr-refresh').addEventListener('click', cobr_refresh);
    $cobr('cobr-reset').addEventListener('click', cobr_reset);
    $cobr('cobr-preview').addEventListener('click', cobr_preview);
    for (const id of Object.keys(COBR_FILTER_IDS)) $cobr(id).addEventListener('change', cobr_onFilterChange);
    $cobr('cobr-f-search').addEventListener('input', e => {
        $cobr('cobr-f-search-clear').hidden = !e.target.value;
        clearTimeout(cobr_state.searchTimer);
        cobr_state.searchTimer = setTimeout(cobr_onFilterChange, 350);
    });
    $cobr('cobr-f-search-clear').addEventListener('click', () => { $cobr('cobr-f-search').value = ''; $cobr('cobr-f-search-clear').hidden = true; cobr_onFilterChange(); });
    $cobr('cobr-f-unit').addEventListener('change', e => {
        cobr_state.unit = COBR_UNITS.includes(e.target.value) ? e.target.value : 'full';
        try { localStorage.setItem(COBR_UNIT_STORE, cobr_state.unit); } catch (err) { /* convenience only */ }
    });
    $cobr('cobr-f-depth').addEventListener('change', e => { cobr_state.picks[cobr_state.reportId] = e.target.value; cobr_showHint(); });
    $cobr('cobr-comps').addEventListener('change', e => { if (e.target.name === 'cobr-report') cobr_selectReport(e.target.value); });
}

/* ── Filters ───────────────────────────────────────────────── */
function cobr_fillSelect(id, allLabel, items, valueOf, labelOf) {
    const sel = $cobr(id), keep = sel.value;
    sel.innerHTML = `<option value="">${cobr_esc(allLabel)}</option>` + items.map(i => `<option value="${cobr_esc(valueOf(i))}">${cobr_esc(labelOf(i))}</option>`).join('');
    sel.value = [...sel.options].some(o => o.value === keep) ? keep : '';     // a choice that no longer exists falls back to "all"
}
async function cobr_loadOptions(first) {
    cobr_busy(true);
    try {
        const { data } = await cobr_request('filters', { central: '1' });
        const years = data.fiscal_years || [];
        cobr_fillSelect('cobr-f-fy', 'All Years', years, y => y, y => 'FY ' + y);
        cobr_fillSelect('cobr-f-fund', 'All Types of Fund', data.types_of_fund || [], f => f.type_of_fund_id, f => f.name);
        cobr_fillSelect('cobr-f-component', 'All Components', data.components || [], c => c.component_id, c => c.name);
        cobr_fillSelect('cobr-f-region', 'All Regions', data.regions || [], r => r.region_id, r => r.rc_name || r.region_id);
        cobr_fillSelect('cobr-f-program', 'All Programs', data.programs || [], p => p.program_code, p => p.program_name ? `${p.program_name} (${p.program_code})` : p.program_code);
        // the first load opens on the newest fiscal year that has approved data (the server lists it first), not on every year at once
        cobr_state.defaultFiscalYr = years[0] != null ? String(years[0]) : '';
        if (first) $cobr('cobr-f-fy').value = cobr_state.defaultFiscalYr;
        $cobr('cobr-preview').disabled = !years.length;       // nothing approved yet, nothing to report
        cobr_onFilterChange();
    } catch (e) {
        cobr_toast(e.message, 'error');
    } finally {
        cobr_busy(false);
    }
}
function cobr_readFilters() {
    for (const [id, key] of Object.entries(COBR_FILTER_IDS)) cobr_state.filters[key] = $cobr(id).value;
    cobr_state.filters.search = $cobr('cobr-f-search').value.trim();
}
function cobr_fyLabel() { return cobr_state.filters.fiscal_yr ? `FY ${cobr_state.filters.fiscal_yr}` : 'All fiscal years'; }
function cobr_onFilterChange() {
    clearTimeout(cobr_state.searchTimer);          // every filter change reads the search box too — a typing pause still waiting would only reload twice
    cobr_readFilters();
    $cobr('cobr-fy-label').textContent = cobr_fyLabel();
    cobr_loadSummary();
}
function cobr_refresh() { return cobr_loadOptions(false); }
function cobr_reset() {
    for (const id of Object.keys(COBR_FILTER_IDS)) $cobr(id).value = '';
    $cobr('cobr-f-fy').value = cobr_state.defaultFiscalYr;
    $cobr('cobr-f-search').value = ''; $cobr('cobr-f-search-clear').hidden = true;
    cobr_state.picks = {};
    cobr_state.reportId = COBR_REPORTS[0].id;
    cobr_renderReports();
    cobr_renderDetail();
    cobr_onFilterChange();
}

/* ── The reports ───────────────────────────────────────────── */
function cobr_renderReports() {
    $cobr('cobr-comps').innerHTML = COBR_REPORTS.map(r => `<label class="cobr-comp${r.id === cobr_state.reportId ? ' on' : ''}">
        <input type="radio" name="cobr-report" value="${cobr_esc(r.id)}"${r.id === cobr_state.reportId ? ' checked' : ''}>
        <span><strong>${cobr_esc(r.name)}</strong><small>${cobr_esc(r.desc)}</small></span></label>`).join('');
}
function cobr_selectReport(id) {
    cobr_state.reportId = id;
    $cobr('cobr-comps').querySelectorAll('.cobr-comp').forEach(l => l.classList.toggle('on', l.querySelector('input').value === id));
    cobr_renderDetail();
}
// Detail (or Sheet, for the DBM Submission): how far down the report goes. Each report has its own list, so it follows the report chosen, and a choice is remembered per report.
function cobr_renderDetail() {
    const rep = cobr_report(), sel = $cobr('cobr-f-depth');
    $cobr('cobr-f-depth-lbl').textContent = rep.pickLabel;
    sel.innerHTML = rep.options.map(([v, label]) => `<option value="${cobr_esc(v)}">${cobr_esc(label)}</option>`).join('');
    const keep = cobr_state.picks[rep.id];
    sel.value = rep.options.some(o => o[0] === keep) ? keep : rep.options[rep.def][0];
    cobr_state.picks[rep.id] = sel.value;
    cobr_showHint();
}
// what the chosen Detail / Sheet includes — the same sentence the old dialog showed under each choice
function cobr_showHint() {
    const o = cobr_report().options.find(x => x[0] === cobr_state.picks[cobr_state.reportId]);
    $cobr('cobr-detail-hint').textContent = o ? o[2] : '';
}

/* ── KPI cards ─────────────────────────────────────────────── */
async function cobr_loadSummary() {
    const my = ++cobr_state.seq;
    cobr_busy(true);                                  // the preloader covers the KPI cards too
    try {
        const json = await cobr_request('summary', cobr_filterParams());
        if (my !== cobr_state.seq) return;
        cobr_renderSummary(json.data);
    } catch (e) {
        if (my !== cobr_state.seq) return;
        cobr_renderSummary(null);
        cobr_toast(e.message, 'error');
    } finally {
        cobr_busy(false);
    }
}
function cobr_renderSummary(s) {
    const set = (id, v) => { $cobr(id).textContent = v; };
    set('cobr-kpi-requests', s ? s.requests : '—');
    set('cobr-kpi-requests-sub', s ? `${s.programs} program${s.programs === 1 ? '' : 's'} · ${s.projects} project${s.projects === 1 ? '' : 's'}` : 'Matches the chosen filters');
    set('cobr-kpi-revised', s ? cobr_peso(s.revised_amount) : '—');
    set('cobr-kpi-available', s ? cobr_peso(s.available_amount) : '—');
    set('cobr-kpi-remaining', s ? cobr_peso(s.remaining_balance) : '—');
}

/* ── Preview ───────────────────────────────────────────────── */
// exactly what GET /cob/report takes (format is added by the dialog): the filters, the report, how deep it goes (or which DBM sheet) and the Number Format
function cobr_params() {
    const rep = cobr_report(), pick = cobr_state.picks[rep.id];
    const p = Object.assign(cobr_filterParams(), { layout_by: rep.id, depth: rep.sheet ? 0 : (parseInt(pick, 10) || 0), unit: $cobr('cobr-f-unit').value });
    if (rep.sheet) p.extra = pick;
    return p;
}
function cobr_preview() {
    if (!window.cobReportPreview) { cobr_toast('The report preview is not available.', 'error'); return; }
    cobr_readFilters();         // the search box may be inside its typing pause: the report must use what is on screen
    window.cobReportPreview.open(cobr_params());
}
</script>
