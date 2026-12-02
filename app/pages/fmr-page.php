<?php

namespace PHPMaker2024\FIMS;

@session_start();
$_fmr_api = Config('API.FIMS_URL');
?>

<?php /* The shared theme, linked the way every other custom page links it (GetUrl adds the app's base path; the version comes from the file
          next to this page, so a changed stylesheet is never served stale). */ ?>
<link rel="stylesheet" href="<?php echo GetUrl('_shared/css/nha-fims.css'); ?>?v=<?php echo @filemtime(dirname(__DIR__, 2).'/_shared/css/nha-fims.css'); ?>" />
<style>
#fmr-root .nha-summary { grid-template-columns: repeat(4, 1fr); }
@media (max-width: 900px) { #fmr-root .nha-summary { grid-template-columns: repeat(2, 1fr); } }

/* the form sits in one card: configuration, the seven reports, the buttons */
#fmr-root .fmr-card { padding: 18px 20px 20px; }
#fmr-root .fmr-card .nha-filters { margin: 0 0 18px; padding: 0; background: transparent; border: 0; box-shadow: none; }
#fmr-root .fmr-sec { display: flex; align-items: center; gap: 10px; margin: 0 0 10px; font-size: 10.5px; font-weight: 700; letter-spacing: .05em; text-transform: uppercase; color: var(--afims-text-muted, #62657E); }
#fmr-root .fmr-sec::after { content: ''; flex: 1; height: 1px; background: var(--afims-border, #E4ECF2); }
#fmr-root .fmr-fy { display: inline-flex; align-items: center; gap: 6px; margin: 0 0 12px; padding: 4px 12px; border-radius: 999px; font-size: 12px; font-weight: 600; background: var(--afims-primary-soft, #E6EBF6); color: var(--afims-primary-text, #0035A9); }
#fmr-root .fmr-fy svg { width: 13px; height: 13px; stroke: currentColor; fill: none; }
#fmr-root .fmr-hint { margin: -10px 0 18px; font-size: 11.5px; color: var(--afims-text-muted, #62657E); }

/* the reports, one to pick */
#fmr-root .fmr-comps { display: grid; grid-template-columns: repeat(auto-fit, minmax(320px, 1fr)); gap: 8px; margin: 0 0 18px; }
#fmr-root .fmr-comp { display: flex; align-items: flex-start; gap: 10px; padding: 10px 12px; border: 1px solid var(--afims-border, #E4ECF2); border-radius: 9px; cursor: pointer; }
#fmr-root .fmr-comp:hover { background: var(--afims-surface-subtle, #F4F7FA); }
#fmr-root .fmr-comp.on { border-color: var(--afims-heading-fill, #000E3E); background: var(--afims-surface-subtle, #F4F7FA); box-shadow: 0 0 0 1px var(--afims-heading-fill, #000E3E) inset; }
#fmr-root .fmr-comp input { margin-top: 3px; accent-color: var(--afims-heading-fill, #000E3E); }
#fmr-root .fmr-comp strong { display: block; font-size: 13px; color: var(--afims-heading, #000E3E); }
#fmr-root .fmr-comp small { display: block; margin-top: 2px; font-size: 11.5px; line-height: 1.45; color: var(--afims-text-muted, #62657E); }
#fmr-root .fmr-actions { display: flex; justify-content: flex-end; gap: 10px; }

/* utilization bar on its KPI card */
#fmr-root .fmr-bar { height: 4px; margin-top: 8px; border-radius: 2px; overflow: hidden; background: var(--afims-border, #E4ECF2); }
#fmr-root .fmr-bar > span { display: block; height: 100%; border-radius: 2px; background: var(--afims-success, #11A752); }
</style>

<div id="fmr-root" class="nha-root">

    <!-- ── HEADER ─────────────────────────────────────────── -->
    <!-- same banner as the other pages (app-page-header in _shared/css/nha-fims.css) -->
    <div class="app-page-header no-print">
        <div class="app-page-header-icon">
            <svg width="22" height="22" fill="none" viewBox="0 0 24 24" stroke="#fff" stroke-width="1.8">
                <path stroke-linecap="round" stroke-linejoin="round" d="M9 17v-2m3 2v-4m3 4v-6m2 10H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/>
            </svg>
        </div>
        <div>
            <h1 class="app-page-title">Financial Monitoring Report (FMR)</h1>
            <p class="app-page-subtitle">Generate the Financial Monitoring Reports from the approved Corporate Operating Budget — preview, print, or export to PDF or Excel</p>
        </div>
        <div class="app-page-header-actions">
            <button id="fmr-refresh" type="button" class="nha-btn-hdr" title="Refresh">
                <svg width="13" height="13" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/></svg>
                Refresh
            </button>
        </div>
    </div>

    <!-- ── KPI CARDS (the Fiscal Year range chosen below) ───── -->
    <div class="nha-summary">
        <div class="nha-sc nha-sc-navy">
            <div class="nha-sc-top"><div>
                <div class="nha-sc-label">Approved Requests</div>
                <div class="nha-sc-val" id="fmr-kpi-requests">—</div>
            </div></div>
            <p class="nha-kpi-sub" id="fmr-kpi-requests-sub">In the fiscal year range</p>
        </div>
        <div class="nha-sc nha-sc-teal">
            <div class="nha-sc-top"><div>
                <div class="nha-sc-label">Revised Budget</div>
                <div class="nha-sc-val" id="fmr-kpi-revised">—</div>
            </div></div>
            <p class="nha-kpi-sub">Approved Amount net of Amendment / Realignment</p>
        </div>
        <div class="nha-sc nha-sc-blue">
            <div class="nha-sc-top"><div>
                <div class="nha-sc-label">Funds Obligated</div>
                <div class="nha-sc-val" id="fmr-kpi-obligated">—</div>
            </div></div>
            <p class="nha-kpi-sub" id="fmr-kpi-obligated-sub">RFA Approved + LAA Issued</p>
        </div>
        <div class="nha-sc nha-sc-green">
            <div class="nha-sc-top"><div>
                <div class="nha-sc-label">Funds Disbursed</div>
                <div class="nha-sc-val" id="fmr-kpi-disbursed">—</div>
            </div></div>
            <p class="nha-kpi-sub" id="fmr-kpi-disbursed-sub">Paid by disbursement vouchers</p>
        </div>
        <div class="nha-sc nha-sc-amber">
            <div class="nha-sc-top"><div>
                <div class="nha-sc-label">Accounts Payable</div>
                <div class="nha-sc-val" id="fmr-kpi-payable">—</div>
            </div></div>
            <p class="nha-kpi-sub">Obligated, not yet disbursed</p>
        </div>
        <div class="nha-sc nha-sc-purple">
            <div class="nha-sc-top"><div>
                <div class="nha-sc-label">Unobligated Balance</div>
                <div class="nha-sc-val" id="fmr-kpi-balance">—</div>
            </div></div>
            <p class="nha-kpi-sub">Revised Budget less Funds Obligated</p>
        </div>
        <div class="nha-sc nha-sc-indigo">
            <div class="nha-sc-top"><div>
                <div class="nha-sc-label">Utilization Rate</div>
                <div class="nha-sc-val" id="fmr-kpi-rate">—</div>
            </div></div>
            <p class="nha-kpi-sub">Funds Obligated ÷ Revised Budget</p>
            <div class="fmr-bar"><span id="fmr-kpi-rate-bar" style="width:0"></span></div>
        </div>
        <div class="nha-sc nha-sc-gray">
            <div class="nha-sc-top"><div>
                <div class="nha-sc-label">Outstanding CBA</div>
                <div class="nha-sc-val" id="fmr-kpi-cba">—</div>
            </div></div>
            <p class="nha-kpi-sub">Held by approved CBAs, not yet drawn</p>
        </div>
    </div>

    <!-- ── REPORT CONFIGURATION ───────────────────────────── -->
    <div class="nha-table-wrap fmr-card no-print">
        <div class="fmr-fy"><svg viewBox="0 0 24 24" stroke-width="2"><rect x="3" y="4" width="18" height="18" rx="2"/><path d="M16 2v4M8 2v4M3 10h18"/></svg><span id="fmr-fy-label">Fiscal year</span></div>

        <p class="fmr-sec">Report Configuration</p>
        <div class="nha-filters">
            <div class="nha-filter-row">
                <div class="nha-filter-group">
                    <label class="nha-filter-label" for="fmr-f-from">Fiscal Year From *</label>
                    <select id="fmr-f-from" class="nha-filter-select"><option value="">Loading…</option></select>
                </div>
                <div class="nha-filter-group">
                    <label class="nha-filter-label" for="fmr-f-to">Fiscal Year To *</label>
                    <select id="fmr-f-to" class="nha-filter-select"><option value="">Loading…</option></select>
                </div>
                <div class="nha-filter-group">
                    <label class="nha-filter-label" for="fmr-f-unit">Number Format</label>
                    <select id="fmr-f-unit" class="nha-filter-select"></select>
                </div>
                <div class="nha-filter-group">
                    <label class="nha-filter-label" for="fmr-f-depth">Detail</label>
                    <select id="fmr-f-depth" class="nha-filter-select" title="How far down the report goes — a deep report is long, and a PDF is limited to 600 rows"></select>
                </div>
            </div>
            <div class="nha-filter-row">
                <div class="nha-filter-group nha-filter-group-search">
                    <label class="nha-filter-label" for="fmr-f-title">Report Title *</label>
                    <input type="text" id="fmr-f-title" class="nha-filter-input" maxlength="150" placeholder="e.g. Financial Monitoring Report — FY 2026" autocomplete="off">
                </div>
            </div>
        </div>

        <p class="fmr-sec">Financial Components</p>
        <div class="fmr-comps" id="fmr-comps" role="radiogroup" aria-label="Report"></div>

        <div class="fmr-actions">
            <button type="button" id="fmr-reset" class="nha-btn nha-btn-outline">Reset</button>
            <button type="button" id="fmr-preview" class="nha-btn nha-btn-primary" disabled>Preview Report</button>
        </div>
    </div>

<?php
// "Preview Report": the report on screen and as it prints, with Print, Export to PDF and Export to Excel.
// window.fmrPreview.open(params) — GET /fmr/report (FmrService).
include __DIR__.'/readone/fmr-preview-readone.php';
?>

</div><!-- /#fmr-root -->

<script>
/* ══════════════════════════════════════════════════════════════
   FINANCIAL MONITORING REPORT (FMR)   prefix: fmr_   (read-only, nothing is saved)
   Backed by FmrService → app/routes/fmr.php:
     GET /fmr/options   the Fiscal Years that have approved data, the seven reports and their levels, the units
     GET /fmr/summary   the KPI cards, for the Fiscal Year range
   and, for Preview Report, GET /fmr/report (readone/fmr-preview-readone.php → window.fmrPreview): the report as JSON (the on-screen look and the print sheet),
   and as a PDF or an Excel file. A report is built from the Approved budget requests — the same roll-up as the COB page — every time it is asked for; there is no history.

   The seven reports are the old FMR page's (by Source: Funds Raised, Funds Obligated and Balances, Funds Raised vs Target, Status of Funds; by Use: Funds Obligated,
   Funds Disbursed; and Status of Corporate and Other Receipts). Their figures come from the COB — see FmrService for where each one comes from: Funds Raised is the
   Revised Amount (there is no separate record of funds raised), Funds Obligated is RFA Approved + LAA Issued, Funds Disbursed the disbursement vouchers of those.
   The server decides what each user may see (their RC and the RCs below it; FMD and administrators see all) — nothing here can widen it.
═══════════════════════════════════════════════════════════════ */

const FMR_API = '<?php echo $_fmr_api; ?>' + '/fmr';
const FMR_UNIT_STORE = 'fmr.amountUnit';

const fmr_state = {
    reports: [],            // from /fmr/options: { id, name, desc, levels[] }
    reportId: '',
    fiscalYears: [],        // ascending
    unit: 'full',
    depths: {},             // report id -> the level chosen on it (an index into its levels)
    titleTouched: false,    // the user typed a title: the default one stops following the fiscal year
    seq: 0,                 // the newest summary request number; an older answer is dropped
    busy: 0,
};

const $fmr = id => document.getElementById(id);
const fmr_esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));

/* ── Amounts: the KPI cards show full pesos, whatever the Number Format of the report ── */
const fmr_peso = v => '₱ ' + Number(v || 0).toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
const fmr_rate = v => (Math.round((Number(v) || 0) * 10) / 10).toFixed(1);

/* ── Toast / busy / request ────────────────────────────────── */
function fmr_toast(msg, type = 'info') {
    if (!window.Swal) return;
    const icon = ['success', 'error', 'warning', 'info', 'question'].includes(type) ? type : 'info';
    Swal.mixin({ toast: true, position: 'top-end', showConfirmButton: false, timer: 4000, timerProgressBar: true }).fire({ icon, title: msg });
}
function fmr_busy(on) {
    fmr_state.busy = Math.max(0, fmr_state.busy + (on ? 1 : -1));
    if (on && fmr_state.busy === 1) window.PagePreloader?.show();
    if (!on && fmr_state.busy === 0) window.PagePreloader?.hide();
}
// `path` is given WITHOUT a leading slash ('options', 'summary') and joined with '/' here — a standalone '/options' string would be rewritten by
// _shared/subfolder-prefix.php on a sub-folder deployment (see cob-page.php). A '/' after a '+' is left alone.
async function fmr_request(path, params) {
    const qs = params ? '?' + new URLSearchParams(params) : '';
    const res = await fetch(FMR_API + '/' + path + qs, { credentials: 'same-origin', headers: { Accept: 'application/json' } });
    let json = null;
    try { json = await res.json(); } catch (e) { /* not JSON */ }
    if (!res.ok || !json || json.success === false) throw new Error((json && json.message) || ('HTTP ' + res.status));
    return json;
}

/* ── Boot ──────────────────────────────────────────────────── */
async function fmr_boot() {
    try { const u = localStorage.getItem(FMR_UNIT_STORE); if (u) fmr_state.unit = u; } catch (e) { /* storage may be blocked */ }
    fmr_bindEvents();
    await fmr_loadOptions(true);
}
if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', fmr_boot); else fmr_boot();

function fmr_bindEvents() {
    $fmr('fmr-refresh').addEventListener('click', () => fmr_loadOptions(false));
    $fmr('fmr-reset').addEventListener('click', fmr_reset);
    $fmr('fmr-preview').addEventListener('click', fmr_preview);
    $fmr('fmr-f-from').addEventListener('change', fmr_onRange);
    $fmr('fmr-f-to').addEventListener('change', fmr_onRange);
    $fmr('fmr-f-title').addEventListener('input', () => { fmr_state.titleTouched = $fmr('fmr-f-title').value.trim() !== ''; });
    $fmr('fmr-f-unit').addEventListener('change', e => {
        fmr_state.unit = e.target.value;
        try { localStorage.setItem(FMR_UNIT_STORE, fmr_state.unit); } catch (err) { /* convenience only */ }
    });
    $fmr('fmr-f-depth').addEventListener('change', e => { fmr_state.depths[fmr_state.reportId] = parseInt(e.target.value, 10); });
    $fmr('fmr-comps').addEventListener('change', e => { if (e.target.name === 'fmr-report') fmr_selectReport(e.target.value); });
}

/* ── Options ───────────────────────────────────────────────── */
async function fmr_loadOptions(first) {
    fmr_busy(true);
    try {
        const { data } = await fmr_request('options', { central: '1' });
        fmr_state.reports = data.reports || [];
        fmr_state.fiscalYears = (data.fiscal_years || []).slice().sort((a, b) => a - b);
        if (first || !fmr_state.reports.some(r => r.id === fmr_state.reportId)) fmr_state.reportId = fmr_state.reports.length ? fmr_state.reports[0].id : '';

        const unit = $fmr('fmr-f-unit');
        unit.innerHTML = Object.entries(data.units || {}).map(([k, label]) => `<option value="${fmr_esc(k)}">${fmr_esc(label)}</option>`).join('');
        unit.value = (data.units || {})[fmr_state.unit] ? fmr_state.unit : 'full';
        fmr_state.unit = unit.value;

        fmr_fillYears(first);
        fmr_renderReports();
        fmr_renderDepth();
        $fmr('fmr-preview').disabled = !(fmr_state.reports.length && fmr_state.fiscalYears.length);
        fmr_onRange();
    } catch (e) {
        fmr_toast(e.message, 'error');
        $fmr('fmr-f-from').innerHTML = $fmr('fmr-f-to').innerHTML = '<option value="">Failed to load</option>';
    } finally {
        fmr_busy(false);
    }
}

// From / To list the fiscal years that have approved data, oldest first; both open on the newest one.
function fmr_fillYears(first) {
    const from = $fmr('fmr-f-from'), to = $fmr('fmr-f-to');
    const keepFrom = from.value, keepTo = to.value;
    if (!fmr_state.fiscalYears.length) {
        from.innerHTML = to.innerHTML = '<option value="">No approved budget found</option>';
        return;
    }
    const html = fmr_state.fiscalYears.map(y => `<option value="${y}">FY ${y}</option>`).join('');
    from.innerHTML = to.innerHTML = html;
    const newest = String(fmr_state.fiscalYears[fmr_state.fiscalYears.length - 1]);
    const has = v => fmr_state.fiscalYears.some(y => String(y) === v);
    from.value = !first && has(keepFrom) ? keepFrom : newest;
    to.value = !first && has(keepTo) ? keepTo : newest;
}

function fmr_range() {
    let from = parseInt($fmr('fmr-f-from').value, 10), to = parseInt($fmr('fmr-f-to').value, 10);
    if (!from || !to) return null;
    if (from > to) [from, to] = [to, from];
    return { from, to };
}
function fmr_fyLabel(r) { return r.from === r.to ? `FY ${r.from}` : `FY ${r.from}–${r.to}`; }

// A range given the wrong way round is turned the right way round (rather than answering with an empty report).
function fmr_onRange() {
    const r = fmr_range();
    if (!r) { $fmr('fmr-fy-label').textContent = 'No fiscal year'; return; }
    $fmr('fmr-f-from').value = r.from; $fmr('fmr-f-to').value = r.to;
    $fmr('fmr-fy-label').textContent = fmr_fyLabel(r);
    if (!fmr_state.titleTouched) $fmr('fmr-f-title').value = 'Financial Monitoring Report — ' + fmr_fyLabel(r);
    fmr_loadSummary(r);
}

/* ── The reports ───────────────────────────────────────────── */
function fmr_renderReports() {
    $fmr('fmr-comps').innerHTML = fmr_state.reports.map(r => `<label class="fmr-comp${r.id === fmr_state.reportId ? ' on' : ''}">
        <input type="radio" name="fmr-report" value="${fmr_esc(r.id)}"${r.id === fmr_state.reportId ? ' checked' : ''}>
        <span><strong>${fmr_esc(r.name)}</strong><small>${fmr_esc(r.desc)}</small></span></label>`).join('');
}
function fmr_selectReport(id) {
    fmr_state.reportId = id;
    $fmr('fmr-comps').querySelectorAll('.fmr-comp').forEach(l => l.classList.toggle('on', l.querySelector('input').value === id));
    fmr_renderDepth();
}
// Detail: how far down the report goes, deepest by default. Each report has its own levels, so the list follows the report chosen.
function fmr_renderDepth() {
    const rep = fmr_state.reports.find(r => r.id === fmr_state.reportId);
    const sel = $fmr('fmr-f-depth');
    if (!rep) { sel.innerHTML = ''; return; }
    const last = rep.levels.length - 1;
    const d = fmr_state.depths[rep.id] ?? last;
    sel.innerHTML = rep.levels.map((label, i) => `<option value="${i}">${fmr_esc(label)}</option>`).join('');
    sel.value = String(Math.min(d, last));
    fmr_state.depths[rep.id] = parseInt(sel.value, 10);
}

/* ── KPI cards ─────────────────────────────────────────────── */
async function fmr_loadSummary(r) {
    const my = ++fmr_state.seq;
    fmr_busy(true);
    try {
        const json = await fmr_request('summary', { central: '1', fiscal_yr_from: r.from, fiscal_yr_to: r.to });
        if (my !== fmr_state.seq) return;
        fmr_renderSummary(json.data);
    } catch (e) {
        if (my !== fmr_state.seq) return;
        fmr_renderSummary(null);
        fmr_toast(e.message, 'error');
    } finally {
        fmr_busy(false);
    }
}
function fmr_renderSummary(s) {
    const set = (id, v) => { $fmr(id).textContent = v; };
    set('fmr-kpi-requests', s ? s.requests : '—');
    set('fmr-kpi-requests-sub', s ? `${s.programs} program${s.programs === 1 ? '' : 's'} · ${s.projects} project${s.projects === 1 ? '' : 's'}` : 'In the fiscal year range');
    set('fmr-kpi-revised', s ? fmr_peso(s.revised) : '—');
    set('fmr-kpi-obligated', s ? fmr_peso(s.obligated) : '—');
    set('fmr-kpi-obligated-sub', s ? `${fmr_rate(s.obligation_rate)}% of the Revised Budget` : 'RFA Approved + LAA Issued');
    set('fmr-kpi-disbursed', s ? fmr_peso(s.disbursed) : '—');
    set('fmr-kpi-disbursed-sub', s ? `${fmr_rate(s.disbursement_rate)}% of Funds Obligated` : 'Paid by disbursement vouchers');
    set('fmr-kpi-payable', s ? fmr_peso(s.payable) : '—');
    set('fmr-kpi-balance', s ? fmr_peso(s.balance) : '—');
    set('fmr-kpi-rate', s ? fmr_rate(s.obligation_rate) + '%' : '—');
    $fmr('fmr-kpi-rate-bar').style.width = s ? Math.max(0, Math.min(100, Number(s.obligation_rate) || 0)) + '%' : '0';
    set('fmr-kpi-cba', s ? fmr_peso(s.outstanding_cba) : '—');
}

/* ── Preview ───────────────────────────────────────────────── */
function fmr_reset() {
    fmr_state.titleTouched = false;
    fmr_state.depths = {};
    if (fmr_state.reports.length) fmr_state.reportId = fmr_state.reports[0].id;
    fmr_fillYears(true);
    fmr_renderReports();
    fmr_renderDepth();
    fmr_onRange();
}

function fmr_preview() {
    const r = fmr_range();
    const title = $fmr('fmr-f-title').value.trim();
    if (!r || !title) { fmr_toast('Please fill in: Fiscal Year From, Fiscal Year To and Report Title.', 'warning'); return; }
    if (!window.fmrPreview) { fmr_toast('The report preview is not available.', 'error'); return; }
    // exactly what GET /fmr/report takes (central=1: the server honours it only for the central review RC, so it widens nothing for anyone else)
    window.fmrPreview.open({
        central: '1',
        report: fmr_state.reportId,
        fiscal_yr_from: r.from,
        fiscal_yr_to: r.to,
        unit: $fmr('fmr-f-unit').value,
        depth: $fmr('fmr-f-depth').value,
        title,
    });
}
</script>
