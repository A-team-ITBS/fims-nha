<?php
/**
 * trust-fund-form.php
 *
 * New / Edit modal for a Trust Fund — a fims.fund_tracking record of the TRUST FUND tracking type (SRS 1.1.2.10.2 —
 * Record fund downloading to NHA; FMD V4 "Trust Fund MOAs Management"). Ported from the FMD app's trust-fund-form.php
 * (a full page there) the same way saro-processing-form.php is hosted: this file is INCLUDED by a list page and renders an
 * overlay modal that stays hidden until it is opened.
 *
 *   Host page (see trust-funds-page.php):
 *     include __DIR__ . '/form/trust-fund-form.php';
 *     window.trustFundModal.open();        // New entry
 *     window.trustFundModal.open(42);      // Edit fims.fund_tracking.id = 42
 *     window.trustFundModal.close();
 *   After a successful save the modal closes and calls window.tfl_reload() when the host defines it.
 *
 * The same form is the NDRRMC form: window.trustFundModal.open(id?, { type: 'NDRRMC' }) saves under the NDRRMC tracking type (an edit takes the kind from the record).
 * Everything else is shared — an NDRRMC record is a fund received by NHA other than a SARO, just like a Trust Fund. The ORs of either are NOT part of this form: an
 * OR is its own entry, added with the "+" beside the record's OR Received amount on the Funding Registry (12-14: the NDRRMC tab has its ORs too, like the Trust Fund tab).
 *
 * Part 1 — General Information (the client's Funding Authority and Agreement fields; "02 - alter_table/91" adds the columns):
 *   Reference ID → reference_id        Fiscal Year → fiscal_year        Funding Agency → agency_name (typed, or picked — see below), required for a Trust Fund AND an
 *                                       NDRRMC record (12-08 hid it on the NDRRMC form; 12-10 it came back — the API asks for it, and the sample data has NDRRMC as an agency).
 *                                       An NDRRMC record's is FIXED to "NDRRMC" (12-10, user's request — the field is shown but disabled, like Fund Source): a new record, and an
 *                                       old one too, whatever agency it had stored (saving puts NDRRMC on it)
 *   Fund Source → fund_source           TF - NGA · TF - LGU · NDRRMC · Other External Funds. An NDRRMC record's is NDRRMC (fixed); a Trust Fund's is one of the
 *                                       others (the NDRRMC option is HIDDEN there — 12-10, user's request: it was only switched off before; an NDRRMC fund is added as an NDRRMC record, from its own tab)
 *   Name of External Fund → external_fund_name   shown only for "Other External Funds" ("02 - alter_table/92"): the outside fund's name, required then. It is picked from the
 *                                       external funds entered before (GET /fund_tracking/external-funds — the distinct names on saved records) or TYPED: a name not on the
 *                                       list is a NEW external fund and exists once this record is saved (no table of its own; a name that matches one in any letter case
 *                                       takes its spelling). Sent as null for any other Fund Source
 *   Type of Funding Authority → funding_authority_type     MOA · Fund Transfer Agreement · Grant Agreement · Others
 *   Document Reference No. → document_reference_no (typed)      Date of Agreement → agreement_date
 *   Subject to Liquidation → subject_to_liquidation (checkbox) — checking it shows the Liquidation Deadline → liquidation_deadline (required then; sent as null when unchecked)
 *   Approved Funding Amount → amount (what the Trust Fund form called "Trust Fund Amount": the amount the agreement approves — what has actually been received is the ORs)
 * Supporting Documents (optional, after Remarks): the signed MOA / agreement and other papers — a row per document, a file dragged on or picked (≤ 25MB, uploaded at once with POST
 *   /upload/file) or, for a bigger file, a link. Done as the SARO form does it: the record is saved first, then the rows are grouped (POST /upload/multi-upload → multiple_node_id,
 *   PATCHed onto the record); an edit shows what is attached as chips and re-groups only when something changed. They are listed in the registry's View Details.
 * All of Part 1 is required (the deadline only when the box is checked); Remarks and the Supporting Documents stay optional. The API accepts every one of them as optional, so older records and
 * the importers are unaffected — but editing an older record here asks for the fields it lacks.
 *
 * Part 2 — Fund Allocation and Assignment (only where the host sets $tfSteps = true before including this file — the Funding Registry does; anywhere else the form stays the
 *   one-step form above). The same flow, the same API and the same rules as the SARO's (saro-processing-form.php, FundTrackingAllocationService), for a Trust Fund and an NDRRMC record alike:
 *   the form becomes two steps — Part 1 (everything above, minus the Supporting Documents) and Part 2, one card per project the fund is assigned to: Project (Program and Sub-Program fill in),
 *   Approved Budget (COB — the project's Approved Amount on the COB for the fund's fiscal year, read-only: GET /fund_tracking/project-budgets) and the Allocated Amount typed in; then the
 *   Supporting Documents, which move to Part 2 and are uploaded BEFORE the save so they travel with it (one save, not a second change afterwards).
 *   There is no draft and no approval (removed 12-10). Footer: a new fund — Part 1 Next, Part 2 Back | Save (it needs its projects); a saved one — Next | Update, Part 2 Back | Update, and it only sends its
 *   cards when they were changed. Saving needs at least one project, every amount that is given within its project's Approved Budget, the projects together within the Approved Funding Amount (checked here as it is
 *   typed, and again by the API, which decides). Sent as `allocations`; the fund's own project_code / sub_program follow the first project.
 *
 * API (app/routes/fund_tracking.php and friends — the user is the logged-in session, never sent):
 *   GET   /fund_tracking/read/{id}      POST /fund_tracking/add      PATCH /fund_tracking/update/{id}
 *   GET   /fund-tracking-type/all  /agency/all  /fund_tracking/external-funds
 *   POST  /agency/add                   (a new agency, typed into the Agency field — see below)
 *   POST  /upload/file  /upload/multi-upload     (Supporting Documents)
 *   GET   /project/all  /fund_tracking/project-budgets?fiscal_year=      (Part 2, with $tfSteps)
 *
 * What changed from the FMD version (a Trust Fund is an ordinary fims.fund_tracking row now — there is no /trust_fund API):
 *   Program (program_id)       → gone: a Trust Fund (and its ORs) carries no program / sub-program — fims.fund_tracking has no
 *                                sub_program_code any more
 *   Agency (an agency id)      → the agency's NAME, saved as text in agency_name. It is picked from /agency/all — or TYPED: a name
 *                                that is not on the list is added to fims.agency (POST /agency/add) when the trust fund is saved,
 *                                so there is no need to leave this form to create it. It is created at SAVE, not as you type, so
 *                                cancelling the form never leaves a stray agency behind. A name that matches an existing agency in
 *                                any letter case (an inactive one too) uses that agency instead — fims.agency.name is unique
 *   Bank Account (12-21)       → bank_account_id, a read-only field under the Funding Agency: picking the agency shows the bank account that agency has on the Funding Agency page
 *                                (fims.agency.bank_account_id, "02 - alter_table/110"; the list is GET /bank-management/all) and the record keeps it as fims.fund_tracking.bank_account_id
 *                                — just the id, the account's details are read from fims.bank_accounts. Nothing is typed or picked here; an agency with no bank account leaves it empty
 *                                (the hint says to set one on the Funding Agency page). Changing the agency takes the new agency's. An edited record shows the account it was SAVED
 *                                with (even if the agency's has changed since) until the agency is changed; one saved with none takes the agency's.
 *   (new) Fiscal Year          → fiscal_year, a plain 4-digit year TYPED in (digits only; 1900–2200) — not picked from fims.fiscal_year,
 *                                so a trust fund can be recorded for a year that list does not have (yet). The list page filters by it
 *   Reference ID               → TYPED by the user and REQUIRED (2026-12-16) — there is no generated number ("TF-<FISCAL YEAR>-<NNNN>", "NDRRMC-…") any more:
 *                                nothing is looked up or shown for a new record, and the API refuses a request without one or with a number another
 *                                record already has. A saved record shows its number (an older one keeps the generated number it was given) and sends
 *                                it only when it was changed (it cannot be blanked)
 *   Date of SARO               → gone: the API stamps the date — the day the record is created — so the form never sends one
 *   Remarks → remarks;  Amount → amount
 *   OR No. (hidden link)       → gone. A Trust Fund is the PARENT of its ORs (the OR form picks the Trust Fund), and an
 *                                edit never sends parent_id, so an existing record keeps whatever link it has
 *   OR Records                 → NOT part of this form. An OR is its own entry — the same idea as the SARO registry, where an NCA is not part
 *                                of the SARO's form (saro-processing-form.php): the Trust Funds page adds one with the "+" on the trust
 *                                fund's row, which opens the OR form (the SARO form held to the OR type) with this trust fund already
 *                                picked as its Parent Fund. (This form used to carry an "Add OR" block, saved with a NEW trust fund in
 *                                one request through the API's `ors`; the API still takes that, this form no longer sends it.)
 *   created_by                 → no longer sent; the API stamps user_id from the session
 */

namespace PHPMaker2024\FIMS;

$apiBase = Config('API.FIMS_URL');
$_tf_steps = !empty($tfSteps);   // the host's switch for Part 2 (see the header)
?>

<style>
    /* ── Layout ─────────────────────────────────────────────── */
    .nha-root .tf-modal .nha-modal-body { padding: 18px 22px; }
    .nha-root .tf-sec { margin-bottom: 22px; }
    .nha-root .tf-sec:last-child { margin-bottom: 0; }
    .nha-root .tf-sec-hd { margin: 0 0 12px; padding-bottom: 6px; border-bottom: 1.5px solid var(--afims-border, #E4ECF2);
        font-size: 12px; font-weight: 700; letter-spacing: .05em; text-transform: uppercase; color: var(--afims-heading, #000E3E); }
    .nha-root .tf-hint { display: block; margin-top: 4px; font-size: 11px; color: var(--afims-text-disabled, #A9AAB8); }
    .nha-root .tf-hint strong { color: var(--afims-text-muted, #62657E); font-weight: 600; }
    .nha-root .tf-err { display: none; margin-bottom: 14px; padding: 10px 14px; border-radius: 8px; font-size: 12.5px; line-height: 1.45;
        background: var(--afims-danger-soft, #FAE1E3); border: 1px solid var(--afims-danger-soft, #FAE1E3); color: var(--afims-danger, #DC3545); }

    /* ── Fields ─────────────────────────────────────────────── */
    .nha-root .nha-fg .tf-money { position: relative; }
    .nha-root .nha-fg .tf-money > span { position: absolute; left: 12px; top: 50%; transform: translateY(-50%); font-size: 13px;
        color: var(--afims-text-muted, #62657E); pointer-events: none; }
    .nha-root .nha-fg .tf-money > input { padding-left: 28px; }
    .nha-root .nha-fg .tf-invalid { border-color: var(--afims-danger, #DC3545); box-shadow: 0 0 0 3px rgba(220, 53, 69, .12); }
    .nha-root .nha-fg .tf-has-value { border-color: var(--afims-heading-fill, #000E3E); }
    .nha-root .nha-fg input[readonly] { background: var(--afims-surface-subtle, #F4F7FA); color: var(--afims-text-muted, #62657E); cursor: not-allowed; }
    .nha-root .nha-fg input:disabled, .nha-root .nha-fg select:disabled { background: var(--afims-surface-subtle, #F4F7FA); color: var(--afims-text-disabled, #A9AAB8); cursor: not-allowed; }
    .nha-ss-dropdown mark { background: var(--afims-warning-soft, #FFF8DB); color: inherit; border-radius: 2px; padding: 0 1px; }
    /* the "Add “…” as a new agency" row at the foot of the Agency list (the dropdown lives on <body>, outside .nha-root) */
    .nha-ss-dropdown .tf-opt-new { border-top: 1px solid var(--afims-border, #E4ECF2); }
    .nha-ss-dropdown .tf-opt-new .nha-ss-opt-code { color: var(--afims-success-hover, #0C7539); }
    .nha-root .tf-hint .tf-new-note { color: var(--afims-success-hover, #0C7539); font-weight: 600; }

    /* "Subject to liquidation": a checkbox set in a box the height of the inputs beside it */
    .nha-root .nha-fg label.tf-check { display: flex; align-items: center; gap: 8px; margin: 0; padding: 8px 12px; border: 1px solid var(--bdr); border-radius: 8px;
        font-size: 13px; font-weight: 600; letter-spacing: 0; text-transform: none; color: var(--afims-text, #1A1B21); background: var(--afims-surface, #FFFFFF); cursor: pointer; box-sizing: border-box; }
    .nha-root .nha-fg label.tf-check input { width: 16px; height: 16px; margin: 0; padding: 0; flex-shrink: 0; accent-color: var(--afims-primary, #0035A9); cursor: pointer; }
    .nha-root .nha-fg label.tf-check.tf-invalid { border-color: var(--afims-danger, #DC3545); }
    .nha-root .nha-fg[hidden], .nha-root .nha-fg-row[hidden] { display: none; }

    /* ── Supporting documents (the same look as the SARO form's) ─────────────── */
    .nha-root .tf-doc-row { display: grid; grid-template-columns: 1fr auto; gap: 10px; align-items: flex-start; margin-bottom: 12px; }
    .nha-root .tf-doc-label { display: block; margin-bottom: 4px; font-size: 12px; font-weight: 600; color: var(--afims-text, #1A1B21); }
    .nha-root .tf-doc-rm { margin-top: 22px; background: none; border: 1px solid var(--afims-danger-soft, #FAE1E3); border-radius: 6px; padding: 7px 10px;
        cursor: pointer; color: var(--afims-danger, #DC3545); display: flex; align-items: center; justify-content: center; transition: background .15s; }
    .nha-root .tf-doc-rm:hover { background: var(--afims-danger-soft, #FAE1E3); }
    .nha-root .tf-dz { position: relative; border: 2px dashed var(--afims-border, #E4ECF2); border-radius: 8px; background: var(--afims-surface-subtle, #F4F7FA);
        padding: 12px; text-align: center; cursor: pointer; transition: border-color .15s, background .15s; }
    .nha-root .tf-dz.drag-over { border-color: var(--afims-primary, #0035A9); background: var(--afims-primary-soft, #E6EBF6); }
    .nha-root .tf-dz.uploading { pointer-events: none; opacity: .6; }
    .nha-root .tf-dz input[type="file"] { position: absolute; inset: 0; opacity: 0; width: 100%; height: 100%; cursor: pointer; padding: 0; border: 0; }
    .nha-root .tf-dz svg { width: 18px; height: 18px; color: var(--afims-text-disabled, #A9AAB8); margin: 0 auto 4px; display: block; }
    .nha-root .tf-dz p { margin: 0; font-size: 12.5px; color: var(--afims-text-muted, #62657E); }
    .nha-root .tf-dz small { font-size: 11px; color: var(--afims-text-disabled, #A9AAB8); }
    .nha-root .tf-chip { display: none; align-items: center; gap: 8px; border: 1px solid var(--afims-border, #E4ECF2); border-radius: 8px;
        padding: 8px 10px; background: var(--afims-surface, #FFFFFF); font-size: 12.5px; }
    .nha-root .tf-chip-name { font-weight: 500; color: var(--afims-heading, #000E3E); overflow: hidden; text-overflow: ellipsis; white-space: nowrap; max-width: 320px; }
    .nha-root a.tf-chip-name { text-decoration: underline; }
    .nha-root .tf-chip-size { color: var(--afims-text-muted, #62657E); font-size: 11px; white-space: nowrap; }
    .nha-root .tf-chip-x { margin-left: auto; background: none; border: none; color: var(--afims-danger, #DC3545); cursor: pointer; font-size: 12px; }
    .nha-root .tf-doc-note { display: none; margin: 6px 0 0; font-size: 11.5px; color: var(--afims-warning-text, #7E6908); }
    .nha-root .tf-doc-note.error { color: var(--afims-danger, #DC3545); }
    .nha-root input.tf-doc-link { display: none; margin-top: 8px; width: 100%; padding: 8px 12px; border: 1px solid var(--bdr); border-radius: 8px; font-size: 13px;
        color: var(--txt); background: var(--afims-surface, #FFFFFF); font-family: var(--font); box-sizing: border-box; transition: border-color .15s, box-shadow .15s; }
    .nha-root input.tf-doc-link:focus { outline: none; border-color: var(--afims-heading-fill, #000E3E); box-shadow: 0 0 0 3px rgba(15,32,69,.1); }

    /* ── Part 2 (only where the host sets $tfSteps): Part 1 General Information → Part 2 Fund Allocation and Assignment ── */
    .nha-root .tf-stepper { display: none; gap: 10px; margin: 0 0 18px; }
    .nha-root .tf-steppill { display: flex; align-items: center; gap: 10px; flex: 1; padding: 9px 14px; text-align: left; cursor: pointer;
        border: 1.5px solid var(--afims-border, #E4ECF2); border-radius: 10px; background: var(--afims-surface, #FFFFFF);
        font-family: inherit; font-size: 12.5px; font-weight: 600; color: var(--afims-text-muted, #62657E); }
    .nha-root .tf-steppill b { display: inline-flex; align-items: center; justify-content: center; flex-shrink: 0; width: 22px; height: 22px; border-radius: 50%;
        background: var(--afims-border, #E4ECF2); color: var(--afims-text, #1A1B21); font-size: 12px; }
    .nha-root .tf-steppill.active { border-color: var(--afims-heading-fill, #000E3E); color: var(--afims-heading, #000E3E); }
    .nha-root .tf-steppill.active b { background: var(--afims-heading-fill, #000E3E); color: #fff; }
    .nha-root .tf-steppill.done b { background: #16A34A; color: #fff; }
    .nha-root #tf-body.tf-steps .tf-stepper { display: flex; }
    .nha-root #tf-part2 { display: none; }
    .nha-root #tf-body.tf-step2 #tf-part2 { display: block; }
    .nha-root #tf-body.tf-step2 .tf-p1 { display: none !important; }                    /* on Part 2, Part 1 steps aside … */
    .nha-root #tf-body.tf-steps:not(.tf-step2) .tf-p2only { display: none !important; }  /* … and on Part 1 the Supporting Documents wait for Part 2 */

    /* Part 2 — the summary strip and one card per project */
    .nha-root .tf-alloc-sum { display: grid; grid-template-columns: repeat(auto-fit, minmax(150px, 1fr)); gap: 10px; margin: 0 0 14px; }
    .nha-root .tf-alloc-stat { padding: 9px 14px; border: 1px solid var(--afims-border, #E4ECF2); border-radius: 10px; background: var(--afims-surface, #FFFFFF); }
    .nha-root .tf-alloc-stat span { display: block; font-size: 10.5px; letter-spacing: .05em; text-transform: uppercase; color: var(--afims-text-muted, #62657E); }
    .nha-root .tf-alloc-stat strong { font-size: 15.5px; font-variant-numeric: tabular-nums; color: var(--afims-heading, #000E3E); overflow-wrap: anywhere; }
    .nha-root .tf-alloc-stat.bad strong { color: var(--afims-danger, #DC3545); }
    .nha-root .tf-alloc-card { margin: 0 0 12px; padding: 12px 14px 10px; border: 1.5px solid var(--afims-border, #E4ECF2); border-radius: 12px; background: var(--afims-surface, #FFFFFF); }
    .nha-root .tf-alloc-card.tf-over { border-color: var(--afims-danger, #DC3545); }
    .nha-root .tf-alloc-hd { display: flex; align-items: center; justify-content: space-between; margin: 0 0 10px; font-size: 11.5px; font-weight: 700; letter-spacing: .05em;
        text-transform: uppercase; color: var(--afims-heading, #000E3E); }
    .nha-root .tf-alloc-rm { border: none; background: none; cursor: pointer; padding: 0 4px; font-size: 20px; line-height: 1; color: #A9AAB8; }
    .nha-root .tf-alloc-rm:hover { color: var(--afims-danger, #DC3545); }
    .nha-root .tf-alloc-grid { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 12px; }
    .nha-root .tf-alloc-grid .nha-fg { margin-bottom: 0; }
    .nha-root .tf-alloc-grid input[readonly] { background: var(--afims-surface-subtle, #F4F7FA); }
    .nha-root .tf-alloc-note { min-height: 16px; margin-top: 6px; font-size: 11.5px; color: var(--afims-text-muted, #62657E); }
    .nha-root .tf-alloc-note.bad { color: var(--afims-danger, #DC3545); }
    .nha-root .tf-alloc-note.hint { color: #92400E; }
    .nha-ss-dropdown .tf-opt-sub { font-size: 11px; color: var(--afims-text-disabled, #A9AAB8); }
    @media (max-width: 760px) { .nha-root .tf-alloc-grid { grid-template-columns: 1fr 1fr; } }

    /* ── Info card ──────────────────────────────────────────── */
    .nha-root .tf-info { display: flex; gap: 10px; margin-top: 18px; padding: 12px 14px; border-radius: 8px;
        background: var(--afims-primary-soft, #E6EBF6); font-size: 12px; color: var(--afims-text, #1A1B21); }
    .nha-root .tf-info svg { width: 18px; height: 18px; flex-shrink: 0; margin-top: 1px; color: var(--afims-primary, #0035A9); }
    .nha-root .tf-info p { margin: 0 0 4px; font-weight: 700; }
    .nha-root .tf-info ul { margin: 0; padding-left: 18px; }
</style>

<!-- The wrapper makes the shared .nha-overlay / .nha-modal rules (scoped to .nha-root) apply wherever this
     form is included; padding/background are neutralised so it takes no space. -->
<div class="nha-root" style="padding:0;background:none;">
<div id="tf-overlay" class="nha-overlay no-print">
    <form id="tf-form" class="nha-modal tf-modal u-modal-lg" novalidate autocomplete="off">
        <div class="nha-modal-hdr">
            <h3 class="nha-modal-title" id="tf-title">Trust Fund — New Entry</h3>
            <button type="button" class="nha-modal-close" id="tf-close" aria-label="Close">&times;</button>
        </div>

        <div class="nha-modal-body" id="tf-body">
            <div id="tf-err" class="tf-err" role="alert"></div>

            <!-- the two steps (a $tfSteps host: applySteps shows them) -->
            <div class="tf-stepper" id="tf-stepper">
                <button type="button" class="tf-steppill active" id="tf-pill1"><b>1</b>General Information</button>
                <button type="button" class="tf-steppill" id="tf-pill2"><b>2</b>Fund Allocation and Assignment</button>
            </div>

            <!-- ── Part 1 — General Information (the funding agreement) ─────── -->
            <div class="tf-sec tf-p1">
                <h4 class="tf-sec-hd">Part 1 — General Information</h4>

                <div class="nha-fg-row">
                    <div class="nha-fg">
                        <label for="tf-ref">Reference ID <span class="nha-req">*</span></label>
                        <input type="text" id="tf-ref" maxlength="225" autocomplete="off" placeholder="Type the Reference ID">
                        <span class="tf-hint" id="tf-ref-hint">Type it in — it must not be used by another record</span>
                    </div>
                    <div class="nha-fg">
                        <label for="tf-year">Fiscal Year <span class="nha-req">*</span></label>
                        <input type="text" id="tf-year" inputmode="numeric" maxlength="4" autocomplete="off" placeholder="e.g. 2026">
                    </div>
                </div>

                <div class="nha-fg-row">
                    <div class="nha-fg" id="tf-source-group">
                        <label for="tf-source">Fund Source <span class="nha-req">*</span></label>
                        <select id="tf-source"></select>
                        <span class="tf-hint" id="tf-source-hint"></span>
                    </div>
                    <div class="nha-fg" id="tf-agency-group">
                        <label for="tf-agency">Funding Agency <span class="nha-req">*</span></label>
                        <input type="text" id="tf-agency" maxlength="200" placeholder="Search agency, or type a new one…">
                        <input type="hidden" id="tf-agency-name" value="">
                        <span class="tf-hint" id="tf-agency-hint"></span>
                    </div>
                </div>

                <!-- The Funding Agency's bank account — read-only, follows the agency (syncBank); saved as bank_account_id -->
                <div class="nha-fg-row" id="tf-bank-row">
                    <div class="nha-fg" id="tf-bank-group">
                        <label for="tf-bank">Bank Account</label>
                        <input type="text" id="tf-bank" readonly tabindex="-1" placeholder="Fills in from the Funding Agency" autocomplete="off">
                        <input type="hidden" id="tf-bank-id" value="">
                        <span class="tf-hint" id="tf-bank-hint"></span>
                    </div>
                </div>

                <!-- shown only for Fund Source "Other External Funds": the name of that external fund — picked, or typed to add a new one -->
                <div class="nha-fg-row" id="tf-extfund-row" hidden>
                    <div class="nha-fg">
                        <label for="tf-extfund">Name of External Fund <span class="nha-req">*</span></label>
                        <input type="text" id="tf-extfund" maxlength="200" placeholder="Search external funds, or type a new one…">
                        <input type="hidden" id="tf-extfund-name" value="">
                        <span class="tf-hint" id="tf-extfund-hint"></span>
                    </div>
                </div>

                <div class="nha-fg-row">
                    <div class="nha-fg">
                        <label for="tf-authority">Type of Funding Authority <span class="nha-req">*</span></label>
                        <select id="tf-authority"></select>
                    </div>
                    <div class="nha-fg">
                        <label for="tf-docref">Document Reference No. <span class="nha-req">*</span></label>
                        <input type="text" id="tf-docref" maxlength="225" placeholder="Reference no. of the MOA / agreement">
                    </div>
                </div>

                <div class="nha-fg-row">
                    <div class="nha-fg">
                        <label for="tf-agreed">Date of Agreement <span class="nha-req">*</span></label>
                        <input type="date" id="tf-agreed">
                    </div>
                    <div class="nha-fg">
                        <label for="tf-liq">Subject to Liquidation</label>
                        <label class="tf-check" id="tf-liq-box" for="tf-liq"><input type="checkbox" id="tf-liq"> Yes — this fund must be liquidated</label>
                    </div>
                </div>

                <div class="nha-fg-row">
                    <div class="nha-fg" style="margin-bottom:0;">
                        <label for="tf-amount">Approved Funding Amount <span class="nha-req">*</span></label>
                        <div class="tf-money"><span>&#8369;</span><input type="text" inputmode="decimal" id="tf-amount" placeholder="0.00"></div>
                        <span class="tf-hint">The amount the funding agreement approves</span>
                    </div>
                    <div class="nha-fg" id="tf-liqdate-fg" style="margin-bottom:0;" hidden>
                        <label for="tf-liqdate">Liquidation Deadline <span class="nha-req">*</span></label>
                        <input type="date" id="tf-liqdate">
                    </div>
                </div>
            </div>

            <!-- ── Remarks ──────────────────────────────────────────── -->
            <div class="tf-sec tf-p1">
                <h4 class="tf-sec-hd">Remarks</h4>
                <div class="nha-fg" style="margin-bottom:0;">
                    <label for="tf-remarks">Remarks / Notes</label>
                    <textarea id="tf-remarks" rows="3" placeholder="Optional free-form notes about this entry…"></textarea>
                </div>
            </div>

            <!-- ── Part 2: Fund Allocation and Assignment (a $tfSteps host — applySteps shows it on step 2) ──────── -->
            <div class="tf-sec" id="tf-part2">
                <h4 class="tf-sec-hd">Part 2 — Fund Allocation and Assignment</h4>
                <div class="tf-alloc-sum" id="tf-alloc-sum"></div>
                <div id="tf-alloc-list"></div>
                <button type="button" class="nha-btn nha-btn-ghost nha-btn-sm" id="tf-alloc-add">
                    <svg width="14" height="14" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4v16m8-8H4"/></svg>
                    Add another project
                </button>
                <span class="tf-hint" style="margin-top:8px;" id="tf-alloc-hint"></span>
            </div>

            <!-- ── Supporting Documents (with Part 2 on a $tfSteps host) ─────────────────────────────── -->
            <div class="tf-sec tf-p2only" id="tf-sec-docs">
                <h4 class="tf-sec-hd">Supporting Documents</h4>
                <span class="tf-hint" style="margin:0 0 12px;">The signed MOA / agreement and any other papers. Drag a file onto a row or click it to upload. The document name is taken from the file.</span>
                <div id="tf-docs"></div>
                <button type="button" class="nha-btn nha-btn-ghost nha-btn-sm" id="tf-doc-add">
                    <svg width="14" height="14" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4v16m8-8H4"/></svg>
                    Add Document
                </button>
            </div>

            <div class="tf-info tf-p1">
                <svg fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                <div>
                    <p id="tf-info-title">Process Reminders</p>
                    <ul id="tf-info-list"></ul>
                </div>
            </div>
        </div>

        <div class="nha-modal-foot">
            <button type="button" class="nha-btn nha-btn-ghost" id="tf-back" style="display:none;margin-right:auto;">&larr; Back</button>
            <button type="button" class="nha-btn nha-btn-ghost" id="tf-cancel">Cancel</button>
            <button type="button" class="nha-btn nha-btn-primary" id="tf-next" style="display:none;">Next &rarr;</button>
            <button type="submit" class="nha-btn nha-btn-primary" id="tf-save">Save Trust Fund</button>
        </div>
    </form>
</div>
</div><!-- /.nha-root (modal wrapper) -->

<script>
(function () {
    'use strict';

    const API = <?= json_encode($apiBase) ?>;
    const U = {
        read:     id => API + '/fund_tracking/read/' + encodeURIComponent(id),
        add:      API + '/fund_tracking/add',
        update:   id => API + '/fund_tracking/update/' + encodeURIComponent(id),
        types:    API + '/fund-tracking-type/all',
        agencies: API + '/agency/all',
        agencyAdd: API + '/agency/add',
        banks:    API + '/bank-management/all',                 // every bank account — the Bank Account box names the one an agency has (syncBank)
        externalFunds: API + '/fund_tracking/external-funds',   // the external funds entered so far (names) — the "Name of External Fund" list
        upload:   API + '/upload/file',                         // one file → object storage; returns its key as `link`
        multi:    API + '/upload/multi-upload',                 // groups document rows (document_name + link) under a new multiple_node_id
        projects: API + '/project/all',                         // Part 2: the projects a fund can be assigned to (each carries its Program and Sub-Program)
        budgets:  API + '/fund_tracking/project-budgets',       // Part 2: a project's COB Approved Budget for a fiscal year (loadBudgets)
        held:     API + '/fund_tracking/projects-held',         // Part 2: the projects that already belong to ANOTHER SARO / Trust Fund / NDRRMC record — the pickers leave them out (loadHeld)
    };
    const MAX_BYTES = 25 * 1024 * 1024;                         // a larger file is given as a link instead
    const STEPS = <?= json_encode($_tf_steps) ?>;               // true → the form is two steps (General Information, Fund Allocation and Assignment), then Save

    const $ = id => document.getElementById(id);
    const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
    // Escaped text with the first case-insensitive match of q wrapped in <mark>
    const hl = (text, q) => {
        text = String(text ?? '');
        const i = q ? text.toLowerCase().indexOf(q.toLowerCase()) : -1;
        return i < 0 ? esc(text) : esc(text.slice(0, i)) + '<mark>' + esc(text.slice(i, i + q.length)) + '</mark>' + esc(text.slice(i + q.length));
    };
    // The tracking type of a Trust Fund is spelled "TRUST FUND" in the master list ("TRUST" / "TRUST_FUND" in older data)
    const isTrustCode = code => ['TRUST', 'TRUST FUND'].includes(String(code || '').trim().toUpperCase().replace(/[\s_]+/g, ' '));

    // The two kinds of record this form saves. `reminders` fill the card at the foot of the form.
    const KINDS = {
        TRUST: {
            label: 'Trust Fund', noun: 'trust fund', saved: 'Trust fund', type: 'TRUST FUND',
            agencyHint: 'Select the agency or LGU that downloaded / released the trust fund — or type its name to add it',
            sourceHint: '',
            reminders: [
                'Trust Fund entries record funds received by NHA from an agency or LGU under a MOA or another funding agreement',
                'Everything under Part 1 is required except Remarks; the Liquidation Deadline is asked for only when the fund is subject to liquidation. The date the entry itself is recorded is the day it is created',
                'Choose <strong>Other External Funds</strong> as the Fund Source to name the outside fund: pick one entered before, or type a new name to add it',
                'Attach the signed MOA / agreement and other papers under Supporting Documents (optional) — upload a file, or paste a link for one over 25MB',
                'The Approved Funding Amount is what the agreement approves — what has actually been received is recorded as Official Receipts (ORs) under it',
                'ORs are not entered here: once the fund is saved, use the <strong>+</strong> beside its OR Total on the register — it opens the OR form with this trust fund already picked, and the OR shows under it',
                'A trust fund cannot be deleted while ORs are still linked to it',
            ],
        },
        NDRRMC: {
            label: 'NDRRMC', noun: 'NDRRMC record', saved: 'NDRRMC record', type: 'NDRRMC',
            agencyHint: 'Fixed for an NDRRMC record',
            sourceHint: 'Fixed for an NDRRMC record',
            reminders: [
                'NDRRMC entries record funds received by NHA from the National Disaster Risk Reduction and Management Council under a funding agreement — they are not SAROs',
                'Everything under Part 1 is required except Remarks; the Liquidation Deadline is asked for only when the fund is subject to liquidation. The date the entry itself is recorded is the day it is created',
                'The Approved Funding Amount is what the agreement approves',
                'Attach the signed agreement and other papers under Supporting Documents (optional) — upload a file, or paste a link for one over 25MB',
                'What has actually been received is recorded as Official Receipts (ORs) under it — ORs are not entered here: once the record is saved, use the <strong>+</strong> beside its OR Received amount on the register, which opens the OR form with this NDRRMC record already picked',
                'An NDRRMC record cannot be deleted while ORs are still linked to it',
            ],
        },
    };
    // an NDRRMC record's tracking type is spelled "NDRRMC"; returns 'TRUST' | 'NDRRMC' | null for a tracking type code
    const kindOfCode = code => (isTrustCode(code) ? 'TRUST' : String(code || '').trim().toUpperCase() === 'NDRRMC' ? 'NDRRMC' : null);
    // the extra reminder of a $tfSteps host (Part 2)
    const PART2_REMINDER = k => 'Part 2 assigns the ' + k.noun + ' to the projects it funds — at least one project is needed to save it';

    // Part 1's two pick-lists (value saved → what is shown); the API checks the same codes (FundTrackingServices::FUND_SOURCES / FUNDING_AUTHORITY_TYPES)
    const FUND_SOURCES = [['TF_NGA', 'TF - NGA'], ['TF_LGU', 'TF - LGU'], ['NDRRMC', 'NDRRMC'], ['OTHER_EXTERNAL', 'Other External Funds']];
    const AUTHORITY_TYPES = [['MOA', 'MOA'], ['FUND_TRANSFER_AGREEMENT', 'Fund Transfer Agreement'], ['GRANT_AGREEMENT', 'Grant Agreement'], ['OTHERS', 'Others']];

    const S = {
        editId: null,
        kind: 'TRUST',       // what is being entered / edited: a key of KINDS
        saving: false,
        opening: false,
        loaded: {},          // which lookups have been read
        typeIds: {},         // fims.fund_tracking_type id of each kind's tracking type { TRUST, NDRRMC } — an NDRRMC one only once migration 88 has run
        agencies: [],        // the agencies offered in the list (active ones) [{name}]
        agencyNames: new Map(),  // EVERY agency name (inactive too), lower-cased → its exact spelling: decides "already exists?"
        origAgency: '',      // the agency text of the record being edited — kept as it is, never re-created
        agencyBank: new Map(),   // EVERY agency's name (lower-cased) → its fims.agency.bank_account_id ('' when it has none)
        banks: [],           // the bank accounts [{ bank_account_id, account_number, account_name, bank_name, account_type }] — names the account shown in the Bank Account box
        bank: { id: '', pinned: false, saved: null },   // the account on the form; pinned = an edited record's own saved account (saved = its details), kept until the agency is changed
        extFunds: [],        // the external funds entered so far (names, A–Z) — what the Name of External Fund box offers
        extNames: new Map(), // the same names, lower-cased → exact spelling: decides "already on the list?"
        origExtFund: '',     // the external fund name of the record being edited
        docSeq: 0,           // numbers the document rows
        docsDirty: false,    // supporting documents were added / removed / replaced since the form opened
        ref: { saved: '' },    // the Reference ID the record had when it was opened (it is sent only when the user changes it)
        // Part 2 (STEPS only)
        step: 1,             // 1 = General Information, 2 = Fund Allocation and Assignment
        projects: null,      // every project (GET /project/all), once read
        projectsPromise: null, projectsErr: '',
        held: null,          // Map project_code → { reference_id, … } of the projects another fund record (SARO, Trust Fund or NDRRMC) has (GET /fund_tracking/projects-held), read on every open; null until then
        budgets: null,       // { project_code: COB Approved Budget } for the Fiscal Year on the form; null = not known (loadBudgets)
        budgetFy: '', budgetsPromise: null, budgetErr: '',
        allocs: [],          // the project cards on Part 2
        allocSeq: 0,
        allocDirty: false,   // a card was added / removed / changed since the form opened
    };

    // An agency name as the user typed it, cleaned up: trimmed, inner runs of spaces collapsed
    const normName = s => String(s ?? '').trim().replace(/\s+/g, ' ');
    const nameKey = s => normName(s).toLowerCase();

    /* ── HTTP ─────────────────────────────────────────────────────
       Resolves with the parsed body on { success: true }; otherwise throws the server's message. */
    async function api(url, opts = {}) {
        const headers = typeof opts.body === 'string' ? { 'Content-Type': 'application/json' } : {};
        const res = await fetch(url, { credentials: 'same-origin', ...opts, headers: { ...headers, ...(opts.headers || {}) } });
        let json = null;
        try { json = await res.json(); } catch (_) { /* not JSON */ }
        if (!res.ok || !json || json.success === false) {
            const err = new Error((json && (json.message || json.error)) || ('HTTP ' + res.status));
            err.data = json;
            throw err;
        }
        return json;
    }

    function toast(msg, type = 'info') {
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
        const span = document.createElement('span');
        span.style.flex = '1';
        span.textContent = msg;
        const x = document.createElement('button');
        x.type = 'button';
        x.innerHTML = '&times;';
        x.style.cssText = 'border:none;background:none;cursor:pointer;color:#A9AAB8;font-size:18px;line-height:1;padding:0 2px;flex-shrink:0';
        x.addEventListener('click', () => t.remove());
        t.append(span, x);
        wrap.appendChild(t);
        setTimeout(() => t.remove(), 5000);
    }

    function showErr(msg) {
        const el = $('tf-err');
        el.textContent = msg || '';
        el.style.display = msg ? 'block' : 'none';
        if (msg) $('tf-body').scrollTop = 0;
    }

    /* ── Money input: comma-separated while typing, 2dp on blur ── */
    const parseMoney = str => parseFloat(String(str ?? '').replace(/,/g, ''));
    const fmtMoney = v => Number(v).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });

    function fmtMoneyTyping(str) {
        const s = String(str).replace(/[^\d.]/g, '');
        const dot = s.indexOf('.');
        let intPart = dot === -1 ? s : s.slice(0, dot);
        const dec = dot === -1 ? null : s.slice(dot + 1).replace(/\./g, '').slice(0, 2);
        intPart = intPart.replace(/^0+(?=\d)/, '').replace(/\B(?=(\d{3})+(?!\d))/g, ',');
        return dec === null ? intPart : (intPart || '0') + '.' + dec;
    }

    function wireMoneyInput(input) {
        input.addEventListener('input', () => {
            const before = input.value;
            const caret = input.selectionStart;
            const sig = before.slice(0, caret).replace(/[^\d.]/g, '').length;   // digits/dots left of the caret
            const formatted = fmtMoneyTyping(before);
            if (formatted === before) return;
            input.value = formatted;
            let pos = 0, seen = 0;
            while (pos < formatted.length && seen < sig) { if (/[\d.]/.test(formatted.charAt(pos))) seen++; pos++; }
            input.setSelectionRange(pos, pos);
        });
        input.addEventListener('blur', () => {
            if (input.value === '') return;
            const v = parseMoney(input.value);
            if (!isNaN(v)) input.value = fmtMoney(v);
        });
    }

    /* ── Searchable combobox ──────────────────────────────────────
       A text box + hidden value + a dropdown (the shared .nha-ss-dropdown look, positioned `fixed` from the box so the
       modal's scrolling never clips it and it floats above the overlay). The lists are loaded once, so it filters in memory.
         items() → the options     match(item) → the text a typed query is looked for in
         key / label → the saved value / the text kept in the box once picked     render(item, q) → option html
         onChange(item) → (optional) called when the USER changes the value: picks one (the item), or empties it (null).
         empty → the text of an empty list (a string, or a function that returns it)     onFocus() → (optional) called when the box gets focus
       destroy() takes the box and its listeners away (a Part 2 project card that is removed); redraw() re-draws an open list (its items arrived late). */
    function makeCombo(cfg) {
        const el = x => (typeof x === 'string' ? $(x) : x);      // input / hidden are element ids or the elements themselves
        const input = el(cfg.input), hidden = el(cfg.hidden);
        const box = document.createElement('div');
        box.className = 'nha-ss-dropdown';
        box.style.fontFamily = "'IBM Plex Sans', sans-serif";   // it lives on <body>, outside .nha-root, so it doesn't inherit the page font
        document.body.appendChild(box);
        let list = [], atFocus = '';   // atFocus: the value when the box got focus

        const position = () => {
            const r = input.getBoundingClientRect();
            Object.assign(box.style, { position: 'fixed', left: r.left + 'px', top: (r.bottom + 2) + 'px', width: Math.max(r.width, 280) + 'px' });
        };
        const hide = () => { box.style.display = 'none'; };
        const show = html => { box.innerHTML = html; position(); box.style.display = 'block'; };
        const note = text => show(`<div class="nha-ss-empty">${esc(typeof text === 'function' ? text() : text)}</div>`);

        function refresh(q) {
            let items = cfg.items();
            if (q) { const ql = q.toLowerCase(); items = items.filter(it => cfg.match(it).toLowerCase().includes(ql)); }
            list = items.slice(0, 60);
            // a creatable combo (cfg.creatable) ends the list with "Add “…”" when what is typed is not an existing item
            const name = cfg.creatable ? normName(q) : '';
            if (name && !cfg.creatable.known(name)) list.push({ name, __new: true });
            if (!list.length) return note(q ? cfg.noMatch : cfg.empty);
            show(list.map((it, i) => it.__new
                ? `<div class="nha-ss-opt tf-opt-new" data-i="${i}">${cfg.creatable.renderNew(it.name)}</div>`
                : `<div class="nha-ss-opt" data-i="${i}">${cfg.render(it, q)}</div>`).join(''));
        }

        function pick(item) {
            hidden.value = cfg.key(item);
            input.value = cfg.label(item);
            input.classList.add('tf-has-value');
            hide();
            atFocus = hidden.value;
            if (cfg.onChange) cfg.onChange(item);
        }

        input.addEventListener('input', () => {
            hidden.value = '';
            input.classList.remove('tf-has-value');
            refresh(input.value.trim());
        });
        // a picked item leaves its label in the box, which is not a search term — show the full list instead
        input.addEventListener('focus', () => { atFocus = hidden.value; if (cfg.onFocus) cfg.onFocus(); refresh(hidden.value ? '' : input.value.trim()); });
        // A creatable combo lets the user USE a name that is not in the list: whatever is typed (cleaned up) is committed as the
        // value — an existing item in any letter case becomes that item's own spelling. Done when the box loses focus, on Enter,
        // and by the form on Save (commit()), so a name typed and left in the box is never lost. Returns whether it committed.
        function commit() {
            if (!cfg.creatable || hidden.value) return false;
            const name = normName(input.value);
            if (!name) return false;
            hidden.value = cfg.creatable.known(name) || name;
            input.value = hidden.value;
            input.classList.add('tf-has-value');
            return true;
        }
        // what is settled when the user leaves the box (or presses Enter)
        function settle() {
            commit();
            if (!hidden.value) { input.value = ''; input.classList.remove('tf-has-value'); }   // nothing picked → nothing kept
            if (hidden.value !== atFocus) { atFocus = hidden.value; if (cfg.onChange) cfg.onChange(null); }   // the user changed / emptied it (a creatable combo ignores the argument)
        }

        input.addEventListener('blur', () => { commit(); setTimeout(() => { hide(); settle(); }, 150); });   // commit now: a click on Save follows at once
        input.addEventListener('keydown', e => { if (e.key === 'Enter' && cfg.creatable) { e.preventDefault(); settle(); hide(); } });
        box.addEventListener('mousedown', e => {
            e.preventDefault();                                  // keep focus on the input (also when the list's scrollbar is grabbed)
            const el = e.target.closest('.nha-ss-opt');
            if (!el) return;
            pick(list[Number(el.dataset.i)]);
        });
        const reposition = () => { if (box.style.display === 'block') position(); };
        window.addEventListener('scroll', reposition, true);
        window.addEventListener('resize', reposition);

        return {
            destroy() { window.removeEventListener('scroll', reposition, true); window.removeEventListener('resize', reposition); box.remove(); },
            redraw() { if (box.style.display === 'block') refresh(hidden.value ? '' : input.value.trim()); },
            set(key, label) { hidden.value = key; input.value = label; input.classList.add('tf-has-value'); },
            reset() { hidden.value = ''; input.value = ''; input.classList.remove('tf-has-value'); hide(); },
            hide,
            commit,
            value: () => hidden.value,
        };
    }

    /* ── Lookups (read once; a failed one is retried the next time the form opens) ── */
    const LOOKUPS = {
        types: {
            label: 'tracking types', url: U.types,
            apply(rows) {
                S.typeIds = {};
                for (const r of rows) {
                    const k = r.deleted_at ? null : kindOfCode(r.fund_tracking_code);
                    if (k && !S.typeIds[k]) S.typeIds[k] = Number(r.fund_tracking_type_id);
                }
            },
        },
        // the bank accounts the Bank Account box can name (the agency's own account is only an id)
        banks: {
            label: 'bank accounts', url: U.banks,
            apply(rows) { S.banks = rows.filter(b => String(b.account_number || '').trim() !== ''); },
        },
        agencies: {
            label: 'agencies', url: U.agencies,
            apply(rows) {
                // each agency's bank account (an id, '' for none) — every agency, inactive too, like the name index below
                S.agencyBank = new Map(rows.filter(a => nameKey(a.name) !== '').map(a => [nameKey(a.name), a.bank_account_id ? String(a.bank_account_id) : '']));
                // the list offers the active agencies; the name index holds ALL of them, because fims.agency.name is unique —
                // an inactive agency's name can't be added again, it is simply used
                S.agencyNames = new Map(rows.filter(a => nameKey(a.name) !== '').map(a => [nameKey(a.name), String(a.name)]));
                S.agencies = rows
                    .filter(a => a.is_active !== false && String(a.name || '').trim() !== '')
                    .sort((a, b) => String(a.name).localeCompare(String(b.name)));
            },
        },
    };

    // an agency just added to fims.agency joins the list and the name index at once, without reading them again
    function registerAgency(name) {
        S.agencyNames.set(nameKey(name), name);
        if (!S.agencies.some(a => nameKey(a.name) === nameKey(name))) {
            S.agencies.push({ name, is_active: true });
            S.agencies.sort((a, b) => String(a.name).localeCompare(String(b.name)));
        }
    }

    /* ── The Agency field creates an agency that is not there yet ─────
       isNewAgency(): the agency in the field is not in fims.agency (and is not simply the text the record being edited already
       carries). ensureAgency(name) is what Save calls first: an agency that exists is used with its own spelling; a new one is
       added with POST /agency/add. If that is refused because someone added the same name a moment ago, the list is read again
       and that agency is used; only if it still isn't there does the save stop, with the reason. */
    function isNewAgency() {
        const name = $('tf-agency-name').value;
        return name !== '' && !S.agencyNames.has(nameKey(name)) && nameKey(name) !== nameKey(S.origAgency);
    }

    /* ── The Bank Account box ───────────────────────────────────────
       Read-only. It shows the bank account of the Funding Agency in the box above (fims.agency.bank_account_id, set on the Funding Agency page) and is what the record saves as
       bank_account_id. S.bank.pinned: an edited record that was saved WITH an account shows that one (whatever the agency has now) until the user changes the agency. */
    const bankTypeName = { CURRENT: 'Current', SAVINGS: 'Savings', NON_DRAWING_SAVINGS: 'Non-Drawing Savings', TIME_DEPOSIT: 'Time Deposit', TRUST: 'Trust' };
    const bankDesc = b => [String(b.bank_name || '').trim(), bankTypeName[String(b.account_type || '').trim().toUpperCase()] || String(b.account_type || '').trim()].filter(Boolean).join(' · ');
    const bankLabel = b => { const d = bankDesc(b); return String(b.account_number || '').trim() + (d ? ' — ' + d : ''); };   // "0012-3456-78 — Land Bank of the Philippines · Savings"
    function syncBank() {
        const name = $('tf-agency-name').value;
        let id = '';
        if (S.bank.pinned) id = String(S.bank.id || '');
        else if (name) id = S.agencyBank.get(nameKey(name)) || '';
        S.bank.id = id;
        // the account's own details: the list first, else (a pinned record) what the record came with; an id that is on neither is shown as a number
        const hit = id ? (S.banks.find(b => String(b.bank_account_id) === id) || (S.bank.pinned && S.bank.saved && String(S.bank.saved.bank_account_id) === id ? S.bank.saved : null)) : null;
        $('tf-bank-id').value = id;
        $('tf-bank').value = id ? (hit ? bankLabel(hit) : 'Bank account #' + id) : '';
        $('tf-bank-hint').textContent = id
            ? (S.bank.pinned ? 'The bank account saved with this record — pick the agency again to take its current one' : 'The bank account of the Funding Agency')
            : !name ? 'Fills in when a Funding Agency is picked'
            : S.agencyNames.has(nameKey(name)) ? 'This agency has no bank account yet — set one on the Funding Agency page'
            : 'A new agency has no bank account yet — set one on the Funding Agency page';
    }
    // the user picked, typed or emptied the agency: the box follows the new agency (an edited record's own saved account is let go)
    function agencyChanged() {
        S.bank.pinned = false;
        syncAgencyHint();
        syncBank();
    }

    function syncAgencyHint() {
        $('tf-agency-hint').innerHTML = isNewAgency()
            ? '<span class="tf-new-note">New agency</span> — “' + esc($('tf-agency-name').value) + '” will be added to the agency list when you save'
            : KINDS[S.kind].agencyHint;
    }

    async function ensureAgency(name) {
        name = normName(name);
        const known = S.agencyNames.get(nameKey(name));
        if (known) return { name: known, created: false };
        if (nameKey(name) === nameKey(S.origAgency)) return { name, created: false };   // the record's own, untouched agency text

        try {
            await api(U.agencyAdd, { method: 'POST', body: JSON.stringify({ name, is_active: true }) });
        } catch (e) {
            let again = null;
            try { again = (await api(U.agencies)).data || []; } catch (_) { /* fall through to the error below */ }
            const found = again && again.find(a => nameKey(a.name) === nameKey(name));
            if (!found) throw new Error('The agency “' + name + '” could not be added: ' + e.message);
            LOOKUPS.agencies.apply(again);                    // someone else added it: take their spelling and refresh the list
            return { name: String(found.name), created: false };
        }
        registerAgency(name);
        return { name, created: true };
    }

    /* ── The Name of External Fund field (Fund Source "Other External Funds") ─────
       There is no table of external funds: the list is the distinct names already on saved records (GET /fund_tracking/external-funds), so a
       name nobody has used is a NEW external fund and exists once a record carrying it is saved. A name that matches one on the list in any
       letter case takes that one's spelling, so "jica" and "JICA" never become two funds. The list is a convenience — if it cannot be read, a name can still be typed. */
    function isNewExtFund() {
        const name = $('tf-extfund-name').value;
        return name !== '' && !S.extNames.has(nameKey(name)) && nameKey(name) !== nameKey(S.origExtFund);
    }

    function syncExtFundHint() {
        $('tf-extfund-hint').innerHTML = isNewExtFund()
            ? '<span class="tf-new-note">New external fund</span> — “' + esc($('tf-extfund-name').value) + '” will be added to the list when you save'
            : 'Pick an external fund entered before — or type its name to add a new one';
    }

    function setExtFunds(names) {
        S.extFunds = [...new Map(names.map(normName).filter(Boolean).map(n => [nameKey(n), n])).values()]
            .sort((a, b) => a.localeCompare(b));
        S.extNames = new Map(S.extFunds.map(n => [nameKey(n), n]));
    }

    async function loadExternalFunds() {
        try { setExtFunds((await api(U.externalFunds)).data || []); } catch (_) { /* keep what is known; a name can still be typed */ }
        syncExtFundHint();
    }

    async function ensureLookups() {
        const pending = Object.keys(LOOKUPS).filter(k => !S.loaded[k]);
        const results = await Promise.allSettled(pending.map(k => api(LOOKUPS[k].url)));
        const failed = [];
        results.forEach((r, i) => {
            const k = pending[i];
            if (r.status === 'fulfilled') { LOOKUPS[k].apply(r.value.data || []); S.loaded[k] = true; }
            else failed.push(`${LOOKUPS[k].label} (${r.reason.message})`);
        });
        if (failed.length) showErr('Could not load ' + failed.join(', ') + '. Close and reopen this form to try again.');
        else showMissingType();
    }

    // The kind being entered has no tracking type in the master list: say so (an NDRRMC one is added by migration 88)
    function showMissingType() {
        if (S.typeIds[S.kind]) return false;
        const k = KINDS[S.kind];
        showErr(`There is no "${k.label}" tracking type, so ${/^[aeiou]/i.test(k.noun) ? 'an' : 'a'} ${k.noun} cannot be saved yet. `
            + (S.kind === 'NDRRMC' ? 'Run the migration "88 - fund_tracking_type_add_ndrrmc.sql" first.' : 'Add it under Fund Tracking Types first.'));
        return true;
    }

    /* ── Pickers ────────────────────────────────────────────────── */
    const agencyCombo = makeCombo({
        input: 'tf-agency', hidden: 'tf-agency-name',
        items: () => S.agencies,
        match: a => a.name,
        key: a => a.name,                                   // the agency's NAME is what is saved
        label: a => a.name,
        render: (a, q) => `<span class="nha-ss-opt-label" style="color:var(--afims-text, #1A1B21);white-space:normal;">${hl(a.name, q)}</span>`,
        empty: 'No agencies yet — type a name to add one', noMatch: 'No matching agencies',
        // typing a name that is not on the list offers "Add “…”" and, once left in the box, uses it as a new agency
        creatable: {
            known: name => S.agencyNames.get(nameKey(name)) || '',
            renderNew: name => `<span class="nha-ss-opt-code">+ New</span><span class="nha-ss-opt-label" style="color:var(--afims-text, #1A1B21);white-space:normal;">Add “${esc(name)}” as a new agency</span>`,
        },
        onChange: agencyChanged,
    });

    // The external fund of an "Other External Funds" record — the same kind of box as the Agency: pick one entered before, or type a new name to add it
    const extFundCombo = makeCombo({
        input: 'tf-extfund', hidden: 'tf-extfund-name',
        items: () => S.extFunds.map(name => ({ name })),
        match: f => f.name,
        key: f => f.name,                                   // the external fund's NAME is what is saved
        label: f => f.name,
        render: (f, q) => `<span class="nha-ss-opt-label" style="color:var(--afims-text, #1A1B21);white-space:normal;">${hl(f.name, q)}</span>`,
        empty: 'No external funds yet — type a name to add one', noMatch: 'No matching external funds',
        creatable: {
            known: name => S.extNames.get(nameKey(name)) || '',
            renderNew: name => `<span class="nha-ss-opt-code">+ New</span><span class="nha-ss-opt-label" style="color:var(--afims-text, #1A1B21);white-space:normal;">Add “${esc(name)}” as a new external fund</span>`,
        },
        onChange: syncExtFundHint,
    });

    /* ── Supporting Documents ───────────────────────────────────────
       The same way the SARO form does it. Files upload one at a time via POST /upload/file (the document name is taken from the file;
       one over 25MB is given as a link instead). The record is saved FIRST and only then are the documents grouped (POST /upload/multi-upload
       → a new multiple_node_id, PATCHed onto the record) — doing it the other way round leaves orphaned file rows behind whenever the record
       itself is rejected. Editing a record re-groups its documents only if they changed (docsDirty). A failure to attach is a warning: the record is in. */
    const DZ_ICON = '<svg fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M7 16a4 4 0 01-.88-7.903A5 5 0 1115.9 6H16a5 5 0 011 9.9M12 12v9m0-9l-3 3m3-3l3 3"/></svg>';
    const fmtSize = bytes => (bytes >= 1048576 ? (bytes / 1048576).toFixed(1) + ' MB' : Math.ceil(bytes / 1024) + ' KB');

    function addDocRow(label) {
        const row = document.createElement('div');
        row.className = 'tf-doc-row';
        row.dataset.idx = ++S.docSeq;
        row.innerHTML = `
            <div>
                <label class="tf-doc-label">${esc(label || 'Supporting Document')}</label>
                <div class="tf-dz">
                    <input type="file" accept=".pdf,.doc,.docx,.xls,.xlsx,.jpg,.jpeg,.png">
                    ${DZ_ICON}
                    <p>Drag &amp; drop a file, or click to browse</p>
                    <small>Max 25MB · PDF, DOC, XLS, JPG, PNG</small>
                </div>
                <div class="tf-chip"><span class="tf-chip-name"></span><span class="tf-chip-size"></span><button type="button" class="tf-chip-x">&#10005; Remove</button></div>
                <input type="text" class="tf-doc-link" placeholder="e.g. https://drive.google.com/…">
                <p class="tf-doc-note"></p>
                <input type="hidden" class="tf-doc-name" value="">
            </div>
            <button type="button" class="tf-doc-rm" title="Remove this row" aria-label="Remove this row">
                <svg width="15" height="15" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12"/></svg>
            </button>`;
        $('tf-docs').appendChild(row);
        return row;
    }

    // A document that is already attached (edit): there is no local File to pick again, so the row goes straight to its chip with the stored
    // name / link — which is exactly what getDocs() reads.
    function addExistingDocRow(name, link, viewUrl) {
        const row = addDocRow(name || 'Supporting Document');
        row.querySelector('.tf-doc-name').value = name || '';
        row.querySelector('.tf-doc-link').value = link || '';
        row.querySelector('.tf-dz').style.display = 'none';
        const nameEl = row.querySelector('.tf-chip-name');
        const url = viewUrl || (/^https?:\/\//i.test(link || '') ? link : '');
        if (url) {
            const a = document.createElement('a');
            a.className = 'tf-chip-name';
            a.href = url; a.target = '_blank'; a.rel = 'noopener';
            a.textContent = name || 'Supporting Document';
            nameEl.replaceWith(a);
        } else {
            nameEl.textContent = name || 'Supporting Document';
        }
        row.querySelector('.tf-chip-size').textContent = 'Previously uploaded';
        row.querySelector('.tf-chip').style.display = 'flex';
        return row;
    }

    function docNote(row, message, isError) {
        const n = row.querySelector('.tf-doc-note');
        n.textContent = message || '';
        n.className = 'tf-doc-note' + (isError ? ' error' : '');
        n.style.display = message ? 'block' : 'none';
    }

    async function processFile(row, file) {
        docNote(row, '', false);
        // the document name always comes from the file itself — set up front so it survives an oversize fallback
        row.querySelector('.tf-doc-name').value = file.name.replace(/\.[^./]+$/, '');
        S.docsDirty = true;

        if (file.size > MAX_BYTES) {
            row.querySelector('.tf-dz').style.display = 'none';
            row.querySelector('.tf-chip').style.display = 'none';
            const link = row.querySelector('.tf-doc-link');
            link.style.display = 'block';
            link.focus();
            docNote(row, 'That file is ' + fmtSize(file.size) + ', which is over the 25MB limit. Please provide a link instead.', true);
            return;
        }

        const dz = row.querySelector('.tf-dz');
        dz.classList.add('uploading');
        docNote(row, 'Uploading…', false);
        const fd = new FormData();
        fd.append('file', file);
        try {
            const json = await api(U.upload, { method: 'POST', body: fd });
            row.querySelector('.tf-doc-link').value = json.link;
            row.querySelector('.tf-chip-name').textContent = file.name;
            row.querySelector('.tf-chip-size').textContent = fmtSize(file.size);
            dz.style.display = 'none';
            row.querySelector('.tf-chip').style.display = 'flex';
            docNote(row, '', false);
        } catch (e) {
            docNote(row, e.message || 'Upload failed. Please try again or use a link instead.', true);
        } finally {
            dz.classList.remove('uploading');
        }
    }

    function clearDocFile(row) {
        row.querySelector('.tf-doc-name').value = '';
        row.querySelector('.tf-doc-link').value = '';
        const file = row.querySelector('input[type="file"]');
        if (file) file.value = '';
        row.querySelector('.tf-chip').style.display = 'none';
        row.querySelector('.tf-dz').style.display = 'block';
        docNote(row, '', false);
        S.docsDirty = true;
    }

    const getDocs = () => [...$('tf-docs').querySelectorAll('.tf-doc-row')].map(row => ({
        document_name: row.querySelector('.tf-doc-name').value.trim(),
        link: row.querySelector('.tf-doc-link').value.trim(),
    })).filter(d => d.document_name || d.link);

    // an upload still in flight: saving now would leave the file out
    const docsUploading = () => !!$('tf-docs').querySelector('.tf-dz.uploading');

    // Called only AFTER the record is saved. Non-fatal: the record already exists, so a failure here is a warning.
    async function attachDocs(id) {
        if (!id || !S.docsDirty) return;
        const docs = getDocs();
        try {
            if (docs.length) {
                const up = await api(U.multi, { method: 'POST', body: JSON.stringify({ file_data: docs }) });
                if (up.multiple_node_id) await api(U.update(id), { method: 'PATCH', body: JSON.stringify({ multiple_node_id: up.multiple_node_id }) });
            } else if (S.editId) {
                await api(U.update(id), { method: 'PATCH', body: JSON.stringify({ multiple_node_id: null }) });   // every document was removed
            }
        } catch (e) {
            console.warn('[tf attachDocs]', e);
            toast('The record was saved, but its supporting documents could not be attached: ' + e.message, 'warning');
        }
    }

    // A fund with Part 2: the documents go up BEFORE the save and travel with it as multiple_node_id (see save). Returns undefined (nothing changed), null (they were all removed) or the new node id.
    async function uploadDocs() {
        if (!S.docsDirty) return undefined;
        const docs = getDocs();
        if (!docs.length) return S.editId ? null : undefined;
        try {
            const up = await api(U.multi, { method: 'POST', body: JSON.stringify({ file_data: docs }) });
            return up.multiple_node_id || undefined;
        } catch (e) {
            throw new Error('The supporting documents could not be uploaded: ' + e.message);
        }
    }

    function wireDocs() {
        const list = $('tf-docs');
        list.addEventListener('change', e => {
            if (e.target.matches('input[type="file"]') && e.target.files && e.target.files[0]) processFile(e.target.closest('.tf-doc-row'), e.target.files[0]);
        });
        list.addEventListener('input', e => { if (e.target.matches('.tf-doc-link')) S.docsDirty = true; });
        list.addEventListener('dragover', e => { const dz = e.target.closest('.tf-dz'); if (dz) { e.preventDefault(); dz.classList.add('drag-over'); } });
        list.addEventListener('dragleave', e => { const dz = e.target.closest('.tf-dz'); if (dz) dz.classList.remove('drag-over'); });
        list.addEventListener('drop', e => {
            const dz = e.target.closest('.tf-dz');
            if (!dz) return;
            e.preventDefault();
            dz.classList.remove('drag-over');
            if (e.dataTransfer.files && e.dataTransfer.files[0]) processFile(dz.closest('.tf-doc-row'), e.dataTransfer.files[0]);
        });
        list.addEventListener('click', e => {
            if (e.target.closest('.tf-chip-x')) clearDocFile(e.target.closest('.tf-doc-row'));
            else if (e.target.closest('.tf-doc-rm')) { e.target.closest('.tf-doc-row').remove(); S.docsDirty = true; }
        });
        $('tf-doc-add').addEventListener('click', () => { addDocRow(); S.docsDirty = true; });
    }

    /* ── Part 2: Fund Allocation and Assignment ───────────────────────────────────────────────────────────────────────────────────
       Only where the host sets $tfSteps (STEPS): the form is then two steps — Part 1 General Information (everything above) and Part 2 this: one card per project the
       fund is assigned to — Project (Program and Sub-Program fill in), Approved Budget (the project's Approved Amount on the COB for the fund's fiscal year, read-only:
       GET /fund_tracking/project-budgets) and the Allocated Amount typed in — then the Supporting Documents. It is the SARO form's Part 2 (saro-processing-form.php) for a Trust Fund
       and an NDRRMC record: the same API, the same rules. To save, at least one project is needed, every amount that is given must be within its project's Approved Budget, and
       the projects together within the Approved Funding Amount (checked here as the user types, and again by the API, which is the one that decides). The cards are sent as
       `allocations`. A record that is already saved only sends its cards when they were changed, so editing its wording never asks for Part 2. Each card has its own project picker (makeCombo on its own elements); a card that goes away takes its picker with it. */
    const round2 = n => Math.round(n * 100) / 100;
    const peso = v => '₱ ' + fmtMoney(v);
    const codeName = (code, name) => code + (name ? ' — ' + name : '');
    // A project shows by its NAME only (the code is still what is saved and searched); a project with no name falls back to its code
    const projectLabel = p => p.project_name || p.project_code;
    const amountName = () => 'Approved Funding Amount';

    // every project, read once (a failed read is tried again the next time a project box is focused)
    function loadProjects() {
        if (S.projects) return Promise.resolve(S.projects);
        if (S.projectsPromise) return S.projectsPromise;
        S.projectsErr = '';
        S.projectsPromise = api(U.projects).then(json => {
            S.projects = json.data || [];
            S.allocs.forEach(a => a.combo.redraw());          // a list that was open while they loaded fills in
            return S.projects;
        }).catch(e => {
            S.projectsPromise = null; S.projectsErr = e.message;
            S.allocs.forEach(a => a.combo.redraw());          // …and one that was open says why it stays empty
            throw e;
        });
        return S.projectsPromise;
    }

    // The projects that already belong to ANOTHER fund record — a SARO, a Trust Fund or an NDRRMC record, any of the three: a project belongs to one fund record only, so the Part 2 pickers do not offer them (the API refuses them too, so a
    // list that cannot be read stays empty). Read on every open — for the record being edited, whose own projects are not "held" — and the open pickers redraw when it arrives.
    function loadHeld() {
        const seq = (S.heldSeq = (S.heldSeq || 0) + 1);
        return api(U.held + (S.editId ? '?except_id=' + S.editId : ''))
            .then(json => new Map((json.data || []).map(h => [h.project_code, h])))
            .catch(() => new Map())
            .then(map => { if (seq === S.heldSeq) { S.held = map; S.allocs.forEach(a => a.combo.redraw()); } });
    }

    // The Approved Budget of every project for the Fiscal Year on the form: S.budgets = { project_code: amount }, or null when it is not known (not read yet, or it failed)
    function loadBudgets() {
        const fy = $('tf-year').value.trim();
        if (!/^\d{4}$/.test(fy)) { S.budgets = null; S.budgetFy = ''; S.budgetErr = ''; return Promise.resolve(); }
        if (S.budgetFy === fy && S.budgetsPromise) return S.budgetsPromise;
        S.budgetFy = fy;
        S.budgetErr = '';
        S.budgets = null;
        const mine = fy;
        S.budgetsPromise = api(U.budgets + '?fiscal_year=' + encodeURIComponent(fy))
            .then(json => { if (S.budgetFy === mine) S.budgets = (json.data && json.data.budgets) || {}; })
            .catch(e => { if (S.budgetFy === mine) { S.budgets = null; S.budgetErr = e.message; S.budgetsPromise = null; } })
            .then(() => { if (S.budgetFy === mine) refreshAllocs(); });
        return S.budgetsPromise;
    }

    // what a project has on the COB: a number (0 = nothing approved), or null when that is not known
    const budgetOf = code => (!code || S.budgets === null ? null : Number(S.budgets[code] || 0));
    const allocUsed = except => new Set(S.allocs.filter(a => a !== except && a.code.value).map(a => a.code.value));

    function renumberAllocs() {
        S.allocs.forEach((a, i) => { a.card.querySelector('.ta-title').textContent = 'Project ' + (i + 1); });
        S.allocs.forEach(a => { a.rm.style.visibility = S.allocs.length > 1 ? '' : 'hidden'; });   // the last card cannot be removed — empty it instead
    }

    // Program / Sub-Program of a card, from the project row p ({program_code, program_name, sub_program_code, sub_program_name}) or empty
    function showAllocParents(a, p) {
        const sub = p && p.sub_program_code ? String(p.sub_program_code) : '';
        a.sub.value = sub ? codeName(sub, p.sub_program_name) : '';
        a.subCode = sub;
        a.program.value = p && p.program_code ? codeName(String(p.program_code), p.program_name) : '';
    }

    function addAlloc(data) {
        data = data || {};
        const n = ++S.allocSeq;
        const card = document.createElement('div');
        card.className = 'tf-alloc-card';
        card.innerHTML = '<div class="tf-alloc-hd"><span class="ta-title"></span>'
            + '<button type="button" class="tf-alloc-rm" title="Remove this project" aria-label="Remove this project">&times;</button></div>'
            + '<div class="tf-alloc-grid">'
            + '<div class="nha-fg"><label>Project <span class="nha-req">*</span></label>'
            +   '<input type="text" class="ta-project" placeholder="Search project name…" autocomplete="off"><input type="hidden" class="ta-code" value=""></div>'
            + '<div class="nha-fg"><label>Program</label><input type="text" class="ta-program" readonly tabindex="-1" placeholder="Fills in from the project" autocomplete="off"></div>'
            + '<div class="nha-fg"><label>Sub-Program</label><input type="text" class="ta-sub" readonly tabindex="-1" placeholder="Fills in from the project" autocomplete="off"></div>'
            + '<div class="nha-fg"><label>Approved Budget (COB)</label><input type="text" class="ta-budget" readonly tabindex="-1" placeholder="—" autocomplete="off"></div>'
            + '<div class="nha-fg"><label>Allocated Amount</label><div class="tf-money"><span>&#8369;</span><input type="text" class="ta-amount" inputmode="decimal" placeholder="0.00" autocomplete="off"></div></div>'
            + '<div></div></div>'
            + '<div class="tf-alloc-note"></div>';
        const q = sel => card.querySelector(sel);
        const a = { n, card, code: q('.ta-code'), project: null, program: q('.ta-program'), sub: q('.ta-sub'), subCode: '', budget: q('.ta-budget'),
            amount: q('.ta-amount'), note: q('.tf-alloc-note'), rm: q('.tf-alloc-rm'), combo: null, amt: 0,
            // the FIRST project with no saved amount takes the fund's remaining balance (its Amount) and follows it until the user types their own (syncAutoAlloc)
            auto: S.allocs.length === 0 && (data.allocated_amount === undefined || data.allocated_amount === null || data.allocated_amount === '') };
        a.combo = makeCombo({
            input: q('.ta-project'), hidden: a.code,
            // a project already on another card is not offered again (the API refuses a duplicate too)
            // …nor one that belongs to another fund record of any type (S.held)
            items: () => { const used = allocUsed(a); return (S.projects || []).filter(p => !used.has(p.project_code) && (!S.held || !S.held.has(p.project_code) || p.project_code === a.code.value)); },
            match: p => [p.project_code, p.project_name, p.program_code, p.program_name, p.sub_program_code, p.sub_program_name].join(' '),
            key: p => p.project_code,
            label: projectLabel,
            render: (p, qq) => `<span class="nha-ss-opt-label" style="white-space:normal;">${hl(projectLabel(p), qq)}`
                + `<br><span class="tf-opt-sub">${esc([p.program_name || p.program_code, p.sub_program_name || p.sub_program_code].filter(Boolean).join(' › ')) || '—'}</span></span>`,
            empty: () => (S.projects ? 'No projects found' : S.projectsErr ? 'The projects could not be read (' + S.projectsErr + ')' : 'Loading projects…'),
            noMatch: 'No matching projects',
            onFocus: () => { loadProjects().catch(() => {}); },
            onChange: p => { a.project = p || null; showAllocParents(a, p || null); S.allocDirty = true; refreshAllocs(); },
        });
        wireMoneyInput(a.amount);
        a.amount.addEventListener('input', () => { a.auto = false; S.allocDirty = true; syncAmountFromAllocs(); refreshAllocs(); });   // typed over: no longer follows the fund's Amount — and the fund's Amount follows it
        a.rm.addEventListener('click', () => {
            a.combo.destroy();
            card.remove();
            S.allocs = S.allocs.filter(x => x !== a);
            S.allocDirty = true;
            renumberAllocs();
            if (parseMoney(a.amount.value) > 0) syncAmountFromAllocs();   // a project that held an amount is gone: the Amount follows the total (a blank card changes nothing)
            refreshAllocs();
        });
        $('tf-alloc-list').appendChild(card);
        S.allocs.push(a);
        renumberAllocs();

        // a saved row (or the project an older record had): show it — the project list gives the name, Program and Sub-Program
        const code = String(data.project_code || '').trim();
        if (code) {
            a.combo.set(code, data.project_name || 'Loading…');
            if (data.sub_program_code) showAllocParents(a, { sub_program_code: data.sub_program_code, sub_program_name: data.sub_program_name, program_code: data.program_code, program_name: data.program_name });
            loadProjects().then(list => {
                if (a.code.value !== code) return;
                const p = list.find(x => x.project_code === code);
                a.project = p || null;
                a.combo.set(code, p ? projectLabel(p) : (data.project_name || code));
                if (p) showAllocParents(a, p);
            }).catch(() => { if (a.code.value === code) a.combo.set(code, data.project_name || code); });
        }
        if (data.allocated_amount !== undefined && data.allocated_amount !== null && data.allocated_amount !== '') a.amount.value = fmtMoney(data.allocated_amount);
        syncAutoAlloc();
        refreshAllocs();
        return a;
    }

    // totals + every card's budget and warnings. Cheap: called on every keystroke / pick.
    // The Allocated Amount is the fund's remaining balance — for a record being entered, its Approved Funding Amount — and allocating takes NOTHING off it: there is
    // no "Remaining" (Amount − Allocated) anywhere on the form. Only the FIRST project does this, and only while it has no saved amount; it follows the fund's Amount
    // as that is typed, until the user types an amount of their own in the card. Further projects start blank (their share is typed).
    function syncAutoAlloc() {
        const fund = parseMoney($('tf-amount').value) || 0;
        S.allocs.forEach(a => { if (a.auto) a.amount.value = fund > 0 ? fmtMoney(fund) : ''; });
    }

    // …and the other way round: changing a project's Allocated Amount changes the fund's Amount with it — the Amount becomes what the projects add up to (a single
    // project: its own amount). Only a change the user makes in a card does this (not the auto-fill above, so there is no loop), and nothing happens while the
    // projects add up to nothing (a cleared / 0 card) — the Amount is left as it is rather than blanked.
    function syncAmountFromAllocs() {
        const total = round2(S.allocs.reduce((t, x) => t + (parseMoney(x.amount.value) || 0), 0));
        if (!(total > 0)) return;
        $('tf-amount').value = fmtMoney(total);
        $('tf-amount').classList.remove('tf-invalid');
    }

    function allocCalc() {
        const fund = parseMoney($('tf-amount').value) || 0;
        let total = 0;
        S.allocs.forEach(a => { a.amt = parseMoney(a.amount.value) || 0; total += a.amt; });
        return { fy: $('tf-year').value.trim(), fund, total: round2(total) };
    }

    function refreshAllocs() {
        if (!STEPS) return;
        const c = allocCalc();
        S.allocs.forEach(a => {
            const code = a.code.value, b = budgetOf(code);
            a.budget.value = code && b !== null ? (b > 0 ? fmtMoney(b) : '') : '';
            a.budget.placeholder = !code ? '—' : (b === null ? (S.budgetErr ? 'Could not read the COB' : 'Loading…') : 'None on the COB');
            // The Allocated Amount is recommended, not required: with none typed the card only nudges (amber) and nothing is checked against the COB.
            let msg = '', bad = false, hint = false;
            if (code && !(a.amt > 0)) { msg = 'Recommended: enter how much of this fund goes to this project. Until then nothing is allocated to it (you can still submit).'; hint = true; }
            else if (code && b === null && S.budgetErr) { msg = 'The COB could not be read (' + S.budgetErr + ') — the amount cannot be checked against it yet.'; bad = true; }
            else if (code && b !== null && b <= 0) msg = 'No Approved Budget on the COB for FY ' + c.fy + ' — no budget limit applies to this project.';   // a note only: a project with no Approved Budget is not held to one
            else if (code && b !== null && round2(a.amt - b) > 0) { msg = 'More than the project\'s Approved Budget (' + peso(b) + ') — lower it before submitting.'; bad = true; }
            else if (code && b !== null) msg = 'Approved Amount of this project on the COB for FY ' + c.fy + '.';
            if (a.auto && a.amt > 0 && !bad) msg = 'The fund\'s remaining balance — it follows the ' + amountName() + ' until you type your own, which then changes the ' + amountName() + ' too.' + (msg ? ' ' + msg : '');
            a.note.textContent = msg;
            a.note.classList.toggle('bad', bad);
            a.note.classList.toggle('hint', hint);
            a.card.classList.toggle('tf-over', bad && a.amt > 0);
        });
        const stat = (label, value, bad) => '<div class="tf-alloc-stat' + (bad ? ' bad' : '') + '"><span>' + esc(label) + '</span><strong>' + value + '</strong></div>';
        $('tf-alloc-sum').innerHTML = stat('Reference ID', esc($('tf-ref').value.trim() || 'Not typed yet'))
            + stat(amountName(), peso(c.fund))
            + stat('Allocated', peso(c.total), round2(c.total - c.fund) > 0);   // red only when the projects add up to more than the fund's Amount
    }

    // What stops this record being SAVED with its projects, as the user sees it (the API checks the same). [] = nothing.
    function allocProblems() {
        const out = [], c = allocCalc();
        const rows = S.allocs.filter(a => a.code.value || a.amount.value.trim());
        if (!rows.length) return ['Add at least one project to the Fund Allocation and Assignment.'];
        rows.forEach(a => {
            const code = a.code.value;
            const name = code ? (a.project ? projectLabel(a.project) : code) : 'Project ' + a.n;
            if (!code) { out.push(name + ': choose the project.'); return; }
            if (!(a.amt > 0)) return;   // the Allocated Amount is recommended, not required: a project with none is assigned with nothing to check against the COB
            const b = budgetOf(code);
            if (b === null) out.push('The COB Approved Budget for FY ' + c.fy + ' could not be read, so the allocation cannot be checked.');
            else if (b > 0 && round2(a.amt - b) > 0) out.push(name + ': ' + peso(a.amt) + ' is more than its Approved Budget (' + peso(b) + ').');   // no Approved Budget (0 / none) = no limit to check
        });
        if (round2(c.total - c.fund) > 0) out.push('The projects add up to ' + peso(c.total) + ', more than the ' + amountName() + ' (' + peso(c.fund) + ').');
        return [...new Set(out)];
    }

    // the cards that hold something, as the API wants them (+ the sub-program, which also goes on the record itself)
    const allocRows = () => S.allocs.filter(a => a.code.value || a.amount.value.trim())
        .map(a => ({ project_code: a.code.value, allocated_amount: a.amt = parseMoney(a.amount.value) || 0, sub_program: a.subCode }));

    // Is Part 2 sent with this save? A new record always sends it; a saved one only when the user touched it, so a spelling fix never asks for Part 2.
    function allocSend() {
        return !S.editId || S.allocDirty;
    }

    // a saved record's cards: its allocations, or — for one saved with a project but before Part 2 — that project with no amount yet (that card only counts as changed once the user types)
    function loadAllocs(r) {
        S.allocs.forEach(a => a.combo.destroy());
        S.allocs = [];
        $('tf-alloc-list').innerHTML = '';
        const saved = r && Array.isArray(r.allocations) ? r.allocations : [];
        if (saved.length) saved.forEach(addAlloc);
        else if (r && r.project_code) addAlloc({ project_code: r.project_code, sub_program_code: r.sub_program });
        else addAlloc();
        S.allocDirty = false;
    }

    function emptyAllocs() {
        S.allocs.forEach(a => a.combo.destroy());
        S.allocs = [];
        $('tf-alloc-list').innerHTML = '';
        S.allocDirty = false;
        S.budgets = null; S.budgetFy = ''; S.budgetsPromise = null; S.budgetErr = '';
    }

    // The footer follows the step. A new record: Part 1 Next, Part 2 Back | Save (it needs its projects). A saved one: Next | Update (Part 2 has Back | Update).
    function syncButtons() {
        const isNew = !S.editId;
        const show = (id, v) => { $(id).style.display = v ? '' : 'none'; };
        show('tf-back', STEPS && S.step === 2);
        show('tf-next', STEPS && S.step === 1);
        show('tf-save', !STEPS || S.step === 2 || !isNew);
        $('tf-next').className = 'nha-btn ' + (isNew ? 'nha-btn-primary' : 'nha-btn-ghost');
    }

    // Make the form show the step it is on
    function applySteps() {
        if (!STEPS) S.step = 1;
        const body = $('tf-body');
        body.classList.toggle('tf-steps', STEPS);
        body.classList.toggle('tf-step2', STEPS && S.step === 2);
        $('tf-pill1').classList.toggle('active', S.step === 1);
        $('tf-pill1').classList.toggle('done', S.step === 2);
        $('tf-pill2').classList.toggle('active', S.step === 2);
        syncButtons();
    }

    function setStep(n) {
        if (!STEPS) return;
        S.step = n;
        applySteps();
        $('tf-body').scrollTop = 0;
        if (n === 2) {
            if (!S.allocs.length) addAlloc();
            loadBudgets();
            refreshAllocs();
        }
    }

    // Next: Part 1 must be complete first (the same required fields as saving)
    function goNext() {
        if (S.step === 2 || !validatePart1()) return;
        setStep(2);
    }

    /* ── Open / populate / close ────────────────────────────────── */
    function setMode() {
        const k = KINDS[S.kind];
        $('tf-title').textContent = k.label + (S.editId ? ' — Edit Entry' : ' — New Entry');
        $('tf-save').textContent = (S.editId ? 'Update ' : 'Save ') + (S.kind === 'TRUST' ? 'Trust Fund' : 'NDRRMC Record');
        $('tf-info-title').textContent = k.label + ' Process Reminders';
        $('tf-info-list').innerHTML = k.reminders.concat(STEPS ? [PART2_REMINDER(k)] : []).map(t => `<li>${t}</li>`).join('');
        $('tf-alloc-hint').textContent = `Pick the project this ${k.noun} funds and type how much of the ${amountName()} it gets. The Approved Budget is the project's Approved Amount on the COB for the fiscal year. `
            + `Each amount must be within its project's Approved Budget and the projects together within the ${amountName()}.`;
    }

    // What the kind decides in Part 1: an NDRRMC record's Fund Source is NDRRMC and fixed; a Trust Fund's is any of the others — the NDRRMC option is not in its list at all
    // (hidden, not just greyed out: an <option> is removed rather than given `hidden`, which some browsers ignore). sourceOption(code) puts one back where it belongs.
    function sourceOption(src, code) {
        if ([...src.options].some(o => o.value === code)) return;
        const at = FUND_SOURCES.findIndex(f => f[0] === code), label = FUND_SOURCES[at] ? FUND_SOURCES[at][1] : code;
        const next = [...src.options].find(o => o.value !== '' && FUND_SOURCES.findIndex(f => f[0] === o.value) > at);
        src.insertBefore(new Option(label, code), next || null);
    }
    function applyKind() {
        const src = $('tf-source'), ndrrmc = S.kind === 'NDRRMC';
        if (ndrrmc) sourceOption(src, 'NDRRMC');
        else [...src.options].filter(o => o.value === 'NDRRMC').forEach(o => o.remove());
        for (const o of src.options) o.disabled = !ndrrmc ? o.value === 'NDRRMC' : o.value !== '' && o.value !== 'NDRRMC';
        if (ndrrmc) src.value = 'NDRRMC';
        else if (src.value === 'NDRRMC') src.value = '';
        src.disabled = ndrrmc;
        $('tf-source-hint').textContent = KINDS[S.kind].sourceHint;
        syncAgencyLock();
        syncExtFund();
    }

    // An NDRRMC record is funded by NDRRMC, so its Funding Agency is FIXED to "NDRRMC" (user's request, 12-10): the field is disabled and holds NDRRMC — in the register's own
    // spelling when it has the agency (any letter case), else as typed, which the Agency field then treats as a new agency to add on save. It is the same for an old record, whatever
    // agency it had stored (the form saves NDRRMC over it, as it does with the Fund Source). A Trust Fund's field is open and starts empty. Called by applyKind() (the lock) and again
    // once the agencies have been read and a saved record is shown (the value — the register's spelling is only known then).
    const NDRRMC_AGENCY = 'NDRRMC';
    function syncAgencyLock() {
        const fixed = S.kind === 'NDRRMC';
        $('tf-agency').disabled = fixed;
        if (fixed) {
            const name = S.agencyNames.get(nameKey(NDRRMC_AGENCY)) || NDRRMC_AGENCY;
            agencyCombo.set(name, name);
            agencyCombo.hide();
            $('tf-agency').classList.remove('tf-invalid');
        }
        syncAgencyHint();
        syncBank();   // an NDRRMC record's agency is NDRRMC: its bank account (an edited record keeps its own saved one — S.bank.pinned)
    }

    // The Name of External Fund box is there only while the Fund Source is Other External Funds (what was typed stays in it if the source is switched away and back)
    function syncExtFund() {
        const on = $('tf-source').value === 'OTHER_EXTERNAL';
        $('tf-extfund-row').hidden = !on;
        if (!on) { $('tf-extfund').classList.remove('tf-invalid'); extFundCombo.hide(); }
        syncExtFundHint();
    }

    // The Liquidation Deadline is there only while the box is checked
    function syncLiquidation() {
        const on = $('tf-liq').checked;
        $('tf-liqdate-fg').hidden = !on;
        $('tf-liq-box').classList.remove('tf-invalid');
        if (!on) $('tf-liqdate').classList.remove('tf-invalid');
    }

    // The Reference ID is TYPED by the user and required (2026-12-16): a Trust Fund / NDRRMC record has no generated number any more, so nothing is looked up or shown for a new
    // record. A saved record shows its number and sends it only when it was changed (it cannot be blanked).
    // The line under the field
    function refHint() {
        const t = $('tf-ref').value.trim();
        $('tf-ref-hint').textContent = S.editId ? (t !== S.ref.saved ? 'Changed — it must not be used by another record' : '')
            : 'Type it in — it must not be used by another record';
    }

    function resetForm() {
        $('tf-form').reset();
        S.ref.saved = '';                                   // the number of the last record is gone
        refHint();                                          // a new record: "type it in" (populate() fills it for a saved one)
        showErr('');
        agencyCombo.reset();
        extFundCombo.reset();
        S.bank = { id: '', pinned: false, saved: null };    // the last record's bank account is gone
        syncBank();
        $('tf-form').querySelectorAll('.tf-invalid').forEach(el => el.classList.remove('tf-invalid'));
        S.origAgency = '';
        S.origExtFund = '';
        $('tf-docs').innerHTML = '';
        S.docsDirty = false;
        if (!S.editId) addDocRow();                         // a new entry starts with one empty row (an edit gets its saved documents — or one empty row — in populate)
        S.step = 1;
        emptyAllocs();
        syncLiquidation();
        applyKind();
        applySteps();
    }

    // a date column comes as "YYYY-MM-DD" (maybe with a time): what a date input takes
    const dayOf = v => (v ? String(v).slice(0, 10) : '');
    const isTrue = v => v === true || v === 1 || ['1', 't', 'true'].includes(String(v).toLowerCase());
    const isDay = s => { const m = /^(\d{4})-(\d{2})-(\d{2})$/.exec(s); if (!m) return false; const d = new Date(Date.UTC(+m[1], +m[2] - 1, +m[3])); return d.getUTCFullYear() === +m[1] && d.getUTCMonth() === +m[2] - 1 && d.getUTCDate() === +m[3]; };

    function populate(r) {
        $('tf-year').value = r.fiscal_year != null ? String(r.fiscal_year) : '';
        $('tf-ref').value = r.reference_id || '';
        S.ref.saved = r.reference_id || '';                 // what the record had when it was opened: it is sent only if the user changes it
        refHint();

        const agency = r.agency_name || (r.agency && r.agency.name) || '';
        S.origAgency = agency;                              // saved as it is unless the user changes it — never "created" afresh
        if (agency) agencyCombo.set(agency, agency);        // even a name that is no longer on the agency list
        syncAgencyHint();
        // the bank account the record was saved with is shown as it is; one saved with none takes its agency's (S.bank.pinned off)
        S.bank = r.bank_account_id ? { id: String(r.bank_account_id), pinned: true, saved: r.bank_account || null } : { id: '', pinned: false, saved: null };
        syncBank();

        if (S.kind !== 'NDRRMC') {                          // (an NDRRMC record's is fixed)
            // a Trust Fund saved earlier with the NDRRMC source (it was pickable once) still shows it, so its saved value is not lost — only the pick-list of a NEW one leaves it out
            if (String(r.fund_source || '').toUpperCase() === 'NDRRMC') sourceOption($('tf-source'), 'NDRRMC');
            $('tf-source').value = r.fund_source || '';
        }
        const extFund = r.external_fund_name || '';
        S.origExtFund = extFund;                            // saved as it is unless the user changes it — never "added" afresh
        if (extFund) extFundCombo.set(extFund, extFund);
        syncExtFund();
        $('tf-authority').value = r.funding_authority_type || '';
        $('tf-docref').value = r.document_reference_no || '';
        $('tf-agreed').value = dayOf(r.agreement_date);
        $('tf-liq').checked = isTrue(r.subject_to_liquidation);
        $('tf-liqdate').value = dayOf(r.liquidation_deadline);
        syncLiquidation();

        $('tf-amount').value = r.amount != null ? fmtMoney(r.amount) : '';
        $('tf-remarks').value = r.remarks || '';

        // the saved supporting documents (each joined to its file row by the API) as chips; none → one empty row
        $('tf-docs').innerHTML = '';
        const docs = (r.file_attachments || []).filter(a => !a.deleted_at && a.file_meta && !a.file_meta.deleted_at);
        if (docs.length) docs.forEach(a => addExistingDocRow(a.file_meta.document_name, a.file_meta.link, a.file_meta.view_url));
        else addDocRow();
        S.docsDirty = false;

        // Part 2
        if (STEPS) loadAllocs(r);
        applySteps();
    }

    // opts.type: 'NDRRMC' for an NDRRMC record (a new one is saved under it; an edit takes the kind from the record it reads). Anything else is a Trust Fund.
    async function open(id, opts) {
        if (S.opening) return;
        S.opening = true;
        window.PagePreloader?.show();
        try {
            S.editId = id ? Number(id) : null;
            S.kind = kindOfCode(opts && opts.type) || 'TRUST';
            S.held = null; S.heldSeq = (S.heldSeq || 0) + 1;   // the last open's list of projects another fund has is not this one's
            resetForm();
            setMode();
            // a new entry starts in the current year — type over it for another one (set at once, not after the lookups, so the field is never seen empty)
            if (!S.editId) $('tf-year').value = String(new Date().getFullYear());
            $('tf-overlay').classList.add('open');
            $('tf-body').scrollTop = 0;

            await ensureLookups();
            loadExternalFunds();            // the external funds entered so far (not waited for: the list fills in when it arrives)

            if (S.editId) {
                try {
                    const rec = (await api(U.read(S.editId))).data;
                    const kind = kindOfCode(rec.tracking_type && rec.tracking_type.fund_tracking_code);
                    if (!kind) {
                        toast('Record #' + S.editId + ' is not a Trust Fund or an NDRRMC record.', 'error');
                        close();
                        return;
                    }
                    if (kind !== S.kind) {                  // opened as the other kind: it is what the record is
                        S.kind = kind;
                        showErr('');
                        setMode();
                        applyKind();
                        if (showMissingType()) return;
                    }
                    populate(rec);
                    syncAgencyLock();               // an NDRRMC record's Funding Agency is NDRRMC, whatever it had stored
                } catch (e) {
                    toast('Could not load record #' + S.editId + ': ' + e.message, 'error');
                    close();
                    return;
                }
            } else {
                syncAgencyLock();                           // a new NDRRMC record: Funding Agency = NDRRMC (the register's spelling, now that the agencies are read)
            }
            if (STEPS) loadHeld();                          // Part 2: the projects another SARO / Trust Fund / NDRRMC record has (not waited for: the pickers redraw when it arrives)
        } finally {
            S.opening = false;
            window.PagePreloader?.hide();
        }
    }

    function close() {
        $('tf-overlay').classList.remove('open');
        agencyCombo.hide();
        extFundCombo.hide();
        S.allocs.forEach(a => a.combo.hide());
    }

    /* ── Save ───────────────────────────────────────────────────── */
    // Part 1's required fields. Shows what is wrong and returns false, or returns true. (Also what Next asks for before Part 2.)
    function validatePart1() {
        showErr('');
        agencyCombo.commit();            // an agency name typed and still sitting in the box counts
        syncAgencyHint();
        extFundCombo.commit();           // so does an external fund name
        syncExtFundHint();

        const v = id => $(id).value.trim();
        $('tf-form').querySelectorAll('.tf-invalid').forEach(el => el.classList.remove('tf-invalid'));
        const missing = [];
        const need = (id, label, bad) => { if (bad) { $(id).classList.add('tf-invalid'); missing.push(label); } };
        const subject = $('tf-liq').checked;
        const yr = Number($('tf-year').value);
        need('tf-year', 'Fiscal Year (a 4-digit year)', !/^\d{4}$/.test($('tf-year').value) || yr < 1900 || yr > 2200);
        // the number is typed and always required (a Trust Fund / NDRRMC record has no generated one any more)
        need('tf-ref', 'Reference ID', $('tf-ref').value.trim() === '');
        const otherExternal = $('tf-source').value === 'OTHER_EXTERNAL';
        need('tf-source', 'Fund Source', $('tf-source').value === '');
        need('tf-extfund', 'Name of External Fund', otherExternal && $('tf-extfund-name').value === '');
        need('tf-agency', 'Funding Agency', $('tf-agency-name').value === '');
        need('tf-authority', 'Type of Funding Authority', $('tf-authority').value === '');
        need('tf-docref', 'Document Reference No.', v('tf-docref') === '');
        need('tf-agreed', 'Date of Agreement', !isDay(v('tf-agreed')));
        if (subject) need('tf-liqdate', 'Liquidation Deadline', !isDay(v('tf-liqdate')));
        need('tf-amount', 'Approved Funding Amount', !(parseMoney(v('tf-amount')) > 0));
        if (missing.length) { showErr('Please fill in the required fields: ' + missing.join(', ').replace(/\.$/, '') + '.'); return false; }   // a label that ends in a period ("Document Reference No.") is not doubled
        // a deadline before the agreement it belongs to cannot be right
        if (subject && v('tf-liqdate') < v('tf-agreed')) {
            $('tf-liqdate').classList.add('tf-invalid');
            showErr('The Liquidation Deadline cannot be earlier than the Date of Agreement.');
            return false;
        }
        return !showMissingType();
    }

    async function save(ev) {
        if (ev) ev.preventDefault();
        if (S.saving) return;
        showErr('');
        if (docsUploading()) return showErr('A supporting document is still uploading — wait for it to finish, then save.');
        if (!validatePart1()) return;
        // Part 2 has to stand up on its own when it goes with this save (the API checks the same)
        if (STEPS && allocSend()) {
            const problems = allocProblems();
            if (problems.length) { setStep(2); return showErr(problems.join(' ')); }
        }

        const v = id => $(id).value.trim();
        const subject = $('tf-liq').checked;
        const yr = Number($('tf-year').value);
        const otherExternal = $('tf-source').value === 'OTHER_EXTERNAL';
        const btn = $('tf-save');
        const label = btn.textContent;
        S.saving = true;
        btn.disabled = true;
        btn.textContent = S.editId ? 'Updating…' : 'Saving…';
        window.PagePreloader?.show();
        let addedAgency = '';            // the agency created by THIS save, so a failure after it can say so
        const newExtFund = otherExternal && isNewExtFund() ? $('tf-extfund-name').value : '';   // an external fund nobody has used yet: this save adds it
        try {
            // an agency that is not on the list yet is added to it first; the fund is then saved with that agency
            const agency = await ensureAgency($('tf-agency-name').value);
            if (agency.created) addedAgency = agency.name;
            syncAgencyHint();            // it exists now: the "new agency" note goes

            // Every field the form has is always sent (null clears an optional one on update, '' clears the text); parent_id,
            // name and the rest are not on this form, so they are never sent and an edit leaves them as they are.
            // There is no date: the API stamps the day the record is created.
            const payload = {
                tracking_type_id: S.typeIds[S.kind],
                fiscal_year: yr,
                agency_name: agency.name,
                bank_account_id: S.bank.id ? Number(S.bank.id) : null,   // the agency's bank account, just its id (null clears it on update)
                fund_source: $('tf-source').value,
                external_fund_name: otherExternal ? $('tf-extfund-name').value : null,   // only an "Other External Funds" record has one (the API clears it otherwise)
                funding_authority_type: $('tf-authority').value,
                document_reference_no: v('tf-docref'),
                agreement_date: v('tf-agreed'),
                subject_to_liquidation: subject,
                liquidation_deadline: subject ? v('tf-liqdate') : null,   // a record that is not subject to liquidation has no deadline (the API clears it)
                amount: parseMoney(v('tf-amount')),
                remarks: v('tf-remarks'),
            };
            // The Reference ID is typed and required (need()): a new record sends it as typed (the API refuses a number another record has); a saved record sends it only when the user changed it.
            const refVal = v('tf-ref');
            if (!S.editId || refVal !== S.ref.saved) payload.reference_id = refVal;
            if (STEPS) {
                // Part 2 owns the fund's projects: `allocations` is the whole set. The record's own project_code / sub_program follow the FIRST project (what the older screens still show).
                if (allocSend()) {
                    const rows = allocRows();
                    payload.allocations = rows.map(r => ({ project_code: r.project_code, allocated_amount: r.allocated_amount }));
                    payload.project_code = rows[0] ? rows[0].project_code : null;
                    payload.sub_program = rows[0] ? (rows[0].sub_program || null) : null;
                }
                // the documents go up BEFORE the save and travel with it (one save, not a second change afterwards)
                const node = await uploadDocs();
                if (node !== undefined) payload.multiple_node_id = node;
            }

            // An OR is not saved here: it is its own entry, added with the "+" on this trust fund's row (the OR form, with this trust
            // fund already picked as its parent) — the same way an NCA is added under a SARO.
            const wasEdit = !!S.editId;
            const json = wasEdit
                ? await api(U.update(S.editId), { method: 'PATCH', body: JSON.stringify(payload) })
                : await api(U.add, { method: 'POST', body: JSON.stringify(payload) });
            if (!STEPS) await attachDocs(wasEdit ? S.editId : json.id);   // the record is in: now group its supporting documents (a failure here is only a warning) — with Part 2 they went with the save

            if (otherExternal) setExtFunds([...S.extFunds, $('tf-extfund-name').value]);   // it is on the list from now on, without reading it again
            close();
            const what = KINDS[S.kind].saved;
            toast((what + (wasEdit ? ' updated successfully.' : ' saved successfully.'))
                + (agency.created ? ` The new agency “${agency.name}” was added to the agency list.` : '')
                + (newExtFund ? ` The new external fund “${newExtFund}” was added.` : ''), 'success');
            if (typeof window.tfl_reload === 'function') window.tfl_reload();
        } catch (e) {
            // the agency stays added even though the trust fund was not saved — say so, so pressing Save again is no surprise
            showErr(e.message + (addedAgency ? ` (The new agency “${addedAgency}” has already been added to the agency list.)` : ''));
        } finally {
            S.saving = false;
            btn.disabled = false;
            btn.textContent = label;
            window.PagePreloader?.hide();
        }
    }

    /* ── Wire-up (the markup exists once, here; every open starts it over via resetForm) ── */
    wireMoneyInput($('tf-amount'));
    wireDocs();
    // Part 1's two pick-lists (see FUND_SOURCES / AUTHORITY_TYPES above)
    const fillOptions = (id, prompt, list) => { $(id).innerHTML = `<option value="">${esc(prompt)}</option>` + list.map(([v, t]) => `<option value="${esc(v)}">${esc(t)}</option>`).join(''); };
    fillOptions('tf-source', 'Select fund source…', FUND_SOURCES);
    fillOptions('tf-authority', 'Select type of funding authority…', AUTHORITY_TYPES);
    // choosing Other External Funds shows the Name of External Fund box and puts the cursor in it (which opens the list of the ones entered before)
    $('tf-source').addEventListener('change', () => { syncExtFund(); if (!$('tf-extfund-row').hidden) $('tf-extfund').focus(); });
    $('tf-liq').addEventListener('change', () => { syncLiquidation(); if ($('tf-liq').checked) $('tf-liqdate').focus(); });
    // the Fiscal Year is typed: digits only, at most 4
    $('tf-year').addEventListener('input', () => {
        const y = $('tf-year');
        y.value = y.value.replace(/\D/g, '').slice(0, 4);
    });
    $('tf-form').addEventListener('submit', save);
    // a $tfSteps host: the steps and "+ Add another project"
    $('tf-next').addEventListener('click', goNext);
    $('tf-back').addEventListener('click', () => setStep(1));
    $('tf-pill1').addEventListener('click', () => setStep(1));
    $('tf-pill2').addEventListener('click', goNext);
    $('tf-alloc-add').addEventListener('click', () => { const a = addAlloc(); S.allocDirty = true; a.card.querySelector('.ta-project').focus(); });
    // the Part 2 summary follows the Approved Funding Amount and the Reference ID being typed
    $('tf-amount').addEventListener('input', () => { if (STEPS) { syncAutoAlloc(); refreshAllocs(); } });
    // the Reference ID is typed: the hint follows it; a saved record that is left empty gets its own number back (a new one is simply required when saving)
    $('tf-ref').addEventListener('input', () => { refHint(); if (STEPS) refreshAllocs(); });
    $('tf-ref').addEventListener('change', () => {
        if ($('tf-ref').value.trim() !== '') return;
        if (S.editId) $('tf-ref').value = S.ref.saved;
        refHint();
        if (STEPS) refreshAllocs();
    });
    $('tf-form').addEventListener('keydown', e => { if (e.key === 'Enter' && e.target.tagName !== 'TEXTAREA' && e.target.type !== 'submit') e.preventDefault(); });
    $('tf-close').addEventListener('click', close);
    $('tf-cancel').addEventListener('click', close);
    document.addEventListener('keydown', e => { if (e.key === 'Escape' && $('tf-overlay').classList.contains('open') && !S.saving) close(); });

    window.trustFundModal = { open, close };
}());
</script>
