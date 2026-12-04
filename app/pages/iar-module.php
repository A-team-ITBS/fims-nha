<?php
namespace PHPMaker2024\FIMS;
@session_start();
$_brv_api = Config('API.FIMS_URL');
$_amp_api = $_brv_api;
?>

<link rel="stylesheet" href="/_shared/css/nha-fims.css?v=<?= @filemtime($_SERVER['DOCUMENT_ROOT'] . '/_shared/css/nha-fims.css') ?>" />

<style>
/* ── Actions dropdown (the same menu as the Memo Requests list) ── */
.iar-menu { position:relative;display:inline-block; }
.iar-menu-trigger { display:inline-flex;align-items:center;gap:5px;padding:5px 10px;border-radius:6px;font-size:11px;font-weight:600;cursor:pointer;
    border:1px solid var(--afims-border, #E4ECF2);background:var(--afims-surface, #FFFFFF);color:var(--afims-text, #1A1B21);white-space:nowrap;font-family:'IBM Plex Sans',sans-serif;transition:all .15s; }
.iar-menu-trigger:hover { background:var(--afims-surface-subtle, #F4F7FA);border-color:var(--afims-text-disabled, #A9AAB8); }
.iar-menu-trigger svg { width:12px;height:12px;flex-shrink:0; }
.iar-menu-drop { display:none;position:fixed;min-width:170px;background:var(--afims-surface, #FFFFFF);border:1px solid var(--afims-border, #E4ECF2);border-radius:8px;
    box-shadow:0 8px 24px rgba(0,0,0,.12);z-index:9999;padding:4px 0; }
.iar-menu-drop.open { display:block; }
.iar-menu-item { display:flex;align-items:center;gap:8px;padding:8px 12px;font-size:12px;font-weight:500;color:var(--afims-text, #1A1B21);white-space:nowrap;cursor:pointer;
    border:none;background:none;width:100%;text-align:left;transition:background .1s;font-family:'IBM Plex Sans',sans-serif; }
.iar-menu-item:hover { background:var(--afims-surface-subtle, #F4F7FA);color:var(--afims-heading-fill, #000E3E); }
.iar-menu-item svg { width:13px;height:13px;flex-shrink:0;opacity:.7; }
.iar-menu-divider { border-top:1px solid var(--afims-border, #E4ECF2);margin:3px 0; }
/* Dark mode: the hovered item's text was the navy fill colour (navy on dark — "View" went blank on hover) */
html.afims-dark[data-bs-theme="dark"] .iar-menu-drop { background:var(--afims-surface, #1A1F38);border-color:var(--afims-border-strong, #4A5270);
    box-shadow:0 8px 24px rgba(0,0,0,.45); }
html.afims-dark[data-bs-theme="dark"] .iar-menu-item { color:var(--afims-text, #E4ECF2); }
html.afims-dark[data-bs-theme="dark"] .iar-menu-item svg { opacity:.85; }
html.afims-dark[data-bs-theme="dark"] .iar-menu-item:hover { color:#FFFFFF;background:var(--afims-primary-soft, #0F2456); }
html.afims-dark[data-bs-theme="dark"] .iar-menu-divider { border-top-color:var(--afims-border-strong, #4A5270); }
html.afims-dark[data-bs-theme="dark"] .iar-menu-trigger { color:#FFFFFF;background:#3861BC;border-color:#3861BC; }
html.afims-dark[data-bs-theme="dark"] .iar-menu-trigger:hover { background:#2E59B8;border-color:#2E59B8; }
/* Dark mode: the IAR / PO number chips (shared .nha-code, restyled on this page only) — white text on the brand blue,
   the same look as the Memo Request modal's code chips */
html.afims-dark[data-bs-theme="dark"] #amp-root .nha-code { color:#FFFFFF;background:#3861BC;border-color:#5B7FCF; }
/* three KPI cards here: fill the row (the shared .nha-summary assumes four) */
#amp-root .nha-summary { grid-template-columns: repeat(3, 1fr); }
@media (max-width: 900px) { #amp-root .nha-summary { grid-template-columns: repeat(2, 1fr); } }

</style>

<div id="amp-root" class="nha-root">

    <!-- ── HEADER ─────────────────────────────────────────── -->
    <!-- same banner as User Access (app-page-header in _shared/css/nha-fims.css) -->
    <div class="app-page-header no-print">
        <div class="app-page-header-icon">
            <svg width="22" height="22" fill="none" viewBox="0 0 24 24" stroke="#fff" stroke-width="1.8">
                <path stroke-linecap="round" stroke-linejoin="round" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/>
            </svg>
        </div>
        <div>
            <h1 class="app-page-title">Inspection and Acceptance Report Module</h1>
            <p class="app-page-subtitle">Record PO deliveries and infrastructure work accomplishments, and prepare their pro-forma journal entries.</p>
        </div>
        <div class="app-page-header-actions">
            <button id="amp-refresh" type="button" class="nha-btn-hdr" title="Refresh">
                <svg width="13" height="13" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/></svg>
                Refresh
            </button>
            <button id="amp-add" type="button" class="nha-btn-hdr" style="background:var(--afims-success, #11A752);" title="Add a PO record">
                <svg width="13" height="13" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4v16m8-8H4"/></svg>
                <span id="amp-add-label">Add PO Record</span>
            </button>
            <button id="amp-add-pdonated" type="button" class="nha-btn-hdr" style="background:var(--afims-primary, #0035A9);" title="Add a donated asset (property): the donations of the Property Inventory System, with their Journal Entry Voucher">
                <svg width="13" height="13" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 8v13m0-13V6a2 2 0 112 2h-2zm0 0V5.5A2.5 2.5 0 109.5 8H12zm-7 4h14M5 12a2 2 0 110-4h14a2 2 0 110 4M5 12v7a2 2 0 002 2h10a2 2 0 002-2v-7"/></svg>
                Add Donated Asset
            </button>
            <button id="amp-add-donated" type="button" class="nha-btn-hdr" style="background:var(--afims-primary, #0035A9);display:none;" title="Add a donated asset (not based on an RFA)">
                <svg width="13" height="13" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 8v13m0-13V6a2 2 0 112 2h-2zm0 0V5.5A2.5 2.5 0 109.5 8H12zm-7 4h14M5 12a2 2 0 110-4h14a2 2 0 110 4M5 12v7a2 2 0 002 2h10a2 2 0 002-2v-7"/></svg>
                Add Donated Asset
            </button>
        </div>
    </div>

    <!-- ── TABS (Deliveries / Infrastructure) ──────────────── -->
    <div class="nha-tabs no-print">
        <button type="button" class="nha-tab active" data-tab="deliveries" onclick="amp_switchTab('deliveries')">Deliveries</button>
        <button type="button" class="nha-tab" data-tab="infrastructure" onclick="amp_switchTab('infrastructure')">Infrastructure</button>
    </div>

    <!-- ═════════ TAB 1: DELIVERIES ═════════ -->
    <div id="amp-pane-deliveries">
    <!-- Deliveries / Donated Assets (property donations of the PIS: form/property-donation-form.php) -->
    <div class="dna-switch no-print">
        <button type="button" class="dna-sw active" id="pdn-sw-del" onclick="pdn_showView('del')">Deliveries</button>
        <button type="button" class="dna-sw" id="pdn-sw-don" onclick="pdn_showView('don')">Donated Assets</button>
    </div>
    <div id="pdn-main">

    <!-- ── KPI ────────────────────────────────────────────── -->
    <div class="nha-summary">
        <div class="nha-sc nha-sc-navy">
            <div class="nha-sc-top">
                <div>
                    <div class="nha-sc-label">Total PO Numbers</div>
                    <div class="nha-sc-val" id="amp-kpi-total">—</div>
                </div>
            </div>
            <p class="nha-kpi-sub">All records</p>
        </div>
        <div class="nha-sc nha-sc-teal">
            <div class="nha-sc-top">
                <div>
                    <div class="nha-sc-label">Total PO Amount</div>
                    <div class="nha-sc-val" id="amp-kpi-po">—</div>
                </div>
            </div>
            <p class="nha-kpi-sub">Matches current search</p>
        </div>
        <div class="nha-sc nha-sc-amber">
            <div class="nha-sc-top">
                <div>
                    <div class="nha-sc-label">Total DR Amount</div>
                    <div class="nha-sc-val" id="amp-kpi-dr">—</div>
                </div>
            </div>
            <p class="nha-kpi-sub">Delivery receipts recorded</p>
        </div>
    </div>

    <!-- ── FILTERS ────────────────────────────────────────── -->
    <div class="nha-filters no-print">
        <div class="nha-filter-row">
            <div class="nha-filter-group nha-filter-group-search">
                <label class="nha-filter-label">Search</label>
                <div class="nha-filter-search-wrap">
                    <svg class="nha-filter-search-icon" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/>
                    </svg>
                    <input type="text" id="amp-filter-search" class="nha-filter-input" placeholder="Search PO no., IAR no., DR no., description, invoice, serial, property no.…">
                    <button class="nha-filter-clear-btn" id="amp-search-clear" hidden type="button">×</button>
                </div>
            </div>
            <!-- searchable dropdowns (built by amp_fcBuild(); the choices come from GET /po-dr/filter-options) -->
            <div class="nha-filter-group">
                <label class="nha-filter-label">Requesting Office/Dept</label>
                <div class="amp-fc" id="amp-fc-office" data-all="All offices"></div>
            </div>
            <div class="nha-filter-group">
                <label class="nha-filter-label">Supplier</label>
                <div class="amp-fc" id="amp-fc-supplier" data-all="All suppliers"></div>
            </div>
            <!-- PO Date range: From starts on Jan 1 of the current year, To is today (both set in amp_initDateRange(); clear a box to drop that limit) -->
            <div class="nha-filter-group">
                <label class="nha-filter-label" for="amp-date-from">Date From</label>
                <input type="date" id="amp-date-from" class="nha-filter-input" title="PO Date from">
            </div>
            <div class="nha-filter-group">
                <label class="nha-filter-label" for="amp-date-to">Date To</label>
                <input type="date" id="amp-date-to" class="nha-filter-input" title="PO Date to">
            </div>
        </div>
    </div>
    <style>
        .amp-fc { position:relative; min-width:230px; }
        .amp-fc input { width:100%; box-sizing:border-box; padding-right:28px; }
        .amp-fc-clear { position:absolute; right:6px; top:50%; transform:translateY(-50%); border:0; background:none; cursor:pointer; font-size:16px; line-height:1; color:var(--afims-text-secondary,#6b7280); padding:2px 4px; }
        .amp-fc-list { display:none; position:absolute; z-index:60; top:calc(100% + 4px); left:0; min-width:100%; width:max-content; max-width:min(420px, 90vw); max-height:260px; overflow:auto;
                       background:var(--afims-surface,#fff); border:1px solid var(--afims-border,#d1d5db); border-radius:8px; box-shadow:0 8px 24px rgba(0,0,0,.12); }
        .amp-fc.open .amp-fc-list { display:block; }
        .amp-fc-opt { padding:8px 12px; font-size:13px; cursor:pointer; white-space:normal; word-break:break-word; }
        .amp-fc-opt:hover { background:var(--afims-surface-subtle,#F4F7FA); }
        .amp-fc-opt.active { font-weight:600; color:var(--afims-primary,#1d4ed8); }
        .amp-fc-empty { padding:8px 12px; font-size:13px; color:var(--afims-text-secondary,#6b7280); }
    </style>

    <!-- ── TABLE ──────────────────────────────────────────── -->
    <div class="nha-table-wrap">
        <div class="nha-tbl-scroll">
            <table class="nha-tbl">
                <thead>
                    <tr>
                        <th>#</th>
                        <th>IAR Number</th>
                        <th>PO Number</th>
                        <th>PO Date</th>
                        <th>Requesting Office/Dept</th>
                        <th>Supplier</th>
                        <th>Sales Invoice #</th>
                        <th style="text-align:right;">PO Amount</th>
                        <th style="text-align:right;">Total DR Amount</th>
                        <th style="text-align:right;">Balance</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody id="amp-tbody">
                    <tr><td colspan="11"><div class="nha-loader"><div class="nha-spinner-sm"></div> Loading…</div></td></tr>
                </tbody>
            </table>
        </div>
        <div class="nha-pag-wrap">
            <span class="nha-pag-info">Showing <strong><span id="amp-from">0</span>–<span id="amp-to">0</span></strong> of <strong><span id="amp-total">0</span></strong></span>
            <div id="amp-pagination" class="nha-pag-btns"></div>
        </div>
    </div>

    </div><!-- /#pdn-main -->
    <div id="pdn-pane" hidden>
        <div class="nha-filters no-print"><div class="nha-filter-row"><div class="nha-filter-group nha-filter-group-search">
            <label class="nha-filter-label">Search</label>
            <div class="nha-filter-search-wrap">
                <svg class="nha-filter-search-icon" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>
                <input type="text" id="pdn-filter-search" class="nha-filter-input" placeholder="Search donation no., PAR no., item, serial, office, reference no.…">
                <button class="nha-filter-clear-btn" id="pdn-search-clear" hidden type="button">×</button>
            </div>
        </div></div></div>
        <div class="nha-table-wrap">
            <div class="nha-tbl-scroll">
                <table class="nha-tbl">
                    <thead><tr><th>#</th><th>Donation Number</th><th>Description</th><th>Department</th><th>Responsibility Center</th><th>Date Acquired</th><th style="text-align:right;">Cost</th><th>Actions</th></tr></thead>
                    <tbody id="pdn-lbody"><tr><td colspan="8"><div class="nha-loader"><div class="nha-spinner-sm"></div> Loading…</div></td></tr></tbody>
                </table>
            </div>
            <div class="nha-pag-wrap">
                <span class="nha-pag-info">Showing <strong><span id="pdn-lfrom">0</span>–<span id="pdn-lto">0</span></strong> of <strong><span id="pdn-ltotal">0</span></strong></span>
                <div id="pdn-lpagination" class="nha-pag-btns"></div>
            </div>
        </div>
    </div><!-- /#pdn-pane -->
    </div><!-- /#amp-pane-deliveries -->

    <!-- ═════════ TAB 2: INFRASTRUCTURE ═════════ -->
    <div id="amp-pane-infrastructure" hidden>
        <!-- approved Infrastructure RFAs without a PO → fims.statement_work_accomplishments (form/infra-iar-form.php) -->
        <div class="dna-switch no-print">
            <button type="button" class="dna-sw active" id="dna-sw-ifr" onclick="dna_showView('ifr')">Infrastructure Records</button>
            <button type="button" class="dna-sw" id="dna-sw-dna" onclick="dna_showView('dna')">Donated Assets</button>
        </div>
        <div id="ifr-main">
        <!-- ── CARDS (GET /infra-iar/summary), by PHYSICAL accomplishment, like Construction in Progress; clicking one filters the list ── -->
        <div class="nha-summary no-print" style="grid-template-columns:repeat(3, minmax(0, 1fr));">
            <div class="nha-sc nha-sc-navy ifr-card-btn" data-status="ongoing" role="button" tabindex="0" title="Show the projects still being built (under 100% physical accomplishment)">
                <div class="nha-sc-top"><div><div class="nha-sc-label">On Going Projects</div><div class="nha-sc-val" id="ifr-card-ongoing">—</div></div></div>
                <p class="nha-kpi-sub">Under 100% physical accomplishment</p>
            </div>
            <div class="nha-sc nha-sc-amber ifr-card-btn" data-status="transfer" role="button" tabindex="0" title="Show the projects at 90% or more of physical accomplishment">
                <div class="nha-sc-top"><div><div class="nha-sc-label">For Transfer</div><div class="nha-sc-val" id="ifr-card-transfer">—</div></div></div>
                <p class="nha-kpi-sub">90% or more physical accomplishment</p>
            </div>
            <div class="nha-sc nha-sc-green ifr-card-btn" data-status="completed" role="button" tabindex="0" title="Show the projects that reached 100% physical accomplishment">
                <div class="nha-sc-top"><div><div class="nha-sc-label">Completed Project</div><div class="nha-sc-val" id="ifr-card-completed">—</div></div></div>
                <p class="nha-kpi-sub">100% physical accomplishment</p>
            </div>
        </div>
        <div class="nha-filters no-print">
            <div class="nha-filter-row">
                <div class="nha-filter-group nha-filter-group-search">
                    <label class="nha-filter-label">Search</label>
                    <div class="nha-filter-search-wrap">
                        <svg class="nha-filter-search-icon" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/>
                        </svg>
                        <input type="text" id="ifr-filter-search" class="nha-filter-input" placeholder="Search IAR no., RFA no., project, location, program, contractor, work item…">
                        <button class="nha-filter-clear-btn" id="ifr-search-clear" hidden type="button">×</button>
                    </div>
                </div>
                <!-- searchable dropdowns (built by ifr_fcBuild() in form/infra-iar-form.php; the choices come from GET /infra-iar/filter-options) -->
                <div class="nha-filter-group">
                    <label class="nha-filter-label">Regional Office/District Office</label>
                    <div class="amp-fc" id="ifr-fc-office" data-all="All offices"></div>
                </div>
                <div class="nha-filter-group">
                    <label class="nha-filter-label">Contractor</label>
                    <div class="amp-fc" id="ifr-fc-contractor" data-all="All contractors"></div>
                </div>
            </div>
        </div>
        <div class="nha-table-wrap">
            <div class="nha-tbl-scroll">
                <table class="nha-tbl">
                    <thead>
                        <tr>
                            <th>#</th>
                            <th>SWA Number</th>
                            <th>RFA Number</th>
                            <th>Project Name</th>
                            <th>Contractor</th>
                            <th>Regional Office/District Office</th>
                            <th>Category</th>
                            <th style="text-align:right;">Revised Contract Cost</th>
                            <th>% Accomplishment</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody id="ifr-tbody">
                        <tr><td colspan="10"><div class="nha-loader"><div class="nha-spinner-sm"></div> Loading…</div></td></tr>
                    </tbody>
                </table>
            </div>
            <div class="nha-pag-wrap">
                <span class="nha-pag-info">Showing <strong><span id="ifr-from">0</span>–<span id="ifr-to">0</span></strong> of <strong><span id="ifr-total">0</span></strong></span>
                <div id="ifr-pagination" class="nha-pag-btns"></div>
            </div>
        </div>
        </div><!-- /#ifr-main -->

        <!-- donated assets (not based on an RFA): form/donated-asset-form.php -->
        <div id="dna-pane" hidden>
            <div class="nha-filters no-print">
                <div class="nha-filter-row">
                    <div class="nha-filter-group nha-filter-group-search">
                        <label class="nha-filter-label">Search</label>
                        <div class="nha-filter-search-wrap">
                            <svg class="nha-filter-search-icon" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                <circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/>
                            </svg>
                            <input type="text" id="dna-filter-search" class="nha-filter-input" placeholder="Search donation no., description, contractor (donor), location, TCT…">
                            <button class="nha-filter-clear-btn" id="dna-search-clear" hidden type="button">×</button>
                        </div>
                    </div>
                </div>
            </div>
            <div class="nha-table-wrap">
                <div class="nha-tbl-scroll">
                    <table class="nha-tbl">
                        <thead>
                            <tr>
                                <th>#</th>
                                <th>Donation Number</th>
                                <th>Description</th>
                                <th>Contractor</th>
                                <th>Regional Office/District Office</th>
                                <th>Location</th>
                                <th>Donated Date</th>
                                <th style="text-align:right;">Acquisition Cost</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody id="dna-tbody">
                            <tr><td colspan="9"><div class="nha-loader"><div class="nha-spinner-sm"></div> Loading…</div></td></tr>
                        </tbody>
                    </table>
                </div>
                <div class="nha-pag-wrap">
                    <span class="nha-pag-info">Showing <strong><span id="dna-from">0</span>–<span id="dna-to">0</span></strong> of <strong><span id="dna-total">0</span></strong></span>
                    <div id="dna-pagination" class="nha-pag-btns"></div>
                </div>
            </div>
        </div><!-- /#dna-pane -->
    </div><!-- /#amp-pane-infrastructure -->

<?php include __DIR__ . '/form/dr-module-form.php'; ?>
<?php include __DIR__ . '/form/infra-iar-form.php'; ?>
<?php include __DIR__ . '/form/donated-asset-form.php'; ?>
<?php include __DIR__ . '/form/property-donation-form.php'; ?>
<?php include __DIR__ . '/form/infra-moa-form.php'; ?>

</div><!-- /#amp-root -->

<script>
/* ══════════════════════════════════════════════════════════════
   DR MODULE PO LIST   prefix: amp_   (1 PO → 1 IAR → many delivery receipts)
═══════════════════════════════════════════════════════════════ */

const AMP_API = '<?php echo $_amp_api; ?>' + '/po-dr';

let amp_page = 1;
let amp_rows = [];
const AMP_PAGE_SIZE = 15;

const $amp = id => document.getElementById(id);

/* ── Tabs (Deliveries / Infrastructure) ────────────────────── */
// Starts from ?tab= in the page URL and keeps it in sync (replaceState, no history entries), like the Memo Requests tabs.
const AMP_TABS = ['deliveries', 'infrastructure'];
let amp_activeTab = (() => {
    const t = (new URLSearchParams(window.location.search).get('tab') || '').toLowerCase();
    return AMP_TABS.includes(t) ? t : 'deliveries';
})();

function amp_syncTab() {
    document.querySelectorAll('.nha-tabs .nha-tab').forEach(b => b.classList.toggle('active', b.dataset.tab === amp_activeTab));
    AMP_TABS.forEach(t => { const p = $amp('amp-pane-' + t); if (p) p.hidden = t !== amp_activeTab; });
    const infra = amp_activeTab === 'infrastructure';             // the header button adds a PO record (Deliveries) or an Infrastructure record
    const label = $amp('amp-add-label');
    if (label) label.textContent = infra ? 'Add Infrastructure Record' : 'Add PO Record';
    const add = $amp('amp-add');
    if (add) add.title = infra ? 'Add an Infrastructure record' : 'Add a PO record';
    const don = $amp('amp-add-donated');                           // Add Donated Asset: Infrastructure tab only
    if (don) don.style.display = infra ? '' : 'none';
    const pdon = $amp('amp-add-pdonated');                          // Add Donated Asset (property): Deliveries tab only
    if (pdon) pdon.style.display = infra ? 'none' : '';
    if (infra && typeof ifr_load === 'function' && !ifr_loaded) ifr_load();   // the Infrastructure list loads the first time its tab opens
    const url = new URL(window.location.href);
    url.searchParams.set('tab', amp_activeTab);
    if (!infra) { let pv = ''; try { pv = pdn_view; } catch (e) { /* not loaded yet */ } if (pv === 'don') url.searchParams.set('sub', 'donated'); else if (pv) url.searchParams.delete('sub'); }   // ?sub=donated: the Donated Assets list of this tab (kept on the first call, before the list switch is read)
    else if (typeof dna_view !== 'undefined' && dna_view === 'dna') url.searchParams.set('sub', 'donated');
    window.history.replaceState(window.history.state, '', url);
}

function amp_switchTab(tab) {
    if (!AMP_TABS.includes(tab) || tab === amp_activeTab) return;
    amp_activeTab = tab;
    amp_syncTab();
}

/* ── Filters: Requesting Office/Dept and Supplier — searchable dropdowns ───────────────────────────── */
const AMP_FC = { 'amp-fc-office': { param: 'rc_id', key: 'offices' }, 'amp-fc-supplier': { param: 'vendor_id', key: 'suppliers' } };
const amp_fcSel  = { rc_id: '', vendor_id: '' };            // the chosen value of each filter ('' = all)
let   amp_fcData = { offices: [], suppliers: [] };          // [{value, label}] from GET /po-dr/filter-options
function amp_fcBuild() {
    Object.entries(AMP_FC).forEach(([id, cfg]) => {
        const wrap = $amp(id);
        if (!wrap) return;
        wrap.innerHTML = '<input type="text" class="nha-filter-input" autocomplete="off" placeholder="' + amp_esc(wrap.dataset.all) + '">'
            + '<button type="button" class="amp-fc-clear" hidden title="Clear">×</button><div class="amp-fc-list"></div>';
        const input = wrap.querySelector('input'), list = wrap.querySelector('.amp-fc-list'), clear = wrap.querySelector('.amp-fc-clear');
        let shown = [];
        const labelOf = v => (amp_fcData[cfg.key].find(o => String(o.value) === String(v)) || {}).label || '';
        const sync = () => { input.value = labelOf(amp_fcSel[cfg.param]); clear.hidden = !amp_fcSel[cfg.param]; };
        const render = () => {
            const q = input.dataset.typing === '1' ? input.value.trim().toLowerCase() : '';     // the shown label is not a search
            shown = amp_fcData[cfg.key].filter(o => !q || String(o.label).toLowerCase().includes(q));
            list.innerHTML = '<div class="amp-fc-opt" data-i="-1">' + amp_esc(wrap.dataset.all) + '</div>'
                + (shown.length ? shown.map((o, i) => '<div class="amp-fc-opt' + (String(o.value) === String(amp_fcSel[cfg.param]) ? ' active' : '') + '" data-i="' + i + '">' + amp_esc(o.label) + '</div>').join('')
                                : '<div class="amp-fc-empty">No match</div>');
        };
        const choose = v => {
            amp_fcSel[cfg.param] = v;
            input.dataset.typing = '0'; wrap.classList.remove('open'); sync();
            amp_page = 1; amp_load();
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
            const opt = e.target.closest('.amp-fc-opt');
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
async function amp_loadFilterOptions() {
    try {
        const res  = await fetch(`${AMP_API}/filter-options`, { credentials: 'same-origin', headers: amp_authHeaders() });
        const json = await res.json();
        if (json.success) {
            amp_fcData = { offices: json.data.offices || [], suppliers: json.data.suppliers || [] };
            Object.keys(AMP_FC).forEach(id => $amp(id)?._sync?.());
        }
    } catch (e) { /* the filters just stay empty */ }
}

/* PO Date range: From = Jan 1 of the current year, To = today (local date, not UTC) */
function amp_initDateRange() {
    const d = new Date(), pad = n => String(n).padStart(2, '0');
    const from = $amp('amp-date-from'), to = $amp('amp-date-to');
    if (from && !from.value) from.value = d.getFullYear() + '-01-01';
    if (to && !to.value)     to.value   = d.getFullYear() + '-' + pad(d.getMonth() + 1) + '-' + pad(d.getDate());
    [from, to].forEach(el => el?.addEventListener('change', () => {
        if (from.value && to.value && from.value > to.value) {           // keep the range valid: move the other end
            if (el === from) to.value = from.value; else from.value = to.value;
        }
        amp_page = 1; amp_load();
    }));
}

async function amp_bootstrapLoad() {
    amp_bindEvents();
    amp_initDateRange();
    amp_fcBuild();
    amp_syncTab();
    amp_loadFilterOptions();
    await amp_load();
}
if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', amp_bootstrapLoad);
} else {
    amp_bootstrapLoad();
}

function amp_bindEvents() {
    $amp('amp-refresh')?.addEventListener('click', () => {
        if (amp_activeTab === 'infrastructure') {
            if (typeof dna_view !== 'undefined' && dna_view === 'dna') { dna_page = 1; dna_load(); return; }
            ifr_page = 1; ifr_load(); return;
        }
        amp_page = 1; amp_load();
    });
    $amp('amp-add')?.addEventListener('click', () => amp_activeTab === 'infrastructure' ? ifr_openModal('add') : amp_openModal('add'));
    $amp('amp-add-donated')?.addEventListener('click', () => dna_openModal('add'));
    $amp('amp-modal-close')?.addEventListener('click', amp_closeModal);
    $amp('amp-cancel')?.addEventListener('click', amp_closeModal);
    $amp('amp-form')?.addEventListener('submit', amp_save);

    let searchTimer;
    const searchEl = $amp('amp-filter-search');
    const clearBtn = $amp('amp-search-clear');
    searchEl?.addEventListener('input', () => {
        if (clearBtn) clearBtn.hidden = !searchEl.value;
        clearTimeout(searchTimer);
        searchTimer = setTimeout(() => { amp_page = 1; amp_load(); }, 300);
    });
    clearBtn?.addEventListener('click', () => {
        if (searchEl) { searchEl.value = ''; searchEl.focus(); }
        clearBtn.hidden = true;
        amp_page = 1; amp_load();
    });
}

/* ── Load ──────────────────────────────────────────────────── */
async function amp_load() {
    window.PagePreloader?.show();
    try {
        const params = new URLSearchParams({
            search : $amp('amp-filter-search')?.value || '',
            page   : amp_page,
            limit  : AMP_PAGE_SIZE,
        });
        if (amp_fcSel.rc_id)     params.set('rc_id', amp_fcSel.rc_id);          // Requesting Office/Dept filter
        if (amp_fcSel.vendor_id) params.set('vendor_id', amp_fcSel.vendor_id);  // Supplier filter
        if ($amp('amp-date-from')?.value) params.set('date_from', $amp('amp-date-from').value);   // PO Date range
        if ($amp('amp-date-to')?.value)   params.set('date_to', $amp('amp-date-to').value);
        const res  = await fetch(`${AMP_API}/list?${params}`, { credentials: 'same-origin', headers: amp_authHeaders() });
        if (!res.ok) throw new Error('HTTP ' + res.status);
        const json = await res.json();
        if (!json.success) throw new Error(json.message || 'Failed to load.');

        amp_renderTable(json.data ?? []);
        amp_renderPagination(json.pagination ?? {});
        $amp('amp-kpi-total').textContent = json.pagination?.total ?? (json.data ?? []).length;
        const kpiMoney = v => '₱ ' + Number(v || 0).toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
        $amp('amp-kpi-po').textContent = kpiMoney(json.summary?.total_po_amount);
        $amp('amp-kpi-dr').textContent = kpiMoney(json.summary?.total_dr_amount);
    } catch (e) {
        amp_renderTable([]);
        amp_toast(e.message, 'error');
    } finally {
        window.PagePreloader?.hide();
    }
}

/* ── Table ─────────────────────────────────────────────────── */
function amp_renderTable(rows) {
    const tbody = $amp('amp-tbody');
    if (!rows.length) {
        tbody.innerHTML = '<tr><td colspan="11"><div class="nha-empty nha-empty-sm"><span class="nha-empty-title">No PO records found.</span></div></td></tr>';
        return;
    }
    const offset = (amp_page - 1) * AMP_PAGE_SIZE;
    const money = v => Number(v || 0).toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    amp_rows = rows;
    // One row per PO; the Actions "View" button opens every delivered line of that PO.
    const line = (html, style = '') => `<div class="amp-line" style="${style}">${html}</div>`;
    tbody.innerHTML = rows.map((r, i) => {
        return `<tr>
            <td class="nha-td-seq" style="vertical-align:top;">${offset + i + 1}</td>
            <td style="vertical-align:top;white-space:nowrap;">${r.iar_number ? '<code class="nha-code">' + amp_esc(r.iar_number) + '</code>' : '—'}${r.delivery_accepted ? '<div style="margin-top:4px;"><span style="display:inline-block;padding:1px 8px;border-radius:10px;background:#DCFCE7;color:#166534;font-size:11px;font-weight:600;" title="Delivery accepted' + (r.delivery_accepted_at ? ' on ' + amp_escAttr(r.delivery_accepted_at) : '') + '">Accepted</span></div>' : ''}</td>
            <td style="vertical-align:top;"><code class="nha-code">${amp_esc(r.po_number)}</code></td>
            <td style="vertical-align:top;white-space:nowrap;">${amp_esc(r.po_date || '—')}</td>
            <td style="vertical-align:top;">${amp_esc(r.requesting_office || '—')}</td>
            <td style="vertical-align:top;">${amp_esc(r.vendor_name || '—')}</td>
            <td style="vertical-align:top;">${amp_esc(r.si_number || '—')}</td>
            <td style="vertical-align:top;text-align:right;white-space:nowrap;">${r.po_amount === null || r.po_amount === undefined ? '—' : money(r.po_amount)}</td>
            <td style="vertical-align:top;text-align:right;white-space:nowrap;"><strong>${money(r.dr_total)}</strong></td>
            <td style="vertical-align:top;text-align:right;white-space:nowrap;">${r.balance === null || r.balance === undefined ? '—'
                : `<strong style="color:${Number(r.balance) < 0 ? 'var(--afims-danger, #DC3545)' : (Number(r.balance) === 0 ? '#16A34A' : 'inherit')};">${money(r.balance)}</strong>`}</td>
            ${actionsCell(r)}
        </tr>`;
    }).join('');
    function actionsCell(r) {
        return `<td style="white-space:nowrap;vertical-align:top;">
            <div class="iar-menu">
                <button type="button" class="iar-menu-trigger" aria-haspopup="true" aria-expanded="false" onclick="amp_toggleMenu(this)">
                    <svg fill="currentColor" viewBox="0 0 24 24"><circle cx="12" cy="5" r="2"/><circle cx="12" cy="12" r="2"/><circle cx="12" cy="19" r="2"/></svg>
                    Actions
                </button>
                <div class="iar-menu-drop">
                    <button type="button" class="iar-menu-item" onclick="amp_closeMenus();amp_viewAll(${rows.indexOf(r)})" title="View all items of this PO">
                        <svg width="13" height="13" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/><path stroke-linecap="round" stroke-linejoin="round" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/></svg>
                        View
                    </button>
                    <button type="button" class="iar-menu-item" onclick="amp_closeMenus();amp_proforma('${amp_escAttr(r.po_number)}')" title="Pro-forma JEV of each delivery receipt">
                        <svg width="13" height="13" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                        Pro-forma
                    </button>
                    ${Number(r.balance) > 0 && !r.delivery_accepted ? `<button type="button" class="iar-menu-item" onclick="amp_closeMenus();amp_addDelivery('${amp_escAttr(r.po_number)}')" title="Add another delivery receipt to this PO (balance ${money(r.balance)})">
                        <svg width="13" height="13" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4v16m8-8H4"/></svg>
                        Add Deliveries
                    </button>` : ''}
                    ${r.delivery_accepted || (r.receipts || []).every(d => d.jev_id) ? `<button type="button" class="iar-menu-item" onclick="amp_closeMenus();amp_acceptDelivery(${rows.indexOf(r)})" title="${r.delivery_accepted ? 'Show the delivery acceptance details' : 'Mark the delivery of this PO as accepted (no more deliveries can be added)'}">
                        <svg width="13" height="13" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
                        Delivery Acceptance
                    </button>` : ''}
                    ${!r.delivery_accepted ? `<div class="iar-menu-divider"></div>
                    <button type="button" class="iar-menu-item" onclick="amp_closeMenus();amp_edit('${amp_escAttr(r.po_number)}')" title="Edit">
                        <svg width="13" height="13" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/></svg>
                        Edit
                    </button>` : ''}
                </div>
            </div>
        </td>`;
    }
}


// Actions dropdown of a row (fixed position, so the table's scrolling never clips it)
function amp_toggleMenu(btn) {
    const drop = btn.closest('.iar-menu').querySelector('.iar-menu-drop');
    const isOpen = drop.classList.contains('open');
    amp_closeMenus();
    if (isOpen) return;
    const r = btn.getBoundingClientRect();
    drop.style.top = (r.bottom + 4) + 'px';
    drop.style.right = (window.innerWidth - r.right) + 'px';
    drop.classList.add('open');
    btn.setAttribute('aria-expanded', 'true');
}
function amp_closeMenus() {
    document.querySelectorAll('.iar-menu-drop.open').forEach(d => d.classList.remove('open'));
    document.querySelectorAll('.iar-menu-trigger[aria-expanded="true"]').forEach(b => b.setAttribute('aria-expanded', 'false'));
}
document.addEventListener('click', e => { if (!e.target.closest('.iar-menu')) amp_closeMenus(); });
document.addEventListener('keydown', e => { if (e.key === 'Escape') amp_closeMenus(); });
document.addEventListener('scroll', amp_closeMenus, true);

// Open every item of the PO, with its delivery receipt number (Actions → View)
function amp_viewAll(i) {
    const r = amp_rows[i];
    if (!r) return;
    const money = v => Number(v || 0).toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    const dash = v => v ? amp_esc(v) : '—';
    const lines = r.receipts || [];
    const total = lines.reduce((s, ln) => s + Number(ln.total_amount || 0), 0);
    const vrow = (k, v) => `<div class="amp-vw-row"><div class="amp-vw-k">${k}</div><div class="amp-vw-v">${v}</div></div>`;
    const grid = (n, ...cells) => `<div style="display:grid;grid-template-columns:repeat(${n},minmax(0,1fr));column-gap:24px;">${cells.join('')}</div>`;
    $amp('amp-view-body').innerHTML = `
        <div class="amp-vw-card"><h4 class="amp-vw-card-title">Inspection and Acceptance Report</h4>
            ${grid(2, vrow('IAR No.', r.iar_number ? '<span class="amp-vw-code">' + amp_esc(r.iar_number) + '</span>' : '—'),
                      vrow('Total Amount', '<span class="amp-vw-num">₱' + money(total) + '</span>'),
                      vrow('Supplier', dash(r.vendor_name)),
                      vrow('RFA No.', dash(r.rfa_number)))}
            ${grid(2, vrow('P.O. No.', dash(r.po_number)), vrow('P.O. Date', dash(r.po_date)),
                      vrow('S.I. No.', dash(r.si_number)), vrow('S.I. Date', dash(r.si_date)))}
            ${vrow('Requisitioning Office/Dept', dash(r.requesting_office))}
        </div>
        <div class="amp-vw-card"><h4 class="amp-vw-card-title">Delivery Receipts</h4><div class="amp-vw-tblwrap">
        <table class="amp-v-table">
            <thead><tr><th style="width:40px;"></th><th>Delivery Date</th><th>Delivery Receipt</th><th style="text-align:right;">Total Amount</th></tr></thead>
            <tbody>${lines.map(ln => {
                const items = ln.items || [];
                const has   = items.length > 0;
                // a delivery receipt with items gets a dropdown arrow; its items open in the row below
                return `<tr>
                    <td>${has ? '<button type="button" class="amp-v-toggle" onclick="amp_toggleItems(this)" aria-expanded="false" title="Show items">&#9656;</button>' : ''}</td>
                    <td style="white-space:nowrap;">${dash(ln.delivery_date)}</td>
                    <td>${dash(ln.dr_number)}${has ? '<span class="amp-v-count">' + items.length + (items.length === 1 ? ' item' : ' items') + '</span>' : ''}</td>
                    <td style="text-align:right;white-space:nowrap;">${money(ln.total_amount)}</td>
                </tr>${has ? `<tr class="amp-v-sub" style="display:none;"><td></td><td colspan="3">
                    <table class="amp-v-table amp-v-inner">
                        <thead><tr><th>Description - Item</th><th>Serial No.</th><th>Prop. No.</th><th style="text-align:right;">Amount</th></tr></thead>
                        <tbody>${items.map(it => `<tr>
                            <td style="white-space:pre-wrap;">${dash(it.description)}</td>
                            <td>${dash(it.serial_no)}</td>
                            <td>${dash(it.property_no)}</td>
                            <td style="text-align:right;white-space:nowrap;">${it.amount ? money(it.amount) : '—'}</td></tr>`).join('')}</tbody>
                    </table></td></tr>` : ''}`;
            }).join('')}</tbody>
            <tfoot><tr><td colspan="3" style="text-align:right;">Total</td><td style="text-align:right;">${money(total)}</td></tr></tfoot>
        </table></div></div>`;
    $amp('amp-view-card').classList.remove('amp-wide', 'u-modal-2xl'); $amp('amp-view-card').classList.add('u-modal-xl');
    $amp('amp-view-title').textContent = 'Actual Delivery';
    $amp('amp-view-ref').textContent = r.iar_number || '';
    $amp('amp-view-overlay').classList.add('open');
}

// Actual Delivery: open / close the items of a delivery receipt (the row right below it)
function amp_toggleItems(btn) {
    const row = btn.closest('tr')?.nextElementSibling;
    if (!row || !row.classList.contains('amp-v-sub')) return;
    const open = row.style.display === 'none';
    row.style.display = open ? '' : 'none';
    btn.setAttribute('aria-expanded', open ? 'true' : 'false');
    btn.title = open ? 'Hide items' : 'Show items';
    btn.innerHTML = open ? '&#9662;' : '&#9656;';
}

/* ── Pro-forma JEV: one tab per delivery receipt ───────────── */
let amp_pf = { po: '', iar: '', rc: '', receipts: [], kind: 'po', id: 0 };   // kind 'infra' = the Infrastructure tab's pro-forma (one receipt = the record; id = its swa_id)
let amp_books = null;                                          // fims.books, loaded once (GET /books/all) for the pro-forma's Book picker

async function amp_loadBooks() {
    if (amp_books) return amp_books;
    try {
        const res  = await fetch(AMP_API.replace(/\/po-dr$/, '') + '/books/all', { credentials: 'same-origin', headers: amp_authHeaders() });
        const json = await res.json();
        amp_books = json.success ? (json.data || []) : [];
    } catch (e) { amp_books = []; }
    return amp_books;
}

async function amp_proforma(poNumber) {
    window.PagePreloader?.show();
    try {
        const res  = await fetch(`${AMP_API}/proforma?po_number=${encodeURIComponent(poNumber)}`, { credentials: 'same-origin', headers: amp_authHeaders() });
        const json = await res.json();
        if (!json.success) throw new Error(json.message || 'Failed to load the pro-forma.');
        await amp_loadBooks();
        amp_pf = { po: json.data.po_number, iar: json.data.iar_number || '', rc: json.data.requesting_rc_id || '', receipts: (json.data.receipts || []).map(r => ({ ...r, rfa_number: json.data.rfa_number || '' })), kind: 'po', id: 0 };
        // A delivery receipt whose pro-forma was already submitted is READ-ONLY and shows what was submitted (the JEV's own book,
        // particulars and lines), not the original pro-forma. If the JEV cannot be read, the pro-forma rows are shown (still locked).
        await Promise.all(amp_pf.receipts.filter(r => r.jev_id).map(async r => {
            try {
                const jr = await fetch(AMP_API.replace(/\/po-dr$/, '') + '/voucher/journal-entry/' + encodeURIComponent(r.jev_id), { credentials: 'same-origin', headers: amp_authHeaders() });
                const jj = await jr.json();
                if (!jj.success) return;
                r.jev_status = jj.data.jev_status || '';
                r.jev_date   = jj.data.jev_date || '';                 // printed with the JEV number
                r.draft = {
                    rows: (jj.data.lines || []).map(l => ({ code: l.account_code, title: l.account_title || '', debit: Number(l.debit) || 0, credit: Number(l.credit) || 0 })),
                    book: jj.data.book_id || '', particulars: jj.data.particulars || '',
                };
            } catch (e) { /* keep the pro-forma rows */ }
        }));
        amp_renderProforma(0);
        $amp('amp-view-card').classList.add('amp-wide', 'u-modal-2xl'); $amp('amp-view-card').classList.remove('u-modal-xl');
        $amp('amp-view-title').textContent = 'Pro-forma JEV';
        $amp('amp-view-ref').textContent = amp_pf.iar || '';
        $amp('amp-view-overlay').classList.add('open');
    } catch (e) {
        amp_toast(e.message, 'error');
    } finally {
        window.PagePreloader?.hide();
    }
}

/* The pro-forma of one delivery receipt, built from that DR's stored account lines (line_transaction.lines): each line is a
   debit, and the DR total is credited to Accounts Payable. Every row can be edited — the account, and either a debit or a
   credit amount — and rows can be added / removed, in a draft kept per delivery receipt (tab). The total debit and the total
   credit may NOT exceed the DR's total amount: Submit is disabled while either does. The two totals must also be EQUAL (balanced). Nothing is saved yet. */
function amp_pfDraft(rc) {
    if (!rc.draft) {
        rc.draft = {
            rows: rc.rows.map(r => ({ code: r.account_code, title: r.account_title || '', debit: Number(r.debit) || 0, credit: Number(r.credit) || 0 })),
            // fims.books.book_id, required to submit — defaults to Main Office (book 1) until the user picks another
            book: String((amp_books || []).find(b => String(b.book_id) === '1' || b.book_code === 'MAIN-OFFICE')?.book_id ?? ''),
            particulars: rc.particulars || ('To record the delivery of ' + rc.dr_number + ' (PO ' + amp_pf.po + ')'),   // pre-filled sentence, editable
        };
        if (!rc.draft.rows.length) rc.draft.rows.push({ code: '', title: '', debit: 0, credit: 0 });
    }
    return rc.draft;
}

function amp_pfTotals(rc) {
    const d = amp_pfDraft(rc);
    const cents = k => Math.round(d.rows.reduce((t, r) => t + (Number(r[k]) || 0), 0) * 100);
    return { debit: cents('debit'), credit: cents('credit') };
}

function amp_renderProforma(active) {
    const rc = amp_pf.receipts[active];
    if (!rc) { $amp('amp-view-body').innerHTML = '<p>No delivery receipts.</p>'; return; }
    const d   = amp_pfDraft(rc);
    const num = v => Number(v || 0).toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    const lbl = r => r.code ? r.code + (r.title ? ' - ' + r.title : '') : '';
    const infra = amp_pf.kind === 'infra';
    const rowHtml = (r, i) => `<div class="amp-jev-row amp-pf-row" data-i="${i}">
            <div class="amp-jev-c1">
                <div class="amp-combo"><input type="text" class="amp-input amp-pf-acct" placeholder="Search account code or title" value="${amp_attrEsc(lbl(r))}"
                        data-code="${amp_attrEsc(r.code)}" data-label="${amp_attrEsc(lbl(r))}"><div class="amp-combo-list"></div></div>
                <button type="button" class="amp-link-danger amp-pf-del" title="Remove row"${d.rows.length < 2 ? ' disabled' : ''}>&times;</button>
            </div>
            <div class="amp-jev-amt"><span>${i === 0 ? '₱' : ''}</span><input type="text" inputmode="decimal" class="amp-input amp-pf-debit" placeholder="0.00" value="${Number(r.debit) > 0 ? amp_attrEsc(num(r.debit)) : ''}"></div>
            <div class="amp-jev-amt"><span></span><input type="text" inputmode="decimal" class="amp-input amp-pf-credit" placeholder="0.00" value="${Number(r.credit) > 0 ? amp_attrEsc(num(r.credit)) : ''}"></div>
        </div>`;
    const tab = (r, i) => `<button type="button" class="amp-tab${i === active ? ' active' : ''}" onclick="amp_renderProforma(${i})">${amp_esc(r.dr_number || '—')}</button>`;
    const vrow = (k, v) => `<div class="amp-vw-row"><div class="amp-vw-k">${k}</div><div class="amp-vw-v">${v}</div></div>`;
    $amp('amp-view-body').innerHTML = `
        <div class="amp-vw-card"><h4 class="amp-vw-card-title">${infra ? 'Infrastructure Record' : 'Delivery Receipt'}</h4>
            ${vrow(infra ? 'SWA Number' : 'IAR Number',amp_pf.iar ? '<span class="amp-vw-code">' + amp_esc(amp_pf.iar) + '</span>' : '—')}
            ${infra ? vrow('RFA Number', amp_esc(amp_pf.po)) + vrow('Regional Office/District Office', amp_esc(rc.office || '—')) + vrow('Project Code', amp_esc(rc.project_code || '—')) + vrow('Project Name', amp_esc(rc.project || '—')) + vrow('Program', amp_esc(rc.program || '—')) + vrow('Location', amp_esc(rc.location || '—')) + vrow('Contractor', amp_esc(rc.contractor || '—')) : vrow('Delivery Receipt No.', amp_esc(rc.dr_number))}
            ${infra ? '' : vrow('Total Amount', '<span class="amp-vw-num">₱' + num(rc.total) + '</span>')}
        </div>
        <div class="amp-vw-card"><h4 class="amp-vw-card-title">Pro-forma JEV</h4>
        ${infra ? '' : '<div class="amp-tabs">' + amp_pf.receipts.map(tab).join('') + '</div>'}
        <div style="margin-top:14px;">
            <div class="amp-row c2" style="margin-bottom:12px;">
                <div class="amp-group">
                    <label class="amp-label" for="amp-pf-book">Book <span class="req">*</span></label>
                    <select id="amp-pf-book" class="amp-input"><option value="">Select a book…</option>${(amp_books || []).map(b => `<option value="${amp_attrEsc(b.book_id)}"${String(d.book) === String(b.book_id) ? ' selected' : ''}>${amp_esc(b.name)}</option>`).join('')}</select>
                </div>
            </div>
            <div class="amp-group">
                <label class="amp-label" for="amp-pf-particulars">Particulars <span class="opt">(optional)</span></label>
                <textarea id="amp-pf-particulars" class="amp-input" rows="2" placeholder="Particulars of the entry">${amp_esc(d.particulars)}</textarea>
            </div>
        </div>
        <div class="amp-pf-top"><button type="button" class="amp-add-btn" id="amp-pf-add">+ Add row</button></div>
        <div class="amp-jev">
            <div class="amp-jev-head">
                <div class="amp-jev-h">Account Code - Account Name</div>
                <div class="amp-jev-h amp-jev-ctr">Debit (₱)</div>
                <div class="amp-jev-h amp-jev-ctr">Credit (₱)</div>
            </div>
            ${d.rows.map(rowHtml).join('')}
            <div class="amp-jev-row amp-jev-total">
                <div class="amp-jev-c1" style="gap:10px;">Total <span class="amp-jev-pill bad" id="amp-pf-pill" style="display:none;padding:4px 10px;font-size:11px;text-transform:none;letter-spacing:0;">&#10006; Exceeds DR total</span></div>
                <div class="amp-jev-amt"><span>₱</span><span id="amp-pf-tot-debit">0.00</span></div>
                <div class="amp-jev-amt"><span>₱</span><span id="amp-pf-tot-credit">0.00</span></div>
            </div>
        </div>
        <div class="amp-pf-bar">
            <span class="amp-pf-msg" id="amp-pf-msg"></span>
        </div>
        <div class="amp-jev-actions">
            <button type="button" class="nha-btn-act" style="margin-right:8px;" onclick="amp_printProformaJev(${active})" title="Print this pro-forma JEV (the rows as edited)">Print JEV</button>
            <button type="button" class="amp-jev-btn" id="amp-pf-submit" onclick="amp_submitJev(${active})">Submit</button>
        </div></div>`;

    // Book / Particulars are kept in this delivery receipt's draft
    $amp('amp-pf-book').addEventListener('change', e => { d.book = e.target.value; });
    $amp('amp-pf-particulars').addEventListener('input', e => { d.particulars = e.target.value; });

    // wire the editable rows
    document.querySelectorAll('#amp-view-body .amp-pf-row').forEach(el => {
        const i = Number(el.dataset.i), row = d.rows[i];
        amp_pfCombo(el.querySelector('.amp-combo'), acc => { row.code = acc.account_code; row.title = acc.account_title; amp_pfRefresh(active); });
        const deb = el.querySelector('.amp-pf-debit'), cre = el.querySelector('.amp-pf-credit');
        // a row is either a debit or a credit: typing in one clears the other
        deb.addEventListener('input', () => { deb.value = amp_liveFmt(deb.value, true); row.debit = parseFloat(amp_unfmt(deb.value)) || 0; if (deb.value) { cre.value = ''; row.credit = 0; } amp_pfRefresh(active); });
        cre.addEventListener('input', () => { cre.value = amp_liveFmt(cre.value, true); row.credit = parseFloat(amp_unfmt(cre.value)) || 0; if (cre.value) { deb.value = ''; row.debit = 0; } amp_pfRefresh(active); });
        deb.addEventListener('blur', () => { if (deb.value) deb.value = amp_fmtMoney(amp_unfmt(deb.value)); });
        cre.addEventListener('blur', () => { if (cre.value) cre.value = amp_fmtMoney(amp_unfmt(cre.value)); });
        el.querySelector('.amp-pf-del').addEventListener('click', () => { d.rows.splice(i, 1); amp_renderProforma(active); });
    });
    $amp('amp-pf-add').addEventListener('click', () => {
        d.rows.push({ code: '', title: '', debit: 0, credit: 0 });
        amp_renderProforma(active);
        const all = document.querySelectorAll('#amp-view-body .amp-pf-acct');
        all[all.length - 1]?.focus();
    });
    amp_pfRefresh(active);
}

/* null when the pro-forma can be submitted, else { text, hard, pill, submitOnly } — hard = shown as a red pill (exceeds the DR total);
   submitOnly = not shown while editing: it is only reported, as a SweetAlert warning, when Submit is clicked (not balanced) */
function amp_pfError(rc) {
    const d = amp_pfDraft(rc);
    const t = amp_pfTotals(rc);
    const cap = Math.round((Number(rc.total) || 0) * 100);
    if (d.rows.some(r => !r.code || !((Number(r.debit) > 0) || (Number(r.credit) > 0)))) return { text: 'Choose an account code and enter a debit or a credit amount for every row.', hard: false };
    if (amp_pf.kind !== 'infra' && (t.debit > cap || t.credit > cap)) {   // an infrastructure pro-forma is not limited to the record's amount: the user enters it
        const f = c => (c / 100).toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
        return { text: 'The total (₱' + f(Math.max(t.debit, t.credit)) + ') exceeds the total amount of this ' + (amp_pf.kind === 'infra' ? 'IAR' : 'delivery receipt') + ' (₱' + f(cap) + ').', hard: true, pill: amp_pf.kind === 'infra' ? '&#10006; Exceeds IAR total' : '&#10006; Exceeds DR total' };
    }
    if (t.debit !== t.credit) {                     // a journal entry must balance
        const f = c => (c / 100).toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
        return { text: 'Not balanced: total debit ₱' + f(t.debit) + ' and total credit ₱' + f(t.credit) + ' are not equal (difference ₱' + f(Math.abs(t.debit - t.credit)) + ').', submitOnly: true };
    }
    return null;
}

/* Updates the totals, the warning and the Submit button without redrawing (the inputs keep their focus) */
function amp_pfRefresh(active) {
    const rc = amp_pf.receipts[active];
    if (!rc) return;
    const money = v => Number(v || 0).toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    const t = amp_pfTotals(rc);
    const set = (id, text) => { const el = $amp(id); if (el) el.textContent = text; };
    set('amp-pf-tot-debit', money(t.debit / 100));
    set('amp-pf-tot-credit', money(t.credit / 100));
    const err = amp_pfError(rc), msg = $amp('amp-pf-msg'), pill = $amp('amp-pf-pill');
    if (pill) { pill.innerHTML = err && err.pill ? err.pill : ''; pill.style.display = err && err.hard ? '' : 'none'; }   // warning pill: exceeds DR total / not balanced
    if (msg) {
        msg.textContent = err && !err.hard && !err.submitOnly ? err.text : '';           // grey: an incomplete row
        msg.classList.add('muted');
    }
    const btn = $amp('amp-pf-submit');
    if (btn) btn.disabled = !!err && !err.submitOnly;                                  // "not balanced" is reported on click, so the button stays enabled
    if (rc.jev_no) {                                                                    // already submitted as a JEV: it cannot be submitted again
        if (btn) { btn.disabled = true; btn.textContent = 'Submitted'; }
        if (msg) { msg.innerHTML = 'Submitted as Journal Entry Voucher <strong>' + amp_esc(rc.jev_no) + '</strong>' + (rc.jev_status ? ' (' + amp_esc(String(rc.jev_status).replace(/_/g, ' ').toLowerCase()) + ')' : '') + ' — read-only. <a href="JournalEntryVoucher">Open Journal Entry Vouchers</a>'; msg.classList.add('muted'); }
        ['amp-pf-book', 'amp-pf-particulars'].forEach(id => { const el = $amp(id); if (el) el.disabled = true; });
        document.querySelectorAll('#amp-view-body .amp-pf-row input').forEach(el => { el.disabled = true; });
        // nothing left to edit or submit: no Add row, Submit or remove (×) buttons — only Print JEV remains
        ['amp-pf-add', 'amp-pf-submit'].forEach(id => { const el = $amp(id); if (el) el.style.display = 'none'; });
        document.querySelectorAll('#amp-view-body .amp-pf-del').forEach(el => { el.style.display = 'none'; });
    }
}

// Submit the pro-forma as a Journal Entry Voucher — the same call as the Journal Entry Vouchers page's "Add JEV"
// (POST /voucher/journal-entry/add, journal-entry-voucher.php jaf_save): a standalone JEV saved as DRAFT, which Accounting then
// sends along that page's review chain. Date = the delivery date, fiscal year = its year, lines = the rows as edited (each line
// carries the PO's responsibility center), Book and Particulars from the form above. Only Accounting staff may prepare a JEV
// (the API refuses anyone else and says so).
async function amp_submitJev(active) {
    const rc = amp_pf.receipts[active];
    if (!rc) return;
    const err = amp_pfError(rc);
    if (err && err.submitOnly) {                              // not balanced: a SweetAlert warning (the app loads SweetAlert2 globally)
        if (window.Swal) {
            window.Swal.fire({ icon: 'warning', title: 'Not balanced', text: err.text, confirmButtonText: 'OK', confirmButtonColor: '#0f2045', customClass: { container: 'amp-swal' } });
        } else {
            amp_toast(err.text, 'warning');
        }
        return;
    }
    if (err) { amp_toast(err.text, 'error'); return; }

    const d = amp_pfDraft(rc);
    if (!d.book) { amp_toast('Select a Book before submitting.', 'warning'); $amp('amp-pf-book')?.focus(); return; }
    const confirmText = 'It is submitted for approval right away (Section Chief review).';
    if (window.Swal) {
        const ok = await window.Swal.fire({
            icon: 'question', title: 'Submit the Journal Entry Voucher for ' + rc.dr_number + '?', text: confirmText,
            showCancelButton: true, confirmButtonText: 'Submit', cancelButtonText: 'Cancel',
            confirmButtonColor: '#0f2045', customClass: { container: 'amp-swal' },
        });
        if (!ok.isConfirmed) return;
    } else if (!confirm('Submit the Journal Entry Voucher for ' + rc.dr_number + '? ' + confirmText)) {
        return;
    }

    const date = /^\d{4}-\d{2}-\d{2}$/.test(String(rc.delivery_date || '')) ? rc.delivery_date : new Date().toISOString().slice(0, 10);
    const infra = amp_pf.kind === 'infra';
    const body = {
        ...(infra ? { id: amp_pf.id } : { po_number: amp_pf.po, dr_number: rc.dr_number }),
        jev_date          : date,
        fiscal_yr         : date.slice(0, 4),
        book_id           : d.book,
        jev_classification: 'REGULAR',
        particulars       : (d.particulars || '').trim() || rc.particulars || ('To record the delivery of ' + rc.dr_number + ' (PO ' + amp_pf.po + ')'),
        lines             : d.rows.map(r => ({ account_code: r.code, rc_id: amp_pf.rc || '', debit: Number(r.debit) || 0, credit: Number(r.credit) || 0 })),
    };
    const btn = $amp('amp-pf-submit');
    if (btn) btn.disabled = true;
    window.PagePreloader?.show();
    try {
        const res  = await fetch((infra ? AMP_API.replace(/\/po-dr$/, '/infra-iar') : AMP_API) + '/proforma-submit', {
            method: 'POST', credentials: 'same-origin',
            headers: amp_authHeaders({ 'Content-Type': 'application/json' }), body: JSON.stringify(body),
        });
        const json = await res.json();
        if (!json.success) throw new Error((json.errors?.length ? json.errors.join('\n') : null) || json.message || 'Failed to submit the Journal Entry Voucher.');
        rc.jev_no = json.data?.jev_no || 'saved';                // this delivery receipt can no longer be submitted
        amp_toast(json.message || ('Journal Entry Voucher submitted for ' + rc.dr_number + ' for approval.'), 'success');
        $amp('amp-view-overlay').classList.remove('open');
        window.location.href = 'JournalEntryVoucher';              // continue on the Journal Entry Vouchers page
    } catch (e) {
        amp_toast(e.message, 'error');
        if (btn) btn.disabled = false;
    } finally {
        window.PagePreloader?.hide();
    }
}

/* ── Print (the shared print preview, included at the end) ─── */

// Print JEV (pro-forma view) → the JEV form for the delivery receipt on screen, with the rows as edited (its draft).
function amp_printProformaJev(active) {
    const rc = amp_pf.receipts[active];
    if (!rc) return;
    prp_open(prp_jevFromProforma(amp_pf.po, rc), { type: 'JEV' });
    $amp('amp-view-overlay').classList.remove('open');          // close the Pro-forma window; the print preview takes over
}

/* Searchable account code dropdown of a pro-forma row (GET /po-dr/accounts?search=): only an account picked from the list is kept */
function amp_pfCombo(wrap, onPick) {
    const input = wrap.querySelector('.amp-pf-acct'), list = wrap.querySelector('.amp-combo-list');
    let typed = false, timer = null, seq = 0, hits = [];
    const label = a => a.account_code + ' - ' + a.account_title;
    const render = () => {
        list.innerHTML = hits.length
            ? hits.map((a, i) => '<div class="amp-combo-opt' + (a.account_code === input.dataset.code ? ' active' : '') + '" data-i="' + i + '">' + amp_textEsc(label(a)) + '</div>').join('')
            : '<div class="amp-combo-empty">No matching account code</div>';
    };
    const load = async () => {
        const mine = ++seq;
        try {
            const q    = typed ? input.value.trim() : '';
            const res  = await fetch(AMP_API + '/accounts?search=' + encodeURIComponent(q), { credentials: 'same-origin', headers: amp_authHeaders() });
            const json = await res.json();
            if (mine !== seq) return;
            hits = json.success ? (json.data || []) : [];
        } catch (e) { if (mine !== seq) return; hits = []; }
        render();
    };
    const open = () => { wrap.classList.add('open'); render(); load(); };
    const pick = a => {
        input.value = input.dataset.label = label(a);
        input.dataset.code = a.account_code;
        typed = false;
        wrap.classList.remove('open');
        onPick(a);
    };
    input.addEventListener('focus', () => { typed = false; input.select(); open(); });
    input.addEventListener('click', () => { if (!wrap.classList.contains('open')) open(); });
    input.addEventListener('input', () => { typed = true; wrap.classList.add('open'); clearTimeout(timer); timer = setTimeout(load, 250); });
    list.addEventListener('mousedown', e => {
        const opt = e.target.closest('.amp-combo-opt');
        if (!opt) return;
        e.preventDefault();
        pick(hits[Number(opt.dataset.i)]);
    });
    input.addEventListener('keydown', e => {
        if (e.key === 'Escape') wrap.classList.remove('open');
        if (e.key === 'Enter' && wrap.classList.contains('open')) { e.preventDefault(); if (hits[0]) pick(hits[0]); }
    });
    input.addEventListener('blur', () => {
        wrap.classList.remove('open');
        typed = false;
        if (input.value !== (input.dataset.label || '')) input.value = input.dataset.label || '';
    });
}

/* ── Pagination ────────────────────────────────────────────── */
function amp_renderPagination(p) {
    const { current_page = 1, last_page = 1, total = 0, per_page = AMP_PAGE_SIZE } = p;
    $amp('amp-from').textContent  = total > 0 ? (current_page - 1) * per_page + 1 : 0;
    $amp('amp-to').textContent    = total > 0 ? Math.min(current_page * per_page, total) : 0;
    $amp('amp-total').textContent = total;

    const container = $amp('amp-pagination');
    if (last_page <= 1) { container.innerHTML = ''; return; }
    const pages = [];
    for (let i = Math.max(1, current_page - 2); i <= Math.min(last_page, current_page + 2); i++) {
        pages.push(`<button class="nha-pag-btn${i === current_page ? ' active' : ''}" onclick="amp_goTo(${i})">${i}</button>`);
    }
    container.innerHTML =
        `<button class="nha-pag-btn${current_page === 1 ? ' disabled' : ''}" onclick="amp_goTo(${current_page - 1})">‹</button>` +
        pages.join('') +
        `<button class="nha-pag-btn${current_page === last_page ? ' disabled' : ''}" onclick="amp_goTo(${current_page + 1})">›</button>`;
}
function amp_goTo(page) { if (page < 1) return; amp_page = page; amp_load(); }

/* ── Modal ─────────────────────────────────────────────────── */
function amp_openModal(mode, row = null, addDelivery = false) {   // addDelivery: another delivery receipt on a PO that already has an IAR (PO + IAR number locked)
    amp_hideErr();
    $amp('amp-mode').value = mode;
    $amp('amp-orig-po').value = row?.po_number || '';        // the PO is addressed by its current PO number
    $amp('amp-modal-title').textContent = mode === 'edit' ? 'Edit PO Record' : (addDelivery ? 'Add Deliveries' : 'Add PO Record');
    amp_setPoValue(row);                                     // PO picker + office / supplier / PO date / PO amount (form/dr-module-form.php)
    // IAR number (typed by the user) and the Sales Invoice details live on the PO's IAR
    $amp('amp-iar-number').value = row?.iar_number || '';
    $amp('amp-si-number').value  = row?.si_number || '';
    $amp('amp-si-date').value    = row?.si_date || '';
    amp_initDrForm(row);                                      // one delivery receipt: DR no./date, balanced entries (form/dr-module-form.php)
    // When editing, the IAR number, DR number and delivery date identify the record: shown but not editable.
    // Adding a delivery to an existing PO: the PO and its IAR number are fixed (the DR number and date are new).
    ['amp-iar-number', 'amp-dr-number', 'amp-dr-date'].forEach(id => {
        const el = $amp(id), lock = mode === 'edit' || (addDelivery && id === 'amp-iar-number');
        el.readOnly = lock;
        el.style.background = lock ? 'var(--afims-surface-subtle, #F4F7FA)' : '';
        el.style.pointerEvents = lock ? 'none' : '';   // also blocks the date picker
        el.tabIndex = lock ? -1 : 0;
    });
    const poEl = $amp('amp-po-number');
    poEl.style.background = addDelivery ? 'var(--afims-surface-subtle, #F4F7FA)' : '';
    poEl.style.cursor = addDelivery ? 'not-allowed' : '';
    if (addDelivery) {
        poEl.readOnly = true;                                  // the PO cannot be changed
        amp_prefillEntries(row);                               // the RFA's lines, limited to what is left on the PO
    }
    $amp('amp-overlay').classList.add('open');
    if (mode === 'add') (addDelivery ? $amp('amp-dr-number') : poEl).focus();
}

/* Actions → Delivery Acceptance: sets delivery_accepted = TRUE on the PO's IAR (one-way; no more deliveries can be added afterwards) */
async function amp_acceptDelivery(i) {
    const r = amp_rows[i];
    if (!r) return;
    if (!window.Swal || typeof window.Swal.fire !== 'function') { amp_toast('The dialog could not be opened. Reload the page and try again.', 'error'); return; }
    const row = (label, value) => '<div style="display:flex;gap:12px;padding:6px 0;border-bottom:1px solid #eef0f4;"><div style="width:130px;flex:none;color:#6b7280;font-size:13px;">'
        + label + '</div><div style="flex:1;font-size:14px;white-space:pre-wrap;word-break:break-word;">' + value + '</div></div>';
    if (r.delivery_accepted) {                               // already accepted: show the details (read-only)
        await window.Swal.fire({
            title: 'Delivery Acceptance', width: 520, confirmButtonText: 'Close', confirmButtonColor: '#6B7280',
            customClass: { container: 'amp-swal' },
            html: '<div style="text-align:left;">'
                + row('Date', amp_esc(r.delivery_accepted_at || '—'))
                + row('Inspected By', amp_esc(r.inspected_by || '—'))
                + row('Subjected To', amp_esc(r.subject_to || '—'))
                + row('Inspection Notes', amp_esc(r.inspection_notes || '—')) + '</div>',
        });
        return;
    }
    const today = new Date().toISOString().slice(0, 10), poNumber = r.po_number;
    const field = 'width:100%;box-sizing:border-box;padding:8px 10px;border:1px solid #d1d5db;border-radius:6px;font-size:14px;';
    const ro = field + 'background:#f4f7fa;color:#5b5e73;';
    const res0 = await window.Swal.fire({
        title: 'Delivery Acceptance', width: 520, showCancelButton: true, focusConfirm: false,
        confirmButtonText: 'Submit', cancelButtonText: 'Cancel', confirmButtonColor: '#16A34A', cancelButtonColor: '#6B7280',
        reverseButtons: true, customClass: { container: 'amp-swal' },
        html: '<div style="text-align:left;">'
            + '<label style="font-size:13px;color:#6b7280;">Date</label><input style="' + ro + '" value="' + today + '" readonly tabindex="-1">'
            + '<label style="font-size:13px;color:#6b7280;display:block;margin-top:10px;">Subject to ICS/PAR <span style="color:#DC3545;">*</span></label>'
            + '<input id="amp-acc-subject" list="amp-acc-subject-list" maxlength="100" style="' + field + '" placeholder="ICS or PAR"><datalist id="amp-acc-subject-list"><option value="ICS"><option value="PAR"></datalist>'
            + '<label style="font-size:13px;color:#6b7280;display:block;margin-top:10px;">Inspection Notes <span style="color:#9ca3af;">(optional)</span></label>'
            + '<textarea id="amp-acc-notes" rows="3" maxlength="2000" style="' + field + 'resize:vertical;"></textarea>'
            + '<div class="amp-cf-warn" style="margin-top:12px;"><span>&#9888;</span><span>After this, no more delivery receipts can be added to this PO and the record can no longer be edited.</span></div></div>',
        preConfirm: () => {
            const subject = document.getElementById('amp-acc-subject').value.trim();
            if (!subject) { window.Swal.showValidationMessage('Subject to ICS/PAR is required.'); return false; }
            return { subject_to: subject, inspection_notes: document.getElementById('amp-acc-notes').value.trim() };
        },
    });
    if (!res0.isConfirmed) return;
    window.PagePreloader?.show();
    try {
        const res  = await fetch(`${AMP_API}/accept-delivery`, {
            method: 'POST', credentials: 'same-origin',
            headers: amp_authHeaders({ 'Content-Type': 'application/json' }),
            body: JSON.stringify({ po_number: poNumber, ...res0.value }),
        });
        const json = await res.json();
        if (!json.success) throw new Error(json.message || 'Failed to accept the delivery.');
        amp_toast(json.message || 'Delivery accepted.', 'success');
        amp_load();
    } catch (e) {
        amp_toast(e.message, 'error');
    } finally {
        window.PagePreloader?.hide();
    }
}

/* Actions → Add Deliveries: another delivery receipt on a PO that already has an IAR (offered while the PO balance is above 0) */
async function amp_addDelivery(poNumber) {
    window.PagePreloader?.show();
    try {
        const res  = await fetch(`${AMP_API}/read?po_number=${encodeURIComponent(poNumber)}`, { credentials: 'same-origin', headers: amp_authHeaders() });
        const json = await res.json();
        if (!json.success) throw new Error(json.message || 'Failed to load record.');
        if (!(Number(json.data.balance) > 0)) throw new Error('This PO has no balance left.');
        if (json.data.delivery_accepted) throw new Error('The delivery of this PO was already accepted.');
        amp_openModal('add', json.data, true);
    } catch (e) {
        amp_toast(e.message, 'error');
    } finally {
        window.PagePreloader?.hide();
    }
}

function amp_closeModal() {
    $amp('amp-overlay').classList.remove('open');
    $amp('amp-form').reset();
    $amp('amp-entries').innerHTML = '';
    amp_hideErr();
}

function amp_showErr(msg) { const el = $amp('amp-err'); el.textContent = msg; el.style.display = 'block'; }
function amp_hideErr() { $amp('amp-err').style.display = 'none'; }

async function amp_edit(poNumber) {
    window.PagePreloader?.show();
    try {
        const res  = await fetch(`${AMP_API}/read?po_number=${encodeURIComponent(poNumber)}`, { credentials: 'same-origin', headers: amp_authHeaders() });
        const json = await res.json();
        if (!json.success) throw new Error(json.message || 'Failed to load record.');
        amp_openModal('edit', json.data);
    } catch (e) {
        amp_toast(e.message, 'error');
    } finally {
        window.PagePreloader?.hide();
    }
}

async function amp_save(ev) {
    ev.preventDefault();
    amp_hideErr();
    const mode = $amp('amp-mode').value;
    const orig = $amp('amp-orig-po').value;
    const payload = {
        po_number : $amp('amp-po-number').value.trim(),
        iar_number: $amp('amp-iar-number').value.trim(),      // typed by the user (required, unique)
        si_number : $amp('amp-si-number').value.trim(),       // saved on the PO's IAR (fims.inspection_acceptance_report)
        si_date   : $amp('amp-si-date').value,
        dr        : amp_collectDr(),                          // ONE delivery receipt (defined in form/dr-module-form.php)
    };
    const bad = amp_drError();                                 // can't submit while the entry is not balanced
    if (bad) { amp_showErr(bad); return; }

    $amp('amp-save').disabled = true;
    window.PagePreloader?.show();
    try {
        const url    = mode === 'edit' ? `${AMP_API}/update?po_number=${encodeURIComponent(orig)}` : `${AMP_API}/add`;
        const res    = await fetch(url, {
            method: mode === 'edit' ? 'PUT' : 'POST',
            credentials: 'same-origin',
            headers: amp_authHeaders({ 'Content-Type': 'application/json' }),
            body: JSON.stringify(payload),
        });
        const json = await res.json();
        if (!json.success) throw new Error(json.message || 'Failed to save.');

        amp_toast(json.message || 'Saved.', 'success');
        amp_closeModal();
        amp_load();
        amp_loadFilterOptions();                               // a new PO can bring a new office / supplier
    } catch (e) {
        amp_showErr(e.message);
        amp_updateTotals();                                    // re-enables Save only while the entry is balanced
    } finally {
        window.PagePreloader?.hide();
    }
}

/* ── Helpers ───────────────────────────────────────────────── */
function amp_esc(text) {
    if (text === null || text === undefined || text === '') return '';
    const d = document.createElement('div');
    d.textContent = text;
    return d.innerHTML;
}
function amp_escAttr(text) {
    return String(text ?? '').replace(/\\/g, '\\\\').replace(/'/g, "\\'").replace(/"/g, '&quot;');
}

function amp_toast(msg, type = 'info') {
    const colors = { success: '#16a34a', error: '#dc2626', warning: '#d97706', info: '#2563eb' };
    let wrap = document.getElementById('nha-toast-wrap');
    if (!wrap) {
        wrap = document.createElement('div');
        wrap.id = 'nha-toast-wrap';
        wrap.style.cssText = 'position:fixed;top:20px;right:20px;z-index:99999;display:flex;flex-direction:column;gap:8px;pointer-events:none;';
        document.body.appendChild(wrap);
    }
    const color = colors[type] || colors.info;
    const t = document.createElement('div');
    t.style.cssText = `display:flex;align-items:flex-start;gap:10px;padding:12px 14px;background:#fff;border-left:4px solid ${color};border-radius:8px;box-shadow:0 4px 16px rgba(0,0,0,.14);font-size:13px;color:#1e293b;min-width:260px;max-width:340px;pointer-events:auto;`;
    const span = document.createElement('span');
    span.style.flex = '1';
    span.textContent = msg;
    const x = document.createElement('button');
    x.innerHTML = '&times;';
    x.style.cssText = 'border:none;background:none;cursor:pointer;color:#A9AAB8;font-size:18px;line-height:1;padding:0 2px;';
    x.onclick = () => t.remove();
    t.append(span, x);
    wrap.appendChild(t);
    setTimeout(() => t.remove(), 4000);
}
</script>
<?php
// Print IAR / Print JEV → the shared print preview (prp_open + prp_iarPayload / prp_jevFromProforma).
include_once __DIR__ . '/readone/print-preview-readone.php';
?>
