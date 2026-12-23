<?php

namespace PHPMaker2024\FIMS;

/**
 * status-of-fund-page.php — "Status of Funds" (sidebar: Registry → Status of Funds). Read-only.
 *
 * The register of every fund that has been registered, in three tabs — SARO · Trust Fund · NDRRMC — with how much of each has been used: its Funding Authority, the cash
 * released under it (NCA / OR), what has been Obligated by the RFAs / LAAs under it, what has been Disbursed, the Balance and the Utilization. The filters are Fiscal Year,
 * Region (where the fund has one), Program, Project and a search; the Project list narrows to the Program picked. The Amount Unit filter (Centavos (Full Amount) · Thousand · Million · Billion Pesos,
 * the full amount by default) sets what the cards and the table show their amounts in; the figures themselves are always pesos. The statement dialog has its own Amount Unit picker: it opens on the
 * unit the page is on and the PDF is printed in the one picked there (million pesos is the client's sheet) — the server prints it (`unit` of POST /print/sof), so the preview, Print, Download PDF and Download Excel agree.
 *
 * The table and its filters are the ones of Monitoring → Fund Utilization Monitoring (app/pages/fund-utilization-monitoring-page.php, copied here): what the figures and the filters mean
 * (and which funds are in the register — every saved fund) is written up in app/services/FundUtilizationService.php. The page asks for the register ONCE
 * (GET /fund_utilization/list?with_options=1: every fund, its figures, and what the filters offer) and filters in the browser — Region needs the figures of every fund, which are the
 * slow part, so a filter never goes back to the server. Refresh asks again. NDRRMC has no Released / Obligated / Disbursed columns: an RFA / LAA cannot be charged to an NDRRMC record,
 * so there is nothing of it to monitor but its authority.
 *
 * What this page has that the monitoring page has not is the PRINTING: on the SARO tab a click on a row (its ID is focusable too, Enter / Space, for the keyboard) opens the Status of
 * Funds statement of that SARO (the client's `for print` sheet — the SARO and its NCAs, then the RFAs / LAAs obligated under it with what has been disbursed against each, and the
 * balance), optionally limited to one RC (shown as "Region" on the page and the PDF). The preview is the PDF the server renders (POST /print/sof →
 * StatusOfFundPrintService) and Print / Download PDF use that same file. Download Excel gives the same statement as a spreadsheet (POST /print/sof/excel → StatusOfFundPrintService::xlsx(): the same
 * rows and figures, the amounts as numbers in the Amount Unit picked); it is built from the statement the dialog has loaded, so it does not wait for the PDF. The header's Print Statement button opens the same dialog on the first SARO of the list. The RFAs / LAAs
 * listed are, first, the ones CONNECTED to the SARO — its number picked on the RFA form (SARO section, budget_allocation.fund_tracking_id) — which are exact and count whatever
 * their Sub-Program; the SARO picker says how many each SARO has, and the info line under the filters how many of the listed rows are connected. Besides them: the RFAs / LAAs on
 * the budget lines of the supplemental budgets linked to the SARO, or — a SARO with none — those that name no SARO matched by its Sub-Program (see
 * StatusOfFundService::loadObligations()). There is no CSV version. Trust Fund and NDRRMC rows have no statement.
 *
 * The dialog has TWO reports, picked in its Report list: the Status of Funds statement above (the default), and the List of Due and Demandable Accounts Payable of the same SARO (the DUE tab of
 * the client's per-SARO workbooks — what is still unpaid under the SARO, one row per RFA / LAA: Obligation, Payment, Gross, Tax, Other Deductions, Net). Both are printed from the statement the
 * dialog already loaded, so picking the other one loads nothing; the preview, Print, Download PDF and Download Excel all follow the report picked (SOF_REPORTS). FIMS keeps no Tax, 10% Retention or
 * Liquidation of Mobilization Fee for what is still unpaid (the client types them on its sheet; the 10% Ret. is `=Obligation*0.1` on the rows it applies to), so under the DUE report a panel lists every
 * RFA / LAA of the statement with a field for each — typed in pesos, "10%" fills the retention — and the report is printed again with them (the server works out Gross and Net). They are not saved:
 * they stay while the dialog is on that SARO and go when it is closed or another SARO is picked.
 *
 *   /fund_utilization/list?with_options=1          (app/routes/fund_utilization.php)
 *   /status_of_fund/saros  /status_of_fund/statement/{id}?rc_id=   (app/routes/status_of_fund.php)   the statement of the SARO clicked
 *   POST /print/sof                                the PDF
 *   POST /print/sof/excel                          the same statement as an .xlsx (app/routes/print.php)
 *   POST /print/due  POST /print/due/excel         the List of Due and Demandable Accounts Payable, PDF / .xlsx (DueAccountsPayablePrintService)
 *
 * A link from elsewhere can open the statement of one SARO straight away: StatusOfFundPage?saro=<id> (the "Go to Report" button of the Status of Funds dialog in Monitoring → Fund Utilization
 * Monitoring) — see sof_openFromLink(). The address is cleaned afterwards, so a refresh does not open it again.
 *
 * (The fund-source overview / per-program split / SARO → NCA tree this page used to show are gone from it; GET /status_of_fund/overview and /source/{key} are still served.)
 */
@session_start();
$_sof_api = Config('API.FIMS_URL');
?>

<link rel="stylesheet" href="/_shared/css/nha-fims.css?v=<?= @filemtime($_SERVER['DOCUMENT_ROOT'] . '/_shared/css/nha-fims.css') ?>" />

<style>
    /* Shared (_shared/css/nha-fims.css): nha-summary-flex / -compact (the cards), nha-tabs-counted (the tabs and their counts), the
       nha-reg-* register kit (the amounts, references, tags, the TOTAL row, the utilization bar, the note above and the line under the table)
       and nha-modal-hdr-actions (Print / Download PDF in the dialog header). What is left here is this page's own: the table widths and the
       statement dialog. */
    #sof-root .sof-tbl { min-width: 1180px; }
    #sof-root .sof-tbl.sof-flat { min-width: 760px; }

    /* ── Statement modal: the SARO / RC pickers above the PDF that will print ── */
    #sof-root .sof-rp-body { background: #E9EDF4; padding: 16px 22px 22px; }
    #sof-root .sof-rp-filters { display: flex; flex-wrap: wrap; gap: 14px; align-items: flex-end; margin: 0 0 12px; }
    #sof-root .sof-rp-filters .nha-filter-group { margin: 0; }
    #sof-root .sof-rp-info { margin: 0 0 10px; font-size: 12px; line-height: 1.5; color: var(--afims-text-muted, #62657E); }
    #sof-root .sof-rp-msg { padding: 60px 20px; text-align: center; font-size: 13px; color: var(--afims-text-muted, #62657E); }
    #sof-root .sof-rp-msg.err { color: #B42318; }
    #sof-root .sof-rp-xmsg { margin: 0 0 10px; font-size: 12px; line-height: 1.5; color: #B42318; }   /* the Download Excel failed — the PDF below stays */
    #sof-root .sof-rp-xmsg[hidden] { display: none; }
    #sof-root .sof-rp-filters .sof-rp-kind { min-width: 340px; }   /* the name of the second report is long */
    /* the Tax / 10% Ret. / Liquidation of Mobilization Fee the client types per RFA / LAA on its Due and Demandable sheet (the DUE report only) */
    #sof-root .sof-rp-ded { margin: 0 0 12px; background: #FFFFFF; border: 1px solid var(--afims-border, #E4ECF2); border-radius: 3px; }
    #sof-root .sof-rp-ded[hidden] { display: none; }
    #sof-root .sof-rp-ded-head { display: flex; align-items: center; justify-content: space-between; gap: 12px; padding: 8px 12px; font-size: 12px; line-height: 1.5; color: var(--afims-text-muted, #62657E); border-bottom: 1px solid var(--afims-border, #E4ECF2); }
    #sof-root .sof-rp-ded-head strong { color: var(--afims-text, #1F2145); }
    #sof-root .sof-rp-ded-err { display: block; color: #B42318; }
    #sof-root .sof-rp-ded-err:empty { display: none; }
    #sof-root .sof-rp-ded-scroll { max-height: 236px; overflow: auto; }
    #sof-root .sof-rp-ded-tbl { width: 100%; border-collapse: collapse; font-size: 12px; }
    #sof-root .sof-rp-ded-tbl .sof-ded-cr { min-width: 150px; max-width: 190px; overflow-wrap: anywhere; }
    #sof-root .sof-rp-ded-tbl th { position: sticky; top: 0; z-index: 1; background: #F4F6FA; text-align: left; font-weight: 600; padding: 6px 6px; line-height: 1.25; border-bottom: 1px solid var(--afims-border, #E4ECF2); }
    #sof-root .sof-rp-ded-tbl td { padding: 4px 6px; border-bottom: 1px solid #EEF1F6; vertical-align: middle; }
    #sof-root .sof-rp-ded-tbl .num { text-align: right; white-space: nowrap; }
    #sof-root .sof-ded-in { width: 98px; height: 28px; padding: 0 8px; text-align: right; font: inherit; background: #FFFFFF; border: 1px solid var(--afims-border, #CBD5E1); border-radius: 3px; }
    #sof-root .sof-ded-in.bad { border-color: #B42318; background: #FEF3F2; }
    #sof-root .sof-ded-pct { display: inline-block; margin-left: 4px; padding: 2px 6px; font-size: 11px; line-height: 1.4; cursor: pointer; user-select: none; color: var(--afims-text-muted, #62657E); border: 1px solid var(--afims-border, #CBD5E1); border-radius: 10px; }
    #sof-root .sof-ded-pct:hover, #sof-root .sof-ded-pct:focus-visible { color: var(--afims-text, #1F2145); border-color: var(--afims-text-muted, #62657E); }
    #sof-root .sof-rp-frame { display: block; width: 100%; height: 68vh; min-height: 420px; border: 1px solid var(--afims-border, #E4ECF2); border-radius: 3px; background: #FFFFFF; }
    #sof-root .sof-rp-frame[hidden] { display: none; }   /* `display: block` above beats the hidden attribute: no blank sheet under "Loading…" */
</style>

<div id="sof-root" class="nha-root">

    <!-- ── HEADER ─────────────────────────────────────────── -->
    <div class="app-page-header no-print">
        <div class="app-page-header-icon">
            <svg width="22" height="22" fill="none" viewBox="0 0 24 24" stroke="#fff" stroke-width="1.8">
                <path stroke-linecap="round" stroke-linejoin="round" d="M9 7h6m-6 4h6m-6 4h3M5 3h14a1 1 0 011 1v16a1 1 0 01-1 1H5a1 1 0 01-1-1V4a1 1 0 011-1z"/>
            </svg>
        </div>
        <div>
            <h1 class="app-page-title">Status of Funds</h1>
            <p class="app-page-subtitle">How much of each registered fund has been used — click a SARO to print its Status of Funds or its List of Due and Demandable Accounts Payable</p>
        </div>
        <div class="app-page-header-actions">
            <button id="sof-refresh" type="button" class="nha-btn-hdr" title="Refresh">
                <svg viewBox="0 0 24 24" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/></svg>
                Refresh
            </button>
            <button id="sof-report-open" type="button" class="nha-btn-hdr nha-btn-hdr-white" title="Print the Status of Funds or the Due and Demandable Accounts Payable of a SARO">
                <svg viewBox="0 0 24 24" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z"/></svg>
                Print Statement
            </button>
            <span class="nha-hdr-upd" id="sof-updated">—</span>
        </div>
    </div>

    <div id="sof-error" class="nha-error" style="display:none;">
        <svg fill="none" viewBox="0 0 24 24" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/></svg>
        <span id="sof-error-msg">Failed to load data. Please refresh.</span>
    </div>

    <!-- ── TABS: the kind of fund ── -->
    <div class="nha-tabs nha-tabs-counted no-print" id="sof-tabs" role="tablist" aria-label="Kind of fund">
        <button type="button" class="nha-tab active" role="tab" aria-selected="true" data-tab="SARO">SARO <span class="nha-tab-cnt" id="sof-cnt-SARO"></span></button>
        <button type="button" class="nha-tab" role="tab" aria-selected="false" data-tab="TRUST">Trust Fund <span class="nha-tab-cnt" id="sof-cnt-TRUST"></span></button>
        <button type="button" class="nha-tab" role="tab" aria-selected="false" data-tab="NDRRMC">NDRRMC <span class="nha-tab-cnt" id="sof-cnt-NDRRMC"></span></button>
    </div>

    <!-- ── FILTERS ────────────────────────────────────────── -->
    <div class="nha-filters no-print">
        <div class="nha-filter-row">
            <div class="nha-filter-group nha-filter-group-md">
                <label class="nha-filter-label" for="sof-year">Fiscal Year</label>
                <select id="sof-year" class="nha-filter-select"><option value="">All fiscal years</option></select>
            </div>
            <div class="nha-filter-group nha-filter-group-lg">
                <label class="nha-filter-label" for="sof-region">Region</label>
                <select id="sof-region" class="nha-filter-select"><option value="">All Regions</option></select>
            </div>
            <div class="nha-filter-group nha-filter-group-lg">
                <label class="nha-filter-label" for="sof-program">Program</label>
                <select id="sof-program" class="nha-filter-select"><option value="">All Programs</option></select>
            </div>
            <div class="nha-filter-group nha-filter-group-lg">
                <label class="nha-filter-label" for="sof-project">Project</label>
                <select id="sof-project" class="nha-filter-select"><option value="">All Projects</option></select>
            </div>
        </div>
        <div class="nha-filter-row">
            <div class="nha-filter-group nha-filter-group-search">
                <label class="nha-filter-label" for="sof-search">Search</label>
                <div class="nha-filter-search-wrap">
                    <svg class="nha-filter-search-icon" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>
                    <input type="text" id="sof-search" class="nha-filter-input" placeholder="Reference no., description, program or project…" autocomplete="off">
                    <button class="nha-filter-clear-btn" id="sof-search-clear" hidden type="button">×</button>
                </div>
            </div>
            <div class="nha-filter-group nha-filter-group-md">
                <label class="nha-filter-label" for="sof-unit">Amount Unit</label>
                <select id="sof-unit" class="nha-filter-select" title="The unit the amounts are shown in — the cards and the table. The statement dialog opens in it and has its own picker for the printed statement"></select>   <!-- options: SOF_UNITS (sof_bind) -->
            </div>
            <div class="nha-filter-group nha-filter-group-sm">
                <label class="nha-filter-label" for="sof-limit">Per Page</label>
                <select id="sof-limit" class="nha-filter-select">
                    <option value="10">10 / page</option>
                    <option value="25">25 / page</option>
                    <option value="50">50 / page</option>
                    <option value="100">100 / page</option>
                </select>
            </div>
            <div class="nha-filter-group nha-filter-group-actions">
                <button id="sof-reset" type="button" class="nha-btn nha-btn-ghost nha-btn-sm">Reset</button>
            </div>
        </div>
    </div>

    <!-- ── SUMMARY CARDS of the tab that is open, for the funds the filters leave (sof_renderCards) ── -->
    <div class="nha-summary nha-summary-flex nha-summary-compact" id="sof-cards"></div>

    <!-- ── what the tab is (sof_renderInfo) ── -->
    <div class="nha-reg-info no-print" id="sof-info" style="display:none;"></div>

    <!-- ── TABLE: the columns follow the tab (sof_renderHead) ── -->
    <div class="nha-table-wrap">
        <div class="nha-tbl-scroll">
            <table class="nha-tbl sof-tbl" id="sof-tbl">
                <thead id="sof-thead"></thead>
                <tbody id="sof-tbody"><tr><td colspan="10"><div class="nha-loader"><div class="nha-spinner-sm"></div> Loading…</div></td></tr></tbody>
            </table>
        </div>
        <div class="nha-reg-foot" id="sof-foot"></div>
        <div class="nha-pag-wrap no-print">
            <span class="nha-pag-info">Showing <strong><span id="sof-from">0</span>–<span id="sof-to">0</span></strong> of <strong><span id="sof-total">0</span></strong> funds</span>
            <div id="sof-pagination" class="nha-pag-btns"></div>
        </div>
    </div>

    <!-- ══════════════ STATUS OF FUNDS STATEMENT (PDF) ══════════════
         The statement of one SARO (the client's `for print` sheet), optionally limited to one RC. The preview IS the PDF the server renders (POST /print/sof), so Print and
         Download PDF give exactly what is shown. There is no Excel / CSV version. Opened by a click on a SARO row (sof_openReport). -->
    <div id="sof-rp-ov" class="nha-overlay no-print">
        <div class="nha-modal u-modal-xl" role="dialog" aria-modal="true" aria-labelledby="sof-rp-title">
            <div class="nha-modal-hdr">
                <h3 class="nha-modal-title" id="sof-rp-title">Status of Funds — Statement</h3>
                <div class="nha-modal-hdr-actions">
                    <button type="button" class="nha-btn nha-btn-ghost nha-btn-sm" id="sof-rp-print" disabled>Print</button>
                    <button type="button" class="nha-btn nha-btn-ghost nha-btn-sm" id="sof-rp-download" disabled>Download PDF</button>
                    <button type="button" class="nha-btn nha-btn-ghost nha-btn-sm" id="sof-rp-excel" disabled title="The report shown as an Excel spreadsheet, in the Amount Unit picked">Download Excel</button>
                    <button type="button" class="nha-modal-close" id="sof-rp-close" aria-label="Close">&times;</button>
                </div>
            </div>
            <div class="nha-modal-body sof-rp-body">
                <div class="sof-rp-filters">
                    <div class="nha-filter-group nha-filter-group-lg sof-rp-kind">
                        <label class="nha-filter-label" for="sof-rp-kind">Report</label>
                        <select id="sof-rp-kind" class="nha-filter-select" title="Which report of the SARO to preview, print or download"></select>   <!-- options: SOF_REPORTS (sof_bind) -->
                    </div>
                    <div class="nha-filter-group nha-filter-group-lg">
                        <label class="nha-filter-label" for="sof-rp-saro">SARO</label>
                        <select id="sof-rp-saro" class="nha-filter-select"></select>
                    </div>
                    <div class="nha-filter-group nha-filter-group-md">
                        <label class="nha-filter-label" for="sof-rp-rc">Region</label>
                        <select id="sof-rp-rc" class="nha-filter-select"><option value="">All Regions</option></select>
                    </div>
                    <div class="nha-filter-group nha-filter-group-md">
                        <label class="nha-filter-label" for="sof-rp-unit">Amount Unit</label>
                        <select id="sof-rp-unit" class="nha-filter-select" title="The unit the amounts of the statement are printed in (million pesos is the client's sheet)"></select>   <!-- options: SOF_UNITS (sof_bind) -->
                    </div>
                </div>
                <p class="sof-rp-info" id="sof-rp-info"></p>
                <p class="sof-rp-xmsg" id="sof-rp-xmsg" role="alert" hidden></p>
                <div class="sof-rp-ded" id="sof-rp-ded" hidden>
                    <div class="sof-rp-ded-head">
                        <span><strong>Tax and Other Deductions</strong> — type them in pesos for each RFA / LAA, as on the client's sheet; blank means none. <strong>10%</strong> fills the 10% Retention of the obligation (Obligation × 0.1).
                            <span class="sof-rp-ded-err" id="sof-rp-ded-err" role="alert"></span></span>
                        <button type="button" class="nha-btn nha-btn-ghost nha-btn-sm" id="sof-rp-ded-clear" title="Take every Tax and deduction off">Clear all</button>
                    </div>
                    <div class="sof-rp-ded-scroll">
                        <table class="sof-rp-ded-tbl">
                            <thead><tr><th>Obligation No.</th><th>Name of Creditor</th><th class="num">Obligation</th><th class="num" title="Obligation − Payment">Gross Amount</th><th class="num">Tax</th><th class="num">10% Ret.</th><th class="num">Liquidation of Mobilization Fee</th><th class="num">Net Amount</th></tr></thead>
                            <tbody id="sof-rp-ded-body"></tbody>
                        </table>
                    </div>
                </div>
                <div class="sof-rp-msg" id="sof-rp-msg">Loading…</div>
                <iframe class="sof-rp-frame" id="sof-rp-frame" title="Status of Funds statement (PDF)" hidden></iframe>
            </div>
        </div>
    </div>

</div><!-- /#sof-root -->

<script>
/* ═══════════════════════════════════════════════════════════════
   FUND UTILIZATION MONITORING   prefix: sof_
   Registry → Status of Funds | read-only | API-driven
═══════════════════════════════════════════════════════════════ */

const SOF_API = <?= json_encode($_sof_api) ?>;
const SOF_U = {
    list:  SOF_API + '/fund_utilization/list?with_options=1',
    saros: SOF_API + '/status_of_fund/saros',                                                       // the SAROs the statement can be printed for (the picker in the dialog)
    stmt:  id => SOF_API + '/status_of_fund/statement/' + encodeURIComponent(id),                   // the statement of one SARO (?rc_id= keeps one RC's RFAs / LAAs)
    print: SOF_API + '/print/sof',                                                                  // POST: the PDF of that statement
    excel: SOF_API + '/print/sof/excel',   // POST: the same statement as an .xlsx
};

// The two reports of the statement dialog: what each is called in the list and in the title, and where it is printed. Both take the same payload (sof_rpBody), so the report can be changed
// without loading anything again. SOF = the Status of Funds statement (the default), DUE = the List of Due and Demandable Accounts Payable of the same SARO.
const SOF_REPORTS = {
    SOF: { label: 'Status of Funds (SARO statement)', title: 'Status of Funds', print: SOF_U.print, excel: SOF_U.excel },
    DUE: { label: 'List of Due and Demandable Accounts Payable', title: 'Due and Demandable Accounts Payable', print: SOF_API + '/print/due', excel: SOF_API + '/print/due/excel' },
};

// The three tabs. `released`: what the cash released under the fund is called ('' = the kind has none). `obligations`: whether an RFA / LAA can be charged to it.
const SOF_KINDS = {
    SARO:   { label: 'SARO',       released: 'NCA Released', obligations: true,  info: 'The <strong>SAROs</strong> of the SARO Registry. <strong>Funding Authority</strong> = the SARO\'s amount plus its approved Fund Adjustments · <strong>NCA Released</strong> = the NCAs released under it · <strong>Obligated</strong> = what the RFAs / LAAs under it have drawn · <strong>Disbursed</strong> = what the released vouchers have paid · <strong>Balance</strong> = authority less obligated · <strong>Utilization</strong> = obligated ÷ authority. <strong>Click a SARO</strong> (its row) to preview and print its Status of Funds statement or its List of Due and Demandable Accounts Payable.' },
    TRUST:  { label: 'Trust Fund', released: 'OR Received',  obligations: true,  info: 'The <strong>Trust Funds</strong>. <strong>Funding Authority</strong> = the Trust Fund\'s amount · <strong>OR Received</strong> = the Official Receipts under it · <strong>Obligated</strong> = what the RFAs / LAAs charged to it have drawn · <strong>Disbursed</strong> = what the released vouchers have paid · <strong>Balance</strong> = authority less obligated · <strong>Utilization</strong> = obligated ÷ authority.' },
    NDRRMC: { label: 'NDRRMC',     released: '',             obligations: false, info: 'The <strong>NDRRMC</strong> records. An RFA / LAA cannot be charged to an NDRRMC record, so there is nothing of it obligated or disbursed — only its <strong>Funding Authority</strong> is monitored here.' },
};

const $sof = id => document.getElementById(id);
const sof_esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));

/* ── State ──────────────────────────────────────────────────── */
const sof = {
    rows: [],                 // every fund of the register (GET /fund_utilization/list), each with `_hay` for the search
    options: { fiscal_years: [], regions: [], programs: [], projects: [] },
    tab: 'SARO',
    f: { year: '', region: '', program: '', project: '', search: '' },
    unit: 'P',                // the Amount Unit (SOF_UNITS): what the amounts are shown in
    page: 1,
    limit: 10,
    loaded: false,
    seq: 0,                   // bumped per load so a stale response never overwrites a newer one
    rp: { saros: [], saroId: '', rcId: '', unit: 'P', stmt: null, seq: 0, url: null, file: null, opener: null, excelOn: false, xlBusy: false, kind: 'SOF', ref: '', ded: {}, dedTimer: null },   // the open statement: the SARO / RC / Amount Unit picked, what was loaded, the PDF shown; seq is bumped by every load and by closing; opener = the SARO link to give the focus back to; excelOn = the statement shown is loaded (Download Excel can be used), xlBusy = an Excel file is being prepared, kind = the report picked (SOF_REPORTS), ref = the SARO number in the title, ded = the Tax / 10% Ret. / Mobilization Fee typed for the Due and Demandable report (by RFA / LAA), dedTimer = the wait before it is printed again
};

/* ── API helpers ────────────────────────────────────────────── */
async function sof_api(url, opts = {}) {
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

function sof_showError(msg) { $sof('sof-error').style.display = 'flex'; $sof('sof-error-msg').textContent = msg; }
function sof_hideError() { $sof('sof-error').style.display = 'none'; }
function sof_setUpdated() { $sof('sof-updated').textContent = 'Updated: ' + new Date().toLocaleTimeString('en-PH', { hour: '2-digit', minute: '2-digit' }); }

/* ── Formatting ─────────────────────────────────────────────── */
const sof_dash = '<span class="nha-reg-dash">—</span>';
// The Amount Unit filter: the figures are always pesos, only what is shown is divided (the cards and the table; the printed statement is always in million pesos). Millions has 3 decimals, as the client's Status of Funds sheet.
// P is the full amount down to the centavo (the key stays P — it is what POST /print/sof calls it). Billion has 3 decimals like Million: a figure is shown to the nearest ₱1 million.
const SOF_UNITS = {
    P: { label: 'Centavos (Full Amount)', opt: 'Centavos (Full Amount)', short: '₱',   suffix: '',  div: 1,   dec: 2, words: 'pesos' },
    K: { label: 'Thousand Pesos',         opt: 'Thousand Pesos (₱K)',    short: '₱K', suffix: 'K', div: 1e3, dec: 2, words: 'thousand pesos' },
    M: { label: 'Million Pesos',          opt: 'Million Pesos (₱M)',     short: '₱M', suffix: 'M', div: 1e6, dec: 3, words: 'million pesos' },
    B: { label: 'Billion Pesos',          opt: 'Billion Pesos (₱B)',     short: '₱B', suffix: 'B', div: 1e9, dec: 3, words: 'billion pesos' },
};
const sof_u = () => SOF_UNITS[sof.unit] || SOF_UNITS.P;
const sof_fmt = (v, u) => ((parseFloat(v) || 0) / u.div).toLocaleString('en-PH', { minimumFractionDigits: u.dec, maximumFractionDigits: u.dec });
const sof_n = v => sof_fmt(v, sof_u());
const sof_peso = v => '₱ ' + sof_n(v);                          // in the unit picked (a table cell: the column header says which)
const sof_pesoCard = v => sof_peso(v) + sof_u().suffix;          // '₱ 79.571M' — a card has no header
const sof_pesoExact = v => '₱ ' + sof_fmt(v, SOF_UNITS.P);       // always the exact pesos: tooltips
const sof_amtCell = v => (v === null || v === undefined) ? sof_dash : `<span class="nha-reg-amt${v < 0 ? ' nha-reg-neg' : ''}">${sof_esc(sof_peso(v))}</span>`;
const sof_pct = v => (v === null || v === undefined) ? null : (Math.round(v * 10) / 10).toFixed(1) + '%';
const sof_clip = (s, n) => { s = String(s ?? ''); return s.length > n ? s.slice(0, n - 1) + '…' : s; };

// Utilization bar: the bar and the percentage. Null = nothing to measure it against.
function sof_util(p) {
    if (p === null || p === undefined) return sof_dash;
    const w = Math.max(0, Math.min(100, p));
    return `<div class="nha-reg-ub" title="Obligated ÷ Funding Authority"><div class="nha-reg-bar"><span style="width:${w}%"></span></div><em>${sof_esc(sof_pct(p))}</em></div>`;
}

// "Alpha Project +2" — the first of a fund's programs / projects / regions, and how many more it has (all of them in the tooltip)
function sof_first(list) {
    if (!list.length) return null;
    return { text: list[0], more: list.length - 1, all: list.join('\n') };
}
const sof_moreTag = (n) => n > 0 ? ` <span class="nha-reg-more">+${n}</span>` : '';

/* ── The filters, in the browser ────────────────────────────── */
// Same rules as FundUtilizationService::fetchList(): a fund is found under every program / project / region it is tied to.
function sof_match(r) {
    const f = sof.f;
    if (f.year && String(r.fiscal_year) !== f.year) return false;
    if (f.region && !r.regions.some(x => x.id === f.region)) return false;
    if (f.program && !r.programs.some(x => x.code === f.program)) return false;
    if (f.project && !r.projects.some(x => x.code === f.project)) return false;
    if (f.search && !r._hay.includes(f.search.toLowerCase())) return false;
    return true;
}
const sof_filtered = () => sof.rows.filter(sof_match);
const sof_tabRows = () => sof_filtered().filter(r => r.kind === sof.tab);

/* ── Filter options ─────────────────────────────────────────── */
function sof_fillSelect(id, allLabel, items, keep) {
    const el = $sof(id);
    el.innerHTML = `<option value="">${sof_esc(allLabel)}</option>` + items.map(([v, t]) => `<option value="${sof_esc(v)}">${sof_esc(t)}</option>`).join('');
    el.value = items.some(([v]) => String(v) === String(keep)) ? keep : '';
    return el.value;
}

function sof_fillOptions() {
    const o = sof.options;
    sof.f.year = sof_fillSelect('sof-year', 'All fiscal years', o.fiscal_years.map(y => [String(y), 'FY ' + y]), sof.f.year);
    sof.f.region = sof_fillSelect('sof-region', 'All Regions', o.regions.map(r => [r.region_id, r.region_name]), sof.f.region);
    sof.f.program = sof_fillSelect('sof-program', 'All Programs', o.programs.map(p => [p.program_code, p.program_name]), sof.f.program);
    sof_fillProjects();
}

// The Project list narrows to the Program picked; a Project that is not in it any more is let go
function sof_fillProjects() {
    const list = sof.options.projects.filter(p => !sof.f.program || p.program_code === sof.f.program);
    sof.f.project = sof_fillSelect('sof-project', 'All Projects', list.map(p => [p.project_code, p.project_name]), sof.f.project);
}

/* ── Summary cards ──────────────────────────────────────────── */
function sof_card(cls, label, value, sub, exact) {
    return `<div class="nha-sc ${cls}"><div class="nha-sc-top"><div><div class="nha-sc-label">${sof_esc(label)}</div><div class="nha-sc-val" title="${sof_esc(exact ?? value)}">${sof_esc(value)}</div></div></div><p class="nha-kpi-sub">${sub}</p></div>`;
}

function sof_totals(rows) {
    const t = { n: rows.length, authority: 0, released: 0, obligated: 0, disbursed: 0 };
    for (const r of rows) { t.authority += r.authority; t.released += r.released; t.obligated += r.obligated; t.disbursed += r.disbursed; }
    t.balance = t.authority - t.obligated;
    t.utilization = t.authority > 0 ? t.obligated / t.authority * 100 : null;
    return t;
}

function sof_renderCards() {
    const k = SOF_KINDS[sof.tab];
    const rows = sof_tabRows();
    if (!sof.loaded) { $sof('sof-cards').innerHTML = ''; return; }
    const t = sof_totals(rows);
    const fy = sof.f.year ? 'FY ' + sof.f.year : 'All fiscal years';
    let html = sof_card('nha-sc-navy', k.label + (t.n === 1 ? ' fund' : ' funds'), t.n.toLocaleString(), sof_esc(fy)) +
               sof_card('nha-sc-blue', 'Funding Authority', sof_pesoCard(t.authority), 'Amount plus approved Fund Adjustments', sof_pesoExact(t.authority));
    if (k.obligations) {
        html += sof_card('nha-sc-green', k.released, sof_pesoCard(t.released), t.authority > 0 ? `<strong>${sof_esc(sof_pct(t.released / t.authority * 100))}</strong> of the authority` : '&nbsp;', sof_pesoExact(t.released)) +
                sof_card('nha-sc-amber', 'Obligated', sof_pesoCard(t.obligated), t.utilization === null ? 'Nothing to measure against yet' : `<strong>${sof_esc(sof_pct(t.utilization))}</strong> utilized`, sof_pesoExact(t.obligated)) +
                sof_card('nha-sc-purple', 'Disbursed', sof_pesoCard(t.disbursed), 'Released vouchers', sof_pesoExact(t.disbursed)) +
                sof_card('nha-sc-navy', 'Balance', sof_pesoCard(t.balance), 'Authority less obligated', sof_pesoExact(t.balance));
    }
    $sof('sof-cards').innerHTML = html;
}

function sof_renderInfo() {
    const el = $sof('sof-info');
    el.innerHTML = SOF_KINDS[sof.tab].info;
    el.style.display = sof.loaded ? '' : 'none';
}

function sof_renderTabs() {
    const counts = { SARO: 0, TRUST: 0, NDRRMC: 0 };
    if (sof.loaded) for (const r of sof_filtered()) counts[r.kind]++;
    for (const key of Object.keys(SOF_KINDS)) {
        $sof('sof-cnt-' + key).textContent = sof.loaded ? counts[key].toLocaleString() : '';
        const btn = document.querySelector(`#sof-tabs .nha-tab[data-tab="${key}"]`);
        const on = key === sof.tab;
        btn.classList.toggle('active', on);
        btn.setAttribute('aria-selected', on ? 'true' : 'false');
    }
}

/* ── The table ──────────────────────────────────────────────── */
function sof_cols() {
    const k = SOF_KINDS[sof.tab], u = sof_u();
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

function sof_renderHead() {
    const cols = sof_cols();
    $sof('sof-tbl').classList.toggle('sof-flat', !SOF_KINDS[sof.tab].obligations);
    $sof('sof-thead').innerHTML = '<tr>' + cols.map(c => `<th${c.r ? ' class="u-text-right"' : (c.w ? ` style="${c.w}"` : '')}${c.title ? ` title="${sof_esc(c.title)}"` : ''}>${sof_esc(c.h)}</th>`).join('') + '</tr>';
    return cols.length;
}

function sof_programProject(r) {
    const pg = sof_first(r.programs.map(x => x.name)), pj = sof_first(r.projects.map(x => x.name));
    if (!pg && !pj) return sof_dash;
    return `<div class="nha-reg-two" title="${sof_esc([pg && 'Program: ' + r.programs.map(x => x.name).join(', '), pj && 'Project: ' + r.projects.map(x => x.name).join(', ')].filter(Boolean).join('\n'))}">`
        + (pg ? `<b>${sof_esc(pg.text)}${sof_moreTag(pg.more)}</b>` : '')
        + (pj ? `<span>${sof_esc(pj.text)}${sof_moreTag(pj.more)}</span>` : '')
        + '</div>';
}

function sof_regionCell(r) {
    const rg = sof_first(r.regions.map(x => x.name));
    return rg ? `<div class="nha-reg-two" title="${sof_esc(rg.all)}"><b>${sof_esc(rg.text)}${sof_moreTag(rg.more)}</b></div>` : sof_dash;
}

function sof_rowHtml(r) {
    const k = SOF_KINDS[r.kind];
    const adj = Math.abs(r.adjustments) >= 0.005
        ? `<span class="nha-reg-tag" title="Funding Authority includes approved Fund Adjustments of ${sof_esc((r.adjustments > 0 ? '+' : '−') + sof_pesoExact(Math.abs(r.adjustments)))} (amount ${sof_esc(sof_pesoExact(r.base_amount))})">Adjusted</span>` : '';
    // a SARO row opens its Status of Funds statement to print (the click is caught on the row, see sof_bind). Its ID stays the plain text it always was — a focusable span that says it is a button, so the
    // keyboard can open it too (Enter / Space, see sof_bind). NOT a <button>: custom.css turns every <button> inside a table cell into a tinted rounded icon button (the "pill").
    const refText = sof_esc(r.reference || '#' + r.id);
    const ref = r.kind === 'SARO'
        ? `<span class="nha-reg-ref nha-reg-link" role="button" tabindex="0" title="Preview and print the Status of Funds, or the Due and Demandable Accounts Payable, of this SARO">${refText}</span>`
        : `<span class="nha-reg-ref">${refText}</span>`;
    let html = `<tr${r.kind === 'SARO' ? ` class="nha-reg-click" data-id="${sof_esc(r.id)}"` : ''}>
        <td>${ref}${adj}${r.description ? `<div class="nha-reg-desc" title="${sof_esc(r.description)}">${sof_esc(r.description)}</div>` : ''}</td>
        <td>${r.fiscal_year ? sof_esc(r.fiscal_year) : sof_dash}</td>
        <td>${sof_programProject(r)}</td>
        <td>${sof_regionCell(r)}</td>
        <td class="nha-reg-num">${sof_amtCell(r.authority)}</td>`;
    if (k.obligations) {
        html += `<td class="nha-reg-num">${sof_amtCell(r.released)}</td>
        <td class="nha-reg-num">${sof_amtCell(r.obligated)}</td>
        <td class="nha-reg-num">${sof_amtCell(r.disbursed)}</td>
        <td class="nha-reg-num">${sof_amtCell(r.balance)}</td>
        <td>${sof_util(r.utilization)}</td>`;
    }
    return html + '</tr>';
}

function sof_totalRowHtml(rows) {
    const k = SOF_KINDS[sof.tab], t = sof_totals(rows);
    let html = `<tr class="nha-reg-total"><td colspan="4">TOTAL · ${t.n.toLocaleString()} fund${t.n === 1 ? '' : 's'}${t.n > sof.limit ? ' (all pages)' : ''}</td><td class="nha-reg-num">${sof_amtCell(t.authority)}</td>`;
    if (k.obligations) {
        html += `<td class="nha-reg-num">${sof_amtCell(t.released)}</td><td class="nha-reg-num">${sof_amtCell(t.obligated)}</td><td class="nha-reg-num">${sof_amtCell(t.disbursed)}</td><td class="nha-reg-num">${sof_amtCell(t.balance)}</td><td>${sof_util(t.utilization)}</td>`;
    }
    return html + '</tr>';
}

function sof_renderTable() {
    const span = sof_renderHead();
    const body = $sof('sof-tbody');
    if (!sof.loaded) {
        body.innerHTML = `<tr><td colspan="${span}"><div class="nha-loader"><div class="nha-spinner-sm"></div> Loading…</div></td></tr>`;
        sof_renderPager(0);
        return;
    }
    const rows = sof_tabRows();
    const pages = Math.max(1, Math.ceil(rows.length / sof.limit));
    if (sof.page > pages) sof.page = pages;
    if (!rows.length) {
        const any = sof.rows.some(r => r.kind === sof.tab);
        body.innerHTML = `<tr><td colspan="${span}" class="nha-reg-empty">${any ? 'No ' + sof_esc(SOF_KINDS[sof.tab].label) + ' fund matches the filters.' : 'No ' + sof_esc(SOF_KINDS[sof.tab].label) + ' fund has been registered yet.'}</td></tr>`;
        $sof('sof-foot').textContent = '';
        sof_renderPager(0);
        return;
    }
    const slice = rows.slice((sof.page - 1) * sof.limit, sof.page * sof.limit);
    body.innerHTML = slice.map(sof_rowHtml).join('') + sof_totalRowHtml(rows);
    $sof('sof-foot').textContent = `Amounts in ${sof_u().words} (${sof_u().short})`;
    sof_renderPager(rows.length);
}

function sof_renderPager(total) {
    const last = Math.max(1, Math.ceil(total / sof.limit));
    $sof('sof-from').textContent = total ? (sof.page - 1) * sof.limit + 1 : 0;
    $sof('sof-to').textContent = Math.min(sof.page * sof.limit, total);
    $sof('sof-total').textContent = total.toLocaleString();
    const box = $sof('sof-pagination');
    if (last <= 1) { box.innerHTML = ''; return; }
    const nums = [...new Set([1, last, sof.page - 1, sof.page, sof.page + 1].filter(p => p >= 1 && p <= last))].sort((a, b) => a - b);
    let html = `<button type="button" class="nha-pag-btn${sof.page <= 1 ? ' disabled' : ''}" onclick="sof_goTo(${sof.page - 1})" aria-label="Previous page">‹</button>`;
    nums.forEach((p, i) => {
        if (i > 0 && p - nums[i - 1] > 1) html += '<span class="nha-pag-ellipsis">…</span>';
        html += `<button type="button" class="nha-pag-btn${p === sof.page ? ' active' : ''}" onclick="sof_goTo(${p})">${p}</button>`;
    });
    html += `<button type="button" class="nha-pag-btn${sof.page >= last ? ' disabled' : ''}" onclick="sof_goTo(${sof.page + 1})" aria-label="Next page">›</button>`;
    box.innerHTML = html;
}

function sof_goTo(p) {
    const last = Math.max(1, Math.ceil(sof_tabRows().length / sof.limit));
    if (p < 1 || p > last) return;
    sof.page = p;
    sof_renderTable();
}

function sof_render() {
    sof_renderTabs();
    sof_renderCards();
    sof_renderInfo();
    sof_renderTable();
}

/* ── Statement (PDF) ────────────────────────────────────────── */
// The Status of Funds of ONE SARO: a click on a SARO row opens it (the Print Statement button of the header opens it on the first SARO of the list). It lists the SAROs for the picker,
// loads the statement of the one clicked and shows the PDF the server renders for it (POST /print/sof). The Region filter re-loads the statement with only that RC's RFAs / LAAs.
// The preview IS the PDF — Print and Download PDF use it. sof.rp.seq is bumped by every load and by closing, so an answer that arrives late is dropped.
function sof_rpMsg(text, isErr) {
    const el = $sof('sof-rp-msg');
    el.hidden = !text;
    el.textContent = text || '';
    el.classList.toggle('err', !!isErr);
}
// The dialog's title: the report picked and the SARO's number
function sof_rpTitle(ref) {
    sof.rp.ref = ref;
    $sof('sof-rp-title').textContent = SOF_REPORTS[sof.rp.kind].title + ' — ' + ref;
}
function sof_rpReady(on) { $sof('sof-rp-print').disabled = $sof('sof-rp-download').disabled = !on; }
// Download Excel needs the statement (rp.stmt), not the PDF: it is on from the moment the statement is loaded, off while another one is being loaded, and off while its own file is being prepared
function sof_rpExcelReady(on) { sof.rp.excelOn = on; sof_rpExcelSync(); }
function sof_rpExcelSync() { $sof('sof-rp-excel').disabled = !sof.rp.excelOn || sof.rp.xlBusy; }
function sof_xlMsg(text) { const el = $sof('sof-rp-xmsg'); el.hidden = !text; el.textContent = text || ''; }
function sof_rpRelease() {
    const rp = sof.rp, frame = $sof('sof-rp-frame');
    if (rp.url) URL.revokeObjectURL(rp.url);
    rp.url = null; rp.file = null;
    frame.hidden = true; frame.removeAttribute('src');
}
// The API wants the JWT PHPMaker puts on the page for a POST (the GETs above go by the session, as the rest of this page does)
function sof_jwtHeaders() {
    const t = window.ew && window.ew.API_JWT_TOKEN;
    return t ? { 'X-Authorization': 'Bearer ' + t } : {};
}

async function sof_openReport(saroId, opener) {
    const rp = sof.rp, my = ++rp.seq;
    const picked = saroId !== undefined && saroId !== null && saroId !== '';   // a SARO row was clicked (else: the header button)
    rp.opener = opener || null;
    rp.saros = []; rp.saroId = ''; rp.rcId = ''; rp.stmt = null;
    rp.ded = {}; clearTimeout(rp.dedTimer); rp.dedTimer = null;   // what was typed belongs to the SARO it was typed for
    rp.unit = SOF_UNITS[sof.unit] ? sof.unit : 'P'; $sof('sof-rp-unit').value = rp.unit;   // the statement opens in the Amount Unit the page is on
    const row = picked ? sof.rows.find(r => String(r.id) === String(saroId)) : null;
    rp.kind = 'SOF'; $sof('sof-rp-kind').value = 'SOF'; sof_dedSync();   // every opening starts on the Status of Funds statement
    sof_rpTitle(row ? (row.reference || '#' + row.id) : 'Statement');
    $sof('sof-rp-saro').innerHTML = '<option value="">Loading…</option>';
    $sof('sof-rp-saro').disabled = true;
    $sof('sof-rp-rc').innerHTML = '<option value="">All Regions</option>';
    $sof('sof-rp-rc').disabled = true;
    $sof('sof-rp-info').textContent = '';
    sof_rpRelease(); sof_rpReady(false); sof_rpExcelReady(false); sof_xlMsg(''); sof_rpMsg('Loading the SAROs…');
    $sof('sof-rp-ov').classList.add('open');
    $sof('sof-rp-close').focus();

    try {
        // a row clicked: every SARO is listed, so the picker can move to another one; the header button: the SAROs of the Fiscal Year the page is on
        const year = picked ? '' : sof.f.year;
        const json = await sof_api(SOF_U.saros + (year ? '?fiscal_year=' + encodeURIComponent(year) : ''));
        if (my !== rp.seq) return;
        rp.saros = json.data || [];
        const sel = $sof('sof-rp-saro');
        if (!rp.saros.length) {
            sel.innerHTML = '<option value="">No SARO</option>';
            sof_rpMsg('There is no SARO' + (year ? ' in FY ' + year : '') + ' to print a statement for.');
            return;
        }
        if (picked && !rp.saros.some(x => String(x.id) === String(saroId))) {
            sel.innerHTML = '<option value="">—</option>';
            sof_rpMsg('This SARO is not in the registry any more. Refresh the page.', true);
            return;
        }
        // the RFAs / LAAs charged to a SARO on their own form are counted in its option, so the SARO that has some is easy to tell
        sel.innerHTML = rp.saros.map(x => `<option value="${sof_esc(x.id)}">${sof_esc((x.reference || '#' + x.id) + (x.fiscal_year ? ' · FY ' + x.fiscal_year : '') + (x.connected ? ` · ${x.connected} RFA / LAA connected` : '') + (x.description ? ' — ' + sof_clip(x.description, 70) : ''))}</option>`).join('');
        sel.disabled = false;
        rp.saroId = String(picked ? saroId : rp.saros[0].id);
        sel.value = rp.saroId;
        await sof_rpLoad();
    } catch (e) {
        if (my === rp.seq) sof_rpMsg('Could not load the SAROs: ' + e.message, true);
    }
}

// The line above the PDF. "… : 5 listed (3 connected to this SARO) …" — a connected RFA / LAA is the SARO's own, the rest are matched (see the basis); the unit is the one picked
function sof_rpInfo() {
    const d = sof.rp.stmt;
    if (!d) return;
    if (sof.rp.kind === 'DUE') {   // the List of Due and Demandable Accounts Payable: what is still unpaid, less what is withheld
        const obs = d.obligations || [], listed = obs.filter(o => Math.abs(sof_dedGross(o)) >= 0.005 || Math.abs(sof_dedNet(o)) >= 0.005).length, typed = obs.filter(o => Object.keys(sof_dedOf(o)).length).length;
        $sof('sof-rp-info').textContent = d.note || `${d.basis}: ${obs.length} obligated, ${listed} listed (still due, or with a deduction)${d.rc_name ? ' for ' + d.rc_name : ''}. Gross Amount = Obligation − Payment; Net Amount = Gross − Tax − Other Deductions${typed ? ` (typed for ${typed})` : ' (none typed yet — blank means none)'}; amounts in ${(SOF_UNITS[sof.rp.unit] || SOF_UNITS.P).words}.`;
        return;
    }
    const nConn = (d.obligations || []).filter(o => o.connected).length;
    $sof('sof-rp-info').textContent = d.note || (`${d.basis}: ${d.obligations.length} listed${nConn ? ` (${nConn} connected to this SARO)` : ''}${d.rc_name ? ' for ' + d.rc_name : ''}. Disbursed = released vouchers; amounts in ${(SOF_UNITS[sof.rp.unit] || SOF_UNITS.P).words}.`);
}

/* The deductions of the Due and Demandable report: Tax, 10% Ret. and Liquidation of Mobilization Fee, typed in pesos for each RFA / LAA as on the client's sheet (FIMS keeps none of them — the sheet's
   10% Ret. is `=Obligation*0.1` typed on the rows it applies to, and it can sit on a fully paid LAA). They are kept in sof.rp.ded, by RFA / LAA (allocation_id), for as long as the dialog stays on that
   SARO: another report, Amount Unit or Region keeps them; another SARO or a new opening clears them. Only the DUE report is sent them (sof_rpBody); the server works out Gross and Net. */
const SOF_DED_FIELDS = ['tax', 'retention', 'mobilization'];
const SOF_DED_LABELS = { tax: 'Tax', retention: '10% Ret.', mobilization: 'Liquidation of Mobilization Fee' };
function sof_dedKey(o) { return o.allocation_id != null && o.allocation_id !== '' ? String(o.allocation_id) : [o.type, o.number, o.payee].join('|'); }
function sof_dedOf(o) { return sof.rp.ded[sof_dedKey(o)] || {}; }
function sof_dedFind(key) { return ((sof.rp.stmt && sof.rp.stmt.obligations) || []).find(o => sof_dedKey(o) === key); }
function sof_dedNum(v) { const n = parseFloat(v); return isFinite(n) ? n : 0; }
function sof_dedRound(n) { return Math.round(n * 100) / 100; }
function sof_dedMoney(n) { const a = Math.abs(n).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 }); return n <= -0.005 ? '(' + a + ')' : a; }   // a negative in brackets, as the sheet
function sof_dedGross(o) { return sof_dedRound(sof_dedNum(o.obligated) - sof_dedNum(o.disbursed)); }
function sof_dedNet(o) { const x = sof_dedOf(o); return sof_dedRound(sof_dedGross(o) - (x.tax || 0) - (x.retention || 0) - (x.mobilization || 0)); }
// the obligation as the server is sent it: with the Tax / deductions typed for it
function sof_dedApply(o) {
    const x = sof_dedOf(o), out = { ...o };
    SOF_DED_FIELDS.forEach(f => { if (x[f] > 0) out[f] = x[f]; });
    return out;
}
function sof_dedErr(text) { $sof('sof-rp-ded-err').textContent = text || ''; }
// The panel is for the DUE report, once its statement is loaded and has an RFA / LAA
function sof_dedSync() {
    const rp = sof.rp;
    $sof('sof-rp-ded').hidden = !(rp.kind === 'DUE' && rp.excelOn && rp.stmt && (rp.stmt.obligations || []).length);
}
// One row for every RFA / LAA of the statement — the fully paid ones too: the sheet puts a 10% Ret. on a paid LAA (and its Net goes negative)
function sof_dedRender() {
    const d = sof.rp.stmt;
    $sof('sof-rp-ded-body').innerHTML = ((d && d.obligations) || []).map(o => {
        const x = sof_dedOf(o);
        const inp = f => `<input type="text" inputmode="decimal" autocomplete="off" class="sof-ded-in" data-f="${f}" placeholder="0.00" value="${x[f] > 0 ? sof_dedMoney(x[f]) : ''}" aria-label="${sof_esc(SOF_DED_LABELS[f] + ' of ' + (o.number || 'this obligation'))}">`;
        const gross = `Obligation ${sof_dedMoney(sof_dedNum(o.obligated))} − Payment ${sof_dedMoney(sof_dedNum(o.disbursed))}`;   // the Payment is not a column here: it is what the Gross is worked from
        return `<tr data-k="${sof_esc(sof_dedKey(o))}"><td>${sof_esc(o.number || '')}</td><td class="sof-ded-cr">${sof_esc(o.payee || '')}</td>`
            + `<td class="num">${sof_dedMoney(sof_dedNum(o.obligated))}</td><td class="num" title="${sof_esc(gross)}">${sof_dedMoney(sof_dedGross(o))}</td>`
            + `<td class="num">${inp('tax')}</td>`
            + `<td class="num">${inp('retention')}<span class="sof-ded-pct" role="button" tabindex="0" title="Fill in 10% of the obligation, as the client's sheet does (Obligation × 0.1). Click again to take it off.">10%</span></td>`
            + `<td class="num">${inp('mobilization')}</td>`
            + `<td class="num"><span class="sof-ded-net">${sof_dedMoney(sof_dedNet(o))}</span></td></tr>`;
    }).join('');
    sof_dedErr('');
}
function sof_dedSet(o, f, n) {
    const rp = sof.rp, k = sof_dedKey(o), x = rp.ded[k] || (rp.ded[k] = {});
    if (n > 0) x[f] = n; else delete x[f];
    if (!Object.keys(x).length) delete rp.ded[k];
}
// A figure was typed: the row's Net follows, and the report is printed again a moment later (several fields can be typed in a row first)
function sof_dedQueue(tr, o) {
    const rp = sof.rp;
    if (tr && o) tr.querySelector('.sof-ded-net').textContent = sof_dedMoney(sof_dedNet(o));
    sof_rpReady(false); sof_xlMsg('');   // the PDF on the screen is no longer the one asked for
    sof_rpInfo();
    clearTimeout(rp.dedTimer);
    rp.dedTimer = setTimeout(sof_dedRedo, 450);
}
async function sof_dedRedo() {
    const rp = sof.rp;
    rp.dedTimer = null;
    if (rp.kind !== 'DUE' || !rp.stmt || !rp.excelOn) return;   // another report was picked, or a statement is loading: that prints it
    await sof_rpRePdf('Preparing the report…', 'Could not prepare the report: ');
}
function sof_dedChange(input) {
    const tr = input.closest('tr'), o = tr && sof_dedFind(tr.dataset.k), f = input.dataset.f;
    if (!o || !SOF_DED_FIELDS.includes(f)) return;
    const raw = input.value.replace(/[\s,₱]/g, '');
    if (raw !== '' && !/^(\d+\.?\d*|\.\d+)$/.test(raw)) {   // not an amount: said, marked, and not taken
        input.classList.add('bad');
        sof_dedErr(`${SOF_DED_LABELS[f]} of ${o.number || 'this obligation'}: enter an amount in pesos, 0 or more (for example 1,861,561.98).`);
        return;
    }
    input.classList.remove('bad'); sof_dedErr('');
    const n = raw === '' ? 0 : sof_dedRound(parseFloat(raw));
    sof_dedSet(o, f, n);
    input.value = n > 0 ? sof_dedMoney(n) : '';
    sof_dedQueue(tr, o);
}
// "10%": the retention of the row = 10% of its OBLIGATION (the sheet's `=I*0.1`); a second click takes it off
function sof_dedPct(tr) {
    const o = tr && sof_dedFind(tr.dataset.k);
    if (!o) return;
    const pct = sof_dedRound(sof_dedNum(o.obligated) * 0.1), n = Math.abs((sof_dedOf(o).retention || 0) - pct) < 0.005 ? 0 : pct;
    sof_dedSet(o, 'retention', n);
    const input = tr.querySelector('[data-f="retention"]');
    input.value = n > 0 ? sof_dedMoney(n) : ''; input.classList.remove('bad'); sof_dedErr('');
    sof_dedQueue(tr, o);
}
function sof_dedClear() {
    sof.rp.ded = {};
    sof_dedRender();
    sof_dedQueue();
}

// The statement it already has printed again — a different Amount Unit, another report, or Tax / deductions typed (nothing is loaded again): the PDF on the screen is dropped and asked for anew
async function sof_rpRePdf(msg, errPrefix) {
    const rp = sof.rp, my = ++rp.seq;
    clearTimeout(rp.dedTimer); rp.dedTimer = null;
    sof_rpRelease(); sof_rpReady(false); sof_xlMsg(''); sof_rpMsg(msg);
    sof_rpInfo();
    try {
        await sof_rpPdf(my);
    } catch (e) {
        if (my === rp.seq) sof_rpMsg(errPrefix + e.message, true);
    }
}

// A different Amount Unit: the statement it already has is printed again in that unit (nothing is loaded again)
async function sof_rpUnit(unit) {
    const rp = sof.rp;
    rp.unit = SOF_UNITS[unit] ? unit : 'P';
    if (!rp.stmt || !rp.excelOn) return;   // none yet, or another one is still loading (a re-render now would cancel that load): sof_rpPdf reads the unit when it gets there
    await sof_rpRePdf('Preparing the statement…', 'Could not prepare the statement: ');
}

// A different report: the statement it already has is printed again as that report (nothing is loaded again) — the title, the line above the PDF, Print, Download PDF and Download Excel follow it
async function sof_rpKind(kind) {
    const rp = sof.rp;
    rp.kind = SOF_REPORTS[kind] ? kind : 'SOF';
    if (rp.ref) sof_rpTitle(rp.ref);
    sof_dedSync();   // the Tax / deductions panel belongs to the DUE report
    if (!rp.stmt || !rp.excelOn) return;   // none yet, or another one is still loading: sof_rpPdf reads the report when it gets there
    await sof_rpRePdf('Preparing the report…', 'Could not prepare the report: ');
}

// Loads the statement of the SARO / RC picked, refreshes the RC options, then renders the PDF
async function sof_rpLoad() {
    const rp = sof.rp, my = ++rp.seq;
    sof_rpRelease(); sof_rpReady(false); sof_rpExcelReady(false); sof_xlMsg(''); sof_rpMsg('Preparing the statement…');
    clearTimeout(rp.dedTimer); rp.dedTimer = null; sof_dedSync();   // a typed figure waiting to be printed is moot: this statement is printed when it arrives
    try {
        const json = await sof_api(SOF_U.stmt(rp.saroId) + (rp.rcId ? '?rc_id=' + encodeURIComponent(rp.rcId) : ''));
        if (my !== rp.seq) return;
        const d = rp.stmt = json.data;
        // the spreadsheet is built from the statement, so it can be had while the PDF is still being prepared (or if that fails)
        sof_rpExcelReady(true);
        sof_dedRender(); sof_dedSync();
        sof_rpTitle(d.saro.reference || '#' + d.saro.id);

        const rcs = d.rcs || [], rcSel = $sof('sof-rp-rc');
        rcSel.innerHTML = '<option value="">All Regions</option>' + rcs.map(rc => `<option value="${sof_esc(rc.rc_id)}">${sof_esc(rc.rc_name)} (${rc.count})</option>`).join('');
        rcSel.value = rp.rcId;
        rcSel.disabled = !rcs.length;

        sof_rpInfo();
        await sof_rpPdf(my);
    } catch (e) {
        if (my === rp.seq) sof_rpMsg('Could not load the statement: ' + e.message, true);
    }
}

// What the server prints a statement from — the PDF (POST /print/sof) and the spreadsheet (POST /print/sof/excel) take the same payload, so they are the same statement in the same Amount Unit
function sof_rpBody(d) {
    const obs = sof.rp.kind === 'DUE' ? (d.obligations || []).map(sof_dedApply) : d.obligations;   // only the DUE report has Tax / deductions
    return { saro: d.saro, ncas: d.ncas, obligations: obs, rc_name: d.rc_name, note: d.note, unit: sof.rp.unit };
}

async function sof_rpPdf(my) {
    const rp = sof.rp, d = rp.stmt;
    const json = await sof_api(SOF_REPORTS[rp.kind].print, {
        method: 'POST', headers: sof_jwtHeaders(),
        body: JSON.stringify({ format: 'pdf', ...sof_rpBody(d) }),
    });
    if (my !== rp.seq) return;
    const bin = atob(json.data), bytes = new Uint8Array(bin.length);
    for (let i = 0; i < bin.length; i++) bytes[i] = bin.charCodeAt(i);
    rp.file = { blob: new Blob([bytes], { type: json.mime || 'application/pdf' }), filename: json.filename || 'Status-of-Funds.pdf' };
    rp.url = URL.createObjectURL(rp.file.blob);

    const frame = $sof('sof-rp-frame');
    frame.src = rp.url + '#toolbar=0&navpanes=0';   // the viewer's own toolbar is hidden: Print / Download PDF are above
    frame.hidden = false;
    sof_rpMsg('');
    sof_rpReady(true);
}

// Prints the PDF shown; if the browser will not print from the frame, it is opened in a tab (its viewer prints)
function sof_printReport() {
    const frame = $sof('sof-rp-frame');
    try {
        frame.contentWindow.focus();
        frame.contentWindow.print();
    } catch (e) {
        if (sof.rp.url) window.open(sof.rp.url, '_blank');
    }
}

// Hands a file to the browser's download
function sof_saveFile(blob, filename) {
    const a = document.createElement('a');
    const url = URL.createObjectURL(blob);
    a.href = url; a.download = filename;
    document.body.appendChild(a); a.click(); a.remove();
    setTimeout(() => URL.revokeObjectURL(url), 1000);
}

function sof_downloadReport() {
    const f = sof.rp.file;
    if (f) sof_saveFile(f.blob, f.filename);
}

// The statement on the screen as an Excel file. The payload is taken when the button is clicked (the SARO / Region / Amount Unit as they are then); a failure is said above the PDF, which stays.
async function sof_downloadExcel() {
    const rp = sof.rp, d = rp.stmt;
    if (!d || !rp.excelOn || rp.xlBusy) return;
    const body = sof_rpBody(d), url = SOF_REPORTS[rp.kind].excel;   // the report on the screen at the click
    rp.xlBusy = true; sof_rpExcelSync(); sof_xlMsg('');
    try {
        const json = await sof_api(url, { method: 'POST', headers: sof_jwtHeaders(), body: JSON.stringify(body) });
        const bin = atob(json.data), bytes = new Uint8Array(bin.length);
        for (let i = 0; i < bin.length; i++) bytes[i] = bin.charCodeAt(i);
        sof_saveFile(new Blob([bytes], { type: json.mime || 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' }), json.filename || 'Status-of-Funds.xlsx');
    } catch (e) {
        sof_xlMsg('Could not prepare the Excel file: ' + e.message);
    } finally {
        rp.xlBusy = false; sof_rpExcelSync();
    }
}

function sof_closeReport() {
    const rp = sof.rp;
    rp.seq++;
    clearTimeout(rp.dedTimer); rp.dedTimer = null;
    sof_rpRelease();
    $sof('sof-rp-ov').classList.remove('open');
    if (rp.opener && document.body.contains(rp.opener)) rp.opener.focus();
    rp.opener = null;
}

/* ── Loading the register ───────────────────────────────────── */
async function sof_load() {
    const my = ++sof.seq;
    sof_hideError();
    try {
        const json = await sof_api(SOF_U.list);
        if (my !== sof.seq) return;
        const d = json.data || {};
        sof.rows = (d.rows || []).map(r => ({
            ...r,
            _hay: [r.reference, r.description, r.kind_label, ...r.projects.flatMap(p => [p.code, p.name]), ...r.programs.flatMap(p => [p.code, p.name])].join('\n').toLowerCase(),
        }));
        sof.options = d.options || sof.options;
        sof.loaded = true;
        sof_fillOptions();
        sof_setUpdated();
    } catch (e) {
        if (my !== sof.seq) return;
        sof.rows = []; sof.loaded = true;
        sof_showError('Could not load the funds: ' + e.message);
    }
    sof_render();
}

/* ── Events ─────────────────────────────────────────────────── */
function sof_setTab(tab, push) {
    if (!SOF_KINDS[tab]) return;
    sof.tab = tab; sof.page = 1;
    if (push && window.history && history.replaceState) history.replaceState(null, '', '#' + tab);
    sof_render();
}

function sof_resetFilters() {
    sof.f = { year: '', region: '', program: '', project: '', search: '' };
    sof.unit = 'P'; $sof('sof-unit').value = 'P';
    $sof('sof-search').value = '';
    $sof('sof-search-clear').hidden = true;
    sof_fillOptions();
    sof.page = 1;
    sof_render();
}

function sof_bind() {
    $sof('sof-refresh').addEventListener('click', async () => {
        const btn = $sof('sof-refresh');
        btn.classList.add('loading');
        try { await sof_load(); } finally { btn.classList.remove('loading'); }
    });

    $sof('sof-tabs').addEventListener('click', e => {
        const b = e.target.closest('.nha-tab');
        if (b) sof_setTab(b.dataset.tab, true);
    });

    const onFilter = (id, key, after) => $sof(id).addEventListener('change', e => { sof.f[key] = e.target.value; if (after) after(); sof.page = 1; sof_render(); });
    onFilter('sof-year', 'year');
    onFilter('sof-region', 'region');
    onFilter('sof-program', 'program', sof_fillProjects);
    onFilter('sof-project', 'project');

    // the Amount Unit only changes how the amounts are shown, so the page stays where it is
    $sof('sof-unit').innerHTML = Object.entries(SOF_UNITS).map(([k, u]) => `<option value="${k}">${sof_esc(u.opt)}</option>`).join('');
    $sof('sof-unit').value = sof.unit;
    $sof('sof-unit').addEventListener('change', e => { sof.unit = SOF_UNITS[e.target.value] ? e.target.value : 'P'; sof_render(); });

    let timer = null;
    $sof('sof-search').addEventListener('input', e => {
        $sof('sof-search-clear').hidden = !e.target.value;
        clearTimeout(timer);
        timer = setTimeout(() => { sof.f.search = e.target.value.trim(); sof.page = 1; sof_render(); }, 200);
    });
    $sof('sof-search-clear').addEventListener('click', () => {
        $sof('sof-search').value = ''; $sof('sof-search-clear').hidden = true;
        sof.f.search = ''; sof.page = 1; sof_render();
    });
    $sof('sof-limit').addEventListener('change', e => { sof.limit = parseInt(e.target.value, 10) || 10; sof.page = 1; sof_render(); });
    $sof('sof-reset').addEventListener('click', sof_resetFilters);

    // a click anywhere on a SARO row → its Status of Funds statement (the rows are drawn again by every filter, so the click is caught on the table body). Not while the user is selecting text
    // in the row (to copy a reference or a description); the TOTAL row and the other tabs' rows have no data-id.
    $sof('sof-tbody').addEventListener('click', e => {
        const tr = e.target.closest('tr[data-id]');
        if (!tr) return;
        const sel = window.getSelection ? window.getSelection() : null;
        if (sel && !sel.isCollapsed && tr.contains(sel.anchorNode)) return;
        sof_openReport(tr.dataset.id, tr.querySelector('.nha-reg-link'));
    });
    // the keyboard: Enter / Space on a focused SARO ID (a span with role=button, so it has to do what a button does)
    $sof('sof-tbody').addEventListener('keydown', e => {
        const b = e.target.closest('.nha-reg-link');
        if (!b || (e.key !== 'Enter' && e.key !== ' ')) return;
        e.preventDefault();
        sof_openReport(b.closest('tr').dataset.id, b);
    });

    // the header button: the statement of the first SARO of the list (the picker in the dialog moves to any other)
    $sof('sof-report-open').addEventListener('click', () => sof_openReport());
    $sof('sof-rp-close').addEventListener('click', sof_closeReport);
    $sof('sof-rp-print').addEventListener('click', sof_printReport);
    $sof('sof-rp-download').addEventListener('click', sof_downloadReport);
    $sof('sof-rp-excel').addEventListener('click', sof_downloadExcel);
    // a different SARO starts again with every RC; a different RC keeps the SARO
    $sof('sof-rp-saro').addEventListener('change', e => { sof.rp.saroId = e.target.value; sof.rp.rcId = ''; sof.rp.ded = {}; if (sof.rp.saroId) sof_rpLoad(); });
    $sof('sof-rp-rc').addEventListener('change', e => { sof.rp.rcId = e.target.value; sof_rpLoad(); });
    $sof('sof-rp-unit').innerHTML = Object.entries(SOF_UNITS).map(([k, u]) => `<option value="${k}">${sof_esc(u.opt)}</option>`).join('');
    $sof('sof-rp-unit').addEventListener('change', e => sof_rpUnit(e.target.value));
    $sof('sof-rp-kind').innerHTML = Object.entries(SOF_REPORTS).map(([k, r]) => `<option value="${k}">${sof_esc(r.label)}</option>`).join('');
    $sof('sof-rp-kind').addEventListener('change', e => sof_rpKind(e.target.value));
    const dedBody = $sof('sof-rp-ded-body');   // the Tax / deductions of the DUE report: a field changed, "10%" clicked (or Enter / Space on it), Clear all
    dedBody.addEventListener('change', e => { if (e.target.matches('.sof-ded-in')) sof_dedChange(e.target); });
    dedBody.addEventListener('click', e => { const p = e.target.closest('.sof-ded-pct'); if (p) sof_dedPct(p.closest('tr')); });
    dedBody.addEventListener('keydown', e => { if ((e.key === 'Enter' || e.key === ' ') && e.target.matches('.sof-ded-pct')) { e.preventDefault(); sof_dedPct(e.target.closest('tr')); } });
    $sof('sof-rp-ded-clear').addEventListener('click', sof_dedClear);
    $sof('sof-rp-ov').addEventListener('click', e => { if (e.target === e.currentTarget) sof_closeReport(); });   // the dim area around the box
    document.addEventListener('keydown', e => { if (e.key === 'Escape' && $sof('sof-rp-ov').classList.contains('open')) sof_closeReport(); });
}

/* ── Bootstrap ──────────────────────────────────────────────── */
// ?saro=<id> (a link from Monitoring → Fund Utilization Monitoring): the SARO tab, with the statement of that SARO open and selected. It does not wait for the register (the slow part) — the
// dialog asks for the SAROs and the statement itself; a SARO that is not there any more says so in it. The parameter is taken off the address, the rest of it (and the #tab) is kept.
function sof_openFromLink() {
    const url = new URL(window.location.href);
    const id = (url.searchParams.get('saro') || '').trim();
    if (!url.searchParams.has('saro')) return;
    url.searchParams.delete('saro');
    if (window.history && history.replaceState) history.replaceState(null, '', url.pathname + url.search + url.hash);
    if (!/^\d+$/.test(id)) return;
    sof.tab = 'SARO';
    sof_openReport(id);
}

async function sof_boot() {
    sof_bind();
    const hash = (location.hash || '').replace('#', '').toUpperCase();
    if (SOF_KINDS[hash]) sof.tab = hash;
    sof_openFromLink();
    sof_render();
    await sof_load();
}

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', sof_boot);
} else {
    sof_boot();
}
</script>
