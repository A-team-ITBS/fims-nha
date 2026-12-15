<?php
/**
 * pcv-replenish-form.php
 *
 * "Replenish Petty Cash Fund" modal — included by app/pages/pcf-page.php (Petty Cash Voucher tab, next to the filters).
 * JS namespace: pcvr_   HTML ID prefix: pcvr-
 *
 *   pcvr_open()   uses the fund picked in the tab's Fund filter, asks for the period covered, and shows the summary for it:
 *                 total authorized amount, unliquidated PCVs, and the liquidated-but-unreplenished expenses.
 *
 * Fund liquidation & replenishment (steps 7-13): this modal ("New Replenishment", opened from the Replenishments tab) shows the summary and the PCV picker,
 * and "Create Replenishment" stores a DRAFT record that claims the ticked PCVs (PettyCashVoucherService, "01 - table/68"). The record then lives in the
 * Replenishments tab (pcvr_loadTab): Create RFA (RFA / LAA Memo Request, which writes the RFA back) -> once that RFA is Approved, Create DV
 * (Voucher?pcf=&pcr=) -> once the DV is Released, Submit to Accounting (the Replenishment Review tab, form/pcf-review-form.php).
 * Backend: /petty-cash-vouchers/replenishment-summary and /replenishments.
 * Depends on pcf-page.php for: pcf_api, pcf_esc, pcf_money, pcf_toast.
 */
?>
<style>
#pcvr-overlay .pcvr-grid2 { display:grid;grid-template-columns:1fr 1fr;gap:12px; }
#pcvr-overlay .pcvr-lbl { display:block;font-size:11px;font-weight:700;text-transform:uppercase;letter-spacing:.04em;color:var(--afims-text-muted, #62657E);margin-bottom:5px; }
#pcvr-overlay .pcvr-inp { width:100%;padding:9px 10px;border:1.5px solid var(--afims-border, #E4ECF2);border-radius:8px;font-size:13px;background:var(--afims-surface, #fff);box-sizing:border-box; }
#pcvr-overlay .pcvr-cards { display:grid;grid-template-columns:repeat(3,1fr);gap:12px;margin-top:16px; }
#pcvr-overlay .pcvr-card { border:1px solid var(--afims-border, #E4ECF2);border-radius:12px;padding:14px 16px;background:var(--afims-surface, #fff); }
#pcvr-overlay .pcvr-card-k { font-size:10px;font-weight:700;text-transform:uppercase;letter-spacing:.05em;color:var(--afims-text-muted, #62657E); }
#pcvr-overlay .pcvr-card-v { font-size:20px;font-weight:700;margin-top:6px;color:var(--afims-heading, #000E3E);font-variant-numeric:tabular-nums; }
#pcvr-overlay .pcvr-card-s { font-size:11px;color:var(--afims-text-muted, #62657E);margin-top:3px; }
.pcvr-record { background:#fff;border:1px solid var(--afims-border, #E4ECF2);border-radius:10px;padding:16px 18px;overflow-x:auto; }
.pcvr-rec-title { text-align:center;font-weight:700;font-size:15px;color:var(--afims-heading, #000E3E);letter-spacing:.03em; }
.pcvr-rec-sub { text-align:center;font-size:12px;color:var(--afims-text-muted, #62657E);margin-bottom:10px; }
.pcvr-rec-meta { font-size:12px;margin-bottom:8px; }
.pcvr-tbl { border-collapse:collapse;font-size:11.5px;min-width:100%; }
.pcvr-tbl th, .pcvr-tbl td { border:1px solid #b9c0cc;padding:4px 6px;vertical-align:middle; }
.pcvr-tbl th { background:var(--afims-surface-subtle, #F4F7FA);text-align:center;font-weight:700; }
.pcvr-tbl td.n { text-align:right;font-variant-numeric:tabular-nums;white-space:nowrap; }
.pcvr-tbl tr.tot td { font-weight:700;background:var(--afims-surface-subtle, #F4F7FA); }
.pcvr-cert { margin-top:14px;font-size:12px;line-height:1.5; }
.pcvr-cert-sig { margin-top:18px;text-align:center;font-weight:700; }
.pcvr-cert-sig small { display:block;font-weight:400;font-size:11px; }
#pcvr-overlay .pcvr-sec { font-size:13px;font-weight:700;color:#fff;background:var(--afims-heading, #000E3E);margin:20px 0 10px;padding:9px 14px;border-radius:8px;text-transform:uppercase;letter-spacing:.02em; }
#pcvr-overlay .pcvr-pick { border:1px solid var(--afims-border, #E4ECF2);border-radius:12px;overflow:hidden; }
#pcvr-overlay .pcvr-ptbl { width:100%;border-collapse:collapse;font-size:13px; }
#pcvr-overlay .pcvr-ptbl th { padding:9px 12px;font-size:11.5px;font-weight:700;text-transform:uppercase;letter-spacing:.02em;color:var(--afims-text-muted, #475069);background:var(--afims-surface-subtle, #F4F7FA);text-align:left; }
#pcvr-overlay .pcvr-ptbl td { padding:9px 12px;border-top:1px solid var(--afims-border, #E4ECF2);vertical-align:top; }
#pcvr-overlay .pcvr-ptbl tr.off td { opacity:.5; }
#pcvr-overlay .pcvr-ptbl .r { text-align:right;font-variant-numeric:tabular-nums;white-space:nowrap; }
#pcvr-overlay .pcvr-ptbl input[type=checkbox] { width:16px;height:16px;cursor:pointer; }
#pcvr-overlay .pcvr-pick-foot { display:flex;justify-content:space-between;padding:10px 14px;background:var(--afims-surface-subtle, #F4F7FA);border-top:1px solid var(--afims-border, #E4ECF2);font-size:13px;font-weight:700; }
@media (max-width:760px) { #pcvr-overlay .pcvr-grid2, #pcvr-overlay .pcvr-cards { grid-template-columns:1fr; } }
</style>

<div class="nha-overlay" id="pcvr-overlay" role="dialog" aria-modal="true">
    <div class="nha-modal" style="width:100%;max-width:94vw;">
        <div class="nha-modal-hdr">
            <div class="nha-modal-title">New Replenishment</div>
            <button type="button" class="nha-modal-close" onclick="pcvr_close()">&times;</button>
        </div>
        <div class="nha-modal-body">
            <p id="pcvr-fund" style="margin:0 0 14px;font-size:13px;font-weight:600;color:var(--afims-heading, #000E3E);">—</p>
            <p class="pcvr-lbl" style="margin-bottom:8px;">Period Covered</p>
            <div class="pcvr-grid2">
                <div><label class="pcvr-lbl" for="pcvr-from">From</label><input type="date" class="pcvr-inp" id="pcvr-from" onchange="pcvr_load()"></div>
                <div><label class="pcvr-lbl" for="pcvr-to">To</label><input type="date" class="pcvr-inp" id="pcvr-to" onchange="pcvr_load()"></div>
            </div>
            <p id="pcvr-msg" style="margin:12px 0 0;font-size:12px;color:var(--afims-text-muted, #62657E);">Pick the period to liquidate and replenish.</p>
            <div class="pcvr-cards" id="pcvr-cards" style="display:none;">
                <div class="pcvr-card"><div class="pcvr-card-k">Total Authorized Amount</div><div class="pcvr-card-v" id="pcvr-auth">₱0.00</div><div class="pcvr-card-s" id="pcvr-auth-s"></div></div>
                <div class="pcvr-card"><div class="pcvr-card-k">Unliquidated PCVs</div><div class="pcvr-card-v" id="pcvr-unliq">₱0.00</div><div class="pcvr-card-s" id="pcvr-unliq-s"></div></div>
                <div class="pcvr-card"><div class="pcvr-card-k">Unreplenished Expenses</div><div class="pcvr-card-v" id="pcvr-unrep">₱0.00</div><div class="pcvr-card-s" id="pcvr-unrep-s"></div></div>
            </div>
            <div id="pcvr-pick-wrap" style="display:none;">
                <p class="pcvr-sec">Liquidated PCVs in this period — choose what to replenish</p>
                <div class="pcvr-pick">
                    <table class="pcvr-ptbl">
                        <thead><tr><th style="width:36px;"><input type="checkbox" id="pcvr-all" onchange="pcvr_toggleAll(this.checked)" title="Select all"></th>
                            <th>PCV No.</th><th>Date</th><th>Particulars</th><th class="r">Amount Granted</th><th class="r">Actual Paid</th><th class="r">Excess / Additional</th></tr></thead>
                        <tbody id="pcvr-pick-body"></tbody>
                    </table>
                    <div class="pcvr-pick-foot"><span id="pcvr-pick-count">0 of 0 selected</span><span id="pcvr-pick-total">₱0.00</span></div>
                </div>
            </div>
        </div>
        <div class="nha-modal-foot">
            <button type="button" class="nha-btn nha-btn-ghost" id="pcvr-show-record" onclick="pcvr_showRecord()" disabled>Petty Cash Fund Record</button>
            <button type="button" class="nha-btn nha-btn-primary" id="pcvr-submit" onclick="pcvr_saveRep()" disabled>Create Replenishment</button>
        </div>
    </div>
</div>

<!-- Petty Cash Fund Record preview (Annex A) — opened from the footer button above; Print opens the record on its own page. -->
<div class="nha-overlay" id="pcvr-prev-overlay" role="dialog" aria-modal="true">
    <div class="nha-modal" style="width:100%;max-width:94vw;">
        <div class="nha-modal-hdr">
            <div class="nha-modal-title">Petty Cash Fund Record</div>
            <button type="button" class="nha-modal-close" onclick="pcvr_closeRecord()">&times;</button>
        </div>
        <div class="nha-modal-body"><div id="pcvr-record" class="pcvr-record"></div></div>
        <div class="nha-modal-foot">
            <button type="button" class="nha-btn nha-btn-ghost" onclick="pcvr_closeRecord()">Close</button>
            <button type="button" class="nha-btn nha-btn-primary" onclick="pcvr_printRecord()">
                <svg width="14" height="14" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" style="margin-right:4px;vertical-align:-2px;"><path stroke-linecap="round" stroke-linejoin="round" d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z"/></svg>Print
            </button>
        </div>
    </div>
</div>

<script>
let pcvr_fundId = null;
let pcvr_seq = 0;
let pcvr_amount = 0;
let pcvr_data = null;   // last summary (record + period) — what the preview / print show
const $pcvr = id => document.getElementById(id);

function pcvr_open() {
    const sel = $pcf('pcvr-t-fund');
    if (!sel.value && sel.options.length === 2) sel.value = sel.options[1].value;   // only one fund: take it
    pcvr_fundId = sel?.value || '';
    if (!pcvr_fundId) { pcf_toast('Pick a Petty Cash Fund in the filter first.', 'warning'); return; }
    $pcvr('pcvr-fund').textContent = sel.options[sel.selectedIndex]?.text || '';
    // default period: the current month
    const now = new Date(), pad = n => String(n).padStart(2, '0');
    const last = new Date(now.getFullYear(), now.getMonth() + 1, 0).getDate();
    $pcvr('pcvr-from').value = `${now.getFullYear()}-${pad(now.getMonth() + 1)}-01`;
    $pcvr('pcvr-to').value   = `${now.getFullYear()}-${pad(now.getMonth() + 1)}-${pad(last)}`;
    document.getElementById('pcvr-overlay').classList.add('open'); document.body.style.overflow = 'hidden';
    pcvr_load();
}
/* ── Replenishment records (the Replenishments tab) ───────────────────────────────────────────────────────────────────────
   "Create Replenishment" stores what is ticked above as a DRAFT record (POST /petty-cash-vouchers/replenishments), which claims those PCVs.
   Each record then goes: Create RFA -> (RFA approved) Create DV -> (DV Released) Submit to Accounting -> Accounting verifies. */
let pcvr_reps = [];

async function pcvr_saveRep() {
    const from = $pcvr('pcvr-from').value, to = $pcvr('pcvr-to').value, ids = pcvr_selectedIds();
    if (!pcvr_fundId || !from || !to || !ids.length) return;
    if (!await pcf_confirm('Create this replenishment?', `${ids.length} liquidated PCV${ids.length === 1 ? '' : 's'} will be claimed and can no longer be added to another replenishment. You raise its RFA next.`, 'Create')) return;
    $pcvr('pcvr-submit').disabled = true;
    try {
        const json = await pcf_api('/petty-cash-vouchers/replenishments', {
            method: 'POST', headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ petty_cash_fund_id: Number(pcvr_fundId), from, to, pcv_ids: ids }),
        });
        pcf_toast(json.message || 'Replenishment created.', 'success');
        pcvr_close();
        pcvr_loadTab();
    } catch (e) {
        pcf_toast(e.message, 'error');
        pcvr_load(true);
    }
}

/* The tab: fund filter (from the funds the page already loaded), status, search. */
function pcvr_fillFunds() {
    const sel = $pcf('pcvr-t-fund'), keep = sel.value;
    sel.innerHTML = '<option value="">All Funds</option>' + (typeof pcv_funds !== 'undefined' ? pcv_funds : []).map(f =>
        `<option value="${Number(f.petty_cash_fund_id)}">${pcf_esc(f.pcf_number)} — ${pcf_esc(f.officer_name || '')}</option>`).join('');
    sel.value = keep;
}
function pcvr_bindEvents() {
    ['pcvr-t-fund', 'pcvr-t-status'].forEach(id => $pcf(id).addEventListener('change', pcvr_renderTab));
    $pcf('pcvr-t-search').addEventListener('input', pcvr_renderTab);
}
async function pcvr_loadTab() {
    pcvr_fillFunds();
    try {
        pcvr_reps = (await pcf_api('/petty-cash-vouchers/replenishments')).data || [];
        pcvr_renderTab();
    } catch (e) {
        $pcf('pcvr-t-body').innerHTML = `<tr><td colspan="10" style="padding:16px;text-align:center;font-size:12px;">${pcf_esc(e.message)}</td></tr>`;
    }
}

function pcvr_renderTab() {
    const fund = $pcf('pcvr-t-fund').value, st = $pcf('pcvr-t-status').value, q = $pcf('pcvr-t-search').value.trim().toLowerCase();
    const rows = pcvr_reps.filter(r => (!fund || String(r.petty_cash_fund_id) === fund) && (!st ? true : r.status === st)
        && (!q || [r.replenishment_no, r.pcf_number, r.officer_name, r.rfa_reference_no, r.dv_no].some(v => String(v || '').toLowerCase().includes(q))));
    $pcf('pcvr-t-count').textContent = rows.length;
    if (!rows.length) { $pcf('pcvr-t-body').innerHTML = '<tr><td colspan="10" style="padding:16px;text-align:center;font-size:12px;color:var(--afims-text-muted, #62657E);">No replenishments.</td></tr>'; return; }
    const short = iso => String(iso || '').slice(0, 10);
    $pcf('pcvr-t-body').innerHTML = rows.map((r, n) => {
        const id = Number(r.replenishment_id);
        const rfaApproved = String(r.rfa_status_name || '').toLowerCase() === 'approved';
        const released = String(r.dv_status_name || '').toUpperCase() === 'RELEASED';
        let label, color;
        if (r.status === 'DRAFT') {
            [label, color] = !r.allocation_id ? ['Draft — raise RFA', '#64748B'] : !rfaApproved ? [`RFA ${r.rfa_status_name || 'pending'}`, '#2563EB']
                : !r.dv_id ? ['RFA approved — create DV', '#16A34A'] : !released ? ['DV in process', '#2563EB'] : ['DV released — submit to Accounting', '#D97706'];
        } else {
            [label, color] = ({ FOR_REVIEW: ['With Accounting', '#D97706'], APPROVED: ['Verified', '#16A34A'], RETURNED: ['Returned', '#DC2626'], CANCELLED: ['Cancelled', '#64748B'] })[r.status] || [r.status, '#64748B'];
        }
        const btn = (txt, fn, cls = 'nha-btn-ghost', arg = id) => `<button type="button" class="nha-btn ${cls}" style="padding:4px 10px;font-size:11px;margin-left:4px;" onclick="${fn}(${arg})">${txt}</button>`;
        let act = '';
        if (r.status === 'DRAFT') {
            if (!r.allocation_id) act = btn('Create RFA', 'pcvr_createRfa', 'nha-btn-primary') + btn('Cancel', 'pcvr_cancelRep');
            else if (!r.dv_id) act = rfaApproved ? btn('Create DV', 'pcvr_createDv', 'nha-btn-primary') + btn('View RFA', 'pcvr_viewRfa') : btn('View RFA', 'pcvr_viewRfa');
            else act = (released ? btn('Submit to Accounting', 'pcvr_submitRep', 'nha-btn-primary') : '') + btn('View DV', 'pcf_viewDv', 'nha-btn-ghost', Number(r.dv_id));
        } else if (r.dv_id) act = btn('View DV', 'pcf_viewDv', 'nha-btn-ghost', Number(r.dv_id));
        return `<tr><td>${n + 1}</td>
            <td><code class="nha-code">${pcf_esc(r.replenishment_no)}</code><div style="font-size:11px;color:var(--afims-text-muted, #62657E);">${pcf_esc(short(r.created_at))}</div></td>
            <td><code class="nha-code">${pcf_esc(r.pcf_number)}</code><div style="font-size:11px;color:var(--afims-text-muted, #62657E);">${pcf_esc(r.officer_name)}</div></td>
            <td style="white-space:nowrap;">${pcf_esc(short(r.period_from))} → ${pcf_esc(short(r.period_to))}</td>
            <td style="text-align:right;">${Number(r.pcv_count)}${Number(r.returned_count) ? `<div style="font-size:11px;color:#DC2626;">${Number(r.returned_count)} returned</div>` : ''}</td>
            <td style="text-align:right;"><b>${pcf_money(r.total_amount)}</b></td>
            <td><span class="nha-bdg" style="background:${color}1A;color:${color};border:1px solid ${color}40;">${pcf_esc(label)}</span></td>
            <td>${r.allocation_id ? pcf_esc(r.rfa_reference_no || 'RFA #' + r.allocation_id) : '—'}</td>
            <td>${r.dv_id ? pcf_esc(r.dv_no || 'DV #' + r.dv_id) : '—'}</td>
            <td style="white-space:nowrap;">${act}</td></tr>`;
    }).join('');
}

async function pcvr_repAction(id, path, okMsg) {
    try {
        const json = await pcf_api(`/petty-cash-vouchers/replenishments/${encodeURIComponent(id)}/${path}`, { method: 'PATCH' });
        pcf_toast(json.message || okMsg, 'success');
        await pcvr_loadTab();
    } catch (e) { pcf_toast(e.message, 'error'); }
}
async function pcvr_submitRep(id) {
    if (await pcf_confirm('Submit to Accounting?', 'Accounting will verify each PCV of this replenishment against its liquidation and supporting documents.', 'Submit')) pcvr_repAction(id, 'submit', 'Submitted to Accounting.');
}
async function pcvr_cancelRep(id) {
    if (await pcf_confirm('Cancel this replenishment?', 'Its PCVs become available to replenish again.', 'Cancel replenishment', 'warning')) pcvr_repAction(id, 'cancel', 'Cancelled.');
}
// RFA / LAA Memo Request with a COE block, the total as its amount and the custodian as payee; ?pcr= makes the page write the RFA back onto the record.
function pcvr_goRfa(repId, amount, fundId, repNo, from, to, pcvCount) {
    const fund = (typeof pcv_funds !== 'undefined' ? pcv_funds : []).find(f => Number(f.petty_cash_fund_id) === Number(fundId));
    // The RFA's Description: what is being requested and for how much.
    const fmt = iso => new Date(String(iso).slice(0, 10) + 'T00:00:00').toLocaleDateString('en-PH', { month: 'long', day: 'numeric', year: 'numeric' });
    const desc = `Request for fund allotment for the replenishment of Petty Cash Fund ${fund?.pcf_number || ''}${repNo ? ' (' + repNo + ')' : ''} amounting to ${pcf_money(amount)}`
        + (from && to ? `, covering the expenses incurred from ${fmt(from)} to ${fmt(to)}` : '')
        + (pcvCount ? ` (${pcvCount} liquidated PCV${pcvCount === 1 ? '' : 's'})` : '') + '.';
    window.location.href = PCF_RFA_URL + '?open=new&coe=1&amount=' + encodeURIComponent(Number(amount) || 0)
        + '&pcr=' + encodeURIComponent(repId) + (fund?.officer_name ? '&payee=' + encodeURIComponent(fund.officer_name) : '')
        + '&desc=' + encodeURIComponent(desc);
}
// A record saved earlier whose RFA was never raised (e.g. the form was abandoned): raise it now.
function pcvr_createRfa(id) {
    const r = pcvr_reps.find(x => Number(x.replenishment_id) === Number(id));
    if (r) pcvr_goRfa(id, r.total_amount, r.petty_cash_fund_id, r.replenishment_no, r.period_from, r.period_to, Number(r.pcv_count) || 0);
}
function pcvr_viewRfa(id) {
    const r = pcvr_reps.find(x => Number(x.replenishment_id) === Number(id));
    if (r?.allocation_id) window.location.href = PCF_RFA_URL + '?open=' + encodeURIComponent(r.allocation_id);
}
// The replenishment's DV: Voucher?pcf=&pcr= — drawn on the RFA raised for the record.
function pcvr_createDv(id) {
    const r = pcvr_reps.find(x => Number(x.replenishment_id) === Number(id));
    if (!r) return;
    window.location.href = PCF_VOUCHER_URL + '?pcf=' + encodeURIComponent(r.petty_cash_fund_id) + '&pcr=' + encodeURIComponent(id);
}
// The Petty Cash Fund Record (Annex A) for the period — receipts, payments and balance, the taxes withheld, and one column per expense account.
function pcvr_recordHtml(rec, from, to, fundLabel) {
    if (!rec) return '';
    const n = v => (Number(v) || 0) ? (Number(v)).toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 }) : '';
    const d = iso => iso ? new Date(String(iso).slice(0, 10) + 'T00:00:00').toLocaleDateString('en-PH', { day: 'numeric', month: 'short', year: '2-digit' }).replace(/ /g, '-') : '';
    const long = iso => new Date(iso + 'T00:00:00').toLocaleDateString('en-PH', { month: 'long', day: 'numeric', year: 'numeric' });
    const cols = rec.expense_columns || [], t = rec.totals || {};
    const ewtOther = (rec.rows || []).some(r => r.ewt_other) ;
    const head = `<tr><th rowspan="2">Date</th><th rowspan="2">PCV No.</th><th rowspan="2" style="min-width:220px;">Particulars</th>
        <th colspan="3">PETTY CASH FUND${rec.gl_account ? ' - ' + pcf_esc(rec.gl_account) : ''}</th>
        <th colspan="${ewtOther ? 4 : 3}">Expanded Withholding Tax</th><th rowspan="2">Withholding VAT</th><th rowspan="2">Other Deductions</th>
        ${cols.length ? `<th colspan="${cols.length}">Maintenance and Other Operating Expenses</th>` : ''}</tr>
        <tr><th>Receipts (+)</th><th>Payments (−)</th><th>Balance</th><th>1%</th><th>2%</th><th>5%</th>${ewtOther ? '<th>Other</th>' : ''}
        ${cols.map(c => `<th title="${pcf_esc(c.title)}" style="min-width:90px;">${pcf_esc(c.title)}<br><span style="font-weight:400;">${pcf_esc(c.code)}</span></th>`).join('')}</tr>`;
    const emptyTail = `${'<td></td>'.repeat(ewtOther ? 4 : 3)}<td></td><td></td>${cols.map(() => '<td></td>').join('')}`;
    const open = `<tr><td></td><td></td><td>Petty cash${rec.funding_dv_no ? ' per DV No. ' + pcf_esc(rec.funding_dv_no) : ''}</td>
        <td class="n">${n(rec.receipts)}</td><td></td><td class="n">${n(rec.opening_balance)}</td>${emptyTail}</tr>`;
    const body = (rec.rows || []).map(r => `<tr><td style="white-space:nowrap;">${d(r.date)}</td><td>${pcf_esc(r.pcv_number)}</td><td>${pcf_esc(r.particulars)}</td>
        <td></td><td class="n">${n(r.payments)}</td><td class="n">${n(r.balance)}</td>
        <td class="n">${n(r.ewt1)}</td><td class="n">${n(r.ewt2)}</td><td class="n">${n(r.ewt5)}</td>${ewtOther ? `<td class="n">${n(r.ewt_other)}</td>` : ''}
        <td class="n">${n(r.vat)}</td><td class="n">${n(r.other)}</td>
        ${cols.map(c => `<td class="n">${n((r.expenses || {})[c.code])}</td>`).join('')}</tr>`).join('');
    const last = (rec.rows || []).length ? rec.rows[rec.rows.length - 1].balance : rec.opening_balance;
    const foot = `<tr class="tot"><td colspan="3"></td><td class="n">${n(rec.receipts)}</td><td class="n">${n(t.payments)}</td><td class="n">${n(last)}</td>
        <td class="n">${n(t.ewt1)}</td><td class="n">${n(t.ewt2)}</td><td class="n">${n(t.ewt5)}</td>${ewtOther ? `<td class="n">${n(t.ewt_other)}</td>` : ''}
        <td class="n">${n(t.vat)}</td><td class="n">${n(t.other)}</td>${cols.map(c => `<td class="n">${n((t.expenses || {})[c.code])}</td>`).join('')}</tr>`;
    return `
        <div class="pcvr-rec-title">PETTY CASH FUND RECORD</div>
        <div class="pcvr-rec-sub">National Housing Authority</div>
        <div class="pcvr-rec-meta"><b>Fund:</b> ${pcf_esc(rec.fund_source || fundLabel || '—')}</div>
        <table class="pcvr-tbl"><thead>${head}</thead><tbody>${open}${body || `<tr><td colspan="${11 + cols.length + (ewtOther ? 1 : 0)}" style="text-align:center;color:#8a94a6;padding:14px;">No liquidated PCVs in this period.</td></tr>`}${foot}</tbody></table>
        <div class="pcvr-cert"><b>CERTIFICATION</b><br>I hereby certify that the foregoing is a correct and complete record of all replenishments and disbursements made by me in my capacity as Petty Cash Custodian during the period from <u>${long(from)}</u> to <u>${long(to)}</u> inclusive, as indicated in the corresponding columns.</div>
        <div class="pcvr-cert-sig">${pcf_esc((rec.custodian || '').toUpperCase())}<small>Name and Signature</small></div>`;
}

function pcvr_showRecord() {
    if (!pcvr_data) return;
    const { d, from, to } = pcvr_data;
    $pcvr('pcvr-record').innerHTML = pcvr_recordHtml(d.record, from, to, d.pcf_number);
    document.getElementById('pcvr-prev-overlay').classList.add('open');
}
function pcvr_closeRecord() { document.getElementById('pcvr-prev-overlay').classList.remove('open'); }

// Print: the record on its own landscape page, with the same table styling.
function pcvr_printRecord() {
    const html = $pcvr('pcvr-record').innerHTML;
    if (!html) return;
    const w = window.open('', '_blank');
    if (!w) { pcf_toast('Allow pop-ups to print the record.', 'warning'); return; }
    w.document.write(`<!DOCTYPE html><html><head><meta charset="utf-8"><title>Petty Cash Fund Record</title><style>
        @page { size: landscape; margin: 10mm; }
        body { font-family: Arial, Helvetica, sans-serif; color:#111; margin:0; }
        .pcvr-rec-title { text-align:center;font-weight:700;font-size:16px; } .pcvr-rec-sub { text-align:center;font-size:12px;margin-bottom:10px; }
        .pcvr-rec-meta { font-size:12px;margin-bottom:8px; }
        table { border-collapse:collapse;width:100%;font-size:10px; } th, td { border:1px solid #444;padding:3px 5px;vertical-align:middle; }
        th { background:#eee;text-align:center; } td.n { text-align:right;white-space:nowrap; } tr.tot td { font-weight:700;background:#eee; }
        .pcvr-cert { margin-top:14px;font-size:11px;line-height:1.5; } .pcvr-cert-sig { margin-top:30px;text-align:center;font-weight:700;font-size:12px; } .pcvr-cert-sig small { display:block;font-weight:400;font-size:10px; }
        </style></head><body>${html}</body></html>`);
    w.document.close();
    w.focus();
    setTimeout(() => { w.print(); }, 250);
}
function pcvr_close() {
    pcvr_closeRecord(); document.getElementById('pcvr-overlay').classList.remove('open'); document.body.style.overflow = ''; }

// The checkboxes of the PCV picker (step 8) — the ids ticked right now.
function pcvr_selectedIds() { return [...document.querySelectorAll('#pcvr-pick-body input.pcvr-chk:checked')].map(c => Number(c.value)); }
function pcvr_renderPicker(list) {
    const wrap = $pcvr('pcvr-pick-wrap'), body = $pcvr('pcvr-pick-body');
    wrap.style.display = list.length ? '' : 'none';
    const dt = iso => iso ? new Date(iso + 'T00:00:00').toLocaleDateString('en-PH', { month: 'short', day: '2-digit', year: 'numeric' }) : '';
    body.innerHTML = list.map(p => {
        const diff = Number(p.excess_cash) > 0 ? `${pcf_money(p.excess_cash)} <span style="color:var(--afims-text-muted, #62657E);font-size:11px;">excess</span>`
            : Number(p.additional_reimbursement) > 0 ? `${pcf_money(p.additional_reimbursement)} <span style="color:var(--afims-text-muted, #62657E);font-size:11px;">additional</span>` : '—';
        const done = !!p.replenishment_no;   // already in a replenishment: listed, but not selectable
        return `<tr data-id="${p.petty_cash_voucher_id}"${p.selected ? '' : ' class="off"'}>
            <td><input type="checkbox" class="pcvr-chk" value="${p.petty_cash_voucher_id}"${p.selected ? ' checked' : ''}${done ? ' disabled' : ''} onchange="pcvr_pickChanged()"></td>
            <td><code class="nha-code">${pcf_esc(p.pcv_number)}</code><div style="font-size:11px;color:var(--afims-text-muted, #62657E);">${pcf_esc(p.lv_number || '')}</div>
                ${done ? `<div style="font-size:11px;color:#16A34A;font-weight:600;">Replenished · ${pcf_esc(p.replenishment_no)}</div>` : ''}
                ${p.returned_remarks ? `<div style="font-size:11px;color:#DC2626;">Returned for compliance: ${pcf_esc(p.returned_remarks)}</div>` : ''}</td>
            <td style="white-space:nowrap;">${pcf_esc(dt(p.date))}</td><td>${pcf_esc(p.particulars) || '—'}</td>
            <td class="r">${pcf_money(p.amount_granted)}</td><td class="r"><b>${pcf_money(p.amount_paid)}</b></td><td class="r">${diff}</td></tr>`;
    }).join('');
}
function pcvr_updatePickerFoot() {
    const rows = [...document.querySelectorAll('#pcvr-pick-body tr')].filter(r => !r.querySelector('input.pcvr-chk').disabled);   // replenished PCVs are not selectable
    const on = rows.filter(r => r.querySelector('input.pcvr-chk').checked);
    rows.forEach(r => r.classList.toggle('off', !r.querySelector('input.pcvr-chk').checked));
    $pcvr('pcvr-all').checked = rows.length > 0 && on.length === rows.length;
    $pcvr('pcvr-pick-count').textContent = `${on.length} of ${rows.length} selected`;
    $pcvr('pcvr-pick-total').textContent = pcf_money(on.reduce((t, r) => t + (Number(r.children[5].textContent.replace(/[^0-9.]/g, '')) || 0), 0));
}
function pcvr_toggleAll(on) { document.querySelectorAll('#pcvr-pick-body input.pcvr-chk:not(:disabled)').forEach(c => { c.checked = on; }); pcvr_pickChanged(); }
function pcvr_pickChanged() { pcvr_updatePickerFoot(); pcvr_load(true); }

async function pcvr_load(keepSelection = false) {
    const from = $pcvr('pcvr-from').value, to = $pcvr('pcvr-to').value;
    const cards = $pcvr('pcvr-cards'), msg = $pcvr('pcvr-msg');
    $pcvr('pcvr-submit').disabled = true; pcvr_amount = 0; pcvr_data = null; $pcvr('pcvr-show-record').disabled = true;
    if (!from || !to) { cards.style.display = 'none'; $pcvr('pcvr-pick-wrap').style.display = 'none'; msg.textContent = 'Pick the period to liquidate and replenish.'; return; }
    if (from > to) { cards.style.display = 'none'; $pcvr('pcvr-pick-wrap').style.display = 'none'; msg.textContent = 'The period start cannot be after its end.'; return; }
    const seq = ++pcvr_seq;
    msg.textContent = 'Loading…';
    try {
        const d = (await pcf_api('/petty-cash-vouchers/replenishment-summary?' + new URLSearchParams(keepSelection
            ? { petty_cash_fund_id: pcvr_fundId, from, to, pcv_ids: pcvr_selectedIds().join(',') }
            : { petty_cash_fund_id: pcvr_fundId, from, to }))).data;
        if (seq !== pcvr_seq) return;   // a newer period was picked meanwhile
        $pcvr('pcvr-auth').textContent  = pcf_money(d.authorized_amount);
        $pcvr('pcvr-auth-s').textContent = d.pcf_number || '';
        $pcvr('pcvr-unliq').textContent = pcf_money(d.unliquidated_amount);
        $pcvr('pcvr-unliq-s').textContent = `${d.unliquidated_count} PCV${d.unliquidated_count === 1 ? '' : 's'} still to liquidate`;
        $pcvr('pcvr-unrep').textContent = pcf_money(d.unreplenished_amount);
        const open = (d.pcvs || []).filter(x => !x.replenishment_no).length;   // liquidated PCVs not yet in a replenishment
        $pcvr('pcvr-unrep-s').textContent = `${d.unreplenished_count} of ${open} unreplenished PCV${open === 1 ? '' : 's'} selected`;
        cards.style.display = 'grid';
        pcvr_data = { d, from, to };
        if (!keepSelection) { pcvr_renderPicker(d.pcvs || []); }   // a new period: everything liquidated starts ticked
        pcvr_updatePickerFoot();
        $pcvr('pcvr-show-record').disabled = false;
        pcvr_amount = Number(d.unreplenished_amount) || 0;
        $pcvr('pcvr-submit').disabled = pcvr_amount <= 0;
        msg.textContent = d.unliquidated_count > 0
            ? 'Liquidate the remaining PCVs first — only liquidated PCVs can be replenished.' : ((d.pcvs || []).length === 0 ? 'No liquidated PCVs in this period.'
                : (open === 0 ? 'Every liquidated PCV in this period is already in a replenishment.' : (d.unreplenished_count === 0 ? 'Tick at least one PCV to replenish.' : '')));
    } catch (e) {
        if (seq !== pcvr_seq) return;
        cards.style.display = 'none'; msg.textContent = e.message;
    }
}
</script>
