<?php
namespace PHPMaker2024\FIMS;

// Disbursement Voucher VIEW modal — a partial included by app/pages/voucher.php (not a page of its
// own). Print opens the official DV (General Form No. 1, DvPrintService) in the shared print preview
// included at the end. Printing this DV's own Journal Entry Voucher(s) (JevPrintService) is done from
// the Journal Entry Voucher register instead (each row's own Print action there).
//
// API:  vr_open(id)
//       vr_close()
//
// Fonts and nha-fims.css are loaded by the including page.
if (!isset($_vr_api)) {
    $_vr_api = rtrim((string) Config('API.FIMS_URL'), '/');
    $_vr_api = preg_match('~/api$~', $_vr_api) ? $_vr_api : $_vr_api . '/api';
}
// Mirrors DisbursementVoucherService::authorizeTransition() for UX only (hiding a button here is
// cosmetic — the API is what actually enforces it); superadmin (uac.users.user_level_id = '-1')
// bypasses like everywhere else — GlobalService::getUserRcScope() would be the shared helper for
// this, but app/lib isn't autoloaded in page context (only app/api.php requires it), so this is
// inlined the same way $_vr_rcId already was. NOT IsSysAdmin(), which only tracks PHPMaker's own
// hardcoded admin-login path and is never true for a DB-authenticated user.
$_vr_currentUserId = (int) CurrentUserID();
$_vr_userRow        = $_vr_currentUserId > 0
    ? ExecuteRow("SELECT user_level_id, rc_id FROM uac.users WHERE user_id = {$_vr_currentUserId}", 'DB')
    : null;
$_vr_isSysAdmin    = !$_vr_userRow || SameText((string) $_vr_userRow['user_level_id'], '-1');
$_vr_rcId          = $_vr_isSysAdmin ? null : ($_vr_userRow['rc_id'] ?? null);
// Which role cards this user sees ($_vf_showBoxA / $_vf_showBoxB / $_vf_showAcct) — the SAME cards the add / edit form shows while the DV is a draft;
// once it is submitted they live here (the View modal is the DV's form from FMD on).
if (!isset($_vf_showBoxA)) {
    include __DIR__ . '/card-roles.php';
}
?>

<style>
/* Details (left) + live Print Preview (right) — vr_loadPreview(); same look as Process RFA's mpr-split. */
#vr-root .vr-split { display: flex; flex: 1 1 auto; min-height: 0; overflow: hidden; }
#vr-root .vr-body-col { flex: 1 1 58%; min-width: 0; overflow-y: auto; }
#vr-root .vr-preview-pane { flex: 1 1 42%; min-width: 0; display: flex; flex-direction: column; border-left: 1px solid var(--afims-border, #E4ECF2); background: var(--afims-surface, #FFFFFF); }
#vr-root .vr-preview-pane[hidden] { display: none; }
#vr-root .nha-modal.u-modal-full { height: 90vh; }   /* full height while the preview shows, so a short DV still gets a readable PDF pane */
#vr-root .vr-preview-hdr { flex-shrink: 0; display: flex; align-items: center; justify-content: space-between; min-height: 40px; box-sizing: border-box; padding: 6px 16px; font-size: 11px; font-weight: 700; letter-spacing: .05em; text-transform: uppercase; color: var(--afims-text-secondary, #475569); border-bottom: 1px solid var(--afims-border, #E4ECF2); }
#vr-root .vr-preview-frame { flex: 1 1 auto; width: 100%; min-height: 0; border: none; background: #fff; }
#vr-root .vr-preview-frame[hidden], #vr-root .vr-preview-msg[hidden] { display: none; }
#vr-root .vr-preview-msg { padding: 18px; text-align: center; font-size: 12.5px; color: #8A94A6; }
@media (max-width: 991.98px) {
    #vr-root .vr-split { flex-direction: column; overflow-y: auto; }
    #vr-root .vr-body-col { overflow-y: visible; }
    #vr-root .vr-preview-pane { border-left: none; border-top: 1px solid var(--afims-border, #E4ECF2); min-height: 520px; }
}
    #vr-root :is(.nha-mono, .nha-amt, .u-font-mono, .fims-mono, .amt-cell) { font-family: var(--font-body); font-variant-numeric: tabular-nums; } /* plain zero, no dotted-zero glyph */
#vr-root .vr-card { background: var(--afims-surface, #fff); border: 1px solid var(--afims-border, #E4ECF2); border-radius: 12px; padding: 16px 18px; margin-bottom: 14px; }
#vr-root .vr-card-title { font-size:var(--fs-sm); font-weight: 700; text-transform: uppercase; letter-spacing: .05em; color: var(--afims-text-muted, #62657E); margin: 0 0 12px; }
/* A monthly Remittance DV's Amount to Remit — the same table as the Create DV form's "B. Amount to Remit" (Remittance List page): a row per tax (Tax Type · Amount);
   a clicked tax opens its rows (Tax Code · Nature of Payment · Rate · Amount) ending with its total; the total to remit last */
#vr-root .vr-rs { font-size: var(--fs-base); }
#vr-root .vr-rs-tbl { width: 100%; border-collapse: collapse; margin: 4px 0 8px; }
#vr-root .vr-rs-tbl th { text-align: left; font-size: var(--fs-xs); font-weight: 700; color: var(--afims-text-muted, #62657E); padding: 4px 6px; border-bottom: 1px solid var(--afims-border, #E4ECF2); }
#vr-root .vr-rs-tbl td { padding: 4px 6px; border-bottom: 1px dashed var(--afims-border, #E4ECF2); }
#vr-root .vr-rs-tbl .r { text-align: right; font-variant-numeric: tabular-nums; white-space: nowrap; }
#vr-root .vr-rs-tbl .m { font-family: var(--font-body); font-variant-numeric: tabular-nums; }
#vr-root .vr-rs-amt tr.vr-rs-tax { cursor: pointer; }
#vr-root .vr-rs-amt tr.vr-rs-tax:hover td { background: var(--afims-surface-subtle, #F4F7FA); }
#vr-root .vr-rs-amt tr.vr-rs-tax:focus-visible { outline: 2px solid var(--afims-primary, #2563eb); outline-offset: -2px; }
#vr-root .vr-rs-amt tr.vr-rs-tax > td { padding: 9px 8px; font-weight: 600; }
#vr-root .vr-rs-chev { display: inline-block; width: 16px; margin-right: 6px; text-align: center; color: var(--afims-text-muted, #62657E); transition: transform .15s; }
#vr-root .vr-rs-chev.open { transform: rotate(90deg); }
#vr-root .vr-rs-amt tr.vr-rs-open > td { padding: 0; background: var(--afims-surface-subtle, #F4F7FA); }
#vr-root .vr-rs-sub { margin: 0;  table-layout: fixed; }
#vr-root .vr-rs-sub :is(th, td):last-child { padding-right: 8px; }
#vr-root .vr-rs-sub :is(th, td):first-child { padding-left: 30px; }
#vr-root .vr-rs-sub td { vertical-align: top; }
#vr-root .vr-rs-sub tr:last-child td { border-bottom: 0; }
#vr-root .vr-rs-sub tr.tot td { font-weight: 700; border-top: 1px solid var(--afims-border, #E4ECF2); }
#vr-root .vr-rs-sub tr.tot td.nm { text-align: right; }
#vr-root .vr-rs-amt tfoot td { border-bottom: 0; }
#vr-root .vr-rs-amt tfoot tr:first-child td { border-top: 2px solid var(--afims-border, #E4ECF2); }
#vr-root .vr-rs-amt tfoot tr.grand td { padding: 12px 8px; font-weight: 700; background: var(--afims-surface-subtle, #F4F7FA); }
#vr-root .vr-rs-amt tfoot tr.grand td:first-child { font-size: var(--fs-sm); text-transform: uppercase; letter-spacing: .04em; color: var(--afims-text-muted, #62657E); }
#vr-root .vr-rs-amt tfoot tr.grand td:first-child small { font-size: inherit; font-weight: 600; text-transform: none; letter-spacing: 0; }
#vr-root .vr-rs-amt tfoot tr.grand td.r { font-size: var(--fs-xl); }
/* Font sizes of the Amount-to-Remit tables. _shared/js/custom.js injects `td, th { font-size: calc(1em * var(--td-scale)) !important }`, so a cell inside the opened
   tax's nested table compounds the scale of the cell around it and came out far too large; a normal declaration cannot beat that rule, so these are !important too
   and use rem × --td-scale (the Theme Settings table-size control still scales them). */
#vr-root .vr-rs-tbl th { font-size: calc(0.6875rem * var(--td-scale, 1)) !important; }   /* 11px headings */
#vr-root .vr-rs-tbl td { font-size: calc(0.75rem * var(--td-scale, 1)) !important; }   /* 12px rows */
#vr-root .vr-rs-amt tr.vr-rs-tax > td { font-size: calc(0.8125rem * var(--td-scale, 1)) !important; }   /* 13px tax rows */
#vr-root .vr-rs-amt tfoot tr.grand td { font-size: calc(0.75rem * var(--td-scale, 1)) !important; }
#vr-root .vr-rs-amt tfoot tr.grand td.r { font-size: calc(0.9375rem * var(--td-scale, 1)) !important; }   /* 15px total to remit */
#vr-root dl.vr-dl { display: grid; grid-template-columns: repeat(2, 1fr); gap: 10px 20px; margin: 0; }
#vr-root dl.vr-dl.vr-dl3 { grid-template-columns: repeat(3, 1fr); }
#vr-root dl.vr-dl dt { font-size:var(--fs-2xs); font-weight: 700; text-transform: uppercase; letter-spacing: .05em; color: var(--afims-text-muted, #62657E); margin: 0; }
#vr-root dl.vr-dl dd { font-size:var(--fs-md); font-weight: 600; color: var(--afims-text, #1e293b); margin: 2px 0 0; }
#vr-root .vr-particulars { font-size:var(--fs-base); line-height: 1.6; white-space: pre-wrap; }
#vr-root .vr-a-grid { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 16px 20px; }
#vr-root .vr-a-f dt { font-size:var(--fs-2xs); font-weight: 700; text-transform: uppercase; letter-spacing: .05em; color: var(--afims-text-muted, #62657E); margin: 0; }
#vr-root .vr-a-f dd { font-size:var(--fs-md); font-weight: 600; color: var(--afims-text, #1e293b); margin: 2px 0 0; word-break: break-word; }
#vr-root .vr-a-full { grid-column: 1 / -1; }
#vr-root .vr-fund-select { width: 100%; max-width: 520px; height: 40px; padding: 0 36px 0 12px; border: 1px solid var(--afims-border, #E4ECF2); border-radius: 10px; background-color: var(--afims-surface, #fff); color: var(--afims-text, #1e293b); font-size: var(--fs-md); font-weight: 500; cursor: pointer; }
/* Role cards (Certification Box A, Obligation / Object Code Box B, Funds Certification, Pre-Audit Checklist, Journal, Accounting Certification) */
#vr-root .vr-rc-tbl { width: 100%; border-collapse: collapse; font-size: var(--fs-base); }
#vr-root .vr-rc-tbl td { padding: 8px 6px; border-bottom: 1px solid var(--afims-border, #E4ECF2); vertical-align: middle; }
#vr-root .vr-rc-tbl tr:last-child td { border-bottom: none; }
#vr-root .vr-rc-tbl td:first-child { width: 40px; color: var(--afims-text-muted, #62657E); }
#vr-root .vr-rc-tbl td:last-child { width: 46%; text-align: right; font-weight: 700; font-variant-numeric: tabular-nums; }
#vr-root .vr-rc-tbl td:last-child input { width: 100%; box-sizing: border-box; font: inherit; font-weight: 400; padding: 8px 12px; border: 1px solid var(--afims-border, #E4ECF2); border-radius: 8px; background: var(--afims-surface, #fff); color: var(--afims-text, #1e293b); }
#vr-root .vr-rc-tbl td:last-child input.vr-rc-amt { text-align: right; font-variant-numeric: tabular-nums; }
/* read-only figures (Obligation, Box B) look like plain values, not boxes to type in */
#vr-root .vr-rc-tbl td:last-child input[readonly] { border-color: transparent; background: transparent; box-shadow: none; outline: none; cursor: default; caret-color: transparent; text-align: right; font-weight: 600; padding-left: 0; padding-right: 0; }
#vr-root .vr-rc-tbl tr.vr-rc-total td { font-weight: 700; background: var(--afims-surface-subtle, #F4F7FA); }
#vr-root .vr-rc-check { display: flex; align-items: flex-start; gap: 10px; margin-top: 12px; font-size: var(--fs-base); cursor: pointer; }
#vr-root .vr-rc-check:first-child { margin-top: 0; }
#vr-root .vr-rc-check input { margin-top: 3px; flex: none; }
#vr-root .vr-rc-hint { margin: 8px 0 0; font-size: var(--fs-sm); color: var(--afims-text-muted, #62657E); }
#vr-root .vr-rc-sub { margin: 14px 0 0; padding-top: 12px; border-top: 1px solid var(--afims-border, #E4ECF2); }
#vr-root .vr-fund-select:focus { outline: none; border-color: var(--afims-primary, #0B2C7A); box-shadow: 0 0 0 3px var(--afims-primary-soft, rgba(11,44,122,.12)); }
#vr-root .vr-fund-bal { display: inline-flex; align-items: center; gap: 8px; margin-top: 8px; padding: 6px 12px; border: 1px solid var(--afims-border, #E4ECF2); border-radius: 10px; background: var(--afims-surface-alt, #F5F8FB); font-size: var(--fs-sm); font-weight: 500; color: var(--afims-text-muted, #62657E); }
#vr-root .vr-fund-bal b { font-size: var(--fs-md); font-weight: 700; color: var(--afims-text, #1e293b); }
#vr-root .vr-fund-bal-unk { font-style: italic; }
/* A monthly Remittance DV's section A: DV Date and Payee Name side by side, Particulars full width — each value in a box like the Create DV form's fields */
#vr-root .vr-a-grid.vr-a-remit { grid-template-columns: repeat(2, minmax(0, 1fr)); }
#vr-root .vr-a-remit .vr-a-f dt { margin-bottom: 6px; }
#vr-root .vr-a-remit .vr-a-f dd { margin: 0; padding: 11px 14px; border: 1px solid var(--afims-border, #E4ECF2); border-radius: 10px; background: var(--afims-surface, #fff); font-weight: 500; }
#vr-root .vr-a-remit .vr-a-f dd.vr-particulars { min-height: 4.6em; }
@media (max-width: 768px) { #vr-root .vr-a-grid.vr-a-remit { grid-template-columns: 1fr; } }
@media (max-width: 768px) { #vr-root .vr-a-grid { grid-template-columns: 1fr; } }
#vr-root .vr-ledger { border-collapse: collapse; width: 100%; font-size:var(--fs-base); }
#vr-root .vr-ledger td { padding: 6px 4px; border-bottom: 1px solid var(--afims-surface-subtle, #F4F7FA); }
#vr-root .vr-ledger td.vr-l-label { color: var(--afims-text-muted, #62657E); font-weight: 600; width: 55%; }
#vr-root .vr-ledger td.vr-l-val { text-align: right; font-family:var(--font-body);font-variant-numeric:tabular-nums; font-weight: 600; }
#vr-root .vr-ledger tr.vr-l-total td { border-top: 2px solid var(--afims-border, #E4ECF2); border-bottom: none; font-weight: 700; }
#vr-root .vr-net { display: flex; align-items: center; justify-content: space-between; gap: 16px; padding: 12px 18px; margin-bottom: 14px;
    border: 2px solid var(--afims-primary-soft, #E6EBF6); border-radius: 12px;
    background: linear-gradient(to right, var(--afims-primary-soft, #E6EBF6), var(--afims-surface, #fff)); }
#vr-root .vr-net small { display: block; font-size:var(--fs-xs); text-transform: uppercase; letter-spacing: .05em; color: var(--afims-text-muted, #62657E); }
#vr-root .vr-net strong { font-family:var(--font-body);font-variant-numeric:tabular-nums; font-size:var(--fs-2xl); color: var(--afims-primary-text, #0035A9); }
#vr-root .vr-rejection { padding: 10px 14px; background: var(--afims-danger-soft, #FAE1E3); border-left: 4px solid var(--afims-danger, #DC3545); border-radius: 8px; font-size:var(--fs-base); color: var(--afims-danger-text, #8F222D); margin-bottom: 14px; }
#vr-root .vje-remove { background: none; border: none; cursor: pointer; color: var(--afims-danger, #DC3545); padding: 4px 6px; border-radius: 5px; font-size:var(--fs-lg); line-height: 1; }
#vr-root .vje-remove:hover { background: var(--afims-danger-soft, #FAE1E3); }
/* Accounting's editable Deduction / ATC rows — same blocks and "+ TYPE" pills as the entry form (form.php). */
#vr-root .vje-row { position: relative; margin-bottom: 10px; }
#vr-root .vje-row .vje-remove { position: absolute; top: 0; right: 0; }
#vr-root .vje-grid2 { display: grid; grid-template-columns: repeat(2, 1fr); gap: 8px; margin-top: 6px; }
#vr-root .vje-grid3 { display: grid; grid-template-columns: repeat(3, 1fr); gap: 8px; margin-top: 6px; }
/* Deduction rows laid out like the entry form's (form.php .vf-ded-row): name on the left, Rate and Amount
   columns on the right, one hairline between rows. The VAT block keeps its own layout. */
#vr-root .vje-ded-row:not([data-vat="1"]), #vr-root .vr-ro-ded {
    display: grid; grid-template-columns: minmax(0, 1fr) 180px 170px 44px; align-items: center; margin: 0; padding: 10px 14px; border-top: 1px solid var(--afims-border); }
#vr-root .vje-ded-row:not([data-vat="1"]) > .vr-ded-label, #vr-root .vr-ro-ded > .vr-ded-label { grid-column: 1; grid-row: 1; margin: 0; font-weight: 400; font-size:var(--fs-md); color: var(--afims-text, #1C1E29); }
#vr-root .vje-ded-row:not([data-vat="1"]) > .vje-grid2, #vr-root .vr-ro-ded > .vje-grid2 { display: contents; }
#vr-root .vje-ded-row:not([data-vat="1"]) > .vje-grid2 > .vje-fg:nth-child(1), #vr-root .vr-ro-ded > .vje-grid2 > .vje-fg:nth-child(1) { grid-column: 2; grid-row: 1; padding-right: 14px; margin: 0; }
#vr-root .vje-ded-row:not([data-vat="1"]) > .vje-grid2 > .vje-fg:nth-child(2), #vr-root .vr-ro-ded > .vje-grid2 > .vje-fg:nth-child(2) { grid-column: 3; grid-row: 1; margin: 0; }
#vr-root .vje-ded-row:not([data-vat="1"]) > .vje-grid2 label, #vr-root .vr-ro-ded > .vje-grid2 label { display: none; }
#vr-root .vje-ded-row:not([data-vat="1"]) input, #vr-root .vr-ro-ded input { text-align: right; }
#vr-root .vje-ded-row:not([data-vat="1"]) > .vje-fg, #vr-root .vr-ro-ded > .vje-fg { grid-column: 1 / -1; grid-row: 2; }
#vr-root .vje-ded-row:not([data-vat="1"]) > .vje-remove { position: static; grid-column: 4; grid-row: 1; justify-self: center; }

/* ATC row: Less: [ATC code] | Tax base (₱) | Rate % | Withholding tax | x — all in one row, Tax Base always
   server-computed/read-only (vje_applyAtcLock()). Same layout as form.php's .vf-atc-row. */
#vr-root .vje-atc-row, #vr-root .vr-ro-atc {
    display: grid; grid-template-columns: minmax(0, 1fr) 250px 170px 170px 44px; align-items: center; margin: 0; padding: 10px 14px; border-top: 1px solid var(--afims-border); }
#vr-root .vje-atc-row > .vje-grid3, #vr-root .vr-ro-atc > .vje-grid3 { display: contents; }
#vr-root .vje-atc-row .vr-ded-label, #vr-root .vr-ro-atc .vr-ded-label { display: none; }
#vr-root .vje-atc-row > .vje-atc-codefg label, #vr-root .vr-ro-atc > .vje-fg:nth-child(2) label,
#vr-root .vje-atc-row > .vje-grid3 > .vje-fg:nth-child(1) label, #vr-root .vr-ro-atc > .vje-grid3 > .vje-fg:nth-child(1) label,
#vr-root .vje-atc-row > .vje-grid3 > .vje-fg:nth-child(3) label, #vr-root .vr-ro-atc > .vje-grid3 > .vje-fg:nth-child(3) label { display: none; } /* Code / Rate / Withholding Tax labels stay hidden — only Tax Base's shows */
#vr-root .vje-atc-row input, #vr-root .vr-ro-atc input { text-align: right; }
#vr-root .vje-atc-row > .vje-atc-codefg, #vr-root .vr-ro-atc > .vje-fg:nth-child(2) { grid-column: 1; grid-row: 1; margin: 0; padding-right: 14px; }
#vr-root .vje-atc-row > .vje-atc-codefg input, #vr-root .vr-ro-atc > .vje-fg:nth-child(2) input { text-align: left; }
#vr-root .vje-atc-row > .vje-grid3 > .vje-fg:nth-child(1), #vr-root .vr-ro-atc > .vje-grid3 > .vje-fg:nth-child(1) { grid-column: 3; grid-row: 1; padding-right: 14px; margin: 0; } /* Rate */
#vr-root .vje-atc-row > .vje-grid3 > .vje-fg:nth-child(2), #vr-root .vr-ro-atc > .vje-grid3 > .vje-fg:nth-child(2) { grid-column: 2; grid-row: 1; margin: 0; padding-right: 14px; display: flex; align-items: center; gap: 8px; } /* Tax Base */
#vr-root .vje-atc-row > .vje-grid3 > .vje-fg:nth-child(2) label, #vr-root .vr-ro-atc > .vje-grid3 > .vje-fg:nth-child(2) label { display: block; font-size:var(--fs-sm); font-weight: 400; text-transform: none; letter-spacing: 0; color: var(--afims-text-muted, #62657E); white-space: nowrap; margin: 0; flex-shrink: 0; }
#vr-root .vje-atc-row > .vje-grid3 > .vje-fg:nth-child(2) input, #vr-root .vr-ro-atc > .vje-grid3 > .vje-fg:nth-child(2) input { flex: 1; min-width: 0; }
#vr-root .vje-atc-row > .vje-grid3 > .vje-fg:nth-child(3), #vr-root .vr-ro-atc > .vje-grid3 > .vje-fg:nth-child(3) { grid-column: 4; grid-row: 1; margin: 0; } /* Withholding Tax */
#vr-root .vje-atc-row > .vje-remove { position: static; grid-column: 5; grid-row: 1; justify-self: center; }
/* editable VAT row (Accounting stage): same one-line layout as the entry form — Less: VAT withheld (Inclusive | Exclusive) | rate | amount | x */
#vr-root .vje-ded-row[data-vat="1"] { display: grid; grid-template-columns: minmax(0, 1fr) 180px 170px 44px; align-items: center; margin: 0; padding: 10px 14px; border-top: 1px solid var(--afims-border); }
#vr-root .vje-ded-row[data-vat="1"] > .vr-ded-label { grid-column: 1; grid-row: 1; margin: 0; font-weight: 400; font-size:var(--fs-md); color: var(--afims-text, #1C1E29); }
#vr-root .vje-ded-row[data-vat="1"] .vje-vat-types { display: inline-flex; margin: 0 0 0 10px; gap: 6px; vertical-align: middle; }
#vr-root .vje-ded-row[data-vat="1"] .vje-vat-opt { padding: 4px 10px; font-size:var(--fs-sm); }
#vr-root .vje-ded-row[data-vat="1"] > .vr-vat-rate { grid-column: 2; grid-row: 1; padding-right: 14px; margin: 0; }
#vr-root .vje-ded-row[data-vat="1"] > .vr-vat-wamt { grid-column: 3; grid-row: 1; margin: 0; }
#vr-root .vje-ded-row[data-vat="1"] .vr-vat-rate input, #vr-root .vje-ded-row[data-vat="1"] .vr-vat-wamt input { text-align: right; }
/* VAT row: Rate %, Amount and remove (x) hidden (inputs kept in the DOM: vje_recalcDeductions reads them) */
#vr-root .vje-ded-row[data-vat="1"] > .vr-vat-rate, #vr-root .vje-ded-row[data-vat="1"] > .vr-vat-wamt, #vr-root .vje-ded-row[data-vat="1"] > .vje-remove { display: none; }
/* Exclusive VAT: Rate % (defaults to 12) and Amount are shown */
#vr-root .vje-ded-row[data-vat="1"][data-vat-type="exclusive"] > .vr-vat-rate, #vr-root .vje-ded-row[data-vat="1"][data-vat-type="exclusive"] > .vr-vat-wamt { display: block; }
#vr-root .vje-ded-row[data-vat="1"] > .vje-remove { position: static; grid-column: 4; grid-row: 1; justify-self: center; }
#vr-root .vje-ded-row[data-vat="1"] > .vr-vat-info { grid-column: 1 / -1; grid-row: 2; margin-top: 6px; font-size:var(--fs-sm); color: var(--afims-text-muted, #62657E); }
#vr-root .vr-vat-info input { width: 110px; padding: 2px 6px; border: 0; border-bottom: 1px dashed var(--afims-border, #B9C4D0); background: transparent !important; font-size:var(--fs-sm); text-align: right; color: inherit; }
#vr-root .vje-ded-row[data-vat="1"] > .vje-vat-hint { grid-column: 1 / -1; grid-row: 3; margin-top: 2px; font-size:var(--fs-xs); color: var(--afims-text-muted, #62657E); }
#vr-root .vr-ded-section > :first-child, #vr-root #vje-ded-list > :first-child { border-top: 0; }
#vr-root .vje-fg label { display: block; font-size:var(--fs-2xs); font-weight: 700; text-transform: uppercase; letter-spacing: .05em; color: var(--afims-text-muted, #62657E); margin-bottom: 3px; }
#vr-root .vje-fg input, #vr-root .vje-fg select { width: 100%; font-size:var(--fs-base); padding: 8px 12px; border: 1px solid var(--afims-border, #E4ECF2); border-radius: 8px; box-sizing: border-box; font-family: inherit; background: var(--afims-surface, #fff); color: var(--afims-text, #1e293b); }
#vr-root .vje-fg input[readonly] { background: var(--afims-surface-subtle, #F4F7FA); cursor: default; pointer-events: none; user-select: none; }
#vr-root .vje-fg input[readonly]:focus { outline: none; box-shadow: none; border-color: var(--afims-border, #E4ECF2); }
/* Amount column: the box text sits 12px inside its box, so the header, Gross and Net values are inset the same 12px to line up with it */
#vr-root .vr-bd-table th:nth-child(4), #vr-root .vr-bd-gross td:nth-child(4) { padding-right: 26px; }
#vr-root .vr-net-row { display: flex; justify-content: space-between; align-items: center; padding: 12px 70px 12px 14px; background: var(--afims-surface-subtle); border-top: 1px solid var(--afims-border); font-size:var(--fs-md); color: var(--afims-heading); }
#vr-root .vr-net-row b { font-family:var(--font-body);font-variant-numeric:tabular-nums; font-size:var(--fs-md); }
#vr-root .vr-acct-hint { font-family:var(--font-body);font-variant-numeric:tabular-nums; font-size:var(--fs-sm); font-weight: 400; color: var(--afims-text-muted, #62657E); white-space: nowrap; }
#vr-root .vr-ded-label .vr-acct-hint { margin-left: 6px; }
#vr-root .vje-atc-codefg, #vr-root .vr-ro-atc > .vje-fg:nth-child(2) { display: flex; align-items: center; gap: 10px; }
#vr-root .vje-atc-codefg > input, #vr-root .vr-ro-atc > .vje-fg:nth-child(2) > input { flex: 0 1 430px; min-width: 0; }
#vr-root .vr-ded-types { display: flex; align-items: center; gap: 8px; padding: 10px 14px; border-top: 1px solid var(--afims-border); }
#vr-root .vr-ded-less { font-size:var(--fs-base); color: var(--afims-text, #1C1E29); }
#vr-root .vr-ded-add-select {
    width: auto; min-width: 190px; padding: 7px 12px; border: 1px dashed var(--afims-border, #B9C4D0); border-radius: 8px;
    background: transparent; color: var(--afims-text-muted, #62657E); font-size:var(--fs-base); font-family: inherit; cursor: pointer;
}
#vr-root .vr-ded-add-select:hover, #vr-root .vr-ded-add-select:focus { border-color: var(--afims-heading-fill, #000E3E); outline: none; }
#vr-root .vr-ded-type-btn { display: inline-flex; align-items: center; gap: 6px; padding: 7px 14px; border-radius: 20px; border: 1px solid var(--afims-border, #E4ECF2); background: var(--afims-surface, #FFFFFF);
    color: var(--afims-heading-fill, #000E3E); font-size:var(--fs-sm); font-weight: 600; letter-spacing: .02em; cursor: pointer; transition: background .15s, border-color .15s; }
#vr-root .vr-ded-type-btn:hover { background: var(--afims-surface-subtle, #F4F7FA); border-color: var(--afims-heading-fill, #000E3E); }
#vr-root .vr-ledger input, #vr-root .vr-ledger select { width: 100%; font-size:var(--fs-sm); padding: 6px 8px; border: 1px solid var(--afims-border, #E4ECF2); border-radius: 6px; box-sizing: border-box; font-family: inherit; }
#vr-root .vje-section-hdr { display: flex; justify-content: space-between; align-items: center; margin-bottom: 12px; }
#vr-root .vje-badge { font-size:var(--fs-2xs); font-weight: 700; text-transform: uppercase; letter-spacing: .04em; padding: 3px 9px; border-radius: 999px;
    background: var(--afims-success-soft, #DBF2E5); color: var(--afims-success-hover, #0C7539); }
#vr-root .vje-amt-badge { font-size:var(--fs-xs); font-weight: 700; padding: 4px 10px; border-radius: 8px; background: var(--afims-surface-subtle, #F4F7FA); color: var(--afims-text, #1e293b); }
#vr-root .vje-auto-tag { display: inline-block; font-size:var(--fs-2xs); font-weight: 700; text-transform: uppercase; letter-spacing: .03em;
    padding: 1px 6px; border-radius: 999px; background: var(--afims-primary-soft, #E6EBF6); color: var(--afims-primary-text, #0035A9); margin-left: 4px; }
/* Section B mirrors the entry form: RFA Breakdown, then plain deduction / ATC rows (no borders), all in one box. */
/* Section B as one table-like box (same as the entry form): RFA lines, Gross, "Less:" rows. */
#vr-root .vr-b-card { padding: 0; overflow: hidden; border-color: var(--afims-border); }
#vr-root .vr-b-card .vr-ded-section { margin: 0 !important; padding: 0 !important; border-top: 1px solid var(--afims-border) !important; }
#vr-root .vr-b-card > .vr-ded-section:first-child { border-top: 0 !important; }
#vr-root .vr-bd-table { width: 100%; border-collapse: collapse; table-layout: fixed; font-size:var(--fs-md); }
#vr-root .vr-bd-table th:nth-child(2), #vr-root .vr-bd-table td:nth-child(2) { width: 170px; }
#vr-root .vr-bd-table th:nth-child(3), #vr-root .vr-bd-table td:nth-child(3) { width: 180px; }
#vr-root .vr-bd-table th:nth-child(4), #vr-root .vr-bd-table td:nth-child(4) { width: 170px; }
#vr-root .vr-bd-table th:nth-child(5), #vr-root .vr-bd-table td:nth-child(5) { width: 44px; }
#vr-root .vr-bd-table th { padding: 12px 14px; background: var(--afims-surface-subtle); color: var(--afims-heading); font-size:var(--fs-sm); font-weight: 700; text-transform: uppercase; letter-spacing: .02em; }
#vr-root .vr-bd-table td { padding: 10px 14px; border-top: 1px solid var(--afims-border); vertical-align: middle; }
#vr-root .vr-bd-table tbody td:nth-child(2) { color: var(--afims-text-muted, #62657E); }
#vr-root .vr-bd-table td:nth-child(3), #vr-root .vr-bd-table td:nth-child(4) { text-align: right; }
#vr-root .vr-bd-table .vr-bd-amt { padding: 8px 12px; border: 1px solid var(--afims-border, #D7DCE6); border-radius: 8px; display: block; text-align: right; background: var(--afims-surface-subtle, #F4F7FA); }
#vr-root .vr-bd-gross td { background: var(--afims-surface-subtle); border-top: 1px solid var(--afims-border); padding: 8px 14px; }
#vr-root .vr-bd-gross .vr-bd-muted { color: var(--afims-text-muted, #62657E); font-size:var(--fs-base); }
#vr-root .vr-less { font-weight: 400; margin-right: 4px; }
/* read-only VAT row: Less: VAT withheld (Inclusive | Exclusive) | rate | amount, VAT computation on a muted line beneath */
#vr-root .vr-ro-vat { display: grid; grid-template-columns: minmax(0, 1fr) 180px 170px 44px; align-items: center; padding: 10px 14px; border-top: 1px solid var(--afims-border); }
#vr-root .vr-ro-vat > .vr-ded-label { grid-column: 1; grid-row: 1; margin: 0; font-weight: 400; font-size:var(--fs-md); }
#vr-root .vr-ro-vat .vr-vat-tag { font-size:var(--fs-sm); margin-left: 10px; padding: 3px 10px; border-radius: 999px; background: var(--afims-surface-subtle); color: var(--afims-heading); font-weight: 600; }
#vr-root .vr-ro-vat > .vje-fg:nth-of-type(2) { grid-column: 2; grid-row: 1; padding-right: 14px; margin: 0; }
#vr-root .vr-ro-vat > .vje-fg:nth-of-type(3) { grid-column: 3; grid-row: 1; margin: 0; }
#vr-root .vr-ro-vat .vje-fg label { display: none; }
#vr-root .vr-ro-vat input { text-align: right; }
#vr-root .vr-ro-vat > .vr-vat-info { grid-column: 1 / -1; grid-row: 2; margin-top: 6px; font-size:var(--fs-sm); color: var(--afims-text-muted, #62657E); }
/* D. Accounting Entry (auto-generated) */
#vr-root .vr-ap-card { padding: 0; overflow: hidden; }
#vr-root .vr-ap-table { width: 100%; border-collapse: collapse; font-size:var(--fs-md); }
#vr-root .vr-ap-table th { padding: 12px 16px; text-align: left; font-size:var(--fs-sm); font-weight: 600; text-transform: uppercase; letter-spacing: .02em; color: var(--afims-text-muted, #475069); background: var(--afims-surface-subtle); border-bottom: 1px solid var(--afims-border); }
#vr-root .vr-ap-table td { padding: 10px 16px; border-bottom: 1px solid var(--afims-border); }
#vr-root .vr-ap-table td:nth-child(1) { font-family:var(--font-body);font-variant-numeric:tabular-nums; font-size:var(--fs-base); letter-spacing: .02em; }
#vr-root .vr-ap-table td:nth-child(3), #vr-root .vr-ap-table td:nth-child(4) { text-align: right; }
#vr-root .vr-ap-sub:not(:empty) { margin-top: 2px; font-size:var(--fs-sm); color: var(--afims-text-muted, #62657E); }
#vr-root .vr-ap-table tr.vr-ap-total td { font-weight: 700; border-bottom: 0; }
#vr-root .vr-ap-table tr.vr-ap-bad td:nth-child(3), #vr-root .vr-ap-table tr.vr-ap-bad td:nth-child(4) { color: var(--afims-danger-text, #8F222D); }
#vr-root .vr-ded-section { margin-top: 16px; padding-top: 14px; border-top: 1px solid var(--afims-border, #E4ECF2); }
#vr-root .vr-card > .vr-ded-section:first-child { margin-top: 0; padding-top: 0; border-top: none; }
#vr-root .vr-ded-section + .vr-ded-section { margin-top: 10px; padding-top: 0; border-top: none; } /* Deductions and ATC read as one list */
#vr-root .vr-ded-row { margin-bottom: 10px; }
#vr-root .vr-ded-row:last-child { margin-bottom: 0; }
#vr-root .vr-ded-label { font-size:var(--fs-base); font-weight: 600; color: var(--afims-heading-fill, #000E3E); margin-bottom: 4px; }
/* VAT deduction — Inclusive/Exclusive, VAT Computation (informational) and Withholding VAT (deducted). Same layout as the entry
   form's (form.php .vf-vat-*): editable here while Accounting holds the DV (vje_addVatLine()), plain read-only afterwards (vr_vatBlockHtml()). */
#vr-root .vje-vat-types { display: flex; flex-wrap: wrap; gap: 8px; margin-top: 6px; }
#vr-root .vje-vat-opt { display: flex; align-items: center; gap: 6px; padding: 7px 14px; border-radius: 6px; font-size:var(--fs-sm); font-weight: 600; border: 1px solid var(--afims-border, #E4ECF2); background: var(--afims-surface-subtle, #F4F7FA); color: var(--afims-text-muted, #62657E); }
#vr-root label.vje-vat-opt { cursor: pointer; }
#vr-root .vje-vat-opt.active { border-color: var(--afims-primary, #0035A9); color: var(--afims-primary-text, #0035A9); }
#vr-root .vje-vat-opt small { font-size:var(--fs-2xs); font-weight: 400; }
#vr-root .vje-vat-block { margin-top: 8px; padding: 8px 10px; border-radius: 8px; border: 1px solid var(--afims-border, #E4ECF2); background: var(--afims-surface-subtle, #F4F7FA); }
#vr-root .vje-vat-block-title { font-size:var(--fs-xs); font-weight: 700; letter-spacing: .05em; text-transform: uppercase; margin-bottom: 2px; }
#vr-root .vje-vat-block-title span { font-weight: 400; text-transform: none; letter-spacing: 0; }
#vr-root .vje-vat-block.info .vje-vat-block-title { color: var(--afims-primary-text, #0035A9); }
#vr-root .vje-vat-block.real .vje-vat-block-title { color: var(--afims-danger, #DC3545); }
#vr-root .vje-vat-hint { display: block; margin-top: 6px; font-size:var(--fs-xs); color: var(--afims-text-muted, #62657E); }
#vr-root .vr-rfa-list { display: flex; flex-direction: column; gap: 10px; }
#vr-root .vr-rfa-item { border: 1px solid var(--afims-border, #E4ECF2); border-radius: 10px; padding: 10px 12px; }
#vr-root .vr-att-list { display: flex; flex-direction: column; gap: 6px; }
#vr-root .vr-att-item { display: block; font-size:var(--fs-base); color: var(--afims-primary-text, #0035A9); text-decoration: none; }
#vr-root .vr-att-item:hover { text-decoration: underline; }

#vr-root .vje-grp-table { border-collapse: collapse; width: 100%; font-size:var(--fs-base); }
#vr-root .vje-grp-table th { padding: 5px 4px; font-size:var(--fs-xs); text-transform: uppercase; letter-spacing: .03em; color: var(--afims-text-muted, #62657E); border-bottom: 1px solid var(--afims-border, #E4ECF2); }
#vr-root .vje-grp-table td { padding: 5px 4px; border-bottom: 1px solid var(--afims-surface-subtle, #F4F7FA); }
#vr-root .vje-grp-hdr td { font-weight: 700; padding-top: 10px; border-bottom: 1px solid var(--afims-border, #E4ECF2); }
#vr-root .vje-grp-hdr:first-child td { padding-top: 5px; }
#vr-root .vje-grp-sub td:first-child { padding-left: 20px; color: var(--afims-text, #1e293b); font-weight: 400; }
#vr-root .vje-grp-amt { text-align: right; font-family:var(--font-body);font-variant-numeric:tabular-nums; white-space: nowrap; width: 120px; }
#vr-root .vje-grp-code { text-align: center; font-family:var(--font-body);font-variant-numeric:tabular-nums; color: var(--afims-text-muted, #62657E); width: 60px; }

/* Flat Accounting Entries table */
#vr-root .vje-edit-table { border-collapse: collapse; width: 100%; font-size:var(--fs-base); }
#vr-root .vje-edit-table td, #vr-root .vje-edit-table th { padding: 6px 4px; border-bottom: 1px solid var(--afims-surface-subtle, #F4F7FA); }
#vr-root .vje-edit-table th { text-align: left; font-weight: 600; background: var(--afims-surface-subtle, #F4F7FA); }
/* The picked account's title, inside the Account Code field right after the code ("1-04-01-010 - Due to BIR"). The input keeps only the
   code; this is a click-through label whose left edge vje_renderAcctTitle() sets to the end of the typed text. */
#vr-root .vje-acct-wrap { position: relative; }
/* the vendor's SL, read-only under the Accounts Payable GL (see vje_renderSlLine()) */
#vr-root .vje-sl-line { margin: 6px 0 0 2px; font-size:var(--fs-sm); color: var(--afims-text, #1C1E29); font-family:var(--font-body);font-variant-numeric:tabular-nums; }
#vr-root .vje-sl-line > span { font-family: inherit; font-size:var(--fs-xs); font-weight: 700; letter-spacing: .04em; color: var(--afims-text-muted, #62657E); margin-right: 6px; }
#vr-root .vje-sl-line em { font-style: normal; font-family: var(--font, inherit); color: var(--afims-text-muted, #62657E); }

#vr-root .vje-acct-title { position: absolute; top: 0; bottom: 0; right: 8px; display: none; align-items: center; pointer-events: none; font-size:var(--fs-sm); font-family: inherit; color: var(--afims-text-muted, #62657E); }
#vr-root .vje-acct-title > span { min-width: 0; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
#vr-root .vje-edit-table input { width: 100%; font-size:var(--fs-sm); padding: 6px 8px; border: 1px solid var(--afims-border, #E4ECF2); border-radius: 6px; box-sizing: border-box; font-family: inherit; }
#vr-root .vje-edit-table tr.vr-l-total td { border-top: 2px solid var(--afims-border, #E4ECF2); border-bottom: none; font-weight: 700; text-align: right; }

/* "Document" layout — lettered sections (A/B/C/D) styled like a printed form, same convention as
   app/pages/voucher/form.php's own vf-doc-* rules (this view is the read-only counterpart of that
   form). Purely a presentation layer over the existing #vr-root markup — no id or JS binding
   renamed. */
#vr-root .vr-doc-section { margin-bottom: 22px; }
#vr-root .vr-doc-section-hdr {
    font-size:var(--fs-md); font-weight: 700; color: var(--afims-text-on-dark); background: var(--afims-heading);
    margin: 0 0 12px; padding: 10px 14px; border-radius: 8px;
    text-transform: uppercase; letter-spacing: .02em;
}
#vr-root .vr-doc-table { width: 100%; border-collapse: collapse; border: 1px solid var(--afims-border, #D7DCE6); margin-bottom: 14px; }
#vr-root .vr-doc-table td { border: 1px solid var(--afims-border, #D7DCE6); padding: 10px 14px; vertical-align: top; width: 50%; }
#vr-root .vr-doc-table td.vr-doc-full { width: 100%; }
#vr-root .vr-doc-table .vr-doc-k { font-size:var(--fs-xs); font-weight: 700; text-transform: uppercase; letter-spacing: .04em; color: var(--afims-text-muted, #62657E); margin: 0 0 6px; }
#vr-root .vr-doc-summary-table { width: 100%; border-collapse: collapse; border: 1px solid var(--afims-border, #D7DCE6); margin-top: 14px; }
#vr-root .vr-doc-summary-table td { border: 1px solid var(--afims-border, #D7DCE6); padding: 10px 14px; font-size:var(--fs-base); }
#vr-root .vr-doc-summary-table td:first-child { font-weight: 600; color: var(--afims-text, #1C1E29); }
#vr-root .vr-doc-summary-table td:last-child { text-align: right; font-family:var(--font-body);font-variant-numeric:tabular-nums; font-weight: 600; width: 220px; }
#vr-root .vr-doc-summary-table tr.vr-doc-summary-final td { font-weight: 700; background: var(--afims-primary-soft); color: var(--afims-heading); text-transform: uppercase; font-size:var(--fs-sm); }
#vr-root .vr-doc-summary-table tr.vr-doc-summary-final td:last-child { text-transform: none; font-size:var(--fs-md); }

@media print {
    body * { visibility: hidden; }
    #vr-overlay, #vr-overlay * { visibility: visible; }
    #vr-overlay { position: absolute; top: 0; left: 0; width: 100%; }
    #vr-root .nha-modal-hdr, #vr-root .nha-modal-foot, #vr-root .no-print { display: none !important; }
}
</style>

<div id="vr-root" class="nha-root">
    <div id="vr-overlay" class="nha-overlay no-print">
        <div class="nha-modal u-modal-xl" role="dialog" aria-modal="true" aria-labelledby="vr-modal-title">

            <div class="nha-modal-hdr">
                <h3 class="nha-modal-title" id="vr-modal-title">Disbursement Voucher</h3>
                <button type="button" class="nha-modal-close" onclick="vr_close()" aria-label="Close">&times;</button>
            </div>

            <!-- Details (left) + the DV's live Print Preview (right) — the same split as Process RFA (memo-process-readone.php's
                 mpr-split): vr_loadPreview() fills the right pane with the official DV PDF, the same one Print opens. -->
            <div class="vr-split">
                <div class="nha-modal-body vr-body-col" id="vr-body">
                    <div class="nha-loader"><div class="nha-spinner-sm"></div> Loading…</div>
                </div>
                <div class="vr-preview-pane no-print" id="vr-preview-pane" hidden>
                    <div class="vr-preview-hdr"><span>Print Preview</span></div>
                    <div class="vr-preview-msg" id="vr-preview-msg">Loading preview…</div>
                    <iframe class="vr-preview-frame" id="vr-preview-frame" title="Disbursement Voucher print preview" hidden></iframe>
                </div>
            </div>

            <div class="nha-modal-foot no-print">
                <button type="button" class="nha-btn nha-btn-outline" onclick="vr_print()">Print</button>
                <button type="button" class="nha-btn nha-btn-outline" id="vr-bir2307-btn" onclick="vr_printBir2307()" style="display:none;" title="BIR Form 2307 — Certificate of Creditable Tax Withheld at Source">BIR 2307</button>
                <span id="vr-actions"></span>
            </div>

        </div>
    </div>

    <!-- ── RETURN MODAL (reason, then Return / Cancel — prefix: vrr_) ─────────────────────────────────
         Same remarks-confirm pattern as the Journal Entry Voucher register's jrm_ modal, but the reason is required
         (the server refuses a Return without one). Nothing is sent until Return is clicked; Cancel / X / Esc / backdrop just close it. ── -->
    <div id="vrr-overlay" class="nha-overlay no-print">
        <div class="nha-modal u-modal-sm" role="dialog" aria-modal="true" aria-labelledby="vrr-title">
            <div class="nha-modal-hdr">
                <h3 class="nha-modal-title" id="vrr-title">Return Disbursement Voucher</h3>
                <button type="button" class="nha-modal-close" onclick="vrr_close()" aria-label="Close">&times;</button>
            </div>
            <div class="nha-modal-body">
                <div id="vrr-error" class="nha-error" style="display:none;">
                    <svg fill="none" viewBox="0 0 24 24" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/></svg>
                    <span id="vrr-error-msg"></span>
                </div>
                <p id="vrr-msg" style="margin:0 0 12px;font-size:var(--fs-base);"></p>
                <div class="nha-fg">
                    <label for="vrr-remarks">Reason for returning <span style="color:var(--afims-danger, #DC3545);">*</span></label>
                    <textarea id="vrr-remarks" rows="4" style="width:100%;" placeholder="Explain what needs to be corrected…"></textarea>
                </div>
            </div>
            <div class="nha-modal-foot">
                <button type="button" class="nha-btn nha-btn-ghost" onclick="vrr_close()">Cancel</button>
                <button type="button" class="nha-btn nha-btn-danger" id="vrr-proceed" onclick="vrr_proceed()">Return</button>
            </div>
        </div>
    </div>
</div><!-- /#vr-root -->

<script>
/* ══════════════════════════════════════════════════════════════
   DISBURSEMENT VOUCHER VIEW / PRINT MODAL   prefix: vr_
═══════════════════════════════════════════════════════════════ */

const VR_API = <?= json_encode($_vr_api) ?>;
const VR_IS_SYSADMIN     = <?= json_encode((bool) $_vr_isSysAdmin) ?>;
const VR_CURRENT_USER_ID = <?= json_encode($_vr_currentUserId) ?>;
const VR_RC_ID           = <?= json_encode($_vr_rcId) ?>;
// Mirrors DisbursementVoucherService::STAGE_HOLDER_RC — UX only, server is authoritative.
const VR_STAGE_HOLDER_RC = { FOR_FMD_REVIEW: '013', FOR_ACCOUNTING: '012', FOR_DIVISION_MANAGER: '012', FOR_DEPARTMENT_MANAGER: '012', FOR_TREASURY: '014' };
// Role cards (card-roles.php): Box A = Originating, Box B = FMD, Acct = Accounting — each + superadmin. Display only.
const VR_SHOW_BOX_A = <?= $_vf_showBoxA ? 'true' : 'false' ?>;
const VR_SHOW_BOX_B = <?= $_vf_showBoxB ? 'true' : 'false' ?>;
const VR_SHOW_ACCT  = <?= $_vf_showAcct ? 'true' : 'false' ?>;
// The FORM shows only the viewer's own cards (FMD: Obligation, Object Code, Funds Certification; Accounting: Accounting Entry, Pre-Audit, Journal, Accounting Certification).
// The PRINT PREVIEW is cumulative — Originating → FMD → Accounting — so Accounting still sees FMD's Obligation / Object Code boxes there (not as cards).
const VR_SEE_BOX_B  = VR_SHOW_BOX_B || VR_SHOW_ACCT;   // preview only
const VR_ME = { name: <?= json_encode($_vf_meName, JSON_UNESCAPED_UNICODE) ?>, title: <?= json_encode($_vf_meTitle, JSON_UNESCAPED_UNICODE) ?> };   // the signed-in user — the certifying-officer boxes fill in with them
const VR_RO_OBL     = true;   // the Obligation (Box B) figures come from the COB / RFA records — nobody types them
const $vr = id => document.getElementById(id);
let vr_id  = 0;
let vr_dv  = null;

function vr_authFetch(url, opts = {}) {
    const headers = { ...(opts.headers || {}) };
    const t = window.ew && window.ew.API_JWT_TOKEN;
    if (t) headers['X-Authorization'] = 'Bearer ' + t;
    return fetch(url, { credentials: 'same-origin', ...opts, headers });
}

async function vr_open(id) {
    vr_id = Number(id) || 0;
    if (!vr_id) return;
    if (vr_rcDvId !== vr_id) { vr_rc = {}; vr_rcBb = null; vr_rcBbKey = ''; vr_rcDvId = vr_id; }   // typed card values live for this voucher only
    $vr('vr-overlay').classList.add('open');
    $vr('vr-body').innerHTML = '<div class="nha-loader"><div class="nha-spinner-sm"></div> Loading…</div>';
    $vr('vr-actions').innerHTML = '';

    window.PagePreloader?.show();
    try {
        const res  = await vr_authFetch(`${VR_API}/voucher/read/${vr_id}`);
        if (!res.ok) throw new Error(`HTTP ${res.status}: ${res.statusText}`);
        const json = await res.json();
        if (!json.success) throw new Error(json.message || 'Failed to load disbursement voucher.');
        vr_dv = json.data;
        vr_rcSeedMe(vr_dv);
        // vje_groupedEntriesCard() needs GL account titles even outside the Accounting stage (a
        // RELEASED voucher's printout should still show its entries) — vje_init() only loads this
        // while vje_visible(dv), so fetch it here too whenever there's a JEV to show at all.
        if (!VJE_COA.length) {
            try {
                const coaJson = await vr_authFetch(`${VR_API}/chart_of_accounts/all?postable_only=1`).then(r => r.json());
                VJE_COA = (coaJson.data ?? []).filter(a => a.posting_allowed);
            } catch (e) { /* grouped card falls back to showing the raw account_code */ }
        }
        vr_render(vr_dv);
        vr_loadPreview(vr_dv);   // not awaited: the details show at once, the PDF follows (every save reopens via vr_open, so it refreshes)
    } catch (e) {
        $vr('vr-body').innerHTML = `<div class="nha-error" style="display:flex;"><span>${vr_esc(e.message)}</span></div>`;
        vr_hidePreview();
    } finally {
        window.PagePreloader?.hide();
    }
}

/* ── Live Print Preview (right pane) ── the official DV PDF (DvPrintService, POST print/dv with format pdf — the same payload
   vr_print() opens in the shared print preview, prp_dvPayload()), shown beside the details like Process RFA's preview. The
   modal widens to full size while it shows. Only the newest load may fill the pane (vr_previewSeq). */
let vr_previewSeq = 0;
let vr_previewUrl = null;

async function vr_loadPreview(dv) {
    const seq   = ++vr_previewSeq;
    const pane  = $vr('vr-preview-pane');
    const msg   = $vr('vr-preview-msg');
    const frame = $vr('vr-preview-frame');
    if (!pane || !msg || !frame) return;
    pane.hidden = false;
    const modal = $vr('vr-overlay').querySelector('.nha-modal');
    modal?.classList.remove('u-modal-xl');
    modal?.classList.add('u-modal-full');
    msg.hidden = false;
    msg.textContent = 'Loading preview…';
    frame.hidden = true;
    pane.querySelector('.prp-zoom')?.setAttribute('hidden', '');
    try {
        const headers = { 'Content-Type': 'application/json' };
        const t = window.ew && window.ew.API_JWT_TOKEN;
        if (t) headers['X-Authorization'] = 'Bearer ' + t;
        const res  = await fetch(`${PRP_API}/print/dv`, {   // the shared print preview's own endpoint (PRP_API, included below)
            method: 'POST', credentials: 'same-origin', headers,
            body: JSON.stringify(Object.assign({}, prp_dvPayload(dv), { format: 'pdf', part: vr_dvPart(), preview: true })),   // the viewer's own print
        });
        const raw  = await res.text();
        let json   = {};
        try { json = JSON.parse(raw); } catch (_) {
            // not JSON — usually a PHP warning/fatal printed into the response; show its start so it can be diagnosed
            throw new Error(`Server returned a non-JSON response (${res.status}): ` + raw.replace(/<[^>]*>/g, ' ').replace(/\s+/g, ' ').trim().slice(0, 200));
        }
        if (!res.ok || !json.success || !(json.data || Array.isArray(json.pages))) throw new Error(json.message || `Request failed (${res.status}).`);
        if (seq !== vr_previewSeq) return;
        // page images (like the RFA preview — no PDF viewer controls, the zoom in the pane's header); else the PDF
        const zoomBar = prp_zoomBar(pane.querySelector('.vr-preview-hdr'), () => $vr('vr-preview-frame'));
        zoomBar.el.hidden = !Array.isArray(json.pages);
        if (Array.isArray(json.pages)) {
            if (vr_previewUrl) { URL.revokeObjectURL(vr_previewUrl); vr_previewUrl = null; }
            prp_showPages(frame, json.pages, zoomBar.zoom());
            msg.hidden = true;
            return;
        }
        frame.removeAttribute('sandbox');
        frame.removeAttribute('srcdoc');
        const bin = atob(json.data);
        const bytes = new Uint8Array(bin.length);
        for (let i = 0; i < bin.length; i++) bytes[i] = bin.charCodeAt(i);
        if (vr_previewUrl) URL.revokeObjectURL(vr_previewUrl);
        vr_previewUrl = URL.createObjectURL(new Blob([bytes], { type: 'application/pdf' }));
        frame.src = vr_previewUrl + '#view=FitH';
        frame.hidden = false;
        msg.hidden = true;
    } catch (e) {
        if (seq !== vr_previewSeq) return;
        msg.textContent = 'The preview could not be loaded' + (e.message ? ': ' + e.message : '.');
    }
}

/** Back to the details only (an error loading the DV, or the modal closing). */
function vr_hidePreview() {
    vr_previewSeq++;
    const pane = $vr('vr-preview-pane');
    if (pane) pane.hidden = true;
    const frame = $vr('vr-preview-frame');
    if (frame) { frame.hidden = true; frame.removeAttribute('src'); frame.removeAttribute('srcdoc'); }
    if (vr_previewUrl) { URL.revokeObjectURL(vr_previewUrl); vr_previewUrl = null; }
    const modal = $vr('vr-overlay').querySelector('.nha-modal');
    modal?.classList.remove('u-modal-full');
    modal?.classList.add('u-modal-xl');
}

function vr_close() {
    $vr('vr-overlay').classList.remove('open');
    vr_hidePreview();
}

document.addEventListener('keydown', e => {
    if (e.key !== 'Escape') return;
    if ($vr('vrr-overlay')?.classList.contains('open')) vrr_close();          // topmost first
    else if ($vr('vr-overlay')?.classList.contains('open')) vr_close();
});
$vr('vrr-overlay')?.addEventListener('mousedown', e => { if (e.target === e.currentTarget) vrr_close(); });

// Print → the official DV form (PDF, pdftk fill), via the shared print preview (included below) —
// the payload is built by its prp_dvPayload() helper. Printing this DV's own Journal Entry Voucher(s)
// is done from the Journal Entry Voucher register instead (each row's own Print action there).
function vr_print() {
    // FMD and Accounting print their own part onto the Originating office's printed copy (opens on it; Full DV is one click away);
    // a superadmin gets both parts and opens on the Full DV; everyone else prints the whole DV
    if (vr_dv) prp_open(prp_dvPayload(vr_dv), { type: 'DV', dvParts: vr_dvParts(), dvPart: vr_dvPart() });
}

/* The DV print parts (DvPrintService `part`) by the viewer's unit — VR_STAGE_HOLDER_RC's: FMD (013) prints the header, Particulars,
   amount, OBLIGATION / F.P.A. / OBJECT CODE and its manager's name; Accounting (012) the entry rows, the TOTAL and the accountant's
   name (DvPrintService::PART_FIELDS). UX only. */
const VR_PART_RC = { '013': 'FMD', '012': 'ACCOUNTING' };
function vr_dvParts() {
    if (VR_IS_SYSADMIN) return ['FMD', 'ACCOUNTING'];
    const part = VR_PART_RC[String(VR_RC_ID ?? '')];
    return part ? [part] : [];
}
/** The print the viewer opens on (and the live preview shows): always the whole DV ('') — what the earlier units entered (Originating's Box A,
 *  FMD's Obligation / Object Code) shows beside the viewer's own; the unit-only part (vr_dvParts) is one click away, for printing onto the Originating copy. */
function vr_dvPart() {
    return '';
}

// BIR 2307 → the payee's Certificate of Creditable Tax Withheld at Source for this DV (Bir2307PrintService builds it from
// the DV id: its ATC lines, the vendor, NHA's payor details). Offered only when the DV withholds an EWT / percentage tax /
// government withholding VAT (an ATC line with tax, or a VAT deduction line with an amount) and isn't cancelled — see vr_render().
function vr_hasBir2307(dv) {
    // a CoSW payroll DV: one 2307 per worker, from the imported payroll's tax (the preview's worker picker) — it has no ATC lines
    return dv?.status !== 'CANCELLED' && ((dv?.atc_lines ?? []).some(a => Number(a.withholding_tax) > 0)
        || (dv?.deductions ?? []).some(d => d.code === 'VAT' && Number(d.deduction_amount) > 0)
        || dv?.payroll?.payroll_type === 'COSW');
}
function vr_printBir2307() {
    if (vr_dv) prp_open({ dv_id: vr_dv.dv_id }, { type: 'BIR2307' });
}

function vr_render(dv) {
    // the preview / Print show only the boxes of the viewer's own cards (card-roles.php): no Obligation / Object Code / FMD signer without FMD's cards,
    // no Account Code / Debit / Credit / TOTAL / accountant without Accounting's
    dv.hide_fmd  = !VR_SEE_BOX_B;
    dv.hide_acct = !VR_SHOW_ACCT;
    // the certifying officers print only as typed / saved in the cards — never the current FMD / Accounting managers filled in for them (a released voucher keeps that fallback, for ones issued before names were saved)
    dv.typed_signers = dv.status !== 'RELEASED';
    $vr('vr-modal-title').textContent = `Disbursement Voucher — ${dv.dv_no}`;
    $vr('vr-bir2307-btn').style.display = vr_hasBir2307(dv) ? '' : 'none';

    const rejection = dv.status === 'REJECTED' && dv.rejection_reason
        ? `<div class="vr-rejection"><strong>Returned:</strong> ${vr_esc(dv.rejection_reason)}</div>` : '';

    // The VAT row (section B) and the ATC + other deduction rows (section C) are shown read-only (vr_vatHtml()/
    // vr_taxesHtml(), same look as the entry form) for every stage OTHER than FOR_ACCOUNTING — while FOR_ACCOUNTING,
    // vje_vatEditor()/vje_taxesEditor() render the SAME data as editable grids instead (Accounting can add/change/
    // remove rows through the same pills as the entry form, not just Originating at creation).
    const totalDeductions = (dv.deductions ?? []).reduce((s, d) => s + (Number(d.deduction_amount) || 0), 0);
    const attachmentsHtml = vr_attachmentsSection(dv);
    const breakdownHtml = vr_rfaBreakdownHtml(dv);
    // A PAYROLL DV (made from an imported payroll month, dv.payroll): its deductions are the import's — entered once in
    // Payroll Management, re-read from it whenever the DV is saved — so at every stage they show read-only, each one's
    // name and amount without the (always empty) Rate (vr_taxesHtml()). Accounting's editor is still RENDERED, hidden,
    // for it: vje_init() loads the deduction rows into it before the Accounting Entries lines (without #vje-ded-list /
    // #vje-vat-list it throws and the entries grid stays empty) and vje_save() sends them back.
    const vatHtml = vje_visible(dv)
        ? (dv.payroll ? vr_vatHtml(dv) : vje_vatEditor(dv))
        : vr_vatHtml(dv);
    const taxesHtml = vje_visible(dv)
        ? (dv.payroll ? vr_taxesHtml(dv) + `<div style="display:none;">${vje_vatEditor(dv)}${vje_taxesEditor(dv)}</div>` : vje_taxesEditor(dv))
        : vr_taxesHtml(dv);

    // Section E is Accounting's. While Originating/FMD hold the voucher it isn't shown at all (any entries
    // a payroll/remittance DV was pre-filled with stay stored, just not displayed until Accounting has it).
    const eHiddenStage = ['DRAFT', 'FOR_FMD_REVIEW', 'REJECTED'].includes(dv.status);
    // The PAYMENT JEV cards ("Payment Entry — JEV-… (TREASURY — CHECK NO. …)") and the "Prepare Payment JEV" prompt are not shown
    // here — a released voucher's payment entry lives in the Journal Entry Voucher register.
    const eEntriesHtml = eHiddenStage ? '' : (vje_visible(dv) ? vje_entriesCard(dv) : vje_groupedEntriesCard(dv));
    // One entry section, not two: once Accounting has entries (editable grid, or the saved/grouped table) THAT is section D;
    // before that — and for a regular DV with nothing saved — section D is the auto-generated preview built from the DV.
    // Accounting Entry (Box B) is Accounting's (and superadmin's): nobody else sees it.
    const dSection = !VR_SHOW_ACCT ? '' : eEntriesHtml ? `
        <div class="vr-doc-section">
            <p class="vr-doc-section-hdr">Accounting Entry (Box B)</p>
            ${eEntriesHtml}
        </div>` : vr_acctEntryHtml(dv);



    $vr('vr-body').innerHTML = `
        ${rejection}
        <div class="vr-net">
            <div><small>Net Amount</small><strong id="vr-top-net">${vr_peso(dv.net_amount)}</strong></div>
            <div style="text-align:right;"><small>Status</small><span class="nha-bdg ${vr_statusClass(dv.status)}">${vr_esc(dv.status === 'REJECTED' ? 'RETURNED' : dv.status)}</span></div>
        </div>

        <!-- ══ A. VOUCHER INFORMATION — same grouping as app/pages/voucher/form.php's own
             section A: Claimant/RFA, DV No./Date, Particulars. ══ -->
        <div class="vr-doc-section">
            <p class="vr-doc-section-hdr">Voucher Information</p>
            <div class="vr-card">
                ${dv.dv_remit
                    // The monthly Remittance DV from the Remittance List: only what its form shows — DV Date and Payee Name side by side, then Particulars — each in
                    // a box like the form's fields. It has no address, TIN, vendor or PO of its own, and its status is at the top of this modal.
                    ? `<div class="vr-a-grid vr-a-remit">
                        <div class="vr-a-f"><dt>DV Date</dt><dd>${vr_fmtDate(dv.dv_date)}</dd></div>
                        <div class="vr-a-f"><dt>Payee Name</dt><dd>${vr_esc(dv.claimant_name) || '—'}</dd></div>
                        <div class="vr-a-f vr-a-full"><dt>Particulars</dt><dd class="vr-particulars" style="font-weight:400;">${vr_esc(vr_remitParticulars(dv.particulars)) || '—'}</dd></div>
                    </div>`
                    : `<div class="vr-a-grid">
                    <div class="vr-a-f"><dt>DV Date</dt><dd>${vr_fmtDate(dv.dv_date)}</dd></div>
                    <div class="vr-a-f"><dt>Payee Name</dt><dd>${vr_esc(dv.claimant_name) || '—'}</dd></div>
                    <div class="vr-a-f"><dt>Address</dt><dd>${vr_esc(dv.claimant_address) || '—'}</dd></div>
                    <div class="vr-a-f"><dt>TIN / Employee No.</dt><dd>${vr_esc(dv.employee_no_tin) || '—'}</dd></div>
                    <div class="vr-a-f"><dt>Vendor (Supplier / Contractor) or Payroll</dt><dd>${vr_esc(dv.vendor_name || (dv.vendor_id ? dv.claimant_name : '') || (dv.admin_fee ? '' : (dv.rfas ?? []).find(r => r.vendor_name)?.vendor_name)) || '—'}</dd></div>
                    <div class="vr-a-f"><dt>PO / Contract</dt><dd>${vr_esc(dv.po_number) || '—'}${Number(dv.po_amount) > 0 ? ` <small>(${vr_peso(dv.po_amount)})</small>` : ''}</dd></div>
                    <div class="vr-a-f vr-a-full"><dt>Status</dt><dd><span class="nha-bdg ${vr_statusClass(dv.status)}">${vr_esc(dv.status === 'REJECTED' ? 'RETURNED' : dv.status)}</span></dd></div>
                    <div class="vr-a-f vr-a-full"><dt>Particulars</dt><dd class="vr-particulars" style="font-weight:400;">${vr_esc(dv.particulars) || '—'}</dd></div>
                    ${[true, 't', 'true', 1, '1'].includes(dv.is_billing) ? `<div class="vr-a-f vr-a-full"><dt>Project Billing Voucher</dt><dd><span class="nha-bdg nha-bdg-blue">Yes — contractor's progress billing</span></dd></div>` : ''}
                </div>`}
            </div>
        </div>

        <!-- ══ COMPUTATION — the RFA Breakdown plus the optional VAT-withheld computation, with the Taxes (ATC) and other deductions
             and the Net amount right under it (the same layout as the entry form's Computation — no separate "Taxes and Other Deductions" heading).
             The monthly Remittance DV's is "Amount to Remit" — a row per tax that opens its ATC rows, and the total to remit
             (vr_remitScheduleHtml()), the same as the Create DV form on the Remittance List page. It has no deductions to add (the taxes it pays ARE
             its amount), so its taxes block is rendered HIDDEN, not left out: the Accounting grid's setup (vje_init) and its totals
             (vje_recalcDeductions) read the elements in it, and without them the entries grid would stay empty. ══ -->
        <div class="vr-doc-section">
            <p class="vr-doc-section-hdr">${dv.dv_remit ? 'Amount to Remit' : 'Computation'}</p>
            ${dv.dv_remit
                // The VAT / deductions editor is still RENDERED for it, hidden (as for a payroll DV): vje_init() loads the deduction rows into it before the Accounting
                // Entries lines, and without it that throws and the entries grid stays empty — the DV would show no accounting entry at all.
                ? vr_remitScheduleHtml(dv) + `<div style="display:none;">${breakdownHtml}${vatHtml}</div>`
                : (breakdownHtml || vatHtml ? `<div class="vr-card vr-b-card">
                ${breakdownHtml}
                ${vatHtml}
            </div>` : '')}
            <div${dv.dv_remit ? ' style="display:none;"' : ''}>
                <div class="vr-card vr-b-card"${dv.dv_remit ? '' : ' style="margin-top:14px;"'}>
                    ${taxesHtml}
                    <div class="vr-net-row"><span>Net amount</span><b id="vr-sum-net-vis">${vr_peso(dv.net_amount)}</b></div>
                </div>
                <table class="vr-doc-summary-table" style="display:none;">
                    <tr><td>Gross Amount</td><td>${vr_peso(dv.gross_amount)}</td></tr>
                    <tr><td>Less: Total Deductions</td><td id="vr-sum-ded">${vr_peso(totalDeductions)}</td></tr>
                    <tr><td>Less: Withholding Tax (ATC)</td><td id="vr-sum-wh">${vr_peso((dv.atc_lines ?? []).reduce((s, a) => s + (Number(a.withholding_tax) || 0), 0))}</td></tr>
                    <tr class="vr-doc-summary-final"><td>Net Amount Payable</td><td id="vr-sum-net">${vr_peso(dv.net_amount)}</td></tr>
                </table>
                ${dv.remarks ? `<p class="vr-particulars" style="margin:14px 0 0;"><strong>Remarks:</strong> ${vr_esc(dv.remarks)}</p>` : ''}
            </div>
        </div>

        <!-- ══ B. FUNDS CERTIFICATION — FMD's (and superadmin's) only (rc_code 35-074-0000000-032; no other unit sees the fund source): the fund source sits inside it — CO: the SARO and its
             bank; COE: the bank account FMD picks while the voucher is FOR_FMD_REVIEW. Other units still see it as "B. Fund Source".
             Not on a monthly Remittance DV; a payroll remittance DV (dv.remittance: GSIS / BIR / … of an imported payroll) keeps FMD's
             certification but has no Obligation / Object Code / SARO to show — no RFA or COB line, its budget was the payroll's. ══ -->
        ${dv.dv_remit || !VR_SHOW_BOX_B ? '' : (dv.remittance ? '' : vr_rcBoxBHtml(dv) + vr_rcObjCodeHtml(dv)) + `<div class="vr-doc-section">
            <p class="vr-doc-section-hdr">Funds Certification</p>
            <div class="vr-card">${dv.remittance ? '' : `<div class="vr-a-grid">${vr_fundSourceHtml(dv)}</div>`}${vr_rcFundsCertHtml(dv)}</div>
        </div>`}

        <!-- ══ D. ACCOUNTING ENTRY (AUTO-GENERATED) — same read-only entry the entry form previews, rebuilt here from the saved DV. ══ -->
        ${dSection}

        <!-- ══ E. SUPPORTING DOCUMENTS ══ -->
        <div class="vr-doc-section">
            <p class="vr-doc-section-hdr">Supporting Documents</p>
            ${attachmentsHtml || '<p class="vr-hint" style="margin:0;">None — no supporting documents attached.</p>'}
        </div>


        ${VR_SHOW_BOX_A ? vr_rcBoxAHtml(dv) : ''}
        ${VR_SHOW_ACCT && !eHiddenStage ? vr_rcPreAuditHtml(dv) + vr_rcJournalHtml(dv) + vr_rcAcctCertHtml(dv) : ''}


        ${vr_reviewHistoryHtml(dv.status_history)}

        <div class="vr-card" style="margin-bottom:0;">
            <p class="vr-card-title">Workflow History</p>
            <dl class="vr-dl vr-dl3">
                <div><dt>Originating (Submitted)</dt><dd>${vr_fmtDateTime(dv.submitted_at)}</dd></div>
                <div><dt>FMD (Obligation Checked)</dt><dd>${vr_fmtDateTime(dv.fmd_approved_at)}</dd></div>
                <div><dt>Accounting — Section Chief (Processed)</dt><dd>${vr_fmtDateTime(dv.accounting_processed_at)}</dd></div>
                <div><dt>Accounting — Division Manager (Reviewed)</dt><dd>${vr_fmtDateTime(dv.division_reviewed_at)}</dd></div>
                <div><dt>Accounting — Department Manager (Approved)</dt><dd>${vr_fmtDateTime(dv.department_approved_at)}</dd></div>
                <div><dt>Treasury (Released)</dt><dd>${vr_fmtDateTime(dv.treasury_released_at)}</dd></div>
            </dl>
        </div>`;

    vr_renderActions(dv);
    if (vje_visible(dv)) vje_init(dv);
    vr_rcInit(dv);
}

/* One or more RFAs this DV was drawn against (see app/pages/voucher/form.php's multi-select) —
   dv.rfas is the full-detail array from DisbursementVoucherService::fetchById(), built from
   fims.budget_allocation.dv_id (reverse lookup — see DisbursementVoucherService::linkRfas()). */
function vr_rfaSection(dv) {
    const rfas = dv.rfas ?? [];
    if (!rfas.length) return `<p class="vr-particulars">—</p>`;
    return `<div class="vr-rfa-list">${rfas.map(r => `
        <div class="vr-rfa-item">
            <strong class="nha-mono">${vr_esc(r.allocation_number)}</strong>
            <dl class="vr-dl vr-dl3" style="margin-top:6px;">
                <div><dt>Department</dt><dd>${vr_esc(r.department_name) || 'Unassigned'}</dd></div>
                <div><dt>Fiscal Year</dt><dd>${vr_esc(r.fiscal_year)}</dd></div>
                <div><dt>Vendor</dt><dd>${vr_esc(r.vendor_name) || '—'}</dd></div>
                <div><dt>Remaining</dt><dd>${vr_peso(r.remaining_balance)} of ${vr_peso(r.budget_amount)}</dd></div>
            </dl>
        </div>`).join('')}</div>`;
}

/* Supporting Documents attached via the Attachments card on the form — dv.file_attachments comes
   from FileUploadServices::attachmentsFor(). Nothing to show when the voucher has none. */
function vr_attachmentsSection(dv) {
    const files = dv.file_attachments ?? [];
    if (!files.length) return '';
    return `<div class="vr-card">
        <p class="vr-card-title">Attachments</p>
        <div class="vr-att-list">${files.map(f => {
            const url = f.file_meta?.view_url || f.file_meta?.link || '';
            const name = vr_esc(f.file_meta?.document_name || 'Supporting Document');
            return url ? `<a class="vr-att-item" href="${url}" target="_blank" rel="noopener noreferrer">${name}</a>` : `<span class="vr-att-item">${name}</span>`;
        }).join('')}</div>
    </div>`;
}

/* Review History & Remarks — one row per status change from fims.status_change_log (dv.status_history, oldest first): who,
   when, and the remarks (a Return's reason). A row's `status` is where the voucher was moved TO, and the actor is whoever made
   that move — the officer of the PREVIOUS stage — so each row is labelled by the actor's role + the action rather than by the
   target status (same reading as the Journal Entry Voucher register's history). A Return's role comes from the row before it:
   the stage the voucher was sitting in when it was sent back. */
const VR_HISTORY_STAGE_ROLE = {
    FOR_FMD_REVIEW: 'FMD', FOR_ACCOUNTING: 'Accounting — Section Chief', FOR_DIVISION_MANAGER: 'Accounting — Division Manager',
    FOR_DEPARTMENT_MANAGER: 'Accounting — Department Manager', FOR_TREASURY: 'Treasury',
};
function vr_historyStep(h, prev) {
    switch (h.status) {
        case 'FOR_FMD_REVIEW':         return { role: 'Originating', action: 'Submitted to FMD' };
        // FOR_ACCOUNTING right after FMD's review is FMD's approval; otherwise it's a Remittance DV (no FMD step) submitted by Originating
        case 'FOR_ACCOUNTING':         return prev?.status === 'FOR_FMD_REVIEW' ? { role: 'FMD', action: 'Approved — forwarded to Accounting' } : { role: 'Originating', action: 'Submitted to Accounting' };
        case 'FOR_DIVISION_MANAGER':   return { role: 'Accounting — Section Chief', action: 'Endorsed to Division Manager' };
        case 'FOR_DEPARTMENT_MANAGER': return { role: 'Accounting — Division Manager', action: 'Endorsed to Department Manager' };
        case 'FOR_TREASURY':           return { role: 'Accounting — Department Manager', action: 'Approved — forwarded to Treasury' };
        case 'RELEASED':               return { role: 'Treasury', action: 'Released payment' };
        case 'REJECTED':               return { role: VR_HISTORY_STAGE_ROLE[prev?.status] || '', action: 'Returned to originator' };
        case 'CANCELLED':              return { role: '', action: 'Cancelled' };
        default:                       return { role: '', action: h.status || '—' };
    }
}
function vr_reviewHistoryHtml(rows) {
    if (!rows?.length) return ''; // nothing logged yet (a voucher that moved before the log existed) — no empty card
    const muted = 'color:var(--afims-text-muted, #62657E);';
    const items = rows.map((h, i) => {
        const step = vr_historyStep(h, rows[i - 1]);
        const returned = h.status === 'REJECTED';
        return `<div style="padding:${i ? '10px' : '0'} 0 ${i === rows.length - 1 ? '0' : '10px'};${i ? 'border-top:1px solid var(--afims-border, #E4ECF2);' : ''}font-size:var(--fs-base);">
            <div style="display:flex;justify-content:space-between;gap:12px;">
                <div><strong>${vr_esc(h.actor_name) || '—'}</strong>${step.role ? ` <span style="${muted}font-size:var(--fs-sm);">· ${vr_esc(step.role)}</span>` : ''}</div>
                <span style="${muted}font-size:var(--fs-sm);white-space:nowrap;">${vr_fmtDateTime(h.changed_at)}</span>
            </div>
            <div style="margin-top:2px;font-size:var(--fs-sm);${returned ? 'color:var(--afims-danger-text, #8F222D);font-weight:600;' : muted}">${vr_esc(step.action)}</div>
            <div style="margin-top:4px;white-space:pre-wrap;${h.remarks ? '' : muted + 'font-style:italic;'}">${h.remarks ? vr_esc(h.remarks) : 'No remarks'}</div>
        </div>`;
    }).join('');
    return `<div class="vr-card"><p class="vr-card-title">Review History &amp; Remarks</p>${items}</div>`;
}

// Mirrors DisbursementVoucherService::authorizeTransition() — hiding a button is cosmetic only,
// the API re-checks and is the real gate.
function vr_mayTransition(dv, target) {
    // Whoever already approved/forwarded an earlier step of this voucher can't reject it (same rule as the server).
    if (target === 'REJECTED' && VR_CURRENT_USER_ID > 0
        && [dv.fmd_approved_by, dv.accounting_processed_by, dv.division_reviewed_by].some(u => Number(u) === VR_CURRENT_USER_ID)) return false;
    if (VR_IS_SYSADMIN) return true;
    const holderRc = VR_STAGE_HOLDER_RC[dv.status] || null; // RC currently holding the voucher (null = DRAFT)
    if (target === 'CANCELLED') {
        const isCreator = VR_CURRENT_USER_ID > 0 && Number(dv.created_by) === VR_CURRENT_USER_ID;
        const isHolder = holderRc !== null && VR_RC_ID === holderRc;
        return isCreator || isHolder;
    }
    if (holderRc === null) {
        // DRAFT -> FOR_FMD_REVIEW: Originating submits, open to anyone — except the monthly Remittance DV (DRAFT -> FOR_ACCOUNTING), which only Accounting staff (RC 012) submit.
        return !(dv.dv_remit && target === 'FOR_ACCOUNTING' && VR_RC_ID !== '012');
    }
    if (VR_RC_ID !== holderRc) return false;
    // Separation of duties inside Accounting — whoever already acted on an earlier Accounting step of this
    // voucher can't take the next one (mirrors DisbursementVoucherService::authorizeTransition()).
    const me = VR_CURRENT_USER_ID;
    if (me > 0) {
        if (target === 'FOR_DEPARTMENT_MANAGER' && Number(dv.accounting_processed_by) === me) return false;
        if (target === 'FOR_TREASURY' && (Number(dv.accounting_processed_by) === me || Number(dv.division_reviewed_by) === me)) return false;
    }
    return true;
}

/* ── Fund source (section A) ───────────────────────────────────
   CO voucher: its SARO + the bank account tied to that SARO (with the bank's available GL book balance).
   COE voucher (no SARO): FMD picks the bank account here while the voucher is FOR_FMD_REVIEW; the pick is saved
   immediately (POST /voucher/{id}/fund-bank) and its available balance shows with a Sufficient / Insufficient badge. */
function vr_isCoe(dv) {
    return (dv.rfas ?? []).some(r => String(r.document_type || '').toUpperCase().split(',').map(x => x.trim()).includes('COE'));
}
function vr_balanceBadge(dv, bal) {
    if (bal === null || bal === undefined) return '<div class="vr-fund-bal vr-fund-bal-unk">Available balance unknown — no GL account tagged to this bank</div>';
    const ok = Number(bal) + 0.005 >= (Number(dv.gross_amount) || 0);
    return `<div class="vr-fund-bal">Available balance <b>${vr_peso(bal)}</b> <span class="nha-bdg ${ok ? 'nha-bdg-green' : 'nha-bdg-red'}">${ok ? 'Sufficient' : 'Insufficient'}</span></div>`;
}
function vr_bankLabel(b) {
    return vr_esc([b.bank_name, b.account_name].filter(Boolean).join(' — ')) + (b.account_number ? ` (${vr_esc(b.account_number)})` : '');
}
let vr_fundBanks = {};
function vr_fundSourceHtml(dv) {
    const row = (label, inner) => `<div class="vr-a-f vr-a-full"><dt>${label}</dt><dd>${inner}</dd></div>`;
    if (vr_isCoe(dv)) {
        const canPick = dv.status === 'FOR_FMD_REVIEW' && (dv.allowed_transitions || []).some(t => t === 'FOR_ACCOUNTING' && vr_mayTransition(dv, t));
        if (canPick) {
            setTimeout(() => vr_loadFundBanks(dv), 0);
            return row('Fund Source (Bank Account)', `<select id="vr-fund-bank" class="vr-fund-select" onchange="vr_saveFundBank(this.value)"><option value="">Loading bank accounts…</option></select>
                <div id="vr-fund-bank-bal"></div>`);
        }
        return row('Fund Source (Bank Account)', dv.fund_bank
            ? vr_bankLabel(dv.fund_bank) + '<br>' + vr_balanceBadge(dv, dv.fund_bank.available_balance)
            : '<span style="color:#B45309;">No bank account selected.</span>');
    }
    if (dv.fund_saro) {
        const saro = row('Fund Source (SARO)', `${vr_esc(dv.fund_saro.reference_id || '#' + dv.fund_saro.id)} <small>— SARO balance ${vr_peso(dv.fund_saro.unreleased)}</small>`);
        const ncaBanks = dv.fund_saro.nca_banks || [];
        if (!ncaBanks.length) {
            return saro + row('Bank Account (from the SARO\'s NCAs)', '<span style="color:#B45309;">No NCA under this SARO has a bank account tagged.</span>');
        }
        const canPick = dv.status === 'FOR_FMD_REVIEW' && (dv.allowed_transitions || []).some(t => t === 'FOR_ACCOUNTING' && vr_mayTransition(dv, t));
        if (canPick) {
            vr_fundBanks = {};
            ncaBanks.forEach(r => { vr_fundBanks[String(r.bank_account_id)] = r; });
            setTimeout(() => {
                const sel = document.getElementById('vr-fund-bank');
                if (!sel) return;
                sel.value = dv.bank_account_id && vr_fundBanks[String(dv.bank_account_id)] ? String(dv.bank_account_id) : '';
                vr_showFundBankBalance(dv, sel.value);
            }, 0);
            return saro + row('Bank Account (from the SARO\'s NCAs)', `<select id="vr-fund-bank" class="vr-fund-select" onchange="vr_saveFundBank(this.value)">
                    <option value="">— Select bank account —</option>
                    ${ncaBanks.map(r => `<option value="${vr_esc(r.bank_account_id)}">${vr_bankLabel(r)}${r.nca_numbers ? ' · NCA ' + vr_esc(r.nca_numbers) : ''}</option>`).join('')}
                </select><div id="vr-fund-bank-bal"></div>`);
        }
        return saro + row('Bank Account (from the SARO\'s NCAs)', dv.fund_bank
            ? vr_bankLabel(dv.fund_bank) + '<br>' + vr_balanceBadge(dv, dv.fund_bank.available_balance)
            : '<span style="color:#B45309;">No bank account selected.</span>');
    }
    return row('Fund Source', '<span style="color:#B45309;">No SARO tagged on this voucher.</span>');
}
async function vr_loadFundBanks(dv) {
    const sel = document.getElementById('vr-fund-bank');
    if (!sel) return;
    try {
        const res  = await vr_authFetch(`${VR_API}/voucher/bank/all`);
        const json = await res.json();
        const rows = json.data ?? [];
        vr_fundBanks = {};
        rows.forEach(r => { vr_fundBanks[String(r.bank_account_id)] = r; });
        sel.innerHTML = '<option value="">— Select bank account —</option>' + rows.map(r => `<option value="${vr_esc(r.bank_account_id)}">${vr_bankLabel(r)}</option>`).join('');
        sel.value = dv.bank_account_id ? String(dv.bank_account_id) : '';
        vr_showFundBankBalance(dv, sel.value);
    } catch (e) {
        sel.innerHTML = '<option value="">Could not load bank accounts</option>';
    }
}
function vr_showFundBankBalance(dv, id) {
    const el = document.getElementById('vr-fund-bank-bal');
    const b  = vr_fundBanks[id];
    if (el) el.innerHTML = b ? vr_balanceBadge(dv, b.available_balance) : '';
}
async function vr_saveFundBank(id) {
    try {
        const res  = await vr_authFetch(`${VR_API}/voucher/${vr_id}/fund-bank`, {
            method  : 'POST',
            headers : { 'Content-Type': 'application/json' },
            body    : JSON.stringify({ bank_account_id: id || null }),
        });
        const json = await res.json();
        if (!json.success) throw new Error(json.message || 'Failed to save the bank account.');
        if (vr_dv) vr_dv.bank_account_id = id || null;
        vr_showFundBankBalance(vr_dv, id);
    } catch (e) {
        alert(e.message);
    }
}

/* ══ ROLE CARDS — the add / edit form's cards (form.php), carried here once the DV is submitted: Certification (Box A) — Originating;
   Obligation + Object Code (Box B) and Funds Certification — FMD; Pre-Audit Checklist, Journal, Accounting Certification — Accounting
   (each + superadmin; card-roles.php). Typed in for now, NOT saved with the voucher: the values live in vr_rc while this voucher is open and
   the names / Obligation figures typed here go to the preview and the print (prp_dvPayload() reads vr_dv.cert_officer_name, fmd_officer_name,
   accountant_name, box_b). The Obligation figures are read from GET voucher/box-b (the COB line(s) of the DV's RFA(s)). ══ */
let vr_rc = {}, vr_rcDvId = 0, vr_rcBb = null, vr_rcBbKey = '', vr_rcTimer = null;
const VR_RC_PREVIEW_KEYS = /^(a_name|a_title|fc_name|ac_name|bb_)/;
function vr_rcNum(v) { return Number(String(v ?? '').replace(/[^0-9.-]/g, '')) || 0; }
function vr_rcRfaIds(dv) { return (dv.rfas || []).map(r => Number(r.allocation_id)).filter(Boolean); }
function vr_rcDvAmount(dv) { return Number(dv.gross_amount) || 0; }
/* The signers saved on the voucher (typed at an earlier step, returned by GET voucher/read) ↔ the role-card keys that show them. */
const VR_RC_SIGNERS = { a_name: 'cert_officer_name', a_title: 'cert_officer_title', fc_name: 'fmd_officer_name', ac_name: 'accountant_name' };
function vr_rcSaved(key) { return VR_RC_SIGNERS[key] && vr_dv ? (vr_dv[VR_RC_SIGNERS[key]] ?? '') : (vr_dv?.cards?.[key] ?? ''); }
function vr_rcGet(key) { return vr_rc[key] !== undefined ? vr_rc[key] : vr_dv?.cards?.[key]; }   // typed now, else saved at an earlier step
function vr_rcSigners() {   // what this viewer typed in the cards they see — saved with the status change, so the next office's preview / print has it
    const o = {};
    Object.keys(VR_RC_SIGNERS).forEach(k => { if (vr_rc[k] !== undefined) o[VR_RC_SIGNERS[k]] = String(vr_rc[k]).trim(); });
    // everything else typed / ticked in the cards (Journal, checklist, Certified boxes, remarks, FMD's Obligation figures) — the next office sees it as left
    const cards = {};
    Object.keys(vr_rc).forEach(k => { if (!VR_RC_SIGNERS[k] && vr_rc[k] !== undefined) cards[k] = vr_rc[k]; });
    if (Object.keys(cards).length) o.cards = cards;
    return o;
}
/* The card the viewer acts on at this step fills in by itself: the certifying officer is the signed-in user (and Box A's designation their position)
   and the Certified box is ticked — unless something was typed / saved already. Same stage → card map as vr_rcRequire(). */
function vr_rcSeedMe(dv) {
    const st = dv.status;
    const name = (key, v) => { if (v && vr_rc[key] === undefined && !String(vr_rcSavedOf(dv, key) ?? '').trim()) vr_rc[key] = v; };
    const tick = key => { if (vr_rc[key] === undefined && dv.cards?.[key] === undefined) vr_rc[key] = true; };
    if (VR_SHOW_BOX_A && (st === 'DRAFT' || st === 'REJECTED')) { name('a_name', VR_ME.name); name('a_title', VR_ME.title); tick('a_ok'); }
    else if (VR_SHOW_BOX_B && st === 'FOR_FMD_REVIEW') { name('fc_name', VR_ME.name); tick('fc_ok'); }
    else if (VR_SHOW_ACCT && ['FOR_ACCOUNTING', 'FOR_DIVISION_MANAGER', 'FOR_DEPARTMENT_MANAGER'].includes(st)) { name('ac_name', VR_ME.name); tick('ac_ok'); }
}
function vr_rcSavedOf(dv, key) { return VR_RC_SIGNERS[key] ? dv[VR_RC_SIGNERS[key]] : dv.cards?.[key]; }
function vr_rcIn(label, key, extra = {}) {   // a typed text input of a role card
    const v = vr_rc[key] ?? vr_rcSaved(key);
    return `<div class="vje-fg"><label>${label}</label><input type="${extra.type || 'text'}" data-rc="${key}" value="${vr_esc(v)}" ${extra.ph ? `placeholder="${vr_esc(extra.ph)}"` : ''} ${extra.ro ? 'readonly tabindex="-1"' : ''} autocomplete="off" oninput="vr_rcInput(this)"></div>`;
}
function vr_rcCheck(key, html, checked) {
    const on = vr_rcGet(key) !== undefined ? !!vr_rcGet(key) : !!checked;
    return `<label class="vr-rc-check"><input type="checkbox" data-rc="${key}" ${on ? 'checked' : ''} onchange="vr_rcInput(this)"><span>${html}</span></label>`;
}
function vr_rcBoxAHtml(dv) {
    return `<div class="vr-doc-section" id="vr-rc-box-a">
        <p class="vr-doc-section-hdr">Certification (Box A)</p>
        <div class="vr-card">
            <div class="vje-grid2">${vr_rcIn('Certifying Officer <span style="color:#DC2626;">*</span>', 'a_name', { ph: 'Full name' })}${vr_rcIn('Designation <span style="color:#DC2626;">*</span>', 'a_title', { ph: 'e.g. Regional Manager, NCR-North' })}</div>
            ${vr_rcCheck('a_ok', '<strong>Certified:</strong> expenses / cash advance necessary, lawful and incurred under my direct supervision.', false)}
        </div></div>`;
}
/* Box B's figures: what FMD typed (vr_rc.bb_*), else what GET voucher/box-b gave (vr_rcBb). */
function vr_rcBbVal(k) {
    if (vr_rcGet('bb_' + k) !== undefined) return vr_rcGet('bb_' + k);
    const d = vr_rcBb; if (!d) return '';
    return { source: d.program_source || '', fund: d.source_of_fund || '', cob: vr_fmtNum(d.approved_cob), obl: vr_fmtNum(d.obligated), disb: vr_fmtNum(d.disbursement) }[k] ?? '';
}
function vr_rcBoxBHtml(dv) {
    const num = (k, id) => `<input type="text" id="${id}" class="vr-rc-amt" data-rc="bb_${k}" data-money="1" inputmode="decimal" autocomplete="off" value="${vr_esc(vr_rcBbVal(k))}" ${VR_RO_OBL ? 'readonly tabindex="-1"' : ''} oninput="vr_rcInput(this)" onchange="vr_rcMoney(this)">`;
    const txt = (k, id) => `<input type="text" id="${id}" data-rc="bb_${k}" autocomplete="off" value="${vr_esc(vr_rcBbVal(k))}" ${VR_RO_OBL ? 'readonly tabindex="-1"' : ''} oninput="vr_rcInput(this)">`;
    return `<div class="vr-doc-section" id="vr-rc-box-b">
        <p class="vr-doc-section-hdr">Obligation (Box B)</p>
        <p class="vr-hint" style="margin:0 0 10px;">Filled in by FIMS from the COB and RFA records — read only.</p>
        <div class="vr-card"><table class="vr-rc-tbl"><tbody>
            <tr><td>1</td><td>Program Source</td><td>${txt('source', 'vr-bb-source')}</td></tr>
            <tr><td>2</td><td>Approved COB</td><td>${num('cob', 'vr-bb-cob')}</td></tr>
            <tr><td>3</td><td>Less: Obligated for the Year</td><td>${num('obl', 'vr-bb-obl')}</td></tr>
            <tr class="vr-rc-total"><td>4</td><td>Available Amount</td><td id="vr-bb-avail">₱ 0.00</td></tr>
            <tr><td>5</td><td>Disbursement for the year</td><td>${num('disb', 'vr-bb-disb')}</td></tr>
            <tr><td>6</td><td>Add: This Current DV</td><td id="vr-bb-dvamt">₱ 0.00</td></tr>
            <tr class="vr-rc-total"><td>7</td><td>Total</td><td id="vr-bb-total">₱ 0.00</td></tr>
            <tr><td>8</td><td>Source of Fund</td><td>${txt('fund', 'vr-bb-fund')}</td></tr>
        </tbody></table><p class="vr-rc-hint" id="vr-bb-note"></p></div></div>`;
}
function vr_rcObjCodeHtml(dv) {
    return `<div class="vr-doc-section" id="vr-rc-objcode">
        <p class="vr-doc-section-hdr">Object Code (Box B)</p>
        <div class="vr-card"><table class="vr-rc-tbl"><tbody>
            <tr><td>1</td><td>DV number</td><td id="vr-oc-dv">—</td></tr>
            <tr><td>2</td><td>RFA selected</td><td id="vr-oc-rfa">—</td></tr>
            <tr><td>3</td><td>RFA amount</td><td id="vr-oc-amt">₱ 0.00</td></tr>
            <tr><td>4</td><td>Less: This Current DV</td><td id="vr-oc-dvamt">₱ 0.00</td></tr>
            <tr class="vr-rc-total"><td>5</td><td>Balance <small style="font-weight:400;color:var(--afims-text-muted,#62657E);">(RFA balance less this DV)</small></td><td id="vr-oc-bal">₱ 0.00</td></tr>
        </tbody></table></div></div>`;
}
/* Funds Certification — sits inside the "B. Funds Certification" card under the fund source (SARO / bank account). */
function vr_rcFundsCertHtml(dv) {
    return `<div class="vr-rc-sub">
        <div class="vje-grid2">${vr_rcIn('Certifying Officer <span style="color:#DC2626;">*</span>', 'fc_name', { ph: 'Department Manager, FMD' })}${vr_rcIn('Remarks (required when returning)', 'fc_remarks', { ph: 'e.g. Missing billing statement' })}</div>
        ${vr_rcCheck('fc_ok', `<strong>Certified:</strong> adequate available funds / budgetary allotment in the amount of <strong>${vr_peso(vr_rcDvAmount(dv))}</strong>.`, false)}
    </div>`;
}
function vr_rcPreAuditItems(dv) {
    const codes = [...new Set((dv.atc_lines || []).map(a => String(a.atc_code || '').trim()).filter(Boolean))];
    return [
        { t: 'Approved RFA / CAF and contract', on: vr_rcRfaIds(dv).length > 0 },   // an approved RFA backs it: ticked (and can be unticked by hand)
        { t: 'Billing statement / statement of work accomplished' },
        { t: 'Inspection and acceptance report' },
        { t: "Contractor's invoice / official receipt" },
        { t: 'Tax computation' + (codes.length ? ' (' + codes.join(', ') + ')' : '') },
        { t: 'Proof of advance payment security (for recoupment)' },
    ];
}
function vr_rcPreAuditHtml(dv) {
    const items = vr_rcPreAuditItems(dv);
    return `<div class="vr-doc-section" id="vr-rc-preaudit">
        <p class="vr-doc-section-hdr">Pre-Audit Checklist</p>
        <div class="vr-card">${items.map((it, i) => vr_rcCheck('pa_' + i, vr_esc(it.t), it.on)).join('')}
            <p class="vr-rc-hint" id="vr-pa-count"></p></div></div>`;
}
function vr_rcJournalHtml(dv) {
    const jev = dv.jev?.jev_no || '';
    return `<div class="vr-doc-section" id="vr-rc-journal">
        <p class="vr-doc-section-hdr">Journal</p>
        <div class="vr-card"><div class="vje-grid3">
            <div class="vje-fg"><label>JEV No.</label><input type="text" readonly tabindex="-1" value="${vr_esc(jev)}" placeholder="Assigned when the JEV is saved"></div>
            ${vr_rcIn('Journalized by', 'jr_by', { ph: 'Name of accountant' })}
            ${vr_rcIn('Date', 'jr_date', { type: 'date' })}
            <div></div>
            ${vr_rcIn('Indexed by', 'jr_iby', { ph: 'Name' })}
            ${vr_rcIn('Date', 'jr_idate', { type: 'date' })}
        </div></div></div>`;
}
function vr_rcAcctCertHtml(dv) {
    return `<div class="vr-doc-section" id="vr-rc-acctcert">
        <p class="vr-doc-section-hdr">Accounting Certification</p>
        <div class="vr-card">
            <div class="vje-grid2">${vr_rcIn('Certifying Officer <span style="color:#DC2626;">*</span>', 'ac_name', { ph: 'Department Manager, Accounting' })}${vr_rcIn('Remarks (required when returning)', 'ac_remarks', { ph: 'e.g. Missing inspection report' })}</div>
            ${vr_rcCheck('ac_ok', '<strong>Certified:</strong> expenditure properly certified; supported by documents marked (x) per checklist; account codes proper; previous cash advance liquidated / accounted for.', false)}
        </div></div>`;
}
function vr_rcMoney(el) {   // a money box loses its typing format on blur: 1234.5 → 1,234.50
    el.value = el.value.trim() === '' ? '' : vr_fmtNum(vr_rcNum(el.value));
    vr_rc[el.dataset.rc] = el.value;
    vr_rcRefresh();
}
function vr_rcInput(el) {
    const k = el.dataset.rc;
    vr_rc[k] = el.type === 'checkbox' ? el.checked : el.value;
    vr_rcRefresh(VR_RC_PREVIEW_KEYS.test(k));
}
/* Draw the derived figures, hand the typed values to vr_dv (what the preview and Print send), and — when one of them is on the paper —
   re-draw the preview after a short pause. */
function vr_rcRefresh(preview = false) {
    const dv = vr_dv; if (!dv) return;
    const set = (id, t) => { const e = $vr(id); if (e) e.textContent = t; };
    const dvAmt = vr_rcDvAmount(dv);
    if ($vr('vr-bb-avail')) {
        const cob = vr_rcNum($vr('vr-bb-cob')?.value), obl = vr_rcNum($vr('vr-bb-obl')?.value), disb = vr_rcNum($vr('vr-bb-disb')?.value);
        set('vr-bb-avail', vr_peso(Math.round((cob - obl) * 100) / 100));
        set('vr-bb-dvamt', vr_peso(dvAmt));
        set('vr-bb-total', vr_peso(Math.round((disb + dvAmt) * 100) / 100));
    }
    if ($vr('vr-oc-dv')) {
        const d = vr_rcBb, nos = (d?.rfa_numbers?.length ? d.rfa_numbers : (dv.rfas || []).map(r => r.allocation_number)).filter(Boolean);
        const amt = Number(d?.rfa_amount) || 0;
        set('vr-oc-dv', dv.dv_no || '—');
        set('vr-oc-rfa', nos.join(', ') || '—');
        set('vr-oc-amt', vr_peso(amt));
        set('vr-oc-dvamt', vr_peso(dvAmt));
        set('vr-oc-bal', vr_peso(Math.round((amt - dvAmt) * 100) / 100));
    }
    if ($vr('vr-pa-count')) {
        const boxes = [...document.querySelectorAll('#vr-rc-preaudit input[type=checkbox]')];
        set('vr-pa-count', `${boxes.filter(b => b.checked).length} of ${boxes.length} documents checked`);
    }
    // typed values → what the preview / Print send (blank keeps the server's own: the current FMD / Accounting manager, the saved Box A)
    if (vr_rc.a_name !== undefined)  dv.cert_officer_name  = vr_rc.a_name;
    if (vr_rc.a_title !== undefined) dv.cert_officer_title = vr_rc.a_title;
    if (vr_rc.fc_name !== undefined) dv.fmd_officer_name   = vr_rc.fc_name;
    if (vr_rc.ac_name !== undefined) dv.accountant_name    = vr_rc.ac_name;
    if (VR_SEE_BOX_B && ['source', 'fund', 'cob', 'obl', 'disb'].some(k => vr_rcGet('bb_' + k) !== undefined)) {
        dv.box_b = { program_source: vr_rcBbVal('source'), source_of_fund: vr_rcBbVal('fund'), approved_cob: vr_rcBbVal('cob'), obligated: vr_rcBbVal('obl'), disbursement: vr_rcBbVal('disb') };
    }
    if (preview) {
        clearTimeout(vr_rcTimer);
        vr_rcTimer = setTimeout(() => { if (vr_dv === dv && $vr('vr-overlay').classList.contains('open')) vr_loadPreview(dv); }, 800);
    }
}
/* After vr_render(): fetch the Obligation figures once per voucher (when FMD's cards show), then fill the boxes FMD has not typed in. */
async function vr_rcInit(dv) {
    vr_rcRefresh();
    if (!VR_SHOW_BOX_B || dv.dv_remit || dv.remittance) return;
    const ids = vr_rcRfaIds(dv), key = vr_id + ':' + ids.join(',');
    const fill = () => {
        ['source', 'cob', 'obl', 'disb', 'fund'].forEach(k => { const el = document.querySelector(`#vr-rc-box-b [data-rc="bb_${k}"]`); if (el && vr_rcGet('bb_' + k) === undefined) el.value = vr_rcBbVal(k); });
        const n = (vr_rcBb?.lines || []).length;
        const note = $vr('vr-bb-note');
        if (note) note.textContent = !ids.length ? '' : n ? `From ${n} COB line${n === 1 ? '' : 's'} (revised amount, less what the approved RFAs / LAAs have obligated).` : 'The RFA has no COB line to read the figures from.';
        vr_rcRefresh();
    };
    if (!ids.length) return;
    if (key === vr_rcBbKey && vr_rcBb) { fill(); return; }
    try {
        const res = await vr_authFetch(`${VR_API}/voucher/box-b?rfa_ids=${ids.join(',')}&dv_id=${vr_id}`);
        const json = await res.json();
        if (!json.success) throw new Error(json.message || 'Failed to load the Box B figures.');
        if (vr_dv !== dv) return;
        vr_rcBb = json.data; vr_rcBbKey = key;
        fill();
    } catch (e) {
        const note = $vr('vr-bb-note');
        if (note) note.textContent = 'Could not load the figures.';
    }
}

/* Moving the voucher forward needs the certification of the unit that holds it — the fields marked * in its card (the Return goes through
   vrr_ and asks for remarks instead). Only a card that is on screen is checked: Box A by Originating on submitting (DRAFT / Returned), the
   Funds Certification by FMD at FOR_FMD_REVIEW, the Pre-Audit / Journal / Accounting Certification by Accounting from FOR_ACCOUNTING on. */
function vr_rcRequire() {
    const st = vr_dv?.status;
    const need = [];   // [data-rc key, label]
    if (st === 'DRAFT' || st === 'REJECTED') need.push(['a_name', 'Certification (Box A) — Certifying Officer'], ['a_title', 'Certification (Box A) — Designation']);
    else if (st === 'FOR_FMD_REVIEW') need.push(['fc_name', 'Funds Certification — Certifying Officer']);
    else if (['FOR_ACCOUNTING', 'FOR_DIVISION_MANAGER', 'FOR_DEPARTMENT_MANAGER'].includes(st)) need.push(['ac_name', 'Accounting Certification — Certifying Officer']);
    for (const [key, label] of need) {
        const el = document.querySelector(`#vr-body [data-rc="${key}"]`);
        if (!el || el.value.trim() !== '') continue;   // not shown to this viewer, or filled in
        el.scrollIntoView({ block: 'center' });
        el.focus();
        el.style.borderColor = '#DC2626';
        el.addEventListener('input', () => { el.style.borderColor = ''; }, { once: true });
        alert(`${label} is required.`);
        return false;
    }
    return true;
}

function vr_renderActions(dv) {
    const allowed = (dv.allowed_transitions || []).filter(t => vr_mayTransition(dv, t));
    const btn = (label, status, cls) => `<button type="button" class="nha-btn ${cls}" style="margin-left:8px;" onclick="vr_changeStatus('${status}')">${label}</button>`;
    let html = '';
    if (allowed.includes('FOR_FMD_REVIEW')) html += btn('Submit to FMD', 'FOR_FMD_REVIEW', 'nha-btn-primary');
    // DRAFT / REJECTED → FOR_ACCOUNTING is only offered for the monthly Remittance DV, which has no FMD step (a Returned one is simply submitted again);
    // from FOR_FMD_REVIEW it is FMD's approval
    if (allowed.includes('FOR_ACCOUNTING')) {
        html += dv.status === 'DRAFT'    ? btn('Submit to Accounting', 'FOR_ACCOUNTING', 'nha-btn-primary')
              : dv.status === 'REJECTED' ? btn('Resubmit to Accounting', 'FOR_ACCOUNTING', 'nha-btn-primary')
              :                            btn('FMD Approve', 'FOR_ACCOUNTING', 'nha-btn-primary');
    }
    if (allowed.includes('FOR_DIVISION_MANAGER'))   html += btn('Forward to Division Manager', 'FOR_DIVISION_MANAGER', 'nha-btn-primary');
    if (allowed.includes('FOR_DEPARTMENT_MANAGER')) html += btn('Forward to Department Manager', 'FOR_DEPARTMENT_MANAGER', 'nha-btn-primary');
    if (allowed.includes('FOR_TREASURY'))   html += btn('Approve &amp; Forward to Treasury', 'FOR_TREASURY', 'nha-btn-primary');
    if (allowed.includes('RELEASED'))       html += btn('Release Payment', 'RELEASED', 'nha-btn-primary');
    if (allowed.includes('REJECTED'))       html += btn('Return', 'REJECTED', 'nha-btn-outline'); // status code stays REJECTED (API / DB); only the label says "Return"
    // A Returned voucher is back with the originating office, so there is no "approve" to press here: it is corrected and re-submitted, which restarts the
    // review at FMD. That goes through the edit form (not a bare status change) because a Returned voucher no longer holds its RFA — only update() re-checks
    // RFA availability and amounts before it is submitted again. Same condition as the list's Edit button (the server's EDITABLE statuses).
    // The monthly Remittance DV is the exception: it has no RFA and keeps its tax lines, so "Resubmit to Accounting" (above) is a plain status change and
    // Edit is just an optional step beside it. Editing a Remittance DV is Accounting's (RemittanceListService::DV_RCS, the server refuses anyone else), so
    // the button is left out for other offices.
    if (dv.status === 'REJECTED' && dv.is_editable && !(dv.dv_remit && !VR_IS_SYSADMIN && VR_RC_ID !== '012')) {
        const alsoResubmit = allowed.includes('FOR_ACCOUNTING');
        html += `<button type="button" class="nha-btn ${alsoResubmit ? 'nha-btn-outline' : 'nha-btn-primary'}" style="margin-left:8px;" onclick="vr_editReturned()">${alsoResubmit ? 'Edit' : 'Edit &amp; Resubmit'}</button>`;
    }
    // no Cancel button: a voucher is returned (Return), not cancelled, from this modal
    // Separation of duties hides the next Accounting step from whoever already took an earlier one — say so, otherwise the approve button just isn't there.
    const me = VR_CURRENT_USER_ID;
    let why = '';
    if (!VR_IS_SYSADMIN && me > 0 && VR_RC_ID === VR_STAGE_HOLDER_RC[dv.status]) {
        if (dv.status === 'FOR_DIVISION_MANAGER' && Number(dv.accounting_processed_by) === me) why = 'You forwarded this voucher to the Division Manager, so you can\'t also approve it. Another Accounting user must do the Division Manager step.';
        else if (dv.status === 'FOR_DEPARTMENT_MANAGER' && [dv.accounting_processed_by, dv.division_reviewed_by].some(u => Number(u) === me)) why = 'You already acted on an earlier Accounting step of this voucher, so the Department Manager approval must be done by a different user.';
    }
    if (why) html = `<span style="font-size:var(--fs-sm);color:var(--afims-warning-text,#8A6400);max-width:420px;display:inline-block;text-align:left;vertical-align:middle;">${vr_esc(why)}</span>` + html;
    $vr('vr-actions').innerHTML = html;
}

/* ══════════════════════════════════════════════════════════════
   JOURNAL ENTRY (Accounting stage)   prefix: vje_
   Three sub-sections, all saved together via one POST .../journal-entry:
     - Deduction — 0+ rows, fims.disbursement_voucher_deductions (editable here; was a static
       read-only table set only by Originating until Accounting could edit it too)
     - Withholding Tax Classification (ATC) — 0+ rows, fims.disbursement_voucher_atc_lines
     - Accounting Entries (DV) — the actual debit/credit JEV, with optional SL Code/SL Detail
═══════════════════════════════════════════════════════════════ */

let VJE_COA = []; // posting_allowed chart-of-accounts rows, loaded once per modal open
let VJE_ATC = []; // active ATC codes, loaded once per modal open
let VJE_DED = []; // active deduction types, loaded once per modal open
let VJE_RC  = []; // responsibility centers, for ATC "Chargeability", loaded once per modal open
let VJE_SL  = []; // SL masters, for the Accounting Entries grid's SL Code picker, loaded once per modal open
let VJE_BOOKS = []; // fims.books (Main Office/CISFA/NGC/MPLC-PPMO/PPMO), for the Accounting Entries Book picker, loaded once per modal open
let VJE_RFA = []; // RFAs, for the Accounting Entries RFA list, loaded once per modal open
let vje_seq    = 0;
let vje_atcSeq = 0;
let vje_dedSeq = 0;
let vje_dv     = null; // the open DV — vje_liveGrossLessDeductions() reads its gross_amount

/* ── VAT — same model as form.php's vf_addVatLine() and the Accounting DV Processing page's VAT tab ──
     1. Statutory VAT, fixed 12% — INFORMATIONAL, never subtracted from the Net Amount:
          Inclusive: Tax Base = Gross / 1.12, VAT = Gross - Tax Base
          Exclusive: Tax Base = Gross,        VAT = Gross x 12%
     2. Withholding VAT, a rate typed by Accounting — the real deduction: Tax Base x rate.
   The saved deduction line carries the Withholding VAT; its gross_amount is the Tax Base, and inclusive vs. exclusive is
   inferred from it (a base below the DV's gross means inclusive). */
const VJE_VAT_RATE = 12;
function vje_vatSplit(gross, vatType) {
    if (vatType === 'none') return { vat: 0, base: Math.round(gross * 100) / 100 }; // no VAT at all — Tax Base is just Gross
    const r2 = n => Math.round((n + Number.EPSILON) * 100) / 100;
    const vat  = r2(vatType === 'exclusive' ? gross * VJE_VAT_RATE / 100 : gross - gross / (1 + VJE_VAT_RATE / 100));
    const base = r2(vatType === 'exclusive' ? gross : gross - vat);
    return { vat, base };
}
// Non-VAT and Exclusive both leave base == gross — there's no separate stored field distinguishing them,
// so a saved/reloaded line always infers back to Exclusive; Non-VAT is a same-session re-selection only.
function vje_vatTypeOf(gross, base) { return Number(base) > 0 && Number(base) < gross - 0.005 ? 'inclusive' : 'exclusive'; }
/* A legacy VAT line saved as a flat peso amount with no rate can't be shown as Withholding VAT %, so it keeps the plain Rate/Amount row. */
function vje_isFlatVat(d) { return (d.rate === null || d.rate === undefined || d.rate === '') && Number(d.deduction_amount) > 0; }
const vje_money2 = n => Number(n || 0).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });

/* Comma-formatted amount inputs (Deduction Amount, ATC Tax Base, Debit, Credit). They are type="text" — a type="number" input
   rejects "300,000.00" — so vje_num() strips the commas before any calculation reads the value, and vje_money2() writes it back
   with them. Typing re-inserts the commas live, keeping the caret where it was. Same convention as voucher/form.php's
   vf_numVal / vf_fmtMoneyVal / vf_liveFormatMoney / vf_bindMoneyInput (repeated here: this partial doesn't depend on that one). */
const vje_num = v => parseFloat(String(v ?? '').replace(/,/g, '')) || 0;
function vje_liveFormatMoney(el) {
    const cursor = el.selectionStart ?? el.value.length;
    let before = 0;
    for (let i = 0; i < cursor; i++) { if (el.value[i] !== ',') before++; }
    let clean = el.value.replace(/[^0-9.]/g, '');
    const dot = clean.indexOf('.');
    if (dot !== -1) clean = clean.slice(0, dot + 1) + clean.slice(dot + 1).replace(/\./g, '');
    let [intPart, decPart] = clean.split('.');
    intPart = (intPart || '').replace(/^0+(?=\d)/, '');
    el.value = intPart.replace(/\B(?=(\d{3})+(?!\d))/g, ',') + (decPart !== undefined ? '.' + decPart : '');
    let pos = 0, seen = 0;
    while (pos < el.value.length && seen < before) { if (el.value[pos] !== ',') seen++; pos++; }
    el.setSelectionRange(pos, pos);
}
function vje_bindMoney(el) {
    if (!el || el.dataset.vjeMoneyBound) return;
    el.dataset.vjeMoneyBound = '1';
    el.addEventListener('input', () => vje_liveFormatMoney(el));
    el.addEventListener('blur', () => { el.value = el.value.trim() === '' ? '' : vje_money2(vje_num(el.value)); });
}

// Visible only while the voucher is at FOR_ACCOUNTING and the viewer is Accounting Dept (RC 012)
// or sysadmin — same rule the server enforces in DisbursementVoucherService::saveJournalEntry().
function vje_visible(dv) {
    return dv.status === 'FOR_ACCOUNTING' && (VR_IS_SYSADMIN || VR_RC_ID === '012');
}

function vje_section(dv) {
    return vje_vatEditor(dv) + vje_taxesEditor(dv) + vje_entriesCard(dv);
}

/**
 * Read-only "Accounting Entries" presentation shown whenever a JEV exists but Accounting isn't
 * actively editing it (any stage past FOR_ACCOUNTING — see vje_visible()'s doc comment) — the
 * editable grid (vje_entriesCard) disappears once the DV moves on, so without this the printed
 * voucher would show no journal entry at all past that point. Grouped by GL account (UACS code):
 * the group's own row carries the account's Debit/Credit TOTAL (summed from its own lines), and
 * each line under it is its SL Code breakdown. The sub-line label is the line's own description
 * (set when Accounting prepared the JEV — see vje_syncAutoLines()) falling back to its SL Detail /
 * SL Code name, and the small number is the line's position in the JEV (jevl.line_number), not an
 * SL code.
 */
/** Account code rendered as separate boxed segments (e.g. "2 01 01 010 02") — same visual
    convention as the Chart of Accounts page's own code chip (chart-of-accounts-page.php's
    coa_codeChip()), reused here so a line's account reads the same way in both places. */
function vr_codeChip(code) {
    const parts = String(code ?? '').split('-').filter(p => p !== '');
    if (!parts.length) return '';
    const segs = parts.map((p, i) => {
        const bg     = i === 0 ? 'var(--afims-surface-subtle)' : 'var(--afims-primary-soft)';
        const fg     = i === 0 ? 'var(--afims-text)' : 'var(--afims-primary-text)';
        const border = i > 0 ? 'border-left:1px solid var(--afims-border);' : '';
        return `<span style="background:${bg};color:${fg};padding:2px 6px;font-size:var(--fs-xs);font-weight:700;font-family:var(--font-body);font-variant-numeric:tabular-nums;${border}">${vr_esc(p)}</span>`;
    }).join('');
    return `<span style="display:inline-flex;border:1px solid var(--afims-border, #E4ECF2);border-radius:5px;overflow:hidden;vertical-align:middle;">${segs}</span>`;
}

/** A group's sub-line labels, stacked inside the header row's own Description cell — General
    Form No. 1 convention: the claimant/vendor name prints in black (the filled-in variable), each
    withholding tax rate/type breakdown prints in plain black, and any line actually posted to a
    chart_of_accounts child row (parent_account_id set — a vendor/SL sub-account; SL is no longer a
    separate sl_masters table, see "03 - alter_table/37") shows that child account's own code
    labeled "SL Code:" — the row's Account Code cell already shows its PARENT control account. */
function vje_groupSubLabels(group, dv) {
    return group.items.map(it => {
        const l      = it.line;
        const debit  = Number(l.debit)  || 0;
        const credit = Number(l.credit) || 0;
        let label;
        if (it.isChild) {
            label = `<span style="font-size:var(--fs-sm);color:var(--afims-text-muted, #62657E);"><span style="margin-right:4px;">SL Code:</span>${vr_codeChip(l.account_code)}<span style="margin-left:6px;">${vr_esc(l.account_title || '—')}</span></span>`;
        } else if (dv?.account_code && group.account_code === dv.account_code && debit > 0 && (dv.claimant_name || dv.vendor_name)) {
            label = `<span style="font-size:var(--fs-base);color:var(--afims-text, #1e293b);">${vr_esc(dv.claimant_name || dv.vendor_name)}</span>`;
        } else {
            const atc = (dv?.atc_lines ?? []).find(a => a.account_code === group.account_code && Math.abs((Number(a.withholding_tax) || 0) - credit) < 0.01);
            label = atc
                ? `<span style="font-size:var(--fs-base);color:var(--afims-text, #1e293b);"><span style="display:inline-block;width:40px;">${vr_esc(atc.rate)}%</span>${vr_esc(atc.atc_description || atc.atc_code)}</span>`
                : (l.description ? `<span style="font-size:var(--fs-base);color:var(--afims-text-muted, #62657E);">${vr_esc(l.description)}</span>` : '');
        }
        return label ? `<div style="text-align:left;">${label}</div>` : '';
    }).join('');
}
/** GL-grouped, read-only rendering of a posted JEV's lines — used by the SETUP JEV's read-only
    presentation (vje_groupedEntriesCard()). (It also drew each PAYMENT JEV's card; those are no longer shown in this modal.)
    A line posted directly to a chart_of_accounts child row (an SL/vendor sub-account) groups under
    its PARENT control account instead of its own code, same as the paper form shows one control
    account with its SL breakdown underneath — see vje_groupSubLabels() for that breakdown, stacked
    inside the same row's Description cell (one row per account, no separate line-number column). */
function vje_groupedTable(lines, dv = null) {
    const totalDebit  = lines.reduce((s, l) => s + (Number(l.debit)  || 0), 0);
    const totalCredit = lines.reduce((s, l) => s + (Number(l.credit) || 0), 0);

    const resolved = lines.map(l => {
        const acct   = (VJE_COA || []).find(a => a.account_code === l.account_code);
        const parent = acct?.parent_account_id ? (VJE_COA || []).find(a => a.account_id === acct.parent_account_id) : null;
        return {
            line: l,
            isChild: !!parent,
            headerCode:  parent ? parent.account_code : l.account_code,
            headerTitle: parent ? parent.account_title : l.account_title,
        };
    });

    const groups = [];
    const byCode = new Map();
    resolved.forEach(it => {
        if (!byCode.has(it.headerCode)) {
            const g = { account_code: it.headerCode, account_title: it.headerTitle, items: [], debit: 0, credit: 0 };
            byCode.set(it.headerCode, g);
            groups.push(g);
        }
        const g = byCode.get(it.headerCode);
        g.items.push(it);
        g.debit  += Number(it.line.debit)  || 0;
        g.credit += Number(it.line.credit) || 0;
    });

    // Same format as the auto-generated entry (section C): Account Code | Account Description | Debit | Credit, debit rows first,
    // credit-only rows indented, a bold Total row. Sub-ledger detail stays under the title, muted.
    const isCr = g => !(Number(g.debit) > 0) && Number(g.credit) > 0;
    const ordered = groups.filter(g => !isCr(g)).concat(groups.filter(isCr));
    const num = n => Number(n) > 0 ? vr_fmtNum(n) : '';
    const rows = ordered.map(g => `<tr>
                <td>${vr_esc(g.account_code)}</td>
                <td${isCr(g) ? ' class="vr-ap-cr"' : ''}>${vr_esc(g.account_title || '—')}<div class="vr-ap-sub">${vje_groupSubLabels(g, dv)}</div></td>
                <td>${num(g.debit)}</td>
                <td>${num(g.credit)}</td>
            </tr>`).join('');
    const bad = Math.abs(totalDebit - totalCredit) > 0.005;

    return `<table class="vr-ap-table">
            <thead><tr>
                <th style="width:150px;">Account Code</th>
                <th>Account Description</th>
                <th style="text-align:right;width:190px;">Debit</th>
                <th style="text-align:right;width:190px;">Credit</th>
            </tr></thead>
            <tbody>${rows}
                <tr class="vr-ap-total${bad ? ' vr-ap-bad' : ''}"><td></td><td>Total</td><td>${vr_fmtNum(totalDebit)}</td><td>${vr_fmtNum(totalCredit)}</td></tr>
            </tbody>
        </table>`;
}

function vje_groupedEntriesCard(dv) {
    const lines = dv.jev?.lines ?? [];
    if (!lines.length) return '';

    return `${dv.jev?.book_name ? `<p class="vr-hint" style="margin:0 0 8px;">Book: ${vr_esc(dv.jev.book_name)}</p>` : ''}
    <div class="vr-card vr-ap-card">${vje_groupedTable(lines, dv)}</div>`;
}

/** Editable at the Accounting stage — section B's VAT row only (vje_addVatLine() appends here, not
    #vje-ded-list — see vje_vatRow()/vje_dedRows()). */
function vje_vatEditor(dv) {
    return `<div id="vje-vat-list"></div>`;
}

/** Editable at the Accounting stage — section C's ATC + other deduction rows. Was a static read-only
    table set only by Originating at creation; Accounting can now add/change/remove rows here too, same
    as ATC below. Feeds vje_syncAutoLines()'s Cr lines the same way a loaded one from creation always did. */
function vje_taxesEditor(dv) {
    // Same as the entry form: ATC and other deduction rows share one list (added in the order clicked, each new one below the
    // previous), with one "+ TYPE" pill per deduction type and a "+ ATC ROW" pill under it. The pills are filled in by
    // vje_renderDedTypeButtons() once the deduction types have loaded (vje_init()).
    return `
        <div class="vr-ded-section">
            <div id="vje-ded-list"></div>
            <div class="vr-ded-types" id="vje-ded-types"></div>
        </div>`;
}

function vje_entriesCard(dv) {
    return `
        <div class="vr-card">
            <div class="vje-section-hdr">
                <p class="vr-card-title" style="margin:0;">Accounting Entries <span class="vr-hint" style="display:inline;font-weight:400;text-transform:none;">(optional)</span></p>
            </div>
            <div style="display:flex;gap:16px;flex-wrap:wrap;margin-bottom:10px;">
                <div class="nha-fg" style="max-width:260px;">
                    <label>Book <span class="nha-req">*</span></label>
                    <select id="vje-book"><option value="">Select a book…</option></select>
                    <span class="vje-err" id="vje-err-book" style="display:none;color:var(--afims-danger,#C0392B);font-size:var(--fs-sm);">Book is required.</span>
                </div>
            </div>
            <p class="vr-hint" style="margin:0 0 8px;">Add one line per journal entry.</p>
            <div style="overflow-x:auto;">
                <table class="vr-ledger vje-edit-table" style="min-width:900px;">
                    <thead><tr>
                        <th style="text-align:left;min-width:220px;">Account Code</th>
                        <th style="text-align:left;min-width:200px;">Particular</th>
                        <th style="text-align:right;width:110px;">Debit (₱)</th>
                        <th style="text-align:right;width:110px;">Credit (₱)</th>
                        <th style="width:30px;"></th>
                    </tr></thead>
                    <tbody id="vje-lines-tbody"></tbody>
                    <tfoot><tr class="vr-l-total">
                        <td colspan="2" style="text-align:right;">Total</td>
                        <td class="vr-l-val" id="vje-total-debit">₱ 0.00</td>
                        <td class="vr-l-val" id="vje-total-credit">₱ 0.00</td>
                        <td></td>
                    </tr></tfoot>
                </table>
            </div>
            <button type="button" class="nha-btn nha-btn-ghost" style="margin-top:8px;" onclick="vje_addNewLine()">+ Add Line</button>
            <div style="display:flex;justify-content:space-between;align-items:center;margin-top:12px;">
                <span id="vje-balance-msg" style="font-weight:600;font-size:var(--fs-base);"></span>
            </div>
        </div>`;
}

// path must NOT start with "/" — see app/pages/voucher/form.php's vf_getJson() doc comment for why
// (the sub-folder deployment shim double-prefixes a bare-quoted "/word" literal).
async function vje_getJson(path) {
    const res  = await vr_authFetch(VR_API + '/' + path);
    if (!res.ok) throw new Error('HTTP ' + res.status);
    const json = await res.json();
    if (!json.success) throw new Error(json.message || 'Request failed.');
    return json;
}

async function vje_init(dv) {
    vje_dv = dv;
    try {
        const [coaJson, atcJson, dedJson, rcJson, slJson, booksJson, rfaJson] = await Promise.all([
            // postable_only (not the region-scoped /chart-of-accounts/all) — posting a voucher
            // isn't restricted to the preparer's own region, so every active+postable GL account
            // should be selectable here regardless of which region it belongs to.
            vje_getJson('chart_of_accounts/all?postable_only=1'),
            vje_getJson('voucher/atc-codes'),
            vje_getJson('voucher/deduction-types'),
            vje_getJson('responsibility-center/all'),
            vje_getJson('voucher/sl-codes'),
            vje_getJson('books/all'),
            vje_getJson('voucher/rfa/all'),
        ]);
        VJE_COA = (coaJson.data ?? []).filter(a => a.posting_allowed);
        VJE_ATC = atcJson.data ?? [];
        VJE_DED = dedJson.data ?? [];
        VJE_RC  = rcJson.data ?? [];
        VJE_SL  = slJson.data ?? [];
        VJE_BOOKS = booksJson.data ?? [];
        VJE_RFA = rfaJson.data ?? [];
    } catch (e) {
        VJE_COA = []; VJE_ATC = []; VJE_DED = []; VJE_RC = []; VJE_SL = []; VJE_BOOKS = []; VJE_RFA = [];
    }

    const vjeBookSel = $vr('vje-book');
    if (vjeBookSel) {
        vjeBookSel.innerHTML = '<option value="">Select a book…</option>' +
            VJE_BOOKS.map(b => `<option value="${b.book_id}">${vr_esc(b.name)}</option>`).join('');
        // a payroll remittance DV (GSIS / BIR / … of an imported payroll) comes with its entry filled in: its Book defaults to the Main Office
        // (the payroll's book) instead of blocking Accounting's forward with "Book is required" — still changeable
        const vjeMain = dv.remittance ? VJE_BOOKS.find(b => /^main office$/i.test(String(b.name || '').trim())) : null;
        vjeBookSel.value = dv.jev?.book_id || (vjeMain ? vjeMain.book_id : '');
    }
    vje_renderDedTypeButtons();
    vje_dedSeq = 0;
    vje_dedRows().forEach(r => r.remove());
    (dv.deductions ?? []).forEach(d => vje_addDeductionLine(d));
    vje_recalcDeductions();

    vje_atcSeq = 0;
    vje_atcRows().forEach(r => r.remove());
    (dv.atc_lines ?? []).forEach(a => vje_addAtcLine(a));
    vje_recalcAtc();

    vje_seq = 0;
    $vr('vje-lines-tbody').innerHTML = '';
    // A monthly Remittance DV's entry (Dr each liability the withholding was credited to / Cr Accounts Payable) is saved with the DV when it is created. When none was
    // stored — a DV saved without it — the grid starts from the remittance's own entry (what the Create DV form shows as its Accounting Entry) instead of empty:
    // Accounting only has to pick the Book and save it. Every other DV loads exactly what was saved.
    const jevLines = (dv.jev?.lines ?? []).length ? dv.jev.lines : (dv.dv_remit?.lines ?? []);
    if (jevLines.length) {
        // Reload whatever was saved before (one flat row each, same order), then TAG each loaded
        // line with the same data-auto-source vje_upsertAutoLine() would have given it, by matching
        // it against the Dr account/the just-loaded Deduction rows/the just-loaded ATC rows.
        // Accounting Entries now ALWAYS auto-syncs (see vje_syncAutoLines()'s doc comment) — without
        // this, that sync would duplicate a line that's already there instead of recognizing and
        // updating it. A loaded line matching none of those (a manual split Accounting entered by
        // hand, etc.) is left untagged, so sync never touches it.
        const usedDed = new Set(), usedAtc = new Set();
        let drUsed = false, apUsed = false;
        jevLines.forEach(l => {
            const lineId = vje_addLine(l);
            const tr = $vr(`vje-row-${lineId}`);
            const debit  = Number(l.debit)  || 0;
            const credit = Number(l.credit) || 0;

            if (!drUsed && debit > 0 && l.account_code === (dv.account_code || '')) {
                tr.dataset.autoSource = 'dr';
                drUsed = true;
                return;
            }
            const dedMatch = [...vje_dedRows()].find(dtr => {
                const idx = dtr.id.replace('vje-ded-row-', '');
                if (usedDed.has(idx)) return false;
                const type = VJE_DED.find(t => String(t.deduction_type_id) === dtr.querySelector('.vje-ded-type').value);
                const acctCode = type?.account_code || dtr.querySelector('.vje-ded-acct')?.value.trim() || '';
                const amount = vje_num(dtr.querySelector('.vje-ded-amount').value);
                return acctCode === l.account_code && Math.abs(amount - credit) < 0.01;
            });
            if (dedMatch) {
                const idx = dedMatch.id.replace('vje-ded-row-', '');
                usedDed.add(idx);
                tr.dataset.autoSource = `ded:${idx}`;
                return;
            }
            const atcMatch = [...vje_atcRows()].find(atr => {
                const idx = atr.id.replace('vje-atc-row-', '');
                if (usedAtc.has(idx)) return false;
                const def  = VJE_ATC.find(c => c.atc_code === atr.querySelector('.vje-atc-code').value);
                const rate = parseFloat(atr.querySelector('.vje-atc-rate').value) || 0;
                const base = vje_num(atr.querySelector('.vje-atc-base').value);
                return def?.account_code === l.account_code && Math.abs(vje_pctOf(base, rate) - credit) < 0.01;
            });
            if (atcMatch) {
                const idx = atcMatch.id.replace('vje-atc-row-', '');
                usedAtc.add(idx);
                tr.dataset.autoSource = `atc:${idx}`;
                return;
            }
            if (!apUsed && credit > 0 && (l.account_code === (dv.vendor_ap_account_code || '2-01-01-010') || String(l.account_code || '').startsWith('2-01-01-010'))) {
                tr.dataset.autoSource = 'ap';
                apUsed = true;
            }
        });
        vje_recalc();
    }
    vje_syncAutoLines();

    vje_updateAcctgEntryPanels(dv);
}

/** Gross minus whatever is currently in the Deduction grid — the live "net before withholding tax"
    figure. Used wherever the old code read the DV's static dv.net_amount (which was fixed at
    whatever deductions existed at save time); now that Deductions are editable here, that snapshot
    would go stale the moment a row changes. */
function vje_liveGrossLessDeductions() {
    return Math.max(0, (Number(vje_dv?.gross_amount) || 0) - vje_totalDeductions());
}

/* ── Deduction + ATC rows (editable — Accounting can add/change/remove them here too, not just Originating at creation).
   Same blocks as the entry form: one list (#vje-ded-list), each new row added below the previous one. ───────────── */
/** "2-04-01-040 Guaranty/Security Deposits Payable" — an account code with its Chart of Accounts title. */
function vr_acctLabel(code) {
    if (!code) return '';
    const t = (VJE_COA.find(a => a.account_code === code) || {}).account_title || '';
    return [code, t].filter(Boolean).join(' ');
}
function vje_atcAcctHint(tr) {
    const el = tr.querySelector('.vr-acct-hint');
    if (!el) return;
    el.textContent = vr_acctLabel((VJE_ATC.find(c => c.atc_code === tr.querySelector('.vje-atc-code').value) || {}).account_code);
}
// Section B's VAT row and section C's ATC/other-deduction rows are visually two different cards now, but
// still one logical "deductions" set for totaling/collecting/clearing on save — see vje_totalDeductions()/
// vje_collectDeductions(). A legacy saved VAT line with no rate (flatLegacy) still renders as a plain row
// in #vje-ded-list, not #vje-vat-list.
function vje_dedRows() { return [...$vr('vje-vat-list').querySelectorAll('.vje-ded-row'), ...$vr('vje-ded-list').querySelectorAll('.vje-ded-row')]; }
function vje_atcRows() { return $vr('vje-ded-list').querySelectorAll('.vje-atc-row'); }

/* One "+ TYPE" pill per deduction type (payroll-only types only on a payroll DV) plus "+ ATC ROW" — same as the form's. */
function vje_renderDedTypeButtons() {
    const box = $vr('vje-ded-types');
    if (!box) return;
    const types = VJE_DED.filter(t => vje_dv?.payroll || !String(t.code || '').startsWith('PAYROLL_'));
    // One "Less: + Add deduction…" dropdown (same as the entry form) instead of a pill per type: picking an option adds that row, then it resets.
    box.innerHTML = `<span class="vr-ded-less">Less:</span>
        <select class="vr-ded-add-select" id="vje-ded-add" aria-label="Add deduction">
            <option value="">+ Add deduction…</option>
            ${types.map(t => `<option value="t:${vr_esc(t.deduction_type_id)}">${vr_esc(t.name)}</option>`).join('')}
            <option value="atc">ATC row (withholding tax)</option>
        </select>`;
    $vr('vje-ded-add').addEventListener('change', e => {
        const v = e.target.value;
        e.target.value = '';
        if (v === 'atc') vje_addAtcLine();
        else if (v.startsWith('t:')) vje_addDeductionLine({ deduction_type_id: v.slice(2) });
    });
}

/* Retention, Advance Recoupment and Penalty Tax are one figure per voucher (VAT too) — same rule as the entry form's
   VF_SINGLE_DED and the server's SINGLE_DEDUCTION_TYPES. "Other" can repeat. A line already SAVED twice (older data) still loads. */
const VJE_SINGLE_DED = ['RETENTION', 'RECOUPMENT', 'PENALTY_TAX'];

function vje_addDeductionLine(d = null) {
    const idx = ++vje_dedSeq;
    const typeId = d?.deduction_type_id != null ? String(d.deduction_type_id) : '';
    const type = VJE_DED.find(t => String(t.deduction_type_id) === typeId);
    if (type && VJE_SINGLE_DED.includes(type.code) && !(d?.gross_amount != null)) {
        if ([...vje_dedRows()].some(r => r.querySelector('.vje-ded-type').value === typeId)) {
            alert(`"${type.name}" is already added — edit that line instead (it can only be added once).`);
            return;
        }
    }
    // VAT gets its own row (Inclusive/Exclusive, VAT Computation, Withholding VAT) — a singleton, like the entry form's.
    // A pill click passes only {deduction_type_id}; a saved line also carries gross_amount (its Tax Base).
    if (type?.code === 'VAT') {
        const saved = d?.gross_amount != null;
        if (!(saved && vje_isFlatVat(d))) {
            if (!vje_vatRow()) return vje_addVatLine(idx, d, saved);
            if (!saved) { alert('A VAT line is already added — edit it instead.'); return; }
        }
    }
    // The posting-account picker shows only when the deduction type has no default posting account
    // (deduction_types.account_code IS NULL — e.g. "OTHER"); the type's own default always wins — see fetchDeductions()'s COALESCE.
    const needsAcct = !!type && !type.account_code;
    const div = document.createElement('div');
    div.className = 'vje-row vje-ded-row';
    div.id = `vje-ded-row-${idx}`;
    div.innerHTML = `
        <button type="button" class="vje-remove" title="Remove" onclick="vje_removeDeductionLine(${idx})">&times;</button>
        <div class="vr-ded-label"><span class="vr-less">Less:</span> <b>${vr_esc(type?.name || d?.name) || '—'}</b>${(vr_dv?.payroll && String(type?.code || '') === 'PAYROLL_OTHER') ? '<span class="vr-acct-hint">various accounts — see the accounting entry</span>' : (type?.account_code ? `<span class="vr-acct-hint">${vr_esc(vr_acctLabel(type.account_code))}</span>` : '')}</div>
        <input type="hidden" class="vje-ded-type" value="${vr_esc(typeId)}">
        <div class="vje-grid2">
            <div class="vje-fg"><label>Rate (%)</label><input type="number" class="vje-ded-rate" min="0" step="0.01" placeholder="e.g. 10"></div>
            <div class="vje-fg"><label>Deduction Amount (₱)</label><input type="text" inputmode="decimal" class="vje-ded-amount" placeholder="Auto-computed"></div>
        </div>
        ${needsAcct ? `<div class="vje-fg" style="margin-top:6px;"><label>Posting Account *</label><input type="text" class="vje-ded-acct" placeholder="Search GL account code (UACS)…"></div>` : ''}`;
    // A saved VAT line is Withholding VAT: its rate applies to its own Tax Base (gross_amount), not the DV's gross.
    if (type?.code === 'VAT' && d?.gross_amount != null) div.dataset.base = Number(d.gross_amount) || 0;
    div.querySelector('.vje-ded-rate').value = d?.rate ?? '';
    div.querySelector('.vje-ded-amount').value = d?.deduction_amount != null ? vje_money2(d.deduction_amount) : '';
    vje_bindMoney(div.querySelector('.vje-ded-amount')); // before the listener below, so it reads the comma-formatted value
    div.querySelector('.vje-ded-rate').addEventListener('input', () => vje_recalcDeductionLine(idx));
    div.querySelector('.vje-ded-amount').addEventListener('input', () => vje_recalcDeductionLine(idx));
    $vr('vje-ded-list').appendChild(div);
    const acct = div.querySelector('.vje-ded-acct');
    if (acct) {
        acct.value = d?.account_code ?? '';
        nhaSearchableSelect(acct, VJE_COA.map(a => ({ value: a.account_code, label: a.account_title })));
        acct.addEventListener('input', () => vje_recalcDeductionLine(idx));
    }
    vje_recalcDeductionLine(idx);
}

function vje_removeDeductionLine(idx) {
    $vr(`vje-ded-row-${idx}`)?.remove();
    vje_recalcDeductions();
}

function vje_vatRow() { return $vr('vje-vat-list').querySelector('.vje-ded-row[data-vat="1"]'); }

/* The VAT row: the toggle, a read-only VAT Computation block and the Withholding VAT block. It reuses .vje-ded-rate /
   .vje-ded-amount for the Withholding VAT, so vje_collectDeductions() / vje_totalDeductions() need no special case — except
   gross_amount, which is the Tax Base (row.dataset.base, kept by vje_syncVat()). */
function vje_addVatLine(idx, d, saved) {
    const typeId = String(d.deduction_type_id);
    const gross  = Number(vje_dv?.gross_amount) || 0;
    const vatType = saved ? vje_vatTypeOf(gross, Number(d.gross_amount)) : 'inclusive';
    const div = document.createElement('div');
    div.className = 'vje-row vje-ded-row';
    div.id = `vje-ded-row-${idx}`;
    div.dataset.vat = '1';
    div.dataset.vatType = vatType;
    div.innerHTML = `
        <button type="button" class="vje-remove" title="Remove" onclick="vje_removeDeductionLine(${idx})">&times;</button>
        <div class="vr-ded-label"><span class="vr-less">Less:</span> <b>VAT withheld</b>
            <span class="vje-vat-types">
                <label class="vje-vat-opt" title="Gross already includes VAT"><input type="radio" name="vje-vat-type-${idx}" value="inclusive"> Inclusive</label>
                <label class="vje-vat-opt" title="VAT is added on top of gross"><input type="radio" name="vje-vat-type-${idx}" value="exclusive"> Exclusive</label>
                <label class="vje-vat-opt" title="No VAT applies to this transaction"><input type="radio" name="vje-vat-type-${idx}" value="none"> Non-VAT / No VAT</label>
            </span>
        </div>
        <input type="hidden" class="vje-ded-type" value="${vr_esc(typeId)}">
        <div class="vje-fg vr-vat-rate"><input type="number" class="vje-ded-rate" min="0" max="100" step="0.01" placeholder="Rate %" aria-label="Withholding VAT rate (%)"></div>
        <div class="vje-fg vr-vat-wamt"><input type="text" class="vje-ded-amount" readonly placeholder="Amount" aria-label="Withholding VAT amount"></div>
        <div class="vr-vat-info">VAT computation (informational, not deducted): statutory ${VJE_VAT_RATE}% &middot;
            VAT <input type="text" class="vje-vat-amt" readonly aria-label="VAT amount"> &middot;
            Tax base <input type="text" class="vje-vat-base" readonly aria-label="Tax base"></div>
        <span class="vje-vat-hint"></span>`;
    div.querySelector('.vje-ded-rate').value = saved ? (d.rate ?? '') : '';
    $vr('vje-vat-list').appendChild(div); // section B's own card, not #vje-ded-list (section C) — see vje_dedRows()
    div.querySelector('.vje-ded-rate').addEventListener('input', () => vje_recalcDeductions());
    div.querySelectorAll('input[type="radio"]').forEach(r => r.addEventListener('change', () => {
        div.dataset.vatType = r.value;
        // Exclusive shows Rate/Amount and defaults the rate to the statutory 12%; leaving Exclusive
        // clears it, since the Rate/Amount inputs are hidden for the other options.
        const rateEl = div.querySelector('.vje-ded-rate');
        if (r.value === 'exclusive') { if (!rateEl.value) rateEl.value = VJE_VAT_RATE; }
        else rateEl.value = '';
        vje_recalcDeductions(); // vje_syncVat() + vje_syncAtcBases(): the ATC rows follow the new base, keeping their split
    }));
    vje_recalcDeductions();
}

/* Refreshes the VAT row's VAT Amount / Tax Base / Withholding VAT from the DV's (fixed) gross. */
function vje_syncVat(row) {
    const gross   = Number(vje_dv?.gross_amount) || 0;
    const vatType = ['inclusive', 'exclusive', 'none'].includes(row.dataset.vatType) ? row.dataset.vatType : 'inclusive';
    const { vat, base } = vje_vatSplit(gross, vatType);
    row.dataset.base = base;
    row.querySelector('.vje-vat-amt').value  = vje_money2(vat);
    row.querySelector('.vje-vat-base').value = vje_money2(base);
    row.querySelectorAll('.vje-vat-opt').forEach(l => {
        const input = l.querySelector('input');
        input.checked = input.value === vatType;
        l.classList.toggle('active', input.checked);
    });
    // Non-VAT: nothing to withhold — the Rate/Amount inputs are locked at blank/zero instead of left
    // editable, since typing a rate here would have nothing real to apply it to.
    const rateEl = row.querySelector('.vje-ded-rate');
    rateEl.disabled = vatType === 'none';
    if (vatType === 'none') rateEl.value = '';
    const rate = vatType === 'none' ? 0 : parseFloat(rateEl.value);
    const wvat = rate > 0 ? vje_pctOf(base, rate) : 0;
    row.querySelector('.vje-ded-amount').value = wvat > 0 ? vje_money2(wvat) : '';
    row.querySelector('.vje-vat-hint').textContent = vatType === 'none'
        ? 'No VAT applies — Tax Base = Gross, nothing withheld'
        : (vatType === 'inclusive' ? `Tax Base = Gross ÷ ${(1 + VJE_VAT_RATE / 100).toFixed(2)}` : 'Tax Base = Gross (VAT is added on top)')
        + (rate > 0 ? ` · Withholding VAT = Tax Base × ${rate}%` : ' · enter a Withholding VAT rate to deduct it');
}

/* A deduction's gross_amount always mirrors this DV's own gross_amount (not separately editable —
   see the RFA Breakdown / summary); its deduction_amount is rate% of that unless the
   preparer types an amount directly (no rate given = flat peso deduction). Same convention as
   app/pages/voucher/form.php's vf_recalcDeductionLine(). */
function vje_recalcDeductionLine(idx) {
    const tr = $vr(`vje-ded-row-${idx}`);
    if (!tr) return;
    if (tr.dataset.vat === '1') { vje_recalcDeductions(); return; } // VAT row: vje_recalcDeductions() -> vje_syncVat() owns its figures
    const gross = tr.dataset.base !== undefined ? Number(tr.dataset.base) : (Number(vje_dv?.gross_amount) || 0); // a legacy VAT line keeps its own Tax Base
    const rate = parseFloat(tr.querySelector('.vje-ded-rate').value);
    if (!isNaN(rate) && rate > 0) {
        tr.querySelector('.vje-ded-amount').value = vje_money2(vje_pctOf(gross, rate));
    }
    vje_recalcDeductions();
}

function vje_collectDeductions() {
    const out = [];
    vje_dedRows().forEach(tr => {
        const typeId = tr.querySelector('.vje-ded-type').value;
        const amount = vje_num(tr.querySelector('.vje-ded-amount').value);
        if (!typeId && amount <= 0) return; // blank trailing row
        out.push({
            deduction_type_id: typeId || null,
            rate             : tr.querySelector('.vje-ded-rate').value === '' ? null : parseFloat(tr.querySelector('.vje-ded-rate').value),
            gross_amount     : tr.dataset.base !== undefined ? Number(tr.dataset.base) : (Number(vje_dv?.gross_amount) || 0),
            deduction_amount : amount,
            account_code     : tr.querySelector('.vje-ded-acct')?.value.trim() || null,
        });
    });
    return out;
}

/* An Exclusive VAT row's amount represents VAT added ON TOP of Gross (the typed Amount is the pre-VAT
   base), not VAT withheld FROM Gross — so it ADDS to Net Amount instead of subtracting, the opposite of
   every other deduction (Inclusive VAT is already folded into Gross, so it subtracts normally). Same
   server-side rule — DisbursementVoucherService::netAmountDeductions(). */
function vje_totalDeductions() {
    let total = 0;
    vje_dedRows().forEach(tr => {
        const amt = vje_num(tr.querySelector('.vje-ded-amount').value);
        total += (tr.dataset.vat === '1' && tr.dataset.vatType === 'exclusive') ? -amt : amt;
    });
    return total;
}

function vje_recalcDeductions() {
    const vatRow = vje_vatRow();
    if (vatRow) vje_syncVat(vatRow); // VAT / Tax Base / Withholding VAT first — the totals below read the Withholding VAT amount
    const badge = $vr('vje-badge-net-ded');
    if (badge) badge.textContent = vr_peso(vje_liveGrossLessDeductions());
    vje_syncAtcBases(); // the base the ATC rows split (Gross ÷ 1.12) may just have moved — before the entries are built from them
    vje_refreshSummary();
    vje_syncAutoLines();
}

/* ── Withholding Tax Classification (ATC) ────────────────────── */
function vje_addAtcLine(a = null) {
    const idx = ++vje_atcSeq;
    const div = document.createElement('div');
    div.className = 'vje-row vje-atc-row';
    div.id = `vje-atc-row-${idx}`;
    div.innerHTML = `
        <button type="button" class="vje-remove" title="Remove" onclick="vje_removeAtcLine(${idx})">&times;</button>
        <div class="vr-ded-label">ATC (Withholding Tax)</div>
        <div class="vje-fg vje-atc-codefg"><label>ATC Code — Description</label><input type="text" class="vje-atc-code" placeholder="Search ATC code…"><span class="vr-acct-hint"></span></div>
        <div class="vje-grid3">
            <div class="vje-fg"><label>Rate (%)</label><input type="number" class="vje-atc-rate" min="0" max="100" step="0.01" placeholder="0.00"></div>
            <div class="vje-fg"><label>Tax Base (₱)</label><input type="text" inputmode="decimal" class="vje-atc-base" placeholder="0.00"></div>
            <div class="vje-fg"><label>Withholding Tax (₱)</label><input type="text" class="vje-atc-wh" readonly value="₱ 0.00"></div>
        </div>
        <div class="vje-fg" style="display:none;"><label>Chargeability</label>
            <select class="vje-atc-rc">
                <option value="">— None —</option>
                ${VJE_RC.map(r => `<option value="${vr_esc(r.rc_id)}">${vr_esc(r.rc_id)} — ${vr_esc(r.rc_name)}</option>`).join('')}
            </select>
        </div>`;
    div.querySelector('.vje-atc-code').value = a?.atc_code ?? '';
    div.querySelector('.vje-atc-rate').value = a?.rate ?? '';
    // Tax Base is server-authoritative (always Gross ÷ 1.12 — vje_applyAtcLock(), called below via
    // vje_recalcAtcLine() -> vje_recalcAtc()); a saved row's own tax_base is the same value anyway.
    div.querySelector('.vje-atc-base').value = a ? vje_money2(Number(a.tax_base) || 0) : '';
    vje_bindMoney(div.querySelector('.vje-atc-base'));
    div.querySelector('.vje-atc-rc').value   = a?.chargeability ?? '';
    div.querySelector('.vje-atc-code').addEventListener('change', () => vje_onAtcCodeSelect(idx));
    div.querySelector('.vje-atc-rate').addEventListener('input', () => vje_recalcAtcLine(idx));
    $vr('vje-ded-list').appendChild(div);
    vje_atcAcctHint(div);
    vje_applyAtcLock(); // the new row's Tax Base is server-authoritative (Gross ÷ 1.12) same as every other ATC row
    // Bound after the row is attached to the DOM — nhaSearchableSelect reads the input's live
    // parentElement to anchor the dropdown, which is unreliable on a still-detached node.
    nhaSearchableSelect(div.querySelector('.vje-atc-code'), VJE_ATC.map(c => ({ value: c.atc_code, label: c.description })));
    vje_recalcAtcLine(idx);
}

function vje_removeAtcLine(idx) {
    $vr(`vje-atc-row-${idx}`)?.remove();
    vje_recalcAtc();
    vje_syncAutoLines();
}

/**
 * Picking an ATC code prefills the rest of its row — same convention as app/pages/voucher/form.php's
 * vf_onAtcCodeSelect(): Rate(%) always follows the code's own BIR default (fims.atc_codes.tax_rate,
 * overwriting whatever was there). Tax Base isn't filled here at all — vje_applyAtcLock() always sets
 * it to the VAT-exclusive base. Chargeability defaults — if not already set — to the first RFA this DV
 * cites (fims.budget_allocation.requesting_rc_id), since that's who the withholding is normally charged
 * against.
 */
function vje_onAtcCodeSelect(idx) {
    const tr = $vr(`vje-atc-row-${idx}`);
    if (!tr) return;
    const code   = tr.querySelector('.vje-atc-code').value;
    const atcDef = VJE_ATC.find(c => c.atc_code === code);
    const rateEl = tr.querySelector('.vje-atc-rate');
    const rcEl   = tr.querySelector('.vje-atc-rc');

    vje_atcAcctHint(tr);
    if (atcDef && isFinite(Number(atcDef.tax_rate))) rateEl.value = Number(atcDef.tax_rate).toFixed(2);

    if (!rcEl.value) {
        const primaryRc = vje_dv?.rfas?.[0]?.requesting_rc_id;
        if (primaryRc) rcEl.value = primaryRc;
    }

    vje_recalcAtcLine(idx);
}

/* rate% of an amount, rounded to the centavo exactly like the server's round($base * $rate / 100, 2) — same helper as
   form.php's vf_pctOf(). Math.round(base * rate) / 100 is a centavo off on exact half-centavo products (~0.1% of the time),
   and here that also shifts the auto-built Cr lines, whose total must equal the Dr side exactly for the entry to save. */
function vje_pctOf(base, rate) {
    const cents = Math.round((Number(base) || 0) * 100), hundredths = Math.round((Number(rate) || 0) * 100);
    return Math.floor((cents * hundredths + 5000) / 10000) / 100;
}

/* Withholding Tax cell of one ATC row = Tax Base x Rate%, centavo-exact (vje_pctOf()). */
function vje_refreshAtcWh(tr) {
    const rate = parseFloat(tr.querySelector('.vje-atc-rate').value) || 0;
    const base = vje_num(tr.querySelector('.vje-atc-base').value);
    tr.querySelector('.vje-atc-wh').value = vr_peso(vje_pctOf(base, rate));
}

function vje_recalcAtcLine(idx) {
    const tr = $vr(`vje-atc-row-${idx}`);
    if (!tr) return;
    vje_refreshAtcWh(tr);
    vje_recalcAtc();
    vje_syncAutoLines();
}

/* ── What every ATC row withholds on — same rule as form.php's vf_fullBase() / vf_applyAtcLock() ──
   BIR EWT convention: gross_amount is VAT-inclusive, so withholding tax is always computed on Gross ÷ 1.12
   (same rule server-side — DisbursementVoucherService::vatExclusiveBase()/prepareAtcLines()). Each ATC line
   is a DIFFERENT tax (e.g. Final Withholding VAT (WV010) + an EWT code) on that SAME base — not a shared
   pool split between them, so every row gets the full base, not a fraction of it. */
function vje_fullBase() {
    // The VAT row's own Tax Base (vje_syncVat()'s dataset.base) already applies the right formula for
    // whichever treatment is selected — Gross ÷ 1.12 for Inclusive, Gross unchanged for Exclusive (VAT
    // is added on top there, not backed out). Falls back to the Inclusive default when there's no VAT
    // row at all.
    const vatRow = vje_vatRow();
    if (vatRow) return Number(vatRow.dataset.base) || 0;
    return Math.round(((Number(vje_dv?.gross_amount) || 0) / 1.12) * 100) / 100;
}

/* Every ATC row's Tax Base is server-authoritative (always Gross ÷ 1.12 — prepareAtcLines() silently
   overwrites whatever was typed the exact same way), so it's locked here too; otherwise Accounting would
   see a preview that doesn't match what actually gets saved. */
function vje_applyAtcLock() {
    const full = vje_fullBase();
    vje_atcRows().forEach(tr => {
        const baseEl = tr.querySelector('.vje-atc-base');
        baseEl.value = vje_money2(full);
        baseEl.readOnly = true;
        baseEl.title = 'Server-computed: Gross ÷ 1.12 (VAT-inclusive) — not editable.';
        vje_refreshAtcWh(tr);
    });
}

function vje_syncAtcBases() {
    vje_applyAtcLock();
}

function vje_collectAtcLines() {
    const lines = [];
    vje_atcRows().forEach(tr => {
        const atc_code = tr.querySelector('.vje-atc-code').value;
        const rate     = parseFloat(tr.querySelector('.vje-atc-rate').value) || 0;
        const tax_base = vje_num(tr.querySelector('.vje-atc-base').value);
        if (!atc_code && tax_base <= 0) return; // blank trailing row
        // Chargeability isn't asked for any more — the system takes it from the first RFA this DV cites.
        lines.push({ atc_code, rate, tax_base, chargeability: tr.querySelector('.vje-atc-rc').value || vje_dv?.rfas?.[0]?.requesting_rc_id || null });
    });
    return lines;
}

function vje_recalcAtc() {
    vje_applyAtcLock(); // a row just got added/removed — Tax Base is the same for all of them either way
    vje_refreshSummary();
}

/* Section B's Gross / Less: Total Deductions / Less: Withholding Tax / Net Amount Payable table (and the Net Amount banner at
   the top) are drawn once from the saved voucher by vr_render(). While Accounting is editing the Deduction / VAT / ATC rows
   they follow those rows live instead, the way form.php's vf_recalc() does — the server stores the same figures on save:
   net = gross - deductions - withholding. */
function vje_refreshSummary() {
    if (!$vr('vr-sum-net') || !vje_dv) return;
    const gross = Number(vje_dv.gross_amount) || 0;
    const ded   = Math.round(vje_totalDeductions() * 100) / 100;
    const wh    = vje_collectAtcLines().reduce((s, l) => s + Math.round(vje_pctOf(l.tax_base, l.rate) * 100), 0) / 100;
    const net   = Math.max(0, Math.round((gross - ded - wh) * 100) / 100);
    $vr('vr-sum-ded').textContent = vr_peso(ded);
    $vr('vr-sum-wh').textContent  = vr_peso(wh);
    $vr('vr-sum-net').textContent = vr_peso(net);
    const netVis = $vr('vr-sum-net-vis'); if (netVis) netVis.textContent = vr_peso(net);
    const top = $vr('vr-top-net');
    if (top) top.textContent = vr_peso(net);
}

/* ── Accounting Entries (DV) ──────────────────────────────────── */

/**
 * Upserts the auto-derived lines (Dr expense for the full gross, Cr each Deduction/ATC row that
 * carries a mapped UACS account code, Cr Accounts Payable for whatever's left) into the grid,
 * tracked via each row's data-auto-source so repeat syncs update in place instead of duplicating.
 * Always runs, on every Deduction/ATC/Account Code change, including after a Journal Entry has
 * already been saved once — a line the preparer added manually (no data-auto-source) is never
 * touched; see vje_init()'s matching logic for how a RELOADED saved line gets re-tagged so this
 * doesn't duplicate it.
 */
/* ── Accounting Entries grid: flat, one row per journal entry line — same convention as
   app/pages/voucher/form.php's own Accounting Entries table (vf_addJevLine). ── */

function vje_addNewLine() {
    vje_addLine();
}

function vje_addLine(d = null) {
    const lineId = ++vje_seq;
    const tr = document.createElement('tr');
    tr.id = `vje-row-${lineId}`;
    tr.className = 'vje-line';
    tr.dataset.lineId = lineId;
    tr.innerHTML = `
        <td><div class="vje-acct-wrap"><input type="text" class="vje-acct-code" placeholder="Search GL account code (UACS)…"><span class="vje-acct-title"><span></span></span></div></td>
        <td><input type="text" class="vje-line-desc" placeholder="Particular"></td>
        <td><input type="text" inputmode="decimal" class="vje-debit" placeholder="0.00"></td>
        <td><input type="text" inputmode="decimal" class="vje-credit" placeholder="0.00"></td>
        <td><button type="button" class="vje-remove" title="Remove line" onclick="vje_removeLine(${lineId})">&times;</button></td>`;
    const acctInput = tr.querySelector('.vje-acct-code');
    const descInput = tr.querySelector('.vje-line-desc');
    const debitInput = tr.querySelector('.vje-debit');
    const creditInput = tr.querySelector('.vje-credit');
    vje_setLineAccount(tr, d?.account_code ?? '');
    descInput.value = d?.description ?? '';
    debitInput.value = Number(d?.debit) > 0 ? vje_money2(d.debit) : '';
    creditInput.value = Number(d?.credit) > 0 ? vje_money2(d.credit) : '';
    vje_bindMoney(debitInput);  // before the vje_recalc listeners below, so they read the comma-formatted value
    vje_bindMoney(creditInput);
    nhaSearchableSelect(acctInput, VJE_COA.map(a => ({ value: a.account_code, label: a.account_title })), () => vje_renderAcctTitle(tr));
    acctInput.addEventListener('input', () => vje_renderAcctTitle(tr));
    vje_renderAcctTitle(tr);
    debitInput.addEventListener('input', vje_recalc);
    creditInput.addEventListener('input', vje_recalc);
    $vr('vje-lines-tbody').appendChild(tr);
    vje_recalc();
    return lineId;
}

function vje_removeLine(lineId) {
    const tr = $vr(`vje-row-${lineId}`);
    if (tr) {
        tr.remove();
        vje_recalc();
    }
}

/* ── Accounts Payable: the GL on the line, the vendor's SL under it ─────────────────────────────────────────────────────
   The line's account box shows the GL (2-01-01-010 Accounts Payable); the sub-ledger assigned to the vendor / contractor
   (vendors.sl_code, e.g. 2-01-01-010-01-01 SUB SL 1.1) is shown read-only underneath. What is SAVED is still the SL's own
   account code (tr.dataset.slCode — vje_collectLines() sends it instead of the GL), so posting and the grouped view are unchanged.
   Without an SL assigned to the vendor the line is just the GL. The SL is changed on the vendor, not here. */
const VJE_AP_ROOT = '2-01-01-010';
function vje_apDefaultCode() { return vje_dv?.vendor_ap_account_code || VJE_AP_ROOT; }
function vje_isApSl(code) { return String(code || '').startsWith(VJE_AP_ROOT + '-'); }

/* A DV with a PO / Contract (typed on the DV, or carried by any of its RFAs) pays a liability already booked when the PO's delivery
   / the contract's accomplishment was accepted (IAR / Infra IAR pro-forma: Dr the expense or asset, Cr "Accounts Payable 1"). So its
   debit is that payable — GL 2-01-01-010, SL 2-01-01-010-01 Accounts Payable 1 — not the RFA's expense account again. */
const VJE_AP1_SL = '2-01-01-010-01';
function vje_hasPoContract(dv) {
    return !!(String(dv?.po_number || '').trim() || (dv?.rfas ?? []).some(r => String(r.po_number || '').trim()));
}

/** Sets a line's account: an Accounts Payable sub-ledger code goes into slCode (the box shows its GL), anything else goes in the box. */
function vje_setLineAccount(tr, code) {
    const input = tr.querySelector('.vje-acct-code');
    code = String(code || '').trim();
    if (vje_isApSl(code)) { tr.dataset.slCode = code; input.value = VJE_AP_ROOT; }
    else { delete tr.dataset.slCode; input.value = code; }
}
/** The account code this line posts to: its SL when it has one, else what is in the box. */
function vje_lineAccountCode(tr) {
    return (tr.dataset.slCode || tr.querySelector('.vje-acct-code').value).trim();
}

function vje_renderSlLine(tr) {
    const input = tr.querySelector('.vje-acct-code');
    // the box was edited to a different account: the SL no longer applies
    if (tr.dataset.slCode && input.value.trim() !== VJE_AP_ROOT) delete tr.dataset.slCode;
    let el = tr.querySelector('.vje-sl-line');
    const sl = tr.dataset.slCode;
    if (!sl) { el?.remove(); return; }
    const cell = tr.querySelector('.vje-acct-wrap')?.parentNode;
    if (!cell) return;
    if (!el) { el = document.createElement('div'); el.className = 'vje-sl-line'; cell.appendChild(el); }
    const t = ((VJE_COA || []).find(a => a.account_code === sl) || {}).account_title || '';
    el.innerHTML = `<span>SL</span> ${vr_esc(sl)}${t ? ` <em>— ${vr_esc(t)}</em>` : ''}`;
    el.title = 'Sub-ledger assigned to the vendor / contractor';
}

/** The picked account's title, inside the Account Code field right after the code — "1-04-01-010 - Due to BIR". The input still holds
    only the code (the save and every calculation read it as the code); the title is a click-through overlay whose left edge is the
    end of the typed text, measured with the input's own font. */
function vje_renderAcctTitle(tr) {
    const input = tr.querySelector('.vje-acct-code');
    const box   = tr.querySelector('.vje-acct-title');
    if (!input || !box) return;
    const code = input.value.trim();
    const acct = code ? (VJE_COA || []).find(a => a.account_code === code) : null;
    vje_renderSlLine(tr);
    if (!acct?.account_title) { box.style.display = 'none'; return; }
    const cs = getComputedStyle(input);
    if (!vje_renderAcctTitle.ctx) vje_renderAcctTitle.ctx = document.createElement('canvas').getContext('2d');
    const ctx = vje_renderAcctTitle.ctx;
    ctx.font = `${cs.fontStyle} ${cs.fontWeight} ${cs.fontSize} ${cs.fontFamily}`;
    const start = (parseFloat(cs.paddingLeft) || 0) + (parseFloat(cs.borderLeftWidth) || 0) + ctx.measureText(input.value).width;
    box.style.left = (start + 5) + 'px';
    box.firstElementChild.textContent = '- ' + acct.account_title;
    box.title = code + ' - ' + acct.account_title;
    box.style.display = 'flex';
}

let vr_remitOpen = new Set();   // the taxes (EWT / VAT / PENALTY_TAX) whose rows are open in the Amount to Remit table
let vr_remitD    = null;        // the remittance that table shows — drawn again when a tax is opened or closed

/**
 * The monthly Remittance DV from the Remittance List (dv.dv_remit): the body of its section B, "Amount to Remit" — the same table as the Create DV form's
 * "B. Amount to Remit" on the Remittance List page: a row per tax (Tax Type · Amount); click a tax and its rows open underneath (Tax Code · Nature of Payment ·
 * Rate · Amount, every vendor added together) ending with that tax's total, and the total to remit last. '' for any other DV.
 */
function vr_remitScheduleHtml(dv) {
    const d = dv.dv_remit;
    if (!d) return '';
    vr_remitD = d;
    vr_remitOpen.clear();   // drawn afresh; a click on a tax only draws the table inside again (vr_toggleRemitTax())
    return `<div class="vr-card vr-rs"><div id="vr-remit-table">${vr_remitTableHtml(d)}</div></div>`;
}

/* A remittance DV's particulars, as typed: one line per tax. A DV saved before the fix in DisbursementVoucherService (a newline was stored as the two characters
   backslash + n) still has those two characters in place of its line breaks — the text is generated, so turning them back is safe. */
function vr_remitParticulars(text) {
    return String(text ?? '').replace(/\\n/g, '\n');
}

function vr_remitTableHtml(d) {
    const rate = r => r === null || r === undefined || r === '' ? '—' : Number(r) + '%';
    const rows = (d.tax_rows || []).map(t => {
        const key = vr_esc(t.type_key), open = vr_remitOpen.has(t.type_key), n = (t.rows || []).length;
        const head = `<tr class="vr-rs-tax" data-tax="${key}" tabindex="0" role="button" aria-expanded="${open}" title="${open ? 'Hide' : 'Show'} the ${n} row${n === 1 ? '' : 's'} of ${vr_esc(t.label)}"
            onclick="vr_toggleRemitTax('${key}')" onkeydown="if((event.key==='Enter'||event.key===' ')&amp;&amp;event.target===this){event.preventDefault();vr_toggleRemitTax('${key}',true)}">
            <td class="nm"><span class="vr-rs-chev${open ? ' open' : ''}" aria-hidden="true">&#9656;</span>${vr_esc(t.label)}</td><td class="r">${vr_peso(t.amount)}</td></tr>`;
        if (!open) return head;
        return head + `<tr class="vr-rs-open"><td colspan="2"><table class="vr-rs-tbl vr-rs-sub"><colgroup><col style="width:110px"><col><col style="width:70px"><col style="width:150px"></colgroup><thead><tr><th>Tax Code</th><th>Nature of Payment</th><th class="r">Rate</th><th class="r">Amount</th></tr></thead><tbody>${(t.rows || []).map(r =>
            `<tr><td class="m">${r.atc_code ? vr_esc(r.atc_code) : '—'}</td><td>${vr_esc(r.nature)}</td><td class="r">${rate(r.rate)}</td><td class="r">${vr_peso(r.amount)}</td></tr>`).join('')}
            <tr class="tot"><td colspan="3" class="nm">Total ${vr_esc(t.label)}</td><td class="r">${vr_peso(t.amount)}</td></tr></tbody></table></td></tr>`;
    }).join('');
    return `<div style="overflow-x:auto;"><table class="vr-rs-tbl vr-rs-amt"><thead><tr><th>Tax Type</th><th class="r">Amount</th></tr></thead>
        <tbody>${rows}</tbody>
        <tfoot><tr class="grand"><td>Total to remit<small> — ${vr_esc(d.type_name)}, ${vr_esc(d.period_label)}</small></td><td class="r">${vr_peso(d.gross_amount)}</td></tr></tfoot></table></div>`;
}

/* Open / close a tax's rows. From the keyboard the row has just been drawn again, so it gets the focus back. */
function vr_toggleRemitTax(key, refocus) {
    const box = $vr('vr-remit-table');
    if (!vr_remitD || !box) return;
    if (vr_remitOpen.has(key)) vr_remitOpen.delete(key); else vr_remitOpen.add(key);
    box.innerHTML = vr_remitTableHtml(vr_remitD);
    if (refocus) box.querySelector(`tr.vr-rs-tax[data-tax="${key}"]`)?.focus();
}

/** Keeps the Accounting Entries grid in sync with the DV's own numbers: Dr the claimant/expense
    line for the full gross, Cr each Deduction/ATC row that carries a mapped UACS account code, Cr
    Accounts Payable for whatever's left. Tracked via each row's data-auto-source so repeat syncs
    update it in place instead of duplicating it; a line the preparer added by hand (no
    data-auto-source) is never touched. */
function vje_syncAutoLines() {
    // A payroll DV's / remittance DV's entries are built by their own module (Dr each earnings account,
    // Cr each payroll item's payable, Cr Due to Officers and Employees net — PayrollManagementService::dvData();
    // Dr the agency's payables + government share, Cr Accounts Payable — DeductionRemittanceService::dvData())
    // and arrive balanced. The vendor-DV auto lines below (Dr Account Code for the gross, Cr each deduction
    // type, Cr AP) would take over / double those lines, so they are left exactly as saved.
    // A Remittance DV from the Remittance List (dv_remit: Dr Due to BIR / VAT Payable, Cr Accounts Payable) is the same.
    // So is an Admin Fee DV (admin_fee): its saved entry (AdminFeeService::entryFor() — Dr the billing's account / Cr AP – NHA Corporate
    // Fund SL) is already complete; re-adding "Cr AP for the rest" would double the credit.
    if (vje_dv?.payroll || vje_dv?.remittance || vje_dv?.dv_remit || vje_dv?.admin_fee) {
        $vr('vje-lines-tbody').querySelectorAll('tr.vje-line[data-auto-source]').forEach(tr => { delete tr.dataset.autoSource; });
        vje_recalc();
        return;
    }
    const gross = Number(vje_dv?.gross_amount) || 0;

    // PO / Contract: Dr Accounts Payable 1 (see VJE_AP1_SL), else the DV's own Account Code.
    const drCode = vje_hasPoContract(vje_dv) ? VJE_AP1_SL : (vje_dv?.account_code || '');
    vje_upsertAutoLine('dr', { account_code: drCode, debit: gross, credit: 0, description: vje_dv?.claimant_name || '' });

    // Reads the LIVE Deduction grid (vje_vatEditor()/vje_taxesEditor()), not a static vje_dv.deductions snapshot —
    // Accounting can now add/change/remove rows here, see vje_addDeductionLine()'s doc comment.
    const dedIds = new Set();
    let dedCreditTotal = 0;
    let vatExclusiveDebit = 0;
    vje_dedRows().forEach(tr => {
        const idx      = tr.id.replace('vje-ded-row-', '');
        const typeId   = tr.querySelector('.vje-ded-type').value;
        const amount   = vje_num(tr.querySelector('.vje-ded-amount').value);
        const type     = VJE_DED.find(t => String(t.deduction_type_id) === typeId);
        const acctCode = type?.account_code || tr.querySelector('.vje-ded-acct')?.value.trim() || '';
        if (!typeId || !acctCode || amount <= 0) return;
        dedIds.add(idx);
        // An Exclusive VAT line is VAT added ON TOP of Gross (not withheld from it — see vje_totalDeductions()),
        // so it's a DEBIT here (increases what's owed, balanced by a bigger AP credit below), the opposite of
        // every other deduction/Inclusive VAT, which credits the type's own payable account.
        if (tr.dataset.vat === '1' && tr.dataset.vatType === 'exclusive') {
            vatExclusiveDebit += amount;
            vje_upsertAutoLine(`ded:${idx}`, { account_code: acctCode, debit: amount, credit: 0, description: type.name });
        } else {
            dedCreditTotal += amount;
            vje_upsertAutoLine(`ded:${idx}`, { account_code: acctCode, debit: 0, credit: amount, description: type.name });
        }
    });
    vje_pruneAutoLines('ded:', id => dedIds.has(id));

    const atcIds = new Set();
    let atcCreditTotal = 0;
    vje_atcRows().forEach(tr => {
        const idx  = tr.id.replace('vje-atc-row-', '');
        const code = tr.querySelector('.vje-atc-code').value;
        const rate = parseFloat(tr.querySelector('.vje-atc-rate').value) || 0;
        const base = vje_num(tr.querySelector('.vje-atc-base').value);
        const atcDef = VJE_ATC.find(c => c.atc_code === code);
        if (!code || !atcDef?.account_code || base <= 0 || rate <= 0) return;
        const credit = vje_pctOf(base, rate);
        atcIds.add(idx);
        atcCreditTotal += credit;
        vje_upsertAutoLine(`atc:${idx}`, { account_code: atcDef.account_code, debit: 0, credit, description: `${rate}% ${atcDef.description}` });
    });
    vje_pruneAutoLines('atc:', id => atcIds.has(id));

    // Credits the vendor's own Accounts Payable sub-ledger account (fims.vendors.coa_account_id,
    // e.g. "2-01-01-010-01") when the claimant is a registered vendor with one set up, so the
    // payable actually lands in that vendor's subsidiary ledger instead of just the bare AP
    // control account — see DisbursementVoucherService::fetchById()'s vendor_ap_account_code.
    // The vendor's own SL (vendors.sl_code) when it has one — shown under the GL, see vje_setLineAccount() — else the GL itself.
    const apAccountCode = vje_apDefaultCode();
    const apRemainder = Math.round((gross + vatExclusiveDebit - dedCreditTotal - atcCreditTotal) * 100) / 100;
    if (apRemainder > 0.004) {
        vje_upsertAutoLine('ap', { account_code: apAccountCode, debit: 0, credit: apRemainder, description: 'Net Amount Payable' });
    } else {
        $vr('vje-lines-tbody').querySelector('tr.vje-line[data-auto-source="ap"]')?.remove();
    }

    vje_recalc();
}

function vje_upsertAutoLine(sourceKey, d) {
    let tr = $vr('vje-lines-tbody').querySelector(`tr.vje-line[data-auto-source="${sourceKey}"]`);
    if (!tr) {
        const lineId = vje_addLine(d);
        tr = $vr(`vje-row-${lineId}`);
        tr.dataset.autoSource = sourceKey;
        return;
    }
    vje_setLineAccount(tr, d.account_code || '');
    tr.querySelector('.vje-line-desc').value = d.description || '';
    tr.querySelector('.vje-debit').value  = d.debit  > 0 ? vje_money2(d.debit)  : '';
    tr.querySelector('.vje-credit').value = d.credit > 0 ? vje_money2(d.credit) : '';
}

/** Removes auto-tracked lines whose source (a Deduction or live ATC row) no longer applies. */
function vje_pruneAutoLines(prefix, keepFn) {
    $vr('vje-lines-tbody').querySelectorAll(`tr.vje-line[data-auto-source^="${prefix}"]`).forEach(tr => {
        if (keepFn(tr.dataset.autoSource.slice(prefix.length))) return;
        tr.remove();
    });
}

function vje_collectLines() {
    const lines = [];
    $vr('vje-lines-tbody').querySelectorAll('tr.vje-line').forEach(tr => {
        const account_code = vje_lineAccountCode(tr);
        const debit        = vje_num(tr.querySelector('.vje-debit').value);
        const credit       = vje_num(tr.querySelector('.vje-credit').value);
        const description  = tr.querySelector('.vje-line-desc').value.trim();
        if (!account_code && debit <= 0 && credit <= 0 && !description) return; // blank trailing line
        lines.push({ account_code, debit, credit, description: description || null });
    });
    return lines;
}

function vje_updateAcctgEntryPanels(dv) {
    const vendor = dv?.vendor_name || '—';
    const amount = Number(dv?.gross_amount) || 0;
    const acctCode = dv?.account_code || '—';

    const vendorEl = $vr('vje-acc-vendor-name');
    if (vendorEl) vendorEl.textContent = vendor;

    const amountEl = $vr('vje-acc-amount');
    if (amountEl) amountEl.textContent = vr_peso(amount);

    const acctEl = $vr('vje-acc-account-code');
    if (acctEl) acctEl.textContent = acctCode;

    // Populate RFA list
    const rfaList = $vr('vje-rfa-list');
    if (rfaList) {
        const rfarefs = VJE_RFA || [];
        rfaList.innerHTML = '';
        rfarefs.forEach(r => {
            const div = document.createElement('div');
            div.style.cssText = 'padding:8px;border-radius:6px;background:var(--afims-surface-subtle,#F4F7FA);cursor:pointer;';
            div.onclick = () => vje_selectRfa(r.allocation_number);
            div.innerHTML = `
                <div style="font-weight:600;color:var(--afims-text,#1e293b);">${r.allocation_number}</div>
                <div style="font-size:var(--fs-sm);color:var(--afims-text-muted,#62657E);margin-top:2px;">${r.request_referrence_no || ''}</div>
            `;
            rfaList.appendChild(div);
        });
    }
}

function vje_selectRfa(rfaNumber) {
    const tr = $vr('vje-lines-tbody').querySelector('tr.vje-line:last-child');
    if (tr) {
        tr.querySelector('.vje-line-rfa').value = rfaNumber;
        vje_recalc();
    }
}

function vje_recalc() {
    $vr('vje-lines-tbody').querySelectorAll('tr.vje-line').forEach(vje_renderAcctTitle); // codes can be filled in programmatically (auto lines) — keep each row's title in step
    const lines = vje_collectLines();
    const totalDebit  = lines.reduce((s, l) => s + l.debit, 0);
    const totalCredit = lines.reduce((s, l) => s + l.credit, 0);
    $vr('vje-total-debit').textContent  = vr_peso(totalDebit);
    $vr('vje-total-credit').textContent = vr_peso(totalCredit);
    const balanced = lines.length >= 2 && totalDebit > 0 && Math.abs(totalDebit - totalCredit) < 0.005;
    const msg = $vr('vje-balance-msg');
    msg.textContent = balanced ? '' : 'Not balanced — debits must equal credits'; // nothing to say when it balances
    msg.style.color = balanced ? 'var(--afims-success, #16A34A)' : 'var(--afims-danger, #DC3545)';
    // the entries being typed go to the preview / Print too (Accounting's part prints them; saved ones come from dv.jev) — redrawn after a short pause
    if (vr_dv && VR_SHOW_ACCT) {
        const key = JSON.stringify(lines.map(l => [l.account_code, l.debit, l.credit]));
        if (vr_dv._jevKey !== key) { vr_dv._jevKey = key; vr_dv.jev_live = lines; vr_rcRefresh(true); }
    }
    return balanced;
}

// Saves the Deductions / ATC / Accounting Entries grids. There's no separate "Save Journal Entry"
// button anymore — vr_changeStatus() calls this automatically right before forwarding the voucher
// to the Division Manager, and only forwards if it returns true. Resolves false (after alerting)
// on a validation/server error; doesn't reload the modal — the status change that follows does.
async function vje_save() {
    const lines = vje_collectLines();
    const atc_lines = vje_collectAtcLines();
    const deductions = vje_collectDeductions();
    const book_id = $vr('vje-book')?.value || null;
    const jev_classification = 'REGULAR';

    const errBook = $vr('vje-err-book');
    if (lines.length && !book_id) {
        if (errBook) errBook.style.display = 'block';
        alert('Book is required once Accounting Entries lines are filled in.');
        return false;
    }
    if (errBook) errBook.style.display = 'none';

    const missingAcct = deductions.find(d => {
        const type = VJE_DED.find(t => String(t.deduction_type_id) === String(d.deduction_type_id));
        return !!d.deduction_type_id && !type?.account_code && !d.account_code;
    });
    if (missingAcct) {
        const type = VJE_DED.find(t => String(t.deduction_type_id) === String(missingAcct.deduction_type_id));
        alert(`"${type?.name || 'This deduction'}" has no default posting account — pick one before saving.`);
        return false;
    }

    // Every ATC row withholds on the full VAT-exclusive Tax Base (Gross ÷ 1.12), locked by vje_applyAtcLock() —
    // the only way it's still 0 is Gross itself being 0.
    const emptyAtc = atc_lines.findIndex(l => l.atc_code && l.tax_base <= 0);
    if (emptyAtc >= 0) {
        alert(`ATC row ${emptyAtc + 1} (${atc_lines[emptyAtc].atc_code}) has no Tax Base — the Amount must be greater than zero first.`);
        return false;
    }

    window.PagePreloader?.show();
    try {
        const res  = await vr_authFetch(`${VR_API}/voucher/${vr_id}/journal-entry`, {
            method  : 'POST',
            headers : { 'Content-Type': 'application/json' },
            body    : JSON.stringify({ atc_lines, lines, deductions, book_id, jev_classification }),
        });
        const json = await res.json();
        if (!json.success) {
            alert((json.errors?.length ? json.errors.join('\n') : null) || json.message || 'Failed to save Journal Entry.');
            return false;
        }
        return true;
    } catch (e) {
        alert('Could not save: ' + e.message);
        return false;
    } finally {
        window.PagePreloader?.hide();
    }
}

async function vr_changeStatus(status) {
    // A Return needs a reason, so it goes through the remarks modal (vrr_) — which calls vr_postStatus() itself on Return.
    if (status === 'REJECTED') { vrr_open(); return; }
    if (!vr_rcRequire()) return;   // the viewer's own certification card must be filled in before it moves on
    if (!confirm(`Change this disbursement voucher to ${status}?`)) return;

    // Accounting's Journal Entry grids are saved as part of forwarding — no separate Save step.
    if (status === 'FOR_DIVISION_MANAGER' && vr_dv && vje_visible(vr_dv)) {
        if (!(await vje_save())) return;
    }

    try {
        await vr_postStatus(status, null);
    } catch (e) {
        alert(e.message);
    }
}

// POSTs a status change, then reloads the list (toast) and this modal. Resolves once the voucher is reloaded; throws the
// server's message when it refuses, for the caller to show (alert for the plain steps, inside the modal for a Return).
async function vr_postStatus(status, notes) {
    window.PagePreloader?.show();
    try {
        const res  = await vr_authFetch(`${VR_API}/voucher/${vr_id}/status`, {
            method  : 'POST',
            headers : { 'Content-Type': 'application/json' },
            body    : JSON.stringify({ status, notes, signers: vr_rcSigners() }),
        });
        const json = await res.json();
        if (!json.success) throw new Error(json.message || 'Failed to change status.');
        window.vf_onSaved?.(null, json.message); // reuses the list page's toast + reload hook
        await vr_open(vr_id);
    } finally {
        window.PagePreloader?.hide();
    }
}

// "Edit & Resubmit" on a Returned voucher: hand over to the entry form (voucher/form.php, loaded by the same page). This view is closed first — it sits above
// the form in the stacking order — and the form's own save reloads the list through window.vf_onSaved.
function vr_editReturned() {
    if (typeof vf_open !== 'function') { alert('The edit form is not available on this page.'); return; }
    const id = vr_id;
    vr_close();
    vf_open(id);
}

/* ── Return (back to the originator) ─────────────────────────────
   The voucher goes to REJECTED (shown as "Returned") with the reason; the originating office edits it and re-submits, which
   restarts the review from FMD. The server (DisbursementVoucherService::changeStatus()) is the real gate — who may return,
   and that a reason is given — this just collects the reason and shows whatever it answers inside the modal, so nothing typed is lost. */
function vrr_open() {
    if (!vr_dv) return;
    $vr('vrr-msg').textContent = `Return voucher ${vr_dv.dv_no} to the originating office? They will correct it and re-submit it, so the review starts again from the beginning.`;
    $vr('vrr-remarks').value = '';
    $vr('vrr-error').style.display = 'none';
    $vr('vrr-proceed').disabled = false;
    $vr('vrr-overlay').classList.add('open');
    setTimeout(() => $vr('vrr-remarks').focus(), 50);
}

function vrr_close() {
    $vr('vrr-overlay').classList.remove('open');
}

function vrr_showError(msg) {
    $vr('vrr-error-msg').textContent = msg;
    $vr('vrr-error').style.display = 'flex';
}

async function vrr_proceed() {
    const reason = $vr('vrr-remarks').value.trim();
    if (!reason) {
        vrr_showError('A reason is required when returning a disbursement voucher.');
        $vr('vrr-remarks').focus();
        return;
    }
    $vr('vrr-error').style.display = 'none';
    $vr('vrr-proceed').disabled = true;
    try {
        await vr_postStatus('REJECTED', reason);
        vrr_close();
    } catch (e) {
        vrr_showError(e.message);
        $vr('vrr-proceed').disabled = false;
    }
}

// Accounting prepares the payment Journal Entry for a released DV (Dr A/P / Cr Cash from its check).
// Server re-checks RC-012/sysadmin — see DisbursementVoucherService::preparePaymentJev().
async function vr_preparePaymentJev(dvId) {
    if (!confirm('Prepare the payment Journal Entry for this voucher? It will enter the Accounting review chain: Section Chief → Division Manager → Department Manager posts it.')) return;
    window.PagePreloader?.show();
    try {
        const res  = await vr_authFetch(`${VR_API}/voucher/${dvId}/prepare-payment-jev`, { method: 'POST' });
        const json = await res.json();
        if (!json.success) throw new Error(json.message || 'Failed to prepare the payment entry.');
        window.vf_onSaved?.(null, json.message);
        await vr_open(vr_id);
    } catch (e) {
        alert(e.message);
    } finally {
        window.PagePreloader?.hide();
    }
}

// Advance a payment Journal Entry one step along the review chain (and post it on the final step).
// Server re-checks RC-012/sysadmin and the allowed transition — see DisbursementVoucherService::changeJevStatus().
async function vr_jevStatus(jevId, status) {
    if (!confirm(`Move this payment Journal Entry to ${status.replace(/_/g, ' ')}?`)) return;
    window.PagePreloader?.show();
    try {
        const res  = await vr_authFetch(`${VR_API}/voucher/journal-entry/${jevId}/jev-status`, {
            method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ status }),
        });
        const json = await res.json();
        if (!json.success) throw new Error(json.message || 'Failed to update the Journal Entry.');
        window.vf_onSaved?.(null, json.message);
        await vr_open(vr_id);
    } catch (e) {
        alert(e.message);
    } finally {
        window.PagePreloader?.hide();
    }
}

/* ── Helpers ───────────────────────────────────────────────── */
function vr_statusClass(s) {
    const map = {
        DRAFT: 'nha-bdg-gray', FOR_FMD_REVIEW: 'nha-bdg-amber', FOR_ACCOUNTING: 'nha-bdg-blue',
        FOR_DIVISION_MANAGER: 'nha-bdg-purple', FOR_DEPARTMENT_MANAGER: 'nha-bdg-navy',
        FOR_TREASURY: 'nha-bdg-teal', RELEASED: 'nha-bdg-green', REJECTED: 'nha-bdg-red', CANCELLED: 'nha-bdg-orange',
    };
    return map[s] || 'nha-bdg-gray';
}
function vr_peso(v) {
    return '₱ ' + Number(v || 0).toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
}
/* Shows the account title alongside the code — same Chart of Accounts lookup the searchable-select
   pickers (nhaSearchableSelect, form.php / vje_addLine) show as their option labels — and flags it
   if this DV's own account isn't posting_allowed (shouldn't happen for a voucher saved since that
   check was added, but can for older/legacy data). */
/* "RFA Breakdown" — same table as the entry form: one row per itemized RFA line ("account_code - description"),
   the RFA it belongs to, that RFA's balance, and the Amount. The per-line split isn't stored (only gross_amount is),
   so the gross is spread over the lines in order, each up to its own amount, any excess on the last line — exactly
   what the form shows by default. No Gross Amount row here: the summary below has it. */
function vr_rfaBreakdownHtml(dv) {
    const gross = Number(dv.gross_amount) || 0;
    // An Admin Fee DV (dv.admin_fee, AdminFeeService::forDv()): ONE account line = the fee, on the billing's RFA (locked; the fee does not
    // use the RFA's balance) — its account is the saved entry's debit (dv.account_code, AdminFeeService::entryFor()), not a spread over the RFA's lines.
    // The RFA's remaining balance is shown like any other DV's (for reference — the fee does not reduce it).
    if (dv.admin_fee) {
        const code = dv.account_code || '';
        const desc = dv.account_title || (VJE_COA.find(a => a.account_code === code) || {}).account_title || '';
        const rfaNos = (dv.rfas ?? []).map(r => vr_esc(r.allocation_number)).join(', ') || vr_esc(dv.admin_fee.rfa_number || '—');
        const rfaBal = (dv.rfas ?? []).reduce((a, r) => a + (Number(r.remaining_balance) || 0), 0);
        const balTxt = (dv.rfas ?? []).length ? vr_peso(rfaBal) : '—';
        return `<table class="vr-bd-table">
            <thead><tr>
                <th style="text-align:left;">Account Code &ndash; Description</th>
                <th style="text-align:left;">RFA</th>
                <th style="text-align:right;">RFA Balance / %</th>
                <th style="text-align:right;">Amount</th>
                <th></th>
            </tr></thead>
            <tbody><tr>
                <td>${[code, desc].filter(Boolean).map(vr_esc).join(' - ') || '—'}</td>
                <td>${rfaNos}</td>
                <td style="text-align:right;">${balTxt}</td>
                <td><span class="vr-bd-amt">${vr_fmtNum(gross)}</span></td>
                <td></td>
            </tr></tbody>
            <tfoot><tr class="vr-bd-gross">
                <td colspan="2"><b>Gross amount</b> &middot; administration fee on billing DV ${vr_esc(dv.admin_fee.billing_dv_no || '')}</td>
                <td class="vr-bd-muted">${balTxt}</td>
                <td><b>${vr_peso(gross)}</b></td>
                <td></td>
            </tr></tfoot>
        </table>`;
    }
    const rows = [];
    (dv.rfas ?? []).forEach(r => {
        const lines = (r.lines || []).length
            ? r.lines.map(l => ({ code: l.account_code, text: l.account_title || l.description, cap: Number(l.amount) || 0 }))
            : [{ code: r.account_code, text: r.account_title || r.description, cap: Number(r.remaining_balance) || 0 }];
        lines.forEach((l, i) => rows.push({ rfa: r, first: i === 0, span: lines.length, ...l }));
    });
    if (!rows.length) return '';
    let left = gross;
    rows.forEach((r, i) => {
        const v = i === rows.length - 1 ? left : Math.min(r.cap, left);
        r.amount = Math.max(0, Math.round(v * 100) / 100);
        left -= r.amount;
    });
    const label = (code, text) => [code, text].filter(Boolean).map(vr_esc).join(' - ') || '—';
    const body = rows.map(r => `<tr>
        <td>${label(r.code, r.text)}</td>
        ${r.first ? `<td rowspan="${r.span}" style="vertical-align:top;">${vr_esc(r.rfa.allocation_number)}</td>
        <td rowspan="${r.span}" style="text-align:right;vertical-align:top;">${vr_peso(r.rfa.remaining_balance)}</td>` : ''}
        <td><span class="vr-bd-amt">${r.amount ? vr_fmtNum(r.amount) : '—'}</span></td>
        <td></td>
    </tr>`).join('');
    const rfaBal = (dv.rfas ?? []).reduce((a, r) => a + (Number(r.remaining_balance) || 0), 0);
    return `<table class="vr-bd-table">
            <thead><tr>
                <th style="text-align:left;">Account Code &ndash; Description</th>
                <th style="text-align:left;">RFA</th>
                <th style="text-align:right;">RFA Balance / %</th>
                <th style="text-align:right;">Amount</th>
                <th></th>
            </tr></thead>
            <tbody>${body}</tbody>
            <tfoot><tr class="vr-bd-gross">
                <td colspan="2"><b>Gross amount</b> &middot; ${(dv.rfas ?? []).map(r => vr_esc(r.allocation_number)).join(', ')}</td>
                <td class="vr-bd-muted">${vr_peso(rfaBal)}</td>
                <td><b>${vr_peso(gross)}</b></td>
                <td></td>
            </tr></tfoot>
        </table>`;
}

function vr_fmtNum(v) {
    return Number(v || 0).toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
}

/* D. Accounting Entry (auto-generated) — read-only, built from the saved DV exactly like the entry form's live preview
   (and Accounting's vje_syncAutoLines()): Dr each RFA account line, Cr each deduction's / ATC's payable account, Cr Accounts
   Payable for the rest. Omitted for payroll / remittance DVs, which carry their own entries. */
function vr_acctEntryHtml(dv) {
    if (dv.payroll || dv.remittance || dv.dv_remit) return '';
    const title = code => (VJE_COA.find(a => a.account_code === code) || {}).account_title || '';
    // An Admin Fee DV: its SAVED SETUP JEV is the entry (AdminFeeService::entryFor() — one source for the form, this view, Accounting, the
    // print and the GL), never re-derived from the RFA here.
    if (dv.admin_fee) {
        const saved = (dv.jev?.lines ?? []).filter(l => (Number(l.debit) || 0) > 0 || (Number(l.credit) || 0) > 0);
        if (!saved.length) return '';
        const td = saved.reduce((x, l) => x + (Number(l.debit) || 0), 0), tc = saved.reduce((x, l) => x + (Number(l.credit) || 0), 0);
        const rowsHtml = saved.map(l => {
            const dr = Number(l.debit) || 0, cr = Number(l.credit) || 0, desc = title(l.account_code) || l.description || '';
            return `<tr><td>${vr_esc(l.account_code)}</td><td${cr > 0 ? ' class="vr-ap-cr"' : ''}>${vr_esc(desc)}</td><td>${dr > 0 ? vr_fmtNum(dr) : ''}</td><td>${cr > 0 ? vr_fmtNum(cr) : ''}</td></tr>`;
        }).join('');
        return `<div class="vr-doc-section">
            <p class="vr-doc-section-hdr">Accounting Entry (Box B)</p>
            <div class="vr-card vr-ap-card"><table class="vr-ap-table">
                <thead><tr><th style="width:150px;">Account Code</th><th>Account Description</th><th style="text-align:right;width:190px;">Debit</th><th style="text-align:right;width:190px;">Credit</th></tr></thead>
                <tbody>${rowsHtml}
                    <tr class="vr-ap-total${Math.abs(td - tc) > 0.005 ? ' vr-ap-bad' : ''}"><td></td><td>Total</td><td>${vr_fmtNum(td)}</td><td>${vr_fmtNum(tc)}</td></tr>
                </tbody>
            </table></div>
        </div>`;
    }
    const r2 = n => Math.round((Number(n) || 0) * 100) / 100;
    const gross = Number(dv.gross_amount) || 0;
    const drs = [], crs = [];
    // debit lines: the same gross spread over the RFA lines as the breakdown above
    const lines = [];
    (dv.rfas ?? []).forEach(r => {
        const ls = (r.lines || []).length
            ? r.lines.map(l => ({ code: l.account_code, text: l.account_title || l.description, cap: Number(l.amount) || 0 }))
            : [{ code: r.account_code, text: r.account_title || r.description, cap: Number(r.remaining_balance) || 0 }];
        ls.forEach(l => lines.push(l));
    });
    let left = gross;
    lines.forEach((l, i) => {
        const v = r2(i === lines.length - 1 ? left : Math.min(l.cap, left));
        left -= v;
        if (v > 0) drs.push({ code: l.code || '', desc: l.text || title(l.code), amt: v });
    });
    if (!drs.length && gross > 0) drs.push({ code: dv.account_code || '', desc: dv.account_title || title(dv.account_code) || dv.claimant_name || '', amt: gross });
    if (!drs.length) return '';
    // PO / Contract: every RFA line debits Accounts Payable 1 instead (one row once grouped) — see VJE_AP1_SL.
    if (vje_hasPoContract(dv)) drs.forEach(d => { d.code = VJE_AP1_SL; d.desc = title(VJE_AP1_SL) || 'Accounts Payable 1'; });

    let credited = 0;
    (dv.deductions ?? []).forEach(d => {
        const amt = Number(d.deduction_amount) || 0, code = d.type_account_code || d.account_code || '';
        if (amt <= 0) return;
        const desc = title(code) || d.name || '';
        // An Exclusive VAT line is VAT added ON TOP of Gross (not withheld from it — see vr_taxesHtml()'s
        // Net Amount), so it's a DEBIT here (increases what's owed, balanced by a bigger AP credit below),
        // the opposite of every other deduction/Inclusive VAT, which credits the type's own payable account.
        if (d.code === 'VAT' && vje_vatTypeOf(gross, d.gross_amount) === 'exclusive') {
            drs.push({ code, desc, amt });
        } else {
            credited += amt;
            crs.push({ code, desc, amt });
        }
    });
    (dv.atc_lines ?? []).forEach(a => {
        const amt = Number(a.withholding_tax) || 0;
        if (amt <= 0) return;
        credited += amt;
        crs.push({ code: a.account_code || '', desc: title(a.account_code) || a.atc_description || a.atc_code || '', amt });
    });
    const ap = r2(drs.reduce((x, d) => x + d.amt, 0) - credited);
    if (ap > 0.004) {
        const apCode = dv.vendor_ap_account_code || '2-01-01-010';
        crs.push({ code: apCode, desc: title(apCode) || 'Accounts Payable', amt: ap });
    }
    // Two lines posting to the same GL account (e.g. two ATC codes both crediting "2-02-01-010 Due to BIR")
    // combine into one row — that's what would actually post to the ledger, not two separate ones.
    const grouped = rows => {
        const byCode = new Map();
        rows.forEach(r => {
            const key = r.code || ` ${r.desc}`; // a blank code still groups by description rather than merging all of them together
            const g = byCode.get(key);
            if (g) g.amt += r.amt; else byCode.set(key, { ...r });
        });
        return [...byCode.values()];
    };
    const drsGrouped = grouped(drs), crsGrouped = grouped(crs);
    const totalDr = drs.reduce((x, d) => x + d.amt, 0), totalCr = crs.reduce((x, d) => x + d.amt, 0);
    const bad = Math.abs(totalDr - totalCr) > 0.005;
    // An Accounts Payable sub-ledger (e.g. 2-01-01-010-01 Accounts Payable 1): the GL on the line, the SL under it — as in the grid (vje_renderSlLine()).
    const acctCells = (r, cr) => {
        const code = String(r.code || '');
        if (!vje_isApSl(code)) return `<td>${vr_esc(code)}</td><td${cr ? ' class="vr-ap-cr"' : ''}>${vr_esc(r.desc)}</td>`;
        return `<td>${VJE_AP_ROOT}<div class="vje-sl-line"><span>SL</span>${vr_esc(code)}</div></td>`
            + `<td${cr ? ' class="vr-ap-cr"' : ''}>${vr_esc(title(VJE_AP_ROOT) || 'Accounts Payable')}<div class="vje-sl-line"><em>${vr_esc(r.desc)}</em></div></td>`;
    };
    return `<div class="vr-doc-section">
        <p class="vr-doc-section-hdr">Accounting Entry (Box B)</p>
        <div class="vr-card vr-ap-card"><table class="vr-ap-table">
            <thead><tr><th style="width:150px;">Account Code</th><th>Account Description</th><th style="text-align:right;width:190px;">Debit</th><th style="text-align:right;width:190px;">Credit</th></tr></thead>
            <tbody>
                ${drsGrouped.map(d => `<tr>${acctCells(d, false)}<td>${vr_fmtNum(d.amt)}</td><td></td></tr>`).join('')}
                ${crsGrouped.map(c => `<tr>${acctCells(c, true)}<td></td><td>${vr_fmtNum(c.amt)}</td></tr>`).join('')}
                <tr class="vr-ap-total${bad ? ' vr-ap-bad' : ''}"><td></td><td>Total</td><td>${vr_fmtNum(totalDr)}</td><td>${vr_fmtNum(totalCr)}</td></tr>
            </tbody>
        </table></div>
    </div>`;
}

function vr_roField(label, value, extra = '') {
    return `<div class="vje-fg"${extra}><label>${label}</label><input type="text" readonly tabindex="-1" value="${vr_esc(value)}"></div>`;
}

/* A VAT line is shown as on the entry form and in Accounting's editor: Inclusive/Exclusive, the VAT Computation block
   (informational) and the Withholding VAT block (the deducted part). */
function vr_vatBlockHtml(dv, d) {
    const gross = Number(dv.gross_amount) || 0;
    const type  = vje_vatTypeOf(gross, d.gross_amount);
    const { vat, base } = vje_vatSplit(gross, type);
    return `<div class="vr-ro-vat">
        <div class="vr-ded-label"><span class="vr-less">Less:</span> <b>VAT withheld</b><span class="vr-vat-tag">${type === 'inclusive' ? 'VAT Inclusive' : 'VAT Exclusive'}</span></div>
        ${vr_roField('Withholding VAT Rate (%)', d.rate != null ? d.rate : '')}
        ${vr_roField('Withholding VAT Amount (₱)', vr_fmtNum(d.deduction_amount))}
        <div class="vr-vat-info">VAT computation (informational, not deducted): statutory ${VJE_VAT_RATE}% &middot; VAT ${vr_fmtNum(vat)} &middot; Tax base ${vr_fmtNum(base)}</div>
    </div>`;
}

/* Read-only VAT row — section B. The SAME block Accounting's editor shows (vje_addVatLine()) and the entry
   form shows, but view-only: read-only boxes that can't be clicked or focused (see .vje-fg input[readonly] —
   no caret, no focus ring, no pointer). */
function vr_vatHtml(dv) {
    const vatDed = (dv.deductions ?? []).find(d => d.code === 'VAT' && !vje_isFlatVat(d));
    return vatDed ? vr_vatBlockHtml(dv, vatDed) : '';
}

/* Read-only ATC + other deduction rows — section C. Same view-only convention as vr_vatHtml() above;
   no × remove mark and no "+ TYPE" pills either. */
function vr_taxesHtml(dv) {
    // a payroll DV's deductions come from the import, which has amounts only — no Rate box for them
    const ded = (dv.deductions ?? []).filter(d => !(d.code === 'VAT' && !vje_isFlatVat(d))).map(d => `<div class="vje-row vr-ro-ded">
        <div class="vr-ded-label"><span class="vr-less">Less:</span> <b>${vr_esc(d.name) || '—'}</b>${(dv.payroll && d.code === 'PAYROLL_OTHER') ? '<span class="vr-acct-hint">various accounts — see the accounting entry</span>' : (d.type_account_code ? `<span class="vr-acct-hint">${vr_esc(vr_acctLabel(d.type_account_code))}</span>` : '')}</div>
        ${dv.payroll ? vr_roField('Deduction Amount (₱)', vr_peso(d.deduction_amount)) : `<div class="vje-grid2">
            ${vr_roField('Rate (%)', d.rate != null ? d.rate : '')}
            ${vr_roField('Deduction Amount (₱)', vr_peso(d.deduction_amount))}
        </div>`}
        ${!d.type_account_code && d.account_code ? vr_roField('Posting Account', d.account_code, ' style="margin-top:6px;"') : ''}
    </div>`);
    const atc = (dv.atc_lines ?? []).map(a => `<div class="vje-row vr-ro-atc">
        <div class="vr-ded-label">ATC (Withholding Tax)</div>
        <div class="vje-fg"><label>ATC Code — Description</label><input type="text" readonly tabindex="-1" value="${vr_esc([a.atc_code, a.atc_description].filter(Boolean).join(' — '))}"><span class="vr-acct-hint">${vr_esc(vr_acctLabel(a.account_code))}</span></div>
        <div class="vje-grid3">
            ${vr_roField('Rate (%)', a.rate != null ? a.rate : '')}
            ${vr_roField('Tax Base (₱)', vr_peso(a.tax_base))}
            ${vr_roField('Withholding Tax (₱)', vr_peso(a.withholding_tax))}
        </div>
    </div>`);
    const all = ded.concat(atc);
    return all.length ? `<div class="vr-ded-section">${all.join('')}</div>` : '';
}

function vr_accountCodeDisplay(dv) {
    if (!dv.account_code) return '—';
    const code = vr_esc(dv.account_code);
    if (dv.account_posting_allowed === false) {
        return `${code} <span class="nha-bdg nha-bdg-red" title="Not postable or no longer exists in the Chart of Accounts">⚠ invalid</span>`;
    }
    return dv.account_title ? `${code} — ${vr_esc(dv.account_title)}` : code;
}
function vr_fmtDate(s) {
    if (!s) return '—';
    const d = new Date(String(s).slice(0, 10) + 'T00:00:00');
    return isNaN(d) ? '—' : d.toLocaleDateString('en-PH', { month: 'short', day: '2-digit', year: 'numeric' });
}
function vr_fmtDateTime(s) {
    if (!s) return '— (not yet)';
    const d = new Date(String(s).replace(' ', 'T'));
    return isNaN(d) ? '—' : d.toLocaleString('en-PH', { month: 'short', day: '2-digit', year: 'numeric', hour: '2-digit', minute: '2-digit' });
}
function vr_esc(text) {
    if (text === null || text === undefined) return '';
    const d = document.createElement('div');
    d.textContent = text;
    return d.innerHTML.replace(/"/g, '&quot;');
}
</script>
<?php
// Print → the shared print preview (prp_open + the prp_dvPayload helper).
include_once __DIR__ . '/../readone/print-preview-readone.php';
?>
