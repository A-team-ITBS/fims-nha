<?php
/**
 * Petty Cash Fund Registry — the page behind views/PcfPage.php (PcfPage, menu "Petty Cash Fund").
 *
 * Step 2 of the Petty Cash flow. Step 1 lives on the Accountable Officer page
 * (app/pages/accountable-officer-page.php): the Petty Cash Custodian (PCC) must be registered there
 * FIRST, because that registry is the source of the custodian's basic information. Establishing a
 * fund here therefore only asks for what the registry does not already know — the officer is picked
 * from it, and their Responsibility Center, GL account and sub-ledger are filled in automatically
 * from their registry row (GET /petty-cash-funds/officer-defaults/{id}). The RC stays editable: a
 * fund may be established for an office other than the one the officer is registered against.
 *
 * This file is the LIST side — header, KPI cards, filters, table, row actions and the shared pcf_
 * helper layer (pcf_api / pcf_esc / pcf_toast / pcf_load) + the lookups loaded once for both sides.
 * The Establish / Edit modal is form/pcf-form.php, included from the markup below; it shares this
 * pcf_ namespace and is reached through pcf_openModal() / pcf_edit().
 *
 * API: app/routes/petty_cash_fund.php -> PettyCashFundService -> fims.petty_cash_funds.
 * Fund Source is fims.type_of_fund (/type_of_fund/all), the same lookup the COB lines use.
 * Supporting Documents follow the standard two-step the memo request form uses: each file goes to
 * POST /upload/file for its storage link, then the batch to POST /upload/multi-upload, whose
 * multiple_node_id is PATCHed onto the fund.
 *
 * APPROVAL — not wired up yet, by design. A fund is Active the moment it is established. The status
 * column, its seeded statuses and the status_change_log trail are already in place
 * (PettyCashFundService::REVIEW_STEPS explains exactly what turning a chain on involves), so this
 * page shows a real Status column and offers Close / Re-activate rather than pretending there is
 * nothing to track. Approve / Return actions belong next to them once the chain exists.
 *
 * NOTE: this file previously held a straight port of the REGIONAL project's Cash Advance / PCV
 * processing screen ("1.5 Petty Cash Fund Processing"/petty-cash.php). That is a different screen
 * from this registry and none of its API existed here; it was replaced rather than extended. The
 * original is untouched in the REGIONAL project if the disbursement side is built later.
 */

namespace PHPMaker2024\FIMS;

$_pcf_api = Config('API.FIMS_URL');

// The Petty Cash Voucher tab (step 4 of the flow) is meant to be the custodian's own screen, not
// every user who can open this registry — gated to the Petty Cash Custodian role (uac.user_levels
// id 18, "00 - uac/04 - seed_data/08 - petty_cash_custodian_role.sql") plus System Administrator,
// same -1 admin-bypass convention fund-registry-page.php/pricing-page.php already use.
//
// COMMENTED OUT FOR NOW — role 18 has not been assigned to any test account yet, so gating on it
// hides the tab from everyone. Uncomment once a custodian account has that role, and delete the
// `true` fallback below.
// $_pcf_userId = (int) CurrentUserID();
// $_pcf_userLevels = array_map('intval', explode(',', (string) CurrentUserLevel()));
// $_pcf_canViewVoucher = $_pcf_userId === -1 || in_array(-1, $_pcf_userLevels, true) || in_array(18, $_pcf_userLevels, true);
$_pcf_canViewVoucher = true;
?>

<link rel="stylesheet" href="/_shared/css/nha-fims.css?v=<?= @filemtime($_SERVER['DOCUMENT_ROOT'] . '/_shared/css/nha-fims.css') ?>" />

<style>
/* ── Actions dropdown — same pattern as the Accountable Officer page ───────── */
#pcf-root .nha-tools-menu { position:relative;display:inline-block; }
#pcf-root .nha-menu-trigger { display:inline-flex;align-items:center;gap:5px;padding:5px 10px;border-radius:6px;
    font-size:11px;font-weight:600;cursor:pointer;border:1px solid var(--afims-border, #E4ECF2);
    background:var(--afims-surface, #FFFFFF);color:var(--afims-text, #1A1B21);white-space:nowrap;
    font-family:'IBM Plex Sans',sans-serif;transition:all .15s; }
#pcf-root .nha-menu-trigger:hover { background:var(--afims-surface-subtle, #F4F7FA);border-color:var(--afims-text-disabled, #A9AAB8); }
#pcf-root .nha-menu-trigger svg { width:12px;height:12px;flex-shrink:0; }
.pcf-dropdown { display:none;position:fixed;min-width:180px;background:var(--afims-surface, #FFFFFF);
    border:1px solid var(--afims-border, #E4ECF2);border-radius:8px;box-shadow:0 8px 24px rgba(0,0,0,.12);
    z-index:9999;padding:4px 0; }
.pcf-dropdown.open { display:block; }
.pcf-menu-item { display:flex;align-items:center;gap:8px;padding:8px 12px;font-size:12px;font-weight:500;
    color:var(--afims-text, #1A1B21);text-decoration:none;white-space:nowrap;cursor:pointer;
    border:none;background:none;width:100%;text-align:left;transition:background .1s; }
.pcf-menu-item:hover { background:var(--afims-surface-subtle, #F4F7FA);color:var(--afims-heading-fill, #000E3E); }
.pcf-menu-item.danger:hover { background:var(--afims-danger-soft, #FAE1E3);color:var(--afims-danger, #DC3545); }
.pcf-menu-divider { border-top:1px solid var(--afims-border, #E4ECF2);margin:3px 0; }

/* The RFA reference under a fund's PCF number (pcf_rfaSubLine) — secondary to it, same muted
   treatment the other sub-lines in this app use. */
.pcf-rfa-sub { margin-top:3px;font-size:11px;color:var(--afims-text-muted, #62657E);font-family:'IBM Plex Mono',monospace; }

/* The Establish / Edit modal brings its own CSS (#pcf-overlay, #pcf-card, .pcf-input, .pcf-btn…)
   — see form/pcf-form.php, included below. Nothing here styles it. */
</style>

<div id="pcf-root" class="nha-root">

    <!-- ── HEADER ───────────────────────────────────────────── -->
    <div class="nha-hdr no-print">
        <div class="nha-hdr-l">
            <div class="nha-hdr-ico">
                <svg width="22" height="22" fill="none" viewBox="0 0 24 24" stroke="#fff" stroke-width="1.8">
                    <path stroke-linecap="round" stroke-linejoin="round"
                          d="M17 9V7a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2m2 4h10a2 2 0 002-2v-6a2 2 0 00-2-2H9a2 2 0 00-2 2v6a2 2 0 002 2zm7-5a2 2 0 11-4 0 2 2 0 014 0z"/>
                </svg>
            </div>
            <div>
                <div class="nha-hdr-title">Petty Cash Fund Registry</div>
            </div>
        </div>
        <div class="nha-hdr-r">
            <button id="pcf-refresh" type="button" class="nha-btn-hdr" title="Refresh">
                <svg width="13" height="13" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/></svg>
                Refresh
            </button>
            <!-- PCF Management: each shows only on its own tab — see pcf_switchTab(). -->
            <button id="pcf-adjust-btn" type="button" class="nha-btn-hdr" style="display:none;background:var(--afims-success, #11A752);" title="Increase or decrease a petty cash fund's authorized amount">
                <svg width="13" height="13" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M7 16V4m0 0L3 8m4-4l4 4m6 0v12m0 0l4-4m-4 4l-4-4"/></svg>
                New Adjustment Request
            </button>
            <button id="pcf-closure-btn" type="button" class="nha-btn-hdr" style="display:none;background:var(--afims-success, #11A752);" title="Request / review the closure of a petty cash fund">
                <svg width="13" height="13" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M18.364 18.364A9 9 0 005.636 5.636m12.728 12.728A9 9 0 015.636 5.636m12.728 12.728L5.636 5.636"/></svg>
                New Closure Request
            </button>
            <button id="pcvr-new-btn" type="button" class="nha-btn-hdr" style="display:none;background:var(--afims-success, #11A752);" title="Pick the liquidated PCVs to replenish" onclick="pcvr_open()">
                <svg width="13" height="13" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4v16m8-8H4"/></svg>
                New Replenishment
            </button>
            <button id="pcf-add" type="button" class="nha-btn-hdr" style="background:var(--afims-success, #11A752);" title="Establish a petty cash fund">
                <svg width="13" height="13" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4v16m8-8H4"/></svg>
                Establish Petty Cash Fund
            </button>
            <?php if ($_pcf_canViewVoucher): ?>
            <!-- Shown instead of "Establish Petty Cash Fund" while the Petty Cash Voucher tab is
                 selected (pcf_switchTab). pcv_triggerAdd() needs a fund picked in that tab's filter. -->
            <!-- Between Refresh and Add: shown only while a fund is funded (its Disbursement Voucher Released) but not yet
                 acknowledged by the custodian — pcv_refreshAckButton(). PCVs can't be recorded until it is acknowledged. -->
            <button id="pcv-ack" type="button" class="nha-btn-hdr" style="display:none;background:var(--afims-warning, #D97706);" title="Confirm you received the fund's money" onclick="pcv_acknowledgeFund()">
                <svg width="13" height="13" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
                Acknowledge Fund
            </button>
            <button id="pcv-add" type="button" class="nha-btn-hdr" style="display:none;background:var(--afims-success, #11A752);" title="Add a petty cash voucher" onclick="pcv_triggerAdd()">
                <svg width="13" height="13" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4v16m8-8H4"/></svg>
                Add Petty Cash Voucher
            </button>
            <?php endif; ?>
        </div>
    </div>

    <!-- ── TABS — Petty Cash Fund (the registry below) / Petty Cash Voucher (step 4 of the
         flow: once the custodian acknowledges the fund, they record disbursements against it
         here). Same tab pattern app/pages/accountable-officer-page.php uses. The Voucher tab is
         a placeholder for now — its list/form lands in a later change. Only shown to the Petty
         Cash Custodian role (+ System Administrator) — see $_pcf_canViewVoucher above. ── -->
    <div class="nha-tabs no-print">
        <button type="button" class="nha-tab active" data-pcf-tab="fund" onclick="pcf_switchTab('fund')">Petty Cash Fund</button>
        <?php if ($_pcf_canViewVoucher): ?>
        <button type="button" class="nha-tab" data-pcf-tab="voucher" onclick="pcf_switchTab('voucher')">Petty Cash Voucher</button>
        <button type="button" class="nha-tab" data-pcf-tab="rep" onclick="pcf_switchTab('rep')">Replenishments</button>
        <?php endif; ?>
        <button type="button" class="nha-tab" data-pcf-tab="review" onclick="pcf_switchTab('review')">Replenishment Review</button>
        <button type="button" class="nha-tab" data-pcf-tab="adjust" onclick="pcf_switchTab('adjust')">Fund Adjustments</button>
        <button type="button" class="nha-tab" data-pcf-tab="closure" onclick="pcf_switchTab('closure')">Fund Closures</button>
    </div>

    <div id="pcf-tab-fund">

    <!-- ── KPI CARDS (every row matching the filters, not just this page) ── -->
    <div class="nha-summary">
        <div class="nha-sc nha-sc-navy">
            <div class="nha-sc-top"><div>
                <div class="nha-sc-label">Total Funds</div>
                <div class="nha-sc-val" id="pcf-kpi-total">—</div>
            </div></div>
            <p class="nha-kpi-sub">Matches current filters</p>
        </div>
        <div class="nha-sc nha-sc-green">
            <div class="nha-sc-top"><div>
                <div class="nha-sc-label">Active</div>
                <div class="nha-sc-val" id="pcf-kpi-active">—</div>
            </div></div>
            <p class="nha-kpi-sub">Funds in use</p>
        </div>
        <div class="nha-sc nha-sc-amber">
            <div class="nha-sc-top"><div>
                <div class="nha-sc-label">For Approval</div>
                <div class="nha-sc-val" id="pcf-kpi-approval">—</div>
            </div></div>
            <p class="nha-kpi-sub">Awaiting review</p>
        </div>
        <div class="nha-sc nha-sc-blue">
            <div class="nha-sc-top"><div>
                <div class="nha-sc-label">Total Authorized</div>
                <div class="nha-sc-val" id="pcf-kpi-amount">—</div>
            </div></div>
            <p class="nha-kpi-sub">Active funds only</p>
        </div>
    </div>

    <!-- ── FILTERS ──────────────────────────────────────────── -->
    <div class="nha-filters no-print">
        <div class="nha-filter-row">
            <div class="nha-filter-group">
                <label class="nha-filter-label">Status</label>
                <select id="pcf-filter-status" class="nha-filter-select">
                    <option value="">All Status</option>
                </select>
            </div>
            <div class="nha-filter-group">
                <label class="nha-filter-label">Fund Source</label>
                <select id="pcf-filter-fund" class="nha-filter-select">
                    <option value="">All Fund Sources</option>
                </select>
            </div>
            <div class="nha-filter-group nha-filter-group-search">
                <label class="nha-filter-label">Search</label>
                <div class="nha-filter-search-wrap">
                    <svg class="nha-filter-search-icon" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/>
                    </svg>
                    <input type="text" id="pcf-filter-search" class="nha-filter-input" placeholder="Search PCF no., custodian, office…">
                    <button class="nha-filter-clear-btn" id="pcf-search-clear" hidden type="button">&times;</button>
                </div>
            </div>
        </div>
    </div>

    <!-- ── TABLE ────────────────────────────────────────────── -->
    <div class="nha-table-wrap">
        <div class="nha-tbl-scroll">
            <table class="nha-tbl">
                <thead>
                    <tr>
                        <th>#</th>
                        <th>PCF No.</th>
                        <th>Accountable Officer</th>
                        <th>Responsibility Center</th>
                        <th>Fund Source</th>
                        <th style="text-align:right;">Authorized Amount</th>
                        <th>Status</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody id="pcf-tbody">
                    <tr><td colspan="8"><div class="nha-loader"><div class="nha-spinner-sm"></div> Loading…</div></td></tr>
                </tbody>
            </table>
        </div>
        <div class="nha-pag-wrap">
            <span class="nha-pag-info">Showing <strong><span id="pcf-from">0</span>–<span id="pcf-to">0</span></strong> of <strong><span id="pcf-total">0</span></strong></span>
            <div id="pcf-pagination" class="nha-pag-btns"></div>
        </div>
    </div>

    <!-- Establish / Edit modal — its CSS, markup and JS (pcf_openModal, pcf_save, the
         Supporting Documents rows…) all live in the form file. -->
    <?php include __DIR__ . '/form/pcf-form.php'; ?>

    <!-- Read-only View modal (Actions → View): pcfv_open(id). -->
    <?php include __DIR__ . '/readone/pcf-readone.php'; ?>

    </div><!-- /#pcf-tab-fund -->

    <!-- ── Replenishment Review tab (Accounting, step 10). The list + review code is in form/pcf-review-form.php. ── -->
    <div id="pcf-tab-review" style="display:none;">
        <div class="nha-filters no-print">
            <div class="nha-filter-row">
                <div class="nha-filter-group">
                    <label class="nha-filter-label">Status</label>
                    <select id="pcfr-filter-status" class="nha-filter-select">
                        <option value="">All Status</option>
                        <option value="FOR_REVIEW">For Accounting review</option>
                        <option value="APPROVED">Verified</option>
                        <option value="RETURNED">Returned</option>
                    </select>
                </div>
                <div class="nha-filter-group nha-filter-group-search">
                    <label class="nha-filter-label">Search</label>
                    <div class="nha-filter-search-wrap">
                        <svg class="nha-filter-search-icon" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>
                        <input type="text" id="pcfr-filter-search" class="nha-filter-input" placeholder="Search replenishment no., PCF no., custodian…">
                    </div>
                </div>
            </div>
        </div>
        <div class="nha-table-wrap">
            <div class="nha-tbl-scroll">
                <table class="nha-tbl">
                    <thead><tr><th>#</th><th>Replenishment</th><th>PCF</th><th>Period</th><th style="text-align:right;">PCVs</th><th style="text-align:right;">Amount</th><th>Status</th><th>RFA</th><th>Actions</th></tr></thead>
                    <tbody id="pcfr-tbody"><tr><td colspan="9"><div class="nha-loader"><div class="nha-spinner-sm"></div> Loading…</div></td></tr></tbody>
                </table>
            </div>
            <div class="nha-pag-wrap"><span class="nha-pag-info">Showing <strong><span id="pcfr-count">0</span></strong> replenishment(s)</span></div>
        </div>
    </div>

    <!-- ── Fund Adjustments tab (PCF Management). The list + review code is in form/pcf-adjust-form.php; the request modal is opened by the header's "New Adjustment Request". ── -->
    <div id="pcf-tab-adjust" style="display:none;">
        <div class="nha-filters no-print">
            <div class="nha-filter-row">
                <div class="nha-filter-group">
                    <label class="nha-filter-label">Status</label>
                    <select id="pcfa-filter-status" class="nha-filter-select">
                        <option value="">All Status</option>
                        <option value="PENDING">Pending</option>
                        <option value="APPROVED">Approved</option>
                        <option value="REJECTED">Rejected</option>
                    </select>
                </div>
                <div class="nha-filter-group nha-filter-group-search">
                    <label class="nha-filter-label">Search</label>
                    <div class="nha-filter-search-wrap">
                        <svg class="nha-filter-search-icon" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>
                        <input type="text" id="pcfa-filter-search" class="nha-filter-input" placeholder="Search request no., PCF no., custodian, reason…">
                    </div>
                </div>
            </div>
        </div>
        <div class="nha-table-wrap">
            <div class="nha-tbl-scroll">
                <table class="nha-tbl">
                    <thead><tr><th>#</th><th>Request</th><th>PCF</th><th>Adjustment</th><th>Reason</th><th>Documents</th><th>Status</th><th>Actions</th></tr></thead>
                    <tbody id="pcfa-tbody"><tr><td colspan="9"><div class="nha-loader"><div class="nha-spinner-sm"></div> Loading…</div></td></tr></tbody>
                </table>
            </div>
            <div class="nha-pag-wrap"><span class="nha-pag-info">Showing <strong><span id="pcfa-count">0</span></strong> request(s)</span></div>
        </div>
    </div>

    <!-- ── Fund Closures tab (PCF Management). The list + review code is in form/pcf-closure-form.php; the request modal is opened by the header's "New Closure Request". ── -->
    <div id="pcf-tab-closure" style="display:none;">
        <div class="nha-filters no-print">
            <div class="nha-filter-row">
                <div class="nha-filter-group">
                    <label class="nha-filter-label">Status</label>
                    <select id="pcfc-filter-status" class="nha-filter-select">
                        <option value="">All Status</option>
                        <option value="PENDING">Pending</option>
                        <option value="APPROVED">Approved</option>
                        <option value="REJECTED">Rejected</option>
                    </select>
                </div>
                <div class="nha-filter-group nha-filter-group-search">
                    <label class="nha-filter-label">Search</label>
                    <div class="nha-filter-search-wrap">
                        <svg class="nha-filter-search-icon" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>
                        <input type="text" id="pcfc-filter-search" class="nha-filter-input" placeholder="Search request no., PCF no., custodian, reason…">
                    </div>
                </div>
            </div>
        </div>
        <div class="nha-table-wrap">
            <div class="nha-tbl-scroll">
                <table class="nha-tbl">
                    <thead><tr><th>#</th><th>Request</th><th>PCF</th><th>Reason</th><th>Authority</th><th>Status</th><th>Actions</th></tr></thead>
                    <tbody id="pcfc-tbody"><tr><td colspan="9"><div class="nha-loader"><div class="nha-spinner-sm"></div> Loading…</div></td></tr></tbody>
                </table>
            </div>
            <div class="nha-pag-wrap"><span class="nha-pag-info">Showing <strong><span id="pcfc-count">0</span></strong> request(s)</span></div>
        </div>
    </div>

    <!-- The Fund Adjustment / Fund Closure request modals. Outside #pcf-tab-fund on purpose: a fixed overlay inside a hidden tab is hidden with it,
         and their header buttons show only on their own tabs. -->
    <?php include __DIR__ . '/form/pcf-closure-form.php'; ?>
    <?php include __DIR__ . '/form/pcf-review-form.php'; ?>
    <?php include __DIR__ . '/form/pcf-adjust-form.php'; ?>

    <?php if ($_pcf_canViewVoucher): ?>
    <!-- ── Petty Cash Voucher tab — Petty Cash Custodian role only. Step 4 of the Petty Cash flow:
         recording disbursements against an acknowledged fund ("sundin na lang natin yung layout
         nila"). Backed by app/routes/petty_cash_voucher.php -> PettyCashVoucherService ->
         fims.petty_cash_vouchers; the Add/Liquidate modals live in form/pcv-form.php. ── -->
    <div id="pcf-tab-voucher" style="display:none;">

        <!-- The Add Petty Cash Voucher button lives in the page header (#pcv-add) — pcv_triggerAdd()
             requires a fund to be picked first (the Fund filter below doubles as that picker), then
             hands its context to form/pcv-form.php's pcvf_openAdd(). -->

        <!-- ── KPI CARDS ── (the first two follow the Fund filter: authorized amount and what is left of it) -->
        <div class="nha-summary nha-summary-flex">
            <div class="nha-sc nha-sc-navy">
                <div class="nha-sc-top"><div>
                    <div class="nha-sc-label">Authorized Amount</div>
                    <div class="nha-sc-val" id="pcv-kpi-authorized">—</div>
                </div></div>
                <p class="nha-kpi-sub">Of the selected fund</p>
            </div>
            <div class="nha-sc nha-sc-green">
                <div class="nha-sc-top"><div>
                    <div class="nha-sc-label">Balance</div>
                    <div class="nha-sc-val" id="pcv-kpi-balance">—</div>
                </div></div>
                <p class="nha-kpi-sub">Authorized less vouchers drawn</p>
            </div>
            <div class="nha-sc nha-sc-navy">
                <div class="nha-sc-top"><div>
                    <div class="nha-sc-label">Total Vouchers</div>
                    <div class="nha-sc-val" id="pcv-kpi-total">—</div>
                </div></div>
                <p class="nha-kpi-sub">Matches current filters</p>
            </div>
            <div class="nha-sc nha-sc-green">
                <div class="nha-sc-top"><div>
                    <div class="nha-sc-label">Released</div>
                    <div class="nha-sc-val" id="pcv-kpi-released">—</div>
                </div></div>
                <p class="nha-kpi-sub">Already disbursed</p>
            </div>
            <div class="nha-sc nha-sc-amber">
                <div class="nha-sc-top"><div>
                    <div class="nha-sc-label">For Liquidation</div>
                    <div class="nha-sc-val" id="pcv-kpi-liquidation">—</div>
                </div></div>
                <p class="nha-kpi-sub">Awaiting liquidation</p>
            </div>
            <div class="nha-sc nha-sc-blue">
                <div class="nha-sc-top"><div>
                    <div class="nha-sc-label">Total Amount</div>
                    <div class="nha-sc-val" id="pcv-kpi-amount">—</div>
                </div></div>
                <p class="nha-kpi-sub">Vouchers matching current filters</p>
            </div>
        </div>

        <!-- ── FILTERS ── -->
        <div class="nha-filters no-print">
            <div class="nha-filter-row">
                <div class="nha-filter-group">
                    <label class="nha-filter-label">Petty Cash Fund</label>
                    <select id="pcv-filter-fund" class="nha-filter-select">
                        <option value="">All Funds</option>
                    </select>
                </div>
                <div class="nha-filter-group">
                    <label class="nha-filter-label">Status</label>
                    <select id="pcv-filter-status" class="nha-filter-select">
                        <option value="">All Status</option>
                    </select>
                </div>
                <div class="nha-filter-group nha-filter-group-search">
                    <label class="nha-filter-label">Search</label>
                    <div class="nha-filter-search-wrap">
                        <svg class="nha-filter-search-icon" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/>
                        </svg>
                        <input type="text" id="pcv-filter-search" class="nha-filter-input" placeholder="Search PCV no., payee, particulars…">
                        <button class="nha-filter-clear-btn" id="pcv-search-clear" hidden type="button">&times;</button>
                    </div>
                </div>
            </div>
        </div>

        <!-- ── TABLE ── -->
        <div class="nha-table-wrap">
            <div class="nha-tbl-scroll">
                <table class="nha-tbl">
                    <thead>
                        <tr>
                            <th>#</th>
                            <th>PCV No.</th>
                            <th>Petty Cash Fund</th>
                            <th>Particulars</th>
                            <th style="text-align:right;">Amount</th>
                            <th>Status</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody id="pcv-tbody">
                        <tr><td colspan="7"><div class="nha-empty nha-empty-sm"><span class="nha-empty-title">No petty cash vouchers found.</span><p class="nha-kpi-sub">This list, its filters and the voucher form land in a later change.</p></div></td></tr>
                    </tbody>
                </table>
            </div>
            <div class="nha-pag-wrap">
                <span class="nha-pag-info">Showing <strong><span id="pcv-from">0</span>–<span id="pcv-to">0</span></strong> of <strong><span id="pcv-total">0</span></strong></span>
                <div id="pcv-pagination" class="nha-pag-btns"></div>
            </div>
        </div>

    </div>

    <!-- ── Replenishments tab (custodian): the replenishment records — Draft -> RFA -> DV -> Released -> Submit to Accounting. Code: form/pcv-replenish-form.php (pcvr_). ── -->
    <div id="pcf-tab-rep" style="display:none;">
        <div class="nha-filters no-print">
            <div class="nha-filter-row">
                <div class="nha-filter-group">
                    <label class="nha-filter-label">Petty Cash Fund</label>
                    <select id="pcvr-t-fund" class="nha-filter-select"><option value="">All Funds</option></select>
                </div>
                <div class="nha-filter-group">
                    <label class="nha-filter-label">Status</label>
                    <select id="pcvr-t-status" class="nha-filter-select">
                        <option value="">All Status</option>
                        <option value="DRAFT">Draft</option>
                        <option value="FOR_REVIEW">With Accounting</option>
                        <option value="APPROVED">Verified</option>
                        <option value="RETURNED">Returned</option>
                        <option value="CANCELLED">Cancelled</option>
                    </select>
                </div>
                <div class="nha-filter-group nha-filter-group-search">
                    <label class="nha-filter-label">Search</label>
                    <div class="nha-filter-search-wrap">
                        <svg class="nha-filter-search-icon" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>
                        <input type="text" id="pcvr-t-search" class="nha-filter-input" placeholder="Search replenishment no., PCF no., RFA, DV…">
                    </div>
                </div>
            </div>
        </div>
        <div class="nha-table-wrap">
            <div class="nha-tbl-scroll">
                <table class="nha-tbl">
                    <thead><tr><th>#</th><th>Replenishment</th><th>PCF</th><th>Period</th><th style="text-align:right;">PCVs</th><th style="text-align:right;">Amount</th><th>Status</th><th>RFA</th><th>DV</th><th>Actions</th></tr></thead>
                    <tbody id="pcvr-t-body"><tr><td colspan="10"><div class="nha-loader"><div class="nha-spinner-sm"></div> Loading…</div></td></tr></tbody>
                </table>
            </div>
            <div class="nha-pag-wrap"><span class="nha-pag-info"><strong id="pcvr-t-count">0</strong> replenishment(s)</span></div>
        </div>
    </div>

    <!-- Add Petty Cash Voucher modal — pcvf_openAdd(). Liquidation lives on the Liquidation Voucher page. -->
    <?php include __DIR__ . '/form/pcv-form.php'; ?>
    <?php include __DIR__ . '/form/pcv-replenish-form.php'; ?>
    <?php include __DIR__ . '/readone/pcv-readone.php'; ?>
    <?php endif; ?>

</div><!-- /#pcf-root -->

<script>
/* ══════════════════════════════════════════════════════════════
   PETTY CASH FUND REGISTRY   prefix: pcf_
   API: app/routes/petty_cash_fund.php
═══════════════════════════════════════════════════════════════ */

const PCF_BASE = '<?php echo rtrim((string) $_pcf_api, '/'); ?>';
const PCF_API  = PCF_BASE + '/petty-cash-funds';
const PCF_PAGE_SIZE = 15;
// RFA/LAA Memo Request: where "Create RFA" goes (pcf_createRfa). GetUrl() rather than a literal
// path, so the link survives the app being served from a sub-folder.
const PCF_RFA_URL = <?= json_encode(GetUrl('RfaLaaMemoRequestPage')) ?>;
// Disbursement Voucher list: where "Create Cash Advance DV" goes (pcf_createCashAdvanceDv).
const PCF_VOUCHER_URL = <?= json_encode(GetUrl('Voucher')) ?>;
// Liquidation Voucher page: where a PCV's Liquidate / View Liquidation goes (pcv_openLiquidation).
const PCF_LV_URL = <?= json_encode(GetUrl('LiquidationVoucherPage')) ?>;

let pcf_page = 1;
let pcf_activeTab = 'fund';   // set by pcf_switchTab(); the header Refresh reloads whichever tab is showing
// Loaded once on boot and reused by both the filters and the modal.
let pcf_officers = [];
let pcf_rcs      = [];
let pcf_funds    = [];
let pcf_statuses = [];
// The rows currently on screen, kept by pcf_renderTable() so a row action can read its OWN record
// instead of having its values baked into an onclick — a custodian's name is free text (O'Brien,
// "Dela Cruz, Jr.") and would need escaping for a JS string inside an HTML attribute to survive.
let pcf_rows     = [];

const $pcf = id => document.getElementById(id);

/* ── Fetch helper — same shape every other page here uses: a non-2xx or a
      { success:false } body both become a thrown Error carrying the server's
      own message, so callers only ever handle one failure path. ────────────── */
async function pcf_api(path, opts = {}) {
    const res = await fetch(PCF_BASE + path, { credentials: 'same-origin', ...opts });
    let json = null;
    try { json = await res.json(); } catch (_) { /* empty or non-JSON body */ }
    if (!res.ok || !json?.success) {
        throw new Error(json?.message || `Request failed (HTTP ${res.status}).`);
    }
    return json;
}

/* SweetAlert2 dialogs, in place of the browser's confirm() / prompt(). pcf_confirm() resolves true when confirmed; pcf_askRemarks()
   resolves the typed text, or null if cancelled (the text is required). */
async function pcf_confirm(title, text, confirmText = 'Yes', icon = 'question') {
    return (await Swal.fire({ title, text, icon, showCancelButton: true, confirmButtonText: confirmText })).isConfirmed;
}

async function pcf_askRemarks(title, placeholder, confirmText, requiredMsg) {
    const res = await Swal.fire({ title, input: 'textarea', inputPlaceholder: placeholder, showCancelButton: true, confirmButtonText: confirmText,
        inputValidator: v => (!v || !v.trim() ? requiredMsg : undefined) });
    return res.isConfirmed ? res.value.trim() : null;
}

function pcf_esc(text) {
    if (text === null || text === undefined || text === '') return '';
    const d = document.createElement('div');
    d.textContent = text;
    return d.innerHTML.replace(/"/g, '&quot;');
}

function pcf_money(n) {
    return '₱' + (Number(n) || 0).toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
}

// Compact form for the KPI card, which has no room for a full peso figure.
function pcf_moneyShort(n) {
    const v = Number(n) || 0;
    if (Math.abs(v) >= 1e6) return '₱' + (v / 1e6).toFixed(1) + 'M';
    if (Math.abs(v) >= 1e3) return '₱' + (v / 1e3).toFixed(1) + 'K';
    return pcf_money(v);
}

/* ── Tabs — Petty Cash Fund / Petty Cash Voucher (shell for now). The Voucher
   button+panel only exist in the DOM for the Petty Cash Custodian role (see
   $_pcf_canViewVoucher in pcf-page.php), so this guards against them being absent. ───────── */
function pcf_switchTab(tab) {
    document.querySelectorAll('#pcf-root .nha-tabs .nha-tab').forEach(b => b.classList.toggle('active', b.dataset.pcfTab === tab));
    $pcf('pcf-tab-fund').style.display = tab === 'fund' ? '' : 'none';
    const voucherTab = $pcf('pcf-tab-voucher');
    if (voucherTab) voucherTab.style.display = tab === 'voucher' ? '' : 'none';
    // Header action follows the tab: Establish Petty Cash Fund <-> Add Petty Cash Voucher.
    $pcf('pcf-add').style.display = tab === 'fund' ? '' : 'none';
    $pcf('pcf-adjust-btn').style.display = tab === 'adjust' ? '' : 'none';
    $pcf('pcf-closure-btn').style.display = tab === 'closure' ? '' : 'none';
    const newRep = $pcf('pcvr-new-btn');
    if (newRep) newRep.style.display = tab === 'rep' ? '' : 'none';
    $pcf('pcf-tab-adjust').style.display = tab === 'adjust' ? '' : 'none';
    $pcf('pcf-tab-closure').style.display = tab === 'closure' ? '' : 'none';
    $pcf('pcf-tab-review').style.display = tab === 'review' ? '' : 'none';
    const repTab = $pcf('pcf-tab-rep');
    if (repTab) repTab.style.display = tab === 'rep' ? '' : 'none';
    if (tab === 'rep') pcvr_loadTab();
    if (tab === 'review') pcfr_loadTab();
    if (tab === 'adjust') pcfa_loadTab();
    if (tab === 'closure') pcfc_loadTab();
    const addVoucher = $pcf('pcv-add');
    if (addVoucher) addVoucher.style.display = tab === 'voucher' ? '' : 'none';
    pcf_activeTab = tab;
    pcv_refreshAckButton();   // after pcf_activeTab is updated — it only shows on the Petty Cash Voucher tab
}

/* ══════════════════════════════════════════════════════════════
   PETTY CASH VOUCHER TAB   prefix: pcv_
   API: app/routes/petty_cash_voucher.php -> PettyCashVoucherService -> fims.petty_cash_vouchers.
   The Add modal (pcvf_openAdd, actually hitting these same endpoints
   now) live in form/pcv-form.php — pcv_load() below is what they call back into on save, same as
   pcf_load() is for the Fund tab.
═══════════════════════════════════════════════════════════════ */
let pcv_page = 1;
const PCV_PAGE_SIZE = 15;
// Loaded once on boot, reused by the Fund filter AND by form/pcv-form.php (pcv_funds, looked up by
// id there) so the Add modal can show the fund's custodian/fund-source without a second fetch.
let pcv_funds = [];

/* Funds still waiting for the custodian's acknowledgement (funded — DV Released — but not yet confirmed received).
   The header's "Acknowledge Fund" button shows only while there is one. */
function pcv_pendingAckFunds() { return pcv_funds.filter(f => f.ack_state === 'FOR_ACKNOWLEDGEMENT'); }
function pcv_refreshAckButton() {
    const b = $pcf('pcv-ack');
    if (b) b.style.display = pcf_activeTab === 'voucher' && pcv_pendingAckFunds().length ? '' : 'none';
}

/* "Acknowledge Fund": the custodian confirms receiving the fund's money. Acts on the fund picked in the Fund filter, else the
   only one waiting; with several waiting and none picked, asks to pick one. */
async function pcv_acknowledgeFund() {
    const pending = pcv_pendingAckFunds();
    const pickedId = $pcf('pcv-filter-fund')?.value;
    const fund = pending.find(f => String(f.petty_cash_fund_id) === String(pickedId)) || (pending.length === 1 ? pending[0] : null);
    if (!fund) { pcf_toast('Select the Petty Cash Fund to acknowledge in the Fund filter first.', 'error'); return; }
    const amt = Number(fund.funding_amount) || 0;
    const ask = await Swal.fire({
        icon: 'question',
        title: 'Acknowledge this fund?',
        html: `Confirm you have received <b>₱${amt.toLocaleString('en-PH', { minimumFractionDigits: 2 })}</b> for <b>${pcf_esc(fund.pcf_number)}</b>.<br><br>Once acknowledged you can record Petty Cash Vouchers against it.`,
        input: 'textarea',
        inputLabel: 'Remarks (optional)',
        inputPlaceholder: 'e.g. received in full, check no., date received…',
        inputAttributes: { maxlength: 500 },
        showCancelButton: true,
        confirmButtonText: 'Yes, I received it',
        cancelButtonText: 'Cancel',
    });
    if (!ask.isConfirmed) return;
    try {
        await pcf_api(`/petty-cash-funds/acknowledge/${encodeURIComponent(fund.petty_cash_fund_id)}`, { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ remarks: (ask.value || '').trim() }) });
        pcf_toast('Fund acknowledged — you can now add Petty Cash Vouchers.', 'success');
        await pcv_loadFundFilter();
        pcf_load();
    } catch (e) {
        pcf_toast(e.message || 'Failed to acknowledge the fund.', 'error');
    }
}

// The Fund filter's options — every established, ACTIVE fund (not just this page's own list), so the
// custodian can pick one even if it isn't on the current Petty Cash Fund tab's page. Best-effort:
// a failure here just leaves the filter at "All Funds" rather than blocking the tab.
async function pcv_loadFundFilter() {
    const sel = $pcf('pcv-filter-fund');
    if (!sel) return;
    try {
        const json = await pcf_api('/petty-cash-funds/all?status_code=ACTIVE,ACKNOWLEDGED');
        pcv_funds = json.data ?? [];
        const keep = sel.value;
        sel.querySelectorAll('option[data-fund]').forEach(o => o.remove());   // reloading after an acknowledgement must not duplicate them
        sel.insertAdjacentHTML('beforeend', pcv_funds.map(f =>
            `<option data-fund="1" value="${pcf_esc(f.petty_cash_fund_id)}">${pcf_esc(f.pcf_number)} — ${pcf_esc(f.officer_name)}${f.ack_state === 'FOR_ACKNOWLEDGEMENT' ? ' (to acknowledge)' : ''}</option>`
        ).join(''));
        sel.value = keep;
        // Only one fund to work with: pick it for the custodian instead of making them open the filter ("All Funds" can't take a voucher).
        if (!sel.value && pcv_funds.length === 1) {
            sel.value = String(pcv_funds[0].petty_cash_fund_id);
            if (typeof pcv_load === 'function') { pcv_page = 1; pcv_load(); }
        }
        pcv_refreshAckButton();
    } catch (e) {
        pcf_toast('Could not load petty cash funds: ' + e.message, 'error');
    }
}

function pcv_bindEvents() {
    $pcf('pcv-filter-fund')?.addEventListener('change', () => { pcv_page = 1; pcv_load(); });
    $pcf('pcv-filter-status')?.addEventListener('change', () => { pcv_page = 1; pcv_load(); });

    let searchTimer;
    const searchEl = $pcf('pcv-filter-search');
    const clearBtn = $pcf('pcv-search-clear');
    searchEl?.addEventListener('input', () => {
        if (clearBtn) clearBtn.hidden = !searchEl.value;
        clearTimeout(searchTimer);
        searchTimer = setTimeout(() => { pcv_page = 1; pcv_load(); }, 300);
    });
    clearBtn?.addEventListener('click', () => {
        if (searchEl) { searchEl.value = ''; searchEl.focus(); }
        clearBtn.hidden = true;
        pcv_page = 1;
        pcv_load();
    });
}

async function pcv_load() {
    const tbody = $pcf('pcv-tbody');
    if (!tbody) return;
    try {
        const params = new URLSearchParams({
            search             : $pcf('pcv-filter-search')?.value || '',
            status_code        : $pcf('pcv-filter-status')?.value || '',
            petty_cash_fund_id : $pcf('pcv-filter-fund')?.value || '',
            page               : pcv_page,
            limit              : PCV_PAGE_SIZE,
        });
        const json = await pcf_api(`/petty-cash-vouchers/list?${params}`);

        pcv_renderTable(json.data ?? []);
        pcv_renderPagination(json.pagination ?? {});

        const s = json.summary ?? {};
        $pcf('pcv-kpi-authorized').textContent  = s.authorized_amount != null ? pcf_money(s.authorized_amount) : '—';
        $pcf('pcv-kpi-balance').textContent     = s.balance != null ? pcf_money(s.balance) : '—';
        $pcf('pcv-kpi-total').textContent       = json.pagination?.total ?? (json.data ?? []).length;
        $pcf('pcv-kpi-released').textContent    = s.released ?? '—';
        $pcf('pcv-kpi-liquidation').textContent = s.for_liquidation ?? '—';
        $pcf('pcv-kpi-amount').textContent      = pcf_money(s.total_amount);
    } catch (e) {
        pcv_renderTable([], e.message);
        pcf_toast(e.message, 'error');
    }
}

function pcv_statusBadge(row) {
    const name = row.status_name || 'Unknown';
    const color = row.status_color || '#64748B';
    return `<span class="nha-bdg" style="background:${pcf_esc(color)}1A;color:${pcf_esc(color)};border:1px solid ${pcf_esc(color)}40;">${pcf_esc(name)}</span>`;
}

function pcv_renderTable(rows, errMsg) {
    const tbody = $pcf('pcv-tbody');
    if (errMsg) {
        tbody.innerHTML = `<tr><td colspan="7"><div class="nha-empty nha-empty-sm"><span class="nha-empty-title">${pcf_esc(errMsg)}</span></div></td></tr>`;
        return;
    }
    if (!rows.length) {
        tbody.innerHTML = '<tr><td colspan="7"><div class="nha-empty nha-empty-sm"><span class="nha-empty-title">No petty cash vouchers found.</span></div></td></tr>';
        return;
    }
    const offset = (pcv_page - 1) * PCV_PAGE_SIZE;
    tbody.innerHTML = rows.map((r, i) => {
        const particulars = (r.particulars || []).map(p => p.expense_name).filter(Boolean).join(', ');
        const isIssued = String(r.status_code || '').toUpperCase() === 'ISSUED';
        return `<tr>
        <td class="nha-td-seq">${offset + i + 1}</td>
        <td><code class="nha-code">${pcf_esc(r.pcv_number || '—')}</code></td>
        <td>${pcf_esc(r.pcf_number || '—')}</td>
        <td>${pcf_esc(particulars || '—')}</td>
        <td style="text-align:right;font-family:'IBM Plex Mono',monospace;font-weight:600;">${pcf_money(r.net_amount)}</td>
        <td>${pcv_statusBadge(r)}</td>
        <td>${pcv_actionMenu(r)}</td>
    </tr>`;
    }).join('');
}

/* Row Actions for a PCV — same dropdown as the fund rows (pcf_toggleMenu / pcf_closeMenus). */
function pcv_actionMenu(r) {
    const id = Number(r.petty_cash_voucher_id);
    const code = String(r.status_code || '').toUpperCase();
    const eye = '<svg width="12" height="12" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.477 0 8.268 2.943 9.542 7-1.274 4.057-5.065 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/><path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/></svg>';
    const doc = '<svg width="12" height="12" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12h6m-3-3v6m-7 7h14a2 2 0 002-2V7.414a1 1 0 00-.293-.707l-3.414-3.414A1 1 0 0015.586 3H5a2 2 0 00-2 2v14a2 2 0 002 2z"/></svg>';
    const liq = code === 'ISSUED' ? `<div class="pcf-menu-divider"></div>
            <a class="pcf-menu-item" href="javascript:void(0);" onclick="pcf_closeMenus();pcv_openLiquidation(${id});">${doc}Liquidate</a>`
        : code === 'LIQUIDATED' ? `<div class="pcf-menu-divider"></div>
            <a class="pcf-menu-item" href="javascript:void(0);" onclick="pcf_closeMenus();pcv_openLiquidation(${id});">${doc}View Liquidation</a>` : '';
    return `<div class="nha-tools-menu">
        <button type="button" class="nha-menu-trigger" onclick="pcf_toggleMenu(this)">
            <svg fill="currentColor" viewBox="0 0 24 24"><circle cx="12" cy="5" r="2"/><circle cx="12" cy="12" r="2"/><circle cx="12" cy="19" r="2"/></svg>
            Actions
        </button>
        <div class="pcf-dropdown">
            <a class="pcf-menu-item" href="javascript:void(0);" onclick="pcf_closeMenus();pcvro_open(${id});">${eye}View</a>
            ${liq}
        </div>
    </div>`;
}

function pcv_renderPagination(p) {
    const { current_page = 1, last_page = 1, total = 0, per_page = PCV_PAGE_SIZE } = p;
    const from = total > 0 ? (current_page - 1) * per_page + 1 : 0;
    const to   = total > 0 ? Math.min(current_page * per_page, total) : 0;
    $pcf('pcv-from').textContent  = from;
    $pcf('pcv-to').textContent    = to;
    $pcf('pcv-total').textContent = total;

    const container = $pcf('pcv-pagination');
    if (last_page <= 1) { container.innerHTML = ''; return; }
    const pages = [];
    for (let i = Math.max(1, current_page - 2); i <= Math.min(last_page, current_page + 2); i++) {
        pages.push(`<button class="nha-pag-btn${i === current_page ? ' active' : ''}" onclick="pcv_goTo(${i})">${i}</button>`);
    }
    container.innerHTML =
        `<button class="nha-pag-btn${current_page === 1 ? ' disabled' : ''}" onclick="pcv_goTo(${current_page - 1})">‹</button>` +
        pages.join('') +
        `<button class="nha-pag-btn${current_page === last_page ? ' disabled' : ''}" onclick="pcv_goTo(${current_page + 1})">›</button>`;
}

function pcv_goTo(page) { if (page >= 1) { pcv_page = page; pcv_load(); } }

/* "Add Petty Cash Voucher" header button — the Fund filter doubles as the fund picker: a voucher is
   always recorded against ONE fund, so pick it there first rather than adding a second selector
   inside the modal. Hands the fund's display info to pcvf_openAdd() (form/pcv-form.php) so the
   modal's Payee/Fund Source summary doesn't need its own fetch. */
function pcv_triggerAdd() {
    let fundId = $pcf('pcv-filter-fund')?.value;
    if (!fundId) {
        // No fund picked: use the only acknowledged one, if there is exactly one.
        const ready = pcv_funds.filter(f => f.ack_state === 'ACKNOWLEDGED');
        if (ready.length === 1) { fundId = String(ready[0].petty_cash_fund_id); $pcf('pcv-filter-fund').value = fundId; pcv_page = 1; pcv_load(); }
    }
    if (!fundId) { pcf_toast(pcv_funds.length ? 'Select a Petty Cash Fund first (Petty Cash Fund filter).' : 'No Petty Cash Fund is available yet.', 'error'); return; }
    const fund = pcv_funds.find(f => String(f.petty_cash_fund_id) === String(fundId));
    if (fund && fund.ack_state !== 'ACKNOWLEDGED') {
        pcf_toast(fund.ack_state === 'FOR_ACKNOWLEDGEMENT' ? 'Acknowledge the fund first (Acknowledge Fund button).' : 'This fund has not been funded yet — its Disbursement Voucher must be Released first.', 'error');
        return;
    }
    pcvf_openAdd({
        petty_cash_fund_id: Number(fundId),
        payee_name: fund?.officer_name || '',
        fund_source: fund?.fund_source_name || '',
        // the fund's own GL + custodian SL: where the voucher's net is credited in its Accounting Entries
        coa_account_id: fund?.coa_account_id || '', coa_account_code: fund?.coa_account_code || '', coa_account_title: fund?.coa_account_title || '',
        sl_account_code: fund?.sl_account_code || '', sl_account_title: fund?.sl_account_title || '',
    });
}

/* ── Boot ──────────────────────────────────────────────────── */
async function pcf_boot() {
    // Lookups first: the Status / Fund Source filters are built from them, and
    // a filter the user picks before they land would otherwise be lost.
    await pcf_loadLookups();
    pcf_bindEvents();
    pcf_load();
    pcv_bindEvents();
    pcv_loadFundFilter();
    pcv_load();
}
if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', pcf_boot);
} else {
    pcf_boot();
}

/* Officers, responsibility centers, fund sources and statuses — one pass for BOTH
   the filters here and the modal's own selects (form/pcf-form.php fills those from
   the arrays this sets, so neither side fetches twice). A failure in any one of
   them is reported without taking the others down, and leaves its array empty,
   which simply leaves the select it feeds with nothing but its placeholder. */
async function pcf_loadLookups() {
    const [officers, rcs, funds, statuses] = await Promise.allSettled([
        pcf_api('/accountable-officers/all?status=ACTIVE&with_accountability=1&without_petty_cash_fund=1'),
        pcf_api('/responsibility-center/all?status=Active'),
        pcf_api('/type_of_fund/all'),
        pcf_api('/petty-cash-funds/statuses'),
    ]);

    if (officers.status === 'fulfilled') {
        // Already filtered BY THE SERVER, through the query above — these are the officers who may
        // actually be made a custodian: ACTIVE, holding an accountability amount (the fund's
        // Authorized Amount IS that amount), and not already holding a fund of their own (one
        // custodian, one fund; a Closed fund hands them back). See AccountableOfficerService::
        // fetchAlls(). Nothing is filtered here, so the picker and the rules
        // PettyCashFundService::create() enforces cannot drift apart.
        //
        // One consequence the EDIT modal has to undo: a fund's own custodian is, by definition,
        // holding a fund, so they are not in this list — pcf_openModal() puts them back for the row
        // being edited (pcf_ensureOfficerOption()).
        pcf_officers = officers.value.data ?? [];
    } else {
        pcf_toast('Could not load accountable officers: ' + officers.reason.message, 'error');
    }

    if (rcs.status === 'fulfilled') {
        pcf_rcs = rcs.value.data ?? [];
    } else {
        pcf_toast('Could not load responsibility centers: ' + rcs.reason.message, 'error');
    }

    if (funds.status === 'fulfilled') {
        pcf_funds = funds.value.data ?? [];
        $pcf('pcf-filter-fund').insertAdjacentHTML('beforeend', pcf_funds.map(f =>
            `<option value="${pcf_esc(f.type_of_fund_id)}">${pcf_esc(f.name)}</option>`
        ).join(''));
    } else {
        pcf_toast('Could not load fund sources: ' + funds.reason.message, 'error');
    }

    if (statuses.status === 'fulfilled') {
        pcf_statuses = statuses.value.data ?? [];
        $pcf('pcf-filter-status').insertAdjacentHTML('beforeend', pcf_statuses.map(s =>
            `<option value="${pcf_esc(s.status_code)}">${pcf_esc(s.name)}</option>`
        ).join(''));
    } else {
        pcf_toast('Could not load statuses: ' + statuses.reason.message, 'error');
    }

    pcf_fillModalLookups();   // Custodian / Responsibility Center / Fund Source — form/pcf-form.php
}

/* The page's own controls only — the modal binds its own (pcf_bindModalEvents,
   form/pcf-form.php). "Establish Petty Cash Fund" stays here: it is this page's
   header button, even though what it opens is the form's. */
function pcf_bindEvents() {
    $pcf('pcf-refresh').addEventListener('click', () => {
        if (pcf_activeTab === 'voucher') { pcv_page = 1; pcv_load(); return; }
        if (pcf_activeTab === 'rep') { pcvr_loadTab(); return; }
        if (pcf_activeTab === 'review') { pcfr_loadTab(); return; }
        if (pcf_activeTab === 'adjust') { pcfa_loadTab(); return; }
        if (pcf_activeTab === 'closure') { pcfc_loadTab(); return; }
        pcf_page = 1; pcf_load();
    });
    $pcf('pcf-add').addEventListener('click', () => pcf_openModal('add'));
    pcf_bindModalEvents();
    pcfc_bindEvents();
    pcfa_bindEvents();
    pcfr_bindEvents();
    if (typeof pcvr_bindEvents === 'function') pcvr_bindEvents();

    $pcf('pcf-filter-status').addEventListener('change', () => { pcf_page = 1; pcf_load(); });
    $pcf('pcf-filter-fund').addEventListener('change', () => { pcf_page = 1; pcf_load(); });

    let searchTimer;
    const searchEl = $pcf('pcf-filter-search');
    const clearBtn = $pcf('pcf-search-clear');
    searchEl.addEventListener('input', () => {
        clearBtn.hidden = !searchEl.value;
        clearTimeout(searchTimer);
        searchTimer = setTimeout(() => { pcf_page = 1; pcf_load(); }, 300);
    });
    clearBtn.addEventListener('click', () => {
        searchEl.value = '';
        searchEl.focus();
        clearBtn.hidden = true;
        pcf_page = 1;
        pcf_load();
    });

    document.addEventListener('click', e => {
        if (!e.target.closest('.nha-tools-menu')) pcf_closeMenus();
    });
    document.addEventListener('scroll', pcf_closeMenus, true);
}

/* ── Load ──────────────────────────────────────────────────── */
async function pcf_load() {
    window.PagePreloader?.show();
    try {
        const params = new URLSearchParams({
            search      : $pcf('pcf-filter-search').value || '',
            status_code : $pcf('pcf-filter-status').value || '',
            type_of_fund_id: $pcf('pcf-filter-fund').value || '',
            page        : pcf_page,
            limit       : PCF_PAGE_SIZE,
        });
        const json = await pcf_api(`/petty-cash-funds/list?${params}`);

        pcf_renderTable(json.data ?? []);
        pcf_renderPagination(json.pagination ?? {});

        const s = json.summary ?? {};
        $pcf('pcf-kpi-total').textContent    = json.pagination?.total ?? (json.data ?? []).length;
        $pcf('pcf-kpi-active').textContent   = s.active ?? '—';
        $pcf('pcf-kpi-approval').textContent = s.for_approval ?? '—';
        $pcf('pcf-kpi-amount').textContent   = pcf_moneyShort(s.authorized_total);
    } catch (e) {
        pcf_renderTable([], e.message);
        pcf_toast(e.message, 'error');
    } finally {
        window.PagePreloader?.hide();
    }
}

/* The badge color comes from the status row itself (settings_status.color), so
   recoloring a status is a data change, not a code change. */
function pcf_statusBadge(row) {
    const name = row.status_name || 'Unknown';
    const color = row.status_color || '#64748B';
    const badge = (n, c) => `<span class="nha-bdg" style="background:${pcf_esc(c)}1A;color:${pcf_esc(c)};border:1px solid ${pcf_esc(c)}40;">${pcf_esc(n)}</span>`;
    return badge(name, color);
}

function pcf_renderTable(rows, errMsg) {
    pcf_rows = Array.isArray(rows) ? rows : [];
    const tbody = $pcf('pcf-tbody');
    if (errMsg) {
        tbody.innerHTML = `<tr><td colspan="8"><div class="nha-empty nha-empty-sm"><span class="nha-empty-title">${pcf_esc(errMsg)}</span></div></td></tr>`;
        return;
    }
    if (!rows.length) {
        tbody.innerHTML = '<tr><td colspan="8"><div class="nha-empty nha-empty-sm"><span class="nha-empty-title">No petty cash funds found.</span></div></td></tr>';
        return;
    }
    const offset = (pcf_page - 1) * PCF_PAGE_SIZE;
    tbody.innerHTML = rows.map((r, i) => `<tr>
        <td class="nha-td-seq">${offset + i + 1}</td>
        <td><code class="nha-code">${pcf_esc(r.pcf_number || '—')}</code>${pcf_rfaSubLine(r)}</td>
        <td><div style="font-weight:600;">${pcf_esc(r.officer_name)}</div></td>
        <td>${r.rc_code ? `<span class="nha-bdg nha-bdg-blue">${pcf_esc(r.rc_code)} — ${pcf_esc(r.rc_name)}</span>` : '—'}</td>
        <td>${pcf_esc(r.fund_source_name || '—')}</td>
        <td style="text-align:right;font-family:'IBM Plex Mono',monospace;font-weight:600;">${pcf_money(r.authorized_amount)}</td>
        <td>${pcf_statusBadge(r)}</td>
        <td>${pcf_actionMenu(r)}</td>
    </tr>`).join('');
}

/* The RFA this fund was established by, under its PCF number — so the link is visible in the list
   itself, not only once the Actions menu is open. Its allocation number when it has one (reserved at
   the Budget Officer's step), else its request reference while it is still under review; nothing at all
   for a fund with no RFA yet. */
function pcf_rfaSubLine(r) {
    if (!Number(r.allocation_id)) return '';
    const ref = r.rfa_number || r.rfa_reference_no;
    return `<div class="pcf-rfa-sub">RFA ${ref ? pcf_esc(ref) : '#' + Number(r.allocation_id)}</div>`;
}

/* A fund is closed through the header's Fund Closure (request -> review), so the menu only offers
   Re-activate for a fund that is already Closed. */
function pcf_actionMenu(r) {
    const id = Number(r.petty_cash_fund_id);
    const isClosed = String(r.status_code || '').toUpperCase() === 'CLOSED';
    // Once the fund has been linked to an RFA (pcf.allocation_id, written when that RFA saves) the action
    // opens it instead of offering to raise a second one for the same establishment.
    const rfaId = Number(r.allocation_id) || 0;
    // A live (not cancelled) Disbursement Voucher already raised against the fund's RFA: view it instead of offering to create another.
    const dvId  = Number(r.dv_id) || 0;
    return `<div class="nha-tools-menu">
        <button type="button" class="nha-menu-trigger" onclick="pcf_toggleMenu(this)">
            <svg fill="currentColor" viewBox="0 0 24 24"><circle cx="12" cy="5" r="2"/><circle cx="12" cy="12" r="2"/><circle cx="12" cy="19" r="2"/></svg>
            Actions
        </button>
        <div class="pcf-dropdown">
            <a class="pcf-menu-item" href="javascript:void(0);" onclick="pcf_closeMenus();pcf_view(${id});">
                <svg width="12" height="12" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.477 0 8.268 2.943 9.542 7-1.274 4.057-5.065 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/><path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/></svg>
                View
            </a>
            <a class="pcf-menu-item" href="javascript:void(0);" onclick="pcf_closeMenus();pcf_edit(${id});">
                <svg width="12" height="12" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/></svg>
                Edit
            </a>
            <div class="pcf-menu-divider"></div>
            <a class="pcf-menu-item" href="javascript:void(0);" onclick="pcf_closeMenus();${rfaId
                ? `pcf_viewRfa(${rfaId});`
                : `pcf_createRfaForRow(${id});`}">
                <svg width="12" height="12" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12h6m-3-3v6m-7 7h14a2 2 0 002-2V7.414a1 1 0 00-.293-.707l-3.414-3.414A1 1 0 0015.586 3H5a2 2 0 00-2 2v14a2 2 0 002 2z"/></svg>
                ${rfaId ? 'View RFA' : 'Create RFA'}
            </a>
            ${rfaId ? `<a class="pcf-menu-item" href="javascript:void(0);" onclick="pcf_closeMenus();${dvId ? `pcf_viewDv(${dvId});` : `pcf_createCashAdvanceDv(${id});`}">
                <svg width="12" height="12" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M17 9V7a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2m2 4h10a2 2 0 002-2v-6a2 2 0 00-2-2H9a2 2 0 00-2 2v6a2 2 0 002 2zm7-5a2 2 0 11-4 0 2 2 0 014 0z"/></svg>
                ${dvId ? 'View DV' : 'Create Cash Advance DV'}
            </a>` : ''}
            ${isClosed ? `<div class="pcf-menu-divider"></div>
            <a class="pcf-menu-item" href="javascript:void(0);" onclick="pcf_closeMenus();pcf_setStatus(${id}, 'ACTIVE');">
                <svg width="12" height="12" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
                Re-activate Fund
            </a>` : ''}
            <div class="pcf-menu-divider"></div>
            <a class="pcf-menu-item danger" href="javascript:void(0);" onclick="pcf_closeMenus();pcf_delete(${id});">
                <svg width="12" height="12" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg>
                Delete
            </a>
        </div>
    </div>`;
}

/* Positioned with fixed coordinates so the table's own overflow never clips it. */
function pcf_toggleMenu(btn) {
    const drop = btn.closest('.nha-tools-menu').querySelector('.pcf-dropdown');
    const isOpen = drop.classList.contains('open');
    pcf_closeMenus();
    if (isOpen) return;
    const rect = btn.getBoundingClientRect();
    drop.style.top = (rect.bottom + 4) + 'px';
    drop.style.right = (window.innerWidth - rect.right) + 'px';
    drop.classList.add('open');
}

function pcf_closeMenus() {
    document.querySelectorAll('.pcf-dropdown.open').forEach(d => d.classList.remove('open'));
}

/* ── Pagination ────────────────────────────────────────────── */
function pcf_renderPagination(p) {
    const { current_page = 1, last_page = 1, total = 0, per_page = PCF_PAGE_SIZE } = p;
    const from = total > 0 ? (current_page - 1) * per_page + 1 : 0;
    const to   = total > 0 ? Math.min(current_page * per_page, total) : 0;
    $pcf('pcf-from').textContent  = from;
    $pcf('pcf-to').textContent    = to;
    $pcf('pcf-total').textContent = total;

    const container = $pcf('pcf-pagination');
    if (last_page <= 1) { container.innerHTML = ''; return; }
    const pages = [];
    for (let i = Math.max(1, current_page - 2); i <= Math.min(last_page, current_page + 2); i++) {
        pages.push(`<button class="nha-pag-btn${i === current_page ? ' active' : ''}" onclick="pcf_goTo(${i})">${i}</button>`);
    }
    container.innerHTML =
        `<button class="nha-pag-btn${current_page === 1 ? ' disabled' : ''}" onclick="pcf_goTo(${current_page - 1})">‹</button>` +
        pages.join('') +
        `<button class="nha-pag-btn${current_page === last_page ? ' disabled' : ''}" onclick="pcf_goTo(${current_page + 1})">›</button>`;
}

function pcf_goTo(page) { if (page >= 1) { pcf_page = page; pcf_load(); } }

/* ── View / Create RFA ─────────────────────────────────────── */

/* Row Actions → View: the read-only detail modal (readone/pcf-readone.php), which fetches the
   record itself. Its footer hands back to pcf_edit / pcf_createRfa / pcf_delete below. */
function pcf_view(id) {
    pcfv_open(id);
}

/* Row Actions → Create RFA: the RFA is raised on the RFA/LAA Memo Request page, not here — this
   leaves for that page with ?open=new, which makes it open its blank Memo Request form on arrival
   (memo-req-page.php's mrq_openFromUrl()). Same handoff payroll-page.php's own Create RFA uses,
   except that one has a record to open (?open=<allocation id>) and this one does not: a petty cash
   fund has no RFA of its own to continue, so the form opens empty for the user to fill in. */
/* Row Actions → Create RFA. Reads the row back out of pcf_rows so the custodian's name travels without
   being escaped into an onclick attribute — see pcf_rows' own note. */
function pcf_createRfaForRow(fundId) {
    const r = pcf_rows.find(x => Number(x.petty_cash_fund_id) === Number(fundId));
    if (!r) return;
    pcf_createRfa(r.authorized_amount, r.petty_cash_fund_id, r.officer_name);
}

function pcf_createRfa(authorizedAmount, fundId, payeeName) {
    // &coe=1: open the form with its first COE Account block already added. A petty cash fund is drawn
    // against a COE account code directly — there is no CBA or Project behind it — so the user would
    // otherwise land on an empty Funding Allocations section and have to press "+ Add COE Account"
    // every time. Handled by mrq_openFromUrl() -> mrq_new({directCoe:true}) -> cbaModal.open().
    //
    // &amount=: the fund's Authorized Amount, pre-filled as that block's Requested Amount — an RFA
    // raised from a fund is normally for exactly what the fund is authorised to hold. A prefill only:
    // the user can change it, and the form still checks it against the COE account's own available
    // balance once an account code is picked (baaValidateRequestedAmount()).
    //
    // &pcf=: the fund this RFA is being raised FOR. The memo request page remembers it and, once the RFA
    // actually saves, writes its allocation_id onto the fund (mrq_onMemoSaved() -> PATCH
    // /petty-cash-funds/update/{id}) — which is what turns this action into "View RFA" afterwards.
    // Nothing is written now: a user who abandons the form leaves the fund exactly as it was.
    //
    // &payee=: the fund's accountable officer, filled into the RFA's Payee. A petty cash fund is advanced
    // TO its custodian, so the payee is known before the form is opened — and because the RFA carries it,
    // the Cash Advance DV raised against that RFA later inherits it rather than being typed twice.
    const amount = Number(authorizedAmount) || 0;
    const id = Number(fundId) || 0;
    const payee = String(payeeName || '').trim();
    window.location.href = PCF_RFA_URL + '?open=new&coe=1'
        + (amount > 0 ? '&amount=' + encodeURIComponent(amount) : '')
        + (id > 0 ? '&pcf=' + encodeURIComponent(id) : '')
        + (payee ? '&payee=' + encodeURIComponent(payee) : '');
}

/* Row Actions → View RFA: the fund already has one, so this opens it on the Memo Request page rather
   than offering to raise another (?open=<allocation id>, the same handoff payroll-page.php uses). */
function pcf_viewRfa(allocationId) {
    window.location.href = PCF_RFA_URL + '?open=' + encodeURIComponent(allocationId);
}

/* Row Actions → Create Cash Advance DV: the Disbursement Voucher that actually releases the cash to the
   custodian. Raised on the Voucher page (?pcf=<fund id> -> vf_openForPcf(), the same shape as its ?po= /
   ?payroll= / ?remittance= handoffs).

   The FUND is sent, not its RFA, because the DV wants both halves of it: the RFA it was established by
   (the obligation this pays out against, which brings the amount, particulars and entry with it) and its
   accountable officer. Offered only once the fund HAS an RFA — there is nothing to draw against before
   that — and the opener reads pcf.allocation_id back out of the fund itself. */
/* Row Actions → View DV: the fund's Cash Advance DV already exists, so open it on the Voucher page (?dv=<dv_id>
   opens its view modal on load) instead of raising a second one. */
// Liquidation Voucher page: opens that PCV's liquidation, or the New Liquidation form with it preselected.
function pcv_openLiquidation(pcvId) {
    window.location.href = PCF_LV_URL + '?pcv=' + encodeURIComponent(pcvId);
}

function pcf_viewDv(dvId) {
    window.location.href = PCF_VOUCHER_URL + '?dv=' + encodeURIComponent(dvId);
}

function pcf_createCashAdvanceDv(fundId) {
    window.location.href = PCF_VOUCHER_URL + '?pcf=' + encodeURIComponent(fundId);
}

/* ── Status / delete ───────────────────────────────────────── */
async function pcf_setStatus(id, statusCode) {
    const closing = false;   // closing is a Fund Closure request now — this only re-activates
    try {
        await pcf_api(`/petty-cash-funds/status/${encodeURIComponent(id)}`, {
            method : 'PATCH',
            headers: { 'Content-Type': 'application/json' },
            body   : JSON.stringify({ status_code: statusCode }),
        });
        pcf_toast(closing ? 'Petty cash fund closed.' : 'Petty cash fund re-activated.', 'success');
        pcf_load();
    } catch (e) {
        pcf_toast(e.message, 'error');
    }
}

/* Returns whether the fund is actually gone — declining the confirmation or a failed call both
   give false, which is what readone/pcf-readone.php checks before closing its own window (it must
   stay open when nothing happened). */
async function pcf_delete(id) {
    if (!await pcf_confirm('Delete this petty cash fund?', 'Its PCF number will not be reissued.', 'Delete', 'warning')) return false;
    try {
        await pcf_api(`/petty-cash-funds/delete/${encodeURIComponent(id)}`, { method: 'DELETE' });
        pcf_toast('Petty cash fund deleted.', 'success');
        pcf_load();
        return true;
    } catch (e) {
        pcf_toast(e.message, 'error');
        return false;
    }
}

/* ── Toast — same stack the Accountable Officer page uses, so the two pages
      share one #nha-toast-wrap rather than each stacking their own. ────────── */
function pcf_toast(msg, type = 'info') {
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
    span.textContent = msg;                 // textContent — messages may carry server text
    const close = document.createElement('button');
    close.innerHTML = '&times;';
    close.style.cssText = 'border:none;background:none;cursor:pointer;color:#A9AAB8;font-size:18px;line-height:1;padding:0 2px;flex-shrink:0';
    close.onclick = () => t.remove();
    t.append(span, close);
    wrap.appendChild(t);
    setTimeout(() => t.remove(), 4000);
}
</script>
