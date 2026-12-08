<?php
/**
 * asset-disposal-form.php
 *
 * Disposed Asset — the pro-forma JEV window of Fixed Assets and Investment Property (Actions → Disposed Asset). API /infra-iar/disposal-proforma + /disposal-submit.
 *   - the OLD accounting entries (the asset's transfer JEV) come back REVERSED: what was a debit is now a credit and the other way round — for a donated asset the old credit,
 *     4-04-02-020 Donations in Kind, is the debit and the fixed-asset account the credit
 *   - the Book is the original submission's (read only); the user may edit the Particulars and the rows (account search, debit OR credit, add / remove rows); the entries must balance
 *     and credit the asset's own account
 *   - Submit creates the Journal Entry Voucher, sends it for approval and the asset becomes Demolished; an asset that is already Demolished shows its disposal JEV read only
 *
 * Included by fixed-assets-page.php and investment-property-page.php:  dsp_open(swa_id, onDone)  (onDone = the page's reload). Prefix: dsp_ / dsp-.
 */
$_dsp_api = $_mi_api ?? \PHPMaker2024\FIMS\Config('API.FIMS_URL');
?>

<style>
.dsp-k { font-size:11px;font-weight:600;text-transform:uppercase;letter-spacing:.04em;color:var(--afims-text-muted, #62657E); }
.dsp-v { font-size:13px;color:var(--afims-text, #1A1B21);margin-top:2px;word-break:break-word; }
.dsp-grid { display:grid;grid-template-columns:repeat(2, minmax(0, 1fr));gap:12px 24px; }
.dsp-card { border:1px solid var(--afims-border, #E4ECF2);border-radius:10px;padding:14px 16px;margin-bottom:14px; }
.dsp-card h4 { margin:0 0 10px;font-size:13px;font-weight:700;color:var(--afims-heading-fill, #000E3E); }
html.afims-dark[data-bs-theme="dark"] .dsp-card h4 { color:#FFFFFF; }
.dsp-in { width:100%;box-sizing:border-box;padding:9px 12px;font-size:14px;font-family:inherit;color:var(--afims-text, #1A1B21);background:var(--afims-surface, #FFFFFF);border:1px solid var(--afims-border, #E4ECF2);border-radius:8px; }
.dsp-in:focus { outline:none;border-color:var(--afims-primary, #0035A9); }
.dsp-in:disabled, .dsp-in[readonly] { background:var(--afims-surface-subtle, #F4F7FA);color:var(--afims-text-secondary, #5B5E73); }
.dsp-lbl { display:block;margin:0 0 4px;font-size:11px;font-weight:600;text-transform:uppercase;letter-spacing:.04em;color:var(--afims-text-muted, #62657E); }
.dsp-lbl i { color:#DC2626;font-style:normal; }
.dsp-note { margin:0 0 14px;padding:10px 14px;border-radius:8px;background:#FEF3C7;border:1px solid #F5D98B;color:#92400E;font-size:12px;font-weight:600; }
.dsp-note.ok { background:#ECF8F0;border-color:#B6DEC2;color:#166534; }
.dsp-err { display:none;margin-top:12px;padding:9px 12px;border-radius:8px;background:#FEE2E2;color:#991B1B;font-size:12px;font-weight:600; }
.dsp-err.show { display:block; }
/* the entries table: the pro-forma's design */
.dsp-jev { border:1px solid var(--afims-border, #E4ECF2);border-radius:12px;background:var(--afims-surface-subtle, #F4F7FA);font-size:13px; --dsp-cols:minmax(0,2.2fr) minmax(0,1.5fr) minmax(0,1.5fr); }
.dsp-head, .dsp-row { display:grid;grid-template-columns:var(--dsp-cols);align-items:center; }
.dsp-h { padding:10px 12px;font-size:12px;font-weight:700;color:var(--afims-text-secondary, #5B5E73); }
.dsp-h.c { text-align:center; }
.dsp-head { border-bottom:1px solid var(--afims-border, #E4ECF2); }
.dsp-row { background:var(--afims-surface, #FFFFFF);border-bottom:1px solid var(--afims-border, #E4ECF2); }
.dsp-row > div { padding:8px 12px;display:flex;align-items:center;gap:8px;min-height:44px;border-left:1px solid var(--afims-border, #E4ECF2); }
.dsp-row > div:first-child { border-left:none; }
.dsp-row .dsp-in { padding:6px 10px;min-height:36px; }
.dsp-row .dsp-fc { flex:1;min-width:0; }
.dsp-row .dsp-num { text-align:right; }
.dsp-row.total { background:var(--afims-surface-subtle, #F4F7FA);border-top:2px solid var(--afims-border, #E4ECF2);border-bottom:none;border-radius:0 0 11px 11px;font-weight:700; }
.dsp-row.total > div:first-child { justify-content:flex-end;text-transform:uppercase;font-size:12px;letter-spacing:.05em; }
.dsp-row.total > div { justify-content:space-between; }
.dsp-del { border:0;background:none;cursor:pointer;color:#DC2626;font-size:20px;line-height:1;padding:0 4px; }
.dsp-add { border:1px dashed var(--afims-primary, #0035A9);background:none;color:var(--afims-primary, #0035A9);border-radius:8px;padding:5px 12px;font-size:12px;font-weight:600;cursor:pointer;font-family:inherit; }
.dsp-top { display:flex;justify-content:flex-end;margin-bottom:10px; }
.dsp-msg { margin-top:8px;font-size:12px;font-weight:600;color:#DC2626;min-height:16px; }
/* searchable account */
.dsp-fc { position:relative; }
.dsp-fc-list { display:none;position:absolute;z-index:80;top:calc(100% + 4px);left:0;min-width:100%;width:max-content;max-width:min(560px, 90vw);max-height:240px;overflow:auto;background:var(--afims-surface, #fff);border:1px solid var(--afims-border, #d1d5db);border-radius:8px;box-shadow:0 8px 24px rgba(0,0,0,.14); }
.dsp-fc.open .dsp-fc-list { display:block; }
.dsp-fc-opt { padding:8px 12px;font-size:13px;cursor:pointer;white-space:normal;word-break:break-word; }
.dsp-fc-opt:hover { background:var(--afims-surface-subtle, #F4F7FA); }
.dsp-fc-opt.active { font-weight:600;color:var(--afims-primary, #0035A9); }
.dsp-fc-empty { padding:8px 12px;font-size:13px;color:var(--afims-text-secondary, #6b7280); }
@media (max-width:760px) { .dsp-grid { grid-template-columns:minmax(0, 1fr); } }
</style>

<div class="nha-overlay" id="dsp-overlay">
    <div class="nha-modal u-modal-lg">
        <div class="nha-modal-hdr">
            <h3 id="dsp-title">Pro-forma JEV — Disposed Asset</h3>
            <button type="button" class="nha-modal-close" id="dsp-close" aria-label="Close">&times;</button>
        </div>
        <div class="nha-modal-body" id="dsp-body"></div>
        <div class="nha-modal-foot">
            <button type="button" class="nha-btn nha-btn-ghost" id="dsp-cancel">Close</button>
            <button type="button" class="nha-btn nha-btn-primary" id="dsp-submit">Submit</button>
        </div>
    </div>
</div>

<script>
/* ══════════════════════════════════════════════════════════════
   DISPOSED ASSET — pro-forma JEV   prefix: dsp_   (GET /infra-iar/disposal-proforma, POST /infra-iar/disposal-submit)
═══════════════════════════════════════════════════════════════ */
const DSP_BASE = '<?php echo $_dsp_api; ?>';
const DSP_API  = DSP_BASE + '/infra-iar';
let dsp_data = null, dsp_done = null;
const dsp_$ = id => document.getElementById(id);
const dsp_esc = v => String(v ?? '').replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
const dsp_money = v => Number(v || 0).toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
const dsp_num = v => parseFloat(String(v ?? '').replace(/,/g, '')) || 0;
const dsp_dash = v => (v === null || v === undefined || v === '') ? '—' : dsp_esc(v);
function dsp_headers(extra = {}) {
    const t = window.ew && window.ew.API_JWT_TOKEN;
    return t ? { ...extra, 'X-Authorization': 'Bearer ' + t } : extra;
}
function dsp_showErr(m) { const e = dsp_$('dsp-err'); if (e) { e.textContent = m || ''; e.classList.toggle('show', !!m); } }

/* an account search box (any account of the chart: GET /po-dr/accounts?all=1&search=) */
function dsp_acctCombo(wrap) {
    const input = wrap.querySelector('.dsp-fc-text'), hid = wrap.querySelector('.dsp-code'), list = wrap.querySelector('.dsp-fc-list');
    let hits = [], seq = 0, timer = null;
    const label = a => a.account_code + ' - ' + a.account_title;
    const render = () => { list.innerHTML = hits.length ? hits.map((a, i) => '<div class="dsp-fc-opt' + (a.account_code === hid.value ? ' active' : '') + '" data-i="' + i + '">' + dsp_esc(label(a)) + '</div>').join('') : '<div class="dsp-fc-empty">No matching account</div>'; };
    const load = async () => {
        const mine = ++seq;
        try {
            const q = input.dataset.typing === '1' ? input.value.trim() : '';
            const res = await fetch(DSP_BASE + '/po-dr/accounts?all=1&search=' + encodeURIComponent(q), { credentials: 'same-origin', headers: dsp_headers() });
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
    input.addEventListener('blur', () => { wrap.classList.remove('open'); input.dataset.typing = '0'; sync(); });
    list.addEventListener('mousedown', e => {
        const o = e.target.closest('.dsp-fc-opt'); if (!o || !hits[Number(o.dataset.i)]) return;
        e.preventDefault();
        const a = hits[Number(o.dataset.i)];
        hid.value = a.account_code; hid.dataset.label = label(a); input.dataset.typing = '0'; wrap.classList.remove('open'); sync();
    });
    return { set: (code, lbl) => { hid.value = code || ''; hid.dataset.label = lbl || ''; sync(); } };
}

function dsp_addRow(e = {}) {
    const el = document.createElement('div');
    el.className = 'dsp-row dsp-erow';
    el.innerHTML = '<div><div class="dsp-fc"><input type="text" class="dsp-in dsp-fc-text" autocomplete="off" placeholder="Search an account…"><input type="hidden" class="dsp-code"><div class="dsp-fc-list"></div></div>'
        + '<button type="button" class="dsp-del" title="Remove row">&times;</button></div>'
        + '<div><input type="text" inputmode="decimal" class="dsp-in dsp-num dsp-d" placeholder="0.00"></div>'
        + '<div><input type="text" inputmode="decimal" class="dsp-in dsp-num dsp-c" placeholder="0.00"></div>';
    dsp_$('dsp-rows').appendChild(el);
    dsp_acctCombo(el.querySelector('.dsp-fc')).set(e.code, e.label);
    const d = el.querySelector('.dsp-d'), c = el.querySelector('.dsp-c');
    if (Number(e.debit) > 0) d.value = dsp_money(e.debit);
    if (Number(e.credit) > 0) c.value = dsp_money(e.credit);
    const clean = i => { i.value = i.value.replace(/[^0-9.,]/g, ''); };
    d.addEventListener('input', () => { clean(d); if (d.value) c.value = ''; dsp_recalc(); });          // a row is a debit OR a credit
    c.addEventListener('input', () => { clean(c); if (c.value) d.value = ''; dsp_recalc(); });
    d.addEventListener('blur', () => { if (d.value) d.value = dsp_money(dsp_num(d.value)); });
    c.addEventListener('blur', () => { if (c.value) c.value = dsp_money(dsp_num(c.value)); });
    el.querySelector('.dsp-del').addEventListener('click', () => { el.remove(); dsp_recalc(); });
    return el;
}
/* totals + the balance message; true when the entries balance */
function dsp_recalc() {
    let d = 0, c = 0;
    document.querySelectorAll('#dsp-rows .dsp-erow').forEach(el => { d += Math.round(dsp_num(el.querySelector('.dsp-d').value) * 100); c += Math.round(dsp_num(el.querySelector('.dsp-c').value) * 100); });
    const f = x => dsp_money(x / 100);
    dsp_$('dsp-td').textContent = f(d); dsp_$('dsp-tc').textContent = f(c);
    const bad = (d || c) && d !== c;
    dsp_$('dsp-msg').textContent = bad ? 'Not balanced: total debit ₱' + f(d) + ' and total credit ₱' + f(c) + ' are not equal (difference ₱' + f(Math.abs(d - c)) + ').' : '';
    return !bad;
}

async function dsp_open(id, onDone) {
    dsp_done = onDone || null;
    window.PagePreloader?.show();
    try {
        const res  = await fetch(`${DSP_API}/disposal-proforma?id=${encodeURIComponent(id)}`, { credentials: 'same-origin', headers: dsp_headers() });
        const json = await res.json();
        if (!json.success) throw new Error(json.message || 'Failed to load the pro-forma.');
        dsp_render(dsp_data = json.data);
        dsp_$('dsp-overlay').classList.add('open');
    } catch (e) {
        alert(e.message);
    } finally {
        window.PagePreloader?.hide();
    }
}

function dsp_render(d) {
    const kv = (k, v) => `<div><div class="dsp-k">${k}</div><div class="dsp-v">${v}</div></div>`;
    const ro = !!d.disposed;
    dsp_$('dsp-title').textContent = 'Pro-forma JEV — Disposed Asset — ' + (d.swa_number || '');
    dsp_$('dsp-submit').style.display = ro ? 'none' : '';
    dsp_$('dsp-cancel').textContent = ro ? 'Close' : 'Cancel';
    const head = `
        ${ro ? `<div class="dsp-note ok">This asset was already disposed — Journal Entry Voucher ${dsp_esc(d.jev?.jev_no || '')}${d.jev?.jev_status ? ' (' + dsp_esc(String(d.jev.jev_status).replace(/_/g, ' ')) + ')' : ''}. This is a preview; it cannot be submitted again.</div>`
              : ''}
        <div class="dsp-card"><h4>Asset</h4><div class="dsp-grid">
            ${kv(d.donated ? 'Donation Number' : 'SWA Number', dsp_dash(d.swa_number))}${kv('Regional Office / District Office', dsp_dash(d.requesting_office))}
            ${kv('Description', dsp_dash(d.project_name))}${kv('Category', dsp_dash(d.category))}
            ${kv('Acquisition Cost', '<strong>' + dsp_money(d.amount) + '</strong>')}${kv('Status', ro ? 'Demolished' : 'Existing')}
        </div></div>`;
    let body;
    if (ro) {
        const td = (d.rows || []).reduce((a, r) => a + Number(r.debit || 0), 0), tc = (d.rows || []).reduce((a, r) => a + Number(r.credit || 0), 0);
        body = `<div class="dsp-card"><h4>Pro-forma JEV</h4><div class="dsp-grid" style="margin-bottom:12px;">
                ${kv('JEV Number', dsp_dash(d.jev?.jev_no))}${kv('Book', dsp_dash(d.jev?.book_name))}
                ${kv('JEV Date', dsp_dash(String(d.jev?.jev_date || '').slice(0, 10)))}${kv('Status', dsp_dash(String(d.jev?.jev_status || '').replace(/_/g, ' ')))}
                <div style="grid-column:1 / -1;">${kv('Particulars', dsp_dash(d.jev?.particulars))}</div></div>
            <div class="dsp-jev"><div class="dsp-head"><div class="dsp-h">Account Code - Account Name</div><div class="dsp-h c">Debit (₱)</div><div class="dsp-h c">Credit (₱)</div></div>
            ${(d.rows || []).map(r => `<div class="dsp-row"><div>${dsp_esc(r.account_code + ' - ' + (r.account_title || ''))}</div><div style="justify-content:flex-end;">${Number(r.debit) > 0 ? dsp_money(r.debit) : ''}</div><div style="justify-content:flex-end;">${Number(r.credit) > 0 ? dsp_money(r.credit) : ''}</div></div>`).join('')}
            <div class="dsp-row total"><div>Total</div><div><span>₱</span><span>${dsp_money(td)}</span></div><div><span>₱</span><span>${dsp_money(tc)}</span></div></div></div></div>`;
    } else {
        body = `<div class="dsp-card"><h4>Pro-forma JEV</h4>
            <div style="max-width:50%;margin-bottom:12px;"><label class="dsp-lbl" for="dsp-book">Book</label>
                <input type="text" id="dsp-book" class="dsp-in" value="${dsp_esc(d.book_name || '')}" readonly tabindex="-1" data-id="${dsp_esc(d.book_id || '')}" title="The book of the original submission"></div>
            <div style="margin-bottom:12px;"><label class="dsp-lbl" for="dsp-part">Particulars <span style="text-transform:none;font-weight:400;">(optional)</span></label>
                <textarea id="dsp-part" class="dsp-in" rows="2" maxlength="2000" style="resize:vertical;">${dsp_esc(d.particulars || '')}</textarea></div>
            <div class="dsp-top"><button type="button" class="dsp-add" id="dsp-add">+ Add row</button></div>
            <div class="dsp-jev"><div class="dsp-head"><div class="dsp-h">Account Code - Account Name</div><div class="dsp-h c">Debit (₱)</div><div class="dsp-h c">Credit (₱)</div></div>
                <div id="dsp-rows"></div>
                <div class="dsp-row total"><div>Total</div><div><span>₱</span><span id="dsp-td">0.00</span></div><div><span>₱</span><span id="dsp-tc">0.00</span></div></div></div>
            <div class="dsp-msg" id="dsp-msg"></div>
            <div class="dsp-err" id="dsp-err"></div></div>`;
    }
    dsp_$('dsp-body').innerHTML = head + body;
    if (!ro) {
        (d.rows || []).forEach(r => dsp_addRow({ code: r.account_code, label: r.account_code + ' - ' + (r.account_title || ''), debit: Number(r.debit), credit: Number(r.credit) }));
        dsp_recalc();
        dsp_$('dsp-add').addEventListener('click', () => { const el = dsp_addRow({}); el.querySelector('.dsp-fc-text').focus(); });
    }
}

async function dsp_submit() {
    if (!dsp_data || dsp_data.disposed) return;
    if (!dsp_data.book_id) { dsp_showErr('The book of the original Journal Entry Voucher was not found.'); return; }
    const lines = [...document.querySelectorAll('#dsp-rows .dsp-erow')].map(el => ({ account_code: el.querySelector('.dsp-code').value, debit: dsp_num(el.querySelector('.dsp-d').value), credit: dsp_num(el.querySelector('.dsp-c').value) }));
    if (lines.length < 2) { dsp_showErr('A Journal Entry needs at least two lines (one debit, one credit).'); return; }
    if (lines.some(l => !l.account_code)) { dsp_showErr('Choose an account for every row.'); return; }
    if (lines.some(l => !(l.debit > 0 || l.credit > 0))) { dsp_showErr('Enter a debit or a credit amount for every row.'); return; }
    if (!dsp_recalc()) { dsp_showErr('The entries are not balanced — total debit and total credit must be equal.'); return; }
    if (!lines.some(l => l.account_code === dsp_data.asset_account && l.credit > 0)) { dsp_showErr('The disposal must CREDIT the asset\'s account (' + dsp_data.asset_account + ') to take it out of the books.'); return; }
    const confirmText = 'It is submitted for approval right away (Section Chief review). The asset will be marked Demolished.';
    if (window.Swal) {
        const ok = await window.Swal.fire({ icon: 'question', title: 'Submit this Journal Entry Voucher?', text: confirmText, showCancelButton: true,
            confirmButtonText: 'Submit', cancelButtonText: 'Cancel', confirmButtonColor: '#0f2045' });
        if (!ok.isConfirmed) return;
    } else if (!confirm('Submit this Journal Entry Voucher? ' + confirmText)) return;
    dsp_showErr('');
    const btn = dsp_$('dsp-submit');
    btn.disabled = true;
    window.PagePreloader?.show();
    try {
        const res  = await fetch(`${DSP_API}/disposal-submit`, { method: 'POST', credentials: 'same-origin', headers: dsp_headers({ 'Content-Type': 'application/json' }),
            body: JSON.stringify({ id: dsp_data.id, particulars: dsp_$('dsp-part').value.trim(), lines }) });
        const json = await res.json();
        if (!json.success) { dsp_showErr((json.errors?.length ? json.errors.join(' ') : null) || json.message || 'Failed to submit the Journal Entry Voucher.'); return; }
        dsp_$('dsp-overlay').classList.remove('open');
        alert(json.message || 'Submitted.');
        if (typeof dsp_done === 'function') dsp_done();
    } catch (e) {
        dsp_showErr(e.message);
    } finally {
        btn.disabled = false;
        window.PagePreloader?.hide();
    }
}

(function () {
    const run = () => {
        ['dsp-close', 'dsp-cancel'].forEach(id => dsp_$(id)?.addEventListener('click', () => dsp_$('dsp-overlay').classList.remove('open')));
        dsp_$('dsp-submit')?.addEventListener('click', dsp_submit);
    };
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', run); else run();
})();
</script>
