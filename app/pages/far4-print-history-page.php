<?php
namespace PHPMaker2024\FIMS;
@session_start();

// FAR 4 — Print History. The audit trail of every time FAR 4 was explicitly printed or downloaded
// (far4-reports-page.php records one here on each Print / Download).
// Each row keeps a snapshot of the exact figures printed; "Check for changes" re-opens FAR 4 for the
// same filters and compares the live figures against that snapshot.
//   API: app/routes/far_print_log.php → BalanceSheetPrintLogService (fims.report_print_log, report_type='FAR4'). Prefix: f4h_ / f4h-.
$_f4h_api = rtrim((string) Config('API.FIMS_URL'), '/');
$_f4h_api = preg_match('~/api$~', $_f4h_api) ? $_f4h_api : $_f4h_api . '/api';
?>

<link rel="stylesheet" href="/_shared/css/nha-fims.css?v=<?= @filemtime($_SERVER['DOCUMENT_ROOT'] . '/_shared/css/nha-fims.css') ?>" />

<div id="f4h-root" class="nha-root nha-fs">

    <!-- ── HEADER ─────────────────────────────────────────── -->
    <div class="app-page-header no-print">
        <div class="app-page-header-icon">
            <svg width="22" height="22" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                <path stroke-linecap="round" stroke-linejoin="round" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/>
            </svg>
        </div>
        <div>
            <h1 class="app-page-title">FAR 4 — Print History</h1>
            <p class="app-page-subtitle">Every time FAR 4 is printed or downloaded, a copy of the exact figures is saved here.
                Use <strong>Check for changes</strong> to see whether the current figures still match a printed copy — i.e. whether anything
                was edited after it was printed.</p>
        </div>
        <div class="app-page-header-actions">
            <a href="Far4Reportspage" class="nha-btn-hdr" title="Back to FAR 4">
                <svg width="13" height="13" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M15 19l-7-7 7-7"/></svg>
                Back
            </a>
            <button id="f4h-refresh" type="button" class="nha-btn-hdr" title="Refresh">
                <svg width="13" height="13" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/></svg>
                Refresh
            </button>
        </div>
    </div>

    <!-- Error banner -->
    <div id="f4h-error" class="nha-error" style="display:none;">
        <svg fill="none" viewBox="0 0 24 24" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/></svg>
        <span id="f4h-error-msg">Failed to load data.</span>
    </div>

    <!-- ── FILTERS ────────────────────────────────────────── -->
    <div class="nha-filters no-print" style="display:flex; align-items:flex-end; gap:12px;">
        <div class="nha-filter-row" style="flex:1;">
            <div class="nha-filter-group">
                <label class="nha-filter-label" for="f4h-filter-fy">Fiscal Year</label>
                <select id="f4h-filter-fy" class="nha-filter-select"><option value="">All Years</option></select>
            </div>
            <div class="nha-filter-group" style="flex:1;">
                <label class="nha-filter-label" for="f4h-filter-search">Printed By</label>
                <input type="text" id="f4h-filter-search" class="nha-filter-select" placeholder="Search by name…">
            </div>
        </div>
    </div>

    <!-- ── TABLE ──────────────────────────────────────────── -->
    <div class="nha-table-wrap fims-report-table-wrap">
        <div class="nha-tbl-scroll fims-report-table-scroll">
            <table class="nha-tbl fims-report-table">
                <thead>
                    <tr>
                        <th>Printed / Downloaded</th>
                        <th>Printed By</th>
                        <th class="text-center">Fiscal Year</th>
                        <th>Month</th>
                        <th class="text-center">Action</th>
                        <th class="text-end">Check</th>
                    </tr>
                </thead>
                <tbody id="f4h-tbody">
                    <tr><td colspan="6"><div class="nha-loader"><div class="nha-spinner-sm"></div> Loading…</div></td></tr>
                </tbody>
            </table>
        </div>
    </div>

    <!-- ── VIEW PRINTED COPY (modal) ──────────────────────── -->
    <div id="f4h-overlay" class="nha-overlay no-print">
        <div class="nha-modal nha-modal-xl" role="dialog" aria-modal="true" aria-labelledby="f4h-x-title">
            <div class="nha-modal-hdr">
                <h3 class="nha-modal-title" id="f4h-x-title">Printed copy</h3>
                <button type="button" class="nha-modal-close" id="f4h-x-close" aria-label="Close">&times;</button>
            </div>
            <div class="nha-modal-body">
                <p id="f4h-x-meta" class="nha-fs-hint" style="margin:0 0 10px;"></p>
                <div class="nha-tbl-scroll" style="max-height:60vh;overflow:auto;">
                    <table class="nha-tbl fims-report-table" id="f4h-x-table"><tbody></tbody></table>
                </div>
            </div>
        </div>
    </div>

</div><!-- /#f4h-root -->

<script>
/* ══════════════════════════════════════════════════════════════
   FAR 4 PRINT HISTORY   prefix: f4h_
═══════════════════════════════════════════════════════════════ */
const F4H_BASE = <?= json_encode($_f4h_api) ?>;
const F4H_API  = F4H_BASE + '/far4/print-log';
const F4H_M_LABEL = { m01: 'January', m02: 'February', m03: 'March', m04: 'April', m05: 'May', m06: 'June', m07: 'July', m08: 'August', m09: 'September', m10: 'October', m11: 'November', m12: 'December' };
/* What the report was printed for (the log's view_mode) */
const f4h_viewLabel = r => F4H_M_LABEL[r.view_mode] || r.view_mode || '—';
let f4h_timer = null;

const $f4h = id => document.getElementById(id);

function f4h_authFetch(url, opts = {}) {
    const headers = { ...(opts.headers || {}) };
    const t = window.ew && window.ew.API_JWT_TOKEN;
    if (t) headers['X-Authorization'] = 'Bearer ' + t;
    return fetch(url, { credentials: 'same-origin', ...opts, headers });
}

function f4h_boot() {
    $f4h('f4h-refresh')?.addEventListener('click', f4h_load);
    $f4h('f4h-filter-fy')?.addEventListener('change', f4h_load);
    $f4h('f4h-filter-search')?.addEventListener('input', () => { clearTimeout(f4h_timer); f4h_timer = setTimeout(f4h_load, 300); });
    $f4h('f4h-x-close')?.addEventListener('click', f4h_closeModal);
    $f4h('f4h-overlay')?.addEventListener('click', e => { if (e.target === $f4h('f4h-overlay')) f4h_closeModal(); });
    document.addEventListener('keydown', e => { if (e.key === 'Escape') f4h_closeModal(); });
    f4h_load();
}
if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', f4h_boot);
else f4h_boot();

async function f4h_load() {
    f4h_hideError();
    const tbody = $f4h('f4h-tbody');
    tbody.innerHTML = `<tr><td colspan="6"><div class="nha-loader"><div class="nha-spinner-sm"></div> Loading…</div></td></tr>`;
    const params = new URLSearchParams({ report_type: 'FAR4', limit: '200' });
    const fy = $f4h('f4h-filter-fy').value;
    const search = $f4h('f4h-filter-search').value.trim();
    if (fy) params.set('fiscal_year', fy);
    if (search) params.set('search', search);
    try {
        const res = await f4h_authFetch(`${F4H_API}?${params}`);
        if (!res.ok) throw new Error('HTTP ' + res.status);
        const json = await res.json();
        if (!json.success) throw new Error(json.message || 'Failed to load print history.');
        f4h_fillYears(json.data || []);
        f4h_render(json.data || []);
    } catch (e) {
        tbody.innerHTML = `<tr><td colspan="6"><div class="nha-empty nha-empty-sm"><span class="nha-empty-title">Could not load print history.</span></div></td></tr>`;
        f4h_showError(e.message);
    }
}

/* Seed the Fiscal Year filter from the years present in the log (only once, keeping the current choice). */
function f4h_fillYears(rows) {
    const sel = $f4h('f4h-filter-fy');
    if (sel.options.length > 1) return;
    const years = [...new Set(rows.map(r => r.fiscal_year).filter(Boolean))].sort((a, b) => b - a);
    sel.innerHTML = '<option value="">All Years</option>' + years.map(y => `<option value="${y}">${y}</option>`).join('');
}

function f4h_render(rows) {
    const tbody = $f4h('f4h-tbody');
    if (!rows.length) {
        tbody.innerHTML = `<tr><td colspan="6"><div class="nha-empty nha-empty-sm"><span class="nha-empty-title">No prints recorded yet.</span></div></td></tr>`;
        return;
    }
    tbody.innerHTML = rows.map(r => `
        <tr>
            <td style="white-space:nowrap;">${f4h_datetime(r.printed_at)}</td>
            <td>${f4h_esc(r.printed_by_name || '—')}</td>
            <td class="text-center">${f4h_esc(r.fiscal_year || '—')}</td>
            <td style="white-space:nowrap;">${f4h_esc(f4h_viewLabel(r))}</td>
            <td class="text-center">
                <span class="nha-bdg ${r.action === 'download' ? 'nha-bdg-gray' : 'nha-bdg-green'}">${r.action === 'download' ? 'Download' : 'Print'}</span>
                <small style="color:#888;">${(r.format || '').toUpperCase()}</small>
            </td>
            <td class="text-end" style="white-space:nowrap;">
                <button type="button" class="nha-btn nha-btn-outline nha-btn-sm" onclick="f4h_viewCopy(${r.print_log_id})">View printed copy</button>
                <button type="button" class="nha-btn nha-btn-primary nha-btn-sm" onclick="f4h_checkChanges(${r.print_log_id})">Check for changes</button>
            </td>
        </tr>`).join('');
}

/* Re-open FAR 4 for the filters this copy was printed with, in verify mode (?verifyLog=ID).
   far4-reports-page.php reads ?fiscal_year / ?quarter|?month / ?verifyLog. */
async function f4h_checkChanges(id) {
    try {
        const res = await f4h_authFetch(`${F4H_API}/${id}`);
        const json = await res.json();
        if (!json.success) throw new Error(json.message || 'Could not open this copy.');
        const r = json.data;
        const p = new URLSearchParams({ verifyLog: String(id) });
        if (r.fiscal_year) p.set('fiscal_year', r.fiscal_year);
        if (/^m(0[1-9]|1[0-2])$/.test(r.view_mode || '')) p.set('month', String(+r.view_mode.slice(1)));
        window.location.href = 'Far4Reportspage?' + p.toString();
    } catch (e) {
        f4h_showError(e.message);
    }
}

/* Show the exact figures that were printed (the stored snapshot), read-only. */
async function f4h_viewCopy(id) {
    f4h_hideError();
    try {
        const res = await f4h_authFetch(`${F4H_API}/${id}`);
        const json = await res.json();
        if (!json.success) throw new Error(json.message || 'Could not load this copy.');
        const r = json.data, snap = r.snapshot || {};
        $f4h('f4h-x-title').textContent = r.report_title || 'Printed copy';
        $f4h('f4h-x-meta').textContent = `Printed by ${r.printed_by_name || '—'} on ${f4h_datetime(r.printed_at)}`
            + ` · ${f4h_viewLabel(r)} · ${(r.format || '').toUpperCase()} · ${r.action === 'download' ? 'Download' : 'Print'}`;

        const cols = snap.columns || [];
        const textCol = i => (snap.rows || []).some(row => typeof (row.values || [])[i - 1] === 'string' && row.values[i - 1] !== '');   // a text column (left) vs an amount column (right)
        const head = `<thead><tr>${cols.map((c, i) => `<th class="${i > 0 && !textCol(i) ? 'text-end' : ''}" style="white-space:nowrap;">${f4h_esc(c)}</th>`).join('')}</tr></thead>`;
        const body = (snap.rows || []).map(row => {
            const kind = row.kind || 'account';
            if (kind === 'major') return `<tr class="fims-report-table-major-row"><td colspan="${cols.length}">${f4h_esc(row.title)}</td></tr>`;
            const cls = (kind === 'grand' || kind === 'total') ? 'fims-report-table-total-row'
                      : kind === 'subtotal' ? 'fims-report-table-subtotal-row' : 'fims-report-table-row';
            // Every value is an amount (right-aligned); the title cell carries the project name + code.
            const cells = (row.values || []).map(v => typeof v === 'string'
                ? `<td style="white-space:nowrap;">${f4h_esc(v)}</td>`
                : `<td class="text-end nha-mono fims-report-table-num" style="white-space:nowrap;">${f4h_amt(v)}</td>`).join('');
            return `<tr class="${cls}"><td style="white-space:normal;min-width:240px;">${f4h_esc(row.title)}</td>${cells}</tr>`;
        }).join('');
        $f4h('f4h-x-table').innerHTML = head + `<tbody>${body}</tbody>`;
        $f4h('f4h-overlay').classList.add('open');
    } catch (e) {
        f4h_showError(e.message);
    }
}

function f4h_closeModal() { $f4h('f4h-overlay').classList.remove('open'); }

/* ── Formatters ────────────────────────────────────────────── */
function f4h_amt(v) {
    if (v === null || v === undefined || v === '') return '';
    if (typeof v === 'string') return f4h_esc(v);
    const n = Number(v);
    if (Math.abs(n) < 0.005) return '-';
    const s = Math.abs(n).toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    return n < 0 ? `<span class="fims-report-table-neg">(${s})</span>` : s;
}
function f4h_date(s) { return s ? new Date(String(s).replace(' ', 'T')).toLocaleDateString('en-PH', { year: 'numeric', month: '2-digit', day: '2-digit' }) : ''; }
function f4h_datetime(s) { return s ? new Date(String(s).replace(' ', 'T')).toLocaleString('en-PH') : '—'; }
function f4h_esc(text) {
    if (text === null || text === undefined) return '';
    const d = document.createElement('div');
    d.textContent = text;
    return d.innerHTML;
}
function f4h_showError(msg) { $f4h('f4h-error').style.display = 'flex'; $f4h('f4h-error-msg').textContent = msg; }
function f4h_hideError()    { $f4h('f4h-error').style.display = 'none'; }
</script>
