<?php
/**
 * pcf-readone.php
 *
 * Read-only "View" modal for one petty cash fund (fims.petty_cash_funds).
 * JS namespace: pcfv_   HTML ID prefix: pcfv-
 *
 *   pcfv_open(id)   — fetches GET /petty-cash-funds/read/{id} (the record with its officer, office,
 *                     fund source, GL account and supporting documents) and lays it out in the same
 *                     sections the Establish form uses: Accountable Officer, Fund Details, Purpose,
 *                     Supporting Documents.
 *
 * Nothing is editable here. The footer hands the record on instead: Edit closes this and opens
 * form/pcf-form.php on it (pcf_edit), Create RFA leaves for the RFA/LAA Memo Request page with its
 * form already open (pcf_createRfa), Delete calls pcf_delete (which asks for confirmation) and
 * closes this only once the record is actually gone.
 *
 * Included directly into pcf-page.php rather than registered as its own routed page, and depends on
 * what that page defines: PCF_BASE, pcf_api, pcf_esc, pcf_money, pcf_toast, pcf_edit, pcf_delete,
 * pcf_createRfa and pcf_load.
 *
 * Self-contained styling (scoped under #pcfv-card) so it renders correctly even if the page's own
 * stylesheet fails to load.
 */
?>

<!-- ══════════════════════════════════════════════════════════
     PETTY CASH FUND VIEW MODAL   JS namespace: pcfv_
══════════════════════════════════════════════════════════ -->
<style>
#pcfv-overlay { display:none;position:fixed;inset:0;z-index:9100;padding:16px;
    background:rgba(15,32,69,.6);align-items:center;justify-content:center;backdrop-filter:blur(3px); }
#pcfv-overlay.open { display:flex; }
/* Sized by the shared .u-modal-lg utility on the card, like every other modal in the app
   (_shared/css/nha-fims.css section 5); the max-width here is only the fallback for when that
   stylesheet does not load — its own rules are !important, so they win whenever it does. */
#pcfv-card { background:var(--afims-surface, #FFFFFF);border-radius:16px;max-height:92vh;width:100%;
    max-width:var(--modal-desktop, 70vw);
    display:flex;flex-direction:column;overflow:hidden;box-shadow:0 32px 80px rgba(0,0,0,.28);
    font-family:'IBM Plex Sans',sans-serif;animation:pcfvIn .2s ease; }
@keyframes pcfvIn { from{opacity:0;transform:translateY(16px) scale(.98);} to{opacity:1;transform:none;} }

#pcfv-header { display:flex;align-items:center;justify-content:space-between;gap:10px;
    padding:16px 22px;background:var(--afims-heading-fill, #000E3E);flex-shrink:0; }
#pcfv-header-info { display:flex;align-items:center;gap:10px;min-width:0; }
#pcfv-header-info svg { width:18px;height:18px;stroke:var(--afims-text-disabled, #A9AAB8);stroke-width:1.8;flex-shrink:0; }
.pcfv-hdr-tag { font-size:10px;color:var(--afims-text-disabled, #A9AAB8);margin:0 0 2px;letter-spacing:.06em;text-transform:uppercase; }
.pcfv-hdr-title { font-size:14px;font-weight:700;color:var(--afims-pure-white, #FFFFFF);margin:0;
    white-space:nowrap;overflow:hidden;text-overflow:ellipsis; }
#pcfv-close { border:none;background:color-mix(in srgb, var(--afims-surface, #FFFFFF) 12%, transparent);cursor:pointer;
    width:30px;height:30px;border-radius:8px;display:flex;align-items:center;justify-content:center;flex-shrink:0;
    color:var(--afims-text-disabled, #A9AAB8);font-size:18px;line-height:1;transition:background .15s; }
#pcfv-close:hover { background:color-mix(in srgb, var(--afims-surface, #FFFFFF) 22%, transparent);color:var(--afims-pure-white, #FFFFFF); }

#pcfv-body { flex:1;min-height:0;overflow-y:auto;overscroll-behavior:contain;padding:22px; }
#pcfv-state { padding:28px 0;text-align:center;color:var(--afims-text-muted, #62657E);font-size:13px; }

.pcfv-section { font-size:11px;font-weight:700;color:var(--afims-text-muted, #62657E);text-transform:uppercase;
    letter-spacing:.06em;margin:0 0 12px;padding-bottom:6px;border-bottom:1px solid var(--afims-border, #E4ECF2); }
.pcfv-section:not(:first-child) { margin-top:22px; }
.pcfv-grid { display:grid;gap:14px;grid-template-columns:repeat(3, minmax(0,1fr)); }
.pcfv-grid.c2 { grid-template-columns:repeat(2, minmax(0,1fr)); }
.pcfv-field { min-width:0; }
.pcfv-label { font-size:10px;font-weight:700;color:var(--afims-text-muted, #62657E);
    text-transform:uppercase;letter-spacing:.05em;margin:0 0 3px; }
.pcfv-val { font-size:13px;color:var(--afims-text, #1A1B21);margin:0;word-break:break-word; }
.pcfv-val.empty { color:var(--afims-text-disabled, #A9AAB8); }
.pcfv-val.mono { font-family:'IBM Plex Mono',monospace; }
.pcfv-sub { font-size:11px;color:var(--afims-text-muted, #62657E);margin:2px 0 0; }

/* The Authorized Amount gets its own emphasised box — it is the figure this record exists for. */
.pcfv-amt-box { border:1px solid color-mix(in srgb, var(--afims-heading-fill, #000E3E) 30%, var(--afims-border, #E4ECF2));
    border-radius:8px;padding:9px 12px;background:var(--afims-surface-subtle, #F4F7FA); }
.pcfv-amt-box .pcfv-val { font-size:16px;font-weight:700;font-family:'IBM Plex Mono',monospace;font-variant-numeric:tabular-nums; }

.pcfv-purpose { font-size:13px;color:var(--afims-text, #1A1B21);margin:0;white-space:pre-wrap;word-break:break-word;
    padding:10px 12px;border:1px solid var(--afims-border, #E4ECF2);border-radius:8px;background:var(--afims-surface-subtle, #F4F7FA); }

.pcfv-doc-list { display:flex;flex-direction:column;border:1px solid var(--afims-border, #E4ECF2);border-radius:8px;overflow:hidden; }
.pcfv-doc-row { display:flex;align-items:center;gap:10px;padding:9px 12px;font-size:12.5px;
    border-bottom:1px solid var(--afims-border, #E4ECF2); }
.pcfv-doc-row:last-child { border-bottom:none; }
.pcfv-doc-name { flex:1;min-width:0;font-weight:600;color:var(--afims-text, #1A1B21);overflow:hidden;text-overflow:ellipsis;white-space:nowrap; }
.pcfv-doc-open { font-size:11.5px;font-weight:600;color:var(--afims-heading-fill, #000E3E);text-decoration:none;white-space:nowrap;flex-shrink:0; }
.pcfv-doc-open:hover { text-decoration:underline; }
.pcfv-doc-none { font-size:12px;color:var(--afims-text-disabled, #A9AAB8);margin:0; }

#pcfv-footer { display:flex;align-items:center;justify-content:space-between;gap:8px;
    padding:14px 22px;background:var(--afims-surface-subtle, #F4F7FA);border-top:1px solid var(--afims-border, #E4ECF2);flex-shrink:0; }
#pcfv-footer .pcfv-btn { height:36px;padding:0 20px;border-radius:8px;border:1px solid var(--afims-border, #E4ECF2);
    font-size:13px;font-weight:600;font-family:'IBM Plex Sans',sans-serif;cursor:pointer;transition:background .15s; }
#pcfv-footer .pcfv-btn:disabled { opacity:.5;cursor:not-allowed; }
#pcfv-footer .pcfv-btn-ghost { background:var(--afims-surface, #FFFFFF);color:var(--afims-text, #1A1B21); }
#pcfv-footer .pcfv-btn-ghost:hover:not(:disabled) { background:var(--afims-surface-subtle, #F4F7FA); }
#pcfv-footer .pcfv-btn-navy { background:var(--afims-heading-fill, #000E3E);border-color:var(--afims-heading-fill, #000E3E);color:var(--afims-pure-white, #FFFFFF); }
#pcfv-footer .pcfv-btn-navy:hover:not(:disabled) { opacity:.92; }
#pcfv-footer .pcfv-btn-green { background:var(--afims-success, #11A752);border-color:var(--afims-success, #11A752);color:var(--afims-pure-white, #FFFFFF); }
#pcfv-footer .pcfv-btn-green:hover:not(:disabled) { opacity:.92; }
#pcfv-footer .pcfv-btn-danger { background:var(--afims-surface, #FFFFFF);border-color:var(--afims-danger, #DC3545);color:var(--afims-danger, #DC3545); }
#pcfv-footer .pcfv-btn-danger:hover:not(:disabled) { background:var(--afims-danger-soft, #FAE1E3); }

@media (max-width:720px) { .pcfv-grid, .pcfv-grid.c2 { grid-template-columns:minmax(0,1fr); } }
</style>

<div id="pcfv-overlay">
    <div class="u-modal-lg" id="pcfv-card">

        <div id="pcfv-header">
            <div id="pcfv-header-info">
                <svg fill="none" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.477 0 8.268 2.943 9.542 7-1.274 4.057-5.065 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/><path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/>
                </svg>
                <div style="min-width:0;">
                    <p class="pcfv-hdr-tag">Petty Cash Fund</p>
                    <p class="pcfv-hdr-title" id="pcfv-title">Petty Cash Fund</p>
                </div>
            </div>
            <button type="button" id="pcfv-close">&times;</button>
        </div>

        <div id="pcfv-body">
            <div id="pcfv-state">Loading…</div>
            <div id="pcfv-content" style="display:none;"></div>
        </div>

        <div id="pcfv-footer">
            <button type="button" class="pcfv-btn pcfv-btn-danger" id="pcfv-btn-delete" disabled>Delete</button>
            <div style="display:flex;gap:8px;">
                <button type="button" class="pcfv-btn pcfv-btn-ghost" id="pcfv-btn-close">Close</button>
                <button type="button" class="pcfv-btn pcfv-btn-green" id="pcfv-btn-rfa" disabled>Create RFA</button>
                <button type="button" class="pcfv-btn pcfv-btn-navy" id="pcfv-btn-edit" disabled>Edit</button>
            </div>
        </div>
    </div>
</div>

<script>
/* ══════════════════════════════════════════════════════════════
   PETTY CASH FUND VIEW MODAL   prefix: pcfv_
   Included by pcf-page.php, which owns pcf_api / pcf_esc / pcf_money /
   pcf_toast and the pcf_edit / pcf_createRfa / pcf_delete handoffs.
═══════════════════════════════════════════════════════════════ */

const $pcfv = id => document.getElementById(id);
let pcfv_currentId = null;
// The fund's Authorized Amount, kept for the "Create RFA" handoff — pcf_createRfa() pre-fills it as
// the new RFA's Requested Amount, so this button has to carry the same figure the row's own action does.
let pcfv_currentAmount = 0;
// The RFA this fund is already linked to (pcf.allocation_id), or 0 — decides whether the footer button
// opens that RFA or raises a new one for the fund.
let pcfv_currentAllocationId = 0;
// The custodian's name, for the same handoff: an RFA raised for a fund is made out to its accountable
// officer, so pcf_createRfa() carries it into the form's Payee.
let pcfv_currentOfficerName = '';

(function () {
    const bind = () => {
        $pcfv('pcfv-close')?.addEventListener('click', pcfv_close);
        $pcfv('pcfv-btn-close')?.addEventListener('click', pcfv_close);
        $pcfv('pcfv-btn-edit')?.addEventListener('click', () => {
            const id = pcfv_currentId;
            pcfv_close();
            if (id) pcf_edit(id);
        });
        // Leaves the page entirely, so there is nothing to close first.
        // Opens the fund's RFA when it already has one, otherwise raises one FOR this fund — the id is
        // what lets the save link the two (pcf_createRfa's own note).
        $pcfv('pcfv-btn-rfa')?.addEventListener('click', () => {
            if (!pcfv_currentId) return;
            if (pcfv_currentAllocationId) pcf_viewRfa(pcfv_currentAllocationId);
            else pcf_createRfa(pcfv_currentAmount, pcfv_currentId, pcfv_currentOfficerName);
        });
        $pcfv('pcfv-btn-delete')?.addEventListener('click', async () => {
            const id = pcfv_currentId;
            if (!id) return;
            // pcf_delete() asks for confirmation; stay open if it is declined or fails.
            if (await pcf_delete(id)) pcfv_close();
        });
        // A click on the dimmed backdrop (not the card) closes it.
        $pcfv('pcfv-overlay')?.addEventListener('mousedown', ev => {
            if (ev.target === $pcfv('pcfv-overlay')) pcfv_close();
        });
        document.addEventListener('keydown', ev => {
            if (ev.key === 'Escape' && $pcfv('pcfv-overlay')?.classList.contains('open')) pcfv_close();
        });
    };
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', bind);
    else bind();
})();

function pcfv_close() {
    $pcfv('pcfv-overlay').classList.remove('open');
    pcfv_currentId = null;
    pcfv_currentAmount = 0;
    pcfv_currentAllocationId = 0;
    pcfv_currentOfficerName = '';
}

async function pcfv_open(id) {
    pcfv_currentId = null;
    pcfv_currentAmount = 0;
    pcfv_currentAllocationId = 0;
    pcfv_currentOfficerName = '';
    $pcfv('pcfv-title').textContent = 'Petty Cash Fund';
    $pcfv('pcfv-content').style.display = 'none';
    $pcfv('pcfv-content').innerHTML = '';
    $pcfv('pcfv-state').style.display = '';
    $pcfv('pcfv-state').textContent = 'Loading…';
    $pcfv('pcfv-btn-edit').disabled = true;
    $pcfv('pcfv-btn-rfa').disabled = true;
    $pcfv('pcfv-btn-delete').disabled = true;
    $pcfv('pcfv-overlay').classList.add('open');

    try {
        const json = await pcf_api(`/petty-cash-funds/read/${encodeURIComponent(id)}`);

        // The user may have closed this (or opened another fund) while it was loading.
        if (!$pcfv('pcfv-overlay').classList.contains('open')) return;

        pcfv_render(json.data ?? {});
        pcfv_currentId = json.data?.petty_cash_fund_id ?? id;
        pcfv_currentAmount = Number(json.data?.authorized_amount) || 0;
        pcfv_currentAllocationId = Number(json.data?.allocation_id) || 0;
        pcfv_currentOfficerName = json.data?.officer_name || '';
        $pcfv('pcfv-btn-edit').disabled = false;
        $pcfv('pcfv-btn-rfa').disabled = false;
        $pcfv('pcfv-btn-delete').disabled = false;
    } catch (e) {
        $pcfv('pcfv-state').textContent = e.message;
        pcf_toast(e.message, 'error');
    }
}

/* ── Formatting ────────────────────────────────────────────── */

// A field: label + value; a blank value shows a dim em dash rather than an empty gap.
function pcfv_field(label, value, opts = {}) {
    const blank = value === null || value === undefined || value === '';
    const cls = 'pcfv-val' + (blank ? ' empty' : '') + (opts.mono && !blank ? ' mono' : '');
    return `<div class="pcfv-field">
        <p class="pcfv-label">${pcf_esc(label)}</p>
        <p class="${cls}">${blank ? '—' : pcf_esc(value)}</p>
        ${opts.sub ? `<p class="pcfv-sub">${pcf_esc(opts.sub)}</p>` : ''}
    </div>`;
}

/* The same badge the list column shows, from the status row's own color (settings_status.color) —
   so recolouring a status stays a data change. Guarded to a plain hex: nothing else may be put
   into a style attribute. */
function pcfv_statusBadge(r) {
    const name = r.status_name || 'Unknown';
    const color = /^#[0-9a-fA-F]{3,8}$/.test(String(r.status_color || '')) ? r.status_color : '#64748B';
    return `<span class="nha-bdg" style="background:${color}1A;color:${color};border:1px solid ${color}40;">${pcf_esc(name)}</span>`;
}

// "2026-12-07 14:33:21" -> "Dec 7, 2026". Built from the parts so no timezone can shift the day.
function pcfv_date(v) {
    const m = /^(\d{4})-(\d{2})-(\d{2})/.exec(String(v ?? ''));
    if (!m) return '';
    const d = new Date(Number(m[1]), Number(m[2]) - 1, Number(m[3]));
    return isNaN(d) ? '' : d.toLocaleDateString('en-US', { year: 'numeric', month: 'short', day: 'numeric' });
}

// Only http(s) is made clickable — anything else in `link` is left as plain text.
function pcfv_safeUrl(u) {
    return /^https?:\/\//i.test(String(u || '').trim()) ? String(u).trim() : '';
}

/* file_attachments rows nest the file itself under file_meta (FileUploadServices::attachmentsFor) —
   a row whose attachment or file has been soft-deleted is skipped. */
function pcfv_docsHtml(docs) {
    const live = (docs || []).filter(a => !a.deleted_at && a.file_meta && !a.file_meta.deleted_at);
    if (!live.length) return '<p class="pcfv-doc-none">No supporting documents attached.</p>';
    return `<div class="pcfv-doc-list">${live.map(a => {
        const m = a.file_meta;
        const url = pcfv_safeUrl(m.view_url) || pcfv_safeUrl(m.link);
        const name = m.document_name || m.link || 'Document';
        return `<div class="pcfv-doc-row">
            <span class="pcfv-doc-name" title="${pcf_esc(name)}">${pcf_esc(name)}</span>
            ${url ? `<a class="pcfv-doc-open" href="${pcf_esc(url)}" target="_blank" rel="noopener">Open ↗</a>` : ''}
        </div>`;
    }).join('')}</div>`;
}

/* ── Render ────────────────────────────────────────────────── */
function pcfv_render(r) {
    $pcfv('pcfv-title').textContent = r.pcf_number || 'Petty Cash Fund';

    const office = (r.rc_code || r.rc_name) ? `${r.rc_code || ''} — ${r.rc_name || ''}`.replace(/^ — | — $/, '') : '';
    const glAccount = r.coa_account_code
        ? `${r.coa_account_code}${r.coa_account_title ? ' — ' + r.coa_account_title : ''}`
        : '';

    $pcfv('pcfv-content').innerHTML = `
        <p class="pcfv-section">Fund</p>
        <div class="pcfv-grid">
            ${pcfv_field('PCF No.', r.pcf_number, { mono: true })}
            <div class="pcfv-field">
                <p class="pcfv-label">Status</p>
                <p class="pcfv-val">${pcfv_statusBadge(r)}</p>
            </div>
            <div class="pcfv-amt-box">
                <p class="pcfv-label">Authorized Amount</p>
                <p class="pcfv-val">${pcf_money(r.authorized_amount)}</p>
            </div>
        </div>

        <p class="pcfv-section">Accountable Officer</p>
        <div class="pcfv-grid c2">
            ${pcfv_field('Petty Cash Custodian', r.officer_name)}
            ${pcfv_field('Registered Office', office)}
        </div>

        <p class="pcfv-section">Fund Details</p>
        <div class="pcfv-grid">
            ${pcfv_field('Responsibility Center', office)}
            ${pcfv_field('Fund Source', r.fund_source_name)}
            ${pcfv_field('GL Account', glAccount)}
        </div>
        <div class="pcfv-grid" style="margin-top:14px;">
            ${pcfv_field('Sub-Ledger', r.sl_code, { mono: true })}
            ${pcfv_field('Established', pcfv_date(r.created_at))}
            ${pcfv_field('Last Updated', pcfv_date(r.updated_at))}
        </div>

        <p class="pcfv-section">Purpose</p>
        ${r.purpose ? `<p class="pcfv-purpose">${pcf_esc(r.purpose)}</p>` : '<p class="pcfv-val empty">—</p>'}

        ${r.remarks ? `<p class="pcfv-section">Remarks</p><p class="pcfv-purpose">${pcf_esc(r.remarks)}</p>` : ''}

        <p class="pcfv-section">Supporting Documents</p>
        ${pcfv_docsHtml(r.file_attachments)}
    `;

    $pcfv('pcfv-state').style.display = 'none';
    $pcfv('pcfv-content').style.display = '';
}
</script>
