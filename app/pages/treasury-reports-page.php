<?php
namespace PHPMaker2024\FIMS;

/**
 * Treasury Reports — ported from _assets/TREASURY/app/pages/disbursementreports.php, trimmed
 * to this project's schema (see app/services/TreasuryReportsService.php's own docblock for
 * exactly what was and wasn't portable — "port what's real, stub what's missing", same
 * convention as CashPositionReportsService). Only 3 of TREASURY's 8 report types are kept
 * here, by request — CkDR, RADAI, and DRFTLA (see TreasuryReportsService's own docblock).
 *
 * The on-screen report IS the official print-formatted template (header/period-covered,
 * the report's real columns, totals, a certification paragraph, and a signatory block) —
 * see the PRINT TEMPLATES section of the inline <script> below (buildXPrint() functions,
 * ported from TREASURY's render*PrintHtml()/_render*Report()/_print*Report()). "Print"
 * just prints the page (@media print below hides everything except the rendered template);
 * no Dompdf/PDF generation. Signatories are a shared, localStorage-only name/title set
 * (same single-modal idea as TREASURY's own signatories modal) — nothing server-side.
 */
$apiBase    = Config('API.FIMS_URL');
$apiBaseUrl = json_encode(rtrim((string) $apiBase, '/') . '/');
?>
<link rel="stylesheet" href="/_shared/css/nha-fims.css?v=<?= @filemtime($_SERVER['DOCUMENT_ROOT'] . '/_shared/css/nha-fims.css') ?>" />
<style>
/* Official report template — formatting copied verbatim from TREASURY's own
   disbursementreports.php print functions (_printCkdrReport()/_printDrftlaReport() share one
   generic style block; _printRadaiReport() uses its own denser, letter-landscape layout —
   see .tr-p-radai below), applied here both on-screen (inside #tr-report-body) and when
   printing, instead of a separate popup window. */
#tr-root .tr-p-area{background:#fff;font-family:Arial,sans-serif;font-size:11px;color:var(--afims-text, #1A1B21);}
/* .tr-p-box is the bordered frame — some reports (RADAI) have content that prints below the
   box, outside this border (e.g. the Verified by/Certified by block), so the frame is its own
   element nested inside .tr-p-area rather than being .tr-p-area's own border. */
#tr-root .tr-p-box{padding:16px 0;border:1px solid var(--afims-text, #1A1B21);}
#tr-root .tr-p-area table{border-collapse:collapse;width:100%;}
#tr-root .tr-p-area th,#tr-root .tr-p-area td{border:1px solid var(--afims-text-disabled, #A9AAB8);padding:3px 5px;vertical-align:top;}
/* Free-standing text blocks keep the 20px side margin; plain data tables (no class) span full
   width with no margin, so their borders connect directly to the outer .tr-p-area frame. */
#tr-root .tr-p-title{text-align:center;font-weight:700;text-transform:uppercase;font-size:13px;margin:0 0 2px;padding:0 20px;}
#tr-root .tr-p-sub{text-align:center;font-weight:700;font-size:11px;margin:0 0 2px;padding:0 20px;}
#tr-root .tr-p-period{text-align:center;font-size:10px;margin:0 0 12px;padding:0 20px;}
#tr-root .tr-p-area table.tr-p-meta{width:calc(100% - 40px);table-layout:fixed;border:none;margin:0 20px 16px;}
#tr-root .tr-p-meta td{border:none;padding:1px 4px;font-size:10px;}
#tr-root .tr-p-amt{text-align:right;white-space:nowrap;font-variant-numeric:tabular-nums;}
#tr-root .tr-p-sect td{font-style:italic;font-weight:700;background:#f2f2f2;}
#tr-root .tr-p-total td{font-weight:700;}
#tr-root .tr-p-grand td{font-weight:700;border-top:2px double #000;}
#tr-root .tr-p-cert{margin:16px 20px;}
#tr-root .tr-p-cert-title{text-align:center;font-weight:700;letter-spacing:4px;margin-bottom:8px;}
#tr-root .tr-p-area table.tr-p-sigs{width:calc(100% - 40px);margin:28px 20px 0;border:none;}
#tr-root .tr-p-sigs td{border:none;text-align:center;padding:0 10px;font-size:10px;vertical-align:bottom;}
#tr-root .tr-p-sig-name{font-weight:700;border-bottom:1px solid #000;padding-bottom:2px;min-height:14px;display:inline-block;min-width:85%;}
#tr-root .tr-p-sig-role{font-size:9px;margin-top:2px;display:block;}
#tr-root .tr-p-legend{font-size:9px;margin-top:6px;}
#tr-root .tr-p-legend span{display:inline-block;margin-right:14px;}
#tr-root .tr-p-legend i{display:inline-block;width:10px;height:10px;margin-right:4px;vertical-align:middle;border:1px solid #333;}

/* RADAI — TREASURY's _printRadaiReport() own, denser style block (verbatim sizes/selectors;
   .tr-p-radai wraps the output so these override the generic rules above for this report only). */
#tr-root .tr-p-radai{font-family:Arial,Helvetica,sans-serif;font-size:9px;}
#tr-root .tr-p-radai .tr-p-title{font-size:11px;letter-spacing:.3px;margin-bottom:2px;}
#tr-root .tr-p-radai .tr-p-sub{font-size:9.5px;margin-bottom:8px;}
#tr-root .tr-p-radai .tr-p-meta td{font-size:9px;}
#tr-root .tr-p-radai th{text-align:center;font-weight:700;font-size:7.5px;text-transform:uppercase;padding:2px 3px;border:1px solid var(--afims-text, #1A1B21);vertical-align:middle;}
#tr-root .tr-p-radai td{padding:1px 3px;font-size:8.5px;vertical-align:middle;}
#tr-root .tr-p-radai .tr-p-amt{text-align:right;white-space:nowrap;}

/* CkDR — underlined title + "fill in the blank" underlines on the meta block's values */
#tr-root .tr-p-ckdr .tr-p-title{text-decoration:underline;}
#tr-root .tr-p-ckdr .tr-p-field{display:inline-block;border-bottom:1px solid #000;min-width:180px;padding:0 2px;}
#tr-root .tr-p-ckdr .tr-p-field.tr-p-field-wide{min-width:420px;}
#tr-root .tr-p-ul{display:inline-block;border-bottom:1px solid #000;min-width:60px;padding:0 2px;}
#tr-root .tr-p-ul.tr-p-ul-wide{min-width:160px;}
#tr-root .tr-p-sig-label{display:block;text-align:left;font-size:10px;margin-bottom:2px;}
#tr-root .tr-p-sig-note{display:block;font-size:8.5px;font-style:italic;margin-top:1px;}

@media print {
    body * { visibility: hidden; }
    #tr-root .tr-p-area, #tr-root .tr-p-area * { visibility: visible; }
    #tr-root .tr-p-area { position: absolute; top: 0; left: 0; width: 100%; }
    @page { size: Letter landscape; margin: 10mm; }
}
</style>

<div id="tr-root" class="nha-root">

    <div class="nha-hdr">
        <div class="nha-hdr-l">
            <div class="nha-hdr-ico">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" width="24" height="24">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M9 17v-6h6v6m-9 4h12a2 2 0 002-2V7a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z" />
                </svg>
            </div>
            <div class="nha-hdr-text">
                <h1 class="nha-hdr-title">Treasury Reports</h1>
            </div>
        </div>
        <div class="nha-hdr-r">
            <button class="nha-btn-hdr" id="tr-btn-signatories" title="Set the names/titles printed on each report's signature lines">
                <svg fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" width="14" height="14">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M17 3a2.828 2.828 0 114 4L7.5 20.5 2 22l1.5-5.5L17 3z" />
                </svg>
                Signatories
            </button>
            <button class="nha-btn-hdr" id="tr-btn-refresh" title="Re-run the current report">
                <svg fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" width="14" height="14">
                    <path stroke-linecap="round" stroke-linejoin="round"
                        d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15" />
                </svg>
                Refresh
            </button>
        </div>
    </div>

    <!-- Report Type cards — click one to select it as the current report -->
    <div class="fims-stat-grid" id="tr-type-cards" style="grid-template-columns:repeat(3,1fr)"></div>

    <!-- Filter bar -->
    <div class="nha-filters no-print">
        <div class="nha-filter-row" id="tr-period-tabs">
            <div class="nha-filter-group">
                <label class="nha-filter-label">Period</label>
                <select id="tr-f-period" class="nha-filter-select">
                    <option value="daily">Daily</option>
                    <option value="weekly">Weekly</option>
                    <option value="monthly">Monthly</option>
                    <option value="quarterly">Quarterly</option>
                    <option value="yearly">Yearly</option>
                    <option value="custom">Custom Range</option>
                </select>
            </div>
            <div class="nha-filter-group" id="tr-f-year-group" style="display:none">
                <label class="nha-filter-label">Year</label>
                <input type="number" id="tr-f-year" class="nha-filter-input" style="width:90px">
            </div>
            <div class="nha-filter-group" id="tr-f-month-group" style="display:none">
                <label class="nha-filter-label">Month</label>
                <select id="tr-f-month" class="nha-filter-select">
                    <?php for ($m = 1; $m <= 12; $m++): ?>
                        <option value="<?= $m ?>"><?= date('F', mktime(0, 0, 0, $m, 1)) ?></option>
                    <?php endfor; ?>
                </select>
            </div>
            <div class="nha-filter-group" id="tr-f-quarter-group" style="display:none">
                <label class="nha-filter-label">Quarter</label>
                <select id="tr-f-quarter" class="nha-filter-select">
                    <option value="1">Q1 (Jan–Mar)</option><option value="2">Q2 (Apr–Jun)</option>
                    <option value="3">Q3 (Jul–Sep)</option><option value="4">Q4 (Oct–Dec)</option>
                </select>
            </div>
            <div class="nha-filter-group nha-filter-group-fixed" id="tr-f-from-group" style="display:none">
                <label class="nha-filter-label">Date From</label>
                <input type="date" id="tr-f-from" class="nha-filter-input">
            </div>
            <div class="nha-filter-group nha-filter-group-fixed" id="tr-f-to-group" style="display:none">
                <label class="nha-filter-label">Date To</label>
                <input type="date" id="tr-f-to" class="nha-filter-input">
            </div>
            <div class="nha-filter-group">
                <label class="nha-filter-label">Bank Account</label>
                <select id="tr-f-bank" class="nha-filter-select"><option value="">All Accounts</option></select>
            </div>
            <div class="nha-filter-group" id="tr-f-series-group" style="display:none">
                <label class="nha-filter-label">Series</label>
                <select id="tr-f-series" class="nha-filter-select"><option value="">All Series</option></select>
            </div>
            <div class="nha-filter-group" id="tr-f-checkno-group" style="display:none">
                <label class="nha-filter-label">Check / DV No.</label>
                <input type="text" id="tr-f-checkno" class="nha-filter-input" placeholder="Check # or DV #">
            </div>
            <div class="nha-filter-group" id="tr-f-fund-group" style="display:none">
                <label class="nha-filter-label">Fund Source</label>
                <input type="text" id="tr-f-fund" class="nha-filter-input" placeholder="e.g. GAA, Corporate…">
            </div>
            <div class="nha-filter-group" id="tr-f-ckdrno-group" style="display:none">
                <label class="nha-filter-label">CKDR No.</label>
                <input type="text" id="tr-f-ckdrno" class="nha-filter-input" placeholder="e.g. 25-09-01">
            </div>
            <div class="nha-filter-group nha-filter-group-actions">
                <button type="button" class="nha-btn nha-btn-primary" id="tr-btn-generate">Generate</button>
            </div>
        </div>
    </div>

    <!-- Report preview -->
    <div class="nha-table-wrap" id="tr-preview-wrap">
        <div class="nha-pag-wrap" style="border-top:none;border-bottom:1px solid var(--bdr)">
            <span id="tr-summary-strip" style="font-size:13px;font-weight:600"></span>
            <div style="display:flex;gap:8px">
                <button type="button" class="nha-btn nha-btn-outline nha-btn-sm" id="tr-btn-print">Print</button>
                <button type="button" class="nha-btn nha-btn-outline nha-btn-sm" id="tr-btn-csv">Export CSV</button>
            </div>
        </div>
        <div id="tr-report-body" style="padding:16px">
            <div class="nha-empty">Pick a report type above and click Generate.</div>
        </div>
    </div>

    <!-- Signatories — one shared set of name/title pairs, reused across every report's print
         template (same single-signatories-modal approach TREASURY's disbursementreports.php
         used, saved to localStorage instead of a backend table — nothing here is server data). -->
    <div class="nha-overlay" id="tr-modal-sig" role="dialog" aria-modal="true">
        <div class="nha-modal u-modal-md">
            <div class="nha-modal-hdr">
                <div><div class="nha-modal-title">Report Signatories</div></div>
                <button type="button" class="nha-modal-close" data-tr-close="tr-modal-sig">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" width="16" height="16"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
                </button>
            </div>
            <div class="nha-modal-body">
                <div class="u-text-xs" style="margin-bottom:10px;color:var(--muted)">
                    Saved on this device only. Each report's printed form pulls whichever of these names/titles it needs —
                    leave any of them blank to print a blank signature line.
                </div>
                <div id="tr-sig-fields" class="fims-form-grid fims-form-grid-2"></div>
            </div>
            <div class="nha-modal-foot">
                <button type="button" class="nha-btn nha-btn-ghost" data-tr-close="tr-modal-sig">Close</button>
                <button type="button" class="nha-btn nha-btn-primary" id="tr-sig-save">Save</button>
            </div>
        </div>
    </div>

</div><!-- /#tr-root -->

<script>
window.TRConfig = { apiBaseUrl: <?= $apiBaseUrl ?> };
</script>

<script>
'use strict';
(function () {
    const API = (window.TRConfig?.apiBaseUrl || '/api/') + 'treasury-reports';

    const REPORT_TYPES = [
        { id: 'ckdr',   srs: '3.1.1.3.1.3', label: 'Check Disbursement Record (CkDR)', icon: 'fa-receipt', color: 'amber', extra: ['checkno', 'series', 'ckdrno'], summary: ['total_count', 'total_amount'] },
        { id: 'radai',  srs: '3.1.1.3.1.4', label: 'Report of Advice to Debit Account (RADAI)', icon: 'fa-building-columns', color: 'violet', extra: ['fund'], summary: ['total_count', 'total_amount'] },
        { id: 'drftla', srs: '3.1.1.3.1.7', label: 'Disbursement Record thru FTLA (DRFTLA)', icon: 'fa-file-contract', color: 'primary', extra: ['fund'], summary: ['total_count', 'total_amount'] },
    ];
    const SUMMARY_LABEL = { total_count: 'Transactions', total_amount: 'Total Amount' };
    const MONEY_KEYS = new Set(['total_amount']);

    const COLUMNS = {
        ckdr: [
            ['entry_date', 'Date'], ['check_number', 'Number'], ['release_date', 'Date Released'],
            ['dv_number', 'DV Number'], ['payee_name', 'Name of Payee'], ['nature_of_payment', 'Nature of Payment'],
            ['amount', 'Amount', true], ['status', 'Status'], ['entry_type', 'Entry Type'],
        ],
        radai: [
            ['transfer_date', 'Date'], ['ftla_number', 'FTLA No.'], ['from_account', 'From Account'],
            ['from_account_no', 'From Account No.'], ['from_bank', 'From Bank'], ['to_account', 'To Account'],
            ['fund_source_name', 'Fund Source'], ['amount', 'Amount', true], ['purpose', 'Purpose'], ['dv_numbers', 'DV No.s'],
        ],
        drftla: [
            ['transfer_date', 'Date'], ['ftla_number', 'FTLA No.'], ['from_account', 'From Account'],
            ['from_account_no', 'From Account No.'], ['from_bank', 'From Bank'], ['to_account', 'To Account'],
            ['fund_source_name', 'Fund Source'], ['amount', 'Amount', true], ['purpose', 'Purpose'],
            ['dv_numbers', 'DV No.s'], ['validated_date', 'Validated Date'],
        ],
    };

    function $(id) { return document.getElementById(id); }
    function esc(s) { return String(s ?? '').replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;'); }
    function money(v) { return 'PHP ' + parseFloat(v || 0).toLocaleString('en-PH', { minimumFractionDigits: 2 }); }
    function fmtDate(v) { return v ? new Date(v).toLocaleDateString('en-PH', { year: 'numeric', month: 'short', day: 'numeric' }) : '—'; }

    const tr = { current: 'ckdr', lastData: null, lastColumns: null, lastRows: null };

    async function api(endpoint) {
        const token = window.ew?.API_JWT_TOKEN || '';
        const res = await fetch(`${API}/${endpoint}`, { headers: { 'X-Authorization': `Bearer ${token}`, Accept: 'application/json' } });
        const json = await res.json().catch(() => ({}));
        if (!res.ok || json.success === false) throw new Error(json.message || `HTTP ${res.status}`);
        return json;
    }

    // ── Report type cards ──
    function renderTypeCards() {
        $('tr-type-cards').innerHTML = REPORT_TYPES.map(t => `
            <div class="fims-stat-card fims-card-${t.color}" data-report="${t.id}" style="cursor:pointer">
                <div class="fims-stat-top">
                    <span class="fims-stat-label">${esc(t.label)}</span>
                    <span class="fims-stat-icon"><i class="fas ${t.icon}"></i></span>
                </div>
                <div class="fims-stat-sub">SRS ${t.srs}</div>
            </div>`).join('');
        document.querySelectorAll('#tr-type-cards .fims-stat-card').forEach(card =>
            card.addEventListener('click', () => selectReportType(card.dataset.report)));
        highlightSelectedCard();
    }
    function highlightSelectedCard() {
        document.querySelectorAll('#tr-type-cards .fims-stat-card').forEach(card =>
            card.style.boxShadow = card.dataset.report === tr.current ? '0 0 0 2px var(--afims-primary, #0035A9)' : '');
    }

    // ── Period tabs → show/hide year/month/quarter/from-to ──
    function onPeriodChange() {
        const period = $('tr-f-period').value;
        $('tr-f-year-group').style.display = ['monthly', 'quarterly', 'yearly'].includes(period) ? '' : 'none';
        $('tr-f-month-group').style.display = period === 'monthly' ? '' : 'none';
        $('tr-f-quarter-group').style.display = period === 'quarterly' ? '' : 'none';
        $('tr-f-from-group').style.display = period === 'custom' ? '' : 'none';
        $('tr-f-to-group').style.display = period === 'custom' ? '' : 'none';
    }
    $('tr-f-period').addEventListener('change', onPeriodChange);
    $('tr-f-year').value = new Date().getFullYear();
    $('tr-f-from').value = new Date().toISOString().slice(0, 10);
    $('tr-f-to').value = new Date().toISOString().slice(0, 10);
    onPeriodChange();

    // ── Extra filters shown per report type ──
    const EXTRA_GROUP = { series: 'tr-f-series-group', checkno: 'tr-f-checkno-group', fund: 'tr-f-fund-group', ckdrno: 'tr-f-ckdrno-group' };
    function selectReportType(id) {
        tr.current = id;
        highlightSelectedCard();
        const def = REPORT_TYPES.find(t => t.id === id);
        Object.values(EXTRA_GROUP).forEach(gid => { $(gid).style.display = 'none'; });
        (def?.extra || []).forEach(key => { if (EXTRA_GROUP[key]) $(EXTRA_GROUP[key]).style.display = ''; });
        $('tr-report-body').innerHTML = '<div class="nha-empty">Click Generate to run this report.</div>';
        $('tr-summary-strip').textContent = '';
    }

    // ── Lookups ──
    async function loadLookups() {
        try {
            const res = await api('lookups');
            const d = res.data || {};
            window.TR_BANKS = d.banks || [];
            const bankSel = $('tr-f-bank');
            bankSel.innerHTML = '<option value="">All Accounts</option>' + (d.banks || []).map(b =>
                `<option value="${b.bank_account_id}">${esc(b.bank_name)} — ${esc(b.account_name)}</option>`).join('');
            const seriesSel = $('tr-f-series');
            const seriesSet = [...new Set((d.series || []).map(s => s.check_series).filter(Boolean))];
            seriesSel.innerHTML = '<option value="">All Series</option>' + seriesSet.map(s => `<option value="${esc(s)}">${esc(s)}</option>`).join('');
        } catch (e) { /* non-critical — filters just show no options */ }
    }

    // ── Generate ──
    function buildParams() {
        const p = new URLSearchParams({ report: tr.current, period: $('tr-f-period').value, bank: $('tr-f-bank').value || '' });
        if ($('tr-f-year-group').style.display !== 'none') p.set('year', $('tr-f-year').value);
        if ($('tr-f-month-group').style.display !== 'none') p.set('month', $('tr-f-month').value);
        if ($('tr-f-quarter-group').style.display !== 'none') p.set('quarter', $('tr-f-quarter').value);
        if ($('tr-f-from-group').style.display !== 'none') { p.set('from', $('tr-f-from').value); p.set('to', $('tr-f-to').value); }
        if ($('tr-f-series-group').style.display !== 'none') p.set('series', $('tr-f-series').value || '');
        if ($('tr-f-checkno-group').style.display !== 'none') p.set('check_no', $('tr-f-checkno').value || '');
        if ($('tr-f-fund-group').style.display !== 'none') p.set('fund', $('tr-f-fund').value || '');

        return p;
    }

    async function generate() {
        const body = $('tr-report-body');
        body.innerHTML = '<div class="nha-empty">Generating…</div>';
        $('tr-summary-strip').textContent = '';
        try {
            const res = await api(`generate?${buildParams()}`);
            tr.lastData = res.data;
            renderReport(res.data);
        } catch (e) {
            body.innerHTML = `<div class="nha-empty" style="color:var(--red)">Failed to generate: ${esc(e.message)}</div>`;
        }
    }
    $('tr-btn-generate').addEventListener('click', generate);
    $('tr-btn-refresh').addEventListener('click', generate);

    function renderSummaryStrip(def, summary) {
        if (!summary) { $('tr-summary-strip').textContent = ''; return; }
        $('tr-summary-strip').innerHTML = (def.summary || []).map(k => {
            const label = SUMMARY_LABEL[k] || k;
            const val = MONEY_KEYS.has(k) ? money(summary[k]) : (summary[k] ?? 0).toLocaleString();

            return `<span style="margin-right:18px">${label}: <strong>${val}</strong></span>`;
        }).join('');
    }

    // The on-screen report IS the official print-formatted template (see "PRINT TEMPLATES"
    // further below for the per-format buildXPrint() functions this dispatches to) — there is
    // no separate plain-table view. tr.lastColumns/lastRows (for CSV export) are kept in sync
    // from the COLUMNS map, which covers all 3 report types here.
    function buildReportBody(data, meta, sig) {
        switch (data.report_format) {
            case 'ckdr': return buildCkdrPrint(data, meta, sig);
            case 'radai': return buildRadaiPrint(data, meta, sig);
            case 'drftla': return buildDrftlaPrint(data, meta, sig);
            default: return '<div class="nha-empty">No template for this report yet.</div>';
        }
    }

    function renderReport(data) {
        const def = REPORT_TYPES.find(t => t.id === tr.current);
        renderSummaryStrip(def, data.summary);
        tr.lastColumns = COLUMNS[data.report_format] || null;
        tr.lastRows = COLUMNS[data.report_format] ? (data.rows || []) : null;
        const body = buildReportBody(data, printMeta(), loadSignatories());
        $('tr-report-body').innerHTML = `<div class="tr-p-area">${body}</div>`;
    }

    // ── CSV export ──
    function exportCsv() {
        if (!tr.lastColumns || !tr.lastRows) {
            alert('Generate a report first.');
            return;
        }
        const header = tr.lastColumns.map(c => `"${c[1].replace(/"/g, '""')}"`).join(',');
        const lines = tr.lastRows.map(r => tr.lastColumns.map(c => {
            let v = r[c[0]];
            if (Array.isArray(v)) v = v.join('; ');

            return `"${String(v ?? '').replace(/"/g, '""')}"`;
        }).join(','));
        const blob = new Blob([[header, ...lines].join('\n')], { type: 'text/csv;charset=utf-8;' });
        const url = URL.createObjectURL(blob);
        const a = document.createElement('a');
        a.href = url; a.download = `${tr.current}-report.csv`; a.click();
        setTimeout(() => URL.revokeObjectURL(url), 5000);
    }
    $('tr-btn-csv').addEventListener('click', exportCsv);

    // ══════════════════════════════════════════════════════
    // SIGNATORIES — one shared set of name/title pairs reused across every report's print
    // template (same single-signatories-modal idea as TREASURY's disbursementreports.php),
    // saved to localStorage — nothing server-side, same as TREASURY's own localStorage use.
    // ══════════════════════════════════════════════════════
    const SIG_STORAGE_KEY = 'fims_tr_signatories';
    const SIGNATORY_FIELDS = [
        ['prepared_cashier', 'Prepared by — Cashier / Disbursing Officer'],
        ['prepared_cashier_role', 'Prepared by — Cashier’s Designation'],
        ['prepared_ftla', 'Prepared by — FTLA (CkDR only)'],
        ['prepared_ftla_role', 'Prepared by — FTLA Designation'],
        ['reviewed_by', 'Verified by (RADAI only)'],
        ['reviewed_by_role', 'Verified by — Designation'],
        ['certified_correct', 'Certified Correct by / Certified by'],
        ['certified_correct_role', 'Certified Correct by — Designation'],
        ['noted_by', 'Noted by'],
        ['noted_by_role', 'Noted by — Designation'],
    ];
    function loadSignatories() {
        try { return JSON.parse(localStorage.getItem(SIG_STORAGE_KEY) || '{}'); } catch { return {}; }
    }
    function saveSignatories(obj) { localStorage.setItem(SIG_STORAGE_KEY, JSON.stringify(obj)); }
    function renderSigFields() {
        const sig = loadSignatories();
        $('tr-sig-fields').innerHTML = SIGNATORY_FIELDS.map(([key, label]) => `
            <div class="nha-fg"><label class="form-label">${esc(label)}</label>
            <input type="text" class="form-control" data-sig-key="${key}" value="${esc(sig[key] || '')}"></div>`).join('');
    }
    function openModal(id) { $(id)?.classList.add('open'); }
    function closeModal(id) { $(id)?.classList.remove('open'); }
    document.querySelectorAll('[data-tr-close]').forEach(btn => btn.addEventListener('click', () => closeModal(btn.dataset.trClose)));
    document.querySelectorAll('#tr-root .nha-overlay').forEach(overlay =>
        overlay.addEventListener('click', e => { if (e.target === overlay) overlay.classList.remove('open'); }));
    $('tr-btn-signatories').addEventListener('click', () => { renderSigFields(); openModal('tr-modal-sig'); });
    $('tr-sig-save').addEventListener('click', () => {
        const sig = {};
        document.querySelectorAll('#tr-sig-fields [data-sig-key]').forEach(el => { sig[el.dataset.sigKey] = el.value.trim(); });
        saveSignatories(sig);
        closeModal('tr-modal-sig');
    });

    // ══════════════════════════════════════════════════════
    // PRINT TEMPLATES — official report layouts, ported from TREASURY's
    // disbursementreports.php (render*PrintHtml()/_render*Report()/_print*Report()). Plain
    // browser print (window.print() in a new tab) — not the Dompdf/PDF pipeline, per scope.
    // ══════════════════════════════════════════════════════
    const ENTITY_NAME = 'National Housing Authority';

    function fmtLongDate(d) {
        d = d ? new Date(d) : new Date();
        return isNaN(d) ? '' : d.toLocaleDateString('en-US', { year: 'numeric', month: 'long', day: 'numeric' });
    }
    function periodCoveredLabel() {
        const period = $('tr-f-period').value;
        const year = $('tr-f-year').value;
        switch (period) {
            case 'monthly': return `For the month of ${($('tr-f-month').selectedOptions[0]?.textContent || '').toUpperCase()} ${year}`;
            case 'quarterly': return `For the ${$('tr-f-quarter').selectedOptions[0]?.textContent || ''} of ${year}`;
            case 'yearly': return `For the year ${year}`;
            case 'weekly': return `For the week ending ${fmtLongDate($('tr-f-to').value || new Date())}`;
            case 'custom': return `For the period ${fmtLongDate($('tr-f-from').value)} to ${fmtLongDate($('tr-f-to').value)}`;
            default: return `For the day of ${fmtLongDate(new Date()).toUpperCase()}`;
        }
    }
    function selectedBankLabel() {
        const sel = $('tr-f-bank');
        return sel.value ? sel.selectedOptions[0].textContent : 'All Accounts';
    }
    function selectedBankMeta() {
        const sel = $('tr-f-bank');
        const b = (window.TR_BANKS || []).find(x => String(x.bank_account_id) === sel.value);
        return b || null;
    }
    function printMeta() {
        return {
            entity: ENTITY_NAME,
            reportDate: fmtLongDate(new Date()),
            periodCovered: periodCoveredLabel(),
            bankLabel: selectedBankLabel(),
            bank: selectedBankMeta(),
            fundLabel: $('tr-f-fund')?.value || '',
            ckdrNo: $('tr-f-ckdrno')?.value || '',
        };
    }

    function sigBlock(name, role) {
        return `<td style="width:25%"><span class="tr-p-sig-name">${esc(name) || '&nbsp;'}</span><span class="tr-p-sig-role">${esc(role) || '&nbsp;'}</span></td>`;
    }
    function certificationBlock(text) {
        return `<div class="tr-p-cert">
            <div class="tr-p-cert-title">C E R T I F I C A T I O N</div>
            <div style="font-style:italic;text-align:center">${text}</div>
        </div>`;
    }
    function headerBlock(title, meta) {
        return `<div class="tr-p-title">${esc(title)}</div>
            <div class="tr-p-sub">${esc(meta.entity)}</div>
            <div class="tr-p-period">${esc(meta.periodCovered)}</div>`;
    }
    function minRows(rows, min) {
        const out = rows.slice();
        while (out.length < min) out.push(null);
        return out;
    }

    // ── CkDR — Check Disbursement Record (includes a running balance column, computed
    // client-side from the service's beginning_balance + each row's released amount) ──
    // Matches the real CkDR form 1:1: 3-row grouped header, a Balance Forwarded opening row,
    // Released/Unreleased amount split with a running Bank Balance column, the Accounting
    // Dept./COA acknowledgment panels, and the Prepared by (2 names) / Noted by signature block.
    function buildCkdrPrint(data, meta, sig) {
        const rows = data.rows || [];
        let running = Number(data.beginning_balance || 0);
        const withRunning = rows.map(r => {
            const released = ['ISSUED', 'ENCASHED', 'OUTSTANDING'].includes(String(r.status).toUpperCase()) ? Number(r.amount) || 0 : 0;
            const unreleased = (Number(r.amount) || 0) - released;
            running += released;
            return { ...r, released, unreleased, running_balance: running };
        });
        const padded = minRows(withRunning, 12);
        const dataCols = 10; // Date, Number, Date Released, DV Number, Payee, Nature, Deposit, Released, Unreleased, Balance
        const f = (v, wide) => `<span class="tr-p-field${wide ? ' tr-p-field-wide' : ''}">${esc(v) || '&nbsp;'}</span>`;

        const body = `
            ${headerBlock('Check Disbursement Record', meta)}
            <table class="tr-p-meta"><tr>
                <td style="width:60%;vertical-align:top">
                    Document Title :&nbsp; ${f('Check Disbursement Record', true)}<br>
                    Date :&nbsp; ${f(meta.reportDate)}<br>
                    Originating Unit :&nbsp; ${f('Cashiering Division, Treasury Dept.', true)}<br>
                    Subject :&nbsp; ${f('Transmittal of various paid Disbursement Vouchers with complete supporting documents', true)}
                    <br><br>
                    Name of Bank:&nbsp; ${f(meta.bank?.bank_name || meta.bankLabel, true)}<br>
                    Account No.:&nbsp; ${f(meta.bank?.account_number)}<br>
                    Address:&nbsp; ${f(meta.bank?.account_name)}
                </td>
                <td style="vertical-align:top">
                    Fund :&nbsp; ${f(meta.fundLabel || meta.bank?.fund_source, true)}<br>
                    CkDR No. :&nbsp; ${f(meta.ckdrNo, true)}
                </td>
            </tr></table>
            <table>
                <thead>
                    <tr>
                        <th colspan="4">Accountable Officer</th>
                        <th>Official Designation</th><th></th><th></th>
                        <th colspan="3">Station</th>
                    </tr>
                    <tr>
                        <th colspan="4">C H E C K</th>
                        <th rowspan="2">Name of Payee</th>
                        <th rowspan="2">Nature of Payment</th>
                        <th rowspan="2">Deposit Made/<br>Debit Memo</th>
                        <th colspan="2">Checks Issued</th>
                        <th rowspan="2">Bank Balance</th>
                    </tr>
                    <tr>
                        <th>Date</th><th>Number</th><th>Date Released</th><th>DV Number</th>
                        <th>Released</th><th>Unreleased</th>
                    </tr>
                </thead>
                <tbody>
                    <tr><td></td><td></td><td></td><td></td><td><em>Balance Forwarded</em></td><td></td><td></td><td></td><td></td>
                        <td class="tr-p-amt">${money(data.beginning_balance)}</td></tr>
                    ${padded.map(r => r ? `<tr>
                        <td>${fmtDate(r.entry_date)}</td><td>${esc(r.check_number)}</td>
                        <td>${r.release_date ? fmtDate(r.release_date) : ''}</td><td>${esc(r.dv_number || '')}</td>
                        <td>${esc(r.payee_name || '')}</td><td>${esc(r.nature_of_payment || '')}</td>
                        <td></td>
                        <td class="tr-p-amt">${r.released ? money(r.released) : ''}</td>
                        <td class="tr-p-amt">${r.unreleased ? money(r.unreleased) : ''}</td>
                        <td class="tr-p-amt">${money(r.running_balance)}</td>
                    </tr>` : `<tr>${Array(dataCols).fill('<td>&nbsp;</td>').join('')}</tr>`).join('')}
                    <tr class="tr-p-total">
                        <td></td><td></td><td></td><td></td><td></td><td></td><td style="text-align:right">Total</td>
                        <td class="tr-p-amt">${money(data.summary?.released)}</td>
                        <td class="tr-p-amt">${(data.summary?.unreleased || 0) ? money(data.summary.unreleased) : '-'}</td>
                        <td class="tr-p-amt">${money(running)}</td>
                    </tr>
                </tbody>
            </table>
            <table style="margin-top:-1px;border-top:none">
                <tr>
                    <td style="width:50%"><strong>FOR ACCOUNTING DEPARTMENT'S USE ONLY:</strong><br>
                        Received paid Disbursement Vouchers with complete supporting documents under the following Check Numbers</td>
                    <td style="width:50%"><strong>FOR COA'S USE ONLY:</strong><br>
                        Received paid Disbursement Vouchers with complete supporting documents under the following Check Numbers</td>
                </tr>
            </table>
            <table style="margin-top:-1px;border-top:none">
                <thead><tr>
                    <th>Check Number</th><th>Amount</th><th>Signature over Printed Name of the Accounting Dept. Representative receiving the documents</th><th>Date Received</th>
                    <th>Check Number</th><th>Amount</th><th>Signature over Printed Name of the COA Representative receiving the documents</th><th>Date Received</th>
                </tr></thead>
                <tbody>
                    ${minRows(rows, 8).map(r => `<tr>
                        <td>${r ? esc(r.check_number) : '&nbsp;'}</td><td class="tr-p-amt">${r ? money(r.amount) : ''}</td><td></td><td></td>
                        <td>${r ? esc(r.check_number) : '&nbsp;'}</td><td class="tr-p-amt">${r ? money(r.amount) : ''}</td><td></td><td></td>
                    </tr>`).join('')}
                </tbody>
            </table>

            ${certificationBlock('I further certify that all the documentary requirements have been subjected to the principle of “complete staff work” and have been evaluated with diligence and found in order in accordance with prescribed policies, guidelines and procedures.')}
            <table class="tr-p-sigs">
                <tr>
                    <td style="width:50%"><span class="tr-p-sig-label">Prepared by:</span></td>
                    <td style="width:50%"></td>
                </tr>
                <tr>
                    <td style="padding-top:18px">
                        <span class="tr-p-sig-name">${esc(sig.prepared_cashier) || '&nbsp;'}</span>
                        <span class="tr-p-sig-role">${esc(sig.prepared_cashier_role) || '&nbsp;'}</span>
                        <span class="tr-p-sig-note">(as to preparation of Check Disbursement Record)</span>
                    </td>
                    <td style="padding-top:18px">
                        <span class="tr-p-sig-name">${esc(sig.certified_correct) || '&nbsp;'}</span>
                        <span class="tr-p-sig-role">${esc(sig.certified_correct_role) || '&nbsp;'}</span>
                    </td>
                </tr>
                <tr>
                    <td></td>
                    <td style="padding-top:14px"><span class="tr-p-sig-label">Noted by:</span></td>
                </tr>
                <tr>
                    <td style="padding-top:18px">
                        <span class="tr-p-sig-name">${esc(sig.prepared_ftla) || '&nbsp;'}</span>
                        <span class="tr-p-sig-role">${esc(sig.prepared_ftla_role) || '&nbsp;'}</span>
                        <span class="tr-p-sig-note">(as to preparation of Checks)</span>
                    </td>
                    <td style="padding-top:18px">
                        <span class="tr-p-sig-name">${esc(sig.noted_by) || '&nbsp;'}</span>
                        <span class="tr-p-sig-role">${esc(sig.noted_by_role) || '&nbsp;'}</span>
                    </td>
                </tr>
            </table>`;
        return `<div class="tr-p-ckdr tr-p-box">${body}</div>`;
    }

    // ── RADAI / DRFTLA share the same official layout ──
    /** Strips periodCoveredLabel()'s "For ..." prefix down to a bare, uppercase "NOVEMBER 2024"-style value. */
    function bareCoveragePeriod() {
        return periodCoveredLabel().replace(/^For (the )?(month of |period |week ending |year |day of )?/i, '').toUpperCase();
    }
    function ul(v, wide) { return `<span class="tr-p-ul${wide ? ' tr-p-ul-wide' : ''}">${esc(v) || '&nbsp;'}</span>`; }

    // Matches the real RADAI form 1:1: ADA-style columns (not an account-to-account ledger —
    // "Payee" here is the receiving account, "Nature of Payment" is the transfer's purpose),
    // the ADA-range certification sentence, and its own 3-signer block (Disbursing Officer/
    // Cashier centered on top, Verified by / Certified by below).
    function buildRadaiPrint(data, meta, sig) {
        const cols = [
            ['transfer_date', 'Date'], ['ftla_number', 'Serial No.'], ['dv_numbers', 'DV/Payroll No.'],
            ['burs_no', 'BURS No.'], ['rc_code', 'Responsibility Center Code'], ['to_account', 'Payee'],
            ['object_code', 'Object/<br>Expenditure Code'], ['purpose', 'Nature of Payment'], ['amount', 'Amount', true],
        ];
        const rows = minRows(data.rows || [], 12);
        const body = `
            <div class="tr-p-title">Report of Advice to Debit Account Issued</div>
            <div class="tr-p-period" style="margin-bottom:10px">Period Covered: ${esc(bareCoveragePeriod())}</div>
            <table class="tr-p-meta"><tr>
                <td>Entity Name: <strong>${ul(meta.entity, true)}</strong><br>
                    Fund: ${ul(meta.fundLabel || meta.bank?.fund_source, true)}<br>
                    Bank Name/Account No. : ${ul([meta.bank?.bank_name, meta.bank?.account_number].filter(Boolean).join(' '), true)}</td>
                <td style="text-align:right;width:200px">Report No. : ${ul(data.report_no)}<br>Sheet No.: ${ul('01')}</td>
            </tr></table>
            <table>
                <thead>
                    <tr>
                        <th colspan="2">ADA</th>
                        ${cols.slice(2).map(c => `<th rowspan="2">${c[1]}</th>`).join('')}
                    </tr>
                    <tr><th>Date</th><th>Serial No.</th></tr>
                </thead>
                <tbody>
                    ${rows.map(r => r ? `<tr>${cols.map(c => `<td${c[2] ? ' class="tr-p-amt"' : ''}>${c[2] ? money(r[c[0]]) : esc((c[0] === 'transfer_date' ? fmtDate(r[c[0]]) : r[c[0]]) ?? '')}</td>`).join('')}</tr>` : `<tr>${cols.map(() => '<td>&nbsp;</td>').join('')}</tr>`).join('')}
                    <tr class="tr-p-total"><td colspan="8" style="text-align:right">TOTAL</td><td class="tr-p-amt">${money(data.summary?.total_amount)}</td></tr>
                </tbody>
            </table>
            <div class="tr-p-cert">
                <div class="tr-p-cert-title">C E R T I F I C A T I O N</div>
                <div style="font-style:italic;text-align:center">
                    I hereby certify on my official oath that the above is a true statement of all ADAs issued by me during
                    the period stated above for which ADA Nos. ${ul(data.first_serial)} to ${ul(data.last_serial)} inclusive,
                    were actually issued by me in the amounts shown thereon.
                </div>
            </div>
            <div style="text-align:center;margin-top:18px">
                <span class="tr-p-sig-name" style="min-width:260px">${esc(sig.prepared_cashier) || '&nbsp;'}</span>
                <span class="tr-p-sig-role">Name and Signature of Disbursing Office/Cashier</span>
            </div>
            <table class="tr-p-sigs"><tr>
                <td>${ul(sig.prepared_cashier_role)}<span class="tr-p-sig-role">Official Designation</span></td>
                <td>${ul(meta.reportDate)}<span class="tr-p-sig-role">Date</span></td>
            </tr></table>`;
        // Verified by / Certified by prints BELOW the bordered box, not inside it (per the real form).
        const footer = `
            <table class="tr-p-sigs" style="margin-top:24px;width:100%;margin-left:0;margin-right:0"><tr>
                <td style="text-align:left">
                    Verified by:<br><br>
                    <span class="tr-p-sig-name">${esc(sig.reviewed_by) || '&nbsp;'}</span>
                    <span class="tr-p-sig-role">${esc(sig.reviewed_by_role) || '&nbsp;'}</span>
                </td>
                <td style="text-align:left">
                    Certified by:<br><br>
                    <span class="tr-p-sig-name">${esc(sig.certified_correct) || '&nbsp;'}</span>
                    <span class="tr-p-sig-role">${esc(sig.certified_correct_role) || '&nbsp;'}</span>
                </td>
            </tr></table>`;
        return `<div class="tr-p-radai tr-p-box">${body}</div>${footer}`;
    }

    // Matches the real DRFTLA form 1:1 — same family as CkDR (FTLA group header instead of
    // CHECK, "Date Transferred" instead of "Date Released", no DV Number column, same running-
    // balance "Balance Forwarded" opening row), entity-name-first header order, and its own
    // 3-column signature row (Prepared by / unlabeled middle signer / Noted by).
    function buildDrftlaPrint(data, meta, sig) {
        const rows = (data.rows || []).map(r => {
            const released = ['VALIDATED', 'COMPLETED'].includes(String(r.status).toUpperCase()) ? Number(r.amount) || 0 : 0;
            const unreleased = (Number(r.amount) || 0) - released;
            return { ...r, released, unreleased };
        });
        let running = Number(data.beginning_balance || 0);
        rows.forEach(r => { running += r.released; r.running_balance = running; });
        const padded = minRows(rows, 12);
        const dataCols = 9; // Date, Number, Date Transferred, Payee, Nature, Deposit, Released, Unreleased, Balance
        const totalReleased = rows.reduce((s, r) => s + r.released, 0);
        const totalUnreleased = rows.reduce((s, r) => s + r.unreleased, 0);

        const body = `
            <div class="tr-p-sub">${esc(meta.entity)}</div>
            <div class="tr-p-title">Disbursement Record thru Fund Transfer Letter Advice (DRFTLA)</div>
            <div class="tr-p-period">${esc(meta.periodCovered)}</div>
            <table class="tr-p-meta"><tr>
                <td style="width:60%;vertical-align:top">
                    Document Title :&nbsp; ${ul('Disbursement Record thru FTLA', true)}<br>
                    Date :&nbsp; ${ul(meta.reportDate)}<br>
                    Originating Unit :&nbsp; ${ul('Cashiering Division, Treasury Dept.', true)}<br>
                    Subject :&nbsp; ${ul('Transmittal of documents re-downloaded funds', true)}
                    <br><br>
                    Name of Bank:&nbsp; ${ul(meta.bank?.bank_name || meta.bankLabel, true)}<br>
                    Account No.:&nbsp; ${ul(meta.bank?.account_number)}<br>
                    Address:&nbsp; ${ul(meta.bank?.account_name)}
                </td>
                <td style="vertical-align:top;width:200px">
                    Fund:&nbsp; <strong>${esc(meta.fundLabel || meta.bank?.fund_source || '')}</strong><br>
                    DRFTLA No.:&nbsp; ${ul(data.report_no)}
                </td>
            </tr></table>
            <table>
                <thead>
                    <tr>
                        <th colspan="3">Accountable Officer</th>
                        <th>Official Designation</th><th></th><th></th>
                        <th colspan="3">Station</th>
                    </tr>
                    <tr>
                        <th colspan="2">F T L A</th>
                        <th rowspan="2">Date<br>Transferred</th>
                        <th rowspan="2">Name of Payee</th>
                        <th rowspan="2">Nature of Payment</th>
                        <th rowspan="2">Deposit Made/<br>Debit Memo</th>
                        <th colspan="2">FTLA</th>
                        <th rowspan="2">Bank Balance</th>
                    </tr>
                    <tr>
                        <th>Date</th><th>Number</th>
                        <th>Released</th><th>Unreleased</th>
                    </tr>
                </thead>
                <tbody>
                    <tr><td></td><td></td><td></td><td><em>Balance Forwarded</em></td><td></td><td></td><td></td><td></td>
                        <td class="tr-p-amt">${money(data.beginning_balance)}</td></tr>
                    ${padded.map(r => r ? `<tr>
                        <td>${fmtDate(r.transfer_date)}</td><td>${esc(r.ftla_number)}</td>
                        <td>${r.validated_date ? fmtDate(r.validated_date) : ''}</td>
                        <td>${esc(r.to_account || '')}</td><td>${esc(r.purpose || '')}</td>
                        <td></td>
                        <td class="tr-p-amt">${r.released ? money(r.released) : ''}</td>
                        <td class="tr-p-amt">${r.unreleased ? money(r.unreleased) : ''}</td>
                        <td class="tr-p-amt">${money(r.running_balance)}</td>
                    </tr>` : `<tr>${Array(dataCols).fill('<td>&nbsp;</td>').join('')}</tr>`).join('')}
                    <tr class="tr-p-total">
                        <td colspan="6" style="text-align:right">Total</td>
                        <td class="tr-p-amt">${money(totalReleased)}</td>
                        <td class="tr-p-amt">${totalUnreleased ? money(totalUnreleased) : '-'}</td>
                        <td class="tr-p-amt">${money(running)}</td>
                    </tr>
                </tbody>
            </table>

            <table style="margin-top:-1px">
                <tr>
                    <td style="width:50%"><strong>FOR ACCOUNTING DEPARTMENT'S USE ONLY:</strong><br>
                        Received paid Fund Transfer Letter of Advice with complete supporting documents under the following FTLA numbers</td>
                    <td style="width:50%"><strong>FOR COA'S USE ONLY:</strong><br>
                        Received paid Fund Transfer Letter of Advice with complete supporting documents under the following FTLA numbers</td>
                </tr>
            </table>
            <table style="margin-top:-1px">
                <thead><tr>
                    <th>FTLA No.</th><th>Amount</th><th>Signature over Printed Name of the Accounting Dept. Representative receiving the documents</th><th>Date Received</th>
                    <th>FTLA No.</th><th>Amount</th><th>Signature over Printed Name of the COA Representative receiving the documents</th><th>Date Received</th>
                </tr></thead>
                <tbody>
                    ${minRows(rows, 8).map(r => `<tr>
                        <td>${r ? esc(r.ftla_number) : '&nbsp;'}</td><td class="tr-p-amt">${r ? money(r.amount) : ''}</td><td></td><td></td>
                        <td>${r ? esc(r.ftla_number) : '&nbsp;'}</td><td class="tr-p-amt">${r ? money(r.amount) : ''}</td><td></td><td></td>
                    </tr>`).join('')}
                </tbody>
            </table>

            ${certificationBlock('I further certify that all the documentary requirements have been subjected to the principle of “complete staff work” and have been evaluated with diligence and found in order in accordance with prescribed policies, guidelines and procedures.')}
            <table class="tr-p-sigs"><tr>
                <td style="width:33%">
                    Prepared by:<br><br>
                    <span class="tr-p-sig-name">${esc(sig.prepared_cashier) || '&nbsp;'}</span>
                    <span class="tr-p-sig-role">${esc(sig.prepared_cashier_role) || '&nbsp;'}</span>
                </td>
                <td style="width:33%">
                    <br><br>
                    <span class="tr-p-sig-name">${esc(sig.certified_correct) || '&nbsp;'}</span>
                    <span class="tr-p-sig-role">${esc(sig.certified_correct_role) || '&nbsp;'}</span>
                </td>
                <td style="width:33%">
                    Noted by:<br><br>
                    <span class="tr-p-sig-name">${esc(sig.noted_by) || '&nbsp;'}</span>
                    <span class="tr-p-sig-role">${esc(sig.noted_by_role) || '&nbsp;'}</span>
                </td>
            </tr></table>`;
        return `<div class="tr-p-ckdr tr-p-box">${body}</div>`;
    }

    // The report is already rendered as the official template inline (renderReport()) — Print
    // just prints the page, with @media print CSS (below) hiding everything except that area.
    $('tr-btn-print').addEventListener('click', () => {
        if (!tr.lastData) { alert('Generate a report first.'); return; }
        window.print();
    });

    document.addEventListener('DOMContentLoaded', () => {
        renderTypeCards();
        selectReportType(tr.current);
        loadLookups();
    });
})();
</script>
