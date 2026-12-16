<?php
namespace PHPMaker2024\FIMS;
@session_start();

/*
 * admin-fee-rates-page.php — Administration Fee Rates (API app/routes/admin_fee.php → AdminFeeService).
 * A rate is a percent and a status. Only one rate is Active at a time: it is the rate applied to each released project billing.
 * Saving a rate as Active makes the others Inactive. Accounting maintains the rates; everyone else sees them read-only.
 */
$_afr_api = rtrim((string) Config('API.FIMS_URL'), '/');
$_afr_api = preg_match('~/api$~', $_afr_api) ? $_afr_api : $_afr_api . '/api';
?>

<link rel="stylesheet" href="/_shared/css/nha-fims.css?v=<?= @filemtime($_SERVER['DOCUMENT_ROOT'] . '/_shared/css/nha-fims.css') ?>" />

<style>
#afr-root .afr-form { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 12px 16px; }
@media (max-width: 767.98px) { #afr-root .afr-form { grid-template-columns: minmax(0, 1fr); } }
</style>

<div id="afr-root" class="nha-root">

    <div class="app-page-header">
        <div class="app-page-header-icon">
            <svg width="22" height="22" fill="none" viewBox="0 0 24 24" stroke="#fff" stroke-width="1.8"><path stroke-linecap="round" stroke-linejoin="round" d="M9 14l6-6m-5.5.5h.01m4.99 5h.01M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16l3.5-2 3.5 2 3.5-2 3.5 2z"/></svg>
        </div>
        <div>
            <h1 class="app-page-title">Admin Fee Rates</h1>
            <p class="app-page-subtitle">The Active rate is applied to each released project billing.</p>
        </div>
        <div class="app-page-header-actions">
            <button id="afr-add" type="button" class="nha-btn-hdr" hidden>
                <svg width="13" height="13" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4v16m8-8H4"/></svg>
                Add Rate
            </button>
        </div>
    </div>

    <div class="nha-table-wrap">
        <div class="nha-tbl-scroll">
            <table class="nha-tbl">
                <thead><tr><th class="u-text-right">Rate</th><th>Status</th><th>Actions</th></tr></thead>
                <tbody id="afr-tbody"><tr><td colspan="3"><div class="nha-loader"><div class="nha-spinner-sm"></div> Loading…</div></td></tr></tbody>
            </table>
        </div>
    </div>

    <!-- ── RATE FORM ── -->
    <div class="nha-overlay" id="afr-overlay">
        <div class="nha-modal u-modal-sm" role="dialog" aria-modal="true" aria-labelledby="afr-m-title">
            <div class="nha-modal-hdr"><h3 class="nha-modal-title" id="afr-m-title">Add Rate</h3><button type="button" class="nha-modal-close" id="afr-m-close" aria-label="Close">&times;</button></div>
            <div class="nha-modal-body">
                <div class="afr-form">
                    <div class="nha-filter-group"><label class="nha-filter-label" for="afr-m-rate">Rate (%)</label><input id="afr-m-rate" type="number" step="0.0001" min="0" max="100" class="nha-filter-input"></div>
                    <div class="nha-filter-group"><label class="nha-filter-label" for="afr-m-active">Status</label><select id="afr-m-active" class="nha-filter-select"><option value="1">Active</option><option value="0">Inactive</option></select></div>
                </div>
                <div class="nha-error" id="afr-m-error" hidden></div>
            </div>
            <div class="nha-modal-foot">
                <button type="button" class="nha-btn nha-btn-ghost" id="afr-m-cancel">Cancel</button>
                <button type="button" class="nha-btn nha-btn-primary" id="afr-m-save">Save</button>
            </div>
        </div>
    </div>

</div><!-- /#afr-root -->

<script>
/* ══════════════════════════════════════════════════════════════
   ADMIN FEE RATES   prefix: afr_
═══════════════════════════════════════════════════════════════ */
const AFR_API = <?= json_encode($_afr_api) ?> + '/admin-fee';
const afr = { can: false, rates: [], editId: 0 };
const $afr = id => document.getElementById(id);
const afr_esc = v => String(v ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));

function afr_toast(msg, type = 'info') {
    if (window.Swal) Swal.mixin({ toast: true, position: 'top-end', showConfirmButton: false, timer: 3500 }).fire({ icon: type, title: msg });
}
// Give the path WITHOUT a leading slash (billings, billings/<id>/decide …); this adds it. On a sub-folder deployment
// _shared/subfolder-prefix.php puts the folder in front of every quoted string that starts with a slash, so a path written with one
// went out as …/api/admin-fee/fims-nha/billings (401 on dev-bms). The base (AF_API / AFR_API) already carries the folder.
async function afr_req(method, path, body) {
    const headers = { Accept: 'application/json' };
    const t = window.ew && window.ew.API_JWT_TOKEN;
    if (t) headers['X-Authorization'] = 'Bearer ' + t;
    if (body !== undefined) headers['Content-Type'] = 'application/json';
    const res = await fetch(AFR_API + '/' + String(path).replace(/^\/+/, ''), { method, credentials: 'same-origin', headers, body: body !== undefined ? JSON.stringify(body) : undefined });
    const json = await res.json().catch(() => ({}));
    if (!res.ok || json.success === false) { const e = new Error(json.message || 'HTTP ' + res.status); e.errors = json.errors || []; throw e; }
    return json;
}

async function afr_boot() {
    $afr('afr-add').addEventListener('click', () => afr_edit(null));
    ['afr-m-close', 'afr-m-cancel'].forEach(id => $afr(id).addEventListener('click', afr_close));
    $afr('afr-m-save').addEventListener('click', afr_save);
    document.addEventListener('keydown', e => { if (e.key === 'Escape') afr_close(); });
    window.PagePreloader?.show();
    try {
        await afr_load();
    } catch (e) {
        afr_toast(e.message, 'error');
    } finally {
        window.PagePreloader?.hide();
    }
}
if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', afr_boot); else afr_boot();

async function afr_load() {
    const r = await afr_req('GET', 'rates');
    afr.rates = r.data;
    afr.can = !!r.permissions?.accounting;
    $afr('afr-add').hidden = !afr.can;
    const tb = $afr('afr-tbody');
    if (!r.data.length) { tb.innerHTML = '<tr><td colspan="3"><div class="nha-empty nha-empty-sm"><span class="nha-empty-title">No rates yet.</span></div></td></tr>'; return; }
    tb.innerHTML = r.data.map(x => `<tr>
        <td class="u-text-right u-font-mono">${Number(x.rate).toLocaleString('en-PH', { maximumFractionDigits: 4 })}%</td>
        <td>${x.is_active ? '<span class="nha-bdg nha-bdg-green">Active</span>' : '<span class="nha-bdg nha-bdg-gray">Inactive</span>'}</td>
        <td class="u-nowrap">${afr.can ? `<button type="button" class="nha-btn-act" data-edit="${x.rate_id}">Edit</button>
            <button type="button" class="nha-btn-act afr-reject" data-delete="${x.rate_id}" title="Delete this rate">Delete</button>` : ''}</td></tr>`).join('');
    tb.querySelectorAll('[data-edit]').forEach(b => b.addEventListener('click', () => afr_edit(afr.rates.find(x => String(x.rate_id) === b.dataset.edit))));
    tb.querySelectorAll('[data-delete]').forEach(b => b.addEventListener('click', () => afr_delete(afr.rates.find(x => String(x.rate_id) === b.dataset.delete))));
}

// Delete a rate. The server refuses one already used by a billing (set it Inactive instead).
async function afr_delete(x) {
    const pct = Number(x.rate).toLocaleString('en-PH', { maximumFractionDigits: 4 }) + '%';
    const warn = x.is_active ? ' It is the Active rate — after deleting it, no rate is applied until you set another one Active.' : '';
    const ok = window.Swal
        ? (await Swal.fire({ title: `Delete the ${pct} rate?`, text: 'This cannot be undone.' + warn, icon: 'warning', showCancelButton: true, confirmButtonText: 'Delete' })).isConfirmed
        : window.confirm(`Delete the ${pct} rate? This cannot be undone.${warn}`);
    if (!ok) return;
    window.PagePreloader?.show();
    try {
        const r = await afr_req('DELETE', 'rates/' + x.rate_id);
        afr_toast(r.message, 'success');
        await afr_load();
    } catch (e) {
        afr_toast(e.message, 'error');
    } finally {
        window.PagePreloader?.hide();
    }
}

function afr_edit(x) {
    afr.editId = x ? x.rate_id : 0;
    $afr('afr-m-title').textContent = x ? 'Edit Rate' : 'Add Rate';
    $afr('afr-m-rate').value = x ? Number(x.rate) : '';
    $afr('afr-m-active').value = x && !x.is_active ? '0' : '1';
    $afr('afr-m-error').hidden = true;
    $afr('afr-overlay').classList.add('open');
}
function afr_close() { $afr('afr-overlay').classList.remove('open'); }

async function afr_save() {
    const body = { rate: $afr('afr-m-rate').value, is_active: $afr('afr-m-active').value === '1' };
    window.PagePreloader?.show();
    try {
        const r = await afr_req(afr.editId ? 'PUT' : 'POST', 'rates' + (afr.editId ? '/' + afr.editId : ''), body);
        afr_toast(r.message, 'success');
        afr_close();
        await afr_load();
    } catch (e) {
        const box = $afr('afr-m-error');
        box.innerHTML = afr_esc(e.message) + (e.errors.length ? '<ul>' + e.errors.map(m => `<li>${afr_esc(m)}</li>`).join('') + '</ul>' : '');
        box.hidden = false;
    } finally {
        window.PagePreloader?.hide();
    }
}
</script>
