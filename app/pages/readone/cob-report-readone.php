<?php
/*
 * COB — "Generate Report" dialog. prefix: cobr_
 *
 * Opened by the Generate Report button of the COB page (app/pages/cob-page.php): window.cobReport.open([tab]). The dialog has three tabs, one report each —
 *     Sources and Uses of Funds      (layout_by = fund_source)   the board presentation's summary: Sources by fund source, Uses by Component and Sub-Component
 *     Uses of Funds Per Component    (layout_by = component)     the Uses of Funds table on its own: TOTAL, Capital Outlay (Project Related, Other Capital Outlay), COE — and their Sub-Components
 *     Uses of Funds Per Region       (layout_by = region)        the Regional Offices under a TOTAL row (Summary 5) → optionally Program → Sub-Program → Project
 * — the page's own table (Per Program) is not touched. On a tab the user picks how deep the report goes (the first level only … down to the projects), checks a
 * PREVIEW (switchable PDF / Excel look), then exports to PDF or Excel. Every report's table has the Source of Fund columns and only those — Total · Beginning Balance (Fund Balance,
 * Carry-over Obligations) · New Funds, under a two-row header (CobReportService); the COB table's own eight amount columns are not in the report.
 *
 * Everything is built by the server (GET /cob/report, CobReportService): the preview is the very HTML the PDF is laid out from, the Excel
 * preview an imitation of the sheet from the same rows and palette — so a file always matches what was previewed. The report covers every record
 * matching the page's filters (not just the rows expanded on screen), in the Amount Unit picked in the dialog (a dropdown of its own; it starts at the page's Amount Unit and
 * changing it leaves the page's untouched), and only what the caller's RC may see.
 * Export buttons stay off while the preview loads or is empty, and the export asks for exactly the parameters the preview was drawn from.
 *
 * Included INSIDE the page's .nha-root (the overlay / modal rules of _shared/css/nha-fims.css are scoped to it).
 *
 * LOAD ORDER: this file's <script> runs BEFORE the page's own <script>, so nothing here may touch the page's globals at load. COB_API, cob_params()
 * and cob_state are read when open() runs, never earlier.
 */

// The tabs, in order: key (the server's layout_by) => [label, icon]. The labels and icons are the ones of the old COB page's tab bar.
$_cobr_tabs = [
    'fund_source' => ['Sources and Uses of Funds',
        '<path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/>'],
    'component' => ['Uses of Funds Per Component',
        '<path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19.428 15.428a2 2 0 00-1.022-.547l-2.387-.477a6 6 0 00-3.86.517l-.318.158a6 6 0 01-3.86.517L6.05 15.21a2 2 0 00-1.806.547M8 4h8l-1 4H9L8 4zm-1 4h10l1.5 4.5h-13L7 8z"/>'],
    'region' => ['Uses of Funds Per Region',
        '<path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z"/><circle cx="12" cy="11" r="3" stroke-linecap="round" stroke-linejoin="round" stroke-width="2"/>'],
    'dbm' => ['DBM Submission',
        '<path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 13h6m-3-3v6m5 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/>'],
];
?>
<style>
/* the three report tabs: a soft rounded bar, the open tab a white pill */
#cobr-overlay .cobr-tabs { display: flex; gap: 4px; width: fit-content; max-width: 100%; margin: 0 0 16px; padding: 4px; overflow-x: auto; background: var(--afims-surface-subtle, #F4F7FA); border: 1px solid var(--afims-border, #E4ECF2); border-radius: 10px; }
#cobr-overlay .cobr-tab { display: inline-flex; align-items: center; justify-content: center; gap: 7px; flex: 0 0 auto; padding: 9px 16px; border: 0; border-radius: 8px; background: transparent; color: var(--afims-text-muted, #62657E); font: inherit; font-size: 13px; font-weight: 600; white-space: nowrap; cursor: pointer; transition: background .15s, color .15s; }
#cobr-overlay .cobr-tab svg { width: 14px; height: 14px; flex-shrink: 0; fill: none; stroke: currentColor; }
#cobr-overlay .cobr-tab:hover { color: var(--afims-heading, #000E3E); }
#cobr-overlay .cobr-tab.active { background: var(--afims-surface, #fff); color: var(--afims-heading, #000E3E); box-shadow: 0 1px 3px rgba(15, 32, 69, .16); }
#cobr-overlay .cobr-tab:focus-visible { outline: 2px solid var(--afims-heading-fill, #000E3E); outline-offset: 1px; }

#cobr-overlay .cobr-sub { margin: 0 0 14px; font-size: 12.5px; color: var(--afims-text-muted, #62657E); }
#cobr-overlay .cobr-lbl { margin: 0 0 6px; font-size: 10.5px; font-weight: 700; letter-spacing: .05em; text-transform: uppercase; color: var(--afims-text-muted, #62657E); }
#cobr-overlay .cobr-opts { display: grid; grid-template-columns: repeat(auto-fit, minmax(290px, 1fr)); gap: 8px; margin-bottom: 16px; }
#cobr-overlay .cobr-opt { display: flex; align-items: flex-start; gap: 9px; padding: 9px 11px; border: 1px solid var(--afims-border, #E4ECF2); border-radius: 9px; cursor: pointer; }
#cobr-overlay .cobr-opt:hover { background: var(--afims-surface-subtle, #F4F7FA); }
#cobr-overlay .cobr-opt.on { border-color: var(--afims-heading-fill, #000E3E); background: var(--afims-surface-subtle, #F4F7FA); box-shadow: 0 0 0 1px var(--afims-heading-fill, #000E3E) inset; }
#cobr-overlay .cobr-opt input { margin-top: 3px; accent-color: var(--afims-heading-fill, #000E3E); }
#cobr-overlay .cobr-opt strong { display: block; font-size: 12.5px; color: var(--afims-heading, #000E3E); }
#cobr-overlay .cobr-opt small { display: block; margin-top: 1px; font-size: 11.5px; color: var(--afims-text-muted, #62657E); }
#cobr-overlay .cobr-unitbar { margin-bottom: 16px; }
#cobr-overlay .cobr-unitbar .cobr-lbl { display: block; }
#cobr-overlay #cobr-unit-sel { width: 100%; max-width: 260px; }
#cobr-overlay .cobr-pvbar { display: flex; align-items: center; justify-content: space-between; gap: 10px; margin-bottom: 6px; }
#cobr-overlay .cobr-pvbar .cobr-lbl { margin: 0; }
#cobr-overlay .cobr-seg { display: inline-flex; border: 1px solid var(--afims-border, #E4ECF2); border-radius: 8px; overflow: hidden; }
#cobr-overlay .cobr-seg button { padding: 5px 14px; font-size: 12px; font-weight: 600; border: 0; background: var(--afims-surface, #fff); color: var(--afims-text-muted, #62657E); cursor: pointer; font-family: inherit; }
#cobr-overlay .cobr-seg button.active { background: var(--afims-heading-fill, #000E3E); color: #fff; }
#cobr-overlay .cobr-stage { max-height: 44vh; overflow: auto; padding: 14px; background: #E8ECF2; border: 1px solid var(--afims-border, #E4ECF2); border-radius: 10px; }
#cobr-overlay .cobr-paper-wrap { min-width: 760px; padding: 14px 16px; background: #fff; box-shadow: 0 1px 6px rgba(15, 32, 69, .18); }
#cobr-overlay .cobr-empty { padding: 28px 8px; text-align: center; font-size: 13px; color: var(--afims-text-muted, #62657E); }
#cobr-overlay .cobr-note { margin: 10px 0 0; font-size: 11.5px; line-height: 1.5; color: var(--afims-text-muted, #62657E); }
#cobr-overlay .cobr-msg { min-height: 16px; margin: 6px 0 0; font-size: 12.5px; font-weight: 600; color: #b42318; }
</style>

<div id="cobr-overlay" class="nha-overlay no-print">
    <div class="nha-modal u-modal-xl" role="dialog" aria-modal="true" aria-labelledby="cobr-title">
        <div class="nha-modal-hdr">
            <h3 id="cobr-title">Generate Report</h3>
            <button type="button" class="nha-modal-close" id="cobr-x" aria-label="Close">&times;</button>
        </div>
        <div class="nha-modal-body">
            <p class="cobr-sub">Pick a report, choose what to include, check the preview, then export to PDF or Excel.</p>

            <div class="cobr-tabs" id="cobr-tabs" role="tablist" aria-label="Report">
                <?php foreach ($_cobr_tabs as $_k => [$_label, $_icon]) { ?>
                <button type="button" class="cobr-tab" id="cobr-tab-<?php echo $_k; ?>" data-tab="<?php echo $_k; ?>" role="tab" aria-selected="false" aria-controls="cobr-panel" tabindex="-1">
                    <svg viewBox="0 0 24 24" aria-hidden="true"><?php echo $_icon; ?></svg><?php echo htmlspecialchars($_label); ?>
                </button>
                <?php } ?>
            </div>

            <div id="cobr-panel" role="tabpanel">
                <p class="cobr-lbl" id="cobr-opts-lbl">What to include</p>
                <div class="cobr-opts" id="cobr-opts" role="radiogroup" aria-labelledby="cobr-opts-lbl"></div>

                <!-- Filter: which sheet of the open report, chosen apart from how deep it goes. Only a tab that defines `extras` (below) shows it — today the DBM Submission. -->
                <div id="cobr-extra-wrap" hidden>
                    <p class="cobr-lbl" id="cobr-extra-lbl">Additional filter</p>
                    <div class="cobr-opts" id="cobr-extra" role="radiogroup" aria-labelledby="cobr-extra-lbl"></div>
                </div>

                <!-- Amount Unit: the report's own — it starts at the page's, picking another here reloads the preview and goes with the export; the page's own Amount Unit is not touched. -->
                <div class="cobr-unitbar">
                    <label class="cobr-lbl" for="cobr-unit-sel">Amount Unit</label>
                    <select id="cobr-unit-sel" class="nha-filter-select">
                        <option value="full">Full Amount</option>
                        <option value="thousand">Thousands (K)</option>
                        <option value="million">Millions (M)</option>
                        <option value="billion">Billions (B)</option>
                    </select>
                </div>

                <div class="cobr-pvbar">
                    <p class="cobr-lbl">Preview <span id="cobr-count"></span></p>
                    <div class="cobr-seg" role="group" aria-label="Preview as">
                        <button type="button" class="active" id="cobr-seg-pdf" aria-pressed="true">PDF</button>
                        <button type="button" id="cobr-seg-xlsx" aria-pressed="false">Excel</button>
                    </div>
                </div>
                <div class="cobr-stage"><div id="cobr-preview" aria-live="polite"></div></div>
            </div>

            <p class="cobr-note">Covers every record matching the page's filters, not only the rows opened on screen. Amounts in <strong id="cobr-unit">—</strong>.
                The file matches the preview.</p>
            <p class="cobr-msg" id="cobr-msg" role="alert"></p>
        </div>
        <div class="nha-modal-foot">
            <button type="button" class="nha-btn nha-btn-ghost" id="cobr-cancel">Cancel</button>
            <button type="button" class="nha-btn nha-btn-outline" id="cobr-pdf" disabled>Export to PDF</button>
            <button type="button" class="nha-btn nha-btn-primary" id="cobr-xlsx" disabled>Export to Excel</button>
        </div>
    </div>
</div>

<script>
/* ══════════════════════════════════════════════════════════════
   COB GENERATE REPORT   prefix: cobr_   (see the notes at the top of this file)
═══════════════════════════════════════════════════════════════ */
(function () {
    const $ = id => document.getElementById(id);
    const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));

    // The tabs, in the order of the tab bar (the first one is the one the dialog opens on). `key` is the server's layout_by. What each can include is listed
    // shallowest first (the server's CobReportService::LAYOUTS says the same, longhand). A level means "down to it": a program with no Sub-Program simply
    // has no Sub-Program row.
    const TABS = {
        // The board presentation's summary — Sources by fund source (NG Support, Trust Funds, Corporate & Other Receipts), Uses by Component (Capital Outlay: Project Related and Other Capital
        // Outlay, and COE), optionally down to the Sub-Components. `def` = the level it opens on (the full summary).
        fund_source: { title: 'Sources and Uses of Funds', def: 1, levels: [
            ['Uses by Component', 'Fund sources, then Capital Outlay (Project Related, Other Capital Outlay) and COE'],
            ['Uses by Component and Sub-Component', 'As in the board presentation — down to Project Development, Housing Support … MOOE'],
            ['Uses by Component, Sub-Component, Program and Sub-Program', 'Also the programs and sub-programs under each Capital Outlay sub-component (COE has none)'],
            ['Uses by Component, Sub-Component, Program, Sub-Program and Project', 'Also the projects under them'],
        ] },
        // The Uses of Funds table on its own: TOTAL, then Capital Outlay (Project Related, Other Capital Outlay) and COE, optionally down to the Sub-Components (the level it opens on).
        component: { title: 'Uses of Funds Per Component', def: 1, levels: [
            ['Component', 'TOTAL, then Capital Outlay (Project Related, Other Capital Outlay) and COE'],
            ['Component and Sub-Component', 'Down to Project Development, Housing Support … Personnel Services, MOOE'],
            ['Component, Sub-Component, Program and Sub-Program', 'Also the programs and sub-programs under each Capital Outlay sub-component (COE has none)'],
            ['Component, Sub-Component, Program, Sub-Program and Project', 'Also the projects under them'],
        ] },
        // Summary 5: the Regional Offices under a TOTAL row (the first level — as on the board slide); deeper levels split each one by program / sub-program / project.
        region: { title: 'Uses of Funds Per Region', levels: [
            ['Regional Office', 'TOTAL, then one row per regional office'],
            ['Regional Office + Program', 'Offices split by program'],
            ['Regional Office + Program + Sub-Program', 'Programs split by sub-program'],
            ['Regional Office + Program + Sub-Program + Projects', 'Down to the projects'],
        ] },
    };
    // DBM Submission: the COB as sent to the DBM. It has no "What to include" (each sheet is as deep as it is); its FILTER is the sheet — COB per Component, per Region or per Program — and one is
    // always picked (`defExtra`). The columns are those of the old sheet: Proposed Budget · Beginning Balance · New Funds · Accounts Payable.
    TABS.dbm = { title: 'DBM Submission', levels: [], extrasLabel: 'Filter', defExtra: 'dbm_component', extras: [
        { key: 'dbm_component', label: 'COB per Component', hint: 'Capital Outlay (Project Related, Other Capital Outlay) and COE by Sub-Component — Project Development as New Works and Carry-over Works' },
        { key: 'dbm_region', label: 'COB per Region', hint: 'The same, with Project Development split by regional office' },
        { key: 'dbm_program', label: 'COB per Program', hint: 'The same, with Project Development, Housing Support and Land Acquisition/Assembly split by program and sub-program' },
    ] };
    const ORDER = Object.keys(TABS);

    const state = {
        tab: ORDER[0], depth: 0, mode: 'pdf',
        depths: {},        // tab -> the level chosen on it, so going back to a tab finds it as it was left (until the dialog is closed)
        unit: '',          // the Amount Unit picked in the dialog (full | thousand | million | billion); set from the page's own when the dialog opens
        extra: '',         // the filter of the open tab ('' = none) — the DBM Submission's sheet
        extras: {},        // tab -> its filter, remembered like depths
        seq: 0,            // bumped on every load / close: a slow answer for an older request is dropped
        ready: false,      // there is a loaded, non-empty preview
        busy: false,       // an export is running
        busyFormat: null,  // which one: 'pdf' | 'xlsx'
        model: null,       // the loaded report model (both looks) — switching PDF / Excel redraws it without a refetch
        query: null,       // the exact parameters the shown preview was drawn from — the export asks for the same
        lastFocus: null,
    };

    const setMsg = t => { $('cobr-msg').textContent = t || ''; };
    function syncButtons() {
        const off = state.busy || !state.ready;
        $('cobr-pdf').disabled = $('cobr-xlsx').disabled = off;
        $('cobr-unit-sel').disabled = state.busy;   // not while an export runs: the dialog must keep showing what is being exported
        $('cobr-pdf').textContent = state.busy && state.busyFormat === 'pdf' ? 'Preparing PDF…' : 'Export to PDF';
        $('cobr-xlsx').textContent = state.busy && state.busyFormat === 'xlsx' ? 'Preparing Excel…' : 'Export to Excel';
    }
    const preview = html => { $('cobr-preview').innerHTML = html; };
    const previewMessage = t => { preview(`<div class="cobr-empty">${esc(t)}</div>`); $('cobr-count').textContent = ''; };

    // The page's filters (and central=1) as the page itself would send them, plus the Amount Unit — the one picked in this dialog (it starts at the page's), read now, not at load.
    function pageQuery() {
        if (typeof cob_params !== 'function' || typeof cob_state === 'undefined') throw new Error('The COB page is not ready.');
        return Object.assign({}, cob_params(), { unit: state.unit || cob_state.unit });
    }

    async function call(query) {
        if (typeof COB_API === 'undefined') throw new Error('The COB page is not ready.');
        const res = await fetch(`${COB_API}/report?${new URLSearchParams(query)}`, { credentials: 'same-origin', headers: { Accept: 'application/json' } });
        let json = null; try { json = await res.json(); } catch (e) { /* not JSON */ }
        if (!res.ok || !json || json.success === false) throw new Error((json && json.message) || ('HTTP ' + res.status));
        return json;
    }

    // The tab bar: the open tab is the one tab stop (roving tabindex), the arrow keys move between the tabs.
    function renderTabs() {
        for (const key of ORDER) {
            const b = $('cobr-tab-' + key), on = key === state.tab;
            b.classList.toggle('active', on);
            b.setAttribute('aria-selected', on ? 'true' : 'false');
            b.tabIndex = on ? 0 : -1;
        }
        $('cobr-panel').setAttribute('aria-labelledby', 'cobr-tab-' + state.tab);
    }

    function renderOptions() {
        const tab = TABS[state.tab];
        $('cobr-opts-lbl').hidden = $('cobr-opts').hidden = !tab.levels.length;   // a tab with no levels (DBM Submission) has no "What to include"
        $('cobr-opts').innerHTML = tab.levels.map(([label, hint], i) => `<label class="cobr-opt${i === state.depth ? ' on' : ''}">
            <input type="radio" name="cobr-depth" value="${i}"${i === state.depth ? ' checked' : ''}>
            <span><strong>${esc(label)}</strong><small>${esc(hint)}</small></span></label>`).join('');
    }

    // The filter block: shown only on a tab that has `extras` (the DBM Submission), under its own title (`extrasLabel`).
    function renderExtras() {
        const extras = TABS[state.tab].extras;
        $('cobr-extra-wrap').hidden = !extras;
        $('cobr-extra-lbl').textContent = TABS[state.tab].extrasLabel || 'Additional filter';
        $('cobr-extra').innerHTML = (extras || []).map(x => `<label class="cobr-opt${x.key === state.extra ? ' on' : ''}">
            <input type="radio" name="cobr-extra" value="${esc(x.key)}"${x.key === state.extra ? ' checked' : ''}>
            <span><strong>${esc(x.label)}</strong><small>${esc(x.hint)}</small></span></label>`).join('');
    }

    function renderPreview(model) {
        $('cobr-unit').textContent = model.unit_label;
        if (!model.row_count) {
            state.ready = false;
            previewMessage('No approved records match the page\'s filters — there is nothing to export.');
        } else {
            preview(`<div class="cobr-paper-wrap">${state.mode === 'xlsx' ? model.preview_xlsx : model.preview_pdf}</div>`);
            $('cobr-count').textContent = `${model.row_count} row${model.row_count === 1 ? '' : 's'}`;
            state.ready = true;
        }
        syncButtons();
    }

    async function load() {
        const my = ++state.seq;
        state.ready = false; state.model = null;
        syncButtons(); setMsg('');
        previewMessage('Loading preview…');
        try {
            const query = Object.assign(pageQuery(), { layout_by: state.tab, depth: state.depth, format: 'json' }, state.extra ? { extra: state.extra } : {});
            const json = await call(query);
            if (my !== state.seq) return;                 // closed, or another tab / depth chosen, while loading
            state.query = query; state.model = json.data;
            renderPreview(json.data);
        } catch (e) {
            if (my !== state.seq) return;
            previewMessage('Could not load the preview: ' + e.message);
        }
    }

    // Another report. Not while an export runs (it would leave the dialog showing something other than what is being exported).
    function setTab(tab, focus) {
        if (!TABS[tab] || tab === state.tab || state.busy) return;
        state.depths[state.tab] = state.depth; state.extras[state.tab] = state.extra;
        state.tab = tab; state.depth = state.depths[tab] ?? TABS[tab].def ?? 0; state.extra = state.extras[tab] ?? TABS[tab].defExtra ?? '';
        renderTabs(); renderOptions(); renderExtras();
        if (focus) $('cobr-tab-' + tab).focus();
        load();
    }

    // open() / open('region'): the dialog on its first tab, or on the tab asked for
    function open(tab) {
        const overlay = $('cobr-overlay');
        if (!overlay.classList.contains('open')) state.lastFocus = document.activeElement;
        state.tab = TABS[tab] ? tab : ORDER[0]; state.depth = TABS[state.tab].def ?? 0; state.depths = {}; state.extra = TABS[state.tab].defExtra ?? ''; state.extras = {}; state.busy = false;
        renderTabs(); renderOptions(); renderExtras();
        // the Amount Unit starts at the page's (read now: the page's script loads after this one); changing it here leaves the page's own as it is
        state.unit = (typeof cob_state !== 'undefined' && cob_state.unit) || 'full';
        $('cobr-unit-sel').value = state.unit;
        $('cobr-unit').textContent = '—';
        overlay.classList.add('open');
        $('cobr-tab-' + state.tab).focus();
        load();
    }

    function close() {
        const overlay = $('cobr-overlay');
        if (state.busy || !overlay.classList.contains('open')) return;   // let a running export finish first
        state.seq++; state.ready = false; state.query = null; state.model = null;
        preview('');
        overlay.classList.remove('open');
        const back = state.lastFocus; state.lastFocus = null;
        if (back && back.focus && document.contains(back)) back.focus();
    }

    function setMode(mode) {
        state.mode = mode === 'xlsx' ? 'xlsx' : 'pdf';
        for (const m of ['pdf', 'xlsx']) { const b = $('cobr-seg-' + m); b.classList.toggle('active', m === state.mode); b.setAttribute('aria-pressed', m === state.mode ? 'true' : 'false'); }
        if (state.model) renderPreview(state.model);   // the same loaded model in the other look — nothing to refetch
    }

    function download(base64, mime, filename) {
        const bin = atob(base64), bytes = new Uint8Array(bin.length);
        for (let i = 0; i < bin.length; i++) bytes[i] = bin.charCodeAt(i);
        const url = URL.createObjectURL(new Blob([bytes], { type: mime }));
        const a = document.createElement('a');
        a.href = url; a.download = filename;
        document.body.appendChild(a); a.click(); a.remove();
        setTimeout(() => URL.revokeObjectURL(url), 1000);
    }

    async function run(format) {
        if (state.busy || !state.ready || !state.query) return;
        state.busy = true; state.busyFormat = format; syncButtons(); setMsg('');
        try {
            const json = await call(Object.assign({}, state.query, { format }));     // exactly what the preview was drawn from
            download(json.data, json.mime, json.filename);
            state.busy = false;
            close();
        } catch (e) {
            state.busy = false;
            setMsg('Export failed: ' + e.message);
        } finally {
            state.busy = false; syncButtons();
        }
    }

    function bind() {
        $('cobr-x').addEventListener('click', close);
        $('cobr-cancel').addEventListener('click', close);
        $('cobr-overlay').addEventListener('click', e => { if (e.target === $('cobr-overlay')) close(); });
        $('cobr-tabs').addEventListener('click', e => {
            const b = e.target.closest('[data-tab]');
            if (b) setTab(b.dataset.tab, false);
        });
        $('cobr-tabs').addEventListener('keydown', e => {
            const i = ORDER.indexOf(state.tab);
            const to = { ArrowRight: ORDER[(i + 1) % ORDER.length], ArrowLeft: ORDER[(i + ORDER.length - 1) % ORDER.length], Home: ORDER[0], End: ORDER[ORDER.length - 1] }[e.key];
            if (to) { e.preventDefault(); setTab(to, true); }
        });
        $('cobr-opts').addEventListener('change', e => {
            if (e.target.name !== 'cobr-depth') return;
            state.depth = parseInt(e.target.value, 10) || 0;
            $('cobr-opts').querySelectorAll('.cobr-opt').forEach(l => l.classList.toggle('on', l.contains(e.target)));
            load();
        });
        $('cobr-extra').addEventListener('change', e => {
            if (e.target.name !== 'cobr-extra') return;
            state.extra = e.target.value;
            $('cobr-extra').querySelectorAll('.cobr-opt').forEach(l => l.classList.toggle('on', l.contains(e.target)));
            load();
        });
        $('cobr-unit-sel').addEventListener('change', e => {
            if (state.busy) return;
            state.unit = e.target.value;
            load();
        });
        $('cobr-seg-pdf').addEventListener('click', () => setMode('pdf'));
        $('cobr-seg-xlsx').addEventListener('click', () => setMode('xlsx'));
        $('cobr-pdf').addEventListener('click', () => run('pdf'));
        $('cobr-xlsx').addEventListener('click', () => run('xlsx'));
        document.addEventListener('keydown', e => {
            if (e.key === 'Escape' && $('cobr-overlay').classList.contains('open')) { e.preventDefault(); close(); }
        });
    }
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', bind); else bind();

    window.cobReport = { open, close };
})();
</script>
