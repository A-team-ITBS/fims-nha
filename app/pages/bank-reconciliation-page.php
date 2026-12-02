<?php
/**
 * Bank Reconciliation — Reports module.
 *
 * Listing (Bank Name / Account No / Account Name / Balance / Status) with a
 * "+ Bank Recon" button that opens the reconciliation worksheet modal: Bank +
 * "as of" Month, then Per Book vs Per Bank, each with its own Add/Less
 * adjustments, down to an Adjusted Balance. Reconciled when both adjusted
 * balances match (see app/services/BankReconciliationService.php).
 *
 * Follows the same lightweight fetch + manual render convention as
 * app/pages/bank-management-page.php (no DataTables dependency). Markup/CSS
 * classes match _shared/css/nha-fims.css.
 */

namespace PHPMaker2024\FIMS;

$brCssVer = @filemtime($_SERVER['DOCUMENT_ROOT'] . '/_shared/css/nha-fims.css');
?>
<link rel="stylesheet" href="/_shared/css/nha-fims.css?v=<?= $brCssVer ?>" />

<div class="fims-wrap" id="brModule">

    <!-- same banner as User Access: app-page-header (styled by the global _shared/css/nha-fims.css) -->
    <div class="app-page-header">
        <div class="app-page-header-icon"><i class="fas fa-money-check-dollar"></i></div>
        <div>
            <h1 class="app-page-title">Bank Reconciliation</h1>
            <p class="app-page-subtitle">Reconcile each bank account's book balance against the bank balance, month by month</p>
        </div>
        <div class="app-page-header-actions">
            <button type="button" class="fims-btn fims-btn-primary fims-btn-sm" id="brAddBtn">
                <i class="fas fa-plus mr-1"></i>Bank Recon
            </button>
        </div>
    </div>

    <div class="fims-table-panel" style="border-radius:var(--fims-radius-lg) var(--fims-radius-lg) 0 0;border-bottom:none;margin-bottom:0">
        <div class="fims-toolbar">
            <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap">
                <select class="fims-select fims-input-sm" id="brFilterStatus" style="width:160px">
                    <option value="">All Statuses</option>
                    <option value="RECONCILED">Reconciled</option>
                    <option value="UNRECONCILED">Unreconciled</option>
                    <option value="PENDING">Not Yet Reconciled</option>
                </select>
                <input type="text" class="fims-input fims-input-sm" id="brSearch" placeholder="Search bank, account no., name…" style="width:240px">
                <button type="button" class="fims-btn fims-btn-primary fims-btn-sm" id="brFilterBtn"><i class="fas fa-filter mr-1"></i>Filter</button>
                <button type="button" class="fims-btn fims-btn-ghost fims-btn-sm" id="brResetBtn">Reset</button>
            </div>
        </div>
    </div>

    <div class="fims-table-panel" style="border-radius:0">
        <div class="fims-panel-header">
            <div class="fims-panel-title" id="brTableSubtitle">Bank Reconciliation Listing</div>
        </div>
        <div class="fims-table-wrap">
            <table class="fims-table" id="brTable">
                <thead>
                    <tr>
                        <th>Bank Name</th>
                        <th>Account No.</th>
                        <th>Account Name</th>
                        <th>Period / As of</th>
                        <th class="text-right">Balance</th>
                        <th class="text-center">Status</th>
                        <th class="text-center">Approval</th>
                        <th class="text-center">Adjusting JEV</th>
                        <th class="text-center" style="width:130px">Actions</th>
                    </tr>
                </thead>
                <tbody id="brTableBody"><tr class="fims-empty"><td colspan="9">Loading…</td></tr></tbody>
            </table>
        </div>
    </div>

    <!-- ══════════════════════════════════════════════
         MODAL: Bank Reconciliation worksheet
    ══════════════════════════════════════════════ -->
    <div class="fims-modal-overlay" id="m-br-recon" style="display:none;">
        <div class="fims-modal-dialog u-modal-full">
            <div class="fims-modal-content">
                <div class="fims-modal-header">
                    <div><div class="fims-modal-title">Bank Reconciliation</div></div>
                    <button class="fims-modal-close" data-close="m-br-recon">&times;</button>
                </div>
                <div class="fims-modal-body">
                    <div class="fims-form-grid br-head-grid" style="display:grid;grid-template-columns:2fr 1fr 1fr;gap:12px;margin-bottom:14px;">
                        <div class="fims-form-group">
                            <label class="fims-label">Bank</label>
                            <select class="fims-select" id="field-bank-account-id">
                                <option value="">— Select —</option>
                            </select>
                        </div>
                        <div class="fims-form-group">
                            <label class="fims-label">From (Month)</label>
                            <input type="month" class="fims-input" id="field-period-from">
                        </div>
                        <div class="fims-form-group">
                            <label class="fims-label">To (Month) <span class="br-hint">(as of month-end)</span></label>
                            <input type="month" class="fims-input" id="field-period">
                        </div>
                    </div>

                    <!-- BOOK LEDGER (left) vs BANK STATEMENT (right), side by side for visual matching -->
                    <div class="br-ledger-grid">
                        <div class="br-ledger-wrap">
                            <div class="br-recon-col-title">BOOK LEDGER (General Ledger)</div>
                            <div class="fims-table-wrap" style="max-height:220px;overflow-y:auto;overflow-x:auto;">
                                <table class="fims-table br-ledger-table">
                                    <thead>
                                        <tr>
                                            <th style="width:10%">Date</th>
                                            <th style="width:13%">Ref. No.</th>
                                            <th style="width:19%">Particulars</th>
                                            <th class="text-right" style="width:15%">Debit</th>
                                            <th class="text-right" style="width:15%">Credit</th>
                                            <th class="text-right" style="width:14%">Balance</th>
                                            <th class="text-center" style="width:14%">Cleared</th>
                                        </tr>
                                    </thead>
                                    <tbody id="brLedgerBody"><tr class="fims-empty"><td colspan="7">Select a Bank and period above.</td></tr></tbody>
                                </table>
                            </div>
                            <p class="br-hint" style="margin:6px 2px 0;">Tick <strong>Cleared</strong> once the bank has processed a line. Unticked lines fall into Deposits in Transit / Outstanding Checks below.</p>
                        </div>

                        <div class="br-ledger-wrap">
                            <div class="br-recon-col-title">BANK STATEMENT (Uploaded SOA)</div>
                            <div class="fims-table-wrap" style="max-height:220px;overflow-y:auto;overflow-x:auto;">
                                <table class="fims-table br-ledger-table">
                                    <thead>
                                        <tr>
                                            <th style="width:10%">Date</th>
                                            <th style="width:13%">Chq. No.</th>
                                            <th style="width:22%">Particulars</th>
                                            <th class="text-right" style="width:16%">Debit</th>
                                            <th class="text-right" style="width:16%">Credit</th>
                                            <th class="text-center" style="width:23%">Matched</th>
                                        </tr>
                                    </thead>
                                    <tbody id="brSoaLedgerBody"><tr class="fims-empty"><td colspan="6">No SOA uploaded for this account/period yet.</td></tr></tbody>
                                </table>
                            </div>
                            <p class="br-hint" style="margin:6px 2px 0;">A line tagged <strong>Unmatched</strong> is on the bank statement but not yet in the book (e.g. a bank charge or interest) — book it via the Add/Less fields below.</p>
                        </div>
                    </div>

                    <div class="br-recon-grid">
                        <!-- PER BOOKS -->
                        <div class="br-recon-col">
                            <div class="br-recon-col-title">PER BOOKS</div>
                            <div class="fims-form-group">
                                <label class="fims-label">Unreconciled Balance <span class="br-hint">(ending ledger balance)</span></label>
                                <input type="text" class="fims-input br-mono" id="field-book-balance" readonly>
                            </div>
                            <div class="br-recon-sub">Add:</div>
                            <div class="fims-form-group"><label class="fims-label">Unrecorded Deposits</label><input type="text" inputmode="decimal" autocomplete="off" class="fims-input br-mono br-amt" id="field-add-unrecorded-deposit" value="0"></div>
                            <div class="fims-form-group"><label class="fims-label">Unrecorded Credit Memo</label><input type="text" inputmode="decimal" autocomplete="off" class="fims-input br-mono br-amt" id="field-add-credit-memo" value="0"></div>
                            <div class="fims-form-group"><label class="fims-label">Unrecorded Interest Income</label><input type="text" inputmode="decimal" autocomplete="off" class="fims-input br-mono br-amt" id="field-add-interest-income" value="0"></div>
                            <div class="fims-form-group"><label class="fims-label">Book Error <span class="br-hint">(under recording of deposits / misposting)</span></label><input type="text" inputmode="decimal" autocomplete="off" class="fims-input br-mono br-amt" id="field-add-book-error-under" value="0"></div>
                            <div class="br-recon-sub">Less:</div>
                            <div class="fims-form-group"><label class="fims-label">Unrecorded Debit Memo</label><input type="text" inputmode="decimal" autocomplete="off" class="fims-input br-mono br-amt" id="field-less-debit-memo" value="0"></div>
                            <div class="fims-form-group"><label class="fims-label">Unrecorded Withholding Tax</label><input type="text" inputmode="decimal" autocomplete="off" class="fims-input br-mono br-amt" id="field-less-withholding-tax" value="0"></div>
                            <div class="fims-form-group"><label class="fims-label">Unrecorded Bank Charges/Cost of Checkbooks</label><input type="text" inputmode="decimal" autocomplete="off" class="fims-input br-mono br-amt" id="field-less-bank-charges" value="0"></div>
                            <div class="fims-form-group"><label class="fims-label">Book Error <span class="br-hint">(over recording of deposits / misposting)</span></label><input type="text" inputmode="decimal" autocomplete="off" class="fims-input br-mono br-amt" id="field-less-book-error-over" value="0"></div>
                            <div class="br-recon-total">
                                <span>Reconciled Balance</span>
                                <span class="br-mono" id="calc-adjusted-book">0.00</span>
                            </div>
                        </div>

                        <!-- PER BANK -->
                        <div class="br-recon-col">
                            <div class="br-recon-col-title">PER BANK</div>
                            <div class="fims-form-group">
                                <label class="fims-label">Unreconciled Balance <span class="br-hint">(per bank statement)</span></label>
                                <input type="text" inputmode="decimal" autocomplete="off" class="fims-input br-mono br-amt" id="field-bank-balance" value="0">
                                <p class="br-hint" id="brSoaBalanceHint" style="margin:4px 2px 0;">No SOA uploaded for this account yet.</p>
                            </div>
                            <div class="br-recon-sub">Add:</div>
                            <div class="fims-form-group">
                                <label class="fims-label">Deposit in Transit</label>
                                <ul class="br-item-list" id="brDepositsInTransitList"><li class="br-item-empty">None</li></ul>
                                <input type="text" class="fims-input br-mono" id="field-add-deposit-in-transit" value="0.00" readonly>
                            </div>
                            <div class="fims-form-group"><label class="fims-label">Bank Error <span class="br-hint">(under validation of deposits)</span></label><input type="text" inputmode="decimal" autocomplete="off" class="fims-input br-mono br-amt" id="field-add-bank-error-under" value="0"></div>
                            <div class="br-recon-sub">Less:</div>
                            <div class="fims-form-group">
                                <label class="fims-label">Outstanding Checks</label>
                                <ul class="br-item-list" id="brOutstandingChecksList"><li class="br-item-empty">None</li></ul>
                                <input type="text" class="fims-input br-mono" id="field-less-outstanding-check" value="0.00" readonly>
                            </div>
                            <div class="fims-form-group"><label class="fims-label">Bank Error <span class="br-hint">(over validation of deposits)</span></label><input type="text" inputmode="decimal" autocomplete="off" class="fims-input br-mono br-amt" id="field-less-bank-error-over" value="0"></div>
                            <div class="br-recon-total">
                                <span>Reconciled Balance</span>
                                <span class="br-mono" id="calc-adjusted-bank">0.00</span>
                            </div>
                        </div>
                    </div>

                    <div id="brStatusBanner" class="br-status-banner" style="display:none;"></div>

                    <!-- Approval workflow: Draft -> Prepared -> Reviewed -> Certified Correct. Who may act on each step
                         is set in Settings Status (status_for = bank_reconciliation, next_actors). Reviewed/Certified lock. -->
                    <div id="brApprovalPanel" class="br-jev-panel" style="display:none;margin-top:14px;">
                        <div class="br-recon-col-title" style="text-align:left;">Approval <span id="brApprovalBadge" style="margin-left:6px;"></span></div>
                        <div class="br-sign-grid">
                            <div><div class="br-sign-role">Prepared by</div><div id="brSignPrepared"></div></div>
                            <div><div class="br-sign-role">Reviewed by</div><div id="brSignReviewed"></div></div>
                            <div><div class="br-sign-role">Certified Correct</div><div id="brSignCertified"></div></div>
                        </div>
                        <p id="brApprovalNote" class="br-hint" style="margin:8px 0 0;"></p>
                    </div>

                    <!-- ══════════════════════════════════════════════
                         Adjusting Journal Entry Voucher — drafts the GL entry for the
                         Per Books Add/Less items above (Bank Error is excluded: it's the
                         bank's own error, not something NHA's books post). Save the
                         reconciliation first; this panel only appears once it has a
                         reconciliation_id.
                    ══════════════════════════════════════════════ -->
                    <div id="brJevPanel" class="br-jev-panel" style="display:none;margin-top:14px;">
                        <div class="br-recon-col-title" style="text-align:left;">Adjusting Journal Entry</div>

                        <div id="brJevAlreadyPosted" style="display:none;" class="br-jev-posted"></div>
                        <p id="brJevLockedNote" class="br-hint" style="display:none;margin:6px 0 0;"><i class="fas fa-lock mr-1"></i>The Per Books Add/Less amounts are locked — they're already in the General Ledger through this JEV, so the Reconciled Balance counts the ledger balance only.</p>

                        <!-- The adjusting JEV itself is created from the listing: row Actions > Create JEV (see m-br-jev),
                             once the reconciliation is Submitted. This panel only reports a JEV that already exists. -->
                    </div>

                    <div class="fims-form-group" style="margin-top:12px;">
                        <label class="fims-label">Remarks</label>
                        <textarea class="fims-input" id="field-remarks" rows="2" placeholder="Optional notes…"></textarea>
                    </div>
                </div>
                <div class="fims-modal-footer">
                    <button type="button" class="fims-btn fims-btn-ghost" data-close="m-br-recon">Cancel</button>
                    <button type="button" class="fims-btn fims-btn-outline" id="brPrintBtn"><i class="fas fa-print mr-1"></i>Print</button>
                    <button type="button" class="fims-btn fims-btn-ghost" id="brBtnReturn" style="display:none;" title="Clear the sign-offs and unlock it"><i class="fas fa-rotate-left mr-1"></i>Return to Draft</button>
                    <button type="button" class="fims-btn fims-btn-outline" id="brSaveBtn" title="Save your work; it stays a Draft">Save as Draft</button>
                    <button type="button" class="fims-btn fims-btn-primary" id="brSubmitBtn" title="Save, then mark as Prepared so it goes for review">Submit</button>
                    <button type="button" class="fims-btn fims-btn-primary" id="brBtnReview" style="display:none;"><i class="fas fa-user-check mr-1"></i>Mark as Reviewed</button>
                    <button type="button" class="fims-btn fims-btn-primary" id="brBtnCertify" style="display:none;"><i class="fas fa-stamp mr-1"></i>Certify Correct</button>
                </div>
            </div>
        </div>
    </div>

    <!-- MODAL: Create the adjusting JEV for a submitted reconciliation (opened from the row's Actions menu) -->
    <div class="fims-modal-overlay" id="m-br-jev" style="display:none;">
        <div class="fims-modal-dialog fims-modal-lg">
            <div class="fims-modal-content">
                <div class="fims-modal-header">
                    <div><div class="fims-modal-title">Create Adjusting JEV</div>
                        <div class="br-hint" id="brJevModalSub"></div></div>
                    <button class="fims-modal-close" data-close="m-br-jev">&times;</button>
                </div>
                <div class="fims-modal-body">
                    <p class="br-hint" style="margin:0 0 8px;">These Per Books amounts aren't in the General Ledger yet. Choose a Book, pick a contra account for each line, review the entry below, then click Submit — the JEV is created and sent for review (Section Chief → Division Manager → Department Manager). It posts to the General Ledger only when the Department Manager approves it.</p>
                    <div class="fims-form-group" style="max-width:260px;">
                        <label class="fims-label">Book</label>
                        <select class="fims-select" id="field-jev-book"></select>
                    </div>
                    <table class="fims-table br-jev-entries" style="margin-top:6px;">
                        <thead><tr><th>Account Code / Account Description</th><th>Particulars</th><th class="text-right" style="width:140px">Debit (₱)</th><th class="text-right" style="width:140px">Credit (₱)</th></tr></thead>
                        <tbody id="brJevItemsBody"></tbody>
                        <tfoot id="brJevItemsFoot"></tfoot>
                    </table>
                </div>
                <div class="fims-modal-footer">
                    <button type="button" class="fims-btn fims-btn-ghost" data-close="m-br-jev">Cancel</button>
                    <button type="button" class="fims-btn fims-btn-primary" id="brPostJevBtn"><i class="fas fa-paper-plane mr-1"></i>Submit JEV for Review</button>
                </div>
            </div>
        </div>
    </div>

    <!-- MODAL: pick the book line a bank statement line belongs to -->
    <div class="fims-modal-overlay" id="m-br-pick" style="display:none;">
        <div class="fims-modal-dialog">
            <div class="fims-modal-content">
                <div class="fims-modal-header">
                    <div><div class="fims-modal-title">Match bank line to a book line</div>
                        <div class="br-hint" id="brPickTitle"></div></div>
                    <button class="fims-modal-close" data-close="m-br-pick">&times;</button>
                </div>
                <div class="fims-modal-body">
                    <div id="brPickList"></div>
                    <label class="br-hint" style="display:block;margin-top:10px;"><input type="checkbox" id="brPickAll"> Show lines with a different amount</label>
                </div>
                <div class="fims-modal-footer">
                    <button type="button" class="fims-btn fims-btn-ghost" data-close="m-br-pick">Cancel</button>
                    <button type="button" class="fims-btn fims-btn-primary" id="brPickOk">Match</button>
                </div>
            </div>
        </div>
    </div>

    <div id="brToast" style="display:none;position:fixed;bottom:20px;right:20px;padding:12px 18px;border-radius:8px;color:#fff;font-size:14px;z-index:9999;"></div>
</div>

<style>
#brModule :is(.nha-mono, .nha-amt, .u-font-mono, .fims-mono, .amt-cell) { font-family: var(--font-body); font-variant-numeric: tabular-nums; } /* plain zero, no dotted-zero glyph */
#brModule .fims-card-blue, #brModule .fims-card-green, #brModule .fims-card-amber,
#brModule .fims-card-orange, #brModule .fims-card-gray { --fims-card-color: var(--afims-heading-fill); }
#brModule .fims-btn-primary { background:var(--afims-heading-fill); color:var(--afims-text-on-dark); }
#brModule .fims-btn-primary:hover { background:var(--afims-dark-blue-deep); color:var(--afims-text-on-dark); }
#brModule .fims-modal-content { display:flex; flex-direction:column; min-height:0; overflow:hidden; }

/* page header: the "+ Bank Recon" button sits on the right of the banner, above its decorative circles, in the
   green the other pages use for their Add buttons (the page's navy primary would vanish on the navy banner) */
#brModule .app-page-header { flex-wrap:wrap; }
#brModule .app-page-header-actions { position:relative; z-index:1; margin-left:auto; display:flex; flex-wrap:wrap; gap:8px; }
#brModule .app-page-header-actions .fims-btn-primary,
html.afims-dark[data-bs-theme="dark"] #brModule .app-page-header-actions .fims-btn-primary { background:var(--afims-success); border-color:var(--afims-success); color:var(--afims-text-on-dark); }
#brModule .app-page-header-actions .fims-btn-primary:hover,
html.afims-dark[data-bs-theme="dark"] #brModule .app-page-header-actions .fims-btn-primary:hover { background:var(--afims-success-hover); border-color:var(--afims-success-hover); color:var(--afims-text-on-dark); }

#brModule .br-ledger-grid { display:grid; grid-template-columns:1fr 1fr; gap:16px; margin-bottom:16px; }
#brModule .br-ledger-wrap { border:1px solid var(--fims-border,#E4ECF2); border-radius:8px; padding:12px; }
@media (max-width:900px) { #brModule .br-ledger-grid { grid-template-columns:1fr; } #brModule .br-head-grid { grid-template-columns:1fr !important; } }
#brModule .br-ledger-table { table-layout:fixed; width:100%; box-sizing:border-box; }
#brModule .br-ledger-table th, #brModule .br-ledger-table td { padding:6px 8px; font-size:var(--fs-sm); overflow-wrap:break-word; word-break:break-word; box-sizing:border-box; }
#brModule .br-ledger-table th { font-size:var(--fs-xs); white-space:normal; line-height:1.25; vertical-align:bottom; }
#brModule .br-ledger-table td { white-space:normal; }
#brModule .br-ledger-table td.text-right, #brModule .br-ledger-table td.fims-col-mono { white-space:nowrap; }
#brModule .br-ledger-table tr.br-row-uncleared td { color:var(--afims-danger-text); }
#brModule .br-ledger-table input[type="checkbox"] { width:16px; height:16px; cursor:pointer; vertical-align:middle; }
#brModule .br-ledger-table .fims-badge { white-space:nowrap; }
#brModule .br-match-cell { line-height:1.5; }
#brModule .br-pick-item { display:flex; align-items:center; gap:10px; justify-content:space-between; padding:8px 6px; border-bottom:1px dashed var(--fims-border,#E4ECF2); cursor:pointer; font-size:var(--fs-sm); }
#brModule .br-pick-item > span:first-of-type { flex:1; }
#brModule .br-pick-item:hover { background:var(--afims-surface-subtle); }
#brModule .br-soa-tick { width:16px; height:16px; margin-right:6px; vertical-align:middle; accent-color:var(--afims-success); cursor:pointer; }
#brModule .br-match-ref { display:block; font-size:var(--fs-2xs); font-family:var(--font-body); font-variant-numeric:tabular-nums; color:var(--fims-text-subtle); margin-top:2px; }
#brModule .br-soa-tag { display:inline-block; margin-left:4px; padding:1px 5px; border-radius:4px; font-size:var(--fs-2xs); font-weight:700; text-transform:uppercase; letter-spacing:.03em; vertical-align:middle; white-space:nowrap; }
#brModule .br-soa-tag-soa { background:var(--afims-primary-soft); color:var(--afims-primary-text); }
#brModule .br-soa-tag-manual { background:var(--afims-warning-soft); color:var(--afims-warning-text); }#brModule .br-item-list { list-style:none; margin:0 0 6px; padding:0; font-size:var(--fs-sm); }
#brModule .br-item-list li { display:flex; justify-content:space-between; gap:8px; padding:2px 4px; border-bottom:1px dashed var(--fims-border,#E4ECF2); }
#brModule .br-item-list .br-item-empty { color:var(--fims-text-subtle); justify-content:center; border-bottom:none; }
#brModule .br-recon-grid { display:grid; grid-template-columns:1fr 1fr; gap:20px; }
#brModule .br-recon-col { border:1px solid var(--fims-border,#E4ECF2); border-radius:8px; padding:12px; }
#brModule .br-recon-col-title { font-size:var(--fs-sm); font-weight:700; text-transform:uppercase; letter-spacing:.04em; color:var(--fims-text-subtle); margin-bottom:10px; text-align:center; }
#brModule .br-recon-sub { font-size:var(--fs-xs); font-weight:600; color:var(--fims-text-subtle); margin:8px 0 4px; }
/* amounts: the page's normal font with tabular (equal-width) digits, so columns still line up but the zero is
   a plain 0 — the monospace font drew a dotted/slashed zero */
#brModule .br-mono { font-family:var(--font-body); font-variant-numeric:tabular-nums; text-align:right; }
#brModule .fims-col-mono { font-family:var(--font-body); font-variant-numeric:tabular-nums; }
#brModule .br-hint { font-weight:400; font-size:var(--fs-2xs); color:var(--fims-text-subtle); text-transform:none; letter-spacing:0; }
#brModule .br-recon-total { display:flex; justify-content:space-between; align-items:center; margin-top:10px; padding-top:8px; border-top:2px solid var(--afims-heading-fill); font-weight:700; font-size:var(--fs-base); }
#brModule .br-status-banner { margin-top:14px; padding:10px 14px; border-radius:6px; font-size:var(--fs-base); font-weight:600; text-align:center; }
#brModule .br-status-banner.reconciled { background:var(--afims-success-soft); color:var(--afims-success-hover); border:1px solid var(--afims-success); }
#brModule .br-status-banner.unreconciled { background:var(--afims-danger-soft); color:var(--afims-danger-text); border:1px solid var(--afims-danger); }

/* row "Actions" dropdown — NOT scoped to #brModule: the open menu is moved to <body> */
.brx-menu { position:relative; display:inline-block; }
.brx-trigger { display:inline-flex; align-items:center; gap:5px; padding:5px 10px; border-radius:6px; font-size:var(--fs-xs); font-weight:600; cursor:pointer;
    border:1px solid var(--afims-border, #E4ECF2); background:var(--afims-surface, #FFFFFF); color:var(--afims-text, #1A1B21); white-space:nowrap; font-family:var(--font-body); transition:all .15s; }
.brx-trigger:hover { background:var(--afims-surface-subtle, #F4F7FA); border-color:var(--afims-text-disabled, #A9AAB8); }
.brx-trigger svg { width:12px; height:12px; flex-shrink:0; }
.brx-dropdown { display:none; position:fixed; min-width:170px; background:var(--afims-surface, #FFFFFF); border:1px solid var(--afims-border, #E4ECF2); border-radius:8px;
    box-shadow:0 8px 24px rgba(0,0,0,.12); z-index:9999; padding:4px 0; }
.brx-dropdown.open { display:block; }
.brx-item { display:flex; align-items:center; gap:8px; padding:8px 12px; font-size:var(--fs-sm); font-weight:500; color:var(--afims-text, #1A1B21); text-decoration:none; white-space:nowrap; cursor:pointer; text-align:left; transition:background .1s; }
.brx-item:hover { background:var(--afims-surface-subtle, #F4F7FA); color:var(--afims-heading-fill, #000E3E); }
.brx-item svg { width:13px; height:13px; flex-shrink:0; opacity:.7; }
html.afims-dark[data-bs-theme="dark"] .brx-trigger { color:#FFFFFF; background:#3861BC; border-color:#3861BC; }
html.afims-dark[data-bs-theme="dark"] .brx-trigger:hover { background:#2E59B8; border-color:#2E59B8; }
html.afims-dark[data-bs-theme="dark"] .brx-dropdown { background:var(--afims-surface, #1A1F38); border-color:var(--afims-border-strong, #4A5270); box-shadow:0 8px 24px rgba(0,0,0,.45); }
html.afims-dark[data-bs-theme="dark"] .brx-item { color:var(--afims-text, #E4ECF2); }
html.afims-dark[data-bs-theme="dark"] .brx-item:hover { color:#FFFFFF; background:var(--afims-primary-soft, #0F2456); }

#brModule .br-sign-grid { display:grid; grid-template-columns:repeat(3,1fr); gap:12px; }
#brModule .br-sign-role { font-size:var(--fs-xs); font-weight:700; text-transform:uppercase; letter-spacing:.04em; color:var(--fims-text-subtle); margin-bottom:4px; }
@media (max-width:900px) { #brModule .br-sign-grid { grid-template-columns:1fr; } }
#brModule .br-jev-panel { border:1px solid var(--fims-border,#E4ECF2); border-radius:8px; padding:12px; }
#brModule .br-jev-posted { display:flex; align-items:center; justify-content:space-between; gap:12px; flex-wrap:wrap; padding:8px 10px; border-radius:6px; background:var(--afims-primary-soft); color:var(--afims-primary-text); font-size:var(--fs-base); font-weight:600; }
#brModule .br-jev-entries thead th { background:#0B1E4B; color:#fff; font-size:var(--fs-sm); letter-spacing:.04em; text-transform:uppercase; }
#brModule .br-jev-entries td { vertical-align:middle; }
#brModule .br-jev-entries tfoot td { font-weight:700; border-top:2px solid var(--afims-border, #E4ECF2); }
#brModule .br-jev-account-cell { position:relative; }
#brModule .br-jev-account-search { width:100%; }
#brModule .br-jev-account-dropdown.up { top:auto; bottom:100%; margin-top:0; margin-bottom:2px; }
#brModule .br-jev-account-dropdown { display:none; position:absolute; top:100%; left:0; right:0; margin-top:2px; background:var(--afims-surface); border:1px solid var(--afims-border); border-radius:6px; max-height:160px; overflow-y:auto; z-index:1002; box-shadow:0 4px 12px rgba(0,0,0,.1); }
#brModule .br-jev-account-item { padding:7px 10px; cursor:pointer; font-size:var(--fs-sm); border-bottom:1px solid var(--afims-border); }
#brModule .br-jev-account-item:hover { background:var(--afims-surface-subtle); }

html.afims-dark[data-bs-theme="dark"] #brModule { color-scheme:dark; }
html.afims-dark[data-bs-theme="dark"] #brModule .fims-btn-primary { background:#3861BC; border-color:#3861BC; color:#fff; }
html.afims-dark[data-bs-theme="dark"] #brModule .fims-btn-primary:hover { background:#2E59B8; color:#fff; }
html.afims-dark[data-bs-theme="dark"] #brModule :is(select.fims-select, .fims-input, textarea.fims-input) {
    background-color:var(--afims-surface, #1A1F38); color:var(--afims-text, #E4ECF2); border-color:var(--afims-border-strong, #4A5270); }
html.afims-dark[data-bs-theme="dark"] #brModule .br-recon-col,
html.afims-dark[data-bs-theme="dark"] #brModule .br-ledger-wrap { border-color:var(--afims-border-strong, #4A5270); }
html.afims-dark[data-bs-theme="dark"] #brModule .br-item-list li { border-color:var(--afims-border-strong, #4A5270); }
html.afims-dark[data-bs-theme="dark"] #brModule .br-ledger-table tr.br-row-uncleared td { color:#F5A3A3; }
html.afims-dark[data-bs-theme="dark"] #brModule .br-soa-tag-soa { background:#15294D; color:#8FB8FF; }
html.afims-dark[data-bs-theme="dark"] #brModule .br-soa-tag-manual { background:#3A2A10; color:#F0B35E; }
html.afims-dark[data-bs-theme="dark"] #brModule .br-status-banner.reconciled { background:#123524; color:#8FE3B3; border-color:#1F5A3B; }
html.afims-dark[data-bs-theme="dark"] #brModule .br-status-banner.unreconciled { background:#3A1414; color:#F5A3A3; border-color:#6B2222; }
html.afims-dark[data-bs-theme="dark"] #brModule .br-jev-panel { border-color:var(--afims-border-strong, #4A5270); }
html.afims-dark[data-bs-theme="dark"] #brModule .br-jev-posted { background:#15294D; color:#8FB8FF; }
html.afims-dark[data-bs-theme="dark"] #brModule .br-jev-account-dropdown { background:var(--afims-surface, #1A1F38); border-color:var(--afims-border-strong, #4A5270); }
html.afims-dark[data-bs-theme="dark"] #brModule .br-jev-account-item { border-color:var(--afims-border-strong, #4A5270); color:var(--afims-text, #E4ECF2); }
html.afims-dark[data-bs-theme="dark"] #brModule .br-jev-account-item:hover { background:var(--afims-surface-subtle, #22294A); }
</style>

<script>
(function () {
    const API = '/api/bank-reconciliation';
    const JWT = (typeof ew !== 'undefined' && ew.API_JWT_TOKEN) ? ew.API_JWT_TOKEN : '';

    function authHeaders(extra) {
        return Object.assign({ 'X-Requested-With': 'XMLHttpRequest', 'X-Authorization': 'Bearer ' + JWT }, extra || {});
    }
    function jsonHeaders(extra) {
        return authHeaders(Object.assign({ 'Content-Type': 'application/json' }, extra || {}));
    }

    function toast(msg, isError) {
        const el = document.getElementById('brToast');
        if (!el) return;
        el.textContent = msg;
        el.style.background = isError ? '#dc2626' : '#16a34a';
        el.style.display = 'block';
        setTimeout(() => { el.style.display = 'none'; }, 3500);
    }

    function escapeHtml(str) {
        return String(str ?? '')
            .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;').replace(/'/g, '&#39;');
    }

    function peso(v) {
        const n = Number(v || 0);
        return n.toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    }

    function openModal(id) { const m = document.getElementById(id); if (m) m.style.display = 'flex'; }
    function closeModal(id) { const m = document.getElementById(id); if (m) m.style.display = 'none'; }
    document.querySelectorAll('[data-close]').forEach(function (btn) {
        btn.addEventListener('click', function () { closeModal(this.dataset.close); });
    });
    document.querySelectorAll('#brModule .fims-modal-overlay').forEach(function (overlay) {
        overlay.addEventListener('click', function (e) { if (e.target === overlay) overlay.style.display = 'none'; });
    });

    // Approval workflow badge — colour comes from Settings Status (status_for = bank_reconciliation).
    function approvalBadge(name, color) {
        const c = /^#[0-9a-fA-F]{6}$/.test(color || '') ? color : '#6B7280';
        const label = String(name || 'DRAFT').toLowerCase().replace(/^./, m => m.toUpperCase());
        return '<span class="fims-badge" style="background:' + c + '22;color:' + c + ';border:1px solid ' + c + '55">' + escapeHtml(label) + '</span>';
    }

    function statusBadge(status) {
        if (status === 'RECONCILED') return '<span class="fims-badge fims-badge-green">Reconciled</span>';
        if (status === 'UNRECONCILED') return '<span class="fims-badge fims-badge-red">Unreconciled</span>';
        return '<span class="fims-badge fims-badge-gray">Not Yet Reconciled</span>';
    }

    // ── Bank dropdown ──
    let bankAccounts = [];
    function loadBankAccounts() {
        return fetch(API + '/bank-accounts', { headers: authHeaders() })
            .then(r => r.json())
            .then(function (json) {
                bankAccounts = (json && json.data) ? json.data : [];
                const sel = document.getElementById('field-bank-account-id');
                sel.innerHTML = '<option value="">— Select —</option>' +
                    bankAccounts.map(a => '<option value="' + a.bank_account_id + '">' + escapeHtml(a.bank_name + ' — ' + a.account_name + ' (' + (a.account_number || '') + ')') + '</option>').join('');
            })
            .catch(() => {});
    }

    // ── Table ──
    function buildListParams() {
        const params = new URLSearchParams();
        const status = document.getElementById('brFilterStatus').value;
        const search = document.getElementById('brSearch').value.trim();
        if (status) params.set('status', status);
        if (search) params.set('search', search);
        return params;
    }

    // ── Row "Actions" dropdown (same look as the Journal Entry Voucher list's nha-tools-menu) ──
    // While open, the menu is moved to <body> so a table cell's overflow / stacking can't clip it, and is
    // found by data-menu rather than DOM nesting; loadList() purges leftovers before it rebuilds the rows.
    const BRX_ICON = {
        edit:  '<svg width="13" height="13" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/></svg>',
        scale: '<svg width="13" height="13" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M3 6l3 1m0 0l-3 9a5 5 0 006 0M6 7l6-2m0 0l6 2m-6-2v14m6-12l3 9a5 5 0 01-6 0m3-9l-3 1M9 21h6"/></svg>',
        view:  '<svg width="13" height="13" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.477 0 8.268 2.943 9.542 7-1.274 4.057-5.065 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/><path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/></svg>',
        jev:   '<svg width="13" height="13" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>',
        print: '<svg width="13" height="13" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z"/></svg>',
    };
    // Adjusting-JEV review chain: DRAFT -> FOR_SECTION_CHIEF -> FOR_DIVISION_MANAGER -> FOR_DEPARTMENT_MANAGER -> POSTED.
    // Label = the action that moves the JEV OUT of that status (same wording as the Journal Entry Voucher screen).
    const JEV_NEXT_LABEL = { DRAFT: 'Submit JEV for Review', FOR_SECTION_CHIEF: 'JEV — Section Chief: Review', FOR_DIVISION_MANAGER: 'JEV — Division Mgr: Review', FOR_DEPARTMENT_MANAGER: 'JEV — Dept Mgr: Approve & Post' };
    const JEV_STATUS_LABEL = { DRAFT: 'Draft', FOR_SECTION_CHIEF: 'For Section Chief', FOR_DIVISION_MANAGER: 'For Division Manager', FOR_DEPARTMENT_MANAGER: 'For Dept Manager', POSTED: 'Posted', REVERSED: 'Reversed' };
    function jevCell(r) {
        if (!r.jev_id) return '—';
        return '<span class="fims-col-mono">' + escapeHtml(r.jev_no || '') + '</span><br><span class="br-hint" style="margin:0;">' + escapeHtml(JEV_STATUS_LABEL[r.jev_status] || r.jev_status || '') + '</span>';
    }
    function actionsMenu(r) {
        const items = (r.reconciliation_id ? '<a class="brx-item" href="javascript:void(0);" data-view="' + r.reconciliation_id + '" data-bank="' + r.bank_account_id + '">' + BRX_ICON.view + 'View</a>' : '') +
            // Edit only while the reconciliation is still a Draft (once Submitted it is read-only: View/Print only;
            // a Prepared/Reviewed/Certified one is changed by returning it to Draft from View). "Reconcile" for a bank
            // with nothing saved yet always shows. A NULL approval status counts as Draft.
            ((!r.reconciliation_id || !r.approval_status || r.approval_status === 'DRAFT')
                ? '<a class="brx-item" href="javascript:void(0);" data-recon="' + r.bank_account_id + '" data-recon-id="' + (r.reconciliation_id || '') + '">' +
                    (r.reconciliation_id ? BRX_ICON.edit + 'Edit' : BRX_ICON.scale + 'Reconcile') + '</a>' : '') +
            (r.reconciliation_id ? '<a class="brx-item" href="javascript:void(0);" data-print="' + r.reconciliation_id + '">' + BRX_ICON.print + 'Print</a>' : '') +
            // Create JEV: only once the reconciliation has been Submitted (approval beyond Draft), is Reconciled,
            // and has no adjusting JEV yet. The server enforces the same rules (postAdjustingJev()).
            (r.reconciliation_id && !r.jev_id && r.status === 'RECONCILED' && r.approval_status && r.approval_status !== 'DRAFT'
                ? '<a class="brx-item" href="javascript:void(0);" data-create-jev="' + r.reconciliation_id + '">' + BRX_ICON.jev + 'Create JEV</a>' : '') +
            // The adjusting JEV's review chain, driven from here (same chain as the Journal Entry Voucher screen).
            (r.jev_id && JEV_NEXT_LABEL[r.jev_status]
                ? '<a class="brx-item" href="javascript:void(0);" data-advance-jev="' + r.reconciliation_id + '">' + BRX_ICON.jev + escapeHtml(JEV_NEXT_LABEL[r.jev_status]) + '</a>' : '') +
            (r.jev_id
                ? '<a class="brx-item" href="JournalEntryVoucher?view_jev=' + encodeURIComponent(r.jev_id) + '&status=' + encodeURIComponent(r.jev_status || '') + '">' + BRX_ICON.view + 'View JEV</a>' : '');
        // One row per reconciliation now, so a bank can appear several times — key the menu by the
        // reconciliation (or the bank, for its "not yet reconciled" row), never by the bank alone.
        const menuKey = r.reconciliation_id ? 'r' + r.reconciliation_id : 'b' + r.bank_account_id;
        return '<div class="brx-menu">' +
            '<button type="button" class="brx-trigger" data-menu="' + menuKey + '">' +
            '<svg fill="currentColor" viewBox="0 0 24 24"><circle cx="12" cy="5" r="2"/><circle cx="12" cy="12" r="2"/><circle cx="12" cy="19" r="2"/></svg>Actions</button>' +
            '<div class="brx-dropdown" data-menu="' + menuKey + '">' + items + '</div></div>';
    }
    function closeMenus() { document.querySelectorAll('.brx-dropdown.open').forEach(d => d.classList.remove('open')); }
    function toggleMenu(btn, id) {
        const drop = document.querySelector('.brx-dropdown[data-menu="' + id + '"]');
        if (!drop) return;
        const wasOpen = drop.classList.contains('open');
        closeMenus();
        if (wasOpen) return;
        if (drop.parentElement !== document.body) document.body.appendChild(drop);
        const rect = btn.getBoundingClientRect();
        drop.style.top = (rect.bottom + 4) + 'px';
        drop.style.right = (window.innerWidth - rect.right) + 'px';
        drop.classList.add('open');
    }
    document.addEventListener('click', function (e) { if (!e.target.closest('.brx-menu') && !e.target.closest('.brx-dropdown')) closeMenus(); });
    document.addEventListener('scroll', closeMenus, true);

    function loadList() {
        document.querySelectorAll('body > .brx-dropdown').forEach(d => d.remove());
        const tbody = document.getElementById('brTableBody');
        tbody.innerHTML = '<tr class="fims-empty"><td colspan="9">Loading…</td></tr>';
        fetch(API + '/list?' + buildListParams().toString(), { headers: authHeaders() })
            .then(r => r.json())
            .then(function (json) {
                const rows = (json && json.data) ? json.data : [];
                document.getElementById('brTableSubtitle').textContent = 'Bank Reconciliation Listing (' + rows.length + ')';
                if (!rows.length) {
                    tbody.innerHTML = '<tr class="fims-empty"><td colspan="9">No bank accounts found.</td></tr>';
                    return;
                }
                tbody.innerHTML = rows.map(function (r) {
                    // A multi-month reconciliation shows its whole range, a single month just the as-of date.
                    const isRange = r.period_start && r.as_of_date && String(r.period_start).slice(0, 7) !== String(r.as_of_date).slice(0, 7);
                    const asOf = r.as_of_date ? (isRange ? r.period_start + ' to ' + r.as_of_date : r.as_of_date) : '—';
                    const balance = r.adjusted_bank_balance != null ? r.adjusted_bank_balance : (r.adjusted_book_balance != null ? r.adjusted_book_balance : null);
                    return '<tr>' +
                        '<td>' + escapeHtml(r.bank_name || '') + '</td>' +
                        '<td class="fims-col-mono">' + escapeHtml(r.account_number || '') + '</td>' +
                        '<td>' + escapeHtml(r.account_name || '') + '</td>' +
                        '<td>' + escapeHtml(asOf) + '</td>' +
                        '<td class="text-right br-mono">' + (balance != null ? peso(balance) : '—') + '</td>' +
                        '<td class="text-center">' + statusBadge(r.status) + '</td>' +
                        '<td class="text-center">' + (r.reconciliation_id ? approvalBadge(r.approval_status || 'DRAFT', r.approval_color) : '—') + '</td>' +
                        '<td class="text-center">' + jevCell(r) + '</td>' +
                        '<td class="text-center">' + actionsMenu(r) + '</td>' +
                        '</tr>';
                }).join('');
                tbody.querySelectorAll('[data-recon]').forEach(function (btn) {
                    btn.addEventListener('click', function () { closeMenus(); openReconModal(this.dataset.recon, this.dataset.reconId || null); });
                });
                tbody.querySelectorAll('[data-view]').forEach(function (btn) {
                    btn.addEventListener('click', function () { closeMenus(); openReconModal(this.dataset.bank, this.dataset.view, true); });
                });
                tbody.querySelectorAll('[data-print]').forEach(function (btn) {
                    btn.addEventListener('click', function () { closeMenus(); printSaved(this.dataset.print); });
                });
                // The Actions dropdown is moved to <body> while open, so look the item up there, not in tbody.
                document.querySelectorAll('[data-create-jev]').forEach(function (btn) {
                    btn.addEventListener('click', function () { closeMenus(); openJevModal(this.dataset.createJev); });
                });
                document.querySelectorAll('[data-advance-jev]').forEach(function (btn) {
                    btn.addEventListener('click', function () { closeMenus(); advanceJev(this.dataset.advanceJev); });
                });
                tbody.querySelectorAll('.brx-trigger').forEach(function (btn) {
                    btn.addEventListener('click', function (e) { e.stopPropagation(); toggleMenu(this, this.dataset.menu); });
                });
            })
            .catch(() => { tbody.innerHTML = '<tr class="fims-empty"><td colspan="9">Could not reach the server.</td></tr>'; });
    }

    document.getElementById('brFilterBtn').addEventListener('click', loadList);
    document.getElementById('brResetBtn').addEventListener('click', function () {
        document.getElementById('brFilterStatus').value = '';
        document.getElementById('brSearch').value = '';
        loadList();
    });
    document.getElementById('brSearch').addEventListener('keydown', function (e) { if (e.key === 'Enter') loadList(); });

    // ── Amount fields ──
    // Shown with thousands separators (60,350.00) but kept as plain text inputs: a type="number" box can't
    // display commas. amtVal() reads the number back out; setAmt() writes it formatted. While a field is being
    // typed in it shows the raw digits, and it's re-formatted when it loses focus.
    function parseAmt(v) {
        const n = Number(String(v == null ? '' : v).replace(/,/g, '').trim());
        return isFinite(n) ? n : 0;
    }
    function amtVal(id) { return parseAmt(document.getElementById(id).value); }
    function setAmt(id, v) { document.getElementById(id).value = peso(parseAmt(v)); }

    const amtBox = document.getElementById('brModule');
    amtBox.addEventListener('focusin', function (e) {
        const el = e.target;
        if (!el.classList || !el.classList.contains('br-amt') || el.readOnly) return;
        const n = parseAmt(el.value);
        el.value = n === 0 ? '' : String(n); // raw digits while editing; an empty box instead of "0" to type over
        el.select();
    });
    amtBox.addEventListener('focusout', function (e) {
        const el = e.target;
        if (!el.classList || !el.classList.contains('br-amt') || el.readOnly) return;
        el.value = peso(parseAmt(el.value));
        recompute();
    });
    amtBox.addEventListener('input', function (e) {
        const el = e.target;
        if (!el.classList || !el.classList.contains('br-amt')) return;
        // digits, one decimal point and a leading minus only — paste of "1,234.50" is fine too (commas dropped)
        const cleaned = el.value.replace(/,/g, '').replace(/[^0-9.\-]/g, '').replace(/(?!^)-/g, '').replace(/(\..*)\./g, '$1');
        if (cleaned !== el.value) el.value = cleaned;
    });

    // ── Reconciliation modal ──
    const ADD_FIELD_IDS = [
        'field-add-unrecorded-deposit', 'field-add-credit-memo', 'field-add-interest-income', 'field-add-book-error-under',
        'field-less-debit-memo', 'field-less-withholding-tax', 'field-less-bank-charges', 'field-less-book-error-over',
        'field-add-bank-error-under', 'field-less-bank-error-over',
        'field-bank-balance',
    ];
    let currentBankAccountId = null;
    let currentReconciliationId = null;

    // The Per Books Add/Less fields the adjusting JEV posts. Locked (read-only) once that JEV is POSTED.
    const PER_BOOKS_ITEM_IDS = [
        'field-add-unrecorded-deposit', 'field-add-credit-memo', 'field-add-interest-income', 'field-add-book-error-under',
        'field-less-debit-memo', 'field-less-withholding-tax', 'field-less-bank-charges', 'field-less-book-error-over',
    ];
    let jevLocked = false;
    let approval = null;        // workflow state of the open reconciliation (from the server)
    let approvalLocked = false; // Reviewed/Certified: nothing on the worksheet can change
    let dirty = false;          // unsaved edits/ticks since the last save — a sign-off must apply to what is SAVED
    let viewMode = false;       // opened from the row's "View": read-only, no save/submit/sign-off, no auto-posting

    // Footer + header chrome for view mode (re-applied whenever the approval state renders).
    function applyViewChrome() {
        document.getElementById('brSaveBtn').style.display = viewMode ? 'none' : '';
        // View is read-only for the DATA (no Save / Submit), but the sign-off buttons stay: a reviewer or the
        // superadmin opens View, then reviews / certifies / returns it. They only appear when allowed (can_*).
        if (viewMode) document.getElementById('brSubmitBtn').style.display = 'none';
        ['field-period', 'field-period-from'].forEach(id => { document.getElementById(id).disabled = viewMode; });
        document.querySelector('#m-br-recon .fims-modal-title').textContent = viewMode ? 'Bank Reconciliation — View' : 'Bank Reconciliation';
    }

    function setApprovalLocked(locked) {
        approvalLocked = locked;
        ADD_FIELD_IDS.forEach(function (id) { document.getElementById(id).readOnly = locked; });
        document.getElementById('field-remarks').readOnly = locked;
        document.getElementById('brSaveBtn').disabled = locked;
        document.getElementById('brSubmitBtn').disabled = locked;
        if (!locked) setJevLocked(jevLocked); // put the posted-JEV lock back on the Per Books fields
    }

    function signCell(card) {
        if (!card) return '<span class="br-hint">— not yet —</span>';
        return '<strong>' + escapeHtml(card.name) + '</strong><br><span class="br-hint">' +
            escapeHtml((card.position ? card.position + ' · ' : '') + String(card.at).slice(0, 10)) + '</span>';
    }

    function renderApproval(a) {
        approval = a || null;
        const panel = document.getElementById('brApprovalPanel');
        // Submit = save + mark Prepared, so it only makes sense while the record is new or still a Draft
        document.getElementById('brSubmitBtn').style.display = (!a || a.status === 'DRAFT') ? '' : 'none';
        if (!a) { panel.style.display = 'none'; setApprovalLocked(false); applyViewChrome(); return; }
        panel.style.display = 'block';
        document.getElementById('brApprovalBadge').innerHTML = approvalBadge(a.status, a.color);
        document.getElementById('brSignPrepared').innerHTML = signCell(a.prepared);
        document.getElementById('brSignReviewed').innerHTML = signCell(a.reviewed);
        document.getElementById('brSignCertified').innerHTML = signCell(a.certified);
        [['brBtnReview', a.can_review], ['brBtnCertify', a.can_certify], ['brBtnReturn', a.can_return]]
            .forEach(function (p) { document.getElementById(p[0]).style.display = p[1] ? '' : 'none'; });
        document.getElementById('brApprovalNote').textContent = a.locked
            ? 'Locked — the reconciliation can’t be edited, re-ticked or re-paired until it is returned to Draft.'
            : (a.status === 'DRAFT' ? 'Both reconciled balances must match (Reconciled) before it can be submitted.' : '');
        if (a.bypass && !viewMode) { // superadmin: skip steps / edit past the lock
            const n = document.getElementById('brApprovalNote');
            n.textContent = (n.textContent ? n.textContent + ' ' : '') + 'Superadmin: you can skip steps and edit past the lock.';
        }
        if (viewMode) document.getElementById('brApprovalNote').textContent = 'View only — the figures can’t be changed here' + (a.can_review || a.can_certify || a.can_return ? '; use the buttons below to review, certify or return it.' : '.');
        setApprovalLocked(!!a.locked || viewMode);
        applyViewChrome();
    }

    function refreshApproval(id) {
        return fetch(API + '/' + id, { headers: authHeaders() }).then(r => r.json())
            .then(function (json) { if (json && json.success) renderApproval(json.data.approval); })
            .catch(() => {});
    }

    function doWorkflow(action) {
        if (!currentReconciliationId) { toast('Save the reconciliation first.', true); return; }
        if (dirty && action !== 'return') { toast('Save your changes first — a sign-off applies to the saved reconciliation.', true); return; }
        fetch(API + '/' + currentReconciliationId + '/workflow', { method: 'POST', headers: jsonHeaders(), body: JSON.stringify({ action: action }) })
            .then(r => r.json())
            .then(function (json) {
                if (!json || !json.success) { toast((json && json.message) || 'Could not update.', true); return; }
                toast('Status: ' + json.data.approval.status.charAt(0) + json.data.approval.status.slice(1).toLowerCase() + '.');
                renderApproval(json.data.approval);
                loadList();
                loadLedger(currentBankAccountId, document.getElementById('field-period').value); // re-render ticks locked/unlocked
            })
            .catch(() => toast('Could not reach the server.', true));
    }

    function setJevLocked(locked) {
        jevLocked = locked;
        PER_BOOKS_ITEM_IDS.forEach(function (id) { document.getElementById(id).readOnly = locked || approvalLocked; });
        document.getElementById('brJevLockedNote').style.display = locked ? 'block' : 'none';
        recompute();
    }

    function clearReconModal() {
        setJevLocked(false);
        document.getElementById('field-bank-account-id').value = '';
        document.getElementById('field-bank-account-id').disabled = false;
        document.getElementById('field-period').value = '';
        document.getElementById('field-period-from').value = '';
        delete document.getElementById('field-period-from').dataset.touched;
        setAmt('field-book-balance', 0);
        setAmt('field-add-deposit-in-transit', 0);
        setAmt('field-less-outstanding-check', 0);
        ADD_FIELD_IDS.forEach(id => setAmt(id, 0));
        delete document.getElementById('field-bank-balance').dataset.touched;
        document.getElementById('brSoaBalanceHint').textContent = 'No SOA uploaded for this account yet.';
        document.getElementById('field-remarks').value = '';
        document.getElementById('brStatusBanner').style.display = 'none';
        document.getElementById('brLedgerBody').innerHTML = '<tr class="fims-empty"><td colspan="7">Select a Bank and period above.</td></tr>';
        document.getElementById('brSoaLedgerBody').innerHTML = '<tr class="fims-empty"><td colspan="6">No SOA uploaded for this account/period yet.</td></tr>';
        document.getElementById('brDepositsInTransitList').innerHTML = '<li class="br-item-empty">None</li>';
        document.getElementById('brOutstandingChecksList').innerHTML = '<li class="br-item-empty">None</li>';
        currentBankAccountId = null;
        currentReconciliationId = null;
        document.getElementById('brJevPanel').style.display = 'none';
        viewMode = false;
        renderApproval(null);
        dirty = false;
        recompute();
    }

    function recompute() {
        const bookBalance = amtVal('field-book-balance');
        const addUnrecordedDeposit = amtVal('field-add-unrecorded-deposit');
        const addCm = amtVal('field-add-credit-memo');
        const addInt = amtVal('field-add-interest-income');
        const addBookErrorUnder = amtVal('field-add-book-error-under');
        const lessDm = amtVal('field-less-debit-memo');
        const lessWht = amtVal('field-less-withholding-tax');
        const lessBankCharges = amtVal('field-less-bank-charges');
        const lessBookErrorOver = amtVal('field-less-book-error-over');
        // Once the adjusting JEV is posted these items are already inside the ledger balance above — adding
        // them again would double-count them.
        const adjBook = bookBalance + (jevLocked ? 0 : (addUnrecordedDeposit + addCm + addInt + addBookErrorUnder
            - lessDm - lessWht - lessBankCharges - lessBookErrorOver));

        const bankBalance = amtVal('field-bank-balance');
        const addDit = amtVal('field-add-deposit-in-transit');
        const addBankErrorUnder = amtVal('field-add-bank-error-under');
        const lessOc = amtVal('field-less-outstanding-check');
        const lessBankErrorOver = amtVal('field-less-bank-error-over');
        const adjBank = bankBalance + addDit + addBankErrorUnder - lessOc - lessBankErrorOver;

        document.getElementById('calc-adjusted-book').textContent = peso(adjBook);
        document.getElementById('calc-adjusted-bank').textContent = peso(adjBank);

        const banner = document.getElementById('brStatusBanner');
        const reconciled = Math.abs(adjBook - adjBank) < 0.01;
        banner.style.display = 'block';
        banner.className = 'br-status-banner ' + (reconciled ? 'reconciled' : 'unreconciled');
        banner.innerHTML = reconciled
            ? '<i class="fas fa-check-circle mr-1"></i>Reconciled — both reconciled balances match.'
            : '<i class="fas fa-triangle-exclamation mr-1"></i>Unreconciled — difference of ' + peso(Math.abs(adjBook - adjBank)) + '.';

        return { adjBook, adjBank };
    }
    document.querySelectorAll('#brModule .br-recon-col .br-amt').forEach(function (inp) {
        inp.addEventListener('input', recompute);
    });
    document.getElementById('field-bank-balance').addEventListener('input', function () { this.dataset.touched = '1'; });

    // Last day of the 'YYYY-MM' month as 'YYYY-MM-DD'. Built from the parts, not via Date.toISOString(): that
    // converts local midnight to UTC, which in UTC+ zones (e.g. Asia/Manila) lands on the PREVIOUS day and
    // silently dropped every month-end transaction from the ledger (the server's save() uses the right date,
    // so the page and the saved status disagreed).
    function periodToAsOfDate(period) {
        const parts = period.split('-').map(Number);
        const lastDay = new Date(parts[0], parts[1], 0).getDate();
        return period + '-' + String(lastDay).padStart(2, '0');
    }

    function renderItemList(elId, rows, amountKey) {
        const el = document.getElementById(elId);
        if (!rows.length) { el.innerHTML = '<li class="br-item-empty">None</li>'; return; }
        el.innerHTML = rows.map(r =>
            '<li><span>' + escapeHtml(r.reference_no || '') + ' — ' + escapeHtml(r.description || '') + '</span><span class="br-mono">' + peso(r[amountKey]) + '</span></li>'
        ).join('');
    }

    // ── Pairing ───────────────────────────────────────────────────────────
    // "Matched" is a RECORDED pair (a book line ↔ a bank statement line), never a guess from amount/date.
    // The server only suggests a pair when the check numbers are equal; everything else is paired by hand.
    let lastBookRows = []; // book ledger rows of the loaded period
    let lastSoaRows = [];

    function postClear(glId, cleared, soaId) {
        const body = { bank_account_id: currentBankAccountId, gl_id: glId, cleared: cleared };
        if (soaId) body.soa_transaction_id = soaId;
        return fetch(API + '/clear-item', { method: 'POST', headers: jsonHeaders(), body: JSON.stringify(body) })
            .then(r => r.json())
            .then(function (json) {
                if (!json || !json.success) { toast((json && json.message) || 'Could not update.', true); }
                else if (json.data && json.data.warning) { toast(json.data.warning, true); }
                if (json && json.success) dirty = true; // ticking/pairing changes what Save will record
                loadLedger(currentBankAccountId, document.getElementById('field-period').value);
            })
            .catch(() => toast('Could not reach the server.', true));
    }

    function renderSoaLedger(soaRows) {
        const tbody = document.getElementById('brSoaLedgerBody');
        lastSoaRows = soaRows || [];
        if (!soaRows || !soaRows.length) {
            tbody.innerHTML = '<tr class="fims-empty"><td colspan="6">No SOA uploaded for this account/period yet.</td></tr>';
            return;
        }
        tbody.innerHTML = soaRows.map(function (r) {
            const warn = r.amount_mismatch ? '<span class="br-soa-tag br-soa-tag-manual" title="The book and bank amounts differ">amount differs</span>' : '';
            let matchCell;
            if (r.matched) {
                matchCell = '<input type="checkbox" checked class="br-soa-tick" data-soa-id="' + r.soa_transaction_id + '" title="Untick to un-match"><span class="fims-badge fims-badge-green">Matched</span>' + warn;
            } else if (r.suggested_gl_id) {
                matchCell = '<input type="checkbox" class="br-soa-tick" data-soa-id="' + r.soa_transaction_id + '" title="Tick to accept the suggested pair"><span class="fims-badge fims-badge-gray">Unmatched</span>' +
                    '<span class="br-match-ref">same check no. as ' + escapeHtml(r.suggested_reference_no || '') + '</span>' + warn;
            } else {
                matchCell = '<input type="checkbox" class="br-soa-tick" data-soa-id="' + r.soa_transaction_id + '" title="Tick to pair with a book ledger line"><span class="fims-badge fims-badge-gray">Unmatched</span>';
            }
            return '<tr class="' + (r.matched ? '' : 'br-row-uncleared') + '">' +
                '<td>' + escapeHtml(r.transaction_date) + '</td>' +
                '<td class="fims-col-mono">' + escapeHtml(r.check_no || '') + '</td>' +
                '<td>' + escapeHtml(r.description || '') + '</td>' +
                '<td class="text-right br-mono">' + (r.debit_amount > 0 ? peso(r.debit_amount) : '') + '</td>' +
                '<td class="text-right br-mono">' + (r.credit_amount > 0 ? peso(r.credit_amount) : '') + '</td>' +
                '<td class="text-center br-match-cell">' + matchCell + '</td>' +
                '</tr>';
        }).join('');

        if (approvalLocked) tbody.querySelectorAll('.br-soa-tick').forEach(function (cb) { cb.disabled = true; cb.title = 'Locked — return the reconciliation to Draft to change it'; });
        tbody.querySelectorAll('.br-soa-tick').forEach(function (cb) {
            cb.addEventListener('change', function () {
                const soa = lastSoaRows.find(s => String(s.soa_transaction_id) === this.dataset.soaId);
                if (!soa) return;
                if (!this.checked) {                                   // un-match
                    if (soa.matched_gl_id) { this.disabled = true; postClear(soa.matched_gl_id, false, null); }
                    return;
                }
                if (soa.suggested_gl_id) {                             // accept the check-number suggestion
                    this.disabled = true;
                    postClear(soa.suggested_gl_id, true, soa.soa_transaction_id);
                    return;
                }
                this.checked = false;                                  // otherwise the user picks the book line
                openPicker(soa);
            });
        });
    }

    // ── Picker: choose the book line a bank line belongs to ──
    let pickSoa = null;
    function pickCandidates(soa, includeDifferent) {
        const isDeposit = soa.credit_amount > 0;                       // bank credit pairs with a book debit
        const amt = isDeposit ? soa.credit_amount : soa.debit_amount;
        return lastBookRows
            .filter(g => g.soa_id == null && (isDeposit ? g.debit > 0 : g.credit > 0))
            .map(g => ({ g: g, same: Math.abs((isDeposit ? g.debit : g.credit) - amt) < 0.01 }))
            .filter(c => includeDifferent || c.same)
            .sort((a, b) => (b.same - a.same) || a.g.posting_date.localeCompare(b.g.posting_date));
    }
    function renderPicker() {
        const list = document.getElementById('brPickList');
        const incl = document.getElementById('brPickAll').checked;
        const cands = pickCandidates(pickSoa, incl);
        const isDeposit = pickSoa.credit_amount > 0;
        list.innerHTML = cands.length ? cands.map(function (c) {
            const a = isDeposit ? c.g.debit : c.g.credit;
            return '<label class="br-pick-item"><input type="radio" name="brPick" value="' + c.g.gl_id + '">' +
                '<span>' + escapeHtml(c.g.posting_date) + ' · <strong>' + escapeHtml(c.g.reference_no || '') + '</strong> · ' + escapeHtml(c.g.description || '') + '</span>' +
                '<span class="br-mono">' + peso(a) + (c.same ? '' : ' <span class="br-soa-tag br-soa-tag-manual">differs</span>') + '</span></label>';
        }).join('') : '<p class="br-hint" style="padding:8px">No unpaired book line with this amount. Tick “show different amounts” to pick one anyway.</p>';
    }
    function openPicker(soa) {
        pickSoa = soa;
        const amt = soa.credit_amount > 0 ? soa.credit_amount : soa.debit_amount;
        document.getElementById('brPickTitle').textContent = soa.transaction_date + ' · ' + (soa.description || '') + ' · ' + peso(amt);
        document.getElementById('brPickAll').checked = false;
        renderPicker();
        openModal('m-br-pick');
    }
    document.getElementById('brPickAll').addEventListener('change', renderPicker);
    document.getElementById('brPickOk').addEventListener('click', function () {
        const sel = document.querySelector('#brPickList input[name="brPick"]:checked');
        if (!sel) { toast('Select the book line it belongs to.', true); return; }
        closeModal('m-br-pick');
        postClear(sel.value, true, pickSoa.soa_transaction_id);
    });

    function loadLedger(bankAccountId, period) {
        if (!bankAccountId || !period) return;
        currentBankAccountId = bankAccountId;
        // `period` is the To month; the From month (blank = same month) widens the ledger window to a range.
        const fromPeriod = document.getElementById('field-period-from').value || period;
        if (fromPeriod > period) { toast('The From month cannot be after the To month.', true); return; }
        const asOfDate = periodToAsOfDate(period);
        const periodStart = fromPeriod + '-01';
        fetch(API + '/ledger?bank_account_id=' + encodeURIComponent(bankAccountId) + '&period_start=' + periodStart + '&as_of_date=' + asOfDate, { headers: authHeaders() })
            .then(r => r.json())
            .then(function (json) {
                if (!json || !json.success) { toast((json && json.message) || 'Could not load the ledger.', true); return; }
                const d = json.data;
                const tbody = document.getElementById('brLedgerBody');

                if (!d.has_gl_account) {
                    setAmt('field-book-balance', 0);
                    document.getElementById('field-book-balance').readOnly = false;
                    tbody.innerHTML = '<tr class="fims-empty"><td colspan="7">This bank account has no GL account tagged yet — enter the Book Balance manually.</td></tr>';
                    lastBookRows = [];
                    renderSoaLedger(d.soa_rows);
                    renderItemList('brDepositsInTransitList', [], 'debit');
                    renderItemList('brOutstandingChecksList', [], 'credit');
                    setAmt('field-add-deposit-in-transit', 0);
                    setAmt('field-less-outstanding-check', 0);
                    recompute();
                    return;
                }

                setAmt('field-book-balance', d.ending_balance);
                document.getElementById('field-book-balance').readOnly = true;

                let rowsHtml = '<tr><td colspan="3"><strong>Beginning Balance</strong></td><td class="text-right br-mono"></td><td class="text-right br-mono"></td><td class="text-right br-mono"><strong>' + peso(d.beginning_balance) + '</strong></td><td></td></tr>';
                if (!d.rows.length) {
                    rowsHtml += '<tr class="fims-empty"><td colspan="7">No transactions posted for this period yet.</td></tr>';
                } else {
                    rowsHtml += d.rows.map(function (r) {
                        let badge = '';
                        if (r.cleared && r.soa_matched) {
                            badge = '<span class="br-soa-tag br-soa-tag-soa" title="Paired with a bank statement line">paired</span>';
                        } else if (r.cleared) {
                            badge = '<span class="br-soa-tag br-soa-tag-manual" title="Cleared by you with no bank statement line paired">no bank line</span>';
                        } else if (r.suggested_soa_id) {
                            badge = '<span class="br-soa-tag br-soa-tag-soa" title="A bank line carries the same check number — tick to pair it">chq no. match</span>';
                        }
                        if (r.amount_mismatch) {
                            badge += '<span class="br-soa-tag br-soa-tag-manual" title="The book and bank amounts differ">amount differs</span>';
                        }
                        return '<tr class="' + (r.cleared ? '' : 'br-row-uncleared') + '">' +
                            '<td>' + escapeHtml(r.posting_date) + '</td>' +
                            '<td class="fims-col-mono">' + escapeHtml(r.reference_no || '') + '</td>' +
                            '<td>' + escapeHtml(r.description || '') + '</td>' +
                            '<td class="text-right br-mono">' + (r.debit > 0 ? peso(r.debit) : '') + '</td>' +
                            '<td class="text-right br-mono">' + (r.credit > 0 ? peso(r.credit) : '') + '</td>' +
                            '<td class="text-right br-mono">' + peso(r.balance) + '</td>' +
                            '<td class="text-center"><input type="checkbox" data-gl-id="' + r.gl_id + '" ' + (r.cleared ? 'checked' : '') + '>' + badge + '</td>' +
                            '</tr>';
                    }).join('');
                }
                tbody.innerHTML = rowsHtml;
                if (approvalLocked) tbody.querySelectorAll('[data-gl-id]').forEach(function (cb) { cb.disabled = true; cb.title = 'Locked — return the reconciliation to Draft to change it'; });
                tbody.querySelectorAll('[data-gl-id]').forEach(function (cb) {
                    cb.addEventListener('change', function () {
                        const glId = this.dataset.glId;
                        const cleared = this.checked;
                        const row = lastBookRows.find(g => String(g.gl_id) === String(glId));
                        this.disabled = true;
                        // ticking pairs it with the bank line that carries the same check number (if any);
                        // otherwise it is cleared with no bank line paired — pair it from the bank side.
                        postClear(glId, cleared, cleared && row ? row.suggested_soa_id : null);
                    });
                });

                lastBookRows = d.rows;
                renderSoaLedger(d.soa_rows);
                renderItemList('brDepositsInTransitList', d.outstanding_deposits, 'debit');
                renderItemList('brOutstandingChecksList', d.outstanding_checks, 'credit');
                setAmt('field-add-deposit-in-transit', d.outstanding_deposits.reduce((s, r) => s + r.debit, 0));
                setAmt('field-less-outstanding-check', d.outstanding_checks.reduce((s, r) => s + r.credit, 0));

                const soaHint = document.getElementById('brSoaBalanceHint');
                const bankBalanceField = document.getElementById('field-bank-balance');
                if (d.soa_bank_balance !== null) {
                    soaHint.textContent = 'Per uploaded SOA: ' + peso(d.soa_bank_balance) + ' as of ' + d.soa_as_of_date + '.';
                    if (!bankBalanceField.dataset.touched) { setAmt('field-bank-balance', d.soa_bank_balance); }
                } else {
                    soaHint.textContent = 'No SOA uploaded for this account yet — enter the Bank Balance manually.';
                }
                recompute();
            })
            .catch(() => toast('Could not reach the server.', true));
    }
    document.getElementById('field-bank-account-id').addEventListener('change', function () {
        loadLedger(this.value, document.getElementById('field-period').value);
    });
    // From follows To until the user picks a From month by hand (then it's a range). If To is moved before From,
    // From is pulled back to To so the range is never inverted.
    document.getElementById('field-period').addEventListener('change', function () {
        const from = document.getElementById('field-period-from');
        if (!from.dataset.touched || !from.value || from.value > this.value) { from.value = this.value; }
        loadLedger(document.getElementById('field-bank-account-id').value, this.value);
    });
    document.getElementById('field-period-from').addEventListener('change', function () {
        this.dataset.touched = '1';
        const to = document.getElementById('field-period');
        if (!to.value || this.value > to.value) { to.value = this.value; }
        loadLedger(document.getElementById('field-bank-account-id').value, to.value);
    });

    function fillReconFields(d) {
        renderApproval(d.approval); // first, so the lock is known when the ledger renders its ticks
        dirty = false;
        document.getElementById('field-bank-account-id').value = d.bank_account_id;
        document.getElementById('field-bank-account-id').disabled = true; // editing an existing reconciliation — the bank account is fixed, changing it would silently start a different record
        document.getElementById('field-period').value = String(d.period_year) + '-' + String(d.period_month).padStart(2, '0');
        // period_start NULL (saved before ranges existed) = a single month, so From = To
        const fromEl = document.getElementById('field-period-from');
        fromEl.value = d.period_start ? String(d.period_start).slice(0, 7) : document.getElementById('field-period').value;
        if (fromEl.value !== document.getElementById('field-period').value) { fromEl.dataset.touched = '1'; }
        setAmt('field-add-unrecorded-deposit', d.add_unrecorded_deposit);
        setAmt('field-add-credit-memo', d.add_credit_memo);
        setAmt('field-add-interest-income', d.add_interest_income);
        setAmt('field-add-book-error-under', d.add_book_error_under);
        setAmt('field-less-debit-memo', d.less_debit_memo);
        setAmt('field-less-withholding-tax', d.less_withholding_tax);
        setAmt('field-less-bank-charges', d.less_bank_charges);
        setAmt('field-less-book-error-over', d.less_book_error_over);
        setAmt('field-add-bank-error-under', d.add_bank_error_under);
        setAmt('field-less-bank-error-over', d.less_bank_error_over);
        setAmt('field-bank-balance', d.bank_balance);
        document.getElementById('field-bank-balance').dataset.touched = '1'; // preserve the saved figure — don't let loadLedger() overwrite it with the live SOA balance
        document.getElementById('field-remarks').value = d.remarks || '';
        currentReconciliationId = d.reconciliation_id;
        loadLedger(d.bank_account_id, document.getElementById('field-period').value);
        // Also in view mode: it's what sets jevLocked when the adjusting JEV is already POSTED, so the
        // Reconciled Balance doesn't count the Per Books Add/Less items twice (they're in the ledger
        // balance already). View mode just never shows the Post form (see loadJevPanel).
        loadJevPanel(currentReconciliationId);
    }

    // bankAccountId: pre-select the Bank dropdown (new or edit alike).
    // reconciliationId: when given (the row already has a saved reconciliation), loads and
    // pre-fills EVERY saved field — otherwise "Edit" would silently reset Bank Balance and every
    // adjustment back to 0, discarding what was entered before.
    // view = true: read-only look at a saved reconciliation (no editing, ticking, saving or sign-offs).
    function openReconModal(bankAccountId, reconciliationId, view) {
        clearReconModal();
        viewMode = !!view && !!reconciliationId;
        if (reconciliationId) {
            fetch(API + '/' + reconciliationId, { headers: authHeaders() })
                .then(r => r.json())
                .then(function (json) {
                    if (!json || !json.success) { toast((json && json.message) || 'Could not load this reconciliation.', true); return; }
                    fillReconFields(json.data);
                    openModal('m-br-recon');
                })
                .catch(() => toast('Could not reach the server.', true));
            return;
        }
        if (bankAccountId) {
            document.getElementById('field-bank-account-id').value = bankAccountId;
            document.getElementById('field-bank-account-id').disabled = true; // opened against a specific row (Reconcile) — bank is fixed, same as Edit
            const now = new Date();
            document.getElementById('field-period').value = now.getFullYear() + '-' + String(now.getMonth() + 1).padStart(2, '0'); // local month, not UTC
            document.getElementById('field-period-from').value = document.getElementById('field-period').value;
            loadLedger(bankAccountId, document.getElementById('field-period').value);
        }
        openModal('m-br-recon');
    }
    document.getElementById('brAddBtn').addEventListener('click', function () { openReconModal(null, null); });

    // ── Adjusting Journal Entry Voucher panel ──────────────────────────
    let jevBooksLoaded = false;
    function loadJevBooks() {
        if (jevBooksLoaded) return Promise.resolve();
        jevBooksLoaded = true;
        return fetch('/api/books/all', { headers: authHeaders() })
            .then(r => r.json())
            .then(function (json) {
                const rows = (json && json.data) ? json.data : [];
                document.getElementById('field-jev-book').innerHTML = rows.map(b => '<option value="' + b.book_id + '">' + escapeHtml(b.name) + '</option>').join('');
            })
            .catch(() => {});
    }

    function jevAccountCellHtml(itemKey, defaultAccount, defaultTitle) {
        const val = defaultAccount || '';
        const shown = val ? (defaultTitle ? val + ' — ' + defaultTitle : val) : '';
        return '<div class="br-jev-account-cell">' +
            '<input type="hidden" class="jev-account-code" data-item="' + itemKey + '" value="' + escapeHtml(val) + '">' +
            '<input type="text" class="fims-input fims-input-sm br-jev-account-search" data-item="' + itemKey + '" placeholder="Search GL account…" value="' + escapeHtml(shown) + '">' +
            '<div class="br-jev-account-dropdown"></div>' +
            '</div>';
    }

    // Open the suggestion list below the field, or ABOVE it when the modal body doesn't have room underneath
    // (the contra rows sit at the bottom of the modal, so a downward list ran off the edge and needed scrolling).
    function placeJevDropdown(input, dropdown) {
        const body = input.closest('.fims-modal-body');
        if (!body) return;
        const bodyRect = body.getBoundingClientRect(), inRect = input.getBoundingClientRect();
        const below = bodyRect.bottom - inRect.bottom - 8, above = inRect.top - bodyRect.top - 8;
        const up = below < 180 && above > below;
        dropdown.classList.toggle('up', up);
        dropdown.style.maxHeight = Math.max(110, Math.min(260, up ? above : below)) + 'px';
    }

    function bindJevAccountSearch(input) {
        let timer;
        const wrap = input.closest('.br-jev-account-cell');
        const dropdown = wrap.querySelector('.br-jev-account-dropdown');
        const hidden = wrap.querySelector('.jev-account-code');
        input.addEventListener('input', function () {
            hidden.value = ''; // typing invalidates the previously picked/defaulted code until a suggestion is clicked
            const q = input.value.trim();
            clearTimeout(timer);
            if (!q) { dropdown.style.display = 'none'; return; }
            timer = setTimeout(function () {
                fetch('/api/accounting/coa/search?q=' + encodeURIComponent(q) + '&limit=15', { headers: authHeaders() })
                    .then(r => r.json())
                    .then(function (json) {
                        const rows = (json && json.data) ? json.data : [];
                        if (!rows.length) {
                            dropdown.innerHTML = '<div class="br-jev-account-item">No matches.</div>';
                            dropdown.style.display = 'block';
                            placeJevDropdown(input, dropdown);
                            return;
                        }
                        dropdown.innerHTML = rows.map(a =>
                            '<div class="br-jev-account-item" data-code="' + escapeHtml(a.account_code) + '" data-title="' + escapeHtml(a.account_title) + '"><strong>' + escapeHtml(a.account_code) + '</strong> — ' + escapeHtml(a.account_title) + '</div>'
                        ).join('');
                        dropdown.style.display = 'block';
                        placeJevDropdown(input, dropdown);
                        dropdown.querySelectorAll('.br-jev-account-item[data-code]').forEach(function (item) {
                            item.addEventListener('click', function () {
                                hidden.value = this.dataset.code;
                                input.value = this.dataset.code + ' — ' + this.dataset.title;
                                dropdown.style.display = 'none';
                            });
                        });
                    })
                    .catch(() => {});
            }, 300);
        });
        document.addEventListener('click', function (e) { if (!wrap.contains(e.target)) dropdown.style.display = 'none'; });
    }

    // ── Create-JEV modal (row Actions > Create JEV) ─────────────────────
    // Opens once a reconciliation has been Submitted. jevModalReconId is the reconciliation it posts for —
    // deliberately separate from currentReconciliationId (that one belongs to the Edit/View modal).
    let jevModalReconId = null;

    function postAdjustingJevRequest(reconId, bookId, contraAccounts) {
        return fetch(API + '/' + reconId + '/post-jev', {
            method: 'POST', headers: jsonHeaders(),
            body: JSON.stringify({ book_id: bookId, contra_accounts: contraAccounts }),
        })
            .then(r => r.json())
            .then(function (json) {
                if (!json || !json.success) { toast((json && json.message) || 'Could not post the adjusting JEV.', true); return; }
                // Created and SUBMITTED for review — not posted. (submitted:false = created as a Draft but the submit step failed.)
                toast(json.data.message || ('Adjusting JEV ' + json.data.jev_no + ' submitted for review.'), !json.data.submitted);
                closeModal('m-br-jev');
                loadList(); // the row now has its JEV, so "Create JEV" drops out of its Actions menu
            })
            .catch(() => toast('Could not reach the server.', true));
    }

    // Render the entry the way the Journal Entry Voucher shows it: the bank's Cash line first (one net line),
    // then one line per Per Books item against its contra account. Add items credit the contra / Less items
    // debit it; Cash takes the net — same as postAdjustingJev().
    function renderJevEntry(d) {
        const tbody = document.getElementById('brJevItemsBody');
        let netCash = 0, totalDr = 0, totalCr = 0;
        d.items.forEach(it => { netCash += (it.side === 'add' ? 1 : -1) * Number(it.amount); });
        netCash = Math.round(netCash * 100) / 100;
        const amtCell = v => '<td class="text-right br-mono">' + (v > 0 ? peso(v) : '') + '</td>';
        let html = '';
        if (netCash !== 0) {
            const cash = d.cash_account || {};
            const cashDr = netCash > 0 ? netCash : 0, cashCr = netCash < 0 ? -netCash : 0;
            totalDr += cashDr; totalCr += cashCr;
            html += '<tr><td>' + (cash.code ? '<strong>' + escapeHtml(cash.code) + '</strong> — ' + escapeHtml(cash.title || '') : '<span class="text-danger">No GL account tagged to this bank account</span>') + '</td>' +
                '<td>' + escapeHtml(d.cash_particulars || 'Cash in Bank') + '</td>' + amtCell(cashDr) + amtCell(cashCr) + '</tr>';
        }
        d.items.forEach(function (it) {
            const dr = it.side === 'less' ? Number(it.amount) : 0, cr = it.side === 'add' ? Number(it.amount) : 0;
            totalDr += dr; totalCr += cr;
            html += '<tr><td>' + jevAccountCellHtml(it.key, it.default_account, it.default_account_title) + '</td>' +
                '<td>' + escapeHtml(it.label) + '</td>' + amtCell(dr) + amtCell(cr) + '</tr>';
        });
        tbody.innerHTML = html;
        document.getElementById('brJevItemsFoot').innerHTML =
            '<tr><td colspan="2" class="text-right">Total</td><td class="text-right br-mono">' + peso(totalDr) + '</td><td class="text-right br-mono">' + peso(totalCr) + '</td></tr>';
        tbody.querySelectorAll('.br-jev-account-search').forEach(bindJevAccountSearch);
    }

    // One step along the adjusting JEV's review chain; the server decides the next status and who may take it.
    function advanceJev(reconId) {
        fetch(API + '/' + reconId + '/jev-advance', { method: 'POST', headers: jsonHeaders(), body: '{}' })
            .then(r => r.json())
            .then(function (json) {
                if (!json || !json.success) { toast((json && json.message) || 'Could not move the adjusting JEV to the next step.', true); return; }
                toast(json.data.message || 'Adjusting JEV updated.');
                loadList();
            })
            .catch(() => toast('Could not reach the server.', true));
    }

    function openJevModal(reconId) {
        fetch(API + '/' + reconId + '/jev-preview', { headers: authHeaders() })
            .then(r => r.json())
            .then(function (json) {
                if (!json || !json.success) { toast((json && json.message) || 'Could not load the adjusting JEV preview.', true); return; }
                const d = json.data;
                if (d.already_posted) { toast('This reconciliation already has adjusting JEV ' + d.jev_no + '.', true); loadList(); return; }
                if (!d.items.length) { toast('Nothing to create — every Per Books Add/Less amount is zero.', true); return; }
                if (d.status !== 'RECONCILED') { toast('Unreconciled — the Adjusted Book and Adjusted Bank balances must match first.', true); return; }
                jevModalReconId = reconId;
                document.getElementById('brJevModalSub').textContent = d.period_label ? ('Bank Reconciliation — ' + d.period_label) : '';
                renderJevEntry(d);
                loadJevBooks().then(function () { openModal('m-br-jev'); });
            })
            .catch(() => toast('Could not reach the server.', true));
    }

    // Edit/View: only reports an adjusting JEV that already exists, and — when it is POSTED — locks the Per
    // Books Add/Less fields so the Reconciled Balance doesn't count them twice (they're in the ledger already).
    function loadJevPanel(reconciliationId) {
        const panel = document.getElementById('brJevPanel');
        const alreadyEl = document.getElementById('brJevAlreadyPosted');
        panel.style.display = 'none';
        alreadyEl.style.display = 'none';
        setJevLocked(false); // re-evaluated below once we know whether the JEV is POSTED
        if (!reconciliationId) return;

        fetch(API + '/' + reconciliationId + '/jev-preview', { headers: authHeaders() })
            .then(r => r.json())
            .then(function (json) {
                if (!json || !json.success || !json.data.already_posted) return;
                const d = json.data;
                panel.style.display = 'block';
                alreadyEl.style.display = 'flex';
                const posted = d.jev_status === 'POSTED';
                setJevLocked(posted);
                // Same deep link Collections uses: opens this voucher on the Journal Entry Vouchers page
                // (DRAFT in the editable form, anything else in the print view).
                const viewUrl = 'JournalEntryVoucher?view_jev=' + encodeURIComponent(d.jev_id) + '&status=' + encodeURIComponent(d.jev_status || '');
                alreadyEl.innerHTML = '<span><i class="fas fa-check-circle mr-1"></i>Adjusting JEV <strong>' + escapeHtml(d.jev_no) + '</strong> '
                    + (posted ? 'posted to the General Ledger' : ('created (status: ' + escapeHtml(d.jev_status || 'unknown') + ')')) + ' for this reconciliation.</span>'
                    + '<a href="' + viewUrl + '" class="fims-btn fims-btn-outline fims-btn-sm" id="brViewJevBtn"><i class="fas fa-eye mr-1"></i>View</a>';
            })
            .catch(() => toast('Could not reach the server.', true));
    }

    document.getElementById('brPostJevBtn').addEventListener('click', function () {
        if (!jevModalReconId) return;
        const bookId = document.getElementById('field-jev-book').value;
        if (!bookId) { toast('Select a Book.', true); return; }
        const contraAccounts = {};
        document.querySelectorAll('#brJevItemsBody .jev-account-code').forEach(function (hidden) {
            if (hidden.value) contraAccounts[hidden.dataset.item] = hidden.value;
        });

        this.disabled = true;
        postAdjustingJevRequest(jevModalReconId, bookId, contraAccounts)
            .finally(() => { document.getElementById('brPostJevBtn').disabled = false; });
    });

    // Save as Draft (thenSubmit = false), or Submit (true): save, then mark it Prepared so it enters the review chain.
    function saveRecon(thenSubmit) {
        const bankAccountId = document.getElementById('field-bank-account-id').value;
        const period = document.getElementById('field-period').value;
        if (!bankAccountId) { toast('Select a Bank.', true); return; }
        if (!period) { toast('Select the reconciliation month.', true); return; }
        const fromPeriod = document.getElementById('field-period-from').value || period;
        if (fromPeriod > period) { toast('The From month cannot be after the To month.', true); return; }
        const [year, month] = period.split('-').map(Number);
        const [fromYear, fromMonth] = fromPeriod.split('-').map(Number);

        const payload = {
            bank_account_id: bankAccountId,
            period_year: year,
            period_month: month,
            period_from_year: fromYear,
            period_from_month: fromMonth,
            book_balance: amtVal('field-book-balance'),
            add_unrecorded_deposit: amtVal('field-add-unrecorded-deposit'),
            add_credit_memo: amtVal('field-add-credit-memo'),
            add_interest_income: amtVal('field-add-interest-income'),
            add_book_error_under: amtVal('field-add-book-error-under'),
            less_debit_memo: amtVal('field-less-debit-memo'),
            less_withholding_tax: amtVal('field-less-withholding-tax'),
            less_bank_charges: amtVal('field-less-bank-charges'),
            less_book_error_over: amtVal('field-less-book-error-over'),
            bank_balance: amtVal('field-bank-balance'),
            add_bank_error_under: amtVal('field-add-bank-error-under'),
            less_bank_error_over: amtVal('field-less-bank-error-over'),
            remarks: document.getElementById('field-remarks').value.trim(),
        };

        setSaveButtons(true);
        fetch(API + '/save', { method: 'POST', headers: jsonHeaders(), body: JSON.stringify(payload) })
            .then(r => r.json())
            .then(function (json) {
                if (!json || !json.success) { toast((json && json.message) || 'Save failed.', true); return null; }
                currentReconciliationId = json.data.reconciliation_id;
                dirty = false;
                document.getElementById('field-bank-account-id').disabled = true; // now an existing record
                loadJevPanel(currentReconciliationId); // stay open so Add/Less amounts can be posted as a JEV right away
                if (!thenSubmit) {
                    toast(json.data.approval_reset ? 'Saved as draft — the Prepared sign-off was cleared because the reconciliation changed.' : 'Saved as draft.');
                    loadList();
                    return refreshApproval(currentReconciliationId);
                }
                // Submit: the draft is saved; now mark it Prepared (the server checks it is Reconciled and who may prepare).
                return fetch(API + '/' + currentReconciliationId + '/workflow', { method: 'POST', headers: jsonHeaders(), body: JSON.stringify({ action: 'prepare' }) })
                    .then(r => r.json())
                    .then(function (w) {
                        if (w && w.success) { renderApproval(w.data.approval); toast('Submitted — marked as Prepared, ready for review.'); return null; }
                        toast('Saved as draft, but not submitted: ' + ((w && w.message) || 'it could not be marked Prepared.'), true);
                        return refreshApproval(currentReconciliationId);
                    })
                    .then(() => loadList());
            })
            .catch(() => toast('Could not reach the server.', true))
            .finally(() => setSaveButtons(false));
    }
    function setSaveButtons(busy) {
        ['brSaveBtn', 'brSubmitBtn'].forEach(function (id) { document.getElementById(id).disabled = busy || approvalLocked; });
    }
    document.getElementById('brSaveBtn').addEventListener('click', () => saveRecon(false));
    document.getElementById('brSubmitBtn').addEventListener('click', () => saveRecon(true));

    // ── Print: the official "Bank Reconciliation Statement" layout ──
    // Built in the browser from the figures currently on the worksheet and handed to the print dialog
    // (choose "Save as PDF" there for a file). Less items print in parentheses; zero lines print as "-".
    // From the open worksheet (current on-screen figures).
    function printRecon() {
        const bankId = document.getElementById('field-bank-account-id').value;
        const period = document.getElementById('field-period').value;
        if (!bankId || !period) { toast('Select a Bank and period first.', true); return; }
        if (viewMode && currentReconciliationId) { printSaved(currentReconciliationId); return; } // exactly the saved figures
        const t = recompute();
        printStatement({ bankId: bankId, period: period, locked: jevLocked, adjBook: t.adjBook, adjBank: t.adjBank, v: amtVal, approval: approval });
    }

    // From the listing: the SAVED reconciliation (no need to open the worksheet).
    const SAVED_COL = {
        'field-book-balance': 'book_balance', 'field-bank-balance': 'bank_balance',
        'field-add-unrecorded-deposit': 'add_unrecorded_deposit', 'field-add-credit-memo': 'add_credit_memo',
        'field-add-interest-income': 'add_interest_income', 'field-add-book-error-under': 'add_book_error_under',
        'field-add-deposit-in-transit': 'add_deposit_in_transit', 'field-add-bank-error-under': 'add_bank_error_under',
        'field-less-debit-memo': 'less_debit_memo', 'field-less-withholding-tax': 'less_withholding_tax',
        'field-less-bank-charges': 'less_bank_charges', 'field-less-book-error-over': 'less_book_error_over',
        'field-less-outstanding-check': 'less_outstanding_check', 'field-less-bank-error-over': 'less_bank_error_over',
    };
    function printSaved(reconciliationId) {
        Promise.all([
            fetch(API + '/' + reconciliationId, { headers: authHeaders() }).then(r => r.json()),
            fetch(API + '/' + reconciliationId + '/jev-preview', { headers: authHeaders() }).then(r => r.json()).catch(() => null),
        ]).then(function (res) {
            const json = res[0], jev = res[1];
            if (!json || !json.success) { toast((json && json.message) || 'Could not load this reconciliation.', true); return; }
            const d = json.data;
            printStatement({
                bankId: d.bank_account_id,
                period: String(d.period_year) + '-' + String(d.period_month).padStart(2, '0'),
                locked: !!(jev && jev.success && jev.data && jev.data.already_posted && jev.data.jev_status === 'POSTED'),
                adjBook: Number(d.adjusted_book_balance || 0),
                adjBank: Number(d.adjusted_bank_balance || 0),
                v: id => Number(d[SAVED_COL[id]] || 0),
                approval: d.approval,
            });
        }).catch(() => toast('Could not reach the server.', true));
    }

    // Builds the statement from o = { bankId, period 'YYYY-MM', locked, adjBook, adjBank, v(fieldId) → amount }.
    function printStatement(o) {
        const amtVal = o.v; // same field-id lookups as the worksheet, but answered from o
        const bank = bankAccounts.find(a => String(a.bank_account_id) === String(o.bankId)) || {};
        const asAt = new Date(periodToAsOfDate(o.period) + 'T00:00:00')
            .toLocaleDateString('en-US', { year: 'numeric', month: 'long', day: 'numeric' }).toUpperCase();
        const t = { adjBook: o.adjBook, adjBank: o.adjBank };
        // sign-offs: the signer's name / position / date print once that step has been done
        const ap = o.approval || {};
        const sig = (c) => '<div class="u">Signature over Printed Name</div>Name' + (c ? ': ' + escapeHtml(c.name) : '') +
            '<br>Position' + (c && c.position ? ': ' + escapeHtml(c.position) : '') + (c ? '<br>Date: ' + escapeHtml(String(c.at).slice(0, 10)) : '');
        const add = (id) => amtVal(id), less = (id) => amtVal(id);
        // negatives print in parentheses, like the Less lines
        const neg = (n) => n < 0 ? '(' + peso(Math.abs(n)) + ')' : peso(n);
        const f = (n) => n === 0 ? '-' : neg(n);
        const l = (n) => n === 0 ? '-' : '(' + peso(n) + ')';
        const pesoSign = (n) => '&#8369; ' + neg(n);
        const row = (label, books, bankv, cls) => '<tr class="' + (cls || '') + '"><td class="lbl">' + label + '</td><td class="amt">' + (books == null ? '' : books) + '</td><td class="amt">' + (bankv == null ? '' : bankv) + '</td></tr>';
        const locked = o.locked; // posted adjusting JEV: the Per Books Add/Less are already inside the ledger balance
        const pb = (id, isLess) => locked ? '-' : (isLess ? l(less(id)) : f(add(id)));

        const body =
            row('Unreconciled Balances', pesoSign(amtVal('field-book-balance')), pesoSign(amtVal('field-bank-balance')), 'strong') +
            '<tr class="gap"><td colspan="3"></td></tr>' +
            row('Add:&nbsp;&nbsp;Unrecorded Deposits', pb('field-add-unrecorded-deposit'), null) +
            row('<span class="i1">Unrecorded Credit Memo</span>', pb('field-add-credit-memo'), null) +
            row('<span class="i1">Unrecorded Interest Income</span>', pb('field-add-interest-income'), null) +
            row('<span class="i1">Book Error (under recording of deposits / misposting in the subsidiary ledgers)</span>', pb('field-add-book-error-under'), null) +
            row('<span class="i1">Deposit in Transit</span>', null, f(add('field-add-deposit-in-transit'))) +
            row('<span class="i1">Bank Error (under validation of deposits)</span>', null, f(add('field-add-bank-error-under'))) +
            '<tr class="gap"><td colspan="3"></td></tr>' +
            row('Less: Unrecorded Debit Memo', pb('field-less-debit-memo', true), null) +
            row('<span class="i1">Unrecorded Withholding Tax</span>', pb('field-less-withholding-tax', true), null) +
            row('<span class="i1">Unrecorded Bank Charges/Cost of Checkbooks</span>', pb('field-less-bank-charges', true), null) +
            row('<span class="i1">Book Error (over recording of deposits / misposting in the subsidiary ledgers)</span>', pb('field-less-book-error-over', true), null) +
            row('<span class="i1">Outstanding Checks</span>', null, l(less('field-less-outstanding-check'))) +
            row('<span class="i1">Bank Error (over validation of deposits)</span>', null, l(less('field-less-bank-error-over'))) +
            '<tr class="total"><td class="lbl">Reconciled Balances</td><td class="amt">' + pesoSign(t.adjBook) + '</td><td class="amt">' + pesoSign(t.adjBank) + '</td></tr>';

        const html = '<!doctype html><html><head><meta charset="utf-8"><title>Bank Reconciliation Statement</title><style>' +
            '@page{size:A4;margin:18mm 16mm}body{font-family:Arial,Helvetica,sans-serif;font-size:11pt;color:#000;margin:0}' +
            '.hd{text-align:center;font-weight:bold;line-height:1.35;margin-bottom:28px}' +
            'table{width:100%;border-collapse:collapse}th{text-align:right;text-decoration:underline;font-weight:bold;padding:0 6px 4px}' +
            'td{padding:2px 6px;vertical-align:bottom}td.lbl{width:56%}td.amt{width:22%;text-align:right;white-space:nowrap}' +
            '.i1{display:inline-block;padding-left:34px}.strong td{font-weight:normal}.gap td{height:12px}' +
            '.total td{font-weight:bold;border-top:1px solid #000;padding-top:4px}.total td.lbl{border-top:none}' +
            '.total td.amt{border-bottom:3px double #000}' +
            '.sig{display:flex;gap:60px;margin-top:70px}.sig>div{flex:1}.sig .u{text-decoration:underline;margin-top:34px}' +
            '.cc{margin-top:46px;width:50%}.cc .u{text-decoration:underline;margin-top:34px}' +
            '</style></head><body>' +
            '<div class="hd">BANK RECONCILIATION STATEMENT<br>NATIONAL HOUSING AUTHORITY<br>' + escapeHtml((bank.account_number || '').toUpperCase()) + '<br>' + escapeHtml((bank.account_name || '').toUpperCase()) + '<br>AS AT ' + asAt + '</div>' +
            '<table><thead><tr><th style="text-align:left"></th><th>Per Books</th><th>Per Bank</th></tr></thead><tbody>' + body + '</tbody></table>' +
            '<div class="sig"><div>Prepared by:' + sig(ap.prepared) + '</div>' +
            '<div>Reviewed by:' + sig(ap.reviewed) + '</div></div>' +
            '<div class="cc">Certified Correct:' + sig(ap.certified) + '<br>Department/Unit</div>' +
            '</body></html>';

        const frame = document.createElement('iframe');
        frame.style.cssText = 'position:fixed;right:0;bottom:0;width:0;height:0;border:0;';
        document.body.appendChild(frame);
        frame.contentDocument.open(); frame.contentDocument.write(html); frame.contentDocument.close();
        frame.onload = null;
        setTimeout(function () {
            frame.contentWindow.focus(); frame.contentWindow.print();
            setTimeout(() => frame.remove(), 1500);
        }, 250);
    }
    document.getElementById('brPrintBtn').addEventListener('click', printRecon);

    // approval workflow buttons + "unsaved changes" tracking
    document.getElementById('brBtnReview').addEventListener('click', () => doWorkflow('review'));
    document.getElementById('brBtnCertify').addEventListener('click', () => doWorkflow('certify'));
    document.getElementById('brBtnReturn').addEventListener('click', () => doWorkflow('return'));
    document.getElementById('m-br-recon').addEventListener('input', function () { dirty = true; });

    // ── Boot ──
    loadBankAccounts();
    loadList();
})();
</script>
