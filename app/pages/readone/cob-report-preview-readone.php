<?php
/*
 * COB — "Report Preview" dialog. prefix: cobrp_
 *
 * Opened by the Preview Report button of the COB Report page (app/pages/cob-report.php): window.cobReportPreview.open(params), params = what GET /cob/report takes —
 * layout_by (fund_source | component | region | dbm), depth, extra (the DBM Submission's sheet), unit and the filters (fiscal_yr, type_of_fund_id, component_id, region_id,
 * program_code, search) + central=1. Which report, how deep and in which unit are chosen ON THE PAGE; this dialog only shows the result and exports it. It fetches the report as JSON
 * (CobReportService::report(), format=json) and shows it with the look of the file, switchable:
 *
 *     PDF      the very HTML the PDF is laid out from
 *     Excel    an imitation of the sheet from the same rows and palette
 *
 * Export to PDF / Export to Excel ask the server for the file, with exactly the parameters the preview was drawn from, so a file always matches what was previewed; both stay off while the
 * report loads or when there is nothing in it. Nothing is saved anywhere. The report covers every record matching the page's filters and only what the caller's RC may see.
 *
 * Included INSIDE the page's .nha-root (the overlay / modal rules of _shared/css/nha-fims.css are scoped to it).
 *
 * LOAD ORDER: this file's <script> runs BEFORE the page's own <script>, so nothing here may touch the page's globals at load. COBR_API is read when open() runs, never earlier.
 */
?>
<style>
#cobrp-overlay .cobrp-bar { display: flex; align-items: center; flex-wrap: wrap; gap: 12px; margin: 0 0 10px; }
#cobrp-overlay .cobrp-seg { display: inline-flex; border: 1px solid var(--afims-border, #E4ECF2); border-radius: 8px; overflow: hidden; }
#cobrp-overlay .cobrp-seg button { padding: 6px 16px; font-size: 12px; font-weight: 600; border: 0; background: var(--afims-surface, #fff); color: var(--afims-text-muted, #62657E); cursor: pointer; font-family: inherit; }
#cobrp-overlay .cobrp-seg button.active { background: var(--afims-heading-fill, #000E3E); color: #fff; }
#cobrp-overlay .cobrp-hint { font-size: 11.5px; color: var(--afims-text-muted, #62657E); }
#cobrp-overlay .cobrp-stage { max-height: 56vh; overflow: auto; padding: 14px; background: #E8ECF2; border: 1px solid var(--afims-border, #E4ECF2); border-radius: 10px; }
#cobrp-overlay .cobrp-paper { min-width: 760px; padding: 14px 16px; background: #fff; box-shadow: 0 1px 6px rgba(15, 32, 69, .18); }
#cobrp-overlay .cobrp-empty { padding: 36px 8px; text-align: center; font-size: 13px; color: var(--afims-text-muted, #62657E); }
#cobrp-overlay .cobrp-note { margin: 10px 0 0; font-size: 11.5px; line-height: 1.5; color: var(--afims-text-muted, #62657E); }
#cobrp-overlay .cobrp-msg { min-height: 16px; margin: 6px 0 0; font-size: 12.5px; font-weight: 600; color: #b42318; }
</style>

<div id="cobrp-overlay" class="nha-overlay no-print">
    <div class="nha-modal u-modal-xl" role="dialog" aria-modal="true" aria-labelledby="cobrp-title">
        <div class="nha-modal-hdr">
            <h3 id="cobrp-title">Report Preview</h3>
            <button type="button" class="nha-modal-close" id="cobrp-x" aria-label="Close">&times;</button>
        </div>
        <div class="nha-modal-body">
            <div class="cobrp-bar">
                <div class="cobrp-seg" role="group" aria-label="Preview as">
                    <button type="button" class="active" id="cobrp-seg-pdf" aria-pressed="true">PDF</button>
                    <button type="button" id="cobrp-seg-xlsx" aria-pressed="false">Excel</button>
                </div>
                <span class="cobrp-hint"><span id="cobrp-info"></span> <span id="cobrp-count"></span></span>
            </div>
            <div class="cobrp-stage"><div id="cobrp-preview" aria-live="polite"></div></div>
            <p class="cobrp-note">Covers every record matching the filters chosen on the page. Number format: <strong id="cobrp-unit">—</strong>. The file matches the preview.</p>
            <p class="cobrp-msg" id="cobrp-msg" role="alert"></p>
        </div>
        <div class="nha-modal-foot">
            <button type="button" class="nha-btn nha-btn-ghost" id="cobrp-close">Close</button>
            <button type="button" class="nha-btn nha-btn-outline" id="cobrp-pdf" disabled>Export to PDF</button>
            <button type="button" class="nha-btn nha-btn-primary" id="cobrp-xlsx" disabled>Export to Excel</button>
        </div>
    </div>
</div>

<script>
/* ══════════════════════════════════════════════════════════════
   COB REPORT PREVIEW   prefix: cobrp_   (see the notes at the top of this file)
═══════════════════════════════════════════════════════════════ */
(function () {
    const $ = id => document.getElementById(id);
    const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));

    const state = {
        mode: 'pdf',       // the look of the preview; the same loaded model is redrawn in the other one without a refetch
        seq: 0,            // bumped on every open / close: a slow answer for an older request is dropped
        ready: false,      // there is a loaded, non-empty report
        busy: false,       // an export is running
        busyFormat: null,  // which one: 'pdf' | 'xlsx'
        model: null,       // the loaded report model (both looks)
        query: null,       // the exact parameters the shown preview was drawn from — an export asks for the same
        lastFocus: null,
    };

    const setMsg = t => { $('cobrp-msg').textContent = t || ''; };
    function syncButtons() {
        const off = state.busy || !state.ready;
        $('cobrp-pdf').disabled = $('cobrp-xlsx').disabled = off;
        $('cobrp-pdf').textContent = state.busy && state.busyFormat === 'pdf' ? 'Preparing PDF…' : 'Export to PDF';
        $('cobrp-xlsx').textContent = state.busy && state.busyFormat === 'xlsx' ? 'Preparing Excel…' : 'Export to Excel';
    }
    const preview = html => { $('cobrp-preview').innerHTML = html; };
    const previewMessage = t => { preview(`<div class="cobrp-empty">${esc(t)}</div>`); $('cobrp-count').textContent = ''; };

    async function call(query) {
        if (typeof COBR_API === 'undefined') throw new Error('The COB Report page is not ready.');
        const res = await fetch(`${COBR_API}/report?${new URLSearchParams(query)}`, { credentials: 'same-origin', headers: { Accept: 'application/json' } });
        let json = null; try { json = await res.json(); } catch (e) { /* not JSON */ }
        if (!res.ok || !json || json.success === false) throw new Error((json && json.message) || ('HTTP ' + res.status));
        return json;
    }

    function renderPreview(model) {
        $('cobrp-title').textContent = 'Report Preview — ' + model.heading;
        $('cobrp-info').textContent = [model.include, model.fiscal_year].filter(Boolean).join(' · ');
        $('cobrp-unit').textContent = model.unit_label;
        if (!model.row_count) {
            state.ready = false;
            previewMessage('No approved records match the filters — there is nothing to export.');
        } else {
            preview(`<div class="cobrp-paper">${state.mode === 'xlsx' ? model.preview_xlsx : model.preview_pdf}</div>`);
            $('cobrp-count').textContent = `· ${model.row_count} row${model.row_count === 1 ? '' : 's'}`;
            state.ready = true;
        }
        syncButtons();
    }

    async function load(params) {
        const my = ++state.seq;
        state.ready = false; state.model = null; state.query = null;
        syncButtons(); setMsg('');
        previewMessage('Generating the report…');
        try {
            const query = Object.assign({}, params, { format: 'json' });
            const json = await call(query);
            if (my !== state.seq) return;                 // closed, or opened again, while loading
            state.query = query; state.model = json.data;
            renderPreview(json.data);
        } catch (e) {
            if (my !== state.seq) return;
            previewMessage('Could not generate the report: ' + e.message);
        }
    }

    function open(params) {
        const overlay = $('cobrp-overlay');
        if (!overlay.classList.contains('open')) state.lastFocus = document.activeElement;
        state.busy = false;
        $('cobrp-title').textContent = 'Report Preview';
        $('cobrp-info').textContent = ''; $('cobrp-unit').textContent = '—';
        overlay.classList.add('open');
        $('cobrp-close').focus();
        return load(params);
    }

    function close() {
        const overlay = $('cobrp-overlay');
        if (state.busy || !overlay.classList.contains('open')) return;   // let a running export finish first
        state.seq++; state.ready = false; state.query = null; state.model = null;
        preview('');
        overlay.classList.remove('open');
        const back = state.lastFocus; state.lastFocus = null;
        if (back && back.focus && document.contains(back)) back.focus();
    }

    function setMode(mode) {
        state.mode = mode === 'xlsx' ? 'xlsx' : 'pdf';
        for (const m of ['pdf', 'xlsx']) { const b = $('cobrp-seg-' + m); b.classList.toggle('active', m === state.mode); b.setAttribute('aria-pressed', m === state.mode ? 'true' : 'false'); }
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
        $('cobrp-x').addEventListener('click', close);
        $('cobrp-close').addEventListener('click', close);
        $('cobrp-overlay').addEventListener('click', e => { if (e.target === $('cobrp-overlay')) close(); });
        $('cobrp-seg-pdf').addEventListener('click', () => setMode('pdf'));
        $('cobrp-seg-xlsx').addEventListener('click', () => setMode('xlsx'));
        $('cobrp-pdf').addEventListener('click', () => run('pdf'));
        $('cobrp-xlsx').addEventListener('click', () => run('xlsx'));
        document.addEventListener('keydown', e => {
            if (e.key === 'Escape' && $('cobrp-overlay').classList.contains('open')) { e.preventDefault(); close(); }
        });
    }
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', bind); else bind();

    window.cobReportPreview = { open, close };
})();
</script>
