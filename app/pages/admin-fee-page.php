<?php
namespace PHPMaker2024\FIMS;
@session_start();

/*
 * admin-fee-page.php — Administration Fee (page AdminFeePage; API app/routes/admin_fee.php → AdminFeeService).
 * One table of billings, one row per released project-billing DV:
 *   1. Accounting: "Select Billing DVs" → the picked DVs are added as DRAFT rows; the fee is computed at once (billing amount x the Active rate).
 *   2. Accounting: "Submit all to FMD" → every DRAFT row goes FOR_FMD (For FMD Approval).
 *   3. FMD: Approve / Disapprove each row, then "Submit all" → back to Accounting as APPROVED / DISAPPROVED (a disapproved row can be removed).
 *   3b. FMD: "Create RFA" on an APPROVED row (af_createRfa) → the RFA/LAA Memo Request page (RfaLaaMemoRequestPage?open=new&cba=&cbalines=&payee=&desc=&afee=<id>)
 *       opens its New RFA form filled in (one block on the billing's own CBA, the fee spread over its budget lines — GET /admin-fee/billings/{id}/rfa-seed;
 *       payee NHA Corporate Fund); once saved it is linked to the row
 *       (memo-req-page.php mrq_onMemoSaved() → PATCH /admin-fee/billings/{id}/rfa → AdminFeeService::linkRfa()) and goes through the memo review chain.
 *   4. Accounting: "Collect Admin Fee" → tick APPROVED rows, then
 *      - "Create Admin Fee DV" (exactly ONE row, whose RFA from FMD is Approved — one DV per billing) redirects to the Disbursement Voucher page
 *        (Voucher?admin_fee=<id>), whose New Disbursement Voucher form opens filled in (payee NHA Corporate Fund, FMD's RFA locked — the fee uses its balance;
 *        an older Admin Fee DV made before FMD's RFA keeps the billing DV's RFA and does not use its balance);
 *        the row shows "In DV" while the DV runs its chain and "Collected" once it is released. A cancelled / deleted DV frees it.
 *      - "Create FTLA Request Memo" (one or more rows) redirects to CheckDisbursementVoucherPage?ftla_request=1&amount=&particulars=&subject=&type=ADMIN_FEE_FUND_TRANSFER[&rfa=]
 *        — its "FTLA Preparation" tab opens with the FTLA Request Memo filled in, to Submit to Treasury (saved as a
 *        Draft FTLA, FtlaService::saveMemo()) and print. On Submit the billings are linked (admin_fee_billings.fund_transfer_id,
 *        AdminFeeService::linkMemo()): they leave Collect Admin Fee and show "In FTLA", "Collected" when the FTLA is COMPLETED;
 *        a cancelled FTLA frees them.
 *   5. Anyone who can open the page: "Export Schedule (.xlsx)" → the Administration Fee Schedule of one fund (program › sub-program) for a
 *      quarter / month range, as in BAPD's Excel workbook (GET /admin-fee/schedule/export → AdminFeeService::scheduleXlsx(); plan AFEE-SCHED-1210).
 * The rate: app/pages/admin-fee-rates-page.php.
 */
$_af_api = rtrim((string) Config('API.FIMS_URL'), '/');
$_af_api = preg_match('~/api$~', $_af_api) ? $_af_api : $_af_api . '/api';
?>

<link rel="stylesheet" href="/_shared/css/nha-fims.css?v=<?= @filemtime($_SERVER['DOCUMENT_ROOT'] . '/_shared/css/nha-fims.css') ?>" />

<style>
#af-root .af-num { text-align: right; white-space: nowrap; font-family: var(--font-mono); }
#af-root .af-nowrap { white-space: nowrap; }
#af-root .af-total td { font-weight: var(--fw-bold); background: var(--afims-surface-subtle, #F4F7FA); }
#af-root .af-rate { padding: 10px 14px; border-bottom: 1px solid var(--afims-border, #E4ECF2); font-size: var(--fs-sm); color: var(--afims-text-muted, #62657E); }
#af-root .af-pick-row { cursor: pointer; }
#af-root .af-pick-row.picked td { background: var(--afims-primary-soft, #E6EBF6); }
#af-root .af-chk { width: 34px; text-align: center; }
#af-root .af-chk input { width: 16px; height: 16px; cursor: pointer; }
#af-root .af-part { min-width: 220px; max-width: 320px; font-size: var(--fs-sm); color: var(--afims-text, #1A1B21); display: -webkit-box; -webkit-line-clamp: 3; -webkit-box-orient: vertical; overflow: hidden; }
#af-root .af-sel-sum { margin-right: auto; font-size: var(--fs-sm); color: var(--afims-text-muted, #62657E); }
</style>

<div id="af-root" class="nha-root">

    <div class="app-page-header">
        <div class="app-page-header-icon">
            <svg width="22" height="22" fill="none" viewBox="0 0 24 24" stroke="#fff" stroke-width="1.8"><path stroke-linecap="round" stroke-linejoin="round" d="M9 14l6-6m-5.5.5h.01m4.99 5h.01M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16l3.5-2 3.5 2 3.5-2 3.5 2z"/></svg>
        </div>
        <div>
            <h1 class="app-page-title">Administration Fee</h1>
            <p class="app-page-subtitle">Pick the released project billings, check the computed fee, send them to FMD for approval and its RFA, then create the Admin Fee DV.</p>
        </div>
        <div class="app-page-header-actions">
            <button id="af-refresh" type="button" class="nha-btn-hdr" title="Refresh">
                <svg width="13" height="13" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/></svg>
                Refresh
            </button>
            <button id="af-pick" type="button" class="nha-btn-hdr" hidden>
                <svg width="13" height="13" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4v16m8-8H4"/></svg>
                Select Billing DVs
            </button>
            <button id="af-submit" type="button" class="nha-btn-hdr" hidden>
                <svg width="13" height="13" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 19l9 2-9-18-9 18 9-2zm0 0v-8"/></svg>
                <span id="af-submit-label">Submit all to FMD</span>
            </button>
            <button id="af-return" type="button" class="nha-btn-hdr" hidden>
                <svg width="13" height="13" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
                <span id="af-return-label">Submit all to Accounting</span>
            </button>
            <button id="af-dv" type="button" class="nha-btn-hdr" hidden>
                <svg width="13" height="13" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                <span id="af-dv-label">Collect Admin Fee</span>
            </button>
            <button id="af-export" type="button" class="nha-btn-hdr" title="Download the Administration Fee Schedule of one fund for a period, as in BAPD's Excel workbook">
                <svg width="13" height="13" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4"/></svg>
                Export Schedule (.xlsx)
            </button>
        </div>
    </div>

    <!-- filters of the table (on the loaded rows; the header buttons still count every row) -->
    <div class="nha-filters">
        <div class="nha-filter-row">
            <div class="nha-filter-group"><label class="nha-filter-label" for="af-f-fy">Fiscal Year</label><select id="af-f-fy" class="nha-filter-select"><option value="">All years</option></select></div>
            <div class="nha-filter-group">
                <label class="nha-filter-label" for="af-f-status">Status</label>
                <select id="af-f-status" class="nha-filter-select">
                    <option value="">All statuses</option>
                    <option value="DRAFT">Draft</option>
                    <option value="FOR_FMD">For FMD Approval</option>
                    <option value="APPROVED">Approved (all)</option>
                    <option value="APPROVED_FREE">Approved — not collected yet</option>
                    <option value="IN_DV">In DV / In FTLA</option>
                    <option value="COLLECTED">Collected</option>
                    <option value="DISAPPROVED">Disapproved</option>
                </select>
            </div>
            <div class="nha-filter-group"><label class="nha-filter-label" for="af-f-program">Program</label><select id="af-f-program" class="nha-filter-select"><option value="">All programs</option></select></div>
            <div class="nha-filter-group"><label class="nha-filter-label" for="af-f-rc">Responsibility Center</label><select id="af-f-rc" class="nha-filter-select"><option value="">All responsibility centers</option></select></div>
            <div class="nha-filter-group nha-filter-group-actions"><button type="button" class="nha-btn nha-btn-outline" id="af-f-reset" title="Clear the fiscal year, status, program and responsibility center">Reset</button></div>
        </div>
    </div>

    <div class="nha-table-wrap">
        <div class="af-rate" id="af-rate">—</div>
        <div class="nha-tbl-scroll">
            <table class="nha-tbl">
                <thead>
                    <tr>
                        <th>DV Number</th>
                        <th>Particulars</th>
                        <th>Date</th>
                        <th>Program / Project</th>
                        <th>Office</th>
                        <th class="u-text-right">Billing Amount</th>
                        <th class="u-text-right">Rate</th>
                        <th class="u-text-right">Admin Fee</th>
                        <th>Status</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody id="af-tbody">
                    <tr><td colspan="10"><div class="nha-loader"><div class="nha-spinner-sm"></div> Loading…</div></td></tr>
                </tbody>
            </table>
        </div>
        <div class="nha-pag-wrap">
            <span class="nha-pag-info">Showing <strong><span id="af-from">0</span>–<span id="af-to">0</span></strong> of <strong><span id="af-total">0</span></strong></span>
            <div id="af-pagination" class="nha-pag-btns"></div>
        </div>
    </div>

    <!-- ── SELECT BILLING DVs ── -->
    <div class="nha-overlay" id="af-pick-overlay">
        <div class="nha-modal u-modal-xl u-modal-h-80" role="dialog" aria-modal="true" aria-labelledby="af-p-title">
            <div class="nha-modal-hdr">
                <h3 class="nha-modal-title" id="af-p-title">Select Billing DVs</h3>
                <button type="button" class="nha-modal-close" id="af-p-close" aria-label="Close">&times;</button>
            </div>
            <div class="nha-modal-body">
                <div class="nha-filter-row" style="margin-bottom:12px;">
                    <div class="nha-filter-group nha-filter-group-search">
                        <label class="nha-filter-label" for="af-p-search">Search</label>
                        <div class="nha-filter-search-wrap">
                            <svg class="nha-filter-search-icon" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>
                            <input type="text" id="af-p-search" class="nha-filter-input" placeholder="DV no., payee, particulars…" autocomplete="off">
                        </div>
                    </div>
                    <div class="nha-filter-group"><label class="nha-filter-label" for="af-p-program">Program</label><select id="af-p-program" class="nha-filter-select"><option value="">All programs</option></select></div>
                    <div class="nha-filter-group"><label class="nha-filter-label" for="af-p-from">Released From</label><input type="date" id="af-p-from" class="nha-filter-input"></div>
                    <div class="nha-filter-group"><label class="nha-filter-label" for="af-p-to">Released To</label><input type="date" id="af-p-to" class="nha-filter-input"></div>
                    <div class="nha-filter-group nha-filter-group-actions"><button type="button" class="nha-btn nha-btn-outline" id="af-p-reset" title="Clear the search, program and dates">Reset</button></div>
                </div>
                <div class="nha-tbl-scroll">
                    <table class="nha-tbl">
                        <thead>
                            <tr>
                                <th class="af-chk"><input type="checkbox" id="af-p-all" title="Select all"></th>
                                <th>DV Number</th>
                                <th>Particulars</th>
                                <th>Date</th>
                                <th>Program / Project</th>
                                <th>Office</th>
                                <th>Fund</th>
                                <th class="u-text-right">Billing Amount</th>
                            </tr>
                        </thead>
                        <tbody id="af-p-tbody"></tbody>
                    </table>
                </div>
            </div>
            <div class="nha-modal-foot">
                <span class="af-sel-sum" id="af-p-sum">Nothing selected.</span>
                <button type="button" class="nha-btn nha-btn-ghost" id="af-p-cancel">Cancel</button>
                <button type="button" class="nha-btn nha-btn-primary" id="af-p-add" disabled>Add to Draft</button>
            </div>
        </div>
    </div>

    <!-- ── CREATE ADMIN FEE DV: the approved billings it pays ── -->
    <div class="nha-overlay" id="af-dv-overlay">
        <div class="nha-modal u-modal-lg u-modal-h-80" role="dialog" aria-modal="true" aria-labelledby="af-d-title">
            <div class="nha-modal-hdr">
                <h3 class="nha-modal-title" id="af-d-title">Collect Admin Fee</h3>
                <button type="button" class="nha-modal-close" id="af-d-close" aria-label="Close">&times;</button>
            </div>
            <div class="nha-modal-body">
                <p class="u-text-sm u-text-muted" style="margin:0 0 12px;">Tick the approved billings, then choose how to collect their admin fee for the <b>NHA Corporate Fund</b> (paid from the project's fund):<br>
                    <b>Create Admin Fee DV</b> — tick <b>one</b> billing whose RFA from FMD is <b>Approved</b> (one DV per billing): opens the Disbursement Voucher page with the new DV filled in, on that RFA (locked; the fee uses its balance), for you to check and save.<br>
                    <b>Create FTLA Request Memo</b> — tick one or more: opens the FTLA page with the memo asking Treasury for the fund transfer, filled in for you to submit to Treasury and print.</p>
                <div class="nha-tbl-scroll">
                    <table class="nha-tbl">
                        <thead><tr><th class="af-chk"><input type="checkbox" id="af-d-all" title="Select all"></th><th>DV Number</th><th>RFA No. (FMD)</th><th>Date</th><th>Program / Project</th><th class="u-text-right">Billing Amount</th><th class="u-text-right">Admin Fee</th></tr></thead>
                        <tbody id="af-d-tbody"></tbody>
                    </table>
                </div>
            </div>
            <div class="nha-modal-foot">
                <span class="af-sel-sum" id="af-d-sum"></span>
                <button type="button" class="nha-btn nha-btn-ghost" id="af-d-cancel">Cancel</button>
                <button type="button" class="nha-btn nha-btn-outline" id="af-d-memo" disabled title="Opens the FTLA page with the memo asking Treasury for the fund transfer">Create FTLA Request Memo</button>
                <button type="button" class="nha-btn nha-btn-primary" id="af-d-go" disabled title="Opens the Disbursement Voucher page with the Admin Fee DV filled in">Create Admin Fee DV</button>
            </div>
        </div>
    </div>

    <!-- ── EXPORT SCHEDULE: the Administration Fee Schedule of one fund for a period (.xlsx; plan AFEE-SCHED-1210) ── -->
    <div class="nha-overlay" id="af-x-overlay">
        <div class="nha-modal nha-modal-ftla u-modal-w-90 u-modal-h-90" role="dialog" aria-modal="true" aria-labelledby="af-x-title">
            <div class="nha-modal-hdr">
                <h3 class="nha-modal-title" id="af-x-title">Export Administration Fee Schedule</h3>
                <button type="button" class="nha-modal-close" id="af-x-close" aria-label="Close">&times;</button>
            </div>
            <div class="nha-modal-body nha-modal-body-split">
              <div class="ftla-form-panel">
                <p class="nha-fm-section">Schedule</p>
                <div class="nha-fm-group">
                    <label class="nha-fm-label" for="af-x-fund">Fund (Program › Sub-Program)</label>
                    <select id="af-x-fund" class="nha-fm-input"><option value="">Loading…</option></select>
                </div>
                <div class="nha-fg-row">
                    <div class="nha-fm-group">
                        <label class="nha-fm-label" for="af-x-q">Period</label>
                        <select id="af-x-q" class="nha-fm-input">
                            <option value="1">Q1 (Jan – Mar)</option>
                            <option value="2">Q2 (Apr – Jun)</option>
                            <option value="3">Q3 (Jul – Sep)</option>
                            <option value="4">Q4 (Oct – Dec)</option>
                            <option value="custom">Custom months…</option>
                        </select>
                    </div>
                    <div class="nha-fm-group">
                        <label class="nha-fm-label" for="af-x-year">Year</label>
                        <input type="number" id="af-x-year" class="nha-fm-input" min="2000" max="2100" step="1">
                    </div>
                </div>
                <div class="nha-fg-row" id="af-x-custom" hidden>
                    <div class="nha-fm-group"><label class="nha-fm-label" for="af-x-from">From Month</label><input type="month" id="af-x-from" class="nha-fm-input"></div>
                    <div class="nha-fm-group"><label class="nha-fm-label" for="af-x-to">To Month</label><input type="month" id="af-x-to" class="nha-fm-input"></div>
                </div>
                <?php /* hidden until the schedule data says AdminFeeService::SHOW_ADMIN_EXPENSES (af_xLoad shows it) */ ?>
                <div class="nha-fm-group" id="af-x-exp-group" hidden>
                    <label class="nha-fm-label" for="af-x-exp">Less: Admin Expenses for the Period</label>
                    <input type="text" id="af-x-exp" class="nha-fm-input" inputmode="decimal" placeholder="0.00" autocomplete="off">
                    <p class="nha-fm-hint">Optional. Deducted from the fee with available fund to give the Admin Fee to be Collected. Not saved.</p>
                </div>

                <p class="nha-fm-section">Signatories <span class="u-text-muted" style="text-transform:none;letter-spacing:0;font-weight:normal;">— remembered on this browser</span></p>
                <?php foreach (['prepared' => 'Prepared by', 'reviewed' => 'Reviewed by', 'certified' => 'Certified correct'] as $_k => $_l): ?>
                <div class="nha-fg-row">
                    <div class="nha-fm-group"><label class="nha-fm-label" for="af-x-<?= $_k ?>-name"><?= $_l ?></label><input type="text" id="af-x-<?= $_k ?>-name" class="nha-fm-input" placeholder="Name" maxlength="120" autocomplete="off"></div>
                    <div class="nha-fm-group"><label class="nha-fm-label" for="af-x-<?= $_k ?>-position">Position</label><input type="text" id="af-x-<?= $_k ?>-position" class="nha-fm-input" maxlength="120" autocomplete="off"></div>
                </div>
                <?php endforeach; ?>
              </div>
              <!-- the schedule drawn as the .xlsx will look (same data as the download; refreshed as the form changes) -->
              <div class="ftla-preview-panel">
                <div class="nha-xls-bar">
                    <span class="ftla-preview-label">Preview — as the .xlsx file</span>
                    <select id="af-x-zoom" class="nha-xls-zoom" title="Preview size" aria-label="Preview size">
                        <option value="1">100%</option>
                        <option value="0.75">75%</option>
                        <option value="fit">Fit to width (whole sheet)</option>
                    </select>
                </div>
                <div class="nha-xls-wrap" id="af-x-preview"><div class="ftla-preview-placeholder">Pick the fund and the period.</div></div>
              </div>
            </div>
            <div class="nha-modal-foot split">
                <span class="af-sel-sum" id="af-x-sum"></span>
                <button type="button" class="nha-btn nha-btn-ghost" id="af-x-cancel">Cancel</button>
                <button type="button" class="nha-btn nha-btn-primary" id="af-x-go">Download (.xlsx)</button>
            </div>
        </div>
    </div>

</div><!-- /#af-root -->


<script>
/* ══════════════════════════════════════════════════════════════
   ADMINISTRATION FEE   prefix: af_
═══════════════════════════════════════════════════════════════ */
const AF_API = <?= json_encode($_af_api) ?> + '/admin-fee';
// DV Processing → Check Disbursement Voucher, tab "FTLA Preparation" (embeds ftla-page.php):
// ?ftla_request=1&amount=&particulars=&subject=[&rfa=] switches to that tab and opens the FTLA Request Memo filled in
const AF_FTLA = <?= json_encode(GetUrl('CheckDisbursementVoucherPage')) ?>;
const AF_VOUCHER = <?= json_encode(GetUrl('Voucher')) ?>; // DV Processing → Disbursement Voucher: ?admin_fee=<id> (new Admin Fee DV of one billing), ?dv=<dv_id> (view)
// RFA/LAA Memo Request page: FMD's "Create RFA" → ?open=new&coe=1&amount=&payee=&desc=&afee=<id> opens its form filled in; once the RFA is saved
// memo-req-page.php's mrq_onMemoSaved() links it to the billing (PATCH /admin-fee/billings/{id}/rfa → AdminFeeService::linkRfa())
const AF_RFA_PAGE = <?= json_encode(GetUrl('RfaLaaMemoRequestPage')) ?>;
const af = { rows: [], perms: {}, rate: null, avail: [], picked: new Set(), dvPick: new Set(), funds: [], timer: null, programsLoaded: false, page: 1 };
const AF_PAGE_SIZE = 15;   // rows per page of the main table (the TOTAL row counts every filtered row, not only the page)
const $af = id => document.getElementById(id);
const af_esc = v => String(v ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
const af_money = v => Number(v || 0).toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
const af_date = v => (v ? String(v).slice(0, 10) : '—');
const af_pct = v => Number(v).toLocaleString('en-PH', { maximumFractionDigits: 4 }) + '%';
const AF_STATUS = {
    DRAFT: ['Draft', 'gray'], FOR_FMD: ['For FMD Approval', 'amber'], APPROVED: ['Approved', 'green'], DISAPPROVED: ['Disapproved', 'red'],
};
const af_status = s => `<span class="nha-bdg nha-bdg-${(AF_STATUS[s] || [s, 'gray'])[1]}">${af_esc((AF_STATUS[s] || [s])[0])}</span>`;
// How an APPROVED row's fee is being collected:
//   by an Admin Fee DV — "In DV" while the DV runs its chain, "Collected" once it is RELEASED;
//   by an FTLA Request Memo (memo_fund_transfer_id = its live, not cancelled, FTLA) — "In FTLA", "Collected" once the FTLA is COMPLETED.
const af_inMemo = r => !!r.memo_fund_transfer_id;
const af_collected = r => (r.disbursement_voucher_id && r.fee_dv_status === 'RELEASED') || (af_inMemo(r) && r.memo_ftla_status === 'COMPLETED');
const af_ftlaStatus = s => String(s || '').replace(/_/g, ' ').toLowerCase().replace(/^./, c => c.toUpperCase());
const af_feeDv = r => {
    const tag = (cls, label, ref) => `<div style="margin-top:4px;"><span class="nha-bdg nha-bdg-${cls}">${label}</span> <span class="u-text-xs u-text-muted">${ref}</span></div>`;
    if (r.disbursement_voucher_id) {
        return r.fee_dv_status === 'RELEASED'
            ? tag('teal', 'Collected', `DV <span class="nha-mono">${af_esc(r.fee_dv_no)}</span>`)
            : tag('blue', 'In DV', `<span class="nha-mono">${af_esc(r.fee_dv_no)}</span> · ${af_esc(r.fee_dv_status || '')}`);
    }
    if (af_inMemo(r)) {
        return r.memo_ftla_status === 'COMPLETED'
            ? tag('teal', 'Collected', `FTLA <span class="nha-mono">${af_esc(r.memo_ftla_no)}</span>`)
            : tag('blue', 'In FTLA', `<span class="nha-mono">${af_esc(r.memo_ftla_no)}</span> · ${af_esc(af_ftlaStatus(r.memo_ftla_status))}`);
    }
    return '';
};
// The RFA FMD raised for an APPROVED row's fee (fee_rfa_id: admin_fee_billings.rfa_allocation_id, not deleted). The Admin Fee DV cites it once it is Approved.
const af_rfaApproved = r => !!r.fee_rfa_id && r.fee_rfa_status === 'Approved';
const af_feeRfa = r => {
    if (r.status !== 'APPROVED') return '';
    if (r.fee_rfa_id) {
        return `<div class="u-text-xs u-mt-4"><span class="nha-bdg nha-bdg-${af_rfaApproved(r) ? 'green' : 'amber'}">RFA</span>
            <span class="nha-mono">${af_esc(r.fee_rfa_number)}</span> <span class="u-text-muted">· ${af_esc(r.fee_rfa_status || 'no status')}</span></div>`;
    }
    return r.disbursement_voucher_id || af_inMemo(r) ? '' : `<div class="u-text-xs u-text-muted u-mt-4">Awaiting FMD's RFA</div>`;
};
// APPROVED rows still to collect: no live Admin Fee DV and no live FTLA Request Memo
const af_freeApproved = () => af.rows.filter(x => x.status === 'APPROVED' && !x.disbursement_voucher_id && !af_inMemo(x));
// FMD: an APPROVED row still to collect that has no RFA for its fee yet → "Create RFA"
const af_needsRfa = r => r.status === 'APPROVED' && !r.disbursement_voucher_id && !af_inMemo(r) && !r.fee_rfa_id;
const af_project = r => `<b>${af_esc(r.program_code || '')}</b> ${af_esc(r.program_name || '')}
    <div class="u-text-xs u-text-muted">${af_esc(r.project_name || r.project_code || '—')}${r.more_projects ? ` · +${r.more_projects} more` : ''}</div>`;

function af_toast(msg, type = 'info') {
    if (window.Swal) Swal.mixin({ toast: true, position: 'top-end', showConfirmButton: false, timer: 3500 }).fire({ icon: type, title: msg });
}
// Give the path WITHOUT a leading slash (billings, billings/<id>/decide …); this adds it. On a sub-folder deployment
// _shared/subfolder-prefix.php puts the folder in front of every quoted string that starts with a slash, so a path written with one
// went out as …/api/admin-fee/fims-nha/billings (401 on dev-bms). The base (AF_API / AFR_API) already carries the folder.
async function af_req(method, path, body) {
    const headers = { Accept: 'application/json' };
    const t = window.ew && window.ew.API_JWT_TOKEN;
    if (t) headers['X-Authorization'] = 'Bearer ' + t;
    if (body !== undefined) headers['Content-Type'] = 'application/json';
    const res = await fetch(AF_API + '/' + String(path).replace(/^\/+/, ''), { method, credentials: 'same-origin', headers, body: body !== undefined ? JSON.stringify(body) : undefined });
    const json = await res.json().catch(() => ({}));
    if (!res.ok || json.success === false) throw new Error(json.message || 'HTTP ' + res.status);
    return json;
}
async function af_busy(fn) {
    window.PagePreloader?.show();
    try { return await fn(); } catch (e) { af_toast(e.message, 'error'); } finally { window.PagePreloader?.hide(); }
}
async function af_confirm(title, text) {
    if (!window.Swal) return window.confirm(title + '\n' + text);
    return (await Swal.fire({ title, text, icon: 'question', showCancelButton: true, confirmButtonText: 'Yes' })).isConfirmed;
}

/* ── boot ── */
function af_boot() {
    $af('af-refresh').addEventListener('click', af_load);
    $af('af-pick').addEventListener('click', af_openPick);
    $af('af-submit').addEventListener('click', af_submitAll);
    $af('af-return').addEventListener('click', af_returnAll);
    $af('af-dv').addEventListener('click', af_openDv);
    ['af-d-close', 'af-d-cancel'].forEach(id => $af(id).addEventListener('click', af_closeDv));
    $af('af-d-go').addEventListener('click', af_continueDv);
    $af('af-d-memo').addEventListener('click', af_requestMemo);
    $af('af-d-all').addEventListener('change', e => { af.dvPick = e.target.checked ? new Set(af_freeApproved().map(x => x.admin_fee_id)) : new Set(); af_renderDv(); });
    ['af-p-close', 'af-p-cancel'].forEach(id => $af(id).addEventListener('click', af_closePick));
    $af('af-p-add').addEventListener('click', af_addPicked);
    $af('af-p-all').addEventListener('change', e => {
        af.avail.forEach(d => (e.target.checked ? af.picked.add(d.dv_id) : af.picked.delete(d.dv_id)));
        af_renderPick();
    });
    ['af-p-program', 'af-p-from', 'af-p-to'].forEach(id => $af(id).addEventListener('change', af_loadAvail));
    $af('af-p-reset').addEventListener('click', () => {   // clear every filter of the modal, then reload the list (ticked DVs stay ticked)
        ['af-p-search', 'af-p-program', 'af-p-from', 'af-p-to'].forEach(id => { $af(id).value = ''; });
        clearTimeout(af.timer);
        af_loadAvail();
    });
    $af('af-p-search').addEventListener('input', () => { clearTimeout(af.timer); af.timer = setTimeout(af_loadAvail, 350); });
    const AF_FILTERS = ['af-f-fy', 'af-f-status', 'af-f-program', 'af-f-rc'];
    AF_FILTERS.forEach(id => $af(id).addEventListener('change', () => { af.page = 1; af_render(); }));   // a filter change goes back to page 1
    $af('af-f-reset').addEventListener('click', () => { AF_FILTERS.forEach(id => { $af(id).value = ''; }); af.page = 1; af_render(); });
    $af('af-export').addEventListener('click', af_openExport);
    ['af-x-close', 'af-x-cancel'].forEach(id => $af(id).addEventListener('click', af_closeExport));
    $af('af-x-go').addEventListener('click', af_export);
    ['af-x-q', 'af-x-year'].forEach(id => $af(id).addEventListener('change', () => { af_syncExportPeriod(); af_xLoad(); }));
    ['af-x-fund', 'af-x-from', 'af-x-to'].forEach(id => $af(id).addEventListener('change', af_xLoad));
    // expenses and signatories change only the drawing, not the data
    ['af-x-exp', ...['prepared', 'reviewed', 'certified'].flatMap(k => [`af-x-${k}-name`, `af-x-${k}-position`])]
        .forEach(id => $af(id).addEventListener('input', af_xRender));
    $af('af-x-zoom').addEventListener('change', af_xZoom);
    window.addEventListener('resize', () => { if ($af('af-x-overlay').classList.contains('open')) af_xZoom(); });
    document.addEventListener('keydown', e => { if (e.key === 'Escape') { af_closePick(); af_closeDv(); af_closeExport(); } });
    af_load();
}
if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', af_boot); else af_boot();

/* ── the table ── */
async function af_load() {
    await af_busy(async () => {
        let r;
        try {
            r = await af_req('GET', 'billings');
        } catch (e) {
            af_showNoData(e.message);   // never leave the table on "Loading…"
            throw e;                    // af_busy shows the error as a toast
        }
        af.rows = r.data; af.perms = r.permissions || {}; af.rate = r.rate; af.payee = r.payee || 'NHA Corporate Fund';
        $af('af-pick').hidden = !af.perms.accounting;
        const drafts = af.rows.filter(x => x.status === 'DRAFT');
        $af('af-submit').hidden = !af.perms.accounting || !drafts.length;
        $af('af-submit-label').textContent = `Submit all to FMD (${drafts.length})`;
        const forFmd = af.rows.filter(x => x.status === 'FOR_FMD');
        $af('af-return').hidden = !af.perms.fmd || !forFmd.length;
        $af('af-return-label').textContent = `Submit all to Accounting (${forFmd.filter(x => x.fmd_decision).length}/${forFmd.length} decided)`;
        const free = af_freeApproved();
        $af('af-dv').hidden = !af.perms.accounting || !free.length;
        $af('af-dv-label').textContent = `Collect Admin Fee (${free.length})`;
        $af('af-rate').innerHTML = af.rate
            ? `Admin fee rate: <b>${af_pct(af.rate.rate)}</b> of the billing amount (the Active rate, set on the Admin Fee Rates page).`
            : '<span class="nha-bdg nha-bdg-red">No Active rate</span> Set one on the Admin Fee Rates page before adding billings.';
        af_fillFilters();
        af_render();
    });
}

// The billings could not be loaded: an empty table that says so (and why), no action buttons.
function af_showNoData(reason) {
    af.rows = []; af.perms = {}; af.rate = null;
    ['af-pick', 'af-submit', 'af-return', 'af-dv'].forEach(id => { $af(id).hidden = true; });
    $af('af-rate').innerHTML = '<span class="u-text-muted">Admin fee rate: not available.</span>';
    af_renderPagination(0);
    $af('af-tbody').innerHTML = `<tr><td colspan="10"><div class="nha-empty nha-empty-sm"><span class="nha-empty-title">No data available.</span>
        <div class="nha-empty-text">${af_esc(reason ? `The billings could not be loaded: ${reason}` : 'The billings could not be loaded.')} Press Refresh to try again.</div></div></td></tr>`;
}

/* ── filters: Status / Program / Responsibility Center, applied to the loaded rows ── */
// The options come from the rows themselves; a choice that no longer has any row is kept so the filter does not jump.
function af_fillFilters() {
    const fill = (id, label, pairs) => {
        const sel = $af(id), keep = sel.value;
        const opts = [...new Map(pairs.filter(([v]) => v).map(p => [String(p[0]), p[1]])).entries()].sort((a, b) => a[0].localeCompare(b[0]));
        if (keep && !opts.some(([v]) => v === keep)) opts.push([keep, keep]);
        sel.innerHTML = `<option value="">${label}</option>` + opts.map(([v, t]) => `<option value="${af_esc(v)}">${af_esc(t)}</option>`).join('');
        sel.value = keep;
    };
    fill('af-f-fy', 'All years', af.rows.map(r => [af_fy(r), af_fy(r)]));
    const fy = $af('af-f-fy');   // newest year first
    [...fy.options].slice(1).sort((a, b) => b.value.localeCompare(a.value)).forEach(o => fy.appendChild(o));
    fill('af-f-program', 'All programs', af.rows.map(r => [r.program_code, `${r.program_code} — ${r.program_name || ''}`]));
    fill('af-f-rc', 'All responsibility centers', af.rows.map(r => [r.rc_id, r.rc_name || r.rc_id]));
}
// a row's place in the Status filter: its status, plus In DV / Collected / no DV yet for an APPROVED row
function af_matchStatus(r, f) {
    if (!f) return true;
    if (f === 'APPROVED_FREE') return r.status === 'APPROVED' && !r.disbursement_voucher_id && !af_inMemo(r);
    if (f === 'IN_DV') return (!!r.disbursement_voucher_id || af_inMemo(r)) && !af_collected(r);   // in a DV or an FTLA Request Memo
    if (f === 'COLLECTED') return af_collected(r);
    return r.status === f;
}
// a row's fiscal year: its billing DV's fiscal year (else the year it was released)
const af_fy = r => String(r.fiscal_yr || (r.released_at ? String(r.released_at).slice(0, 4) : ''));
function af_filtered() {
    const fy = $af('af-f-fy').value, st = $af('af-f-status').value, pg = $af('af-f-program').value, rc = $af('af-f-rc').value;
    return af.rows.filter(r => (!fy || af_fy(r) === fy) && af_matchStatus(r, st) && (!pg || String(r.program_code) === pg) && (!rc || String(r.rc_id) === rc));
}

/* ── pagination of the main table (on the filtered rows) ── */
function af_renderPagination(total) {
    const last = Math.max(1, Math.ceil(total / AF_PAGE_SIZE));
    af.page = Math.min(Math.max(1, af.page), last);
    $af('af-from').textContent  = total ? (af.page - 1) * AF_PAGE_SIZE + 1 : 0;
    $af('af-to').textContent    = Math.min(af.page * AF_PAGE_SIZE, total);
    $af('af-total').textContent = total;
    const box = $af('af-pagination');
    if (last <= 1) { box.innerHTML = ''; return; }
    const btn = (p, label, cls = '') => `<button type="button" class="nha-pag-btn${cls}" data-page="${p}">${label}</button>`;
    const pages = [];
    for (let i = Math.max(1, af.page - 2); i <= Math.min(last, af.page + 2); i++) pages.push(btn(i, i, i === af.page ? ' active' : ''));
    box.innerHTML = btn(af.page - 1, '‹', af.page === 1 ? ' disabled' : '') + pages.join('') + btn(af.page + 1, '›', af.page === last ? ' disabled' : '');
    box.querySelectorAll('[data-page]').forEach(b => b.addEventListener('click', () => {
        const p = Number(b.dataset.page);
        if (p >= 1 && p <= last && p !== af.page) { af.page = p; af_render(); }
    }));
}

function af_render() {
    const tb = $af('af-tbody');
    if (!af.rows.length) {
        af_renderPagination(0);
        tb.innerHTML = `<tr><td colspan="10"><div class="nha-empty nha-empty-sm"><span class="nha-empty-title">No data available.</span>
            <div class="nha-empty-text">${af.perms.accounting ? 'Use “Select Billing DVs” to pick the released project billings.' : 'Accounting has not picked any billings yet.'}</div></div></td></tr>`;
        return;
    }
    const rows = af_filtered();
    af_renderPagination(rows.length);
    if (!rows.length) {
        tb.innerHTML = `<tr><td colspan="10"><div class="nha-empty nha-empty-sm"><span class="nha-empty-title">No data available for the selected filters.</span>
            <div class="nha-empty-text">Change the Fiscal Year, Status, Program or Responsibility Center, or press Reset.</div></div></td></tr>`;
        return;
    }
    const tot = rows.reduce((t, r) => ({ g: t.g + Number(r.gross_amount), f: t.f + Number(r.fee_amount) }), { g: 0, f: 0 });
    const pageRows = rows.slice((af.page - 1) * AF_PAGE_SIZE, af.page * AF_PAGE_SIZE);
    tb.innerHTML = pageRows.map(r => `<tr>
        <td><span class="nha-mono">${af_esc(r.dv_no)}</span><div class="u-text-xs u-text-muted">${af_esc(r.claimant_name || '')}</div></td>
        <td><div class="af-part" title="${af_esc(r.particulars || '')}">${af_esc(r.particulars || '—')}</div></td>
        <td class="af-nowrap">${af_date(r.released_at)}</td>
        <td>${af_project(r)}</td>
        <td>${af_esc(r.rc_name || r.rc_id || '—')}</td>
        <td class="af-num">${af_money(r.gross_amount)}</td>
        <td class="af-num">${af_pct(r.rate)}</td>
        <td class="af-num"><b>${af_money(r.fee_amount)}</b></td>
        <td>${af_statusCell(r)}</td>
        <td class="af-nowrap">${af_actions(r)}</td>
    </tr>`).join('') + `<tr class="af-total"><td colspan="5">TOTAL (${rows.length} billing${rows.length === 1 ? '' : 's'}${rows.length < af.rows.length ? ` of ${af.rows.length}` : ''})</td>
        <td class="af-num">${af_money(tot.g)}</td><td></td><td class="af-num">${af_money(tot.f)}</td><td colspan="2"></td></tr>`;
    tb.querySelectorAll('[data-remove]').forEach(b => b.addEventListener('click', () => af_remove(b.dataset.remove)));
    tb.querySelectorAll('[data-decide]').forEach(b => b.addEventListener('click', () => af_decide(b.dataset.id, b.dataset.decide)));
    tb.querySelectorAll('[data-open-dv]').forEach(b => b.addEventListener('click', () => { window.location.href = `${AF_VOUCHER}?dv=${Number(b.dataset.openDv)}`; }));
    tb.querySelectorAll('[data-create-rfa]').forEach(b => b.addEventListener('click', () => af_createRfa(b.dataset.createRfa)));
}
// Status: a FOR_FMD row also shows FMD's pending decision (not yet sent back); a decided row shows FMD's remarks
function af_statusCell(r) {
    let html = af_status(r.status) + af_feeDv(r) + af_feeRfa(r);
    if (r.status === 'FOR_FMD' && r.fmd_decision) {
        html += `<div class="u-text-xs ${r.fmd_decision === 'APPROVED' ? 'u-text-success' : 'u-text-danger'} u-font-bold" style="margin-top:4px;">
            ${r.fmd_decision === 'APPROVED' ? '✓ Approved' : '✗ Disapproved'} <span class="u-text-muted u-font-normal">— not yet submitted</span></div>`;
    }
    if (r.fmd_remarks && (r.fmd_decision === 'DISAPPROVED' || r.status === 'DISAPPROVED' || r.fmd_decision === 'APPROVED')) {
        html += `<div class="u-text-xs u-text-muted" style="margin-top:2px;" title="FMD remarks">${af_esc(r.fmd_remarks)}</div>`;
    }
    return html;
}
// Actions by role: Accounting removes a draft / disapproved row; FMD approves / disapproves a FOR_FMD row (or undoes its decision) and raises the RFA of an APPROVED row's fee
function af_actions(r) {
    const id = r.admin_fee_id, out = [];
    if (af.perms.accounting && (r.status === 'DRAFT' || r.status === 'DISAPPROVED')) {
        out.push(`<button type="button" class="nha-btn-act" data-remove="${id}" title="Remove — the DV can be picked again">Remove</button>`);
    }
    if (r.disbursement_voucher_id) {
        out.push(`<button type="button" class="nha-btn-act view" data-open-dv="${r.disbursement_voucher_id}" title="Open the Admin Fee DV">Open DV</button>`);
    }
    if (af.perms.fmd && af_needsRfa(r)) {
        out.push(`<button type="button" class="nha-btn-act" data-create-rfa="${id}" title="Raise the RFA for this admin fee (opens the RFA/LAA Memo Request form filled in)">Create RFA</button>`);
    }
    if (af.perms.fmd && r.status === 'FOR_FMD') {
        if (!r.fmd_decision) {
            out.push(`<button type="button" class="nha-btn-act af-approve" title="Approve this billing" data-id="${id}" data-decide="APPROVED">Approve</button>`);
            out.push(`<button type="button" class="nha-btn-act af-reject" title="Disapprove this billing" data-id="${id}" data-decide="DISAPPROVED">Disapprove</button>`);
        } else {
            out.push(`<button type="button" class="nha-btn-act" data-id="${id}" data-decide="" title="Undo the decision">Undo</button>`);
        }
    }
    return out.join(' ');
}

/* ── FMD: decide each row, then send them all back ── */
async function af_decide(id, decision) {
    const r = af.rows.find(x => String(x.admin_fee_id) === String(id));
    let remarks = '';
    if (decision === 'DISAPPROVED') {
        if (window.Swal) {
            const res = await Swal.fire({ title: `Disapprove DV ${r.dv_no}?`, input: 'textarea', inputPlaceholder: 'Reason (required)', showCancelButton: true,
                confirmButtonText: 'Disapprove', inputValidator: v => (!v || !v.trim() ? 'Say why the billing is disapproved.' : undefined) });
            if (!res.isConfirmed) return;
            remarks = res.value.trim();
        } else {
            remarks = (window.prompt(`Disapprove DV ${r.dv_no} — reason:`) || '').trim();
            if (!remarks) return;
        }
    }
    await af_busy(async () => {
        const res = await af_req('POST', `billings/${id}/decide`, { decision, remarks });
        af_toast(res.message, 'success');
        await af_load();
    });
}
async function af_returnAll() {
    const rows = af.rows.filter(x => x.status === 'FOR_FMD');
    const left = rows.filter(x => !x.fmd_decision).length;
    if (left) { af_toast(`${left} billing${left === 1 ? ' is' : 's are'} not approved or disapproved yet — decide every row first.`, 'warning'); return; }
    const ok = rows.filter(x => x.fmd_decision === 'APPROVED').length;
    if (!(await af_confirm('Submit all to Accounting?', `${rows.length} billing${rows.length === 1 ? '' : 's'} go back to Accounting: ${ok} approved, ${rows.length - ok} disapproved.`))) return;
    await af_busy(async () => {
        const res = await af_req('POST', 'billings/return');
        af_toast(res.message, 'success');
        await af_load();
    });
}
/* ── FMD: raise the RFA of an APPROVED billing's fee ──
   Same handoff as Petty Cash Fund → Create RFA: the RFA/LAA Memo Request page opens its New RFA form on arrival (memo-req-page.php
   mrq_openFromUrl()). The fee is paid from the project's fund, so the form opens with ONE block on the billing's own parent CBA and the fee
   spread over that CBA's budget lines like the billing's RFA (GET /admin-fee/billings/{id}/rfa-seed → ?cba=&cbalines=), plus the payee
   (NHA Corporate Fund) and the description; FMD checks it and submits it for review. The form follows the login: the billing's CBA is preset only
   when the user's office can see it (its CBA list is office-scoped). When it belongs to another office, or the billing's RFA drew from no CBA or
   from several, the form opens straight away with one COE Account block holding the fee (?coe=1&amount=) — a direct draw from the office's own
   approved COE budget line, no CBA needed — and the user picks the account (no message box; the seed's note is not shown). ?afee= makes that page link the saved RFA to this
   billing (mrq_onMemoSaved() → PATCH /admin-fee/billings/{id}/rfa). The Admin Fee DV is made on that RFA once it is Approved. */
async function af_createRfa(id) {
    const r = af.rows.find(x => String(x.admin_fee_id) === String(id));
    if (!r) return;
    let seed = null;
    await af_busy(async () => { seed = (await af_req('GET', `billings/${r.admin_fee_id}/rfa-seed`)).data; });
    if (!seed) return;   // af_busy showed the error
    const desc = `Administration fee (${af_pct(r.rate)}) on project billing DV ${r.dv_no}`
        + (r.rfa_number ? `, RFA No. ${r.rfa_number}` : '') + `, billing amount ₱${af_money(r.gross_amount)}.`;
    const q = new URLSearchParams({ open: 'new', payee: af.payee || 'NHA Corporate Fund', desc, afee: String(r.admin_fee_id) });
    // no CBA the user can see (seed.note says why — not shown, user request): the form opens straight away with ONE COE Account block (a direct
    // draw from the office's own approved COE budget line, no CBA / project) holding the fee; the user picks the account (e.g. FMD's 5-02-99-990)
    if (seed.parent_cba_id) {
        q.set('cba', String(seed.parent_cba_id));
        q.set('cbalines', JSON.stringify(seed.lines || []));
    } else {
        q.set('coe', '1');
        q.set('amount', Number(seed.fee_amount ?? r.fee_amount).toFixed(2));
    }
    window.location.href = `${AF_RFA_PAGE}?${q}`;
}

async function af_remove(id) {
    const r = af.rows.find(x => String(x.admin_fee_id) === String(id));
    if (!(await af_confirm('Remove billing?', `DV ${r.dv_no} is removed from the table and can be picked again later.`))) return;
    await af_busy(async () => {
        const res = await af_req('DELETE', 'billings/' + id);
        af_toast(res.message, 'success');
        await af_load();
    });
}

/* ── Accounting: submit every draft to FMD ── */
async function af_submitAll() {
    const drafts = af.rows.filter(x => x.status === 'DRAFT');
    if (!drafts.length) return;
    const fee = drafts.reduce((t, r) => t + Number(r.fee_amount), 0);
    if (!(await af_confirm('Submit all to FMD?', `${drafts.length} draft billing${drafts.length === 1 ? '' : 's'} (admin fee ₱ ${af_money(fee)}) go to FMD for approval. They can no longer be removed.`))) return;
    await af_busy(async () => {
        const r = await af_req('POST', 'billings/submit');
        af_toast(r.message, 'success');
        await af_load();
    });
}

/* ── Accounting: create the Admin Fee DV from the approved billings ── */
function af_openDv() {
    af.dvPick = new Set(); // nothing ticked: the DV takes exactly one billing, the memo one or more
    af_renderDv();
    $af('af-dv-overlay').classList.add('open');
}
function af_closeDv() { $af('af-dv-overlay').classList.remove('open'); }
function af_renderDv() {
    const rows = af_freeApproved();
    $af('af-d-tbody').innerHTML = rows.map(r => `<tr class="af-pick-row${af.dvPick.has(r.admin_fee_id) ? ' picked' : ''}" data-id="${r.admin_fee_id}">
        <td class="af-chk"><input type="checkbox" ${af.dvPick.has(r.admin_fee_id) ? 'checked' : ''} aria-label="Include DV ${af_esc(r.dv_no)}"></td>
        <td><span class="nha-mono">${af_esc(r.dv_no)}</span><div class="u-text-xs u-text-muted">${af_esc(r.claimant_name || '')}</div></td>
        <td class="af-nowrap">${af_dvRfaCell(r)}</td>
        <td class="af-nowrap">${af_date(r.released_at)}</td>
        <td>${af_project(r)}</td>
        <td class="af-num">${af_money(r.gross_amount)}</td>
        <td class="af-num"><b>${af_money(r.fee_amount)}</b></td></tr>`).join('') || '<tr><td colspan="7"><div class="nha-empty nha-empty-sm"><span class="nha-empty-title">No approved billings without an Admin Fee DV.</span></div></td></tr>';
    $af('af-d-tbody').querySelectorAll('tr[data-id]').forEach(tr => tr.addEventListener('click', () => {
        const id = Number(tr.dataset.id);
        af.dvPick.has(id) ? af.dvPick.delete(id) : af.dvPick.add(id);
        af_renderDv();
    }));
    const sel = rows.filter(r => af.dvPick.has(r.admin_fee_id));
    $af('af-d-all').checked = rows.length > 0 && sel.length === rows.length;
    $af('af-d-sum').innerHTML = sel.length
        ? `<b>${sel.length}</b> billing${sel.length === 1 ? '' : 's'} · admin fee <b>₱ ${af_money(sel.reduce((t, r) => t + Number(r.fee_amount), 0))}</b>`
        : 'Nothing selected.';
    $af('af-d-memo').disabled = !sel.length;                // the memo: one or more billings
    $af('af-d-go').disabled = !sel.length;                  // the DV: exactly one billing — more than one shows an alert (af_continueDv)
    $af('af-d-go').title = 'Opens the Disbursement Voucher page with the Admin Fee DV of the ticked billing filled in (one billing per DV)';
}
// The Collect modal's RFA column: FMD's RFA for the fee (the DV's RFA) with its status, the billing DV's own RFA beneath it
function af_dvRfaCell(r) {
    const fmd = r.fee_rfa_id
        ? `<span class="nha-mono">${af_esc(r.fee_rfa_number)}</span> <span class="u-text-xs ${af_rfaApproved(r) ? 'u-text-success' : 'u-text-muted'}">${af_esc(r.fee_rfa_status || '')}</span>`
        : '<span class="u-text-xs u-text-muted">Awaiting FMD\'s RFA</span>';
    return fmd + (r.rfa_number ? `<div class="u-text-xs u-text-muted" title="The billing DV's RFA">Billing: ${af_esc(r.rfa_number)}</div>` : '');
}
function af_continueDv() {
    const picked = af_freeApproved().filter(r => af.dvPick.has(r.admin_fee_id));
    const ids = picked.map(r => r.admin_fee_id);
    if (!ids.length) return;
    const warn = (title, msg) => {
        if (window.Swal) Swal.fire({ icon: 'warning', title, text: msg, confirmButtonText: 'OK' });
        else window.alert(msg);
    };
    if (ids.length > 1) {
        warn('Select only one billing', `You ticked ${ids.length} billings. An Admin Fee DV is for one billing only, on the RFA FMD raised for its fee — tick just one. `
            + '(To request the fund transfer for several billings, use Create FTLA Request Memo.)');
        return;
    }
    // the DV cites FMD's RFA for the fee, so it can only be made once that RFA is Approved (AdminFeeService::validateDvLink() says the same)
    const r = picked[0];
    if (!af_rfaApproved(r)) {
        warn('RFA not ready', r.fee_rfa_id
            ? `FMD's RFA ${r.fee_rfa_number} for billing DV ${r.dv_no} is not Approved yet (now: ${r.fee_rfa_status || 'no status'}). The Admin Fee DV can be made once it is.`
            : `FMD has not created the RFA for billing DV ${r.dv_no}'s admin fee yet. FMD creates it on this page ("Create RFA"); the Admin Fee DV can be made once it is Approved.`);
        return;
    }
    // the Disbursement Voucher page opens its New Disbursement Voucher form filled in for this billing (voucher.php → vf_openForAdminFee)
    window.location.href = `${AF_VOUCHER}?admin_fee=${ids[0]}`;
}

// The FTLA page opens its FTLA Request Memo (the memo to Treasury asking for the fund transfer) filled in: the total fee and what it covers.
// The memo is saved there (Submit to Treasury, as a Draft FTLA) and links the ticked billings, which then leave this Collect list.
function af_requestMemo() {
    const rows = af_freeApproved().filter(r => af.dvPick.has(r.admin_fee_id));
    if (!rows.length) return;
    const fee = Math.round(rows.reduce((t, r) => t + Number(r.fee_amount), 0) * 100) / 100;
    const rates = [...new Set(rows.map(r => af_pct(r.rate)))].join(', ');
    const particulars = `administration fee (${rates}) on ${rows.length} project billing${rows.length === 1 ? '' : 's'} approved by FMD (DV ${rows.map(r => r.dv_no).join(', ')})`;
    const q = new URLSearchParams({ ftla_request: '1', amount: fee.toFixed(2), particulars, subject: 'Request for Fund Transfer — Administration Fee',
        type: 'ADMIN_FEE_FUND_TRANSFER',      // the memo's Type (FtlaService::MEMO_TRANSFER_TYPES)
        // the Admin Fee memo's titles: FOR Treasury, THRU the Accounting Division Manager, signed by the Accounting Section Chief
        for_title: 'Treasury Department Manager', thru_title: 'Accounting Division Manager', sig_title: 'Accounting Section Chief',
        // the billings it requests: linked when the memo is submitted, so they leave this Collect Admin Fee list (AdminFeeService::linkMemo())
        admin_fee_ids: rows.map(r => r.admin_fee_id).join(',') });
    // the memo has one RFA No. field: filled only when every ticked billing has the same RFA (otherwise the user picks it) — FMD's RFA for the fee
    // when the billing has one, else the billing DV's RFA
    const rfas = [...new Set(rows.map(r => (r.fee_rfa_id ? r.fee_rfa_number : r.rfa_number) || ''))];
    if (rfas.length === 1 && rfas[0]) q.set('rfa', rfas[0]);
    window.location.href = `${AF_FTLA}?${q}`;
}

/* ── Select Billing DVs ── */
async function af_openPick() {
    if (!af.rate) { af_toast('There is no Active admin fee rate — set one on the Admin Fee Rates page first.', 'warning'); return; }
    af.picked.clear();
    $af('af-pick-overlay').classList.add('open');
    await af_loadAvail();
}
function af_closePick() { $af('af-pick-overlay').classList.remove('open'); }

async function af_loadAvail() {
    const q = new URLSearchParams({ search: $af('af-p-search').value.trim(), program_code: $af('af-p-program').value,
        released_from: $af('af-p-from').value, released_to: $af('af-p-to').value });
    await af_busy(async () => {
        const r = await af_req('GET', 'available-dvs?' + q);
        af.avail = r.data;
        if (!af.programsLoaded) {
            $af('af-p-program').insertAdjacentHTML('beforeend', r.programs.map(p => `<option value="${af_esc(p.program_code)}">${af_esc(p.program_code)} — ${af_esc(p.program_name)}</option>`).join(''));
            af.programsLoaded = true;
        }
        af_renderPick();
    });
}
function af_renderPick() {
    const tb = $af('af-p-tbody');
    if (!af.avail.length) {
        tb.innerHTML = '<tr><td colspan="8"><div class="nha-empty nha-empty-sm"><span class="nha-empty-title">No released project billings to add.</span><div class="nha-empty-text">Every released billing that matches is already in the table.</div></div></td></tr>';
    } else {
        tb.innerHTML = af.avail.map(d => `<tr class="af-pick-row${af.picked.has(d.dv_id) ? ' picked' : ''}" data-dv="${d.dv_id}">
            <td class="af-chk"><input type="checkbox" ${af.picked.has(d.dv_id) ? 'checked' : ''} aria-label="Select DV ${af_esc(d.dv_no)}"></td>
            <td><span class="nha-mono">${af_esc(d.dv_no)}</span><div class="u-text-xs u-text-muted">${af_esc(d.claimant_name || '')}</div></td>
            <td><div class="af-part" title="${af_esc(d.particulars || '')}">${af_esc(d.particulars || '—')}</div></td>
            <td class="af-nowrap">${af_date(d.released_at)}</td>
            <td>${af_project(d)}</td>
            <td>${af_esc(d.rc_name || d.rc_id || '—')}</td>
            <td>${af_esc(d.fund)}</td>
            <td class="af-num">${af_money(d.gross_amount)}</td></tr>`).join('');
        tb.querySelectorAll('.af-pick-row').forEach(tr => tr.addEventListener('click', () => {
            const id = Number(tr.dataset.dv);
            af.picked.has(id) ? af.picked.delete(id) : af.picked.add(id);
            af_renderPick();
        }));
    }
    const sel = af.avail.filter(d => af.picked.has(d.dv_id));
    $af('af-p-all').checked = af.avail.length > 0 && sel.length === af.avail.length;
    $af('af-p-sum').innerHTML = sel.length
        ? `<b>${sel.length}</b> selected · billing amount <b>₱ ${af_money(sel.reduce((s, d) => s + d.gross_amount, 0))}</b>`
        : 'Nothing selected.';
    $af('af-p-add').disabled = !sel.length;
}
async function af_addPicked() {
    const ids = af.avail.filter(d => af.picked.has(d.dv_id)).map(d => d.dv_id);
    if (!ids.length) return;
    await af_busy(async () => {
        const r = await af_req('POST', 'billings', { dv_ids: ids });
        af_toast(r.message, 'success');
        af_closePick();
        await af_load();
    });
}

/* ── Export Schedule (.xlsx) — GET /admin-fee/schedule/export (AdminFeeService::scheduleXlsx(), plan AFEE-SCHED-1210) ──
   One fund (program › sub-program) for a quarter or a custom month range; admin expenses and the signatories are typed here
   (the signatories are remembered in localStorage, the expenses are not). The file comes back as base64 JSON and is saved as a blob. */
const AF_SIGN_KEY = 'fims.adminFee.scheduleSignatories';
const AF_SIGNERS = { prepared: 'Sr. Corporate Accountant', reviewed: 'Chief Corporate Accountant', certified: 'Division Manager, BAPD' };   // default positions (BAPD workbooks)
const af_ym = (y, m) => `${y}-${String(m).padStart(2, '0')}`;
async function af_openExport() {
    const now = new Date(new Date().toLocaleString('en-US', { timeZone: 'Asia/Manila' }));
    if (!$af('af-x-year').value) {
        $af('af-x-year').value = now.getFullYear();
        $af('af-x-q').value = String(Math.floor(now.getMonth() / 3) + 1);
        af_syncExportPeriod();
    }
    let saved = {};
    try { saved = JSON.parse(localStorage.getItem(AF_SIGN_KEY) || '{}') || {}; } catch (e) { saved = {}; }
    Object.keys(AF_SIGNERS).forEach(k => {
        $af(`af-x-${k}-name`).value = saved[k]?.name ?? $af(`af-x-${k}-name`).value;
        $af(`af-x-${k}-position`).value = saved[k]?.position ?? ($af(`af-x-${k}-position`).value || AF_SIGNERS[k]);
    });
    $af('af-x-overlay').classList.add('open');
    // the funds that have billings (from the schedule route; any period gives the same list)
    const sel = $af('af-x-fund'), keep = sel.value;
    try {
        const r = await af_req('GET', 'schedule');
        af.funds = r.data?.funds || [];
        sel.innerHTML = af.funds.length
            ? af.funds.map((f, i) => `<option value="${i}">${af_esc(f.program_code)} ${af_esc(f.program_name || '')} › ${af_esc(f.sub_program_name || f.sub_program_code || '(no sub-program)')} (${f.billings})</option>`).join('')
            : '<option value="">No billings yet</option>';
        if (keep !== '' && sel.querySelector(`option[value="${keep}"]`)) sel.value = keep;
    } catch (e) {
        af.funds = [];
        sel.innerHTML = '<option value="">The funds could not be loaded</option>';
        af_toast(e.message, 'error');
    }
    $af('af-x-go').disabled = !af.funds.length;
    af_xLoad();
}
function af_closeExport() { $af('af-x-overlay').classList.remove('open'); }
// Quarter + year fill From / To; "Custom months…" shows them for editing.
function af_syncExportPeriod() {
    const q = $af('af-x-q').value, y = parseInt($af('af-x-year').value, 10);
    $af('af-x-custom').hidden = q !== 'custom';
    if (q !== 'custom' && y) {
        $af('af-x-from').value = af_ym(y, (q - 1) * 3 + 1);
        $af('af-x-to').value = af_ym(y, (q - 1) * 3 + 3);
    }
}
/* ── the preview: GET /admin-fee/schedule (the same data scheduleXlsx() writes) drawn as the sheet, beside the form ── */
const AF_XCOLS = [['Date', 11], ['JEV No.', 15], ['DV No.', 12], ['Check #', 11], ['Fund (RFA)', 14], ['SARO', 18], ['Region', 18],
    ['Payee', 26], ['Project', 28], ['Particulars', 46], ['Amount', 17], ['', 15],
    ['Admin Fee for Collection (With Available Fund)', 17], ['Balance (No Available Fund)', 16], ['Remarks', 28]];   // as scheduleXlsx(): [heading, width in characters]
const af_xRate = v => String(parseFloat(Number(v).toFixed(4)));   // 3.0000 → "3"
// Fetch the schedule for the fund + period in the form (debounced; a late answer for an older choice is dropped).
function af_xLoad() {
    clearTimeout(af.xTimer);
    af.xTimer = setTimeout(async () => {
        const f = af.funds?.[parseInt($af('af-x-fund').value, 10)];
        const from = $af('af-x-from').value, to = $af('af-x-to').value;
        const seq = (af.xSeq = (af.xSeq || 0) + 1);
        const box = $af('af-x-preview');
        if (!f || !from || !to) { af.xData = null; box.innerHTML = '<div class="ftla-preview-placeholder">Pick the fund and the period.</div>'; af_xSummary(); return; }
        if (to < from) { af.xData = null; box.innerHTML = '<div class="ftla-preview-placeholder">The To month is before the From month.</div>'; af_xSummary(); return; }
        box.innerHTML = '<div class="nha-loader"><div class="nha-spinner-sm"></div> Loading the preview…</div>';
        try {
            const q = new URLSearchParams({ program_code: f.program_code || '', sub_program_code: f.sub_program_code || '', from, to });
            const r = await af_req('GET', 'schedule?' + q.toString());
            if (seq !== af.xSeq) return;
            af.xData = r.data;
            $af('af-x-exp-group').hidden = !af_xShowExp();
            af_xRender();
        } catch (e) {
            if (seq !== af.xSeq) return;
            af.xData = null;
            box.innerHTML = `<div class="ftla-preview-placeholder">${af_esc(e.message)}</div>`;
            af_xSummary();
        }
    }, 250);
}
// Whether the schedule shows "Less: Admin Expenses for the period" — the server decides (AdminFeeService::SHOW_ADMIN_EXPENSES).
function af_xShowExp() { return !!af.xData?.show_expenses; }
// The typed admin expenses: a number ≥ 0 (commas allowed), 0 when empty or hidden, null when invalid.
function af_xExpenses() {
    if (!af_xShowExp()) return 0;
    const v = $af('af-x-exp').value.replace(/,/g, '').trim();
    if (v === '') return 0;
    const n = Number(v);
    return Number.isFinite(n) && n >= 0 ? Math.round(n * 100) / 100 : null;
}
function af_xSummary() {
    const d = af.xData, exp = af_xExpenses(), out = $af('af-x-sum');
    if (!d) { out.textContent = ''; return; }
    const lines = d.months.reduce((n, m) => n + m.lines.length, 0) + d.prior.lines.length;
    out.innerHTML = `<b>${lines}</b> line${lines === 1 ? '' : 's'} · fee <b>₱ ${af_money(d.totals.total.fee)}</b> · to be collected `
        + (exp === null ? '<span class="nha-fm-hint-danger">— check the admin expenses</span>' : `<b>₱ ${af_money(d.totals.to_collect - exp)}</b>`);
}
// Draw af.xData the way scheduleXlsx() lays out the sheet (same rows, columns, labels and footnotes).
function af_xRender() {
    const d = af.xData;
    af_xSummary();
    if (!d) return;
    const exp = af_xExpenses();
    const all = [...d.months.flatMap(m => m.lines), ...d.prior.lines];
    const rates = [...new Set(all.map(l => af_xRate(l.rate)))];
    const rate = rates.length === 1 ? rates[0] : (rates.length === 0 ? af_xRate(af.rate?.rate ?? 3) : '');
    const N = AF_XCOLS.length;
    const td = (v, cls = '', span = 1) => `<td${cls ? ` class="${cls}"` : ''}${span > 1 ? ` colspan="${span}"` : ''}>${v}</td>`;
    const blank = n => (n > 0 ? `<td colspan="${n}"></td>` : '');
    const money = v => af_money(v);
    const sums = (t, cls) => ['amount', 'fee', 'with_fund', 'no_fund'].map(k => td(money(t[k]), cls)).join('');
    const date = v => { if (!v) return ''; const [y, m, dd] = String(v).slice(0, 10).split('-'); return `${m}/${dd}/${y}`; };
    const line = l => '<tr>'
        + [date(l.date), l.jev_no, l.dv_no, l.check_no, l.rfa].map(v => td(af_esc(v ?? ''), 'x-c x-ctr')).join('')
        + [l.saro, l.region, l.payee, l.project, l.particulars].map(v => td(af_esc(v ?? ''), 'x-c')).join('')
        + td(money(l.amount), 'x-c x-num') + td(money(l.fee), 'x-c x-num')
        + td(l.with_fund ? money(l.with_fund) : '', 'x-c x-num') + td(l.no_fund ? money(l.no_fund) : '', 'x-c x-num')
        + td(af_esc([l.remarks, l.below_rate ? 'Fee below the rate**' : ''].filter(Boolean).join('; ')), 'x-c') + '</tr>';
    const totalRow = (label, t, lblCls, numCls) => `<tr>${blank(9)}${td(af_esc(label), lblCls)}${sums(t, numCls)}${blank(1)}</tr>`;
    const gap = `<tr><td colspan="${N}"></td></tr>`;

    let h = `<tr>${td('Administration Fee of ' + af_esc(d.fund.title), 'x-title', N)}</tr>`
        + `<tr>${td('For the period ' + af_esc(d.period.label), 'x-sub', N)}</tr>` + gap
        + '<tr>' + AF_XCOLS.map(([t], i) => td(af_esc(i === 11 ? `${rate !== '' ? rate + '% ' : ''}Admin Fee*` : t), 'x-hd')).join('') + '</tr>';
    d.months.forEach(m => {
        h += `<tr>${td(af_esc(m.label), 'x-month', 4)}${blank(N - 4)}</tr>`;
        h += m.lines.length ? m.lines.map(line).join('') : `<tr>${td('', 'x-none')}${td('No transactions', 'x-none', N - 1)}</tr>`;
        h += totalRow('Total ' + m.label.toLowerCase().replace(/\b\w/g, c => c.toUpperCase()), m.subtotal, 'x-slbl', 'x-snum') + gap;
    });
    if (d.prior.lines.length) {
        h += `<tr>${td('ADDITIONAL (FROM PRIOR PERIODS)', 'x-month', 6)}${blank(N - 6)}</tr>` + d.prior.lines.map(line).join('')
            + totalRow('Total prior periods', d.prior.subtotal, 'x-slbl', 'x-snum') + gap;
    }
    h += totalRow('TOTAL DISBURSEMENTS FOR THE PERIOD OF ' + String(d.period.label).toUpperCase(), d.totals.total, 'x-slbl', 'x-snum x-tot');
    if (af_xShowExp()) h += `<tr>${blank(9)}${td('Less: Admin Expenses for the period', 'x-slbl')}${blank(2)}${td(exp === null ? '—' : money(exp), 'x-snum x-tot')}${blank(2)}</tr>`;
    h += `<tr>${blank(9)}${td('ADMIN FEE TO BE COLLECTED', 'x-slbl')}${blank(2)}${td(exp === null ? '—' : money(d.totals.to_collect - exp), 'x-snum x-grand')}${blank(2)}</tr>` + gap;
    const rateTxt = rate !== '' ? rate : '3';
    h += `<tr>${td(`*Administration Fee of ${rateTxt}% is based on the attached MC 2016-050, as amended.`, 'x-note', N)}</tr>`;
    if (d.below_rate) h += `<tr>${td(`**Administration Fee is less than ${rateTxt}% to make it equivalent to the remaining / available funds.`, 'x-note', N)}</tr>`;
    if (all.some(l => !['APPROVED', 'DISAPPROVED'].includes(l.status))) {
        h += `<tr>${td('Lines not yet decided by FMD (Draft / For FMD Approval) are in the fee column only, not in With / No Available Fund.', 'x-note', N)}</tr>`;
    }
    h += gap + gap;
    // signatories: Prepared by (col 0) · Reviewed by (col 7) · Certified correct (col 11)
    const SIG = [['PREPARED BY:', 'prepared', 7], ['REVIEWED BY:', 'reviewed', 4], ['CERTIFIED CORRECT:', 'certified', 4]];
    const sigRow = fn => '<tr>' + SIG.map(([lbl, k, span]) => fn(lbl, k, span)).join('') + '</tr>';
    h += sigRow((lbl, k, span) => td(lbl, 'x-sig', span)) + gap + gap
        + sigRow((lbl, k, span) => td(af_esc($af(`af-x-${k}-name`).value.trim().toUpperCase()), 'x-sig', span))
        + sigRow((lbl, k, span) => td(af_esc($af(`af-x-${k}-position`).value.trim()), '', span));

    const px = AF_XCOLS.map(([, w]) => Math.round(w * 7));   // ~7 px per Excel character
    const cols = px.map(w => `<col style="width:${w}px">`).join('');
    $af('af-x-preview').innerHTML = `<div class="nha-xls-sheet"><table class="nha-xls" style="width:${px.reduce((a, b) => a + b, 0)}px"><colgroup>${cols}</colgroup><tbody>${h}</tbody></table></div>`;
    af_xZoom();
}
// 100% / 75% scroll sideways (the sheet is ~2,000 px wide, as in Excel); "Fit to width" shrinks the whole sheet into the pane.
function af_xZoom() {
    const sheet = $af('af-x-preview').querySelector('.nha-xls-sheet');
    if (!sheet) return;
    const z = $af('af-x-zoom').value;
    sheet.style.zoom = 1;
    sheet.style.zoom = z === 'fit' ? Math.min(1, ($af('af-x-preview').clientWidth - 2) / sheet.offsetWidth) : z;
}
async function af_export() {
    const f = af.funds?.[parseInt($af('af-x-fund').value, 10)];
    if (!f) { af_toast('Pick the fund first.', 'warning'); return; }
    af_syncExportPeriod();
    const from = $af('af-x-from').value, to = $af('af-x-to').value;
    if (!from || !to) { af_toast('Give the period (From and To months).', 'warning'); return; }
    if (to < from) { af_toast('The To month is before the From month.', 'warning'); return; }
    const exp = af_xShowExp() ? $af('af-x-exp').value.replace(/,/g, '').trim() : '';
    if (exp !== '' && !(Number(exp) >= 0)) { af_toast('The admin expenses must be a number, zero or more.', 'warning'); return; }

    const sign = {};
    const q = new URLSearchParams({ program_code: f.program_code || '', sub_program_code: f.sub_program_code || '', from, to, expenses: exp });
    Object.keys(AF_SIGNERS).forEach(k => {
        sign[k] = { name: $af(`af-x-${k}-name`).value.trim(), position: $af(`af-x-${k}-position`).value.trim() };
        q.set(`${k}_name`, sign[k].name);
        q.set(`${k}_position`, sign[k].position);
    });
    try { localStorage.setItem(AF_SIGN_KEY, JSON.stringify(sign)); } catch (e) { /* private mode: not remembered */ }

    const btn = $af('af-x-go'), label = btn.textContent;
    btn.disabled = true; btn.textContent = 'Generating…';
    try {
        const json = await af_req('GET', 'schedule/export?' + q.toString());
        const bin = atob(json.data), bytes = new Uint8Array(bin.length);
        for (let i = 0; i < bin.length; i++) bytes[i] = bin.charCodeAt(i);
        const a = document.createElement('a');
        a.href = URL.createObjectURL(new Blob([bytes], { type: json.mime })); a.download = json.filename;
        document.body.appendChild(a); a.click(); a.remove();
        setTimeout(() => URL.revokeObjectURL(a.href), 1000);
        af_toast(`Downloaded ${json.filename}`, 'success');
        af_closeExport();
    } catch (e) {
        af_toast(e.message, 'error');
    } finally {
        btn.disabled = false; btn.textContent = label;
    }
}
</script>
