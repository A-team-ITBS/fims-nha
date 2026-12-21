<?php
/**
 * Collections — Collecting Officer's Collection Report register.
 *
 * Each report has two independent sections: "Collection(s)" (GL/revenue
 * account → Amount, e.g. Installment Sales Receivable, Permit Fees) and
 * "Deposit" (Bank → Period Covered From/To → Amount). See
 * app/services/CollectionsService.php's docblock for the schema
 * (fims.collection_reports + collection_report_lines/_deposits) — net-new,
 * this page and its backing table did not exist before.
 *
 * Markup/CSS classes (fims-page-header, fims-stat-grid, fims-table-panel,
 * fims-modal-overlay, etc.) match _shared/css/nha-fims.css — same convention
 * as app/pages/bank-management-page.php, including its itemized dynamic-row
 * table pattern (see field-rf-table there) reused here for both the
 * Collection(s) and Deposit sections.
 */

namespace PHPMaker2024\FIMS;

// The logged-in user's own Region/Office (uac.users.rc_id) — used to pre-select the Region dropdown
// in the Add form. Empty for users with no office (e.g. administrator), so nothing is pre-selected.
$_col_userRcId = '';
try {
    $_col_userRcId = trim((string) ExecuteScalar('SELECT rc_id FROM uac.users WHERE user_id = ' . (int) CurrentUserID(), 'DB'));
} catch (\Throwable $e) {
    $_col_userRcId = '';
}
?>
<link rel="stylesheet" href="<?php echo GetUrl('_shared/css/nha-fims.css'); ?>?v=<?php echo @filemtime(dirname(__DIR__, 2) . '/_shared/css/nha-fims.css'); ?>" />

<div class="fims-wrap" id="colModule">

    <!-- same banner as User Access: app-page-header (styled by the global _shared/css/nha-fims.css) -->
    <div class="app-page-header">
        <div class="app-page-header-icon"><i class="fas fa-hand-holding-usd"></i></div>
        <div>
            <h1 class="app-page-title">Collections</h1>
            <p class="app-page-subtitle">Collecting Officer's Collection &amp; Deposit Reports</p>
        </div>
    </div>

    <!-- Collections and Deposits merged into one list (CollectionsService::
         getCollectionsList() + getDepositsList(), fetched together and
         combined client-side — see loadCollectionsAndDeposits()) since they're
         both just "lines off a Collection Report", read-only the same way,
         and a Collecting Office cares about both together, not as separate
         screens. Type + Detail columns carry what used to be two different
         table shapes (GL Account for a Collection line, Bank Account +
         Period Covered + Swept for a Deposit line). -->
    <div class="fims-stat-grid" id="colStats">
        <div class="fims-stat-card fims-card-blue">
            <div class="fims-stat-top"><span class="fims-stat-label">Collection Lines</span><span class="fims-stat-icon"><i class="fas fa-file-alt"></i></span></div>
            <div class="fims-stat-value" data-kpi="collections_total">0</div>
        </div>
        <div class="fims-stat-card fims-card-green">
            <div class="fims-stat-top"><span class="fims-stat-label">Total Collections</span><span class="fims-stat-icon"><i class="fas fa-hand-holding-usd"></i></span></div>
            <div class="fims-stat-value" data-kpi="collections_amount">₱0.00</div>
        </div>
        <div class="fims-stat-card fims-card-blue">
            <div class="fims-stat-top"><span class="fims-stat-label">Deposit Lines</span><span class="fims-stat-icon"><i class="fas fa-file-alt"></i></span></div>
            <div class="fims-stat-value" data-kpi="deposits_total">0</div>
        </div>
        <div class="fims-stat-card fims-card-amber">
            <div class="fims-stat-top"><span class="fims-stat-label">Total Deposits</span><span class="fims-stat-icon"><i class="fas fa-university"></i></span></div>
            <div class="fims-stat-value" data-kpi="deposits_amount">₱0.00</div>
        </div>
    </div>
    <div class="fims-table-panel">
        <div class="fims-panel-header">
            <div class="fims-panel-title" id="colSubtitle">Collections &amp; Deposits (0)</div>
            <div class="col-hdr-tools">
                <select class="fims-select fims-input-sm" id="colTypeFilter">
                    <option value="">All Types</option>
                    <option value="collection">Collections</option>
                    <option value="deposit">Deposits</option>
                </select>
                <input type="text" class="fims-input fims-input-sm" id="colSearch" placeholder="Search Collecting Office, Region, GL Account, or Bank…">
                <button type="button" class="fims-btn fims-btn-primary fims-btn-sm" id="colRegisterBtn">
                    <i class="fas fa-plus mr-1"></i>Register Collection / Deposit
                </button>
            </div>
        </div>
        <div class="fims-table-wrap">
            <table class="fims-table" id="colTable">
                <thead>
                    <tr>
                        <th>#</th>
                        <th>Date</th>
                        <th>Region / Office</th>
                        <th>Collecting Office</th>
                        <th>Type</th>
                        <th>Detail</th>
                        <th class="text-right">Amount</th>
                        <th class="text-center">Swept</th>
                        <th class="text-center">Actions</th>
                    </tr>
                </thead>
                <tbody id="colTableBody"><tr class="fims-empty"><td colspan="9">Loading…</td></tr></tbody>
            </table>
        </div>
    </div>

    <!-- ══════════════════════════════════════════════
         Monthly Collections — one row per Region/Office per calendar month
         (collection_reports' own total_collections/total_deposits, summed —
         see CollectionsService::getMonthlySummary()), a bird's-eye view on
         top of the flat line-by-line register above.
    ══════════════════════════════════════════════ -->
    <div class="fims-table-panel col-panel-gap">
        <div class="fims-panel-header">
            <div class="fims-panel-title">Monthly Collections</div>
            <div class="col-hdr-tools">
                <select class="fims-select fims-input-sm" id="colMonthlyRc">
                    <option value="">All Regions / Offices</option>
                </select>
                <select class="fims-select fims-input-sm" id="colMonthlyYear">
                    <option value="">All Years</option>
                </select>
            </div>
        </div>
        <div class="fims-table-wrap">
            <table class="fims-table" id="colMonthlyTable">
                <thead>
                    <tr>
                        <th>Month</th>
                        <th>Region / Office</th>
                        <th class="text-center">Reports</th>
                        <th class="text-right">Total Collections</th>
                        <th class="text-right">Total Deposits</th>
                        <th class="text-right">Net</th>
                    </tr>
                </thead>
                <tbody id="colMonthlyTableBody"><tr class="fims-empty"><td colspan="6">Loading…</td></tr></tbody>
            </table>
        </div>
    </div>

    <!-- ══════════════════════════════════════════════
         MODAL: Register Collection Report
    ══════════════════════════════════════════════ -->
    <div class="fims-modal-overlay" id="m-col-report" style="display:none;">
        <div class="fims-modal-dialog u-modal-full">
            <div class="fims-modal-content col-modal-tall">
                <div class="fims-modal-header">
                    <div><div class="fims-modal-title">Register Collection &amp; Deposit</div></div>
                    <button class="fims-modal-close" data-close="m-col-report">&times;</button>
                </div>
                <div class="fims-modal-body">
                    <input type="hidden" id="col_report_id">

                    <div class="fims-form-section-title">Report Details</div>
                    <div class="fims-form-grid col-grid-report">
                        <div class="fims-form-group">
                            <label class="fims-label">Region / Office *</label>
                            <select class="fims-select" id="col_rc_id">
                                <option value="">— Select Region —</option>
                            </select>
                        </div>
                        <!-- Auto-filled from the Collecting Officer(s) tagged to this
                             Region/Office (fims.collecting_officers.rc_id) — see
                             colOnRegionChange()/colApplyOfficerToForm(). Only one
                             match auto-selects itself; more than one just narrows
                             the options and waits for a manual pick. -->
                        <div class="fims-form-group">
                            <label class="fims-label">Collecting Officer</label>
                            <select class="fims-select" id="col_collecting_officer_id">
                                <option value="">— Select Region first —</option>
                            </select>
                        </div>
                        <div class="fims-form-group">
                            <label class="fims-label">Collecting Office</label>
                            <input type="text" class="fims-input" id="col_collecting_office">
                        </div>
                        <div class="fims-form-group">
                            <!-- A Collecting Officer's report is still daily under the hood
                                 (report_date stays a real date — CollectionsService's docblock,
                                 Monthly Collections' own grouping just sums these up afterward) —
                                 this Month field is purely a faster way to fill Date when a report
                                 is effectively "for this month" rather than a specific day: picking
                                 one sets Date to that month's last day, which stays independently
                                 editable afterward if a different exact day is meant instead. -->
                            <label class="fims-label">Month</label>
                            <input type="month" class="fims-input" id="col_report_month">
                        </div>
                        <div class="fims-form-group">
                            <label class="fims-label">Date *</label>
                            <input type="date" class="fims-input" id="col_report_date">
                        </div>
                    </div>

                    <!-- "Collection(s)" — GL/revenue account + Amount, dynamic rows,
                         same itemized-table convention as bank-management-page.php's
                         Restricted Funds editor (field-rf-table there). Independent
                         total from the Deposit section below — see
                         CollectionsService's docblock. Always shown alongside Deposit
                         now (one combined Register action, not two) — left with no
                         rows in it, it just submits an empty array, which is all
                         CollectionsService::store() needs to make this side optional
                         (it only requires AT LEAST ONE of the two sections to have a
                         line, not both). -->
                    <div id="col-lines-section">
                        <div class="fims-form-section-title col-sec-gap">Collection(s)</div>
                        <div class="col-x-scroll">
                            <table class="fims-table" id="col-lines-table">
                                <thead><tr><th>Account Code</th><th>Amount</th><th></th></tr></thead>
                                <tbody id="col-lines-body"></tbody>
                            </table>
                        </div>
                        <button type="button" class="fims-btn fims-btn-outline fims-btn-sm" id="col-lines-add-btn"><i class="fas fa-plus mr-1"></i>Add Line</button>
                        <div class="col-total">
                            Total: <span id="col-lines-total">₱0.00</span>
                        </div>
                    </div>

                    <!-- "Deposit" — Bank + Period Covered (From/To) + Amount, dynamic
                         rows. Always shown alongside Collection(s) now — same
                         "optional, not hidden-to-become-optional" reasoning as
                         col-lines-section above. -->
                    <div id="col-deposits-section">
                        <div class="col-dep-grid">
                            <div class="col-min0">
                                <div class="fims-form-section-title col-sec-gap">Deposit</div>
                                <div class="col-x-scroll">
                                    <table class="fims-table" id="col-deposits-table">
                                        <thead>
                                            <tr>
                                                <th>Bank</th>
                                                <th>Period From</th>
                                                <th>Period To</th>
                                                <th>Amount</th>
                                                <th>Deposit Slip</th>
                                                <th></th>
                                            </tr>
                                        </thead>
                                        <tbody id="col-deposits-body"></tbody>
                                    </table>
                                </div>
                                <button type="button" class="fims-btn fims-btn-outline fims-btn-sm" id="col-deposits-add-btn"><i class="fas fa-plus mr-1"></i>Add Line</button>
                                <div class="col-total">
                                    Total: <span id="col-deposits-total">₱0.00</span>
                                </div>
                            </div>

                            <!-- Read-only reference panel — what's already been collected
                                 (Collection(s) lines, every report, flattened — see
                                 CollectionsService::getCollectionsList()) for whichever
                                 Region/Office is selected above, so whoever's registering
                                 a Deposit can see what's on hand before entering how much
                                 of it actually went to the bank. Refreshed on every Region
                                 change (colOnRegionChange()) — never submitted itself,
                                 purely informational. Sits beside the Deposit table rather
                                 than above it so both are visible at once while entering lines. -->
                            <div class="col-side">
                                <!-- Same bird's-eye grouping as the Monthly Collections panel on the main page
                                     (CollectionsService::getMonthlySummary()), just scoped to this Region/Office
                                     only — a quick "how much has this region collected/deposited per month so
                                     far" reference while registering, instead of only the flat line-by-line list
                                     below it. ── -->
                                <div class="fims-form-section-title col-sec-gap">Monthly Collections (this Region)</div>
                                <div class="fims-table-wrap col-scroll-160">
                                    <table class="fims-table">
                                        <thead><tr><th>Month</th><th class="text-right">Collections</th><th class="text-right">Deposits</th></tr></thead>
                                        <tbody id="col-monthly-for-region-body"><tr class="fims-empty"><td colspan="3">—</td></tr></tbody>
                                    </table>
                                </div>
                                <div class="fims-form-section-title">Collected Collections in this Region</div>
                                <div id="col-collected-summary" class="col-muted-sm">Select a Region/Office above to view its collected collections.</div>
                                <div class="fims-table-wrap col-scroll-320">
                                    <table class="fims-table">
                                        <thead><tr><th>Date</th><th>GL Account</th><th class="text-right">Amount</th><th>Status</th></tr></thead>
                                        <tbody id="col-collected-list-body"><tr class="fims-empty"><td colspan="4">—</td></tr></tbody>
                                    </table>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="fims-modal-footer">
                    <button type="button" class="fims-btn fims-btn-ghost" data-close="m-col-report">Cancel</button>
                    <button type="button" class="fims-btn fims-btn-primary" id="colSaveBtn">Save Report</button>
                </div>
            </div>
        </div>
    </div>

    <!-- ══════════════════════════════════════════════
         MODAL: Preview before save — read-only summary of the report about to be
         registered (details + both sections + the JEV entries it will lead to).
         Nothing is saved until "Confirm & Save"; Back returns to the form unchanged.
    ══════════════════════════════════════════════ -->
    <div class="fims-modal-overlay" id="m-col-preview" style="display:none;">
        <div class="fims-modal-dialog u-modal-2xl">
            <div class="fims-modal-content col-modal-tall">
                <div class="fims-modal-header">
                    <div><div class="fims-modal-title">Preview — Review before saving</div></div>
                    <button class="fims-modal-close" data-close="m-col-preview">&times;</button>
                </div>
                <div class="fims-modal-body">
                    <div id="colPreviewBody"></div>
                </div>
                <div class="fims-modal-footer">
                    <button type="button" class="fims-btn fims-btn-ghost" data-close="m-col-preview">Back to Edit</button>
                    <button type="button" class="fims-btn fims-btn-primary" id="colConfirmSaveBtn">Confirm &amp; Save</button>
                </div>
            </div>
        </div>
    </div>

    <!-- ══════════════════════════════════════════════
         MODAL: Journal Entry Voucher prefill (Collection leg / Deposit leg) —
         review-then-submit, same "pro-forma" shape as the IAR/Property Record
         modules' own JEV submit (DisbursementVoucherService::createStandaloneJev()).
         Nothing posts until Submit; lines/amounts are server-computed and read-only.
    ══════════════════════════════════════════════ -->
    <div class="fims-modal-overlay" id="m-col-jev" style="display:none;">
        <div class="fims-modal-dialog u-modal-md">
            <div class="fims-modal-content">
                <div class="fims-modal-header">
                    <div><div class="fims-modal-title" id="colJevTitle">Journal Entry Voucher</div></div>
                    <button class="fims-modal-close" data-close="m-col-jev">&times;</button>
                </div>
                <div class="fims-modal-body">
                    <div id="colJevAlready" class="col-alert col-alert-ok" hidden></div>
                    <div id="colJevWarnings" class="col-alert col-alert-warn" hidden></div>
                    <div id="colJevForm">
                        <div class="fims-form-grid col-grid-3">
                            <div class="fims-form-group">
                                <label class="fims-label">JEV Date</label>
                                <input type="text" class="fims-input" id="colJevDate" disabled>
                            </div>
                            <div class="fims-form-group">
                                <label class="fims-label">Book *</label>
                                <select class="fims-select" id="colJevBook"><option value="">Select a book…</option></select>
                            </div>
                            <div class="fims-form-group">
                                <label class="fims-label">Particulars</label>
                                <input type="text" class="fims-input" id="colJevParticulars">
                            </div>
                        </div>
                        <table class="fims-table col-mt-12">
                            <thead><tr><th>Account</th><th class="text-right col-th-140">Debit</th><th class="text-right col-th-140">Credit</th></tr></thead>
                            <tbody id="colJevLinesBody"></tbody>
                            <tfoot><tr class="col-tfoot-total"><td>Total</td><td class="text-right" id="colJevTotalDebit">₱0.00</td><td class="text-right" id="colJevTotalCredit">₱0.00</td></tr></tfoot>
                        </table>
                    </div>
                </div>
                <div class="fims-modal-footer">
                    <button type="button" class="fims-btn fims-btn-ghost" data-close="m-col-jev">Close</button>
                    <button type="button" class="fims-btn fims-btn-primary" id="colJevSubmitBtn">Save as Draft JEV</button>
                </div>
            </div>
        </div>
    </div>

    <div id="colToast" class="col-toast" hidden></div>

</div>

<style>
/* .fims-modal-content (shared nha-fims.css) is a plain block, not a flex
   container, so .fims-modal-body's flex:1/min-height:0/overflow-y:auto
   (which assume a flex-column parent) never actually engage — content
   just grows past .fims-modal-dialog's max-height and gets clipped by its
   overflow:hidden instead of scrolling. This modal (Report Details + two
   dynamic-row tables, all shown at once, no step wizard) is tall enough
   to hit this — same fix as bank-management-page.php's Register/Edit
   Account modal. */
#colModule .fims-modal-content { display:flex; flex-direction:column; min-height:0; overflow:hidden; }

/* #col-lines-table/#col-deposits-table use table-layout:fixed so each <th>'s
   width actually holds — but a <select>/<input> defaults to its content's
   natural width, which still overflows a fixed-width <td> instead of
   shrinking to fit. Force every control to the cell's own width. */
#colModule #col-lines-table select, #colModule #col-deposits-table select,
#colModule #col-lines-table input, #colModule #col-deposits-table input {
    width:100%; max-width:100%; box-sizing:border-box; min-width:0;
}
/* The trailing action column's <th width> (56px) leaves no room for the
   shared .fims-table td's own 9px/13px padding (26px horizontal alone)
   plus a .fims-btn-sm (padding:5px 10px + icon) — it was overflowing its
   cell and, combined with an earlier blanket "td{overflow:hidden}" fix,
   got clipped outright instead of just overflowing. Tighter padding on
   just this column's cell instead of shrinking the button itself. */
#colModule #col-lines-table td:last-child, #colModule #col-deposits-table td:last-child {
    padding:6px 8px; text-align:center;
}

/* ── Layout and look that used to be inline style="…" (moved here 2026-12-14, same values). The modals keep their
   style="display:none;" — the shared .fims-modal-overlay is display:flex, and openModal()/closeModal() switch it. ── */
#colModule #colStats { grid-template-columns:repeat(4,1fr); }
#colModule .col-hdr-tools { display:flex; gap:8px; align-items:center; }
#colModule #colTypeFilter { width:140px; }
#colModule #colSearch { max-width:300px; }
#colModule #colMonthlyRc { width:220px; }
#colModule #colMonthlyYear { width:110px; }
#colModule #colTable th:nth-child(1) { width:36px; }
#colModule #colTable th:nth-child(5) { width:90px; }
#colModule #colTable th:nth-child(8), #colModule #colTable th:nth-child(9) { width:80px; }
#colModule .col-panel-gap { margin-top:14px; }
#colModule .col-modal-tall { max-height:92vh; }
/* The bank-account picker lists "Account name — Bank"; keep its list wide enough to read even in a narrow cell */
.col-dep-bank-dropdown { min-width:380px; }
#colModule .col-grid-report { display:grid; grid-template-columns:1fr 1fr 1fr 0.7fr 1fr; gap:12px; }
#colModule .col-grid-3 { display:grid; grid-template-columns:1fr 1fr 1fr; gap:12px; }
#colModule .col-grid-4 { display:grid; grid-template-columns:1fr 1fr 1fr 1fr; gap:12px; font-size:13px; }
/* custom.css lets the items of an INLINE grid inside a modal shrink ([style*="grid-template-columns"] > * { min-width:0 }) —
   these grids are classes now, so they say it themselves */
#colModule :is(.col-grid-report, .col-grid-3, .col-grid-4, .col-dep-grid) > * { min-width:0; }
#colModule .fims-form-section-title.col-sec-gap { margin-top:14px; }
#colModule .col-x-scroll { overflow-x:auto; }
#colModule #col-lines-table { table-layout:fixed; width:100%; min-width:420px; }
#colModule #col-lines-table th:nth-child(2) { width:160px; }
#colModule #col-lines-table th:nth-child(3), #colModule #col-deposits-table th:nth-child(6) { width:56px; }
#colModule #col-deposits-table { table-layout:fixed; width:100%; min-width:900px; }
#colModule #col-deposits-table th:nth-child(2), #colModule #col-deposits-table th:nth-child(3) { width:135px; }
#colModule #col-deposits-table th:nth-child(4) { width:130px; }
#colModule #col-deposits-table th:nth-child(5) { width:170px; }
#colModule #col-lines-add-btn, #colModule #col-deposits-add-btn { margin-top:10px; }
#colModule .col-total { text-align:right; font-size:13px; font-weight:700; margin-top:6px; }
#colModule .col-dep-grid { display:grid; grid-template-columns:minmax(0,1fr) 340px; gap:16px; align-items:start; }
#colModule .col-min0 { min-width:0; }
#colModule .col-side { min-width:0; border-left:1px solid var(--fims-border,#E5E7EB); padding-left:16px; }
#colModule .fims-table-wrap.col-scroll-160 { max-height:160px; overflow-y:auto; margin-bottom:14px; }
#colModule .fims-table-wrap.col-scroll-320 { max-height:320px; overflow-y:auto; }
#colModule .col-muted-sm { font-size:12px; color:var(--fims-text-muted,#6B7280); margin-bottom:6px; }
#colModule .col-mt-12 { margin-top:12px; }
#colModule .fims-table th.col-th-140 { width:140px; }
#colModule .fims-table th.col-th-160 { width:160px; }
#colModule .col-tfoot-total { font-weight:700; }
#colModule td.col-td-indent { padding-left:24px; }
#colModule .col-sl { font-size:12px; color:var(--fims-text-muted,#6B7280); }
#colModule .col-sub-muted { font-size:11px; color:var(--fims-text-muted,#6B7280); }
#colModule .col-note { font-size:12px; color:var(--fims-text-muted,#6B7280); margin-top:10px; }
#colModule .col-row-swept { opacity:0.75; }
/* the JEV modal's notes: green / amber (warnings); an error turns the first one red */
#colModule .col-alert { padding:10px 14px; border-radius:8px; font-size:13px; margin-bottom:12px; }
#colModule .col-alert[hidden] { display:none; }
#colModule .col-alert-ok { background:var(--fims-success-soft,#E4F6EC); color:var(--fims-success,#1D8A4C); }
#colModule .col-alert-warn { background:var(--fims-warning-soft,#FDF3E0); color:var(--fims-warning,#B8860B); }
#colModule .col-alert-ok.col-alert-err { background:var(--fims-danger-soft,#FAE1E3); color:var(--fims-danger,#C0392B); }
/* a row's combo box: the search input with a caret on its right */
#colModule .col-combo { position:relative; }
#colModule .fims-input.col-combo-input { padding-right:26px; }
#colModule .col-combo-caret { position:absolute; right:9px; top:50%; transform:translateY(-50%); font-size:10px; color:var(--fims-text-subtle,#99A1B3); pointer-events:none; }
#colModule .fims-input.col-amt-input { text-align:right; }
#colModule .col-slip-status { font-size:11px; margin-top:3px; }
#colModule .col-text-danger { color:var(--fims-danger, #DC3545); }
/* the combo boxes' option lists sit on <body> (outside #colModule) so a scrolling ancestor can't clip them; JS sets their
   position and switches display */
.col-dd { display:none; position:fixed; background:#fff; border:1px solid #E4ECF2; border-radius:6px; max-height:200px; overflow-y:auto; z-index:9500; box-shadow:0 4px 12px rgba(0,0,0,.15); }
.col-dd .col-dd-item { padding:7px 12px; cursor:pointer; font-size:12.5px; border-bottom:1px solid #F4F7FA; }
.col-dd .col-dd-other { padding:7px 12px; cursor:pointer; font-size:12.5px; font-weight:600; color:var(--afims-primary-text,#0035A9); }
.col-dd :is(.col-dd-item, .col-dd-other):hover { background:#F4F7FA; }
.col-dd .col-dd-empty { padding:8px 12px; font-size:12px; color:var(--fims-text-subtle); }
.col-dd .col-dd-sub { font-size:11px; color:var(--fims-text-subtle,#99A1B3); margin-top:1px; }
/* the toast (bottom right): green, or red for an error */
#colModule .col-toast { position:fixed; bottom:20px; right:20px; padding:12px 18px; border-radius:8px; color:#fff; font-size:14px; z-index:9999; }
#colModule .col-toast.is-ok { background:#16a34a; }
#colModule .col-toast.is-error { background:#dc2626; }
#colModule .col-toast[hidden] { display:none; }
</style>

<script>
(function () {
    const API = '/api/collections';

    const JWT = (typeof ew !== 'undefined' && ew.API_JWT_TOKEN) ? ew.API_JWT_TOKEN : '';

    function authHeaders(extra) {
        return Object.assign({ 'X-Requested-With': 'XMLHttpRequest', 'X-Authorization': 'Bearer ' + JWT }, extra || {});
    }
    function jsonHeaders(extra) {
        return authHeaders(Object.assign({ 'Content-Type': 'application/json' }, extra || {}));
    }

    function toast(msg, isError) {
        const el = document.getElementById('colToast');
        if (!el) return;
        el.textContent = msg;
        el.classList.toggle('is-error', !!isError);
        el.classList.toggle('is-ok', !isError);
        el.hidden = false;
        setTimeout(() => { el.hidden = true; }, 3500);
    }

    function escapeHtml(str) {
        return String(str ?? '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#39;');
    }

    function fmtPeso(n) {
        return '₱' + (parseFloat(n) || 0).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    }

    // Amount inputs are plain text (not type="number") so they can show a comma-grouped value —
    // a number input rejects commas outright. parseAmount() strips them back out for actual use.
    function parseAmount(s) { return parseFloat(String(s ?? '').replace(/,/g, '')) || 0; }
    function formatAmountInput(el) {
        if (!el) return;
        const n = parseAmount(el.value);
        el.value = n ? n.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 }) : '';
    }
    // Re-groups the integer part with commas on every keystroke (not just on blur) — blur still
    // pads to exactly 2 decimals via formatAmountInput() above; this just keeps the thousands
    // separators live while the user is still typing. Caret position is preserved by digit count
    // (not raw character index), since inserting/removing commas shifts everything after them.
    function liveFormatAmount(el) {
        const caret = el.selectionStart;
        const digitsBeforeCaret = (el.value.slice(0, caret).match(/[0-9]/g) || []).length;

        let cleaned = el.value.replace(/[^0-9.]/g, '');
        const firstDot = cleaned.indexOf('.');
        if (firstDot !== -1) {
            cleaned = cleaned.slice(0, firstDot + 1) + cleaned.slice(firstDot + 1).replace(/\./g, '');
        }
        const dotIndex = cleaned.indexOf('.');
        const intPart = dotIndex === -1 ? cleaned : cleaned.slice(0, dotIndex);
        const decPart = dotIndex === -1 ? null : cleaned.slice(dotIndex + 1);
        const formattedInt = intPart ? Number(intPart).toLocaleString('en-US') : '';
        el.value = decPart !== null ? formattedInt + '.' + decPart : formattedInt;

        let count = 0;
        let pos = el.value.length;
        for (let i = 0; i < el.value.length; i++) {
            if (/[0-9]/.test(el.value[i])) count++;
            if (count >= digitsBeforeCaret) { pos = i + 1; break; }
        }
        el.setSelectionRange(pos, pos);
    }

    function openModal(id) {
        const m = document.getElementById(id);
        if (m) m.style.display = 'flex';
    }
    function closeModal(id) {
        const m = document.getElementById(id);
        if (m) m.style.display = 'none';
    }
    document.querySelectorAll('[data-close]').forEach(function (btn) {
        btn.addEventListener('click', function () { closeModal(this.dataset.close); });
    });
    document.querySelectorAll('#colModule .fims-modal-overlay').forEach(function (overlay) {
        overlay.addEventListener('click', function (e) {
            if (e.target === overlay) overlay.style.display = 'none';
        });
    });

    let glAccounts = [];       // curated whitelist (CollectionsService::COLLECTION_ACCOUNT_CODES) — the default
    let glAccountsAll = null;  // full postable COA, lazy-loaded only once "Show other accounts" is first checked
    let colShowAllAccounts = false;
    let bankAccounts = [];
    const COL_USER_RC_ID = <?php echo json_encode($_col_userRcId); ?>;
    let regions = [];
    let collectingOfficers = [];

    // Resolves an already-picked account_id regardless of which list is
    // currently active for searching — once the full list has been loaded
    // it's a superset of the curated one, so a row picked while "Show other
    // accounts" was on still displays correctly even after unchecking it.
    function colResolveAccount(id) {
        return (glAccountsAll || glAccounts).find(a => String(a.account_id) === String(id));
    }
    // What the type-to-filter combobox searches/lists — the curated
    // whitelist by default, the full COA once "Show other accounts" (a row
    // in the dropdown itself, not a separate control — see
    // wireColLineCoaSearch()'s renderDropdown()) has been picked at least
    // once this session.
    function colAccountSearchPool() {
        return (colShowAllAccounts && glAccountsAll) ? glAccountsAll : glAccounts;
    }
    // Lazy-loads the full postable COA on first need, cached afterward —
    // shared by every row's dropdown (picking it in one row switches the
    // pool for all of them, same as the old page-level checkbox did).
    function colLoadAllGlAccounts() {
        if (glAccountsAll) return Promise.resolve(glAccountsAll);
        return fetch(API + '/lookup/gl-accounts?all=1', { headers: authHeaders() })
            .then(r => r.json())
            .then(function (json) {
                glAccountsAll = (json && json.success && Array.isArray(json.data)) ? json.data : [];
                return glAccountsAll;
            })
            .catch(function () {
                toast('Could not load the full account list.', true);
                return glAccounts;
            });
    }

    // ── "Collection(s)" dynamic rows (Account Code + Amount) ──
    // The Account Code picker is a type-to-filter combobox, not a plain
    // <select> — glAccounts is already loaded in full by loadLookups() (it's
    // just the postable chart-of-accounts list, same one glOptionsHtml()
    // used to render as <option>s), so filtering happens client-side
    // against that in-memory array rather than a server round-trip.
    // Every selectable account here is an SL (sub-ledger) code — a child of
    // some non-postable GL grouping account (see CollectionsService::
    // getGlAccounts()) — so the label leads with the SL code itself and
    // shows its parent GL code/title for context, when there is one.
    function colLineLabel(account) {
        if (!account) return '';
        const parent = account.parent_code ? (account.parent_code + ' ' + account.parent_title + ' › ') : '';
        return parent + account.account_code + ' — ' + account.account_title;
    }
    function renderColLineRow(coaAccountId, amount) {
        const tr = document.createElement('tr');
        const account = colResolveAccount(coaAccountId);
        tr.innerHTML =
            '<td>' +
                '<input type="hidden" class="col-line-coa" value="' + (coaAccountId || '') + '">' +
                // position:relative here (wrapping just the input), not on the
                // <td> itself — the input only fills the td's CONTENT box, so
                // anchoring the chevron to the td instead left it sitting in
                // the cell's own right padding, outside the visible input box.
                '<div class="col-combo">' +
                    '<input type="text" class="fims-input fims-input-sm col-line-coa-search col-combo-input" autocomplete="off" ' +
                        'placeholder="Click or type to search…" value="' + escapeHtml(colLineLabel(account)) + '">' +
                    '<i class="fas fa-chevron-down col-combo-caret"></i>' +
                '</div>' +
            '</td>' +
            '<td><input type="text" inputmode="decimal" class="fims-input fims-input-sm col-line-amount col-amt-input" value="' + (amount ? parseFloat(amount).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 }) : '') + '"></td>' +
            '<td><button type="button" class="fims-btn fims-btn-ghost fims-btn-sm" data-remove-col-line><i class="fas fa-trash"></i></button></td>';
        const lineAmountEl = tr.querySelector('.col-line-amount');
        lineAmountEl.addEventListener('input', function () { liveFormatAmount(lineAmountEl); recalcColLinesTotal(); });
        lineAmountEl.addEventListener('blur', function () { formatAmountInput(lineAmountEl); recalcColLinesTotal(); });
        const dropdown = wireColLineCoaSearch(tr);
        tr.querySelector('[data-remove-col-line]').addEventListener('click', function () {
            dropdown.remove();
            tr.remove();
            recalcColLinesTotal();
        });
        return tr;
    }
    // Filters glAccounts by code/title substring (case-insensitive) as the
    // user types; picking a result fills the hidden id + the input's
    // display text. Clearing the input also clears the picked id, so a
    // half-typed search can't silently submit a stale selection.
    //
    // The dropdown panel is appended to <body> and positioned with
    // position:fixed from the input's own bounding rect — NOT nested
    // inside the <td> with position:absolute. #col-lines-table sits inside
    // a plain `overflow-x:auto` wrapper div, and per the CSS overflow spec,
    // setting overflow-x alone forces the browser to compute overflow-y as
    // `auto` too (not `visible`) — so an absolutely-positioned child
    // extending below the row was being silently clipped to the row's own
    // height by that ancestor, making an otherwise correctly-populated
    // dropdown look empty. Anchoring to <body> instead sidesteps that
    // ancestor entirely.
    function wireColLineCoaSearch(tr) {
        const hidden   = tr.querySelector('.col-line-coa');
        const search   = tr.querySelector('.col-line-coa-search');
        const dropdown = document.createElement('div');
        dropdown.className = 'col-line-coa-dropdown';
        // z-index must clear .fims-modal-overlay's own 9000 (nha-fims.css) — this
        // panel lives on <body>, a sibling of the modal overlay, not a
        // descendant of it, so a lower z-index here would render underneath
        // the modal instead of on top of it.
        dropdown.classList.add('col-dd');
        document.body.appendChild(dropdown);

        function positionDropdown() {
            const rect = search.getBoundingClientRect();
            dropdown.style.left  = rect.left + 'px';
            dropdown.style.top   = rect.bottom + 2 + 'px';
            dropdown.style.width = rect.width + 'px';
        }
        function renderDropdown(query) {
            const q = query.trim().toLowerCase();
            const showingAll = colShowAllAccounts && glAccountsAll;
            const pool = colAccountSearchPool();
            const matches = (q ? pool.filter(a =>
                a.account_code.toLowerCase().includes(q) || a.account_title.toLowerCase().includes(q) ||
                (a.parent_code || '').toLowerCase().includes(q) || (a.parent_title || '').toLowerCase().includes(q)
            ) : pool).slice(0, 50);

            // Last item in the list, not a separate control — a toggle, not a
            // one-way action: picking "Show other accounts" loads the full COA
            // (once, cached) and switches the shared pool every row's dropdown
            // searches against; "Back to default accounts" switches back to
            // the curated list without forgetting glAccountsAll (no re-fetch
            // needed to switch forward again later). Either way, re-renders
            // this same dropdown still filtered by whatever's currently typed.
            const showOtherHtml = showingAll
                ? '<div class="col-line-coa-show-other col-dd-other">' +
                    '<i class="fas fa-rotate-left mr-1"></i>Back to default accounts' +
                  '</div>'
                : '<div class="col-line-coa-show-other col-dd-other">' +
                    '<i class="fas fa-ellipsis-h mr-1"></i>Show other accounts' +
                  '</div>';

            if (!matches.length) {
                dropdown.innerHTML = '<div class="col-dd-empty">No matching accounts</div>' + showOtherHtml;
            } else {
                // SL code (this account's own code) leads, bold, on its own
                // line; the GL parent it rolls up to sits beneath it, small
                // and muted — same "SL first, GL for context" emphasis as
                // the label text itself (colLineLabel()).
                dropdown.innerHTML = matches.map(a =>
                    '<div class="col-line-coa-item col-dd-item" data-id="' + a.account_id + '">' +
                        '<div><strong>' + escapeHtml(a.account_code) + '</strong> — ' + escapeHtml(a.account_title) + '</div>' +
                        (a.parent_code ? '<div class="col-dd-sub">GL: ' + escapeHtml(a.parent_code) + ' — ' + escapeHtml(a.parent_title) + '</div>' : '') +
                    '</div>'
                ).join('') + showOtherHtml;
                dropdown.querySelectorAll('.col-line-coa-item').forEach(function (item) {
                    item.addEventListener('click', function () {
                        const account = colResolveAccount(this.dataset.id);
                        hidden.value = this.dataset.id;
                        search.value = colLineLabel(account);
                        dropdown.style.display = 'none';
                    });
                });
            }
            const showOtherEl = dropdown.querySelector('.col-line-coa-show-other');
            if (showOtherEl) {
                showOtherEl.addEventListener('click', function () {
                    if (showingAll) {
                        colShowAllAccounts = false;
                        renderDropdown(search.value);
                        return;
                    }
                    showOtherEl.innerHTML = '<i class="fas fa-spinner fa-spin mr-1"></i>Loading…';
                    colLoadAllGlAccounts().then(function () {
                        colShowAllAccounts = true;
                        renderDropdown(search.value);
                    });
                });
            }
            positionDropdown();
            dropdown.style.display = 'block';
        }
        // Clicking/focusing opens the FULL list (like a real dropdown), not
        // the current field filtered by its own "CODE — Title" display text
        // (which would otherwise match nothing and show "No matching
        // accounts" every time an already-picked row is reopened). Typing
        // afterward narrows it, same as a combobox.
        search.addEventListener('focus', function () {
            this.select();
            renderDropdown('');
        });
        search.addEventListener('input', function () {
            hidden.value = '';
            renderDropdown(this.value);
        });
        // Capture-phase so a scroll on any ancestor (the modal body, the
        // table's own overflow-x:auto wrapper, etc.) closes the dropdown —
        // but it ALSO catches two scroll events that aren't an ancestor
        // moving at all: the dropdown's own list scrolling (it has its own
        // overflow-y:auto), and the native internal text-scroll an <input>
        // fires once typed text outgrows its visible width. Either one was
        // closing the dropdown mid-keystroke, making typing look broken.
        window.addEventListener('scroll', function (e) {
            if (e.target !== search && !dropdown.contains(e.target)) dropdown.style.display = 'none';
        }, true);
        window.addEventListener('resize', function () { dropdown.style.display = 'none'; });
        document.addEventListener('click', function (e) {
            if (e.target !== search && !dropdown.contains(e.target)) dropdown.style.display = 'none';
        });
        return dropdown;
    }
    function addColLineRow(coaAccountId, amount) {
        document.getElementById('col-lines-body').appendChild(renderColLineRow(coaAccountId, amount));
    }
    function recalcColLinesTotal() {
        const total = Array.from(document.querySelectorAll('#col-lines-body .col-line-amount'))
            .reduce((sum, el) => sum + parseAmount(el.value), 0);
        document.getElementById('col-lines-total').textContent = fmtPeso(total);
    }
    function getColLines() {
        return Array.from(document.querySelectorAll('#col-lines-body tr')).map(function (tr) {
            return {
                coa_account_id: tr.querySelector('.col-line-coa').value,
                amount: parseAmount(tr.querySelector('.col-line-amount').value),
            };
        }).filter(l => l.coa_account_id && l.amount > 0);
    }
    document.getElementById('col-lines-add-btn').addEventListener('click', function () { addColLineRow('', 0); });

    // ── "Deposit" dynamic rows (Bank + Period From/To + Amount) ──
    // isSwept (collection_report_deposits.is_swept — see Fund Sweeping)
    // locks the row read-only and shows a "Swept" badge instead of the
    // remove button: once Fund Sweeping has bulk-prepared a draft FTLA
    // from this deposit, it can no longer be edited or removed here —
    // see CollectionsService::update()'s docblock for why (resubmitting it
    // unmodified would otherwise risk losing its swept tracking).
    // Same type-to-filter combobox as the Account Code field above, for the
    // Bank picker — bankAccounts is already loaded in full by loadLookups(),
    // so this is a second instance of the same generic pattern, just a
    // plain <input>+hidden pair swapped in for the old <select>.
    function colDepBankLabel(bank) {
        return bank ? (bank.account_name + ' — ' + (bank.bank_name || '')) : '';
    }
    function renderColDepositRow(bankAccountId, periodFrom, periodTo, amount, isSwept, depositSlipUrl, depositSlipViewUrl) {
        const tr = document.createElement('tr');
        const disabledAttr = isSwept ? ' disabled' : '';
        const bank = bankAccounts.find(b => String(b.bank_account_id) === String(bankAccountId || ''));
        const slipUrl = depositSlipUrl || '';
        tr.innerHTML =
            '<td>' +
                '<input type="hidden" class="col-dep-bank" value="' + (bankAccountId || '') + '">' +
                '<div class="col-combo">' +
                    '<input type="text" class="fims-input fims-input-sm col-dep-bank-search col-combo-input" autocomplete="off"' + disabledAttr +
                        ' placeholder="Click or type to search…" value="' + escapeHtml(colDepBankLabel(bank)) + '">' +
                    (isSwept ? '' : '<i class="fas fa-chevron-down col-combo-caret"></i>') +
                '</div>' +
            '</td>' +
            '<td><input type="date" class="fims-input fims-input-sm col-dep-from" value="' + (periodFrom || '') + '"' + disabledAttr + '></td>' +
            '<td><input type="date" class="fims-input fims-input-sm col-dep-to" value="' + (periodTo || '') + '"' + disabledAttr + '></td>' +
            '<td><input type="text" inputmode="decimal" class="fims-input fims-input-sm col-dep-amount col-amt-input" value="' + (amount ? parseFloat(amount).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 }) : '') + '"' + disabledAttr + '></td>' +
            // Real file upload (POST /api/upload/file — same pattern as
            // fidelity-bond-page.php's initFbUpload()), not a pasted link —
            // col-dep-slip (hidden) holds the stable object key to resubmit;
            // col-dep-slip-status shows the current attachment + a fresh
            // "Open ↗" link (depositSlipViewUrl — a presigned URL resolved
            // server-side on every read, since the raw key isn't browsable
            // and a presigned link expires after an hour, so it can't just
            // be stored once — see CollectionsService::withDepositSlipViewUrls()).
            '<td>' +
                '<input type="hidden" class="col-dep-slip" value="' + escapeHtml(slipUrl) + '">' +
                '<input type="file" class="fims-input fims-input-sm col-dep-slip-file" accept=".pdf,.doc,.docx,.xls,.xlsx,.jpg,.jpeg,.png"' + disabledAttr + '>' +
                '<div class="col-dep-slip-status col-slip-status">' +
                    (slipUrl ? 'Attached' + (depositSlipViewUrl ? ' — <a href="' + escapeHtml(depositSlipViewUrl) + '" target="_blank" rel="noopener">Open ↗</a>' : '') : '') +
                '</div>' +
            '</td>' +
            '<td>' + (isSwept ? '' : '<button type="button" class="fims-btn fims-btn-ghost fims-btn-sm" data-remove-col-dep><i class="fas fa-trash"></i></button>') + '</td>';
        tr.dataset.swept = isSwept ? '1' : '0';
        let dropdown = null;
        if (isSwept) {
            tr.classList.add('col-row-swept');
        } else {
            wireColDepSlipUpload(tr);
            dropdown = wireColDepBankSearch(tr);
            const depAmountEl = tr.querySelector('.col-dep-amount');
            depAmountEl.addEventListener('input', function () { liveFormatAmount(depAmountEl); recalcColDepositsTotal(); });
            depAmountEl.addEventListener('blur', function () { formatAmountInput(depAmountEl); recalcColDepositsTotal(); });
            tr.querySelector('.col-dep-from').addEventListener('change', function () { colOnDepositPeriodChange(tr); });
            tr.querySelector('.col-dep-to').addEventListener('change', function () { colOnDepositPeriodChange(tr); });
            tr.querySelector('[data-remove-col-dep]').addEventListener('click', function () {
                if (dropdown) dropdown.remove();
                tr.remove();
                recalcColDepositsTotal();
            });
        }
        return tr;
    }

    // Deposit Slip real upload — same POST /api/upload/file endpoint and
    // 25MB limit as fidelity-bond-page.php's initFbUpload(), just row-scoped
    // (class-based lookup within this <tr>, since Deposit rows are added
    // dynamically) instead of fixed element ids.
    const COL_DEP_SLIP_MAX_BYTES = 25 * 1024 * 1024;
    function wireColDepSlipUpload(tr) {
        const fileInput = tr.querySelector('.col-dep-slip-file');
        const hidden = tr.querySelector('.col-dep-slip');
        const status = tr.querySelector('.col-dep-slip-status');
        fileInput.addEventListener('change', function () {
            const file = fileInput.files && fileInput.files[0];
            if (!file) return;
            if (file.size > COL_DEP_SLIP_MAX_BYTES) {
                status.textContent = file.name + ' is over the 25MB limit.';
                status.classList.add('col-text-danger');
                fileInput.value = '';
                return;
            }
            status.textContent = 'Uploading ' + file.name + '…';
            status.classList.remove('col-text-danger');
            fileInput.disabled = true;
            const fd = new FormData();
            fd.append('file', file);
            fetch('/api/upload/file', { method: 'POST', headers: authHeaders(), body: fd })
                .then(r => r.json())
                .then(function (json) {
                    fileInput.disabled = false;
                    if (!json.success) {
                        status.textContent = json.message || 'Upload failed.';
                        status.classList.add('col-text-danger');
                        fileInput.value = '';
                        return;
                    }
                    hidden.value = json.link;
                    status.classList.remove('col-text-danger');
                    status.innerHTML = 'Attached: ' + escapeHtml(file.name) +
                        (json.preview_url ? ' — <a href="' + escapeHtml(json.preview_url) + '" target="_blank" rel="noopener">Open ↗</a>' : '');
                })
                .catch(function () {
                    fileInput.disabled = false;
                    status.textContent = 'Could not reach the server.';
                    status.classList.add('col-text-danger');
                    fileInput.value = '';
                });
        });
    }

    // See wireColLineCoaSearch() above for why the dropdown lives on <body>
    // with position:fixed (escaping #col-deposits-table's own
    // overflow-x:auto ancestor) and why its z-index has to clear the modal
    // overlay's own 9000.
    function wireColDepBankSearch(tr) {
        const hidden   = tr.querySelector('.col-dep-bank');
        const search   = tr.querySelector('.col-dep-bank-search');
        const dropdown = document.createElement('div');
        dropdown.className = 'col-dep-bank-dropdown';
        dropdown.classList.add('col-dd');
        document.body.appendChild(dropdown);

        function positionDropdown() {
            const rect = search.getBoundingClientRect();
            dropdown.style.left  = rect.left + 'px';
            dropdown.style.top   = rect.bottom + 2 + 'px';
            dropdown.style.width = rect.width + 'px';
        }
        function renderDropdown(query) {
            const q = query.trim().toLowerCase();
            const matches = (q ? bankAccounts.filter(b =>
                b.account_name.toLowerCase().includes(q) || (b.bank_name || '').toLowerCase().includes(q)
            ) : bankAccounts).slice(0, 50);
            if (!matches.length) {
                dropdown.innerHTML = '<div class="col-dd-empty">' + (bankAccounts.length
                    ? 'No matching banks'
                    : 'No bank accounts available. Deposits go to an active collection account linked to a Main Depository (set in Bank Management).') + '</div>';
            } else {
                dropdown.innerHTML = matches.map(b =>
                    '<div class="col-dep-bank-item col-dd-item" data-id="' + b.bank_account_id + '">' +
                        '<strong>' + escapeHtml(b.account_name) + '</strong> — ' + escapeHtml(b.bank_name || '') +
                    '</div>'
                ).join('');
                dropdown.querySelectorAll('.col-dep-bank-item').forEach(function (item) {
                    item.addEventListener('click', function () {
                        const bank = bankAccounts.find(b => String(b.bank_account_id) === this.dataset.id);
                        hidden.value = this.dataset.id;
                        search.value = colDepBankLabel(bank);
                        dropdown.style.display = 'none';
                        colApplyBankRegion(bank);
                    });
                });
            }
            positionDropdown();
            dropdown.style.display = 'block';
        }
        search.addEventListener('focus', function () {
            this.select();
            renderDropdown('');
        });
        search.addEventListener('input', function () {
            hidden.value = '';
            renderDropdown(this.value);
        });
        window.addEventListener('scroll', function (e) {
            if (e.target !== search && !dropdown.contains(e.target)) dropdown.style.display = 'none';
        }, true);
        window.addEventListener('resize', function () { dropdown.style.display = 'none'; });
        document.addEventListener('click', function (e) {
            if (e.target !== search && !dropdown.contains(e.target)) dropdown.style.display = 'none';
        });
        return dropdown;
    }
    function addColDepositRow(bankAccountId, periodFrom, periodTo, amount, isSwept, depositSlipUrl, depositSlipViewUrl) {
        document.getElementById('col-deposits-body').appendChild(renderColDepositRow(bankAccountId, periodFrom, periodTo, amount, isSwept, depositSlipUrl, depositSlipViewUrl));
    }
    function recalcColDepositsTotal() {
        const total = Array.from(document.querySelectorAll('#col-deposits-body .col-dep-amount'))
            .reduce((sum, el) => sum + parseAmount(el.value), 0);
        document.getElementById('col-deposits-total').textContent = fmtPeso(total);
    }
    // Swept rows are excluded — they're read-only and the backend leaves
    // them untouched on update() rather than having them resubmitted.
    function getColDeposits() {
        return Array.from(document.querySelectorAll('#col-deposits-body tr'))
            .filter(tr => tr.dataset.swept !== '1')
            .map(function (tr) {
                return {
                    bank_account_id: tr.querySelector('.col-dep-bank').value,
                    period_from: tr.querySelector('.col-dep-from').value,
                    period_to: tr.querySelector('.col-dep-to').value,
                    amount: parseAmount(tr.querySelector('.col-dep-amount').value),
                    deposit_slip_url: tr.querySelector('.col-dep-slip').value.trim(),
                };
            }).filter(d => d.bank_account_id && d.amount > 0);
    }
    document.getElementById('col-deposits-add-btn').addEventListener('click', function () { addColDepositRow('', '', '', 0); });

    // ── Lookups ──
    function loadLookups() {
        return Promise.all([
            fetch(API + '/lookup/responsibility-centers', { headers: authHeaders() }).then(r => r.json()),
            fetch(API + '/lookup/gl-accounts', { headers: authHeaders() }).then(r => r.json()),
            fetch(API + '/lookup/bank-accounts', { headers: authHeaders() }).then(r => r.json()),
            // Cross-module call, same precedent as bank-management-page.php
            // calls elsewhere in this project — Collecting Officer Master
            // Data lives in its own module, not Collections' own API.
            fetch('/api/collecting-officers/all', { headers: authHeaders() }).then(r => r.json()),
        ]).then(function ([rcJson, glJson, bankJson, coJson]) {
            regions = (rcJson && rcJson.success && Array.isArray(rcJson.data)) ? rcJson.data : [];
            glAccounts = (glJson && glJson.success && Array.isArray(glJson.data)) ? glJson.data : [];
            bankAccounts = (bankJson && bankJson.success && Array.isArray(bankJson.data)) ? bankJson.data : [];
            collectingOfficers = (coJson && coJson.success && Array.isArray(coJson.data)) ? coJson.data : [];

            const rcSelect = document.getElementById('col_rc_id');
            rcSelect.innerHTML = '<option value="">— Select Region —</option>' + regions.map(function (rc) {
                return '<option value="' + rc.rc_id + '">' + escapeHtml(rc.rc_code + ' — ' + rc.rc_name) + '</option>';
            }).join('');
        }).catch(() => toast('Could not load lookups.', true));
    }

    // ── Collecting Officer / Collecting Office auto-fill ──
    // Narrows the Collecting Officer select to whichever officers are
    // tagged (fims.collecting_officers.rc_id) to the chosen Region/Office;
    // auto-picks the officer outright when there's exactly one match, else
    // just waits for a manual pick among the narrowed list. Collecting
    // Office (the free-text field) defaults to the Region's own name —
    // still a plain editable input, not locked, so typing over it afterward
    // just sticks until the Region is changed again. Does NOT touch
    // Account Code / GL-SL on the Collection(s) lines — those stay entirely
    // manual regardless of which officer or region is picked.
    function colOfficersForRegion(rcId) {
        return rcId ? collectingOfficers.filter(o => String(o.rc_id) === String(rcId)) : [];
    }

    function colOnRegionChange() {
        const rcId = document.getElementById('col_rc_id').value;
        const region = regions.find(r => String(r.rc_id) === String(rcId));
        document.getElementById('col_collecting_office').value = region ? region.rc_name : '';

        const matches = colOfficersForRegion(rcId);
        const sel = document.getElementById('col_collecting_officer_id');
        sel.innerHTML = '<option value="">' + (matches.length ? '— Select Collecting Officer —' : '— None tagged to this Region —') + '</option>' +
            matches.map(function (o) {
                return '<option value="' + o.collecting_officer_id + '">' + escapeHtml(o.officer_name) + '</option>';
            }).join('');
        if (matches.length === 1) sel.value = matches[0].collecting_officer_id;

        colLoadCollectedForRegion(rcId);
        colLoadMonthlyForRegion(rcId);
    }
    document.getElementById('col_rc_id').addEventListener('change', colOnRegionChange);

    // Month -> Date convenience (see the Month field's own comment in the modal markup) — sets
    // Date to that month's last day; Date itself is still the real, independently-editable field.
    document.getElementById('col_report_month').addEventListener('change', function () {
        const v = this.value; // "YYYY-MM"
        if (!/^\d{4}-\d{2}$/.test(v)) return;
        const [y, m] = v.split('-').map(Number);
        const lastDay = new Date(y, m, 0).getDate(); // day 0 of next month = last day of this month
        document.getElementById('col_report_date').value = v + '-' + String(lastDay).padStart(2, '0');
    });

    // Monthly Collections, scoped to whichever Region/Office is selected above — see this
    // section's own comment in the modal markup. Reuses the same /monthly-summary endpoint as
    // the main page's Monthly Collections panel, just filtered to one rc_id.
    function colLoadMonthlyForRegion(rcId) {
        const tbody = document.getElementById('col-monthly-for-region-body');
        if (!rcId) { tbody.innerHTML = '<tr class="fims-empty"><td colspan="3">—</td></tr>'; return; }
        tbody.innerHTML = '<tr class="fims-empty"><td colspan="3">Loading…</td></tr>';
        fetch(API + '/monthly-summary?rc_id=' + encodeURIComponent(rcId), { headers: authHeaders() })
            .then(r => r.json())
            .then(function (json) {
                const rows = (json && json.data) ? json.data : [];
                if (!rows.length) { tbody.innerHTML = '<tr class="fims-empty"><td colspan="3">No collection reports yet.</td></tr>'; return; }
                tbody.innerHTML = rows.map(function (r) {
                    const monthName = new Date(r.year, r.month - 1, 1).toLocaleDateString('en-US', { month: 'short' });
                    return '<tr>' +
                        '<td>' + escapeHtml(monthName + ' ' + r.year) + '</td>' +
                        '<td class="text-right">' + fmtPeso(r.total_collections) + '</td>' +
                        '<td class="text-right">' + fmtPeso(r.total_deposits) + '</td>' +
                        '</tr>';
                }).join('');
            })
            .catch(function () { tbody.innerHTML = '<tr class="fims-empty"><td colspan="3">Could not reach the server.</td></tr>'; });
    }

    // ── "Collected Collections in this Region" reference list (Deposit
    // section) — see that section's own comment for why this exists. Kept
    // in colCollectedForRegion (not just rendered) so each Deposit row's
    // Period From/To can sum against it — see colSumCollectedForPeriod().
    // Shows every collected line for this Region/Office, full stop — an
    // earlier version tried to hide lines already "covered" by a Deposit,
    // inferred by matching region-level totals oldest-first, but a Deposit
    // isn't actually recorded against the Collection(s) it covers ("Register
    // Deposit" always creates its own separate Collection Report row), so
    // that was a guess dressed up as a fact and could hide genuinely
    // undeposited money just because unrelated totals happened to add up.
    // Better to show everything and let whoever's entering the Deposit use
    // their own judgment than to silently hide something wrong. ──
    let colCollectedForRegion = [];
    // Periods already covered by an existing (saved) Deposit for this Region/Office — unlike the
    // amount-matching heuristic reverted above, this is exact, not inferred: a Deposit row's own
    // Period From/To is real data the preparer entered, so a Collection line whose report_date
    // falls inside one of these ranges really was already deposited. Used by
    // colSumCollectedForPeriod() to stop the SAME range (picked again, by accident or on purpose)
    // from re-summing money that's already gone to the bank. Rows with neither period bound set are
    // skipped — there's no date range to exclude against.
    let colDepositedRangesForRegion = [];
    function colLoadCollectedForRegion(rcId) {
        const tbody = document.getElementById('col-collected-list-body');
        const summary = document.getElementById('col-collected-summary');
        colCollectedForRegion = [];
        colDepositedRangesForRegion = [];
        if (!rcId) {
            tbody.innerHTML = '<tr class="fims-empty"><td colspan="4">—</td></tr>';
            summary.textContent = 'Select a Region/Office above to view its collected collections.';
            return;
        }
        tbody.innerHTML = '<tr class="fims-empty"><td colspan="4">Loading…</td></tr>';
        summary.textContent = 'Loading…';
        Promise.all([
            fetch(API + '/collections-list?rc_id=' + encodeURIComponent(rcId), { headers: authHeaders() }).then(r => r.json()),
            fetch(API + '/undeposited-summary?rc_id=' + encodeURIComponent(rcId), { headers: authHeaders() }).then(r => r.json()),
            fetch(API + '/deposits-list?rc_id=' + encodeURIComponent(rcId), { headers: authHeaders() }).then(r => r.json()),
        ])
            .then(function (results) {
                const json = results[0];
                const summaryJson = results[1];
                const depositsJson = results[2];
                const rows = (json && json.data) ? json.data : [];
                colCollectedForRegion = rows;
                colDepositedRangesForRegion = ((depositsJson && depositsJson.data) ? depositsJson.data : [])
                    .filter(function (d) { return d.period_from || d.period_to; })
                    // A blank Period To on an already-saved Deposit must NOT be read as "covers every
                    // collection from Period From onward, forever" — a Deposit can only ever cover
                    // collections that already existed when it was recorded, so an open end here just
                    // means "this one day" (defaults to Period From), not an open-ended claim on
                    // collections dated after it. Without this, a later/newer collection sharing (or
                    // following) that date gets wrongly shown as "already deposited" too.
                    .map(function (d) { return { from: d.period_from || null, to: d.period_to || d.period_from || null, reportId: parseInt(d.collection_report_id, 10) || 0, amount: parseFloat(d.amount) || 0 }; });
                // "Already deposited" nets against every Deposit ever recorded for this Region/Office
                // regardless of is_swept — see getUndepositedSummary()'s own comment for why the full
                // collected-lines list below is still shown as-is (never hidden), only this summary
                // line nets the two totals.
                const balance = (summaryJson && summaryJson.data) ? summaryJson.data : null;
                const balanceLine = balance
                    ? ' — Already deposited: ' + fmtPeso(balance.total_deposited) + ' — Undeposited balance: ' + fmtPeso(balance.undeposited_balance)
                    : '';
                if (!rows.length) {
                    tbody.innerHTML = '<tr class="fims-empty"><td colspan="4">No collections on record for this Region/Office.</td></tr>';
                    summary.textContent = 'No collections on record for this Region/Office.' + balanceLine;
                    return;
                }
                const total = rows.reduce((sum, r) => sum + (parseFloat(r.amount) || 0), 0);
                const depositedCount = rows.filter(r => colDateAlreadyDeposited(r.report_date, r.collection_report_id)).length;
                summary.textContent = rows.length + ' collection' + (rows.length === 1 ? '' : 's') + ' found — Total: ' + fmtPeso(total) +
                    ' — ' + depositedCount + ' deposited, ' + (rows.length - depositedCount) + ' undeposited' + balanceLine;
                tbody.innerHTML = rows.map(function (r) {
                    const glLabel = r.account_code ? escapeHtml(r.account_code + ' — ' + (r.account_title || '')) : '—';
                    return '<tr>' +
                        '<td>' + escapeHtml(r.report_date || '—') + '</td>' +
                        '<td>' + glLabel + '</td>' +
                        '<td class="text-right">' + fmtPeso(r.amount) + '</td>' +
                        '<td>' + colDepositedBadge(colDateAlreadyDeposited(r.report_date, r.collection_report_id)) + '</td>' +
                        '</tr>';
                }).join('');
            })
            .catch(() => {
                tbody.innerHTML = '<tr class="fims-empty"><td colspan="3">Could not reach the server.</td></tr>';
                summary.textContent = 'Could not reach the server.';
            });
    }

    // A date already falls inside an existing Deposit's own Period From/To — see
    // colDepositedRangesForRegion's own comment.
    // A backdated collection (report_date inside an old Deposit's period) entered AFTER that
    // Deposit was recorded was never banked by it — so besides the date range, the Deposit's
    // report must also be newer than the collection's report (collection_report_id only grows).
    function colRangesCovering(d, collectionReportId) {
        const cid = parseInt(collectionReportId, 10) || 0;
        return colDepositedRangesForRegion.filter(function (r) {
            if (cid && r.reportId && cid > r.reportId) return false;
            if (r.from && d < r.from) return false;
            if (r.to && d > r.to) return false;
            return true;
        });
    }
    // A date inside a Deposit's period only counts as deposited when that Deposit actually banked
    // the period's collections: if the Deposits covering the line total LESS than the collections
    // they cover (e.g. a backdated collection added after a smaller deposit), the line is still
    // (partly) undeposited — shown as Undeposited, and not skipped by colSumCollectedForPeriod().
    function colDateAlreadyDeposited(d, collectionReportId) {
        const cover = colRangesCovering(d, collectionReportId);
        if (!cover.length) return false;
        const banked = cover.reduce(function (t, r) { return t + r.amount; }, 0);
        const collected = colCollectedForRegion.reduce(function (t, l) {
            if (!l.report_date) return t;
            const lc = colRangesCovering(l.report_date, l.collection_report_id);
            return lc.some(function (r) { return cover.indexOf(r) !== -1; }) ? t + (parseFloat(l.amount) || 0) : t;
        }, 0);
        return banked + 0.005 >= collected;
    }

    // Per-row status badge for the panel above — same "exact, not inferred" signal
    // colDateAlreadyDeposited() already uses to exclude lines from
    // colSumCollectedForPeriod(), just surfaced visually here instead of silently.
    function colDepositedBadge(isDeposited) {
        return isDeposited
            ? '<span class="fims-badge fims-badge-green">Deposited</span>'
            : '<span class="fims-badge fims-badge-amber">Undeposited</span>';
    }

    // Sums colCollectedForRegion's amounts whose report_date falls within
    // [periodFrom, periodTo] (inclusive) — an unset bound is treated as
    // open-ended on that side, so entering just one date still sums
    // everything on-or-after/on-or-before it. Excludes any line already
    // covered by an earlier Deposit's own period (colDateAlreadyDeposited())
    // so re-picking the same range doesn't re-count money already banked.
    function colSumCollectedForPeriod(periodFrom, periodTo) {
        return colCollectedForRegion
            .filter(function (r) {
                const d = r.report_date;
                if (!d) return false;
                if (periodFrom && d < periodFrom) return false;
                if (periodTo && d > periodTo) return false;
                if (colDateAlreadyDeposited(d, r.collection_report_id)) return false;
                return true;
            })
            .reduce(function (sum, r) { return sum + (parseFloat(r.amount) || 0); }, 0);
    }

    // Auto-fills a Deposit row's Amount from the Collected Collections sum
    // for whatever Period From/To is now set — fires on either date
    // changing. Still a plain editable field afterward, same "auto-fill,
    // not lock" precedent as Collecting Office/Officer above.
    function colOnDepositPeriodChange(tr) {
        const from = tr.querySelector('.col-dep-from').value;
        const to = tr.querySelector('.col-dep-to').value;
        if (!from && !to) return;
        const sum = colSumCollectedForPeriod(from, to);
        tr.querySelector('.col-dep-amount').value = sum ? sum.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 }) : '';
        recalcColDepositsTotal();
    }

    // ── Collections & Deposits — merged into one list/table. Both fetched
    // together on load/search (CollectionsService::getCollectionsList() +
    // getDepositsList()); colCollectionGroups/colDepositRows are cached so
    // the Type filter can re-render instantly without a round-trip.
    //
    // No Deposited/Not Deposited status on a Collection row — a Deposit
    // isn't recorded against the same collection_report_id as the
    // Collection(s) it covers ("Register Deposit" always creates its own
    // separate Collection Report row — see CollectionsService's own
    // docblock), so there's no reliable way to tell which specific report a
    // given deposit actually settled. An earlier attempt inferred it by
    // matching region-level totals oldest-first, but that's a guess dressed
    // up as a fact — it can (and did) mislabel a report as "Fully
    // Deposited" just because the totals happened to add up, not because
    // that money actually went there.
    let colCollectionGroups = [];
    let colDepositRows = [];

    // is_swept is per-deposit (not the parent report's aggregate), so
    // there's no "Partially Swept" state here the way the old combined
    // report list needed — just Swept/Not Swept per row.
    function depositSweptBadge(isSwept) {
        return isSwept
            ? '<span class="fims-badge fims-badge-green">Swept</span>'
            : '<span class="fims-badge fims-badge-gray">Not Swept</span>';
    }

    function loadCollectionsAndDeposits() {
        const tbody = document.getElementById('colTableBody');
        tbody.innerHTML = '<tr class="fims-empty"><td colspan="9">Loading…</td></tr>';
        const q = document.getElementById('colSearch').value.trim();
        Promise.all([
            fetch(API + '/collections-list?search=' + encodeURIComponent(q), { headers: authHeaders() }).then(r => r.json()),
            fetch(API + '/deposits-list?search=' + encodeURIComponent(q), { headers: authHeaders() }).then(r => r.json()),
        ])
            .then(function (results) {
                const collectionLines = (results[0] && results[0].data) ? results[0].data : [];
                colDepositRows = (results[1] && results[1].data) ? results[1].data : [];

                // Each Collection API row is one GL line; group them back by their
                // parent Collection Report so one Register Collection submission
                // reads as one row (with its GL lines stacked inside), instead of
                // repeating the Date/Region/Office once per line.
                const groupsById = {};
                const groupOrder = [];
                collectionLines.forEach(function (r) {
                    const key = r.collection_report_id;
                    if (!groupsById[key]) {
                        groupsById[key] = { report_date: r.report_date, rc_code: r.rc_code, rc_name: r.rc_name, collecting_office: r.collecting_office, collection_report_id: r.collection_report_id, lines: [], amount: 0 };
                        groupOrder.push(key);
                    }
                    groupsById[key].lines.push(r);
                    groupsById[key].amount += parseFloat(r.amount) || 0;
                });
                colCollectionGroups = groupOrder.map(function (k) { return groupsById[k]; });

                renderColTable();
            })
            .catch(() => { tbody.innerHTML = '<tr class="fims-empty"><td colspan="9">Could not reach the server.</td></tr>'; });
    }

    function renderColTable() {
        const tbody = document.getElementById('colTableBody');
        const typeFilter = document.getElementById('colTypeFilter').value;

        let collectionsAmount = 0;
        colCollectionGroups.forEach(function (g) { collectionsAmount += g.amount; });
        let depositsAmount = 0;
        colDepositRows.forEach(function (r) { depositsAmount += parseFloat(r.amount) || 0; });
        document.querySelector('#colStats [data-kpi="collections_total"]').textContent = colCollectionGroups.length;
        document.querySelector('#colStats [data-kpi="collections_amount"]').textContent = fmtPeso(collectionsAmount);
        document.querySelector('#colStats [data-kpi="deposits_total"]').textContent = colDepositRows.length;
        document.querySelector('#colStats [data-kpi="deposits_amount"]').textContent = fmtPeso(depositsAmount);

        const combined = [];
        if (typeFilter !== 'deposit') colCollectionGroups.forEach(function (g) { combined.push(Object.assign({ _type: 'collection' }, g)); });
        if (typeFilter !== 'collection') colDepositRows.forEach(function (r) { combined.push(Object.assign({ _type: 'deposit' }, r)); });
        combined.sort(function (a, b) { return (b.report_date || '').localeCompare(a.report_date || ''); });

        document.getElementById('colSubtitle').textContent = 'Collections & Deposits (' + combined.length + ')';

        if (!combined.length) {
            tbody.innerHTML = '<tr class="fims-empty"><td colspan="9">No records.</td></tr>';
            return;
        }

        tbody.innerHTML = combined.map(function (row, i) {
            const regionLabel = row.rc_code ? escapeHtml(row.rc_code + ' — ' + row.rc_name) : '—';

            if (row._type === 'collection') {
                const glLabel = row.lines.map(function (l) {
                    return l.account_code ? escapeHtml(l.account_code + ' — ' + (l.account_title || '')) : '—';
                }).join('<br>');
                const amountLabel = row.lines.length > 1
                    ? row.lines.map(function (l) { return fmtPeso(l.amount); }).join('<br>') + '<br><strong>' + fmtPeso(row.amount) + '</strong>'
                    : fmtPeso(row.amount);
                return '<tr>' +
                    '<td>' + (i + 1) + '</td>' +
                    '<td>' + escapeHtml(row.report_date || '—') + '</td>' +
                    '<td>' + regionLabel + '</td>' +
                    '<td>' + escapeHtml(row.collecting_office || '—') + '</td>' +
                    '<td><span class="fims-badge fims-badge-green">Collection</span></td>' +
                    '<td>' + glLabel + '</td>' +
                    '<td class="text-right">' + amountLabel + '</td>' +
                    '<td class="text-center">—</td>' +
                    '<td class="text-center">' +
                        '<button type="button" class="fims-btn fims-btn-ghost fims-btn-sm" data-jev="' + row.collection_report_id + '" data-jev-type="collection" title="Create Collection JEV (Dr Cash-Collecting Officers / Cr Collection lines)"><i class="fas fa-file-invoice-dollar"></i></button>' +
                    '</td>' +
                    '</tr>';
            }

            const bankLabel = row.account_name ? escapeHtml(row.account_name + (row.bank_name ? ' (' + row.bank_name + ')' : '')) : '—';
            const period = (row.period_from || row.period_to) ? escapeHtml((row.period_from || '—') + ' to ' + (row.period_to || '—')) : '—';
            return '<tr>' +
                '<td>' + (i + 1) + '</td>' +
                '<td>' + escapeHtml(row.report_date || '—') + '</td>' +
                '<td>' + regionLabel + '</td>' +
                '<td>' + escapeHtml(row.collecting_office || '—') + '</td>' +
                '<td><span class="fims-badge fims-badge-amber">Deposit</span></td>' +
                '<td>' + bankLabel + '<br><span class="col-sub-muted">' + period + '</span></td>' +
                '<td class="text-right">' + fmtPeso(row.amount) + '</td>' +
                '<td class="text-center">' + depositSweptBadge(row.is_swept) + '</td>' +
                '<td class="text-center">' +
                    '<button type="button" class="fims-btn fims-btn-ghost fims-btn-sm" data-jev="' + row.collection_report_id + '" data-jev-type="deposit" title="Create Deposit JEV (Dr bank GL accounts / Cr Cash-Collecting Officers)"><i class="fas fa-university"></i></button>' +
                '</td>' +
                '</tr>';
        }).join('');

        tbody.querySelectorAll('[data-jev]').forEach(function (btn) {
            btn.addEventListener('click', function () { openJevModal(this.dataset.jev, this.dataset.jevType); });
        });
    }

    document.getElementById('colSearch').addEventListener('input', function () {
        clearTimeout(window._colSearchTimer);
        window._colSearchTimer = setTimeout(loadCollectionsAndDeposits, 300);
    });
    document.getElementById('colTypeFilter').addEventListener('change', renderColTable);

    // Register/Edit modal's Save and Delete both call this to refresh the list.
    function refreshColLists() {
        loadCollectionsAndDeposits();
    }

    // ── Register / Edit modal ──
    function clearReportModal() {
        document.getElementById('col_report_id').value = '';
        document.getElementById('col_rc_id').value = '';
        document.getElementById('col_collecting_officer_id').innerHTML = '<option value="">— Select Region first —</option>';
        document.getElementById('col_collecting_office').value = '';
        document.getElementById('col_report_month').value = '';
        document.getElementById('col_report_date').value = '';
        colShowAllAccounts = false;
        colLoadCollectedForRegion('');
        colLoadMonthlyForRegion('');
        // Each row's Account Code / Bank dropdown lives on <body> (see
        // wireColLineCoaSearch()'s comment), not inside col-lines-body /
        // col-deposits-body — wiping those containers' innerHTML alone
        // would orphan them.
        document.querySelectorAll('body > .col-line-coa-dropdown, body > .col-dep-bank-dropdown').forEach(d => d.remove());
        document.getElementById('col-lines-body').innerHTML = '';
        document.getElementById('col-deposits-body').innerHTML = '';
        recalcColLinesTotal();
        recalcColDepositsTotal();
    }

    // Register-only — a saved Collection/Deposit report can no longer be reopened for editing (no
    // UI entry point calls this with an id anymore), so there's nothing left to correct a mistake
    // except registering a new report. One combined Register action now (not a separate
    // Collection-only/Deposit-only mode) — both sections always show; either can still be left
    // empty, since CollectionsService::store() only requires AT LEAST ONE of the two sections to
    // have a line, not both (see its own comment).
    // Pre-fills Region/Office with the logged-in user's own RC (uac.users.rc_id) so the common
    // case — registering against your own region — doesn't need picking it every time. Still a
    // plain, unlocked <select>; picking a different region afterward works exactly as before.
    function colApplyMyRc() {
        const sel = document.getElementById('col_rc_id');
        if (!sel || sel.value) return; // don't clobber a value already set (e.g. a fast double-click)
        const apply = function (rcId) {
            rcId = rcId == null ? '' : String(rcId);
            if (!rcId || sel.value) return;
            sel.value = rcId;
            if (sel.value === rcId) colOnRegionChange();
        };
        // Server-rendered own RC (uac.users.rc_id) — no round trip, no dependency on the API's user attribute.
        if (COL_USER_RC_ID) { apply(COL_USER_RC_ID); if (sel.value) return; }
        fetch(API + '/my-rc', { headers: authHeaders() })
            .then(r => r.json())
            .then(function (json) { apply(json && json.data && json.data.rc_id); })
            .catch(() => {});
    }

    // A Deposit row's bank account is itself tagged to a region (fims.bank_accounts.rc_id —
    // see getBankAccounts()'s own comment); picking one is a stronger signal of which region
    // this report belongs to than whatever colApplyMyRc() guessed from the logged-in user, so
    // this is allowed to override an already-set Region/Office (unlike colApplyMyRc(), which
    // only fills a blank select).
    function colApplyBankRegion(bank) {
        const sel = document.getElementById('col_rc_id');
        const rcId = bank && bank.rc_id != null ? String(bank.rc_id) : '';
        if (!sel || !rcId || sel.value === rcId) return;
        sel.value = rcId;
        if (sel.value === rcId) colOnRegionChange();
    }

    window.openReportModal = function () {
        clearReportModal();
        addColLineRow('', 0);
        addColDepositRow('', '', '', 0);
        openModal('m-col-report');
        colApplyMyRc();
    };

    document.getElementById('colRegisterBtn').addEventListener('click', openReportModal);

    document.getElementById('colSaveBtn').addEventListener('click', function () {
        const id = document.getElementById('col_report_id').value;
        const rcId = document.getElementById('col_rc_id').value;
        const reportDate = document.getElementById('col_report_date').value;
        if (!rcId) { toast('Region / Office is required.', true); return; }
        if (!reportDate) { toast('Date is required.', true); return; }
        const lines = getColLines();
        const deposits = getColDeposits();
        const hasSweptDeposit = document.querySelector('#col-deposits-body tr[data-swept="1"]') !== null;
        // Either section can be left empty — only requires ONE of the two to
        // have a line, matching the server-side relaxation in
        // CollectionsService::store()/update().
        if (!lines.length && !deposits.length && !hasSweptDeposit) {
            toast('At least one Collection line or Deposit line is required.', true);
            return;
        }

        const payload = {
            rc_id: rcId,
            collecting_officer_id: document.getElementById('col_collecting_officer_id').value,
            collecting_office: document.getElementById('col_collecting_office').value.trim(),
            report_date: reportDate,
            lines: lines,
            deposits: deposits,
        };
        // Nothing is sent yet — show the preview first; "Confirm & Save" does the actual request.
        colPendingSave = { url: id ? (API + '/' + id + '/update') : (API + '/store'), payload: payload };
        renderColPreview(payload);
        openModal('m-col-preview');
    });

    // ── Preview before save ──
    let colPendingSave = null; // { url, payload }
    const COL_CASH_OFFICERS_LABEL = '1-01-01-010 — Cash-Collecting Officers';

    function renderColPreview(p) {
        const region = regions.find(r => String(r.rc_id) === String(p.rc_id));
        const officerSel = document.getElementById('col_collecting_officer_id');
        const officerName = (officerSel.selectedOptions[0] && officerSel.value) ? officerSel.selectedOptions[0].textContent : '—';
        const totalLines = p.lines.reduce((s, l) => s + l.amount, 0);
        const totalDeps  = p.deposits.reduce((s, d) => s + d.amount, 0);

        const lineRows = p.lines.map(function (l) {
            const a = colResolveAccount(l.coa_account_id);
            return '<tr><td>' + escapeHtml(a ? colLineLabel(a) : l.coa_account_id) + '</td><td class="text-right">' + fmtPeso(l.amount) + '</td></tr>';
        }).join('');
        const depRows = p.deposits.map(function (d) {
            const b = bankAccounts.find(x => String(x.bank_account_id) === String(d.bank_account_id));
            return '<tr><td>' + escapeHtml(colDepBankLabel(b)) + '</td>' +
                '<td>' + escapeHtml((d.period_from || '—') + ' to ' + (d.period_to || '—')) + '</td>' +
                '<td class="text-right">' + fmtPeso(d.amount) + '</td></tr>';
        }).join('');

        // JEV entries each section will lead to (same shape the server builds in
        // CollectionsService::proformaJev() — shown here so what's being registered is clear).
        function jevTable(title, rows, totalDr, totalCr) {
            return '<div class="fims-form-section-title col-sec-gap">' + title + '</div>' +
                '<table class="fims-table"><thead><tr><th>Account</th><th class="text-right col-th-140">Debit</th><th class="text-right col-th-140">Credit</th></tr></thead><tbody>' + rows +
                '</tbody><tfoot><tr class="col-tfoot-total"><td>Total</td><td class="text-right">' + fmtPeso(totalDr) + '</td><td class="text-right">' + fmtPeso(totalCr) + '</td></tr></tfoot></table>';
        }
        let jevHtml = '';
        if (p.lines.length) {
            const rows = '<tr><td>' + escapeHtml(COL_CASH_OFFICERS_LABEL) + '</td><td class="text-right">' + fmtPeso(totalLines) + '</td><td></td></tr>' +
                p.lines.map(function (l) {
                    const a = colResolveAccount(l.coa_account_id);
                    return '<tr><td class="col-td-indent">' + escapeHtml(a ? a.account_code + ' — ' + a.account_title : l.coa_account_id) + '</td><td></td><td class="text-right">' + fmtPeso(l.amount) + '</td></tr>';
                }).join('');
            jevHtml += jevTable('Collection JEV (Dr Cash-Collecting Officers / Cr Collection lines)', rows, totalLines, totalLines);
        }
        if (p.deposits.length) {
            const rows = p.deposits.map(function (d) {
                const b = bankAccounts.find(x => String(x.bank_account_id) === String(d.bank_account_id));
                return '<tr><td>' + escapeHtml(b ? ((b.account_code ? b.account_code + ' — ' : '') + b.account_name) : d.bank_account_id) + '</td><td class="text-right">' + fmtPeso(d.amount) + '</td><td></td></tr>';
            }).join('') + '<tr><td class="col-td-indent">' + escapeHtml(COL_CASH_OFFICERS_LABEL) + '</td><td></td><td class="text-right">' + fmtPeso(totalDeps) + '</td></tr>';
            jevHtml += jevTable('Deposit JEV (Dr Bank accounts / Cr Cash-Collecting Officers)', rows, totalDeps, totalDeps);
        }

        document.getElementById('colPreviewBody').innerHTML =
            '<div class="fims-form-section-title">Report Details</div>' +
            '<div class="col-grid-4">' +
                '<div><div class="fims-label">Region / Office</div>' + escapeHtml(region ? region.rc_code + ' — ' + region.rc_name : '—') + '</div>' +
                '<div><div class="fims-label">Collecting Officer</div>' + escapeHtml(officerName) + '</div>' +
                '<div><div class="fims-label">Collecting Office</div>' + escapeHtml(p.collecting_office || '—') + '</div>' +
                '<div><div class="fims-label">Date</div>' + escapeHtml(p.report_date) + '</div>' +
            '</div>' +
            (p.lines.length ? '<div class="fims-form-section-title col-sec-gap">Collection(s)</div>' +
                '<table class="fims-table"><thead><tr><th>Account</th><th class="text-right col-th-160">Amount</th></tr></thead><tbody>' + lineRows +
                '</tbody><tfoot><tr class="col-tfoot-total"><td>Total</td><td class="text-right">' + fmtPeso(totalLines) + '</td></tr></tfoot></table>' : '') +
            (p.deposits.length ? '<div class="fims-form-section-title col-sec-gap">Deposit</div>' +
                '<table class="fims-table"><thead><tr><th>Bank</th><th>Period Covered</th><th class="text-right col-th-160">Amount</th></tr></thead><tbody>' + depRows +
                '</tbody><tfoot><tr class="col-tfoot-total"><td colspan="2">Total</td><td class="text-right">' + fmtPeso(totalDeps) + '</td></tr></tfoot></table>' : '') +
            jevHtml +
            '<div class="col-note">Confirm &amp; Save registers the report and creates the Journal Entry Vouchers above as Drafts under the Main Office book.</div>';
    }

    // The Preview no longer asks which Book to post under — every Collection/Deposit JEV it
    // creates goes under the same "MAIN-OFFICE" book fims.books already seeds (same default
    // FtlaService's own no-DV JEV builders use for a book-less transfer), resolved once and cached.
    let colMainOfficeBookId = null;
    function colGetMainOfficeBookId() {
        if (colMainOfficeBookId) return Promise.resolve(colMainOfficeBookId);
        return fetch('/api/books/all', { headers: authHeaders() }).then(r => r.json()).then(function (json) {
            const books = (json && json.data) ? json.data : [];
            const main = books.find(b => b.code === 'MAIN-OFFICE') || books[0];
            colMainOfficeBookId = main ? main.book_id : null;
            return colMainOfficeBookId;
        });
    }

    document.getElementById('colConfirmSaveBtn').addEventListener('click', function () {
        if (!colPendingSave) return;
        const btn = this;
        const pending = colPendingSave;
        btn.disabled = true;
        colGetMainOfficeBookId().then(function (bookId) {
        if (!bookId) { toast('No Book is configured to post the Journal Entry Vouchers under.', true); btn.disabled = false; return; }

        // Creates the report, then one JEV (DRAFT, via the same server-built lines the JEV
        // modal reviews) per section that has lines. If the report saves but a JEV doesn't, the
        // report is kept and the row's JEV button can retry just that leg.
        function createJev(reportId, leg) {
            return fetch(API + '/' + reportId + '/jev-prefill/' + leg, { method: 'POST', headers: jsonHeaders(), body: JSON.stringify({ book_id: bookId }) })
                .then(r => r.json())
                .then(function (j) { return { leg: leg, ok: !!(j && j.success), msg: j && j.message, jevNo: j && j.data && j.data.jev_no }; })
                .catch(function () { return { leg: leg, ok: false, msg: 'Could not reach the server.' }; });
        }

        fetch(pending.url, { method: 'POST', headers: jsonHeaders(), body: JSON.stringify(pending.payload) })
            .then(r => r.json())
            .then(function (json) {
                if (!json || !json.success) { toast((json && json.message) || 'Save failed.', true); closeModal('m-col-preview'); btn.disabled = false; return null; }
                colPendingSave = null;
                const reportId = (json.data && json.data.collection_report_id) || null;
                const legs = [];
                if (pending.payload.lines.length) legs.push('collection');
                if (pending.payload.deposits.length) legs.push('deposit');
                if (!reportId) return { legs: [], results: [] };
                // sequential, so the JEV numbers come out in Collection → Deposit order
                return legs.reduce(function (chain, leg) {
                    return chain.then(function (acc) { return createJev(reportId, leg).then(function (r) { acc.push(r); return acc; }); });
                }, Promise.resolve([])).then(function (results) { return { results: results }; });
            })
            .then(function (out) {
                btn.disabled = false;
                if (!out) return;
                closeModal('m-col-preview');
                closeModal('m-col-report');
                refreshColLists();
                const failed = out.results.filter(r => !r.ok);
                const made = out.results.filter(r => r.ok).map(r => r.jevNo).filter(Boolean);
                if (failed.length) {
                    toast('Report saved, but ' + failed.map(f => f.leg + ' JEV failed (' + (f.msg || 'error') + ')').join('; ') + ' — use the row\'s JEV button to retry.', true);
                } else {
                    toast('Collection report saved' + (made.length ? ' — JEV ' + made.join(', ') + ' saved as Draft.' : '.'));
                }
            })
            .catch(function () { toast('Could not reach the server.', true); btn.disabled = false; });
        });
    });

    // ── Journal Entry Voucher prefill modal (Collection leg / Deposit leg) ──
    let colJevState = null; // { reportId, leg }
    let colJevBooksLoaded = null;

    function colJevLoadBooks() {
        if (colJevBooksLoaded) return colJevBooksLoaded;
        colJevBooksLoaded = fetch('/api/books/all', { headers: authHeaders() }).then(r => r.json()).then(function (json) {
            const books = (json && json.data) ? json.data : [];
            const opts = '<option value="">Select a book…</option>' +
                books.map(b => '<option value="' + b.book_id + '">' + escapeHtml(b.name) + '</option>').join('');
            document.getElementById('colJevBook').innerHTML = opts;
        });
        return colJevBooksLoaded;
    }

    function colJevRenderLines(lines) {
        const tbody = document.getElementById('colJevLinesBody');
        let totalDebit = 0, totalCredit = 0;
        tbody.innerHTML = lines.map(function (l) {
            totalDebit += parseFloat(l.debit) || 0;
            totalCredit += parseFloat(l.credit) || 0;
            let row = '<tr>' +
                '<td>' + escapeHtml(l.account_code || '') + (l.account_title ? ' — ' + escapeHtml(l.account_title) : '') + '</td>' +
                '<td class="text-right">' + (l.debit > 0 ? fmtPeso(l.debit) : '') + '</td>' +
                '<td class="text-right">' + (l.credit > 0 ? fmtPeso(l.credit) : '') + '</td>' +
                '</tr>';
            if (l.sl_code) {
                const slLabel = l.sl_name ? (l.sl_name + ' (' + l.sl_code + ')') : l.sl_code;
                row += '<tr>' +
                    '<td class="col-td-indent col-sl">↳ SL: ' + escapeHtml(slLabel) + '</td>' +
                    '<td class="text-right col-sl">' + (l.debit > 0 ? fmtPeso(l.debit) : '') + '</td>' +
                    '<td class="text-right col-sl">' + (l.credit > 0 ? fmtPeso(l.credit) : '') + '</td>' +
                    '</tr>';
            }
            return row;
        }).join('');
        document.getElementById('colJevTotalDebit').textContent = fmtPeso(totalDebit);
        document.getElementById('colJevTotalCredit').textContent = fmtPeso(totalCredit);
    }

    window.openJevModal = function (reportId, leg) {
        colJevState = { reportId: reportId, leg: leg };
        document.getElementById('colJevTitle').textContent = (leg === 'collection' ? 'Collection' : 'Deposit') + ' Journal Entry Voucher';
        document.getElementById('colJevAlready').hidden = true;
        document.getElementById('colJevWarnings').hidden = true;
        document.getElementById('colJevForm').style.display = '';
        document.getElementById('colJevSubmitBtn').style.display = '';
        document.getElementById('colJevSubmitBtn').disabled = true;
        document.getElementById('colJevParticulars').value = '';
        document.getElementById('colJevLinesBody').innerHTML = '';
        openModal('m-col-jev');
        colJevLoadBooks();
        fetch(API + '/' + reportId + '/jev-prefill/' + leg, { headers: authHeaders() })
            .then(r => r.json())
            .then(function (json) {
                if (!json.success) {
                    document.getElementById('colJevForm').style.display = 'none';
                    document.getElementById('colJevSubmitBtn').style.display = 'none';
                    document.getElementById('colJevAlready').hidden = false;
                    document.getElementById('colJevAlready').classList.add('col-alert-err');
                    document.getElementById('colJevAlready').textContent = json.message || 'Could not prepare this Journal Entry Voucher.';
                    return;
                }
                const d = json.data;
                if (d.already) {
                    // This leg already has a JEV — go straight to viewing it on the Journal Entry
                    // Vouchers page instead of showing a dead-end message.
                    closeModal('m-col-jev');
                    window.location.href = 'JournalEntryVoucher?view_jev=' + encodeURIComponent(d.already.jev_id) +
                        '&status=' + encodeURIComponent(d.already.jev_status || '');
                    return;
                }
                document.getElementById('colJevDate').value = d.jev_date || '';
                document.getElementById('colJevParticulars').value = d.particulars || '';
                colJevRenderLines(d.lines || []);
                document.getElementById('colJevSubmitBtn').disabled = false;
                if (d.warnings && d.warnings.length) {
                    document.getElementById('colJevWarnings').hidden = false;
                    document.getElementById('colJevWarnings').innerHTML = d.warnings.map(w => escapeHtml(w)).join('<br>');
                }
            })
            .catch(function () {
                document.getElementById('colJevForm').style.display = 'none';
                document.getElementById('colJevAlready').hidden = false;
                document.getElementById('colJevAlready').textContent = 'Could not reach the server.';
            });
    };

    document.getElementById('colJevSubmitBtn').addEventListener('click', function () {
        if (!colJevState) return;
        const bookId = document.getElementById('colJevBook').value;
        if (!bookId) { toast('Select a Book before submitting.', true); return; }
        const btn = this;
        btn.disabled = true;
        fetch(API + '/' + colJevState.reportId + '/jev-prefill/' + colJevState.leg, {
            method: 'POST', headers: jsonHeaders(),
            body: JSON.stringify({ book_id: bookId, particulars: document.getElementById('colJevParticulars').value.trim() }),
        })
            .then(r => r.json())
            .then(function (json) {
                if (!json.success) { toast(json.message || 'Failed to save the Journal Entry Voucher.', true); btn.disabled = false; return; }
                toast('Journal Entry Voucher ' + (json.data.jev_no || '') + ' saved as Draft.');
                closeModal('m-col-jev');
                refreshColLists();
            })
            .catch(function () { toast('Could not reach the server.', true); btn.disabled = false; });
    });

    // ── Monthly Collections (bird's-eye summary, grouped by month) ──
    function colMonthlyParams() {
        const params = new URLSearchParams();
        const rcId = document.getElementById('colMonthlyRc').value;
        const year = document.getElementById('colMonthlyYear').value;
        if (rcId) params.set('rc_id', rcId);
        if (year) params.set('year', year);
        return params;
    }
    function loadColMonthly() {
        const tbody = document.getElementById('colMonthlyTableBody');
        tbody.innerHTML = '<tr class="fims-empty"><td colspan="6">Loading…</td></tr>';
        fetch(API + '/monthly-summary?' + colMonthlyParams().toString(), { headers: authHeaders() })
            .then(r => r.json())
            .then(function (json) {
                const rows = (json && json.data) ? json.data : [];
                if (!rows.length) { tbody.innerHTML = '<tr class="fims-empty"><td colspan="6">No collection reports found.</td></tr>'; return; }
                // The Year filter's own options are derived from whatever's actually in the data
                // (no separate lookup endpoint) — refreshed on every load so a new report's year
                // shows up without needing a page reload.
                const yearSel = document.getElementById('colMonthlyYear');
                const curYear = yearSel.value;
                const years = Array.from(new Set(rows.map(r => r.year))).sort((a, b) => b - a);
                yearSel.innerHTML = '<option value="">All Years</option>' + years.map(y => '<option value="' + y + '">' + y + '</option>').join('');
                yearSel.value = curYear;

                tbody.innerHTML = rows.map(function (r) {
                    const monthName = new Date(r.year, r.month - 1, 1).toLocaleDateString('en-US', { month: 'long' });
                    return '<tr>' +
                        '<td>' + escapeHtml(monthName + ' ' + r.year) + '</td>' +
                        '<td>' + (r.rc_code ? escapeHtml(r.rc_code + ' — ' + r.rc_name) : '<span class="fims-text-muted">—</span>') + '</td>' +
                        '<td class="text-center">' + r.report_count + '</td>' +
                        '<td class="text-right">' + fmtPeso(r.total_collections) + '</td>' +
                        '<td class="text-right">' + fmtPeso(r.total_deposits) + '</td>' +
                        '<td class="text-right">' + fmtPeso(r.net) + '</td>' +
                        '</tr>';
                }).join('');
            })
            .catch(function () { tbody.innerHTML = '<tr class="fims-empty"><td colspan="6">Could not reach the server.</td></tr>'; });
    }
    document.getElementById('colMonthlyRc').addEventListener('change', loadColMonthly);
    document.getElementById('colMonthlyYear').addEventListener('change', loadColMonthly);

    loadLookups().then(function () {
        loadCollectionsAndDeposits();
        // regions is populated by loadLookups() — reused here instead of a second lookup fetch.
        document.getElementById('colMonthlyRc').innerHTML = '<option value="">All Regions / Offices</option>' + regions.map(function (rc) {
            return '<option value="' + rc.rc_id + '">' + escapeHtml(rc.rc_code + ' — ' + rc.rc_name) + '</option>';
        }).join('');
        loadColMonthly();
    });
})();
</script>
