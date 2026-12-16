<?php
/**
 * lv-form.php
 *
 * "New Liquidation Voucher" modal — included by app/pages/liquidation-voucher-page.php (same arrangement as voucher.php + voucher/form.php).
 * JS namespace: lvf_   HTML ID prefix: lvf-
 *
 *   lvf_open(ctx?)   ctx = { source_type: 'PCV', source_id: 12 } preselects the document (the PCV list's "Liquidate" button sends it that way).
 *
 * Pick the document being liquidated, then for each of its expense lines enter the ACTUAL amount paid and the OR / SI presented
 * (number + date). Summary: Amount Granted - Actual Amount Paid = Excess Cash for Return, or Additional Reimbursement Requested; with
 * excess cash, the amount returned, its date and the "received" confirmation. POST /liquidation-vouchers/add; on success it calls
 * window.lvf_onSaved(json) (the page reloads its list and opens the new voucher).
 *
 * Source types: only PCV for now (the table is global — a DV adapter is the next addition, see LiquidationVoucherService).
 * Depends on the including page for: LV_BASE, lv_api, lv_esc, lv_money, lv_toast.
 */
?>
<style>
#lvf-overlay .lvf-hdr { font-size:13px;font-weight:700;color:#fff;background:var(--afims-heading, #000E3E);margin:22px 0 12px;padding:10px 14px;border-radius:8px;text-transform:uppercase;letter-spacing:.02em; }
#lvf-overlay .lvf-hdr:first-child { margin-top:0; }
#lvf-overlay .lvf-note { margin:0 0 10px;font-size:12px;color:var(--afims-text-muted, #62657E); }
#lvf-overlay .lvf-card { background:var(--afims-surface, #fff);border:1px solid var(--afims-border, #E4ECF2);border-radius:12px;padding:14px 18px;margin-bottom:14px; }
#lvf-overlay .lvf-grid2 { display:grid;grid-template-columns:1fr 1fr;gap:12px; }
#lvf-overlay .lvf-lbl { display:block;font-size:11px;font-weight:700;text-transform:uppercase;letter-spacing:.04em;color:var(--afims-text-muted, #62657E);margin-bottom:5px; }
#lvf-overlay .lvf-inp { width:100%;padding:9px 10px;border:1.5px solid var(--afims-border, #E4ECF2);border-radius:8px;font-size:13px;background:var(--afims-surface, #fff);color:var(--afims-text, #1A1B21);box-sizing:border-box; }
#lvf-overlay .lvf-inp:focus { border-color:var(--afims-heading-fill, #000E3E);outline:none; }
#lvf-overlay .lvf-inp:disabled { background:var(--afims-surface-subtle, #F4F7FA); }
#lvf-overlay .lvf-num { text-align:right;font-family:'IBM Plex Mono',monospace; }
#lvf-overlay .lvf-tbl { width:100%;border-collapse:collapse;font-size:13px; }
#lvf-overlay .lvf-tbl th { padding:10px 6px;font-size:12px;font-weight:700;color:var(--afims-heading, #000E3E);background:var(--afims-surface-subtle, #F4F7FA);text-align:left; }
#lvf-overlay .lvf-tbl td { padding:8px 4px;border-bottom:1px solid var(--afims-border, #E4ECF2);vertical-align:middle; }
#lvf-overlay .lvf-sum { display:grid;gap:8px; }
#lvf-overlay .lvf-sum > div { display:flex;justify-content:space-between;align-items:center;font-size:13px; }
#lvf-overlay .lvf-sum b { font-family:'IBM Plex Mono',monospace; }
#lvf-overlay .lvf-sum-res { padding:10px 12px;border-radius:8px;background:var(--afims-primary-soft, #E3EBFB);font-weight:700;color:var(--afims-heading, #000E3E); }
#lvf-overlay .lvf-sum-res.add { background:var(--afims-warning-soft, #FFF4CC); }
#lvf-overlay .lvf-dz { display:flex;align-items:center;gap:12px;flex-wrap:wrap;border:1px dashed var(--afims-border, #E4ECF2);border-radius:10px;padding:10px 14px;font-size:13px; }
#lvf-overlay .lvf-dz.drag-over { border-color:var(--afims-primary, #0035A9);background:var(--afims-primary-soft, #E6EBF6); }
#lvf-overlay .lvf-dz-hint { font-size:11px;color:var(--afims-text-muted, #62657E);margin-left:auto; }
#lvf-overlay .lvf-link-row { display:flex;gap:8px;margin-top:10px;align-items:center; }
#lvf-overlay .lvf-link-row input { flex:1;font-size:13px;padding:8px 10px;border:1px solid var(--afims-border, #E4ECF2);border-radius:6px;box-sizing:border-box; }
#lvf-overlay .lvf-link-row input#lvf-att-link-name { flex:0 0 200px; }
#lvf-overlay .lvf-att-list { display:flex;flex-direction:column;gap:8px;margin-top:12px; }
#lvf-overlay .lvf-att-row { display:flex;align-items:center;gap:10px;padding:8px 12px;border:1px solid var(--afims-border, #E4ECF2);border-radius:8px; }
#lvf-overlay .lvf-att-name { flex:1;font-size:13px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap; }
#lvf-overlay .lvf-att-remove { background:none;border:none;cursor:pointer;color:var(--afims-danger, #DC3545);font-size:18px;line-height:1;padding:2px 6px;border-radius:5px; }
#lvf-overlay .lvf-chk { display:flex;align-items:center;gap:6px;font-size:13px;cursor:pointer; }
@media (max-width:760px) { #lvf-overlay .lvf-grid2 { grid-template-columns:1fr; } }
</style>

<div class="nha-overlay" id="lvf-overlay" role="dialog" aria-modal="true">
    <div class="nha-modal u-modal-lg">
        <div class="nha-modal-hdr">
            <div class="nha-modal-title">New Liquidation Voucher</div>
            <button type="button" class="nha-modal-close" onclick="lvf_close()">&times;</button>
        </div>
        <div class="nha-modal-body">
            <form id="lvf-form" onsubmit="lvf_save(event)">
                <p class="lvf-hdr">A. Document to Liquidate</p>
                <div class="lvf-card">
                    <div class="lvf-grid2">
                        <div>
                            <label class="lvf-lbl">Type</label>
                            <select class="lvf-inp" id="lvf-type" onchange="lvf_loadSources()">
                                <option value="PCV">Petty Cash Voucher (PCV)</option>
                            </select>
                        </div>
                        <div>
                            <label class="lvf-lbl">Document <span style="color:var(--afims-danger, #DC3545);">*</span></label>
                            <select class="lvf-inp" id="lvf-source" onchange="lvf_pick(this.value)"><option value="">Select…</option></select>
                        </div>
                    </div>
                    <p class="lvf-note" id="lvf-ctx" style="margin:10px 0 0;">Only Issued vouchers that haven't been liquidated are listed.</p>
                </div>

                <p class="lvf-hdr">B. Actual Expenses</p>
                <div class="lvf-card" style="padding:0;overflow:hidden;">
                    <div style="overflow-x:auto;">
                        <table class="lvf-tbl">
                            <thead><tr>
                                <th style="padding-left:12px;min-width:220px;">Account Code / Expense</th>
                                <th style="text-align:right;width:120px;">Amount Granted (₱)</th>
                                <th style="text-align:right;width:130px;">Actual Amount (₱)</th>
                                <th style="width:90px;">Document</th>
                                <th style="min-width:130px;">OR / SI No.</th>
                                <th style="width:140px;">Document Date</th>
                            </tr></thead>
                            <tbody id="lvf-lines"><tr><td colspan="6" style="padding:14px;text-align:center;color:var(--afims-text-muted, #62657E);">Pick a document above.</td></tr></tbody>
                        </table>
                    </div>
                </div>

                <p class="lvf-hdr">C. Liquidation Summary</p>
                <div class="lvf-card">
                    <div class="lvf-sum">
                        <div><span>Amount Granted</span><b id="lvf-sum-granted">₱0.00</b></div>
                        <div><span>Less: Actual Amount Paid</span><b id="lvf-sum-paid">₱0.00</b></div>
                        <div class="lvf-sum-res"><span id="lvf-sum-lbl">Excess Cash for Return</span><b id="lvf-sum-val">₱0.00</b></div>
                    </div>
                    <p class="lvf-note" id="lvf-sum-hint" style="margin:10px 0 0;"></p>

                    <div id="lvf-return-box" style="display:none;margin-top:14px;padding-top:14px;border-top:1px solid var(--afims-border, #E4ECF2);">
                        <p class="lvf-lbl" style="color:var(--afims-heading, #000E3E);">Return of Excess Cash</p>
                        <div class="lvf-grid2">
                            <div>
                                <label class="lvf-lbl">Amount Returned (₱)</label>
                                <input type="text" inputmode="decimal" class="lvf-inp lvf-num" id="lvf-returned" placeholder="0.00" oninput="lvf_liveMoney(this); this.dataset.touched='1'" onblur="lvf_fmtMoney(this)">
                            </div>
                            <div>
                                <label class="lvf-lbl">Date Returned</label>
                                <input type="date" class="lvf-inp" id="lvf-returned-date">
                            </div>
                        </div>
                        <label class="lvf-chk" style="margin-top:12px;"><input type="checkbox" id="lvf-return-received"> Confirmed — the returned amount was received</label>
                    </div>
                </div>

                <p class="lvf-hdr">D. Supporting Documents</p>
                <div class="lvf-card">
                    <div class="lvf-dz" id="lvf-dz" ondragover="event.preventDefault(); this.classList.add('drag-over');" ondragleave="this.classList.remove('drag-over');" ondrop="lvf_onAttDrop(event)">
                        <button type="button" class="nha-btn nha-btn-ghost" onclick="document.getElementById('lvf-att-input').click()">+ Attach files</button>
                        <span id="lvf-att-status">No files attached</span>
                        <span class="lvf-dz-hint">Max 25MB each &middot; PDF, DOC, XLS, JPG, PNG</span>
                    </div>
                    <input type="file" id="lvf-att-input" multiple hidden accept=".pdf,.doc,.docx,.xls,.xlsx,.jpg,.jpeg,.png" onchange="lvf_onAttChange(event)">
                    <div class="lvf-link-row">
                        <input type="text" id="lvf-att-link-name" placeholder="Document name">
                        <input type="text" id="lvf-att-link-url" placeholder="e.g. https://drive.google.com/…">
                        <button type="button" class="nha-btn nha-btn-ghost" onclick="lvf_addLinkAttachment()">+ Add Link</button>
                    </div>
                    <div class="lvf-att-list" id="lvf-att-list"></div>
                    <p class="lvf-note" style="margin:10px 0 0;">The receipts / invoices (OR / SI) that prove the expenses. Accounting checks them when the replenishment is reviewed.</p>
                </div>

                <p class="lvf-hdr">E. Liquidated By</p>
                <div class="lvf-card">
                    <div class="lvf-grid2">
                        <div><label class="lvf-lbl">Name</label><input type="text" class="lvf-inp" id="lvf-by-name" placeholder="Name"></div>
                        <div><label class="lvf-lbl">Position</label><input type="text" class="lvf-inp" id="lvf-by-pos" placeholder="Position / Designation"></div>
                    </div>
                </div>
            </form>
        </div>
        <div class="nha-modal-foot">
            <button type="button" class="nha-btn nha-btn-ghost" onclick="lvf_close()">Cancel</button>
            <button type="button" class="nha-btn nha-btn-primary" id="lvf-save-btn" onclick="document.getElementById('lvf-form').requestSubmit()">Save Liquidation</button>
        </div>
    </div>
</div>

<script>
let lvf_sources = [];
let lvf_granted = 0;
let lvf_saving = false;
let lvf_attachments = [];   // { document_name, link, size, uploading } — the supporting documents staged for this liquidation
const $lvf = id => document.getElementById(id);

function lvf_parse(v) { return parseFloat(String(v || '').replace(/,/g, '')) || 0; }
function lvf_r2(n) { return Math.round((n + Number.EPSILON) * 100) / 100; }
function lvf_liveMoney(el) {
    const before = el.value, fromEnd = before.length - el.selectionStart;
    let d = before.replace(/[^\d.]/g, ''); const i = d.indexOf('.');
    if (i !== -1) d = d.slice(0, i + 1) + d.slice(i + 1).replace(/\./g, '');
    const [ip, dp] = d.split('.');
    el.value = (ip || '').replace(/\B(?=(\d{3})+(?!\d))/g, ',') + (dp !== undefined ? '.' + dp : (d.endsWith('.') ? '.' : ''));
    const pos = Math.max(0, el.value.length - fromEnd); el.setSelectionRange(pos, pos);
}
function lvf_fmtMoney(el) {
    const v = parseFloat(String(el.value || '').replace(/,/g, ''));
    if (!isNaN(v)) el.value = v.toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
}

async function lvf_open(ctx = {}) {
    lvf_sources = []; lvf_granted = 0;
    lvf_attachments = []; lvf_renderAttachments();
    $lvf('lvf-type').value = ctx.source_type || 'PCV';
    $lvf('lvf-lines').innerHTML = '<tr><td colspan="6" style="padding:14px;text-align:center;color:var(--afims-text-muted, #62657E);">Pick a document above.</td></tr>';
    const ret = $lvf('lvf-returned'); ret.value = ''; ret.dataset.touched = '';
    $lvf('lvf-returned-date').value = ''; $lvf('lvf-return-received').checked = false;
    $lvf('lvf-by-name').value = ''; $lvf('lvf-by-pos').value = '';
    $lvf('lvf-ctx').textContent = "Only Issued vouchers that haven't been liquidated are listed.";
    lvf_compute();
    document.getElementById('lvf-overlay').classList.add('open'); document.body.style.overflow = 'hidden';
    await lvf_loadSources(ctx.source_id);
}
function lvf_close() {
    document.getElementById('lvf-overlay').classList.remove('open'); document.body.style.overflow = '';
}

async function lvf_loadSources(preselect) {
    const sel = $lvf('lvf-source');
    sel.innerHTML = '<option value="">Loading…</option>';
    try {
        lvf_sources = (await lv_api('/liquidation-vouchers/sources?type=' + encodeURIComponent($lvf('lvf-type').value))).data || [];
    } catch (e) { lvf_sources = []; lv_toast(e.message, 'error'); }
    sel.innerHTML = '<option value="">' + (lvf_sources.length ? 'Select…' : 'Nothing to liquidate') + '</option>'
        + lvf_sources.map(s => `<option value="${s.source_id}">${lv_esc(s.source_no)} — ${lv_esc(s.payee_name || '')} — ${lv_money(s.amount_granted)}</option>`).join('');
    if (preselect && lvf_sources.some(s => String(s.source_id) === String(preselect))) { sel.value = String(preselect); lvf_pick(sel.value); }
    else if (preselect) lv_toast('That voucher is not available to liquidate (already liquidated, or not Issued).', 'warning');
}

function lvf_pick(id) {
    const s = lvf_sources.find(x => String(x.source_id) === String(id));
    const body = $lvf('lvf-lines');
    if (!s) { lvf_granted = 0; body.innerHTML = '<tr><td colspan="6" style="padding:14px;text-align:center;color:var(--afims-text-muted, #62657E);">Pick a document above.</td></tr>'; lvf_compute(); return; }
    lvf_granted = Number(s.amount_granted) || 0;
    $lvf('lvf-ctx').textContent = `${s.source_no} · Fund ${s.fund_no || '—'} · Custodian ${s.payee_name || '—'}`;
    $lvf('lvf-by-name').value = s.payee_name || '';
    // Each line's granted share of the voucher's NET amount (what was actually handed over, after taxes / deductions), so the lines add up to
    // Amount Granted. Pro-rata by the line's gross; the last line takes the rounding remainder.
    const parts = s.particulars || [];
    const gross = parts.reduce((t, p) => t + (Number(p.expense_amount) || 0), 0);
    let left = lvf_granted;
    const shares = parts.map((p, i) => {
        const v = i === parts.length - 1 ? left : (gross > 0 ? Math.round(lvf_granted * (Number(p.expense_amount) || 0) / gross * 100) / 100 : 0);
        left = Math.round((left - v) * 100) / 100;
        return v;
    });
    body.innerHTML = parts.map((p, i) => {
        const g = shares[i];
        return `<tr data-name="${lv_esc(p.expense_name)}" data-granted="${g}" data-acct-code="${lv_esc(p.account_code)}" data-acct-title="${lv_esc(p.account_title)}">
            <td style="padding-left:12px;">${p.account_code ? `<div style="font-weight:600;">${lv_esc(p.account_code)} — ${lv_esc(p.account_title)}</div>` : ''}<div${p.account_code ? ' style="font-size:12px;color:var(--afims-text-muted, #62657E);"' : ''}>${lv_esc(p.expense_name) || '—'}</div></td>
            <td style="text-align:right;font-family:'IBM Plex Mono',monospace;">${g.toLocaleString('en-PH', { minimumFractionDigits: 2 })}</td>
            <td><input type="text" inputmode="decimal" class="lvf-inp lvf-num lvf-actual" placeholder="0.00" oninput="lvf_liveMoney(this); lvf_compute()" onblur="lvf_fmtMoney(this)"></td>
            <td><select class="lvf-inp lvf-doctype"><option value="OR">OR</option><option value="SI">SI</option></select></td>
            <td><input type="text" class="lvf-inp lvf-docno" placeholder="Receipt / invoice no."></td>
            <td><input type="date" class="lvf-inp lvf-docdate"></td>
        </tr>`;
    }).join('') || '<tr><td colspan="6" style="padding:14px;text-align:center;">This voucher has no expense lines.</td></tr>';
    $lvf('lvf-returned').dataset.touched = '';
    lvf_compute();
}

/* ── Supporting documents — same convention as the DV form: each file uploads (POST /upload/file) as soon as it is picked, and the batch is
   registered (POST /upload/multi-upload) when the liquidation is saved; its multiple_node_id is what the liquidation stores. ───────── */
const LVF_ATT_MAX_BYTES = 26214400;   // 25MB — FileUploadServices' own limit
function lvf_onAttDrop(e) {
    e.preventDefault();
    $lvf('lvf-dz').classList.remove('drag-over');
    if (e.dataTransfer.files?.length) lvf_stageAttFiles(e.dataTransfer.files);
}
function lvf_onAttChange(e) {
    if (e.target.files?.length) lvf_stageAttFiles(e.target.files);
    e.target.value = '';
}
async function lvf_stageAttFiles(fileList) {
    for (const file of Array.from(fileList)) {
        if (file.size > LVF_ATT_MAX_BYTES) { lv_toast(`"${file.name}" is over the 25MB limit and was not added.`, 'error'); continue; }
        const row = { document_name: file.name.replace(/\.[^./]+$/, ''), link: null, size: file.size, uploading: true };
        lvf_attachments.push(row);
        lvf_renderAttachments();
        const form = new FormData();
        form.append('file', file);
        try {
            const json = await lv_api('/upload/file', { method: 'POST', body: form });
            row.link = json.link;
            row.uploading = false;
        } catch (e) {
            lvf_attachments = lvf_attachments.filter(r => r !== row);
            lv_toast(`Failed to upload "${file.name}": ${e.message}`, 'error');
        }
        lvf_renderAttachments();
    }
}
function lvf_removeAttachment(i) { lvf_attachments.splice(i, 1); lvf_renderAttachments(); }
function lvf_addLinkAttachment() {
    const nameEl = $lvf('lvf-att-link-name'), urlEl = $lvf('lvf-att-link-url');
    const name = nameEl.value.trim(), url = urlEl.value.trim();
    if (!name || !url) { lv_toast('Enter both a document name and a link.', 'error'); return; }
    if (!/^https?:\/\//i.test(url)) { lv_toast('Link must start with http:// or https://', 'error'); return; }
    lvf_attachments.push({ document_name: name, link: url, size: null });
    nameEl.value = ''; urlEl.value = '';
    lvf_renderAttachments();
}
function lvf_fmtSize(bytes) { return bytes >= 1048576 ? (bytes / 1048576).toFixed(1) + ' MB' : Math.ceil(bytes / 1024) + ' KB'; }
function lvf_renderAttachments() {
    $lvf('lvf-att-status').textContent = lvf_attachments.length ? `${lvf_attachments.length} file${lvf_attachments.length > 1 ? 's' : ''} attached` : 'No files attached';
    $lvf('lvf-att-list').innerHTML = lvf_attachments.map((a, i) => {
        const isLink = /^https?:\/\//i.test(a.link || '');
        const name = isLink ? `<a href="${lv_esc(a.link)}" target="_blank" rel="noopener noreferrer">${lv_esc(a.document_name)}</a>` : lv_esc(a.document_name);
        return `<div class="lvf-att-row"><span class="lvf-att-name" title="${lv_esc(a.document_name)}">${a.uploading ? '⏳ ' : ''}${name}${a.size ? ' <small>(' + lvf_fmtSize(a.size) + ')</small>' : ''}</span>
            <button type="button" class="lvf-att-remove" title="Remove" onclick="lvf_removeAttachment(${i})">&times;</button></div>`;
    }).join('');
}

function lvf_lines() {
    return [...document.querySelectorAll('#lvf-lines tr[data-name]')].map(tr => ({
        expense_name: tr.dataset.name, account_code: tr.dataset.acctCode || '', account_title: tr.dataset.acctTitle || '', granted: lvf_parse(tr.dataset.granted), actual: lvf_parse(tr.querySelector('.lvf-actual').value),
        doc_type: tr.querySelector('.lvf-doctype').value, doc_no: tr.querySelector('.lvf-docno').value.trim(), doc_date: tr.querySelector('.lvf-docdate').value || '',
    }));
}
function lvf_compute() {
    const paid = lvf_lines().reduce((s, l) => s + l.actual, 0);
    const diff = lvf_r2(lvf_granted - paid);
    $lvf('lvf-sum-granted').textContent = lv_money(lvf_granted);
    $lvf('lvf-sum-paid').textContent = lv_money(paid);
    const extra = diff < 0;
    document.querySelector('#lvf-overlay .lvf-sum-res').classList.toggle('add', extra);
    $lvf('lvf-sum-lbl').textContent = extra ? 'Additional Reimbursement Requested' : 'Excess Cash for Return';
    $lvf('lvf-sum-val').textContent = lv_money(Math.abs(diff));
    $lvf('lvf-sum-hint').textContent = paid <= 0 ? 'Enter the actual amount paid for each expense line.'
        : extra ? 'More was spent than the voucher granted — the difference is requested as an additional reimbursement.'
        : diff > 0 ? 'Cash was left over — return it, then record the amount and date below.' : 'Fully spent — nothing to return.';
    $lvf('lvf-return-box').style.display = diff > 0 && paid > 0 ? 'block' : 'none';
    const ret = $lvf('lvf-returned');
    if (diff > 0 && !ret.dataset.touched) ret.value = diff.toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    return { paid, diff };
}

async function lvf_save(ev) {
    ev.preventDefault();
    if (lvf_saving) return;
    const sourceId = $lvf('lvf-source').value;
    if (!sourceId) { lv_toast('Pick the document to liquidate.', 'error'); return; }
    const lines = lvf_lines();
    const { paid, diff } = lvf_compute();
    if (paid <= 0) { lv_toast('Enter the actual amount paid for at least one expense line.', 'error'); return; }
    if (lines.some(l => l.actual > 0 && (!l.doc_no || !l.doc_date))) { lv_toast('Every line with an actual amount needs its OR / SI number and document date.', 'error'); return; }
    const returned = diff > 0 ? lvf_parse($lvf('lvf-returned').value) : 0;
    const retDate = $lvf('lvf-returned-date').value;
    if (returned > diff + 0.001) { lv_toast('The amount returned cannot be more than the excess cash.', 'error'); return; }
    if (returned > 0 && !retDate) { lv_toast('Enter the date the excess cash was returned.', 'error'); return; }

    if (lvf_attachments.some(a => a.uploading)) { lv_toast('Wait for the files to finish uploading.', 'error'); return; }

    lvf_saving = true;
    try {
        // Register the staged documents as one batch first; the liquidation stores its multiple_node_id.
        let nodeId = null;
        const fileData = lvf_attachments.filter(a => a.link).map(a => ({ document_name: a.document_name, link: a.link }));
        if (fileData.length) {
            const up = await lv_api('/upload/multi-upload', { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ file_data: fileData }) });
            nodeId = up.multiple_node_id || null;
        }
        const json = await lv_api('/liquidation-vouchers/add', {
            method: 'POST', headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({
                source_type: $lvf('lvf-type').value, source_id: Number(sourceId), lines,
                amount_returned: returned > 0 ? returned : null, returned_date: returned > 0 ? retDate : null,
                return_received: returned > 0 && $lvf('lvf-return-received').checked,
                multiple_node_id: nodeId,
                liquidated_by_name: $lvf('lvf-by-name').value.trim(), liquidated_by_position: $lvf('lvf-by-pos').value.trim(),
            }),
        });
        lv_toast(json.message || 'Liquidation recorded.', 'success');
        lvf_close();
        window.lvf_onSaved?.(json);
    } catch (e) { lv_toast(e.message, 'error'); }
    finally { lvf_saving = false; }
}
</script>
