<?php
/**
 * donated-asset-form.php
 *
 * IAR Module — INFRASTRUCTURE tab → "Add Donated Asset" (API /infra-iar/donated…, fims.statement_work_accomplishments with donation_details set):
 *   - the Donated Assets list (#dna-pane, shown by the "Donated Assets" switch of the Infrastructure tab): View / Pro-forma / Edit
 *   - the Add / Edit modal (#dna-overlay): NOT based on an RFA — Donation Name (ONE input, the name can be long), Regional Office/District Office, Location,
 *     Donated Date (instead of the started / completion dates), Area, TCT, the documents (Certification of Donation …, uploaded to storage and attached through
 *     /upload/multi-upload) and ONE accounting entry: a permanent fixed-asset account (no progress)
 *   - saving creates the JEV (the accounting entries, in the Book chosen here) and sends it for approval at once; Actions → Pro-forma only PREVIEWS that submitted JEV (it cannot be submitted again)
 *
 * Included from iar-module.php AFTER form/infra-iar-form.php; re-uses the .amp-* styles and the helpers (amp_authHeaders, amp_esc, amp_toast, amp_liveFmt …). Prefix: dna_ / dna-.
 */
$_dna_api = $_amp_api ?? \PHPMaker2024\FIMS\Config('API.FIMS_URL');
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
    /* Add / Edit modal: the same shell as the Infrastructure modal */
    #dna-overlay { display:none;position:fixed;inset:0;z-index:9100;box-sizing:border-box;padding:16px;
        background:rgba(15,32,69,.55);align-items:center;justify-content:center;overflow-y:auto; }
    #dna-overlay.open { display:flex; }
    #dna-card { display:flex;flex-direction:column;width:min(1560px, 98vw);max-height:92vh;overflow:hidden;
        background:var(--afims-surface, #FFFFFF);border-radius:14px;box-shadow:0 24px 64px rgba(0,0,0,.22);
        font-family:'IBM Plex Sans',sans-serif;font-size:14px;color:var(--afims-text, #1A1B21);animation:ampIn .18s ease; }
    #dna-card *, #dna-card *::before, #dna-card *::after { box-sizing:border-box; }
    #dna-card .amp-input { box-sizing:border-box !important;width:100% !important;max-width:100% !important;min-width:0 !important; }
    #dna-card .amp-group > *, #dna-card .amp-row > * { min-width:0; }
    /* a label that wraps onto two lines (Regional Office/District Office *) must not push its input down: the inputs of a row line up at the bottom */
    #dna-card .amp-row { align-items:end; }
    #dna-card .amp-row.dna-full { display:grid;grid-template-columns:minmax(0,1fr); }   /* a field on its own line: the whole width */
    #dna-header { display:flex;align-items:center;justify-content:space-between;flex-shrink:0;padding:16px 20px;background:var(--afims-heading-fill, #000E3E); }
    #dna-modal-close { display:flex;align-items:center;justify-content:center;width:28px;height:28px;font-size:18px;line-height:1;cursor:pointer;
        color:var(--afims-pure-white, #FFFFFF);background:color-mix(in srgb, var(--afims-surface, #FFFFFF) 15%, transparent);
        border:1px solid rgba(255,255,255,.25);border-radius:6px;opacity:.85; }
    #dna-modal-close:hover { opacity:1; }
    #dna-err { display:none;margin:16px 22px 0;padding:8px 12px;font-size:12px;line-height:1.5;color:var(--afims-danger, #DC3545);
        background:var(--afims-danger-soft, #FAE1E3);border:1px solid color-mix(in srgb, var(--afims-danger, #DC3545) 25%, transparent);border-radius:8px; }
    #dna-form { display:flex;flex-direction:column;min-height:0;flex:1; }
    #dna-body { flex:1;overflow:hidden;display:grid;grid-template-columns:minmax(0,5fr) minmax(0,6fr);min-height:0; }
    #dna-left { overflow-y:auto;padding:18px 22px;border-right:1px solid var(--afims-border, #E4ECF2);background:var(--afims-surface-subtle, #F4F7FA); }
    #dna-right { overflow-y:auto;padding:18px 22px; }
    #dna-preview { display:flex;align-items:center;justify-content:center;min-height:300px;height:46vh;margin-top:14px;border:1px dashed var(--afims-border-strong, #C9D3DE);border-radius:10px;
        background:var(--afims-surface, #FFFFFF);overflow:hidden;text-align:center;font-size:13px;color:var(--afims-text-muted, #62657E); }
    #dna-preview img { max-width:100%;max-height:100%;object-fit:contain; }
    #dna-preview iframe { width:100%;height:100%;border:0; }
    #dna-preview .dna-pv-msg { padding:20px; }
    .dna-doc-up { grid-column:1 / -1;font-size:12px;color:var(--afims-text-secondary, #5B5E73); }
    .dna-doc-up input { font-size:12px;margin-left:6px; }
    .dna-doc-old .dna-pv { border:0;background:none;padding:0;margin-right:10px;cursor:pointer;color:var(--afims-primary, #0035A9);font-weight:600;font-size:13px; }
    @media (max-width:900px) { #dna-body { grid-template-columns:minmax(0,1fr);overflow-y:auto; } #dna-left { border-right:0;border-bottom:1px solid var(--afims-border, #E4ECF2); } #dna-preview { height:300px; } }
    #dna-footer { display:flex;align-items:center;justify-content:flex-end;gap:8px;flex-shrink:0;padding:14px 20px;
        background:var(--afims-surface, #FFFFFF);border-top:1px solid var(--afims-border, #E4ECF2); }
    #dna-footer .amp-btn { height:38px;padding:0 22px;border-radius:8px;border:1px solid var(--afims-border, #E4ECF2);
        font-size:13px;font-weight:600;font-family:'IBM Plex Sans',sans-serif;cursor:pointer; }
    #dna-footer .amp-btn:disabled { opacity:.5;cursor:not-allowed; }
    #dna-footer .amp-btn-ghost { background:var(--afims-surface, #FFFFFF);color:var(--afims-text, #1A1B21); }
    #dna-footer .amp-btn-navy { background:var(--afims-heading-fill, #000E3E);border-color:var(--afims-heading-fill, #000E3E);color:var(--afims-pure-white, #FFFFFF); }
    /* documents */
    .dna-doc { display:grid;grid-template-columns:minmax(0,1fr) minmax(0,1.2fr) auto;gap:8px 10px;align-items:center;margin-bottom:10px; }
    .dna-doc .dna-doc-state { font-size:12px;color:var(--afims-text-secondary, #5B5E73);margin-top:3px;grid-column:1 / -1; }
    .dna-doc .dna-doc-state.ok { color:#166534; } .dna-doc .dna-doc-state.bad { color:var(--afims-danger, #DC3545); }
    .dna-doc-old { display:flex;align-items:center;justify-content:space-between;gap:10px;padding:8px 12px;margin-bottom:6px;border:1px solid var(--afims-border, #E4ECF2);border-radius:8px;font-size:13px; }
    .dna-doc-old a { color:var(--afims-primary, #0035A9);font-weight:600;text-decoration:none; }
    .dna-doc-old a:hover { text-decoration:underline; }
    /* accounting entries */
    .dna-ent { display:grid;grid-template-columns:minmax(0,1fr) 150px 150px 28px;gap:10px;align-items:center;margin-bottom:8px; }
    .dna-ent.total { font-weight:700;margin-top:4px;padding-top:8px;border-top:1px solid var(--afims-border, #E4ECF2); }
    .amp-pf-row .amp-jev-c1 .dna-fc { flex:1;min-width:0; }
    /* the entries table of this form: a narrower account column, wider Debit / Credit columns (the pro-forma's default is 4fr / 1.3fr / 1.3fr) */
    #dna-card .amp-jev { --amp-jev-cols:minmax(0,2.2fr) minmax(0,1.5fr) minmax(0,1.5fr); }
    #dna-card .amp-jev-row .amp-jev-amt > span:first-child { min-width:10px; }
    .dna-ent-msg { margin-top:6px;font-size:12px;font-weight:600;color:var(--afims-danger, #DC3545);min-height:16px; }
    .dna-ent.head { font-size:11px;font-weight:700;text-transform:uppercase;letter-spacing:.04em;color:var(--afims-text-muted, #62657E); }
    .dna-ent .num { text-align:right; }
    /* searchable dropdown (Regional Office/District Office, fixed-asset account) */
    .dna-fc { position:relative; }
    .dna-fc .dna-fc-text { padding-right:30px !important; }
    .dna-fc-clear { position:absolute;right:8px;top:50%;transform:translateY(-50%);border:0;background:none;cursor:pointer;font-size:17px;line-height:1;color:var(--afims-text-secondary, #6b7280);padding:2px 4px; }
    .dna-fc-list { display:none;position:absolute;z-index:70;top:calc(100% + 4px);left:0;min-width:100%;width:max-content;max-width:min(560px, 90vw);max-height:260px;overflow:auto;
        background:var(--afims-surface, #fff);border:1px solid var(--afims-border, #d1d5db);border-radius:8px;box-shadow:0 8px 24px rgba(0,0,0,.14); }
    .dna-fc.open .dna-fc-list { display:block; }
    .dna-fc-opt { padding:8px 12px;font-size:13px;cursor:pointer;white-space:normal;word-break:break-word; }
    .dna-fc-opt:hover { background:var(--afims-surface-subtle, #F4F7FA); }
    .dna-fc-opt.active { font-weight:600;color:var(--afims-primary, #0035A9); }
    .dna-fc-empty { padding:8px 12px;font-size:13px;color:var(--afims-text-secondary, #6b7280); }
    .dna-note { margin-top:8px;font-size:12px;color:var(--afims-text-muted, #62657E); }
    @media (max-width:760px) { .dna-doc, .dna-ent { grid-template-columns:minmax(0,1fr); } }
    /* View window */
    .dna-grid { display:grid;grid-template-columns:repeat(2, minmax(0, 1fr));gap:12px 24px; }
    .dna-k { font-size:11px;font-weight:600;text-transform:uppercase;letter-spacing:.04em;color:var(--afims-text-muted, #62657E); }
    .dna-v { font-size:13px;color:var(--afims-text, #1A1B21);margin-top:2px;word-break:break-word; }
    .dna-vcard { border:1px solid var(--afims-border, #E4ECF2);border-radius:10px;padding:14px 16px;margin-bottom:14px; }
    .dna-vcard h4 { margin:0 0 10px;font-size:13px;font-weight:700;color:var(--afims-heading-fill, #000E3E); }
    html.afims-dark[data-bs-theme="dark"] .dna-vcard h4 { color:#FFFFFF; }
    @media (max-width:760px) { .dna-grid { grid-template-columns:minmax(0, 1fr); } }
</style>

<!-- ── ADD / EDIT DONATED ASSET ───────────────────────────────── -->
<div id="dna-overlay">
    <div id="dna-card">
        <div id="dna-header">
            <h3 class="amp-hdr-title" id="dna-title">Add Donated Asset</h3>
            <button type="button" id="dna-modal-close" aria-label="Close">&times;</button>
        </div>
        <div id="dna-err"></div>
        <form id="dna-form" autocomplete="off">
            <div id="dna-body">
                <!-- LEFT: the documents (Certification of Donation …) — choose a file or paste a link — and a preview of the one selected -->
                <div id="dna-left">
                    <div class="amp-section" style="margin-bottom:0;">
                        <h4 class="amp-section-header">Documents <span class="opt">(Certification of Donation is required)</span>
                            <span class="amp-hdr-right"><button type="button" class="amp-add-btn" id="dna-add-doc">+ Add document</button></span>
                        </h4>
                        <div id="dna-docs-old"></div>
                        <div id="dna-docs"></div>
                        <div class="dna-note" style="margin-top:0;">Paste the Google Drive link of each document (share it as “Anyone with the link can view”), like the Supporting Documents of the other forms — or upload a file (up to 25 MB: PDF, Word, Excel, JPG, PNG).</div>
                    </div>
                    <div id="dna-preview"><div class="dna-pv-msg">Choose a document to preview it here.</div></div>
                </div>
                <!-- RIGHT: the donated asset's details and its accounting entry -->
                <div id="dna-right">
                <div class="amp-section">
                    <h4 class="amp-section-header">Donated Asset <span class="opt">(not based on an RFA)</span></h4>
                    <div class="amp-row dna-full">
                        <div class="amp-group">
                            <label class="amp-label" for="dna-desc">Donation Name <span class="req">*</span></label>
                            <input type="text" class="amp-input" id="dna-desc" maxlength="1000" autocomplete="off" placeholder="Description of the Donation">
                        </div>
                    </div>
                    <div class="amp-row dna-full">
                        <div class="amp-group">
                            <label class="amp-label" for="dna-contractor">Contractor <span class="req">*</span> <span class="opt">(the donor)</span></label>
                            <input type="text" class="amp-input" id="dna-contractor" maxlength="255" autocomplete="off" placeholder="Name of the donor">
                        </div>
                    </div>
                    <div class="amp-row c2">
                        <div class="amp-group">
                            <label class="amp-label" for="dna-rc">Regional Office/District Office <span class="req">*</span></label>
                            <div class="dna-fc" id="dna-fc-rc" data-ph="Search an office…"><input type="text" class="amp-input dna-fc-text" autocomplete="off"><input type="hidden" id="dna-rc"><button type="button" class="dna-fc-clear" hidden title="Clear">×</button><div class="dna-fc-list"></div></div>
                        </div>
                        <div class="amp-group">
                            <label class="amp-label" for="dna-loc">Location <span class="req">*</span></label>
                            <input type="text" class="amp-input" id="dna-loc" maxlength="255" placeholder="Location of the donated asset">
                        </div>
                    </div>
                    <div class="amp-row c3">
                        <div class="amp-group">
                            <label class="amp-label" for="dna-date">Donated Date <span class="req">*</span></label>
                            <input type="date" class="amp-input" id="dna-date">
                        </div>
                        <div class="amp-group">
                            <label class="amp-label" for="dna-area">Area in SQM / Units <span class="req">*</span></label>
                            <input type="text" inputmode="decimal" class="amp-input amp-num" id="dna-area" autocomplete="off" placeholder="0.00">
                        </div>
                        <div class="amp-group">
                            <label class="amp-label" for="dna-tct">TCT Number <span class="opt">(optional)</span></label>
                            <input type="text" class="amp-input" id="dna-tct" maxlength="100" autocomplete="off" placeholder="Type the TCT number">
                        </div>
                    </div>
                </div>

                <div class="amp-section" id="dna-acc-section">
                    <h4 class="amp-section-header">Pro-forma JEV <span class="opt">(accounting entries: one permanent fixed-asset account + any other rows)</span></h4>
                    <div class="amp-row c2" id="dna-book-row" style="margin-bottom:12px;">
                        <div class="amp-group">
                            <label class="amp-label" for="dna-book">Book <span class="req">*</span></label>
                            <div class="dna-fc" id="dna-fc-book" data-ph="Select a book…"><input type="text" class="amp-input dna-fc-text" autocomplete="off"><input type="hidden" id="dna-book"><button type="button" class="dna-fc-clear" hidden title="Clear">×</button><div class="dna-fc-list"></div></div>
                        </div>
                    </div>
                    <div class="amp-row dna-full" style="margin-bottom:12px;">
                        <div class="amp-group">
                            <label class="amp-label" for="dna-part">Particulars <span class="opt">(optional)</span></label>
                            <textarea class="amp-input" id="dna-part" rows="2" maxlength="2000" placeholder="Particulars of the entry" style="resize:vertical;"></textarea>
                        </div>
                    </div>
                    <div class="amp-pf-top"><button type="button" class="amp-add-btn" id="dna-add-ent">+ Add row</button></div>
                    <div class="amp-jev">
                        <div class="amp-jev-head">
                            <div class="amp-jev-h">Account Code - Account Name</div>
                            <div class="amp-jev-h amp-jev-ctr">Debit (₱)</div>
                            <div class="amp-jev-h amp-jev-ctr">Credit (₱)</div>
                        </div>
                        <div class="amp-jev-row amp-pf-row">
                            <div class="amp-jev-c1">
                                <div class="dna-fc" id="dna-fc-acct" data-ph="Search the fixed-asset account…"><input type="text" class="amp-input dna-fc-text" autocomplete="off"><input type="hidden" id="dna-acct"><button type="button" class="dna-fc-clear" hidden title="Clear">×</button><div class="dna-fc-list"></div></div>
                            </div>
                            <div class="amp-jev-amt"><span>₱</span><input type="text" inputmode="decimal" class="amp-input amp-num" id="dna-amt" autocomplete="off" placeholder="0.00"></div>
                            <div class="amp-jev-amt"><span></span><input type="text" inputmode="decimal" class="amp-input amp-num" id="dna-amt-c" autocomplete="off" placeholder="0.00"></div>
                        </div>
                        <div id="dna-ents"></div>
                        <div class="amp-jev-row amp-jev-total">
                            <div class="amp-jev-c1" style="gap:10px;">Total</div>
                            <div class="amp-jev-amt"><span>₱</span><span id="dna-tot-d">0.00</span></div>
                            <div class="amp-jev-amt"><span>₱</span><span id="dna-tot-c">0.00</span></div>
                        </div>
                    </div>
                    <div class="dna-ent-msg" id="dna-ent-msg"></div>
                </div>
                </div><!-- /#dna-right -->
            </div>
            <div id="dna-footer">
                <button type="button" class="amp-btn amp-btn-ghost" id="dna-cancel">Cancel</button>
                <button type="submit" class="amp-btn amp-btn-navy" id="dna-save">Save</button>
            </div>
        </form>
    </div>
</div>

<!-- ── VIEW DONATED ASSET ─────────────────────────────────────── -->
<div class="nha-overlay" id="dna-view-overlay">
    <div class="nha-modal u-modal-lg">
        <div class="nha-modal-hdr">
            <h3 id="dna-view-title">Donated Asset</h3>
            <button type="button" class="nha-modal-close" id="dna-view-close" aria-label="Close">&times;</button>
        </div>
        <div class="nha-modal-body" id="dna-view-body"></div>
        <div class="nha-modal-foot">
            <button type="button" class="nha-btn nha-btn-ghost" id="dna-view-close2">Close</button>
        </div>
    </div>
</div>

<!-- ── PRO-FORMA: the Journal Entry Voucher the asset was saved with — preview only, it is already submitted ── -->
<div class="nha-overlay" id="dna-pf-overlay">
    <div class="nha-modal u-modal-lg">
        <div class="nha-modal-hdr">
            <h3 id="dna-pf-title">Pro-forma JEV</h3>
            <button type="button" class="nha-modal-close" id="dna-pf-close" aria-label="Close">&times;</button>
        </div>
        <div class="nha-modal-body" id="dna-pf-body"></div>
        <div class="nha-modal-foot">
            <button type="button" class="nha-btn nha-btn-ghost" id="dna-pf-close2">Close</button>
            <button type="button" class="nha-btn nha-btn-primary" id="dna-pf-print" title="Print preview of this Journal Entry Voucher">Print JEV</button>
        </div>
    </div>
</div>

<script>
/* ══════════════════════════════════════════════════════════════
   IAR MODULE — INFRASTRUCTURE → DONATED ASSETS   prefix: dna_   (API /infra-iar/donated…)
═══════════════════════════════════════════════════════════════ */
const DNA_API = '<?php echo $_dna_api; ?>' + '/infra-iar';
const DNA_BASE = '<?php echo $_dna_api; ?>';
const DNA_PAGE_SIZE = 15;
let dna_pfPrint = null, dna_view = 'ifr', dna_page = 1, dna_rows = [], dna_loaded = false, dna_opts = null, dna_editId = null, dna_editRow = null, dna_docSeq = 0, dna_timer = null;
const dna_$ = id => document.getElementById(id);
const dna_money = v => Number(v || 0).toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
const dna_dash = v => (v === null || v === undefined || v === '') ? '—' : amp_esc(v);
const dna_area = v => (v === null || v === undefined || v === '') ? '—' : Number(v).toLocaleString('en-PH', { maximumFractionDigits: 2 }) + ' sq.m.';
/* ── searchable dropdowns: a text box that filters the list; the chosen value is kept in the hidden input (#dna-rc / #dna-acct) ── */
const dna_fcData = { 'dna-rc': [], 'dna-acct': [], 'dna-book': [] };          // [{value, label}]
function dna_fcBuild(boxId, valueId) {
    const wrap = dna_$(boxId), input = wrap.querySelector('.dna-fc-text'), hid = dna_$(valueId), list = wrap.querySelector('.dna-fc-list'), clear = wrap.querySelector('.dna-fc-clear');
    input.placeholder = wrap.dataset.ph || '';
    let shown = [];
    const labelOf = v => (dna_fcData[valueId].find(o => String(o.value) === String(v)) || {}).label || '';
    const sync = () => { input.value = labelOf(hid.value); clear.hidden = !hid.value || hid.disabled; };
    const render = () => {
        const q = input.dataset.typing === '1' ? input.value.trim().toLowerCase() : '';     // the shown label is not a search
        shown = dna_fcData[valueId].filter(o => !q || String(o.label).toLowerCase().includes(q));
        list.innerHTML = shown.length ? shown.map((o, i) => '<div class="dna-fc-opt' + (String(o.value) === String(hid.value) ? ' active' : '') + '" data-i="' + i + '">' + amp_esc(o.label) + '</div>').join('') : '<div class="dna-fc-empty">No match</div>';
    };
    const choose = v => { hid.value = v; input.dataset.typing = '0'; wrap.classList.remove('open'); sync(); if (typeof hid.onchange === 'function') hid.onchange(); };
    input.addEventListener('focus', () => { if (input.disabled) return; input.dataset.typing = '0'; input.select(); wrap.classList.add('open'); render(); });
    input.addEventListener('click', () => { if (!input.disabled && !wrap.classList.contains('open')) { wrap.classList.add('open'); render(); } });
    input.addEventListener('input', () => { input.dataset.typing = '1'; wrap.classList.add('open'); render(); });
    input.addEventListener('keydown', e => {
        if (e.key === 'Escape') { wrap.classList.remove('open'); sync(); input.blur(); e.stopPropagation(); }
        if (e.key === 'Enter' && wrap.classList.contains('open')) { e.preventDefault(); if (shown[0] && (shown.length === 1 || input.dataset.typing === '1')) choose(String(shown[0].value)); }
    });
    input.addEventListener('blur', () => { wrap.classList.remove('open'); input.dataset.typing = '0'; sync(); });   // half-typed text goes back to the chosen value
    list.addEventListener('mousedown', e => { const o = e.target.closest('.dna-fc-opt'); if (!o) return; e.preventDefault(); choose(String(shown[Number(o.dataset.i)].value)); });
    clear.addEventListener('mousedown', e => { e.preventDefault(); choose(''); });
    wrap._sync = sync;
}
/* the credit account: a search of the chart of accounts (GET /po-dr/accounts?search=, the pro-forma's account search); default 4-04-02-020 - Donations in Kind */
const DNA_CREDIT_DEFAULT = { code: '4-04-02-020', label: '4-04-02-020 - Donations in Kind' };
/* a permanent fixed-asset account (Building, Leased Assets Improvements, Land, Other Structure, Land Improvements, the MPLC ones): the donation goes to ONE of them, in the first row */
const dna_isPermanent = code => !!dna_opts && dna_opts.accounts.some(a => a.account_code === code);
const DNA_ONE_PERMANENT = 'The donation can be recorded in ONE permanent fixed-asset account only (the first row). The other rows must use other accounts, e.g. 4-04-02-020 Donations in Kind.';
/* an account search box (any account of the chart: GET /po-dr/accounts?all=1&search=); the account is kept in the .dna-e-code hidden input */
function dna_acctCombo(wrap) {
    const input = wrap.querySelector('.dna-fc-text'), hid = wrap.querySelector('.dna-e-code'), list = wrap.querySelector('.dna-fc-list');
    let hits = [], seq = 0, timer = null;
    const label = a => a.account_code + ' - ' + a.account_title;
    const render = () => { list.innerHTML = hits.length ? hits.map((a, i) => '<div class="dna-fc-opt' + (a.account_code === hid.value ? ' active' : '') + '" data-i="' + i + '">' + amp_esc(label(a)) + '</div>').join('') : '<div class="dna-fc-empty">No matching account</div>'; };
    const load = async () => {
        const mine = ++seq;
        try {
            const q = input.dataset.typing === '1' ? input.value.trim() : '';
            const res = await fetch(DNA_BASE + '/po-dr/accounts?all=1&search=' + encodeURIComponent(q), { credentials: 'same-origin', headers: amp_authHeaders() });
            const json = await res.json();
            if (mine !== seq) return;
            hits = json.success ? (json.data || []) : [];
        } catch (e) { if (mine !== seq) return; hits = []; }
        render();
    };
    const sync = () => { input.value = hid.dataset.label || ''; };
    const open = () => { if (input.disabled) return; wrap.classList.add('open'); render(); load(); };
    input.addEventListener('focus', () => { input.dataset.typing = '0'; input.select(); open(); });
    input.addEventListener('click', () => { if (!wrap.classList.contains('open')) open(); });
    input.addEventListener('input', () => { input.dataset.typing = '1'; wrap.classList.add('open'); clearTimeout(timer); timer = setTimeout(load, 200); });
    input.addEventListener('keydown', e => { if (e.key === 'Escape') { wrap.classList.remove('open'); sync(); input.blur(); e.stopPropagation(); } });
    input.addEventListener('blur', () => { wrap.classList.remove('open'); input.dataset.typing = '0'; sync(); });   // half-typed text goes back to the chosen account
    list.addEventListener('mousedown', e => {
        const o = e.target.closest('.dna-fc-opt'); if (!o || !hits[Number(o.dataset.i)]) return;
        e.preventDefault();
        const a = hits[Number(o.dataset.i)];
        if (dna_isPermanent(a.account_code)) { wrap.classList.remove('open'); input.dataset.typing = '0'; sync(); dna_showErr(DNA_ONE_PERMANENT); return; }   // not a second permanent account
        dna_showErr('');
        hid.value = a.account_code; hid.dataset.label = label(a); input.dataset.typing = '0'; wrap.classList.remove('open'); sync();
    });
    return { set: (code, lbl) => { hid.value = code || ''; hid.dataset.label = lbl || ''; sync(); } };
}
/* the other accounting entries: any account, a debit OR a credit; a row added with `follow` mirrors the asset's amount as a credit until the user edits it */
function dna_addEnt(e = {}) {
    const el = document.createElement('div');
    el.className = 'amp-jev-row amp-pf-row dna-ent-row';
    el.innerHTML = '<div class="amp-jev-c1"><div class="dna-fc"><input type="text" class="amp-input dna-fc-text" autocomplete="off" placeholder="Search an account…"><input type="hidden" class="dna-e-code"><div class="dna-fc-list"></div></div>'
        + '<button type="button" class="amp-link-danger amp-pf-del dna-e-del" title="Remove row">&times;</button></div>'
        + '<div class="amp-jev-amt"><span></span><input type="text" inputmode="decimal" class="amp-input amp-num dna-e-debit" placeholder="0.00"></div>'
        + '<div class="amp-jev-amt"><span></span><input type="text" inputmode="decimal" class="amp-input amp-num dna-e-credit" placeholder="0.00"></div>';
    dna_$('dna-ents').appendChild(el);
    dna_acctCombo(el.querySelector('.dna-fc')).set(e.code, e.label);
    const deb = el.querySelector('.dna-e-debit'), cre = el.querySelector('.dna-e-credit');
    if (e.follow) el.dataset.follow = '1';
    if (Number(e.debit) > 0) deb.value = amp_fmtMoney(e.debit);
    if (Number(e.credit) > 0) cre.value = amp_fmtMoney(e.credit);
    const touch = () => { delete el.dataset.follow; };
    deb.addEventListener('input', () => { touch(); deb.value = amp_liveFmt(deb.value, true); if (deb.value) cre.value = ''; dna_recalc(); });
    cre.addEventListener('input', () => { touch(); cre.value = amp_liveFmt(cre.value, true); if (cre.value) deb.value = ''; dna_recalc(); });
    deb.addEventListener('blur', () => { if (deb.value) deb.value = amp_fmtMoney(amp_unfmt(deb.value)); });
    cre.addEventListener('blur', () => { if (cre.value) cre.value = amp_fmtMoney(amp_unfmt(cre.value)); });
    el.querySelector('.dna-e-del').addEventListener('click', () => { el.remove(); dna_recalc(); });
    dna_recalc();
    return el;
}
const dna_num = v => parseFloat(amp_unfmt(v)) || 0;
/* the Particulars: a suggested sentence (like the pro-forma's) that follows the Donation Name and the Contractor until the user edits it */
let dna_partTouched = false;
function dna_autoPart() {
    if (dna_partTouched) return;
    const d = dna_$('dna-desc').value.trim(), c = dna_$('dna-contractor').value.trim();
    dna_$('dna-part').value = d ? 'To record the donated asset — ' + d + (c ? ' from ' + c : '') + ' per Certification of Donation.' : '';
}
/* the asset's amount flows into the credit row that was pre-filled (until the user edits it) */
function dna_mirror() {
    const v = dna_num(dna_$('dna-amt').value);
    document.querySelectorAll('#dna-ents .dna-ent-row[data-follow="1"]').forEach(el => { el.querySelector('.dna-e-credit').value = v > 0 ? amp_fmtMoney(v) : ''; el.querySelector('.dna-e-debit').value = ''; });
}
/* totals + the balance message; true when the entries balance */
function dna_recalc() {
    const cents = v => Math.round(v * 100);
    let d = cents(dna_num(dna_$('dna-amt').value)), c = cents(dna_num(dna_$('dna-amt-c').value));
    document.querySelectorAll('#dna-ents .dna-ent-row').forEach(el => { d += cents(dna_num(el.querySelector('.dna-e-debit').value)); c += cents(dna_num(el.querySelector('.dna-e-credit').value)); });
    const f = x => (x / 100).toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    dna_$('dna-tot-d').textContent = f(d); dna_$('dna-tot-c').textContent = f(c);
    const bad = (d || c) && d !== c;
    dna_$('dna-ent-msg').textContent = bad ? 'Not balanced: total debit ₱' + f(d) + ' and total credit ₱' + f(c) + ' are not equal (difference ₱' + f(Math.abs(d - c)) + ').' : '';
    return !bad;
}
/* the entries as sent: the asset first (a debit), then the added rows */
function dna_entries() {
    return [{ account_code: dna_$('dna-acct').value, debit: amp_unfmt(dna_$('dna-amt').value) || 0, credit: amp_unfmt(dna_$('dna-amt-c').value) || 0 }].concat([...document.querySelectorAll('#dna-ents .dna-ent-row')].map(el => ({
        account_code: el.querySelector('.dna-e-code').value, debit: amp_unfmt(el.querySelector('.dna-e-debit').value) || 0, credit: amp_unfmt(el.querySelector('.dna-e-credit').value) || 0,
    })));
}
/* the fixed-asset accounts follow the book: the MPLC book lists the MPLC accounts only, any other book the others (no book yet: all) */
function dna_filterAccounts() {
    if (!dna_opts) return;
    const book = dna_opts.books.find(b => String(b.value) === String(dna_$('dna-book').value));
    const mplc = book ? String(book.code).toUpperCase() === 'MPLC' : null;
    dna_fcData['dna-acct'] = dna_opts.accounts.filter(a => mplc === null || a.mplc === mplc).map(a => ({ value: a.account_code, label: a.account_code + ' - ' + a.account_title }));
    const cur = dna_$('dna-acct').value;
    if (cur && !dna_fcData['dna-acct'].some(o => o.value === cur)) dna_fcSet('dna-acct', '');
}
function dna_fcSet(valueId, v) { dna_$(valueId).value = v || ''; dna_$(valueId).closest('.dna-fc')._sync(); }
function dna_fcDisable(valueId, off) { const w = dna_$(valueId).closest('.dna-fc'); dna_$(valueId).disabled = off; w.querySelector('.dna-fc-text').disabled = off; w._sync(); }

/* the preview of a document (left of the form): an image, a PDF, else a link to open it */
const dna_ext = u => (String(u || '').split('?')[0].split('#')[0].match(/\.([a-z0-9]+)$/i) || [, ''])[1].toLowerCase();
/* a Google Drive / Docs link → its embeddable /preview address ('' when it is not one, or is a folder) */
function dna_driveEmbed(u) {
    const m = String(u || '').match(/^https?:\/\/(drive|docs)\.google\.com\/(?:file\/d\/|document\/d\/|spreadsheets\/d\/|presentation\/d\/|open\?id=|uc\?(?:[^#]*&)?id=)([A-Za-z0-9_-]+)/i);
    if (!m) return '';
    if (m[1].toLowerCase() === 'drive') return 'https://drive.google.com/file/d/' + m[2] + '/preview';
    const kind = /\/spreadsheets\//i.test(u) ? 'spreadsheets' : /\/presentation\//i.test(u) ? 'presentation' : 'document';
    return 'https://docs.google.com/' + kind + '/d/' + m[2] + '/preview';
}
function dna_preview(url, name, ext) {
    const box = dna_$('dna-preview');
    ext = (ext || dna_ext(url) || '').toLowerCase();
    if (!url) { box.innerHTML = '<div class="dna-pv-msg">Choose a document to preview it here.</div>'; return; }
    const drive = dna_driveEmbed(url);
    if (drive) { box.innerHTML = '<iframe title="' + amp_escAttr(name || 'Document') + '" src="' + amp_escAttr(drive) + '" allow="autoplay"></iframe>'; return; }
    if (['jpg', 'jpeg', 'png', 'gif', 'webp'].includes(ext)) box.innerHTML = '<img alt="' + amp_escAttr(name || 'Document') + '" src="' + amp_escAttr(url) + '">';
    else if (ext === 'pdf') box.innerHTML = '<iframe title="' + amp_escAttr(name || 'Document') + '" src="' + amp_escAttr(url) + '"></iframe>';
    else box.innerHTML = '<div class="dna-pv-msg">' + amp_esc(name || 'Document') + '<br><br>' + (/^https?:/i.test(url) ? '<a href="' + amp_escAttr(url) + '" target="_blank" rel="noopener">Open the document</a>' : 'No preview for this file type — it is uploaded when you save.') + '</div>';
}
const dna_jevChip = r => !r.submitted ? '<span class="dna-chip" title="Not submitted yet — Actions → Pro-forma">No JEV yet</span>'
    : `<span class="dna-chip ${['APPROVED', 'POSTED'].includes(String(r.jev_status || '').toUpperCase()) ? 'ok' : 'wait'}">${amp_esc(r.transfer_jev_no)} · ${amp_esc(String(r.jev_status || '').replace(/_/g, ' ') || '—')}</span>`;

/* ── the switch: Infrastructure Records / Donated Assets ── */
function dna_showView(v) {
    dna_view = v === 'dna' ? 'dna' : 'ifr';
    dna_$('dna-sw-ifr').classList.toggle('active', dna_view === 'ifr');
    dna_$('dna-sw-dna').classList.toggle('active', dna_view === 'dna');
    dna_$('ifr-main').hidden = dna_view !== 'ifr';
    dna_$('dna-pane').hidden = dna_view !== 'dna';
    if (dna_view === 'dna' && !dna_loaded) dna_load();
    try {                                                    // remembered in the URL (not ?view=: the framework reads that one as a template name)
        const url = new URL(window.location.href);
        if (dna_view === 'dna') url.searchParams.set('sub', 'donated'); else url.searchParams.delete('sub');
        window.history.replaceState(window.history.state, '', url);
    } catch (e) { /* the view just is not remembered */ }
}

/* ── list ── */
async function dna_load() {
    window.PagePreloader?.show();
    try {
        const params = new URLSearchParams({ search: dna_$('dna-filter-search').value || '', page: dna_page, limit: DNA_PAGE_SIZE });
        if (typeof ifr_fcSel !== 'undefined' && ifr_fcSel.dna_rc_id) params.set('rc_id', ifr_fcSel.dna_rc_id);   // Regional Office/District Office filter
        const res  = await fetch(`${DNA_API}/donated?${params}`, { credentials: 'same-origin', headers: amp_authHeaders() });
        const json = await res.json();
        if (!json.success) throw new Error(json.message || 'Failed to load the donated assets.');
        dna_loaded = true;
        dna_render(json.data || []);
        dna_pagination(json.pagination || {});
    } catch (e) {
        dna_render([], e.message);
        dna_pagination({});
    } finally {
        window.PagePreloader?.hide();
    }
}
function dna_render(rows, error) {
    const tbody = dna_$('dna-tbody');
    dna_rows = rows;
    if (!rows.length) {
        tbody.innerHTML = '<tr><td colspan="9"><div class="nha-empty nha-empty-sm"><span class="nha-empty-title">' + amp_esc(error || 'No donated assets yet. Use “Add Donated Asset”.') + '</span></div></td></tr>';
        return;
    }
    const base = (dna_page - 1) * DNA_PAGE_SIZE;
    tbody.innerHTML = rows.map((r, i) => `<tr>
        <td style="vertical-align:top;">${base + i + 1}</td>
        <td style="vertical-align:top;white-space:nowrap;"><strong>${amp_esc(r.swa_number)}</strong></td>
        <td style="vertical-align:top;">${dna_dash(r.project_name)}</td>
        <td style="vertical-align:top;">${dna_dash(r.contractor)}</td>
        <td style="vertical-align:top;">${dna_dash(r.requesting_office)}</td>
        <td style="vertical-align:top;">${dna_dash(r.location)}</td>
        <td style="vertical-align:top;white-space:nowrap;">${dna_dash(r.donated_date)}</td>
        <td style="vertical-align:top;text-align:right;white-space:nowrap;"><strong>${dna_money(r.amount)}</strong></td>
        <td style="white-space:nowrap;vertical-align:top;">
            <div class="nha-tools-menu">
                <button type="button" class="nha-menu-trigger" aria-haspopup="true" aria-expanded="false" onclick="amp_toggleMenu(this)">
                    <svg fill="currentColor" viewBox="0 0 24 24"><circle cx="12" cy="5" r="2"/><circle cx="12" cy="12" r="2"/><circle cx="12" cy="19" r="2"/></svg>
                    Actions
                </button>
                <div class="nha-tools-dropdown">
                    <button type="button" class="nha-menu-item" onclick="amp_closeMenus();dna_viewRow(${i})">
                        <svg width="13" height="13" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/><path stroke-linecap="round" stroke-linejoin="round" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/></svg>
                        View
                    </button>
                    <button type="button" class="nha-menu-item" onclick="amp_closeMenus();dna_proforma(${r.id})" title="Preview the submitted Journal Entry Voucher">
                        <svg width="13" height="13" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                        Pro-forma
                    </button>
                    <div class="nha-menu-divider"></div>
                    <button type="button" class="nha-menu-item" onclick="amp_closeMenus();dna_openModal('edit', ${r.id})">
                        <svg width="13" height="13" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/></svg>
                        Edit
                    </button>
                </div>
            </div>
        </td>
    </tr>`).join('');
}
function dna_pagination(p) {
    const { current_page = 1, last_page = 1, total = 0, per_page = DNA_PAGE_SIZE } = p;
    dna_$('dna-from').textContent  = total > 0 ? (current_page - 1) * per_page + 1 : 0;
    dna_$('dna-to').textContent    = total > 0 ? Math.min(current_page * per_page, total) : 0;
    dna_$('dna-total').textContent = total;
    const box = dna_$('dna-pagination');
    if (last_page <= 1) { box.innerHTML = ''; return; }
    const pages = [];
    for (let i = Math.max(1, current_page - 2); i <= Math.min(last_page, current_page + 2); i++) {
        pages.push(`<button class="nha-pag-btn${i === current_page ? ' active' : ''}" onclick="dna_goTo(${i})">${i}</button>`);
    }
    box.innerHTML = `<button class="nha-pag-btn${current_page === 1 ? ' disabled' : ''}" onclick="dna_goTo(${current_page - 1})">‹</button>` + pages.join('')
        + `<button class="nha-pag-btn${current_page === last_page ? ' disabled' : ''}" onclick="dna_goTo(${current_page + 1})">›</button>`;
}
function dna_goTo(p) { if (p < 1) return; dna_page = p; dna_load(); }

/* ── View ── */
async function dna_viewRow(i) {
    const r0 = dna_rows[i];
    if (!r0) return;
    window.PagePreloader?.show();
    try {
        const res  = await fetch(`${DNA_API}/donated/read?id=${encodeURIComponent(r0.id)}`, { credentials: 'same-origin', headers: amp_authHeaders() });
        const json = await res.json();
        if (!json.success) throw new Error(json.message || 'Failed to load.');
        const r = json.data;
        const kv = (k, v) => `<div><div class="dna-k">${k}</div><div class="dna-v">${v}</div></div>`;
        const docs = (r.file_attachments || []).map(a => {
            const m = a.file_meta || {}, url = m.view_url || m.link || '';
            return `<div class="dna-doc-old"><span>${amp_esc(m.document_name || 'Document')}</span>${url ? `<a href="${amp_esc(url)}" target="_blank" rel="noopener">Open</a>` : ''}</div>`;
        }).join('') || '<div class="dna-v" style="color:var(--afims-text-muted, #62657E);">No documents uploaded.</div>';
        dna_$('dna-view-title').textContent = 'Donated Asset — ' + (r.project_name || r.swa_number || '');
        dna_$('dna-view-body').innerHTML = `
            <div class="dna-vcard"><h4>Donated Asset</h4><div class="dna-grid">
                ${kv('Donation Number', dna_dash(r.swa_number))}${kv('Regional Office / District Office', dna_dash(r.requesting_office))}
                ${kv('Donation Name', dna_dash(r.project_name))}${kv('Contractor (Donor)', dna_dash(r.contractor))}
                ${kv('Location', dna_dash(r.location))}${kv('Donated Date', dna_dash(r.donated_date))}
                ${kv('Area in SQM / Units', dna_area(r.total_land_area))}${kv('TCT Number', dna_dash(r.tct_number))}
                ${kv('Acquisition Cost', '<strong>' + dna_money(r.amount) + '</strong>')}
            </div></div>
            <div class="dna-vcard"><h4>Documents</h4>${docs}</div>`;
        dna_$('dna-view-overlay').classList.add('open');
    } catch (e) {
        amp_toast(e.message, 'error');
    } finally {
        window.PagePreloader?.hide();
    }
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
/* ── Pro-forma: a read-only preview of the JEV that was created when the asset was saved (it is already submitted: nothing to submit here) ── */
async function dna_proforma(id) {
    window.PagePreloader?.show();
    try {
        const res  = await fetch(`${DNA_API}/donated/read?id=${encodeURIComponent(id)}`, { credentials: 'same-origin', headers: amp_authHeaders() });
        const json = await res.json();
        if (!json.success) throw new Error(json.message || 'Failed to load.');
        const r = json.data;
        if (!r.transfer_jev_id) throw new Error('This donated asset has no Journal Entry Voucher.');
        const jr = await fetch(DNA_BASE + '/voucher/journal-entry/' + encodeURIComponent(r.transfer_jev_id), { credentials: 'same-origin', headers: amp_authHeaders() });
        const jj = await jr.json();
        if (!jj.success) throw new Error(jj.message || 'The Journal Entry Voucher could not be loaded.');
        const j = jj.data, lines = j.lines || [];
        const td = lines.reduce((a, l) => a + Number(l.debit || 0), 0), tc = lines.reduce((a, l) => a + Number(l.credit || 0), 0);
        const kv = (k, v) => `<div><div class="dna-k">${k}</div><div class="dna-v">${v}</div></div>`;
        const status = String(j.jev_status || r.jev_status || '').replace(/_/g, ' ');
        dna_pfPrint = {
            rfa_number: '',
            lines: lines.map(l => ({ account_title: l.account_title || '', account_code: l.account_code, debit: l.debit, credit: l.credit })),
            particulars: (j.particulars || '').trim() || ('Pro-forma JEV — Donated Asset No. ' + r.swa_number),
            jev_number: j.jev_no || r.transfer_jev_no, jev_date: String(j.jev_date || '').slice(0, 10),
        };
        dna_$('dna-pf-title').textContent = 'Pro-forma JEV — ' + (r.swa_number || '');
        dna_$('dna-pf-body').innerHTML = dna_pfReadonly({ ...j, jev_status: j.jev_status || r.jev_status }, r.transfer_jev_no);
        dna_$('dna-pf-overlay').classList.add('open');
    } catch (e) {
        amp_toast(e.message, 'error');
    } finally {
        window.PagePreloader?.hide();
    }
}

/* ── Add / Edit modal ── */
async function dna_loadOptions() {
    if (dna_opts) return;
    const res  = await fetch(`${DNA_API}/donated/options`, { credentials: 'same-origin', headers: amp_authHeaders() });
    const json = await res.json();
    if (!json.success) throw new Error(json.message || 'Failed to load the form options.');
    dna_opts = json.data;
    dna_fcData['dna-rc']   = dna_opts.offices.map(o => ({ value: o.value, label: o.label }));
    dna_fcData['dna-book'] = dna_opts.books.map(b => ({ value: b.value, label: b.label }));
    dna_filterAccounts();
}
function dna_showErr(msg) { const e = dna_$('dna-err'); e.textContent = msg || ''; e.style.display = msg ? 'block' : 'none'; }

function dna_addDoc(name) {
    const id = ++dna_docSeq;
    const el = document.createElement('div');
    el.className = 'dna-doc';
    el.dataset.id = id;
    el.innerHTML = `<input type="text" class="amp-input dna-doc-name" maxlength="225" placeholder="Document name (e.g. Certification of Donation)" value="${amp_escAttr(name || '')}">
        <input type="text" class="amp-input dna-doc-url" placeholder="Link, e.g. https://drive.google.com/…">
        <button type="button" class="amp-link-danger dna-doc-del" title="Remove">&times;</button>
        <label class="dna-doc-up">or upload a file: <input type="file" class="dna-doc-file" accept=".pdf,.doc,.docx,.xls,.xlsx,.jpg,.jpeg,.png"></label>
        <div class="dna-doc-state"></div>`;
    dna_$('dna-docs').appendChild(el);
    const state = el.querySelector('.dna-doc-state'), file = el.querySelector('.dna-doc-file'), nameEl = el.querySelector('.dna-doc-name'), urlEl = el.querySelector('.dna-doc-url');
    const say = (t, cls) => { state.textContent = t; state.className = 'dna-doc-state' + (cls ? ' ' + cls : ''); };
    el.querySelector('.dna-doc-del').addEventListener('click', () => { el.remove(); dna_preview(''); });
    urlEl.addEventListener('input', () => {                    // a typed link is used when no file is chosen
        if (file.files[0]) return;
        const u = urlEl.value.trim();
        el.dataset.link = /^https?:\/\//i.test(u) ? u : '';
        say(u && !el.dataset.link ? 'The link must start with http:// or https://' : (u ? 'Link will be saved.' : ''), u && !el.dataset.link ? 'bad' : (u ? 'ok' : ''));
        if (el.dataset.link) dna_preview(u, nameEl.value);
    });
    file.addEventListener('change', async () => {
        el.dataset.link = '';
        const f = file.files[0];
        if (!f) { say(''); return; }
        urlEl.value = '';
        dna_preview(URL.createObjectURL(f), f.name, f.name.split('.').pop());   // preview the chosen file straight away
        if (f.size > 25 * 1024 * 1024) { say('That file is over the 25 MB limit.', 'bad'); file.value = ''; return; }
        if (!nameEl.value.trim()) nameEl.value = f.name.replace(/\.[^.]+$/, '');
        say('Uploading…');
        file.disabled = true;
        try {
            const fd = new FormData();
            fd.append('file', f);
            const res  = await fetch(`${DNA_BASE}/upload/file`, { method: 'POST', credentials: 'same-origin', headers: amp_authHeaders(), body: fd });
            const json = await res.json();
            if (!res.ok || !json.success) throw new Error(json.message || 'Upload failed.');
            el.dataset.link = json.link;
            say('Uploaded: ' + f.name, 'ok');
        } catch (e) {
            const noStore = /not configured|not available on this server/i.test(e.message || '');
            say(noStore ? 'File storage is not set up on this server (DO_SPACES_KEY / DO_SPACES_SECRET in .env). Paste a link to the document below instead.' : (e.message || 'Upload failed.'), 'bad');
            file.value = '';
            if (noStore) urlEl.focus();
        } finally {
            file.disabled = false;
        }
    });
    return el;
}

async function dna_openModal(mode, id = null) {
    window.PagePreloader?.show();
    try {
        await dna_loadOptions();
        dna_showErr('');
        dna_editId = mode === 'edit' ? id : null;
        dna_editRow = null;
        dna_$('dna-form').reset();
        dna_fcSet('dna-rc', ''); dna_fcSet('dna-acct', ''); dna_fcSet('dna-book', ''); dna_$('dna-ents').innerHTML = ''; dna_filterAccounts(); dna_partTouched = false;
        dna_$('dna-docs').innerHTML = '';
        dna_$('dna-docs-old').innerHTML = '';
        dna_preview('');
        dna_$('dna-date').max = new Date().toISOString().slice(0, 10);
        dna_$('dna-title').textContent = mode === 'edit' ? 'Edit Donated Asset' : 'Add Donated Asset';
        dna_$('dna-save').textContent = mode === 'edit' ? 'Save Changes' : 'Save';
        let locked = false;
        if (mode === 'edit') {
            const res  = await fetch(`${DNA_API}/donated/read?id=${encodeURIComponent(id)}`, { credentials: 'same-origin', headers: amp_authHeaders() });
            const json = await res.json();
            if (!json.success) throw new Error(json.message || 'Failed to load.');
            const r = dna_editRow = json.data;
                dna_$('dna-desc').value = r.project_name || '';
            dna_$('dna-contractor').value = r.contractor || '';
            dna_fcSet('dna-rc', r.rc_id || '');
            dna_$('dna-loc').value = r.location || '';
            dna_$('dna-date').value = r.donated_date || '';
            dna_$('dna-area').value = r.total_land_area ? amp_fmtMoney(r.total_land_area) : '';
            dna_$('dna-tct').value = r.tct_number || '';
            dna_fcSet('dna-acct', r.account_code || '');
            dna_$('dna-amt').value = r.amount ? amp_fmtMoney(r.amount) : '';
            (r.entries || []).filter(x => !(x.account_code === r.account_code && Number(x.debit) > 0 && Number(x.debit) === Number(r.amount))).forEach(x => dna_addEnt({ code: x.account_code, label: x.account_code + ' - ' + (x.account_title || ''), debit: Number(x.debit), credit: Number(x.credit) }));   // the other rows as saved
            locked = !!r.submitted;                                   // once its JEV was submitted the account, amount and office no longer change
            dna_$('dna-docs-old').innerHTML = (r.file_attachments || []).map((a, k) => {
                const m = a.file_meta || {}, url = m.view_url || m.link || '';
                return `<div class="dna-doc-old"><span>${amp_esc(m.document_name || 'Document')}</span><span>${url ? `<button type="button" class="dna-pv" data-k="${k}">Preview</button><a href="${amp_esc(url)}" target="_blank" rel="noopener">Open</a>` : ''}</span></div>`;
            }).join('');
            dna_$('dna-docs-old').querySelectorAll('.dna-pv').forEach(b => b.addEventListener('click', () => {
                const m = (r.file_attachments[Number(b.dataset.k)] || {}).file_meta || {};
                dna_preview(m.view_url || m.link, m.document_name, dna_ext(m.link) || dna_ext(m.view_url));
            }));
            const first = (r.file_attachments || [])[0]?.file_meta;
            if (first) dna_preview(first.view_url || first.link, first.document_name, dna_ext(first.link) || dna_ext(first.view_url));
        } else {
            dna_addDoc('Certification of Donation');
        }
        dna_fcDisable('dna-rc', locked); dna_fcDisable('dna-acct', locked); dna_$('dna-amt').disabled = locked; dna_$('dna-amt-c').disabled = locked;
        if (mode !== 'edit') dna_addEnt({ code: DNA_CREDIT_DEFAULT.code, label: DNA_CREDIT_DEFAULT.label, follow: true });   // the credit, pre-filled: 4-04-02-020 Donations in Kind (the user may change it or add rows)
        dna_$('dna-acc-section').style.display = mode === 'edit' ? 'none' : '';      // a saved asset was submitted with its JEV: only the details can be edited, the accounting entries are not shown
        dna_$('dna-add-ent').hidden = mode === 'edit';                                            // the JEV (its entries) is created when the asset is added
        document.querySelectorAll('#dna-ents .dna-ent-row').forEach(el => { el.querySelectorAll('input').forEach(i => { i.disabled = mode === 'edit'; }); el.querySelector('.dna-e-del').hidden = mode === 'edit'; });
        dna_$('dna-book-row').hidden = mode === 'edit';                  // the JEV (and its book) is created when the asset is added
        dna_fcDisable('dna-book', mode === 'edit');
        dna_recalc();
        dna_$('dna-overlay').classList.add('open');
        dna_$('dna-desc').focus();
    } catch (e) {
        amp_toast(e.message, 'error');
    } finally {
        window.PagePreloader?.hide();
    }
}
function dna_closeModal() { dna_$('dna-overlay').classList.remove('open'); }

async function dna_save(ev) {
    ev.preventDefault();
    const v = k => dna_$(k).value.trim();
    const req = [['dna-desc', 'the Donation Name'], ['dna-contractor', 'the Contractor (the donor)'], ['dna-rc', 'Regional Office/District Office'], ['dna-loc', 'Location'], ['dna-date', 'Donated Date'], ['dna-area', 'Area in SQM / Units'], ['dna-book', 'the Book of Accounts'], ['dna-acct', 'the fixed-asset account'], ['dna-amt', 'the amount']];
    for (const [k, label] of req) { if (!v(k) && !dna_$(k).disabled) { dna_showErr('Please ' + (['dna-rc', 'dna-acct', 'dna-book'].includes(k) ? 'choose ' : 'enter ') + label + '.'); (dna_$(k).type === 'hidden' ? dna_$(k).closest('.dna-fc').querySelector('.dna-fc-text') : dna_$(k)).focus(); return; } }
    const docs = [...document.querySelectorAll('#dna-docs .dna-doc')].map(el => ({ name: el.querySelector('.dna-doc-name').value.trim(), link: el.dataset.link || '', hasFile: !!el.querySelector('.dna-doc-file').files[0], typed: el.querySelector('.dna-doc-url').value.trim() }));
    if (docs.some(d => d.typed && !d.hasFile && !d.link)) { dna_showErr('A document link must start with http:// or https://.'); return; }
    if (docs.some(d => d.hasFile && !d.link)) { dna_showErr('A document is still uploading or failed to upload — wait, or remove it.'); return; }
    if (docs.some(d => d.link && !d.name)) { dna_showErr('Enter the name of each uploaded document.'); return; }
    const files = docs.filter(d => d.link).map(d => ({ document_name: d.name, link: d.link }));
    const hadDocs = dna_editRow && (dna_editRow.file_attachments || []).length > 0;
    if (!files.length && !hadDocs) { dna_showErr('Upload the Certification of Donation.'); return; }
    if (!dna_editId) {                                       // the entries of a new asset (a saved asset's entries are locked)
        const rows = [...document.querySelectorAll('#dna-ents .dna-ent-row')];
        if (!rows.length) { dna_showErr('Add the credit entry (for example 4-04-02-020 Donations in Kind).'); return; }
        for (const el of rows) {
            if (dna_isPermanent(el.querySelector('.dna-e-code').value)) { dna_showErr(DNA_ONE_PERMANENT); el.querySelector('.dna-fc-text').focus(); return; }
            if (!el.querySelector('.dna-e-code').value) { dna_showErr('Choose an account for every accounting entry.'); el.querySelector('.dna-fc-text').focus(); return; }
            if (!(dna_num(el.querySelector('.dna-e-debit').value) > 0 || dna_num(el.querySelector('.dna-e-credit').value) > 0)) { dna_showErr('Enter a debit or a credit amount for every accounting entry.'); return; }
        }
        if (dna_num(dna_$('dna-amt-c').value) > 0) { dna_showErr('The permanent fixed-asset account is the donated asset, so it must be a debit: enter its amount in the Debit column and put the credits in the other rows.'); dna_$('dna-amt-c').focus(); return; }
        if (!dna_isPermanent(dna_$('dna-acct').value)) { dna_showErr('The first accounting entry must be a permanent fixed-asset account (the donated asset).'); return; }
        if (!dna_recalc()) { dna_showErr('The accounting entries are not balanced — total debit and total credit must be equal.'); return; }
    }
    dna_showErr('');
    const body = {
        description: v('dna-desc'), contractor: v('dna-contractor'), location: v('dna-loc'), total_land_area: amp_unfmt(v('dna-area')), tct_number: v('dna-tct'),
        donated_date: v('dna-date'), rc_id: dna_$('dna-rc').value, entries: dna_entries(),
    };
    const btn = dna_$('dna-save');
    btn.disabled = true;
    window.PagePreloader?.show();
    try {
        const edit = !!dna_editId;
        const post = (url, method, data) => fetch(url, { method, credentials: 'same-origin', headers: amp_authHeaders({ 'Content-Type': 'application/json' }), body: JSON.stringify(data) }).then(async r => ({ ok: r.ok, json: await r.json() }));
        let id = dna_editId, json;
        if (!edit) {
            // ADD: the documents are saved first (their batch goes with the asset and its JEV), then the asset — which creates the JEV and sends it for approval at once
            const up = await post(`${DNA_BASE}/upload/multi-upload`, 'POST', { file_data: files });
            if (!up.ok || !up.json.success || !up.json.multiple_node_id) { dna_showErr('The documents could not be saved: ' + (up.json.message || 'error')); return; }
            const r = await post(`${DNA_API}/donated/add`, 'POST', { ...body, book_id: dna_$('dna-book').value, particulars: v('dna-part'), multiple_node_id: up.json.multiple_node_id });
            json = r.json;
            if (!json.success) { dna_showErr(json.message || 'Failed to save.'); return; }
        } else {
            const r = await post(`${DNA_API}/donated/update?id=${encodeURIComponent(id)}`, 'PUT', body);
            json = r.json;
            if (!json.success) { dna_showErr(json.message || 'Failed to save.'); return; }
            if (files.length) {                                       // more documents: added to the asset's own document batch
                const up = await post(`${DNA_API}/donated/documents?id=${encodeURIComponent(id)}`, 'POST', { file_data: files });
                if (!up.ok || !up.json.success) { dna_showErr('The changes were saved but the new documents could not be saved: ' + (up.json.message || 'error') + ' Choose the files again and press Save.'); return; }
            }
        }
        dna_closeModal();
        amp_toast(json.message || 'Saved.', 'success');
        dna_loaded = false; dna_page = edit ? dna_page : 1;
        dna_showView('dna');
        dna_load();
    } catch (e) {
        dna_showErr(e.message);
    } finally {
        btn.disabled = false;
        window.PagePreloader?.hide();
    }
}
/* ── wiring ── */
(function () {
    const run = () => {
        if (new URLSearchParams(window.location.search).get('sub') === 'donated') dna_showView('dna');    // back on the Donated Assets list after a reload
        if (dna_$('dna-fc-rc')) { dna_fcBuild('dna-fc-rc', 'dna-rc'); dna_fcBuild('dna-fc-acct', 'dna-acct'); dna_fcBuild('dna-fc-book', 'dna-book'); dna_$('dna-book').onchange = dna_filterAccounts; }
        dna_$('dna-modal-close')?.addEventListener('click', dna_closeModal);
        dna_$('dna-cancel')?.addEventListener('click', dna_closeModal);
        dna_$('dna-form')?.addEventListener('submit', dna_save);
        dna_$('dna-add-doc')?.addEventListener('click', () => dna_addDoc(''));
        dna_$('dna-amt')?.addEventListener('input', e => { e.target.value = amp_liveFmt(e.target.value, true); if (e.target.value) dna_$('dna-amt-c').value = ''; dna_mirror(); dna_recalc(); });
        dna_$('dna-amt-c')?.addEventListener('input', e => { e.target.value = amp_liveFmt(e.target.value, true); if (e.target.value) dna_$('dna-amt').value = ''; dna_mirror(); dna_recalc(); });
        dna_$('dna-amt-c')?.addEventListener('blur', e => { if (e.target.value) e.target.value = amp_fmtMoney(amp_unfmt(e.target.value)); dna_mirror(); dna_recalc(); });
        dna_$('dna-amt')?.addEventListener('blur', e => { if (e.target.value) e.target.value = amp_fmtMoney(amp_unfmt(e.target.value)); dna_mirror(); dna_recalc(); });
        ['dna-desc', 'dna-contractor'].forEach(id => dna_$(id)?.addEventListener('input', dna_autoPart));
        dna_$('dna-part')?.addEventListener('input', () => { dna_partTouched = true; });
        dna_$('dna-add-ent')?.addEventListener('click', () => { const el = dna_addEnt({}); el.querySelector('.dna-fc-text').focus(); });
        dna_$('dna-area')?.addEventListener('input', e => { e.target.value = amp_liveFmt(e.target.value, true); });
        dna_$('dna-area')?.addEventListener('blur', e => { if (e.target.value) e.target.value = amp_fmtMoney(amp_unfmt(e.target.value)); });
        ['dna-view-close', 'dna-view-close2'].forEach(id => dna_$(id)?.addEventListener('click', () => dna_$('dna-view-overlay').classList.remove('open')));
        ['dna-pf-close', 'dna-pf-close2'].forEach(id => dna_$(id)?.addEventListener('click', () => dna_$('dna-pf-overlay').classList.remove('open')));
        dna_$('dna-pf-print')?.addEventListener('click', () => {      // Print JEV → the shared print preview, like the Infrastructure pro-forma
            if (!dna_pfPrint || typeof prp_open !== 'function') return;
            prp_open(dna_pfPrint, { type: 'JEV' });
            dna_$('dna-pf-overlay').classList.remove('open');            // the print preview takes over
        });
        dna_$('dna-pf-overlay')?.addEventListener('click', e => { if (e.target === dna_$('dna-pf-overlay')) dna_$('dna-pf-overlay').classList.remove('open'); });
        dna_$('dna-view-overlay')?.addEventListener('click', e => { if (e.target === dna_$('dna-view-overlay')) dna_$('dna-view-overlay').classList.remove('open'); });
        const search = dna_$('dna-filter-search'), clear = dna_$('dna-search-clear');
        search?.addEventListener('input', () => {
            clear.hidden = !search.value;
            clearTimeout(dna_timer);
            dna_timer = setTimeout(() => { dna_page = 1; dna_load(); }, 300);
        });
        clear?.addEventListener('click', () => { search.value = ''; clear.hidden = true; dna_page = 1; dna_load(); });
    };
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', run); else run();
})();
</script>
