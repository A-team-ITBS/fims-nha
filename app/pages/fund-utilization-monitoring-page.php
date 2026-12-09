<?php

namespace PHPMaker2024\FIMS;

/**
 * fund-utilization-monitoring-page.php — "Fund Utilization Monitoring" (menu: Monitoring → Fund Utilization Monitoring). Read-only.
 *
 * The register of every fund that has been registered, in three tabs — SARO · Trust Fund · NDRRMC — with how much of each has been used: its Funding Authority, the cash
 * released under it (NCA / OR), what has been Obligated by the RFAs / LAAs under it, what has been Disbursed, the Balance and the Utilization. The filters are Fiscal Year,
 * Region (where the fund has one), Program, Project and a search; the Project list narrows to the Program picked. Nothing is printed from this page (a SARO's Status of Funds
 * statement is printed from Registry → Status of Funds). On the SARO tab a click on a row (its ID is focusable too, Enter / Space, for the keyboard) opens that SARO's COMPOSITION in a modal, laid out like the client's
 * Status of Funds sheet — PAYEE · PARTICULARS · RFA/LAA # · OBLIGATED: the SARO and its total, the RFAs / LAAs obligated under it, the total obligated and the BALANCE (the SARO
 * less what has been obligated), in the Amount Unit picked (Million Pesos = the sheet). The Amount Unit filter (Pesos · Thousand Pesos · Million Pesos, Pesos by default) sets what the cards,
 * the table and that dialog show their amounts in; the figures themselves are always pesos. It is the statement the Status of Funds page shows (GET /fund_utilization/statement/{id}); the sheet's hidden NCA rows are left out.
 *
 * What the figures and the filters mean (and which funds are in the register — the approved ones: a SARO, a Trust Fund or an NDRRMC record that is still a draft or waiting for approval is not) is written up in app/services/FundUtilizationService.php. The page asks for the
 * register ONCE (GET /fund_utilization/list?with_options=1: every fund, its figures, and what the filters offer) and filters in the browser — Region needs the figures of every fund, which
 * are the slow part, so a filter never goes back to the server. Refresh asks again. NDRRMC has no Released / Obligated / Disbursed columns: an RFA / LAA cannot be charged to an NDRRMC
 * record, so there is nothing of it to monitor but its authority.
 *
 * The modal has a "Go to Report" button: it goes to Registry → Status of Funds (StatusOfFundPage?saro=<id>), which opens the printable Status of Funds statement of that same SARO
 * (status-of-fund-page.php, sof_openFromLink()). Only offered to a user who may open that page (the sidebar's own check).
 *
 *   /fund_utilization/list?with_options=1   (app/routes/fund_utilization.php)
 *   /fund_utilization/statement/{id}        the composition of the SARO clicked
 */
@session_start();
$_fu_api = Config('API.FIMS_URL');
$_fu_canReport = function_exists(__NAMESPACE__ . '\AllowListMenu') ? (bool) AllowListMenu('{FIMS}status-of-fund-page.php') : false;
?>

<link rel="stylesheet" href="/_shared/css/nha-fims.css?v=<?= @filemtime($_SERVER['DOCUMENT_ROOT'] . '/_shared/css/nha-fims.css') ?>" />

<style>
    /* ── Summary cards: grow with the amount instead of clipping it ── */
    #fu-root .nha-summary { display: flex; flex-wrap: wrap; gap: 14px; }
    #fu-root .nha-summary > .nha-sc { flex: 1 1 170px; min-width: 170px; }
    #fu-root .nha-sc-val { white-space: nowrap; font-size: 21px; }

    /* ── Tabs: the shared pill bar, with a count on each ── */
    #fu-root .nha-tabs { overflow-x: auto; }
    #fu-root .nha-tab { flex: 1 1 0; min-width: max-content; }
    #fu-root .nha-tab-cnt { background: var(--afims-primary-soft, #E6EBF6); color: var(--afims-heading, #000E3E); }
    #fu-root .nha-tab.active .nha-tab-cnt { background: rgba(255, 255, 255, .22); color: var(--afims-pure-white, #FFFFFF); }

    /* ── Table ── */
    #fu-root .fu-tbl { min-width: 1180px; }
    #fu-root .fu-tbl.fu-flat { min-width: 760px; }
    #fu-root .fu-tbl .fu-num { font-family: 'IBM Plex Mono', monospace; text-align: right; white-space: nowrap; }
    #fu-root .fu-amt { font-size: .85em; white-space: nowrap; }
    #fu-root .fu-neg { color: #B42318; }
    #fu-root .fu-ref { font-family: 'IBM Plex Mono', monospace; font-size: 13px; font-weight: 700; color: var(--afims-primary-text, #0035A9); white-space: nowrap; }
    #fu-root .fu-desc { display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; overflow: hidden; max-width: 300px; margin-top: 2px;
        font-size: 12px; white-space: normal; overflow-wrap: anywhere; color: var(--afims-text-muted, #62657E); }
    #fu-root .fu-tag { display: inline-flex; align-items: center; margin-left: 6px; padding: 1px 7px; border-radius: 20px; font-size: 10.5px; font-weight: 600; vertical-align: 1px;
        background: var(--afims-primary-soft, #E6EBF6); color: var(--afims-primary-text, #0035A9); }
    #fu-root .fu-two { max-width: 210px; white-space: normal; overflow-wrap: anywhere; }
    #fu-root .fu-two b { display: block; font-weight: 600; font-size: 12.5px; color: var(--afims-heading, #000E3E); }
    #fu-root .fu-two > span { display: block; font-size: 12px; color: var(--afims-text-muted, #62657E); }
    #fu-root .fu-more { font-size: 11px; font-weight: 600; color: var(--afims-text-muted, #62657E); }
    #fu-root .fu-dash { color: var(--afims-text-disabled, #A9AAB8); }
    #fu-root .fu-empty { text-align: center; color: var(--afims-text-disabled, #A9AAB8); padding: 32px; font-size: 13px; }
    #fu-root .fu-tbl tr.fu-total td { background: var(--afims-surface-subtle, #F4F7FA); font-weight: 700; border-top: 2px solid var(--afims-border, #E4ECF2); color: var(--afims-heading, #000E3E); }
    #fu-root .fu-foot { padding: 10px 16px; border-top: 1px solid var(--afims-border, #E4ECF2); font-size: 12px; line-height: 1.5; color: var(--afims-text-muted, #62657E); }

    /* utilization bar */
    #fu-root .fu-ub { display: flex; align-items: center; gap: 8px; min-width: 130px; }
    #fu-root .fu-bar { flex: 1; height: 7px; border-radius: 99px; background: #E7ECF4; overflow: hidden; }
    #fu-root .fu-bar span { display: block; height: 100%; border-radius: 99px; background: var(--afims-primary, #0035A9); }
    #fu-root .fu-ub em { font-style: normal; font-family: 'IBM Plex Mono', monospace; font-size: 11.5px; color: var(--afims-text-muted, #62657E); width: 46px; text-align: right; }

    /* a line under the filters that says what the tab is */
    #fu-root .fu-info { margin: 0 0 14px; padding: 10px 14px; border-radius: 10px; border: 1px solid var(--afims-border, #E4ECF2); background: var(--afims-surface, #FFFFFF);
        font-size: 12.5px; line-height: 1.55; color: var(--afims-text-muted, #62657E); }
    #fu-root .fu-info strong { color: var(--afims-heading, #000E3E); }

    /* ── A SARO row is clickable: it opens that SARO's Status of Funds (its ID is a focusable span, for the keyboard — the ID looks exactly as it did before) ── */
    #fu-root .fu-tbl tr.fu-row-click { cursor: pointer; }
    #fu-root .fu-tbl tr.fu-row-click:hover td { background: var(--afims-surface-subtle, #F4F7FA); }
    #fu-root .fu-link:focus-visible { outline: 2px solid var(--afims-primary, #0035A9); outline-offset: 2px; border-radius: 3px; }

    /* ── The Status of Funds of one SARO (modal): the rows of the client's sheet, in the app's table design ── */
    #fu-root .fu-st-body { padding: 0; background: var(--afims-surface, #FFFFFF); }
    #fu-root .fu-st-msg { padding: 60px 20px; text-align: center; font-size: 13px; color: var(--afims-text-muted, #62657E); }
    #fu-root .fu-st-msg.err { color: #B42318; }
    #fu-root .fu-st { width: 100%; table-layout: fixed; min-width: 860px; }   /* wide enough for ₱ 1,234,567,890.12 in the OBLIGATED column (Pesos) */
    #fu-root .fu-st td { vertical-align: top; }
    #fu-root .fu-st .fu-num { text-align: right; white-space: nowrap; vertical-align: bottom; }
    /* the amount itself is a span: custom.js forces the sans font and size on every td (!important), so the mono has to be set one level down */
    #fu-root .fu-st .fu-mn { font-family: 'IBM Plex Mono', monospace; font-size: 13px; font-variant-numeric: tabular-nums; }
    #fu-root .fu-st .fu-num i { visibility: hidden; font-style: normal; }   /* the room an Excel number leaves for a closing bracket, so the decimals line up */
    #fu-root .fu-st .fu-st-kind { margin: 0 2px 0 0; }
    #fu-root .fu-st-dt { margin-left: 2px; font-size: 12px; font-weight: 600; color: var(--afims-text-muted, #62657E); }
    #fu-root .fu-st tr.fu-st-src td:first-child { font-weight: 600; }
    #fu-root .fu-st tr.fu-st-src .fu-num { font-weight: 700; }
    #fu-root .fu-st tr.fu-st-tot td { background: var(--afims-surface-subtle, #F4F7FA); font-weight: 700; border-top: 2px solid var(--afims-border, #E4ECF2); color: var(--afims-heading, #000E3E); }
    #fu-root .fu-st tr.fu-st-tot td:first-child { text-align: right; padding-right: 18px; letter-spacing: .04em; font-size: 12.5px; }
    #fu-root .fu-st tr.fu-st-sec td { background: var(--afims-primary-soft, #E6EBF6); color: var(--afims-primary-text, #0035A9); padding-top: 7px; padding-bottom: 7px;
        font-size: 11.5px; font-weight: 700; letter-spacing: .08em; text-transform: uppercase; }
    #fu-root .fu-st tr.fu-st-bal td { background: var(--afims-heading-fill, #000E3E); color: #fff; font-weight: 700; border-top: 0; }
    #fu-root .fu-st tr.fu-st-bal td:first-child { text-align: right; padding-right: 18px; letter-spacing: .3em; }
    #fu-root .fu-st tr.fu-st-bal .fu-neg { color: #FFB4AB; }
    #fu-root .fu-st-who { font-weight: 600; color: var(--afims-heading, #000E3E); overflow-wrap: anywhere; }
    #fu-root .fu-st-part { font-size: 13px; line-height: 1.5; overflow-wrap: anywhere; }
    #fu-root .fu-st td.fu-st-rfa { text-align: center; vertical-align: bottom; }   /* the RFA / LAA # and the amount sit at the foot of a tall row, as in the sheet */
    #fu-root .fu-st tr.fu-st-ob:hover td { background: var(--afims-surface-subtle, #F4F7FA); }
</style>

<div id="fu-root" class="nha-root">

    <!-- ── HEADER ─────────────────────────────────────────── -->
    <div class="app-page-header no-print">
        <div class="app-page-header-icon">
            <svg width="22" height="22" fill="none" viewBox="0 0 24 24" stroke="#fff" stroke-width="1.8">
                <path stroke-linecap="round" stroke-linejoin="round" d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z"/>
            </svg>
        </div>
        <div>
            <h1 class="app-page-title">Fund Utilization Monitoring</h1>
            <p class="app-page-subtitle">SARO · Trust Fund · NDRRMC — how much of each registered fund has been used</p>
        </div>
        <div class="app-page-header-actions">
            <button id="fu-refresh" type="button" class="nha-btn-hdr" title="Refresh">
                <svg viewBox="0 0 24 24" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/></svg>
                Refresh
            </button>
            <span class="nha-hdr-upd" id="fu-updated">—</span>
        </div>
    </div>

    <div id="fu-error" class="nha-error" style="display:none;">
        <svg fill="none" viewBox="0 0 24 24" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/></svg>
        <span id="fu-error-msg">Failed to load data. Please refresh.</span>
    </div>

    <!-- ── TABS: the kind of fund ── -->
    <div class="nha-tabs no-print" id="fu-tabs" role="tablist" aria-label="Kind of fund">
        <button type="button" class="nha-tab active" role="tab" aria-selected="true" data-tab="SARO">SARO <span class="nha-tab-cnt" id="fu-cnt-SARO"></span></button>
        <button type="button" class="nha-tab" role="tab" aria-selected="false" data-tab="TRUST">Trust Fund <span class="nha-tab-cnt" id="fu-cnt-TRUST"></span></button>
        <button type="button" class="nha-tab" role="tab" aria-selected="false" data-tab="NDRRMC">NDRRMC <span class="nha-tab-cnt" id="fu-cnt-NDRRMC"></span></button>
    </div>

    <!-- ── FILTERS ────────────────────────────────────────── -->
    <div class="nha-filters no-print">
        <div class="nha-filter-row">
            <div class="nha-filter-group nha-filter-group-md">
                <label class="nha-filter-label" for="fu-year">Fiscal Year</label>
                <select id="fu-year" class="nha-filter-select"><option value="">All fiscal years</option></select>
            </div>
            <div class="nha-filter-group nha-filter-group-lg">
                <label class="nha-filter-label" for="fu-region">Region</label>
                <select id="fu-region" class="nha-filter-select"><option value="">All Regions</option></select>
            </div>
            <div class="nha-filter-group nha-filter-group-lg">
                <label class="nha-filter-label" for="fu-program">Program</label>
                <select id="fu-program" class="nha-filter-select"><option value="">All Programs</option></select>
            </div>
            <div class="nha-filter-group nha-filter-group-lg">
                <label class="nha-filter-label" for="fu-project">Project</label>
                <select id="fu-project" class="nha-filter-select"><option value="">All Projects</option></select>
            </div>
        </div>
        <div class="nha-filter-row">
            <div class="nha-filter-group nha-filter-group-search">
                <label class="nha-filter-label" for="fu-search">Search</label>
                <div class="nha-filter-search-wrap">
                    <svg class="nha-filter-search-icon" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>
                    <input type="text" id="fu-search" class="nha-filter-input" placeholder="Reference no., description, program or project…" autocomplete="off">
                    <button class="nha-filter-clear-btn" id="fu-search-clear" hidden type="button">×</button>
                </div>
            </div>
            <div class="nha-filter-group nha-filter-group-md">
                <label class="nha-filter-label" for="fu-unit">Amount Unit</label>
                <select id="fu-unit" class="nha-filter-select" title="The unit the amounts are shown in — the cards, the table and the Status of Funds"></select>   <!-- options: FU_UNITS (fu_bind) -->
            </div>
            <div class="nha-filter-group nha-filter-group-sm">
                <label class="nha-filter-label" for="fu-limit">Per Page</label>
                <select id="fu-limit" class="nha-filter-select">
                    <option value="10">10 / page</option>
                    <option value="25">25 / page</option>
                    <option value="50">50 / page</option>
                    <option value="100">100 / page</option>
                </select>
            </div>
            <div class="nha-filter-group nha-filter-group-actions">
                <button id="fu-reset" type="button" class="nha-btn nha-btn-ghost nha-btn-sm">Reset</button>
            </div>
        </div>
    </div>

    <!-- ── SUMMARY CARDS of the tab that is open, for the funds the filters leave (fu_renderCards) ── -->
    <div class="nha-summary" id="fu-cards"></div>

    <!-- ── what the tab is (fu_renderInfo) ── -->
    <div class="fu-info no-print" id="fu-info" style="display:none;"></div>

    <!-- ── TABLE: the columns follow the tab (fu_renderHead) ── -->
    <div class="nha-table-wrap">
        <div class="nha-tbl-scroll">
            <table class="nha-tbl fu-tbl" id="fu-tbl">
                <thead id="fu-thead"></thead>
                <tbody id="fu-tbody"><tr><td colspan="10"><div class="nha-loader"><div class="nha-spinner-sm"></div> Loading…</div></td></tr></tbody>
            </table>
        </div>
        <div class="fu-foot" id="fu-foot"></div>
        <div class="nha-pag-wrap no-print">
            <span class="nha-pag-info">Showing <strong><span id="fu-from">0</span>–<span id="fu-to">0</span></strong> of <strong><span id="fu-total">0</span></strong> funds</span>
            <div id="fu-pagination" class="nha-pag-btns"></div>
        </div>
    </div>

    <!-- ══════════════ STATUS OF FUNDS of the SARO clicked (fu_openStatement) ══════════════
         Just the table, in the layout of the client's Status of Funds sheet: the SARO and its total, the Obligations (one row per RFA / LAA), the Total and the BALANCE.
         The amounts follow the Amount Unit filter (Million Pesos is the sheet's). -->
    <div id="fu-st-ov" class="nha-overlay no-print">
        <div class="nha-modal u-modal-xl" role="dialog" aria-modal="true" aria-labelledby="fu-st-title">
            <div class="nha-modal-hdr">
                <h3 class="nha-modal-title" id="fu-st-title">Status of Funds</h3>
                <div style="display:flex;gap:8px;align-items:center;margin-left:auto;">
                    <?php if ($_fu_canReport) { ?>
                    <button type="button" class="nha-btn nha-btn-ghost nha-btn-sm" id="fu-st-goto" title="Open this SARO's printable Status of Funds report in Registry → Status of Funds">Go to Report</button>
                    <?php } ?>
                    <button type="button" class="nha-modal-close" id="fu-st-close" aria-label="Close">&times;</button>
                </div>
            </div>
            <div class="nha-modal-body fu-st-body" id="fu-st-body">
                <div class="fu-st-msg" id="fu-st-msg">Loading…</div>
                <div id="fu-st-wrap" hidden>
                    <div class="nha-tbl-scroll">
                        <table class="nha-tbl fu-st">
                            <colgroup><col style="width:22%"><col style="width:40%"><col style="width:20%"><col style="width:18%"></colgroup>
                            <thead><tr><th>PAYEE</th><th>PARTICULARS</th><th style="text-align:center;">RFA/LAA #</th><th style="text-align:right;">OBLIGATED</th></tr></thead>
                            <tbody id="fu-st-tbody"></tbody>
                        </table>
                    </div>
                    <div class="fu-foot" id="fu-st-foot"></div>
                </div>
            </div>
        </div>
    </div>

</div><!-- /#fu-root -->

<script>
/* ═══════════════════════════════════════════════════════════════
   FUND UTILIZATION MONITORING   prefix: fu_
   Monitoring → Fund Utilization Monitoring | read-only | API-driven
═══════════════════════════════════════════════════════════════ */

const FU_API = <?= json_encode($_fu_api) ?>;
const FU_U = {
    report: id => 'StatusOfFundPage?saro=' + encodeURIComponent(id),   // Registry → Status of Funds, which opens the statement of that SARO (a relative address, like the other pages' links)
    list:  FU_API + '/fund_utilization/list?with_options=1',
    stmt:  id => FU_API + '/fund_utilization/statement/' + encodeURIComponent(id),
};

// The three tabs. `released`: what the cash released under the fund is called ('' = the kind has none). `obligations`: whether an RFA / LAA can be charged to it.
const FU_KINDS = {
    SARO:   { label: 'SARO',       released: 'NCA Released', obligations: true,  info: 'The <strong>approved SAROs</strong> of the SARO Registry. <strong>Funding Authority</strong> = the SARO\'s amount plus its approved Fund Adjustments · <strong>NCA Released</strong> = the NCAs released under it · <strong>Obligated</strong> = what the RFAs / LAAs under it have drawn · <strong>Disbursed</strong> = what the released vouchers have paid · <strong>Balance</strong> = authority less obligated · <strong>Utilization</strong> = obligated ÷ authority. <strong>Click a SARO</strong> (its row) to see what it is made of — its Status of Funds.' },
    TRUST:  { label: 'Trust Fund', released: 'OR Received',  obligations: true,  info: 'The <strong>approved Trust Funds</strong>. <strong>Funding Authority</strong> = the Trust Fund\'s amount · <strong>OR Received</strong> = the Official Receipts under it · <strong>Obligated</strong> = what the RFAs / LAAs charged to it have drawn · <strong>Disbursed</strong> = what the released vouchers have paid · <strong>Balance</strong> = authority less obligated · <strong>Utilization</strong> = obligated ÷ authority.' },
    NDRRMC: { label: 'NDRRMC',     released: '',             obligations: false, info: 'The <strong>approved NDRRMC</strong> records. An RFA / LAA cannot be charged to an NDRRMC record, so there is nothing of it obligated or disbursed — only its <strong>Funding Authority</strong> is monitored here.' },
};

const $fu = id => document.getElementById(id);
const fu_esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));

/* ── State ──────────────────────────────────────────────────── */
const fu = {
    rows: [],                 // every fund of the register (GET /fund_utilization/list), each with `_hay` for the search
    options: { fiscal_years: [], regions: [], programs: [], projects: [] },
    tab: 'SARO',
    f: { year: '', region: '', program: '', project: '', search: '' },
    unit: 'P',                // the Amount Unit (FU_UNITS): what the amounts are shown in
    page: 1,
    limit: 10,
    loaded: false,
    seq: 0,                   // bumped per load so a stale response never overwrites a newer one
    st: { seq: 0, opener: null, id: null },   // the Status of Funds modal: seq is bumped by every open and by closing; opener = the SARO link to give the focus back to; id = the SARO it shows
};

/* ── API helpers ────────────────────────────────────────────── */
async function fu_api(url, opts = {}) {
    const res = await fetch(url, {
        credentials: 'same-origin',
        ...opts,
        headers: { 'Content-Type': 'application/json', ...(opts.headers || {}) },
    });
    let json = null;
    try { json = await res.json(); } catch (_) { /* not JSON */ }
    if (!res.ok || !json || json.success === false) {
        throw new Error((json && (json.message || json.error)) || ('HTTP ' + res.status));
    }
    return json;
}

function fu_showError(msg) { $fu('fu-error').style.display = 'flex'; $fu('fu-error-msg').textContent = msg; }
function fu_hideError() { $fu('fu-error').style.display = 'none'; }
function fu_setUpdated() { $fu('fu-updated').textContent = 'Updated: ' + new Date().toLocaleTimeString('en-PH', { hour: '2-digit', minute: '2-digit' }); }

/* ── Formatting ─────────────────────────────────────────────── */
const fu_dash = '<span class="fu-dash">—</span>';
// The Amount Unit filter: the figures are always pesos, only what is shown is divided (the cards, the table and the Status of Funds). Millions has 3 decimals, as the client's Status of Funds sheet.
const FU_UNITS = {
    P: { label: 'Pesos',          short: '₱',   suffix: '',  div: 1,   dec: 2, words: 'pesos' },
    K: { label: 'Thousand Pesos', short: '₱K', suffix: 'K', div: 1e3, dec: 2, words: 'thousand pesos' },
    M: { label: 'Million Pesos',  short: '₱M', suffix: 'M', div: 1e6, dec: 3, words: 'million pesos' },
};
const fu_u = () => FU_UNITS[fu.unit] || FU_UNITS.P;
const fu_fmt = (v, u) => ((parseFloat(v) || 0) / u.div).toLocaleString('en-PH', { minimumFractionDigits: u.dec, maximumFractionDigits: u.dec });
const fu_n = v => fu_fmt(v, fu_u());
const fu_peso = v => '₱ ' + fu_n(v);                          // in the unit picked (a table cell: the column header says which)
const fu_pesoCard = v => fu_peso(v) + fu_u().suffix;          // '₱ 79.571M' — a card has no header
const fu_pesoExact = v => '₱ ' + fu_fmt(v, FU_UNITS.P);       // always the exact pesos: tooltips
const fu_amtCell = v => (v === null || v === undefined) ? fu_dash : `<span class="fu-amt${v < 0 ? ' fu-neg' : ''}">${fu_esc(fu_peso(v))}</span>`;
const fu_pct = v => (v === null || v === undefined) ? null : (Math.round(v * 10) / 10).toFixed(1) + '%';
const fu_clip = (s, n) => { s = String(s ?? ''); return s.length > n ? s.slice(0, n - 1) + '…' : s; };

// Utilization bar: the bar and the percentage. Null = nothing to measure it against.
function fu_util(p) {
    if (p === null || p === undefined) return fu_dash;
    const w = Math.max(0, Math.min(100, p));
    return `<div class="fu-ub" title="Obligated ÷ Funding Authority"><div class="fu-bar"><span style="width:${w}%"></span></div><em>${fu_esc(fu_pct(p))}</em></div>`;
}

// "Alpha Project +2" — the first of a fund's programs / projects / regions, and how many more it has (all of them in the tooltip)
function fu_first(list) {
    if (!list.length) return null;
    return { text: list[0], more: list.length - 1, all: list.join('\n') };
}
const fu_moreTag = (n) => n > 0 ? ` <span class="fu-more">+${n}</span>` : '';

/* ── The filters, in the browser ────────────────────────────── */
// Same rules as FundUtilizationService::fetchList(): a fund is found under every program / project / region it is tied to.
function fu_match(r) {
    const f = fu.f;
    if (f.year && String(r.fiscal_year) !== f.year) return false;
    if (f.region && !r.regions.some(x => x.id === f.region)) return false;
    if (f.program && !r.programs.some(x => x.code === f.program)) return false;
    if (f.project && !r.projects.some(x => x.code === f.project)) return false;
    if (f.search && !r._hay.includes(f.search.toLowerCase())) return false;
    return true;
}
const fu_filtered = () => fu.rows.filter(fu_match);
const fu_tabRows = () => fu_filtered().filter(r => r.kind === fu.tab);

/* ── Filter options ─────────────────────────────────────────── */
function fu_fillSelect(id, allLabel, items, keep) {
    const el = $fu(id);
    el.innerHTML = `<option value="">${fu_esc(allLabel)}</option>` + items.map(([v, t]) => `<option value="${fu_esc(v)}">${fu_esc(t)}</option>`).join('');
    el.value = items.some(([v]) => String(v) === String(keep)) ? keep : '';
    return el.value;
}

function fu_fillOptions() {
    const o = fu.options;
    fu.f.year = fu_fillSelect('fu-year', 'All fiscal years', o.fiscal_years.map(y => [String(y), 'FY ' + y]), fu.f.year);
    fu.f.region = fu_fillSelect('fu-region', 'All Regions', o.regions.map(r => [r.region_id, r.region_name]), fu.f.region);
    fu.f.program = fu_fillSelect('fu-program', 'All Programs', o.programs.map(p => [p.program_code, p.program_name]), fu.f.program);
    fu_fillProjects();
}

// The Project list narrows to the Program picked; a Project that is not in it any more is let go
function fu_fillProjects() {
    const list = fu.options.projects.filter(p => !fu.f.program || p.program_code === fu.f.program);
    fu.f.project = fu_fillSelect('fu-project', 'All Projects', list.map(p => [p.project_code, p.project_name]), fu.f.project);
}

/* ── Summary cards ──────────────────────────────────────────── */
function fu_card(cls, label, value, sub, exact) {
    return `<div class="nha-sc ${cls}"><div class="nha-sc-top"><div><div class="nha-sc-label">${fu_esc(label)}</div><div class="nha-sc-val" title="${fu_esc(exact ?? value)}">${fu_esc(value)}</div></div></div><p class="nha-kpi-sub">${sub}</p></div>`;
}

function fu_totals(rows) {
    const t = { n: rows.length, authority: 0, released: 0, obligated: 0, disbursed: 0 };
    for (const r of rows) { t.authority += r.authority; t.released += r.released; t.obligated += r.obligated; t.disbursed += r.disbursed; }
    t.balance = t.authority - t.obligated;
    t.utilization = t.authority > 0 ? t.obligated / t.authority * 100 : null;
    return t;
}

function fu_renderCards() {
    const k = FU_KINDS[fu.tab];
    const rows = fu_tabRows();
    if (!fu.loaded) { $fu('fu-cards').innerHTML = ''; return; }
    const t = fu_totals(rows);
    const fy = fu.f.year ? 'FY ' + fu.f.year : 'All fiscal years';
    let html = fu_card('nha-sc-navy', k.label + (t.n === 1 ? ' fund' : ' funds'), t.n.toLocaleString(), fu_esc(fy)) +
               fu_card('nha-sc-blue', 'Funding Authority', fu_pesoCard(t.authority), 'Amount plus approved Fund Adjustments', fu_pesoExact(t.authority));
    if (k.obligations) {
        html += fu_card('nha-sc-green', k.released, fu_pesoCard(t.released), t.authority > 0 ? `<strong>${fu_esc(fu_pct(t.released / t.authority * 100))}</strong> of the authority` : '&nbsp;', fu_pesoExact(t.released)) +
                fu_card('nha-sc-amber', 'Obligated', fu_pesoCard(t.obligated), t.utilization === null ? 'Nothing to measure against yet' : `<strong>${fu_esc(fu_pct(t.utilization))}</strong> utilized`, fu_pesoExact(t.obligated)) +
                fu_card('nha-sc-purple', 'Disbursed', fu_pesoCard(t.disbursed), 'Released vouchers', fu_pesoExact(t.disbursed)) +
                fu_card('nha-sc-navy', 'Balance', fu_pesoCard(t.balance), 'Authority less obligated', fu_pesoExact(t.balance));
    }
    $fu('fu-cards').innerHTML = html;
}

function fu_renderInfo() {
    const el = $fu('fu-info');
    el.innerHTML = FU_KINDS[fu.tab].info;
    el.style.display = fu.loaded ? '' : 'none';
}

function fu_renderTabs() {
    const counts = { SARO: 0, TRUST: 0, NDRRMC: 0 };
    if (fu.loaded) for (const r of fu_filtered()) counts[r.kind]++;
    for (const key of Object.keys(FU_KINDS)) {
        $fu('fu-cnt-' + key).textContent = fu.loaded ? counts[key].toLocaleString() : '';
        const btn = document.querySelector(`#fu-tabs .nha-tab[data-tab="${key}"]`);
        const on = key === fu.tab;
        btn.classList.toggle('active', on);
        btn.setAttribute('aria-selected', on ? 'true' : 'false');
    }
}

/* ── The table ──────────────────────────────────────────────── */
function fu_cols() {
    const k = FU_KINDS[fu.tab], u = fu_u();
    const cols = [
        { h: k.label === 'SARO' ? 'SARO ID' : (k.label === 'Trust Fund' ? 'Trust Fund No.' : 'NDRRMC ID'), w: 'min-width:210px;' },
        { h: 'Fiscal Year' },
        { h: 'Program / Project', w: 'min-width:190px;' },
        { h: 'Region', w: 'min-width:130px;' },
        { h: `Authority (${u.short})`, r: true, title: 'Funding Authority' },
    ];
    if (k.obligations) {
        cols.push({ h: `${k.released} (${u.short})`, r: true }, { h: `Obligated (${u.short})`, r: true }, { h: `Disbursed (${u.short})`, r: true }, { h: `Balance (${u.short})`, r: true }, { h: 'Utilization' });
    }
    return cols;
}

function fu_renderHead() {
    const cols = fu_cols();
    $fu('fu-tbl').classList.toggle('fu-flat', !FU_KINDS[fu.tab].obligations);
    $fu('fu-thead').innerHTML = '<tr>' + cols.map(c => `<th${c.r ? ' style="text-align:right;"' : (c.w ? ` style="${c.w}"` : '')}${c.title ? ` title="${fu_esc(c.title)}"` : ''}>${fu_esc(c.h)}</th>`).join('') + '</tr>';
    return cols.length;
}

function fu_programProject(r) {
    const pg = fu_first(r.programs.map(x => x.name)), pj = fu_first(r.projects.map(x => x.name));
    if (!pg && !pj) return fu_dash;
    return `<div class="fu-two" title="${fu_esc([pg && 'Program: ' + r.programs.map(x => x.name).join(', '), pj && 'Project: ' + r.projects.map(x => x.name).join(', ')].filter(Boolean).join('\n'))}">`
        + (pg ? `<b>${fu_esc(pg.text)}${fu_moreTag(pg.more)}</b>` : '')
        + (pj ? `<span>${fu_esc(pj.text)}${fu_moreTag(pj.more)}</span>` : '')
        + '</div>';
}

function fu_regionCell(r) {
    const rg = fu_first(r.regions.map(x => x.name));
    return rg ? `<div class="fu-two" title="${fu_esc(rg.all)}"><b>${fu_esc(rg.text)}${fu_moreTag(rg.more)}</b></div>` : fu_dash;
}

function fu_rowHtml(r) {
    const k = FU_KINDS[r.kind];
    const adj = Math.abs(r.adjustments) >= 0.005
        ? `<span class="fu-tag" title="Funding Authority includes approved Fund Adjustments of ${fu_esc((r.adjustments > 0 ? '+' : '−') + fu_pesoExact(Math.abs(r.adjustments)))} (amount ${fu_esc(fu_pesoExact(r.base_amount))})">Adjusted</span>` : '';
    // a SARO row opens its Status of Funds (the click is caught on the row, see fu_bind). Its ID stays the plain text it always was — a focusable span that says it is a button, so the
    // keyboard can open it too (Enter / Space, see fu_bind). NOT a <button>: custom.css turns every <button> inside a table cell into a tinted rounded icon button (the "pill").
    const refText = fu_esc(r.reference || '#' + r.id);
    const ref = r.kind === 'SARO'
        ? `<span class="fu-ref fu-link" role="button" tabindex="0" title="Show the Status of Funds of this SARO">${refText}</span>`
        : `<span class="fu-ref">${refText}</span>`;
    let html = `<tr${r.kind === 'SARO' ? ` class="fu-row-click" data-id="${fu_esc(r.id)}"` : ''}>
        <td>${ref}${adj}${r.description ? `<div class="fu-desc" title="${fu_esc(r.description)}">${fu_esc(r.description)}</div>` : ''}</td>
        <td>${r.fiscal_year ? fu_esc(r.fiscal_year) : fu_dash}</td>
        <td>${fu_programProject(r)}</td>
        <td>${fu_regionCell(r)}</td>
        <td class="fu-num">${fu_amtCell(r.authority)}</td>`;
    if (k.obligations) {
        html += `<td class="fu-num">${fu_amtCell(r.released)}</td>
        <td class="fu-num">${fu_amtCell(r.obligated)}</td>
        <td class="fu-num">${fu_amtCell(r.disbursed)}</td>
        <td class="fu-num">${fu_amtCell(r.balance)}</td>
        <td>${fu_util(r.utilization)}</td>`;
    }
    return html + '</tr>';
}

function fu_totalRowHtml(rows) {
    const k = FU_KINDS[fu.tab], t = fu_totals(rows);
    let html = `<tr class="fu-total"><td colspan="4">TOTAL · ${t.n.toLocaleString()} fund${t.n === 1 ? '' : 's'}${t.n > fu.limit ? ' (all pages)' : ''}</td><td class="fu-num">${fu_amtCell(t.authority)}</td>`;
    if (k.obligations) {
        html += `<td class="fu-num">${fu_amtCell(t.released)}</td><td class="fu-num">${fu_amtCell(t.obligated)}</td><td class="fu-num">${fu_amtCell(t.disbursed)}</td><td class="fu-num">${fu_amtCell(t.balance)}</td><td>${fu_util(t.utilization)}</td>`;
    }
    return html + '</tr>';
}

function fu_renderTable() {
    const span = fu_renderHead();
    const body = $fu('fu-tbody');
    if (!fu.loaded) {
        body.innerHTML = `<tr><td colspan="${span}"><div class="nha-loader"><div class="nha-spinner-sm"></div> Loading…</div></td></tr>`;
        fu_renderPager(0);
        return;
    }
    const rows = fu_tabRows();
    const pages = Math.max(1, Math.ceil(rows.length / fu.limit));
    if (fu.page > pages) fu.page = pages;
    if (!rows.length) {
        const any = fu.rows.some(r => r.kind === fu.tab);
        body.innerHTML = `<tr><td colspan="${span}" class="fu-empty">${any ? 'No ' + fu_esc(FU_KINDS[fu.tab].label) + ' fund matches the filters.' : 'No ' + fu_esc(FU_KINDS[fu.tab].label) + ' fund has been registered yet.'}</td></tr>`;
        $fu('fu-foot').textContent = '';
        fu_renderPager(0);
        return;
    }
    const slice = rows.slice((fu.page - 1) * fu.limit, fu.page * fu.limit);
    body.innerHTML = slice.map(fu_rowHtml).join('') + fu_totalRowHtml(rows);
    $fu('fu-foot').textContent = `Amounts in ${fu_u().words} (${fu_u().short})`;
    fu_renderPager(rows.length);
}

function fu_renderPager(total) {
    const last = Math.max(1, Math.ceil(total / fu.limit));
    $fu('fu-from').textContent = total ? (fu.page - 1) * fu.limit + 1 : 0;
    $fu('fu-to').textContent = Math.min(fu.page * fu.limit, total);
    $fu('fu-total').textContent = total.toLocaleString();
    const box = $fu('fu-pagination');
    if (last <= 1) { box.innerHTML = ''; return; }
    const nums = [...new Set([1, last, fu.page - 1, fu.page, fu.page + 1].filter(p => p >= 1 && p <= last))].sort((a, b) => a - b);
    let html = `<button type="button" class="nha-pag-btn${fu.page <= 1 ? ' disabled' : ''}" onclick="fu_goTo(${fu.page - 1})" aria-label="Previous page">‹</button>`;
    nums.forEach((p, i) => {
        if (i > 0 && p - nums[i - 1] > 1) html += '<span class="nha-pag-ellipsis">…</span>';
        html += `<button type="button" class="nha-pag-btn${p === fu.page ? ' active' : ''}" onclick="fu_goTo(${p})">${p}</button>`;
    });
    html += `<button type="button" class="nha-pag-btn${fu.page >= last ? ' disabled' : ''}" onclick="fu_goTo(${fu.page + 1})" aria-label="Next page">›</button>`;
    box.innerHTML = html;
}

function fu_goTo(p) {
    const last = Math.max(1, Math.ceil(fu_tabRows().length / fu.limit));
    if (p < 1 || p > last) return;
    fu.page = p;
    fu_renderTable();
}

function fu_render() {
    fu_renderTabs();
    fu_renderCards();
    fu_renderInfo();
    fu_renderTable();
}

/* ── Status of Funds of one SARO (modal) ────────────────────── */
// Clicking a SARO row shows what it is made of, in the layout of the client's Status of Funds sheet: the SARO and its total, the Obligations (one row per RFA / LAA under it),
// the Total and the BALANCE. The statement is GET /fund_utilization/statement/{id} — the lookups the row's own figures were worked out with, so the two always agree. The sheet
// is in million pesos, this is in the Amount Unit picked (fu.unit); its NCA rows are hidden in the sheet and are not listed. fu.st.seq is bumped by every open and by closing, so a late answer is dropped.
const FU_MONTHS = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];

// an amount of the Status of Funds in the Amount Unit picked (millions = the sheet, 3 decimals); a negative in red brackets. A positive keeps the room of a closing bracket (the hidden ")")
// so the decimals line up with the bracketed ones. What rounds to zero is not a negative.
function fu_m(v) {
    const u = fu_u();
    const m = (parseFloat(v) || 0) / u.div;
    const t = Math.abs(m).toLocaleString('en-PH', { minimumFractionDigits: u.dec, maximumFractionDigits: u.dec });
    return m <= -0.5 * Math.pow(10, -u.dec) ? `<span class="fu-neg">(${t})</span>` : `${t}<i>)</i>`;
}

// "Jul 27, 2017" from a 'YYYY-MM-DD…' date ('' when there is none); read by hand so the time zone cannot move the day
function fu_stDate(s) {
    const m = /^(\d{4})-(\d{2})-(\d{2})/.exec(String(s ?? ''));
    return m && FU_MONTHS[+m[2] - 1] ? `${FU_MONTHS[+m[2] - 1]} ${+m[3]}, ${m[1]}` : '';
}

function fu_stMsg(text, isErr) {
    const el = $fu('fu-st-msg');
    el.hidden = !text;
    el.textContent = text || '';
    el.classList.toggle('err', !!isErr);
    $fu('fu-st-wrap').hidden = !!text;
}

// the rows of the table, from GET /fund_utilization/statement/{id}'s `data`
function fu_stRows(d) {
    const s = d.saro || {}, t = d.totals || {}, obs = d.obligations || [];
    const dt = fu_stDate(s.date);
    const adj = Math.abs(s.adjustments || 0) >= 0.005
        ? `<span class="fu-tag" title="Includes approved Fund Adjustments of ${fu_esc((s.adjustments > 0 ? '+' : '−') + fu_pesoExact(Math.abs(s.adjustments)))} (amount ${fu_esc(fu_pesoExact(s.base_amount))})">Adjusted</span>` : '';
    const amount = v => `<td class="fu-num"><span class="fu-mn">${fu_m(v)}</span></td>`;
    const total = (label, v, cls) => `<tr class="${cls}"><td colspan="3">${label}</td>${amount(v)}</tr>`;
    return `<tr class="fu-st-src"><td colspan="3"><span class="fu-tag fu-st-kind">SARO</span> NO. <span class="fu-ref">${fu_esc(s.reference || '#' + s.id)}</span>${dt ? ` <span class="fu-st-dt">dtd. ${fu_esc(dt)}</span>` : ''}${adj ? ' ' + adj : ''}</td>${amount(s.amount)}</tr>`
        + total('TOTAL SARO', t.saro, 'fu-st-tot')
        + '<tr class="fu-st-sec"><td colspan="4">Obligations:</td></tr>'
        + (obs.length
            ? obs.map(o => `<tr class="fu-st-ob"><td class="fu-st-who">${o.payee ? fu_esc(o.payee) : fu_dash}</td><td class="fu-st-part">${o.particulars ? fu_esc(o.particulars) : fu_dash}</td>`
                + `<td class="fu-st-rfa">${o.number ? `<span class="fu-ref">${fu_esc(o.number)}</span>` : fu_dash}</td>${amount(o.obligated)}</tr>`).join('')
            : `<tr><td colspan="4" class="fu-empty">${fu_esc(d.note || 'No RFA / LAA is obligated under this SARO yet.')}</td></tr>`)
        + total('TOTAL', t.obligated, 'fu-st-tot')
        + total('BALANCE', t.balance_obligated, 'fu-st-bal');
}

// What is under the table: the unit, and (when there are rows) how the RFAs / LAAs were found — a connected one is the SARO's own, the rest are matched (see `basis`)
function fu_stFoot(d) {
    const obs = d.obligations || [];
    const conn = obs.filter(o => o.connected).length;
    return `Amounts in ${fu_u().words}.` + (obs.length && d.basis ? ` ${d.basis}: ${obs.length} listed${conn ? ` (${conn} connected to this SARO)` : ''}.` : '');
}

async function fu_openStatement(id, opener) {
    const st = fu.st, my = ++st.seq;
    st.opener = opener || null;
    st.id = id;
    const row = fu.rows.find(r => String(r.id) === String(id));
    $fu('fu-st-title').textContent = 'Status of Funds' + (row ? ' — ' + (row.reference || '#' + row.id) : '');
    fu_stMsg('Loading the statement…');
    $fu('fu-st-ov').classList.add('open');
    $fu('fu-st-body').scrollTop = 0;
    $fu('fu-st-close').focus();
    try {
        const json = await fu_api(FU_U.stmt(id));
        if (my !== st.seq) return;
        const d = json.data || {};
        $fu('fu-st-tbody').innerHTML = fu_stRows(d);
        $fu('fu-st-foot').textContent = fu_stFoot(d);
        fu_stMsg('');
    } catch (e) {
        if (my === st.seq) fu_stMsg('Could not load the statement: ' + e.message, true);
    }
}

function fu_closeStatement() {
    const st = fu.st;
    st.seq++;
    $fu('fu-st-ov').classList.remove('open');
    if (st.opener && document.body.contains(st.opener)) st.opener.focus();
    st.opener = null;
}

/* ── Loading the register ───────────────────────────────────── */
async function fu_load() {
    const my = ++fu.seq;
    fu_hideError();
    try {
        const json = await fu_api(FU_U.list);
        if (my !== fu.seq) return;
        const d = json.data || {};
        fu.rows = (d.rows || []).map(r => ({
            ...r,
            _hay: [r.reference, r.description, r.kind_label, ...r.projects.flatMap(p => [p.code, p.name]), ...r.programs.flatMap(p => [p.code, p.name])].join('\n').toLowerCase(),
        }));
        fu.options = d.options || fu.options;
        fu.loaded = true;
        fu_fillOptions();
        fu_setUpdated();
    } catch (e) {
        if (my !== fu.seq) return;
        fu.rows = []; fu.loaded = true;
        fu_showError('Could not load the funds: ' + e.message);
    }
    fu_render();
}

/* ── Events ─────────────────────────────────────────────────── */
function fu_setTab(tab, push) {
    if (!FU_KINDS[tab]) return;
    fu.tab = tab; fu.page = 1;
    if (push && window.history && history.replaceState) history.replaceState(null, '', '#' + tab);
    fu_render();
}

function fu_resetFilters() {
    fu.f = { year: '', region: '', program: '', project: '', search: '' };
    fu.unit = 'P'; $fu('fu-unit').value = 'P';
    $fu('fu-search').value = '';
    $fu('fu-search-clear').hidden = true;
    fu_fillOptions();
    fu.page = 1;
    fu_render();
}

function fu_bind() {
    $fu('fu-refresh').addEventListener('click', async () => {
        const btn = $fu('fu-refresh');
        btn.classList.add('loading');
        try { await fu_load(); } finally { btn.classList.remove('loading'); }
    });

    $fu('fu-tabs').addEventListener('click', e => {
        const b = e.target.closest('.nha-tab');
        if (b) fu_setTab(b.dataset.tab, true);
    });

    const onFilter = (id, key, after) => $fu(id).addEventListener('change', e => { fu.f[key] = e.target.value; if (after) after(); fu.page = 1; fu_render(); });
    onFilter('fu-year', 'year');
    onFilter('fu-region', 'region');
    onFilter('fu-program', 'program', fu_fillProjects);
    onFilter('fu-project', 'project');

    // the Amount Unit only changes how the amounts are shown, so the page stays where it is
    $fu('fu-unit').innerHTML = Object.entries(FU_UNITS).map(([k, u]) => `<option value="${k}">${fu_esc(u.label)} (${fu_esc(u.short)})</option>`).join('');
    $fu('fu-unit').value = fu.unit;
    $fu('fu-unit').addEventListener('change', e => { fu.unit = FU_UNITS[e.target.value] ? e.target.value : 'P'; fu_render(); });

    let timer = null;
    $fu('fu-search').addEventListener('input', e => {
        $fu('fu-search-clear').hidden = !e.target.value;
        clearTimeout(timer);
        timer = setTimeout(() => { fu.f.search = e.target.value.trim(); fu.page = 1; fu_render(); }, 200);
    });
    $fu('fu-search-clear').addEventListener('click', () => {
        $fu('fu-search').value = ''; $fu('fu-search-clear').hidden = true;
        fu.f.search = ''; fu.page = 1; fu_render();
    });
    $fu('fu-limit').addEventListener('change', e => { fu.limit = parseInt(e.target.value, 10) || 10; fu.page = 1; fu_render(); });
    $fu('fu-reset').addEventListener('click', fu_resetFilters);

    // a click anywhere on a SARO row → its Status of Funds (the rows are drawn again by every filter, so the click is caught on the table body). Not while the user is selecting text
    // in the row (to copy a reference or a description); the TOTAL row and the other tabs' rows have no data-id.
    $fu('fu-tbody').addEventListener('click', e => {
        const tr = e.target.closest('tr[data-id]');
        if (!tr) return;
        const sel = window.getSelection ? window.getSelection() : null;
        if (sel && !sel.isCollapsed && tr.contains(sel.anchorNode)) return;
        fu_openStatement(tr.dataset.id, tr.querySelector('.fu-link'));
    });
    // the keyboard: Enter / Space on a focused SARO ID (a span with role=button, so it has to do what a button does)
    $fu('fu-tbody').addEventListener('keydown', e => {
        const b = e.target.closest('.fu-link');
        if (!b || (e.key !== 'Enter' && e.key !== ' ')) return;
        e.preventDefault();
        fu_openStatement(b.closest('tr').dataset.id, b);
    });
    $fu('fu-st-close').addEventListener('click', fu_closeStatement);
    // "Go to Report": the Status of Funds page, with the SARO of this modal opened in its statement (the button is not on the page for a user who may not open that page)
    const goto = $fu('fu-st-goto');
    if (goto) goto.addEventListener('click', () => { if (fu.st.id !== null && fu.st.id !== undefined && fu.st.id !== '') window.location.href = FU_U.report(fu.st.id); });
    $fu('fu-st-ov').addEventListener('click', e => { if (e.target === e.currentTarget) fu_closeStatement(); });   // the dim area around the box
    document.addEventListener('keydown', e => { if (e.key === 'Escape' && $fu('fu-st-ov').classList.contains('open')) fu_closeStatement(); });
}

/* ── Bootstrap ──────────────────────────────────────────────── */
async function fu_boot() {
    fu_bind();
    const hash = (location.hash || '').replace('#', '').toUpperCase();
    if (FU_KINDS[hash]) fu.tab = hash;
    fu_render();
    await fu_load();
}

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', fu_boot);
} else {
    fu_boot();
}
</script>
