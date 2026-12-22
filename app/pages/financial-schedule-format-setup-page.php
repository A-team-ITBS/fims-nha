<?php
namespace PHPMaker2024\FIMS;
@session_start();
$_fsf_api = Config('API.FIMS_URL');
/*
 * financial-schedule-format-setup-page.php — sub-route /FinancialSchedulesPage/format-setup of FinancialSchedulesPage.
 *
 * Lets any account code define its own Schedule of Accounts report layout (grouping dimension, columns,
 * optional sections, signature block, and where its rows come from: live GL/registry, or manually typed
 * rows) instead of a hardcoded JS/PHP branch per account. Read by FinancialScheduleService::schedule()
 * via FinancialScheduleFormatService::formatFor(); an account with no row here keeps its existing
 * Work-in-Process / Merchandise Inventory / Investment Property / default behaviour unchanged.
 * API: GET/POST/PUT/DELETE /financial-schedules/formats (FinancialScheduleFormatService).
 */
?>

<link rel="stylesheet" href="/_shared/css/nha-fims.css?v=<?= @filemtime($_SERVER['DOCUMENT_ROOT'] . '/_shared/css/nha-fims.css') ?>" />

<style>
#fsf-root .fsf-layout { display:grid;grid-template-columns:320px 1fr;gap:16px;align-items:start; }
#fsf-root .fsf-list { background:var(--afims-surface, #fff);border:1px solid var(--afims-border, #E4ECF2);border-radius:10px;display:flex;flex-direction:column;max-height:calc(100vh - 220px);overflow:hidden; }
#fsf-root .fsf-search-wrap { padding:10px 12px;border-bottom:1px solid var(--afims-border, #E4ECF2);flex:0 0 auto; }
#fsf-root .fsf-search { box-sizing:border-box;width:100%;padding:8px 10px;font-size:13px;font-family:inherit;border:1px solid var(--afims-border, #E4ECF2);border-radius:8px; }
#fsf-root .fsf-items-scroll { overflow-y:auto;flex:1 1 auto; }
#fsf-root .fsf-count { padding:6px 14px;font-size:11px;color:var(--afims-text-muted, #62657E);border-bottom:1px solid var(--afims-border, #E4ECF2);flex:0 0 auto; }
#fsf-root .fsf-item { padding:10px 14px;border-bottom:1px solid var(--afims-border, #E4ECF2);cursor:pointer;font-size:13px; }
#fsf-root .fsf-item:last-child { border-bottom:none; }
#fsf-root .fsf-item:hover { background:var(--afims-surface-subtle, #F4F7FA); }
#fsf-root .fsf-item.active { background:var(--afims-primary, #0035A9);color:#fff; }
#fsf-root .fsf-item .fsf-code { font-weight:700;font-family:'Courier New', monospace; }
#fsf-root .fsf-item .fsf-nm { display:block;font-size:11.5px;opacity:.85;margin-top:2px; }
#fsf-root .fsf-new { padding:10px 14px;font-weight:600;color:var(--afims-primary, #0035A9);cursor:pointer;border-bottom:1px solid var(--afims-border, #E4ECF2); }
#fsf-root .fsf-form { background:var(--afims-surface, #fff);border:1px solid var(--afims-border, #E4ECF2);border-radius:10px;padding:20px 22px;display:flex;flex-direction:column;gap:14px; }
#fsf-root .fsf-row { display:flex;flex-wrap:wrap;gap:14px; }
#fsf-root .fsf-f { display:flex;flex-direction:column;gap:4px;flex:1;min-width:180px; }
#fsf-root .fsf-lbl { font-size:11px;font-weight:600;text-transform:uppercase;letter-spacing:.04em;color:var(--afims-text-muted, #62657E); }
#fsf-root .fsf-in, #fsf-root select, #fsf-root textarea { box-sizing:border-box;padding:8px 10px;font-size:13px;font-family:inherit;color:var(--afims-text, #1A1B21);background:var(--afims-surface, #fff);border:1px solid var(--afims-border, #E4ECF2);border-radius:8px;width:100%; }
#fsf-root .fsf-chk { display:flex;align-items:center;gap:8px;font-size:13px; }
#fsf-root .fsf-sub { font-weight:700;font-size:13px;margin-top:6px;display:flex;align-items:center;justify-content:space-between; }
#fsf-root .fsf-grid-rows { display:flex;flex-direction:column;gap:6px; }
#fsf-root .fsf-grid-row { display:flex;gap:8px;align-items:center; }
#fsf-root .fsf-grid-row .fsf-in { flex:1; }
#fsf-root .fsf-ico-btn { border:1px solid var(--afims-border, #E4ECF2);background:#fff;border-radius:6px;width:30px;height:30px;cursor:pointer;flex:0 0 auto;font-size:13px; }
#fsf-root .fsf-ico-btn:hover { background:var(--afims-surface-subtle, #F4F7FA); }
#fsf-root .fsf-actions { display:flex;gap:10px;justify-content:flex-end;border-top:1px solid var(--afims-border, #E4ECF2);padding-top:14px; }
#fsf-root .fsf-add { align-self:flex-start;font-size:12px;font-weight:600;color:var(--afims-primary, #0035A9);cursor:pointer; }
#fsf-root .fsf-empty { padding:40px;text-align:center;color:var(--afims-text-muted, #62657E);font-size:13px; }
#fsf-root .fsf-msg { font-size:12.5px;padding:8px 12px;border-radius:8px; }
#fsf-root .fsf-msg.ok { background:#ECFDF5;color:#065F46; }
#fsf-root .fsf-msg.err { background:#FEF2F2;color:#991B1B; }
</style>

<div id="fsf-root" class="nha-root">
    <div class="app-page-header no-print">
        <div class="app-page-header-icon">
            <svg width="22" height="22" fill="none" viewBox="0 0 24 24" stroke="#fff" stroke-width="1.8"><path stroke-linecap="round" stroke-linejoin="round" d="M10.325 4.317c.426-1.756 2.924-1.756 3.35 0a1.724 1.724 0 002.573 1.066c1.543-.94 3.31.826 2.37 2.37a1.724 1.724 0 001.065 2.572c1.756.426 1.756 2.924 0 3.35a1.724 1.724 0 00-1.066 2.573c.94 1.543-.826 3.31-2.37 2.37a1.724 1.724 0 00-2.572 1.065c-.426 1.756-2.924 1.756-3.35 0a1.724 1.724 0 00-2.573-1.066c-1.543.94-3.31-.826-2.37-2.37a1.724 1.724 0 00-1.065-2.572c-1.756-.426-1.756-2.924 0-3.35a1.724 1.724 0 001.066-2.573c-.94-1.543.826-3.31 2.37-2.37.996.608 2.296.07 2.572-1.065zM15 12a3 3 0 11-6 0 3 3 0 016 0z"/></svg>
        </div>
        <div>
            <h1 class="app-page-title">Schedule of Accounts Format Setup</h1>
            <p class="app-page-subtitle">Define how each account's Schedule of Accounts is grouped, what columns it shows, and where its rows come from.</p>
        </div>
        <div class="app-page-header-actions">
            <a href="/FinancialSchedulesPage" class="nha-btn-hdr">&larr; Back to Schedule of Accounts</a>
        </div>
    </div>

    <div class="fsf-layout">
        <div class="fsf-list">
            <div class="fsf-new" id="fsf-new">+ New format</div>
            <div class="fsf-search-wrap"><input type="text" id="fsf-search" class="fsf-search" placeholder="Search account code or title…" autocomplete="off"></div>
            <div class="fsf-count" id="fsf-count"></div>
            <div class="fsf-items-scroll"><div id="fsf-items"></div></div>
        </div>
        <div id="fsf-form-wrap"></div>
    </div>
</div>

<script>
const FSF_BASE = '<?php echo $_fsf_api; ?>';
const FSF_API  = FSF_BASE + '/financial-schedules';
const fsf_$ = id => document.getElementById(id);
function fsf_headers(extra = {}) { const t = window.ew && window.ew.API_JWT_TOKEN; return t ? { ...extra, 'X-Authorization': 'Bearer ' + t } : extra; }
const fsf_esc = v => String(v ?? '').replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
let fsf_list = [], fsf_current = null;

async function fsf_api(method, path, body) {
    const res = await fetch(FSF_API + path, { method, credentials: 'same-origin', headers: fsf_headers({ 'Content-Type': 'application/json' }), body: body ? JSON.stringify(body) : undefined });
    return res.json();
}

function fsf_blank() {
    return { format_id: null, account_code: '', format_name: '', group_dimension: 'category', columns: [{ key: 'particulars', label: 'PARTICULARS', type: 'text' }, { key: 'amount', label: 'AMOUNT', type: 'money' }], has_sections: false, section_labels: [], title_template: '', show_signature_block: false, source_type: 'manual', registry_kind: null, footnote: '', active: true };
}

async function fsf_loadList() {
    const json = await fsf_api('GET', '/formats');
    fsf_list = json.success ? (json.data || []) : [];
    fsf_renderList();
}
function fsf_renderList() {
    const q = (fsf_$('fsf-search').value || '').trim().toLowerCase();
    const shown = q ? fsf_list.filter(f => f.account_code.toLowerCase().includes(q) || f.format_name.toLowerCase().includes(q) || (f.account_title || '').toLowerCase().includes(q)) : fsf_list;
    fsf_$('fsf-count').textContent = fsf_list.length ? `${shown.length} of ${fsf_list.length} format${fsf_list.length === 1 ? '' : 's'}` : '';
    fsf_$('fsf-items').innerHTML = shown.length ? shown.map(f => `<div class="fsf-item${fsf_current && fsf_current.format_id === f.format_id ? ' active' : ''}" data-id="${f.format_id}">
        <span class="fsf-code">${fsf_esc(f.account_code)}</span><span class="fsf-nm">${fsf_esc(f.format_name)} &middot; ${fsf_esc(f.source_type)}${f.active ? '' : ' &middot; inactive'}</span>
    </div>`).join('') : `<div class="fsf-empty">${fsf_list.length ? 'No format matches your search.' : 'No custom formats yet.'}</div>`;
    fsf_$('fsf-items').querySelectorAll('.fsf-item[data-id]').forEach(el => el.addEventListener('click', () => {
        const f = fsf_list.find(x => x.format_id === Number(el.dataset.id));
        if (f) fsf_edit(JSON.parse(JSON.stringify(f)));
    }));
}

function fsf_edit(f) { fsf_current = f; fsf_renderForm(); fsf_renderList(); }
fsf_$('fsf-new').addEventListener('click', () => fsf_edit(fsf_blank()));
fsf_$('fsf-search').addEventListener('input', fsf_renderList);

const FSF_COL_TYPES = ['text', 'date', 'money', 'aging', 'monthly'];

function fsf_renderForm() {
    const f = fsf_current;
    const wrap = fsf_$('fsf-form-wrap');
    if (!f) { wrap.innerHTML = '<div class="fsf-form"><div class="fsf-empty">Pick a format to edit, or add a new one.</div></div>'; return; }
    wrap.innerHTML = `<div class="fsf-form">
        <div id="fsf-msg"></div>
        <div class="fsf-row">
            <div class="fsf-f"><label class="fsf-lbl">Account code *</label><input id="fsf-account" class="fsf-in" placeholder="e.g. 1-01-01-020" value="${fsf_esc(f.account_code)}"></div>
            <div class="fsf-f"><label class="fsf-lbl">Format name *</label><input id="fsf-name" class="fsf-in" placeholder="e.g. SCHEDULE OF PETTY CASH" value="${fsf_esc(f.format_name)}"></div>
        </div>
        <div class="fsf-row">
            <div class="fsf-f"><label class="fsf-lbl">Grouping</label><select id="fsf-dim">
                ${['rc_project', 'rc_officer', 'category', 'flat', 'bank_monthly'].map(v => `<option value="${v}"${f.group_dimension === v ? ' selected' : ''}>${v}</option>`).join('')}
            </select></div>
            <div class="fsf-f"><label class="fsf-lbl">Source</label><select id="fsf-source">
                <option value="manual"${f.source_type === 'manual' ? ' selected' : ''}>manual (typed rows)</option>
                <option value="registry"${f.source_type === 'registry' ? ' selected' : ''}>registry (Petty Cash / Collecting Officers)</option>
                <option value="gl"${f.source_type === 'gl' ? ' selected' : ''}>gl (general ledger, default logic)</option>
            </select></div>
            <div class="fsf-f" id="fsf-regkind-wrap" style="${f.source_type === 'registry' ? '' : 'display:none;'}"><label class="fsf-lbl">Registry</label><select id="fsf-regkind">
                <option value="petty_cash"${f.registry_kind === 'petty_cash' ? ' selected' : ''}>petty_cash</option>
                <option value="collecting_officer"${f.registry_kind === 'collecting_officer' ? ' selected' : ''}>collecting_officer</option>
            </select></div>
            <div class="fsf-f"><label class="fsf-lbl">Normal side</label><select id="fsf-normside">
                <option value="debit"${(f.normal_side || 'debit') === 'debit' ? ' selected' : ''}>debit (assets)</option>
                <option value="credit"${f.normal_side === 'credit' ? ' selected' : ''}>credit (liabilities)</option>
            </select></div>
        </div>
        <div class="fsf-row">
            <div class="fsf-f"><label class="fsf-lbl">Title override (optional)</label><input id="fsf-title" class="fsf-in" placeholder="defaults to the format name" value="${fsf_esc(f.title_template || '')}"></div>
            <div class="fsf-f"><label class="fsf-lbl">Grand total caption (optional)</label><input id="fsf-grandlabel" class="fsf-in" placeholder="defaults to GRAND TOTAL" value="${fsf_esc(f.grand_total_label || '')}"></div>
        </div>
        <div class="fsf-f"><label class="fsf-lbl">Footnote (optional)</label><textarea id="fsf-footnote" rows="2">${fsf_esc(f.footnote || '')}</textarea></div>
        <label class="fsf-chk"><input type="checkbox" id="fsf-sigblock" ${f.show_signature_block ? 'checked' : ''}> Show Prepared by / Reviewed by / Certified Correct block</label>
        <label class="fsf-chk"><input type="checkbox" id="fsf-active" ${f.active ? 'checked' : ''}> Active</label>

        <div class="fsf-sub">Columns<span class="fsf-add" id="fsf-col-add">+ Add column</span></div>
        <div class="fsf-grid-rows" id="fsf-cols"></div>

        <label class="fsf-chk"><input type="checkbox" id="fsf-hassec" ${f.has_sections ? 'checked' : ''}> Split into labelled sections (e.g. "01 - ADVANCES")</label>
        <div id="fsf-sections-block" style="${f.has_sections ? '' : 'display:none;'}">
            <div class="fsf-sub">Sections<span class="fsf-add" id="fsf-sec-add">+ Add section</span></div>
            <div class="fsf-grid-rows" id="fsf-secs"></div>
        </div>

        <div class="fsf-actions">
            ${f.format_id ? '<button type="button" class="nha-btn-hdr" id="fsf-delete" style="color:#B91C1C;">Delete</button>' : ''}
            <button type="button" class="nha-btn-hdr" id="fsf-save">Save</button>
        </div>
    </div>`;

    fsf_$('fsf-source').addEventListener('change', () => { fsf_$('fsf-regkind-wrap').style.display = fsf_$('fsf-source').value === 'registry' ? '' : 'none'; });
    fsf_$('fsf-hassec').addEventListener('change', () => { fsf_$('fsf-sections-block').style.display = fsf_$('fsf-hassec').checked ? '' : 'none'; });
    fsf_renderCols(f.columns || []);
    fsf_renderSecs(f.section_labels || []);
    fsf_$('fsf-col-add').addEventListener('click', () => { f.columns.push({ key: '', label: '', type: 'text' }); fsf_renderCols(f.columns); });
    fsf_$('fsf-sec-add').addEventListener('click', () => { f.section_labels.push({ key: '', label: '' }); fsf_renderSecs(f.section_labels); });
    fsf_$('fsf-save').addEventListener('click', fsf_save);
    if (f.format_id) fsf_$('fsf-delete').addEventListener('click', fsf_delete);
}

function fsf_renderCols(cols) {
    fsf_$('fsf-cols').innerHTML = cols.map((c, i) => `<div class="fsf-grid-row" data-i="${i}">
        <input class="fsf-in fsf-col-key" placeholder="key" value="${fsf_esc(c.key)}" style="max-width:140px;">
        <input class="fsf-in fsf-col-label" placeholder="LABEL" value="${fsf_esc(c.label)}">
        <select class="fsf-col-type" style="max-width:110px;">${FSF_COL_TYPES.map(t => `<option value="${t}"${c.type === t ? ' selected' : ''}>${t}</option>`).join('')}</select>
        <button type="button" class="fsf-ico-btn" title="Move up">&uarr;</button>
        <button type="button" class="fsf-ico-btn" title="Move down">&darr;</button>
        <button type="button" class="fsf-ico-btn" title="Remove">&times;</button>
    </div>`).join('') || '<div class="fsf-empty">No columns yet — add at least one.</div>';
    fsf_wireRows('fsf-cols', cols, fsf_renderCols);
}
function fsf_renderSecs(secs) {
    fsf_$('fsf-secs').innerHTML = secs.map((s, i) => `<div class="fsf-grid-row" data-i="${i}">
        <input class="fsf-in fsf-sec-key" placeholder="key" value="${fsf_esc(s.key)}" style="max-width:140px;">
        <input class="fsf-in fsf-sec-label" placeholder="01 - ADVANCES" value="${fsf_esc(s.label)}">
        <button type="button" class="fsf-ico-btn" title="Move up">&uarr;</button>
        <button type="button" class="fsf-ico-btn" title="Move down">&darr;</button>
        <button type="button" class="fsf-ico-btn" title="Remove">&times;</button>
    </div>`).join('') || '<div class="fsf-empty">No sections yet.</div>';
    fsf_wireRows('fsf-secs', secs, fsf_renderSecs);
}
function fsf_wireRows(containerId, arr, renderFn) {
    const rows = fsf_$(containerId).querySelectorAll('.fsf-grid-row');
    rows.forEach(row => {
        const i = Number(row.dataset.i);
        const btns = row.querySelectorAll('.fsf-ico-btn');
        btns[0].addEventListener('click', () => { if (i > 0) { [arr[i - 1], arr[i]] = [arr[i], arr[i - 1]]; renderFn(arr); } });
        btns[1].addEventListener('click', () => { if (i < arr.length - 1) { [arr[i + 1], arr[i]] = [arr[i], arr[i + 1]]; renderFn(arr); } });
        btns[2].addEventListener('click', () => { arr.splice(i, 1); renderFn(arr); });
    });
}

function fsf_readCols() {
    return [...fsf_$('fsf-cols').querySelectorAll('.fsf-grid-row')].map(row => ({
        key: row.querySelector('.fsf-col-key').value.trim(),
        label: row.querySelector('.fsf-col-label').value.trim(),
        type: row.querySelector('.fsf-col-type').value,
    })).filter(c => c.key && c.label);
}
function fsf_readSecs() {
    return [...fsf_$('fsf-secs').querySelectorAll('.fsf-grid-row')].map(row => ({
        key: row.querySelector('.fsf-sec-key').value.trim(),
        label: row.querySelector('.fsf-sec-label').value.trim(),
    })).filter(s => s.key && s.label);
}

function fsf_msg(text, ok) { fsf_$('fsf-msg').innerHTML = text ? `<div class="fsf-msg ${ok ? 'ok' : 'err'}">${fsf_esc(text)}</div>` : ''; }

async function fsf_save() {
    const payload = {
        account_code: fsf_$('fsf-account').value.trim(),
        format_name: fsf_$('fsf-name').value.trim(),
        group_dimension: fsf_$('fsf-dim').value,
        source_type: fsf_$('fsf-source').value,
        registry_kind: fsf_$('fsf-source').value === 'registry' ? fsf_$('fsf-regkind').value : null,
        title_template: fsf_$('fsf-title').value.trim(),
        grand_total_label: fsf_$('fsf-grandlabel').value.trim(),
        normal_side: fsf_$('fsf-normside').value,
        footnote: fsf_$('fsf-footnote').value.trim(),
        show_signature_block: fsf_$('fsf-sigblock').checked,
        active: fsf_$('fsf-active').checked,
        columns: fsf_readCols(),
        has_sections: fsf_$('fsf-hassec').checked,
        section_labels: fsf_readSecs(),
    };
    const json = fsf_current.format_id ? await fsf_api('PUT', `/formats/${fsf_current.format_id}`, payload) : await fsf_api('POST', '/formats', payload);
    if (!json.success) { fsf_msg(json.message || 'Failed to save.', false); return; }
    fsf_msg('Saved.', true);
    await fsf_loadList();
    const saved = fsf_list.find(x => x.format_id === (json.format_id || (fsf_current && fsf_current.format_id)));
    if (saved) fsf_edit(JSON.parse(JSON.stringify(saved)));
}

async function fsf_delete() {
    if (!fsf_current || !fsf_current.format_id) return;
    if (!confirm('Delete this format? The account falls back to its default schedule layout.')) return;
    const json = await fsf_api('DELETE', `/formats/${fsf_current.format_id}`);
    if (!json.success) { fsf_msg(json.message || 'Failed to delete.', false); return; }
    fsf_current = null;
    await fsf_loadList();
    fsf_renderForm();
}

fsf_loadList();
</script>
