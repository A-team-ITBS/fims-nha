<?php
/**
 * Actual Fund Receipt Recording — Treasury.
 *
 * Treasury records what it ACTUALLY received against a fund FMD registered in the Funding Registry (fims.fund_tracking):
 *   NCA                — a record of tracking type NCA
 *   Funding Agreement  — a Trust Fund or an NDRRMC record (the two kinds that carry a funding agreement)
 *
 * PART 1 — GENERAL INFORMATION (the entry form; further parts to come)
 *   Treasury chooses NCA or Funding Agreement, then the record. FMD's registration of it is shown read-only (reference, date, amount,
 *   SARO / agency, bank, agreement fields …) — it is read from the fund record, never retyped. Treasury types only:
 *     Receipt Date · Actual Amount Received · Bank Credit Reference No. · GL / SL account (optional) · Supporting Document
 *   The GL → SL is the Funding Agency page's idea: the GL is a 4-segment account of the chart of accounts, the SL a child of it with the 5th segment; the pickers
 *   read /api/agency/gl-options and /sl-options/{gl}, "+ Create Sub-Ledger Account" uses POST /api/accounting/sl/create. Stored on the receipt (`coa_account_id`,
 *   `sl_code` — "02 - alter_table/108"), shown under the Bank Credit Reference No. in the register and in View Details.
 *   STATUS — what has been received TO DATE against the fund's amount: less → "Partially Received", all of it → "Full Amount Received".
 *   A fund can be received in instalments (one receipt each), so a later receipt is added to the earlier ones before the status is read; the form
 *   shows the status live as the amount is typed, and each row of the register shows the status AFTER that receipt.
 *
 * WHO MAY RECORD: the Treasury Department and the superadmin (the API enforces it and says so in the list: `can_record`). Everybody else reads —
 * the register and View Details only.
 *
 * API: app/routes/actual_fund_receipt.php → app/services/ActualFundReceiptService.php (table fims.actual_fund_receipts, "01 - table/65").
 * Markup / CSS: the fims-* classes and the Treasury kit (fims-treasury, fims-treasury-dark) of _shared/css/nha-fims.css — same as Fund Sweeping.
 * The Supporting Documents are the Funding Registry SARO form's list (a drop zone per row, "Add Document", a ✕ per row): each file uploads with
 * POST /api/upload/file as soon as it is picked, and the receipt saves them as one batch (`documents` → fims.file_attachments, `multiple_node_id`).
 */

namespace PHPMaker2024\FIMS;

$arCssVer = @filemtime($_SERVER['DOCUMENT_ROOT'] . '/_shared/css/nha-fims.css');
?>
<link rel="stylesheet" href="/_shared/css/nha-fims.css?v=<?= $arCssVer ?>" />

<div class="fims-wrap fims-treasury fims-treasury-dark" id="arModule">

    <div class="app-page-header">
        <div class="app-page-header-icon"><i class="fas fa-hand-holding-dollar"></i></div>
        <div>
            <h1 class="app-page-title">Actual Fund Receipt</h1>
            <p class="app-page-subtitle">Treasury — what was actually received against an NCA or a funding agreement</p>
        </div>
    </div>

    <div class="fims-stat-grid" id="arKpiCards" style="grid-template-columns:repeat(4,1fr)">
        <div class="fims-stat-card fims-card-blue">
            <div class="fims-stat-top"><span class="fims-stat-label">Receipts Recorded</span></div>
            <div class="fims-stat-value" id="arKpiCount">0</div>
        </div>
        <div class="fims-stat-card fims-card-green">
            <div class="fims-stat-top"><span class="fims-stat-label">Total Amount Received</span></div>
            <div class="fims-stat-value" id="arKpiTotal">₱0.00</div>
        </div>
        <div class="fims-stat-card fims-card-amber">
            <div class="fims-stat-top"><span class="fims-stat-label">Partially Received</span></div>
            <div class="fims-stat-value" id="arKpiPartial">0</div>
        </div>
        <div class="fims-stat-card fims-card-indigo">
            <div class="fims-stat-top"><span class="fims-stat-label">Full Amount Received</span></div>
            <div class="fims-stat-value" id="arKpiFull">0</div>
        </div>
    </div>

    <div class="fims-table-panel" style="border-radius:var(--fims-radius-lg) var(--fims-radius-lg) 0 0;border-bottom:none;margin-bottom:0">
        <div class="fims-toolbar">
            <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap">
                <select class="fims-select fims-input-sm" id="arFilterKind" style="width:190px">
                    <option value="">Source: All</option>
                    <option value="NCA">NCA</option>
                    <option value="AGREEMENT">Funding Agreement</option>
                </select>
                <select class="fims-select fims-input-sm" id="arFilterStatus" style="width:190px">
                    <option value="">Status: All</option>
                    <option value="PARTIAL">Partially Received</option>
                    <option value="FULL">Full Amount Received</option>
                </select>
                <label class="fims-label" style="margin:0;font-size:11px;">Received</label>
                <input type="date" class="fims-input fims-input-sm" id="arFilterFrom" style="width:150px" title="Receipt Date from">
                <input type="date" class="fims-input fims-input-sm" id="arFilterTo" style="width:150px" title="Receipt Date to">
                <input type="text" class="fims-input fims-input-sm" id="arFilterQ" placeholder="Search reference, agency, bank credit ref…" style="width:270px;min-width:0">
                <button type="button" class="fims-btn fims-btn-primary fims-btn-sm" id="arFilterBtn"><i class="fas fa-filter mr-1"></i>Filter</button>
                <button type="button" class="fims-btn fims-btn-ghost fims-btn-sm" id="arResetBtn">Reset</button>
            </div>
        </div>
    </div>

    <div class="fims-table-panel" style="border-radius:0 0 var(--fims-radius-lg) var(--fims-radius-lg)">
        <div class="fims-panel-header">
            <div class="fims-panel-title">Actual Fund Receipts</div>
            <button type="button" class="fims-btn fims-btn-primary fims-btn-sm" id="arNewBtn" style="display:none"><i class="fas fa-plus mr-1"></i>Record Receipt</button>
        </div>
        <div id="arReadOnlyNote" class="u-text-xs" style="display:none;padding:8px 16px;color:var(--fims-text-subtle);border-bottom:1px solid var(--fims-border, #E4ECF2);">
            <i class="fas fa-lock mr-1"></i>View only — recording a receipt is for the Treasury Department.
        </div>
        <div id="arListError" class="fims-alert fims-alert-danger" style="display:none;margin:12px 16px;"><div class="fims-alert-body"></div></div>
        <div class="fims-table-wrap">
            <table class="fims-table" id="arTable">
                <thead>
                    <tr>
                        <th>Receipt Date</th><th>NCA / Funding Agreement</th>
                        <th class="text-right">Fund Amount</th><th class="text-right">Actual Amount Received</th>
                        <th class="text-right" title="Everything received for this fund up to and including this receipt">Received to Date</th>
                        <th class="text-right">Balance</th><th>Bank Credit Reference No.</th>
                        <th class="text-center">Status</th><th class="text-center">Document</th><th class="text-center" style="width:120px">Actions</th>
                    </tr>
                </thead>
                <tbody><tr class="fims-empty"><td colspan="10">Loading…</td></tr></tbody>
            </table>
        </div>
    </div>

    <!-- ══════════════════════════════════════════════
         MODAL: Record / correct a receipt — Part 1: General Information
    ══════════════════════════════════════════════ -->
    <div class="fims-modal-overlay" id="m-ar" style="display:none;">
        <div class="fims-modal-dialog u-modal-lg">
            <div class="fims-modal-content" style="max-height:92vh;">
                <div class="fims-modal-header">
                    <div><div class="fims-modal-title" id="arModalTitle">Record Actual Fund Receipt</div></div>
                    <button type="button" class="fims-modal-close" data-close="m-ar">&times;</button>
                </div>
                <div class="fims-modal-body">
                    <input type="hidden" id="ar-id">
                    <div id="arError" class="fims-alert fims-alert-danger" style="display:none;"><div class="fims-alert-body"></div></div>

                    <div class="ar-part"><span class="ar-part-no">Part 1</span><span>General Information</span></div>

                    <div class="ar-sub">Fund received</div>
                    <div class="row g-2">
                        <div class="col-md-4">
                            <label class="fims-label" for="ar-kind">Source <span class="text-danger">*</span></label>
                            <select class="fims-select" id="ar-kind">
                                <option value="">— Select —</option>
                                <option value="NCA">NCA</option>
                                <option value="AGREEMENT">Funding Agreement</option>
                            </select>
                        </div>
                        <div class="col-md-8">
                            <label class="fims-label" for="ar-pick" id="ar-pick-label">NCA / Funding Agreement <span class="text-danger">*</span></label>
                            <div class="ar-combo" id="ar-combo">
                                <input type="text" class="fims-input" id="ar-pick" autocomplete="off" placeholder="Choose the source first" disabled>
                                <input type="hidden" id="ar-fund">
                                <div class="ar-combo-list" id="ar-pick-list" style="display:none;"></div>
                            </div>
                        </div>
                    </div>

                    <div id="ar-info-wrap" style="display:none;">
                        <div class="ar-sub">As registered by FMD <span class="ar-sub-note">— read-only, from the Funding Registry</span></div>
                        <div class="ar-info" id="ar-info"></div>
                        <div class="ar-totals" id="ar-totals"></div>
                    </div>

                    <div class="ar-sub">Receipt <span class="ar-sub-note">— to be filled in by Treasury</span></div>
                    <div class="row g-2">
                        <div class="col-md-6">
                            <label class="fims-label" for="ar-date">Receipt Date <span class="text-danger">*</span></label>
                            <input type="date" class="fims-input" id="ar-date">
                        </div>
                        <div class="col-md-6">
                            <label class="fims-label" for="ar-amount">Actual Amount Received (₱) <span class="text-danger">*</span></label>
                            <input type="text" inputmode="decimal" class="fims-input" id="ar-amount" style="text-align:right;" placeholder="0.00" autocomplete="off">
                            <div id="ar-amt-hint" class="u-text-xs" style="display:none;margin-top:3px;color:var(--fims-text-subtle);"></div>
                        </div>
                        <div class="col-md-6">
                            <label class="fims-label" for="ar-ref">Bank Credit Reference No. <span class="text-danger">*</span></label>
                            <input type="text" class="fims-input" id="ar-ref" maxlength="100" placeholder="The bank's reference for the credit" autocomplete="off">
                        </div>
                    </div>

                    <div id="ar-status" class="ar-status" style="display:none;"></div>

                    <div class="ar-sub">Chart of Accounts <span class="ar-sub-note">— optional · the GL / SL account this receipt is booked to</span></div>
                    <p class="ar-step" style="margin-top:0;">1. Select GL Account</p>
                    <div>
                        <label class="fims-label" for="ar-gl">Search GL Account</label>
                        <div class="ar-combo">
                            <input type="text" class="fims-input" id="ar-gl" placeholder="Search the chart of accounts — code or title…" autocomplete="off" role="combobox" aria-expanded="false" aria-controls="ar-gl-list" aria-autocomplete="list">
                            <div class="ar-combo-list" id="ar-gl-list" role="listbox" style="display:none;"></div>
                        </div>
                        <div class="ar-lhint">The GL account is the 4-segment code, e.g. 1-06-03-010 — search the chart of accounts by code or title.</div>
                        <div class="ar-lsel" id="ar-gl-box"></div>
                    </div>

                    <div class="ar-sl-sect is-off" id="ar-sl-sect">
                        <p class="ar-step" style="margin-top:0;">2. Select or Create Sub-Ledger (Child Account)</p>
                        <div>
                            <label class="fims-label" for="ar-sl">Search Sub-Ledger</label>
                            <div class="ar-combo">
                                <input type="text" class="fims-input" id="ar-sl" placeholder="Select a GL account first…" autocomplete="off" role="combobox" aria-expanded="false" aria-controls="ar-sl-list" aria-autocomplete="list" disabled>
                                <div class="ar-combo-list" id="ar-sl-list" role="listbox" style="display:none;"></div>
                            </div>
                            <div class="ar-lhint">Pick an existing child account under this GL, or create a new one below. A sub-ledger is the 5th segment under the GL account, e.g. 1-06-03-010-01.</div>
                            <div class="ar-lnote" id="ar-sl-empty" hidden>No child accounts exist under this GL account yet. Create one below.</div>
                            <div class="ar-lsel" id="ar-sl-box"></div>
                        </div>
                        <div class="ar-new-sl">
                            <label class="fims-label" for="ar-sl-new">New Sub-Ledger Title</label>
                            <div class="ar-linline">
                                <input type="text" class="fims-input" id="ar-sl-new" maxlength="255" placeholder="e.g., DEPARTMENT OF PUBLIC WORKS AND HIGHWAYS" autocomplete="off" disabled>
                                <button type="button" class="fims-btn fims-btn-primary fims-btn-sm" id="ar-sl-create" disabled>+ Create Sub-Ledger Account</button>
                            </div>
                            <div class="ar-lhint">Not in the list above? Type a title and click Create — it is added to the Chart of Accounts under the GL account and picked here.</div>
                        </div>
                    </div>

                    <div class="ar-sub">Supporting Documents <span class="ar-sub-note">— optional</span></div>
                    <div class="u-text-xs" style="color:var(--fims-text-subtle);margin:0 0 10px;">Drag a file onto a row or click it to upload. The document name is taken from the file.</div>
                    <div id="ar-docs"></div>
                    <button type="button" class="fims-btn fims-btn-ghost fims-btn-sm" id="ar-doc-add"><i class="fas fa-plus mr-1"></i>Add Document</button>
                </div>
                <div class="fims-modal-footer">
                    <button type="button" class="fims-btn fims-btn-ghost fims-btn-sm" data-close="m-ar">Cancel</button>
                    <button type="button" class="fims-btn fims-btn-primary fims-btn-sm" id="arSaveBtn">Save Receipt</button>
                </div>
            </div>
        </div>
    </div>

    <!-- ══════════════════════════════════════════════
         MODAL: View details
    ══════════════════════════════════════════════ -->
    <div class="fims-modal-overlay" id="m-ar-view" style="display:none;">
        <div class="fims-modal-dialog u-modal-lg">
            <div class="fims-modal-content" style="max-height:92vh;">
                <div class="fims-modal-header">
                    <div>
                        <div class="fims-modal-title" id="arViewTitle">Receipt</div>
                        <div class="u-text-xs" id="arViewSub" style="color:var(--fims-text-subtle);"></div>
                    </div>
                    <button type="button" class="fims-modal-close" data-close="m-ar-view">&times;</button>
                </div>
                <div class="fims-modal-body" id="arViewBody"></div>
                <div class="fims-modal-footer">
                    <button type="button" class="fims-btn fims-btn-ghost fims-btn-sm" data-close="m-ar-view">Close</button>
                </div>
            </div>
        </div>
    </div>

    <!-- ══════════════════════════════════════════════
         MODAL: Delete a receipt
    ══════════════════════════════════════════════ -->
    <div class="fims-modal-overlay" id="m-ar-del" style="display:none;">
        <div class="fims-modal-dialog u-modal-sm">
            <div class="fims-modal-content">
                <div class="fims-modal-header">
                    <div><div class="fims-modal-title">Delete this receipt?</div></div>
                    <button type="button" class="fims-modal-close" data-close="m-ar-del">&times;</button>
                </div>
                <div class="fims-modal-body">
                    <div id="arDelText" style="font-size:13px;"></div>
                    <div id="arDelError" class="fims-alert fims-alert-danger" style="display:none;margin-top:10px;"><div class="fims-alert-body"></div></div>
                </div>
                <div class="fims-modal-footer">
                    <button type="button" class="fims-btn fims-btn-ghost fims-btn-sm" data-close="m-ar-del">Cancel</button>
                    <button type="button" class="fims-btn fims-btn-danger fims-btn-sm" id="arDelConfirm">Delete</button>
                </div>
            </div>
        </div>
    </div>

    <div id="arToast" style="display:none;position:fixed;bottom:20px;right:20px;z-index:2000;padding:10px 16px;border-radius:8px;color:#fff;font-size:13px;max-width:420px;"></div>
</div>

<style>
    #arModule .ar-part { display: flex; align-items: center; gap: 10px; margin: 0 0 4px; font-size: 15px; font-weight: 700; color: var(--fims-text-heading, var(--fims-text, #1f2937)); }
    #arModule .ar-part-no { padding: 2px 10px; border-radius: 999px; background: #000E3E; color: #fff; font-size: 11px; font-weight: 700; letter-spacing: .05em; text-transform: uppercase; }
    #arModule .ar-sub { margin: 16px 0 8px; font-size: 11px; font-weight: 700; letter-spacing: .06em; text-transform: uppercase; color: var(--fims-text-subtle, #6b7280); }
    #arModule .ar-sub-note { font-weight: 500; letter-spacing: 0; text-transform: none; }

    /* the fund picker: a searchable list under the input */
    #arModule .ar-combo { position: relative; }
    #arModule .ar-combo-list { position: absolute; z-index: 30; left: 0; right: 0; top: calc(100% + 2px); max-height: 260px; overflow-y: auto;
        background: var(--fims-surface, #fff); border: 1px solid var(--fims-border, #E4ECF2); border-radius: 8px; box-shadow: 0 6px 18px rgba(0, 14, 62, .18); }
    #arModule .ar-opt { padding: 8px 12px; cursor: pointer; border-bottom: 1px solid var(--fims-border-light, #EEF2F6); }
    #arModule .ar-opt:last-child { border-bottom: none; }
    #arModule .ar-opt:hover, #arModule .ar-opt.ar-opt-on { background: var(--fims-primary-light, #EEF4FF); }
    #arModule .ar-opt-sub { margin-top: 1px; font-size: 11.5px; color: var(--fims-text-subtle, #6b7280); }
    #arModule .ar-opt-empty { padding: 10px 12px; font-size: 12px; color: var(--fims-text-subtle, #6b7280); }

    /* FMD's registration, read-only */
    #arModule .ar-info { display: grid; grid-template-columns: repeat(auto-fill, minmax(240px, 1fr)); gap: 10px 20px; padding: 12px 14px;
        border: 1px solid var(--fims-border, #E4ECF2); border-radius: 8px; background: var(--fims-bg-subtle, #F7F9FB); }
    #arModule .ar-info .ar-k { font-size: 10.5px; font-weight: 700; letter-spacing: .05em; text-transform: uppercase; color: var(--fims-text-subtle, #6b7280); }
    #arModule .ar-info .ar-v { margin-top: 1px; font-size: 13px; color: var(--fims-text, #1f2937); overflow-wrap: anywhere; }
    #arModule .ar-info .ar-wide { grid-column: 1 / -1; }
    #arModule .ar-mono { font-family: var(--fims-font-mono, monospace); }
    #arModule .ar-totals { display: grid; grid-template-columns: repeat(3, 1fr); gap: 10px; margin-top: 10px; }
    #arModule .ar-totals > div { padding: 8px 12px; border: 1px solid var(--fims-border, #E4ECF2); border-radius: 8px; }
    #arModule .ar-totals span { display: block; font-size: 10.5px; font-weight: 700; letter-spacing: .05em; text-transform: uppercase; color: var(--fims-text-subtle, #6b7280); }
    #arModule .ar-totals b { font-size: 15px; font-variant-numeric: tabular-nums; }

    /* the live status of the fund once this receipt is counted */
    #arModule .ar-status { margin-top: 14px; padding: 10px 14px; border-radius: 8px; font-size: 13px; border: 1px solid transparent; }
    #arModule .ar-status-idle { background: var(--fims-bg-subtle, #F7F9FB); border-color: var(--fims-border, #E4ECF2); color: var(--fims-text-subtle, #6b7280); }
    #arModule .ar-status-partial { background: var(--fims-amber-bg, #FFF7E0); border-color: var(--fims-amber-border, #F2D27A); color: var(--fims-amber-text, #8A5A00); }
    #arModule .ar-status-full { background: var(--fims-green-bg, #E6F7EC); border-color: #9AD7B0; color: var(--fims-green-text, #1E7E42); }

    #arModule .ar-act { display: inline-block; padding: 2px 6px; font-size: 13px; color: var(--fims-text-secondary, #4b5563); text-decoration: none; }
    #arModule .ar-act:hover { color: var(--fims-primary, #000E3E); }
    #arModule .ar-hist { width: 100%; border-collapse: collapse; font-size: 12.5px; }
    #arModule .ar-hist th, #arModule .ar-hist td { padding: 6px 8px; border-bottom: 1px solid var(--fims-border-light, #EEF2F6); text-align: left; }
    #arModule .ar-hist th { font-size: 10.5px; letter-spacing: .05em; text-transform: uppercase; color: var(--fims-text-subtle, #6b7280); }
    #arModule .ar-hist .r { text-align: right; font-variant-numeric: tabular-nums; }
    #arModule .ar-hist tr.ar-hist-on td { background: var(--fims-primary-light, #EEF4FF); }
    #arModule .ar-hist .ar-lcode-tag { font-size: 10.5px; font-weight: 600; letter-spacing: .04em; color: var(--fims-text-subtle, #6b7280); }
    /* Supporting Documents — the same drop zone / chip / remove button as the Funding Registry's SARO form */
    #arModule .ar-doc-row { display: grid; grid-template-columns: 1fr auto; gap: 10px; align-items: flex-start; margin-bottom: 12px; }
    #arModule .ar-doc-label { display: block; margin-bottom: 4px; font-size: 12px; font-weight: 600; color: var(--fims-text, #1A1B21); }
    #arModule .ar-doc-rm { margin-top: 22px; background: none; border: 1px solid #FAE1E3; border-radius: 6px; padding: 7px 10px; cursor: pointer;
        color: var(--fims-danger, #DC3545); display: flex; align-items: center; justify-content: center; transition: background .15s; }
    #arModule .ar-doc-rm:hover { background: #FAE1E3; }
    #arModule .ar-dz { position: relative; border: 2px dashed var(--fims-border, #E4ECF2); border-radius: 8px; background: var(--fims-bg-subtle, #F4F7FA);
        padding: 12px; text-align: center; cursor: pointer; transition: border-color .15s, background .15s; }
    #arModule .ar-dz.drag-over { border-color: var(--fims-primary, #0035A9); background: var(--fims-primary-light, #E6EBF6); }
    #arModule .ar-dz.uploading { pointer-events: none; opacity: .6; }
    #arModule .ar-dz input[type="file"] { position: absolute; inset: 0; opacity: 0; width: 100%; height: 100%; cursor: pointer; padding: 0; border: 0; }
    #arModule .ar-dz svg { width: 18px; height: 18px; color: #A9AAB8; margin: 0 auto 4px; display: block; }
    #arModule .ar-dz p { margin: 0; font-size: 12.5px; color: var(--fims-text-subtle, #62657E); }
    #arModule .ar-dz small { font-size: 11px; color: #A9AAB8; }
    #arModule .ar-chip { display: none; align-items: center; gap: 8px; border: 1px solid var(--fims-border, #E4ECF2); border-radius: 8px; padding: 8px 10px;
        background: var(--fims-surface, #fff); font-size: 12.5px; }
    #arModule .ar-chip-name { font-weight: 500; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; max-width: 320px; }
    #arModule a.ar-chip-name { text-decoration: underline; }
    #arModule .ar-chip-size { color: var(--fims-text-subtle, #62657E); font-size: 11px; white-space: nowrap; }
    #arModule .ar-chip-x { margin-left: auto; background: none; border: none; color: var(--fims-danger, #DC3545); cursor: pointer; font-size: 12px; }
    #arModule .ar-doc-note { display: none; margin: 6px 0 0; font-size: 11.5px; color: #7E6908; }
    #arModule .ar-doc-note.error { color: var(--fims-danger, #DC3545); }
    /* Chart of Accounts — the GL → SL block of the Funding Agency page (its fag-* classes), here as ar-l* */
    #arModule .ar-step { margin: 14px 0 8px; font-size: 11px; font-weight: 700; letter-spacing: .06em; text-transform: uppercase; color: var(--fims-text, #1A1B21); }
    #arModule .ar-lhint { margin-top: 4px; font-size: 11.5px; color: var(--fims-text-subtle, #62657E); }
    #arModule .ar-lnote { margin-top: 4px; font-size: 11.5px; color: var(--fims-danger, #DC3545); }
    #arModule .ar-lnote[hidden] { display: none; }
    #arModule .ar-lsel { display: none; margin-top: 8px; padding: 10px; font-size: 13px; line-height: 1.4; border-radius: 6px; background: var(--fims-bg-subtle, #F4F7FA); }
    #arModule .ar-lsel.is-on { display: block; }
    #arModule .ar-lcode { font-family: var(--fims-font-mono, monospace); font-weight: 700; font-size: 12.5px; }
    #arModule .ar-sl-sect { margin-top: 16px; }
    #arModule .ar-sl-sect.is-off { opacity: .5; pointer-events: none; }
    #arModule .ar-new-sl { margin-top: 14px; padding-top: 14px; border-top: 1px dashed var(--fims-border, #E4ECF2); }
    #arModule .ar-linline { display: flex; align-items: stretch; gap: 8px; }
    #arModule .ar-linline .fims-input { flex: 1 1 auto; min-width: 0; }
    #arModule .ar-linline .fims-btn { flex: 0 0 auto; white-space: nowrap; }
    html.afims-dark[data-bs-theme="dark"] #arModule .ar-lsel { background: #0F2456; color: #E4ECF2; border: 1px solid #2E3656; }
    html.afims-dark[data-bs-theme="dark"] #arModule .ar-dz { background: transparent; border-color: var(--afims-border-strong, #4A5270); }
    html.afims-dark[data-bs-theme="dark"] #arModule .ar-chip { background: transparent; }
    html.afims-dark[data-bs-theme="dark"] #arModule .ar-combo-list { background: var(--afims-surface, #1A1F38); border-color: var(--afims-border-strong, #4A5270); }
    html.afims-dark[data-bs-theme="dark"] #arModule .ar-opt:hover, html.afims-dark[data-bs-theme="dark"] #arModule .ar-opt.ar-opt-on { background: var(--afims-primary-soft, #0F2456); }
    html.afims-dark[data-bs-theme="dark"] #arModule .ar-info { background: transparent; }
</style>

<script>
(function () {
    const API = '/api/actual-fund-receipts';
    const UPLOAD_URL = '/api/upload/file';
    const JWT = (typeof ew !== 'undefined' && ew.API_JWT_TOKEN) ? ew.API_JWT_TOKEN : '';
    const MAX_BYTES = 25 * 1024 * 1024;
    const $ = id => document.getElementById(id);

    // ── helpers ──
    function authHeaders(extra) {
        return Object.assign({ 'X-Requested-With': 'XMLHttpRequest', 'X-Authorization': 'Bearer ' + JWT }, extra || {});
    }
    function esc(str) {
        return String(str ?? '').replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;').replace(/'/g, '&#39;');
    }
    function peso(n) {
        const v = Number(n || 0);
        return (v < 0 ? '−' : '') + '₱' + Math.abs(v).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    }
    function fmtDate(s) {
        if (!s) return '—';
        const d = new Date(String(s).slice(0, 10) + 'T00:00:00');
        return isNaN(d) ? esc(s) : d.toLocaleDateString('en-US', { year: 'numeric', month: 'short', day: 'numeric' });
    }
    function todayStr() {
        const d = new Date();
        return d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0') + '-' + String(d.getDate()).padStart(2, '0');
    }
    function round2(n) { return Math.round((Number(n) + Number.EPSILON) * 100) / 100; }
    function parseAmt(s) { const n = parseFloat(String(s || '').replace(/,/g, '')); return isNaN(n) ? 0 : n; }
    function toast(msg, isError) {
        const el = $('arToast');
        el.textContent = msg;
        el.style.background = isError ? '#dc2626' : '#16a34a';
        el.style.display = 'block';
        setTimeout(() => { el.style.display = 'none'; }, 4200);
    }
    function openModal(id) { $(id).style.display = 'flex'; }
    function closeModal(id) { $(id).style.display = 'none'; }
    function showBox(id, msg) { const el = $(id); el.querySelector('.fims-alert-body').textContent = msg; el.style.display = ''; }
    function hideBox(id) { $(id).style.display = 'none'; }
    document.querySelectorAll('#arModule [data-close]').forEach(function (btn) {
        btn.addEventListener('click', function () { closeModal(this.dataset.close); });
    });
    // View Details / Delete close on a click outside; the entry form does not (a mis-click would lose what was typed)
    ['m-ar-view', 'm-ar-del'].forEach(function (id) {
        $(id).addEventListener('click', function (e) { if (e.target === this) closeModal(id); });
    });

    const STATUS = {
        PARTIAL: ['Partially Received', 'fims-badge-amber'],
        FULL: ['Full Amount Received', 'fims-badge-green'],
        NONE: ['No receipt yet', 'fims-badge-gray'],
    };
    const TYPE_BADGE = { 'NCA': 'fims-badge-blue', 'TRUST FUND': 'fims-badge-purple', 'NDRRMC': 'fims-badge-teal' };
    const KIND_LABEL = { NCA: 'NCA', AGREEMENT: 'Funding Agreement' };
    const statusBadge = s => { const x = STATUS[s] || [s, 'fims-badge-gray']; return '<span class="fims-badge ' + x[1] + '">' + esc(x[0]) + '</span>'; };
    const typeBadge = r => '<span class="fims-badge ' + (TYPE_BADGE[r.type_code] || 'fims-badge-gray') + '">' + esc(r.type_label || r.type_code) + '</span>';

    // ── state ──
    let rows = [];
    let canRecord = false;
    let editRow = null;                    // the receipt being corrected, or null for a new one
    let fund = null;                       // the fund picked (GET /fund/{id}): FMD's registration + what has been received
    let fundSeq = 0;                       // drops a fund response that arrives after another fund was picked
    const sources = { NCA: null, AGREEMENT: null };   // the pickable funds of each kind, read once per kind until a save

    // ── the register ──
    function buildParams() {
        const p = new URLSearchParams();
        const set = (k, id) => { const v = $(id).value.trim(); if (v) p.set(k, v); };
        set('kind', 'arFilterKind'); set('status', 'arFilterStatus'); set('from', 'arFilterFrom'); set('to', 'arFilterTo'); set('q', 'arFilterQ');
        return p;
    }
    function applyPerms() {
        $('arNewBtn').style.display = canRecord ? '' : 'none';
        $('arReadOnlyNote').style.display = canRecord ? 'none' : '';
    }
    function renderKpis() {
        const funds = {};                                   // a fund counts once, by where all its receipts leave it
        rows.forEach(r => { funds[r.fund_tracking_id] = r.fund_status; });
        const st = Object.values(funds);
        $('arKpiCount').textContent = rows.length.toLocaleString();
        $('arKpiTotal').textContent = peso(rows.reduce((t, r) => t + Number(r.amount_received || 0), 0));
        $('arKpiPartial').textContent = st.filter(s => s === 'PARTIAL').length.toLocaleString();
        $('arKpiFull').textContent = st.filter(s => s === 'FULL').length.toLocaleString();
    }
    // The row's Actions menu — the one of the Funding Agency / Vendor pages (nha-tools-menu in _shared/css/nha-fims.css): View Details for everyone, Edit and Delete for who may
    // record. The items are <a>, not <button> (custom.css turns any button in a table cell into a tinted pill). The list opens at fixed coordinates (toggleMenu) so the table's own
    // overflow never clips it.
    function actionMenu(r) {
        const id = r.receipt_id;
        const item = function (act, icon, label, extra, title) {
            return '<a class="nha-menu-item' + (extra || '') + '" href="javascript:void(0);" data-act="' + act + '" data-id="' + id + '"' + (title ? ' title="' + esc(title) + '"' : '') + '><i class="fas ' + icon + '"></i> ' + label + '</a>';
        };
        return '<div class="nha-tools-menu">' +
            '<button type="button" class="nha-menu-trigger" data-act="menu" aria-haspopup="true" aria-expanded="false">' +
                '<svg fill="currentColor" viewBox="0 0 24 24"><circle cx="12" cy="5" r="2"/><circle cx="12" cy="12" r="2"/><circle cx="12" cy="19" r="2"/></svg> Actions</button>' +
            '<div class="nha-tools-dropdown">' +
                item('view', 'fa-eye', 'View Details') +
                (canRecord ? item('edit', 'fa-pen', 'Edit', '', 'Correct this receipt') + '<div class="nha-menu-divider"></div>' + item('del', 'fa-trash', 'Delete', ' nha-menu-danger', 'Delete this receipt') : '') +
            '</div></div>';
    }
    function closeMenus() {
        document.querySelectorAll('#arModule .nha-tools-dropdown.open').forEach(function (d) { d.classList.remove('open'); });
        document.querySelectorAll('#arModule .nha-menu-trigger[aria-expanded="true"]').forEach(function (b) { b.setAttribute('aria-expanded', 'false'); });
    }
    function toggleMenu(btn) {
        const drop = btn.closest('.nha-tools-menu').querySelector('.nha-tools-dropdown');
        const wasOpen = drop.classList.contains('open');
        closeMenus();
        if (wasOpen) return;
        const b = btn.getBoundingClientRect();
        drop.classList.add('open');
        const h = drop.offsetHeight;
        // under the button; above it when the last rows leave no room below
        const top = (b.bottom + 4 + h > window.innerHeight - 8 && b.top - 4 - h > 8) ? b.top - 4 - h : b.bottom + 4;
        drop.style.top = top + 'px';
        drop.style.right = (window.innerWidth - b.right) + 'px';
        btn.setAttribute('aria-expanded', 'true');
    }
    document.addEventListener('click', function (e) { if (!e.target.closest('#arModule .nha-tools-menu')) closeMenus(); });
    document.addEventListener('keydown', function (e) { if (e.key === 'Escape') closeMenus(); });
    document.addEventListener('scroll', closeMenus, true);

    function renderTable() {
        const tbody = document.querySelector('#arTable tbody');
        if (!rows.length) { tbody.innerHTML = '<tr class="fims-empty"><td colspan="10">No receipts recorded.</td></tr>'; return; }
        tbody.innerHTML = rows.map(function (r) {
            const sub = r.kind === 'NCA'
                ? (r.parent_reference_id ? 'SARO ' + r.parent_reference_id : '')
                : (r.fund_agency_name || '');
            const nDocs = r.document_count || 0;
            const doc = nDocs
                ? '<a href="#" class="ar-act" data-act="view" data-id="' + r.receipt_id + '" title="' + nDocs + ' supporting document' + (nDocs > 1 ? 's' : '') + ' — open the details"><i class="fas fa-paperclip"></i> ' + nDocs + '</a>'
                : '<span style="color:var(--fims-text-subtle);">—</span>';
            const over = r.balance < 0;
            const acts = actionMenu(r);
            return '<tr>' +
                '<td style="white-space:nowrap;">' + fmtDate(r.receipt_date) + '</td>' +
                '<td>' + typeBadge(r) + ' <strong>' + esc(r.fund_reference_id || '#' + r.fund_tracking_id) + '</strong>' +
                    (r.fund_deleted ? ' <span class="fims-badge fims-badge-gray" title="This fund record has since been deleted">deleted</span>' : '') +
                    (sub ? '<div class="u-text-xs" style="color:var(--fims-text-subtle);">' + esc(sub) + '</div>' : '') + '</td>' +
                '<td class="text-right">' + peso(r.fund_amount) + '</td>' +
                '<td class="text-right"><strong>' + peso(r.amount_received) + '</strong></td>' +
                '<td class="text-right">' + peso(r.received_to_date) + '</td>' +
                '<td class="text-right"' + (over ? ' style="color:var(--fims-danger,#DC3545);" title="Received more than the fund amount"' : '') + '>' + peso(r.balance) + '</td>' +
                '<td><span class="ar-mono">' + esc(r.bank_credit_reference_no) + '</span>' +
                    (r.gl_account_code ? '<div class="u-text-xs" style="color:var(--fims-text-subtle);white-space:nowrap;" title="' + esc(r.gl_account_title || '') + '">GL ' + esc(r.gl_account_code) + '</div>' : '') +
                    (r.sl_account_code ? '<div class="u-text-xs" style="color:var(--fims-text-subtle);white-space:nowrap;" title="' + esc(r.sl_account_title || '') + '">SL ' + esc(r.sl_account_code) + '</div>' : '') + '</td>' +
                '<td class="text-center">' + statusBadge(r.status) + '</td>' +
                '<td class="text-center">' + doc + '</td>' +
                '<td class="text-center" style="white-space:nowrap;">' + acts + '</td>' +
                '</tr>';
        }).join('');
    }
    function loadList() {
        const tbody = document.querySelector('#arTable tbody');
        tbody.innerHTML = '<tr class="fims-empty"><td colspan="10">Loading…</td></tr>';
        fetch(API + '/list?' + buildParams().toString(), { headers: authHeaders() })
            .then(r => r.json())
            .then(function (json) {
                // who may record does not depend on the receipts being readable — the server says it with a failure too, so the Record button is not lost with the list
                if (json && typeof json.can_record === 'boolean') { canRecord = json.can_record; applyPerms(); }
                if (!json || !json.success) {
                    rows = [];
                    renderKpis();
                    showBox('arListError', (json && json.message) || 'Could not read the receipts.');
                    tbody.innerHTML = '<tr class="fims-empty"><td colspan="10">The receipts could not be read.</td></tr>';
                    return;
                }
                hideBox('arListError');
                rows = json.data || [];
                canRecord = !!json.can_record;
                applyPerms();
                renderKpis();
                renderTable();
            })
            .catch(() => { showBox('arListError', 'Could not reach the server.'); tbody.innerHTML = '<tr class="fims-empty"><td colspan="10">The receipts could not be read.</td></tr>'; });
    }
    $('arFilterBtn').addEventListener('click', loadList);
    $('arFilterQ').addEventListener('keydown', function (e) { if (e.key === 'Enter') loadList(); });
    $('arResetBtn').addEventListener('click', function () {
        ['arFilterKind', 'arFilterStatus', 'arFilterFrom', 'arFilterTo', 'arFilterQ'].forEach(id => { $(id).value = ''; });
        loadList();
    });
    document.querySelector('#arTable tbody').addEventListener('click', function (e) {
        const a = e.target.closest('[data-act]');
        if (!a) return;
        e.preventDefault();
        if (a.dataset.act === 'menu') { toggleMenu(a); return; }
        closeMenus();
        const id = parseInt(a.dataset.id, 10);
        if (a.dataset.act === 'view') openView(id);
        else if (a.dataset.act === 'edit') openEdit(id);
        else if (a.dataset.act === 'del') openDelete(id);
    });

    // ── FMD's registration of a fund, read-only ──
    // [label, value, wide?] — empty values show a dash, so the form always shows the same fields for a kind
    function infoRows(f) {
        const has = v => v !== null && v !== undefined && String(v).trim() !== '';
        const fy = has(f.fiscal_year) ? 'FY ' + f.fiscal_year : '';
        const bank = [f.bank_name, f.bank_account_no].filter(has).join(' · ');
        if (f.kind === 'NCA') {
            return [
                ['NCA Number', f.reference_id, false, true],
                ['NCA Date', has(f.date) ? fmtDate(f.date) : ''],
                ['NCA Amount', peso(f.amount)],
                ['Fiscal Year', fy],
                ['SARO Reference ID', has(f.parent_reference_id) ? f.parent_reference_id + (f.parent_amount !== null && f.parent_amount !== undefined ? ' · SARO ' + peso(f.parent_amount) : '') : '', false, true],
                ['Designated Bank', bank],
                ['Agency', f.agency_name],
                ['Description', f.description, true],
                ['Remarks', f.remarks, true],
            ];
        }
        const source = [f.fund_source_label, has(f.external_fund_name) ? '(' + f.external_fund_name + ')' : ''].filter(has).join(' ');
        return [
            ['Reference No.', f.reference_id, false, true],
            ['Record', f.type_label],
            ['Funding Agency', f.agency_name],
            ['Approved Funding Amount', peso(f.amount)],
            ['Name / Title', f.description, true],
            ['Fund Source', source],
            ['Type of Funding Authority', f.funding_authority_type_label],
            ['Document Reference No.', f.document_reference_no, false, true],
            ['Date of Agreement', has(f.agreement_date) ? fmtDate(f.agreement_date) : ''],
            ['Subject to Liquidation', f.subject_to_liquidation ? 'Yes' + (has(f.liquidation_deadline) ? ' — deadline ' + fmtDate(f.liquidation_deadline) : '') : 'No'],
            ['Fiscal Year', fy],
            ['Date Recorded', has(f.date) ? fmtDate(f.date) : ''],
            ['Bank Account No.', f.bank_account_no],
            ['Remarks', f.remarks, true],
        ];
    }
    function infoHtml(f) {
        const has = v => v !== null && v !== undefined && String(v).trim() !== '';
        return infoRows(f).filter(r => has(r[1]) || !r[2]).map(function (r) {
            return '<div' + (r[2] ? ' class="ar-wide"' : '') + '><div class="ar-k">' + esc(r[0]) + '</div><div class="ar-v' + (r[3] ? ' ar-mono' : '') + '">'
                + (has(r[1]) ? esc(r[1]) : '—') + '</div></div>';
        }).join('');
    }

    // ── the entry form (Part 1) ──
    function showErr(msg) { showBox('arError', msg); $('arError').scrollIntoView({ block: 'nearest' }); }   // the form is long: bring the message into view
    function prevReceived() {                           // what the fund had received before this receipt
        if (!fund) return 0;
        return round2(Number(fund.received_total || 0) - (editRow ? Number(editRow.amount_received || 0) : 0));
    }
    function renderTotals() {
        const prev = prevReceived();
        $('ar-totals').innerHTML =
            '<div><span>' + (fund.kind === 'NCA' ? 'NCA Amount' : 'Approved Funding Amount') + '</span><b>' + peso(fund.amount) + '</b></div>' +
            '<div><span>' + (editRow ? 'Received before this receipt' : 'Received so far') + '</span><b>' + peso(prev) + '</b></div>' +
            '<div><span>Remaining</span><b>' + peso(round2(fund.amount - prev)) + '</b></div>';
    }
    // A NEW receipt starts with what is still to be received on the fund (what the Remaining box shows) — a suggestion, the field stays fully editable.
    // `amtAuto` is true while the box holds that suggestion; the moment the user types, it is theirs and is never replaced.
    let amtAuto = false;
    function money2(n) { return Number(n).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 }); }
    function setAmtHint() {
        const h = $('ar-amt-hint');
        h.textContent = amtAuto && fund ? 'Remaining balance of this ' + (fund.kind === 'NCA' ? 'NCA' : 'funding agreement') + ' — you can change it.' : '';
        h.style.display = amtAuto && fund ? '' : 'none';
    }
    function suggestAmount() {
        const el = $('ar-amount');
        if (editRow || !fund) return;
        if (el.value.trim() !== '' && !amtAuto) return;          // the user already typed an amount: leave it
        const remaining = round2(Number(fund.amount || 0) - prevReceived());
        if (remaining > 0) { el.value = money2(remaining); amtAuto = true; }
        else { el.value = ''; amtAuto = false; }                  // nothing left to receive (or a previous suggestion that no longer applies)
        setAmtHint();
    }
    function dropSuggestion() {                                   // the fund was un-picked: its suggestion goes with it
        if (!amtAuto) return;
        $('ar-amount').value = '';
        amtAuto = false;
        setAmtHint();
    }
    // the status of the fund once the amount typed is counted — so Treasury sees "Partially Received" / "Full Amount Received" before saving
    function updateStatus() {
        const box = $('ar-status');
        if (!fund) { box.style.display = 'none'; return; }
        box.style.display = '';
        const amt = parseAmt($('ar-amount').value);
        const fa = Number(fund.amount || 0);
        const what = fund.kind === 'NCA' ? 'the NCA amount' : 'the approved funding amount';
        if (!(amt > 0)) {
            box.className = 'ar-status ar-status-idle';
            box.textContent = 'Enter the actual amount received — it is added to what was already received and compared with ' + what + ' to give the status.';
            return;
        }
        const total = round2(prevReceived() + amt);
        const full = total >= round2(fa);
        box.className = 'ar-status ' + (full ? 'ar-status-full' : 'ar-status-partial');
        box.innerHTML = '<strong>' + esc(full ? 'Full Amount Received' : 'Partially Received') + '</strong> — ' + peso(total) + ' received of ' + peso(fa)
            + (full ? (total > fa ? ' · ' + peso(round2(total - fa)) + ' more than ' + esc(what) : '') : ' · ' + peso(round2(fa - total)) + ' still to be received');
    }
    // Comma-separated while typing (the Funding Registry form's money input): digits and one decimal point only, at most 2 decimals, the caret stays
    // with the digit it was next to; the blur below pads to 2 decimals.
    function fmtAmountTyping(str) {
        const s = String(str).replace(/[^\d.]/g, '');
        const dot = s.indexOf('.');
        let intPart = dot === -1 ? s : s.slice(0, dot);
        const dec = dot === -1 ? null : s.slice(dot + 1).replace(/\./g, '').slice(0, 2);
        intPart = intPart.replace(/^0+(?=\d)/, '').replace(/\B(?=(\d{3})+(?!\d))/g, ',');
        return dec === null ? intPart : (intPart || '0') + '.' + dec;
    }
    $('ar-amount').addEventListener('input', function () {
        if (amtAuto) { amtAuto = false; setAmtHint(); }
        const before = this.value;
        const caret = this.selectionStart;
        const sig = before.slice(0, caret).replace(/[^\d.]/g, '').length;   // digits / the point left of the caret
        const formatted = fmtAmountTyping(before);
        if (formatted !== before) {
            this.value = formatted;
            let pos = 0, seen = 0;
            while (pos < formatted.length && seen < sig) { if (/[\d.]/.test(formatted.charAt(pos))) seen++; pos++; }
            this.setSelectionRange(pos, pos);
        }
        updateStatus();
    });
    $('ar-amount').addEventListener('blur', function () {
        const n = parseAmt(this.value);
        this.value = n > 0 ? n.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 }) : '';
        updateStatus();
    });

    function loadFund(id) {
        const seq = ++fundSeq;
        fund = null;
        $('ar-info-wrap').style.display = 'none';
        updateStatus();
        return fetch(API + '/fund/' + id, { headers: authHeaders() })
            .then(r => r.json())
            .then(function (json) {
                if (seq !== fundSeq) return;
                if (!json || !json.success) { showErr((json && json.message) || 'Could not read that record.'); return; }
                fund = json.data;
                $('ar-info').innerHTML = infoHtml(fund);
                renderTotals();
                $('ar-info-wrap').style.display = '';
                suggestAmount();
                updateStatus();
            })
            .catch(function () { if (seq === fundSeq) showErr('Could not reach the server.'); });
    }

    // the funds of one kind, to pick from
    function ensureSources(kind) {
        if (sources[kind]) return Promise.resolve(sources[kind]);
        return fetch(API + '/sources?kind=' + encodeURIComponent(kind), { headers: authHeaders() })
            .then(r => r.json())
            .then(function (json) {
                if (!json || !json.success) { showErr((json && json.message) || 'Could not read the records.'); return []; }
                sources[kind] = json.data || [];
                return sources[kind];
            })
            .catch(function () { showErr('Could not reach the server.'); return []; });
    }
    const pickInput = $('ar-pick'), pickList = $('ar-pick-list');
    function optionHtml(s) {
        const bits = s.kind === 'NCA' || s.type_code === 'NCA'
            ? [s.parent_reference_id ? 'SARO ' + s.parent_reference_id : '', s.fiscal_year ? 'FY ' + s.fiscal_year : '', peso(s.amount)]
            : [s.type_label, s.agency_name, s.fiscal_year ? 'FY ' + s.fiscal_year : '', peso(s.amount)];
        return '<div class="ar-opt" data-id="' + s.id + '"><div><strong>' + esc(s.reference_id || '#' + s.id) + '</strong> ' +
            (s.status === 'NONE' ? '' : statusBadge(s.status)) + '</div><div class="ar-opt-sub">' + esc(bits.filter(Boolean).join(' · ')) + '</div></div>';
    }
    function renderPickList() {
        const kind = $('ar-kind').value;
        const list = sources[kind];
        if (!list) { pickList.innerHTML = '<div class="ar-opt-empty">Loading…</div>'; return; }
        const terms = pickInput.value.trim().toLowerCase().split(/\s+/).filter(Boolean);
        const hit = list.filter(function (s) {
            const hay = [s.reference_id, s.agency_name, s.description, s.parent_reference_id, s.type_label].join(' ').toLowerCase();
            return terms.every(t => hay.indexOf(t) >= 0);
        }).slice(0, 80);
        pickList.innerHTML = hit.length ? hit.map(optionHtml).join('')
            : '<div class="ar-opt-empty">' + (list.length ? 'No match.' : 'No ' + esc(KIND_LABEL[kind]) + ' has been registered yet.') + '</div>';
    }
    function openPickList() { if (pickInput.disabled) return; pickList.style.display = ''; renderPickList(); }
    function closePickList() { pickList.style.display = 'none'; }
    function choose(id) {
        const s = (sources[$('ar-kind').value] || []).find(x => x.id === id);
        if (!s) return;
        $('ar-fund').value = String(id);
        pickInput.value = s.reference_id || '#' + id;
        closePickList();
        hideBox('arError');
        loadFund(id);
    }
    function clearPick() {
        $('ar-fund').value = '';
        pickInput.value = '';
        fund = null; fundSeq++;
        dropSuggestion();
        $('ar-info-wrap').style.display = 'none';
        updateStatus();
    }
    pickInput.addEventListener('focus', openPickList);
    pickInput.addEventListener('click', openPickList);
    pickInput.addEventListener('input', function () {
        if ($('ar-fund').value) { $('ar-fund').value = ''; fund = null; fundSeq++; dropSuggestion(); $('ar-info-wrap').style.display = 'none'; updateStatus(); }   // typing again un-picks
        openPickList();
    });
    pickInput.addEventListener('keydown', function (e) {
        if (e.key === 'Escape') closePickList();
        if (e.key === 'Enter') { e.preventDefault(); const first = pickList.querySelector('.ar-opt'); if (first) choose(parseInt(first.dataset.id, 10)); }
    });
    pickList.addEventListener('mousedown', function (e) {       // mousedown: it fires before the input loses focus
        const o = e.target.closest('.ar-opt');
        if (o) { e.preventDefault(); choose(parseInt(o.dataset.id, 10)); }
    });
    document.addEventListener('mousedown', function (e) { if (!$('ar-combo').contains(e.target)) closePickList(); });

    $('ar-kind').addEventListener('change', function () {
        const kind = this.value;
        clearPick();
        pickInput.disabled = !kind;
        pickInput.placeholder = kind ? 'Click or type to search the ' + KIND_LABEL[kind] + ' records…' : 'Choose the source first';
        $('ar-pick-label').innerHTML = (kind ? esc(KIND_LABEL[kind]) : 'NCA / Funding Agreement') + ' <span class="text-danger">*</span>';
        // the list may still be loading when the user starts typing: show it when it arrives
        if (kind) ensureSources(kind).then(function () { if (pickList.style.display !== 'none' && $('ar-kind').value === kind) renderPickList(); });
    });

    // ── Supporting Documents: the Funding Registry SARO form's list. Each file uploads as soon as it is picked (POST /api/upload/file → its
    //    object key goes in the row's hidden link); the receipt saves the rows together as `documents`, and only when they changed. ──
    const DZ_ICON = '<svg fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M7 16a4 4 0 01-.88-7.903A5 5 0 1115.9 6H16a5 5 0 011 9.9M12 12v9m0-9l-3 3m3-3l3 3"/></svg>';
    const docsEl = $('ar-docs');
    let docsDirty = false;

    function fmtSize(bytes) { return bytes >= 1048576 ? (bytes / 1048576).toFixed(1) + ' MB' : Math.ceil(bytes / 1024) + ' KB'; }

    function addDocRow(label) {
        const row = document.createElement('div');
        row.className = 'ar-doc-row';
        row.innerHTML =
            '<div>' +
                '<label class="ar-doc-label">' + esc(label || 'Supporting Document') + '</label>' +
                '<div class="ar-dz">' +
                    '<input type="file" accept=".pdf,.doc,.docx,.xls,.xlsx,.jpg,.jpeg,.png">' + DZ_ICON +
                    '<p>Drag &amp; drop a file, or click to browse</p>' +
                    '<small>Max 25MB · PDF, DOC, XLS, JPG, PNG</small>' +
                '</div>' +
                '<div class="ar-chip"><span class="ar-chip-name"></span><span class="ar-chip-size"></span><button type="button" class="ar-chip-x">&#10005; Remove</button></div>' +
                '<input type="text" class="fims-input ar-doc-link" placeholder="e.g. https://drive.google.com/…" style="display:none;margin-top:8px;">' +
                '<p class="ar-doc-note"></p>' +
                '<input type="hidden" class="ar-doc-name" value="">' +
            '</div>' +
            '<button type="button" class="ar-doc-rm" title="Remove this row" aria-label="Remove this row">' +
                '<svg width="15" height="15" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12"/></svg>' +
            '</button>';
        docsEl.appendChild(row);
        return row;
    }
    // a document that is already attached (editing): no local File to re-select, so the row goes straight to its chip with the stored name / link
    function addExistingDocRow(name, link, viewUrl) {
        const row = addDocRow(name || 'Supporting Document');
        row.querySelector('.ar-doc-name').value = name || '';
        row.querySelector('.ar-doc-link').value = link || '';
        row.querySelector('.ar-dz').style.display = 'none';
        const nameEl = row.querySelector('.ar-chip-name');
        const url = viewUrl || (/^https?:\/\//i.test(link || '') ? link : '');
        if (url) {
            const a = document.createElement('a');
            a.className = 'ar-chip-name';
            a.href = url; a.target = '_blank'; a.rel = 'noopener';
            a.textContent = name || 'Supporting Document';
            nameEl.replaceWith(a);
        } else {
            nameEl.textContent = name || 'Supporting Document';
        }
        row.querySelector('.ar-chip-size').textContent = 'Previously uploaded';
        row.querySelector('.ar-chip').style.display = 'flex';
        return row;
    }
    function setDocs(list) {
        docsEl.innerHTML = '';
        docsDirty = false;
        if (list && list.length) list.forEach(function (d) { addExistingDocRow(d.document_name, d.link, d.view_url); });
        else addDocRow();
    }
    function docNote(row, message, isError) {
        const n = row.querySelector('.ar-doc-note');
        n.textContent = message || '';
        n.className = 'ar-doc-note' + (isError ? ' error' : '');
        n.style.display = message ? 'block' : 'none';
    }
    function processFile(row, file) {
        docNote(row, '', false);
        // the document name always comes from the file itself — set up front so it survives an oversize fallback
        row.querySelector('.ar-doc-name').value = file.name.replace(/\.[^./]+$/, '');
        docsDirty = true;
        if (file.size > MAX_BYTES) {
            row.querySelector('.ar-dz').style.display = 'none';
            row.querySelector('.ar-chip').style.display = 'none';
            const link = row.querySelector('.ar-doc-link');
            link.style.display = 'block';
            link.focus();
            docNote(row, 'That file is ' + fmtSize(file.size) + ', which is over the 25MB limit. Please provide a link instead.', true);
            return;
        }
        const dz = row.querySelector('.ar-dz');
        dz.classList.add('uploading');
        docNote(row, 'Uploading…', false);
        const fd = new FormData();
        fd.append('file', file);
        fetch(UPLOAD_URL, { method: 'POST', headers: authHeaders(), body: fd })
            .then(r => r.json())
            .then(function (json) {
                if (!json || !json.success) throw new Error((json && json.message) || 'Upload failed. Please try again or use a link instead.');
                row.querySelector('.ar-doc-link').value = json.link;
                row.querySelector('.ar-chip-name').textContent = file.name;
                row.querySelector('.ar-chip-size').textContent = fmtSize(file.size);
                dz.style.display = 'none';
                row.querySelector('.ar-chip').style.display = 'flex';
                docNote(row, '', false);
            })
            .catch(function (e) {
                const fi = row.querySelector('input[type="file"]');
                if (fi) fi.value = '';
                docNote(row, e instanceof TypeError ? 'Could not reach the server. Please try again or use a link instead.' : (e.message || 'Upload failed.'), true);
            })
            .then(function () { dz.classList.remove('uploading'); });
    }
    function clearDocFile(row) {
        row.querySelector('.ar-doc-name').value = '';
        row.querySelector('.ar-doc-link').value = '';
        row.querySelector('.ar-doc-link').style.display = 'none';
        const fi = row.querySelector('input[type="file"]');
        if (fi) fi.value = '';
        row.querySelector('.ar-chip').style.display = 'none';
        row.querySelector('.ar-dz').style.display = 'block';
        docNote(row, '', false);
        docsDirty = true;
    }
    function getDocs() {
        return Array.prototype.map.call(docsEl.querySelectorAll('.ar-doc-row'), function (row) {
            return { document_name: row.querySelector('.ar-doc-name').value.trim(), link: row.querySelector('.ar-doc-link').value.trim() };
        }).filter(d => d.document_name || d.link);
    }
    docsEl.addEventListener('change', function (e) {
        if (e.target.matches('input[type="file"]') && e.target.files && e.target.files[0]) processFile(e.target.closest('.ar-doc-row'), e.target.files[0]);
    });
    docsEl.addEventListener('input', function (e) { if (e.target.matches('.ar-doc-link')) docsDirty = true; });
    docsEl.addEventListener('dragover', function (e) { const dz = e.target.closest('.ar-dz'); if (dz) { e.preventDefault(); dz.classList.add('drag-over'); } });
    docsEl.addEventListener('dragleave', function (e) { const dz = e.target.closest('.ar-dz'); if (dz) dz.classList.remove('drag-over'); });
    docsEl.addEventListener('drop', function (e) {
        const dz = e.target.closest('.ar-dz');
        if (!dz) return;
        e.preventDefault();
        dz.classList.remove('drag-over');
        if (e.dataTransfer.files && e.dataTransfer.files[0]) processFile(dz.closest('.ar-doc-row'), e.dataTransfer.files[0]);
    });
    docsEl.addEventListener('click', function (e) {
        if (e.target.closest('.ar-chip-x')) clearDocFile(e.target.closest('.ar-doc-row'));
        else if (e.target.closest('.ar-doc-rm')) { e.target.closest('.ar-doc-row').remove(); docsDirty = true; }
    });
    $('ar-doc-add').addEventListener('click', function () { addDocRow(); docsDirty = true; });

    // ── Chart of Accounts: the GL → SL the receipt is booked to (the Funding Agency page's block). Both optional.
    //    GL = a 4-segment account of the chart of accounts (1-06-03-010), SL = a child of it with the 5th segment (1-06-03-010-01).
    //    GET /api/agency/gl-options and /sl-options/{gl account_id} feed the two pickers (Active accounts only); "+ Create Sub-Ledger Account" adds the next
    //    GL-NN under the GL (POST /api/accounting/sl/create). The receipt keeps the two account_ids (`coa_account_id`, `sl_code`) — the service checks them again. ──
    const AGENCY_API = '/api/agency';
    const SL_CREATE_URL = '/api/accounting/sl/create';
    async function ledgerReq(url, init) {
        init = init || {};
        const res = await fetch(url, Object.assign({ credentials: 'same-origin' }, init, { headers: authHeaders(init.headers) }));
        const json = await res.json().catch(function () { return null; });
        if (!res.ok || !json || json.success === false) throw new Error((json && json.message) || ('HTTP ' + res.status));
        return json;
    }

    // the searchable pick list: cfg { input, list, fetch(q) -> Promise<items>, label(it), sub(it)?, empty, onPick(it|null) } — a typed value that is not picked is dropped
    function ledgerPicker(cfg) {
        const input = $(cfg.input), list = $(cfg.list);
        let picked = null, items = [], hot = -1, seq = 0, timer = null;
        const close = function () { list.style.display = 'none'; input.setAttribute('aria-expanded', 'false'); hot = -1; };
        // fixed, under the field — or over it when the dialog's bottom edge leaves no room (the dialog's scrolling body would clip an absolute list)
        const place = function () {
            const r = input.getBoundingClientRect(), room = window.innerHeight - r.bottom - 12, h = Math.min(220, list.scrollHeight || 220);
            list.style.position = 'fixed'; list.style.left = r.left + 'px'; list.style.right = 'auto'; list.style.width = r.width + 'px';
            if (room < h && r.top > room) { list.style.top = 'auto'; list.style.bottom = (window.innerHeight - r.top + 4) + 'px'; list.style.maxHeight = Math.min(220, r.top - 12) + 'px'; }
            else { list.style.bottom = 'auto'; list.style.top = (r.bottom + 4) + 'px'; list.style.maxHeight = Math.min(220, Math.max(90, room)) + 'px'; }
        };
        const replace = function () { if (list.style.display !== 'none') place(); };
        window.addEventListener('resize', replace);
        document.addEventListener('scroll', replace, true);       // the dialog body scrolls under the list
        const render = function () {
            list.innerHTML = items.length
                ? items.map(function (it, i) {
                    return '<div class="ar-opt" role="option" data-i="' + i + '">' + esc(cfg.label(it)) + (cfg.sub && cfg.sub(it) ? '<div class="ar-opt-sub">' + esc(cfg.sub(it)) + '</div>' : '') + '</div>';
                }).join('')
                : '<div class="ar-opt-empty">' + esc(cfg.empty || 'Nothing to pick') + '</div>';
            list.style.display = 'block'; input.setAttribute('aria-expanded', 'true'); hot = -1;
            place();
        };
        // a field that already holds a pick lists everything again (its own label would filter the list down to that one entry)
        const run = async function () {
            const mine = ++seq;
            let r = [];
            try { r = await cfg.fetch(picked ? '' : input.value.trim()); } catch (e) { r = []; }
            if (mine !== seq) return;
            items = r || [];
            render();
        };
        const pick = function (it) { picked = it; input.value = cfg.label(it); close(); cfg.onPick(it); };
        input.addEventListener('focus', function () { if (!input.disabled && !input.readOnly) run(); });
        input.addEventListener('input', function () {
            if (picked) { picked = null; cfg.onPick(null); }
            clearTimeout(timer); timer = setTimeout(run, 250);
        });
        input.addEventListener('keydown', function (e) {
            const opts = Array.prototype.slice.call(list.querySelectorAll('.ar-opt'));
            const open = list.style.display !== 'none';
            if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
                e.preventDefault();
                if (!open) { run(); return; }
                hot = e.key === 'ArrowDown' ? Math.min(opts.length - 1, hot + 1) : Math.max(0, hot - 1);
                opts.forEach(function (o, i) { o.classList.toggle('ar-opt-on', i === hot); });
                if (opts[hot]) opts[hot].scrollIntoView({ block: 'nearest' });
            } else if (e.key === 'Enter' && open) {
                e.preventDefault();
                const it = items[hot >= 0 ? hot : 0];
                if (it) pick(it);
            } else if (e.key === 'Escape' && open) { e.stopPropagation(); close(); }
        });
        list.addEventListener('mousedown', function (e) {          // mousedown: it fires before the input loses focus
            const o = e.target.closest('.ar-opt');
            if (!o) return;
            e.preventDefault();
            pick(items[Number(o.dataset.i)]);
        });
        input.addEventListener('blur', function () { setTimeout(function () { close(); if (!picked) input.value = ''; }, 120); });
        return {
            set: function (it) { picked = it; input.value = it ? cfg.label(it) : ''; },
            get: function () { return picked; },
            disable: function (on) { input.disabled = !!on; },
        };
    }

    const ledger = { gl: null, seq: 0, busy: false };
    const paintBox = function (id, html) { const b = $(id); b.innerHTML = html; b.classList.toggle('is-on', !!html); };
    const acctHtml = function (label, it) {
        return it ? '<strong>' + label + '</strong> <span class="ar-lcode">' + esc(it.account_code) + '</span>' + (it.account_title ? ' — ' + esc(it.account_title) : '') : '';
    };
    const showGl = function (it) { paintBox('ar-gl-box', acctHtml('GL:', it)); };
    const showSl = function (it) { paintBox('ar-sl-box', acctHtml('Selected:', it)); };

    // the SL part belongs to the picked GL account: greyed out and off until one is picked
    function ledgerState() {
        const on = !!ledger.gl;
        ledger.slPick.disable(!on);
        $('ar-sl-sect').classList.toggle('is-off', !on);
        $('ar-sl-new').disabled = !on || ledger.busy;
        $('ar-sl-create').disabled = !on || ledger.busy;
        $('ar-sl').placeholder = on ? 'Search the sub-ledgers of ' + ledger.gl.account_code + '…' : 'Select a GL account first…';
    }
    // set from code (a receipt being corrected, a sub-ledger just created) — the pickers' own onPick() only fires on a click
    function ledgerSetGl(it) {
        ledger.seq++;
        ledger.gl = it || null;
        ledger.glPick.set(ledger.gl); showGl(ledger.gl);
        ledger.slPick.set(null); showSl(null);
        $('ar-sl-empty').hidden = true;
        ledgerState();
    }
    function ledgerSetSl(it) { ledger.slPick.set(it || null); showSl(it); }
    function ledgerReset() {
        ledgerSetGl(null);
        $('ar-sl-new').value = '';
        ledgerState();
    }
    // a receipt's stored GL / SL into the block (editing)
    function ledgerFromRow(r) {
        if (!r || !r.coa_account_id) return;
        ledgerSetGl({ account_id: r.coa_account_id, account_code: r.gl_account_code || '', account_title: r.gl_account_title || '' });
        if (r.sl_code) ledgerSetSl({ account_id: r.sl_code, account_code: r.sl_account_code || '', account_title: r.sl_account_title || '' });
        else ledgerProbe();
    }
    // does the picked GL have any sub-ledger? none → the "no child accounts yet" note, and the title of a new one is suggested from the fund's agency
    async function ledgerProbe() {
        const gl = ledger.gl, mine = ++ledger.seq;
        if (!gl) return;
        let rows = [];
        try { rows = (await ledgerReq(AGENCY_API + '/sl-options/' + encodeURIComponent(gl.account_id) + '?search=')).data || []; } catch (e) { return; }
        if (mine !== ledger.seq || ledger.gl !== gl || ledger.slPick.get()) return;
        $('ar-sl-empty').hidden = rows.length > 0;
        if (!rows.length && !$('ar-sl-new').value.trim() && fund && fund.agency_name) $('ar-sl-new').value = fund.agency_name;
    }
    // "+ Create Sub-Ledger Account": the next GL-NN sub-ledger is added to the chart of accounts under the picked GL account, then picked here
    async function ledgerCreate() {
        if (ledger.busy) return;
        hideBox('arError');
        const title = $('ar-sl-new').value.trim();
        if (!ledger.gl) { showErr('Select a GL account first.'); return; }
        if (!title) { showErr('Enter a title for the new sub-ledger.'); $('ar-sl-new').focus(); return; }
        ledger.busy = true; ledgerState();
        try {
            const json = await ledgerReq(SL_CREATE_URL, { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ parent_account_id: ledger.gl.account_id, account_title: title }) });
            const c = json.data || {};
            ledgerSetSl({ account_id: c.account_id, account_code: c.account_code, account_title: c.account_title });
            $('ar-sl-new').value = '';
            $('ar-sl-empty').hidden = true;
            toast(json.message || 'Sub-ledger account created.');
        } catch (e) { showErr(e.message); }
        finally { ledger.busy = false; ledgerState(); }
    }

    // the GL account (4-segment code), then its SL account (the 5th segment under it) — both from the chart of accounts
    ledger.glPick = ledgerPicker({
        input: 'ar-gl', list: 'ar-gl-list', empty: 'No Active GL account matches (a 4-segment code, e.g. 1-06-03-010)',
        fetch: async function (q) { return (await ledgerReq(AGENCY_API + '/gl-options?search=' + encodeURIComponent(q))).data || []; },
        label: function (it) { return it.account_code + ' — ' + it.account_title; }, sub: function (it) { return it.account_type || ''; },
        onPick: function (it) {
            ledger.seq++;
            ledger.gl = it;
            ledger.slPick.set(null); showGl(it); showSl(null);
            $('ar-sl-empty').hidden = true;
            ledgerState();
            hideBox('arError');
            if (it) ledgerProbe();
        },
    });
    ledger.slPick = ledgerPicker({
        input: 'ar-sl', list: 'ar-sl-list', empty: 'No Active sub-ledger under this GL account — create one below',
        fetch: async function (q) {
            return ledger.gl ? ((await ledgerReq(AGENCY_API + '/sl-options/' + encodeURIComponent(ledger.gl.account_id) + '?search=' + encodeURIComponent(q))).data || []) : [];
        },
        label: function (it) { return it.account_code + ' — ' + it.account_title; },
        onPick: function (it) { showSl(it); if (it) $('ar-sl-empty').hidden = true; hideBox('arError'); },
    });
    $('ar-sl-create').addEventListener('click', ledgerCreate);
    // Enter in the title box creates the sub-ledger
    $('ar-sl-new').addEventListener('keydown', function (e) { if (e.key === 'Enter') { e.preventDefault(); ledgerCreate(); } });

    function resetForm() {
        ledgerReset();
        editRow = null; fund = null; fundSeq++;
        amtAuto = false; setAmtHint();
        $('ar-id').value = '';
        $('ar-kind').value = ''; $('ar-kind').disabled = false;
        pickInput.value = ''; pickInput.disabled = true; pickInput.placeholder = 'Choose the source first';
        $('ar-fund').value = '';
        $('ar-pick-label').innerHTML = 'NCA / Funding Agreement <span class="text-danger">*</span>';
        closePickList();
        $('ar-info-wrap').style.display = 'none';
        $('ar-date').value = todayStr();
        $('ar-amount').value = '';
        $('ar-ref').value = '';
        setDocs([]);
        hideBox('arError');
        $('arSaveBtn').disabled = false;
        updateStatus();
    }
    $('arNewBtn').addEventListener('click', function () {
        resetForm();
        $('arModalTitle').textContent = 'Record Actual Fund Receipt';
        openModal('m-ar');
    });
    function openEdit(id) {
        const r = rows.find(x => x.receipt_id === id);
        if (!r) return;
        resetForm();
        editRow = r;
        $('ar-id').value = r.receipt_id;
        $('arModalTitle').textContent = 'Correct Receipt — ' + (r.fund_reference_id || '#' + r.fund_tracking_id);
        // the fund a receipt is for is not changed — to move it, delete the receipt and record another
        $('ar-kind').value = r.kind || '';
        $('ar-kind').disabled = true;
        pickInput.value = r.fund_reference_id || '#' + r.fund_tracking_id;
        pickInput.disabled = true;
        $('ar-fund').value = String(r.fund_tracking_id);
        $('ar-pick-label').innerHTML = esc(KIND_LABEL[r.kind] || 'NCA / Funding Agreement');
        $('ar-date').value = String(r.receipt_date).slice(0, 10);
        $('ar-amount').value = Number(r.amount_received).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
        $('ar-ref').value = r.bank_credit_reference_no || '';
        ledgerFromRow(r);
        setDocs(r.documents || []);
        openModal('m-ar');
        loadFund(r.fund_tracking_id);
    }

    $('arSaveBtn').addEventListener('click', function () {
        hideBox('arError');
        const fundId = $('ar-fund').value;
        if (!editRow && !fundId) { showErr('Select the NCA or funding agreement the money was received for.'); return; }
        if (!$('ar-date').value) { showErr('Receipt Date is required.'); return; }
        const amt = parseAmt($('ar-amount').value);
        if (!(amt > 0)) { showErr('Actual Amount Received must be more than zero.'); return; }
        const ref = $('ar-ref').value.trim();
        if (!ref) { showErr('Bank Credit Reference No. is required.'); return; }
        if (docsEl.querySelector('.ar-dz.uploading')) { showErr('Wait for the Supporting Documents to finish uploading.'); return; }
        const docs = getDocs();
        const noFile = docs.find(d => d.document_name && !d.link);
        if (noFile) { showErr('Supporting Document "' + noFile.document_name + '" has no file or link — upload it again, give a link, or remove the row.'); return; }
        // GL / SL are always sent, so that emptying a picker clears the account; the service checks an account only when it is new or changed
        const gl = ledger.glPick.get(), sl = ledger.slPick.get();
        const payload = { receipt_id: editRow ? editRow.receipt_id : '', fund_tracking_id: fundId, receipt_date: $('ar-date').value, amount_received: amt, bank_credit_reference_no: ref,
            coa_account_id: gl ? gl.account_id : '', sl_code: gl && sl ? sl.account_id : '' };
        if (docsDirty) payload.documents = docs;     // only when they changed — otherwise the receipt keeps the documents it has
        const btn = this;
        btn.disabled = true;
        fetch(API + '/save', { method: 'POST', headers: authHeaders({ 'Content-Type': 'application/json' }), body: JSON.stringify(payload) })
            .then(r => r.json())
            .then(function (json) {
                btn.disabled = false;
                if (!json || !json.success) { showErr((json && json.message) || 'Save failed.'); return; }
                closeModal('m-ar');
                sources.NCA = sources.AGREEMENT = null;      // what each fund has received changed
                const d = json.data || {};
                toast('Receipt saved — ' + (d.status_label || 'recorded') + (d.fund_amount !== undefined ? ' (' + peso(d.received_total) + ' of ' + peso(d.fund_amount) + ')' : ''));
                loadList();
            })
            .catch(function () { btn.disabled = false; showErr('Could not reach the server.'); });
    });

    // ── View details ──
    const acctText = function (code, title) { return code ? '<span class="ar-mono">' + esc(code) + '</span>' + (title ? ' — ' + esc(title) : '') : '—'; };
    // a receipt's GL account over its sub-ledger, codes only (the title on hover) — for the receipt history table
    const ledgerCompact = function (h) {
        const one = function (tag, code, title) { return code ? '<div title="' + esc(title || '') + '"><span class="ar-lcode-tag">' + tag + '</span> <span class="ar-mono">' + esc(code) + '</span></div>' : ''; };
        return one('GL', h.gl_account_code, h.gl_account_title) + one('SL', h.sl_account_code, h.sl_account_title) || '—';
    };
    function openView(id) {
        const r = rows.find(x => x.receipt_id === id);
        if (!r) return;
        $('arViewTitle').textContent = 'Receipt — ' + (r.fund_reference_id || '#' + r.fund_tracking_id);
        $('arViewSub').textContent = (r.type_label || '') + ' · recorded against ' + fmtDate(r.receipt_date);
        const doc = (r.documents || []).length
            ? r.documents.map(d => d.view_url ? '<a href="' + esc(d.view_url) + '" target="_blank" rel="noopener">' + esc(d.document_name) + ' ↗</a>' : esc(d.document_name)).join('<br>')
            : '—';
        const cell = (k, v) => '<div><div class="ar-k">' + esc(k) + '</div><div class="ar-v">' + v + '</div></div>';
        const body = $('arViewBody');
        body.innerHTML = '<div class="ar-sub" style="margin-top:0;">This receipt</div><div class="ar-info">' +
            cell('Receipt Date', fmtDate(r.receipt_date)) + cell('Actual Amount Received', peso(r.amount_received)) +
            cell('Bank Credit Reference No.', '<span class="ar-mono">' + esc(r.bank_credit_reference_no) + '</span>') +
            cell('GL Account', acctText(r.gl_account_code, r.gl_account_title)) + cell('Sub-Ledger', acctText(r.sl_account_code, r.sl_account_title)) +
            cell('Status after this receipt', statusBadge(r.status)) + cell('Supporting Documents', doc) + '</div>' +
            '<div id="arViewFund"><div class="ar-opt-empty">Loading the fund record…</div></div>';
        openModal('m-ar-view');
        fetch(API + '/fund/' + r.fund_tracking_id, { headers: authHeaders() })
            .then(x => x.json())
            .then(function (json) {
                const box = $('arViewFund');
                if (!json || !json.success) { box.innerHTML = '<div class="ar-opt-empty">' + esc((json && json.message) || 'Could not read the fund record.') + '</div>'; return; }
                const f = json.data;
                const hist = (f.receipts || []).map(function (h) {
                    return '<tr' + (h.receipt_id === r.receipt_id ? ' class="ar-hist-on"' : '') + '><td>' + fmtDate(h.receipt_date) + '</td><td class="r">' + peso(h.amount_received) +
                        '</td><td><span class="ar-mono">' + esc(h.bank_credit_reference_no) + '</span></td><td>' + ledgerCompact(h) + '</td><td class="r">' + peso(h.received_to_date) +
                        '</td><td>' + statusBadge(h.status) + '</td></tr>';
                }).join('');
                box.innerHTML =
                    '<div class="ar-sub">As registered by FMD <span class="ar-sub-note">— ' + esc(f.type_label) + '</span></div><div class="ar-info">' + infoHtml(f) + '</div>' +
                    '<div class="ar-totals"><div><span>' + (f.kind === 'NCA' ? 'NCA Amount' : 'Approved Funding Amount') + '</span><b>' + peso(f.amount) + '</b></div>' +
                    '<div><span>Received in all</span><b>' + peso(f.received_total) + '</b></div><div><span>Remaining</span><b>' + peso(f.balance) + '</b></div></div>' +
                    '<div class="ar-sub">All receipts of this fund (' + (f.receipts || []).length + ') <span class="ar-sub-note">— now ' + esc(f.status_label) + '</span></div>' +
                    '<table class="ar-hist"><thead><tr><th>Date</th><th class="r">Amount</th><th>Bank Credit Ref No.</th><th>GL / Sub-Ledger</th><th class="r">Received to Date</th><th>Status</th></tr></thead><tbody>' + hist + '</tbody></table>';
            })
            .catch(function () { $('arViewFund').innerHTML = '<div class="ar-opt-empty">Could not reach the server.</div>'; });
    }

    // ── Delete ──
    let delId = 0;
    function openDelete(id) {
        const r = rows.find(x => x.receipt_id === id);
        if (!r) return;
        delId = id;
        hideBox('arDelError');
        $('arDelText').innerHTML = 'Remove the receipt of <strong>' + peso(r.amount_received) + '</strong> (' + fmtDate(r.receipt_date) + ', ref. <span class="ar-mono">' + esc(r.bank_credit_reference_no) +
            '</span>) for <strong>' + esc(r.fund_reference_id || '#' + r.fund_tracking_id) + '</strong>? It no longer counts toward what was received, so the status of the fund is worked out again.';
        $('arDelConfirm').disabled = false;
        openModal('m-ar-del');
    }
    $('arDelConfirm').addEventListener('click', function () {
        const btn = this;
        btn.disabled = true;
        fetch(API + '/delete/' + delId, { method: 'DELETE', headers: authHeaders() })
            .then(r => r.json())
            .then(function (json) {
                btn.disabled = false;
                if (!json || !json.success) { showBox('arDelError', (json && json.message) || 'Delete failed.'); return; }
                closeModal('m-ar-del');
                sources.NCA = sources.AGREEMENT = null;
                toast('Receipt deleted.');
                loadList();
            })
            .catch(function () { btn.disabled = false; showBox('arDelError', 'Could not reach the server.'); });
    });

    // ── Boot ──
    loadList();
})();
</script>
