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
 * "Cash Pooling" is net-new: fims.cash_pools (see "01 - table/59") + CrossAccessService
 * (app/routes/cross-access.php). A Pool Movement is still just a fund_transfers row
 * (transfer_type = POOL_MOVEMENT, pool_id set) — CrossAccessService::createPoolMovement()
 * validates the pool/members/balance then calls FtlaService::create(), it doesn't duplicate
 * that INSERT.
 *
 * NOT ported: TREASURY's separate "Cash Reversions" tab (its own reversion_type/fiscal-year
 * tracking table + service) — REVERSION here is just one more transfer_type value on the
 * same generic FTLA record, filterable in Cash Movements like any other type. TREASURY's own
 * "Cash Pooling" tab is hidden pending a redesign there; this port keeps Pooling visible since
 * there's no equivalent in-progress redesign to defer to here.
 */
$apiBase     = Config('API.FIMS_URL');
$apiBaseUrl  = json_encode(rtrim((string) $apiBase, '/') . '/');
?>
<link rel="stylesheet" href="/_shared/css/nha-fims.css?v=<?= @filemtime($_SERVER['DOCUMENT_ROOT'] . '/_shared/css/nha-fims.css') ?>" />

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
                New Movement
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
    <div class="fims-stat-grid" id="ca-stats" style="grid-template-columns:repeat(3,1fr)">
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
    </div>

    <!-- Sub-tabs -->
    <div class="nha-tabs no-print" id="ca-tabs" role="tablist">
        <button type="button" class="nha-tab active" data-tab="movements" role="tab">
            <svg fill="none" viewBox="0 0 24 24" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M8 7h12m0 0l-4-4m4 4l-4 4M16 17H4m0 0l4 4m-4-4l4-4"/></svg>
            Cash Movements
        </button>
        <button type="button" class="nha-tab" data-tab="pooling" role="tab">
            <svg fill="none" viewBox="0 0 24 24" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M4 4h7v7H4V4zm9 0h7v7h-7V4zM4 13h7v7H4v-7zm9 0h7v7h-7v-7z"/></svg>
            Cash Pooling
        </button>
    </div>

    <!-- ═══════════ PANEL: Cash Movements ═══════════ -->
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
                        <option value="DRAFT">Draft</option>
                        <option value="FOR_RM_APPROVAL">For RM Approval</option>
                        <option value="FOR_REVIEW">For Review</option>
                        <option value="FOR_APPROVAL">For Approval</option>
                        <option value="APPROVED">Approved</option>
                        <option value="TRANSMITTED">Transmitted</option>
                        <option value="VALIDATED">Validated</option>
                        <option value="SUBMITTED_TO_ACCOUNTING">Submitted to Accounting</option>
                        <option value="COMPLETED">Completed</option>
                        <option value="CANCELLED">Cancelled</option>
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
                            <th>#</th><th>FTLA No.</th><th>Date</th><th>Type</th>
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

    <!-- ═══════════ PANEL: Cash Pooling ═══════════ -->
    <div class="nha-panel" id="ca-panel-pooling">
        <div class="nha-filters no-print">
            <div class="nha-filter-row">
                <div class="nha-filter-group">
                    <label class="nha-filter-label">Fund Source</label>
                    <input type="text" id="ca-pf-fund-source" class="nha-filter-input" placeholder="e.g. GAA, Corporate Funds…">
                </div>
                <div class="nha-filter-group">
                    <label class="nha-filter-label">Status</label>
                    <select id="ca-pf-status" class="nha-filter-select">
                        <option value="">All</option>
                        <option value="ACTIVE">Active</option>
                        <option value="INACTIVE">Inactive</option>
                    </select>
                </div>
                <div class="nha-filter-group nha-filter-group-search">
                    <label class="nha-filter-label">Search</label>
                    <input type="text" id="ca-pf-search" class="nha-filter-input" placeholder="Pool name / description…">
                </div>
                <div class="nha-filter-group nha-filter-group-actions">
                    <button type="button" class="nha-btn nha-btn-outline" id="ca-pf-reset" title="Clear all filters">Reset</button>
                    <button type="button" class="nha-btn nha-btn-primary" id="ca-btn-new-pool">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" width="13" height="13"><line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/></svg>
                        New Pool
                    </button>
                </div>
            </div>
        </div>

        <div class="nha-table-wrap">
            <div class="nha-tbl-scroll">
                <table class="nha-tbl" id="ca-pools-table">
                    <thead>
                        <tr>
                            <th>#</th><th>Pool Name</th><th>Fund Source</th>
                            <th class="text-center">Member Accounts</th>
                            <th class="text-right">Total Pooled</th><th class="text-right">Available</th>
                            <th class="text-center">Status</th><th class="text-center nha-th-actions">Actions</th>
                        </tr>
                    </thead>
                    <tbody id="ca-pools-tbody"><tr><td colspan="8" class="nha-empty">Loading…</td></tr></tbody>
                </table>
            </div>
            <div class="nha-pag-wrap">
                <span id="ca-pools-pag-info">Showing 0 records</span>
                <div class="nha-pag-btns" id="ca-pools-pag-controls"></div>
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
                <div id="ca-mv-error" style="display:none;margin-bottom:12px;padding:8px 12px;border-radius:7px;background:#FDECEC;color:#B42318;font-size:13px;"></div>
                <input type="hidden" id="ca-mv-id">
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
                        <label class="form-label">From Account <span id="ca-mv-from-hint" class="u-text-xs" style="font-weight:400"></span></label>
                        <select class="form-control" id="ca-mv-from"><option value="">— Select —</option></select>
                    </div>
                    <div class="nha-fg">
                        <label class="form-label">To Account <span id="ca-mv-to-hint" class="u-text-xs" style="font-weight:400"></span></label>
                        <select class="form-control" id="ca-mv-to"><option value="">— Select —</option></select>
                    </div>
                    <div class="nha-fg">
                        <label class="form-label">Transfer Amount (PHP) *</label>
                        <input type="text" class="form-control" id="ca-mv-amount" inputmode="decimal" placeholder="0.00">
                    </div>
                    <div class="nha-fg">
                        <label class="form-label">FTLA Number</label>
                        <input type="text" class="form-control" id="ca-mv-ftla-number" placeholder="Auto-generated if left blank">
                    </div>
                </div>
                <div class="nha-fg" id="ca-mv-temp-group" style="display:none">
                    <label style="display:flex;align-items:center;gap:6px;cursor:pointer;">
                        <input type="checkbox" id="ca-mv-temp"> This is a temporary / repayable transfer
                    </label>
                    <div id="ca-mv-repay-wrap" style="display:none;margin-top:8px">
                        <label class="form-label">Repayment Due Date</label>
                        <input type="date" class="form-control" id="ca-mv-repay-date">
                    </div>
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
                <button type="button" class="nha-btn nha-btn-primary" id="ca-mv-save">Save</button>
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

    <!-- ═══════════ MODAL: New / Edit Cash Pool ═══════════ -->
    <div class="nha-overlay" id="ca-modal-pool" role="dialog" aria-modal="true">
        <div class="nha-modal u-modal-md">
            <div class="nha-modal-hdr">
                <div><div class="nha-modal-title" id="ca-pool-title">New Cash Pool</div></div>
                <button type="button" class="nha-modal-close" data-ca-close="ca-modal-pool">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" width="16" height="16"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
                </button>
            </div>
            <div class="nha-modal-body">
                <div id="ca-pool-error" style="display:none;margin-bottom:12px;padding:8px 12px;border-radius:7px;background:#FDECEC;color:#B42318;font-size:13px;"></div>
                <input type="hidden" id="ca-pool-id">
                <div class="fims-form-grid fims-form-grid-2">
                    <div class="nha-fg">
                        <label class="form-label">Pool Name *</label>
                        <input type="text" class="form-control" id="ca-pool-name">
                    </div>
                    <div class="nha-fg">
                        <label class="form-label">Fund Source</label>
                        <input type="text" class="form-control" id="ca-pool-fund-source" placeholder="e.g. GAA, Corporate Funds…">
                    </div>
                    <div class="nha-fg">
                        <label class="form-label">Effective Date</label>
                        <input type="date" class="form-control" id="ca-pool-eff-date">
                    </div>
                    <div class="nha-fg">
                        <label class="form-label">Status</label>
                        <select class="form-control" id="ca-pool-status">
                            <option value="ACTIVE">Active</option>
                            <option value="INACTIVE">Inactive</option>
                        </select>
                    </div>
                </div>
                <div class="nha-fg">
                    <label class="form-label">Description</label>
                    <textarea class="form-control" id="ca-pool-description" rows="2"></textarea>
                </div>
                <div class="nha-fg">
                    <label class="form-label">Authorized Approvers</label>
                    <textarea class="form-control" id="ca-pool-approvers" rows="2" placeholder="Names/titles authorized to approve movements within this pool"></textarea>
                </div>
                <div class="nha-fg">
                    <label class="form-label">Member Accounts</label>
                    <div style="display:flex;gap:8px;margin-bottom:8px">
                        <select class="form-control" id="ca-pool-add-account" style="flex:2"><option value="">— Select bank account —</option></select>
                        <select class="form-control" id="ca-pool-add-role" style="flex:1">
                            <option value="MEMBER">Member</option>
                            <option value="MASTER">Master</option>
                        </select>
                        <button type="button" class="nha-btn nha-btn-outline nha-btn-sm" id="ca-pool-add-member-btn">Add</button>
                    </div>
                    <div id="ca-pool-members-list" style="display:flex;flex-wrap:wrap;gap:6px"></div>
                </div>
            </div>
            <div class="nha-modal-foot">
                <button type="button" class="nha-btn nha-btn-ghost" data-ca-close="ca-modal-pool">Cancel</button>
                <button type="button" class="nha-btn nha-btn-primary" id="ca-pool-save">Save</button>
            </div>
        </div>
    </div>

    <!-- ═══════════ MODAL: Initiate Pool Movement ═══════════ -->
    <div class="nha-overlay" id="ca-modal-pool-movement" role="dialog" aria-modal="true">
        <div class="nha-modal u-modal-sm">
            <div class="nha-modal-hdr">
                <div><div class="nha-modal-title">Initiate Pool Movement</div><div class="fims-modal-subtitle" id="ca-pm-pool-name"></div></div>
                <button type="button" class="nha-modal-close" data-ca-close="ca-modal-pool-movement">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" width="16" height="16"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
                </button>
            </div>
            <div class="nha-modal-body">
                <div id="ca-pm-error" style="display:none;margin-bottom:12px;padding:8px 12px;border-radius:7px;background:#FDECEC;color:#B42318;font-size:13px;"></div>
                <input type="hidden" id="ca-pm-pool-id">
                <div id="ca-pm-members-list" style="margin-bottom:10px"></div>
                <div class="nha-fg">
                    <label class="form-label" style="display:flex;justify-content:space-between;align-items:center">
                        <span>From Account(s) — pool member *</span>
                        <label style="font-weight:400;display:flex;align-items:center;gap:4px;cursor:pointer">
                            <input type="checkbox" id="ca-pm-from-all"> Select all
                        </label>
                    </label>
                    <div id="ca-pm-from-list" style="border:1px solid var(--afims-border, #E4ECF2);border-radius:8px;padding:8px 10px;max-height:160px;overflow-y:auto"></div>
                </div>
                <div class="nha-fg">
                    <label class="form-label">To Account (pool member) *</label>
                    <select class="form-control" id="ca-pm-to"><option value="">— Select —</option></select>
                    <span class="u-text-xs" id="ca-pm-to-hint"></span>
                </div>
                <div class="nha-fg">
                    <label style="display:flex;align-items:center;gap:8px;cursor:pointer">
                        <input type="checkbox" id="ca-pm-sweep-full" checked>
                        <span>Sweep each selected account's full available balance (recommended for a pool sweep)</span>
                    </label>
                </div>
                <div class="fims-form-grid fims-form-grid-2">
                    <div class="nha-fg">
                        <label class="form-label">Amount (PHP) <span id="ca-pm-amount-req">*</span></label>
                        <input type="text" class="form-control" id="ca-pm-amount" inputmode="decimal" placeholder="0.00">
                        <span class="u-text-xs">Used for every selected account when not sweeping full balance.</span>
                    </div>
                    <div class="nha-fg">
                        <label class="form-label">Transfer Date *</label>
                        <input type="date" class="form-control" id="ca-pm-date">
                    </div>
                </div>
                <div class="nha-fg">
                    <label class="form-label">Purpose</label>
                    <textarea class="form-control" id="ca-pm-purpose" rows="2"></textarea>
                </div>
            </div>
            <div class="nha-modal-foot">
                <button type="button" class="nha-btn nha-btn-ghost" data-ca-close="ca-modal-pool-movement">Cancel</button>
                <button type="button" class="nha-btn nha-btn-primary" id="ca-pm-save">Initiate Movement</button>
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

    const ca = {
        bankAccounts: [],
        wfMeta: {},
        mv: { page: 1, pageSize: 15, total: 0, records: [] },
        pools: { page: 1, pageSize: 15, total: 0, records: [] },
        currentPoolMembers: [], // the pool modal's working member list before save
        detailId: null,
    };

    function $(id) { return document.getElementById(id); }
    function esc(s) {
        return String(s ?? '').replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
    }
    function money(v) { return 'PHP ' + parseFloat(v || 0).toLocaleString('en-PH', { minimumFractionDigits: 2 }); }
    function fmtInt(v) { return parseInt(v || 0, 10).toLocaleString(); }
    function fmtDate(v) { return v ? new Date(v).toLocaleDateString('en-PH', { year: 'numeric', month: 'short', day: 'numeric' }) : '—'; }
    function parseAmount(s) { return parseFloat(String(s ?? '').replace(/,/g, '')) || 0; }
    function formatAmountInput(el) {
        if (!el) return;
        const n = parseAmount(el.value);
        el.value = n ? n.toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 }) : '';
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
    function closeModal(id) { $(id)?.classList.remove('open'); }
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
            ['ca-f-from', 'ca-f-to', 'ca-mv-from', 'ca-mv-to', 'ca-pool-add-account'].forEach(id => {
                const el = $(id);
                if (el) el.innerHTML = optsHtml(id.startsWith('ca-f-') ? 'All Accounts' : '— Select —');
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
    async function loadStats() {
        try {
            const res = await apiGet(CA_API, 'stats');
            const d = res.data || {};
            document.querySelectorAll('#ca-stats .fims-stat-card').forEach(card => {
                const t = card.dataset.type;
                const s = d[t] || {};
                card.querySelector('.fims-stat-value').textContent = money(s.total_amount || 0);
                card.querySelector('.fims-stat-sub').textContent =
                    `${fmtInt(s.transaction_count || 0)} transaction(s) · Pending ${money(s.pending_amount || 0)}`;
            });
        } catch (e) { /* non-critical */ }
    }

    // ══════════════════════════════════════════════════════
    // CASH MOVEMENTS (generic FTLA list, scoped to these transfer types)
    // ══════════════════════════════════════════════════════
    async function loadMovements() {
        const tbody = $('ca-movements-tbody');
        tbody.innerHTML = '<tr><td colspan="10" class="nha-empty">Loading…</td></tr>';
        const params = new URLSearchParams({
            page: ca.mv.page,
            page_size: ca.mv.pageSize,
            transfer_type: $('ca-f-type').value || 'CROSS_ACCESS,INTER_ACCOUNT,POOL_MOVEMENT,REVERSION',
            status: $('ca-f-status').value || '',
            bank_id: $('ca-f-to').value || '',
            from_bank_id: $('ca-f-from').value || '',
            search: $('ca-f-search').value || '',
        });
        try {
            const res = await apiGet(FTLA_API, `list?${params}`);
            ca.mv.records = res.data || [];
            ca.mv.total = res.total || 0;
            renderMovements();
            renderMovementsPagination();
        } catch (e) {
            tbody.innerHTML = `<tr><td colspan="10" class="nha-empty" style="color:var(--red)">Failed to load: ${esc(e.message)}</td></tr>`;
        }
    }

    function renderMovements() {
        const tbody = $('ca-movements-tbody');
        const offset = (ca.mv.page - 1) * ca.mv.pageSize;
        if (!ca.mv.records.length) {
            tbody.innerHTML = '<tr><td colspan="10" class="nha-empty">No movements found.</td></tr>';
            return;
        }
        tbody.innerHTML = ca.mv.records.map((r, i) => `
            <tr>
                <td class="nha-td-seq">${offset + i + 1}</td>
                <td><a href="javascript:void(0)" class="nha-tbl-link nha-mono" onclick="CA.openDetail(${r.fund_transfer_id})">${esc(r.ftla_number || '—')}</a></td>
                <td>${fmtDate(r.transfer_date)}</td>
                <td>${esc(TYPE_LABEL[r.transfer_type] || r.transfer_type || '—')}</td>
                <td>${r.from_bank_name ? `${esc(r.from_bank_name)}<br><span class="nha-td-xs">${esc(r.from_account_number||'')}</span>` : '—'}</td>
                <td>${esc(r.to_bank_name||'—')}<br><span class="nha-td-xs">${esc(r.to_account_number||'')}</span></td>
                <td class="text-right nha-amt">${money(r.transfer_amount)}</td>
                <td>${r.is_temporary ? fmtDate(r.repayment_due_date) : '—'}</td>
                <td class="text-center">${statusBadge(r.status)}</td>
                <td class="text-center">
                    <button class="nha-btn nha-btn-ghost nha-btn-sm" onclick="CA.openDetail(${r.fund_transfer_id})">View</button>
                    ${r.status === 'DRAFT' ? `<button class="nha-btn nha-btn-ghost nha-btn-sm" onclick="CA.openMovement(${r.fund_transfer_id})">Edit</button>` : ''}
                </td>
            </tr>`).join('');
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
    function onMovementTypeChange() {
        const isTemp = $('ca-mv-type').value === 'CROSS_ACCESS';
        $('ca-mv-temp-group').style.display = isTemp ? '' : 'none';
        if (!isTemp) { $('ca-mv-temp').checked = false; $('ca-mv-repay-wrap').style.display = 'none'; }
    }
    $('ca-mv-type')?.addEventListener('change', onMovementTypeChange);
    $('ca-mv-temp')?.addEventListener('change', e => { $('ca-mv-repay-wrap').style.display = e.target.checked ? '' : 'none'; });
    $('ca-mv-amount')?.addEventListener('blur', () => formatAmountInput($('ca-mv-amount')));

    async function showAccountBalanceHint(bankId, hintElId) {
        const el = $(hintElId);
        if (!el) return;
        el.textContent = '';
        if (!bankId) return;
        try {
            const res = await apiGet(CA_API, `accounts/${bankId}/balance`);
            el.textContent = `Available: ${money(res.data?.available_balance)}`;
        } catch { /* non-critical */ }
    }
    $('ca-mv-from')?.addEventListener('change', e => showAccountBalanceHint(e.target.value, 'ca-mv-from-hint'));
    $('ca-mv-to')?.addEventListener('change', e => showAccountBalanceHint(e.target.value, 'ca-mv-to-hint'));

    function openMovementModal(prefillId) {
        $('ca-mv-error').style.display = 'none';
        ['ca-mv-id', 'ca-mv-ftla-number', 'ca-mv-from', 'ca-mv-to', 'ca-mv-amount', 'ca-mv-purpose', 'ca-mv-remarks', 'ca-mv-repay-date'].forEach(id => { const el = $(id); if (el) el.value = ''; });
        $('ca-mv-type').value = 'CROSS_ACCESS';
        $('ca-mv-date').value = new Date().toISOString().slice(0, 10);
        $('ca-mv-temp').checked = false;
        $('ca-mv-from-hint').textContent = '';
        $('ca-mv-to-hint').textContent = '';
        onMovementTypeChange();
        $('ca-mv-title').textContent = prefillId ? 'Edit Movement' : 'New Movement';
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
                $('ca-mv-temp').checked = !!r.is_temporary;
                $('ca-mv-repay-date').value = (r.repayment_due_date || '').slice(0, 10);
                onMovementTypeChange();
                if (r.is_temporary) $('ca-mv-repay-wrap').style.display = '';
            }
        }
        openModal('ca-modal-movement');
    }

    async function saveMovement() {
        const id = $('ca-mv-id').value;
        const body = {
            transfer_type: $('ca-mv-type').value,
            transfer_date: $('ca-mv-date').value,
            from_bank_account_id: $('ca-mv-from').value || null,
            to_bank_account_id: $('ca-mv-to').value || null,
            transfer_amount: parseAmount($('ca-mv-amount').value),
            purpose: $('ca-mv-purpose').value.trim(),
            remarks: $('ca-mv-remarks').value.trim(),
            is_temporary: $('ca-mv-temp').checked,
            repayment_due_date: $('ca-mv-repay-date').value || null,
            ftla_number: $('ca-mv-ftla-number').value.trim(),
        };
        const errEl = $('ca-mv-error');
        errEl.style.display = 'none';
        if (!body.to_bank_account_id) { errEl.textContent = 'To Account is required.'; errEl.style.display = ''; return; }
        if (!(body.transfer_amount > 0)) { errEl.textContent = 'Transfer Amount must be greater than zero.'; errEl.style.display = ''; return; }
        if (!body.purpose) { errEl.textContent = 'Purpose is required.'; errEl.style.display = ''; return; }
        try {
            const res = await apiPost(FTLA_API, id ? `update/${id}` : 'add', body);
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
    // CASH POOLING
    // ══════════════════════════════════════════════════════
    async function loadPools() {
        const tbody = $('ca-pools-tbody');
        tbody.innerHTML = '<tr><td colspan="8" class="nha-empty">Loading…</td></tr>';
        const params = new URLSearchParams({
            page: ca.pools.page,
            page_size: ca.pools.pageSize,
            fund_source: $('ca-pf-fund-source').value || '',
            status: $('ca-pf-status').value || '',
            search: $('ca-pf-search').value || '',
        });
        try {
            const res = await apiGet(CA_API, `pools?${params}`);
            ca.pools.records = res.data || [];
            ca.pools.total = res.total || 0;
            renderPools();
            renderPoolsPagination();
        } catch (e) {
            tbody.innerHTML = `<tr><td colspan="8" class="nha-empty" style="color:var(--red)">Failed to load: ${esc(e.message)}</td></tr>`;
        }
    }

    function renderPools() {
        const tbody = $('ca-pools-tbody');
        const offset = (ca.pools.page - 1) * ca.pools.pageSize;
        if (!ca.pools.records.length) {
            tbody.innerHTML = '<tr><td colspan="8" class="nha-empty">No Cash Pools found.</td></tr>';
            return;
        }
        tbody.innerHTML = ca.pools.records.map((r, i) => `
            <tr>
                <td class="nha-td-seq">${offset + i + 1}</td>
                <td><strong>${esc(r.pool_name)}</strong></td>
                <td>${esc(r.fund_source || '—')}</td>
                <td class="text-center"><span class="nha-bdg nha-bdg-blue">${r.member_count || 0}</span></td>
                <td class="text-right nha-amt">${money(r.total_pooled)}</td>
                <td class="text-right nha-amt">${money(r.available_balance)}</td>
                <td class="text-center"><span class="nha-bdg ${r.status === 'ACTIVE' ? 'nha-bdg-green' : 'nha-bdg-gray'}">${esc(r.status)}</span></td>
                <td class="text-center">
                    <button class="nha-btn nha-btn-primary nha-btn-sm" onclick="CA.openPoolMovement(${r.pool_id})" ${r.status !== 'ACTIVE' ? 'disabled' : ''}>Move</button>
                    <button class="nha-btn nha-btn-ghost nha-btn-sm" onclick="CA.openPool(${r.pool_id})">Edit</button>
                    <button class="nha-btn nha-btn-ghost nha-btn-sm" onclick="CA.deletePool(${r.pool_id})">Delete</button>
                </td>
            </tr>`).join('');
    }

    function renderPoolsPagination() {
        const info = $('ca-pools-pag-info'), ctrl = $('ca-pools-pag-controls');
        const from = ca.pools.total ? (ca.pools.page - 1) * ca.pools.pageSize + 1 : 0;
        const to = Math.min(ca.pools.page * ca.pools.pageSize, ca.pools.total);
        info.textContent = ca.pools.total ? `Showing ${from}–${to} of ${ca.pools.total} records` : 'Showing 0 records';
        const pages = Math.ceil(ca.pools.total / ca.pools.pageSize) || 1;
        let html = '';
        for (let p = 1; p <= pages; p++) {
            if (pages > 7 && Math.abs(p - ca.pools.page) > 2 && p !== 1 && p !== pages) {
                if (p === 2 || p === pages - 1) html += '<span class="nha-pag-ellipsis">…</span>';
                continue;
            }
            html += `<button class="nha-pag-btn${p === ca.pools.page ? ' active' : ''}" data-p="${p}">${p}</button>`;
        }
        ctrl.innerHTML = html;
        ctrl.querySelectorAll('[data-p]').forEach(b => b.addEventListener('click', () => { ca.pools.page = parseInt(b.dataset.p, 10); loadPools(); }));
    }

    // ── New / Edit Pool modal ──
    function renderPoolMembers() {
        const el = $('ca-pool-members-list');
        if (!ca.currentPoolMembers.length) { el.innerHTML = '<span class="u-text-xs">No member accounts added yet.</span>'; return; }
        el.innerHTML = ca.currentPoolMembers.map((m, i) => `
            <span class="nha-bdg nha-bdg-gray" style="display:inline-flex;align-items:center;gap:6px;padding:4px 8px">
                ${esc(bankLabel(m.bank_account_id))} <small>(${esc(m.role)})</small>
                <button type="button" onclick="CA.removePoolMember(${i})" style="border:none;background:none;cursor:pointer;color:inherit;font-weight:700">×</button>
            </span>`).join('');
    }
    function removePoolMember(i) { ca.currentPoolMembers.splice(i, 1); renderPoolMembers(); }
    $('ca-pool-add-member-btn')?.addEventListener('click', () => {
        const bankId = parseInt($('ca-pool-add-account').value, 10);
        if (!bankId) return;
        if (ca.currentPoolMembers.some(m => m.bank_account_id === bankId)) { toast('That account is already a member of this pool.', 'warning'); return; }
        ca.currentPoolMembers.push({ bank_account_id: bankId, role: $('ca-pool-add-role').value || 'MEMBER' });
        $('ca-pool-add-account').value = '';
        renderPoolMembers();
    });

    function openPoolModal(poolId) {
        $('ca-pool-error').style.display = 'none';
        ['ca-pool-id', 'ca-pool-name', 'ca-pool-fund-source', 'ca-pool-eff-date', 'ca-pool-description', 'ca-pool-approvers'].forEach(id => { const el = $(id); if (el) el.value = ''; });
        $('ca-pool-status').value = 'ACTIVE';
        ca.currentPoolMembers = [];
        $('ca-pool-title').textContent = poolId ? 'Edit Cash Pool' : 'New Cash Pool';
        if (poolId) {
            const r = ca.pools.records.find(x => String(x.pool_id) === String(poolId));
            apiGet(CA_API, `pools/${poolId}`).then(res => {
                const d = res.data || r || {};
                $('ca-pool-id').value = d.pool_id;
                $('ca-pool-name').value = d.pool_name || '';
                $('ca-pool-fund-source').value = d.fund_source || '';
                $('ca-pool-eff-date').value = (d.effective_date || '').slice(0, 10);
                $('ca-pool-status').value = d.status || 'ACTIVE';
                $('ca-pool-description').value = d.description || '';
                $('ca-pool-approvers').value = d.authorized_approvers || '';
                const members = Array.isArray(d.member_accounts) ? d.member_accounts : (JSON.parse(d.member_accounts || '[]'));
                ca.currentPoolMembers = members.map(m => ({ bank_account_id: m.bank_account_id, role: m.role || 'MEMBER' }));
                renderPoolMembers();
            }).catch(e => toast('Failed to load pool: ' + e.message, 'error'));
        } else {
            renderPoolMembers();
        }
        openModal('ca-modal-pool');
    }

    async function savePool() {
        const id = $('ca-pool-id').value;
        const errEl = $('ca-pool-error');
        errEl.style.display = 'none';
        const poolName = $('ca-pool-name').value.trim();
        if (!poolName) { errEl.textContent = 'Pool Name is required.'; errEl.style.display = ''; return; }
        const body = {
            pool_name: poolName,
            fund_source: $('ca-pool-fund-source').value.trim(),
            effective_date: $('ca-pool-eff-date').value || null,
            status: $('ca-pool-status').value,
            description: $('ca-pool-description').value.trim(),
            authorized_approvers: $('ca-pool-approvers').value.trim(),
            member_accounts: ca.currentPoolMembers,
        };
        try {
            const res = await apiPost(CA_API, id ? `pools/${id}` : 'pools', body);
            toast(res.message || 'Cash Pool saved.', 'success');
            closeModal('ca-modal-pool');
            loadPools();
        } catch (e) {
            errEl.textContent = e.message;
            errEl.style.display = '';
        }
    }
    $('ca-pool-save')?.addEventListener('click', savePool);

    async function deletePool(id) {
        if (!confirm('Delete this Cash Pool? This cannot be undone.')) return;
        try {
            const res = await apiDelete(CA_API, `pools/${id}`);
            toast(res.message || 'Cash Pool deleted.', 'success');
            loadPools();
        } catch (e) {
            toast('Failed to delete: ' + e.message, 'error');
        }
    }

    // ── Initiate Pool Movement modal ──
    // "To Account" auto-fills to the pool's Master account when there's exactly one (sweeps
    // conventionally flow Member -> Master); "From Account(s)" is a checklist, not a single
    // select, so one submit can sweep several — or all — member accounts into it at once.
    let ca_pmMembers = [];
    function renderFromChecklist() {
        const toId = $('ca-pm-to').value;
        const list = ca_pmMembers.filter(m => String(m.bank_account_id) !== String(toId));
        $('ca-pm-from-list').innerHTML = list.length ? list.map(m => `
            <label style="display:flex;align-items:center;gap:8px;padding:4px 0;cursor:pointer">
                <input type="checkbox" class="ca-pm-from-chk" value="${m.bank_account_id}" data-balance="${m.available_balance}">
                <span style="flex:1">${esc(m.bank_name)} — ${esc(m.account_name)} <small class="u-text-xs">(${esc(m.role || 'MEMBER')})</small></span>
                <strong>${money(m.available_balance)}</strong>
            </label>`).join('') : '<div class="nha-empty">No other member accounts in this pool.</div>';
        $('ca-pm-from-all').checked = false;
    }
    async function openPoolMovementModal(poolId) {
        $('ca-pm-error').style.display = 'none';
        ['ca-pm-amount', 'ca-pm-purpose'].forEach(id => { $(id).value = ''; });
        $('ca-pm-date').value = new Date().toISOString().slice(0, 10);
        $('ca-pm-pool-id').value = poolId;
        $('ca-pm-sweep-full').checked = true;
        $('ca-pm-amount').disabled = true;
        $('ca-pm-amount-req').textContent = '';
        try {
            const res = await apiGet(CA_API, `pools/${poolId}/balances`);
            const d = res.data;
            $('ca-pm-pool-name').textContent = d.pool_name;
            ca_pmMembers = d.members || [];
            $('ca-pm-members-list').innerHTML = `<div class="fims-form-grid fims-form-grid-2">${ca_pmMembers.map(m =>
                `<div class="nha-fg"><span class="u-text-xs">${esc(m.bank_name)} — ${esc(m.account_name)}</span><br><strong>${money(m.available_balance)}</strong></div>`).join('')}</div>`;
            const optsHtml = '<option value="">— Select —</option>' + ca_pmMembers.map(m =>
                `<option value="${m.bank_account_id}">${esc(m.bank_name)} — ${esc(m.account_name)} (${esc(m.role || 'MEMBER')})</option>`).join('');
            $('ca-pm-to').innerHTML = optsHtml;
            const masters = ca_pmMembers.filter(m => m.role === 'MASTER');
            if (masters.length === 1) {
                $('ca-pm-to').value = masters[0].bank_account_id;
                $('ca-pm-to-hint').textContent = 'Auto-filled: this pool\'s Master account.';
            } else {
                $('ca-pm-to-hint').textContent = masters.length > 1 ? 'This pool has more than one Master account — pick one.' : '';
            }
            renderFromChecklist();
            openModal('ca-modal-pool-movement');
        } catch (e) {
            toast('Failed to load pool: ' + e.message, 'error');
        }
    }
    $('ca-pm-to')?.addEventListener('change', renderFromChecklist);
    $('ca-pm-from-all')?.addEventListener('change', e => {
        document.querySelectorAll('.ca-pm-from-chk').forEach(cb => { cb.checked = e.target.checked; });
    });
    $('ca-pm-sweep-full')?.addEventListener('change', e => {
        $('ca-pm-amount').disabled = e.target.checked;
        $('ca-pm-amount-req').textContent = e.target.checked ? '' : '*';
        if (e.target.checked) $('ca-pm-amount').value = '';
    });
    $('ca-pm-amount')?.addEventListener('blur', () => formatAmountInput($('ca-pm-amount')));
    $('ca-pm-save')?.addEventListener('click', async function () {
        const errEl = $('ca-pm-error');
        errEl.style.display = 'none';
        const poolId = $('ca-pm-pool-id').value;
        const toId = $('ca-pm-to').value;
        const sweepFull = $('ca-pm-sweep-full').checked;
        const manualAmount = parseAmount($('ca-pm-amount').value);
        const checked = [...document.querySelectorAll('.ca-pm-from-chk:checked')];

        if (!toId) { errEl.textContent = 'To Account is required.'; errEl.style.display = ''; return; }
        if (!checked.length) { errEl.textContent = 'Select at least one From Account.'; errEl.style.display = ''; return; }
        if (!sweepFull && !(manualAmount > 0)) { errEl.textContent = 'Amount must be greater than zero.'; errEl.style.display = ''; return; }

        const jobs = checked.map(cb => ({
            bank_account_id: cb.value,
            amount: sweepFull ? Number(cb.dataset.balance) || 0 : manualAmount,
        }));
        const skipped = jobs.filter(j => !(j.amount > 0));
        const toRun = jobs.filter(j => j.amount > 0);
        if (!toRun.length) { errEl.textContent = 'None of the selected accounts have a balance to sweep.'; errEl.style.display = ''; return; }

        this.disabled = true;
        let okCount = 0;
        const errors = [];
        for (const job of toRun) {
            try {
                await apiPost(CA_API, 'pool-movements', {
                    pool_id: poolId,
                    from_bank_account_id: job.bank_account_id,
                    to_bank_account_id: toId,
                    transfer_amount: job.amount,
                    transfer_date: $('ca-pm-date').value,
                    purpose: $('ca-pm-purpose').value.trim(),
                });
                okCount++;
            } catch (e) {
                errors.push(e.message);
            }
        }
        this.disabled = false;

        if (okCount) {
            toast(`${okCount} Pool Movement${okCount > 1 ? 's' : ''} initiated.` + (skipped.length ? ` (${skipped.length} account(s) skipped — zero balance.)` : ''), 'success');
        }
        if (errors.length) {
            errEl.textContent = `${errors.length} movement(s) failed: ${errors.join('; ')}`;
            errEl.style.display = '';
        }
        if (okCount && !errors.length) closeModal('ca-modal-pool-movement');
        loadPools();
        loadMovements();
        loadStats();
    });

    // ══════════════════════════════════════════════════════
    // TABS / FILTERS / INIT
    // ══════════════════════════════════════════════════════
    const tabLoaded = { movements: false, pooling: false };
    function switchTab(tab) {
        document.querySelectorAll('#ca-tabs .nha-tab').forEach(b => b.classList.toggle('active', b.dataset.tab === tab));
        $('ca-panel-movements').classList.toggle('active', tab === 'movements');
        $('ca-panel-pooling').classList.toggle('active', tab === 'pooling');
        if (tab === 'pooling' && !tabLoaded.pooling) { tabLoaded.pooling = true; loadPools(); }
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

    ['ca-pf-status'].forEach(id => $(id)?.addEventListener('change', () => { ca.pools.page = 1; loadPools(); }));
    $('ca-pf-fund-source')?.addEventListener('input', () => { ca.pools.page = 1; loadPools(); });
    $('ca-pf-search')?.addEventListener('input', () => { ca.pools.page = 1; loadPools(); });
    $('ca-pf-reset')?.addEventListener('click', () => {
        ['ca-pf-fund-source', 'ca-pf-status', 'ca-pf-search'].forEach(id => { $(id).value = ''; });
        ca.pools.page = 1;
        loadPools();
    });

    $('ca-btn-new-movement')?.addEventListener('click', () => openMovementModal(null));
    $('ca-btn-new-pool')?.addEventListener('click', () => openPoolModal(null));
    $('ca-btn-refresh')?.addEventListener('click', () => { loadStats(); loadMovements(); if (tabLoaded.pooling) loadPools(); });

    // Exposed for inline onclick= handlers in rendered table rows.
    window.CA = { openDetail, openMovement: openMovementModal, openPool: openPoolModal, deletePool, openPoolMovement: openPoolMovementModal, removePoolMember };

    document.addEventListener('DOMContentLoaded', async () => {
        await Promise.all([loadWorkflowMeta(), loadBankAccounts()]);
        loadStats();
        loadMovements();
    });
})();
</script>
