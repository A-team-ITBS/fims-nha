<?php
namespace PHPMaker2024\FIMS;
@session_start();

// Remittance List (Deductions) — the taxes approved disbursement vouchers withheld, and the one monthly DV that pays them to BIR (Reports menu).
// The data comes from the REST API (app/routes/remittance_list.php → RemittanceListService), no direct DB queries on this page.
//
// The page is about ONE thing: the taxes that will be remitted. Pick a YEAR, then one of its MONTHS (the date of the voucher's check) — the Month filter always
// lists January to December and opens on the current month; the Year filter lists the years that have taxes, plus the current year — and it shows, top to bottom:
//   1) what will be paid to BIR — the total of every tax (withholding tax · withholding VAT), every vendor — and the single "Create DV" button, which
//      becomes "View" once the month has its DV (it opens that DV on the Voucher page — ?dv=<id>, its view modal; while the DV is still a DRAFT, ?edit_dv=<id>, its
//      edit modal, for those who can edit it; the DV number and where it stands show under the total);
//   2) a summary of the taxes withheld — one row per tax that has lines (Tax Type · BIR Form · Amount); clicking a tax opens its lines underneath (DV number, date, vendor,
//      ATC code, rate, tax base, tax to remit): the month's RELEASED vouchers — still to remit or already in the DV, so it looks the same before and after the DV is made.
// The form number of a tax (0619-E) will be a link — NOT clickable yet (RL_FORM_SHEET['0619-E'].enabled = false): it previews that BIR form's Excel sheet in a modal and downloads it; its
// rows are only the ATC codes of the month's EWT lines on the remit list (GET remittance-list/atc-codes?period=).
// ONE remittance DV per month pays all of it: nothing to pick (no tax, no vendor) and no FMD step — the DV goes from Draft straight to
// Accounting. Only Accounting Department staff (RC 012) and the superadmin create it (RemittanceListService::canCreateDv(), enforced on the
// server; the summary carries `can_create` and the button is replaced by a note for everyone else). Retention, advance recoupment, penalty tax and other deductions are not remitted to BIR, so they are not on this page (the penalty tax stays on its voucher, Section C). Payroll deductions
// have their own page (Payroll → Remittance).
// API.FIMS_URL is the site root; the REST routes live under /api (added unless the env value already ends in it).
$_rl_api = rtrim((string) Config('API.FIMS_URL'), '/');
$_rl_api = preg_match('~/api$~', $_rl_api) ? $_rl_api : $_rl_api . '/api';
?>

<link rel="stylesheet" href="/_shared/css/nha-fims.css?v=<?= @filemtime($_SERVER['DOCUMENT_ROOT'] . '/_shared/css/nha-fims.css') ?>" />
<!-- nhaSearchableSelect — the account / ATC pickers of the DV form modal included at the bottom of this page need it -->
<script src="/_shared/js/searchable-select.js?v=<?= @filemtime($_SERVER['DOCUMENT_ROOT'] . '/_shared/js/searchable-select.js') ?>"></script>

<style>
#rl-root .rl-panel { border: 1px solid var(--afims-border, #E4ECF2); border-radius: 10px; overflow: hidden; background: var(--afims-surface, #fff); }
#rl-root .rl-panel .nha-tbl-scroll { margin: 0; }
#rl-root .rl-empty { padding: 26px 16px; text-align: center; font-size: 13px; color: var(--afims-text-muted, #62657E); }
#rl-root .rl-empty strong { display: block; margin-bottom: 4px; font-size: 14px; color: var(--afims-text, #1e293b); }
#rl-root .rl-sub { font-size: 11.5px; color: var(--afims-text-muted, #62657E); margin-top: 2px; }
#rl-root .rl-lbl { font-size: 11.5px; font-weight: 700; text-transform: uppercase; letter-spacing: .04em; color: var(--afims-text-muted, #62657E); }
/* 1. What will be paid to BIR */
#rl-root .rl-sum { margin: 0 0 18px; }
#rl-root .rl-sum-top { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 12px 24px; padding: 16px 18px; }
#rl-root .rl-sum-amt { font-family: "IBM Plex Mono", monospace; font-size: 28px; font-weight: 600; line-height: 1.2; color: var(--afims-text, #1e293b); }
#rl-root .rl-sum-amt.none { color: var(--afims-text-muted, #62657E); }
#rl-root .rl-sum-act { display: flex; flex-direction: column; align-items: flex-end; gap: 6px; }
#rl-root .rl-sum-act .nha-btn { padding: 10px 26px; font-size: 14px; white-space: nowrap; }
#rl-root .rl-sum-act .nha-btn[disabled] { opacity: .5; cursor: not-allowed; }
#rl-root .rl-wait { padding: 10px 18px; border-top: 1px solid var(--afims-border, #E4ECF2); background: var(--afims-warning-bg, #FFF8E5); color: var(--afims-warning-text, #8A6400); font-size: 12.5px; }
#rl-root .rl-toolbar { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 10px; padding: 12px 16px; border-bottom: 1px solid var(--afims-border, #E4ECF2); }
#rl-root .rl-title { font-size: 15px; font-weight: 700; color: var(--afims-text, #1e293b); }
/* the shared .nha-tbl forces header cells left and only knows th.text-right: right-align the amount columns' headers over their figures */
#rl-root .nha-tbl thead th.text-end { text-align: right; }
/* The summary: one row per tax; a tax that has lines opens them underneath */
#rl-root tr.rl-clickable { cursor: pointer; }
#rl-root tr.rl-clickable:focus-visible { outline: 2px solid var(--blue, #2563eb); outline-offset: -2px; }
#rl-root tr.rl-tax td { padding: 13px 16px; font-size: 13px; }
/* the summary's amounts, like the schedule's: right-aligned under right-aligned headings, one typeface (tabular digits keep the figures in line), a muted dash for nothing */
#rl-root #rl-pane td.text-end, #rl-root #rl-pane th.text-end { text-align: right !important; white-space: nowrap; font-variant-numeric: tabular-nums; }
#rl-root #rl-pane td.nha-mono { font-family: inherit; font-variant-numeric: tabular-nums; }
#rl-root #rl-pane .rl-dash { color: var(--afims-text-muted, #94a3b8); }
#rl-root #rl-pane thead th.rl-grp { text-align: center; border-bottom: 1px solid rgba(255,255,255,.25); }
#rl-root .rl-chev { display: inline-block; width: 16px; margin-right: 6px; text-align: center; color: var(--afims-text-muted, #62657E); transition: transform .15s; }
#rl-root .rl-chev.open { transform: rotate(90deg); }
/* a tax's ATC lines: a plain table opened under the tax — ATC · Nature of payment · Rate shown in BIR form · Tax base · Tax withheld (light heading, no dark band) */
#rl-root tr.rl-atc-open > td { padding: 0; background: var(--afims-surface, #fff); }
#rl-root tr.rl-atc-open:hover > td { background: var(--afims-surface, #fff); }
/* sizes: _shared/js/custom.js forces td/th to calc(1em * var(--td-scale)) !important, so the size is the table's own font-size (set here, else a nested table compounds the outer cell's scaled size) */
#rl-root table.rl-atc-tbl { width: 100%; border-collapse: collapse; table-layout: fixed; font-size: 12px; }
#rl-root table.rl-atc-tbl th { padding: 9px 16px; font-weight: 400; text-align: left; text-transform: none; letter-spacing: 0; white-space: nowrap; color: var(--afims-text-muted, #62657E); background: var(--afims-surface-subtle, #F4F7FA); border-bottom: 1px solid var(--afims-border, #E4ECF2); }
#rl-root table.rl-atc-tbl td { padding: 9px 16px; text-align: left; color: var(--afims-text, #1e293b); background: var(--afims-surface, #fff); border-bottom: 1px solid var(--afims-border, #E4ECF2); }
#rl-root table.rl-atc-tbl tr:last-child td { border-bottom: none; }
#rl-root table.rl-atc-tbl th:first-child, #rl-root table.rl-atc-tbl td:first-child { padding-left: 42px; }
#rl-root table.rl-atc-tbl th.text-end, #rl-root table.rl-atc-tbl td.text-end { text-align: right; }
/* a tax's alphalist of payees (the attachment to its BIR form), opened under its ATC lines: a bar with the tie-out and Print / Export, then the formal schedule */
#rl-root tr.rl-al-open > td { padding: 0; background: var(--afims-surface, #fff); border-top: 2px solid var(--afims-border, #E4ECF2); }
#rl-root tr.rl-al-open:hover td { background: var(--afims-surface, #fff); }
#rl-root tr.rl-al-open:hover tr.rl-grand td { background: #E3E9F7; }
#rl-root .rl-al-bar { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 8px 14px; padding: 9px 16px 9px 42px; background: var(--afims-surface-subtle, #F4F7FA); border-bottom: 1px solid var(--afims-border, #E4ECF2); }
#rl-root .rl-al-chk { display: inline-flex; align-items: center; gap: 7px; margin: 0; cursor: pointer; font-size: 12px; font-weight: 600; color: var(--afims-text, #1e293b); user-select: none; }
#rl-root .rl-al-chk input { width: 14px; height: 14px; margin: 0; cursor: pointer; accent-color: #0F2045; }
#rl-root .rl-al-chk small { font-size: 11.5px; font-weight: 400; color: var(--afims-text-muted, #62657E); }
#rl-root .rl-al-tie { font-size: 12px; color: var(--afims-text-muted, #62657E); }
#rl-root .rl-al-tie.ok { color: #166534; }
#rl-root .rl-al-tie.bad { color: #9B1C1C; font-weight: 600; }
#rl-root .rl-al-bar .nha-btn { padding: 5px 14px; font-size: 12px; }
/* the three tax cards under the total */
#rl-root .rl-cards { display: grid; grid-template-columns: repeat(auto-fit, minmax(210px, 1fr)); gap: 12px; padding: 0 18px 16px; }
#rl-root .rl-card { border: 1px solid var(--afims-border, #E4ECF2); border-radius: 10px; padding: 10px 14px; background: var(--afims-surface-subtle, #F4F7FA); }
#rl-root .rl-card-h { display: flex; align-items: center; justify-content: space-between; gap: 8px; font-size: 12px; color: var(--afims-text-muted, #62657E); }
#rl-root .rl-card-v { margin-top: 4px; font-family: "IBM Plex Mono", monospace; font-size: 17px; font-weight: 600; color: var(--afims-text, #1e293b); }
#rl-root .rl-chip { padding: 1px 9px; border-radius: 999px; background: #E3E9F7; color: #0F2045; font-size: 11px; font-weight: 700; }
#rl-root .rl-card-n { margin-top: 2px; font-size: 11px; color: var(--afims-text-muted, #62657E); }
/* tabs */
#rl-root .rl-tabs { display: flex; gap: 4px; margin: 0 0 14px; border-bottom: 1px solid var(--afims-border, #E4ECF2); overflow-x: auto; }
#rl-root .rl-tab { padding: 10px 16px; border: 0; border-bottom: 2px solid transparent; background: none; font: inherit; font-size: 13.5px; color: var(--afims-text-muted, #62657E); cursor: pointer; white-space: nowrap; }
#rl-root .rl-tab:hover { color: var(--afims-text, #1e293b); }
#rl-root .rl-tab.active { color: #0F2045; font-weight: 700; border-bottom-color: #0F2045; }
#rl-root .rl-tab:focus-visible { outline: 2px solid var(--blue, #2563eb); outline-offset: -2px; }
#rl-root .rl-pane[hidden] { display: none; }
/* the schedule (tab 2) and the alphalists (under each tax): the controls row, the document's heading, the tables */
#rl-root .rl-ctl { display: flex; flex-wrap: wrap; align-items: flex-end; justify-content: space-between; gap: 10px 16px; margin-bottom: 14px; }
#rl-root .rl-ctl-l { display: flex; flex-wrap: wrap; align-items: flex-end; gap: 10px 14px; }
#rl-root .rl-ctl-r { display: flex; flex-wrap: wrap; gap: 8px; }
#rl-root .rl-doc { padding: 16px 18px 6px; text-align: center; }
#rl-root .rl-doc h3 { margin: 0; font-size: 14px; font-weight: 700; letter-spacing: .03em; text-transform: uppercase; color: var(--afims-text, #1e293b); }
#rl-root .rl-doc p { margin: 3px 0 0; font-size: 12.5px; color: var(--afims-text-muted, #62657E); }
#rl-root .rl-agent { display: flex; flex-wrap: wrap; justify-content: center; gap: 4px 28px; margin-top: 8px; font-size: 12.5px; }
#rl-root .rl-agent b { font-family: "IBM Plex Mono", monospace; font-weight: 600; }
#rl-root .rl-note { padding: 9px 18px; border-top: 1px solid var(--afims-border, #E4ECF2); background: var(--afims-warning-bg, #FFF8E5); color: var(--afims-warning-text, #8A6400); font-size: 12.5px; }
#rl-root .rl-foot { padding: 10px 18px 14px; font-size: 11.5px; color: var(--afims-text-muted, #62657E); }
#rl-root tr.rl-fund > td { padding: 9px 14px; background: #E9EEF8; border-top: 1px solid var(--afims-border, #E4ECF2); font-size: 13px; cursor: pointer; }
#rl-root tr.rl-fund .rl-fund-acct { margin-left: 8px; font-family: "IBM Plex Mono", monospace; font-size: 11.5px; color: var(--afims-text-muted, #62657E); }
#rl-root tr.rl-fund .rl-fund-bank { margin-left: 8px; font-size: 11.5px; color: var(--afims-text-muted, #62657E); }
#rl-root tr.rl-fund.rl-others > td { background: #F1EFE8; }
#rl-root tr.rl-fund-total td, #rl-root tr.rl-grand td { padding: 9px 14px; font-weight: 700; font-size: 13px; background: var(--afims-surface-subtle, #F4F7FA); border-top: 1px solid var(--afims-border, #E4ECF2); }
#rl-root tr.rl-grand td { background: #E3E9F7; border-top: 2px solid #0F2045; }
#rl-root .rl-sched td, #rl-root .rl-sched th { vertical-align: top; }
#rl-root .nha-tbl tr.rl-colno th { font-weight: 400 !important; padding-top: 2px; padding-bottom: 2px; color: #6b7280; }
/* the schedule's amounts: right-aligned under right-aligned headings, same width per column, a muted dash where there is nothing */
#rl-root .rl-sched td.text-end, #rl-root .rl-sched th.text-end { text-align: right !important; white-space: nowrap; font-variant-numeric: tabular-nums; min-width: 118px; }
#rl-root .rl-sched td.nha-mono { font-family: inherit; font-variant-numeric: tabular-nums; }   /* one typeface across the table (figures stay aligned by tabular digits) */
#rl-root .rl-sched .rl-dash { color: var(--afims-text-muted, #94a3b8); }
#rl-root .rl-sched td.rl-wrap { min-width: 220px; max-width: 320px; white-space: normal; }
/* numbers, codes and headings stay on one line (the table scrolls sideways); only the text columns wrap */
#rl-root .rl-sched th, #rl-root .rl-sched td.nha-mono { white-space: nowrap; }
#rl-root .rl-sched td.rl-txt { min-width: 160px; max-width: 260px; white-space: normal; }
/* the alphalist reuses the schedule table rules: TIN / ATC / numbers never break; payee and nature wrap; the long last heading wraps so the table fits */
#rl-root .rl-al th.rl-wraph { white-space: normal; min-width: 130px; line-height: 1.25; }
#rl-root .rl-al td.rl-txt { min-width: 200px; max-width: 300px; }
#rl-root .rl-al td.rl-seq, #rl-root .rl-al th.rl-seq { width: 1%; white-space: nowrap; }
#rl-root .rl-tin { display: block; font-family: "IBM Plex Mono", monospace; font-size: 11px; color: var(--afims-text-muted, #62657E); }
#rl-root .rl-ho { display: inline-block; padding: 1px 8px; border-radius: 999px; font-size: 11px; font-weight: 600; white-space: nowrap; }
#rl-root .rl-ho.handed { background: #E3F4E8; color: #166534; }
#rl-root .rl-ho.region { background: #E3E9F7; color: #0F2045; }
#rl-root .rl-ho.unreleased { background: #FFF1D6; color: #8A6400; }
#rl-root .rl-ho.unclaimed { background: #FDE4E4; color: #9B1C1C; }
#rl-root .rl-miss { color: #9B1C1C; font-weight: 600; }
#rl-root .rl-sign { display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 18px 28px; padding: 18px 22px 22px; }
#rl-root .rl-sign-l { font-size: 11px; letter-spacing: .06em; text-transform: uppercase; color: var(--afims-text-muted, #62657E); }
#rl-root .rl-sign input { width: 100%; margin-top: 22px; padding: 4px 0; border: 0; border-bottom: 1px solid #94A3B8; background: transparent; font: inherit; font-size: 13px; font-weight: 700; text-transform: uppercase; }
#rl-root .rl-sign input:focus { outline: none; border-bottom-color: #0F2045; }
#rl-root .rl-sign-t { margin-top: 3px; font-size: 12px; color: var(--afims-text-muted, #62657E); }
@media print {
    #rl-root .rl-noprint, #rl-root .no-print, #rl-root .nha-hdr, #rl-root .nha-filters, #rl-root .rl-tabs, #rl-root .nha-error { display: none !important; }
    #rl-root .rl-panel { border: 0; border-radius: 0; }
    #rl-root .nha-tbl-scroll { overflow: visible; }
    #rl-root .rl-sign input { border: 0; border-bottom: 1px solid #000; color: #000; }
    #rl-root tr { break-inside: avoid; }
}
/* a form with no generator yet: the number stays plain text, muted, with a "Not available yet" tooltip (it is not a link) */
#rl-root .rl-form-na { color: var(--afims-text-muted, #62657E); cursor: not-allowed; }
/* the form number of a tax opens that BIR form's sheet in a preview */
#rl-root .rl-form-link { padding: 0; border: 0; background: none; font: inherit; font-weight: 600; color: var(--blue, #2563eb); cursor: pointer; text-decoration: underline; text-underline-offset: 3px; }
#rl-root .rl-form-link:hover { text-decoration-thickness: 2px; }
#rl-root .rl-form-link:focus-visible { outline: 2px solid var(--blue, #2563eb); outline-offset: 2px; border-radius: 3px; }
/* BIR form preview — the sheet the .xlsx will contain, with a spreadsheet's column letters / row numbers (same look as the Trial Balance's Excel preview) */
#rl-root .rlx-bar { display: flex; align-items: center; justify-content: space-between; gap: 10px; flex-wrap: wrap; margin-bottom: 8px; }
#rl-root .rlx-info { font-size: var(--fs-sm); color: var(--afims-text-muted, #62657E); }
#rl-root .rlx-stage { position: relative; height: 68vh; overflow: auto; background: var(--afims-surface-subtle); border: 1px solid var(--afims-border, #E4ECF2); border-radius: 10px; }
#rl-root .rlx-msg { padding: 60px 20px; text-align: center; font-size: var(--fs-base); color: var(--afims-text-muted, #62657E); }
#rl-root .rlx-err { margin-top: 10px; padding: 8px 12px; border-radius: 7px; background: var(--afims-danger-soft); color: var(--afims-danger-text); font-size: var(--fs-base); }
#rl-root .rlx-msg[hidden], #rl-root .rlx-err[hidden], #rl-root .rlx-sheet[hidden] { display: none; }
#rl-root .rlx-sheet { padding: 14px; }
#rl-root table.rlx-xl { margin: 0 auto; border-collapse: collapse; background: #fff; min-width: 784px; font: 12px Calibri, Arial, sans-serif; box-shadow: 0 1px 6px rgba(15, 32, 69, .18); }
#rl-root table.rlx-xl th { padding: 2px 8px; border: 1px solid #d0d3d6; background: #f1f3f4; color: #5f6368; font-weight: 500; text-align: center; }
#rl-root table.rlx-xl td { height: 20px; padding: 2px 6px; border: 1px solid #e1e3e6; color: #000; vertical-align: top; }
#rl-root table.rlx-xl td.rn { width: 34px; background: #f1f3f4; color: #5f6368; text-align: center; padding: 2px 4px; }
/* Print / Export preview of the schedule and the alphalists (the Trial Balance's way: nha-xp-* from _shared/css/nha-fims.css); only the Excel preview's sheet differs: row numbers, wide columns */
#rl-root table.nha-xp-xl { min-width: 760px; }
#rl-root table.nha-xp-xl td.rn { width: 34px; }
#rl-root table.nha-xp-xl td { white-space: pre-wrap; }
#rl-root table.nha-xp-xl td.n { white-space: nowrap; text-align: right; }
</style>

<div id="rl-root" class="nha-root">

    <!-- ── HEADER ─────────────────────────────────────────── -->
    <div class="nha-hdr no-print">
        <div class="nha-hdr-l">
            <div class="nha-hdr-ico">
                <svg width="22" height="22" fill="none" viewBox="0 0 24 24" stroke="#fff" stroke-width="1.8">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M9 14l6-6m-5.5.5h.01m4.99 5h.01M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16l3.5-2 3.5 2 3.5-2 3.5 2z"/>
                </svg>
            </div>
            <div>
                <div class="nha-hdr-tag">National Housing Authority · FIMS</div>
                <div class="nha-hdr-title">Remittance List (Deductions)</div>
            </div>
        </div>
        <div class="nha-hdr-r">
            <button id="rl-refresh" type="button" class="nha-btn-hdr" title="Reload the latest figures">
                <svg width="13" height="13" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/></svg>
                Refresh
            </button>
        </div>
    </div>

    <!-- Error banner -->
    <div id="rl-error" class="nha-error" style="display:none;">
        <svg fill="none" viewBox="0 0 24 24" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/></svg>
        <span id="rl-error-msg">Failed to load data.</span>
    </div>

    <!-- ── TABS — 1 Summary (each tax opens its ATC lines and its alphalist of payees) · 2 Schedule by fund (the REMITTANCE LIST AND ALPHALIST workbook's SUMMARY / schedule / alphalist sheets) ── -->
    <div class="rl-tabs no-print" role="tablist" aria-label="Remittance list views">
        <button type="button" class="rl-tab active" role="tab" id="rl-tabbtn-1" data-tab="1" aria-selected="true" aria-controls="rl-tab-1">1 · Summary</button>
        <button type="button" class="rl-tab" role="tab" id="rl-tabbtn-2" data-tab="2" aria-selected="false" aria-controls="rl-tab-2">2 · Schedule by fund</button>
    </div>

    <!-- ── FILTERS — first the year, then one of its months (the date of the voucher's check); the month drives everything below ── -->
    <div class="nha-filters no-print" style="margin-bottom:14px;">
        <div class="nha-filter-row">
            <div class="nha-filter-group">
                <label class="nha-filter-label" for="rl-filter-year">Year</label>
                <select id="rl-filter-year" class="nha-filter-select"></select>
            </div>
            <div class="nha-filter-group">
                <label class="nha-filter-label" for="rl-filter-period">Month</label>
                <select id="rl-filter-period" class="nha-filter-select"></select>
            </div>
        </div>
    </div>

    <!-- ══ TAB 1 · SUMMARY ══ -->
    <div class="rl-pane" id="rl-tab-1" role="tabpanel" aria-labelledby="rl-tabbtn-1">

    <!-- ── 1. WHAT WILL BE PAID TO BIR — the total, per tax, and the one Create DV button ── -->
    <div class="rl-panel rl-sum" id="rl-summary">
        <div class="nha-loader"><div class="nha-spinner-sm"></div> Loading…</div>
    </div>

    <!-- ── 2. SUMMARY OF TAXES WITHHELD — one row per tax; click a tax to see its ATC lines and, under them, its alphalist of payees ── -->
    <div class="rl-panel" id="rl-pane" style="display:none;">
        <div class="rl-toolbar" id="rl-toolbar">
            <span class="rl-title" id="rl-title">Summary of taxes withheld</span>
            <span class="rl-sub" id="rl-count" style="margin:0;"></span>
        </div>
        <div class="nha-tbl-scroll">
            <table class="nha-tbl">
                <thead id="rl-thead"></thead>
                <tbody id="rl-tbody"></tbody>
            </table>
        </div>
    </div>

    </div><!-- /#rl-tab-1 -->

    <!-- ══ TAB 2 · SCHEDULE BY FUND — the Schedule of Internal Revenue Taxes Withheld (workbook sheets GMP VAT / GMP PT / EWT) ══ -->
    <div class="rl-pane" id="rl-tab-2" role="tabpanel" aria-labelledby="rl-tabbtn-2" hidden>
        <div class="rl-ctl no-print">
            <div class="rl-ctl-l">
                <div class="nha-filter-group">
                    <label class="nha-filter-label" for="rl-s-tax">Tax</label>
                    <select id="rl-s-tax" class="nha-filter-select"></select>
                </div>
                <div class="nha-filter-group">
                    <label class="nha-filter-label" for="rl-s-fund">Fund</label>
                    <select id="rl-s-fund" class="nha-filter-select"><option value="">All funds</option></select>
                </div>
            </div>
            <div class="rl-ctl-r">
                <button type="button" class="nha-btn nha-btn-primary" id="rl-s-export" disabled aria-haspopup="true" aria-expanded="false" title="Print or export the schedule — PDF or Excel">Print / Export &#9662;</button>
            </div>
        </div>
        <div class="rl-panel" id="rl-sched"><div class="nha-loader"><div class="nha-spinner-sm"></div> Loading…</div></div>
    </div>

    <!-- ── PRINT / EXPORT (the schedule, and each tax's alphalist) — same menu and preview as the Trial Balance: PDF (rendered by the server) or Excel, then Print / Download ── -->
    <div id="rl-x-menu" role="menu" class="nha-pop no-print" style="display:none;">
        <button type="button" role="menuitem" class="nha-pop-item" data-format="pdf"><strong>PDF</strong><small>Preview, then print or download</small></button>
        <button type="button" role="menuitem" class="nha-pop-item" data-format="xlsx"><strong>Excel</strong><small>Preview, then download (.xlsx)</small></button>
    </div>
    <div id="rl-x-overlay" class="nha-overlay no-print">
        <div class="nha-modal nha-modal-xl" role="dialog" aria-modal="true" aria-labelledby="rl-x-title">
            <div class="nha-modal-hdr">
                <h3 class="nha-modal-title" id="rl-x-title">Remittance List</h3>
                <button type="button" class="nha-modal-close" id="rl-x-close" aria-label="Close">&times;</button>
            </div>
            <div class="nha-modal-body">
                <div class="nha-xp-bar">
                    <span class="nha-xp-info" id="rl-x-info"></span>
                    <span class="nha-xp-actions">
                        <button type="button" class="nha-btn nha-btn-outline" id="rl-x-print" disabled>Print</button>
                        <button type="button" class="nha-btn nha-btn-primary" id="rl-x-download" disabled>Download</button>
                    </span>
                </div>
                <div class="nha-xp-stage">
                    <div class="nha-xp-msg" id="rl-x-msg">Loading preview&hellip;</div>
                    <iframe class="nha-xp-frame" id="rl-x-frame" title="PDF preview" hidden></iframe>
                    <div class="nha-xp-sheet" id="rl-x-sheet" hidden></div>
                </div>
                <div class="nha-xp-err" id="rl-x-err" role="alert" hidden></div>
            </div>
        </div>
    </div>

    <!-- ── BIR FORM PREVIEW — the form number of a tax (0619-E) opens its Excel sheet; Download saves the .xlsx ── -->
    <div id="rl-fx-overlay" class="nha-overlay no-print">
        <div class="nha-modal nha-modal-xl" role="dialog" aria-modal="true" aria-labelledby="rl-fx-title">
            <div class="nha-modal-hdr">
                <h3 class="nha-modal-title" id="rl-fx-title">BIR Form</h3>
                <button type="button" class="nha-modal-close" id="rl-fx-close" aria-label="Close">&times;</button>
            </div>
            <div class="nha-modal-body">
                <div class="rlx-bar">
                    <span class="rlx-info" id="rl-fx-info"></span>
                    <button type="button" class="nha-btn nha-btn-primary" id="rl-fx-download" disabled>Download Excel</button>
                </div>
                <div class="rlx-stage">
                    <div class="rlx-msg" id="rl-fx-msg">Loading preview&hellip;</div>
                    <div class="rlx-sheet" id="rl-fx-sheet" hidden></div>
                </div>
                <div class="rlx-err" id="rl-fx-err" role="alert" hidden></div>
            </div>
        </div>
    </div>

</div><!-- /#rl-root -->

<?php
include __DIR__ . '/voucher/form.php';   // the DV form modal — "Create DV" opens it filled in (vf_openForDvRemit); it calls window.vf_onSaved after saving.
include_once __DIR__ . '/readone/print-preview-readone.php';   // the shared print preview — the month's BIR 0619-E (rl_birFormBtn())
                                          // Besides it and the BIR form preview above, no other modal: "View" (and a DV number) goes to the Voucher page, which opens that DV on its own
                                          // (?dv=<id>) — where the DV is submitted, forwarded, returned or released.
?>

<script src="https://cdnjs.cloudflare.com/ajax/libs/exceljs/4.4.0/exceljs.min.js"></script>
<script>
/* ══════════════════════════════════════════════════════════════
   REMITTANCE LIST (DEDUCTIONS)   prefix: rl_
═══════════════════════════════════════════════════════════════ */

const RL_API     = <?= json_encode($_rl_api) ?> + '/remittance-list';
const RL_VOUCHER = <?= json_encode(GetUrl('Voucher')) ?>; // ?dv=<dv_id> opens that voucher's view — every DV number on this page links there

// the taxes a remittance DV pays, in the order the summary lists them, and the BIR form each one is remitted with.
// (Penalty tax is not one of them: it stays on its voucher's Section C.) A form is a function of the month's place in its quarter (1, 2 or 3):
// the 3rd month's EWT goes on the quarterly 1601-EQ instead of the monthly 0619-E.
// The keys are the line's `form_key` (RemittanceListService::formKey()): a withholding-VAT or percentage-tax ATC line is not EWT, whatever type the list files it under.
const RL_TAX  = { VAT: 'Withholding VAT', PT: 'Percentage Tax', EWT: 'EWT' };   // the workbook's order (SUMMARY: 1600VAT, 1600PT, 0619E; sheets GMP VAT, GMP PT, EWT)
const RL_FORM = { EWT: q => q === 3 ? '1601-EQ' : '0619-E', VAT: () => '1600-VT', PT: () => '1600-PT' };
// the signatories printed under the alphalist (the workbook's PREPARED BY / REVIEWED BY / CERTIFIED CORRECT) — the titles are fixed, the names are typed and remembered in this browser
const RL_SIGN = [
    { key: 'prepared',  label: 'Prepared by',       title: 'Chief Corporate Accountant A' },
    { key: 'reviewed',  label: 'Reviewed by',       title: 'Division Manager A, Disbursement Control Division' },
    { key: 'certified', label: 'Certified correct', title: 'Department Manager A, Accounting Department' },
];

// The BIR forms that open when their number is clicked in the summary, and the shared print preview's type for each (prp_open, print-preview-readone.php).
// A form that is not here has no generator yet — its number is plain muted text with a "Not available yet" tooltip: 0619-F and 1601-FQ (the final withholding tax
// returns — no template or generator exists, not even in the old ACCOUNTING project). 1601-C is ready for when the summary has a compensation row. 1601-EQ and 1600-VT were ported from the old ACCOUNTING project's templates (Bir1601eqPrintService, Bir1600vtPrintService).
const RL_FORM_PRINT = { '0619-E': 'BIR0619E', '1601-EQ': 'BIR1601EQ', '1600-VT': 'BIR1600VT', '1600-PT': 'BIR1600PT', '1601-C': 'BIR1601C' };

// The BIR forms that have a sheet: click the form number in the summary to preview it as Excel (rl_openForm) and download the .xlsx. The rows come from
// the database for the month on the page (`source` = GET remittance-list/<source>?period=, RemittanceListService::fetchEwtAtcSheet()): only the ATC codes of
// the EWT lines on the remit list, with their wording and rate from fims.atc_codes — each row {individual, non_individual, nature, rate}, a null code =
// none for that kind of payee. A form missing here is just shown as text.
const RL_FORM_SHEET = {
    '0619-E': {
        title:  'BIR Form 0619-E and 1601-EQ — Expanded Withholding Tax',
        about:  'Expanded Withholding Tax — ATC codes and rates',
        file:   'BIR-Form-0619-E',
        head:   ['Individual', 'Non-Individual', 'Nature of Payment', 'Rate'],
        source: 'atc-codes',
        enabled: false,   // not clickable yet — the form number is plain text until this is switched on (the preview below is finished and waiting)
    },
};

const RL_MONTHS = ['January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'];

let rl_periods = [];     // every month that has BIR tax withheld, newest first — the Year filter lists their years (the Month filter always has all twelve)
let rl_period  = '';     // the selected month, 'YYYY-MM'
let rl_sum     = {};     // the month's summary (GET summary)
let rl_lines   = [];     // every tax line of the month's released vouchers — still to remit or already in the DV (GET taxes?scope=ALL)
let rl_bd      = {};     // the same lines by ATC code, flat, for the rows under each tax: { EWT|VAT|PT: { rows, base, amount } } (GET tax-rows)
let rl_expanded = new Set(['EWT']);   // the taxes whose ATC rows are open in the summary (EWT starts open, like the workbook's SUMMARY)
let rl_tab     = 1;      // 1 Summary · 2 Schedule by fund
let rl_sched   = { key: '', data: null, closed: new Set() };   // tab 2: the loaded schedule (key = month|tax) and the funds the user folded
let rl_alphas  = {};     // the alphalist of each open tax: { EWT|VAT|PT: { loading } | { data } | { error } } — loaded when the tax is opened, dropped when the month changes
let rl_alphaOn = new Set();   // the taxes whose alphalist is shown (the checkbox on its bar); closed by default — the ATC lines alone are the summary
let rl_alpha   = { key: '', data: null };                      // the alphalist being printed / exported (set by the Print / Export button of its tax)

const $rl = id => document.getElementById(id);

function rl_authFetch(url, opts = {}) {
    const headers = { ...(opts.headers || {}) };
    const t = window.ew && window.ew.API_JWT_TOKEN;
    if (t) headers['X-Authorization'] = 'Bearer ' + t;
    return fetch(url, { credentials: 'same-origin', ...opts, headers });
}

async function rl_getJson(path, params) {
    const res = await rl_authFetch(`${RL_API}/${path}?${new URLSearchParams(params)}`);
    if (!res.ok) throw new Error('HTTP ' + res.status);
    const json = await res.json();
    if (!json.success) throw new Error(json.message || 'Request failed.');
    return json;
}

async function rl_boot() {
    await rl_loadPeriods();   // opens on the current month
    rl_bindEvents();
    rl_load();
}
if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', rl_boot);
else rl_boot();

function rl_bindEvents() {
    $rl('rl-refresh')?.addEventListener('click', async () => { await rl_loadPeriods(); rl_load(); });
    $rl('rl-filter-year')?.addEventListener('change', () => { rl_fillMonths(); rl_changed(); });
    $rl('rl-filter-period')?.addEventListener('change', rl_changed);
    // a tax row opens / closes its lines (a link inside the lines — a DV number — just follows its href; the form number opens the form's preview)
    const tbody = $rl('rl-tbody');
    tbody?.addEventListener('click', e => {
        const ex = e.target.closest('.rl-a-export');   // Print / Export of a tax's alphalist
        if (ex) { rl_alphaExport(e, ex.dataset.tax, ex); return; }
        const form = e.target.closest('.rl-form-link');   // the form number: opens the form and never opens / closes the row
        if (form) { if (form.dataset.type) rl_previewForm(form.dataset.type); return; }
        if (e.target.closest('a')) return;
        const tr = e.target.closest('tr.rl-clickable');
        if (tr) rl_toggleTax(tr.dataset.tax);
    });
    tbody?.addEventListener('change', e => {   // the checkbox of a tax's alphalist: show / hide the whole alphalist
        const cb = e.target.closest('.rl-al-toggle');
        if (!cb) return;
        const k = cb.dataset.tax;
        if (cb.checked) rl_alphaOn.add(k); else rl_alphaOn.delete(k);
        rl_renderList();
        tbody.querySelector(`.rl-al-toggle[data-tax="${k}"]`)?.focus();
    });
    tbody?.addEventListener('keydown', e => {
        if (e.key !== 'Enter' && e.key !== ' ') return;
        const tr = e.target.closest('tr.rl-clickable');
        if (tr && e.target === tr) { e.preventDefault(); rl_toggleTax(tr.dataset.tax, true); }
    });
    // the tabs, and the controls of the schedule
    document.querySelectorAll('#rl-root .rl-tab').forEach(b => b.addEventListener('click', () => rl_setTab(Number(b.dataset.tab))));
    $rl('rl-s-tax')?.addEventListener('change', rl_loadSchedule);
    $rl('rl-s-fund')?.addEventListener('change', rl_renderSchedule);
    $rl('rl-s-export')?.addEventListener('click', e => rl_xToggle(e, 's'));
    rl_xBind();
    $rl('rl-sched')?.addEventListener('click', e => {   // a fund's header row folds / unfolds its lines
        const tr = e.target.closest('tr.rl-fund');
        if (!tr) return;
        const k = tr.dataset.fund;
        if (rl_sched.closed.has(k)) rl_sched.closed.delete(k); else rl_sched.closed.add(k);
        rl_renderSchedule();
    });
    // the BIR form preview
    $rl('rl-fx-close')?.addEventListener('click', rl_closeForm);
    $rl('rl-fx-overlay')?.addEventListener('click', e => { if (e.target === e.currentTarget) rl_closeForm(); });
    $rl('rl-fx-download')?.addEventListener('click', rl_downloadForm);
    document.addEventListener('keydown', e => {
        if (e.key === 'Escape' && $rl('rl-fx-overlay').classList.contains('open')) { e.preventDefault(); rl_closeForm(); }
    });
}

/* A different month was chosen: the summary's taxes go back to their default (EWT open) and the schedule and the alphalists are loaded afresh. */
function rl_changed() { rl_expanded = new Set(['EWT']); rl_sched = { key: '', data: null, closed: new Set() }; rl_load(); }

/* ── Tabs ──────────────────────────────────────────────────── */
function rl_setTab(n) {
    rl_tab = n;
    document.querySelectorAll('#rl-root .rl-tab').forEach(b => {
        const on = Number(b.dataset.tab) === n;
        b.classList.toggle('active', on);
        b.setAttribute('aria-selected', on ? 'true' : 'false');
    });
    [1, 2].forEach(i => { $rl('rl-tab-' + i).hidden = i !== n; });
    rl_loadTab();
}

/* Tab 1 is loaded with the month (rl_load); the schedule (tab 2) only when it is looked at, and again only when the month / tax choice changed. */
function rl_loadTab() {
    if (rl_tab === 2) rl_loadSchedule();
}

/* The tax picker of the schedule (tab 2): each tax with its BIR form for the month on the page (EWT is 0619-E, or 1601-EQ in a quarter's last month). */
function rl_fillTaxSelects() {
    const q = ((Number(String(rl_period).slice(5)) - 1) % 3) + 1;
    ['rl-s-tax'].forEach(id => {
        const sel = $rl(id);
        const keep = sel.value;
        sel.innerHTML = ['VAT', 'PT', 'EWT'].map(k => `<option value="${k}">${rl_esc(RL_TAX[k])} · ${rl_esc(RL_FORM[k](q))}</option>`).join('');
        sel.value = keep || 'VAT';
    });
}

/* Year, then month. The Month filter is fixed: January to December of the chosen year (the month is the date of the voucher's check), opening on the current
   month; a month without any tax just reads "no tax withheld". `periods` (every month that has BIR tax withheld) only decides the Year filter: the
   years that have taxes, newest first, plus the current year — no "all years". A selection that is still there stays; a new year keeps the same month. */
async function rl_loadPeriods() {
    try {
        rl_periods = (await rl_getJson('periods', {})).data ?? [];
    } catch (e) {
        rl_periods = [];
        rl_toast('Months: ' + e.message, 'error');
    }
    const thisYear = String(new Date().getFullYear());
    const ySel  = $rl('rl-filter-year');
    const keep  = ySel.value;
    const years = [...new Set([thisYear, ...rl_periods.map(p => p.period.slice(0, 4))])].sort().reverse();
    ySel.innerHTML = years.map(y => `<option value="${rl_esc(y)}">${rl_esc(y)}</option>`).join('');
    ySel.value = years.includes(keep) ? keep : thisYear;
    rl_fillMonths();
}

function rl_fillMonths() {
    const mSel  = $rl('rl-filter-period');
    const year  = $rl('rl-filter-year').value;
    const month = mSel.value ? mSel.value.slice(5) : String(new Date().getMonth() + 1).padStart(2, '0');   // first load: the current month
    mSel.innerHTML = RL_MONTHS.map((name, i) => `<option value="${rl_esc(year)}-${String(i + 1).padStart(2, '0')}">${name}</option>`).join('');
    mSel.value = `${year}-${month}`;
}

/* ── Load ──────────────────────────────────────────────────── */
async function rl_load() {
    rl_period = $rl('rl-filter-period').value;
    rl_hideError();
    rl_fillTaxSelects();
    rl_alphas = {}; rl_alpha = { key: '', data: null };   // the month's figures are read again (Refresh too): the alphalists with them
    if (!rl_period) { rl_sum = {}; rl_lines = []; rl_bd = {}; rl_renderAll(); return; }
    window.PagePreloader?.show();
    try {
        const [sum, lines, bd] = await Promise.all([
            rl_getJson('summary', { period: rl_period }),
            rl_getJson('taxes', { period: rl_period, scope: 'ALL' }),   // not just what is still to remit: the summary must not change when the DV is submitted
            rl_getJson('tax-rows', { period: rl_period }),
        ]);
        rl_sum   = sum.data ?? {};
        rl_lines = lines.data ?? [];
        rl_bd    = bd.data ?? {};
    } catch (e) {
        rl_sum = {}; rl_lines = []; rl_bd = {};
        rl_showError('Could not load the data: ' + e.message);
    } finally {
        window.PagePreloader?.hide();
    }
    rl_renderAll();
    rl_sched.key = '';   // the month's figures were just reloaded (Refresh too): the schedule reads them again
    rl_loadTab();
}

function rl_renderAll() {
    rl_renderSummary();
    $rl('rl-pane').style.display = rl_period && Object.keys(rl_sum).length ? '' : 'none';
    rl_renderList();
}

/* ── 1. What will be paid to BIR ───────────────────────────── */
/* The total the next DV pays, per tax, and the ONE "Create DV" button. It opens the new-DV FORM right here (the Voucher page's own, included below)
   filled in: claimant BIR, the month's total, the breakdown by tax and rate, entry Dr the liabilities / Cr Accounts Payable, with the voucher-by-voucher
   schedule. Accounting reviews it and saves it as a draft or submits it (straight to Accounting — there is no FMD step); saving creates the DV and
   links the month's released vouchers, then this page reloads (the summary stays as it was; Create DV becomes View, with the DV's number and status under the total). */
function rl_remit() {
    if (rl_sum.can_create === false) { rl_toast('Only Accounting Department staff can create the remittance DV.', 'warning'); return; }
    if (!rl_period) { rl_toast('Choose a month first — one remittance DV pays one month.', 'warning'); return; }
    if (typeof vf_openForDvRemit !== 'function') { rl_toast('The voucher form is not available on this page.', 'error'); return; }
    vf_openForDvRemit(rl_period);
}

// the voucher form's hooks: it reports a successful save here and borrows this page's toast for its warnings
window.vf_onSaved = (data, message) => {
    rl_toast(message || 'Remittance DV saved.', 'success');
    rl_loadPeriods().then(rl_load);
};
window.vl_toast = (msg, type) => rl_toast(msg, type);

function rl_renderSummary() {
    const box = $rl('rl-summary');
    const s = rl_sum;
    if (!rl_period || !Object.keys(s).length) {
        box.innerHTML = `<div class="rl-empty"><strong>No taxes to remit yet</strong>Choose a month. Taxes appear here once a voucher with a withholding tax or withholding VAT is approved.</div>`;
        return;
    }
    const dvs   = s.dvs || [];                                  // the month's remittance DV (one per month; View opens it on the Voucher page)
    const ready = Number(s.ready) || 0;                         // released, in no DV yet
    // the month's released taxes whether or not the DV has taken them — exactly what the summary below lists, so the page looks the same before and after the DV is made
    const total = ready + (Number(s.in_dv) || 0) + (Number(s.remitted) || 0);
    const nv    = Math.max(0, (Number(s.vouchers) || 0) - (Number(s.withheld_vouchers) || 0));   // released vouchers
    const nw    = Number(s.withheld_vouchers) || 0;

    const subs = [];
    if (dvs.length) {
        dvs.forEach(v => subs.push(`DV ${v.dv_no} · ${rl_dvStageLabel(v.status)}`));
        if (ready > 0) subs.push(`${rl_peso(ready)} released after the DV was made is not in it`);
    } else if (ready > 0) subs.push(`${nv} released voucher${nv === 1 ? '' : 's'} · every tax, every vendor, in one DV`);
    else if (Number(s.withheld) > 0) subs.push('Nothing has been released yet.');
    else if (!(Number(s.vouchers) > 0)) subs.push('No tax was withheld in ' + s.period_label + '.');

    // With a DV for the month the button is View (it opens that DV on the Voucher page); without one it is Create DV — Accounting's (server-enforced), so
    // everyone else with access to this page just reads it
    const act = dvs.length
        ? dvs.map(v => `<button type="button" class="nha-btn nha-btn-primary" onclick="rl_viewDv(${Number(v.dv_id)}, '${rl_esc(v.status)}')"
                title="${rl_canEditDv(v.status) ? 'Open remittance DV ' + rl_esc(v.dv_no) + ' on the Voucher page, ready to edit — it is still a draft' : 'Open remittance DV ' + rl_esc(v.dv_no) + ' on the Voucher page'}">${dvs.length > 1 ? 'View ' + rl_esc(v.dv_no) : 'View'}</button>`).join('')
        : s.can_create === false
            ? '<p class="rl-sub" style="max-width:260px;text-align:right;margin:0;">Only Accounting Department staff can create the remittance DV.</p>'
            : `<button type="button" class="nha-btn nha-btn-primary" onclick="rl_remit()" ${s.can_remit ? '' : 'disabled'}
                title="${s.can_remit ? 'Prepare the one DV that pays BIR every tax listed below for ' + rl_esc(s.period_label) : 'Needs released vouchers whose taxes are not in a remittance DV yet'}">Create DV</button>`;

    const top = `<div class="rl-sum-top">
        <div><div class="rl-lbl">${total > 0 ? 'To remit to BIR' : 'Nothing to remit'} — ${rl_esc(s.period_label)}</div>
            <div class="rl-sum-amt${total > 0 ? '' : ' none'}">${rl_peso(total)}</div>
            ${subs.map(t => `<div class="rl-sub">${rl_esc(t)}</div>`).join('')}</div>
        <div class="rl-sum-act no-print">${act}${rl_birFormBtn()}</div></div>`;

    const wait = Number(s.withheld) > 0
        ? `<div class="rl-wait">${rl_peso(s.withheld)} from ${nw} voucher${nw === 1 ? ' is' : 's are'} not released yet, so ${nw === 1 ? 'it is' : 'they are'} not in ${dvs.length ? 'the' : 'this'} DV.${dvs.length ? '' : ` A follow-up DV can pay ${nw === 1 ? 'it' : 'them'} once released.`}</div>` : '';

    // one card per tax (the workbook's SUMMARY totals): they add up to the big number — Penalty Tax is not part of the remittance
    const q = rl_quarterMonth();
    const cards = Object.keys(RL_TAX).filter(k => rl_bd[k]).map(k => {
        return `<div class="rl-card"><div class="rl-card-h"><span>${rl_esc(RL_TAX[k])}</span><span class="rl-chip">${rl_esc(RL_FORM[k](q))}</span></div>
            <div class="rl-card-v">${rl_peso(rl_bd[k].amount)}</div></div>`;
    }).join('');

    box.innerHTML = top + (cards ? `<div class="rl-cards">${cards}</div>` : '') + wait;
}

/* The month's place in its quarter: 1, 2 or 3 (the 3rd month's EWT goes on the quarterly 1601-EQ instead of the monthly 0619-E). */
function rl_quarterMonth() { return ((Number(String(rl_period).slice(5)) - 1) % 3) + 1; }

/* The month's official BIR return beside View (the shared print preview — Edit Form, then Download PDF; print-preview-readone.php, included below):
   0619-E for the EWT of the 1st / 2nd month of a quarter (the 3rd month's EWT goes on the quarterly 1601-EQ) — shown when the month has EWT.
   (1600-PT has no button here: it is not on this card.) */
function rl_birFormBtn() {
    const [y, m] = String(rl_period).split('-').map(Number);
    if (!y || !m || typeof prp_open !== 'function') return '';
    const btn = (type, label, title) => `<button type="button" class="nha-btn nha-btn-outline" style="margin-left:8px;" onclick="prp_open({ fiscal_yr: ${y}, month: ${m} }, { type: '${type}' })"
        title="${rl_esc(title)} — ${rl_esc(rl_sum.period_label)}">${label}</button>`;
    const ewt = (rl_lines || []).filter(l => l.form_key === 'EWT').reduce((a, l) => a + (Number(l.amount) || 0), 0);   // not a withholding VAT / percentage tax line: those are not on the 0619-E
    // BIR 1604-E — the annual return of the whole year's EWT (Bir1604ePrintService), offered from any month of that year
    const annual = `<button type="button" class="nha-btn nha-btn-outline" style="margin-left:8px;" onclick="prp_open({ fiscal_yr: ${y} }, { type: 'BIR1604E' })"
        title="BIR Form 1604-E — the annual information return of the EWT withheld in ${y}, with the alphalist of payees">BIR 1604-E</button>`;
    return (ewt > 0 && m % 3 !== 0 ? btn('BIR0619E', 'BIR 0619-E', 'BIR Form 0619-E — the monthly remittance form of the EWT withheld') : '') + annual;
}

/* ── 2. The lists ──────────────────────────────────────────── */
/* The summary of taxes withheld: one row per tax — Tax Type · BIR Form · Amount (the month's released vouchers, in the DV or not yet). A tax that has lines opens them
   underneath when its row is clicked: the BIR form's own table — one row per ATC code (EWT: an individual's code beside a non-individual's), with the rate,
   tax base and tax withheld, and the total (GET remittance-list/breakdown). Only the taxes that have lines in the
   month are listed — a tax with nothing to remit has no row. With no lines at all the table gives way to the message saying why. */
function rl_renderList() {
    const lines = rl_lines.filter(l => l.form_key in RL_TAX);   // only the taxes this page lists — the count below must match the rows
    const bare  = !lines.length;   // nothing to list: just the message, no title or column headers
    $rl('rl-toolbar').style.display = bare ? 'none' : '';
    const nv = new Set(lines.map(l => l.dv_id)).size;
    $rl('rl-count').textContent = lines.length ? `${lines.length} line${lines.length === 1 ? '' : 's'} · ${nv} voucher${nv === 1 ? '' : 's'}` : '';

    // The workbook's SUMMARY sheet: BIR REMITTANCE · month, then per tax ATC · RATE · TAX BASE · TAX
    $rl('rl-title').textContent = 'BIR REMITTANCE' + (rl_sum.period_label ? ' — ' + rl_sum.period_label.toUpperCase() : '');
    $rl('rl-thead').innerHTML = bare ? '' : '<tr><th>ATC</th><th class="text-end">RATE</th><th class="text-end">TAX BASE</th><th class="text-end">TAX</th></tr>';
    const tbody = $rl('rl-tbody');
    if (bare) {
        tbody.innerHTML = `<tr><td colspan="4"><div class="rl-empty">${rl_emptyText()}</div></td></tr>`;
        return;
    }
    const q = rl_quarterMonth();
    const groups = {};
    lines.forEach(l => {
        const g = groups[l.form_key] ??= { rows: [], sum: 0 };
        g.rows.push(l);
        g.sum += Number(l.amount) || 0;
    });
    tbody.innerHTML = Object.keys(RL_TAX).filter(k => groups[k]).map(k => {   // the taxes that have lines, in the order of RL_TAX
        const g = groups[k];
        const open = rl_expanded.has(k);
        return `<tr class="rl-tax rl-clickable" data-tax="${k}" tabindex="0" role="button" aria-expanded="${open}" title="${open ? 'Hide' : 'Show'} the ATC codes of this tax">
                <td style="font-weight:600;"><span class="rl-chev${open ? ' open' : ''}" aria-hidden="true">&#9656;</span>${rl_esc(RL_TAX[k])} <span class="nha-mono" style="margin-left:6px;">${rl_formCell(RL_FORM[k](q))}</span></td>
                <td></td>${rl_sumAmts(rl_bd[k], g.sum, true)}
            </tr>` + (open ? rl_atcRows(k, q) + rl_alphaRow(k, q, g.sum) : '');
    }).join('');
    Object.keys(groups).forEach(k => { if (rl_expanded.has(k) && !rl_alphas[k]) rl_loadAlpha(k); });   // an open tax reads its alphalist (once)
}

/* The amount cells of a summary row: TAX BASE and TAX. `t` = { base, amount }; `fallbackAmount` stands in for the tax when there is no breakdown. */
function rl_sumAmts(t, fallbackAmount, bold) {
    const b = Number(t?.base) || 0, a = t ? Number(t.amount) || 0 : fallbackAmount;
    return `<td class="text-end nha-mono">${rl_amt(b)}</td><td class="text-end nha-mono"${bold ? ' style="font-weight:700;"' : ''}>${rl_amt(a)}</td>`;
}

/* A tax's ATC lines, opened under the tax as the BIR form's own small table: ATC · Nature of payment · Rate shown in BIR form · Tax base · Tax withheld, in rate order.
   (The tax's total is the figure on the tax's own row above.) */
function rl_atcRows(k, q) {
    const bd = rl_bd[k];
    if (!bd || !(bd.rows || []).length) return '';
    const rows = bd.rows.map(r => `<tr>
            <td><span class="nha-mono" style="font-weight:600;font-size:inherit;">${rl_esc(r.atc_code) || '—'}</span></td>
            <td>${rl_esc(r.nature)}</td>
            <td>${rl_rate(r.rate)}</td>${rl_sumAmts(r, r.amount, false)}</tr>`).join('');
    return `<tr class="rl-atc-open"><td colspan="4"><table class="rl-atc-tbl">
        <colgroup><col style="width:13%"><col><col style="width:20%"><col style="width:15%"><col style="width:15%"></colgroup>
        <tr><th>ATC</th><th>Nature of payment</th><th>Rate shown in BIR form</th><th class="text-end">Tax base</th><th class="text-end">Tax withheld</th></tr>${rows}
        </table></td></tr>`;
}

/* Open / close a tax's lines. From the keyboard the row has just been rebuilt, so it gets the focus back. */
function rl_toggleTax(key, refocus) {
    if (!(key in RL_TAX)) return;
    if (rl_expanded.has(key)) rl_expanded.delete(key); else rl_expanded.add(key);
    rl_renderList();
    if (refocus) $rl('rl-tbody').querySelector(`tr[data-tax="${key}"]`)?.focus();
}

/* The BIR Form cell: the form number is the link — it opens that BIR form for the month on the page (the shared print preview). Only a form with a generator
   (RL_FORM_PRINT, and a print type the shared preview knows — prp_open would otherwise fall back to the CBA) is a link; the others are plain muted text with a tooltip. */
function rl_formCell(form) {
    const type = RL_FORM_PRINT[form];
    const ready = type && typeof prp_open === 'function' && typeof PRP_TYPES !== 'undefined' && PRP_TYPES[type];
    return ready
        ? `<button type="button" class="rl-form-link" data-type="${rl_esc(type)}" title="Open BIR Form ${rl_esc(form)} — ${rl_esc(rl_sum.period_label || rl_period)}">${rl_esc(form)}</button>`
        : `<span class="rl-form-na" title="Not available yet">${rl_esc(form)}</span>`;
}

function rl_previewForm(type) {
    const [y, m] = String(rl_period).split('-').map(Number);
    if (!y || !m || typeof prp_open !== 'function') return;
    prp_open({ fiscal_yr: y, month: m }, { type });
}

/* ══════════════════════════════════════════════════════════════
   THE SCHEDULE BY FUND (tab 2) and the ALPHALIST (under each tax of the summary), laid out like the REMITTANCE LIST AND ALPHALIST workbook
   (sheets GMP VAT / GMP PT / EWT, and 1600 VT / 1600 PT / 0619 E). The month is the date of the voucher's check, as in the workbook (the DV date until a check is prepared).
═══════════════════════════════════════════════════════════════ */
const RL_AGENCY = { name: 'NATIONAL HOUSING AUTHORITY', address: 'Elliptical Road, Diliman, Quezon City' };
const RL_XLSX_TYPE = 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet';
const rl_seq = { s: 0, a: 0 };   // the newest request of each tab wins — an older answer arriving late is dropped

/* an amount cell: a figure, or a dash when there is none (the workbook's accounting format shows "-" for zero) */
function rl_amt(v) { return Number(v) ? rl_num(v) : '<span class="rl-dash">-</span>'; }
function rl_num(v) { return Number(v || 0).toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 }); }
function rl_date(iso) {
    const m = /^(\d{4})-(\d{2})-(\d{2})/.exec(iso || '');
    return m ? new Date(+m[1], +m[2] - 1, +m[3]).toLocaleDateString('en-PH', { month: 'short', day: 'numeric' }) : '';
}
function rl_signers() { try { return JSON.parse(localStorage.getItem('rl_signers') || '{}') || {}; } catch (_) { return {}; } }

/* The check's hand-over, as a chip on screen and as the workbook's words in the Excel file. */
function rl_handoverChip(h) {
    const d = rl_date(h.date);
    switch (h.state) {
        case 'handed':     return `<span class="rl-ho handed">Handed over${d ? ' · ' + d : ''}</span>`;
        case 'region':     return `<span class="rl-ho region">Via region${d ? ' · ' + d : ''}</span>`;
        case 'unclaimed':  return '<span class="rl-ho unclaimed">Unclaimed</span>';
        case 'unreleased': return '<span class="rl-ho unreleased">Unreleased</span>';
        default:           return '—';
    }
}
function rl_handoverText(h) {
    switch (h.state) {
        case 'handed':     return rl_date(h.date) || 'RELEASED';
        case 'region':     return 'RELEASED THRU REGION';
        case 'unclaimed':  return 'UNCLAIMED';
        case 'unreleased': return 'UNRELEASED';
        default:           return '';
    }
}

function rl_saveBlob(blob, filename) {
    const a = document.createElement('a');
    const url = URL.createObjectURL(blob);
    a.href = url;
    a.download = filename;
    document.body.appendChild(a);
    a.click();
    a.remove();
    setTimeout(() => URL.revokeObjectURL(url), 1000);
}

/* ── Print / Export (the schedule and each tax's alphalist): menu → preview → Print / Download, the way the Trial Balance page does it ─────────────────────────────
   PDF   — the server renders it (POST /print/rlist → PrintService 'RLIST', Dompdf: RemittanceListPrintService) from the data on screen; the preview IS that
           PDF, so Print and Download give exactly what is shown. Every fund is printed (the Fund filter is a view only), like the Excel file.
   Excel — built here with ExcelJS (rl_scheduleBook / rl_alphaBook); the preview draws that very workbook (rl_sheetHtml), so it cannot differ from the file. */
const RL_PRINT_API = RL_API.replace(/\/remittance-list$/, '') + '/print/rlist';
const rl_x = { kind: 's', format: 'pdf', seq: 0, file: null, url: null };   // kind: s = schedule (tab 2), a = alphalist (of a tax on the summary); file = { blob, filename } shown

function rl_xBind() {
    $rl('rl-x-menu')?.addEventListener('click', e => {
        e.stopPropagation();
        const item = e.target.closest('.nha-pop-item');
        if (!item) return;
        rl_xMenu(false);
        rl_xOpen(rl_x.kind, item.dataset.format);
    });
    document.addEventListener('click', () => rl_xMenu(false));
    window.addEventListener('scroll', () => rl_xMenu(false), true);
    window.addEventListener('resize', () => rl_xMenu(false));
    $rl('rl-x-close')?.addEventListener('click', rl_xClose);
    $rl('rl-x-overlay')?.addEventListener('click', e => { if (e.target === $rl('rl-x-overlay')) rl_xClose(); });
    $rl('rl-x-print')?.addEventListener('click', rl_xPrint);
    $rl('rl-x-download')?.addEventListener('click', rl_xDownload);
    document.addEventListener('keydown', e => {
        if (e.key === 'Escape' && $rl('rl-x-overlay').classList.contains('open')) { e.preventDefault(); rl_xClose(); }
    });
}

let rl_xBtn = null;   // the Print / Export button the menu was opened from
function rl_xToggle(e, kind, btn) {
    e.stopPropagation();
    const target = btn || e.currentTarget;
    const again = rl_xBtn === target && $rl('rl-x-menu').style.display !== 'none';   // a second click on the same button closes the menu
    rl_x.kind = kind;
    rl_xBtn = target;
    rl_xMenu(!again);
}
function rl_xMenu(open) {
    const menu = $rl('rl-x-menu'), btn = rl_xBtn;
    if (!menu) return;
    document.querySelectorAll('#rl-s-export, .rl-a-export').forEach(b => b.setAttribute('aria-expanded', 'false'));
    if (!open || !btn) { menu.style.display = 'none'; return; }
    menu.style.display = '';
    const r = btn.getBoundingClientRect(), w = menu.offsetWidth || 230, h = menu.offsetHeight || 90;
    menu.style.left = Math.max(8, Math.min(r.right - w, window.innerWidth - w - 8)) + 'px';
    menu.style.top  = (r.bottom + 6 + h > window.innerHeight ? Math.max(8, r.top - h - 6) : r.bottom + 6) + 'px';
    btn.setAttribute('aria-expanded', 'true');
}

/* What the server prints: the data on screen + the titles and the signatories' names. Each schedule line also carries the workbook's wording of its check hand-over. */
function rl_xPayload(kind) {
    const names = rl_signers();
    if (kind === 'a') {
        const d = rl_alpha.data;
        return { kind: 'alphalist', form: RL_FORM[d.tax](rl_quarterMonth()), tax: d.tax, tax_name: d.tax_name, period: d.period, period_label: d.period_label,
                 signers: names, agent: d.agent, rows: d.rows, total: d.total };
    }
    const d = rl_sched.data;
    return { kind: 'schedule', form: RL_FORM[d.tax](rl_quarterMonth()), tax: d.tax, tax_name: d.tax_name, period: d.period, period_label: d.period_label,
             signers: names, columns: d.columns,
             funds: d.funds.map(f => ({ ...f, lines: f.lines.map(l => ({ ...l, handover_text: rl_handoverText(l.handover) })) })) };
}

function rl_xState(msg, err) {
    $rl('rl-x-msg').hidden = !msg;
    if (msg) $rl('rl-x-msg').textContent = msg;
    $rl('rl-x-err').hidden = !err;
    if (err) $rl('rl-x-err').textContent = err;
}
function rl_xReady(on) { $rl('rl-x-print').disabled = $rl('rl-x-download').disabled = !on; }
function rl_xRelease() {
    if (rl_x.url) URL.revokeObjectURL(rl_x.url);
    rl_x.url = null; rl_x.file = null;
}

async function rl_xOpen(kind, format) {
    const d = kind === 'a' ? rl_alpha.data : rl_sched.data;
    if (!d) return;
    if (format === 'xlsx' && !window.ExcelJS) { rl_toast('The Excel library failed to load. Check your internet connection and reload.', 'error'); return; }
    const my = ++rl_x.seq;
    rl_xRelease();
    rl_x.kind = kind;
    rl_x.format = format === 'xlsx' ? 'xlsx' : 'pdf';
    const pdf = rl_x.format === 'pdf';
    $rl('rl-x-title').textContent = (kind === 'a' ? 'Alphalist — ' : 'Schedule of Internal Revenue Taxes Withheld — ') + (pdf ? 'PDF' : 'Excel');
    $rl('rl-x-info').textContent = `${d.tax_name} · ${RL_FORM[d.tax](rl_quarterMonth())} · ${d.period_label}`;
    $rl('rl-x-print').hidden = !pdf;                       // an Excel file is downloaded, not printed
    $rl('rl-x-download').textContent = pdf ? 'Download PDF' : 'Download Excel';
    rl_xReady(false);
    $rl('rl-x-frame').hidden = true; $rl('rl-x-frame').removeAttribute('src');
    $rl('rl-x-sheet').hidden = true; $rl('rl-x-sheet').innerHTML = '';
    rl_xState('Loading preview…', '');
    $rl('rl-x-overlay').classList.add('open');
    try {
        if (pdf) await rl_xLoadPdf(my, kind); else await rl_xLoadExcel(my, kind);
    } catch (e) {
        if (my !== rl_x.seq) return;                       // closed or reopened while loading
        rl_xState('The preview could not be loaded.', e.message);
    }
}

function rl_xClose() {
    rl_x.seq++;
    $rl('rl-x-overlay').classList.remove('open');
    $rl('rl-x-frame').hidden = true; $rl('rl-x-frame').removeAttribute('src');
    $rl('rl-x-sheet').innerHTML = '';
    rl_xRelease();
}

async function rl_xLoadPdf(my, kind) {
    const res = await rl_authFetch(RL_PRINT_API, {
        method: 'POST', headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify(Object.assign(rl_xPayload(kind), { format: 'pdf' })),
    });
    let json = null; try { json = await res.json(); } catch (e) { /* not JSON */ }
    if (!res.ok || !json || json.success === false) throw new Error((json && json.message) || ('HTTP ' + res.status));
    if (my !== rl_x.seq) return;
    const bin = atob(json.data), bytes = new Uint8Array(bin.length);
    for (let i = 0; i < bin.length; i++) bytes[i] = bin.charCodeAt(i);
    rl_x.file = { blob: new Blob([bytes], { type: json.mime || 'application/pdf' }), filename: json.filename || ((kind === 'a' ? 'Alphalist' : 'Schedule') + '.pdf') };
    rl_x.url  = URL.createObjectURL(rl_x.file.blob);
    $rl('rl-x-frame').src = rl_x.url + '#toolbar=0&navpanes=0';   // the viewer's own toolbar is hidden: Print / Download are above
    $rl('rl-x-frame').hidden = false;
    rl_xState('', '');
    rl_xReady(true);
}

async function rl_xLoadExcel(my, kind) {
    const book = kind === 'a' ? rl_alphaBook() : rl_scheduleBook();
    const buf = await book.wb.xlsx.writeBuffer();
    if (my !== rl_x.seq) return;
    rl_x.file = { blob: new Blob([buf], { type: RL_XLSX_TYPE }), filename: book.filename };
    $rl('rl-x-sheet').innerHTML = rl_sheetHtml(book.wb);
    $rl('rl-x-sheet').hidden = false;
    rl_xState('', '');
    rl_xReady(true);
}

/* Print the PDF shown in the preview; if the browser won't print from the frame, open it in a tab (its viewer prints). */
function rl_xPrint() {
    const frame = $rl('rl-x-frame');
    try {
        frame.contentWindow.focus();
        frame.contentWindow.print();
    } catch (e) {
        if (rl_x.url) window.open(rl_x.url, '_blank');
    }
}
function rl_xDownload() { if (rl_x.file) rl_saveBlob(rl_x.file.blob, rl_x.file.filename); }

/* The Excel preview: the first sheet of the workbook that Download saves, drawn as a spreadsheet (column letters, row numbers, merged cells, bold, borders, number formats). */
function rl_sheetHtml(wb) {
    const ws = wb.worksheets[0];
    const nCols = ws.columnCount, nRows = ws.rowCount;
    const letter = i => { let t = ''; while (i > 0) { const m = (i - 1) % 26; t = String.fromCharCode(65 + m) + t; i = Math.floor((i - 1) / 26); } return t; };
    const colNo = L => L.split('').reduce((n, ch) => n * 26 + ch.charCodeAt(0) - 64, 0);
    const span = {}, covered = new Set();   // 'r,c' of a merged range's top-left cell → { cs, rs }; every other cell of the range is covered
    (ws.model.merges || []).forEach(rg => {
        const m = /^([A-Z]+)(\d+):([A-Z]+)(\d+)$/.exec(rg);
        if (!m) return;
        const c1 = colNo(m[1]), r1 = +m[2], c2 = colNo(m[3]), r2 = +m[4];
        span[r1 + ',' + c1] = { cs: c2 - c1 + 1, rs: r2 - r1 + 1 };
        for (let r = r1; r <= r2; r++) for (let c = c1; c <= c2; c++) if (r !== r1 || c !== c1) covered.add(r + ',' + c);
    });
    const show = c => {
        let v = c.value;
        if (v === null || v === undefined || v === '') return '';
        if (typeof v === 'object' && v.richText) v = v.richText.map(t => t.text).join('');
        if (v instanceof Date) return rl_esc(v.toLocaleDateString('en-PH'));
        if (typeof v === 'number') {
            const f = c.numFmt || '';
            if (f.includes('%')) return (v * 100).toLocaleString('en-PH', { maximumFractionDigits: 2 }) + '%';
            if (v === 0 && f.includes('"-"')) return '-';
            if (f.includes('0.00')) return v.toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
            return String(v);
        }
        return rl_esc(String(v));
    };
    const edge = b => (b && b.style) ? (b.style === 'double' ? '3px double #000' : b.style === 'medium' ? '2px solid #000' : '1px solid #000') : '';
    let rows = '';
    for (let r = 1; r <= nRows; r++) {
        const row = ws.getRow(r);
        let cells = '';
        for (let c = 1; c <= nCols; c++) {
            if (ws.getColumn(c).hidden || covered.has(r + ',' + c)) continue;   // a hidden column is not drawn (as in Excel)
            const cell = row.getCell(c), sp = span[r + ',' + c];
            const st = [];
            if (cell.font && cell.font.bold) st.push('font-weight:700');
            const al = cell.alignment || {};
            if (al.horizontal) st.push('text-align:' + al.horizontal);
            if (al.vertical) st.push('vertical-align:' + (al.vertical === 'middle' ? 'middle' : al.vertical));
            const bd = cell.border || {};
            [['top', 'border-top'], ['bottom', 'border-bottom'], ['left', 'border-left'], ['right', 'border-right']].forEach(([k, css]) => { const e = edge(bd[k]); if (e) st.push(css + ':' + e); });
            const isNum = typeof cell.value === 'number' && !al.horizontal;
            cells += `<td${sp ? ` colspan="${sp.cs}" rowspan="${sp.rs}"` : ''}${isNum ? ' class="n"' : ''} style="${st.join(';')}">${show(cell)}</td>`;
        }
        rows += `<tr><td class="rn">${r}</td>${cells}</tr>`;
    }
    const cols = ['<col style="width:34px">'];
    const vis = [];
    for (let c = 1; c <= nCols; c++) if (!ws.getColumn(c).hidden) vis.push(c);
    vis.forEach(c => cols.push(`<col style="width:${Math.round(((ws.getColumn(c).width) || 10) * 7)}px">`));
    return `<table class="nha-xp-xl"><colgroup>${cols.join('')}</colgroup><thead><tr><th></th>${vis.map(c => `<th>${letter(c)}</th>`).join('')}</tr></thead><tbody>${rows}</tbody></table>`;
}

const rl_loaderHtml = '<div class="nha-loader"><div class="nha-spinner-sm"></div> Loading…</div>';
const rl_failHtml = (what, msg) => `<div class="rl-empty"><strong>Could not load the ${what}</strong>${rl_esc(msg)}</div>`;

/* ── Tab 2 · Schedule by fund ──────────────────────────────── */
async function rl_loadSchedule() {
    const box = $rl('rl-sched');
    if (!rl_period) { box.innerHTML = '<div class="rl-empty"><strong>Choose a month</strong></div>'; return; }
    const tax = $rl('rl-s-tax').value || 'VAT';
    const key = `${rl_period}|${tax}`;
    if (rl_sched.key === key && rl_sched.data) { rl_renderSchedule(); return; }
    const my = ++rl_seq.s;
    $rl('rl-s-export').disabled = true;
    box.innerHTML = rl_loaderHtml;
    try {
        const res = await rl_getJson('schedule', { period: rl_period, tax });
        if (my !== rl_seq.s) return;
        rl_sched = { key, data: res.data, closed: new Set() };
        const sel = $rl('rl-s-fund');
        const keep = sel.value;
        sel.innerHTML = '<option value="">All funds (' + res.data.funds.length + ')</option>'
            + res.data.funds.map(f => `<option value="${f.key}">${rl_esc(f.fund_name)}${f.account_no ? ' · ' + rl_esc(f.account_no) : ''}</option>`).join('');
        sel.value = [...sel.options].some(o => o.value === keep) ? keep : '';
        rl_renderSchedule();
    } catch (e) {
        if (my !== rl_seq.s) return;
        rl_sched.data = null;
        box.innerHTML = rl_failHtml('schedule', e.message);
    }
}

function rl_renderSchedule() {
    const d = rl_sched.data;
    const box = $rl('rl-sched');
    if (!d) return;
    const only = $rl('rl-s-fund').value;
    const funds = d.funds.filter(f => only === '' || String(f.key) === only);
    const form = RL_FORM[d.tax](rl_quarterMonth());
    const head = `<div class="rl-doc"><h3>Schedule of Internal Revenue Taxes Withheld</h3>
        <p>For the month of ${rl_esc(d.period_label)} · ${rl_esc(d.tax_name)} · ${rl_esc(form)} · grouped by fund and bank account, in check number order</p></div>`;
    const foot = '<div class="rl-foot">Fund = the bank account of the check. “OTHERS” holds the lines whose voucher has no check yet, or was paid without one. The month is the date of the voucher’s check (its DV date until a check is prepared).</div>';
    const on = funds.length > 0;
    $rl('rl-s-export').disabled = !on;
    if (!on) {
        box.innerHTML = head + `<div class="rl-empty"><strong>No ${rl_esc(d.tax_name)} withheld</strong>No released voucher dated ${rl_esc(d.period_label)} has ${rl_esc(d.tax_name)} to list.</div>` + foot;
        return;
    }
    // The workbook's columns, word for word: REFERENCE (DV/LV) · CHECK # · CONTRACTORS / SUPPLIERS · GROSS AMOUNT · one column per rate (or VAT code) · TOTAL
    const cols = d.columns;
    const colCells = (by) => cols.map(c => `<td class="text-end nha-mono">${rl_amt(by[c.key])}</td>`).join('');
    let body = '';
    const sum = { gross: 0, withheld: 0, count: 0, by: {} };
    funds.forEach(f => {
        const k = String(f.key);
        const open = !rl_sched.closed.has(k);
        sum.gross += f.gross; sum.withheld += f.withheld; sum.count += f.count;
        cols.forEach(c => { sum.by[c.key] = (sum.by[c.key] || 0) + (f.by_col[c.key] || 0); });
        body += `<tr class="rl-fund${f.is_others ? ' rl-others' : ''}" data-fund="${k}" title="${open ? 'Fold' : 'Show'} this fund's lines"><td colspan="3">
                <span class="rl-chev${open ? ' open' : ''}" aria-hidden="true">&#9656;</span><b>${f.is_others ? 'OTHERS (no check or bank account)' : rl_esc(f.fund_name)}</b>${f.account_no ? `<span class="rl-fund-acct">${rl_esc(f.account_no)}</span>` : ''}${f.bank_name ? `<span class="rl-fund-bank">${rl_esc(f.bank_name)}</span>` : ''}
                <span class="rl-sub" style="margin-left:8px;">${f.count} line${f.count === 1 ? '' : 's'}</span></td>
            <td class="text-end nha-mono"><b>${rl_amt(f.gross)}</b></td>${colCells(f.by_col)}<td class="text-end nha-mono"><b>${rl_amt(f.withheld)}</b></td></tr>`;
        if (!open) return;
        f.lines.forEach(l => {
            body += `<tr>
                <td class="nha-mono"><a href="${rl_esc(RL_VOUCHER)}?dv=${Number(l.dv_id)}" title="Open voucher ${rl_esc(l.dv_no)}">${rl_esc(l.dv_no)}</a></td>
                <td class="nha-mono">${rl_esc(l.check_no) || '—'}</td>
                <td class="rl-txt">${rl_esc(l.payee)}</td>
                <td class="text-end nha-mono">${rl_amt(l.gross)}</td>
                ${cols.map(c => `<td class="text-end nha-mono">${c.key === l.col ? rl_amt(l.withheld) : '<span class="rl-dash">-</span>'}</td>`).join('')}<td class="text-end nha-mono" style="font-weight:600;">${rl_amt(l.withheld)}</td></tr>`;
        });
    });
    body += `<tr class="rl-grand"><td colspan="3">${only ? 'Total shown' : 'Grand total'} · ${rl_esc(d.tax_name)} · ${rl_esc(form)} · ${sum.count} line${sum.count === 1 ? '' : 's'}</td>
        <td class="text-end nha-mono">${rl_amt(sum.gross)}</td>${colCells(sum.by)}<td class="text-end nha-mono">${rl_amt(sum.withheld)}</td></tr>`;
    const th = `<tr><th>REFERENCE (DV/LV)</th><th>CHECK #</th><th>CONTRACTORS / SUPPLIERS</th><th class="text-end">GROSS AMOUNT</th>${cols.map(c => `<th class="text-end">${rl_esc(c.label)}</th>`).join('')}<th class="text-end">TOTAL</th></tr>`;
    box.innerHTML = head + `<div class="nha-tbl-scroll"><table class="nha-tbl rl-sched"><thead>${th}</thead><tbody>${body}</tbody></table></div>` + foot;
}

/* The schedule as an Excel workbook (rl_scheduleBook — saved by the Print / Export preview) shaped like the workbook's GMP sheets: the agency heading, then per fund its bank / fund / account line, the column
   headings, the check-ordered lines and the fund's total; the grand total and the signatories at the end. Always every fund (the Fund filter is a view only). */
function rl_scheduleBook() {
    const d = rl_sched.data;
    const form = RL_FORM[d.tax](rl_quarterMonth());
    const cols = d.columns;
    const nc = 4 + cols.length + 1;
    const wb = new ExcelJS.Workbook();
    const ws = wb.addWorksheet((d.tax === 'EWT' ? 'EWT' : 'GMP ' + d.tax), { pageSetup: { paperSize: 9, orientation: 'landscape', fitToPage: true, fitToWidth: 1, fitToHeight: 0 } });
    ws.columns = [{ width: 18 }, { width: 11 }, { width: 40 }, { width: 18 }, ...cols.map(() => ({ width: 20 })), { width: 16 }];
    const MONEY = '_-* #,##0.00_-;\-* #,##0.00_-;_-* "-"??_-;_-@_-';   // the workbook's accounting format: a dash for zero
    const title = (text, bold, size) => {
        const r = ws.addRow([text]);
        ws.mergeCells(r.number, 1, r.number, nc);
        r.getCell(1).font = { bold, size: size || 11 };
        r.getCell(1).alignment = { horizontal: 'center' };
    };
    title(RL_AGENCY.name, true, 12);
    title(RL_AGENCY.address, false);
    ws.addRow([]);
    title(`SCHEDULE OF INTERNAL REVENUE TAXES WITHHELD — ${d.tax_name.toUpperCase()} · BIR FORM ${form}`, true);
    title('FOR THE MONTH OF ' + d.period_label.toUpperCase(), true);
    const money = (row, from, vals) => vals.forEach((v, i) => { const c = row.getCell(from + i); c.value = v || 0; c.numFmt = MONEY; c.alignment = { horizontal: 'right' }; });   // zero shows as "-"
    const totalRow = (label, gross, withheld, by) => {
        const r = ws.addRow([label]);
        ws.mergeCells(r.number, 1, r.number, 3);
        money(r, 4, [gross, ...cols.map(c => by[c.key] || 0), withheld]);
        r.eachCell(c => { c.font = { bold: true }; });
        return r;
    };
    const grand = { gross: 0, withheld: 0, by: {} };
    d.funds.forEach(f => {
        ws.addRow([]);
        const h = ws.addRow(['Fund:', f.is_others ? 'OTHERS' : f.fund_name, '', 'Bank Name:', f.bank_name]);
        const h2 = ws.addRow(['', '', '', 'Account No:', f.account_no]);
        [h, h2].forEach(r => r.eachCell(c => { c.font = { bold: true }; }));
        const hd = ws.addRow(['REFERENCE (DV/LV)', 'CHECK #', 'CONTRACTORS / SUPPLIERS', 'GROSS AMOUNT', ...cols.map(c => c.label), 'TOTAL']);
        hd.eachCell(c => { c.font = { bold: true }; c.alignment = { horizontal: 'center', vertical: 'middle', wrapText: true }; c.border = { bottom: { style: 'thin' } }; });
        f.lines.forEach(l => {
            const r = ws.addRow([l.dv_no, l.check_no, l.payee]);
            money(r, 4, [l.gross, ...cols.map(c => c.key === l.col ? l.withheld : 0), l.withheld]);
        });
        totalRow('TOTAL ' + (f.is_others ? 'OTHERS' : f.fund_name.toUpperCase()), f.gross, f.withheld, f.by_col);
        grand.gross += f.gross; grand.withheld += f.withheld;
        cols.forEach(c => { grand.by[c.key] = (grand.by[c.key] || 0) + (f.by_col[c.key] || 0); });
    });
    ws.addRow([]);
    totalRow('GRAND TOTAL', grand.gross, grand.withheld, grand.by);
    ws.addRow([]);
    const names = rl_signers();
    const sg = RL_SIGN.filter(s => s.key !== 'reviewed');   // the workbook's schedules are prepared by / certified correct
    ws.addRow([sg[0].label.toUpperCase() + ' :', '', '', sg[1].label.toUpperCase() + ' :']).eachCell(c => { c.font = { bold: true }; });
    ws.addRow([(names[sg[0].key] || '').toUpperCase(), '', '', (names[sg[1].key] || '').toUpperCase()]).eachCell(c => { c.font = { bold: true }; });
    ws.addRow([sg[0].title, '', '', sg[1].title]);
    return { wb, filename: `Schedule-${d.tax}-${d.period}.xlsx` };
}

/* ── The alphalist of a tax, under its ATC lines in the summary ─ */
async function rl_loadAlpha(k) {
    const st = rl_alphas[k] = { loading: true };
    try {
        const res = await rl_getJson('alphalist', { period: rl_period, tax: k });
        if (rl_alphas[k] !== st) return;   // the month changed meanwhile: this answer is for another month
        rl_alphas[k] = { data: res.data };
    } catch (e) {
        if (rl_alphas[k] !== st) return;
        rl_alphas[k] = { error: e.message };
    }
    rl_renderList();
}

/* Print / Export of one tax's alphalist: the menu prints / exports the alphalist of the tax whose button was clicked. */
function rl_alphaExport(e, tax, btn) {
    const d = rl_alphas[tax]?.data;
    if (!d) return;
    rl_alpha = { key: tax, data: d };
    rl_xToggle(e, 'a', btn);
}

/* The row under a tax's ATC lines: the alphalist of payees attached to that tax's BIR form. `taxTotal` = the tax on the summary row above — the alphalist's total must agree with it. */
function rl_alphaRow(k, q, taxTotal) {
    const st = rl_alphas[k];
    const inner = !st || st.loading ? rl_loaderHtml : st.error ? rl_failHtml('alphalist', st.error) : rl_alphaHtml(st.data, k, q, Number(rl_bd[k]?.amount ?? taxTotal) || 0);
    return `<tr class="rl-al-open"><td colspan="4">${inner}</td></tr>`;
}

function rl_alphaHtml(d, k, q, taxTotal) {
    const form = RL_FORM[d.tax](q);
    const diff = Math.round(((Number(d.total) || 0) - taxTotal) * 100) / 100;
    const tie = diff === 0
        ? `<span class="rl-al-tie ok">&#10003; Total agrees with the ${rl_esc(RL_TAX[k])} withheld above</span>`
        : `<span class="rl-al-tie bad">&#10007; Does not agree with the ${rl_esc(RL_TAX[k])} withheld above — alphalist ${rl_num(d.total)} vs ${rl_num(taxTotal)} (difference ${rl_num(diff)})</span>`;
    const on = d.rows.length > 0;
    const shown = rl_alphaOn.has(k);
    const bar = `<div class="rl-al-bar no-print"><label class="rl-al-chk"><input type="checkbox" class="rl-al-toggle" data-tax="${rl_esc(k)}"${shown ? ' checked' : ''}> Show alphalist of payees <small>· BIR Form ${rl_esc(form)}${on ? ' · ' + d.rows.length + ' row' + (d.rows.length === 1 ? '' : 's') : ''}</small></label>${on ? tie : ''}
        <button type="button" class="nha-btn nha-btn-outline rl-a-export" data-tax="${rl_esc(k)}" aria-haspopup="true" aria-expanded="false" title="Print or export this alphalist — PDF or Excel">Print / Export &#9662;</button></div>`;
    if (!shown) return bar;   // closed: just the bar (the tie-out and Print / Export stay)
    const head = `<div class="rl-doc"><h3>Attachment to BIR Form ${rl_esc(form)} · Alphabetical list of payees</h3>
        <p>Schedule II · Payees from whom taxes were withheld · For the month of ${rl_esc(d.period_label)}</p>
        <div class="rl-agent"><span>Withholding agent’s TIN: <b>${rl_esc(d.agent.tin) || '—'}</b></span><span>Withholding agent’s name: <b>${rl_esc(d.agent.name) || '—'}</b></span></div></div>`;
    const notes = [];
    if (d.missing_tin) notes.push(`${d.missing_tin} payee row${d.missing_tin === 1 ? ' has' : 's have'} no TIN — add it to the supplier master or the voucher before filing.`);
    if (d.missing_atc) notes.push(`${d.missing_atc} row${d.missing_atc === 1 ? ' has' : 's have'} no ATC code (a VAT deduction line records none), so goods and services cannot be told apart.`);
    const note = notes.map(n => `<div class="rl-note no-print">${rl_esc(n)}</div>`).join('');   // only the data problems (no TIN / no ATC) — they need fixing before filing
    if (!on) {
        return bar + head + `<div class="rl-empty"><strong>No ${rl_esc(d.tax_name)} withheld</strong>No released voucher dated ${rl_esc(d.period_label)} has ${rl_esc(d.tax_name)} to list.</div>` + note;
    }
    const body = d.rows.map(r => `<tr>
        <td class="rl-seq">${r.seq}</td><td class="nha-mono${r.missing_tin ? ' rl-miss' : ''}">${r.missing_tin ? 'No TIN' : rl_esc(r.tin)}</td><td class="rl-txt">${rl_esc(r.name)}</td>
        <td class="nha-mono${r.missing_atc ? ' rl-miss' : ''}">${r.atc_code ? rl_esc(r.atc_code) : '—'}</td><td class="rl-txt">${rl_esc(r.nature)}</td>
        <td class="text-end nha-mono">${rl_num(r.base)}</td><td class="text-end">${rl_rate(r.rate)}</td><td class="text-end nha-mono" style="font-weight:600;">${rl_num(r.amount)}</td></tr>`).join('');
    return bar + head + `<div class="nha-tbl-scroll"><table class="nha-tbl rl-sched rl-al">
        <thead><tr><th class="rl-seq">SEQ. NO.</th><th>TIN</th><th>INDIVIDUAL / CORPORATION</th><th>ATC</th><th>NATURE OF PAYMENT</th><th class="text-end">AMOUNT</th><th class="text-end">TAX RATE</th><th class="text-end rl-wraph">TAX REQUIRED TO BE WITHHELD</th></tr>
        <tr class="rl-colno">${[1, 2, 3, 4, 5, 6, 7, 8].map(n => `<th${n > 5 ? ' class="text-end"' : ''}>(${n})</th>`).join('')}</tr></thead>
        <tbody>${body}<tr class="rl-grand"><td colspan="7">Total tax required to be withheld · ${d.rows.length} row${d.rows.length === 1 ? '' : 's'} (${d.lines} voucher line${d.lines === 1 ? '' : 's'})</td><td class="text-end nha-mono">${rl_num(d.total)}</td></tr></tbody></table></div>`
        + note;
}

/* The alphalist as an Excel workbook (rl_alphaBook) shaped like the workbook's 1600 VT / 1600 PT / 0619 E sheets. */
function rl_alphaBook() {
    const d = rl_alpha.data;
    const form = RL_FORM[d.tax](rl_quarterMonth());
    const wb = new ExcelJS.Workbook();
    const ws = wb.addWorksheet(form.replace('-', ' ').slice(0, 31), { pageSetup: { paperSize: 9, orientation: 'portrait', fitToPage: true, fitToWidth: 1, fitToHeight: 0 } });
    ws.columns = [{ width: 6 }, { width: 18 }, { width: 46 }, { width: 8 }, { width: 44 }, { width: 16 }, { width: 8 }, { width: 16 }];
    const title = (text, bold) => { const r = ws.addRow([text]); ws.mergeCells(r.number, 1, r.number, 8); r.getCell(1).font = { bold }; r.getCell(1).alignment = { horizontal: 'center' }; };
    title(`ATTACHMENT TO BIR FORM ${form} - ALPHABETICAL LIST OF PAYEES`, true);
    title('FOR THE MONTH OF ' + d.period_label.toUpperCase(), true);
    ws.addRow([]);
    const ag = ws.addRow(['', `WITHHOLDING AGENT'S TIN : ${d.agent.tin}`, '', '', `WITHHOLDING AGENT'S NAME : ${d.agent.name}`]);
    ag.eachCell(c => { c.font = { bold: true }; });
    ws.addRow([]);
    ws.addRow(['SCHEDULE II', '', 'ALPHABETICAL LIST OF PAYEES FROM WHOM TAXES WERE WITHHELD']).eachCell(c => { c.font = { bold: true }; });
    const hd = ws.addRow(['SEQ. NO.', 'TIN', 'INDIVIDUAL / CORPORATION', 'ATC', 'NATURE OF PAYMENT', 'AMOUNT', 'TAX RATE', 'TAX REQUIRED TO BE WITHHELD']);
    hd.eachCell(c => { c.font = { bold: true }; c.alignment = { horizontal: 'center', vertical: 'middle', wrapText: true }; c.border = { top: { style: 'thin' }, bottom: { style: 'thin' } }; });
    const no = ws.addRow(['(1)', '(2)', '(3)', '(4)', '(5)', '(6)', '(7)', '(8)']);   // the workbook's column-number row
    no.eachCell(c => { c.alignment = { horizontal: 'center' }; });
    d.rows.forEach(r => {
        const x = ws.addRow([r.seq, r.tin, r.name, r.atc_code, r.nature.toUpperCase(), r.base, r.rate === null ? null : r.rate / 100, r.amount]);
        x.getCell(6).numFmt = '#,##0.00';
        x.getCell(7).numFmt = Number.isInteger(r.rate) ? '0%' : '0.0#%';
        x.getCell(8).numFmt = '#,##0.00';
    });
    const t = ws.addRow(['', '', '', '', 'TOTAL', '', '', d.total]);
    t.getCell(8).numFmt = '#,##0.00';
    t.eachCell(c => { c.font = { bold: true }; c.border = { top: { style: 'thin' }, bottom: { style: 'double' } }; });
    ws.addRow([]);
    const names = rl_signers();
    ws.addRow(['', RL_SIGN[0].label.toUpperCase() + ' :', '', RL_SIGN[1].label.toUpperCase() + ' :', '', RL_SIGN[2].label.toUpperCase() + ' :']).eachCell(c => { c.font = { bold: true }; });
    ws.addRow(['', (names.prepared || '').toUpperCase(), '', (names.reviewed || '').toUpperCase(), '', (names.certified || '').toUpperCase()]).eachCell(c => { c.font = { bold: true }; });
    ws.addRow(['', RL_SIGN[0].title, '', RL_SIGN[1].title, '', RL_SIGN[2].title]);
    return { wb, filename: `Alphalist-${form}-${d.period}.xlsx` };
}

/* ── BIR form preview: the form's Excel sheet in a modal (like the Trial Balance's Excel export) ──────────────
   The workbook is built with ExcelJS when the modal opens; the preview imitates that sheet (rl_formPreviewHtml) and Download saves the very same file.
   Keep rl_buildFormWorkbook() and rl_formPreviewHtml() in step. */
const rl_fx = { seq: 0, file: null };   // file = { blob, filename } of the form shown

async function rl_openForm(form) {
    const sheet = RL_FORM_SHEET[form];
    if (!sheet?.enabled) return;
    if (!window.ExcelJS) { rl_toast('The Excel library failed to load. Check your internet connection and reload.', 'error'); return; }

    const my = ++rl_fx.seq;
    const period = rl_period;                          // the month on the page: the sheet lists the codes of ITS lines
    const label  = rl_sum.period_label || period;
    rl_fx.file = null;
    $rl('rl-fx-title').textContent = 'BIR Form ' + form + ' — Excel';
    $rl('rl-fx-info').textContent  = `${sheet.about} · ${label}`;
    $rl('rl-fx-download').disabled = true;
    $rl('rl-fx-sheet').hidden = true;
    $rl('rl-fx-sheet').innerHTML = '';
    $rl('rl-fx-err').hidden = true;
    $rl('rl-fx-msg').hidden = false;
    $rl('rl-fx-msg').textContent = 'Loading preview…';
    $rl('rl-fx-overlay').classList.add('open');

    try {
        const rows = (await rl_getJson(sheet.source, { period })).data ?? [];
        if (my !== rl_fx.seq) return;   // closed or reopened while loading
        if (!rows.length) { $rl('rl-fx-msg').textContent = `No ATC code on the EWT lines to remit for ${label}.`; return; }
        const buf = await rl_buildFormWorkbook(form, sheet, rows).xlsx.writeBuffer();
        if (my !== rl_fx.seq) return;
        rl_fx.file = { blob: new Blob([buf], { type: 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' }), filename: `${sheet.file}_${period}.xlsx` };
        const codes = new Set(rows.flatMap(r => [r.individual, r.non_individual]).filter(Boolean)).size;
        $rl('rl-fx-info').textContent = `${sheet.about} · ${label} · ${codes} ATC code${codes === 1 ? '' : 's'}`;
        $rl('rl-fx-sheet').innerHTML = rl_formPreviewHtml(sheet, rows);
        $rl('rl-fx-sheet').hidden = false;
        $rl('rl-fx-msg').hidden = true;
        $rl('rl-fx-download').disabled = false;
    } catch (e) {
        if (my !== rl_fx.seq) return;
        $rl('rl-fx-msg').textContent = 'The preview could not be loaded.';
        $rl('rl-fx-err').textContent = e.message;
        $rl('rl-fx-err').hidden = false;
    }
}

function rl_closeForm() {
    rl_fx.seq++;
    $rl('rl-fx-overlay').classList.remove('open');
    $rl('rl-fx-sheet').innerHTML = '';
    rl_fx.file = null;
}

function rl_downloadForm() {
    if (!rl_fx.file) return;
    const a = document.createElement('a');
    const url = URL.createObjectURL(rl_fx.file.blob);
    a.href = url;
    a.download = rl_fx.file.filename;
    document.body.appendChild(a);
    a.click();
    a.remove();
    setTimeout(() => URL.revokeObjectURL(url), 1000);
}

/* The sheet: the title across the top, a blank row, the column headings, then one row per nature of payment (a dash where a kind of payee has no code).
   A nature of payment can be long (BIR's own wording), so that column wraps. */
function rl_buildFormWorkbook(form, sheet, rows) {
    const wb = new ExcelJS.Workbook();
    const ws = wb.addWorksheet('BIR Form ' + form, { pageSetup: { paperSize: 9, orientation: 'portrait', fitToPage: true, fitToWidth: 1, fitToHeight: 0 } });
    ws.columns = [{ width: 12 }, { width: 16 }, { width: 52 }, { width: 24 }];

    const t = ws.addRow([sheet.title]);
    ws.mergeCells(t.number, 1, t.number, 4);
    t.getCell(1).font = { bold: true, size: 11 };
    ws.addRow([]);

    const h = ws.addRow(sheet.head);
    h.eachCell(c => { c.font = { bold: true }; c.alignment = { horizontal: 'center' }; });

    rows.forEach(x => {
        const rate = x.rate === null || x.rate === undefined || x.rate === '' ? null : Number(x.rate);
        const r = ws.addRow([x.individual ?? '—', x.non_individual ?? '—', x.nature, rate === null ? '—' : rate / 100]);   // the rate is a real percentage: 1%, 2%, 1.5% …
        [1, 2, 4].forEach(i => { r.getCell(i).alignment = { horizontal: 'center', vertical: 'top' }; });
        r.getCell(3).alignment = { wrapText: true, vertical: 'top' };
        if (rate !== null) r.getCell(4).numFmt = Number.isInteger(rate) ? '0%' : '0.0#%';
    });
    return wb;
}

/* The same sheet drawn as a spreadsheet: column letters, row numbers. */
function rl_formPreviewHtml(sheet, rows) {
    const out = [];
    let n = 0;
    const row = cells => { n++; out.push(`<tr><td class="rn">${n}</td>${cells}</tr>`); };
    const mid = 'text-align:center;';

    row(`<td colspan="4" style="font-weight:700;">${rl_esc(sheet.title)}</td>`);
    row('<td></td><td></td><td></td><td></td>');
    row(sheet.head.map(x => `<td style="font-weight:700;${mid}">${rl_esc(x)}</td>`).join(''));
    rows.forEach(x => row(
        `<td style="${mid}">${rl_esc(x.individual ?? '—')}</td><td style="${mid}">${rl_esc(x.non_individual ?? '—')}</td><td>${rl_esc(x.nature)}</td><td style="${mid}">${x.rate === null || x.rate === undefined || x.rate === '' ? '—' : Number(x.rate) + '%'}</td>`
    ));

    return `<table class="rlx-xl"><colgroup><col style="width:34px"><col style="width:90px"><col style="width:120px"><col style="width:380px"><col style="width:170px"></colgroup>`
        + `<thead><tr><th></th><th>A</th><th>B</th><th>C</th><th>D</th></tr></thead><tbody>${out.join('')}</tbody></table>`;
}

function rl_emptyText() {
    const s = rl_sum;
    if (!rl_period) return '<strong>No taxes to remit yet</strong>';
    if (Number(s.withheld) > 0) return '<strong>Nothing to remit yet</strong>The vouchers of ' + rl_esc(s.period_label) + ' have not been released. Their taxes appear here once they are.';
    if (!(Number(s.vouchers) > 0)) return '<strong>No taxes withheld</strong>No voucher dated ' + rl_esc(s.period_label) + ' has a withholding tax or withholding VAT.';
    return '<strong>Nothing to remit</strong>';
}

/* Where a Remittance DV stands: with whom it is now, or that it was paid / is not going ahead. (No FMD — the DV goes from Draft straight to Accounting.) */
function rl_dvStageLabel(st) {
    const map = {
        DRAFT: 'Draft', FOR_FMD_REVIEW: 'With FMD', FOR_ACCOUNTING: 'With Accounting', FOR_DIVISION_MANAGER: 'With Division Manager',
        FOR_DEPARTMENT_MANAGER: 'With Department Manager', FOR_TREASURY: 'With Treasury', RELEASED: 'Paid', REJECTED: 'Returned', // the status code stays REJECTED (DB / API); everywhere it is shown the word is "Returned", as on the Voucher page
    };
    return map[st] || st || '—';
}

/* A DV that is still a DRAFT can be edited — by Accounting, the only ones who can create, edit and submit the remittance DV (the server enforces it too). */
function rl_canEditDv(status) {
    return status === 'DRAFT' && rl_sum.can_create !== false;
}

/* "View": the Voucher page opens on its own with this remittance DV's modal — where the DV is submitted, forwarded, returned or released. A DV that is still
   a draft opens in its EDIT modal (?edit_dv=<id>) so Accounting can finish and submit it; once it has been submitted, or for anyone who cannot edit it, in the
   view modal (?dv=<id>). */
function rl_viewDv(id, status) {
    window.location.href = `${RL_VOUCHER}?${rl_canEditDv(status) ? 'edit_dv' : 'dv'}=${Number(id)}`;
}

/* ── Formatters ────────────────────────────────────────────── */
function rl_rate(r) { return r !== null && r !== undefined && r !== '' ? Number(r) + '%' : '—'; }
function rl_peso(v) {
    return '₱ ' + Number(v || 0).toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
}
function rl_esc(text) {
    if (text === null || text === undefined) return '';
    const d = document.createElement('div');
    d.textContent = text;
    return d.innerHTML.replace(/"/g, '&quot;');
}
function rl_showError(msg) { $rl('rl-error').style.display = 'flex'; $rl('rl-error-msg').textContent = msg; }
function rl_hideError()    { $rl('rl-error').style.display = 'none'; }

function rl_toast(msg, type = 'info') {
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
    const close = document.createElement('button');
    close.innerHTML = '&times;';
    close.style.cssText = 'border:none;background:none;cursor:pointer;color:#A9AAB8;font-size:18px;line-height:1;padding:0 2px;flex-shrink:0';
    close.onclick = () => t.remove();
    t.append(span, close);
    wrap.appendChild(t);
    setTimeout(() => t.remove(), 4000);
}
</script>
