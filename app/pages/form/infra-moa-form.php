<?php
namespace PHPMaker2024\FIMS;
$_moa_api = Config('API.FIMS_URL');
/**
 * infra-moa-form.php
 *
 * IAR Module — INFRASTRUCTURE tab → Actions → "Upload MOA/Transfer" (API GET /infra-iar/moa?id=, POST /infra-iar/moa-save?id=):
 *   the user types the REFERENCE NUMBER (saved in `statement_work_accomplishments.reference_number`, shown as "Project Reference" — the reference of the merchandise inventory pages later) and adds the
 *   MOA / transfer documents — a picture / file (uploaded to the storage) or a link (Google Drive …) — exactly like the documents of a donation; the document at the left is previewed at the right.
 */
?>
<style>
    #moa-overlay { display:none;position:fixed;inset:0;z-index:9100;box-sizing:border-box;padding:16px;background:rgba(15,32,69,.55);align-items:center;justify-content:center;overflow-y:auto; }
    #moa-overlay.open { display:flex; }
    #moa-card { display:flex;flex-direction:column;width:min(1100px, 98vw);max-height:92vh;overflow:hidden;background:var(--afims-surface, #FFFFFF);border-radius:14px;box-shadow:0 24px 64px rgba(0,0,0,.22);
        font-family:'IBM Plex Sans',sans-serif;font-size:14px;color:var(--afims-text, #1A1B21); }
    #moa-card *, #moa-card *::before, #moa-card *::after { box-sizing:border-box; }
    #moa-card .amp-input { box-sizing:border-box !important;width:100% !important;max-width:100% !important;min-width:0 !important; }
    #moa-header { display:flex;align-items:center;justify-content:space-between;flex-shrink:0;padding:16px 20px;background:var(--afims-heading-fill, #000E3E); }
    #moa-close { display:flex;align-items:center;justify-content:center;width:28px;height:28px;font-size:18px;line-height:1;cursor:pointer;color:var(--afims-pure-white, #FFFFFF);
        background:color-mix(in srgb, var(--afims-surface, #FFFFFF) 15%, transparent);border:1px solid rgba(255,255,255,.25);border-radius:6px;opacity:.85; }
    #moa-close:hover { opacity:1; }
    #moa-err { display:none;margin:16px 22px 0;padding:8px 12px;font-size:12px;line-height:1.5;color:var(--afims-danger, #DC3545);background:var(--afims-danger-soft, #FAE1E3);
        border:1px solid color-mix(in srgb, var(--afims-danger, #DC3545) 25%, transparent);border-radius:8px; }
    #moa-body { flex:1;overflow:hidden;display:grid;grid-template-columns:minmax(0,6fr) minmax(0,5fr);min-height:0; }
    #moa-left { overflow-y:auto;padding:18px 22px; }
    #moa-right { overflow-y:auto;padding:18px 22px;border-left:1px solid var(--afims-border, #E4ECF2);background:var(--afims-surface-subtle, #F4F7FA); }
    #moa-preview { display:flex;align-items:center;justify-content:center;min-height:300px;height:60vh;border:1px dashed var(--afims-border-strong, #C9D3DE);border-radius:10px;background:var(--afims-surface, #FFFFFF);overflow:hidden;text-align:center;font-size:13px;color:var(--afims-text-muted, #62657E); }
    #moa-preview img { max-width:100%;max-height:100%;object-fit:contain; }
    #moa-preview iframe { width:100%;height:100%;border:0; }
    #moa-preview .moa-pv-msg { padding:20px; }
    #moa-footer { display:flex;justify-content:flex-end;gap:8px;flex-shrink:0;padding:12px 20px;border-top:1px solid var(--afims-border, #E4ECF2); }
    #moa-footer .amp-btn-navy { background:var(--afims-heading-fill, #000E3E);border-color:var(--afims-heading-fill, #000E3E);color:var(--afims-pure-white, #FFFFFF); }
    .moa-proj { margin:0 0 14px;font-size:13px;color:var(--afims-text-secondary, #5B5E73); }
    .moa-doc { display:grid;grid-template-columns:minmax(0,1fr) minmax(0,1.2fr) auto;gap:8px 10px;align-items:center;margin-bottom:10px; }
    .moa-doc .moa-doc-state { font-size:12px;color:var(--afims-text-secondary, #5B5E73);margin-top:3px;grid-column:1 / -1; }
    .moa-doc .moa-doc-state.ok { color:#166534; } .moa-doc .moa-doc-state.bad { color:var(--afims-danger, #DC3545); }
    .moa-doc-up { grid-column:1 / -1;font-size:12px;color:var(--afims-text-secondary, #5B5E73); }
    .moa-doc-up input { font-size:12px;margin-left:6px; }
    .moa-doc-old { display:flex;align-items:center;justify-content:space-between;gap:10px;padding:8px 12px;margin-bottom:6px;border:1px solid var(--afims-border, #E4ECF2);border-radius:8px;font-size:13px; }
    .moa-doc-old a { color:var(--afims-primary, #0035A9);font-weight:600;text-decoration:none; }
    .moa-doc-old .moa-pv { border:0;background:none;padding:0;margin-right:10px;cursor:pointer;color:var(--afims-primary, #0035A9);font-weight:600;font-size:13px; }
    .moa-note { margin-top:8px;font-size:12px;color:var(--afims-text-muted, #62657E); }
    @media (max-width:900px) { #moa-body { grid-template-columns:minmax(0,1fr);overflow-y:auto; } #moa-right { border-left:0;border-top:1px solid var(--afims-border, #E4ECF2); } #moa-preview { height:40vh; } .moa-doc { grid-template-columns:minmax(0,1fr); } }
</style>

<!-- ── UPLOAD MOA / TRANSFER ───────────────────────────────── -->
<div id="moa-overlay">
    <div id="moa-card">
        <div id="moa-header">
            <h3 class="amp-hdr-title" id="moa-title">Upload MOA/Transfer</h3>
            <button type="button" id="moa-close" aria-label="Close">&times;</button>
        </div>
        <div id="moa-err"></div>
        <div id="moa-body">
            <div id="moa-left">
                <div class="moa-proj" id="moa-proj"></div>
                <div class="amp-group" style="margin-bottom:18px;">
                    <label class="amp-label" for="moa-ref">Reference Number <span class="req">*</span></label>
                    <input type="text" id="moa-ref" class="amp-input" maxlength="100" placeholder="Reference number of the MOA / transfer" autocomplete="off">
                </div>
                <div class="amp-section" style="margin-bottom:0;">
                    <h4 class="amp-section-header">MOA / Transfer Documents <span class="opt">(a picture or a link)</span>
                        <span class="amp-hdr-right"><button type="button" class="amp-add-btn" id="moa-add-doc">+ Add document</button></span>
                    </h4>
                    <div id="moa-docs-old"></div>
                    <div id="moa-docs"></div>
                    <div class="moa-note" id="moa-note">Paste the Google Drive link of each document (share it as “Anyone with the link can view”) — or upload a picture / file.</div>
                </div>
            </div>
            <div id="moa-right"><div id="moa-preview"><div class="moa-pv-msg">Choose a document to preview it here.</div></div></div>
        </div>
        <div id="moa-footer">
            <button type="button" class="amp-btn" id="moa-cancel">Cancel</button>
            <button type="button" class="amp-btn amp-btn-navy" id="moa-save">Save</button>
        </div>
    </div>
</div>

<script>
/* ══════════════════════════════════════════════════════════════
   IAR MODULE — INFRASTRUCTURE → UPLOAD MOA/TRANSFER   prefix: moa_   (GET /infra-iar/moa, POST /infra-iar/moa-save)
═══════════════════════════════════════════════════════════════ */
const MOA_API  = '<?php echo $_moa_api; ?>' + '/infra-iar';
const MOA_BASE = '<?php echo $_moa_api; ?>';
const moa_$ = id => document.getElementById(id);
let moa_docSeq = 0, moa_id = null, moa_row = null, moa_view = false;

/* the preview of a document (left of the form): an image, a PDF, else a link to open it */
const moa_ext = u => (String(u || '').split('?')[0].split('#')[0].match(/\.([a-z0-9]+)$/i) || [, ''])[1].toLowerCase();
/* a Google Drive / Docs link → its embeddable /preview address ('' when it is not one, or is a folder) */
function moa_driveEmbed(u) {
    const m = String(u || '').match(/^https?:\/\/(drive|docs)\.google\.com\/(?:file\/d\/|document\/d\/|spreadsheets\/d\/|presentation\/d\/|open\?id=|uc\?(?:[^#]*&)?id=)([A-Za-z0-9_-]+)/i);
    if (!m) return '';
    if (m[1].toLowerCase() === 'drive') return 'https://drive.google.com/file/d/' + m[2] + '/preview';
    const kind = /\/spreadsheets\//i.test(u) ? 'spreadsheets' : /\/presentation\//i.test(u) ? 'presentation' : 'document';
    return 'https://docs.google.com/' + kind + '/d/' + m[2] + '/preview';
}
function moa_preview(url, name, ext) {
    const box = moa_$('moa-preview');
    ext = (ext || moa_ext(url) || '').toLowerCase();
    if (!url) { box.innerHTML = '<div class="moa-pv-msg">Choose a document to preview it here.</div>'; return; }
    const drive = moa_driveEmbed(url);
    if (drive) { box.innerHTML = '<iframe title="' + amp_escAttr(name || 'Document') + '" src="' + amp_escAttr(drive) + '" allow="autoplay"></iframe>'; return; }
    if (['jpg', 'jpeg', 'png', 'gif', 'webp'].includes(ext)) box.innerHTML = '<img alt="' + amp_escAttr(name || 'Document') + '" src="' + amp_escAttr(url) + '">';
    else if (ext === 'pdf') box.innerHTML = '<iframe title="' + amp_escAttr(name || 'Document') + '" src="' + amp_escAttr(url) + '"></iframe>';
    else box.innerHTML = '<div class="moa-pv-msg">' + amp_esc(name || 'Document') + '<br><br>' + (/^https?:/i.test(url) ? '<a href="' + amp_escAttr(url) + '" target="_blank" rel="noopener">Open the document</a>' : 'No preview for this file type — it is uploaded when you save.') + '</div>';
}

function moa_showErr(msg) { const e = moa_$('moa-err'); e.textContent = msg || ''; e.style.display = msg ? 'block' : 'none'; }

function moa_addDoc(name) {
    const id = ++moa_docSeq;
    const el = document.createElement('div');
    el.className = 'moa-doc';
    el.dataset.id = id;
    el.innerHTML = `<input type="text" class="amp-input moa-doc-name" maxlength="225" placeholder="Document name (e.g. Certification of Donation)" value="${amp_escAttr(name || '')}">
        <input type="text" class="amp-input moa-doc-url" placeholder="Link, e.g. https://drive.google.com/…">
        <button type="button" class="amp-link-danger moa-doc-del" title="Remove">&times;</button>
        <label class="moa-doc-up">or upload a file: <input type="file" class="moa-doc-file" accept=".pdf,.doc,.docx,.xls,.xlsx,.jpg,.jpeg,.png"></label>
        <div class="moa-doc-state"></div>`;
    moa_$('moa-docs').appendChild(el);
    const state = el.querySelector('.moa-doc-state'), file = el.querySelector('.moa-doc-file'), nameEl = el.querySelector('.moa-doc-name'), urlEl = el.querySelector('.moa-doc-url');
    const say = (t, cls) => { state.textContent = t; state.className = 'moa-doc-state' + (cls ? ' ' + cls : ''); };
    el.querySelector('.moa-doc-del').addEventListener('click', () => { el.remove(); moa_preview(''); });
    urlEl.addEventListener('input', () => {                    // a typed link is used when no file is chosen
        if (file.files[0]) return;
        const u = urlEl.value.trim();
        el.dataset.link = /^https?:\/\//i.test(u) ? u : '';
        say(u && !el.dataset.link ? 'The link must start with http:// or https://' : (u ? 'Link will be saved.' : ''), u && !el.dataset.link ? 'bad' : (u ? 'ok' : ''));
        if (el.dataset.link) moa_preview(u, nameEl.value);
    });
    file.addEventListener('change', async () => {
        el.dataset.link = '';
        const f = file.files[0];
        if (!f) { say(''); return; }
        urlEl.value = '';
        moa_preview(URL.createObjectURL(f), f.name, f.name.split('.').pop());   // preview the chosen file straight away
        if (f.size > 25 * 1024 * 1024) { say('That file is over the 25 MB limit.', 'bad'); file.value = ''; return; }
        if (!nameEl.value.trim()) nameEl.value = f.name.replace(/\.[^.]+$/, '');
        say('Uploading…');
        file.disabled = true;
        try {
            const fd = new FormData();
            fd.append('file', f);
            const res  = await fetch(`${MOA_BASE}/upload/file`, { method: 'POST', credentials: 'same-origin', headers: amp_authHeaders(), body: fd });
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


function moa_close() { moa_$('moa-overlay').classList.remove('open'); }

/* Actions → Upload MOA/Transfer: the saved Project Reference and documents (if any) are loaded; new documents are added to them */
async function moa_open(i) {
    const r = (typeof ifr_rows !== 'undefined' ? ifr_rows : [])[i];
    if (!r) return;
    window.PagePreloader?.show();
    try {
        const res  = await fetch(`${MOA_API}/moa?id=${encodeURIComponent(r.swa_id)}`, { credentials: 'same-origin', cache: 'no-store', headers: amp_authHeaders() });
        const json = await res.json();
        if (!json.success) throw new Error(json.message || 'Failed to load.');
        const d = json.data;
        moa_id = r.swa_id; moa_row = d;
        moa_showErr('');
        moa_view = !!d.reference_number;                           // already uploaded: the window only VIEWS it (reference, documents, preview)
        moa_$('moa-title').textContent = (moa_view ? 'View MOA/Transfer — ' : 'Upload MOA/Transfer — ') + d.swa_number;
        moa_$('moa-ref').readOnly = moa_view;
        moa_$('moa-add-doc').style.display = moa_view ? 'none' : '';
        moa_$('moa-save').style.display = moa_view ? 'none' : '';
        moa_$('moa-cancel').textContent = moa_view ? 'Close' : 'Cancel';
        moa_$('moa-note').style.display = moa_view ? 'none' : '';
        moa_$('moa-proj').textContent = d.project_name || '';
        moa_$('moa-ref').value = d.reference_number || '';
        moa_$('moa-docs').innerHTML = '';
        moa_$('moa-docs-old').innerHTML = (d.file_attachments || []).map((a, k) => {
            const m = a.file_meta || {}, url = m.view_url || m.link || '';
            return `<div class="moa-doc-old"><span>${amp_esc(m.document_name || 'Document')}</span><span>${url ? `<button type="button" class="moa-pv" data-k="${k}">Preview</button><a href="${amp_esc(url)}" target="_blank" rel="noopener">Open</a>` : ''}</span></div>`;
        }).join('');
        moa_$('moa-docs-old').querySelectorAll('.moa-pv').forEach(b => b.addEventListener('click', () => {
            const m = (d.file_attachments[Number(b.dataset.k)] || {}).file_meta || {};
            moa_preview(m.view_url || m.link, m.document_name, moa_ext(m.link) || moa_ext(m.view_url));
        }));
        const first = (d.file_attachments || [])[0]?.file_meta;
        if (first) moa_preview(first.view_url || first.link, first.document_name, moa_ext(first.link) || moa_ext(first.view_url)); else moa_preview('');
        if (!moa_view && !(d.file_attachments || []).length) moa_addDoc('MOA / Transfer');
        moa_$('moa-overlay').classList.add('open');
        if (!moa_view) moa_$('moa-ref').focus();
    } catch (e) {
        amp_toast(e.message, 'error');
    } finally {
        window.PagePreloader?.hide();
    }
}

async function moa_save() {
    const ref = moa_$('moa-ref').value.trim();
    if (!ref) { moa_showErr('Please enter the Reference Number.'); moa_$('moa-ref').focus(); return; }
    const docs = [...document.querySelectorAll('#moa-docs .moa-doc')].map(el => ({ name: el.querySelector('.moa-doc-name').value.trim(), link: el.dataset.link || '', hasFile: !!el.querySelector('.moa-doc-file').files[0], typed: el.querySelector('.moa-doc-url').value.trim() !== '' }));
    if (docs.some(d => d.typed && !d.hasFile && !d.link)) { moa_showErr('A document link must start with http:// or https://.'); return; }
    if (docs.some(d => d.hasFile && !d.link)) { moa_showErr('A document is still uploading or failed to upload — wait, or remove it.'); return; }
    if (docs.some(d => d.link && !d.name)) { moa_showErr('Enter the name of each uploaded document.'); return; }
    const files = docs.filter(d => d.link).map(d => ({ document_name: d.name, link: d.link }));
    const hadDocs = moa_row && (moa_row.file_attachments || []).length > 0;
    if (!files.length && !hadDocs) { moa_showErr('Upload the MOA / transfer document (a picture or a link).'); return; }
    moa_showErr('');
    const btn = moa_$('moa-save');
    btn.disabled = true;
    window.PagePreloader?.show();
    try {
        const res  = await fetch(`${MOA_API}/moa-save?id=${encodeURIComponent(moa_id)}`, { method: 'POST', credentials: 'same-origin', headers: amp_authHeaders({ 'Content-Type': 'application/json' }), body: JSON.stringify({ reference_number: ref, file_data: files }) });
        const json = await res.json();
        if (!json.success) { moa_showErr(json.message || 'Failed to save.'); return; }
        moa_close();
        amp_toast(json.message || 'Saved.', 'success');
        if (typeof ifr_load === 'function') ifr_load();
    } catch (e) {
        moa_showErr(e.message);
    } finally {
        btn.disabled = false;
        window.PagePreloader?.hide();
    }
}

(function () {
    const run = () => {
        moa_$('moa-close').addEventListener('click', moa_close);
        moa_$('moa-cancel').addEventListener('click', moa_close);
        moa_$('moa-add-doc').addEventListener('click', () => moa_addDoc(''));
        moa_$('moa-save').addEventListener('click', moa_save);
        moa_$('moa-overlay').addEventListener('click', e => { if (e.target === moa_$('moa-overlay')) moa_close(); });
    };
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', run); else run();
})();
</script>
