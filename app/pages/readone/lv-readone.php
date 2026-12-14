<?php
/**
 * lv-readone.php
 *
 * Read-only "View" modal for one liquidation voucher (fims.liquidations_voucher + its line items).
 * JS namespace: lvr_   HTML ID prefix: lvr-
 *
 *   lvr_open(id)   fetches GET /liquidation-vouchers/read/{id}
 *   lvr_close()
 *
 * Included by app/pages/liquidation-voucher-page.php, which provides lv_api, lv_esc, lv_money, lv_fmtDate and lv_toast.
 */
?>
<style>
#lvr-overlay .lvr-hdr { font-size:13px;font-weight:700;color:#fff;background:var(--afims-heading, #000E3E);margin:22px 0 12px;padding:10px 14px;border-radius:8px;text-transform:uppercase;letter-spacing:.02em; }
#lvr-overlay .lvr-hdr:first-child { margin-top:0; }
#lvr-overlay .lvr-card { background:var(--afims-surface, #fff);border:1px solid var(--afims-border, #E4ECF2);border-radius:12px;padding:14px 18px;margin-bottom:14px; }
#lvr-overlay .lvr-kv { display:grid;grid-template-columns:repeat(3,1fr);gap:12px; }
#lvr-overlay .lvr-k { font-size:10px;font-weight:700;text-transform:uppercase;letter-spacing:.05em;color:var(--afims-text-muted, #62657E);margin-bottom:3px; }
#lvr-overlay .lvr-v { font-size:13px;font-weight:600;color:var(--afims-text, #1A1B21); }
#lvr-overlay .lvr-tbl { width:100%;border-collapse:collapse;font-size:13px; }
#lvr-overlay .lvr-tbl th { padding:10px 12px;font-size:12px;font-weight:700;text-transform:uppercase;letter-spacing:.02em;color:var(--afims-text-muted, #475069);background:var(--afims-surface-subtle, #F4F7FA);text-align:left; }
#lvr-overlay .lvr-tbl td { padding:10px 12px;border-bottom:1px solid var(--afims-border, #E4ECF2); }
#lvr-overlay .lvr-r { text-align:right;font-variant-numeric:tabular-nums; }
#lvr-overlay .lvr-sum { display:grid;gap:8px; }
#lvr-overlay .lvr-sum > div { display:flex;justify-content:space-between;font-size:13px; }
#lvr-overlay .lvr-sum-res { padding:10px 12px;border-radius:8px;background:var(--afims-primary-soft, #E3EBFB);font-weight:700;color:var(--afims-heading, #000E3E); }
#lvr-overlay .lvr-sum-res.add { background:var(--afims-warning-soft, #FFF4CC); }
@media (max-width:760px) { #lvr-overlay .lvr-kv { grid-template-columns:1fr; } }
</style>

<div class="nha-overlay" id="lvr-overlay" role="dialog" aria-modal="true">
    <div class="nha-modal u-modal-lg">
        <div class="nha-modal-hdr">
            <div class="nha-modal-title" id="lvr-title">Liquidation Voucher</div>
            <button type="button" class="nha-modal-close" onclick="lvr_close()">&times;</button>
        </div>
        <div class="nha-modal-body" id="lvr-body"><div class="nha-loader"><div class="nha-spinner-sm"></div> Loading…</div></div>
        <div class="nha-modal-foot">
            <button type="button" class="nha-btn nha-btn-ghost" onclick="lvr_close()">Close</button>
        </div>
    </div>
</div>

<script>
function lvr_close() { document.getElementById('lvr-overlay').classList.remove('open'); document.body.style.overflow = ''; }

async function lvr_open(id) {
    const body = document.getElementById('lvr-body');
    body.innerHTML = '<div class="nha-loader"><div class="nha-spinner-sm"></div> Loading…</div>';
    document.getElementById('lvr-overlay').classList.add('open'); document.body.style.overflow = 'hidden';
    try {
        const d = (await lv_api('/liquidation-vouchers/read/' + encodeURIComponent(id))).data;
        document.getElementById('lvr-title').textContent = d.lv_number || 'Liquidation Voucher';
        const kv = (k, v) => `<div><div class="lvr-k">${k}</div><div class="lvr-v">${v || '—'}</div></div>`;
        const extra = Number(d.additional_reimbursement) > 0;
        const rows = (d.lines || []).map(l => `<tr>
            <td>${l.account_code ? `<div style="font-weight:600;">${lv_esc(l.account_code)} — ${lv_esc(l.account_title)}</div>` : ''}<div>${lv_esc(l.expense_name) || '—'}</div></td>
            <td class="lvr-r">${lv_money(l.granted)}</td>
            <td class="lvr-r">${lv_money(l.actual)}</td>
            <td>${lv_esc(l.doc_type)} ${lv_esc(l.doc_no)}</td>
            <td>${lv_esc(lv_fmtDate(l.doc_date))}</td></tr>`).join('');
        body.innerHTML = `
            <p class="lvr-hdr">A. Document Liquidated</p>
            <div class="lvr-card"><div class="lvr-kv">
                ${kv('LV No.', lv_esc(d.lv_number))}
                ${kv('Type', d.source_type === 'PCV' ? 'Petty Cash Voucher' : lv_esc(d.source_type))}
                ${kv('Document No.', lv_esc(d.source_no))}
                ${kv('Payee / Custodian', lv_esc(d.payee_name))}
                ${kv('Fund', lv_esc(d.fund_no))}
                ${kv('Liquidated', lv_esc(lv_fmtDate(d.liquidated_at)))}
            </div></div>
            <p class="lvr-hdr">B. Actual Expenses</p>
            <div class="lvr-card" style="padding:0;overflow:hidden;"><div style="overflow-x:auto;"><table class="lvr-tbl">
                <thead><tr><th>Account Code / Expense</th><th class="lvr-r">Amount Granted</th><th class="lvr-r">Actual Amount</th><th>OR / SI</th><th>Document Date</th></tr></thead>
                <tbody>${rows || '<tr><td colspan="5" style="text-align:center;">No lines.</td></tr>'}</tbody>
            </table></div></div>
            <p class="lvr-hdr">C. Liquidation Summary</p>
            <div class="lvr-card"><div class="lvr-sum">
                <div><span>Amount Granted</span><b>${lv_money(d.amount_granted)}</b></div>
                <div><span>Less: Actual Amount Paid</span><b>${lv_money(d.total_amount_paid)}</b></div>
                <div class="lvr-sum-res${extra ? ' add' : ''}"><span>${extra ? 'Additional Reimbursement Requested' : 'Excess Cash for Return'}</span><b>${lv_money(extra ? d.additional_reimbursement : d.excess_cash)}</b></div>
            </div>
            ${Number(d.excess_cash) > 0 ? `<div class="lvr-kv" style="margin-top:14px;padding-top:14px;border-top:1px solid var(--afims-border, #E4ECF2);">
                ${kv('Amount Returned', d.amount_returned != null ? lv_money(d.amount_returned) : 'Not yet returned')}
                ${kv('Date Returned', lv_esc(lv_fmtDate(d.returned_date)))}
                ${kv('Receipt Confirmed', d.return_received ? 'Yes' : 'No')}
            </div>` : ''}
            </div>
            <p class="lvr-hdr">D. Liquidated By</p>
            <div class="lvr-card"><div class="lvr-kv">${kv('Name', lv_esc(d.liquidated_by_name))}${kv('Position', lv_esc(d.liquidated_by_position))}</div></div>`;
    } catch (e) {
        body.innerHTML = `<p style="color:var(--afims-danger, #DC3545);">${lv_esc(e.message)}</p>`;
    }
}
</script>
