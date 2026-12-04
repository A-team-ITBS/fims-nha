<?php
namespace PHPMaker2024\FIMS;
@session_start();
$_mi_api = Config('API.FIMS_URL');
$_ipr_me = ['name' => '', 'position' => ''];
try {
    $__uid = (int) CurrentUserID();
    if ($__uid > 0) {
        $__u = ExecuteRow("SELECT TRIM(CONCAT_WS(' ', u.first_name, NULLIF(u.middle_name, ''), u.last_name, NULLIF(u.suffix, ''))) AS name, p.position_title FROM uac.users u LEFT JOIN uac.positions p ON p.position_id = u.position_id WHERE u.user_id = {$__uid}", 'DB');
        $_ipr_me = ['name' => (string) ($__u['name'] ?? ''), 'position' => (string) ($__u['position_title'] ?? '')];
    }
} catch (\Throwable $e) { /* the box is then filled by hand */ }
/*
 * investment-property-page.php — Investment Property (PHPMaker page InvestmentPropertyPage, view views/InvestmentPropertyPage.php).
 *
 * The infrastructure projects TRANSFERRED from Construction in Progress (Transfer to Fixed Assets) to
 *   1-05-01-010 Investment Property - Land      1-05-01-020 Investment Property - Buildings      (one tab each)
 * Same columns / depreciation as the Fixed Assets page (Land is not depreciated; Buildings: cost x .9 / 360 months). A project shows here only once its
 * transfer JEV is APPROVED. API: GET /infra-iar/investment-property, /ip-categories (tabs), /ip-filter-options (Book of Accounts / Regional Office filters).
 */
?>

<link rel="stylesheet" href="/_shared/css/nha-fims.css?v=<?= @filemtime($_SERVER['DOCUMENT_ROOT'] . '/_shared/css/nha-fims.css') ?>" />
<script src="/_shared/js/searchable-select.js?v=<?= @filemtime($_SERVER['DOCUMENT_ROOT'] . '/_shared/js/searchable-select.js') ?>"></script>

<style>
/* Actions dropdown (the same menu as the Work-In-Process page) */
.ipr-menu { position:relative;display:inline-block; }
.ipr-menu-trigger { display:inline-flex;align-items:center;gap:5px;padding:5px 10px;border-radius:6px;font-size:11px;font-weight:600;cursor:pointer;
    border:1px solid var(--afims-border, #E4ECF2);background:var(--afims-surface, #FFFFFF);color:var(--afims-text, #1A1B21);white-space:nowrap;font-family:'IBM Plex Sans',sans-serif; }
.ipr-menu-trigger:hover { background:var(--afims-surface-subtle, #F4F7FA); }
.ipr-menu-trigger svg { width:12px;height:12px;flex-shrink:0; }
.ipr-menu-drop { display:none;position:fixed;min-width:190px;background:var(--afims-surface, #FFFFFF);border:1px solid var(--afims-border, #E4ECF2);border-radius:8px;box-shadow:0 8px 24px rgba(0,0,0,.12);z-index:9999;padding:4px 0; }
.ipr-menu-drop.open { display:block; }
.ipr-menu-item { display:flex;align-items:center;gap:8px;padding:8px 12px;font-size:12px;font-weight:500;color:var(--afims-text, #1A1B21);white-space:nowrap;cursor:pointer;
    border:none;background:none;width:100%;text-align:left;font-family:'IBM Plex Sans',sans-serif; }
.ipr-menu-item:hover { background:var(--afims-surface-subtle, #F4F7FA);color:var(--afims-heading-fill, #000E3E); }
.ipr-menu-item svg { width:13px;height:13px;flex-shrink:0;opacity:.7; }
html.afims-dark[data-bs-theme="dark"] .ipr-menu-drop { background:var(--afims-surface, #1A1F38);border-color:var(--afims-border-strong, #4A5270);box-shadow:0 8px 24px rgba(0,0,0,.45); }
html.afims-dark[data-bs-theme="dark"] .ipr-menu-item { color:var(--afims-text, #E4ECF2); }
html.afims-dark[data-bs-theme="dark"] .ipr-menu-item:hover { color:#FFFFFF;background:var(--afims-primary-soft, #0F2456); }
html.afims-dark[data-bs-theme="dark"] .ipr-menu-trigger { color:#FFFFFF;background:#3861BC;border-color:#3861BC; }
#ipr-root .nha-tbl th { white-space:nowrap;line-height:1.3; }
#ipr-root .nha-tbl td { vertical-align:top; }
#ipr-root .nha-table-wrap .nha-tbl th { text-align:center !important; }   /* the list's column headers are centered (the cells keep their own alignment) */
#ipr-root .ipr-num { text-align:right;white-space:nowrap; }
/* Book / Region filter dropdowns (searchable; same look as the Work-In-Process page) */
.ipr-fc { position:relative; min-width:230px; }
.ipr-fc input { width:100%; box-sizing:border-box; padding-right:28px; }
.ipr-fc-clear { position:absolute; right:6px; top:50%; transform:translateY(-50%); border:0; background:none; cursor:pointer; font-size:16px; line-height:1; color:var(--afims-text-secondary,#6b7280); padding:2px 4px; }
.ipr-fc-list { display:none; position:absolute; z-index:60; top:calc(100% + 4px); left:0; min-width:100%; width:max-content; max-width:min(420px, 90vw); max-height:260px; overflow:auto;
              background:var(--afims-surface,#fff); border:1px solid var(--afims-border,#d1d5db); border-radius:8px; box-shadow:0 8px 24px rgba(0,0,0,.12); }
.ipr-fc.open .ipr-fc-list { display:block; }
.ipr-fc-opt { padding:8px 12px; font-size:13px; cursor:pointer; white-space:normal; word-break:break-word; }
.ipr-fc.ipr-fc-right .ipr-fc-list { left:auto; right:0; }   /* the last filter opens leftwards so its list stays on screen */
.ipr-fc-opt:hover { background:var(--afims-surface-subtle,#F4F7FA); }
.ipr-fc-opt.active { font-weight:600; color:var(--afims-primary,#1d4ed8); }
.ipr-fc-empty { padding:8px 12px; font-size:13px; color:var(--afims-text-secondary,#6b7280); }
/* Land is not depreciated: its tab hides the depreciation columns (useful life, salvage value, accumulated depreciation) */
#ipr-root.ipr-land .ipr-dep-col { display:none; }
/* a NEW ASSET ACQUISITION (added to the account in the current year) is highlighted */
#ipr-root .nha-tbl tr.ipr-new td { background:#ECF8F0; }
#ipr-root .nha-tbl tr.ipr-new td:first-child { box-shadow:inset 3px 0 0 #16A34A; }
html.afims-dark[data-bs-theme="dark"] #ipr-root .nha-tbl tr.ipr-new td { background:#12301F; }
.ipr-newtag { display:inline-block;margin-top:4px;padding:2px 8px;border-radius:999px;background:#DCF1E3;color:#166534;font-size:10px;font-weight:700;letter-spacing:.03em;white-space:nowrap; }
.ipr-stat { display:inline-block;padding:2px 9px;border-radius:999px;font-size:11px;font-weight:700;white-space:nowrap;background:#DCF1E3;color:#166534; }
.ipr-ef-err { display:none;margin-top:12px;padding:9px 12px;border-radius:8px;background:#FEE2E2;color:#991B1B;font-size:12px;font-weight:600; }
/* the pro-forma card: same look as the IAR module's Pro-forma JEV (Book, Particulars, account table, total, Print JEV / Submit) */
.ipr-pf-title { font-size:11px; font-weight:600; text-transform:uppercase; letter-spacing:.04em; color:var(--afims-text-muted, #62657E); margin:0 0 14px; }
.ipr-pf-lbl { display:block; margin:0 0 6px; font-size:12px; font-weight:700; text-transform:uppercase; letter-spacing:.04em; color:var(--afims-text, #1A1B21); }
.ipr-pf-lbl .req { color:#DC3545; } .ipr-pf-lbl .opt { font-weight:400; text-transform:none; letter-spacing:0; color:var(--afims-text-muted, #62657E); }
.ipr-pf-input { width:100%; box-sizing:border-box; padding:9px 12px; font-size:14px; font-family:inherit; color:var(--afims-text, #1A1B21);
    background:var(--afims-surface, #fff); border:1px solid var(--afims-border, #E4ECF2); border-radius:8px; }
.ipr-pf-input:focus { outline:none; border-color:var(--afims-primary, #0035A9); }
.ipr-pf-input[readonly], .ipr-pf-input:disabled { background:var(--afims-surface-subtle, #F4F7FA); color:var(--afims-text-secondary, #5B5E73); }
.ipr-pf-field { margin-bottom:16px; }
.ipr-pf-tbl { border:1px solid var(--afims-border, #E4ECF2); border-radius:10px; overflow:visible; }
.ipr-pf-row { display:grid; grid-template-columns:minmax(0, 1fr) 190px 190px; align-items:center; border-top:1px solid var(--afims-border, #E4ECF2); }
.ipr-pf-row:first-child { border-top:0; }
.ipr-pf-row > div { padding:10px 12px; min-width:0; }
.ipr-dpg { display:grid;grid-template-columns:minmax(0,7fr) minmax(0,5fr);gap:18px;align-items:start; }
.ipr-dpg-l { border:1px solid var(--afims-border, #E4ECF2);border-radius:10px;padding:16px;min-width:0; }
.ipr-dep-sch { width:100%;height:calc(100vh - 360px);min-height:300px;border:1px solid var(--afims-border, #E4ECF2);border-radius:8px;background:#fff; }
@media (max-width:900px) { .ipr-dpg { grid-template-columns:1fr; } }
.ipr-zoom { display:inline-flex;align-items:center;border:1px solid var(--afims-border, #E4ECF2);border-radius:8px;overflow:hidden;background:var(--afims-surface, #fff); }
.ipr-zoom button { border:0;background:none;padding:5px 11px;font-size:13px;font-weight:600;cursor:pointer;color:var(--afims-text, #1A1B21); }
.ipr-zoom button:hover { background:var(--afims-surface-subtle, #F4F7FA); }
.ipr-zoom #ipr-zoom-val { min-width:56px;border-left:1px solid var(--afims-border, #E4ECF2);border-right:1px solid var(--afims-border, #E4ECF2);font-size:12px; }
.ipr-pf-row-e { grid-template-columns:minmax(0,1fr) 170px 170px 38px; }
.ipr-dp-del { width:30px;height:30px;border:1px solid rgba(220,53,69,.4);border-radius:6px;background:none;color:#DC3545;font-size:18px;line-height:1;cursor:pointer; }
.ipr-dp-del:hover { background:#DC3545;color:#fff; }
.ipr-stat-pend { background:#FEF3C7;color:#92400E; }
.ipr-pf-head { background:var(--afims-surface-subtle, #F4F7FA); font-size:12px; font-weight:600; color:var(--afims-text-secondary, #5B5E73); border-radius:10px 10px 0 0; }
.ipr-pf-head > div:nth-child(n+2) { text-align:center; }
.ipr-pf-money { display:flex; align-items:center; gap:8px; } .ipr-pf-money span { color:var(--afims-text-secondary, #5B5E73); }
.ipr-pf-money .ipr-pf-input { text-align:right; }
.ipr-pf-total { background:var(--afims-surface-subtle, #F4F7FA); font-weight:700; border-radius:0 0 10px 10px; }
.ipr-pf-total .lbl { text-align:right; font-size:12px; text-transform:uppercase; letter-spacing:.04em; }
.ipr-pf-total .ipr-pf-money { justify-content:space-between; }
.ipr-pf-actions { display:flex; justify-content:flex-end; margin-top:14px; }
.ipr-pf-btn { height:38px; padding:0 24px; border-radius:8px; border:1px solid var(--afims-heading-fill, #000E3E); background:var(--afims-heading-fill, #000E3E);
    color:var(--afims-pure-white, #FFFFFF); font-size:13px; font-weight:600; font-family:'IBM Plex Sans',sans-serif; cursor:pointer; }
.ipr-ef-err.ipr-pf-ok { background:#E7F6EC; color:#166534; border:1px solid #BBE5C8; }
.ipr-pf-btn:hover:not(:disabled) { opacity:.9; } .ipr-pf-btn:disabled { opacity:.5; cursor:not-allowed; }
#ipr-dep-create-print { height:38px; padding:0 16px; font-size:13px; }
@media (max-width:900px) { .ipr-pf-row { grid-template-columns:minmax(0, 1fr) 1fr 1fr; } }
.ipr-stat-demolished { background:#FEE2E2;color:#991B1B; }
.ipr-newnote { margin:0 0 14px;padding:10px 14px;border-radius:8px;background:#ECF8F0;border:1px solid #B6DEC2;color:#166534;font-size:12px;font-weight:600; }
/* Preview Report / Quarterly Report: the quarter picker and the year box */
.ipr-qtr-picker { display:grid;grid-template-columns:repeat(4, minmax(0, 1fr));gap:8px; }
.ipr-qtr-opt { display:flex;flex-direction:column;align-items:center;gap:2px;padding:10px 4px;border-radius:8px;cursor:pointer;font-size:15px;font-weight:700;font-family:inherit;
    border:1px solid var(--afims-border, #E4ECF2);background:var(--afims-surface, #FFFFFF);color:var(--afims-text, #1A1B21); }
.ipr-qtr-opt small { font-size:10px;font-weight:500;color:var(--afims-text-muted, #62657E); }
.ipr-qtr-opt:hover, .ipr-qtr-opt.active { border-color:var(--afims-primary, #0035A9);background:var(--afims-primary-soft, #E6EBF6); }
.ipr-ef { display:flex;flex-direction:column;gap:4px; }
.ipr-ef label { font-size:11px;font-weight:600;text-transform:uppercase;letter-spacing:.04em;color:var(--afims-text-muted, #62657E); }
.ipr-ef-input { width:100%;box-sizing:border-box;padding:9px 12px;font-size:14px;font-family:inherit;color:var(--afims-text, #1A1B21);background:var(--afims-surface, #FFFFFF);border:1px solid var(--afims-border, #E4ECF2);border-radius:8px; }
.ipr-ef-input:focus { outline:none;border-color:var(--afims-primary, #0035A9); }
/* View window */
.ipr-grid { display:grid;grid-template-columns:repeat(2, minmax(0, 1fr));gap:12px 24px; }
.ipr-k { font-size:11px;font-weight:600;text-transform:uppercase;letter-spacing:.04em;color:var(--afims-text-muted, #62657E); }
.ipr-v { font-size:13px;color:var(--afims-text, #1A1B21);margin-top:2px;word-break:break-word; }
.ipr-card { border:1px solid var(--afims-border, #E4ECF2);border-radius:10px;padding:14px 16px;margin-bottom:14px; }
.ipr-card h4 { margin:0 0 10px;font-size:13px;font-weight:700;color:var(--afims-heading-fill, #000E3E); }
html.afims-dark[data-bs-theme="dark"] .ipr-card h4 { color:#FFFFFF; }
@media (max-width:760px) { .ipr-grid { grid-template-columns:minmax(0, 1fr); } }
</style>

<div id="ipr-root" class="nha-root">

    <!-- ── HEADER ─────────────────────────────────────────── -->
    <div class="app-page-header no-print">
        <div class="app-page-header-icon">
            <svg width="22" height="22" fill="none" viewBox="0 0 24 24" stroke="#fff" stroke-width="1.8">
                <path stroke-linecap="round" stroke-linejoin="round" d="M20 7l-8-4-8 4m16 0l-8 4m8-4v10l-8 4m0-10L4 7m8 4v10M4 7v10l8 4"/>
            </svg>
        </div>
        <div>
            <h1 class="app-page-title">Investment Property</h1>
            <p class="app-page-subtitle">Infrastructure projects transferred from Construction in Progress to Investment Property (Land / Buildings), with their area and cost per unit.</p>
        </div>
        <div class="app-page-header-actions">
            <button id="ipr-preview-report" type="button" class="nha-btn-hdr" title="Preview the Lapsing Schedule of the selected tab (print for signature)">
                <svg width="13" height="13" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z"/></svg>
                Preview Report
            </button>
            <button id="ipr-qtr-report" type="button" class="nha-btn-hdr" title="Preview the Quarterly Depreciation Schedule of the selected tab (print for signature)">
                <svg width="13" height="13" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M9 17v-2m3 2v-4m3 4v-6m2 10H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                Quarterly Report
            </button>
            <button id="ipr-create-jev" type="button" class="nha-btn-hdr" title="Create the depreciation JEV of Investment Property - Buildings for a quarter" style="display:none;">
                <svg width="13" height="13" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4v16m8-8H4"/></svg>
                Create JEV
            </button>
            <button id="ipr-refresh" type="button" class="nha-btn-hdr" title="Refresh">
                <svg width="13" height="13" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/></svg>
                Refresh
            </button>
        </div>
    </div>

    <!-- ── TABS: one per investment-property account (account titles only) ── -->
    <div class="nha-tabs no-print" id="ipr-tabs"></div>


    <!-- ── FILTERS ────────────────────────────────────────── -->
    <div class="nha-filters no-print" id="ipr-main-filters">
        <div class="nha-filter-row">
            <div class="nha-filter-group nha-filter-group-search">
                <label class="nha-filter-label">Search</label>
                <div class="nha-filter-search-wrap">
                    <svg class="nha-filter-search-icon" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/>
                    </svg>
                    <input type="text" id="ipr-filter-search" class="nha-filter-input" placeholder="Search project code, project name, location, contractor, book…">
                    <button class="nha-filter-clear-btn" id="ipr-search-clear" hidden type="button">×</button>
                </div>
            </div>
            <!-- searchable dropdowns (built by ipr_fcBuild(); the choices come from GET /infra-iar/ip-filter-options) -->
            <div class="nha-filter-group">
                <label class="nha-filter-label">Book of Accounts</label>
                <div class="ipr-fc" id="ipr-fc-book" data-all="All books"></div>
            </div>
            <div class="nha-filter-group">
                <label class="nha-filter-label">Regional Office/District Office</label>
                <div class="ipr-fc ipr-fc-right" id="ipr-fc-region" data-all="All offices"></div>
            </div>
        </div>
    </div>

    <!-- ── TABLE ──────────────────────────────────────────── -->
    <div class="nha-table-wrap" id="ipr-main-table">
        <div class="nha-tbl-scroll">
            <table class="nha-tbl">
                <thead>
                    <tr>
                        <th>RESPONSIBILITY <br> CENTER</th>
                        <th>PROJECT</th>
                        <th>DATE</th>
                        <th>LOCATION</th>
                        <th>STATUS</th>
                        <th style="text-align:right;">AREA</th>
                        <th>TCT NO.</th>
                        <th style="text-align:right;">COST</th>
                        <th style="text-align:right;">TOTAL BOOK <br> BALANCE</th>
                        <th class="ipr-dep-col" style="text-align:right;">ESTIMATED USEFUL <br> LIFE (IN YEARS)</th>
                        <th class="ipr-dep-col" style="text-align:right;">SALVAGE / <br> RESIDUAL VALUE</th>
                        <th class="ipr-dep-col" style="text-align:right;">MONTHLY <br> DEPRECIATION</th>
                        <th class="ipr-dep-col" style="text-align:right;">ACCUM. <br> DEPRECIATION</th>
                        <th style="text-align:right;">BOOK <br> VALUE</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody id="ipr-tbody">
                    <tr><td colspan="15"><div class="nha-loader"><div class="nha-spinner-sm"></div> Loading…</div></td></tr>
                </tbody>
            </table>
        </div>
        <div class="nha-pag-wrap">
            <span class="nha-pag-info">Showing <strong><span id="ipr-from">0</span>–<span id="ipr-to">0</span></strong> of <strong><span id="ipr-total">0</span></strong></span>
            <div id="ipr-pagination" class="nha-pag-btns"></div>
        </div>
    </div>

    <!-- ── DEPRECIATION ENTRIES TAB (GET /infra-iar/depreciation-entries): the submitted depreciation JEVs of Investment Property, latest period first ── -->
    <div id="ipr-dep-pane" style="display:none;">
        <div class="nha-table-wrap">
            <div class="nha-tbl-scroll">
                <table class="nha-tbl">
                    <thead><tr>
                        <th>PERIOD</th><th>JEV NO.</th><th>DATE</th><th>PARTICULARS</th><th style="text-align:center;">STATUS</th><th>Actions</th>
                    </tr></thead>
                    <tbody id="ipr-dep-tbody"><tr><td colspan="6"><div class="nha-loader"><div class="nha-spinner-sm"></div> Loading…</div></td></tr></tbody>
                </table>
            </div>
            <div class="nha-pag-wrap"><span class="nha-pag-info"><strong id="ipr-dep-count">0</strong> entries</span></div>
        </div>
    </div>

    <!-- ── CREATE DEPRECIATION JEV (POST /infra-iar/depreciation-submit): the user selects the Book; the particulars and the accounts come from the category ── -->
    <div class="nha-overlay" id="ipr-dep-create">
        <div class="nha-modal u-modal-lg" style="width:100vw !important;max-width:100vw !important;height:100vh !important;max-height:100vh !important;border-radius:0 !important;">
            <div class="nha-modal-hdr">
                <h3>Create Depreciation JEV</h3>
                <button type="button" class="nha-modal-close" id="ipr-dep-create-close" aria-label="Close">&times;</button>
            </div>
            <div class="nha-modal-body" id="ipr-dep-create-body"></div>
            <div class="nha-modal-foot">
                <button type="button" class="nha-btn nha-btn-ghost" id="ipr-dep-create-cancel">Close</button>
            </div>
        </div>
    </div>
    <!-- ── VIEW WINDOW ────────────────────────────────────── -->
    <div class="nha-overlay" id="ipr-overlay">
        <div class="nha-modal u-modal-lg">
            <div class="nha-modal-hdr">
                <h3 id="ipr-view-title">Investment Property</h3>
                <button type="button" class="nha-modal-close" id="ipr-view-close" aria-label="Close">&times;</button>
            </div>
            <div class="nha-modal-body" id="ipr-view-body"></div>
            <div class="nha-modal-foot">
                <button type="button" class="nha-btn nha-btn-ghost" id="ipr-view-close2">Close</button>
            </div>
        </div>
    </div>

    <!-- ── SIGNATORIES: asked before a report opens ── -->
    <div class="nha-overlay" id="ipr-sig-overlay">
        <div class="nha-modal" style="max-width:460px;">
            <div class="nha-modal-hdr"><h3>Signatories</h3><button type="button" class="nha-modal-close" id="ipr-sig-close" aria-label="Close">&times;</button></div>
            <div class="nha-modal-body">
                <div class="ipr-ef-err" id="ipr-sig-err"></div>
                <div class="ipr-k" style="margin-bottom:4px;">Prepared by</div>
                <div style="display:grid;grid-template-columns:1fr 1fr;gap:8px;margin-bottom:14px;"><input type="text" id="ipr-sig-n0" class="ipr-ef-input" placeholder="Name"><input type="text" id="ipr-sig-p0" class="ipr-ef-input" placeholder="Position/Title"></div>
                <div class="ipr-k" style="margin-bottom:4px;">Reviewed by</div>
                <div style="display:grid;grid-template-columns:1fr 1fr;gap:8px;margin-bottom:14px;"><input type="text" id="ipr-sig-n1" class="ipr-ef-input" placeholder="Name"><input type="text" id="ipr-sig-p1" class="ipr-ef-input" placeholder="Position/Title"></div>
                <div class="ipr-k" style="margin-bottom:4px;">Certified correct</div>
                <div style="display:grid;grid-template-columns:1fr 1fr;gap:8px;"><input type="text" id="ipr-sig-n2" class="ipr-ef-input" placeholder="Name"><input type="text" id="ipr-sig-p2" class="ipr-ef-input" placeholder="Position/Title"></div>
            </div>
            <div class="nha-modal-foot"><button type="button" class="nha-btn nha-btn-ghost" id="ipr-sig-cancel">Cancel</button><button type="button" class="ipr-pf-btn" id="ipr-sig-ok">Open report</button></div>
        </div>
    </div>

    <!-- ── QUARTERLY REPORT: the year (the current year unless another is entered) and the quarter ── -->
    <div class="nha-overlay" id="ipr-qtr-overlay">
        <div class="nha-modal" style="max-width:380px;">
            <div class="nha-modal-hdr">
                <h3 id="ipr-qtr-title">Quarterly Depreciation Report</h3>
                <button type="button" class="nha-modal-close" id="ipr-qtr-close" aria-label="Close">&times;</button>
            </div>
            <div class="nha-modal-body">
                <div class="ipr-ef" style="margin-bottom:14px;"><label for="ipr-qtr-year">Year</label><input type="number" id="ipr-qtr-year" class="ipr-ef-input" min="2000" max="2100" step="1" inputmode="numeric"></div>
                <div class="ipr-k" style="margin-bottom:8px;">Choose the quarter</div>
                <div id="ipr-qtr-picker" class="ipr-qtr-picker">
                    <button type="button" class="ipr-qtr-opt" data-qtr="1">Q1<small>Jan – Mar</small></button>
                    <button type="button" class="ipr-qtr-opt" data-qtr="2">Q2<small>Apr – Jun</small></button>
                    <button type="button" class="ipr-qtr-opt" data-qtr="3">Q3<small>Jul – Sep</small></button>
                    <button type="button" class="ipr-qtr-opt" data-qtr="4">Q4<small>Oct – Dec</small></button>
                </div>
            </div>
        </div>
    </div>

    <?php include __DIR__ . '/form/asset-disposal-form.php'; ?>

</div><!-- /#ipr-root -->

<script>
/* ══════════════════════════════════════════════════════════════
   INVESTMENT PROPERTY   prefix: ipr_   (GET /infra-iar/investment-property)
═══════════════════════════════════════════════════════════════ */
const IPR_API = '<?php echo $_mi_api; ?>' + '/infra-iar';
const IPR_PAGE_SIZE = 10;
let ipr_page = 1, ipr_rows = [], ipr_timer = null;
let ipr_tab = '', ipr_tabTitle = '';        // the active tab: an investment-property account (1-05-01-010 / -020) and its title
let ipr_autoView = new URLSearchParams(window.location.search).get('open') || '';   // ?open= (from the Construction in Progress page; not ?view=, which the framework itself reads as a template name): open this project's View window once the list is loaded

const ipr_$ = id => document.getElementById(id);
function ipr_authHeaders(extra = {}) {
    const t = window.ew && window.ew.API_JWT_TOKEN;
    return t ? { ...extra, 'X-Authorization': 'Bearer ' + t } : extra;
}
function ipr_esc(v) { return String(v ?? '').replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;'); }
const ipr_dash  = v => (v === null || v === undefined || v === '') ? '—' : ipr_esc(v);
const ipr_money = v => Number(v || 0).toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
const ipr_orDash = v => (v === null || v === undefined || v === '') ? '—' : ipr_money(v);
/* Land is not depreciated: its useful life, salvage value and accumulated depreciation show a dash */
const ipr_isLand = r => r.useful_life_years === null || r.useful_life_years === undefined;
const IPR_LAND = '1-05-01-010';
const ipr_life = r => ipr_isLand(r) ? '—' : ipr_esc(String(r.useful_life_years));
const ipr_dep  = (r, v) => ipr_isLand(r) ? '—' : ipr_money(v);
const ipr_area = v => (v === null || v === undefined || v === '') ? '—' : ipr_esc(Number(v).toLocaleString('en-PH', { maximumFractionDigits: 2 }) + ' sq.m.');   // e.g. 160,431 sq.m.
const ipr_cols = () => ipr_tab === IPR_LAND ? 11 : 15;   // Land hides the 3 depreciation columns           // columns shown (the table's colspan)

/* ── Filters: Book of Accounts and Regional Office/District Office — searchable dropdowns ── */
const IPR_FC = { 'ipr-fc-book': { param: 'book_id', key: 'books' }, 'ipr-fc-region': { param: 'rc_id', key: 'regions' } };
const ipr_fcSel  = { book_id: '', rc_id: '' };                // the chosen value of each filter ('' = all)
let   ipr_fcData = { books: [], regions: [] };                // [{value, label}] from GET /infra-iar/ip-filter-options
function ipr_fcBuild() {
    Object.entries(IPR_FC).forEach(([id, cfg]) => {
        const wrap = ipr_$(id);
        if (!wrap) return;
        wrap.innerHTML = '<input type="text" class="nha-filter-input" autocomplete="off" placeholder="' + ipr_esc(wrap.dataset.all) + '">'
            + '<button type="button" class="ipr-fc-clear" hidden title="Clear">×</button><div class="ipr-fc-list"></div>';
        const input = wrap.querySelector('input'), list = wrap.querySelector('.ipr-fc-list'), clear = wrap.querySelector('.ipr-fc-clear');
        let shown = [];
        const labelOf = v => (ipr_fcData[cfg.key].find(o => String(o.value) === String(v)) || {}).label || '';
        const sync = () => { input.value = labelOf(ipr_fcSel[cfg.param]); clear.hidden = !ipr_fcSel[cfg.param]; };
        const render = () => {
            const q = input.dataset.typing === '1' ? input.value.trim().toLowerCase() : '';     // the shown label is not a search
            shown = ipr_fcData[cfg.key].filter(o => !q || String(o.label).toLowerCase().includes(q));
            list.innerHTML = '<div class="ipr-fc-opt" data-i="-1">' + ipr_esc(wrap.dataset.all) + '</div>'
                + (shown.length ? shown.map((o, i) => '<div class="ipr-fc-opt' + (String(o.value) === String(ipr_fcSel[cfg.param]) ? ' active' : '') + '" data-i="' + i + '">' + ipr_esc(o.label) + '</div>').join('')
                                : '<div class="ipr-fc-empty">No match</div>');
        };
        const choose = v => {
            ipr_fcSel[cfg.param] = v;
            input.dataset.typing = '0'; wrap.classList.remove('open'); sync();
            ipr_page = 1; ipr_load();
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
            const opt = e.target.closest('.ipr-fc-opt');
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
async function ipr_loadFilterOptions() {
    try {
        const res  = await fetch(`${IPR_API}/ip-filter-options`, { credentials: 'same-origin', headers: ipr_authHeaders() });
        const json = await res.json();
        if (json.success) {
            ipr_fcData = { books: json.data.books || [], regions: json.data.regions || [] };
            Object.keys(IPR_FC).forEach(id => ipr_$(id)?._sync?.());
        }
    } catch (e) { /* the filters just stay empty */ }
}

/* the tabs: one per investment-property account, labelled with the account title only; the first one opens */
const IPR_BASE = '<?php echo $_mi_api; ?>';
const IPR_DEP = 'DEP';                      // the code of the Depreciation Entries tab
const IPR_BUILDING = '1-05-01-020';         // Investment Property - Buildings: the depreciating category (Land is not depreciated)
/* the tab stays in the URL, so a refresh opens the same tab */
function ipr_syncUrl(dropSearch) {
    try {
        const u = new URL(window.location.href);
        u.searchParams.set('tab', ipr_tab);
        if (dropSearch) { u.searchParams.delete('q'); u.searchParams.delete('open'); }
        window.history.replaceState(null, '', u.toString());
    } catch (e) { /* the URL just stays as it is */ }
}
/* Create JEV (the Buildings tab): the Year / Quarter window, then the pro-forma of the depreciation JEV */
/* Signatories of the reports: asked first; Prepared by = the signed-in user (name + position) */
const IPR_ME = <?php echo json_encode($_ipr_me, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?>;
let ipr_sig = null, ipr_sigNext = null;
function ipr_sigAsk(next) {
    const d = ipr_sig || [{ n: IPR_ME.name, p: IPR_ME.position }, { n: '', p: 'Chief Corporate Accountant A' }, { n: '', p: 'Division Manager, BAPD' }];
    d.forEach((x, i) => { ipr_$('ipr-sig-n' + i).value = x.n; ipr_$('ipr-sig-p' + i).value = x.p; });
    ipr_$('ipr-sig-err').style.display = 'none';
    ipr_sigNext = next;
    ipr_$('ipr-sig-overlay').classList.add('open');
}
function ipr_sigOk() {
    const d = [0, 1, 2].map(i => ({ n: ipr_$('ipr-sig-n' + i).value.trim(), p: ipr_$('ipr-sig-p' + i).value.trim() }));
    const miss = d.findIndex(x => !x.n);
    if (miss >= 0) { const e = ipr_$('ipr-sig-err'); e.textContent = 'Enter the name of the ' + ['Prepared by', 'Reviewed by', 'Certified correct'][miss] + ' signatory.'; e.style.display = 'block'; ipr_$('ipr-sig-n' + miss).focus(); return; }
    ipr_sig = d;
    ipr_$('ipr-sig-overlay').classList.remove('open');
    const fn = ipr_sigNext; ipr_sigNext = null;
    if (fn) fn();
}
function ipr_sigHtml() {
    const d = ipr_sig || [{ n: '', p: '' }, { n: '', p: '' }, { n: '', p: '' }];
    const row = (cls, ph, key) => '<tr>' + d.map(x => '<td><input type="text" class="rpt-sig-input ' + cls + '" placeholder="' + ph + '" value="' + ipr_esc(x[key]) + '"></td>').join('') + '</tr>';
    return '<table class="rpt-sig-tbl"><tr><td>PREPARED BY:</td><td>REVIEWED BY:</td><td>CERTIFIED CORRECT:</td></tr><tr class="rpt-sig-sign-row"><td>&nbsp;</td><td>&nbsp;</td><td>&nbsp;</td></tr>' + row('rpt-sig-name', 'Name', 'n') + row('rpt-sig-title', 'Position/Title', 'p') + '</table>';
}
const IPR_JEV_STATUS = { DRAFT: 'Draft', FOR_SECTION_CHIEF: 'For Section Chief', FOR_DIVISION_MANAGER: 'For Division Manager', FOR_DEPARTMENT_MANAGER: 'For Department Manager', APPROVED: 'Approved', POSTED: 'Posted', REVERSED: 'Reversed' };
const ipr_apprChip = st => '<span class="ipr-stat' + (['APPROVED', 'POSTED'].includes(st) ? '' : ' ipr-stat-pend') + '">' + ipr_esc(IPR_JEV_STATUS[st] || st || '—') + '</span>';
let ipr_zoom = 100;
let ipr_qtrMode = 'report';
function ipr_openJevQtr() {
    ipr_qtrMode = 'jev';
    ipr_$('ipr-qtr-title').textContent = 'Create JEV — Depreciation';
    ipr_openQtrWindow();
}
let ipr_depRows = [], ipr_depPf = null;
/* draws the rows of ipr_depRows: the submitted depreciation JEVs */
function ipr_depRender() {
    ipr_$('ipr-dep-tbody').innerHTML = ipr_depRows.length ? ipr_depRows.map((r, i) => `<tr>
        <td style="white-space:nowrap;font-weight:600;text-align:center;">${ipr_esc(r.period)}</td>
        <td style="white-space:nowrap;font-weight:600;text-align:center;color:var(--afims-primary, #0035A9);">${ipr_dash(r.jev_no)}</td>
        <td style="white-space:nowrap;text-align:center;">${ipr_dash(r.jev_date)}</td>
        <td style="min-width:320px;white-space:normal;">${ipr_dash(r.particulars)}</td>
        <td style="white-space:nowrap;text-align:center;">${r.jev_status ? ipr_apprChip(r.jev_status) : '—'}</td>
        <td style="white-space:nowrap;text-align:center;"><button type="button" class="nha-btn-act" style="margin-right:6px;" onclick="ipr_sigAsk(() => ipr_depSchedule(${i}))" title="The Quarterly Depreciation Schedule of this entry">Schedule</button><button type="button" class="nha-btn-act" onclick="ipr_depCreate(${i})">View</button></td></tr>`).join('')
        : '<tr><td colspan="6"><div class="nha-empty nha-empty-sm"><span class="nha-empty-title">No depreciation JEV has been submitted yet. Use Create JEV on a category\'s tab.</span></div></td></tr>';
    ipr_$('ipr-dep-count').textContent = ipr_depRows.length;
}
async function ipr_depLoad() {
    const params = new URLSearchParams({ scope: 'ip' });
    window.PagePreloader?.show();
    try {
        const res  = await fetch(`${IPR_API}/depreciation-entries?${params}`, { credentials: 'same-origin', cache: 'no-store', headers: ipr_authHeaders() });
        const json = await res.json();
        if (!json.success) throw new Error(json.message || 'Failed to load.');
        ipr_depRows = json.data || [];
        ipr_depRender();
    } catch (e) {
        ipr_$('ipr-dep-tbody').innerHTML = `<tr><td colspan="6"><div class="nha-empty nha-empty-sm"><span class="nha-empty-title">${ipr_esc(e.message)}</span></div></td></tr>`;
    } finally {
        window.PagePreloader?.hide();
    }
}
/* Schedule: the Quarterly Depreciation Schedule of the submitted entry — its category, its quarter and year (the Quarterly Report, opened from the entry) */
async function ipr_depSchedule(i) {
    const r = ipr_depRows[i];
    if (!r) return;
    const win = window.open('', '_blank', 'width=1200,height=800,menubar=yes,toolbar=no,scrollbars=yes');   // opened in the click, then filled
    if (!win) { alert('Pop-up blocked. Allow pop-ups for this site and try again.'); return; }
    win.document.write('<p style="font-family:Arial;padding:20px;">Loading schedule…</p>');
    try {
        const params = new URLSearchParams({ search: '', page: 1, limit: 100000, account: r.account });
        const res  = await fetch(`${IPR_API}/investment-property?${params}`, { credentials: 'same-origin', headers: ipr_authHeaders() });
        const json = await res.json();
        if (!res.ok || !json.success) throw new Error(json.message || 'Failed to load the schedule.');
        ipr_printQuarterly(win, json.data || [], r.quarter, r.year, { name: r.category, account: r.account });
    } catch (e) {
        win.close();
        alert(e.message);
    }
}
/* Print JEV → the shared print preview (prp_open + prp_jevFromProforma, as in the IAR module): the rows as shown, the Particulars as typed; a created JEV prints with its real number and date */
function ipr_depPrintJev(rows, particulars, jev) {
    if (typeof prp_open !== 'function') { alert('The print preview is not available on this page.'); return; }
    prp_open(prp_jevFromProforma('', {
        rfa_number: '',
        draft: { rows, particulars },
        print_particulars: particulars,
        ...(jev && jev.jev_no ? { jev_no: jev.jev_no, jev_date: jev.jev_date || '' } : {}),
    }), { type: 'JEV' });
}
function ipr_depPrint() {
    const d = ipr_depPf;
    if (!d) return;
    const n = Number(d.amount) || 0, part = (ipr_$('ipr-dep-part') || {}).value || d.particulars;
    const rows = d.created && d.created.lines && d.created.lines.length
        ? d.created.lines.map(l => ({ code: l.account_code, title: l.account_title, debit: Number(l.debit) || 0, credit: Number(l.credit) || 0 }))
        : ipr_dpEntries().map(e => ({ code: e.account_code, title: e.account_title, debit: e.debit, credit: e.credit }));
    ipr_depPrintJev(rows, String(part).trim(), d.created);
}
let ipr_depViewJev = null;
function ipr_depPrintView() {
    const j = ipr_depViewJev;
    if (!j) return;
    ipr_depPrintJev((j.lines || []).map(l => ({ code: l.account_code, title: l.account_title, debit: Number(l.debit) || 0, credit: Number(l.credit) || 0 })), String(j.particulars || '').trim(), { jev_no: j.jev_no, jev_date: String(j.jev_date || '').split('T')[0] });
}
/* the message of a submitted pro-forma — the same wording as the IAR module */
const ipr_depSubmittedMsg = c => 'Submitted as Journal Entry Voucher <strong>' + ipr_esc(c.jev_no) + '</strong>' + (c.jev_status ? ' (' + ipr_esc(String(c.jev_status).replace(/_/g, ' ').toLowerCase()) + ')' : '') + ' — read-only. <a href="JournalEntryVoucher">Open Journal Entry Vouchers</a>';
/* Create JEV: the Book is chosen here; the particulars and the Debit / Credit accounts are those of the category */
function ipr_depCreate(i) { const r = ipr_depRows[i]; if (r) ipr_depCreateFor(r.account, r.year, r.quarter); }
function ipr_jevQuarter(q) {
    const year = parseInt(ipr_$('ipr-qtr-year').value, 10);
    if (!(year >= 2000 && year <= 2100)) { alert('Enter a valid year (2000 – 2100).'); ipr_$('ipr-qtr-year').focus(); return; }
    ipr_$('ipr-qtr-overlay').classList.remove('open');
    ipr_depCreateFor(IPR_BUILDING, year, q);
}
let ipr_dpRows = [];
const ipr_dpFmt = v => Number(v || 0).toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
const ipr_dpNum = v => { const n = parseFloat(String(v || '').replace(/,/g, '')); return isFinite(n) && n > 0 ? Math.round(n * 100) / 100 : 0; };
function ipr_dpRowsDraw() {
    const c = ipr_depPf.created, box = ipr_$('ipr-dp-rows');
    const ro = (v, al) => '<input type="text" class="ipr-pf-input" style="' + (al ? 'text-align:right;' : '') + '" value="' + ipr_esc(v) + '" readonly tabindex="-1">';
    if (c) {
        box.innerHTML = ipr_dpRows.map(r => '<div class="ipr-pf-row ipr-pf-row-e"><div>' + ro(r.label) + '</div><div class="ipr-pf-money"><span>' + (r.debit ? '₱' : '') + '</span>' + ro(r.debit ? ipr_dpFmt(r.debit) : '0.00', 1) + '</div><div class="ipr-pf-money"><span>' + (r.credit ? '₱' : '') + '</span>' + ro(r.credit ? ipr_dpFmt(r.credit) : '0.00', 1) + '</div><div></div></div>').join('');
    } else {
        box.innerHTML = ipr_dpRows.map((r, i) => '<div class="ipr-pf-row ipr-pf-row-e" data-i="' + i + '"><div><input type="text" class="ipr-pf-input ipr-dp-acct" placeholder="Search the account (code or name)"></div>'
            + '<div class="ipr-pf-money"><span>₱</span><input type="text" inputmode="decimal" class="ipr-pf-input ipr-dp-deb" placeholder="0.00" value="' + (r.debit ? ipr_dpFmt(r.debit) : '') + '"></div>'
            + '<div class="ipr-pf-money"><span>₱</span><input type="text" inputmode="decimal" class="ipr-pf-input ipr-dp-crd" placeholder="0.00" value="' + (r.credit ? ipr_dpFmt(r.credit) : '') + '"></div>'
            + '<div><button type="button" class="ipr-dp-del" title="Remove the row">&times;</button></div></div>').join('');
        ipr_dpBindAcct();
    }
    ipr_dpTotals();
}
function ipr_dpSyncRow(row, r) {
    row.querySelector('.ipr-dp-deb').value = r.debit ? ipr_dpFmt(r.debit) : '';
    row.querySelector('.ipr-dp-crd').value = r.credit ? ipr_dpFmt(r.credit) : '';
    ipr_dpTotals();
}
/* the account of every row is searchable: type the code or the name, click a match (the depreciation accounts first) */
function ipr_dpBindAcct() {
    document.querySelectorAll('.nha-ss-dropdown[data-own="ipr-dp"]').forEach(x => x.remove());
    const before = new Set(document.querySelectorAll('.nha-ss-dropdown'));
    const opts = ((ipr_depPf && ipr_depPf.accounts) || []).map(x => ({ value: x.code, label: x.title }));
    document.querySelectorAll('#ipr-dp-rows .ipr-dp-acct').forEach(inp => {
        const i = Number(inp.closest('.ipr-pf-row').dataset.i);
        const show = () => { const a = opts.find(x => x.value === ipr_dpRows[i].code); inp.value = a ? a.value + ' - ' + a.label : ''; };
        nhaSearchableSelect(inp, opts, o => { if (o) { ipr_dpRows[i].code = o.value; } show(); });
        inp.addEventListener('focus', () => { inp.value = ''; inp.dispatchEvent(new Event('input')); });
        inp.addEventListener('blur', show);
        show();
    });
    document.querySelectorAll('.nha-ss-dropdown').forEach(x => { if (!before.has(x)) x.dataset.own = 'ipr-dp'; });
}
function ipr_dpTotals() {
    const td = ipr_dpRows.reduce((x, r) => x + (r.debit || 0), 0), tc = ipr_dpRows.reduce((x, r) => x + (r.credit || 0), 0);
    ipr_$('ipr-dp-td').textContent = ipr_dpFmt(td); ipr_$('ipr-dp-tc').textContent = ipr_dpFmt(tc);
    const bal = ipr_$('ipr-dp-bal');
    if (!bal) return;
    const diff = Math.round((td - tc) * 100) / 100;
    bal.textContent = diff === 0 ? (td > 0 ? 'Balanced' : '') : 'Out of balance by ₱' + ipr_dpFmt(Math.abs(diff)) + ' (' + (diff > 0 ? 'Debit' : 'Credit') + ' is higher)';
    bal.style.color = diff === 0 ? '#166534' : '#B91C1C';
}
function ipr_dpEntries() {
    const ac = Object.fromEntries(((ipr_depPf && ipr_depPf.accounts) || []).map(x => [x.code, x.title]));
    return ipr_dpRows.filter(r => r.code || r.debit || r.credit).map(r => ({ account_code: r.code, account_title: ac[r.code] || r.code, debit: r.debit || 0, credit: r.credit || 0 }));
}
async function ipr_depCreateFor(account, year, quarter) {
    window.PagePreloader?.show();
    try {
        const [res, assets] = await Promise.all([
            fetch(`${IPR_API}/depreciation-proforma?account=${encodeURIComponent(account)}&year=${year}&quarter=${quarter}`, { credentials: 'same-origin', cache: 'no-store', headers: ipr_authHeaders() }),
            fetch(`${IPR_API}/investment-property?${new URLSearchParams({ search: '', page: 1, limit: 100000, account })}`, { credentials: 'same-origin', headers: ipr_authHeaders() }).then(r => r.json()).catch(() => null),
        ]);
        const json = await res.json();
        if (!json.success) throw new Error(json.message || 'Failed to load the pro-forma.');
        ipr_depPf = json.data;
        const d = ipr_depPf, c = d.created, money = ipr_money(d.amount);
        const schDoc = assets && assets.success ? ipr_quarterlySrcdoc(assets.data || [], quarter, year, { name: d.category, account }) : '';
        // an already created JEV shows its SUBMITTED pro-forma (like the IAR module): its book, particulars and entries, read-only, with a "submitted" message and no Submit
        const note = c ? '' : d.amount <= 0 ? 'There is no ' + ipr_esc(d.category) + ' depreciation to record for ' + ipr_esc(d.period) + ' — no asset of this category is depreciating in that quarter.'
            : !d.can_create ? 'The depreciation of ' + ipr_esc(d.period) + ' can be created from the last month of the quarter.' : '';
        ipr_dpRows = c ? (c.lines || []).map(l => ({ label: l.account_code + ' - ' + (l.account_title || ''), code: l.account_code, debit: Number(l.debit) || 0, credit: Number(l.credit) || 0 }))
            : [{ code: d.debit.account_code, debit: Number(d.amount) || 0, credit: 0 }, { code: d.credit.account_code, debit: 0, credit: Number(d.amount) || 0 }];
        const cell = (v, sym) => `<div class="ipr-pf-money"><span>${v ? '₱' : ''}</span><input type="text" class="ipr-pf-input" value="${v ? ipr_money(v) : '0.00'}" readonly tabindex="-1"></div>`;
        ipr_$('ipr-dep-create-body').innerHTML = `
            <div class="ipr-ef-err${c ? ' ipr-pf-ok' : ''}" id="ipr-dep-msg"${c || note ? ' style="display:block;margin:0 0 12px;"' : ''}>${c ? ipr_depSubmittedMsg(c) : note}</div>
            <div class="ipr-dpg"><div class="ipr-dpg-l"><div style="display:flex;align-items:center;justify-content:space-between;gap:8px;margin-bottom:14px;"><div class="ipr-pf-title" style="margin:0;">Depreciation Schedule — ${ipr_esc(d.period)}</div>${schDoc ? '<div class="ipr-zoom"><button type="button" id="ipr-zoom-out" title="Zoom out">&minus;</button><button type="button" id="ipr-zoom-val" title="Reset to 100%">100%</button><button type="button" id="ipr-zoom-in" title="Zoom in">+</button></div>' : ''}</div>${schDoc ? '<iframe id="ipr-dep-sch" class="ipr-dep-sch" title="Depreciation Schedule"></iframe>' : '<div style="padding:20px;text-align:center;color:var(--afims-text-muted, #62657E);font-size:12px;">No asset of this category is depreciating in this quarter.</div>'}</div>
            <div class="ipr-card ipr-dpg-r">
                <div class="ipr-pf-title">Pro-forma JEV — depreciation</div>
                <div class="ipr-pf-field"><label class="ipr-pf-lbl" for="ipr-dep-book">Book <span class="req">*</span></label>
                    <select id="ipr-dep-book" class="ipr-pf-input"${c ? ' disabled' : ''}><option value="">Select the book</option>${(d.books || []).map(b => `<option value="${ipr_esc(b.value)}"${c ? (String(b.value) === String(c.book_id) ? ' selected' : '') : (b.label === 'Main Office' ? ' selected' : '')}>${ipr_esc(b.label)}</option>`).join('')}</select></div>
                <div class="ipr-pf-field"><label class="ipr-pf-lbl" for="ipr-dep-part">Particulars <span class="opt">(optional)</span></label>
                    <textarea id="ipr-dep-part" class="ipr-pf-input" rows="3" style="resize:vertical;"${c ? ' readonly' : ''}>${ipr_esc(c ? c.particulars : d.particulars)}</textarea></div>
                <div class="ipr-pf-tbl">
                    <div class="ipr-pf-row ipr-pf-head ipr-pf-row-e"><div>Account Code - Account Name</div><div>Debit (₱)</div><div>Credit (₱)</div><div></div></div>
                    <div id="ipr-dp-rows"></div>
                    <div class="ipr-pf-row ipr-pf-total ipr-pf-row-e"><div class="lbl">Total</div>
                        <div class="ipr-pf-money"><span>₱</span><b id="ipr-dp-td">0.00</b></div><div class="ipr-pf-money"><span>₱</span><b id="ipr-dp-tc">0.00</b></div><div></div></div>
                </div>
                ${c ? '' : '<div style="display:flex;justify-content:space-between;align-items:center;margin-top:8px;"><button type="button" class="nha-btn-act" id="ipr-dp-add">+ Add row</button><span id="ipr-dp-bal" style="font-size:12px;font-weight:600;"></span></div>'}
                <div class="ipr-pf-actions">
                    <button type="button" class="nha-btn-act" style="margin-right:8px;" id="ipr-dep-create-print" title="Print this pro-forma JEV (the rows as shown)">Print JEV</button>
                    <button type="button" class="ipr-pf-btn" id="ipr-dep-create-save"${d.can_create ? '' : ' disabled'}${c ? ' hidden' : ''}>Submit</button>
                </div>
            </div></div>`;
        ipr_dpRowsDraw();
        if (!c) {
            const box = ipr_$('ipr-dp-rows');
            const idx = e => Number(e.target.closest('.ipr-pf-row').dataset.i);
            box.addEventListener('change', e => {
                const i = idx(e), r = ipr_dpRows[i];
                if (e.target.classList.contains('ipr-dp-acct')) return;
                if (e.target.classList.contains('ipr-dp-deb')) { r.debit = ipr_dpNum(e.target.value); if (r.debit) r.credit = 0; }
                if (e.target.classList.contains('ipr-dp-crd')) { r.credit = ipr_dpNum(e.target.value); if (r.credit) r.debit = 0; }
                ipr_dpSyncRow(e.target.closest('.ipr-pf-row'), r);
            });
            box.addEventListener('input', e => {
                const r = ipr_dpRows[idx(e)];
                if (e.target.classList.contains('ipr-dp-deb')) { r.debit = ipr_dpNum(e.target.value); ipr_dpTotals(); }
                if (e.target.classList.contains('ipr-dp-crd')) { r.credit = ipr_dpNum(e.target.value); ipr_dpTotals(); }
            });
            box.addEventListener('click', e => { if (e.target.closest('.ipr-dp-del')) { ipr_dpRows.splice(idx(e), 1); ipr_dpRowsDraw(); } });
            ipr_$('ipr-dp-add').addEventListener('click', () => { ipr_dpRows.push({ code: '', debit: 0, credit: 0 }); ipr_dpRowsDraw(); });
        }
        if (schDoc) {
            const fr = ipr_$('ipr-dep-sch');
            ipr_zoom = 100;
            const apply = () => { ipr_$('ipr-zoom-val').textContent = ipr_zoom + '%'; try { fr.contentDocument.body.style.zoom = ipr_zoom / 100; } catch (e) { /* not ready */ } };
            fr.addEventListener('load', () => {
                apply();
                fr.contentDocument.addEventListener('wheel', e => { if (!e.ctrlKey) return; e.preventDefault(); ipr_zoom = Math.min(250, Math.max(40, ipr_zoom + (e.deltaY < 0 ? 10 : -10))); apply(); }, { passive: false });
            });
            fr.srcdoc = schDoc;
            ipr_$('ipr-zoom-out').addEventListener('click', () => { ipr_zoom = Math.max(40, ipr_zoom - 10); apply(); });
            ipr_$('ipr-zoom-in').addEventListener('click', () => { ipr_zoom = Math.min(250, ipr_zoom + 10); apply(); });
            ipr_$('ipr-zoom-val').addEventListener('click', () => { ipr_zoom = 100; apply(); });
        }
        ipr_$('ipr-dep-create-print').addEventListener('click', ipr_depPrint);
        ipr_$('ipr-dep-create-save').addEventListener('click', ipr_depSubmit);
        ipr_$('ipr-dep-create').classList.add('open');
    } catch (e) {
        alert(e.message);
    } finally {
        window.PagePreloader?.hide();
    }
}
async function ipr_depSubmit() {
    const d = ipr_depPf, msg = ipr_$('ipr-dep-msg'), btn = ipr_$('ipr-dep-create-save'), book = ipr_$('ipr-dep-book').value;
    const fail = t => { msg.className = 'ipr-ef-err'; msg.textContent = t; msg.style.cssText = 'display:block;margin:0 0 12px;'; msg.scrollIntoView({ block: 'nearest' }); };
    if (!book) { fail('Select the Book of Accounts.'); return; }
    const entries = ipr_dpEntries();
    if (entries.some(e => !e.account_code)) { fail('Choose the account of every row.'); return; }
    if (entries.some(e => (e.debit > 0) === (e.credit > 0))) { fail('Every row needs either a Debit or a Credit amount.'); return; }
    const td = entries.reduce((x, e) => x + e.debit, 0), tc = entries.reduce((x, e) => x + e.credit, 0);
    if (!(td > 0) || Math.abs(td - tc) > 0.004) { fail('Debit and Credit must be equal and greater than zero.'); return; }
    btn.disabled = true;
    window.PagePreloader?.show();
    try {
        const res  = await fetch(`${IPR_API}/depreciation-submit`, { method: 'POST', credentials: 'same-origin', headers: ipr_authHeaders({ 'Content-Type': 'application/json' }), body: JSON.stringify({ account: d.account, year: d.year, quarter: d.quarter, book_id: book, particulars: ipr_$('ipr-dep-part').value.trim(), entries: entries.map(e => ({ account_code: e.account_code, debit: e.debit, credit: e.credit })) }) });
        const json = await res.json();
        if (!json.success) throw new Error((json.errors && json.errors.length ? json.errors.join(' ') : '') || json.message || 'Failed to create the JEV.');
        // like the IAR module's pro-forma: the window stays open, a green message says it was submitted, the entries are locked and Submit goes away (Print JEV now prints the real JEV)
        ipr_depLoad();
        await ipr_depCreateFor(d.account, d.year, d.quarter);   // redrawn read-only from the saved JEV
    } catch (e) {
        fail(e.message);
        btn.disabled = false;
    } finally {
        window.PagePreloader?.hide();
    }
}

async function ipr_loadTabs() {
    try {
        const res  = await fetch(`${IPR_API}/ip-categories`, { credentials: 'same-origin', headers: ipr_authHeaders() });
        const json = await res.json();
        const tabs = json.success ? (json.data || []) : [];
        ipr_$('ipr-tabs').innerHTML = tabs.map(t => `<button type="button" class="nha-tab" data-code="${ipr_esc(t.account_code)}" data-title="${ipr_esc(t.account_title)}">${ipr_esc(t.account_title)}</button>`).join('')
            + `<button type="button" class="nha-tab" data-code="${IPR_DEP}" data-title="Depreciation Entries">Depreciation Entries</button>`;   // the last tab: the submitted depreciation JEVs
        ipr_$('ipr-tabs').querySelectorAll('.nha-tab').forEach(b => b.addEventListener('click', () => ipr_selectTab(b.dataset.code)));
        const want = new URLSearchParams(window.location.search).get('tab');          // ?tab= (from the Construction in Progress page): open that tab
        if (want === IPR_DEP) ipr_selectTab(IPR_DEP, true);
        else if (tabs.length) ipr_selectTab((tabs.find(t => t.account_code === want) || tabs[0]).account_code, true);
    } catch (e) { /* no tabs: the page then lists nothing */ }
}
function ipr_selectTab(code, force) {
    if (!force && code === ipr_tab) return;
    ipr_tab = code;
    const dep = code === IPR_DEP;                            // the Depreciation Entries tab replaces the asset list by the list of submitted depreciation JEVs
    ['ipr-main-filters', 'ipr-main-table'].forEach(id => { ipr_$(id).style.display = dep ? 'none' : ''; });
    ipr_$('ipr-dep-pane').style.display = dep ? '' : 'none';
    ipr_$('ipr-preview-report').style.display = dep ? 'none' : '';
    ipr_$('ipr-create-jev').style.display = code === IPR_BUILDING ? '' : 'none';   // the depreciating category (not Land)
    ipr_syncUrl(!force);
    ipr_$('ipr-tabs').querySelectorAll('.nha-tab').forEach(b => {
        const on = b.dataset.code === code;
        b.classList.toggle('active', on);
        if (on) ipr_tabTitle = b.dataset.title;
    });
    ipr_$('ipr-qtr-report').style.display = (code === IPR_LAND || dep) ? 'none' : '';      // Land is not depreciated: no quarterly report
    ipr_$('ipr-root').classList.toggle('ipr-land', code === IPR_LAND);   // Land is not depreciated: its tab hides the depreciation columns
    ipr_page = 1;
    ipr_load();
}

async function ipr_load() {
    if (!ipr_tab) return;                                     // the tabs load first (ipr_loadTabs)
    if (ipr_tab === IPR_DEP) return ipr_depLoad();
    window.PagePreloader?.show();
    try {
        const params = new URLSearchParams({ search: ipr_$('ipr-filter-search').value || '', page: ipr_page, limit: IPR_PAGE_SIZE, account: ipr_tab });
        if (ipr_fcSel.book_id) params.set('book_id', ipr_fcSel.book_id);   // Book of Accounts filter
        if (ipr_fcSel.rc_id)   params.set('rc_id', ipr_fcSel.rc_id);       // Regional Office/District Office filter
        const res  = await fetch(`${IPR_API}/investment-property?${params}`, { credentials: 'same-origin', headers: ipr_authHeaders() });
        if (!res.ok) throw new Error('HTTP ' + res.status);
        const json = await res.json();
        if (!json.success) throw new Error(json.message || 'Failed to load.');
        ipr_render(json.data ?? []);
        if (ipr_autoView) {                                   // open the View window of the project that was transferred (once)
            const k = ipr_rows.findIndex(r => r.swa_number === ipr_autoView);
            if (k >= 0) { ipr_autoView = ''; ipr_view(k); }
        }
        ipr_pagination(json.pagination ?? {});
    } catch (e) {
        ipr_render([], e.message);
        ipr_pagination({});
    } finally {
        window.PagePreloader?.hide();
    }
}

/* the status of the property: Existing (set automatically, a donated asset too) / Demolished (set by its disposal JEV: Actions → Disposed Asset) */
const ipr_statusChip = v => `<span class="ipr-stat ipr-stat-${ipr_esc(String(v || 'Existing').toLowerCase())}">${ipr_esc(v || 'Existing')}</span>`;
function ipr_render(rows, error) {
    const tbody = ipr_$('ipr-tbody');
    ipr_rows = rows;
    if (!rows.length) {
        tbody.innerHTML = '<tr><td colspan="' + ipr_cols() + '"><div class="nha-empty nha-empty-sm"><span class="nha-empty-title">' + ipr_esc(error || 'No ' + ipr_tabTitle + ' found. A project shows here once it is transferred from Construction in Progress.') + '</span></div></td></tr>';
        return;
    }
    tbody.innerHTML = rows.map((r, i) => `<tr class="${r.new_acquisition ? 'ipr-new' : ''}">
        <td>${ipr_dash(r.requesting_office)}${r.new_acquisition ? `<br><span class="ipr-newtag" title="Added to this account in ${r.acquisition_year}">NEW ASSET ACQUISITION ${r.acquisition_year}</span>` : ''}</td>
        <td>${ipr_dash(r.project_name)}</td>
        <td style="white-space:nowrap;">${ipr_dash(r.completion_date_revised)}</td>
        <td>${ipr_dash(r.location)}</td>
        <td>${ipr_statusChip(r.asset_status)}</td>
        <td class="ipr-num">${ipr_area(r.total_land_area)}</td>
        <td>${ipr_dash(r.tct_number)}</td>
        <td class="ipr-num"><strong>${ipr_money(r.total_amount)}</strong></td>
        <td class="ipr-num">${ipr_money(r.total_book_balance)}</td>
        <td class="ipr-num ipr-dep-col">${ipr_life(r)}</td>
        <td class="ipr-num ipr-dep-col">${ipr_dep(r, r.salvage_value)}</td>
        <td class="ipr-num ipr-dep-col">${ipr_dep(r, r.monthly_depreciation)}</td>
        <td class="ipr-num ipr-dep-col">${ipr_dep(r, r.accum_depreciation)}</td>
        <td class="ipr-num"><strong>${ipr_money(r.book_value)}</strong></td>
        <td style="white-space:nowrap;">
            <div class="ipr-menu">
                <button type="button" class="ipr-menu-trigger" aria-haspopup="true" aria-expanded="false" onclick="ipr_toggleMenu(this)">
                    <svg fill="currentColor" viewBox="0 0 24 24"><circle cx="12" cy="5" r="2"/><circle cx="12" cy="12" r="2"/><circle cx="12" cy="19" r="2"/></svg>
                    Actions
                </button>
                <div class="ipr-menu-drop">
                    <button type="button" class="ipr-menu-item" onclick="ipr_closeMenus();ipr_view(${i})">
                        <svg fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/><path stroke-linecap="round" stroke-linejoin="round" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/></svg>
                        View
                    </button>
                    <button type="button" class="ipr-menu-item" onclick="ipr_closeMenus();ipr_dispose(${i})" title="Pro-forma JEV of the disposal: the property becomes Demolished">
                        <svg fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/></svg>
                        Disposed Asset
                    </button>
                </div>
            </div>
        </td>
    </tr>`).join('');
}

function ipr_pagination(p) {
    const { current_page = 1, last_page = 1, total = 0, per_page = IPR_PAGE_SIZE } = p;
    ipr_$('ipr-from').textContent  = total > 0 ? (current_page - 1) * per_page + 1 : 0;
    ipr_$('ipr-to').textContent    = total > 0 ? Math.min(current_page * per_page, total) : 0;
    ipr_$('ipr-total').textContent = total;
    const box = ipr_$('ipr-pagination');
    if (last_page <= 1) { box.innerHTML = ''; return; }
    const pages = [];
    for (let i = Math.max(1, current_page - 2); i <= Math.min(last_page, current_page + 2); i++) {
        pages.push(`<button class="nha-pag-btn${i === current_page ? ' active' : ''}" onclick="ipr_goTo(${i})">${i}</button>`);
    }
    box.innerHTML = `<button class="nha-pag-btn${current_page === 1 ? ' disabled' : ''}" onclick="ipr_goTo(${current_page - 1})">‹</button>` + pages.join('')
        + `<button class="nha-pag-btn${current_page === last_page ? ' disabled' : ''}" onclick="ipr_goTo(${current_page + 1})">›</button>`;
}
function ipr_goTo(p) { if (p < 1) return; ipr_page = p; ipr_load(); }

/* ── Actions menu ── */
function ipr_toggleMenu(btn) {
    const drop = btn.closest('.ipr-menu').querySelector('.ipr-menu-drop');
    const isOpen = drop.classList.contains('open');
    ipr_closeMenus();
    if (isOpen) return;
    const r = btn.getBoundingClientRect();
    drop.style.top = (r.bottom + 4) + 'px';
    drop.style.right = (window.innerWidth - r.right) + 'px';
    drop.classList.add('open');
    btn.setAttribute('aria-expanded', 'true');
}
function ipr_closeMenus() {
    document.querySelectorAll('.ipr-menu-drop.open').forEach(d => d.classList.remove('open'));
    document.querySelectorAll('.ipr-menu-trigger[aria-expanded="true"]').forEach(b => b.setAttribute('aria-expanded', 'false'));
}
document.addEventListener('click', e => { if (!e.target.closest('.ipr-menu')) ipr_closeMenus(); });
window.addEventListener('scroll', ipr_closeMenus, true);

/* ── View window ── */
function ipr_view(i) {
    const r = ipr_rows[i];
    if (!r) return;
    const kv = (k, v) => `<div><div class="ipr-k">${k}</div><div class="ipr-v">${v}</div></div>`;
    ipr_$('ipr-view-title').textContent = 'Investment Property — ' + (r.project_name || r.swa_number || '');
    ipr_$('ipr-view-body').innerHTML = `
        ${r.new_acquisition ? `<div class="ipr-newnote">New asset acquisition — this project was added to Investment Property in ${r.acquisition_year}.</div>` : ''}
        <div class="ipr-card"><h4>Project</h4><div class="ipr-grid">
            ${kv('RFA No.', ipr_dash(r.rfa_number))}${kv('SWA No.', ipr_dash(r.swa_number))}
            ${kv('Book of Accounts', ipr_dash(r.book_name))}${kv('Regional Office / District Office', ipr_dash(r.requesting_office))}
            ${kv('Project Code', ipr_dash(r.reference_number))}${kv('Name of Project', ipr_dash(r.project_name))}
            ${kv('Program', ipr_dash(r.program_name))}${kv('Location', ipr_dash(r.location))}
            ${kv('Contractor', ipr_dash(r.contractor))}${kv('Contract', ipr_dash(r.contract))}
            ${kv('TCT Number', ipr_dash(r.tct_number))}
        </div></div>
        <div class="ipr-card"><h4>Investment Property</h4><div class="ipr-grid">
            ${kv('Category', ipr_dash(r.category))}${kv('Status', ipr_statusChip(r.asset_status))}
            ${kv('Transfer JEV', ipr_dash(r.transfer_jev_no))}
            ${kv('Area in SQM / Units', (v => v === null || v === undefined || v === '' ? '—' : Number(v).toLocaleString('en-PH', { maximumFractionDigits: 2 }) + ' sq.m.')(r.total_land_area))}${kv('Total Amount (transferred)', '<strong>' + ipr_money(r.total_amount) + '</strong>')}
            ${kv('Cost Per Sqm / Unit', ipr_orDash(r.cost_per_unit))}${kv('Date Transferred', ipr_dash(r.transfer_date))}
        </div></div>
        ${ipr_isLand(r) ? '' : `<div class="ipr-card"><h4>Depreciation</h4><div class="ipr-grid">
            ${kv('Date Acquired (Completion Date)', ipr_dash(r.date_acquired))}${kv('Acquisition Cost', ipr_money(r.acquisition_cost))}
            ${kv('Total Book Balance', ipr_money(r.total_book_balance))}${kv('Estimated Useful Life (in Years)', ipr_life(r))}
            ${kv('Salvage / Residual Value', ipr_dep(r, r.salvage_value))}${kv('Monthly Depreciation (Cost × .9 ÷ ' + (r.useful_life_years * 12) + ' months)', ipr_dep(r, r.monthly_depreciation))}
            ${kv('Months Used', ipr_esc(String(r.months_used)))}${kv('Accumulated Depreciation (Monthly × Months Used)', ipr_dep(r, r.accum_depreciation))}
            ${kv('Book Value (Acquisition Cost − Accumulated Depreciation)', '<strong>' + ipr_money(r.book_value) + '</strong>')}
        </div></div>`}
        `;
    ipr_$('ipr-overlay').classList.add('open');
}
/* ── Actions → Disposed Asset: the pro-forma JEV window (form/asset-disposal-form.php); submitting it makes the property Demolished ── */
function ipr_dispose(i) { const r = ipr_rows[i]; if (r) dsp_open(r.swa_id, ipr_load); }
function ipr_closeView() { ipr_$('ipr-overlay').classList.remove('open'); }

/* ══════════════════════════════════════════════════════════════
   PREVIEW REPORT — "Lapsing Schedule - {account}" (print for signature); the layout of the old Fixed Assets lapsing schedule (the same as the Fixed Assets page)
   (old_data_for_report/js/fixed-assets-register.js → _printLapsingForSignature). It lists every project of the selected tab with the page's Search / Book / Regional Office filters, grouped by Responsibility Center with a SUB-TOTAL each and an
   Ending Book Balance. Land has no depreciation columns. Depreciation is the page's own (Cost × .9 ÷ life months):
   Accum. Depreciation January 1 = months used up to January 1 of the current year; for the year = the rest; Accum. Depreciation = as of today.
═══════════════════════════════════════════════════════════════ */
/* the report is always as of TODAY (the date it is generated) */
async function ipr_previewReport() {
    if (!ipr_tab) return;
    const t = new Date(), asOf = new Date(t.getFullYear(), t.getMonth(), t.getDate());
    const btn = ipr_$('ipr-preview-report');
    const win = window.open('', '_blank', 'width=1200,height=800,menubar=yes,toolbar=no,scrollbars=yes');   // opened in the click, then filled (a pop-up blocker would refuse it after the fetch)
    if (!win) { alert('Pop-up blocked. Allow pop-ups for this site and try again.'); return; }
    win.document.write('<p style="font-family:Arial;padding:20px;">Loading report…</p>');
    btn.disabled = true;
    try {
        const params = new URLSearchParams({ search: ipr_$('ipr-filter-search').value || '', page: 1, limit: 100000, account: ipr_tab });
        if (ipr_fcSel.book_id) params.set('book_id', ipr_fcSel.book_id);
        if (ipr_fcSel.rc_id)   params.set('rc_id', ipr_fcSel.rc_id);
        const res  = await fetch(`${IPR_API}/investment-property?${params}`, { credentials: 'same-origin', headers: ipr_authHeaders() });
        const json = await res.json();
        if (!res.ok || !json.success) throw new Error(json.message || 'Failed to load the report.');
        const rows = json.data || [];
        if (!rows.length) { win.close(); alert('No records found for the selected tab and filters.'); return; }
        ipr_printLapsing(win, rows, asOf);
    } catch (e) {
        win.close();
        alert(e.message);
    } finally {
        btn.disabled = false;
    }
}

function ipr_printLapsing(win, rows, asOfDate) {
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
    const isLand  = ipr_tab === IPR_LAND;
    const title   = ipr_tabTitle;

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
        body += `<tr class="frp-rc-row"><td colspan="${cols}">${ipr_esc(k)}:</td></tr>`;
        groups[k].forEach(r => {
            body += `<tr>
                <td></td>
                <td class="frp-wrap-cell">${ipr_esc(r.project_name || '')}</td>
                <td class="frp-wrap-cell">${ipr_esc(r.location || '')}</td>
                <td style="text-align:center;">${ipr_esc(r.asset_status || 'Existing')}</td>
                <td class="frp-wrap-cell">${ipr_esc(r.contractor || '')}</td>
                <td style="white-space:nowrap;">${ipr_esc(r.transfer_jev_no || '')}${r.transfer_date ? '<br>' + ipr_esc(fmtDate(r.transfer_date)) : ''}</td>
                <td style="text-align:center;">${r.donated ? 'Certification<br>of Donation' : (r.transfer_jev_no ? 'Journal Entry<br>Voucher' : '')}</td>
                <td style="text-align:center;">${ipr_esc(fmtDate(r.date_acquired))}</td>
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
        <div class="frp-title"><div>National Housing Authority</div><div>Lapsing Schedule - ${ipr_esc(title)}</div><div>As of ${ipr_esc(asOf)}</div></div>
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
        ${ipr_sigHtml()}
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
const IPR_QTR_LABEL = { 1: '1ST', 2: '2ND', 3: '3RD', 4: '4TH' };
function ipr_openQtr() {
    if (!ipr_tab || ipr_tab === IPR_LAND || ipr_tab === IPR_DEP) return;
    ipr_qtrMode = 'report';
    ipr_$('ipr-qtr-title').textContent = 'Quarterly Depreciation Report';
    ipr_openQtrWindow();
}
function ipr_openQtrWindow() {
    const now = new Date(), cur = Math.ceil((now.getMonth() + 1) / 3);
    ipr_$('ipr-qtr-year').value = now.getFullYear();                 // always starts as the current year
    document.querySelectorAll('#ipr-qtr-picker .ipr-qtr-opt').forEach(b => b.classList.toggle('active', Number(b.dataset.qtr) === cur));
    ipr_$('ipr-qtr-overlay').classList.add('open');
}
async function ipr_quarterlyReport(q) {
    if (!ipr_tab || ipr_tab === IPR_LAND) return;
    const year = parseInt(ipr_$('ipr-qtr-year').value, 10);
    if (!(year >= 2000 && year <= 2100)) { alert('Enter a valid year (2000 – 2100).'); ipr_$('ipr-qtr-year').focus(); return; }
    ipr_$('ipr-qtr-overlay').classList.remove('open');
    const win = window.open('', '_blank', 'width=1200,height=800,menubar=yes,toolbar=no,scrollbars=yes');   // opened in the click, then filled
    if (!win) { alert('Pop-up blocked. Allow pop-ups for this site and try again.'); return; }
    win.document.write('<p style="font-family:Arial;padding:20px;">Loading report…</p>');
    try {
        const params = new URLSearchParams({ search: ipr_$('ipr-filter-search').value || '', page: 1, limit: 100000, account: ipr_tab });
        if (ipr_fcSel.book_id) params.set('book_id', ipr_fcSel.book_id);
        if (ipr_fcSel.rc_id)   params.set('rc_id', ipr_fcSel.rc_id);
        const res  = await fetch(`${IPR_API}/investment-property?${params}`, { credentials: 'same-origin', headers: ipr_authHeaders() });
        const json = await res.json();
        if (!res.ok || !json.success) throw new Error(json.message || 'Failed to load the report.');
        ipr_printQuarterly(win, json.data || [], q, year);
    } catch (e) {
        win.close();
        alert(e.message);
    }
}
function ipr_quarterlyBuild(rows, q, year, opt, withSig) {   // opt.name: the category when it is not the tab on screen (the Schedule button of the Depreciation Entries)
    const money = v => Number(v || 0).toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    const ymd   = d => d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0') + '-' + String(d.getDate()).padStart(2, '0');
    const fmtDate = v => { const raw = String(v || '').split('T')[0]; if (!raw) return ''; const d = new Date(raw + 'T00:00:00'); return d.toLocaleDateString('en-US', { month: 'short' }) + '-' + d.toLocaleDateString('en-US', { year: '2-digit' }); };
    const qEnd  = new Date(year, q * 3, 0);                                              // the last day of the quarter
    const prior = q === 1 ? new Date(year - 1, 11, 31) : new Date(year, (q - 1) * 3, 0);   // the end of the previous quarter (Q1: December 31 of last year)
    const monthsTo = (acq, to) => acq >= to ? 0 : Math.max(0, (to.getFullYear() - acq.getFullYear()) * 12 + (to.getMonth() - acq.getMonth()) - (to.getDate() < acq.getDate() ? 1 : 0));
    const qEndLabel  = qEnd.toLocaleDateString('en-US', { month: 'numeric', year: 'numeric' });                       // 9-2026
    const priorLabel = prior.toLocaleDateString('en-US', { month: 'short', year: 'numeric' }).toUpperCase();            // DEC 2025
    const cut = ymd(qEnd);
    const name = opt.name || ipr_tabTitle;
    const subject = String(name || '').toUpperCase();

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
        body += `<tr class="qds-rc-row qds-noline"><td>${ipr_esc(rc)}</td>${'<td></td>'.repeat(16)}</tr>`;
        groups[rc].forEach((r, i) => {
            body += `<tr class="${i === groups[rc].length - 1 ? '' : 'qds-noline'}">
                <td class="qds-desc qds-indent-1">${i + 1}.&nbsp;${ipr_esc(r.description)}</td>
                <td style="text-align:center;white-space:nowrap;font-weight:700;font-style:italic;">${ipr_esc(fmtDate(r.acq))}</td>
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
        body += amtRow('Total ' + ipr_esc(rc), tot(groups[rc]), 'qds-total-row');
    });
    body += amtRow('TOTAL', tot(data), 'qds-grand-total-row');

    const sigIn = '<td><input type="text" class="rpt-sig-input rpt-sig-name" placeholder="Name"></td>';
    const html = `<div class="qds-wrap">
        <table class="qds-title-tbl"><tr><td>&nbsp;</td></tr></table>
        <div class="qds-title">DEPRECIATION SCHEDULE OF ${ipr_esc(subject)} &nbsp;- ${IPR_QTR_LABEL[q]} QUARTER ${year}</div>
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
                    <th colspan="2" rowspan="3">DEPRECIATION<br>${IPR_QTR_LABEL[q]} QTR ${year}</th>
                    <th colspan="4">As of ${ipr_esc(qEndLabel)}</th>
                </tr>
                <tr><th style="border-bottom:none;"></th><th style="border-bottom:none;">ACCUM.</th><th style="border-bottom:none;"></th><th style="border-bottom:none;">NET BOOK</th></tr>
                <tr>
                    <th style="font-weight:normal;">Yrs.</th><th style="font-weight:normal;">Mos.</th>
                    <th style="border-top:none;">VALUE</th>
                    <th style="font-weight:normal;">Used</th><th>As of ${ipr_esc(priorLabel)}</th>
                    <th></th><th>COST</th>
                    <th style="border-top:none;font-weight:normal;">Used</th><th style="border-top:none;">DEPRECIATION</th>
                    <th style="border-top:none;font-weight:normal;">Bal.</th><th style="border-top:none;">VALUE</th>
                </tr>
            </thead>
            <tbody>${body}</tbody>
        </table>
        ${withSig ? ipr_sigHtml() : ''}
    </div>`;
    return { html, name };
}
const IPR_QDS_CSS = `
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
function ipr_printQuarterly(win, rows, q, year, opt = {}) {
    const r = ipr_quarterlyBuild(rows, q, year, opt, true);
    if (r.empty) { win.close(); alert('No depreciating records for ' + r.name + ' in the ' + IPR_QTR_LABEL[q] + ' quarter ' + year + '.'); return; }
    const doc = win.document;
    doc.open();
    doc.write('<!DOCTYPE html><html><head><meta charset="utf-8"><title>Quarterly Depreciation Schedule — Print for Signature</title><style>' + IPR_QDS_CSS + '</style></head><body><div class="frp-print-toolbar no-print"><span class="frp-print-hint"><i>Fill in the signatory name and position below, then click Print. Leave blank if the signatories will hand-write on the printed copy.</i></span><button type="button" class="frp-print-btn" onclick="window.print()">Print</button><button type="button" class="frp-print-btn secondary" onclick="window.close()">Close</button></div>' + r.html + '</body></html>');
    doc.close();
}
/* the same schedule on the LEFT of the Create JEV window (an isolated frame; readable on screen) */
function ipr_quarterlySrcdoc(rows, q, year, opt) {
    const r = ipr_quarterlyBuild(rows, q, year, opt, false);
    if (r.empty) return '';
    return '<!DOCTYPE html><html><head><meta charset="utf-8"><style>' + IPR_QDS_CSS + ' body, .qds-tbl { font-size:8pt !important; } .qds-wrap { padding:6px 8px !important; } .qds-tbl { min-width:1900px; } .qds-tbl td, .qds-tbl th { overflow:visible !important; padding:4px 6px !important; } .qds-tbl th { font-size:8pt !important; } .qds-amt { font-size:8.5pt !important; } .qds-title { font-size:10pt !important; }</style></head><body>' + r.html + '</body></html>';
}

/* ── wiring ── */
(function () {
    const run = () => {
        ipr_$('ipr-refresh').addEventListener('click', () => { ipr_load(); });
        ipr_$('ipr-preview-report').addEventListener('click', () => ipr_sigAsk(ipr_previewReport));
        ipr_$('ipr-sig-ok').addEventListener('click', ipr_sigOk);
        ['ipr-sig-close', 'ipr-sig-cancel'].forEach(id => ipr_$(id).addEventListener('click', () => ipr_$('ipr-sig-overlay').classList.remove('open')));
        ipr_$('ipr-qtr-report').addEventListener('click', () => ipr_sigAsk(ipr_openQtr));
        ipr_$('ipr-create-jev').addEventListener('click', ipr_openJevQtr);
        ['ipr-dep-create-close', 'ipr-dep-create-cancel'].forEach(id => ipr_$(id).addEventListener('click', () => ipr_$('ipr-dep-create').classList.remove('open')));
        ipr_$('ipr-qtr-close').addEventListener('click', () => ipr_$('ipr-qtr-overlay').classList.remove('open'));
        ipr_$('ipr-qtr-picker').addEventListener('click', e => { const b = e.target.closest('.ipr-qtr-opt'); if (!b) return; if (ipr_qtrMode === 'jev') ipr_jevQuarter(Number(b.dataset.qtr)); else ipr_quarterlyReport(Number(b.dataset.qtr)); });
        const search = ipr_$('ipr-filter-search'), clear = ipr_$('ipr-search-clear');
        search.addEventListener('input', () => {
            clear.hidden = !search.value;
            clearTimeout(ipr_timer);
            ipr_timer = setTimeout(() => { ipr_page = 1; ipr_load(); }, 300);
        });
        clear.addEventListener('click', () => { search.value = ''; clear.hidden = true; ipr_page = 1; ipr_load(); });
        ['ipr-view-close', 'ipr-view-close2'].forEach(id => ipr_$(id).addEventListener('click', ipr_closeView));
        ipr_$('ipr-overlay').addEventListener('click', e => { if (e.target === ipr_$('ipr-overlay')) ipr_closeView(); });
        document.addEventListener('keydown', e => { if (e.key === 'Escape') ipr_closeView(); });
        ipr_fcBuild();
        ipr_loadFilterOptions();
        const q0 = new URLSearchParams(window.location.search).get('q');               // ?q= (from the Construction in Progress page): the project that was transferred
        if (q0) { search.value = q0; clear.hidden = false; }
        ipr_loadTabs();                                       // opens the first tab (or ?tab=), which loads the list
    };
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', run); else run();
})();
</script>
<?php
// Print JEV (the depreciation pro-forma) -> the shared print preview (prp_open + prp_jevFromProforma), as in the IAR module.
include_once __DIR__ . '/readone/print-preview-readone.php';
?>
