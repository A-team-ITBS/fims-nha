<?php

namespace PHPMaker2024\FIMS;

/**
 * fund-registry-page.php — "Funding Registry": the SARO (with its NCAs), Trust Fund and NDRRMC registers of fims.fund_tracking on ONE page, told apart by
 * a row of tabs (All · SARO · Trust Fund · NDRRMC). An NCA is not a kind of its own here: it is part of its SARO — listed under it, added from its "+". (SRS 1.2.1 / 1.1.2.10 — Fund Sourcing Division, Financial Management Department.)
 *
 * They are the same kind of record — a fims.fund_tracking row whose tracking type (SARO / NCA / TRUST FUND / OR / NDRRMC) decides what it is — and what
 * differs is what the entry form shows, so this page is the SARO / NCA register (saro-registry-page.php), the Trust Funds page (trust-funds-page.php) and
 * the NDRRMC Registry (ndrrmc-registry-page.php) under one header, one set of filters and one table; the tab is the filter. Those three pages are still
 * there, unchanged. The look is theirs (the shared nha-fims.css: banner, filters, summary cards, tree table, one "Actions" dropdown per row, modals).
 *
 * The tabs — each is the table of that page, with the same columns and the same rules:
 *   All         every kind in one table: SAROs (each with the NCAs released under it), Trust Funds (each with the ORs received under it), NDRRMC records, and
 *               an NCA / OR that has no SARO / Trust Fund of its own. The columns are the union of the others; what a kind does not have is a dash.
 *   SARO        SAROs, each a parent row that expands into its NCAs. Amount · NCA Received · Unreleased · RFA Charged · Balance. (There is no NCA tab: an NCA
 *               belongs to a SARO. One with no SARO — which the NCA form cannot create — is listed on the All tab only.)
 *   Trust Fund  Trust Funds, each a parent row that expands into its ORs; an OR with no Trust Fund is a top-level row of its own ("OR · no Trust Fund").
 *   NDRRMC      the NDRRMC records, flat.
 * The amount of a child — an NCA, an OR — is in the "Received" column (the SARO register's NCA Received); a parent's own Received is the total of its
 * children. A tab is only a filter: the Fiscal Year range, the search, the Amount Unit and Per Page stay as they are when it changes (the agency
 * search belongs to the Trust Fund tab alone).
 *
 * Entries: the "+" in the first column's header opens the form for the tab's kind of record (SARO tab → a SARO, Trust Fund → a Trust Fund, NDRRMC → an
 * NDRRMC record); on the All tab it first asks "What are you adding?" (a SARO, a Trust Fund or an NDRRMC record). The "+" beside a SARO's NCA Received
 * amount opens the NCA form with that SARO already picked — the only way to add an NCA — and the "+" beside a Trust Fund's OR Received amount the OR form with that Trust Fund picked — as
 * on the pages above. Two forms, both modals in their own files, included below:
 *   form/saro-processing-form.php   SARO, NCA and OR             window.sarModal.open(id?, { type, parent })   → calls window.sr_reload() after a save
 *   form/trust-fund-form.php        Trust Fund and NDRRMC        window.trustFundModal.open(id?, { type })     → calls window.tfl_reload() after a save
 * Both are shown the same way (a modal, sections, the same fields where a kind has them); a kind shows only the fields it has — a SARO its
 * Project (and its Part 2), an NCA its SARO, an OR its Trust Fund. A Trust Fund and an NDRRMC record — the funds received other than a SARO — are the one
 * form: Part 1 General Information, the funding agreement (Reference ID, Fiscal Year, Fund Source, Funding Agency, Type of Funding Authority, Document Reference
 * No., Date of Agreement, Subject to Liquidation → Liquidation Deadline, Approved Funding Amount; "02 - alter_table/91" adds the columns). The SARO form is
 * told which type it opens (the tab or the picker) and so shows no Tracking Type choice ($sarLockType): a record's type cannot be changed from it. Edit opens
 * whichever form fits the row. (An NDRRMC record entered on the SARO form before this — with a project and description — keeps them; editing it
 * here leaves them as they are, since this form has no such fields.)
 *
 * Data comes from the FIMS API only:
 *   /fund_tracking/list  /fund_tracking/read/{id}  /fund_tracking/delete/{id}  /fund_tracking/fund_sourcing_determination   (fims.fund_tracking)
 *   /fiscal_year/all  /fund-tracking-type/all  /agency/all
 * The list asks for the tab's tracking types (type=…, repeatable); a tree tab adds roots_only=1 so paging walks the parent rows (a parent's children are
 * never split across pages), and the SARO tab root_type=SARO (an NCA with no SARO is on the All tab only). Every request leaves out records whose
 * is_supplemental is set (exclude_supplemental=1) — those are listed on supplemental-funds-page.php.
 * The summary cards and the counts on the tabs come from the one summary request (government_funds, special_funds, ndrrmc_funds, or_funds), so they cover
 * every matching record, not just the page on screen; they follow the Fiscal Year range.
 *
 * The NDRRMC tracking type is a row of fims.fund_tracking_type that "03 - alter_table/88 - fund_tracking_type_add_ndrrmc.sql" adds; without it the NDRRMC
 * tab says so and the "What are you adding?" picker keeps NDRRMC switched off. (The other types are in the seed data.)
 *
 * RFAs charged to a SARO (the RFA Charged and Balance columns, the SARO's transactions in View Details): see saro-registry-page.php — unchanged. A SARO's
 * "Unreleased" is its amount less its NCAs. View Details is a modal of this page built from /fund_tracking/read/{id}; Delete (last item of a row's Actions
 * menu) asks first, then calls DELETE /fund_tracking/delete/{id} — not offered for a SARO that still has NCAs, nor for an OR (as on the Trust Funds page);
 * the API refuses a Trust Fund that still has ORs and says why.
 */
@session_start();
$_fr_api = Config('API.FIMS_URL');

// WHO MAY MANAGE FUNDS — decided by the user's office (uac.users.rc_id):
//   the Financial Management Department (its rc_code 35-074-0000000-032 — compared by rc_code, not rc_id, whose format differs between datasets; rc_id 013 here)
//   and the superadmin (the built-in administrator, or a user whose level list has -1) get everything: the "+" New Record, the "+" beside a SARO's NCA / a
//   Trust Fund's OR, Edit, Create JEV, Submit for Approval, Approve / Return (a record that is For Approval — FMD or the admin, 12-08) and Delete.
//   Everybody else — Accounting, every other office, a user with no RC — gets View Details only.
// The same rule as FundTrackingAllocationService::canManageFunds (GlobalService::isFmdUser / isSuperAdminUser), which the API enforces: the write routes of
// app/routes/fund_tracking.php refuse everybody else with a 403, and the approval flags of each row (can_edit / can_submit / can_approve / can_return)
// are false for them. FAILS CLOSED: a user that cannot be looked up, or a failed lookup, only reads.
// "Create JEV" (an NCA row's Actions menu — the JEV is for the NCA, not the SARO) is NOT part of that: it is for the ACCOUNTING DEPARTMENT — the logged-in user's office is the Accounting Department
// (rc_code 35-074-0000000-031, rc_id 012 here; compared by rc_code like FMD's, whose rc_id format differs between datasets) — and for the ADMIN (the superadmin: the
// built-in administrator, or a user whose level list has -1). FMD does not get it by being FMD. An Accounting user therefore sees View Details + Create JEV and none
// of the fund write actions above. It goes to the Journal Entry Voucher page with that NCA's number already in the form's Reference No.
// (`JournalEntryVoucher?new_jev_nca=<NCA number>`, handled by journal-entry-voucher.php) — the JEV page and its API keep their own permissions.
// FAILS CLOSED like the rule above: no RC, or a failed lookup, is no button (the administrator is recognised from the session, so a failed lookup does not lock them out).
$_fr_userId = (int) CurrentUserID();
$_fr_isAdmin = $_fr_userId === -1 || in_array(-1, array_map('intval', explode(',', (string) CurrentUserLevel())), true);
$_fr_canManage = $_fr_isAdmin;
$_fr_canCreateJev = $_fr_isAdmin;
if ($_fr_userId > 0) {
    try {
        $_fr_u = ExecuteRow(
            'SELECT u.user_level_id, rc.rc_code FROM uac.users u LEFT JOIN fims.responsibility_code rc ON rc.rc_id = u.rc_id WHERE u.user_id = '.$_fr_userId,
            'DB'
        ) ?: null;
        if ($_fr_u) {
            $_fr_rcCode = trim((string) ($_fr_u['rc_code'] ?? ''));
            $_fr_isAdmin = $_fr_isAdmin || in_array('-1', array_map('trim', explode(',', (string) ($_fr_u['user_level_id'] ?? ''))), true);
            $_fr_canManage = $_fr_isAdmin || $_fr_rcCode === '35-074-0000000-032';
            $_fr_canCreateJev = $_fr_isAdmin || $_fr_rcCode === '35-074-0000000-031';
        }
    } catch (\Throwable $e) {
        $_fr_canManage = $_fr_isAdmin;       // what the session alone says: the administrator keeps the page, everybody else only reads
        $_fr_canCreateJev = $_fr_isAdmin;
        LogError('fund-registry-page: could not look up the current user\'s office / level — '.$e->getMessage());
    }
}
?>

<link rel="stylesheet" href="/_shared/css/nha-fims.css?v=<?= @filemtime($_SERVER['DOCUMENT_ROOT'] . '/_shared/css/nha-fims.css') ?>" />

<style>
    #fr-root { --fr-amt-scale: .85; --fr-line: color-mix(in srgb, var(--afims-success, #11A752) 50%, transparent); }

    /* ── Summary cards: grow with the amount instead of clipping it ── */
    #fr-root .nha-summary { display: flex; flex-wrap: wrap; gap: 14px; }
    #fr-root .nha-summary > .nha-sc { flex: 1 1 210px; min-width: 210px; }
    #fr-root .nha-sc-val { white-space: nowrap; }
    #fr-root .fr-amt-val { zoom: var(--fr-amt-scale, 1); }

    #fr-root .fr-range { display: flex; align-items: center; gap: 6px; }
    #fr-root .fr-range .nha-filter-select { width: 100px; }
    #fr-root .fr-fy-group { flex: 0 0 auto; max-width: none; }   /* two selects need more than nha-filter-group-lg's 200px */
    /* Widths come from these page classes alone (not the shared -md / -lg caps of 180 / 200px): Amount Unit's longest option,
       "Centavos (Full Amount)", is wider than 180px in IBM Plex Sans.
       PHPMaker's generated FIMS.css gives EVERY input[type=text]:not([size]) `min-width: 250px`, which a plain class selector cannot
       beat — hence the id-scoped rule below that lets the search box shrink to its group. */
    #fr-root .nha-filter-search-wrap { min-width: 0; }
    #fr-root .nha-filter-input { min-width: 0; max-width: 100%; }
    #fr-root .fr-unit-group { flex: 0 1 240px; min-width: 200px; }
    #fr-root .fr-unit-group .nha-filter-select { min-width: 0; text-overflow: ellipsis; }

    /* ── Tree table: a SARO is the strong parent row, the NCAs released under it the recessed rows below it ── */
    #fr-root .fr-tbl { min-width: 1440px; }
    #fr-root .fr-tbl .fr-num { font-family: 'IBM Plex Mono', monospace; text-align: right; white-space: nowrap; }
    #fr-root .fr-amt { font-size: calc(1em * var(--fr-amt-scale, 1)); white-space: nowrap; }
    /* Description is long text: the table shows its first lines (the whole text is the tooltip and is in View Details) */
    #fr-root .fr-desc { display: -webkit-box; -webkit-line-clamp: 3; -webkit-box-orient: vertical; overflow: hidden; max-width: 340px;
        font-size: 12px; white-space: normal; overflow-wrap: anywhere; }
    #fr-root .fr-empty { text-align: center; color: var(--afims-text-disabled, #A9AAB8); padding: 32px; font-size: 13px; }

    /* Each row sets --fr-row-bg; its cells paint it. The Actions cell is sticky (below), so it needs the same
       opaque colour as its row — a variable keeps that in one place for every row state. */
    #fr-root .fr-parent { --fr-row-bg: var(--afims-surface, #FFFFFF); }
    #fr-root .fr-parent > td, #fr-root .fr-child > td { background: var(--fr-row-bg); }
    #fr-root .fr-parent.has-kids { cursor: pointer; }
    #fr-root .fr-parent:hover { --fr-row-bg: var(--afims-surface-subtle, #F4F7FA); }

    /* Actions stay reachable at the right edge while the wide table scrolls sideways */
    #fr-root .fr-tbl thead th:last-child { position: sticky; right: 0; z-index: 3; background: var(--afims-heading-fill, #000E3E); }
    #fr-root .fr-parent > td:last-child, #fr-root .fr-child > td:last-child { position: sticky; right: 0; z-index: 2; box-shadow: -10px 0 10px -10px rgba(15, 32, 69, .28); }

    /* ── Actions dropdown (the same menu as budget-prop-page.php / supplemental-funds-page.php) ──────────────────────
       The menu is `position: fixed`, so the table's own overflow never clips it — but it sits inside the sticky Actions
       cell, which is a stacking context of its own. Every row's cell has the same z-index, so the cells of the rows BELOW
       would paint over the open menu: the cell that owns it is lifted above them while it is open. */
    #fr-root .nha-tools-menu { position: relative; display: inline-block; }
    #fr-root .nha-menu-trigger { display: inline-flex; align-items: center; gap: 5px; padding: 5px 10px; border-radius: 6px;
        font-size: 11px; font-weight: 600; cursor: pointer; border: 1px solid var(--afims-border, #E4ECF2);
        background: var(--afims-surface, #FFFFFF); color: var(--afims-text, #1A1B21); white-space: nowrap;
        font-family: 'IBM Plex Sans', sans-serif; transition: all .15s; }
    #fr-root .nha-menu-trigger:hover, #fr-root .nha-menu-trigger[aria-expanded="true"] { background: var(--afims-surface-subtle, #F4F7FA); border-color: var(--afims-text-disabled, #A9AAB8); }
    #fr-root .nha-menu-trigger svg { width: 12px; height: 12px; flex-shrink: 0; }
    #fr-root .nha-tools-dropdown { display: none; position: fixed; min-width: 170px; background: var(--afims-surface, #FFFFFF);
        border: 1px solid var(--afims-border, #E4ECF2); border-radius: 8px; box-shadow: 0 8px 24px rgba(0, 0, 0, .12);
        z-index: 9999; padding: 4px 0; text-align: left; }
    #fr-root .nha-tools-dropdown.open { display: block; }
    #fr-root .nha-menu-item { display: flex; align-items: center; gap: 8px; padding: 8px 12px; font-size: 12px; font-weight: 500;
        color: var(--afims-text, #1A1B21); text-decoration: none; white-space: nowrap; cursor: pointer;
        border: none; background: none; width: 100%; text-align: left; transition: background .1s; font-family: 'IBM Plex Sans', sans-serif; }
    #fr-root .nha-menu-item:hover, #fr-root .nha-menu-item:focus-visible { background: var(--afims-surface-subtle, #F4F7FA); color: var(--afims-heading-fill, #000E3E); outline: none; }
    #fr-root .nha-menu-item svg { width: 13px; height: 13px; flex-shrink: 0; opacity: .7; }
    #fr-root .nha-menu-divider { border-top: 1px solid var(--afims-border, #E4ECF2); margin: 3px 0; }
    #fr-root .nha-menu-item.danger { color: var(--afims-danger, #DC3545); }
    #fr-root .nha-menu-item.danger:hover, #fr-root .nha-menu-item.danger:focus-visible { background: var(--afims-danger-soft, #FAE1E3); color: var(--afims-danger, #DC3545); }
    /* Dark mode (SARO and NCA tabs share this menu): hover/focus text was the navy fill colour (navy on dark), the trigger was
       dim, and Delete's hover was a light-pink block */
    html.afims-dark[data-bs-theme="dark"] #fr-root .nha-menu-trigger { color: #FFFFFF; background: #3861BC; border-color: #3861BC; }
    html.afims-dark[data-bs-theme="dark"] #fr-root .nha-menu-trigger:hover,
    html.afims-dark[data-bs-theme="dark"] #fr-root .nha-menu-trigger[aria-expanded="true"] { background: #2E59B8; border-color: #2E59B8; }
    html.afims-dark[data-bs-theme="dark"] #fr-root .nha-tools-dropdown { background: var(--afims-surface, #1A1F38); border-color: var(--afims-border-strong, #4A5270); box-shadow: 0 8px 24px rgba(0,0,0,.45); }
    html.afims-dark[data-bs-theme="dark"] #fr-root .nha-menu-item { color: var(--afims-text, #E4ECF2); }
    html.afims-dark[data-bs-theme="dark"] #fr-root .nha-menu-item svg { opacity: .85; }
    html.afims-dark[data-bs-theme="dark"] #fr-root .nha-menu-item:hover,
    html.afims-dark[data-bs-theme="dark"] #fr-root .nha-menu-item:focus-visible { color: #FFFFFF; background: var(--afims-primary-soft, #0F2456); }
    html.afims-dark[data-bs-theme="dark"] #fr-root .nha-menu-item.danger { color: #F87171; }
    html.afims-dark[data-bs-theme="dark"] #fr-root .nha-menu-item.danger:hover,
    html.afims-dark[data-bs-theme="dark"] #fr-root .nha-menu-item.danger:focus-visible { color: #FCA5A5; background: rgba(220,53,69,.18); }
    html.afims-dark[data-bs-theme="dark"] #fr-root .nha-menu-divider { border-top-color: var(--afims-border-strong, #4A5270); }
    #fr-root .fr-tbl .fr-parent > td.fr-menu-open, #fr-root .fr-tbl .fr-child > td.fr-menu-open { z-index: 30; }

    /* parent: the STRONG row — bolder type; opened, a deeper blue band, a blue left rail and a stem down to its NCAs */
    #fr-root .fr-parent > td:first-child { vertical-align: top; white-space: nowrap; }
    #fr-root .fr-parent .fr-ref { font-size: 13px; font-weight: 700; }
    #fr-root .fr-parent.expanded { --fr-row-bg: color-mix(in srgb, var(--afims-primary-soft, #E6EBF6) 90%, var(--afims-primary, #0035A9)); }
    #fr-root .fr-parent.expanded > td { border-bottom: none; }
    #fr-root .fr-parent.expanded:hover { --fr-row-bg: color-mix(in srgb, var(--afims-primary-soft, #E6EBF6) 80%, var(--afims-primary, #0035A9)); }
    #fr-root .fr-parent.expanded > td:first-child { position: relative; box-shadow: inset 4px 0 0 var(--afims-primary, #0035A9); }
    #fr-root .fr-parent.expanded > td:first-child::after { content: ''; position: absolute; left: 26px; top: 34px; bottom: -1px; width: 2px; background: var(--fr-line); }

    #fr-root .fr-ref-line { display: flex; align-items: center; }
    #fr-root .fr-tags { display: flex; flex-wrap: wrap; gap: 6px; margin-top: 5px; padding-left: 28px; }
    #fr-root .fr-caret { display: inline-flex; align-items: center; justify-content: center; flex-shrink: 0; width: 22px; height: 22px; margin-right: 6px;
        border: 1px solid var(--afims-border, #E4ECF2); border-radius: 6px; background: var(--afims-surface, #FFFFFF); color: var(--afims-heading, #000E3E);
        transition: background .15s, color .15s, border-color .15s; }
    #fr-root .fr-caret svg { width: 12px; height: 12px; transition: transform .15s; }
    #fr-root .fr-caret.none { visibility: hidden; }
    #fr-root .fr-parent.has-kids:hover .fr-caret { border-color: var(--afims-heading, #000E3E); }
    #fr-root .fr-parent.expanded .fr-caret { background: var(--afims-heading-fill, #000E3E); border-color: var(--afims-primary, #0035A9); color: var(--afims-pure-white, #FFFFFF); }
    #fr-root .fr-parent.expanded .fr-caret svg { transform: rotate(90deg); }

    /* children: the LIGHTER rows — smaller type, a green rail, a tree connector (│ └) from the parent's chevron, dashed
       row lines and a solid closing line after the last one */
    #fr-root .fr-child { --fr-row-bg: color-mix(in srgb, var(--afims-success-soft, #DBF2E5) 14%, var(--afims-surface, #FFFFFF)); }
    #fr-root .fr-child > td { border-bottom: 1px dashed var(--afims-border, #E4ECF2); font-size: 12px; }
    #fr-root .fr-child:hover { --fr-row-bg: color-mix(in srgb, var(--afims-success-soft, #DBF2E5) 34%, var(--afims-surface, #FFFFFF)); }
    #fr-root .fr-child.last > td { border-bottom: 2px solid var(--afims-border-strong, #C5CEDA); }
    #fr-root .fr-child > td:first-child { position: relative; white-space: nowrap; box-shadow: inset 3px 0 0 var(--afims-success, #11A752); }
    #fr-root .fr-child > td:first-child::before { content: ''; position: absolute; left: 26px; top: 0; bottom: -1px; width: 2px; background: var(--fr-line); }
    #fr-root .fr-child.last > td:first-child::before { bottom: 50%; }
    #fr-root .fr-child > td:first-child::after { content: ''; position: absolute; left: 26px; top: 50%; width: 16px; height: 2px; background: var(--fr-line); }
    #fr-root .fr-child-ref { padding-left: 40px; }
    #fr-root .fr-child-ref .fr-tags { padding-left: 0; }
    #fr-root .fr-child .fr-ref { font-size: 12px; font-weight: 600; }

    /* the "+" in the SARO ID header: a new SARO, connected to nothing. The header is navy, so it is an outlined light circle that
       fills on hover. */
    #fr-root .fr-th-add { display: inline-flex; align-items: center; gap: 8px; }
    #fr-root .fr-th-plus { display: inline-flex; align-items: center; justify-content: center; flex-shrink: 0; width: 20px; height: 20px; padding: 0;
        border-radius: 50%; cursor: pointer; border: 1px solid rgba(255, 255, 255, .75); background: transparent; color: var(--afims-pure-white, #FFFFFF);
        transition: background .15s, color .15s, box-shadow .15s; }
    #fr-root .fr-th-plus svg { width: 11px; height: 11px; }
    #fr-root .fr-th-plus:hover, #fr-root .fr-th-plus:focus-visible { background: var(--afims-pure-white, #FFFFFF); color: var(--afims-heading-fill, #000E3E); outline: none;
        box-shadow: 0 0 0 3px rgba(255, 255, 255, .28); }

    /* the "+" beside a SARO's NCA Received amount: files a new NCA under that SARO */
    #fr-root .fr-nca-cell { display: inline-flex; align-items: center; justify-content: flex-end; gap: 8px; }
    #fr-root .fr-add-nca { display: inline-flex; align-items: center; justify-content: center; flex-shrink: 0; width: 22px; height: 22px; padding: 0;
        border-radius: 50%; cursor: pointer; border: 1px solid var(--afims-success, #11A752); background: var(--afims-surface, #FFFFFF);
        color: var(--afims-success, #11A752); transition: background .15s, color .15s, box-shadow .15s; }
    #fr-root .fr-add-nca svg { width: 12px; height: 12px; }
    #fr-root .fr-add-nca:hover:not(:disabled), #fr-root .fr-add-nca:focus-visible:not(:disabled) {
        background: var(--afims-success, #11A752); color: var(--afims-pure-white, #FFFFFF); outline: none; box-shadow: 0 0 0 3px color-mix(in srgb, var(--afims-success, #11A752) 22%, transparent); }
    #fr-root .fr-add-nca:disabled { cursor: not-allowed; opacity: .4; border-color: var(--afims-border, #E4ECF2); color: var(--afims-text-disabled, #A9AAB8); }

    #fr-root .fr-tag { display: inline-flex; align-items: center; font-size: 11px; font-weight: 600; padding: 2px 8px; border-radius: 20px; white-space: nowrap; }
    #fr-root .fr-tag-parent { background: var(--afims-primary-text, #0035A9); color: var(--afims-surface, #FFFFFF); letter-spacing: .04em; }
    #fr-root .fr-tag-count { background: var(--afims-surface, #FFFFFF); color: var(--afims-success-hover, #0C7539); box-shadow: inset 0 0 0 1px color-mix(in srgb, var(--afims-success, #11A752) 45%, transparent); }
    #fr-root .fr-tag-child { background: var(--afims-success-soft, #DBF2E5); color: var(--afims-success-hover, #0C7539); }
    #fr-root .fr-tag-none { background: var(--afims-surface-subtle, #F4F7FA); color: var(--afims-text-disabled, #A9AAB8); }

    /* ── Modals (shared .nha-overlay / .nha-modal) ── */
    #fr-root .fr-hint { display: block; margin-top: 4px; font-size: 11px; color: var(--afims-text-disabled, #A9AAB8); }

    /* ── View Details modal — the look of the Budget Preview modal (readone/budget-preview-readone.php): the SARO ID in the
       title, bordered info cards of label / value rows ── */
    #fr-root .frv-ref { margin-left: 8px; font-family: var(--mono); font-weight: 600; letter-spacing: .02em;
        color: color-mix(in srgb, var(--afims-primary, #0035A9) 40%, #FFFFFF); }
    #fr-root .frv-badge { margin-left: 12px; vertical-align: 1px; }
    #fr-root .frv-stats { display: grid; grid-template-columns: repeat(auto-fit, minmax(190px, 1fr)); gap: 12px; margin-bottom: 20px; }
    #fr-root .frv-stat { padding: 12px 16px; background: var(--afims-surface, #FFFFFF); border: 1px solid var(--bdr); border-left: 3px solid var(--afims-primary, #0035A9); border-radius: 12px; }
    #fr-root .frv-stat-l { font-size: 10.5px; font-weight: 700; letter-spacing: .05em; text-transform: uppercase; color: var(--sec); }
    #fr-root .frv-stat-v { margin-top: 5px; font: 700 17px/1.2 var(--mono); color: var(--afims-heading, #000E3E); white-space: nowrap; }
    #fr-root .frv-sec { margin-bottom: 20px; }
    #fr-root .frv-sec:last-child { margin-bottom: 0; }
    #fr-root .frv-sec-hd { margin: 0 0 8px; font-size: 11px; font-weight: 700; letter-spacing: .05em; text-transform: uppercase; color: var(--sec); }
    #fr-root .frv-info { display: grid; gap: 9px; padding: 15px 18px; background: var(--surf); border: 1px solid var(--bdr); border-radius: 12px; }
    #fr-root .frv-row { display: grid; grid-template-columns: 190px minmax(0, 1fr); gap: 12px; align-items: baseline; font-size: 13px; }
    #fr-root .frv-k { font-weight: 600; color: var(--sec); }
    #fr-root .frv-v { color: var(--txt); overflow-wrap: anywhere; }
    #fr-root .frv-muted { color: var(--subtle); }
    #fr-root .frv-doc { display: flex; align-items: center; gap: 10px; padding: 9px 12px; margin-bottom: 6px; font-size: 13px;
        background: var(--afims-surface, #FFFFFF); border: 1px solid var(--bdr); border-radius: 10px; }
    #fr-root .frv-doc svg { width: 16px; height: 16px; flex-shrink: 0; color: var(--afims-primary, #0035A9); }
    #fr-root .frv-doc a, #fr-root .frv-doc span { min-width: 0; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
    /* the NCA releases of a SARO, as a small table */
    #fr-root .frv-nca-wrap { overflow-x: auto; background: var(--afims-surface, #FFFFFF); border: 1px solid var(--bdr); border-radius: 12px; }
    /* a SARO's status (Draft / For Approval / Approved / Returned): a pill in the colour its status has in Settings */
    #fr-root .fr-st { display: inline-block; padding: 2px 10px; border-radius: 999px; font-size: 11px; font-weight: 700; letter-spacing: .02em; white-space: nowrap; }
    #fr-root .frv-nca .frv-total td { border-top: 1.5px solid var(--bdr); font-weight: 700; }
    #fr-root .frv-nca .frv-total.muted td { border-top: none; font-weight: 500; color: var(--sec); }
    #fr-root .fr-dec-text { margin: 0 0 12px; font-size: 13px; line-height: 1.5; }
    #fr-root .fr-dec-err { display: none; margin-top: 6px; font-size: 12px; color: var(--afims-danger, #DC3545); }
    #fr-root .frv-nca { width: 100%; border-collapse: collapse; font-size: 12.5px; }
    #fr-root .frv-nca th { padding: 8px 12px; text-align: left; white-space: nowrap; font-size: 10.5px; font-weight: 700; letter-spacing: .05em;
        text-transform: uppercase; color: var(--sec); background: var(--surf); border-bottom: 1px solid var(--bdr); }
    #fr-root .frv-nca td { padding: 9px 12px; border-bottom: 1px solid var(--bdr); }
    #fr-root .frv-nca tr:last-child td { border-bottom: none; }
    #fr-root .frv-nca .r { text-align: right; white-space: nowrap; font-family: var(--mono); }
    @media (max-width: 640px) { #fr-root .frv-row { grid-template-columns: 1fr; gap: 2px; } }


    /* ══ Funding Registry only (everything above is the SARO register's, carried over under the fr- prefix) ══ */

    /* ── Tabs: the shared pill bar (.nha-tabs), with a count on each ── */
    #fr-root .nha-tabs { overflow-x: auto; }
    #fr-root .nha-tab { flex: 1 1 0; min-width: max-content; }
    #fr-root .nha-tab-cnt { background: var(--afims-primary-soft, #E6EBF6); color: var(--afims-heading, #000E3E); }
    #fr-root .nha-tab.active .nha-tab-cnt { background: rgba(255, 255, 255, .22); color: var(--afims-pure-white, #FFFFFF); }
    #fr-root .nha-tab-cnt:empty { display: none; }

    /* ── Cells that only some kinds have ── */
    #fr-root .fr-agency { font-size: 12px; font-weight: 600; }
    #fr-root .fr-remarks { display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; overflow: hidden; max-width: 340px; margin-top: 2px;
        font-size: 11.5px; white-space: normal; overflow-wrap: anywhere; color: var(--afims-text-muted, #62657E); }
    #fr-root .fr-remarks-col { display: -webkit-box; -webkit-line-clamp: 3; -webkit-box-orient: vertical; overflow: hidden; max-width: 260px;
        font-size: 11.5px; white-space: normal; overflow-wrap: anywhere; color: var(--afims-text-muted, #62657E); }

    /* ── "What are you adding?" (the "+" on the All tab) ── */
    #fr-root .fr-pick { display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 10px; }
    #fr-root .fr-pick-btn { display: flex; flex-direction: column; align-items: flex-start; gap: 3px; padding: 14px 16px; text-align: left; cursor: pointer;
        border: 1.5px solid var(--afims-border, #E4ECF2); border-radius: 12px; background: var(--afims-surface, #FFFFFF);
        font-family: 'IBM Plex Sans', sans-serif; transition: border-color .15s, background .15s, box-shadow .15s; }
    #fr-root .fr-pick-btn:hover:not(:disabled), #fr-root .fr-pick-btn:focus-visible { border-color: var(--afims-heading-fill, #000E3E); outline: none;
        box-shadow: 0 2px 10px rgba(0, 14, 62, .12); }
    #fr-root .fr-pick-btn strong { font-size: 15px; letter-spacing: .02em; color: var(--afims-heading, #000E3E); }
    #fr-root .fr-pick-btn span { font-size: 11.5px; line-height: 1.35; color: var(--afims-text-muted, #62657E); }
    #fr-root .fr-pick-btn:disabled { cursor: not-allowed; opacity: .55; }
    #fr-root .fr-pick-btn:disabled strong { color: var(--afims-text-disabled, #A9AAB8); }
</style>

<div id="fr-root" class="nha-root">

    <!-- ── HEADER ─────────────────────────────────────────── -->
    <!-- same banner as the SARO / NCA register and User Access (app-page-header in _shared/css/nha-fims.css) -->
    <div class="app-page-header no-print">
        <div class="app-page-header-icon">
            <svg width="22" height="22" fill="none" viewBox="0 0 24 24" stroke="#fff" stroke-width="1.8">
                <path stroke-linecap="round" stroke-linejoin="round" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/>
            </svg>
        </div>
        <div>
            <h1 class="app-page-title">Funding Registry</h1>
            <p class="app-page-subtitle">SARO · NCA · Trust Fund · NDRRMC — Fund Tracking &amp; Monitoring</p>
        </div>
        <div class="app-page-header-actions">
            <button id="fr-refresh" type="button" class="nha-btn-hdr" title="Refresh">
                <svg viewBox="0 0 24 24" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/></svg>
                Refresh
            </button>
            <button id="fr-export-open" type="button" class="nha-btn-hdr" title="Export">
                <svg viewBox="0 0 24 24" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M4 16v2a2 2 0 002 2h12a2 2 0 002-2v-2M7 10l5 5 5-5M12 15V3"/></svg>
                Export
            </button>
            <span class="nha-hdr-upd" id="fr-updated">—</span>
        </div>
    </div>

    <!-- Error banner -->
    <div id="fr-error" class="nha-error" style="display:none;">
        <svg fill="none" viewBox="0 0 24 24" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/></svg>
        <span id="fr-error-msg">Failed to load data. Please refresh.</span>
    </div>

    <!-- A tracking type this tab needs is not in fims.fund_tracking_type yet (see fr_checkTypes) -->
    <div id="fr-notice" class="nha-error" style="display:none;">
        <svg fill="none" viewBox="0 0 24 24" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/></svg>
        <span id="fr-notice-msg"></span>
    </div>

    <!-- ── TABS: the kind of record — the filter that matters most ── -->
    <div class="nha-tabs no-print" id="fr-tabs" role="tablist" aria-label="Kind of fund record">
        <button type="button" class="nha-tab active" role="tab" aria-selected="true" data-tab="all">All <span class="nha-tab-cnt" id="fr-cnt-all"></span></button>
        <button type="button" class="nha-tab" role="tab" aria-selected="false" data-tab="saro">SARO <span class="nha-tab-cnt" id="fr-cnt-saro"></span></button>
        <button type="button" class="nha-tab" role="tab" aria-selected="false" data-tab="trust">Trust Fund <span class="nha-tab-cnt" id="fr-cnt-trust"></span></button>
        <button type="button" class="nha-tab" role="tab" aria-selected="false" data-tab="ndrrmc">NDRRMC <span class="nha-tab-cnt" id="fr-cnt-ndrrmc"></span></button>
    </div>

    <!-- ── FILTERS ────────────────────────────────────────── -->
    <div class="nha-filters no-print">
        <div class="nha-filter-row">
            <div class="nha-filter-group fr-fy-group">
                <label class="nha-filter-label">Fiscal Year</label>
                <div class="fr-range">
                    <select id="fr-fy-from" class="nha-filter-select"><option value="">From</option></select>
                    <span class="nha-text-muted">–</span>
                    <select id="fr-fy-to" class="nha-filter-select"><option value="">To</option></select>
                </div>
            </div>
            <!-- Agency: the Trust Fund tab only (a Trust Fund is found by the agency that downloaded it — agency_or_program_search) -->
            <div class="nha-filter-group nha-filter-group-search" id="fr-agency-group" style="display:none;">
                <label class="nha-filter-label" for="fr-agency">Agency</label>
                <div class="nha-filter-search-wrap">
                    <svg class="nha-filter-search-icon" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>
                    <input type="text" id="fr-agency" class="nha-filter-input" placeholder="Filter by agency…" autocomplete="off" list="fr-agency-list">
                    <button class="nha-filter-clear-btn" id="fr-agency-clear" hidden type="button">×</button>
                </div>
                <datalist id="fr-agency-list"></datalist>
            </div>
            <!-- Status: the SARO, Trust Fund and NDRRMC tabs — a record's place in its Draft / For Approval / Approved / Returned flow (approval_status; one saved before the flow counts as Approved) -->
            <div class="nha-filter-group nha-filter-group-sm" id="fr-status-group" style="display:none;">
                <label class="nha-filter-label" for="fr-status">Status</label>
                <select id="fr-status" class="nha-filter-select">
                    <option value="">All</option>
                    <option value="DRAFT">Draft</option>
                    <option value="FOR_APPROVAL">For Approval</option>
                    <option value="APPROVED">Approved</option>
                    <option value="RETURNED">Returned</option>
                </select>
            </div>
            <div class="nha-filter-group nha-filter-group-search">
                <label class="nha-filter-label" for="fr-search" id="fr-search-label">Reference No.</label>
                <div class="nha-filter-search-wrap">
                    <svg class="nha-filter-search-icon" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>
                    <input type="text" id="fr-search" class="nha-filter-input" placeholder="Filter by reference no.…">
                    <button class="nha-filter-clear-btn" id="fr-search-clear" hidden type="button">×</button>
                </div>
            </div>
            <div class="nha-filter-group nha-filter-group-sm">
                <label class="nha-filter-label">Per Page</label>
                <select id="fr-limit" class="nha-filter-select">
                    <option value="10">10 / page</option>
                    <option value="25">25 / page</option>
                    <option value="50">50 / page</option>
                    <option value="100">100 / page</option>
                </select>
            </div>
            <div class="nha-filter-group fr-unit-group">
                <label class="nha-filter-label">Amount Unit</label>
                <select id="fr-unit" class="nha-filter-select">
                    <option value="full">Centavos (Full Amount)</option>
                    <option value="thousand">Thousands (K)</option>
                    <option value="million">Millions (M)</option>
                    <option value="billion">Billions (B)</option>
                    <option value="trillion">Trillions (T)</option>
                </select>
            </div>
            <div class="nha-filter-group nha-filter-group-actions">
                <button id="fr-apply" type="button" class="nha-btn nha-btn-primary nha-btn-sm">Apply</button>
                <button id="fr-reset" type="button" class="nha-btn nha-btn-ghost nha-btn-sm">Reset</button>
            </div>
        </div>
    </div>

    <!-- ── SUMMARY CARDS (fr_renderCards) ─────────────────── -->
    <div class="nha-summary" id="fr-cards">
        <div class="nha-sc nha-sc-navy"><div class="nha-sc-top"><div><div class="nha-sc-label">Total Records</div><div class="nha-sc-val">—</div></div></div><p class="nha-kpi-sub">&nbsp;</p></div>
        <div class="nha-sc nha-sc-blue"><div class="nha-sc-top"><div><div class="nha-sc-label">Total SARO</div><div class="nha-sc-val">—</div></div></div><p class="nha-kpi-sub">&nbsp;</p></div>
        <div class="nha-sc nha-sc-green"><div class="nha-sc-top"><div><div class="nha-sc-label">Total NCA</div><div class="nha-sc-val">—</div></div></div><p class="nha-kpi-sub">&nbsp;</p></div>
        <div class="nha-sc nha-sc-amber"><div class="nha-sc-top"><div><div class="nha-sc-label">Total Trust Fund</div><div class="nha-sc-val">—</div></div></div><p class="nha-kpi-sub">&nbsp;</p></div>
        <div class="nha-sc nha-sc-purple"><div class="nha-sc-top"><div><div class="nha-sc-label">Total NDRRMC</div><div class="nha-sc-val">—</div></div></div><p class="nha-kpi-sub">&nbsp;</p></div>
    </div>

    <!-- ── TABLE: the columns follow the tab (fr_renderHead) ── -->
    <div class="nha-table-wrap">
        <div class="nha-tbl-scroll">
            <table class="nha-tbl fr-tbl" id="fr-tbl">
                <thead id="fr-thead"></thead>
                <tbody id="fr-tbody">
                    <tr><td colspan="11"><div class="nha-loader"><div class="nha-spinner-sm"></div> Loading…</div></td></tr>
                </tbody>
            </table>
        </div>
        <div class="nha-pag-wrap no-print">
            <span class="nha-pag-info">Showing <strong><span id="fr-from">0</span>–<span id="fr-to">0</span></strong> of <strong><span id="fr-total">0</span></strong> records<span id="fr-expand-hint"></span></span>
            <div id="fr-pagination" class="nha-pag-btns"></div>
        </div>
    </div>

    <!-- ══════════════ VIEW MODAL ══════════════ -->
    <div id="fr-view-ov" class="nha-overlay no-print">
        <div class="nha-modal u-modal-lg">
            <div class="nha-modal-hdr">
                <h3 class="nha-modal-title" id="fr-view-title">Fund Record</h3>
                <button type="button" class="nha-modal-close" id="fr-view-close" aria-label="Close">&times;</button>
            </div>
            <div class="nha-modal-body" id="fr-view-body"></div>
            <div class="nha-modal-foot">
                <button type="button" class="nha-btn nha-btn-ghost" id="fr-view-done">Close</button>
                <!-- the flow of a SARO / Trust Fund / NDRRMC record (fr_viewActions shows what the signed-in user may do with this one) -->
                <button type="button" class="nha-btn nha-btn-ghost" id="fr-view-submit" style="display:none;">Submit for Approval</button>
                <button type="button" class="nha-btn nha-btn-ghost" id="fr-view-return" style="display:none;">Return</button>
                <button type="button" class="nha-btn nha-btn-primary" id="fr-view-approve" style="display:none;">Approve</button>
                <button type="button" class="nha-btn nha-btn-primary" id="fr-view-edit">Edit</button>
            </div>
        </div>
    </div>

    <!-- ══════════════ APPROVE / RETURN A SARO / TRUST FUND / NDRRMC RECORD (a Return needs its reason) ══════════════ -->
    <div id="fr-dec-ov" class="nha-overlay no-print">
        <div class="nha-modal u-modal-md">
            <div class="nha-modal-hdr">
                <h3 class="nha-modal-title" id="fr-dec-title">Approve</h3>
                <button type="button" class="nha-modal-close" id="fr-dec-close" aria-label="Close">&times;</button>
            </div>
            <div class="nha-modal-body">
                <p class="fr-dec-text" id="fr-dec-msg"></p>
                <div class="nha-fg" id="fr-dec-remarks-group" style="display:none;margin-bottom:0;">
                    <label for="fr-dec-remarks">Reason for returning <span class="nha-req">*</span></label>
                    <textarea id="fr-dec-remarks" rows="4" maxlength="1000" style="width:100%;" placeholder="Tell the preparer what has to be corrected…"></textarea>
                    <div class="fr-dec-err" id="fr-dec-err" role="alert"></div>
                </div>
            </div>
            <div class="nha-modal-foot">
                <button type="button" class="nha-btn nha-btn-ghost" id="fr-dec-cancel">Cancel</button>
                <button type="button" class="nha-btn nha-btn-primary" id="fr-dec-ok">Approve</button>
            </div>
        </div>
    </div>

    <!-- ══════════════ WHAT ARE YOU ADDING? (the "+" on the All tab) ══════════════ -->
    <div id="fr-pick-ov" class="nha-overlay no-print">
        <div class="nha-modal u-modal-md">
            <div class="nha-modal-hdr">
                <h3 class="nha-modal-title">What are you adding?</h3>
                <button type="button" class="nha-modal-close" id="fr-pick-close" aria-label="Close">&times;</button>
            </div>
            <div class="nha-modal-body">
                <div class="fr-pick" id="fr-pick" role="group" aria-label="What are you adding?"></div>
            </div>
            <div class="nha-modal-foot">
                <button type="button" class="nha-btn nha-btn-ghost" id="fr-pick-cancel">Cancel</button>
            </div>
        </div>
    </div>

    <?php
    // The two entry forms, both modals in their own files (see the docblock above).
    // The SARO processing form is held to SARO, NCA and OR (an NDRRMC record is the Trust Fund form now) and is always told which one it opens ($sarLockType — the tab,
    // or the picker), so it shows no Tracking Type choice and a record's type can't be switched from it; $sarTypeFirst makes a SARO the form with no parent and an NCA the form
    // whose one link is the SARO it was released under; $sarOrForm makes an OR the form with no Bank Account No. whose link is the Trust Fund.
    // $sarExcludeSupplemental: a Supplemental fund is not offered as a Parent Fund (its own page lists those). $sarSupplementalFields = false keeps the plain fields.
    // $sarParentTypes: what a Parent Fund search could offer. There is no Nature of Fund on the form or in this register any more (12-08).
    // A Trust Fund is the other form: trust-fund-form.php. The two call window.sr_reload() / window.tfl_reload() after a save — both defined below.
    $sarAllowedTypes = ['SARO', 'NCA', 'OR'];
    $sarExcludeSupplemental = true;
    $sarSupplementalFields = false;
    $sarParentTypes = ['SARO'];
    $sarTypeFirst = true;
    $sarLockType = true;
    $sarOrForm = true;
    // A SARO, a Trust Fund and an NDRRMC record are the two-step form here: Part 1 General Information, Part 2 Fund Allocation and Assignment, Save as Draft / Submit for
    // Approval (their flow — FundTrackingAllocationService). The Status column, the Status filter and Submit / Approve / Return on this page are that flow's other half.
    // $sarSaroSteps is the SARO form's switch, $tfSteps the Trust Fund / NDRRMC form's.
    $sarSaroSteps = true;
    $tfSteps = true;
    include __DIR__ . '/form/trust-fund-form.php';
    include __DIR__ . '/form/saro-processing-form.php';
    ?>

    <!-- ══════════════ EXPORT MODAL ══════════════ -->
    <div id="fr-xm-ov" class="nha-overlay no-print">
        <div class="nha-modal u-modal-sm">
            <div class="nha-modal-hdr">
                <h3 class="nha-modal-title">Export Funding Registry</h3>
                <button type="button" class="nha-modal-close" id="fr-xm-close" aria-label="Close">&times;</button>
            </div>
            <div class="nha-modal-body">
                <p class="fr-hint" style="margin:0 0 14px;">All matching records are exported, not just the current page — one line each, a child (an NCA, an OR) with its parent's reference.</p>
                <div class="nha-fg">
                    <label>Fiscal Year</label>
                    <div class="fr-range">
                        <select id="fr-xm-fy-from"><option value="">From</option></select>
                        <span class="nha-text-muted">–</span>
                        <select id="fr-xm-fy-to"><option value="">To</option></select>
                    </div>
                </div>
                <div class="nha-fg">
                    <label for="fr-xm-type">Tracking Type</label>
                    <select id="fr-xm-type"></select>
                </div>
                <div class="nha-fg">
                    <label for="fr-xm-unit">Amount Unit</label>
                    <select id="fr-xm-unit">
                        <option value="full">Centavos (Full Amount)</option>
                        <option value="thousand">Thousands (K)</option>
                        <option value="million">Millions (M)</option>
                        <option value="billion">Billions (B)</option>
                        <option value="trillion">Trillions (T)</option>
                    </select>
                </div>
                <div class="nha-fg" style="margin-bottom:0;">
                    <label for="fr-xm-format">Export As</label>
                    <select id="fr-xm-format">
                        <option value="csv">Excel-compatible (.csv)</option>
                        <option value="pdf">PDF (opens the print dialog — Save as PDF)</option>
                    </select>
                </div>
            </div>
            <div class="nha-modal-foot">
                <button type="button" class="nha-btn nha-btn-ghost" id="fr-xm-cancel">Cancel</button>
                <button type="button" class="nha-btn nha-btn-primary" id="fr-xm-submit">Export</button>
            </div>
        </div>
    </div>

</div><!-- /#fr-root -->

<script>
/* ═══════════════════════════════════════════════════════════════
   FUNDING REGISTRY   prefix: fr_
   SARO · NCA · Trust Fund · NDRRMC | Fund Sourcing Division | API-driven
═══════════════════════════════════════════════════════════════ */

const FR_API = <?= json_encode($_fr_api) ?>;
const FR_CAN_MANAGE = <?= json_encode($_fr_canManage) ?>;   // FMD / superadmin: every write action; everybody else View Details only (the API refuses them too)
const FR_CAN_CREATE_JEV = <?= json_encode($_fr_canCreateJev) ?>;   // the Accounting Department (rc_code 35-074-0000000-031) or the admin — the NCA row's "Create JEV" action
const FR_U = {
    list:     FR_API + '/fund_tracking/list',
    read:     id => FR_API + '/fund_tracking/read/' + encodeURIComponent(id),
    del:      id => FR_API + '/fund_tracking/delete/' + encodeURIComponent(id),
    submit:   id => FR_API + '/fund_tracking/submit/' + encodeURIComponent(id),     // a SARO / Trust Fund / NDRRMC record: Draft / Returned -> For Approval
    approve:  id => FR_API + '/fund_tracking/approve/' + encodeURIComponent(id),    // For Approval -> Approved (FMD or the admin only)
    ret:      id => FR_API + '/fund_tracking/return/' + encodeURIComponent(id),     // For Approval -> Returned, body { remarks } (FMD or the admin only) — the "reject"
    summary:  FR_API + '/fund_tracking/fund_sourcing_determination',
    years:    FR_API + '/fiscal_year/all',
    types:    FR_API + '/fund-tracking-type/all',
    agencies: FR_API + '/agency/all',
};

// Never a Supplemental fund (is_supplemental): Supplemental Funds have their own page. Sent as exclude_supplemental=1 on every request.

/* ── Kinds of record ─────────────────────────────────────────────
   The master list spells the Trust Fund type "TRUST FUND" (older data "TRUST"); the API takes it either way ("TRUST_FUND" too). Every row is compared
   on ONE spelling — fr_normType() — or no row would ever be recognised as a Trust Fund. */
const FR_TRUST = 'TRUST_FUND';
function fr_normType(code) {
    const c = String(code || '').trim().toUpperCase().replace(/[\s_]+/g, '_');
    return c === 'TRUST' ? FR_TRUST : c;
}

const FR_TYPES = {
    SARO:      { label: 'SARO',       idName: 'SARO ID',       hint: 'Special Allotment Release Order' },
    NCA:       { label: 'NCA',        idName: 'NCA Number',    hint: 'Notice of Cash Allocation — released under a SARO' },
    [FR_TRUST]: { label: 'Trust Fund', idName: 'Reference ID',  hint: 'Funds downloaded to NHA under a MOA — the ORs received are recorded under it' },
    OR:        { label: 'OR',         idName: 'OR No.',        hint: 'Official Receipt — linked to a Trust Fund' },
    NDRRMC:    { label: 'NDRRMC',     idName: 'Reference ID',  hint: 'Funds received from the National Disaster Risk Reduction and Management Council — not a SARO' },
};
// "What are you adding?" (the All tab's "+") offers these — an NCA is added from its SARO's own "+", an OR from its Trust Fund's
const FR_PICK = ['SARO', FR_TRUST, 'NDRRMC'];
// the one tracking type that has a migration (the others are in the seed data)
const FR_MIGRATION = { NDRRMC: '88 - fund_tracking_type_add_ndrrmc.sql' };
// what a parent's children are: the NCAs released under a SARO, the ORs received under a Trust Fund
const FR_KID_TYPE = { SARO: 'NCA', [FR_TRUST]: 'OR' };

/* ── Tabs ─────────────────────────────────────────────────────────
   Each tab is one of the old pages: the tracking types it asks for (`types` — a tree tab asks for its children's type too, as `type` also decides
   which CHILDREN come back), whether it is a tree (roots_only: paging walks the parent rows) and which kind its roots are (rootType, SARO only: an NCA
   with no SARO is listed on the All tab instead), the kind its "+" adds (primary; null = ask), and its columns. */
const FR_ALL_COLS = ['ref', 'desc', 'year', 'date', 'amount', 'recv', 'unrel', 'charged', 'balance', 'actions'];
// the SARO, Trust Fund and NDRRMC tabs add the record's Status (Draft / For Approval / Approved / Returned) before Actions
const FR_SARO_COLS = [...FR_ALL_COLS.slice(0, -1), 'status', 'actions'];
// the kinds that have Part 2 and the approval flow (FundTrackingAllocationService), and the tabs that list them
const FR_FLOW_TYPES = ['SARO', FR_TRUST, 'NDRRMC'];
const FR_FLOW_TABS = ['saro', 'trust', 'ndrrmc'];
const FR_TABS = {
    all: {
        label: 'All', types: ['SARO', 'NCA', FR_TRUST, 'OR', 'NDRRMC'], tree: true, rootType: '', primary: null,
        cols: FR_ALL_COLS, idHead: 'Reference', descHead: 'Description / Agency', recvHead: 'Received (₱)',
        recvTitle: 'What a SARO has received as NCAs and what a Trust Fund has received as ORs — an NCA or an OR row shows its own amount',
        min: 1330, searchLabel: 'Reference No.', add: 'New record', kidsHint: 'its NCAs or ORs', empty: 'No fund records found.',
    },
    saro: {
        label: 'SARO', types: ['SARO', 'NCA'], tree: true, rootType: 'SARO', primary: 'SARO',
        cols: FR_SARO_COLS, idHead: 'SARO ID', descHead: 'Purpose / Particulars', dateHead: 'SARO Date', amountHead: 'SARO Amount (₱)', recvHead: 'NCA Received (₱)', recvTitle: '',
        min: 1430, searchLabel: 'SARO ID', add: 'New SARO', kidsHint: 'its NCAs', empty: 'No SARO records found.',
    },
    trust: {
        label: 'Trust Fund', types: [FR_TRUST, 'OR'], tree: true, rootType: '', primary: FR_TRUST,
        cols: ['ref', 'agency', 'year', 'date', 'amount', 'recv', 'remarks', 'status', 'actions'], idHead: 'Reference ID', descHead: '', recvHead: 'OR Received (₱)',
        recvTitle: 'What has been received under a Trust Fund as ORs — an OR row shows its own amount',
        min: 1220, searchLabel: 'Reference ID', add: 'New Trust Fund', kidsHint: 'its ORs', empty: 'No Trust Fund records found.',
    },
    // the NDRRMC form is the Trust Fund form (trust-fund-form.php), so the tab is the Trust Fund tab's columns without the ORs
    ndrrmc: {
        label: 'NDRRMC', types: ['NDRRMC'], tree: false, rootType: '', primary: 'NDRRMC',
        cols: ['ref', 'agency', 'year', 'date', 'amount', 'remarks', 'status', 'actions'], idHead: 'Reference ID', descHead: '', recvHead: '', recvTitle: '',
        min: 1120, searchLabel: 'Reference ID', add: 'New NDRRMC record', kidsHint: '', empty: 'No NDRRMC records found.',
    },
};

/* ── State ──────────────────────────────────────────────────── */
const fr = {
    tab: 'all',               // the open tab (a key of FR_TABS)
    fyFrom: '', fyTo: '', search: '', agency: '', status: '',   // agency: the Trust Fund tab only; status: the SARO / Trust Fund / NDRRMC tabs (approval_status)
    page: 1, limit: 10,
    total: 0,                 // top-level rows matching the filters
    rows: [],                 // this page's rows, each with its `children` (the NCAs / ORs under a parent)
    loaded: false, error: null,
    req: 0,                   // bumped per request so a stale response never overwrites a newer one
    cardsReq: 0,
    expanded: new Set(),      // ids of the rows currently expanded
    cards: null,              // last summary, kept so an Amount Unit / tab change needn't refetch
    unit: 'full',
    searchTimer: null,
    typeCodes: new Set(),     // the tracking types the database has (fr_normType spelling)
    typesRead: false,
};

const $fr = id => document.getElementById(id);
const fr_esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));

/* ── API helpers ────────────────────────────────────────────── */
async function fr_api(url, opts = {}) {
    const res = await fetch(url, {
        credentials: 'same-origin',
        ...opts,
        headers: { 'Content-Type': 'application/json', ...(opts.headers || {}) },
    });
    let json = null;
    try { json = await res.json(); } catch (_) { /* not JSON */ }
    if (!res.ok || !json || json.success === false) {
        throw new Error((json && (json.message || json.error)) || ('HTTP ' + res.status));
    }
    return json;
}

function fr_toast(msg, type = 'info') {
    const colors = { success: '#16a34a', error: '#dc2626', warning: '#d97706', info: '#2563eb' };
    let wrap = document.getElementById('nha-toast-wrap');
    if (!wrap) {
        wrap = document.createElement('div');
        wrap.id = 'nha-toast-wrap';
        wrap.style.cssText = 'position:fixed;top:20px;right:20px;z-index:99999;display:flex;flex-direction:column;gap:8px;pointer-events:none;';
        document.body.appendChild(wrap);
    }
    const color = colors[type] || colors.info;
    const t = document.createElement('div');
    t.style.cssText = `display:flex;align-items:flex-start;gap:10px;padding:12px 14px;background:#fff;border-left:4px solid ${color};border-radius:8px;box-shadow:0 4px 16px rgba(0,0,0,.14);font-size:13px;color:#1e293b;min-width:260px;max-width:340px;pointer-events:auto;`;
    t.innerHTML = `<div style="flex:1"><span>${fr_esc(msg)}</span></div><button type="button" style="border:none;background:none;cursor:pointer;color:var(--afims-text-disabled, #A9AAB8);font-size:18px;line-height:1;padding:0 2px;flex-shrink:0">&times;</button>`;
    t.querySelector('button').addEventListener('click', () => t.remove());
    wrap.appendChild(t);
    setTimeout(() => t.remove(), 4500);
}

function fr_showError(msg) { $fr('fr-error').style.display = 'flex'; $fr('fr-error-msg').textContent = msg; }
function fr_hideError() { $fr('fr-error').style.display = 'none'; }
function fr_setUpdated() {
    $fr('fr-updated').textContent = 'Updated: ' + new Date().toLocaleTimeString('en-PH', { hour: '2-digit', minute: '2-digit' });
}

/* ── Amount Unit — display-scale for every peso amount on the page (cards + table).
      A pure display preference: it never changes what is fetched, so switching it
      re-renders from the data already loaded. ───────────────── */
const FR_UNITS = {
    full:     { divisor: 1,             suffix: '',  label: 'Centavos (Full Amount)', scale: 0.85 },
    thousand: { divisor: 1000,          suffix: 'K', label: 'Thousands (K)',          scale: 0.9 },
    million:  { divisor: 1000000,       suffix: 'M', label: 'Millions (M)' },
    billion:  { divisor: 1000000000,    suffix: 'B', label: 'Billions (B)' },
    trillion: { divisor: 1000000000000, suffix: 'T', label: 'Trillions (T)' },
};

// A scaled value under 1 (e.g. ₱2,000,000 shown in Billions = 0.002) would round to "0.00" and look
// like an actually-zero amount — widen the fraction digits just enough to show two significant digits.
function fr_decimals(scaled) {
    const abs = Math.abs(scaled);
    if (abs === 0 || abs >= 1) return 2;
    return Math.min(8, Math.max(2, Math.ceil(-Math.log10(abs)) + 1));
}

function fr_peso(v, unitKey = fr.unit) {
    const unit = FR_UNITS[unitKey] || FR_UNITS.full;
    const scaled = (parseFloat(v) || 0) / unit.divisor;
    return '₱ ' + scaled.toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: fr_decimals(scaled) }) + unit.suffix;
}

function fr_pesoFull(v) {
    return '₱ ' + (parseFloat(v) || 0).toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
}

function fr_setUnit(key) {
    if (!FR_UNITS[key]) return;
    fr.unit = key;
    $fr('fr-root').style.setProperty('--fr-amt-scale', FR_UNITS[key].scale || 1);
    fr_renderCards(fr.cards);
    fr_renderTable();
}

function fr_fmtDate(s) {
    if (!s) return '—';
    const m = /^(\d{4})-(\d{2})-(\d{2})/.exec(String(s));
    const d = m ? new Date(+m[1], +m[2] - 1, +m[3]) : new Date(s);
    return isNaN(d) ? '—' : d.toLocaleDateString('en-PH', { month: 'short', day: '2-digit', year: 'numeric' });
}
const FR_CARET = '<span class="fr-caret__CLS__" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7"/></svg></span>';
const FR_VIEW_ICON = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>';
const FR_EDIT_ICON = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/></svg>';
const FR_DELETE_ICON = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg>';
const FR_CHECK_ICON = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>';
const FR_RETURN_ICON = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M3 10h10a5 5 0 010 10H9M3 10l4-4M3 10l4 4"/></svg>';
const FR_SEND_ICON = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 19V5m0 0l-6 6m6-6l6 6"/></svg>';
const FR_JEV_ICON = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M14 3H7a2 2 0 00-2 2v14a2 2 0 002 2h10a2 2 0 002-2V8l-5-5zM14 3v5h5M12 11v6M9 14h6"/></svg>';
const FR_MENU_ICON = '<svg fill="currentColor" viewBox="0 0 24 24"><circle cx="12" cy="5" r="2"/><circle cx="12" cy="12" r="2"/><circle cx="12" cy="19" r="2"/></svg>';

const FR_PLUS_ICON = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6"><path stroke-linecap="round" stroke-linejoin="round" d="M12 5v14M5 12h14"/></svg>';

/* ── Record accessors (fims.fund_tracking row shape) ─────────── */
const fr_typeCode = r => fr_normType(r.tracking_type?.fund_tracking_code);
const fr_label = t => (FR_TYPES[t] ? FR_TYPES[t].label : (t || '—'));
const fr_kids = r => (Array.isArray(r.children) ? r.children : []);
const fr_parentOf = r => (Array.isArray(r.parent) && r.parent.length ? r.parent[0] : null);
const fr_sum = list => list.reduce((s, c) => s + (parseFloat(c.amount) || 0), 0);
// a parent's own children: the NCAs under a SARO, the ORs under a Trust Fund (children are asked for by type, but /read returns every child)
const fr_kidsOf = r => { const k = FR_KID_TYPE[fr_typeCode(r)]; return k ? fr_kids(r).filter(c => fr_typeCode(c) === k) : []; };
// a child that belongs on this register — /read returns every child, a Supplemental one included
const fr_belongs = r => !r.is_supplemental;
const fr_agencyName = r => String(r.agency?.name || r.agency_name || '').trim();

function fr_findRecord(id) {
    for (const r of fr.rows) {
        if (Number(r.id) === id) return r;
        const kid = fr_kids(r).find(c => Number(c.id) === id);
        if (kid) return kid;
    }
    return null;
}

/* ── Cells ───────────────────────────────────────────────────── */
const fr_dash = '<span class="nha-text-muted">—</span>';

function fr_amountCell(v) {
    const val = parseFloat(v) || 0;
    return val ? `<span class="fr-amt" title="${fr_esc(fr_pesoFull(val))}">${fr_esc(fr_peso(val))}</span>` : '—';
}

// Description of a SARO / NCA record; a Trust Fund / OR has an agency (and remarks) instead — and so does an NDRRMC record, unless it still has the description it
// was given on the SARO form (an NDRRMC record is entered on the Trust Fund form now)
function fr_descCell(r) {
    const t = fr_typeCode(r);
    if (t === FR_TRUST || t === 'OR' || (t === 'NDRRMC' && !String(r.description ?? '').trim())) {
        const ag = fr_agencyName(r), rem = String(r.remarks ?? '').trim();
        if (!ag && !rem) return fr_dash;
        return (ag ? `<span class="fr-agency">${fr_esc(ag)}</span>` : fr_dash)
            + (rem ? `<span class="fr-remarks" title="${fr_esc(rem)}">${fr_esc(rem)}</span>` : '');
    }
    const d = String(r.description ?? '').trim();
    return d ? `<span class="fr-desc" title="${fr_esc(d)}">${fr_esc(d)}</span>` : fr_dash;
}
const fr_agencyCell = r => (fr_agencyName(r) ? `<span class="fr-agency">${fr_esc(fr_agencyName(r))}</span>` : fr_dash);
function fr_remarksCell(r) {
    const t = String(r.remarks ?? '').trim();
    return t ? `<span class="fr-remarks-col" title="${fr_esc(t)}">${fr_esc(t)}</span>` : fr_dash;
}
const fr_yearCell = r => (r.fiscal_year ? `<span style="font-size:11px;">FY ${fr_esc(r.fiscal_year)}</span>` : fr_dash);

// The Date column: the date, with a tag under it saying whose date it is on a SARO / NCA row ("SARO date", "NCA date" — the same colours as the type tags
// in the first column). A row with no date shows a dash and no tag; the other kinds show the date alone.
function fr_dateCell(r) {
    const t = fr_typeCode(r);
    // a Trust Fund / NDRRMC record shows its Date of Agreement when it has one (its own `date` is only the day the entry was created)
    const agreed = (t === FR_TRUST || t === 'NDRRMC') && r.agreement_date && fr_fmtDate(r.agreement_date) !== '—';
    const shown = agreed ? r.agreement_date : r.date;
    const has = shown && fr_fmtDate(shown) !== '—';
    const tagged = has && (t === 'SARO' || t === 'NCA' || agreed);
    return `<td class="nha-td-date" style="white-space:nowrap;">${fr_esc(fr_fmtDate(shown))}`
        + (tagged ? `<div style="margin-top:4px;"><span class="fr-tag ${t === 'NCA' ? 'fr-tag-child' : 'fr-tag-parent'}">${agreed ? 'Agreement date' : t + ' date'}</span></div>` : '')
        + '</td>';
}

// Amount: a SARO's, a Trust Fund's, an NDRRMC record's own amount. An NCA's / an OR's amount is a receipt: it is under Received (a dash here).
const fr_ownAmountCell = r => (['NCA', 'OR'].includes(fr_typeCode(r)) ? '—' : fr_amountCell(r.amount));

// The "+" beside a Trust Fund's OR Received amount: opens the OR form with this Trust Fund already picked (fr_addOr) — the way the "+" beside a SARO's NCA
// Received amount opens the NCA form. It stops the click from reaching the row, which would expand / collapse it. A Trust Fund is never "full": an OR is a
// receipt, and nothing caps the receipts at the trust fund's amount, so unlike an NCA's "+" this one is never switched off. FMD / the superadmin only.
// HIDDEN FOR NOW (user's request, 12-09): set FR_SHOW_ADD_OR to true to bring the "+" back — nothing else changes (fr_addOr and the OR form are untouched).
const FR_SHOW_ADD_OR = false;
function fr_addOrButton(r) {
    if (!FR_SHOW_ADD_OR || !FR_CAN_MANAGE) return '';
    const title = `Add an OR received under Trust Fund ${r.reference_id || '#' + r.id}`;
    return `<button type="button" class="fr-add-nca fr-add-or" title="${fr_esc(title)}" aria-label="${fr_esc(title)}"
        onclick="event.stopPropagation();fr_addOr(${Number(r.id)})">${FR_PLUS_ICON}</button>`;
}

// Received: a SARO's NCAs, a Trust Fund's ORs (the total of its children, with the "+" that adds one); an NCA's / an OR's own amount
function fr_recvCell(r, kids) {
    const t = fr_typeCode(r);
    if (t === 'SARO') return `<span class="fr-nca-cell">${kids.length ? fr_amountCell(fr_sum(kids)) : '—'}${fr_addNcaButton(r, kids)}</span>`;
    if (t === FR_TRUST) return `<span class="fr-nca-cell">${kids.length ? fr_amountCell(fr_sum(kids)) : '—'}${fr_addOrButton(r)}</span>`;
    if (t === 'NCA' || t === 'OR') return fr_amountCell(r.amount);
    return '—';
}

/* A SARO's / Trust Fund's / NDRRMC record's place in its flow (the API's `approval`, on every such row): a pill in the colour its status has in Settings. Any other kind has none. */
const fr_color = c => (/^#[0-9a-f]{6}$/i.test(String(c || '')) ? c : '#6B7280');
const fr_chip = a => (a ? `<span class="fr-st" style="background:${fr_color(a.color)}1A;color:${fr_color(a.color)};border:1px solid ${fr_color(a.color)}55;">${fr_esc(a.label || a.status)}</span>` : '');
const fr_apprOf = r => (r && FR_FLOW_TYPES.includes(fr_typeCode(r)) && r.approval ? r.approval : null);
const fr_statusCell = r => fr_chip(fr_apprOf(r)) || '—';

// One "Actions" button per row that opens a menu — the same control as budget-prop-page.php: View Details, Edit, then Delete under a divider. A SARO that has
// NCAs under it has no Delete at all (the API refuses it too: its NCAs would be left pointing at a hidden parent) — delete its NCAs first; an OR is not
// deleted from here (as on the Trust Funds page); a Trust Fund that still has ORs is refused by the API, which says why. The cell stops the click from
// reaching the row, which would expand / collapse it.
// A SARO / Trust Fund / NDRRMC record that is waiting for its approver (and is not yours to act on) is locked: it cannot be edited or deleted until it is returned or approved.
// Only FMD / the superadmin edit or delete anything (FR_CAN_MANAGE); everybody else gets View Details alone.
const fr_canDelete = r => {
    if (!FR_CAN_MANAGE) return false;
    const t = fr_typeCode(r), locked = !!(fr_apprOf(r) || {}).locked;
    return t === 'OR' ? false : t === 'SARO' ? fr_kidsOf(r).length === 0 && !locked : !locked;
};
function fr_toolsCell(r) {
    const id = Number(r.id), type = fr_typeCode(r);
    const a = fr_apprOf(r);   // the record's flow: Submit for Approval / Approve / Return appear when the signed-in user may do them
    const item = (cls, icon, label, fn) => `<button type="button" role="menuitem" class="nha-menu-item${cls}" onclick="fr_closeMenus();${fn}">${icon}${label}</button>`;
    const flow = a ? [
        a.can_submit ? item('', FR_SEND_ICON, 'Submit for Approval', `fr_submitFund(${id})`) : '',
        a.can_approve ? item('', FR_CHECK_ICON, 'Approve', `fr_decide(${id}, 'approve')`) : '',
        a.can_return ? item('', FR_RETURN_ICON, 'Return', `fr_decide(${id}, 'return')`) : '',
    ].join('') : '';
    // Create JEV: an NCA that has no Journal Entry Voucher yet, for the Accounting Department or the admin (FR_CAN_CREATE_JEV) — see fr_createJev
    const jev = type === 'NCA' && FR_CAN_CREATE_JEV && r.reference_id && !fr_hasJev(r)
        ? `<button type="button" role="menuitem" class="nha-menu-item" data-ref="${fr_esc(r.reference_id)}" onclick="fr_closeMenus();fr_createJev(this.dataset.ref)">${FR_JEV_ICON}Create JEV</button>` : '';
    return `
    <td class="no-print" style="text-align:center;" onclick="event.stopPropagation()">
        <div class="nha-tools-menu">
            <button type="button" class="nha-menu-trigger" aria-haspopup="menu" aria-expanded="false" onclick="fr_toggleMenu(this)">${FR_MENU_ICON}Actions</button>
            <div class="nha-tools-dropdown" role="menu">
                <button type="button" role="menuitem" class="nha-menu-item" onclick="fr_closeMenus();fr_view(${id})">${FR_VIEW_ICON}View Details</button>
                ${FR_CAN_MANAGE && (!a || a.can_edit) ? `<button type="button" role="menuitem" class="nha-menu-item" onclick="fr_closeMenus();fr_edit(${id}, '${type}')">${FR_EDIT_ICON}Edit</button>` : ''}
                ${jev}
                ${flow}
                ${fr_canDelete(r) ? `<div class="nha-menu-divider" role="separator"></div>
                <button type="button" role="menuitem" class="nha-menu-item danger" onclick="fr_closeMenus();fr_delete(${id})">${FR_DELETE_ICON}Delete</button>` : ''}
            </div>
        </div>
    </td>`;
}

// One table cell of column `col` for record r (kids = its own children, [] for a child row)
function fr_cell(col, r, kids) {
    const saro = fr_typeCode(r) === 'SARO';
    switch (col) {
        case 'desc':    return `<td>${fr_descCell(r)}</td>`;
        case 'agency':  return `<td>${fr_agencyCell(r)}</td>`;
        case 'remarks': return `<td>${fr_remarksCell(r)}</td>`;
        case 'year':    return `<td>${fr_yearCell(r)}</td>`;
        case 'date':    return fr_dateCell(r);
        case 'amount':  return `<td class="fr-num">${fr_ownAmountCell(r)}</td>`;
        case 'recv':    return `<td class="fr-num">${fr_recvCell(r, kids)}</td>`;
        case 'unrel':   return `<td class="fr-num">${saro ? fr_unreleasedCell(r, kids) : '—'}</td>`;
        case 'charged': return `<td class="fr-num">${saro ? fr_chargedCell(r) : '—'}</td>`;
        case 'balance': return `<td class="fr-num">${saro ? fr_balanceCell(r) : '—'}</td>`;
        case 'status':  return `<td>${fr_statusCell(r)}</td>`;
        case 'actions': return fr_toolsCell(r);
    }
    return '<td></td>';
}

/* ── Rows ────────────────────────────────────────────────────────
   A parent row (a SARO with its NCAs, a Trust Fund with its ORs) is the strong row and expands; a row with no children — an NDRRMC record, an NCA /
   OR with no parent — is a top-level row of its own with nothing to expand. A child is a recessed row under its parent, with a tree connector. */

// What a top-level row IS: a SARO / Trust Fund says how many NCAs / ORs sit beneath it; an NCA says whether it has a SARO, an OR whether it has a Trust Fund.
function fr_tags(r, kids) {
    const t = fr_typeCode(r);
    const tag = (cls, text, title) => `<span class="fr-tag ${cls}"${title ? ` title="${fr_esc(title)}"` : ''}>${fr_esc(text)}</span>`;
    if (t === 'NCA') {
        const p = fr_parentOf(r);
        return p
            ? tag('fr-tag-child', 'NCA') + tag('fr-tag-none', `${fr_label(fr_typeCode(p)).toUpperCase()} ${p.reference_id || '#' + p.id}`, 'The record this NCA belongs to')
            : tag('fr-tag-child', 'NCA · no SARO', 'This NCA has no parent SARO');
    }
    if (t === 'OR') {
        const p = fr_parentOf(r);
        return p
            ? tag('fr-tag-child', 'OR') + tag('fr-tag-none', `${fr_label(fr_typeCode(p)).toUpperCase()} ${p.reference_id || '#' + p.id}`, 'The record this OR belongs to')
            : tag('fr-tag-child', 'OR · no Trust Fund', 'This OR has no parent Trust Fund');
    }
    const kid = t === 'SARO' ? 'NCA' : t === FR_TRUST ? 'OR' : '';
    return tag('fr-tag-parent', fr_label(t).toUpperCase())
        + (kid ? (kids.length ? tag('fr-tag-count', `${kids.length} ${kid}`, `${kids.length} ${kid} under this ${fr_label(t)}`) : tag('fr-tag-none', `No ${kid} yet`)) : '');
}

function fr_rootRow(r, expanded, cols) {
    const kids = fr_kidsOf(r);
    const hasKids = kids.length > 0;
    const ref = `<td>
            <div class="fr-ref-line">${FR_CARET.replace('__CLS__', hasKids ? '' : ' none')}${fr_refLink(r)}</div>
            <div class="fr-tags">${fr_tags(r, kids)}</div>
        </td>`;
    return `
    <tr class="fr-parent${hasKids ? ' has-kids' : ''}${expanded ? ' expanded' : ''}"
        ${hasKids ? `aria-expanded="${expanded ? 'true' : 'false'}" onclick="fr_toggle(${Number(r.id)})"` : ''}>
        ${cols.map(c => (c === 'ref' ? ref : fr_cell(c, r, kids))).join('')}
    </tr>`;
}

// One child under its parent — same columns, but a recessed row with a tree connector back to the parent's chevron. Its own amount is under Received;
// Amount and a SARO's Unreleased / RFA Charged / Balance are parent-level figures, so they stay blank here.
function fr_childRow(c, isLast, cols) {
    const ref = `<td>
            <div class="fr-child-ref">
                <div class="fr-ref-line">${fr_refLink(c)}</div>
                <div class="fr-tags"><span class="fr-tag fr-tag-child">${fr_esc(fr_label(fr_typeCode(c)).toUpperCase())}</span></div>
            </div>
        </td>`;
    return `
    <tr class="fr-child${isLast ? ' last' : ''}">
        ${cols.map(col => (col === 'ref' ? ref : fr_cell(col, c, []))).join('')}
    </tr>`;
}

/* ── Header: the columns follow the tab ─────────────────────────
   The "+" in the first column's header is icon-only: the tab's kind of record (fr_add) — on the All tab it asks which. FMD / the superadmin only (FR_CAN_MANAGE). */
const FR_HEAD = {
    ref:     t => `<th style="min-width:210px;"><span class="fr-th-add">${fr_esc(t.idHead)}
                ${FR_CAN_MANAGE ? `<button type="button" id="fr-add" class="fr-th-plus no-print" onclick="fr_add()" title="${fr_esc(t.add)}" aria-label="${fr_esc(t.add)}">${FR_PLUS_ICON}</button>` : ''}</span></th>`,
    desc:    t => `<th style="min-width:240px;">${fr_esc(t.descHead)}</th>`,
    agency:  () => '<th style="min-width:170px;">Agency</th>',
    year:    () => '<th>Fiscal Year</th>',
    date:    t => `<th>${fr_esc(t.dateHead || 'Date')}</th>`,
    amount:  t => `<th style="text-align:right;">${fr_esc(t.amountHead || 'Amount (₱)')}</th>`,
    recv:    t => `<th style="text-align:right;"${t.recvTitle ? ` title="${fr_esc(t.recvTitle)}"` : ''}>${fr_esc(t.recvHead)}</th>`,
    unrel:   () => '<th style="text-align:right;" title="What is left of a SARO: its amount less the NCAs released under it">Unreleased (₱)</th>',
    charged: () => '<th style="text-align:right;" title="What the RFAs that have this SARO picked have taken off it — the total of its SARO transactions. The SARO\'s own Amount is never changed">RFA Charged (₱)</th>',
    balance: () => '<th style="text-align:right;" title="What is left of a SARO after the RFAs charged to it: its amount less RFA Charged">Balance (₱)</th>',
    remarks: () => '<th style="min-width:150px;">Remarks</th>',
    status:  () => '<th style="min-width:110px;" title="Draft → For Approval → Approved (or Returned). A record saved before approvals existed shows as Approved">Status</th>',
    actions: () => '<th class="no-print" style="text-align:center;">Actions</th>',
};

function fr_renderHead() {
    const tab = FR_TABS[fr.tab];
    $fr('fr-thead').innerHTML = '<tr>' + tab.cols.map(c => FR_HEAD[c](tab)).join('') + '</tr>';
    $fr('fr-tbl').style.minWidth = tab.min + 'px';
    $fr('fr-expand-hint').textContent = tab.tree ? ` — click a row with a chevron to expand ${tab.kidsHint}` : '';
}

function fr_renderTable() {
    const tab = FR_TABS[fr.tab], span = tab.cols.length, body = $fr('fr-tbody');

    if (fr.error) {
        body.innerHTML = `<tr><td colspan="${span}" class="fr-empty">Could not load records: ${fr_esc(fr.error)}</td></tr>`;
    } else if (!fr.loaded) {
        body.innerHTML = `<tr><td colspan="${span}"><div class="nha-loader"><div class="nha-spinner-sm"></div> Loading…</div></td></tr>`;
    } else if (!fr.rows.length) {
        body.innerHTML = `<tr><td colspan="${span}"><div class="nha-empty nha-empty-sm"><span class="nha-empty-title">${fr_esc(tab.empty)}</span></div></td></tr>`;
    } else {
        body.innerHTML = fr.rows.map(r => {
            const kids = fr_kidsOf(r);
            const expanded = kids.length > 0 && fr.expanded.has(Number(r.id));
            return fr_rootRow(r, expanded, tab.cols)
                + (expanded ? kids.map((c, i, all) => fr_childRow(c, i === all.length - 1, tab.cols)).join('') : '');
        }).join('');
    }
    fr_renderPager();
}

function fr_toggle(id) {
    // accordion: opening one parent closes whichever other one was open
    id = Number(id);
    const wasOpen = fr.expanded.has(id);
    fr.expanded.clear();
    if (!wasOpen) fr.expanded.add(id);
    fr_renderTable();
}

/* ── Actions dropdown — open / close ───────────────────────────────
   Positioned with fixed coordinates from the button (so the table's own scrolling never clips it); it opens upwards
   instead when there is no room below (the last rows of a page). Only one is open at a time. It closes on a click
   elsewhere, Escape, scrolling and resizing. */
function fr_toggleMenu(btn) {
    const drop = btn.closest('.nha-tools-menu').querySelector('.nha-tools-dropdown');
    const wasOpen = drop.classList.contains('open');
    fr_closeMenus();
    if (wasOpen) return;

    drop.classList.add('open');
    btn.setAttribute('aria-expanded', 'true');
    btn.closest('td').classList.add('fr-menu-open');   // lifts the sticky cell above the rows below (see the CSS)
    const rect = btn.getBoundingClientRect(), h = drop.offsetHeight;
    const fitsBelow = rect.bottom + 4 + h <= window.innerHeight - 8;
    drop.style.top = (fitsBelow ? rect.bottom + 4 : Math.max(8, rect.top - 4 - h)) + 'px';
    drop.style.right = (document.documentElement.clientWidth - rect.right) + 'px';
}

function fr_closeMenus() {
    document.querySelectorAll('#fr-root .nha-tools-dropdown.open').forEach(drop => {
        drop.classList.remove('open');
        const menu = drop.closest('.nha-tools-menu');
        menu.querySelector('.nha-menu-trigger').setAttribute('aria-expanded', 'false');
        menu.closest('td').classList.remove('fr-menu-open');
    });
}

// mousedown, not click: the Actions cell swallows clicks (see above), but not this
document.addEventListener('mousedown', e => { if (!e.target.closest('.nha-tools-menu')) fr_closeMenus(); });
document.addEventListener('scroll', fr_closeMenus, true);
window.addEventListener('resize', fr_closeMenus);
// A SARO's Unreleased amount: its amount less every NCA released under it. The stored amount is never rewritten (it stays the original
// allotment, and the Fund Sourcing dashboard already deducts the NCAs from the SARO total) — this is worked out from the SARO's own
// NCAs, so it follows an NCA being added, changed or deleted. Red when the NCAs add up to more than the SARO.
function fr_unreleasedCell(r, kids) {
    const bal = (parseFloat(r.amount) || 0) - fr_sum(kids);
    if (!bal && !kids.length) return '—';
    const over = bal < 0;
    return `<span class="fr-amt"${over ? ' style="color:var(--afims-danger, #DC3545);"' : ''} title="${fr_esc(fr_pesoFull(bal))}${over ? ' — the NCAs released exceed the SARO amount' : ''}">${fr_esc(fr_peso(bal))}</span>`;
}

// RFA Charged and Balance of a SARO — from its ledger (fims.saro_transaction), worked out by the API: `rfa_charged` is what the RFAs that have this SARO picked have taken off it, `saro_balance`
// the SARO's amount less that. The stored amount is never rewritten. A row the API sent no figures for (an NCA, or an API without the ledger) shows a dash. Balance is red when the RFAs
// charged add up to more than the SARO.
const fr_chargedCell = r => (r.rfa_charged === undefined || r.rfa_charged === null ? '—' : fr_amountCell(r.rfa_charged));
function fr_balanceCell(r) {
    if (r.saro_balance === undefined || r.saro_balance === null) return '—';
    const bal = parseFloat(r.saro_balance) || 0, over = bal < 0;
    return `<span class="fr-amt"${over ? ' style="color:var(--afims-danger, #DC3545);"' : ''} title="${fr_esc(fr_pesoFull(bal))}${over ? ' — the RFAs charged to it exceed the SARO amount' : ''}">${fr_esc(fr_peso(bal))}</span>`;
}

// An NCA "has a JEV" once a Journal Entry Voucher carries its number — picked in the "Reference No." field of the Add / Edit JEV form
// (journal-entry-voucher.php, saved as the text journal_entry_vouchers.reference_id, matched to this NCA's own number). /fund_tracking/list and
// /fund_tracking/read/{id} send that as `jev_count` (+ the `jevs` themselves) on every NCA row (a SARO's children included); an API that does not send it
// (not migrated / not deployed yet) counts as no JEV, so "Create JEV" is offered. Any JEV counts, whatever its status.
const fr_hasJev = r => (parseInt(r.jev_count, 10) || 0) > 0;

// "Create JEV" (the NCA row's Actions menu): leaves for the Journal Entry Voucher page, which opens its Add form with this NCA's number already in
// "Reference No." (journal-entry-voucher.php, `new_jev_nca`). A relative address, like the page's other JEV link. Only the Accounting Department and the admin are offered it.
function fr_createJev(ref) {
    if (!FR_CAN_CREATE_JEV || !ref) return;
    window.location.href = 'JournalEntryVoucher?new_jev_nca=' + encodeURIComponent(ref);
}

// The "+" beside a SARO's NCA Received amount: opens the NCA form with this SARO already picked (fr_addNca). It is switched off when the SARO has nothing
// left to release (its amount less its NCAs is zero or less) — the form could not save an NCA against it anyway. It stops the click from reaching
// the row, which would expand / collapse it. FMD / the superadmin only (FR_CAN_MANAGE). (A SARO does not need a JEV any more: the JEV is made for the NCA,
// after it is filed — "Create JEV" on the NCA's row.)
function fr_addNcaButton(r, kids) {
    if (!FR_CAN_MANAGE) return '';
    const ref = r.reference_id || '#' + r.id;
    const off = (parseFloat(r.amount) || 0) - fr_sum(kids) <= 0;
    const title = off ? `SARO ${ref} has nothing left to release` : `Add an NCA released under SARO ${ref}`;
    return `<button type="button" class="fr-add-nca" title="${fr_esc(title)}" aria-label="${fr_esc(title)}"${off ? ' disabled' : ''}
        onclick="event.stopPropagation();fr_addNca(${Number(r.id)})"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6"><path stroke-linecap="round" stroke-linejoin="round" d="M12 5v14M5 12h14"/></svg></button>`;
}

const fr_refLink = r =>
    `<a href="#" class="nha-tbl-link nha-mono fr-ref" onclick="event.preventDefault();event.stopPropagation();fr_view(${Number(r.id)})">${fr_esc(r.reference_id || '—')}</a>`;

/* ── Summary cards and the counts on the tabs ───────────────────
   From /fund_tracking/fund_sourcing_determination — an aggregate by tracking type, not the paginated table data, so the totals cover EVERY matching
   record, not just the page on screen — except Supplemental ones (exclude_supplemental) and, with approved_only, a SARO / Trust Fund / NDRRMC record that
   is not Approved yet (Draft / For Approval / Returned; its NCAs / ORs go with it) — the table still lists those, the totals do not. It follows the Fiscal
   Year range; the search narrows the table only. Total Records follows the open tab (every kind on All); a kind's own tab shows only its card, All shows all three. An API
   that does not send a block (not deployed yet) counts as none. */
function fr_cardData(d) {
    const g = d.government_funds || {}, s = d.special_funds || {}, n = d.ndrrmc_funds || {}, o = d.or_funds || null;
    return {
        saro:   { amount: g.saro_allocation || 0, count: g.saro_record_count || 0 },
        nca:    { amount: g.nca_received || 0, count: g.nca_record_count || 0 },
        trust:  { amount: s.trust_funds || 0, count: s.trust_funds_record_count || 0, orAmount: o ? (o.or_amount || 0) : null },
        ndrrmc: { amount: n.ndrrmc_amount || 0, count: n.ndrrmc_record_count || 0 },
    };
}
// the records each tab counts (the SARO tab counts its SAROs and the Trust Fund tab its Trust Funds — the NCAs and ORs are their children; All counts every entry)
const fr_tabCount = (c, tab) => (c ? (tab === 'all' ? c.saro.count + c.nca.count + c.trust.count + c.ndrrmc.count : c[tab].count) : null);

// Total Records follows the open tab; of the three kind cards, All shows every one and a kind's own tab shows only its card (the others are about
// records that are not in the table below).
function fr_renderCards(c) {
    const tab = FR_TABS[fr.tab];
    const card = (cls, label, valueHtml, sub) =>
        `<div class="nha-sc ${cls}"><div class="nha-sc-top"><div><div class="nha-sc-label">${label}</div>${valueHtml}</div></div><p class="nha-kpi-sub">${sub}</p></div>`;
    const shows = kind => fr.tab === 'all' || fr.tab === kind;
    if (!c) {
        const dash = '<div class="nha-sc-val">—</div>';
        $fr('fr-cards').innerHTML =
            card('nha-sc-navy', 'Total Records', dash, '&nbsp;') + (shows('saro') ? card('nha-sc-blue', 'Total SARO', dash, '&nbsp;') : '') +
            (shows('trust') ? card('nha-sc-amber', 'Total Trust Fund', dash, '&nbsp;') : '') + (shows('ndrrmc') ? card('nha-sc-purple', 'Total NDRRMC', dash, '&nbsp;') : '');
        return;
    }
    const cnt = n => `<div class="nha-sc-val">${Number(n || 0).toLocaleString()}</div>`;
    const amt = v => `<div class="nha-sc-val fr-amt-val" title="${fr_esc(fr_pesoFull(v))}">${fr_esc(fr_peso(v))}</div>`;
    const n = k => Number(c[k].count).toLocaleString();
    const total = fr_tabCount(c, fr.tab);
    $fr('fr-cards').innerHTML =
        card('nha-sc-navy', 'Total Records', cnt(total), fr.tab === 'all' ? 'Approved SARO + NCA + Trust Fund + NDRRMC entries' : `Approved ${fr_esc(tab.label)} entries`) +
        // a SARO and its NCAs are one thing: the card says how much of the SARO total has been released as NCAs
        (shows('saro') ? card('nha-sc-blue', 'Total SARO', amt(c.saro.amount), `${n('saro')} approved SAROs · ${fr_esc(fr_peso(c.nca.amount))} received as ${n('nca')} NCAs`) : '') +
        (shows('trust') ? card('nha-sc-amber', 'Total Trust Fund', amt(c.trust.amount),
            `${n('trust')} approved Trust Funds` + (c.trust.orAmount === null ? '' : ` · ${fr_esc(fr_peso(c.trust.orAmount))} received as ORs`)) : '') +
        (shows('ndrrmc') ? card('nha-sc-purple', 'Total NDRRMC', amt(c.ndrrmc.amount), `${n('ndrrmc')} approved NDRRMC entries`) : '');
}

function fr_renderTabCounts() {
    Object.keys(FR_TABS).forEach(k => {
        const n = fr_tabCount(fr.cards, k);
        $fr('fr-cnt-' + k).textContent = n === null ? '' : Number(n).toLocaleString();
    });
}

async function fr_loadCards() {
    const token = ++fr.cardsReq;
    try {
        const p = new URLSearchParams();
        if (fr.fyFrom) p.set('fiscal_year_from', fr.fyFrom);
        if (fr.fyTo) p.set('fiscal_year_to', fr.fyTo);
        p.set('exclude_supplemental', '1');
        p.set('approved_only', '1');                      // a SARO / Trust Fund / NDRRMC record that is not Approved yet is not in the totals
        const json = await fr_api(FR_U.summary + '?' + p);
        if (token !== fr.cardsReq) return;                // superseded by a newer request
        fr.cards = fr_cardData(json.data || {});
        fr_renderCards(fr.cards);
        fr_renderTabCounts();
        fr_setUpdated();
    } catch (e) {
        if (token !== fr.cardsReq) return;
        console.warn('[fr_loadCards]', e);
    }
}

/* ── Filter dropdowns ───────────────────────────────────────── */
async function fr_loadYears() {
    try {
        const json = await fr_api(FR_U.years);
        const years = [...new Set((json.data || []).map(r => Number(r.fiscal_yr)).filter(Boolean))].sort((a, b) => a - b);
        const opts = years.map(y => `<option value="${y}">${y}</option>`).join('');
        $fr('fr-fy-from').insertAdjacentHTML('beforeend', opts);
        $fr('fr-fy-to').insertAdjacentHTML('beforeend', opts);
    } catch (e) { console.warn('[fr_loadYears]', e); }
}

// the agency names the Trust Fund tab's Agency box suggests (a native <datalist>)
async function fr_loadAgencies() {
    try {
        const json = await fr_api(FR_U.agencies);
        const names = [...new Set((json.data || [])
            .filter(a => a.is_active !== false && String(a.name || '').trim() !== '')
            .map(a => String(a.name).trim()))].sort((a, b) => a.localeCompare(b));
        $fr('fr-agency-list').innerHTML = names.map(n => `<option value="${fr_esc(n)}"></option>`).join('');
    } catch (e) { console.warn('[fr_loadAgencies]', e); }
}

/* ── The tracking types ──────────────────────────────────────────
   GET /fund-tracking-type/all — a tab asks the API for its tracking types by code; one that is not a row of fims.fund_tracking_type (the NDRRMC type before
   "03 - alter_table/88") resolves to nothing, so the list is empty and the form has nothing to save under. Say so instead of showing an unexplained empty
   tab, and keep it out of the "What are you adding?" picker. */
async function fr_checkTypes() {
    try {
        const json = await fr_api(FR_U.types);
        fr.typeCodes = new Set((json.data || []).filter(t => !t.deleted_at).map(t => fr_normType(t.fund_tracking_code)));
        fr.typesRead = true;
        fr_renderNotice();
    } catch (e) { console.warn('[fr_checkTypes]', e); }
}

function fr_renderNotice() {
    const box = $fr('fr-notice');
    const miss = fr.typesRead ? FR_TABS[fr.tab].types.filter(t => !fr.typeCodes.has(t)) : [];
    if (!miss.length) { box.style.display = 'none'; return; }
    const names = miss.map(t => FR_TYPES[t].label).join(' / ');
    const migs = miss.map(t => FR_MIGRATION[t]).filter(Boolean);
    $fr('fr-notice-msg').innerHTML = `The ${fr_esc(names)} tracking type${miss.length > 1 ? 's are' : ' is'} not set up in the database yet, so no such record can be saved. `
        + (migs.length ? `Run the migration <b>${fr_esc(migs.join(', '))}</b>, then refresh this page.` : 'Ask an administrator to add it.');
    box.style.display = 'flex';
}

/* ── Load ────────────────────────────────────────────────────────
   GET /fund_tracking/list?type=…  — a tree tab (All, SARO, Trust Fund) adds roots_only=1: only the top-level records come back, each with a `children`
   array of the NCAs / ORs whose parent it is, and page/limit count those top-level rows, so paging walks the parents — a parent's children are never split
   across pages. The SARO tab keeps its roots to SAROs (root_type=SARO; the NCAs still come back as children); the Trust Fund tab does NOT, so an OR with
   no Trust Fund is a top-level row of its own instead of vanishing. A flat tab (NCA, NDRRMC) is the plain list.
   Fiscal Year and the search narrow the top-level rows only; a parent that matches always shows all of its children. The search is the reference
   (reference_id); the Trust Fund tab's Agency is agency_or_program_search — free text against the agency name. */
// the filters every list request shares — from the Filters bar, or (for the Export modal) from the filters picked there (f)
function fr_filterParams(p, f) {
    p.set('exclude_supplemental', '1');      // never a Supplemental record — as a row, a child or a total
    if (f.fyFrom) p.set('fiscal_year_from', f.fyFrom);
    if (f.fyTo) p.set('fiscal_year_to', f.fyTo);
    return p;
}

function fr_listParams(f = fr) {
    const tab = FR_TABS[f.tab];
    const p = new URLSearchParams();
    tab.types.forEach(t => p.append('type', t));
    if (tab.tree) {
        p.set('roots_only', '1');
        if (tab.rootType) p.set('root_type', tab.rootType);
    }
    if (f.search) p.set('search', f.search);
    if (f.agency && f.tab === 'trust') p.set('agency_or_program_search', f.agency);
    if (f.status && FR_FLOW_TABS.includes(f.tab)) p.set('approval_status', f.status);   // the flow of a SARO / Trust Fund / NDRRMC record (those tabs' Status filter)
    return fr_filterParams(p, f);
}

async function fr_loadTable() {
    const token = ++fr.req;
    try {
        const p = fr_listParams();
        p.set('page', fr.page);
        p.set('limit', fr.limit);
        const json = await fr_api(FR_U.list + '?' + p);
        if (token !== fr.req) return;                    // superseded by a newer request (or another tab)
        fr.rows = json.data || [];
        fr.total = json.pagination?.total ?? fr.rows.length;
        fr.loaded = true;
        fr.error = null;
        fr_hideError();
        fr_setUpdated();
    } catch (e) {
        if (token !== fr.req) return;
        fr.error = e.message;
        fr_showError(e.message);
    }
    fr_renderTable();
}

function fr_reloadTable() { fr.page = 1; return fr_loadTable(); }

function fr_reload() { return Promise.all([fr_loadCards(), fr_loadTable()]); }

/* ── Tabs ────────────────────────────────────────────────────────
   A tab is a filter: the Fiscal Year range, the search, Per Page and the Amount Unit stay as they are. What goes is what only makes sense on the tab left —
   the open parent row, the page number, and the Agency (the Trust Fund tab's alone). */
function fr_setTab(tab, load = true) {
    if (!FR_TABS[tab]) return;
    const changed = tab !== fr.tab;
    fr.tab = tab;
    const t = FR_TABS[tab];

    document.querySelectorAll('#fr-tabs .nha-tab').forEach(b => {
        const on = b.dataset.tab === tab;
        b.classList.toggle('active', on);
        b.setAttribute('aria-selected', on ? 'true' : 'false');
    });
    const flowTab = FR_FLOW_TABS.includes(tab);
    $fr('fr-status-group').style.display = flowTab ? '' : 'none';
    if (!flowTab && fr.status) { fr.status = ''; $fr('fr-status').value = ''; }   // the Status filter stays across the tabs that have it and goes with the All tab
    $fr('fr-agency-group').style.display = tab === 'trust' ? '' : 'none';
    if (tab !== 'trust' && fr.agency) { fr.agency = ''; $fr('fr-agency').value = ''; $fr('fr-agency-clear').hidden = true; }
    $fr('fr-search-label').textContent = t.searchLabel;
    $fr('fr-search').placeholder = 'Filter by ' + t.searchLabel + '…';
    fr_renderHead();
    fr_renderNotice();
    fr_renderCards(fr.cards);

    if (changed && load) {
        fr.expanded.clear();
        fr.page = 1;
        fr.rows = [];
        fr.loaded = false;
        fr.error = null;
        fr_hideError();
        fr_renderTable();                                // the loader, in this tab's columns, until its rows arrive
        fr_loadTable();
    }
}

/* ── Apply / reset filters ──────────────────────────────────── */
function fr_apply() {
    // Auto-swap From/To if entered backwards
    let from = $fr('fr-fy-from').value, to = $fr('fr-fy-to').value;
    if (from && to && parseInt(from) > parseInt(to)) {
        [from, to] = [to, from];
        $fr('fr-fy-from').value = from;
        $fr('fr-fy-to').value = to;
    }
    fr.fyFrom = from;
    fr.fyTo = to;
    fr.search = $fr('fr-search').value.trim();
    fr.agency = fr.tab === 'trust' ? $fr('fr-agency').value.trim() : '';
    fr.status = FR_FLOW_TABS.includes(fr.tab) ? $fr('fr-status').value : '';
    fr.limit = parseInt($fr('fr-limit').value) || 10;
    fr.expanded.clear();
    fr_reloadTable();
    fr_loadCards();
}

// Reset empties the filters; the tab stays (it is where you are, not a field)
function fr_resetFilters() {
    ['fr-fy-from', 'fr-fy-to', 'fr-search', 'fr-agency', 'fr-status'].forEach(id => { $fr(id).value = ''; });
    $fr('fr-search-clear').hidden = true;
    $fr('fr-agency-clear').hidden = true;
    $fr('fr-limit').value = '10';
    fr_apply();
}

/* ── Pagination ─────────────────────────────────────────────── */
function fr_renderPager() {
    const total = fr.loaded && !fr.error ? fr.total : 0;
    const from = total ? (fr.page - 1) * fr.limit + 1 : 0;
    const to = total ? Math.min(from + fr.rows.length - 1, total) : 0;
    $fr('fr-from').textContent = from;
    $fr('fr-to').textContent = to;
    $fr('fr-total').textContent = total.toLocaleString();

    const box = $fr('fr-pagination');
    const last = Math.max(1, Math.ceil(total / fr.limit));
    if (last <= 1) { box.innerHTML = ''; return; }

    const cur = fr.page;
    const nums = [...new Set([1, last, cur - 1, cur, cur + 1])].filter(p => p >= 1 && p <= last).sort((a, b) => a - b);
    let html = `<button type="button" class="nha-pag-btn${cur <= 1 ? ' disabled' : ''}" onclick="fr_goTo(${cur - 1})">‹</button>`;
    nums.forEach((p, i) => {
        if (i > 0 && p - nums[i - 1] > 1) html += '<span class="nha-pag-ellipsis">…</span>';
        html += `<button type="button" class="nha-pag-btn${p === cur ? ' active' : ''}" onclick="fr_goTo(${p})">${p}</button>`;
    });
    html += `<button type="button" class="nha-pag-btn${cur >= last ? ' disabled' : ''}" onclick="fr_goTo(${cur + 1})">›</button>`;
    box.innerHTML = html;
}

function fr_goTo(page) {
    const last = Math.max(1, Math.ceil(fr.total / fr.limit));
    if (page < 1 || page > last || page === fr.page) return;
    fr.page = page;
    fr_loadTable();
}
function fr_openOverlay(id) { $fr(id).classList.add('open'); }
function fr_closeOverlay(id) { $fr(id).classList.remove('open'); }

const FR_DOC_ICON = '<svg fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>';

const fr_vrow = (label, valueHtml) => `<div class="frv-row"><div class="frv-k">${label}</div><div class="frv-v">${valueHtml}</div></div>`;
const fr_vsec = (title, innerHtml) => `<div class="frv-sec"><h4 class="frv-sec-hd">${title}</h4>${innerHtml}</div>`;
// a signed amount for the View modal: green +₱… for an increase, red −₱… for a decrease, plain ₱0.00 for nothing
const fr_signedPeso = v => {
    const n = parseFloat(v) || 0;
    return n < 0 ? `<span style="color:var(--afims-danger, #DC3545);">−${fr_esc(fr_pesoFull(-n))}</span>`
        : n > 0 ? `<span style="color:var(--afims-success, #11A752);">+${fr_esc(fr_pesoFull(n))}</span>` : fr_esc(fr_pesoFull(0));
};
const fr_vstat = (label, v) => `<div class="frv-stat"><div class="frv-stat-l">${label}</div><div class="frv-stat-v">${fr_esc(fr_pesoFull(v))}</div></div>`;

/* ── View modal ─────────────────────────────────────────────────
   One modal for every kind, built from GET /fund_tracking/read/{id}: the sections a kind has, in the order of its own page's View Details — a SARO its NCA
   releases, Journal Entry Vouchers and RFA transactions; a Trust Fund its OR records. A SARO, a Trust Fund and an NDRRMC record also show their Part 2 (the projects
   they are assigned to) and their approval. */
let fr_viewId = null, fr_viewType = '', fr_viewRef = '';

// The buttons of the View modal follow the record: the flow of a SARO / Trust Fund / NDRRMC record shows what the signed-in user may do (Submit for Approval / Return / Approve, and Edit unless it is locked)
function fr_viewActions(a) {
    const show = (id, v) => { $fr(id).style.display = v ? '' : 'none'; };
    show('fr-view-edit', FR_CAN_MANAGE && (!a || a.can_edit));
    show('fr-view-submit', !!(a && a.can_submit));
    show('fr-view-return', !!(a && a.can_return));
    show('fr-view-approve', !!(a && a.can_approve));
}

async function fr_view(id) {
    window.PagePreloader?.show();
    try {
        const d = (await fr_api(FR_U.read(id))).data;
        fr_viewId = Number(d.id);
        const type = fr_typeCode(d);
        fr_viewType = type;
        fr_viewRef = d.reference_id || '#' + d.id;
        const meta = FR_TYPES[type] || { label: type || 'Record', idName: 'Reference No.' };
        const parent = fr_parentOf(d);
        const kids = fr_kidsOf(d).filter(fr_belongs);   // /read returns every child, Supplemental ones included
        const kidType = FR_KID_TYPE[type];
        const flow = FR_FLOW_TYPES.includes(type);   // has Part 2 and the approval flow
        const has = v => v !== null && v !== undefined && String(v).trim() !== '';

        // title: "<SARO ID | NCA ID | Reference No. | OR No. | NDRRMC ID> <ref>" and the kind of record as a badge
        $fr('fr-view-title').innerHTML = `${fr_esc(meta.idName)} <span class="frv-ref">${fr_esc(d.reference_id || '#' + d.id)}</span>`
            + (type ? `<span class="frv-badge nha-bdg nha-bdg-navy">${fr_esc(meta.label.toUpperCase())}</span>` : '')
            + (flow && d.approval ? ' ' + fr_chip(d.approval) : '');
        const alloc = flow && Array.isArray(d.allocations) ? d.allocations : [];   // Part 2: the projects it is assigned to

        // a parent with children: what it has received, and (a SARO) what it has left once they are deducted
        const received = type === FR_TRUST || type === 'NDRRMC';   // a fund received other than a SARO — its Part 1 is the funding agreement
        // what approved Fund Adjustments & Realignments changed: the amount above stays what was approved at first; the authority is that plus the approved increases / reductions
        const authorityChanged = flow && Number(d.authority_adjustment) !== 0 && d.funding_authority !== undefined;
        const adjs = flow && Array.isArray(d.fund_adjustments) ? d.fund_adjustments : [];   // the approved requests
        let html = `<div class="frv-stats">${fr_vstat(type === 'SARO' ? 'SARO Amount' : type === 'NCA' ? 'NCA Amount' : received ? 'Approved Funding Amount' : 'Amount', d.amount)}${authorityChanged ? fr_vstat('Funding Authority (revised)', d.funding_authority) : ''}${kids.length ? fr_vstat(type === 'SARO' ? 'NCA Received' : 'OR Received', fr_sum(kids)) : ''}`
            + `${type === 'SARO' && kids.length ? fr_vstat('Unreleased', (parseFloat(d.amount) || 0) - fr_sum(kids)) : ''}`
            + `${alloc.length ? fr_vstat('Allocated to Projects', d.allocated_total) : ''}`
            // what the RFAs attached to this SARO have taken off it, and what is left (the API works both out of the SARO's ledger; the Amount above is the original)
            + `${type === 'SARO' && d.saro_balance !== undefined ? fr_vstat('RFA Charged', d.rfa_charged) + fr_vstat('Balance', d.saro_balance) : ''}</div>`;

        const classification = [
            fr_vrow('Tracking Type', d.tracking_type ? `${fr_esc(d.tracking_type.fund_tracking_code)} <span class="frv-muted">— ${fr_esc(d.tracking_type.fund_tracking_name || '')}</span>` : fr_dash),
        ];
        // a SARO's Fund Source is always NG Support — display only (there is no fund-source column)
        if (type === 'SARO') classification.push(fr_vrow('Fund Source', 'NG Support'));
        // a Trust Fund / NDRRMC record has the Fund Source it was entered with (none for one saved before the funding agreement fields)
        else if (received) classification.push(fr_vrow('Fund Source', d.fund_source_label ? fr_esc(d.fund_source_label) : fr_dash));
        // "Other External Funds" is named: the external fund the money came from
        if (received && String(d.external_fund_name || '').trim() !== '') classification.push(fr_vrow('External Fund', fr_esc(d.external_fund_name)));
        classification.push(fr_vrow('Fiscal Year', d.fiscal_year ? 'FY ' + fr_esc(d.fiscal_year) : fr_dash));
        // the project a SARO / Trust Fund / NDRRMC record was linked to (the register itself does not list it); the form saves its code and its sub-program's code
        // (one that has Part 2 lists all its projects in its own section below instead)
        if (has(d.project_code) && !alloc.length) classification.push(fr_vrow('Project Code', `<span class="nha-mono">${fr_esc(d.project_code)}</span>`));
        if (has(d.sub_program) && !alloc.length) classification.push(fr_vrow('Sub-Program Code', `<span class="nha-mono">${fr_esc(d.sub_program)}</span>`));
        if (parent) {
            classification.push(fr_vrow(type === 'NCA' ? 'SARO Reference ID' : type === 'OR' ? 'Trust Fund' : 'Parent Fund',
                `<a href="#" class="nha-tbl-link nha-mono" onclick="event.preventDefault();fr_view(${Number(parent.id)})">${fr_esc(parent.reference_id || '#' + parent.id)}</a> `
                + `<span class="frv-muted">${fr_esc(parent.tracking_type?.fund_tracking_code || '')}</span>`));
        } else if (type === 'OR') {
            classification.push(fr_vrow('Trust Fund', '<span class="frv-muted">None — this OR has no parent Trust Fund</span>'));
        }
        html += fr_vsec('Classification', `<div class="frv-info">${classification.join('')}</div>`);

        const agency = fr_agencyName(d);
        const info = [fr_vrow(type === 'SARO' ? 'SARO Date' : type === 'NCA' ? 'NCA Date' : received ? 'Date Recorded' : 'Date', has(d.date) ? fr_esc(fr_fmtDate(d.date)) : fr_dash)];
        if (received) info.unshift(fr_vrow('Funding Agency', agency ? fr_esc(agency) : fr_dash));
        else if (type === 'OR') info.unshift(fr_vrow('Agency / LGU', agency ? fr_esc(agency) : fr_dash));
        else if (agency) info.push(fr_vrow('Agency', fr_esc(agency)));
        if (has(d.description)) info.unshift(fr_vrow(type === FR_TRUST ? 'Name / Title' : type === 'SARO' ? 'Purpose / Particulars' : 'Description', `<span style="white-space:pre-line;">${fr_esc(d.description)}</span>`));
        if (has(d.purpose)) info.push(fr_vrow('Purpose', fr_esc(d.purpose)));
        if (has(d.bank_account_no)) info.push(fr_vrow(type === 'NCA' ? 'Designated Bank' : 'Bank Account No.', fr_esc(d.bank_account_no)));
        if (has(d.remarks)) info.push(fr_vrow('Remarks', fr_esc(d.remarks)));
        html += fr_vsec('Fund Information', `<div class="frv-info">${info.join('')}</div>`);

        // a Trust Fund / NDRRMC record's funding agreement (Part 1 of its form); one saved before those fields shows dashes
        if (received) {
            const agreement = [
                fr_vrow('Type of Funding Authority', d.funding_authority_type_label ? fr_esc(d.funding_authority_type_label) : fr_dash),
                fr_vrow('Document Reference No.', has(d.document_reference_no) ? `<span class="nha-mono">${fr_esc(d.document_reference_no)}</span>` : fr_dash),
                fr_vrow('Date of Agreement', has(d.agreement_date) ? fr_esc(fr_fmtDate(d.agreement_date)) : fr_dash),
                fr_vrow('Subject to Liquidation', d.subject_to_liquidation ? 'Yes' : 'No'),
            ];
            if (d.subject_to_liquidation) agreement.push(fr_vrow('Liquidation Deadline', has(d.liquidation_deadline) ? fr_esc(fr_fmtDate(d.liquidation_deadline)) : fr_dash));
            html += fr_vsec('Funding Agreement', `<div class="frv-info">${agreement.join('')}</div>`);
        }

        // Part 2 — Fund Allocation and Assignment (a SARO, a Trust Fund, an NDRRMC record): each project it is assigned to, the project's Approved Budget on the COB (as it was when the
        // allocation was saved) and what the fund gives it — and its approval: where it is in the flow, and every change so far
        if (flow) {
            const fundAmount = type === 'SARO' ? 'SARO Amount' : 'Approved Funding Amount';
            const total = parseFloat(d.allocated_total) || alloc.reduce((t, x) => t + (parseFloat(x.allocated_amount) || 0), 0);
            const left = (parseFloat(d.amount) || 0) - total;
            // an approved adjustment, or an RFA charged to the SARO, has changed what some project has: show what it was given, what changed, what the RFAs used and what it has now
            const revised = alloc.some(x => Number(x.adjusted || 0) !== 0 || Number(x.rfa_used || 0) !== 0);   // (an API that sends neither key — table 62 not run yet — leaves the view as it was)
            const sumOf = k => alloc.reduce((t, x) => t + (parseFloat(x[k]) || 0), 0);
            html += fr_vsec(`Fund Allocation and Assignment (${alloc.length})`, alloc.length
                ? `<div class="frv-nca-wrap"><table class="frv-nca">
                    <thead><tr><th>Project</th><th>Program › Sub-Program</th><th class="r">Approved Budget (COB)</th><th class="r">Allocated Amount</th>${revised
                        ? '<th class="r" title="What approved Fund Adjustments & Realignments added to (+) or took off (−) the project">Adjusted</th><th class="r" title="What the RFAs charged to this SARO have used of the project">Used by RFAs</th><th class="r" title="Allocated Amount + Adjusted − Used by RFAs: what the project has now">Current Fund Assignment</th>' : ''}</tr></thead>
                    <tbody>${alloc.map(x => `<tr>
                        <td>${fr_esc(x.project_name || x.project_code)}${x.from_adjustment ? ' <span class="frv-muted" style="font-size:11px;">via adjustment</span>' : ''}<div class="frv-muted nha-mono" style="font-size:11px;">${fr_esc(x.project_code)}</div></td>
                        <td>${fr_esc([x.program_name || x.program_code, x.sub_program_name || x.sub_program_code].filter(Boolean).join(' › ')) || fr_dash}</td>
                        <td class="r">${x.approved_budget === null || x.approved_budget === undefined ? '—' : fr_esc(fr_pesoFull(x.approved_budget))}</td>
                        <td class="r">${fr_esc(fr_pesoFull(x.allocated_amount))}</td>${revised
                            ? `<td class="r">${fr_signedPeso(x.adjusted)}</td><td class="r">${Number(x.rfa_used) ? fr_signedPeso(-Number(x.rfa_used)) : '—'}</td><td class="r"><strong>${fr_esc(fr_pesoFull(x.current_assignment))}</strong></td>` : ''}
                    </tr>`).join('')}
                    <tr class="frv-total"><td colspan="3">Total allocated</td><td class="r">${fr_esc(fr_pesoFull(total))}</td>${revised
                        ? `<td class="r">${fr_signedPeso(sumOf('adjusted'))}</td><td class="r">${sumOf('rfa_used') ? fr_signedPeso(-sumOf('rfa_used')) : '—'}</td><td class="r">${fr_esc(fr_pesoFull(sumOf('current_assignment')))}</td>` : ''}</tr>
                    <tr class="frv-total muted"><td colspan="3">Not yet allocated (${fundAmount} less the total)</td><td class="r">${fr_esc(fr_pesoFull(left))}</td>${revised ? '<td colspan="3"></td>' : ''}</tr>
                    </tbody></table></div>`
                : `<div class="frv-info"><span class="frv-muted">No project has been assigned to this ${fr_esc(fr_label(type))} yet${d.approval && d.approval.legacy ? ' — it was saved before the Fund Allocation and Assignment existed. Edit it to add them' : ''}.</span></div>`);

            // the approved Fund Adjustments & Realignments of this fund — each with what it did to the projects' fund assignment (before → after, as it was approved)
            if (adjs.length) {
                const ADJ_BDG = { REALIGNMENT: 'nha-bdg-purple', INCREASE: 'nha-bdg-green', REDUCTION: 'nha-bdg-amber' };
                html += fr_vsec(`Fund Adjustments & Realignments (${adjs.length})`, `<div class="frv-nca-wrap"><table class="frv-nca">
                    <thead><tr><th>Adjustment No.</th><th>Approved</th><th>Type</th><th>Project Fund Assignment</th><th class="r">Amount</th><th>Reason</th></tr></thead>
                    <tbody>${adjs.map(a => `<tr>
                        <td><span class="nha-mono">${fr_esc(a.adjustment_no)}</span>${a.document_ref_no ? `<div class="frv-muted" style="font-size:11px;">${fr_esc(a.document_ref_no)}</div>` : ''}</td>
                        <td style="white-space:nowrap;">${fr_esc(fr_fmtDate(a.decided_at || a.adjustment_date))}</td>
                        <td><span class="nha-bdg ${ADJ_BDG[a.adjustment_type] || 'nha-bdg-gray'} nha-bdg-xs">${fr_esc(a.type_label || a.adjustment_type)}</span></td>
                        <td>${(a.lines || []).map(l => `<div>${fr_esc(l.project_name || l.project_code)} <span class="frv-muted nha-mono" style="font-size:11px;">${fr_esc(fr_pesoFull(l.current_assignment))} → ${fr_esc(fr_pesoFull(l.revised_assignment))}</span></div>`).join('') || fr_dash}</td>
                        <td class="r">${a.adjustment_type === 'REALIGNMENT' ? fr_esc(fr_pesoFull(a.amount)) : fr_signedPeso(a.adjustment_type === 'REDUCTION' ? -a.amount : a.amount)}</td>
                        <td>${a.reason ? `<span style="white-space:pre-line;">${fr_esc(a.reason)}</span>` : fr_dash}</td>
                    </tr>`).join('')}</tbody></table></div>`);
            }

            const ap = d.approval, hist = Array.isArray(d.status_history) ? d.status_history : [];
            if (ap) {
                const rows = [fr_vrow('Status', fr_chip(ap) + (ap.legacy ? ' <span class="frv-muted">saved before approvals were introduced — treated as approved</span>' : ''))];
                if (ap.status === 'RETURNED' && ap.remarks) rows.push(fr_vrow('Returned because', `<span style="white-space:pre-line;">${fr_esc(ap.remarks)}</span>`));
                if (ap.status === 'FOR_APPROVAL') rows.push(fr_vrow('Waiting for', `<span class="frv-muted">${ap.can_approve ? 'you — Approve or Return it' : 'its approver — it is locked until then'}</span>`));
                html += fr_vsec('Approval', `<div class="frv-info">${rows.join('')}</div>`
                    + (hist.length ? `<div class="frv-nca-wrap" style="margin-top:10px;"><table class="frv-nca">
                        <thead><tr><th>Date</th><th>Status</th><th>By</th><th>Remarks</th></tr></thead>
                        <tbody>${hist.map(h => `<tr>
                            <td style="white-space:nowrap;">${fr_esc(fr_fmtDate(h.changed_at))}</td>
                            <td>${fr_esc(h.label || h.status)}</td>
                            <td>${h.changed_by_name ? fr_esc(h.changed_by_name) : fr_dash}</td>
                            <td>${h.remarks ? `<span style="white-space:pre-line;">${fr_esc(h.remarks)}</span>` : fr_dash}</td>
                        </tr>`).join('')}</tbody></table></div>` : ''));
            }
        }

        // the NCAs released under this SARO / the ORs received under this Trust Fund
        if (kids.length) {
            const rows = kids.map(c => `<tr>
                <td><a href="#" class="nha-tbl-link nha-mono" onclick="event.preventDefault();fr_view(${Number(c.id)})">${fr_esc(c.reference_id || '#' + c.id)}</a></td>
                <td>${c.fiscal_year ? 'FY ' + fr_esc(c.fiscal_year) : fr_dash}</td>
                <td class="r">${fr_esc(fr_pesoFull(c.amount))}</td>
                <td style="white-space:nowrap;">${fr_esc(fr_fmtDate(c.date))}</td>
            </tr>`).join('');
            html += fr_vsec(`${type === 'SARO' ? 'NCA Releases' : 'OR Records'} (${kids.length})`, `<div class="frv-nca-wrap"><table class="frv-nca">
                <thead><tr><th>${fr_esc(FR_TYPES[kidType].idName)}</th><th>Fiscal Year</th><th class="r">Amount</th><th>Date</th></tr></thead>
                <tbody>${rows}</tbody></table></div>`);
        }

        // the Journal Entry Vouchers connected to this NCA (their "Reference No." is this NCA's number); with none the section says how to connect one.
        if (type === 'NCA') {
            const jevs = Array.isArray(d.jevs) ? d.jevs : [];
            const JEV_BDG = { DRAFT: 'nha-bdg-gray', APPROVED: 'nha-bdg-amber', FOR_SECTION_CHIEF: 'nha-bdg-amber', FOR_DIVISION_MANAGER: 'nha-bdg-purple',
                FOR_DEPARTMENT_MANAGER: 'nha-bdg-navy', POSTED: 'nha-bdg-green', REVERSED: 'nha-bdg-red' };
            const jevStatus = s => (s ? `<span class="nha-bdg ${JEV_BDG[String(s).toUpperCase().replace(/ /g, '_')] || 'nha-bdg-gray'} nha-bdg-xs">${fr_esc(String(s).replace(/_/g, ' '))}</span>` : fr_dash);
            html += fr_vsec(`Journal Entry Vouchers (${jevs.length})`, jevs.length
                ? `<div class="frv-nca-wrap"><table class="frv-nca">
                    <thead><tr><th>JEV No.</th><th>Date</th><th>Status</th><th>Particulars</th><th class="r">Amount</th></tr></thead>
                    <tbody>${jevs.map(j => `<tr>
                        <td><a class="nha-tbl-link nha-mono" href="JournalEntryVoucher?view_jev=${encodeURIComponent(j.jev_id)}&status=${encodeURIComponent(j.jev_status || '')}" title="Open this Journal Entry Voucher">${fr_esc(j.jev_no || 'JEV #' + j.jev_id)}</a></td>
                        <td style="white-space:nowrap;">${fr_esc(fr_fmtDate(j.jev_date))}</td>
                        <td>${jevStatus(j.jev_status)}</td>
                        <td>${j.particulars ? fr_esc(j.particulars) : fr_dash}</td>
                        <td class="r">${fr_esc(fr_pesoFull(j.total_debit))}</td>
                    </tr>`).join('')}</tbody></table></div>`
                : `<div class="frv-info"><span class="frv-muted">No Journal Entry Voucher is connected to this NCA yet. Use <b>Create JEV</b> in this NCA's Actions menu, or enter this NCA's number (<span class="nha-mono">${fr_esc(d.reference_id || '#' + d.id)}</span>) in the <b>Reference No.</b> field of a Journal Entry Voucher.</span></div>`);
        }

        // the SARO's ledger (fims.saro_transaction): every time an RFA took something from this SARO or gave it back, oldest first, with the SARO's balance after it. The
        // SARO's own Amount is never changed — its Balance is that amount plus these rows.
        if (type === 'SARO' && Array.isArray(d.rfa_transactions)) {
            const tx = d.rfa_transactions;
            const TX_LABEL = { CHARGE: ['Charge', 'nha-bdg-navy'], ADJUSTMENT: ['Adjustment', 'nha-bdg-amber'], REVERSAL: ['Reversal', 'nha-bdg-green'], AUTHORITY: ['Funding Authority', 'nha-bdg-purple'] };
            const signed = v => {
                const n = parseFloat(v) || 0;
                return n < 0 ? `<span style="color:var(--afims-danger, #DC3545);">−${fr_esc(fr_pesoFull(-n))}</span>` : `<span style="color:var(--afims-success, #11A752);">+${fr_esc(fr_pesoFull(n))}</span>`;
            };
            const rfa = t => (t.allocation_id
                ? `<span class="nha-mono">${fr_esc(t.rfa_no || 'RFA #' + t.allocation_id)}</span>${t.rfa_deleted ? ' <span class="frv-muted">(deleted)</span>' : (t.rfa_status ? ` <span class="frv-muted">${fr_esc(t.rfa_status)}</span>` : '')}`
                : fr_dash);
            html += fr_vsec(`SARO Transactions (${tx.length})`, tx.length
                ? `<div class="frv-nca-wrap"><table class="frv-nca">
                    <thead><tr><th>Date</th><th>Type</th><th>RFA</th><th>Remarks</th><th class="r">Amount</th><th class="r">Balance After</th></tr></thead>
                    <tbody>${tx.map(t => {
                        const [label, cls] = TX_LABEL[t.type] || [t.type, 'nha-bdg-gray'];
                        return `<tr>
                            <td style="white-space:nowrap;">${fr_esc(fr_fmtDate(t.created_at))}</td>
                            <td><span class="nha-bdg ${cls} nha-bdg-xs">${fr_esc(label)}</span></td>
                            <td>${rfa(t)}</td>
                            <td>${t.remarks ? fr_esc(t.remarks) : fr_dash}</td>
                            <td class="r">${signed(t.amount)}</td>
                            <td class="r">${fr_esc(fr_pesoFull(t.balance_after))}</td>
                        </tr>`;
                    }).join('')}</tbody></table></div>`
                : `<div class="frv-info"><span class="frv-muted">No RFA has been charged to this SARO yet. When an RFA is saved with this SARO picked on its form, what it takes is recorded here; the SARO's own amount is never changed.</span></div>`);
        }

        const files = (d.file_attachments || []).filter(a => !a.deleted_at && a.file_meta && !a.file_meta.deleted_at);
        if (files.length) {
            html += fr_vsec('Supporting Documents', files.map(f => {
                const m = f.file_meta || {};
                const url = m.view_url || (/^https?:\/\//i.test(m.link || '') ? m.link : '');
                const name = fr_esc(m.document_name || 'Document');
                return `<div class="frv-doc">${FR_DOC_ICON}${url ? `<a class="nha-tbl-link" href="${fr_esc(url)}" target="_blank" rel="noopener">${name}</a>` : `<span>${name}</span>`}</div>`;
            }).join(''));
        }

        $fr('fr-view-body').innerHTML = html;
        $fr('fr-view-body').scrollTop = 0;
        fr_viewActions(flow ? d.approval || null : null);
        fr_openOverlay('fr-view-ov');
    } catch (e) {
        fr_toast(e.message, 'error');
    } finally {
        window.PagePreloader?.hide();
    }
}

/* ── New / Edit ─────────────────────────────────────────────────
   Two forms, both modals in their own files (included above):
     SARO, NCA, OR, NDRRMC — the SARO processing form: window.sarModal.open(id?, { type, parent }); it calls window.sr_reload() after a save (that name is
       fixed by the form). It is told the type on every open (see $sarLockType), so a record's type is never chosen — or changed — inside it.
     Trust Fund            — window.trustFundModal.open(id?); it calls window.tfl_reload() after a save.
   Both refresh the cards and the table, staying on the current page. There is no "New Entry" button: the "+" in the first column's header adds the tab's
   kind of record (fr_add; on the All tab it asks which first), the "+" beside a SARO's NCA Received amount an NCA under it, the "+" beside a Trust Fund's
   OR Received amount an OR under it. */
window.sr_reload = fr_reload;
window.tfl_reload = fr_reload;

// The Trust Fund form is the NDRRMC form too: `type` NDRRMC makes it one (a new record is saved under that type; an edit takes the kind from the record)
async function fr_openTrustForm(id = null, type = '') {
    if (!window.trustFundModal) { fr_toast('The Trust Fund form could not be loaded. Please refresh the page.', 'error'); return; }
    try {
        await window.trustFundModal.open(id, { type });
    } catch (e) {
        console.error('[fr_openTrustForm]', e);
        fr_toast('Could not open the ' + (type === 'NDRRMC' ? 'NDRRMC' : 'Trust Fund') + ' form: ' + e.message, 'error');
    }
}

// With an id it EDITS that record; without one it is a NEW record and opts is what the form takes: { type } and, to start with its parent already
// picked, { parent }.
async function fr_openSaroForm(id = null, opts = {}) {
    if (!window.sarModal) { fr_toast('The entry form could not be loaded. Please refresh the page.', 'error'); return; }
    try {
        await window.sarModal.open(id, id ? {} : opts);
    } catch (e) {
        console.error('[fr_openSaroForm]', e);
        fr_toast('Could not open the entry form: ' + e.message, 'error');
    }
}

// A new record of this kind (SARO, NCA, TRUST_FUND, NDRRMC) — a Trust Fund and an NDRRMC record are the Trust Fund form
const fr_openType = (type, extra = {}) => (type === FR_TRUST || type === 'NDRRMC' ? fr_openTrustForm(null, type) : fr_openSaroForm(null, { type, ...extra }));

// Edit opens whichever form fits the record — from a row's Actions menu, or from the View Details modal (which closes first)
function fr_edit(id, type) {
    id = Number(id);
    if (!id || !FR_CAN_MANAGE) return Promise.resolve();   // nothing to edit (no id would open the form for a NEW record)
    fr_closeOverlay('fr-view-ov');
    if (!type) { const rec = fr_findRecord(id); type = rec ? fr_typeCode(rec) : fr_viewType; }
    return type === FR_TRUST || type === 'NDRRMC' ? fr_openTrustForm(id, type) : fr_openSaroForm(id);
}

// The "+" in the first column's header: the open tab's kind of record; on the All tab, ask which
const fr_add = () => { if (!FR_CAN_MANAGE) return; const t = FR_TABS[fr.tab].primary; return t ? fr_openType(t) : fr_openPicker(); };

function fr_openPicker() {
    $fr('fr-pick').innerHTML = FR_PICK.map(t => {
        const off = fr.typesRead && !fr.typeCodes.has(t);   // not a row of fims.fund_tracking_type yet
        return `<button type="button" class="fr-pick-btn" data-type="${t}"${off ? ' disabled' : ''}><strong>${fr_esc(FR_TYPES[t].label)}</strong>`
            + `<span>${fr_esc(off ? 'Not set up in the database yet' : FR_TYPES[t].hint)}</span></button>`;
    }).join('');
    fr_openOverlay('fr-pick-ov');
}

// The "+" on a SARO's NCA Received amount: a new NCA with that SARO already picked (the form then shows what it has left)
function fr_addNca(id) {
    id = Number(id);
    if (!id || !FR_CAN_MANAGE) return Promise.resolve();
    const saro = fr_findRecord(id);
    return fr_openType('NCA', { parent: { id, reference_id: saro ? saro.reference_id : '', type: (saro && fr_typeCode(saro)) || 'SARO' } });
}

// The "+" on a Trust Fund's OR Received amount: a new OR with that Trust Fund already picked (the form labels it as its pick-list does — by agency and reference)
function fr_addOr(id) {
    id = Number(id) || 0;
    if (!id || !FR_CAN_MANAGE) return;
    const tf = fr_findRecord(id);
    return fr_openType('OR', { parent: { id, reference_id: tf ? tf.reference_id : '', agency_name: tf ? fr_agencyName(tf) : '', type: 'TRUST FUND' } });
}

/* ── The flow of a SARO / Trust Fund / NDRRMC record: Submit for Approval / Approve / Return ──────────────────────────────────────────
   POST /fund_tracking/submit|approve|return/{id}. The API decides who may (the Financial Management Department — rc_code 35-074-0000000-032, rc_id 013 — or the admin / superadmin, the same for the three kinds;
   the For Approval status's next actors in Settings are no longer consulted) and re-checks everything, so a refusal comes back with its reason and is shown as it comes (a submit with an incomplete Part 1 / Part 2 says what is
   missing — Edit the record and finish it). An approve asks first, a return asks for the reason. After either, the cards and the table refresh, staying on the current page. */
// what the record is called in the messages: "SARO", "Trust Fund", "NDRRMC"
function fr_flowName(id) {
    const rec = fr_findRecord(Number(id));
    const t = rec ? fr_typeCode(rec) : (Number(id) === fr_viewId ? fr_viewType : '');
    return FR_FLOW_TYPES.includes(t) ? fr_label(t) : 'Record';
}
async function fr_flow(url, body, done) {
    window.PagePreloader?.show();
    try {
        const json = await fr_api(url, { method: 'POST', body: JSON.stringify(body || {}) });
        fr_toast(json.message || done, 'success');
        await fr_reload();
        return true;
    } catch (e) {
        fr_toast(e.message, 'error');
        return false;
    } finally {
        window.PagePreloader?.hide();
    }
}

function fr_submitFund(id) {
    if (!FR_CAN_MANAGE) return;
    const name = fr_flowName(id);
    fr_closeOverlay('fr-view-ov');
    return fr_flow(FR_U.submit(Number(id)), {}, name + ' submitted for approval.');
}

let fr_decId = 0, fr_decKind = '';
function fr_decide(id, kind) {
    fr_decId = Number(id);
    fr_decKind = kind === 'return' ? 'return' : 'approve';
    const rec = fr_findRecord(fr_decId);
    const ref = (rec && rec.reference_id) || (fr_decId === fr_viewId ? fr_viewRef : '#' + fr_decId);
    const approve = fr_decKind === 'approve';
    const name = fr_flowName(fr_decId);
    $fr('fr-dec-title').textContent = (approve ? 'Approve' : 'Return') + ' ' + name + ' ' + ref;
    $fr('fr-dec-msg').textContent = approve
        ? `Approve this ${name}? It is then final: the ${name} and the projects it is assigned to can still be corrected with Edit, but it cannot go back to a draft.`
        : `The ${name} goes back to its preparer, who can correct it and submit it again. Tell them what has to be corrected.`;
    $fr('fr-dec-remarks-group').style.display = approve ? 'none' : '';
    $fr('fr-dec-remarks').value = '';
    $fr('fr-dec-err').style.display = 'none';
    $fr('fr-dec-ok').textContent = approve ? 'Approve' : 'Return to Preparer';
    fr_closeOverlay('fr-view-ov');
    fr_openOverlay('fr-dec-ov');
    if (!approve) setTimeout(() => $fr('fr-dec-remarks').focus(), 0);
}

async function fr_decideSubmit() {
    if (!fr_decId) return;
    const approve = fr_decKind === 'approve';
    const remarks = $fr('fr-dec-remarks').value.trim();
    if (!approve && !remarks) {
        $fr('fr-dec-err').textContent = 'Enter the reason for returning the ' + fr_flowName(fr_decId) + '.';
        $fr('fr-dec-err').style.display = 'block';
        return;
    }
    $fr('fr-dec-ok').disabled = true;
    const name = fr_flowName(fr_decId);
    const ok = await fr_flow(approve ? FR_U.approve(fr_decId) : FR_U.ret(fr_decId), approve ? {} : { remarks }, name + (approve ? ' approved.' : ' returned.'));
    $fr('fr-dec-ok').disabled = false;
    if (ok) fr_closeOverlay('fr-dec-ov');
}

/* ── Delete ─────────────────────────────────────────────────────
   DELETE /fund_tracking/delete/{id} — a soft delete (the API stamps deleted_at). The API refuses with a 409 and says why while other records still have this
   one as their parent — a SARO that still has NCAs, a Trust Fund that still has ORs; that message is shown as it comes. On success the cards and table
   refresh, staying on the current page — or stepping back one page when the deleted row was the only one on a page that is not the first. */
async function fr_delete(id) {
    id = Number(id);
    if (!id || !FR_CAN_MANAGE) return;
    const rec = fr_findRecord(id);
    const label = rec ? fr_label(fr_typeCode(rec)) : 'fund';
    const ref = (rec && rec.reference_id) || '#' + id;
    if (!confirm(`Delete ${label} record ${ref}? This cannot be undone.`)) return;

    window.PagePreloader?.show();
    try {
        await fr_api(FR_U.del(id), { method: 'DELETE' });
        fr_toast(`${label} record ${ref} deleted.`, 'success');
        if (fr.rows.length === 1 && Number(fr.rows[0].id) === id && fr.page > 1) fr.page--;
        await fr_reload();
    } catch (e) {
        fr_toast(e.message, 'error');
    } finally {
        window.PagePreloader?.hide();
    }
}

/* ── Export ──────────────────────────────────────────────────────
   Has its own Fiscal Year / Tracking Type / Amount Unit, independent of the Filters bar and of the table's paging — it walks /fund_tracking/list page by
   page and includes EVERY matching record, once each, as a flat list (a child's parent is in the Parent Reference column). Excel-compatible CSV, or a
   print-ready table for "Save as PDF" (no spreadsheet / PDF library is installed in this app). */
// the kinds the export offers — a SARO's export takes its NCAs with it (one line each, with the SARO as the Parent Reference); "All Types" is every record
const FR_EXPORT_TYPES = ['SARO', FR_TRUST, 'OR', 'NDRRMC'];
const FR_EXPORT_KINDS = { SARO: ['SARO', 'NCA'] };
const FR_EXPORT_ALL = ['SARO', 'NCA', FR_TRUST, 'OR', 'NDRRMC'];

function fr_exportOpen() {
    [['fr-xm-fy-from', 'fr-fy-from'], ['fr-xm-fy-to', 'fr-fy-to']].forEach(([to, from]) => {
        $fr(to).innerHTML = $fr(from).innerHTML;
        $fr(to).value = '';
    });
    // Tracking Type: all of them, or one — it starts as the open tab's kind
    const have = FR_EXPORT_TYPES.filter(t => !fr.typesRead || fr.typeCodes.has(t));
    $fr('fr-xm-type').innerHTML = '<option value="">All Types</option>' + have.map(t => `<option value="${t}">${fr_esc(FR_TYPES[t].label + (FR_EXPORT_KINDS[t] ? ' (with its NCAs)' : ''))}</option>`).join('');
    const want = FR_TABS[fr.tab].primary;
    $fr('fr-xm-type').value = want && have.includes(want) ? want : '';
    $fr('fr-xm-unit').value = fr.unit;                   // default to the page's current unit
    $fr('fr-xm-format').value = 'csv';
    fr_openOverlay('fr-xm-ov');
}

// Walks /fund_tracking/list page by page (no row cap) and returns every record
async function fr_fetchAll(f) {
    const PAGE = 500;
    const rows = [];
    let page = 1, last = 1;
    do {
        const p = new URLSearchParams({ page, limit: PAGE });
        (f.type ? (FR_EXPORT_KINDS[f.type] || [f.type]) : FR_EXPORT_ALL).forEach(t => p.append('type', t));
        fr_filterParams(p, f);
        const json = await fr_api(FR_U.list + '?' + p);
        rows.push(...(json.data || []));
        last = json.pagination?.last_page ?? 1;
        page++;
    } while (page <= last);
    return rows;
}

const FR_EXPORT_HEAD = ['Reference No.', 'Tracking Type', 'Description / Agency', 'Fiscal Year', 'Amount', 'Date', 'Parent Reference', 'Remarks'];
const FR_EXPORT_AMOUNT_COLS = [4];   // the Amount column's place in FR_EXPORT_HEAD

// One flat line per record — the table's columns, with full, unabbreviated values. Amount is divided by the chosen unit.
function fr_exportRows(records, unitKey) {
    const unit = FR_UNITS[unitKey] || FR_UNITS.full;
    const scale = v => { const s = (parseFloat(v) || 0) / unit.divisor; return Number(s.toFixed(fr_decimals(s))); };
    return records.map(r => {
        const t = fr_typeCode(r), parent = fr_parentOf(r);
        return [
            r.reference_id || '',
            fr_label(t),
            t === FR_TRUST || t === 'OR' ? (fr_agencyName(r) || String(r.description || '').trim())
                : t === 'NDRRMC' ? (String(r.description || '').trim() || fr_agencyName(r)) : String(r.description || '').trim(),
            r.fiscal_year ? 'FY ' + r.fiscal_year : '',
            scale(r.amount),
            r.date ? fr_fmtDate(r.date) : '',
            parent ? (parent.reference_id || '') : '',
            String(r.remarks || '').trim(),
        ];
    });
}

function fr_download(filename, mime, content) {
    const url = URL.createObjectURL(new Blob([content], { type: mime }));
    const a = Object.assign(document.createElement('a'), { href: url, download: filename });
    document.body.appendChild(a);
    a.click();
    a.remove();
    setTimeout(() => URL.revokeObjectURL(url), 1000);
}

function fr_exportHead(unitKey) {
    const unit = FR_UNITS[unitKey] || FR_UNITS.full;
    const suffix = unit.suffix ? ', in ' + unit.label.replace(/\s*\(.*\)/, '') : '';
    return FR_EXPORT_HEAD.map((h, i) => (FR_EXPORT_AMOUNT_COLS.includes(i) ? `${h} (PHP${suffix})` : h));
}

function fr_exportCsv(data, unitKey) {
    // a text cell that starts with = + - @ would be run as a formula by Excel — a leading ' makes it plain text
    const cell = v => `"${(typeof v === 'string' && /^[=+\-@\t\r]/.test(v) ? "'" + v : String(v ?? '')).replace(/"/g, '""')}"`;
    const lines = [fr_exportHead(unitKey).map(cell).join(',')].concat(data.map(r => r.map(cell).join(',')));
    // BOM so Excel opens it as UTF-8
    fr_download('Funding_Registry_' + new Date().toISOString().slice(0, 10) + '.csv', 'text/csv;charset=utf-8', String.fromCharCode(0xFEFF) + lines.join('\r\n'));
}

function fr_exportPdf(data, unitKey, subtitle) {
    const head = fr_exportHead(unitKey).map((h, i) => `<th${FR_EXPORT_AMOUNT_COLS.includes(i) ? ' class="r"' : ''}>${fr_esc(h)}</th>`).join('');
    const body = data.map(r => '<tr>' + r.map((v, i) => FR_EXPORT_AMOUNT_COLS.includes(i)
        ? `<td class="r">${fr_esc(Number(v).toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: fr_decimals(Number(v)) }))}</td>`
        : `<td>${fr_esc(v)}</td>`).join('') + '</tr>').join('');

    const html = `<!doctype html><html><head><meta charset="utf-8"><title>Funding Registry</title><style>
        body{font:9px 'IBM Plex Sans',Arial,sans-serif;color:#1A1B21;margin:0}
        h1{font-size:15px;margin:0 0 2px;color:#000E3E} p{margin:0 0 10px;color:#62657E;font-size:10px}
        table{border-collapse:collapse;width:100%} th{background:#000E3E;color:#fff;text-align:left;padding:5px 6px;font-size:8.5px}
        td{padding:4px 6px;border-bottom:1px solid #E4ECF2;vertical-align:top} th.r,td.r{text-align:right;white-space:nowrap}
        tr{page-break-inside:avoid} thead{display:table-header-group} @page{size:A4 landscape;margin:10mm}
    </style></head><body><h1>Funding Registry — National Housing Authority</h1><p>${fr_esc(subtitle)}</p>
    <table><thead><tr>${head}</tr></thead><tbody>${body}</tbody></table></body></html>`;

    // A hidden iframe, not a popup, so a popup blocker can't swallow it
    const frame = document.createElement('iframe');
    frame.style.cssText = 'position:fixed;right:0;bottom:0;width:0;height:0;border:0;';
    frame.onload = () => {
        frame.contentWindow.focus();
        frame.contentWindow.onafterprint = () => frame.remove();
        frame.contentWindow.print();
        setTimeout(() => frame.remove(), 60000);
    };
    frame.srcdoc = html;
    document.body.appendChild(frame);
}

async function fr_exportSubmit() {
    const format = $fr('fr-xm-format').value === 'pdf' ? 'pdf' : 'csv';
    const unitKey = $fr('fr-xm-unit').value;
    let from = $fr('fr-xm-fy-from').value, to = $fr('fr-xm-fy-to').value;
    if (from && to && parseInt(from) > parseInt(to)) [from, to] = [to, from];
    const f = { fyFrom: from, fyTo: to, type: $fr('fr-xm-type').value };

    const parts = [];
    if (from || to) parts.push('Fiscal Year: ' + (from || 'Start') + ' – ' + (to || 'Latest'));
    parts.push('Tracking Type: ' + (f.type ? fr_label(f.type) : 'All Types'));
    const subtitle = parts.join('  |  ');

    const btn = $fr('fr-xm-submit');
    const label = btn.textContent;
    btn.disabled = true;
    btn.textContent = 'Exporting…';
    try {
        const records = await fr_fetchAll(f);
        if (!records.length) { fr_toast('No fund records match the selected filters.', 'warning'); return; }
        const data = fr_exportRows(records, unitKey);
        format === 'pdf' ? fr_exportPdf(data, unitKey, subtitle) : fr_exportCsv(data, unitKey);
        fr_closeOverlay('fr-xm-ov');
    } catch (e) {
        console.error('[fr_exportSubmit]', e);
        fr_toast('Export failed: ' + e.message, 'error');
    } finally {
        btn.disabled = false;
        btn.textContent = label;
    }
}

/* ── Events ─────────────────────────────────────────────────── */
function fr_bind() {
    $fr('fr-refresh').addEventListener('click', async () => {
        const btn = $fr('fr-refresh');
        btn.classList.add('loading');
        try { await fr_reload(); } finally { btn.classList.remove('loading'); }
    });
    $fr('fr-export-open').addEventListener('click', fr_exportOpen);

    $fr('fr-tabs').addEventListener('click', e => {
        const b = e.target.closest('.nha-tab');
        if (b) fr_setTab(b.dataset.tab);
    });

    $fr('fr-apply').addEventListener('click', fr_apply);
    $fr('fr-reset').addEventListener('click', fr_resetFilters);
    ['fr-fy-from', 'fr-fy-to', 'fr-limit', 'fr-status'].forEach(id => $fr(id).addEventListener('change', fr_apply));
    $fr('fr-unit').addEventListener('change', e => fr_setUnit(e.target.value));

    // the two search boxes — the reference, and (Trust Fund tab) the agency: typing searches after a short pause
    [['fr-search', 'fr-search-clear'], ['fr-agency', 'fr-agency-clear']].forEach(([inputId, clearId]) => {
        const input = $fr(inputId), clear = $fr(clearId);
        input.addEventListener('input', () => {
            clear.hidden = !input.value;
            clearTimeout(fr.searchTimer);
            fr.searchTimer = setTimeout(fr_apply, 400);
        });
        clear.addEventListener('click', () => { input.value = ''; clear.hidden = true; input.focus(); clearTimeout(fr.searchTimer); fr_apply(); });
    });

    $fr('fr-view-close').addEventListener('click', () => fr_closeOverlay('fr-view-ov'));
    $fr('fr-view-done').addEventListener('click', () => fr_closeOverlay('fr-view-ov'));
    $fr('fr-view-edit').addEventListener('click', () => fr_edit(fr_viewId, fr_viewType));
    $fr('fr-view-submit').addEventListener('click', () => fr_submitFund(fr_viewId));
    $fr('fr-view-approve').addEventListener('click', () => fr_decide(fr_viewId, 'approve'));
    $fr('fr-view-return').addEventListener('click', () => fr_decide(fr_viewId, 'return'));

    $fr('fr-dec-close').addEventListener('click', () => fr_closeOverlay('fr-dec-ov'));
    $fr('fr-dec-cancel').addEventListener('click', () => fr_closeOverlay('fr-dec-ov'));
    $fr('fr-dec-ok').addEventListener('click', fr_decideSubmit);

    $fr('fr-pick-close').addEventListener('click', () => fr_closeOverlay('fr-pick-ov'));
    $fr('fr-pick-cancel').addEventListener('click', () => fr_closeOverlay('fr-pick-ov'));
    $fr('fr-pick').addEventListener('click', e => {
        const b = e.target.closest('.fr-pick-btn');
        if (!b || b.disabled) return;
        fr_closeOverlay('fr-pick-ov');
        fr_openType(b.dataset.type);
    });

    $fr('fr-xm-close').addEventListener('click', () => fr_closeOverlay('fr-xm-ov'));
    $fr('fr-xm-cancel').addEventListener('click', () => fr_closeOverlay('fr-xm-ov'));
    $fr('fr-xm-submit').addEventListener('click', fr_exportSubmit);

    document.addEventListener('keydown', e => {
        if (e.key === 'Escape') { fr_closeMenus(); ['fr-view-ov', 'fr-pick-ov', 'fr-xm-ov', 'fr-dec-ov'].forEach(fr_closeOverlay); }
    });
}

/* ── Bootstrap ──────────────────────────────────────────────── */
async function fr_boot() {
    fr_bind();
    // ?tab=saro|trust|ndrrmc opens that tab (a link from elsewhere; nca is the SARO tab — an NCA is part of its SARO); anything else is All
    let want = new URLSearchParams(window.location.search).get('tab');
    if (want === 'nca') want = 'saro';
    fr_setTab(FR_TABS[want] ? want : 'all', false);   // draws the columns, the notice and the cards for it — the load below is its first
    fr_loadTable();
    fr_loadCards();
    await Promise.all([fr_loadYears(), fr_checkTypes(), fr_loadAgencies()]);
}

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', fr_boot);
} else {
    fr_boot();
}
</script>
