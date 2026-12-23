<?php
/**
 * pcf-form.php
 *
 * Establish / Edit modal for fims.petty_cash_funds — the form half of pcf-page.php (the Petty Cash
 * Fund Registry), which includes this file and keeps the list, filters, KPI cards and row actions.
 *
 * Trigger:
 *   pcf_openModal('add')        — establish a new fund
 *   pcf_openModal('edit', row)  — edit an existing one (pcf_edit() fetches the row first)
 *
 * Shares the page's pcf_ JS namespace rather than nesting one of its own, so this file is never
 * included on its own — it leans on what the page already defines:
 *   pcf_api() / pcf_esc() / pcf_toast()   the fetch + helper layer
 *   pcf_officers / pcf_rcs / pcf_funds    lookups the page loads ONCE for both the filters and this
 *                                         modal; pcf_fillModalLookups() below fills the selects from them
 *   pcf_load()                            re-reads the list after a save
 * and the page calls back into pcf_bindModalEvents() + pcf_fillModalLookups() from its own boot, and
 * pcf_openModal() / pcf_edit() from the Establish button and the row Actions menu.
 */
?>

<!-- ══════════════════════════════════════════════════════════
     ESTABLISH / EDIT PETTY CASH FUND MODAL   JS prefix: pcf_
══════════════════════════════════════════════════════════ -->
<style>
#pcf-overlay { display:none;position:fixed;inset:0;z-index:9100;padding:16px;
    background:rgba(15,32,69,.6);align-items:center;justify-content:center;backdrop-filter:blur(3px); }
#pcf-overlay.open { display:flex; }
/* Size comes from the shared .u-modal-xl utility on the card (_shared/css/nha-fims.css section 5) —
   the same XL box form/budget-allocation-form.php's modal uses: 70vw on laptop / desktop
   (--modal-desktop), 90vw on tablet, full width on a phone. budget-allocation-form.php additionally
   bumps ITSELF to 92vw on desktop; that is a CBA-only exception for its 7-column Funding Allocations
   row (see its own comment) and is deliberately not copied here.
   The max-width below is only the SAFETY NET for a computer where that stylesheet is blocked, 404s or
   is a stale cached copy — .u-modal-xl's own rules are !important, so whenever it loads it wins and
   this value is never seen. It reads the same token so the two can't drift. */
#pcf-card { background:var(--afims-surface, #FFFFFF);border-radius:16px;max-height:90vh;width:100%;
    max-width:var(--modal-desktop, 70vw);
    display:flex;flex-direction:column;overflow:hidden;box-shadow:0 32px 80px rgba(0,0,0,.28);
    font-family:'IBM Plex Sans',sans-serif; }
#pcf-modal-hdr { display:flex;align-items:center;justify-content:space-between;padding:16px 22px;
    background:var(--afims-heading-fill, #000E3E);flex-shrink:0; }
.pcf-hdr-tag { font-size:10px;color:var(--afims-text-disabled, #A9AAB8);margin:0 0 2px;letter-spacing:.06em;text-transform:uppercase; }
.pcf-hdr-title { font-size:14px;font-weight:700;color:var(--afims-pure-white, #FFFFFF);margin:0; }
#pcf-modal-close { border:none;background:color-mix(in srgb, var(--afims-surface, #FFFFFF) 12%, transparent);cursor:pointer;
    width:30px;height:30px;border-radius:8px;display:flex;align-items:center;justify-content:center;
    color:var(--afims-text-disabled, #A9AAB8);font-size:18px;line-height:1;transition:background .15s; }
#pcf-modal-close:hover { background:color-mix(in srgb, var(--afims-surface, #FFFFFF) 22%, transparent);color:var(--afims-pure-white, #FFFFFF); }

#pcf-err { display:none;margin:18px 22px -4px;background:var(--afims-danger-soft, #FAE1E3);
    border:1px solid var(--afims-danger-soft, #FAE1E3);border-radius:8px;padding:10px 14px;
    font-size:12px;color:var(--afims-danger, #DC3545); }
#pcf-form { display:flex;flex-direction:column;flex:1 1 auto;min-height:0;margin:0; }
#pcf-body { flex:1 1 auto;min-height:0;overflow-y:auto;overscroll-behavior:contain;padding:22px; }
.pcf-section { font-size:11px;font-weight:700;color:var(--afims-text-muted, #62657E);text-transform:uppercase;
    letter-spacing:.06em;margin:0 0 12px;padding-bottom:6px;border-bottom:1px solid var(--afims-border, #E4ECF2); }
.pcf-section:not(:first-child) { margin-top:24px; }
.pcf-grid { display:grid;grid-template-columns:repeat(2, minmax(0,1fr));gap:14px 18px; }
.pcf-grid.full { grid-template-columns:minmax(0,1fr); }
.pcf-group { display:flex;flex-direction:column;gap:5px;min-width:0; }
.pcf-label { font-size:11px;font-weight:700;color:var(--afims-text, #1A1B21);text-transform:uppercase;letter-spacing:.05em; }
.pcf-label .req { color:var(--afims-danger, #DC3545);margin-left:2px; }
.pcf-input, .pcf-select, .pcf-textarea { width:100%;padding:9px 12px;border:1px solid var(--afims-border, #E4ECF2);
    border-radius:8px;font-size:13px;color:var(--afims-text, #1A1B21);font-family:'IBM Plex Sans',sans-serif;
    background:var(--afims-surface, #FFFFFF);transition:border-color .15s,box-shadow .15s;box-sizing:border-box; }
.pcf-textarea { resize:vertical;min-height:64px; }
.pcf-input:focus, .pcf-select:focus, .pcf-textarea:focus { outline:none;border-color:var(--afims-heading-fill, #000E3E);
    box-shadow:0 0 0 3px rgba(15,32,69,.08); }
.pcf-input:disabled, .pcf-select:disabled { background:var(--afims-surface-subtle, #F4F7FA);color:var(--afims-text-muted, #62657E); }
.pcf-hint { font-size:11px;color:var(--afims-text-disabled, #A9AAB8);margin:0; }
.pcf-amt { font-family:'IBM Plex Mono', monospace;font-weight:600;text-align:right; }

/* The read-only block filled in from the Accountable Officer Registry. */
#pcf-officer-info { display:none;margin-top:10px;padding:12px 14px;border-radius:8px;
    background:var(--afims-surface-subtle, #F4F7FA);border:1px solid var(--afims-border, #E4ECF2); }
#pcf-officer-info.show { display:block; }
.pcf-info-row { display:flex;gap:10px;font-size:12px;padding:3px 0; }
.pcf-info-row dt { flex:0 0 120px;color:var(--afims-text-muted, #62657E);font-weight:600; }
.pcf-info-row dd { margin:0;color:var(--afims-text, #1A1B21); }

/* Supporting documents — same layout as the Budget Requirement form: a Document Name | Attachment table, then
   "+ Upload File" / "+ Paste Link". The table hides itself while it has no rows. */
.pcf-docs-hint { font-size:11px;color:var(--afims-text-disabled, #A9AAB8);margin:0 0 10px; }
.pcf-doc-tbl { width:100%;border-collapse:collapse;margin-bottom:10px; }
.pcf-doc-tbl:has(> tbody:empty) { display:none; }
.pcf-doc-tbl th { height:30px;box-sizing:border-box;font-size:10px;font-weight:700;color:var(--afims-text-muted, #62657E);
    text-transform:uppercase;letter-spacing:.04em;text-align:left;padding:0 6px;
    background:var(--afims-surface-subtle, #F4F7FA);border-bottom:2px solid var(--afims-border, #E4ECF2); }
.pcf-doc-tbl td { padding:6px;border-bottom:1px solid var(--afims-border, #E4ECF2);vertical-align:top; }
.pcf-doc-tbl .pcf-input { font-size:12.5px;padding:6px 9px; }
.pcf-doc-panel { display:flex;align-items:center;gap:6px;min-width:0;min-height:32px; }
.pcf-doc-pick { display:inline-flex;align-items:center;gap:4px;font-size:11px;font-weight:600;
    color:var(--afims-text, #1A1B21);background:var(--afims-surface-subtle, #F4F7FA);
    border:1px solid var(--afims-border, #E4ECF2);border-radius:6px;padding:6px 10px;
    cursor:pointer;white-space:nowrap;flex-shrink:0; }
.pcf-doc-pick:hover:not(:disabled) { background:var(--afims-surface, #FFFFFF); }
.pcf-doc-pick:disabled { opacity:.5;cursor:not-allowed; }
.pcf-doc-filename { font-size:11px;color:var(--afims-text-muted, #62657E);flex:1;min-width:0;
    overflow:hidden;text-overflow:ellipsis;white-space:nowrap; }
.pcf-doc-open { font-size:11.5px;color:var(--afims-heading-fill, #000E3E);text-decoration:none;white-space:nowrap;flex-shrink:0;font-weight:600; }
.pcf-doc-remove { border:none;background:transparent;color:var(--afims-danger, #DC3545);
    font-size:16px;line-height:1;cursor:pointer;width:24px;height:24px;border-radius:6px;flex-shrink:0; }
.pcf-doc-remove:hover { background:var(--afims-danger-soft, #FAE1E3); }
.pcf-doc-status { font-size:11px;margin:4px 0 0; }
.pcf-doc-status:empty { display:none; }
.pcf-doc-status.ok  { color:var(--afims-success, #11A752); }
.pcf-doc-status.bad { color:var(--afims-danger, #DC3545); }
.pcf-doc-actions { display:flex;gap:8px; }
.pcf-doc-add { height:34px;padding:0 16px;border-radius:8px;border:1px solid var(--afims-border, #E4ECF2);
    background:var(--afims-surface, #FFFFFF);color:var(--afims-text, #1A1B21);font-size:12px;font-weight:600;
    font-family:'IBM Plex Sans',sans-serif;cursor:pointer; }
.pcf-doc-add:hover { background:var(--afims-surface-subtle, #F4F7FA); }
/* Still used by the Fund Adjustment / Fund Closure request forms (pcf-adjust-form.php, pcf-closure-form.php), which keep the
   plain one-row-per-file layout and share the page's pcf_ styles. Scoped to .pcf-doc-row so they do not touch the table above. */
.pcf-doc-row { display:grid;grid-template-columns:1fr 1fr auto;gap:10px;align-items:start;margin-bottom:10px; }
.pcf-doc-row .pcf-doc-remove { margin-top:19px;height:38px;width:auto;padding:0 12px;border-radius:8px;border:1px solid var(--afims-border, #E4ECF2);
    background:var(--afims-surface, #FFFFFF);color:var(--afims-danger, #DC3545);cursor:pointer;font-size:14px;font-weight:600; }
.pcf-doc-row .pcf-doc-remove:hover { background:var(--afims-surface, #FFFFFF); }
.pcf-doc-row .pcf-doc-status { margin:0; }
.pcf-saved-doc { display:flex;align-items:center;gap:8px;font-size:12px;padding:6px 0;border-bottom:1px solid var(--afims-border, #E4ECF2); }

#pcf-footer { display:flex;align-items:center;justify-content:flex-end;gap:8px;padding:14px 22px;
    background:var(--afims-surface-subtle, #F4F7FA);border-top:1px solid var(--afims-border, #E4ECF2);flex-shrink:0; }
.pcf-btn { height:36px;padding:0 20px;border-radius:8px;border:1px solid var(--afims-border, #E4ECF2);
    font-size:13px;font-weight:600;font-family:'IBM Plex Sans',sans-serif;cursor:pointer;transition:background .15s; }
.pcf-btn:disabled { opacity:.5;cursor:not-allowed; }
.pcf-btn-ghost { background:var(--afims-surface, #FFFFFF);color:var(--afims-text, #1A1B21); }
.pcf-btn-ghost:hover:not(:disabled) { background:var(--afims-surface-subtle, #F4F7FA); }
.pcf-btn-navy { background:var(--afims-heading-fill, #000E3E);border-color:var(--afims-heading-fill, #000E3E);color:var(--afims-pure-white, #FFFFFF); }
.pcf-btn-navy:hover:not(:disabled) { opacity:.92; }
</style>

<div id="pcf-overlay">
    <div id="pcf-card" class="u-modal-xl">
        <div id="pcf-modal-hdr">
            <div>
                <p class="pcf-hdr-tag">Petty Cash Fund</p>
                <p class="pcf-hdr-title" id="pcf-modal-title">Establish Petty Cash Fund</p>
            </div>
            <button type="button" id="pcf-modal-close">&times;</button>
        </div>

        <div id="pcf-err"></div>

        <form id="pcf-form" novalidate>
            <div id="pcf-body">
                <input type="hidden" id="pcf-mode" value="add">
                <input type="hidden" id="pcf-id" value="">
                <input type="hidden" id="pcf-node-id" value="">

                <p class="pcf-section">Accountable Officer</p>
                <div class="pcf-grid full">
                    <div class="pcf-group">
                        <label class="pcf-label" for="pcf-officer">Petty Cash Custodian <span class="req">*</span></label>
                        <select id="pcf-officer" class="pcf-select">
                            <option value="">Select an accountable officer…</option>
                        </select>
                        <p class="pcf-hint">Only officers already in the Accountable Officer Registry appear here. Register the custodian there first.</p>
                        <!-- Filled from the registry the moment an officer is picked — see pcf_onOfficerPicked(). -->
                        <div id="pcf-officer-info">
                            <div class="pcf-info-row"><dt>Registered office</dt><dd id="pcf-info-rc">—</dd></div>
                            <div class="pcf-info-row"><dt>GL account</dt><dd id="pcf-info-gl">—</dd></div>
                            <div class="pcf-info-row"><dt>Sub-ledger</dt><dd id="pcf-info-sl">—</dd></div>
                            <div class="pcf-info-row"><dt>Accountability</dt><dd id="pcf-info-accountability">—</dd></div>
                        </div>
                    </div>
                </div>

                <p class="pcf-section">Fund Details</p>
                <div class="pcf-grid">
                    <div class="pcf-group">
                        <label class="pcf-label" for="pcf-rc">Responsibility Center</label>
                        <select id="pcf-rc" class="pcf-select">
                            <option value="">Select a responsibility center…</option>
                        </select>
                        <p class="pcf-hint">Defaults to the officer's own office; change it to establish the fund elsewhere.</p>
                    </div>
                    <div class="pcf-group">
                        <label class="pcf-label" for="pcf-fund">Fund Source</label>
                        <select id="pcf-fund" class="pcf-select">
                            <option value="">Select a fund source…</option>
                        </select>
                    </div>
                    <div class="pcf-group">
                        <label class="pcf-label" for="pcf-amount">Authorized Amount <span class="req">*</span></label>
                        <input type="text" id="pcf-amount" class="pcf-input pcf-amt" placeholder="0.00" inputmode="decimal" autocomplete="off">
                        <!-- Filled from the custodian's bonded accountability when one is picked, and
                             says so here; stays editable. pcf_amountNote() keeps this line in step. -->
                        <p class="pcf-hint" id="pcf-amount-note"></p>
                    </div>
                    <div class="pcf-group">
                        <label class="pcf-label" for="pcf-status-display">Status</label>
                        <input type="text" id="pcf-status-display" class="pcf-input" value="Active" disabled>
                        <p class="pcf-hint">An established fund is active immediately — there is no approval step yet.</p>
                    </div>
                </div>
                <div class="pcf-grid full" style="margin-top:14px;">
                    <div class="pcf-group">
                        <label class="pcf-label" for="pcf-purpose">Purpose</label>
                        <textarea id="pcf-purpose" class="pcf-textarea" maxlength="2000" placeholder="What this fund is for"></textarea>
                    </div>
                </div>

                <p class="pcf-section">Supporting Documents</p>
                <p class="pcf-docs-hint">Upload a file (≤20 MB — PDF, Word, Excel, or image) or paste a link per document.</p>
                <div id="pcf-saved-docs"></div>
                <table class="pcf-doc-tbl">
                    <thead><tr>
                        <th style="width:35%;">Document Name</th>
                        <th>Attachment</th>
                        <th style="width:26px;"></th>
                    </tr></thead>
                    <tbody id="pcf-docs"></tbody>
                </table>
                <div class="pcf-doc-actions">
                    <button type="button" class="pcf-doc-add" id="pcf-doc-add-upload">+ Upload File</button>
                    <button type="button" class="pcf-doc-add" id="pcf-doc-add-link">+ Paste Link</button>
                </div>
            </div>

            <div id="pcf-footer">
                <button type="button" class="pcf-btn pcf-btn-ghost" id="pcf-cancel">Cancel</button>
                <button type="submit" class="pcf-btn pcf-btn-navy" id="pcf-save">Establish Fund</button>
            </div>
        </form>
    </div>
</div>

<script>
/* ══════════════════════════════════════════════════════════════
   ESTABLISH / EDIT PETTY CASH FUND MODAL   prefix: pcf_
   Included by pcf-page.php, which owns pcf_api / pcf_esc / pcf_toast /
   pcf_load and the lookup arrays these functions read.
═══════════════════════════════════════════════════════════════ */

/* Only the modal's own controls — the page binds its header, filters and row
   actions itself, and calls this from pcf_bindEvents(). */
function pcf_bindModalEvents() {
    $pcf('pcf-modal-close').addEventListener('click', pcf_closeModal);
    $pcf('pcf-cancel').addEventListener('click', pcf_closeModal);
    $pcf('pcf-form').addEventListener('submit', pcf_save);
    $pcf('pcf-doc-add-upload').addEventListener('click', () => pcf_addDocRow('upload'));
    $pcf('pcf-doc-add-link').addEventListener('click', () => pcf_addDocRow('link'));
    $pcf('pcf-officer').addEventListener('change', pcf_onOfficerPicked);

    // Amount: thousands commas as it is typed, settled to 2 decimals on blur. No 'focus'
    // handler stripping the commas back out — they stay put the whole time the field is
    // being edited, which is the point of formatting live.
    const amt = $pcf('pcf-amount');
    amt.addEventListener('input', () => { pcf_liveFormatAmt(amt); pcf_amountNote(); });
    amt.addEventListener('blur', () => {
        const n = parseFloat(amt.value.replace(/,/g, ''));
        amt.value = isNaN(n) ? '' : n.toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
        pcf_amountNote();
    });
}

/* Thousands commas while the user types — the same approach as the CBA form's baaLiveFormat()
   (form/budget-allocation-form.php).
   The caret is restored by COUNTING DIGITS, not by character offset: typing a digit near the start
   can add a comma further along, and a fixed offset would then leave the caret a place to the left
   of where the user was (or, if it were just reset to the end, jump them out of the middle of the
   number entirely).
   Everything non-numeric is stripped here rather than blocked on keydown, so a PASTED value is
   cleaned up the same way a typed one is — and Ctrl+V itself keeps working, which a keydown
   whitelist would quietly break. */
function pcf_liveFormatAmt(input) {
    const before = input.value.slice(0, input.selectionStart);
    const digitsBeforeCaret = before.replace(/\D/g, '').length;
    const dotBeforeCaret = before.includes('.');

    // Digits plus at most ONE decimal point; any later point the user types is dropped.
    let cleaned = input.value.replace(/[^\d.]/g, '');
    const dot = cleaned.indexOf('.');
    if (dot !== -1) {
        cleaned = cleaned.slice(0, dot + 1) + cleaned.slice(dot + 1).replace(/\./g, '');
    }
    const [intRaw = '', decRaw = ''] = cleaned.split('.');
    const intPart = intRaw.replace(/^0+(?=\d)/, '');   // drop leading zeros, but keep a lone "0"
    const formatted = (intPart ? Number(intPart).toLocaleString('en-PH') : '')
        + (dot !== -1 ? '.' + decRaw.slice(0, 2) : '');

    input.value = formatted;

    // Walk forward until as many digits have been passed as sat before the caret.
    let seen = 0, pos = 0;
    while (pos < formatted.length && seen < digitsBeforeCaret) {
        if (/\d/.test(formatted[pos])) seen++;
        pos++;
    }
    // "." typed into an empty field: no digits to count to, so the walk above would leave the caret
    // at 0 — BEFORE the point the user just typed, turning the ".5" they meant into "5.".
    if (digitsBeforeCaret === 0 && dotBeforeCaret) pos = formatted.indexOf('.') + 1;
    input.setSelectionRange(pos, pos);
}

/* The custodian options. Every officer in pcf_officers is already eligible — the SERVER filtered
   them (GET /accountable-officers/all?status=ACTIVE&with_accountability=1): the
   officer must be ACTIVE and must have an accountability amount, because the fund's Authorized
   Amount IS that amount (fims.accountable_officers.accountability_amount, the column the Fidelity
   Bond module adds to the registry). An officer without one never reaches the browser, so there is
   nothing to grey out or guard against here.
   The amount being missing is therefore not an error this form can show — it is handled where it
   belongs, in the Accountable Officer Registry, by setting the amount. */
function pcf_officerOptions() {
    return pcf_officers.map(o =>
        `<option value="${pcf_esc(o.accountable_officer_id)}">${pcf_esc(o.officer_name)}</option>`
    ).join('');
}

/* Re-reads the eligible custodians. The list is fetched once at page load, so without this an officer who has since been given a
   fund (or whose fund was closed) would still be offered / missing until a full reload. Called each time the Establish modal opens.
   The picker is rebuilt only if nothing has been chosen yet. */
async function pcf_refreshOfficers() {
    try {
        const json = await pcf_api('accountable-officers/all?status=ACTIVE&with_accountability=1&without_petty_cash_fund=1');
        pcf_officers = json.data ?? [];
        const sel = $pcf('pcf-officer');
        if (sel.value) return;
        sel.innerHTML = '<option value="">Select an accountable officer…</option>' + pcf_officerOptions();
    } catch (e) { /* keep the list already loaded */ }
}

/* The one officer the server-side filter legitimately hides from an EDIT: the fund's own custodian.
   They hold a fund — this one — so ?without_petty_cash_fund=1 drops them, and the select would open
   with nothing chosen and quietly re-save under whoever the user picked instead. Put them back (once)
   so the modal shows the custodian the fund actually has.
   Only ever this row's own officer, so it cannot reintroduce somebody else's taken custodian. */
function pcf_ensureOfficerOption(id, name) {
    if (!id) return;
    const sel = $pcf('pcf-officer');
    if (sel.querySelector(`option[value="${CSS.escape(String(id))}"]`)) return;
    sel.insertAdjacentHTML('beforeend',
        `<option value="${pcf_esc(id)}">${pcf_esc(name || ('Officer #' + id))}</option>`);
}

/* The three modal selects, from the lookups the page fetched once for both the
   filters and this form (pcf_loadLookups()). A lookup that failed there is an
   empty array here, which simply leaves its select with the placeholder — the
   page has already said so with a toast. */
function pcf_fillModalLookups() {
    $pcf('pcf-officer').insertAdjacentHTML('beforeend', pcf_officerOptions());

    $pcf('pcf-rc').insertAdjacentHTML('beforeend', pcf_rcs.map(r =>
        `<option value="${pcf_esc(r.rc_id)}">${pcf_esc(r.rc_code)} — ${pcf_esc(r.rc_name)}</option>`
    ).join(''));

    $pcf('pcf-fund').insertAdjacentHTML('beforeend', pcf_funds.map(f =>
        `<option value="${pcf_esc(f.type_of_fund_id)}">${pcf_esc(f.name)}</option>`
    ).join(''));
}

/* ── Open / close ──────────────────────────────────────────── */
function pcf_openModal(mode, row = null) {
    pcf_showErr('');
    if (mode === 'add') pcf_refreshOfficers();
    $pcf('pcf-mode').value = mode;
    $pcf('pcf-id').value   = row?.petty_cash_fund_id ?? '';
    $pcf('pcf-node-id').value = row?.multiple_node_id ?? '';
    $pcf('pcf-modal-title').textContent = mode === 'edit' ? 'Edit Petty Cash Fund' : 'Establish Petty Cash Fund';
    $pcf('pcf-save').textContent        = mode === 'edit' ? 'Save Changes' : 'Establish Fund';

    // Before the value is set: on edit the fund's own custodian is filtered out of the picker (they
    // hold this very fund), so the option has to exist first or the select would land on blank.
    pcf_ensureOfficerOption(row?.accountable_officer_id, row?.officer_name);
    $pcf('pcf-officer').value = row?.accountable_officer_id ?? '';
    $pcf('pcf-rc').value      = row?.rc_id ?? '';
    $pcf('pcf-fund').value    = row?.type_of_fund_id ?? '';
    $pcf('pcf-purpose').value = row?.purpose ?? '';
    $pcf('pcf-amount').value  = row?.authorized_amount
        ? Number(row.authorized_amount).toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 })
        : '';
    $pcf('pcf-status-display').value = row?.status_name || 'Active';

    // The registry block: on edit it shows what the fund was established with
    // (its OWN copies), not whatever the officer's registry row says today.
    //
    // Accountability is the exception — the fund keeps no copy of it, so on edit it is fetched LIVE
    // from the officer (pcf_onOfficerPicked's own path, below) rather than guessed at. Cleared first
    // so a previous row's figure can never linger over this one.
    pcf_accountability = null;
    $pcf('pcf-amount-note').textContent = '';
    if (row) {
        pcf_showOfficerInfo({
            rc_code: row.rc_code, rc_name: row.rc_name,
            coa_account_code: row.coa_account_id, sl_code: row.sl_code,
            accountability_amount: null,   // replaced a moment later by the live read
        });
        // Not awaited: the amount is already filled in from the record, so this only adds the note
        // under it — and pcf_applyAccountability() leaves a non-zero typed amount alone.
        pcf_loadAccountability(row.accountable_officer_id);
    } else {
        $pcf('pcf-officer-info').classList.remove('show');
    }

    // Documents: already-saved ones listed read-only, new rows start empty.
    $pcf('pcf-docs').innerHTML = '';
    pcf_renderSavedDocs(row?.file_attachments ?? []);

    $pcf('pcf-overlay').classList.add('open');
}

function pcf_closeModal() {
    $pcf('pcf-overlay').classList.remove('open');
    $pcf('pcf-form').reset();
    $pcf('pcf-docs').innerHTML = '';
    $pcf('pcf-saved-docs').innerHTML = '';
    $pcf('pcf-officer-info').classList.remove('show');
    pcf_showErr('');
}

function pcf_showErr(msg) {
    const el = $pcf('pcf-err');
    el.textContent = msg || '';
    el.style.display = msg ? 'block' : 'none';
}

/* ── "Some information may be automatically retrieved from the Accountable
      Officer Registry": picking a custodian fills in their office and shows the
      GL / sub-ledger the fund will be tagged with. The RC is only DEFAULTED —
      the user may still point the fund at another office. On edit, nothing is
      overwritten unless the officer is actually changed. ──────────────────── */
async function pcf_onOfficerPicked() {
    const officerId = $pcf('pcf-officer').value;
    if (!officerId) {
        $pcf('pcf-officer-info').classList.remove('show');
        return;
    }
    try {
        const json = await pcf_api(`petty-cash-funds/officer-defaults/${encodeURIComponent(officerId)}`);
        const d = json.data ?? {};
        pcf_showOfficerInfo(d);
        if (d.rc_id) $pcf('pcf-rc').value = d.rc_id;
        pcf_applyAccountability(d.accountability_amount);
    } catch (e) {
        $pcf('pcf-officer-info').classList.remove('show');
        pcf_toast(e.message, 'error');
    }
}

/* ── Authorized Amount <- the custodian's bonded accountability ───────────────
   fims.accountable_officers.accountability_amount — the column the Fidelity Bond module adds to the
   officer registry ("01 - table/42 - fims_fidelity_bond.sql"), so it travels with the officer and
   needs no bond lookup of its own.

   It FILLS IN the amount rather than locking it: a fund is normally established for exactly what the
   custodian is bonded for, but the field stays editable for the cases where it isn't. The amount is
   only overwritten while it is still untouched — the officer having been picked first — so changing
   the custodian on a fund whose amount has been typed never silently rewrites that figure.

   The column is NOT NULL DEFAULT 0, so an officer with no bond on record reads 0.00. That is
   reported as "no accountability on record" and nothing is filled in, instead of quietly setting the
   fund to zero. */
let pcf_accountability = null;     // the picked officer's bonded amount, or null when none is picked

/* The accountability of an officer already on a saved fund (edit mode) — the same lookup
   pcf_onOfficerPicked() does, without touching the RC the fund was established with. Silent on
   failure: the amount is already on screen from the record, so all that is lost is the note. */
async function pcf_loadAccountability(officerId) {
    if (!officerId) return;
    try {
        const json = await pcf_api(`petty-cash-funds/officer-defaults/${encodeURIComponent(officerId)}`);
        const d = json.data ?? {};
        $pcf('pcf-info-accountability').textContent = Number(d.accountability_amount) > 0
            ? pcf_money(d.accountability_amount)
            : 'Not set in the registry';
        pcf_applyAccountability(d.accountability_amount);
    } catch (e) { /* note stays blank — see above */ }
}

function pcf_applyAccountability(amount) {
    const n = Number(amount);
    pcf_accountability = isNaN(n) ? null : n;

    const amtEl = $pcf('pcf-amount');
    const typed = parseFloat((amtEl.value || '').replace(/,/g, ''));
    const isUntouched = isNaN(typed) || typed === 0;

    if (pcf_accountability > 0 && isUntouched) {
        amtEl.value = pcf_accountability.toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    }
    pcf_amountNote();
}

/* The line under Authorized Amount: where the figure came from, and — in red — that what is typed
   has gone past it. The accountability is a CEILING, not a suggestion: pcf_save() refuses to send an
   amount above it and PettyCashFundService::create()/update() refuse to store one, so this line is
   the early warning for a rule enforced in both of those places. */
function pcf_amountNote() {
    const note = $pcf('pcf-amount-note');
    if (!note) return;

    if (pcf_accountability === null) { note.textContent = ''; note.style.color = ''; return; }

    if (pcf_accountability <= 0) {
        note.textContent = 'This custodian has no accountability amount on record in the registry.';
        note.style.color = '';
        return;
    }

    const bonded = pcf_money(pcf_accountability);
    const typed = parseFloat(($pcf('pcf-amount').value || '').replace(/,/g, ''));
    if (!isNaN(typed) && typed > pcf_accountability) {
        note.textContent = `Over the custodian's accountability of ${bonded}.`;
        note.style.color = 'var(--afims-danger, #DC3545)';
    } else {
        note.textContent = `From the custodian's accountability: ${bonded}.`;
        note.style.color = '';
    }
}

function pcf_showOfficerInfo(d) {
    $pcf('pcf-info-rc').textContent = d.rc_code ? `${d.rc_code} — ${d.rc_name ?? ''}`.trim() : 'Not set in the registry';
    $pcf('pcf-info-gl').textContent = d.coa_account_code
        ? `${d.coa_account_code}${d.coa_account_title ? ' — ' + d.coa_account_title : ''}`
        : 'Not set in the registry';
    $pcf('pcf-info-sl').textContent = d.sl_code || 'Not set in the registry';
    $pcf('pcf-info-accountability').textContent = Number(d.accountability_amount) > 0
        ? pcf_money(d.accountability_amount)
        : 'Not set in the registry';
    $pcf('pcf-officer-info').classList.add('show');
}

/* Row Actions → Edit: read the full record (the list row carries no documents
   or purpose) and open on it. */
async function pcf_edit(id) {
    window.PagePreloader?.show();
    try {
        const json = await pcf_api(`petty-cash-funds/read/${encodeURIComponent(id)}`);
        pcf_openModal('edit', json.data);
    } catch (e) {
        pcf_toast(e.message, 'error');
    } finally {
        window.PagePreloader?.hide();
    }
}

/* ── Supporting documents ──────────────────────────────────────
   The standard two-step this app uses everywhere: each chosen file goes to
   POST /upload/file for a storage link as soon as it is picked, and the batch
   of {document_name, link} pairs goes to POST /upload/multi-upload on save,
   whose multiple_node_id is PATCHed onto the fund. ─────────────────────────── */
/* The rows of file_attachments nest the file itself under file_meta (FileUploadServices::
   attachmentsFor) — document_name/link are NOT on the row. A row whose attachment or file has been
   soft-deleted is left out entirely. */
function pcf_renderSavedDocs(docs) {
    const wrap = $pcf('pcf-saved-docs');
    const live = (docs || []).filter(a => !a.deleted_at && a.file_meta && !a.file_meta.deleted_at);
    if (!live.length) { wrap.innerHTML = ''; return; }
    wrap.innerHTML = '<p class="pcf-hint" style="margin-bottom:6px;">Already attached:</p>' + live.map(a => `
        <div class="pcf-saved-doc">
            <svg width="13" height="13" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
            <span>${pcf_esc(a.file_meta.document_name || a.file_meta.link || 'Document')}</span>
        </div>`).join('');
}

const pcf_DOC_MAX_BYTES = 20 * 1024 * 1024;   // 20 MB — what the form tells the user; the server's own cap is 25 MB
const pcf_DOC_ALLOWED_EXT = new Set(['pdf', 'doc', 'docx', 'xls', 'xlsx', 'jpg', 'jpeg', 'png']);

/* One row of the Supporting Documents table. mode 'upload': choose a file — it goes to POST /upload/file as soon as it is
   chosen and the row keeps the storage link it gets back (tr.dataset.link). mode 'link': paste a web link, kept as typed. */
function pcf_addDocRow(mode) {
    const tr = document.createElement('tr');
    tr.dataset.mode = mode;
    const panel = mode === 'link'
        ? '<div class="pcf-doc-panel"><input type="text" class="pcf-input pcf-doc-link" placeholder="https://drive.google.com/…"></div>'
        : `<div class="pcf-doc-panel">
               <input type="file" class="pcf-doc-file" accept=".pdf,.doc,.docx,.xls,.xlsx,.jpg,.jpeg,.png" style="display:none;">
               <button type="button" class="pcf-doc-pick">Choose File</button>
               <span class="pcf-doc-filename"></span>
           </div>`;
    tr.innerHTML = `
        <td><input type="text" class="pcf-input pcf-doc-name" maxlength="225" placeholder="Document name"></td>
        <td>${panel}<p class="pcf-doc-status"></p></td>
        <td><button type="button" class="pcf-doc-remove" title="Remove document">&times;</button></td>`;
    tr.querySelector('.pcf-doc-remove').addEventListener('click', () => tr.remove());

    const nameEl = tr.querySelector('.pcf-doc-name');
    const statusEl = tr.querySelector('.pcf-doc-status');
    const setStatus = (msg, cls = '') => { statusEl.textContent = msg; statusEl.className = 'pcf-doc-status' + (cls ? ' ' + cls : ''); };

    if (mode === 'link') {
        const linkEl = tr.querySelector('.pcf-doc-link');
        // "Open ↗" appears once what is typed is a web address.
        linkEl.addEventListener('input', () => {
            const panelEl = linkEl.closest('.pcf-doc-panel');
            let a = panelEl.querySelector('a.pcf-doc-open');
            const v = linkEl.value.trim();
            if (/^https?:\/\//i.test(v)) {
                if (!a) {
                    a = document.createElement('a');
                    a.className = 'pcf-doc-open'; a.target = '_blank'; a.rel = 'noopener'; a.textContent = 'Open ↗';
                    panelEl.appendChild(a);
                }
                a.href = v;
            } else if (a) {
                a.remove();
            }
        });
    } else {
        const fileEl = tr.querySelector('.pcf-doc-file');
        const pickEl = tr.querySelector('.pcf-doc-pick');
        const nameShown = tr.querySelector('.pcf-doc-filename');
        pickEl.addEventListener('click', () => fileEl.click());
        fileEl.addEventListener('change', async () => {
            const f = fileEl.files?.[0];
            tr.dataset.link = '';
            if (!f) return;
            const ext = f.name.split('.').pop().toLowerCase();
            if (!pcf_DOC_ALLOWED_EXT.has(ext)) {
                setStatus('File type not allowed. Accepted: ' + [...pcf_DOC_ALLOWED_EXT].join(', '), 'bad');
                fileEl.value = '';
                return;
            }
            if (f.size > pcf_DOC_MAX_BYTES) {
                setStatus(`File too large — max is ${pcf_DOC_MAX_BYTES / 1024 / 1024} MB.`, 'bad');
                fileEl.value = '';
                return;
            }
            if (!nameEl.value.trim()) nameEl.value = f.name.replace(/\.[^.]+$/, '');
            nameShown.textContent = f.name;
            pickEl.textContent = 'Re-select';
            setStatus('Uploading…');
            tr.dataset.uploading = '1';
            pickEl.disabled = true;
            try {
                const fd = new FormData();
                fd.append('file', f);
                const json = await pcf_api('upload/file', { method: 'POST', body: fd });
                tr.dataset.link = json.link || '';
                setStatus('Uploaded', 'ok');
            } catch (e) {
                // File storage not being configured is the common case here — say so plainly.
                setStatus(/not configured|not available/i.test(e.message || '')
                    ? 'File storage is not set up on this server (DO_SPACES_* in .env).'
                    : (e.message || 'Upload failed.'), 'bad');
                nameShown.textContent = '';
                pickEl.textContent = 'Choose File';
                fileEl.value = '';
            } finally {
                tr.dataset.uploading = '';
                pickEl.disabled = false;
            }
        });
    }
    $pcf('pcf-docs').appendChild(tr);
}

/* True while a chosen file is still uploading — Save waits for it, or the document would be dropped. */
function pcf_docsUploading() {
    return !!$pcf('pcf-docs').querySelector('tr[data-uploading="1"]');
}

/* The {document_name, link} pairs of every row that has something to link: a file that uploaded, or a pasted link. */
function pcf_collectDocs() {
    return Array.from($pcf('pcf-docs').querySelectorAll('tr')).map(tr => {
        const isLink = tr.dataset.mode === 'link';
        const link = isLink ? (tr.querySelector('.pcf-doc-link')?.value.trim() || '') : (tr.dataset.link || '');
        const name = tr.querySelector('.pcf-doc-name').value.trim() || (isLink ? 'Document link' : 'Document');
        return { document_name: name, link };
    }).filter(d => d.link);
}

/* ── Save ──────────────────────────────────────────────────── */
async function pcf_save(ev) {
    ev.preventDefault();
    pcf_showErr('');

    const mode = $pcf('pcf-mode').value;
    const id   = $pcf('pcf-id').value;

    const payload = {
        accountable_officer_id: $pcf('pcf-officer').value,
        rc_id                 : $pcf('pcf-rc').value,
        type_of_fund_id       : $pcf('pcf-fund').value,
        authorized_amount     : $pcf('pcf-amount').value.replace(/,/g, ''),
        purpose               : $pcf('pcf-purpose').value.trim(),
    };

    // Checked here too so an obvious slip never costs a round trip; the API
    // validates the same things again regardless.
    if (!payload.accountable_officer_id) { pcf_showErr('Pick the Petty Cash Custodian from the Accountable Officer Registry.'); return; }
    const amount = parseFloat(payload.authorized_amount);
    if (isNaN(amount) || amount <= 0)    { pcf_showErr('Authorized amount is required and must be greater than zero.'); return; }
    // The ceiling: a fund can never authorise more than the custodian is accountable for.
    // PettyCashFundService::create()/update() refuse the same thing, so this only saves a round trip.
    if (pcf_accountability > 0 && amount > pcf_accountability) {
        pcf_showErr(`Authorized amount cannot exceed the custodian's accountability of ${pcf_money(pcf_accountability)}.`);
        return;
    }

    if (pcf_docsUploading()) { pcf_showErr('Wait for the documents to finish uploading.'); return; }

    $pcf('pcf-save').disabled = true;
    window.PagePreloader?.show();
    try {
        // Step 1 — the fund itself. Documents are only uploaded once this has
        // succeeded, so a validation failure cannot leave orphaned file rows
        // behind (the same order the memo request form settled on).
        const json = await pcf_api(
            mode === 'edit' ? `petty-cash-funds/update/${encodeURIComponent(id)}` : 'petty-cash-funds/add',
            {
                method : mode === 'edit' ? 'PATCH' : 'POST',
                headers: { 'Content-Type': 'application/json' },
                body   : JSON.stringify(payload),
            }
        );

        // Step 2 — attach any new documents to the saved fund.
        const docs = pcf_collectDocs();
        const fundId = mode === 'edit' ? id : json.petty_cash_fund_id;
        if (docs.length && fundId) {
            try {
                const up = await pcf_api('upload/multi-upload', {
                    method : 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body   : JSON.stringify({ file_data: docs }),
                });
                if (up.multiple_node_id) {
                    await pcf_api(`petty-cash-funds/update/${encodeURIComponent(fundId)}`, {
                        method : 'PATCH',
                        headers: { 'Content-Type': 'application/json' },
                        body   : JSON.stringify({ multiple_node_id: up.multiple_node_id }),
                    });
                }
            } catch (uploadErr) {
                // Non-fatal: the fund is saved either way — say what did not happen.
                pcf_toast('Fund saved, but the supporting documents could not be attached: ' + uploadErr.message, 'warning');
            }
        }

        pcf_toast(json.message || (mode === 'edit' ? 'Petty cash fund updated.' : 'Petty cash fund established.'), 'success');
        pcf_closeModal();
        pcf_load();
    } catch (e) {
        pcf_showErr(e.message);
    } finally {
        $pcf('pcf-save').disabled = false;
        window.PagePreloader?.hide();
    }
}
</script>
