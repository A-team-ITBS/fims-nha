<?php
/**
 * pcf-review-form.php
 *
 * Replenishment Review of the Petty Cash Fund registry (step 10 of the petty cash flow — Accounting): the tab's list and the review modal.
 * The tab's own markup is in pcf-page.php; the list + review code is here (JS prefix pcfr_).
 *
 * The custodian raises the RFA and DV of a replenishment (Replenishments tab) and, once the DV is Released, submits it to Accounting -> it lands here as "For Accounting review". Accounting opens it and,
 * for each PCV in it, ticks the four checks (supporting documents complete / expenses within authorized purpose / no existing replenishment claim /
 * no duplicate PCVs), reads the liquidation's supporting documents, and may RETURN the PCV for compliance (remarks required — it leaves the replenishment
 * and the custodian can claim it again). Approve then verifies the remaining PCVs.
 *
 * API: app/routes/petty_cash_voucher.php (/petty-cash-vouchers/replenishments, /{id}, /{id}/return-item, /{id}/approve) -> PettyCashVoucherService.
 * Shares the page's pcf_ helpers (pcf_api / pcf_esc / pcf_money / pcf_toast / pcf_confirm / pcf_askRemarks) and the .pcf-* / .nha-* styles.
 */
?>

<style>
#pcfr-overlay { display:none;position:fixed;inset:0;z-index:9100;padding:16px;background:rgba(15,32,69,.6);align-items:center;justify-content:center;backdrop-filter:blur(3px); }
#pcfr-overlay.open { display:flex; }
#pcfr-card { background:var(--afims-surface, #FFFFFF);border-radius:16px;max-height:92vh;width:100%;max-width:96vw;display:flex;flex-direction:column;overflow:hidden;
    box-shadow:0 32px 80px rgba(0,0,0,.28);font-family:'IBM Plex Sans',sans-serif; }
#pcfr-hdr { display:flex;align-items:center;justify-content:space-between;padding:16px 22px;background:var(--afims-heading-fill, #000E3E);flex-shrink:0; }
#pcfr-close { border:none;background:color-mix(in srgb, var(--afims-surface, #FFFFFF) 12%, transparent);cursor:pointer;width:30px;height:30px;border-radius:8px;
    color:var(--afims-text-disabled, #A9AAB8);font-size:18px;line-height:1; }
#pcfr-body { flex:1 1 auto;min-height:0;overflow:auto;padding:20px 22px; }
#pcfr-meta { display:grid;grid-template-columns:repeat(4, minmax(0,1fr));gap:12px;margin-bottom:16px; }
#pcfr-meta div { border:1px solid var(--afims-border, #E4ECF2);border-radius:10px;padding:10px 12px;font-size:13px; }
#pcfr-meta small { display:block;font-size:10px;font-weight:700;text-transform:uppercase;letter-spacing:.05em;color:var(--afims-text-muted, #62657E);margin-bottom:3px; }
.pcfr-tbl { width:100%;border-collapse:collapse;font-size:12.5px; }
.pcfr-tbl th { text-align:left;padding:8px 10px;font-size:10.5px;text-transform:uppercase;letter-spacing:.05em;color:var(--afims-text-muted, #62657E);background:var(--afims-surface-subtle, #F4F7FA);border-bottom:1px solid var(--afims-border, #E4ECF2); }
.pcfr-tbl td { padding:10px;border-bottom:1px solid var(--afims-border, #E4ECF2);vertical-align:top; }
.pcfr-tbl .r { text-align:right;white-space:nowrap;font-variant-numeric:tabular-nums; }
.pcfr-tbl .c { text-align:center; }
.pcfr-tbl tr.ret td { background:#FEF2F2;opacity:.85; }
.pcfr-tbl input[type=checkbox] { width:16px;height:16px;cursor:pointer; }
.pcfr-sub { font-size:11px;color:var(--afims-text-muted, #62657E);margin-top:2px; }
.pcfr-num { font-family:'IBM Plex Mono',monospace;font-size:11px;white-space:nowrap; }
.pcfr-btn-sm { height:28px;padding:0 12px;border-radius:6px;border:1px solid var(--afims-danger, #DC3545);font-size:11px;font-weight:600;cursor:pointer;background:var(--afims-surface, #FFFFFF);color:var(--afims-danger, #DC3545); }
#pcfr-footer { display:flex;align-items:center;justify-content:space-between;gap:8px;padding:14px 22px;border-top:1px solid var(--afims-border, #E4ECF2);flex-shrink:0; }
.pcfr-empty { padding:16px;text-align:center;font-size:12px;color:var(--afims-text-muted, #62657E); }
@media (max-width:900px) { #pcfr-meta { grid-template-columns:repeat(2, minmax(0,1fr)); } }
</style>

<div id="pcfr-overlay">
    <div id="pcfr-card">
        <div id="pcfr-hdr">
            <div>
                <p class="pcf-hdr-tag">Accounting</p>
                <p class="pcf-hdr-title" id="pcfr-title">Review Replenishment</p>
            </div>
            <button type="button" id="pcfr-close" aria-label="Close" onclick="pcfr_close()">&times;</button>
        </div>
        <div id="pcfr-body"></div>
        <div id="pcfr-footer">
            <span id="pcfr-hint" class="pcf-hint"></span>
            <span>
                <button type="button" class="pcf-btn pcf-btn-ghost" onclick="pcfr_close()">Close</button>
                <button type="button" class="pcf-btn pcf-btn-navy" id="pcfr-approve" onclick="pcfr_approve()" style="margin-left:6px;">Approve</button>
            </span>
        </div>
    </div>
</div>

<script>
/* ══════════════════════════════════════════════════════════════
   REPLENISHMENT REVIEW   prefix: pcfr_
═══════════════════════════════════════════════════════════════ */
let pcfr_rows = [];       // the list on the tab
let pcfr_current = null;  // the replenishment open in the modal
const PCFR_STATUS = {
    FOR_REVIEW: ['For Accounting review', '#D97706'], APPROVED: ['Verified', '#16A34A'], RETURNED: ['Returned', '#DC2626'], CANCELLED: ['Cancelled', '#64748B'],
};

async function pcfr_loadTab() {
    try {
        pcfr_rows = ((await pcf_api('/petty-cash-vouchers/replenishments')).data ?? []).filter(r => r.status !== 'DRAFT' && r.status !== 'CANCELLED');   // Accounting only sees what was submitted
        pcfr_renderTab();
    } catch (e) {
        $pcf('pcfr-tbody').innerHTML = `<tr><td colspan="9" class="pcfr-empty">${pcf_esc(e.message)}</td></tr>`;
    }
}

function pcfr_badge(label, color) {
    return `<span class="nha-bdg" style="background:${color}1A;color:${color};border:1px solid ${color}40;">${pcf_esc(label)}</span>`;
}

function pcfr_renderTab() {
    const body = $pcf('pcfr-tbody');
    const st = $pcf('pcfr-filter-status').value;
    const q = $pcf('pcfr-filter-search').value.trim().toLowerCase();
    const rows = pcfr_rows.filter(r => (!st || r.status === st)
        && (!q || [r.replenishment_no, r.pcf_number, r.officer_name].some(v => String(v || '').toLowerCase().includes(q))));
    $pcf('pcfr-count').textContent = rows.length;
    if (!rows.length) { body.innerHTML = '<tr><td colspan="9" class="pcfr-empty">No replenishments.</td></tr>'; return; }
    const short = iso => String(iso || '').slice(0, 10);
    body.innerHTML = rows.map((r, i) => {
        const [label, color] = PCFR_STATUS[r.status] || [r.status, '#64748B'];
        const id = Number(r.replenishment_id);
        return `<tr>
            <td>${i + 1}</td>
            <td><span class="pcfr-num">${pcf_esc(r.replenishment_no)}</span><div class="pcfr-sub">${pcf_esc(short(r.created_at))}</div></td>
            <td><span class="pcfr-num">${pcf_esc(r.pcf_number)}</span><div class="pcfr-sub">${pcf_esc(r.officer_name)}</div></td>
            <td style="white-space:nowrap;">${pcf_esc(short(r.period_from))} → ${pcf_esc(short(r.period_to))}</td>
            <td class="r">${Number(r.pcv_count)}${Number(r.returned_count) ? `<div class="pcfr-sub" style="color:#DC2626;">${Number(r.returned_count)} returned</div>` : ''}</td>
            <td class="r"><b>${pcf_money(r.total_amount)}</b></td>
            <td>${pcfr_badge(label, color)}</td>
            <td>${r.rfa_reference_no ? pcf_esc(r.rfa_reference_no) : '—'}</td>
            <td><button type="button" class="nha-menu-trigger" onclick="pcfr_open(${id})">${r.status === 'FOR_REVIEW' ? 'Review' : 'View'}</button></td>
        </tr>`;
    }).join('');
}

/* ── The review modal ─────────────────────────────────────── */
async function pcfr_open(id) {
    try {
        const json = await pcf_api('/petty-cash-vouchers/replenishments/' + encodeURIComponent(id));
        pcfr_current = json.data;
        pcfr_render();
        $pcf('pcfr-overlay').classList.add('open');
    } catch (e) { pcf_toast(e.message, 'error'); }
}
function pcfr_close() { $pcf('pcfr-overlay').classList.remove('open'); pcfr_current = null; }

function pcfr_render() {
    const r = pcfr_current;
    const editable = r.status === 'FOR_REVIEW';
    const [label, color] = PCFR_STATUS[r.status] || [r.status, '#64748B'];
    const short = iso => String(iso || '').slice(0, 10);
    $pcf('pcfr-title').textContent = `Review Replenishment ${r.replenishment_no}`;
    const chk = (it, key, field) => `<td class="c"><input type="checkbox" data-pcv="${Number(it.petty_cash_voucher_id)}" data-chk="${key}"${it[field] ? ' checked' : ''}${editable && it.status !== 'RETURNED' ? '' : ' disabled'}></td>`;
    $pcf('pcfr-body').innerHTML = `
        <div id="pcfr-meta">
            <div><small>Fund</small><b>${pcf_esc(r.pcf_number)}</b><div class="pcfr-sub">${pcf_esc(r.officer_name)}</div></div>
            <div><small>Period covered</small>${pcf_esc(short(r.period_from))} → ${pcf_esc(short(r.period_to))}</div>
            <div><small>Amount to replenish</small><b>${pcf_money(r.total_amount)}</b></div>
            <div><small>Status</small>${pcfr_badge(label, color)}</div>
        </div>
        <div style="overflow-x:auto;"><table class="pcfr-tbl"><thead><tr>
            <th>PCV</th><th>Particulars</th><th class="r">Granted</th><th class="r">Actual paid</th><th>Supporting documents</th>
            <th class="c">Docs complete</th><th class="c">Within purpose</th><th class="c">No existing claim</th><th class="c">No duplicate</th><th>Decision</th></tr></thead><tbody>
        ${(r.items || []).map(it => {
            const returned = it.status === 'RETURNED';
            const docs = (it.file_attachments || []).filter(a => !a.deleted_at && a.file_meta && !a.file_meta.deleted_at)
                .map(a => a.file_meta.link ? `<a href="${pcf_esc(a.file_meta.link)}" target="_blank" rel="noopener">${pcf_esc(a.file_meta.document_name || 'Document')}</a>` : pcf_esc(a.file_meta.document_name || 'Document')).join('<br>');
            return `<tr class="${returned ? 'ret' : ''}">
                <td><span class="pcfr-num">${pcf_esc(it.pcv_number)}</span><div class="pcfr-sub">${pcf_esc(it.lv_number || 'not liquidated')} · ${pcf_esc(short(it.pcv_date))}</div></td>
                <td>${pcf_esc(it.particulars) || '—'}</td>
                <td class="r">${pcf_money(it.amount_granted)}</td><td class="r"><b>${pcf_money(it.total_amount_paid)}</b></td>
                <td>${docs || '<span class="pcfr-sub">No documents attached</span>'}</td>
                ${chk(it, 'docs', 'chk_docs')}${chk(it, 'purpose', 'chk_purpose')}${chk(it, 'no_claim', 'chk_no_claim')}${chk(it, 'no_dup', 'chk_no_dup')}
                <td>${returned ? `${pcfr_badge('Returned', '#DC2626')}<div class="pcfr-sub" style="color:#DC2626;">${pcf_esc(it.remarks)}</div>`
                    : editable ? `<button type="button" class="pcfr-btn-sm" onclick="pcfr_returnItem(${Number(it.petty_cash_voucher_id)})">Return for compliance</button>`
                    : pcfr_badge(it.status === 'APPROVED' ? 'Approved' : 'Pending', it.status === 'APPROVED' ? '#16A34A' : '#64748B')}</td>
            </tr>`;
        }).join('')}
        </tbody></table></div>`;
    $pcf('pcfr-approve').style.display = editable ? '' : 'none';
    $pcf('pcfr-hint').textContent = editable ? 'PCVs you do not return are verified together. A returned PCV leaves the replenishment and the custodian can claim it again.' : '';
}

/* The four checks as ticked right now: { "<pcv id>": { docs, purpose, no_claim, no_dup } }. */
function pcfr_checks() {
    const out = {};
    document.querySelectorAll('#pcfr-body input[data-chk]').forEach(c => {
        const id = c.dataset.pcv;
        (out[id] = out[id] || {})[c.dataset.chk] = c.checked;
    });
    return out;
}

async function pcfr_returnItem(pcvId) {
    const it = (pcfr_current.items || []).find(x => Number(x.petty_cash_voucher_id) === Number(pcvId));
    const remarks = await pcf_askRemarks(`Return ${it?.pcv_number || 'this PCV'} for compliance?`, 'What must the custodian comply with? (required)', 'Return', 'Say what the custodian must comply with.');
    if (remarks === null) return;
    try {
        const json = await pcf_api(`/petty-cash-vouchers/replenishments/${encodeURIComponent(pcfr_current.replenishment_id)}/return-item`, {
            method: 'PATCH', headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ petty_cash_voucher_id: Number(pcvId), remarks, checks: pcfr_checks()[pcvId] || {} }),
        });
        pcf_toast(json.message || 'Returned.', 'success');
        await pcfr_open(pcfr_current.replenishment_id);
        pcfr_loadTab();
    } catch (e) { pcf_toast(e.message, 'error'); }
}

async function pcfr_approve() {
    const open = (pcfr_current.items || []).filter(x => x.status !== 'RETURNED').length;
    if (!await pcf_confirm('Approve this replenishment?', `${open} PCV${open === 1 ? '' : 's'} will be verified.`, 'Approve')) return;
    try {
        const json = await pcf_api(`/petty-cash-vouchers/replenishments/${encodeURIComponent(pcfr_current.replenishment_id)}/approve`, {
            method: 'PATCH', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ checks: pcfr_checks() }),
        });
        pcf_toast(json.message || 'Approved.', 'success');
        pcfr_close();
        pcfr_loadTab();
    } catch (e) { pcf_toast(e.message, 'error'); }
}

/* Called from pcf-page.php's pcf_bindEvents(). */
function pcfr_bindEvents() {
    $pcf('pcfr-filter-status').addEventListener('change', pcfr_renderTab);
    $pcf('pcfr-filter-search').addEventListener('input', pcfr_renderTab);
}
</script>
