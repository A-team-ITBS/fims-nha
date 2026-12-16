<?php
namespace PHPMaker2024\FIMS;
@session_start();
$_adp_api = Config('API.FIMS_URL');
$_adp_me = ['name' => '', 'position' => ''];
try {
    $__uid = (int) CurrentUserID();
    if ($__uid > 0) {
        $__u = ExecuteRow("SELECT TRIM(CONCAT_WS(' ', u.first_name, NULLIF(u.middle_name, ''), u.last_name, NULLIF(u.suffix, ''))) AS name, p.position_title FROM uac.users u LEFT JOIN uac.positions p ON p.position_id = u.position_id WHERE u.user_id = {$__uid}", 'DB');
        $_adp_me = ['name' => (string) ($__u['name'] ?? ''), 'position' => (string) ($__u['position_title'] ?? '')];
    }
} catch (\Throwable $e) { /* the box is then filled by hand */ }
/*
 * asset-disposal-page.php — Asset Disposal (PHPMaker page AssetDisposalPage, view views/AssetDisposalPage.php).
 *
 * Moved from the old system (Property Records side). Three tabs:
 *   Pending Entries    the Property Records items whose status was changed to a dropped one (Property Records → Edit → Status), by their Status of the Item:
 *                      5 Dropped: Disposed · 6 Dropped: Destroyed · 7 Dropped: Donation · 8 Dropped: Transfer. "Transfer" saves the item as a disposal entry.
 *   Manual JEV         the entries with no JEV yet: tick them → Create JEV (editable pro-forma, sent for approval).
 *   Disposed Assets    the dropped items whose disposal JEV is POSTED (they no longer show in Property Records): breakdown by category + a list.
 *   Disposal Entries   the submitted disposal JEVs (one row per JEV, like the Depreciation Entries of Property Records): Preview (the report), View (the pro-forma, read-only).
 * API /asset-disposal/* (app/routes/asset_disposal.php, app/services/AssetDisposalService.php, table fims.asset_disposal_entries). Prefix: adp_ / adp-.
 * The Disposed Asset pro-forma JEV of the infrastructure assets lives in form/asset-disposal-form.php (Fixed Assets / Investment Property → Actions → Disposed Asset).
 */
?>

<link rel="stylesheet" href="/_shared/css/nha-fims.css?v=<?= @filemtime($_SERVER['DOCUMENT_ROOT'] . '/_shared/css/nha-fims.css') ?>" />
<script src="/_shared/js/searchable-select.js?v=<?= @filemtime($_SERVER['DOCUMENT_ROOT'] . '/_shared/js/searchable-select.js') ?>"></script>

<style>
/* Asset Disposal — only what nha-fims.css has no class for. From nha-fims.css: the status cards (nha-sc) and category cards
   (nha-cat-*), both with the plain border (nha-sc-plain); the section title (nha-sec-title), the JEV status pill (nha-jev-st),
   the report / pro-forma split and its zoom buttons (nha-split, nha-zoom). The font size / weight, spacing and layout are the
   u-* utilities on the elements. Left here: the colours with no token (the red / green notes, the toast, the #fff report
   paper), borders, backgrounds, widths, the grid columns and the z-index. */
#adp-root [hidden] { display:none !important; }   /* the script shows and hides with the hidden attribute */

/* notes and messages */
.adp-note { border-radius:8px;background:#FEE2E2;color:#991B1B; }
.adp-ok { border-radius:8px;background:#ECF8F0;border:1px solid #B6DEC2;color:#166534; }
.adp-msg { min-height:16px; }
#adp-root .adp-err-text { color:#B91C1C; }
#adp-root .adp-ok-text { color:#166534; }
#adp-root .adp-msg-err { color:#DC2626; }
/* the toast (outside #adp-root: appended to the body) */
.adp-toast-wrap { position:fixed;top:20px;right:20px;z-index:99999;pointer-events:none; }
.adp-toast { background:#fff;border-left:4px solid #2563eb;border-radius:8px;box-shadow:0 4px 16px rgba(0,0,0,.14);color:#1e293b;max-width:380px;pointer-events:auto; }
.adp-toast-success { border-left-color:#16a34a; } .adp-toast-error { border-left-color:#dc2626; } .adp-toast-warning { border-left-color:#d97706; }

/* Pending Entries: the status cards (4 across at every width) and the searchable lists without codes */
#adp-root #adp-add-overlay { align-items:flex-start;padding-top:24px; }   /* the Add window opens at the top, not centered */
#adp-root #adp-add-overlay .nha-modal { max-height:calc(100vh - 48px); }
#adp-root #adp-tbody tr.adp-row { cursor:pointer; }
#adp-kpis { grid-template-columns:repeat(4,minmax(0,1fr)); }
.adp-sc { cursor:pointer; }
.adp-sc.on { outline:2px solid var(--afims-primary, #0035A9); }
.adp-ss-nocode .nha-ss-opt-code { display:none; }
#adp-f-status, #adp-d-type { min-width:210px; }
#adp-f-cat { min-width:260px; }
#adp-d-year { min-width:150px; }

/* tables: the total row's top border, the category row of Manual JEV and the column widths */
.adp-tbl tfoot td { border-top:2px solid var(--afims-border, #E4ECF2); }
/* The category row of Manual JEV. It used to share the old card class (.adp-cat), so it picked up the card's
   border, radius, padding, shadow and pointer. The cards now use .nha-cat-card; this rule keeps the row's old look. */
#adp-root tr.adp-cat { background:var(--afims-surface, #FFFFFF);border:1px solid var(--afims-border, #E4ECF2);border-left:4px solid var(--afims-primary, #0035A9);border-radius:10px;padding:14px 16px;box-shadow:0 1px 2px rgba(15,32,69,.05);cursor:pointer;transition:box-shadow .15s, border-color .15s, background .15s; }
#adp-root tr.adp-cat:hover { box-shadow:0 4px 12px rgba(15,32,69,.10); }
.adp-cat td { background:var(--afims-surface-subtle, #F4F7FA); }
#adp-root .adp-jevno { color:var(--afims-primary, #0035A9); }
#adp-root .adp-w-90 { width:90px; }   #adp-root .adp-w-100 { width:100px; }
#adp-root .adp-mw-110 { min-width:110px; } #adp-root .adp-mw-120 { min-width:120px; } #adp-root .adp-mw-130 { min-width:130px; }
#adp-root .adp-mw-140 { min-width:140px; } #adp-root .adp-mw-150 { min-width:150px; } #adp-root .adp-mw-160 { min-width:160px; }
#adp-root .adp-mw-180 { min-width:180px; } #adp-root .adp-mw-200 { min-width:200px; } #adp-root .adp-mw-280 { min-width:280px; }
#adp-root .adp-mw-300 { min-width:300px; } #adp-root .adp-mw-320 { min-width:320px; }

/* Manual JEV: the bar above the table */
#adp-root .adp-bar-search { min-width:260px;flex:1; }
#adp-m-prompt { min-width:300px; }
#adp-m-q { width:100%; }

/* Transfer / Edit window */
.adp-in { width:100%;box-sizing:border-box;padding:8px 11px;font-family:inherit;color:var(--afims-text, #1A1B21);background:var(--afims-surface, #fff);border:1px solid var(--afims-border, #E4ECF2);border-radius:8px; }
.adp-in:focus { outline:none;border-color:var(--afims-primary, #0035A9); }
textarea.adp-in { resize:vertical; }
.adp-grid { display:grid;grid-template-columns:repeat(2, minmax(0, 1fr));gap:12px 18px; }
#adp-root .adp-grid-3 { grid-template-columns:repeat(3, minmax(0, 1fr)); }   /* stays 3 across on small screens */
.adp-tr-box { background:var(--afims-surface-subtle, #F4F7FA);border:1px solid var(--afims-border, #E4ECF2);border-radius:10px; }
.adp-tr-prompt-g { max-width:520px; }

/* Create JEV / View: the pro-forma on the right of the report */
#adp-root .adp-modal-full { width:100vw !important;max-width:100vw !important;height:100vh !important;max-height:100vh !important;border-radius:0 !important; }
.adp-sch { width:100%;height:calc(100vh - 230px);min-height:420px;border:1px solid var(--afims-border, #E4ECF2);border-radius:8px;background:#fff; }   /* the report is paper: white in dark mode too */
#adp-root .adp-full { width:100%; }
#adp-root .adp-ta { width:100%;height:auto; }
.adp-rows { border:1px solid var(--afims-border, #E4ECF2);border-radius:12px;background:var(--afims-surface-subtle, #F4F7FA); }
.adp-r { grid-template-columns:minmax(0,4fr) minmax(0,1.3fr) minmax(0,1.3fr) 34px;border-bottom:1px solid var(--afims-border, #E4ECF2);background:var(--afims-surface, #FFFFFF); }
.adp-r.h { background:var(--afims-surface-subtle, #F4F7FA);color:var(--afims-text, #1A1B21); }
.adp-r.t { background:var(--afims-surface-subtle, #F4F7FA);border-bottom:0;border-radius:0 0 12px 12px; }
.adp-r .adp-in { height:36px; }
.adp-x { border:0;background:none;color:var(--afims-danger, #DC3545);cursor:pointer; }

/* Signatories window */
#adp-root .adp-sig-box { max-width:460px; }
.adp-sig-row { grid-template-columns:1fr 1fr; }

/* JEV print preview (above the Create JEV window) */
#adp-pv-overlay { z-index:100001; }
#adp-root .adp-pv-box { height:92vh; }
#adp-root .adp-pv-body { min-height:0; }
.adp-pv-frame { width:100%;height:100%;border:0; }

@media (max-width:760px) { .adp-grid { grid-template-columns:minmax(0, 1fr); } }
</style>

<div id="adp-root" class="nha-root">

    <div class="app-page-header no-print">
        <div class="app-page-header-icon">
            <svg width="22" height="22" fill="none" viewBox="0 0 24 24" stroke="#fff" stroke-width="1.8">
                <path stroke-linecap="round" stroke-linejoin="round" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/>
            </svg>
        </div>
        <div>
            <h1 class="app-page-title">Asset Disposal</h1>
            <p class="app-page-subtitle">Property records items to dispose of: disposed, destroyed, donated or transferred.</p>
        </div>
        <div class="app-page-header-actions">
            <button id="adp-refresh" type="button" class="nha-btn-hdr" title="Load the entries again">
                <svg width="13" height="13" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/></svg>
                Refresh
            </button>
            <button id="adp-m-add" type="button" class="nha-btn-hdr" style="display:none;background:var(--afims-success, #11A752);" title="Add items from the Property Records to the Pending Entries">
                <svg width="13" height="13" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4v16m8-8H4"/></svg>
                Add
            </button>
            <button id="adp-m-prev" type="button" class="nha-btn-hdr" style="display:none;" title="Preview the report of the entries listed in Manual JEV (the prompt chosen), print for signature">
                <svg width="13" height="13" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z"/></svg>
                Preview
            </button>
            <button id="adp-d-prev" type="button" class="nha-btn-hdr" hidden title="Preview the report of the disposed assets of the category chosen (click a category card first), print">
                <svg width="13" height="13" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z"/></svg>
                Preview
            </button>
            <button id="adp-m-create" type="button" class="nha-btn-hdr" hidden disabled title="Create the JEV of all the entries listed in Manual JEV (the prompt chosen)">
                <svg width="13" height="13" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                Create JEV
            </button>
        </div>
    </div>

    <div class="nha-tabs no-print">
        <button type="button" class="nha-tab active" data-tab="man" onclick="adp_tab('man')">Pending Entries</button>
        <button type="button" class="nha-tab" data-tab="dsp" onclick="adp_tab('dsp')">Disposed Assets</button>
        <button type="button" class="nha-tab" data-tab="his" onclick="adp_tab('his')">Disposal Entries</button>
    </div>

    <div id="adp-error" class="adp-note u-mb-12 u-py-10 u-px-14 u-text-base u-font-semibold" hidden></div>

    <!-- ═════════ ADD: the Property Records items that can be added to the Pending Entries ═════════ -->
    <div class="nha-overlay" id="adp-add-overlay">
    <div class="nha-modal u-modal-2xl">
        <div class="nha-modal-hdr"><h3>Add to Pending Entries — Property Records</h3><button type="button" class="nha-modal-close" id="adp-add-x" aria-label="Close">&times;</button></div>
        <div class="nha-modal-body" id="adp-sec-pis">
        <div class="nha-filters no-print">
            <div class="nha-filter-row">
                <div class="nha-filter-group">
                    <label class="nha-filter-label">Category</label>
                    <input type="text" id="adp-f-cat" class="nha-filter-input" placeholder="All Categories — type to search" autocomplete="off">
                </div>
                <div class="nha-filter-group nha-filter-group-search">
                    <label class="nha-filter-label">Search</label>
                    <div class="nha-filter-search-wrap">
                        <svg class="nha-filter-search-icon" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>
                        <input type="text" id="adp-f-q" class="nha-filter-input" placeholder="Property no., description, serial, PO no., end-user…">
                        <button class="nha-filter-clear-btn" id="adp-f-clear" hidden type="button">×</button>
                    </div>
                </div>
            </div>
        </div>
        <div class="nha-table-wrap">
            <div class="nha-tbl-scroll">
                <table class="nha-tbl adp-tbl">
                    <thead>
                        <tr>
                            <th class="adp-mw-150">Property No.</th>
                            <th class="adp-mw-300">Description</th>
                            <th class="adp-mw-160">Category</th>
                            <th class="adp-mw-110">Date Acquired</th>
                            <th class="u-nowrap adp-mw-120">Acq. Cost</th>
                            <th class="u-nowrap adp-mw-120">Accum. Depr'n.</th>
                            <th class="u-nowrap adp-mw-120">Book Value</th>
                            <th class="adp-mw-200">End-User</th>
                            <th class="adp-mw-150">Status</th>
                            <th class="adp-w-100">Action</th>
                        </tr>
                    </thead>
                    <tbody id="adp-tbody"></tbody>
                </table>
            </div>
            <div class="nha-pag-wrap">
                <span class="nha-pag-info">Showing <strong><span id="adp-from">0</span>–<span id="adp-to">0</span></strong> of <strong><span id="adp-total">0</span></strong></span>
                <div id="adp-pagination" class="nha-pag-btns"></div>
            </div>
        </div>
        </div>
    </div>
    </div>

    <!-- ═════════ PENDING ENTRIES (the entries with no JEV yet) ═════════ -->
    <div id="adp-sec-man">
        <div class="adp-bar">
            <div class="nha-filter-group">
                <label class="nha-filter-label">Prompt</label>
                <select id="adp-m-prompt" class="nha-filter-select">
                    <option value="1">Prompt 1 (JEV 1 - Reclassification &amp; Lot Allocation)</option>
                    <option value="2">Prompt 2 (JEV 2 - Sale Finalization &amp; Gain/Loss)</option>
                </select>
            </div>
            <div class="nha-filter-group adp-bar-search">
                <label class="nha-filter-label">Search</label>
                <input type="text" id="adp-m-q" class="nha-filter-input" placeholder="Property no., description, reference…">
            </div>
        </div>
        <div class="nha-table-wrap">
            <div class="nha-tbl-scroll">
                <table class="nha-tbl adp-tbl">
                    <thead id="adp-m-thead"></thead>
                    <tbody id="adp-m-tbody"></tbody>
                    <tfoot id="adp-m-tfoot"></tfoot>
                </table>
            </div>
        </div>
    </div>

    <!-- ═════════ DISPOSED ASSETS: the dropped items whose disposal JEV is posted — breakdown by category + the list ═════════ -->
    <div id="adp-sec-dsp" hidden>
        <div class="nha-sec-title">Disposed Assets Breakdown by Category</div>
        <div class="nha-cat-grid" id="adp-d-cats"></div>
        <div class="nha-filters no-print">
            <div class="nha-filter-row">
                <div class="nha-filter-group">
                    <label class="nha-filter-label">Type of Disposal</label>
                    <input type="text" id="adp-d-type" class="nha-filter-input" placeholder="All Types — type to search" autocomplete="off">
                </div>
                <div class="nha-filter-group">
                    <label class="nha-filter-label">Year</label>
                    <input type="text" id="adp-d-year" class="nha-filter-input" placeholder="All Years — type to search" autocomplete="off">
                </div>
                <div class="nha-filter-group nha-filter-group-search">
                    <label class="nha-filter-label">Search</label>
                    <div class="nha-filter-search-wrap">
                        <svg class="nha-filter-search-icon" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>
                        <input type="text" id="adp-d-q" class="nha-filter-input" placeholder="Property no., description, end-user, JEV no.…">
                        <button class="nha-filter-clear-btn" id="adp-d-clear" hidden type="button">×</button>
                    </div>
                </div>
            </div>
        </div>
        <div class="nha-table-wrap">
            <div class="nha-tbl-scroll">
                <table class="nha-tbl adp-tbl">
                    <thead>
                        <tr>
                            <th class="adp-mw-300">Description</th>
                            <th class="adp-mw-150">Acq. Date</th>
                            <th class="u-nowrap adp-mw-120">Acq. Cost</th>
                            <th class="u-nowrap adp-mw-120">Accum.<br>Depr'n.</th>
                            <th class="u-nowrap adp-mw-120">Net Book<br>Value</th>
                            <th class="adp-mw-140">Reference</th>
                            <th class="adp-mw-110">End-User</th>
                        </tr>
                    </thead>
                                        <tbody id="adp-d-tbody"></tbody>
                </table>
            </div>
            <div class="nha-pag-wrap">
                <span class="nha-pag-info">Showing <strong><span id="adp-d-from">0</span>–<span id="adp-d-to">0</span></strong> of <strong><span id="adp-d-total">0</span></strong></span>
                <div id="adp-d-pagination" class="nha-pag-btns"></div>
            </div>
        </div>
    </div>

    <!-- ═════════ DISPOSAL ENTRIES: the submitted disposal JEVs (one per JEV) ═════════ -->
    <div id="adp-sec-his" hidden>
        <div class="nha-table-wrap"><div class="nha-tbl-scroll">
            <table class="nha-tbl">
                <thead><tr><th class="u-text-center">Prompt</th><th class="u-text-center">JEV No.</th><th class="u-text-center">Date</th><th>Particulars</th><th class="u-text-center">Status</th><th class="u-text-center">Actions</th></tr></thead>
                <tbody id="adp-h-tbody"></tbody>
            </table>
        </div>
        <div class="nha-pag-wrap"><span class="nha-pag-info"><strong id="adp-h-count">0</strong> disposal entr<span id="adp-h-count-s">ies</span></span></div></div>
    </div>

<!-- Transfer window (inside .nha-root: the overlay / modal styles are scoped to it) -->
<div class="nha-overlay" id="adp-tr-overlay">
    <div class="nha-modal u-modal-lg">
        <div class="nha-modal-hdr"><h3 id="adp-tr-title">Transfer — New Disposal Entry</h3><button type="button" class="nha-modal-close" id="adp-tr-x" aria-label="Close">&times;</button></div>
        <div class="nha-modal-body">
            <div class="u-text-xs u-text-muted u-mb-6" id="adp-tr-cat"></div>
            <div class="adp-tr-box u-mb-12 u-py-12 u-px-14">
                <div class="u-mb-12"><label class="u-block u-mb-4 u-text-xs u-font-bold u-uppercase u-tracking-wide u-text-muted">Description</label><textarea id="adp-tr-desc" class="adp-in u-text-base" rows="2" maxlength="2000"></textarea></div>
                <div class="adp-grid">
                    <div><label class="u-block u-mb-4 u-text-xs u-font-bold u-uppercase u-tracking-wide u-text-muted">End-User</label><input type="text" id="adp-tr-user" class="adp-in u-text-base" maxlength="50"></div>
                    <div><label class="u-block u-mb-4 u-text-xs u-font-bold u-uppercase u-tracking-wide u-text-muted">Acq. Date</label><input type="date" id="adp-tr-adate" class="adp-in u-text-base"></div>
                    <div><label class="u-block u-mb-4 u-text-xs u-font-bold u-uppercase u-tracking-wide u-text-muted">Property Number</label><input type="text" id="adp-tr-prop" class="adp-in u-text-base" maxlength="255"></div>
                    <div><label class="u-block u-mb-4 u-text-xs u-font-bold u-uppercase u-tracking-wide u-text-muted">Book Value</label><input type="text" inputmode="decimal" id="adp-tr-book" class="adp-in u-text-base u-text-right"></div>
                    <div id="adp-tr-cost-g"><label class="u-block u-mb-4 u-text-xs u-font-bold u-uppercase u-tracking-wide u-text-muted">Acq. Cost</label><input type="text" inputmode="decimal" id="adp-tr-cost" class="adp-in u-text-base u-text-right"></div>
                    <div id="adp-tr-mon-g"><label class="u-block u-mb-4 u-text-xs u-font-bold u-uppercase u-tracking-wide u-text-muted">Monthly Depr'n.</label><input type="text" inputmode="decimal" id="adp-tr-mon" class="adp-in u-text-base u-text-right"></div>
                    <div id="adp-tr-prior-g"><label class="u-block u-mb-4 u-text-xs u-font-bold u-uppercase u-tracking-wide u-text-muted">Depreciation Expense (prior year's)</label><input type="text" inputmode="decimal" id="adp-tr-prior" class="adp-in u-text-base u-text-right"></div>
                    <div class="u-col-span-full"><label class="u-block u-mb-4 u-text-xs u-font-bold u-uppercase u-tracking-wide u-text-muted">Responsibility Center</label><div class="u-pt-2 u-text-base" id="adp-tr-rc"></div>
                        <div class="u-mt-6" id="adp-tr-rc-sel" hidden><input type="text" id="adp-tr-rcin" class="adp-in u-text-base" placeholder="Select the responsibility center — type to search" autocomplete="off"></div></div>
                    <div><label class="u-block u-mb-4 u-text-xs u-font-bold u-uppercase u-tracking-wide u-text-muted">Type of Disposal</label><div class="u-pt-6" id="adp-tr-type"></div></div>
                </div>
            </div>
            <div class="adp-tr-prompt-g u-mb-12" id="adp-tr-prompt-g"><label class="u-block u-mb-4 u-text-xs u-font-bold u-uppercase u-tracking-wide u-text-muted">Select Prompt</label>
                <select id="adp-tr-prompt" class="adp-in u-text-base">
                    <option value="1">Prompt 1 (JEV 1 - Reclassification &amp; Lot Allocation)</option>
                    <option value="2">Prompt 2 (JEV 2 - Sale Finalization &amp; Gain/Loss)</option>
                </select></div>
            <div class="adp-grid adp-grid-3 u-mb-12">
                <div id="adp-tr-carry-g"><label class="u-block u-mb-4 u-text-xs u-font-bold u-uppercase u-tracking-wide u-text-muted">Total Carrying Value</label><input type="text" inputmode="decimal" id="adp-tr-carry" class="adp-in u-text-base u-text-right"></div>
                <div id="adp-tr-sell-g"><label class="u-block u-mb-4 u-text-xs u-font-bold u-uppercase u-tracking-wide u-text-muted">Total Selling Price</label><input type="text" inputmode="decimal" id="adp-tr-sell" class="adp-in u-text-base u-text-right"></div>
                <div><label class="u-block u-mb-4 u-text-xs u-font-bold u-uppercase u-tracking-wide u-text-muted" id="adp-tr-gain-l">Gain on Sale</label><input type="text" inputmode="decimal" id="adp-tr-gain" class="adp-in u-text-base u-text-right" placeholder="auto"></div>
            </div>
            <div class="adp-msg adp-msg-err u-mt-8 u-text-sm u-font-semibold" id="adp-tr-msg"></div>
        </div>
        <div class="nha-modal-foot">
            <button type="button" class="nha-btn nha-btn-ghost" id="adp-tr-cancel">Cancel</button>
            <button type="button" class="nha-btn nha-btn-primary" id="adp-tr-save">Create Entry</button>
        </div>
    </div>
</div>

<!-- Create JEV window -->
<div class="nha-overlay" id="adp-jv-overlay">
    <div class="nha-modal u-modal-2xl adp-modal-full">
        <div class="nha-modal-hdr"><h3>Pro-forma JEV — Asset Disposal</h3><button type="button" class="nha-modal-close" id="adp-jv-x" aria-label="Close">&times;</button></div>
        <div class="nha-modal-body" id="adp-jv-body"></div>
        <div class="nha-modal-foot">
            <button type="button" class="nha-btn nha-btn-secondary u-text-sm" id="adp-jv-cancel">Close</button>
        </div>
    </div>
</div>

<!-- Signatories of the report (asked before it opens; Prepared by = the signed-in user; the names are optional) -->
<div class="nha-overlay" id="adp-sig-overlay">
    <div class="nha-modal adp-sig-box">
        <div class="nha-modal-hdr"><h3 class="nha-modal-title">Signatories</h3><button type="button" class="nha-modal-close" id="adp-sig-close" aria-label="Close">&times;</button></div>
        <div class="nha-modal-body">
            <div class="nha-filter-label u-mb-4">Prepared by</div>
            <div class="adp-sig-row u-grid u-gap-8 u-mb-14"><input type="text" id="adp-sig-n0" class="nha-filter-input" placeholder="Name"><input type="text" id="adp-sig-p0" class="nha-filter-input" placeholder="Position/Title"></div>
            <div class="nha-filter-label u-mb-4">Reviewed by</div>
            <div class="adp-sig-row u-grid u-gap-8 u-mb-14"><input type="text" id="adp-sig-n1" class="nha-filter-input" placeholder="Name"><input type="text" id="adp-sig-p1" class="nha-filter-input" placeholder="Position/Title"></div>
            <div class="nha-filter-label u-mb-4">Certified correct</div>
            <div class="adp-sig-row u-grid u-gap-8"><input type="text" id="adp-sig-n2" class="nha-filter-input" placeholder="Name"><input type="text" id="adp-sig-p2" class="nha-filter-input" placeholder="Position/Title"></div>
        </div>
        <div class="nha-modal-ftr u-flex u-justify-end u-gap-8 u-py-12 u-px-16">
            <button type="button" class="nha-btn nha-btn-secondary" id="adp-sig-cancel">Cancel</button>
            <button type="button" class="nha-btn nha-btn-primary" id="adp-sig-ok">Open report</button>
        </div>
    </div>
</div>

<!-- Journal Entry Voucher — Print Preview (POST /print/jev) -->
<div class="nha-overlay" id="adp-pv-overlay">
    <div class="nha-modal u-modal-2xl adp-pv-box u-flex u-flex-col">
        <div class="nha-modal-hdr"><h3 class="nha-modal-title">Journal Entry Voucher — Print Preview</h3><button type="button" class="nha-modal-close" id="adp-pv-x" aria-label="Close">&times;</button></div>
        <div class="nha-modal-body adp-pv-body u-flex-1 u-p-0">
            <div class="u-p-16 u-text-base" id="adp-pv-msg">Loading preview…</div>
            <iframe class="adp-pv-frame" id="adp-pv-frame" title="JEV preview" hidden sandbox="allow-same-origin"></iframe>
        </div>
        <div class="nha-modal-foot">
            <button type="button" class="nha-btn nha-btn-secondary u-text-sm" id="adp-pv-done">Close</button>
            <button type="button" class="nha-btn nha-btn-primary u-text-sm" id="adp-pv-pdf" disabled>Download PDF</button>
        </div>
    </div>
</div>

</div><!-- /#adp-root -->

<script>
/* ══════════════════════════════════════════════════════════════
   ASSET DISPOSAL   prefix: adp_   GET /asset-disposal/pis-entries · manual-jev · historical · proforma   POST transfer · entry-remove · jev-submit
═══════════════════════════════════════════════════════════════ */
const ADP_API = '<?php echo $_adp_api; ?>' + '/asset-disposal';
const ADP_PAGE_SIZE = 15;
const ADP_COLOR = { '5': '#DC2626', '6': '#7C2D12', '7': '#7C3AED', '8': '#2563EB' };
const ADP_CARD  = { '5': 'nha-sc-navy', '6': 'nha-sc-amber', '7': 'nha-sc-teal', '8': 'nha-sc-green' };
let adp_rows = [], adp_view = [], adp_by = [], adp_page = 1, adp_man = [], adp_his = [], adp_cur = 'man';
let adp_rcs = [], adp_rcPick = '', adp_noRc = false, adp_pick1 = null, adp_pf = null, adp_jrows = [];
const adp_flt = { status: '', cat: '', q: '' };
const adp_$ = id => document.getElementById(id);
const adp_esc = v => (v === null || v === undefined || v === '') ? '' : String(v).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
const adp_dash = v => (v === null || v === undefined || String(v).trim() === '') ? '—' : adp_esc(v);
const adp_fmt = v => Number(v || 0).toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
const adp_money = v => '₱' + adp_fmt(v);
const adp_num = v => parseFloat(String(v ?? '').replace(/,/g, '')) || 0;
function adp_date(v) {
    if (!v) return '—';
    const d = new Date(String(v).slice(0, 10) + 'T00:00:00');
    return isNaN(d) ? adp_esc(v) : d.toLocaleDateString('en-PH', { year: 'numeric', month: 'short', day: 'numeric' });
}
function adp_headers(extra = {}) {
    const t = window.ew && window.ew.API_JWT_TOKEN;
    return t ? { ...extra, 'X-Authorization': 'Bearer ' + t } : extra;
}
async function adp_get(path) {
    const res = await fetch(ADP_API + '/' + path, { credentials: 'same-origin', headers: adp_headers() });
    const json = await res.json();
    if (!json.success) throw new Error(json.message || 'Request failed.');
    return json.data;
}
async function adp_post(path, body) {
    const res = await fetch(ADP_API + '/' + path, { method: 'POST', credentials: 'same-origin', headers: adp_headers({ 'Content-Type': 'application/json' }), body: JSON.stringify(body) });
    return res.json();
}
function adp_toast(msg, type = 'info') {
    let wrap = document.getElementById('nha-toast-wrap');
    if (!wrap) { wrap = document.createElement('div'); wrap.id = 'nha-toast-wrap'; document.body.appendChild(wrap); }
    wrap.classList.add('adp-toast-wrap', 'u-flex', 'u-flex-col', 'u-gap-8');
    const t = document.createElement('div');
    t.className = 'adp-toast adp-toast-' + type + ' u-py-12 u-px-14 u-text-base';   // the edge colour: success / error / warning (info: the default blue)
    t.textContent = msg; wrap.appendChild(t); setTimeout(() => t.remove(), 5000);
}
function adp_badge(s, label) {
    const c = ADP_COLOR[s] || '#6B7280';
    return `<span class="nha-bdg" style="color:${c};background:color-mix(in srgb, ${c} 14%, #fff);white-space:nowrap;">${adp_esc(label)}</span>`;
}
function adp_err(m) { const e = adp_$('adp-error'); e.textContent = m || ''; e.hidden = !m; }

/* ───────── tabs ───────── */
function adp_tab(t) {
    adp_cur = t;
    document.querySelectorAll('#adp-root .nha-tab').forEach(b => b.classList.toggle('active', b.dataset.tab === t));
    ['man', 'dsp', 'his'].forEach(x => { adp_$('adp-sec-' + x).style.display = x === t ? '' : 'none'; });
    ['adp-m-add', 'adp-m-prev', 'adp-m-create'].forEach(id => { adp_$(id).style.display = t === 'man' ? '' : 'none'; });   // beside Refresh
    adp_$('adp-d-prev').style.display = t === 'dsp' ? '' : 'none';
    if (t === 'man') adp_loadMan(); else if (t === 'dsp') adp_loadDsp(); else if (t === 'his') adp_loadHis();
}
function adp_badgeNum(id, n) { adp_$(id).innerHTML = n ? `<span class="nha-bdg u-ml-6">${Number(n).toLocaleString('en-PH')}</span>` : ''; }

/* ───────── PIS ENTRIES ───────── */
async function adp_load() {
    adp_err('');
    adp_$('adp-tbody').innerHTML = '<tr><td colspan="10"><div class="nha-empty nha-empty-sm"><span class="nha-empty-title">Loading the property records…</span></div></td></tr>';
    window.PagePreloader?.show();
    try {
        const d = await adp_get('pis-entries');
        adp_rows = d.rows || []; adp_by = d.by_status || []; adp_rcs = d.responsibility_centers || [];
        const cats = d.categories || [];
        nhaSearchableSelect(adp_$('adp-f-cat'), cats.map(c => ({ value: c.gl, label: c.name })));   // the options of the Category search (name; its code on the right)
        if (adp_flt.cat && !cats.some(c => c.gl === adp_flt.cat)) { adp_flt.cat = ''; adp_$('adp-f-cat').value = ''; }
        adp_filter();
    } catch (e) {
        adp_rows = []; adp_view = []; adp_by = [];
        adp_err(e.message); adp_draw();
    } finally { window.PagePreloader?.hide(); }
    adp_counts();
}
/* the badges of the other tabs */
async function adp_counts() {
    try { adp_man = (await adp_get('manual-jev')).rows || []; } catch (e) { /* the tab shows the error */ }
    try { adp_his = (await adp_get('historical')).jevs || []; } catch (e) { /* idem */ }
}
function adp_filter() {
    const q = adp_flt.q.trim().toLowerCase();
    adp_view = adp_rows.filter(r =>
        (!adp_flt.cat || r.gl_code === adp_flt.cat) &&
        (!q || [r.property_no, r.description, r.serial_no, r.model_no, r.po_no, r.end_user, r.rc_name, r.category, r.remarks].join(' ').toLowerCase().includes(q)));
    adp_page = 1; adp_draw();
}
function adp_draw() {
    const from = (adp_page - 1) * ADP_PAGE_SIZE, page = adp_view.slice(from, from + ADP_PAGE_SIZE);
    adp_$('adp-tbody').innerHTML = page.length ? page.map(r => `<tr class="adp-row" onclick="adp_trOpen(${r.inv_id})" title="Click to add this item">
        <td><span class="adp-code">${adp_dash(r.property_no)}</span></td>
        <td class="adp-desc">${adp_dash(r.description)}${r.remarks ? `<div class="adp-sub">${adp_esc(r.remarks)}</div>` : ''}</td>
        <td>${adp_dash(r.category)}<div class="adp-sub">${adp_esc(r.gl_code)}</div></td>
        <td>${adp_date(r.date_acquired)}</td>
        <td class="u-text-right u-nowrap">${adp_money(r.cost)}</td><td class="u-text-right u-nowrap">${adp_money(r.accum)}</td><td class="u-text-right u-nowrap">${adp_money(r.book)}</td>
        <td class="u-whitespace-normal u-break-words">${adp_dash(r.end_user)}</td>
        <td>${adp_badge(r.serv, r.status)}</td>
        <td><button type="button" class="nha-btn nha-btn-secondary u-text-sm adp-btn-tr" onclick="event.stopPropagation();adp_trOpen(${r.inv_id})">Add</button></td></tr>`).join('')
        : `<tr><td colspan="10"><div class="nha-empty nha-empty-sm"><span class="nha-empty-title">${adp_rows.length ? 'No property record item matches the filters.' : 'No property record item to add.'}</span></div></td></tr>`;
    const total = adp_view.length, last = Math.max(1, Math.ceil(total / ADP_PAGE_SIZE));
    adp_$('adp-from').textContent = total ? from + 1 : 0;
    adp_$('adp-to').textContent = Math.min(adp_page * ADP_PAGE_SIZE, total);
    adp_$('adp-total').textContent = total;
    const box = adp_$('adp-pagination');
    if (last <= 1) { box.innerHTML = ''; return; }
    let btns = '';
    for (let i = Math.max(1, adp_page - 2); i <= Math.min(last, adp_page + 2); i++) btns += `<button class="nha-pag-btn${i === adp_page ? ' active' : ''}" onclick="adp_goTo(${i})">${i}</button>`;
    box.innerHTML = `<button class="nha-pag-btn${adp_page === 1 ? ' disabled' : ''}" onclick="adp_goTo(${adp_page - 1})">‹</button>${btns}<button class="nha-pag-btn${adp_page === last ? ' disabled' : ''}" onclick="adp_goTo(${adp_page + 1})">›</button>`;
}
function adp_goTo(p) {
    const last = Math.max(1, Math.ceil(adp_view.length / ADP_PAGE_SIZE));
    if (p < 1 || p > last) return;
    adp_page = p; adp_draw();
}

/* ───────── TRANSFER: the PIS item becomes a disposal entry ───────── */
/* the window of Transfer (a PIS item) and of Edit (an entry of Manual JEV): the details are editable, the book value included. src = { description, end_user, date_acquired, property_no, cost, monthly, prior_year, book, serv, status, gl_code, category } */
let adp_edit = null;   // entry_id when editing an entry of Manual JEV, null on Transfer
function adp_trFill(src, prompt, w) {
    adp_$('adp-tr-cat').textContent = src.gl_code + ' - ' + src.category;
    adp_$('adp-tr-desc').value = src.description || '';
    adp_$('adp-tr-user').value = src.end_user || '';
    adp_$('adp-tr-adate').value = String(src.date_acquired || '').slice(0, 10);
    adp_$('adp-tr-prop').value = src.property_no || '';
    adp_$('adp-tr-book').value = adp_fmt(src.book);
    adp_$('adp-tr-cost').value = adp_fmt(src.cost);
    adp_$('adp-tr-mon').value = adp_fmt(src.monthly);
    adp_$('adp-tr-prior').value = adp_fmt(src.prior_year);
    // a new entry: the Type of Disposal is chosen here (Disposed · Destroyed · Donation · Transfer); an existing entry shows its type
    adp_$('adp-tr-type').innerHTML = adp_edit === null
        ? '<select id="adp-tr-serv" class="adp-in"><option value="">Select the type</option>' + ADP_TYPES.map(t => '<option value="' + t[0] + '"' + (src.serv === t[0] ? ' selected' : '') + '>' + adp_esc(t[1]) + '</option>').join('') + '</select>'
        : adp_badge(src.serv, src.status);
    // the responsibility center is saved with the item; when the property record has no matching center, the user must select one
    const noRc = !src.rc_name;
    adp_noRc = noRc;
    adp_rcPick = '';
    adp_$('adp-tr-rc').innerHTML = noRc ? '<span class="u-text-xs adp-err-text">No responsibility center matched' + (src.dept_desc ? ' for ' + adp_esc(src.dept_desc) : '') + (adp_edit === null ? ' — select one (required)' : ' — select one') + '</span>'
        : adp_esc(src.rc_name);
    // the center can always be changed (even when it comes from the property record): the picker shows the current one; it is required only when none matched
    adp_$('adp-tr-rc-sel').style.display = '';
    adp_$('adp-tr-rc').style.display = noRc ? '' : 'none';
    const rin = adp_$('adp-tr-rcin');
    rin.value = noRc ? '' : src.rc_name;
    nhaSearchableSelect(rin, adp_rcs.map(c => ({ value: c.value, label: c.label })), o => { if (o) { adp_rcPick = o.value; rin.value = o.label; } });
    adp_$('adp-tr-prompt').value = prompt;
    adp_$('adp-tr-prompt-g').hidden = adp_edit !== null;   // the prompt is chosen when the entry is created; Edit does not show it (nor change it)
    ['carry', 'sell', 'gain'].forEach(k => { adp_$('adp-tr-' + k).value = w && w[k] !== null && w[k] !== undefined ? adp_fmt(w[k]) : ''; });
    adp_trPrompt();
    adp_$('adp-tr-msg').textContent = '';
    adp_$('adp-tr-overlay').classList.add('open');
}
function adp_trOpen(id) {
    const r = adp_rows.find(x => x.inv_id === id);
    if (!r) return;
    adp_pick1 = r; adp_edit = null;
    adp_$('adp-tr-title').textContent = 'Add to Pending Entries — New Disposal Entry';
    adp_$('adp-tr-save').textContent = 'Create Entry';
    adp_trFill(r, '1', null);
}
function adp_edOpen(entryId) {
    const e = adp_man.find(x => x.entry_id === entryId);
    if (!e) return;
    adp_pick1 = { book: e.book_value }; adp_edit = entryId;
    adp_$('adp-tr-title').textContent = 'Edit Disposal Entry';
    adp_$('adp-tr-save').textContent = 'Save Changes';
    adp_trFill({ description: e.description, end_user: e.end_user, dept_desc: e.dept_desc, date_acquired: e.date_acquired, property_no: e.property_no, cost: e.acquisition_cost, monthly: e.monthly_depreciation, prior_year: e.prior_year_depreciation,
        book: e.book_value, serv: e.serv, status: e.status, gl_code: e.gl_code, category: e.category, rc_name: e.rc_name, rc_code: e.rc_code }, e.jev_prompt_type,
        { carry: e.total_carrying_amount, sell: e.total_selling_price, gain: e.gain_on_sale });
}
/* Prompt 1: the full worksheet (carrying amount x selling price → gain, editable). Prompt 2: only the Gain on Sale is entered. */
function adp_trPrompt() {
    const p2 = adp_$('adp-tr-prompt').value === '2';
    ['carry', 'sell'].forEach(k => { adp_$('adp-tr-' + k + '-g').hidden = p2; if (p2) adp_$('adp-tr-' + k).value = ''; });
    adp_$('adp-tr-gain').placeholder = p2 ? '0.00' : 'auto';
    adp_$('adp-tr-gain-l').textContent = p2 || adp_edit !== null ? 'Appraised Value / Gain on Sale' : 'Gain on Sale';   // Edit always shows the Appraised Value / Gain on Sale
    ['cost', 'mon', 'prior'].forEach(k => { adp_$('adp-tr-' + k + '-g').hidden = !p2; });   // Prompt 2 also keeps the cost and the depreciation
}
/* Prompt 1: Gain on Sale = Book value / Total Carrying Amount x Total Selling Price (still editable) */
function adp_trAuto() {
    if (adp_$('adp-tr-prompt').value === '2' || !adp_pick1) return;
    const c = adp_num(adp_$('adp-tr-carry').value), s = adp_num(adp_$('adp-tr-sell').value);
    adp_$('adp-tr-gain').value = c && adp_$('adp-tr-sell').value.trim() !== '' ? adp_fmt(Math.round(adp_num(adp_$('adp-tr-book').value) / c * s * 100) / 100) : '';
}
async function adp_trSave() {
    if (!adp_pick1) return;
    const btn = adp_$('adp-tr-save'); btn.disabled = true;
    try {
        const num = id => adp_$(id).value.trim() === '' ? '' : adp_num(adp_$(id).value);
        const needRc = adp_noRc;   // required only when the property record has no matching center
        if (needRc && adp_edit === null && !adp_rcPick) { adp_$('adp-tr-msg').textContent = 'Select the responsibility center.'; return; }
        if (adp_edit === null && !adp_$('adp-tr-serv').value) { adp_$('adp-tr-msg').textContent = 'Select the Type of Disposal.'; return; }
        const body = { ...(adp_rcPick ? { rc_id: adp_rcPick } : {}), jev_prompt_type: adp_$('adp-tr-prompt').value, description: adp_$('adp-tr-desc').value.trim(), end_user: adp_$('adp-tr-user').value.trim(), date_acquired: adp_$('adp-tr-adate').value,
            property_no: adp_$('adp-tr-prop').value.trim(), book_value: num('adp-tr-book'), acquisition_cost: num('adp-tr-cost'), monthly_depreciation: num('adp-tr-mon'), prior_year_depreciation: num('adp-tr-prior'),
            total_carrying_amount: num('adp-tr-carry'), total_selling_price: num('adp-tr-sell'), gain_on_sale: num('adp-tr-gain') };
        const j = adp_edit === null ? await adp_post('transfer', { ...body, inv_id: adp_pick1.inv_id, serv: adp_$('adp-tr-serv').value }) : await adp_post('entry-update', { ...body, entry_id: adp_edit });
        if (!j.success) { adp_$('adp-tr-msg').textContent = j.message || 'Failed to save.'; return; }
        adp_$('adp-tr-overlay').classList.remove('open');
        adp_toast(j.message, 'success');
        adp_load(); adp_loadMan();   // the item leaves the list of the window and shows in the Pending Entries
    } catch (e) { adp_$('adp-tr-msg').textContent = e.message; } finally { btn.disabled = false; }
}

/* ───────── MANUAL JEV ───────── */
async function adp_loadMan() {
    adp_err('');
    try { adp_man = (await adp_get('manual-jev')).rows || []; } catch (e) { adp_man = []; adp_err(e.message); }
    adp_drawMan();
}
function adp_manList() {
    const q = adp_$('adp-m-q').value.trim().toLowerCase(), p = adp_$('adp-m-prompt').value;
    return adp_man.filter(r => r.jev_prompt_type === p).filter(r => !q || [r.property_no, r.description, r.end_user, r.category].join(' ').toLowerCase().includes(q));
}
/* the columns saved by each prompt:
   Prompt 1: Description, End-User, Acq. Date, Property Number, Book Value, Type of Disposal, Total Carrying Value, Total Selling Price
   Prompt 2: Description, End-User, Acq. Date, Property Number, Acq. Cost, Monthly Depr'n., Depreciation Expense (prior year's), Book Value, Type of Disposal, Appraised Value / Gain on Sale */
function adp_manCols(p) {
    const c = {
        desc: ['Description', r => adp_dash(r.description), '', 'adp-mw-280'],
        user: ['End-User', r => adp_dash(r.end_user), '', 'adp-mw-180'],
        date: ['Acq. Date', r => adp_date(r.date_acquired), '', 'adp-mw-110'],
        prop: ['Property Number', r => `<span class="u-font-mono u-text-sm">${adp_dash(r.property_no)}</span>`, '', 'adp-mw-150'],
        cost: ['Acq. Cost', r => adp_money(r.acquisition_cost), 'u-text-right u-nowrap', 'adp-mw-120', 'acquisition_cost'],
        mon:  ["Monthly Depr'n.", r => adp_money(r.monthly_depreciation), 'u-text-right u-nowrap', 'adp-mw-110', 'monthly_depreciation'],
        prior: ["Depreciation Expense (prior year's)", r => adp_money(r.prior_year_depreciation), 'u-text-right u-nowrap', 'adp-mw-150', 'prior_year_depreciation'],
        book: ['Book Value', r => adp_money(r.book_value), 'u-text-right u-nowrap', 'adp-mw-120', 'book_value'],
        type: ['Type of Disposal', r => adp_badge(r.serv, r.status), '', 'adp-mw-150'],
        carry: ['Total Carrying Value', r => r.total_carrying_amount === null ? '—' : adp_money(r.total_carrying_amount), 'u-text-right u-nowrap', 'adp-mw-130', 'total_carrying_amount'],
        sell: ['Total Selling Price', r => r.total_selling_price === null ? '—' : adp_money(r.total_selling_price), 'u-text-right u-nowrap', 'adp-mw-130', 'total_selling_price'],
        gain: ['Appraised Value / Gain on Sale', r => r.gain_on_sale === null ? '—' : adp_money(r.gain_on_sale), 'u-text-right u-nowrap', 'adp-mw-150', 'gain_on_sale'],
    };
    const keys = p === '2' ? ['desc', 'user', 'date', 'prop', 'cost', 'mon', 'prior', 'book', 'type', 'gain'] : ['desc', 'user', 'date', 'prop', 'book', 'type', 'carry', 'sell'];
    return keys.map(k => c[k]);
}
function adp_drawMan() {
    const p = adp_$('adp-m-prompt').value, cols = adp_manCols(p), list = adp_manList(), n = cols.length + 1;
    adp_$('adp-m-thead').innerHTML = '<tr>' + cols.map(c => `<th class="${(c[2] ? 'u-nowrap ' : '') + c[3]}">${adp_esc(c[0])}</th>`).join('') + '<th class="adp-w-90">Action</th></tr>';
    let html = '', cat = null;
    list.forEach(r => {
        if (r.gl_code !== cat) { cat = r.gl_code; html += `<tr class="adp-cat"><td class="u-font-bold" colspan="${n}">${adp_esc(r.gl_code + ' - ' + r.category)}</td></tr>`; }
        html += '<tr>' + cols.map(c => `<td class="${c[2] || 'u-whitespace-normal u-break-words'}">${c[1](r)}</td>`).join('') +
            `<td class="u-nowrap"><button type="button" class="nha-btn nha-btn-secondary u-text-sm u-py-4 u-px-10" onclick="adp_edOpen(${r.entry_id})">Edit</button></td></tr>`;
    });
    adp_$('adp-m-tbody').innerHTML = html || `<tr><td colspan="${n}"><div class="nha-empty nha-empty-sm"><span class="nha-empty-title">${adp_man.some(r => r.jev_prompt_type === p) ? 'No entry matches the search.' : 'No Prompt ' + p + ' entry waiting for a JEV. Click Add to add items from the Property Records.'}</span></div></td></tr>`;
    adp_$('adp-m-tfoot').innerHTML = list.length ? '<tr>' + cols.map((c, i) => c[4] ? `<td class="amt">${adp_money(list.reduce((a, r) => a + Number(r[c[4]] || 0), 0))}</td>` : (i === 0 ? `<td>TOTAL (${list.length})</td>` : '<td></td>')).join('') + '<td></td></tr>' : '';
    adp_selSync();
}
/* Create JEV takes ALL the entries listed (the prompt chosen, and the search) — no ticking */
function adp_selSync() { adp_$('adp-m-create').disabled = adp_manList().length === 0; }

/* ───────── CREATE JEV: editable pro-forma ───────── */
async function adp_jvOpen() {
    window.PagePreloader?.show();
    try {
        adp_pf = await adp_get('proforma?ids=' + adp_manList().map(r => r.entry_id).join(','));
        adp_jrows = adp_pf.lines.map(l => ({ code: l.account_code, debit: Number(l.debit) || 0, credit: Number(l.credit) || 0 }));
        adp_jvRender();
        adp_$('adp-jv-overlay').classList.add('open');
    } catch (e) { adp_toast(e.message, 'error'); } finally { window.PagePreloader?.hide(); }
}
/* the window: the report of the entries on the left (the columns of the prompt, zoomable), the given pro-forma on the right */
function adp_jvShell(items, prompt, right, noTitle) {
    const rep0 = adp_report(items, prompt, '', true, noTitle);
    const screenCss = '@media screen{body{font-size:10px!important}.frp-tbl,.frp-title div,.rpt-sig-tbl td,.rpt-sig-tbl input.rpt-sig-input{font-size:10px!important}.frp-wrap{padding:12px!important}}';
    const srcdoc = '<!DOCTYPE html><html><head><meta charset="utf-8"><style>' + rep0.css + screenCss + '</style></head><body>' + rep0.html + '</body></html>';
    adp_$('adp-jv-body').innerHTML = `<div class="nha-split">
        <div class="nha-split-panel"><div class="u-flex u-items-center u-justify-between u-gap-8 u-mb-10"><div class="u-text-xs u-font-bold u-uppercase u-tracking-wide u-text-muted">Preview Report — Prompt ${prompt}</div>
            <div class="nha-zoom"><button type="button" id="adp-zoom-out" title="Zoom out">&minus;</button><button type="button" class="nha-zoom-val" id="adp-zoom-val" title="Reset to 100%">100%</button><button type="button" id="adp-zoom-in" title="Zoom in">+</button></div></div>
            <iframe id="adp-sch" class="adp-sch" title="Preview Report"></iframe>
            <div class="u-mt-8 u-text-xs u-text-muted">The entries of this Journal Entry Voucher.</div></div>
        <div class="nha-split-panel"><div class="u-text-xs u-font-bold u-uppercase u-tracking-wide u-text-muted u-mb-10">Pro-forma JEV</div>${right}</div></div>`;
    const fr = adp_$('adp-sch');
    let zoom = 100;
    const apply = () => { adp_$('adp-zoom-val').textContent = zoom + '%'; try { fr.contentDocument.body.style.zoom = zoom / 100; } catch (e) { /* not ready */ } };
    fr.addEventListener('load', () => {
        apply();
        fr.contentDocument.addEventListener('wheel', e => { if (!e.ctrlKey) return; e.preventDefault(); zoom = Math.min(250, Math.max(40, zoom + (e.deltaY < 0 ? 10 : -10))); apply(); }, { passive: false });
    });
    fr.srcdoc = srcdoc;
    adp_$('adp-zoom-out').addEventListener('click', () => { zoom = Math.max(40, zoom - 10); apply(); });
    adp_$('adp-zoom-in').addEventListener('click', () => { zoom = Math.min(250, zoom + 10); apply(); });
    adp_$('adp-zoom-val').addEventListener('click', () => { zoom = 100; apply(); });
}
function adp_jvRender() {
    const d = adp_pf;
    const right = `
        <div class="nha-filter-group u-mb-12"><label class="nha-filter-label">Book <span class="nha-req">*</span></label>
            <select id="adp-jv-book" class="nha-filter-select"><option value="">Select the book</option>${d.books.map(b => `<option value="${adp_esc(b.value)}"${b.label === 'Main Office' ? ' selected' : ''}>${adp_esc(b.label)}</option>`).join('')}</select></div>
        <div class="nha-filter-group u-mb-12"><label class="nha-filter-label">Particulars <span class="u-font-normal">(optional)</span></label>
            <textarea id="adp-jv-part" class="nha-filter-input adp-ta u-py-8 u-px-10" rows="2">${adp_esc(d.particulars)}</textarea></div>
        <div class="adp-rows u-text-base">
            <div class="adp-r h u-grid u-items-center u-gap-10 u-py-8 u-px-12 u-text-xs u-font-bold u-uppercase u-tracking-wide"><div>Account Code - Account Name</div><div class="u-text-center">Debit (₱)</div><div class="u-text-center">Credit (₱)</div><div></div></div>
            <div id="adp-jv-rows"></div>
            <div class="adp-r t u-grid u-items-center u-gap-10 u-py-8 u-px-12 u-font-bold"><div class="u-text-right">TOTAL</div><div class="u-text-right u-nowrap">₱ <b id="adp-jv-td">0.00</b></div><div class="u-text-right u-nowrap">₱ <b id="adp-jv-tc">0.00</b></div><div></div></div>
        </div>
        <div class="u-flex u-justify-between u-items-center u-mt-8"><button type="button" class="nha-btn nha-btn-secondary u-text-sm" id="adp-jv-add">+ Add row</button><span class="u-text-sm u-font-semibold" id="adp-jv-bal"></span></div>
        <div class="adp-msg u-mt-8 u-text-sm u-font-semibold" id="adp-jv-msg"></div>
        <div class="u-flex u-justify-end u-gap-8 u-mt-14"><button type="button" class="nha-btn nha-btn-secondary u-text-sm" id="adp-jv-print">Print JEV</button><button type="button" class="nha-btn nha-btn-primary u-text-sm" id="adp-jv-save">Submit</button></div>`;
    adp_jvShell(d.items, d.prompt, right);
    adp_jvRows();
    adp_$('adp-jv-add').addEventListener('click', () => { adp_jrows.push({ code: '', debit: 0, credit: 0 }); adp_jvRows(); });
    adp_$('adp-jv-save').addEventListener('click', adp_jvSave);
    adp_$('adp-jv-print').addEventListener('click', adp_jvPrint);
}
function adp_jvRows() {
    adp_$('adp-jv-rows').innerHTML = adp_jrows.map((r, i) => `<div class="adp-r u-grid u-items-center u-gap-10 u-py-8 u-px-12" data-i="${i}">
        <div><input type="text" class="adp-in u-text-base u-py-6 u-px-10 adp-jv-acct" placeholder="Search an account…"></div>
        <div><input type="text" inputmode="decimal" class="adp-in u-text-base u-text-right u-py-6 u-px-10 adp-jv-d" value="${r.debit ? adp_fmt(r.debit) : ''}" placeholder="0.00"></div>
        <div><input type="text" inputmode="decimal" class="adp-in u-text-base u-text-right u-py-6 u-px-10 adp-jv-c" value="${r.credit ? adp_fmt(r.credit) : ''}" placeholder="0.00"></div>
        <div><button type="button" class="adp-x u-text-xl u-leading-none" title="Remove row">&times;</button></div></div>`).join('');
    document.querySelectorAll('.nha-ss-dropdown[data-own="adp"]').forEach(x => x.remove());
    const before = new Set(document.querySelectorAll('.nha-ss-dropdown'));
    const opts = adp_pf.accounts.map(a => ({ value: a.code, label: a.title }));
    document.querySelectorAll('#adp-jv-rows .adp-r').forEach(row => {
        const i = Number(row.dataset.i), inp = row.querySelector('.adp-jv-acct'), d = row.querySelector('.adp-jv-d'), c = row.querySelector('.adp-jv-c');
        const show = () => { const a = opts.find(x => x.value === adp_jrows[i].code); inp.value = a ? a.value + ' - ' + a.label : ''; };
        nhaSearchableSelect(inp, opts, o => { if (o) adp_jrows[i].code = o.value; show(); });
        inp.addEventListener('focus', () => { inp.value = ''; inp.dispatchEvent(new Event('input')); });
        inp.addEventListener('blur', show);
        show();
        d.addEventListener('input', () => { d.value = d.value.replace(/[^0-9.,]/g, ''); adp_jrows[i].debit = adp_num(d.value); if (d.value) { c.value = ''; adp_jrows[i].credit = 0; } adp_jvTotals(); });
        c.addEventListener('input', () => { c.value = c.value.replace(/[^0-9.,]/g, ''); adp_jrows[i].credit = adp_num(c.value); if (c.value) { d.value = ''; adp_jrows[i].debit = 0; } adp_jvTotals(); });
        d.addEventListener('blur', () => { if (d.value) d.value = adp_fmt(adp_num(d.value)); });
        c.addEventListener('blur', () => { if (c.value) c.value = adp_fmt(adp_num(c.value)); });
        row.querySelector('.adp-x').addEventListener('click', () => { adp_jrows.splice(i, 1); adp_jvRows(); });
    });
    document.querySelectorAll('.nha-ss-dropdown').forEach(x => { if (!before.has(x)) x.dataset.own = 'adp'; });
    adp_jvTotals();
}
function adp_jvTotals() {
    const dr = Math.round(adp_jrows.reduce((a, r) => a + r.debit, 0) * 100), cr = Math.round(adp_jrows.reduce((a, r) => a + r.credit, 0) * 100);
    adp_$('adp-jv-td').textContent = adp_fmt(dr / 100); adp_$('adp-jv-tc').textContent = adp_fmt(cr / 100);
    const m = adp_$('adp-jv-bal');
    m.textContent = dr === cr ? (dr > 0 ? 'Balanced' : '') : 'Out of balance by ₱' + adp_fmt(Math.abs(dr - cr) / 100) + ' (' + (dr > cr ? 'Debit' : 'Credit') + ' is higher)';
    m.classList.toggle('adp-ok-text', dr === cr); m.classList.toggle('adp-err-text', dr !== cr);
    return dr === cr && dr > 0;
}
/* Print JEV: the JEV as it is in the window (book, particulars, entries) → POST /print/jev (HTML preview, then PDF) */
let adp_pvPayload = null;
const adp_pvUrl = () => ADP_API.replace(/\/asset-disposal$/, '') + '/print/jev';
async function adp_jvPrint() {
    if (!adp_pf) return;
    const ac = Object.fromEntries(adp_pf.accounts.map(a => [a.code, a.title]));
    const lines = adp_jrows.filter(r => r.code || r.debit || r.credit).map(r => ({ account_code: r.code, account_title: ac[r.code] || r.code, debit: r.debit || 0, credit: r.credit || 0 }));
    if (!lines.length) { adp_toast('There are no entries to print.', 'warning'); return; }
    const b = adp_$('adp-jv-book');
    adp_pvOpen({ office: b.value ? b.options[b.selectedIndex].text : '', jev_date: new Date().toISOString().slice(0, 10), particulars: adp_$('adp-jv-part').value.trim(), lines });
}
async function adp_pvOpen(payload) {
    adp_pvPayload = payload;
    adp_$('adp-pv-overlay').classList.add('open');
    adp_$('adp-pv-frame').hidden = true;
    adp_$('adp-pv-msg').hidden = false; adp_$('adp-pv-msg').textContent = 'Loading preview…';
    adp_$('adp-pv-pdf').disabled = true;
    try {
        const res = await fetch(adp_pvUrl(), { method: 'POST', credentials: 'same-origin', headers: adp_headers({ 'Content-Type': 'application/json' }), body: JSON.stringify({ ...adp_pvPayload, format: 'html' }) });
        const json = await res.json();
        if (!json.success) throw new Error(json.message || 'The preview could not be loaded.');
        const fr = adp_$('adp-pv-frame');
        fr.srcdoc = json.html; fr.hidden = false; adp_$('adp-pv-msg').hidden = true;
        adp_$('adp-pv-pdf').disabled = false;
    } catch (e) { adp_$('adp-pv-msg').textContent = e.message; }
}
async function adp_pvPdf() {
    const btn = adp_$('adp-pv-pdf'), label = btn.textContent;
    btn.disabled = true; btn.textContent = 'Generating…';
    try {
        const res = await fetch(adp_pvUrl(), { method: 'POST', credentials: 'same-origin', headers: adp_headers({ 'Content-Type': 'application/json' }), body: JSON.stringify({ ...adp_pvPayload, format: 'pdf' }) });
        const json = await res.json();
        if (!json.success) throw new Error(json.message || 'The PDF could not be generated.');
        const bin = atob(json.data), bytes = new Uint8Array(bin.length);
        for (let i = 0; i < bin.length; i++) bytes[i] = bin.charCodeAt(i);
        const a = document.createElement('a');
        a.href = URL.createObjectURL(new Blob([bytes], { type: json.mime })); a.download = json.filename;
        document.body.appendChild(a); a.click(); a.remove();
        setTimeout(() => URL.revokeObjectURL(a.href), 1000);
    } catch (e) { adp_toast(e.message, 'error'); } finally { btn.disabled = false; btn.textContent = label; }
}
async function adp_jvSave() {
    if (!adp_pf) return;
    const rows = adp_jrows.filter(r => r.code || r.debit || r.credit);
    adp_$('adp-jv-msg').textContent = '';
    if (!adp_$('adp-jv-book').value) { adp_$('adp-jv-msg').textContent = 'Select the Book of Accounts.'; adp_$('adp-jv-msg').classList.add('adp-err-text'); return; }
    if (rows.some(r => !r.code)) { adp_$('adp-jv-msg').textContent = 'Choose an account for every row.'; adp_$('adp-jv-msg').classList.add('adp-err-text'); return; }
    if (!adp_jvTotals()) { adp_toast('The entries must have an amount and Debit and Credit must be equal.', 'warning'); return; }
    const confirmText = 'It is submitted for approval right away (Section Chief review). The entries move to Disposal Entries.';
    if (window.Swal) {
        const ok = await window.Swal.fire({ icon: 'question', title: 'Submit this Journal Entry Voucher?', text: confirmText, showCancelButton: true,
            confirmButtonText: 'Submit', cancelButtonText: 'Cancel', confirmButtonColor: '#0f2045' });
        if (!ok.isConfirmed) return;
    } else if (!confirm('Submit this Journal Entry Voucher? ' + confirmText)) return;
    const btn = adp_$('adp-jv-save'); btn.disabled = true;
    window.PagePreloader?.show();
    try {
        const j = await adp_post('jev-submit', { ids: adp_pf.items.map(r => r.entry_id), book_id: adp_$('adp-jv-book').value, particulars: adp_$('adp-jv-part').value.trim(),
            entries: rows.map(r => ({ account_code: r.code, debit: r.debit, credit: r.credit })) });
        if (!j.success) { adp_$('adp-jv-msg').textContent = (j.errors && j.errors.length ? j.errors.join(' ') : j.message) || 'Failed to create the JEV.'; adp_$('adp-jv-msg').classList.add('adp-err-text'); return; }
        adp_$('adp-jv-overlay').classList.remove('open');
        adp_toast(j.message, 'success');
        adp_loadMan(); adp_counts();
    } catch (e) { adp_toast(e.message, 'error'); } finally { btn.disabled = false; window.PagePreloader?.hide(); }
}

/* ───────── REPORT: Preview (print for signature) — the columns of each prompt, one block per category ───────── */
const ADP_ME = <?php echo json_encode($_adp_me, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?>;
/* Signatories: asked first (Prepared by = the signed-in user: name + position); optional */
let adp_sig = null, adp_sigNext = null;
function adp_sigAsk(next) {
    const d = adp_sig || [{ n: ADP_ME.name, p: ADP_ME.position }, { n: '', p: 'Chief Corporate Accountant A' }, { n: '', p: 'Division Manager, BAPD' }];
    d.forEach((x, i) => { adp_$('adp-sig-n' + i).value = x.n; adp_$('adp-sig-p' + i).value = x.p; });
    adp_sigNext = next;
    adp_$('adp-sig-overlay').classList.add('open');
}
function adp_sigOk() {
    adp_sig = [0, 1, 2].map(i => ({ n: adp_$('adp-sig-n' + i).value.trim(), p: adp_$('adp-sig-p' + i).value.trim() }));   // a report opens without the names too
    adp_$('adp-sig-overlay').classList.remove('open');
    const fn = adp_sigNext; adp_sigNext = null;
    if (fn) fn();
}
const adp_title = s => String(s || '').toLowerCase().replace(/\b\p{L}/gu, c => c.toUpperCase());
function adp_rdate(v) {
    const raw = String(v || '').split('T')[0];
    return raw ? new Date(raw + 'T00:00:00').toLocaleDateString('en-US', { month: 'short', day: 'numeric', year: 'numeric' }) : '—';
}
/* items = the entries (all of one prompt) */
function adp_report(items, prompt, jevNo, asText, noTitle) {
    if (!items.length) { adp_toast('No entries to preview.', 'warning'); return; }
    const p2 = prompt === '2', e = adp_esc, m = v => v === null || v === undefined ? '—' : adp_fmt(v), cols = p2 ? 10 : 8;
    const by = {};
    items.forEach(r => { (by[r.gl_code] = by[r.gl_code] || { gl: r.gl_code, category: r.category, items: [] }).items.push(r); });
    const groups = Object.values(by).sort((a, b) => a.gl.localeCompare(b.gl));
    const sum = (list, k) => list.reduce((a, r) => a + Number(r[k] || 0), 0);
    const td = (v, cls) => `<td${cls ? ' class="' + cls + '"' : ''}>${v}</td>`;
    const body = groups.map(g => {
        // Prompt 1: the fixed "1-99-99-990 - Other Assets - {Category}" header; Prompt 2: the category's own account
        const head = `<tr class="frp-rc-row"><td colspan="${cols}">${p2 ? e(g.gl + ' - ' + adp_title(g.category)) : '1-99-99-990 - Other Assets - ' + e(adp_title(g.category))}</td></tr>`;
        const sellSum = sum(g.items, 'total_selling_price');
        const rows = g.items.map((r, i) => {
            const lead = td(e(r.description || '—'), 'frp-desc') + td(e(r.end_user || '—')) + td(adp_rdate(r.date_acquired), 'frp-c') + td(e(r.property_no || '—'), 'frp-c');
            if (p2) return '<tr>' + lead + td(m(r.acquisition_cost), 'frp-amt') + td(m(r.monthly_depreciation), 'frp-amt') + td(m(r.prior_year_depreciation), 'frp-amt') + td(m(r.book_value), 'frp-amt') + td(e(r.status), 'frp-c') + td(m(r.gain_on_sale), 'frp-amt') + '</tr>';
            // Total Selling Price: ONE summed value for the whole category, a cell spanning its rows
            return '<tr>' + lead + td(m(r.book_value), 'frp-amt') + td(e(r.status), 'frp-c') + td(m(r.total_carrying_amount), 'frp-amt')
                + (i === 0 ? `<td class="frp-amt" style="font-weight:700;vertical-align:middle;" rowspan="${g.items.length}">${m(sellSum)}</td>` : '') + '</tr>';
        }).join('');
        return head + rows;
    }).join('');
    const thead = p2
        ? '<tr><th>DESCRIPTION</th><th>END-USER</th><th>ACQ. DATE</th><th>PROPERTY<br>NUMBER</th><th>ACQ. COST</th><th>MONTHLY<br>DEPR\'N.</th><th>Depreciation<br>Expense<br>(prior year\'s)</th><th>Book Value</th><th>Type of Disposal</th><th>Appraised Value/<br>Gain on Sale</th></tr>'
        : '<tr><th>DESCRIPTION</th><th>END-USER</th><th>ACQ. DATE</th><th>PROPERTY<br>NUMBER</th><th>Book Value</th><th>Type of Disposal</th><th>Total Carrying<br>Value</th><th>TOTAL<br>SELLING<br>PRICE</th></tr>';
    const blank = n => '<td></td>'.repeat(n);
    const tfoot = '<tr class="frp-spacer-row"><td colspan="' + cols + '">&nbsp;</td></tr><tr class="frp-total-row"><td style="text-align:center;">GRAND TOTAL</td>' + (p2
        ? blank(3) + td(m(sum(items, 'acquisition_cost')), 'frp-amt') + td(m(sum(items, 'monthly_depreciation')), 'frp-amt') + td(m(sum(items, 'prior_year_depreciation')), 'frp-amt') + td(m(sum(items, 'book_value')), 'frp-amt') + blank(1) + td(m(sum(items, 'gain_on_sale')), 'frp-amt')
        : blank(3) + td(m(sum(items, 'book_value')), 'frp-amt') + blank(1) + td(m(sum(items, 'total_carrying_amount')), 'frp-amt') + td(m(sum(items, 'total_selling_price')), 'frp-amt')) + '</tr>';
    const sg = adp_sig || [{ n: ADP_ME.name, p: ADP_ME.position }, { n: '', p: 'Chief Corporate Accountant A' }, { n: '', p: 'Division Manager, BAPD' }];
    const sigRow = (cls, ph, k) => '<tr>' + sg.map(x => '<td><input type="text" class="rpt-sig-input ' + cls + '" readonly tabindex="-1" value="' + e(x[k]) + '"></td>').join('') + '</tr>';
    const sig = '<table class="rpt-sig-tbl"><tr><td>PREPARED BY:</td><td>REVIEWED BY:</td><td>CERTIFIED CORRECT:</td></tr><tr class="rpt-sig-sign-row"><td>&nbsp;</td><td>&nbsp;</td><td>&nbsp;</td></tr>' + sigRow('rpt-sig-name', 'Name', 'n') + sigRow('rpt-sig-title', 'Position/Title', 'p') + '</table>';
    const asOf = new Date().toLocaleDateString('en-US', { month: 'long', day: 'numeric', year: 'numeric' }).toUpperCase();
    const title = noTitle ? '' : `<div class="frp-title"><div>National Housing Authority</div><div>DISPOSAL / TRANSFER ENTRIES — PROMPT ${p2 ? '2 (JEV 2 - Sale Finalization &amp; Gain/Loss)' : '1 (JEV 1 - Reclassification &amp; Lot Allocation)'}</div>${jevNo ? '<div>JEV ' + e(jevNo) + '</div>' : ''}<div>AS OF ${e(asOf)}</div></div>`;
    const html = `<div class="frp-wrap">${title}
        <table class="frp-tbl frp-boxed"><thead>${thead}</thead><tbody>${body}</tbody><tfoot>${tfoot}</tfoot></table>${asText ? "" : sig}</div>`;
    const css = 'html,body{margin:0;padding:0;background:#fff}.frp-print-toolbar{position:sticky;top:0;z-index:100;background:#0d47a1;color:#fff;padding:10px 14px;display:flex;align-items:center;gap:12px;box-shadow:0 2px 4px rgba(0,0,0,.15);font-family:Arial,Helvetica,sans-serif}'
        + '.frp-print-hint{flex:1;font-size:.82rem;opacity:.9}.frp-print-btn{padding:6px 16px;border:1px solid #fff;background:#fff;color:#0d47a1;font-weight:600;border-radius:4px;cursor:pointer;font-size:.85rem}.frp-print-btn:hover{background:#ffca28;border-color:#ffca28}.frp-print-btn.secondary{background:transparent;color:#fff}'
        + '@media print{.no-print{display:none!important}}@page{margin:0;size:landscape}body{font-family:Arial,Helvetica,sans-serif;font-size:7pt;color:#000}*{box-sizing:border-box}.frp-wrap{width:100%;padding:10mm 12mm}.frp-title{text-align:center;margin-bottom:10px}.frp-title div{font-weight:700;font-size:7pt}'
        + '.frp-tbl{width:100%;border-collapse:collapse;font-size:7pt}.frp-tbl th,.frp-tbl td{padding:3px 6px;vertical-align:middle}.frp-tbl thead th{font-weight:700;text-align:center}.frp-amt{text-align:right}.frp-c{text-align:center}.frp-desc{text-align:left;max-width:220px;white-space:normal;word-break:break-word}'
        + '.frp-boxed th,.frp-boxed td{border:1px solid #000}.frp-rc-row td{font-weight:700;text-align:left;background:#f1f5f9}.frp-spacer-row td{border:none!important}.frp-total-row td{font-weight:700;border-top:1px solid #000!important;border-bottom:3px double #000!important;border-left:none!important;border-right:none!important}'
        + '.rpt-sig-tbl{width:100%;border-collapse:collapse;margin-top:24px;table-layout:fixed}.rpt-sig-tbl td{padding:3px 6px;font-size:7pt;vertical-align:top;text-align:center}.rpt-sig-tbl tr:first-child td{font-weight:700;padding-top:20px}.rpt-sig-tbl tr.rpt-sig-sign-row td{height:30px;vertical-align:bottom}'
        + '.rpt-sig-tbl input.rpt-sig-input{width:100%;padding:2px 4px;text-align:center;border:none;border-radius:3px;background:transparent;font-family:inherit;font-size:7pt;color:#000}.rpt-sig-tbl input.rpt-sig-input.rpt-sig-name{font-weight:700;text-transform:uppercase}'
        + '@media print{.rpt-sig-tbl input.rpt-sig-input{border:none!important;background:transparent!important;padding:0!important}body,.frp-title div,.frp-tbl,.rpt-sig-tbl td,.rpt-sig-tbl input.rpt-sig-input{font-size:5pt!important}}';
    if (asText) return { css, html };
    const win = window.open('', '_blank', 'width=1200,height=800,menubar=yes,toolbar=no,scrollbars=yes');
    if (!win) { adp_toast('Pop-up blocked. Allow pop-ups for this site and try again.', 'warning'); return; }
    const doc = win.document;
    doc.open();
    doc.write('<!DOCTYPE html><html><head><meta charset="utf-8"><title>Disposal / Transfer Entries — Print for Signature</title><style>' + css + '</style></head><body><div class="frp-print-toolbar no-print"><span class="frp-print-hint"><i>The signatories are the ones entered before the report opened. Click Print (a blank name is left for the signatory to hand-write).</i></span><button type="button" class="frp-print-btn" onclick="window.print()">Print</button><button type="button" class="frp-print-btn secondary" onclick="window.close()">Close</button></div>' + html + '</body></html>');
    doc.close();
}
function adp_manPreview() { if (!adp_manList().length) { adp_toast('No entries to preview.', 'warning'); return; } adp_sigAsk(() => adp_report(adp_manList(), adp_$('adp-m-prompt').value, '')); }
function adp_hisPreview(jevId) {
    const j = adp_his.find(x => x.jev_id === jevId);
    if (j) adp_sigAsk(() => adp_report(j.items, j.items[0] ? j.items[0].jev_prompt_type : '1', j.jev_no, false, true));
}

/* ───────── DISPOSED ASSETS: the dropped items whose disposal JEV is posted (they no longer show in Property Records); breakdown by category + the list ───────── */
const adp_longDate = v => { const raw = String(v || '').slice(0, 10); const d = raw ? new Date(raw + 'T00:00:00') : null; return d && !isNaN(d) ? d.toLocaleDateString('en-US', { month: 'long', day: '2-digit', year: 'numeric' }) : '—'; };   // December 01, 1995
const ADP_CAT_COLORS = ['#0035A9', '#0E9F6E', '#7C3AED', '#D97706', '#DC2626', '#0891B2', '#DB2777', '#4F46E5', '#65A30D', '#EA580C'];
let adp_dRows = [], adp_dCats = [], adp_dView = [], adp_dPage = 1;
const adp_dFlt = { cat: '', type: '', year: '', q: '' };
async function adp_loadDsp() {
    adp_err('');
    window.PagePreloader?.show();
    try { const d = await adp_get('disposed'); adp_dRows = d.rows || []; adp_dCats = d.categories || []; } catch (e) { adp_dRows = []; adp_dCats = []; adp_err(e.message); } finally { window.PagePreloader?.hide(); }
    const years = [...new Set(adp_dRows.map(r => String(r.jev_date || '').slice(0, 4)).filter(Boolean))].sort().reverse();
    nhaSearchableSelect(adp_$('adp-d-year'), years.map(y => ({ value: y, label: y })));   // the options of the Year search
    if (!years.includes(adp_dFlt.year)) { adp_dFlt.year = ''; adp_$('adp-d-year').value = ''; }
    adp_dCatsDraw(); adp_dFilter();
}
function adp_dCatsDraw() {
    adp_$('adp-d-cats').innerHTML = adp_dCats.map((c, i) => {
        const col = ADP_CAT_COLORS[i % ADP_CAT_COLORS.length], on = adp_dFlt.cat === c.gl;
        return `<div class="nha-cat-card nha-sc-plain" onclick="adp_dPickCat('${adp_esc(c.gl)}')" title="Click to filter the list by this category" style="${on ? 'background:color-mix(in srgb, ' + col + ' 12%, #fff);border-color:' + col + ';' : ''}">
            <div class="nha-cat-card-name">${adp_esc(c.name).toUpperCase()}</div>
            <div class="nha-cat-card-val">${adp_money(c.cost)}</div>
            <div class="nha-cat-card-sub nha-cat-card-sub-row"><span>Accum: ${adp_money(c.accum)}</span>
                <span class="nha-bdg nha-bdg-blue">${c.count} asset${c.count === 1 ? '' : 's'}</span></div></div>`;
    }).join('');
}
function adp_dPickCat(gl) { adp_dFlt.cat = adp_dFlt.cat === gl ? '' : gl; adp_dCatsDraw(); adp_dFilter(); }
function adp_dFilter() {
    const q = adp_dFlt.q.trim().toLowerCase();
    adp_dView = adp_dRows.filter(r => (!adp_dFlt.cat || r.gl_code === adp_dFlt.cat) && (!adp_dFlt.type || r.serv === adp_dFlt.type) && (!adp_dFlt.year || String(r.jev_date || '').slice(0, 4) === adp_dFlt.year) &&
        (!q || [r.property_no, r.description, r.end_user, r.jev_no, r.category].join(' ').toLowerCase().includes(q)));
    adp_dPage = 1; adp_dDraw();
}
function adp_dDraw() {
    const from = (adp_dPage - 1) * ADP_PAGE_SIZE, page = adp_dView.slice(from, from + ADP_PAGE_SIZE);
    adp_$('adp-d-tbody').innerHTML = page.length ? page.map(r => `<tr>
        <td class="u-whitespace-normal u-break-words">${adp_dash(r.description)}</td><td class="u-nowrap">${adp_longDate(r.date_acquired)}</td>
        <td class="u-text-right u-nowrap">${adp_money(r.acquisition_cost)}</td><td class="u-text-right u-nowrap">${adp_money(r.accumulated_depreciation)}</td><td class="u-text-right u-nowrap">${adp_money(r.book_value)}</td>
        <td><span class="u-font-mono u-text-sm">${adp_dash(r.jev_no)}</span></td><td>${adp_dash(r.end_user)}</td></tr>`).join('')
        : `<tr><td colspan="7"><div class="nha-empty nha-empty-sm"><span class="nha-empty-title">${adp_dRows.length ? 'No disposed asset matches the filters.' : 'No disposed asset yet. An asset appears here once its disposal JEV is posted.'}</span></div></td></tr>`;
    const total = adp_dView.length, last = Math.max(1, Math.ceil(total / ADP_PAGE_SIZE));
    adp_$('adp-d-from').textContent = total ? from + 1 : 0;
    adp_$('adp-d-to').textContent = Math.min(adp_dPage * ADP_PAGE_SIZE, total);
    adp_$('adp-d-total').textContent = total;
    const box = adp_$('adp-d-pagination');
    if (last <= 1) { box.innerHTML = ''; return; }
    let btns = '';
    for (let i = Math.max(1, adp_dPage - 2); i <= Math.min(last, adp_dPage + 2); i++) btns += `<button class="nha-pag-btn${i === adp_dPage ? ' active' : ''}" onclick="adp_dGo(${i})">${i}</button>`;
    box.innerHTML = `<button class="nha-pag-btn${adp_dPage === 1 ? ' disabled' : ''}" onclick="adp_dGo(${adp_dPage - 1})">‹</button>${btns}<button class="nha-pag-btn${adp_dPage === last ? ' disabled' : ''}" onclick="adp_dGo(${adp_dPage + 1})">›</button>`;
}
function adp_dGo(p) {
    const last = Math.max(1, Math.ceil(adp_dView.length / ADP_PAGE_SIZE));
    if (p < 1 || p > last) return;
    adp_dPage = p; adp_dDraw();
}

/* Pending Entries: Status of the Item and Category — searchable lists (type to search, click a match; clear the text for All) */
function adp_fBindFilters() {
    const ci = adp_$('adp-f-cat');
    nhaSearchableSelect(ci, [], o => { adp_flt.cat = o ? o.value : ''; ci.value = o ? o.label : ''; adp_filter(); });
    ci.addEventListener('input', () => { if (ci.value.trim() === '' && adp_flt.cat) { adp_flt.cat = ''; adp_filter(); } });
}

/* Type of Disposal and Year: searchable lists (type to search, click a match; clear the text for All) */
const ADP_TYPES = [['5', 'Dropped: Disposed'], ['6', 'Dropped: Destroyed'], ['7', 'Dropped: Donation'], ['8', 'Dropped: Transfer']];
function adp_dBindFilters() {
    const ti = adp_$('adp-d-type'), yi = adp_$('adp-d-year');
    const before = new Set(document.querySelectorAll('.nha-ss-dropdown'));
    nhaSearchableSelect(ti, ADP_TYPES.map(t => ({ value: t[1], label: t[1] })), o => { adp_dFlt.type = o ? (ADP_TYPES.find(t => t[1] === o.value) || [''])[0] : ''; adp_dFilter(); });
    nhaSearchableSelect(yi, [], o => { adp_dFlt.year = o ? o.value : ''; adp_dFilter(); });
    document.querySelectorAll('.nha-ss-dropdown').forEach(x => { if (!before.has(x)) x.classList.add('adp-ss-nocode'); });
    ti.addEventListener('input', () => { if (ti.value.trim() === '' && adp_dFlt.type) { adp_dFlt.type = ''; adp_dFilter(); } });
    yi.addEventListener('input', () => { if (yi.value.trim() === '' && adp_dFlt.year) { adp_dFlt.year = ''; adp_dFilter(); } });
}

/* Preview: the report "DROPPED EQUIPMENTS" of ONE category — the user must choose the category first (a category card) —, for the year / type / search filtered.
   Columns: DESCRIPTION · ACCT. CODE · ACQ/ DATE · UNIT COST · ACQ. COST · ACCUM. DEPR'N. · NET BOOK VALUE · REFERENCE (the JEV: JEV#26.02.1279) · END USER.
   The units of the same description, date, unit cost, JEV and end-user are ONE line ("2 units …": unit cost x units = acq. cost). */
function adp_dPreview() {
    if (!adp_dFlt.cat) { adp_toast('Select a category first: click one of the category cards, then Preview.', 'warning'); return; }
    if (!adp_dView.length) { adp_toast('No disposed asset in this category for the filters chosen.', 'warning'); return; }
    adp_sigAsk(adp_dReport);   // the signatories first (Prepared by = the signed-in user)
}
function adp_dReport() {
    const cat = adp_dCats.find(c => c.gl === adp_dFlt.cat);
    const list = [...adp_dView].sort((a, b) => String(b.date_acquired || '').localeCompare(String(a.date_acquired || '')) || String(a.property_no || '').localeCompare(String(b.property_no || '')));   // the newest acquisition first, the oldest last (like the sample)
    const win = window.open('', '_blank', 'width=1200,height=800,menubar=yes,toolbar=no,scrollbars=yes');
    if (!win) { adp_toast('Pop-up blocked. Allow pop-ups for this site and try again.', 'warning'); return; }
    const e = adp_esc, m = v => adp_fmt(v);
    const lines = [];
    list.forEach(r => {
        const k = [r.description, r.date_acquired, r.acquisition_cost, r.jev_no, r.end_user].join('|');
        const g = lines.find(x => x.k === k);
        if (g) { g.qty++; g.cost += r.acquisition_cost; g.accum += r.accumulated_depreciation; g.book += r.book_value; }
        else lines.push({ k, r, qty: 1, unit: r.acquisition_cost, cost: r.acquisition_cost, accum: r.accumulated_depreciation, book: r.book_value });
    });
    const sum = key => lines.reduce((a, l) => a + l[key], 0);
    const years = [...new Set(list.map(r => String(r.jev_date || '').slice(0, 4)).filter(Boolean))].sort();
    const yearLbl = adp_dFlt.year || (years.length > 1 ? years[0] + ' - ' + years[years.length - 1] : (years[0] || ''));
    const ref = n => 'JEV#' + String(n || '').replace(/^JEV-?/i, '').replace(/-/g, '.');   // JEV-26-02-1279 → JEV#26.02.1279
    const sg = adp_sig || [{ n: ADP_ME.name, p: ADP_ME.position }, { n: '', p: 'Chief Corporate Accountant A' }, { n: '', p: 'Division Manager, BAPD' }];
    const sigRow = (cls, ph, k) => '<tr>' + sg.map(x => '<td><input type="text" class="si ' + cls + '" placeholder="' + ph + '" value="' + e(x[k]) + '"></td>').join('') + '</tr>';
    const sig = '<table class="sig"><tr><td>PREPARED BY:</td><td>REVIEWED BY:</td><td>CERTIFIED CORRECT:</td></tr><tr class="sg"><td>&nbsp;</td><td>&nbsp;</td><td>&nbsp;</td></tr>' + sigRow('sn', 'Name', 'n') + sigRow('st', 'Position/Title', 'p') + '</table>';
    const rows = lines.map(l => `<tr><td class="d">${(l.qty > 1 ? l.qty + ' units ' : '') + e(l.r.description)}</td><td class="c">${e(l.r.gl_code)}</td><td class="c">${adp_longDate(l.r.date_acquired)}</td>
        <td class="a">${m(l.unit)}</td><td class="a">${m(l.cost)}</td><td class="a">${m(l.accum)}</td><td class="a">${m(l.book)}</td><td class="c r">${e(ref(l.r.jev_no))}</td><td class="c">${e(l.r.end_user)}</td></tr>`).join('');
    const css = 'html,body{margin:0;padding:0;background:#fff}.tb{position:sticky;top:0;z-index:100;background:#0d47a1;color:#fff;padding:10px 14px;display:flex;align-items:center;gap:12px;box-shadow:0 2px 4px rgba(0,0,0,.15);font-family:Arial,Helvetica,sans-serif}'
        + '.tb .h{flex:1;font-size:.82rem;opacity:.9}.tb button{padding:6px 16px;border:1px solid #fff;background:#fff;color:#0d47a1;font-weight:600;border-radius:4px;cursor:pointer;font-size:.85rem}.tb button.s{background:transparent;color:#fff}'
        + '@media print{.no-print{display:none!important}}@page{margin:8mm;size:landscape}body{font-family:"Times New Roman",Times,serif;font-size:11pt;color:#000}*{box-sizing:border-box}.w{padding:10mm 12mm}'
        + '.t div{font-weight:700;font-size:11pt;line-height:1.35}table{width:100%;border-collapse:collapse;margin-top:6px}table.rp{table-layout:fixed}th,td{border:1px solid #000;padding:3px 6px;vertical-align:middle}th{text-align:center;font-weight:700}td.d{text-align:left;white-space:normal;word-break:break-word;overflow-wrap:anywhere}td.c,td.a{overflow-wrap:anywhere}td.c{text-align:center}td.a{text-align:right;white-space:nowrap}td.r{vertical-align:bottom}tr{page-break-inside:avoid}'
        + 'table.sig{width:100%;border-collapse:collapse;margin-top:26px;table-layout:fixed}table.sig td{border:none;padding:3px 6px;font-size:10pt;vertical-align:top;text-align:center}table.sig tr:first-child td{font-weight:700;padding-top:18px}table.sig tr.sg td{height:30px;vertical-align:bottom}'
        + 'input.si{width:100%;padding:2px 4px;text-align:center;border:none;border-radius:3px;background:transparent;font-family:inherit;font-size:10pt;color:#000}input.si.sn{font-weight:700;text-transform:uppercase}'
        + '@media print{body{font-size:8pt}.t div{font-size:8pt}table.sig td,input.si{font-size:8pt!important}input.si{border:none!important;background:transparent!important;padding:0!important}}';
    const doc = win.document;
    doc.open();
    doc.write('<!DOCTYPE html><html><head><meta charset="utf-8"><title>Dropped Equipments — ' + e(cat ? cat.name : '') + '</title><style>' + css + '</style></head><body><div class="tb no-print"><span class="h"><i>' + lines.length + ' line' + (lines.length === 1 ? '' : 's') + ' · ' + e(cat ? cat.name : '') + '</i></span><button type="button" onclick="window.print()">Print</button><button type="button" class="s" onclick="window.close()">Close</button></div>'
        + '<div class="w"><div class="t"><div>DROPPED EQUIPMENTS</div><div>' + e((cat ? cat.name : '').toUpperCase()) + '</div><div>' + e(adp_dFlt.cat) + '</div><div>' + (yearLbl ? 'YEAR ' + e(yearLbl) : '') + '</div></div>'
        + '<table class="rp"><colgroup><col style="width:28%"><col style="width:9%"><col style="width:11%"><col style="width:9%"><col style="width:9%"><col style="width:9%"><col style="width:9%"><col style="width:9%"><col style="width:7%"></colgroup><thead><tr><th>DESCRIPTION</th><th>ACCT.<br>CODE</th><th>ACQ/ DATE</th><th>UNIT COST</th><th>ACQ. COST</th><th>ACCUM.<br>DEPR\'N.</th><th>NET BOOK<br>VALUE</th><th>REFERENCE</th><th>END USER</th></tr></thead><tbody>' + rows + '</tbody></table>' + sig + '</div></body></html>');
    doc.close();
}

/* ───────── DISPOSAL ENTRIES: the submitted JEVs (one per JEV), like the Depreciation Entries of Property Records ───────── */
const ADP_JEV_STATUS = { DRAFT: 'Draft', FOR_SECTION_CHIEF: 'For Section Chief', FOR_DIVISION_MANAGER: 'For Division Manager', FOR_DEPARTMENT_MANAGER: 'For Department Manager', APPROVED: 'Approved', POSTED: 'Posted', REVERSED: 'Reversed' };
async function adp_loadHis() {
    adp_err('');
    window.PagePreloader?.show();
    try { adp_his = (await adp_get('historical')).jevs || []; } catch (e) { adp_his = []; adp_err(e.message); } finally { window.PagePreloader?.hide(); }
    adp_drawHis();
}
function adp_drawHis() {
    adp_$('adp-h-tbody').innerHTML = adp_his.length ? adp_his.map(j => `<tr>
        <td class="u-nowrap u-font-semibold u-text-center">Prompt ${adp_esc(j.items[0] ? j.items[0].jev_prompt_type : '1')}</td>
        <td class="u-nowrap u-font-semibold u-text-center adp-jevno">${adp_dash(j.jev_no)}</td>
        <td class="u-nowrap u-text-center">${adp_dash(j.jev_date)}</td>
        <td class="adp-mw-320 u-whitespace-normal">${adp_dash(j.particulars)}</td>
        <td class="u-nowrap u-text-center">${j.jev_status ? `<span class="nha-jev-st${['APPROVED', 'POSTED'].includes(j.jev_status) ? '' : ' nha-jev-st-pend'}">${adp_esc(ADP_JEV_STATUS[j.jev_status] || j.jev_status)}</span>` : '—'}</td>
        <td class="u-nowrap u-text-center"><button type="button" class="nha-btn nha-btn-secondary u-text-sm u-mr-6" onclick="adp_hisPreview(${j.jev_id})" title="The report of this entry's items">Preview</button><button type="button" class="nha-btn nha-btn-secondary u-text-sm" onclick="adp_jvView(${j.jev_id})" title="The pro-forma JEV as submitted (read-only)">View</button></td></tr>`).join('')
        : '<tr><td colspan="6"><div class="nha-empty nha-empty-sm"><span class="nha-empty-title">No disposal JEV has been submitted yet. Use Create JEV in Manual JEV.</span></div></td></tr>';
    adp_$('adp-h-count').textContent = adp_his.length;
    adp_$('adp-h-count-s').textContent = adp_his.length === 1 ? 'y' : 'ies';
}
/* View: the SUBMITTED pro-forma of the entry — the same window as Create JEV (the report on the left; the book, the particulars and the entries as submitted, read-only, with Print JEV) */
function adp_jvView(jevId) {
    const j = adp_his.find(x => x.jev_id === jevId);
    if (!j) return;
    const td = (j.lines || []).reduce((a, l) => a + Number(l.debit || 0), 0), tc = (j.lines || []).reduce((a, l) => a + Number(l.credit || 0), 0);
    const right = `<div class="adp-ok u-mb-12 u-py-10 u-px-12 u-text-base">Submitted as Journal Entry Voucher <strong>${adp_esc(j.jev_no)}</strong>${j.jev_status ? ' (' + adp_esc(String(j.jev_status).replace(/_/g, ' ').toLowerCase()) + ')' : ''} — read-only. <a href="JournalEntryVoucher">Open Journal Entry Vouchers</a></div>
        <div class="nha-filter-group u-mb-12"><label class="nha-filter-label">Book</label><input type="text" class="nha-filter-input adp-full" value="${adp_esc(j.book_name || '')}" readonly></div>
        <div class="nha-filter-group u-mb-12"><label class="nha-filter-label">Particulars</label><textarea class="nha-filter-input adp-ta u-py-8 u-px-10" rows="2" readonly>${adp_esc(j.particulars || '')}</textarea></div>
        <div class="adp-rows u-text-base">
            <div class="adp-r h u-grid u-items-center u-gap-10 u-py-8 u-px-12 u-text-xs u-font-bold u-uppercase u-tracking-wide"><div>Account Code - Account Name</div><div class="u-text-center">Debit (₱)</div><div class="u-text-center">Credit (₱)</div><div></div></div>
            ${(j.lines || []).map(l => `<div class="adp-r u-grid u-items-center u-gap-10 u-py-8 u-px-12"><div>${adp_esc(l.account_code + ' - ' + (l.account_title || ''))}</div><div class="u-text-right u-nowrap">${Number(l.debit) > 0 ? adp_fmt(l.debit) : ''}</div><div class="u-text-right u-nowrap">${Number(l.credit) > 0 ? adp_fmt(l.credit) : ''}</div><div></div></div>`).join('')}
            <div class="adp-r t u-grid u-items-center u-gap-10 u-py-8 u-px-12 u-font-bold"><div class="u-text-right">TOTAL</div><div class="u-text-right u-nowrap">₱ <b>${adp_fmt(td)}</b></div><div class="u-text-right u-nowrap">₱ <b>${adp_fmt(tc)}</b></div><div></div></div>
        </div>
        <div class="u-flex u-justify-end u-gap-8 u-mt-14"><button type="button" class="nha-btn nha-btn-secondary u-text-sm" id="adp-jv-vprint">Print JEV</button></div>`;
    adp_jvShell(j.items, j.items[0] ? j.items[0].jev_prompt_type : '1', right, true);
    adp_$('adp-jv-vprint').addEventListener('click', () => adp_pvOpen({ office: j.book_name || '', jev_date: j.jev_date, particulars: j.particulars || '', jev_number: j.jev_no,
        lines: (j.lines || []).map(l => ({ account_code: l.account_code, account_title: l.account_title, debit: Number(l.debit) || 0, credit: Number(l.credit) || 0 })) }));
    adp_$('adp-jv-overlay').classList.add('open');
}

(function () {
    const run = () => {
        adp_$('adp-refresh').addEventListener('click', () => { adp_load(); if (adp_cur === 'man') adp_loadMan(); if (adp_cur === 'dsp') adp_loadDsp(); if (adp_cur === 'his') adp_loadHis(); });
        adp_fBindFilters();
        let t = null;
        adp_$('adp-f-q').addEventListener('input', e => { adp_flt.q = e.target.value; adp_$('adp-f-clear').hidden = !e.target.value; clearTimeout(t); t = setTimeout(adp_filter, 200); });
        adp_$('adp-f-clear').addEventListener('click', () => { adp_$('adp-f-q').value = ''; adp_flt.q = ''; adp_$('adp-f-clear').hidden = true; adp_filter(); });
        adp_$('adp-m-q').addEventListener('input', adp_drawMan);
        adp_dBindFilters();
        adp_$('adp-d-prev').addEventListener('click', adp_dPreview);
        let dt = null;
        adp_$('adp-d-q').addEventListener('input', e => { adp_dFlt.q = e.target.value; adp_$('adp-d-clear').hidden = !e.target.value; clearTimeout(dt); dt = setTimeout(adp_dFilter, 200); });
        adp_$('adp-d-clear').addEventListener('click', () => { adp_$('adp-d-q').value = ''; adp_dFlt.q = ''; adp_$('adp-d-clear').hidden = true; adp_dFilter(); });
        adp_$('adp-m-prompt').addEventListener('change', adp_drawMan);
        adp_$('adp-tr-prompt').addEventListener('change', adp_trPrompt);
        ['adp-tr-carry', 'adp-tr-sell', 'adp-tr-book'].forEach(id => adp_$(id).addEventListener('input', adp_trAuto));
        adp_$('adp-m-create').addEventListener('click', adp_jvOpen);
        adp_$('adp-m-add').addEventListener('click', () => { adp_$('adp-add-overlay').classList.add('open'); adp_load(); });
        adp_$('adp-add-x').addEventListener('click', () => adp_$('adp-add-overlay').classList.remove('open'));
        adp_$('adp-m-prev').addEventListener('click', adp_manPreview);
        ['adp-tr-x', 'adp-tr-cancel'].forEach(id => adp_$(id).addEventListener('click', () => adp_$('adp-tr-overlay').classList.remove('open')));
        adp_$('adp-tr-save').addEventListener('click', adp_trSave);
        adp_$('adp-tr-rcin').addEventListener('input', () => { adp_rcPick = ''; });
        ['adp-pv-x', 'adp-pv-done'].forEach(id => adp_$(id).addEventListener('click', () => adp_$('adp-pv-overlay').classList.remove('open')));
        adp_$('adp-pv-pdf').addEventListener('click', adp_pvPdf);
        ['adp-sig-close', 'adp-sig-cancel'].forEach(id => adp_$(id).addEventListener('click', () => { adp_sigNext = null; adp_$('adp-sig-overlay').classList.remove('open'); }));
        adp_$('adp-sig-ok').addEventListener('click', adp_sigOk);
        ['adp-jv-x', 'adp-jv-cancel'].forEach(id => adp_$(id).addEventListener('click', () => adp_$('adp-jv-overlay').classList.remove('open')));
        ['adp-tr-carry', 'adp-tr-sell', 'adp-tr-gain', 'adp-tr-book', 'adp-tr-cost', 'adp-tr-mon', 'adp-tr-prior'].forEach(id => {
            adp_$(id).addEventListener('input', e => { e.target.value = e.target.value.replace(/[^0-9.,-]/g, ''); });
            adp_$(id).addEventListener('blur', e => { if (e.target.value.trim() !== '') e.target.value = adp_fmt(adp_num(e.target.value)); });
        });
        adp_tab('man');
        adp_load();   // the responsibility centers and the items of the Add window
    };
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', run); else run();
})();
</script>
