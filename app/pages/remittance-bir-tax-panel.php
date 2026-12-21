<?php

namespace PHPMaker2024\FIMS;

/**
 * remittance-bir-tax-panel.php — "BIR (Tax)" section of Check Preparation's Remittances tab (check-disbursement-voucher-page.php), beside the payroll
 * remittances (remittance-page.php). It is Treasury's side of the monthly BIR Remittance DV that Accounting creates on the Remittance List (Deductions) page:
 * every tax withheld from the vendors in a month (EWT · withholding VAT · percentage tax) in ONE DV, claimant BIR.
 *
 * It lists those DVs once they reach Treasury (FOR_TREASURY) and after they are released, each with the BIR return of each tax for that month
 *   EWT 0619-E (the quarter's 3rd month: 1601-EQ) · withholding VAT 1600-VT · percentage tax 1600-PT
 * (each opens that return in the shared print preview) and, in the header, the year's annual information return BIR 1604-E (the EWT withheld in the year, with
 * the alphalist of payees).
 *
 * Treasury's "Remit" pays BIR by bank transfer — not an NHA check and not an FTLA — and releases the DV, like the payroll remittance's Remit:
 * POST /remittance-list/dv/{id}/remit  (RemittanceListService::remit()). "File receipt" files BIR's receipt of a DV released some other way.
 * API: app/routes/remittance_list.php → app/services/RemittanceListService.php (treasuryList). Prefix: bt_
 *
 * The payroll BIR line (compensation tax, BIR 1601-C) stays on the payroll section: it is a different DV from this one.
 */
@session_start();
$_bt_api = rtrim((string) Config('API.FIMS_URL'), '/');
$_bt_api = preg_match('~/api$~', $_bt_api) ? $_bt_api : $_bt_api . '/api';
?>
<link rel="stylesheet" href="<?php echo GetUrl('_shared/css/nha-fims.css'); ?>?v=<?php echo @filemtime(dirname(__DIR__, 2).'/_shared/css/nha-fims.css'); ?>" />
<style>
#bt-root .bt-num { text-align: right; font-family: 'IBM Plex Mono', monospace; white-space: nowrap; }
#bt-root .bt-hint { font-size: 11.5px; color: var(--afims-text-muted, #62657E); margin-top: 2px; }
#bt-root .bt-link { color: inherit; text-decoration: none; border-bottom: 1px dashed currentColor; }
#bt-root .bt-link:hover { color: var(--afims-primary, #0035A9); }
#bt-root .bt-forms { display: flex; flex-direction: column; gap: 4px; }
#bt-root .bt-form-line { display: flex; align-items: center; gap: 8px; font-size: 12.5px; }
#bt-root .bt-form-btn { font: inherit; font-weight: 600; font-family: 'IBM Plex Mono', monospace; padding: 1px 8px; border: 1px solid var(--afims-border, #E2E4ED); border-radius: 12px; background: var(--afims-surface, #fff); color: var(--afims-primary, #0035A9); cursor: pointer; }
#bt-root .bt-form-btn:hover { background: var(--afims-surface-subtle, #F4F7FA); }
#bt-root .bt-form-na { font-weight: 600; font-family: 'IBM Plex Mono', monospace; color: var(--afims-text-muted, #62657E); }
#bt-root .bt-form-amt { margin-left: auto; font-family: 'IBM Plex Mono', monospace; color: var(--afims-text-muted, #62657E); }
#bt-root .bt-btn-tr { background: var(--afims-primary, #0035A9); color: #fff; border-color: transparent; }
#bt-root .bt-form { display: grid; grid-template-columns: 1fr 1fr; gap: 14px; }
#bt-root .bt-form .bt-full { grid-column: 1 / -1; }
#bt-root .bt-form label { display: block; font-size: 12px; font-weight: 600; margin-bottom: 4px; }
#bt-root .bt-form input, #bt-root .bt-form select { width: 100%; padding: 8px 10px; border: 1px solid var(--afims-border, #E2E4ED); border-radius: 6px; font: inherit; background: var(--afims-surface, #fff); color: inherit; }
#bt-root .bt-sum { display: grid; grid-template-columns: 1fr auto; gap: 6px 16px; margin: 0 0 14px; font-size: 13px; border: 1px solid var(--afims-border, #E2E4ED); border-radius: 8px; padding: 10px 14px; }
#bt-root .bt-sum dt { color: var(--afims-text-muted, #62657E); }
#bt-root .bt-sum dd { margin: 0; text-align: right; font-weight: 600; font-family: 'IBM Plex Mono', monospace; }
#bt-root .bt-msg { margin-top: 12px; font-size: 12.5px; padding: 8px 10px; border-radius: 6px; display: none; }
#bt-root .bt-msg.err { display: block; background: var(--red-bg, #FDECEC); color: var(--red-txt, #B42318); }
#bt-root .bt-sec { font-size: 12px; font-weight: 700; text-transform: uppercase; letter-spacing: .04em; margin: 14px 0 6px; color: var(--afims-heading, #000E3E); }
#bt-root .bt-bar { display: flex; align-items: center; gap: 10px; flex-wrap: wrap; margin-bottom: 12px; }
#bt-root .bt-bar .bt-grow { flex: 1; }
</style>

<div id="bt-root" class="nha-root">

    <div class="bt-bar no-print">
        <div class="nha-filter-group">
            <label class="nha-filter-label" for="bt-f-year">Year</label>
            <select id="bt-f-year" class="nha-filter-select"><option value="">All Years</option></select>
        </div>
        <div class="bt-grow">
            <div class="bt-hint" style="margin:0;">Monthly BIR Remittance DVs (every tax withheld from the vendors in the month) created by Accounting on the Remittance List. Remit pays BIR and releases the DV — no check, no FTLA.</div>
        </div>
        <button type="button" class="nha-btn nha-btn-outline" id="bt-1604e" title="BIR Form 1604-E — the annual information return of the EWT withheld in the year, with the alphalist of payees">BIR 1604-E</button>
        <button type="button" class="nha-btn nha-btn-outline" id="bt-refresh" title="Refresh">Refresh</button>
    </div>

    <div class="nha-table-wrap">
        <div class="nha-tbl-scroll">
            <table class="nha-tbl">
                <thead>
                    <tr>
                        <th>Month</th>
                        <th>Remittance DV</th>
                        <th>BIR returns</th>
                        <th class="text-end">Total to Remit</th>
                        <th>Status</th>
                        <th>BIR receipt</th>
                        <th>Action</th>
                    </tr>
                </thead>
                <tbody id="bt-tbody">
                    <tr><td colspan="7"><div class="nha-loader"><div class="nha-spinner-sm"></div> Loading…</div></td></tr>
                </tbody>
            </table>
        </div>
    </div>

    <!-- Step form: remit / file receipt -->
    <div id="bt-act-overlay" class="nha-overlay">
        <div class="nha-modal u-modal-sm" role="dialog" aria-modal="true" aria-labelledby="bt-act-title">
            <div class="nha-modal-hdr">
                <h3 class="nha-modal-title" id="bt-act-title">Remit to BIR</h3>
                <button type="button" class="nha-modal-close" onclick="bt_close()" aria-label="Close">&times;</button>
            </div>
            <div class="nha-modal-body">
                <dl class="bt-sum" id="bt-act-sum"></dl>
                <div class="bt-form" id="bt-act-form"></div>
                <div class="bt-msg" id="bt-act-msg"></div>
            </div>
            <div class="nha-modal-foot">
                <button type="button" class="nha-btn nha-btn-outline" onclick="bt_close()">Cancel</button>
                <button type="button" class="nha-btn nha-btn-primary" id="bt-act-save">Remit</button>
            </div>
        </div>
    </div>
</div>

<script>
/* ══════════════════════════════════════════════════════════════
   BIR (TAX) REMITTANCES   prefix: bt_
═══════════════════════════════════════════════════════════════ */
const BT_API     = <?= json_encode($_bt_api) ?> + '/remittance-list';
const BT_VOUCHER = <?= json_encode(GetUrl('Voucher')) ?>;   // ?dv=<dv_id> opens that voucher's view
// the shared print preview's type of each BIR return (print-preview-readone.php); the year's annual return is BIR1604E
const BT_FORM_PRINT = { '0619-E': 'BIR0619E', '1601-EQ': 'BIR1601EQ', '1600-VT': 'BIR1600VT', '1600-PT': 'BIR1600PT' };
const BT_TAX_NAME   = { EWT: 'Expanded withholding tax', VAT: 'Withholding VAT', PT: 'Percentage tax' };
const $bt = id => document.getElementById(id);
let bt_rows = [], bt_can = { remit: false, receipt: false }, bt_step = null, bt_years = null;

function bt_authFetch(path, opts = {}) {
    const headers = { ...(opts.headers || {}) };
    const t = window.ew && window.ew.API_JWT_TOKEN;
    if (t) headers['X-Authorization'] = 'Bearer ' + t;
    return fetch(BT_API + '/' + path, { credentials: 'same-origin', ...opts, headers });
}
async function bt_json(res) {
    if (res.status === 401) throw new Error('Your session has expired. Please refresh the page and log in again.');
    return res.json().catch(() => ({ success: false, message: 'HTTP ' + res.status }));
}
const bt_esc   = s => { const d = document.createElement('div'); d.textContent = s == null ? '' : String(s); return d.innerHTML; };
const bt_amt   = v => Number(v || 0).toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
const bt_peso  = v => '₱ ' + bt_amt(v);
const bt_date  = s => { if (!s) return ''; const d = new Date(String(s).slice(0, 10) + 'T00:00:00'); return isNaN(d) ? String(s) : d.toLocaleDateString('en-PH', { year: 'numeric', month: 'short', day: '2-digit' }); };
const bt_today = () => new Date().toISOString().slice(0, 10);
function bt_close() { $bt('bt-act-overlay').classList.remove('open'); }

/* ── List ───────────────────────────────────────────────────── */
async function bt_load() {
    const year = $bt('bt-f-year').value;
    $bt('bt-tbody').innerHTML = '<tr><td colspan="7"><div class="nha-loader"><div class="nha-spinner-sm"></div> Loading…</div></td></tr>';
    try {
        const json = await bt_json(await bt_authFetch('treasury' + (year ? '?fiscal_yr=' + encodeURIComponent(year) : '')));
        if (!json.success) throw new Error(json.message || 'Failed to load.');
        bt_rows = json.data || [];
        bt_can  = { remit: !!json.can_remit, receipt: !!json.can_record_receipt };
        if (!bt_years || (!year && json.years)) bt_fillYears(json.years || [], year);
        bt_render();
        bt_badge();
    } catch (e) {
        $bt('bt-tbody').innerHTML = `<tr><td colspan="7">${bt_esc(e.message)}</td></tr>`;
    }
}
/* The "BIR (Tax)" switch of the Remittances tab (check-disbursement-voucher-page.php) shows how many BIR DVs are waiting for Treasury, so they are not missed
   behind the default Payroll section. */
function bt_badge() {
    const btn = document.querySelector('#cpRemitNav [data-cp-remit="bir"]');
    if (!btn) return;
    const n = bt_rows.filter(r => r.status === 'FOR_TREASURY').length;
    btn.innerHTML = 'BIR (Tax)' + (n ? ` <span class="nha-bdg nha-bdg-amber" title="${n} BIR remittance DV(s) waiting for Treasury">${n}</span>` : '');
}
function bt_fillYears(years, keep) {
    bt_years = years;
    $bt('bt-f-year').innerHTML = '<option value="">All Years</option>' + years.map(y => `<option value="${y}">${y}</option>`).join('');
    $bt('bt-f-year').value = keep && years.map(String).includes(String(keep)) ? keep : '';
}

/* A month's returns: each opens in the shared print preview, preview only — Treasury looks at the return and downloads it; the Edit Form tab is Accounting's
   (Remittance List). The month's figures come from the Remittance List. */
function bt_formBtn(f, r) {
    const type = BT_FORM_PRINT[f.form];
    const ready = type && typeof prp_open === 'function' && typeof PRP_TYPES !== 'undefined' && PRP_TYPES[type];
    const btn = ready
        ? `<button type="button" class="bt-form-btn" data-type="${bt_esc(type)}" data-y="${r.fiscal_yr}" data-m="${r.month}" title="Open BIR Form ${bt_esc(f.form)} — ${bt_esc(r.period_label)}">${bt_esc(f.form)}</button>`
        : `<span class="bt-form-na" title="Not available yet">${bt_esc(f.form)}</span>`;
    return `<div class="bt-form-line">${btn}<span>${bt_esc(BT_TAX_NAME[f.tax] || f.tax)}</span><span class="bt-form-amt">${bt_amt(f.amount)}</span></div>`;
}
function bt_receiptCell(r) {
    const c = r.receipt;
    if (!c) return r.status === 'RELEASED' ? '<span class="bt-hint">Not filed yet</span>' : '<span class="bt-hint">—</span>';
    const refs = Object.entries(c.form_refs || {}).map(([k, v]) => `<div class="bt-hint">${bt_esc(BT_TAX_NAME[k] || k)}: ${bt_esc(v)}</div>`).join('');
    const bank = c.bank_name ? `<div class="bt-hint">${bt_esc(c.bank_name)}${c.account_name ? ' — ' + bt_esc(c.account_name) : ''}</div>` : '';
    const proof = c.receipt_document_view_url ? ` · <a class="bt-link" href="${bt_esc(c.receipt_document_view_url)}" target="_blank" rel="noopener">Proof</a>` : '';
    return `<div><strong>${bt_esc(c.receipt_no)}</strong></div><div class="bt-hint">${bt_date(c.receipt_date)}${proof}</div>${bank}${refs}`;
}
function bt_action(r, i) {
    if (r.status === 'FOR_TREASURY') {
        return bt_can.remit
            ? `<button type="button" class="nha-btn-act bt-btn-tr" data-act="remit" data-i="${i}" title="Pay BIR by bank transfer and release this DV">Remit</button>`
            : '<span class="bt-hint">Waiting for Treasury</span>';
    }
    if (r.status === 'RELEASED' && !r.receipt && bt_can.receipt) {
        return `<button type="button" class="nha-btn-act" data-act="receipt" data-i="${i}" title="This DV was released without Remit — file BIR's receipt for it">File receipt</button>`;
    }
    return '';
}
function bt_render() {
    if (!bt_rows.length) {
        $bt('bt-tbody').innerHTML = '<tr><td colspan="7"><div class="bt-hint" style="padding:14px;">No BIR remittance DV has reached Treasury yet. Accounting creates it from the Remittance List (Reports); it appears here once it is approved.</div></td></tr>';
        return;
    }
    $bt('bt-tbody').innerHTML = bt_rows.map((r, i) => {
        const badge = r.status === 'RELEASED' ? ['nha-bdg-green', 'Remitted'] : ['nha-bdg-amber', 'For Treasury'];
        return `<tr>
            <td><strong>${bt_esc(r.period_label)}</strong></td>
            <td><a class="bt-link" href="${bt_esc(BT_VOUCHER)}?dv=${Number(r.dv_id)}" title="View the voucher">${bt_esc(r.dv_no)}</a></td>
            <td><div class="bt-forms">${(r.forms || []).map(f => bt_formBtn(f, r)).join('')}</div></td>
            <td class="bt-num">${bt_amt(r.amount)}</td>
            <td><span class="nha-bdg ${badge[0]}">${badge[1]}</span></td>
            <td>${bt_receiptCell(r)}</td>
            <td>${bt_action(r, i)}</td>
        </tr>`;
    }).join('');
}

/* ── Step: Remit (FOR_TREASURY: pays BIR and releases the DV) or File receipt (DV released some other way) ── */
function bt_openStep(kind, i) {
    const r = bt_rows[i];
    bt_step = { kind, r, documentUrl: '' };
    $bt('bt-act-title').textContent = kind === 'remit' ? 'Remit to BIR' : 'File BIR receipt';
    $bt('bt-act-save').textContent  = kind === 'remit' ? 'Remit' : 'Save';
    $bt('bt-act-sum').innerHTML = `<dt>Month</dt><dd>${bt_esc(r.period_label)}</dd><dt>Remittance DV</dt><dd>${bt_esc(r.dv_no)}</dd><dt>Total remitted</dt><dd>${bt_peso(r.amount)}</dd>`;
    // Remit credits the bank account the money left from (the payment entry: Dr Accounts Payable / Cr Cash in Bank) — a bank transfer has no check step to do that
    const bankField = kind === 'remit'
        ? `<div class="bt-full"><label for="bt-in-bank">Bank Account (remitted from) <span class="nha-req">*</span></label><select id="bt-in-bank"><option value="">Loading…</option></select></div>`
        : '';
    const refs = (r.forms || []).map(f => `<div><label for="bt-in-ref-${f.tax}">${bt_esc(f.form)} reference</label><input type="text" id="bt-in-ref-${f.tax}" data-tax="${f.tax}" maxlength="60" placeholder="optional"></div>`).join('');
    $bt('bt-act-form').innerHTML = `<div><label for="bt-in-or">BIR receipt / confirmation no. <span class="nha-req">*</span></label><input type="text" id="bt-in-or"></div>
        <div><label for="bt-in-ordate">Receipt date <span class="nha-req">*</span></label><input type="date" id="bt-in-ordate" value="${bt_today()}"></div>
        ${bankField}${refs}
        <div class="bt-full"><label for="bt-in-doc">Proof of remittance <span class="nha-req">*</span></label>
            <input type="file" id="bt-in-doc" accept=".pdf,.doc,.docx,.jpg,.jpeg,.png"><div class="bt-hint" id="bt-in-doc-status"></div></div>`;
    $bt('bt-act-msg').className = 'bt-msg';
    $bt('bt-act-save').disabled = false;
    $bt('bt-in-doc').addEventListener('change', e => { const f = e.target.files[0]; if (f) bt_uploadDoc(f); });
    if (kind === 'remit') bt_loadBanks();
    $bt('bt-act-overlay').classList.add('open');
}
// Check Processing's own bank-accounts lookup, loaded once (the payroll Remit does the same)
let bt_banks = null;
function bt_loadBanks() {
    const sel = $bt('bt-in-bank');
    const fill = () => { sel.innerHTML = '<option value="">— Select Bank Account —</option>' + bt_banks.map(b => `<option value="${b.bank_account_id}">${bt_esc(b.bank_name)} — ${bt_esc(b.account_name)}</option>`).join(''); };
    if (bt_banks) { fill(); return; }
    const t = window.ew && window.ew.API_JWT_TOKEN;
    fetch('/api/check-processing/preparation/bank-accounts', { headers: t ? { 'X-Authorization': 'Bearer ' + t } : {} })
        .then(r => r.json())
        .then(json => { bt_banks = (json && json.data) ? json.data : []; fill(); })
        .catch(() => { sel.innerHTML = '<option value="">Could not load bank accounts</option>'; });
}
// the shared upload endpoint returns the object-storage key — that, not the file, is what is stored as the proof
async function bt_uploadDoc(file) {
    const st = $bt('bt-in-doc-status');
    st.textContent = 'Uploading ' + file.name + '…'; st.style.color = '';
    const fd = new FormData(); fd.append('file', file);
    const t = window.ew && window.ew.API_JWT_TOKEN;
    const res = await bt_json(await fetch('/api/upload/file', { method: 'POST', headers: t ? { 'X-Authorization': 'Bearer ' + t } : {}, body: fd }));
    if (!res.success) { st.textContent = res.message || 'Upload failed.'; st.style.color = 'var(--red-txt, #B42318)'; bt_step.documentUrl = ''; return; }
    bt_step.documentUrl = res.link;
    st.textContent = 'Attached: ' + file.name;
}
function bt_err(msg) { $bt('bt-act-msg').className = 'bt-msg err'; $bt('bt-act-msg').textContent = msg; }
async function bt_saveStep() {
    if (!bt_step) return;
    const { kind, r, documentUrl } = bt_step;
    const body = { receipt_no: $bt('bt-in-or').value.trim(), receipt_date: $bt('bt-in-ordate').value, receipt_document_url: documentUrl, form_refs: {} };
    if (!body.receipt_no || !body.receipt_date) return bt_err("BIR's receipt / confirmation no. and its date are required.");
    if (kind === 'remit') {
        body.bank_account_id = $bt('bt-in-bank').value;
        if (!body.bank_account_id) return bt_err('Select which bank account this was remitted from.');
    }
    if (!documentUrl) return bt_err('Attach the proof of remittance first.');
    document.querySelectorAll('#bt-act-form [data-tax]').forEach(el => { const v = el.value.trim(); if (v) body.form_refs[el.dataset.tax] = v; });
    $bt('bt-act-save').disabled = true;
    try {
        const json = await bt_json(await bt_authFetch(`dv/${Number(r.dv_id)}/${kind === 'remit' ? 'remit' : 'receipt'}`, { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(body) }));
        if (!json.success) throw new Error(json.message || 'Failed.');
        bt_close();
        bt_load();
    } catch (e) {
        bt_err(e.message);
        $bt('bt-act-save').disabled = false;
    }
}

/* ── Boot ───────────────────────────────────────────────────── */
function bt_boot() {
    $bt('bt-f-year').addEventListener('change', bt_load);
    $bt('bt-refresh').addEventListener('click', bt_load);
    $bt('bt-act-save').addEventListener('click', bt_saveStep);
    // BIR 1604-E of the chosen year (the latest year with a remittance when "All Years")
    $bt('bt-1604e').addEventListener('click', () => {
        const y = Number($bt('bt-f-year').value) || Number((bt_years || [])[0]) || new Date().getFullYear();
        if (typeof prp_open === 'function') prp_open({ fiscal_yr: y }, { type: 'BIR1604E', previewOnly: true });
    });
    $bt('bt-tbody').addEventListener('click', e => {
        const form = e.target.closest('.bt-form-btn');
        if (form && typeof prp_open === 'function') { prp_open({ fiscal_yr: Number(form.dataset.y), month: Number(form.dataset.m) }, { type: form.dataset.type, previewOnly: true }); return; }
        const b = e.target.closest('[data-act]');
        if (b) bt_openStep(b.dataset.act, Number(b.dataset.i));
    });
    document.addEventListener('keydown', e => { if (e.key === 'Escape' && $bt('bt-act-overlay').classList.contains('open')) bt_close(); });
    bt_load();
}
if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', bt_boot);
else bt_boot();
</script>
