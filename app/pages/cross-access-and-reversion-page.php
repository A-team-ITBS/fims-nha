<?php
namespace PHPMaker2024\FIMS;

/**
 * Cross Access & Reversion of Cash — ported from _assets/TREASURY/app/pages/crossaccessofcash.php.
 *
 * "Cash Movements" is NOT a separate table/workflow — it's the same generic FTLA module
 * (fims.fund_transfers, FtlaService — see app/pages/ftla-page.php) this page calls directly,
 * scoped client-side to transfer_type IN ('CROSS_ACCESS','INTER_ACCOUNT','POOL_MOVEMENT',
 * 'REVERSION'): GET/POST ftla/list, ftla/{id}, ftla/add, ftla/update/{id}, ftla/bank-accounts,
 * ftla/workflow-meta. Status advance reuses the exact same "Advance to: next step" pattern as
 * ftla-page.php's own Status Tracking modal (one linear next-step button, not a full branching
 * state machine UI) — see that file's _advanceStatus()/_openStatusTrack() for the original.
 *
 * Cash Pooling (fims.cash_pools/cash_pool_requests, CrossAccessService) was merged into the
 * Request Movement form: a Pool Movement was already nothing but N ordinary fund_transfers rows
 * (one per From account swept into one To account), created by looping FtlaService::create() —
 * a pool definition's only real job was remembering which accounts could be checked together.
 * A CROSS_ACCESS request can split across several From accounts (ca_mvAddFromLeg()'s "+ Add
 * Account" rows) instead of the single main From Account — the moment a row is added, the main
 * From Account/Transfer Amount fields are disabled and cleared (ca_mvSyncMainFromState()); the
 * first row becomes the request's own from_bank_account_id/transfer_amount (unchanged columns),
 * the rest are stored/replayed as cross_access_requests.additional_from_legs (JSONB), creating
 * one fund_transfers row per leg on approval, same as createPoolMovement() always did. With no
 * rows added, the main From Account/Transfer Amount are used as the sole leg, same as before this
 * capability existed. The old cash_pools/cash_pool_requests
 * tables and CrossAccessService methods (getPools/savePool/.../createPoolMovement()) are left in
 * place, unused, rather than dropped — no other code reads them (see git history around the
 * merge for the removed UI if they're ever needed again), and any already-approved pools' own
 * historical POOL_MOVEMENT fund_transfers rows still show up in Cash Movements exactly as before.
 *
 * NOT ported: TREASURY's separate "Cash Reversions" tab (its own reversion_type/fiscal-year
 * tracking table + service) — REVERSION here is just one more transfer_type value on the
 * same generic FTLA record, filterable in Cash Movements like any other type.
 */
$apiBase     = Config('API.FIMS_URL');
$apiBaseUrl  = json_encode(rtrim((string) $apiBase, '/') . '/');
?>
<link rel="stylesheet" href="/_shared/css/nha-fims.css?v=<?= @filemtime($_SERVER['DOCUMENT_ROOT'] . '/_shared/css/nha-fims.css') ?>" />
<style>
    /* Request Movement's "Split Across Multiple From Accounts" rows (Cross Access only — the
       merged-in Cash Pooling capability: several From accounts swept into one To Account on one
       request, replacing the single From Account/Transfer Amount above once used). */
    #ca-mv-from-extra-list .ca-mv-from-row-wrap { margin-bottom: 8px; }
    #ca-mv-from-extra-list .ca-mv-from-row { display: flex; align-items: center; gap: 8px; }
    #ca-mv-from-extra-list .ca-mv-from-row select { flex: 1 1 auto; }
    #ca-mv-from-extra-list .ca-mv-from-row input { width: 150px; flex: 0 0 150px; text-align: right; }
    #ca-mv-from-extra-list .ca-mv-from-row button { flex: 0 0 auto; }
    #ca-mv-from-extra-list .ca-mv-from-row-balance { margin-top: 2px; }

    /* Notify FMD's "Sending…" indicator — indeterminate (no real % to report, it's one quick
       POST), same idea as a browser's own top-of-page loading bar. */
    .ca-progress-track { margin-top: 12px; height: 4px; border-radius: 2px; background: var(--afims-surface-subtle, #F4F7FA); overflow: hidden; }
    .ca-progress-track .ca-progress-bar { width: 40%; height: 100%; border-radius: 2px; background: var(--afims-heading-fill, #000E3E); animation: ca-progress-slide 1.1s ease-in-out infinite; }
    @keyframes ca-progress-slide { 0% { transform: translateX(-100%); } 100% { transform: translateX(250%); } }

    /* Notify FMD's live preview of the actual notification (subject + body) FMD will receive. */
    .ca-notify-preview { border: 1px solid var(--afims-border, #E4ECF2); border-radius: 8px; padding: 10px 12px; background: var(--afims-surface-subtle, #F4F7FA); }
    .ca-notify-preview-subject { font-size: 13px; font-weight: 700; color: var(--txt); margin-bottom: 4px; }
    .ca-notify-preview-body { font-size: 12.5px; color: var(--afims-text-muted, #62657E); white-space: pre-wrap; overflow-wrap: break-word; }

    /* FMD's own deep-link preview (ca-modal-dv-notice) — the DV card Treasury's notification
       points at, styled as a proper summary card instead of a plain confirm-dialog sentence. */
    .ca-dv-notice { text-align: center; }
    .ca-dv-notice-icon { width: 48px; height: 48px; margin: 0 auto 14px; border-radius: 50%; background: var(--afims-primary-bg, #EAF1FF); color: var(--afims-heading-fill, #000E3E); display: flex; align-items: center; justify-content: center; }
    .ca-dv-notice-icon svg { width: 24px; height: 24px; }
    .ca-dv-notice-lead { font-size: 13.5px; color: var(--afims-text-muted, #62657E); margin: 0 0 14px; line-height: 1.5; }
    .ca-dv-notice-card { border: 1px solid var(--afims-border, #E4ECF2); border-left: 4px solid var(--afims-heading-fill, #000E3E); border-radius: 8px; padding: 14px 16px; text-align: left; background: var(--afims-surface-subtle, #F4F7FA); }
    .ca-dv-notice-no { font-family: "IBM Plex Mono", monospace; font-size: 13px; font-weight: 700; color: var(--afims-heading-fill, #000E3E); letter-spacing: .2px; }
    .ca-dv-notice-claimant { font-size: 13.5px; color: var(--txt); margin-top: 3px; }
    .ca-dv-notice-amount { font-size: 18px; font-weight: 700; color: var(--txt); margin-top: 8px; font-variant-numeric: tabular-nums; }
    /* Status line — a stepper card: one numbered/checked node per stage, tagged with whose hands
       it is in (Treasury / FMD), plus a banner stating who the transaction is waiting on. */
    .ca-sl { background: #fff; border: 1px solid #E1E8EF; border-radius: 8px; padding: 8px 12px 8px; min-width: 300px; box-shadow: 0 1px 2px rgba(16,24,40,.04); }
    .ca-sl-banner { display: flex; align-items: center; justify-content: center; text-align: center; gap: 8px; font-size: 12px; color: #3d4b5a; background: #EAF0FB; border-radius: 6px; padding: 4px 10px; margin-bottom: 8px; }
    .ca-sl-banner.fmd { background: #FFF8EA; }
    .ca-sl-banner.done { background: #EEF8F2; }
    .ca-sl-banner.bad { background: #FDF0F0; }
    .ca-sl-banner b { color: #1c2733; }
    .ca-sl-steps { display: flex; align-items: flex-start; }
    .ca-sl-step { display: flex; flex-direction: column; align-items: center; flex: 1 1 0; min-width: 0; position: relative; text-align: center; padding: 0 4px; }
    .ca-sl-step + .ca-sl-step::before { content: ''; position: absolute; top: 11px; right: 50%; width: 100%; height: 2px; border-radius: 2px; background: #E1E8EF; z-index: 0; }
    .ca-sl-step.done::before, .ca-sl-step.current::before, .ca-sl-step.bad::before { background: #2E9E5B; }
    .ca-sl-step.bad::before { background: #D64545; }
    .ca-sl-node { width: 24px; height: 24px; border-radius: 50%; display: flex; align-items: center; justify-content: center; font-size: 12px; font-weight: 700; z-index: 1; box-sizing: border-box; background: #fff; border: 2px solid #D5DEE6; color: #8795A4; }
    .ca-sl-node svg { width: 12px; height: 12px; }
    .ca-sl-step.done .ca-sl-node { background: #2E9E5B; border-color: #2E9E5B; color: #fff; }
    .ca-sl-step.current .ca-sl-node { border-color: #0035A9; color: #0035A9; box-shadow: 0 0 0 4px rgba(0,53,169,.14); animation: ca-sl-pulse 1.8s ease-in-out infinite; }
    .ca-sl-step.current.fmd .ca-sl-node { border-color: #D98E04; color: #D98E04; box-shadow: 0 0 0 4px rgba(217,142,4,.16); animation-name: ca-sl-pulse-fmd; }
    .ca-sl-step.bad .ca-sl-node { background: #D64545; border-color: #D64545; color: #fff; }
    @keyframes ca-sl-pulse { 50% { box-shadow: 0 0 0 7px rgba(0,53,169,.05); } }
    @keyframes ca-sl-pulse-fmd { 50% { box-shadow: 0 0 0 7px rgba(217,142,4,.06); } }
    .ca-sl-lbl { font-size: 11.5px; line-height: 1.15; margin-top: 4px; color: #8795A4; font-weight: 500; }
    .ca-sl-step.done .ca-sl-lbl, .ca-sl-step.current .ca-sl-lbl { color: #1c2733; font-weight: 600; }
    .ca-sl-step.bad .ca-sl-lbl { color: #B42B2B; font-weight: 600; }
    .ca-sl-sub { font-size: 10px; line-height: 1.1; color: #8795A4; margin-top: 1px; }
    .ca-sl-sub:empty { display: none; }
    .ca-sl-own { display: inline-block; margin-top: 3px; font-size: 9px; font-weight: 700; letter-spacing: .4px; text-transform: uppercase; padding: 1px 7px; border-radius: 999px; }
    .ca-sl-own.treasury { background: #E6EDFB; color: #0035A9; }
    .ca-sl-own.fmd { background: #FFF0D1; color: #8A5A00; }
    .ca-sl-step.todo .ca-sl-own { opacity: .55; }
    .ca-mr-row { cursor: pointer; }
    .ca-mr-row.open > td { background: var(--afims-surface-subtle, #F4F7FA); }
    .ca-sl-row > td { background: var(--afims-surface-subtle, #F4F7FA); padding: 2px 16px 8px; }
    .ca-dt { display: grid; grid-template-columns: repeat(auto-fit, minmax(210px, 1fr)); gap: 6px 20px; max-width: none; margin: 6px 0 0; padding: 8px 14px; background: #fff; border: 1px solid #E1E8EF; border-radius: 10px; }
    .ca-dt-item { display: flex; flex-direction: column; gap: 0; min-width: 0; }
    .ca-dt-l { font-size: 10px; font-weight: 700; letter-spacing: .4px; text-transform: uppercase; color: #8795A4; }
    .ca-dt-v { font-size: 12.5px; color: #1c2733; overflow-wrap: anywhere; }
    .ca-sl-row .ca-sl { max-width: none; width: 100%; margin: 0; }
</style>

<div id="ca-root" class="nha-root">

    <div class="nha-hdr">
        <div class="nha-hdr-l">
            <div class="nha-hdr-ico">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" width="24" height="24">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M8 7h12m0 0l-4-4m4 4l-4 4M16 17H4m0 0l4 4m-4-4l4-4" />
                </svg>
            </div>
            <div class="nha-hdr-text">
                <h1 class="nha-hdr-title">Cross Access &amp; Reversion of Cash</h1>
            </div>
        </div>
        <div class="nha-hdr-r">
            <button type="button" class="nha-btn-hdr" id="ca-btn-new-movement">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" width="14" height="14">
                    <line x1="12" y1="5" x2="12" y2="19" /><line x1="5" y1="12" x2="19" y2="12" />
                </svg>
                Request Movement
            </button>
            <!-- Treasury-only (see loadMyScope()) — lets Treasury prompt FMD to submit a Cross
                 Access request, e.g. when Treasury notices an account running low, instead of
                 waiting for FMD to notice on its own. See CrossAccessService::notifyFmd(). -->
            <button type="button" class="nha-btn-hdr" id="ca-btn-notify-fmd" style="display:none">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" width="14" height="14">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M15 17h5l-1.4-1.4A2 2 0 0118 14.2V11a6 6 0 10-12 0v3.2a2 2 0 01-.6 1.4L4 17h5m6 0v1a3 3 0 11-6 0v-1m6 0H9" />
                </svg>
                Notify FMD
            </button>
            <button class="nha-btn-hdr" id="ca-btn-refresh" title="Refresh data">
                <svg fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" width="14" height="14">
                    <path stroke-linecap="round" stroke-linejoin="round"
                        d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15" />
                </svg>
                Refresh
            </button>
        </div>
    </div>

    <!-- Summary cards — same blue-outline fims-stat-card family used across the app (Collections, Check Registry, Cash Position, FTLA Preparation) -->
    <div class="fims-stat-grid" id="ca-stats" style="grid-template-columns:repeat(4,1fr)">
        <div class="fims-stat-card fims-card-indigo" data-type="CROSS_ACCESS">
            <div class="fims-stat-top">
                <span class="fims-stat-label">Cross Access</span>
                <span class="fims-stat-icon"><i class="fas fa-right-left"></i></span>
            </div>
            <div class="fims-stat-value">—</div>
            <div class="fims-stat-sub">0 transaction(s) · Pending —</div>
        </div>
        <div class="fims-stat-card fims-card-blue" data-type="INTER_ACCOUNT">
            <div class="fims-stat-top">
                <span class="fims-stat-label">Inter-Account Transfer</span>
                <span class="fims-stat-icon"><i class="fas fa-building-columns"></i></span>
            </div>
            <div class="fims-stat-value">—</div>
            <div class="fims-stat-sub">0 transaction(s) · Pending —</div>
        </div>
        <div class="fims-stat-card fims-card-purple" data-type="POOL_MOVEMENT">
            <div class="fims-stat-top">
                <span class="fims-stat-label">Pool Movement</span>
                <span class="fims-stat-icon"><i class="fas fa-layer-group"></i></span>
            </div>
            <div class="fims-stat-value">—</div>
            <div class="fims-stat-sub">0 transaction(s) · Pending —</div>
        </div>
        <div class="fims-stat-card fims-card-red" id="ca-stat-reversion" style="cursor:pointer" title="Click to view">
            <div class="fims-stat-top">
                <span class="fims-stat-label">Needs Reversion</span>
                <span class="fims-stat-icon"><i class="fas fa-triangle-exclamation"></i></span>
            </div>
            <div class="fims-stat-value">—</div>
            <div class="fims-stat-sub">0 overdue · 0 due soon</div>
        </div>
    </div>

    <!-- Sub-tabs -->
    <div class="nha-tabs no-print" id="ca-tabs" role="tablist">
        <button type="button" class="nha-tab active" data-tab="movements" role="tab">
            <svg fill="none" viewBox="0 0 24 24" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M8 7h12m0 0l-4-4m4 4l-4 4M16 17H4m0 0l4 4m-4-4l4-4"/></svg>
            Movements
        </button>
        <button type="button" class="nha-tab" data-tab="reversion-monitoring" role="tab">
            <svg fill="none" viewBox="0 0 24 24" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 9v4m0 4h.01M10.29 3.86L1.82 18a2 2 0 001.71 3h16.94a2 2 0 001.71-3L13.71 3.86a2 2 0 00-3.42 0z"/></svg>
            Needs Reversion
        </button>
    </div>

    <!-- ═══════════ PANEL: Movements (requests + FTLAs, combined) ═══════════ -->
    <div class="nha-panel active" id="ca-panel-movements">
        <div class="nha-filters no-print">
            <div class="nha-filter-row">
                <div class="nha-filter-group">
                    <label class="nha-filter-label">From Account</label>
                    <select id="ca-f-from" class="nha-filter-select"><option value="">All Accounts</option></select>
                </div>
                <div class="nha-filter-group">
                    <label class="nha-filter-label">To Account</label>
                    <select id="ca-f-to" class="nha-filter-select"><option value="">All Accounts</option></select>
                </div>
                <div class="nha-filter-group">
                    <label class="nha-filter-label">Transfer Type</label>
                    <select id="ca-f-type" class="nha-filter-select">
                        <option value="">All Types</option>
                        <option value="CROSS_ACCESS">Cross Access</option>
                        <option value="INTER_ACCOUNT">Inter-Account Transfer</option>
                        <option value="POOL_MOVEMENT">Pool Movement</option>
                        <option value="REVERSION">Reversion</option>
                    </select>
                </div>
                <div class="nha-filter-group">
                    <label class="nha-filter-label">Status</label>
                    <select id="ca-f-status" class="nha-filter-select">
                        <option value="">All Statuses</option>
                        <optgroup label="Request stage">
                            <option value="req:PENDING">Pending (Treasury review)</option>
                            <option value="req:APPROVED">Approved — awaiting document</option>
                            <option value="req:DOCUMENT_UPLOADED">Document uploaded — FTLA failed</option>
                            <option value="req:REJECTED">Rejected</option>
                        </optgroup>
                        <optgroup label="FTLA status">
                            <option value="ftla:DRAFT">Draft</option>
                            <option value="ftla:FOR_RM_APPROVAL">For RM Approval</option>
                            <option value="ftla:FOR_REVIEW">For Review</option>
                            <option value="ftla:FOR_APPROVAL">For Approval</option>
                            <option value="ftla:APPROVED">Approved</option>
                            <option value="ftla:TRANSMITTED">Transmitted</option>
                            <option value="ftla:VALIDATED">Validated</option>
                            <option value="ftla:SUBMITTED_TO_ACCOUNTING">Submitted to Accounting</option>
                            <option value="ftla:COMPLETED">Completed</option>
                            <option value="ftla:CANCELLED">Cancelled</option>
                        </optgroup>
                    </select>
                </div>
                <div class="nha-filter-group nha-filter-group-search">
                    <label class="nha-filter-label">Search</label>
                    <div class="nha-filter-search-wrap">
                        <svg class="nha-filter-search-icon" width="14" height="14" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-4.35-4.35M17 11A6 6 0 105 11a6 6 0 0012 0z"/>
                        </svg>
                        <input type="text" id="ca-f-search" class="nha-filter-input" placeholder="FTLA # / Purpose…">
                        <button class="nha-filter-clear-btn" id="ca-f-search-clear" hidden type="button">×</button>
                    </div>
                </div>
                <div class="nha-filter-group nha-filter-group-actions">
                    <button type="button" class="nha-btn nha-btn-outline" id="ca-f-reset" title="Clear all filters">Reset</button>
                </div>
            </div>
        </div>

        <div class="nha-table-wrap">
            <div class="nha-tbl-scroll">
                <table class="nha-tbl" id="ca-movements-table">
                    <thead>
                        <tr>
                            <th>#</th><th>Request / FTLA No.</th><th>Date</th><th>Type</th>
                            <th>From Account</th><th>To Account</th>
                            <th class="text-right">Amount</th><th>Due Date</th>
                            <th class="text-center">Status</th><th class="text-center nha-th-actions">Actions</th>
                        </tr>
                    </thead>
                    <tbody id="ca-movements-tbody"><tr><td colspan="10" class="nha-empty">Loading…</td></tr></tbody>
                </table>
            </div>
            <div class="nha-pag-wrap">
                <span id="ca-movements-pag-info">Showing 0 records</span>
                <div class="nha-pag-btns" id="ca-movements-pag-controls"></div>
            </div>
        </div>
    </div>


    <!-- Single shared file input behind "Upload Document" — see pickMovementDocument(). -->
    <input type="file" id="ca-mr-upload-file" style="display:none" accept=".pdf,.doc,.docx,.jpg,.jpeg,.png">

    <!-- ═══════════ PANEL: Reversion Monitoring ═══════════ -->
    <div class="nha-panel" id="ca-panel-reversion-monitoring">
        <div class="nha-filters no-print">
            <div class="nha-filter-row">
                <div class="nha-filter-group">
                    <label class="nha-filter-label">Urgency</label>
                    <select id="ca-rv-urgency" class="nha-filter-select">
                        <option value="">All</option>
                        <option value="OVERDUE">Overdue</option>
                        <option value="DUE_SOON">Due Soon</option>
                        <option value="ON_TRACK">On Track</option>
                        <option value="NO_DUE_DATE">No Due Date</option>
                        <option value="REVERSED">Reverted</option>
                    </select>
                </div>
                <div class="nha-filter-group">
                    <label class="nha-filter-label">Reversion Status</label>
                    <select id="ca-rv-status" class="nha-filter-select">
                        <option value="">All</option>
                        <option value="OUTSTANDING">Outstanding</option>
                        <option value="PARTIALLY_REVERTED">Partially Reverted</option>
                        <option value="REVERTED">Reverted</option>
                    </select>
                </div>
            </div>
        </div>
        <div class="nha-table-wrap">
            <div class="nha-tbl-scroll">
                <table class="nha-tbl" id="ca-rv-table">
                    <thead>
                        <tr>
                            <th>#</th><th>FTLA No.</th><th>Date</th><th>From → To</th>
                            <th class="text-right">Amount</th><th>Due Date</th>
                            <th class="text-center">Urgency</th><th class="text-center">Reversion Status</th>
                            <th class="text-center nha-th-actions">Actions</th>
                        </tr>
                    </thead>
                    <tbody id="ca-rv-tbody"><tr><td colspan="9" class="nha-empty">Loading…</td></tr></tbody>
                </table>
            </div>
            <div class="nha-pag-wrap">
                <span id="ca-rv-pag-info">Showing 0 records</span>
                <div class="nha-pag-btns" id="ca-rv-pag-controls"></div>
            </div>
        </div>
    </div>

    <!-- ═══════════ MODAL: New / Edit Movement ═══════════ -->
    <div class="nha-overlay" id="ca-modal-movement" role="dialog" aria-modal="true">
        <div class="nha-modal u-modal-md">
            <div class="nha-modal-hdr">
                <div><div class="nha-modal-title" id="ca-mv-title">New Movement</div></div>
                <button type="button" class="nha-modal-close" data-ca-close="ca-modal-movement">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" width="16" height="16"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
                </button>
            </div>
            <div class="nha-modal-body">
                <div id="ca-mv-error" style="display:none;margin-bottom:12px;padding:8px 12px;border-radius:7px;background:#FDECEC;color:#B42318;font-size:13px;text-align:center;"></div>
                <div id="ca-mv-dv-warning" style="display:none;margin-bottom:12px;padding:8px 12px;border-radius:7px;background:#FFF8E6;color:#7E6908;font-size:13px;text-align:center;"></div>
                <input type="hidden" id="ca-mv-id">
                <div class="nha-fg" id="ca-mv-dv-group">
                    <label class="form-label">Linked DV</label>
                    <select class="form-control" id="ca-mv-dv"><option value="">— None —</option></select>
                </div>
                <div class="fims-form-grid fims-form-grid-2">
                    <div class="nha-fg">
                        <label class="form-label">Transfer Type *</label>
                        <select class="form-control" id="ca-mv-type">
                            <option value="CROSS_ACCESS">Cross Access</option>
                            <option value="INTER_ACCOUNT">Inter-Account Transfer</option>
                            <option value="REVERSION">Reversion</option>
                        </select>
                    </div>
                    <div class="nha-fg">
                        <label class="form-label">Transfer Date *</label>
                        <input type="date" class="form-control" id="ca-mv-date">
                    </div>
                    <div class="nha-fg">
                        <label class="form-label">To Account <span id="ca-mv-to-balance" style="display:none;font-weight:400;text-transform:none;font-size:11px;color:#0035A9;"></span></label>
                        <select class="form-control" id="ca-mv-to"><option value="">— Select —</option></select>
                    </div>
                    <div class="nha-fg" id="ca-mv-from-single-group">
                        <label class="form-label">From Account <span id="ca-mv-from-balance" style="display:none;font-weight:400;text-transform:none;font-size:11px;color:#0F766E;"></span></label>
                        <select class="form-control" id="ca-mv-from"><option value="">— Select —</option></select>
                        <div id="ca-mv-from-deduct" class="u-text-xs" style="display:none;margin-top:4px;color:#B42318;"></div>
                    </div>
                </div>
                <!-- Cross Access only — formerly Cash Pooling's "Initiate Pool Movement": add
                     accounts here to split the request across several From accounts instead of
                     the single one above — the moment a row is added, the From Account/Transfer
                     Amount above stop being used entirely (visually disabled) and the full amount
                     is expected to come from these rows alone (CrossAccessService::
                     requestMovement()'s additional_from_legs; see ca_mvAddFromLeg()). -->
                <div class="nha-fg" id="ca-mv-from-multi-group" style="display:none">
                    <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:5px">
                        <label class="form-label" style="margin-bottom:0">Split Across Multiple From Accounts</label>
                        <button type="button" class="nha-btn nha-btn-outline nha-btn-sm" id="ca-mv-from-add-btn">+ Add Account</button>
                    </div>
                    <div class="u-text-xs" style="margin-bottom:6px;color:var(--muted)">Add accounts here to split the request across more than one — doing so replaces the single From Account above.</div>
                    <div id="ca-mv-from-extra-list"></div>
                    <div id="ca-mv-from-total" class="u-text-xs" style="display:none;margin-top:6px;font-weight:600;"></div>
                </div>
                <div class="fims-form-grid fims-form-grid-2">
                    <div class="nha-fg" id="ca-mv-amount-group">
                        <label class="form-label">Transfer Amount (PHP) *</label>
                        <input type="text" class="form-control" id="ca-mv-amount" inputmode="decimal" placeholder="0.00" style="text-align:right;">
                    </div>
                    <div class="nha-fg">
                        <label class="form-label">FTLA Number</label>
                        <input type="text" class="form-control" id="ca-mv-ftla-number" placeholder="Auto-generated if left blank">
                    </div>
                    <div class="nha-fg" id="ca-mv-repay-date-group">
                        <label class="form-label">Due Date *</label>
                        <input type="date" class="form-control" id="ca-mv-repay-date">
                    </div>
                </div>
                <div class="nha-fg" id="ca-mv-reverses-group" style="display:none">
                    <label class="form-label">Reverses Transfer *</label>
                    <select class="form-control" id="ca-mv-reverses"><option value="">— Select the outstanding temporary transfer this reverses —</option></select>
                </div>
                <div class="nha-fg" id="ca-mv-reversion-source-group" style="display:none">
                    <label class="form-label">Expected Source of Reversion</label>
                    <textarea class="form-control" id="ca-mv-reversion-source" rows="2" placeholder="Where the funds to reverse this transfer are expected to come from"></textarea>
                </div>
                <div class="nha-fg">
                    <label class="form-label">Purpose *</label>
                    <textarea class="form-control" id="ca-mv-purpose" rows="2"></textarea>
                </div>
                <div class="nha-fg">
                    <label class="form-label">Remarks</label>
                    <textarea class="form-control" id="ca-mv-remarks" rows="2"></textarea>
                </div>
            </div>
            <div class="nha-modal-foot">
                <button type="button" class="nha-btn nha-btn-ghost" data-ca-close="ca-modal-movement">Cancel</button>
                <button type="button" class="nha-btn nha-btn-primary" id="ca-mv-save">Submit Request</button>
            </div>
        </div>
    </div>

    <!-- ═══════════ MODAL: Treasury Notification preview (FMD's own deep-link confirm) ═══════════ -->
    <div class="nha-overlay" id="ca-modal-dv-notice" role="dialog" aria-modal="true">
        <div class="nha-modal u-modal-sm">
            <div class="nha-modal-hdr">
                <div><div class="nha-modal-title">Treasury Notification</div></div>
                <button type="button" class="nha-modal-close" data-ca-close="ca-modal-dv-notice">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" width="16" height="16"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
                </button>
            </div>
            <div class="nha-modal-body">
                <div class="ca-dv-notice">
                    <div class="ca-dv-notice-icon">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M8 7h12m0 0l-4-4m4 4l-4 4M16 17H4m0 0l4 4m-4-4l4-4"/></svg>
                    </div>
                    <p class="ca-dv-notice-lead" id="ca-dv-notice-lead">Treasury flagged this Disbursement Voucher as needing a Cross Access movement:</p>
                    <div class="ca-dv-notice-card">
                        <div class="ca-dv-notice-no" id="ca-dv-notice-no"></div>
                        <div class="ca-dv-notice-claimant" id="ca-dv-notice-claimant"></div>
                        <div class="ca-dv-notice-amount" id="ca-dv-notice-amount"></div>
                    </div>
                </div>
            </div>
            <div class="nha-modal-foot">
                <button type="button" class="nha-btn nha-btn-ghost" data-ca-close="ca-modal-dv-notice">Not now</button>
                <button type="button" class="nha-btn nha-btn-primary" id="ca-dv-notice-open">Open Request Movement</button>
            </div>
        </div>
    </div>

    <!-- ═══════════ MODAL: Notify FMD (Treasury prompts FMD to submit a Cross Access request) ═══════════ -->
    <div class="nha-overlay" id="ca-modal-notify-fmd" role="dialog" aria-modal="true">
        <div class="nha-modal u-modal-sm">
            <div class="nha-modal-hdr">
                <div><div class="nha-modal-title">Notify FMD</div></div>
                <button type="button" class="nha-modal-close" data-ca-close="ca-modal-notify-fmd">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" width="16" height="16"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
                </button>
            </div>
            <div class="nha-modal-body">
                <div id="ca-notify-fmd-error" style="display:none;margin-bottom:12px;padding:8px 12px;border-radius:7px;background:#FDECEC;color:#B42318;font-size:13px;"></div>
                <!-- Generic "Notify FMD" (header button): pick which DV needs a Cross Access. -->
                <div class="nha-fg" id="ca-notify-fmd-dv-group">
                    <label class="form-label">DV that needs the Cross Access</label>
                    <select class="form-control" id="ca-notify-fmd-dv"><option value="">— None —</option></select>
                    <span class="u-text-xs" style="color:var(--muted)">Optional — if picked, FMD's link opens Request Movement with this DV already linked.</span>
                </div>
                <!-- Opened instead from a Needs Reversion row (ca_notifyForReversion()) — the
                     transfer is already fixed, shown read-only rather than re-picked. -->
                <div class="nha-fg" id="ca-notify-fmd-transfer-group" style="display:none">
                    <label class="form-label">Transfer that needs the Reversion</label>
                    <div class="form-control" id="ca-notify-fmd-transfer-display" style="background:var(--afims-surface-subtle, #F4F7FA)"></div>
                </div>
                <div class="nha-fg">
                    <label class="form-label">Message to FMD *</label>
                    <textarea class="form-control" id="ca-notify-fmd-message" rows="4" placeholder="e.g. NHA General Fund - Main is running low — please submit a Cross Access request to cover it."></textarea>
                </div>
                <!-- Mirrors CrossAccessService::notifyFmd()'s own subject/body construction — see
                     ca_mvUpdateNotifyPreview() — so Treasury sees exactly what FMD will get
                     before sending, not just the raw message typed above. -->
                <div class="nha-fg">
                    <label class="form-label">Preview</label>
                    <div id="ca-notify-fmd-preview" class="ca-notify-preview">
                        <div class="ca-notify-preview-subject" id="ca-notify-fmd-preview-subject">Treasury requests a Cross Access movement</div>
                        <div class="ca-notify-preview-body" id="ca-notify-fmd-preview-body"><em>Type a message above to preview it.</em></div>
                    </div>
                </div>
                <div id="ca-notify-fmd-progress" class="ca-progress-track" style="display:none"><div class="ca-progress-bar"></div></div>
            </div>
            <div class="nha-modal-foot">
                <!-- A shortcut for Treasury to submit the request itself instead of (or alongside)
                     notifying FMD — opens Request Movement pre-set to Cross Access with the same
                     DV already linked. See ca_mvCreateRequestFromNotify(). -->
                <button type="button" class="nha-btn nha-btn-outline" id="ca-notify-fmd-create-request" style="margin-right:auto">Create Request Instead</button>
                <button type="button" class="nha-btn nha-btn-ghost" data-ca-close="ca-modal-notify-fmd">Cancel</button>
                <button type="button" class="nha-btn nha-btn-primary" id="ca-notify-fmd-send">Send</button>
            </div>
        </div>
    </div>

    <!-- ═══════════ MODAL: Reject Request (Movement/Pool) ═══════════ -->
    <div class="nha-overlay" id="ca-modal-reject" role="dialog" aria-modal="true">
        <div class="nha-modal u-modal-sm">
            <div class="nha-modal-hdr">
                <div><div class="nha-modal-title">Reject Request</div></div>
                <button type="button" class="nha-modal-close" data-ca-close="ca-modal-reject">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" width="16" height="16"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
                </button>
            </div>
            <div class="nha-modal-body">
                <div id="ca-reject-error" style="display:none;margin-bottom:12px;padding:8px 12px;border-radius:7px;background:#FDECEC;color:#B42318;font-size:13px;"></div>
                <div class="nha-fg">
                    <label class="form-label">Reason for Rejection *</label>
                    <textarea class="form-control" id="ca-reject-reason" rows="3"></textarea>
                </div>
            </div>
            <div class="nha-modal-foot">
                <button type="button" class="nha-btn nha-btn-ghost" data-ca-close="ca-modal-reject">Cancel</button>
                <button type="button" class="nha-btn nha-btn-primary" id="ca-reject-save">Reject</button>
            </div>
        </div>
    </div>

    <!-- ═══════════ MODAL: Approve Movement Request (review before approving) ═══════════ -->
    <div class="nha-overlay" id="ca-modal-approve-movement" role="dialog" aria-modal="true">
        <div class="nha-modal u-modal-md">
            <div class="nha-modal-hdr">
                <div><div class="nha-modal-title">Review Movement Request</div></div>
                <button type="button" class="nha-modal-close" data-ca-close="ca-modal-approve-movement">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" width="16" height="16"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
                </button>
            </div>
            <div class="nha-modal-body">
                <div class="fims-detail-grid" id="ca-approve-mv-grid"></div>
                <div id="ca-approve-mv-error" style="display:none;margin-top:12px;padding:8px 12px;border-radius:7px;background:#FDECEC;color:#B42318;font-size:13px;"></div>
            </div>
            <div class="nha-modal-foot">
                <button type="button" class="nha-btn nha-btn-ghost" data-ca-close="ca-modal-approve-movement">Cancel</button>
                <button type="button" class="nha-btn nha-btn-primary" id="ca-approve-mv-confirm">Approve</button>
            </div>
        </div>
    </div>

    <!-- ═══════════ MODAL: Supporting Document Preview ═══════════ -->
    <div class="nha-overlay" id="ca-modal-doc-preview" role="dialog" aria-modal="true">
        <div class="nha-modal u-modal-lg">
            <div class="nha-modal-hdr">
                <div><div class="nha-modal-title">Supporting Document</div></div>
                <button type="button" class="nha-modal-close" data-ca-close="ca-modal-doc-preview">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" width="16" height="16"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
                </button>
            </div>
            <div class="nha-modal-body" style="padding:0;">
                <!-- A presigned object-storage URL (see withSupportingDocumentViewUrls()) renders
                     fine in an <iframe> for both PDFs and images — no separate image/PDF branching
                     needed. "Open in a new tab" below covers a type the iframe can't render inline
                     (e.g. .docx, which just downloads instead). -->
                <iframe id="ca-doc-preview-frame" src="about:blank" style="width:100%;height:70vh;border:0;display:block;"></iframe>
            </div>
            <div class="nha-modal-foot">
                <a id="ca-doc-preview-newtab" href="#" target="_blank" rel="noopener" class="nha-btn nha-btn-ghost">Open in New Tab ↗</a>
                <button type="button" class="nha-btn nha-btn-primary" data-ca-close="ca-modal-doc-preview">Close</button>
            </div>
        </div>
    </div>

    <!-- ═══════════ MODAL: Movement Detail / Status ═══════════ -->
    <div class="nha-overlay" id="ca-modal-detail" role="dialog" aria-modal="true">
        <div class="nha-modal u-modal-md">
            <div class="nha-modal-hdr">
                <div><div class="nha-modal-title">Movement Details</div></div>
                <button type="button" class="nha-modal-close" data-ca-close="ca-modal-detail">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" width="16" height="16"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
                </button>
            </div>
            <div class="nha-modal-body">
                <div class="fims-detail-grid" id="ca-detail-grid"></div>
            </div>
            <div class="nha-modal-foot">
                <button type="button" class="nha-btn nha-btn-ghost" data-ca-close="ca-modal-detail">Close</button>
                <button type="button" class="nha-btn nha-btn-primary" id="ca-detail-advance" style="display:none">Advance</button>
            </div>
        </div>
    </div>


</div><!-- /#ca-root -->

<script>
window.CAConfig = { apiBaseUrl: <?= $apiBaseUrl ?> };
</script>

<script>
'use strict';
(function () {

    const CA_API = (window.CAConfig?.apiBaseUrl || '/api/') + 'cross-access';
    const FTLA_API = (window.CAConfig?.apiBaseUrl || '/api/') + 'ftla';
    // CheckDisbursementVoucherPage, NOT the standalone FtlaPage — Treasury's actual FTLA
    // Preparation workflow lives embedded in its "FTLA" tab (#cpFtla), same AF_FTLA target
    // admin-fee-page.php's own "Create FTLA Request Memo" redirect already uses. GetUrl() (not
    // a bare '/CheckDisbursementVoucherPage' literal) so this resolves correctly on a sub-folder
    // deployment too. ftla-page.php's own ftl_openFromUrl() reads ?open=<fund_transfer_id>,
    // switches to that embedded tab, and opens the record's edit modal.
    const FTLA_PAGE_URL = <?= json_encode(GetUrl('CheckDisbursementVoucherPage')) ?>;

    const ca = {
        bankAccounts: [],
        wfMeta: {},
        mv: { page: 1, pageSize: 15, total: 0, records: [] },
        mr: null, // alias of mv — see below
        rv: { page: 1, pageSize: 15, total: 0, records: [] },
        detailId: null,
        canRequest: false, canApprove: false, // GET /cross-access/my-scope — gates Request/Upload vs Approve/Reject/Generate buttons, see loadMyScope()
    };
    ca.mr = ca.mv; // Movement Requests and Cash Movements are one combined list now


    function $(id) { return document.getElementById(id); }
    function esc(s) {
        return String(s ?? '').replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
    }
    function money(v) { return 'PHP ' + parseFloat(v || 0).toLocaleString('en-PH', { minimumFractionDigits: 2 }); }
    function fmtInt(v) { return parseInt(v || 0, 10).toLocaleString(); }
    function fmtDate(v) { return v ? new Date(v).toLocaleDateString('en-PH', { year: 'numeric', month: 'short', day: 'numeric' }) : '—'; }
    // "MR-2026-00001" — same format CrossAccessService::requestMovement() uses for the success
    // toast; computed here too so the list/review modal can show it for any PENDING-onward row.
    function requestNumber(id, requestedAt) {
        const year = requestedAt ? new Date(requestedAt).getFullYear() : new Date().getFullYear();
        return 'MR-' + year + '-' + String(id).padStart(5, '0');
    }
    // additional_from_legs comes back as a raw JSONB string (Postgres, via PDO) — parsed here
    // rather than server-side, same convention the old Cash Pooling code used for member_accounts.
    function ca_mvLegs(r) {
        try { return JSON.parse(r.additional_from_legs || '[]') || []; } catch { return []; }
    }
    function ca_mvLegCount(r) { return ca_mvLegs(r).length; }
    function parseAmount(s) { return parseFloat(String(s ?? '').replace(/,/g, '')) || 0; }
    function formatAmountInput(el) {
        if (!el) return;
        const n = parseAmount(el.value);
        el.value = n ? n.toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 }) : '';
    }
    // Reformats with commas on every keystroke (not just on blur), preserving caret position by
    // counting digits before the caret — same approach as collections-page.php's own
    // liveFormatAmount(), reused here verbatim for the Movement/Pool amount fields.
    function liveFormatAmount(el) {
        const caret = el.selectionStart;
        const digitsBeforeCaret = (el.value.slice(0, caret).match(/[0-9]/g) || []).length;

        let cleaned = el.value.replace(/[^0-9.]/g, '');
        const firstDot = cleaned.indexOf('.');
        if (firstDot !== -1) {
            cleaned = cleaned.slice(0, firstDot + 1) + cleaned.slice(firstDot + 1).replace(/\./g, '');
        }
        const dotIndex = cleaned.indexOf('.');
        const intPart = dotIndex === -1 ? cleaned : cleaned.slice(0, dotIndex);
        const decPart = dotIndex === -1 ? null : cleaned.slice(dotIndex + 1);
        const formattedInt = intPart ? Number(intPart).toLocaleString('en-US') : '';
        el.value = decPart !== null ? formattedInt + '.' + decPart : formattedInt;

        let count = 0;
        let pos = el.value.length;
        for (let i = 0; i < el.value.length; i++) {
            if (/[0-9]/.test(el.value[i])) count++;
            if (count >= digitsBeforeCaret) { pos = i + 1; break; }
        }
        el.setSelectionRange(pos, pos);
    }

    function toast(msg, type) {
        if (typeof nha_toast === 'function') return nha_toast(msg, type);
        alert(msg);
    }

    async function api(endpoint, options = {}) {
        const token = window.ew?.API_JWT_TOKEN || '';
        const res = await fetch(endpoint, {
            ...options,
            headers: {
                'X-Authorization': `Bearer ${token}`,
                'Content-Type': 'application/json',
                Accept: 'application/json',
                ...(options.headers || {}),
            },
        });
        const text = await res.text();
        let json = {};
        if (text) { try { json = JSON.parse(text); } catch { throw new Error(`Non-JSON response (HTTP ${res.status})`); } }
        if (!res.ok || json.success === false) throw new Error(json.message || `HTTP ${res.status}`);
        return json;
    }
    const apiGet  = (base, path) => api(`${base}/${path}`);
    const apiPost = (base, path, body) => api(`${base}/${path}`, { method: 'POST', body: JSON.stringify(body) });
    const apiDelete = (base, path) => api(`${base}/${path}`, { method: 'DELETE' });

    // ── Modal open/close — same .nha-overlay/.open convention as admin-fee-page.php ──
    function openModal(id) { $(id)?.classList.add('open'); }
    function closeModal(id) {
        $(id)?.classList.remove('open');
        // Stops the iframe from continuing to hold/play the document in the background once
        // the modal is closed (and clears it so the next preview doesn't briefly flash the
        // previous document before its own src loads).
        if (id === 'ca-modal-doc-preview') $('ca-doc-preview-frame').src = 'about:blank';
    }
    document.querySelectorAll('[data-ca-close]').forEach(btn =>
        btn.addEventListener('click', () => closeModal(btn.dataset.caClose)));
    document.querySelectorAll('#ca-root .nha-overlay').forEach(overlay =>
        overlay.addEventListener('click', e => { if (e.target === overlay) overlay.classList.remove('open'); }));

    // ── Status badge — same fims.settings_status-backed workflow metadata as ftla-page.php ──
    const COLOR_MAP = { secondary: 'gray', primary: 'navy', info: 'teal', success: 'green', danger: 'red', warning: 'amber' };
    function statusBadge(s) {
        const meta = s ? ca.wfMeta[s] : null;
        if (meta && /^#[0-9a-f]{6}$/i.test(meta.color || '')) {
            return `<span class="nha-bdg" style="background:${meta.color}1F;color:${meta.color};">${esc(meta.name || s)}</span>`;
        }
        const cls = meta ? (COLOR_MAP[meta.color] || 'gray') : 'gray';
        return `<span class="nha-bdg nha-bdg-${cls}">${esc(meta?.name || s || '—')}</span>`;
    }
    const TYPE_LABEL = { CROSS_ACCESS: 'Cross Access', INTER_ACCOUNT: 'Inter-Account Transfer', POOL_MOVEMENT: 'Pool Movement', REVERSION: 'Reversion' };
    // Same linear "advance to next step" order ftla-page.php's own Status Tracking modal uses.
    const STATUS_ORDER = ['DRAFT', 'FOR_RM_APPROVAL', 'FOR_REVIEW', 'FOR_APPROVAL', 'APPROVED', 'TRANSMITTED', 'VALIDATED', 'SUBMITTED_TO_ACCOUNTING', 'COMPLETED'];
    const BLOCK_ADVANCE = ['CANCELLED', 'FOR_APPROVAL', 'FOR_RM_APPROVAL', 'COMPLETED'];

    async function loadWorkflowMeta() {
        try {
            const res = await apiGet(FTLA_API, 'workflow-meta');
            (res.data || []).forEach(s => { ca.wfMeta[s.value] = s; });
        } catch (e) { /* non-critical — badges just fall back to the raw status code */ }
    }

    async function loadBankAccounts() {
        try {
            const res = await apiGet(FTLA_API, 'bank-accounts?all=1');
            ca.bankAccounts = res.data || [];
            const optsHtml = (placeholder) => `<option value="">${placeholder}</option>` + ca.bankAccounts.map(b =>
                `<option value="${b.bank_account_id}">${esc(b.bank_name)} — ${esc(b.account_name)} (${esc(b.account_number)})</option>`).join('');
            ['ca-f-from', 'ca-f-to', 'ca-mv-from', 'ca-mv-to'].forEach(id => {
                const el = $(id);
                if (!el) return;
                el.innerHTML = optsHtml(id.startsWith('ca-f-') ? 'All Accounts' : '— Select —');
            });
        } catch (e) {
            toast('Failed to load bank accounts: ' + e.message, 'error');
        }
    }

    function bankLabel(id) {
        const b = ca.bankAccounts.find(x => String(x.bank_account_id) === String(id));
        return b ? `${esc(b.bank_name)} — ${esc(b.account_name)}` : '—';
    }

    // ══════════════════════════════════════════════════════
    // STATS
    // ══════════════════════════════════════════════════════
    function loadStats() {
        return Promise.all([loadMovementStats(), loadReversionStats()]);
    }
    async function loadMovementStats() {
        try {
            const res = await apiGet(CA_API, 'stats');
            const d = res.data || {};
            document.querySelectorAll('#ca-stats .fims-stat-card[data-type]').forEach(card => {
                const t = card.dataset.type;
                const s = d[t] || {};
                card.querySelector('.fims-stat-value').textContent = money(s.total_amount || 0);
                card.querySelector('.fims-stat-sub').textContent =
                    `${fmtInt(s.transaction_count || 0)} transaction(s) · Pending ${money(s.pending_amount || 0)}`;
            });
        } catch (e) { /* non-critical */ }
    }
    async function loadReversionStats() {
        try {
            const res = await apiGet(CA_API, 'reversion-stats');
            const d = res.data || {};
            const card = $('ca-stat-reversion');
            card.querySelector('.fims-stat-value').textContent = money(d.needs_reversion_amount || 0);
            card.querySelector('.fims-stat-sub').textContent =
                `${fmtInt((d.overdue && d.overdue.count) || 0)} overdue · ${fmtInt((d.due_soon && d.due_soon.count) || 0)} due soon`;
        } catch (e) { /* non-critical */ }
    }
    $('ca-stat-reversion')?.addEventListener('click', () => switchTab('reversion-monitoring'));

    // ══════════════════════════════════════════════════════
    // CASH MOVEMENTS (generic FTLA list, scoped to these transfer types)
    // ══════════════════════════════════════════════════════
    // One combined list: Movement Requests (with their FTLA joined in) + standalone FTLAs —
    // CrossAccessService::getCombinedMovements(). Several callers refresh this list back to back
    // (e.g. approve → loadMovementRequests() + loadMovements()), so concurrent calls share one fetch.
    let caMovementsInFlight = null;
    function loadMovements() {
        if (caMovementsInFlight) return caMovementsInFlight;
        caMovementsInFlight = fetchMovements().finally(() => { caMovementsInFlight = null; });
        return caMovementsInFlight;
    }
    function loadMovementRequests() { return loadMovements(); }
    async function fetchMovements() {
        const tbody = $('ca-movements-tbody');
        tbody.innerHTML = '<tr><td colspan="10" class="nha-empty">Loading…</td></tr>';
        const params = new URLSearchParams({
            page: ca.mv.page,
            page_size: ca.mv.pageSize,
            transfer_type: $('ca-f-type').value || '',
            status: $('ca-f-status').value || '',
            bank_id: $('ca-f-to').value || '',
            from_bank_id: $('ca-f-from').value || '',
            search: $('ca-f-search').value || '',
        });
        try {
            const res = await apiGet(CA_API, `all-movements?${params}`);
            ca.mv.records = res.data || [];
            ca.mv.total = res.total || 0;
            renderMovements();
            renderMovementsPagination();
        } catch (e) {
            tbody.innerHTML = `<tr><td colspan="10" class="nha-empty" style="color:var(--red)">Failed to load: ${esc(e.message)}</td></tr>`;
        }
    }

    // Row identity: a request row is keyed by its request, a standalone FTLA by its transfer.
    const rowKey = r => r.request_id ? 'R' + r.request_id : 'F' + r.fund_transfer_id;

    // Everything we know about one transaction, request + FTLA together, shown in the dropdown
    // under its status line.
    function movementDetails(r) {
        const it = (label, value) => value ? `<div class="ca-dt-item"><span class="ca-dt-l">${label}</span><span class="ca-dt-v">${value}</span></div>` : '';
        const who = (name, at) => esc(((at || '').slice(0, 10)) + (name ? ' · ' + name : ''));
        return `<div class="ca-dt">${[
            it('Requested', r.request_id ? who(r.requested_by_name, r.requested_at) : ''),
            it('Reviewed', r.reviewed_at ? who(r.reviewed_by_name, r.reviewed_at) : ''),
            it('FTLA No.', r.ftla_number ? `<a class="nha-tbl-link nha-mono" href="javascript:void(0)" onclick="CA.openDetail(${r.fund_transfer_id})">${esc(r.ftla_number)}</a>` : ''),
            it('Transfer Date', r.transfer_date ? fmtDate(r.transfer_date) : ''),
            it('Purpose', esc(r.purpose || '')),
            it('Justification', esc(r.justification || '')),
            it('Linked DV', esc(r.dv_no || '')),
            it('Repayment Due', r.is_temporary ? fmtDate(r.repayment_due_date) : ''),
            it('Remarks', esc(r.remarks || '')),
        ].join('')}</div>`;
    }

    // Request workflow buttons (same rules as before the merge): Treasury approves/rejects and
    // retries FTLA generation, FMD uploads the supporting document.
    function requestActions(r) {
        if (!r.request_id) return '';
        return r.status === 'PENDING' ? (ca.canApprove ? `
                <button class="nha-btn nha-btn-primary nha-btn-sm" onclick="CA.approveMovementRequest(${r.request_id})">Approve</button>
                <button class="nha-btn nha-btn-ghost nha-btn-sm" onclick="CA.openRejectModal('movement', ${r.request_id})">Reject</button>
            ` : `<small class="u-text-xs" style="color:var(--muted)">Awaiting Treasury's review</small>`)
            : r.status === 'APPROVED' ? (ca.canRequest ? `
                <button class="nha-btn nha-btn-primary nha-btn-sm" onclick="CA.pickMovementDocument(${r.request_id})">Upload Document</button>
            ` : `<small class="u-text-xs" style="color:var(--muted)">Awaiting FMD's supporting document</small>`)
            : r.status === 'DOCUMENT_UPLOADED' ? (ca.canApprove ? `
                <button class="nha-btn nha-btn-primary nha-btn-sm" onclick="CA.generateMovementFtla(${r.request_id})">Retry Generate FTLA</button>
                <br><small class="u-text-xs" style="color:var(--red)">Document uploaded but FTLA generation failed — retry.</small>
            ` : `<small class="u-text-xs" style="color:var(--muted)">FTLA generation failed — waiting on Treasury to retry</small>`)
            : (r.status === 'REJECTED' ? `<small class="u-text-xs" style="color:var(--red)">${esc(r.rejection_reason || '')}</small>` : '');
    }

    // Total moved: the FTLA's own amount once generated (it already sums every debit account),
    // else the request's primary leg plus its additional From Account legs.
    function rowAmount(r) {
        if (r.ftla_amount != null) return r.ftla_amount;
        return (parseFloat(r.transfer_amount) || 0) + ca_mvLegs(r).reduce((t, l) => t + (parseFloat(l.amount) || 0), 0);
    }

    function renderMovements() {
        const tbody = $('ca-movements-tbody');
        const offset = (ca.mv.page - 1) * ca.mv.pageSize;
        if (!ca.mv.records.length) {
            tbody.innerHTML = '<tr><td colspan="10" class="nha-empty">No movements found.</td></tr>';
            return;
        }
        tbody.innerHTML = ca.mv.records.map((r, i) => {
            const key = rowKey(r);
            const isReq = !!r.request_id;
            const refMain = isReq
                ? `<span class="nha-mono">${esc(requestNumber(r.request_id, r.requested_at))}</span>`
                : '';
            const refFtla = r.ftla_number
                ? `<a href="javascript:void(0)" class="nha-tbl-link nha-mono${isReq ? ' nha-td-xs' : ''}" onclick="CA.openDetail(${r.fund_transfer_id})">${esc(r.ftla_number)}</a>`
                : (isReq ? '' : '—');
            // One stage badge: the FTLA's own status once it exists, else the request's stage.
            const stage = r.ftla_status
                ? statusBadge(r.ftla_status)
                : `<span class="nha-bdg ${REQ_STATUS_BADGE[r.status] || 'nha-bdg-gray'}">${esc((r.status || '').replace(/_/g, ' '))}</span>`;
            const date = r.transfer_date || (r.requested_at || '').slice(0, 10);
            const slHtml = isReq ? requestStatusLine(r) : ftlaStatusLine(r.ftla_status);
            return `
            <tr class="ca-mr-row" id="ca-mr-row-${key}" title="Click to show the status line" onclick="CA.toggleStatusLine(event, '${key}')">
                <td class="nha-td-seq">${offset + i + 1}</td>
                <td>${refMain}${refMain && refFtla ? '<br>' : ''}${refFtla}</td>
                <td>${fmtDate(date)}</td>
                <td>${esc(TYPE_LABEL[r.transfer_type] || r.transfer_type || '—')}</td>
                <td>${r.from_bank_name ? `${esc(r.from_bank_name)}<br><span class="nha-td-xs">${esc(r.from_account_name || r.from_account_number || '')}</span>` : '—'}${isReq && ca_mvLegCount(r) ? ` <span class="nha-bdg nha-bdg-gray">+${ca_mvLegCount(r)} more</span>` : ''}</td>
                <td>${esc(r.to_bank_name || '—')}<br><span class="nha-td-xs">${esc(r.to_account_name || r.to_account_number || '')}</span></td>
                <td class="text-right nha-amt">${money(rowAmount(r))}</td>
                <td>${r.is_temporary ? fmtDate(r.repayment_due_date) : '—'}</td>
                <td class="text-center">
                    ${stage}
                    ${r.supporting_document_view_url ? `<br><button type="button" class="u-text-xs" style="background:none;border:0;padding:0;color:var(--navy,#0035A9);text-decoration:underline;cursor:pointer;" onclick="CA.openDocPreview(${r.request_id})">Document ↗</button>` : ''}
                </td>
                <td class="text-center">
                    ${requestActions(r)}
                    ${r.fund_transfer_id ? `<button class="nha-btn nha-btn-ghost nha-btn-sm" onclick="CA.goToFtla(${r.fund_transfer_id})">Go to FTLA ↗</button>` : ''}
                </td>
            </tr>
            <tr class="ca-sl-row" id="ca-sl-row-${key}" style="display:none">
                <td colspan="10">${slHtml}${movementDetails(r)}</td>
            </tr>`;
        }).join('');
    }

    // Redirects to the standalone FTLA Preparation page instead of this page's own View/Edit
    // modals — Cash Movements is just a type-scoped view of the SAME fims.fund_transfers records
    // ftla-page.php's own register already manages in full (status tracking, print, JEV, etc.),
    // so editing belongs there, not duplicated here.
    function goToFtla(fundTransferId) {
        window.location.href = FTLA_PAGE_URL + '?open=' + encodeURIComponent(fundTransferId);
    }

    function renderMovementsPagination() {
        const info = $('ca-movements-pag-info'), ctrl = $('ca-movements-pag-controls');
        const from = ca.mv.total ? (ca.mv.page - 1) * ca.mv.pageSize + 1 : 0;
        const to = Math.min(ca.mv.page * ca.mv.pageSize, ca.mv.total);
        info.textContent = ca.mv.total ? `Showing ${from}–${to} of ${ca.mv.total} records` : 'Showing 0 records';
        const pages = Math.ceil(ca.mv.total / ca.mv.pageSize) || 1;
        let html = '';
        for (let p = 1; p <= pages; p++) {
            if (pages > 7 && Math.abs(p - ca.mv.page) > 2 && p !== 1 && p !== pages) {
                if (p === 2 || p === pages - 1) html += '<span class="nha-pag-ellipsis">…</span>';
                continue;
            }
            html += `<button class="nha-pag-btn${p === ca.mv.page ? ' active' : ''}" data-p="${p}">${p}</button>`;
        }
        ctrl.innerHTML = html;
        ctrl.querySelectorAll('[data-p]').forEach(b => b.addEventListener('click', () => { ca.mv.page = parseInt(b.dataset.p, 10); loadMovements(); }));
    }

    // ── New / Edit Movement modal ──
    let ca_outstandingTemporary = [];
    async function loadOutstandingTemporaryTransfers(preselectId) {
        const sel = $('ca-mv-reverses');
        sel.innerHTML = '<option value="">Loading…</option>';
        try {
            const res = await apiGet(CA_API, 'outstanding-temporary-transfers');
            ca_outstandingTemporary = res.data || [];
            // A PARTIALLY_REVERTED one shows its remaining balance, not the original full
            // amount — picking it is continuing an installment plan already in progress.
            sel.innerHTML = '<option value="">— Select the outstanding temporary transfer this reverses —</option>' +
                ca_outstandingTemporary.map(t => `<option value="${t.fund_transfer_id}">${esc(t.ftla_number)} — ${esc(t.to_bank_name)} ${esc(t.to_account_name)} → ${esc(t.from_bank_name)} ${esc(t.from_account_name)} (${money(t.remaining_amount)}${t.reversion_status === 'PARTIALLY_REVERTED' ? ' remaining' : ''}, due ${esc(t.repayment_due_date || '—')})</option>`).join('');
            if (preselectId) {
                sel.value = preselectId;
                // Reversing a specific outstanding temporary transfer (from the Reversion
                // Monitoring list, or re-opening an existing REVERSION record for edit) —
                // auto-fill From/To as the mirror of the original transfer's To/From, and the
                // amount as whatever's still remaining (the full amount for a fresh OUTSTANDING
                // one, less for one already PARTIALLY_REVERTED by an earlier installment).
                const orig = ca_outstandingTemporary.find(t => String(t.fund_transfer_id) === String(preselectId));
                if (orig && !$('ca-mv-id').value) {
                    $('ca-mv-from').value = orig.to_bank_account_id || '';
                    $('ca-mv-to').value = orig.from_bank_account_id || '';
                    $('ca-mv-amount').value = orig.remaining_amount || '';
                    formatAmountInput($('ca-mv-amount'));
                    $('ca-mv-purpose').value = `Reversion of ${orig.ftla_number}`;
                }
            }
        } catch (e) {
            sel.innerHTML = '<option value="">Failed to load — ' + esc(e.message) + '</option>';
        }
    }
    function onMovementTypeChange() {
        const type = $('ca-mv-type').value;
        const isReversion = type === 'REVERSION';
        $('ca-mv-reverses-group').style.display = isReversion ? '' : 'none';
        $('ca-mv-reversion-source-group').style.display = isReversion ? '' : 'none';
        // A Reversion has no due date of its own to track — it's already the repayment of an
        // earlier temporary transfer (Reversion Monitoring tracks THAT one's due date instead).
        $('ca-mv-repay-date-group').style.display = isReversion ? 'none' : '';
        if (isReversion) $('ca-mv-repay-date').value = '';
        // Skipped when editing an existing REVERSION — openMovementModal() fixes that field to a
        // single static (already-reversed) option right after calling this, which the dynamic
        // "still outstanding" list would otherwise overwrite once its fetch resolves.
        if (isReversion && !($('ca-mv-id').value && $('ca-mv-type').value === 'REVERSION')) {
            loadOutstandingTemporaryTransfers($('ca-mv-reverses').dataset.prefill || '');
        }

        // Linked DV (and its coverage check), and the merged-in Cash Pooling capability (Split
        // Across Multiple From Accounts), only apply to Cross Access — Inter-Account Transfer and
        // Reversion are always exactly one From account and don't pay a DV, so the rows are
        // cleared rather than left dangling.
        const showCrossAccessOnly = ca_isRequestFlow && type === 'CROSS_ACCESS';
        $('ca-mv-dv-group').style.display = showCrossAccessOnly ? '' : 'none';
        if (!showCrossAccessOnly) {
            $('ca-mv-dv').value = '';
            $('ca-mv-dv-warning').style.display = 'none';
            ca_dvAlreadyCovered = false;
        } else {
            checkDvCoverage();
        }
        $('ca-mv-from-multi-group').style.display = showCrossAccessOnly ? '' : 'none';
        if (!showCrossAccessOnly) {
            $('ca-mv-from-extra-list').innerHTML = '';
            ca_mvSyncMainFromState();
        }
    }
    $('ca-mv-type')?.addEventListener('change', onMovementTypeChange);
    $('ca-mv-amount')?.addEventListener('input', () => { liveFormatAmount($('ca-mv-amount')); ca_mvUpdateFromTotal(); });
    $('ca-mv-amount')?.addEventListener('blur', () => formatAmountInput($('ca-mv-amount')));

    // The moment any row is added below, the From Account/Transfer Amount above stop being used
    // entirely — the whole request is expected to come from the rows instead — so they're
    // visually disabled and cleared rather than left as a confusing, silently-ignored "primary"
    // leg alongside the rows.
    function ca_mvSyncMainFromState() {
        const splitting = !!document.querySelector('#ca-mv-from-extra-list .ca-mv-from-row');
        $('ca-mv-from').disabled = splitting;
        $('ca-mv-from-single-group').style.opacity = splitting ? '0.5' : '';
        if (splitting) {
            $('ca-mv-from').value = '';
            $('ca-mv-from-balance').style.display = 'none';
            $('ca-mv-from-deduct').style.display = 'none';
        }
        // Transfer Amount stays in play while splitting — it's a read-only running total of the
        // rows below (ca_mvUpdateFromTotal() keeps it in sync), not a separate leg of its own.
        $('ca-mv-amount').readOnly = splitting;
    }

    // Split Across Multiple From Accounts (Cross Access only) — the merged-in Cash Pooling
    // capability: each row is its own account + amount, swept into the same To Account as the
    // request would otherwise have used the single From Account above for.
    let ca_mvFromLegSeq = 0;
    function ca_mvAddFromLeg() {
        const seq = ++ca_mvFromLegSeq;
        const row = document.createElement('div');
        row.className = 'ca-mv-from-row-wrap';
        row.dataset.seq = seq;
        const accountOptions = '<option value="">— Select —</option>' + ca.bankAccounts.map(b =>
            `<option value="${b.bank_account_id}">${esc(b.bank_name)} — ${esc(b.account_name)}</option>`).join('');
        row.innerHTML = `
            <div class="ca-mv-from-row">
                <select class="form-control">${accountOptions}</select>
                <input type="text" class="form-control" inputmode="decimal" placeholder="0.00">
                <button type="button" class="nha-btn nha-btn-ghost nha-btn-sm" title="Remove">×</button>
            </div>
            <div class="ca-mv-from-row-balance u-text-xs" style="display:none;color:#0F766E;"></div>
            <div class="ca-mv-from-row-coverage u-text-xs" style="display:none;font-weight:600;"></div>`;
        const selectEl = row.querySelector('select');
        const amountEl = row.querySelector('input');
        amountEl.addEventListener('blur', () => formatAmountInput(amountEl));
        amountEl.addEventListener('input', () => { liveFormatAmount(amountEl); ca_mvCheckRowCoverage(row); ca_mvUpdateFromTotal(); });
        selectEl.addEventListener('change', () => {
            ca_mvShowRowBalance(selectEl.value, row);
            ca_mvUpdateFromTotal();
        });
        row.querySelector('button').addEventListener('click', () => { row.remove(); ca_mvSyncMainFromState(); ca_mvUpdateFromTotal(); });
        $('ca-mv-from-extra-list').appendChild(row);
        ca_mvSyncMainFromState();
        ca_mvUpdateFromTotal();
    }
    // Same "Available balance: ₱X" lookup as showAccountBalanceHint(), but applied directly to a
    // row rather than a fixed element id — a dynamically added row has no id to look up by. The
    // balance is cached on the row itself (data-balance) so ca_mvCheckRowCoverage() can re-check
    // it against the typed amount without re-fetching on every keystroke.
    async function ca_mvShowRowBalance(bankId, row) {
        const el = row.querySelector('.ca-mv-from-row-balance');
        delete row.dataset.balance;
        if (!bankId) { el.style.display = 'none'; ca_mvCheckRowCoverage(row); return; }
        try {
            const res = await apiGet(CA_API, `accounts/${bankId}/balance`);
            const available = Number(res.data?.available_balance) || 0;
            row.dataset.balance = available;
            el.textContent = `Available balance: ${money(available)}`;
            el.style.display = '';
        } catch (e) {
            el.textContent = `Could not load this account's balance — ${e.message}`;
            el.style.display = '';
        }
        ca_mvCheckRowCoverage(row);
    }
    // Whether THIS row's own account can cover the amount typed into it — a per-account version
    // of checkDvCoverage()'s To Account check, since each From account in a split only has its
    // own balance to draw from.
    function ca_mvCheckRowCoverage(row) {
        const el = row.querySelector('.ca-mv-from-row-coverage');
        const balance = row.dataset.balance;
        const amount = parseAmount(row.querySelector('input').value);
        if (balance === undefined || !(amount > 0)) {
            el.style.display = 'none';
            return;
        }
        const available = Number(balance);
        const remaining = Math.round((available - amount) * 100) / 100;
        if (amount > available) {
            el.textContent = `Insufficient — only ${money(available)} available`;
            el.style.color = '#B42318';
        } else {
            el.textContent = `Sufficient — deducting ${money(amount)}, remaining ${money(remaining)}`;
            el.style.color = '#1A7F37';
        }
        el.style.display = '';
    }
    $('ca-mv-from-add-btn')?.addEventListener('click', ca_mvAddFromLeg);
    // { bank_account_id, amount }[] from the rows currently on screen — rows missing either an
    // account or a positive amount are left out rather than rejected, so a half-filled blank row
    // left over from clicking "+ Add Account" once too often doesn't block submission.
    function ca_mvCollectFromLegs() {
        return [...document.querySelectorAll('#ca-mv-from-extra-list .ca-mv-from-row')].map(row => ({
            bank_account_id: row.querySelector('select').value || null,
            amount: parseAmount(row.querySelector('input').value),
        })).filter(leg => leg.bank_account_id && leg.amount > 0);
    }

    // A banner (not a small inline hint — easy to miss next to a label) showing the selected
    // account's available balance. Returns the available balance (or null — nothing selected, or
    // the lookup failed) so callers that need the number (checkDvCoverage()) don't have to
    // re-parse the banner text.
    async function showAccountBalanceHint(bankId, bannerElId, label) {
        const el = $(bannerElId);
        if (!el) return null;
        if (!bankId) { el.style.display = 'none'; return null; }
        try {
            const res = await apiGet(CA_API, `accounts/${bankId}/balance`);
            const available = Number(res.data?.available_balance) || 0;
            el.textContent = `Available balance: ${money(available)}`;
            el.style.display = '';
            return available;
        } catch (e) {
            el.textContent = `Could not load ${label.toLowerCase()}'s balance — ${e.message}`;
            el.style.display = '';
            return null;
        }
    }
    // From Account's own balance, tracked so ca_mvUpdateMainFromDeduction() can show what the
    // transfer leaves it with — without re-fetching on every Transfer Amount keystroke.
    let ca_fromAccountBalance = null;
    $('ca-mv-from')?.addEventListener('change', async e => {
        ca_fromAccountBalance = await showAccountBalanceHint(e.target.value, 'ca-mv-from-balance', 'From Account');
        checkDvCoverage();
        ca_mvUpdateMainFromDeduction();
    });
    // "Deducting ₱X — remaining ₱Y" next to the From Account's balance, same idea as each Split
    // row's own coverage indicator — only meaningful while NOT splitting (splitting bypasses the
    // main From Account/Transfer Amount entirely, see ca_mvSyncMainFromState()).
    function ca_mvUpdateMainFromDeduction() {
        const el = $('ca-mv-from-deduct');
        const splitting = !!document.querySelector('#ca-mv-from-extra-list .ca-mv-from-row');
        // Splitting bypasses the main From Account entirely; no account picked yet has nothing
        // to deduct from.
        if (splitting || ca_fromAccountBalance === null) { el.style.display = 'none'; return; }
        const amount = parseAmount($('ca-mv-amount').value);
        if (!(amount > 0)) { el.style.display = 'none'; return; }
        const remaining = Math.round((ca_fromAccountBalance - amount) * 100) / 100;
        el.textContent = `Deducting ${money(amount)} — remaining ${money(remaining)}`;
        el.style.display = '';
    }
    $('ca-mv-amount')?.addEventListener('input', ca_mvUpdateMainFromDeduction);
    $('ca-mv-to')?.addEventListener('change', async e => {
        ca_toAccountBalance = await showAccountBalanceHint(e.target.value, 'ca-mv-to-balance', 'To Account');
        checkDvCoverage();
    });

    // Keeps the From Account(s) checklist in sync with the linked DV and the To Account's
    // balance — auto-checks/fills the DV's full amount into the first available account by
    // default, cut down to exactly the shortfall once the To Account turns out not to cover it
    // on its own. Re-runs on any DV or account change (checkDvCoverage() is called from both the
    // DV select's and the To Account select's change handlers).
    let ca_toAccountBalance = null;
    // true only while a linked DV's amount is already fully covered by the To Account on its own —
    // saveMovement() blocks submission in that case (see its own check), since no transfer is
    // actually needed to cover it.
    let ca_dvAlreadyCovered = false;
    // What the From side (however many accounts are checked) actually needs to add up to — the
    // shortfall once a linked DV turns out insufficient; null with no DV linked, or nothing left
    // to cover. Drives ca_mvUpdateFromTotal()'s "Total so far: X of Y required" line.
    let ca_dvShortfall = null;
    function checkDvCoverage() {
        const warnEl = $('ca-mv-dv-warning');
        const dvId = $('ca-mv-dv').value;
        const dv = dvId ? (ca_dvsForLinking || []).find(d => String(d.dv_id) === String(dvId)) : null;
        ca_dvAlreadyCovered = false;
        ca_dvShortfall = null;
        if (!dv) {
            warnEl.style.display = 'none';
            ca_mvUpdateFromTotal();
            return;
        }
        const dvAmount = Number(dv.net_amount) || 0;
        // Splitting across multiple From Accounts (any row added) bypasses the main Transfer
        // Amount entirely (see ca_mvSyncMainFromState()) — auto-fill the first row instead so
        // there's still a starting point; the running total (ca_mvUpdateFromTotal()) guides the
        // rest of the split.
        const setAmount = amt => {
            const firstRow = document.querySelector('#ca-mv-from-extra-list .ca-mv-from-row');
            if (firstRow) {
                firstRow.querySelector('input').value = amt.toFixed(2);
                formatAmountInput(firstRow.querySelector('input'));
            } else if ($('ca-mv-from').value) {
                // Only auto-fill once an actual From Account is chosen — filling Transfer Amount
                // in before that would make "Total so far" read as already covered when nothing
                // has actually been allocated to any account yet.
                $('ca-mv-amount').value = amt.toFixed(2);
                formatAmountInput($('ca-mv-amount'));
                ca_mvUpdateMainFromDeduction();
            }
        };
        if (ca_toAccountBalance === null) {
            // To Account not picked yet — default to the DV's full amount; once an account is
            // chosen this is re-run and may cut it down to the shortfall instead.
            warnEl.style.display = 'none';
            setAmount(dvAmount);
            ca_mvUpdateFromTotal();
            return;
        }
        if (ca_toAccountBalance >= dvAmount) {
            ca_dvAlreadyCovered = true;
            warnEl.textContent = `To Account's available balance (${money(ca_toAccountBalance)}) already covers the linked DV's amount (${money(dvAmount)}) — no transfer is needed to cover it. Pick a different To Account, or remove the Linked DV, to submit this request.`;
            warnEl.style.background = '#E7F6EC';
            warnEl.style.color = '#1A7F37';
            warnEl.style.display = '';
            setAmount(dvAmount);
            ca_mvUpdateFromTotal();
            return;
        }
        const shortfall = Math.round((dvAmount - ca_toAccountBalance) * 100) / 100;
        ca_dvShortfall = shortfall;
        warnEl.textContent = `To Account's available balance (${money(ca_toAccountBalance)}) is not enough to cover the linked DV's amount (${money(dvAmount)}) — the remaining ${money(shortfall)} needs to come from the From Account(s) below.`;
        warnEl.style.background = '#FFF8E6';
        warnEl.style.color = '#7E6908';
        warnEl.style.display = '';
        setAmount(shortfall);
        ca_mvUpdateFromTotal();
    }
    $('ca-mv-dv')?.addEventListener('change', checkDvCoverage);

    // Keeps Transfer Amount as a running total of the split rows (while splitting — see
    // ca_mvSyncMainFromState()), and shows "Total so far: X of Y required" once there's a DV
    // shortfall to measure against (no DV linked = no fixed target to compare to).
    function ca_mvUpdateFromTotal() {
        const legs = ca_mvCollectFromLegs();
        const splitting = !!document.querySelector('#ca-mv-from-extra-list .ca-mv-from-row');
        if (splitting) {
            $('ca-mv-amount').value = legs.reduce((s, l) => s + l.amount, 0).toFixed(2);
            formatAmountInput($('ca-mv-amount'));
        }
        const el = $('ca-mv-from-total');
        if (ca_dvShortfall === null) {
            el.style.display = 'none';
            return;
        }
        // Not splitting and nothing picked as From Account yet: nothing is actually allocated,
        // even if Transfer Amount already shows a suggested figure (checkDvCoverage() only ever
        // writes a suggestion into it once an account IS chosen, so this should stay in sync —
        // this guard is just extra safety against it reading as "already covered").
        const mainAllocated = $('ca-mv-from').value ? parseAmount($('ca-mv-amount').value) : 0;
        const allocated = Math.round((splitting ? legs.reduce((s, l) => s + l.amount, 0) : mainAllocated) * 100) / 100;
        const covered = allocated >= ca_dvShortfall;
        el.textContent = `Total so far: ${money(allocated)} of ${money(ca_dvShortfall)} required`;
        el.style.color = covered ? '#1A7F37' : '#7E6908';
        el.style.display = '';
    }

    // The Movement Request form's "Linked DV" picker — a plain bounded list, same convention as
    // check-disbursement-voucher-page.php's own #prepDvSelect; loaded once, reused across opens
    // (and across both the Request Movement and Notify FMD modals — selId defaults to the former).
    let ca_dvsForLinking = null;
    async function loadDvsForLinking(preselectId, selId) {
        const sel = $(selId || 'ca-mv-dv');
        if (!ca_dvsForLinking) {
            sel.innerHTML = '<option value="">Loading…</option>';
            try {
                const res = await apiGet(CA_API, 'dvs-for-linking');
                ca_dvsForLinking = res.data || [];
            } catch (e) {
                sel.innerHTML = '<option value="">Failed to load — ' + esc(e.message) + '</option>';
                return;
            }
        }
        sel.innerHTML = '<option value="">— None —</option>' +
            ca_dvsForLinking.map(d => `<option value="${d.dv_id}">${esc(d.dv_no)} — ${esc(d.claimant_name)} (${money(d.net_amount)})</option>`).join('');
        sel.value = preselectId || '';
    }

    // Only meaningful for a new Request (dv_id/expected_reversion_source live on
    // fims.cross_access_requests, not fims.fund_transfers — editing an existing Movement has
    // neither, so those two fields are hidden rather than shown-but-silently-discarded).
    let ca_isRequestFlow = true;
    function toggleRequestOnlyFields(isRequest) {
        ca_isRequestFlow = isRequest;
        // Linked DV's own visibility is further narrowed to Cross Access by onMovementTypeChange()
        // (called right after this in openMovementModal()) — not set here, so it isn't stomped.
        // Reversion-type edits still need the reversion-source group's display driven by
        // onMovementTypeChange(); for edits we simply keep it hidden outright.
        if (!isRequest) $('ca-mv-reversion-source-group').style.display = 'none';
    }

    function openMovementModal(prefillId, reversesId) {
        $('ca-mv-error').style.display = 'none';
        ['ca-mv-id', 'ca-mv-ftla-number', 'ca-mv-from', 'ca-mv-to', 'ca-mv-amount', 'ca-mv-purpose', 'ca-mv-remarks', 'ca-mv-repay-date', 'ca-mv-reversion-source'].forEach(id => { const el = $(id); if (el) el.value = ''; });
        $('ca-mv-type').value = reversesId ? 'REVERSION' : 'CROSS_ACCESS';
        $('ca-mv-date').value = new Date().toISOString().slice(0, 10);
        $('ca-mv-from-balance').style.display = 'none';
        $('ca-mv-from-deduct').style.display = 'none';
        $('ca-mv-to-balance').style.display = 'none';
        $('ca-mv-dv-warning').style.display = 'none';
        ca_toAccountBalance = null;
        ca_fromAccountBalance = null;
        ca_dvAlreadyCovered = false;
        ca_dvShortfall = null;
        $('ca-mv-from-extra-list').innerHTML = '';
        $('ca-mv-from-total').style.display = 'none';
        ca_mvSyncMainFromState();
        $('ca-mv-reverses').dataset.prefill = reversesId || '';
        toggleRequestOnlyFields(!prefillId);
        if (!prefillId) loadDvsForLinking();
        onMovementTypeChange();
        // Creating is now a Request (approval creates the real FTLA — see CrossAccessService::
        // approveMovementRequest()); editing an existing movement is untouched, no request involved.
        $('ca-mv-title').textContent = prefillId ? 'Edit Movement' : 'Request Movement';
        $('ca-mv-save').textContent = prefillId ? 'Save' : 'Submit Request';
        $('ca-mv-from').disabled = false;
        if (prefillId) {
            const r = ca.mv.records.find(x => String(x.fund_transfer_id) === String(prefillId));
            if (r) {
                $('ca-mv-id').value = r.fund_transfer_id;
                $('ca-mv-type').value = ['CROSS_ACCESS', 'INTER_ACCOUNT', 'REVERSION'].includes(r.transfer_type) ? r.transfer_type : 'CROSS_ACCESS';
                $('ca-mv-date').value = (r.transfer_date || '').slice(0, 10);
                $('ca-mv-from').value = r.from_bank_account_id || '';
                $('ca-mv-to').value = r.to_bank_account_id || '';
                $('ca-mv-amount').value = r.transfer_amount || '';
                formatAmountInput($('ca-mv-amount'));
                $('ca-mv-ftla-number').value = r.ftla_number || '';
                $('ca-mv-purpose').value = r.purpose || '';
                $('ca-mv-remarks').value = r.remarks || '';
                $('ca-mv-repay-date').value = (r.repayment_due_date || '').slice(0, 10);
                onMovementTypeChange();
                // Editing an existing REVERSION: the transfer it reverses is, by definition, no
                // longer "outstanding" (this very row is what reversed it), so it won't be in the
                // picker's options — show it as a fixed, disabled single option instead of
                // silently failing to select a value with no matching <option>.
                if (r.transfer_type === 'REVERSION' && r.reverses_transfer_id) {
                    const sel = $('ca-mv-reverses');
                    sel.innerHTML = `<option value="${r.reverses_transfer_id}" selected>Transfer #${r.reverses_transfer_id}</option>`;
                    sel.disabled = true;
                } else {
                    $('ca-mv-reverses').disabled = false;
                }
            }
        }
        openModal('ca-modal-movement');
    }

    async function saveMovement() {
        const id = $('ca-mv-id').value;
        const errEl = $('ca-mv-error');
        errEl.style.display = 'none';

        if (!id) {
            // Creating is now a Request — CrossAccessService::requestMovement() validates the
            // same required fields; Approve is what actually creates the FTLA (always DRAFT,
            // same as the old direct-create path).
            const type = $('ca-mv-type').value;
            // Splitting across multiple From Accounts (any row added below) replaces the main
            // From Account/Transfer Amount entirely — the first row becomes the request's own
            // from_bank_account_id/transfer_amount (unchanged columns), the rest become
            // additional_from_legs. With no rows, the main From Account/Transfer Amount are used
            // as the sole (primary, no additional legs) leg, same as before this capability existed.
            const legs = type === 'CROSS_ACCESS' ? ca_mvCollectFromLegs() : [];
            const [primaryLeg, ...extraLegs] = legs;
            const reqBody = {
                transfer_type: type,
                transfer_date: $('ca-mv-date').value,
                from_bank_account_id: primaryLeg ? primaryLeg.bank_account_id : ($('ca-mv-from').value || null),
                to_bank_account_id: $('ca-mv-to').value || null,
                transfer_amount: primaryLeg ? primaryLeg.amount : parseAmount($('ca-mv-amount').value),
                purpose: $('ca-mv-purpose').value.trim(),
                reverses_transfer_id: type === 'REVERSION' ? ($('ca-mv-reverses').value || null) : null,
                repayment_due_date: $('ca-mv-repay-date').value || null,
                dv_id: $('ca-mv-dv').value || null,
                expected_reversion_source: type === 'REVERSION' ? $('ca-mv-reversion-source').value.trim() : '',
                additional_from_legs: extraLegs,
            };
            if (!reqBody.to_bank_account_id) { errEl.textContent = 'To Account is required.'; errEl.style.display = ''; return; }
            if (type === 'CROSS_ACCESS' && document.querySelector('#ca-mv-from-extra-list .ca-mv-from-row') && !legs.length) { errEl.textContent = 'Enter an account and an amount greater than zero for each row, or remove the empty ones.'; errEl.style.display = ''; return; }
            if (!reqBody.from_bank_account_id) { errEl.textContent = 'From Account is required.'; errEl.style.display = ''; return; }
            if (!(reqBody.transfer_amount > 0)) { errEl.textContent = 'Transfer Amount must be greater than zero.'; errEl.style.display = ''; return; }
            if (!reqBody.purpose) { errEl.textContent = 'Purpose is required.'; errEl.style.display = ''; return; }
            if (reqBody.transfer_type !== 'REVERSION' && !reqBody.repayment_due_date) { errEl.textContent = 'Due Date is required.'; errEl.style.display = ''; return; }
            if (reqBody.transfer_type === 'REVERSION' && !reqBody.reverses_transfer_id) { errEl.textContent = 'Select which outstanding transfer this Reversion reverses.'; errEl.style.display = ''; return; }
            if (reqBody.dv_id && ca_dvAlreadyCovered) { errEl.textContent = 'The To Account\'s balance already covers the linked DV — no transfer is needed. Pick a different To Account, or remove the Linked DV, to submit this request.'; errEl.style.display = ''; return; }
            try {
                const res = await apiPost(CA_API, 'movement-requests', reqBody);
                toast(res.message || 'Movement Request submitted.', 'success');
                closeModal('ca-modal-movement');
                loadMovements();
                loadStats();
            } catch (e) {
                errEl.textContent = e.message;
                errEl.style.display = '';
            }
            return;
        }

        const body = {
            transfer_type: $('ca-mv-type').value,
            transfer_date: $('ca-mv-date').value,
            from_bank_account_id: $('ca-mv-from').value || null,
            to_bank_account_id: $('ca-mv-to').value || null,
            transfer_amount: parseAmount($('ca-mv-amount').value),
            purpose: $('ca-mv-purpose').value.trim(),
            remarks: $('ca-mv-remarks').value.trim(),
            is_temporary: !!$('ca-mv-repay-date').value,
            repayment_due_date: $('ca-mv-repay-date').value || null,
            ftla_number: $('ca-mv-ftla-number').value.trim(),
            reverses_transfer_id: $('ca-mv-type').value === 'REVERSION' ? ($('ca-mv-reverses').value || null) : null,
        };
        if (!body.to_bank_account_id) { errEl.textContent = 'To Account is required.'; errEl.style.display = ''; return; }
        if (!(body.transfer_amount > 0)) { errEl.textContent = 'Transfer Amount must be greater than zero.'; errEl.style.display = ''; return; }
        if (!body.purpose) { errEl.textContent = 'Purpose is required.'; errEl.style.display = ''; return; }
        if (body.transfer_type !== 'REVERSION' && !body.repayment_due_date) { errEl.textContent = 'Due Date is required.'; errEl.style.display = ''; return; }
        try {
            const res = await apiPost(FTLA_API, `update/${id}`, body);
            toast(res.message || 'Movement saved.', 'success');
            closeModal('ca-modal-movement');
            loadMovements();
            loadStats();
        } catch (e) {
            errEl.textContent = e.message;
            errEl.style.display = '';
        }
    }
    $('ca-mv-save')?.addEventListener('click', saveMovement);

    // ── Movement Detail / advance status ──
    async function openDetail(id) {
        try {
            const res = await apiGet(FTLA_API, id);
            const d = res.data;
            ca.detailId = id;
            const row = (label, value) => `<div class="fims-detail-item"><span class="fims-detail-label">${label}</span><span class="fims-detail-value">${value}</span></div>`;
            $('ca-detail-grid').innerHTML = [
                row('FTLA No.', `<span class="nha-mono">${esc(d.ftla_number||'—')}</span>`),
                row('Status', statusBadge(d.status)),
                row('Transfer Type', esc(TYPE_LABEL[d.transfer_type] || d.transfer_type || '—')),
                row('Transfer Date', fmtDate(d.transfer_date)),
                row('From Account', d.from_bank_account_id ? bankLabel(d.from_bank_account_id) : '—'),
                row('To Account', d.to_bank_account_id ? bankLabel(d.to_bank_account_id) : '—'),
                row('Transfer Amount', `<strong>${money(d.transfer_amount)}</strong>`),
                d.is_temporary ? row('Repayment Due Date', fmtDate(d.repayment_due_date)) : '',
                `<div class="fims-detail-item span-2"><span class="fims-detail-label">Purpose</span><span class="fims-detail-value">${esc(d.purpose||'—')}</span></div>`,
                d.remarks ? `<div class="fims-detail-item span-2"><span class="fims-detail-label">Remarks</span><span class="fims-detail-value">${esc(d.remarks)}</span></div>` : '',
                `<div class="fims-detail-item span-2"><span class="fims-detail-label">Status Line</span><span class="fims-detail-value">${ftlaStatusLine(d.status)}</span></div>`,
            ].join('');

            const idx = STATUS_ORDER.indexOf(d.status);
            const next = STATUS_ORDER[idx + 1];
            const advBtn = $('ca-detail-advance');
            if (next && !BLOCK_ADVANCE.includes(d.status)) {
                advBtn.style.display = '';
                advBtn.dataset.next = next;
                advBtn.textContent = `Advance to: ${ca.wfMeta[next]?.name || next}`;
            } else {
                advBtn.style.display = 'none';
            }
            openModal('ca-modal-detail');
        } catch (e) {
            toast('Failed to load movement: ' + e.message, 'error');
        }
    }
    $('ca-detail-advance')?.addEventListener('click', async function () {
        const next = this.dataset.next;
        if (!ca.detailId || !next) return;
        try {
            const res = await apiPost(FTLA_API, `update/${ca.detailId}`, { status: next });
            toast(res.message || 'Status updated.', 'success');
            closeModal('ca-modal-detail');
            loadMovements();
            loadStats();
        } catch (e) {
            toast('Failed: ' + e.message, 'error');
        }
    });

    // ══════════════════════════════════════════════════════
    // MOVEMENT REQUESTS — Cash Movements creation now goes through here first
    // (see saveMovement()'s request-vs-edit branch above). Approve calls
    // FtlaService::create() server-side; Reject requires a reason.
    // ══════════════════════════════════════════════════════
    const REQ_STATUS_BADGE = {
        PENDING: 'nha-bdg-amber', APPROVED: 'nha-bdg-blue', DOCUMENT_UPLOADED: 'nha-bdg-blue',
        GENERATED: 'nha-bdg-green', REJECTED: 'nha-bdg-red',
    };

    // ── Status line ──
    // Renders steps as [{label, owner: 'Treasury'|'FMD', state: 'done'|'current'|'todo'|'bad', title}]
    // plus an optional "waiting on" caption, so Treasury and FMD both see where a transaction is
    // and whose turn it is. Pure presentation — derived from fields the request already carries.
    function statusLine(steps, waitHtml) {
        const CHECK = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3.5" stroke-linecap="round" stroke-linejoin="round"><polyline points="5 12.5 10 17.5 19 7"/></svg>';
        const CROSS = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3.5" stroke-linecap="round"><line x1="6" y1="6" x2="18" y2="18"/><line x1="18" y1="6" x2="6" y2="18"/></svg>';
        const cur = steps.find(s => s.state === 'current');
        const tone = steps.some(s => s.state === 'bad') ? 'bad'
            : (!cur ? 'done' : (cur.owner === 'FMD' ? 'fmd' : ''));
        return `<div class="ca-sl">${waitHtml ? `<div class="ca-sl-banner ${tone}"><span>${waitHtml}</span></div>` : ''}<div class="ca-sl-steps">${steps.map((s, i) => `
            <div class="ca-sl-step ${s.state} ${s.owner === 'FMD' ? 'fmd' : 'treasury'}" title="${esc(s.title || '')}">
                <span class="ca-sl-node">${s.state === 'done' ? CHECK : (s.state === 'bad' ? CROSS : i + 1)}</span>
                <span class="ca-sl-lbl">${esc(s.label)}</span>
                <span class="ca-sl-sub">${esc(s.sub || '')}</span>
                <span class="ca-sl-own ${s.owner === 'Treasury' ? 'treasury' : 'fmd'}">${esc(s.owner)}</span>
            </div>`).join('')}</div></div>`;
    }

    // FTLA statuses from SUBMITTED_TO_ACCOUNTING onward are in FMD/Accounting's hands (JEV review
    // and posting); everything before that is Treasury's own FTLA workflow.
    const FTLA_FMD_STATUSES = ['SUBMITTED_TO_ACCOUNTING', 'COMPLETED'];

    // Full FTLA workflow (STATUS_ORDER) as a status line, for the Movement Details modal.
    function ftlaStatusLine(status) {
        if (status === 'CANCELLED') return statusLine([{ label: 'Cancelled', owner: 'Treasury', state: 'bad' }], '<b>Closed</b> — FTLA cancelled');
        const cur = STATUS_ORDER.indexOf(status);
        const steps = STATUS_ORDER.map((s, i) => ({
            label: ca.wfMeta[s]?.name || s.replace(/_/g, ' '),
            owner: FTLA_FMD_STATUSES.includes(s) ? 'FMD' : 'Treasury',
            state: cur < 0 ? 'todo' : (i < cur || status === 'COMPLETED' ? 'done' : (i === cur ? 'current' : 'todo')),
        }));
        const fmd = FTLA_FMD_STATUSES.includes(status);
        return statusLine(steps, status === 'COMPLETED' ? '<b>Complete</b>'
            : `Now: <b>${esc(ca.wfMeta[status]?.name || status || '—')}</b> — with <b>${fmd ? 'FMD' : 'Treasury'}</b>`);
    }

    function requestStatusLine(r) {
        const day = v => (v ? String(v).slice(0, 10) : '');
        const rejected = r.status === 'REJECTED';
        const approved = ['APPROVED', 'DOCUMENT_UPLOADED', 'GENERATED'].includes(r.status);
        const docDone = ['DOCUMENT_UPLOADED', 'GENERATED'].includes(r.status);
        const generated = r.status === 'GENERATED';
        const ftlaName = r.ftla_status ? (ca.wfMeta[r.ftla_status]?.name || r.ftla_status) : '';
        const ftlaDone = r.ftla_status === 'COMPLETED';
        const ftlaCancelled = r.ftla_status === 'CANCELLED';

        const steps = [
            { label: 'Requested', owner: 'FMD', state: 'done', sub: day(r.requested_at), title: `Requested ${day(r.requested_at)}${r.requested_by_name ? ' by ' + r.requested_by_name : ''}` },
            { label: rejected ? 'Rejected' : 'Treasury Review', owner: 'Treasury', sub: approved || rejected ? day(r.reviewed_at) : '',
              state: rejected ? 'bad' : (approved ? 'done' : 'current'),
              title: rejected ? (r.rejection_reason || 'Rejected') : (approved ? `Approved ${day(r.reviewed_at)}${r.reviewed_by_name ? ' by ' + r.reviewed_by_name : ''}` : 'Waiting for Treasury to approve or reject') },
            { label: 'Document', owner: 'FMD', sub: docDone ? day(r.document_uploaded_at) : '', state: rejected ? 'todo' : (docDone ? 'done' : (r.status === 'APPROVED' ? 'current' : 'todo')),
              title: docDone ? `Uploaded ${day(r.document_uploaded_at)}` : 'Supporting document from FMD' },
            { label: 'FTLA', owner: 'Treasury', sub: generated ? day(r.generated_at) : '', state: rejected ? 'todo' : (generated ? 'done' : (r.status === 'DOCUMENT_UPLOADED' ? 'current' : 'todo')),
              title: generated ? `${r.ftla_number || 'FTLA'} generated ${day(r.generated_at)}` : 'FTLA generated by Treasury' },
        ];
        let wait;
        if (rejected) {
            wait = `<b>Closed</b> — rejected by Treasury`;
        } else if (r.status === 'PENDING') {
            wait = `Waiting on <b>Treasury</b> — approve / reject`;
        } else if (r.status === 'APPROVED') {
            wait = `Waiting on <b>FMD</b> — upload supporting document`;
        } else if (r.status === 'DOCUMENT_UPLOADED') {
            wait = `Waiting on <b>Treasury</b> — FTLA generation failed, retry`;
        } else if (generated) {
            // Once the FTLA exists, carry on with ITS workflow so the line doesn't stop at "FTLA".
            const fmd = FTLA_FMD_STATUSES.includes(r.ftla_status);
            steps.push({ label: ftlaName || 'FTLA status', owner: fmd ? 'FMD' : 'Treasury',
                state: ftlaDone ? 'done' : (ftlaCancelled ? 'bad' : 'current'), title: `${r.ftla_number || 'FTLA'} — ${ftlaName}` });
            wait = ftlaDone ? `<b>Complete</b> — ${esc(r.ftla_number || 'FTLA')} posted`
                : ftlaCancelled ? `<b>Closed</b> — ${esc(r.ftla_number || 'FTLA')} cancelled`
                : `${esc(r.ftla_number || 'FTLA')}: <b>${esc(ftlaName || '—')}</b> — with <b>${fmd ? 'FMD' : 'Treasury'}</b>`;
        }
        return statusLine(steps, wait);
    }

    // Status line drops down under its row instead of taking a column.
    function toggleStatusLine(ev, key) {
        // Clicks on the row's own buttons/links (Approve, Upload, Document ↗ …) must not toggle it.
        if (ev && ev.target.closest('button, a, input, select, textarea')) return;
        const row = $('ca-sl-row-' + key), main = $('ca-mr-row-' + key);
        if (!row) return;
        const open = row.style.display === 'none';
        row.style.display = open ? '' : 'none';
        if (main) main.classList.toggle('open', open);
    }

    // Opens the uploaded supporting document inline instead of a new browser tab — looks the
    // record up from the already-loaded ca.mr.records rather than passing the (possibly
    // query-string-heavy, quote-unsafe) presigned URL straight through an inline onclick.
    function openDocPreview(requestId) {
        const r = ca.mr.records.find(x => x.request_id === requestId);
        const url = r && r.supporting_document_view_url;
        if (!url) return;
        $('ca-doc-preview-frame').src = url;
        $('ca-doc-preview-newtab').href = url;
        openModal('ca-modal-doc-preview');
    }


    // Approve opens a review modal first (the request's own details, read straight from the
    // already-loaded row — no extra fetch) rather than a generic "Continue?" confirm, so Treasury
    // sees exactly what it's approving (amount, accounts, purpose/justification, requester,
    // temporary/repayable terms) before committing.
    function approveMovementRequest(id) {
        const r = ca.mr.records.find(x => x.request_id === id);
        if (!r) return;
        const row = (label, value) => `<div class="fims-detail-item"><span class="fims-detail-label">${label}</span><span class="fims-detail-value">${value}</span></div>`;
        $('ca-approve-mv-grid').innerHTML = [
            row('Request No.', `<span class="nha-mono">${esc(requestNumber(r.request_id, r.requested_at))}</span>`),
            row('Transfer Type', esc(TYPE_LABEL[r.transfer_type] || r.transfer_type || '—')),
            row('Requested By', esc(r.requested_by_name || '—')),
            row('From Account', r.from_bank_name ? `${esc(r.from_bank_name)} — ${esc(r.from_account_name)}` : '—'),
            row('To Account', `${esc(r.to_bank_name)} — ${esc(r.to_account_name)}`),
            row('Transfer Amount', `<strong>${money(r.transfer_amount)}</strong>`),
            row('Requested On', fmtDate(r.requested_at)),
            r.dv_no ? row('Linked DV', esc(r.dv_no)) : '',
            r.is_temporary ? row('Due Date', fmtDate(r.repayment_due_date)) : '',
            `<div class="fims-detail-item span-2"><span class="fims-detail-label">Purpose</span><span class="fims-detail-value">${esc(r.purpose || '—')}</span></div>`,
            r.expected_reversion_source ? `<div class="fims-detail-item span-2"><span class="fims-detail-label">Expected Source of Reversion</span><span class="fims-detail-value">${esc(r.expected_reversion_source)}</span></div>` : '',
            ca_mvLegs(r).length ? `<div class="fims-detail-item span-2"><span class="fims-detail-label">Additional From Accounts</span><span class="fims-detail-value">${
                ca_mvLegs(r).map(leg => `${esc(bankLabel(leg.bank_account_id))} — ${money(leg.amount)}`).join('<br>')
            }</span></div>` : '',
        ].join('');
        $('ca-approve-mv-error').style.display = 'none';
        openModal('ca-modal-approve-movement');

        const confirmBtn = $('ca-approve-mv-confirm');
        confirmBtn.onclick = async () => {
            confirmBtn.disabled = true;
            try {
                const res = await apiPost(CA_API, `movement-requests/${id}/approve`, {});
                closeModal('ca-modal-approve-movement');
                toast(res.message || 'Movement Request approved.', 'success');
                loadMovementRequests();
                loadMovements();
                loadStats();
                if (tabLoaded.reversionMonitoring) loadReversionMonitoring();
            } catch (e) {
                $('ca-approve-mv-error').textContent = e.message;
                $('ca-approve-mv-error').style.display = '';
            } finally {
                confirmBtn.disabled = false;
            }
        };
    }

    // ── Upload Supporting Document (FMD, after Treasury's Approve) ──
    // Reuses the same shared /api/upload/file endpoint Collections' deposit slip upload uses —
    // the file itself is uploaded first, then its returned link is attached to the request via
    // uploadMovementDocument(). caUploadDocState tracks which request the hidden file input is
    // currently uploading for (there's one shared input, not one per row).
    let caUploadDocState = null;
    function pickMovementDocument(id) {
        caUploadDocState = id;
        $('ca-mr-upload-file').click();
    }
    $('ca-mr-upload-file')?.addEventListener('change', async function () {
        const file = this.files && this.files[0];
        const id = caUploadDocState;
        this.value = '';
        if (!file || !id) return;
        try {
            const fd = new FormData();
            fd.append('file', file);
            const token = window.ew?.API_JWT_TOKEN || '';
            const uploadRes = await fetch('/api/upload/file', { method: 'POST', headers: { 'X-Authorization': `Bearer ${token}` }, body: fd }).then(r => r.json());
            if (!uploadRes.success) { toast(uploadRes.message || 'Upload failed.', 'error'); return; }
            const res = await apiPost(CA_API, `movement-requests/${id}/upload-document`, { document_url: uploadRes.link });
            toast(res.message || 'Supporting document uploaded.', 'success');
            loadMovementRequests();
        } catch (e) {
            toast('Failed to upload: ' + e.message, 'error');
        }
    });

    // ── Generate FTLA (Treasury, after FMD's document upload) ──
    async function generateMovementFtla(id) {
        const run = async () => {
            try {
                const res = await apiPost(CA_API, `movement-requests/${id}/generate`, {});
                toast(res.message || 'FTLA generated.', 'success');
                loadMovementRequests();
                loadMovements();
                loadStats();
                if (tabLoaded.reversionMonitoring) loadReversionMonitoring();
            } catch (e) {
                toast('Failed to generate: ' + e.message, 'error');
            }
        };
        if (typeof nha_confirm === 'function') {
            nha_confirm('Generate FTLA', 'This will create the real FTLA (as Draft) from this request. Continue?', 'Generate', 'navy', run);
        } else if (confirm('Generate the FTLA for this Movement Request?')) {
            run();
        }
    }


    // ── Reject modal (Movement Requests) ──
    let caRejectId = null;
    function openRejectModal(kind, id) {
        caRejectId = id;
        $('ca-reject-reason').value = '';
        $('ca-reject-error').style.display = 'none';
        openModal('ca-modal-reject');
    }
    $('ca-reject-save')?.addEventListener('click', async function () {
        if (!caRejectId) return;
        const errEl = $('ca-reject-error');
        const reason = $('ca-reject-reason').value.trim();
        if (!reason) { errEl.textContent = 'A reason is required.'; errEl.style.display = ''; return; }
        errEl.style.display = 'none';
        try {
            const res = await apiPost(CA_API, `movement-requests/${caRejectId}/reject`, { rejection_reason: reason });
            toast(res.message || 'Request rejected.', 'success');
            closeModal('ca-modal-reject');
            loadMovementRequests();
        } catch (e) {
            errEl.textContent = e.message;
            errEl.style.display = '';
        }
    });

    // ══════════════════════════════════════════════════════
    // REVERSION MONITORING — is_temporary CROSS_ACCESS/INTER_ACCOUNT transfers overdue or due
    // soon for their own REVERSION movement (see fims.fund_transfers.reverses_transfer_id —
    // "02 - alter_table/90" — for how "already reversed" is determined for real).
    // ══════════════════════════════════════════════════════
    const URGENCY_BADGE = { OVERDUE: 'nha-bdg-red', DUE_SOON: 'nha-bdg-amber', ON_TRACK: 'nha-bdg-green', NO_DUE_DATE: 'nha-bdg-gray', REVERSED: 'nha-bdg-blue' };
    const URGENCY_LABEL = { OVERDUE: 'Overdue', DUE_SOON: 'Due Soon', ON_TRACK: 'On Track', NO_DUE_DATE: 'No Due Date', REVERSED: 'Reverted' };

    async function loadReversionMonitoring() {
        const tbody = $('ca-rv-tbody');
        tbody.innerHTML = '<tr><td colspan="9" class="nha-empty">Loading…</td></tr>';
        const params = new URLSearchParams({
            page: ca.rv.page, page_size: ca.rv.pageSize,
            urgency: $('ca-rv-urgency').value || '', reversion_status: $('ca-rv-status').value || '',
        });
        try {
            const res = await apiGet(CA_API, `reversion-monitoring?${params}`);
            ca.rv.records = res.data || [];
            ca.rv.total = res.total || 0;
            renderReversionMonitoring();
            renderReversionMonitoringPagination();
        } catch (e) {
            tbody.innerHTML = `<tr><td colspan="9" class="nha-empty" style="color:var(--red)">Failed to load: ${esc(e.message)}</td></tr>`;
        }
    }

    const REVERSION_STATUS_BADGE = { OUTSTANDING: 'nha-bdg-gray', PARTIALLY_REVERTED: 'nha-bdg-amber', REVERTED: 'nha-bdg-green' };
    const REVERSION_STATUS_LABEL = { OUTSTANDING: 'Outstanding', PARTIALLY_REVERTED: 'Partially Reverted', REVERTED: 'Reverted' };

    function renderReversionMonitoring() {
        const tbody = $('ca-rv-tbody');
        const offset = (ca.rv.page - 1) * ca.rv.pageSize;
        if (!ca.rv.records.length) {
            tbody.innerHTML = '<tr><td colspan="9" class="nha-empty">No temporary transfers found.</td></tr>';
            return;
        }
        tbody.innerHTML = ca.rv.records.map((r, i) => `
            <tr>
                <td class="nha-td-seq">${offset + i + 1}</td>
                <td><a href="javascript:void(0)" class="nha-tbl-link nha-mono" onclick="CA.openDetail(${r.fund_transfer_id})">${esc(r.ftla_number || '—')}</a></td>
                <td>${esc((r.transfer_date || '').slice(0, 10))}</td>
                <td>${esc(r.from_bank_name)} ${esc(r.from_account_name)} → ${esc(r.to_bank_name)} ${esc(r.to_account_name)}</td>
                <td class="text-right nha-amt">${money(r.transfer_amount)}${Number(r.reverted_amount) > 0 && r.reversion_status !== 'REVERTED'
                    ? `<div class="u-text-xs" style="color:var(--muted)">${money(r.remaining_amount)} remaining</div>` : ''}</td>
                <td>${esc((r.repayment_due_date || '').slice(0, 10)) || '—'}</td>
                <td class="text-center"><span class="nha-bdg ${URGENCY_BADGE[r.urgency] || 'nha-bdg-gray'}">${esc(URGENCY_LABEL[r.urgency] || r.urgency)}</span></td>
                <td class="text-center">
                    <span class="nha-bdg ${REVERSION_STATUS_BADGE[r.reversion_status] || 'nha-bdg-gray'}">${esc(REVERSION_STATUS_LABEL[r.reversion_status] || r.reversion_status)}</span>
                    ${r.reversed_by_ftla_numbers ? `<div class="u-text-xs" style="color:var(--muted)">via ${esc(r.reversed_by_ftla_numbers)}</div>` : ''}
                </td>
                <td class="text-center">
                    ${r.reversion_status === 'REVERTED'
                        ? '—'
                        : (ca.canRequest
                            // "Create Reversion" opens Request Movement (createReversion() ->
                            // openMovementModal(null, transferId)) — a REQUEST, same as any other
                            // Movement Request, so it's FMD's (the requester's) action to take.
                            // Still offered on a PARTIALLY_REVERTED row — an installment plan is
                            // just more than one of these against the same original transfer.
                            ? `<button class="nha-btn nha-btn-primary nha-btn-sm" onclick="CA.createReversion(${r.fund_transfer_id})">${r.reversion_status === 'PARTIALLY_REVERTED' ? 'Continue Reversion' : 'Create Reversion'}</button>`
                            // Treasury doesn't request — it prompts FMD instead (same data either
                            // way, see reversionMonitoringSql()'s own lack of a requested_by filter).
                            : `<button class="nha-btn nha-btn-outline nha-btn-sm" onclick="CA.notifyForReversion(${r.fund_transfer_id})">Notify for Reversion</button>`)}
                </td>
            </tr>`).join('');
    }

    function renderReversionMonitoringPagination() {
        const info = $('ca-rv-pag-info'), ctrl = $('ca-rv-pag-controls');
        const from = ca.rv.total ? (ca.rv.page - 1) * ca.rv.pageSize + 1 : 0;
        const to = Math.min(ca.rv.page * ca.rv.pageSize, ca.rv.total);
        info.textContent = ca.rv.total ? `Showing ${from}–${to} of ${ca.rv.total} records` : 'Showing 0 records';
        const pages = Math.ceil(ca.rv.total / ca.rv.pageSize) || 1;
        let html = '';
        for (let p = 1; p <= pages; p++) {
            if (pages > 7 && Math.abs(p - ca.rv.page) > 2 && p !== 1 && p !== pages) {
                if (p === 2 || p === pages - 1) html += '<span class="nha-pag-ellipsis">…</span>';
                continue;
            }
            html += `<button class="nha-pag-btn${p === ca.rv.page ? ' active' : ''}" data-p="${p}">${p}</button>`;
        }
        ctrl.innerHTML = html;
        ctrl.querySelectorAll('[data-p]').forEach(b => b.addEventListener('click', () => { ca.rv.page = parseInt(b.dataset.p, 10); loadReversionMonitoring(); }));
    }

    function createReversion(transferId) {
        openMovementModal(null, transferId);
    }

    $('ca-rv-urgency')?.addEventListener('change', () => { ca.rv.page = 1; loadReversionMonitoring(); });
    $('ca-rv-status')?.addEventListener('change', () => { ca.rv.page = 1; loadReversionMonitoring(); });

    // ══════════════════════════════════════════════════════
    // TABS / FILTERS / INIT
    // ══════════════════════════════════════════════════════
    const tabLoaded = { reversionMonitoring: false };
    function switchTab(tab) {
        document.querySelectorAll('#ca-tabs .nha-tab').forEach(b => b.classList.toggle('active', b.dataset.tab === tab));
        $('ca-panel-movements').classList.toggle('active', tab === 'movements');
        $('ca-panel-reversion-monitoring').classList.toggle('active', tab === 'reversion-monitoring');
        // The header's "Request Movement" button only shows on the Movements tab (and never for a
        // Treasury-only user — see loadMyScope(); a Super Admin still gets it).
        const movementHomeTab = 'movements';
        $('ca-btn-new-movement').style.display = (tab === movementHomeTab && ca.canRequest) ? '' : 'none';
        if (tab === 'reversion-monitoring' && !tabLoaded.reversionMonitoring) { tabLoaded.reversionMonitoring = true; loadReversionMonitoring(); }
    }
    $('ca-tabs').addEventListener('click', e => { const b = e.target.closest('.nha-tab'); if (b) switchTab(b.dataset.tab); });

    ['ca-f-from', 'ca-f-to', 'ca-f-type', 'ca-f-status'].forEach(id =>
        $(id)?.addEventListener('change', () => { ca.mv.page = 1; loadMovements(); }));
    $('ca-f-search')?.addEventListener('input', () => {
        const clr = $('ca-f-search-clear');
        clr.hidden = !$('ca-f-search').value;
        ca.mv.page = 1;
        loadMovements();
    });
    $('ca-f-search-clear')?.addEventListener('click', () => { $('ca-f-search').value = ''; $('ca-f-search-clear').hidden = true; ca.mv.page = 1; loadMovements(); });
    $('ca-f-reset')?.addEventListener('click', () => {
        ['ca-f-from', 'ca-f-to', 'ca-f-type', 'ca-f-status', 'ca-f-search'].forEach(id => { $(id).value = ''; });
        $('ca-f-search-clear').hidden = true;
        ca.mv.page = 1;
        loadMovements();
    });

    $('ca-btn-new-movement')?.addEventListener('click', () => openMovementModal(null));
    $('ca-btn-refresh')?.addEventListener('click', () => { loadStats(); loadMovements(); });

    // Notify FMD — Treasury prompting FMD to submit a Cross Access request (see
    // CrossAccessService::notifyFmd()); just a notification, doesn't create anything itself —
    // picking a DV here only makes FMD's link open Request Movement with it already linked.
    // Which thing Treasury is notifying FMD about — the header button's generic "pick a DV"
    // (type 'dv'), or a specific row's "Notify for Reversion" (type 'reversion', transferId
    // fixed, no DV involved). Everything below branches on this rather than duplicating the
    // modal/preview/send plumbing per context.
    let ca_notifyContext = { type: 'dv', transferId: null };

    function ca_notifyFmdReset() {
        $('ca-notify-fmd-message').value = '';
        $('ca-notify-fmd-error').style.display = 'none';
        $('ca-notify-fmd-progress').style.display = 'none';
    }
    $('ca-btn-notify-fmd')?.addEventListener('click', async () => {
        ca_notifyContext = { type: 'dv', transferId: null };
        ca_notifyFmdReset();
        $('ca-notify-fmd-dv-group').style.display = '';
        $('ca-notify-fmd-transfer-group').style.display = 'none';
        $('ca-notify-fmd-preview-subject').textContent = 'Treasury requests a Cross Access movement';
        await loadDvsForLinking('', 'ca-notify-fmd-dv');
        ca_mvUpdateNotifyPreview();
        openModal('ca-modal-notify-fmd');
    });
    // Opened from a Needs Reversion row (Treasury's "Notify for Reversion" button) instead of the
    // header button — the transfer is already fixed, no DV picker involved.
    function ca_notifyForReversion(transferId) {
        const r = (ca.rv.records || []).find(x => String(x.fund_transfer_id) === String(transferId));
        if (!r) return;
        ca_notifyContext = { type: 'reversion', transferId };
        ca_notifyFmdReset();
        $('ca-notify-fmd-dv-group').style.display = 'none';
        $('ca-notify-fmd-transfer-group').style.display = '';
        $('ca-notify-fmd-transfer-display').textContent =
            `${r.ftla_number || '#' + r.fund_transfer_id} — ${money(r.transfer_amount)}, due ${esc((r.repayment_due_date || '').slice(0, 10)) || '—'}`;
        $('ca-notify-fmd-preview-subject').textContent = 'Treasury requests a Reversion';
        ca_mvUpdateNotifyPreview();
        openModal('ca-modal-notify-fmd');
    }
    // Mirrors CrossAccessService::notifyFmd()'s own body construction (message + DV/transfer
    // line) so Treasury sees exactly what FMD will receive — the sender-name suffix that method
    // also adds is left out here since the page has no reason to know the logged-in user's
    // display name.
    function ca_mvUpdateNotifyPreview() {
        const el = $('ca-notify-fmd-preview-body');
        const message = $('ca-notify-fmd-message').value.trim();
        if (!message) { el.innerHTML = '<em>Type a message above to preview it.</em>'; return; }
        let line = '';
        if (ca_notifyContext.type === 'reversion') {
            const r = (ca.rv.records || []).find(x => String(x.fund_transfer_id) === String(ca_notifyContext.transferId));
            if (r) line = ` ${r.ftla_number || 'Transfer #' + r.fund_transfer_id} (${money(r.transfer_amount)}, due ${esc((r.repayment_due_date || '').slice(0, 10)) || '—'}) needs a Reversion.`;
        } else {
            const dvId = $('ca-notify-fmd-dv').value;
            const dv = dvId ? (ca_dvsForLinking || []).find(d => String(d.dv_id) === String(dvId)) : null;
            if (dv) line = ` DV ${dv.dv_no} (${dv.claimant_name}, ${money(dv.net_amount)}) needs it.`;
        }
        el.textContent = message + line;
    }
    $('ca-notify-fmd-message')?.addEventListener('input', ca_mvUpdateNotifyPreview);
    $('ca-notify-fmd-dv')?.addEventListener('change', ca_mvUpdateNotifyPreview);
    // Treasury submitting the request itself instead of (or alongside) notifying FMD — same
    // DV/transfer, via the same Request Movement modal FMD would otherwise use.
    $('ca-notify-fmd-create-request')?.addEventListener('click', () => {
        const isReversion = ca_notifyContext.type === 'reversion';
        const go = () => {
            closeModal('ca-modal-notify-fmd');
            if (isReversion) {
                createReversion(ca_notifyContext.transferId);
                return;
            }
            const dvId = $('ca-notify-fmd-dv').value;
            openMovementModal(null);
            $('ca-mv-type').value = 'CROSS_ACCESS';
            onMovementTypeChange();
            if (dvId) {
                loadDvsForLinking(dvId).then(() => checkDvCoverage());
            }
        };
        // Confirm with the same preview text Treasury was already reviewing above, rather than
        // jumping straight into Request Movement the moment this is clicked.
        const preview = $('ca-notify-fmd-preview-body').textContent.trim();
        const detail = preview ? ` for: "${preview}"` : '';
        if (typeof nha_confirm === 'function') {
            nha_confirm('Create Request', `Open Request Movement${detail} Continue?`, 'Continue', 'navy', go);
        } else if (confirm(`Open Request Movement${detail} Continue?`)) {
            go();
        }
    });
    $('ca-notify-fmd-send')?.addEventListener('click', async function () {
        const errEl = $('ca-notify-fmd-error');
        const message = $('ca-notify-fmd-message').value.trim();
        if (!message) { errEl.textContent = 'A message for FMD is required.'; errEl.style.display = ''; return; }
        errEl.style.display = 'none';
        this.disabled = true;
        $('ca-notify-fmd-progress').style.display = '';
        try {
            const body = ca_notifyContext.type === 'reversion'
                ? { message, transfer_id: ca_notifyContext.transferId }
                : { message, dv_id: $('ca-notify-fmd-dv').value || null };
            const res = await apiPost(CA_API, 'notify-fmd', body);
            toast(res.message || 'FMD notified.', 'success');
            closeModal('ca-modal-notify-fmd');
        } catch (e) {
            errEl.textContent = e.message;
            errEl.style.display = '';
        } finally {
            this.disabled = false;
            $('ca-notify-fmd-progress').style.display = 'none';
        }
    });

    // Exposed for inline onclick= handlers in rendered table rows.
    window.CA = {
        openDetail, openMovement: openMovementModal,
        approveMovementRequest, openRejectModal, createReversion, notifyForReversion: ca_notifyForReversion,
        pickMovementDocument, generateMovementFtla, openDocPreview, goToFtla, toggleStatusLine,
    };

    // Hides whichever half of the Movement Requests workflow the logged-in account can't act on
    // — same server-side rule (CrossAccessService::seesAllRequests()) already restricting the
    // data itself (getMovementRequests()), just mirrored here so FMD never sees an Approve/
    // Reject/Generate button that would just fail server-side, and a Treasury-only user never
    // sees a Request/Upload button meant for the requester side. A Super Admin gets both
    // (canRequest AND canApprove) — "show all" — rather than being treated as Treasury-only.
    async function loadMyScope() {
        try {
            const res = await apiGet(CA_API, 'my-scope');
            ca.canRequest = !!(res.data && res.data.can_request);
            ca.canApprove = !!(res.data && res.data.can_approve);
        } catch (e) {
            ca.canRequest = true;
            ca.canApprove = false;
        }
        document.body.classList.toggle('ca-can-approve', ca.canApprove);
        document.body.classList.toggle('ca-can-request', ca.canRequest);
        // Request Movement is the requester's own entry point — a Treasury-only user never
        // requests, only reviews, so the header button is hidden entirely for it regardless of
        // which tab is active.
        if (!ca.canRequest) {
            $('ca-btn-new-movement').style.display = 'none';
        }
        // Notify FMD is the reverse — only Treasury (the approver side) prompts FMD to submit a
        // request, not tied to any one tab (unlike Request Movement, which only shows on its
        // "home" tab).
        $('ca-btn-notify-fmd').style.display = ca.canApprove ? '' : 'none';
    }

    document.addEventListener('DOMContentLoaded', async () => {
        // Stats need none of the lookups, so they start alongside them instead of queueing behind
        // them; the Movements list does need them (badges, bank labels), so it waits for them.
        loadStats();
        await Promise.all([loadWorkflowMeta(), loadBankAccounts(), loadMyScope()]);
        loadMovements();
        // Deep link from a "Notify FMD" notification (CrossAccessService::notifyFmd()'s own
        // link) — previews which DV/transfer Treasury flagged (ca-modal-dv-notice, reused for
        // both) and only opens Request Movement once FMD confirms, rather than jumping straight in.
        const qs = new URLSearchParams(window.location.search);
        const dvId = qs.get('dv_id');
        const reversesId = qs.get('reverses');
        if (dvId && ca.canRequest) {
            await loadDvsForLinking();   // populates the ca_dvsForLinking cache; modal stays closed
            const dv = (ca_dvsForLinking || []).find(d => String(d.dv_id) === String(dvId));
            $('ca-dv-notice-lead').textContent = 'Treasury flagged this Disbursement Voucher as needing a Cross Access movement:';
            $('ca-dv-notice-no').textContent = dv ? dv.dv_no : `DV #${dvId}`;
            $('ca-dv-notice-claimant').textContent = dv ? dv.claimant_name : '';
            $('ca-dv-notice-amount').textContent = dv ? money(dv.net_amount) : '';
            $('ca-dv-notice-open').textContent = 'Open Request Movement';
            $('ca-dv-notice-open').onclick = () => {
                closeModal('ca-modal-dv-notice');
                openMovementModal(null);
                $('ca-mv-type').value = 'CROSS_ACCESS';
                onMovementTypeChange();
                loadDvsForLinking(dvId).then(() => checkDvCoverage());
            };
            openModal('ca-modal-dv-notice');
        } else if (reversesId && ca.canRequest) {
            try {
                const res = await apiGet(FTLA_API, reversesId);
                const t = res.data;
                $('ca-dv-notice-lead').textContent = 'Treasury flagged this transfer as needing a Reversion:';
                $('ca-dv-notice-no').textContent = t.ftla_number || `Transfer #${reversesId}`;
                $('ca-dv-notice-claimant').textContent = `Due ${esc((t.repayment_due_date || '').slice(0, 10)) || '—'}`;
                $('ca-dv-notice-amount').textContent = money(t.transfer_amount);
                $('ca-dv-notice-open').textContent = 'Create Reversion';
                $('ca-dv-notice-open').onclick = () => {
                    closeModal('ca-modal-dv-notice');
                    createReversion(reversesId);
                };
                openModal('ca-modal-dv-notice');
            } catch (e) { /* transfer no longer exists / already reversed — nothing to preview */ }
        }
    });
})();
</script>

<script>
/* ── NHA Toast / Confirm utilities (same as ftla-page.php's) — this page's own
   toast() falls back to plain window.alert() unless nha_toast exists globally. ── */
function nha_toast(msg, type, title) {
    const ICONS = {
        success: '<svg viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="color:var(--afims-success-hover, #0C7539)"><polyline points="20 6 9 17 4 12"/></svg>',
        error:   '<svg viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="color:var(--afims-danger, #DC3545)"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>',
        warning: '<svg viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="color:var(--afims-warning-text, #7E6908)"><path d="M10 3L19 17H1z"/><line x1="10" y1="9" x2="10" y2="13"/><circle cx="10" cy="15.5" r=".5" fill="currentColor"/></svg>',
        info:    '<svg viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="color:var(--afims-primary-text, #0035A9)"><circle cx="10" cy="10" r="9"/><line x1="10" y1="9" x2="10" y2="14"/><circle cx="10" cy="6.5" r=".5" fill="currentColor"/></svg>',
    };
    const LABELS = { success: 'Success', error: 'Error', warning: 'Warning', info: 'Info' };
    type = type || 'info';
    let c = document.getElementById('nha-toast-container');
    if (!c) { c = document.createElement('div'); c.id = 'nha-toast-container'; document.body.appendChild(c); }
    const t = document.createElement('div');
    t.className = `nha-toast nha-toast-${type}`;
    t.innerHTML = `<div class="nha-toast-ico">${ICONS[type] || ICONS.info}</div><div class="nha-toast-body"><div class="nha-toast-title">${title || LABELS[type] || 'Notice'}</div><div class="nha-toast-msg">${msg}</div></div><button class="nha-toast-close" onclick="this.closest('.nha-toast').remove()">×</button>`;
    c.appendChild(t);
    requestAnimationFrame(() => { requestAnimationFrame(() => t.classList.add('show')); });
    setTimeout(() => { t.classList.remove('show'); t.addEventListener('transitionend', () => t.remove(), { once: true }); }, 3500);
}
function nha_confirm(title, msg, actionLabel, actionStyle, onConfirm) {
    let ov = document.getElementById('nha-confirm-overlay');
    if (!ov) {
        ov = document.createElement('div'); ov.id = 'nha-confirm-overlay';
        ov.innerHTML = `<div id="nha-confirm-box"><div id="nha-confirm-hdr"><div id="nha-confirm-hdr-title"></div><button id="nha-confirm-close">×</button></div><div id="nha-confirm-body"></div><div id="nha-confirm-foot"><button class="nha-confirm-btn-cancel" id="nha-confirm-cancel">Cancel</button><button class="nha-confirm-btn-action" id="nha-confirm-action"></button></div></div>`;
        document.body.appendChild(ov);
        document.getElementById('nha-confirm-close').addEventListener('click', () => { ov.style.display = 'none'; });
        document.getElementById('nha-confirm-cancel').addEventListener('click', () => { ov.style.display = 'none'; });
    }
    document.getElementById('nha-confirm-hdr-title').textContent = title || 'Confirm';
    document.getElementById('nha-confirm-body').textContent = msg || '';
    const btn = document.getElementById('nha-confirm-action');
    btn.textContent = actionLabel || 'Confirm';
    btn.className = `nha-confirm-btn-action ${actionStyle || 'navy'}`;
    btn.onclick = () => { ov.style.display = 'none'; if (typeof onConfirm === 'function') onConfirm(); };
    ov.style.display = 'flex';
}
</script>
