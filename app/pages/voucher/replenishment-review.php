<?php
/**
 * replenishment-review.php
 *
 * Accounting's review of a Petty Cash REPLENISHMENT inside the Disbursement Voucher view (voucher/readone.php) — step 10 of the petty cash flow.
 * A DV raised against a replenishment's RFA shows, at its Accounting stage, the PCVs the replenishment covers: per PCV the liquidation's supporting
 * documents, the four checks (documents complete / within authorized purpose / no existing claim / no duplicate) and "Return for compliance" (the PCV
 * leaves the replenishment and the DV's amount drops by it). Ticks are saved as they are made. There is no separate Verify / Approve: forwarding the DV
 * to the Division Manager approves the replenishment (PettyCashVoucherService::approveOnForward()).
 *
 * JS prefix vrp_. vr_render() leaves an empty #vrp-panel and calls vrp_load(dv). Uses readone's VR_API / vr_authFetch / vr_esc / vr_peso / vr_open
 * and the page's vl_toast; Swal comes from the layout. Backend: /petty-cash-vouchers/replenishments (?allocation_id=, /{id}, /{id}/check, /{id}/return-item).
 */
?>
<script>
let vrp_rep = null;   // the replenishment shown in the open DV

async function vrp_api(path, opts = {}) {
    const res = await vr_authFetch(`${VR_API}/petty-cash-vouchers/replenishments${path}`, opts);
    const json = await res.json().catch(() => ({}));
    if (!res.ok || json.success === false) throw new Error(json.message || `HTTP ${res.status}`);
    return json;
}

/* Called by vr_render(): finds the replenishment raised for one of this DV's RFAs and paints the panel (nothing when there is none). */
async function vrp_load(dv) {
    const box = document.getElementById('vrp-panel');
    vrp_rep = null;
    if (!box) return;
    box.innerHTML = '';
    try {
        for (const rfa of (dv.rfas || [])) {
            const list = (await vrp_api('?allocation_id=' + encodeURIComponent(rfa.allocation_id))).data || [];
            const hit = list.find(r => r.status !== 'CANCELLED');
            if (hit) { vrp_rep = (await vrp_api('/' + encodeURIComponent(hit.replenishment_id))).data; break; }
        }
    } catch (e) { return; }   // not a petty cash DV, or not allowed to see it
    if (vrp_rep) vrp_render();
}

const VRP_STATUS = { DRAFT: ['Under review', '#D97706'], APPROVED: ['Approved', '#16A34A'], RETURNED: ['Returned', '#DC2626'] };
const VRP_ITEM = { PENDING: ['Pending', '#64748B'], APPROVED: ['Approved', '#16A34A'], RETURNED: ['Returned', '#DC2626'] };

function vrp_badge(label, color) {
    return `<span class="nha-bdg" style="background:${color}1A;color:${color};border:1px solid ${color}40;">${vr_esc(label)}</span>`;
}

/* An accounting-entries table: account (code + title), Dr, Cr, with totals. Debits first. */
function vrp_entriesHtml(lines) {
    const ls = (lines || []).filter(l => (Number(l.debit) || 0) > 0 || (Number(l.credit) || 0) > 0)
        .sort((a, b) => ((Number(b.debit) || 0) > 0) - ((Number(a.debit) || 0) > 0));
    if (!ls.length) return '<span class="vrp-sub">No accounting entries recorded.</span>';
    const dr = ls.reduce((t, l) => t + (Number(l.debit) || 0), 0), cr = ls.reduce((t, l) => t + (Number(l.credit) || 0), 0);
    return `<table class="vrp-ent"><thead><tr><th>Account</th><th class="n">Debit</th><th class="n">Credit</th></tr></thead><tbody>${ls.map(l => {
        const d = Number(l.debit) || 0, c = Number(l.credit) || 0;
        return `<tr><td style="${c > 0 && d <= 0 ? 'padding-left:22px;' : ''}"><span class="vrp-code">${vr_esc(l.account_code || '')}</span> ${vr_esc(l.account_title || '')}${l.sl_code ? `<span class="vrp-sub">SL ${vr_esc(l.sl_code)}</span>` : ''}</td>
            <td class="n">${d > 0 ? vr_peso(d) : ''}</td><td class="n">${c > 0 ? vr_peso(c) : ''}</td></tr>`;
    }).join('')}<tr class="tot"><td>Total</td><td class="n">${vr_peso(dr)}</td><td class="n">${vr_peso(cr)}</td></tr></tbody></table>`;
}
/* The replenishment's combined entry: the entries of every PCV still in it, summed per account. */
function vrp_combinedEntries(items) {
    const by = new Map();
    items.filter(i => i.status !== 'RETURNED').forEach(i => (i.entries || []).forEach(l => {
        const k = (l.account_code || l.account_id) + '|' + (l.sl_code || '');
        const cur = by.get(k) || { account_code: l.account_code, account_title: l.account_title, sl_code: l.sl_code, debit: 0, credit: 0 };
        cur.debit += Number(l.debit) || 0; cur.credit += Number(l.credit) || 0; by.set(k, cur);
    }));
    return [...by.values()];
}

function vrp_render() {
    const box = document.getElementById('vrp-panel'), r = vrp_rep;
    if (!box || !r) return;
    const can = !!r.can_review, short = iso => String(iso || '').slice(0, 10);
    const [label, color] = VRP_STATUS[r.status] || [r.status, '#64748B'];
    const CHECKS = [['docs', 'chk_docs', 'Supporting documents complete'], ['purpose', 'chk_purpose', 'Within authorized purpose'],
                    ['no_claim', 'chk_no_claim', 'No existing replenishment claim'], ['no_dup', 'chk_no_dup', 'No duplicate PCVs']];
    const cards = (r.items || []).map(it => {
        const returned = it.status === 'RETURNED', editable = can && !returned;
        const docs = (it.file_attachments || []).filter(a => !a.deleted_at && a.file_meta && !a.file_meta.deleted_at)
            .map(a => { const u = a.file_meta.view_url || a.file_meta.link || ''; const n = vr_esc(a.file_meta.document_name || 'Document'); return u ? `<a href="${vr_esc(u)}" target="_blank" rel="noopener" class="vrp-doc">${n}</a>` : `<span class="vrp-doc">${n}</span>`; }).join('');
        const [il, ic] = VRP_ITEM[it.status] || [it.status, '#64748B'];
        const diff = Math.abs((Number(it.total_amount_paid) || 0) - (Number(it.amount_granted) || 0)) > 0.005;
        return `<div class="vrp-item${returned ? ' ret' : ''}">
            <div class="vrp-item-top">
                <div style="min-width:0;"><code class="vrp-pcv">${vr_esc(it.pcv_number)}</code>
                    <span class="vrp-sub">${vr_esc(it.lv_number || 'not liquidated')} · ${vr_esc(short(it.pcv_date))}</span></div>
                <div class="vrp-amt"><b>${vr_peso(it.total_amount_paid)}</b>${diff ? `<span class="vrp-sub">granted ${vr_peso(it.amount_granted)}</span>` : ''}</div>
            </div>
            <div class="vrp-part">${vr_esc(it.particulars) || '—'}</div>
            <div class="vrp-docs"><span class="vrp-lbl">Supporting documents</span>${docs || '<span class="vrp-sub">No documents attached</span>'}</div>
            ${returned ? '' : `<details class="vrp-ent-wrap"><summary>Accounting entries</summary>${vrp_entriesHtml(it.entries)}</details>`}
            ${returned ? `<div class="vrp-ret-note">${vrp_badge(il, ic)} <span>${vr_esc(it.remarks)}</span></div>` : `
            <div class="vrp-checks">${CHECKS.map(([k, f, t]) => `<label class="vrp-chk"><input type="checkbox" onchange="vrp_check(this)" data-pcv="${Number(it.petty_cash_voucher_id)}" data-chk="${k}"${it[f] ? ' checked' : ''}${editable ? '' : ' disabled'}> ${t}</label>`).join('')}</div>
            <div class="vrp-item-foot">${can ? `<button type="button" class="nha-btn nha-btn-ghost vrp-ret-btn" onclick="vrp_returnItem(${Number(it.petty_cash_voucher_id)})">Return for compliance</button>` : vrp_badge(il, ic)}</div>`}
        </div>`;
    }).join('');
    const hint = can ? 'Tick the checks for each PCV and return what does not comply. A returned PCV drops out of this voucher\'s amount. Forwarding this voucher approves the replenishment with the PCVs not returned.'
        : (r.status === 'APPROVED' ? 'Approved by Accounting.' : (r.review_block || ''));
    box.innerHTML = `<style>
        #vrp-panel .vrp-head { display:flex;align-items:center;justify-content:space-between;gap:10px;flex-wrap:wrap;margin-bottom:12px; }
        #vrp-panel .vrp-meta { font-size:12px;color:#62657E;line-height:1.5; }
        #vrp-panel .vrp-meta b { color:#000E3E; }
        #vrp-panel .vrp-item { border:1px solid #E4ECF2;border-radius:10px;padding:12px 14px;margin-bottom:10px;background:#fff; }
        #vrp-panel .vrp-item.ret { background:#FEF2F2;border-color:#FECACA; }
        #vrp-panel .vrp-item-top { display:flex;justify-content:space-between;align-items:flex-start;gap:12px; }
        #vrp-panel .vrp-pcv { font-size:12px;font-weight:700;color:#BE185D;background:#FDF2F8;padding:2px 7px;border-radius:5px; }
        #vrp-panel .vrp-sub { display:block;font-size:11px;color:#62657E;margin-top:3px; }
        #vrp-panel .vrp-amt { text-align:right;white-space:nowrap;font-size:14px; }
        #vrp-panel .vrp-part { font-size:13px;margin:8px 0 10px;line-height:1.4; }
        #vrp-panel .vrp-lbl { display:block;font-size:10px;font-weight:700;text-transform:uppercase;letter-spacing:.05em;color:#62657E;margin-bottom:4px; }
        #vrp-panel .vrp-docs { margin-bottom:10px; }
        #vrp-panel .vrp-doc { display:block;font-size:12px;color:#1D4ED8;word-break:break-all;margin-bottom:2px; }
        #vrp-panel .vrp-ent-wrap { margin-bottom:10px; }
        #vrp-panel .vrp-ent-wrap summary { outline:none;cursor:pointer;font-size:10px;font-weight:700;text-transform:uppercase;letter-spacing:.05em;color:#62657E;margin-bottom:0; }
        #vrp-panel .vrp-ent-wrap[open] summary { margin-bottom:8px; }
        #vrp-panel .vrp-ent { width:100%;border-collapse:collapse;font-size:12px; }
        #vrp-panel .vrp-ent th { text-align:left;font-size:10px;text-transform:uppercase;letter-spacing:.05em;color:#62657E;background:#F4F7FA;padding:6px 8px; }
        #vrp-panel .vrp-ent td { padding:6px 8px;border-bottom:1px solid #E4ECF2;vertical-align:top; }
        #vrp-panel .vrp-ent .n { text-align:right;white-space:nowrap;font-variant-numeric:tabular-nums; }
        #vrp-panel .vrp-ent th.n { text-align:right; }
        #vrp-panel .vrp-ent tr.tot td { font-weight:700;background:#F4F7FA;border-bottom:0; }
        #vrp-panel .vrp-code { font-family:'IBM Plex Mono',monospace;font-size:11px;color:#475569; }
        #vrp-panel .vrp-checks { display:grid;grid-template-columns:1fr 1fr;gap:6px 14px;padding:10px 12px;background:#F4F7FA;border-radius:8px; }
        #vrp-panel .vrp-chk { display:flex;align-items:center;gap:7px;font-size:12px;cursor:pointer; }
        #vrp-panel .vrp-chk input { width:15px;height:15px;flex-shrink:0; }
        #vrp-panel .vrp-item-foot { display:flex;justify-content:flex-end;margin-top:10px; }
        #vrp-panel .vrp-ret-btn { padding:5px 12px;font-size:11px;color:#DC2626;border-color:#DC2626; }
        #vrp-panel .vrp-ret-note { display:flex;align-items:flex-start;gap:8px;font-size:12px;color:#B91C1C; }
        #vrp-panel .vrp-foot { display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap;margin-top:4px; }
        #vrp-panel .vrp-hint { font-size:12px;color:#62657E;flex:1 1 220px; }
        @media (max-width:520px) { #vrp-panel .vrp-checks { grid-template-columns:1fr; } }
    </style>
    <div class="vr-doc-section" style="margin-top:16px;">
        <p class="vr-doc-section-hdr">Petty Cash Replenishment</p>
        <div class="vrp-head">
            <div class="vrp-meta"><b>${vr_esc(r.replenishment_no)}</b> ${vrp_badge(label, color)}<br>${vr_esc(r.pcf_number)} · ${vr_esc(r.officer_name)}<br>${vr_esc(short(r.period_from))} → ${vr_esc(short(r.period_to))}</div>
            <div class="vrp-amt" style="font-size:16px;"><span class="vrp-lbl" style="margin:0;">Amount to replenish</span><b>${vr_peso(r.total_amount)}</b></div>
        </div>
        ${cards}
        <div class="vrp-item"><details class="vrp-ent-wrap" style="margin:0;"><summary>Accounting entries of this replenishment (all PCVs not returned)</summary>${vrp_entriesHtml(vrp_combinedEntries(r.items || []))}</details></div>
        <div class="vrp-foot">
            <span class="vrp-hint">${vr_esc(hint)}</span>
        </div></div>`;
}

/* The four checks as ticked right now: { "<pcv id>": { docs, purpose, no_claim, no_dup } }. */
function vrp_checks() {
    const out = {};
    document.querySelectorAll('#vrp-panel input[data-chk]').forEach(c => { (out[c.dataset.pcv] = out[c.dataset.pcv] || {})[c.dataset.chk] = c.checked; });
    return out;
}

/* A tick is saved as soon as it is made; on failure the box goes back and the reason is shown. */
async function vrp_check(el) {
    const value = el.checked;
    try {
        await vrp_api(`/${encodeURIComponent(vrp_rep.replenishment_id)}/check`, {
            method: 'PATCH', headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ petty_cash_voucher_id: Number(el.dataset.pcv), check: el.dataset.chk, value }),
        });
        const it = (vrp_rep.items || []).find(x => Number(x.petty_cash_voucher_id) === Number(el.dataset.pcv));
        if (it) it[{ docs: 'chk_docs', purpose: 'chk_purpose', no_claim: 'chk_no_claim', no_dup: 'chk_no_dup' }[el.dataset.chk]] = value;
    } catch (e) { el.checked = !value; vl_toast(e.message, 'error'); }
}

async function vrp_returnItem(pcvId) {
    const it = (vrp_rep.items || []).find(x => Number(x.petty_cash_voucher_id) === Number(pcvId));
    const res = await Swal.fire({ title: `Return ${it?.pcv_number || 'this PCV'} for compliance?`, input: 'textarea', inputPlaceholder: 'What must the custodian comply with? (required)',
        text: `This voucher's amount drops by ${vr_peso(it?.amount || 0)}.`, showCancelButton: true, confirmButtonText: 'Return', inputValidator: v => (!v || !v.trim() ? 'Say what the custodian must comply with.' : undefined) });
    if (!res.isConfirmed) return;
    try {
        const json = await vrp_api(`/${encodeURIComponent(vrp_rep.replenishment_id)}/return-item`, {
            method: 'PATCH', headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ petty_cash_voucher_id: Number(pcvId), remarks: res.value.trim(), checks: vrp_checks()[pcvId] || {} }),
        });
        vl_toast(json.message || 'Returned.', 'success');
        vr_open(vr_id);   // the voucher's amount changed — reload it (and this panel)
    } catch (e) { vl_toast(e.message, 'error'); }
}
</script>
