<?php
namespace PHPMaker2024\FIMS;
// PagePermission is only bootstrapped for API routes in this project (app/api.php), not for pages, and the
// permission object was never read below — so no page-level gate here (same as the other pages).
$currentYear     = date('Y');
$currentUserName = CurrentUserName();
?>
<link rel="stylesheet" href="/_shared/css/fims-treasury.css?v=10">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/datatables/1.10.21/css/jquery.dataTables.min.css">
<script>
window._invDtReady = new Promise(function (resolve) {
    var tries = 0;
    (function poll() {
        if (typeof jQuery !== 'undefined') {
            var s = document.createElement('script');
            s.src = 'https://cdnjs.cloudflare.com/ajax/libs/datatables/1.10.21/js/jquery.dataTables.min.js';
            s.onload = resolve;
            document.head.appendChild(s);
        } else if (tries++ < 200) {
            setTimeout(poll, 50);
        }
    })();
});
</script>

<div class="fims-wrap" id="investmentmgmt-wrap">

  <!-- Page Header -->
  <div class="fims-page-header fims-header-indigo">
    <div class="fims-page-header-bubbles"></div>
    <div class="fims-page-header-content">
      <div class="fims-page-header-icon"><i class="fas fa-landmark"></i></div>
      <div class="fims-page-header-text">
        <div class="fims-page-header-title">Investment Account Management</div>
      </div>
      <div class="fims-page-header-actions">
        <span style="font-size:.8rem;color:rgba(255,255,255,.75);margin-right:10px;"><i class="fas fa-user" style="margin-right:5px;"></i><?= htmlspecialchars($currentUserName) ?></span>
      </div>
    </div>
  </div>

  <!-- Main Tabs -->
  <div class="invm-tabs" id="invm-tab-bar">
    <button class="invm-tab active" data-tab="dashboard"><i class="fas fa-chart-line"></i> Dashboard</button>
    <button class="invm-tab" data-tab="placement"><i class="fas fa-file-invoice-dollar"></i> Placement Processing</button>
    <button class="invm-tab" data-tab="interest"><i class="fas fa-coins"></i> Interest Tracking</button>
    <button class="invm-tab" data-tab="maturity"><i class="fas fa-calendar-check"></i> Maturity Monitoring</button>
    <button class="invm-tab" data-tab="forecast"><i class="fas fa-chart-area"></i> Investment Forecast</button>
    <button class="invm-tab" data-tab="reports"><i class="fas fa-chart-column"></i> Investment Reports</button>
  </div>

  <!-- ═══════════════════════════════════════════════════════════════════════ -->
  <!-- TAB 1 · DASHBOARD                                                      -->
  <!-- ═══════════════════════════════════════════════════════════════════════ -->
  <div id="invm-panel-dashboard" class="invm-panel">

    <!-- Dashboard filter bar -->
    <div class="fims-card" style="padding:10px 16px;margin-bottom:10px;overflow-x:auto;">
      <div style="display:flex;gap:10px;flex-wrap:nowrap;align-items:flex-end;min-width:max-content;">
        <div>
          <label class="fims-label">Fiscal Year</label>
          <select id="dash-fy" class="fims-select" onchange="loadDashboard()">
            <option value="">All Years</option>
          </select>
        </div>
        <div>
          <label class="fims-label">Fund Classification</label>
          <select id="dash-fund" class="fims-select" onchange="loadDashboard()">
            <option value="">All Funds</option>
            <option value="CORPORATE_RECEIPTS">Corporate Receipts</option>
            <option value="SUBSIDY_FUND">Subsidy Fund</option>
            <option value="TRUST_FUND">Trust Fund</option>
          </select>
        </div>
        <div>
          <label class="fims-label">Bank Account</label>
          <select id="dash-bank" class="fims-select" style="width:140px" onchange="loadDashboard()">
            <option value="">All Banks</option>
          </select>
        </div>
        <div>
          <label class="fims-label">Cash Flow From</label>
          <input type="date" id="dash-date-from" class="fims-input" onchange="loadDashboard()">
        </div>
        <div>
          <label class="fims-label">Cash Flow To</label>
          <input type="date" id="dash-date-to" class="fims-input" onchange="loadDashboard()">
        </div>
        <div style="display:flex;gap:10px;align-items:flex-end;flex-shrink:0;">
          <div>
            <label class="fims-label">&nbsp;</label>
            <button class="fims-btn fims-btn-outline" onclick="clearDashboardFilters()"><i class="fas fa-times"></i> Clear</button>
          </div>
          <div>
            <label class="fims-label">&nbsp;</label>
            <button class="fims-btn fims-btn-secondary" onclick="loadDashboard()"><i class="fas fa-sync-alt"></i> Refresh</button>
          </div>
        </div>
      </div>
    </div>

    <!-- Dashboard KPIs -->
    <div class="fims-stat-grid" id="dash-kpi-grid" style="margin-bottom:14px;">
      <div class="fims-stat-card fims-card-blue">
        <div class="fims-stat-top"><span class="fims-stat-label">Total Accounts</span><i class="fas fa-layer-group fims-stat-icon"></i></div>
        <div class="fims-stat-value" id="dkpi-accounts">—</div>
        <div class="fims-stat-sub">all placements</div>
      </div>
      <div class="fims-stat-card fims-card-amber">
        <div class="fims-stat-top"><span class="fims-stat-label">Maturing This Month</span><i class="fas fa-clock fims-stat-icon"></i></div>
        <div class="fims-stat-value" id="dkpi-maturing">—</div>
        <div class="fims-stat-sub">upcoming this month</div>
      </div>
      <div class="fims-stat-card fims-card-green">
        <div class="fims-stat-top"><span class="fims-stat-label">Total Principal</span><i class="fas fa-peso-sign fims-stat-icon"></i></div>
        <div class="fims-stat-value" id="dkpi-principal">—</div>
        <div class="fims-stat-sub">active placements</div>
      </div>
      <div class="fims-stat-card fims-card-indigo">
        <div class="fims-stat-top"><span class="fims-stat-label">Accumulated Interest</span><i class="fas fa-arrow-trend-up fims-stat-icon"></i></div>
        <div class="fims-stat-value" id="dkpi-interest">—</div>
        <div class="fims-stat-sub">total earned</div>
      </div>
      <div class="fims-stat-card fims-card-gray">
        <div class="fims-stat-top"><span class="fims-stat-label">Total Investment Portfolio</span><i class="fas fa-briefcase fims-stat-icon"></i></div>
        <div class="fims-stat-value" id="dkpi-portfolio">—</div>
        <div class="fims-stat-sub">principal + interest</div>
      </div>
    </div>

    <!-- Charts Row 1 -->
    <div style="display:grid;grid-template-columns:2fr 1fr;gap:12px;margin-bottom:12px;">
      <div class="fims-card" style="padding:14px;">
        <div style="font-size:.82rem;font-weight:700;color:var(--fims-text-heading);margin-bottom:10px;">Cash Inflow / Outflow</div>
        <canvas id="inv-chart-cashflow" height="200" style="width:100%;display:block;"></canvas>
      </div>
      <div class="fims-card" style="padding:14px;">
        <div style="font-size:.82rem;font-weight:700;color:var(--fims-text-heading);margin-bottom:10px;">Fund Classification</div>
        <canvas id="inv-chart-funddist" height="200" style="width:100%;display:block;"></canvas>
      </div>
    </div>

    <!-- Charts Row 2 -->
    <div class="fims-card" style="padding:14px;margin-bottom:12px;">
      <div style="font-size:.82rem;font-weight:700;color:var(--fims-text-heading);margin-bottom:10px;">Portfolio by Bank</div>
      <canvas id="inv-chart-bankdist" height="160" style="width:100%;display:block;"></canvas>
    </div>

    <!-- Recent Activities -->
    <div class="fims-card" style="margin-bottom:12px;">
      <div style="padding:12px 16px 8px;font-size:.84rem;font-weight:700;color:var(--fims-text-heading);border-bottom:1px solid var(--fims-border);">Recent Activities</div>
      <div style="overflow-x:auto;">
        <table class="fims-table" id="dash-act-table">
          <thead><tr><th>Date</th><th>Type</th><th>Reference</th><th>Description</th><th class="text-right">Amount</th></tr></thead>
          <tbody id="dash-act-tbody"><tr><td colspan="5" class="fims-loading">Loading…</td></tr></tbody>
        </table>
      </div>
    </div>

    <!-- Schedule of Investments -->
    <div class="fims-card">
      <div style="padding:10px 16px;border-bottom:1px solid var(--fims-border);display:flex;gap:10px;align-items:flex-end;flex-wrap:wrap;">
        <div style="font-size:.84rem;font-weight:700;color:var(--fims-text-heading);flex:1;">Schedule of Investments</div>
        <div>
          <label class="fims-label">Status</label>
          <select id="sched-status" class="fims-select" onchange="_pg.sched=1;loadSchedule()">
            <option value="">All</option>
            <option value="ACTIVE">Active</option>
            <option value="MATURED">Matured</option>
            <option value="ROLLED_OVER">Rolled Over</option>
            <option value="WITHDRAWN">Withdrawn</option>
          </select>
        </div>
        <div>
          <label class="fims-label">Search</label>
          <input type="text" id="sched-search" class="fims-input" placeholder="Ref# or bank…" oninput="debSched()">
        </div>
        <button class="fims-btn fims-btn-primary" onclick="openPlacementModal()"><i class="fas fa-plus"></i> New Placement</button>
      </div>
      <div style="overflow-x:auto;">
        <table class="fims-table" id="sched-table">
          <thead><tr><th>Ref #</th><th>Type</th><th>Bank</th><th>Fund</th><th class="text-right">Principal</th><th>Rate %</th><th>Placement Date</th><th>Maturity Date</th><th>Term (Days)</th><th>Days Remaining</th><th>Status</th><th>Actions</th></tr></thead>
          <tbody id="sched-tbody"><tr><td colspan="12" class="fims-loading">Loading…</td></tr></tbody>
        </table>
      </div>
      <div style="display:flex;justify-content:space-between;align-items:center;padding:6px 16px;">
        <span id="sched-info" style="font-size:12px;color:var(--fims-muted)"></span>
        <div id="sched-pagination" style="display:flex;gap:4px;"></div>
      </div>
    </div>
  </div>

  <!-- ═══════════════════════════════════════════════════════════════════════ -->
  <!-- TAB 2 · PLACEMENT PROCESSING                                           -->
  <!-- ═══════════════════════════════════════════════════════════════════════ -->
  <div id="invm-panel-placement" class="invm-panel" style="display:none;">

    <!-- Placement KPIs -->
    <div class="fims-stat-grid" style="margin-bottom:14px;grid-template-columns:repeat(5,1fr);">
      <div class="fims-stat-card fims-card-gray">
        <div class="fims-stat-top"><span class="fims-stat-label">For Review</span><i class="fas fa-eye fims-stat-icon"></i></div>
        <div class="fims-stat-value" id="pkpi-review">—</div>
        <div class="fims-stat-sub">awaiting review</div>
      </div>
      <div class="fims-stat-card fims-card-amber">
        <div class="fims-stat-top"><span class="fims-stat-label">For Approval</span><i class="fas fa-user-check fims-stat-icon"></i></div>
        <div class="fims-stat-value" id="pkpi-approval">—</div>
        <div class="fims-stat-sub">awaiting approval</div>
      </div>
      <div class="fims-stat-card fims-card-blue">
        <div class="fims-stat-top"><span class="fims-stat-label">Pending Placement</span><i class="fas fa-hourglass-half fims-stat-icon"></i></div>
        <div class="fims-stat-value" id="pkpi-pending">—</div>
        <div class="fims-stat-sub">being placed</div>
      </div>
      <div class="fims-stat-card fims-card-indigo">
        <div class="fims-stat-top"><span class="fims-stat-label">Pending Confirmation</span><i class="fas fa-file-signature fims-stat-icon"></i></div>
        <div class="fims-stat-value" id="pkpi-confirm">—</div>
        <div class="fims-stat-sub">awaiting confirmation</div>
      </div>
      <div class="fims-stat-card fims-card-green">
        <div class="fims-stat-top"><span class="fims-stat-label">Confirmed</span><i class="fas fa-circle-check fims-stat-icon"></i></div>
        <div class="fims-stat-value" id="pkpi-confirmed">—</div>
        <div class="fims-stat-sub">fully confirmed</div>
      </div>
    </div>

    <!-- Workflow status diagram -->
    <div class="fims-card" style="padding:12px 16px;margin-bottom:12px;">
      <div style="display:flex;align-items:center;gap:6px;flex-wrap:wrap;justify-content:center;font-size:.75rem;">
        <span class="invm-wf-step">FOR REVIEW</span>
        <i class="fas fa-chevron-right" style="color:var(--fims-muted);font-size:10px;"></i>
        <span class="invm-wf-step">FOR APPROVAL</span>
        <i class="fas fa-chevron-right" style="color:var(--fims-muted);font-size:10px;"></i>
        <span class="invm-wf-step">PENDING PLACEMENT</span>
        <i class="fas fa-chevron-right" style="color:var(--fims-muted);font-size:10px;"></i>
        <span class="invm-wf-step">PENDING CONFIRMATION</span>
        <i class="fas fa-chevron-right" style="color:var(--fims-muted);font-size:10px;"></i>
        <span class="invm-wf-step active">CONFIRMED</span>
      </div>
    </div>

    <!-- Pending Requests -->
    <div class="fims-card" style="margin-bottom:12px;">
      <div style="padding:10px 16px;border-bottom:1px solid var(--fims-border);display:flex;align-items:flex-end;gap:10px;flex-wrap:wrap;">
        <div style="font-size:.84rem;font-weight:700;color:var(--fims-text-heading);flex:1;align-self:center;">Placement Requests</div>
        <div>
          <label class="fims-label">Status</label>
          <select id="plac-status-filter" class="fims-select" onchange="_pg.plac=1;loadPlacementRequests()">
            <option value="">All In-Progress</option>
            <option value="FOR_REVIEW">For Review</option>
            <option value="FOR_APPROVAL">For Approval</option>
            <option value="PENDING_PLACEMENT">Pending Placement</option>
            <option value="PENDING_CONFIRMATION">Pending Confirmation</option>
          </select>
        </div>
        <button class="fims-btn fims-btn-primary" onclick="openPlacementModal()"><i class="fas fa-plus"></i> New Placement Request</button>
      </div>
      <div style="overflow-x:auto;">
        <table class="fims-table" id="tbl-plac-req">
          <thead><tr><th>Ref #</th><th>Proposed Name</th><th>Bank</th><th>Fund</th><th class="text-right">Proposed Amount</th><th>Rate %</th><th>Term</th><th>Request Date</th><th>Status</th><th>Actions</th></tr></thead>
          <tbody id="plac-req-tbody"><tr><td colspan="10" class="fims-loading">Loading…</td></tr></tbody>
        </table>
      </div>
      <div style="display:flex;justify-content:space-between;align-items:center;padding:6px 16px;">
        <span id="plac-req-info" style="font-size:12px;color:var(--fims-muted)"></span>
        <div id="plac-req-pagination" style="display:flex;gap:4px;"></div>
      </div>
    </div>

    <!-- Confirmed Placements -->
    <div class="fims-card">
      <div style="padding:10px 16px;border-bottom:1px solid var(--fims-border);">
        <div style="font-size:.84rem;font-weight:700;color:var(--fims-text-heading);">Confirmed Placements</div>
      </div>
      <div style="overflow-x:auto;">
        <table class="fims-table" id="tbl-plac-conf">
          <thead><tr><th>Ref #</th><th>Bank</th><th>Fund</th><th class="text-right">Principal</th><th>Rate %</th><th>Placement Date</th><th>Maturity Date</th><th>Days</th><th>Status</th><th>Actions</th></tr></thead>
          <tbody id="plac-conf-tbody"><tr><td colspan="10" class="fims-loading">Loading…</td></tr></tbody>
        </table>
      </div>
      <div style="display:flex;justify-content:space-between;align-items:center;padding:6px 16px;">
        <span id="plac-conf-info" style="font-size:12px;color:var(--fims-muted)"></span>
        <div id="plac-conf-pagination" style="display:flex;gap:4px;"></div>
      </div>
    </div>
  </div>

  <!-- ═══════════════════════════════════════════════════════════════════════ -->
  <!-- TAB 3 · INTEREST TRACKING                                              -->
  <!-- ═══════════════════════════════════════════════════════════════════════ -->
  <div id="invm-panel-interest" class="invm-panel" style="display:none;">

    <div class="fims-stat-grid" style="margin-bottom:14px;grid-template-columns:repeat(5,1fr);">
      <div class="fims-stat-card fims-card-green">
        <div class="fims-stat-top"><span class="fims-stat-label">YTD Interest Earned</span><i class="fas fa-coins fims-stat-icon"></i></div>
        <div class="fims-stat-value" id="ikpi-ytd">—</div>
        <div class="fims-stat-sub">year-to-date</div>
      </div>
      <div class="fims-stat-card fims-card-amber">
        <div class="fims-stat-top"><span class="fims-stat-label">Pending Validation</span><i class="fas fa-hourglass-half fims-stat-icon"></i></div>
        <div class="fims-stat-value" id="ikpi-pending">—</div>
        <div class="fims-stat-sub">awaiting validation</div>
      </div>
      <div class="fims-stat-card fims-card-blue">
        <div class="fims-stat-top"><span class="fims-stat-label">Interest This Month</span><i class="fas fa-calendar-alt fims-stat-icon"></i></div>
        <div class="fims-stat-value" id="ikpi-month">—</div>
        <div class="fims-stat-sub">current month</div>
      </div>
      <div class="fims-stat-card fims-card-indigo">
        <div class="fims-stat-top"><span class="fims-stat-label">Credit Memos</span><i class="fas fa-file-alt fims-stat-icon"></i></div>
        <div class="fims-stat-value" id="ikpi-credits">—</div>
        <div class="fims-stat-sub">this year</div>
      </div>
      <div class="fims-stat-card fims-card-red">
        <div class="fims-stat-top"><span class="fims-stat-label">Debit Memos</span><i class="fas fa-file-invoice fims-stat-icon"></i></div>
        <div class="fims-stat-value" id="ikpi-debits">—</div>
        <div class="fims-stat-sub">this year</div>
      </div>
    </div>

    <!-- Validation Queue -->
    <div class="fims-card" style="margin-bottom:12px;">
      <div style="padding:10px 16px;border-bottom:1px solid var(--fims-border);display:flex;align-items:center;gap:10px;">
        <div style="font-size:.84rem;font-weight:700;color:var(--fims-text-heading);flex:1;">Interest Validation Queue</div>
        <button class="fims-btn fims-btn-primary" onclick="openInterestModal()"><i class="fas fa-plus"></i> Log Interest Transaction</button>
      </div>
      <div style="overflow-x:auto;">
        <table class="fims-table">
          <thead><tr><th>Log ID</th><th>Investment Ref</th><th>Bank Account</th><th>Transaction Date</th><th>Type</th><th class="text-right">Amount</th><th class="text-right">SOA Interest</th><th>Reference No</th><th>Remarks</th><th>Validation</th><th>Actions</th></tr></thead>
          <tbody id="int-queue-tbody"><tr><td colspan="9" class="fims-loading">Loading…</td></tr></tbody>
        </table>
      </div>
    </div>

    <!-- Interest Income Log -->
    <div class="fims-card">
      <div style="padding:10px 16px;border-bottom:1px solid var(--fims-border);display:flex;gap:10px;align-items:flex-end;flex-wrap:wrap;">
        <div style="font-size:.84rem;font-weight:700;color:var(--fims-text-heading);flex:1;">Interest Income Log</div>
        <div>
          <label class="fims-label">Type</label>
          <select id="int-type-filter" class="fims-select" onchange="_pg.intlog=1;loadInterestLog()">
            <option value="">All Types</option>
            <option value="INTEREST">Interest</option>
            <option value="CREDIT_MEMO">Credit Memo</option>
            <option value="DEBIT_MEMO">Debit Memo</option>
            <option value="WITHHOLDING_TAX">Withholding Tax</option>
          </select>
        </div>
        <div>
          <label class="fims-label">From</label>
          <input type="date" id="int-date-from" class="fims-input" onchange="_pg.intlog=1;loadInterestLog()">
        </div>
        <div>
          <label class="fims-label">To</label>
          <input type="date" id="int-date-to" class="fims-input" onchange="_pg.intlog=1;loadInterestLog()">
        </div>
      </div>
      <div style="overflow-x:auto;">
        <table class="fims-table" id="tbl-int-log">
          <thead><tr><th>Log ID</th><th>Investment Ref</th><th>Date</th><th>Type</th><th class="text-right">Amount</th><th>Reference No</th><th>Validation</th><th>Remarks</th></tr></thead>
          <tbody id="int-log-tbody"><tr><td colspan="8" class="fims-loading">Loading…</td></tr></tbody>
        </table>
      </div>
      <div style="display:flex;justify-content:space-between;align-items:center;padding:6px 16px;">
        <span id="intlog-info" style="font-size:12px;color:var(--fims-muted)"></span>
        <div id="intlog-pagination" style="display:flex;gap:4px;"></div>
      </div>
    </div>
  </div>

  <!-- ═══════════════════════════════════════════════════════════════════════ -->
  <!-- TAB 4 · MATURITY MONITORING                                            -->
  <!-- ═══════════════════════════════════════════════════════════════════════ -->
  <div id="invm-panel-maturity" class="invm-panel" style="display:none;">

    <div class="fims-stat-grid" style="margin-bottom:14px;grid-template-columns:repeat(4,1fr);">
      <div class="fims-stat-card fims-card-red">
        <div class="fims-stat-top"><span class="fims-stat-label">Maturing Today</span><i class="fas fa-bell fims-stat-icon"></i></div>
        <div class="fims-stat-value" id="mkpi-today">—</div>
        <div class="fims-stat-sub">due today</div>
      </div>
      <div class="fims-stat-card fims-card-amber">
        <div class="fims-stat-top"><span class="fims-stat-label">This Week</span><i class="fas fa-calendar-week fims-stat-icon"></i></div>
        <div class="fims-stat-value" id="mkpi-week">—</div>
        <div class="fims-stat-sub">next 7 days</div>
      </div>
      <div class="fims-stat-card fims-card-blue">
        <div class="fims-stat-top"><span class="fims-stat-label">This Month</span><i class="fas fa-calendar-alt fims-stat-icon"></i></div>
        <div class="fims-stat-value" id="mkpi-month">—</div>
        <div class="fims-stat-sub">next 30 days</div>
      </div>
      <div class="fims-stat-card fims-card-gray">
        <div class="fims-stat-top"><span class="fims-stat-label">Next 90 Days</span><i class="fas fa-calendar fims-stat-icon"></i></div>
        <div class="fims-stat-value" id="mkpi-90d">—</div>
        <div class="fims-stat-sub">90-day window</div>
      </div>
    </div>

    <!-- Upcoming Maturities -->
    <div class="fims-card" style="margin-bottom:12px;">
      <div style="padding:10px 16px;border-bottom:1px solid var(--fims-border);display:flex;align-items:center;gap:10px;">
        <div style="font-size:.84rem;font-weight:700;color:var(--fims-text-heading);flex:1;">Upcoming Maturities</div>
        <select id="mat-window" class="fims-select" onchange="loadUpcomingMaturities()">
          <option value="30">Next 30 Days</option>
          <option value="60">Next 60 Days</option>
          <option value="90" selected>Next 90 Days</option>
          <option value="180">Next 180 Days</option>
          <option value="365">Next Year</option>
        </select>
      </div>
      <div style="overflow-x:auto;">
        <table class="fims-table">
          <thead><tr><th>Ref #</th><th>Bank</th><th>Fund</th><th class="text-right">Principal</th><th>Rate %</th><th>Maturity Date</th><th>Days Left</th><th>Projected Interest</th><th>Recommended Action</th><th>Decision</th></tr></thead>
          <tbody id="mat-upcoming-tbody"><tr><td colspan="10" class="fims-loading">Loading…</td></tr></tbody>
        </table>
      </div>
    </div>

    <!-- Recently Matured -->
    <div class="fims-card">
      <div style="padding:10px 16px;border-bottom:1px solid var(--fims-border);">
        <div style="font-size:.84rem;font-weight:700;color:var(--fims-text-heading);">Recently Matured</div>
      </div>
      <div style="overflow-x:auto;">
        <table class="fims-table">
          <thead><tr><th>Ref #</th><th>Bank</th><th>Fund</th><th class="text-right">Principal</th><th>Rate %</th><th>Maturity Date</th><th>Action Taken</th><th>Remarks</th></tr></thead>
          <tbody id="mat-recent-tbody"><tr><td colspan="8" class="fims-loading">Loading…</td></tr></tbody>
        </table>
      </div>
    </div>
  </div>

  <!-- ═══════════════════════════════════════════════════════════════════════ -->
  <!-- TAB 5 · INVESTMENT FORECAST  (SRS 3.1.1.1.5)                          -->
  <!-- ═══════════════════════════════════════════════════════════════════════ -->
  <div id="invm-panel-forecast" class="invm-panel" style="display:none;">

    <!-- Filter + Formula Parameters -->
    <div class="fims-card" style="padding:12px 16px;margin-bottom:10px;">
      <div style="display:flex;gap:10px;flex-wrap:wrap;align-items:flex-end;">
        <div>
          <label class="fims-label">Analysis Period</label>
          <select id="fc-period" class="fims-select" onchange="loadForecast()">
            <option value="6">Last 6 Months</option>
            <option value="12" selected>Last 12 Months</option>
            <option value="24">Last 24 Months</option>
          </select>
        </div>
        <div>
          <label class="fims-label">Bank Account</label>
          <select id="fc-bank" class="fims-select" onchange="loadForecast()">
            <option value="">All Accounts</option>
          </select>
        </div>
        <div style="border-left:1px solid var(--fims-border);padding-left:12px;display:flex;gap:10px;align-items:flex-end;flex-wrap:wrap;">
          <div>
            <label class="fims-label">Coverage Weeks (C<sub>w</sub>)</label>
            <input type="number" id="fc-cw" class="fims-input" value="1" min="0" step="0.5" style="width:80px;" onchange="loadForecast()">
          </div>
          <div>
            <label class="fims-label">Safety Factor (k)</label>
            <select id="fc-k" class="fims-select" onchange="loadForecast()">
              <option value="1.0">1.0 — Moderate</option>
              <option value="1.5" selected>1.5 — Balanced (Default)</option>
              <option value="2.0">2.0 — Conservative</option>
              <option value="3.0">3.0 — Very Conservative</option>
            </select>
          </div>
          <div>
            <label class="fims-label">Fixed Floor</label>
            <input type="number" id="fc-floor" class="fims-input" value="0" min="0" step="1000" style="width:130px;" onchange="loadForecast()">
          </div>
        </div>
        <div style="margin-left:auto;">
          <button class="fims-btn fims-btn-secondary" onclick="loadForecast()"><i class="fas fa-sync-alt"></i> Refresh</button>
        </div>
      </div>
    </div>

    <!-- Summary KPI Cards -->
    <div class="fims-stat-grid" style="margin-bottom:14px;grid-template-columns:repeat(4,1fr);">
      <div class="fims-stat-card fims-card-blue">
        <div class="fims-stat-top"><span class="fims-stat-label">Beginning Balance</span><i class="fas fa-wallet fims-stat-icon"></i></div>
        <div class="fims-stat-value" id="fckpi-begin">—</div>
        <div class="fims-stat-sub">period opening balance</div>
      </div>
      <div class="fims-stat-card fims-card-green">
        <div class="fims-stat-top"><span class="fims-stat-label">Total Cash Inflow</span><i class="fas fa-arrow-trend-up fims-stat-icon"></i></div>
        <div class="fims-stat-value" id="fckpi-inflow">—</div>
        <div class="fims-stat-sub">Collections + Deposits + Credit Memo</div>
      </div>
      <div class="fims-stat-card fims-card-red">
        <div class="fims-stat-top"><span class="fims-stat-label">Total Cash Outflow</span><i class="fas fa-arrow-trend-down fims-stat-icon"></i></div>
        <div class="fims-stat-value" id="fckpi-outflow">—</div>
        <div class="fims-stat-sub">Disbursements + Debit Memo</div>
      </div>
      <div class="fims-stat-card fims-card-indigo">
        <div class="fims-stat-top"><span class="fims-stat-label">Ending Balance</span><i class="fas fa-scale-balanced fims-stat-icon"></i></div>
        <div class="fims-stat-value" id="fckpi-ending">—</div>
        <div class="fims-stat-sub">latest closing balance</div>
      </div>
    </div>

    <!-- Investable Amount Result -->
    <div class="fims-card" style="padding:16px;margin-bottom:12px;">
      <div style="display:flex;gap:20px;align-items:stretch;flex-wrap:wrap;">
        <!-- Formula display -->
        <div style="flex:1;min-width:260px;">
          <div style="font-size:.82rem;font-weight:700;color:var(--fims-text-heading);margin-bottom:8px;"><i class="fas fa-square-root-variable"></i> Investable Amount Formula</div>
          <div style="font-family:monospace;font-size:.8rem;background:#1e1e2e;color:#cdd6f4;padding:10px 14px;border-radius:6px;line-height:1.9;">
            <div style="color:#89b4fa;">Investable = max(0, Closing_Balance − min_balance)</div>
            <div style="color:#a6e3a1;">min_balance = max(fixed_floor, C<sub>w</sub> × μ<sub>out</sub> + k × σ<sub>out</sub>)</div>
          </div>
          <div style="display:flex;gap:16px;margin-top:8px;flex-wrap:wrap;">
            <div style="font-size:.75rem;color:var(--fims-muted);">μ<sub>out</sub> (mean outflow): <strong id="fc-mu">—</strong></div>
            <div style="font-size:.75rem;color:var(--fims-muted);">σ<sub>out</sub> (std dev): <strong id="fc-sigma">—</strong></div>
            <div style="font-size:.75rem;color:var(--fims-muted);">min_balance: <strong id="fc-minbal">—</strong></div>
          </div>
        </div>
        <!-- Investable result -->
        <div style="background:linear-gradient(135deg,var(--afims-surface-subtle, #F4F7FA),var(--afims-primary-soft, #E6EBF6));border:1px solid var(--afims-primary-soft, #E6EBF6);border-radius:8px;padding:16px 24px;text-align:center;min-width:200px;display:flex;flex-direction:column;justify-content:center;">
          <div style="font-size:.75rem;font-weight:700;color:var(--afims-primary-strong-text, #002A87);text-transform:uppercase;letter-spacing:.5px;margin-bottom:4px;">Investable Amount</div>
          <div style="font-size:1.8rem;font-weight:800;color:var(--afims-primary-text, #0035A9);" id="fc-investable-result">—</div>
          <div style="font-size:.72rem;color:var(--afims-primary-text, #0035A9);margin-top:4px;">Closing Balance − Min Balance</div>
          <div style="font-size:.7rem;color:var(--afims-primary-text, #0035A9);margin-top:2px;" id="fc-investable-formula-line">—</div>
          <button class="fims-btn fims-btn-primary fims-btn-sm" id="btn-gen-proposal" style="margin-top:10px;display:none;" onclick="openProposalModal()">
            <i class="fas fa-file-invoice-dollar"></i> Generate Investment Proposal
          </button>
        </div>
      </div>
    </div>

    <!-- Bar Chart Analysis -->
    <div class="fims-card" style="padding:14px;margin-bottom:12px;">
      <div style="font-size:.84rem;font-weight:700;color:var(--fims-text-heading);margin-bottom:12px;">Investment Account Analysis — Ranked by Ending Balance</div>
      <div style="display:grid;grid-template-columns:1fr 1fr 1fr;gap:14px;">
        <div>
          <div style="font-size:.75rem;font-weight:600;color:var(--fims-muted);margin-bottom:6px;">Ending Balance per Account</div>
          <canvas id="inv-chart-fc-balance" height="200" style="width:100%;display:block;"></canvas>
        </div>
        <div>
          <div style="font-size:.75rem;font-weight:600;color:var(--fims-muted);margin-bottom:6px;">Disbursement Amount per Account</div>
          <canvas id="inv-chart-fc-disbursement" height="200" style="width:100%;display:block;"></canvas>
        </div>
        <div>
          <div style="font-size:.75rem;font-weight:600;color:var(--fims-muted);margin-bottom:6px;">Placement Amount per Account</div>
          <canvas id="inv-chart-fc-placement" height="200" style="width:100%;display:block;"></canvas>
        </div>
      </div>
    </div>

    <!-- Time Series Analysis -->
    <div class="fims-card" style="padding:14px;margin-bottom:12px;">
      <div style="font-size:.84rem;font-weight:700;color:var(--fims-text-heading);margin-bottom:2px;">Time Series Analysis — Monthly Cash Position</div>
      <div style="font-size:.7rem;color:var(--fims-muted);margin-bottom:10px;" id="fc-proj-note">Dashed segments at the end of each chart are a linear-trend projection, not actual data.</div>
      <div>
        <div style="font-size:.75rem;font-weight:600;color:var(--fims-muted);margin-bottom:6px;">Closing Balance</div>
        <canvas id="inv-chart-forecast-balance" height="230" style="width:100%;display:block;"></canvas>
      </div>
      <div style="margin-top:6px;">
        <div style="font-size:.75rem;font-weight:600;color:var(--fims-muted);margin-bottom:6px;">Inflows (above zero) &nbsp;|&nbsp; Outflows (below zero)</div>
        <canvas id="inv-chart-forecast-flow" height="260" style="width:100%;display:block;"></canvas>
      </div>
    </div>

    <!-- Descriptive Statistics -->
    <div class="fims-card" style="padding:16px;">
      <div style="font-size:.84rem;font-weight:700;color:var(--fims-text-heading);margin-bottom:10px;">Descriptive Statistics</div>
      <div style="overflow-x:auto;">
        <table class="fims-table" id="fc-stats-table">
          <thead>
            <tr>
              <th>Metric</th>
              <th class="text-right">Mean (μ)</th>
              <th class="text-right">Median</th>
              <th class="text-right">Minimum</th>
              <th class="text-right">Maximum</th>
              <th class="text-right">Std Dev (σ)</th>
              <th class="text-right">Observations</th>
            </tr>
          </thead>
          <tbody id="fc-stats-tbody"><tr><td colspan="7" class="fims-loading">Loading…</td></tr></tbody>
        </table>
      </div>
    </div>
  </div>

  <!-- ═══════════════════════════════════════════════════════════════════════ -->
  <!-- TAB 6 · INVESTMENT REPORTS                                             -->
  <!-- ═══════════════════════════════════════════════════════════════════════ -->
  <div id="invm-panel-reports" class="invm-panel" style="display:none;">

    <div class="fims-stat-grid" style="margin-bottom:14px;grid-template-columns:repeat(5,1fr);">
      <div class="fims-stat-card fims-card-green">
        <div class="fims-stat-top"><span class="fims-stat-label">Active Accounts</span><i class="fas fa-layer-group fims-stat-icon"></i></div>
        <div class="fims-stat-value" id="rkpi-active">—</div>
        <div class="fims-stat-sub">total no. of active accounts</div>
      </div>
      <div class="fims-stat-card fims-card-indigo">
        <div class="fims-stat-top"><span class="fims-stat-label">Average Rate</span><i class="fas fa-percent fims-stat-icon"></i></div>
        <div class="fims-stat-value" id="rkpi-avgrate">—</div>
        <div class="fims-stat-sub">blended rate</div>
      </div>
      <div class="fims-stat-card fims-card-blue">
        <div class="fims-stat-top"><span class="fims-stat-label">Total Principal Amount</span><i class="fas fa-sack-dollar fims-stat-icon"></i></div>
        <div class="fims-stat-value" id="rkpi-principal">—</div>
        <div class="fims-stat-sub">sum of placements</div>
      </div>
      <div class="fims-stat-card fims-card-amber">
        <div class="fims-stat-top"><span class="fims-stat-label">Total Interest Income</span><i class="fas fa-coins fims-stat-icon"></i></div>
        <div class="fims-stat-value" id="rkpi-ytd">—</div>
        <div class="fims-stat-sub">accumulated to date</div>
      </div>
      <div class="fims-stat-card fims-card-gray">
        <div class="fims-stat-top"><span class="fims-stat-label">Total Investment</span><i class="fas fa-briefcase fims-stat-icon"></i></div>
        <div class="fims-stat-value" id="rkpi-value">—</div>
        <div class="fims-stat-sub">all investments</div>
      </div>
    </div>

    <!-- Quick Access Reports — same module-card pattern as Cash Position Reports
         (cpr-module-card/cpm-icon/cpm-cat/cpm-title/cpm-desc, shared in
         fims-treasury.css) instead of this tab's own plain icon+label tiles. -->
    <div class="fims-card" style="padding:16px;margin-bottom:12px;">
      <div style="font-size:.84rem;font-weight:700;color:var(--fims-text-heading);margin-bottom:12px;">Quick Access Reports</div>
      <div class="cpr-module-grid">
        <button class="cpr-module-card" onclick="triggerReport('PORTFOLIO_SUMMARY')">
          <div class="cpm-icon" style="background:#dbeafe;color:#2563eb;">
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="3" width="18" height="18" rx="2"/><line x1="9" y1="3" x2="9" y2="21"/><line x1="15" y1="3" x2="15" y2="21"/></svg>
          </div>
          <div class="cpm-cat">Portfolio</div>
          <div class="cpm-title">Portfolio<br>Summary</div>
          <div class="cpm-desc">All placements at a glance</div>
        </button>
        <button class="cpr-module-card" onclick="triggerReport('MATURITY_SCHEDULE')">
          <div class="cpm-icon" style="background:#e0e7ff;color:#4f46e5;">
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="4" width="18" height="18" rx="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/></svg>
          </div>
          <div class="cpm-cat">Schedule</div>
          <div class="cpm-title">Maturity<br>Schedule</div>
          <div class="cpm-desc">Upcoming maturities</div>
        </button>
        <button class="cpr-module-card" onclick="triggerReport('INTEREST_INCOME')">
          <div class="cpm-icon" style="background:#f3e8ff;color:#9333ea;">
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="12" y1="1" x2="12" y2="23"/><path d="M17 5H9.5a3.5 3.5 0 0 0 0 7h5a3.5 3.5 0 0 1 0 7H6"/></svg>
          </div>
          <div class="cpm-cat">Earnings</div>
          <div class="cpm-title">Interest<br>Income</div>
          <div class="cpm-desc">Earned to date</div>
        </button>
        <button class="cpr-module-card" onclick="triggerReport('PLACEMENT_HISTORY')">
          <div class="cpm-icon" style="background:#fef3c7;color:#d97706;">
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="9"/><polyline points="12 7 12 12 16 14"/></svg>
          </div>
          <div class="cpm-cat">History</div>
          <div class="cpm-title">Placement<br>History</div>
          <div class="cpm-desc">Full placement log</div>
        </button>
        <button class="cpr-module-card" onclick="triggerReport('FUND_CLASSIFICATION')">
          <div class="cpm-icon" style="background:#d1fae5;color:#059669;">
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 16V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16z"/></svg>
          </div>
          <div class="cpm-cat">Classification</div>
          <div class="cpm-title">Fund<br>Classification</div>
          <div class="cpm-desc">Corporate · Subsidy · Trust</div>
        </button>
        <button class="cpr-module-card" onclick="triggerReport('BANK_ACCOUNT')">
          <div class="cpm-icon" style="background:#fee2e2;color:#dc2626;">
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M3 21h18"/><path d="M5 21V9l7-5 7 5v12"/><path d="M9 21v-6h6v6"/></svg>
          </div>
          <div class="cpm-cat">Account</div>
          <div class="cpm-title">By Bank<br>Account</div>
          <div class="cpm-desc">Grouped per account</div>
        </button>
        <button class="cpr-module-card" onclick="triggerReport('YTD_PERFORMANCE')">
          <div class="cpm-icon" style="background:#ffedd5;color:#ea580c;">
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="22 12 18 12 15 21 9 3 6 12 2 12"/></svg>
          </div>
          <div class="cpm-cat">Performance</div>
          <div class="cpm-title">YTD<br>Performance</div>
          <div class="cpm-desc">Year-to-date trend</div>
        </button>
        <button class="cpr-module-card" onclick="triggerReport('INVESTMENT_FORECAST')">
          <div class="cpm-icon" style="background:#cffafe;color:#0891b2;">
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="23 6 13.5 15.5 8.5 10.5 1 18"/><polyline points="17 6 23 6 23 12"/></svg>
          </div>
          <div class="cpm-cat">Forecast</div>
          <div class="cpm-title">Investment<br>Forecast</div>
          <div class="cpm-desc">Projected cash position</div>
        </button>
      </div>
    </div>

    <!-- Report Generation Form -->
    <div class="fims-card" style="padding:16px;margin-bottom:12px;">
      <div style="font-size:.84rem;font-weight:700;color:var(--fims-text-heading);margin-bottom:12px;">Generate Report</div>
      <div style="display:grid;grid-template-columns:repeat(3,1fr);gap:12px;">
        <div class="fims-form-group">
          <label class="fims-form-label">Report Name <span class="fims-required">*</span></label>
          <input type="text" id="rpt-name" class="fims-form-control" placeholder="e.g. Q3 Portfolio Summary">
        </div>
        <div class="fims-form-group">
          <label class="fims-form-label">Report Type <span class="fims-required">*</span></label>
          <select id="rpt-type" class="fims-form-control">
            <option value="">-- Select Type --</option>
            <option value="PORTFOLIO_SUMMARY">Portfolio Summary</option>
            <option value="MATURITY_SCHEDULE">Maturity Schedule</option>
            <option value="INTEREST_INCOME">Interest Income</option>
            <option value="PLACEMENT_HISTORY">Placement History</option>
            <option value="FUND_CLASSIFICATION">Fund Classification</option>
            <option value="BANK_ACCOUNT">Bank Account Report</option>
            <option value="YTD_PERFORMANCE">YTD Performance</option>
            <option value="INVESTMENT_FORECAST">Investment Forecast</option>
          </select>
        </div>
        <div class="fims-form-group">
          <label class="fims-form-label">Reporting Period</label>
          <input type="text" id="rpt-period" class="fims-form-control" placeholder="e.g. Q3 2026">
        </div>
        <div class="fims-form-group">
          <label class="fims-form-label">Date From</label>
          <input type="date" id="rpt-from" class="fims-form-control">
        </div>
        <div class="fims-form-group">
          <label class="fims-form-label">Date To</label>
          <input type="date" id="rpt-to" class="fims-form-control">
        </div>
        <div class="fims-form-group">
          <label class="fims-form-label">Fund Classification</label>
          <select id="rpt-fund" class="fims-form-control">
            <option value="">All Funds</option>
            <option value="CORPORATE_RECEIPTS">Corporate Receipts</option>
            <option value="SUBSIDY_FUND">Subsidy Fund</option>
            <option value="TRUST_FUND">Trust Fund</option>
          </select>
        </div>
        <div class="fims-form-group">
          <label class="fims-form-label">Format</label>
          <select id="rpt-format" class="fims-form-control">
            <option value="PDF">PDF</option>
            <option value="EXCEL">Excel</option>
            <option value="CSV">CSV</option>
          </select>
        </div>
        <div class="fims-form-group" style="grid-column:span 2;display:flex;align-items:flex-end;">
          <button class="fims-btn fims-btn-primary" onclick="generateReport()"><i class="fas fa-file-export"></i> Generate Report</button>
        </div>
      </div>
    </div>

    <!-- Reports Log -->
    <div class="fims-card" style="margin-bottom:12px;">
      <div style="padding:10px 16px;border-bottom:1px solid var(--fims-border);">
        <div style="font-size:.84rem;font-weight:700;color:var(--fims-text-heading);">Generated Reports Log</div>
      </div>
      <div style="overflow-x:auto;">
        <table class="fims-table" id="tbl-rpt-log">
          <thead><tr><th>Report ID</th><th>Report Name</th><th>Type</th><th>Period</th><th>Date From</th><th>Date To</th><th>Format</th><th>Generated By</th><th>Status</th><th>Generated At</th></tr></thead>
          <tbody id="rpt-log-tbody"><tr><td colspan="10" class="fims-loading">Loading…</td></tr></tbody>
        </table>
      </div>
      <div style="display:flex;justify-content:space-between;align-items:center;padding:6px 16px;">
        <span id="rptlog-info" style="font-size:12px;color:var(--fims-muted)"></span>
        <div id="rptlog-pagination" style="display:flex;gap:4px;"></div>
      </div>
    </div>

    <!-- Portfolio Analytics -->
    <div class="fims-card" style="padding:16px;">
      <div style="font-size:.84rem;font-weight:700;color:var(--fims-text-heading);margin-bottom:12px;">Portfolio Analytics</div>
      <div style="display:grid;grid-template-columns:1fr 1fr;gap:14px;">
        <div>
          <div style="font-size:.78rem;font-weight:600;color:var(--fims-muted);margin-bottom:6px;">By Investment Type</div>
          <canvas id="inv-chart-port-type" height="180" style="width:100%;display:block;"></canvas>
        </div>
        <div>
          <div style="font-size:.78rem;font-weight:600;color:var(--fims-muted);margin-bottom:6px;">Monthly Interest Income</div>
          <canvas id="inv-chart-port-interest" height="180" style="width:100%;display:block;"></canvas>
        </div>
        <div>
          <div style="font-size:.78rem;font-weight:600;color:var(--fims-muted);margin-bottom:6px;">By Bank</div>
          <canvas id="inv-chart-port-bank" height="180" style="width:100%;display:block;"></canvas>
        </div>
        <div>
          <div style="font-size:.78rem;font-weight:600;color:var(--fims-muted);margin-bottom:6px;">By Maturity Bucket</div>
          <canvas id="inv-chart-port-maturity" height="180" style="width:100%;display:block;"></canvas>
        </div>
      </div>
    </div>
  </div>

</div><!-- /fims-wrap -->

<!-- ══════════════════════════════════════════════════════════════════════════ -->
<!-- MODALS                                                                    -->
<!-- ══════════════════════════════════════════════════════════════════════════ -->

<!-- New/Edit Placement Modal -->
<div id="inv-plac-modal" class="fims-modal-overlay" style="display:none;">
  <div class="fims-modal" style="max-width:720px;">
    <div class="fims-modal-header">
      <span id="inv-plac-modal-title">New Placement Request</span>
      <button class="fims-modal-close" onclick="closePlacementModal()">×</button>
    </div>
    <div class="fims-modal-body">
      <input type="hidden" id="fPlacId">
      <div class="fims-form-grid" style="grid-template-columns:1fr 1fr;gap:14px 16px;">
        <div class="fims-form-group">
          <label class="fims-form-label">Reference # <span class="fims-required">*</span></label>
          <input type="text" id="fPlacRefNo" class="fims-form-control" placeholder="Auto-generated" readonly style="background:var(--fims-surface-alt,#f3f4f6);">
        </div>
        <div class="fims-form-group">
          <label class="fims-form-label">Investment Type <span class="fims-required">*</span></label>
          <select id="fPlacType" class="fims-form-control" onchange="onPlacTypeChange()">
            <option value="TIME_DEPOSIT">Time Deposit</option>
            <option value="MONEY_MARKET">Money Market</option>
            <option value="TREASURY_BILL">Treasury Bill</option>
            <option value="BOND">Bond</option>
            <option value="OTHER">Other</option>
          </select>
          <input type="text" id="fPlacTypeOther" class="fims-form-control" placeholder="Specify investment type…" style="display:none;margin-top:6px;">
        </div>
        <div class="fims-form-group">
          <label class="fims-form-label">Bank Account <span class="fims-required">*</span></label>
          <select id="fPlacBank" class="fims-form-control" onchange="onPlacBankChange()"><option value="">-- Select Bank --</option></select>
          <div id="fPlacBalance" style="font-size:.72rem;color:var(--fims-muted);margin-top:4px;"></div>
        </div>
        <div class="fims-form-group">
          <label class="fims-form-label">Fund Classification <span class="fims-required">*</span></label>
          <select id="fPlacFund" class="fims-form-control">
            <option value="">-- Select --</option>
            <option value="CORPORATE_RECEIPTS">Corporate Receipts</option>
            <option value="SUBSIDY_FUND">Subsidy Fund</option>
            <option value="TRUST_FUND">Trust Fund</option>
          </select>
        </div>
        <div class="fims-form-group">
          <label class="fims-form-label">Proposed Name</label>
          <input type="text" id="fPlacProposed" class="fims-form-control" placeholder="Defaults to bank account name" oninput="this.dataset.userEdited='1'">
        </div>
        <div class="fims-form-group">
          <label class="fims-form-label">Fund Source</label>
          <select id="fPlacFundSrc" class="fims-form-control"><option value="">-- Select --</option></select>
        </div>
        <div class="fims-form-group">
          <label class="fims-form-label">Principal Amount <span class="fims-required">*</span></label>
          <input type="text" inputmode="decimal" id="fPlacPrincipal" class="fims-form-control" placeholder="0.00" oninput="formatCommaInput(this);checkPlacementCashWarning();">
        </div>
        <div class="fims-form-group">
          <label class="fims-form-label">Interest Rate (%) <span class="fims-required">*</span></label>
          <input type="number" id="fPlacRate" class="fims-form-control" min="0" step="0.0001" placeholder="0.0000">
        </div>
        <div class="fims-form-group">
          <label class="fims-form-label">Investment Term (Days)</label>
          <input type="number" id="fPlacTerm" class="fims-form-control" min="1" placeholder="e.g. 91" oninput="computeMaturityDate()">
        </div>
        <div class="fims-form-group">
          <label class="fims-form-label">Placement Date</label>
          <input type="date" id="fPlacDate" class="fims-form-control" onchange="computeMaturityDate()">
        </div>
        <div class="fims-form-group">
          <label class="fims-form-label">Maturity Date <span title="New placements: auto-computed from Placement Date + Investment Term, plus 1 day — rolled forward to the next business day if it falls on a weekend. Editable when editing an existing placement."><i class="fas fa-circle-info" style="font-size:.7rem;color:var(--fims-muted);"></i></span></label>
          <input type="date" id="fPlacMaturity" class="fims-form-control" readonly>
        </div>
        <div class="fims-form-group">
          <label class="fims-form-label">Status</label>
          <select id="fPlacStatus" class="fims-form-control">
            <option value="FOR_REVIEW">For Review</option>
            <option value="FOR_APPROVAL">For Approval</option>
            <option value="PENDING_PLACEMENT">Pending Placement</option>
            <option value="PENDING_CONFIRMATION">Pending Confirmation</option>
            <option value="CONFIRMED">Confirmed</option>
            <option value="ACTIVE">Active</option>
            <option value="MATURED">Matured</option>
            <option value="ROLLED_OVER">Rolled Over</option>
            <option value="WITHDRAWN">Withdrawn</option>
          </select>
        </div>
        <div class="fims-form-group">
          <label class="fims-form-label">Fiscal Year</label>
          <input type="text" id="fPlacFY" class="fims-form-control" placeholder="<?= $currentYear ?>">
        </div>
        <div class="fims-form-group" style="grid-column:span 2;">
          <label class="fims-form-label"><i class="fab fa-google-drive"></i> Document Link (Google Drive)</label>
          <input type="url" id="fPlacGdrive" class="fims-form-control" placeholder="https://drive.google.com/…">
        </div>
        <div class="fims-form-group" style="grid-column:span 2;">
          <label class="fims-form-label">Remarks</label>
          <textarea id="fPlacRemarks" class="fims-form-control" rows="2"></textarea>
        </div>
      </div>
      <div id="fPlacCashWarning" class="fims-alert fims-alert-warning" style="display:none;margin-top:12px;">
        <i class="fas fa-triangle-exclamation"></i> <span id="fPlacCashWarningText"></span>
      </div>
    </div>
    <div class="fims-modal-footer">
      <button class="fims-btn fims-btn-secondary" onclick="closePlacementModal()">Cancel</button>
      <button class="fims-btn fims-btn-primary" onclick="submitPlacement()"><i class="fas fa-save"></i> Save</button>
    </div>
  </div>
</div>

<!-- Log Interest Transaction Modal -->
<div id="inv-int-modal" class="fims-modal-overlay" style="display:none;">
  <div class="fims-modal" style="max-width:540px;">
    <div class="fims-modal-header">
      <span>Log Interest Transaction</span>
      <button class="fims-modal-close" onclick="closeInterestModal()">×</button>
    </div>
    <div class="fims-modal-body">
      <div class="fims-form-grid">
        <div class="fims-form-group" style="grid-column:span 2;">
          <label class="fims-form-label">Investment <span class="fims-required">*</span></label>
          <select id="fIntInvId" class="fims-form-control"><option value="">-- Select Investment --</option></select>
        </div>
        <div class="fims-form-group">
          <label class="fims-form-label">Transaction Date <span class="fims-required">*</span></label>
          <input type="date" id="fIntDate" class="fims-form-control">
        </div>
        <div class="fims-form-group">
          <label class="fims-form-label">Transaction Type <span class="fims-required">*</span></label>
          <select id="fIntType" class="fims-form-control">
            <option value="INTEREST">Interest</option>
            <option value="CREDIT_MEMO">Credit Memo</option>
            <option value="DEBIT_MEMO">Debit Memo</option>
            <option value="WITHHOLDING_TAX">Withholding Tax</option>
          </select>
        </div>
        <div class="fims-form-group">
          <label class="fims-form-label">Amount <span class="fims-required">*</span></label>
          <input type="number" id="fIntAmount" class="fims-form-control" min="0" step="0.01" placeholder="0.00">
        </div>
        <div class="fims-form-group">
          <label class="fims-form-label">Reference No</label>
          <input type="text" id="fIntRef" class="fims-form-control" placeholder="e.g. CM-2026-001">
        </div>
        <div class="fims-form-group" style="grid-column:span 2;">
          <label class="fims-form-label">Remarks</label>
          <textarea id="fIntRemarks" class="fims-form-control" rows="2"></textarea>
        </div>
      </div>
    </div>
    <div class="fims-modal-footer">
      <button class="fims-btn fims-btn-secondary" onclick="closeInterestModal()">Cancel</button>
      <button class="fims-btn fims-btn-primary" onclick="submitInterestLog()"><i class="fas fa-save"></i> Save</button>
    </div>
  </div>
</div>

<!-- Maturity Decision Modal -->
<div id="inv-mat-modal" class="fims-modal-overlay" style="display:none;">
  <div class="fims-modal" style="max-width:480px;">
    <div class="fims-modal-header">
      <span>Maturity Decision</span>
      <button class="fims-modal-close" onclick="closeMaturityModal()">×</button>
    </div>
    <div class="fims-modal-body">
      <input type="hidden" id="fMatId">
      <div style="margin-bottom:14px;padding:10px 14px;background:var(--afims-surface-subtle, #F4F7FA);border:1px solid var(--afims-primary-soft, #E6EBF6);border-radius:6px;font-size:.82rem;color:var(--afims-primary-text, #0035A9);">
        <strong>Investment:</strong> <span id="fMatRef">—</span>
      </div>
      <div class="fims-form-grid">
        <div class="fims-form-group" style="grid-column:span 2;">
          <label class="fims-form-label">Maturity Action <span class="fims-required">*</span></label>
          <select id="fMatAction" class="fims-form-control">
            <option value="ROLL_OVER">Roll Over</option>
            <option value="WITHDRAW">Withdraw</option>
            <option value="PARTIAL_ROLLOVER">Partial Roll Over</option>
            <option value="REINVEST">Reinvest in New Placement</option>
          </select>
        </div>
        <div class="fims-form-group" style="grid-column:span 2;">
          <label class="fims-form-label">Decision Remarks</label>
          <textarea id="fMatRemarks" class="fims-form-control" rows="3" placeholder="Notes on the maturity decision…"></textarea>
        </div>
      </div>
    </div>
    <div class="fims-modal-footer">
      <button class="fims-btn fims-btn-secondary" onclick="closeMaturityModal()">Cancel</button>
      <button class="fims-btn fims-btn-primary" onclick="submitMaturityDecision()"><i class="fas fa-check"></i> Confirm Decision</button>
    </div>
  </div>
</div>

<!-- Investment Proposal Modal -->
<div id="inv-proposal-modal" class="fims-modal-overlay" style="display:none;">
  <div class="fims-modal" style="max-width:480px;">
    <div class="fims-modal-header">
      <span>Generate Investment Proposal</span>
      <button class="fims-modal-close" onclick="closeProposalModal()">×</button>
    </div>
    <div class="fims-modal-body">
      <div style="margin-bottom:14px;padding:10px 14px;background:var(--afims-surface-subtle, #F4F7FA);border:1px solid var(--afims-primary-soft, #E6EBF6);border-radius:6px;font-size:.82rem;color:var(--afims-primary-text, #0035A9);">
        <strong>Account:</strong> <span id="fPropAccount">—</span><br>
        <strong>Identified Investible Amount:</strong> <span id="fPropInvestible">—</span>
      </div>
      <div class="fims-form-grid">
        <div class="fims-form-group" style="grid-column:span 2;">
          <label class="fims-form-label">Investment Amount <span class="fims-required">*</span></label>
          <input type="number" id="fPropAmount" class="fims-form-control" min="0" step="0.01" oninput="updateProposalEstimate()">
        </div>
        <div class="fims-form-group">
          <label class="fims-form-label">Investment Term / Tenor (days) <span class="fims-required">*</span></label>
          <input type="number" id="fPropTerm" class="fims-form-control" min="1" placeholder="e.g. 91" oninput="updateProposalEstimate()">
        </div>
        <div class="fims-form-group">
          <label class="fims-form-label">Interest Rate (% p.a.) <span class="fims-required">*</span></label>
          <input type="number" id="fPropRate" class="fims-form-control" min="0" step="0.0001" placeholder="0.0000" oninput="updateProposalEstimate()">
        </div>
        <div class="fims-form-group" style="grid-column:span 2;">
          <div style="padding:10px 14px;background:var(--afims-success-soft, #DBF2E5);border:1px solid var(--afims-success-soft-hover, #C4E9D4);border-radius:6px;font-size:.82rem;color:var(--afims-success-hover, #0C7539);">
            <strong>Estimated Gross Interest Income:</strong> <span id="fPropEstIncome">—</span>
            <div style="font-size:.7rem;color:var(--afims-success-hover, #0C7539);margin-top:2px;">Amount × Rate × (Term ÷ 365) — simple interest, estimate only.</div>
          </div>
        </div>
      </div>
    </div>
    <div class="fims-modal-footer">
      <button class="fims-btn fims-btn-secondary" onclick="closeProposalModal()">Cancel</button>
      <button class="fims-btn fims-btn-primary" onclick="submitInvestmentProposal()"><i class="fas fa-file-invoice-dollar"></i> Generate</button>
    </div>
  </div>
</div>

<!-- Investment Proposal Print Preview Modal -->
<div id="inv-proposal-print-modal" class="fims-modal-overlay" style="display:none;">
  <div class="fims-modal" style="max-width:720px;">
    <div class="fims-modal-header">
      <span>Dashboard-Generated Investment Proposal &mdash; Preview</span>
      <button class="fims-modal-close" onclick="closeProposalPrintModal()">×</button>
    </div>
    <div class="fims-modal-body" style="padding:0;background:#525659;">
      <iframe id="inv-proposal-print-frame" style="width:100%;height:72vh;border:none;display:block;background:#fff;"></iframe>
    </div>
    <div class="fims-modal-footer">
      <button class="fims-btn fims-btn-secondary" onclick="closeProposalPrintModal()">Close</button>
      <button class="fims-btn fims-btn-primary" onclick="printProposalDocument()"><i class="fas fa-print"></i> Print</button>
    </div>
  </div>
</div>

<!-- Advance Placement Status Modal -->
<div id="inv-advance-modal" class="fims-modal-overlay" style="display:none;">
  <div class="fims-modal" style="max-width:420px;">
    <div class="fims-modal-header">
      <span>Advance Placement Status</span>
      <button class="fims-modal-close" onclick="closeAdvanceModal()">×</button>
    </div>
    <div class="fims-modal-body">
      <input type="hidden" id="fAdvId">
      <input type="hidden" id="fAdvNextStatus">
      <div style="margin-bottom:14px;padding:10px 14px;background:var(--afims-surface-subtle, #F4F7FA);border:1px solid var(--afims-primary-soft, #E6EBF6);border-radius:6px;font-size:.82rem;color:var(--afims-primary-text, #0035A9);">
        <strong>Investment:</strong> <span id="advRef">—</span>
      </div>
      <div style="display:flex;align-items:center;justify-content:center;gap:12px;padding:8px 0 4px;">
        <span id="advFrom"></span>
        <i class="fas fa-arrow-right" style="color:var(--fims-muted);"></i>
        <span id="advTo"></span>
      </div>
      <div style="font-size:.78rem;color:var(--fims-muted);text-align:center;margin-top:6px;">This action cannot be undone from here.</div>
      <div id="fAdvCashWarning" class="fims-alert fims-alert-warning" style="display:none;margin-top:12px;">
        <i class="fas fa-triangle-exclamation"></i> <span id="fAdvCashWarningText"></span>
      </div>
    </div>
    <div class="fims-modal-footer">
      <button class="fims-btn fims-btn-secondary" onclick="closeAdvanceModal()">Cancel</button>
      <button class="fims-btn fims-btn-primary" onclick="confirmAdvanceStatus()"><i class="fas fa-check"></i> Advance</button>
    </div>
  </div>
</div>

<div id="inv-error-modal" class="fims-modal-overlay" style="display:none;">
  <div class="fims-modal" style="max-width:420px;">
    <div class="fims-modal-header">
      <span><i class="fas fa-triangle-exclamation" style="color:var(--fims-red-text,#991b1b);"></i> Error</span>
      <button class="fims-modal-close" onclick="closeErrorModal()">×</button>
    </div>
    <div class="fims-modal-body">
      <div id="inv-error-modal-text" style="font-size:.88rem;color:var(--fims-text-body);"></div>
    </div>
    <div class="fims-modal-footer">
      <button class="fims-btn fims-btn-primary" onclick="closeErrorModal()">OK</button>
    </div>
  </div>
</div>

<!-- Generic Yes/Cancel confirmation — reused by validateInterest()/rejectInterest()
     so neither action fires on a single click; same in-app-modal-over-
     window.confirm() convention as inv-advance-modal. -->
<div id="inv-confirm-modal" class="fims-modal-overlay" style="display:none;">
  <div class="fims-modal" style="max-width:420px;">
    <div class="fims-modal-header">
      <span><i class="fas fa-circle-question"></i> Confirm</span>
      <button class="fims-modal-close" onclick="closeConfirmModal()">×</button>
    </div>
    <div class="fims-modal-body">
      <div id="inv-confirm-modal-text" style="font-size:.88rem;color:var(--fims-text-body);"></div>
    </div>
    <div class="fims-modal-footer">
      <button class="fims-btn fims-btn-secondary" onclick="closeConfirmModal()">Cancel</button>
      <button class="fims-btn fims-btn-primary" id="btn-confirm-modal-yes" onclick="_confirmModalYes()">Yes</button>
    </div>
  </div>
</div>

<script>
(function(){
var _base = '<?php echo GetUrl("api"); ?>';
var _bankAccounts = [], _fundSources = [], _allInvestments = [];

var _pg = { sched:1, plac:1, placConf:1, intlog:1, rptlog:1 };
var _lim = 15;

/* ── Helpers ── */
function af(id){ return document.getElementById(id); }
// The textContent->innerHTML trick alone only escapes &<> (safe for a text
// node), not quotes — this is also used inside title="..." and onclick="..."
// attribute values, where an unescaped " breaks out of the attribute early
// and truncates it. Escaping quotes explicitly makes it attribute-safe too.
function _esc(s){
  var d=document.createElement('span');
  d.textContent=(s===null||s===undefined)?'':String(s);
  return d.innerHTML.replace(/"/g,'&quot;').replace(/'/g,'&#39;');
}
function peso(v){ return '₱'+parseFloat(v||0).toLocaleString('en-PH',{minimumFractionDigits:2,maximumFractionDigits:2}); }
function pesoK(v){
  var n=parseFloat(v||0);
  var abs=Math.abs(n), sign=n<0?'-':'';
  if(abs>=1e12) return sign+'₱'+(abs/1e12).toFixed(2)+'T';
  if(abs>=1e9)  return sign+'₱'+(abs/1e9).toFixed(2)+'B';
  if(abs>=1e6)  return sign+'₱'+(abs/1e6).toFixed(2)+'M';
  if(abs>=1e3)  return sign+'₱'+(abs/1e3).toFixed(1)+'K';
  return sign+'₱'+abs.toFixed(2);
}
function pct(v){ return parseFloat(v||0).toFixed(4)+'%'; }
function emptyRow(cols,msg){ return '<tr><td colspan="'+cols+'" style="text-align:center;color:var(--afims-text-disabled, #A9AAB8);padding:20px;">'+(msg||'No records found.')+'</td></tr>'; }

function statusBadge(s){
  var map={
    ACTIVE:'fims-badge-blue', MATURED:'fims-badge-green', ROLLED_OVER:'fims-badge-indigo',
    WITHDRAWN:'fims-badge-gray', FOR_REVIEW:'fims-badge-gray', FOR_APPROVAL:'fims-badge-amber',
    PENDING_PLACEMENT:'fims-badge-blue', PENDING_CONFIRMATION:'fims-badge-indigo',
    CONFIRMED:'fims-badge-green', VALIDATED:'fims-badge-green', PENDING:'fims-badge-amber',
    REJECTED:'fims-badge-red', COMPLETED:'fims-badge-green'
  };
  return '<span class="fims-badge '+(map[s]||'fims-badge-gray')+'">'+s.replace(/_/g,' ')+'</span>';
}

/* Terminal statuses are decisions already made on a matured placement — once an
   investment is rolled over, withdrawn, matured or still in the placement
   workflow, the maturity date no longer determines its display status. */
var TERMINAL_STATUSES=['MATURED','ROLLED_OVER','WITHDRAWN','FOR_REVIEW','FOR_APPROVAL','PENDING_PLACEMENT','PENDING_CONFIRMATION'];

/* Days remaining until maturity_date (today = day 0). Negative once past due. */
function daysToMaturity(maturityDate){
  if(!maturityDate) return null;
  var msPerDay=86400000;
  var today=new Date(); today.setHours(0,0,0,0);
  var mat=new Date(maturityDate+'T00:00:00');
  if(isNaN(mat.getTime())) return null;
  return Math.round((mat-today)/msPerDay);
}

/* Auto-corrects a stale ACTIVE status once the maturity date has passed —
   the schedule table shouldn't rely solely on a status field the backend may
   not have flipped yet. */
function autoStatus(status, maturityDate){
  var days=daysToMaturity(maturityDate);
  if(status==='ACTIVE' && days!==null && days<0) return 'MATURED';
  return status||'—';
}

/* Renders the Days Remaining cell with urgency coloring matching the
   Maturity Monitoring tab (≤7 red, ≤30 amber, else blue; past due / n/a gray). */
function daysRemainingCell(status, maturityDate){
  var days=daysToMaturity(maturityDate);
  if(days===null) return '<span class="fims-badge fims-badge-gray">—</span>';
  if(TERMINAL_STATUSES.indexOf(status)!==-1 && status!=='ACTIVE'){
    return '<span class="fims-badge fims-badge-gray">—</span>';
  }
  if(days<0) return '<span class="fims-badge fims-badge-gray">Past due</span>';
  var urgency=days<=7?'fims-badge-red':(days<=30?'fims-badge-amber':'fims-badge-blue');
  return '<span class="fims-badge '+urgency+'">'+days+' day'+(days===1?'':'s')+'</span>';
}

/* Small external-link button shown next to row actions when a placement has
   a Google Drive document link attached — opens in a new tab, nothing shown
   when there's no link on record. */
function gdriveLink(url){
  if(!url) return '';
  return ' <a href="'+url.replace(/"/g,'&quot;')+'" target="_blank" rel="noopener" class="fims-btn fims-btn-secondary" style="padding:2px 8px;font-size:.75rem;" title="Open documents"><i class="fab fa-google-drive"></i></a>';
}

function apiFetch(url, params){
  var qs = params ? '?'+new URLSearchParams(params).toString() : '';
  return fetch(_base+url+qs, {headers:{'Authorization':'Bearer '+(ew.API_JWT_TOKEN||'')}}).then(function(r){return r.json();});
}

function apiPost(url, body, method){
  return fetch(_base+url, {
    method: method||'POST',
    headers:{'Content-Type':'application/json','Authorization':'Bearer '+(ew.API_JWT_TOKEN||'')},
    body: JSON.stringify(body)
  }).then(function(r){return r.json();});
}

function _moveDtControls(tableId, infoHolderId, pageHolderId) {
  var table = af(tableId);
  if (!table) return;
  var wrap = table.closest('.dataTables_wrapper');
  if (!wrap) return;
  var infoHolder = af(infoHolderId);
  var pageHolder = af(pageHolderId);
  var info = wrap.querySelector('.dataTables_info');
  var page = wrap.querySelector('.dataTables_paginate');
  if (infoHolder && info) { infoHolder.innerHTML = ''; infoHolder.appendChild(info); }
  if (pageHolder && page) { pageHolder.innerHTML = ''; pageHolder.appendChild(page); }
}


/* ══════════════════════════════════════════════════════════════════════════ */
/* TAB SWITCHING                                                              */
/* ══════════════════════════════════════════════════════════════════════════ */
var _tabLoaded = {};
function switchTab(name){
  document.querySelectorAll('.invm-panel').forEach(function(p){p.style.display='none';});
  document.querySelectorAll('.invm-tab').forEach(function(b){b.classList.remove('active');});
  af('invm-panel-'+name).style.display='';
  document.querySelector('.invm-tab[data-tab="'+name+'"]').classList.add('active');
  if(!_tabLoaded[name]){
    _tabLoaded[name]=true;
    if(name==='dashboard') loadDashboard();
    else if(name==='placement') loadPlacementTab();
    else if(name==='interest') loadInterestTab();
    else if(name==='maturity') loadMaturityTab();
    else if(name==='forecast') loadForecast();
    else if(name==='reports') loadReportsTab();
  }
}

document.querySelectorAll('.invm-tab').forEach(function(btn){
  btn.addEventListener('click',function(){switchTab(btn.dataset.tab);});
});

/* ══════════════════════════════════════════════════════════════════════════ */
/* CANVAS CHART HELPERS                                                       */
/* ══════════════════════════════════════════════════════════════════════════ */
/* Series colors in palette order (blue, orange, green, yellow, pink, violet); the
   hex values below are only keys - chartColor() swaps them for palette tokens. */
var CHART_COLORS = ['#3b82f6','#f97316','#22c55e','#f59e0b','#ec4899','#8b5cf6'];

/* AFIMS chart palette (custom.css --afims-chart-*): the chart code below uses
   fixed hex colors, so they are mapped by role to palette tokens when drawing
   (green stays green, red stays red, greys become grid/axis/text). Tokens are
   read at draw time, so dark mode gets its own values. */
var CHART_TOKEN = {
  '#3b82f6':'--afims-chart-1', '#6366f1':'--afims-chart-1',
  '#f97316':'--afims-chart-2',
  '#22c55e':'--afims-chart-3', '#15803d':'--afims-chart-3', '#14b8a6':'--afims-chart-3',
  '#f59e0b':'--afims-chart-4', '#eab308':'--afims-chart-4',
  '#ec4899':'--afims-chart-5',
  '#8b5cf6':'--afims-chart-6',
  '#ef4444':'--afims-danger',
  '#e5e7eb':'--afims-chart-grid',
  '#9ca3af':'--afims-chart-axis', '#6b7280':'--afims-chart-axis',
  '#374151':'--afims-text',
  '#ffffff':'--afims-surface'
};
var _chartTokenCache = {};
function chartToken(name){
  if(_chartTokenCache[name]) return _chartTokenCache[name];
  var probe=document.createElement('span');
  probe.style.color='var('+name+')'; probe.style.display='none';
  document.body.appendChild(probe);
  var m=getComputedStyle(probe).color.match(/\d+(\.\d+)?/g);
  probe.remove();
  if(!m) return null;
  var hex='#'+m.slice(0,3).map(function(n){return ('0'+Math.round(+n).toString(16)).slice(-2);}).join('');
  return (_chartTokenCache[name]=hex);
}
function chartColor(v){
  var m=/^#([0-9a-f]{3}|[0-9a-f]{6})([0-9a-f]{2})?$/i.exec(String(v||''));
  if(!m) return v;
  var base=m[1].toLowerCase();
  if(base.length===3) base=base.replace(/(.)/g,'$1$1');
  var token=CHART_TOKEN['#'+base], hex=token&&chartToken(token);
  return hex ? hex+(m[2]||'') : v;   /* keeps a hex alpha suffix like color+'22' */
}
/* Context adapter: palette colors and IBM Plex Sans for every draw call */
function themeChartContext(ctx){
  if(ctx._afimsTheme) return;
  ctx._afimsTheme=true;
  var proto=CanvasRenderingContext2D.prototype;
  [['fillStyle',chartColor],['strokeStyle',chartColor],
   ['font',function(f){return String(f).replace('system-ui','"IBM Plex Sans", sans-serif')
      .replace(/\b([0-9]|10)px/,'11px');}]   /* no chart text below 11px */
  ].forEach(function(p){
    var d=Object.getOwnPropertyDescriptor(proto,p[0]);
    Object.defineProperty(ctx,p[0],{configurable:true,
      get:function(){return d.get.call(ctx);},
      set:function(v){d.set.call(ctx,p[1](v));}});
  });
}

/* Sizes the canvas to its box and the screen's pixel density (sharp text on
   HiDPI screens). Drawing code works in CSS pixels: canvas._w / canvas._h. */
function initCanvas(id){
  var el=af(id); if(!el) return null;
  var w=el.getBoundingClientRect().width||el.parentElement.getBoundingClientRect().width||600;
  if(!el.dataset.h) el.dataset.h=el.getAttribute('height')||200;
  var h=parseInt(el.dataset.h,10)||200, dpr=window.devicePixelRatio||1;
  el._w=Math.floor(w); el._h=h;
  el.style.height=h+'px';
  el.width=Math.floor(w*dpr); el.height=Math.floor(h*dpr);
  var ctx=el.getContext('2d');
  themeChartContext(ctx);
  ctx.setTransform(dpr,0,0,dpr,0,0);
  return el;
}

/* Axis top rounded up so the gridline steps are round (1, 2, 2.5, 5 x 10^n) */
function niceAxisMax(max, steps){
  steps=steps||4;
  if(!max||max<=0) return 1;
  var raw=max/steps, mag=Math.pow(10,Math.floor(Math.log10(raw))), f=raw/mag;
  var step=(f<=1?1:f<=2?2:f<=2.5?2.5:f<=5?5:10)*mag;
  return step*steps;
}
function formatAxis(v){
  return formatShort(v).replace(/\.0(?=[KMB])/,'');
}

function drawBar(id, labels, values, opts){
  var canvas=initCanvas(id); if(!canvas) return;
  var ctx=canvas.getContext('2d');
  var W=canvas._w, H=canvas._h;
  ctx.clearRect(0,0,W,H);
  if(!labels||!labels.length||!values||!values.length) return;
  if(typeof opts==="string") opts={colors:opts};   /* callers pass a single color */
  opts=opts||{};
  /* rotate labels when many bars to avoid overlap */
  var rotate = labels.length > 5;
  var maxLabelChars = rotate ? 16 : 10;
  var pad={top:20,right:10,bottom: rotate ? 72 : 40,left:55};
  var cW=W-pad.left-pad.right, cH=H-pad.top-pad.bottom;
  var colors=opts.colors||CHART_COLORS;
  var max=Math.max.apply(null,values.map(function(v){return Math.abs(v);}));
  max=niceAxisMax(max);
  var barW=Math.max(4,(cW/values.length)*0.6), gap=(cW/values.length);
  /* gridlines */
  ctx.strokeStyle='#e5e7eb'; ctx.lineWidth=1;
  for(var i=0;i<=4;i++){
    var y=pad.top+cH*(1-i/4);
    ctx.beginPath(); ctx.moveTo(pad.left,y); ctx.lineTo(W-pad.right,y); ctx.stroke();
    ctx.fillStyle='#9ca3af'; ctx.font='10px system-ui'; ctx.textAlign='right';
    ctx.fillText(formatAxis(max*i/4),pad.left-4,y+4);
  }
  /* bars — enforce a minimum visible height for any non-zero value, so a
     small amount (e.g. hundreds) next to a much larger one (e.g. billions)
     doesn't scale down to an invisible sliver */
  values.forEach(function(v,i){
    var x=pad.left+gap*i+(gap-barW)/2;
    var barH=Math.abs(v)/max*cH;
    if(v && barH<3) barH=3;
    var y=pad.top+cH-barH;
    ctx.fillStyle=Array.isArray(colors)?colors[i%colors.length]:colors;
    ctx.fillRect(x,y,barW,barH);
  });
  /* x-labels */
  ctx.fillStyle='#6b7280'; ctx.font='9px system-ui';
  labels.forEach(function(l,i){
    var x=pad.left+gap*i+gap/2;
    var lbl=String(l);
    if(!rotate){ while(lbl.length>1 && ctx.measureText(lbl).width>gap-8) lbl=lbl.slice(0,-1); if(lbl!==String(l)) lbl=lbl.slice(0,-1)+"…"; }
    else lbl=lbl.substring(0,maxLabelChars)+(lbl.length>maxLabelChars?"…":"");
    if(rotate){
      ctx.save();
      ctx.translate(x, pad.top+cH+6);
      ctx.rotate(-Math.PI/4);
      ctx.textAlign='right';
      ctx.fillText(lbl,0,0);
      ctx.restore();
    } else {
      ctx.textAlign='center';
      ctx.fillText(lbl,x,H-pad.bottom+14);
    }
  });
}

/* Diverging (butterfly) bar chart — positive series drawn as bars rising
   above a zero baseline, negative series as mirrored bars hanging below it.
   Used for Inflow (up) vs Outflow (upside-down) time series. */
function drawDivergingBar(id, labels, posValues, negValues, opts){
  var canvas=initCanvas(id); if(!canvas) return;
  var ctx=canvas.getContext('2d');
  var W=canvas._w, H=canvas._h;
  ctx.clearRect(0,0,W,H);
  if(!labels||!labels.length) return;
  opts=opts||{};
  posValues=posValues||[]; negValues=negValues||[];
  var posColor=opts.posColor||'#22c55e', negColor=opts.negColor||'#ef4444';
  var posLabel=opts.posLabel||'Inflow', negLabel=opts.negLabel||'Outflow';
  var rotate = labels.length > 5;
  var maxLabelChars = rotate ? 16 : 10;
  var pad={top:26,right:10,bottom: rotate ? 72 : 40,left:60};
  var cW=W-pad.left-pad.right, cH=H-pad.top-pad.bottom;
  var allAbs=posValues.concat(negValues).map(function(v){return Math.abs(v||0);});
  var max=Math.max.apply(null,allAbs.length?allAbs:[0]);
  max=niceAxisMax(max,2);   /* 2 steps each side: 9 labels do not fit in 200px */
  var midY=pad.top+cH/2, halfH=cH/2;
  var barW=Math.max(4,(cW/labels.length)*0.6), gap=(cW/labels.length);
  /* gridlines, mirrored above/below the zero line */
  ctx.strokeStyle='#e5e7eb'; ctx.lineWidth=1;
  for(var i=-2;i<=2;i++){
    if(i===0) continue;
    var y=midY-(i/2)*halfH;
    ctx.beginPath(); ctx.moveTo(pad.left,y); ctx.lineTo(W-pad.right,y); ctx.stroke();
    ctx.fillStyle='#9ca3af'; ctx.font='10px system-ui'; ctx.textAlign='right';
    ctx.fillText(formatAxis(Math.abs(max*i/2)),pad.left-4,y+4);
  }
  /* zero baseline, emphasized */
  ctx.strokeStyle='#9ca3af'; ctx.lineWidth=1.5;
  ctx.beginPath(); ctx.moveTo(pad.left,midY); ctx.lineTo(W-pad.right,midY); ctx.stroke();
  ctx.fillStyle='#6b7280'; ctx.font='10px system-ui'; ctx.textAlign='right';
  ctx.fillText('₱0',pad.left-4,midY+4);
  /* bars — enforce a minimum visible height for any non-zero value (see
     drawBar for why: a small value next to a much larger one on the same
     scale would otherwise round down to an invisible sliver) */
  var projFrom = (typeof opts.projectionFrom==='number') ? opts.projectionFrom : null;
  labels.forEach(function(l,i){
    var x=pad.left+gap*i+(gap-barW)/2;
    var pv=posValues[i]||0, nv=Math.abs(negValues[i]||0);
    var posH=pv/max*halfH, negH=nv/max*halfH;
    if(pv && posH<3) posH=3;
    if(nv && negH<3) negH=3;
    var isProj = projFrom!=null && i>=projFrom;
    ctx.save();
    if(isProj) ctx.globalAlpha=0.45;
    ctx.fillStyle=posColor; ctx.fillRect(x,midY-posH,barW,posH);
    ctx.fillStyle=negColor; ctx.fillRect(x,midY,barW,negH);
    ctx.restore();
    if(isProj){
      ctx.strokeStyle='#6b7280'; ctx.lineWidth=1; ctx.setLineDash([3,2]);
      ctx.strokeRect(x,midY-posH,barW,posH);
      ctx.strokeRect(x,midY,barW,negH);
      ctx.setLineDash([]);
    }
  });
  /* x-labels */
  ctx.fillStyle='#6b7280'; ctx.font='9px system-ui';
  labels.forEach(function(l,i){
    var x=pad.left+gap*i+gap/2;
    var lbl=String(l).substring(0,maxLabelChars)+(String(l).length>maxLabelChars?'…':'');
    if(rotate){
      ctx.save();
      ctx.translate(x, pad.top+cH+6);
      ctx.rotate(-Math.PI/4);
      ctx.textAlign='right';
      ctx.fillText(lbl,0,0);
      ctx.restore();
    } else {
      ctx.textAlign='center';
      ctx.fillText(lbl,x,H-pad.bottom+14);
    }
  });
  /* legend */
  ctx.font='10px system-ui'; ctx.textAlign='left';
  ctx.fillStyle=posColor; ctx.fillRect(pad.left,4,10,10);
  ctx.fillStyle='#374151'; ctx.fillText(posLabel,pad.left+14,13);
  var w1=ctx.measureText(posLabel).width;
  ctx.fillStyle=negColor; ctx.fillRect(pad.left+30+w1,4,10,10);
  ctx.fillStyle='#374151'; ctx.fillText(negLabel,pad.left+44+w1,13);
  if(projFrom!=null && projFrom<labels.length){
    var w2=ctx.measureText(negLabel).width;
    var lx2=pad.left+58+w1+w2;
    ctx.save(); ctx.globalAlpha=0.45; ctx.fillStyle='#6b7280'; ctx.fillRect(lx2,4,10,10); ctx.restore();
    ctx.strokeStyle='#6b7280'; ctx.setLineDash([3,2]); ctx.lineWidth=1; ctx.strokeRect(lx2,4,10,10); ctx.setLineDash([]);
    ctx.fillStyle='#374151'; ctx.fillText('Projected',lx2+14,13);
  }
}

function drawLine(id, labels, datasets, opts){
  var canvas=initCanvas(id); if(!canvas) return;
  var ctx=canvas.getContext('2d');
  var W=canvas._w, H=canvas._h;
  ctx.clearRect(0,0,W,H);
  if(!labels||!labels.length||!datasets||!datasets.length) return;
  opts=opts||{};
  var pad={top:20,right:20,bottom:40,left:55};
  var cW=W-pad.left-pad.right, cH=H-pad.top-pad.bottom;
  var allVals=[].concat.apply([],datasets.map(function(d){return d.data;}));
  var max=Math.max.apply(null,allVals.map(function(v){return Math.abs(v||0);})||[1])||1;
  max=niceAxisMax(max);
  var n=labels.length; if(n<2) n=2;
  var xStep=function(i){return n<=1?cW/2:(i/(n-1))*cW;};
  /* gridlines */
  ctx.strokeStyle='#e5e7eb'; ctx.lineWidth=1;
  for(var i=0;i<=4;i++){
    var y=pad.top+cH*(1-i/4);
    ctx.beginPath(); ctx.moveTo(pad.left,y); ctx.lineTo(W-pad.right,y); ctx.stroke();
    ctx.fillStyle='#9ca3af'; ctx.font='10px system-ui'; ctx.textAlign='right';
    ctx.fillText(formatAxis(max*i/4),pad.left-4,y+4);
  }
  /* datasets — a dataset may carry projectionFrom: the index of the last
     ACTUAL point. Everything after it is rendered as a dashed/hollow
     forecast segment appended to the end of the series. */
  var hasProjection=false;
  datasets.forEach(function(ds,di){
    var color=ds.color||CHART_COLORS[di%CHART_COLORS.length];
    var pf=(typeof ds.projectionFrom==='number')?ds.projectionFrom:null;
    if(pf!=null && pf<ds.data.length-1) hasProjection=true;
    /* area fill (actual portion only — forecast is left unfilled so it reads as provisional) */
    if(ds.fill){
      var fillEnd = pf!=null ? pf : ds.data.length-1;
      ctx.beginPath();
      ds.data.forEach(function(v,i){
        if(i>fillEnd) return;
        var x=pad.left+xStep(i), y=pad.top+cH*(1-v/max);
        i===0?ctx.moveTo(x,y):ctx.lineTo(x,y);
      });
      ctx.lineTo(pad.left+xStep(fillEnd),pad.top+cH); ctx.lineTo(pad.left,pad.top+cH); ctx.closePath();
      ctx.fillStyle=color+'22'; ctx.fill();
    }
    /* actual line (solid) */
    ctx.beginPath(); ctx.strokeStyle=color; ctx.lineWidth=2; ctx.setLineDash([]);
    ds.data.forEach(function(v,i){
      if(pf!=null && i>pf) return;
      var x=pad.left+xStep(i), y=pad.top+cH*(1-v/max);
      i===0?ctx.moveTo(x,y):ctx.lineTo(x,y);
    });
    ctx.stroke();
    /* projected line (dashed), continuing from the last actual point */
    if(pf!=null && pf<ds.data.length-1){
      ctx.beginPath(); ctx.strokeStyle=color; ctx.lineWidth=2; ctx.setLineDash([5,4]);
      ds.data.forEach(function(v,i){
        if(i<pf) return;
        var x=pad.left+xStep(i), y=pad.top+cH*(1-v/max);
        i===pf?ctx.moveTo(x,y):ctx.lineTo(x,y);
      });
      ctx.stroke(); ctx.setLineDash([]);
    }
    /* dots — solid fill for actual, hollow for projected */
    ds.data.forEach(function(v,i){
      var x=pad.left+xStep(i), y=pad.top+cH*(1-v/max);
      var isProj = pf!=null && i>pf;
      ctx.beginPath(); ctx.arc(x,y,3,0,Math.PI*2);
      if(isProj){ ctx.fillStyle='#fff'; ctx.fill(); ctx.strokeStyle=color; ctx.lineWidth=1.5; ctx.stroke(); }
      else { ctx.fillStyle=color; ctx.fill(); }
    });
  });
  /* x-labels */
  ctx.fillStyle='#6b7280'; ctx.font='9px system-ui'; ctx.textAlign='center';
  labels.forEach(function(l,i){
    ctx.fillText(String(l).substring(0,8),pad.left+xStep(i),H-pad.bottom+14);
  });
  /* legend — series names (when more than one) + actual/projected marker */
  var lx=pad.left, ly=8;
  if(datasets.length>1){
    datasets.forEach(function(ds,di){
      var color=ds.color||CHART_COLORS[di%CHART_COLORS.length];
      ctx.fillStyle=color; ctx.fillRect(lx,ly-6,12,8);
      ctx.fillStyle='#374151'; ctx.font='9px system-ui'; ctx.textAlign='left';
      ctx.fillText(ds.label||'',lx+15,ly+1); lx+=ctx.measureText(ds.label||'').width+35;
    });
  }
  if(hasProjection){
    ctx.strokeStyle='#6b7280'; ctx.lineWidth=2; ctx.setLineDash([5,4]);
    ctx.beginPath(); ctx.moveTo(lx,ly-2); ctx.lineTo(lx+16,ly-2); ctx.stroke();
    ctx.setLineDash([]);
    ctx.fillStyle='#374151'; ctx.font='9px system-ui'; ctx.textAlign='left';
    ctx.fillText('Projected',lx+20,ly+1);
  }
}

function drawDonut(id, labels, values, colors){
  var canvas=initCanvas(id); if(!canvas) return;
  var ctx=canvas.getContext('2d');
  var W=canvas._w, H=canvas._h;
  ctx.clearRect(0,0,W,H);
  if(!labels||!labels.length||!values||!values.length) return;
  colors=colors||CHART_COLORS;
  var total=values.reduce(function(a,b){return a+(b||0);},0); if(!total) return;
  /* largest 6 slices + "Other" */
  var items=labels.map(function(l,i){return {label:String(l), value:values[i]||0, color:colors[i%colors.length]};})
    .sort(function(a,b){return b.value-a.value;});
  if(items.length>7){
    var rest=items.slice(6).reduce(function(a,b){return a+b.value;},0);
    items=items.slice(0,6).concat([{label:'Other', value:rest, color:chartToken('--afims-chart-other')||'#C3C5D1'}]);
  }
  /* legend on the right, sized to its text (up to 55% of the width); donut fills the rest */
  ctx.font='12px system-ui';
  var rowH=20, pctW=ctx.measureText('100%').width;
  var labelW=Math.max.apply(null,items.map(function(it){return ctx.measureText(it.label).width;}));
  var legendW=Math.min(W*0.55, 12+8+labelW+12+pctW);
  var donutW=W-legendW-16;
  var cx=donutW/2, cy=H/2, r=Math.max(20,Math.min(donutW/2,H/2)-8), innerR=r*0.62;
  var start=-Math.PI/2;
  items.forEach(function(it){
    var slice=(it.value/total)*Math.PI*2;
    ctx.beginPath(); ctx.arc(cx,cy,r,start,start+slice); ctx.arc(cx,cy,innerR,start+slice,start,true);
    ctx.closePath(); ctx.fillStyle=it.color; ctx.fill();
    ctx.lineWidth=2; ctx.strokeStyle='#ffffff'; ctx.stroke();   /* surface-colored gap between slices */
    start+=slice;
  });
  /* total in the center */
  ctx.textAlign='center';
  ctx.fillStyle='#374151'; ctx.font='600 15px "Geist", "IBM Plex Sans", sans-serif';
  ctx.fillText(formatShort(total),cx,cy+3);
  ctx.fillStyle='#6b7280'; ctx.font='11px system-ui';
  ctx.fillText('total',cx,cy+18);
  /* legend: swatch, name (ellipsis when too long), share right-aligned */
  var lx=W-legendW, ly=Math.max(8,cy-items.length*rowH/2);
  var nameMax=legendW-12-8-12-pctW;
  items.forEach(function(it,i){
    var y=ly+i*rowH;
    ctx.fillStyle=it.color; ctx.beginPath(); ctx.arc(lx+5,y+7,5,0,Math.PI*2); ctx.fill();
    ctx.font='12px system-ui'; ctx.textAlign='left'; ctx.fillStyle='#374151';
    var name=it.label;
    if(ctx.measureText(name).width>nameMax){
      while(name.length>1 && ctx.measureText(name+'…').width>nameMax) name=name.slice(0,-1);
      name+='…';
    }
    ctx.fillText(name,lx+18,y+11);
    ctx.textAlign='right'; ctx.fillStyle='#6b7280';
    ctx.fillText(Math.round(it.value/total*100)+'%',W-2,y+11);
  });
}

/* ── Simple linear-trend projection for time series charts ──────────────
   Least-squares fit over the historical points, extrapolated n periods
   forward. Used to append a forecast segment to the end of a chart. */
function linearProjection(values, n){
  var m=values.length;
  if(!m) return [];
  if(m<2){
    var v0=values[0]||0, flat=[]; for(var i=0;i<n;i++) flat.push(v0); return flat;
  }
  var sumX=0,sumY=0,sumXY=0,sumXX=0;
  values.forEach(function(v,i){ v=v||0; sumX+=i; sumY+=v; sumXY+=i*v; sumXX+=i*i; });
  var denom=(m*sumXX-sumX*sumX);
  var slope = denom ? (m*sumXY-sumX*sumY)/denom : 0;
  var intercept=(sumY-slope*sumX)/m;
  var out=[];
  for(var j=0;j<n;j++){ var x=m+j; out.push(intercept+slope*x); }
  return out;
}

/* Extends "YYYY-MM" style period labels n months forward, marking each
   as projected; falls back to "P+n" if the label isn't that shape. */
function projectPeriodLabels(labels, n){
  var out=[];
  var last=labels&&labels.length?String(labels[labels.length-1]):'';
  var m=/^(\d{4})-(\d{2})$/.exec(last);
  if(m){
    var y=parseInt(m[1],10), mo=parseInt(m[2],10);
    for(var i=1;i<=n;i++){
      mo++; if(mo>12){ mo=1; y++; }
      out.push(y+'-'+('0'+mo).slice(-2)+'*');
    }
  } else {
    for(var i=1;i<=n;i++) out.push('Proj.'+i);
  }
  return out;
}

function formatShort(v){
  v=parseFloat(v||0);
  if(Math.abs(v)>=1e9) return '₱'+(v/1e9).toFixed(1)+'B';
  if(Math.abs(v)>=1e6) return '₱'+(v/1e6).toFixed(1)+'M';
  if(Math.abs(v)>=1e3) return '₱'+(v/1e3).toFixed(0)+'K';
  return '₱'+v.toFixed(0);
}

function stdDev(arr){
  var n=arr?arr.length:0; if(n<2) return 0;
  var mean=arr.reduce(function(a,b){return a+(b||0);},0)/n;
  var variance=arr.reduce(function(a,b){return a+Math.pow((b||0)-mean,2);},0)/n;
  return Math.sqrt(variance);
}

/* Peso-axis label: always expressed in millions (2 decimals), so every
   gridline on a chart uses the same unit instead of switching between
   k/M/B depending on magnitude. */
function formatNorm(v){
  v=v||0;
  var sign=v<0?'-':'';
  return sign+(Math.abs(v)/1e6).toFixed(2)+'M';
}

/* Vertical axis title, rotated, running along the chart's left edge. */
function drawAxisTitle(ctx,text,padTop,cH){
  ctx.save();
  ctx.translate(11,padTop+cH/2);
  ctx.rotate(-Math.PI/2);
  ctx.textAlign='center';
  ctx.fillStyle='#374151';
  ctx.font='10px system-ui';
  ctx.fillText(text,0,0);
  ctx.restore();
}

/* Fills a clipped rectangle with 45° diagonal hatch lines — used to mark
   "projected" regions of a chart as distinct from actual/historical fills. */
function hatchRect(ctx,x,y,w,h,color){
  if(w<=0||h<=0) return;
  ctx.save();
  ctx.beginPath(); ctx.rect(x,y,w,h); ctx.clip();
  ctx.strokeStyle=color; ctx.lineWidth=1;
  var step=6;
  for(var d=-h; d<w; d+=step){
    ctx.beginPath(); ctx.moveTo(x+d,y+h); ctx.lineTo(x+d+h,y); ctx.stroke();
  }
  ctx.restore();
}

/* ── Closing Balance panel: historical/projected line + investable-vs-
   reserved split for the projected periods ─────────────────────────────
   balArr:   full series (historical followed by projected values)
   projFrom: index of the LAST actual (historical) point
   floorVal: min_balance (investable floor) — pass null/undefined to skip
             the investable/reserved split and just draw the line          */
function drawBalanceForecast(id, labels, balArr, projFrom, floorVal, opts){
  var canvas=initCanvas(id); if(!canvas) return;
  var ctx=canvas.getContext('2d');
  var W=canvas._w, H=canvas._h;
  ctx.clearRect(0,0,W,H);
  if(!labels||!labels.length||!balArr||!balArr.length) return;
  opts=opts||{};
  var lineColor=opts.lineColor||'#15803d', reservedColor=opts.reservedColor||'#22c55e',
      investableColor=opts.investableColor||'#f59e0b', floorColor=opts.floorColor||'#eab308';
  var pad={top:34,right:16,bottom:18,left:86};
  var cW=W-pad.left-pad.right, cH=H-pad.top-pad.bottom;
  var hasFloor = floorVal!=null;
  var allVals=balArr.concat(hasFloor?[floorVal]:[]).map(function(v){return v||0;});
  // Zoom the y-axis to this series' own min/max (+10% padding) instead of
  // always anchoring at 0 — a 0-based axis flattens a line that only moves
  // between, say, 15M-20M into an unreadable sliver when the chart height
  // has to also accommodate a much larger value elsewhere on the page.
  var rawMin=Math.min.apply(null,allVals), rawMax=Math.max.apply(null,allVals);
  var range=rawMax-rawMin;
  var padAmt=range>0?range*0.1:(Math.abs(rawMax)*0.1||1);
  // Balances are never negative — pad downward but never below 0, even when
  // that makes the bottom padding thinner than the top's.
  var minVal=Math.max(0,rawMin-padAmt), maxVal=rawMax+padAmt;
  var span=(maxVal-minVal)||1;
  var n=labels.length; var xStep=function(i){return n<=1?cW/2:(i/(n-1))*cW;};
  var yFor=function(v){return pad.top+cH*(1-((v||0)-minVal)/span);};

  /* gridlines */
  ctx.strokeStyle='#e5e7eb'; ctx.lineWidth=1;
  for(var g=0;g<=4;g++){
    var gy=pad.top+cH*(1-g/4);
    ctx.beginPath(); ctx.moveTo(pad.left,gy); ctx.lineTo(W-pad.right,gy); ctx.stroke();
    ctx.fillStyle='#9ca3af'; ctx.font='10px system-ui'; ctx.textAlign='right';
    ctx.fillText(formatNorm(minVal+span*g/4),pad.left-4,gy+4);
  }
  drawAxisTitle(ctx,'Balance (₱)',pad.top,cH);

  /* historical area fill (plain, under the solid line only) */
  ctx.beginPath();
  for(var i=0;i<=projFrom;i++){
    var x=pad.left+xStep(i), y=yFor(balArr[i]);
    i===0?ctx.moveTo(x,y):ctx.lineTo(x,y);
  }
  ctx.lineTo(pad.left+xStep(projFrom),pad.top+cH); ctx.lineTo(pad.left,pad.top+cH); ctx.closePath();
  ctx.fillStyle=reservedColor+'26'; ctx.fill();

  /* projected window: one continuous reserved(hatched)/investable(solid)
     region spanning the whole forecast range, split at the floor — rather
     than a bar per projected point, so it reads as a single shaded block */
  if(projFrom<n-1){
    var floorY=hasFloor?yFor(floorVal):pad.top+cH;
    var xStart=pad.left+xStep(projFrom), xEnd=pad.left+xStep(n-1);

    /* reserved (non-investable): hatched rect from the baseline up to the floor */
    hatchRect(ctx,xStart,floorY,xEnd-xStart,(pad.top+cH)-floorY,reservedColor);
    ctx.strokeStyle=reservedColor+'55'; ctx.lineWidth=1; ctx.strokeRect(xStart,floorY,xEnd-xStart,(pad.top+cH)-floorY);

    /* investable amount: solid area between the floor and the projected
       balance curve (zero-height wherever the projection dips at/below floor) */
    ctx.beginPath(); ctx.moveTo(xStart,floorY);
    for(var pi=projFrom; pi<n; pi++){
      var px=pad.left+xStep(pi), py=Math.min(yFor(balArr[pi]),floorY);
      ctx.lineTo(px,py);
    }
    ctx.lineTo(xEnd,floorY); ctx.closePath();
    ctx.fillStyle=investableColor; ctx.fill();

    /* investable floor — dashed, spans only the projected window */
    if(hasFloor){
      ctx.strokeStyle=floorColor; ctx.lineWidth=1.5; ctx.setLineDash([6,4]);
      ctx.beginPath(); ctx.moveTo(xStart,floorY); ctx.lineTo(xEnd,floorY); ctx.stroke();
      ctx.setLineDash([]);
    }
  }

  /* "today" separator between historical and projected */
  if(projFrom<n-1){
    var sepX=pad.left+xStep(projFrom);
    ctx.strokeStyle='#9ca3af'; ctx.lineWidth=1; ctx.setLineDash([3,3]);
    ctx.beginPath(); ctx.moveTo(sepX,pad.top); ctx.lineTo(sepX,pad.top+cH); ctx.stroke();
    ctx.setLineDash([]);
  }

  /* closing balance line — solid (historical) then dashed (projected) */
  ctx.beginPath(); ctx.strokeStyle=lineColor; ctx.lineWidth=2; ctx.setLineDash([]);
  for(var hi=0;hi<=projFrom;hi++){
    var hx=pad.left+xStep(hi), hy=yFor(balArr[hi]);
    hi===0?ctx.moveTo(hx,hy):ctx.lineTo(hx,hy);
  }
  ctx.stroke();
  if(projFrom<n-1){
    ctx.beginPath(); ctx.strokeStyle=lineColor; ctx.lineWidth=2; ctx.setLineDash([6,4]);
    for(var pj=projFrom;pj<n;pj++){
      var px=pad.left+xStep(pj), py=yFor(balArr[pj]);
      pj===projFrom?ctx.moveTo(px,py):ctx.lineTo(px,py);
    }
    ctx.stroke(); ctx.setLineDash([]);
  }

  /* legend */
  var lx=pad.left, ly=14; ctx.font='9px system-ui'; ctx.textAlign='left';
  function swatchLine(color,dashed){
    ctx.strokeStyle=color; ctx.lineWidth=2; if(dashed) ctx.setLineDash([5,3]);
    ctx.beginPath(); ctx.moveTo(lx,ly-3); ctx.lineTo(lx+16,ly-3); ctx.stroke(); ctx.setLineDash([]);
  }
  function swatchBox(color,hatched){
    ctx.fillStyle=color; ctx.fillRect(lx,ly-9,12,9);
    if(hatched) hatchRect(ctx,lx,ly-9,12,9,'#374151');
  }
  function label(text){
    ctx.fillStyle='#374151'; ctx.fillText(text,lx+15,ly);
    lx+=15+ctx.measureText(text).width+16;
  }
  swatchLine(lineColor,false); label('Closing Balance (historical)');
  swatchLine(lineColor,true);  label('Projected Closing');
  swatchBox(investableColor,false); label('Investable Amount');
  swatchBox(reservedColor+'55',true); label('Reserved (non-investable)');
  if(hasFloor){ swatchLine(floorColor,true); label('Investable Floor'); }
}

/* ── Inflow/Outflow panel: diverging bars, hatched + ±1σ whiskers for the
   projected periods ─────────────────────────────────────────────────── */
function drawFlowForecast(id, labels, posValues, negValues, projFrom, posSigma, negSigma, opts){
  var canvas=initCanvas(id); if(!canvas) return;
  var ctx=canvas.getContext('2d');
  var W=canvas._w, H=canvas._h;
  ctx.clearRect(0,0,W,H);
  if(!labels||!labels.length) return;
  opts=opts||{};
  posValues=posValues||[]; negValues=negValues||[];
  var posColor=opts.posColor||'#3b82f6', negColor=opts.negColor||'#ef4444';
  var posLabel=opts.posLabel||'Total Inflow', negLabel=opts.negLabel||'Total Outflow';
  var axisTitle=opts.axisTitle||null; /* e.g. 'Week' */
  var rotate=labels.length>5;
  var pad={top:14,right:12,bottom:rotate?(axisTitle?86:72):40,left:86};
  var cW=W-pad.left-pad.right, cH=H-pad.top-pad.bottom;
  var n=labels.length;
  var allAbs=posValues.concat(negValues).map(function(v){return Math.abs(v||0);})
    .concat([(posSigma||0),(negSigma||0)].map(function(s){return s;}));
  var max=Math.max.apply(null,allAbs.length?allAbs:[0])||1;
  var midY=pad.top+cH/2, halfH=cH/2;
  var gap=cW/n, barW=Math.max(4,gap*0.6);

  /* gridlines mirrored around the zero baseline */
  ctx.strokeStyle='#e5e7eb'; ctx.lineWidth=1;
  for(var g=-4;g<=4;g++){
    if(!g) continue;
    var gy=midY-(g/4)*halfH;
    ctx.beginPath(); ctx.moveTo(pad.left,gy); ctx.lineTo(W-pad.right,gy); ctx.stroke();
    ctx.fillStyle='#9ca3af'; ctx.font='10px system-ui'; ctx.textAlign='right';
    ctx.fillText(formatNorm(max*g/4),pad.left-4,gy+4);
  }
  drawAxisTitle(ctx,'Amount (₱)',pad.top,cH);
  ctx.strokeStyle='#374151'; ctx.lineWidth=1.5;
  ctx.beginPath(); ctx.moveTo(pad.left,midY); ctx.lineTo(W-pad.right,midY); ctx.stroke();

  /* "today" separator */
  if(projFrom<n-1){
    var sepX=pad.left+gap*(projFrom+1);
    ctx.strokeStyle='#9ca3af'; ctx.lineWidth=1; ctx.setLineDash([3,3]);
    ctx.beginPath(); ctx.moveTo(sepX,pad.top); ctx.lineTo(sepX,pad.top+cH); ctx.stroke();
    ctx.setLineDash([]);
  }

  labels.forEach(function(l,i){
    var x=pad.left+gap*i+(gap-barW)/2;
    var pv=posValues[i]||0, nv=Math.abs(negValues[i]||0);
    var posH=pv/max*halfH, negH=nv/max*halfH;
    if(pv && posH<3) posH=3;
    if(nv && negH<3) negH=3;
    var isProj = i>projFrom;
    if(isProj){
      hatchRect(ctx,x,midY-posH,barW,posH,posColor);
      hatchRect(ctx,x,midY,barW,negH,negColor);
      ctx.strokeStyle=posColor+'99'; ctx.lineWidth=1; ctx.strokeRect(x,midY-posH,barW,posH);
      ctx.strokeStyle=negColor+'99'; ctx.strokeRect(x,midY,barW,negH);
      /* ±1σ error whiskers */
      var cx=x+barW/2;
      if(posSigma){
        var sH=posSigma/max*halfH, topY=midY-posH-sH, botY=midY-posH+sH;
        ctx.strokeStyle=posColor; ctx.lineWidth=1.5;
        ctx.beginPath(); ctx.moveTo(cx,topY); ctx.lineTo(cx,botY); ctx.stroke();
        ctx.beginPath(); ctx.moveTo(cx-4,topY); ctx.lineTo(cx+4,topY); ctx.moveTo(cx-4,botY); ctx.lineTo(cx+4,botY); ctx.stroke();
      }
      if(negSigma){
        var sH2=negSigma/max*halfH, topY2=midY+negH-sH2, botY2=midY+negH+sH2;
        ctx.strokeStyle=negColor; ctx.lineWidth=1.5;
        ctx.beginPath(); ctx.moveTo(cx,topY2); ctx.lineTo(cx,botY2); ctx.stroke();
        ctx.beginPath(); ctx.moveTo(cx-4,topY2); ctx.lineTo(cx+4,topY2); ctx.moveTo(cx-4,botY2); ctx.lineTo(cx+4,botY2); ctx.stroke();
      }
    } else {
      ctx.fillStyle=posColor; ctx.fillRect(x,midY-posH,barW,posH);
      ctx.fillStyle=negColor; ctx.fillRect(x,midY,barW,negH);
    }
  });

  /* x-labels: one per bar, skipped when there are too many to fit legibly
     (e.g. weekly bars over a long range) — mirrors the auto-skip behavior
     of standard charting libraries rather than cramming every label in. */
  var maxLabels=Math.max(6,Math.floor(cW/32));
  var labelStep=Math.max(1,Math.ceil(n/maxLabels));
  ctx.fillStyle='#6b7280'; ctx.font='9px system-ui';
  labels.forEach(function(l,i){
    if(i%labelStep!==0 && i!==n-1) return;
    var x=pad.left+gap*i+gap/2;
    var lbl=String(l).substring(0,rotate?16:10);
    if(rotate){
      ctx.save(); ctx.translate(x,pad.top+cH+6); ctx.rotate(-Math.PI/4);
      ctx.textAlign='right'; ctx.fillText(lbl,0,0); ctx.restore();
    } else {
      ctx.textAlign='center'; ctx.fillText(lbl,x,pad.top+cH+14);
    }
  });
  if(axisTitle){
    ctx.fillStyle='#374151'; ctx.font='bold 10px system-ui'; ctx.textAlign='center';
    ctx.fillText(axisTitle,pad.left+cW/2,H-10);
  }

  /* legend */
  var lx=pad.left, ly=8; ctx.font='9px system-ui'; ctx.textAlign='left';
  function box(color,hatched){ ctx.fillStyle=color; ctx.fillRect(lx,ly-6,12,8); if(hatched) hatchRect(ctx,lx,ly-6,12,8,'#374151'); }
  function whisker(color){
    ctx.strokeStyle=color; ctx.lineWidth=1.5;
    var cx=lx+6;
    ctx.beginPath(); ctx.moveTo(cx,ly-7); ctx.lineTo(cx,ly+1); ctx.stroke();
    ctx.beginPath(); ctx.moveTo(cx-3,ly-7); ctx.lineTo(cx+3,ly-7); ctx.moveTo(cx-3,ly+1); ctx.lineTo(cx+3,ly+1); ctx.stroke();
  }
  function txt(t){ ctx.fillStyle='#374151'; ctx.fillText(t,lx+15,ly+1); lx+=15+ctx.measureText(t).width+14; }
  box(posColor,false); txt(posLabel+' (historical)');
  box(negColor,false); txt(negLabel+' (historical)');
  box(posColor,true);  txt('Projected Inflow');
  box(negColor,true);  txt('Projected Outflow');
  whisker(posColor);   txt('±1σ '+posLabel.replace('Total ',''));
  whisker(negColor);   txt('±1σ '+negLabel.replace('Total ',''));
}

/* ══════════════════════════════════════════════════════════════════════════ */
/* TAB 1 · DASHBOARD                                                          */
/* ══════════════════════════════════════════════════════════════════════════ */
function clearDashboardFilters(){
  ['dash-fy','dash-fund','dash-bank'].forEach(function(id){var el=af(id);if(el)el.value='';});
  ['dash-date-from','dash-date-to'].forEach(function(id){var el=af(id);if(el)el.value='';});
  loadDashboard();
}

function loadDashboard(){
  var fy  =af('dash-fy')?        af('dash-fy').value       :'';
  var fc  =af('dash-fund')?      af('dash-fund').value     :'';
  var bank=af('dash-bank')?      af('dash-bank').value     :'';
  var dFr =af('dash-date-from')? af('dash-date-from').value:'';
  var dTo =af('dash-date-to')?   af('dash-date-to').value  :'';
  var p={};
  if(fy)   p.fiscal_year=fy;
  if(fc)   p.fund_classification=fc;
  if(bank) p.bank_account_id=bank;
  /* date range only applies to the cash-flow chart's trailing window, not
     the point-in-time KPI totals or the fund/bank distribution charts —
     kept in a separate object so those other three calls aren't affected. */
  var pCashFlow=Object.assign({},p);
  if(dFr) pCashFlow.date_from=dFr;
  if(dTo) pCashFlow.date_to=dTo;

  apiFetch('/investments/dashboard-kpis',p).then(function(res){
    if(!res.success) return;
    var d=res.data||{};
    af('dkpi-accounts').textContent = d.total_accounts||0;
    af('dkpi-maturing').textContent = d.maturing_this_month||0;
    af('dkpi-principal').textContent= peso(d.total_principal);
    af('dkpi-interest').textContent = peso(d.total_accumulated_interest);
    af('dkpi-portfolio').textContent= peso(d.total_investment);
  });

  apiFetch('/investments/cash-flow-chart',pCashFlow).then(function(res){
    if(!res.success) return;
    var rows=res.data||[];
    /* rows: [{period, inflow, outflow}, ...] — pivot into parallel arrays */
    var byPeriod={};
    rows.forEach(function(r){
      var k=r.period||'?';
      if(!byPeriod[k]) byPeriod[k]={inflow:0,outflow:0};
      byPeriod[k].inflow +=parseFloat(r.inflow||0);
      byPeriod[k].outflow+=parseFloat(r.outflow||0);
    });
    var labels=Object.keys(byPeriod).sort();
    /* fallback: show last 6 months with zeros when no interest log data yet */
    if(!labels.length){
      for(var m=5;m>=0;m--){
        var d2=new Date(); d2.setDate(1); d2.setMonth(d2.getMonth()-m);
        var k2=d2.getFullYear()+'-'+(('0'+(d2.getMonth()+1)).slice(-2));
        labels.push(k2); byPeriod[k2]={inflow:0,outflow:0};
      }
    }
    setTimeout(function(){
      /* Diverging (butterfly) bars: inflow rises above the zero line,
         outflow mirrors upside-down below it — easier to compare the two
         at a glance than two overlapping line series. */
      var inArr =labels.map(function(k){ return parseFloat(byPeriod[k].inflow ||0); });
      var outArr=labels.map(function(k){ return -Math.abs(parseFloat(byPeriod[k].outflow||0)); });
      drawDivergingBar('inv-chart-cashflow', labels, inArr, outArr,
        {posColor:'#22c55e', negColor:'#ef4444', posLabel:'Inflow', negLabel:'Outflow'});
    },50);
  });

  apiFetch('/investments/fund-distribution-chart',p).then(function(res){
    if(!res.success) return;
    var rows=res.data||[];
    /* rows: [{fund_classification, total_amount}, ...] */
    setTimeout(function(){
      drawDonut('inv-chart-funddist',
        rows.map(function(r){return (r.fund_classification||'Unknown').replace(/_/g,' ');}),
        rows.map(function(r){return parseFloat(r.total_amount||0);})
      );
    },50);
  });

  apiFetch('/investments/bank-distribution-chart',p).then(function(res){
    if(!res.success) return;
    var rows=res.data||[];
    /* rows: [{bank, total_amount}, ...] */
    setTimeout(function(){
      drawBar('inv-chart-bankdist',
        rows.map(function(r){return r.bank||'Unknown';}),
        rows.map(function(r){return parseFloat(r.total_amount||0);})
      );
    },50);
  });

  apiFetch('/investments/recent-activities',{limit:10}).then(function(res){
    var tbody=af('dash-act-tbody');
    if(!res.success){ tbody.innerHTML=emptyRow(5,'Error loading activities.'); return; }
    var rows=res.data||[];
    if(!rows.length){ tbody.innerHTML=emptyRow(5,'No recent activities.'); return; }
    tbody.innerHTML=rows.map(function(r){
      return '<tr><td>'+r.activity_date+'</td><td>'+r.activity_type+'</td><td>'+(r.reference_no||'—')+'</td><td>'+(r.description||'—')+'</td><td class="text-right">'+peso(r.amount)+'</td></tr>';
    }).join('');
  });

  loadSchedule();
}

var _debSchedTimer;
function debSched(){ clearTimeout(_debSchedTimer); _debSchedTimer=setTimeout(function(){_pg.sched=1;loadSchedule();},350); }

var _dtSched=null;
function loadSchedule(){
  if(_dtSched){ _dtSched.ajax.reload(); return; }
  window._invDtReady.then(function(){
    _dtSched=$('#sched-table').DataTable({
      serverSide:true, processing:true, searching:false,
      pageLength:_lim,
      order:[[6,'desc']],
      dom:'rtip',
      ajax:function(data,callback){
        var st=af('sched-status')?af('sched-status').value:'';
        var sr=af('sched-search')?af('sched-search').value:'';
        var fy=af('dash-fy')?af('dash-fy').value:'';
        var p={draw:data.draw,start:data.start,length:data.length,'order[0][column]':data.order[0].column,'order[0][dir]':data.order[0].dir};
        if(st) p.status=st; if(sr) p.search=sr; if(fy) p.fiscal_year=fy;
        apiFetch('/investments/schedule',p).then(function(res){
          if(!res.success){ callback({draw:data.draw,recordsTotal:0,recordsFiltered:0,data:[]}); return; }
          callback({draw:res.draw,recordsTotal:res.recordsTotal,recordsFiltered:res.recordsFiltered,data:res.data||[]});
        }).catch(function(){ callback({draw:data.draw,recordsTotal:0,recordsFiltered:0,data:[]}); });
      },
      columns:[
        { data:null, render:function(d,t,row){ return row.reference_no||'—'; } },
        { data:null, render:function(d,t,row){ return (row.investment_type||'—').replace(/_/g,' '); } },
        { data:null, render:function(d,t,row){ return row.bank||row.account_name||'—'; } },
        { data:null, render:function(d,t,row){ return (row.fund_classification||'—').replace(/_/g,' '); } },
        { data:null, className:'text-right', render:function(d,t,row){ return peso(row.principal_amount); } },
        { data:null, render:function(d,t,row){ return pct(row.interest_rate); } },
        { data:null, render:function(d,t,row){ return row.placement_date||'—'; } },
        { data:null, render:function(d,t,row){ return row.maturity_date||'—'; } },
        { data:null, render:function(d,t,row){ return row.duration_days||'—'; } },
        { data:null, orderable:false, render:function(d,t,row){ var auto=autoStatus(row.status||row.placement_status, row.maturity_date); return daysRemainingCell(auto, row.maturity_date); } },
        { data:null, orderable:false, render:function(d,t,row){ var auto=autoStatus(row.status||row.placement_status, row.maturity_date); return statusBadge(auto); } },
        { data:null, orderable:false, render:function(d,t,row){ return '<button class="fims-btn fims-btn-secondary" style="padding:3px 10px;font-size:.78rem;" onclick="editPlacement('+row.investment_id+')"><i class="fas fa-edit"></i></button>'; } },
      ],
      language:{ processing:'Loading…', emptyTable:'No records found.', paginate:{previous:'‹',next:'›'} },
      drawCallback:function(){ _moveDtControls('sched-table','sched-info','sched-pagination'); },
    });
  });
}

/* ══════════════════════════════════════════════════════════════════════════ */
/* TAB 2 · PLACEMENT PROCESSING                                               */
/* ══════════════════════════════════════════════════════════════════════════ */
function loadPlacementTab(){
  apiFetch('/investments/placement-kpis',{}).then(function(res){
    if(!res.success) return;
    var d=res.data||{};
    af('pkpi-review').textContent   = d.for_review||0;
    af('pkpi-approval').textContent = d.for_approval||0;
    af('pkpi-pending').textContent  = d.pending_placement||0;
    af('pkpi-confirm').textContent  = d.pending_confirmation||0;
    af('pkpi-confirmed').textContent= d.confirmed||0;
  });
  loadPlacementRequests();
  loadConfirmedPlacements();
}

var _dtPlacReq=null;
function loadPlacementRequests(){
  if(_dtPlacReq){ _dtPlacReq.ajax.reload(); return; }
  window._invDtReady.then(function(){
    _dtPlacReq=$('#tbl-plac-req').DataTable({
      serverSide:true, processing:true, searching:false,
      pageLength:_lim,
      order:[[7,'desc']],
      dom:'rtip',
      ajax:function(data,callback){
        var sf=af('plac-status-filter');
        var p={draw:data.draw,start:data.start,length:data.length,'order[0][column]':data.order[0].column,'order[0][dir]':data.order[0].dir};
        if(sf&&sf.value) p.placement_status=sf.value;
        apiFetch('/investments/placement-requests',p).then(function(res){
          if(!res.success){ callback({draw:data.draw,recordsTotal:0,recordsFiltered:0,data:[]}); return; }
          callback({draw:res.draw,recordsTotal:res.recordsTotal,recordsFiltered:res.recordsFiltered,data:res.data||[]});
        }).catch(function(){ callback({draw:data.draw,recordsTotal:0,recordsFiltered:0,data:[]}); });
      },
      columns:[
        { data:null, render:function(d,t,row){ return row.reference_no||'—'; } },
        { data:null, render:function(d,t,row){ return row.proposed_name||'—'; } },
        { data:null, render:function(d,t,row){ return row.bank||'—'; } },
        { data:null, render:function(d,t,row){ return (row.fund_classification||'—').replace(/_/g,' '); } },
        { data:null, className:'text-right', render:function(d,t,row){ return peso(row.principal_amount); } },
        { data:null, render:function(d,t,row){ return pct(row.interest_rate); } },
        { data:null, render:function(d,t,row){ return (row.investment_term||'—')+' days'; } },
        { data:null, render:function(d,t,row){ return row.request_date||'—'; } },
        { data:null, render:function(d,t,row){ return statusBadge(row.placement_status||row.status); } },
        { data:null, orderable:false, render:function(d,t,row){
            var nextStatus=getNextStatus(row.placement_status);
            var advBtn=nextStatus?'<button class="fims-btn fims-btn-primary" style="padding:2px 8px;font-size:.75rem;" onclick="openAdvanceModal('+row.investment_id+',\''+nextStatus+'\',\''+(row.reference_no||'').replace(/'/g,"\\'")+'\',\''+(row.placement_status||'')+'\','+(row.bank_account_id||'null')+','+(row.principal_amount||0)+')">Advance</button>':'';
            return advBtn+' <button class="fims-btn fims-btn-secondary" style="padding:2px 8px;font-size:.75rem;" onclick="editPlacement('+row.investment_id+')"><i class="fas fa-edit"></i></button>'+gdriveLink(row.gdrive_link);
        } },
      ],
      language:{ processing:'Loading…', emptyTable:'No records found.', paginate:{previous:'‹',next:'›'} },
      drawCallback:function(){ _moveDtControls('tbl-plac-req','plac-req-info','plac-req-pagination'); },
    });
  });
}

var _dtPlacConf=null;
function loadConfirmedPlacements(){
  if(_dtPlacConf){ _dtPlacConf.ajax.reload(); return; }
  window._invDtReady.then(function(){
    _dtPlacConf=$('#tbl-plac-conf').DataTable({
      serverSide:true, processing:true, searching:false,
      pageLength:_lim,
      order:[[5,'desc']],
      dom:'rtip',
      ajax:function(data,callback){
        var p={draw:data.draw,start:data.start,length:data.length,'order[0][column]':data.order[0].column,'order[0][dir]':data.order[0].dir,status:'ACTIVE',placement_status:'CONFIRMED'};
        apiFetch('/investments/list',p).then(function(res){
          if(!res.success){ callback({draw:data.draw,recordsTotal:0,recordsFiltered:0,data:[]}); return; }
          callback({draw:res.draw,recordsTotal:res.recordsTotal,recordsFiltered:res.recordsFiltered,data:res.data||[]});
        }).catch(function(){ callback({draw:data.draw,recordsTotal:0,recordsFiltered:0,data:[]}); });
      },
      columns:[
        { data:null, render:function(d,t,row){ return row.reference_no; } },
        { data:null, orderable:false, render:function(d,t,row){ return row.bank_name||row.account_name||'—'; } },
        { data:null, orderable:false, render:function(d,t,row){ return (row.fund_classification||'—').replace(/_/g,' '); } },
        { data:null, className:'text-right', render:function(d,t,row){ return peso(row.principal_amount); } },
        { data:null, render:function(d,t,row){ return pct(row.interest_rate); } },
        { data:null, render:function(d,t,row){ return row.investment_date||'—'; } },
        { data:null, render:function(d,t,row){ return row.maturity_date||'—'; } },
        { data:null, orderable:false, render:function(d,t,row){ return row.duration_days||'—'; } },
        { data:null, render:function(d,t,row){ return statusBadge(row.status); } },
        { data:null, orderable:false, render:function(d,t,row){ return '<button class="fims-btn fims-btn-secondary" style="padding:2px 8px;font-size:.75rem;" onclick="editPlacement('+row.investment_id+')"><i class="fas fa-edit"></i></button>'+gdriveLink(row.gdrive_link); } },
      ],
      language:{ processing:'Loading…', emptyTable:'No confirmed placements.', paginate:{previous:'‹',next:'›'} },
      drawCallback:function(){ _moveDtControls('tbl-plac-conf','plac-conf-info','plac-conf-pagination'); },
    });
  });
}

function getNextStatus(s){
  var seq={FOR_REVIEW:'FOR_APPROVAL',FOR_APPROVAL:'PENDING_PLACEMENT',PENDING_PLACEMENT:'PENDING_CONFIRMATION',PENDING_CONFIRMATION:'CONFIRMED'};
  return seq[s]||null;
}

/* Advance-status confirmation modal — replaces the old window.confirm()
   popup with an in-app modal consistent with the rest of the page (Maturity
   Decision, Placement, Interest modals all follow the same pattern).
   bankAccountId/amount are only needed for the CONFIRMED-bound cash-balance
   warning below — this is the actual day-to-day path placements get
   confirmed through (not the New Placement Request form), and it's the one
   the server-side block (updatePlacementStatus) applies to. */
function openAdvanceModal(id, nextStatus, refNo, currentStatus, bankAccountId, amount){
  af('fAdvId').value=id;
  af('fAdvNextStatus').value=nextStatus;
  af('advRef').textContent=refNo||('#'+id);
  af('advFrom').innerHTML=statusBadge(currentStatus||'—');
  af('advTo').innerHTML=statusBadge(nextStatus);

  var warn=af('fAdvCashWarning');
  var bank=_bankAccounts.find(function(b){return String(b.bank_account_id)===String(bankAccountId);});
  var available=bank?(parseFloat(bank.available_balance)||0):null;
  if(nextStatus==='CONFIRMED' && available!==null && (parseFloat(amount)||0)>available){
    af('fAdvCashWarningText').textContent='This account only has '+peso(available)+' available — advancing to Confirmed will be rejected until the account has enough to cover '+peso(amount)+'.';
    warn.style.display='flex';
  } else {
    warn.style.display='none';
  }

  af('inv-advance-modal').style.display='flex';
}

function closeAdvanceModal(){ af('inv-advance-modal').style.display='none'; }

/* In-app replacement for alert('Error: '+...) on server-rejected submits
   (e.g. the insufficient-cash block) — consistent with the rest of the
   page's modal-based UI instead of a native browser dialog. */
function showErrorModal(message){
  af('inv-error-modal-text').textContent=message||'An error occurred.';
  af('inv-error-modal').style.display='flex';
}
function closeErrorModal(){ af('inv-error-modal').style.display='none'; }

var _confirmModalCallback=null;
function openConfirmModal(message, onConfirm){
  af('inv-confirm-modal-text').textContent=message||'Are you sure?';
  _confirmModalCallback=onConfirm;
  af('inv-confirm-modal').style.display='flex';
}
function closeConfirmModal(){ af('inv-confirm-modal').style.display='none'; _confirmModalCallback=null; }
function _confirmModalYes(){
  var cb=_confirmModalCallback;
  closeConfirmModal();
  if(cb) cb();
}

function confirmAdvanceStatus(){
  var id=af('fAdvId').value;
  var nextStatus=af('fAdvNextStatus').value;
  if(!id||!nextStatus) return;
  apiPost('/investments/'+id+'/placement-status',{placement_status:nextStatus},'PATCH').then(function(res){
    if(!res.success){ showErrorModal(res.message); return; }
    closeAdvanceModal();
    _tabLoaded.placement=false; loadPlacementTab();
  });
}

/* ══════════════════════════════════════════════════════════════════════════ */
/* TAB 3 · INTEREST TRACKING                                                  */
/* ══════════════════════════════════════════════════════════════════════════ */
function loadInterestTab(){
  apiFetch('/investments/interest-kpis',{}).then(function(res){
    if(!res.success) return;
    var d=res.data||{};
    af('ikpi-ytd').textContent    = peso(d.ytd_interest);
    af('ikpi-pending').textContent= d.pending_validation||0;
    af('ikpi-month').textContent  = peso(d.interest_this_month);
    af('ikpi-credits').textContent= d.credit_memos_ytd||0;
    af('ikpi-debits').textContent = d.debit_memos_ytd||0;
  });
  loadInterestQueue();
  loadInterestLog();
}

function loadInterestQueue(){
  var tbody=af('int-queue-tbody');
  tbody.innerHTML='<tr><td colspan="11" class="fims-loading">Loading…</td></tr>';
  apiFetch('/investments/interest-queue',{validation_status:'PENDING'}).then(function(res){
    if(!res.success){ tbody.innerHTML=emptyRow(11,'Error: '+res.message); return; }
    var rows=res.data||[];
    if(!rows.length){ tbody.innerHTML=emptyRow(11,'No items pending validation.'); return; }
    tbody.innerHTML=rows.map(function(r){
      var vs=r.validation_status||'PENDING';
      // Validate/Reject require an SOA to actually check the entry against —
      // disabled (not hidden) so it's visible *why* nothing can be done yet,
      // rather than the row just silently having no actions.
      var hasSoa=parseInt(r.has_soa_count,10)>0;
      var hasSoaMatch=hasSoa && r.soa_interest_amount!=null;
      var mismatch=hasSoaMatch && Math.abs(parseFloat(r.soa_interest_amount)-parseFloat(r.amount))>=0.01;
      // Locked whenever there's nothing to actually check this entry
      // against — either no SOA at all for the account, or an SOA exists
      // but no matching "...INTEREST..." line was found for this month
      // (\"Not yet posted\"). Having unrelated SOA data on file isn't enough
      // to let Validate/Reject through.
      var canAct=hasSoaMatch;
      var lockReason=hasSoa?'No matching SOA interest line posted yet for this month — wait for the bank to post it, or upload a newer SOA.':'No SOA uploaded yet for this bank account — upload one in Cash Position Updates to validate.';
      // Not using the native disabled attribute — a disabled button never
      // fires click events at all, so there'd be no way to show *why* it's
      // locked when someone clicks it anyway. fims-btn-locked keeps the same
      // greyed-out look via CSS while staying clickable; the handler itself
      // decides whether to warn or proceed. JSON.stringify so the reason
      // text (spaces, em-dashes) survives as a valid quoted JS string
      // literal inside the onclick="..." attribute.
      var actionArgs=r.log_id+','+canAct+','+_esc(JSON.stringify(lockReason))+','+mismatch+','+(hasSoaMatch?parseFloat(r.soa_interest_amount):'null')+','+parseFloat(r.amount);
      var lockTitle=canAct?'':_esc(lockReason);
      var validateBtn=vs==='PENDING'
        ?'<button class="fims-btn'+(canAct?(mismatch?' fims-btn-warning':' fims-btn-primary'):' fims-btn-locked')+'" style="padding:2px 8px;font-size:.75rem;" title="'+lockTitle+'" onclick="validateInterest('+actionArgs+')">Validate</button> '
        +'<button class="fims-btn fims-btn-danger'+(canAct?'':' fims-btn-locked')+'" style="padding:2px 8px;font-size:.75rem;" title="'+lockTitle+'" onclick="rejectInterest('+actionArgs+')">Reject</button>'
        :'';
      // SOA interest cell: the bank's own posted amount for an "...INTEREST..."
      // line matched to this account + month, so the preparer can eyeball
      // whether the projected/logged amount above actually matches reality.
      var soaCell;
      if(!hasSoa){
        soaCell='<span style="color:var(--fims-text-muted);font-style:italic;">No SOA uploaded</span>';
      } else if(!hasSoaMatch){
        soaCell='<span style="color:var(--fims-text-muted);font-style:italic;">Not yet posted</span>';
      } else {
        var soaTitle=_esc(r.soa_description||'')+(r.soa_uploaded_at?' — SOA uploaded '+_esc(r.soa_uploaded_at):'');
        soaCell='<span style="font-weight:700;color:'+(mismatch?'var(--fims-red-text,#991b1b)':'var(--fims-green-text,#065f46)')+';" title="'+soaTitle+'">'
          +peso(r.soa_interest_amount)+' '+(mismatch?'<i class="fas fa-triangle-exclamation"></i>':'<i class="fas fa-check-circle"></i>')+'</span>';
      }
      return '<tr>'+
        '<td>'+r.log_id+'</td>'+
        '<td>'+(r.reference_no||'—')+'</td>'+
        '<td>'+(r.account_name||'—')+'</td>'+
        '<td>'+r.transaction_date+'</td>'+
        '<td>'+r.transaction_type.replace(/_/g,' ')+'</td>'+
        '<td class="text-right">'+peso(r.amount)+'</td>'+
        '<td class="text-right">'+soaCell+'</td>'+
        '<td>'+(r.log_ref||'—')+'</td>'+
        '<td>'+(r.remarks||'—')+'</td>'+
        '<td>'+statusBadge(vs)+'</td>'+
        '<td>'+validateBtn+'</td>'+
      '</tr>';
    }).join('');
  });
}

var _dtIntLog=null;
function loadInterestLog(){
  if(_dtIntLog){ _dtIntLog.ajax.reload(); return; }
  window._invDtReady.then(function(){
    _dtIntLog=$('#tbl-int-log').DataTable({
      serverSide:true, processing:true, searching:false,
      pageLength:_lim,
      order:[[2,'desc']],
      dom:'rtip',
      ajax:function(data,callback){
        var t=af('int-type-filter'), df=af('int-date-from'), dt=af('int-date-to');
        var p={draw:data.draw,start:data.start,length:data.length,'order[0][column]':data.order[0].column,'order[0][dir]':data.order[0].dir};
        if(t&&t.value) p.transaction_type=t.value;
        if(df&&df.value) p.date_from=df.value;
        if(dt&&dt.value) p.date_to=dt.value;
        apiFetch('/investments/interest-log',p).then(function(res){
          if(!res.success){ callback({draw:data.draw,recordsTotal:0,recordsFiltered:0,data:[]}); return; }
          callback({draw:res.draw,recordsTotal:res.recordsTotal,recordsFiltered:res.recordsFiltered,data:res.data||[]});
        }).catch(function(){ callback({draw:data.draw,recordsTotal:0,recordsFiltered:0,data:[]}); });
      },
      columns:[
        { data:null, render:function(d,t,row){ return row.log_id; } },
        { data:null, render:function(d,t,row){ return row.reference_no||'—'; } },
        { data:null, render:function(d,t,row){ return row.transaction_date; } },
        { data:null, render:function(d,t,row){ return row.transaction_type.replace(/_/g,' '); } },
        { data:null, className:'text-right', render:function(d,t,row){ return peso(row.amount); } },
        { data:null, render:function(d,t,row){ return row.ref_no||row.reference_no||'—'; } },
        { data:null, render:function(d,t,row){ return statusBadge(row.validation_status||'PENDING'); } },
        { data:null, orderable:false, render:function(d,t,row){ return row.remarks||'—'; } },
      ],
      language:{ processing:'Loading…', emptyTable:'No records found.', paginate:{previous:'‹',next:'›'} },
      drawCallback:function(){ _moveDtControls('tbl-int-log','intlog-info','intlog-pagination'); },
    });
  });
}

// canAct/lockReason come from the queue row's own SOA-match check — the
// button stays clickable even when locked (see loadInterestQueue()) so this
// is what actually stops the action and explains why, instead of a disabled
// attribute that would silently swallow the click with no feedback at all.
// mismatch/soaAmount/logAmount let the confirmation call out a SOA/logged-
// amount mismatch explicitly instead of generic wording either way.
function validateInterest(id, canAct, lockReason, mismatch, soaAmount, logAmount){
  if(!canAct){ showErrorModal(lockReason); return; }
  var msg='Validate this interest transaction? This will record it as confirmed and move the amount into the cash position.';
  if(mismatch){
    msg='⚠ The SOA amount ('+peso(soaAmount)+') does NOT match the logged amount ('+peso(logAmount)+'). '
      +'Validate anyway? This will record '+peso(logAmount)+' as confirmed and move it into the cash position — double-check against the SOA before proceeding.';
  }
  openConfirmModal(msg, function(){
    apiPost('/investments/interest-log/'+id+'/validate',{validation_status:'VALIDATED'},'PATCH').then(function(res){
      if(!res.success){ showErrorModal(res.message); return; }
      loadInterestTab();
    });
  });
}

function rejectInterest(id, canAct, lockReason, mismatch, soaAmount, logAmount){
  if(!canAct){ showErrorModal(lockReason); return; }
  var msg='Reject this interest transaction? This cannot be undone from here.';
  if(mismatch){
    msg='⚠ The SOA amount ('+peso(soaAmount)+') does NOT match the logged amount ('+peso(logAmount)+'). Reject this entry? This cannot be undone from here.';
  }
  openConfirmModal(msg, function(){
    apiPost('/investments/interest-log/'+id+'/validate',{validation_status:'REJECTED'},'PATCH').then(function(res){
      if(!res.success){ showErrorModal(res.message); return; }
      loadInterestTab();
    });
  });
}

/* ══════════════════════════════════════════════════════════════════════════ */
/* TAB 4 · MATURITY MONITORING                                                */
/* ══════════════════════════════════════════════════════════════════════════ */
function loadMaturityTab(){
  apiFetch('/investments/maturity-kpis',{}).then(function(res){
    if(!res.success) return;
    var d=res.data||{};
    af('mkpi-today').textContent= d.maturing_today||0;
    af('mkpi-week').textContent = d.maturing_this_week||0;
    af('mkpi-month').textContent= d.maturing_this_month||0;
    af('mkpi-90d').textContent  = d.maturing_90d||0;
  });
  loadUpcomingMaturities();
  loadRecentlyMatured();
}

function loadUpcomingMaturities(){
  var win=af('mat-window')?af('mat-window').value:90;
  var tbody=af('mat-upcoming-tbody');
  tbody.innerHTML='<tr><td colspan="10" class="fims-loading">Loading…</td></tr>';
  apiFetch('/investments/upcoming-maturities',{days:win}).then(function(res){
    if(!res.success){ tbody.innerHTML=emptyRow(10,'Error: '+res.message); return; }
    var rows=res.data||[];
    if(!rows.length){ tbody.innerHTML=emptyRow(10,'No upcoming maturities.'); return; }
    tbody.innerHTML=rows.map(function(r){
      var days=parseInt(r.days_to_maturity||0);
      var urgency=days<=7?'fims-badge-red':(days<=30?'fims-badge-amber':'fims-badge-blue');
      return '<tr>'+
        '<td>'+r.reference_no+'</td>'+
        '<td>'+(r.bank_name||r.account_name||'—')+'</td>'+
        '<td>'+(r.fund_classification||'—').replace(/_/g,' ')+'</td>'+
        '<td class="text-right">'+peso(r.principal_amount)+'</td>'+
        '<td>'+pct(r.interest_rate)+'</td>'+
        '<td>'+r.maturity_date+'</td>'+
        '<td><span class="fims-badge '+urgency+'">'+days+' days</span></td>'+
        '<td>'+peso(r.projected_interest)+'</td>'+
        '<td>'+(r.recommended_action||'—')+'</td>'+
        '<td><button class="fims-btn fims-btn-primary" style="padding:2px 8px;font-size:.75rem;" onclick="openMaturityModal('+r.investment_id+',\''+r.reference_no+'\')">Decision</button></td>'+
      '</tr>';
    }).join('');
  });
}

function loadRecentlyMatured(){
  var tbody=af('mat-recent-tbody');
  tbody.innerHTML='<tr><td colspan="8" class="fims-loading">Loading…</td></tr>';
  apiFetch('/investments/recently-matured',{limit:20}).then(function(res){
    if(!res.success){ tbody.innerHTML=emptyRow(8,'Error: '+res.message); return; }
    var rows=res.data||[];
    if(!rows.length){ tbody.innerHTML=emptyRow(8,'No recently matured investments.'); return; }
    tbody.innerHTML=rows.map(function(r){
      return '<tr>'+
        '<td>'+r.reference_no+'</td>'+
        '<td>'+(r.bank_name||r.account_name||'—')+'</td>'+
        '<td>'+(r.fund_classification||'—').replace(/_/g,' ')+'</td>'+
        '<td class="text-right">'+peso(r.principal_amount)+'</td>'+
        '<td>'+pct(r.interest_rate)+'</td>'+
        '<td>'+(r.maturity_date||'—')+'</td>'+
        '<td>'+(r.maturity_action||'—').replace(/_/g,' ')+'</td>'+
        '<td>'+(r.maturity_decision_remarks||'—')+'</td>'+
      '</tr>';
    }).join('');
  });
}

/* ══════════════════════════════════════════════════════════════════════════ */
/* TAB 5 · INVESTMENT FORECAST                                                */
/* ══════════════════════════════════════════════════════════════════════════ */
/* Cached by loadForecast() — the exact data last displayed on screen, reused
   by the Investment Proposal generator so it never has to re-derive or
   re-fetch anything (and so the proposal always matches what's shown). */
var _lastForecastKpis = null;

/* Guards against out-of-order responses: if the user changes a filter
   (e.g. Analysis Period) again before the in-flight request for the
   PREVIOUS selection resolves, that stale response must not be allowed
   to overwrite the chart with outdated data just because it happened to
   arrive later ("last reply wins" instead of "last request wins"). */
var _forecastReqSeq = 0;

function loadForecast(){
  var reqSeq = ++_forecastReqSeq;
  var p={};
  var per=af('fc-period'); if(per) p.months=per.value;
  var bk=af('fc-bank');    if(bk&&bk.value) p.bank_account_id=bk.value;
  var cw=af('fc-cw');      if(cw) p.cw=cw.value;
  var kv=af('fc-k');       if(kv) p.k=kv.value;
  var fl=af('fc-floor');   if(fl) p.fixed_floor=fl.value;

  /* Proposal is per account — only show the button once a specific account,
     not "All Accounts", is selected. */
  var propBtn=af('btn-gen-proposal');
  if(propBtn) propBtn.style.display = (bk&&bk.value) ? '' : 'none';

  /* ── KPIs + investable formula ────────────────────────────────────────── */
  var fcKpiPromise = apiFetch('/investments/forecast-kpis',p).then(function(res){
    if(reqSeq!==_forecastReqSeq) return null; /* superseded by a newer loadForecast() */
    if(!res.success) return null;
    var d=res.data||{};
    var setText=function(id,v){ var el=af(id); if(el) el.textContent=v; };
    setText('fckpi-inflow',  peso(d.total_inflow));
    setText('fckpi-outflow', peso(d.total_outflow));
    setText('fckpi-begin',   peso(d.total_beginning_balance));
    setText('fckpi-ending',  peso(d.total_ending_balance));

    var investable=parseFloat(d.investable_amount||0);
    var cb=parseFloat(d.closing_balance||0);
    var minb=parseFloat(d.min_balance||0);
    var mu=parseFloat(d.mu_out||0);
    var sigma=parseFloat(d.sigma_out||0);
    var cwVal=parseFloat((cw&&cw.value)||1);
    var kVal=parseFloat((kv&&kv.value)||1.5);
    var projectedDisbursements=cwVal*mu;
    var requiredCashBuffer=Math.max(0, minb-projectedDisbursements);

    setText('fc-investable-result', peso(investable));
    setText('fc-mu',    peso(mu));
    setText('fc-sigma', peso(sigma));
    setText('fc-minbal',peso(minb));
    setText('fc-investable-formula-line',
      peso(cb)+' − '+peso(minb)+' = '+peso(investable));

    _lastForecastKpis = {
      bank_account_id: p.bank_account_id || '',
      as_of_date: d.as_of_date || '',
      closing_balance: cb,
      min_balance: minb,
      investable_amount: investable,
      mu_out: mu,
      sigma_out: sigma,
      cw: cwVal,
      k: kVal,
      projected_disbursements: projectedDisbursements,
      required_cash_buffer: requiredCashBuffer
    };

    return minb;
  });

  /* ── Per-account analysis → 3 bar charts ─────────────────────────────── */
  apiFetch('/investments/forecast-analysis',p).then(function(res){
    if(reqSeq!==_forecastReqSeq) return; /* superseded by a newer loadForecast() */
    if(!res.success) return;
    var rows=res.data||[];
    var labels=rows.map(function(r){ return r.account_name||'Unknown'; });
    setTimeout(function(){
      drawBar('inv-chart-fc-balance',
        labels,
        rows.map(function(r){ return parseFloat(r.ending_balance||0); }),
        '#6366f1');
      drawBar('inv-chart-fc-disbursement',
        labels,
        rows.map(function(r){ return parseFloat(r.disbursement_amount||0); }),
        '#ef4444');
      drawBar('inv-chart-fc-placement',
        labels,
        rows.map(function(r){ return parseFloat(r.placement_amount||0); }),
        '#22c55e');
    },50);
  });

  /* ── Closing Balance (monthly) + Inflow/Outflow (per coverage week) ───
     Fetched together, and both notes/charts drawn from one callback, so
     neither promise's completion order can clobber the shared note text. */
  Promise.all([
    apiFetch('/investments/forecast-timeseries',p),
    apiFetch('/investments/forecast-flow-weekly',p),
    fcKpiPromise
  ]).then(function(results){
    if(reqSeq!==_forecastReqSeq) return; /* a newer loadForecast() superseded this one */
    var balRes=results[0], flowRes=results[1], floorVal=results[2];
    var noteParts=[];

    if(balRes.success){
      var rows=balRes.data||[];
      var labels=rows.map(function(r){ return r.period; });
      var selMonths=parseInt(p.months,10)||12;
      if(!labels.length){
        for(var m=selMonths-1;m>=0;m--){
          var dt=new Date(); dt.setDate(1); dt.setMonth(dt.getMonth()-m);
          labels.push(dt.getFullYear()+'-'+(('0'+(dt.getMonth()+1)).slice(-2)));
        }
      }
      var balArr=rows.map(function(r){ return parseFloat(r.avg_balance||0); });

      /* Projection horizon follows Coverage Weeks (Cw) — same setting that
         drives the Inflow/Outflow chart's projection and the investable-
         amount formula — converted from weeks to whole months, instead of
         being pinned at a fixed 1 month regardless of what Cw is set to.
         It only controls how far the forecast reaches; the Analysis
         Period selector separately controls how much history feeds the
         linear trend. */
      var cwWeeks=parseFloat(p.cw)||1;
      var PROJ_N=Math.max(1,Math.round(cwWeeks/4.345));
      var projFrom=labels.length-1; /* index of the last ACTUAL point */
      var projLabels=projectPeriodLabels(labels,PROJ_N);
      var allLabels=labels.concat(projLabels);
      var balAll=balArr.concat(linearProjection(balArr,PROJ_N));
      var hasFloor=(floorVal!=null && !isNaN(floorVal));

      noteParts.push('Balance chart: dashed segment is a '+PROJ_N+'-month linear-trend projection (from the '+cwWeeks+'-week Coverage Weeks setting, based on the last '+selMonths+' months of history), not actual data.');

      setTimeout(function(){
        drawBalanceForecast('inv-chart-forecast-balance',allLabels,balAll,projFrom,hasFloor?floorVal:null);
      },50);
    }

    if(flowRes.success){
      var frows=flowRes.data||[];
      if(!frows.length){
        drawFlowForecast('inv-chart-forecast-flow',[],[],[],0,0,0,{});
      } else {
        var fmtWeekLabel=function(iso){
          var d=new Date(iso+'T00:00:00');
          var mon=d.toLocaleDateString('en-US',{month:'short'});
          var day=('0'+d.getDate()).slice(-2);
          var yr=String(d.getFullYear()).slice(-2);
          return mon+' '+day+' \''+yr;
        };
        var barLabels=frows.map(function(r){ return fmtWeekLabel(r.week_start); });
        var fInArr =frows.map(function(r){ return parseFloat(r.inflow||0); });
        var fOutArr=frows.map(function(r){ return -Math.abs(parseFloat(r.outflow||0)); });

        /* Projection horizon follows the Coverage Weeks (Cw) setting used
           everywhere else in this forecast tab (investable-amount formula,
           KPI panel) — not a fixed 1-week lookahead — so the chart's
           projected bars match what Cw actually means on this page. */
        var fPROJ_N=Math.max(1,Math.round(parseFloat(p.cw)||1));
        var fProjFrom=frows.length-1;
        var fInAll =fInArr.concat(linearProjection(fInArr,fPROJ_N));
        var fOutAll=fOutArr.concat(linearProjection(fOutArr,fPROJ_N));
        var flowProjLabels=[];
        for(var pw=1; pw<=fPROJ_N; pw++){
          var pd=new Date(frows[frows.length-1].week_start+'T00:00:00');
          pd.setDate(pd.getDate()+7*pw);
          flowProjLabels.push(fmtWeekLabel(pd.toISOString().slice(0,10)));
        }
        var allBarLabels=barLabels.concat(flowProjLabels);

        var fPosSigma=stdDev(fInAll.slice(0,fProjFrom+1));
        var fNegSigma=stdDev(fOutAll.slice(0,fProjFrom+1).map(function(v){return Math.abs(v);}));

        noteParts.push('Inflow/Outflow chart: one bar per reporting week; the last '+fPROJ_N+' bar'+(fPROJ_N===1?'':'s')+' reflect the '+fPROJ_N+'-week Coverage Weeks (Cw) projection.');

        setTimeout(function(){
          drawFlowForecast('inv-chart-forecast-flow',allBarLabels,fInAll,fOutAll,fProjFrom,fPosSigma,fNegSigma,
            {posColor:'#3b82f6',negColor:'#ef4444',posLabel:'Total Inflow',negLabel:'Total Outflow',axisTitle:'Week'});
        },50);
      }
    }

    var noteEl=af('fc-proj-note');
    if(noteEl) noteEl.textContent=noteParts.join(' ');
  });

  /* ── Descriptive statistics table ─────────────────────────────────────── */
  apiFetch('/investments/forecast-stats',p).then(function(res){
    var tbody=af('fc-stats-tbody');
    if(!tbody) return;
    if(!res.success){ tbody.innerHTML='<tr><td colspan="7" class="fims-empty">No data available</td></tr>'; return; }
    var d=res.data||{};
    var rows=[
      {label:'Account Balance',     key:'balance'},
      {label:'Cash Inflow',         key:'inflow'},
      {label:'Cash Outflow',        key:'outflow'},
      {label:'Investment Placements',key:'placements'}
    ];
    var html='';
    rows.forEach(function(row){
      var s=d[row.key]||{};
      html+='<tr>'+
        '<td><strong>'+row.label+'</strong></td>'+
        '<td class="text-right">'+peso(s.mean)+'</td>'+
        '<td class="text-right">'+peso(s.median)+'</td>'+
        '<td class="text-right">'+peso(s.min)+'</td>'+
        '<td class="text-right">'+peso(s.max)+'</td>'+
        '<td class="text-right">'+peso(s.std_dev)+'</td>'+
        '<td class="text-right">'+(s.n||0)+'</td>'+
      '</tr>';
    });
    tbody.innerHTML=html||'<tr><td colspan="7" class="fims-empty">No data available</td></tr>';
  });
}

/* ══════════════════════════════════════════════════════════════════════════ */
/* TAB 6 · INVESTMENT REPORTS                                                 */
/* ══════════════════════════════════════════════════════════════════════════ */
function loadReportsTab(){
  apiFetch('/investments/report-kpis',{}).then(function(res){
    if(!res.success) return;
    var d=res.data||{};
    /* service returns: active_investments, avg_rate, total_principal, accumulated_interest, total_investment */
    af('rkpi-active').textContent    = d.active_investments||0;
    af('rkpi-avgrate').textContent   = pct(d.avg_rate);
    af('rkpi-principal').textContent = peso(d.total_principal);
    af('rkpi-ytd').textContent       = peso(d.accumulated_interest);
    af('rkpi-value').textContent     = peso(d.total_investment);
  });
  loadReportsLog();
  loadPortfolioAnalytics();
}

var _dtRptLog=null;
function loadReportsLog(){
  if(_dtRptLog){ _dtRptLog.ajax.reload(); return; }
  window._invDtReady.then(function(){
    _dtRptLog=$('#tbl-rpt-log').DataTable({
      serverSide:true, processing:true, searching:false,
      pageLength:_lim,
      order:[[9,'desc']],
      dom:'rtip',
      ajax:function(data,callback){
        var p={draw:data.draw,start:data.start,length:data.length,'order[0][column]':data.order[0].column,'order[0][dir]':data.order[0].dir};
        apiFetch('/investments/reports-log',p).then(function(res){
          if(!res.success){ callback({draw:data.draw,recordsTotal:0,recordsFiltered:0,data:[]}); return; }
          callback({draw:res.draw,recordsTotal:res.recordsTotal,recordsFiltered:res.recordsFiltered,data:res.data||[]});
        }).catch(function(){ callback({draw:data.draw,recordsTotal:0,recordsFiltered:0,data:[]}); });
      },
      columns:[
        { data:null, render:function(d,t,row){ return row.report_id; } },
        { data:null, render:function(d,t,row){ return row.report_name||'—'; } },
        { data:null, render:function(d,t,row){ return (row.report_type||'—').replace(/_/g,' '); } },
        { data:null, render:function(d,t,row){ return row.reporting_period||'—'; } },
        { data:null, render:function(d,t,row){ return row.date_from||'—'; } },
        { data:null, render:function(d,t,row){ return row.date_to||'—'; } },
        { data:null, render:function(d,t,row){ return row.report_format||'—'; } },
        { data:null, render:function(d,t,row){ return row.generated_by_name||'—'; } },
        { data:null, render:function(d,t,row){ return statusBadge(row.generation_status||'COMPLETED'); } },
        { data:null, render:function(d,t,row){ return row.created_at||'—'; } },
      ],
      language:{ processing:'Loading…', emptyTable:'No reports generated yet.', paginate:{previous:'‹',next:'›'} },
      drawCallback:function(){ _moveDtControls('tbl-rpt-log','rptlog-info','rptlog-pagination'); },
    });
  });
}

function loadPortfolioAnalytics(){
  apiFetch('/investments/portfolio-analytics',{}).then(function(res){
    if(!res.success||!res.data) return;
    var d=res.data;
    /* service returns flat row arrays — map each to labels/values */
    setTimeout(function(){
      /* by_type: [{investment_type, count, total}] */
      if(d.by_type&&d.by_type.length)
        drawDonut('inv-chart-port-type',
          d.by_type.map(function(r){return (r.investment_type||'Other').replace(/_/g,' ');}),
          d.by_type.map(function(r){return parseFloat(r.total||0);})
        );

      /* monthly_interest: [{period, interest}] */
      var mon=d.monthly_interest||[];
      if(mon.length)
        drawBar('inv-chart-port-interest',
          mon.map(function(r){return r.period||'?';}),
          mon.map(function(r){return parseFloat(r.interest||0);}),
          {colors:['#6366f1']}
        );

      /* by_bank: [{bank, total}] */
      if(d.by_bank&&d.by_bank.length)
        drawDonut('inv-chart-port-bank',
          d.by_bank.map(function(r){return r.bank||'Unknown';}),
          d.by_bank.map(function(r){return parseFloat(r.total||0);})
        );

      /* by_maturity: [{bucket, count, total}] */
      if(d.by_maturity&&d.by_maturity.length)
        drawBar('inv-chart-port-maturity',
          d.by_maturity.map(function(r){return r.bucket||'?';}),
          d.by_maturity.map(function(r){return parseFloat(r.total||0);}),
          {colors:['#f59e0b']}
        );
    },80);
  });
}

function triggerReport(type){
  if(af('rpt-type')) af('rpt-type').value=type;
  if(af('rpt-name')) af('rpt-name').value=type.replace(/_/g,' ');
}

function generateReport(){
  var name=af('rpt-name').value.trim();
  var type=af('rpt-type').value;
  if(!name){ alert('Report name is required.'); return; }
  if(!type){ alert('Report type is required.'); return; }
  var payload={
    report_name: name,
    report_type: type,
    reporting_period: af('rpt-period').value||'',
    date_from:   af('rpt-from').value||null,
    date_to:     af('rpt-to').value||null,
    fund_classification_filter: af('rpt-fund').value||null,
    report_format: af('rpt-format').value||'PDF',
    generated_by_name: (ew.UserName||'System')
  };
  apiPost('/investments/reports-log',payload).then(function(res){
    if(!res.success){ alert('Error: '+res.message); return; }
    alert('Report logged successfully.');
    loadReportsLog();
  });
}

/* ══════════════════════════════════════════════════════════════════════════ */
/* PLACEMENT MODAL                                                            */
/* ══════════════════════════════════════════════════════════════════════════ */
/* Shows/hides the manual "Specify investment type" input when Investment
   Type = Other, and re-generates the Ref # since its prefix depends on type. */
function onPlacTypeChange(){
  var isOther=af('fPlacType').value==='OTHER';
  af('fPlacTypeOther').style.display=isOther?'block':'none';
  if(!isOther) af('fPlacTypeOther').value='';
  if(!af('fPlacId').value) refreshNextRefNo();
}

/* Proposed Name auto-fills as the selected bank account's name, refreshed
   whenever the bank changes — but never overwrites text the user has typed
   themselves. The available balance for the selected account is surfaced
   right under the dropdown. */
function updateProposedName(){
  var proposed=af('fPlacProposed');
  if(proposed.dataset.userEdited && proposed.value.trim()) return;
  var bank=_bankAccounts.find(function(b){return String(b.bank_account_id)===String(af('fPlacBank').value);});
  proposed.value=bank?bank.account_name:'';
}

function onPlacBankChange(){
  var id=af('fPlacBank').value;
  var bal=af('fPlacBalance');
  var bank=_bankAccounts.find(function(b){return String(b.bank_account_id)===String(id);});
  if(bank){
    var available=parseFloat(bank.available_balance)||0;
    // Flags a zero/negative balance the moment the account is picked, before
    // an amount is even typed — the fPlacCashWarning banner below only lights
    // up once both a bank AND an amount are present.
    var low=available<=0;
    bal.innerHTML=(low?'<i class="fas fa-triangle-exclamation" style="color:var(--fims-red-text,#991b1b);"></i> '
                      :'<i class="fas fa-wallet"></i> ')
                + 'Available Balance: <strong'+(low?' style="color:var(--fims-red-text,#991b1b);"':'')+'>'+peso(available)+'</strong>';
  } else {
    bal.innerHTML='';
  }
  updateProposedName();
  checkPlacementCashWarning();
}

/* Live heads-up in the modal itself — the server still has the final say
   (saveInvestment/updateInvestment/updatePlacementStatus all block a
   CONFIRMED placement the account can't cover), but surfacing it here means
   the preparer sees it before clicking Save instead of after. Shown for any
   status, not just CONFIRMED, since knowing the account is short is useful
   even while the placement is still just a request. */
function checkPlacementCashWarning(){
  var warn=af('fPlacCashWarning');
  var id=af('fPlacBank').value;
  var bank=_bankAccounts.find(function(b){return String(b.bank_account_id)===String(id);});
  var amount=parseFloat(uncomma(af('fPlacPrincipal').value))||0;
  if(!bank||!amount){ warn.style.display='none'; return; }
  var available=parseFloat(bank.available_balance)||0;
  if(amount>available){
    af('fPlacCashWarningText').textContent='This exceeds the account\'s available balance ('+peso(available)+'). A placement confirmed against this account will be blocked until funds are sufficient.';
    warn.style.display='flex';
  } else {
    warn.style.display='none';
  }
}

var PLAC_TYPE_PREFIX={TIME_DEPOSIT:'TD',MONEY_MARKET:'MM',TREASURY_BILL:'TB',BOND:'BD'};

/* Fetches the next auto-generated Reference # for the currently selected
   investment type (Other > its manual text, if provided) — skipped when
   editing an existing record, whose ref # is already assigned. The field is
   read-only, so if the lookup fails there'd be no way for the user to fill
   it in themselves — a client-side fallback (prefix-year-random suffix)
   guarantees it's never left blank; it just gets overwritten once the real
   next-in-sequence number comes back from the server, if it does. */
function refreshNextRefNo(){
  if(af('fPlacId').value) return;
  var type=af('fPlacType').value;
  var prefix=PLAC_TYPE_PREFIX[type]||'IN';
  if(type==='OTHER') type=af('fPlacTypeOther').value||'OTHER';
  af('fPlacRefNo').value=prefix+'-'+new Date().getFullYear()+'-'+String(Math.floor(Math.random()*9000)+1000);
  apiFetch('/investments/lookups/next-ref',{investment_type:type}).then(function(res){
    if(res&&res.success) af('fPlacRefNo').value=res.data.reference_no;
  }).catch(function(){ /* keep the fallback value already in the field */ });
}

/* Rolls a date forward off a weekend onto the next Monday — banks don't
   settle placements on Sat/Sun, so a maturity date that lands there moves
   to the next business day instead. */
function skipWeekend(d){
  var day=d.getDay(); // 0=Sun, 6=Sat
  if(day===6) d.setDate(d.getDate()+2);
  else if(day===0) d.setDate(d.getDate()+1);
  return d;
}

/* Maturity Date = Placement Date + Investment Term (days), then +1 day —
   the day after the term lapses is the day the placement actually matures —
   rolled forward to the next business day if that lands on a weekend. */
function computeMaturityDate(){
  var dateVal=af('fPlacDate').value;
  var term=parseInt(af('fPlacTerm').value||0,10);
  if(!dateVal||!term){ af('fPlacMaturity').value=''; return; }
  var d=new Date(dateVal+'T00:00:00');
  d.setDate(d.getDate()+term+1);
  skipWeekend(d);
  /* toISOString() converts to UTC first, which shifts the date backward a
     day in positive-offset timezones (e.g. UTC+8) — build the string from
     local date parts instead. */
  var mm=('0'+(d.getMonth()+1)).slice(-2), dd=('0'+d.getDate()).slice(-2);
  af('fPlacMaturity').value=d.getFullYear()+'-'+mm+'-'+dd;
}

/* Thousands-separator formatting for the Principal Amount field, which is a
   text input (not type=number) precisely so it can display commas while
   typing. Keeps the caret pinned to the end — simplest correct behavior for
   a field that's typically typed left-to-right without mid-string edits. */
function formatCommaInput(el){
  var raw=el.value.replace(/[^\d.]/g,'');
  var parts=raw.split('.');
  var intPart=parts[0].replace(/\B(?=(\d{3})+(?!\d))/g,',');
  el.value=parts.length>1?intPart+'.'+parts[1].slice(0,2):intPart;
}
function uncomma(v){ return String(v||'').replace(/,/g,''); }

/* New placements keep Maturity Date auto-computed/locked (Placement Date +
   Term is the trustworthy source); editing an existing placement allows a
   manual override, e.g. an actual bank-confirmed maturity date that drifted
   from the original formula. */
function setMaturityEditable(editable){
  var el=af('fPlacMaturity');
  el.readOnly=!editable;
  el.style.background=editable?'':'var(--fims-surface-alt,#f3f4f6)';
}

function openPlacementModal(){
  af('inv-plac-modal-title').textContent='New Placement Request';
  af('fPlacId').value='';
  ['fPlacRefNo','fPlacProposed','fPlacPrincipal','fPlacRate','fPlacTerm','fPlacDate','fPlacMaturity','fPlacRemarks','fPlacTypeOther','fPlacGdrive'].forEach(function(id){var el=af(id);if(el)el.value='';});
  setMaturityEditable(false);
  af('fPlacProposed').dataset.userEdited='';
  af('fPlacType').value='TIME_DEPOSIT';
  af('fPlacTypeOther').style.display='none';
  af('fPlacFund').value='';
  af('fPlacBank').value='';
  af('fPlacBalance').textContent='';
  af('fPlacStatus').value='FOR_REVIEW';
  af('fPlacFY').value='<?= $currentYear ?>';
  af('fPlacCashWarning').style.display='none';
  af('inv-plac-modal').style.display='flex';
  refreshNextRefNo();
  updateProposedName();
}

function closePlacementModal(){ af('inv-plac-modal').style.display='none'; }

function editPlacement(id){
  apiFetch('/investments/'+id,{}).then(function(res){
    if(!res.success||!res.data){ alert('Failed to load investment.'); return; }
    var r=res.data;
    af('inv-plac-modal-title').textContent='Edit Investment';
    af('fPlacId').value=r.investment_id;
    af('fPlacRefNo').value=r.reference_no||'';
    var stdTypes=['TIME_DEPOSIT','MONEY_MARKET','TREASURY_BILL','BOND'];
    if(r.investment_type && stdTypes.indexOf(r.investment_type)===-1){
      af('fPlacType').value='OTHER';
      af('fPlacTypeOther').value=r.investment_type;
      af('fPlacTypeOther').style.display='block';
    } else {
      af('fPlacType').value=r.investment_type||'TIME_DEPOSIT';
      af('fPlacTypeOther').style.display='none';
      af('fPlacTypeOther').value='';
    }
    af('fPlacBank').value=r.bank_account_id||'';
    onPlacBankChange();
    af('fPlacFund').value=r.fund_classification||'';
    af('fPlacProposed').value=r.proposed_name||'';
    af('fPlacProposed').dataset.userEdited='1';
    af('fPlacFundSrc').value=r.fund_source_id||'';
    af('fPlacPrincipal').value=r.principal_amount?Number(r.principal_amount).toLocaleString('en-US',{minimumFractionDigits:2,maximumFractionDigits:2}):'';
    af('fPlacRate').value=r.interest_rate||'';
    af('fPlacTerm').value=r.investment_term||r.duration_days||'';
    af('fPlacDate').value=r.investment_date||'';
    setMaturityEditable(true);
    af('fPlacMaturity').value=r.maturity_date||'';
    af('fPlacStatus').value=r.placement_status||r.status||'FOR_REVIEW';
    af('fPlacFY').value=r.fiscal_year||'<?= $currentYear ?>';
    af('fPlacRemarks').value=r.remarks||'';
    af('fPlacGdrive').value=r.gdrive_link||'';
    // Re-check now that principal_amount is actually populated — the
    // earlier onPlacBankChange() call above ran before this field was set,
    // so it always saw amount=0 and skipped the warning.
    checkPlacementCashWarning();
    af('inv-plac-modal').style.display='flex';
  });
}

function submitPlacement(){
  var id=af('fPlacId').value;
  var refNo=af('fPlacRefNo').value.trim();
  var principal=uncomma(af('fPlacPrincipal').value);
  var rate=af('fPlacRate').value;
  var invType=af('fPlacType').value;
  if(invType==='OTHER'){
    invType=af('fPlacTypeOther').value.trim();
    if(!invType){ alert('Please specify the investment type.'); return; }
  }
  if(!refNo){ alert('Reference # is required.'); return; }
  if(!principal){ alert('Principal amount is required.'); return; }
  if(!rate){ alert('Interest rate is required.'); return; }
  var payload={
    reference_no: refNo,
    investment_type: invType,
    bank_account_id: af('fPlacBank').value||null,
    fund_classification: af('fPlacFund').value||null,
    fund_source_id: af('fPlacFundSrc').value||null,
    proposed_name: af('fPlacProposed').value||null,
    principal_amount: principal,
    interest_rate: rate,
    investment_term: af('fPlacTerm').value||null,
    duration_days: af('fPlacTerm').value||null,
    investment_date: af('fPlacDate').value||null,
    maturity_date:   af('fPlacMaturity').value||null,
    placement_status: af('fPlacStatus').value,
    status: af('fPlacStatus').value==='CONFIRMED'?'ACTIVE':'ACTIVE',
    fiscal_year: af('fPlacFY').value||'<?= $currentYear ?>',
    remarks: af('fPlacRemarks').value,
    gdrive_link: af('fPlacGdrive').value.trim()||null
  };
  var url=id?'/investments/'+id:'/investments';
  var method=id?'PUT':'POST';
  apiPost(url,payload,method).then(function(res){
    if(!res.success){ showErrorModal(res.message); return; }
    closePlacementModal();
    _tabLoaded.dashboard=false; _tabLoaded.placement=false;
    loadDashboard();
    if(_tabLoaded.placement||af('invm-panel-placement').style.display!=='none') loadPlacementTab();
  });
}

/* ══════════════════════════════════════════════════════════════════════════ */
/* INTEREST MODAL                                                             */
/* ══════════════════════════════════════════════════════════════════════════ */
function openInterestModal(){
  ['fIntDate','fIntAmount','fIntRef','fIntRemarks'].forEach(function(id){var el=af(id);if(el)el.value='';});
  af('fIntType').value='INTEREST';
  af('inv-int-modal').style.display='flex';
}
function closeInterestModal(){ af('inv-int-modal').style.display='none'; }

function submitInterestLog(){
  var invId=af('fIntInvId').value;
  var date=af('fIntDate').value;
  var amount=af('fIntAmount').value;
  if(!invId){ alert('Investment is required.'); return; }
  if(!date)  { alert('Transaction date is required.'); return; }
  if(!amount){ alert('Amount is required.'); return; }
  apiPost('/investments/interest-log',{
    investment_id: invId,
    transaction_date: date,
    transaction_type: af('fIntType').value,
    amount: amount,
    reference_no: af('fIntRef').value||null,
    remarks: af('fIntRemarks').value||null
  }).then(function(res){
    if(!res.success){ alert('Error: '+res.message); return; }
    closeInterestModal();
    _tabLoaded.interest=false; loadInterestTab();
  });
}

/* ══════════════════════════════════════════════════════════════════════════ */
/* MATURITY DECISION MODAL                                                    */
/* ══════════════════════════════════════════════════════════════════════════ */
function openMaturityModal(id, ref){
  af('fMatId').value=id;
  af('fMatRef').textContent=ref;
  af('fMatAction').value='ROLL_OVER';
  af('fMatRemarks').value='';
  af('inv-mat-modal').style.display='flex';
}
function closeMaturityModal(){ af('inv-mat-modal').style.display='none'; }

function submitMaturityDecision(){
  var id=af('fMatId').value;
  var action=af('fMatAction').value;
  if(!action){ alert('Please select a maturity action.'); return; }
  apiPost('/investments/'+id+'/maturity-decision',{
    maturity_action: action,
    maturity_decision_remarks: af('fMatRemarks').value||''
  },'PATCH').then(function(res){
    if(!res.success){ alert('Error: '+res.message); return; }
    closeMaturityModal();
    _tabLoaded.maturity=false; loadMaturityTab();
  });
}

/* ══════════════════════════════════════════════════════════════════════════ */
/* INVESTMENT PROPOSAL — per bank account, generated from the Forecast tab's  */
/* already-computed liquidity assessment (see loadForecast()/_lastForecastKpis)*/
/* ══════════════════════════════════════════════════════════════════════════ */

function openProposalModal(){
  var bankId=(af('fc-bank')&&af('fc-bank').value)||'';
  if(!bankId){ alert('Select a specific Bank Account in the filter above first — the proposal is generated per account.'); return; }
  if(!_lastForecastKpis || _lastForecastKpis.bank_account_id!==bankId){
    alert('Click Refresh first so the liquidity assessment reflects the selected account.');
    return;
  }
  var acct=_bankAccounts.find(function(b){return String(b.bank_account_id)===String(bankId);})||{};
  af('fPropAccount').textContent=(acct.account_name||'—')+(acct.account_number?' ('+acct.account_number+')':'');
  af('fPropInvestible').textContent=peso(_lastForecastKpis.investable_amount);
  af('fPropAmount').value=_lastForecastKpis.investable_amount>0
    ? _lastForecastKpis.investable_amount.toFixed(2) : '';
  af('fPropTerm').value='';
  af('fPropRate').value='';
  updateProposalEstimate();
  af('inv-proposal-modal').style.display='flex';
}
function closeProposalModal(){ af('inv-proposal-modal').style.display='none'; }

function updateProposalEstimate(){
  var amt=parseFloat(af('fPropAmount').value||0);
  var term=parseFloat(af('fPropTerm').value||0);
  var rate=parseFloat(af('fPropRate').value||0);
  var income=amt*(rate/100)*(term/365);
  af('fPropEstIncome').textContent=(amt>0&&term>0&&rate>0) ? peso(income) : '—';
}

/* Builds the "Dashboard-Generated Investment Proposal" assessment sheet —
   a decision-support printout straight from the Forecast tab's own numbers
   (Section A/B account + liquidity figures) plus whatever the user typed
   into the modal (Section C proposed placement). This is NOT a placement
   request — it writes nothing to treasury.investments; the sheet's own
   footer disclaimer says as much ("does not constitute approval or
   authorization of an investment placement"). Actually placing the
   investment still goes through the Placement Processing tab's own form. */
function _fmtProposalDate(dateStr){
  if(!dateStr) return '—';
  var d=new Date(dateStr+'T00:00:00');
  return d.toLocaleDateString('en-PH',{year:'numeric',month:'long',day:'numeric'});
}

function submitInvestmentProposal(){
  var k=_lastForecastKpis;
  if(!k||!k.bank_account_id){ alert('Select a specific Bank Account in the Forecast filter first.'); return; }
  var amount=parseFloat(af('fPropAmount').value||0);
  var term=af('fPropTerm').value||'';
  var rate=parseFloat(af('fPropRate').value||0);
  if(!amount){ alert('Investment Amount is required.'); return; }
  if(!term)  { alert('Investment Term is required.'); return; }
  if(!rate)  { alert('Interest Rate is required.'); return; }

  var acct=_bankAccounts.find(function(b){return String(b.bank_account_id)===String(k.bank_account_id);})||{};
  var asOf=_fmtProposalDate(k.as_of_date);
  var today=new Date().toLocaleDateString('en-PH',{year:'numeric',month:'long',day:'numeric'});
  var projectedBalanceAfter=k.closing_balance-amount;
  var grossIncome=amount*(rate/100)*(parseFloat(term)/365);

  var row=function(label,value,opts){
    opts=opts||{};
    var w=opts.bold?'font-weight:700;':'';
    return '<tr>'+
      '<td style="padding:3px 4px 3px '+(opts.indent||16)+'px;'+w+'">'+label+'</td>'+
      '<td style="padding:3px 4px;text-align:right;width:12px;'+w+'">'+(opts.noPeso?'':'₱')+'</td>'+
      '<td style="padding:3px 4px;border-bottom:1px solid #000;text-align:right;min-width:140px;'+w+'">'+value+'</td>'+
    '</tr>';
  };
  var sectionHeader=function(letter,title){
    return '<tr><td colspan="3" style="padding:10px 4px 4px;font-weight:700;">'+letter+'.&nbsp;&nbsp;'+title+'</td></tr>';
  };

  var html = '<!DOCTYPE html><html><head><meta charset="utf-8">'+
    '<title>Dashboard-Generated Investment Proposal</title>'+
    '<style>'+
    '@page{size:A4 portrait;margin:15mm 18mm}'+
    '*{box-sizing:border-box;}'+
    'body{font-family:Arial,sans-serif;font-size:10pt;color:#000;background:#fff;padding:14px;}'+
    'table{border-collapse:collapse;width:100%;}'+
    '.outer{border:1px solid #000;padding:14px 18px;}'+
    '</style></head><body>'+
    '<div class="outer">'+
      '<table style="margin-bottom:6px;">'+
        '<tr><td style="font-weight:700;font-size:11pt;">Dashboard-Generated Investment Proposal</td>'+
            '<td style="text-align:right;font-size:9.5pt;">Date: <strong>'+today+'</strong></td></tr>'+
      '</table>'+
      '<table>'+
        '<tr><td></td><td colspan="2" style="text-align:right;font-weight:700;padding:2px 4px;">Amount</td></tr>'+
        sectionHeader('A','Fund/ Source Account Information')+
        row('Account Number:', esc(acct.account_number||'—'), {noPeso:true})+
        row('Account Name:', esc(acct.account_name||'—'), {noPeso:true})+
        row('Available Balance (As of '+asOf+'):', fmt2(k.closing_balance))+
        sectionHeader('B','Liquidity Assessment')+
        row('Available Balance (As of '+asOf+'):', fmt2(k.closing_balance))+
        row('Less: Projected Disbursements:', fmt2(k.projected_disbursements))+
        row('Less: Required Cash Buffer:', fmt2(k.required_cash_buffer))+
        row('Identified Investible Amount:', fmt2(k.investable_amount), {bold:true})+
        row('Projected Balance after Investment:', fmt2(projectedBalanceAfter), {bold:true})+
        sectionHeader('C','Proposed Investment Placement')+
        row('Investment Amount:', fmt2(amount))+
        row('Investment Term/ Tenor:', esc(term)+' days', {noPeso:true})+
        row('Interest Rate:', rate.toFixed(4)+'% p.a.', {noPeso:true})+
        row('Estimated Gross Interest Income:', fmt2(grossIncome))+
      '</table>'+
      '<div style="margin-top:16px;font-size:8pt;font-style:italic;color:#333;line-height:1.4;">'+
        'This dashboard-generated investment assessment provides decision-support information based on the '+
        'available balance, projected disbursements, required cash buffer, and estimated investment returns. '+
        'It does not constitute approval or authorization of an investment placement. Final investment decisions '+
        'remain subject to management approval, prevailing market conditions, applicable government rules and '+
        'regulations, and existing NHA policies and procedures.'+
      '</div>'+
    '</div>'+
    '</body></html>';

  function esc(s){ var d=document.createElement('div'); d.textContent=s; return d.innerHTML; }
  function fmt2(v){ return parseFloat(v||0).toLocaleString('en-PH',{minimumFractionDigits:2,maximumFractionDigits:2}); }

  closeProposalModal();
  var frame=af('inv-proposal-print-frame');
  var doc=frame.contentWindow.document;
  doc.open();
  doc.write(html);
  doc.close();
  af('inv-proposal-print-modal').style.display='flex';
}
function closeProposalPrintModal(){ af('inv-proposal-print-modal').style.display='none'; }
function printProposalDocument(){
  var frame=af('inv-proposal-print-frame');
  if(frame&&frame.contentWindow) frame.contentWindow.print();
}

/* ══════════════════════════════════════════════════════════════════════════ */
/* INIT                                                                       */
/* ══════════════════════════════════════════════════════════════════════════ */
function init(){
  /* populate fiscal year selects */
  apiFetch('/investments/lookups/fiscal-years',{}).then(function(res){
    var opts=(res.data||[]).map(function(r){
      var sel=r.fiscal_year==<?= $currentYear ?>?' selected':'';
      return '<option value="'+r.fiscal_year+'"'+sel+'>'+r.fiscal_year+'</option>';
    }).join('');
    ['dash-fy'].forEach(function(id){var el=af(id);if(el)el.insertAdjacentHTML('beforeend',opts);});
    loadDashboard();
  });

  /* populate bank account selects */
  apiFetch('/investments/lookups/bank-accounts',{}).then(function(res){
    _bankAccounts=res.data||[];
    var opts=_bankAccounts.map(function(b){
      return '<option value="'+b.bank_account_id+'">'+b.account_name+(b.account_number?' ('+b.account_number+')':'')+'</option>';
    }).join('');
    ['fPlacBank','fc-bank','dash-bank'].forEach(function(id){var el=af(id);if(el)el.insertAdjacentHTML('beforeend',opts);});
  });

  /* populate fund source selects */
  apiFetch('/investments/lookups/fund-sources',{}).then(function(res){
    _fundSources=res.data||[];
    var opts=_fundSources.map(function(f){
      return '<option value="'+f.fund_source_id+'">'+f.source_name+'</option>';
    }).join('');
    ['fPlacFundSrc'].forEach(function(id){var el=af(id);if(el)el.insertAdjacentHTML('beforeend',opts);});
  });

  /* populate interest modal investment dropdown with active investments */
  apiFetch('/investments/list',{status:'ACTIVE',limit:200}).then(function(res){
    _allInvestments=res.data||[];
    var opts=_allInvestments.map(function(r){
      return '<option value="'+r.investment_id+'">'+r.reference_no+' — '+(r.account_name||r.bank_name||'')+'</option>';
    }).join('');
    var el=af('fIntInvId'); if(el) el.insertAdjacentHTML('beforeend',opts);
  });
}

/* expose globals needed by inline onclick */
window._pg=_pg;
window.switchTab=switchTab;
window.loadDashboard=loadDashboard;
window.clearDashboardFilters=clearDashboardFilters;
window.loadSchedule=loadSchedule;
window.debSched=debSched;
window.openPlacementModal=openPlacementModal;
window.closePlacementModal=closePlacementModal;
window.editPlacement=editPlacement;
window.submitPlacement=submitPlacement;
window.onPlacTypeChange=onPlacTypeChange;
window.onPlacBankChange=onPlacBankChange;
window.formatCommaInput=formatCommaInput;
window.computeMaturityDate=computeMaturityDate;
window.openAdvanceModal=openAdvanceModal;
window.closeAdvanceModal=closeAdvanceModal;
window.confirmAdvanceStatus=confirmAdvanceStatus;
window.showErrorModal=showErrorModal;
window.closeErrorModal=closeErrorModal;
window.closeConfirmModal=closeConfirmModal;
window._confirmModalYes=_confirmModalYes;
window.loadPlacementRequests=loadPlacementRequests;
window.openInterestModal=openInterestModal;
window.closeInterestModal=closeInterestModal;
window.submitInterestLog=submitInterestLog;
window.validateInterest=validateInterest;
window.rejectInterest=rejectInterest;
window.loadInterestLog=loadInterestLog;
window.loadUpcomingMaturities=loadUpcomingMaturities;
window.openMaturityModal=openMaturityModal;
window.closeMaturityModal=closeMaturityModal;
window.submitMaturityDecision=submitMaturityDecision;
window.loadForecast=loadForecast;
window.triggerReport=triggerReport;
window.generateReport=generateReport;
window.openProposalModal=openProposalModal;
window.closeProposalModal=closeProposalModal;
window.updateProposalEstimate=updateProposalEstimate;
window.submitInvestmentProposal=submitInvestmentProposal;
window.closeProposalPrintModal=closeProposalPrintModal;
window.printProposalDocument=printProposalDocument;

init();
})();
</script>
