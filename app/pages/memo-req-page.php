<?php

namespace PHPMaker2024\FIMS;

@session_start();
$_mrq_api = Config('API.FIMS_URL');

// WHICH memo requests this page lists. The page is hosted by one wrapper per kind of request, and each sets $alloc_type
// before including this file:
//   cba-memo-request-page.php      $alloc_type = 'CBA'
//   rfa-laa-memo-request-page.php  $alloc_type = 'RFA/LAA'      (both kinds, one list — there are no tabs any more)
// (budget_allocation.allocation_type). The list, its cards, the Vendor column and the form's Allocation Type all follow it.
// Included with no $alloc_type (the older MemoReqPage / BudgetAllocationForm views) it falls back to ?type=, then to CBA.
$_mrq_allowedTypes = ['CBA', 'RFA', 'LAA'];
$_mrq_rawType = isset($alloc_type) ? (string) $alloc_type : (string) ($_GET['type'] ?? '');
$_mrq_types = array_values(array_intersect(
    $_mrq_allowedTypes,
    array_map('trim', preg_split('/[\/,|]+/', strtoupper($_mrq_rawType)) ?: [])
));
if (!$_mrq_types) {
    $_mrq_types = ['CBA'];
}

// Who is looking: the logged-in user's office. uac.users gives the rc_id (that column only) and is joined to
// fims.responsibility_code for the RC itself — the same lookup as budget-req-page.php. The Financial Management
// Department (FMD: rc_code 35-074-0000000-032, rc_id 013 in this data) REVIEWS every office's memo requests, so for its
// users the list is the central one (every office, ?central=1), Edit and Delete are hidden, and each row gets a "Process"
// action (details + Approve / Return, readone/memo-process-readone.php). Everyone else sees their own office's requests —
// the API decides that from the logged-in user, not from anything sent here — and gets Edit and Delete on a Draft request
// (and Edit alone on one the FMD review Returned to them).
// FMD is recognised by its rc_code, NOT its rc_id (the id's format differs between datasets: "013" vs "RC-013"). Mirrors
// GlobalService::CENTRAL_REVIEW_RC_CODE, which the API checks again server-side (process() refuses anyone else).
// A SUPERADMIN (user level -1) has no restriction on the approving process: they get the Process action on every row and may
// endorse / approve / return at EVERY step of the chain, whatever their office and user level — while keeping Edit / Delete.
// Same people the API lets through (BudgetAllocationService::isSuperAdmin): the built-in administrator (user_id -1, no uac.users
// row) or a uac.users row whose user_level_id lists -1 ("-1,3"). NOT IsSysAdmin(), which only tracks PHPMaker's hardcoded admin
// login and is never true for a DB-authenticated user. Hiding a button here is cosmetic — the API is what enforces it.
$userid = CurrentUserID();
$_mrq_fmdRcCode = '35-074-0000000-032';
$_mrq_isFmd = false;
$_mrq_isAdmin = (int) $userid === -1;
$_mrq_hasOffice = false;   // the user has an office (uac.users.rc_id): an originating office or a Region — see MRQ_HAS_OFFICE
// Same "Budget Officer" uac.user_levels row budget-allocation-form.php's own $cbaIsBudgetOfficer checks (the
// Requirements Checklist's FMD Check column there) — used here to scope "Print CBA" to the Budget Officer (or
// a superadmin) specifically, narrower than MRQ_IS_FMD (any FMD user at any review step).
$_mrq_isBudgetOfficer = false;
try {
    // LEFT JOIN: a superadmin may have no office (rc_id) — the user row is still needed for its user_level_id
    $_mrq_rc = ExecuteRow(
        'SELECT u.user_level_id, rc.rc_id, rc.rc_code, rc.rc_name FROM uac.users u '
        .'LEFT JOIN fims.responsibility_code rc ON rc.rc_id = u.rc_id WHERE u.user_id = '.(int) $userid,
        'DB'
    ) ?: null;
    $_mrq_isFmd = $_mrq_rc !== null && trim((string) ($_mrq_rc['rc_code'] ?? '')) === $_mrq_fmdRcCode;
    $_mrq_hasOffice = $_mrq_rc !== null && trim((string) ($_mrq_rc['rc_id'] ?? '')) !== '';
    if ($_mrq_rc !== null) {
        foreach (explode(',', (string) ($_mrq_rc['user_level_id'] ?? '')) as $_mrq_level) {
            $_mrq_level = trim($_mrq_level);
            if ($_mrq_level === '-1') {
                $_mrq_isAdmin = true;
            } elseif ($_mrq_level !== '' && (int) ExecuteScalar(
                'SELECT COUNT(*) FROM uac.user_levels WHERE user_level_id = '.(int) $_mrq_level." AND LOWER(TRIM(name)) = 'budget officer'",
                'DB'
            ) > 0) {
                $_mrq_isBudgetOfficer = true;
            }
        }
    }
} catch (\Throwable $e) {
    $_mrq_isFmd = false;   // can't tell who this is -> the ordinary view, never an error page
    $_mrq_hasOffice = false;
    $_mrq_isBudgetOfficer = false;
    LogError('memo-req-page: could not look up the current user\'s RC — '.$e->getMessage());
}
// Who is offered the "Process" action (details + Endorse / Approve / Return): FMD, and a superadmin without restriction.
$_mrq_canProcess = $_mrq_isFmd || $_mrq_isAdmin;
?>

<?php /* GetUrl() without a leading slash adds the app's base path (the app may live in a sub-folder / virtual directory), and the
          cache-buster is read from the file next to this page, not from DOCUMENT_ROOT (which is not the app folder on every server) —
          so a changed stylesheet is never served from a browser's stale cache. */ ?>
<link rel="stylesheet" href="<?php echo GetUrl('_shared/css/nha-fims.css'); ?>?v=<?php echo @filemtime(dirname(__DIR__, 2).'/_shared/css/nha-fims.css'); ?>" />
<style>
/* ── Actions dropdown menu ──────────────────────────────────── */
/* The same menu as the Budget Requirements list (budget-req-page.php), which keeps its copy inline too. */
.nha-tools-menu { position:relative;display:inline-block; }
.nha-menu-trigger { display:inline-flex;align-items:center;gap:5px;padding:5px 10px;border-radius:6px;
    font-size:11px;font-weight:600;cursor:pointer;border:1px solid var(--afims-border, #E4ECF2);
    background:var(--afims-surface, #FFFFFF);color:var(--afims-text, #1A1B21);white-space:nowrap;
    font-family:'IBM Plex Sans',sans-serif;transition:all .15s; }
.nha-menu-trigger:hover { background:var(--afims-surface-subtle, #F4F7FA);border-color:var(--afims-text-disabled, #A9AAB8); }
.nha-menu-trigger svg { width:12px;height:12px;flex-shrink:0; }
.nha-tools-dropdown { display:none;position:fixed;min-width:170px;background:var(--afims-surface, #FFFFFF);
    border:1px solid var(--afims-border, #E4ECF2);border-radius:8px;box-shadow:0 8px 24px rgba(0,0,0,.12);
    z-index:9999;padding:4px 0; }
.nha-tools-dropdown.open { display:block; }
.nha-menu-item { display:flex;align-items:center;gap:8px;padding:8px 12px;font-size:12px;font-weight:500;
    color:var(--afims-text, #1A1B21);text-decoration:none;white-space:nowrap;cursor:pointer;
    border:none;background:none;width:100%;text-align:left;transition:background .1s;
    font-family:'IBM Plex Sans',sans-serif; }
.nha-menu-item:hover { background:var(--afims-surface-subtle, #F4F7FA);color:var(--afims-heading-fill, #000E3E); }
.nha-menu-item.danger:hover { background:#fdecec;color:#c0392b; }
.nha-menu-item svg { width:13px;height:13px;flex-shrink:0;opacity:.7; }
/* An item tinted with a status colour (settings_status.color), passed in per item as --nha-item-color. */
.nha-menu-item.has-color { color:var(--nha-item-color); }
.nha-menu-item.has-color svg { opacity:1; }
.nha-menu-item.has-color:hover { background:color-mix(in srgb, var(--nha-item-color) 12%, #fff);color:var(--nha-item-color); }
.nha-menu-divider { border-top:1px solid var(--afims-border, #E4ECF2);margin:3px 0; }
/* Dark mode: the hover text was the navy fill colour (navy on dark — the hovered item went blank), a status-tinted item
   (e.g. Submit for Review) kept its dark status colour, and Delete's hover was a light-pink block. */
html.afims-dark[data-bs-theme="dark"] .nha-tools-dropdown { background:var(--afims-surface, #1A1F38);border-color:var(--afims-border-strong, #4A5270);
    box-shadow:0 8px 24px rgba(0,0,0,.45); }
html.afims-dark[data-bs-theme="dark"] .nha-menu-item { color:var(--afims-text, #E4ECF2); }
html.afims-dark[data-bs-theme="dark"] .nha-menu-item svg { opacity:.85; }
html.afims-dark[data-bs-theme="dark"] .nha-menu-item:hover { color:#FFFFFF;background:var(--afims-primary-soft, #0F2456); }
html.afims-dark[data-bs-theme="dark"] .nha-menu-item.danger { color:#F87171; }
html.afims-dark[data-bs-theme="dark"] .nha-menu-item.danger:hover { color:#FCA5A5;background:rgba(220,53,69,.18); }
html.afims-dark[data-bs-theme="dark"] .nha-menu-item.has-color { color:color-mix(in srgb, var(--nha-item-color) 45%, #FFFFFF); }
html.afims-dark[data-bs-theme="dark"] .nha-menu-item.has-color:hover { color:#FFFFFF;
    background:color-mix(in srgb, var(--nha-item-color) 30%, var(--afims-surface, #1A1F38)); }
html.afims-dark[data-bs-theme="dark"] .nha-menu-divider { border-top-color:var(--afims-border-strong, #4A5270); }
html.afims-dark[data-bs-theme="dark"] .nha-menu-trigger { color:#FFFFFF;background:#3861BC;border-color:#3861BC; }
html.afims-dark[data-bs-theme="dark"] .nha-menu-trigger:hover { background:#2E59B8;border-color:#2E59B8; }

/* The print preview opens ABOVE the request details modal (z-index 9060) and the CAF form (9070) — printing starts from the
   details modal's Print button. The shared stylesheet puts every overlay at 9050, which would hide it behind them. */
#prp-overlay { z-index: 9080; }

/* ── KPI row: only 3 cards here, not the 4 .nha-summary assumes elsewhere — fill the row instead of leaving a
   fourth column empty. The CBA page shows 2 (Total Memo Requests, Total Requested Amount): mrq_applyTypes adds .mrq-cols-2. */
#mrq-root .nha-summary { grid-template-columns: repeat(3, 1fr); }
#mrq-root .nha-summary.mrq-cols-2 { grid-template-columns: repeat(2, 1fr); }
@media (max-width: 900px) {
    #mrq-root .nha-summary { grid-template-columns: repeat(2, 1fr); }
}

</style>

<div id="mrq-root" class="nha-root">

    <!-- ── HEADER ─────────────────────────────────────────── -->
    <!-- same banner as User Access (app-page-header in _shared/css/nha-fims.css) -->
    <div class="app-page-header no-print">
        <div class="app-page-header-icon">
            <svg width="22" height="22" fill="none" viewBox="0 0 24 24" stroke="#fff" stroke-width="1.8">
                <path stroke-linecap="round" stroke-linejoin="round" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/>
            </svg>
        </div>
        <div>
            <h1 class="app-page-title">Allocation (<?php echo htmlspecialchars(implode('/', $_mrq_types)); ?>)</h1>
            <p class="app-page-subtitle"><?php echo $_mrq_canProcess
                ? 'Review the memo requests the offices have submitted — endorse, approve or return them.'
                : 'Create a memo request, submit it for review and follow its status.'; ?></p>
        </div>
        <div class="app-page-header-actions">
            <button id="mrq-refresh" type="button" class="nha-btn-hdr" title="Refresh">
                <svg width="13" height="13" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/></svg>
                Refresh
            </button>
            <button id="mrq-add" type="button" class="nha-btn-hdr" style="background:var(--afims-success, #11A752);" title="Create a memo request">
                <svg width="13" height="13" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4v16m8-8H4"/></svg>
                <span id="mrq-add-label">New <?php echo htmlspecialchars(implode('/', $_mrq_types)); ?> Memo Request</span>
            </button>
        </div>
    </div>

    <!-- ── KPI CARDS (cover every row matching the filters, not just this page) ── -->
    <div class="nha-summary">
        <div class="nha-sc nha-sc-navy">
            <div class="nha-sc-top"><div>
                <div class="nha-sc-label">Total Memo Requests</div>
                <div class="nha-sc-val" id="mrq-kpi-total">—</div>
            </div></div>
            <p class="nha-kpi-sub">Matches current filters</p>
        </div>
        <!-- Which cards a page shows is set by data-for (see mrq_applyTypes): a CBA buys nothing, so it has no PR / PO to total -->
        <div class="nha-sc nha-sc-teal" data-for="CBA">
            <div class="nha-sc-top"><div>
                <div class="nha-sc-label">Total Requested Amount</div>
                <div class="nha-sc-val" id="mrq-kpi-req">—</div>
            </div></div>
            <p class="nha-kpi-sub">Amount requested on the certificates</p>
        </div>
        <div class="nha-sc nha-sc-teal" data-for="RFA LAA">
            <div class="nha-sc-top"><div>
                <div class="nha-sc-label">Total PR Amount</div>
                <div class="nha-sc-val" id="mrq-kpi-pr">—</div>
            </div></div>
            <p class="nha-kpi-sub">Purchase requests raised</p>
        </div>
        <div class="nha-sc nha-sc-amber" data-for="RFA LAA">
            <div class="nha-sc-top"><div>
                <div class="nha-sc-label">Total PO Amount</div>
                <div class="nha-sc-val" id="mrq-kpi-po">—</div>
            </div></div>
            <p class="nha-kpi-sub">Purchase orders issued</p>
        </div>
    </div>

    <!-- ── FILTERS ────────────────────────────────────────── -->
    <div class="nha-filters no-print">
        <div class="nha-filter-row">
            <div class="nha-filter-group">
                <label class="nha-filter-label">Fiscal Year</label>
                <select id="mrq-filter-fy" class="nha-filter-select">
                    <option value="">All Years</option>
                </select>
            </div>
            <div class="nha-filter-group">
                <label class="nha-filter-label">Status</label>
                <select id="mrq-filter-status" class="nha-filter-select">
                    <option value="">All Status</option>
                </select>
            </div>
            <div class="nha-filter-group nha-filter-group-search">
                <label class="nha-filter-label">Search</label>
                <div class="nha-filter-search-wrap">
                    <svg class="nha-filter-search-icon" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/>
                    </svg>
                    <input type="text" id="mrq-filter-search" class="nha-filter-input" placeholder="Search request ref, allocation no., PR / PO no., vendor…">
                    <button class="nha-filter-clear-btn" id="mrq-search-clear" hidden type="button">×</button>
                </div>
            </div>
        </div>
    </div>

    <!-- ── TABLE ──────────────────────────────────────────── -->
    <div class="nha-table-wrap">
        <div class="nha-tbl-scroll">
            <table class="nha-tbl">
                <thead>
                    <tr>
                        <th>#</th>
                        <th>Request Reference Number</th>
                        <th>FY</th>
                        <th>Requesting Office</th>
                        <th>Program / Project</th>
                        <th id="mrq-th-vendor">Vendor</th>
                        <th>Amount</th>
                        <th>Submitted Date</th>
                        <th>Status</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody id="mrq-tbody">
                    <tr><td colspan="10"><div class="nha-loader"><div class="nha-spinner-sm"></div> Loading…</div></td></tr>
                </tbody>
            </table>
        </div>
        <div class="nha-pag-wrap">
            <span class="nha-pag-info">Showing <strong><span id="mrq-from">0</span>–<span id="mrq-to">0</span></strong> of <strong><span id="mrq-total">0</span></strong></span>
            <div id="mrq-pagination" class="nha-pag-btns"></div>
        </div>
    </div>

<?php
// "New Memo Request" opens the CBA form as a modal (window.cbaModal.open()). $cbaAsModal tells the
// form to render inside an overlay modal instead of as a full page — the same file is still the
// standalone page behind the "Memo Request Form" menu item. In modal mode it exposes
// window.cbaModal and calls window.mrq_load() after a successful save, to refresh this list.
// $cbaAllowedTypes narrows the form's Allocation Type to this page's kinds: one kind -> preselected and locked,
// several (RFA/LAA) -> only those are offered.
$cbaAsModal = true;
$cbaAllowedTypes = $_mrq_types;
include __DIR__.'/form/budget-allocation-form.php';

// The request-details modal: opened read-only by every row's "View" action (everybody), and with the Endorse / Approve / Return
// buttons by FMD's "Process" action (only FMD is offered it, and the API refuses anyone else).
include __DIR__.'/readone/memo-process-readone.php';

// The CAF form (Certificate as to Availability of Funds): a modal, opened by the "Create CAF" action of an RFA row —
// window.cafModal.open(allocationId), see mrq_createCaf(). Saves through POST /caf/add (app/routes/caf.php). Only an FMD user
// (or a superadmin) may create a CAF, and only for an Approved RFA (a superadmin: any) — see mrq_actionMenu().
include __DIR__.'/form/caf-form.php';

// The shared print preview (HTML preview, PDF / DOCX download, letterhead): the "Print" and "Print CAF" actions open it with
// prp_open(payload, { type }) — see mrq_printAllocation() / mrq_printCaf(). include_once: the memo form above loads it too.
include_once __DIR__.'/readone/print-preview-readone.php';
?>

</div><!-- /#mrq-root -->

<script>
/* ══════════════════════════════════════════════════════════════
   MEMO REQUESTS LIST   prefix: mrq_
   Backed by BudgetAllocationService → fims.budget_allocation
   (routes in app/routes/budget_allocation.php, modeled on /crud)

   Create  → the CBA form modal (app/pages/form/budget-allocation-form.php, window.cbaModal)
   Edit    → the same form modal opened on that record: window.cbaModal.open(id)
   View    → (Actions menu, every row, every user) the request's details, read-only: the same modal as Process, opened
             without the decision buttons — mpr_open(id, true) in readone/memo-process-readone.php
   Submit for Review → (Actions menu, Draft requests only) PATCH status_id = the 'For Review' status
   Process → (Actions menu, FMD — instead of Edit / Delete — and a superadmin — besides them) the details modal with
             Endorse / Approve / Return:
             readone/memo-process-readone.php (mpr_*), PATCH /budget_allocation/process/{id}. The review is a chain:
             For Review (Budget Officer) -> For Division Chief (FMD Division Chief) -> For Division Manager
             (FMD Division Manager) -> For Department Manager (FMD Department Manager) -> Approved; Return at any step. The buttons show only for the user level whose
             step it is — and for a superadmin at EVERY step, with no restriction (the API agrees). Every Return needs REMARKS (typed in the modal, saved on budget_allocation.remarks); a request
             that is back with someone shows the last return's remarks at the top of its View / Process modal.

   Create CAF → (Actions menu, RFA rows only — for an FMD user OR a superadmin, only on an RFA whose status is Approved
             and that has no CAF yet — mutually exclusive with Print CAF below for every role, not just FMD) the CAF
             form modal with that RFA already selected: form/caf-form.php (window.cafModal), saved with POST /caf/add →
             fims.caf (CafService::create() refuses everybody else)
   Print   → (Actions menu, every row for FMD / a superadmin; on an RFA row also for the office that raised it and the Region above
             it — any user with an office; CBA / LAA rows stay FMD / superadmin only) the printed form of the request — CBA / RFA / LAA by its allocation type — in
             the shared print preview (readone/print-preview-readone.php): GET /print/payload/allocation/{id}, then
             prp_open(payload, { type }). The details modal has ONE Print button in its footer: it prints the request, or — for an
             RFA that has a CAF — opens a small menu: Print RFA / Print CAF.
   Print CAF → (Actions menu, RFA rows that have a CAF only, for an FMD user OR a superadmin; the API refuses everybody else) the
             printed CAF of that RFA (GET /print/payload/caf/{id}).

   The reference shown for every row ("Request Reference Number") is budget_allocation.request_referrence_no — RR-001,
   RR-002, … generated by the database when the row is created. The search box matches it too.
═══════════════════════════════════════════════════════════════ */

const MRQ_BASE = '<?php echo $_mrq_api; ?>';
const MRQ_API  = MRQ_BASE + '/budget_allocation';
// true for the Financial Management Department (see the PHP at the top): the central list, no Edit / Delete, a Process action.
const MRQ_IS_FMD = <?php echo $_mrq_isFmd ? 'true' : 'false'; ?>;
// true for a superadmin (user level -1): no restriction on the approving process, and Edit / Delete are kept
const MRQ_IS_ADMIN = <?php echo $_mrq_isAdmin ? 'true' : 'false'; ?>;
// true for the Budget Officer specifically (the uac.user_levels row named "Budget Officer") — narrower than
// MRQ_IS_FMD (any FMD user at any review step). Scopes "Print CBA" (mpr_printAllowed()).
const MRQ_IS_BUDGET_OFFICER = <?php echo $_mrq_isBudgetOfficer ? 'true' : 'false'; ?>;
// who is offered the Process action: FMD, or a superadmin
const MRQ_CAN_PROCESS = <?php echo $_mrq_canProcess ? 'true' : 'false'; ?>;
// true when the user has an office (uac.users.rc_id) — an originating office, or a Region over its districts. Besides FMD and a
// superadmin, such a user prints an RFA: the list only holds the requests of their own office and those under it, and the API
// (GlobalService::canPrintRfa) checks the record's office again. CBA / LAA / CAF printing stays FMD / superadmin only.
const MRQ_HAS_OFFICE = <?php echo $_mrq_hasOffice ? 'true' : 'false'; ?>;

let mrq_page = 1;
let mrq_rows = [];
const MRQ_PAGE_SIZE = 15;

// Which allocation_type(s) this page lists — decided by the wrapper that hosts it ($alloc_type, see the PHP at the top:
// ['CBA'] or ['RFA', 'LAA']). budget_allocation holds all three kinds of memo request in one table; the list, the KPI cards
// and the form's Allocation Type are scoped to these. There are no tabs: each kind has its own page.
const MRQ_TYPES = <?php echo json_encode($_mrq_types); ?>;
// A CBA buys nothing from a vendor (its form hides Vendor and the PR number), so a page of CBAs alone has no Vendor column.
const MRQ_SHOW_VENDOR = MRQ_TYPES.some(t => t !== 'CBA');

// Set once the Fiscal Year filter has been defaulted to the current year (see mrq_fillFilters) — so a later
// refill (e.g. mrq_statusId re-reading statuses) never overrides a year the user has since picked themselves.
let mrq_fyDefaulted = false;

// Loaded once at start-up; they fill the two filter dropdowns.
const MRQ_LOOKUPS = { fiscalYears: [], statuses: [] };
const MRQ_LOOKUP_SOURCES = {
    fiscalYears : `${MRQ_BASE}/fiscal_year/all`,
    statuses    : `${MRQ_API}/statuses`,
};

// The two statuses the "Submit for Review" action moves a request between (names of memo-request statuses in
// fims.settings_status; their ids are looked up, never hardcoded). 'For Review' is seeded by
// sample_data/06 - fims_settings_status_budget_allocation.sql, the same status the form's "Submit for Review" gives.
const MRQ_STATUS_DRAFT    = 'Draft';
const MRQ_STATUS_REVIEW  = 'For Review';
const MRQ_STATUS_RETURNED = 'Returned';   // back with the requesting office (see mrq_isReturned())
const MRQ_STATUS_APPROVED = 'Approved';   // given its final approval (see mrq_isApproved())

const $mrq = id => document.getElementById(id);

// Status names are compared ignoring case and surrounding spaces.
function mrq_sameStatus(a, b) { return String(a || '').trim().toLowerCase() === String(b || '').trim().toLowerCase(); }
// Only a request that is still a Draft can be sent on for review.
function mrq_isDraft(r)       { return mrq_sameStatus(r.status_name, MRQ_STATUS_DRAFT); }
// A request the FMD review sent back to the requesting office (status exactly "Returned" — NOT "Returned to Budget Officer" /
// "Returned to Division Chief" / "Returned to Division Manager", which are with FMD): its office can Edit it again, and the form's Save dialog offers
// "Submit for Review" to send it on once corrected.
function mrq_isReturned(r)    { return mrq_sameStatus(r.status_name, MRQ_STATUS_RETURNED); }
// A request that has been given its final approval (status exactly "Approved"). A CAF can only be created for such an RFA.
function mrq_isApproved(r)    { return mrq_sameStatus(r.status_name, MRQ_STATUS_APPROVED); }
// An RFA that already has a CAF (the list and the read carry `caf_count`, the CAFs not deleted): it gets no second one.
function mrq_hasCaf(r)        { return Number(r.caf_count) > 0; }
// A CBA marked Fully Utilized (is_fully_utilized, one-way — BudgetAllocationService::update()): excluded from
// the Parent CBA picker on a new RFA/LAA, its unused COB/SARO remainder already released
// (BudgetLineItemService::releaseUnusedCbaRemainder()). DB boolean may come back as true/'t'/1/'1'.
function mrq_isFullyUtilized(r) { return !!(r && (r.is_fully_utilized === true || r.is_fully_utilized === 't' || r.is_fully_utilized === 1 || r.is_fully_utilized === '1')); }
// A status's colour (settings_status.color, from the statuses loaded at start-up), or '' when it has none, is not loaded,
// or is not a plain hex colour — nothing else may be put into a style attribute.
function mrq_statusColor(name) {
    const c = (MRQ_LOOKUPS.statuses.find(s => mrq_sameStatus(s.name, name)) || {}).color || '';
    return /^#[0-9a-fA-F]{3,8}$/.test(c) ? c : '';
}

async function mrq_bootstrapLoad() {
    window.PagePreloader?.show();
    try {
        await mrq_loadLookups();
    } finally {
        window.PagePreloader?.hide();
    }
    mrq_bindEvents();
    mrq_applyTypes();
    await mrq_load();
    mrq_openFromUrl();
}

// ?open= — open the Memo Request form right away, for a page that sent the user here to do exactly that:
//   ?open=<allocation id>   that request, loaded for editing (e.g. Payroll Management → Create RFA, which
//                           creates the Draft RFA server-side first and then links to it)
//   ?open=new               a blank form (e.g. Petty Cash Fund → Create RFA, which has no RFA of its own
//                           to continue — the user fills it in here; Administration Fee → FMD's Create RFA, with &afee= and
//                           &cba=&cbalines= — the billing's own CBA and the fee per budget line)
// The parameter is dropped from the address either way, so a refresh doesn't reopen the form.
function mrq_openFromUrl() {
    const url  = new URL(window.location.href);
    const want = url.searchParams.get('open');
    if (!want) return;
    const id = Number(want);
    if (want !== 'new' && !id) return;   // anything else: leave the address alone and do nothing
    // ?coe=1 alongside ?open=new asks for a COE Account block up front, ?amount= pre-fills that block's
    // Requested Amount, ?payee= fills the Payee (the fund's accountable officer — the custodian a petty
    // cash advance is made out to), and ?pcf= names the petty cash fund this RFA is being raised FOR,
    // remembered here and written onto that fund once the RFA actually saves (mrq_onMemoSaved() below).
    // All four are dropped from the address with `open`, so a reload is a plain "New" rather than
    // silently re-seeding a block, an amount, a payee, and a link to a fund.
    const coe = url.searchParams.get('coe') === '1';
    const amount = Number(url.searchParams.get('amount')) || 0;
    const payee = (url.searchParams.get('payee') || '').trim();
    const desc = (url.searchParams.get('desc') || '').trim();   // ?desc=: the Description to prefill (petty cash replenishment RFA)
    // ?coelines=: JSON [{ code, amount }] — the Direct COE accounts to seed (the replenishment's PCV expense accounts)
    let coeLines = [];
    try { coeLines = JSON.parse(url.searchParams.get('coelines') || '[]'); } catch (_) { coeLines = []; }
    mrq_pendingPcfId = Number(url.searchParams.get('pcf')) || null;
    // ?pcr=: the petty cash REPLENISHMENT this RFA is raised for (Petty Cash Voucher tab -> Replenish -> Create RFA); written onto it once the RFA saves.
    mrq_pendingPcrId = Number(url.searchParams.get('pcr')) || null;
    // ?afee=: the admin fee BILLING this RFA is raised for (Administration Fee → FMD's Create RFA); linked to it once the RFA saves.
    mrq_pendingAfeeId = Number(url.searchParams.get('afee')) || null;
    // ?cba= (+ ?cbalines= JSON [{ budget_line_item_id, amount }]): open the new RFA with one block on that parent CBA, its lines requesting those
    // amounts (Administration Fee → Create RFA: the billing's own CBA, the fee spread over its lines — AdminFeeService::rfaSeed()).
    const parentCbaId = Number(url.searchParams.get('cba')) || 0;
    let lineAmounts = [];
    try { lineAmounts = JSON.parse(url.searchParams.get('cbalines') || '[]'); } catch (_) { lineAmounts = []; }
    url.searchParams.delete('pcr');
    url.searchParams.delete('afee');
    url.searchParams.delete('cba');
    url.searchParams.delete('cbalines');
    url.searchParams.delete('open');
    url.searchParams.delete('coe');
    url.searchParams.delete('amount');
    url.searchParams.delete('pcf');
    url.searchParams.delete('payee');
    url.searchParams.delete('desc');
    url.searchParams.delete('coelines');
    history.replaceState(null, '', url);
    if (want === 'new') {
        // A petty cash RFA (?pcf= establishing a fund, ?pcr= replenishing one) and an admin fee RFA (?afee=) have no Requirements Checklist to fill in.
        const hideChecklist = !!(mrq_pendingPcfId || mrq_pendingPcrId || mrq_pendingAfeeId);
        if (coe) {
            mrq_new({ directCoe: true, requestedAmount: amount, payeeName: payee, description: desc, coeLines: Array.isArray(coeLines) ? coeLines : [], hideChecklist });
        } else if (parentCbaId || payee || desc || hideChecklist) {
            mrq_new({ parentCbaId, lineAmounts: Array.isArray(lineAmounts) ? lineAmounts : [], payeeName: payee, description: desc, hideChecklist });
        } else {
            mrq_new();
        }
    } else {
        mrq_edit(id);
    }
}

/* ── Kind of request (CBA / RFA+LAA) ──────────────────────────── */
// KPI cards: each one lists the kinds it belongs to in data-for, and shows when this page lists any of them. The row is
// 2 columns wide when only 2 cards show.
function mrq_applyTypes() {
    let shown = 0;
    document.querySelectorAll('.nha-summary .nha-sc[data-for]').forEach(card => {
        const on = card.dataset.for.split(' ').some(t => MRQ_TYPES.includes(t));
        card.style.display = on ? '' : 'none';
        if (on) shown++;
    });
    document.querySelector('.nha-summary')?.classList.toggle('mrq-cols-2', shown + 1 === 2);   // +1: Total Memo Requests always shows
}
if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', mrq_bootstrapLoad);
} else {
    mrq_bootstrapLoad();
}

/* ── HTTP ──────────────────────────────────────────────────── */
// Resolves with the parsed body on { success: true }; otherwise throws the
// server's message (the API answers 400 / 404 with { success:false, message }).
async function mrq_request(url, options = {}) {
    const res = await fetch(url, { credentials: 'same-origin', ...options });
    let json = null;
    try { json = await res.json(); } catch (_) { /* non-JSON body */ }
    if (!res.ok || !json?.success) {
        throw new Error(json?.message || `Request failed (HTTP ${res.status}).`);
    }
    return json;
}

/* ── Lookups ───────────────────────────────────────────────── */
async function mrq_loadLookups() {
    const keys    = Object.keys(MRQ_LOOKUP_SOURCES);
    const results = await Promise.allSettled(keys.map(k => mrq_request(MRQ_LOOKUP_SOURCES[k])));
    results.forEach((r, i) => {
        if (r.status === 'fulfilled') {
            MRQ_LOOKUPS[keys[i]] = r.value.data ?? [];
        } else {
            mrq_toast(`Could not load ${keys[i]}: ${r.reason.message}`, 'error');
        }
    });
    mrq_fillFilters();
}

function mrq_optionsHtml(placeholder, rows, valueOf, labelOf) {
    return `<option value="">${mrq_esc(placeholder)}</option>` +
        rows.map(r => `<option value="${mrq_esc(valueOf(r))}">${mrq_esc(labelOf(r))}</option>`).join('');
}

// Rebuilds both filter dropdowns from MRQ_LOOKUPS and keeps what is selected — it is also called when a lookup is re-read
// after start-up (see mrq_statusId), which must not reset the filters the user has set.
function mrq_fillFilters() {
    const fy = $mrq('mrq-filter-fy').value;
    const st = $mrq('mrq-filter-status').value;
    $mrq('mrq-filter-fy').innerHTML     = mrq_optionsHtml('All Years',  MRQ_LOOKUPS.fiscalYears, f => f.fiscal_yr, f => f.fiscal_yr);
    $mrq('mrq-filter-status').innerHTML = mrq_optionsHtml('All Status', MRQ_LOOKUPS.statuses,    s => s.id,        s => s.name);
    $mrq('mrq-filter-fy').value     = fy;
    $mrq('mrq-filter-status').value = st;

    // Default the Fiscal Year filter to the current year — once, the first time it's populated, and only if the
    // user hasn't already picked a year (fy was still empty) and the current year is actually one of the options.
    if (!mrq_fyDefaulted) {
        mrq_fyDefaulted = true;
        if (!fy) {
            const currentYear = String(new Date().getFullYear());
            const hasCurrentYear = MRQ_LOOKUPS.fiscalYears.some(f => String(f.fiscal_yr) === currentYear);
            if (hasCurrentYear) $mrq('mrq-filter-fy').value = currentYear;
        }
    }
}

/* ── Events ────────────────────────────────────────────────── */
function mrq_bindEvents() {
    $mrq('mrq-refresh')?.addEventListener('click', () => { mrq_page = 1; mrq_load(); });
    // Wrapped, not passed directly: mrq_new() takes an options object now, and a bare handler would
    // hand it the click's MouseEvent as that object.
    $mrq('mrq-add')?.addEventListener('click', () => mrq_new());

    ['mrq-filter-fy', 'mrq-filter-status'].forEach(id => {
        $mrq(id)?.addEventListener('change', () => { mrq_page = 1; mrq_load(); });
    });

    let searchTimer;
    const searchEl = $mrq('mrq-filter-search');
    const clearBtn = $mrq('mrq-search-clear');
    searchEl?.addEventListener('input', () => {
        if (clearBtn) clearBtn.hidden = !searchEl.value;
        clearTimeout(searchTimer);
        searchTimer = setTimeout(() => { mrq_page = 1; mrq_load(); }, 300);
    });
    clearBtn?.addEventListener('click', () => {
        if (searchEl) { searchEl.value = ''; searchEl.focus(); }
        clearBtn.hidden = true;
        mrq_page = 1; mrq_load();
    });
}

/* ── Load ──────────────────────────────────────────────────── */
async function mrq_load() {
    window.PagePreloader?.show();
    try {
        const params = new URLSearchParams({
            search          : $mrq('mrq-filter-search')?.value || '',
            fiscal_year     : $mrq('mrq-filter-fy')?.value     || '',
            status_id       : $mrq('mrq-filter-status')?.value || '',
            allocation_type : MRQ_TYPES.join(','),   // one or several kinds — the API accepts a comma-separated list
            page            : mrq_page,
            limit           : MRQ_PAGE_SIZE,
        });
        // FMD reviews every office's requests: ask for the central list. The API only grants it to a user of the FMD
        // office (the parameter alone grants nothing), and gives everybody else just their own office's requests.
        if (MRQ_IS_FMD) params.set('central', '1');
        const json = await mrq_request(`${MRQ_API}/list?${params}`);

        mrq_rows = json.data ?? [];
        mrq_renderTable(mrq_rows);
        mrq_renderPagination(json.pagination ?? {});
        $mrq('mrq-kpi-total').textContent = json.pagination?.total ?? mrq_rows.length;
        $mrq('mrq-kpi-req').textContent   = mrq_money(json.summary?.total_requested_amount);
        $mrq('mrq-kpi-pr').textContent    = mrq_money(json.summary?.total_pr_amount);
        $mrq('mrq-kpi-po').textContent    = mrq_money(json.summary?.total_po_amount);
    } catch (e) {
        mrq_rows = [];
        mrq_renderTable([]);
        mrq_toast(e.message, 'error');
    } finally {
        window.PagePreloader?.hide();
    }
}

/* ── Table ─────────────────────────────────────────────────── */
function mrq_money(v) {
    return '₱ ' + Number(v || 0).toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
}

// status_color comes from settings_status — only a plain hex colour is allowed
// into the inline style.
function mrq_statusBadge(name, color) {
    if (!name) return '—';
    const safe = /^#[0-9a-fA-F]{3,8}$/.test(color || '') ? color : '#6B7280';
    return `<span class="nha-bdg" style="color:${safe};background:color-mix(in srgb, ${safe} 14%, #fff);">${mrq_esc(name)}</span>`;
}

// The reference a row is known by: the database-generated request reference (RR-001, …) — the only one there is
// (memo_ref_no was dropped, alter_table/20).
function mrq_refOf(r)       { return r.request_referrence_no || ''; }
function mrq_parentRefOf(r) { return r.parent_allocation_number || r.parent_request_referrence_no || ''; }

// A Postgres timestamp ("2026-11-10 08:30:00.123456+08") as "Nov 10, 2026" with the time underneath; '—' when empty or
// not a date. Made ISO enough for every browser first (T separator, milliseconds only, "+08" -> "+08:00").
function mrq_dateCell(value) {
    if (!value) return '—';
    const iso = String(value).trim().replace(' ', 'T').replace(/(\.\d{3})\d+/, '$1').replace(/([+-]\d{2})$/, '$1:00');
    const d   = new Date(iso);
    if (isNaN(d)) return mrq_esc(value);
    return `<div style="white-space:nowrap;">${d.toLocaleDateString('en-PH', { year: 'numeric', month: 'short', day: 'numeric' })}</div>` +
           `<div class="nha-td-sub" style="margin-top:2px;">${d.toLocaleTimeString('en-PH', { hour: 'numeric', minute: '2-digit' })}</div>`;
}

function mrq_renderTable(rows) {
    const tbody = $mrq('mrq-tbody');
    // A page of CBAs has no Vendor column (see MRQ_SHOW_VENDOR). The header and the cells are switched together, here, so
    // they never disagree.
    const showVendor = MRQ_SHOW_VENDOR;
    const vendorTh = $mrq('mrq-th-vendor');
    if (vendorTh) vendorTh.style.display = showVendor ? '' : 'none';
    if (!rows.length) {
        tbody.innerHTML = `<tr><td colspan="${showVendor ? 10 : 9}"><div class="nha-empty nha-empty-sm"><span class="nha-empty-title">No memo requests found.</span></div></td></tr>`;
        return;
    }
    const offset = (mrq_page - 1) * MRQ_PAGE_SIZE;
    tbody.innerHTML = rows.map((r, i) => {
        const id = Number(r.allocation_id);
        return `<tr>
        <td class="nha-td-seq">${offset + i + 1}</td>
        <td>
            <code class="nha-code">${mrq_esc(mrq_refOf(r))}</code>
            ${r.allocation_number ? `<div class="nha-td-sub" style="margin-top:2px;">${mrq_esc(r.allocation_number)}</div>` : ''}
            <div style="margin-top:3px;display:flex;gap:4px;flex-wrap:wrap;">
                ${r.allocation_type ? `<span class="nha-bdg nha-bdg-blue">${mrq_esc(r.allocation_type)}</span>` : ''}
                ${r.document_type   ? `<span class="nha-bdg nha-bdg-gray">${mrq_esc(r.document_type)}</span>` : ''}
                ${/bidding/i.test(r.purpose || '') ? '<span class="nha-bdg nha-bdg-purple">Bidding</span>' : ''}
            </div>
            ${mrq_parentRefOf(r) ? `<div class="nha-td-sub" style="margin-top:3px;">↳ ${mrq_esc(mrq_parentRefOf(r))}</div>` : ''}
        </td>
        <td>${mrq_esc(r.fiscal_year)}</td>
        <td>
            <div>${mrq_esc(r.requesting_rc_name || '—')}</div>
            ${r.requesting_district_name ? `<div class="nha-td-sub" style="margin-top:2px;">${mrq_esc(r.requesting_district_name)}</div>` : ''}
        </td>
        <td>
            <div>${mrq_esc(r.program_name || (String(r.document_type || '').toUpperCase().split(',').includes('COE') ? 'COE' : '—'))}</div>
            ${r.sub_program_name ? `<div class="nha-td-sub" style="margin-top:2px;">${mrq_esc(r.sub_program_name)}</div>` : ''}
            ${r.project_name ? `<div class="nha-td-sub" style="margin-top:2px;">${mrq_esc(r.project_name)}</div>` : ''}
        </td>
        ${showVendor ? `<td>${mrq_esc(r.vendor_name || r.payee_name || '—')}</td>` : ''}
        <td style="white-space:nowrap;">${mrq_money(r.requested_total)}</td>
        <td>${mrq_dateCell(r.created_at)}</td>
        <td>${mrq_statusBadge(r.status_name, r.status_color)}</td>
        <td>${mrq_actionMenu(id, mrq_isDraft(r), mrq_isReturned(r), String(r.allocation_type || '').toUpperCase(), mrq_isApproved(r), mrq_hasCaf(r), mrq_isFullyUtilized(r))}</td>
    </tr>`;
    }).join('');
}

/* ── Actions dropdown ──────────────────────────────────────── */
// One "Actions" button per row that opens a small menu — the same idea as the Budget Requirements list. Sections, with a
// divider between each one that is shown:
//   View     — the request's details, read-only: on every row, for every user;
//   Submit for Review — only while the request is still a Draft: it moves it on to For Review;
//   Edit and Delete — only while the request is a Draft (once it has left Draft it can no longer be changed or removed
//              by the requesting office); FMD never gets them;
//   Edit     — also on a request that was Returned to the requesting office (Delete stays Draft-only);
//   Process  — FMD (in place of Edit and Delete) and a superadmin (alongside them), on every row.
//   Create CAF — an RFA row only, for an FMD user OR a superadmin, only once the RFA is Approved (`isApproved`) and only
//              while it has no CAF yet (`hasCaf`).
//   Print CAF  — the opposite: an RFA row that HAS a CAF (`hasCaf`), for an FMD user OR a superadmin.
//   Fully Utilized — a CBA row only, Approved only, not already marked (`isFullyUtilized`), for an FMD user OR a
//              superadmin: one-way (BudgetAllocationService::update()'s own refusal once already set). Releases
//              whatever the CBA never drew — its unused COB earmark AND its own SARO charge — back to their
//              respective available balances (releaseUnusedCbaRemainder() / syncSaroLedger()).
// The menu is positioned with fixed coordinates, so the table's own scrolling never clips it.
// `type` is the row's own allocation type (CBA / RFA / LAA): an RFA page lists RFAs and LAAs together, so what is offered
// per row (CAF) follows the row, not the page.
function mrq_actionMenu(id, isDraft, isReturned = false, type = '', isApproved = false, hasCaf = false, isFullyUtilized = false) {
    // View: the details modal without its decision buttons (see readone/memo-process-readone.php).
    const viewItem = `<button type="button" class="nha-menu-item" data-action="view" title="See the details of this memo request" onclick="mrq_closeMenus();mpr_open(${id}, true);">
                <svg width="13" height="13" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/><path stroke-linecap="round" stroke-linejoin="round" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/></svg>
                View
            </button>`;

    // Submit for Review is tinted with the colour of the status it gives (For Review's settings_status.color); Edit and Delete
    // keep the plain look. With no usable colour it is a plain item too.
    const color = isDraft ? mrq_statusColor(MRQ_STATUS_REVIEW) : '';
    const previewItem = !isDraft ? '' : `<button type="button" class="nha-menu-item${color ? ' has-color' : ''}"${color ? ` style="--nha-item-color:${color};"` : ''} data-action="preview" title="Submit for review: its status becomes ${MRQ_STATUS_REVIEW}" onclick="mrq_closeMenus();mrq_preview(${id});">
                <svg width="13" height="13" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                Submit for Review
            </button>`;

    // FMD REVIEWS requests instead of editing them: Edit and Delete are hidden for it and each row gets "Process" (a modal
    // with the request's details and Approve / Return — readone/memo-process-readone.php). Everybody else gets Edit and
    // Delete, but only on a Draft row — and a Returned row gets Edit alone.
    const processItem = `<button type="button" class="nha-menu-item" data-action="process" title="Review this request: approve it or return it" onclick="mrq_closeMenus();mpr_open(${id});">
                <svg width="13" height="13" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 6V4m0 2a2 2 0 100 4m0-4a2 2 0 110 4m-6 8a2 2 0 100-4m0 4a2 2 0 110-4m0 4v2m0-6V4m6 6v10m6-2a2 2 0 100-4m0 4a2 2 0 110-4m0 4v2m0-6V4"/></svg>
                Process
            </button>`;
    const editItem = `<button type="button" class="nha-menu-item" data-action="edit" onclick="mrq_closeMenus();mrq_edit(${id});">
                <svg width="13" height="13" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/></svg>
                Edit
            </button>`;
    const deleteItem = `<button type="button" class="nha-menu-item danger" data-action="delete" onclick="mrq_closeMenus();mrq_delete(${id});">
                <svg width="13" height="13" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg>
                Delete
            </button>`;
    const editAndDelete = `${editItem}<div class="nha-menu-divider"></div>${deleteItem}`;

    // Create CAF: only on an RFA row (a CAF certifies an RFA), only for an FMD user or a superadmin, only once that RFA
    // is Approved and only while it has no CAF yet (`hasCaf`) — a superadmin still needs isApproved/!hasCaf to hold (only
    // the FMD-user-level check is waived), so Create CAF and Print CAF stay mutually exclusive for every role, not just
    // FMD. Hiding it is cosmetic: POST /caf/add refuses everybody else (CafService::create()). Opens the CAF form with
    // this RFA already selected.
    const canCreateCaf = type === 'RFA' && (MRQ_IS_ADMIN || MRQ_IS_FMD) && isApproved && !hasCaf;
    const cafItem = !canCreateCaf ? '' : `<button type="button" class="nha-menu-item" data-action="create-caf" title="Create a Certificate as to Availability of Funds for this RFA" onclick="mrq_closeMenus();mrq_createCaf(${id});">
                <svg width="13" height="13" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M9 13h6m-3-3v6m5 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                Create CAF
            </button>`;

    // Print CAF icon — Print itself was dropped from this menu (it stays reachable from View's own Print
    // button, readone/memo-process-readone.php's mpr_printOptions() — mrq_printAllocation() is still called
    // from there), only Print CAF below still needs the icon here.
    const printIcon ='<svg width="13" height="13" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z"/></svg>';
    // Print CAF: RFA rows only, for the Budget Officer or a superadmin — narrower than canCreateCaf above (any
    // FMD user): printing itself is Budget Officer/admin only among FMD, at the user's own request (same
    // restriction as the Process modal's own Print buttons — readone/memo-process-readone.php's
    // mpr_renderPrint()) — once the RFA has a CAF (`hasCaf` — there is nothing to print before that). The row
    // knows THAT it has a CAF, not which: they are looked up when it is clicked.
    const printCafItem = !(type === 'RFA' && (MRQ_IS_ADMIN || MRQ_IS_BUDGET_OFFICER) && hasCaf) ? '' : `<button type="button" class="nha-menu-item" data-action="print-caf" title="Print the Certificate as to Availability of Funds of this RFA" onclick="mrq_closeMenus();mrq_printCafOfRfa(${id});">
                ${printIcon}
                Print CAF
            </button>`;

    // Fully Utilized: a CBA row only, Approved only, not already marked — see this function's own doc comment.
    const canMarkFullyUtilized = type === 'CBA' && (MRQ_IS_ADMIN || MRQ_IS_FMD) && isApproved && !isFullyUtilized;
    const fullyUtilizedItem = !canMarkFullyUtilized ? '' : `<button type="button" class="nha-menu-item" data-action="fully-utilized" title="Mark this CBA Fully Utilized: releases whatever it never drew back to the COB and the SARO" onclick="mrq_closeMenus();mrq_fullyUtilized(${id});">
                <svg width="13" height="13" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
                Fully Utilized
            </button>`;

    // the sections that apply to this row, a divider between each — so a row never ends (or starts) with a stray divider
    // FMD gets Process instead of Edit / Delete; a superadmin gets Process AND keeps Edit / Delete (no restriction).
    const processSection = MRQ_CAN_PROCESS ? processItem : '';
    const editSection    = (MRQ_IS_ADMIN || !MRQ_IS_FMD) ? (isDraft ? editAndDelete : (isReturned ? editItem : '')) : '';
    const sections = [viewItem, previewItem, processSection, editSection, cafItem + printCafItem, fullyUtilizedItem]
        .filter(Boolean)
        .join('<div class="nha-menu-divider"></div>');
    return `<div class="nha-tools-menu">
        <button type="button" class="nha-menu-trigger" aria-haspopup="true" aria-expanded="false" onclick="mrq_toggleMenu(this)">
            <svg fill="currentColor" viewBox="0 0 24 24"><circle cx="12" cy="5" r="2"/><circle cx="12" cy="12" r="2"/><circle cx="12" cy="19" r="2"/></svg>
            Actions
        </button>
        <div class="nha-tools-dropdown">
            ${sections}
        </div>
    </div>`;
}

// Opens this row's menu (closing any other one); a second click on the same button closes it again.
function mrq_toggleMenu(btn) {
    const drop   = btn.closest('.nha-tools-menu').querySelector('.nha-tools-dropdown');
    const isOpen = drop.classList.contains('open');
    mrq_closeMenus();
    if (isOpen) return;

    const rect = btn.getBoundingClientRect();
    drop.style.top   = (rect.bottom + 4) + 'px';
    drop.style.right = (window.innerWidth - rect.right) + 'px';
    drop.classList.add('open');
    btn.setAttribute('aria-expanded', 'true');
}

function mrq_closeMenus() {
    document.querySelectorAll('.nha-tools-dropdown.open').forEach(d => d.classList.remove('open'));
    document.querySelectorAll('.nha-menu-trigger[aria-expanded="true"]').forEach(b => b.setAttribute('aria-expanded', 'false'));
}

document.addEventListener('click', e => {
    if (!e.target.closest('.nha-tools-menu')) mrq_closeMenus();
});
document.addEventListener('keydown', e => { if (e.key === 'Escape') mrq_closeMenus(); });
document.addEventListener('scroll', mrq_closeMenus, true);

/* ── Pagination ────────────────────────────────────────────── */
function mrq_renderPagination(p) {
    const { current_page = 1, last_page = 1, total = 0, per_page = MRQ_PAGE_SIZE } = p;
    const from = total > 0 ? (current_page - 1) * per_page + 1 : 0;
    const to   = total > 0 ? Math.min(current_page * per_page, total) : 0;
    $mrq('mrq-from').textContent  = from;
    $mrq('mrq-to').textContent    = to;
    $mrq('mrq-total').textContent = total;

    const container = $mrq('mrq-pagination');
    if (last_page <= 1) { container.innerHTML = ''; return; }
    const pages = [];
    for (let i = Math.max(1, current_page - 2); i <= Math.min(last_page, current_page + 2); i++) {
        pages.push(`<button class="nha-pag-btn${i === current_page ? ' active' : ''}" onclick="mrq_goTo(${i})">${i}</button>`);
    }
    container.innerHTML =
        `<button class="nha-pag-btn${current_page === 1 ? ' disabled' : ''}" onclick="mrq_goTo(${current_page - 1})">‹</button>` +
        pages.join('') +
        `<button class="nha-pag-btn${current_page === last_page ? ' disabled' : ''}" onclick="mrq_goTo(${current_page + 1})">›</button>`;
}

function mrq_goTo(page) { if (page >= 1) { mrq_page = page; mrq_load(); } }

/* ── Create / edit ─────────────────────────────────────────── */
// New: the CBA form pops up as a modal. window.cbaModal comes from the include above.
/* The petty cash fund the next saved RFA belongs to, from ?pcf= (mrq_openFromUrl()). Held only until
   that save: cleared whether the link succeeds or fails, so a later request raised from this same page
   can never be attached to a fund it has nothing to do with. */
let mrq_pendingPcfId = null;
let mrq_pendingPcrId = null;   // the petty cash replenishment this RFA is raised for (?pcr=)
let mrq_pendingAfeeId = null;  // the admin fee billing this RFA is raised for (?afee=, Administration Fee → FMD's Create RFA)

/* Called by the form modal after a successful save (budget-allocation-form.php's cbaAfterSave()). The
   form itself knows nothing about petty cash — this is where that knowledge lives.

   Links the fund to the RFA just raised from it: PATCH /petty-cash-funds/update/{id} { allocation_id }.
   Only on a CREATE, and only when the arrival carried a ?pcf= — editing some unrelated request later
   must not re-point a fund.

   Non-fatal: the RFA is saved either way, so a failure here is reported and leaves the fund unlinked
   rather than implying the request did not go through. */
async function mrq_onMemoSaved({ allocationId, edit }) {
    const pcfId = mrq_pendingPcfId;
    const pcrId = mrq_pendingPcrId;
    const afeeId = mrq_pendingAfeeId;
    mrq_pendingPcfId = null;
    mrq_pendingPcrId = null;
    mrq_pendingAfeeId = null;
    // Administration Fee: the RFA FMD just raised for an approved billing's fee — PATCH /admin-fee/billings/{id}/rfa (AdminFeeService::linkRfa(),
    // FMD / superadmin only). The Admin Fee DV is made on this RFA once it is Approved.
    if (afeeId && allocationId && !edit) {
        try {
            await mrq_request(`${MRQ_BASE}/admin-fee/billings/${encodeURIComponent(afeeId)}/rfa`, {
                method : 'PATCH',
                headers: { 'Content-Type': 'application/json' },
                body   : JSON.stringify({ allocation_id: allocationId }),
            });
            mrq_toast('Linked to the admin fee billing.', 'success');
        } catch (e) {
            mrq_toast(`The RFA was saved, but it could not be linked to the admin fee billing: ${e.message}`, 'warning');
        }
    }
    if (pcrId && allocationId && !edit) {
        try {
            await mrq_request(`${MRQ_BASE}/petty-cash-vouchers/replenishments/${encodeURIComponent(pcrId)}/rfa`, {
                method : 'PATCH',
                headers: { 'Content-Type': 'application/json' },
                body   : JSON.stringify({ allocation_id: allocationId }),
            });
            mrq_toast('Linked to the petty cash replenishment.', 'success');
        } catch (e) {
            mrq_toast(`The RFA was saved, but it could not be linked to the replenishment: ${e.message}`, 'warning');
        }
    }
    if (!pcfId || !allocationId || edit) return;
    try {
        await mrq_request(`${MRQ_BASE}/petty-cash-funds/update/${encodeURIComponent(pcfId)}`, {
            method : 'PATCH',
            headers: { 'Content-Type': 'application/json' },
            body   : JSON.stringify({ allocation_id: allocationId }),
        });
        mrq_toast('Linked to the petty cash fund.', 'success');
    } catch (e) {
        mrq_toast(`The RFA was saved, but it could not be linked to the petty cash fund: ${e.message}`, 'warning');
    }
}
window.mrq_onMemoSaved = mrq_onMemoSaved;

// opts is handed straight to the form modal — { directCoe: true } opens a new RFA/LAA with its first
// COE Account block already added, { requestedAmount: n } pre-fills that block's Requested Amount, and
// { payeeName } fills the Payee. The Petty Cash Fund registry's "Create RFA" arrives with all three
// (?open=new&coe=1&amount=…&payee=…): the fund's Authorized Amount and its accountable officer, the
// custodian the advance is made out to — see mrq_openFromUrl().
function mrq_new(opts) {
    if (!window.cbaModal) {
        mrq_toast('The memo request form could not be loaded. Please refresh the page.', 'error');
        return;
    }
    window.cbaModal.open(null, opts);
}

// Edit: the same form modal as "New", opened on that record — window.cbaModal.open(id) loads it and saves it back. It used to
// navigate to the full-page BudgetAllocationForm, a separate page with its own permission, so a user who can create (the
// modal) got "no permission" on Edit.
function mrq_edit(id) {
    if (!window.cbaModal) {
        mrq_toast('The memo request form could not be loaded. Please refresh the page.', 'error');
        return;
    }
    window.cbaModal.open(id);
}

// Create CAF: the CAF form modal (form/caf-form.php, window.cafModal) opened on this RFA — it comes up with the RFA already
// selected in its RFA field. RFA rows only (see mrq_actionMenu()).
function mrq_createCaf(id) {
    if (!window.cafModal) {
        mrq_toast('The CAF form could not be loaded. Please refresh the page.', 'error');
        return;
    }
    window.cafModal.open(id);
}

// Called by the CAF form (form/caf-form.php) once a CAF has been saved for an RFA: that row now has one, so its Create CAF
// action goes away without reading the list again.
function mrq_onCafCreated(allocationId) {
    const row = mrq_rows.find(r => Number(r.allocation_id) === Number(allocationId));
    if (!row) return;
    row.caf_count = (Number(row.caf_count) || 0) + 1;
    mrq_renderTable(mrq_rows);
}

/* ── Print ─────────────────────────────────────────────────── */
// The printed form of a SAVED record. The API builds the print payload from the record (GET /print/payload/..., app/routes/
// print.php) and the shared print preview opens on it — HTML preview, PDF / DOCX download, letterhead — exactly as the memo
// form's own Print Preview does. Used by the Actions menu and by the request details modal (readone/memo-process-readone.php).
let mrq_printing = false;   // a print is being prepared: a second click is ignored

// An RFA opens with the preview's Full RFA | Part II only switch for an FMD user / superadmin (it is ONE Print item for everybody:
// FMD picks which of its two prints inside the preview — readone/print-preview-readone.php). opts.part2: open straight onto
// "Part II only" instead of the default Full RFA — readone/memo-process-readone.php's own "Print Part II (FMD)" footer button
// (mrq_printAllocationPart2()); the switch is still right there to flip back to the Full RFA.
async function mrq_openPrint(url, opts = {}) {
    if (mrq_printing) return;
    if (typeof prp_open !== 'function') {
        mrq_toast('The print preview could not be loaded. Please refresh the page.', 'error');
        return;
    }
    mrq_printing = true;
    window.PagePreloader?.show();
    try {
        const json = await mrq_request(url);            // { success, doc, payload }
        window.PagePreloader?.hide();                   // the preview shows its own "generating" state
        const isRfa = json.doc === 'RFA';
        // The Budget Officer (not a superadmin) never gets a choice here: Part I is the originating office's own
        // part, not FMD's — only Part II (FMD's own figures) is theirs to print, forced on with no switch back
        // to Full RFA at all. Every other FMD user (Division Chief and up) and admin keep the full switch.
        const budgetOfficerOnly = isRfa && MRQ_IS_BUDGET_OFFICER && !MRQ_IS_ADMIN;
        const partTwoChoice = isRfa && (MRQ_IS_FMD || MRQ_IS_ADMIN) && !budgetOfficerOnly;
        await prp_open(json.payload, { type: json.doc, partTwoChoice, forcePart2: budgetOfficerOnly });
        if (opts.part2 && partTwoChoice && typeof prp_setMode === 'function') await prp_setMode(true);
    } catch (e) {
        mrq_toast(e.message, 'error');
    } finally {
        window.PagePreloader?.hide();
        mrq_printing = false;
    }
}

// A memo request: CBA / RFA / LAA, by its allocation type.
function mrq_printAllocation(id) { return mrq_openPrint(`${MRQ_BASE}/print/payload/allocation/${encodeURIComponent(id)}`); }

// Same, but an RFA opens straight onto "Part II only" (FMD's footer shortcut) instead of the default Full RFA.
function mrq_printAllocationPart2(id) { return mrq_openPrint(`${MRQ_BASE}/print/payload/allocation/${encodeURIComponent(id)}`, { part2: true }); }

// A CAF, by its own id (fims.caf.id).
function mrq_printCaf(cafId)     { return mrq_openPrint(`${MRQ_BASE}/print/payload/caf/${encodeURIComponent(cafId)}`); }

// A CAF PREVIEW — an RFA that has no fims.caf row yet (still under review: readone/memo-process-readone.php's
// "Print CAF (Preview)" footer button, Budget Officer step onward), by its own allocation_id. Built straight from
// the RFA (PrintPayloadService::forCafPreview()); the printed page itself says so, so it can't be mistaken for a
// real, signed CAF once one exists.
function mrq_printCafPreview(allocationId) { return mrq_openPrint(`${MRQ_BASE}/print/payload/caf-preview/${encodeURIComponent(allocationId)}`); }

// "Print CAF" on an RFA row. The row does not know its CAFs, so they are looked up first: none -> say so; one -> print it;
// several -> print the latest (the request details' Print menu lists each CAF).
async function mrq_printCafOfRfa(allocationId) {
    if (mrq_printing) return;
    let cafs;
    window.PagePreloader?.show();
    try {
        cafs = (await mrq_request(`${MRQ_BASE}/caf/all?allocation_id=${encodeURIComponent(allocationId)}`)).data ?? [];
    } catch (e) {
        mrq_toast(e.message, 'error');
        return;
    } finally {
        window.PagePreloader?.hide();
    }
    if (!cafs.length) {
        mrq_toast('This RFA has no CAF yet — use "Create CAF" first.', 'info');
        return;
    }
    if (cafs.length > 1) {
        mrq_toast(`This RFA has ${cafs.length} CAFs — printing the latest. Open View and use Print to choose another.`, 'info');
    }
    return mrq_printCaf(cafs[cafs.length - 1].id);      // oldest first: the last one is the latest
}

/* ── Submit for Review: Draft -> For Review ───────────────── */
// The id of the memo-request status called `name`. It is looked up in the statuses loaded at start-up; when it is not
// there they are read again once (it may have been added since the page opened). Throws when it still isn't set up.
async function mrq_statusId(name) {
    const find = () => MRQ_LOOKUPS.statuses.find(s => mrq_sameStatus(s.name, name));
    let hit = find();
    if (!hit) {
        const json = await mrq_request(MRQ_LOOKUP_SOURCES.statuses);
        MRQ_LOOKUPS.statuses = json.data ?? [];
        mrq_fillFilters();   // the Status filter now offers it too (what is selected stays selected)
        hit = find();
    }
    if (!hit) {
        throw new Error(`The status "${name}" is not set up in the database yet, so nothing was changed. ` +
            'Ask an administrator to run the SQL installer (node install_system.js --sql-only).');
    }
    return Number(hit.id);
}

// "Submit for Review" in a Draft row's Actions menu: after a confirmation, sets the request's status to For Review — the same
// status the memo form's "Submit for Review" gives — and refreshes the list.
async function mrq_preview(id) {
    const row = mrq_rows.find(r => Number(r.allocation_id) === Number(id));
    if (!row || !mrq_isDraft(row)) {
        mrq_toast(`Only a ${MRQ_STATUS_DRAFT} request can be submitted for review.`, 'warning');
        return;
    }
    const ref = mrq_refOf(row) ? `"${mrq_refOf(row)}"` : `#${id}`;
    if (!confirm(`Submit memo request ${ref} for review? Its status will change from ${MRQ_STATUS_DRAFT} to ${MRQ_STATUS_REVIEW}.`)) return;

    window.PagePreloader?.show();
    try {
        // looked up first: when the status is missing this throws and nothing has been changed
        const statusId = await mrq_statusId(MRQ_STATUS_REVIEW);
        await mrq_request(`${MRQ_API}/update/${encodeURIComponent(id)}`, {
            method : 'PATCH',
            headers: { 'Content-Type': 'application/json' },
            body   : JSON.stringify({ status_id: statusId }),
        });
        mrq_toast(`Memo request ${ref} submitted for review.`, 'success');
        mrq_load();
    } catch (e) {
        mrq_toast(e.message, 'error');
    } finally {
        window.PagePreloader?.hide();
    }
}

// "Fully Utilized" in an Approved CBA row's Actions menu — one-way (BudgetAllocationService::update() itself
// refuses a second call). Releases whatever the CBA never drew: its unused COB earmark
// (BudgetLineItemService::releaseUnusedCbaRemainder()) and its own SARO charge, both down to only what was
// actually drawn by a child RFA/LAA (BudgetAllocationService::syncSaroLedger()).
async function mrq_fullyUtilized(id) {
    const row = mrq_rows.find(r => Number(r.allocation_id) === Number(id));
    if (!row || String(row.allocation_type || '').toUpperCase() !== 'CBA' || !mrq_isApproved(row)) {
        mrq_toast('Only an Approved CBA can be marked Fully Utilized.', 'warning');
        return;
    }
    const ref = mrq_refOf(row) ? `"${mrq_refOf(row)}"` : `#${id}`;
    Swal.fire({
        title: 'Mark Fully Utilized',
        text: `Mark CBA ${ref} Fully Utilized? Whatever it never drew into an RFA/LAA is released back to the COB and the SARO — this cannot be undone.`,
        icon: 'warning',
        showCancelButton: true,
        confirmButtonText: 'Yes, mark it',
        cancelButtonText: 'Cancel',
        confirmButtonColor: '#0f2045',
    }).then(result => {
        if (result.isConfirmed) mrq_doFullyUtilized(id, ref);
    });
}

async function mrq_doFullyUtilized(id, ref) {
    window.PagePreloader?.show();
    try {
        await mrq_request(`${MRQ_API}/update/${encodeURIComponent(id)}`, {
            method : 'PATCH',
            headers: { 'Content-Type': 'application/json' },
            body   : JSON.stringify({ is_fully_utilized: true }),
        });
        mrq_toast(`CBA ${ref} marked Fully Utilized.`, 'success');
        mrq_load();
    } catch (e) {
        mrq_toast(e.message, 'error');
    } finally {
        window.PagePreloader?.hide();
    }
}

/* ── Delete (soft) ─────────────────────────────────────────── */
async function mrq_delete(id) {
    const row = mrq_rows.find(r => Number(r.allocation_id) === Number(id));
    const ref = row && mrq_refOf(row) ? `"${mrq_refOf(row)}"` : `#${id}`;
    if (!confirm(`Delete memo request ${ref}? It will no longer appear in the list.`)) return;

    window.PagePreloader?.show();
    try {
        await mrq_request(`${MRQ_API}/delete/${encodeURIComponent(id)}`, { method: 'DELETE' });
        mrq_toast('Memo request deleted successfully.', 'success');
        // deleting the last row of a page would leave an empty page behind
        if (mrq_rows.length === 1 && mrq_page > 1) mrq_page--;
        mrq_load();
    } catch (e) {
        mrq_toast(e.message, 'error');
    } finally {
        window.PagePreloader?.hide();
    }
}

/* ── Helpers ───────────────────────────────────────────────── */
function mrq_esc(text) {
    if (text === null || text === undefined || text === '') return '';
    const d = document.createElement('div');
    d.textContent = text;
    return d.innerHTML.replace(/"/g, '&quot;');
}

// SweetAlert2 toast — same convention as _shared/notification.php's Swal.fire({toast:true, ...}) calls.
// Loaded globally by views/layout.php (js/sweetalert2.all.min.js), so Swal is always available here.
function mrq_toast(msg, type = 'info') {
    const icons = { success: 'success', error: 'error', warning: 'warning', info: 'info' };
    Swal.fire({
        icon: icons[type] || icons.info,
        text: msg,                 // text, not html — messages may contain server text
        toast: true,
        position: 'top-end',
        showConfirmButton: false,
        timer: 4000,
        timerProgressBar: true,
    });
}
</script>
