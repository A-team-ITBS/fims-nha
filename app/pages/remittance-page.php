<?php

namespace PHPMaker2024\FIMS;

/*
 * remittance-page.php — Remittance (Payroll menu; page title "Deductions & Remittances"). The deductions withheld in each
 * imported payroll month (Payroll Management) are what is remitted. ONE row per month; expanding it lists its agencies,
 * each with its own "Create DV" (one remittance DV per agency: claimant = the agency, Dr its Due to … and government share,
 * Cr Accounts Payable; no RFA); it runs FMD → Accounting → Treasury, and the agency's receipt then confirms it. No scheduling step and no
 * dependency on the payroll DV (that one pays the employees, from Payroll Management).
 * API: app/routes/deduction_remittance.php → app/services/DeductionRemittanceService.php.
 */
@session_start();
$_dr_api = rtrim((string) Config('API.FIMS_URL'), '/');
$_dr_api = preg_match('~/api$~', $_dr_api) ? $_dr_api : $_dr_api.'/api';
?>
<link rel="stylesheet" href="<?php echo GetUrl('_shared/css/nha-fims.css'); ?>?v=<?php echo @filemtime(dirname(__DIR__, 2).'/_shared/css/nha-fims.css'); ?>" />
<style>
#dr-root .nha-summary { grid-template-columns: repeat(4, 1fr); }
#dr-root .dr-num { text-align: right; font-family: 'IBM Plex Mono', monospace; white-space: nowrap; }
#dr-root .dr-hint { font-size: 11.5px; color: var(--afims-text-muted, #62657E); margin-top: 2px; }
#dr-root .dr-link { color: inherit; text-decoration: none; border-bottom: 1px dashed currentColor; }
#dr-root .dr-link:hover { color: var(--afims-primary, #0035A9); }
#dr-root .dr-form { display: grid; grid-template-columns: 1fr 1fr; gap: 14px; }
#dr-root .dr-form .dr-full { grid-column: 1 / -1; }
#dr-root .dr-form label { display: block; font-size: 12px; font-weight: 600; margin-bottom: 4px; }
#dr-root .dr-form input, #dr-root .dr-form select, #dr-root .dr-form textarea { width: 100%; padding: 8px 10px; border: 1px solid var(--afims-border, #E2E4ED); border-radius: 6px; font: inherit; background: var(--afims-surface, #fff); color: inherit; }
#dr-root .dr-sum { display: grid; grid-template-columns: 1fr auto; gap: 6px 16px; margin: 0 0 14px; font-size: 13px; border: 1px solid var(--afims-border, #E2E4ED); border-radius: 8px; padding: 10px 14px; }
#dr-root .dr-sum dt { color: var(--afims-text-muted, #62657E); }
#dr-root .dr-sum dd { margin: 0; text-align: right; font-weight: 600; font-family: 'IBM Plex Mono', monospace; }
#dr-root .dr-msg { margin-top: 12px; font-size: 12.5px; padding: 8px 10px; border-radius: 6px; display: none; }
#dr-root .dr-msg.err { display: block; background: var(--red-bg, #FDECEC); color: var(--red-txt, #B42318); }
#dr-root .dr-btn-go { background: var(--afims-success, #11A752); color: #fff; border-color: transparent; }
#dr-root .dr-btn-tr { background: var(--afims-primary, #0035A9); color: #fff; border-color: transparent; }
#dr-root .dr-month td { background: var(--afims-surface, #fff); }
#dr-root .dr-month.open td { border-bottom-color: transparent; }
#dr-root .dr-toggle { background: none; border: 0; padding: 0 6px 0 0; cursor: pointer; color: inherit; font-size: 12px; }
#dr-root .dr-sub td { background: var(--afims-surface-subtle, #F4F7FA); font-size: 12.5px; }
#dr-root .dr-sub td:first-child { padding-left: 62px; }
#dr-root .dr-agrp td { background: var(--afims-surface-subtle, #F4F7FA); font-size: 12.5px; cursor: pointer; }
#dr-root .dr-agrp:hover td { background: var(--afims-surface-hover, #EAF0F7); }
#dr-root .dr-agrp td:first-child { padding-left: 30px; }
#dr-root .dr-toggle-sm { display: inline-block; width: 14px; color: var(--afims-text-muted, #667085); }
/* an agency with both cutoffs: a line per cutoff in its DV / payment / action cells; Create DV's cutoff choice */
#dr-root .dr-progress { font-size: 11.5px; color: var(--afims-text-muted, #62657E); }
@media (max-width: 900px) { #dr-root .nha-summary { grid-template-columns: repeat(2, 1fr); } }

</style>

<div id="dr-root" class="nha-root">

    <!-- same banner as User Access (app-page-header in _shared/css/nha-fims.css) -->
    <div class="app-page-header no-print">
        <div class="app-page-header-icon">
            <svg width="22" height="22" fill="none" viewBox="0 0 24 24" stroke="#fff" stroke-width="1.8"><path stroke-linecap="round" stroke-linejoin="round" d="M9 14l6-6m-5.5.5h.01m4.99 5h.01M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16l3.5-2 3.5 2 3.5-2 3.5 2z"/></svg>
        </div>
        <div>
            <h1 class="app-page-title">Deductions &amp; Remittances</h1>
            <p class="app-page-subtitle">Deductions withheld in each imported payroll month — paid to each agency through its own remittance DV.</p>
        </div>
        <div class="app-page-header-actions">
            <button id="dr-refresh" type="button" class="nha-btn-hdr" title="Refresh">
                <svg width="13" height="13" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/></svg>
                Refresh
            </button>
        </div>
    </div>

    <div class="nha-summary">
        <div class="nha-sc nha-sc-navy"><div class="nha-sc-top"><div><div class="nha-sc-label">Total Withheld</div><div class="nha-sc-val" id="dr-k-withheld">—</div></div></div><p class="nha-kpi-sub">Employee + government share, filters applied</p></div>
        <div class="nha-sc nha-sc-amber"><div class="nha-sc-top"><div><div class="nha-sc-label">No Remittance DV Yet</div><div class="nha-sc-val" id="dr-k-pending">—</div></div></div><p class="nha-kpi-sub" id="dr-k-pending-sub">Agencies waiting for their DV</p></div>
        <div class="nha-sc nha-sc-teal"><div class="nha-sc-top"><div><div class="nha-sc-label">Remittance DV in Process</div><div class="nha-sc-val" id="dr-k-scheduled">—</div></div></div><p class="nha-kpi-sub" id="dr-k-scheduled-sub">FMD → Accounting → Treasury</p></div>
        <div class="nha-sc nha-sc-green"><div class="nha-sc-top"><div><div class="nha-sc-label">Remitted</div><div class="nha-sc-val" id="dr-k-remitted">—</div></div></div><p class="nha-kpi-sub" id="dr-k-remitted-sub">Remitted / confirmed</p></div>
    </div>

    <div class="nha-filters no-print">
        <div class="nha-filter-row">
            <div class="nha-filter-group">
                <label class="nha-filter-label" for="dr-f-year">Year</label>
                <select id="dr-f-year" class="nha-filter-select"><option value="">All Years</option></select>
            </div>
            <div class="nha-filter-group">
                <label class="nha-filter-label" for="dr-f-month">Month</label>
                <select id="dr-f-month" class="nha-filter-select"><option value="">All Months</option></select>
            </div>
            <div class="nha-filter-group">
                <label class="nha-filter-label" for="dr-f-status">Status</label>
                <select id="dr-f-status" class="nha-filter-select">
                    <option value="">All Statuses</option>
                    <option value="PENDING">Pending (no remittance DV yet)</option>
                    <option value="FOR_TREASURY">Ready to remit (For Treasury)</option>
                    <option value="IN_PROCESS">In process</option>
                    <option value="REMITTED">Remitted</option>
                    <option value="CONFIRMED">Confirmed</option>
                </select>
            </div>
            <div class="nha-filter-group nha-filter-group-actions">
                <button type="button" id="dr-reset" class="nha-btn nha-btn-outline">Reset</button>
            </div>
        </div>
    </div>

    <div class="nha-table-wrap">
        <div class="nha-tbl-scroll">
            <table class="nha-tbl">
                <thead>
                    <tr>
                        <th>Payroll Month / Agency</th>
                        <th class="text-end">Employee Share</th>
                        <th class="text-end">Gov't Share</th>
                        <th class="text-end">Total to Remit</th>
                        <th>Remittance DV</th>
                        <th>Status</th>
                        <th>Remitted</th>
                        <th>Action</th>
                    </tr>
                </thead>
                <tbody id="dr-tbody">
                    <tr><td colspan="8"><div class="nha-loader"><div class="nha-spinner-sm"></div> Loading…</div></td></tr>
                </tbody>
            </table>
        </div>
    </div>


    <!-- Step form: confirm receipt -->
    <div id="dr-act-overlay" class="nha-overlay">
        <div class="nha-modal dr-modal u-modal-sm" role="dialog" aria-modal="true" aria-labelledby="dr-act-title">
            <div class="nha-modal-hdr">
                <h3 class="nha-modal-title" id="dr-act-title">Remittance</h3>
                <button type="button" class="nha-modal-close" onclick="dr_close('dr-act-overlay')" aria-label="Close">&times;</button>
            </div>
            <div class="nha-modal-body">
                <dl class="dr-sum" id="dr-act-sum"></dl>
                <div class="dr-form" id="dr-act-form"></div>
                <div class="dr-msg" id="dr-act-msg"></div>
            </div>
            <div class="nha-modal-foot">
                <button type="button" class="nha-btn nha-btn-outline" onclick="dr_close('dr-act-overlay')">Cancel</button>
                <button type="button" class="nha-btn nha-btn-primary" id="dr-act-save">Save</button>
            </div>
        </div>
    </div>

    <!-- BIR 1601-C preview: fetched and rendered here directly (not the shared print-preview modal — see dr_print1601c()'s
         own comment) so it works regardless of which tab the shared modal's markup ends up nested in. -->
    <div id="dr-1601c-overlay" class="nha-overlay">
        <div class="nha-modal u-modal-lg" role="dialog" aria-modal="true" aria-labelledby="dr-1601c-title">
            <div class="nha-modal-hdr">
                <h3 class="nha-modal-title" id="dr-1601c-title">BIR Form 1601-C</h3>
                <button type="button" class="nha-modal-close" onclick="dr_close('dr-1601c-overlay')" aria-label="Close">&times;</button>
            </div>
            <div class="nha-modal-body" style="padding:0;">
                <div class="nha-loader" id="dr-1601c-loading" style="padding:40px 0;"><div class="nha-spinner-sm"></div> Preparing the BIR 1601-C…</div>
                <div class="dr-msg" id="dr-1601c-msg" style="margin:16px;"></div>
                <iframe id="dr-1601c-frame" title="BIR Form 1601-C" style="display:none;width:100%;height:75vh;border:0;"></iframe>
            </div>
        </div>
    </div>
</div>

<script>
/* ══════════════════════════════════════════════════════════════
   DEDUCTIONS & REMITTANCES   prefix: dr_
═══════════════════════════════════════════════════════════════ */
const DR_API = <?php echo json_encode($_dr_api); ?>;
const DR_VOUCHER_URL = <?php echo json_encode(GetUrl('Voucher')); ?>; // DVs: ?remittance= (new remittance DV), ?dv= (view)
const DR_MONTHS = ['January','February','March','April','May','June','July','August','September','October','November','December'];
// an agency of a month
const DR_STATUS = {
    PENDING:      ['nha-bdg-amber', 'No DV yet'],
    IN_DV:        ['nha-bdg-blue', 'DV in process'],
    REMITTED:     ['nha-bdg-green', 'Remitted'],
    CONFIRMED:    ['nha-bdg-green', 'Confirmed'],
    NOT_REMITTED: ['nha-bdg-gray', 'Collected by NHA'],
};
// the month
const DR_MONTH_STATUS = {
    PENDING:    ['nha-bdg-amber', 'Pending'],
    IN_PROCESS: ['nha-bdg-blue', 'In process'],
    REMITTED:   ['nha-bdg-green', 'Remitted'],
    CONFIRMED:  ['nha-bdg-green', 'Confirmed'],
};
const $dr = id => document.getElementById(id);
let dr_onlyTreasury = false;
// Treasury does not create DVs — Create DV and its "waiting" hints are hidden in Treasury's Remittances tab (this page embedded in
// check-disbursement-voucher-page.php's #cpRemit) for anyone who can remit; on Payroll → Remittance an administrator (who can both) creates them
const dr_inTreasuryTab = !!document.getElementById('dr-root')?.closest('#cpRemit');
const dr_canCreate = () => !!dr_can.create_dv && !(dr_can.remit && dr_inTreasuryTab);
// where an in-process remittance DV is, for someone who isn't creating it
const DR_DV_STAGE = {
    DRAFT:          ['nha-bdg-gray', 'DV being prepared'],
    FOR_FMD:        ['nha-bdg-blue', 'With FMD'],
    FOR_ACCOUNTING: ['nha-bdg-blue', 'With Accounting'],
    FOR_TREASURY:   ['nha-bdg-green', 'Ready to remit'],
};
let dr_rows = [], dr_months = [], dr_can = {}, dr_open = new Set();   // dr_open: months whose agencies are shown
let dr_openAg = new Set();   // "<month key>|<agency>": agencies whose DVs are listed

function dr_authFetch(path, opts = {}) {
    const headers = { ...(opts.headers || {}) };
    const t = window.ew && window.ew.API_JWT_TOKEN;
    if (t) headers['X-Authorization'] = 'Bearer ' + t;
    return fetch(DR_API + '/' + path, { credentials: 'same-origin', ...opts, headers });
}
async function dr_json(res) {
    if (res.status === 401) throw new Error('Your session has expired. Please refresh the page and log in again.');
    return res.json().catch(() => ({ success: false, message: 'HTTP ' + res.status }));
}
const dr_peso = v => '₱ ' + Number(v || 0).toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
const dr_amt  = v => Number(v || 0).toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
const dr_esc  = s => { const d = document.createElement('div'); d.textContent = s == null ? '' : String(s); return d.innerHTML; };
const dr_date = s => { if (!s) return ''; const d = new Date(String(s).slice(0, 10) + 'T00:00:00'); return isNaN(d) ? String(s) : d.toLocaleDateString('en-PH', { year: 'numeric', month: 'short', day: '2-digit' }); };
const dr_today = () => new Date().toISOString().slice(0, 10);
// The month's headcount line: "7 employees", "1 employee", or "1 of 5 workers with deductions" when only some have something to remit (a CoSW payroll says "workers")
const dr_headcount = m => {
    const all = Number(m.payroll_employees || m.employees || 0), withDed = Number(m.employees || 0);
    const word = n => m.is_cosw ? (n === 1 ? 'worker' : 'workers') : (n === 1 ? 'employee' : 'employees');
    return withDed > 0 && withDed < all ? `${withDed} of ${all} ${word(all)} with deductions` : `${all} ${word(all)}`;
};
function dr_close(id) { $dr(id).classList.remove('open'); }

/* ── List ───────────────────────────────────────────────────── */
async function dr_load() {
    const params = new URLSearchParams();
    // "Ready to remit" is a client-side view of the in-process DVs that have reached Treasury
    ['year', 'month', 'status'].forEach(k => { const v = $dr('dr-f-' + k).value; if (v) params.set(k, v === 'FOR_TREASURY' ? 'IN_PROCESS' : v); });
    const onlyTreasury = $dr('dr-f-status').value === 'FOR_TREASURY';
    const body = $dr('dr-tbody');
    body.innerHTML = '<tr><td colspan="8"><div class="nha-loader"><div class="nha-spinner-sm"></div> Loading…</div></td></tr>';
    try {
        const json = await dr_json(await dr_authFetch('deduction-remittance/list?' + params));
        if (!json.success) throw new Error(json.message || 'Failed to load.');
        dr_can = json.can || {};
        dr_fillFilters(json.years || []);
        const k = json.kpis || {};
        $dr('dr-k-withheld').textContent  = dr_peso(k.withheld);
        $dr('dr-k-pending').textContent   = dr_peso(k.pending);
        $dr('dr-k-scheduled').textContent = dr_peso(k.in_dv);
        $dr('dr-k-remitted').textContent  = dr_peso(k.remitted);
        $dr('dr-k-pending-sub').textContent   = `${k.pending_count ?? 0} remittance DV(s) still to create`;
        $dr('dr-k-scheduled-sub').textContent = `${k.in_dv_count ?? 0} in FMD → Accounting → Treasury`;
        $dr('dr-k-remitted-sub').textContent  = `${k.remitted_count ?? 0} remitted / confirmed`;
        dr_rows = json.data || [];
        dr_months = json.months || [];
        dr_onlyTreasury = onlyTreasury;
        if (onlyTreasury) {
            dr_months = dr_months
                .map(m => ({ ...m, agencies: m.agencies.filter(a => a.status === 'IN_DV' && a.remittance_dv_status === 'FOR_TREASURY') }))
                .filter(m => m.agencies.length);
            dr_months.forEach(m => dr_open.add(m.key));
            dr_months.forEach(m => m.agencies.forEach(a => dr_openAg.add(m.key + '|' + a.agency)));
        }
        const ready = (json.data || []).filter(a => a.status === 'IN_DV' && a.remittance_dv_status === 'FOR_TREASURY');
        $dr('dr-k-scheduled-sub').textContent = `${k.in_dv_count ?? 0} in process · ${ready.length} ready for Treasury`;
        dr_render();
    } catch (e) {
        body.innerHTML = `<tr><td colspan="8"><div class="nha-empty nha-empty-sm"><span class="nha-empty-title">${dr_esc(e.message)}</span></div></td></tr>`;
    }
}

function dr_render() {
    const body = $dr('dr-tbody');
    if (!dr_months.length) {
        body.innerHTML = '<tr><td colspan="8"><div class="nha-empty nha-empty-sm"><span class="nha-empty-title">No deductions to show.</span><div class="nha-empty-text">A payroll month appears here once it is imported in Payroll Management.</div></div></td></tr>';
        return;
    }
    body.innerHTML = dr_months.map((m, mi) => {
        const open = dr_open.has(m.key);
        const [cls, txt] = DR_MONTH_STATUS[m.status] || ['nha-bdg-gray', m.status];
        const emp = m.agencies.filter(a => a.agency !== 'INTERNAL').reduce((t, a) => t + Number(a.employee_share || 0), 0);
        const gov = m.agencies.filter(a => a.agency !== 'INTERNAL').reduce((t, a) => t + Number(a.employer_share || 0), 0);
        const progress = m.with_dv
            ? `<span class="dr-progress">${m.with_dv} of ${m.agency_count} DVs created · ${m.remitted_count} remitted</span>`
            : `<span class="dr-progress">${Number(m.agency_count) === 1 ? '1 DV' : m.agency_count + ' DVs'} to create</span>`;
        const month = `<tr class="dr-month${open ? ' open' : ''}">
                <td><button type="button" class="dr-toggle" onclick="dr_toggle(${mi})" aria-expanded="${open}" title="Show the agencies">${open ? '▾' : '▸'}</button>
                    <strong>${dr_esc(m.label)}</strong><div class="dr-hint" style="padding-left:18px;">${dr_headcount(m)} · ${dr_payrollDvs(m)}</div></td>
                <td class="dr-num">${dr_amt(emp)}</td>
                <td class="dr-num">${dr_amt(gov)}</td>
                <td class="dr-num"><strong>${dr_peso(m.total)}</strong></td>
                <td>${progress}</td>
                <td><span class="nha-bdg ${cls}">${dr_esc(txt)}</span></td>
                <td></td>
                <td style="white-space:nowrap;">${dr_monthAction(m)}${m.agencies.some(a => a.agency === 'BIR' && a.payroll_type !== 'COSW') ? dr_bir1601c(m) : ''}</td>
            </tr>`;
        if (!open) return month;
        return month + dr_agencyGroups(m).map(g => dr_agencyGroupRows(m, g)).join('');
    }).join('');
}

/* The month row's hint: what was imported for it ("1st Half, 2nd Half, Special Payroll: Mid-Year Bonus"). */
function dr_payrollDvs(m) {
    const imps = m.payroll_dvs || [];
    return `${imps.length} import${imps.length === 1 ? '' : 's'}: ${imps.map(d => dr_esc(d.name)).join(', ')}`;
}

/* The month's agencies, each once (GSIS, BIR, …) with the month's totals; clicking one (dr_toggleAgency) lists the DVs it needs —
   one per import of the month (1st / 2nd Half, each Special payroll), each with its own Create DV. json.months[].agencies are
   copies of json.data's rows, matched back by period + agency (i = the index in dr_rows). */
function dr_agencyGroups(m) {
    const order = (m.payroll_dvs || []).map(d => Number(d.payroll_period_id));
    const groups = [];
    m.agencies.forEach(a => {
        let g = groups.find(x => x.agency === a.agency);
        if (!g) groups.push(g = { agency: a.agency, agency_name: a.agency_name, rows: [] });
        const i = dr_rows.findIndex(x => Number(x.payroll_period_id) === Number(a.payroll_period_id) && x.agency === a.agency);
        const imp = (m.payroll_dvs || []).find(d => Number(d.payroll_period_id) === Number(a.payroll_period_id)) || {};
        g.rows.push({ ...a, i, import_name: imp.name || a.label, import_dv: imp });
    });
    groups.forEach(g => g.rows.sort((x, y) => order.indexOf(Number(x.payroll_period_id)) - order.indexOf(Number(y.payroll_period_id))));
    return groups;
}

function dr_agencyGroupRows(m, g) {
    const key = m.key + '|' + g.agency;
    const open = dr_openAg.has(key);
    const sum = k => g.rows.reduce((t, a) => t + Number(a[k] || 0), 0);
    const n = g.rows.length;
    const done = g.rows.filter(a => ['IN_DV', 'REMITTED', 'CONFIRMED'].includes(a.status)).length;
    const pending = g.rows.filter(a => a.status === 'PENDING').length;
    const state = g.agency === 'INTERNAL' ? '' : (done === n
        ? `<span class="nha-bdg nha-bdg-green">${n === 1 ? 'DV created' : 'All DVs created'}</span>`
        : `<span class="nha-bdg nha-bdg-amber">${pending} to create</span>`);
    const head = `<tr class="dr-agrp${open ? ' open' : ''}" onclick="dr_toggleAgency('${dr_esc(key)}')" title="Show the DVs to create for ${dr_esc(g.agency_name)}">
        <td><span class="dr-toggle dr-toggle-sm" aria-expanded="${open}">${open ? '▾' : '▸'}</span> <strong>${dr_esc(g.agency_name)}</strong></td>
        <td class="dr-num">${dr_amt(sum('employee_share'))}</td>
        <td class="dr-num">${dr_amt(sum('employer_share'))}</td>
        <td class="dr-num"><strong>${dr_amt(sum('total'))}</strong></td>
        <td><span class="dr-hint">${n} DV${n === 1 ? '' : 's'} · ${done} created</span></td>
        <td>${state}</td>
        <td></td>
        <td></td>
    </tr>`;
    return open ? head + g.rows.map(a => dr_agencyRow(a)).join('') : head;
}

function dr_toggleAgency(key) {
    dr_openAg.has(key) ? dr_openAg.delete(key) : dr_openAg.add(key);
    dr_render();
}

/* One DV of an agency: the import it pays (1st Half, a Special payroll…), its amounts, its remittance DV and its action (Create DV). */
function dr_agencyRow(a) {
    const dv = a.remittance_dv_id
        ? `<a href="${DR_VOUCHER_URL}?dv=${Number(a.remittance_dv_id)}" class="dr-link nha-mono">${dr_esc(a.remittance_dv_no)}</a><div class="dr-hint">${dr_esc(a.remittance_dv_status || '')}</div>`
        : '—';
    const [acls, atxt] = DR_STATUS[a.status] || ['nha-bdg-gray', a.status];
    let badge = ['CONFIRMED', 'NOT_REMITTED'].includes(a.status) ? `<span class="nha-bdg ${acls}">${dr_esc(atxt)}</span>` : '';
    if (a.status === 'IN_DV') {
        const [scls, stxt] = DR_DV_STAGE[a.remittance_dv_status] || ['nha-bdg-blue', a.remittance_dv_status || 'DV in process'];
        badge = `<span class="nha-bdg ${scls}">${dr_esc(stxt)}</span>`;
    }
    const paid = (a.status === 'REMITTED' || a.status === 'CONFIRMED')
        ? `${dr_esc(dr_date(a.remittance_date))}<div class="dr-hint">${[a.remittance_method, a.remittance_no, a.receipt_no ? 'OR ' + a.receipt_no : ''].filter(Boolean).map(dr_esc).join(' · ')}${a.receipt_document_view_url ? ` · <a href="${dr_esc(a.receipt_document_view_url)}" target="_blank" rel="noopener" class="dr-link">Proof ↗</a>` : ''}</div>` : '—';
    return `<tr class="dr-sub">
        <td>${dr_esc(a.import_name)}${a.import_dv && a.import_dv.dv_id ? `<div class="dr-hint">Payroll DV ${dr_esc(a.import_dv.dv_no)}</div>` : '<div class="dr-hint">No payroll DV yet</div>'}</td>
        <td class="dr-num">${dr_amt(a.employee_share)}</td>
        <td class="dr-num">${dr_amt(a.employer_share)}</td>
        <td class="dr-num">${dr_amt(a.total)}</td>
        <td>${dv}</td>
        <td>${badge}</td>
        <td>${paid}</td>
        <td style="white-space:nowrap;">${dr_agencyMain(a, a.i)}</td>
    </tr>`;
}

function dr_toggle(mi) {
    // one month open at a time: opening another closes the previous; clicking the open one closes it
    const id = dr_months[mi].key;
    const wasOpen = dr_open.has(id);
    dr_open.clear();
    if (!wasOpen) dr_open.add(id);
    dr_render();
}

/* The month row has no button: each agency below it has its own Create DV. It only says where the month stands. */
function dr_monthAction(m) {
    if (m.status === 'PENDING') return dr_canCreate() ? '<span class="dr-hint">Expand to create each agency\'s DV</span>' : '';
    if (m.status === 'IN_PROCESS' && !dr_canCreate()) {
        const n = m.agencies.filter(a => a.status === 'IN_DV' && a.remittance_dv_status === 'FOR_TREASURY').length;
        if (n) return `<span class="dr-hint"><strong>${n} ready to remit</strong></span>`;
    }
    if (m.status === 'IN_PROCESS') return m.missing_dv ? `<span class="dr-hint">${m.missing_dv === 1 ? '1 DV' : m.missing_dv + ' DVs'} to create</span>` : '<span class="dr-hint">In FMD → Accounting → Treasury</span>';
    if (m.status === 'REMITTED') return '<span class="dr-hint">Remitted — confirm each receipt</span>';
    if (m.status === 'CONFIRMED') return '<span class="dr-hint">Done</span>';
    return '';
}

/* An agency's action: Create DV (Accounting, no DV yet) → opens the DV form for that agency; Confirm Receipt once remitted.
   The BIR line also has the month's BIR 1601-C (every employee payroll of that calendar month — Bir1601cPrintService). */
function dr_bir1601c(a) {
    return ` <button type="button" class="nha-btn-act" title="BIR Form 1601-C — the monthly return of taxes withheld on compensation for ${dr_esc(DR_MONTHS[Number(a.payroll_month) - 1] || '')} ${Number(a.fiscal_yr)} (both cutoffs)" onclick="dr_print1601c(${Number(a.fiscal_yr)}, ${Number(a.payroll_month)})">BIR 1601-C</button>`;
}
/* The shared print-preview modal (readone/print-preview-readone.php) is included once for the whole combined
   check-disbursement-voucher-page.php (via ftla-page.php's own tab) — its #prp-overlay can end up nested inside
   that tab's hidden pane, so opening it from here (the Remittances tab) can render invisibly. Rather than touch
   that shared layout, this fetches the PDF straight through this page's own dr_authFetch()/dr_json() helpers
   (same ones dr_startDv() / dr_saveStep() already use) and opens it in a new tab — no dependency on prp_open(). */
let dr_1601cUrl = null;   // blob URL of the last PDF shown, revoked on the next open / page unload

async function dr_print1601c(year, month) {
    const overlay = $dr('dr-1601c-overlay');
    const loading = $dr('dr-1601c-loading');
    const msg = $dr('dr-1601c-msg');
    const frame = $dr('dr-1601c-frame');

    if (dr_1601cUrl) { URL.revokeObjectURL(dr_1601cUrl); dr_1601cUrl = null; }
    frame.style.display = 'none';
    frame.removeAttribute('src');
    msg.className = 'dr-msg';
    msg.textContent = '';
    loading.style.display = '';
    overlay.classList.add('open');

    try {
        const pre = await dr_json(await dr_authFetch('print/prefill/bir1601c?year=' + encodeURIComponent(year) + '&month=' + encodeURIComponent(month)));
        if (!pre.success) throw new Error(pre.message || 'Could not prepare the BIR 1601-C.');
        const body = Object.assign({ fiscal_yr: year, month: month, format: 'pdf' }, pre.data.editable || {});
        const pdf = await dr_json(await dr_authFetch('print/bir1601c', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify(body),
        }));
        if (!pdf.success) throw new Error(pdf.message || 'Could not generate the BIR 1601-C PDF.');
        const bin = atob(pdf.data);
        const bytes = new Uint8Array(bin.length);
        for (let i = 0; i < bin.length; i++) bytes[i] = bin.charCodeAt(i);
        dr_1601cUrl = URL.createObjectURL(new Blob([bytes], { type: 'application/pdf' }));
        frame.src = dr_1601cUrl;
        frame.style.display = '';
    } catch (e) {
        console.error('dr_print1601c', e);
        msg.className = 'dr-msg err';
        msg.textContent = e.message || 'The BIR 1601-C could not be opened. Please try again.';
    } finally {
        loading.style.display = 'none';
    }
}
function dr_agencyMain(a, i) {
    if (a.status === 'PENDING') {
        return dr_canCreate()
            ? `<button type="button" class="nha-btn-act dr-btn-go" onclick="dr_startDv(${Number(a.payroll_period_id)}, '${dr_esc(a.agency)}', this)" title="A DV paying ${dr_esc(a.agency_name)} for ${dr_esc(a.label)} — no RFA needed">Create DV</button>`
            : '';
    }
    if (a.status === 'IN_DV') {
        // remittance_dv_status collapses every non-released DV state (DRAFT, FOR_FMD, FOR_
        // ACCOUNTING, FOR_TREASURY, …) into the one display_status IN_DV — only once it's
        // actually FOR_TREASURY is there anything for Treasury to do yet; earlier than that
        // it's just still working through FMD/Accounting review. "Remit" releases the DV and
        // records the proof in one step — no separate check-preparation step (see remit()'s
        // own docblock: a GSIS/PhilHealth/Pag-IBIG/BIR remittance is paid by bank transfer, not
        // by issuing an NHA check).
        return a.remittance_dv_status === 'FOR_TREASURY' && dr_can.remit
            ? `<button type="button" class="nha-btn-act dr-btn-tr" onclick="dr_openStep('remit', ${i})">Remit</button>`
            : `<span class="dr-hint">${a.remittance_dv_status === 'FOR_TREASURY' ? 'Ready — awaiting Treasury' : 'Waiting for ' + ((DR_DV_STAGE[a.remittance_dv_status] || [])[1] || 'review').replace(/^With /, '') + ' to clear the DV'}</span>`;
    }
    if (a.status === 'REMITTED' && dr_can.confirm) {
        return `<button type="button" class="nha-btn-act dr-btn-tr" onclick="dr_openStep('confirm', ${i})">Confirm Receipt</button>`;
    }
    return '';
}

async function dr_startDv(periodId, agency, btn) {
    if (btn) btn.disabled = true;
    try {
        const json = await dr_json(await dr_authFetch('deduction-remittance/start-dv', {
            method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ payroll_period_id: periodId, agency }),
        }));
        if (!json.success) throw new Error(json.message || 'Failed.');
        location.href = `${DR_VOUCHER_URL}?remittance=${Number(json.data.payroll_remittance_id)}`;
    } catch (e) {
        alert(e.message);
        if (btn) btn.disabled = false;
        dr_load();
    }
}

function dr_fillFilters(years) {
    const y = $dr('dr-f-year'), yc = y.value;
    y.innerHTML = '<option value="">All Years</option>' + years.map(v => `<option value="${v}">${v}</option>`).join('');
    y.value = yc;
}

/* ── Step: remit (Treasury — releases the FOR_TREASURY DV and confirms the receipt in one go)
   or confirm receipt (fallback for a DV already released some other way) ── */
let dr_step = null;
function dr_openStep(kind, i) {
    const r = dr_rows[i];
    dr_step = { kind, r };
    const amount = r.scheduled_amount ?? r.total;
    $dr('dr-act-sum').innerHTML = `<dt>Payroll month</dt><dd>${dr_esc(r.label)}</dd><dt>Agency</dt><dd>${dr_esc(r.agency_name)}</dd>`
        + `<dt>Remittance DV</dt><dd>${dr_esc(r.remittance_dv_no || '—')}</dd><dt>Total remitted</dt><dd>${dr_peso(amount)}</dd>`;
    $dr('dr-act-title').textContent = kind === 'remit' ? 'Remit' : 'Confirm Receipt';
    $dr('dr-act-save').textContent = kind === 'remit' ? 'Remit' : 'Confirm';
    // Remit (not the confirm-only fallback) also needs a Bank Account — it's what gets credited
    // on the payment JEV remit() auto-creates (Dr Accounts Payable / Cr Cash in Bank), the same
    // JEV a check-based DV release would otherwise get from CheckProcessingService::saveCheck();
    // a remittance has no check-preparation step of its own to have triggered that, so remit()
    // has to be the one asking.
    const bankField = kind === 'remit'
        ? `<div class="dr-full"><label for="dr-in-bank">Bank Account (remitted from) <span class="nha-req">*</span></label>
            <select id="dr-in-bank"><option value="">Loading…</option></select></div>`
        : '';
    $dr('dr-act-form').innerHTML = `<div><label for="dr-in-or">Agency receipt / confirmation no. <span class="nha-req">*</span></label><input type="text" id="dr-in-or"></div>
        <div><label for="dr-in-ordate">Receipt date <span class="nha-req">*</span></label><input type="date" id="dr-in-ordate" value="${dr_today()}"></div>
        ${bankField}
        <div class="dr-full"><label for="dr-in-doc">${kind === 'remit' ? 'Proof of remittance' : 'Proof of payment'} <span class="nha-req">*</span></label>
            <input type="file" id="dr-in-doc" accept=".pdf,.doc,.docx,.jpg,.jpeg,.png">
            <div class="dr-hint" id="dr-in-doc-status"></div>
        </div>`;
    $dr('dr-act-msg').className = 'dr-msg';
    $dr('dr-act-save').disabled = false;
    dr_step.documentUrl = '';
    $dr('dr-in-doc').addEventListener('change', e => { const f = e.target.files[0]; if (f) dr_uploadDoc(f); });
    if (kind === 'remit') dr_loadBankAccounts();
    $dr('dr-act-overlay').classList.add('open');
}

// Lazy-loaded once — cross-module call to Check Processing's own bank-accounts lookup (same
// precedent as this project's other cross-module calls, e.g. collections-page.php's own
// /api/collecting-officers/all), rather than duplicating a second bank-accounts endpoint here.
let dr_bankAccounts = null;
function dr_loadBankAccounts() {
    const sel = $dr('dr-in-bank');
    const fill = () => { sel.innerHTML = '<option value="">— Select Bank Account —</option>' + dr_bankAccounts.map(b => `<option value="${b.bank_account_id}">${dr_esc(b.bank_name)} — ${dr_esc(b.account_name)}</option>`).join(''); };
    if (dr_bankAccounts) { fill(); return; }
    const t = window.ew && window.ew.API_JWT_TOKEN;
    fetch('/api/check-processing/preparation/bank-accounts', { headers: t ? { 'X-Authorization': 'Bearer ' + t } : {} })
        .then(r => r.json())
        .then(function (json) { dr_bankAccounts = (json && json.data) ? json.data : []; fill(); })
        .catch(() => { sel.innerHTML = '<option value="">Could not load bank accounts</option>'; });
}

// Uploads straight to the shared /api/upload/file endpoint (same as Collections' deposit slip /
// Cross Access's supporting document) — the object-storage key it returns is what confirm()
// stores as receipt_document_url, not the file itself.
async function dr_uploadDoc(file) {
    const statusEl = $dr('dr-in-doc-status');
    statusEl.textContent = 'Uploading ' + file.name + '…';
    statusEl.style.color = '';
    const fd = new FormData();
    fd.append('file', file);
    const t = window.ew && window.ew.API_JWT_TOKEN;
    const res = await dr_json(await fetch('/api/upload/file', { method: 'POST', headers: t ? { 'X-Authorization': 'Bearer ' + t } : {}, body: fd }));
    if (!res.success) {
        statusEl.textContent = res.message || 'Upload failed.';
        statusEl.style.color = 'var(--red-txt, #B42318)';
        dr_step.documentUrl = '';
        return;
    }
    dr_step.documentUrl = res.link;
    statusEl.textContent = 'Attached: ' + file.name;
    statusEl.style.color = '';
}

async function dr_saveStep() {
    if (!dr_step) return;
    const { r, kind, documentUrl } = dr_step;
    if (!documentUrl) {
        $dr('dr-act-msg').className = 'dr-msg err';
        $dr('dr-act-msg').textContent = kind === 'remit'
            ? 'Attach the proof of remittance before remitting.'
            : 'Attach the agency\'s proof of payment before confirming.';
        return;
    }
    if (kind === 'remit' && !$dr('dr-in-bank').value) {
        $dr('dr-act-msg').className = 'dr-msg err';
        $dr('dr-act-msg').textContent = 'Select which bank account this was remitted from.';
        return;
    }
    const path = `deduction-remittance/${Number(r.payroll_remittance_id)}/${kind === 'remit' ? 'remit' : 'confirm'}`;
    const body = { receipt_no: $dr('dr-in-or').value.trim(), receipt_date: $dr('dr-in-ordate').value, receipt_document_url: documentUrl };
    if (kind === 'remit') body.bank_account_id = $dr('dr-in-bank').value;
    $dr('dr-act-save').disabled = true;
    try {
        const json = await dr_json(await dr_authFetch(path, { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(body) }));
        if (!json.success) throw new Error(json.message || 'Failed.');
        dr_close('dr-act-overlay');
        dr_load();
    } catch (e) {
        $dr('dr-act-msg').className = 'dr-msg err';
        $dr('dr-act-msg').textContent = e.message;
        $dr('dr-act-save').disabled = false;
    }
}

/* ── Boot ───────────────────────────────────────────────────── */
function dr_boot() {
    $dr('dr-f-month').innerHTML = '<option value="">All Months</option>' + DR_MONTHS.map((m, i) => `<option value="${i + 1}">${m}</option>`).join('');
    ['dr-f-year', 'dr-f-month', 'dr-f-status'].forEach(id => $dr(id).addEventListener('change', dr_load));
    $dr('dr-reset').addEventListener('click', () => { ['dr-f-year', 'dr-f-month', 'dr-f-status'].forEach(id => { $dr(id).value = ''; }); dr_load(); });
    $dr('dr-refresh').addEventListener('click', dr_load);
    $dr('dr-act-save').addEventListener('click', dr_saveStep);
    document.addEventListener('keydown', e => {
        if (e.key !== 'Escape') return;
        if ($dr('dr-act-overlay').classList.contains('open')) dr_close('dr-act-overlay');
    });
    dr_load();
}
if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', dr_boot);
else dr_boot();
</script>
<?php
// the BIR line's BIR 1601-C through the shared print preview (prp_open({ fiscal_yr, month }, { type: 'BIR1601C' }))
include_once __DIR__.'/readone/print-preview-readone.php';
?>
