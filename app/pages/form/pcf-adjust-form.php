<?php
/**
 * pcf-adjust-form.php
 *
 * Fund Adjustment of the Petty Cash Fund registry (PCF Management): the request modal (header button "New Adjustment Request", on the
 * Fund Adjustments tab) and the tab's list. The tab's markup is in pcf-page.php; its list + review code is here.
 *
 *   1. Select an existing PCF            Active / Acknowledged funds only
 *   2. Prepare the adjustment request    Increase or Decrease, the new authorized amount, the reason and the supporting documents (required)
 *   3. Validate and approve              the Fund Adjustments tab: Approve applies the new authorized amount (an increase never
 *                                        above the custodian's accountability); Reject (remarks) changes nothing.
 *   4. After approval                    an increase leaves a Disbursement Voucher due (FOR_DV); a decrease leaves the custodian's return of
 *                                        the excess cash due (FOR_RETURN) — shown in the Status column. Those two follow-ups are not built yet.
 *
 * API: app/routes/petty_cash_fund.php (/petty-cash-funds/adjustments, /adjustment-request/{id}, /adjustment-review/{id}) ->
 * PettyCashFundService -> fims.petty_cash_fund_adjustments ("01 - table/67").
 *
 * Shares the page's pcf_ helpers and the .pcf-* form classes of form/pcf-form.php; its own ids and functions are prefixed pcfa_.
 */
?>

<style>
#pcfa-overlay { display:none;position:fixed;inset:0;z-index:9100;padding:16px;
    background:rgba(15,32,69,.6);align-items:center;justify-content:center;backdrop-filter:blur(3px); }
#pcfa-overlay.open { display:flex; }
#pcfa-card { background:var(--afims-surface, #FFFFFF);border-radius:16px;max-height:90vh;width:100%;
    max-width:var(--modal-desktop, 70vw);display:flex;flex-direction:column;overflow:hidden;
    box-shadow:0 32px 80px rgba(0,0,0,.28);font-family:'IBM Plex Sans',sans-serif; }
#pcfa-hdr { display:flex;align-items:center;justify-content:space-between;padding:16px 22px;
    background:var(--afims-heading-fill, #000E3E);flex-shrink:0; }
#pcfa-close { border:none;background:color-mix(in srgb, var(--afims-surface, #FFFFFF) 12%, transparent);cursor:pointer;
    width:30px;height:30px;border-radius:8px;display:flex;align-items:center;justify-content:center;
    color:var(--afims-text-disabled, #A9AAB8);font-size:18px;line-height:1; }
#pcfa-close:hover { background:color-mix(in srgb, var(--afims-surface, #FFFFFF) 22%, transparent);color:var(--afims-pure-white, #FFFFFF); }
#pcfa-err { display:none;margin:18px 22px -4px;background:var(--afims-danger-soft, #FAE1E3);border:1px solid var(--afims-danger-soft, #FAE1E3);
    border-radius:8px;padding:10px 14px;font-size:12px;color:var(--afims-danger, #DC3545); }
#pcfa-form { display:flex;flex-direction:column;flex:1 1 auto;min-height:0;margin:0; }
#pcfa-body { flex:1 1 auto;min-height:0;overflow-y:auto;overscroll-behavior:contain;padding:22px; }
#pcfa-info { display:none;margin-top:10px;padding:10px 14px;border-radius:8px;background:var(--afims-surface-subtle, #F4F7FA);
    border:1px solid var(--afims-border, #E4ECF2);font-size:12px;color:var(--afims-text, #1A1B21); }
#pcfa-info.show { display:block; }
.pcfa-num { font-family:'IBM Plex Mono',monospace;font-size:11px;white-space:nowrap; }
.pcfa-sub { font-size:11px;color:var(--afims-text-muted, #62657E);margin-top:2px; }
.pcfa-empty { padding:16px;text-align:center;font-size:12px;color:var(--afims-text-muted, #62657E); }
#pcfa-footer { display:flex;align-items:center;justify-content:flex-end;gap:8px;padding:14px 22px;
    border-top:1px solid var(--afims-border, #E4ECF2);flex-shrink:0; }
</style>

<div id="pcfa-overlay">
    <div id="pcfa-card" class="u-modal-xl">
        <div id="pcfa-hdr">
            <div>
                <p class="pcf-hdr-tag">PCF Management</p>
                <p class="pcf-hdr-title">New Adjustment Request</p>
            </div>
            <button type="button" id="pcfa-close" aria-label="Close">&times;</button>
        </div>
        <div id="pcfa-err"></div>
        <form id="pcfa-form" autocomplete="off" novalidate>
            <div id="pcfa-body">
                <p class="pcf-section">Adjustment Request</p>
                <div class="pcf-grid full">
                    <div class="pcf-group">
                        <label class="pcf-label" for="pcfa-fund">Petty Cash Fund<span class="req">*</span></label>
                        <select id="pcfa-fund" class="pcf-select"><option value="">Select an existing fund…</option></select>
                        <div id="pcfa-info"></div>
                    </div>
                </div>
                <div class="pcf-grid" style="margin-top:14px;">
                    <div class="pcf-group">
                        <label class="pcf-label" for="pcfa-type">Adjustment<span class="req">*</span></label>
                        <select id="pcfa-type" class="pcf-select">
                            <option value="">Select…</option>
                            <option value="INCREASE">Increase the fund</option>
                            <option value="DECREASE">Decrease the fund</option>
                        </select>
                    </div>
                    <div class="pcf-group">
                        <label class="pcf-label" for="pcfa-amount">New Authorized Amount (₱)<span class="req">*</span></label>
                        <input type="number" id="pcfa-amount" class="pcf-input" min="0" step="0.01" placeholder="0.00">
                        <p class="pcf-hint" id="pcfa-diff"></p>
                    </div>
                </div>
                <div class="pcf-grid full" style="margin-top:14px;">
                    <div class="pcf-group">
                        <label class="pcf-label" for="pcfa-reason">Reason<span class="req">*</span></label>
                        <textarea id="pcfa-reason" class="pcf-textarea" maxlength="2000" placeholder="Why the fund is being adjusted"></textarea>
                    </div>
                </div>

                <p class="pcf-section">Supporting Documents <span style="text-transform:none;letter-spacing:0;font-weight:400;">(required)</span></p>
                <div id="pcfa-docs"></div>
                <button type="button" class="pcf-btn pcf-btn-ghost" id="pcfa-doc-add" style="margin-top:4px;">+ Add Document</button>
                <p class="pcf-hint" style="margin-top:8px;">Attach the documents that support the adjustment (e.g. memorandum, justification). Each file is uploaded as it is chosen.</p>
                <p class="pcf-hint" style="margin-top:8px;">An <b>increase</b> then needs a Disbursement Voucher for the additional amount; a <b>decrease</b> means the custodian returns the excess cash to Treasury.</p>
            </div>
            <div id="pcfa-footer">
                <button type="button" class="pcf-btn pcf-btn-ghost" id="pcfa-cancel">Close</button>
                <button type="submit" class="pcf-btn pcf-btn-navy" id="pcfa-save">Submit Adjustment Request</button>
            </div>
        </form>
    </div>
</div>

<script>
/* ══════════════════════════════════════════════════════════════
   FUND CLOSURE MODAL   prefix: pcfa_
═══════════════════════════════════════════════════════════════ */
let pcfa_funds = [];   // the funds the picker offers (Active / Acknowledged), keyed by id when one is picked

function pcfa_showErr(msg) {
    const el = $pcf('pcfa-err');
    el.textContent = msg || '';
    el.style.display = msg ? 'block' : 'none';
}

async function pcfa_open() {
    pcfa_showErr('');
    $pcf('pcfa-reason').value = '';
    $pcf('pcfa-type').value = '';
    $pcf('pcfa-amount').value = '';
    $pcf('pcfa-diff').textContent = '';
    $pcf('pcfa-docs').innerHTML = '';
    $pcf('pcfa-info').className = '';
    $pcf('pcfa-overlay').classList.add('open');
    await pcfa_loadFunds();
}

function pcfa_close() {
    $pcf('pcfa-overlay').classList.remove('open');
    pcfa_showErr('');
}

/* Step 1 — only a fund that can still be closed is offered. */
async function pcfa_loadFunds() {
    try {
        const json = await pcf_api('/petty-cash-funds/all');
        pcfa_funds = (json.data ?? []).filter(f => ['ACTIVE', 'ACKNOWLEDGED'].includes(String(f.status_code || '').toUpperCase()));
        $pcf('pcfa-fund').innerHTML = '<option value="">Select an existing fund…</option>' + pcfa_funds.map(f =>
            `<option value="${Number(f.petty_cash_fund_id)}">${pcf_esc(f.pcf_number)} — ${pcf_esc(f.officer_name)}</option>`).join('');
        pcfa_fundPicked();
    } catch (e) {
        pcfa_showErr(e.message);
    }
}

function pcfa_fundPicked() {
    const f = pcfa_funds.find(x => String(x.petty_cash_fund_id) === $pcf('pcfa-fund').value);
    const box = $pcf('pcfa-info');
    if (!f) { box.className = ''; box.innerHTML = ''; pcfa_diff(); return; }
    box.className = 'show';
    box.innerHTML = `Custodian: <b>${pcf_esc(f.officer_name)}</b> &nbsp;·&nbsp; Authorized: <b>${pcf_money(f.authorized_amount)}</b> &nbsp;·&nbsp; Status: <b>${pcf_esc(f.status_name || '')}</b>`;
    pcfa_diff();
}

/* The difference the typed amount makes, and a hint when it contradicts the chosen Increase / Decrease. */
function pcfa_diff() {
    const f = pcfa_funds.find(x => String(x.petty_cash_fund_id) === $pcf('pcfa-fund').value);
    const el = $pcf('pcfa-diff');
    const v = parseFloat($pcf('pcfa-amount').value);
    if (!f || isNaN(v)) { el.textContent = ''; return; }
    const d = v - Number(f.authorized_amount);
    el.textContent = d === 0 ? 'Same as the current amount.' : (d > 0 ? 'Increase of ' : 'Decrease of ') + pcf_money(Math.abs(d));
}

/* Step 3 — the Fund Adjustments TAB: every request, filtered on the tab's Status / Search; Approve / Reject sit in the row's Actions menu. */
let pcfa_rows = [];

async function pcfa_loadTab() {
    try {
        const json = await pcf_api('/petty-cash-funds/adjustments');
        pcfa_rows = json.data ?? [];
        pcfa_renderTab();
    } catch (e) {
        $pcf('pcfa-tbody').innerHTML = `<tr><td colspan="9" class="pcfa-empty">${pcf_esc(e.message)}</td></tr>`;
    }
}

function pcfa_renderTab() {
    const body = $pcf('pcfa-tbody');
    const st = $pcf('pcfa-filter-status').value;
    const q = $pcf('pcfa-filter-search').value.trim().toLowerCase();
    const rows = pcfa_rows.filter(r => (!st || String(r.status).toUpperCase() === st)
        && (!q || [r.adjustment_no, r.pcf_number, r.officer_name, r.reason].some(v => String(v || '').toLowerCase().includes(q))));
    $pcf('pcfa-count').textContent = rows.length;
    if (!rows.length) { body.innerHTML = '<tr><td colspan="9" class="pcfa-empty">No adjustment requests.</td></tr>'; return; }
    const colors = { PENDING: '#D97706', APPROVED: '#16A34A', REJECTED: '#DC2626' };
    const due = { FOR_DV: 'Disbursement Voucher due', FOR_RETURN: 'Excess cash to be returned' };
    body.innerHTML = rows.map((r, i) => {
        const s = String(r.status || '').toUpperCase();
        const c = colors[s] || '#64748B';
        const docs = (r.file_attachments || []).filter(a => !a.deleted_at && a.file_meta && !a.file_meta.deleted_at)
            .map(a => a.file_meta.link
                ? `<a href="${pcf_esc(a.file_meta.link)}" target="_blank" rel="noopener">${pcf_esc(a.file_meta.document_name || 'Document')}</a>`
                : pcf_esc(a.file_meta.document_name || 'Document')).join('<br>') || '—';
        const when = r.requested_at ? String(r.requested_at).slice(0, 10) : '';
        const id = Number(r.adjustment_id);
        const menu = s === 'PENDING' ? `<div class="nha-tools-menu">
            <button type="button" class="nha-menu-trigger" onclick="pcf_toggleMenu(this)">
                <svg fill="currentColor" viewBox="0 0 24 24"><circle cx="12" cy="5" r="2"/><circle cx="12" cy="12" r="2"/><circle cx="12" cy="19" r="2"/></svg>
                Actions
            </button>
            <div class="pcf-dropdown">
                <a class="pcf-menu-item" href="javascript:void(0);" onclick="pcf_closeMenus();pcfa_review(${id}, 'approve');">Approve</a>
                <a class="pcf-menu-item danger" href="javascript:void(0);" onclick="pcf_closeMenus();pcfa_review(${id}, 'reject');">Reject</a>
            </div></div>` : '';
        return `<tr>
            <td>${i + 1}</td>
            <td><span class="pcfa-num">${pcf_esc(r.adjustment_no)}</span><div class="pcfa-sub">${pcf_esc(when)}</div></td>
            <td><span class="pcfa-num">${pcf_esc(r.pcf_number)}</span><div class="pcfa-sub">${pcf_esc(r.officer_name)}</div></td>
            <td>${r.adjustment_type === 'INCREASE' ? 'Increase' : 'Decrease'} ${pcf_money(r.amount)}<div class="pcfa-sub">${pcf_money(r.current_amount)} → ${pcf_money(r.new_amount)}</div></td>
            <td>${pcf_esc(r.reason)}</td>
            <td>${docs}</td>
            <td><span class="nha-bdg" style="background:${c}1A;color:${c};border:1px solid ${c}40;">${pcf_esc(s.charAt(0) + s.slice(1).toLowerCase())}</span>
                ${r.settlement_status ? `<div class="pcfa-sub">${pcf_esc(due[r.settlement_status] || r.settlement_status)}</div>` : ''}
                ${r.review_remarks ? `<div class="pcfa-sub">${pcf_esc(r.review_remarks)}</div>` : ''}</td>
            <td>${menu}</td>
        </tr>`;
    }).join('');
}

async function pcfa_review(id, action) {
    let remarks = '';
    if (action === 'approve') {
        if (!await pcf_confirm('Approve this adjustment?', 'The fund\'s authorized amount will change to the requested amount.', 'Approve')) return;
    } else {
        remarks = await pcf_askRemarks('Reject this adjustment request?', 'Reason (required)', 'Reject', 'Say why the adjustment is rejected.');
        if (remarks === null) return;
    }
    try {
        const json = await pcf_api(`/petty-cash-funds/adjustment-review/${encodeURIComponent(id)}`, {
            method : 'PATCH',
            headers: { 'Content-Type': 'application/json' },
            body   : JSON.stringify({ action, remarks }),
        });
        pcf_toast(json.message || 'Adjustment request reviewed.', 'success');
        await pcfa_loadTab();
        pcf_load();
    } catch (e) {
        pcf_toast(e.message, 'error');
    }
}

/* ── Authority documents — same two-step upload as the Establish modal (POST /upload/file as each file is picked, then the batch to
   POST /upload/multi-upload, whose multiple_node_id the request carries). ───────────────── */
function pcfa_addDocRow() {
    const row = document.createElement('div');
    row.className = 'pcf-doc-row';
    row.innerHTML = `
        <div class="pcf-group">
            <label class="pcf-label">Document Name</label>
            <input type="text" class="pcf-input pcf-doc-name" maxlength="255" placeholder="e.g. Memorandum">
        </div>
        <div class="pcf-group">
            <label class="pcf-label">File</label>
            <input type="file" class="pcf-input pcf-doc-file">
            <p class="pcf-doc-status"></p>
        </div>
        <button type="button" class="pcf-doc-remove" title="Remove">&times;</button>`;
    const fileEl = row.querySelector('.pcf-doc-file'), nameEl = row.querySelector('.pcf-doc-name'), statusEl = row.querySelector('.pcf-doc-status');
    row.querySelector('.pcf-doc-remove').addEventListener('click', () => row.remove());
    fileEl.addEventListener('change', async () => {
        const f = fileEl.files?.[0];
        row.dataset.link = '';
        if (!f) { statusEl.textContent = ''; return; }
        if (f.size > 25 * 1024 * 1024) {
            statusEl.textContent = 'That file is over the 25 MB limit.';
            statusEl.className = 'pcf-doc-status bad';
            fileEl.value = '';
            return;
        }
        if (!nameEl.value.trim()) nameEl.value = f.name.replace(/\.[^.]+$/, '');
        statusEl.textContent = 'Uploading…';
        statusEl.className = 'pcf-doc-status';
        fileEl.disabled = true;
        try {
            const fd = new FormData();
            fd.append('file', f);
            const json = await pcf_api('/upload/file', { method: 'POST', body: fd });
            row.dataset.link = json.link || '';
            statusEl.textContent = 'Uploaded: ' + f.name;
            statusEl.className = 'pcf-doc-status ok';
        } catch (e) {
            statusEl.textContent = /not configured|not available/i.test(e.message || '')
                ? 'File storage is not set up on this server (DO_SPACES_* in .env).'
                : (e.message || 'Upload failed.');
            statusEl.className = 'pcf-doc-status bad';
            fileEl.value = '';
        } finally {
            fileEl.disabled = false;
        }
    });
    $pcf('pcfa-docs').appendChild(row);
}

function pcfa_collectDocs() {
    return Array.from($pcf('pcfa-docs').querySelectorAll('.pcf-doc-row'))
        .map(row => ({ document_name: row.querySelector('.pcf-doc-name').value.trim(), link: row.dataset.link || '' }))
        .filter(d => d.link);
}

/* Step 2 — file the request. The authority batch is uploaded first (the request needs its id), after the checks that would refuse it. */
async function pcfa_submit(ev) {
    ev.preventDefault();
    pcfa_showErr('');
    const fundId = $pcf('pcfa-fund').value;
    const reason = $pcf('pcfa-reason').value.trim();
    const type = $pcf('pcfa-type').value;
    const newAmount = parseFloat($pcf('pcfa-amount').value);
    const docs = pcfa_collectDocs();
    const f = pcfa_funds.find(x => String(x.petty_cash_fund_id) === fundId);
    if (!fundId) { pcfa_showErr('Select the petty cash fund to adjust.'); return; }
    if (!type) { pcfa_showErr('Choose whether the fund is increased or decreased.'); return; }
    if (isNaN(newAmount) || newAmount < 0) { pcfa_showErr('Enter the new authorized amount.'); return; }
    const cur = Number(f?.authorized_amount) || 0;
    if (type === 'INCREASE' && newAmount <= cur) { pcfa_showErr('An increase must raise the amount above ' + pcf_money(cur) + '.'); return; }
    if (type === 'DECREASE' && newAmount >= cur) { pcfa_showErr('A decrease must lower the amount below ' + pcf_money(cur) + '.'); return; }
    if (!reason) { pcfa_showErr('Indicate the reason for the adjustment.'); return; }
    if (!docs.length) { pcfa_showErr('Attach the supporting documents for the adjustment.'); return; }
    if (!await pcf_confirm('File this adjustment request?', '', 'File request')) return;

    $pcf('pcfa-save').disabled = true;
    window.PagePreloader?.show();
    try {
        const up = await pcf_api('/upload/multi-upload', {
            method : 'POST',
            headers: { 'Content-Type': 'application/json' },
            body   : JSON.stringify({ file_data: docs }),
        });
        if (!up.multiple_node_id) throw new Error('The supporting documents could not be attached.');
        const json = await pcf_api(`/petty-cash-funds/adjustment-request/${encodeURIComponent(fundId)}`, {
            method : 'POST',
            headers: { 'Content-Type': 'application/json' },
            body   : JSON.stringify({ adjustment_type: type, new_amount: newAmount, reason, multiple_node_id: up.multiple_node_id }),
        });
        pcf_toast(json.message || 'Adjustment request filed.', 'success');
        $pcf('pcfa-reason').value = '';
        $pcf('pcfa-type').value = '';
        $pcf('pcfa-amount').value = '';
        $pcf('pcfa-diff').textContent = '';
        $pcf('pcfa-docs').innerHTML = '';
        pcfa_close();
        await pcfa_loadTab();
        pcf_load();
    } catch (e) {
        pcfa_showErr(e.message);
    } finally {
        $pcf('pcfa-save').disabled = false;
        window.PagePreloader?.hide();
    }
}

/* Called from pcf-page.php's pcf_bindEvents() — $pcf is only defined by the page's own script, which comes after this include. */
function pcfa_bindEvents() {
    $pcf('pcfa-close').addEventListener('click', pcfa_close);
    $pcf('pcfa-cancel').addEventListener('click', pcfa_close);
    $pcf('pcfa-fund').addEventListener('change', pcfa_fundPicked);
    $pcf('pcfa-amount').addEventListener('input', pcfa_diff);
    $pcf('pcfa-doc-add').addEventListener('click', pcfa_addDocRow);
    $pcf('pcfa-form').addEventListener('submit', pcfa_submit);
    $pcf('pcf-adjust-btn').addEventListener('click', pcfa_open);
    $pcf('pcfa-filter-status').addEventListener('change', pcfa_renderTab);
    $pcf('pcfa-filter-search').addEventListener('input', pcfa_renderTab);
}
</script>
