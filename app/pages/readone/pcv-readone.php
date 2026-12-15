<?php
/**
 * pcv-readone.php
 *
 * Read-only "View" modal for one petty cash voucher (fims.petty_cash_vouchers).
 * JS namespace: pcvr2_   HTML ID prefix: pcvro-
 *
 *   pcvro_open(id)   fetches GET /petty-cash-vouchers/read/{id} and shows the saved voucher — details on the left,
 *                    the Petty Cash Voucher paper form (filled from the saved record, incl. the liquidation part) on the right.
 *   pcvro_close()
 *
 * Included by app/pages/pcf-page.php (inside .nha-root), which provides PCF_BASE, pcf_esc, pcf_money.
 * The paper styles (.pcvf-paper …) come from form/pcv-form.php, included on the same page.
 */
?>
<style>
#pcvro-overlay .nha-modal { max-height:100%;width:100% !important;max-width:85vw !important; }
#pcvro-overlay .pcvro-split { display:flex;gap:0;padding:0;overflow:hidden;min-height:0; }
#pcvro-overlay .pcvro-left { flex:1 1 55%;min-width:0;overflow-y:auto;padding:20px 24px; }
#pcvro-overlay .pcvro-right { flex:1 1 45%;min-width:0;display:flex;flex-direction:column;border-left:1px solid var(--afims-border, #E4ECF2);background:var(--afims-surface-subtle, #F4F7FA); }
#pcvro-overlay .pcvro-prev-hdr { display:flex;align-items:center;justify-content:space-between;padding:12px 18px;background:#fff;border-bottom:1px solid var(--afims-border, #E4ECF2);font-size:11px;font-weight:700;letter-spacing:.08em;text-transform:uppercase;color:var(--afims-text-muted, #62657E); }
#pcvro-overlay .pcvro-prev-scroll { flex:1 1 auto;overflow:auto;padding:16px; }
#pcvro-overlay .pcvro-zoom { display:flex;align-items:center;gap:6px;text-transform:none;letter-spacing:normal; }
#pcvro-overlay .pcvro-zoom button { width:22px;height:22px;border:1px solid var(--afims-border, #E4ECF2);border-radius:5px;background:#fff;cursor:pointer;font-size:14px;line-height:1;padding:0; }
#pcvro-overlay .pcvro-zoom span { min-width:34px;text-align:center;font-weight:600; }
#pcvro-overlay .pcvro-hdr { font-size:13px;font-weight:700;color:#fff;background:var(--afims-heading, #000E3E);margin:22px 0 12px;padding:10px 14px;border-radius:8px;text-transform:uppercase;letter-spacing:.02em; }
#pcvro-overlay .pcvro-hdr:first-child { margin-top:0; }
#pcvro-overlay .pcvro-card { background:var(--afims-surface, #fff);border:1px solid var(--afims-border, #E4ECF2);border-radius:12px;padding:14px 18px;margin-bottom:14px; }
#pcvro-overlay .pcvro-kv { display:grid;grid-template-columns:repeat(3,1fr);gap:12px; }
#pcvro-overlay .pcvro-k { font-size:10px;font-weight:700;text-transform:uppercase;letter-spacing:.05em;color:var(--afims-text-muted, #62657E);margin-bottom:3px; }
#pcvro-overlay .pcvro-v { font-size:13px;font-weight:600;color:var(--afims-text, #1A1B21);word-break:break-word; }
#pcvro-overlay .pcvro-tbl { width:100%;border-collapse:collapse;font-size:13px; }
#pcvro-overlay .pcvro-tbl th { padding:9px 12px;font-size:11.5px;font-weight:700;text-transform:uppercase;letter-spacing:.02em;color:var(--afims-text-muted, #475069);background:var(--afims-surface-subtle, #F4F7FA);text-align:left; }
#pcvro-overlay .pcvro-tbl td { padding:9px 12px;border-bottom:1px solid var(--afims-border, #E4ECF2);vertical-align:top; }
#pcvro-overlay .pcvro-tbl tfoot td { font-weight:700;border-bottom:0; }
#pcvro-overlay .pcvro-r { text-align:right;font-variant-numeric:tabular-nums; }
#pcvro-overlay .pcvro-sub { font-size:11.5px;color:var(--afims-text-muted, #62657E); }
#pcvro-overlay .pcvro-sum { display:grid;gap:8px; }
#pcvro-overlay .pcvro-sum > div { display:flex;justify-content:space-between;font-size:13px; }
#pcvro-overlay .pcvro-sum-net { padding:10px 12px;border-radius:8px;background:var(--afims-primary-soft, #E3EBFB);font-weight:700;color:var(--afims-heading, #000E3E); }
@media (max-width:1100px) { #pcvro-overlay .pcvro-right { display:none; } #pcvro-overlay .pcvro-kv { grid-template-columns:1fr; } }
</style>

<div class="nha-overlay" id="pcvro-overlay" role="dialog" aria-modal="true">
    <div class="nha-modal u-modal-lg">
        <div class="nha-modal-hdr">
            <div class="nha-modal-title" id="pcvro-title">Petty Cash Voucher</div>
            <button type="button" class="nha-modal-close" onclick="pcvro_close()">&times;</button>
        </div>
        <div class="nha-modal-body pcvro-split">
            <div class="pcvro-left" id="pcvro-body"><div class="nha-loader"><div class="nha-spinner-sm"></div> Loading…</div></div>
            <div class="pcvro-right">
                <div class="pcvro-prev-hdr"><span>Petty Cash Voucher</span>
                    <span class="pcvro-zoom"><button type="button" onclick="pcvro_zoom(-0.1)">&minus;</button><span id="pcvro-zoom-lbl">70%</span><button type="button" onclick="pcvro_zoom(0.1)">+</button></span>
                </div>
                <div class="pcvro-prev-scroll"><div class="pcvf-paper" id="pcvro-paper"></div></div>
            </div>
        </div>
        <div class="nha-modal-foot">
            <button type="button" class="nha-btn nha-btn-ghost" onclick="pcvro_close()">Close</button>
        </div>
    </div>
</div>

<script>
let pcvro_scale = 0.7;
let pcvro_row = null;

function pcvro_close() { document.getElementById('pcvro-overlay').classList.remove('open'); document.body.style.overflow = ''; }
function pcvro_zoom(d) {
    pcvro_scale = Math.min(1.4, Math.max(0.4, Math.round((pcvro_scale + d) * 10) / 10));
    document.getElementById('pcvro-paper').style.zoom = pcvro_scale;
    document.getElementById('pcvro-zoom-lbl').textContent = Math.round(pcvro_scale * 100) + '%';
}
const pcvro_date = v => { if (!v) return ''; const d = new Date(v); return isNaN(d) ? String(v) : d.toLocaleDateString('en-PH', { month: 'short', day: '2-digit', year: 'numeric' }); };

async function pcvro_open(id) {
    const body = document.getElementById('pcvro-body');
    body.innerHTML = '<div class="nha-loader"><div class="nha-spinner-sm"></div> Loading…</div>';
    document.getElementById('pcvro-paper').innerHTML = '';
    document.getElementById('pcvro-overlay').classList.add('open'); document.body.style.overflow = 'hidden';
    try {
        const res = await fetch(PCF_BASE + '/petty-cash-vouchers/read/' + encodeURIComponent(id), { credentials: 'same-origin' });
        const json = await res.json();
        if (!res.ok || !json.success) throw new Error(json.message || 'Failed to load the petty cash voucher.');
        pcvro_row = json.data;
        document.getElementById('pcvro-title').textContent = pcvro_row.pcv_number || 'Petty Cash Voucher';
        pcvro_renderBody(pcvro_row);
        pcvro_renderPaper(pcvro_row);
    } catch (e) {
        body.innerHTML = `<p style="color:var(--afims-danger, #DC3545);">${pcf_esc(e.message)}</p>`;
    }
}

function pcvro_renderBody(d) {
    const E = pcf_esc, M = pcf_money, n = v => Number(v) || 0;
    const kv = (k, v) => `<div><div class="pcvro-k">${k}</div><div class="pcvro-v">${v || '—'}</div></div>`;
    const parts = (d.particulars || []).map(p => `<tr><td>${E(p.expense_name) || '—'}</td><td class="pcvro-r">${M(p.expense_amount)}</td></tr>`).join('');

    const deds = [];
    if (n(d.total_vat_amount) > 0) deds.push([`Withholding VAT (${E(d.vat_type)}${n(d.vat_rate) ? ', ' + n(d.vat_rate) + '%' : ''})`, n(d.total_vat_amount), d.vat_type === 'exclusive' ? '+' : '−']);
    (d.atc_lines || []).forEach(a => deds.push([`ATC ${E(a.atc_code)} — ${n(a.ewt_rate)}% EWT`, n(a.withholding_tax), '−']));
    (d.other_deductions || []).forEach(o => deds.push([E(o.description) || 'Other deduction', n(o.amount), '−']));
    const dedRows = deds.map(x => `<div><span>${x[0]}</span><b>${x[2]} ${M(x[1])}</b></div>`).join('');

    const entries = d.entries || [];
    const dr = entries.reduce((s, e) => s + n(e.debit), 0), cr = entries.reduce((s, e) => s + n(e.credit), 0);
    const aeRows = entries.map(e => `<tr>
        <td><div style="font-weight:600;">${E(e.account_code) || '—'}</div><div class="pcvro-sub">${E(e.account_title) || ''}${e.sl_code ? ` · SL ${E(e.sl_code)}` : ''}</div></td>
        <td>${E(e.description) || ''}</td>
        <td class="pcvro-r">${n(e.debit) > 0 ? M(e.debit) : ''}</td><td class="pcvro-r">${n(e.credit) > 0 ? M(e.credit) : ''}</td></tr>`).join('');

    const liquidated = !!d.liquidated_at;
    document.getElementById('pcvro-body').innerHTML = `
        <p class="pcvro-hdr">Voucher Details</p>
        <div class="pcvro-card"><div class="pcvro-kv">
            ${kv('PCV No.', E(d.pcv_number))}
            ${kv('Petty Cash Fund', E(d.pcf_number))}
            ${kv('Status', E(d.status_name || d.status_code))}
            ${kv('Payee', E(d.payee_name || d.requested_by_name))}
            ${kv('Created', E(pcvro_date(d.created_at)))}
            ${kv('Liquidated', liquidated ? E(pcvro_date(d.liquidated_at)) : 'Not yet')}
        </div></div>

        <p class="pcvro-hdr">Expense Lines</p>
        <div class="pcvro-card" style="padding:0;overflow:hidden;"><table class="pcvro-tbl">
            <thead><tr><th>Particulars</th><th class="pcvro-r">Amount</th></tr></thead>
            <tbody>${parts || '<tr><td colspan="2" style="text-align:center;">No lines.</td></tr>'}</tbody>
        </table></div>

        <p class="pcvro-hdr">Taxes and Other Deductions</p>
        <div class="pcvro-card"><div class="pcvro-sum">
            <div><span>Gross amount</span><b>${M(d.gross_amount)}</b></div>
            ${dedRows || '<div><span class="pcvro-sub">No taxes or deductions.</span></div>'}
            <div class="pcvro-sum-net"><span>Net amount</span><b>${M(d.net_amount)}</b></div>
        </div></div>

        <p class="pcvro-hdr">Accounting Entries</p>
        <div class="pcvro-card" style="padding:0;overflow:hidden;"><table class="pcvro-tbl">
            <thead><tr><th>Account</th><th>Particular</th><th class="pcvro-r">Debit (₱)</th><th class="pcvro-r">Credit (₱)</th></tr></thead>
            <tbody>${aeRows || '<tr><td colspan="4" style="text-align:center;">No entries.</td></tr>'}</tbody>
            <tfoot><tr><td colspan="2" class="pcvro-r">Total</td><td class="pcvro-r">${M(dr)}</td><td class="pcvro-r">${M(cr)}</td></tr></tfoot>
        </table></div>

        ${liquidated ? `<p class="pcvro-hdr">Liquidation</p>
        <div class="pcvro-card"><div class="pcvro-kv">
            ${kv('Amount Granted', M(d.total_amount_granted))}
            ${kv('Amount Paid', M(d.total_amount_paid))}
            ${kv('Refunded / Reimbursed', M(d.amount_refunded))}
        </div></div>` : ''}

        <p class="pcvro-hdr">Signatories</p>
        <div class="pcvro-card"><div class="pcvro-kv">
            ${kv('Requested By', E(d.requested_by_name))}${kv('Position', E(d.requested_by_position))}<div></div>
            ${kv('Approved By', E(d.approved_by_name))}${kv('Position', E(d.approved_by_position))}<div></div>
            ${kv('Petty Cash Custodian', E(d.custodian_name))}${kv('Position', E(d.custodian_position))}<div></div>
        </div></div>
        ${d.remarks ? `<p class="pcvro-hdr">Remarks</p><div class="pcvro-card">${E(d.remarks)}</div>` : ''}`;
}

// The paper form, filled in from the saved record (the same layout the Add form previews).
function pcvro_renderPaper(d) {
    const paper = document.getElementById('pcvro-paper');
    const esc = pcf_esc;
    const money = v => (Number(v) || 0).toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    const has = v => v !== null && v !== undefined && v !== '' && Number(v) !== 0;
    const lines = d.particulars || [];
    const net = Number(d.net_amount) || 0, gross = Number(d.gross_amount) || 0;
    const requested = d.requested_by_name || d.payee_name || '';
    const custodian = d.custodian_name || d.custodian_registry_name || '';
    const payee = d.payee_name || requested;
    const chk = v => `<span class="pp-box"${v ? ' style="background:#1b3f8b;"' : ''}></span>`;
    paper.innerHTML = `
      <div class="pp-row pp-head">
        <div class="pp-cell pp-c"><div class="pp-title">PETTY CASH VOUCHER</div><div class="pp-ink" style="margin-top:8px;border-bottom:1px solid #222;">National Housing Authority</div><div class="pp-sub">Agency</div></div>
        <div class="pp-bl">
          <div class="pp-cell" style="border-bottom:1.5px solid #222;">No. <span class="pp-ink">${esc(d.pcv_number || '')}</span></div>
          <div class="pp-cell">Date: <span class="pp-ink">${esc(pcvro_date(d.created_at))}</span></div>
        </div>
      </div>
      <div class="pp-row pp-head">
        <div class="pp-cell">Payee/Office : <span class="pp-line" style="min-width:230px;">${esc(payee)}</span><br><span style="display:inline-block;margin-top:10px;">Address &nbsp;&nbsp;&nbsp;: <span class="pp-line" style="min-width:230px;"></span></span></div>
        <div class="pp-cell pp-bl pp-c">Responsibility Center Code:<div style="border-bottom:1px solid #222;margin:16px 14px 0;"></div></div>
      </div>
      <div class="pp-row">
        <div>
          <div class="pp-cell pp-hd" style="border-bottom:1.5px solid #222;">I. To be filled up upon request</div>
          <table class="pp-tbl"><thead><tr><th>Particulars</th><th>Amount</th></tr></thead>
            <tbody><tr><td style="height:150px;">${lines.map(l => `<div>${esc(l.expense_name) || '—'}</div>`).join('')}</td>
            <td style="text-align:right;">${lines.map(l => `<div>${money(l.expense_amount)}</div>`).join('')}${Math.abs(net - gross) > 0.004 ? `<div style="margin-top:8px;font-size:11px;">${money(net)}</div>` : ''}</td></tr></tbody></table>
        </div>
        <div class="pp-bl">
          <div class="pp-cell pp-hd">II. To be filled up upon liquidation</div>
          <div class="pp-cell" style="margin-top:6px;">Total Amount Granted <span class="pp-line" style="min-width:60px;">${has(d.total_amount_granted) ? money(d.total_amount_granted) : ''}</span></div>
          <div class="pp-cell">Total Amount Paid per<br><span style="margin-left:26px;">OR No. <span class="pp-line" style="min-width:36px;">${esc(d.or_number || '')}</span> <span class="pp-line" style="min-width:48px;">${has(d.total_amount_paid) ? money(d.total_amount_paid) : ''}</span></span></div>
          <div class="pp-cell" style="margin-top:24px;">Amount Refunded/<br><span style="margin-left:14px;">(Reimbursed)</span> <span class="pp-line" style="min-width:50px;">${has(d.amount_refunded) ? money(d.amount_refunded) : ''}</span></div>
        </div>
      </div>
      <div class="pp-row">
        <div class="pp-cell" style="min-height:150px;">
          <span class="pp-tag">A</span> <i>Requested by:</i>
          <div class="pp-sig"><span class="pp-ink">${esc(requested)}</span><small>Name of Requestor</small></div>
          <div style="margin-top:12px;"><i>Approved by:</i></div>
          <div class="pp-sig" style="margin-top:6px;"><span class="pp-ink">${esc(d.approved_by_name || '')}</span><small>Immediate Supervisor</small></div>
        </div>
        <div class="pp-cell pp-bl">
          <span class="pp-tag">C</span> <span style="margin-left:14px;">${chk(d.received_refund)}<i>Received Refund</i></span><br>
          <span style="margin-left:60px;">${chk(d.reimbursement_paid)}<i>Reimbursement Paid</i></span>
          <div class="pp-sig" style="margin-top:46px;"><span class="pp-ink"></span><small>Petty Cash Custodian</small></div>
        </div>
      </div>
      <div class="pp-row">
        <div class="pp-cell" style="min-height:150px;">
          <span class="pp-tag">B</span> <i>Paid by:</i>
          <div class="pp-sig"><span class="pp-ink">${esc(custodian)}</span><small>Petty Cash Custodian</small></div>
          <div style="margin-top:12px;"><i>Cash Received by:</i></div>
          <div class="pp-sig" style="margin-top:6px;"><span class="pp-ink">${esc(requested)}</span><small>Signature over Printed Name of Payee</small></div>
        </div>
        <div class="pp-cell pp-bl">
          <span class="pp-tag">D</span> <span style="margin-left:14px;">${chk(d.liquidation_submitted)}<i>Liquidation Submitted:</i></span><br>
          <span style="margin-left:60px;">${chk(d.reimbursement_received)}<i>Reimbursement Received by:</i></span>
          <div class="pp-sig" style="margin-top:46px;"><span class="pp-ink"></span><small>Signature of Payee</small></div>
          <div style="margin-top:10px;">Date: <span class="pp-line" style="min-width:90px;">${esc(pcvro_date(d.payee_signature_date))}</span></div>
        </div>
      </div>`;
    paper.style.zoom = pcvro_scale;
}
</script>
