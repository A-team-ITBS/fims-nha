<?php
namespace PHPMaker2024\FIMS;
@session_start();
$_sm_api = Config('API.FIMS_URL');
/*
 * supplies-and-materials-page.php — Supplies & Materials (PHPMaker page SuppliesAndMaterialsPage, view views/SuppliesAndMaterialsPage.php).
 *
 * The master list of supply items (fims.supplies_template: item code, item description, category) with what is on hand (fims.supplies_inventory: item code,
 * total amount — the details come from the template). API: /supplies/* (routes/supplies.php → SuppliesService). Tables: "01 - fims/01 - table/65 - fims_supplies.sql".
 *
 * Tabs, one per inventory account held for consumption (chart of accounts, 1-04-04 Inventory Held for Consumption):
 *   Office Supplies                              1-04-04-010 Office Supplies Inventory — its sub-categories are CARDS (the sub-ledgers):
 *                                                1-04-04-010-01 Office Supplies · -02 Electrical Supplies · -03 Janitorial Supplies
 *   Medical, Dental and Laboratory Supplies      1-04-04-070
 *   Construction Materials                       1-04-04-130
 * Accounting Entries (the last tab, ?tab=accounting): like the Depreciation Entries of Property Records, but MONTHLY — ONE JEV per month for ALL the categories: Debit the supplies
 * expense account (5-02-03-…), Credit the supplies inventory account (1-04-04-…) of each category, the amount = what was recorded in the month (the old Monthly Supplies JEV).
 * The tab lists the submitted ones; Create JEV opens the month's pro-forma (editable, Print JEV, Submit). API: /supplies/accounting-entries · accounting-proforma · accounting-submit.
 * The tab and card are kept in the page URL (?tab=office|medical|construction, ?sub=office|electrical|janitorial; replaceState, no history entries).
 * Add Supplies: the CATEGORY comes first (it starts as the tab / card the user is on, so the item search is already filtered to it); then the item is SELECTED from the
 * template (search by code or description) and its item code is shown; the total amount is added to the item's inventory. When what is typed is not in the template,
 * the item code is entered to create it — it starts with the category's initial (O- office, E- electrical, J- janitorial, M- medical, C- construction) unless edited;
 * the code and the name cannot repeat.
 */
?>

<script src="/_shared/js/searchable-select.js?v=<?= @filemtime($_SERVER['DOCUMENT_ROOT'] . '/_shared/js/searchable-select.js') ?>"></script>
<link rel="stylesheet" href="/_shared/css/nha-fims.css?v=<?= @filemtime($_SERVER['DOCUMENT_ROOT'] . '/_shared/css/nha-fims.css') ?>" />

<style>
#sm-root .sm-card { cursor:pointer; user-select:none; }
#sm-root .sm-card:focus-visible { outline:2px solid var(--afims-primary, #0035A9); outline-offset:2px; }
#sm-root .sm-card.selected { box-shadow:0 0 0 2px var(--afims-primary, #0035A9), var(--sh-md, 0 4px 12px rgba(0,0,0,.12)); }
/* Print JEV opens the shared print preview (#prp-overlay, z-index 9050) over the Create JEV window (9100): lift it above, or it opens behind the pro-forma */
#prp-overlay { z-index:9200 !important; }
/* Create JEV window (Accounting Entries) */
#sm-jev-overlay { display:none; position:fixed; inset:0; z-index:9100; padding:16px; box-sizing:border-box; background:rgba(15,32,69,.55); align-items:flex-start; justify-content:center; overflow-y:auto; }
#sm-jev-overlay.open { display:flex; }
#sm-jev { width:100%; max-width:1480px; margin:auto; background:var(--afims-surface, #fff); border-radius:12px; box-shadow:0 20px 50px rgba(0,0,0,.3); overflow:hidden; }
#sm-jev .sm-hdr { display:flex; align-items:center; justify-content:space-between; gap:12px; padding:16px 20px; border-bottom:1px solid var(--afims-border, #E4ECF2); }
#sm-jev .sm-hdr h3 { margin:0; font-size:16px; font-weight:700; color:var(--afims-heading-fill, #000E3E); }
html.afims-dark[data-bs-theme="dark"] #sm-jev .sm-hdr h3 { color:#fff; }
#sm-jev .sm-x { border:0; background:none; font-size:22px; line-height:1; cursor:pointer; color:var(--afims-text-secondary, #5B5E73); }
#sm-jev .sm-jbody { padding:18px 20px; }
/* LEFT = the report of the month, RIGHT = the pro-forma JEV (like the Depreciation Entries window) */
.sm-split { display:grid; grid-template-columns:minmax(0, 1fr) minmax(0, 1fr); gap:20px; align-items:start; }
@media (max-width:1000px) { .sm-split { grid-template-columns:minmax(0, 1fr); } }
.sm-sec { font-size:11px; font-weight:700; text-transform:uppercase; letter-spacing:.04em; color:var(--afims-text-muted, #62657E); margin-bottom:10px; }
.sm-panel { border:1px solid var(--afims-border, #E4ECF2); border-radius:10px; padding:16px; min-width:0; }
.sm-zoom { display:inline-flex; align-items:center; border:1px solid var(--afims-border, #E4ECF2); border-radius:8px; overflow:hidden; background:var(--afims-surface, #fff); }
.sm-zoom button { border:0; background:none; padding:5px 11px; font-size:13px; font-weight:600; cursor:pointer; color:var(--afims-text, #1A1B21); }
.sm-zoom button:hover { background:var(--afims-surface-subtle, #F4F7FA); }
.sm-zoom #sm-zoom-val { min-width:56px; border-left:1px solid var(--afims-border, #E4ECF2); border-right:1px solid var(--afims-border, #E4ECF2); font-size:12px; }
.sm-rep-frame { width:100%; height:calc(100vh - 275px); min-height:420px; border:1px solid var(--afims-border, #E4ECF2); border-radius:8px; background:#fff; }
.sm-ref tr.cat td { background:var(--afims-surface-subtle, #F4F7FA); font-weight:700; }
.sm-ref tfoot td { font-weight:700; background:var(--afims-surface-subtle, #F4F7FA); }
.sm-ref { width:100%; border-collapse:collapse; font-size:13px; margin-bottom:16px; }
.sm-ref th { text-align:left; font-size:11px; text-transform:uppercase; letter-spacing:.04em; color:var(--afims-text-muted, #62657E); padding:6px 8px; border-bottom:1px solid var(--afims-border, #E4ECF2); }
.sm-ref td { padding:7px 8px; border-bottom:1px solid var(--afims-border, #E4ECF2); }
.sm-ref td.n { text-align:right; white-space:nowrap; font-variant-numeric:tabular-nums; } .sm-ref th.n { text-align:right; }
.sm-ref code { font-size:11px; color:var(--afims-text-muted, #62657E); }
.sm-jrow { display:grid; grid-template-columns:minmax(0,1fr) 150px 150px 28px; gap:8px; align-items:center; margin-bottom:8px; }
.sm-jrow.head { font-size:11px; font-weight:700; text-transform:uppercase; letter-spacing:.04em; color:var(--afims-text-muted, #62657E); }
.sm-jrow.tot { font-weight:700; border-top:1px solid var(--afims-border, #E4ECF2); padding-top:8px; }
.sm-jrow input, .sm-jrow select { width:100%; box-sizing:border-box; }
.sm-jrow .num { text-align:right; }
.sm-jdel { border:0; background:none; cursor:pointer; font-size:18px; color:var(--afims-danger, #DC3545); }
.sm-jmsg { display:none; margin-bottom:12px; padding:9px 12px; border-radius:8px; font-size:13px; }
.sm-jmsg.err { display:block; color:#8F222D; background:#FDECEE; border:1px solid #F5C2C7; }
.sm-jmsg.ok { display:block; color:#166534; background:#ECF8F0; border:1px solid #B6DEC2; }
.sm-jmsg.note { display:block; color:#92400E; background:#FEF3C7; border:1px solid #FDE68A; }
/* Create JEV: choose the month first (like the quarter of the Depreciation Entries) */
#sm-mq-overlay { display:none; position:fixed; inset:0; z-index:9100; padding:16px; box-sizing:border-box; background:rgba(15,32,69,.55); align-items:center; justify-content:center; overflow-y:auto; }
#sm-mq-overlay.open { display:flex; }
#sm-mq { width:100%; max-width:440px; background:var(--afims-surface, #fff); border-radius:12px; box-shadow:0 20px 50px rgba(0,0,0,.3); overflow:hidden; }
#sm-mq .sm-hdr { display:flex; align-items:center; justify-content:space-between; padding:16px 20px; border-bottom:1px solid var(--afims-border, #E4ECF2); }
#sm-mq .sm-hdr h3 { margin:0; font-size:16px; font-weight:700; color:var(--afims-heading-fill, #000E3E); }
html.afims-dark[data-bs-theme="dark"] #sm-mq .sm-hdr h3 { color:#fff; }
#sm-mq .sm-x { border:0; background:none; font-size:22px; line-height:1; cursor:pointer; color:var(--afims-text-secondary, #5B5E73); }
#sm-mq .sm-body { padding:18px 20px; }
.sm-mq-grid { display:grid; grid-template-columns:repeat(3, minmax(0, 1fr)); gap:8px; }
.sm-mq-opt { padding:10px 6px; border:1px solid var(--afims-border, #E4ECF2); border-radius:10px; background:var(--afims-surface, #fff); cursor:pointer; font-size:13px; font-weight:600; color:var(--afims-text, #1A1B21); text-align:center; font-family:inherit; }
.sm-mq-opt small { display:block; margin-top:2px; font-size:10px; font-weight:500; color:var(--afims-text-muted, #62657E); }
.sm-mq-opt:hover:not(:disabled) { background:var(--afims-surface-subtle, #F4F7FA); border-color:var(--afims-primary, #0035A9); }
.sm-mq-opt.done { background:#ECF8F0; border-color:#B6DEC2; color:#166534; } .sm-mq-opt.done small { color:#166534; }
.sm-mq-opt:disabled { opacity:.45; cursor:not-allowed; }
/* Add Supplies window */
#sm-overlay { display:none; position:fixed; inset:0; z-index:9100; padding:16px; box-sizing:border-box; background:rgba(15,32,69,.55); align-items:center; justify-content:center; overflow-y:auto; }
#sm-overlay.open { display:flex; }
#sm-card { width:100%; max-width:520px; background:var(--afims-surface, #fff); border-radius:12px; box-shadow:0 20px 50px rgba(0,0,0,.3); overflow:hidden; }
#sm-card .sm-hdr { display:flex; align-items:center; justify-content:space-between; padding:16px 20px; border-bottom:1px solid var(--afims-border, #E4ECF2); }
#sm-card .sm-hdr h3 { margin:0; font-size:16px; font-weight:700; color:var(--afims-heading-fill, #000E3E); }
html.afims-dark[data-bs-theme="dark"] #sm-card .sm-hdr h3 { color:#fff; }
#sm-card .sm-x { border:0; background:none; font-size:22px; line-height:1; cursor:pointer; color:var(--afims-text-secondary, #5B5E73); }
#sm-card .sm-body { padding:18px 20px; }
#sm-card .sm-grp { margin-bottom:14px; }
#sm-card .sm-grp label { display:block; margin-bottom:5px; font-size:12px; font-weight:600; color:var(--afims-text-secondary, #5B5E73); }
#sm-card .sm-grp .req { color:var(--afims-danger, #DC3545); }
#sm-card .sm-grp input, #sm-card .sm-grp select { width:100%; box-sizing:border-box; }
#sm-card .sm-combo { position:relative; }
#sm-card .sm-list { display:none; position:absolute; z-index:5; top:calc(100% + 4px); left:0; right:0; max-height:240px; overflow:auto; background:var(--afims-surface,#fff);
    border:1px solid var(--afims-border,#d1d5db); border-radius:8px; box-shadow:0 8px 24px rgba(0,0,0,.12); }
#sm-card .sm-combo.open .sm-list { display:block; }
#sm-card .sm-opt { padding:8px 12px; font-size:13px; cursor:pointer; position:relative; }
#sm-card .sm-opt-edit { position:absolute; right:10px; top:50%; transform:translateY(-50%); border:0; background:transparent; cursor:pointer; font-size:15px; line-height:1; padding:4px 6px; border-radius:4px; color:var(--afims-text-muted,#62657E); }
#sm-card .sm-opt-edit:hover { background:var(--afims-border,#E1E5EB); color:var(--afims-primary,#1B3A6B); }
#sm-card .sm-opt:hover, #sm-card .sm-opt.active { background:var(--afims-surface-subtle,#F4F7FA); }
#sm-card .sm-opt small { display:block; color:var(--afims-text-muted,#62657E); font-size:11px; }
#sm-card .sm-empty { padding:8px 12px; font-size:13px; color:var(--afims-text-secondary,#6b7280); }
#sm-card .sm-note { margin:6px 0 0; font-size:12px; color:var(--afims-text-secondary,#5B5E73); }
#sm-card .nha-filter-input.sm-invalid { border-color:#C0262D !important; box-shadow:0 0 0 2px rgba(192,38,45,.15); color:#C0262D; }
#sm-card .sm-err { display:none; margin-bottom:12px; padding:9px 12px; border-radius:8px; font-size:13px; color:#8F222D; background:#FDECEE; border:1px solid #F5C2C7; }
#sm-card .sm-ftr { display:flex; justify-content:flex-end; gap:8px; padding:14px 20px; border-top:1px solid var(--afims-border, #E4ECF2); }
</style>

<div id="sm-root" class="nha-root">

    <!-- ── HEADER ─────────────────────────────────────────── -->
    <div class="app-page-header no-print">
        <div class="app-page-header-icon">
            <svg width="22" height="22" fill="none" viewBox="0 0 24 24" stroke="#fff" stroke-width="1.8">
                <path stroke-linecap="round" stroke-linejoin="round" d="M20 7l-8-4-8 4m16 0l-8 4m8-4v10l-8 4m0-10L4 7m8 4v10M4 7v10l8 4"/>
            </svg>
        </div>
        <div>
            <h1 class="app-page-title">Supplies &amp; Materials</h1>
            <p class="app-page-subtitle">Inventory held for consumption: office supplies, medical, dental and laboratory supplies, and construction materials.</p>
        </div>
        <div class="app-page-header-actions">
            <button id="sm-refresh" type="button" class="nha-btn-hdr" title="Refresh">
                <svg width="13" height="13" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/></svg>
                Refresh
            </button>
            <button id="sm-create-jev" type="button" class="nha-btn-hdr" style="background:var(--afims-primary, #0035A9);display:none;" title="Create the Journal Entry Voucher of a month (all the categories together)">
                <svg width="13" height="13" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4v16m8-8H4"/></svg>
                Create JEV
            </button>
            <button id="sm-add" type="button" class="nha-btn-hdr" style="background:var(--afims-success, #11A752);" title="Add a supply item to the master list">
                <svg width="13" height="13" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4v16m8-8H4"/></svg>
                Add Supplies
            </button>
        </div>
    </div>

    <!-- ── TABS ───────────────────────────────────────────── -->
    <div class="nha-tabs no-print" id="sm-tabs">
        <button type="button" class="nha-tab active" data-tab="office" onclick="sm_switchTab('office')">Office Supplies</button>
        <button type="button" class="nha-tab" data-tab="medical" onclick="sm_switchTab('medical')">Medical, Dental and Laboratory Supplies</button>
        <button type="button" class="nha-tab" data-tab="construction" onclick="sm_switchTab('construction')">Construction Materials</button>
        <button type="button" class="nha-tab" data-tab="accounting" onclick="sm_switchTab('accounting')">Accounting Entries</button>
    </div>

    <div id="sm-stock-pane">
    <!-- the sub-categories of Office Supplies (the sub-ledgers of 1-04-04-010 Office Supplies Inventory) as cards: click one to list it -->
    <div class="nha-summary no-print" id="sm-subcards" style="grid-template-columns:repeat(3, minmax(0, 1fr));">
        <div class="nha-sc nha-sc-navy sm-card" data-sub="office" role="button" tabindex="0" title="Show Office Supplies">
            <div class="nha-sc-top"><div><div class="nha-sc-label">Office Supplies</div><div class="nha-sc-val" id="sm-card-office">—</div></div></div>
            <p class="nha-kpi-sub">1-04-04-010-01</p>
        </div>
        <div class="nha-sc nha-sc-teal sm-card" data-sub="electrical" role="button" tabindex="0" title="Show Electrical Supplies">
            <div class="nha-sc-top"><div><div class="nha-sc-label">Electrical Supplies</div><div class="nha-sc-val" id="sm-card-electrical">—</div></div></div>
            <p class="nha-kpi-sub">1-04-04-010-02</p>
        </div>
        <div class="nha-sc nha-sc-amber sm-card" data-sub="janitorial" role="button" tabindex="0" title="Show Janitorial Supplies">
            <div class="nha-sc-top"><div><div class="nha-sc-label">Janitorial Supplies</div><div class="nha-sc-val" id="sm-card-janitorial">—</div></div></div>
            <p class="nha-kpi-sub">1-04-04-010-03</p>
        </div>
    </div>

    <!-- ── FILTERS ────────────────────────────────────────── -->
    <div class="nha-filters no-print">
        <div class="nha-filter-row">
            <div class="nha-filter-group nha-filter-group-search">
                <label class="nha-filter-label">Search</label>
                <div class="nha-filter-search-wrap">
                    <svg class="nha-filter-search-icon" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>
                    <input type="text" id="sm-search" class="nha-filter-input" placeholder="Search item code or description…">
                    <button class="nha-filter-clear-btn" id="sm-search-clear" hidden type="button">×</button>
                </div>
            </div>
            <!-- Month: starts on the current month (its 1st to its last day); the total amount of each item is that month's entries. Clear it for all the entries. -->
            <div class="nha-filter-group">
                <label class="nha-filter-label" for="sm-month">Month</label>
                <div style="display:flex;gap:6px;align-items:center;">
                    <input type="month" id="sm-month" class="nha-filter-input" title="Show the total amount of the entries created in this month">
                    <button type="button" class="nha-btn-act" id="sm-month-all" title="Show the total of every month">All</button>
                </div>
            </div>
        </div>
    </div>

    <!-- ── LIST ───────────────────────────────────────────── -->
    <div class="nha-table-wrap">
        <div class="nha-tbl-scroll">
            <table class="nha-tbl">
                <thead>
                    <tr>
                        <th>#</th>
                        <th>Item Code</th>
                        <th>Item Description</th>
                        <th>Category</th>
                        <th style="text-align:right;">Cost Per Unit</th>
                        <th style="text-align:right;" id="sm-th-amount">Total Amount</th>
                    </tr>
                </thead>
                <tbody id="sm-tbody">
                    <tr><td colspan="6"><div class="nha-loader"><div class="nha-spinner-sm"></div> Loading…</div></td></tr>
                </tbody>
            </table>
        </div>
        <div class="nha-pag-wrap">
            <span class="nha-pag-info">Showing <strong><span id="sm-from">0</span>–<span id="sm-to">0</span></strong> of <strong><span id="sm-total">0</span></strong></span>
            <div id="sm-pagination" class="nha-pag-btns"></div>
        </div>
    </div>

    </div><!-- /#sm-stock-pane -->

    <!-- ═════════ ACCOUNTING ENTRIES: the submitted monthly JEVs (one per month, all the categories together) ═════════ -->
    <div id="sm-ac-pane" hidden>
        <div class="nha-table-wrap"><div class="nha-tbl-scroll">
            <table class="nha-tbl">
                <thead><tr><th style="text-align:center;">Month</th><th style="text-align:center;">JEV No.</th><th style="text-align:center;">Date</th><th>Particulars</th><th style="text-align:right;">Amount</th><th style="text-align:center;">Status</th><th style="text-align:center;">Actions</th></tr></thead>
                <tbody id="sm-ac-tbody"></tbody>
            </table>
        </div>
        <div class="nha-pag-wrap"><span class="nha-pag-info"><strong id="sm-ac-count">0</strong> accounting entr<span id="sm-ac-count-s">ies</span></span></div></div>
    </div>

    <!-- ── CREATE JEV, step 1: choose the month (a month that has its JEV opens it, read-only) ── -->
    <div id="sm-mq-overlay">
        <div id="sm-mq" role="dialog" aria-modal="true" aria-labelledby="sm-mq-title">
            <div class="sm-hdr"><h3 id="sm-mq-title">Create JEV — Supplies &amp; Materials</h3><button type="button" class="sm-x" id="sm-mq-close" aria-label="Close">&times;</button></div>
            <div class="sm-body">
                <div class="nha-filter-group" style="margin-bottom:14px;"><label class="nha-filter-label" for="sm-mq-year">Year</label><input type="number" id="sm-mq-year" class="nha-filter-input" min="2000" max="2100" step="1" style="width:100%;"></div>
                <div class="nha-filter-label" style="margin-bottom:8px;">Choose the month</div>
                <div id="sm-mq-grid" class="sm-mq-grid"></div>
                <div style="margin-top:10px;font-size:11px;color:var(--afims-text-muted, #62657E);">A month already created shows its JEV number: click it to open the JEV that was created.</div>
            </div>
        </div>
    </div>

    <!-- ── CREATE JEV, step 2: the month's report and pro-forma ─────────────── -->
    <div id="sm-jev-overlay">
        <div id="sm-jev" role="dialog" aria-modal="true" aria-labelledby="sm-jev-title">
            <div class="sm-hdr">
                <h3 id="sm-jev-title">Accounting Entry — Supplies &amp; Materials</h3>
                <button type="button" class="sm-x" id="sm-jev-close" aria-label="Close">&times;</button>
            </div>
            <div class="sm-jbody" id="sm-jev-body"></div>
        </div>
    </div>

    <!-- ── ADD SUPPLIES ───────────────────────────────────── -->
    <div id="sm-overlay">
        <form id="sm-card" role="dialog" aria-modal="true" aria-labelledby="sm-title" autocomplete="off">
            <div class="sm-hdr"><h3 id="sm-title">Add Supplies</h3><button type="button" class="sm-x" id="sm-close" aria-label="Close">&times;</button></div>
            <div class="sm-body">
                <div class="sm-err" id="sm-err" role="alert"></div>
                <div class="sm-grp"><label for="sm-cat">Category <span class="req">*</span> <span style="font-weight:400;">(the GL / SL account the item is kept under)</span></label>
                    <select id="sm-cat" class="nha-filter-input"><option value="">Select a category…</option></select>
                </div>
                <div class="sm-grp"><label for="sm-item">Item <span class="req">*</span></label>
                    <div class="sm-combo" id="sm-combo">
                        <input type="text" id="sm-item" class="nha-filter-input" maxlength="255" placeholder="Search the item code or description in this category…" autocomplete="off">
                        <div class="sm-list" id="sm-list"></div>
                    </div>
                    <p class="sm-note" id="sm-picked"></p>
                </div>
                <div class="sm-grp"><label for="sm-code">Item Code <span class="req">*</span> <span style="font-weight:400;" id="sm-code-hint"></span></label>
                    <input type="text" id="sm-code" class="nha-filter-input" maxlength="50" placeholder="e.g. O-01">
                </div>
                <div class="sm-grp"><label for="sm-cost">Cost Per Unit</label>
                    <input type="text" inputmode="decimal" id="sm-cost" class="nha-filter-input" placeholder="0.00">
                </div>
                <div class="sm-grp"><label for="sm-qty">Quantity <span class="req">*</span></label>
                    <input type="text" inputmode="numeric" id="sm-qty" class="nha-filter-input" placeholder="0">
                </div>
                <div class="sm-grp"><label for="sm-amount">Total Amount <span class="req">*</span></label><input type="text" inputmode="decimal" id="sm-amount" class="nha-filter-input" placeholder="0.00" readonly tabindex="-1" style="background:var(--afims-surface-subtle, #F4F7FA);"></div>
            </div>
            <div class="sm-ftr">
                <button type="button" class="nha-btn-act" id="sm-cancel">Cancel</button>
                <button type="submit" class="nha-btn-hdr" id="sm-save" style="background:var(--afims-success, #11A752);">Save</button>
            </div>
        </form>
    </div>

</div><!-- /#sm-root -->

<script>
const SM_API = '<?php echo $_sm_api; ?>' + '/supplies';
const SM_PAGE_SIZE = 15;
const sm_$ = id => document.getElementById(id);
const sm_esc = v => { if (v === null || v === undefined || v === '') return ''; const d = document.createElement('div'); d.textContent = v; return d.innerHTML; };
const sm_cost4 = v => Number(v || 0).toLocaleString('en-PH', { minimumFractionDigits: 4, maximumFractionDigits: 4 });      // the cost per unit has 4 decimals
const sm_money = v => Number(v || 0).toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
function sm_headers(extra = {}) { const t = window.ew && window.ew.API_JWT_TOKEN; return t ? { ...extra, 'X-Authorization': 'Bearer ' + t } : extra; }
function sm_toast(msg, type = 'info') {
    const colors = { success: '#16a34a', error: '#dc2626', warning: '#d97706', info: '#2563eb' };
    let wrap = document.getElementById('nha-toast-wrap');
    if (!wrap) { wrap = document.createElement('div'); wrap.id = 'nha-toast-wrap'; wrap.style.cssText = 'position:fixed;top:20px;right:20px;z-index:99999;display:flex;flex-direction:column;gap:8px;pointer-events:none;'; document.body.appendChild(wrap); }
    const t = document.createElement('div');
    t.style.cssText = 'padding:12px 14px;background:#fff;border-left:4px solid ' + (colors[type] || colors.info) + ';border-radius:8px;box-shadow:0 4px 16px rgba(0,0,0,.14);font-size:13px;color:#1e293b;min-width:260px;max-width:340px;pointer-events:auto;';
    t.textContent = msg; wrap.appendChild(t); setTimeout(() => t.remove(), 4000);
}

/* ── Tabs (Office Supplies / Medical, Dental and Laboratory Supplies / Construction Materials) and the Office Supplies cards ── */
const SM_TABS = ['office', 'medical', 'construction', 'accounting'];
const SM_SUBS = ['office', 'electrical', 'janitorial'];
const SM_CATEGORY = { medical: '1-04-04-070', construction: '1-04-04-130' };                                         // the account of a tab without cards
const SM_SUB_CATEGORY = { office: '1-04-04-010-01', electrical: '1-04-04-010-02', janitorial: '1-04-04-010-03' };   // the account of each card
const sm_q = new URLSearchParams(window.location.search);
let sm_activeTab = SM_TABS.includes((sm_q.get('tab') || '').toLowerCase()) ? sm_q.get('tab').toLowerCase() : 'office';
let sm_activeSub = SM_SUBS.includes((sm_q.get('sub') || '').toLowerCase()) ? sm_q.get('sub').toLowerCase() : 'office';
let sm_page = 1, sm_cats = [];

/* the account code of what is on screen */
const sm_category = () => sm_activeTab === 'office' ? SM_SUB_CATEGORY[sm_activeSub] : SM_CATEGORY[sm_activeTab];

function sm_syncTab() {
    document.querySelectorAll('#sm-tabs .nha-tab').forEach(b => b.classList.toggle('active', b.dataset.tab === sm_activeTab));
    const acc = sm_activeTab === 'accounting';                       // Accounting Entries: its own list, no cards / search / Add Supplies
    sm_$('sm-stock-pane').hidden = acc;
    sm_$('sm-ac-pane').hidden = !acc;
    sm_$('sm-add').style.display = acc ? 'none' : '';
    sm_$('sm-create-jev').style.display = acc ? '' : 'none';
    sm_$('sm-subcards').style.display = sm_activeTab === 'office' ? '' : 'none';
    document.querySelectorAll('#sm-subcards .sm-card').forEach(c => c.classList.toggle('selected', c.dataset.sub === sm_activeSub));
    try {                                                    // remembered in the URL (replaceState: no history entries)
        const url = new URL(window.location.href);
        url.searchParams.set('tab', sm_activeTab);
        if (sm_activeTab === 'office') url.searchParams.set('sub', sm_activeSub); else url.searchParams.delete('sub');
        window.history.replaceState(window.history.state, '', url);
    } catch (e) { /* the tab just is not remembered */ }
}
function sm_switchTab(tab) { if (!SM_TABS.includes(tab) || tab === sm_activeTab) return; sm_activeTab = tab; sm_page = 1; sm_syncTab(); sm_activeTab === 'accounting' ? sm_acLoad() : sm_load(); }
function sm_switchSub(sub) { if (!SM_SUBS.includes(sub) || sub === sm_activeSub) return; sm_activeSub = sub; sm_page = 1; sm_syncTab(); sm_load(); }

/* ── Cards: the number of items of each sub-category ── */
async function sm_loadCards() {
    try {
        const res = await fetch(SM_API + '/summary', { credentials: 'same-origin', cache: 'no-store', headers: sm_headers() });
        const json = await res.json();
        if (!json.success) return;
        SM_SUBS.forEach(s => { sm_$('sm-card-' + s).textContent = (json.data[SM_SUB_CATEGORY[s]] || {}).items || 0; });
    } catch (e) { /* the cards just stay empty */ }
}

/* ── List ── */
async function sm_load() {
    window.PagePreloader?.show();
    try {
        const params = new URLSearchParams({ category: sm_category(), search: sm_$('sm-search').value || '', page: sm_page, limit: SM_PAGE_SIZE });
        params.set('with_amount', '1');                                                // only the items that have an amount (none = not listed)
        if (sm_$('sm-month').value) params.set('month', sm_$('sm-month').value);      // the entries of that month (1st to last day)
        sm_monthLabel();
        const res = await fetch(SM_API + '/list?' + params, { credentials: 'same-origin', headers: sm_headers() });
        if (!res.ok) throw new Error('HTTP ' + res.status);
        const json = await res.json();
        if (!json.success) throw new Error(json.message || 'Failed to load the supplies.');
        sm_render(json.data || [], json.pagination || {});
    } catch (e) {
        sm_render([], {});
        sm_toast(e.message, 'error');
    } finally {
        window.PagePreloader?.hide();
    }
    sm_loadCards();
}
function sm_render(rows, p) {
    const tbody = sm_$('sm-tbody');
    const { current_page = 1, last_page = 1, total = 0, per_page = SM_PAGE_SIZE } = p;
    if (!rows.length) {
        tbody.innerHTML = '<tr><td colspan="6"><div class="nha-empty nha-empty-sm"><span class="nha-empty-title">No supplies with an amount found.</span></div></td></tr>';
    } else {
        const offset = (current_page - 1) * per_page;
        tbody.innerHTML = rows.map((r, i) => '<tr><td class="nha-td-seq">' + (offset + i + 1) + '</td>'
            + '<td style="white-space:nowrap;"><code class="nha-code">' + sm_esc(r.item_code) + '</code></td>'
            + '<td>' + sm_esc(r.item_description) + '</td>'
            + '<td>' + sm_esc(r.category) + ' - ' + sm_esc(r.category_title) + '</td>'
            + '<td style="text-align:right;white-space:nowrap;">' + (r.unit_cost === null || r.unit_cost === undefined ? '' : sm_cost4(r.unit_cost)) + '</td>'
            + '<td style="text-align:right;white-space:nowrap;"><strong>' + sm_money(r.total_amount) + '</strong></td></tr>').join('');
    }
    sm_$('sm-from').textContent = total > 0 ? (current_page - 1) * per_page + 1 : 0;
    sm_$('sm-to').textContent = total > 0 ? Math.min(current_page * per_page, total) : 0;
    sm_$('sm-total').textContent = total;
    const box = sm_$('sm-pagination');
    if (last_page <= 1) { box.innerHTML = ''; return; }
    const pages = [];
    for (let i = Math.max(1, current_page - 2); i <= Math.min(last_page, current_page + 2); i++) pages.push('<button class="nha-pag-btn' + (i === current_page ? ' active' : '') + '" onclick="sm_goTo(' + i + ')">' + i + '</button>');
    box.innerHTML = '<button class="nha-pag-btn' + (current_page === 1 ? ' disabled' : '') + '" onclick="sm_goTo(' + (current_page - 1) + ')">‹</button>' + pages.join('')
        + '<button class="nha-pag-btn' + (current_page === last_page ? ' disabled' : '') + '" onclick="sm_goTo(' + (current_page + 1) + ')">›</button>';
}
function sm_goTo(p) { if (p < 1) return; sm_page = p; sm_load(); }

/* ── Add Supplies ── */
async function sm_loadCategories() {
    if (sm_cats.length) return;
    try {
        const res = await fetch(SM_API + '/categories', { credentials: 'same-origin', headers: sm_headers() });
        const json = await res.json();
        if (json.success) sm_cats = json.data || [];
    } catch (e) { /* the list just stays empty */ }
    sm_$('sm-cat').innerHTML = '<option value="">Select a category…</option>' + sm_cats.map(c => '<option value="' + sm_esc(c.value) + '">' + sm_esc(c.label) + '</option>').join('');
}
/* the initial of each category's item code (shown first in the code box, editable) */
const SM_PREFIX = { '1-04-04-010-01': 'O-', '1-04-04-010-02': 'E-', '1-04-04-010-03': 'J-', '1-04-04-070': 'M-', '1-04-04-130': 'C-' };
const sm_prefix = () => SM_PREFIX[sm_$('sm-cat').value] || '';

/* the item picker: searches the template (code or description) IN THE CHOSEN CATEGORY; a word that is not in it is a new item — its code is entered below */
let sm_editing = false, sm_codeFor = '';
let sm_sel = null, sm_hits = [], sm_seq = 0, sm_ptimer = null, sm_codeEdited = false;
const sm_norm = v => String(v || '').trim().replace(/\s+/g, ' ').toLowerCase();

/* the item code box: the picked item's code (read-only), else the category's initial to type on (editable) */
function sm_syncCode() {
    const code = sm_$('sm-code'), hint = sm_$('sm-code-hint');
    if (sm_sel && sm_editing) {                      // the pencil's edit mode: the code can be changed with the name
        if (sm_codeFor !== sm_sel.item_code) { code.value = sm_sel.item_code; sm_codeFor = sm_sel.item_code; }
        code.readOnly = false; code.tabIndex = 0; code.style.background = '';
        hint.textContent = '(editing — changing it renames the code)';
    } else if (sm_sel) {
        sm_codeFor = '';
        code.value = sm_sel.item_code; code.readOnly = true; code.tabIndex = -1; code.style.background = 'var(--afims-surface-subtle, #F4F7FA)';
        hint.textContent = '(from the template)';
    } else {
        if (sm_codeFor !== '') { sm_codeFor = ''; sm_codeEdited = false; sm_codeDup = ''; code.value = ''; }
        if (code.readOnly || !sm_codeEdited) code.value = sm_prefix();
        code.readOnly = false; code.tabIndex = 0; code.style.background = '';
        hint.textContent = sm_$('sm-item').value.trim() ? '(new item — starts with the category initial, change it if needed)' : '';
    }
    // a code that already exists is shown in red (it cannot be duplicated)
    const bad = !!sm_codeDup && !code.readOnly;
    code.classList.toggle('sm-invalid', bad);
    hint.style.color = bad ? '#C0262D' : '';
    if (bad) hint.textContent = '(' + sm_codeDup + ')';
}
/* is the typed code already another item's? looked up in the whole template, shortly after typing */
let sm_codeDup = '', sm_cseq = 0, sm_ctimer = null;
async function sm_checkCode() {
    const mine = ++sm_cseq, v = sm_$('sm-code').value.trim();
    let dup = '';
    if (v && v !== sm_prefix() && !sm_$('sm-code').readOnly) {
        try {
            const res = await fetch(SM_API + '/list?' + new URLSearchParams({ category: '', search: v, limit: 50, page: 1 }), { credentials: 'same-origin', headers: sm_headers() });
            const json = await res.json();
            const hit = (json.data || []).find(h => sm_norm(h.item_code) === sm_norm(v) && (!sm_sel || h.item_code !== sm_sel.item_code));
            if (hit) dup = 'already exists';
        } catch (e) { /* the server checks again on save */ }
    }
    if (mine !== sm_cseq) return;
    sm_codeDup = dup; sm_syncCode();
}
function sm_renderPicker() {
    const typed = sm_$('sm-item').value.trim();
    const list = sm_$('sm-list');
    list.innerHTML = sm_hits.length
        ? sm_hits.map((h, i) => '<div class="sm-opt' + (sm_sel && sm_sel.item_code === h.item_code ? ' active' : '') + '" data-i="' + i + '">' + sm_esc(h.item_description)
            + '<small>' + sm_esc(h.item_code) + '</small>'
            + '<button type="button" class="sm-opt-edit" data-edit="' + i + '" title="Edit the name of this item" aria-label="Edit name">&#9998;</button></div>').join('')
        : '<div class="sm-empty">' + (typed ? 'No such item in this category.' : 'No items yet in this category.') + '</div>';
    if (!sm_sel) sm_editing = false;
    // in edit mode (the pencil beside an item) the box holds the item's name: saving renames it in the template
    sm_$('sm-picked').textContent = sm_sel
        ? 'On hand ' + sm_money(sm_sel.total_amount) + (sm_editing ? (typed && sm_norm(typed) !== sm_norm(sm_sel.item_description) ? ' — will be renamed to "' + typed + '"' : ' — editing the name') : '')
        : (typed ? '"' + typed + '" is not in the template. Enter its item code below to create it.' : '');
    sm_syncCode();
}
async function sm_searchItems() {
    if (sm_editing) return;          // the box is being used to edit a name, not to search
    const mine = ++sm_seq;
    try {
        const params = new URLSearchParams({ category: sm_$('sm-cat').value, search: sm_$('sm-item').value.trim(), limit: 20, page: 1 });
        const res = await fetch(SM_API + '/list?' + params, { credentials: 'same-origin', headers: sm_headers() });
        const json = await res.json();
        if (mine !== sm_seq) return;
        sm_hits = json.success ? (json.data || []) : [];
    } catch (e) { if (mine !== sm_seq) return; sm_hits = []; }
    // a description or code typed in full is the item itself
    const typed = sm_norm(sm_$('sm-item').value);
    const exact = typed ? sm_hits.find(h => sm_norm(h.item_description) === typed || sm_norm(h.item_code) === typed) : null;
    const newlyPicked = exact && (!sm_sel || sm_sel.item_code !== exact.item_code);   // typing another item's full name switches to that item
    if (newlyPicked) sm_sel = exact;
    sm_renderPicker();
    if (newlyPicked) sm_syncCost();
}
/* the pencil beside an item: pick it and edit its name in the Item box */
function sm_startEdit(h) {
    sm_sel = h; sm_editing = true; sm_codeDup = '';
    const input = sm_$('sm-item');
    input.value = h.item_description;
    sm_$('sm-combo').classList.remove('open');
    sm_renderPicker(); sm_syncCost();
    input.focus(); input.select();
}
function sm_pick(h) {
    sm_editing = false; sm_codeDup = '';
    sm_sel = h;
    sm_$('sm-item').value = h.item_description;
    sm_$('sm-combo').classList.remove('open');
    sm_renderPicker();
    sm_syncCost();
}
/* the Total Amount is typed with thousands separators and at most 2 decimals, and shows exactly 2 decimals when left (e.g. 1,250.50) */
const sm_unfmt = v => String(v ?? '').replace(/,/g, '').trim();
function sm_liveFmt(v, decimals = 2) {
    let s = sm_unfmt(v).replace(/[^0-9.]/g, ''), dec = '';
    const i = s.indexOf('.');
    if (i !== -1) { dec = '.' + s.slice(i + 1).replace(/\./g, '').slice(0, decimals); s = s.slice(0, i); }
    s = s.replace(/^0+(?=\d)/, '');
    return s.replace(/\B(?=(\d{3})+(?!\d))/g, ',') + dec;
}
const sm_fmt2 = n => n.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
/* the cost in the Add window: the full, unrounded value with thousands separators (at least 4 decimals shown, never cut — only the list page rounds to 4) */
function sm_fmtFull(raw) {
    if (raw === '' || isNaN(parseFloat(raw))) return '';
    const [i, d = ''] = String(raw).split('.');
    return i.replace(/^0+(?=\d)/, '').replace(/\B(?=(\d{3})+(?!\d))/g, ',') + '.' + d.padEnd(4, '0');
}
/* Total Amount = Cost Per Unit × Quantity (the quantity exists on the screen only; the amount and the cost are what is saved) */
/* the cost per unit is SHOWN with 4 decimals but kept (and saved) unrounded in sm_costRaw: the total is worked out from that, never from the rounded display */
let sm_costRaw = '';
function sm_calcTotal() {
    const cost = parseFloat(sm_costRaw), qty = parseFloat(sm_unfmt(sm_$('sm-qty').value));
    sm_$('sm-amount').value = !isNaN(cost) && !isNaN(qty) ? sm_fmt2(Math.round(cost * qty * 100) / 100) : '';      // display only: the server works out the saved amount
}
function sm_bindAmount() {
    const amt = sm_$('sm-amount'), cost = sm_$('sm-cost');
    amt.addEventListener('input', () => { amt.value = sm_liveFmt(amt.value, 2); });
    amt.addEventListener('blur', () => { const n = parseFloat(sm_unfmt(amt.value)); amt.value = isNaN(n) ? '' : sm_fmt2(n); });
    cost.addEventListener('input', () => { cost.value = sm_liveFmt(cost.value, 10); sm_costRaw = sm_unfmt(cost.value); sm_calcTotal(); });
    cost.addEventListener('focus', () => { if (sm_costRaw !== '') cost.value = sm_liveFmt(sm_costRaw, 10); });          // editing starts from the full value
    cost.addEventListener('blur', () => { cost.value = sm_fmtFull(sm_costRaw); });       // shown unrounded
    sm_$('sm-qty').addEventListener('input', e => {
        e.target.value = e.target.value.replace(/\D/g, '').replace(/^0+(?=\d)/, '');      // whole numbers only
        sm_calcTotal();
    });
}
/* the cost per unit follows the picked item (from the template); a new item, or one without a cost yet, is typed by the user — always editable */
function sm_syncCost() {
    const c = sm_$('sm-cost');
    if (sm_sel) {
        const has = sm_sel.unit_cost !== null && sm_sel.unit_cost !== undefined && sm_sel.unit_cost !== '';
        sm_costRaw = has ? String(sm_sel.unit_cost).replace(/(\.\d*?)0+$/, '$1').replace(/\.$/, '') : '';     // the stored value, unrounded
        c.value = has ? sm_fmtFull(sm_costRaw) : '';
    }
    sm_calcTotal();
}

function sm_bindPicker() {
    const input = sm_$('sm-item'), combo = sm_$('sm-combo');
    input.addEventListener('focus', () => { if (sm_editing) return; combo.classList.add('open'); sm_searchItems(); });
    input.addEventListener('input', () => {                      // typing is a new search: the picked item is dropped — except in edit mode (the pencil), where it edits the name
        if (sm_editing && input.value.trim()) { sm_renderPicker(); return; }
        sm_sel = null; sm_editing = false;
        combo.classList.add('open'); sm_renderPicker();
        clearTimeout(sm_ptimer); sm_ptimer = setTimeout(sm_searchItems, 250);
    });
    input.addEventListener('keydown', e => {
        if (e.key === 'Escape') combo.classList.remove('open');
        if (e.key === 'Enter' && sm_editing) { e.preventDefault(); return; }
        if (e.key === 'Enter' && combo.classList.contains('open') && sm_hits[0]) { e.preventDefault(); sm_pick(sm_hits[0]); }
    });
    sm_$('sm-list').addEventListener('mousedown', e => {
        const opt = e.target.closest('.sm-opt');
        if (!opt) return;
        e.preventDefault();
        const ed = e.target.closest('.sm-opt-edit');
        ed ? sm_startEdit(sm_hits[Number(ed.dataset.edit)]) : sm_pick(sm_hits[Number(opt.dataset.i)]);
    });
    input.addEventListener('blur', () => combo.classList.remove('open'));
    sm_$('sm-code').addEventListener('input', () => { sm_codeEdited = true; sm_codeDup = ''; sm_syncCode(); clearTimeout(sm_ctimer); sm_ctimer = setTimeout(sm_checkCode, 250); });
    sm_$('sm-cat').addEventListener('change', () => {            // another category: its items, its initial
        sm_sel = null; sm_codeDup = ''; sm_codeEdited = false; sm_$('sm-item').value = ''; sm_hits = [];
        ['sm-cost', 'sm-qty', 'sm-amount'].forEach(id => { sm_$(id).value = ''; }); sm_costRaw = ''; sm_syncCost();
        sm_renderPicker(); sm_searchItems();
    });
}

async function sm_openModal() {
    sm_showErr('');
    sm_sel = null; sm_editing = false; sm_codeDup = ''; sm_hits = []; sm_codeEdited = false;
    ['sm-item', 'sm-cost', 'sm-qty', 'sm-amount'].forEach(id => { sm_$(id).value = ''; }); sm_costRaw = '';
    await sm_loadCategories();
    sm_$('sm-cat').value = sm_cats.some(c => c.value === sm_category()) ? sm_category() : '';      // the category on screen, changeable to any other
    sm_renderPicker();
    sm_$('sm-overlay').classList.add('open');
    sm_$('sm-cat').value ? sm_$('sm-item').focus() : sm_$('sm-cat').focus();
    sm_searchItems();
}
function sm_closeModal() { sm_$('sm-overlay').classList.remove('open'); }
function sm_showErr(msg) { const e = sm_$('sm-err'); e.textContent = msg || ''; e.style.display = msg ? 'block' : 'none'; }
async function sm_save(ev) {
    ev.preventDefault();
    sm_showErr('');
    const typed = sm_$('sm-item').value.trim();
    const category = sm_$('sm-cat').value;
    if (!category) return sm_showErr('Select a category.');
    const body = { quantity: sm_unfmt(sm_$('sm-qty').value), unit_cost: sm_costRaw };    // the server saves the quantity and works out the amount (quantity × the unrounded cost)
    if (sm_sel) {
        body.item_code = sm_sel.item_code;
        if (sm_editing) {                                   // the pencil's edit mode: the name / code as edited rename the item
            body.item_description = typed;
            const nc = sm_$('sm-code').value.trim();
            if (!nc) return sm_showErr('Enter the item code.');
            if (nc !== sm_sel.item_code) body.new_item_code = nc;
        }
        if (!typed) return sm_showErr('Enter the item name.');
    }
    else {
        if (!typed) return sm_showErr('Select an item from the list.');
        const code = sm_$('sm-code').value.trim();
        if (!code || code === sm_prefix()) return sm_showErr('"' + typed + '" is not in the template: complete the item code to create it.');
        body.new_item = { item_code: code, item_description: typed, category };
    }
    if (sm_codeDup) return sm_showErr('Item code already exists.');
    if (!(parseFloat(sm_costRaw) > 0)) return sm_showErr('Enter the cost per unit.');
    if (!(parseFloat(body.quantity) > 0)) return sm_showErr('Enter the quantity.');
    sm_$('sm-save').disabled = true;
    window.PagePreloader?.show();
    try {
        const res = await fetch(SM_API + '/stock', { method: 'POST', credentials: 'same-origin', headers: sm_headers({ 'Content-Type': 'application/json' }), body: JSON.stringify(body) });
        const json = await res.json();
        if (!json.success) throw new Error(json.message || 'The supplies could not be saved.');
        sm_toast(json.message || 'Supplies added.', 'success');
        sm_closeModal();
        // show where the item is: the tab / card of its category
        const sub = Object.keys(SM_SUB_CATEGORY).find(k => SM_SUB_CATEGORY[k] === category);
        const tab = sub ? 'office' : (Object.keys(SM_CATEGORY).find(k => SM_CATEGORY[k] === category) || sm_activeTab);
        sm_activeTab = tab; if (sub) sm_activeSub = sub;
        sm_page = 1; sm_syncTab(); sm_load();
    } catch (e) {
        sm_showErr(e.message);
    } finally {
        sm_$('sm-save').disabled = false;
        window.PagePreloader?.hide();
    }
}

/* the Month filter: the current month on load; the column header says which month the totals are of */
function sm_monthLabel() {
    const v = sm_$('sm-month').value;
    sm_$('sm-th-amount').textContent = 'Total Amount';
}
function sm_initMonth() {
    const d = new Date();
    sm_$('sm-month').value = d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0');
    sm_$('sm-month').addEventListener('change', () => { sm_page = 1; sm_load(); });
    sm_$('sm-month-all').addEventListener('click', () => { sm_$('sm-month').value = ''; sm_page = 1; sm_load(); });
}

function sm_boot() {
    sm_initMonth();
    sm_syncTab();
    document.querySelectorAll('#sm-subcards .sm-card').forEach(c => {
        c.addEventListener('click', () => sm_switchSub(c.dataset.sub));
        c.addEventListener('keydown', e => { if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); sm_switchSub(c.dataset.sub); } });
    });
    sm_$('sm-refresh').addEventListener('click', () => { sm_page = 1; sm_activeTab === 'accounting' ? sm_acLoad() : sm_load(); });
    sm_$('sm-create-jev').addEventListener('click', () => sm_jevOpen(''));
    sm_$('sm-jev-close').addEventListener('click', sm_jevClose);
    sm_$('sm-mq-close').addEventListener('click', () => sm_$('sm-mq-overlay').classList.remove('open'));
    sm_$('sm-mq-overlay').addEventListener('mousedown', e => { if (e.target === sm_$('sm-mq-overlay')) sm_$('sm-mq-overlay').classList.remove('open'); });
    sm_$('sm-mq-year').addEventListener('input', sm_mqDraw);
    sm_$('sm-mq-grid').addEventListener('click', e => { const b = e.target.closest('.sm-mq-opt'); if (b && !b.disabled) sm_mqPick(b.dataset.month); });
    sm_$('sm-add').addEventListener('click', sm_openModal);
    sm_$('sm-close').addEventListener('click', sm_closeModal);
    sm_$('sm-cancel').addEventListener('click', sm_closeModal);
    sm_$('sm-card').addEventListener('submit', sm_save);
    sm_bindPicker();
    sm_bindAmount();
    let timer;
    const search = sm_$('sm-search'), clear = sm_$('sm-search-clear');
    search.addEventListener('input', () => { clear.hidden = !search.value; clearTimeout(timer); timer = setTimeout(() => { sm_page = 1; sm_load(); }, 300); });
    clear.addEventListener('click', () => { search.value = ''; search.focus(); clear.hidden = true; sm_page = 1; sm_load(); });
    sm_activeTab === 'accounting' ? sm_acLoad() : sm_load();
}

/* ══════════════════════════════════════════════════════════════
   ACCOUNTING ENTRIES   prefix: sm_ac / sm_pf / sm_jev   (GET /supplies/accounting-entries · accounting-proforma, POST accounting-submit)
   ONE JEV per month for ALL the categories — Debit the supplies expense, Credit the supplies inventory of each category (the amount recorded in the month).
═══════════════════════════════════════════════════════════════ */
const SM_JEV_STATUS = { DRAFT: 'Draft', FOR_SECTION_CHIEF: 'For Section Chief', FOR_DIVISION_MANAGER: 'For Division Manager', FOR_DEPARTMENT_MANAGER: 'For Department Manager', APPROVED: 'Approved', POSTED: 'Posted', REVERSED: 'Reversed' };
const sm_get = async url => (await fetch(url, { credentials: 'same-origin', cache: 'no-store', headers: sm_headers() })).json();
const sm_num = v => { const n = parseFloat(String(v || '').replace(/,/g, '')); return isFinite(n) && n > 0 ? Math.round(n * 100) / 100 : 0; };
const sm_chip = st => { const u = String(st || '').toUpperCase(); if (!u) return '—'; const ok = u === 'POSTED' || u === 'APPROVED';
    return '<span style="display:inline-block;padding:1px 8px;border-radius:10px;font-size:11px;font-weight:600;background:' + (ok ? '#DCFCE7' : '#FEF3C7') + ';color:' + (ok ? '#166534' : '#92400E') + ';">' + sm_esc(SM_JEV_STATUS[u] || u) + '</span>'; };
let sm_acRows = [], sm_pf = null, sm_pfRows = [];

async function sm_acLoad() {
    window.PagePreloader?.show();
    try {
        const json = await sm_get(SM_API + '/accounting-entries');
        if (!json.success) throw new Error(json.message || 'Failed to load.');
        sm_acRows = json.data || [];
        sm_$('sm-ac-tbody').innerHTML = sm_acRows.length ? sm_acRows.map((r, i) => '<tr>'
            + '<td style="white-space:nowrap;font-weight:600;text-align:center;">' + sm_esc(r.period) + '</td>'
            + '<td style="white-space:nowrap;font-weight:600;text-align:center;color:var(--afims-primary, #0035A9);">' + (sm_esc(r.jev_no) || '—') + '</td>'
            + '<td style="white-space:nowrap;text-align:center;">' + (sm_esc(r.jev_date) || '—') + '</td>'
            + '<td style="min-width:300px;white-space:normal;">' + (sm_esc(r.particulars) || '—') + '</td>'
            + '<td style="text-align:right;white-space:nowrap;"><strong>' + sm_money(r.amount) + '</strong></td>'
            + '<td style="white-space:nowrap;text-align:center;">' + sm_chip(r.jev_status) + '</td>'
            + '<td style="white-space:nowrap;text-align:center;"><button type="button" class="nha-btn nha-btn-secondary" style="font-size:12px;" onclick="sm_jevOpen(\'' + r.month + '\')">View</button></td></tr>').join('')
            : '<tr><td colspan="7"><div class="nha-empty nha-empty-sm"><span class="nha-empty-title">No accounting entry has been submitted yet. Use Create JEV.</span></div></td></tr>';
        sm_$('sm-ac-count').textContent = sm_acRows.length;
        sm_$('sm-ac-count-s').textContent = sm_acRows.length === 1 ? 'y' : 'ies';
    } catch (e) {
        sm_$('sm-ac-tbody').innerHTML = '<tr><td colspan="7"><div class="nha-empty nha-empty-sm"><span class="nha-empty-title">' + sm_esc(e.message) + '</span></div></td></tr>';
    } finally {
        window.PagePreloader?.hide();
    }
}

/* Create JEV: the user first CHOOSES THE MONTH (year + 12 months). A month that already has its JEV shows the JEV number and opens that JEV, read-only; a future month is disabled. */
const sm_ym = (y, m) => y + '-' + String(m).padStart(2, '0');
const SM_MONTHS = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
async function sm_mqOpen() {
    sm_$('sm-mq-year').value = new Date().getFullYear();
    sm_$('sm-mq-overlay').classList.add('open');
    sm_mqDraw();
    try {                                                   // the created months (from the list; fetched when the tab list was not loaded yet)
        const json = await sm_get(SM_API + '/accounting-entries');
        if (json.success) { sm_acRows = json.data || []; sm_mqDraw(); }
    } catch (e) { /* the months just show without their JEV numbers */ }
}
function sm_mqDraw() {
    const year = parseInt(sm_$('sm-mq-year').value, 10), now = new Date(), cur = sm_ym(now.getFullYear(), now.getMonth() + 1);
    sm_$('sm-mq-grid').innerHTML = SM_MONTHS.map((n, i) => {
        const month = sm_ym(year, i + 1), made = sm_acRows.find(r => r.month === month), future = month > cur;
        return '<button type="button" class="sm-mq-opt' + (made ? ' done' : '') + '" data-month="' + month + '"' + (future && !made ? ' disabled' : '') + '>' + n
            + '<small>' + (made ? sm_esc(made.jev_no || 'Created') : (future ? '—' : '')) + '</small></button>';
    }).join('');
}
function sm_mqPick(month) {
    sm_$('sm-mq-overlay').classList.remove('open');
    sm_jevOpen(month);
}

/* Create JEV (no month yet: the month is chosen first) / View a month: the month's report + pro-forma window (a submitted month opens read-only) */
function sm_jevOpen(month) {
    if (!month) { sm_mqOpen(); return; }
    sm_$('sm-jev-overlay').classList.add('open');
    sm_pfLoad(month);
}
function sm_jevClose() { sm_$('sm-jev-overlay').classList.remove('open'); }

/* the account of every row is searchable: type the code or the name, click a match; clear the box to search again */
function sm_pfBindAcct() {
    document.querySelectorAll('.nha-ss-dropdown[data-own="sm-pf"]').forEach(x => x.remove());
    const before = new Set(document.querySelectorAll('.nha-ss-dropdown'));
    const opts = ((sm_pf && sm_pf.accounts) || []).map(x => ({ value: x.code, label: x.title }));
    document.querySelectorAll('#sm-pf-rows .sm-pf-acct').forEach(inp => {
        const i = Number(inp.closest('.sm-jrow').dataset.i);
        const show = () => { const a = opts.find(x => x.value === sm_pfRows[i].code); inp.value = a ? a.value + ' - ' + a.label : ''; };
        nhaSearchableSelect(inp, opts, o => { if (o) sm_pfRows[i].code = o.value; show(); });
        inp.addEventListener('focus', () => { inp.value = ''; inp.dispatchEvent(new Event('input')); });   // the box opens empty, ready to search
        inp.addEventListener('input', () => { if (!inp.value.trim()) sm_pfRows[i].code = ''; });             // the account was removed: it is chosen again from the search
        inp.addEventListener('blur', show);
        show();
    });
    document.querySelectorAll('.nha-ss-dropdown').forEach(x => { if (!before.has(x)) x.dataset.own = 'sm-pf'; });
}
function sm_pfRowsDraw() {
    const c = sm_pf.created, box = sm_$('sm-pf-rows');
    if (c) {
        box.innerHTML = sm_pfRows.map(r => '<div class="sm-jrow"><input type="text" class="nha-filter-input" value="' + sm_esc(r.label) + '" readonly tabindex="-1"><input type="text" class="nha-filter-input num" value="' + (r.debit ? sm_money(r.debit) : '') + '" readonly tabindex="-1"><input type="text" class="nha-filter-input num" value="' + (r.credit ? sm_money(r.credit) : '') + '" readonly tabindex="-1"><span></span></div>').join('');
    } else {
        box.innerHTML = sm_pfRows.map((r, i) => '<div class="sm-jrow" data-i="' + i + '"><input type="text" class="nha-filter-input sm-pf-acct" placeholder="Search the account (code or name)" autocomplete="off">'
            + '<input type="text" inputmode="decimal" class="nha-filter-input num sm-pf-deb" placeholder="0.00" value="' + (r.debit ? sm_money(r.debit) : '') + '">'
            + '<input type="text" inputmode="decimal" class="nha-filter-input num sm-pf-crd" placeholder="0.00" value="' + (r.credit ? sm_money(r.credit) : '') + '">'
            + '<button type="button" class="sm-jdel" title="Remove the row">&times;</button></div>').join('');
    }
    if (!c) sm_pfBindAcct();
    sm_pfTotals();
}
function sm_pfTotals() {
    const td = sm_pfRows.reduce((x, r) => x + (r.debit || 0), 0), tc = sm_pfRows.reduce((x, r) => x + (r.credit || 0), 0);
    sm_$('sm-pf-td').textContent = sm_money(td); sm_$('sm-pf-tc').textContent = sm_money(tc);
    const bal = sm_$('sm-pf-bal'), diff = Math.round((td - tc) * 100) / 100;
    bal.textContent = diff === 0 ? (td > 0 ? 'Balanced' : '') : 'Out of balance by ₱' + sm_money(Math.abs(diff)) + ' (' + (diff > 0 ? 'Debit' : 'Credit') + ' is higher)';
    bal.style.color = diff === 0 ? '#166534' : '#B91C1C';
}
const sm_pfEntries = () => sm_pfRows.filter(r => r.code || r.debit || r.credit).map(r => ({ account_code: r.code, debit: r.debit || 0, credit: r.credit || 0 }));
function sm_pfMsg(kind, text) { const m = sm_$('sm-pf-msg'); m.className = 'sm-jmsg' + (kind ? ' ' + kind : ''); m.innerHTML = text || ''; if (text && kind === 'err') m.scrollIntoView({ block: 'nearest' }); }

/* the report (left) as a PREVIEW, like the Quarterly Depreciation Schedule of Property Records: a paper document in a frame — National Housing Authority, the title, the month, then
   Item Code, Description and Total Amount of the items with an amount in the month, ONE PAGE PER CATEGORY with its total, and the grand total at the end. cat = one category, '' = all. */
const SM_REPORT_CSS = 'body{font-family:Arial,Helvetica,sans-serif;font-size:9pt;color:#000;margin:0;background:#fff;} .pg{padding:14px 18px 22px;} .pg + .pg{border-top:2px dashed #b8bfcc;margin-top:6px;}'
    + ' .ttl{text-align:center;font-weight:700;line-height:1.5;margin-bottom:10px;} .ttl div:first-child{font-size:10pt;} .cat{font-weight:700;margin:8px 0 5px;}'
    + ' table{width:100%;border-collapse:collapse;table-layout:fixed;} th,td{border:1px solid #000;padding:4px 6px;vertical-align:top;} th{text-align:center;font-size:8.5pt;background:#f1f3f9;}'
    + ' td.c{text-align:center;white-space:nowrap;} td.n{text-align:right;white-space:nowrap;} tr.tot td{font-weight:700;background:#f7f8fb;} tr.tot td.l{text-align:center;} tr.grand td{font-weight:700;border-top:2px solid #000;}';
function sm_reportDoc(d, cat) {
    const rows = d.report || [], esc = sm_esc;
    const cats = (d.reference || []).filter(c => (!cat || c.account === cat) && rows.some(r => r.category === c.account));
    if (!cats.length) return '';
    const month = String(d.period || '').toUpperCase();
    let grand = 0;
    const pages = cats.map(c => {
        const items = rows.filter(r => r.category === c.account);
        const sub = items.reduce((x, r) => x + Number(r.total_amount || 0), 0);
        grand += sub;
        return '<div class="pg"><div class="ttl"><div>National Housing Authority</div><div>REPORT OF SUPPLIES AND MATERIALS</div><div>FOR THE MONTH OF ' + esc(month) + '</div></div>'
            + '<div class="cat">' + esc(c.account) + '  - ' + esc(c.name) + '</div>'
            + '<table><colgroup><col style="width:22%"><col style="width:54%"><col style="width:24%"></colgroup><thead><tr><th>ITEM CODE</th><th>DESCRIPTION</th><th>TOTAL AMOUNT</th></tr></thead><tbody>'
            + items.map(r => '<tr><td class="c">' + esc(r.item_code) + '</td><td>' + esc(r.item_description) + '</td><td class="n">' + sm_money(r.total_amount) + '</td></tr>').join('')
            + '<tr class="tot"><td class="l" colspan="2">TOTAL ' + esc(c.name.toUpperCase()) + '</td><td class="n">' + sm_money(sub) + '</td></tr></tbody></table></div>';
    });
    const last = cats.length > 1 && !cat ? '<div class="pg"><div class="ttl"><div>National Housing Authority</div><div>REPORT OF SUPPLIES AND MATERIALS</div><div>FOR THE MONTH OF ' + esc(month) + '</div></div>'
        + '<table><colgroup><col style="width:76%"><col style="width:24%"></colgroup><thead><tr><th>CATEGORY</th><th>TOTAL AMOUNT</th></tr></thead><tbody>'
        + cats.map(c => '<tr><td>' + esc(c.account) + '  - ' + esc(c.name) + '</td><td class="n">' + sm_money(rows.filter(r => r.category === c.account).reduce((x, r) => x + Number(r.total_amount || 0), 0)) + '</td></tr>').join('')
        + '<tr class="grand"><td style="text-align:center;">GRAND TOTAL</td><td class="n">' + sm_money(grand) + '</td></tr></tbody></table></div>' : '';
    return '<!DOCTYPE html><html><head><meta charset="utf-8"><style>' + SM_REPORT_CSS + '</style></head><body>' + pages.join('') + last + '</body></html>';
}
let sm_zoom = 100;

/* the left panel: Report — month, the zoom control, the category filter and the preview frame */
function sm_reportPanel(d) {
    const doc = sm_reportDoc(d, '');
    const head = '<div style="display:flex;align-items:center;justify-content:space-between;gap:8px;margin-bottom:10px;"><div class="sm-sec" style="margin:0;">Report — ' + sm_esc(d.period) + '</div>'
        + (doc ? '<div class="sm-zoom" title="Zoom (Ctrl + mouse wheel inside the report)"><button type="button" id="sm-zoom-out">−</button><button type="button" id="sm-zoom-val">100%</button><button type="button" id="sm-zoom-in">+</button></div>' : '') + '</div>';
    if (!doc) return head + '<div style="padding:20px;text-align:center;color:var(--afims-text-muted, #62657E);font-size:12px;">No supplies were recorded in ' + sm_esc(d.period) + '.</div>';
    const cats = (d.reference || []).filter(c => (d.report || []).some(r => r.category === c.account));
    return head + '<div style="display:flex;align-items:center;gap:8px;margin-bottom:8px;"><label class="nha-filter-label" style="margin:0;white-space:nowrap;">Category</label>'
        + '<select id="sm-rep-cat" class="nha-filter-select"><option value="">All categories</option>' + cats.map(c => '<option value="' + sm_esc(c.account) + '">' + sm_esc(c.account + ' - ' + c.name) + '</option>').join('') + '</select></div>'
        + '<iframe id="sm-rep-frame" class="sm-rep-frame" title="Report of supplies and materials"></iframe>'
        + '<div style="margin-top:8px;font-size:11px;color:var(--afims-text-muted, #62657E);">The items recorded in ' + sm_esc(d.period) + '. The entries on the right can be changed.</div>';
}
/* the preview frame: the report document, the zoom buttons / Ctrl + wheel, and the category filter */
function sm_bindReport(d) {
    const fr = sm_$('sm-rep-frame');
    if (!fr) return;
    sm_zoom = 100;
    const apply = () => { sm_$('sm-zoom-val').textContent = sm_zoom + '%'; try { fr.contentDocument.body.style.zoom = sm_zoom / 100; } catch (e) { /* not ready */ } };
    fr.addEventListener('load', () => {
        apply();
        try { fr.contentDocument.addEventListener('wheel', e => { if (!e.ctrlKey) return; e.preventDefault(); sm_zoom = Math.min(250, Math.max(40, sm_zoom + (e.deltaY < 0 ? 10 : -10))); apply(); }, { passive: false }); } catch (e) { /* not ready */ }
    });
    fr.srcdoc = sm_reportDoc(d, '');
    sm_$('sm-zoom-out').addEventListener('click', () => { sm_zoom = Math.max(40, sm_zoom - 10); apply(); });
    sm_$('sm-zoom-in').addEventListener('click', () => { sm_zoom = Math.min(250, sm_zoom + 10); apply(); });
    sm_$('sm-zoom-val').addEventListener('click', () => { sm_zoom = 100; apply(); });
    sm_$('sm-rep-cat').addEventListener('change', e => { fr.srcdoc = sm_reportDoc(d, e.target.value) || '<p style="font-family:Arial;padding:16px;font-size:12px;">No item of this category in the month.</p>'; });
}

async function sm_pfLoad(month) {
    sm_$('sm-jev-body').innerHTML = '<div class="nha-loader"><div class="nha-spinner-sm"></div> Loading…</div>';
    try {
        const json = await sm_get(SM_API + '/accounting-proforma?month=' + encodeURIComponent(month));
        if (!json.success) throw new Error(json.message || 'Failed to load the pro-forma.');
        const d = sm_pf = json.data, c = d.created;
        sm_pfRows = c ? (c.lines || []).map(l => ({ label: l.account_code + ' - ' + (l.account_title || ''), code: l.account_code, debit: Number(l.debit) || 0, credit: Number(l.credit) || 0 }))
                      : (d.lines || []).map(l => ({ code: l.account_code, debit: Number(l.debit) || 0, credit: Number(l.credit) || 0 }));
        const note = c ? 'Submitted as Journal Entry Voucher <strong>' + sm_esc(c.jev_no) + '</strong>' + (c.jev_status ? ' (' + sm_esc(String(c.jev_status).replace(/_/g, ' ').toLowerCase()) + ')' : '') + ' — read-only. <a href="JournalEntryVoucher">Open Journal Entry Vouchers</a>'
            : d.amount <= 0 ? 'No supplies were recorded in ' + sm_esc(d.period) + ' — there is nothing to record.'
            : !d.can_create ? 'The supplies of ' + sm_esc(d.period) + ' cannot be recorded yet.'
            : '';
        const bookOpts = (d.books || []).map(b => '<option value="' + sm_esc(b.value) + '"' + (c ? (String(b.value) === String(c.book_id) ? ' selected' : '') : (b.label === 'Main Office' ? ' selected' : '')) + '>' + sm_esc(b.label) + '</option>').join('');
        sm_$('sm-jev-body').innerHTML =
            '<div class="sm-jmsg" id="sm-pf-msg"></div>'
            + '<div class="sm-split"><div class="sm-panel">' + sm_reportPanel(d) + '</div><div class="sm-panel"><div class="sm-sec">Pro-forma JEV</div>'
            + '<div class="nha-filter-group" style="margin-bottom:12px;"><label class="nha-filter-label">Book <span style="color:#DC3545;">*</span></label><select id="sm-pf-book" class="nha-filter-select"' + (c ? ' disabled' : '') + '><option value="">Select the book</option>' + bookOpts + '</select></div>'
            + '<div class="nha-filter-group" style="margin-bottom:12px;"><label class="nha-filter-label">Particulars <span style="font-weight:400;">(optional)</span></label><textarea id="sm-pf-part" class="nha-filter-input" rows="2" style="width:100%;height:auto;padding:8px 10px;"' + (c ? ' readonly' : '') + '>' + sm_esc(c ? c.particulars : d.particulars) + '</textarea></div>'
            + '<div class="sm-jrow head"><div>Account Code - Account Name</div><div style="text-align:center;">Debit (₱)</div><div style="text-align:center;">Credit (₱)</div><div></div></div>'
            + '<div id="sm-pf-rows"></div>'
            + '<div class="sm-jrow tot"><div style="text-align:right;">TOTAL</div><div class="num">₱ <span id="sm-pf-td">0.00</span></div><div class="num">₱ <span id="sm-pf-tc">0.00</span></div><div></div></div>'
            + '<div style="display:flex;justify-content:space-between;align-items:center;margin-top:8px;">' + (c ? '<span></span>' : '<button type="button" class="nha-btn nha-btn-secondary" id="sm-pf-add" style="font-size:12px;">+ Add row</button>') + '<span id="sm-pf-bal" style="font-size:12px;font-weight:600;"></span></div>'
            + '<div style="display:flex;justify-content:flex-end;gap:8px;margin-top:14px;"><button type="button" class="nha-btn nha-btn-secondary" id="sm-pf-print" style="font-size:12px;">Print JEV</button>'
            + '<button type="button" class="nha-btn nha-btn-primary" id="sm-pf-save" style="font-size:12px;"' + (d.can_create ? '' : ' disabled') + (c ? ' hidden' : '') + '>Submit</button></div></div></div>';
        sm_pfMsg(c ? 'ok' : (note ? 'note' : ''), note);
        sm_bindReport(d);
        sm_pfRowsDraw();
        sm_$('sm-pf-print').addEventListener('click', sm_pfPrint);
        sm_$('sm-pf-save').addEventListener('click', sm_pfSubmit);
        if (!c) {
            const box = sm_$('sm-pf-rows');
            const idx = e => Number(e.target.closest('.sm-jrow').dataset.i);
            box.addEventListener('change', e => {
                const i = idx(e), r = sm_pfRows[i], row = e.target.closest('.sm-jrow');
                if (e.target.classList.contains('sm-pf-acct')) { r.code = e.target.value; return; }
                if (e.target.classList.contains('sm-pf-deb')) { r.debit = sm_num(e.target.value); if (r.debit) r.credit = 0; }
                if (e.target.classList.contains('sm-pf-crd')) { r.credit = sm_num(e.target.value); if (r.credit) r.debit = 0; }
                row.querySelector('.sm-pf-deb').value = r.debit ? sm_money(r.debit) : ''; row.querySelector('.sm-pf-crd').value = r.credit ? sm_money(r.credit) : '';
                sm_pfTotals();
            });
            box.addEventListener('input', e => {
                const i = idx(e), r = sm_pfRows[i];
                if (e.target.classList.contains('sm-pf-deb')) { r.debit = sm_num(e.target.value); sm_pfTotals(); }
                if (e.target.classList.contains('sm-pf-crd')) { r.credit = sm_num(e.target.value); sm_pfTotals(); }
            });
            box.addEventListener('click', e => { if (e.target.closest('.sm-jdel')) { sm_pfRows.splice(idx(e), 1); sm_pfRowsDraw(); } });
            sm_$('sm-pf-add').addEventListener('click', () => { sm_pfRows.push({ code: '', debit: 0, credit: 0 }); sm_pfRowsDraw(); });
        }
    } catch (e) {
        sm_pf = null;
        sm_$('sm-jev-body').innerHTML = '<div class="sm-jmsg err">' + sm_esc(e.message) + '</div>';
    }
}
function sm_pfPrint() {
    const d = sm_pf;
    if (!d || typeof prp_open !== 'function') return;
    const b = sm_$('sm-pf-book');
    const lines = d.created ? (d.created.lines || []).map(l => ({ account_code: l.account_code, account_title: l.account_title, debit: Number(l.debit) || 0, credit: Number(l.credit) || 0 }))
        : sm_pfEntries().map(e => ({ ...e, account_title: ((d.accounts || []).find(a => a.code === e.account_code) || {}).title || e.account_code }));
    prp_open({ office: b && b.value ? b.options[b.selectedIndex].text : '', particulars: String(sm_$('sm-pf-part').value || d.particulars).trim(), lines,
               ...(d.created ? { jev_number: d.created.jev_no, jev_date: d.created.jev_date } : {}) }, { type: 'JEV' });
}
async function sm_pfSubmit() {
    const d = sm_pf, btn = sm_$('sm-pf-save'), book = sm_$('sm-pf-book').value;
    if (!book) return sm_pfMsg('err', 'Select the Book of Accounts.');
    const entries = sm_pfEntries();
    if (entries.some(e => !e.account_code)) return sm_pfMsg('err', 'Choose the account of every row.');
    if (entries.some(e => (e.debit > 0) === (e.credit > 0))) return sm_pfMsg('err', 'Every row needs either a Debit or a Credit amount.');
    const td = entries.reduce((x, e) => x + e.debit, 0), tc = entries.reduce((x, e) => x + e.credit, 0);
    if (!(td > 0) || Math.abs(td - tc) > 0.004) return sm_pfMsg('err', 'Debit and Credit must be equal and greater than zero.');
    btn.disabled = true;
    window.PagePreloader?.show();
    try {
        const res = await fetch(SM_API + '/accounting-submit', { method: 'POST', credentials: 'same-origin', headers: sm_headers({ 'Content-Type': 'application/json' }),
            body: JSON.stringify({ month: d.month, book_id: book, particulars: sm_$('sm-pf-part').value, entries }) });
        const json = await res.json();
        if (!json.success) throw new Error((json.errors && json.errors.length ? json.errors.join(' ') : '') || json.message || 'Failed to create the JEV.');
        sm_toast(json.message || 'Journal Entry Voucher created.', 'success');
        if (sm_activeTab === 'accounting') sm_acLoad();
        await sm_pfLoad(d.month);                // redrawn read-only from the saved JEV
    } catch (e) {
        sm_pfMsg('err', sm_esc(e.message));
        btn.disabled = false;
    } finally {
        window.PagePreloader?.hide();
    }
}

/* start last: everything above (the Accounting Entries consts included) is defined by now */
if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', sm_boot); else sm_boot();
</script>
<?php
// Print JEV → the shared print preview (prp_open), the same as the IAR module's pro-forma.
include_once __DIR__ . '/readone/print-preview-readone.php';
?>
