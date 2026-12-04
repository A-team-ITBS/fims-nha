<?php
namespace PHPMaker2024\FIMS;
@session_start();
$_mi_api = Config('API.FIMS_URL');
/*
 * merchandise-inventory-page.php — Merchandise Inventory (PHPMaker page MerchandiseInventoryPage, view views/MerchandiseInventoryPage.php).
 *
 * The infrastructure projects that were TRANSFERRED from Work-In-Process (Work-In-Process page → Actions → Transfer to MI/PED) to
 *   1-04-01-010-01 Completed Development for Sale - Land      (tab 1)
 *   1-04-01-010-02 Completed Development for Sale - Building  (tab 2)
 * A transfer sets the record's transfer_line and moves its category to the new account; this page lists the records by that category.
 * API: GET /infra-iar/merchandise-inventory (routes/infra_iar.php → InfraIarService::merchandiseInventory()),
 *      GET /infra-iar/mi-categories (the tabs), GET /infra-iar/mi-filter-options (Book of Accounts / Regional Office filters).
 * Everything about the project (office, project code / name) is read live from the RFA; Total Amount is the amount that was transferred;
 * Cost Per Sqm / Unit = Total Amount / Area in SQM / Units.
 */
?>

<link rel="stylesheet" href="/_shared/css/nha-fims.css?v=<?= @filemtime($_SERVER['DOCUMENT_ROOT'] . '/_shared/css/nha-fims.css') ?>" />

<style>
/* Actions dropdown (the same menu as the Work-In-Process page) */
.mi-menu { position:relative;display:inline-block; }
.mi-menu-trigger { display:inline-flex;align-items:center;gap:5px;padding:5px 10px;border-radius:6px;font-size:11px;font-weight:600;cursor:pointer;
    border:1px solid var(--afims-border, #E4ECF2);background:var(--afims-surface, #FFFFFF);color:var(--afims-text, #1A1B21);white-space:nowrap;font-family:'IBM Plex Sans',sans-serif; }
.mi-menu-trigger:hover { background:var(--afims-surface-subtle, #F4F7FA); }
.mi-menu-trigger svg { width:12px;height:12px;flex-shrink:0; }
.mi-menu-drop { display:none;position:fixed;min-width:190px;background:var(--afims-surface, #FFFFFF);border:1px solid var(--afims-border, #E4ECF2);border-radius:8px;box-shadow:0 8px 24px rgba(0,0,0,.12);z-index:9999;padding:4px 0; }
.mi-menu-drop.open { display:block; }
.mi-menu-item { display:flex;align-items:center;gap:8px;padding:8px 12px;font-size:12px;font-weight:500;color:var(--afims-text, #1A1B21);white-space:nowrap;cursor:pointer;
    border:none;background:none;width:100%;text-align:left;font-family:'IBM Plex Sans',sans-serif; }
.mi-menu-item:hover { background:var(--afims-surface-subtle, #F4F7FA);color:var(--afims-heading-fill, #000E3E); }
.mi-menu-item svg { width:13px;height:13px;flex-shrink:0;opacity:.7; }
html.afims-dark[data-bs-theme="dark"] .mi-menu-drop { background:var(--afims-surface, #1A1F38);border-color:var(--afims-border-strong, #4A5270);box-shadow:0 8px 24px rgba(0,0,0,.45); }
html.afims-dark[data-bs-theme="dark"] .mi-menu-item { color:var(--afims-text, #E4ECF2); }
html.afims-dark[data-bs-theme="dark"] .mi-menu-item:hover { color:#FFFFFF;background:var(--afims-primary-soft, #0F2456); }
html.afims-dark[data-bs-theme="dark"] .mi-menu-trigger { color:#FFFFFF;background:#3861BC;border-color:#3861BC; }
#mi-root .nha-tbl th { white-space:nowrap;line-height:1.3; }
#mi-root .nha-tbl td { vertical-align:top; }
#mi-root .nha-table-wrap .nha-tbl th { text-align:center !important; }   /* the list's column headers are centered (the cells keep their own alignment) */
#mi-root .mi-num { text-align:right;white-space:nowrap; }
/* Book / Region filter dropdowns (searchable; same look as the Work-In-Process page) */
.mi-fc { position:relative; min-width:230px; }
.mi-fc input { width:100%; box-sizing:border-box; padding-right:28px; }
.mi-fc-clear { position:absolute; right:6px; top:50%; transform:translateY(-50%); border:0; background:none; cursor:pointer; font-size:16px; line-height:1; color:var(--afims-text-secondary,#6b7280); padding:2px 4px; }
.mi-fc-list { display:none; position:absolute; z-index:60; top:calc(100% + 4px); left:0; min-width:100%; width:max-content; max-width:min(420px, 90vw); max-height:260px; overflow:auto;
              background:var(--afims-surface,#fff); border:1px solid var(--afims-border,#d1d5db); border-radius:8px; box-shadow:0 8px 24px rgba(0,0,0,.12); }
.mi-fc.open .mi-fc-list { display:block; }
.mi-fc-opt { padding:8px 12px; font-size:13px; cursor:pointer; white-space:normal; word-break:break-word; }
.mi-fc.mi-fc-right .mi-fc-list { left:auto; right:0; }   /* the last filter opens leftwards so its list stays on screen */
.mi-fc-opt:hover { background:var(--afims-surface-subtle,#F4F7FA); }
.mi-fc-opt.active { font-weight:600; color:var(--afims-primary,#1d4ed8); }
.mi-fc-empty { padding:8px 12px; font-size:13px; color:var(--afims-text-secondary,#6b7280); }
/* View window */
.mi-grid { display:grid;grid-template-columns:repeat(2, minmax(0, 1fr));gap:12px 24px; }
.mi-k { font-size:11px;font-weight:600;text-transform:uppercase;letter-spacing:.04em;color:var(--afims-text-muted, #62657E); }
.mi-v { font-size:13px;color:var(--afims-text, #1A1B21);margin-top:2px;word-break:break-word; }
.mi-card { border:1px solid var(--afims-border, #E4ECF2);border-radius:10px;padding:14px 16px;margin-bottom:14px; }
.mi-card h4 { margin:0 0 10px;font-size:13px;font-weight:700;color:var(--afims-heading-fill, #000E3E); }
.mi-lc-name { border:1px solid var(--afims-text, #1A1B21);border-bottom:0;padding:14px 14px 30px;font-size:16px;font-weight:700; }
.mi-lc-tbl { width:100%;border-collapse:collapse;font-size:13px; }
.mi-lc-tbl th, .mi-lc-tbl td { border:1px solid var(--afims-text, #1A1B21);padding:6px 10px; }
.mi-lc-tbl th { text-align:center;font-weight:700; }
.mi-lc-tot td { font-weight:700; }
html.afims-dark[data-bs-theme="dark"] .mi-card h4 { color:#FFFFFF; }
/* the pro-forma card: same look as the IAR module's Pro-forma JEV (Book, Particulars, account table, total, Print JEV / Submit) */
.mi-pf-title { font-size:11px; font-weight:600; text-transform:uppercase; letter-spacing:.04em; color:var(--afims-text-muted, #62657E); margin:0 0 14px; }
.mi-pf-lbl { display:block; margin:0 0 6px; font-size:12px; font-weight:700; text-transform:uppercase; letter-spacing:.04em; color:var(--afims-text, #1A1B21); }
.mi-pf-lbl .req { color:#DC3545; } .mi-pf-lbl .opt { font-weight:400; text-transform:none; letter-spacing:0; color:var(--afims-text-muted, #62657E); }
.mi-pf-input { width:100%; box-sizing:border-box; padding:9px 12px; font-size:14px; font-family:inherit; color:var(--afims-text, #1A1B21);
    background:var(--afims-surface, #fff); border:1px solid var(--afims-border, #E4ECF2); border-radius:8px; }
.mi-pf-input:focus { outline:none; border-color:var(--afims-primary, #0035A9); }
.mi-pf-input[readonly], .mi-pf-input:disabled { background:var(--afims-surface-subtle, #F4F7FA); color:var(--afims-text-secondary, #5B5E73); }
.mi-pf-field { margin-bottom:16px; }
.mi-pf-tbl { border:1px solid var(--afims-border, #E4ECF2); border-radius:10px; overflow:visible; }
.mi-pf-row { display:grid; grid-template-columns:minmax(0, 1fr) 190px 190px; align-items:center; border-top:1px solid var(--afims-border, #E4ECF2); }
.mi-pf-row:first-child { border-top:0; }
.mi-pf-row > div { padding:10px 12px; min-width:0; }
.mi-pf-head { background:var(--afims-surface-subtle, #F4F7FA); font-size:12px; font-weight:600; color:var(--afims-text-secondary, #5B5E73); border-radius:10px 10px 0 0; }
.mi-pf-head > div:nth-child(n+2) { text-align:center; }
.mi-pf-money { display:flex; align-items:center; gap:8px; } .mi-pf-money span { color:var(--afims-text-secondary, #5B5E73); }
.mi-pf-money .mi-pf-input { text-align:right; }
.mi-pf-total { background:var(--afims-surface-subtle, #F4F7FA); font-weight:700; border-radius:0 0 10px 10px; }
.mi-pf-total .lbl { text-align:right; font-size:12px; text-transform:uppercase; letter-spacing:.04em; }
.mi-pf-total .mi-pf-money { justify-content:space-between; }
.mi-pf-actions { display:flex; justify-content:flex-end; margin-top:14px; }
.mi-pf-btn { height:38px; padding:0 24px; border-radius:8px; border:1px solid var(--afims-heading-fill, #000E3E); background:var(--afims-heading-fill, #000E3E);
    color:var(--afims-pure-white, #FFFFFF); font-size:13px; font-weight:600; font-family:'IBM Plex Sans',sans-serif; cursor:pointer; }
.mi-ef-err.mi-pf-ok { background:#E7F6EC; color:#166534; border:1px solid #BBE5C8; }
.mi-pf-btn:hover:not(:disabled) { opacity:.9; } .mi-pf-btn:disabled { opacity:.5; cursor:not-allowed; }
#mi-dep-create-print { height:38px; padding:0 16px; font-size:13px; }
@media (max-width:900px) { .mi-pf-row { grid-template-columns:minmax(0, 1fr) 1fr 1fr; } }
.mi-ef-err { display:none;margin-top:12px;padding:9px 12px;border-radius:8px;background:#FEE2E2;color:#991B1B;font-size:12px;font-weight:600; }
.mi-sr-combo { position:relative; }
.mi-sr-list { display:none; position:absolute; z-index:80; top:calc(100% + 4px); left:0; min-width:100%; width:max-content; max-width:min(560px, 90vw); max-height:240px; overflow:auto; background:var(--afims-surface, #fff); border:1px solid var(--afims-border, #d1d5db); border-radius:8px; box-shadow:0 8px 24px rgba(0,0,0,.14); }
.mi-sr-combo.open .mi-sr-list { display:block; }
.mi-sr-opt { padding:8px 12px; font-size:13px; cursor:pointer; white-space:normal; word-break:break-word; }
.mi-sr-opt:hover, .mi-sr-opt.active { background:var(--afims-surface-subtle, #F4F7FA); }
.mi-sr-empty { padding:8px 12px; font-size:13px; color:var(--afims-text-secondary, #6b7280); }
.mi-sr-del { border:0; background:none; cursor:pointer; color:#B42318; font-size:18px; line-height:1; padding:0 4px; }
.mi-sr-sum { font-size:13px; color:var(--afims-text-secondary, #5B5E73); margin:0 0 14px; line-height:1.6; }
#mi-sr-overlay .nha-modal { max-width:min(1100px, 96vw); }

@media (max-width:760px) { .mi-grid { grid-template-columns:minmax(0, 1fr); } }
</style>

<div id="mi-root" class="nha-root">

    <!-- ── HEADER ─────────────────────────────────────────── -->
    <div class="app-page-header no-print">
        <div class="app-page-header-icon">
            <svg width="22" height="22" fill="none" viewBox="0 0 24 24" stroke="#fff" stroke-width="1.8">
                <path stroke-linecap="round" stroke-linejoin="round" d="M20 7l-8-4-8 4m16 0l-8 4m8-4v10l-8 4m0-10L4 7m8 4v10M4 7v10l8 4"/>
            </svg>
        </div>
        <div>
            <h1 class="app-page-title">Merchandise Inventory</h1>
            <p class="app-page-subtitle">Infrastructure projects transferred from Work-In-Process to Completed Development for Sale, with their area and cost per unit.</p>
        </div>
        <div class="app-page-header-actions">
            <button id="mi-refresh" type="button" class="nha-btn-hdr" title="Refresh">
                <svg width="13" height="13" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/></svg>
                Refresh
            </button>
        </div>
    </div>

    <!-- ── TABS: Completed Development for Sale - Land / Building (account titles only) ── -->
    <div class="nha-tabs no-print" id="mi-tabs"></div>

    <!-- ── FILTERS ────────────────────────────────────────── -->
    <div class="nha-filters no-print" id="mi-main-filters">
        <div class="nha-filter-row">
            <div class="nha-filter-group nha-filter-group-search">
                <label class="nha-filter-label">Search</label>
                <div class="nha-filter-search-wrap">
                    <svg class="nha-filter-search-icon" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/>
                    </svg>
                    <input type="text" id="mi-filter-search" class="nha-filter-input" placeholder="Search project code, project name, location, contractor, book…">
                    <button class="nha-filter-clear-btn" id="mi-search-clear" hidden type="button">×</button>
                </div>
            </div>
            <!-- searchable dropdowns (built by mi_fcBuild(); the choices come from GET /infra-iar/mi-filter-options) -->
            <div class="nha-filter-group">
                <label class="nha-filter-label">Book of Accounts</label>
                <div class="mi-fc" id="mi-fc-book" data-all="All books"></div>
            </div>
            <div class="nha-filter-group">
                <label class="nha-filter-label">Regional Office/District Office</label>
                <div class="mi-fc mi-fc-right" id="mi-fc-region" data-all="All offices"></div>
            </div>
        </div>
    </div>

    <!-- ── TABLE ──────────────────────────────────────────── -->
    <div class="nha-table-wrap" id="mi-main-table">
        <div class="nha-tbl-scroll">
            <table class="nha-tbl">
                <thead>
                    <tr>
                        <th>BOOK OF <br> ACCOUNTS</th>
                        <th>REGIONAL OFFICE/DISTRICT <br> OFFICE</th>
                        <th>PROJECT <br> CODE</th>
                        <th>PROJECT <br> NAME</th>
                        <th style="text-align:right;">AREA / <br> UNITS</th>
                        <th style="text-align:right;">TOTAL <br> AMOUNT</th>
                        <th style="text-align:right;">COST PER <br> SQM / UNIT</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody id="mi-tbody">
                    <tr><td colspan="8"><div class="nha-loader"><div class="nha-spinner-sm"></div> Loading…</div></td></tr>
                </tbody>
            </table>
        </div>
        <div class="nha-pag-wrap">
            <span class="nha-pag-info">Showing <strong><span id="mi-from">0</span>–<span id="mi-to">0</span></strong> of <strong><span id="mi-total">0</span></strong></span>
            <div id="mi-pagination" class="nha-pag-btns"></div>
        </div>
    </div>

    <!-- ── SALES REGISTER TAB (GET /libis-sales/register): the sales of LIBIS, one project at a time ── -->
    <!-- ── SALES ADJUSTMENT (LIBIS): cancellations, price changes and area increases / decreases of one project ── -->
    <div id="mi-adj-pane" style="display:none;">
        <div class="nha-filters no-print">
            <div class="nha-filter-row">
                <div class="nha-filter-group" style="flex:1.2;min-width:300px;">
                    <label class="nha-filter-label" for="mi-adj-project">Project Code</label>
                    <div class="mi-fc" id="mi-adj-project-fc" style="min-width:320px;"><input type="text" id="mi-adj-project" class="nha-filter-input" autocomplete="off" placeholder="All projects — or search / enter a project code"><div class="mi-fc-list"></div></div>
                </div>
                <div class="nha-filter-group">
                    <label class="nha-filter-label" for="mi-adj-type-text">Adjustment Type</label>
                    <div class="mi-fc" id="mi-adj-type-fc"><input type="text" id="mi-adj-type-text" class="nha-filter-input" autocomplete="off" placeholder="Search the adjustment type"><input type="hidden" id="mi-adj-type" value="CANCELLATION"><div class="mi-fc-list"></div></div>
                </div>
                <div class="nha-filter-group nha-filter-group-search">
                    <label class="nha-filter-label">Search</label>
                    <div class="nha-filter-search-wrap">
                        <svg class="nha-filter-search-icon" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>
                        <input type="text" id="mi-adj-search" class="nha-filter-input" placeholder="Search common code, awardee, reference no.">
                    </div>
                </div>
            </div>
        </div>
        <div class="nha-summary no-print" id="mi-adj-cards" style="grid-template-columns:repeat(5, minmax(0, 1fr));display:none;">
            <div class="nha-sc nha-sc-navy"><div class="nha-sc-top"><div><div class="nha-sc-label">Adjustments</div><div class="nha-sc-val" id="mi-adj-k-all">—</div></div></div><p class="nha-kpi-sub">Reported by LIBIS</p></div>
            <div class="nha-sc nha-sc-amber"><div class="nha-sc-top"><div><div class="nha-sc-label">Cancellations</div><div class="nha-sc-val" id="mi-adj-k-can">—</div></div></div><p class="nha-kpi-sub">Cancelled awards</p></div>
            <div class="nha-sc nha-sc-green"><div class="nha-sc-top"><div><div class="nha-sc-label">Area Changes</div><div class="nha-sc-val" id="mi-adj-k-area">—</div></div></div><p class="nha-kpi-sub">Increase · decrease</p></div>
            <div class="nha-sc nha-sc-navy"><div class="nha-sc-top"><div><div class="nha-sc-label">Price Changes</div><div class="nha-sc-val" id="mi-adj-k-price">—</div></div></div><p class="nha-kpi-sub">Increase · decrease</p></div>
            <div class="nha-sc nha-sc-teal"><div class="nha-sc-top"><div><div class="nha-sc-label">Amount Delta</div><div class="nha-sc-val" id="mi-adj-k-delta">—</div></div></div><p class="nha-kpi-sub">Of the listed adjustments</p></div>
        </div>
        <div class="nha-table-wrap">
            <div class="nha-tbl-scroll">
                <table class="nha-tbl">
                    <thead id="mi-adj-thead"><tr>
                        <th>PROJECT CODE</th><th>PROJECT NAME</th><th>DATE</th><th>COM. CODE</th><th>AWARDEE</th><th>LOT</th><th>TYPE</th><th style="text-align:right;">OLD VALUE</th><th style="text-align:right;">NEW VALUE</th><th style="text-align:right;">AMOUNT DELTA</th><th>REFERENCE NO.</th><th>REMARKS</th><th>SELECT <br> <input type="checkbox" id="mi-adj-all" title="Select / clear the cancellations of this page"></th>
                    </tr></thead>
                    <tbody id="mi-adj-tbody"><tr><td colspan="10"><div class="nha-empty nha-empty-sm"><span class="nha-empty-title">Enter the project code to load its Sales Adjustments from LIBIS.</span></div></td></tr></tbody>
                </table>
            </div>
            <div class="nha-pag-wrap">
                <span class="nha-pag-info">Showing <strong><span id="mi-adj-from">0</span>–<span id="mi-adj-to">0</span></strong> of <strong><span id="mi-adj-total">0</span></strong></span>
                <div id="mi-adj-pagination" class="nha-pag-btns"></div>
            </div>
            <div class="no-print" style="display:flex;align-items:center;justify-content:flex-end;gap:14px;flex-wrap:wrap;padding:12px 16px;border-top:1px solid var(--afims-border, #E4ECF2);">
                <div id="mi-adj-msg" style="font-size:13px;color:var(--afims-text-secondary, #5B5E73);">Tick the cancellations of ONE project (or click a row), then record them.</div>
                <button type="button" id="mi-adj-record" class="nha-btn nha-btn-primary" disabled>Record selected cancellations</button>
            </div>
        </div>
    </div>
    <div id="mi-sales-pane" style="display:none;">
        <div class="nha-filters no-print">
            <div class="nha-filter-row">
                <div class="nha-filter-group" style="flex:1.2;min-width:300px;">
                    <label class="nha-filter-label" for="mi-sales-project">Project Code <span style="color:#DC2626;">*</span></label>
                    <input type="text" id="mi-sales-project" class="nha-filter-input" list="mi-sales-projects" autocomplete="off" placeholder="Enter the project code (the LIBIS project code)">
                    <datalist id="mi-sales-projects"></datalist>
                </div>
                <div class="nha-filter-group nha-filter-group-search">
                    <label class="nha-filter-label">Search</label>
                    <div class="nha-filter-search-wrap">
                        <svg class="nha-filter-search-icon" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>
                        <input type="text" id="mi-sales-search" class="nha-filter-input" placeholder="Search common code, SR number (after the project code)" disabled>
                    </div>
                </div>
            </div>
        </div>
        <div class="nha-summary no-print" id="mi-sales-cards" style="grid-template-columns:repeat(4, minmax(0, 1fr));display:none;">
            <div class="nha-sc nha-sc-navy"><div class="nha-sc-top"><div><div class="nha-sc-label">Lots Sold</div><div class="nha-sc-val" id="mi-sales-k-lots">—</div></div></div><p class="nha-kpi-sub">Awarded lots of the project</p></div>
            <div class="nha-sc nha-sc-amber"><div class="nha-sc-top"><div><div class="nha-sc-label">Accounts</div><div class="nha-sc-val" id="mi-sales-k-acct">—</div></div></div><p class="nha-kpi-sub">Beneficiaries (awardees)</p></div>
            <div class="nha-sc nha-sc-green"><div class="nha-sc-top"><div><div class="nha-sc-label">Area</div><div class="nha-sc-val" id="mi-sales-k-area">—</div></div></div><p class="nha-kpi-sub">sq.m. awarded</p></div>
            <div class="nha-sc nha-sc-teal"><div class="nha-sc-top"><div><div class="nha-sc-label">Total Selling Price</div><div class="nha-sc-val" id="mi-sales-k-price">—</div></div></div><p class="nha-kpi-sub">Sales register total</p></div>
        </div>
        <div class="nha-table-wrap">
            <div class="nha-tbl-scroll">
                <table class="nha-tbl">
                    <thead><tr>
                        <th>COM. CODE</th><th>LNAME</th><th>FNAME</th><th>MNAME</th><th>NO. OF <br> ACCTS</th><th style="text-align:right;">AREA</th><th style="text-align:right;">PRC. SQM</th><th style="text-align:right;">TSP</th>
                        <th>SR NUMBER</th><th>SR DATE</th><th>REMARKS</th><th>SELECT <br> <input type="checkbox" id="mi-sales-all" title="Select / clear the rows of this page"></th>
                    </tr></thead>
                    <tbody id="mi-sales-tbody"><tr><td colspan="12"><div class="nha-empty nha-empty-sm"><span class="nha-empty-title">Enter the project code to load its Sales Register from LIBIS.</span></div></td></tr></tbody>
                </table>
            </div>
            <div class="nha-pag-wrap">
                <span class="nha-pag-info">Showing <strong><span id="mi-sales-from">0</span>–<span id="mi-sales-to">0</span></strong> of <strong><span id="mi-sales-total">0</span></strong> <strong id="mi-sales-sel" style="margin-left:12px;color:var(--afims-primary, #0035A9);"></strong></span>
                <div id="mi-sales-pagination" class="nha-pag-btns"></div>
            </div>
            <div class="no-print" style="display:flex;align-items:center;justify-content:flex-end;gap:14px;flex-wrap:wrap;padding:12px 16px;border-top:1px solid var(--afims-border, #E4ECF2);">
                <div id="mi-sales-msg" style="font-size:13px;color:var(--afims-text-secondary, #5B5E73);">Choose a project: its awards that are ready for take-up are selected. Tick or untick (or click a row), then record them.</div>
                <button type="button" id="mi-sales-record" class="nha-btn nha-btn-primary" disabled>Record selected awards to Sales Register</button>
            </div>
        </div>
    </div>
    <!-- ── EDIT WINDOW (POST /infra-iar/reference-save): the Project Code (the reference number of the MOA) ── -->
    <div class="nha-overlay" id="mi-edit-overlay">
        <div class="nha-modal" style="max-width:460px;">
            <div class="nha-modal-hdr">
                <h3 id="mi-edit-title">Edit Project Code</h3>
                <button type="button" class="nha-modal-close" id="mi-edit-close" aria-label="Close">&times;</button>
            </div>
            <div class="nha-modal-body">
                <div class="mi-k" id="mi-edit-proj" style="text-transform:none;letter-spacing:0;margin-bottom:12px;font-size:13px;"></div>
                <label class="nha-filter-label" for="mi-edit-code">Project Code <span style="color:#DC2626;">*</span></label>
                <input type="text" id="mi-edit-code" class="nha-filter-input" maxlength="100" autocomplete="off" placeholder="The reference number of the MOA (the LIBIS project code)" style="width:100%;box-sizing:border-box;">
                <div id="mi-edit-err" style="display:none;margin-top:10px;padding:8px 12px;border-radius:8px;background:#FEE2E2;color:#991B1B;font-size:12px;font-weight:600;"></div>
            </div>
            <div class="nha-modal-foot">
                <button type="button" class="nha-btn nha-btn-ghost" id="mi-edit-cancel">Cancel</button>
                <button type="button" class="nha-btn nha-btn-primary" id="mi-edit-save">Save</button>
            </div>
        </div>
    </div>
    <!-- ── RECORD SELECTED AWARDS TO SALES REGISTER: the pro-forma JEV (POST /libis-sales/proforma, /libis-sales/record) ── -->
    <div class="nha-overlay" id="mi-sr-overlay">
        <div class="nha-modal u-modal-lg">
            <div class="nha-modal-hdr">
                <h3>Record Awards to Sales Register — Pro-forma JEV</h3>
                <button type="button" class="nha-modal-close" id="mi-sr-close" aria-label="Close">&times;</button>
            </div>
            <div class="nha-modal-body" id="mi-sr-body"></div>
            <div class="nha-modal-foot">
                <button type="button" class="nha-btn nha-btn-ghost" id="mi-sr-cancel">Close</button>
            </div>
        </div>
    </div>
    <!-- ── SALES ADJUSTMENT → RECORD CANCELLATIONS: pro-forma JEV (POST /libis-sales/cancel-proforma, /cancel-record) ── -->
    <div class="nha-overlay" id="mi-cx-overlay">
        <div class="nha-modal u-modal-lg">
            <div class="nha-modal-hdr">
                <h3>Record Cancellations — Pro-forma JEV</h3>
                <button type="button" class="nha-modal-close" id="mi-cx-close" aria-label="Close">&times;</button>
            </div>
            <div class="nha-modal-body" id="mi-cx-body"></div>
            <div class="nha-modal-foot">
                <button type="button" class="nha-btn nha-btn-ghost" id="mi-cx-cancel">Close</button>
            </div>
        </div>
    </div>
    <!-- ── LEDGER CARD (GET /infra-iar/ledger-card): the project as transferred, the dispositions (awards recorded to the Sales Register) and the balance ── -->
    <div class="nha-overlay" id="mi-lc-overlay">
        <div class="nha-modal u-modal-lg" style="max-width:min(1250px, 96vw);">
            <div class="nha-modal-hdr">
                <h3 id="mi-lc-title">Ledger Card</h3>
                <button type="button" class="nha-modal-close" id="mi-lc-close" aria-label="Close">&times;</button>
            </div>
            <div class="nha-modal-body" id="mi-lc-body"></div>
            <div class="nha-modal-foot">
                <button type="button" class="nha-btn nha-btn-ghost" id="mi-lc-close2">Close</button>
                <button type="button" class="nha-btn nha-btn-primary" id="mi-lc-print" disabled>Print</button>
            </div>
        </div>
    </div>
    <!-- ── VIEW WINDOW ────────────────────────────────────── -->
    <div class="nha-overlay" id="mi-overlay">
        <div class="nha-modal u-modal-lg">
            <div class="nha-modal-hdr">
                <h3 id="mi-view-title">Merchandise Inventory</h3>
                <button type="button" class="nha-modal-close" id="mi-view-close" aria-label="Close">&times;</button>
            </div>
            <div class="nha-modal-body" id="mi-view-body"></div>
            <div class="nha-modal-foot">
                <button type="button" class="nha-btn nha-btn-ghost" id="mi-view-close2">Close</button>
            </div>
        </div>
    </div>

</div><!-- /#mi-root -->

<script>
/* ══════════════════════════════════════════════════════════════
   MERCHANDISE INVENTORY   prefix: mi_   (GET /infra-iar/merchandise-inventory)
═══════════════════════════════════════════════════════════════ */
const MI_API = '<?php echo $_mi_api; ?>' + '/infra-iar';
const MI_PAGE_SIZE = 10;
let mi_page = 1, mi_rows = [], mi_timer = null;
let mi_tab = '', mi_tabTitle = '';        // the active tab: 1-04-01-010-01 | 1-04-01-010-02 and its title
let mi_autoView = new URLSearchParams(window.location.search).get('open') || '';   // ?open= (from the Work-In-Process page; not ?view=, which the framework itself reads as a template name): open this project's View window once the list is loaded

const mi_$ = id => document.getElementById(id);
function mi_authHeaders(extra = {}) {
    const t = window.ew && window.ew.API_JWT_TOKEN;
    return t ? { ...extra, 'X-Authorization': 'Bearer ' + t } : extra;
}
function mi_esc(v) { return String(v ?? '').replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;'); }
const mi_dash  = v => (v === null || v === undefined || v === '') ? '—' : mi_esc(v);
const mi_money = v => Number(v || 0).toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
const mi_orDash = v => (v === null || v === undefined || v === '') ? '—' : mi_money(v);

/* ── Filters: Book of Accounts and Regional Office/District Office — searchable dropdowns ── */
const MI_FC = { 'mi-fc-book': { param: 'book_id', key: 'books' }, 'mi-fc-region': { param: 'rc_id', key: 'regions' } };
const mi_fcSel  = { book_id: '', rc_id: '' };                // the chosen value of each filter ('' = all)
let   mi_fcData = { books: [], regions: [] };                // [{value, label}] from GET /infra-iar/mi-filter-options
function mi_fcBuild() {
    Object.entries(MI_FC).forEach(([id, cfg]) => {
        const wrap = mi_$(id);
        if (!wrap) return;
        wrap.innerHTML = '<input type="text" class="nha-filter-input" autocomplete="off" placeholder="' + mi_esc(wrap.dataset.all) + '">'
            + '<button type="button" class="mi-fc-clear" hidden title="Clear">×</button><div class="mi-fc-list"></div>';
        const input = wrap.querySelector('input'), list = wrap.querySelector('.mi-fc-list'), clear = wrap.querySelector('.mi-fc-clear');
        let shown = [];
        const labelOf = v => (mi_fcData[cfg.key].find(o => String(o.value) === String(v)) || {}).label || '';
        const sync = () => { input.value = labelOf(mi_fcSel[cfg.param]); clear.hidden = !mi_fcSel[cfg.param]; };
        const render = () => {
            const q = input.dataset.typing === '1' ? input.value.trim().toLowerCase() : '';     // the shown label is not a search
            shown = mi_fcData[cfg.key].filter(o => !q || String(o.label).toLowerCase().includes(q));
            list.innerHTML = '<div class="mi-fc-opt" data-i="-1">' + mi_esc(wrap.dataset.all) + '</div>'
                + (shown.length ? shown.map((o, i) => '<div class="mi-fc-opt' + (String(o.value) === String(mi_fcSel[cfg.param]) ? ' active' : '') + '" data-i="' + i + '">' + mi_esc(o.label) + '</div>').join('')
                                : '<div class="mi-fc-empty">No match</div>');
        };
        const choose = v => {
            mi_fcSel[cfg.param] = v;
            input.dataset.typing = '0'; wrap.classList.remove('open'); sync();
            mi_page = 1; mi_load();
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
            const opt = e.target.closest('.mi-fc-opt');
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
async function mi_loadFilterOptions() {
    try {
        const res  = await fetch(`${MI_API}/mi-filter-options`, { credentials: 'same-origin', headers: mi_authHeaders() });
        const json = await res.json();
        if (json.success) {
            mi_fcData = { books: json.data.books || [], regions: json.data.regions || [] };
            Object.keys(MI_FC).forEach(id => mi_$(id)?._sync?.());
        }
    } catch (e) { /* the filters just stay empty */ }
}

/* ── Sales Register tab: the sales of LIBIS (GET /libis-sales/register), one project at a time — the project's Project Code (= its LIBIS project code) ── */
const MI_SALES = 'SALES', MI_ADJ = 'ADJUSTMENT', MI_LIBIS = MI_API.replace(/\/infra-iar$/, '') + '/libis-sales';
let mi_projList = [];   // the Merchandise Inventory projects [{ project_code, project_name }] of the project dropdowns
let mi_salesPage = 1, mi_salesProjectsLoaded = false, mi_salesSeq = 0, mi_salesAuto = false;   // mi_salesAuto: a project was just chosen → select its ready lots
/* REMARKS: an award with its area, price per sqm or total selling price missing is a "Loss"; otherwise it is "Ready for take-up" */
const mi_salesMissing = v => v === null || v === undefined || v === '' || !(Number(v) > 0);
const mi_salesIsLoss = r => mi_salesMissing(r.area_sqm) || mi_salesMissing(r.price_per_sqm) || mi_salesMissing(r.total_selling_price);
const mi_salesRemark = r => mi_salesIsLoss(r)
    ? '<span style="display:inline-block;padding:2px 9px;border-radius:999px;font-size:11px;font-weight:700;background:#FEE2E2;color:#991B1B;" title="The area, the price per sqm or the total selling price is missing">Loss</span>'
    : '<span style="display:inline-block;padding:2px 9px;border-radius:999px;font-size:11px;font-weight:700;background:#DCF1E3;color:#166534;">Ready for take-up</span>';
let mi_salesCap = null;                                  // { name, area, recorded, remaining } of the project: the awards cannot go past what is left
const mi_salesAreas = new Map();                        // common code → its area (every lot of the project, not only the page on screen)
const mi_salesSel = new Map();                          // common code → its LIBIS project code                          // the SELECTED lots (common codes) — kept while paging, like the old Sales Register preview
function mi_salesSyncSel() {
    const boxes = [...document.querySelectorAll('#mi-sales-tbody .mi-sales-chk')], all = mi_$('mi-sales-all');
    if (all) { all.checked = boxes.length > 0 && boxes.every(b => b.checked); all.indeterminate = boxes.some(b => b.checked) && !all.checked; }
    mi_$('mi-sales-sel').textContent = mi_salesSel.size ? mi_salesSel.size + ' selected' : '';
    mi_$('mi-sales-record').disabled = mi_salesSel.size === 0;
}
const mi_money2 = v => (v === null || v === undefined || v === '') ? '—' : mi_money(v);
async function mi_salesLoadProjects() {
    if (mi_salesProjectsLoaded) return;
    mi_salesProjectsLoaded = true;
    try {
        const res  = await fetch(`${MI_LIBIS}/projects`, { credentials: 'same-origin', cache: 'no-store', headers: mi_authHeaders() });
        const json = await res.json();
        if (json.success) mi_projList = json.data || [];
        if (json.success) mi_$('mi-sales-projects').innerHTML = (json.data || []).map(p => `<option value="${mi_esc(p.project_code)}">${mi_esc(p.project_name)}</option>`).join('');
    } catch (e) { /* the code can still be typed */ }
}
async function mi_salesLoad() {
    const code = mi_$('mi-sales-project').value.trim(), tbody = mi_$('mi-sales-tbody'), mine = ++mi_salesSeq;
    mi_$('mi-sales-cards').style.display = 'none';
    mi_$('mi-sales-search').disabled = code === '';           // the search comes after the project code
    if (code === '') {                                       // nothing of LIBIS is shown until the project code is entered
        tbody.innerHTML = '<tr><td colspan="12"><div class="nha-empty nha-empty-sm"><span class="nha-empty-title">Enter the project code to load its Sales Register from LIBIS.</span></div></td></tr>';
        mi_salesPagination({});
        mi_salesSyncSel();
        return;
    }
    tbody.innerHTML = '<tr><td colspan="12"><div class="nha-loader"><div class="nha-spinner-sm"></div> Loading from LIBIS…</div></td></tr>';
    try {
        const params = new URLSearchParams({ project_code: code, search: mi_$('mi-sales-search').value || '', page: mi_salesPage, limit: MI_PAGE_SIZE * 2 });
        const res  = await fetch(`${MI_LIBIS}/register?${params}`, { credentials: 'same-origin', headers: mi_authHeaders() });
        const json = await res.json();
        if (mine !== mi_salesSeq) return;                    // a newer request replaced this one
        if (!json.success) throw new Error(json.message || 'Failed to load the Sales Register.');
        const rows = json.data || [], t = json.totals || {};
        mi_salesCap = json.capacity || null;
        mi_salesAreas.clear();
        Object.entries(json.lot_areas || {}).forEach(([k, v]) => mi_salesAreas.set(String(k), Number(v) || 0));
        if (mi_salesAuto && code) {                          // a project was chosen: every lot of it that is READY for take-up (and not recorded) is selected, on every page
            mi_salesAuto = false;
            mi_salesSel.clear();
            (json.ready_codes || []).forEach(c => mi_salesSel.set(String(c), code));
            mi_$('mi-sales-msg').style.color = ''; mi_$('mi-sales-msg').textContent = mi_salesSel.size + ' award' + (mi_salesSel.size === 1 ? '' : 's') + ' ready for take-up selected. Tick or untick, then record.';
        }
        const byProject = code !== '';                          // a project: its awarded lots grouped by lot; none: LIBIS's own pages (one row per beneficiary, every project)
        tbody.innerHTML = rows.length ? rows.map(r => {
            return `<tr class="${r.recorded ? 'mi-sales-done' : 'mi-sales-row'}" style="${r.recorded ? 'opacity:.75;' : 'cursor:pointer;'}">
                <td style="white-space:nowrap;"><strong>${mi_dash(r.common_code)}</strong>${r.recorded ? '<div class="mi-k" style="text-transform:none;letter-spacing:0;color:#166534;">Recorded</div>' : ''}</td>
                <td>${mi_dash(r.last_name)}</td>
                <td>${mi_dash(r.first_name)}</td>
                <td>${mi_dash(r.middle_name)}</td>
                <td style="text-align:center;">${mi_dash(r.no_of_accounts)}</td>
                <td class="mi-num">${mi_money2(r.area_sqm)}</td>
                <td class="mi-num">${mi_money2(r.price_per_sqm)}</td>
                <td class="mi-num"><strong>${mi_money2(r.total_selling_price)}</strong></td>
                <td style="white-space:nowrap;">${mi_dash(r.sales_report_no)}</td>
                <td style="white-space:nowrap;">${mi_dash(String(r.sales_register_date || '').split('T')[0])}</td>
                <td style="white-space:nowrap;">${mi_salesRemark(r)}</td>
                <td style="text-align:center;"><input type="checkbox" class="mi-sales-chk" data-code="${mi_esc(r.common_code)}" data-project="${mi_esc(r.project_code || '')}"${r.recorded ? ' disabled' : (mi_salesSel.has(String(r.common_code)) ? ' checked' : '')}></td></tr>`;
        }).join('') : '<tr><td colspan="12"><div class="nha-empty nha-empty-sm"><span class="nha-empty-title">' + (byProject ? 'No awarded lots found in LIBIS for project “' + mi_esc(code) + '”. The project\'s Project Code must be its LIBIS project code.' : 'LIBIS returned no sales.') + '</span></div></td></tr>';
        if (json.totals) {                                     // the cards: only for a chosen project
            mi_$('mi-sales-k-lots').textContent  = (t.lots || 0).toLocaleString('en-PH');
            mi_$('mi-sales-k-acct').textContent  = (t.accounts || 0).toLocaleString('en-PH');
            mi_$('mi-sales-k-area').textContent  = mi_money(t.area_sqm) + ' sq.m.';
            mi_$('mi-sales-k-price').textContent = '₱' + mi_money(t.total_selling_price);
            mi_$('mi-sales-cards').style.display = 'grid';
        }
        mi_salesPagination(json.pagination || {});
        mi_salesSyncSel();
    } catch (e) {
        if (mine !== mi_salesSeq) return;
        tbody.innerHTML = `<tr><td colspan="12"><div class="nha-empty nha-empty-sm"><span class="nha-empty-title">${mi_esc(e.message)}</span></div></td></tr>`;
        mi_salesPagination({});
    }
}
function mi_salesPagination(p) {
    const { current_page = 1, last_page = 1, total = 0, per_page = MI_PAGE_SIZE * 2 } = p;
    mi_$('mi-sales-from').textContent  = total > 0 ? (current_page - 1) * per_page + 1 : 0;
    mi_$('mi-sales-to').textContent    = total > 0 ? Math.min(current_page * per_page, total) : 0;
    mi_$('mi-sales-total').textContent = total;
    const box = mi_$('mi-sales-pagination');
    if (last_page <= 1) { box.innerHTML = ''; return; }
    const pages = [];
    for (let i = Math.max(1, current_page - 2); i <= Math.min(last_page, current_page + 2); i++) pages.push(`<button class="nha-pag-btn${i === current_page ? ' active' : ''}" onclick="mi_salesGo(${i})">${i}</button>`);
    box.innerHTML = `<button class="nha-pag-btn${current_page === 1 ? ' disabled' : ''}" onclick="mi_salesGo(${current_page - 1})">‹</button>` + pages.join('') + `<button class="nha-pag-btn${current_page === last_page ? ' disabled' : ''}" onclick="mi_salesGo(${current_page + 1})">›</button>`;
}
/* a searchable dropdown over an input (the look of the Book / Office filters): cfg { options(): [{ value, label }], all?: the label of the "all" line, free?: the typed text stays (a project code that is not in the list), pick(option|null) } */
function mi_adjCombo(wrapId, inputId, cfg) {
    const wrap = mi_$(wrapId), input = mi_$(inputId), list = wrap.querySelector('.mi-fc-list');
    let shown = [];
    const render = () => {
        const q = input.dataset.typing === '1' ? input.value.trim().toLowerCase() : '';
        shown = cfg.options().filter(o => !q || String(o.label).toLowerCase().includes(q));
        list.innerHTML = (cfg.all ? '<div class="mi-fc-opt" data-i="-1">' + mi_esc(cfg.all) + '</div>' : '')
            + (shown.length ? shown.slice(0, 200).map((o, i) => '<div class="mi-fc-opt' + (cfg.current && String(o.value) === String(cfg.current()) ? ' active' : '') + '" data-i="' + i + '">' + mi_esc(o.label) + '</div>').join('') : '<div class="mi-fc-empty">No match</div>');
    };
    const choose = o => { input.dataset.typing = '0'; wrap.classList.remove('open'); cfg.pick(o); };
    const open = () => { wrap.classList.add('open'); render(); };
    input.addEventListener('focus', () => { input.dataset.typing = '0'; if (!cfg.free) input.select(); open(); });
    input.addEventListener('click', () => { if (!wrap.classList.contains('open')) open(); });
    input.addEventListener('input', () => { input.dataset.typing = '1'; open(); });
    input.addEventListener('keydown', e => {
        if (e.key === 'Escape') { wrap.classList.remove('open'); if (cfg.sync) cfg.sync(); input.blur(); }
        if (e.key === 'Enter' && !cfg.free) { e.preventDefault(); if (input.dataset.typing === '1' && shown[0]) choose(shown[0]); }
    });
    input.addEventListener('blur', () => { wrap.classList.remove('open'); input.dataset.typing = '0'; if (!cfg.free && cfg.sync) cfg.sync(); });   // half-typed text goes back to the chosen value
    list.addEventListener('mousedown', e => {
        const opt = e.target.closest('.mi-fc-opt');
        if (!opt) return;
        e.preventDefault();
        const i = Number(opt.dataset.i);
        choose(i < 0 ? null : shown[i]);
    });
    if (cfg.sync) cfg.sync();
}
/* ── Sales Adjustment (GET /libis-sales/adjustments): the cancellations, price changes and area increases / decreases LIBIS reports for ONE project — the project code comes first ── */
let mi_adjPage = 1, mi_adjSeq = 0;
const mi_adjSel = new Map();   // common code → its project code: the cancellations ticked
const mi_adjNoAmt = new Set(); // the ticked cancellations that have no amount
function mi_adjSyncSel() {
    const boxes = [...document.querySelectorAll('#mi-adj-tbody .mi-adj-chk')], all = mi_$('mi-adj-all');
    if (all) { all.checked = boxes.length > 0 && boxes.every(b => b.checked); all.indeterminate = boxes.some(b => b.checked) && !all.checked; }
    mi_$('mi-adj-record').disabled = mi_adjSel.size === 0;
    const m = mi_$('mi-adj-msg'); m.style.color = '';
    m.textContent = mi_adjSel.size ? mi_adjSel.size + ' cancellation' + (mi_adjSel.size === 1 ? '' : 's') + ' selected.' : 'Tick the cancellations of ONE project (or click a row), then record them.';
}
const MI_ADJ_TYPES = { CANCELLATION: ['Cancellation', '#B91C1C', '#FEE2E2'], PRICE_INCREASE: ['Price Increase', '#92400E', '#FEF3C7'], PRICE_DECREASE: ['Price Decrease', '#6D28D9', '#EDE9FE'], AREA_INCREASE: ['Area Increase', '#166534', '#DCFCE7'], AREA_DECREASE: ['Area Decrease', '#1D4ED8', '#DBEAFE'] };
async function mi_adjLoad() {
    const code = mi_$('mi-adj-project').value.trim(), tbody = mi_$('mi-adj-tbody'), mine = ++mi_adjSeq, cx = mi_$('mi-adj-type').value === 'CANCELLATION', cols = cx ? 10 : 13;
    const selAll = '<th>SELECT <br> <input type="checkbox" id="mi-adj-all" title="Select / clear the cancellations of this page"></th>';
    mi_$('mi-adj-thead').innerHTML = cx
        ? '<tr><th>PROJECT CODE</th><th>COM. CODE</th><th>LNAME</th><th>FNAME</th><th>MNAME</th><th style="text-align:right;">AREA</th><th style="text-align:right;">AMOUNT</th><th>CANCELLED</th><th>REMARKS</th>' + selAll + '</tr>'
        : '<tr><th>PROJECT CODE</th><th>PROJECT NAME</th><th>DATE</th><th>COM. CODE</th><th>AWARDEE</th><th>LOT</th><th>TYPE</th><th style="text-align:right;">OLD VALUE</th><th style="text-align:right;">NEW VALUE</th><th style="text-align:right;">AMOUNT DELTA</th><th>REFERENCE NO.</th><th>REMARKS</th>' + selAll + '</tr>';
    mi_$('mi-adj-cards').style.display = 'none';
    tbody.innerHTML = `<tr><td colspan="${cols}"><div class="nha-empty nha-empty-sm"><span class="nha-empty-title">Loading the Sales Adjustments from LIBIS…</span></div></td></tr>`;
    try {
        const params = new URLSearchParams({ project_code: code, type: mi_$('mi-adj-type').value, search: mi_$('mi-adj-search').value || '', page: mi_adjPage, limit: MI_PAGE_SIZE * 2 });
        const res  = await fetch(`${MI_LIBIS}/adjustments?${params}`, { credentials: 'same-origin', cache: 'no-store', headers: mi_authHeaders() });
        const json = await res.json();
        if (mine !== mi_adjSeq) return;
        if (!json.success) throw new Error(json.message || 'Failed to load the Sales Adjustments.');
        const rows = json.data || [];
        const money = v => (Number(v) < 0 ? '(' + mi_money(Math.abs(v)) + ')' : mi_money(v));
        const chk = r => r.type === 'CANCELLATION' ? `<input type="checkbox" class="mi-adj-chk" data-code="${mi_esc(r.common_code)}" data-project="${mi_esc(r.project_code || '')}" data-amount="${Number(r.amount) > 0 ? 1 : 0}"${mi_adjSel.has(String(r.common_code)) ? ' checked' : ''}>` : '';
        const empty = `<tr><td colspan="${cx ? 10 : 13}"><div class="nha-empty nha-empty-sm"><span class="nha-empty-title">${json.browse ? 'No Sales Adjustments on this page of LIBIS — go to the next page, or enter a project code.' : 'No Sales Adjustments for this project.'}</span></div></td></tr>`;
        if (cx) {   // Cancellation: like the Sales Register — only the information needed
            tbody.innerHTML = rows.length ? rows.map(r => `<tr class="mi-adj-row" style="cursor:pointer;"><td style="white-space:nowrap;">${mi_esc(r.project_code || '')}</td><td>${mi_esc(r.common_code || '')}</td>
                <td>${mi_esc(r.last_name || '')}</td><td>${mi_esc(r.first_name || '')}</td><td>${mi_esc(r.middle_name || '')}</td>
                <td style="text-align:right;white-space:nowrap;">${mi_money2(r.area_sqm)}</td><td style="text-align:right;white-space:nowrap;">${Number(r.amount) > 0 ? '₱' + mi_money(r.amount) : '—'}</td>
                <td style="white-space:nowrap;">${mi_esc(r.date || '')}</td><td>${mi_esc(r.remarks || '')}</td><td style="text-align:center;">${chk(r)}</td></tr>`).join('') : empty;
        } else {
            tbody.innerHTML = rows.length ? rows.map(r => {
                const t = MI_ADJ_TYPES[r.type] || [r.type, '#374151', '#F3F4F6'], area = String(r.type).startsWith('AREA_'), fmt = v => area ? mi_money(v) + ' sq.m.' : '₱' + mi_money(v);
                return `<tr><td style="white-space:nowrap;">${mi_esc(r.project_code || '')}</td><td>${mi_esc(r.project_name || '')}</td><td style="white-space:nowrap;">${mi_esc(r.date || '')}</td><td>${mi_esc(r.common_code || '')}</td><td>${mi_esc(r.awardee_name || '')}</td><td>${mi_esc(r.lot || '')}</td>
                    <td><span style="display:inline-block;padding:2px 9px;border-radius:999px;font-size:11px;font-weight:700;color:${t[1]};background:${t[2]};white-space:nowrap;">${mi_esc(t[0])}</span></td>
                    <td style="text-align:right;white-space:nowrap;">${fmt(r.old_value)}</td><td style="text-align:right;white-space:nowrap;">${fmt(r.new_value)}</td>
                    <td style="text-align:right;white-space:nowrap;${Number(r.amount_delta) < 0 ? 'color:#B91C1C;' : ''}">${area ? '—' : '₱' + money(r.amount_delta)}</td><td style="white-space:nowrap;">${mi_esc(r.reference_no || '')}</td><td>${mi_esc(r.remarks || '')}</td>
                    <td style="text-align:center;">${chk(r)}</td></tr>`;
            }).join('') : empty;
        }
        const t = json.totals || {};
        mi_$('mi-adj-k-all').textContent   = (t.adjustments || 0).toLocaleString('en-PH');
        mi_$('mi-adj-k-can').textContent   = (t.cancellations || 0).toLocaleString('en-PH');
        mi_$('mi-adj-k-area').textContent  = (t.area_increases || 0) + ' · ' + (t.area_decreases || 0);
        mi_$('mi-adj-k-price').textContent = (t.price_increases || 0) + ' · ' + (t.price_decreases || 0);
        mi_$('mi-adj-k-delta').textContent = '₱' + money(t.amount_delta || 0);
        mi_$('mi-adj-cards').style.display = 'grid';
        mi_adjPagination(json.pagination || {}, !!json.browse);
        mi_adjSyncSel();
    } catch (e) {
        if (mine !== mi_adjSeq) return;
        tbody.innerHTML = `<tr><td colspan="${cols}"><div class="nha-empty nha-empty-sm"><span class="nha-empty-title">${mi_esc(e.message)}</span></div></td></tr>`;
        mi_adjPagination({});
    }
}
/* "Record selected cancellations": the cancellations ticked must be of ONE project (else a warning); opens the pro-forma JEV (POST /libis-sales/cancel-proforma) —
   Debit the project's Completed Development for Sale account (read-only) for the total, Credit the accounts the user chooses; particulars "To cancel sales taken up for {project} due to change of lot assignment". */
let mi_cx = null;
const mi_cxItems = () => [...mi_adjSel.entries()].map(([common_code, project_code]) => ({ common_code, project_code }));
function mi_cxWarn(text) { if (window.Swal) Swal.fire({ icon: 'warning', title: 'Cannot record', text, confirmButtonText: 'OK' }); else alert(text); }
async function mi_adjRecord() {
    if (!mi_adjSel.size) return;
    if (mi_adjNoAmt.size) { mi_cxWarn('There is no cancellation amount for ' + [...mi_adjNoAmt].join(', ') + '.'); return; }   // LIBIS sends no price and the project has no cost per sqm
    const projects = [...new Set([...mi_adjSel.values()].filter(Boolean))];
    if (projects.length !== 1) { mi_cxWarn('Select the cancellations of ONE project only' + (projects.length ? ' (selected: ' + projects.join(', ') + ')' : '') + ': the JEV is made for a single project.'); return; }
    const btn = mi_$('mi-adj-record');
    btn.disabled = true;
    window.PagePreloader?.show();
    try {
        const res  = await fetch(`${MI_LIBIS}/cancel-proforma`, { method: 'POST', credentials: 'same-origin', headers: mi_authHeaders({ 'Content-Type': 'application/json' }), body: JSON.stringify({ items: mi_cxItems() }) });
        const json = await res.json();
        if (!json.success && json.warning) { mi_cxWarn(json.message); return; }
        if (!json.success) throw new Error(json.message || 'Failed to prepare the pro-forma JEV.');
        mi_cxOpen(json.data);
    } catch (e) {
        const m = mi_$('mi-adj-msg'); m.style.color = '#B42318'; m.textContent = e.message;
    } finally {
        btn.disabled = mi_adjSel.size === 0;
        window.PagePreloader?.hide();
    }
}
function mi_cxOpen(d) {
    mi_cx = { d, done: null };
    const p = d.project || {}, kv = (k, v) => `<div><div class="mi-k">${k}</div><div class="mi-v">${v}</div></div>`;
    const area = Number(d.area_sqm).toLocaleString('en-PH', { maximumFractionDigits: 2 });
    mi_$('mi-cx-body').innerHTML = `
        <div class="mi-ef-err" id="mi-cx-msg"></div>
        <div class="mi-card"><h4>Project — ${mi_esc((p.category || 'Completed Development for Sale').replace(/^[0-9-]+\s*-\s*/, ''))}</h4><div class="mi-grid">
            ${kv('Project Code', mi_esc(p.code || '—'))}${kv('Name of Project', mi_esc(p.name || '—'))}
            ${kv('Regional Office / District Office', mi_esc(p.region || '—'))}${kv('Cancelled', d.lots + ' award' + (d.lots === 1 ? '' : 's') + ' · ' + mi_esc(area) + ' sq.m.')}
            ${kv('Amount', '<strong>₱' + mi_money(d.total_selling_price) + '</strong>')}
        </div></div>
        <div class="mi-card">
            <div class="mi-pf-title">Pro-forma JEV — Cancellation of Sales</div>
            <div class="mi-pf-field"><label class="mi-pf-lbl" for="mi-cx-book">Book <span class="req">*</span></label>
                ${p.book_id ? `<select class="mi-pf-input" disabled tabindex="-1"><option>${mi_esc(p.book_name || '')}</option></select><input type="hidden" id="mi-cx-book" value="${mi_esc(p.book_id)}">`
                            : `<select id="mi-cx-book" class="mi-pf-input"><option value="">Select the book</option>${(d.books || []).map(b => `<option value="${mi_esc(b.value)}"${b.label === 'Main Office' ? ' selected' : ''}>${mi_esc(b.label)}</option>`).join('')}</select>`}</div>
            <div class="mi-pf-field"><label class="mi-pf-lbl" for="mi-cx-part">Particulars <span class="opt">(optional)</span></label>
                <textarea id="mi-cx-part" class="mi-pf-input" rows="2" style="resize:vertical;">${mi_esc(d.particulars)}</textarea></div>
            <div class="mi-pf-tbl">
                <div class="mi-pf-row mi-pf-head"><div>Account Code - Account Name</div><div>Debit (₱)</div><div>Credit (₱)</div></div>
                <div class="mi-pf-row">
                    <div><input type="text" class="mi-pf-input" value="${mi_esc(d.debit.account_code)} - ${mi_esc(d.debit.account_title)}" readonly tabindex="-1"></div>
                    <div class="mi-pf-money"><span>₱</span><input type="text" class="mi-pf-input" value="${mi_money(d.total_selling_price)}" readonly tabindex="-1"></div>
                    <div class="mi-pf-money"><span></span><input type="text" class="mi-pf-input" value="0.00" readonly tabindex="-1"></div>
                </div>
                <div id="mi-cx-credits"></div>
                <div class="mi-pf-row mi-pf-total"><div class="lbl">Total</div>
                    <div class="mi-pf-money"><span>₱</span><b>${mi_money(d.total_selling_price)}</b></div><div class="mi-pf-money"><span>₱</span><b id="mi-cx-tc">0.00</b></div></div>
            </div>
            <div style="margin-top:10px;"><button type="button" class="nha-btn-act" id="mi-cx-add">+ Add credit account</button> <span id="mi-cx-bal" style="margin-left:10px;font-size:12px;"></span></div>
            <div class="mi-pf-actions">
                <button type="button" class="nha-btn-act" style="margin-right:8px;" id="mi-cx-print" title="Print this pro-forma JEV (the rows as shown)">Print JEV</button>
                <button type="button" class="mi-pf-btn" id="mi-cx-save" disabled>Submit</button>
            </div>
        </div>`;
    mi_$('mi-cx-add').addEventListener('click', () => { const r = mi_cxAddCredit(); r.querySelector('.mi-sr-text').focus(); });
    mi_$('mi-cx-print').addEventListener('click', mi_cxPrint);
    mi_$('mi-cx-save').addEventListener('click', mi_cxSubmit);
    mi_cxAddCredit(d.total_selling_price);                   // the first credit row: its amount is the total (the user changes it / splits it)
    mi_cxRecalc();
    mi_$('mi-cx-overlay').classList.add('open');
}
/* a credit row: the account (a search of the chart of accounts, GET /po-dr/accounts?all=1&search=) and the amount */
function mi_cxAddCredit(amount) {
    const row = document.createElement('div');
    row.className = 'mi-pf-row mi-sr-row';
    row.innerHTML = `<div class="mi-sr-combo" style="display:flex;align-items:center;gap:6px;"><div style="position:relative;flex:1;min-width:0;"><input type="text" class="mi-pf-input mi-sr-text" placeholder="Select the credit account" autocomplete="off"><input type="hidden" class="mi-sr-code"><div class="mi-sr-list"></div></div><button type="button" class="mi-sr-del" title="Remove">&times;</button></div>
        <div class="mi-pf-money"><span></span><input type="text" class="mi-pf-input" value="0.00" readonly tabindex="-1"></div>
        <div class="mi-pf-money"><span>₱</span><input type="text" inputmode="decimal" class="mi-pf-input mi-sr-amt" value="${amount ? mi_money(amount) : ''}"></div>`;
    mi_$('mi-cx-credits').appendChild(row);
    const wrap = row.querySelector('.mi-sr-combo'), input = row.querySelector('.mi-sr-text'), hid = row.querySelector('.mi-sr-code'), list = row.querySelector('.mi-sr-list'), amt = row.querySelector('.mi-sr-amt');
    let hits = [], seq = 0, timer = null;
    const label = a => a.account_code + ' - ' + a.account_title;
    const render = () => { list.innerHTML = hits.length ? hits.map((a, i) => '<div class="mi-sr-opt' + (a.account_code === hid.value ? ' active' : '') + '" data-i="' + i + '">' + mi_esc(label(a)) + '</div>').join('') : '<div class="mi-sr-empty">No matching account</div>'; };
    const load = async () => {
        const mine = ++seq;
        try {
            const q = input.dataset.typing === '1' ? input.value.trim() : '';
            const res = await fetch(MI_API.replace(/\/infra-iar$/, '') + '/po-dr/accounts?all=1&search=' + encodeURIComponent(q), { credentials: 'same-origin', headers: mi_authHeaders() });
            const json = await res.json();
            if (mine !== seq) return;
            hits = json.success ? (json.data || []) : [];
        } catch (e) { if (mine !== seq) return; hits = []; }
        render();
    };
    const open = () => { wrap.classList.add('open'); render(); load(); };
    input.addEventListener('focus', () => { input.dataset.typing = '0'; input.select(); open(); });
    input.addEventListener('click', () => { if (!wrap.classList.contains('open')) open(); });
    input.addEventListener('input', () => { input.dataset.typing = '1'; hid.value = ''; wrap.classList.add('open'); clearTimeout(timer); timer = setTimeout(load, 200); mi_cxRecalc(); });
    input.addEventListener('keydown', e => { if (e.key === 'Escape') { wrap.classList.remove('open'); input.value = hid.dataset.label || ''; input.blur(); e.stopPropagation(); } });
    input.addEventListener('blur', () => { wrap.classList.remove('open'); input.dataset.typing = '0'; input.value = hid.dataset.label || ''; });
    list.addEventListener('mousedown', e => {
        const o = e.target.closest('.mi-sr-opt'); if (!o || !hits[Number(o.dataset.i)]) return;
        e.preventDefault();
        const a = hits[Number(o.dataset.i)];
        hid.value = a.account_code; hid.dataset.label = label(a); input.dataset.typing = '0'; wrap.classList.remove('open'); input.value = label(a);
        mi_cxRecalc();
    });
    amt.addEventListener('input', () => { amt.value = amt.value.replace(/[^0-9.,]/g, ''); mi_cxRecalc(); });
    amt.addEventListener('blur', () => { if (amt.value) amt.value = mi_money(mi_srNum(amt.value)); mi_cxRecalc(); });
    row.querySelector('.mi-sr-del').addEventListener('click', () => { if (document.querySelectorAll('#mi-cx-credits .mi-sr-row').length > 1) { row.remove(); mi_cxRecalc(); } });
    return row;
}
/* the credits must equal the debit (the total of the cancelled awards): Submit opens only then */
function mi_cxRecalc() {
    if (!mi_cx) return;
    const total = Number(mi_cx.d.total_selling_price) || 0;
    const rows = [...document.querySelectorAll('#mi-cx-credits .mi-sr-row')];
    const credit = rows.reduce((a, r) => a + mi_srNum(r.querySelector('.mi-sr-amt').value), 0);
    const allOk = rows.every(r => r.querySelector('.mi-sr-code').value && mi_srNum(r.querySelector('.mi-sr-amt').value) > 0);
    const balanced = Math.abs(Math.round(credit * 100) - Math.round(total * 100)) < 1;
    mi_$('mi-cx-tc').textContent = mi_money(credit);
    const bal = mi_$('mi-cx-bal');
    bal.textContent = balanced ? '' : 'The credits must equal ₱' + mi_money(total) + (credit ? ' (difference ₱' + mi_money(Math.abs(total - credit)) + ')' : '');
    bal.style.color = '#B42318';
    mi_$('mi-cx-save').disabled = !!mi_cx.done || !balanced || !allOk;
}
function mi_cxRows() {
    const d = mi_cx.d;
    const rows = [{ code: d.debit.account_code, title: d.debit.account_title, debit: Number(d.total_selling_price) || 0, credit: 0 }];
    return rows.concat([...document.querySelectorAll('#mi-cx-credits .mi-sr-row')].map(r => ({ code: r.querySelector('.mi-sr-code').value, title: ((r.querySelector('.mi-sr-code').dataset.label || '').split(' - ').slice(1).join(' - ')), debit: 0, credit: mi_srNum(r.querySelector('.mi-sr-amt').value) })));
}
function mi_cxPrint() {
    if (!mi_cx) return;
    if (typeof prp_open !== 'function') { alert('The print preview is not available on this page.'); return; }
    const part = mi_$('mi-cx-part').value.trim() || mi_cx.d.particulars;
    prp_open(prp_jevFromProforma('', { rfa_number: '', draft: { rows: mi_cxRows(), particulars: part }, print_particulars: part, ...(mi_cx.done ? { jev_no: mi_cx.done.jev_no, jev_date: mi_cx.done.jev_date || '' } : {}) }), { type: 'JEV' });
}
async function mi_cxSubmit() {
    if (!mi_cx || mi_cx.done) return;
    const msg = mi_$('mi-cx-msg'), btn = mi_$('mi-cx-save'), book = mi_$('mi-cx-book').value;
    if (!book) { msg.textContent = 'Select the Book of Accounts.'; msg.style.display = 'block'; return; }
    msg.style.display = 'none';
    btn.disabled = true;
    window.PagePreloader?.show();
    try {
        const credits = [...document.querySelectorAll('#mi-cx-credits .mi-sr-row')].map(r => ({ account_code: r.querySelector('.mi-sr-code').value, amount: mi_srNum(r.querySelector('.mi-sr-amt').value) }));
        const res  = await fetch(`${MI_LIBIS}/cancel-record`, { method: 'POST', credentials: 'same-origin', headers: mi_authHeaders({ 'Content-Type': 'application/json' }), body: JSON.stringify({ items: mi_cxItems(), book_id: book, particulars: mi_$('mi-cx-part').value.trim(), credits }) });
        const json = await res.json();
        if (!json.success && json.warning) { mi_cxWarn(json.message); btn.disabled = false; return; }
        if (!json.success) throw new Error(json.message || 'Failed to record the cancellations.');
        mi_cx.done = { jev_no: json.data.jev_no, jev_date: new Date().toISOString().slice(0, 10), status: json.data.jev_status };
        msg.innerHTML = 'Submitted as Journal Entry Voucher <strong>' + mi_esc(json.data.jev_no) + '</strong> (' + mi_esc(String(json.data.jev_status || '').replace(/_/g, ' ').toLowerCase()) + ') — read-only. <a href="JournalEntryVoucher">Open Journal Entry Vouchers</a>';
        msg.className = 'mi-ef-err mi-pf-ok'; msg.style.display = 'block';
        mi_$('mi-cx-body').querySelectorAll('input:not([readonly]), select, textarea').forEach(el => { if (el.tagName === 'SELECT') el.disabled = true; else el.readOnly = true; });
        mi_$('mi-cx-add').style.display = 'none';
        document.querySelectorAll('#mi-cx-credits .mi-sr-del').forEach(b => { b.style.display = 'none'; });
        btn.hidden = true;
        mi_adjSel.clear(); mi_adjNoAmt.clear();
        mi_adjLoad();                                        // the recorded cancellations no longer show
    } catch (e) {
        msg.className = 'mi-ef-err'; msg.textContent = e.message; msg.style.display = 'block';
        btn.disabled = false;
    } finally {
        window.PagePreloader?.hide();
    }
}
function mi_cxClose() { mi_$('mi-cx-overlay').classList.remove('open'); }
function mi_adjGo(p) { if (p < 1) return; mi_adjPage = p; mi_adjLoad(); }
function mi_adjPagination(p, browse) {
    const { current_page = 1, last_page = 1, total = 0, per_page = MI_PAGE_SIZE * 2 } = p;
    // browsing LIBIS (no project code): the page number is the LIBIS page (1,000 rows) — the adjustments found on it are all shown
    mi_$('mi-adj-from').textContent  = browse ? (total > 0 ? 1 : 0) : (total > 0 ? (current_page - 1) * per_page + 1 : 0);
    mi_$('mi-adj-to').textContent    = browse ? total : (total > 0 ? Math.min(current_page * per_page, total) : 0);
    mi_$('mi-adj-total').textContent = total + (browse ? ' on LIBIS page ' + current_page + ' of ' + last_page : '');
    const box = mi_$('mi-adj-pagination');
    if (last_page <= 1) { box.innerHTML = ''; return; }
    const pages = [];
    for (let i = Math.max(1, current_page - 2); i <= Math.min(last_page, current_page + 2); i++) pages.push(`<button class="nha-pag-btn${i === current_page ? ' active' : ''}" onclick="mi_adjGo(${i})">${i}</button>`);
    box.innerHTML = `<button class="nha-pag-btn${current_page === 1 ? ' disabled' : ''}" onclick="mi_adjGo(${current_page - 1})">‹</button>` + pages.join('') + `<button class="nha-pag-btn${current_page === last_page ? ' disabled' : ''}" onclick="mi_adjGo(${current_page + 1})">›</button>`;
}
/* "Record selected awards to Sales Register": opens the pro-forma JEV (POST /libis-sales/proforma) — Credit the Completed Development for Sale account (Land / Building) with the TOTAL SELLING PRICE of the
   awards, Debit the accounts the user enters; particulars "Cost of Sales: 42 accounts; 849 sq. m." (the totals). Submitting it (POST /libis-sales/record) creates the JEV and records the awards. */
let mi_sr = null;
const mi_srItems = () => [...mi_salesSel.entries()].map(([common_code, project_code]) => ({ common_code, project_code }));
const mi_srNum = v => parseFloat(String(v ?? '').replace(/,/g, '')) || 0;
async function mi_salesRecord() {
    if (!mi_salesSel.size) return;
    // the selected awards cannot exceed what the project has left: a pop-up, and the pro-forma does not open
    const selArea = [...mi_salesSel.keys()].reduce((a, k) => a + (mi_salesAreas.get(k) || 0), 0);
    const fmt = v => Number(v).toLocaleString('en-PH', { maximumFractionDigits: 2 }), peso = v => '₱' + Number(v).toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    const cost = mi_salesCap ? Math.round(selArea * mi_salesCap.cost_per_unit * 100) / 100 : 0;
    const overArea = mi_salesCap && selArea > mi_salesCap.remaining + 0.004, overAmt = mi_salesCap && cost > 0 && cost > mi_salesCap.amount_left + 0.005;
    if (overArea || overAmt) {
        const text = overArea
            ? 'The selected awards (' + fmt(selArea) + ' sq. m.) exceed the Area / Units left of ' + mi_salesCap.name + ': ' + fmt(Math.max(0, mi_salesCap.remaining)) + ' of ' + fmt(mi_salesCap.area) + ' (' + fmt(mi_salesCap.recorded) + ' already recorded). Untick some awards.'
            : 'The cost of the selected awards (' + peso(cost) + ' = ' + fmt(selArea) + ' sq. m. x ' + peso(mi_salesCap.cost_per_unit) + ') exceeds the Total Amount left of ' + mi_salesCap.name + ': ' + peso(mi_salesCap.amount_left) + '. Untick some awards.';
        if (window.Swal) Swal.fire({ icon: 'warning', title: overArea ? 'Exceeds the Area / Units left' : 'Exceeds the Total Amount left', text, confirmButtonText: 'OK' }); else alert(text);
        return;
    }
    const msg = mi_$('mi-sales-msg'), btn = mi_$('mi-sales-record');
    btn.disabled = true;
    msg.style.color = ''; msg.textContent = 'Preparing the pro-forma JEV…';
    window.PagePreloader?.show();
    try {
        const res  = await fetch(`${MI_LIBIS}/proforma`, { method: 'POST', credentials: 'same-origin', headers: mi_authHeaders({ 'Content-Type': 'application/json' }), body: JSON.stringify({ items: mi_srItems() }) });
        const json = await res.json();
        if (!json.success && json.warning) { msg.textContent = ''; if (window.Swal) Swal.fire({ icon: 'warning', title: 'Cannot record', text: json.message, confirmButtonText: 'OK' }); else alert(json.message); return; }   // e.g. the Project Code does not exist in the Merchandise Inventory: a warning, not a line in the list
        if (!json.success) throw new Error(json.message || 'Failed to prepare the pro-forma JEV.');
        msg.textContent = '';
        mi_srOpen(json.data);
    } catch (e) {
        msg.style.color = '#B42318'; msg.textContent = e.message;
    } finally {
        btn.disabled = mi_salesSel.size === 0;
        window.PagePreloader?.hide();
    }
}
function mi_srOpen(d) {
    mi_sr = { d, done: null };
    const sk = d.skipped || {}, notes = [sk.loss ? sk.loss + ' Loss award' + (sk.loss === 1 ? '' : 's') + ' left out' : '', sk.already ? sk.already + ' already recorded' : '', (sk.failed || []).length ? sk.failed.length + ' not found in LIBIS' : ''].filter(Boolean);
    const area = Number(d.area_sqm).toLocaleString('en-PH', { maximumFractionDigits: 2 }), p = d.project || {};
    const kv = (k, v) => `<div><div class="mi-k">${k}</div><div class="mi-v">${v}</div></div>`;
    mi_$('mi-sr-body').innerHTML = `
        <div class="mi-ef-err" id="mi-sr-msg"></div>
        <div class="mi-card"><h4>Project — ${mi_esc((p.category || 'Completed Development for Sale').replace(/^[0-9-]+\s*-\s*/, ''))}</h4><div class="mi-grid">
            ${kv('Project Code', mi_esc(p.code || '—') + (p.projects > 1 ? ' (+' + (p.projects - 1) + ' more)' : ''))}${kv('Name of Project', mi_esc(p.name || '—'))}
            ${kv('Regional Office / District Office', mi_esc(p.region || '—'))}${kv('Area / Units', p.area === null || p.area === undefined ? '—' : mi_esc(Number(p.area).toLocaleString('en-PH', { maximumFractionDigits: 2 })) + ' sq.m.')}
            ${kv('Total Amount', p.total_amount === null || p.total_amount === undefined ? '—' : '<strong>₱' + mi_money(p.total_amount) + '</strong>')}${kv('Cost Per Sqm / Unit', mi_orDash(p.cost_per_unit))}
        </div></div>
        ${notes.length ? '<div class="mi-sr-sum" style="color:#92400E;margin:0 0 12px;">' + mi_esc(notes.join(' · ')) + '</div>' : ''}
        <div class="mi-card">
            <div class="mi-pf-title">Pro-forma JEV — Sales Register</div>
            <div class="mi-pf-field"><label class="mi-pf-lbl" for="mi-sr-book">Book <span class="req">*</span></label>
                ${p.book_id ? `<select class="mi-pf-input" disabled tabindex="-1"><option>${mi_esc(p.book_name || '')}</option></select><input type="hidden" id="mi-sr-book" value="${mi_esc(p.book_id)}">`
                            : `<select id="mi-sr-book" class="mi-pf-input"><option value="">Select the book</option>${(d.books || []).map(b => `<option value="${mi_esc(b.value)}"${b.label === 'Main Office' ? ' selected' : ''}>${mi_esc(b.label)}</option>`).join('')}</select>`}</div>
            <div class="mi-pf-field"><label class="mi-pf-lbl" for="mi-sr-part">Particulars <span class="opt">(optional)</span></label>
                <textarea id="mi-sr-part" class="mi-pf-input" rows="2" style="resize:vertical;">${mi_esc(d.particulars)}</textarea></div>
            <div class="mi-pf-tbl">
                <div class="mi-pf-row mi-pf-head"><div>Account Code - Account Name</div><div>Debit (₱)</div><div>Credit (₱)</div></div>
                <div id="mi-sr-debits"></div>
                <div class="mi-pf-row mi-pf-total"><div class="lbl">Total</div>
                    <div class="mi-pf-money"><span>₱</span><b id="mi-sr-td">0.00</b></div><div class="mi-pf-money"><span>₱</span><b id="mi-sr-tc">0.00</b></div></div>
            </div>
            <div style="margin-top:10px;"><button type="button" class="nha-btn-act" id="mi-sr-add">+ Add row</button> <span id="mi-sr-bal" style="margin-left:10px;font-size:12px;"></span></div>
            <div class="mi-pf-actions">
                <button type="button" class="nha-btn-act" style="margin-right:8px;" id="mi-sr-print" title="Print this pro-forma JEV (the rows as shown)">Print JEV</button>
                <button type="button" class="mi-pf-btn" id="mi-sr-save" disabled>Submit</button>
            </div>
        </div>`;
    mi_$('mi-sr-add').addEventListener('click', () => { const r = mi_srAddDebit(); r.querySelector('.mi-sr-text').focus(); });   // a new row: choose the account, then the Debit or the Credit amount
    mi_$('mi-sr-print').addEventListener('click', mi_srPrint);
    mi_$('mi-sr-save').addEventListener('click', mi_srSubmit);
    (d.lines || []).forEach(l => mi_srAddDebit(l));            // the entries: Debit Installment Sales Receivable; Credit the project's account (area x cost per sqm) and Sales Revenue (the difference) — all editable
    mi_srRecalc();
    mi_$('mi-sr-overlay').classList.add('open');
}
/* a debit row: the account (a search of the chart of accounts, GET /po-dr/accounts?all=1&search=) and the amount */
function mi_srAddDebit(init) {
    init = init || {};
    const row = document.createElement('div');
    row.className = 'mi-pf-row mi-sr-row';
    row.innerHTML = `<div class="mi-sr-combo" style="display:flex;align-items:center;gap:6px;"><div style="position:relative;flex:1;min-width:0;"><input type="text" class="mi-pf-input mi-sr-text" placeholder="Select the debit account" autocomplete="off"><input type="hidden" class="mi-sr-code"><div class="mi-sr-list"></div></div><button type="button" class="mi-sr-del" title="Remove">&times;</button></div>
        <div class="mi-pf-money"><span>₱</span><input type="text" inputmode="decimal" class="mi-pf-input mi-sr-amt" placeholder="0.00" value="${init.debit ? mi_money(init.debit) : ''}"></div>
        <div class="mi-pf-money"><span>₱</span><input type="text" inputmode="decimal" class="mi-pf-input mi-sr-cam" placeholder="0.00" value="${init.credit ? mi_money(init.credit) : ''}"></div>`;
    mi_$('mi-sr-debits').appendChild(row);
    const wrap = row.querySelector('.mi-sr-combo'), input = row.querySelector('.mi-sr-text'), hid = row.querySelector('.mi-sr-code'), list = row.querySelector('.mi-sr-list'), amt = row.querySelector('.mi-sr-amt'), cam = row.querySelector('.mi-sr-cam');
    if (init.account_code) { hid.value = init.account_code; hid.dataset.label = init.account_code + ' - ' + (init.account_title || ''); input.value = hid.dataset.label; }
    let hits = [], seq = 0, timer = null;
    const label = a => a.account_code + ' - ' + a.account_title;
    const render = () => { list.innerHTML = hits.length ? hits.map((a, i) => '<div class="mi-sr-opt' + (a.account_code === hid.value ? ' active' : '') + '" data-i="' + i + '">' + mi_esc(label(a)) + '</div>').join('') : '<div class="mi-sr-empty">No matching account</div>'; };
    const load = async () => {
        const mine = ++seq;
        try {
            const q = input.dataset.typing === '1' ? input.value.trim() : '';
            const res = await fetch(MI_API.replace(/\/infra-iar$/, '') + '/po-dr/accounts?all=1&search=' + encodeURIComponent(q), { credentials: 'same-origin', headers: mi_authHeaders() });
            const json = await res.json();
            if (mine !== seq) return;
            hits = json.success ? (json.data || []) : [];
        } catch (e) { if (mine !== seq) return; hits = []; }
        render();
    };
    const open = () => { wrap.classList.add('open'); render(); load(); };
    input.addEventListener('focus', () => { input.dataset.typing = '0'; input.select(); open(); });
    input.addEventListener('click', () => { if (!wrap.classList.contains('open')) open(); });
    input.addEventListener('input', () => { input.dataset.typing = '1'; hid.value = ''; wrap.classList.add('open'); clearTimeout(timer); timer = setTimeout(load, 200); mi_srRecalc(); });
    input.addEventListener('keydown', e => { if (e.key === 'Escape') { wrap.classList.remove('open'); input.value = hid.dataset.label || ''; input.blur(); e.stopPropagation(); } });
    input.addEventListener('blur', () => { wrap.classList.remove('open'); input.dataset.typing = '0'; input.value = hid.dataset.label || ''; });   // half-typed text goes back to the chosen account
    list.addEventListener('mousedown', e => {
        const o = e.target.closest('.mi-sr-opt'); if (!o || !hits[Number(o.dataset.i)]) return;
        e.preventDefault();
        const a = hits[Number(o.dataset.i)];
        hid.value = a.account_code; hid.dataset.label = label(a); input.dataset.typing = '0'; wrap.classList.remove('open'); input.value = label(a);
        mi_srRecalc();
    });
    amt.addEventListener('input', () => { amt.value = amt.value.replace(/[^0-9.,]/g, ''); if (mi_srNum(amt.value) > 0) cam.value = ''; mi_srRecalc(); });
    cam.addEventListener('input', () => { cam.value = cam.value.replace(/[^0-9.,]/g, ''); if (mi_srNum(cam.value) > 0) amt.value = ''; mi_srRecalc(); });
    amt.addEventListener('blur', () => { if (amt.value) amt.value = mi_money(mi_srNum(amt.value)); mi_srRecalc(); });
    cam.addEventListener('blur', () => { if (cam.value) cam.value = mi_money(mi_srNum(cam.value)); mi_srRecalc(); });
    row.querySelector('.mi-sr-del').addEventListener('click', () => { if (document.querySelectorAll('#mi-sr-debits .mi-sr-row').length > 1) { row.remove(); mi_srRecalc(); } });
    return row;
}
/* Debit must equal Credit (and be more than 0); every row has an account and EITHER a Debit or a Credit: Submit opens only then */
function mi_srRecalc() {
    if (!mi_sr) return;
    const rows = [...document.querySelectorAll('#mi-sr-debits .mi-sr-row')];
    const val = r => ({ d: mi_srNum(r.querySelector('.mi-sr-amt').value), c: mi_srNum(r.querySelector('.mi-sr-cam').value) });
    const debit = rows.reduce((a, r) => a + val(r).d, 0), credit = rows.reduce((a, r) => a + val(r).c, 0);
    const allOk = rows.every(r => { const v = val(r); return r.querySelector('.mi-sr-code').value && ((v.d > 0) !== (v.c > 0)); });
    const balanced = debit > 0 && Math.abs(Math.round(debit * 100) - Math.round(credit * 100)) < 1;
    mi_$('mi-sr-td').textContent = mi_money(debit); mi_$('mi-sr-tc').textContent = mi_money(credit);
    const bal = mi_$('mi-sr-bal');
    bal.textContent = balanced ? '' : (debit || credit) ? 'Debit and Credit must be equal (difference ₱' + mi_money(Math.abs(debit - credit)) + ')' : '';
    bal.style.color = '#B42318';
    mi_$('mi-sr-save').disabled = !!mi_sr.done || !balanced || !allOk;
}
function mi_srRows() {
    return [...document.querySelectorAll('#mi-sr-debits .mi-sr-row')].map(r => ({ code: r.querySelector('.mi-sr-code').value, title: ((r.querySelector('.mi-sr-code').dataset.label || '').split(' - ').slice(1).join(' - ')), debit: mi_srNum(r.querySelector('.mi-sr-amt').value), credit: mi_srNum(r.querySelector('.mi-sr-cam').value) }));
}
function mi_srPrint() {
    if (!mi_sr) return;
    if (typeof prp_open !== 'function') { alert('The print preview is not available on this page.'); return; }
    const part = mi_$('mi-sr-part').value.trim() || mi_sr.d.particulars;
    prp_open(prp_jevFromProforma('', { rfa_number: '', draft: { rows: mi_srRows(), particulars: part }, print_particulars: part, ...(mi_sr.done ? { jev_no: mi_sr.done.jev_no, jev_date: mi_sr.done.jev_date || '' } : {}) }), { type: 'JEV' });
}
async function mi_srSubmit() {
    if (!mi_sr || mi_sr.done) return;
    const msg = mi_$('mi-sr-msg'), btn = mi_$('mi-sr-save'), book = mi_$('mi-sr-book').value;
    if (!book) { msg.textContent = 'Select the Book of Accounts.'; msg.style.display = 'block'; return; }
    msg.style.display = 'none';
    btn.disabled = true;
    window.PagePreloader?.show();
    try {
        const entries = mi_srRows().map(r => ({ account_code: r.code, debit: r.debit, credit: r.credit }));
        const res  = await fetch(`${MI_LIBIS}/record`, { method: 'POST', credentials: 'same-origin', headers: mi_authHeaders({ 'Content-Type': 'application/json' }), body: JSON.stringify({ items: mi_srItems(), book_id: book, particulars: mi_$('mi-sr-part').value.trim(), entries }) });
        const json = await res.json();
        if (!json.success) throw new Error(json.message || 'Failed to record the awards.');
        mi_sr.done = { jev_no: json.data.jev_no, jev_date: new Date().toISOString().slice(0, 10), status: json.data.jev_status };
        // like the other pro-formas: the window stays open, a green message, everything locked, no Submit
        msg.innerHTML = 'Submitted as Journal Entry Voucher <strong>' + mi_esc(json.data.jev_no) + '</strong> (' + mi_esc(String(json.data.jev_status || '').replace(/_/g, ' ').toLowerCase()) + ') — read-only. <a href="JournalEntryVoucher">Open Journal Entry Vouchers</a>';
        msg.className = 'mi-ef-err mi-pf-ok'; msg.style.display = 'block';
        mi_$('mi-sr-body').querySelectorAll('input:not([readonly]), select, textarea').forEach(el => { if (el.tagName === 'SELECT') el.disabled = true; else el.readOnly = true; });
        mi_$('mi-sr-add').style.display = 'none';
        document.querySelectorAll('#mi-sr-debits .mi-sr-del').forEach(b => { b.style.display = 'none'; });
        btn.hidden = true;
        mi_salesSel.clear();
        mi_$('mi-sales-msg').style.color = '#166534'; mi_$('mi-sales-msg').textContent = json.message;
        mi_salesLoad();                                      // the recorded awards now read "Recorded"
    } catch (e) {
        msg.className = 'mi-ef-err'; msg.textContent = e.message; msg.style.display = 'block';
        btn.disabled = false;
    } finally {
        window.PagePreloader?.hide();
    }
}
function mi_srClose() { mi_$('mi-sr-overlay').classList.remove('open'); }
function mi_salesGo(p) { if (p < 1) return; mi_salesPage = p; mi_salesLoad(); }
/* the tabs: Completed Development for Sale - Land / Building, labelled with the account title only; the first one opens */
async function mi_loadTabs() {
    try {
        const res  = await fetch(`${MI_API}/mi-categories`, { credentials: 'same-origin', headers: mi_authHeaders() });
        const json = await res.json();
        const tabs = json.success ? (json.data || []) : [];
        mi_$('mi-tabs').innerHTML = tabs.map(t => `<button type="button" class="nha-tab" data-code="${mi_esc(t.account_code)}" data-title="${mi_esc(t.account_title)}">${mi_esc(t.account_title)}</button>`).join('')
            + `<button type="button" class="nha-tab" data-code="${MI_SALES}" data-title="Sales Register">Sales Register</button>`
            + `<button type="button" class="nha-tab" data-code="${MI_ADJ}" data-title="Sales Adjustment">Sales Adjustment</button>`;   // the last tabs: the Sales Register and the Sales Adjustment (LIBIS)
        mi_$('mi-tabs').querySelectorAll('.nha-tab').forEach(b => b.addEventListener('click', () => mi_selectTab(b.dataset.code)));
        const want = new URLSearchParams(window.location.search).get('tab');          // ?tab= (from the Work-In-Process page): open that tab
        if (want === MI_SALES || want === MI_ADJ) mi_selectTab(want, true);
        else if (tabs.length) mi_selectTab((tabs.find(t => t.account_code === want) || tabs[0]).account_code, true);
    } catch (e) { /* no tabs: the page then lists nothing */ }
}
function mi_selectTab(code, force) {
    if (!force && code === mi_tab) return;
    mi_tab = code;
    const sales = code === MI_SALES, adj = code === MI_ADJ;   // the Sales Register / Sales Adjustment tabs replace the inventory list by the data of LIBIS
    ['mi-main-filters', 'mi-main-table'].forEach(id => { mi_$(id).style.display = sales || adj ? 'none' : ''; });
    mi_$('mi-sales-pane').style.display = sales ? '' : 'none';
    mi_$('mi-adj-pane').style.display = adj ? '' : 'none';
    try { const u = new URL(window.location.href); u.searchParams.set('tab', code); window.history.replaceState(null, '', u.toString()); } catch (e) { /* the URL just stays */ }   // a refresh keeps the tab
    mi_$('mi-tabs').querySelectorAll('.nha-tab').forEach(b => {         // the selected tab is highlighted (the Sales Register too)
        const on = b.dataset.code === code;
        b.classList.toggle('active', on);
        if (on) mi_tabTitle = b.dataset.title;
    });
    if (sales) { mi_salesLoadProjects(); mi_salesPage = 1; mi_salesLoad(); return; }
    if (adj) { mi_salesLoadProjects(); mi_adjPage = 1; mi_adjLoad(); return; }
    mi_page = 1;
    mi_load();
}

async function mi_load() {
    if (!mi_tab) return;                                     // the tabs load first (mi_loadTabs)
    if (mi_tab === MI_SALES) return mi_salesLoad();
    if (mi_tab === MI_ADJ) return mi_adjLoad();
    window.PagePreloader?.show();
    try {
        const params = new URLSearchParams({ search: mi_$('mi-filter-search').value || '', page: mi_page, limit: MI_PAGE_SIZE, account: mi_tab });
        if (mi_fcSel.book_id) params.set('book_id', mi_fcSel.book_id);   // Book of Accounts filter
        if (mi_fcSel.rc_id)   params.set('rc_id', mi_fcSel.rc_id);       // Regional Office/District Office filter
        const res  = await fetch(`${MI_API}/merchandise-inventory?${params}`, { credentials: 'same-origin', headers: mi_authHeaders() });
        if (!res.ok) throw new Error('HTTP ' + res.status);
        const json = await res.json();
        if (!json.success) throw new Error(json.message || 'Failed to load.');
        mi_render(json.data ?? []);
        if (mi_autoView) {                                   // open the View window of the project that was transferred (once)
            const k = mi_rows.findIndex(r => r.swa_number === mi_autoView);
            if (k >= 0) { mi_autoView = ''; mi_view(k); }
        }
        mi_pagination(json.pagination ?? {});
    } catch (e) {
        mi_render([], e.message);
        mi_pagination({});
    } finally {
        window.PagePreloader?.hide();
    }
}

function mi_render(rows, error) {
    const tbody = mi_$('mi-tbody');
    mi_rows = rows;
    if (!rows.length) {
        tbody.innerHTML = '<tr><td colspan="8"><div class="nha-empty nha-empty-sm"><span class="nha-empty-title">' + mi_esc(error || 'No ' + mi_tabTitle + ' found. A project shows here once it is transferred from Work-In-Process.') + '</span></div></td></tr>';
        return;
    }
    tbody.innerHTML = rows.map((r, i) => `<tr>
        <td>${mi_dash(r.book_name)}</td>
        <td>${mi_dash(r.requesting_office)}</td>
        <td>${mi_dash(r.reference_number)}</td>
        <td>${mi_dash(r.project_name)}</td>
        <td class="mi-num">${(v => v === null || v === undefined || v === '' ? '—' : Number(v).toLocaleString('en-PH', { maximumFractionDigits: 2 }) + ' sq.m.')(r.total_land_area)}</td>
        <td class="mi-num"><strong>${mi_money(r.total_amount)}</strong></td>
        <td class="mi-num">${mi_orDash(r.cost_per_unit)}</td>
        <td style="white-space:nowrap;">
            <div class="mi-menu">
                <button type="button" class="mi-menu-trigger" aria-haspopup="true" aria-expanded="false" onclick="mi_toggleMenu(this)">
                    <svg fill="currentColor" viewBox="0 0 24 24"><circle cx="12" cy="5" r="2"/><circle cx="12" cy="12" r="2"/><circle cx="12" cy="19" r="2"/></svg>
                    Actions
                </button>
                <div class="mi-menu-drop">
                    <button type="button" class="mi-menu-item" onclick="mi_closeMenus();mi_view(${i})">
                        <svg fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/><path stroke-linecap="round" stroke-linejoin="round" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/></svg>
                        View
                    </button>
                    <button type="button" class="mi-menu-item" onclick="mi_closeMenus();mi_ledger(${i})">
                        <svg fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M9 17v-2m3 2v-4m3 4v-6m2 10H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                        Ledger Card
                    </button>
                    ${r.has_sales_register ? '' : `<button type="button" class="mi-menu-item" onclick="mi_closeMenus();mi_edit(${i})">
                        <svg fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/></svg>
                        Edit
                    </button>`}
                </div>
            </div>
        </td>
    </tr>`).join('');
}

function mi_pagination(p) {
    const { current_page = 1, last_page = 1, total = 0, per_page = MI_PAGE_SIZE } = p;
    mi_$('mi-from').textContent  = total > 0 ? (current_page - 1) * per_page + 1 : 0;
    mi_$('mi-to').textContent    = total > 0 ? Math.min(current_page * per_page, total) : 0;
    mi_$('mi-total').textContent = total;
    const box = mi_$('mi-pagination');
    if (last_page <= 1) { box.innerHTML = ''; return; }
    const pages = [];
    for (let i = Math.max(1, current_page - 2); i <= Math.min(last_page, current_page + 2); i++) {
        pages.push(`<button class="nha-pag-btn${i === current_page ? ' active' : ''}" onclick="mi_goTo(${i})">${i}</button>`);
    }
    box.innerHTML = `<button class="nha-pag-btn${current_page === 1 ? ' disabled' : ''}" onclick="mi_goTo(${current_page - 1})">‹</button>` + pages.join('')
        + `<button class="nha-pag-btn${current_page === last_page ? ' disabled' : ''}" onclick="mi_goTo(${current_page + 1})">›</button>`;
}
function mi_goTo(p) { if (p < 1) return; mi_page = p; mi_load(); }

/* ── Actions menu ── */
function mi_toggleMenu(btn) {
    const drop = btn.closest('.mi-menu').querySelector('.mi-menu-drop');
    const isOpen = drop.classList.contains('open');
    mi_closeMenus();
    if (isOpen) return;
    const r = btn.getBoundingClientRect();
    drop.style.top = (r.bottom + 4) + 'px';
    drop.style.right = (window.innerWidth - r.right) + 'px';
    drop.classList.add('open');
    btn.setAttribute('aria-expanded', 'true');
}
function mi_closeMenus() {
    document.querySelectorAll('.mi-menu-drop.open').forEach(d => d.classList.remove('open'));
    document.querySelectorAll('.mi-menu-trigger[aria-expanded="true"]').forEach(b => b.setAttribute('aria-expanded', 'false'));
}
document.addEventListener('click', e => { if (!e.target.closest('.mi-menu')) mi_closeMenus(); });
window.addEventListener('scroll', mi_closeMenus, true);

/* ── Ledger Card: the project as transferred (Disposable Area / Unit, Project Cost) less its DISPOSITIONS — the awards recorded to the Sales Register — = the Balance (the Area / Units and Total Amount of the list) ── */
let mi_lcData = null;
const mi_lcN = v => (v === null || v === undefined || v === '') ? '' : Number(v).toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
function mi_lcTable(d) {
    const t = d.totals || {}, mono = 'font-family:\'Courier New\',monospace;text-align:right;white-space:nowrap;', c = 'text-align:center;';
    const rows = (d.data || []).map(r => { const pr = v => (r.cancellation && v !== '') ? '(' + v + ')' : v; return `<tr>
        <td style="${c}white-space:nowrap;">${mi_esc(r.reference || '')}</td><td style="${c}">${r.units === null || r.units === undefined ? '' : mi_esc(r.units)}</td>
        <td style="${mono}">${mi_lcN(r.disposable_area)}</td><td style="${mono}">${mi_lcN(r.project_cost)}</td>
        <td style="${c}">${r.disposition_units === null || r.disposition_units === undefined ? '' : pr(mi_esc(r.disposition_units))}</td><td style="${mono}">${pr(mi_lcN(r.disposition_area))}</td><td style="${mono}">${pr(mi_lcN(r.disposition_cost))}</td>
        <td></td><td style="${mono}">${mi_lcN(r.balance_area)}</td><td style="${mono}">${mi_lcN(r.balance_cost)}</td>
        <td style="${mono}">${mi_lcN(r.cost_per_sqm)}</td></tr>`; }).join('');
    return `<table class="mi-lc-tbl"><thead>
        <tr><th rowspan="2">Reference</th><th rowspan="2">#</th><th rowspan="2">Disposable<br>Area/Unit</th><th rowspan="2">Project Cost</th><th colspan="3">Actual Disposition</th><th colspan="3">Balance</th><th rowspan="2">Cost/Sq. M.</th></tr>
        <tr><th>#</th><th>Area/Unit</th><th>Cost</th><th>#</th><th>Area/Unit</th><th>Cost</th></tr></thead>
        <tbody>${rows}<tr class="mi-lc-gap"><td colspan="11">&nbsp;</td></tr>
        <tr class="mi-lc-tot"><td style="${c}">TOTAL</td><td></td><td style="${mono}">${mi_lcN(t.disposable_area)}</td><td style="${mono}">${mi_lcN(t.project_cost)}</td>
            <td style="${c}">${mi_esc(t.disposition_units || 0)}</td><td style="${mono}">${mi_lcN(t.disposition_area || 0)}</td><td style="${mono}">${mi_lcN(t.disposition_cost || 0)}</td>
            <td></td><td style="${mono}">${mi_lcN(t.balance_area)}</td><td style="${mono}">${mi_lcN(t.balance_cost)}</td><td></td></tr></tbody></table>`;
}
async function mi_ledger(i) {
    const r = mi_rows[i];
    if (!r) return;
    window.PagePreloader?.show();
    try {
        const res  = await fetch(`${MI_API}/ledger-card?id=${encodeURIComponent(r.swa_id)}`, { credentials: 'same-origin', cache: 'no-store', headers: mi_authHeaders() });
        const json = await res.json();
        if (!json.success) throw new Error(json.message || 'Failed to load the Ledger Card.');
        mi_lcData = json;
        mi_lcPrint();   // straight to the print preview — no modal
        return;
        mi_$('mi-lc-body').innerHTML = `<div class="mi-lc-name">${mi_esc(String(json.meta.project_name || '').toUpperCase())}</div>${mi_lcTable(json)}
            <div class="mi-k" style="text-transform:none;letter-spacing:0;margin-top:10px;">The Balance is the Area / Units and Total Amount of the list: what is left of the project after the awards recorded to the Sales Register (once their JEV is approved).</div>`;
        mi_$('mi-lc-print').disabled = false;
        mi_$('mi-lc-overlay').classList.add('open');
    } catch (e) {
        alert(e.message);
    } finally {
        window.PagePreloader?.hide();
    }
}
function mi_lcPrint() {
    if (!mi_lcData) return;
    const win = window.open('', '_blank', 'width=1200,height=700,menubar=yes,toolbar=no,scrollbars=yes');
    if (!win) { alert('Pop-up blocked. Allow pop-ups for this site and try again.'); return; }
    const doc = win.document;
    doc.open();
    doc.write(`<!DOCTYPE html><html><head><meta charset="utf-8"><title>Ledger Card — ${mi_esc(mi_lcData.meta.project_name || '')}</title><style>
        html, body { margin:0; padding:0; background:#fff; }
        .tb { position:sticky; top:0; z-index:10; background:#0035A9; color:#fff; padding:10px 14px; display:flex; align-items:center; gap:12px; font-family:Arial, Helvetica, sans-serif; }
        .tb .hint { flex:1; font-size:.82rem; opacity:.9; }
        .tb button { padding:6px 16px; border:1px solid #fff; background:#fff; color:#0035A9; font-weight:600; border-radius:4px; cursor:pointer; font-size:.85rem; }
        .tb button.s { background:transparent; color:#fff; }
        @page { size:A4 landscape; margin:10mm; }
        body { font-family:Arial, Helvetica, sans-serif; color:#000; }
        .wrap { padding:10mm 12mm; }
        .nm { border:1px solid #000; border-bottom:0; padding:14px 14px 30px; font-size:15pt; font-weight:700; }
        table { width:100%; border-collapse:collapse; font-size:9pt; }
        th, td { border:1px solid #000; padding:5px 8px; }
        th { font-weight:700; text-align:center; }
        .mi-lc-tot td { font-weight:700; }
        @media print { .no-print { display:none !important; } .wrap { padding:0; } }
    </style></head><body>
        <div class="tb no-print"><span class="hint">Ledger Card. Click Print to print it or save it as PDF.</span><button type="button" onclick="window.print()">Print</button><button type="button" class="s" onclick="window.close()">Close</button></div>
        <div class="wrap"><div class="nm">${mi_esc(String(mi_lcData.meta.project_name || '').toUpperCase())}</div>${mi_lcTable(mi_lcData).replace('class="mi-lc-tbl"', '')}</div>
    </body></html>`);
    doc.close();
}
/* ── Edit: the Project Code (= the reference number typed with the MOA) ── */
let mi_editRow = null;
function mi_edit(i) {
    const r = mi_rows[i];
    if (!r) return;
    mi_editRow = r;
    mi_$('mi-edit-title').textContent = 'Edit Project Code — ' + (r.swa_number || '');
    mi_$('mi-edit-proj').textContent = r.project_name || '';
    mi_$('mi-edit-code').value = r.reference_number || '';
    mi_$('mi-edit-err').style.display = 'none';
    mi_$('mi-edit-overlay').classList.add('open');
    mi_$('mi-edit-code').focus();
}
function mi_closeEdit() { mi_$('mi-edit-overlay').classList.remove('open'); }
async function mi_saveEdit() {
    const code = mi_$('mi-edit-code').value.trim(), err = mi_$('mi-edit-err'), btn = mi_$('mi-edit-save');
    if (!code) { err.textContent = 'Enter the Project Code.'; err.style.display = 'block'; mi_$('mi-edit-code').focus(); return; }
    btn.disabled = true;
    window.PagePreloader?.show();
    try {
        const res  = await fetch(`${MI_API}/reference-save?id=${encodeURIComponent(mi_editRow.swa_id)}`, { method: 'POST', credentials: 'same-origin', headers: mi_authHeaders({ 'Content-Type': 'application/json' }), body: JSON.stringify({ reference_number: code }) });
        const json = await res.json();
        if (!json.success) throw new Error(json.message || 'Failed to save.');
        mi_closeEdit();
        mi_load();
    } catch (e) {
        err.textContent = e.message; err.style.display = 'block';
    } finally {
        btn.disabled = false;
        window.PagePreloader?.hide();
    }
}
/* ── View window ── */
function mi_view(i) {
    const r = mi_rows[i];
    if (!r) return;
    const kv = (k, v) => `<div><div class="mi-k">${k}</div><div class="mi-v">${v}</div></div>`;
    mi_$('mi-view-title').textContent = 'Merchandise Inventory — ' + (r.project_name || r.swa_number || '');
    mi_$('mi-view-body').innerHTML = `
        <div class="mi-card"><h4>Project</h4><div class="mi-grid">
            ${kv('RFA No.', mi_dash(r.rfa_number))}${kv('SWA No.', mi_dash(r.swa_number))}
            ${kv('Book of Accounts', mi_dash(r.book_name))}${kv('Regional Office / District Office', mi_dash(r.requesting_office))}
            ${kv('Project Code', mi_dash(r.reference_number))}${kv('Name of Project', mi_dash(r.project_name))}
            ${kv('Program', mi_dash(r.program_name))}${kv('Location', mi_dash(r.location))}
            ${kv('Contractor', mi_dash(r.contractor))}${kv('Contract', mi_dash(r.contract))}
            ${kv('TCT Number', mi_dash(r.tct_number))}
        </div></div>
        <div class="mi-card"><h4>Inventory</h4><div class="mi-grid">
            ${kv('Category', mi_dash(r.category))}${kv('Transfer JEV', mi_dash(r.transfer_jev_no))}
            ${kv('Area in SQM / Units', (v => v === null || v === undefined || v === '' ? '—' : Number(v).toLocaleString('en-PH', { maximumFractionDigits: 2 }) + ' sq.m.')(r.total_land_area))}${kv('Total Amount (transferred)', '<strong>' + mi_money(r.total_amount) + '</strong>')}
            ${kv('Cost Per Sqm / Unit', mi_orDash(r.cost_per_unit))}${kv('Date Transferred', mi_dash(r.transfer_date))}
        </div></div>`;
    mi_$('mi-overlay').classList.add('open');
}
function mi_closeView() { mi_$('mi-overlay').classList.remove('open'); }

/* ── wiring ── */
(function () {
    const run = () => {
        mi_$('mi-refresh').addEventListener('click', () => mi_load());
        const search = mi_$('mi-filter-search'), clear = mi_$('mi-search-clear');
        search.addEventListener('input', () => {
            clear.hidden = !search.value;
            clearTimeout(mi_timer);
            mi_timer = setTimeout(() => { mi_page = 1; mi_load(); }, 300);
        });
        clear.addEventListener('click', () => { search.value = ''; clear.hidden = true; mi_page = 1; mi_load(); });
        ['mi-lc-close', 'mi-lc-close2'].forEach(id => mi_$(id).addEventListener('click', () => mi_$('mi-lc-overlay').classList.remove('open')));
        mi_$('mi-lc-print').addEventListener('click', mi_lcPrint);
        ['mi-edit-close', 'mi-edit-cancel'].forEach(id => mi_$(id).addEventListener('click', mi_closeEdit));
        mi_$('mi-edit-save').addEventListener('click', mi_saveEdit);
        mi_$('mi-edit-code').addEventListener('keydown', e => { if (e.key === 'Enter') { e.preventDefault(); mi_saveEdit(); } });
        ['mi-view-close', 'mi-view-close2'].forEach(id => mi_$(id).addEventListener('click', mi_closeView));
        mi_$('mi-overlay').addEventListener('click', e => { if (e.target === mi_$('mi-overlay')) mi_closeView(); });
        document.addEventListener('keydown', e => { if (e.key === 'Escape') { mi_closeView(); mi_closeEdit(); mi_$('mi-lc-overlay').classList.remove('open'); } });
        let salesTimer = null;
        const salesPick = (b, on) => { b.checked = on; if (on) mi_salesSel.set(b.dataset.code, b.dataset.project || ''); else mi_salesSel.delete(b.dataset.code); };
        mi_$('mi-sales-tbody').addEventListener('change', e => { const b = e.target.closest('.mi-sales-chk'); if (!b) return; salesPick(b, b.checked); mi_salesSyncSel(); });
        mi_$('mi-sales-tbody').addEventListener('click', e => {      // a click on the row (not on the box itself) ticks / unticks it
            if (e.target.closest('.mi-sales-chk') || e.target.closest('a, button')) return;
            const tr = e.target.closest('tr.mi-sales-row'), b = tr && tr.querySelector('.mi-sales-chk');
            if (b && !b.disabled) { salesPick(b, !b.checked); mi_salesSyncSel(); }
        });
        mi_$('mi-sales-all').addEventListener('change', e => { document.querySelectorAll('#mi-sales-tbody .mi-sales-chk:not(:disabled)').forEach(b => salesPick(b, e.target.checked)); mi_salesSyncSel(); });
        mi_$('mi-sales-record').addEventListener('click', mi_salesRecord);
        ['mi-sr-close', 'mi-sr-cancel'].forEach(id => mi_$(id).addEventListener('click', mi_srClose));
        ['mi-cx-close', 'mi-cx-cancel'].forEach(id => mi_$(id).addEventListener('click', mi_cxClose));
        mi_$('mi-adj-record').addEventListener('click', mi_adjRecord);
        const adjPick = (b, on) => { if (on) { mi_adjSel.set(b.dataset.code, b.dataset.project || ''); if (b.dataset.amount === '0') mi_adjNoAmt.add(b.dataset.code); } else { mi_adjSel.delete(b.dataset.code); mi_adjNoAmt.delete(b.dataset.code); } b.checked = on; };
        mi_$('mi-adj-tbody').addEventListener('change', e => { const b = e.target.closest('.mi-adj-chk'); if (!b) return; adjPick(b, b.checked); mi_adjSyncSel(); });
        mi_$('mi-adj-tbody').addEventListener('click', e => { if (e.target.closest('.mi-adj-chk') || e.target.closest('a, button')) return; const b = e.target.closest('tr') && e.target.closest('tr').querySelector('.mi-adj-chk'); if (b) { adjPick(b, !b.checked); mi_adjSyncSel(); } });
        mi_$('mi-adj-thead').addEventListener('change', e => { if (e.target.id !== 'mi-adj-all') return; document.querySelectorAll('#mi-adj-tbody .mi-adj-chk').forEach(b => adjPick(b, e.target.checked)); mi_adjSyncSel(); });
        const salesProject = () => { mi_salesPage = 1; mi_salesSel.clear(); mi_salesAuto = mi_$('mi-sales-project').value.trim() !== ''; mi_salesLoad(); };
        mi_$('mi-sales-project').addEventListener('change', salesProject);
        mi_$('mi-sales-project').addEventListener('keydown', e => { if (e.key === 'Enter') { e.preventDefault(); salesProject(); } });
        const adjGo = () => { mi_adjPage = 1; mi_adjLoad(); };
        let adjTimer = null;
        const adjTypes = [{ value: 'CANCELLATION', label: 'Cancellation' }, { value: 'AREA_INCREASE', label: 'Area Increase' }, { value: 'AREA_DECREASE', label: 'Area Decrease' }, { value: 'PRICE_INCREASE', label: 'Price Increase' }, { value: 'PRICE_DECREASE', label: 'Price Decrease' }, { value: '', label: 'All types' }];
        mi_adjCombo('mi-adj-type-fc', 'mi-adj-type-text', {
            options: () => adjTypes, current: () => mi_$('mi-adj-type').value,
            sync: () => { mi_$('mi-adj-type-text').value = (adjTypes.find(t => t.value === mi_$('mi-adj-type').value) || adjTypes[0]).label; },
            pick: o => { mi_$('mi-adj-type').value = o ? o.value : ''; mi_$('mi-adj-type-text').value = (adjTypes.find(t => t.value === mi_$('mi-adj-type').value) || adjTypes[adjTypes.length - 1]).label; adjGo(); }
        });
        mi_adjCombo('mi-adj-project-fc', 'mi-adj-project', {
            all: 'All projects', free: true, current: () => mi_$('mi-adj-project').value.trim(),
            options: () => mi_projList.map(p => ({ value: p.project_code, label: p.project_code + ' — ' + (p.project_name || '') })),
            pick: o => { mi_$('mi-adj-project').value = o ? o.value : ''; adjGo(); }
        });
        mi_$('mi-adj-project').addEventListener('change', adjGo);
        mi_$('mi-adj-project').addEventListener('keydown', e => { if (e.key === 'Enter') { e.preventDefault(); adjGo(); } });
        mi_$('mi-adj-search').addEventListener('input', () => { clearTimeout(adjTimer); adjTimer = setTimeout(adjGo, 300); });
        mi_$('mi-sales-search').addEventListener('input', () => { clearTimeout(salesTimer); salesTimer = setTimeout(() => { mi_salesPage = 1; mi_salesLoad(); }, 300); });
        mi_fcBuild();
        mi_loadFilterOptions();
        const q0 = new URLSearchParams(window.location.search).get('q');               // ?q= (from the Work-In-Process page): the project that was transferred
        if (q0) { search.value = q0; clear.hidden = false; }
        mi_loadTabs();                                       // opens the first tab (or ?tab=), which loads the list
    };
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', run); else run();
})();
</script>
<?php
// Print JEV (the Sales Register pro-forma) -> the shared print preview (prp_open + prp_jevFromProforma), as in the IAR module.
include_once __DIR__ . '/readone/print-preview-readone.php';
?>
