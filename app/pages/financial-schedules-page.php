<?php
namespace PHPMaker2024\FIMS;
@session_start();
$_fsc_api = Config('API.FIMS_URL');
/*
 * financial-schedules-page.php — Financial Schedules (PHPMaker page FinancialSchedulesPage, view views/FinancialSchedulesPage.php).
 *
 * The schedule of ONE account — like the General Ledger, but grouped by RESPONSIBILITY CENTER (Sector → offices) with one line per PROJECT:
 *   "SCHEDULE OF CONSTRUCTION IN PROGRESS-BUILDINGS & OTHER STRUCTURES / 1-06-98-030 / AS OF JUNE 30, 2026", columns PROJECT/LOCATION | CONTRACT | AMOUNT,
 *   a "Total {sector}" after each sector and a grand total. CONTRACT shows the contractor's name and, under it, the contract inputted on the project's SWA when there is one. Filters like the General Ledger: Account, Fiscal year (the schedule is as of its last
 *   day, or today for the current year; the As of date can still be moved inside it) and Book (Consolidated = all books together, the default). The amount is the net balance (debit − credit) of the account and its sub-ledgers on the General Ledger up to the
 *   as-of date (per responsibility center and project). A project that was transferred out of the account (its transfer JEV approved) is not listed in the account it left — only in the account
 *   it was transferred to. "Print Preview" opens the same schedule as a print window.
 * API: GET /financial-schedules/accounts (account search), /options (books), /schedule (routes/financial_schedules.php → FinancialScheduleService).
 */
?>

<link rel="stylesheet" href="/_shared/css/nha-fims.css?v=<?= @filemtime($_SERVER['DOCUMENT_ROOT'] . '/_shared/css/nha-fims.css') ?>" />

<style>
#fsc-root .fsc-fl { display:flex;flex-wrap:wrap;gap:14px 18px;align-items:flex-end; }
#fsc-root .fsc-f { display:flex;flex-direction:column;gap:4px; }
#fsc-root .fsc-lbl { font-size:11px;font-weight:600;text-transform:uppercase;letter-spacing:.04em;color:var(--afims-text-muted, #62657E); }
#fsc-root .fsc-in { box-sizing:border-box;padding:9px 12px;font-size:14px;font-family:inherit;color:var(--afims-text, #1A1B21);background:var(--afims-surface, #FFFFFF);border:1px solid var(--afims-border, #E4ECF2);border-radius:8px;min-height:38px; }
#fsc-root .fsc-in:focus { outline:none;border-color:var(--afims-primary, #0035A9); }
/* searchable account */
#fsc-root .fsc-fc { position:relative;min-width:340px; }
#fsc-root .fsc-fc .fsc-in { width:100%; }
#fsc-root .fsc-fc-list { display:none;position:absolute;z-index:70;top:calc(100% + 4px);left:0;min-width:100%;width:max-content;max-width:min(620px, 92vw);max-height:280px;overflow:auto;background:var(--afims-surface, #fff);border:1px solid var(--afims-border, #d1d5db);border-radius:8px;box-shadow:0 8px 24px rgba(0,0,0,.14); }
#fsc-root .fsc-fc.open .fsc-fc-list { display:block; }
#fsc-root .fsc-fc-opt { padding:8px 12px;font-size:13px;cursor:pointer;white-space:normal;word-break:break-word; }
#fsc-root .fsc-fc-opt:hover { background:var(--afims-surface-subtle, #F4F7FA); }
#fsc-root .fsc-fc-opt.active { font-weight:600;color:var(--afims-primary, #0035A9); }
#fsc-root .fsc-fc-empty { padding:8px 12px;font-size:13px;color:var(--afims-text-secondary, #6b7280); }
/* the schedule, as it is printed */
#fsc-root .fsc-sheet { background:var(--afims-surface, #FFFFFF);border:1px solid var(--afims-border, #E4ECF2);border-radius:10px;padding:22px 26px;overflow-x:auto; }
#fsc-root .fsc-title { text-align:center;font-weight:700;font-size:15px;line-height:1.6;margin-bottom:14px; }
#fsc-root .fsc-tbl { width:100%;border-collapse:collapse;font-size:13px; }
#fsc-root .fsc-tbl th { font-weight:700;text-align:center;padding:8px 10px;border:1px solid var(--afims-text, #1A1B21); }
#fsc-root .fsc-tbl td { padding:5px 10px;vertical-align:top;border-left:1px solid var(--afims-text, #1A1B21);border-right:1px solid var(--afims-text, #1A1B21); }
#fsc-root .fsc-tbl tr:last-child td { border-bottom:1px solid var(--afims-text, #1A1B21); }
#fsc-root .fsc-amt { text-align:right;white-space:nowrap;vertical-align:bottom !important; }
#fsc-root .fsc-g1 td:first-child { font-weight:700;text-transform:uppercase; }
#fsc-root .fsc-g2 td:first-child { font-weight:700;padding-left:22px; }
#fsc-root .fsc-g3 td:first-child { padding-left:22px; }
#fsc-root .fsc-g3.deep td:first-child { padding-left:34px; }
#fsc-root .fsc-p td:first-child { padding-left:46px; }
#fsc-root .fsc-p.deep td:first-child { padding-left:58px; }
#fsc-root .fsc-tot td { font-weight:700;border-top:1px solid var(--afims-text, #1A1B21);border-bottom:1px solid var(--afims-text, #1A1B21); }
#fsc-root .fsc-tot td:nth-child(2) { text-align:center; }
#fsc-root .fsc-grand td { font-weight:700;background:var(--afims-surface-subtle, #F4F7FA);border-top:2px solid var(--afims-text, #1A1B21);border-bottom:2px solid var(--afims-text, #1A1B21); }
#fsc-root .fsc-grand td:nth-child(2) { text-align:center; }
#fsc-root .fsc-empty { padding:36px 12px;text-align:center;color:var(--afims-text-muted, #62657E);font-size:13px; }
#fsc-root .fsc-neg { color:#B91C1C; }
</style>

<div id="fsc-root" class="nha-root">

    <!-- ── HEADER ─────────────────────────────────────────── -->
    <div class="app-page-header no-print">
        <div class="app-page-header-icon">
            <svg width="22" height="22" fill="none" viewBox="0 0 24 24" stroke="#fff" stroke-width="1.8">
                <path stroke-linecap="round" stroke-linejoin="round" d="M9 17v-2m3 2v-4m3 4v-6m2 10H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/>
            </svg>
        </div>
        <div>
            <h1 class="app-page-title">Financial Schedules</h1>
            <p class="app-page-subtitle">The schedule of an account by responsibility center and project, as of a date — like the General Ledger, grouped by sector and office.</p>
        </div>
        <div class="app-page-header-actions">
            <button id="fsc-print" type="button" class="nha-btn-hdr" title="Print preview of the schedule" disabled>
                <svg width="13" height="13" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z"/></svg>
                Print Preview
            </button>
            <button id="fsc-refresh" type="button" class="nha-btn-hdr" title="Refresh">
                <svg width="13" height="13" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/></svg>
                Refresh
            </button>
        </div>
    </div>

    <!-- ── FILTERS ────────────────────────────────────────── -->
    <div class="nha-filters no-print">
        <div class="fsc-fl">
            <div class="fsc-f">
                <label class="fsc-lbl" for="fsc-acct-text">Account <span style="color:#DC2626;">*</span></label>
                <div class="fsc-fc" id="fsc-fc"><input type="text" id="fsc-acct-text" class="fsc-in" autocomplete="off" placeholder="Search an account code or title…"><input type="hidden" id="fsc-acct"><div class="fsc-fc-list"></div></div>
            </div>
            <div class="fsc-f">
                <label class="fsc-lbl" for="fsc-fy">Fiscal year</label>
                <select id="fsc-fy" class="fsc-in"><option value="">All years</option></select>
            </div>
            <div class="fsc-f">
                <label class="fsc-lbl" for="fsc-asof">As of</label>
                <input type="date" id="fsc-asof" class="fsc-in">
            </div>
            <div class="fsc-f">
                <label class="fsc-lbl" for="fsc-book">Book</label>
                <select id="fsc-book" class="fsc-in"><option value="">Consolidated</option></select>
            </div>
        </div>
    </div>

    <!-- ── THE SCHEDULE ───────────────────────────────────── -->
    <div class="fsc-sheet" id="fsc-sheet"><div class="fsc-empty">Choose an account to generate its schedule.</div></div>

</div><!-- /#fsc-root -->

<script>
/* ══════════════════════════════════════════════════════════════
   FINANCIAL SCHEDULES   prefix: fsc_   (GET /financial-schedules/schedule)
═══════════════════════════════════════════════════════════════ */
const FSC_BASE = '<?php echo $_fsc_api; ?>';
const FSC_API  = FSC_BASE + '/financial-schedules';
let fsc_data = null, fsc_timer = null;
const fsc_$ = id => document.getElementById(id);
function fsc_headers(extra = {}) {
    const t = window.ew && window.ew.API_JWT_TOKEN;
    return t ? { ...extra, 'X-Authorization': 'Bearer ' + t } : extra;
}
const fsc_esc = v => String(v ?? '').replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
/* 6,502,031.89 — a credit balance in parentheses: (4,500,000.00) */
const fsc_money = v => { const n = Number(v || 0); const s = Math.abs(n).toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 }); return n < 0 ? '(' + s + ')' : s; };
const fsc_today = () => { const d = new Date(); return d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0') + '-' + String(d.getDate()).padStart(2, '0'); };

/* the fiscal year sets the as-of date: its last day — or today for the current year / when it has not ended; no year = today */
function fsc_setAsOf() {
    const y = fsc_$('fsc-fy').value, today = fsc_today();
    fsc_$('fsc-asof').value = y && y + '-12-31' < today ? y + '-12-31' : today;
}

/* the account search: the accounts posted to directly (one with sub-ledgers is not offered), by code or title */
(function () {
    const wrap = document.getElementById('fsc-fc'), input = document.getElementById('fsc-acct-text'), hid = document.getElementById('fsc-acct'), list = wrap.querySelector('.fsc-fc-list');
    let hits = [], seq = 0, timer = null;
    const label = a => a.account_code + ' - ' + a.account_title;
    const render = () => { list.innerHTML = hits.length ? hits.map((a, i) => '<div class="fsc-fc-opt' + (a.account_code === hid.value ? ' active' : '') + '" data-i="' + i + '">' + fsc_esc(label(a)) + '</div>').join('') : '<div class="fsc-fc-empty">No matching account</div>'; };
    const load = async () => {
        const mine = ++seq;
        try {
            const q = input.dataset.typing === '1' ? input.value.trim() : '';
            const res = await fetch(FSC_API + '/accounts?search=' + encodeURIComponent(q), { credentials: 'same-origin', headers: fsc_headers() });
            const json = await res.json();
            if (mine !== seq) return;
            hits = json.success ? (json.data || []) : [];
        } catch (e) { if (mine !== seq) return; hits = []; }
        render();
    };
    const sync = () => { input.value = hid.dataset.label || ''; };
    const open = () => { wrap.classList.add('open'); render(); load(); };
    input.addEventListener('focus', () => { input.dataset.typing = '0'; input.select(); open(); });
    input.addEventListener('click', () => { if (!wrap.classList.contains('open')) open(); });
    input.addEventListener('input', () => { input.dataset.typing = '1'; wrap.classList.add('open'); clearTimeout(timer); timer = setTimeout(load, 200); });
    input.addEventListener('keydown', e => { if (e.key === 'Escape') { wrap.classList.remove('open'); sync(); input.blur(); } });
    input.addEventListener('blur', () => { wrap.classList.remove('open'); input.dataset.typing = '0'; sync(); });   // half-typed text goes back to the chosen account
    list.addEventListener('mousedown', e => {
        const o = e.target.closest('.fsc-fc-opt'); if (!o || !hits[Number(o.dataset.i)]) return;
        e.preventDefault();
        const a = hits[Number(o.dataset.i)];
        hid.value = a.account_code; hid.dataset.label = label(a); input.dataset.typing = '0'; wrap.classList.remove('open'); sync();
        fsc_load();
    });
})();

/* the schedule as an HTML table (the same markup is used on the page and in the print window) */
function fsc_tableHtml(d) {
    const rows = [];
    let prevLevels = '';
    d.groups.forEach(g => {
        rows.push(`<tr class="fsc-g1"><td>${fsc_esc(g.name)}</td><td></td><td></td></tr>`);
        prevLevels = '';
        g.offices.forEach(o => {
            const lv = (o.levels || []).join('|');
            if (lv && lv !== prevLevels) (o.levels || []).forEach(l => rows.push(`<tr class="fsc-g2"><td>${fsc_esc(String(l).toUpperCase())}</td><td></td><td></td></tr>`));
            prevLevels = lv;
            const deep = (o.levels || []).length ? ' deep' : '';
            if (o.name) rows.push(`<tr class="fsc-g3${deep}"><td>${fsc_esc(o.name)}</td><td></td><td></td></tr>`);
            o.projects.forEach(p => {
                // the contractor's name, and under it the contract inputted on the project's SWA (when there is one)
                const contract = (p.contractor ? `<div>${fsc_esc(String(p.contractor).toUpperCase())}</div>` : '') + (p.contract ? `<div style="padding-left:14px;">${fsc_esc(p.contract)}</div>` : '');
                rows.push(`<tr class="fsc-p${o.name ? deep || ' ' : ''}"><td>${fsc_esc(p.location || '')}</td><td>${contract}</td><td class="fsc-amt${p.amount < 0 ? ' fsc-neg' : ''}">${fsc_money(p.amount)}</td></tr>`);
            });
        });
        rows.push(`<tr class="fsc-tot"><td></td><td>Total ${fsc_esc(g.name)}</td><td class="fsc-amt">${fsc_money(g.total)}</td></tr>`);
    });
    rows.push(`<tr class="fsc-grand"><td></td><td>GRAND TOTAL</td><td class="fsc-amt">${fsc_money(d.total)}</td></tr>`);      // always: even with a single sector
    return `<table class="fsc-tbl"><colgroup><col style="width:44%;"><col style="width:36%;"><col style="width:20%;"></colgroup>
        <thead><tr><th>PROJECT/LOCATION</th><th>CONTRACT</th><th>AMOUNT</th></tr></thead><tbody>${rows.join('')}</tbody></table>`;
}
function fsc_titleHtml(d) {
    const title = String(d.account.title || '').toUpperCase().replace(/\s+AND\s+/g, ' & ');
    const asOf = new Date(d.as_of + 'T00:00:00').toLocaleDateString('en-US', { month: 'long', day: 'numeric', year: 'numeric' }).toUpperCase();
    return `<div>NATIONAL HOUSING AUTHORITY</div><div>SCHEDULE OF ${fsc_esc(title)}</div><div>${fsc_esc(d.account.code)}</div><div>AS OF ${fsc_esc(asOf)}</div>${d.book ? `<div style="font-weight:400;">BOOK: ${fsc_esc(String(d.book).toUpperCase())}</div>` : ''}`;
}

async function fsc_load() {
    const sheet = fsc_$('fsc-sheet'), acct = fsc_$('fsc-acct').value;
    fsc_data = null;
    fsc_$('fsc-print').disabled = true;
    if (!acct) { sheet.innerHTML = '<div class="fsc-empty">Choose an account to generate its schedule.</div>'; return; }
    window.PagePreloader?.show();
    try {
        const params = new URLSearchParams({ account: acct, as_of: fsc_$('fsc-asof').value || fsc_today() });
        if (fsc_$('fsc-book').value) params.set('book_id', fsc_$('fsc-book').value);
        const res  = await fetch(`${FSC_API}/schedule?${params}`, { credentials: 'same-origin', headers: fsc_headers() });
        const json = await res.json();
        if (!json.success) throw new Error(json.message || 'Failed to load the schedule.');
        const d = json.data;
        if (!d.groups.length) {
            sheet.innerHTML = `<div class="fsc-title">${fsc_titleHtml(d)}</div><div class="fsc-empty">No balance on this account as of that date.</div>`;
            return;
        }
        fsc_data = d;
        sheet.innerHTML = `<div class="fsc-title">${fsc_titleHtml(d)}</div>${fsc_tableHtml(d)}`;
        fsc_$('fsc-print').disabled = false;
    } catch (e) {
        sheet.innerHTML = `<div class="fsc-empty">${fsc_esc(e.message)}</div>`;
    } finally {
        window.PagePreloader?.hide();
    }
}

/* ── Print Preview: the same schedule in a print window ── */
function fsc_print() {
    if (!fsc_data) return;
    const win = window.open('', '_blank', 'width=1000,height=800,menubar=yes,toolbar=no,scrollbars=yes');
    if (!win) { alert('Pop-up blocked. Allow pop-ups for this site and try again.'); return; }
    const d = fsc_data;
    const doc = win.document;
    doc.open();
    doc.write(`<!DOCTYPE html><html><head><meta charset="utf-8"><title>Schedule of ${fsc_esc(d.account.title)} — Print Preview</title>
    <style>
        html, body { margin:0; padding:0; background:#fff; }
        .tb { position:sticky; top:0; z-index:10; background:#0035A9; color:#fff; padding:10px 14px; display:flex; align-items:center; gap:12px; box-shadow:0 2px 4px rgba(0,0,0,.15); font-family:Arial, Helvetica, sans-serif; }
        .tb .hint { flex:1; font-size:.82rem; opacity:.9; }
        .tb button { padding:6px 16px; border:1px solid #fff; background:#fff; color:#0035A9; font-weight:600; border-radius:4px; cursor:pointer; font-size:.85rem; }
        .tb button:hover { background:#FCD20F; border-color:#FCD20F; }
        .tb button.s { background:transparent; color:#fff; }
        @page { size:A4 portrait; margin:12mm; }
        body { font-family:Arial, Helvetica, sans-serif; font-size:10pt; color:#000; }
        .wrap { padding:10mm 12mm; }
        .title { text-align:center; font-weight:700; font-size:11pt; line-height:1.7; margin-bottom:12px; }
        table { width:100%; border-collapse:collapse; font-size:9pt; }
        th { font-weight:700; text-align:center; padding:5px 6px; border:1px solid #000; }
        td { padding:3px 6px; vertical-align:top; border-left:1px solid #000; border-right:1px solid #000; }
        tr:last-child td { border-bottom:1px solid #000; }
        .fsc-amt { text-align:right; white-space:nowrap; vertical-align:bottom; }
        .fsc-g1 td:first-child { font-weight:700; text-transform:uppercase; }
        .fsc-g2 td:first-child { font-weight:700; padding-left:16px; }
        .fsc-g3 td:first-child { padding-left:16px; } .fsc-g3.deep td:first-child { padding-left:28px; }
        .fsc-p td:first-child { padding-left:34px; } .fsc-p.deep td:first-child { padding-left:46px; }
        .fsc-tot td { font-weight:700; border-top:1px solid #000; border-bottom:1px solid #000; } .fsc-tot td:nth-child(2) { text-align:center; }
        .fsc-grand td { font-weight:700; border-top:2px solid #000; border-bottom:2px solid #000; } .fsc-grand td:nth-child(2) { text-align:center; }
        tr { page-break-inside:avoid; }
        @media print { .no-print { display:none !important; } .wrap { padding:0; } }
    </style></head><body>
        <div class="tb no-print"><span class="hint">Preview of the schedule. Click Print to print it or save it as PDF.</span><button type="button" onclick="window.print()">Print</button><button type="button" class="s" onclick="window.close()">Close</button></div>
        <div class="wrap"><div class="title">${fsc_titleHtml(d)}</div>${fsc_tableHtml(d)}</div>
    </body></html>`);
    doc.close();
}

/* ── wiring ── */
(function () {
    const run = async () => {
        fsc_$('fsc-asof').value = fsc_today();                       // as of today unless another year / date is chosen
        fsc_$('fsc-asof').addEventListener('change', fsc_load);
        fsc_$('fsc-fy').addEventListener('change', () => { fsc_setAsOf(); fsc_load(); });
        fsc_$('fsc-book').addEventListener('change', fsc_load);
        fsc_$('fsc-refresh').addEventListener('click', fsc_load);
        fsc_$('fsc-print').addEventListener('click', fsc_print);
        try {
            const res  = await fetch(`${FSC_API}/options`, { credentials: 'same-origin', headers: fsc_headers() });
            const json = await res.json();
            if (json.success) fsc_$('fsc-book').innerHTML = '<option value="">Consolidated</option>' + (json.data.books || []).map(b => `<option value="${fsc_esc(b.value)}">${fsc_esc(b.label)}</option>`).join('');
        } catch (e) { /* Consolidated only */ }
        try {                                                        // the fiscal years, like the General Ledger (GET /fiscal_year/all); the current year is selected when it has one
            const res  = await fetch(`${FSC_BASE}/fiscal_year/all`, { credentials: 'same-origin', headers: fsc_headers() });
            const json = await res.json();
            if (json.success) {
                const sel = fsc_$('fsc-fy');
                sel.innerHTML = '<option value="">All years</option>' + (json.data || []).map(r => `<option value="${fsc_esc(r.fiscal_yr)}">${fsc_esc(r.fiscal_yr)}</option>`).join('');
                const thisYear = String(new Date().getFullYear());
                if ([...sel.options].some(o => o.value === thisYear)) sel.value = thisYear;
                fsc_setAsOf();
            }
        } catch (e) { /* All years only */ }
    };
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', run); else run();
})();
</script>
