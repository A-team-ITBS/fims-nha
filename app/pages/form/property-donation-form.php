<?php
/**
 * property-donation-form.php
 *
 * IAR Module — DELIVERIES tab → "Add Donated Asset" (property: the donated PAR items of the Property Inventory System, status SERV 4):
 *   GET /property-record/donations · GET /property-record/donation-options · POST /property-record/donation-add (PropertyRecordService::donationAdd).
 *   Pick the items of ONE office, upload the Deed of Donation, review the pro-forma JEV (debit = the PIS GL, editable; credit 4-04-02-020) → saves the
 *   property record (fims.property_records with donation_details) and creates + submits its JEV. Included from iar-module.php; uses its helpers (amp_*). Prefix: pdn_ / pdn-.
 */
$_pdn_api = $_amp_api ?? \PHPMaker2024\FIMS\Config('API.FIMS_URL');
?>
<?php include __DIR__ . '/donation-shared.php'; ?>

    <!-- ═════════ ADD DONATED ASSET (property): LEFT = the Deed of Donation (upload + preview), RIGHT = the donated items, the details and the pro-forma JEV — like the Infrastructure donated asset ═════════ -->
    <style>
        #pdn-overlay { display:none;position:fixed;inset:0;z-index:9100;box-sizing:border-box;padding:16px;background:rgba(15,32,69,.55);align-items:center;justify-content:center;overflow-y:auto; }
        #pdn-overlay.open { display:flex; }
        #pdn-card { display:flex;flex-direction:column;width:min(1560px, 98vw);max-height:92vh;overflow:hidden;background:var(--afims-surface, #FFFFFF);border-radius:14px;box-shadow:0 24px 64px rgba(0,0,0,.22);
            font-family:'IBM Plex Sans',sans-serif;font-size:14px;color:var(--afims-text, #1A1B21);animation:ampIn .18s ease; }
        #pdn-card *, #pdn-card *::before, #pdn-card *::after { box-sizing:border-box; }
        #pdn-card .amp-input { box-sizing:border-box !important;width:100% !important;max-width:100% !important;min-width:0 !important; }
        #pdn-card .amp-group > *, #pdn-card .amp-row > * { min-width:0; }
        #pdn-card .amp-row { align-items:end; }
        #pdn-header { display:flex;align-items:center;justify-content:space-between;flex-shrink:0;padding:16px 20px;background:var(--afims-heading-fill, #000E3E); }
        #pdn-close { display:flex;align-items:center;justify-content:center;width:28px;height:28px;font-size:18px;line-height:1;cursor:pointer;color:#fff;background:rgba(255,255,255,.15);border:1px solid rgba(255,255,255,.25);border-radius:6px;opacity:.85; }
        #pdn-close:hover { opacity:1; }
        #pdn-err { display:none;margin:16px 22px 0;padding:8px 12px;font-size:12px;line-height:1.5;color:var(--afims-danger, #DC3545);background:var(--afims-danger-soft, #FAE1E3);border:1px solid color-mix(in srgb, var(--afims-danger, #DC3545) 25%, transparent);border-radius:8px; }
        #pdn-form { display:flex;flex-direction:column;min-height:0;flex:1; }
        #pdn-body { flex:1;overflow:hidden;display:grid;grid-template-columns:minmax(0,5fr) minmax(0,6fr);min-height:0; }
        #pdn-left { overflow-y:auto;padding:18px 22px;border-right:1px solid var(--afims-border, #E4ECF2);background:var(--afims-surface-subtle, #F4F7FA); }
        #pdn-right { overflow-y:auto;padding:18px 22px; }
        #pdn-preview { display:flex;align-items:center;justify-content:center;min-height:300px;height:52vh;margin-top:14px;border:1px dashed var(--afims-border-strong, #C9D3DE);border-radius:10px;background:var(--afims-surface, #FFFFFF);overflow:hidden;text-align:center;font-size:13px;color:var(--afims-text-muted, #62657E); }
        #pdn-preview img { max-width:100%;max-height:100%;object-fit:contain; }
        #pdn-preview iframe { width:100%;height:100%;border:0; }
        #pdn-preview .pdn-pv-msg { padding:20px; }
        #pdn-footer { display:flex;align-items:center;justify-content:flex-end;gap:8px;flex-shrink:0;padding:14px 20px;background:var(--afims-surface, #FFFFFF);border-top:1px solid var(--afims-border, #E4ECF2); }
        #pdn-footer .amp-btn { height:38px;padding:0 22px;border-radius:8px;border:1px solid var(--afims-border, #E4ECF2);font-size:13px;font-weight:600;font-family:'IBM Plex Sans',sans-serif;cursor:pointer; }
        #pdn-footer .amp-btn:disabled { opacity:.5;cursor:not-allowed; }
        #pdn-footer .amp-btn-ghost { background:var(--afims-surface, #FFFFFF);color:var(--afims-text, #1A1B21); }
        #pdn-footer .amp-btn-navy { background:var(--afims-heading-fill, #000E3E);border-color:var(--afims-heading-fill, #000E3E);color:#fff; }
        @media (max-width:900px) { #pdn-body { grid-template-columns:minmax(0,1fr);overflow-y:auto; } #pdn-left { border-right:0;border-bottom:1px solid var(--afims-border, #E4ECF2); } #pdn-preview { height:300px; } }
        #pdn-card .pdn-doc { display:grid;grid-template-columns:minmax(0,1fr) minmax(0,1.2fr);gap:8px 10px;align-items:center;margin-bottom:6px; }
        #pdn-card .pdn-doc-up { grid-column:1 / -1;font-size:12px;color:var(--afims-text-secondary, #5B5E73); }
        #pdn-card .pdn-doc-up input { font-size:12px;margin-left:6px; }
        #pdn-pf-section[hidden], #pdn-assets-section[hidden] { display:none !important; }
        #pdn-card .pdn-asset { border:1px solid var(--afims-border, #E4ECF2);border-radius:10px;padding:12px 14px;margin-bottom:12px;background:var(--afims-surface, #fff); }
        #pdn-card .pdn-asset-h { display:flex;align-items:center;justify-content:space-between;gap:10px;margin-bottom:10px;font-size:13px; }
        #pdn-card .pdn-asset .amp-row { margin-bottom:10px; }
        #pdn-card .pdn-asset input[readonly] { background:var(--afims-surface-subtle, #F4F7FA);color:var(--afims-text-secondary, #5B5E73); }
        /* the items list and the pro-forma rows */
        #pdn-card .pdn-list { max-height:260px;overflow:auto;border:1px solid var(--afims-border, #E4ECF2);border-radius:8px; }
        #pdn-card table { width:100%;border-collapse:collapse;font-size:12px; }
        #pdn-card th { position:sticky;top:0;background:var(--afims-heading-fill, #000E3E);color:#fff;padding:8px;text-align:left;font-weight:600; }
        #pdn-card td { padding:7px 8px;border-top:1px solid var(--afims-border, #E4ECF2);vertical-align:top; }
        #pdn-card .pdn-list td:first-child, #pdn-card .pdn-list th:first-child { text-align:center;vertical-align:middle; }
        #pdn-card .pdn-list td { overflow-wrap:anywhere;word-break:break-word; }
        #pdn-card .pdn-list td:nth-child(3) { max-width:320px; }   /* the item description wraps inside its column */
        /* the Donated Assets list (Deliveries tab) and the View window: a long text wraps, no column grows without limit */
        #pdn-pane .nha-tbl td { overflow-wrap:anywhere;word-break:break-word; }
        #pdn-pane .nha-tbl td:nth-child(3) { white-space:normal;max-width:380px; }
        #pdn-pane .nha-tbl td:nth-child(4), #pdn-pane .nha-tbl td:nth-child(5) { white-space:normal;max-width:240px; }
        #pdn-view-overlay .nha-tbl td { white-space:normal;overflow-wrap:anywhere;word-break:break-word;max-width:380px; }
        #pdn-card .pdn-pick { pointer-events:none;accent-color:var(--afims-primary, #0035A9); }
        #pdn-card tbody tr[data-r] { cursor:pointer; }
        #pdn-card tbody tr[data-r]:hover td { background:var(--afims-surface-subtle, #F4F7FA); }
        #pdn-card tbody tr.pdn-on td, #pdn-card tr.pdn-on td { background:var(--afims-primary-soft, #E6EBF6); }
        #pdn-card .pdn-r { text-align:right;white-space:nowrap; }
        #pdn-card .pdn-msg { margin:8px 0;font-size:12px;font-weight:600;color:var(--afims-danger, #DC3545);min-height:16px; }
        #pdn-card .amp-jev { --amp-jev-cols:minmax(0,2.2fr) minmax(0,1.5fr) minmax(0,1.5fr); }
        #pdn-card .amp-jev-row .amp-jev-amt > span:first-child { min-width:10px; }
        #pdn-card .amp-row.pdn-full, #pdn-card .amp-row.dna-full { display:grid;grid-template-columns:minmax(0,1fr); }
        #pdn-card .pdn-e-del { flex:none; }
        #pdn-card .amp-pf-row .amp-jev-c1 .pdn-fc { flex:1;min-width:0; }
        #pdn-card .pdn-fc { position:relative; }
        #pdn-card .pdn-fc-list { display:none;position:absolute;z-index:70;top:calc(100% + 4px);left:0;min-width:100%;max-height:240px;overflow:auto;background:var(--afims-surface, #fff);border:1px solid var(--afims-border, #d1d5db);border-radius:8px;box-shadow:0 8px 24px rgba(0,0,0,.14); }
        #pdn-card .pdn-fc.open .pdn-fc-list { display:block; }
        #pdn-card .pdn-fc-opt { padding:7px 12px;font-size:13px;cursor:pointer; }
        #pdn-card .pdn-fc-opt:hover { background:var(--afims-surface-subtle, #F4F7FA); }
        #pdn-card .pdn-state { font-size:12px;margin-top:4px;color:var(--afims-text-secondary, #5B5E73); }
        #pdn-card .pdn-state.ok { color:#166534; } #pdn-card .pdn-state.bad { color:var(--afims-danger, #DC3545); }
    </style>
    <div id="pdn-overlay">
        <div id="pdn-card">
            <div id="pdn-header">
                <h3 class="amp-hdr-title">Add Donated Asset</h3>
                <button type="button" id="pdn-close" aria-label="Close">&times;</button>
            </div>
            <div id="pdn-err"></div>
            <form id="pdn-form" autocomplete="off" onsubmit="return false;">
                <div id="pdn-body">
                    <!-- LEFT: the Deed of Donation — choose a file or paste a link — and its preview -->
                    <div id="pdn-left">
                        <div class="amp-section" style="margin-bottom:0;">
                            <h4 class="amp-section-header">Deed of Donation <span class="opt">(required)</span></h4>
                            <div class="pdn-doc">
                                <input type="text" class="amp-input" id="pdn-docname" maxlength="225" value="Deed of Donation" placeholder="Document name (e.g. Deed of Donation)">
                                <input type="text" class="amp-input" id="pdn-doclink" placeholder="Link, e.g. https://drive.google.com/…" autocomplete="off">
                                <label class="pdn-doc-up">or upload a file: <input type="file" id="pdn-docfile" accept=".pdf,.doc,.docx,.jpg,.jpeg,.png"></label>
                            </div>
                            <div class="pdn-state" id="pdn-docstate"></div>
                        </div>
                        <div id="pdn-preview"><div class="pdn-pv-msg">Choose the Deed to preview it here.</div></div>
                    </div>
                    <!-- RIGHT: the donated items, the details and the pro-forma JEV -->
                    <div id="pdn-right">
                        <div class="amp-section">
                            <h4 class="amp-section-header">Donated Items <span class="opt">(from the Property Inventory System — select ONE item)</span>
                                <span class="amp-hdr-right" id="pdn-selcount" style="font-weight:600;">0 selected</span></h4>
                            <div class="amp-row pdn-full" style="margin-bottom:8px;"><div class="amp-group">
                                <input type="text" class="amp-input" id="pdn-search" placeholder="Search PAR No., item, serial, category, office…" autocomplete="off">
                            </div></div>
                            <div class="pdn-list"><table>
                                <thead><tr><th style="width:34px;"></th><th>PAR No.</th><th>Item Description</th><th>Account</th><th class="pdn-r">Cost</th><th>Date Acquired</th></tr></thead>
                                <tbody id="pdn-tbody"></tbody>
                            </table></div>
                            <div style="display:flex;justify-content:space-between;align-items:center;margin-top:6px;font-size:12px;">
                                <span id="pdn-pageinfo"></span>
                                <span><button type="button" class="amp-add-btn" id="pdn-prev">‹ Prev</button> <button type="button" class="amp-add-btn" id="pdn-next">Next ›</button></span>
                            </div>
                        </div>

                        <!-- the picked PARs: ONE donated asset (one insert) per PAR -->
                        <div class="amp-section" id="pdn-assets-section" hidden>
                            <h4 class="amp-section-header">Donated Assets <span class="opt">(one record per PAR)</span></h4>
                            <div id="pdn-assets"></div>
                        </div>

                        <div class="amp-section" id="pdn-pf-section" hidden>
                            <h4 class="amp-section-header">Pro-forma JEV</h4>
                            <div class="amp-row c2" style="margin-bottom:12px;">
                                <div class="amp-group"><label class="amp-label" for="pdn-book">Book <span class="req">*</span></label><select class="amp-input" id="pdn-book"><option value="">Select a book…</option></select></div>
                            </div>
                            <div class="amp-row pdn-full" style="margin-bottom:12px;">
                                <div class="amp-group">
                                    <label class="amp-label" for="pdn-part">Particulars <span class="opt">(optional)</span></label>
                                    <textarea class="amp-input" id="pdn-part" rows="3" maxlength="2000" placeholder="Particulars of the entry" style="resize:vertical;"></textarea>
                                </div>
                            </div>
                            <div class="amp-pf-top"><button type="button" class="amp-add-btn" id="pdn-add-ent">+ Add row</button></div>
                            <div class="amp-jev">
                                <div class="amp-jev-head">
                                    <div class="amp-jev-h">Account Code - Account Name</div>
                                    <div class="amp-jev-h amp-jev-ctr">Debit (₱)</div>
                                    <div class="amp-jev-h amp-jev-ctr">Credit (₱)</div>
                                </div>
                                <div id="pdn-rows"></div>
                                <div class="amp-jev-row amp-jev-total">
                                    <div class="amp-jev-c1" style="gap:10px;">Total</div>
                                    <div class="amp-jev-amt"><span>₱</span><span id="pdn-td">0.00</span></div>
                                    <div class="amp-jev-amt"><span>₱</span><span id="pdn-tc">0.00</span></div>
                                </div>
                            </div>
                            <div class="pdn-msg" id="pdn-msg"></div>
                        </div>
                    </div><!-- /#pdn-right -->
                </div>
                <div id="pdn-footer">
                    <button type="button" class="amp-btn amp-btn-ghost" id="pdn-cancel">Cancel</button>
                    <button type="button" class="amp-btn amp-btn-navy" id="pdn-save">Save</button>
                </div>
            </form>
        </div>
    </div>
    <!-- ═════════ VIEW DONATED ASSET (property) ═════════ -->
    <!-- ═════════ PRO-FORMA JEV of a donated asset: the Journal Entry Voucher it was saved with — preview only, like the Infrastructure donated asset ═════════ -->
    <div id="pdn-pf-overlay" class="nha-overlay">
        <div class="nha-modal u-modal-lg">
            <div class="nha-modal-hdr"><h3 id="pdn-pf-title">Pro-forma JEV</h3><button type="button" class="nha-modal-close" id="pdn-pf-close" aria-label="Close">&times;</button></div>
            <div class="nha-modal-body" id="pdn-pf-body"></div>
            <div class="nha-modal-foot">
                <button type="button" class="nha-btn nha-btn-ghost" id="pdn-pf-close2">Close</button>
                <button type="button" class="nha-btn nha-btn-primary" id="pdn-pf-print" title="Print preview of this Journal Entry Voucher">Print JEV</button>
            </div>
        </div>
    </div>

    <div id="pdn-view-overlay" class="nha-overlay">
        <div class="nha-modal u-modal-xl">
            <div class="nha-modal-hdr"><h3 class="nha-modal-title" id="pdn-view-title">Donated Asset</h3><button type="button" class="nha-modal-close" id="pdn-view-close" aria-label="Close">&times;</button></div>
            <div class="nha-modal-body" id="pdn-view-body"></div>
            <div class="nha-modal-foot"><button type="button" class="nha-btn nha-btn-secondary" id="pdn-view-close2" style="font-size:12px;">Close</button></div>
        </div>
    </div>
<script>
/* ══════════════════════════════════════════════════════════════
   ADD DONATED ASSET   prefix: pdn_   (GET /property-record/donations, /donation-options · POST /donation-add)
   The PIS donations (SERV 4, PAR) → pick the items of ONE office → the Deed of Donation → pro-forma JEV (debit = the PIS GL, editable; credit 4-04-02-020).
═══════════════════════════════════════════════════════════════ */
const PDN_BASE = '<?php echo $_pdn_api; ?>';
const PDN_API = PDN_BASE + '/property-record';
const pdn_$ = id => document.getElementById(id);
function pdn_esc(t) { if (t === null || t === undefined || t === '') return ''; const d = document.createElement('div'); d.textContent = t; return d.innerHTML.replace(/"/g, '&quot;'); }
const pdn_dash = v => (v === null || v === undefined || String(v).trim() === '') ? '—' : pdn_esc(v);
function pdn_date(v) { if (!v) return '—'; const d = new Date(String(v).slice(0, 10) + 'T00:00:00'); return isNaN(d) ? pdn_esc(v) : d.toLocaleDateString('en-PH', { year: 'numeric', month: 'short', day: 'numeric' }); }
const pdn_sel = new Map();               // inv_id → the item picked (kept over pages)
let pdn_rows = [], pdn_page = 1, pdn_last = 1, pdn_opts = null, pdn_timer = null, pdn_partTouched = false, pdn_titles = {};
const pdn_edit = new Map();   // inv_id → what the user may edit of an asset { description, rc_id, department }
let pdn_accSel = {}, pdn_creditCode = '4-04-02-020';   // pdn_accSel: PIS GL → the debit account chosen
const pdn_n = v => Number(v || 0).toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
const pdn_say = (m) => { const e = pdn_$('pdn-err'); e.textContent = m || ''; e.style.display = m ? 'block' : 'none'; if (m) e.scrollIntoView({ block: 'nearest' }); };   // the error bar under the header, like the Infrastructure donated form

async function pdn_get(url) {
    const r = await fetch(url, { credentials: 'same-origin', headers: amp_authHeaders() });
    return r.json();
}
async function pdn_load() {
    const q = encodeURIComponent(pdn_$('pdn-search').value.trim());
    pdn_$('pdn-tbody').innerHTML = '<tr><td colspan="10" style="padding:18px;text-align:center;">Loading the donations…</td></tr>';
    try {
        const j = await pdn_get(`${PDN_API}/donations?search=${q}&page=${pdn_page}&limit=10`);
        if (!j.success) throw new Error(j.message || 'Failed to load the donations.');
        pdn_rows = j.data || [];
        pdn_last = j.pagination.last_page; pdn_page = j.pagination.current_page;
        pdn_$('pdn-pageinfo').textContent = j.pagination.total + ' donated item(s) — page ' + pdn_page + ' of ' + pdn_last;
        pdn_renderList();
    } catch (e) {
        pdn_$('pdn-tbody').innerHTML = '<tr><td colspan="10" style="padding:18px;text-align:center;color:#DC3545;">' + pdn_esc(e.message) + '</td></tr>';
    }
}
function pdn_renderList() {
    const body = pdn_$('pdn-tbody');
    if (!pdn_rows.length) { body.innerHTML = '<tr><td colspan="6" style="padding:18px;text-align:center;">No donated items found.</td></tr>'; return; }
    body.innerHTML = pdn_rows.map((r, i) => `<tr data-r="${i}" class="${pdn_sel.has(r.inv_id) ? 'pdn-on' : ''}">
        <td><input type="radio" name="pdn-pick" class="pdn-pick" tabindex="-1" ${pdn_sel.has(r.inv_id) ? 'checked' : ''}></td>
        <td>${pdn_dash(r.property_no)}</td>
        <td>${pdn_dash(pdn_desc(r))}</td>
        <td>${pdn_dash(r.gl_code)}<br><span style="color:var(--afims-text-muted, #62657E);">${pdn_esc(r.category)}</span></td>
        <td class="pdn-r">${pdn_n(r.cost)}</td>
        <td style="white-space:nowrap;">${pdn_date(r.date_acquired)}</td></tr>`).join('');
    body.querySelectorAll('tr[data-r]').forEach(tr => tr.addEventListener('click', () => pdn_toggle(Number(tr.dataset.r), tr)));   // a click on the row selects / unselects it
}
/* the item description as the PIS has it: model + item */
const pdn_desc = r => pdn_noSerial([r.model_no && r.model_no !== 'N/A' && r.model_no !== '0' ? r.model_no : '', r.description].filter(Boolean).join(' '), r.serial_no);
/* the description WITHOUT its serial number ("DELL CPU SNo. CNKY132" → "DELL CPU"): only the description is saved there, the serial no. is its own field */
function pdn_noSerial(desc, serial) {
    let d = String(desc || '').trim();
    const sn = String(serial || '').trim();
    if (sn && !/^(n\/?a|0)$/i.test(sn)) {
        const esc = sn.replace(/[.*+?^${}()|[\]\\\/]/g, '\\$&');
        d = d.replace(new RegExp('[\\s,;(\\[-]*(?:(?:S\\/?N|SNo|Serial\\s*(?:No|Number)?)\\.?\\s*[:#]?\\s*)?' + esc + '[\\s)\\]]*', 'i'), ' ').trim();
    }
    d = d.replace(/[\s,;(\[-]*(?:S\/N|SNo|Serial\s*(?:No|Number)?)\.?\s*[:#]?\s*[A-Z0-9-]+[\s)\]]*$/i, '').replace(/\s+/g, ' ').replace(/^[\s,;-]+|[\s,;-]+$/g, '');
    return d || String(desc || '').trim();
}
function pdn_toggle(i, tr) {
    const r = pdn_rows[i];
    const was = pdn_sel.has(r.inv_id);
    pdn_sel.clear(); pdn_edit.clear();   // ONE item at a time: choosing another replaces it
    if (!was) { pdn_sel.set(r.inv_id, r); pdn_edit.set(r.inv_id, { description: pdn_desc(r), rc_id: r.rc_id || '', department: r.procured_by_dept_description || '' }); }
    pdn_renderList();
    pdn_refresh();
}
const pdn_items = () => [...pdn_sel.values()];
/* ── the pro-forma rows (like the Infrastructure donated form): the debit rows come from the PIS GL of the picked items (account editable), the credit row = 4-04-02-020 Donations in Kind
   (follows the total until edited), "+ Add row" adds any other entry ── */
const pdn_debitOk = c => !!pdn_opts && pdn_opts.debit_accounts.some(a => a.account_code === c);   // the debit accounts: the 10 property accounts only
const pdn_label = c => c ? c + (pdn_titles[c] ? ' - ' + pdn_titles[c] : '') : '';
const pdn_num = v => parseFloat(amp_unfmt(v)) || 0;
/* a row of the pro-forma, editable like the Infrastructure one: the account, a debit OR a credit amount. 'pis' = a debit row filled from the PIS GL (the account among the 10 property accounts),
   'credit' = 4-04-02-020 Donations in Kind (follows the total debit until edited), 'extra' = a row the user added */
function pdn_row(e) {   // e = { code, debit, credit, kind: 'pis' | 'credit' | 'extra', gl?, follow? }
    const el = document.createElement('div');
    el.className = 'amp-jev-row amp-pf-row pdn-jev';
    el.dataset.kind = e.kind; if (e.gl) el.dataset.gl = e.gl; if (e.follow) el.dataset.follow = '1';
    el.innerHTML = `<div class="amp-jev-c1"><div class="pdn-fc"><input type="text" class="amp-input pdn-acct" autocomplete="off" placeholder="Search an account…" value="${pdn_esc(pdn_label(e.code))}" data-code="${pdn_esc(e.code || '')}"><div class="pdn-fc-list"></div></div>`
        + (e.kind === 'extra' ? '<button type="button" class="amp-link-danger amp-pf-del pdn-e-del" title="Remove row">&times;</button>' : '') + '</div>'
        + `<div class="amp-jev-amt"><span>₱</span><input type="text" inputmode="decimal" class="amp-input amp-num pdn-e-debit" placeholder="0.00" value="${Number(e.debit) > 0 ? amp_fmtMoney(e.debit) : ''}"></div>`
        + `<div class="amp-jev-amt"><span>₱</span><input type="text" inputmode="decimal" class="amp-input amp-num pdn-e-credit" placeholder="0.00" value="${Number(e.credit) > 0 ? amp_fmtMoney(e.credit) : ''}"></div>`;
    const deb = el.querySelector('.pdn-e-debit'), cre = el.querySelector('.pdn-e-credit');
    deb.addEventListener('input', () => { delete el.dataset.follow; deb.value = amp_liveFmt(deb.value, true); if (deb.value) cre.value = ''; pdn_recalc(true); });
    cre.addEventListener('input', () => { delete el.dataset.follow; cre.value = amp_liveFmt(cre.value, true); if (cre.value) deb.value = ''; pdn_recalc(true); });
    deb.addEventListener('blur', () => { if (deb.value) deb.value = amp_fmtMoney(amp_unfmt(deb.value)); });
    cre.addEventListener('blur', () => { if (cre.value) cre.value = amp_fmtMoney(amp_unfmt(cre.value)); });
    el.querySelector('.pdn-e-del')?.addEventListener('click', () => { el.remove(); pdn_recalc(true); });
    el._pick = code => { if (e.kind === 'pis') pdn_accSel[e.gl] = code; else if (e.kind === 'credit') pdn_creditCode = code; };
    pdn_acctCombo(el);
    return el;
}
/* totals, the credit that follows the total debit, the balance message; true when balanced */
function pdn_recalc(follow) {
    const cents = v => Math.round(v * 100);
    const rows = [...document.querySelectorAll('#pdn-rows .pdn-jev')];
    let d = 0, otherC = 0;
    rows.forEach(el => { d += cents(pdn_num(el.querySelector('.pdn-e-debit').value)); if (!el.dataset.follow) otherC += cents(pdn_num(el.querySelector('.pdn-e-credit').value)); });
    if (follow) rows.filter(el => el.dataset.follow).forEach(el => { const v = Math.max(0, d - otherC); el.querySelector('.pdn-e-credit').value = v > 0 ? amp_fmtMoney(v / 100) : ''; });
    let c = 0;
    rows.forEach(el => { c += cents(pdn_num(el.querySelector('.pdn-e-credit').value)); });
    const f = x => (x / 100).toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    pdn_$('pdn-td').textContent = f(d); pdn_$('pdn-tc').textContent = f(c);
    const bad = (d || c) && d !== c;
    pdn_$('pdn-msg').textContent = bad ? 'Not balanced: total debit ₱' + f(d) + ' and total credit ₱' + f(c) + ' are not equal (difference ₱' + f(Math.abs(d - c)) + ').' : '';
    return !bad;
}
const pdn_entries = () => [...document.querySelectorAll('#pdn-rows .pdn-jev')].map(el => ({ account_code: el.querySelector('.pdn-acct').dataset.code, debit: amp_unfmt(el.querySelector('.pdn-e-debit').value) || 0, credit: amp_unfmt(el.querySelector('.pdn-e-credit').value) || 0 }));
/* an asset card: the PIS values read-only (serial, cost, acquired date), the description / office / department editable */
function pdn_card(r) {
    const ed = pdn_edit.get(r.inv_id), el = document.createElement('div');
    el.className = 'pdn-asset'; el.dataset.inv = r.inv_id;
    el.innerHTML = `<div class="pdn-asset-h"><span><strong>PAR No. ${pdn_esc(r.property_no || '—')}</strong> <span style="color:var(--afims-text-muted, #62657E);">· ${pdn_esc(r.gl_code)} ${pdn_esc(r.category)}</span></span><button type="button" class="amp-link-danger pdn-x" title="Remove">&times;</button></div>
        <div class="amp-row pdn-full"><div class="amp-group"><label class="amp-label">Item Description <span class="req">*</span></label><input type="text" class="amp-input pdn-f-desc" maxlength="1000" value="${pdn_esc(ed.description)}"></div></div>
        <div class="amp-row c2">
            <div class="amp-group"><label class="amp-label">Regional Office/District Office <span class="req">*</span></label><div class="pdn-fc pdn-rcfc"><input type="text" class="amp-input pdn-f-rc" autocomplete="off" placeholder="Search an office…"><div class="pdn-fc-list"></div></div></div>
            <div class="amp-group"><label class="amp-label">Department</label><input type="text" class="amp-input pdn-f-dept" maxlength="255" value="${pdn_esc(ed.department)}"></div>
        </div>
        <div class="amp-row c3">
            <div class="amp-group"><label class="amp-label">Serial No.</label><input type="text" class="amp-input" readonly value="${pdn_esc(r.serial_no || '')}"></div>
            <div class="amp-group"><label class="amp-label">Cost</label><input type="text" class="amp-input amp-num" readonly value="${pdn_n(r.cost)}"></div>
            <div class="amp-group"><label class="amp-label">Acquired Date</label><input type="text" class="amp-input" readonly value="${pdn_esc(r.date_acquired || '')}"></div>
        </div>`;
    el.querySelector('.pdn-f-desc').addEventListener('input', e => { ed.description = e.target.value; });
    el.querySelector('.pdn-f-dept').addEventListener('input', e => { ed.department = e.target.value; pdn_autoPart(); });
    el.querySelector('.pdn-x').addEventListener('click', () => { pdn_sel.delete(r.inv_id); pdn_edit.delete(r.inv_id); pdn_renderList(); pdn_refresh(); });
    pdn_officeCombo(el.querySelector('.pdn-rcfc'), ed);
    return el;
}
/* the Regional Office/District Office of an asset: a search of the active responsibility centers */
function pdn_officeCombo(wrap, ed) {
    const input = wrap.querySelector('.pdn-f-rc'), list = wrap.querySelector('.pdn-fc-list');
    let shown = [], typing = false;
    const offices = () => (pdn_opts ? pdn_opts.offices : []);
    const sync = () => { const o = offices().find(x => String(x.value) === String(ed.rc_id)); input.value = o ? o.label : ''; };
    const render = () => {
        const q = typing ? input.value.trim().toLowerCase() : '';
        shown = offices().filter(o => !q || String(o.label).toLowerCase().includes(q));
        list.innerHTML = shown.length ? shown.slice(0, 200).map((o, i) => `<div class="pdn-fc-opt" data-i="${i}">${pdn_esc(o.label)}</div>`).join('') : '<div class="pdn-fc-opt" style="color:#6b7280;">No match</div>';
    };
    input.addEventListener('focus', () => { typing = false; input.select(); wrap.classList.add('open'); render(); });
    input.addEventListener('input', () => { typing = true; wrap.classList.add('open'); render(); });
    input.addEventListener('blur', () => { wrap.classList.remove('open'); typing = false; sync(); });
    list.addEventListener('mousedown', e => { const o = e.target.closest('.pdn-fc-opt'); if (!o || !shown[Number(o.dataset.i)]) return; e.preventDefault(); ed.rc_id = String(shown[Number(o.dataset.i)].value); wrap.classList.remove('open'); sync(); });
    sync();
}
/* the picked PARs → the asset cards and the pro-forma (debit per account, read-only; credit 4-04-02-020 Donations in Kind) */
function pdn_refresh() {
    const items = pdn_items();
    pdn_$('pdn-selcount').textContent = items.length + ' selected';
    pdn_$('pdn-pf-section').hidden = !items.length;       // the assets and the pro-forma JEV show once items are selected
    pdn_$('pdn-assets-section').hidden = !items.length;
    const cards = pdn_$('pdn-assets');
    cards.innerHTML = '';
    items.forEach(r => cards.appendChild(pdn_card(r)));
    const byGl = {};
    items.forEach(r => { byGl[r.gl_code] = (byGl[r.gl_code] || 0) + Number(r.cost || 0); });
    const box = pdn_$('pdn-rows');
    const keep = items.length ? [...box.querySelectorAll('.pdn-jev')].filter(r => r.dataset.kind !== 'pis') : [];   // the credit and the rows the user added stay
    box.innerHTML = '';
    Object.keys(byGl).forEach(gl => { if (!pdn_accSel[gl] && pdn_debitOk(gl)) pdn_accSel[gl] = gl; box.appendChild(pdn_row({ kind: 'pis', gl, code: pdn_accSel[gl] || '', debit: byGl[gl] })); });
    if (items.length && !keep.some(r => r.dataset.kind === 'credit')) keep.unshift(pdn_row({ kind: 'credit', code: pdn_creditCode, follow: true }));
    keep.forEach(r => box.appendChild(r));
    pdn_recalc(true);
    pdn_titlesFor([...Object.values(pdn_accSel), pdn_creditCode].filter(Boolean));
    pdn_autoPart();
}
async function pdn_titlesFor(codes) {
    const need = [...new Set(codes)].filter(c => !(c in pdn_titles));
    if (!need.length) return;
    try {
        const j = await pdn_get(`${PDN_API}/account-titles?codes=${encodeURIComponent(need.join(','))}`);
        need.forEach(c => { pdn_titles[c] = (j.data && j.data[c]) || ''; });
        document.querySelectorAll('#pdn-rows .pdn-acct').forEach(inp => { if (document.activeElement !== inp) inp.value = pdn_label(inp.dataset.code); });
        pdn_autoPart();
    } catch (e) { /* the codes just show without a title */ }
}
/* an account search box (any account of the chart: GET /po-dr/accounts?all=1&search=) */
function pdn_acctCombo(row) {
    const input = row.querySelector('.pdn-acct'), list = row.querySelector('.pdn-fc-list'), wrap = row.querySelector('.pdn-fc');
    let hits = [], seq = 0, timer = null, typing = false;
    const label = a => a.account_code + ' - ' + a.account_title;
    const render = () => { list.innerHTML = hits.length ? hits.map((a, i) => `<div class="pdn-fc-opt" data-i="${i}">${pdn_esc(label(a))}</div>`).join('') : '<div class="pdn-fc-opt" style="color:#6b7280;">No matching account</div>'; };
    const load = async () => {
        const mine = ++seq;
        if (row.dataset.kind === 'pis') {   // a debit row of the items: only the property accounts
            const q = typing ? input.value.trim().toLowerCase() : '';
            hits = (pdn_opts ? pdn_opts.debit_accounts : []).filter(a => !q || label(a).toLowerCase().includes(q));
            render();
            return;
        }
        try { const j = await pdn_get(`${PDN_BASE}/po-dr/accounts?all=1&search=${encodeURIComponent(typing ? input.value.trim() : '')}`); if (mine !== seq) return; hits = j.success ? (j.data || []) : []; } catch (e) { hits = []; }
        render();
    };
    const sync = () => { input.value = pdn_label(input.dataset.code); };
    input.addEventListener('focus', () => { typing = false; input.select(); wrap.classList.add('open'); render(); load(); });
    input.addEventListener('input', () => { typing = true; wrap.classList.add('open'); clearTimeout(timer); timer = setTimeout(load, 200); });
    input.addEventListener('blur', () => { wrap.classList.remove('open'); typing = false; sync(); });
    list.addEventListener('mousedown', e => {
        const o = e.target.closest('.pdn-fc-opt'); if (!o || !hits[Number(o.dataset.i)]) return;
        e.preventDefault();
        const a = hits[Number(o.dataset.i)];
        pdn_titles[a.account_code] = a.account_title;
        input.dataset.code = a.account_code; wrap.classList.remove('open'); sync(); if (row._pick) row._pick(a.account_code); pdn_autoPart();
    });
}
/* particulars: "To record receipt of donated … from … per Deed of Donation dated …, Invoice/Appraisal Ref. No. …, and Property Acknowledgement Receipt (PAR) No. …." */
function pdn_autoPart() {
    if (pdn_partTouched) return;
    const items = pdn_items();
    if (!items.length) { pdn_$('pdn-part').value = ''; return; }
    const title = s => String(s || '').toLowerCase().replace(/\b[a-z]/g, c => c.toUpperCase());
    const names = [...new Set(items.map(r => title(r.category) || 'Equipment'))].join(', ');
    const pars = [...new Set(items.map(r => r.property_no).filter(Boolean))].join(', ');
    const acq = items.map(r => r.date_acquired).filter(Boolean).sort()[0];   // the acquired date of the items (the earliest)
    const d = acq ? new Date(acq.slice(0, 10) + 'T00:00:00').toLocaleDateString('en-US', { year: 'numeric', month: 'long', day: 'numeric' }) : '[Date]';
    pdn_$('pdn-part').value = 'To record receipt of donated ' + names + ' from ' + ((pdn_edit.get(items[0].inv_id) || {}).department || items[0].procured_by_dept_description || '[Department]') + ' per Deed of Donation dated ' + d
        + ', and Property Acknowledgement Receipt (PAR) No. ' + (pars || '[PAR No.]') + '.';
}
async function pdn_openModal() {
    pdn_sel.clear(); pdn_edit.clear(); pdn_accSel = {}; pdn_creditCode = '4-04-02-020'; pdn_partTouched = false; pdn_page = 1; pdn_$('pdn-rows').innerHTML = '';
    ['pdn-search', 'pdn-doclink', 'pdn-part'].forEach(id => { pdn_$(id).value = ''; });
    delete pdn_$('pdn-docfile').dataset.link;
    pdn_$('pdn-docfile').value = ''; pdn_$('pdn-docname').value = 'Deed of Donation'; pdn_$('pdn-docstate').textContent = '';
    pdn_say(''); pdn_preview(''); pdn_refresh();
    pdn_$('pdn-overlay').classList.add('open');
    if (!pdn_opts) {
        try {
            const j = await pdn_get(`${PDN_API}/donation-options`);
            if (!j.success) throw new Error(j.message || 'Failed to load the form options.');
            pdn_opts = j.data;
            pdn_$('pdn-book').innerHTML = '<option value="">Select a book…</option>' + pdn_opts.books.map(b => `<option value="${pdn_esc(b.value)}">${pdn_esc(b.label)}</option>`).join('');
            pdn_titles[pdn_opts.credit_account] = pdn_opts.credit_title;
            pdn_opts.debit_accounts.forEach(a => { pdn_titles[a.account_code] = a.account_title; });
        } catch (e) { pdn_say(e.message); }
    }
    const main = pdn_opts && pdn_opts.books.find(b => /main office/i.test(b.label));
    pdn_$('pdn-book').value = main ? main.value : '';
    pdn_refresh();   // the credit row (4-04-02-020), once the options are known
    pdn_load();
}
const pdn_close = () => pdn_$('pdn-overlay').classList.remove('open');
async function pdn_upload() {   // the Deed: an uploaded file → its link; then the batch (multiple_node_id) the JEV carries
    const f = pdn_$('pdn-docfile').files[0];
    let link = pdn_$('pdn-doclink').value.trim();
    if (f) {
        if (f.size > 25 * 1024 * 1024) throw new Error('The file is over the 25 MB limit.');
        const fd = new FormData(); fd.append('file', f);
        const r = await fetch(`${PDN_BASE}/upload/file`, { method: 'POST', credentials: 'same-origin', headers: amp_authHeaders(), body: fd });
        const j = await r.json();
        if (!r.ok || !j.success) throw new Error(/not configured|not available/i.test(j.message || '') ? 'File storage is not set up on this server: paste a link to the Deed instead.' : (j.message || 'Upload failed.'));
        link = j.link;
    }
    if (!link) throw new Error('The uploaded file has no link. Try again, or paste the link of the Deed.');
    if (!f && !/^https?:\/\//i.test(link)) throw new Error('Upload the Deed of Donation, or paste its link (it must start with http:// or https://).');   // an uploaded file comes back as a storage key, not a web address
    const name = pdn_$('pdn-docname').value.trim();
    if (!name) throw new Error('Enter the name of the Deed document.');
    const r = await fetch(`${PDN_BASE}/upload/multi-upload`, { method: 'POST', credentials: 'same-origin', headers: amp_authHeaders({ 'Content-Type': 'application/json' }), body: JSON.stringify({ file_data: [{ document_name: name, link }] }) });
    const j = await r.json();
    if (!r.ok || !j.success || !j.multiple_node_id) throw new Error('The Deed could not be saved: ' + (j.message || 'error'));
    return j.multiple_node_id;
}
async function pdn_save() {
    pdn_say('');
    const items = pdn_items();
    if (!items.length) return pdn_say('Select at least one donated item.');
    if (!pdn_$('pdn-book').value) return pdn_say('Choose the Book of Accounts.');
    for (const r of items) {
        const ed = pdn_edit.get(r.inv_id) || {};
        if (!String(ed.description || '').trim()) return pdn_say('Enter the Item Description of PAR ' + r.property_no + '.');
        if (!ed.rc_id) return pdn_say('Choose the Regional Office/District Office of PAR ' + r.property_no + '.');
    }
    const ents = pdn_entries();
    if (ents.some(x => !x.account_code)) return pdn_say('Choose an account for every accounting entry.');
    if (ents.some(x => !(pdn_num(x.debit) > 0 || pdn_num(x.credit) > 0))) return pdn_say('Enter a debit or a credit amount for every accounting entry.');
    if (!pdn_recalc(false)) return pdn_say('The accounting entries are not balanced — total debit and total credit must be equal.');
    if (!pdn_$('pdn-docfile').files[0] && !pdn_$('pdn-doclink').value.trim()) return pdn_say('Upload the Deed of Donation.');
    const btn = pdn_$('pdn-save'); btn.disabled = true;
    try {
        const node = await pdn_upload();
        const r = await fetch(`${PDN_API}/donation-add`, { method: 'POST', credentials: 'same-origin', headers: amp_authHeaders({ 'Content-Type': 'application/json' }), body: JSON.stringify({
            items: items.map(x => { const ed = pdn_edit.get(x.inv_id) || {}; return { inv_id: x.inv_id, description: String(ed.description || '').trim(), rc_id: ed.rc_id, department: String(ed.department || '').trim() }; }),
            book_id: pdn_$('pdn-book').value, particulars: pdn_$('pdn-part').value.trim(), entries: ents, multiple_node_id: node,
        }) });
        const j = await r.json();
        if (!j.success) { if (j.warning) amp_toast(j.message, 'warning'); return pdn_say(j.message || 'Failed to save.'); }
        pdn_close();
        amp_toast(j.message, 'success');
        pdn_lloaded = false; pdn_lpage = 1;
        pdn_showView('don');
        pdn_lload();
    } catch (e) {
        pdn_say(e.message);
    } finally {
        btn.disabled = false;
    }
}
/* the preview of the Deed (left of the form): a Drive link, an image, a PDF — else a link to open it (same helpers as the Infrastructure donated asset form) */
function pdn_preview(url, name, ext) {
    const box = pdn_$('pdn-preview');
    if (!url) { box.innerHTML = '<div class="pdn-pv-msg">Choose the Deed to preview it here.</div>'; return; }
    ext = (ext || (typeof dna_ext === 'function' ? dna_ext(url) : '') || '').toLowerCase();
    const drive = typeof dna_driveEmbed === 'function' ? dna_driveEmbed(url) : '';
    if (drive) { box.innerHTML = '<iframe title="Deed" src="' + pdn_esc(drive) + '" allow="autoplay"></iframe>'; return; }
    if (['jpg', 'jpeg', 'png', 'gif', 'webp'].includes(ext)) box.innerHTML = '<img alt="Deed" src="' + pdn_esc(url) + '">';
    else if (ext === 'pdf') box.innerHTML = '<iframe title="Deed" src="' + pdn_esc(url) + '"></iframe>';
    else box.innerHTML = '<div class="pdn-pv-msg">' + pdn_esc(name || 'Document') + '<br><br>' + (/^https?:/i.test(url) ? '<a href="' + pdn_esc(url) + '" target="_blank" rel="noopener">Open the document</a>' : 'No preview for this file type — it is uploaded when you save.') + '</div>';
}
function pdn_bind() {
    pdn_$('amp-add-pdonated')?.addEventListener('click', pdn_openModal);
    ['pdn-close', 'pdn-cancel'].forEach(id => pdn_$(id).addEventListener('click', pdn_close));
    pdn_$('pdn-save').addEventListener('click', pdn_save);
    pdn_$('pdn-add-ent').addEventListener('click', () => { if (!pdn_items().length) return; const el = pdn_row({ kind: 'extra' }); pdn_$('pdn-rows').appendChild(el); el.querySelector('.pdn-acct').focus(); });
    pdn_$('pdn-search').addEventListener('input', () => { clearTimeout(pdn_timer); pdn_timer = setTimeout(() => { pdn_page = 1; pdn_load(); }, 300); });
    pdn_$('pdn-prev').addEventListener('click', () => { if (pdn_page > 1) { pdn_page--; pdn_load(); } });
    pdn_$('pdn-next').addEventListener('click', () => { if (pdn_page < pdn_last) { pdn_page++; pdn_load(); } });
    pdn_$('pdn-part').addEventListener('input', () => { pdn_partTouched = true; });
    pdn_$('pdn-docfile').addEventListener('change', () => { const f = pdn_$('pdn-docfile').files[0]; pdn_$('pdn-docstate').className = 'pdn-state'; pdn_$('pdn-docstate').textContent = f ? (f.size > 25 * 1024 * 1024 ? 'That file is over the 25 MB limit.' : 'It is uploaded when you save: ' + f.name) : ''; if (f) { pdn_$('pdn-doclink').value = ''; pdn_preview(URL.createObjectURL(f), f.name, f.name.split('.').pop()); } else pdn_preview(''); });
    pdn_$('pdn-doclink').addEventListener('input', () => { const u = pdn_$('pdn-doclink').value.trim(); if (u) { pdn_$('pdn-docfile').value = ''; pdn_$('pdn-docstate').textContent = /^https?:\/\//i.test(u) ? 'Link will be saved.' : 'The link must start with http:// or https://'; pdn_$('pdn-docstate').className = 'pdn-state ' + (/^https?:\/\//i.test(u) ? 'ok' : 'bad'); if (/^https?:\/\//i.test(u)) pdn_preview(u, pdn_$('pdn-docname').value); } else pdn_$('pdn-docstate').textContent = ''; });
}
(function () { if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', pdn_bind); else pdn_bind(); })();
/* ── the Donated Assets list (Deliveries tab → Donated Assets): saving a donation lands here, like the Infrastructure tab ── */
let pdn_lpage = 1, pdn_lrows = [], pdn_lloaded = false, pdn_ltimer = null, pdn_view = 'del';
const pdn_moneyL = v => '₱' + Number(v || 0).toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
/* the department as "CODE - Department description" (the PIS procured-by code and the description) */
const pdn_deptLabel = r => [r.procured_by_dept, r.department || r.procured_by_dept_description].filter(Boolean).join(' - ');
const pdn_chip = r => !r.jev_no ? '<span class="dna-chip">No JEV</span>'
    : `<span class="dna-chip ${['APPROVED', 'POSTED'].includes(String(r.jev_status).toUpperCase()) ? 'ok' : 'wait'}">${pdn_esc(r.jev_no)} · ${pdn_esc(String(r.jev_status || '').replace(/_/g, ' ') || '—')}</span>`;
function pdn_showView(v) {
    pdn_view = v === 'don' ? 'don' : 'del';
    pdn_$('pdn-sw-del').classList.toggle('active', pdn_view === 'del');
    pdn_$('pdn-sw-don').classList.toggle('active', pdn_view === 'don');
    pdn_$('pdn-main').hidden = pdn_view !== 'del';
    pdn_$('pdn-pane').hidden = pdn_view !== 'don';
    if (pdn_view === 'don' && !pdn_lloaded) pdn_lload();
    try {                                                    // remembered in the URL (not ?view=: the framework reads that one as a template name)
        const url = new URL(window.location.href);
        if (pdn_view === 'don') url.searchParams.set('sub', 'donated'); else if (url.searchParams.get('tab') !== 'infrastructure') url.searchParams.delete('sub');
        window.history.replaceState(window.history.state, '', url);
    } catch (e) { /* the view just is not remembered */ }
}
async function pdn_lload() {
    window.PagePreloader?.show();
    try {
        const j = await pdn_get(`${PDN_API}/donated?search=${encodeURIComponent(pdn_$('pdn-filter-search').value || '')}&page=${pdn_lpage}&limit=15`);
        if (!j.success) throw new Error(j.message || 'Failed to load the donated assets.');
        pdn_lloaded = true; pdn_lrows = j.data || [];
        pdn_lrender(j.pagination || {});
    } catch (e) {
        pdn_$('pdn-lbody').innerHTML = '<tr><td colspan="8"><div class="nha-empty nha-empty-sm"><span class="nha-empty-title">' + pdn_esc(e.message) + '</span></div></td></tr>';
    } finally { window.PagePreloader?.hide(); }
}
function pdn_lrender(p) {
    const { current_page = 1, last_page = 1, total = 0, per_page = 15 } = p;
    const body = pdn_$('pdn-lbody');
    body.innerHTML = pdn_lrows.length ? pdn_lrows.map((r, i) => `<tr>
        <td style="vertical-align:top;">${(current_page - 1) * per_page + i + 1}</td>
        <td style="vertical-align:top;white-space:nowrap;"><strong>${pdn_esc(r.donation_no)}</strong></td>
        <td style="vertical-align:top;">${pdn_dash(r.items_summary)}</td>
        <td style="vertical-align:top;">${pdn_dash(pdn_deptLabel(r))}</td>
        <td style="vertical-align:top;">${pdn_dash(r.rc_name)}</td>
        <td style="vertical-align:top;white-space:nowrap;">${pdn_date(r.date_acquired)}</td>
        <td style="vertical-align:top;text-align:right;white-space:nowrap;"><strong>${pdn_moneyL(r.amount)}</strong></td>
        <td style="white-space:nowrap;vertical-align:top;">
            <div class="nha-tools-menu">
                <button type="button" class="nha-menu-trigger" aria-haspopup="true" aria-expanded="false" onclick="amp_toggleMenu(this)">
                    <svg fill="currentColor" viewBox="0 0 24 24"><circle cx="12" cy="5" r="2"/><circle cx="12" cy="12" r="2"/><circle cx="12" cy="19" r="2"/></svg>
                    Actions
                </button>
                <div class="nha-tools-dropdown">
                    <button type="button" class="nha-menu-item" onclick="amp_closeMenus();pdn_viewRow(${i})">
                        <svg width="13" height="13" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/><path stroke-linecap="round" stroke-linejoin="round" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/></svg>
                        View
                    </button>
                    <button type="button" class="nha-menu-item" onclick="amp_closeMenus();pdn_proforma(${r.id})" title="Preview the submitted Journal Entry Voucher">
                        <svg width="13" height="13" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                        Pro-forma
                    </button>
                </div>
            </div>
        </td></tr>`).join('')
        : '<tr><td colspan="8"><div class="nha-empty nha-empty-sm"><span class="nha-empty-title">No donated assets yet. Use “Add Donated Asset”.</span></div></td></tr>';
    pdn_$('pdn-lfrom').textContent = total > 0 ? (current_page - 1) * per_page + 1 : 0;
    pdn_$('pdn-lto').textContent = total > 0 ? Math.min(current_page * per_page, total) : 0;
    pdn_$('pdn-ltotal').textContent = total;
    const box = pdn_$('pdn-lpagination');
    if (last_page <= 1) { box.innerHTML = ''; return; }
    const pages = [];
    for (let i = Math.max(1, current_page - 2); i <= Math.min(last_page, current_page + 2); i++) pages.push(`<button class="nha-pag-btn${i === current_page ? ' active' : ''}" onclick="pdn_lgo(${i})">${i}</button>`);
    box.innerHTML = `<button class="nha-pag-btn${current_page === 1 ? ' disabled' : ''}" onclick="pdn_lgo(${current_page - 1})">‹</button>` + pages.join('') + `<button class="nha-pag-btn${current_page === last_page ? ' disabled' : ''}" onclick="pdn_lgo(${current_page + 1})">›</button>`;
}
function pdn_lgo(p) { if (p < 1) return; pdn_lpage = p; pdn_lload(); }
async function pdn_viewRow(i) {
    const r0 = pdn_lrows[i]; if (!r0) return;
    window.PagePreloader?.show();
    try {
        const j = await pdn_get(`${PDN_API}/donated/read?id=${encodeURIComponent(r0.id)}`);
        if (!j.success) throw new Error(j.message || 'Failed to load.');
        const r = j.data, kv = (k, v) => `<div><div class="dna-k">${k}</div><div class="dna-v">${v}</div></div>`;
        const docs = (r.file_attachments || []).map(a => { const m = a.file_meta || {}, url = m.view_url || m.link || ''; return `<div class="dna-doc-old"><span>${pdn_esc(m.document_name || 'Document')}</span>${url ? `<a href="${pdn_esc(url)}" target="_blank" rel="noopener">Open</a>` : ''}</div>`; }).join('') || '<div class="dna-v">No documents.</div>';
        pdn_$('pdn-view-title').textContent = 'Donated Asset — ' + r.donation_no;
        pdn_$('pdn-view-body').innerHTML = `
            <div class="dna-vcard"><h4>Donation</h4><div class="dna-grid">
                ${kv('Donation Number', pdn_dash(r.donation_no))}${kv('Responsibility Center', pdn_dash(r.rc_name))}
                ${kv('Department', pdn_dash(pdn_deptLabel(r)))}
                ${kv('Date Acquired', pdn_date(r.date_acquired))}${kv('PO No. / Date', pdn_dash((r.purchase_orders || []).map(p => p.po_no + (p.po_date ? ' (' + p.po_date + ')' : '')).join(', ')))}
                ${kv('Journal Entry Voucher', pdn_chip(r))}${kv('Cost', '<strong>' + pdn_moneyL(r.amount) + '</strong>')}
            </div></div>
            <div class="dna-vcard"><h4>Items</h4><table class="nha-tbl"><thead><tr><th>PAR No.</th><th>Item Description</th><th>Serial No.</th><th style="text-align:right;">Cost</th></tr></thead><tbody>
                ${(r.items || []).map(x => `<tr><td>${pdn_dash(x.property_no)}</td><td>${pdn_dash([x.model_no && x.model_no !== 'N/A' ? x.model_no : '', x.description].filter(Boolean).join(' '))}</td><td>${pdn_dash(x.serial_no)}</td><td style="text-align:right;">${pdn_moneyL(x.cost)}</td></tr>`).join('')}
            </tbody></table></div>
            <div class="dna-vcard"><h4>Deed of Donation</h4>${docs}</div>`;
        pdn_$('pdn-view-overlay').classList.add('open');
    } catch (e) { amp_toast(e.message, 'error'); } finally { window.PagePreloader?.hide(); }
}
/* ── Pro-forma: a read-only preview of the JEV created when the asset was saved (already submitted: nothing to submit) — the same window as the Infrastructure donated asset ── */
let pdn_pfPrint = null;
async function pdn_proforma(id) {
    window.PagePreloader?.show();
    try {
        const j = await pdn_get(`${PDN_API}/donated/read?id=${encodeURIComponent(id)}`);
        if (!j.success) throw new Error(j.message || 'Failed to load.');
        const r = j.data;
        if (!r.jev_id) throw new Error('This donated asset has no Journal Entry Voucher.');
        const jj = await pdn_get(PDN_BASE + '/voucher/journal-entry/' + encodeURIComponent(r.jev_id));
        if (!jj.success) throw new Error(jj.message || 'The Journal Entry Voucher could not be loaded.');
        const v = jj.data, lines = v.lines || [];
        const td = lines.reduce((a, l) => a + Number(l.debit || 0), 0), tc = lines.reduce((a, l) => a + Number(l.credit || 0), 0);
        const kv = (k, x) => `<div><div class="dna-k">${k}</div><div class="dna-v">${x}</div></div>`;
        const status = String(v.jev_status || r.jev_status || '').replace(/_/g, ' ');
        pdn_pfPrint = {
            rfa_number: '',
            lines: lines.map(l => ({ account_title: l.account_title || '', account_code: l.account_code, debit: l.debit, credit: l.credit })),
            particulars: (v.particulars || '').trim() || ('Pro-forma JEV — Donated Asset No. ' + r.donation_no),
            jev_number: v.jev_no || r.jev_no, jev_date: String(v.jev_date || '').slice(0, 10),
        };
        pdn_$('pdn-pf-title').textContent = 'Pro-forma JEV — ' + (r.donation_no || '');
        pdn_$('pdn-pf-body').innerHTML = dna_pfReadonly({ ...v, jev_status: v.jev_status || r.jev_status }, r.jev_no);
        pdn_$('pdn-pf-overlay').classList.add('open');
    } catch (e) {
        amp_toast(e.message, 'error');
    } finally {
        window.PagePreloader?.hide();
    }
}(function () {
    const run = () => {
        ['pdn-pf-close', 'pdn-pf-close2'].forEach(id => pdn_$(id)?.addEventListener('click', () => pdn_$('pdn-pf-overlay').classList.remove('open')));
        pdn_$('pdn-pf-print')?.addEventListener('click', () => { if (!pdn_pfPrint || typeof prp_open !== 'function') return; prp_open(pdn_pfPrint, { type: 'JEV' }); pdn_$('pdn-pf-overlay').classList.remove('open'); });   // the shared print preview takes over
        pdn_$('pdn-pf-overlay')?.addEventListener('click', e => { if (e.target === pdn_$('pdn-pf-overlay')) pdn_$('pdn-pf-overlay').classList.remove('open'); });
        if (new URLSearchParams(window.location.search).get('sub') === 'donated' && (new URLSearchParams(window.location.search).get('tab') || 'deliveries') !== 'infrastructure') pdn_showView('don');
        ['pdn-view-close', 'pdn-view-close2'].forEach(id => pdn_$(id)?.addEventListener('click', () => pdn_$('pdn-view-overlay').classList.remove('open')));
        const search = pdn_$('pdn-filter-search'), clear = pdn_$('pdn-search-clear');
        search?.addEventListener('input', () => { clear.hidden = !search.value; clearTimeout(pdn_ltimer); pdn_ltimer = setTimeout(() => { pdn_lpage = 1; pdn_lload(); }, 300); });
        clear?.addEventListener('click', () => { search.value = ''; clear.hidden = true; pdn_lpage = 1; pdn_lload(); });
    };
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', run); else run();
})();</script>
