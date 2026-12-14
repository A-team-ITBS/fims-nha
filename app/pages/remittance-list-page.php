<?php
namespace PHPMaker2024\FIMS;
@session_start();

// Remittance List (Deductions) — the taxes approved disbursement vouchers withheld, and the one monthly DV that pays them to BIR (Reports menu).
// The data comes from the REST API (app/routes/remittance_list.php → RemittanceListService), no direct DB queries on this page.
//
// The page is about ONE thing: the taxes that will be remitted. Pick a YEAR, then one of its MONTHS (the voucher's DV date) — the Month filter always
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
#rl-root .rl-chev { display: inline-block; width: 16px; margin-right: 6px; text-align: center; color: var(--afims-text-muted, #62657E); transition: transform .15s; }
#rl-root .rl-chev.open { transform: rotate(90deg); }
/* a tax's breakdown (a smaller table inside the summary, laid out like the BIR form: title bar, column headings, one row per ATC code, total) */
#rl-root tr.rl-detail > td { padding: 4px 14px 14px; background: var(--afims-surface-subtle, #F4F7FA); border-top: 1px solid var(--afims-border, #E4ECF2); }
#rl-root table.rl-bd { width: 100%; border-collapse: collapse; table-layout: fixed; font-size: 13px; border: 1px solid var(--afims-border, #E4ECF2); background: var(--afims-surface, #fff); }
#rl-root table.rl-bd th, #rl-root table.rl-bd td { padding: 7px 8px; border-bottom: 1px solid var(--afims-border, #E4ECF2); text-align: left; vertical-align: top; }
/* this table sits inside the summary's .nha-tbl, whose navy heading row (.nha-root .nha-tbl thead tr / th: white, 11px, uppercase) would otherwise cascade into it — reset it all */
#rl-root table.rl-bd thead tr { background: var(--afims-surface, #fff); }
#rl-root table.rl-bd tr.rl-bd-title td { font-weight: 600; color: var(--afims-text, #1e293b); background: var(--afims-neutral-bg, #F1EFE8); }
#rl-root table.rl-bd tr.rl-bd-head th { padding: 7px 8px; font-size: 12px; font-weight: 500; color: var(--afims-text-muted, #62657E); background: var(--afims-surface, #fff); text-transform: none; letter-spacing: 0; white-space: normal; cursor: default; user-select: text; }
#rl-root table.rl-bd tr.rl-bd-total td { font-weight: 600; border-bottom: 0; background: var(--afims-neutral-bg, #F1EFE8); }
#rl-root table.rl-bd .r { text-align: right; font-variant-numeric: tabular-nums; }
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

    <!-- ── FILTERS — first the year, then one of its months; the month drives everything below ── -->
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

    <!-- ── 1. WHAT WILL BE PAID TO BIR — the total, per tax, and the one Create DV button ── -->
    <div class="rl-panel rl-sum" id="rl-summary">
        <div class="nha-loader"><div class="nha-spinner-sm"></div> Loading…</div>
    </div>

    <!-- ── 2. SUMMARY OF TAXES WITHHELD — one row per tax; click a tax to see its lines ── -->
    <div class="rl-panel" id="rl-pane" style="display:none;">
        <div class="rl-toolbar" id="rl-toolbar">
            <span class="rl-title">Summary of taxes withheld</span>
            <span class="rl-sub" id="rl-count" style="margin:0;"></span>
        </div>
        <div class="nha-tbl-scroll">
            <table class="nha-tbl">
                <thead id="rl-thead"></thead>
                <tbody id="rl-tbody"></tbody>
            </table>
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
const RL_TAX  = { EWT: 'EWT', VAT: 'VAT', PT: 'Percentage Tax' };
const RL_FORM = { EWT: q => q === 3 ? '1601-EQ' : '0619-E', VAT: () => '1600-VT', PT: () => '1600-PT' };
// the title bar of each tax's breakdown — the BIR form(s) it is reported on
const RL_BD_TITLE = {
    EWT: () => 'BIR Form 0619-E and 1601-EQ — Expanded Withholding Tax',   // one table for both: the monthly form for months 1–2 of a quarter, the quarterly one for the 3rd
    VAT: () => 'BIR Form 1600-VT — Withholding VAT',
    PT:  () => 'BIR Form 1600-PT — Withholding Percentage Tax',
};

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
let rl_bd      = {};     // the same lines by ATC code, for the breakdown under each tax: { EWT|VAT|PT: { rows, base, amount } } (GET breakdown)
let rl_expanded = new Set();   // the taxes (EWT / VAT) whose lines are open in the summary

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
        const form = e.target.closest('.rl-form-link');   // the form number: opens the form and never opens / closes the row
        if (form) { if (form.dataset.type) rl_previewForm(form.dataset.type); return; }
        if (e.target.closest('a')) return;
        const tr = e.target.closest('tr.rl-clickable');
        if (tr) rl_toggleTax(tr.dataset.tax);
    });
    tbody?.addEventListener('keydown', e => {
        if (e.key !== 'Enter' && e.key !== ' ') return;
        const tr = e.target.closest('tr.rl-clickable');
        if (tr && e.target === tr) { e.preventDefault(); rl_toggleTax(tr.dataset.tax, true); }
    });
    // the BIR form preview
    $rl('rl-fx-close')?.addEventListener('click', rl_closeForm);
    $rl('rl-fx-overlay')?.addEventListener('click', e => { if (e.target === e.currentTarget) rl_closeForm(); });
    $rl('rl-fx-download')?.addEventListener('click', rl_downloadForm);
    document.addEventListener('keydown', e => {
        if (e.key === 'Escape' && $rl('rl-fx-overlay').classList.contains('open')) { e.preventDefault(); rl_closeForm(); }
    });
}

/* A different month was chosen: every tax starts closed again. */
function rl_changed() { rl_expanded.clear(); rl_load(); }

/* Year, then month. The Month filter is fixed: January to December of the chosen year (the month is the voucher's DV date), opening on the current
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
    if (!rl_period) { rl_sum = {}; rl_lines = []; rl_bd = {}; rl_renderAll(); return; }
    window.PagePreloader?.show();
    try {
        const [sum, lines, bd] = await Promise.all([
            rl_getJson('summary', { period: rl_period }),
            rl_getJson('taxes', { period: rl_period, scope: 'ALL' }),   // not just what is still to remit: the summary must not change when the DV is submitted
            rl_getJson('breakdown', { period: rl_period }),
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

    box.innerHTML = top + wait;
}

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

    $rl('rl-thead').innerHTML = bare ? '' : '<tr><th>Tax Type</th><th>BIR Form</th><th class="text-end">Amount</th></tr>';
    const tbody = $rl('rl-tbody');
    if (bare) {
        tbody.innerHTML = `<tr><td colspan="3"><div class="rl-empty">${rl_emptyText()}</div></td></tr>`;
        return;
    }
    const quarterMonth = ((Number(String(rl_period).slice(5)) - 1) % 3) + 1;   // 1, 2 or 3: the month's place in its quarter
    const groups = {};
    lines.forEach(l => {
        const g = groups[l.form_key] ??= { rows: [], sum: 0 };
        g.rows.push(l);
        g.sum += Number(l.amount) || 0;
    });
    tbody.innerHTML = Object.keys(RL_TAX).filter(k => groups[k]).map(k => {   // the taxes that have lines, in the order of RL_TAX
        const g = groups[k];
        const open = rl_expanded.has(k);
        return `<tr class="rl-tax rl-clickable" data-tax="${k}" tabindex="0" role="button" aria-expanded="${open}" title="${open ? 'Hide' : 'Show'} the ${g.rows.length} line${g.rows.length === 1 ? '' : 's'} of this tax">
                <td style="font-weight:600;"><span class="rl-chev${open ? ' open' : ''}" aria-hidden="true">&#9656;</span>${rl_esc(RL_TAX[k])}</td>
                <td class="nha-mono">${rl_formCell(RL_FORM[k](quarterMonth))}</td>
                <td class="text-end nha-mono" style="font-weight:600;">${rl_peso(g.sum)}</td>
            </tr>` + (open ? rl_taxTable(k, quarterMonth) : '');
    }).join('');
}

/* A tax's breakdown, the row that opens under it: the BIR form's table (title bar, column headings, one row per ATC code, total). EWT has the form's
   Individual / Non-individual columns (an individual's ATC code beside a non-individual's for the same nature of payment); the other taxes one ATC column. */
function rl_taxTable(k, q) {
    const bd = rl_bd[k];
    if (!bd || !(bd.rows || []).length) return '';
    const D = '—';
    const num = v => v === null || v === undefined ? D : Number(v).toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    const ewt = k === 'EWT';
    const cols = ewt ? 6 : 5;
    const head = ewt
        ? '<colgroup><col style="width:11%"><col style="width:13%"><col><col style="width:7%"><col style="width:17%"><col style="width:16%"></colgroup><tr class="rl-bd-head"><th>Individual</th><th>Non-individual</th><th>Nature of payment</th><th>Rate</th><th class="r">Tax base</th><th class="r">Tax withheld</th></tr>'
        : `<colgroup><col style="width:12%"><col><col style="width:${k === 'PT' ? 17 : 13}%"><col style="width:18%"><col style="width:17%"></colgroup><tr class="rl-bd-head"><th>ATC</th><th>Nature of payment</th><th>${k === 'PT' ? 'Rate shown in BIR form' : 'Rate'}</th><th class="r">Tax base</th><th class="r">Tax withheld</th></tr>`;   // the 1600-PT's rates are the ones printed on the form (fims.atc_codes, aligned with its Table 1)
    const body = bd.rows.map(r => `<tr>${ewt ? `<td>${rl_esc(r.individual) || D}</td><td>${rl_esc(r.non_individual) || D}</td>` : `<td>${rl_esc(r.atc_code) || D}</td>`}
        <td>${rl_esc(r.nature)}</td><td>${rl_rate(r.rate)}</td><td class="r">${num(r.base)}</td><td class="r">${num(r.amount)}</td></tr>`).join('');
    return `<tr class="rl-detail"><td colspan="3"><div class="nha-tbl-scroll"><table class="rl-bd">${head.replace('<tr', `<thead><tr class="rl-bd-title"><td colspan="${cols}">${rl_esc(RL_BD_TITLE[k](q))}</td></tr><tr`)}</thead>
        <tbody>${body}<tr class="rl-bd-total"><td colspan="${cols - 1}">Total taxes withheld</td><td class="r">${num(bd.amount)}</td></tr></tbody></table></div></td></tr>`;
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
