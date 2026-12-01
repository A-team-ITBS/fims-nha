<?php
/*
 * FMR — "Report Preview" dialog. prefix: fmrp_
 *
 * Opened by the Preview Report button of the FMR page (app/pages/fmr-page.php): window.fmrPreview.open(params), params = what GET /fmr/report takes —
 * report, fiscal_yr_from, fiscal_yr_to, unit, title, depth (+ central=1). The dialog fetches the report as JSON (FmrService::report(), format=json) and shows it two ways:
 *
 *     Report          the report on screen (navy cover, rows tinted by level)
 *     Print Preview   the PRINT SHEET — a complete page in a frame, black on white, the page as it prints
 *
 * Print prints that frame (what is previewed is what prints); Export to PDF asks the server for the same sheet laid out by Dompdf, Export to Excel for the workbook. Both exports
 * ask for exactly the parameters the preview was drawn from, and stay off while the report loads or when there is nothing in it. Nothing is saved anywhere.
 *
 * Included INSIDE the page's .nha-root (the overlay / modal rules of _shared/css/nha-fims.css are scoped to it).
 *
 * LOAD ORDER: this file's <script> runs BEFORE the page's own <script>, so nothing here may touch the page's globals at load. FMR_API is read when open() runs, never earlier.
 */
?>
<style>
#fmrp-overlay .fmrp-bar { display: flex; align-items: center; flex-wrap: wrap; gap: 12px; margin: 0 0 10px; }
#fmrp-overlay .fmrp-seg { display: inline-flex; border: 1px solid var(--afims-border, #E4ECF2); border-radius: 8px; overflow: hidden; }
#fmrp-overlay .fmrp-seg button { padding: 6px 16px; font-size: 12px; font-weight: 600; border: 0; background: var(--afims-surface, #fff); color: var(--afims-text-muted, #62657E); cursor: pointer; font-family: inherit; }
#fmrp-overlay .fmrp-seg button.active { background: var(--afims-heading-fill, #000E3E); color: #fff; }
#fmrp-overlay .fmrp-hint { font-size: 11.5px; color: var(--afims-text-muted, #62657E); }
#fmrp-overlay .fmrp-stage { padding: 14px; background: #E8ECF2; border: 1px solid var(--afims-border, #E4ECF2); border-radius: 10px; }
#fmrp-overlay .fmrp-paper { padding: 16px; background: #fff; border-radius: 6px; box-shadow: 0 1px 6px rgba(15, 32, 69, .18); }
#fmrp-overlay .fmrp-frame { display: block; width: 100%; height: 62vh; border: 1px solid var(--afims-border, #E4ECF2); border-radius: 6px; background: #E5E7EB; }
#fmrp-overlay .fmrp-empty { padding: 36px 8px; text-align: center; font-size: 13px; color: var(--afims-text-muted, #62657E); }
#fmrp-overlay .fmrp-msg { min-height: 16px; margin: 8px 0 0; font-size: 12.5px; font-weight: 600; color: #b42318; }
</style>

<div id="fmrp-overlay" class="nha-overlay no-print">
    <div class="nha-modal u-modal-xl" role="dialog" aria-modal="true" aria-labelledby="fmrp-title">
        <div class="nha-modal-hdr">
            <h3 id="fmrp-title">Report Preview</h3>
            <button type="button" class="nha-modal-close" id="fmrp-x" aria-label="Close">&times;</button>
        </div>
        <div class="nha-modal-body">
            <div class="fmrp-bar">
                <div class="fmrp-seg" role="group" aria-label="Preview as">
                    <button type="button" class="active" id="fmrp-vw-report" aria-pressed="true">Report</button>
                    <button type="button" id="fmrp-vw-print" aria-pressed="false">Print Preview</button>
                </div>
                <span class="fmrp-hint">Print Preview shows the page exactly as it will be printed.</span>
            </div>
            <div class="fmrp-stage">
                <div id="fmrp-report" class="fmrp-paper" aria-live="polite"></div>
                <iframe id="fmrp-frame" class="fmrp-frame" title="Print preview" hidden></iframe>
            </div>
            <p class="fmrp-msg" id="fmrp-msg" role="alert"></p>
        </div>
        <div class="nha-modal-foot">
            <button type="button" class="nha-btn nha-btn-ghost" id="fmrp-close">Close</button>
            <button type="button" class="nha-btn nha-btn-outline" id="fmrp-print" disabled>Print</button>
            <button type="button" class="nha-btn nha-btn-outline" id="fmrp-pdf" disabled>Export to PDF</button>
            <button type="button" class="nha-btn nha-btn-primary" id="fmrp-xlsx" disabled>Export to Excel</button>
        </div>
    </div>
</div>

<script>
/* ══════════════════════════════════════════════════════════════
   FMR REPORT PREVIEW   prefix: fmrp_   (see the notes at the top of this file)
═══════════════════════════════════════════════════════════════ */
(function () {
    const $ = id => document.getElementById(id);
    const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));

    const state = {
        view: 'report',
        seq: 0,            // bumped on every open / close: a slow answer for an older request is dropped
        ready: false,      // there is a loaded report with something in it
        busy: false,       // an export is running
        busyFormat: null,  // which one: 'pdf' | 'xlsx'
        query: null,       // the exact parameters the shown report was drawn from — an export asks for the same
        lastFocus: null,
    };

    const setMsg = t => { $('fmrp-msg').textContent = t || ''; };
    function syncButtons() {
        const off = state.busy || !state.ready;
        $('fmrp-print').disabled = $('fmrp-pdf').disabled = $('fmrp-xlsx').disabled = off;
        $('fmrp-pdf').textContent = state.busy && state.busyFormat === 'pdf' ? 'Preparing PDF…' : 'Export to PDF';
        $('fmrp-xlsx').textContent = state.busy && state.busyFormat === 'xlsx' ? 'Preparing Excel…' : 'Export to Excel';
    }
    const showMessage = t => { $('fmrp-report').innerHTML = `<div class="fmrp-empty">${esc(t)}</div>`; $('fmrp-frame').srcdoc = ''; };

    async function call(query) {
        if (typeof FMR_API === 'undefined') throw new Error('The FMR page is not ready.');
        const res = await fetch(`${FMR_API}/report?${new URLSearchParams(query)}`, { credentials: 'same-origin', headers: { Accept: 'application/json' } });
        let json = null; try { json = await res.json(); } catch (e) { /* not JSON */ }
        if (!res.ok || !json || json.success === false) throw new Error((json && json.message) || ('HTTP ' + res.status));
        return json;
    }

    // Report / Print Preview: the same loaded report, two ways of looking at it
    function setView(view) {
        state.view = view === 'print' ? 'print' : 'report';
        const print = state.view === 'print';
        $('fmrp-report').hidden = print;
        $('fmrp-frame').hidden = !print;
        for (const [id, on] of [['fmrp-vw-report', !print], ['fmrp-vw-print', print]]) { $(id).classList.toggle('active', on); $(id).setAttribute('aria-pressed', on ? 'true' : 'false'); }
    }

    async function load(params) {
        const my = ++state.seq;
        state.ready = false; state.query = null;
        syncButtons(); setMsg('');
        showMessage('Generating the report…');
        try {
            const query = Object.assign({}, params, { format: 'json' });
            const json = await call(query);
            if (my !== state.seq) return;                // closed, or opened again, while loading
            const m = json.data;
            $('fmrp-title').textContent = 'Report Preview — ' + m.title;
            $('fmrp-report').innerHTML = m.report_html;
            // the trailing comment makes every srcdoc unique, so a report opened again always reloads the frame
            $('fmrp-frame').srcdoc = m.print_html + `<!-- ${Date.now()} -->`;
            state.query = params;
            state.ready = !!m.has_data;                  // nothing in it, nothing to print or export
            if (!m.has_data) setMsg(m.empty);
            syncButtons();
        } catch (e) {
            if (my !== state.seq) return;
            showMessage('Could not generate the report: ' + e.message);
        }
    }

    function open(params) {
        const overlay = $('fmrp-overlay');
        if (!overlay.classList.contains('open')) state.lastFocus = document.activeElement;
        state.busy = false;
        $('fmrp-title').textContent = 'Report Preview';
        setView('report');
        overlay.classList.add('open');
        $('fmrp-close').focus();
        return load(params);
    }

    function close() {
        const overlay = $('fmrp-overlay');
        if (state.busy || !overlay.classList.contains('open')) return;   // let a running export finish first
        state.seq++; state.ready = false; state.query = null;
        $('fmrp-report').innerHTML = ''; $('fmrp-frame').srcdoc = '';
        overlay.classList.remove('open');
        const back = state.lastFocus; state.lastFocus = null;
        if (back && back.focus && document.contains(back)) back.focus();
    }

    // Print goes through the visible preview: switch to it, then print that frame — what you saw is what prints.
    function print() {
        if (!state.ready) return;
        setView('print');
        const frame = $('fmrp-frame');
        // 50 ms: let the frame paint first
        setTimeout(() => { try { frame.contentWindow.focus(); frame.contentWindow.print(); } catch (e) { setMsg('Could not print: ' + e.message); } }, 50);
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
        } catch (e) {
            setMsg('Export failed: ' + e.message);
        } finally {
            state.busy = false; syncButtons();
        }
    }

    function bind() {
        $('fmrp-x').addEventListener('click', close);
        $('fmrp-close').addEventListener('click', close);
        $('fmrp-overlay').addEventListener('click', e => { if (e.target === $('fmrp-overlay')) close(); });
        $('fmrp-vw-report').addEventListener('click', () => setView('report'));
        $('fmrp-vw-print').addEventListener('click', () => setView('print'));
        $('fmrp-print').addEventListener('click', print);
        $('fmrp-pdf').addEventListener('click', () => run('pdf'));
        $('fmrp-xlsx').addEventListener('click', () => run('xlsx'));
        document.addEventListener('keydown', e => {
            if (e.key === 'Escape' && $('fmrp-overlay').classList.contains('open')) { e.preventDefault(); close(); }
        });
    }
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', bind); else bind();

    window.fmrPreview = { open, close };
})();
</script>
