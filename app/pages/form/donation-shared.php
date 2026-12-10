<?php
/**
 * donation-shared.php
 *
 * The few styles and helpers the PROPERTY donated assets (Deliveries tab → Add Donated Asset, form/property-donation-form.php) share with the Infrastructure donated assets
 * (form/donated-asset-form.php, now on the Certificate of Accomplishment page): the Deliveries / Donated Assets switch, the status chips, the read-only view cards, the Drive /
 * file preview helpers and the read-only pro-forma of a submitted JEV. Included from property-donation-form.php (so the IAR module needs nothing of the infrastructure forms).
 */
?>
<style>
    /* the switch of the Infrastructure tab: Infrastructure Records / Donated Assets */
    .dna-switch { display:flex;gap:6px;margin:0 0 14px; }
    .dna-sw { padding:7px 16px;border-radius:999px;font-size:12px;font-weight:600;cursor:pointer;font-family:'IBM Plex Sans',sans-serif;
        border:1px solid var(--afims-border, #E4ECF2);background:var(--afims-surface, #FFFFFF);color:var(--afims-text, #1A1B21); }
    .dna-sw:hover { background:var(--afims-surface-subtle, #F4F7FA); }
    .dna-sw.active { background:var(--afims-heading-fill, #000E3E);border-color:var(--afims-heading-fill, #000E3E);color:#fff; }
    .dna-chip { display:inline-block;padding:2px 9px;border-radius:999px;font-size:11px;font-weight:600;background:var(--afims-surface-subtle, #F4F7FA);color:var(--afims-text-secondary, #5B5E73); }
    .dna-chip.ok { background:#DCF1E3;color:#166534; }
    .dna-chip.wait { background:#FEF3C7;color:#92400E; }
    .dna-doc-up { grid-column:1 / -1;font-size:12px;color:var(--afims-text-secondary, #5B5E73); }
    .dna-doc-up input { font-size:12px;margin-left:6px; }
    .dna-doc-old .dna-pv { border:0;background:none;padding:0;margin-right:10px;cursor:pointer;color:var(--afims-primary, #0035A9);font-weight:600;font-size:13px; }
    .dna-doc { display:grid;grid-template-columns:minmax(0,1fr) minmax(0,1.2fr) auto;gap:8px 10px;align-items:center;margin-bottom:10px; }
    .dna-doc .dna-doc-state { font-size:12px;color:var(--afims-text-secondary, #5B5E73);margin-top:3px;grid-column:1 / -1; }
    .dna-doc .dna-doc-state.ok { color:#166534; } .dna-doc .dna-doc-state.bad { color:var(--afims-danger, #DC3545); }
    .dna-doc-old { display:flex;align-items:center;justify-content:space-between;gap:10px;padding:8px 12px;margin-bottom:6px;border:1px solid var(--afims-border, #E4ECF2);border-radius:8px;font-size:13px; }
    .dna-doc-old a { color:var(--afims-primary, #0035A9);font-weight:600;text-decoration:none; }
    .dna-doc-old a:hover { text-decoration:underline; }
    @media (max-width:760px) { .dna-doc, .dna-ent { grid-template-columns:minmax(0,1fr); } }
    .dna-grid { display:grid;grid-template-columns:repeat(2, minmax(0, 1fr));gap:12px 24px; }
    .dna-k { font-size:11px;font-weight:600;text-transform:uppercase;letter-spacing:.04em;color:var(--afims-text-muted, #62657E); }
    .dna-v { font-size:13px;color:var(--afims-text, #1A1B21);margin-top:2px;word-break:break-word; }
    .dna-vcard { border:1px solid var(--afims-border, #E4ECF2);border-radius:10px;padding:14px 16px;margin-bottom:14px; }
    .dna-vcard h4 { margin:0 0 10px;font-size:13px;font-weight:700;color:var(--afims-heading-fill, #000E3E); }
    html.afims-dark[data-bs-theme="dark"] .dna-vcard h4 { color:#FFFFFF; }
    @media (max-width:760px) { .dna-grid { grid-template-columns:minmax(0, 1fr); } }
</style>
<script>
const dna_$ = id => document.getElementById(id);
const dna_ext = u => (String(u || '').split('?')[0].split('#')[0].match(/\.([a-z0-9]+)$/i) || [, ''])[1].toLowerCase();
/* a Google Drive / Docs link → its embeddable /preview address ('' when it is not one, or is a folder) */
function dna_driveEmbed(u) {
    const m = String(u || '').match(/^https?:\/\/(drive|docs)\.google\.com\/(?:file\/d\/|document\/d\/|spreadsheets\/d\/|presentation\/d\/|open\?id=|uc\?(?:[^#]*&)?id=)([A-Za-z0-9_-]+)/i);
    if (!m) return '';
    if (m[1].toLowerCase() === 'drive') return 'https://drive.google.com/file/d/' + m[2] + '/preview';
    const kind = /\/spreadsheets\//i.test(u) ? 'spreadsheets' : /\/presentation\//i.test(u) ? 'presentation' : 'document';
    return 'https://docs.google.com/' + kind + '/d/' + m[2] + '/preview';
}
/* The submitted JEV of a donated asset as a read-only pro-forma, laid out like the Infrastructure (SWA) pro-forma: Book, Particulars, the entries, the
   "Submitted as Journal Entry Voucher … — read-only" line. v = GET /voucher/journal-entry/{id} data. Shared with the property donated assets (form/property-donation-form.php). */
function dna_pfReadonly(v, jevNo) {
    const lines = v.lines || [];
    const td = lines.reduce((a, l) => a + Number(l.debit || 0), 0), tc = lines.reduce((a, l) => a + Number(l.credit || 0), 0);
    const m = x => Number(x || 0).toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    const status = String(v.jev_status || '').replace(/_/g, ' ').toLowerCase();
    const row = l => `<div class="amp-jev-row amp-pf-row">
        <div class="amp-jev-c1"><input type="text" class="amp-input" disabled value="${amp_escAttr(l.account_code + ' - ' + (l.account_title || ''))}"></div>
        <div class="amp-jev-amt"><span>${Number(l.debit) > 0 ? '₱' : ''}</span><input type="text" class="amp-input amp-num" disabled value="${Number(l.debit) > 0 ? m(l.debit) : '0.00'}"></div>
        <div class="amp-jev-amt"><span>${Number(l.credit) > 0 ? '₱' : ''}</span><input type="text" class="amp-input amp-num" disabled value="${Number(l.credit) > 0 ? m(l.credit) : '0.00'}"></div></div>`;
    return `<div class="amp-section" style="margin-bottom:0;">
        <h4 class="amp-section-header" style="margin-top:0;">Pro-forma JEV</h4>
        <div class="amp-row" style="margin-bottom:12px;"><div class="amp-group"><label class="amp-label">Book <span class="req">*</span></label><input type="text" class="amp-input" disabled value="${amp_escAttr(v.book_name || '')}"></div></div>
        <div class="amp-row" style="margin-bottom:12px;display:grid;grid-template-columns:minmax(0,1fr);"><div class="amp-group"><label class="amp-label">Particulars <span class="opt">(optional)</span></label><textarea class="amp-input" disabled rows="2" style="resize:none;">${amp_esc(v.particulars || '')}</textarea></div></div>
        <div class="amp-jev">
            <div class="amp-jev-head"><div class="amp-jev-h">Account Code - Account Name</div><div class="amp-jev-h amp-jev-ctr">Debit (₱)</div><div class="amp-jev-h amp-jev-ctr">Credit (₱)</div></div>
            ${lines.map(row).join('')}
            <div class="amp-jev-row amp-jev-total"><div class="amp-jev-c1" style="justify-content:flex-end;">TOTAL</div><div class="amp-jev-amt"><span>₱</span><span>${m(td)}</span></div><div class="amp-jev-amt"><span>₱</span><span>${m(tc)}</span></div></div>
        </div>
        <div class="muted" style="margin-top:12px;font-size:12px;color:var(--afims-text-secondary, #5B5E73);">Submitted as Journal Entry Voucher <strong>${amp_esc(v.jev_no || jevNo)}</strong>${status ? ' (' + amp_esc(status) + ')' : ''} — read-only. <a href="JournalEntryVoucher">Open Journal Entry Vouchers</a></div>
    </div>`;
}

</script>
