<?php
/**
 * CIBR Form — Cash In Bank Register entry (JS namespace: cibrf_). Lets the preparer search and pick
 * multiple RELEASED Disbursement Vouchers and register them as one CIBR entry. The bank account
 * isn't chosen here — CibrService derives it from the DVs' own released checks (fims.checks) and
 * requires them all to share the same one; this form previews it as each DV is added so a mismatch
 * is caught before Submit, not after.
 *
 * Ported from a sibling project's own form/cibr-form.php (same shell/flow: date + reference +
 * beginning balance + particulars, a DV search-and-add picker, a selected-DV table with a running
 * total, Save as Draft / Save & Post) — adapted to this project's actual backend
 * (app/services/CibrService.php + app/routes/cibr.php, not the source's own
 * CashInBankRegisterService/regional.* schema):
 *   - DV fields are dv_id/dv_no/claimant_name (fims.disbursement_vouchers), not
 *     voucher_id/voucher_number/payee_name;
 *   - the DV picker calls GET /cibr/eligible-dvs?search=&exclude_cibr_id= (this project's own
 *     endpoint — already filters to status=RELEASED and not linked to another entry) instead of the
 *     source's /voucher/list?check_status=RELEASED&exclude_with_cibr=1;
 *   - update is PUT /cibr/update/{id}, matching app/routes/cibr.php's own route verb (the source
 *     used PATCH).
 * No namespace declaration (matches every other file in app/pages/form/ — e.g.
 * budget-processing-form.php), so Config() is called fully qualified.
 *
 * Trigger: cibrf_open() for new, cibrf_open(cibrId) to edit a DRAFT. Included directly into
 * cibr-page.php (app/pages/cibr-page.php), which calls window.cibrf_onSaved() after a save to
 * reload its own list — same convention as budget-allocation-form.php/memo-req-page.php.
 */
$_cibrf_api = \PHPMaker2024\FIMS\Config('API.FIMS_URL');
?>

<style>
    #cibrf-overlay { display:none; position:fixed; inset:0; background:rgba(15,32,69,.65); backdrop-filter:blur(3px); z-index:99996; align-items:center; justify-content:center; padding:20px; }
    #cibrf-overlay.open { display:flex; }
    #cibrf-card { background:var(--afims-surface, #FFFFFF); border-radius:16px; box-shadow:0 32px 80px rgba(0,0,0,.28); width:760px; max-width:100%; max-height:94vh; display:flex; flex-direction:column; font-family:'IBM Plex Sans',sans-serif; }
    #cibrf-hdr { display:flex; align-items:center; gap:14px; padding:14px 22px; background:var(--afims-heading-fill, #000E3E); color:var(--afims-pure-white, #FFFFFF); border-radius:16px 16px 0 0; flex-shrink:0; }
    #cibrf-hdr-info  { flex:1; }
    #cibrf-hdr-title { font-size:14px; font-weight:700; }
    #cibrf-hdr-sub   { font-size:10px; color:var(--afims-text-disabled, #A9AAB8); margin-top:2px; text-transform:uppercase; letter-spacing:.05em; }
    #cibrf-close-btn { background:color-mix(in srgb, var(--afims-surface, #FFFFFF) 10%, transparent); border:none; cursor:pointer; color:var(--afims-text-disabled, #A9AAB8); display:flex; align-items:center; justify-content:center; width:30px; height:30px; border-radius:8px; font-size:18px; }
    #cibrf-close-btn:hover { color:var(--afims-pure-white, #FFFFFF); background:color-mix(in srgb, var(--afims-surface, #FFFFFF) 20%, transparent); }
    #cibrf-body { padding:20px 22px; overflow-y:auto; flex:1; }
    #cibrf-footer { padding:12px 22px; border-top:1px solid var(--afims-surface-subtle, #F4F7FA); display:flex; align-items:center; justify-content:space-between; background:var(--afims-surface, #FFFFFF); border-radius:0 0 16px 16px; flex-shrink:0; }

    .cibrf-label { display:block; font-size:11px; font-weight:700; text-transform:uppercase; letter-spacing:.05em; color:var(--afims-text-muted, #62657E); margin-bottom:6px; }
    .cibrf-input, .cibrf-select, .cibrf-textarea {
        width:100%; box-sizing:border-box; border:1px solid var(--afims-border, #E4ECF2); border-radius:8px;
        padding:0 12px; font-size:13px; font-family:'IBM Plex Sans',sans-serif; background:var(--afims-surface, #FFFFFF); color:var(--afims-text, #1A1B21);
        transition:border-color .15s, box-shadow .15s;
    }
    .cibrf-input, .cibrf-select { height:38px; }
    .cibrf-textarea { padding:10px 12px; min-height:60px; resize:vertical; }
    .cibrf-input:focus, .cibrf-select:focus, .cibrf-textarea:focus { outline:none; border-color:var(--afims-primary, #0035A9); box-shadow:0 0 0 3px rgba(59,130,246,.12); }
    .cibrf-row-2 { display:grid; grid-template-columns:1fr 1fr; gap:14px; margin-bottom:14px; }
    .cibrf-field { margin-bottom:14px; }

    .cibrf-btn { height:36px; padding:0 18px; border-radius:8px; font-size:12px; font-weight:600; cursor:pointer; font-family:'IBM Plex Sans',sans-serif; border:none; }
    .cibrf-btn-ghost { background:var(--afims-surface, #FFFFFF); border:1px solid var(--afims-border, #E4ECF2); color:var(--afims-text, #1A1B21); }
    .cibrf-btn-ghost:hover { background:var(--afims-surface-subtle, #F4F7FA); }
    .cibrf-btn-navy  { background:var(--afims-heading-fill, #000E3E); color:var(--afims-pure-white, #FFFFFF); }
    .cibrf-btn-navy:hover  { background:var(--afims-heading-fill, #000E3E); }
    .cibrf-btn-navy:disabled { background:var(--afims-border, #E4ECF2); cursor:not-allowed; }
    .cibrf-btn-green { background:var(--afims-success, #11A752); color:var(--afims-pure-white, #FFFFFF); }
    .cibrf-btn-green:hover { background:var(--afims-success-hover, #0C7539); }
    .cibrf-btn-green:disabled { background:var(--afims-border, #E4ECF2); cursor:not-allowed; }

    /* DV picker */
    #cibrf-dv-search-wrap { position:relative; }
    #cibrf-dv-search {
        width:100%; box-sizing:border-box; height:38px; border:1px solid var(--afims-border, #E4ECF2); border-radius:8px;
        padding:0 34px 0 12px; font-size:13px; font-family:'IBM Plex Sans',sans-serif;
    }
    #cibrf-dv-search:focus { outline:none; border-color:var(--afims-primary, #0035A9); box-shadow:0 0 0 3px rgba(59,130,246,.12); }
    #cibrf-dv-search:disabled { background:var(--afims-surface-subtle, #F4F7FA); color:var(--afims-text-disabled, #A9AAB8); cursor:not-allowed; }
    #cibrf-dv-dropdown {
        position:absolute; z-index:99999; width:100%; max-height:260px; overflow-y:auto;
        background:var(--afims-surface, #FFFFFF); border:1px solid var(--afims-border, #E4ECF2); border-radius:8px;
        box-shadow:0 8px 24px rgba(0,0,0,.12); margin-top:4px; padding:4px 0; list-style:none; display:none;
    }
    #cibrf-dv-dropdown li { padding:8px 12px; cursor:pointer; font-size:12.5px; color:var(--afims-text, #1A1B21); border-radius:4px; margin:0 4px; display:flex; justify-content:space-between; gap:10px; }
    #cibrf-dv-dropdown li:hover { background:var(--afims-surface-subtle, #F4F7FA); }
    #cibrf-dv-dropdown li.cibrf-no-res { color:var(--afims-text-disabled, #A9AAB8); cursor:default; font-style:italic; }
    #cibrf-dv-dropdown li.cibrf-no-res:hover { background:none; }
    .cibrf-dv-meta { color:var(--afims-text-disabled, #A9AAB8); font-size:11px; }

    .cibrf-sel-tbl { width:100%; border-collapse:collapse; font-size:12.5px; margin-top:10px; }
    .cibrf-sel-tbl th { background:var(--afims-surface-subtle, #F4F7FA); padding:8px 10px; text-align:left; font-size:10.5px; font-weight:700; color:var(--afims-text-muted, #62657E); text-transform:uppercase; letter-spacing:.04em; border-bottom:1px solid var(--afims-border, #E4ECF2); }
    .cibrf-sel-tbl td { padding:8px 10px; border-bottom:1px solid var(--afims-surface-subtle, #F4F7FA); color:var(--afims-heading, #000E3E); vertical-align:middle; }
    .cibrf-sel-tbl .num { text-align:right; font-family:'IBM Plex Mono',monospace; }
    .cibrf-sel-remove { background:none; border:none; color:var(--afims-danger, #DC3545); cursor:pointer; font-size:16px; line-height:1; padding:2px 6px; }
    .cibrf-sel-remove:hover { color:var(--afims-danger-text, #8F222D); }
    .cibrf-sel-empty { text-align:center; color:var(--afims-text-disabled, #A9AAB8); padding:20px; font-size:12.5px; }
    .cibrf-sel-total { display:flex; justify-content:space-between; align-items:center; padding:10px 12px; margin-top:8px; background:var(--afims-heading-fill, #000E3E); color:var(--afims-pure-white, #FFFFFF); border-radius:8px; font-size:13px; font-weight:700; }
    .cibrf-sel-total span:last-child { font-family:'IBM Plex Mono',monospace; }

    /* Bank account preview — derived from the selected DVs' own released checks, never picked here */
    #cibrf-bank-preview { margin-top:8px; font-size:12px; color:var(--afims-text-muted, #62657E); }
    #cibrf-bank-preview strong { color:var(--afims-heading, #000E3E); }
    #cibrf-bank-preview.cibrf-bank-mismatch { color:var(--afims-danger, #DC3545); font-weight:600; }
</style>

<div id="cibrf-overlay">
    <div id="cibrf-card">
        <div id="cibrf-hdr">
            <svg width="18" height="18" fill="none" viewBox="0 0 24 24" stroke="#93c5fd" stroke-width="1.5">
                <path stroke-linecap="round" stroke-linejoin="round" d="M3 10h18M7 15h1m4 0h1m-7 4h12a3 3 0 003-3V8a3 3 0 00-3-3H6a3 3 0 00-3 3v8a3 3 0 003 3z"/>
            </svg>
            <div id="cibrf-hdr-info">
                <div id="cibrf-hdr-title">New CIBR Entry</div>
                <div id="cibrf-hdr-sub">Cash In Bank Register</div>
            </div>
            <button id="cibrf-close-btn" type="button" onclick="cibrf_close()" title="Close">&times;</button>
        </div>

        <div id="cibrf-body">

            <div class="cibrf-row-2">
                <div>
                    <label class="cibrf-label">Registration Date <span style="color:var(--afims-danger, #DC3545);">*</span></label>
                    <input type="date" id="cibrf-date" class="cibrf-input" />
                </div>
                <div>
                    <label class="cibrf-label">Total DVs Selected</label>
                    <input type="text" id="cibrf-dv-count" class="cibrf-input" readonly value="0" style="background:var(--afims-surface-subtle, #F4F7FA);font-weight:700;" />
                </div>
            </div>

            <div class="cibrf-row-2">
                <div>
                    <label class="cibrf-label">Reference No. <span style="font-weight:500;color:var(--afims-text-disabled, #A9AAB8);text-transform:none;">(ADA / batch no., optional)</span></label>
                    <input type="text" id="cibrf-reference" class="cibrf-input" placeholder="e.g. ADA-2026-00123" />
                </div>
                <div>
                    <label class="cibrf-label">Beginning Balance <span style="font-weight:500;color:var(--afims-text-disabled, #A9AAB8);text-transform:none;">(Balance Forwarded)</span></label>
                    <input type="number" id="cibrf-beginning-balance" class="cibrf-input" step="0.01" min="0" placeholder="0.00" />
                </div>
            </div>

            <div class="cibrf-field">
                <label class="cibrf-label">Particulars <span style="font-weight:500;color:var(--afims-text-disabled, #A9AAB8);text-transform:none;">(optional)</span></label>
                <textarea id="cibrf-particulars" class="cibrf-textarea" placeholder="Remarks for this register entry…"></textarea>
            </div>

            <hr style="border:none;border-top:1px solid var(--afims-border, #E4ECF2);margin:4px 0 16px;">

            <div class="cibrf-field" style="margin-bottom:6px;">
                <label class="cibrf-label">Add Disbursement Vouchers <span style="color:var(--afims-danger, #DC3545);">*</span></label>
                <p style="margin:0 0 8px;font-size:11.5px;color:var(--afims-text-disabled, #A9AAB8);">Only RELEASED DVs not yet registered in another CIBR entry are offered.</p>
                <div id="cibrf-dv-search-wrap">
                    <input type="text" id="cibrf-dv-search" autocomplete="off"
                        placeholder="Search DV number or claimant…"
                        oninput="cibrf_dvInput()" onfocus="cibrf_dvFocus()" />
                    <span style="position:absolute;right:10px;top:50%;transform:translateY(-50%);pointer-events:none;color:var(--afims-text-disabled, #A9AAB8);">
                        <svg width="14" height="14" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>
                    </span>
                    <ul id="cibrf-dv-dropdown"></ul>
                </div>
            </div>

            <table class="cibrf-sel-tbl">
                <thead>
                    <tr><th>DV Number</th><th>Claimant</th><th class="num">Net Amount</th><th style="width:36px;"></th></tr>
                </thead>
                <tbody id="cibrf-sel-tbody">
                    <tr><td colspan="4" class="cibrf-sel-empty">No DVs added yet. Search above to add.</td></tr>
                </tbody>
            </table>

            <div id="cibrf-bank-preview"></div>

            <div class="cibrf-sel-total">
                <span>Total Amount</span>
                <span id="cibrf-sel-total-amt">₱ 0.00</span>
            </div>

        </div>

        <div id="cibrf-footer">
            <button type="button" class="cibrf-btn cibrf-btn-ghost" onclick="cibrf_close()">Cancel</button>
            <div style="display:flex;gap:10px;">
                <button type="button" class="cibrf-btn cibrf-btn-ghost" id="cibrf-btn-draft" onclick="cibrf_submit('DRAFT')">Save as Draft</button>
                <button type="button" class="cibrf-btn cibrf-btn-green" id="cibrf-btn-post" onclick="cibrf_submit('POSTED')">Save &amp; Post</button>
            </div>
        </div>
    </div>
</div>

<script>
/* ═══════════════════════════════════════════════════════════════
   CIBR Form — prefix: cibrf_
═══════════════════════════════════════════════════════════════ */
const CIBRF_API = {
    create:  '<?php echo $_cibrf_api; ?>' + '/cibr/add',
    update:  '<?php echo $_cibrf_api; ?>' + '/cibr/update/',
    read:    '<?php echo $_cibrf_api; ?>' + '/cibr/read/',
    dvSearch: '<?php echo $_cibrf_api; ?>' + '/cibr/eligible-dvs',
    banks:    '<?php echo $_cibrf_api; ?>' + '/cibr/bank-accounts',
};

let cibrf_editId      = null;
let cibrf_dvResults   = [];
let cibrf_selected    = new Map(); // dv_id -> { dv_id, dv_no, claimant_name, net_amount, bank_account_id }
let cibrf_searchTimer = null;
let cibrf_bankLabels  = null; // bank_account_id -> "Bank — Account (Number)", loaded once on first open

function cibrf_esc(s) {
    return String(s ?? '').replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;');
}
function cibrf_fmt(n) {
    return Number(n || 0).toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
}

async function cibrf_loadBankLabels() {
    if (cibrf_bankLabels) return cibrf_bankLabels;
    cibrf_bankLabels = new Map();
    try {
        const res = await fetch(`${CIBRF_API.banks}?all=1`, { credentials: 'same-origin' });
        const j   = await res.json();
        (j.data || []).forEach(b => cibrf_bankLabels.set(Number(b.bank_account_id), `${b.bank_name} — ${b.account_name} (${b.account_number})`));
    } catch (_) { /* preview just won't have a label; the id is still shown */ }
    return cibrf_bankLabels;
}

/* ── DV search dropdown ──────────────────────────────────────── */
function cibrf_dvInput() {
    clearTimeout(cibrf_searchTimer);
    cibrf_searchTimer = setTimeout(cibrf_dvSearch, 300);
}
function cibrf_dvFocus() {
    cibrf_dvSearch();
}

async function cibrf_dvSearch() {
    const q  = document.getElementById('cibrf-dv-search').value.trim();
    const ul = document.getElementById('cibrf-dv-dropdown');

    const params = new URLSearchParams();
    if (q) params.set('search', q);
    // Editing a DRAFT entry: let its own already-linked DVs still surface in the picker instead of
    // disappearing from search results now that they carry this entry's cibr_id.
    if (cibrf_editId) params.set('exclude_cibr_id', cibrf_editId);

    ul.innerHTML = '<li class="cibrf-no-res">Searching…</li>';
    ul.style.display = 'block';

    try {
        const res = await fetch(`${CIBRF_API.dvSearch}?${params.toString()}`, { credentials: 'same-origin' });
        const j   = await res.json();
        cibrf_dvResults = (j.success ? (j.data || []) : []);
        cibrf_dvRender();
    } catch (_) {
        ul.innerHTML = '<li class="cibrf-no-res">Could not load DVs.</li>';
    }
}

function cibrf_dvRender() {
    const ul = document.getElementById('cibrf-dv-dropdown');
    if (!cibrf_dvResults.length) {
        ul.innerHTML = '<li class="cibrf-no-res">No matching unregistered DVs found.</li>';
        ul.style.display = 'block';
        return;
    }
    ul.innerHTML = '';
    cibrf_dvResults.forEach(dv => {
        const checked = cibrf_selected.has(dv.dv_id);
        const li = document.createElement('li');
        li.innerHTML = `<span style="display:flex;align-items:center;gap:8px;">
                             <input type="checkbox" ${checked ? 'checked' : ''} style="pointer-events:none;">
                             <strong class="nha-mono">${cibrf_esc(dv.dv_no)}</strong> — ${cibrf_esc(dv.claimant_name || '—')}
                         </span>
                         <span class="cibrf-dv-meta">₱ ${cibrf_fmt(dv.net_amount)}</span>`;
        // Toggle on click; mousedown (not click) so it fires before the search input's blur would
        // otherwise close the dropdown. stopPropagation is required too: cibrf_toggleDv() rebuilds
        // this <ul> (innerHTML = '') synchronously, which detaches this very <li> from the DOM — if
        // the event were left to bubble, the document-level "click outside closes it" listener would
        // then see a detached e.target, wrap.contains(e.target) would be false, and it would hide the
        // freshly-rebuilt dropdown right after it reopened.
        li.addEventListener('mousedown', e => { e.preventDefault(); e.stopPropagation(); cibrf_toggleDv(dv); });
        ul.appendChild(li);
    });
    ul.style.display = 'block';
}

document.addEventListener('mousedown', e => {
    const wrap = document.getElementById('cibrf-dv-search-wrap');
    if (wrap && !wrap.contains(e.target)) document.getElementById('cibrf-dv-dropdown').style.display = 'none';
});

/* ── Selected DV list ─────────────────────────────────────────── */
// Toggles a DV's selection from the dropdown — checking/unchecking keeps the dropdown open (unlike
// a click-to-add-then-close flow) so several DVs can be picked in a row without re-opening search.
function cibrf_toggleDv(dv) {
    if (cibrf_selected.has(dv.dv_id)) {
        cibrf_selected.delete(dv.dv_id);
    } else {
        cibrf_selected.set(dv.dv_id, {
            dv_id: dv.dv_id,
            dv_no: dv.dv_no,
            claimant_name: dv.claimant_name,
            net_amount: parseFloat(dv.net_amount) || 0,
            bank_account_id: dv.bank_account_id != null ? Number(dv.bank_account_id) : null,
        });
    }
    cibrf_renderSelected();
    cibrf_dvRender();
}

function cibrf_removeDv(dvId) {
    cibrf_selected.delete(dvId);
    cibrf_renderSelected();
    if (cibrf_dvResults.length) cibrf_dvRender();
}

// Every selected DV must share ONE bank account — CibrService::resolveEligibleDvs() enforces this
// server-side at Submit; this just surfaces it (and any mismatch) BEFORE that, so a preparer isn't
// told only after clicking Save. Deliberately not a hard client-side block — the server's own check
// is what actually decides; this is read-only feedback.
async function cibrf_renderBankPreview(rows) {
    const el = document.getElementById('cibrf-bank-preview');
    if (!rows.length) { el.textContent = ''; el.classList.remove('cibrf-bank-mismatch'); return; }

    const bankIds = [...new Set(rows.map(r => r.bank_account_id).filter(id => id != null))];
    if (bankIds.length > 1) {
        el.textContent = 'These DVs are not all paid from the same bank account — Save will be refused until that’s fixed.';
        el.classList.add('cibrf-bank-mismatch');
        return;
    }
    el.classList.remove('cibrf-bank-mismatch');
    if (!bankIds.length) { el.textContent = 'Bank account: could not be determined from the selected DVs’ checks.'; return; }

    const labels = await cibrf_loadBankLabels();
    const label  = labels.get(bankIds[0]) || `Account #${bankIds[0]}`;
    el.innerHTML = `Bank Account (derived from the selected DVs’ checks): <strong>${cibrf_esc(label)}</strong>`;
}

function cibrf_renderSelected() {
    const tbody = document.getElementById('cibrf-sel-tbody');
    const rows  = [...cibrf_selected.values()];
    if (!rows.length) {
        tbody.innerHTML = '<tr><td colspan="4" class="cibrf-sel-empty">No DVs added yet. Search above to add.</td></tr>';
    } else {
        tbody.innerHTML = rows.map(dv => `
            <tr>
                <td class="nha-mono">${cibrf_esc(dv.dv_no)}</td>
                <td>${cibrf_esc(dv.claimant_name || '—')}</td>
                <td class="num">${cibrf_fmt(dv.net_amount)}</td>
                <td style="text-align:center;">
                    <button type="button" class="cibrf-sel-remove" onclick="cibrf_removeDv(${dv.dv_id})" title="Remove">&times;</button>
                </td>
            </tr>
        `).join('');
    }
    const total = rows.reduce((sum, dv) => sum + dv.net_amount, 0);
    document.getElementById('cibrf-dv-count').value = rows.length;
    document.getElementById('cibrf-sel-total-amt').textContent = '₱ ' + cibrf_fmt(total);
    cibrf_renderBankPreview(rows);

    const disablePost = rows.length === 0;
    document.getElementById('cibrf-btn-draft').disabled = disablePost;
    document.getElementById('cibrf-btn-post').disabled  = disablePost;
}

/* ── Open / close ─────────────────────────────────────────────── */
async function cibrf_open(cibrId = null) {
    cibrf_editId   = cibrId;
    cibrf_selected = new Map();
    document.getElementById('cibrf-hdr-title').textContent = cibrId ? 'Edit CIBR Entry' : 'New CIBR Entry';
    document.getElementById('cibrf-date').value        = new Date().toISOString().slice(0, 10);
    document.getElementById('cibrf-reference').value   = '';
    document.getElementById('cibrf-beginning-balance').value = '';
    document.getElementById('cibrf-particulars').value = '';
    document.getElementById('cibrf-dv-search').value   = '';
    document.getElementById('cibrf-dv-dropdown').style.display = 'none';
    cibrf_renderSelected();

    if (cibrId) {
        try {
            const res = await fetch(CIBRF_API.read + cibrId, { credentials: 'same-origin' });
            const j   = await res.json();
            if (j.success) {
                const e = j.data || {};
                document.getElementById('cibrf-date').value        = (e.transaction_date || '').slice(0, 10);
                document.getElementById('cibrf-reference').value   = e.reference_number || '';
                document.getElementById('cibrf-beginning-balance').value = e.beginning_balance || '';
                document.getElementById('cibrf-particulars').value = e.particulars || '';
                (e.disbursement_vouchers || []).forEach(dv => cibrf_selected.set(dv.dv_id, {
                    dv_id: dv.dv_id,
                    dv_no: dv.dv_no,
                    claimant_name: dv.claimant_name,
                    net_amount: parseFloat(dv.net_amount) || 0,
                    bank_account_id: e.bank_account_id != null ? Number(e.bank_account_id) : null,
                }));
                cibrf_renderSelected();
            } else {
                window.nha_toast?.(j.message || 'Could not load this CIBR entry.', 'error');
            }
        } catch (_) {
            window.nha_toast?.('Could not load this CIBR entry.', 'error');
        }
    }

    document.getElementById('cibrf-overlay').classList.add('open');
}

function cibrf_close() {
    document.getElementById('cibrf-overlay').classList.remove('open');
    cibrf_editId = null;
}

/* ── Submit ───────────────────────────────────────────────────── */
async function cibrf_submit(status) {
    const date = document.getElementById('cibrf-date').value;

    if (!date)                { window.nha_toast?.('Please set the registration date.', 'warning'); return; }
    if (!cibrf_selected.size)  { window.nha_toast?.('Add at least one Disbursement Voucher.', 'warning'); return; }

    const payload = {
        transaction_date: date,
        reference_number: document.getElementById('cibrf-reference').value.trim() || null,
        beginning_balance: parseFloat(document.getElementById('cibrf-beginning-balance').value) || 0,
        particulars: document.getElementById('cibrf-particulars').value.trim() || null,
        status,
        dv_ids: [...cibrf_selected.keys()],
    };

    const draftBtn = document.getElementById('cibrf-btn-draft');
    const postBtn  = document.getElementById('cibrf-btn-post');
    draftBtn.disabled = true; postBtn.disabled = true;

    try {
        const url    = cibrf_editId ? (CIBRF_API.update + cibrf_editId) : CIBRF_API.create;
        const method = cibrf_editId ? 'PUT' : 'POST';
        const res  = await fetch(url, {
            method, credentials: 'same-origin',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify(payload),
        });
        const json = await res.json();
        if (!json.success) throw new Error(json.message || 'Save failed');

        cibrf_close();
        window.nha_toast?.(status === 'POSTED' ? 'CIBR entry posted to register.' : 'CIBR entry saved as draft.', 'success');
        window.cibrf_onSaved?.();
    } catch (e) {
        if (window.Swal) {
            Swal.fire({ icon: 'error', title: 'Error', text: e.message, confirmButtonColor: '#0f2045' });
        } else {
            window.nha_toast?.(e.message, 'error');
        }
    } finally {
        cibrf_renderSelected(); // restores correct disabled state
    }
}

document.addEventListener('keydown', e => {
    if (e.key === 'Escape' && document.getElementById('cibrf-overlay')?.classList.contains('open')) cibrf_close();
});
</script>
