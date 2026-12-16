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
#sm-jev-overlay { display:none; position:fixed; inset:0; z-index:9100; padding:16px; box-sizing:border-box; background:rgba(15,32,69,.55); align-items:stretch; justify-content:center; overflow:hidden; }
#sm-jev-overlay.open { display:flex; }
#sm-jev { width:100%; max-width:1840px; margin:auto; height:calc(100vh - 32px); display:flex; flex-direction:column; background:var(--afims-surface, #fff); border-radius:12px; box-shadow:0 20px 50px rgba(0,0,0,.3); overflow:hidden; }
#sm-jev .sm-hdr { display:flex; align-items:center; justify-content:space-between; gap:12px; padding:16px 20px; border-bottom:1px solid var(--afims-border, #E4ECF2); }
#sm-jev .sm-hdr h3 { margin:0; font-size:16px; font-weight:700; color:var(--afims-heading-fill, #000E3E); }
html.afims-dark[data-bs-theme="dark"] #sm-jev .sm-hdr h3 { color:#fff; }
#sm-jev .sm-x { border:0; background:none; font-size:22px; line-height:1; cursor:pointer; color:var(--afims-text-secondary, #5B5E73); }
#sm-jev .sm-jbody { padding:18px 20px; flex:1; min-height:0; display:flex; flex-direction:column; }
#sm-jev .sm-jbody .sm-split { flex:1; min-height:0; align-items:stretch; }
#sm-jev .sm-jbody .sm-panel { min-height:0; overflow-y:auto; }   /* each side scrolls on its own: the report (left) never moves the window */
@media (max-width:1000px) { #sm-jev .sm-jbody { overflow:auto; } #sm-jev .sm-jbody .sm-split { flex:none; } #sm-jev .sm-jbody .sm-panel { overflow:visible; } }
/* LEFT = the report of the month, RIGHT = the pro-forma JEV (like the Depreciation Entries window) */
.sm-split { display:grid; grid-template-columns:minmax(0, 1.5fr) minmax(0, 1fr); gap:20px; align-items:start; }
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
#sm-card { max-width:1040px; }
#sm-card .sm-top { display:grid; grid-template-columns:1fr 1.2fr 1.2fr; gap:14px; }
#sm-card .sm-lines-wrap { border:1px solid var(--afims-border, #E4ECF2); border-radius:8px; overflow-x:auto; }
#sm-card table.sm-lines { width:100%; border-collapse:collapse; min-width:820px; }
#sm-card table.sm-lines th { padding:9px 8px; text-align:left; font-size:11px; font-weight:700; text-transform:uppercase; letter-spacing:.3px; color:var(--afims-text-secondary, #5B5E73); background:var(--afims-surface-subtle, #F4F7FA); border-bottom:1px solid var(--afims-border, #E4ECF2); }
#sm-card table.sm-lines td { padding:8px; vertical-align:top; border-bottom:1px solid var(--afims-border, #EEF2F6); }
#sm-card table.sm-lines td .nha-filter-input { width:100%; box-sizing:border-box; }
#sm-card .r-note { min-height:0; margin:4px 0 0; }
#sm-card .sm-del { border:0; background:none; font-size:20px; line-height:1; cursor:pointer; color:var(--afims-text-secondary, #5B5E73); padding:4px 8px; border-radius:4px; }
#sm-card .sm-del:hover { background:#FDECEE; color:#C0262D; }
#sm-card .sm-lines-foot { display:flex; align-items:center; justify-content:space-between; margin-top:10px; }
#sm-card .sm-grand { font-size:13px; color:var(--afims-text-secondary, #5B5E73); }
#sm-card .sm-grand strong { font-size:15px; color:var(--afims-text, #1B2A4A); margin-left:6px; }
#sm-card #sm-pop { position:fixed; right:auto; z-index:9300; }
@media (max-width: 760px) { #sm-card .sm-top { grid-template-columns:1fr; } }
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
            <button id="sm-preview" type="button" class="nha-btn-hdr" style="background:var(--afims-primary, #0035A9);display:none;" title="Preview the Materials and Supplies Issue Journal of the month">
                <svg width="13" height="13" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z"/></svg>
                Preview Report
            </button>
            <button id="sm-add" type="button" class="nha-btn-hdr" style="background:var(--afims-success, #11A752);" title="Add a supply item to the master list">
                <svg width="13" height="13" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4v16m8-8H4"/></svg>
                Add Supplies
            </button>
            <button id="sm-create-jev" type="button" class="nha-btn-hdr" style="background:var(--afims-primary, #0035A9);display:none;" title="Create the Journal Entry Voucher of a month (all the categories together)">
                <svg width="13" height="13" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4v16m8-8H4"/></svg>
                Create JEV
            </button>
        </div>
    </div>

    <!-- ── TABS ───────────────────────────────────────────── -->
    <div class="nha-tabs no-print" id="sm-tabs">
        <button type="button" class="nha-tab active" data-tab="office" onclick="sm_switchTab('office')">Office Supplies</button>
        <button type="button" class="nha-tab" data-tab="medical" onclick="sm_switchTab('medical')">Medical, Dental and Laboratory Supplies</button>
        <button type="button" class="nha-tab" data-tab="construction" onclick="sm_switchTab('construction')">Construction Materials</button>
        <button type="button" class="nha-tab" data-tab="issuances" onclick="sm_switchTab('issuances')">Issuances</button>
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
            <!-- the category tabs: Date From (January 1 of the current year) to As of Date (today) -->
            <div class="nha-filter-group nha-filter-group-fixed" id="sm-range-from">
                <label class="nha-filter-label" for="sm-date-from">Date From</label>
                <input type="date" id="sm-date-from" class="nha-filter-input">
            </div>
            <div class="nha-filter-group nha-filter-group-fixed" id="sm-range-to">
                <label class="nha-filter-label" for="sm-date-to">As of Date</label>
                <input type="date" id="sm-date-to" class="nha-filter-input">
            </div>
            <!-- Issuances only: Month -->
            <div class="nha-filter-group" id="sm-month-grp">
                <label class="nha-filter-label" for="sm-month">Month</label>
                <div style="display:flex;gap:6px;align-items:center;">
                    <input type="month" id="sm-month" class="nha-filter-input" title="Show the total amount of the entries created in this month">
                    <button type="button" class="nha-btn-act" id="sm-month-all" title="Show the total of every month">All</button>
                </div>
            </div>
        </div>
    </div>

    <!-- ── LIST ───────────────────────────────────────────── -->
    <div id="sm-list-title" style="display:none;align-items:center;gap:8px;text-align:left;font-weight:700;font-size:15px;letter-spacing:.3px;margin:6px 0 10px;color:var(--afims-text, #1B2A4A);"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="var(--afims-primary, #0035A9)" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><line x1="8" y1="6" x2="21" y2="6"/><line x1="8" y1="12" x2="21" y2="12"/><line x1="8" y1="18" x2="21" y2="18"/><line x1="3" y1="6" x2="3.01" y2="6"/><line x1="3" y1="12" x2="3.01" y2="12"/><line x1="3" y1="18" x2="3.01" y2="18"/></svg><span id="sm-list-title-text"></span></div>
    <div class="nha-table-wrap">
        <div class="nha-tbl-scroll">
            <table class="nha-tbl">
                <thead>
                    <tr id="sm-thead-row"></tr>
                </thead>
                <tbody id="sm-tbody">
                    <tr><td colspan="7"><div class="nha-loader"><div class="nha-spinner-sm"></div> Loading…</div></td></tr>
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

    <!-- ── ADD SUPPLIES: ONE RIS No. · Account Code · Department, then any number of items (one line each: item, item code if new, cost per unit, quantity, total) ───────── -->
    <div id="sm-overlay">
        <form id="sm-card" role="dialog" aria-modal="true" aria-labelledby="sm-title" autocomplete="off">
            <div class="sm-hdr"><h3 id="sm-title">Add Supplies</h3><button type="button" class="sm-x" id="sm-close" aria-label="Close">&times;</button></div>
            <div class="sm-body">
                <div class="sm-err" id="sm-err" role="alert"></div>
                <div class="sm-top">
                    <div class="sm-grp"><label for="sm-ris">RIS No. <span class="req">*</span></label>
                        <input type="text" id="sm-ris" class="nha-filter-input" maxlength="50" placeholder="Requisition and Issue Slip number" autocomplete="off">
                    </div>
                    <div class="sm-grp"><label for="sm-cat">Account Code <span class="req">*</span></label>
                        <select id="sm-cat" class="nha-filter-input"><option value="">Select an account code…</option></select>
                    </div>
                    <div class="sm-grp"><label for="sm-rc">Department <span class="req">*</span></label>
                        <input type="text" id="sm-rc" class="nha-filter-input" placeholder="Search the department…" autocomplete="off">
                    </div>
                </div>
                <div class="sm-lines-wrap">
                    <table class="sm-lines">
                        <thead><tr><th>Item <span class="req">*</span></th><th style="width:150px;">Item Code</th><th style="width:150px;text-align:right;">Cost Per Unit</th><th style="width:100px;text-align:right;">Quantity <span class="req">*</span></th><th style="width:140px;text-align:right;">Total Amount</th><th style="width:34px;"></th></tr></thead>
                        <tbody id="sm-lines"></tbody>
                    </table>
                </div>
                <div class="sm-lines-foot">
                    <button type="button" class="nha-btn-act" id="sm-add-line">+ Add item</button>
                    <span class="sm-grand">Total <strong id="sm-grand">0.00</strong></span>
                </div>
                <div class="sm-list" id="sm-pop"></div>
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
const SM_TABS = ['office', 'medical', 'construction', 'issuances', 'accounting'];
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
    const acc = sm_activeTab === 'accounting';                       // Accounting Entries: its own list, no cards / search / Add Supplies
    document.querySelectorAll('#sm-tabs .nha-tab').forEach(b => b.classList.toggle('active', b.dataset.tab === sm_activeTab));
    const iss = sm_activeTab === 'issuances';                        // Issuances: the supplies added and not yet in a JEV (all categories) — Add Supplies is here
    sm_$('sm-stock-pane').hidden = acc;
    sm_$('sm-ac-pane').hidden = !acc;
    sm_$('sm-add').style.display = iss ? '' : 'none';
    sm_$('sm-preview').style.display = acc ? 'none' : '';
    sm_$('sm-preview').title = iss ? 'Preview the Materials and Supplies Issue Journal of the month' : 'Preview the Consolidated Detailed Supplies Inventory Report';
    sm_drawHead(iss);
    // Issuances: filtered by Month; a category tab: Date From → As of Date, titled LIST OF …
    sm_$('sm-month-grp').style.display = iss ? '' : 'none';
    sm_$('sm-range-from').style.display = sm_$('sm-range-to').style.display = iss ? 'none' : '';
    const ttl = sm_$('sm-list-title');
    ttl.style.display = iss ? 'none' : 'flex';
    const sub = { office: 'OFFICE SUPPLIES', electrical: 'ELECTRICAL SUPPLIES', janitorial: 'JANITORIAL SUPPLIES' };
    sm_$('sm-list-title-text').textContent = 'LIST OF ' + (sm_activeTab === 'office' ? sub[sm_activeSub] : (sm_activeTab === 'medical' ? 'MEDICAL, DENTAL AND LABORATORY SUPPLIES' : 'CONSTRUCTION MATERIALS'));
    sm_$('sm-create-jev').style.display = (acc || iss) ? '' : 'none';
    sm_$('sm-subcards').style.display = sm_activeTab === 'office' ? '' : 'none';
    document.querySelectorAll('#sm-subcards .sm-card').forEach(c => c.classList.toggle('selected', c.dataset.sub === sm_activeSub));
    try {                                                    // remembered in the URL (replaceState: no history entries)
        const url = new URL(window.location.href);
        url.searchParams.set('tab', sm_activeTab);
        if (sm_activeTab === 'office') url.searchParams.set('sub', sm_activeSub); else url.searchParams.delete('sub');
        window.history.replaceState(window.history.state, '', url);
    } catch (e) { /* the tab just is not remembered */ }
}
const sm_loadTab = () => sm_activeTab === 'accounting' ? sm_acLoad() : sm_load();
function sm_switchTab(tab) { if (!SM_TABS.includes(tab) || tab === sm_activeTab) return; sm_activeTab = tab; sm_page = 1; sm_syncTab(); sm_loadTab(); }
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
        // Issuances = every item added and not yet taken to the books by a JEV (all categories); a category tab lists only what a JEV has taken (posted)
        const iss = sm_activeTab === 'issuances';
        const params = new URLSearchParams({ category: iss ? '' : sm_category(), status: iss ? 'pending' : 'posted', search: sm_$('sm-search').value || '', page: sm_page, limit: SM_PAGE_SIZE });
        params.set('with_amount', '1');                                                // only the items that have an amount (none = not listed)
        if (iss) { if (sm_$('sm-month').value) params.set('month', sm_$('sm-month').value); }      // Issuances: the entries of that month (1st to last day)
        else {                                                                                    // a category tab: Date From → As of Date
            if (sm_$('sm-date-from').value) params.set('date_from', sm_$('sm-date-from').value);
            if (sm_$('sm-date-to').value) params.set('date_to', sm_$('sm-date-to').value);
        }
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
/* the column heads: Issuances shows the account code and the responsibility center too; a category tab is just # · Item Code · Items · Total Amount · Cost Per Unit */
function sm_drawHead(iss) {
    sm_$('sm-thead-row').innerHTML = iss
        ? '<th>#</th><th>RIS No.</th><th>Item Code</th><th>Item</th><th>Department</th><th style="text-align:right;">Unit Cost</th><th style="text-align:right;">Total Cost</th><th>Account Code</th>'
        : '<th>#</th><th>Item Code</th><th>Items</th><th style="text-align:right;">Total Amount</th><th style="text-align:right;">Cost Per Unit</th>';
}
function sm_render(rows, p) {
    const tbody = sm_$('sm-tbody');
    const { current_page = 1, last_page = 1, total = 0, per_page = SM_PAGE_SIZE } = p;
    if (!rows.length) {
        tbody.innerHTML = '<tr><td colspan="'+ (sm_activeTab === 'issuances' ? 8 : 5) +'"><div class="nha-empty nha-empty-sm"><span class="nha-empty-title">No supplies with an amount found.</span></div></td></tr>';
    } else {
        const offset = (current_page - 1) * per_page;
        tbody.innerHTML = rows.map((r, i) => {
            const seq  = '<td class="nha-td-seq">' + (offset + i + 1) + '</td>';
            const code = '<td style="white-space:nowrap;"><code class="nha-code">' + sm_esc(r.item_code) + '</code></td>';
            const desc = '<td>' + sm_esc(r.item_description) + '</td>';
            const cost = '<td style="text-align:right;white-space:nowrap;">' + (r.unit_cost === null || r.unit_cost === undefined ? '' : sm_cost4(r.unit_cost)) + '</td>';
            const amt  = '<td style="text-align:right;white-space:nowrap;"><strong>' + sm_money(r.total_amount) + '</strong></td>';
            // Issuances (one row per entry, not combined): RIS No., Item Code, Item, Department (name only), Unit Cost, Total Cost, Account Code · a category tab: Item Code, Items, Total Amount, Cost Per Unit
            return '<tr>' + (sm_activeTab === 'issuances'
                ? seq + '<td style="white-space:nowrap;">' + sm_esc(r.ris_no || '') + '</td>' + code + desc + '<td>' + (r.rc_name ? sm_esc(r.rc_name) : '') + '</td>' + cost + amt + '<td>' + sm_esc(r.category) + ' - ' + sm_esc(r.category_title) + '</td>'
                : seq + code + desc + amt + cost) + '</tr>';
        }).join('');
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

/* ── Add Supplies ──
   ONE RIS No. / Account Code / Department for any number of item lines. A line = Item (picked from the template, or typed when it is new) · Item Code (only for a NEW item, or
   while the pencil edits an item) · Cost Per Unit (from the template, editable — kept unrounded) · Quantity (whole number, only to work out the total — the server saves it) · Total. */
async function sm_loadCategories() {
    if (sm_cats.length) return;
    try {
        const res = await fetch(SM_API + '/categories', { credentials: 'same-origin', headers: sm_headers() });
        const json = await res.json();
        if (json.success) sm_cats = json.data || [];
    } catch (e) { /* the list just stays empty */ }
    sm_$('sm-cat').innerHTML = '<option value="">Select an account code…</option>' + sm_cats.map(c => '<option value="' + sm_esc(c.value) + '">' + sm_esc(c.label) + '</option>').join('');
}
/* the initial of each account code's item code (shown first in the code box of a new item, editable) */
const SM_PREFIX = { '1-04-04-010-01': 'O-', '1-04-04-010-02': 'E-', '1-04-04-010-03': 'J-', '1-04-04-070': 'M-', '1-04-04-130': 'C-' };
const sm_prefix = () => SM_PREFIX[sm_$('sm-cat').value] || '';
const sm_norm = v => String(v || '').trim().replace(/\s+/g, ' ').toLowerCase();

/* number formats */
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

/* the lines: sm_rows[id] = { tr, sel (the template item picked), editing (the pencil), codeEdited, costRaw, hits, seq, timer, dup } */
let sm_rows = {}, sm_rowSeq = 0, sm_popRow = null;
const sm_rowOf = el => sm_rows[el.closest('tr')?.dataset.r];

function sm_rowAdd() {
    const id = ++sm_rowSeq;
    const tr = document.createElement('tr');
    tr.dataset.r = id;
    tr.innerHTML = '<td><input type="text" class="nha-filter-input r-item" maxlength="255" placeholder="Search the item code or description…" autocomplete="off"><div class="sm-note r-note"></div></td>'
        + '<td><input type="text" class="nha-filter-input r-code" maxlength="50" placeholder="e.g. O-01" readonly tabindex="-1"></td>'
        + '<td><input type="text" inputmode="decimal" class="nha-filter-input r-cost" placeholder="0.00" style="text-align:right;"></td>'
        + '<td><input type="text" inputmode="numeric" class="nha-filter-input r-qty" placeholder="0" style="text-align:right;"></td>'
        + '<td><input type="text" class="nha-filter-input r-amt" placeholder="0.00" readonly tabindex="-1" style="text-align:right;background:var(--afims-surface-subtle, #F4F7FA);"></td>'
        + '<td><button type="button" class="sm-del" title="Remove this item" aria-label="Remove">&times;</button></td>';
    sm_$('sm-lines').appendChild(tr);
    const r = sm_rows[id] = { tr, sel: null, editing: false, codeEdited: false, costRaw: '', hits: [], seq: 0, timer: null, dup: '' };
    const q = s => tr.querySelector(s);
    const item = q('.r-item'), code = q('.r-code'), cost = q('.r-cost'), qty = q('.r-qty');

    item.addEventListener('focus', () => { if (!r.editing) { sm_popRow = r; sm_search(r); } });
    item.addEventListener('input', () => {                      // typing is a new search: the picked item is dropped — except in edit mode (the pencil), where it edits the name
        if (r.editing && item.value.trim()) { sm_rowSync(r); return; }
        r.sel = null; r.editing = false; r.dup = ''; r.taken = false;
        sm_popRow = r; sm_rowSync(r);
        clearTimeout(r.timer); r.timer = setTimeout(() => sm_search(r), 250);
    });
    item.addEventListener('keydown', e => {
        if (e.key === 'Escape') sm_popHide();
        if (e.key === 'Enter') { e.preventDefault(); const first = r.hits.find(h => !sm_taken(r, h.item_code)); if (!r.editing && sm_popRow === r && first && sm_$('sm-pop').style.display === 'block') sm_pick(r, first); }
    });
    item.addEventListener('blur', () => { setTimeout(() => { if (sm_popRow === r) sm_popHide(); }, 120); });
    code.addEventListener('input', () => { r.codeEdited = true; r.dup = ''; sm_rowSync(r); clearTimeout(r.ctimer); r.ctimer = setTimeout(() => sm_checkCode(r), 250); });
    cost.addEventListener('input', () => { cost.value = sm_liveFmt(cost.value, 10); r.costRaw = sm_unfmt(cost.value); sm_calc(r); });
    cost.addEventListener('focus', () => { if (r.costRaw !== '') cost.value = sm_liveFmt(r.costRaw, 10); });          // editing starts from the full value
    cost.addEventListener('blur', () => { cost.value = sm_fmtFull(r.costRaw); });                                      // shown unrounded
    qty.addEventListener('input', () => { qty.value = qty.value.replace(/\D/g, '').replace(/^0+(?=\d)/, '').replace(/\B(?=(\d{3})+(?!\d))/g, ','); sm_calc(r); });      // whole numbers only, with thousands commas (sm_unfmt() strips them)
    q('.sm-del').addEventListener('click', () => sm_rowRemove(id));
    sm_rowSync(r);
    return r;
}
function sm_rowRemove(id) {
    const r = sm_rows[id];
    if (!r) return;
    r.tr.remove(); delete sm_rows[id];
    if (!Object.keys(sm_rows).length) sm_rowAdd();       // always at least one line
    sm_grand();
}
function sm_grand() {
    let t = 0;
    Object.values(sm_rows).forEach(r => { const v = parseFloat(sm_unfmt(r.tr.querySelector('.r-amt').value)); if (!isNaN(v)) t += v; });
    sm_$('sm-grand').textContent = sm_fmt2(Math.round(t * 100) / 100);
}
/* Total Amount = Cost Per Unit × Quantity: shown only; the server works out (and saves) the amount from the saved quantity and the unrounded cost */
function sm_calc(r) {
    const cost = parseFloat(r.costRaw), qty = parseFloat(sm_unfmt(r.tr.querySelector('.r-qty').value));
    r.tr.querySelector('.r-amt').value = !isNaN(cost) && !isNaN(qty) ? sm_fmt2(Math.round(cost * qty * 100) / 100) : '';
    sm_grand();
}
/* the cost per unit follows the picked item (from the template); a new item, or one without a cost yet, is typed — always editable */
function sm_rowCost(r) {
    if (r.sel) {
        const has = r.sel.unit_cost !== null && r.sel.unit_cost !== undefined && r.sel.unit_cost !== '';
        r.costRaw = has ? String(r.sel.unit_cost).replace(/(\.\d*?)0+$/, '$1').replace(/\.$/, '') : '';          // the stored value, unrounded
        r.tr.querySelector('.r-cost').value = has ? sm_fmtFull(r.costRaw) : '';
    }
    sm_calc(r);
}
/* the item code box of a line: read-only for a picked item; editable for a NEW item (starts with the account code's initial) and while the pencil edits an item */
function sm_rowSync(r) {
    const code = r.tr.querySelector('.r-code'), note = r.tr.querySelector('.r-note'), typed = r.tr.querySelector('.r-item').value.trim();
    if (!r.sel && r.editing) r.editing = false;
    if (r.sel && r.editing) {
        if (r.codeFor !== r.sel.item_code) { code.value = r.sel.item_code; r.codeFor = r.sel.item_code; }
        code.readOnly = false;
    } else if (r.sel) {
        r.codeFor = ''; code.value = r.sel.item_code; code.readOnly = true;
    } else {
        if (r.codeFor) { r.codeFor = ''; r.codeEdited = false; code.value = ''; }
        if (typed) { if (code.readOnly || !r.codeEdited) code.value = sm_prefix(); code.readOnly = false; }       // a new item: its code is typed here
        else { code.value = ''; code.readOnly = true; r.codeEdited = false; }                                       // nothing selected yet: the box is shown, empty and locked
    }
    const show = true;                         // always shown: read-only (grey) for a picked item or while nothing is selected; editable for a new item / the pencil
    code.style.visibility = 'visible';
    code.tabIndex = code.readOnly ? -1 : 0;
    code.style.background = code.readOnly ? 'var(--afims-surface-subtle, #F4F7FA)' : '';
    const dup = (r.dup || sm_sameCode(r)) && show && !code.readOnly;
    code.classList.toggle('sm-invalid', !!dup);
    note.style.color = dup ? '#C0262D' : '';
    note.style.color = r.taken ? '#C0262D' : note.style.color;
    note.textContent = r.taken ? 'This item is already added above'
        : dup ? 'Item code already exists'
        : (r.sel ? (r.editing ? (typed && sm_norm(typed) !== sm_norm(r.sel.item_description) ? 'Will be renamed to "' + typed + '"' : 'Editing the name and the code') : 'On hand ' + sm_money(r.sel.total_amount))
                 : (typed ? 'New item — enter its item code' : ''));
}
/* the same new / edited code typed on another line of this window */
function sm_sameCode(r) {
    const v = sm_norm(r.tr.querySelector('.r-code').value);
    if (!v || v === sm_norm(sm_prefix()) || r.tr.querySelector('.r-code').readOnly) return false;
    return Object.values(sm_rows).some(o => o !== r && !o.tr.querySelector('.r-code').readOnly && sm_norm(o.tr.querySelector('.r-code').value) === v);
}
/* is the typed code already another item's? looked up in the whole template, shortly after typing */
async function sm_checkCode(r) {
    const code = r.tr.querySelector('.r-code'), v = code.value.trim(), mine = r.cseq = (r.cseq || 0) + 1;
    let dup = '';
    if (v && v !== sm_prefix() && !code.readOnly) {
        try {
            const res = await fetch(SM_API + '/list?' + new URLSearchParams({ category: '', search: v, limit: 50, page: 1 }), { credentials: 'same-origin', headers: sm_headers() });
            const json = await res.json();
            if ((json.data || []).find(h => sm_norm(h.item_code) === sm_norm(v) && (!r.sel || h.item_code !== r.sel.item_code))) dup = 'already exists';
        } catch (e) { /* the server checks again on save */ }
    }
    if (mine !== r.cseq) return;
    r.dup = dup; sm_rowSync(r);
}

/* an item already on another line of this window cannot be added again */
const sm_taken = (r, code) => Object.values(sm_rows).some(o => o !== r && o.sel && o.sel.item_code === code);

/* the item picker (one dropdown for all the lines, fixed under the line's Item box): searches the template IN THE CHOSEN ACCOUNT CODE */
function sm_popShow(r) {
    const pop = sm_$('sm-pop'), input = r.tr.querySelector('.r-item'), typed = input.value.trim();
    const shown = r.hits.map((h, i) => ({ h, i })).filter(x => !sm_taken(r, x.h.item_code));      // the items already added are not offered again
    pop.innerHTML = shown.length
        ? shown.map(({ h, i }) => '<div class="sm-opt' + (r.sel && r.sel.item_code === h.item_code ? ' active' : '') + '" data-i="' + i + '">' + sm_esc(h.item_description)
            + '<small>' + sm_esc(h.item_code) + '</small>'
            + '<button type="button" class="sm-opt-edit" data-edit="' + i + '" title="Edit the name and the code of this item" aria-label="Edit">&#9998;</button></div>').join('')
        : '<div class="sm-empty">' + (typed ? 'No such item under this account code.' : 'No items yet under this account code.') + '</div>';
    const b = input.getBoundingClientRect();
    pop.style.left = b.left + 'px'; pop.style.top = (b.bottom + 4) + 'px'; pop.style.width = Math.max(b.width, 280) + 'px';
    pop.style.display = 'block';
}
function sm_popHide() { sm_$('sm-pop').style.display = 'none'; sm_popRow = null; }
async function sm_search(r) {
    if (r.editing) return;          // the box is being used to edit a name, not to search
    const mine = ++r.seq;
    try {
        const params = new URLSearchParams({ category: sm_$('sm-cat').value, search: r.tr.querySelector('.r-item').value.trim(), limit: 20, page: 1 });
        const res = await fetch(SM_API + '/list?' + params, { credentials: 'same-origin', headers: sm_headers() });
        const json = await res.json();
        if (mine !== r.seq) return;
        r.hits = json.success ? (json.data || []) : [];
    } catch (e) { if (mine !== r.seq) return; r.hits = []; }
    // a description or code typed in full is the item itself
    const typed = sm_norm(r.tr.querySelector('.r-item').value);
    const exact = typed ? r.hits.find(h => sm_norm(h.item_description) === typed || sm_norm(h.item_code) === typed) : null;
    r.taken = !!exact && sm_taken(r, exact.item_code);                                // typed in full, but already on another line
    const newly = exact && !r.taken && (!r.sel || r.sel.item_code !== exact.item_code);       // typing another item's full name switches to that item
    if (newly) r.sel = exact;
    sm_rowSync(r);
    if (newly) sm_rowCost(r);
    if (sm_popRow === r && document.activeElement === r.tr.querySelector('.r-item')) sm_popShow(r);
}
function sm_pick(r, h) {
    if (sm_taken(r, h.item_code)) return;
    r.editing = false; r.dup = ''; r.sel = h;
    r.tr.querySelector('.r-item').value = h.item_description;
    sm_popHide(); sm_rowSync(r); sm_rowCost(r);
    r.tr.querySelector('.r-qty').focus();
}
/* the pencil beside an item: pick it and edit its name (and its code) */
function sm_startEdit(r, h) {
    if (sm_taken(r, h.item_code)) return;
    r.sel = h; r.editing = true; r.dup = '';
    const input = r.tr.querySelector('.r-item');
    input.value = h.item_description;
    sm_popHide(); sm_rowSync(r); sm_rowCost(r);
    input.focus(); input.select();
}

/* Department: a searchable list of the departments (office_type = Department); the picked one is kept in dataset.rc, its name shown */
let sm_rcLoaded = false;
async function sm_loadRcs() {
    if (sm_rcLoaded) return;
    try {
        const json = await sm_get(SM_API + '/responsibility-centers');
        const opts = (json.data || []).map(r => ({ value: String(r.value), label: r.label }));
        const inp = sm_$('sm-rc');
        nhaSearchableSelect(inp, opts, o => { if (o) { inp.dataset.rc = o.value; inp.value = o.label; } });
        inp.addEventListener('input', () => { inp.dataset.rc = ''; });          // typing again drops the pick until one is chosen from the list
        sm_rcLoaded = true;
    } catch (e) { /* the box stays empty; the server needs the department anyway */ }
}

function sm_bindPicker() {
    sm_$('sm-add-line').addEventListener('click', () => { const r = sm_rowAdd(); r.tr.querySelector('.r-item').focus(); });
    sm_$('sm-pop').addEventListener('mousedown', e => {
        const opt = e.target.closest('.sm-opt'), r = sm_popRow;
        if (!opt || !r) return;
        e.preventDefault();
        const ed = e.target.closest('.sm-opt-edit');
        ed ? sm_startEdit(r, r.hits[Number(ed.dataset.edit)]) : sm_pick(r, r.hits[Number(opt.dataset.i)]);
    });
    sm_$('sm-cat').addEventListener('change', () => {            // another account code: its items, its initial — the lines start again
        sm_$('sm-lines').innerHTML = ''; sm_rows = {}; sm_rowAdd(); sm_popHide();
    });
    sm_$('sm-overlay').addEventListener('scroll', sm_popHide, true);
}

async function sm_openModal() {
    sm_showErr('');
    ['sm-ris', 'sm-rc'].forEach(id => { sm_$(id).value = ''; }); sm_$('sm-rc').dataset.rc = '';
    sm_$('sm-lines').innerHTML = ''; sm_rows = {}; sm_popHide();
    sm_loadRcs();
    await sm_loadCategories();
    sm_$('sm-cat').value = sm_cats.some(c => c.value === sm_category()) ? sm_category() : '';      // the account code on screen (Issuances: none), changeable to any other
    sm_rowAdd();
    sm_$('sm-overlay').classList.add('open');
    sm_$('sm-ris').focus();
}
function sm_closeModal() { sm_popHide(); sm_$('sm-overlay').classList.remove('open'); }
function sm_showErr(msg) { const e = sm_$('sm-err'); e.textContent = msg || ''; e.style.display = msg ? 'block' : 'none'; }
async function sm_save(ev) {
    ev.preventDefault();
    sm_showErr('');
    const ris = sm_$('sm-ris').value.trim(), category = sm_$('sm-cat').value, rc = sm_$('sm-rc').dataset.rc;
    if (!ris) return sm_showErr('Enter the RIS No.');
    if (!category) return sm_showErr('Select an account code.');
    if (!rc) return sm_showErr('Select the department from the list.');
    const lines = [];
    const rows = Object.values(sm_rows);
    for (let i = 0; i < rows.length; i++) {
        const r = rows[i], n = rows.length > 1 ? 'Item ' + (i + 1) + ': ' : '';
        const typed = r.tr.querySelector('.r-item').value.trim(), qty = sm_unfmt(r.tr.querySelector('.r-qty').value), codeVal = r.tr.querySelector('.r-code').value.trim();
        if (!typed) return sm_showErr(n + 'Select an item from the list, or type a new one.');
        if (r.taken || (r.sel && sm_taken(r, r.sel.item_code))) return sm_showErr(n + 'This item is already added — an item can only be on one line.');
        if (!r.sel && rows.some((o, j) => j < i && !o.sel && sm_norm(o.tr.querySelector('.r-item').value) === sm_norm(typed))) return sm_showErr(n + '"' + typed + '" is already added — an item can only be on one line.');
        if (r.dup || sm_sameCode(r)) return sm_showErr(n + 'Item code already exists.');
        if (!(parseFloat(r.costRaw) > 0)) return sm_showErr(n + 'Enter the cost per unit.');
        if (!(parseFloat(qty) > 0)) return sm_showErr(n + 'Enter the quantity.');
        const line = { quantity: qty, unit_cost: r.costRaw };       // the server saves the quantity and works out the amount (quantity × the unrounded cost)
        if (r.sel) {
            line.item_code = r.sel.item_code;
            if (r.editing) {                                         // the pencil's edit mode: the name / code as edited rename the item
                line.item_description = typed;
                if (!codeVal) return sm_showErr(n + 'Enter the item code.');
                if (codeVal !== r.sel.item_code) line.new_item_code = codeVal;
            }
        } else {
            if (!codeVal || codeVal === sm_prefix()) return sm_showErr(n + '"' + typed + '" is not in the template: complete the item code to create it.');
            line.new_item = { item_code: codeVal, item_description: typed, category };
        }
        lines.push(line);
    }
    sm_$('sm-save').disabled = true;
    window.PagePreloader?.show();
    try {
        const res = await fetch(SM_API + '/stock', { method: 'POST', credentials: 'same-origin', headers: sm_headers({ 'Content-Type': 'application/json' }), body: JSON.stringify({ ris_no: ris, rc_id: rc, lines }) });
        const json = await res.json();
        if (!json.success) throw new Error(json.message || 'The supplies could not be saved.');
        sm_toast(json.message || 'Supplies added.', 'success');
        sm_closeModal();
        // what was added stays in Issuances until the month's JEV takes it to the books (then it shows under its category)
        sm_activeTab = 'issuances';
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
}
function sm_initMonth() {
    const d = new Date();
    sm_$('sm-month').value = d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0');
    sm_$('sm-month').addEventListener('change', () => { sm_page = 1; sm_load(); });
    sm_$('sm-month-all').addEventListener('click', () => { sm_$('sm-month').value = ''; sm_page = 1; sm_load(); });
    // the category tabs: Date From = January 1 of the current year, As of Date = today
    const iso = x => x.getFullYear() + '-' + String(x.getMonth() + 1).padStart(2, '0') + '-' + String(x.getDate()).padStart(2, '0');
    sm_$('sm-date-from').value = d.getFullYear() + '-01-01';
    sm_$('sm-date-to').value = iso(d);
    ['sm-date-from', 'sm-date-to'].forEach(id => sm_$(id).addEventListener('change', () => { sm_page = 1; sm_load(); }));
}

function sm_boot() {
    sm_initMonth();
    sm_syncTab();
    document.querySelectorAll('#sm-subcards .sm-card').forEach(c => {
        c.addEventListener('click', () => sm_switchSub(c.dataset.sub));
        c.addEventListener('keydown', e => { if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); sm_switchSub(c.dataset.sub); } });
    });
    sm_$('sm-refresh').addEventListener('click', () => { sm_page = 1; sm_loadTab(); });
    sm_$('sm-create-jev').addEventListener('click', () => sm_jevOpen(''));
    sm_$('sm-jev-close').addEventListener('click', sm_jevClose);
    sm_$('sm-preview').addEventListener('click', sm_previewClick);
    sm_$('sm-mq-close').addEventListener('click', () => sm_$('sm-mq-overlay').classList.remove('open'));
    sm_$('sm-mq-overlay').addEventListener('mousedown', e => { if (e.target === sm_$('sm-mq-overlay')) sm_$('sm-mq-overlay').classList.remove('open'); });
    sm_$('sm-mq-year').addEventListener('input', sm_mqDraw);
    sm_$('sm-mq-grid').addEventListener('click', e => { const b = e.target.closest('.sm-mq-opt'); if (b && !b.disabled) sm_mqPick(b.dataset.month); });
    sm_$('sm-add').addEventListener('click', sm_openModal);
    sm_$('sm-close').addEventListener('click', sm_closeModal);
    sm_$('sm-cancel').addEventListener('click', sm_closeModal);
    sm_$('sm-card').addEventListener('submit', sm_save);
    sm_bindPicker();
    let timer;
    const search = sm_$('sm-search'), clear = sm_$('sm-search-clear');
    search.addEventListener('input', () => { clear.hidden = !search.value; clearTimeout(timer); timer = setTimeout(() => { sm_page = 1; sm_load(); }, 300); });
    clear.addEventListener('click', () => { search.value = ''; search.focus(); clear.hidden = true; sm_page = 1; sm_load(); });
    sm_loadTab();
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

/* the report (left) as a PREVIEW — the old "MATERIALS AND SUPPLIES ISSUE JOURNAL": National Housing Authority, the title, the month, then one row per RIS No. + Office with the amount under
   the DEBIT (supplies expense) and CREDIT (supplies inventory) account of its account code; a Sub-total per page, "Page n of m", and the GRAND TOTAL + RECAPITULATION on the last page. */
const SM_REPORT_CSS = 'html,body{margin:0;background:#fff;} body{font-family:Arial,Helvetica,sans-serif;font-size:10pt;color:#1A1B21;} *{box-sizing:border-box;} .pg{padding:10mm 12mm;} .pg + .pg{border-top:2px dashed #b8bfcc;margin-top:6px;}'
    + ' .ttl{text-align:center;margin-bottom:10px;} .ttl div{font-weight:700;font-size:10pt;} table{width:100%;border-collapse:collapse;table-layout:fixed;font-size:7pt;} th,td{border:1px solid #1A1B21;padding:3px 6px;vertical-align:middle;text-align:center;word-break:break-word;}'
    + ' th{font-weight:700;text-transform:uppercase;} th.code{font-family:Arial,Helvetica,sans-serif;font-weight:700;font-size:6.5pt;white-space:nowrap;} td.l{text-align:left;} td.n{text-align:right;white-space:nowrap;}'
    + ' tr.sub td,tr.grand td{font-weight:700;} tr.grand td{border-bottom:3px double #1A1B21;} .pgno{text-align:right;font-size:7pt;margin-top:4px;} .recap{width:60%;max-width:340px;margin:18px auto 0;font-size:8pt;}'
    + ' @page{margin:0;size:landscape;} @media print{.pg + .pg{border-top:0;margin-top:0;page-break-before:always;}}';
const SM_WIN_CSS = ' body{font-size:9pt;color:#1A1B21;} .tb{position:sticky;top:0;z-index:100;background:#0035A9;color:#fff;padding:10px 14px;display:flex;align-items:center;gap:12px;box-shadow:0 2px 4px rgba(0,0,0,.15);} .tb .hint{flex:1;font-size:.82rem;opacity:.9;}'
    + ' .tb button{padding:6px 16px;border:1px solid #fff;background:#fff;color:#0035A9;font-weight:600;border-radius:4px;cursor:pointer;font-size:.85rem;} .tb button:hover{background:#FCD20F;border-color:#FCD20F;} .tb button.sec{background:transparent;color:#fff;} .tb button.sec:hover{color:#0035A9;}'
    + ' .pg{padding:10mm 12mm;} .pg + .pg{border-top:0;margin-top:0;page-break-before:always;} .ttl{text-align:center;} .ttl div{font-weight:700;font-size:10pt;} table{font-size:7.5pt;} th,td{border-color:#1A1B21;}'
    + ' table.sig{width:100%;margin:26px 0 0;table-layout:fixed;font-size:11px;} table.sig td{border:0;text-align:center;font-weight:700;padding:3px 6px;vertical-align:bottom;} table.sig tr.sg td{height:30px;} table.sig input{width:100%;border:0;background:transparent;text-align:center;font:inherit;color:#1A1B21;padding:2px 4px;} table.sig input.nm{text-transform:uppercase;font-weight:700;} table.sig input.tt{font-weight:400;font-size:10px;}'
    + ' @page journal{margin:0;size:landscape;} @page issued{margin:0;size:portrait;} .pg{page:journal;} .smr{page:issued;} @media print{.no-print{display:none !important;} table.sig input{padding:0;}}';
const SM_REPORT_ROWS = 18;
function sm_reportDoc(d, win) {
    const rows = d.report || [], esc = sm_esc, ref = d.reference || [];   // every account code gets its column, even without an amount (like the old report)
    if (!rows.length || !ref.length) return '';
    const title = (code, fb) => { const a = (d.accounts || []).find(x => x.code === code); return a ? a.title : fb; };
    // one row per RIS No. + Office; amount per account code
    const map = new Map();
    rows.forEach(r => { const k = r.ris_no + '|' + r.rc_id; if (!map.has(k)) map.set(k, { ris_no: r.ris_no, rc_name: r.rc_name, amt: {} }); map.get(k).amt[r.category] = (map.get(k).amt[r.category] || 0) + Number(r.total_amount || 0); });
    const list = [...map.values()];
    const sum = (rs, cat) => rs.reduce((x, r) => x + (r.amt[cat] || 0), 0);
    const pages = []; for (let i = 0; i < list.length; i += SM_REPORT_ROWS) pages.push(list.slice(i, i + SM_REPORT_ROWS));
    const month = String(d.period || '').toUpperCase(), n = ref.length;
    // the GL account (OFFICE SUPPLIES EXPENSE / INVENTORY) over its sub-accounts (Office, Electrical, Janitorial); a GL with one column spans the name row too
    const glName = (c, side) => String(c[side + '_gl_name'] || title(c[side + '_account'], c.name)).replace(/Expenses$/i, 'Expense');
    const groups = side => { const g = []; ref.forEach(c => { const l = g[g.length - 1]; if (l && l.gl === c[side + '_gl']) l.cols.push(c); else g.push({ gl: c[side + '_gl'], cols: [c] }); }); return g; };
    // the account names break over lines like the old report: OFFICE / SUPPLIES, MEDICAL, / DENTAL AND / LABORATORY / SUPPLIES EXP., OTHER / SUPPLIES AND / MATERIALS / EXPENSES
    const brk = t => { const u = String(t || '').toUpperCase().trim();
        if (/^MEDICAL, DENTAL AND LABORATORY SUPPLIES/.test(u)) return 'MEDICAL,<br>DENTAL AND<br>LABORATORY<br>SUPPLIES ' + (/INVENTORY/.test(u) ? 'INV.' : 'EXP.');
        if (/^OTHER SUPPLIES AND MATERIALS/.test(u)) return 'OTHER<br>SUPPLIES AND<br>MATERIALS<br>EXPENSES';
        if (/^CONSTRUCTION MATERIALS/.test(u)) return u.replace(/^CONSTRUCTION MATERIALS\s*/, 'CONSTRUCTION<br>MATERIALS<br>') .replace(/<br>$/, '');
        if (/^(OFFICE|ELECTRICAL|JANITORIAL) SUPPLIES$/.test(u)) return esc(u).replace(' ', '<br>');
        return esc(u); };
    const bands = side => groups(side).map(g => g.cols.length > 1 ? '<th colspan="' + g.cols.length + '">' + brk(glName(g.cols[0], side)) + '</th>' : '<th rowspan="2">' + brk(glName(g.cols[0], side)) + '</th>').join('');
    const names = side => groups(side).filter(g => g.cols.length > 1).map(g => g.cols.map(c => '<th>' + brk(title(c[side + '_account'], c.name)) + '</th>').join('')).join('');
    const head = '<div class="ttl"><div>NATIONAL HOUSING AUTHORITY</div><div>MATERIALS AND SUPPLIES ISSUE JOURNAL</div><div>FOR THE MONTH OF ' + esc(month) + '</div></div>'
        + '<table><colgroup><col style="width:70px"><col style="width:120px">' + ref.map(() => '<col>').join('') + ref.map(() => '<col>').join('') + '</colgroup><thead>'
        + '<tr><th rowspan="4">RIS No.</th><th rowspan="4">Office</th><th class="band" colspan="' + n + '">DEBIT</th><th class="band" colspan="' + n + '">CREDIT</th></tr>'
        + '<tr>' + bands('debit') + bands('credit') + '</tr><tr>' + names('debit') + names('credit') + '</tr>'
        + '<tr>' + ref.map(c => '<th class="code">' + esc(c.debit_account) + '</th>').join('') + ref.map(c => '<th class="code">' + esc(c.credit_account) + '</th>').join('') + '</tr></thead><tbody>';
    const cell = v => '<td class="n">' + (v ? sm_money(v) : '') + '</td>';
    const amts = r => ref.map(c => cell(r.amt[c.account])).join('') + ref.map(c => cell(r.amt[c.account])).join('');
    const tot = (label, rs, cls) => '<tr class="' + cls + '"><td></td><td class="l">' + label + '</td>' + ref.map(c => cell(sum(rs, c.account))).join('') + ref.map(c => cell(sum(rs, c.account))).join('') + '</tr>';
    const recap = '<table class="recap"><thead><tr><th colspan="3">RECAPITULATION</th></tr><tr><th>ACCOUNT CODE</th><th>DEBIT</th><th>CREDIT</th></tr></thead><tbody>'
        + ref.map(c => '<tr><td>' + esc(c.debit_account) + '</td><td class="n">' + sm_money(sum(list, c.account)) + '</td><td></td></tr>').join('')
        + ref.map(c => '<tr><td>' + esc(c.credit_account) + '</td><td></td><td class="n">' + sm_money(sum(list, c.account)) + '</td></tr>').join('')
        + '<tr class="grand"><td>TOTAL</td><td class="n">' + sm_money(ref.reduce((x, c) => x + sum(list, c.account), 0)) + '</td><td class="n">' + sm_money(ref.reduce((x, c) => x + sum(list, c.account), 0)) + '</td></tr></tbody></table>';
    const html = pages.map((pr, i) => {
        const last = i === pages.length - 1;
        return '<div class="pg">' + head + pr.map(r => '<tr><td>' + esc(r.ris_no) + '</td><td class="l">' + esc(r.rc_name || '—') + '</td>' + amts(r) + '</tr>').join('')
            + (last ? '<tr class="blank"><td>&nbsp;</td><td></td>' + ref.map(() => '<td></td>').join('') + ref.map(() => '<td></td>').join('') + '</tr>' + tot('GRAND TOTAL', list, 'grand') : '') + '</tbody></table>' + (last ? recap : '') + '</div>';
    }).join('');
    if (win) {   // the preview page (opened like the Lapsing Schedule of Fixed Assets): a toolbar with Print / Close, then the report — no signatories
        return '<!DOCTYPE html><html><head><meta charset="utf-8"><title>Materials and Supplies Issue Journal — Preview</title><style>' + SM_REPORT_CSS + SM_WIN_CSS + SM_ISSUED_CSS + '</style></head><body>'
            + '<div class="tb no-print"><span class="hint"><i>Preview of the report. Click Print to print it.</i></span><button type="button" onclick="window.print()">Print</button><button type="button" class="sec" onclick="window.close()">Close</button></div>'
            + html + sm_issuedPages(d) + '</body></html>';
    }
    return '<!DOCTYPE html><html><head><meta charset="utf-8"><style>' + SM_REPORT_CSS + '</style></head><body>' + html + '</body></html>';
}

let sm_zoom = 100;

/* the left panel: Report — month, the zoom control, the category filter and the preview frame */
function sm_reportPanel(d) {
    const doc = sm_reportDoc(d, '');
    const head = '<div style="display:flex;align-items:center;justify-content:space-between;gap:8px;margin-bottom:10px;"><div class="sm-sec" style="margin:0;">Report — ' + sm_esc(d.period) + '</div>'
        + (doc ? '<div class="sm-zoom" title="Zoom (Ctrl + mouse wheel inside the report)"><button type="button" id="sm-zoom-out">−</button><button type="button" id="sm-zoom-val">100%</button><button type="button" id="sm-zoom-in">+</button></div>' : '') + '</div>';
    if (!doc) return head + '<div style="padding:20px;text-align:center;color:var(--afims-text-muted, #62657E);font-size:12px;">No supplies were recorded in ' + sm_esc(d.period) + '.</div>';
    return head + '<iframe id="sm-rep-frame" class="sm-rep-frame" title="Report of supplies and materials"></iframe>'
        + '<div style="margin-top:8px;font-size:11px;color:var(--afims-text-muted, #62657E);">The issuances of ' + sm_esc(d.period) + ', per RIS No. and department. The entries on the right can be changed.</div>';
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
}

/* Issuances > Preview Report: the Issue Journal of the month chosen in the Month filter (current month when it is on All) opens as a new preview page, like the Lapsing Schedule of Fixed Assets */
async function sm_openPreview() {
    const month = sm_$('sm-month').value || (new Date().getFullYear() + '-' + String(new Date().getMonth() + 1).padStart(2, '0'));
    const win = window.open('', '_blank', 'width=1200,height=800,menubar=yes,toolbar=no,scrollbars=yes');   // opened in the click, then filled (a pop-up blocker would refuse it after the fetch)
    if (!win) { alert('Pop-up blocked. Allow pop-ups for this site and try again.'); return; }
    win.document.write('<p style="font-family:Arial;padding:20px;">Loading report…</p>');
    try {
        const json = await sm_get(SM_API + '/accounting-proforma?month=' + encodeURIComponent(month));
        if (!json.success) throw new Error(json.message || 'Failed to load the report.');
        const doc = sm_reportDoc(json.data, true);
        if (!doc) { win.close(); alert('No supplies were recorded in ' + json.data.period + '.'); return; }
        win.document.open(); win.document.write(doc); win.document.close();
    } catch (e) { win.close(); alert(e.message); }
}
/* A category tab > Preview Report: "CONSOLIDATED DETAILED SUPPLIES INVENTORY REPORT" of the account on screen (the items listed, with an amount), as of the As of Date filter — opens as a new preview page */
const SM_INV_ROWS = 30;
async function sm_openInventoryReport() {
    const code = sm_category(), asOf = sm_$('sm-date-to').value || '', from = sm_$('sm-date-from').value || '';
    const win = window.open('', '_blank', 'width=1000,height=800,menubar=yes,toolbar=no,scrollbars=yes');
    if (!win) { alert('Pop-up blocked. Allow pop-ups for this site and try again.'); return; }
    win.document.write('<p style="font-family:Arial;padding:20px;">Loading report…</p>');
    try {
        const params = new URLSearchParams({ category: code, status: 'posted', search: sm_$('sm-search').value || '', page: 1, limit: 100000, with_amount: 1 });
        if (from) params.set('date_from', from);
        if (asOf) params.set('date_to', asOf);
        const json = await sm_get(SM_API + '/list?' + params);
        if (!json.success) throw new Error(json.message || 'Failed to load the report.');
        const rows = json.data || [];
        if (!rows.length) { win.close(); alert('No supplies with an amount found for this account.'); return; }
        const esc = sm_esc, amt = r => Number(r.total_amount ?? r.total ?? 0);
        const d = asOf ? new Date(asOf + 'T00:00:00') : new Date();
        const dText = d.toLocaleDateString('en-US', { month: 'long', day: 'numeric', year: 'numeric' }).toUpperCase();
        const yearEnd = d.getMonth() === 11 && d.getDate() === 31;                                  // Dec 31 = the year ended; any other date = as of that date
        const when = yearEnd ? 'FOR THE YEAR ENDED ' + dText : 'AS OF ' + dText;
        const name = String(rows[0].category_title || '').toUpperCase();
        const head = '<div class="ttl"><div>NATIONAL HOUSING AUTHORITY</div><div>CONSOLIDATED DETAILED SUPPLIES INVENTORY REPORT</div><div>' + esc(name) + '</div><div>' + esc(code) + '</div><div>' + esc(when) + '</div></div>'
            + '<table><colgroup><col style="width:36px"><col><col style="width:110px"><col style="width:130px"></colgroup><thead><tr><th>#</th><th>DESCRIPTION</th><th>UNIT COST</th><th>TOTAL</th></tr></thead><tbody>';
        const pages = []; for (let i = 0; i < rows.length; i += SM_INV_ROWS) pages.push(rows.slice(i, i + SM_INV_ROWS));
        const total = rows.reduce((x, r) => x + amt(r), 0);
        const html = pages.map((pr, p) => {
            const last = p === pages.length - 1;
            return '<div class="pg">' + head + pr.map((r, i) => '<tr><td>' + (p * SM_INV_ROWS + i + 1) + '</td><td class="l">' + esc(r.item_description) + '</td><td class="n">' + (r.unit_cost === null || r.unit_cost === undefined ? '' : sm_cost4(r.unit_cost)) + '</td><td class="n">' + sm_money(amt(r)) + '</td></tr>').join('')
                + (last ? '<tr class="blank"><td>&nbsp;</td><td></td><td></td><td></td></tr><tr class="grand"><td></td><td class="l">GRAND TOTAL</td><td></td><td class="n">' + sm_money(total) + '</td></tr>' : '') + '</tbody></table></div>';
        }).join('');
        const doc = '<!DOCTYPE html><html><head><meta charset="utf-8"><title>Consolidated Detailed Supplies Inventory Report — Preview</title><style>' + SM_REPORT_CSS + SM_WIN_CSS + ' table{font-size:9pt;} @page{margin:0;size:portrait;} .pg{page:auto;}</style></head><body>'
            + '<div class="tb no-print"><span class="hint"><i>Preview of the report. Click Print to print it.</i></span><button type="button" onclick="window.print()">Print</button><button type="button" class="sec" onclick="window.close()">Close</button></div>'
            + html + '</body></html>';
        win.document.open(); win.document.write(doc); win.document.close();
    } catch (e) { win.close(); alert(e.message); }
}
const sm_previewClick = () => sm_activeTab === 'issuances' ? sm_openPreview() : sm_openInventoryReport();
/* "REPORT ON SUPPLIES AND MATERIALS ISSUED" — the printed form of the old Supplies Monthly JEV (inventory-issuance.js _renderReportPage): RIS No., Item, Stock No., Dept./Proj., Unit, Qty Issued
   (the Property Unit fills these in by hand: the quantity is not kept), then the Unit Cost and Amount for the Accounting Unit; a TOTAL per RIS, the Recapitulation and the Prepared / Certified / Costed by box. */
const SM_ISSUED_CSS = '.smr{font-family:"Times New Roman",Times,serif;color:#000;font-size:12px;max-width:900px;margin:0 auto 18px;background:#fff;padding:10px 12px;box-sizing:border-box;} .smr *{box-sizing:border-box;}'
    + ' .smr .tt{text-align:center;margin-bottom:4px;} .smr .tt .a{font-size:14px;} .smr .tt .b{font-size:13px;margin-top:2px;} .smr .dt{font-weight:700;margin:10px 0 6px;}'
    + ' .smr table.t{width:100%;table-layout:fixed;border-collapse:collapse;border:1px solid #000;} .smr table.t th,.smr table.t td{border-left:1px solid #000;border-right:1px solid #000;padding:3px 6px;font-size:11.5px;vertical-align:top;word-wrap:break-word;}'
    + ' .smr table.t thead th{text-align:center;font-weight:400;border-top:1px solid #000;border-bottom:1px solid #000;} .smr table.t thead tr.ch th{font-weight:700;} .smr table.t td.c{text-align:center;} .smr table.t td.n{text-align:right;white-space:nowrap;}'
    + ' .smr table.t td.dp{font-size:8px;line-height:1.2;text-align:center;} .smr table.t td.ris{font-weight:700;} .smr table.t tr.tot td{font-weight:700;} .smr table.t tbody tr:last-child td{border-bottom:1px solid #000;}'
    + ' .smr table.t td.rt{text-align:center;font-style:italic;font-weight:700;border-top:1px solid #000;border-bottom:1px solid #000;} .smr table.t td.rs{font-weight:700;text-align:center;border-bottom:1px solid #000;} .smr table.t td.rs0{font-weight:700;text-align:center;}'
    + ' .smr .sp{border:1px solid #000;border-top:0;height:10px;} .smr table.sg{width:100%;border-collapse:collapse;border:1px solid #000;border-top:0;} .smr table.sg td{border-right:1px solid #000;padding:3px 6px;font-size:11.5px;vertical-align:top;font-weight:700;}'
    + ' .smr table.sg td.last{border-right:0;} .smr table.sg tr.sn td{height:70px;} .smr table.sg .it{font-weight:400;font-style:italic;font-size:10.5px;} .smr table.sg td.cc{vertical-align:bottom;} .smr .nl{border-bottom:1px solid #000;height:16px;margin:0 -6px;} .smr .rl{text-align:center;padding-top:3px;}'
    + ' @media print{.smr{page-break-before:always;max-width:none;margin:0 auto;}}';
const SM_ISSUED_ROWS = 25;
function sm_issuedPages(d) {
    const items = d.items || [];
    if (!items.length) return '';
    const esc = sm_esc, up = v => esc(String(v || '').toUpperCase());
    const accName = a => { const c = (d.reference || []).find(x => x.account === a); return c ? c.name : a; };
    // one block per RIS No.: its items, then TOTAL
    const groups = [], idx = {};
    items.forEach(r => { const k = r.ris_no || ''; if (!(k in idx)) { idx[k] = groups.length; groups.push({ ris: k, rows: [], total: 0 }); } const g = groups[idx[k]]; g.rows.push(r); g.total += Number(r.total_amount || 0); });
    // the rows of the form, in pages of SM_ISSUED_ROWS (an RIS can continue on the next page; its TOTAL is on its last page)
    const flat = [];
    groups.forEach(g => { g.rows.forEach((r, i) => flat.push({ k: 'i', g, r, first: i === 0 })); flat.push({ k: 't', g }); flat.push({ k: 'b' }); });
    flat.pop();
    const pgs = []; for (let i = 0; i < flat.length; i += SM_ISSUED_ROWS) pgs.push(flat.slice(i, i + SM_ISSUED_ROWS));
    const [y, m] = String(d.month).split('-').map(Number), last = new Date(y, m, 0).getDate();
    const range = String(d.period || '').split(' ')[0].toUpperCase() + ' 1-' + last + ', ' + y;
    const blank = '<tr><td>&nbsp;</td><td></td><td></td><td></td><td></td><td></td><td></td><td></td></tr>';
    const byAcc = {}; items.forEach(r => { byAcc[r.category] = (byAcc[r.category] || 0) + Number(r.total_amount || 0); });
    const recap = '<tr><td></td><td></td><td></td><td></td><td></td><td colspan="3" class="rt">Recapitulation</td></tr>'
        + '<tr><td></td><td colspan="2" class="rt">Recapitulation</td><td></td><td></td><td class="rs0">Unit</td><td class="rs0">Total</td><td class="rs0">Account</td></tr>'
        + '<tr><td></td><td class="rs">Stock No.</td><td class="rs">Quantity</td><td></td><td></td><td class="rs">Cost</td><td class="rs">Cost</td><td class="rs">Code</td></tr>'
        + Object.keys(byAcc).sort().map(a => '<tr><td></td><td></td><td></td><td></td><td></td><td></td><td class="n">' + sm_money(byAcc[a]) + '</td><td class="c" style="font-size:9px;">' + esc(a) + '</td></tr>').join('')
        + blank;
    const sig = '<div class="sp">&nbsp;</div><table class="sg"><tr><td style="width:44%;">Prepared by:</td><td style="width:33%;">Certified:<br><br><br><span class="it">Correctness of the above information.</span></td><td style="width:23%;" class="last">Costed by/date:</td></tr>'
        + '<tr class="sn"><td></td><td></td><td class="last cc"><div class="nl">&nbsp;</div><div class="rl">&nbsp;</div></td></tr></table>';
    return pgs.map((pg, pi) => {
        const lastPg = pi === pgs.length - 1;
        const body = pg.map(x => x.k === 'b' ? blank.replace('<td>&nbsp;</td>', '<td></td>')
            : x.k === 't' ? '<tr class="tot"><td></td><td></td><td></td><td></td><td class="c">TOTAL</td><td></td><td></td><td class="n">' + sm_money(x.g.total) + '</td></tr>'
            : '<tr><td class="ris">' + esc(x.g.ris) + '</td><td>' + up(x.r.item_description) + '</td><td></td><td class="dp">' + up(x.r.rc_name) + '</td><td></td><td></td><td class="n">' + sm_cost4(x.r.unit_cost) + '</td><td class="n">' + sm_money(x.r.total_amount) + '</td></tr>').join('');
        const pad = lastPg ? blank.repeat(Math.max(0, SM_ISSUED_ROWS - pg.length) + 2) : '';
        return '<div class="smr"><div class="tt"><div class="a">REPORT ON SUPPLIES AND MATERIALS ISSUED</div><div class="b">NATIONAL HOUSING AUTHORITY</div></div><div class="dt">DATE: ' + esc(range) + '</div>'
            + '<table class="t"><colgroup><col style="width:9%"><col style="width:26%"><col style="width:8%"><col style="width:12%"><col style="width:7%"><col style="width:7%"><col style="width:12%"><col style="width:19%"></colgroup>'
            + '<thead><tr><th colspan="6">To be filled up in the Property Unit</th><th colspan="2">For Accounting Unit</th></tr><tr class="ch"><th>RIS No.</th><th>ITEM</th><th>Stock No.</th><th>DEPT./PROJ.</th><th>Unit</th><th>Qty<br>Issued</th><th>Unit<br>Cost</th><th>Amount</th></tr></thead>'
            + '<tbody>' + body + pad + (lastPg ? recap : '') + '</tbody></table>' + (lastPg ? sig : '') + '</div>';
    }).join('');
}
/* shown in the Accounting Entry window, under the issue journal (the left side) */
function sm_itemsHtml(d) {
    const pages = sm_issuedPages(d);
    return pages ? '<div class="sm-sec" style="margin-top:20px;">Report on Supplies and Materials Issued — ' + sm_esc(d.period) + '</div><style>' + SM_ISSUED_CSS + '</style><div style="border:1px solid var(--afims-border, #E4ECF2);border-radius:8px;padding:10px;background:#fff;overflow:auto;">' + pages + '</div>' : '';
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
        sm_$('sm-jev-body').querySelectorAll('.sm-panel')[0].insertAdjacentHTML('beforeend', sm_itemsHtml(d));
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
        if (sm_activeTab === 'accounting') sm_acLoad(); else if (sm_activeTab === 'issuances') { sm_page = 1; sm_load(); }   // the month's entries left the Issuances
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
