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
#mi-root #mi-up-modal.mi-up-full { width:100vw !important; max-width:100vw !important; height:100vh !important; max-height:100vh !important; border-radius:0 !important; display:flex; flex-direction:column; }   /* the preview of the file: the whole page */
#mi-root #mi-up-modal.mi-up-full .nha-modal-body { flex:1; overflow:auto; min-height:0; }
#mi-root #mi-up-modal.mi-up-full #mi-up-prev .mi-up-scroll { max-height:calc(100vh - 380px) !important; }
#mi-root #mi-sr-overlay .nha-modal { width:100vw !important; max-width:100vw !important; height:100vh !important; max-height:100vh !important; border-radius:0 !important; }   /* the whole page, like the Asset Disposal pro-forma */
.mi-st { font-size:var(--fs-xs, 11px); font-weight:700; text-transform:uppercase; letter-spacing:.04em; color:var(--afims-text-muted, #62657E); }
.mi-st-gap { margin-bottom:10px; }
.mi-dpg-head { display:flex; align-items:center; justify-content:space-between; gap:8px; margin-bottom:10px; }
.mi-dpg-note { margin-top:8px; font-size:11px; color:var(--afims-text-muted, #62657E); }
.mi-srg { display:grid; grid-template-columns:minmax(0, 7fr) minmax(0, 5fr); gap:18px; align-items:start; }
.mi-srg-l { border:1px solid var(--afims-border, #E4ECF2); border-radius:10px; padding:16px; min-width:0; }
.mi-srg-sch { width:100%; height:calc(100vh - 230px); min-height:420px; border:1px solid var(--afims-border, #E4ECF2); border-radius:8px; background:#fff; }
@media (max-width:900px) { .mi-srg { grid-template-columns:1fr; } }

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
            <button id="mi-sales-upload" type="button" class="nha-btn-hdr" style="display:none;" title="Upload an Excel file — you choose its category (Sales Register, Cancellation of Sales, Change in TSP / Lot Area or other adjustment); its lines are parked until you create the JEV">
                <svg width="13" height="13" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M4 16v2a2 2 0 002 2h12a2 2 0 002-2v-2M16 8l-4-4m0 0L8 8m4-4v12"/></svg>
                Upload
            </button>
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

    <!-- ── SALES REGISTER TAB: the monthly Sales Register (Excel) is uploaded (POST /sales-register/upload); its lines are PARKED here until the JEV is created ── -->
    <!-- ── ACCOUNTING ENTRIES of a created JEV: opened by clicking its JEV No. in the Sales Register list ── -->
    <div class="nha-overlay" id="mi-ent-overlay">
        <div class="nha-modal u-modal-lg">
            <div class="nha-modal-hdr">
                <h3 id="mi-ent-title">Accounting Entry</h3>
                <button type="button" class="nha-modal-close" id="mi-ent-close" aria-label="Close">&times;</button>
            </div>
            <div class="nha-modal-body" id="mi-ent-body"></div>
            <div class="nha-modal-foot">
                <button type="button" class="nha-btn nha-btn-ghost" id="mi-ent-cancel">Close</button>
            </div>
        </div>
    </div>
    <div id="mi-sales-pane" style="display:none;">
        <div class="nha-filters no-print">
            <div class="nha-filter-row">
                <div class="nha-filter-group">
                    <label class="nha-filter-label" for="mi-sales-kind">Type of Receivable</label>
                    <select id="mi-sales-kind" class="nha-filter-input">
                        <option value="ALL">All Categories</option>
                        <option value="SR" selected>Sales Register</option>
                        <option value="CX">Cancellation of Sales</option>
                        <option value="TSP">Change in TSP / Lot Area</option>
                        <option value="ADJ">Other Adjustment</option>
                        <option value="RB">Rebates Transaction</option>
                    </select>
                </div>
                <div class="nha-filter-group">
                    <label class="nha-filter-label" for="mi-sales-month">Reported Month</label>
                    <select id="mi-sales-month" class="nha-filter-input"><option value="">All months</option></select>
                </div>
                <div class="nha-filter-group">
                    <label class="nha-filter-label" for="mi-sales-status">Status</label>
                    <select id="mi-sales-status" class="nha-filter-input">
                        <option value="parked">Parked (no JEV yet)</option>
                        <option value="flagged">Flagged (repeated SR no.)</option>
                        <option value="recorded">Recorded (JEV created)</option>
                        <option value="all">All</option>
                    </select>
                </div>
                <div class="nha-filter-group nha-filter-group-search">
                    <label class="nha-filter-label">Search</label>
                    <div class="nha-filter-search-wrap">
                        <svg class="nha-filter-search-icon" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>
                        <input type="text" id="mi-sales-search" class="nha-filter-input" placeholder="Search project, SR ref. no., region">
                    </div>
                </div>
                <div class="nha-filter-group" style="align-self:flex-end;">
                    <button type="button" id="mi-sales-generate" class="nha-btn nha-btn-primary" style="display:inline-flex;align-items:center;justify-content:center;text-align:center;width:auto;min-width:200px;white-space:nowrap;" title="Preview the report of the filter above, then print it">Generate Sales Register</button>
                </div>
            </div>
        </div>
        <div class="nha-summary no-print" id="mi-sales-cards" style="grid-template-columns:repeat(4, minmax(0, 1fr));display:none;">
            <div class="nha-sc nha-sc-navy"><div class="nha-sc-top"><div><div class="nha-sc-label">Lines</div><div class="nha-sc-val" id="mi-sales-k-lots">—</div></div></div><p class="nha-kpi-sub">Of the filter below</p></div>
            <div class="nha-sc nha-sc-amber"><div class="nha-sc-top"><div><div class="nha-sc-label">Accounts</div><div class="nha-sc-val" id="mi-sales-k-acct">—</div></div></div><p class="nha-kpi-sub">No. of accounts sold</p></div>
            <div class="nha-sc nha-sc-green"><div class="nha-sc-top"><div><div class="nha-sc-label">Area</div><div class="nha-sc-val" id="mi-sales-k-area">—</div></div></div><p class="nha-kpi-sub">sq.m. sold</p></div>
            <div class="nha-sc nha-sc-teal"><div class="nha-sc-top"><div><div class="nha-sc-label" id="mi-sales-k-pricelbl">Installment Receivables</div><div class="nha-sc-val" id="mi-sales-k-price">—</div></div></div><p class="nha-kpi-sub" id="mi-sales-k-pricesub">1-03-01-270 (debit)</p></div>
        </div>
        <div class="nha-table-wrap">
            <div class="nha-tbl-scroll">
                <table class="nha-tbl">
                    <thead id="mi-sales-thead"></thead>
                    <tbody id="mi-sales-tbody"><tr><td colspan="12"><div class="nha-loader"><div class="nha-spinner-sm"></div> Loading…</div></td></tr></tbody>
                </table>
            </div>
            <div class="nha-pag-wrap">
                <span class="nha-pag-info"><select id="mi-sales-size" class="nha-filter-input" style="width:auto;padding:2px 6px;margin-right:8px;" title="Entries per page"><option value="20">20</option><option value="50">50</option><option value="100">100</option><option value="5000">Show all</option></select>Showing <strong><span id="mi-sales-from">0</span>–<span id="mi-sales-to">0</span></strong> of <strong><span id="mi-sales-total">0</span></strong> <strong id="mi-sales-sel" style="margin-left:12px;color:var(--afims-primary, #0035A9);"></strong></span>
                <div id="mi-sales-pagination" class="nha-pag-btns"></div>
            </div>
            <div class="no-print" style="display:flex;align-items:center;justify-content:flex-end;gap:14px;flex-wrap:wrap;padding:12px 16px;border-top:1px solid var(--afims-border, #E4ECF2);">
                <div id="mi-sales-msg" style="font-size:13px;color:var(--afims-text-secondary, #5B5E73);margin-right:auto;">Upload the month's Sales Register, then tick the lines of the month (one or several projects; or click a row) to create the JEV.</div>
                <button type="button" id="mi-sales-remove" class="nha-btn nha-btn-ghost" disabled title="Remove the ticked parked lines (e.g. a wrong upload)">Remove selected</button>
                <button type="button" id="mi-sales-record" class="nha-btn nha-btn-primary" disabled>Create JEV for selected lines</button>
            </div>
        </div>
    </div>
    <!-- ── UPLOAD WINDOW: the category of the Excel file, then the file (POST /sales-register/upload) ── -->
    <div class="nha-overlay" id="mi-up-overlay">
        <div class="nha-modal" id="mi-up-modal" style="max-width:480px;width:98vw;">
            <div class="nha-modal-hdr">
                <h3>Upload Excel File</h3>
                <button type="button" class="nha-modal-close" id="mi-up-close" aria-label="Close">&times;</button>
            </div>
            <div class="nha-modal-body">
                <label class="nha-filter-label" for="mi-up-kind">Category <span style="color:#DC2626;">*</span></label>
                <select id="mi-up-kind" class="nha-filter-input" style="width:100%;box-sizing:border-box;">
                    <option value="SR">Sales Register</option>
                    <option value="CX">Cancellation of Sales</option>
                    <option value="TSP">Change in TSP / Lot Area</option>
                    <option value="ADJ">Other Adjustment</option>
                        <option value="RB">Rebates Transaction</option>
                </select>
                <div id="mi-up-hint" class="mi-k" style="text-transform:none;letter-spacing:0;margin:6px 0 14px;font-size:12px;"></div>
                <label class="nha-filter-label" for="mi-up-file">Excel file (.xlsx) <span style="color:#DC2626;">*</span></label>
                <input type="file" id="mi-up-file" accept=".xlsx" class="nha-filter-input" style="width:100%;box-sizing:border-box;">
                <div id="mi-up-prev" style="display:none;margin-top:12px;"></div>
                <div id="mi-up-err" style="display:none;margin-top:10px;padding:8px 12px;border-radius:8px;background:#FEE2E2;color:#991B1B;font-size:12px;font-weight:600;"></div>
            </div>
            <div class="nha-modal-foot">
                <button type="button" class="nha-btn nha-btn-ghost" id="mi-up-cancel">Cancel</button>
                <button type="button" class="nha-btn nha-btn-primary" id="mi-up-go">Upload</button>
            </div>
        </div>
    </div>
    <!-- ── SELECT THE RESPONSIBILITY CENTERS before the lines are parked: the sales of the file whose RC is not in the Responsibility Codes ── -->
    <div class="nha-overlay" id="mi-rcs-overlay">
        <div class="nha-modal" style="max-width:1500px;width:98vw;">
            <div class="nha-modal-hdr">
                <h3>Select the Responsibility Center</h3>
                <button type="button" class="nha-modal-close" id="mi-rcs-close" aria-label="Close">&times;</button>
            </div>
            <div class="nha-modal-body">
                <div id="mi-rcs-hint" class="mi-k" style="text-transform:none;letter-spacing:0;margin-bottom:10px;font-size:13px;"></div>
                <div style="display:flex;gap:8px;align-items:center;margin-bottom:10px;"><label class="nha-filter-label" for="mi-rcs-all" style="margin:0;">Same RC for all:</label><input type="text" id="mi-rcs-all" data-rcsearch="1" autocomplete="off" placeholder="Search RC name or code…" class="nha-filter-input" style="min-width:340px;font-size:14px;"><datalist id="mi-rc-dl"></datalist></div>
                <div style="max-height:62vh;overflow:auto;">
                    <style>#mi-rcs-overlay th,#mi-rcs-overlay td{padding:10px 14px;white-space:nowrap;vertical-align:middle;font-size:14px;}#mi-rcs-overlay th{font-size:12.5px;}#mi-rcs-overlay td.mi-wrap{white-space:normal;min-width:200px;}</style>
                    <table class="nha-table" style="width:100%;"><thead><tr><th>Project</th><th>Project Code</th><th>Sales Register No.</th><th>Date of Sale</th><th>Area</th><th>Receivable</th><th>RC in the file</th><th>Responsibility Center <span style="color:#DC2626;">*</span></th></tr></thead><tbody id="mi-rcs-tbody"></tbody></table>
                </div>
            </div>
            <div class="nha-modal-foot">
                <button type="button" class="nha-btn nha-btn-ghost" id="mi-rcs-cancel">Cancel</button>
                <button type="button" class="nha-btn nha-btn-primary" id="mi-rcs-go" disabled>Upload and park</button>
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
                <input type="text" id="mi-edit-code" class="nha-filter-input" maxlength="100" autocomplete="off" placeholder="The reference number of the MOA" style="width:100%;box-sizing:border-box;">
                <div id="mi-edit-err" style="display:none;margin-top:10px;padding:8px 12px;border-radius:8px;background:#FEE2E2;color:#991B1B;font-size:12px;font-weight:600;"></div>
            </div>
            <div class="nha-modal-foot">
                <button type="button" class="nha-btn nha-btn-ghost" id="mi-edit-cancel">Cancel</button>
                <button type="button" class="nha-btn nha-btn-primary" id="mi-edit-save">Save</button>
            </div>
        </div>
    </div>
    <!-- ── RECORD SELECTED AWARDS TO SALES REGISTER: the pro-forma JEV (POST /sales-register/proforma, /sales-register/record) ── -->
    <div class="nha-overlay" id="mi-sr-overlay">
        <div class="nha-modal u-modal-lg">
            <div class="nha-modal-hdr">
                <h3 id="mi-sr-title">Create JEV — Sales Register</h3>
                <button type="button" class="nha-modal-close" id="mi-sr-close" aria-label="Close">&times;</button>
            </div>
            <div class="nha-modal-body" id="mi-sr-body"></div>
            <div class="nha-modal-foot">
                <button type="button" class="nha-btn nha-btn-ghost" id="mi-sr-cancel">Close</button>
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

/* ── Accounting Entries tab: the JEVs created from the uploaded lines (like the Depreciation Entries of Fixed Assets): Period, JEV No., Date, Particulars, Status, View ── */
const MI_JEV_STATUS = { DRAFT: 'Draft', FOR_SECTION_CHIEF: 'For Section Chief', FOR_DIVISION_MANAGER: 'For Division Manager', FOR_DEPARTMENT_MANAGER: 'For Department Manager', APPROVED: 'Approved', POSTED: 'Posted', REVERSED: 'Reversed' };
const mi_jevChip = st => { const ok = ['APPROVED', 'POSTED'].includes(st); return '<span style="display:inline-block;padding:2px 9px;border-radius:999px;font-size:11px;font-weight:700;background:' + (ok ? '#DCF1E3;color:#166534' : '#FEF3C7;color:#92400E') + ';">' + mi_esc(MI_JEV_STATUS[st] || st || '—') + '</span>'; };
let mi_entJev = null;
/* clicking the created JEV of a Sales Register line: its accounting entries (GET /voucher/journal-entry/{id}) */
async function mi_jevOpen(jevId, period, type) {
    const pm = /^(\d{4})-(\d{2})$/.exec(period || ''), r = { jev_id: jevId, period: pm ? new Date(Number(pm[1]), Number(pm[2]) - 1, 1).toLocaleString('en-US', { month: 'long', year: 'numeric' }).toUpperCase() : (period || '—'), type: type || '—' };
    if (!jevId) return;
    window.PagePreloader?.show();
    try {
        const res  = await fetch(MI_API.replace(/\/infra-iar$/, '') + '/voucher/journal-entry/' + encodeURIComponent(r.jev_id), { credentials: 'same-origin', headers: mi_authHeaders() });
        const json = await res.json();
        if (!json.success) throw new Error(json.message || 'Failed to load the Journal Entry Voucher.');
        const j = json.data, kv = (k, v) => `<div><div class="mi-k">${k}</div><div class="mi-v">${v}</div></div>`;
        mi_entJev = j;
        const lines = (j.lines || []).map(l => `<tr><td style="white-space:nowrap;">${mi_dash(l.account_code)}</td><td>${mi_dash(l.account_title)}</td><td style="text-align:right;white-space:nowrap;">${Number(l.debit) ? mi_money(l.debit) : ''}</td><td style="text-align:right;white-space:nowrap;">${Number(l.credit) ? mi_money(l.credit) : ''}</td></tr>`).join('');
        mi_$('mi-ent-title').textContent = 'Accounting Entry — ' + (j.jev_no || '');
        mi_$('mi-ent-body').innerHTML = `
            <div class="mi-card"><h4>Journal Entry Voucher</h4><div class="mi-grid">
                ${kv('JEV No.', mi_dash(j.jev_no))}${kv('Approval', mi_jevChip(j.jev_status))}
                ${kv('Book of Accounts', mi_dash(j.book_name))}${kv('Date', mi_dash(String(j.jev_date || '').split('T')[0]))}
                ${kv('Type of Receivable', mi_dash(r.type))}${kv('Period', mi_dash(r.period))}
            </div><div style="margin-top:12px;">${kv('Particulars', mi_dash(j.particulars))}</div></div>
            <div class="mi-card"><h4>Accounting Entries</h4>
                <div class="nha-tbl-scroll"><table class="nha-tbl"><thead><tr><th>Account Code</th><th>Account Title</th><th style="text-align:right;">Debit (₱)</th><th style="text-align:right;">Credit (₱)</th></tr></thead>
                <tbody>${lines || '<tr><td colspan="4">No lines.</td></tr>'}</tbody>
                <tfoot><tr><td colspan="2" style="text-align:right;font-weight:700;">Total</td><td style="text-align:right;font-weight:700;">${mi_money(j.total_debit)}</td><td style="text-align:right;font-weight:700;">${mi_money(j.total_credit)}</td></tr></tfoot></table></div>
                <div style="text-align:right;margin-top:12px;"><button type="button" class="nha-btn-act" onclick="mi_entPrint()">Print JEV</button></div>
            </div>`;
        mi_$('mi-ent-overlay').classList.add('open');
    } catch (e) {
        mi_salesWarn('Cannot open the entry', e.message);
    } finally {
        window.PagePreloader?.hide();
    }
}
function mi_entPrint() {
    const j = mi_entJev;
    if (!j) return;
    if (typeof prp_open !== 'function') { alert('The print preview is not available on this page.'); return; }
    const rows = (j.lines || []).map(l => ({ code: l.account_code, title: l.account_title, debit: Number(l.debit) || 0, credit: Number(l.credit) || 0 }));
    prp_open(prp_jevFromProforma('', { rfa_number: '', draft: { rows, particulars: String(j.particulars || '').trim() }, print_particulars: String(j.particulars || '').trim(), jev_no: j.jev_no, jev_date: String(j.jev_date || '').split('T')[0] }), { type: 'JEV' });
}
/* ── Sales Register tab: the monthly Sales Register (Excel) is UPLOADED (POST /sales-register/upload) and its lines are PARKED (GET /sales-register/lines) until the JEV is created ── */
const MI_SALES = 'SALES', MI_SR_API = MI_API.replace(/\/infra-iar$/, '') + '/sales-register';
let mi_salesPage = 1, mi_salesSeq = 0, mi_salesLimit = 20;   // lines per page: 20 / 50 / 100 / all (5000)
const mi_salesKind = () => mi_$('mi-sales-kind').value || 'SR';
const MI_KINDS = { SR: 'Sales Register', CX: 'Cancellation of Sales', TSP: 'Change in TSP / Lot Area', ADJ: 'Other Adjustment', RB: 'Rebates Transaction' };
const mi_salesRb = () => mi_salesKind() === 'RB';
const mi_salesFlat = () => mi_salesKind() === 'TSP' || mi_salesKind() === 'ADJ';
const MI_TH_REC = '<tr><th style="text-align:center;">PERIOD</th><th style="text-align:center;">JEV NO.</th><th style="text-align:center;">DATE</th><th>TYPE OF <br> RECEIVABLE</th><th>PARTICULARS</th><th style="text-align:center;">STATUS</th><th>Actions</th></tr>';
const MI_TH_ALL = '<tr><th>TYPE OF <br> RECEIVABLE</th><th>PROJECT</th><th>SR REF. NO. / <br> COMMON CODE</th><th>DATE</th><th>NO. OF <br> ACCT.</th><th style="text-align:right;">AREA</th><th style="text-align:right;">INSTALLMENT RECEIVABLES / <br> TOTAL SELLING PRICE</th><th>MONTH</th><th>STATUS</th><th>SELECT <br> <input type="checkbox" id="mi-sales-all" title="Select / clear the parked lines of this page"></th></tr>';
const mi_salesKinds = new Map();   // line id → its category (a JEV is of ONE category)
const mi_salesFlagged = new Set();   // ticked lines whose SR number is used by more than one sale
function mi_salesPickBox(b, on) { b.checked = on; if (on) { mi_salesSel.set(b.dataset.id, b.dataset.project || ''); mi_salesKinds.set(b.dataset.id, b.dataset.kind || mi_salesKind()); b.dataset.flag === '1' ? mi_salesFlagged.add(b.dataset.id) : mi_salesFlagged.delete(b.dataset.id); } else { mi_salesSel.delete(b.dataset.id); mi_salesKinds.delete(b.dataset.id); mi_salesFlagged.delete(b.dataset.id); } }
const mi_selKind = () => { const k = [...new Set([...mi_salesKinds.values()])]; return k.length === 1 ? k[0] : (k.length ? 'MIXED' : mi_salesKind()); };   // the flat-table workbooks (one row per lot)
const MI_TH_SR = '<tr><th>TYPE OF <br> RECEIVABLE</th><th>RECORDED PERIOD <br> (MONTH YEAR)</th><th>PROJECT</th><th>REFERENCE # <br> (PROJECT CODE)</th><th>RESPONSIBILITY <br> CENTER</th><th>SALES REGISTER <br> REF. NO.</th><th>DATE OF SALE</th><th>NO. OF <br> ACCOUNTS</th><th style="text-align:right;">AREA</th><th style="text-align:right;">INSTALLMENT SALES <br> RECEIVABLES <br> 1-03-01-270 (DR)</th><th style="text-align:right;">LAND <br> 1-04-01-010-01 (CR)</th><th style="text-align:right;">BLDG. <br> 1-04-01-010-02 (CR)</th><th style="text-align:right;">PROFIT ON SALE <br> 2-05-01-990-01 (CR)</th><th>STATUS</th><th>SELECT <br> <input type="checkbox" id="mi-sales-all" title="Select / clear the parked lines of this page"></th></tr>';
const MI_TH_RB = '<tr><th>TYPE OF <br> RECEIVABLE</th><th>RECORDED PERIOD <br> (MONTH YEAR)</th><th>PROJECT</th><th>PROJECT CODE</th><th>RESPONSIBILITY <br> CENTER</th><th>DATE</th><th>NO. OF <br> RECORDS</th><th style="text-align:right;">1/2 AMORT REBATE <br> 5-05-05-020-01 (DR)</th><th style="text-align:right;">20% REBATES <br> 5-05-05-020-02 (DR)</th><th style="text-align:right;">LOANS RECEIVABLE <br> HOUSE AFP/PNP <br> 1-03-01-280 (CR)</th><th style="text-align:right;">LOANS RECEIVABLE <br> LOT AFP/PNP <br> 1-03-01-280 (CR)</th><th style="text-align:right;">INSTALLMENT SALES <br> RECEIVABLE <br> 1-03-01-270 (CR)</th><th style="text-align:right;">LOANS RECEIVABLE <br> HML-CAIP <br> 1-03-01-280 (CR)</th><th style="text-align:right;">LOANS RECEIVABLE <br> LOT-CAIP <br> 1-03-01-280 (CR)</th><th>STATUS</th><th>SELECT <br> <input type="checkbox" id="mi-sales-all" title="Select / clear the parked lines of this page"></th></tr>';
const MI_TH_FLAT = '<tr><th>TYPE OF <br> RECEIVABLE</th><th>PROJECT</th><th>COMMON CODE</th><th>AWARDEE</th><th>PHASE / BLOCK / LOT</th><th>DATE OF <br> SALES REGISTER</th><th style="text-align:right;">AREA</th><th style="text-align:right;">TOTAL SELLING <br> PRICE</th><th style="text-align:right;">CDFS - LAND</th><th style="text-align:right;">CDFS - BLDG.</th><th style="text-align:right;">GROSS PROFIT <br> ON SALE</th><th style="text-align:right;">PRIOR YEARS\' <br> ADJUSTMENTS</th><th style="text-align:right;">ADJUSTMENTS <br> AMOUNT - TSP</th><th>MONTH</th><th>STATUS</th><th>SELECT <br> <input type="checkbox" id="mi-sales-all" title="Select / clear the parked lines of this page"></th></tr>';
function mi_salesHead() {   // the columns of the chosen Category
    mi_$('mi-sales-generate').textContent = mi_salesRb() ? 'Generate Rebates Transaction' : 'Generate Sales Register';
    mi_$('mi-sales-thead').innerHTML = mi_salesKind() === 'ALL' ? MI_TH_ALL : (mi_salesRb() ? MI_TH_RB : (mi_salesFlat() ? MI_TH_FLAT : MI_TH_SR));
    mi_$('mi-sales-all').addEventListener('change', e => { document.querySelectorAll('#mi-sales-tbody .mi-sales-chk:not(:disabled)').forEach(b => mi_salesPickBox(b, e.target.checked)); mi_salesSyncSel(); });
}
const mi_salesSel = new Map();                          // line id → its project: the parked lines ticked (kept while paging)
function mi_salesSyncSel() {
    const boxes = [...document.querySelectorAll('#mi-sales-tbody .mi-sales-chk')], all = mi_$('mi-sales-all');
    if (all) { all.checked = boxes.length > 0 && boxes.every(b => b.checked); all.indeterminate = boxes.some(b => b.checked) && !all.checked; }
    mi_$('mi-sales-sel').textContent = mi_salesSel.size ? mi_salesSel.size + ' selected' : '';
    mi_$('mi-sales-record').disabled = mi_salesSel.size === 0;
    mi_$('mi-sales-remove').disabled = mi_salesSel.size === 0;
}
/* the project name of a parked line: highlighted RED when the project is not in the Merchandise Inventory (matched by project name) */
const mi_periodLabel = p => { const m = /^(\d{4})-(\d{2})$/.exec(p || ''); return m ? ['January','February','March','April','May','June','July','August','September','October','November','December'][+m[2] - 1] + ' ' + m[1] : (p || ''); };
const mi_projName = r => r.in_mi
    ? `<span title="${mi_esc((r.mi_name || '') + (r.mi_code ? ' — ' + r.mi_code : ''))}">${mi_dash(r.project)}</span>`
    : `<span style="background:#FEE2E2;color:#991B1B;padding:2px 6px;border-radius:6px;" title="Not in the Merchandise Inventory: no project has this name, so the JEV cannot be created for it">${mi_dash(r.project)}</span>`;
/* an SR number used by more than one sale is flagged amber, with the other sales in the tooltip */
const mi_srRef = r => (r.sr_dups && r.sr_dups.length)
    ? `<span style="background:#FEF3C7;color:#92400E;padding:2px 6px;border-radius:6px;" title="${mi_esc('This SR number is also used by: ' + r.sr_dups.join('; '))}">${mi_dash(r.sr_ref)}</span>`
    : mi_dash(r.sr_ref);
const mi_money2 = v => (v === null || v === undefined || v === '' || Number(v) === 0) ? '—' : mi_money(v);
const mi_salesWarn = (title, text) => { if (window.Swal) Swal.fire({ icon: 'warning', title, text, confirmButtonText: 'OK' }); else alert(text); };
/* the Recorded status: the JEVs created from the lines — Period, JEV No., Date, Particulars, Status, Action (View = its accounting entries) */
async function mi_recLoad() {
    const tbody = mi_$('mi-sales-tbody'), mine = ++mi_salesSeq, th = mi_$('mi-sales-thead');
    if (th.dataset.kind !== 'R') { th.innerHTML = MI_TH_REC; th.dataset.kind = 'R'; }
    mi_$('mi-sales-cards').style.display = 'none';
    tbody.innerHTML = '<tr><td colspan="7"><div class="nha-loader"><div class="nha-spinner-sm"></div> Loading…</div></td></tr>';
    try {
        const params = new URLSearchParams({ kind: mi_salesKind(), month: mi_$('mi-sales-month').value, search: mi_$('mi-sales-search').value || '' });
        const res  = await fetch(`${MI_SR_API}/entries?${params}`, { credentials: 'same-origin', cache: 'no-store', headers: mi_authHeaders() });
        const json = await res.json();
        if (mine !== mi_salesSeq) return;
        if (!json.success) throw new Error(json.message || 'Failed to load the accounting entries.');
        const rows = json.data || [];
        tbody.innerHTML = rows.length ? rows.map(r => `<tr>
            <td style="white-space:nowrap;font-weight:600;text-align:center;">${mi_dash(r.period)}</td>
            <td style="white-space:nowrap;font-weight:600;text-align:center;color:var(--afims-primary, #0035A9);">${mi_dash(r.jev_no)}</td>
            <td style="white-space:nowrap;text-align:center;">${mi_dash(r.jev_date)}</td>
            <td style="white-space:nowrap;">${mi_dash(r.type)}</td>
            <td style="min-width:320px;white-space:normal;">${mi_dash(r.particulars)}<div class="mi-k" style="text-transform:none;letter-spacing:0;">${mi_esc(r.lines)} line${r.lines === 1 ? '' : 's'}</div></td>
            <td style="white-space:nowrap;text-align:center;">${r.jev_status ? mi_jevChip(String(r.jev_status).toUpperCase().replace(/ /g, '_')) : '—'}</td>
            <td style="white-space:nowrap;text-align:center;"><button type="button" class="nha-btn-act" onclick="mi_jevOpen(${Number(r.jev_id)}, ${mi_esc(JSON.stringify(r.period))}, ${mi_esc(JSON.stringify(r.type))})">View</button></td></tr>`).join('')
            : '<tr><td colspan="7"><div class="nha-empty nha-empty-sm"><span class="nha-empty-title">No JEV has been created yet. Tick the parked lines and use Create JEV.</span></div></td></tr>';
        mi_salesPagination(json.pagination || {});
        mi_salesSel.clear(); mi_salesKinds.clear(); mi_salesFlagged.clear(); mi_salesSyncSel();
    } catch (e) {
        if (mine !== mi_salesSeq) return;
        tbody.innerHTML = `<tr><td colspan="7"><div class="nha-empty nha-empty-sm"><span class="nha-empty-title">${mi_esc(e.message)}</span></div></td></tr>`;
        mi_salesPagination({});
    }
}
/* GENERATE SALES REGISTER: the lines of the filter above (not the page) → the preview → Print */
/* the Sales Register of a month (region → district → project → sales, with totals) as the document body; used by "Generate Sales Register" and by the Create JEV window */
function mi_regBody(rows, kind, month) {
    const cut = v => mi_esc(v || ''), z = v => mi_money(v);
    const sum = (a, k) => a.reduce((x, r) => x + Number(r[k] || 0), 0);
    const tot = (a, name, cls) => `<tr class="${cls}"><td></td><td colspan="3">${name}</td><td class="c">${sum(a, 'accounts')}</td><td class="n">${z(sum(a, 'area'))}</td><td class="n">${z(sum(a, 'receivable'))}</td><td class="n">-</td><td class="n">${z(sum(a, 'land'))}</td><td class="n">${z(sum(a, 'bldg'))}</td><td class="n">${z(sum(a, 'deferred'))}</td></tr>`;
    // region (the responsibility center when the file has no region) → district → project → the sales
    const tree = new Map();
    rows.forEach(r => { const rg = (r.region || r.rc_name || r.rc || 'NO REGION / RESPONSIBILITY CENTER'), ds = r.district || ''; const R = tree.get(rg) || tree.set(rg, new Map()).get(rg); const D = R.get(ds) || R.set(ds, new Map()).get(ds); (D.get(r.project || '') || D.set(r.project || '', []).get(r.project || '')).push(r); });
    let body = '', n = 0;
    [...tree.keys()].sort().forEach(rg => {
        const R = tree.get(rg), all = []; body += `<tr class="rg"><td></td><td colspan="10">${cut(rg)}</td></tr>`;
        [...R.keys()].sort().forEach(ds => {
            if (ds) body += `<tr class="rg"><td></td><td colspan="10">${cut(ds)}</td></tr>`;
            const D = R.get(ds);
            [...D.keys()].sort().forEach(pj => {
                const a = D.get(pj).sort((x, y) => String(x.sale_date).localeCompare(String(y.sale_date)) || String(x.sr_ref).localeCompare(String(y.sr_ref))); all.push(...a); n++;
                body += a.map((r, i) => `<tr><td class="c">${i === 0 ? n : ''}</td><td>${mi_esc(r.project)}</td><td>${cut(r.sr_ref)}</td><td class="c">${cut(mi_dateUs(r.sale_date))}</td><td class="c">${cut(r.accounts)}</td><td class="n">${z(r.area)}</td><td class="n">${z(r.receivable)}</td><td class="n">-</td><td class="n">${z(r.land)}</td><td class="n">${z(r.bldg)}</td><td class="n">${z(r.deferred)}</td></tr>`).join('') + tot(a, cut(pj) + ' TOTAL', 'tot');
            });
        });
        body += tot(all, cut(rg) + ' SUB-TOTAL', 'sub');
    });
    const head = `<tr><th rowspan="3" style="width:28px;"></th><th rowspan="3">PROJECT</th><th rowspan="3">SR REF. NO.</th><th rowspan="3">DATE OF <br> SALE</th><th rowspan="3">NO. OF <br> ACCT.</th><th rowspan="3">AREA</th><th>Debit</th><th>Credit</th><th>Credit</th><th>Credit</th><th>Credit</th></tr>
        <tr><th colspan="2">INSTALLMENT <br> SALES <br> RECEIVABLES</th><th colspan="2">MERCHANDISE INVENTORY <br> COMPLETED DEV'T. FOR SALE</th><th>OTHER DEF. CR. <br> DEF. GROSS</th></tr>
        <tr><th colspan="2">1-03-01-270</th><th>LAND <br> 1-04-01-010-01</th><th>BLDG. <br> 1-04-01-010-02</th><th>PROFIT ON SALE <br> 2-05-01-990-01</th></tr>`;
    const label = mi_periodLabel(month).toUpperCase();
    return { label, html: `<div class="wrap"><div class="ttl">SALES REGISTER${kind === 'CX' ? ' — CANCELLATION OF SALES' : ''}<br>FOR THE MONTH OF ${cut(label)}</div>
        <table><thead>${head}</thead><tbody>${rows.length ? body + tot(rows, 'GRAND TOTAL', 'tot grand') : '<tr><td colspan="11" class="c">No Sales Register lines for this month.</td></tr>'}</tbody></table></div>` };
}
/* the Rebates Transaction report: Proj Code | No. of Records | Date | Project Name | DR 1/2 Amort Rebate | DR 20% Rebates | CR the receivables, with the totals */
function mi_rbBody(rows, month) {
    // the same format as the uploaded workbook: ONE BLOCK (sheet) PER RESPONSIBILITY CENTER — NATIONAL HOUSING AUTHORITY / the responsibility center / Summary of Reports on Rebates Granted / For the month of …
    const cut = v => mi_esc(v || ''), F = ['amort', 'rebate20', 'lr_house', 'lr_lot', 'inst', 'lr_hml', 'lr_lot_caip'], sum = (a, k) => a.reduce((x, r) => x + Number(r[k] || 0), 0), dash = v => Number(v || 0) ? mi_money(v) : '-';
    const MON = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'], monYy = d => { const m = /^(\d{4})-(\d{2})/.exec(d || ''); return m ? MON[Number(m[2]) - 1] + '-' + m[1].slice(2) : (d || ''); };
    const label = mi_periodLabel(month), sorted = [...rows].sort((x, y) => String(x.rc_name || x.rc).localeCompare(String(y.rc_name || y.rc)) || String(x.sale_date).localeCompare(String(y.sale_date)) || String(x.project_ref).localeCompare(String(y.project_ref)));
    const head = '<tr><th rowspan="2">Proj Code</th><th rowspan="2">No. of <br> Records</th><th rowspan="2">Date</th><th rowspan="2">Project Name</th><th>DR</th><th>DR</th><th>CR</th><th>CR</th><th>CR</th><th>CR</th><th>CR</th></tr>'
        + '<tr><th>1/2 Amort Rebate <br> 5-05-05-020-01</th><th>20% Rebates <br> 5-05-05-020-02</th><th>Loans Receivable <br> House AFP/PNP <br> 1-03-01-280</th><th>Loans Receivable <br> Lot AFP/PNP <br> 1-03-01-280</th><th>Installment Sales <br> Receivable <br> 1-03-01-270</th><th>Loans Receivable <br> HML-CAIP <br> 1-03-01-280</th><th>Loans Receivable <br> Lot-CAIP <br> 1-03-01-280</th></tr>';
    const line = r => '<tr><td class="c">' + cut(r.project_ref) + '</td><td class="c">' + cut(r.accounts) + '</td><td class="c">' + cut(monYy(r.sale_date)) + '</td><td>' + cut(r.project) + '</td>' + F.map(k => '<td class="n">' + dash(r[k]) + '</td>').join('') + '</tr>';
    const tot = (a, cls) => '<tr class="' + cls + '"><td></td><td class="c">' + sum(a, 'accounts') + '</td><td></td><td></td>' + F.map(k => '<td class="n">' + dash(sum(a, k)) + '</td>').join('') + '</tr>';
    const groups = new Map();
    sorted.forEach(r => { const g = r.rc_name || r.rc || 'NO RESPONSIBILITY CENTER'; (groups.get(g) || groups.set(g, []).get(g)).push(r); });
    const blocks = [...groups.entries()].map(([g, a], i, all) => '<div class="wrap"' + (i < all.length - 1 ? ' style="page-break-after:always;"' : '') + '><div class="ttl" style="text-align:left;font-size:11pt;">NATIONAL HOUSING AUTHORITY<br>' + cut(g) + '<br>Summary of Reports on Rebates Granted<br><span style="font-weight:400;">For the month of ' + cut(label) + '</span></div><table><thead>' + head + '</thead><tbody>' + a.map(line).join('') + tot(a, 'tot grand') + '</tbody></table></div>');
    return { label, html: rows.length ? blocks.join('') : '<div class="wrap"><div class="ttl" style="text-align:left;font-size:11pt;">NATIONAL HOUSING AUTHORITY<br>Summary of Reports on Rebates Granted<br><span style="font-weight:400;">For the month of ' + cut(label) + '</span></div><table><thead>' + head + '</thead><tbody><tr><td colspan="11" class="c">No Rebates Transaction lines for this month.</td></tr></tbody></table></div>' };
}
async function mi_genOpen() {
    const now = new Date(), kind = mi_salesKind(), cm = now.getFullYear() + '-' + String(now.getMonth() + 1).padStart(2, '0'), opts = [...mi_$('mi-sales-month').options].map(o => o.value).filter(Boolean),
          month = mi_$('mi-sales-month').value || (opts.includes(cm) || !opts.length ? cm : opts[0]);   // no month chosen → the current month (or the latest uploaded one)
    if (kind === 'ALL' || mi_salesFlat()) { mi_salesWarn('Choose the Type of Receivable', 'Select Sales Register or Cancellation of Sales in Type of Receivable to generate its register.'); return; }
    const win = window.open('', '_blank', 'width=1200,height=700,menubar=yes,toolbar=no,scrollbars=yes');   // straight to the print preview, like the Ledger Card
    if (!win) { alert('Pop-up blocked. Allow pop-ups for this site and try again.'); return; }
    win.document.open(); win.document.write('<p style="font-family:Arial;padding:20px;">Preparing the Sales Register…</p>'); win.document.close();
    try {
        const params = new URLSearchParams({ kind, month, status: 'all', search: mi_$('mi-sales-search').value || '', page: 1, limit: 5000 });
        const res = await fetch(`${MI_SR_API}/lines?${params}`, { credentials: 'same-origin', cache: 'no-store', headers: mi_authHeaders() });
        const json = await res.json(); if (!json.success) throw new Error(json.message || 'Failed to load the Sales Register.');
        const doc = kind === 'RB' ? mi_rbBody(json.data || [], month) : mi_regBody(json.data || [], kind, month);
        win.document.open();
        win.document.write(`<!DOCTYPE html><html><head><meta charset="utf-8"><title>${kind === 'RB' ? 'Rebates Transaction' : 'Sales Register'}</title><style>${MI_GEN_CSS}</style></head><body>
            <div class="tb no-print"><span class="hint">${kind === 'RB' ? 'Rebates Transaction' : 'Sales Register'} — ${mi_esc(doc.label)}. Click Print to print it or save it as PDF.</span><button type="button" onclick="window.print()">Print</button><button type="button" class="s" onclick="window.close()">Close</button></div>${doc.html}</body></html>`);
        win.document.close();
    } catch (e) { win.document.open(); win.document.write('<p style="font-family:Arial;padding:20px;color:#b91c1c;">' + mi_esc(e.message) + '</p>'); win.document.close(); }
}
const mi_dateUs = d => { const m = /^(\d{4})-(\d{2})-(\d{2})/.exec(d || ''); return m ? m[2] + '/' + m[3] + '/' + m[1] : (d || ''); };
const MI_GEN_CSS = 'html,body{margin:0;padding:0;background:#fff}.tb{position:sticky;top:0;z-index:10;background:#0035A9;color:#fff;padding:10px 14px;display:flex;align-items:center;gap:12px;font-family:Arial,Helvetica,sans-serif}.tb .hint{flex:1;font-size:.82rem;opacity:.9}.tb button{padding:6px 16px;border:1px solid #fff;background:#fff;color:#0035A9;font-weight:600;border-radius:4px;cursor:pointer;font-size:.85rem}.tb button.s{background:transparent;color:#fff}@page{size:A4 landscape;margin:10mm}body{font-family:Arial,Helvetica,sans-serif;color:#000}.wrap{padding:10mm 12mm}.ttl{text-align:center;font-size:13pt;font-weight:700;margin-bottom:10px;line-height:1.4}table{width:100%;border-collapse:collapse;font-size:8.5pt}th,td{border:1px solid #000;padding:3px 6px;vertical-align:top}th{font-weight:700;text-align:center;vertical-align:middle}td.n{text-align:right;white-space:nowrap}td.c{text-align:center;white-space:nowrap}tr.rg td{font-weight:700;background:#DCE6F1}tr.tot td{font-weight:700}tr.sub td{font-weight:700;background:#EEF3F9}tr.grand td{background:#DCE6F1}.ft{margin-top:8px;font-size:8pt}@media print{.no-print{display:none!important}.wrap{padding:0}tr{page-break-inside:avoid}thead{display:table-header-group}}';
async function mi_salesLoad() {
    if (mi_$('mi-sales-status').value === 'recorded') return mi_recLoad();   // the created JEVs, not the lines
    const tbody = mi_$('mi-sales-tbody'), mine = ++mi_salesSeq, flat = mi_salesFlat(), rb = mi_salesRb(), isAll = mi_salesKind() === 'ALL', cols = isAll ? 10 : (rb ? 16 : (flat ? 16 : 15)), hk = isAll ? 'A' : (rb ? 'B' : (flat ? 'F' : 'S'));
    if (mi_$('mi-sales-thead').dataset.kind !== hk) { mi_salesHead(); mi_$('mi-sales-thead').dataset.kind = hk; }
    tbody.innerHTML = '<tr><td colspan="' + cols + '"><div class="nha-loader"><div class="nha-spinner-sm"></div> Loading…</div></td></tr>';
    try {
        const params = new URLSearchParams({ kind: mi_salesKind(), month: mi_$('mi-sales-month').value, status: mi_$('mi-sales-status').value, search: mi_$('mi-sales-search').value || '', page: mi_salesPage, limit: mi_salesLimit });
        const res  = await fetch(`${MI_SR_API}/lines?${params}`, { credentials: 'same-origin', cache: 'no-store', headers: mi_authHeaders() });
        const json = await res.json();
        if (mine !== mi_salesSeq) return;                    // a newer request replaced this one
        if (!json.success) throw new Error(json.message || 'Failed to load the Sales Register.');
        const sel = mi_$('mi-sales-month'), cur = sel.value;   // the months that were uploaded
        sel.innerHTML = '<option value="">All months</option>' + (json.months || []).map(m => `<option value="${mi_esc(m.period)}">${mi_esc(m.label)}</option>`).join('');
        const curMonth = new Date().getFullYear() + '-' + String(new Date().getMonth() + 1).padStart(2, '0');   // the first time: the current month when it was uploaded
        sel.value = (json.months || []).some(m => m.period === cur) ? cur : '';
        if (!window.mi_monthTouched && !cur && (json.months || []).some(m => m.period === curMonth)) { window.mi_monthTouched = true; sel.value = curMonth; mi_salesPage = 1; mi_salesLoad(); return; }   // untouched filter: the current month
        const rows = json.data || [], t = json.totals || {};
        mi_rcFill(json.rcs || []);
        const rcCell = r => (('rc' in r) && !r.rc_id && !r.jev_id)
            ? `<input type="text" data-rcsearch="1" autocomplete="off" placeholder="Search RC…" class="mi-rc-pick" data-id="${mi_esc(r.id)}" title="${mi_esc(r.rc ? '"' + r.rc + '" is not in the Responsibility Codes: select the responsibility center' : 'No responsibility center in the file: select it')}" style="width:200px;border:1px solid #f87171;background:#fef2f2;border-radius:6px;padding:3px 6px;font-size:12px;">`
            : mi_dash(r.rc_name || r.rc);
        const status = r => (!r.jev_id && r.sr_dups && r.sr_dups.length) ? '<span style="display:inline-block;padding:2px 9px;border-radius:999px;font-size:11px;font-weight:700;background:#FDE68A;color:#92400E;" title="' + mi_esc('This SR number is also used by: ' + r.sr_dups.join('; ')) + '">Flagged</span>' 
            : !!r.jev_id ? '<a href="#" class="mi-jev-link" style="display:inline-block;padding:2px 9px;border-radius:999px;font-size:11px;font-weight:700;background:#DCF1E3;color:#166534;text-decoration:underline;" title="Show the accounting entries of this JEV" onclick="event.stopPropagation();mi_jevOpen(' + Number(r.jev_id) + ',' + JSON.stringify(String(r.period || '')).replace(/"/g, '&quot;') + ',' + JSON.stringify(String(MI_KINDS[r.kind] || '')).replace(/"/g, '&quot;') + ');return false;">' + mi_esc(r.jev_no || 'Recorded') + '</a>' : '<span style="display:inline-block;padding:2px 9px;border-radius:999px;font-size:11px;font-weight:700;background:#FEF3C7;color:#92400E;">Parked</span>';
        const chk = r => `<td style="text-align:center;"><input type="checkbox" class="mi-sales-chk" data-id="${mi_esc(r.id)}" data-flag="${!r.jev_id && r.sr_dups && r.sr_dups.length ? 1 : 0}" data-kind="${mi_esc(r.kind || mi_salesKind())}" data-project="${mi_esc(r.project || '')}"${r.jev_id ? ' disabled' : (mi_salesSel.has(String(r.id)) ? ' checked' : '')}></td>`;
        const flatRow = r => `<tr class="${r.jev_id ? 'mi-sales-done' : 'mi-sales-row'}" style="${r.jev_id ? 'opacity:.8;' : 'cursor:pointer;'}">
                <td style="white-space:nowrap;">${mi_esc(MI_KINDS[r.kind] || MI_KINDS[mi_salesKind()] || '')}</td>
                <td><strong>${mi_projName(r)}</strong>${r.region ? '<div class="mi-k" style="text-transform:none;letter-spacing:0;">' + mi_esc(r.region) + '</div>' : ''}</td>
                <td style="white-space:nowrap;">${mi_srRef(r)}</td><td>${mi_dash(r.awardee)}</td>
                <td style="white-space:nowrap;">${mi_dash([r.phase, r.block, r.lot].filter(Boolean).join(' / '))}</td>
                <td style="white-space:nowrap;">${mi_dash(r.sale_date)}</td>
                <td class="mi-num">${mi_money(r.area)}</td><td class="mi-num"><strong>${mi_money(r.tsp)}</strong></td><td class="mi-num">${mi_money2(r.land)}</td><td class="mi-num">${mi_money2(r.bldg)}</td>
                <td class="mi-num">${mi_money2(r.gross)}</td><td class="mi-num">${mi_money2(r.prior)}</td><td class="mi-num"><strong>${mi_money2(r.adj_tsp)}</strong></td>
                <td style="white-space:nowrap;">${mi_dash(r.period)}</td><td style="white-space:nowrap;">${status(r)}</td>${chk(r)}</tr>`;
        const allRow = r => `<tr class="${r.jev_id ? 'mi-sales-done' : 'mi-sales-row'}" style="${r.jev_id ? 'opacity:.8;' : 'cursor:pointer;'}">
                <td style="white-space:nowrap;"><strong>${mi_esc(MI_KINDS[r.kind] || r.kind)}</strong></td><td>${mi_projName(r)}</td><td style="white-space:nowrap;">${mi_srRef(r)}</td><td style="white-space:nowrap;">${mi_dash(r.sale_date)}</td>
                <td style="text-align:center;">${mi_dash(r.accounts)}</td><td class="mi-num">${mi_money(r.area)}</td><td class="mi-num"><strong>${mi_money(r.kind === 'TSP' || r.kind === 'ADJ' ? r.tsp : (r.kind === 'RB' ? r.rebate_total : r.receivable))}</strong></td>
                <td style="white-space:nowrap;">${mi_dash(r.period)}</td><td style="white-space:nowrap;">${status(r)}</td>${chk(r)}</tr>`;
        const rbRow = r => `<tr data-id="${mi_esc(r.id)}" class="${r.jev_id ? 'mi-sales-done' : 'mi-sales-row'}" style="${r.jev_id ? 'opacity:.8;' : 'cursor:pointer;'}">
                <td style="white-space:nowrap;">Rebates Transaction</td><td style="white-space:nowrap;">${mi_dash(mi_periodLabel(r.period))}</td><td>${mi_dash(r.project)}</td><td style="white-space:nowrap;">${mi_dash(r.project_ref)}</td>
                <td style="white-space:nowrap;">${rcCell(r)}</td><td style="white-space:nowrap;">${mi_dash(r.sale_date)}</td><td style="text-align:center;">${mi_dash(r.accounts)}</td>
                <td class="mi-num">${mi_money2(r.amort)}</td><td class="mi-num">${mi_money2(r.rebate20)}</td><td class="mi-num">${mi_money2(r.lr_house)}</td><td class="mi-num">${mi_money2(r.lr_lot)}</td><td class="mi-num">${mi_money2(r.inst)}</td><td class="mi-num">${mi_money2(r.lr_hml)}</td><td class="mi-num">${mi_money2(r.lr_lot_caip)}</td>
                <td style="white-space:nowrap;">${status(r)}</td>${chk(r)}</tr>`;
        tbody.innerHTML = rows.length ? rows.map(r => {
            if (isAll) return allRow(r);
            if (rb) return rbRow(r);
            if (flat) return flatRow(r);
            const done = !!r.jev_id;   // the template: ONE ROW PER SALE
            return `<tr data-id="${mi_esc(r.id)}" class="${done ? 'mi-sales-done' : 'mi-sales-row'}" style="${done ? 'opacity:.8;' : 'cursor:pointer;'}">
                <td style="white-space:nowrap;">${mi_esc(MI_KINDS[r.kind] || MI_KINDS[mi_salesKind()] || '')}</td>
                <td style="white-space:nowrap;">${mi_dash(mi_periodLabel(r.period))}</td>
                <td>${mi_projName(r)}</td>
                <td style="white-space:nowrap;">${mi_dash(r.project_ref || r.mi_code)}</td>
                <td style="white-space:nowrap;">${rcCell(r)}</td>
                <td style="white-space:nowrap;">${mi_srRef(r)}</td>
                <td style="white-space:nowrap;">${mi_dash(r.sale_date)}</td>
                <td style="text-align:center;">${mi_dash(r.accounts)}</td>
                <td class="mi-num">${mi_money(r.area)}</td>
                <td class="mi-num"><strong>${mi_money2(r.receivable)}</strong></td>
                <td class="mi-num">${mi_money2(r.land)}</td>
                <td class="mi-num">${mi_money2(r.bldg)}</td>
                <td class="mi-num">${mi_money2(r.deferred)}</td>
                <td style="white-space:nowrap;">${status(r)}</td>
                <td style="text-align:center;"><input type="checkbox" class="mi-sales-chk" data-id="${mi_esc(r.id)}" data-flag="${!r.jev_id && r.sr_dups && r.sr_dups.length ? 1 : 0}" data-kind="${mi_esc(r.kind || mi_salesKind())}" data-project="${mi_esc(r.project || '')}"${done ? ' disabled' : (mi_salesSel.has(String(r.id)) ? ' checked' : '')}></td></tr>`;
        }).join('') : '<tr><td colspan="' + cols + '"><div class="nha-empty nha-empty-sm"><span class="nha-empty-title">No ' + MI_KINDS[mi_salesKind()] + ' lines here. Choose the Type of Receivable, click “Upload” and choose the Excel file — its lines are parked until you create the JEV.</span></div></td></tr>';
        mi_$('mi-sales-k-lots').textContent  = (t.lines || 0).toLocaleString('en-PH');
        mi_$('mi-sales-k-acct').textContent  = (t.accounts || 0).toLocaleString('en-PH');
        mi_$('mi-sales-k-area').textContent  = mi_money(t.area_sqm) + ' sq.m.';
        mi_$('mi-sales-k-price').textContent = '₱' + mi_money(rb ? t.rebate_total : (flat ? t.adj_tsp : t.receivable));
        mi_$('mi-sales-k-pricelbl').textContent = rb ? 'Rebates Granted' : (flat ? 'Adjustments Amount - TSP' : 'Installment Receivables');
        mi_$('mi-sales-k-pricesub').textContent = rb ? '5-05-05-020-01 / -02 (debit)' : (flat ? 'Of the lines listed' : '1-03-01-270 (debit)');
        mi_$('mi-sales-cards').style.display = 'grid';
        mi_salesPagination(json.pagination || {});
        mi_salesSyncSel();
    } catch (e) {
        if (mine !== mi_salesSeq) return;
        tbody.innerHTML = `<tr><td colspan="${cols}"><div class="nha-empty nha-empty-sm"><span class="nha-empty-title">${mi_esc(e.message)}</span></div></td></tr>`;
        mi_salesPagination({});
    }
}
function mi_salesPagination(p) {
    const { current_page = 1, last_page = 1, total = 0, per_page = mi_salesLimit } = p;
    mi_$('mi-sales-from').textContent  = total > 0 ? (current_page - 1) * per_page + 1 : 0;
    mi_$('mi-sales-to').textContent    = total > 0 ? Math.min(current_page * per_page, total) : 0;
    mi_$('mi-sales-total').textContent = total;
    const box = mi_$('mi-sales-pagination');
    if (last_page <= 1) { box.innerHTML = ''; return; }
    const pages = [];
    for (let i = Math.max(1, current_page - 2); i <= Math.min(last_page, current_page + 2); i++) pages.push(`<button class="nha-pag-btn${i === current_page ? ' active' : ''}" onclick="mi_salesGo(${i})">${i}</button>`);
    box.innerHTML = `<button class="nha-pag-btn${current_page === 1 ? ' disabled' : ''}" onclick="mi_salesGo(${current_page - 1})">‹</button>` + pages.join('') + `<button class="nha-pag-btn${current_page === last_page ? ' disabled' : ''}" onclick="mi_salesGo(${current_page + 1})">›</button>`;
}
/* Upload the month's Sales Register workbook: its project lines are parked (a line whose SR Ref. No. is already there is skipped) */
async function mi_salesUpload(file, kind, rcMap, edits) {
    if (!file) return;
    const msg = mi_$('mi-sales-msg'), btn = mi_$('mi-sales-upload');
    btn.disabled = true;
    msg.style.color = ''; msg.textContent = 'Reading ' + file.name + '…';
    window.PagePreloader?.show();
    try {
        const fd = new FormData();
        fd.append('sr_file', file);
        fd.append('kind', kind);
        if (rcMap) fd.append('rc_map', JSON.stringify(rcMap));
        if (edits) fd.append('edits', JSON.stringify(edits));
        const res  = await fetch(`${MI_SR_API}/upload`, { method: 'POST', credentials: 'same-origin', headers: mi_authHeaders(), body: fd });
        const json = await res.json();
        const d = json.data || {};
        if (json.needs_rc) { msg.textContent = ''; mi_rcsOpen(file, kind, d, json.message, edits); return; }   // nothing is parked until every sale has its responsibility center
        if (!json.success && !(d.duplicates || []).length) throw new Error(json.message || 'Failed to read the Sales Register file.');
        msg.style.color = json.success ? '#166534' : '#92400E'; msg.textContent = json.message;
        const extra = [(d.duplicates || []).length ? 'Already in the Sales Register: ' + d.duplicates.slice(0, 8).join(', ') + (d.duplicates.length > 8 ? ', …' : '') : '', (d.skipped || []).length ? (d.skipped.slice(0, 6).join('\n') + (d.skipped.length > 6 ? '\n…' : '')) : ''].filter(Boolean).join('\n\n');
        if (window.Swal && (extra || json.success)) Swal.fire({ icon: (d.duplicates || []).length ? 'warning' : (extra ? 'info' : 'success'), title: !(d.duplicates || []).length ? (json.success ? MI_KINDS[kind] + ' uploaded' : 'Nothing parked') : (json.success ? 'Some lines were already uploaded' : 'Already uploaded'), text: json.message + (extra ? '\n\n' + extra : ''), confirmButtonText: 'OK' });
        mi_$('mi-sales-kind').value = kind;                   // show the category that was uploaded
        try { localStorage.setItem('mi_sales_kind', kind); } catch (e) { /* storage blocked */ }
        window.mi_monthTouched = true; mi_$('mi-sales-month').value = d.period || '';      // several months in the file: all months
        mi_$('mi-sales-status').value = 'parked';
        mi_salesPage = 1;
        await mi_salesLoad();
        if (d.period && mi_$('mi-sales-month').value !== d.period) { mi_$('mi-sales-month').value = ''; }
    } catch (e) {
        msg.style.color = '#B42318'; msg.textContent = e.message;
        mi_salesWarn('Upload failed', e.message);
    } finally {
        btn.disabled = false;
        window.PagePreloader?.hide();
    }
}
/* The sales of the file without a responsibility center of the Responsibility Codes: the user selects one for each, then the same file is uploaded again with the selection */
/* the searchable list of the responsibility centers: type the name or the RC code */
function mi_rcFill(rcs) { window.mi_rcs = rcs || window.mi_rcs || []; mi_$('mi-rc-dl').innerHTML = window.mi_rcs.map(c => `<option value="${mi_esc(c.rc_name)}" label="${mi_esc(c.rc_code)}"></option>`).join(''); }
const mi_numFmt = v => { const n = parseFloat(String(v ?? '').replace(/,/g, '')); return isFinite(n) ? n.toLocaleString('en-US', { maximumFractionDigits: 2 }) : ''; };
const mi_rcFind = v => (window.mi_rcs || []).find(c => c.rc_name === v || c.rc_code === v || c.rc_name.toLowerCase() === String(v || '').trim().toLowerCase());
/* the searchable responsibility-center box: a small list under the input, filtered by what is typed (name or RC code) */
(function () {
    let pop = null, inp = null, items = [], act = -1;
    const mk = () => { if (pop) return pop; pop = document.createElement('div'); pop.id = 'mi-rc-pop'; pop.style.cssText = 'position:fixed;z-index:2147483000;display:none;background:#fff;border:1px solid #CBD5E1;border-radius:8px;box-shadow:0 8px 24px rgba(15,23,42,.18);max-height:260px;overflow:auto;font-size:13px;color:#0F172A;'; document.body.appendChild(pop); return pop; };
    const hide = () => { if (pop) pop.style.display = 'none'; inp = null; act = -1; };
    const paint = () => [...pop.children].forEach((c, i) => { c.style.background = i === act ? '#E0E7FF' : ''; if (i === act) c.scrollIntoView({ block: 'nearest' }); });
    const show = el => {
        inp = el; mk();
        const q = el.value.trim().toLowerCase(), all = window.mi_rcs || [];
        items = (q ? all.filter(c => c.rc_name.toLowerCase().includes(q) || c.rc_code.toLowerCase().includes(q)) : all).slice(0, 60); act = items.length ? 0 : -1;
        pop.innerHTML = items.length ? items.map((c, i) => '<div data-i="' + i + '" style="padding:6px 10px;cursor:pointer;display:flex;justify-content:space-between;gap:14px;border-bottom:1px solid #F1F5F9;"><span style="font-weight:600;">' + mi_esc(c.rc_name) + '</span><span style="color:#64748B;font-size:11.5px;white-space:nowrap;">' + mi_esc(c.rc_code) + '</span></div>').join('') : '<div style="padding:8px 10px;color:#64748B;">No responsibility center found</div>';
        const r = el.getBoundingClientRect(), w = Math.max(r.width, 420), below = window.innerHeight - r.bottom;
        pop.style.width = w + 'px'; pop.style.left = Math.max(4, Math.min(r.left, window.innerWidth - w - 4)) + 'px'; pop.style.display = 'block';
        if (below < 270 && r.top > below) { pop.style.top = ''; pop.style.bottom = (window.innerHeight - r.top + 2) + 'px'; } else { pop.style.bottom = ''; pop.style.top = (r.bottom + 2) + 'px'; }
        paint();
    };
    const pick = c => { if (!inp || !c) return; const el = inp; el.value = c.rc_name; el.dispatchEvent(new Event('input', { bubbles: true })); el.dispatchEvent(new Event('change', { bubbles: true })); hide(); };   // hide LAST: the input event of the box would open the list again
    document.addEventListener('focusin', e => { if (e.target.matches && e.target.matches('input[data-rcsearch]')) show(e.target); });
    document.addEventListener('input', e => { if (e.target.matches && e.target.matches('input[data-rcsearch]')) show(e.target); });
    document.addEventListener('mousedown', e => { const it = e.target.closest && e.target.closest('#mi-rc-pop [data-i]'); if (it) { e.preventDefault(); pick(items[+it.dataset.i]); } else if (pop && !(e.target.matches && e.target.matches('input[data-rcsearch]'))) hide(); });
    document.addEventListener('keydown', e => {
        if (!inp || !pop || pop.style.display === 'none' || !e.target.matches('input[data-rcsearch]')) return;
        if (e.key === 'ArrowDown') { e.preventDefault(); act = Math.min(items.length - 1, act + 1); paint(); } else if (e.key === 'ArrowUp') { e.preventDefault(); act = Math.max(0, act - 1); paint(); }
        else if (e.key === 'Enter' && act >= 0) { e.preventDefault(); pick(items[act]); } else if (e.key === 'Escape') { e.stopPropagation(); hide(); } else if (e.key === 'Tab') hide();
    }, true);
    document.addEventListener('scroll', e => { if (pop && pop.style.display !== 'none' && !pop.contains(e.target)) hide(); }, true);
})();
function mi_rcsOpen(file, kind, d, message, edits) {
    mi_rcFill(d.rcs || []);
    mi_$('mi-rcs-hint').textContent = message;
    mi_$('mi-rcs-tbody').innerHTML = (d.lines || []).map(l => `<tr><td class="mi-wrap"><strong>${mi_esc(l.project)}</strong></td><td>${mi_dash(l.project_ref)}</td><td style="white-space:nowrap;">${mi_esc(l.sr_ref)}</td><td style="white-space:nowrap;">${mi_dash(l.sale_date)}</td><td class="mi-num">${mi_money(l.area)}</td><td class="mi-num">${mi_money(l.receivable)}</td><td class="mi-wrap">${mi_dash(l.rc)}</td><td><input type="text" data-rcsearch="1" autocomplete="off" placeholder="Search RC name or code…" class="mi-rcs-pick nha-filter-input" data-idx="${mi_esc(l.idx)}" data-rcid="" style="min-width:340px;font-size:14px;"></td></tr>`).join('');
    const picks = () => [...document.querySelectorAll('#mi-rcs-tbody .mi-rcs-pick')], sync = () => { mi_$('mi-rcs-go').disabled = picks().some(p => !p.dataset.rcid); },
          set = (p, c) => { p.dataset.rcid = c ? c.rc_id : ''; if (c) p.value = c.rc_name; p.style.borderColor = c || !p.value ? '' : '#f87171'; };
    mi_$('mi-rcs-all').value = '';
    mi_$('mi-rcs-all').onchange = e => { const c = mi_rcFind(e.target.value); if (c) { picks().forEach(p => set(p, c)); e.target.value = c.rc_name; } sync(); };
    mi_$('mi-rcs-tbody').onchange = mi_$('mi-rcs-tbody').oninput = e => { const p = e.target.closest('.mi-rcs-pick'); if (p) set(p, mi_rcFind(p.value)); sync(); };
    const close = () => mi_$('mi-rcs-overlay').classList.remove('open');
    mi_$('mi-rcs-close').onclick = mi_$('mi-rcs-cancel').onclick = close;
    mi_$('mi-rcs-go').onclick = () => { const map = {}; picks().forEach(p => { map[p.dataset.idx] = p.dataset.rcid; }); close(); mi_salesUpload(file, kind, map, edits); };
    sync();
    mi_$('mi-rcs-overlay').classList.add('open');
}
async function mi_salesRemove() {
    if (!mi_salesSel.size) return;
    const n = mi_salesSel.size, text = 'Remove ' + n + ' parked line' + (n === 1 ? '' : 's') + '? They can be uploaded again from the Excel file.';
    const ok = window.Swal ? (await Swal.fire({ icon: 'question', title: 'Remove parked lines', text, showCancelButton: true, confirmButtonText: 'Remove' })).isConfirmed : confirm(text);
    if (!ok) return;
    const msg = mi_$('mi-sales-msg');
    try {
        const res  = await fetch(`${MI_SR_API}/remove`, { method: 'POST', credentials: 'same-origin', headers: mi_authHeaders({ 'Content-Type': 'application/json' }), body: JSON.stringify({ ids: mi_srIds() }) });
        const json = await res.json();
        if (!json.success) throw new Error(json.message || 'Failed to remove the lines.');
        mi_salesSel.clear(); mi_salesKinds.clear(); mi_salesFlagged.clear();
        msg.style.color = '#166534'; msg.textContent = json.message;
        mi_salesLoad();
    } catch (e) { msg.style.color = '#B42318'; msg.textContent = e.message; }
}
/* "Create JEV for selected lines": opens the pro-forma JEV (POST /sales-register/proforma) — Dr Installment Sales Receivable; Cr the Merchandise Inventory (Land / Bldg.) and
   Deferred Gross Profit of the file, every row editable. Submitting it (POST /sales-register/record) creates the JEV and records the lines. */
let mi_sr = null;
const mi_srIds = () => [...mi_salesSel.keys()].map(Number);
const mi_srNum = v => parseFloat(String(v ?? '').replace(/,/g, '')) || 0;
async function mi_salesRecord() {
    if (!mi_salesSel.size) return;
    if (mi_selKind() === 'MIXED') { mi_salesWarn('Cannot create the JEV', 'The selected lines are of different categories. Select the lines of ONE category (Sales Register, Cancellation of Sales, Change in TSP / Lot Area or Other Adjustment).'); return; }
    const fl = [...mi_salesSel.keys()].filter(k => mi_salesFlagged.has(k)).length;
    if (fl && window.Swal) {                                  // flagged lines (an SR number used by more than one sale): confirm first
        const ok = await Swal.fire({ icon: 'warning', title: 'Flagged lines selected', text: fl + ' of the selected lines ' + (fl === 1 ? 'has an SR number' : 'have SR numbers') + ' used by more than one sale. Check them before creating the JEV.', showCancelButton: true, confirmButtonText: 'Create JEV anyway' });
        if (!ok.isConfirmed) return;
    }
    const msg = mi_$('mi-sales-msg'), btn = mi_$('mi-sales-record');
    btn.disabled = true;
    msg.style.color = ''; msg.textContent = 'Preparing the pro-forma JEV…';
    window.PagePreloader?.show();
    try {
        const res  = await fetch(`${MI_SR_API}/proforma`, { method: 'POST', credentials: 'same-origin', headers: mi_authHeaders({ 'Content-Type': 'application/json' }), body: JSON.stringify({ kind: mi_selKind(), ids: mi_srIds() }) });
        const json = await res.json();
        if (!json.success && json.warning) { msg.textContent = ''; mi_salesWarn('Cannot create the JEV', json.message); return; }   // e.g. two projects ticked / the project does not exist in the Merchandise Inventory / exceeds what the project has left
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
    mi_$('mi-sr-title').textContent = 'Create JEV — ' + (MI_KINDS[d.kind] || 'Sales Register');
    const notes = [];
    const area = Number(d.area_sqm).toLocaleString('en-PH', { maximumFractionDigits: 2 }), p = d.project || {};
    const kv = (k, v) => `<div><div class="mi-k">${k}</div><div class="mi-v">${v}</div></div>`;
    const sales = d.sales || [], sMonth = (sales[0] && sales[0].period) || '';
    mi_$('mi-sr-body').innerHTML = `
        <div class="mi-ef-err" id="mi-sr-msg"></div>
        <div class="nha-split nha-split-7-5">${sales.length ? '<div class="nha-split-panel"><div class="mi-dpg-head"><div class="mi-st">Preview Report — ' + mi_esc(MI_KINDS[d.kind] || 'Sales Register') + ' (' + mi_esc(mi_periodLabel(sMonth)) + ')</div><div class="nha-zoom"><button type="button" id="mi-zoom-out" title="Zoom out">&minus;</button><button type="button" class="nha-zoom-val" id="mi-zoom-val" title="Reset to 100%">100%</button><button type="button" id="mi-zoom-in" title="Zoom in">+</button></div></div><iframe id="mi-sr-sch" class="mi-srg-sch" title="Sales Register"></iframe><div class="mi-dpg-note">The selected lines of this Journal Entry Voucher.</div></div>' : ''}<div class="nha-split-panel"><div class="mi-st mi-st-gap">Pro-forma JEV</div>
        ${notes.length ? '<div class="mi-sr-sum" style="color:#92400E;margin:0 0 12px;">' + mi_esc(notes.join(' · ')) + '</div>' : ''}
        <div>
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
        </div></div></div>`;
    if (sales.length) { const doc = d.kind === 'RB' ? mi_rbBody(sales, sMonth) : mi_regBody(sales, d.kind, sMonth); const fr = mi_$('mi-sr-sch'); let zoom = 100;
        const apply = () => { mi_$('mi-zoom-val').textContent = zoom + '%'; try { fr.contentDocument.body.style.zoom = zoom / 100; } catch (e) { /* not ready */ } };
        fr.addEventListener('load', () => { apply(); fr.contentDocument.addEventListener('wheel', e => { if (!e.ctrlKey) return; e.preventDefault(); zoom = Math.min(250, Math.max(40, zoom + (e.deltaY < 0 ? 10 : -10))); apply(); }, { passive: false }); });
        fr.srcdoc = '<!DOCTYPE html><html><head><meta charset="utf-8"><style>' + MI_GEN_CSS + '.wrap{padding:8px}@media screen{body{font-size:10px}}</style></head><body>' + doc.html + '</body></html>';
        mi_$('mi-zoom-out').addEventListener('click', () => { zoom = Math.max(40, zoom - 10); apply(); });
        mi_$('mi-zoom-in').addEventListener('click', () => { zoom = Math.min(250, zoom + 10); apply(); });
        mi_$('mi-zoom-val').addEventListener('click', () => { zoom = 100; apply(); }); }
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
        const res  = await fetch(`${MI_SR_API}/record`, { method: 'POST', credentials: 'same-origin', headers: mi_authHeaders({ 'Content-Type': 'application/json' }), body: JSON.stringify({ kind: mi_sr.d.kind || 'SR', ids: mi_srIds(), book_id: book, particulars: mi_$('mi-sr-part').value.trim(), entries }) });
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
        mi_salesSel.clear(); mi_salesKinds.clear(); mi_salesFlagged.clear();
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
            + `<button type="button" class="nha-tab" data-code="${MI_SALES}" data-title="Sales Register">Sales Register</button>`;   // the last tab: the Sales Register (Excel upload)
        mi_$('mi-tabs').querySelectorAll('.nha-tab').forEach(b => b.addEventListener('click', () => mi_selectTab(b.dataset.code)));
        const want = new URLSearchParams(window.location.search).get('tab');          // ?tab= (from the Work-In-Process page): open that tab
        if (want === MI_SALES) mi_selectTab(want, true);
        else if (tabs.length) mi_selectTab((tabs.find(t => t.account_code === want) || tabs[0]).account_code, true);
    } catch (e) { /* no tabs: the page then lists nothing */ }
}
function mi_selectTab(code, force) {
    if (!force && code === mi_tab) return;
    mi_tab = code;
    const sales = code === MI_SALES;   // the Sales Register tab replaces the inventory list
    ['mi-main-filters', 'mi-main-table'].forEach(id => { mi_$(id).style.display = sales ? 'none' : ''; });
    mi_$('mi-sales-pane').style.display = sales ? '' : 'none';
    mi_$('mi-sales-upload').style.display = sales ? '' : 'none';   // the Upload button (beside Refresh) belongs to the Sales Register tab
    try { const u = new URL(window.location.href); u.searchParams.set('tab', code); window.history.replaceState(null, '', u.toString()); } catch (e) { /* the URL just stays */ }   // a refresh keeps the tab
    mi_$('mi-tabs').querySelectorAll('.nha-tab').forEach(b => {         // the selected tab is highlighted (the Sales Register too)
        const on = b.dataset.code === code;
        b.classList.toggle('active', on);
        if (on) mi_tabTitle = b.dataset.title;
    });
    if (sales) { mi_salesPage = 1; mi_salesLoad(); return; }
    mi_page = 1;
    mi_load();
}

async function mi_load() {
    if (!mi_tab) return;                                     // the tabs load first (mi_loadTabs)
    if (mi_tab === MI_SALES) return mi_salesLoad();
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
        const salesPick = mi_salesPickBox;
        mi_$('mi-sales-tbody').addEventListener('change', e => { const b = e.target.closest('.mi-sales-chk'); if (!b) return; salesPick(b, b.checked); mi_salesSyncSel(); });
        mi_$('mi-sales-tbody').addEventListener('change', async e => {   // the responsibility center chosen for a line whose RC is not in the database
            const p = e.target.closest('.mi-rc-pick'), rc = p && mi_rcFind(p.value); if (!p || !rc) return;
            try {
                const res = await fetch(`${MI_SR_API}/rc`, { method: 'POST', credentials: 'same-origin', headers: mi_authHeaders({ 'Content-Type': 'application/json' }), body: JSON.stringify({ kind: mi_salesKind(), ids: [p.dataset.id], rc_id: rc.rc_id }) });
                const json = await res.json(); if (!json.success) throw new Error(json.message || 'Failed to set the responsibility center.');
                mi_salesLoad();
            } catch (err) { mi_salesWarn('Responsibility center', err.message); }
        });
        mi_$('mi-sales-tbody').addEventListener('click', e => {      // a click on the row (not on the box itself) ticks / unticks it
            if (e.target.closest('.mi-sales-chk') || e.target.closest('a, button, select')) return;
            const tr = e.target.closest('tr.mi-sales-row'), b = tr && document.querySelector('#mi-sales-tbody .mi-sales-chk[data-id="' + tr.dataset.id + '"]');
            if (b && !b.disabled) { salesPick(b, !b.checked); mi_salesSyncSel(); }
        });
        mi_$('mi-sales-record').addEventListener('click', mi_salesRecord);
        mi_$('mi-sales-generate').addEventListener('click', mi_genOpen);
        mi_$('mi-sales-remove').addEventListener('click', mi_salesRemove);
        const upHints = { SR: 'The Sales Register template, one row per sale: Reported Period (Month Year), Project Name, Project Code (Reference #), Responsibility Center, Sales Register No., Date of Sale, No. of Accounts, Area, Installment Sales Receivables 1-03-01-270 (DR), Land 1-04-01-010-01 (CR), Bldg. 1-04-01-010-02 (CR), Profit on Sale 2-05-01-990-01 (CR). The consolidated SREG layout is still accepted.', CX: 'The Cancellation of Sales (same template as the Sales Register): its entry is the reverse of the sale.', TSP: 'The Change in TSP / Lot Area list: one row per lot (project, common code, TSP, cost used, CDFS, gross profit, adjustments).', ADJ: 'Another sales adjustment: a list with one row per lot, like the Change in TSP / Lot Area file.', RB: 'The Rebates Transaction workbook: ONE SHEET PER RESPONSIBILITY CENTER. The title of each sheet is the responsibility center (NATIONAL HOUSING AUTHORITY / the responsibility center / Summary of Reports on Rebates Granted / For the month of August 2026); one row per project: Proj Code, No. of Records, Date, Project Name, 1/2 Amort Rebate 5-05-05-020-01 (DR), 20% Rebates 5-05-05-020-02 (DR), Loans Receivable House AFP/PNP, Lot AFP/PNP, HML-CAIP and Lot-CAIP 1-03-01-280 (CR) and Installment Sales Receivable 1-03-01-270 (CR).' };
        const upSync = () => { mi_$('mi-up-hint').textContent = upHints[mi_$('mi-up-kind').value] || ''; };
        const upClose = () => mi_$('mi-up-overlay').classList.remove('open');
        const upReset = () => { mi_$('mi-up-prev').style.display = 'none'; mi_$('mi-up-prev').innerHTML = ''; mi_$('mi-up-modal').classList.remove('mi-up-full'); mi_$('mi-up-modal').style.maxWidth = '480px'; mi_$('mi-up-go').disabled = false; };
        let upSeq = 0;
        const upVal = (tr, f) => { const i = tr.querySelector('[data-f="' + f + '"]'); return i ? i.value : ''; }, upNum = (tr, f) => parseFloat(String(upVal(tr, f)).replace(/,/g, '')) || 0;
        const upEdits = () => { const o = {}; document.querySelectorAll('#mi-up-prev tr.mi-up-row').forEach(tr => { if (tr.dataset.removed === '1') { o[tr.dataset.idx] = null; return; } if (tr.dataset.dup === '1') return; const e = {}; tr.querySelectorAll('.mi-up-f').forEach(i => { e[i.dataset.f] = i.value; }); const rc = mi_rcFind(e.rc); if (rc) e.rc = rc.rc_code; o[tr.dataset.idx] = e; }); return o; };
        const upCheck = () => {      // every sale: the required values, a responsibility center of the list, Land or Bldg., and Debit = Credit
            let bad = 0, left = 0;
            document.querySelectorAll('#mi-up-prev tr.mi-up-row').forEach(tr => {
                if (tr.dataset.removed === '1') return;
                left++;
                if (tr.dataset.dup === '1') return;
                const rbRow = tr.dataset.rb === '1', dr = upNum(tr, 'receivable'), land = upNum(tr, 'land'), bldg = upNum(tr, 'bldg'), def = upNum(tr, 'deferred'), why = [];
                if (rbRow) { const rdr = upNum(tr, 'amort') + upNum(tr, 'rebate20'), rcr = ['lr_house', 'lr_lot', 'inst', 'lr_hml', 'lr_lot_caip'].reduce((a, f) => a + upNum(tr, f), 0); if ((!upVal(tr, 'project').trim() && !upVal(tr, 'project_ref').trim()) || !upVal(tr, 'sale_date')) why.push('Project (or Project Code) and Date are required'); if (rdr <= 0) why.push('no rebate amount'); else if (Math.abs(rdr - rcr) > 0.05) why.push('Debit ' + mi_money(rdr) + ' ≠ Credit ' + mi_money(rcr)); }
                else if (!upVal(tr, 'project').trim() || !upVal(tr, 'sr_ref').trim() || !upVal(tr, 'sale_date')) why.push('Project, Sales Register No. and Date of Sale are required');
                if (!mi_rcFind(upVal(tr, 'rc'))) why.push('select a responsibility center');
                if (rbRow) { /* checked above */ } else if (dr <= 0) why.push('no receivable amount'); else if (land > 0 && bldg > 0) why.push('either Land or Bldg., not both'); else if (Math.abs(dr - (land + bldg + def)) > 0.05) why.push('Debit ' + mi_money(dr) + ' ≠ Credit ' + mi_money(land + bldg + def));
                tr.style.background = why.length ? '#FEF2F2' : ''; tr.title = why.join('; ');   // the reason shows when the mouse is over the red row
                const rcI = tr.querySelector('[data-f="rc"]'); rcI.style.borderColor = mi_rcFind(rcI.value) ? '' : '#f87171';
                if (why.length) bad++;
            });
            mi_$('mi-up-go').disabled = bad > 0 || (left === 0 && !!document.querySelector('#mi-up-prev tr.mi-up-row'));
        };
        mi_$('mi-up-prev').addEventListener('click', e => { const b = e.target.closest('.mi-up-del'); if (!b) return; const tr = b.closest('tr'); tr.dataset.removed = '1'; tr.style.display = 'none'; upCheck(); });
        mi_$('mi-up-prev').addEventListener('input', e => {      // the amounts are written with commas as they are typed
            const el = e.target.closest('.mi-up-num');
            if (el) {
                const pos = el.selectionStart, before = el.value.slice(0, pos).replace(/[^0-9.]/g, '').length, raw = el.value.replace(/[^0-9.]/g, ''), dot = raw.indexOf('.');
                const ip = (dot < 0 ? raw : raw.slice(0, dot)).replace(/^0+(?=\d)/g, ''), dp = dot < 0 ? '' : '.' + raw.slice(dot + 1).replace(/\./g, '').slice(0, 2);
                el.value = (ip || (dot < 0 && !raw ? '' : '0')).replace(/\B(?=(\d{3})+(?!\d))/g, ',') + dp;
                let n = 0, i = 0; for (; i < el.value.length && n < before; i++) if (/[0-9.]/.test(el.value[i])) n++;
                try { el.setSelectionRange(i, i); } catch (x) { /* not supported */ }
            }
            if (e.target.closest('.mi-up-f')) upCheck();
        });
        mi_$('mi-up-prev').addEventListener('change', e => { const i = e.target.closest('.mi-up-f[data-f="rc"]'), c = i && mi_rcFind(i.value); if (c) i.value = c.rc_name; upCheck(); });
        window.mi_upEdits = upEdits;
        const upPreview = async () => {      // the file is read as soon as it is chosen: is the format right? what will be parked?
            const file = mi_$('mi-up-file').files[0], box = mi_$('mi-up-prev'); upReset(); mi_$('mi-up-err').style.display = 'none';
            if (!file) return;
            const mine = ++upSeq; box.style.display = 'block'; box.innerHTML = '<div class="nha-loader"><div class="nha-spinner-sm"></div> Reading the file…</div>';
            try {
                const fd = new FormData(); fd.append('sr_file', file); fd.append('kind', mi_$('mi-up-kind').value);
                const res = await fetch(`${MI_SR_API}/preview`, { method: 'POST', credentials: 'same-origin', headers: mi_authHeaders(), body: fd }), json = await res.json();
                if (mine !== upSeq) return;
                mi_$('mi-up-modal').classList.add('mi-up-full');
                if (!json.success) { box.innerHTML = '<div style="padding:10px 14px;border-radius:8px;background:#FEE2E2;color:#991B1B;font-size:13px;font-weight:600;">' + mi_esc(json.message || 'The file is not in the right format.') + '</div>'; mi_$('mi-up-go').disabled = true; return; }
                const d = json.data || {}, flat = !!d.flat, rb = !!d.rebate, th = rb ? ['Project', 'Project Code', 'Responsibility Center *', 'Date', 'No. of Records', '1/2 Amort <br> Rebate <br> 5-05-05-020-01 (DR)', '20% <br> Rebates <br> 5-05-05-020-02 (DR)', 'Loans Receivable <br> House AFP/PNP <br> 1-03-01-280 (CR)', 'Loans Receivable <br> Lot AFP/PNP <br> 1-03-01-280 (CR)', 'Installment Sales <br> Receivable <br> 1-03-01-270 (CR)', 'Loans Receivable <br> HML-CAIP <br> 1-03-01-280 (CR)', 'Loans Receivable <br> Lot-CAIP <br> 1-03-01-280 (CR)', ''] : flat ? ['Project', 'SR / Ref. No.', 'Date', 'Accounts', 'Area', 'Amount'] : ['Project', 'Project Code', 'Responsibility Center *', 'Sales Register No.', 'Date of Sale', 'Accounts', 'Area', 'Receivable (DR)', 'Land (CR)', 'Bldg. (CR)', 'Profit on Sale (CR)', ''];
                mi_rcFill(d.rcs || []);
                const inp = (l, f, type, w, extra) => { const num = type === 'number'; return `<input type="${num ? 'text' : type}" ${num ? 'inputmode="decimal" autocomplete="off"' : ''} class="mi-up-f nha-filter-input${num ? ' mi-up-num' : ''}" data-idx="${mi_esc(l.idx)}" data-f="${f}" value="${mi_esc(num ? mi_numFmt(l[f]) : (l[f] ?? ''))}" ${l.duplicate ? 'disabled' : ''} style="width:${typeof w === 'string' ? w : w + 'px'};font-size:13px;padding:5px 8px;${num ? 'text-align:right;' : ''}">`; };
                const rows = (d.lines || []).map(l => rb
                    ? `<tr class="mi-up-row" data-rb="1" data-idx="${mi_esc(l.idx)}" data-dup="${l.duplicate ? 1 : 0}" title="${l.duplicate ? 'Already uploaded (skipped)' : ''}" style="${l.duplicate ? 'opacity:.55;' : ''}"><td>${inp(l, 'project', 'text', 200)}</td><td>${inp(l, 'project_ref', 'text', 140)}</td>
                        <td><input type="text" data-rcsearch="1" autocomplete="off" placeholder="Search RC name or code…" class="mi-up-f nha-filter-input" data-idx="${mi_esc(l.idx)}" data-f="rc" value="${mi_esc(l.rc || '')}" ${l.duplicate ? 'disabled' : ''} style="width:260px;font-size:13px;padding:5px 8px;"></td>
                        <td>${inp(l, 'sale_date', 'date', 140)}</td><td>${inp(l, 'accounts', 'number', 70, 'min="0" step="1"')}</td>${['amort', 'rebate20', 'lr_house', 'lr_lot', 'inst', 'lr_hml', 'lr_lot_caip'].map(f => '<td>' + inp(l, f, 'number', '100%', 'min="0" step="0.01"') + '</td>').join('')}
                        <td style="text-align:center;"><button type="button" class="mi-up-del mi-sr-del" title="Remove this row from the upload">&times;</button></td></tr>`
                    : flat
                    ? `<tr><td>${mi_esc(l.project)}</td><td>${mi_dash(l.sr_ref)}</td><td>${mi_dash(l.sale_date)}</td><td>${mi_dash(l.accounts)}</td><td class="mi-num">${mi_money(l.area)}</td><td class="mi-num">${mi_money(l.receivable)}</td></tr>`
                    : `<tr class="mi-up-row" data-idx="${mi_esc(l.idx)}" data-dup="${l.duplicate ? 1 : 0}" title="${l.duplicate ? 'Already uploaded (skipped)' : ''}" style="${l.duplicate ? 'opacity:.55;' : ''}"><td>${inp(l, 'project', 'text', 200)}</td><td>${inp(l, 'project_ref', 'text', 130)}</td>
                        <td><input type="text" data-rcsearch="1" autocomplete="off" placeholder="Search RC name or code…" class="mi-up-f nha-filter-input" data-idx="${mi_esc(l.idx)}" data-f="rc" value="${mi_esc(l.rc || '')}" ${l.duplicate ? 'disabled' : ''} style="width:260px;font-size:13px;padding:5px 8px;"></td>
                        <td>${inp(l, 'sr_ref', 'text', 170)}</td><td>${inp(l, 'sale_date', 'date', 140)}</td><td>${inp(l, 'accounts', 'number', 70, 'min="0" step="1"')}</td><td>${inp(l, 'area', 'number', 90, 'min="0" step="0.01"')}</td>
                        <td>${inp(l, 'receivable', 'number', 120, 'min="0" step="0.01"')}</td><td>${inp(l, 'land', 'number', 110, 'min="0" step="0.01"')}</td><td>${inp(l, 'bldg', 'number', 110, 'min="0" step="0.01"')}</td><td>${inp(l, 'deferred', 'number', 110, 'min="0" step="0.01"')}</td><td style="text-align:center;"><button type="button" class="mi-up-del mi-sr-del" title="Remove this sale from the upload">&times;</button></td></tr>`).join('');
                box.innerHTML = '<div style="padding:10px 14px;border-radius:8px;background:#DCFCE7;color:#166534;font-size:13px;font-weight:600;margin-bottom:8px;">' + mi_esc(json.message) + '</div>'
                    + ((d.skipped || []).length ? '<div style="padding:8px 14px;border-radius:8px;background:#FEF3C7;color:#92400E;font-size:12px;margin-bottom:8px;white-space:pre-line;">' + mi_esc(d.skipped.slice(0, 6).join('\n') + (d.skipped.length > 6 ? '\n…' : '')) + '</div>' : '')
                    + '<style>#mi-up-prev th,#mi-up-prev td{padding:8px 12px;white-space:nowrap;vertical-align:middle;font-size:13px;}#mi-up-prev td.mi-wrap{white-space:normal;min-width:180px;}</style><div class="mi-up-scroll" style="max-height:46vh;overflow:auto;"><table class="nha-table" style="width:100%;"><thead><tr>' + th.map(h => '<th>' + h + '</th>').join('') + '</tr></thead><tbody>' + rows + '</tbody></table></div>' + (flat && !rb ? '' : '<div style="margin-top:6px;font-size:12px;color:#64748b;">You can correct any value here before uploading. ' + (rb ? 'Each row needs a responsibility center from the list, and the rebates (DR) must equal the receivables (CR).' : 'Each sale needs a responsibility center from the list, is either Land or Bldg., and Receivable = Land + Bldg. + Profit on Sale.') + '</div>');
                upCheck();
            } catch (e) { if (mine === upSeq) { box.innerHTML = '<div style="padding:10px 14px;border-radius:8px;background:#FEE2E2;color:#991B1B;font-size:13px;font-weight:600;">' + mi_esc(e.message) + '</div>'; mi_$('mi-up-go').disabled = true; } }
        };
        mi_$('mi-up-file').addEventListener('change', upPreview);
        mi_$('mi-sales-upload').addEventListener('click', () => { mi_$('mi-up-kind').value = mi_salesKind() === 'ALL' ? 'SR' : mi_salesKind(); mi_$('mi-up-file').value = ''; mi_$('mi-up-err').style.display = 'none'; upReset(); upSync(); mi_$('mi-up-overlay').classList.add('open'); });
        mi_$('mi-up-kind').addEventListener('change', () => { upSync(); upPreview(); });
        ['mi-up-close', 'mi-up-cancel'].forEach(id => mi_$(id).addEventListener('click', upClose));
        mi_$('mi-up-go').addEventListener('click', () => {
            const file = mi_$('mi-up-file').files[0], err = mi_$('mi-up-err');
            if (!file) { err.textContent = 'Choose the Excel file (.xlsx) to upload.'; err.style.display = 'block'; return; }
            const kind = mi_$('mi-up-kind').value;
            const edits = ['SR', 'CX', 'RB'].includes(kind) ? upEdits() : null;
            upClose();
            mi_salesUpload(file, kind, null, edits);
        });
        mi_$('mi-sales-size').addEventListener('change', e => { mi_salesLimit = Number(e.target.value) || 20; mi_salesPage = 1; mi_salesLoad(); });
        try { const k = localStorage.getItem('mi_sales_kind'); if (k && [...mi_$('mi-sales-kind').options].some(o => o.value === k)) mi_$('mi-sales-kind').value = k; } catch (e) { /* storage blocked */ }   // the Type of Receivable stays after a refresh
        mi_$('mi-sales-kind').addEventListener('change', () => { try { localStorage.setItem('mi_sales_kind', mi_$('mi-sales-kind').value); } catch (e) { /* storage blocked */ } window.mi_monthTouched = false; mi_$('mi-sales-month').value = ''; mi_salesPage = 1; mi_salesSel.clear(); mi_salesKinds.clear(); mi_salesFlagged.clear(); mi_salesLoad(); });
        ['mi-sales-month', 'mi-sales-status'].forEach(id => mi_$(id).addEventListener('change', () => { window.mi_monthTouched = true; mi_salesPage = 1; mi_salesSel.clear(); mi_salesKinds.clear(); mi_salesFlagged.clear(); mi_salesLoad(); }));
        ['mi-ent-close', 'mi-ent-cancel'].forEach(id => mi_$(id).addEventListener('click', () => mi_$('mi-ent-overlay').classList.remove('open')));
        ['mi-sr-close', 'mi-sr-cancel'].forEach(id => mi_$(id).addEventListener('click', mi_srClose));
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
