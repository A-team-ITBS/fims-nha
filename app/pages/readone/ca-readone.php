<?php
/**
 * ca-readone.php
 *
 * Read-only "View" modal for one regional cash advance authority (fims.cash_advances).
 * JS namespace: cav_   HTML ID prefix: cav-
 *
 *   cav_open(id)   — fetches GET /cash-advances/read/{id} and lays it out in the same four parts the Add / Edit
 *                    form uses (General Information, Accountable Officer, Budget Reference, Cash Advance Release), then
 *                    Remarks and Supporting Documents.
 *
 * Nothing is editable here. The footer hands the record on to the page's own actions, by status: Edit / Submit for Approval
 * (Draft, Returned), Approve / Return (For Approval), Delete (Draft, Returned). Each closes this only once it actually happened.
 *
 * Included directly into ca-page.php, which defines what this uses: ca_api, ca_esc, ca_money, ca_date, ca_freqLabel,
 * ca_toast, ca_edit, ca_submit, ca_review, ca_delete. Styling is scoped under #cav-card.
 */
?>

<!-- ══════════════════════════════════════════════════════════
     REGIONAL CASH ADVANCE VIEW MODAL   JS namespace: cav_
══════════════════════════════════════════════════════════ -->
<style>
#cav-overlay { display:none;position:fixed;inset:0;z-index:9100;padding:16px;
    background:rgba(15,32,69,.6);align-items:center;justify-content:center;backdrop-filter:blur(3px); }
#cav-overlay.open { display:flex; }
#cav-card { background:var(--afims-surface, #FFFFFF);border-radius:16px;max-height:92vh;width:100%;
    max-width:var(--modal-desktop, 70vw);
    display:flex;flex-direction:column;overflow:hidden;box-shadow:0 32px 80px rgba(0,0,0,.28);
    font-family:'IBM Plex Sans',sans-serif;animation:cavIn .2s ease; }
@keyframes cavIn { from{opacity:0;transform:translateY(16px) scale(.98);} to{opacity:1;transform:none;} }

#cav-header { display:flex;align-items:center;justify-content:space-between;gap:10px;
    padding:16px 22px;background:var(--afims-heading-fill, #000E3E);flex-shrink:0; }
.cav-hdr-tag { font-size:10px;color:var(--afims-text-disabled, #A9AAB8);margin:0 0 2px;letter-spacing:.06em;text-transform:uppercase; }
.cav-hdr-title { font-size:14px;font-weight:700;color:var(--afims-pure-white, #FFFFFF);margin:0;white-space:nowrap;overflow:hidden;text-overflow:ellipsis; }
#cav-close { border:none;background:color-mix(in srgb, var(--afims-surface, #FFFFFF) 12%, transparent);cursor:pointer;
    width:30px;height:30px;border-radius:8px;display:flex;align-items:center;justify-content:center;flex-shrink:0;
    color:var(--afims-text-disabled, #A9AAB8);font-size:18px;line-height:1;transition:background .15s; }
#cav-close:hover { background:color-mix(in srgb, var(--afims-surface, #FFFFFF) 22%, transparent);color:var(--afims-pure-white, #FFFFFF); }

#cav-body { flex:1;min-height:0;overflow-y:auto;overscroll-behavior:contain;padding:22px; }
#cav-state { padding:28px 0;text-align:center;color:var(--afims-text-muted, #62657E);font-size:13px; }

.cav-section { font-size:11px;font-weight:700;color:var(--afims-text-muted, #62657E);text-transform:uppercase;
    letter-spacing:.06em;margin:0 0 12px;padding-bottom:6px;border-bottom:1px solid var(--afims-border, #E4ECF2); }
.cav-section:not(:first-child) { margin-top:22px; }
.cav-grid { display:grid;gap:14px;grid-template-columns:repeat(3, minmax(0,1fr)); }
.cav-grid.c2 { grid-template-columns:repeat(2, minmax(0,1fr)); }
.cav-grid.c4 { grid-template-columns:repeat(4, minmax(0,1fr)); }
.cav-field { min-width:0; }
.cav-label { font-size:10px;font-weight:700;color:var(--afims-text-muted, #62657E);text-transform:uppercase;letter-spacing:.05em;margin:0 0 3px; }
.cav-val { font-size:13px;color:var(--afims-text, #1A1B21);margin:0;word-break:break-word; }
.cav-val.empty { color:var(--afims-text-disabled, #A9AAB8); }
.cav-val.mono { font-family:'IBM Plex Mono',monospace; }
.cav-sub { font-size:11px;color:var(--afims-text-muted, #62657E);margin:2px 0 0; }
.cav-amt-box { border:1px solid color-mix(in srgb, var(--afims-heading-fill, #000E3E) 30%, var(--afims-border, #E4ECF2));
    border-radius:8px;padding:9px 12px;background:var(--afims-surface-subtle, #F4F7FA); }
.cav-amt-box .cav-val { font-size:16px;font-weight:700;font-family:'IBM Plex Mono',monospace;font-variant-numeric:tabular-nums; }
.cav-text { font-size:13px;color:var(--afims-text, #1A1B21);margin:0;white-space:pre-wrap;word-break:break-word;
    padding:10px 12px;border:1px solid var(--afims-border, #E4ECF2);border-radius:8px;background:var(--afims-surface-subtle, #F4F7FA); }
.cav-text.warn { background:var(--afims-warning-soft, #FEF3C7);border-color:#FCD34D;color:#92400E; }

.cav-doc-list { display:flex;flex-direction:column;border:1px solid var(--afims-border, #E4ECF2);border-radius:8px;overflow:hidden; }
.cav-doc-row { display:flex;align-items:center;gap:10px;padding:9px 12px;font-size:12.5px;border-bottom:1px solid var(--afims-border, #E4ECF2); }
.cav-doc-row:last-child { border-bottom:none; }
.cav-doc-name { flex:1;min-width:0;font-weight:600;overflow:hidden;text-overflow:ellipsis;white-space:nowrap; }
.cav-doc-open { font-size:11.5px;font-weight:600;color:var(--afims-heading-fill, #000E3E);text-decoration:none;white-space:nowrap;flex-shrink:0; }
.cav-doc-open:hover { text-decoration:underline; }
.cav-doc-none { font-size:12px;color:var(--afims-text-disabled, #A9AAB8);margin:0; }

#cav-footer { display:flex;align-items:center;justify-content:space-between;gap:8px;
    padding:14px 22px;background:var(--afims-surface-subtle, #F4F7FA);border-top:1px solid var(--afims-border, #E4ECF2);flex-shrink:0; }
#cav-footer .cav-btn { height:36px;padding:0 20px;border-radius:8px;border:1px solid var(--afims-border, #E4ECF2);
    font-size:13px;font-weight:600;font-family:'IBM Plex Sans',sans-serif;cursor:pointer;transition:background .15s; }
#cav-footer .cav-btn:disabled { opacity:.5;cursor:not-allowed; }
#cav-footer .cav-btn-ghost { background:var(--afims-surface, #FFFFFF);color:var(--afims-text, #1A1B21); }
#cav-footer .cav-btn-ghost:hover:not(:disabled) { background:var(--afims-surface-subtle, #F4F7FA); }
#cav-footer .cav-btn-navy { background:var(--afims-heading-fill, #000E3E);border-color:var(--afims-heading-fill, #000E3E);color:var(--afims-pure-white, #FFFFFF); }
#cav-footer .cav-btn-green { background:var(--afims-success, #11A752);border-color:var(--afims-success, #11A752);color:var(--afims-pure-white, #FFFFFF); }
#cav-footer .cav-btn-danger { background:var(--afims-surface, #FFFFFF);border-color:var(--afims-danger, #DC3545);color:var(--afims-danger, #DC3545); }
#cav-footer .cav-btn-danger:hover:not(:disabled) { background:var(--afims-danger-soft, #FAE1E3); }
#cav-footer .cav-btn:hover:not(:disabled) { opacity:.92; }
@media (max-width:720px) { .cav-grid, .cav-grid.c2, .cav-grid.c4 { grid-template-columns:minmax(0,1fr); } }
</style>

<div id="cav-overlay">
    <div class="u-modal-lg" id="cav-card">
        <div id="cav-header">
            <div style="min-width:0;">
                <p class="cav-hdr-tag">Regional Cash Advance</p>
                <p class="cav-hdr-title" id="cav-title">Regional Cash Advance</p>
            </div>
            <button type="button" id="cav-close">&times;</button>
        </div>

        <div id="cav-body">
            <div id="cav-state">Loading…</div>
            <div id="cav-content" style="display:none;"></div>
        </div>

        <div id="cav-footer">
            <div><button type="button" class="cav-btn cav-btn-danger" id="cav-btn-delete" style="display:none;">Delete</button></div>
            <div style="display:flex;gap:8px;flex-wrap:wrap;justify-content:flex-end;">
                <button type="button" class="cav-btn cav-btn-ghost" id="cav-btn-close">Close</button>
                <button type="button" class="cav-btn cav-btn-ghost" id="cav-btn-return" style="display:none;">Return for Revision</button>
                <button type="button" class="cav-btn cav-btn-green" id="cav-btn-approve" style="display:none;">Approve</button>
                <button type="button" class="cav-btn cav-btn-navy" id="cav-btn-edit" style="display:none;">Edit</button>
                <button type="button" class="cav-btn cav-btn-green" id="cav-btn-submit" style="display:none;">Submit for Approval</button>
            </div>
        </div>
    </div>
</div>

<script>
/* ══════════════════════════════════════════════════════════════
   REGIONAL CASH ADVANCE VIEW MODAL   prefix: cav_
   Included by ca-page.php, which owns ca_api / ca_esc / ca_money / ca_date / ca_freqLabel / ca_toast
   and the ca_edit / ca_submit / ca_review / ca_delete handoffs.
═══════════════════════════════════════════════════════════════ */

const $cav = id => document.getElementById(id);
let cav_currentId = null;

(function () {
    const bind = () => {
        $cav('cav-close')?.addEventListener('click', cav_close);
        $cav('cav-btn-close')?.addEventListener('click', cav_close);
        $cav('cav-btn-edit')?.addEventListener('click', () => { const id = cav_currentId; cav_close(); if (id) ca_edit(id); });
        // Each of these asks for its own confirmation; stay open if it is declined or fails.
        $cav('cav-btn-submit')?.addEventListener('click', async () => { if (cav_currentId && await ca_submit(cav_currentId)) cav_close(); });
        $cav('cav-btn-approve')?.addEventListener('click', async () => { if (cav_currentId && await ca_review(cav_currentId, 'approve')) cav_close(); });
        $cav('cav-btn-return')?.addEventListener('click', async () => { if (cav_currentId && await ca_review(cav_currentId, 'return')) cav_close(); });
        $cav('cav-btn-delete')?.addEventListener('click', async () => { if (cav_currentId && await ca_delete(cav_currentId)) cav_close(); });
        $cav('cav-overlay')?.addEventListener('mousedown', ev => { if (ev.target === $cav('cav-overlay')) cav_close(); });
        document.addEventListener('keydown', ev => {
            if (ev.key === 'Escape' && $cav('cav-overlay')?.classList.contains('open')) cav_close();
        });
    };
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', bind);
    else bind();
})();

function cav_close() {
    $cav('cav-overlay').classList.remove('open');
    cav_currentId = null;
}

async function cav_open(id) {
    cav_currentId = null;
    $cav('cav-title').textContent = 'Regional Cash Advance';
    $cav('cav-content').style.display = 'none';
    $cav('cav-content').innerHTML = '';
    $cav('cav-state').style.display = '';
    $cav('cav-state').textContent = 'Loading…';
    ['edit', 'submit', 'approve', 'return', 'delete'].forEach(b => { $cav('cav-btn-' + b).style.display = 'none'; });
    $cav('cav-overlay').classList.add('open');

    try {
        const json = await ca_api(`cash-advances/read/${encodeURIComponent(id)}`);
        if (!$cav('cav-overlay').classList.contains('open')) return;   // closed (or another opened) while loading
        const r = json.data ?? {};
        cav_render(r);
        cav_currentId = r.cash_advance_id ?? id;

        // The footer offers what the record's status allows — the same split the list's Actions menu uses.
        const editable = ca_isEditable(r), forApproval = ca_isForApproval(r);
        $cav('cav-btn-edit').style.display = editable ? '' : 'none';
        $cav('cav-btn-submit').style.display = editable ? '' : 'none';
        $cav('cav-btn-delete').style.display = editable ? '' : 'none';
        $cav('cav-btn-approve').style.display = forApproval ? '' : 'none';
        $cav('cav-btn-return').style.display = forApproval ? '' : 'none';
    } catch (e) {
        $cav('cav-state').textContent = e.message;
        ca_toast(e.message, 'error');
    }
}

/* ── Formatting ────────────────────────────────────────────── */
// A field: label + value; a blank value shows a dim em dash rather than an empty gap.
function cav_field(label, value, opts = {}) {
    const blank = value === null || value === undefined || value === '';
    const cls = 'cav-val' + (blank ? ' empty' : '') + (opts.mono && !blank ? ' mono' : '');
    return `<div class="cav-field">
        <p class="cav-label">${ca_esc(label)}</p>
        <p class="${cls}">${blank ? '—' : ca_esc(value)}</p>
        ${opts.sub ? `<p class="cav-sub">${ca_esc(opts.sub)}</p>` : ''}
    </div>`;
}

// Only http(s) is made clickable — anything else in `link` is left as plain text.
function cav_safeUrl(u) {
    return /^https?:\/\//i.test(String(u || '').trim()) ? String(u).trim() : '';
}

/* file_attachments rows nest the file itself under file_meta (FileUploadServices::attachmentsFor) — a soft-deleted row is skipped. */
function cav_docsHtml(docs) {
    const live = (docs || []).filter(a => !a.deleted_at && a.file_meta && !a.file_meta.deleted_at);
    if (!live.length) return '<p class="cav-doc-none">No supporting documents attached.</p>';
    return `<div class="cav-doc-list">${live.map(a => {
        const m = a.file_meta;
        const url = cav_safeUrl(m.view_url) || cav_safeUrl(m.link);
        const name = m.document_name || m.link || 'Document';
        return `<div class="cav-doc-row">
            <span class="cav-doc-name" title="${ca_esc(name)}">${ca_esc(name)}</span>
            ${url ? `<a class="cav-doc-open" href="${ca_esc(url)}" target="_blank" rel="noopener">Open ↗</a>` : ''}
        </div>`;
    }).join('')}</div>`;
}

/* ── Render ────────────────────────────────────────────────── */
function cav_render(r) {
    $cav('cav-title').textContent = r.ca_number || 'Regional Cash Advance';

    const office = (r.rc_code || r.rc_name) ? `${r.rc_code || ''} — ${r.rc_name || ''}`.replace(/^ — | — $/, '') : '';
    const bank = r.bank_account_number
        ? `${r.bank_name ? r.bank_name + ' — ' : ''}${r.bank_account_number}` : '';
    const oo = cav_safeUrl(r.oo_file_url);

    $cav('cav-content').innerHTML = `
        ${r.status_code === 'RETURNED' && r.return_remarks ? `<p class="cav-text warn" style="margin-bottom:16px;">Returned for revision: ${ca_esc(r.return_remarks)}</p>` : ''}

        <p class="cav-section">1 · General Information</p>
        <div class="cav-grid">
            ${cav_field('Registration No.', r.ca_number, { mono: true })}
            <div class="cav-field"><p class="cav-label">Status</p><p class="cav-val">${ca_statusBadge(r)}</p></div>
            ${cav_field('Fiscal Year', r.fiscal_yr)}
            ${cav_field('Fund Source', r.fund_source_name)}
        </div>
        <div style="margin-top:14px;">
            <p class="cav-label">Purpose</p>
            ${r.purpose ? `<p class="cav-text">${ca_esc(r.purpose)}</p>` : '<p class="cav-val empty">—</p>'}
        </div>

        <p class="cav-section">2 · Accountable Officer</p>
        <div class="cav-grid">
            ${cav_field('Special Disbursing Officer', r.officer_name, { sub: r.position_title })}
            ${cav_field('Region / RC', office)}
            ${cav_field('Designation Order', r.designation_order_no, { mono: true })}
        </div>
        <div class="cav-grid" style="margin-top:14px;">
            ${cav_field('Fidelity Bond No.', r.fidelity_bond_no, { mono: true })}
            ${cav_field('Bond Expiration', ca_date(r.bond_expiration_date))}
            ${cav_field('Approved Accountability', Number(r.approved_accountability) > 0 ? ca_money(r.approved_accountability) : '')}
        </div>
        <div class="cav-grid" style="margin-top:14px;">
            ${cav_field('Bank Account', bank, { sub: r.bank_account_name })}
        </div>
        ${oo ? `<p class="cav-sub" style="margin-top:10px;"><a class="cav-doc-open" href="${ca_esc(oo)}" target="_blank" rel="noopener">Open office order from the Accountable Officer Registry ↗</a></p>` : ''}

        <p class="cav-section">3 · Budget Reference</p>
        <div class="cav-grid c2">
            <div class="cav-amt-box"><p class="cav-label">COB Approved Budget (FY ${ca_esc(r.fiscal_yr || '—')})</p><p class="cav-val">${ca_money(r.cob_approved_amount)}</p></div>
            ${cav_field('As of', ca_date(r.updated_at), { sub: 'Copied from the COB when the record was last saved' })}
        </div>

        <p class="cav-section">4 · Cash Advance Release</p>
        <div class="cav-grid">
            ${cav_field('Release Frequency', ca_freqLabel(r.release_frequency))}
            ${cav_field('Effectivity Date', ca_date(r.effectivity_date))}
            <div class="cav-amt-box"><p class="cav-label">Authorized Amount per Cycle</p><p class="cav-val">${ca_money(r.authorized_amount)}</p></div>
        </div>

        <p class="cav-section">Remarks</p>
        ${r.remarks ? `<p class="cav-text">${ca_esc(r.remarks)}</p>` : '<p class="cav-val empty">—</p>'}
        ${r.approval_remarks ? `<p class="cav-label" style="margin-top:12px;">Approval remarks</p><p class="cav-text">${ca_esc(r.approval_remarks)}</p>` : ''}

        <p class="cav-section">Supporting Documents</p>
        ${cav_docsHtml(r.file_attachments)}

        <p class="cav-section">History</p>
        <div class="cav-grid">
            ${cav_field('Registered', ca_date(r.created_at))}
            ${cav_field('Submitted for Approval', ca_date(r.submitted_at))}
            ${cav_field('Last Reviewed', ca_date(r.reviewed_at))}
        </div>
    `;

    $cav('cav-state').style.display = 'none';
    $cav('cav-content').style.display = '';
}
</script>
