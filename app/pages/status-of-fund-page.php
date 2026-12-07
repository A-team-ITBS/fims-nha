<?php

namespace PHPMaker2024\FIMS;

/**
 * status-of-fund-page.php — "Status of Funds": where each fund source stands — what is available, what has been disbursed —
 * with the SARO / NCA (or Trust Fund) records behind it. Sidebar: Registry → Status of Funds. Read-only.
 *
 * There is no fund-source master table in FIMS, so a fund source is one of three groups: NG Subsidy (the SARO + NCA records, and the budget lines whose Type of Fund is
 * NG Support), Trust Funds (the Trust Fund + OR records, and the TRUST FUND budget lines) and Corporate Receipts (the CORPORATE RECEIPT budget lines — FIMS keeps no receipts
 * record for them, so what is "available" is their approved budget). There is no Supplemental source: a supplemental budget's lines count where their Type of Fund says.
 * What each figure means is written up in app/services/StatusOfFundService.php. Disbursed = what the RELEASED disbursement vouchers have paid,
 * each counted once: through the SARO it is linked to, or — with no SARO — through the RFA / LAA it is connected to (by the Type of Fund of the budget line it
 * drew from). Trust Funds and Corporate Receipts have no SARO, so their Disbursed is "—" until an RFA / LAA of their type of fund has a released voucher.
 * A released voucher that is counted nowhere is said so, above the table (#sof-gap): it needs a SARO, or an RFA / LAA with a Type of Fund.
 *
 * Two views in one page, switched in place (no reload; the URL hash holds the fund source, #NG / #TRUST / #CORP):
 *   Overview  one row per fund source — Funds available, Disbursed, Balance, Utilization — and the Print Statement button
 *   Detail    one fund source: its cards, the per-Program split (or per Trust Fund), and — NG Subsidy only — the SARO → NCA tree table (the look of
 *             saro-registry-page.php, without its Actions column and entry forms: this page only reads)
 *
 * Data comes from the FIMS API only:
 *   /status_of_fund/overview  /status_of_fund/source/{key}   (app/routes/status_of_fund.php)
 *   /fund_tracking/list                                      (the tree table; app/routes/fund_tracking.php)
 *
 * The Statement opens as a modal: the Status of Funds of ONE SARO (the client's `for print` sheet — the SARO and its NCAs, then the RFAs / LAAs obligated under it with
 * what has been disbursed against each, and the balance), optionally limited to one RC (shown as "Region" on the page and the PDF). It is PDF only: the preview is the PDF the server renders
 * (POST /print/sof → StatusOfFundPrintService) and Print / Download PDF use that same file. The RFAs / LAAs listed are, first, the ones CONNECTED to the SARO — its number picked on
 * the RFA form (SARO section, budget_allocation.fund_tracking_id) — which are exact and count whatever their Sub-Program; the SARO picker says how many each SARO has, and the
 * info line under the filters how many of the listed rows are connected. Besides them: the RFAs / LAAs on the budget lines of the supplemental budgets linked to the SARO, or — a
 * SARO with none — those that name no SARO matched by its Sub-Program (see StatusOfFundService::loadObligations()). There is no Excel / CSV version.
 *   /status_of_fund/saros  /status_of_fund/statement/{id}?rc_id=
 */
@session_start();
$_sof_api = Config('API.FIMS_URL');
?>

<link rel="stylesheet" href="/_shared/css/nha-fims.css?v=<?= @filemtime($_SERVER['DOCUMENT_ROOT'] . '/_shared/css/nha-fims.css') ?>" />

<style>
    #sof-root { --sof-line: color-mix(in srgb, var(--afims-success, #11A752) 50%, transparent); }

    /* ── Summary cards: grow with the amount instead of clipping it ── */
    #sof-root .nha-summary { display: flex; flex-wrap: wrap; gap: 14px; }
    #sof-root .nha-summary > .nha-sc { flex: 1 1 230px; min-width: 230px; }
    #sof-root .nha-sc-val { white-space: nowrap; font-size: 22px; }

    /* ── Breadcrumb + fund-source chips (detail view) ── */
    #sof-root .sof-crumb { display: flex; align-items: center; gap: 8px; margin: 0 0 12px; font-size: 12px; color: var(--afims-text-muted, #62657E); }
    #sof-root .sof-crumb a { color: inherit; text-decoration: none; cursor: pointer; }
    #sof-root .sof-crumb a:hover { text-decoration: underline; }
    #sof-root .sof-crumb b { color: var(--afims-heading, #000E3E); }
    #sof-root .sof-chips { display: flex; flex-wrap: wrap; gap: 8px; margin: 0 0 16px; }
    #sof-root .sof-chip { padding: 8px 16px; border-radius: 10px; border: 1px solid var(--afims-border, #E4ECF2); background: var(--afims-surface, #FFFFFF);
        font-size: 13px; font-family: inherit; color: var(--afims-text, #1A1B21); cursor: pointer; transition: background .15s, color .15s; }
    #sof-root .sof-chip:hover { background: var(--afims-surface-subtle, #F4F7FA); }
    #sof-root .sof-chip.on { background: var(--afims-heading-fill, #000E3E); border-color: var(--afims-heading-fill, #000E3E); color: #FFFFFF; font-weight: 600; }

    /* ── Tables ── */
    #sof-root .sof-card-hd { display: flex; align-items: baseline; justify-content: space-between; gap: 12px; padding: 13px 16px; border-bottom: 1px solid var(--afims-border, #E4ECF2); }
    #sof-root .sof-card-hd h3 { margin: 0; font-size: 14.5px; font-weight: 700; color: var(--afims-heading, #000E3E); }
    #sof-root .sof-card-hd span { font-size: 12px; color: var(--afims-text-muted, #62657E); }
    #sof-root .sof-sec { margin-top: 16px; }
    #sof-root .sof-tbl { min-width: 760px; }
    #sof-root .sof-tbl .sof-num { font-family: 'IBM Plex Mono', monospace; text-align: right; white-space: nowrap; }
    #sof-root .sof-amt { font-size: .85em; white-space: nowrap; }
    #sof-root .sof-tbl tr.sof-total td { background: var(--afims-surface-subtle, #F4F7FA); font-weight: 700; border-top: 2px solid var(--afims-border, #E4ECF2); color: var(--afims-heading, #000E3E); }
    #sof-root .sof-name { font-weight: 600; color: var(--afims-heading, #000E3E); }
    #sof-root .sof-empty { text-align: center; color: var(--afims-text-disabled, #A9AAB8); padding: 32px; font-size: 13px; }
    #sof-root .sof-dash { color: var(--afims-text-disabled, #A9AAB8); }
    #sof-root .sof-foot { padding: 10px 16px; border-top: 1px solid var(--afims-border, #E4ECF2); font-size: 12px; color: var(--afims-text-muted, #62657E);
        display: flex; justify-content: space-between; gap: 12px; flex-wrap: wrap; }

    /* utilization bar */
    #sof-root .sof-ub { display: flex; align-items: center; gap: 8px; min-width: 130px; }
    #sof-root .sof-bar { flex: 1; height: 7px; border-radius: 99px; background: #E7ECF4; overflow: hidden; }
    #sof-root .sof-bar span { display: block; height: 100%; border-radius: 99px; background: var(--afims-primary, #0035A9); }
    #sof-root .sof-ub em { font-style: normal; font-family: 'IBM Plex Mono', monospace; font-size: 11.5px; color: var(--afims-text-muted, #62657E); width: 46px; text-align: right; }

    /* row icons */
    #sof-root .sof-act { display: flex; gap: 6px; justify-content: flex-end; }
    #sof-root .sof-ib { width: 30px; height: 30px; border-radius: 7px; border: 1px solid var(--afims-border, #E4ECF2); display: flex; align-items: center; justify-content: center;
        background: var(--afims-surface, #FFFFFF); color: var(--afims-heading, #000E3E); cursor: pointer; padding: 0; transition: background .15s; }
    #sof-root .sof-ib:hover { background: var(--afims-surface-subtle, #F4F7FA); }
    #sof-root .sof-ib svg { width: 14px; height: 14px; }
    #sof-root .sof-row-click { cursor: pointer; }
    #sof-root .sof-row-click:hover td { background: var(--afims-surface-subtle, #F4F7FA); }

    /* ── Tree table: a SARO is the strong parent row, the NCAs released under it the recessed rows below it (as saro-registry-page.php) ── */
    #sof-root .sof-tree { min-width: 1100px; }
    #sof-root .sof-tree .sof-desc { display: -webkit-box; -webkit-line-clamp: 3; -webkit-box-orient: vertical; overflow: hidden; max-width: 320px;
        font-size: 12px; white-space: normal; overflow-wrap: anywhere; }
    #sof-root .sof-parent { --sof-row-bg: var(--afims-surface, #FFFFFF); }
    #sof-root .sof-parent > td, #sof-root .sof-child > td { background: var(--sof-row-bg); }
    #sof-root .sof-parent.has-kids { cursor: pointer; }
    #sof-root .sof-parent:hover { --sof-row-bg: var(--afims-surface-subtle, #F4F7FA); }
    #sof-root .sof-parent > td:first-child { vertical-align: top; white-space: nowrap; }
    #sof-root .sof-parent .sof-ref { font-size: 13px; font-weight: 700; }
    #sof-root .sof-parent.expanded { --sof-row-bg: color-mix(in srgb, var(--afims-primary-soft, #E6EBF6) 90%, var(--afims-primary, #0035A9)); }
    #sof-root .sof-parent.expanded > td { border-bottom: none; }
    #sof-root .sof-parent.expanded:hover { --sof-row-bg: color-mix(in srgb, var(--afims-primary-soft, #E6EBF6) 80%, var(--afims-primary, #0035A9)); }
    #sof-root .sof-parent.expanded > td:first-child { position: relative; box-shadow: inset 4px 0 0 var(--afims-primary, #0035A9); }
    #sof-root .sof-parent.expanded > td:first-child::after { content: ''; position: absolute; left: 26px; top: 34px; bottom: -1px; width: 2px; background: var(--sof-line); }
    #sof-root .sof-ref-line { display: flex; align-items: center; }
    #sof-root .sof-ref { font-family: 'IBM Plex Mono', monospace; color: var(--afims-primary-text, #0035A9); }
    #sof-root .sof-tags { display: flex; flex-wrap: wrap; gap: 6px; margin-top: 5px; padding-left: 28px; }
    #sof-root .sof-caret { display: inline-flex; align-items: center; justify-content: center; flex-shrink: 0; width: 22px; height: 22px; margin-right: 6px;
        border: 1px solid var(--afims-border, #E4ECF2); border-radius: 6px; background: var(--afims-surface, #FFFFFF); color: var(--afims-heading, #000E3E);
        transition: background .15s, color .15s, border-color .15s; }
    #sof-root .sof-caret svg { width: 12px; height: 12px; transition: transform .15s; }
    #sof-root .sof-caret.none { visibility: hidden; }
    #sof-root .sof-parent.expanded .sof-caret { background: var(--afims-heading-fill, #000E3E); border-color: var(--afims-primary, #0035A9); color: #FFFFFF; }
    #sof-root .sof-parent.expanded .sof-caret svg { transform: rotate(90deg); }
    #sof-root .sof-child { --sof-row-bg: color-mix(in srgb, var(--afims-success-soft, #DBF2E5) 14%, var(--afims-surface, #FFFFFF)); }
    #sof-root .sof-child > td { border-bottom: 1px dashed var(--afims-border, #E4ECF2); font-size: 12px; }
    #sof-root .sof-child:hover { --sof-row-bg: color-mix(in srgb, var(--afims-success-soft, #DBF2E5) 34%, var(--afims-surface, #FFFFFF)); }
    #sof-root .sof-child.last > td { border-bottom: 2px solid var(--afims-border-strong, #C5CEDA); }
    #sof-root .sof-child > td:first-child { position: relative; white-space: nowrap; box-shadow: inset 3px 0 0 var(--afims-success, #11A752); }
    #sof-root .sof-child > td:first-child::before { content: ''; position: absolute; left: 26px; top: 0; bottom: -1px; width: 2px; background: var(--sof-line); }
    #sof-root .sof-child.last > td:first-child::before { bottom: 50%; }
    #sof-root .sof-child > td:first-child::after { content: ''; position: absolute; left: 26px; top: 50%; width: 16px; height: 2px; background: var(--sof-line); }
    #sof-root .sof-child-ref { padding-left: 40px; }
    #sof-root .sof-child-ref .sof-tags { padding-left: 0; }
    #sof-root .sof-child .sof-ref { font-size: 12px; font-weight: 600; }
    #sof-root .sof-tag { display: inline-flex; align-items: center; font-size: 11px; font-weight: 600; padding: 2px 8px; border-radius: 20px; white-space: nowrap; }
    #sof-root .sof-tag-parent { background: var(--afims-primary-text, #0035A9); color: var(--afims-surface, #FFFFFF); letter-spacing: .04em; }
    #sof-root .sof-tag-count { background: var(--afims-surface, #FFFFFF); color: var(--afims-success-hover, #0C7539); box-shadow: inset 0 0 0 1px color-mix(in srgb, var(--afims-success, #11A752) 45%, transparent); }
    #sof-root .sof-tag-child { background: var(--afims-success-soft, #DBF2E5); color: var(--afims-success-hover, #0C7539); }
    #sof-root .sof-tag-none { background: var(--afims-surface-subtle, #F4F7FA); color: var(--afims-text-disabled, #A9AAB8); }

    /* ── Statement modal: the SARO / RC pickers above the PDF that will print ── */
    #sof-root .sof-rp-body { background: #E9EDF4; padding: 16px 22px 22px; }
    #sof-root .sof-rp-filters { display: flex; flex-wrap: wrap; gap: 14px; align-items: flex-end; margin: 0 0 12px; }
    #sof-root .sof-rp-filters .nha-filter-group { margin: 0; }
    #sof-root .sof-rp-info { margin: 0 0 10px; font-size: 12px; line-height: 1.5; color: var(--afims-text-muted, #62657E); }
    #sof-root .sof-rp-msg { padding: 60px 20px; text-align: center; font-size: 13px; color: var(--afims-text-muted, #62657E); }
    #sof-root .sof-rp-msg.err { color: #B42318; }
    #sof-root .sof-rp-frame { display: block; width: 100%; height: 68vh; min-height: 420px; border: 1px solid var(--afims-border, #E4ECF2); border-radius: 3px; background: #FFFFFF; }
    /* released vouchers that are counted in no fund source: why a voucher may not have changed a figure */
    #sof-root .sof-gap { margin: 0 0 14px; padding: 10px 14px; border-radius: 10px; border: 1px solid #F5D58A; background: #FFF8E6; color: #7A4B00; font-size: 12.5px; line-height: 1.55; }
    #sof-root .sof-gap strong { font-weight: 700; }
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
            <h1 class="app-page-title" id="sof-title">Status of Funds</h1>
            <p class="app-page-subtitle" id="sof-subtitle">Where each fund source stands — what is available and what has been disbursed</p>
        </div>
        <div class="app-page-header-actions">
            <button id="sof-refresh" type="button" class="nha-btn-hdr" title="Refresh">
                <svg viewBox="0 0 24 24" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/></svg>
                Refresh
            </button>
            <button id="sof-report-open" type="button" class="nha-btn-hdr nha-btn-hdr-white" title="Print the Status of Funds statement of a SARO">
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

    <!-- ── DETAIL: breadcrumb + fund-source chips ───────────── -->
    <div id="sof-detail-nav" class="no-print" style="display:none;">
        <div class="sof-crumb"><a id="sof-back">Status of Funds</a><span>›</span><b id="sof-crumb-name"></b></div>
        <div class="sof-chips" id="sof-chips"></div>
    </div>

    <!-- ── SUMMARY CARDS ──────────────────────────────────── -->
    <div class="nha-summary" id="sof-cards"></div>

    <!-- ── released vouchers counted in no fund source (sof_renderGap) ── -->
    <div class="sof-gap no-print" id="sof-gap" style="display:none;"></div>

    <!-- ── FILTERS ────────────────────────────────────────── -->
    <div class="nha-filters no-print">
        <div class="nha-filter-row">
            <div class="nha-filter-group nha-filter-group-md">
                <label class="nha-filter-label" for="sof-year">Fiscal Year</label>
                <select id="sof-year" class="nha-filter-select"><option value="">All fiscal years</option></select>
            </div>
            <div class="nha-filter-group nha-filter-group-lg" id="sof-source-group">
                <label class="nha-filter-label" for="sof-source">Fund Source</label>
                <select id="sof-source" class="nha-filter-select"><option value="">All Fund Sources</option></select>
            </div>
            <div class="nha-filter-group nha-filter-group-actions">
                <button id="sof-reset" type="button" class="nha-btn nha-btn-ghost nha-btn-sm">Reset</button>
            </div>
        </div>
    </div>

    <!-- ── OVERVIEW: the fund sources ──────────────────────── -->
    <div id="sof-overview">
        <div class="nha-table-wrap">
            <div class="sof-card-hd"><h3>Fund sources</h3><span>A summary per fund source · open one for its records · Amounts in ₱</span></div>
            <div class="nha-tbl-scroll">
                <table class="nha-tbl sof-tbl">
                    <thead>
                        <tr>
                            <th>Fund source</th>
                            <th style="text-align:right;">Funds available (₱)</th>
                            <th style="text-align:right;">Disbursed (₱)</th>
                            <th style="text-align:right;">Balance (₱)</th>
                            <th>Utilization</th>
                            <th class="no-print"></th>
                        </tr>
                    </thead>
                    <tbody id="sof-tbody"><tr><td colspan="6"><div class="nha-loader"><div class="nha-spinner-sm"></div> Loading…</div></td></tr></tbody>
                </table>
            </div>
            <div class="sof-foot"><span id="sof-count"></span><span>Funds available = NCA released (NG Subsidy), receipts (Trust Funds) or the approved budget (Corporate Receipts) · Disbursed = released vouchers, through the SARO or through the RFA / LAA</span></div>
        </div>
    </div>

    <!-- ── DETAIL: one fund source ─────────────────────────── -->
    <div id="sof-detail" style="display:none;">
        <div class="nha-table-wrap sof-sec" id="sof-split-wrap">
            <div class="sof-card-hd"><h3 id="sof-split-title">By program</h3><span id="sof-split-hint">Amounts in ₱</span></div>
            <div class="nha-tbl-scroll"><table class="nha-tbl sof-tbl" id="sof-split"></table></div>
            <div class="sof-foot"><span id="sof-split-count"></span><span id="sof-split-note"></span></div>
        </div>

        <div class="nha-table-wrap sof-sec" id="sof-tree-wrap">
            <div class="sof-card-hd"><h3 id="sof-tree-title">SARO and NCA registry</h3><span>Each SARO with the NCAs released under it · Amounts in ₱</span></div>
            <div class="nha-tbl-scroll">
                <table class="nha-tbl sof-tbl sof-tree">
                    <thead>
                        <tr>
                            <th style="min-width:210px;">SARO ID</th>
                            <th style="min-width:240px;">Description</th>
                            <th>Nature of Fund</th>
                            <th>Fiscal Year</th>
                            <th>Date</th>
                            <th style="text-align:right;">Amount (₱)</th>
                            <th style="text-align:right;">NCA Received (₱)</th>
                            <th style="text-align:right;">Unreleased (₱)</th>
                        </tr>
                    </thead>
                    <tbody id="sof-tree-body"></tbody>
                </table>
            </div>
            <div class="nha-pag-wrap no-print">
                <span class="nha-pag-info">Showing <strong><span id="sof-from">0</span>–<span id="sof-to">0</span></strong> of <strong><span id="sof-total">0</span></strong> records — click a row with a chevron to expand or collapse its NCAs</span>
                <div id="sof-pagination" class="nha-pag-btns"></div>
            </div>
        </div>
    </div>

    <!-- ══════════════ STATUS OF FUNDS STATEMENT (PDF) ══════════════
         The statement of one SARO (the client's `for print` sheet), optionally limited to one RC. The preview IS the PDF the server renders (POST /print/sof), so Print and
         Download PDF give exactly what is shown. There is no Excel / CSV version. -->
    <div id="sof-rp-ov" class="nha-overlay no-print">
        <div class="nha-modal u-modal-xl">
            <div class="nha-modal-hdr">
                <h3 class="nha-modal-title" id="sof-rp-title">Status of Funds — Statement</h3>
                <div style="display:flex;gap:8px;align-items:center;margin-left:auto;">
                    <button type="button" class="nha-btn nha-btn-ghost nha-btn-sm" id="sof-rp-print" disabled>Print</button>
                    <button type="button" class="nha-btn nha-btn-ghost nha-btn-sm" id="sof-rp-download" disabled>Download PDF</button>
                    <button type="button" class="nha-modal-close" id="sof-rp-close" aria-label="Close">&times;</button>
                </div>
            </div>
            <div class="nha-modal-body sof-rp-body">
                <div class="sof-rp-filters">
                    <div class="nha-filter-group nha-filter-group-lg">
                        <label class="nha-filter-label" for="sof-rp-saro">SARO</label>
                        <select id="sof-rp-saro" class="nha-filter-select"></select>
                    </div>
                    <div class="nha-filter-group nha-filter-group-md">
                        <label class="nha-filter-label" for="sof-rp-rc">Region</label>
                        <select id="sof-rp-rc" class="nha-filter-select"><option value="">All Regions</option></select>
                    </div>
                </div>
                <p class="sof-rp-info" id="sof-rp-info"></p>
                <div class="sof-rp-msg" id="sof-rp-msg">Loading…</div>
                <iframe class="sof-rp-frame" id="sof-rp-frame" title="Status of Funds statement (PDF)" hidden></iframe>
            </div>
        </div>
    </div>

</div><!-- /#sof-root -->

<script>
/* ═══════════════════════════════════════════════════════════════
   STATUS OF FUNDS   prefix: sof_
   Registry → Status of Funds | read-only | API-driven
═══════════════════════════════════════════════════════════════ */

const SOF_API = <?= json_encode($_sof_api) ?>;
const SOF_U = {
    overview: SOF_API + '/status_of_fund/overview',
    source:   key => SOF_API + '/status_of_fund/source/' + encodeURIComponent(key),
    tree:     SOF_API + '/fund_tracking/list',
    saros:    SOF_API + '/status_of_fund/saros',
    stmt:     id => SOF_API + '/status_of_fund/statement/' + encodeURIComponent(id),
    print:    SOF_API + '/print/sof',
};

// The three fund sources, in the order the API sends them. `tree`: the SARO / NCA tree table (Trust Funds have a flat table instead).
const SOF_SOURCES = {
    NG:    { name: 'NG Subsidy',         tree: true,  sub: 'SARO and NCA releases, and what has been disbursed against them' },
    TRUST: { name: 'Trust Funds',        tree: false, sub: 'Trust fund records and the official receipts collected under them' },
    CORP:  { name: 'Corporate Receipts', tree: false, sub: 'The approved budget of the Corporate Receipt lines, and what has been disbursed against it' },
};

const $sof = id => document.getElementById(id);
const sof_esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));

/* ── State ──────────────────────────────────────────────────── */
const sof = {
    year: '',                 // the Fiscal Year filter ('' = every year)
    years: [],
    filterKey: '',            // the Fund Source filter of the overview ('' = all)
    view: 'overview',         // 'overview' | 'detail'
    key: 'NG',                // the fund source open in the detail view
    overview: null,           // last /status_of_fund/overview data
    detail: null,             // last /status_of_fund/source/{key} data
    req: 0,                   // bumped per request so a stale response never overwrites a newer one
    tree: { rows: [], total: 0, page: 1, limit: 10, loaded: false, error: null, req: 0, expanded: new Set(), collapsed: new Set() },
    rp: { saros: [], saroId: '', rcId: '', stmt: null, seq: 0, url: null, file: null },   // the open statement: the SARO / RC picked, what was loaded, the PDF shown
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

function sof_toast(msg, type = 'info') {
    const colors = { success: '#16a34a', error: '#dc2626', warning: '#d97706', info: '#2563eb' };
    let wrap = document.getElementById('nha-toast-wrap');
    if (!wrap) {
        wrap = document.createElement('div');
        wrap.id = 'nha-toast-wrap';
        wrap.style.cssText = 'position:fixed;top:20px;right:20px;z-index:99999;display:flex;flex-direction:column;gap:8px;pointer-events:none;';
        document.body.appendChild(wrap);
    }
    const t = document.createElement('div');
    t.style.cssText = `display:flex;align-items:flex-start;gap:10px;padding:12px 14px;background:#fff;border-left:4px solid ${colors[type] || colors.info};border-radius:8px;box-shadow:0 4px 16px rgba(0,0,0,.14);font-size:13px;color:#1e293b;min-width:260px;max-width:340px;pointer-events:auto;`;
    t.innerHTML = `<div style="flex:1"><span>${sof_esc(msg)}</span></div><button type="button" style="border:none;background:none;cursor:pointer;color:#A9AAB8;font-size:18px;line-height:1;padding:0 2px;flex-shrink:0">&times;</button>`;
    t.querySelector('button').addEventListener('click', () => t.remove());
    wrap.appendChild(t);
    setTimeout(() => t.remove(), 4500);
}

function sof_showError(msg) { $sof('sof-error').style.display = 'flex'; $sof('sof-error-msg').textContent = msg; }
function sof_hideError() { $sof('sof-error').style.display = 'none'; }
function sof_setUpdated() { $sof('sof-updated').textContent = 'Updated: ' + new Date().toLocaleTimeString('en-PH', { hour: '2-digit', minute: '2-digit' }); }

/* ── Formatting ─────────────────────────────────────────────── */
const sof_dash = '<span class="sof-dash">—</span>';
const sof_n = v => (parseFloat(v) || 0).toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
const sof_peso = v => '₱ ' + sof_n(v);
const sof_amtCell = v => (v === null || v === undefined) ? sof_dash : `<span class="sof-amt">${sof_esc(sof_peso(v))}</span>`;
const sof_pct = v => (v === null || v === undefined) ? null : (Math.round(v * 10) / 10).toFixed(1) + '%';
const sof_yearLabel = () => (sof.year ? 'FY ' + sof.year : 'All fiscal years');

function sof_fmtDate(s) {
    if (!s) return '—';
    const m = /^(\d{4})-(\d{2})-(\d{2})/.exec(String(s));
    const d = m ? new Date(+m[1], +m[2] - 1, +m[3]) : new Date(s);
    return isNaN(d) ? '—' : d.toLocaleDateString('en-PH', { month: 'short', day: '2-digit', year: 'numeric' });
}

// Utilization bar: the bar and the percentage. Null = nothing to measure it against.
function sof_util(p) {
    if (p === null || p === undefined) return sof_dash;
    const w = Math.max(0, Math.min(100, p));
    return `<div class="sof-ub"><div class="sof-bar"><span style="width:${w}%"></span></div><em>${sof_esc(sof_pct(p))}</em></div>`;
}

/* ── Released vouchers that no fund source counts ───────────── */
// The API's `vouchers` (overview or one fund source — the same, over every fiscal year): when something released is counted nowhere, say how much and why, so a voucher
// that changed nothing explains itself. The vouchers with no link at all (no SARO, no RFA / LAA) are the ones the user can fix; the rest went through a Type of Fund
// that is not a fund source on this page.
function sof_renderGap() {
    const el = $sof('sof-gap');
    const v = (sof.view === 'detail' ? sof.detail?.vouchers : null) || sof.overview?.vouchers;
    if (!v || !(v.not_counted > 0.004)) { el.style.display = 'none'; el.innerHTML = ''; return; }
    const parts = [`<strong>${sof_esc(sof_peso(v.not_counted))}</strong> of the released disbursement vouchers is not counted in any fund source.`];
    if (v.unlinked_count > 0) {
        parts.push(`${v.unlinked_count.toLocaleString()} voucher${v.unlinked_count === 1 ? '' : 's'} (${sof_esc(sof_peso(v.unlinked))}) ${v.unlinked_count === 1 ? 'has' : 'have'} no SARO and no RFA / LAA — pick the <strong>SARO</strong> on the voucher, or connect its <strong>RFA / LAA</strong>.`);
    }
    if (v.other_fund > 0.004) {
        parts.push(`${sof_esc(sof_peso(v.other_fund))} went through budget lines with no Type of Fund, or one that is not NG Support, Trust Fund or Corporate Receipt.`);
    }
    el.innerHTML = parts.join(' ');
    el.style.display = '';
}

/* ── Summary cards ──────────────────────────────────────────── */
function sof_card(cls, label, value, sub) {
    return `<div class="nha-sc ${cls}"><div class="nha-sc-top"><div><div class="nha-sc-label">${sof_esc(label)}</div><div class="nha-sc-val" title="${sof_esc(value)}">${sof_esc(value)}</div></div></div><p class="nha-kpi-sub">${sub}</p></div>`;
}

function sof_renderOverviewCards() {
    const t = sof.overview?.totals;
    $sof('sof-cards').innerHTML = !t ? '' :
        sof_card('nha-sc-navy', 'Fund sources', String(t.sources), 'NG Subsidy · Trust Funds · Corporate Receipts') +
        sof_card('nha-sc-blue', 'Funds available', sof_peso(t.available), 'NCA released · receipts · Corporate Receipts budget') +
        sof_card('nha-sc-green', 'Disbursed', sof_peso(t.disbursed),
            (t.utilization === null ? 'Nothing to measure against yet' : `<strong>${sof_esc(sof_pct(t.utilization))}</strong> utilized`) + ` · ${sof_esc(sof_peso(t.balance))} left`);
}

function sof_renderDetailCards() {
    const d = sof.detail;
    if (!d) { $sof('sof-cards').innerHTML = ''; return; }
    if (d.key === 'TRUST') {
        const rec = d.trust_total ? (d.receipts / d.trust_total * 100) : null;
        $sof('sof-cards').innerHTML =
            sof_card('nha-sc-navy', 'Trust funds', sof_peso(d.trust_total), `${d.trust_count.toLocaleString()} trust fund record${d.trust_count === 1 ? '' : 's'}`) +
            sof_card('nha-sc-green', 'Receipts', sof_peso(d.receipts), (rec === null ? '' : `<strong>${sof_esc(sof_pct(rec))}</strong> of the trust funds · `) + `${d.or_count.toLocaleString()} OR record${d.or_count === 1 ? '' : 's'}`) +
            sof_card('nha-sc-blue', 'Not yet received', sof_peso(d.trust_total - d.receipts), 'Trust funds less receipts');
        return;
    }
    if (d.key === 'CORP') {
        $sof('sof-cards').innerHTML =
            sof_card('nha-sc-navy', 'Budget', sof_peso(d.budget), `${d.line_count.toLocaleString()} Corporate Receipt budget line${d.line_count === 1 ? '' : 's'} · approved budget requests`) +
            sof_card('nha-sc-green', 'Disbursed', d.disbursed === null ? '—' : sof_peso(d.disbursed), d.utilization === null ? 'Released vouchers (RFA / LAA)' : `<strong>${sof_esc(sof_pct(d.utilization))}</strong> of the budget`) +
            sof_card('nha-sc-amber', 'Balance', sof_peso(d.balance), 'Budget less disbursed');
        return;
    }
    const ncaPct = d.saro_released ? (d.nca_released / d.saro_released * 100) : null;
    $sof('sof-cards').innerHTML =
        sof_card('nha-sc-navy', 'SARO released', sof_peso(d.saro_released), `${d.saro_count.toLocaleString()} SARO${d.saro_count === 1 ? '' : 's'}`) +
        sof_card('nha-sc-blue', 'NCA released', sof_peso(d.nca_released), (ncaPct === null ? '' : `<strong>${sof_esc(sof_pct(ncaPct))}</strong> of the SARO released · `) + `${d.nca_count.toLocaleString()} NCA${d.nca_count === 1 ? '' : 's'}`) +
        sof_card('nha-sc-green', 'Disbursed', d.disbursed === null ? '—' : sof_peso(d.disbursed), d.utilization === null ? 'Released vouchers (SARO · RFA / LAA)' : `<strong>${sof_esc(sof_pct(d.utilization))}</strong> of the NCA released`) +
        sof_card('nha-sc-amber', 'Balance', sof_peso(d.balance), 'NCA released less disbursed');
}

/* ── Overview: the fund sources table ───────────────────────── */
const SOF_EYE = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>';
const SOF_PRINT = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z"/></svg>';

function sof_visibleSources() {
    const all = sof.overview?.sources || [];
    return sof.filterKey ? all.filter(s => s.key === sof.filterKey) : all;
}

function sof_renderOverview() {
    const body = $sof('sof-tbody');
    if (!sof.overview) { body.innerHTML = `<tr><td colspan="6"><div class="nha-loader"><div class="nha-spinner-sm"></div> Loading…</div></td></tr>`; return; }
    const rows = sof_visibleSources();
    if (!rows.length) { body.innerHTML = `<tr><td colspan="6" class="sof-empty">No fund sources match the filters.</td></tr>`; $sof('sof-count').textContent = '0 records'; return; }

    body.innerHTML = rows.map(s => `
        <tr class="sof-row-click" onclick="sof_open('${sof_esc(s.key)}')">
            <td class="sof-name">${sof_esc(s.name)}</td>
            <td class="sof-num">${sof_amtCell(s.available)}</td>
            <td class="sof-num">${sof_amtCell(s.disbursed)}</td>
            <td class="sof-num">${sof_amtCell(s.balance)}</td>
            <td>${sof_util(s.utilization)}</td>
            <td class="no-print" onclick="event.stopPropagation()">
                <div class="sof-act">
                    <button type="button" class="sof-ib" title="Open ${sof_esc(s.name)}" aria-label="Open ${sof_esc(s.name)}" onclick="sof_open('${sof_esc(s.key)}')">${SOF_EYE}</button>
                    ${s.key !== 'NG' ? '' : `<button type="button" class="sof-ib" title="Print statement" aria-label="Print the Status of Funds statement of a SARO" onclick="sof_openReport()">${SOF_PRINT}</button>`}
                </div>
            </td>
        </tr>`).join('');

    // the total row follows what is shown
    const avail = rows.reduce((a, s) => a + s.available, 0);
    const disb = rows.reduce((a, s) => a + (s.disbursed || 0), 0);
    const anyDisb = rows.some(s => s.disbursed !== null);
    body.innerHTML += `
        <tr class="sof-total">
            <td>TOTAL · ${rows.length} fund source${rows.length === 1 ? '' : 's'}</td>
            <td class="sof-num">${sof_amtCell(avail)}</td>
            <td class="sof-num">${sof_amtCell(anyDisb ? disb : null)}</td>
            <td class="sof-num">${sof_amtCell(avail - disb)}</td>
            <td>${sof_util(avail > 0 && anyDisb ? disb / avail * 100 : null)}</td>
            <td class="no-print"></td>
        </tr>`;
    $sof('sof-count').textContent = rows.length + (rows.length === 1 ? ' record' : ' records');
}

/* ── Detail: the split and the tree ─────────────────────────── */
function sof_renderSplit() {
    const d = sof.detail, tbl = $sof('sof-split');
    if (!d) { tbl.innerHTML = ''; return; }

    if (d.key === 'TRUST') {
        $sof('sof-split-title').textContent = 'Trust funds';
        $sof('sof-split-hint').textContent = 'Each trust fund with the ORs collected under it · Amounts in ₱';
        const rows = d.trust_funds || [];
        tbl.innerHTML = `
            <thead><tr><th>Trust fund</th><th>Description</th><th>Fiscal Year</th><th style="text-align:right;">Amount (₱)</th><th style="text-align:right;">Receipts (₱)</th><th style="text-align:right;">Not yet received (₱)</th><th style="text-align:right;">ORs</th></tr></thead>
            <tbody>${rows.length ? rows.map(t => `
                <tr>
                    <td class="sof-ref sof-name">${sof_esc(t.reference || '#' + t.id)}</td>
                    <td><span class="sof-desc" style="display:block;max-width:320px;font-size:12px;">${sof_esc(t.description || '') || sof_dash}</span></td>
                    <td>${t.fiscal_year ? 'FY ' + sof_esc(t.fiscal_year) : sof_dash}</td>
                    <td class="sof-num">${sof_amtCell(t.amount)}</td>
                    <td class="sof-num">${sof_amtCell(t.receipts)}</td>
                    <td class="sof-num">${sof_amtCell(t.amount - t.receipts)}</td>
                    <td class="sof-num">${t.or_count}</td>
                </tr>`).join('') + `
                <tr class="sof-total"><td colspan="3">TOTAL</td><td class="sof-num">${sof_amtCell(d.trust_total)}</td><td class="sof-num">${sof_amtCell(d.receipts)}</td><td class="sof-num">${sof_amtCell(d.trust_total - d.receipts)}</td><td class="sof-num">${d.or_count}</td></tr>`
                : `<tr><td colspan="7" class="sof-empty">No trust funds in ${sof_esc(sof_yearLabel())}.</td></tr>`}</tbody>`;
        $sof('sof-split-count').textContent = rows.length + (rows.length === 1 ? ' record' : ' records');
        $sof('sof-split-note').textContent = d.or_count > (rows.reduce((a, t) => a + t.or_count, 0)) ? 'Includes ORs that belong to no trust fund' : '';
        return;
    }

    if (d.key === 'CORP') {
        $sof('sof-split-title').textContent = d.name + ' by program';
        $sof('sof-split-hint').textContent = 'The budget line’s own program (a COE line has none) · Amounts in ₱';
        const prog = d.programs || [];
        $sof('sof-split').innerHTML = `
            <thead><tr><th>Program</th><th style="text-align:right;">Budget (₱)</th><th style="text-align:right;">Disbursed (₱)</th><th style="text-align:right;">Undisbursed (₱)</th><th>Utilization</th></tr></thead>
            <tbody>${prog.length ? prog.map(p => `
                <tr>
                    <td class="sof-name">${p.program_code ? sof_esc(p.program_name) : `<span class="sof-dash">${sof_esc(p.program_name)}</span>`}</td>
                    <td class="sof-num">${sof_amtCell(p.budget)}</td>
                    <td class="sof-num">${sof_amtCell(p.disbursed)}</td>
                    <td class="sof-num">${sof_amtCell(p.undisbursed)}</td>
                    <td>${sof_util(p.utilization)}</td>
                </tr>`).join('') + `
                <tr class="sof-total"><td>TOTAL</td><td class="sof-num">${sof_amtCell(d.budget)}</td><td class="sof-num">${sof_amtCell(d.disbursed)}</td><td class="sof-num">${sof_amtCell(d.disbursed === null ? null : d.budget - d.disbursed)}</td><td>${sof_util(d.utilization)}</td></tr>`
                : `<tr><td colspan="5" class="sof-empty">No Corporate Receipt budget lines in ${sof_esc(sof_yearLabel())}.</td></tr>`}</tbody>`;
        $sof('sof-split-count').textContent = prog.length + (prog.length === 1 ? ' record' : ' records');
        $sof('sof-split-note').textContent = 'Budget = the revised amount of the Corporate Receipt lines of approved budget requests (amendments and supplemental budgets included) · Disbursed = released vouchers through the RFA / LAA';
        return;
    }

    $sof('sof-split-title').textContent = d.name + ' by program';
    $sof('sof-split-hint').textContent = 'The SARO’s sub-program decides its program; an NCA follows its SARO · Amounts in ₱';
    const rows = d.programs || [];
    tbl.innerHTML = `
        <thead><tr><th>Program</th><th style="text-align:right;">SARO released (₱)</th><th style="text-align:right;">NCA released (₱)</th><th style="text-align:right;">Disbursed (₱)</th><th style="text-align:right;">Undisbursed NCA (₱)</th><th>Utilization</th></tr></thead>
        <tbody>${rows.length ? rows.map(p => `
            <tr>
                <td class="sof-name">${p.program_code ? sof_esc(p.program_name) : `<span class="sof-dash">${sof_esc(p.program_name)}</span>`}</td>
                <td class="sof-num">${sof_amtCell(p.saro_released)}</td>
                <td class="sof-num">${sof_amtCell(p.nca_released)}</td>
                <td class="sof-num">${sof_amtCell(p.disbursed)}</td>
                <td class="sof-num">${sof_amtCell(p.undisbursed)}</td>
                <td>${sof_util(p.utilization)}</td>
            </tr>`).join('') + `
            <tr class="sof-total"><td>TOTAL</td><td class="sof-num">${sof_amtCell(d.saro_released)}</td><td class="sof-num">${sof_amtCell(d.nca_released)}</td><td class="sof-num">${sof_amtCell(d.disbursed)}</td><td class="sof-num">${sof_amtCell(d.disbursed === null ? null : d.nca_released - d.disbursed)}</td><td>${sof_util(d.utilization)}</td></tr>`
            : `<tr><td colspan="6" class="sof-empty">No ${sof_esc(d.name)} records in ${sof_esc(sof_yearLabel())}.</td></tr>`}</tbody>`;
    $sof('sof-split-count').textContent = rows.length + (rows.length === 1 ? ' record' : ' records');
    $sof('sof-split-note').textContent = 'Disbursed = released vouchers, through the SARO or the RFA / LAA (by the budget line\'s program) · Undisbursed NCA = NCA released less disbursed';
}

// ── the SARO → NCA tree (the same rows as saro-registry-page.php, read-only) ──
const SOF_CARET = '<span class="sof-caret__CLS__" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7"/></svg></span>';
const sof_kids = r => (Array.isArray(r.children) ? r.children : []);
const sof_typeCode = r => String(r.tracking_type?.fund_tracking_code || '').trim().toUpperCase();
const sof_sum = list => list.reduce((s, c) => s + (parseFloat(c.amount) || 0), 0);
const sof_isOpen = r => sof_kids(r).length > 0 && !sof.tree.collapsed.has(Number(r.id));

function sof_dateCell(r) {
    const has = r.date && sof_fmtDate(r.date) !== '—';
    const isNca = sof_typeCode(r) === 'NCA';
    return `<td style="white-space:nowrap;">${sof_esc(sof_fmtDate(r.date))}`
        + (has ? `<div style="margin-top:4px;"><span class="sof-tag ${isNca ? 'sof-tag-child' : 'sof-tag-parent'}">${isNca ? 'NCA' : 'SARO'} date</span></div>` : '') + '</td>';
}

const sof_nature = r => (r.nature_of_fund && sof_typeCode(r) !== 'NCA' ? `<span class="nha-bdg nha-bdg-navy">${sof_esc(r.nature_of_fund.name)}</span>` : sof_dash);
const sof_year = r => (r.fiscal_year ? `<span style="font-size:11px;">FY ${sof_esc(r.fiscal_year)}</span>` : sof_dash);
const sof_desc = r => (r.description && String(r.description).trim() ? `<span class="sof-desc" title="${sof_esc(r.description)}">${sof_esc(r.description)}</span>` : sof_dash);

function sof_parentRow(r) {
    const kids = sof_kids(r), has = kids.length > 0, open = sof_isOpen(r);
    const type = sof_typeCode(r) || 'SARO';
    const isSaro = type === 'SARO';
    const bal = (parseFloat(r.amount) || 0) - sof_sum(kids);
    const tags = isSaro
        ? `<span class="sof-tag sof-tag-parent">${sof_esc(type)}</span>` + (has ? `<span class="sof-tag sof-tag-count">${kids.length} NCA</span>` : '<span class="sof-tag sof-tag-none">No NCA yet</span>')
        : `<span class="sof-tag sof-tag-child" title="This NCA has no parent SARO">NCA · no SARO</span>`;
    return `
    <tr class="sof-parent${has ? ' has-kids' : ''}${open ? ' expanded' : ''}"${has ? ` aria-expanded="${open}" onclick="sof_toggle(${Number(r.id)})"` : ''}>
        <td><div class="sof-ref-line">${SOF_CARET.replace('__CLS__', has ? '' : ' none')}<span class="sof-ref">${sof_esc(r.reference_id || '—')}</span></div><div class="sof-tags">${tags}</div></td>
        <td>${sof_desc(r)}</td>
        <td>${sof_nature(r)}</td>
        <td>${sof_year(r)}</td>
        ${sof_dateCell(r)}
        <td class="sof-num">${isSaro ? sof_amtCell(parseFloat(r.amount) || 0) : sof_dash}</td>
        <td class="sof-num">${isSaro ? (has ? sof_amtCell(sof_sum(kids)) : sof_dash) : sof_amtCell(parseFloat(r.amount) || 0)}</td>
        <td class="sof-num">${isSaro ? `<span class="sof-amt"${bal < 0 ? ' style="color:var(--afims-danger, #DC3545);" title="The NCAs released exceed the SARO amount"' : ''}>${sof_esc(sof_peso(bal))}</span>` : sof_dash}</td>
    </tr>`;
}

function sof_childRow(c, isLast) {
    return `
    <tr class="sof-child${isLast ? ' last' : ''}">
        <td><div class="sof-child-ref"><div class="sof-ref-line"><span class="sof-ref">${sof_esc(c.reference_id || '—')}</span></div><div class="sof-tags"><span class="sof-tag sof-tag-child">${sof_esc(sof_typeCode(c) || 'NCA')}</span></div></div></td>
        <td>${sof_desc(c)}</td>
        <td>${sof_dash}</td>
        <td>${sof_year(c)}</td>
        ${sof_dateCell(c)}
        <td class="sof-num">${sof_dash}</td>
        <td class="sof-num">${sof_amtCell(parseFloat(c.amount) || 0)}</td>
        <td class="sof-num">${sof_dash}</td>
    </tr>`;
}

function sof_renderTree() {
    const t = sof.tree, body = $sof('sof-tree-body');
    if (t.error) body.innerHTML = `<tr><td colspan="8" class="sof-empty">Could not load records: ${sof_esc(t.error)}</td></tr>`;
    else if (!t.loaded) body.innerHTML = `<tr><td colspan="8"><div class="nha-loader"><div class="nha-spinner-sm"></div> Loading…</div></td></tr>`;
    else if (!t.rows.length) body.innerHTML = `<tr><td colspan="8" class="sof-empty">No SARO / NCA records in ${sof_esc(sof_yearLabel())}.</td></tr>`;
    else body.innerHTML = t.rows.map(r => sof_parentRow(r) + (sof_isOpen(r) ? sof_kids(r).map((c, i, all) => sof_childRow(c, i === all.length - 1)).join('') : '')).join('');
    sof_renderPager();
}

function sof_toggle(id) {
    id = Number(id);
    const c = sof.tree.collapsed;
    c.has(id) ? c.delete(id) : c.add(id);
    sof_renderTree();
}

function sof_renderPager() {
    const t = sof.tree;
    const total = t.loaded && !t.error ? t.total : 0;
    const from = total ? (t.page - 1) * t.limit + 1 : 0;
    const to = total ? Math.min(from + t.rows.length - 1, total) : 0;
    $sof('sof-from').textContent = from;
    $sof('sof-to').textContent = to;
    $sof('sof-total').textContent = total.toLocaleString();

    const box = $sof('sof-pagination');
    const last = Math.max(1, Math.ceil(total / t.limit));
    if (last <= 1) { box.innerHTML = ''; return; }
    const cur = t.page;
    const nums = [...new Set([1, last, cur - 1, cur, cur + 1])].filter(p => p >= 1 && p <= last).sort((a, b) => a - b);
    let html = `<button type="button" class="nha-pag-btn${cur <= 1 ? ' disabled' : ''}" onclick="sof_goTo(${cur - 1})">‹</button>`;
    nums.forEach((p, i) => {
        if (i > 0 && p - nums[i - 1] > 1) html += '<span class="nha-pag-ellipsis">…</span>';
        html += `<button type="button" class="nha-pag-btn${p === cur ? ' active' : ''}" onclick="sof_goTo(${p})">${p}</button>`;
    });
    html += `<button type="button" class="nha-pag-btn${cur >= last ? ' disabled' : ''}" onclick="sof_goTo(${cur + 1})">›</button>`;
    box.innerHTML = html;
}

function sof_goTo(page) {
    const last = Math.max(1, Math.ceil(sof.tree.total / sof.tree.limit));
    if (page < 1 || page > last || page === sof.tree.page) return;
    sof.tree.page = page;
    sof_loadTree();
}

// The tree request: SARO roots with their NCAs — every one, whatever its Nature of Fund (a Supplemental SARO is NG Subsidy too).
function sof_treeParams(key) {
    const p = new URLSearchParams();
    p.append('type', 'SARO');
    p.append('type', 'NCA');                         // `type` also decides which CHILDREN come back, so both are needed
    p.set('roots_only', '1');
    p.set('root_type', 'SARO');
    if (sof.year) p.set('fiscal_year', sof.year);
    p.set('page', sof.tree.page);
    p.set('limit', sof.tree.limit);
    return p;
}

async function sof_loadTree() {
    const t = sof.tree, token = ++t.req;
    try {
        const json = await sof_api(SOF_U.tree + '?' + sof_treeParams(sof.key));
        if (token !== t.req) return;
        t.rows = json.data || [];
        t.total = json.pagination?.total ?? t.rows.length;
        t.loaded = true; t.error = null;
    } catch (e) {
        if (token !== t.req) return;
        t.error = e.message;
        sof_showError(e.message);
    }
    sof_renderTree();
}

/* ── Views ──────────────────────────────────────────────────── */
function sof_renderChips() {
    const keys = (sof.overview?.sources || []).map(s => s.key);
    $sof('sof-chips').innerHTML = (keys.length ? keys : Object.keys(SOF_SOURCES)).map(k =>
        `<button type="button" class="sof-chip${k === sof.key ? ' on' : ''}" onclick="sof_open('${k}')">${sof_esc(SOF_SOURCES[k]?.name || k)}</button>`).join('');
}

// show / hide by inline style — the `hidden` attribute loses to any class that sets `display` (.nha-filter-group, .nha-table-wrap…)
function sof_show(id, on) { $sof(id).style.display = on ? '' : 'none'; }

function sof_showView() {
    const detail = sof.view === 'detail';
    sof_show('sof-overview', !detail);
    sof_show('sof-detail', detail);
    sof_show('sof-detail-nav', detail);
    sof_show('sof-source-group', !detail);
    const src = SOF_SOURCES[sof.key];
    $sof('sof-title').textContent = detail ? (src?.name || sof.key) : 'Status of Funds';
    $sof('sof-subtitle').textContent = detail ? (src?.sub || '') : 'Where each fund source stands — what is available and what has been disbursed';
    $sof('sof-crumb-name').textContent = detail ? (src?.name || sof.key) : '';
    sof_show('sof-tree-wrap', detail && !!src?.tree);
    sof_show('sof-report-open', !detail || sof.key === 'NG');   // only a SARO has a statement: not Trust Funds, not Corporate Receipts
    if (detail) sof_renderChips();
}

async function sof_loadOverview() {
    const token = ++sof.req;
    try {
        const json = await sof_api(SOF_U.overview + (sof.year ? '?fiscal_year=' + encodeURIComponent(sof.year) : ''));
        if (token !== sof.req) return;
        sof.overview = json.data;
        sof_fillYears(json.data.fiscal_years || []);
        sof_fillSources(json.data.sources || []);
        sof_hideError(); sof_setUpdated();
    } catch (e) {
        if (token !== sof.req) return;
        sof.overview = { sources: [], totals: null };
        sof_showError(e.message);
    }
    sof_renderOverviewCards();
    sof_renderOverview();
    sof_renderGap();
}

async function sof_loadDetail() {
    const token = ++sof.req;
    sof.detail = null;
    sof.tree.page = 1; sof.tree.loaded = false; sof.tree.error = null; sof.tree.collapsed.clear();
    sof_renderDetailCards(); sof_renderSplit();
    if (SOF_SOURCES[sof.key]?.tree) { sof_renderTree(); sof_loadTree(); }
    try {
        const json = await sof_api(SOF_U.source(sof.key) + (sof.year ? '?fiscal_year=' + encodeURIComponent(sof.year) : ''));
        if (token !== sof.req) return;
        sof.detail = json.data;
        sof_hideError(); sof_setUpdated();
    } catch (e) {
        if (token !== sof.req) return;
        sof_showError(e.message);
    }
    sof_renderDetailCards();
    sof_renderSplit();
    sof_renderGap();
}

// Open a fund source (detail view), or go back to the overview (key = null)
function sof_open(key) {
    if (!key) {
        sof.view = 'overview';
        history.replaceState(null, '', location.pathname + location.search);
        sof_showView();
        sof_loadOverview();
        return;
    }
    sof.view = 'detail';
    sof.key = String(key).toUpperCase();
    history.replaceState(null, '', '#' + sof.key);
    sof_showView();
    sof_loadDetail();
    if (!sof.overview) sof_loadOverview();
}

function sof_reload() {
    return sof.view === 'detail' ? sof_loadDetail() : sof_loadOverview();
}

/* ── Filters ────────────────────────────────────────────────── */
function sof_fillYears(years) {
    sof.years = years;
    const sel = $sof('sof-year');
    sel.innerHTML = '<option value="">All fiscal years</option>' + years.map(y => `<option value="${y}">FY ${y}</option>`).join('');
    sel.value = sof.year;
}

function sof_fillSources(sources) {
    const sel = $sof('sof-source');
    sel.innerHTML = '<option value="">All Fund Sources</option>' + sources.map(s => `<option value="${sof_esc(s.key)}">${sof_esc(s.name)}</option>`).join('');
    sel.value = sof.filterKey;
}

function sof_resetFilters() {
    sof.year = sof.years[0] ? String(sof.years[0]) : '';
    sof.filterKey = '';
    $sof('sof-year').value = sof.year;
    $sof('sof-source').value = '';
    sof_reload();
}

/* ── Statement (PDF) ────────────────────────────────────────── */
// The Status of Funds of ONE SARO. Opening it lists the SAROs of the fund source / fiscal year the page is on, loads the first one's statement and shows the PDF the
// server renders for it (POST /print/sof). The RC filter re-loads the statement with only that RC's RFAs / LAAs. The preview IS the PDF — Print and Download PDF use it.
// sof.rp.seq is bumped by every load and by closing, so an answer that arrives late is dropped.
function sof_rpMsg(text, isErr) {
    const el = $sof('sof-rp-msg');
    el.hidden = !text;
    el.textContent = text || '';
    el.classList.toggle('err', !!isErr);
}
function sof_rpReady(on) { $sof('sof-rp-print').disabled = $sof('sof-rp-download').disabled = !on; }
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
const sof_clip = (s, n) => { s = String(s ?? ''); return s.length > n ? s.slice(0, n - 1) + '…' : s; };

async function sof_openReport() {
    const rp = sof.rp, my = ++rp.seq;
    rp.saros = []; rp.saroId = ''; rp.rcId = ''; rp.stmt = null;
    $sof('sof-rp-title').textContent = 'Status of Funds — Statement';
    $sof('sof-rp-saro').innerHTML = '<option value="">Loading…</option>';
    $sof('sof-rp-saro').disabled = true;
    $sof('sof-rp-rc').innerHTML = '<option value="">All Regions</option>';
    $sof('sof-rp-rc').disabled = true;
    $sof('sof-rp-info').textContent = '';
    sof_rpRelease(); sof_rpReady(false); sof_rpMsg('Loading the SAROs…');
    $sof('sof-rp-ov').classList.add('open');

    try {
        const json = await sof_api(SOF_U.saros + (sof.year ? '?fiscal_year=' + encodeURIComponent(sof.year) : ''));
        if (my !== rp.seq) return;
        rp.saros = json.data || [];
        const sel = $sof('sof-rp-saro');
        if (!rp.saros.length) {
            sel.innerHTML = '<option value="">No SARO</option>';
            sof_rpMsg('There is no SARO' + (sof.year ? ' in FY ' + sof.year : '') + ' to print a statement for.');
            return;
        }
        // the RFAs / LAAs charged to a SARO on their own form are counted in its option, so the SARO that has some is easy to tell
        sel.innerHTML = rp.saros.map(x => `<option value="${sof_esc(x.id)}">${sof_esc((x.reference || '#' + x.id) + (x.fiscal_year ? ' · FY ' + x.fiscal_year : '') + (x.connected ? ` · ${x.connected} RFA / LAA connected` : '') + (x.description ? ' — ' + sof_clip(x.description, 70) : ''))}</option>`).join('');
        sel.disabled = false;
        rp.saroId = String(rp.saros[0].id);
        sel.value = rp.saroId;
        await sof_rpLoad();
    } catch (e) {
        if (my === rp.seq) sof_rpMsg('Could not load the SAROs: ' + e.message, true);
    }
}

// Loads the statement of the SARO / RC picked, refreshes the RC options, then renders the PDF
async function sof_rpLoad() {
    const rp = sof.rp, my = ++rp.seq;
    sof_rpRelease(); sof_rpReady(false); sof_rpMsg('Preparing the statement…');
    try {
        const json = await sof_api(SOF_U.stmt(rp.saroId) + (rp.rcId ? '?rc_id=' + encodeURIComponent(rp.rcId) : ''));
        if (my !== rp.seq) return;
        const d = rp.stmt = json.data;

        const rcs = d.rcs || [], rcSel = $sof('sof-rp-rc');
        rcSel.innerHTML = '<option value="">All Regions</option>' + rcs.map(rc => `<option value="${sof_esc(rc.rc_id)}">${sof_esc(rc.rc_name)} (${rc.count})</option>`).join('');
        rcSel.value = rp.rcId;
        rcSel.disabled = !rcs.length;

        // "… : 5 listed (3 connected to this SARO) …" — a connected RFA / LAA is the SARO's own, the rest are matched (see the basis)
        const nConn = (d.obligations || []).filter(o => o.connected).length;
        $sof('sof-rp-info').textContent = d.note || (`${d.basis}: ${d.obligations.length} listed${nConn ? ` (${nConn} connected to this SARO)` : ''}${d.rc_name ? ' for ' + d.rc_name : ''}. Disbursed = released vouchers; amounts in million pesos.`);
        await sof_rpPdf(my);
    } catch (e) {
        if (my === rp.seq) sof_rpMsg('Could not load the statement: ' + e.message, true);
    }
}

async function sof_rpPdf(my) {
    const rp = sof.rp, d = rp.stmt;
    const json = await sof_api(SOF_U.print, {
        method: 'POST', headers: sof_jwtHeaders(),
        body: JSON.stringify({ format: 'pdf', saro: d.saro, ncas: d.ncas, obligations: d.obligations, rc_name: d.rc_name, note: d.note }),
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

function sof_downloadReport() {
    const f = sof.rp.file;
    if (!f) return;
    const a = document.createElement('a');
    const url = URL.createObjectURL(f.blob);
    a.href = url; a.download = f.filename;
    document.body.appendChild(a); a.click(); a.remove();
    setTimeout(() => URL.revokeObjectURL(url), 1000);
}

function sof_closeReport() {
    sof.rp.seq++;
    sof_rpRelease();
    $sof('sof-rp-ov').classList.remove('open');
}

/* ── Events ─────────────────────────────────────────────────── */
function sof_bind() {
    $sof('sof-refresh').addEventListener('click', async () => {
        const btn = $sof('sof-refresh');
        btn.classList.add('loading');
        try { await sof_reload(); } finally { btn.classList.remove('loading'); }
    });
    $sof('sof-report-open').addEventListener('click', () => sof_openReport());
    $sof('sof-back').addEventListener('click', () => sof_open(null));

    $sof('sof-year').addEventListener('change', e => { sof.year = e.target.value; sof_reload(); });
    $sof('sof-source').addEventListener('change', e => { sof.filterKey = e.target.value; sof_renderOverview(); });
    $sof('sof-reset').addEventListener('click', sof_resetFilters);

    $sof('sof-rp-close').addEventListener('click', sof_closeReport);
    $sof('sof-rp-print').addEventListener('click', sof_printReport);
    $sof('sof-rp-download').addEventListener('click', sof_downloadReport);
    // a different SARO starts again with every RC; a different RC keeps the SARO
    $sof('sof-rp-saro').addEventListener('change', e => { sof.rp.saroId = e.target.value; sof.rp.rcId = ''; if (sof.rp.saroId) sof_rpLoad(); });
    $sof('sof-rp-rc').addEventListener('change', e => { sof.rp.rcId = e.target.value; sof_rpLoad(); });
    document.addEventListener('keydown', e => { if (e.key === 'Escape') sof_closeReport(); });
}

/* ── Bootstrap ──────────────────────────────────────────────── */
async function sof_boot() {
    sof_bind();
    const hash = (location.hash || '').replace('#', '').toUpperCase();
    // the newest fiscal year first: the overview is asked once with no year just to learn which years exist
    await sof_loadOverview();
    if (sof.years.length && !sof.year) {
        sof.year = String(sof.years[0]);
        $sof('sof-year').value = sof.year;
        await sof_loadOverview();
    }
    if (SOF_SOURCES[hash]) sof_open(hash);
    else sof_showView();
}

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', sof_boot);
} else {
    sof_boot();
}
</script>
