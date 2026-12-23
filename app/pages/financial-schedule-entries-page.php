<?php
namespace PHPMaker2024\FIMS;
@session_start();
$_fse_api = Config('API.FIMS_URL');
/*
 * financial-schedule-entries-page.php — sub-route /FinancialSchedulesPage/entries of FinancialSchedulesPage.
 *
 * The manual data-entry grid behind a 'manual'-source Schedule of Accounts Format (Schedule of Accounts
 * Format Setup page): pick an account that has one, pick an as-of date (a new one or an existing
 * snapshot), and type in its rows — section (if the format has them), group label (the bold header a
 * row falls under), and the format's own columns. Replaces the offline Excel working papers for
 * accounts with no live DB source (e.g. Loans Receivable-LGU, its Allowance for Impairment, Due from
 * NGO/CSO) directly: FinancialScheduleService::schedule() reads the latest snapshot on or before the
 * schedule's as-of date straight out of fims.financial_schedule_entries.
 * API: GET /financial-schedules/formats, /entries/dates, /entries; POST/PUT/DELETE /financial-schedules/entries.
 */
?>

<link rel="stylesheet" href="/_shared/css/nha-fims.css?v=<?= @filemtime($_SERVER['DOCUMENT_ROOT'] . '/_shared/css/nha-fims.css') ?>" />

<style>
#fse-root .fse-fl { display:flex;flex-wrap:wrap;gap:14px 18px;align-items:flex-end; }
#fse-root .fse-f { display:flex;flex-direction:column;gap:4px; }
#fse-root .fse-lbl { font-size:11px;font-weight:600;text-transform:uppercase;letter-spacing:.04em;color:var(--afims-text-muted, #62657E); }
#fse-root .fse-in, #fse-root select { box-sizing:border-box;padding:9px 12px;font-size:14px;font-family:inherit;color:var(--afims-text, #1A1B21);background:var(--afims-surface, #fff);border:1px solid var(--afims-border, #E4ECF2);border-radius:8px;min-height:38px; }
#fse-root .fse-sheet { background:var(--afims-surface, #fff);border:1px solid var(--afims-border, #E4ECF2);border-radius:10px;padding:18px;overflow-x:auto; }
#fse-root table.fse-grid { width:100%;border-collapse:collapse;font-size:13px; }
#fse-root table.fse-grid th { text-align:left;font-size:11px;text-transform:uppercase;color:var(--afims-text-muted, #62657E);padding:6px 8px;border-bottom:1px solid var(--afims-border, #E4ECF2); }
#fse-root table.fse-grid td { padding:4px 6px;vertical-align:top; }
#fse-root table.fse-grid input, #fse-root table.fse-grid select { width:100%;box-sizing:border-box;padding:6px 8px;font-size:13px;border:1px solid var(--afims-border, #E4ECF2);border-radius:6px; }
#fse-root .fse-aging { display:flex;gap:3px; }
#fse-root .fse-aging input { min-width:0; }
#fse-root .fse-row-btn { border:1px solid var(--afims-border, #E4ECF2);background:#fff;border-radius:6px;width:28px;height:28px;cursor:pointer; }
#fse-root .fse-add { margin-top:10px;font-size:12.5px;font-weight:600;color:var(--afims-primary, #0035A9);cursor:pointer; }
#fse-root .fse-empty { padding:36px 12px;text-align:center;color:var(--afims-text-muted, #62657E);font-size:13px; }
#fse-root .fse-msg { font-size:12.5px;padding:8px 12px;border-radius:8px;margin-bottom:10px; }
#fse-root .fse-msg.ok { background:#ECFDF5;color:#065F46; }
#fse-root .fse-msg.err { background:#FEF2F2;color:#991B1B; }
#fse-root .fse-dates { display:flex;gap:6px;flex-wrap:wrap; }
#fse-root .fse-date-chip { font-size:11.5px;padding:4px 9px;border:1px solid var(--afims-border, #E4ECF2);border-radius:999px;cursor:pointer; }
#fse-root .fse-date-chip.active { background:var(--afims-primary, #0035A9);color:#fff;border-color:var(--afims-primary, #0035A9); }
</style>

<div id="fse-root" class="nha-root">
    <div class="app-page-header no-print">
        <div class="app-page-header-icon">
            <svg width="22" height="22" fill="none" viewBox="0 0 24 24" stroke="#fff" stroke-width="1.8"><path stroke-linecap="round" stroke-linejoin="round" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/></svg>
        </div>
        <div>
            <h1 class="app-page-title">Schedule of Accounts Manual Entries</h1>
            <p class="app-page-subtitle">Type in the rows of a manually-maintained Schedule of Accounts — one snapshot per as-of date.</p>
        </div>
        <div class="app-page-header-actions">
            <a href="/FinancialSchedulesPage" class="nha-btn-hdr">&larr; Back to Schedule of Accounts</a>
            <a href="/FinancialSchedulesPage/format-setup" class="nha-btn-hdr">Manage Formats</a>
        </div>
    </div>

    <div class="nha-filters no-print">
        <div class="fse-fl">
            <div class="fse-f">
                <label class="fse-lbl" for="fse-account">Account <span style="color:#DC2626;">*</span></label>
                <select id="fse-account" class="fse-in" style="min-width:320px;"><option value="">Choose a manual-source account…</option></select>
            </div>
            <div class="fse-f">
                <label class="fse-lbl" for="fse-asof">As of</label>
                <input type="date" id="fse-asof" class="fse-in">
            </div>
        </div>
        <div class="fse-f" id="fse-dates-wrap" style="margin-top:10px;display:none;">
            <label class="fse-lbl">Existing snapshots</label>
            <div class="fse-dates" id="fse-dates"></div>
        </div>
    </div>

    <div class="fse-sheet" id="fse-sheet"><div class="fse-empty">Choose an account and an as-of date.</div></div>
</div>

<script>
const FSE_BASE = '<?php echo $_fse_api; ?>';
const FSE_API  = FSE_BASE + '/financial-schedules';
const fse_$ = id => document.getElementById(id);
function fse_headers(extra = {}) { const t = window.ew && window.ew.API_JWT_TOKEN; return t ? { ...extra, 'X-Authorization': 'Bearer ' + t } : extra; }
const fse_esc = v => String(v ?? '').replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
const fse_today = () => { const d = new Date(); return d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0') + '-' + String(d.getDate()).padStart(2, '0'); };

let fse_formats = [], fse_format = null, fse_rows = [];

async function fse_api(method, path, body) {
    const res = await fetch(FSE_API + path, { method, credentials: 'same-origin', headers: fse_headers({ 'Content-Type': 'application/json' }), body: body ? JSON.stringify(body) : undefined });
    return res.json();
}

async function fse_init() {
    fse_$('fse-asof').value = fse_today();
    const json = await fse_api('GET', '/formats');
    fse_formats = json.success ? (json.data || []).filter(f => f.source_type === 'manual' && f.active) : [];
    fse_$('fse-account').innerHTML = '<option value="">Choose a manual-source account…</option>' + fse_formats.map(f => `<option value="${fse_esc(f.account_code)}">${fse_esc(f.account_code)} — ${fse_esc(f.format_name)}</option>`).join('');
    fse_$('fse-account').addEventListener('change', fse_onAccountChange);
    fse_$('fse-asof').addEventListener('change', fse_loadRows);
}

async function fse_onAccountChange() {
    const code = fse_$('fse-account').value;
    fse_format = fse_formats.find(f => f.account_code === code) || null;
    if (!code) { fse_$('fse-dates-wrap').style.display = 'none'; fse_$('fse-sheet').innerHTML = '<div class="fse-empty">Choose an account and an as-of date.</div>'; return; }
    const json = await fse_api('GET', `/entries/dates?account=${encodeURIComponent(code)}`);
    const dates = json.success ? (json.data || []) : [];
    fse_$('fse-dates-wrap').style.display = dates.length ? '' : 'none';
    fse_$('fse-dates').innerHTML = dates.map(d => `<span class="fse-date-chip" data-d="${fse_esc(d)}">${fse_esc(String(d).split('T')[0])}</span>`).join('');
    fse_$('fse-dates').querySelectorAll('.fse-date-chip').forEach(el => el.addEventListener('click', () => { fse_$('fse-asof').value = el.dataset.d; fse_loadRows(); }));
    fse_loadRows();
}

function fse_blankRow() {
    const rd = {};
    (fse_format.columns || []).forEach(c => { rd[c.key] = c.type === 'aging' ? { total: '', current: '', long_term: '', dormant: '' } : ''; });

    return { entry_id: null, account_code: fse_format.account_code, as_of_date: fse_$('fse-asof').value, section_key: (fse_format.section_labels || [])[0]?.key || null, group_label: '', subgroup_label: '', row_data: rd, sort_order: fse_rows.length };
}

async function fse_loadRows() {
    if (!fse_format) return;
    const asOf = fse_$('fse-asof').value || fse_today();
    const json = await fse_api('GET', `/entries?account=${encodeURIComponent(fse_format.account_code)}&as_of=${asOf}`);
    fse_rows = json.success ? (json.data || []) : [];
    fse_rows.forEach(r => (fse_format.columns || []).forEach(c => { if (c.type === 'aging' && (typeof r.row_data[c.key] !== 'object' || !r.row_data[c.key])) r.row_data[c.key] = { total: '', current: '', long_term: '', dormant: '' }; else if (r.row_data[c.key] === undefined) r.row_data[c.key] = ''; }));
    fse_render();
}

function fse_cellInput(col, row, i) {
    if (col.type === 'aging') {
        const v = row.row_data[col.key] || {};
        return `<div class="fse-aging">${['total', 'current', 'long_term', 'dormant'].map(k => `<input type="number" step="0.01" data-i="${i}" data-key="${col.key}" data-sub="${k}" class="fse-aging-in" placeholder="${k}" value="${fse_esc(v[k])}">`).join('')}</div>`;
    }
    const type = col.type === 'money' ? 'number' : (col.type === 'date' ? 'date' : 'text');
    return `<input type="${type}" ${type === 'number' ? 'step="0.01"' : ''} data-i="${i}" data-key="${col.key}" class="fse-cell-in" value="${fse_esc(row.row_data[col.key])}">`;
}

function fse_render() {
    const sheet = fse_$('fse-sheet');
    if (!fse_format) { sheet.innerHTML = '<div class="fse-empty">Choose an account and an as-of date.</div>'; return; }
    const cols = fse_format.columns || [];
    const hasSec = fse_format.has_sections && (fse_format.section_labels || []).length;
    let html = `<div id="fse-msg"></div><table class="fse-grid"><thead><tr>
        ${hasSec ? '<th>Section</th>' : ''}<th>Group label</th><th>Subgroup <span style="font-weight:400;text-transform:none;">(optional)</span></th>${cols.map(c => `<th>${fse_esc(c.label)}</th>`).join('')}<th></th>
    </tr></thead><tbody>`;
    fse_rows.forEach((r, i) => {
        html += `<tr data-i="${i}">
            ${hasSec ? `<td><select class="fse-sec-in" data-i="${i}">${fse_format.section_labels.map(s => `<option value="${fse_esc(s.key)}"${r.section_key === s.key ? ' selected' : ''}>${fse_esc(s.label)}</option>`).join('')}</select></td>` : ''}
            <td><input class="fse-grp-in" data-i="${i}" value="${fse_esc(r.group_label)}"></td>
            <td><input class="fse-sub-in" data-i="${i}" value="${fse_esc(r.subgroup_label)}"></td>
            ${cols.map(c => `<td>${fse_cellInput(c, r, i)}</td>`).join('')}
            <td style="white-space:nowrap;"><button type="button" class="fse-row-btn" data-act="save" data-i="${i}" title="Save">&#10003;</button> <button type="button" class="fse-row-btn" data-act="del" data-i="${i}" title="Delete">&times;</button></td>
        </tr>`;
    });
    html += '</tbody></table><div class="fse-add" id="fse-add-row">+ Add row</div>';
    sheet.innerHTML = html;

    sheet.querySelectorAll('.fse-grp-in').forEach(el => el.addEventListener('input', () => { fse_rows[Number(el.dataset.i)].group_label = el.value; }));
    sheet.querySelectorAll('.fse-sub-in').forEach(el => el.addEventListener('input', () => { fse_rows[Number(el.dataset.i)].subgroup_label = el.value; }));
    if (hasSec) sheet.querySelectorAll('.fse-sec-in').forEach(el => el.addEventListener('change', () => { fse_rows[Number(el.dataset.i)].section_key = el.value; }));
    sheet.querySelectorAll('.fse-cell-in').forEach(el => el.addEventListener('input', () => { fse_rows[Number(el.dataset.i)].row_data[el.dataset.key] = el.value; }));
    sheet.querySelectorAll('.fse-aging-in').forEach(el => el.addEventListener('input', () => { fse_rows[Number(el.dataset.i)].row_data[el.dataset.key][el.dataset.sub] = el.value; }));
    sheet.querySelectorAll('[data-act="save"]').forEach(el => el.addEventListener('click', () => fse_saveRow(Number(el.dataset.i))));
    sheet.querySelectorAll('[data-act="del"]').forEach(el => el.addEventListener('click', () => fse_deleteRow(Number(el.dataset.i))));
    fse_$('fse-add-row').addEventListener('click', () => { fse_rows.push(fse_blankRow()); fse_render(); });
}

function fse_msg(text, ok) { const el = fse_$('fse-msg'); if (el) el.innerHTML = text ? `<div class="fse-msg ${ok ? 'ok' : 'err'}">${fse_esc(text)}</div>` : ''; }

async function fse_saveRow(i) {
    const r = fse_rows[i];
    const payload = { account_code: r.account_code, as_of_date: fse_$('fse-asof').value, section_key: r.section_key, group_label: r.group_label, subgroup_label: r.subgroup_label, row_data: r.row_data, sort_order: i };
    const json = r.entry_id ? await fse_api('PUT', `/entries/${r.entry_id}`, payload) : await fse_api('POST', '/entries', payload);
    if (!json.success) { fse_msg(json.message || 'Failed to save the row.', false); return; }
    if (!r.entry_id) r.entry_id = json.entry_id;
    fse_msg('Row saved.', true);
    fse_onAccountChange();   // refresh the snapshot-dates chip list
}
async function fse_deleteRow(i) {
    const r = fse_rows[i];
    if (r.entry_id) {
        if (!confirm('Delete this row?')) return;
        const json = await fse_api('DELETE', `/entries/${r.entry_id}`);
        if (!json.success) { fse_msg(json.message || 'Failed to delete the row.', false); return; }
    }
    fse_rows.splice(i, 1);
    fse_render();
}

fse_init();
</script>
