<?php
namespace PHPMaker2024\FIMS;
@session_start();
$_mi_api = Config('API.FIMS_URL');
$_fxa_me = ['name' => '', 'position' => ''];
try {
    $__uid = (int) CurrentUserID();
    if ($__uid > 0) {
        $__u = ExecuteRow("SELECT TRIM(CONCAT_WS(' ', u.first_name, NULLIF(u.middle_name, ''), u.last_name, NULLIF(u.suffix, ''))) AS name, p.position_title FROM uac.users u LEFT JOIN uac.positions p ON p.position_id = u.position_id WHERE u.user_id = {$__uid}", 'DB');
        $_fxa_me = ['name' => (string) ($__u['name'] ?? ''), 'position' => (string) ($__u['position_title'] ?? '')];
    }
} catch (\Throwable $e) { /* the box is then filled by hand */ }
/*
 * fixed-assets-page.php — Fixed Assets (PHPMaker page FixedAssetsPage, view views/FixedAssetsPage.php).
 *
 * The infrastructure projects that were TRANSFERRED from Construction in Progress (Construction in Progress page → Actions → Transfer to Fixed Assets) to
 *   1-06-04-010 Buildings                                        1-06-09-020 Leased Asset Improvements          1-06-01-010 Land
 *   1-06-04-990-03 Other Structures - Properties Held for Rent Building      1-06-02-990-02 Other Land Improvements   (one tab each)
 * A transfer sets the record's transfer_line and moves its category to the new account; this page lists the records by that category.
 * API: GET /infra-iar/fixed-assets (routes/infra_iar.php → InfraIarService::fixedAssets()),
 *      GET /infra-iar/fa-categories (the tabs), GET /infra-iar/fa-filter-options (Book of Accounts / Regional Office filters).
 * Everything about the project (office, project code / name) is read live from the RFA; Total Amount is the amount that was transferred;
 * Cost Per Sqm / Unit = Total Amount / Area in SQM / Units.
 */
?>

<link rel="stylesheet" href="/_shared/css/nha-fims.css?v=<?= @filemtime($_SERVER['DOCUMENT_ROOT'] . '/_shared/css/nha-fims.css') ?>" />
<script src="/_shared/js/searchable-select.js?v=<?= @filemtime($_SERVER['DOCUMENT_ROOT'] . '/_shared/js/searchable-select.js') ?>"></script>

<style>
/* Actions dropdown (the same menu as the Work-In-Process page) */
.fxa-menu { position:relative;display:inline-block; }
.fxa-menu-trigger { display:inline-flex;align-items:center;gap:5px;padding:5px 10px;border-radius:6px;font-size:11px;font-weight:600;cursor:pointer;
    border:1px solid var(--afims-border, #E4ECF2);background:var(--afims-surface, #FFFFFF);color:var(--afims-text, #1A1B21);white-space:nowrap;font-family:'IBM Plex Sans',sans-serif; }
.fxa-menu-trigger:hover { background:var(--afims-surface-subtle, #F4F7FA); }
.fxa-menu-trigger svg { width:12px;height:12px;flex-shrink:0; }
.fxa-menu-drop { display:none;position:fixed;min-width:190px;background:var(--afims-surface, #FFFFFF);border:1px solid var(--afims-border, #E4ECF2);border-radius:8px;box-shadow:0 8px 24px rgba(0,0,0,.12);z-index:9999;padding:4px 0; }
.fxa-menu-drop.open { display:block; }
.fxa-menu-item { display:flex;align-items:center;gap:8px;padding:8px 12px;font-size:12px;font-weight:500;color:var(--afims-text, #1A1B21);white-space:nowrap;cursor:pointer;
    border:none;background:none;width:100%;text-align:left;font-family:'IBM Plex Sans',sans-serif; }
.fxa-menu-item:hover { background:var(--afims-surface-subtle, #F4F7FA);color:var(--afims-heading-fill, #000E3E); }
.fxa-menu-item svg { width:13px;height:13px;flex-shrink:0;opacity:.7; }
html.afims-dark[data-bs-theme="dark"] .fxa-menu-drop { background:var(--afims-surface, #1A1F38);border-color:var(--afims-border-strong, #4A5270);box-shadow:0 8px 24px rgba(0,0,0,.45); }
html.afims-dark[data-bs-theme="dark"] .fxa-menu-item { color:var(--afims-text, #E4ECF2); }
html.afims-dark[data-bs-theme="dark"] .fxa-menu-item:hover { color:#FFFFFF;background:var(--afims-primary-soft, #0F2456); }
html.afims-dark[data-bs-theme="dark"] .fxa-menu-trigger { color:#FFFFFF;background:#3861BC;border-color:#3861BC; }
#fxa-root .nha-tbl th { white-space:nowrap;line-height:1.3; }
#fxa-root .nha-tbl td { vertical-align:top; }
#fxa-root .nha-table-wrap .nha-tbl th { text-align:center !important; }   /* the list's column headers are centered (the cells keep their own alignment) */
#fxa-root .fxa-num { text-align:right;white-space:nowrap; }
/* Book / Region filter dropdowns (searchable; same look as the Work-In-Process page) */
.fxa-fc { position:relative; min-width:230px; }
.fxa-fc input { width:100%; box-sizing:border-box; padding-right:28px; }
.fxa-fc-clear { position:absolute; right:6px; top:50%; transform:translateY(-50%); border:0; background:none; cursor:pointer; font-size:16px; line-height:1; color:var(--afims-text-secondary,#6b7280); padding:2px 4px; }
.fxa-fc-list { display:none; position:absolute; z-index:60; top:calc(100% + 4px); left:0; min-width:100%; width:max-content; max-width:min(420px, 90vw); max-height:260px; overflow:auto;
              background:var(--afims-surface,#fff); border:1px solid var(--afims-border,#d1d5db); border-radius:8px; box-shadow:0 8px 24px rgba(0,0,0,.12); }
.fxa-fc.open .fxa-fc-list { display:block; }
.fxa-fc-opt { padding:8px 12px; font-size:13px; cursor:pointer; white-space:normal; word-break:break-word; }
.fxa-fc.fxa-fc-right .fxa-fc-list { left:auto; right:0; }   /* the last filter opens leftwards so its list stays on screen */
.fxa-fc-opt:hover { background:var(--afims-surface-subtle,#F4F7FA); }
.fxa-fc-opt.active { font-weight:600; color:var(--afims-primary,#1d4ed8); }
.fxa-fc-empty { padding:8px 12px; font-size:13px; color:var(--afims-text-secondary,#6b7280); }
/* Land is not depreciated: its tab hides the depreciation columns (useful life, salvage value, accumulated depreciation) */
#fxa-root.fxa-land .fxa-dep-col { display:none; }
/* the Asset Account column (which of the four MPLC accounts) shows on the MPLC tab only */
#fxa-root:not(.fxa-mplc) .fxa-mplc-col { display:none; }
/* the MPLC cards are buttons: the selected one is outlined and its projects fill the list */
.fxa-card-btn { cursor:pointer; user-select:none; }
.fxa-card-btn:focus-visible { outline:2px solid var(--afims-primary, #0035A9); outline-offset:2px; }
.fxa-card-btn.selected { box-shadow:0 0 0 2px var(--afims-primary, #0035A9), var(--sh-md, 0 4px 12px rgba(0,0,0,.12)); }
.fxa-stat { display:inline-block;padding:2px 9px;border-radius:999px;font-size:11px;font-weight:700;white-space:nowrap;background:#DCF1E3;color:#166534; }
/* the pro-forma card: same look as the IAR module's Pro-forma JEV (Book, Particulars, account table, total, Print JEV / Submit) */
.fxa-dpg { display:grid;grid-template-columns:minmax(0,7fr) minmax(0,5fr);gap:18px;align-items:start; }
.fxa-dpg-l { border:1px solid var(--afims-border, #E4ECF2);border-radius:10px;padding:16px;min-width:0; }
.fxa-zoom { display:inline-flex;align-items:center;border:1px solid var(--afims-border, #E4ECF2);border-radius:8px;overflow:hidden;background:var(--afims-surface, #fff); }
.fxa-zoom button { border:0;background:none;padding:5px 11px;font-size:13px;font-weight:600;cursor:pointer;color:var(--afims-text, #1A1B21); }
.fxa-zoom button:hover { background:var(--afims-surface-subtle, #F4F7FA); }
.fxa-zoom #fxa-zoom-val { min-width:56px;border-left:1px solid var(--afims-border, #E4ECF2);border-right:1px solid var(--afims-border, #E4ECF2);font-size:12px; }
.fxa-dep-sch { width:100%;height:calc(100vh - 360px);min-height:300px;border:1px solid var(--afims-border, #E4ECF2);border-radius:8px;background:#fff; }
@media (max-width:900px) { .fxa-dpg { grid-template-columns:1fr; } }
.fxa-pf-title { font-size:11px; font-weight:600; text-transform:uppercase; letter-spacing:.04em; color:var(--afims-text-muted, #62657E); margin:0 0 14px; }
.fxa-pf-lbl { display:block; margin:0 0 6px; font-size:12px; font-weight:700; text-transform:uppercase; letter-spacing:.04em; color:var(--afims-text, #1A1B21); }
.fxa-pf-lbl .req { color:#DC3545; } .fxa-pf-lbl .opt { font-weight:400; text-transform:none; letter-spacing:0; color:var(--afims-text-muted, #62657E); }
.fxa-pf-input { width:100%; box-sizing:border-box; padding:9px 12px; font-size:14px; font-family:inherit; color:var(--afims-text, #1A1B21);
    background:var(--afims-surface, #fff); border:1px solid var(--afims-border, #E4ECF2); border-radius:8px; }
.fxa-pf-input:focus { outline:none; border-color:var(--afims-primary, #0035A9); }
.fxa-pf-input[readonly], .fxa-pf-input:disabled { background:var(--afims-surface-subtle, #F4F7FA); color:var(--afims-text-secondary, #5B5E73); }
.fxa-pf-field { margin-bottom:16px; }
.fxa-pf-tbl { border:1px solid var(--afims-border, #E4ECF2); border-radius:10px; overflow:visible; }
.fxa-pf-row { display:grid; grid-template-columns:minmax(0, 1fr) 190px 190px; align-items:center; border-top:1px solid var(--afims-border, #E4ECF2); }
.fxa-pf-row:first-child { border-top:0; }
.fxa-pf-row > div { padding:10px 12px; min-width:0; }
.fxa-pf-row-e { grid-template-columns:minmax(0,1fr) 170px 170px 38px; }
select.fxa-pf-input { padding-right:6px; }
.fxa-dp-del { width:30px;height:30px;border:1px solid rgba(220,53,69,.4);border-radius:6px;background:none;color:#DC3545;font-size:18px;line-height:1;cursor:pointer; }
.fxa-dp-del:hover { background:#DC3545;color:#fff; }
.fxa-pf-head { background:var(--afims-surface-subtle, #F4F7FA); font-size:12px; font-weight:600; color:var(--afims-text-secondary, #5B5E73); border-radius:10px 10px 0 0; }
.fxa-pf-head > div:nth-child(n+2) { text-align:center; }
.fxa-pf-money { display:flex; align-items:center; gap:8px; } .fxa-pf-money span { color:var(--afims-text-secondary, #5B5E73); }
.fxa-pf-money .fxa-pf-input { text-align:right; }
.fxa-pf-total { background:var(--afims-surface-subtle, #F4F7FA); font-weight:700; border-radius:0 0 10px 10px; }
.fxa-pf-total .lbl { text-align:right; font-size:12px; text-transform:uppercase; letter-spacing:.04em; }
.fxa-pf-total .fxa-pf-money { justify-content:space-between; }
.fxa-pf-actions { display:flex; justify-content:flex-end; margin-top:14px; }
.fxa-pf-btn { height:38px; padding:0 24px; border-radius:8px; border:1px solid var(--afims-heading-fill, #000E3E); background:var(--afims-heading-fill, #000E3E);
    color:var(--afims-pure-white, #FFFFFF); font-size:13px; font-weight:600; font-family:'IBM Plex Sans',sans-serif; cursor:pointer; }
.fxa-ef-err.fxa-pf-ok { background:#E7F6EC; color:#166534; border:1px solid #BBE5C8; }
.fxa-pf-btn:hover:not(:disabled) { opacity:.9; } .fxa-pf-btn:disabled { opacity:.5; cursor:not-allowed; }
#fxa-dep-create-print { height:38px; padding:0 16px; font-size:13px; }
@media (max-width:900px) { .fxa-pf-row { grid-template-columns:minmax(0, 1fr) 1fr 1fr; } }
.fxa-stat-pend { background:#FEF3C7;color:#92400E; }
.fxa-stat-demolished { background:#FEE2E2;color:#991B1B; }
.fxa-dontag { display:inline-block;margin-top:4px;margin-right:4px;padding:2px 8px;border-radius:999px;background:#E6EBF6;color:#0035A9;font-size:10px;font-weight:700;letter-spacing:.03em;white-space:nowrap; }
/* a NEW ASSET ACQUISITION (added to the account in the current year) is highlighted */
#fxa-root .nha-tbl tr.fxa-new td { background:#ECF8F0; }
#fxa-root .nha-tbl tr.fxa-new td:first-child { box-shadow:inset 3px 0 0 #16A34A; }
html.afims-dark[data-bs-theme="dark"] #fxa-root .nha-tbl tr.fxa-new td { background:#12301F; }
.fxa-newtag { display:inline-block;margin-top:4px;padding:2px 8px;border-radius:999px;background:#DCF1E3;color:#166534;font-size:10px;font-weight:700;letter-spacing:.03em;white-space:nowrap; }
.fxa-newnote { margin:0 0 14px;padding:10px 14px;border-radius:8px;background:#ECF8F0;border:1px solid #B6DEC2;color:#166534;font-size:12px;font-weight:600; }
/* Quarterly report: the quarter picker */
.fxa-qtr-picker { display:grid;grid-template-columns:repeat(4, minmax(0, 1fr));gap:8px; }
.fxa-qtr-opt { display:flex;flex-direction:column;align-items:center;gap:2px;padding:10px 4px;border-radius:8px;cursor:pointer;font-size:15px;font-weight:700;font-family:inherit;
    border:1px solid var(--afims-border, #E4ECF2);background:var(--afims-surface, #FFFFFF);color:var(--afims-text, #1A1B21); }
.fxa-qtr-opt small { font-size:10px;font-weight:500;color:var(--afims-text-muted, #62657E); }
.fxa-qtr-opt:hover, .fxa-qtr-opt.active { border-color:var(--afims-primary, #0035A9);background:var(--afims-primary-soft, #E6EBF6); }
/* Edit window */
.fxa-ef { display:flex;flex-direction:column;gap:4px; }
.fxa-ef label { font-size:11px;font-weight:600;text-transform:uppercase;letter-spacing:.04em;color:var(--afims-text-muted, #62657E); }
.fxa-ef label i { color:#DC2626;font-style:normal; }
.fxa-ef-input { width:100%;box-sizing:border-box;padding:9px 12px;font-size:14px;font-family:inherit;color:var(--afims-text, #1A1B21);
    background:var(--afims-surface, #FFFFFF);border:1px solid var(--afims-border, #E4ECF2);border-radius:8px; }
.fxa-ef-input:focus { outline:none;border-color:var(--afims-primary, #0035A9); }
.fxa-ef-input[readonly] { background:var(--afims-surface-subtle, #F4F7FA);color:var(--afims-text-secondary, #5B5E73); }
.fxa-ef[hidden] { display:none; }
.fxa-ef-err { display:none;margin-top:12px;padding:9px 12px;border-radius:8px;background:#FEE2E2;color:#991B1B;font-size:12px;font-weight:600; }
.fxa-ef-err.show { display:block; }
/* View window */
.fxa-grid { display:grid;grid-template-columns:repeat(2, minmax(0, 1fr));gap:12px 24px; }
.fxa-k { font-size:11px;font-weight:600;text-transform:uppercase;letter-spacing:.04em;color:var(--afims-text-muted, #62657E); }
.fxa-v { font-size:13px;color:var(--afims-text, #1A1B21);margin-top:2px;word-break:break-word; }
.fxa-card { border:1px solid var(--afims-border, #E4ECF2);border-radius:10px;padding:14px 16px;margin-bottom:14px; }
.fxa-card h4 { margin:0 0 10px;font-size:13px;font-weight:700;color:var(--afims-heading-fill, #000E3E); }
html.afims-dark[data-bs-theme="dark"] .fxa-card h4 { color:#FFFFFF; }
@media (max-width:760px) { .fxa-grid { grid-template-columns:minmax(0, 1fr); } }
</style>

<div id="fxa-root" class="nha-root">

    <!-- ── HEADER ─────────────────────────────────────────── -->
    <div class="app-page-header no-print">
        <div class="app-page-header-icon">
            <svg width="22" height="22" fill="none" viewBox="0 0 24 24" stroke="#fff" stroke-width="1.8">
                <path stroke-linecap="round" stroke-linejoin="round" d="M20 7l-8-4-8 4m16 0l-8 4m8-4v10l-8 4m0-10L4 7m8 4v10M4 7v10l8 4"/>
            </svg>
        </div>
        <div>
            <h1 class="app-page-title">Fixed Assets</h1>
            <p class="app-page-subtitle">Infrastructure projects transferred from Construction in Progress to Fixed Assets, with their area and cost per unit.</p>
        </div>
        <div class="app-page-header-actions">
            <button id="fxa-preview-report" type="button" class="nha-btn-hdr" title="Preview the Lapsing Schedule of the selected tab (print for signature)">
                <svg width="13" height="13" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z"/></svg>
                Preview Report
            </button>
            <button id="fxa-qtr-report" type="button" class="nha-btn-hdr" title="Preview the Quarterly Depreciation Schedule of the selected tab (print for signature)">
                <svg width="13" height="13" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M9 17v-2m3 2v-4m3 4v-6m2 10H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                Quarterly Report
            </button>
            <button id="fxa-create-jev" type="button" class="nha-btn-hdr" title="Create the depreciation JEV of this category for a quarter" style="display:none;">
                <svg width="13" height="13" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4v16m8-8H4"/></svg>
                Create JEV
            </button>
            <button id="fxa-refresh" type="button" class="nha-btn-hdr" title="Refresh">
                <svg width="13" height="13" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/></svg>
                Refresh
            </button>
        </div>
    </div>

    <!-- ── CARDS (GET /infra-iar/fa-summary): Total Fixed Assets / Accumulated Depreciation / Net Book Value, and the breakdown by category ── -->
    <div id="fxa-summary" class="no-print">
        <div class="nha-summary" style="grid-template-columns:repeat(3, minmax(0, 1fr));">
            <div class="nha-sc nha-sc-navy">
                <div class="nha-sc-top"><div><div class="nha-sc-label">Total Fixed Assets</div><div class="nha-sc-val" id="fxa-k-total">—</div></div></div>
                <p class="nha-kpi-sub">Acquisition Cost · <span id="fxa-k-count">—</span></p>
            </div>
            <div class="nha-sc nha-sc-amber">
                <div class="nha-sc-top"><div><div class="nha-sc-label">Accumulated Depreciation</div><div class="nha-sc-val" id="fxa-k-accum">—</div></div></div>
                <p class="nha-kpi-sub" id="fxa-k-asof">As of —</p>
            </div>
            <div class="nha-sc nha-sc-green">
                <div class="nha-sc-top"><div><div class="nha-sc-label">Net Book Value</div><div class="nha-sc-val" id="fxa-k-nbv">—</div></div></div>
                <p class="nha-kpi-sub">Total Cost − Accum. Depr.</p>
            </div>
        </div>
        <div style="font-size:13px;font-weight:700;margin:4px 0 10px;">Fixed Asset Breakdown by Category</div>
        <div class="nha-summary" id="fxa-breakdown" style="grid-template-columns:repeat(auto-fit, minmax(230px, 1fr));"><div class="fxa-k" style="grid-column:1/-1;padding:14px;">Loading category breakdown…</div></div>
    </div>
    <!-- ── TABS: one per fixed-asset account (account titles only) ── -->
    <div class="nha-tabs no-print" id="fxa-tabs"></div>

    <!-- ── FILTERS ────────────────────────────────────────── -->
    <div class="nha-filters no-print" id="fxa-main-filters">
        <div class="nha-filter-row">
            <div class="nha-filter-group nha-filter-group-search">
                <label class="nha-filter-label">Search</label>
                <div class="nha-filter-search-wrap">
                    <svg class="nha-filter-search-icon" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/>
                    </svg>
                    <input type="text" id="fxa-filter-search" class="nha-filter-input" placeholder="Search project code, project name, location, contractor, book…">
                    <button class="nha-filter-clear-btn" id="fxa-search-clear" hidden type="button">×</button>
                </div>
            </div>
            <!-- searchable dropdowns (built by fxa_fcBuild(); the choices come from GET /infra-iar/fa-filter-options) -->
            <div class="nha-filter-group">
                <label class="nha-filter-label">Book of Accounts</label>
                <div class="fxa-fc" id="fxa-fc-book" data-all="All books"></div>
            </div>
            <div class="nha-filter-group">
                <label class="nha-filter-label">Regional Office/District Office</label>
                <div class="fxa-fc fxa-fc-right" id="fxa-fc-region" data-all="All offices"></div>
            </div>
        </div>
    </div>

    <!-- ── TABLE ──────────────────────────────────────────── -->
    <div class="nha-table-wrap" id="fxa-main-table">
        <div class="nha-tbl-scroll">
            <table class="nha-tbl">
                <thead>
                    <tr>
                        <th>RESPONSIBILITY <br> CENTER</th>
                        <th>DESCRIPTION</th>
                        <th class="fxa-mplc-col">ASSET <br> ACCOUNT</th>
                        <th>LOCATION</th>
                        <th>STATUS</th>
                        <th>CONTRACTOR</th>
                        <th>JEV <br> REFERENCE</th>
                        <th>DATE ACQUIRED / <br> DONATED</th>
                        <th style="text-align:right;">ACQUISITION <br> COST</th>
                        <th style="text-align:right;">TOTAL BOOK <br> BALANCE</th>
                        <th class="fxa-dep-col" style="text-align:right;">ESTIMATED USEFUL <br> LIFE (IN YEARS)</th>
                        <th class="fxa-dep-col" style="text-align:right;">SALVAGE / <br> RESIDUAL VALUE</th>
                        <th class="fxa-dep-col" style="text-align:right;">MONTHLY <br> DEPRECIATION</th>
                        <th class="fxa-dep-col" style="text-align:right;">ACCUM. <br> DEPRECIATION</th>
                        <th style="text-align:right;">BOOK <br> VALUE</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody id="fxa-tbody">
                    <tr><td colspan="15"><div class="nha-loader"><div class="nha-spinner-sm"></div> Loading…</div></td></tr>
                </tbody>
            </table>
        </div>
        <div class="nha-pag-wrap">
            <span class="nha-pag-info">Showing <strong><span id="fxa-from">0</span>–<span id="fxa-to">0</span></strong> of <strong><span id="fxa-total">0</span></strong></span>
            <div id="fxa-pagination" class="nha-pag-btns"></div>
        </div>
    </div>

    <!-- ── DEPRECIATION ENTRIES TAB (GET /infra-iar/depreciation-entries): the submitted depreciation JEVs, latest period first — filter: Category ── -->
    <div id="fxa-dep-pane" style="display:none;">
        <div class="nha-filters no-print">
            <div class="nha-filter-row">
                <div class="nha-filter-group">
                    <label class="nha-filter-label">Category</label>
                    <select id="fxa-dep-category" class="nha-filter-input" style="min-width:260px;"><option value="">All categories</option></select>
                </div>
            </div>
        </div>
        <div class="nha-table-wrap">
            <div class="nha-tbl-scroll">
                <table class="nha-tbl">
                    <thead><tr>
                        <th>PERIOD</th><th>JEV NO.</th><th>DATE</th><th>PARTICULARS</th><th style="text-align:center;">STATUS</th><th>Actions</th>
                    </tr></thead>
                    <tbody id="fxa-dep-tbody"><tr><td colspan="6"><div class="nha-loader"><div class="nha-spinner-sm"></div> Loading…</div></td></tr></tbody>
                </table>
            </div>
            <div class="nha-pag-wrap"><span class="nha-pag-info"><strong id="fxa-dep-count">0</strong> entries</span></div>
        </div>
    </div>

    <!-- ── CREATE DEPRECIATION JEV (POST /infra-iar/depreciation-submit): the user selects the Book; the particulars and the accounts come from the category ── -->
    <div class="nha-overlay" id="fxa-dep-create">
        <div class="nha-modal u-modal-lg" style="width:100vw !important;max-width:100vw !important;height:100vh !important;max-height:100vh !important;border-radius:0 !important;">
            <div class="nha-modal-hdr">
                <h3>Create Depreciation JEV</h3>
                <button type="button" class="nha-modal-close" id="fxa-dep-create-close" aria-label="Close">&times;</button>
            </div>
            <div class="nha-modal-body" id="fxa-dep-create-body"></div>
            <div class="nha-modal-foot">
                <button type="button" class="nha-btn nha-btn-ghost" id="fxa-dep-create-cancel">Close</button>
            </div>
        </div>
    </div>
    <!-- ── VIEW WINDOW ────────────────────────────────────── -->
    <div class="nha-overlay" id="fxa-overlay">
        <div class="nha-modal u-modal-lg">
            <div class="nha-modal-hdr">
                <h3 id="fxa-view-title">Fixed Assets</h3>
                <button type="button" class="nha-modal-close" id="fxa-view-close" aria-label="Close">&times;</button>
            </div>
            <div class="nha-modal-body" id="fxa-view-body"></div>
            <div class="nha-modal-foot">
                <button type="button" class="nha-btn nha-btn-ghost" id="fxa-view-close2">Close</button>
            </div>
        </div>
    </div>

    <!-- ── SIGNATORIES: asked before a report opens ── -->
    <div class="nha-overlay" id="fxa-sig-overlay">
        <div class="nha-modal" style="max-width:460px;">
            <div class="nha-modal-hdr"><h3>Signatories</h3><button type="button" class="nha-modal-close" id="fxa-sig-close" aria-label="Close">&times;</button></div>
            <div class="nha-modal-body">
                <div class="fxa-ef-err" id="fxa-sig-err"></div>
                <div class="fxa-k" style="margin-bottom:4px;">Prepared by</div>
                <div style="display:grid;grid-template-columns:1fr 1fr;gap:8px;margin-bottom:14px;"><input type="text" id="fxa-sig-n0" class="fxa-ef-input" placeholder="Name"><input type="text" id="fxa-sig-p0" class="fxa-ef-input" placeholder="Position/Title"></div>
                <div class="fxa-k" style="margin-bottom:4px;">Reviewed by</div>
                <div style="display:grid;grid-template-columns:1fr 1fr;gap:8px;margin-bottom:14px;"><input type="text" id="fxa-sig-n1" class="fxa-ef-input" placeholder="Name"><input type="text" id="fxa-sig-p1" class="fxa-ef-input" placeholder="Position/Title"></div>
                <div class="fxa-k" style="margin-bottom:4px;">Certified correct</div>
                <div style="display:grid;grid-template-columns:1fr 1fr;gap:8px;"><input type="text" id="fxa-sig-n2" class="fxa-ef-input" placeholder="Name"><input type="text" id="fxa-sig-p2" class="fxa-ef-input" placeholder="Position/Title"></div>
            </div>
            <div class="nha-modal-foot"><button type="button" class="nha-btn nha-btn-ghost" id="fxa-sig-cancel">Cancel</button><button type="button" class="fxa-pf-btn" id="fxa-sig-ok">Open report</button></div>
        </div>
    </div>

    <!-- ── QUARTERLY REPORT: the year (the current year unless another is entered) and the quarter ── -->
    <div class="nha-overlay" id="fxa-qtr-overlay">
        <div class="nha-modal" style="max-width:380px;">
            <div class="nha-modal-hdr">
                <h3 id="fxa-qtr-title">Quarterly Depreciation Report</h3>
                <button type="button" class="nha-modal-close" id="fxa-qtr-close" aria-label="Close">&times;</button>
            </div>
            <div class="nha-modal-body">
                <div class="fxa-ef" style="margin-bottom:14px;"><label for="fxa-qtr-year">Year</label><input type="number" id="fxa-qtr-year" class="fxa-ef-input" min="2000" max="2100" step="1" inputmode="numeric"></div>
                <div class="fxa-k" style="margin-bottom:8px;">Choose the quarter</div>
                <div id="fxa-qtr-picker" class="fxa-qtr-picker">
                    <button type="button" class="fxa-qtr-opt" data-qtr="1">Q1<small>Jan – Mar</small></button>
                    <button type="button" class="fxa-qtr-opt" data-qtr="2">Q2<small>Apr – Jun</small></button>
                    <button type="button" class="fxa-qtr-opt" data-qtr="3">Q3<small>Jul – Sep</small></button>
                    <button type="button" class="fxa-qtr-opt" data-qtr="4">Q4<small>Oct – Dec</small></button>
                </div>
            </div>
        </div>
    </div>

    <!-- ── EDIT WINDOW (PUT /infra-iar/update): the project details; the cost, the account and the transfer are not changed here ── -->
    <div class="nha-overlay" id="fxa-edit-overlay">
        <div class="nha-modal">
            <div class="nha-modal-hdr">
                <h3 id="fxa-edit-title">Edit Fixed Asset</h3>
                <button type="button" class="nha-modal-close" id="fxa-edit-close" aria-label="Close">&times;</button>
            </div>
            <div class="nha-modal-body">
                <div class="fxa-grid">
                    <div class="fxa-ef"><label id="fxa-l-swa">SWA No.</label><input type="text" id="fxa-e-swa" class="fxa-ef-input" readonly tabindex="-1"></div>
                    <div class="fxa-ef"><label id="fxa-l-project">Project</label><input type="text" id="fxa-e-project" class="fxa-ef-input" readonly tabindex="-1"></div>
                    <div class="fxa-ef"><label id="fxa-l-contract">Contract</label><input type="text" id="fxa-e-contract" class="fxa-ef-input" maxlength="255"></div>
                    <div class="fxa-ef" id="fxa-f-loc" hidden><label>Location <i>*</i></label><input type="text" id="fxa-e-loc" class="fxa-ef-input" maxlength="255"></div>
                    <div class="fxa-ef"><label>TCT No.</label><input type="text" id="fxa-e-tct" class="fxa-ef-input" maxlength="100"></div>
                    <div class="fxa-ef"><label>Area in SQM / Units <i>*</i></label><input type="text" id="fxa-e-area" class="fxa-ef-input" inputmode="decimal"></div>
                    <div class="fxa-ef" id="fxa-f-duration"><label>Contract Duration</label><input type="text" id="fxa-e-duration" class="fxa-ef-input" maxlength="100"></div>
                    <div class="fxa-ef" id="fxa-f-start"><label>Date Started <i>*</i></label><input type="date" id="fxa-e-start" class="fxa-ef-input"></div>
                    <div class="fxa-ef"><label id="fxa-l-end">Completion Date (Revised) <i>*</i></label><input type="date" id="fxa-e-end" class="fxa-ef-input"></div>
                </div>
                <div class="fxa-ef-err" id="fxa-e-err"></div>
            </div>
            <div class="nha-modal-foot">
                <button type="button" class="nha-btn nha-btn-ghost" id="fxa-edit-cancel">Cancel</button>
                <button type="button" class="nha-btn nha-btn-primary" id="fxa-edit-save">Save</button>
            </div>
        </div>
    </div>

    <?php include __DIR__ . '/form/asset-disposal-form.php'; ?>

</div><!-- /#fxa-root -->

<script>
/* ══════════════════════════════════════════════════════════════
   FIXED ASSETS   prefix: fxa_   (GET /infra-iar/fixed-assets)
═══════════════════════════════════════════════════════════════ */
const FXA_API = '<?php echo $_mi_api; ?>' + '/infra-iar';
const FXA_PAGE_SIZE = 10;
let fxa_page = 1, fxa_rows = [], fxa_timer = null;
let fxa_tab = '', fxa_tabTitle = '';        // the active tab: a fixed-asset account (1-06-04-010 …) and its title
let fxa_autoView = new URLSearchParams(window.location.search).get('open') || '';   // ?open= (from the Construction in Progress page; not ?view=, which the framework itself reads as a template name): open this project's View window once the list is loaded

const FXA_BASE = '<?php echo $_mi_api; ?>';
const FXA_DEP = 'DEP';                      // the code of the Depreciation Entries tab
const fxa_$ = id => document.getElementById(id);
function fxa_authHeaders(extra = {}) {
    const t = window.ew && window.ew.API_JWT_TOKEN;
    return t ? { ...extra, 'X-Authorization': 'Bearer ' + t } : extra;
}
function fxa_esc(v) { return String(v ?? '').replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;'); }
const fxa_dash  = v => (v === null || v === undefined || v === '') ? '—' : fxa_esc(v);
const fxa_money = v => Number(v || 0).toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
const fxa_orDash = v => (v === null || v === undefined || v === '') ? '—' : fxa_money(v);
/* Land is not depreciated: its useful life, salvage value and accumulated depreciation show a dash */
const fxa_isLand = r => r.useful_life_years === null || r.useful_life_years === undefined;
const FXA_LAND = '1-06-01-010';
let fxa_sub = new URLSearchParams(window.location.search).get('sub') || '';   // the MPLC card selected ('' = all four); ?sub= comes from the Construction in Progress page
const FXA_MPLC = 'MPLC';                                         // the MPLC tab: Power Supply Systems, School Buildings, Hospitals and Health Centers, Markets                                  // the Land account: not depreciated
const fxa_cols = () => fxa_tab === FXA_LAND ? 11 : (fxa_tab === FXA_MPLC ? 16 : 15);           // columns shown (the table's colspan)
/* the account names shown on this page (the same as the tabs): "1-06-02-990-02 - Other Land Improvements …" reads "1-06-02-990-02 - Land Improvements" */
const FXA_NAMES = { '1-06-04-010': 'Building', '1-06-09-020': 'Leased Assets Improvements', '1-06-01-010': 'Land',
    '1-06-04-990-03': 'Other Structure - Properties Held for Rent Building', '1-06-02-990-02': 'Land Improvements' };
const fxa_catName = c => { const code = String(c || '').split(' - ')[0].trim(); return FXA_NAMES[code] ? code + ' - ' + FXA_NAMES[code] : c; };
/* the status of the asset: Existing (set automatically, a donated asset too) / Demolished (set by its disposal JEV: Actions → Disposed Asset) */
const fxa_statusChip = v => `<span class="fxa-stat fxa-stat-${fxa_esc(String(v || 'Existing').toLowerCase())}">${fxa_esc(v || 'Existing')}</span>`;
const fxa_life = r => fxa_isLand(r) ? '—' : fxa_esc(String(r.useful_life_years));
const fxa_dep  = (r, v) => fxa_isLand(r) ? '—' : fxa_money(v);

/* ── Filters: Book of Accounts and Regional Office/District Office — searchable dropdowns ── */
const FXA_FC = { 'fxa-fc-book': { param: 'book_id', key: 'books' }, 'fxa-fc-region': { param: 'rc_id', key: 'regions' } };
const fxa_fcSel  = { book_id: '', rc_id: '' };                // the chosen value of each filter ('' = all)
let   fxa_fcData = { books: [], regions: [] };                // [{value, label}] from GET /infra-iar/fa-filter-options
function fxa_fcBuild() {
    Object.entries(FXA_FC).forEach(([id, cfg]) => {
        const wrap = fxa_$(id);
        if (!wrap) return;
        wrap.innerHTML = '<input type="text" class="nha-filter-input" autocomplete="off" placeholder="' + fxa_esc(wrap.dataset.all) + '">'
            + '<button type="button" class="fxa-fc-clear" hidden title="Clear">×</button><div class="fxa-fc-list"></div>';
        const input = wrap.querySelector('input'), list = wrap.querySelector('.fxa-fc-list'), clear = wrap.querySelector('.fxa-fc-clear');
        let shown = [];
        const labelOf = v => (fxa_fcData[cfg.key].find(o => String(o.value) === String(v)) || {}).label || '';
        const sync = () => { input.value = labelOf(fxa_fcSel[cfg.param]); clear.hidden = !fxa_fcSel[cfg.param]; };
        const render = () => {
            const q = input.dataset.typing === '1' ? input.value.trim().toLowerCase() : '';     // the shown label is not a search
            shown = fxa_fcData[cfg.key].filter(o => !q || String(o.label).toLowerCase().includes(q));
            list.innerHTML = '<div class="fxa-fc-opt" data-i="-1">' + fxa_esc(wrap.dataset.all) + '</div>'
                + (shown.length ? shown.map((o, i) => '<div class="fxa-fc-opt' + (String(o.value) === String(fxa_fcSel[cfg.param]) ? ' active' : '') + '" data-i="' + i + '">' + fxa_esc(o.label) + '</div>').join('')
                                : '<div class="fxa-fc-empty">No match</div>');
        };
        const choose = v => {
            fxa_fcSel[cfg.param] = v;
            input.dataset.typing = '0'; wrap.classList.remove('open'); sync();
            fxa_page = 1; fxa_load();
        };
        input.addEventListener('focus', () => { input.dataset.typing = '0'; input.select(); wrap.classList.add('open'); render(); });
        input.addEventListener('click', () => { if (!wrap.classList.contains('open')) { wrap.classList.add('open'); render(); } });
        input.addEventListener('input', () => { input.dataset.typing = '1'; wrap.classList.add('open'); render(); });
        input.addEventListener('keydown', e => {
            if (e.key === 'Escape') { wrap.classList.remove('open'); sync(); input.blur(); }
            if (e.key === 'Enter') { e.preventDefault(); if (shown.length === 1 || (input.dataset.typing === '1' && shown[0])) choose(String(shown[0].value)); }
        });
        input.addEventListener('blur', () => { wrap.classList.remove('open'); input.dataset.typing = '0'; sync(); });   // half-typed text goes back to the chosen value
        list.addEventListener('mousedown', e => {
            const opt = e.target.closest('.fxa-fc-opt');
            if (!opt) return;
            e.preventDefault();
            const i = Number(opt.dataset.i);
            choose(i < 0 ? '' : String(shown[i].value));
        });
        clear.addEventListener('mousedown', e => { e.preventDefault(); choose(''); });
        wrap._sync = sync;
        sync();
    });
}
async function fxa_loadFilterOptions() {
    try {
        const res  = await fetch(`${FXA_API}/fa-filter-options`, { credentials: 'same-origin', headers: fxa_authHeaders() });
        const json = await res.json();
        if (json.success) {
            fxa_fcData = { books: json.data.books || [], regions: json.data.regions || [] };
            Object.keys(FXA_FC).forEach(id => fxa_$(id)?._sync?.());
        }
    } catch (e) { /* the filters just stay empty */ }
}

/* ── the cards: Total Fixed Assets / Accumulated Depreciation / Net Book Value and the breakdown by category (GET /infra-iar/fa-summary) ── */
const fxa_compact = v => { const n = Number(v) || 0, a = Math.abs(n), sg = n < 0 ? '-' : ''; return a >= 1e9 ? sg + '₱ ' + (a / 1e9).toFixed(2) + 'B' : a >= 1e6 ? sg + '₱ ' + (a / 1e6).toFixed(2) + 'M' : a >= 1e3 ? sg + '₱ ' + (a / 1e3).toFixed(1) + 'K' : sg + '₱ ' + fxa_money(a); };
async function fxa_loadSummary() {
    try {
        const res  = await fetch(`${FXA_API}/fa-summary`, { credentials: 'same-origin', cache: 'no-store', headers: fxa_authHeaders() });
        const json = await res.json();
        if (!json.success) return;
        const d = json.data, n = Number(d.asset_count) || 0;
        fxa_$('fxa-k-total').textContent = fxa_compact(d.total_cost);
        fxa_$('fxa-k-count').textContent = n.toLocaleString('en-PH') + ' asset' + (n === 1 ? '' : 's');
        fxa_$('fxa-k-accum').textContent = fxa_compact(d.accum_depreciation);
        fxa_$('fxa-k-asof').textContent = 'As of ' + new Date(d.as_of + 'T00:00:00').toLocaleDateString('en-PH', { year: 'numeric', month: 'short', day: 'numeric' }) + ' · Excl. Land';
        fxa_$('fxa-k-nbv').textContent = fxa_compact(d.net_book_value);
        // every category: its net book value, accumulated depreciation and number of assets; a click opens its tab
        fxa_$('fxa-breakdown').innerHTML = (d.categories || []).map((c, i) => `<div class="nha-sc nha-sc-${FXA_CARD_COLORS[i % FXA_CARD_COLORS.length]} fxa-card-btn" role="button" tabindex="0" data-account="${fxa_esc(c.account)}" title="Open the ${fxa_esc(c.name)} tab">
            <div class="nha-sc-top"><div><div class="nha-sc-label">${fxa_esc(c.name)}</div><div class="nha-sc-val" style="font-size:1.25rem;">₱${fxa_money(c.nbv)}</div></div></div>
            <p class="nha-kpi-sub">${c.account === FXA_LAND ? '' : 'Depr: ₱' + fxa_money(c.depreciation) + ' · '}${c.count} record${c.count === 1 ? '' : 's'}</p></div>`).join('');
        fxa_markCard();
        fxa_$('fxa-breakdown').querySelectorAll('[data-account]').forEach(el => {
            const go = () => { const a = el.dataset.account, mplc = ['1-06-03-050', '1-06-04-020', '1-06-04-030', '1-06-04-040'].includes(a); if (mplc) { fxa_sub = a; fxa_selectTab(FXA_MPLC, true); } else fxa_selectTab(a, true); };
            el.addEventListener('click', go);
            el.addEventListener('keydown', e => { if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); go(); } });
        });
    } catch (e) { /* the cards just stay empty */ }
}
/* the tabs: one per fixed-asset account, labelled with the account title only; the first one opens */
async function fxa_loadTabs() {
    try {
        const res  = await fetch(`${FXA_API}/fa-categories`, { credentials: 'same-origin', headers: fxa_authHeaders() });
        const json = await res.json();
        const tabs = json.success ? (json.data || []) : [];
        fxa_$('fxa-tabs').innerHTML = tabs.map(t => `<button type="button" class="nha-tab" data-code="${fxa_esc(t.account_code)}" data-title="${fxa_esc(t.account_title)}">${fxa_esc(t.account_title)}</button>`).join('')
            + `<button type="button" class="nha-tab" data-code="${FXA_DEP}" data-title="Depreciation Entries">Depreciation Entries</button>`;   // the last tab: the submitted depreciation JEVs
        fxa_$('fxa-tabs').querySelectorAll('.nha-tab').forEach(b => b.addEventListener('click', () => fxa_selectTab(b.dataset.code)));
        const want = new URLSearchParams(window.location.search).get('tab');          // ?tab= (from the Construction in Progress page): open that tab
        if (want === FXA_DEP) fxa_selectTab(FXA_DEP, true);
        else if (tabs.length) fxa_selectTab((tabs.find(t => t.account_code === want) || tabs[0]).account_code, true);
    } catch (e) { /* no tabs: the page then lists nothing */ }
}
const FXA_MPLC_DEFAULT = '1-06-03-050';   // Power Supply Systems
const FXA_CARD_COLORS = ['navy', 'amber', 'green', 'teal'];
/* the MPLC card selected in the breakdown above (fxa_sub) is outlined */
function fxa_markCard() {
    document.querySelectorAll('#fxa-breakdown .fxa-card-btn').forEach(c => c.classList.toggle('selected', fxa_tab === FXA_MPLC && c.dataset.account === fxa_sub));
}
/* ── Depreciation Entries tab: one row per category and quarter — "Created" (the depreciation JEV was submitted) or "Not yet created" (Create JEV) ──
   Like the old Asset Depreciation Tracking: ONE JEV per category per quarter — Debit the Depreciation expense account, Credit the Accumulated Depreciation account. */
const FXA_JEV_STATUS = { DRAFT: 'Draft', FOR_SECTION_CHIEF: 'For Section Chief', FOR_DIVISION_MANAGER: 'For Division Manager', FOR_DEPARTMENT_MANAGER: 'For Department Manager', APPROVED: 'Approved', POSTED: 'Posted', REVERSED: 'Reversed' };
const fxa_jevChip = s => `<span class="fxa-stat${s === 'Created' ? '' : ' fxa-stat-pend'}">${fxa_esc(s || '—')}</span>`;
const fxa_apprChip = s => `<span class="fxa-stat${['APPROVED', 'POSTED'].includes(s) ? '' : ' fxa-stat-pend'}">${fxa_esc(FXA_JEV_STATUS[s] || s || '—')}</span>`;
/* "… for the 2nd Quarter of 2026." → "Q2 2026" */
function fxa_depPeriod(p) { const m = /(\d)(?:st|nd|rd|th)\s+Quarter[^\d]*(\d{4})/i.exec(String(p || '')); return m ? 'Q' + m[1] + ' ' + m[2] : '—'; }
let fxa_depRows = [], fxa_depPf = null;
/* draws the rows of fxa_depRows: the submitted depreciation JEVs */
function fxa_depRender() {
    fxa_$('fxa-dep-tbody').innerHTML = fxa_depRows.length ? fxa_depRows.map((r, i) => `<tr>
        <td style="white-space:nowrap;font-weight:600;text-align:center;">${fxa_esc(r.period)}</td>
        <td style="white-space:nowrap;font-weight:600;text-align:center;color:var(--afims-primary, #0035A9);">${fxa_dash(r.jev_no)}</td>
        <td style="white-space:nowrap;text-align:center;">${fxa_dash(r.jev_date)}</td>
        <td style="min-width:320px;white-space:normal;">${fxa_dash(r.particulars)}</td>
        <td style="white-space:nowrap;text-align:center;">${r.jev_status ? fxa_apprChip(r.jev_status) : '—'}</td>
        <td style="white-space:nowrap;text-align:center;"><button type="button" class="nha-btn-act" style="margin-right:6px;" onclick="fxa_sigAsk(() => fxa_depSchedule(${i}))" title="The Quarterly Depreciation Schedule of this entry">Schedule</button><button type="button" class="nha-btn-act" onclick="fxa_depCreate(${i})">View</button></td></tr>`).join('')
        : '<tr><td colspan="6"><div class="nha-empty nha-empty-sm"><span class="nha-empty-title">No depreciation JEV has been submitted yet. Use Create JEV on a category\'s tab.</span></div></td></tr>';
    fxa_$('fxa-dep-count').textContent = fxa_depRows.length;
}
async function fxa_depLoad() {
    const params = new URLSearchParams({ category: fxa_$('fxa-dep-category').value });
    window.PagePreloader?.show();
    try {
        const res  = await fetch(`${FXA_API}/depreciation-entries?${params}`, { credentials: 'same-origin', cache: 'no-store', headers: fxa_authHeaders() });
        const json = await res.json();
        if (!json.success) throw new Error(json.message || 'Failed to load.');
        const catSel = fxa_$('fxa-dep-category');
        if (catSel.options.length <= 1) catSel.innerHTML = '<option value="">All categories</option>' + (json.categories || []).map(c => `<option value="${fxa_esc(c.value)}">${fxa_esc(c.label)}</option>`).join('');   // filled once
        fxa_depRows = json.data || [];
        fxa_depRender();
    } catch (e) {
        fxa_$('fxa-dep-tbody').innerHTML = `<tr><td colspan="6"><div class="nha-empty nha-empty-sm"><span class="nha-empty-title">${fxa_esc(e.message)}</span></div></td></tr>`;
    } finally {
        window.PagePreloader?.hide();
    }
}
/* Schedule: the Quarterly Depreciation Schedule of the submitted entry — its category, its quarter and year (the Quarterly Report, opened from the entry) */
async function fxa_depSchedule(i) {
    const r = fxa_depRows[i];
    if (!r) return;
    const win = window.open('', '_blank', 'width=1200,height=800,menubar=yes,toolbar=no,scrollbars=yes');   // opened in the click, then filled
    if (!win) { alert('Pop-up blocked. Allow pop-ups for this site and try again.'); return; }
    win.document.write('<p style="font-family:Arial;padding:20px;">Loading schedule…</p>');
    try {
        const params = new URLSearchParams({ search: '', page: 1, limit: 100000, account: r.account });
        const res  = await fetch(`${FXA_API}/fixed-assets?${params}`, { credentials: 'same-origin', headers: fxa_authHeaders() });
        const json = await res.json();
        if (!res.ok || !json.success) throw new Error(json.message || 'Failed to load the schedule.');
        fxa_printQuarterly(win, json.data || [], r.quarter, r.year, { name: r.category, account: r.account });
    } catch (e) {
        win.close();
        alert(e.message);
    }
}
/* Print JEV → the shared print preview (prp_open + prp_jevFromProforma, as in the IAR module): the rows as shown, the Particulars as typed; a created JEV prints with its real number and date */
function fxa_depPrintJev(rows, particulars, jev) {
    if (typeof prp_open !== 'function') { alert('The print preview is not available on this page.'); return; }
    prp_open(prp_jevFromProforma('', {
        rfa_number: '',
        draft: { rows, particulars },
        print_particulars: particulars,
        ...(jev && jev.jev_no ? { jev_no: jev.jev_no, jev_date: jev.jev_date || '' } : {}),
    }), { type: 'JEV' });
}
function fxa_depPrint() {
    const d = fxa_depPf;
    if (!d) return;
    const n = Number(d.amount) || 0, part = (fxa_$('fxa-dep-part') || {}).value || d.particulars;
    const rows = d.created && d.created.lines && d.created.lines.length
        ? d.created.lines.map(l => ({ code: l.account_code, title: l.account_title, debit: Number(l.debit) || 0, credit: Number(l.credit) || 0 }))
        : fxa_dpEntries().map(e => ({ code: e.account_code, title: e.account_title, debit: e.debit, credit: e.credit }));
    fxa_depPrintJev(rows, String(part).trim(), d.created);
}
let fxa_depViewJev = null;
function fxa_depPrintView() {
    const j = fxa_depViewJev;
    if (!j) return;
    fxa_depPrintJev((j.lines || []).map(l => ({ code: l.account_code, title: l.account_title, debit: Number(l.debit) || 0, credit: Number(l.credit) || 0 })), String(j.particulars || '').trim(), { jev_no: j.jev_no, jev_date: String(j.jev_date || '').split('T')[0] });
}
/* the message of a submitted pro-forma — the same wording as the IAR module */
const fxa_depSubmittedMsg = c => 'Submitted as Journal Entry Voucher <strong>' + fxa_esc(c.jev_no) + '</strong>' + (c.jev_status ? ' (' + fxa_esc(String(c.jev_status).replace(/_/g, ' ').toLowerCase()) + ')' : '') + ' — read-only. <a href="JournalEntryVoucher">Open Journal Entry Vouchers</a>';
/* Create JEV: the Book is chosen here; the particulars and the Debit / Credit accounts are those of the category */
function fxa_depCreate(i) { const r = fxa_depRows[i]; if (r) fxa_depCreateFor(r.account, r.year, r.quarter); }
function fxa_jevQuarter(q) {
    const year = parseInt(fxa_$('fxa-qtr-year').value, 10);
    if (!(year >= 2000 && year <= 2100)) { alert('Enter a valid year (2000 – 2100).'); fxa_$('fxa-qtr-year').focus(); return; }
    fxa_$('fxa-qtr-overlay').classList.remove('open');
    fxa_depCreateFor(fxa_jevAccount, year, q);
}
let fxa_dpRows = [];
const fxa_dpFmt = v => Number(v || 0).toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
const fxa_dpNum = v => { const n = parseFloat(String(v || '').replace(/,/g, '')); return isFinite(n) && n > 0 ? Math.round(n * 100) / 100 : 0; };
function fxa_dpAcctOptions(sel) {
    const ac = (fxa_depPf && fxa_depPf.accounts) || [];
    const grp = (label, side) => '<optgroup label="' + label + '">' + ac.filter(x => x.side === side).map(x => '<option value="' + fxa_esc(x.code) + '"' + (x.code === sel ? ' selected' : '') + '>' + fxa_esc(x.code + ' - ' + x.title) + '</option>').join('') + '</optgroup>';
    return '<option value="">Select the account</option>' + grp('Depreciation expense (Debit)', 'debit') + grp('Accumulated depreciation (Credit)', 'credit');
}
function fxa_dpRowsDraw() {
    const c = fxa_depPf.created, box = fxa_$('fxa-dp-rows');
    const ro = (v, al) => '<input type="text" class="fxa-pf-input" style="' + (al ? 'text-align:right;' : '') + '" value="' + fxa_esc(v) + '" readonly tabindex="-1">';
    if (c) {
        box.innerHTML = fxa_dpRows.map(r => '<div class="fxa-pf-row fxa-pf-row-e"><div>' + ro(r.label) + '</div><div class="fxa-pf-money"><span>' + (r.debit ? '₱' : '') + '</span>' + ro(r.debit ? fxa_dpFmt(r.debit) : '0.00', 1) + '</div><div class="fxa-pf-money"><span>' + (r.credit ? '₱' : '') + '</span>' + ro(r.credit ? fxa_dpFmt(r.credit) : '0.00', 1) + '</div><div></div></div>').join('');
    } else {
        box.innerHTML = fxa_dpRows.map((r, i) => '<div class="fxa-pf-row fxa-pf-row-e" data-i="' + i + '"><div><input type="text" class="fxa-pf-input fxa-dp-acct" placeholder="Search the account (code or name)"></div>'
            + '<div class="fxa-pf-money"><span>₱</span><input type="text" inputmode="decimal" class="fxa-pf-input fxa-dp-deb" placeholder="0.00" value="' + (r.debit ? fxa_dpFmt(r.debit) : '') + '"></div>'
            + '<div class="fxa-pf-money"><span>₱</span><input type="text" inputmode="decimal" class="fxa-pf-input fxa-dp-crd" placeholder="0.00" value="' + (r.credit ? fxa_dpFmt(r.credit) : '') + '"></div>'
            + '<div><button type="button" class="fxa-dp-del" title="Remove the row">&times;</button></div></div>').join('');
    }
    if (!c) fxa_dpBindAcct();
    fxa_dpTotals();
}
function fxa_dpSyncRow(row, r) {
    row.querySelector('.fxa-dp-deb').value = r.debit ? fxa_dpFmt(r.debit) : '';
    row.querySelector('.fxa-dp-crd').value = r.credit ? fxa_dpFmt(r.credit) : '';
    fxa_dpTotals();
}
/* the account of every row is searchable: type the code or the name, click a match */
function fxa_dpBindAcct() {
    document.querySelectorAll('.nha-ss-dropdown[data-own="fxa-dp"]').forEach(x => x.remove());
    const before = new Set(document.querySelectorAll('.nha-ss-dropdown'));
    const opts = ((fxa_depPf && fxa_depPf.accounts) || []).map(x => ({ value: x.code, label: x.title }));
    document.querySelectorAll('#fxa-dp-rows .fxa-dp-acct').forEach(inp => {
        const i = Number(inp.closest('.fxa-pf-row').dataset.i);
        const show = () => { const a = opts.find(x => x.value === fxa_dpRows[i].code); inp.value = a ? a.value + ' - ' + a.label : ''; };
        nhaSearchableSelect(inp, opts, o => { if (o) { fxa_dpRows[i].code = o.value; } show(); });
        inp.addEventListener('focus', () => { inp.value = ''; inp.dispatchEvent(new Event('input')); });
        inp.addEventListener('blur', show);
        show();
    });
    document.querySelectorAll('.nha-ss-dropdown').forEach(x => { if (!before.has(x)) x.dataset.own = 'fxa-dp'; });
}
function fxa_dpTotals() {
    const td = fxa_dpRows.reduce((x, r) => x + (r.debit || 0), 0), tc = fxa_dpRows.reduce((x, r) => x + (r.credit || 0), 0);
    fxa_$('fxa-dp-td').textContent = fxa_dpFmt(td); fxa_$('fxa-dp-tc').textContent = fxa_dpFmt(tc);
    const bal = fxa_$('fxa-dp-bal');
    if (!bal) return;
    const diff = Math.round((td - tc) * 100) / 100;
    bal.textContent = diff === 0 ? (td > 0 ? 'Balanced' : '') : 'Out of balance by ₱' + fxa_dpFmt(Math.abs(diff)) + ' (' + (diff > 0 ? 'Debit' : 'Credit') + ' is higher)';
    bal.style.color = diff === 0 ? '#166534' : '#B91C1C';
}
function fxa_dpEntries() {
    const ac = Object.fromEntries(((fxa_depPf && fxa_depPf.accounts) || []).map(x => [x.code, x.title]));
    return fxa_dpRows.filter(r => r.code || r.debit || r.credit).map(r => ({ account_code: r.code, account_title: ac[r.code] || r.code, debit: r.debit || 0, credit: r.credit || 0 }));
}
async function fxa_depCreateFor(account, year, quarter) {
    window.PagePreloader?.show();
    try {
        const [res, assets] = await Promise.all([
            fetch(`${FXA_API}/depreciation-proforma?account=${encodeURIComponent(account)}&year=${year}&quarter=${quarter}`, { credentials: 'same-origin', cache: 'no-store', headers: fxa_authHeaders() }),
            fetch(`${FXA_API}/fixed-assets?${new URLSearchParams({ search: '', page: 1, limit: 100000, account })}`, { credentials: 'same-origin', headers: fxa_authHeaders() }).then(r => r.json()).catch(() => null),
        ]);
        const json = await res.json();
        if (!json.success) throw new Error(json.message || 'Failed to load the pro-forma.');
        fxa_depPf = json.data;
        const d = fxa_depPf, c = d.created, money = fxa_money(d.amount);
        const schDoc = assets && assets.success ? fxa_quarterlySrcdoc(assets.data || [], quarter, year, { name: d.category, account }) : '';
        // an already created JEV shows its SUBMITTED pro-forma (like the IAR module): its book, particulars and entries, read-only, with a "submitted" message and no Submit
        const note = c ? '' : d.amount <= 0 ? 'There is no ' + fxa_esc(d.category) + ' depreciation to record for ' + fxa_esc(d.period) + ' — no asset of this category is depreciating in that quarter.'
            : !d.can_create ? 'The depreciation of ' + fxa_esc(d.period) + ' can be created from the last month of the quarter.' : '';
        fxa_dpRows = c ? (c.lines || []).map(l => ({ label: l.account_code + ' - ' + (l.account_title || ''), code: l.account_code, debit: Number(l.debit) || 0, credit: Number(l.credit) || 0 }))
            : [{ code: d.debit.account_code, debit: Number(d.amount) || 0, credit: 0 }, { code: d.credit.account_code, debit: 0, credit: Number(d.amount) || 0 }];
        const cell = (v, sym) => `<div class="fxa-pf-money"><span>${v ? '₱' : ''}</span><input type="text" class="fxa-pf-input" value="${v ? fxa_money(v) : '0.00'}" readonly tabindex="-1"></div>`;
        fxa_$('fxa-dep-create-body').innerHTML = `
            <div class="fxa-ef-err${c ? ' fxa-pf-ok' : ''}" id="fxa-dep-msg"${c || note ? ' style="display:block;margin:0 0 12px;"' : ''}>${c ? fxa_depSubmittedMsg(c) : note}</div>
            <div class="fxa-dpg"><div class="fxa-dpg-l"><div style="display:flex;align-items:center;justify-content:space-between;gap:8px;margin-bottom:14px;"><div class="fxa-pf-title" style="margin:0;">Depreciation Schedule — ${fxa_esc(d.period)}</div>${schDoc ? '<div class="fxa-zoom"><button type="button" id="fxa-zoom-out" title="Zoom out">&minus;</button><button type="button" id="fxa-zoom-val" title="Reset to 100%">100%</button><button type="button" id="fxa-zoom-in" title="Zoom in">+</button></div>' : ''}</div>${schDoc ? '<iframe id="fxa-dep-sch" class="fxa-dep-sch" title="Depreciation Schedule"></iframe>' : '<div style="padding:20px;text-align:center;color:var(--afims-text-muted, #62657E);font-size:12px;">No asset of this category is depreciating in this quarter.</div>'}</div>
            <div class="fxa-card fxa-dpg-r">
                <div class="fxa-pf-title">Pro-forma JEV — depreciation</div>
                <div class="fxa-pf-field"><label class="fxa-pf-lbl" for="fxa-dep-book">Book <span class="req">*</span></label>
                    <select id="fxa-dep-book" class="fxa-pf-input"${c ? ' disabled' : ''}><option value="">Select the book</option>${(d.books || []).map(b => `<option value="${fxa_esc(b.value)}"${c ? (String(b.value) === String(c.book_id) ? ' selected' : '') : (b.label === 'Main Office' ? ' selected' : '')}>${fxa_esc(b.label)}</option>`).join('')}</select></div>
                <div class="fxa-pf-field"><label class="fxa-pf-lbl" for="fxa-dep-part">Particulars <span class="opt">(optional)</span></label>
                    <textarea id="fxa-dep-part" class="fxa-pf-input" rows="3" style="resize:vertical;"${c ? ' readonly' : ''}>${fxa_esc(c ? c.particulars : d.particulars)}</textarea></div>
                <div class="fxa-pf-tbl">
                    <div class="fxa-pf-row fxa-pf-head fxa-pf-row-e"><div>Account Code - Account Name</div><div>Debit (₱)</div><div>Credit (₱)</div><div></div></div>
                    <div id="fxa-dp-rows"></div>
                    <div class="fxa-pf-row fxa-pf-total fxa-pf-row-e"><div class="lbl">Total</div>
                        <div class="fxa-pf-money"><span>₱</span><b id="fxa-dp-td">0.00</b></div><div class="fxa-pf-money"><span>₱</span><b id="fxa-dp-tc">0.00</b></div><div></div></div>
                </div>
                ${c ? '' : '<div style="display:flex;justify-content:space-between;align-items:center;margin-top:8px;"><button type="button" class="nha-btn-act" id="fxa-dp-add">+ Add row</button><span id="fxa-dp-bal" style="font-size:12px;font-weight:600;"></span></div>'}
                <div class="fxa-pf-actions">
                    <button type="button" class="nha-btn-act" style="margin-right:8px;" id="fxa-dep-create-print" title="Print this pro-forma JEV (the rows as shown)">Print JEV</button>
                    <button type="button" class="fxa-pf-btn" id="fxa-dep-create-save"${d.can_create ? '' : ' disabled'}${c ? ' hidden' : ''}>Submit</button>
                </div>
            </div></div>`;
        fxa_dpRowsDraw();
        if (!c) {
            const box = fxa_$('fxa-dp-rows');
            const idx = e => Number(e.target.closest('.fxa-pf-row').dataset.i);
            box.addEventListener('change', e => {
                const i = idx(e), r = fxa_dpRows[i];
                if (e.target.classList.contains('fxa-dp-acct')) return;
                if (e.target.classList.contains('fxa-dp-deb')) { r.debit = fxa_dpNum(e.target.value); if (r.debit) r.credit = 0; }
                if (e.target.classList.contains('fxa-dp-crd')) { r.credit = fxa_dpNum(e.target.value); if (r.credit) r.debit = 0; }
                fxa_dpSyncRow(e.target.closest('.fxa-pf-row'), r);
            });
            box.addEventListener('input', e => {
                const r = fxa_dpRows[idx(e)];
                if (e.target.classList.contains('fxa-dp-deb')) { r.debit = fxa_dpNum(e.target.value); fxa_dpTotals(); }
                if (e.target.classList.contains('fxa-dp-crd')) { r.credit = fxa_dpNum(e.target.value); fxa_dpTotals(); }
            });
            box.addEventListener('click', e => { if (e.target.closest('.fxa-dp-del')) { fxa_dpRows.splice(idx(e), 1); fxa_dpRowsDraw(); } });
            fxa_$('fxa-dp-add').addEventListener('click', () => { fxa_dpRows.push({ code: '', debit: 0, credit: 0 }); fxa_dpRowsDraw(); });
        }
        if (schDoc) {
            const fr = fxa_$('fxa-dep-sch');
            fxa_zoom = 100;
            const apply = () => { fxa_$('fxa-zoom-val').textContent = fxa_zoom + '%'; try { fr.contentDocument.body.style.zoom = fxa_zoom / 100; } catch (e) { /* not ready */ } };
            fr.addEventListener('load', apply);
            fr.srcdoc = schDoc;
            fxa_$('fxa-zoom-out').addEventListener('click', () => { fxa_zoom = Math.max(40, fxa_zoom - 10); apply(); });
            fxa_$('fxa-zoom-in').addEventListener('click', () => { fxa_zoom = Math.min(250, fxa_zoom + 10); apply(); });
            fxa_$('fxa-zoom-val').addEventListener('click', () => { fxa_zoom = 100; apply(); });
            fr.addEventListener('load', () => { fr.contentDocument.addEventListener('wheel', e => { if (!e.ctrlKey) return; e.preventDefault(); fxa_zoom = Math.min(250, Math.max(40, fxa_zoom + (e.deltaY < 0 ? 10 : -10))); apply(); }, { passive: false }); });
        }
        fxa_$('fxa-dep-create-print').addEventListener('click', fxa_depPrint);
        fxa_$('fxa-dep-create-save').addEventListener('click', fxa_depSubmit);
        fxa_$('fxa-dep-create').classList.add('open');
    } catch (e) {
        alert(e.message);
    } finally {
        window.PagePreloader?.hide();
    }
}
async function fxa_depSubmit() {
    const d = fxa_depPf, msg = fxa_$('fxa-dep-msg'), btn = fxa_$('fxa-dep-create-save'), book = fxa_$('fxa-dep-book').value;
    const fail = t => { msg.className = 'fxa-ef-err'; msg.textContent = t; msg.style.cssText = 'display:block;margin:0 0 12px;'; msg.scrollIntoView({ block: 'nearest' }); };
    if (!book) { fail('Select the Book of Accounts.'); return; }
    const entries = fxa_dpEntries();
    if (entries.some(e => !e.account_code)) { fail('Choose the account of every row.'); return; }
    if (entries.some(e => (e.debit > 0) === (e.credit > 0))) { fail('Every row needs either a Debit or a Credit amount.'); return; }
    const td = entries.reduce((x, e) => x + e.debit, 0), tc = entries.reduce((x, e) => x + e.credit, 0);
    if (!(td > 0) || Math.abs(td - tc) > 0.004) { fail('Debit and Credit must be equal and greater than zero.'); return; }
    btn.disabled = true;
    window.PagePreloader?.show();
    try {
        const res  = await fetch(`${FXA_API}/depreciation-submit`, { method: 'POST', credentials: 'same-origin', headers: fxa_authHeaders({ 'Content-Type': 'application/json' }), body: JSON.stringify({ account: d.account, year: d.year, quarter: d.quarter, book_id: book, particulars: fxa_$('fxa-dep-part').value.trim(), entries: entries.map(e => ({ account_code: e.account_code, debit: e.debit, credit: e.credit })) }) });
        const json = await res.json();
        if (!json.success) throw new Error((json.errors && json.errors.length ? json.errors.join(' ') : '') || json.message || 'Failed to create the JEV.');
        // like the IAR module's pro-forma: the window stays open, a green message says it was submitted, the entries are locked and Submit goes away (Print JEV now prints the real JEV)
        fxa_depLoad();
        await fxa_depCreateFor(d.account, d.year, d.quarter);   // redrawn read-only from the saved JEV
    } catch (e) {
        fail(e.message);
        btn.disabled = false;
    } finally {
        window.PagePreloader?.hide();
    }
}
/* View: the JEV with its account lines (GET /voucher/journal-entry/{id}) */
async function fxa_depView(i) {
    const r = fxa_depRows[i];
    if (!r || !r.jev_id) return;
    window.PagePreloader?.show();
    try {
        const res  = await fetch(`${FXA_BASE}/voucher/journal-entry/${encodeURIComponent(r.jev_id)}`, { credentials: 'same-origin', headers: fxa_authHeaders() });
        const json = await res.json();
        if (!json.success) throw new Error(json.message || 'Failed to load the Journal Entry Voucher.');
        const j = json.data, kv = (k, v) => `<div><div class="fxa-k">${k}</div><div class="fxa-v">${v}</div></div>`;
        fxa_depViewJev = j;
        const lines = (j.lines || []).map(l => `<tr><td style="white-space:nowrap;">${fxa_dash(l.account_code)}</td><td>${fxa_dash(l.account_title)}</td><td style="text-align:right;white-space:nowrap;">${Number(l.debit) ? fxa_money(l.debit) : ''}</td><td style="text-align:right;white-space:nowrap;">${Number(l.credit) ? fxa_money(l.credit) : ''}</td></tr>`).join('');
        fxa_$('fxa-view-title').textContent = 'Depreciation Entry — ' + (j.jev_no || '');
        fxa_$('fxa-view-body').innerHTML = `
            <div class="fxa-card"><h4>Journal Entry Voucher</h4><div class="fxa-grid">
                ${kv('JEV No.', fxa_dash(j.jev_no))}${kv('Approval', fxa_apprChip(j.jev_status))}
                ${kv('Book of Accounts', fxa_dash(j.book_name))}${kv('Date', fxa_dash(String(j.jev_date || '').split('T')[0]))}
                ${kv('Category', fxa_dash(r.category))}${kv('Period', fxa_esc(fxa_depPeriod(j.particulars)))}
            </div><div style="margin-top:12px;">${kv('Particulars', fxa_dash(j.particulars))}</div></div>
            <div class="fxa-card"><h4>Accounting Entries</h4>
                <div class="nha-tbl-scroll"><table class="nha-tbl"><thead><tr><th>Account Code</th><th>Account Title</th><th style="text-align:right;">Debit (₱)</th><th style="text-align:right;">Credit (₱)</th></tr></thead>
                <tbody>${lines || '<tr><td colspan="4">No lines.</td></tr>'}</tbody>
                <tfoot><tr><td colspan="2" style="text-align:right;font-weight:700;">Total</td><td style="text-align:right;font-weight:700;">${fxa_money(j.total_debit)}</td><td style="text-align:right;font-weight:700;">${fxa_money(j.total_credit)}</td></tr></tfoot></table></div>
                <div style="text-align:right;margin-top:12px;"><button type="button" class="nha-btn-act" onclick="fxa_depPrintView()">Print JEV</button></div>
            </div>`;
        fxa_$('fxa-overlay').classList.add('open');
    } catch (e) {
        alert(e.message);
    } finally {
        window.PagePreloader?.hide();
    }
}
/* the tab (and the MPLC card) stay in the URL, so a refresh opens the same tab instead of the first one */
function fxa_syncUrl(dropSearch) {
    try {
        const u = new URL(window.location.href);
        u.searchParams.set('tab', fxa_tab);
        if (fxa_tab === FXA_MPLC && fxa_sub) u.searchParams.set('sub', fxa_sub); else u.searchParams.delete('sub');
        if (dropSearch) { u.searchParams.delete('q'); u.searchParams.delete('open'); }   // the project filter / View window that came from another page belong to that visit
        window.history.replaceState(null, '', u.toString());
    } catch (e) { /* the URL just stays as it is */ }
}
function fxa_selectTab(code, force) {
    if (!force && code === fxa_tab) return;
    fxa_tab = code;
    const dep = code === FXA_DEP;                            // the Depreciation Entries tab replaces the asset list by the list of submitted depreciation JEVs
    ['fxa-main-filters', 'fxa-main-table'].forEach(id => { fxa_$(id).style.display = dep ? 'none' : ''; });   // (style, not [hidden]: the blocks' own display would win)
    fxa_$('fxa-dep-pane').style.display = dep ? '' : 'none';
    fxa_$('fxa-summary').style.display = dep ? 'none' : '';
    fxa_$('fxa-preview-report').style.display = dep ? 'none' : '';
    fxa_$('fxa-create-jev').style.display = !dep && (FXA_DEPR_ACCOUNTS.includes(code) || code === FXA_MPLC) ? '' : 'none';   // the depreciating categories (not Land)
    fxa_$('fxa-tabs').querySelectorAll('.nha-tab').forEach(b => {
        const on = b.dataset.code === code;
        b.classList.toggle('active', on);
        if (on) fxa_tabTitle = b.dataset.title;
    });
    if (code !== FXA_MPLC) fxa_sub = '';
    else if (!fxa_sub) fxa_sub = FXA_MPLC_DEFAULT;      // the MPLC tab opens on Power Supply Systems (the category filter), until another MPLC card is chosen
    fxa_syncUrl(!force);
    fxa_$('fxa-root').classList.toggle('fxa-mplc', code === FXA_MPLC);
    fxa_$('fxa-qtr-report').style.display = (code === FXA_LAND || dep) ? 'none' : '';      // Land is not depreciated: no quarterly report
    fxa_$('fxa-root').classList.toggle('fxa-land', code === FXA_LAND);   // Land is not depreciated: its tab hides the depreciation columns
    fxa_page = 1;
    fxa_load();
    fxa_markCard();
}

async function fxa_load() {
    if (!fxa_tab) return;                                     // the tabs load first (fxa_loadTabs)
    if (fxa_tab === FXA_DEP) return fxa_depLoad();
    window.PagePreloader?.show();
    try {
        const params = new URLSearchParams({ search: fxa_$('fxa-filter-search').value || '', page: fxa_page, limit: FXA_PAGE_SIZE, account: (fxa_tab === FXA_MPLC && fxa_sub) ? fxa_sub : fxa_tab });
        if (fxa_fcSel.book_id) params.set('book_id', fxa_fcSel.book_id);   // Book of Accounts filter
        if (fxa_fcSel.rc_id)   params.set('rc_id', fxa_fcSel.rc_id);       // Regional Office/District Office filter
        const res  = await fetch(`${FXA_API}/fixed-assets?${params}`, { credentials: 'same-origin', headers: fxa_authHeaders() });
        if (!res.ok) throw new Error('HTTP ' + res.status);
        const json = await res.json();
        if (!json.success) throw new Error(json.message || 'Failed to load.');
        fxa_render(json.data ?? []);
        if (fxa_autoView) {                                   // open the View window of the project that was transferred (once)
            const k = fxa_rows.findIndex(r => r.swa_number === fxa_autoView);
            if (k >= 0) { fxa_autoView = ''; fxa_view(k); }
        }
        fxa_pagination(json.pagination ?? {});
    } catch (e) {
        fxa_render([], e.message);
        fxa_pagination({});
    } finally {
        window.PagePreloader?.hide();
    }
}

function fxa_render(rows, error) {
    const tbody = fxa_$('fxa-tbody');
    fxa_rows = rows;
    if (!rows.length) {
        tbody.innerHTML = '<tr><td colspan="' + fxa_cols() + '"><div class="nha-empty nha-empty-sm"><span class="nha-empty-title">' + fxa_esc(error || 'No ' + fxa_tabTitle + ' found. A project shows here once it is transferred from Construction in Progress.') + '</span></div></td></tr>';
        return;
    }
    tbody.innerHTML = rows.map((r, i) => `<tr class="${r.new_acquisition ? 'fxa-new' : ''}">
        <td>${fxa_dash(r.requesting_office)}${r.donated ? '<br><span class="fxa-dontag" title="A donated asset (Add Donated Asset)">DONATED</span>' : ''}${r.new_acquisition ? `<br><span class="fxa-newtag" title="Added to this account in ${r.acquisition_year}">NEW ASSET ACQUISITION ${r.acquisition_year}</span>` : ''}</td>
        <td>${fxa_dash(r.project_name)}</td>
        <td class="fxa-mplc-col">${fxa_dash(fxa_catName(r.category))}</td>
        <td>${fxa_dash(r.location)}</td>
        <td>${fxa_statusChip(r.asset_status)}</td>
        <td>${fxa_dash(r.contractor)}</td>
        <td>${fxa_dash(r.transfer_jev_no)}</td>
        <td style="white-space:nowrap;">${fxa_dash(r.date_acquired)}</td>
        <td class="fxa-num"><strong>${fxa_money(r.acquisition_cost)}</strong></td>
        <td class="fxa-num">${fxa_money(r.total_book_balance)}</td>
        <td class="fxa-num fxa-dep-col">${fxa_life(r)}</td>
        <td class="fxa-num fxa-dep-col">${fxa_dep(r, r.salvage_value)}</td>
        <td class="fxa-num fxa-dep-col">${fxa_dep(r, r.monthly_depreciation)}</td>
        <td class="fxa-num fxa-dep-col">${fxa_dep(r, r.accum_depreciation)}</td>
        <td class="fxa-num"><strong>${fxa_money(r.book_value)}</strong></td>
        <td style="white-space:nowrap;">
            <div class="fxa-menu">
                <button type="button" class="fxa-menu-trigger" aria-haspopup="true" aria-expanded="false" onclick="fxa_toggleMenu(this)">
                    <svg fill="currentColor" viewBox="0 0 24 24"><circle cx="12" cy="5" r="2"/><circle cx="12" cy="12" r="2"/><circle cx="12" cy="19" r="2"/></svg>
                    Actions
                </button>
                <div class="fxa-menu-drop">
                    <button type="button" class="fxa-menu-item" onclick="fxa_closeMenus();fxa_view(${i})">
                        <svg fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/><path stroke-linecap="round" stroke-linejoin="round" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/></svg>
                        View
                    </button>
                    <button type="button" class="fxa-menu-item" onclick="fxa_closeMenus();fxa_edit(${i})">
                        <svg fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/></svg>
                        Edit
                    </button>
                    <button type="button" class="fxa-menu-item" onclick="fxa_closeMenus();fxa_dispose(${i})" title="Pro-forma JEV of the disposal: the asset becomes Demolished">
                        <svg fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg>
                        Disposed Asset
                    </button>
                </div>
            </div>
        </td>
    </tr>`).join('');
}

function fxa_pagination(p) {
    const { current_page = 1, last_page = 1, total = 0, per_page = FXA_PAGE_SIZE } = p;
    fxa_$('fxa-from').textContent  = total > 0 ? (current_page - 1) * per_page + 1 : 0;
    fxa_$('fxa-to').textContent    = total > 0 ? Math.min(current_page * per_page, total) : 0;
    fxa_$('fxa-total').textContent = total;
    const box = fxa_$('fxa-pagination');
    if (last_page <= 1) { box.innerHTML = ''; return; }
    const pages = [];
    for (let i = Math.max(1, current_page - 2); i <= Math.min(last_page, current_page + 2); i++) {
        pages.push(`<button class="nha-pag-btn${i === current_page ? ' active' : ''}" onclick="fxa_goTo(${i})">${i}</button>`);
    }
    box.innerHTML = `<button class="nha-pag-btn${current_page === 1 ? ' disabled' : ''}" onclick="fxa_goTo(${current_page - 1})">‹</button>` + pages.join('')
        + `<button class="nha-pag-btn${current_page === last_page ? ' disabled' : ''}" onclick="fxa_goTo(${current_page + 1})">›</button>`;
}
function fxa_goTo(p) { if (p < 1) return; fxa_page = p; fxa_load(); }

/* ── Actions menu ── */
function fxa_toggleMenu(btn) {
    const drop = btn.closest('.fxa-menu').querySelector('.fxa-menu-drop');
    const isOpen = drop.classList.contains('open');
    fxa_closeMenus();
    if (isOpen) return;
    const r = btn.getBoundingClientRect();
    drop.style.top = (r.bottom + 4) + 'px';
    drop.style.right = (window.innerWidth - r.right) + 'px';
    drop.classList.add('open');
    btn.setAttribute('aria-expanded', 'true');
}
function fxa_closeMenus() {
    document.querySelectorAll('.fxa-menu-drop.open').forEach(d => d.classList.remove('open'));
    document.querySelectorAll('.fxa-menu-trigger[aria-expanded="true"]').forEach(b => b.setAttribute('aria-expanded', 'false'));
}
document.addEventListener('click', e => { if (!e.target.closest('.fxa-menu')) fxa_closeMenus(); });
window.addEventListener('scroll', fxa_closeMenus, true);

/* ── View window ── */
function fxa_view(i) {
    const r = fxa_rows[i];
    if (!r) return;
    const kv = (k, v) => `<div><div class="fxa-k">${k}</div><div class="fxa-v">${v}</div></div>`;
    fxa_$('fxa-view-title').textContent = 'Fixed Assets — ' + (r.project_name || r.swa_number || '');
    fxa_$('fxa-view-body').innerHTML = `
        ${r.new_acquisition ? `<div class="fxa-newnote">New asset acquisition — this project was added to Fixed Assets in ${r.acquisition_year}.</div>` : ''}
        <div class="fxa-card"><h4>Project</h4><div class="fxa-grid">
            ${r.donated ? kv('Donation No.', fxa_dash(r.swa_number)) + kv('Source', 'Donated asset') : kv('RFA No.', fxa_dash(r.rfa_number)) + kv('SWA No.', fxa_dash(r.swa_number))}
            ${kv('Book of Accounts', fxa_dash(r.book_name))}${kv('Regional Office / District Office', fxa_dash(r.requesting_office))}
            ${kv('Project Code', fxa_dash(r.reference_number))}${kv('Name of Project', fxa_dash(r.project_name))}
            ${kv('Program', fxa_dash(r.program_name))}${kv('Location', fxa_dash(r.location))}
            ${kv('Contractor', fxa_dash(r.contractor))}${r.donated ? '' : kv('Contract', fxa_dash(r.contract))}
            ${kv('TCT Number', fxa_dash(r.tct_number))}
        </div></div>
        <div class="fxa-card"><h4>Fixed Asset</h4><div class="fxa-grid">
            ${kv('Category', fxa_dash(fxa_catName(r.category)))}${kv('Status', fxa_statusChip(r.asset_status))}
            ${kv('Transfer JEV', fxa_dash(r.transfer_jev_no))}
            ${kv('Area in SQM / Units', (v => v === null || v === undefined || v === '' ? '—' : Number(v).toLocaleString('en-PH', { maximumFractionDigits: 2 }) + ' sq.m.')(r.total_land_area))}${kv('Total Amount (transferred)', '<strong>' + fxa_money(r.total_amount) + '</strong>')}
            ${kv('Cost Per Sqm / Unit', fxa_orDash(r.cost_per_unit))}${kv('Date Transferred', fxa_dash(r.transfer_date))}
        </div></div>
        ${fxa_isLand(r) ? '' : `<div class="fxa-card"><h4>Depreciation</h4><div class="fxa-grid">
            ${kv('Date Acquired / Donated (Completion Date)', fxa_dash(r.date_acquired))}${kv('Acquisition Cost', fxa_money(r.acquisition_cost))}
            ${kv('Total Book Balance', fxa_money(r.total_book_balance))}${kv('Estimated Useful Life (in Years)', fxa_life(r))}
            ${kv('Salvage / Residual Value', fxa_dep(r, r.salvage_value))}${kv('Months Used', fxa_isLand(r) ? '—' : fxa_esc(String(r.months_used)))}
            ${kv('Accumulated Depreciation', fxa_dep(r, r.accum_depreciation))}${kv('Book Value', '<strong>' + fxa_money(r.book_value) + '</strong>')}
        </div></div>`}`;
    fxa_$('fxa-overlay').classList.add('open');
}
function fxa_closeView() { fxa_$('fxa-overlay').classList.remove('open'); }

/* ── Actions → Disposed Asset: the pro-forma JEV window (form/asset-disposal-form.php); submitting it makes the asset Demolished ── */
function fxa_dispose(i) { const r = fxa_rows[i]; if (r) dsp_open(r.swa_id, () => { fxa_load(); fxa_loadSummary(); }); }

/* ── Edit window: the project details (contract, TCT, area, dates, duration) through PUT /infra-iar/update ── */
let fxa_editId = null, fxa_editDonated = false;
function fxa_editErr(msg) { const e = fxa_$('fxa-e-err'); e.textContent = msg || ''; e.classList.toggle('show', !!msg); }
async function fxa_edit(i) {
    const r = fxa_rows[i];
    if (!r) return;
    fxa_editId = r.swa_id;
    fxa_editDonated = !!r.donated;                            // a donated asset: its own fields (donated date, location, donor) and endpoint
    fxa_editErr('');
    window.PagePreloader?.show();
    try {
        const res  = await fetch(`${FXA_API}/${fxa_editDonated ? 'donated/' : ''}read?id=${encodeURIComponent(r.swa_id)}`, { credentials: 'same-origin', headers: fxa_authHeaders() });   // the current saved values
        const json = await res.json();
        if (!json.success) throw new Error(json.message || 'Failed to load.');
        const d = json.data;
        const dn = fxa_editDonated;
        fxa_$('fxa-edit-title').textContent = 'Edit Fixed Asset — ' + (d.project_name || d.swa_number || '');
        fxa_$('fxa-l-swa').textContent = dn ? 'Donation No.' : 'SWA No.';
        fxa_$('fxa-l-project').textContent = dn ? 'Donation Name *' : 'Project';
        fxa_$('fxa-l-contract').textContent = dn ? 'Contractor (Donor) *' : 'Contract';
        fxa_$('fxa-l-end').innerHTML = dn ? 'Donated Date <i>*</i>' : 'Completion Date (Revised) <i>*</i>';
        fxa_$('fxa-f-loc').hidden = !dn; fxa_$('fxa-f-duration').hidden = dn; fxa_$('fxa-f-start').hidden = dn;
        fxa_$('fxa-e-project').readOnly = !dn; fxa_$('fxa-e-project').tabIndex = dn ? 0 : -1;
        fxa_$('fxa-e-swa').value      = d.swa_number || '';
        fxa_$('fxa-e-project').value  = d.project_name || '';
        fxa_$('fxa-e-loc').value      = d.location || '';
        fxa_$('fxa-e-contract').value = dn ? (d.contractor || '') : (d.contract || '');
        fxa_$('fxa-e-tct').value      = d.tct_number || '';
        fxa_$('fxa-e-area').value     = d.total_land_area ?? '';
        fxa_$('fxa-e-duration').value = d.contract_duration || '';
        fxa_$('fxa-e-start').value    = d.date_started || '';
        fxa_$('fxa-e-end').value      = d.completion_date_revised || '';
        fxa_$('fxa-edit-overlay').classList.add('open');
    } catch (e) {
        alert(e.message);
    } finally {
        window.PagePreloader?.hide();
    }
}
function fxa_closeEdit() { fxa_$('fxa-edit-overlay').classList.remove('open'); }
async function fxa_saveEdit() {
    const body = fxa_editDonated ? {
        description: fxa_$('fxa-e-project').value.trim(), contractor: fxa_$('fxa-e-contract').value.trim(), location: fxa_$('fxa-e-loc').value.trim(),
        tct_number: fxa_$('fxa-e-tct').value.trim(), total_land_area: fxa_$('fxa-e-area').value.trim(), donated_date: fxa_$('fxa-e-end').value,
    } : {
        contract: fxa_$('fxa-e-contract').value.trim(), tct_number: fxa_$('fxa-e-tct').value.trim(),
        total_land_area: fxa_$('fxa-e-area').value.trim(), contract_duration: fxa_$('fxa-e-duration').value.trim(),
        date_started: fxa_$('fxa-e-start').value, completion_date_revised: fxa_$('fxa-e-end').value,
    };
    const btn = fxa_$('fxa-edit-save');
    btn.disabled = true;
    fxa_editErr('');
    try {
        const res  = await fetch(`${FXA_API}/${fxa_editDonated ? 'donated/' : ''}update?id=${encodeURIComponent(fxa_editId)}`, {
            method: 'PUT', credentials: 'same-origin', headers: fxa_authHeaders({ 'Content-Type': 'application/json' }), body: JSON.stringify(body),
        });
        const json = await res.json();
        if (!json.success) { fxa_editErr(json.message || 'Failed to save.'); return; }
        fxa_closeEdit();
        fxa_load();                                           // the list (and the depreciation worked out from the completion date) is refreshed
    } catch (e) {
        fxa_editErr(e.message);
    } finally {
        btn.disabled = false;
    }
}

/* ══════════════════════════════════════════════════════════════
   PREVIEW REPORT — "Lapsing Schedule - {account}" (print for signature); the layout of the old Fixed Assets lapsing schedule
   (old_data_for_report/js/fixed-assets-register.js → _printLapsingForSignature). It lists every project of the selected tab (and
   MPLC card) with the page's Search / Book / Regional Office filters, grouped by Responsibility Center with a SUB-TOTAL each and an
   Ending Book Balance. Land has no depreciation columns. Depreciation is the page's own (Cost × .9 ÷ life months):
   Accum. Depreciation January 1 = months used up to January 1 of the current year; for the year = the rest; Accum. Depreciation = as of today.
═══════════════════════════════════════════════════════════════ */
/* the report is always as of TODAY (the date it is generated) */
async function fxa_previewReport() {
    if (!fxa_tab) return;
    const t = new Date(), asOf = new Date(t.getFullYear(), t.getMonth(), t.getDate());
    const btn = fxa_$('fxa-preview-report');
    const win = window.open('', '_blank', 'width=1200,height=800,menubar=yes,toolbar=no,scrollbars=yes');   // opened in the click, then filled (a pop-up blocker would refuse it after the fetch)
    if (!win) { alert('Pop-up blocked. Allow pop-ups for this site and try again.'); return; }
    win.document.write('<p style="font-family:Arial;padding:20px;">Loading report…</p>');
    btn.disabled = true;
    try {
        const params = new URLSearchParams({ search: fxa_$('fxa-filter-search').value || '', page: 1, limit: 100000, account: (fxa_tab === FXA_MPLC && fxa_sub) ? fxa_sub : fxa_tab });
        if (fxa_fcSel.book_id) params.set('book_id', fxa_fcSel.book_id);
        if (fxa_fcSel.rc_id)   params.set('rc_id', fxa_fcSel.rc_id);
        const res  = await fetch(`${FXA_API}/fixed-assets?${params}`, { credentials: 'same-origin', headers: fxa_authHeaders() });
        const json = await res.json();
        if (!res.ok || !json.success) throw new Error(json.message || 'Failed to load the report.');
        const rows = json.data || [];
        if (!rows.length) { win.close(); alert('No records found for the selected tab and filters.'); return; }
        fxa_printLapsing(win, rows, asOf);
    } catch (e) {
        win.close();
        alert(e.message);
    } finally {
        btn.disabled = false;
    }
}

function fxa_printLapsing(win, rows, asOfDate) {
    const money   = v => Number(v || 0).toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    const fmtDate = v => { const raw = String(v || '').split('T')[0]; return raw ? new Date(raw + 'T00:00:00').toLocaleDateString('en-US', { month: 'long', day: 'numeric', year: 'numeric' }) : ''; };
    const now     = asOfDate;                                       // the report is as of this date (today)
    const asOf    = now.toLocaleDateString('en-US', { month: 'long', day: 'numeric', year: 'numeric' }).toUpperCase();   // e.g. DECEMBER 2, 2026
    const jan1    = new Date(now.getFullYear(), 0, 1);
    const ymd     = v => String(v || '').split('T')[0];
    const cut     = now.getFullYear() + '-' + String(now.getMonth() + 1).padStart(2, '0') + '-' + String(now.getDate()).padStart(2, '0');
    rows = rows.filter(r => !r.transfer_date || ymd(r.transfer_date) <= cut);          // a project transferred after the as-of date is not yet in the books
    if (!rows.length) { win.close(); alert('No records as of ' + asOf + '.'); return; }
    const monthsTo = (acq, to) => (to.getFullYear() - acq.getFullYear()) * 12 + (to.getMonth() - acq.getMonth()) - (to.getDate() < acq.getDate() ? 1 : 0);
    const isLand  = fxa_tab === FXA_LAND;
    const title   = fxa_tab === FXA_MPLC && fxa_sub ? ((fxa_$('fxa-breakdown').querySelector(`[data-account="${fxa_sub}"] .nha-sc-label`) || {}).textContent || fxa_tabTitle) : fxa_tabTitle;

    // the depreciation of each row: the accumulated depreciation at January 1, the depreciation of the year, and the accumulated depreciation as of today
    const data = rows.map(r => {
        const life    = r.useful_life_years ? r.useful_life_years * 12 : 0;
        const monthly = Number(r.monthly_depreciation || 0);
        const acq     = r.date_acquired ? new Date(String(r.date_acquired).split('T')[0] + 'T00:00:00') : null;
        const used = to => (life && acq && acq < to) ? Math.min(life, Math.max(0, monthsTo(acq, to))) : 0;
        const atJan = Math.round(monthly * used(jan1) * 100) / 100;                    // months used up to January 1
        const mAsOf = used(now);                                                       // months used up to the as-of date
        const accum = Math.round(monthly * mAsOf * 100) / 100;
        const cost  = Number(r.acquisition_cost || 0);
        return { ...r, _life: life, _atJan: atJan, _year: Math.round((accum - atJan) * 100) / 100, _accum: accum, book_value: Math.round((cost - accum) * 100) / 100, _full: !!life && mAsOf >= life };
    });
    const groups = {}, order = [];
    data.forEach(r => { const k = r.requesting_office || 'N/A'; if (!groups[k]) { groups[k] = []; order.push(k); } groups[k].push(r); });
    const KEYS = ['acquisition_cost', 'total_book_balance', 'salvage_value', '_atJan', '_year', '_accum', 'book_value'];
    const sum  = list => { const s = {}; KEYS.forEach(k => { s[k] = list.reduce((a, r) => a + Number(r[k] || 0), 0); }); return s; };
    const cols = isLand ? 12 : 18;
    const depCells = o => isLand ? '' : `<td class="frp-amt">${money(o.salvage_value)}</td><td class="frp-amt">${money(o._atJan)}</td><td class="frp-amt">${money(o._year)}</td><td class="frp-amt">${money(o._accum)}</td><td class="frp-amt">${money(o.book_value)}</td>`;

    let body = '';
    order.forEach(k => {
        body += `<tr class="frp-rc-row"><td colspan="${cols}">${fxa_esc(k)}:</td></tr>`;
        groups[k].forEach(r => {
            body += `<tr>
                <td></td>
                <td class="frp-wrap-cell">${fxa_esc(r.project_name || '')}</td>
                <td class="frp-wrap-cell">${fxa_esc(r.location || '')}</td>
                <td style="text-align:center;">${fxa_esc(r.asset_status || 'Existing')}</td>
                <td class="frp-wrap-cell">${fxa_esc(r.contractor || '')}</td>
                <td style="white-space:nowrap;">${fxa_esc(r.transfer_jev_no || '')}${r.transfer_date ? '<br>' + fxa_esc(fmtDate(r.transfer_date)) : ''}</td>
                <td style="text-align:center;">${r.donated ? 'Certification<br>of Donation' : (r.transfer_jev_no ? 'Journal Entry<br>Voucher' : '')}</td>
                <td style="text-align:center;">${fxa_esc(fmtDate(r.date_acquired))}</td>
                <td class="frp-amt">${money(r.acquisition_cost)}</td>
                <td class="frp-amt"></td>
                <td class="frp-amt">${money(r.total_book_balance)}</td>
                ${isLand ? '' : `<td style="text-align:center;">${r._life ? r._life / 12 : ''}</td>${depCells(r)}`}
                <td style="white-space:nowrap;${r._full ? 'font-style:italic;' : ''}">${r._full ? 'Fully Depreciated' : ''}</td>
            </tr>`;
        });
        const s = sum(groups[k]);
        body += `<tr class="frp-sub-row"><td></td><td>SUB-TOTAL</td><td></td><td></td><td></td><td></td><td></td><td></td>
            <td class="frp-amt">${money(s.acquisition_cost)}</td><td class="frp-amt"></td><td class="frp-amt">${money(s.total_book_balance)}</td>
            ${isLand ? '' : '<td></td>' + depCells(s)}<td></td></tr>`;
    });
    const T = sum(data);
    const sig = (label, pos) => `<td><input type="text" class="rpt-sig-input rpt-sig-name" placeholder="Name"></td>`;
    const html = `<div class="frp-wrap">
        <div class="frp-title"><div>National Housing Authority</div><div>Lapsing Schedule - ${fxa_esc(title)}</div><div>As of ${fxa_esc(asOf)}</div></div>
        <table class="frp-tbl frp-boxed">
            <thead>
            <tr>
                <th rowspan="2" style="white-space:nowrap;">Responsibility Area</th>
                <th rowspan="2" style="width:270px;min-width:270px;white-space:nowrap;">Complete description of building and others<br>(including name and number of buildings built)</th>
                <th rowspan="2" style="width:170px;max-width:170px;">Location</th>
                <th rowspan="2">STATUS</th>
                <th rowspan="2" style="width:130px;max-width:130px;">Contractor</th>
                <th rowspan="2" style="white-space:nowrap;">JEV Reference/Date**</th>
                <th colspan="2" style="white-space:nowrap;">Basis of the Acquisition/Additional Cost</th>
                <th rowspan="2" style="white-space:nowrap;">Acquisition Cost</th>
                <th rowspan="2" style="white-space:nowrap;">Additional Cost****</th>
                <th rowspan="2" style="white-space:nowrap;">Total book balance</th>
                ${isLand ? '' : `<th rowspan="2" style="white-space:nowrap;">Estimated<br>Useful Life<br>(in Years)</th><th rowspan="2">Salvage/Residual<br>value</th>
                <th rowspan="2" style="white-space:nowrap;">Accum. Depreciation<br>January 1, ${now.getFullYear()}</th><th rowspan="2" style="white-space:nowrap;">Depreciation for<br>the year</th>
                <th rowspan="2">Accum. Depreciation</th><th rowspan="2">Book Value</th>`}
                <th rowspan="2">Remarks *****</th>
            </tr>
            <tr><th>Particular<br>document***</th><th>Date<br>Acquired/Donated</th></tr>
            </thead>
            <tbody>${body}</tbody>
            <tfoot><tr class="frp-total-row">
                <td colspan="8" style="text-align:left;">Ending Book Balance*</td>
                <td class="frp-amt">${money(T.acquisition_cost)}</td><td class="frp-amt"></td><td class="frp-amt">${money(T.total_book_balance)}</td>
                ${isLand ? '' : '<td></td>' + depCells(T)}<td></td>
            </tr></tfoot>
        </table>
        ${fxa_sigHtml()}
    </div>`;
    const doc = win.document;
    doc.open();
    doc.write(`<!DOCTYPE html><html><head><meta charset="utf-8"><title>Lapsing Schedule — Print for Signature</title>
    <style>
        html, body { margin:0; padding:0; background:#fff; }
        .frp-print-toolbar { position:sticky; top:0; z-index:100; background:#0035A9; color:#fff; padding:10px 14px; display:flex; align-items:center; gap:12px; box-shadow:0 2px 4px rgba(0,0,0,.15); font-family:Arial, Helvetica, sans-serif; }
        .frp-print-hint { flex:1; font-size:.82rem; opacity:.9; }
        .frp-print-btn { padding:6px 16px; border:1px solid #fff; background:#fff; color:#0035A9; font-weight:600; border-radius:4px; cursor:pointer; font-size:.85rem; }
        .frp-print-btn:hover { background:#FCD20F; color:#0035A9; border-color:#FCD20F; }
        .frp-print-btn.secondary { background:transparent; color:#fff; }
        @media print { .no-print { display:none !important; } }
        @page { margin:0; size:landscape; }
        body { font-family:Arial, Helvetica, sans-serif; font-size:10pt; color:#1A1B21; }
        * { box-sizing:border-box; }
        .frp-wrap { width:100%; padding:10mm 12mm; }
        .frp-title { text-align:left; margin-bottom:10px; }
        .frp-title div { font-weight:700; font-size:10pt; }
        .frp-tbl { width:100%; border-collapse:collapse; font-size:7pt; }
        .frp-tbl th, .frp-tbl td { padding:3px 6px; vertical-align:middle; }
        .frp-tbl thead th { font-weight:700; text-align:center; }
        .frp-amt { text-align:right; }
        .frp-tbl td.frp-wrap-cell { white-space:normal; word-break:break-word; overflow-wrap:anywhere; }   /* the long texts wrap inside their column */
        .frp-boxed th, .frp-boxed td { border:1px solid #1A1B21; }
        .frp-rc-row td { font-weight:700; text-align:left; }
        .frp-sub-row td, .frp-total-row td { font-weight:700; }
        .frp-total-row td { border-top:2px solid #1A1B21; }
        .rpt-sig-tbl { width:100%; border-collapse:collapse; margin-top:24px; table-layout:fixed; }
        .rpt-sig-tbl td { padding:3px 6px; font-size:11px; vertical-align:top; text-align:center; }
        .rpt-sig-tbl tr:first-child td { font-weight:700; padding-top:20px; }
        .rpt-sig-tbl tr.rpt-sig-sign-row td { height:30px; vertical-align:bottom; }
        .rpt-sig-tbl input.rpt-sig-input { width:100%; padding:2px 4px; text-align:center; border:1px dashed #E6EBF6; border-radius:3px; background:#F4F7FA; font-family:inherit; color:#1A1B21; }
        .rpt-sig-tbl input.rpt-sig-input.rpt-sig-name { font-size:11px; font-weight:700; text-transform:uppercase; }
        .rpt-sig-tbl input.rpt-sig-input.rpt-sig-title { font-size:10px; }
        @media print { .rpt-sig-tbl input.rpt-sig-input { border:none !important; background:transparent !important; padding:0 !important; } }
    </style></head><body>
        <div class="frp-print-toolbar no-print">
            <span class="frp-print-hint"><i>Fill in the signatory name and position below, then click Print. Leave blank if the signatories will hand-write on the printed copy.</i></span>
            <button type="button" class="frp-print-btn" onclick="window.print()">Print</button>
            <button type="button" class="frp-print-btn secondary" onclick="window.close()">Close</button>
        </div>${html}
        <script>
        /* the print has the SAME layout as this preview: the table keeps the width it has on screen and the whole page is scaled to fit the paper (so the headers wrap alike) */
        window.addEventListener('beforeprint', function () {
            var w = document.querySelector('.frp-wrap'), pw = document.documentElement.clientWidth;
            w.style.width = pw + 'px';
            w.style.zoom = String(1050 / pw);
        });
        window.addEventListener('afterprint', function () {
            var w = document.querySelector('.frp-wrap');
            w.style.width = ''; w.style.zoom = '';
        });
        <\/script></body></html>`);
    doc.close();
}

/* ══════════════════════════════════════════════════════════════
   QUARTERLY REPORT — "Depreciation Schedule of {account} - Nth Quarter {year}" (print for signature); the layout of the old Fixed Assets
   Quarterly Report (old_data_for_report/js/fixed-assets-register.js → _printQuarterlyReportForSignature). The year is the current year unless another one is
   entered; the quarter is picked in a small window. Same figures as the old report, from this page's own data:
     Total Cost = the amount transferred          10% Residual Value = 10% of the cost          Monthly Depreciation = (Cost − Residual) ÷ life months
     Accum. Depreciation as of the prior period   = Monthly × months used up to the end of the PREVIOUS quarter (Q1: December 31 of last year), at most Cost − Residual
     Depreciation of the quarter                  = Monthly × the months used in this quarter (0–3);   Accum. Depreciation as of the quarter end = prior + quarter
     Balance = the months of life left            Net Book Value = Total Cost − Accum. Depreciation as of the quarter end
   Land is not depreciated (no report); a project fully depreciated before the quarter is left out, and so is one transferred after the quarter end.
═══════════════════════════════════════════════════════════════ */
const FXA_QTR_LABEL = { 1: '1ST', 2: '2ND', 3: '3RD', 4: '4TH' };
/* Signatories of the reports: asked first; Prepared by = the signed-in user (name + position) */
const FXA_ME = <?php echo json_encode($_fxa_me, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?>;
let fxa_sig = null, fxa_sigNext = null;
function fxa_sigAsk(next) {
    const d = fxa_sig || [{ n: FXA_ME.name, p: FXA_ME.position }, { n: '', p: 'Chief Corporate Accountant A' }, { n: '', p: 'Division Manager, BAPD' }];
    d.forEach((x, i) => { fxa_$('fxa-sig-n' + i).value = x.n; fxa_$('fxa-sig-p' + i).value = x.p; });
    fxa_$('fxa-sig-err').classList.remove('show');
    fxa_sigNext = next;
    fxa_$('fxa-sig-overlay').classList.add('open');
}
function fxa_sigOk() {
    const d = [0, 1, 2].map(i => ({ n: fxa_$('fxa-sig-n' + i).value.trim(), p: fxa_$('fxa-sig-p' + i).value.trim() }));
    const miss = d.findIndex(x => !x.n);
    if (miss >= 0) { const e = fxa_$('fxa-sig-err'); e.textContent = 'Enter the name of the ' + ['Prepared by', 'Reviewed by', 'Certified correct'][miss] + ' signatory.'; e.classList.add('show'); fxa_$('fxa-sig-n' + miss).focus(); return; }
    fxa_sig = d;
    fxa_$('fxa-sig-overlay').classList.remove('open');
    const fn = fxa_sigNext; fxa_sigNext = null;
    if (fn) fn();
}
function fxa_sigHtml() {
    const d = fxa_sig || [{ n: '', p: '' }, { n: '', p: '' }, { n: '', p: '' }];
    const row = (cls, ph, key) => '<tr>' + d.map(x => '<td><input type="text" class="rpt-sig-input ' + cls + '" placeholder="' + ph + '" value="' + fxa_esc(x[key]) + '"></td>').join('') + '</tr>';
    return '<table class="rpt-sig-tbl"><tr><td>PREPARED BY:</td><td>REVIEWED BY:</td><td>CERTIFIED CORRECT:</td></tr><tr class="rpt-sig-sign-row"><td>&nbsp;</td><td>&nbsp;</td><td>&nbsp;</td></tr>' + row('rpt-sig-name', 'Name', 'n') + row('rpt-sig-title', 'Position/Title', 'p') + '</table>';
}
let fxa_zoom = 100;
let fxa_qtrMode = 'report', fxa_jevAccount = '';                      // the Year / Quarter window serves the Quarterly Report and the Create JEV button
const FXA_DEPR_ACCOUNTS = ['1-06-04-010', '1-06-09-020', '1-06-04-990-03', '1-06-02-990-02'];   // the Fixed Assets tabs that depreciate (Land does not); the MPLC tab depreciates per card
/* Create JEV (each category's page, like the old Fixed Assets page): the Year / Quarter window, then the pro-forma of that category's depreciation JEV */
function fxa_openJevQtr() {
    const account = fxa_tab === FXA_MPLC ? fxa_sub : fxa_tab;
    if (!account || !FXA_DEPR_ACCOUNTS.concat(['1-06-03-050', '1-06-04-020', '1-06-04-030', '1-06-04-040']).includes(account)) {
        alert('Click one of the MPLC cards above (Power Supply Systems, School Buildings, Hospitals and Health Centers, Markets) to choose the category first.');
        return;
    }
    fxa_qtrMode = 'jev'; fxa_jevAccount = account;
    fxa_$('fxa-qtr-title').textContent = 'Create JEV — Depreciation';
    fxa_openQtrWindow();
}
function fxa_openQtr() {
    if (!fxa_tab || fxa_tab === FXA_LAND) return;
    fxa_qtrMode = 'report';
    fxa_$('fxa-qtr-title').textContent = 'Quarterly Depreciation Report';
    fxa_openQtrWindow();
}
function fxa_openQtrWindow() {
    const now = new Date(), cur = Math.ceil((now.getMonth() + 1) / 3);
    fxa_$('fxa-qtr-year').value = now.getFullYear();                 // always starts as the current year
    document.querySelectorAll('#fxa-qtr-picker .fxa-qtr-opt').forEach(b => b.classList.toggle('active', Number(b.dataset.qtr) === cur));
    fxa_$('fxa-qtr-overlay').classList.add('open');
}
async function fxa_quarterlyReport(q) {
    if (!fxa_tab || fxa_tab === FXA_LAND) return;
    const year = parseInt(fxa_$('fxa-qtr-year').value, 10);
    if (!(year >= 2000 && year <= 2100)) { alert('Enter a valid year (2000 – 2100).'); fxa_$('fxa-qtr-year').focus(); return; }
    fxa_$('fxa-qtr-overlay').classList.remove('open');
    const win = window.open('', '_blank', 'width=1200,height=800,menubar=yes,toolbar=no,scrollbars=yes');   // opened in the click, then filled
    if (!win) { alert('Pop-up blocked. Allow pop-ups for this site and try again.'); return; }
    win.document.write('<p style="font-family:Arial;padding:20px;">Loading report…</p>');
    try {
        const params = new URLSearchParams({ search: fxa_$('fxa-filter-search').value || '', page: 1, limit: 100000, account: (fxa_tab === FXA_MPLC && fxa_sub) ? fxa_sub : fxa_tab });
        if (fxa_fcSel.book_id) params.set('book_id', fxa_fcSel.book_id);
        if (fxa_fcSel.rc_id)   params.set('rc_id', fxa_fcSel.rc_id);
        const res  = await fetch(`${FXA_API}/fixed-assets?${params}`, { credentials: 'same-origin', headers: fxa_authHeaders() });
        const json = await res.json();
        if (!res.ok || !json.success) throw new Error(json.message || 'Failed to load the report.');
        fxa_printQuarterly(win, json.data || [], q, year);
    } catch (e) {
        win.close();
        alert(e.message);
    }
}
function fxa_quarterlyBuild(rows, q, year, opt, withSig) {   // opt: { name, account } of the category when it is not the tab on screen (the Schedule button of the Depreciation Entries)
    const money = v => Number(v || 0).toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    const ymd   = d => d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0') + '-' + String(d.getDate()).padStart(2, '0');
    const fmtDate = v => { const raw = String(v || '').split('T')[0]; if (!raw) return ''; const d = new Date(raw + 'T00:00:00'); return d.toLocaleDateString('en-US', { month: 'short' }) + '-' + d.toLocaleDateString('en-US', { year: '2-digit' }); };
    const qEnd  = new Date(year, q * 3, 0);                                              // the last day of the quarter
    const prior = q === 1 ? new Date(year - 1, 11, 31) : new Date(year, (q - 1) * 3, 0);   // the end of the previous quarter (Q1: December 31 of last year)
    const monthsTo = (acq, to) => acq >= to ? 0 : Math.max(0, (to.getFullYear() - acq.getFullYear()) * 12 + (to.getMonth() - acq.getMonth()) - (to.getDate() < acq.getDate() ? 1 : 0));
    const qEndLabel  = qEnd.toLocaleDateString('en-US', { month: 'numeric', year: 'numeric' });                       // 9-2026
    const priorLabel = prior.toLocaleDateString('en-US', { month: 'short', year: 'numeric' }).toUpperCase();            // DEC 2025
    const cut = ymd(qEnd);
    const name = opt.name || (fxa_tab === FXA_MPLC && fxa_sub ? ((fxa_$('fxa-breakdown').querySelector(`[data-account="${fxa_sub}"] .nha-sc-label`) || {}).textContent || fxa_tabTitle) : fxa_tabTitle);
    const subject = (opt.account || fxa_tab) === '1-06-04-010' ? 'BUILDINGS & STRUCTURES' : String(name || '').toUpperCase();

    const data = [];
    rows.forEach(r => {
        if (r.transfer_date && String(r.transfer_date).split('T')[0] > cut) return;     // not yet in the books at the quarter end
        const life = r.useful_life_years ? r.useful_life_years * 12 : 0;
        const acq  = r.date_acquired ? new Date(String(r.date_acquired).split('T')[0] + 'T00:00:00') : null;
        const cost = Number(r.acquisition_cost || 0);
        if (!life || !acq || cost <= 0) return;
        const res  = Number(r.salvage_value || 0), base = Math.max(0, cost - res), n = base / life;
        const j    = monthsTo(acq, prior), jEnd = monthsTo(acq, qEnd);
        const k    = Math.min(base, n * j), l = Math.max(0, life - j);
        if (l === 0) return;                                                           // fully depreciated before this quarter: nothing to depreciate
        const p    = Math.min(Math.max(0, Math.min(3, jEnd - j)), l);
        const o    = n * p, qa = Math.min(base, k + o);
        data.push({ rc: r.requesting_office || 'N/A', description: r.project_name || '', acq: r.date_acquired, yrs: life / 12, mos: life, cost, res, j, k, l, m: Math.max(0, base - k),
            n, p, o, usedEnd: Math.min(life, j + p), qa, bal: Math.max(0, life - (j + p)), nbv: cost - qa });
    });
    if (!data.length) return { empty: true, name };

    const groups = {}, order = [];
    data.forEach(r => { if (!groups[r.rc]) { groups[r.rc] = []; order.push(r.rc); } groups[r.rc].push(r); });
    const SUM = ['cost', 'res', 'k', 'm', 'n', 'o', 'qa', 'nbv'];
    const tot = list => { const s = {}; SUM.forEach(c => { s[c] = list.reduce((a, r) => a + r[c], 0); }); return s; };
    const amtRow = (label, s, cls) => `<tr class="${cls}"><td class="qds-desc" style="text-align:right;">${label}</td><td></td><td></td><td></td>
        <td class="qds-amt">${money(s.cost)}</td><td class="qds-amt">${money(s.res)}</td><td></td><td class="qds-amt">${money(s.k)}</td><td></td>
        <td class="qds-amt">${money(s.m)}</td><td class="qds-amt">${money(s.n)}</td><td></td><td class="qds-amt">${money(s.o)}</td><td></td>
        <td class="qds-amt">${money(s.qa)}</td><td></td><td class="qds-amt">${money(s.nbv)}</td></tr>`;
    let body = '';
    order.forEach(rc => {
        body += `<tr class="qds-rc-row qds-noline"><td>${fxa_esc(rc)}</td>${'<td></td>'.repeat(16)}</tr>`;
        groups[rc].forEach((r, i) => {
            body += `<tr class="${i === groups[rc].length - 1 ? '' : 'qds-noline'}">
                <td class="qds-desc qds-indent-1">${i + 1}.&nbsp;${fxa_esc(r.description)}</td>
                <td style="text-align:center;white-space:nowrap;font-weight:700;font-style:italic;">${fxa_esc(fmtDate(r.acq))}</td>
                <td style="text-align:center;">${r.yrs}</td>
                <td style="text-align:center;">${r.mos}</td>
                <td class="qds-amt">${money(r.cost)}</td>
                <td class="qds-amt">${money(r.res)}</td>
                <td style="text-align:center;">${r.j || ''}</td>
                <td class="qds-amt">${money(r.k)}</td>
                <td style="text-align:center;">${r.l || ''}</td>
                <td class="qds-amt">${money(r.m)}</td>
                <td class="qds-amt">${money(r.n)}</td>
                <td style="text-align:center;">${r.p || ''}</td>
                <td class="qds-amt">${money(r.o)}</td>
                <td style="text-align:center;">${r.usedEnd || ''}</td>
                <td class="qds-amt">${money(r.qa)}</td>
                <td style="text-align:center;">${r.bal}</td>
                <td class="qds-amt">${money(r.nbv)}</td>
            </tr>`;
        });
        body += amtRow('Total ' + fxa_esc(rc), tot(groups[rc]), 'qds-total-row');
    });
    body += amtRow('TOTAL', tot(data), 'qds-grand-total-row');

    const sigIn = '<td><input type="text" class="rpt-sig-input rpt-sig-name" placeholder="Name"></td>';
    const html = `<div class="qds-wrap">
        <table class="qds-title-tbl"><tr><td>&nbsp;</td></tr></table>
        <div class="qds-title">DEPRECIATION SCHEDULE OF ${fxa_esc(subject)} &nbsp;- ${FXA_QTR_LABEL[q]} QUARTER ${year}</div>
        <table class="qds-title-tbl"><tr><td>&nbsp;</td></tr></table>
        <table class="qds-tbl">
            <colgroup>
                <col style="width:18%;"><col style="width:5%;"><col style="width:3%;"><col style="width:3%;"><col style="width:6%;"><col style="width:6%;"><col style="width:3%;"><col style="width:6%;">
                <col style="width:3%;"><col style="width:6%;"><col style="width:5%;"><col style="width:3%;"><col style="width:5%;"><col style="width:3%;"><col style="width:6%;"><col style="width:6%;"><col style="width:6%;">
            </colgroup>
            <thead>
                <tr>
                    <th rowspan="3"></th><th rowspan="3"></th>
                    <th colspan="2" rowspan="2" style="font-weight:normal;">Life in</th>
                    <th rowspan="3">TOTAL<br>COST</th>
                    <th rowspan="2" style="border-bottom:none;">10%<br>RESIDUAL</th>
                    <th colspan="2" rowspan="2">ACCUMULATED<br>DEPRECIATION</th>
                    <th colspan="2" rowspan="2">DEPRECIABLE<br>COST</th>
                    <th rowspan="3">Monthly<br>Depreciation</th>
                    <th colspan="2" rowspan="3">DEPRECIATION<br>${FXA_QTR_LABEL[q]} QTR ${year}</th>
                    <th colspan="4">As of ${fxa_esc(qEndLabel)}</th>
                </tr>
                <tr><th style="border-bottom:none;"></th><th style="border-bottom:none;">ACCUM.</th><th style="border-bottom:none;"></th><th style="border-bottom:none;">NET BOOK</th></tr>
                <tr>
                    <th style="font-weight:normal;">Yrs.</th><th style="font-weight:normal;">Mos.</th>
                    <th style="border-top:none;">VALUE</th>
                    <th style="font-weight:normal;">Used</th><th>As of ${fxa_esc(priorLabel)}</th>
                    <th></th><th>COST</th>
                    <th style="border-top:none;font-weight:normal;">Used</th><th style="border-top:none;">DEPRECIATION</th>
                    <th style="border-top:none;font-weight:normal;">Bal.</th><th style="border-top:none;">VALUE</th>
                </tr>
            </thead>
            <tbody>${body}</tbody>
        </table>
        ${withSig ? fxa_sigHtml() : ''}
    </div>`;
    return { html, name };
}
const FXA_QDS_CSS = `
        html, body { margin:0; padding:0; background:#fff; }
        .frp-print-toolbar { position:sticky; top:0; z-index:100; background:#0035A9; color:#fff; padding:10px 14px; display:flex; align-items:center; gap:12px; box-shadow:0 2px 4px rgba(0,0,0,.15); font-family:Arial, Helvetica, sans-serif; }
        .frp-print-hint { flex:1; font-size:.82rem; opacity:.9; }
        .frp-print-btn { padding:6px 16px; border:1px solid #fff; background:#fff; color:#0035A9; font-weight:600; border-radius:4px; cursor:pointer; font-size:.85rem; }
        .frp-print-btn:hover { background:#FCD20F; color:#0035A9; border-color:#FCD20F; }
        .frp-print-btn.secondary { background:transparent; color:#fff; }
        @media print { .no-print { display:none !important; } body, .qds-tbl { font-size:6pt !important; } }
        @page { margin:8mm; size:landscape; }
        * { box-sizing:border-box; }
        body { font-family:Arial, Helvetica, sans-serif; font-size:7pt; color:#1A1B21; }
        .qds-wrap { width:100%; padding:6mm 8mm; }
        .qds-title-tbl { width:100%; border-collapse:collapse; }
        .qds-title-tbl td { height:10px; border:none; }
        .qds-title { text-align:left; font-weight:700; font-size:11pt; }
        .qds-tbl { width:100%; border-collapse:collapse; font-size:7pt; table-layout:fixed; }
        .qds-tbl th { border:1px solid #1A1B21; padding:3px 4px; vertical-align:middle; }
        .qds-tbl td { border:1px solid #1A1B21; padding:3px 4px; vertical-align:middle; overflow:hidden; }
        .qds-noline td { border-bottom:hidden !important; }
        .qds-tbl thead th { font-weight:700; text-align:center; background:#fff; }
        .qds-desc { text-align:left; }
        .qds-tbl td.qds-indent-1 { padding-left:20px; }
        .qds-amt { text-align:right; font-family:'Courier New', monospace; white-space:nowrap; }
        .qds-rc-row td { font-weight:700; text-align:left; }
        .qds-total-row td { font-weight:700; }
        .qds-grand-total-row td { font-weight:700; background:#F4F7FA; }
        .rpt-sig-tbl { width:100%; border-collapse:collapse; margin-top:24px; table-layout:fixed; }
        .rpt-sig-tbl td { padding:3px 6px; font-size:11px; vertical-align:top; text-align:center; }
        .rpt-sig-tbl tr:first-child td { font-weight:700; padding-top:20px; }
        .rpt-sig-tbl tr.rpt-sig-sign-row td { height:30px; vertical-align:bottom; }
        .rpt-sig-tbl input.rpt-sig-input { width:100%; padding:2px 4px; text-align:center; border:1px dashed #E6EBF6; border-radius:3px; background:#F4F7FA; font-family:inherit; color:#1A1B21; }
        .rpt-sig-tbl input.rpt-sig-input.rpt-sig-name { font-size:11px; font-weight:700; text-transform:uppercase; }
        .rpt-sig-tbl input.rpt-sig-input.rpt-sig-title { font-size:10px; }
        @media print { .rpt-sig-tbl input.rpt-sig-input { border:none !important; background:transparent !important; padding:0 !important; } }
    `;
/* the schedule in its own window, for printing */
function fxa_printQuarterly(win, rows, q, year, opt = {}) {   // opt: { name, account } of the category when it is not the tab on screen (the Schedule button of the Depreciation Entries)
    const r = fxa_quarterlyBuild(rows, q, year, opt, true);
    if (r.empty) { win.close(); alert('No depreciating records for ' + r.name + ' in the ' + FXA_QTR_LABEL[q] + ' quarter ' + year + '.'); return; }
    const doc = win.document;
    doc.open();
    doc.write('<!DOCTYPE html><html><head><meta charset="utf-8"><title>Quarterly Depreciation Schedule — Print for Signature</title><style>' + FXA_QDS_CSS + '</style></head><body><div class="frp-print-toolbar no-print"><span class="frp-print-hint"><i>Fill in the signatory name and position below, then click Print. Leave blank if the signatories will hand-write on the printed copy.</i></span><button type="button" class="frp-print-btn" onclick="window.print()">Print</button><button type="button" class="frp-print-btn secondary" onclick="window.close()">Close</button></div>' + r.html + '</body></html>');
    doc.close();
}
/* the same schedule on the LEFT of the Create JEV window (an isolated frame; readable on screen) */
function fxa_quarterlySrcdoc(rows, q, year, opt) {
    const r = fxa_quarterlyBuild(rows, q, year, opt, false);
    if (r.empty) return '';
    return '<!DOCTYPE html><html><head><meta charset="utf-8"><style>' + FXA_QDS_CSS + ' body, .qds-tbl { font-size:8pt !important; } .qds-wrap { padding:6px 8px !important; } .qds-tbl { min-width:1900px; } .qds-tbl td, .qds-tbl th { overflow:visible !important; padding:4px 6px !important; } .qds-tbl th { font-size:8pt !important; } .qds-amt { font-size:8.5pt !important; } .qds-title { font-size:10pt !important; }</style></head><body>' + r.html + '</body></html>';
}

/* ── wiring ── */
(function () {
    const run = () => {
        fxa_$('fxa-preview-report').addEventListener('click', () => fxa_sigAsk(fxa_previewReport));
        fxa_$('fxa-sig-ok').addEventListener('click', fxa_sigOk);
        ['fxa-sig-close', 'fxa-sig-cancel'].forEach(id => fxa_$(id).addEventListener('click', () => fxa_$('fxa-sig-overlay').classList.remove('open')));
        fxa_$('fxa-qtr-report').addEventListener('click', () => fxa_sigAsk(fxa_openQtr));
        fxa_$('fxa-create-jev').addEventListener('click', fxa_openJevQtr);
        fxa_$('fxa-qtr-close').addEventListener('click', () => fxa_$('fxa-qtr-overlay').classList.remove('open'));
        fxa_$('fxa-qtr-picker').addEventListener('click', e => { const b = e.target.closest('.fxa-qtr-opt'); if (!b) return; if (fxa_qtrMode === 'jev') fxa_jevQuarter(Number(b.dataset.qtr)); else fxa_quarterlyReport(Number(b.dataset.qtr)); });
        fxa_$('fxa-refresh').addEventListener('click', () => { fxa_load(); fxa_loadSummary(); });
        const search = fxa_$('fxa-filter-search'), clear = fxa_$('fxa-search-clear');
        search.addEventListener('input', () => {
            clear.hidden = !search.value;
            clearTimeout(fxa_timer);
            fxa_timer = setTimeout(() => { fxa_page = 1; fxa_load(); }, 300);
        });
        clear.addEventListener('click', () => { search.value = ''; clear.hidden = true; fxa_page = 1; fxa_load(); });
        ['fxa-dep-category'].forEach(id => fxa_$(id).addEventListener('change', fxa_depLoad));
        ['fxa-dep-create-close', 'fxa-dep-create-cancel'].forEach(id => fxa_$(id).addEventListener('click', () => fxa_$('fxa-dep-create').classList.remove('open')));
        ['fxa-view-close', 'fxa-view-close2'].forEach(id => fxa_$(id).addEventListener('click', fxa_closeView));
        fxa_$('fxa-overlay').addEventListener('click', e => { if (e.target === fxa_$('fxa-overlay')) fxa_closeView(); });
        ['fxa-edit-close', 'fxa-edit-cancel'].forEach(id => fxa_$(id).addEventListener('click', fxa_closeEdit));
        fxa_$('fxa-edit-save').addEventListener('click', fxa_saveEdit);
        document.addEventListener('keydown', e => { if (e.key === 'Escape') { fxa_closeView(); fxa_closeEdit(); } });
        fxa_fcBuild();
        fxa_loadFilterOptions();
        const q0 = new URLSearchParams(window.location.search).get('q');               // ?q= (from the Construction in Progress page): the project that was transferred
        if (q0) { search.value = q0; clear.hidden = false; }
        fxa_loadSummary();                                    // the cards
        fxa_loadTabs();                                       // opens the first tab (or ?tab=), which loads the list
    };
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', run); else run();
})();
</script>
<?php
// Print JEV (the depreciation pro-forma) -> the shared print preview (prp_open + prp_jevFromProforma), as in the IAR module.
include_once __DIR__ . '/readone/print-preview-readone.php';
?>
