<?php
/**
 * pcf-closure-form.php
 *
 * Fund Closure of the Petty Cash Fund registry (PCF Management): the request modal (header button "New Closure Request", on the
 * Fund Closures tab) and the tab's list. The tab's markup is in pcf-page.php; its list + review code is here.
 *
 *   1. Select an existing PCF            the picker lists only Active / Acknowledged funds
 *   2. Fund closure request              the reason + the authority document. Filing it moves the fund to "For Closure", which stops
 *                                        new PCVs and ordinary cash releases (PettyCashVoucherService::create() only accepts an
 *                                        Acknowledged fund).
 *   3. Review and approve                the Fund Closures tab: Approve -> the fund is Closed; Reject (remarks) -> the
 *                                        fund goes back to the status it had.
 *
 * API: app/routes/petty_cash_fund.php (/petty-cash-funds/closures, /closure-request/{id}, /closure-review/{id}) ->
 * PettyCashFundService -> fims.petty_cash_fund_closures ("01 - table/66"; the For Closure status is "04 - seed_data/51").
 *
 * Shares the page's pcf_ helpers (pcf_api / pcf_esc / pcf_toast / pcf_money / pcf_load) and the .pcf-* form classes defined by
 * form/pcf-form.php, which the page includes first. Its own ids and functions are prefixed pcfc_.
 */
?>

<style>
#pcfc-overlay { display:none;position:fixed;inset:0;z-index:9100;padding:16px;
    background:rgba(15,32,69,.6);align-items:center;justify-content:center;backdrop-filter:blur(3px); }
#pcfc-overlay.open { display:flex; }
#pcfc-card { background:var(--afims-surface, #FFFFFF);border-radius:16px;max-height:90vh;width:100%;
    max-width:var(--modal-desktop, 70vw);display:flex;flex-direction:column;overflow:hidden;
    box-shadow:0 32px 80px rgba(0,0,0,.28);font-family:'IBM Plex Sans',sans-serif; }
#pcfc-hdr { display:flex;align-items:center;justify-content:space-between;padding:16px 22px;
    background:var(--afims-heading-fill, #000E3E);flex-shrink:0; }
#pcfc-close { border:none;background:color-mix(in srgb, var(--afims-surface, #FFFFFF) 12%, transparent);cursor:pointer;
    width:30px;height:30px;border-radius:8px;display:flex;align-items:center;justify-content:center;
    color:var(--afims-text-disabled, #A9AAB8);font-size:18px;line-height:1; }
#pcfc-close:hover { background:color-mix(in srgb, var(--afims-surface, #FFFFFF) 22%, transparent);color:var(--afims-pure-white, #FFFFFF); }
#pcfc-err { display:none;margin:18px 22px -4px;background:var(--afims-danger-soft, #FAE1E3);border:1px solid var(--afims-danger-soft, #FAE1E3);
    border-radius:8px;padding:10px 14px;font-size:12px;color:var(--afims-danger, #DC3545); }
#pcfc-form { display:flex;flex-direction:column;flex:1 1 auto;min-height:0;margin:0; }
#pcfc-body { flex:1 1 auto;min-height:0;overflow-y:auto;overscroll-behavior:contain;padding:22px; }
#pcfc-info { display:none;margin-top:10px;padding:10px 14px;border-radius:8px;background:var(--afims-surface-subtle, #F4F7FA);
    border:1px solid var(--afims-border, #E4ECF2);font-size:12px;color:var(--afims-text, #1A1B21); }
#pcfc-info.show { display:block; }
.pcfc-num { font-family:'IBM Plex Mono',monospace;font-size:11px;white-space:nowrap; }
.pcfc-sub { font-size:11px;color:var(--afims-text-muted, #62657E);margin-top:2px; }
.pcfc-empty { padding:16px;text-align:center;font-size:12px;color:var(--afims-text-muted, #62657E); }
#pcfc-footer { display:flex;align-items:center;justify-content:flex-end;gap:8px;padding:14px 22px;
    border-top:1px solid var(--afims-border, #E4ECF2);flex-shrink:0; }
</style>

<div id="pcfc-overlay">
    <div id="pcfc-card" class="u-modal-xl">
        <div id="pcfc-hdr">
            <div>
                <p class="pcf-hdr-tag">PCF Management</p>
                <p class="pcf-hdr-title">New Closure Request</p>
            </div>
            <button type="button" id="pcfc-close" aria-label="Close">&times;</button>
        </div>
        <div id="pcfc-err"></div>
        <form id="pcfc-form" autocomplete="off" novalidate>
            <div id="pcfc-body">
                <p class="pcf-section">Closure Request</p>
                <div class="pcf-grid full">
                    <div class="pcf-group">
                        <label class="pcf-label" for="pcfc-fund">Petty Cash Fund<span class="req">*</span></label>
                        <select id="pcfc-fund" class="pcf-select"><option value="">Select an existing fund…</option></select>
                        <div id="pcfc-info"></div>
                    </div>
                    <div class="pcf-group">
                        <label class="pcf-label" for="pcfc-reason">Reason for Closure<span class="req">*</span></label>
                        <textarea id="pcfc-reason" class="pcf-textarea" maxlength="2000" placeholder="Why this fund is being closed"></textarea>
                    </div>
                </div>

                <p class="pcf-section">Authority <span style="text-transform:none;letter-spacing:0;font-weight:400;">(required)</span></p>
                <div id="pcfc-docs"></div>
                <button type="button" class="pcf-btn pcf-btn-ghost" id="pcfc-doc-add" style="margin-top:4px;">+ Add Document</button>
                <p class="pcf-hint" style="margin-top:8px;">Attach the document that authorizes the closure (e.g. office order / memorandum). Each file is uploaded as it is chosen.</p>
                <p class="pcf-hint" style="margin-top:8px;">Once filed, the fund becomes <b>For Closure</b>: no new petty cash vouchers can be recorded against it until the request is reviewed.</p>
            </div>
            <div id="pcfc-footer">
                <button type="button" class="pcf-btn pcf-btn-ghost" id="pcfc-cancel">Close</button>
                <button type="submit" class="pcf-btn pcf-btn-navy" id="pcfc-save">Submit Closure Request</button>
            </div>
        </form>
    </div>
</div>

<script>
/* ══════════════════════════════════════════════════════════════
   FUND CLOSURE MODAL   prefix: pcfc_
═══════════════════════════════════════════════════════════════ */
let pcfc_funds = [];   // the funds the picker offers (Active / Acknowledged), keyed by id when one is picked

function pcfc_showErr(msg) {
    const el = $pcf('pcfc-err');
    el.textContent = msg || '';
    el.style.display = msg ? 'block' : 'none';
}

async function pcfc_open() {
    pcfc_showErr('');
    $pcf('pcfc-reason').value = '';
    $pcf('pcfc-docs').innerHTML = '';
    $pcf('pcfc-info').className = '';
    $pcf('pcfc-overlay').classList.add('open');
    await pcfc_loadFunds();
}

function pcfc_close() {
    $pcf('pcfc-overlay').classList.remove('open');
    pcfc_showErr('');
}

/* Step 1 — only a fund that can still be closed is offered. */
async function pcfc_loadFunds() {
    try {
        const json = await pcf_api('/petty-cash-funds/all');
        pcfc_funds = (json.data ?? []).filter(f => ['ACTIVE', 'ACKNOWLEDGED'].includes(String(f.status_code || '').toUpperCase()));
        $pcf('pcfc-fund').innerHTML = '<option value="">Select an existing fund…</option>' + pcfc_funds.map(f =>
            `<option value="${Number(f.petty_cash_fund_id)}">${pcf_esc(f.pcf_number)} — ${pcf_esc(f.officer_name)}</option>`).join('');
        pcfc_fundPicked();
    } catch (e) {
        pcfc_showErr(e.message);
    }
}

function pcfc_fundPicked() {
    const f = pcfc_funds.find(x => String(x.petty_cash_fund_id) === $pcf('pcfc-fund').value);
    const box = $pcf('pcfc-info');
    if (!f) { box.className = ''; box.innerHTML = ''; return; }
    box.className = 'show';
    box.innerHTML = `Custodian: <b>${pcf_esc(f.officer_name)}</b> &nbsp;·&nbsp; Authorized: <b>${pcf_money(f.authorized_amount)}</b> &nbsp;·&nbsp; Status: <b>${pcf_esc(f.status_name || '')}</b>`;
}

/* Step 3 — the Fund Closures TAB: every request, filtered on the tab's Status / Search; Approve / Reject sit in the row's Actions menu. */
let pcfc_rows = [];

async function pcfc_loadTab() {
    const body = $pcf('pcfc-tbody');
    try {
        const json = await pcf_api('/petty-cash-funds/closures');
        pcfc_rows = json.data ?? [];
        pcfc_renderTab();
    } catch (e) {
        body.innerHTML = `<tr><td colspan="8" class="pcfc-empty">${pcf_esc(e.message)}</td></tr>`;
    }
}

function pcfc_renderTab() {
    const body = $pcf('pcfc-tbody');
    const st = $pcf('pcfc-filter-status').value;
    const q = $pcf('pcfc-filter-search').value.trim().toLowerCase();
    const rows = pcfc_rows.filter(r => (!st || String(r.status).toUpperCase() === st)
        && (!q || [r.closure_no, r.pcf_number, r.officer_name, r.reason].some(v => String(v || '').toLowerCase().includes(q))));
    $pcf('pcfc-count').textContent = rows.length;
    if (!rows.length) { body.innerHTML = '<tr><td colspan="8" class="pcfc-empty">No closure requests.</td></tr>'; return; }
    const colors = { PENDING: '#D97706', APPROVED: '#16A34A', REJECTED: '#DC2626' };
    body.innerHTML = rows.map((r, i) => {
        const s = String(r.status || '').toUpperCase();
        const c = colors[s] || '#64748B';
        const docs = (r.file_attachments || []).filter(a => !a.deleted_at && a.file_meta && !a.file_meta.deleted_at)
            .map(a => a.file_meta.link
                ? `<a href="${pcf_esc(a.file_meta.link)}" target="_blank" rel="noopener">${pcf_esc(a.file_meta.document_name || 'Document')}</a>`
                : pcf_esc(a.file_meta.document_name || 'Document')).join('<br>') || '—';
        const when = r.requested_at ? String(r.requested_at).slice(0, 10) : '';
        const id = Number(r.closure_id);
        const menu = s === 'PENDING' ? `<div class="nha-tools-menu">
            <button type="button" class="nha-menu-trigger" onclick="pcf_toggleMenu(this)">
                <svg fill="currentColor" viewBox="0 0 24 24"><circle cx="12" cy="5" r="2"/><circle cx="12" cy="12" r="2"/><circle cx="12" cy="19" r="2"/></svg>
                Actions
            </button>
            <div class="pcf-dropdown">
                <a class="pcf-menu-item" href="javascript:void(0);" onclick="pcf_closeMenus();pcfc_review(${id}, 'approve');">Approve</a>
                <a class="pcf-menu-item danger" href="javascript:void(0);" onclick="pcf_closeMenus();pcfc_review(${id}, 'reject');">Reject</a>
            </div></div>` : '';
        return `<tr>
            <td>${i + 1}</td>
            <td><span class="pcfc-num">${pcf_esc(r.closure_no)}</span><div class="pcfc-sub">${pcf_esc(when)}</div></td>
            <td><span class="pcfc-num">${pcf_esc(r.pcf_number)}</span><div class="pcfc-sub">${pcf_esc(r.officer_name)}</div></td>
            <td>${pcf_esc(r.reason)}</td>
            <td>${docs}</td>
            <td><span class="nha-bdg" style="background:${c}1A;color:${c};border:1px solid ${c}40;">${pcf_esc(s.charAt(0) + s.slice(1).toLowerCase())}</span>
                ${r.review_remarks ? `<div class="pcfc-sub">${pcf_esc(r.review_remarks)}</div>` : ''}</td>
            <td>${menu}</td>
        </tr>`;
    }).join('');
}

async function pcfc_review(id, action) {
    let remarks = '';
    if (action === 'approve') {
        if (!await pcf_confirm('Approve this closure request?', 'The fund will be Closed.', 'Approve')) return;
    } else {
        remarks = await pcf_askRemarks('Reject this closure request?', 'Reason (required)', 'Reject', 'Say why the closure is rejected.');
        if (remarks === null) return;
    }
    try {
        const json = await pcf_api(`/petty-cash-funds/closure-review/${encodeURIComponent(id)}`, {
            method : 'PATCH',
            headers: { 'Content-Type': 'application/json' },
            body   : JSON.stringify({ action, remarks }),
        });
        pcf_toast(json.message || 'Closure request reviewed.', 'success');
        await pcfc_loadTab();
        pcf_load();
    } catch (e) {
        pcf_toast(e.message, 'error');
    }
}

/* ── Authority documents — same two-step upload as the Establish modal (POST /upload/file as each file is picked, then the batch to
   POST /upload/multi-upload, whose multiple_node_id the request carries). ───────────────── */
function pcfc_addDocRow() {
    const row = document.createElement('div');
    row.className = 'pcf-doc-row';
    row.innerHTML = `
        <div class="pcf-group">
            <label class="pcf-label">Document Name</label>
            <input type="text" class="pcf-input pcf-doc-name" maxlength="255" placeholder="e.g. Office Order">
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
    $pcf('pcfc-docs').appendChild(row);
}

function pcfc_collectDocs() {
    return Array.from($pcf('pcfc-docs').querySelectorAll('.pcf-doc-row'))
        .map(row => ({ document_name: row.querySelector('.pcf-doc-name').value.trim(), link: row.dataset.link || '' }))
        .filter(d => d.link);
}

/* Step 2 — file the request. The authority batch is uploaded first (the request needs its id), after the checks that would refuse it. */
async function pcfc_submit(ev) {
    ev.preventDefault();
    pcfc_showErr('');
    const fundId = $pcf('pcfc-fund').value;
    const reason = $pcf('pcfc-reason').value.trim();
    const docs = pcfc_collectDocs();
    if (!fundId) { pcfc_showErr('Select the petty cash fund to close.'); return; }
    if (!reason) { pcfc_showErr('Indicate the reason for closing the fund.'); return; }
    if (!docs.length) { pcfc_showErr('Attach the authority for the closure.'); return; }
    if (!await pcf_confirm('File this closure request?', 'The fund will become For Closure and no new vouchers can be recorded against it.', 'File request')) return;

    $pcf('pcfc-save').disabled = true;
    window.PagePreloader?.show();
    try {
        const up = await pcf_api('/upload/multi-upload', {
            method : 'POST',
            headers: { 'Content-Type': 'application/json' },
            body   : JSON.stringify({ file_data: docs }),
        });
        if (!up.multiple_node_id) throw new Error('The authority document could not be attached.');
        const json = await pcf_api(`/petty-cash-funds/closure-request/${encodeURIComponent(fundId)}`, {
            method : 'POST',
            headers: { 'Content-Type': 'application/json' },
            body   : JSON.stringify({ reason, multiple_node_id: up.multiple_node_id }),
        });
        pcf_toast(json.message || 'Closure request filed.', 'success');
        $pcf('pcfc-reason').value = '';
        $pcf('pcfc-docs').innerHTML = '';
        pcfc_close();
        await pcfc_loadTab();
        pcf_load();
    } catch (e) {
        pcfc_showErr(e.message);
    } finally {
        $pcf('pcfc-save').disabled = false;
        window.PagePreloader?.hide();
    }
}

/* Called from pcf-page.php's pcf_bindEvents() — $pcf is only defined by the page's own script, which comes after this include. */
function pcfc_bindEvents() {
    $pcf('pcfc-close').addEventListener('click', pcfc_close);
    $pcf('pcfc-cancel').addEventListener('click', pcfc_close);
    $pcf('pcfc-fund').addEventListener('change', pcfc_fundPicked);
    $pcf('pcfc-doc-add').addEventListener('click', pcfc_addDocRow);
    $pcf('pcfc-form').addEventListener('submit', pcfc_submit);
    $pcf('pcf-closure-btn').addEventListener('click', pcfc_open);
    $pcf('pcfc-filter-status').addEventListener('change', pcfc_renderTab);
    $pcf('pcfc-filter-search').addEventListener('input', pcfc_renderTab);
}
</script>
