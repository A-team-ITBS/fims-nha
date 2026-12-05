<?php
/**
 * trust-fund-form.php
 *
 * New / Edit modal for a Trust Fund — a fims.fund_tracking record of the TRUST FUND tracking type (SRS 1.1.2.10.2 —
 * Record fund downloading to NHA; FMD V4 "Trust Fund MOAs Management"). Ported from the FMD app's trust-fund-form.php
 * (a full page there) the same way saro-processing-form.php is hosted: this file is INCLUDED by a list page and renders an
 * overlay modal that stays hidden until it is opened.
 *
 *   Host page (see trust-funds-page.php):
 *     include __DIR__ . '/form/trust-fund-form.php';
 *     window.trustFundModal.open();        // New entry
 *     window.trustFundModal.open(42);      // Edit fims.fund_tracking.id = 42
 *     window.trustFundModal.close();
 *   After a successful save the modal closes and calls window.tfl_reload() when the host defines it.
 *
 * API (app/routes/fund_tracking.php and friends — the user is the logged-in session, never sent):
 *   GET   /fund_tracking/read/{id}      POST /fund_tracking/add      PATCH /fund_tracking/update/{id}
 *   GET   /fund-tracking-type/all  /agency/all
 *   POST  /agency/add                   (a new agency, typed into the Agency field — see below)
 *
 * What changed from the FMD version (a Trust Fund is an ordinary fims.fund_tracking row now — there is no /trust_fund API):
 *   Program (program_id)       → gone: a Trust Fund (and its ORs) carries no program / sub-program — fims.fund_tracking has no
 *                                sub_program_code any more
 *   Agency (an agency id)      → the agency's NAME, saved as text in agency_name. It is picked from /agency/all — or TYPED: a name
 *                                that is not on the list is added to fims.agency (POST /agency/add) when the trust fund is saved,
 *                                so there is no need to leave this form to create it. It is created at SAVE, not as you type, so
 *                                cancelling the form never leaves a stray agency behind. A name that matches an existing agency in
 *                                any letter case (an inactive one too) uses that agency instead — fims.agency.name is unique
 *   (new) Fiscal Year          → fiscal_year, a plain 4-digit year TYPED in (digits only; 1900–2200) — not picked from fims.fiscal_year,
 *                                so a trust fund can be recorded for a year that list does not have (yet). The list page filters by it
 *   Reference No.              → typed in, and required (the API requires a reference number); with no program there is
 *                                nothing left to suggest it from
 *   Date of SARO               → gone: the API stamps the date — the day the record is created — so the form never sends one
 *   Remarks → remarks;  Amount → amount
 *   OR No. (hidden link)       → gone. A Trust Fund is the PARENT of its ORs (the OR form picks the Trust Fund), and an
 *                                edit never sends parent_id, so an existing record keeps whatever link it has
 *   OR Records                 → NOT part of this form. An OR is its own entry — the same idea as the SARO registry, where an NCA is not part
 *                                of the SARO's form (saro-processing-form.php): the Trust Funds page adds one with the "+" on the trust
 *                                fund's row, which opens the OR form (the SARO form held to the OR type) with this trust fund already
 *                                picked as its Parent Fund. (This form used to carry an "Add OR" block, saved with a NEW trust fund in
 *                                one request through the API's `ors`; the API still takes that, this form no longer sends it.)
 *   created_by                 → no longer sent; the API stamps user_id from the session
 */

namespace PHPMaker2024\FIMS;

$apiBase = Config('API.FIMS_URL');
?>

<style>
    /* ── Layout ─────────────────────────────────────────────── */
    .nha-root .tf-modal .nha-modal-body { padding: 18px 22px; }
    .nha-root .tf-sec { margin-bottom: 22px; }
    .nha-root .tf-sec:last-child { margin-bottom: 0; }
    .nha-root .tf-sec-hd { margin: 0 0 12px; padding-bottom: 6px; border-bottom: 1.5px solid var(--afims-border, #E4ECF2);
        font-size: 12px; font-weight: 700; letter-spacing: .05em; text-transform: uppercase; color: var(--afims-heading, #000E3E); }
    .nha-root .tf-hint { display: block; margin-top: 4px; font-size: 11px; color: var(--afims-text-disabled, #A9AAB8); }
    .nha-root .tf-hint strong { color: var(--afims-text-muted, #62657E); font-weight: 600; }
    .nha-root .tf-err { display: none; margin-bottom: 14px; padding: 10px 14px; border-radius: 8px; font-size: 12.5px; line-height: 1.45;
        background: var(--afims-danger-soft, #FAE1E3); border: 1px solid var(--afims-danger-soft, #FAE1E3); color: var(--afims-danger, #DC3545); }

    /* ── Fields ─────────────────────────────────────────────── */
    .nha-root .nha-fg .tf-money { position: relative; }
    .nha-root .nha-fg .tf-money > span { position: absolute; left: 12px; top: 50%; transform: translateY(-50%); font-size: 13px;
        color: var(--afims-text-muted, #62657E); pointer-events: none; }
    .nha-root .nha-fg .tf-money > input { padding-left: 28px; }
    .nha-root .nha-fg .tf-invalid { border-color: var(--afims-danger, #DC3545); box-shadow: 0 0 0 3px rgba(220, 53, 69, .12); }
    .nha-root .nha-fg .tf-has-value { border-color: var(--afims-heading-fill, #000E3E); }
    .nha-root .nha-fg input:disabled, .nha-root .nha-fg select:disabled { background: var(--afims-surface-subtle, #F4F7FA); color: var(--afims-text-disabled, #A9AAB8); cursor: not-allowed; }
    .nha-ss-dropdown mark { background: var(--afims-warning-soft, #FFF8DB); color: inherit; border-radius: 2px; padding: 0 1px; }
    /* the "Add “…” as a new agency" row at the foot of the Agency list (the dropdown lives on <body>, outside .nha-root) */
    .nha-ss-dropdown .tf-opt-new { border-top: 1px solid var(--afims-border, #E4ECF2); }
    .nha-ss-dropdown .tf-opt-new .nha-ss-opt-code { color: var(--afims-success-hover, #0C7539); }
    .nha-root .tf-hint .tf-new-note { color: var(--afims-success-hover, #0C7539); font-weight: 600; }

    /* ── Info card ──────────────────────────────────────────── */
    .nha-root .tf-info { display: flex; gap: 10px; margin-top: 18px; padding: 12px 14px; border-radius: 8px;
        background: var(--afims-primary-soft, #E6EBF6); font-size: 12px; color: var(--afims-text, #1A1B21); }
    .nha-root .tf-info svg { width: 18px; height: 18px; flex-shrink: 0; margin-top: 1px; color: var(--afims-primary, #0035A9); }
    .nha-root .tf-info p { margin: 0 0 4px; font-weight: 700; }
    .nha-root .tf-info ul { margin: 0; padding-left: 18px; }
</style>

<!-- The wrapper makes the shared .nha-overlay / .nha-modal rules (scoped to .nha-root) apply wherever this
     form is included; padding/background are neutralised so it takes no space. -->
<div class="nha-root" style="padding:0;background:none;">
<div id="tf-overlay" class="nha-overlay no-print">
    <form id="tf-form" class="nha-modal tf-modal u-modal-lg" novalidate autocomplete="off">
        <div class="nha-modal-hdr">
            <h3 class="nha-modal-title" id="tf-title">Trust Fund — New Entry</h3>
            <button type="button" class="nha-modal-close" id="tf-close" aria-label="Close">&times;</button>
        </div>

        <div class="nha-modal-body" id="tf-body">
            <div id="tf-err" class="tf-err" role="alert"></div>

            <!-- ── Agency & Fund Tracking ───────────────────────────── -->
            <div class="tf-sec">
                <h4 class="tf-sec-hd">Agency &amp; Fund Tracking</h4>

                <div class="nha-fg-row">
                    <div class="nha-fg">
                        <label for="tf-ref">Reference No. <span class="nha-req">*</span></label>
                        <input type="text" id="tf-ref" maxlength="225" placeholder="Enter reference number">
                    </div>
                    <div class="nha-fg">
                        <label for="tf-year">Fiscal Year <span class="nha-req">*</span></label>
                        <input type="text" id="tf-year" inputmode="numeric" maxlength="4" autocomplete="off" placeholder="e.g. 2026">
                    </div>
                </div>

                <div class="nha-fg" style="margin-bottom:0;">
                    <label for="tf-agency">Agency / LGU Name <span class="nha-req">*</span></label>
                    <input type="text" id="tf-agency" maxlength="200" placeholder="Search agency, or type a new one…">
                    <input type="hidden" id="tf-agency-name" value="">
                    <span class="tf-hint" id="tf-agency-hint">Select the agency or LGU that downloaded / released the trust fund — or type its name to add it</span>
                </div>
            </div>

            <!-- ── Download Amount ──────────────────────────────────── -->
            <div class="tf-sec">
                <h4 class="tf-sec-hd">Download Amount</h4>
                <div class="nha-fg-row">
                    <div class="nha-fg" style="margin-bottom:0;">
                        <label for="tf-amount">Trust Fund Amount <span class="nha-req">*</span></label>
                        <div class="tf-money"><span>&#8369;</span><input type="text" inputmode="decimal" id="tf-amount" placeholder="0.00"></div>
                        <span class="tf-hint">Actual cash amount received / downloaded by NHA from the agency</span>
                    </div>
                    <div></div>
                </div>
            </div>

            <!-- ── Remarks ──────────────────────────────────────────── -->
            <div class="tf-sec">
                <h4 class="tf-sec-hd">Remarks</h4>
                <div class="nha-fg" style="margin-bottom:0;">
                    <label for="tf-remarks">Remarks / Notes</label>
                    <textarea id="tf-remarks" rows="3" placeholder="Optional free-form notes about this trust fund entry…"></textarea>
                </div>
            </div>

            <div class="tf-info">
                <svg fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                <div>
                    <p>Trust Fund Process Reminders</p>
                    <ul>
                        <li>Trust Fund entries record cash downloaded by NHA from an agency or LGU under a MOA</li>
                        <li>Reference No., Agency / LGU, Fiscal Year and Amount are required; Remarks are optional. The date recorded is the day the entry is created</li>
                        <li>The Amount is the actual cash received — not the SARO face value</li>
                        <li>Official Receipts (ORs) against this fund are not entered here: once it is saved, use the <strong>+</strong> beside its OR Total on the Trust Funds page — it opens the OR form with this trust fund already picked, and the OR shows under it</li>
                        <li>A trust fund cannot be deleted while ORs are still linked to it</li>
                    </ul>
                </div>
            </div>
        </div>

        <div class="nha-modal-foot">
            <button type="button" class="nha-btn nha-btn-ghost" id="tf-cancel">Cancel</button>
            <button type="submit" class="nha-btn nha-btn-primary" id="tf-save">Save Trust Fund</button>
        </div>
    </form>
</div>
</div><!-- /.nha-root (modal wrapper) -->

<script>
(function () {
    'use strict';

    const API = <?= json_encode($apiBase) ?>;
    const U = {
        read:     id => API + '/fund_tracking/read/' + encodeURIComponent(id),
        add:      API + '/fund_tracking/add',
        update:   id => API + '/fund_tracking/update/' + encodeURIComponent(id),
        types:    API + '/fund-tracking-type/all',
        agencies: API + '/agency/all',
        agencyAdd: API + '/agency/add',
    };

    const $ = id => document.getElementById(id);
    const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
    // Escaped text with the first case-insensitive match of q wrapped in <mark>
    const hl = (text, q) => {
        text = String(text ?? '');
        const i = q ? text.toLowerCase().indexOf(q.toLowerCase()) : -1;
        return i < 0 ? esc(text) : esc(text.slice(0, i)) + '<mark>' + esc(text.slice(i, i + q.length)) + '</mark>' + esc(text.slice(i + q.length));
    };
    // The tracking type of a Trust Fund is spelled "TRUST FUND" in the master list ("TRUST" / "TRUST_FUND" in older data)
    const isTrustCode = code => ['TRUST', 'TRUST FUND'].includes(String(code || '').trim().toUpperCase().replace(/[\s_]+/g, ' '));

    const S = {
        editId: null,
        saving: false,
        opening: false,
        loaded: {},          // which lookups have been read
        typeId: null,        // fims.fund_tracking_type id of the TRUST FUND type
        agencies: [],        // the agencies offered in the list (active ones) [{name}]
        agencyNames: new Map(),  // EVERY agency name (inactive too), lower-cased → its exact spelling: decides "already exists?"
        origAgency: '',      // the agency text of the record being edited — kept as it is, never re-created
    };

    // An agency name as the user typed it, cleaned up: trimmed, inner runs of spaces collapsed
    const normName = s => String(s ?? '').trim().replace(/\s+/g, ' ');
    const nameKey = s => normName(s).toLowerCase();

    /* ── HTTP ─────────────────────────────────────────────────────
       Resolves with the parsed body on { success: true }; otherwise throws the server's message. */
    async function api(url, opts = {}) {
        const headers = typeof opts.body === 'string' ? { 'Content-Type': 'application/json' } : {};
        const res = await fetch(url, { credentials: 'same-origin', ...opts, headers: { ...headers, ...(opts.headers || {}) } });
        let json = null;
        try { json = await res.json(); } catch (_) { /* not JSON */ }
        if (!res.ok || !json || json.success === false) {
            const err = new Error((json && (json.message || json.error)) || ('HTTP ' + res.status));
            err.data = json;
            throw err;
        }
        return json;
    }

    function toast(msg, type = 'info') {
        const colors = { success: '#16a34a', error: '#dc2626', warning: '#d97706', info: '#2563eb' };
        let wrap = document.getElementById('nha-toast-wrap');
        if (!wrap) {
            wrap = document.createElement('div');
            wrap.id = 'nha-toast-wrap';
            wrap.style.cssText = 'position:fixed;top:20px;right:20px;z-index:99999;display:flex;flex-direction:column;gap:8px;pointer-events:none;';
            document.body.appendChild(wrap);
        }
        const color = colors[type] || colors.info;
        const t = document.createElement('div');
        t.style.cssText = `display:flex;align-items:flex-start;gap:10px;padding:12px 14px;background:#fff;border-left:4px solid ${color};border-radius:8px;box-shadow:0 4px 16px rgba(0,0,0,.14);font-size:13px;color:#1e293b;min-width:260px;max-width:340px;pointer-events:auto;`;
        const span = document.createElement('span');
        span.style.flex = '1';
        span.textContent = msg;
        const x = document.createElement('button');
        x.type = 'button';
        x.innerHTML = '&times;';
        x.style.cssText = 'border:none;background:none;cursor:pointer;color:#A9AAB8;font-size:18px;line-height:1;padding:0 2px;flex-shrink:0';
        x.addEventListener('click', () => t.remove());
        t.append(span, x);
        wrap.appendChild(t);
        setTimeout(() => t.remove(), 5000);
    }

    function showErr(msg) {
        const el = $('tf-err');
        el.textContent = msg || '';
        el.style.display = msg ? 'block' : 'none';
        if (msg) $('tf-body').scrollTop = 0;
    }

    /* ── Money input: comma-separated while typing, 2dp on blur ── */
    const parseMoney = str => parseFloat(String(str ?? '').replace(/,/g, ''));
    const fmtMoney = v => Number(v).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });

    function fmtMoneyTyping(str) {
        const s = String(str).replace(/[^\d.]/g, '');
        const dot = s.indexOf('.');
        let intPart = dot === -1 ? s : s.slice(0, dot);
        const dec = dot === -1 ? null : s.slice(dot + 1).replace(/\./g, '').slice(0, 2);
        intPart = intPart.replace(/^0+(?=\d)/, '').replace(/\B(?=(\d{3})+(?!\d))/g, ',');
        return dec === null ? intPart : (intPart || '0') + '.' + dec;
    }

    function wireMoneyInput(input) {
        input.addEventListener('input', () => {
            const before = input.value;
            const caret = input.selectionStart;
            const sig = before.slice(0, caret).replace(/[^\d.]/g, '').length;   // digits/dots left of the caret
            const formatted = fmtMoneyTyping(before);
            if (formatted === before) return;
            input.value = formatted;
            let pos = 0, seen = 0;
            while (pos < formatted.length && seen < sig) { if (/[\d.]/.test(formatted.charAt(pos))) seen++; pos++; }
            input.setSelectionRange(pos, pos);
        });
        input.addEventListener('blur', () => {
            if (input.value === '') return;
            const v = parseMoney(input.value);
            if (!isNaN(v)) input.value = fmtMoney(v);
        });
    }

    /* ── Searchable combobox ──────────────────────────────────────
       A text box + hidden value + a dropdown (the shared .nha-ss-dropdown look, positioned `fixed` from the box so the
       modal's scrolling never clips it and it floats above the overlay). The lists are loaded once, so it filters in memory.
         items() → the options     match(item) → the text a typed query is looked for in
         key / label → the saved value / the text kept in the box once picked     render(item, q) → option html
         onChange() → (optional) called when the USER changes the value: picks one, or empties it. */
    function makeCombo(cfg) {
        const el = x => (typeof x === 'string' ? $(x) : x);      // input / hidden are element ids or the elements themselves
        const input = el(cfg.input), hidden = el(cfg.hidden);
        const box = document.createElement('div');
        box.className = 'nha-ss-dropdown';
        box.style.fontFamily = "'IBM Plex Sans', sans-serif";   // it lives on <body>, outside .nha-root, so it doesn't inherit the page font
        document.body.appendChild(box);
        let list = [], atFocus = '';   // atFocus: the value when the box got focus

        const position = () => {
            const r = input.getBoundingClientRect();
            Object.assign(box.style, { position: 'fixed', left: r.left + 'px', top: (r.bottom + 2) + 'px', width: Math.max(r.width, 280) + 'px' });
        };
        const hide = () => { box.style.display = 'none'; };
        const show = html => { box.innerHTML = html; position(); box.style.display = 'block'; };
        const note = text => show(`<div class="nha-ss-empty">${esc(text)}</div>`);

        function refresh(q) {
            let items = cfg.items();
            if (q) { const ql = q.toLowerCase(); items = items.filter(it => cfg.match(it).toLowerCase().includes(ql)); }
            list = items.slice(0, 60);
            // a creatable combo (cfg.creatable) ends the list with "Add “…”" when what is typed is not an existing item
            const name = cfg.creatable ? normName(q) : '';
            if (name && !cfg.creatable.known(name)) list.push({ name, __new: true });
            if (!list.length) return note(q ? cfg.noMatch : cfg.empty);
            show(list.map((it, i) => it.__new
                ? `<div class="nha-ss-opt tf-opt-new" data-i="${i}">${cfg.creatable.renderNew(it.name)}</div>`
                : `<div class="nha-ss-opt" data-i="${i}">${cfg.render(it, q)}</div>`).join(''));
        }

        function pick(item) {
            hidden.value = cfg.key(item);
            input.value = cfg.label(item);
            input.classList.add('tf-has-value');
            hide();
            atFocus = hidden.value;
            if (cfg.onChange) cfg.onChange();
        }

        input.addEventListener('input', () => {
            hidden.value = '';
            input.classList.remove('tf-has-value');
            refresh(input.value.trim());
        });
        // a picked item leaves its label in the box, which is not a search term — show the full list instead
        input.addEventListener('focus', () => { atFocus = hidden.value; refresh(hidden.value ? '' : input.value.trim()); });
        // A creatable combo lets the user USE a name that is not in the list: whatever is typed (cleaned up) is committed as the
        // value — an existing item in any letter case becomes that item's own spelling. Done when the box loses focus, on Enter,
        // and by the form on Save (commit()), so a name typed and left in the box is never lost. Returns whether it committed.
        function commit() {
            if (!cfg.creatable || hidden.value) return false;
            const name = normName(input.value);
            if (!name) return false;
            hidden.value = cfg.creatable.known(name) || name;
            input.value = hidden.value;
            input.classList.add('tf-has-value');
            return true;
        }
        // what is settled when the user leaves the box (or presses Enter)
        function settle() {
            commit();
            if (!hidden.value) { input.value = ''; input.classList.remove('tf-has-value'); }   // nothing picked → nothing kept
            if (hidden.value !== atFocus) { atFocus = hidden.value; if (cfg.onChange) cfg.onChange(); }   // the user changed / emptied it
        }

        input.addEventListener('blur', () => { commit(); setTimeout(() => { hide(); settle(); }, 150); });   // commit now: a click on Save follows at once
        input.addEventListener('keydown', e => { if (e.key === 'Enter' && cfg.creatable) { e.preventDefault(); settle(); hide(); } });
        box.addEventListener('mousedown', e => {
            e.preventDefault();                                  // keep focus on the input (also when the list's scrollbar is grabbed)
            const el = e.target.closest('.nha-ss-opt');
            if (!el) return;
            pick(list[Number(el.dataset.i)]);
        });
        const reposition = () => { if (box.style.display === 'block') position(); };
        window.addEventListener('scroll', reposition, true);
        window.addEventListener('resize', reposition);

        return {
            set(key, label) { hidden.value = key; input.value = label; input.classList.add('tf-has-value'); },
            reset() { hidden.value = ''; input.value = ''; input.classList.remove('tf-has-value'); hide(); },
            hide,
            commit,
            value: () => hidden.value,
        };
    }

    /* ── Lookups (read once; a failed one is retried the next time the form opens) ── */
    const LOOKUPS = {
        types: {
            label: 'tracking types', url: U.types,
            apply(rows) {
                const t = rows.find(r => !r.deleted_at && isTrustCode(r.fund_tracking_code));
                S.typeId = t ? Number(t.fund_tracking_type_id) : null;
            },
        },
        agencies: {
            label: 'agencies', url: U.agencies,
            apply(rows) {
                // the list offers the active agencies; the name index holds ALL of them, because fims.agency.name is unique —
                // an inactive agency's name can't be added again, it is simply used
                S.agencyNames = new Map(rows.filter(a => nameKey(a.name) !== '').map(a => [nameKey(a.name), String(a.name)]));
                S.agencies = rows
                    .filter(a => a.is_active !== false && String(a.name || '').trim() !== '')
                    .sort((a, b) => String(a.name).localeCompare(String(b.name)));
            },
        },
    };

    // an agency just added to fims.agency joins the list and the name index at once, without reading them again
    function registerAgency(name) {
        S.agencyNames.set(nameKey(name), name);
        if (!S.agencies.some(a => nameKey(a.name) === nameKey(name))) {
            S.agencies.push({ name, is_active: true });
            S.agencies.sort((a, b) => String(a.name).localeCompare(String(b.name)));
        }
    }

    /* ── The Agency field creates an agency that is not there yet ─────
       isNewAgency(): the agency in the field is not in fims.agency (and is not simply the text the record being edited already
       carries). ensureAgency(name) is what Save calls first: an agency that exists is used with its own spelling; a new one is
       added with POST /agency/add. If that is refused because someone added the same name a moment ago, the list is read again
       and that agency is used; only if it still isn't there does the save stop, with the reason. */
    const AGENCY_HINT = 'Select the agency or LGU that downloaded / released the trust fund — or type its name to add it';

    function isNewAgency() {
        const name = $('tf-agency-name').value;
        return name !== '' && !S.agencyNames.has(nameKey(name)) && nameKey(name) !== nameKey(S.origAgency);
    }

    function syncAgencyHint() {
        $('tf-agency-hint').innerHTML = isNewAgency()
            ? '<span class="tf-new-note">New agency</span> — “' + esc($('tf-agency-name').value) + '” will be added to the agency list when you save'
            : AGENCY_HINT;
    }

    async function ensureAgency(name) {
        name = normName(name);
        const known = S.agencyNames.get(nameKey(name));
        if (known) return { name: known, created: false };
        if (nameKey(name) === nameKey(S.origAgency)) return { name, created: false };   // the record's own, untouched agency text

        try {
            await api(U.agencyAdd, { method: 'POST', body: JSON.stringify({ name, is_active: true }) });
        } catch (e) {
            let again = null;
            try { again = (await api(U.agencies)).data || []; } catch (_) { /* fall through to the error below */ }
            const found = again && again.find(a => nameKey(a.name) === nameKey(name));
            if (!found) throw new Error('The agency “' + name + '” could not be added: ' + e.message);
            LOOKUPS.agencies.apply(again);                    // someone else added it: take their spelling and refresh the list
            return { name: String(found.name), created: false };
        }
        registerAgency(name);
        return { name, created: true };
    }

    async function ensureLookups() {
        const pending = Object.keys(LOOKUPS).filter(k => !S.loaded[k]);
        const results = await Promise.allSettled(pending.map(k => api(LOOKUPS[k].url)));
        const failed = [];
        results.forEach((r, i) => {
            const k = pending[i];
            if (r.status === 'fulfilled') { LOOKUPS[k].apply(r.value.data || []); S.loaded[k] = true; }
            else failed.push(`${LOOKUPS[k].label} (${r.reason.message})`);
        });
        if (failed.length) showErr('Could not load ' + failed.join(', ') + '. Close and reopen this form to try again.');
        else if (!S.typeId) showErr('There is no "Trust Fund" tracking type, so a trust fund cannot be saved yet. Add it under Fund Tracking Types first.');
    }

    /* ── Pickers ────────────────────────────────────────────────── */
    const agencyCombo = makeCombo({
        input: 'tf-agency', hidden: 'tf-agency-name',
        items: () => S.agencies,
        match: a => a.name,
        key: a => a.name,                                   // the agency's NAME is what is saved
        label: a => a.name,
        render: (a, q) => `<span class="nha-ss-opt-label" style="color:var(--afims-text, #1A1B21);white-space:normal;">${hl(a.name, q)}</span>`,
        empty: 'No agencies yet — type a name to add one', noMatch: 'No matching agencies',
        // typing a name that is not on the list offers "Add “…”" and, once left in the box, uses it as a new agency
        creatable: {
            known: name => S.agencyNames.get(nameKey(name)) || '',
            renderNew: name => `<span class="nha-ss-opt-code">+ New</span><span class="nha-ss-opt-label" style="color:var(--afims-text, #1A1B21);white-space:normal;">Add “${esc(name)}” as a new agency</span>`,
        },
        onChange: syncAgencyHint,
    });

    /* ── Open / populate / close ────────────────────────────────── */
    function setMode() {
        $('tf-title').textContent = S.editId ? 'Trust Fund — Edit Entry' : 'Trust Fund — New Entry';
        $('tf-save').textContent = S.editId ? 'Update Trust Fund' : 'Save Trust Fund';
    }

    function resetForm() {
        $('tf-form').reset();
        showErr('');
        agencyCombo.reset();
        $('tf-form').querySelectorAll('.tf-invalid').forEach(el => el.classList.remove('tf-invalid'));
        S.origAgency = '';
        syncAgencyHint();
    }

    function populate(r) {
        $('tf-year').value = r.fiscal_year != null ? String(r.fiscal_year) : '';
        $('tf-ref').value = r.reference_id || '';

        const agency = r.agency_name || (r.agency && r.agency.name) || '';
        S.origAgency = agency;                              // saved as it is unless the user changes it — never "created" afresh
        if (agency) agencyCombo.set(agency, agency);        // even a name that is no longer on the agency list
        syncAgencyHint();

        $('tf-amount').value = r.amount != null ? fmtMoney(r.amount) : '';
        $('tf-remarks').value = r.remarks || '';
    }

    async function open(id) {
        if (S.opening) return;
        S.opening = true;
        window.PagePreloader?.show();
        try {
            resetForm();
            S.editId = id ? Number(id) : null;
            setMode();
            // a new entry starts in the current year — type over it for another one (set at once, not after the lookups, so the field is never seen empty)
            if (!S.editId) $('tf-year').value = String(new Date().getFullYear());
            $('tf-overlay').classList.add('open');
            $('tf-body').scrollTop = 0;

            await ensureLookups();

            if (S.editId) {
                try {
                    const rec = (await api(U.read(S.editId))).data;
                    if (!isTrustCode(rec.tracking_type && rec.tracking_type.fund_tracking_code)) {
                        toast('Record #' + S.editId + ' is not a Trust Fund.', 'error');
                        close();
                        return;
                    }
                    populate(rec);
                } catch (e) {
                    toast('Could not load record #' + S.editId + ': ' + e.message, 'error');
                    close();
                    return;
                }
            }
        } finally {
            S.opening = false;
            window.PagePreloader?.hide();
        }
    }

    function close() {
        $('tf-overlay').classList.remove('open');
        agencyCombo.hide();
    }

    /* ── Save ───────────────────────────────────────────────────── */
    async function save(ev) {
        ev.preventDefault();
        if (S.saving) return;
        showErr('');
        agencyCombo.commit();            // an agency name typed and still sitting in the box counts
        syncAgencyHint();

        const v = id => $(id).value.trim();
        $('tf-form').querySelectorAll('.tf-invalid').forEach(el => el.classList.remove('tf-invalid'));
        const missing = [];
        const need = (id, label, bad) => { if (bad) { $(id).classList.add('tf-invalid'); missing.push(label); } };
        need('tf-ref', 'Reference No.', v('tf-ref') === '');
        need('tf-agency', 'Agency / LGU Name', $('tf-agency-name').value === '');
        const yr = Number($('tf-year').value);
        need('tf-year', 'Fiscal Year (a 4-digit year)', !/^\d{4}$/.test($('tf-year').value) || yr < 1900 || yr > 2200);
        need('tf-amount', 'Trust Fund Amount', !(parseMoney(v('tf-amount')) > 0));
        if (missing.length) return showErr('Please fill in the required fields: ' + missing.join(', ').replace(/\.$/, '') + '.');   // a label that ends in a period ("Reference No.") is not doubled
        if (!S.typeId) return showErr('There is no "Trust Fund" tracking type, so a trust fund cannot be saved yet. Add it under Fund Tracking Types first.');

        const btn = $('tf-save');
        const label = btn.textContent;
        S.saving = true;
        btn.disabled = true;
        btn.textContent = S.editId ? 'Updating…' : 'Saving…';
        window.PagePreloader?.show();
        let addedAgency = '';            // the agency created by THIS save, so a failure after it can say so
        try {
            // an agency that is not on the list yet is added to it first; the trust fund is then saved with that agency
            const agency = await ensureAgency($('tf-agency-name').value);
            if (agency.created) addedAgency = agency.name;
            syncAgencyHint();            // it exists now: the "new agency" note goes

            // Every field the form has is always sent (null clears an optional one on update, '' clears the text); parent_id,
            // nature of fund, name and the rest are not on this form, so they are never sent and an edit leaves them as they are.
            // There is no date: the API stamps the day the record is created.
            const payload = {
                tracking_type_id: S.typeId,
                fiscal_year: yr,
                agency_name: agency.name,
                reference_id: v('tf-ref'),
                amount: parseMoney(v('tf-amount')),
                remarks: v('tf-remarks'),
            };

            // An OR is not saved here: it is its own entry, added with the "+" on this trust fund's row (the OR form, with this trust
            // fund already picked as its parent) — the same way an NCA is added under a SARO.
            const wasEdit = !!S.editId;
            if (wasEdit) await api(U.update(S.editId), { method: 'PATCH', body: JSON.stringify(payload) });
            else await api(U.add, { method: 'POST', body: JSON.stringify(payload) });

            close();
            toast((wasEdit ? 'Trust fund updated successfully.' : 'Trust fund saved successfully.')
                + (agency.created ? ` The new agency “${agency.name}” was added to the agency list.` : ''), 'success');
            if (typeof window.tfl_reload === 'function') window.tfl_reload();
        } catch (e) {
            // the agency stays added even though the trust fund was not saved — say so, so pressing Save again is no surprise
            showErr(e.message + (addedAgency ? ` (The new agency “${addedAgency}” has already been added to the agency list.)` : ''));
            btn.textContent = label;
        } finally {
            S.saving = false;
            btn.disabled = false;
            window.PagePreloader?.hide();
        }
    }

    /* ── Wire-up (the markup exists once, here; every open starts it over via resetForm) ── */
    wireMoneyInput($('tf-amount'));
    // the Fiscal Year is typed: digits only, at most 4
    $('tf-year').addEventListener('input', () => {
        const y = $('tf-year');
        y.value = y.value.replace(/\D/g, '').slice(0, 4);
    });
    $('tf-form').addEventListener('submit', save);
    $('tf-form').addEventListener('keydown', e => { if (e.key === 'Enter' && e.target.tagName !== 'TEXTAREA' && e.target.type !== 'submit') e.preventDefault(); });
    $('tf-close').addEventListener('click', close);
    $('tf-cancel').addEventListener('click', close);
    document.addEventListener('keydown', e => { if (e.key === 'Escape' && $('tf-overlay').classList.contains('open') && !S.saving) close(); });

    window.trustFundModal = { open, close };
}());
</script>
