<?php
/**
 * OR/SI Registry — Series Management.
 *
 * Ported from TREASURY's Invoice Inventory module (_assets/TREASURY/app/pages/
 * invoiceinventory.php) — "Series Management" tab only. That reference page's other tabs
 * (Authority Wide, Per Officer, Low Stock Alerts, Delivery Log) are a separate per-officer
 * RAF/delivery-accountability feature, not ported here.
 *
 * A "series" is the BIR-authorized numbering range (Authority to Print) for a book of Official
 * Receipts or Invoices — series_code, its invoice_type (free text, not an enum — e.g.
 * "Official Receipt", "Invoice"), the series_from–series_to range
 * itself, and a low-stock threshold. Not yet linked to fims.official_receipts.or_no (plain
 * varchar there, no series FK) — this page only tracks the authorized ranges themselves.
 *
 * "Auto-split" in the New Series modal lets one big authorized range be registered as several
 * smaller series rows in one save (e.g. a 5,000-number authority split into 50-number series,
 * each -01/-02/... appended to the base code) — a pure Series Management convenience for how
 * the range gets recorded, same as TREASURY's own saveSeries()/save-batch split.
 *
 * API: app/routes/or_si_registry.php → app/services/OrSiRegistryService.php.
 * Markup/CSS classes (fims-stat-grid, fims-table-panel, fims-modal-overlay, etc.) come from
 * _shared/css/nha-fims.css — same convention as check-registry-page.php (also ported from a
 * TREASURY inventory-style page, re-styled to this project's own fims-* classes instead of
 * reusing TREASURY's raw ii-* markup).
 */

namespace PHPMaker2024\FIMS;

$orsiCssVer = @filemtime($_SERVER['DOCUMENT_ROOT'] . '/_shared/css/nha-fims.css');
?>
<link rel="stylesheet" href="/_shared/css/nha-fims.css?v=<?= $orsiCssVer ?>" />

<div class="fims-wrap fims-treasury" id="orsiModule">

    <div class="app-page-header">
        <div class="app-page-header-icon"><i class="fas fa-layer-group"></i></div>
        <div>
            <h1 class="app-page-title">OR/SI Registry</h1>
            <p class="app-page-subtitle">Official Receipt / Invoice series registry — Authority to Print ranges</p>
        </div>
    </div>

    <div class="orsi-tabs" style="display:flex;gap:4px;border-bottom:1px solid var(--fims-border,#E5E7EB);margin-bottom:14px;">
        <button type="button" class="orsi-tab active" data-orsi-tab="series">Series</button>
        <button type="button" class="orsi-tab" data-orsi-tab="issuance">Issuance</button>
    </div>
    <style>
        #orsiModule .orsi-tab { background:none;border:0;border-bottom:2px solid transparent;padding:9px 16px;font-size:13px;font-weight:600;color:var(--fims-text-muted,#6B7280);cursor:pointer;margin-bottom:-1px; }
        #orsiModule .orsi-tab.active { color:var(--fims-primary,#0035A9);border-bottom-color:var(--fims-primary,#0035A9); }
    </style>

    <div id="orsi-pane-series">
    <div class="fims-stat-grid" id="orsiKpiCards" style="grid-template-columns:repeat(4,1fr)">
        <div class="fims-stat-card fims-card-blue">
            <div class="fims-stat-top"><span class="fims-stat-label">Total Series</span></div>
            <div class="fims-stat-value" id="orsiKpiTotal">0</div>
        </div>
        <div class="fims-stat-card fims-card-green">
            <div class="fims-stat-top"><span class="fims-stat-label">Active</span></div>
            <div class="fims-stat-value" id="orsiKpiActive">0</div>
        </div>
        <div class="fims-stat-card fims-card-amber">
            <div class="fims-stat-top"><span class="fims-stat-label">Low Stock</span></div>
            <div class="fims-stat-value" id="orsiKpiLowStock">0</div>
        </div>
        <div class="fims-stat-card fims-card-red">
            <div class="fims-stat-top"><span class="fims-stat-label">Depleted / Cancelled</span></div>
            <div class="fims-stat-value" id="orsiKpiInactive">0</div>
        </div>
    </div>

    <div class="fims-table-panel" style="border-radius:var(--fims-radius-lg) var(--fims-radius-lg) 0 0;border-bottom:none;margin-bottom:0">
        <div class="fims-toolbar">
            <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap">
                <select class="fims-select fims-input-sm" id="orsiFilterType" style="width:170px">
                    <option value="">Invoice Type: All</option>
                    <option value="Official Receipt">Official Receipt</option>
                    <option value="Invoice">Invoice</option>
                </select>
                <input type="number" class="fims-input fims-input-sm" id="orsiFilterYear" placeholder="Year" style="width:100px">
                <select class="fims-select fims-input-sm" id="orsiFilterStatus" style="width:150px">
                    <option value="">Status: All</option>
                    <option value="ACTIVE">Active</option>
                    <option value="DEPLETED">Depleted</option>
                    <option value="CANCELLED">Cancelled</option>
                </select>
                <button type="button" class="fims-btn fims-btn-primary fims-btn-sm" id="orsiFilterBtn"><i class="fas fa-filter mr-1"></i>Filter</button>
                <button type="button" class="fims-btn fims-btn-ghost fims-btn-sm" id="orsiResetBtn">Reset</button>
            </div>
        </div>
    </div>

    <div class="fims-table-panel" style="border-radius:0 0 var(--fims-radius-lg) var(--fims-radius-lg)">
        <div class="fims-panel-header">
            <div class="fims-panel-title">Invoice Series</div>
            <button type="button" class="fims-btn fims-btn-primary fims-btn-sm" id="orsiNewBtn"><i class="fas fa-plus mr-1"></i>New Series</button>
        </div>
        <div class="fims-table-wrap">
            <table class="fims-table" id="orsiTable">
                <thead>
                    <tr>
                        <th>Series Code</th><th>Invoice Type</th><th>Year</th>
                        <th class="text-center">Series From</th><th class="text-center">Series To</th>
                        <th class="text-center">Authority Count</th><th class="text-center">Low Stock Threshold</th>
                        <th class="text-center">Status</th><th class="text-center" style="width:80px">Actions</th>
                    </tr>
                </thead>
                <tbody><tr class="fims-empty"><td colspan="9">Loading…</td></tr></tbody>
            </table>
        </div>
    </div>

    </div><!-- /#orsi-pane-series -->

    <!-- ══════════════════════════════════════════════
         ISSUANCE — tag a range of a series to an Invoice Custodian + Region (splitting happens here)
    ══════════════════════════════════════════════ -->
    <div id="orsi-pane-issuance" style="display:none;">
        <div class="fims-table-panel" style="border-radius:var(--fims-radius-lg) var(--fims-radius-lg) 0 0;border-bottom:none;margin-bottom:0">
            <div class="fims-toolbar">
                <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap">
                    <select class="fims-select fims-input-sm" id="iss-f-series" style="width:200px"><option value="">Series: All</option></select>
                    <select class="fims-select fims-input-sm" id="iss-f-rc" style="width:240px"><option value="">Region: All</option></select>
                    <select class="fims-select fims-input-sm" id="iss-f-status" style="width:130px">
                        <option value="">Status: All</option><option value="ACTIVE">Active</option><option value="CANCELLED">Cancelled</option>
                    </select>
                    <input type="text" class="fims-input fims-input-sm" id="iss-f-search" placeholder="Search series, custodian…" style="width:200px">
                    <button type="button" class="fims-btn fims-btn-ghost fims-btn-sm" id="iss-reset">Reset</button>
                </div>
            </div>
        </div>
        <div class="fims-table-panel" style="border-radius:0 0 var(--fims-radius-lg) var(--fims-radius-lg)">
            <div class="fims-panel-header">
                <div class="fims-panel-title">Invoice Issuance</div>
                <button type="button" class="fims-btn fims-btn-primary fims-btn-sm" id="iss-new"><i class="fas fa-plus mr-1"></i>Issue Invoices</button>
            </div>
            <div class="fims-table-wrap">
                <table class="fims-table" id="issTable">
                    <thead><tr>
                        <th>Series</th><th>Type</th><th class="text-center">From</th><th class="text-center">To</th><th class="text-center">Qty</th>
                        <th>Invoice Custodian</th><th>Region</th><th>Issued</th><th class="text-center">Status</th><th class="text-center" style="width:90px">Actions</th>
                    </tr></thead>
                    <tbody><tr class="fims-empty"><td colspan="10">Loading…</td></tr></tbody>
                </table>
            </div>
        </div>
    </div>

    <div class="fims-modal-overlay" id="m-issue" style="display:none;">
        <div class="fims-modal-dialog u-modal-md">
            <div class="fims-modal-content">
                <div class="fims-modal-header">
                    <div><div class="fims-modal-title">Issue Invoices</div></div>
                    <button class="fims-modal-close" data-close="m-issue">&times;</button>
                </div>
                <div class="fims-modal-body">
                    <div id="issError" class="fims-alert fims-alert-danger" style="display:none;"><div class="fims-alert-body"></div></div>
                    <div class="row g-2">
                        <div class="col-md-12"><label class="fims-label">Series <span class="text-danger">*</span></label>
                            <select class="fims-select" id="iss-series"><option value="">— Select —</option></select>
                            <div class="u-text-xs" id="iss-avail" style="color:var(--fims-text-subtle);margin-top:4px;"></div></div>
                        <div class="col-md-6"><label class="fims-label">Issue From <span class="text-danger">*</span></label><input type="number" class="fims-input" id="iss-from" min="1"></div>
                        <div class="col-md-6"><label class="fims-label">Issue To <span class="text-danger">*</span></label><input type="number" class="fims-input" id="iss-to" min="1"></div>
                        <div class="col-md-12" style="position:relative;"><label class="fims-label">Invoice Custodian <span class="text-danger">*</span></label>
                            <input type="hidden" id="iss-officer">
                            <input type="text" class="fims-input" id="iss-officer-search" autocomplete="off" placeholder="Search accountable officer…">
                            <div id="iss-officer-dd" class="col-dd" style="display:none;position:absolute;left:0;right:0;top:100%;z-index:1000;background:#fff;border:1px solid #E4ECF2;border-radius:8px;max-height:200px;overflow-y:auto;box-shadow:0 4px 12px rgba(0,0,0,.1);"></div></div>
                        <div class="col-md-6"><label class="fims-label">Region <span class="text-danger">*</span></label>
                            <select class="fims-select" id="iss-rc"><option value="">— Select —</option></select></div>
                        <div class="col-md-6"><label class="fims-label">Issued Date</label><input type="date" class="fims-input" id="iss-date"></div>
                        <div class="col-md-12"><label class="fims-label">Remarks</label><input type="text" class="fims-input" id="iss-remarks" maxlength="200"></div>
                        <div class="col-md-12" style="border-top:1px solid var(--fims-border);padding-top:10px;margin-top:6px;">
                            <div class="form-check form-switch mb-2">
                                <input class="form-check-input" type="checkbox" id="iss-split-on">
                                <label class="form-check-label fw-semibold" for="iss-split-on">Split into smaller issuances</label>
                            </div>
                            <div id="iss-split-opts" style="display:none;">
                                <div class="d-flex align-items-center gap-2 mb-1"><label class="mb-0">Split by</label>
                                    <input type="number" id="iss-split-size" class="fims-input fims-input-sm" style="width:90px" value="50" min="1"><span>numbers each</span></div>
                                <div class="u-text-xs" id="iss-split-preview" style="color:var(--fims-text-subtle);"></div>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="fims-modal-footer">
                    <button type="button" class="fims-btn fims-btn-ghost fims-btn-sm" data-close="m-issue">Cancel</button>
                    <button type="button" class="fims-btn fims-btn-primary fims-btn-sm" id="issSaveBtn">Issue</button>
                </div>
            </div>
        </div>
    </div>

    <!-- ══════════════════════════════════════════════
         MODAL: New / Edit Series
    ══════════════════════════════════════════════ -->
    <div class="fims-modal-overlay" id="m-series" style="display:none;">
        <div class="fims-modal-dialog u-modal-md">
            <div class="fims-modal-content">
                <div class="fims-modal-header">
                    <div><div class="fims-modal-title" id="orsiModalTitle">New Invoice Series</div></div>
                    <button class="fims-modal-close" data-close="m-series">&times;</button>
                </div>
                <div class="fims-modal-body">
                    <input type="hidden" id="ser-id">
                    <div id="orsiError" class="fims-alert fims-alert-danger" style="display:none;"><div class="fims-alert-body"></div></div>
                    <div class="row g-2">
                        <div class="col-md-6"><label class="fims-label">Series Code <span class="text-danger">*</span></label>
                            <input type="text" class="fims-input" id="ser-code" placeholder="e.g. NHA-OR-2026-A"></div>
                        <div class="col-md-6"><label class="fims-label">Invoice Type <span class="text-danger">*</span></label>
                            <select class="fims-select" id="ser-type">
                                <option value="">— Select —</option>
                                <option value="Official Receipt">Official Receipt</option>
                                <option value="Invoice">Invoice</option>
                            </select></div>
                        <div class="col-md-6"><label class="fims-label">Year Issued <span class="text-danger">*</span></label>
                            <input type="number" class="fims-input" id="ser-year" min="2000" max="2099"></div>
                        <div class="col-md-6"><label class="fims-label">Low Stock Threshold (series)</label>
                            <input type="number" class="fims-input" id="ser-threshold" value="1200" min="1"></div>
                        <div class="col-md-6"><label class="fims-label">Series From (start no.) <span class="text-danger">*</span></label>
                            <input type="number" class="fims-input" id="ser-from" placeholder="e.g. 1"></div>
                        <div class="col-md-6"><label class="fims-label">Series To (end no.) <span class="text-danger">*</span></label>
                            <input type="number" class="fims-input" id="ser-to" placeholder="e.g. 5000"></div>
                        <div class="col-md-12" id="ser-status-wrap" style="display:none;">
                            <label class="fims-label">Status</label>
                            <select class="fims-select" id="ser-status">
                                <option value="ACTIVE">Active</option>
                                <option value="DEPLETED">Depleted</option>
                                <option value="CANCELLED">Cancelled</option>
                            </select>
                        </div>
                    </div>
                    <div id="ser-range-preview" style="display:none;margin-top:10px;" class="fims-alert fims-alert-success"><div class="fims-alert-body">Authority count: <strong id="ser-range-count">—</strong> series</div></div>

                    <!-- Auto-split (new series only) -->
                    <div id="orsi-split-wrap" class="mt-3" style="display:none;border-top:1px solid var(--fims-border);padding-top:12px;">
                        <div class="form-check mb-2">
                            <input class="form-check-input" type="checkbox" id="orsi-split-enabled">
                            <label class="form-check-label fw-semibold" for="orsi-split-enabled">Auto-split series</label>
                        </div>
                        <div id="orsi-split-options">
                            <div style="display:flex;align-items:center;gap:8px;margin-bottom:8px;">
                                <label class="mb-0">Split by</label>
                                <input type="number" id="orsi-split-size" class="fims-input fims-input-sm" style="width:80px" value="50" min="1">
                                <label class="mb-0">series</label>
                            </div>
                            <div id="orsi-split-preview" class="u-text-xs" style="max-height:120px;overflow-y:auto;color:var(--fims-text-subtle);"></div>
                        </div>
                    </div>
                </div>
                <div class="fims-modal-footer">
                    <button type="button" class="fims-btn fims-btn-ghost fims-btn-sm" data-close="m-series">Cancel</button>
                    <button type="button" class="fims-btn fims-btn-primary fims-btn-sm" id="orsiSaveBtn">Save Series</button>
                </div>
            </div>
        </div>
    </div>

    <div id="orsiToast" style="display:none;position:fixed;bottom:20px;right:20px;z-index:2000;padding:10px 16px;border-radius:8px;color:#fff;font-size:13px;"></div>
</div>

<script>
(function () {
    const API = '/api/or-si-registry';
    const JWT = (typeof ew !== 'undefined' && ew.API_JWT_TOKEN) ? ew.API_JWT_TOKEN : '';

    function authHeaders(extra) {
        return Object.assign({ 'X-Requested-With': 'XMLHttpRequest', 'X-Authorization': 'Bearer ' + JWT }, extra || {});
    }
    function toast(msg, isError) {
        const el = document.getElementById('orsiToast');
        if (!el) return;
        el.textContent = msg;
        el.style.background = isError ? '#dc2626' : '#16a34a';
        el.style.display = 'block';
        setTimeout(() => { el.style.display = 'none'; }, 3500);
    }
    function escapeHtml(str) {
        return String(str ?? '')
            .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;').replace(/'/g, '&#39;');
    }
    function num(n) { return Number(n || 0).toLocaleString(); }
    function openModal(id) { const m = document.getElementById(id); if (m) m.style.display = 'flex'; }
    function closeModal(id) { const m = document.getElementById(id); if (m) m.style.display = 'none'; }
    document.querySelectorAll('#orsiModule [data-close]').forEach(function (btn) {
        btn.addEventListener('click', function () { closeModal(this.dataset.close); });
    });
    document.querySelectorAll('#orsiModule .fims-modal-overlay').forEach(function (overlay) {
        overlay.addEventListener('click', function (e) { if (e.target === overlay) closeModal(overlay.id); });
    });

    // ── List / Filters ──
    let orsiRows = [];
    const ORSI_STATUS_BADGE = { ACTIVE: 'fims-badge-green', DEPLETED: 'fims-badge-gray', CANCELLED: 'fims-badge-red' };

    function buildParams() {
        const params = new URLSearchParams();
        const type = document.getElementById('orsiFilterType').value;
        const year = document.getElementById('orsiFilterYear').value.trim();
        const status = document.getElementById('orsiFilterStatus').value;
        if (type) params.set('invoice_type', type);
        if (year) params.set('year', year);
        if (status) params.set('status', status);
        return params;
    }

    function renderKpis() {
        const total = orsiRows.length;
        const active = orsiRows.filter(r => r.status === 'ACTIVE');
        const lowStock = active.filter(r => r.authority_count <= r.low_stock_threshold).length;
        const inactive = orsiRows.filter(r => r.status !== 'ACTIVE').length;
        document.getElementById('orsiKpiTotal').textContent = num(total);
        document.getElementById('orsiKpiActive').textContent = num(active.length);
        document.getElementById('orsiKpiLowStock').textContent = num(lowStock);
        document.getElementById('orsiKpiInactive').textContent = num(inactive);
    }

    function renderTable() {
        const tbody = document.querySelector('#orsiTable tbody');
        if (!orsiRows.length) { tbody.innerHTML = '<tr class="fims-empty"><td colspan="9">No series found.</td></tr>'; return; }
        tbody.innerHTML = orsiRows.map(function (s) {
            const isLow = s.status === 'ACTIVE' && s.authority_count <= s.low_stock_threshold;
            return '<tr' + (isLow ? ' style="background:#FFFBEB;"' : '') + '>' +
                '<td><strong>' + escapeHtml(s.series_code) + '</strong></td>' +
                '<td>' + escapeHtml(s.invoice_type) + '</td>' +
                '<td>' + escapeHtml(String(s.year_issued)) + '</td>' +
                '<td class="text-center">' + num(s.series_from) + '</td>' +
                '<td class="text-center">' + num(s.series_to) + '</td>' +
                '<td class="text-center"><strong>' + num(s.authority_count) + '</strong>' + (isLow ? ' <i class="fas fa-exclamation-triangle" style="color:#dc2626;" title="Low stock"></i>' : '') + '</td>' +
                '<td class="text-center">' + num(s.low_stock_threshold) + '</td>' +
                '<td class="text-center"><span class="fims-badge ' + (ORSI_STATUS_BADGE[s.status] || 'fims-badge-gray') + '">' + escapeHtml(s.status) + '</span></td>' +
                '<td class="text-center"><button type="button" class="fims-btn fims-btn-ghost fims-btn-sm" data-edit-series="' + s.series_id + '"><i class="fas fa-edit"></i></button></td>' +
                '</tr>';
        }).join('');
        tbody.querySelectorAll('[data-edit-series]').forEach(function (btn) {
            btn.addEventListener('click', function () { openEditSeries(parseInt(this.dataset.editSeries, 10)); });
        });
    }

    function loadSeries() {
        const tbody = document.querySelector('#orsiTable tbody');
        tbody.innerHTML = '<tr class="fims-empty"><td colspan="9">Loading…</td></tr>';
        fetch(API + '/series?' + buildParams().toString(), { headers: authHeaders() })
            .then(r => r.json())
            .then(function (json) {
                orsiRows = (json && json.data) ? json.data : [];
                renderKpis();
                renderTable();
            })
            .catch(() => { tbody.innerHTML = '<tr class="fims-empty"><td colspan="9">Could not reach the server.</td></tr>'; });
    }
    document.getElementById('orsiFilterBtn').addEventListener('click', loadSeries);
    document.getElementById('orsiResetBtn').addEventListener('click', function () {
        document.getElementById('orsiFilterType').value = '';
        document.getElementById('orsiFilterYear').value = '';
        document.getElementById('orsiFilterStatus').value = '';
        loadSeries();
    });

    // ── New / Edit Series modal ──
    function updateRangePreview() {
        const from = parseInt(document.getElementById('ser-from').value, 10) || 0;
        const to = parseInt(document.getElementById('ser-to').value, 10) || 0;
        const box = document.getElementById('ser-range-preview');
        if (from > 0 && to >= from) {
            box.style.display = '';
            document.getElementById('ser-range-count').textContent = num(to - from + 1);
        } else {
            box.style.display = 'none';
        }
    }
    document.getElementById('ser-from').addEventListener('input', updateRangePreview);
    document.getElementById('ser-to').addEventListener('input', updateRangePreview);

    // Splits [from, to] into consecutive chunks of at most `size` — e.g. buildSplitChunks(1, 120, 50)
    // -> [{from:1,to:50},{from:51,to:100},{from:101,to:120}]. Mirrors TREASURY's own chunking.
    function buildSplitChunks(from, to, size) {
        const chunks = [];
        let current = from, idx = 1;
        while (current <= to) {
            const end = Math.min(current + size - 1, to);
            chunks.push({ from: current, to: end, idx: idx });
            current = end + 1;
            idx++;
        }
        return chunks;
    }
    function updateSplitPreview() {
        const from = parseInt(document.getElementById('ser-from').value, 10) || 0;
        const to = parseInt(document.getElementById('ser-to').value, 10) || 0;
        const size = parseInt(document.getElementById('orsi-split-size').value, 10) || 50;
        const code = document.getElementById('ser-code').value.trim();
        const prev = document.getElementById('orsi-split-preview');
        if (!from || !to || from > to) { prev.innerHTML = ''; return; }
        const chunks = buildSplitChunks(from, to, size);
        prev.innerHTML = chunks.map(function (c) {
            const suffix = chunks.length > 1 ? '-' + String(c.idx).padStart(2, '0') : '';
            return '<div>' + escapeHtml(code + suffix) + ': ' + num(c.from) + ' &ndash; ' + num(c.to) + ' (' + num(c.to - c.from + 1) + ' series)</div>';
        }).join('');
    }
    ['ser-from', 'ser-to', 'ser-code', 'orsi-split-size'].forEach(id => document.getElementById(id).addEventListener('input', updateSplitPreview));
    document.getElementById('orsi-split-enabled').addEventListener('change', function () {
        document.getElementById('orsi-split-options').style.display = this.checked ? '' : 'none';
    });

    function clearSeriesForm() {
        ['ser-id', 'ser-code', 'ser-type', 'ser-from', 'ser-to'].forEach(id => { document.getElementById(id).value = ''; });
        document.getElementById('ser-year').value = new Date().getFullYear();
        document.getElementById('ser-threshold').value = '1200';
        document.getElementById('ser-status').value = 'ACTIVE';
        document.getElementById('ser-status-wrap').style.display = 'none';
        document.getElementById('ser-range-preview').style.display = 'none';
        document.getElementById('orsiError').style.display = 'none';
        // Splitting a range into smaller series is done at Issuance, not in the registry — the registry
        // records the authorized range as one series, so the auto-split controls stay hidden and off.
        document.getElementById('orsi-split-wrap').style.display = 'none';
        document.getElementById('orsi-split-enabled').checked = false;
        document.getElementById('orsi-split-preview').innerHTML = '';
    }
    document.getElementById('orsiNewBtn').addEventListener('click', function () {
        clearSeriesForm();
        document.getElementById('orsiModalTitle').textContent = 'New Invoice Series';
        openModal('m-series');
    });

    function openEditSeries(id) {
        const s = orsiRows.find(r => r.series_id === id);
        if (!s) return;
        document.getElementById('ser-id').value = s.series_id;
        document.getElementById('ser-code').value = s.series_code;
        document.getElementById('ser-type').value = s.invoice_type === 'Sales Invoice' ? 'Invoice' : s.invoice_type;
        document.getElementById('ser-year').value = s.year_issued;
        document.getElementById('ser-from').value = s.series_from;
        document.getElementById('ser-to').value = s.series_to;
        document.getElementById('ser-threshold').value = s.low_stock_threshold;
        document.getElementById('ser-status').value = s.status;
        document.getElementById('ser-status-wrap').style.display = '';
        document.getElementById('orsiError').style.display = 'none';
        // Auto-split only makes sense when registering a brand-new range — editing an existing
        // series edits that one row, never splits it into others.
        document.getElementById('orsi-split-wrap').style.display = 'none';
        document.getElementById('orsiModalTitle').textContent = 'Edit Series: ' + s.series_code;
        updateRangePreview();
        openModal('m-series');
    }

    function showError(msg) {
        const el = document.getElementById('orsiError');
        el.querySelector('.fims-alert-body').textContent = msg;
        el.style.display = '';
    }

    document.getElementById('orsiSaveBtn').addEventListener('click', function () {
        const errEl = document.getElementById('orsiError');
        errEl.style.display = 'none';
        const seriesId = document.getElementById('ser-id').value;
        const baseCode = document.getElementById('ser-code').value.trim();
        const invoiceType = document.getElementById('ser-type').value.trim();
        const yearIssued = document.getElementById('ser-year').value;
        const fromVal = document.getElementById('ser-from').value;
        const toVal = document.getElementById('ser-to').value;
        const threshold = document.getElementById('ser-threshold').value;
        const status = document.getElementById('ser-status').value;

        if (!baseCode) { showError('Series Code is required.'); return; }
        if (!invoiceType) { showError('Invoice Type is required.'); return; }
        if (!yearIssued) { showError('Year Issued is required.'); return; }
        const fromN = parseInt(fromVal, 10), toN = parseInt(toVal, 10);
        if (!(fromN >= 0) || !(toN >= fromN)) { showError('Series To must be greater than or equal to Series From.'); return; }

        const btn = this;
        const splitEnabled = document.getElementById('orsi-split-enabled').checked;
        const splitWrapVisible = document.getElementById('orsi-split-wrap').style.display !== 'none';

        function afterSave(res) {
            btn.disabled = false;
            if (!res.success) { showError(res.message || 'Save failed.'); return; }
            closeModal('m-series');
            toast(res.message || 'Series saved.');
            loadSeries();
        }

        btn.disabled = true;
        if (splitEnabled && splitWrapVisible && !seriesId) {
            const size = parseInt(document.getElementById('orsi-split-size').value, 10) || 50;
            const chunks = buildSplitChunks(fromN, toN, size);
            if (chunks.length > 1) {
                const items = chunks.map(function (c) {
                    const suffix = '-' + String(c.idx).padStart(2, '0');
                    return {
                        series_code: baseCode + suffix, invoice_type: invoiceType, year_issued: yearIssued,
                        series_from: String(c.from), series_to: String(c.to), low_stock_threshold: threshold, status: status,
                    };
                });
                fetch(API + '/series/save-batch', { method: 'POST', headers: authHeaders({ 'Content-Type': 'application/json' }), body: JSON.stringify({ items }) })
                    .then(r => r.json()).then(afterSave);
                return;
            }
        }

        const data = {
            series_id: seriesId, series_code: baseCode, invoice_type: invoiceType, year_issued: yearIssued,
            series_from: fromVal, series_to: toVal, low_stock_threshold: threshold, status: status,
        };
        fetch(API + '/series/save', { method: 'POST', headers: authHeaders({ 'Content-Type': 'application/json' }), body: JSON.stringify(data) })
            .then(r => r.json()).then(afterSave);
    });

    // ═════════ Issuance tab ═════════
    document.querySelectorAll('#orsiModule [data-orsi-tab]').forEach(function (b) {
        b.addEventListener('click', function () {
            const t = this.dataset.orsiTab;
            document.querySelectorAll('#orsiModule [data-orsi-tab]').forEach(x => x.classList.toggle('active', x === this));
            document.getElementById('orsi-pane-series').style.display = t === 'series' ? '' : 'none';
            document.getElementById('orsi-pane-issuance').style.display = t === 'issuance' ? '' : 'none';
            if (t === 'issuance') initIssuance();
        });
    });
    let issReady = false, issSeries = [], issRows = [];
    const $i = id => document.getElementById(id);
    function api(path) { return fetch(path, { headers: authHeaders() }).then(r => r.json()); }
    function fmtDate(d) { return d ? String(d).slice(0, 10) : '—'; }

    function initIssuance() {
        if (!issReady) {
            issReady = true;
            api('/api/responsibility-center/all?status=Active').then(function (j) {
                const opts = ((j && j.data) || []).map(r => '<option value="' + escapeHtml(r.rc_id) + '">' + escapeHtml((r.rc_code ? r.rc_code + ' — ' : '') + r.rc_name) + '</option>').join('');
                $i('iss-rc').insertAdjacentHTML('beforeend', opts);
                $i('iss-f-rc').insertAdjacentHTML('beforeend', opts);
            });
            ['iss-f-series', 'iss-f-rc', 'iss-f-status'].forEach(id => $i(id).addEventListener('change', loadIssuances));
            let t; $i('iss-f-search').addEventListener('input', function () { clearTimeout(t); t = setTimeout(loadIssuances, 300); });
            $i('iss-reset').addEventListener('click', function () { ['iss-f-series', 'iss-f-rc', 'iss-f-status', 'iss-f-search'].forEach(id => { $i(id).value = ''; }); loadIssuances(); });
        }
        loadAvailability().then(loadIssuances);
    }
    function loadAvailability() {
        return api(API + '/series-availability').then(function (j) {
            issSeries = (j && j.data) || [];
            const label = s => s.series_code + ' (' + s.invoice_type + ' ' + s.year_issued + ')';
            const keepF = $i('iss-f-series').value;
            $i('iss-f-series').innerHTML = '<option value="">Series: All</option>' + issSeries.map(s => '<option value="' + s.series_id + '">' + escapeHtml(label(s)) + '</option>').join('');
            $i('iss-f-series').value = keepF;
            $i('iss-series').innerHTML = '<option value="">— Select —</option>' + issSeries.map(s => '<option value="' + s.series_id + '">' + escapeHtml(label(s)) + '</option>').join('');
        });
    }
    function loadIssuances() {
        const p = new URLSearchParams();
        [['series_id', 'iss-f-series'], ['rc_id', 'iss-f-rc'], ['status', 'iss-f-status'], ['search', 'iss-f-search']].forEach(function (x) { const v = $i(x[1]).value.trim(); if (v) p.set(x[0], v); });
        const tb = document.querySelector('#issTable tbody');
        tb.innerHTML = '<tr class="fims-empty"><td colspan="10">Loading…</td></tr>';
        api(API + '/issuances?' + p).then(function (j) {
            issRows = (j && j.data) || [];
            if (!issRows.length) { tb.innerHTML = '<tr class="fims-empty"><td colspan="10">No issuances yet.</td></tr>'; return; }
            tb.innerHTML = issRows.map(function (r) {
                const cancelled = r.status === 'CANCELLED';
                return '<tr' + (cancelled ? ' style="opacity:.55;"' : '') + '>' +
                    '<td><strong>' + escapeHtml(r.series_code) + '</strong></td><td>' + escapeHtml(r.invoice_type) + '</td>' +
                    '<td class="text-center">' + r.issue_from + '</td><td class="text-center">' + r.issue_to + '</td><td class="text-center">' + num(r.quantity) + '</td>' +
                    '<td>' + escapeHtml(r.custodian_name || '—') + '</td><td>' + escapeHtml((r.rc_code ? r.rc_code + ' — ' : '') + (r.rc_name || '')) + '</td>' +
                    '<td>' + escapeHtml(fmtDate(r.issued_date)) + '</td>' +
                    '<td class="text-center"><span class="fims-badge ' + (cancelled ? 'fims-badge-red' : 'fims-badge-green') + '">' + (cancelled ? 'Cancelled' : 'Active') + '</span></td>' +
                    '<td class="text-center">' + (cancelled ? '' : '<button type="button" class="fims-btn fims-btn-ghost fims-btn-sm" data-iss-cancel="' + r.issuance_id + '">Cancel</button>') + '</td></tr>';
            }).join('');
        });
    }
    document.querySelector('#issTable').addEventListener('click', function (e) {
        const b = e.target.closest('[data-iss-cancel]');
        if (!b || !confirm('Cancel this issuance? Its numbers become available again.')) return;
        fetch(API + '/issuances/' + b.dataset.issCancel + '/cancel', { method: 'POST', headers: authHeaders() }).then(r => r.json()).then(function (res) {
            toast(res.message || (res.success ? 'Cancelled.' : 'Could not cancel.'), !res.success);
            if (res.success) { loadAvailability().then(loadIssuances); }
        });
    });

    // new issuance
    function updateIssAvail() {
        const s = issSeries.find(x => String(x.series_id) === $i('iss-series').value);
        $i('iss-avail').textContent = s ? 'Series ' + s.series_from + '–' + s.series_to + ' · ' + num(s.issued_count) + ' issued · ' + num(s.available_count) + ' available' + (s.next_free ? ' · next free: ' + s.next_free : '') : '';
        if (s && s.next_free && !$i('iss-from').value) { $i('iss-from').value = s.next_free; }
        updateIssSplit();
    }
    function updateIssSplit() {
        const from = parseInt($i('iss-from').value, 10), to = parseInt($i('iss-to').value, 10), size = parseInt($i('iss-split-size').value, 10) || 0;
        const el = $i('iss-split-preview');
        if (!$i('iss-split-on').checked || !from || !to || to < from || size < 1) { el.textContent = ''; return; }
        const n = Math.ceil((to - from + 1) / size);
        el.textContent = n + ' issuance' + (n === 1 ? '' : 's') + ' of up to ' + num(size) + ' (' + from + '–' + Math.min(from + size - 1, to) + (n > 1 ? ', …' : '') + '), all to the same custodian and region.';
    }
    $i('iss-series').addEventListener('change', function () { $i('iss-from').value = ''; $i('iss-to').value = ''; updateIssAvail(); });
    ['iss-from', 'iss-to', 'iss-split-size'].forEach(id => $i(id).addEventListener('input', updateIssSplit));
    $i('iss-split-on').addEventListener('change', function () { $i('iss-split-opts').style.display = this.checked ? '' : 'none'; updateIssSplit(); });
    $i('iss-new').addEventListener('click', function () {
        ['iss-series', 'iss-from', 'iss-to', 'iss-officer', 'iss-officer-search', 'iss-rc', 'iss-remarks'].forEach(id => { $i(id).value = ''; });
        $i('iss-date').value = new Date().toISOString().slice(0, 10);
        $i('iss-split-on').checked = false; $i('iss-split-opts').style.display = 'none'; $i('iss-split-preview').textContent = ''; $i('iss-avail').textContent = '';
        $i('issError').style.display = 'none';
        loadAvailability().then(() => openModal('m-issue'));
    });
    // custodian: type-to-search the Accountable Officers (server-side search)
    let offT;
    function officerSearch(q) {
        api('/api/accountable-officers/all?status=ACTIVE&search=' + encodeURIComponent(q)).then(function (j) {
            const rows = (j && j.data) || [];
            const dd = $i('iss-officer-dd');
            dd.innerHTML = rows.length ? rows.map(o => '<div class="iss-off" data-id="' + o.accountable_officer_id + '" data-rc="' + escapeHtml(o.rc_id || '') + '" data-name="' + escapeHtml(o.officer_name || '') + '" style="padding:8px 12px;cursor:pointer;font-size:13px;"><strong>' + escapeHtml(o.officer_name || '') + '</strong>' + (o.position_title ? ' <span style="color:#6B7280">— ' + escapeHtml(o.position_title) + '</span>' : '') + '</div>').join('')
                : '<div style="padding:8px 12px;color:#999;font-size:12px;">No matching officer</div>';
            dd.style.display = 'block';
        });
    }
    $i('iss-officer-search').addEventListener('focus', function () { officerSearch(this.value.trim()); });
    $i('iss-officer-search').addEventListener('input', function () { $i('iss-officer').value = ''; clearTimeout(offT); const v = this.value.trim(); offT = setTimeout(() => officerSearch(v), 250); });
    $i('iss-officer-search').addEventListener('blur', function () { setTimeout(() => { $i('iss-officer-dd').style.display = 'none'; if (!$i('iss-officer').value) this.value = ''; }, 150); });
    $i('iss-officer-dd').addEventListener('mousedown', function (e) {
        const it = e.target.closest('.iss-off');
        if (!it) return;
        e.preventDefault();
        $i('iss-officer').value = it.dataset.id;
        $i('iss-officer-search').value = it.dataset.name;
        if (it.dataset.rc && !$i('iss-rc').value) { $i('iss-rc').value = it.dataset.rc; }   // the officer's own region, as a default
        $i('iss-officer-dd').style.display = 'none';
    });
    $i('issSaveBtn').addEventListener('click', function () {
        const btn = this, err = $i('issError');
        const body = {
            series_id: $i('iss-series').value, issue_from: $i('iss-from').value, issue_to: $i('iss-to').value,
            custodian_officer_id: $i('iss-officer').value, rc_id: $i('iss-rc').value, issued_date: $i('iss-date').value,
            remarks: $i('iss-remarks').value.trim(), split_size: $i('iss-split-on').checked ? ($i('iss-split-size').value || 0) : 0,
        };
        btn.disabled = true; err.style.display = 'none';
        fetch(API + '/issuances/save', { method: 'POST', headers: authHeaders({ 'Content-Type': 'application/json' }), body: JSON.stringify(body) })
            .then(r => r.json()).then(function (res) {
                btn.disabled = false;
                if (!res.success) { err.querySelector('.fims-alert-body').textContent = res.message || 'Could not save.'; err.style.display = ''; return; }
                closeModal('m-issue'); toast(res.message || 'Issued.');
                loadAvailability().then(loadIssuances);
            }).catch(function () { btn.disabled = false; err.querySelector('.fims-alert-body').textContent = 'Could not reach the server.'; err.style.display = ''; });
    });

    // ── Boot ──
    loadSeries();
})();
</script>
