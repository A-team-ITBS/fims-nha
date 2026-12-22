<?php
/**
 * saro-processing-form.php
 *
 * New / Edit modal for fims.fund_tracking (SARO, NCA, OR …) — the "SARO processing form".
 * Ported from the FMD app's saro-processing-form.php (a full page there) the same way
 * memo-req-page.php hosts budget-allocation-form.php: this file is INCLUDED by a list page
 * and renders an overlay modal that stays hidden until it is opened.
 *
 *   Host page (see saro-registry-page.php):
 *     $sarAllowedTypes = ['SARO', 'NCA'];                  // optional — see below
 *     include __DIR__ . '/form/saro-processing-form.php';
 *     window.sarModal.open();        // New entry
 *     window.sarModal.open(42);      // Edit fims.fund_tracking.id = 42
 *     window.sarModal.open(null, { type: 'NCA' });              // New entry with that tracking type already chosen
 *     window.sarModal.open(null, { type: 'NCA', parent: { id: 7, reference_id: 'SARO-1' } });                      // …an NCA with its SARO already picked
 *     window.sarModal.open(null, { type: 'OR',  parent: { id: 9, reference_id: 'TF-1', agency_name: 'LGU' } });    // …an OR with its Trust Fund already picked
 *     window.sarModal.close();
 *   After a successful save the modal closes and calls window.sr_reload() when the host defines it.
 *
 *   $sarAllowedTypes — the tracking-type codes the Tracking Type dropdown offers. Defaults to
 *   SARO, NCA and OR. Trust Fund is never offered: it has its own page. With ONE code (the Trust Funds page: ['OR']) there is nothing to
 *   choose, so the Tracking Type field is not shown — that type is selected automatically — and, for OR, this is "the OR form": no
 *   Bank Account No., and the Parent Fund field is the "Trust Fund", shown disabled once it is set (an OR added from a Trust
 *   Fund's "+", or an OR that already has one); an OR with no Trust Fund yet keeps the box enabled so one can be picked.
 *   With ['NDRRMC'] (ndrrmc-registry-page.php) it is "the NDRRMC form": the SARO's fields held to the NDRRMC tracking type — Program /
 *   Sub-Program / Project, Fiscal Year, Date, Reference No., Amount, Description, Bank Account No. and Supporting Documents — with no Parent Fund (an
 *   NDRRMC record has none, and is always saved with parent_id null). The NDRRMC tracking type is a row of
 *   fims.fund_tracking_type ("03 - alter_table/88"); without it the form says so.
 *
 *   $sarLockType — optional, defaults to false. For a host that allows SEVERAL types but always says which one it is opening (fund-registry-page.php: its tab,
 *   or the "What are you adding?" picker of its own): the type is settled before the form opens, so neither the Tracking Type field nor the "What are you
 *   adding?" buttons are shown — for a new entry (window.sarModal.open(null, { type })) and for an edit (the record's own type) alike, so a record's type can
 *   never be switched from the form. A { type } that is not one of the types in the database (the NDRRMC type before "03 - alter_table/88") is refused with
 *   a message instead of falling back to the first allowed type. The title names the type ("NCA — New Entry").
 *   $sarOrForm — optional, defaults to false. True makes an OR the OR form (no Bank Account No.) on a host that allows several
 *   types, as it always is on a host that allows OR alone.
 *   $sarOrParentTypes — optional, defaults to ['TRUST_FUND']. The tracking types the OR form's parent pick-list offers — the records an OR can be recorded under.
 *   fund-registry-page.php sets ['TRUST_FUND', 'NDRRMC'] (12-14: an NDRRMC record has ORs under it too, like a Trust Fund); with more than one the field reads
 *   "Trust Fund / NDRRMC Record" and each option says which kind it is. Every other host keeps the Trust Funds only.
 *   $sarSaroSteps — optional, defaults to false (fund-registry-page.php sets it). True makes a SARO a TWO-STEP form: Part 1 General Information (everything the
 *   SARO form has had), then Part 2 Fund Allocation and Assignment — one card per project the SARO is assigned to (Project, with Program and Sub-Program filled in;
 *   Approved Budget, read-only, the project's Approved Amount on the COB for the fiscal year; the Allocated Amount typed in; "+ Add another project") and the Supporting
 *   Documents — and its buttons become Next / Back / Save Record (Update Record for a saved one) — there is no draft and no approval. The cards are saved as `allocations`
 *   (FundTrackingAllocationService); a new SARO always sends them, a saved one only when they were changed. Every other type, and a host that leaves this off
 *   (saro-registry-page.php), keeps the one-step form and its single Project.
 *
 *   $sarTypeFirst — optional, defaults to false. When true (and more than one type is allowed) the form opens with a
 *   "What are you adding?" choice — SARO or NCA — instead of the Tracking Type dropdown, and the rest of the form follows it:
 *   a SARO has no parent, so choosing SARO removes the Parent Fund field (and a SARO is always saved with parent_id null);
 *   choosing NCA turns it into "SARO" — the SARO the NCA was released under, offering SAROs only. saro-registry-page.php sets it.
 *
 *   $sarShowNature — optional, defaults to false. True (fund-registry-page.php) shows the SARO's "Nature of Fund" (#sar-nature, optional, beside the read-only Fund Source): a list of
 *   fims.nature_of_fund (GET /nature-of-fund/all), saved as fims.fund_tracking.nature_of_fund_id ("03 - alter_table/109" brings the column back; it was dropped on 12-08 by 94).
 *   A SARO only — an NCA and an OR have none on this form, so choosing those hides the field and clears it; a host that leaves it off never shows it and never sends the key, so a
 *   record's saved nature is left exactly as it is. It is a plain label: a Supplemental fund is marked by is_supplemental ($sarSupplemental), not by this.
 *   $sarExcludeNatures — optional, e.g. ['SUPPLEMENTAL']. Natures of fund (upper-case names) this host does not offer in that list: the Funding Registry leaves SUPPLEMENTAL out,
 *   because Supplemental funds are entered on their own page. A saved record that already has one still shows it when edited.
 *   An NCA, an OR, a Trust Fund and an NDRRMC record (typedNumber()) have NO generated number any more (2026-12-16): the one number field (#sar-ref — NCA Number / OR No. /
 *   Reference ID, starred) is TYPED by the user, required, never looked up, and goes as `reference_id` (a saved record: only when changed). An older record shows the number it was given.
 *   A SARO's number (#sar-ref — its "Reference ID", see idName()) is GENERATED by the API on save
 *   ("<TYPE>-<FISCAL YEAR>-<NNNN>", e.g. SARO-2026-0001) but the field stays EDITABLE. The form does NOT show that number up front any more (2026-12-16: the lookup of the
 *   next number — GET /fund_tracking/next-reference, run as soon as the Fiscal Year was typed — was removed at the user's request): a new record's field is empty
 *   ("Generated when saved") and the API generates the number on save. A number the user types is sent as typed (reference_id): the API keeps it unless another record
 *   already has it. A saved record shows its number and sends it only when it was changed (it cannot be blanked).
 *   A SARO on the Funding Registry (the Part 2 host, stepsOn()) also has a "Reference No." input (#sar-refno, optional free text, up to 225 characters, not unique):
 *   it is fims.fund_tracking.reference_no ("02 - alter_table/107") — a second number TYPED by the user (the labels follow the column names: the generated number,
 *   fims.fund_tracking.reference_id, is the SARO's "Reference ID"). It sits ABOVE the Reference ID, because on a NEW such SARO
 *   the Reference ID is built from it instead of "SARO-<FY>-<NNNN>": Reference No. + "-" + the Sub-Program NAME (not its code) of the first project picked in Part 2 (refComposed /
 *   refFollow; e.g. DOC-123 + "FOR ISFs Along Danger Zones" → DOC-123-FOR ISFs Along Danger Zones; no project yet → just the Reference No.; no Reference No. → the generated number as before). It follows both while
 *   the user has not typed a number of their own into the Reference ID, and is sent as a typed number (reference_id), so the API refuses it when
 *   another record has it. A SAVED record's number is never rebuilt. Every other type and every other host hides the Reference No. input, clears it and never sends it.
 *   $sarExcludeSupplemental — optional, defaults to false. True: the Parent Fund search leaves out Supplemental records (is_supplemental) — a host
 *   that does not list them (the Funding / SARO / NDRRMC registries) must not offer one as a parent.
 *   $sarSupplemental — optional, defaults to false. True (supplemental-funds-page.php only): every record saved from this host is a Supplemental fund —
 *   the form sends is_supplemental = true, which is what puts it on the Supplemental Fund Tracking page and keeps it off the other registries.
 *   $sarParentTypes — optional, e.g. ['SARO', 'NCA']. The tracking types the Parent Fund search offers; by default any
 *   record can be picked. (An OR's Trust Fund pick-list is a separate list and is not affected.)
 *
 *   $sarSupplementalFields — optional, defaults to true. While true AND $sarSupplemental is true, the form is the Supplemental one: Name is swapped
 *   for Purpose, and a Supplemental Details section (status, region, budgetary requirement, routing dates) appears. A host that sets it to false
 *   (supplemental-funds-page.php does) gets the plain SARO / NCA fields; the Purpose and Supplemental Details of an existing record are then neither
 *   shown nor touched — they are left out of the save, so they keep what they already hold.
 *
 * API (app/routes/fund_tracking.php and friends — the user is the logged-in session, never sent):
 *   GET  /fund_tracking/read/{id}          POST /fund_tracking/add         PATCH /fund_tracking/update/{id}
 *   GET  /fund_tracking/all?search=&lean=1 (Parent Fund search)            GET   /fund_tracking/list?type=TRUST_FUND
 *   GET  /fund-tracking-type/all  /fiscal_year/all  /project/all (a SARO's Project)  /sub_program/all (names a saved Sub-Program)
 *   GET  /responsibility-center/all?office_type=Regional   (Supplemental Details → Region)
 *   GET  /bank-management/all                              (Bank Account No.)
 *   POST /upload/file (multipart)          POST /upload/multi-upload       (Supporting Documents)
 *   GET  /fund_tracking/project-budgets?fiscal_year=       (SARO Part 2: the COB Approved Budget of each project — only with $sarSaroSteps)
 *
 * What changed from the FMD version (the table is fims.fund_tracking now):
 *   Program (program_id)        → Program / Sub-Program / Project (a SARO only — not an NCA, which has no such fields). The PROJECT is picked, from a
 *                                 searchable list of fims.project; Program and Sub-Program are read-only and fill in from it. Saved:
 *                                 fims.fund_tracking.project_code ("03 - alter_table/85") and .sub_program = the project's sub-program CODE
 *                                 ("03 - alter_table/45"). There is no unreleased amount any more (dropped, "41")
 *   Date                        → a required date picker: typed in, never filled in for the user (a request without one is dated the day it is created)
 *   Fiscal Year (period id)     → fiscal_year, a plain 4-digit year TYPED in (1900–2200) — not picked from fims.fiscal_year any more
 *   Bank Account (a picker)     → Bank Account No. (NOT on the Funding Registry's SARO since 12-10 — `noBankField()`; an NCA there calls it Designated Bank): a searchable list (like the Sub-Program) of every fims.bank_accounts row (GET /bank-management/all).
 *                                 The saved value is the account NUMBER as text in fims.fund_tracking.bank_account_no (no FK), so a record whose
 *                                 stored number is not on that list — free-hand or imported — still shows it when edited (setBank)
 *                                 An NCA's Designated Bank also shows (and searches) each account's BANK NAME and TYPE (Current / Savings …, bank_accounts.account_type): "<number> — <bank name> · <type>";
 *                                 the other types keep the number only.
 *                                 A NEW NCA opens with a RECOMMENDED Designated Bank (12-21): the first Active account whose type is GENERAL (loosely — "General", "General Fund"…),
 *                                 blank when there is none; the user can pick another or clear it (then it is not put back for this open); never on an edit or another type
 *                                 (recommendBank()). Bank Management's Account Type list has no "General" yet, so nothing is recommended until an account has that type.
 *   NCA Releases                → no longer a part of the SARO's form. An NCA is its own entry: choose NCA first ($sarTypeFirst),
 *                                 then pick the SARO it was released under (the "SARO" field; a SARO itself has no parent)
 *   Agency and Remarks          → not on this form. Saving never sends them, so a record's existing
 *                                 agency_name / remarks are left exactly as they are when it is edited
 *   created_by                  → no longer sent; the API stamps user_id from the session
 *   SARO wording / Fund Source  → for a SARO the Date, Amount and Description fields are called "SARO Date", "SARO Amount" and "Purpose / Particulars" (syncLabels —
 *                                 the same fields and the same saved columns; every other type keeps "Date", "Amount" and "Description"). A SARO also shows a
 *                                 read-only "Fund Source: NG Support": display only — there is no fund-source column, and nothing is saved or sent for it
 *
 * Supplemental Details (a Supplemental fund, on a host with SUPP_FIELDS) are saved by the API into
 * fmd.supplemental_fund_details, a table (and a shared.v_rc_regions view) that has no SQL in this repo
 * yet. The section is only SENT when something in it was filled in, so a Supplemental record saves fine
 * without it; with it, the save fails until those exist — and because the main record is already
 * written by then, the form switches to edit mode for it so pressing Save again can never duplicate it.
 */

namespace PHPMaker2024\FIMS;

$apiBase = Config('API.FIMS_URL');

$_sar_types = ['SARO', 'NCA', 'OR'];
if (!empty($sarAllowedTypes) && is_array($sarAllowedTypes)) {
    $_sar_types = array_values(array_filter(array_map(fn ($t) => strtoupper(trim((string) $t)), $sarAllowedTypes)));
}

// Supplemental-only fields (Purpose, Supplemental Details) — on unless the host page turns them off
$_sar_supp = !isset($sarSupplementalFields) || (bool) $sarSupplementalFields;

// The tracking types the host's Parent Fund search is limited to (upper-cased)
$_sar_upper = fn ($list) => is_array($list)
    ? array_values(array_filter(array_map(fn ($v) => strtoupper(trim((string) $v)), $list), fn ($v) => $v !== ''))
    : [];
$_sar_parent_types = $_sar_upper($sarParentTypes ?? null);

// The Nature of Fund field (a SARO's, optional): only a host that asks for it shows it; it can leave some natures out of the list (see $sarShowNature / $sarExcludeNatures above)
$_sar_show_nature = !empty($sarShowNature);
$_sar_exclude_natures = $_sar_upper($sarExcludeNatures ?? null);

// A host that does not list Supplemental funds leaves them out of its Parent Fund search; the Supplemental page saves every record as one (is_supplemental)
$_sar_exclude_supp = !empty($sarExcludeSupplemental);
$_sar_supp_host = !empty($sarSupplemental);

// Ask WHAT is being added first: a "What are you adding?" choice (one button per allowed tracking type) at the top of the form
$_sar_type_first = !empty($sarTypeFirst);

// The type is always given by the host (see $sarLockType above), and an OR is always the OR form (see $sarOrForm)
$_sar_lock_type = !empty($sarLockType);
$_sar_or_form = !empty($sarOrForm);

// The tracking types an OR's parent pick-list offers (see $sarOrParentTypes above): the Trust Funds, unless the host adds NDRRMC records too
$_sar_or_parent_types = !empty($sarOrParentTypes) && is_array($sarOrParentTypes)
    ? array_values(array_unique(array_filter(array_map(fn ($t) => strtoupper(trim((string) $t)), $sarOrParentTypes))))
    : ['TRUST_FUND'];
if (!$_sar_or_parent_types) {
    $_sar_or_parent_types = ['TRUST_FUND'];
}

// A SARO is a two-step form (Part 1 General Information, Part 2 Fund Allocation and Assignment), then Save (see $sarSaroSteps above)
$_sar_saro_steps = !empty($sarSaroSteps);
?>

<style>
    /* ── Layout ─────────────────────────────────────────────── */
    .nha-root .sar-modal .nha-modal-body { padding: 18px 22px; }
    .nha-root .sar-sec { margin-bottom: 22px; }
    .nha-root .sar-sec:last-child { margin-bottom: 0; }
    .nha-root .sar-sec-hd { margin: 0 0 12px; padding-bottom: 6px; border-bottom: 1.5px solid var(--afims-border, #E4ECF2);
        font-size: 12px; font-weight: 700; letter-spacing: .05em; text-transform: uppercase; color: var(--afims-heading, #000E3E); }
    .nha-root .sar-sub-hd { margin: 14px 0 4px; font-size: 13px; font-weight: 700; color: var(--afims-heading, #000E3E); }
    .nha-root .sar-cols-3 { display: grid; grid-template-columns: repeat(3, 1fr); gap: 12px; }
    .nha-root .sar-cols-4 { display: grid; grid-template-columns: repeat(4, 1fr); gap: 12px; }
    @media (max-width: 760px) {
        .nha-root .sar-cols-3, .nha-root .sar-cols-4 { grid-template-columns: 1fr 1fr; }
    }
    .nha-root .sar-hint { display: block; margin-top: 4px; font-size: 11px; color: var(--afims-text-disabled, #A9AAB8); }
    /* SARO ID's hint */
    .nha-root .sar-ref-hintrow { display: flex; align-items: baseline; justify-content: space-between; gap: 8px; }
    .nha-root .sar-ref-hintrow .sar-hint:empty { display: none; }
    /* NCA Details (syncNcaLayout): the NCA's fields in one two-column grid — the SARO and the SARO's balance take the full width; the
       SARO ID and Fiscal Year sit side by side, and so do the Amount and the Date. The fields keep their own margins out of it (the gap spaces them). */
    .nha-root .sar-nca-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 16px 12px; }
    .nha-root .sar-nca-grid > * { margin: 0 !important; min-width: 0; }
    .nha-root .sar-nca-grid > #sar-parent-group,
    .nha-root .sar-nca-grid > #sar-saro-bal,
    .nha-root .sar-nca-grid > #sar-bank-group { grid-column: 1 / -1; }
    @media (max-width: 560px) { .nha-root .sar-nca-grid { grid-template-columns: 1fr; } }
    /* NCA under a SARO: the SARO's amount less the NCAs released under it (see syncSaroBalance) */
    .nha-root .sar-saro-bal { margin-top: 14px; padding: 10px 14px; border-radius: 8px; font-size: 12.5px; line-height: 1.6;
        background: var(--afims-surface-subtle, #F4F7FA); border: 1px solid var(--afims-border, #E4ECF2); color: var(--afims-text, #1A1B21); }
    .nha-root .sar-saro-bal .sar-bal-row { display: flex; justify-content: space-between; gap: 12px; }
    .nha-root .sar-saro-bal .sar-bal-row b { font-family: 'IBM Plex Mono', monospace; font-weight: 600; white-space: nowrap; }
    .nha-root .sar-saro-bal .sar-bal-less { color: var(--afims-text-muted, #62657E); }
    .nha-root .sar-saro-bal .sar-bal-total { margin-top: 4px; padding-top: 4px; border-top: 1px solid var(--afims-border, #E4ECF2); font-weight: 700; }
    .nha-root .sar-saro-bal .sar-bal-total b { font-weight: 700; }
    .nha-root .sar-saro-bal .sar-bal-warn { margin-top: 4px; font-size: 11.5px; }
    .nha-root .sar-saro-bal.sar-bal-over { background: var(--afims-danger-soft, #FAE1E3); border-color: var(--afims-danger-soft, #FAE1E3); color: var(--afims-danger, #DC3545); }
    .nha-root .sar-err { display: none; margin-bottom: 14px; padding: 10px 14px; border-radius: 8px; font-size: 12.5px; line-height: 1.45;
        background: var(--afims-danger-soft, #FAE1E3); border: 1px solid var(--afims-danger-soft, #FAE1E3); color: var(--afims-danger, #DC3545); }

    /* ── Fields ─────────────────────────────────────────────── */
    .nha-root .nha-fg .sar-money { position: relative; }
    .nha-root .nha-fg .sar-money > span { position: absolute; left: 12px; top: 50%; transform: translateY(-50%); font-size: 13px;
        color: var(--afims-text-muted, #62657E); pointer-events: none; }
    .nha-root .nha-fg .sar-money > input { padding-left: 28px; }
    .nha-root .nha-fg .sar-invalid { border-color: var(--afims-danger, #DC3545); box-shadow: 0 0 0 3px rgba(220, 53, 69, .12); }
    .nha-root .nha-fg .sar-has-value { border-color: var(--afims-heading-fill, #000E3E); }
    .nha-root .nha-fg input:disabled, .nha-root .nha-fg select:disabled { background: var(--afims-surface-subtle, #F4F7FA); color: var(--afims-text-disabled, #A9AAB8); cursor: not-allowed; }
    .nha-root .nha-fg input[readonly] { background: var(--afims-surface-subtle, #F4F7FA); color: var(--afims-text-muted, #62657E); cursor: not-allowed; }
    /* an OR's Trust Fund, once it is set, is shown but not changeable (syncParentLock) — its text must stay readable, unlike an empty disabled box's */
    .nha-root .nha-fg #sar-parent:disabled { color: var(--afims-text-muted, #62657E); -webkit-text-fill-color: var(--afims-text-muted, #62657E); opacity: 1; }
    .nha-root .sar-opt-sub { font-size: 11px; color: var(--afims-text-disabled, #A9AAB8); }
    .nha-ss-dropdown mark { background: var(--afims-warning-soft, #FFF8DB); color: inherit; border-radius: 2px; padding: 0 1px; }

    /* ── Supporting documents ───────────────────────────────── */
    .nha-root .sar-doc-row { display: grid; grid-template-columns: 1fr auto; gap: 10px; align-items: flex-start; margin-bottom: 12px; }
    .nha-root .sar-doc-label { display: block; margin-bottom: 4px; font-size: 12px; font-weight: 600; color: var(--afims-text, #1A1B21); }
    .nha-root .sar-doc-rm { margin-top: 22px; background: none; border: 1px solid var(--afims-danger-soft, #FAE1E3); border-radius: 6px; padding: 7px 10px;
        cursor: pointer; color: var(--afims-danger, #DC3545); display: flex; align-items: center; justify-content: center; transition: background .15s; }
    .nha-root .sar-doc-rm:hover { background: var(--afims-danger-soft, #FAE1E3); }
    .nha-root .sar-dz { position: relative; border: 2px dashed var(--afims-border, #E4ECF2); border-radius: 8px; background: var(--afims-surface-subtle, #F4F7FA);
        padding: 12px; text-align: center; cursor: pointer; transition: border-color .15s, background .15s; }
    .nha-root .sar-dz.drag-over { border-color: var(--afims-primary, #0035A9); background: var(--afims-primary-soft, #E6EBF6); }
    .nha-root .sar-dz.uploading { pointer-events: none; opacity: .6; }
    .nha-root .sar-dz input[type="file"] { position: absolute; inset: 0; opacity: 0; width: 100%; height: 100%; cursor: pointer; padding: 0; border: 0; }
    .nha-root .sar-dz svg { width: 18px; height: 18px; color: var(--afims-text-disabled, #A9AAB8); margin: 0 auto 4px; display: block; }
    .nha-root .sar-dz p { margin: 0; font-size: 12.5px; color: var(--afims-text-muted, #62657E); }
    .nha-root .sar-dz small { font-size: 11px; color: var(--afims-text-disabled, #A9AAB8); }
    .nha-root .sar-chip { display: none; align-items: center; gap: 8px; border: 1px solid var(--afims-border, #E4ECF2); border-radius: 8px;
        padding: 8px 10px; background: var(--afims-surface, #FFFFFF); font-size: 12.5px; }
    .nha-root .sar-chip-name { font-weight: 500; color: var(--afims-heading, #000E3E); overflow: hidden; text-overflow: ellipsis; white-space: nowrap; max-width: 320px; }
    .nha-root a.sar-chip-name { text-decoration: underline; }
    .nha-root .sar-chip-size { color: var(--afims-text-muted, #62657E); font-size: 11px; white-space: nowrap; }
    .nha-root .sar-chip-x { margin-left: auto; background: none; border: none; color: var(--afims-danger, #DC3545); cursor: pointer; font-size: 12px; }
    .nha-root .sar-doc-note { display: none; margin: 6px 0 0; font-size: 11.5px; color: var(--afims-warning-text, #7E6908); }
    .nha-root .sar-doc-note.error { color: var(--afims-danger, #DC3545); }

    /* ── "What are you adding?" — the first thing on the form (see $sarTypeFirst) ── */
    .nha-root .sar-typefirst { margin-bottom: 20px; }
    .nha-root .sar-seg { display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 10px; border-radius: 12px; }
    .nha-root .sar-seg-btn { display: flex; flex-direction: column; align-items: flex-start; gap: 2px; padding: 12px 16px; text-align: left; cursor: pointer;
        border: 1.5px solid var(--afims-border, #E4ECF2); border-radius: 12px; background: var(--afims-surface, #FFFFFF);
        font-family: inherit; color: var(--afims-text, #1A1B21); transition: border-color .15s, background .15s, box-shadow .15s; }
    .nha-root .sar-seg-btn:hover { border-color: var(--afims-heading-fill, #000E3E); }
    .nha-root .sar-seg-btn strong { font-size: 15px; letter-spacing: .02em; color: var(--afims-heading, #000E3E); }
    .nha-root .sar-seg-btn span { font-size: 11.5px; line-height: 1.35; color: var(--afims-text-muted, #62657E); }
    .nha-root .sar-seg-btn.active { border-color: var(--afims-heading-fill, #000E3E); background: var(--afims-heading-fill, #000E3E); box-shadow: 0 2px 10px rgba(0, 14, 62, .18); }
    .nha-root .sar-seg-btn.active strong, .nha-root .sar-seg-btn.active span { color: #fff; }
    .nha-root .sar-seg.sar-invalid { outline: 2px solid var(--afims-danger, #DC3545); outline-offset: 3px; }

    /* ── SARO steps (only where the host sets $sarSaroSteps, and only for a SARO): Part 1 General Information → Part 2 Fund Allocation and Assignment ── */
    .nha-root .sar-stepper { display: none; gap: 10px; margin: 0 0 18px; }
    .nha-root .sar-steppill { display: flex; align-items: center; gap: 10px; flex: 1; padding: 9px 14px; text-align: left; cursor: pointer;
        border: 1.5px solid var(--afims-border, #E4ECF2); border-radius: 10px; background: var(--afims-surface, #FFFFFF);
        font-family: inherit; font-size: 12.5px; font-weight: 600; color: var(--afims-text-muted, #62657E); }
    .nha-root .sar-steppill b { display: inline-flex; align-items: center; justify-content: center; flex-shrink: 0; width: 22px; height: 22px; border-radius: 50%;
        background: var(--afims-border, #E4ECF2); color: var(--afims-text, #1A1B21); font-size: 12px; }
    .nha-root .sar-steppill.active { border-color: var(--afims-heading-fill, #000E3E); color: var(--afims-heading, #000E3E); }
    .nha-root .sar-steppill.active b { background: var(--afims-heading-fill, #000E3E); color: #fff; }
    .nha-root .sar-steppill.done b { background: #16A34A; color: #fff; }
    .nha-root #sar-body.sar-steps .sar-stepper { display: flex; }
    .nha-root #sar-part2 { display: none; }
    .nha-root #sar-body.sar-step2 #sar-part2 { display: block; }
    .nha-root #sar-body.sar-step2 .sar-p1 { display: none !important; }                  /* on Part 2, Part 1 steps aside … */
    .nha-root #sar-body.sar-steps:not(.sar-step2) .sar-p2only { display: none !important; }   /* … and on Part 1 the Supporting Documents wait for Part 2 */

    /* Part 2 — the summary strip and one card per project */
    .nha-root .sar-alloc-sum { display: grid; grid-template-columns: repeat(auto-fit, minmax(150px, 1fr)); gap: 10px; margin: 0 0 14px; }
    .nha-root .sar-alloc-stat { padding: 9px 14px; border: 1px solid var(--afims-border, #E4ECF2); border-radius: 10px; background: var(--afims-surface, #FFFFFF); }
    .nha-root .sar-alloc-stat span { display: block; font-size: 10.5px; letter-spacing: .05em; text-transform: uppercase; color: var(--afims-text-muted, #62657E); }
    .nha-root .sar-alloc-stat strong { font-size: 15.5px; font-variant-numeric: tabular-nums; color: var(--afims-heading, #000E3E); }
    .nha-root .sar-alloc-stat.bad strong { color: var(--afims-danger, #DC3545); }
    .nha-root .sar-alloc-card { margin: 0 0 12px; padding: 12px 14px 10px; border: 1.5px solid var(--afims-border, #E4ECF2); border-radius: 12px; background: var(--afims-surface, #FFFFFF); }
    .nha-root .sar-alloc-card.sar-over { border-color: var(--afims-danger, #DC3545); }
    .nha-root .sar-alloc-hd { display: flex; align-items: center; justify-content: space-between; margin: 0 0 10px; font-size: 11.5px; font-weight: 700; letter-spacing: .05em;
        text-transform: uppercase; color: var(--afims-heading, #000E3E); }
    .nha-root .sar-alloc-rm { border: none; background: none; cursor: pointer; padding: 0 4px; font-size: 20px; line-height: 1; color: #A9AAB8; }
    .nha-root .sar-alloc-rm:hover { color: var(--afims-danger, #DC3545); }
    .nha-root .sar-alloc-grid { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 12px; }
    .nha-root .sar-alloc-grid .nha-fg { margin-bottom: 0; }
    .nha-root .sar-alloc-note { min-height: 16px; margin-top: 6px; font-size: 11.5px; color: var(--afims-text-muted, #62657E); }
    .nha-root .sar-alloc-note.bad { color: var(--afims-danger, #DC3545); }
    .nha-root .sar-alloc-note.hint { color: #92400E; }
    @media (max-width: 760px) { .nha-root .sar-alloc-grid { grid-template-columns: 1fr 1fr; } }

    /* ── Info card ──────────────────────────────────────────── */
    .nha-root .sar-info { display: flex; gap: 10px; margin-top: 18px; padding: 12px 14px; border-radius: 8px;
        background: var(--afims-primary-soft, #E6EBF6); font-size: 12px; color: var(--afims-text, #1A1B21); }
    .nha-root .sar-info svg { width: 18px; height: 18px; flex-shrink: 0; margin-top: 1px; color: var(--afims-primary, #0035A9); }
    .nha-root .sar-info p { margin: 0 0 4px; font-weight: 700; }
    .nha-root .sar-info ul { margin: 0; padding-left: 18px; }
</style>

<!-- The wrapper makes the shared .nha-overlay / .nha-modal rules (scoped to .nha-root) apply wherever this
     form is included; padding/background are neutralised so it takes no space. -->
<div class="nha-root" style="padding:0;background:none;">
<div id="sar-overlay" class="nha-overlay no-print">
    <form id="sar-form" class="nha-modal sar-modal u-modal-lg" novalidate autocomplete="off">
        <div class="nha-modal-hdr">
            <h3 class="nha-modal-title" id="sar-title">Fund Tracking — New Entry</h3>
            <button type="button" class="nha-modal-close" id="sar-close" aria-label="Close">&times;</button>
        </div>

        <div class="nha-modal-body" id="sar-body">
            <div id="sar-err" class="sar-err" role="alert"></div>

            <!-- ── SARO with Part 2 ($sarSaroSteps): the two steps ─────────── -->
            <div class="sar-stepper" id="sar-stepper">
                <button type="button" class="sar-steppill active" id="sar-pill1"><b>1</b>General Information</button>
                <button type="button" class="sar-steppill" id="sar-pill2"><b>2</b>Fund Allocation and Assignment</button>
            </div>

            <!-- ── What are you adding? (only when the host asks for it: $sarTypeFirst) ────────── -->
            <div class="sar-sec sar-p1 sar-typefirst" id="sar-typefirst" style="display:none;">
                <h4 class="sar-sec-hd">What are you adding? <span class="nha-req">*</span></h4>
                <div class="sar-seg" id="sar-seg" role="radiogroup" aria-label="What are you adding?"></div>
            </div>

            <!-- ── NCA Details — an NCA's few fields gathered in one place (syncNcaLayout moves them here and back) ── -->
            <div class="sar-sec sar-p1" id="sar-nca-sec" style="display:none;">
                <h4 class="sar-sec-hd">NCA Details</h4>
                <div class="sar-nca-grid" id="sar-nca-grid"></div>
            </div>

            <!-- ── Tracking Classification ──────────────────────────── -->
            <div class="sar-sec sar-p1" id="sar-sec-class">
                <h4 class="sar-sec-hd">Tracking Classification</h4>
                <!-- Tracking Type (dropdown, or the "What are you adding?" buttons above) | the parent field. A SARO has no parent, so on a
                     "What are you adding?" host this whole row is out of the way for a SARO (sar syncParentMode). -->
                <div class="nha-fg-row" id="sar-class-row">
                    <div class="nha-fg" id="sar-type-group">
                        <label for="sar-type">Tracking Type <span class="nha-req">*</span></label>
                        <select id="sar-type"><option value="">Loading…</option></select>
                    </div>
                    <div class="nha-fg" id="sar-parent-group">
                        <label for="sar-parent" id="sar-parent-label">Parent Fund</label>
                        <input type="text" id="sar-parent" placeholder="Search SARO ID…">
                        <input type="hidden" id="sar-parent-id" value="">
                        <span class="sar-hint" id="sar-parent-hint"></span>
                    </div>
                </div>
                <div class="nha-fg-row" id="sar-fundsrc-row">
                    <!-- A SARO only, and only on a host that asks for it (SHOW_NATURE — syncFields): the optional Nature of Fund (fims.nature_of_fund) -->
                    <div class="nha-fg" id="sar-nature-group" style="margin-bottom:0;display:none;">
                        <label for="sar-nature">Nature of Fund</label>
                        <select id="sar-nature"><option value="">Loading…</option></select>
                        <span class="sar-hint">Optional — Insertions, Equity, GAAAO or Unprogrammed</span>
                    </div>
                    <!-- A SARO only (syncLabels): where its money comes from. Display only — set for the user, never typed, never saved (no column) -->
                    <div class="nha-fg" id="sar-fundsrc-group" style="margin-bottom:0;display:none;">
                        <label for="sar-fundsrc">Fund Source</label>
                        <input type="text" id="sar-fundsrc" value="NG Support" readonly tabindex="-1" autocomplete="off">
                        <span class="sar-hint">Set automatically for a SARO</span>
                    </div>
                </div>
                <!-- SARO only (syncFields): Program → Sub-Program → Project. The PROJECT is the one that is picked (a searchable list of
                     fims.project); Program and Sub-Program are read-only and fill in from it. Saved: project_code, and sub_program = the
                     project's sub-program code. -->
                <div class="sar-cols-3" id="sar-project-row" style="display:none;margin-top:14px;">
                    <div class="nha-fg" id="sar-program-group" style="margin-bottom:0;">
                        <label for="sar-program">Program</label>
                        <input type="text" id="sar-program" readonly tabindex="-1" placeholder="Fills in from the project" autocomplete="off">
                    </div>
                    <div class="nha-fg" id="sar-sub-group" style="margin-bottom:0;">
                        <label for="sar-sub">Sub-Program</label>
                        <input type="text" id="sar-sub" readonly tabindex="-1" placeholder="Fills in from the project" autocomplete="off">
                        <input type="hidden" id="sar-sub-code" value="">
                    </div>
                    <div class="nha-fg" id="sar-project-group" style="margin-bottom:0;">
                        <label for="sar-project">Project</label>
                        <input type="text" id="sar-project" placeholder="Search project name…" autocomplete="off">
                        <input type="hidden" id="sar-project-code" value="">
                        <span class="sar-hint" id="sar-project-hint">Link this SARO to a project (optional) — its Program and Sub-Program fill in</span>
                    </div>
                </div>
            </div>

            <!-- ── Fiscal Year ───────────────────────────────────────── -->
            <div class="sar-sec sar-p1" id="sar-sec-year">
                <h4 class="sar-sec-hd">Fiscal Year &amp; Date</h4>
                <div class="nha-fg-row">
                    <!-- both are typed in: the Fiscal Year as a 4-digit year, the Date with the date picker (neither is filled in for the user) -->
                    <div class="nha-fg" id="sar-year-group" style="margin-bottom:0;">
                        <label for="sar-year">Fiscal Year <span class="nha-req">*</span></label>
                        <input type="text" id="sar-year" inputmode="numeric" maxlength="4" autocomplete="off" placeholder="e.g. 2026">
                    </div>
                    <div class="nha-fg" id="sar-date-group" style="margin-bottom:0;">
                        <label for="sar-date" id="sar-date-label">Date <span class="nha-req">*</span></label>
                        <input type="date" id="sar-date">
                    </div>
                </div>
            </div>

            <!-- ── Fund Information ──────────────────────────────────── -->
            <div class="sar-sec sar-p1" id="sar-sec-fund">
                <h4 class="sar-sec-hd">Fund Information</h4>

                <!-- Reference No.: typed in, optional — a SARO on the Funding Registry only (syncFields). Saved to fims.fund_tracking.reference_no ("02 - alter_table/107").
                     It comes BEFORE the Reference ID because a NEW SARO's Reference ID (fims.fund_tracking.reference_id, the generated number) is built from it: Reference No. + the
                     Sub-Program of the project picked in Part 2 (refComposed). -->
                <div class="nha-fg-row" id="sar-refno-row" style="display:none;">
                    <div class="nha-fg" id="sar-refno-group">
                        <label for="sar-refno">Reference No.</label>
                        <input type="text" id="sar-refno" maxlength="225" autocomplete="off" placeholder="e.g. the number on the document">
                        <span class="sar-hint">Optional — the Reference ID below is built from it and the project's Sub-Program</span>
                    </div>
                    <div></div>
                </div>

                <div class="nha-fg-row">
                    <div class="nha-fg" id="sar-ref-group">
                        <label for="sar-ref" id="sar-ref-label">Reference ID</label>
                        <input type="text" id="sar-ref" maxlength="225" autocomplete="off" placeholder="Generated when saved">
                        <div class="sar-ref-hintrow">
                            <span class="sar-hint" id="sar-ref-hint"></span>
                        </div>
                    </div>
                    <div class="nha-fg" id="sar-amount-group">
                        <label for="sar-amount" id="sar-amount-label">Amount <span class="nha-req">*</span></label>
                        <div class="sar-money"><span>&#8369;</span><input type="text" inputmode="decimal" id="sar-amount" data-money placeholder="0.00"></div>
                        <span class="sar-hint" id="sar-amount-hint">Total allotment amount</span>
                    </div>
                </div>

                <!-- Description: long text (fims.fund_tracking.description is TEXT), so a full-width box. A Supplemental record has Purpose instead. -->
                <div class="nha-fg" id="sar-name-group">
                    <label for="sar-name" id="sar-name-label">Description</label>
                    <textarea id="sar-name" rows="3" placeholder="e.g. Description of this fund record"></textarea>
                </div>

                <!-- Purpose is for a Supplemental fund only (syncFields, and only while SUPP_FIELDS is on); it stays in the DOM so an existing record's
                     purpose still round-trips on a host where it is not shown. -->
                <div class="nha-fg" id="sar-purpose-group" style="display:none;">
                    <label for="sar-purpose">Purpose</label>
                    <textarea id="sar-purpose" rows="2" placeholder="e.g. Typhoon Response Fund"></textarea>
                </div>

                <div class="nha-fg-row">
                    <div class="nha-fg" id="sar-bank-group" style="margin-bottom:0;">
                        <label for="sar-bank" id="sar-bank-label">Bank Account No.</label>
                        <input type="text" id="sar-bank" placeholder="Search account number…" autocomplete="off">
                        <input type="hidden" id="sar-bank-no" value="">
                        <!-- fims.bank_accounts.bank_account_id this picked account resolves to, kept alongside bank_account_no
                             (see "03 - alter_table/61 - fund_tracking_add_dv_bank_account.sql") so Check Preparation can
                             auto-fill the bank account once this SARO's linked DV is selected (CheckProcessingService::getSaroForDv()). -->
                        <input type="hidden" id="sar-bank-id" value="">
                        <span class="sar-hint" id="sar-bank-hint">Optional</span>
                    </div>
                    <div></div>
                </div>

                <!-- An NCA released under a SARO: what that SARO has left once this NCA is deducted (syncSaroBalance) -->
                <div class="sar-saro-bal" id="sar-saro-bal" style="display:none;" aria-live="polite"></div>
            </div>

            <!-- ── Supplemental Details (a Supplemental fund on a host with SUPP_FIELDS only) ── -->
            <div class="sar-sec sar-p1" id="sar-supp-section" style="display:none;">
                <h4 class="sar-sec-hd">Supplemental Details</h4>

                <div class="nha-fg-row">
                    <div class="nha-fg">
                        <label for="sar-supp-status">Status</label>
                        <select id="sar-supp-status">
                            <option value="">Pending</option>
                            <option value="APPROVED">Approved</option>
                            <option value="DENIED">Denied</option>
                        </select>
                        <span class="sar-hint">Pending until you choose Approved or Denied; Approved is also picked when a Date of OP Approval is entered</span>
                    </div>
                    <div class="nha-fg">
                        <label for="sar-supp-region">Region</label>
                        <select id="sar-supp-region"><option value="">— none —</option></select>
                    </div>
                </div>

                <div class="nha-fg-row">
                    <div class="nha-fg">
                        <label for="sar-supp-budget">Budgetary Requirement</label>
                        <div class="sar-money"><span>&#8369;</span><input type="text" inputmode="decimal" id="sar-supp-budget" data-money placeholder="0.00"></div>
                    </div>
                    <div></div>
                </div>

                <h5 class="sar-sub-hd">Routing &amp; Turnaround</h5>
                <span class="sar-hint" style="margin:0 0 12px;">Day counts are working days (Mon–Fri, excluding holidays), calculated from the dates. They cannot be edited by hand.</span>

                <div class="sar-cols-3">
                    <div class="nha-fg">
                        <label for="sar-supp-date_received">Date Received</label>
                        <input type="date" id="sar-supp-date_received">
                    </div>
                    <div class="nha-fg">
                        <label for="sar-supp-date_forwarded_ndrrmc">Date Forwarded to NDRRMC (a)</label>
                        <input type="date" id="sar-supp-date_forwarded_ndrrmc">
                    </div>
                    <div class="nha-fg">
                        <label for="sar-supp-days_fmd">No. of Days with FMD</label>
                        <input type="number" id="sar-supp-days_fmd" min="0" step="1" readonly tabindex="-1">
                        <span class="sar-hint">Date Received to (a)</span>
                    </div>
                </div>
                <div class="sar-cols-4">
                    <div class="nha-fg">
                        <label for="sar-supp-date_forwarded_op">Date Forwarded to OP (b)</label>
                        <input type="date" id="sar-supp-date_forwarded_op">
                    </div>
                    <div class="nha-fg">
                        <label for="sar-supp-days_ndrrmc">No. of Days with NDRRMC</label>
                        <input type="number" id="sar-supp-days_ndrrmc" min="0" step="1" readonly tabindex="-1">
                        <span class="sar-hint">(a) to (b)</span>
                    </div>
                    <div class="nha-fg">
                        <label for="sar-supp-date_approved_op">Date of OP Approval (c)</label>
                        <input type="date" id="sar-supp-date_approved_op">
                    </div>
                    <div class="nha-fg">
                        <label for="sar-supp-days_op">No. of Days with OP</label>
                        <input type="number" id="sar-supp-days_op" min="0" step="1" readonly tabindex="-1">
                        <span class="sar-hint">(b) to (c)</span>
                    </div>
                </div>
                <div class="nha-fg-row">
                    <div class="nha-fg" style="margin-bottom:0;">
                        <label for="sar-supp-days_total">Total No. of Days</label>
                        <input type="number" id="sar-supp-days_total" min="0" step="1" readonly tabindex="-1">
                        <span class="sar-hint">Days with FMD + NDRRMC + OP</span>
                    </div>
                    <div></div>
                </div>
            </div>

            <!-- ── Part 2: Fund Allocation and Assignment (a SARO on a $sarSaroSteps host — applySteps shows it on step 2) ──────── -->
            <div class="sar-sec" id="sar-part2">
                <h4 class="sar-sec-hd">Part 2 — Fund Allocation and Assignment</h4>
                <div class="sar-alloc-sum" id="sar-alloc-sum"></div>
                <div id="sar-alloc-list"></div>
                <button type="button" class="nha-btn nha-btn-ghost nha-btn-sm" id="sar-alloc-add">
                    <svg width="14" height="14" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4v16m8-8H4"/></svg>
                    Add another project
                </button>
                <span class="sar-hint" style="margin-top:8px;">Pick the project this SARO is assigned to and type how much of the SARO it gets. The Approved Budget is the project's Approved Amount on the COB for the fiscal year. Each amount must be within its project's Approved Budget and the projects together within the SARO Amount.</span>
            </div>

            <!-- ── Supporting Documents ───────────────────────────────── -->
            <div class="sar-sec sar-p2only" id="sar-sec-docs">
                <h4 class="sar-sec-hd">Supporting Documents</h4>
                <span class="sar-hint" style="margin:0 0 12px;">Drag a file onto a row or click it to upload. The document name is taken from the file.</span>
                <div id="sar-docs"></div>
                <button type="button" class="nha-btn nha-btn-ghost nha-btn-sm" id="sar-doc-add">
                    <svg width="14" height="14" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4v16m8-8H4"/></svg>
                    Add Document
                </button>
            </div>

            <div class="sar-info sar-p1">
                <svg fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                <div>
                    <p>Important Reminders</p>
                    <ul>
                        <li id="sar-rem-ref">Tracking Type, Fiscal Year, Date and Amount are required — the Reference ID is generated for you, and you can change it before saving (it must not be one another record already has)</li>
                        <li>An NCA is its own entry: choose NCA above, then select the SARO Reference ID it was released under (required) — the NCA's amount is deducted from that SARO. Its Designated Bank is the bank account it goes to (optional). A SARO has no parent</li>
                        <li>The Date is the date on the document (the SARO Date, for a SARO) — pick it yourself; it is not filled in for you</li>
                    </ul>
                </div>
            </div>
        </div>

        <div class="nha-modal-foot">
            <button type="button" class="nha-btn nha-btn-ghost" id="sar-back" style="display:none;margin-right:auto;">&larr; Back</button>
            <button type="button" class="nha-btn nha-btn-ghost" id="sar-cancel">Cancel</button>
            <button type="button" class="nha-btn nha-btn-primary" id="sar-next" style="display:none;">Next &rarr;</button>
            <button type="submit" class="nha-btn nha-btn-primary" id="sar-save">Save Record</button>
        </div>
    </form>
</div>
</div><!-- /.nha-root (modal wrapper) -->

<script>
(function () {
    'use strict';

    const API = <?= json_encode($apiBase) ?>;
    const ALLOWED_TYPES = <?= json_encode($_sar_types) ?>;
    const SUPP_FIELDS = <?= json_encode($_sar_supp) ?>;   // false → no Purpose / Supplemental Details
    const EXCLUDE_SUPPLEMENTAL = <?= json_encode($_sar_exclude_supp) ?>;   // true → the Parent Fund search leaves Supplemental records (is_supplemental) out
    const PARENT_TYPES = <?= json_encode($_sar_parent_types) ?>;         // tracking types the Parent Fund search is limited to; [] = any
    const SHOW_NATURE = <?= json_encode($_sar_show_nature) ?>;           // true → a SARO has the optional Nature of Fund field (nature_of_fund_id)
    const EXCLUDE_NATURES = <?= json_encode($_sar_exclude_natures) ?>;   // natures of fund (upper-case names) this host leaves out of that list
    const SUPPLEMENTAL_HOST = <?= json_encode($_sar_supp_host) ?>;       // true → every record saved here is a Supplemental fund (is_supplemental is sent)
    const TYPE_FIRST = <?= json_encode($_sar_type_first) ?>;             // true → the form opens with "What are you adding?" (SARO / NCA)
    const LOCK_TYPE = <?= json_encode($_sar_lock_type) ?>;               // true → the host names the type on every open; the form never offers a choice of it
    const OR_FORM = <?= json_encode($_sar_or_form) ?>;                   // true → an OR is the OR form even when other types are allowed too
    const OR_PARENT_TYPES = <?= json_encode($_sar_or_parent_types) ?>;   // the tracking types an OR's parent pick-list offers (TRUST_FUND; + NDRRMC on the Funding Registry)
    const OR_UNDER_NDRRMC = OR_PARENT_TYPES.includes('NDRRMC');          // true → an OR can be recorded under an NDRRMC record as well as a Trust Fund
    const OR_PARENT_NAME = OR_UNDER_NDRRMC ? 'Trust Fund / NDRRMC Record' : 'Trust Fund';   // what the OR's parent field is called
    const OR_PARENT_LOWER = OR_UNDER_NDRRMC ? 'trust fund or NDRRMC record' : 'Trust Fund';  // …and how a sentence names it
    const SARO_STEPS = <?= json_encode($_sar_saro_steps) ?>;             // true → a SARO is two steps (General Information, Fund Allocation and Assignment), then Save
    const TYPE_HINTS = { SARO: 'Special Allotment Release Order', NCA: 'Notice of Cash Allocation — released under a SARO', OR: 'Official Receipt — linked to a Trust Fund' + (OR_UNDER_NDRRMC ? ' or an NDRRMC record' : ''), NDRRMC: 'National Disaster Risk Reduction and Management Council' };
    // the NDRRMC page allows that one type only: its form is named for it (setMode)
    const FORM_NAME = ALLOWED_TYPES.length === 1 && ALLOWED_TYPES[0] === 'NDRRMC' ? 'NDRRMC' : 'Fund Tracking';
    const U = {
        read:    id => API + '/fund_tracking/read/' + encodeURIComponent(id),
        add:     API + '/fund_tracking/add',
        update:  id => API + '/fund_tracking/update/' + encodeURIComponent(id),
        list:    API + '/fund_tracking/list',
        all:     API + '/fund_tracking/all',
        upload:  API + '/upload/file',
        multi:   API + '/upload/multi-upload',
        types:   API + '/fund-tracking-type/all',
        subs:    API + '/sub_program/all',
        natures: API + '/nature-of-fund/all',
        projects: API + '/project/all',
        budgets: API + '/fund_tracking/project-budgets',   // a project's COB Approved Budget for a fiscal year — SARO Part 2 (loadBudgets)
        held:    API + '/fund_tracking/projects-held',     // the projects that already belong to ANOTHER SARO / Trust Fund / NDRRMC record — Part 2's pickers leave them out (loadHeld)
        regions: API + '/responsibility-center/all?office_type=Regional',
        banks:   API + '/bank-management/all',
    };
    const MAX_BYTES = 25 * 1024 * 1024;

    const $ = id => document.getElementById(id);
    const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
    // Escaped text with the first case-insensitive match of q wrapped in <mark>
    const hl = (text, q) => {
        text = String(text ?? '');
        const i = q ? text.toLowerCase().indexOf(q.toLowerCase()) : -1;
        return i < 0 ? esc(text) : esc(text.slice(0, i)) + '<mark>' + esc(text.slice(i, i + q.length)) + '</mark>' + esc(text.slice(i + q.length));
    };

    const S = {
        editId: null,
        saving: false,
        opening: false,
        loaded: {},            // which lookups have been read
        types: [],             // [{id, code, name}]
        subs: [],              // sub-programs [{sub_program_code, sub_program_name, program_code, program_name}] — names a saved sub-program (setProject)
        projectsPromise: null, // the Project list (GET /project/all), read once per open
        heldPromise: null,     // Map of the projects another fund record (SARO, Trust Fund or NDRRMC) already has (GET /fund_tracking/projects-held), read once per open
        banks: [],             // bank accounts [{account_number, account_name, bank_name, status, …}] — the Bank Account No. list
        parentMode: 'search',  // 'search' (any record, by reference) | 'trust' (OR → pick a Trust Fund)
        parentKind: '',        // what the parent field is for: 'none' (hidden — a SARO) | 'saro' (an NCA's SARO) | 'search' | 'trust'
        trustPromise: null,    // the Trust Fund list, read once per open
        saroPromise: null,     // the SARO list an NCA's "SARO Reference ID" selects from, read once per open
        docsDirty: false,      // supporting documents were added / removed / replaced since the form opened
        docSeq: 0,
        hadSupp: false,        // the record being edited already has supplemental details
        typeLocked: false,     // a NEW entry opened with a type (the registry's "+" buttons, SARO or NCA): the type is settled, so "What are you adding?" is hidden
        titleHint: '',         // LOCK_TYPE only: the type the host asked for, named in the title until the types are read
        saroBal: { id: null, ref: '', amount: 0, released: 0 },   // the SARO an NCA is released under, as last read (syncSaroBalance)
        bankTouched: false,    // the user picked / emptied the Bank Account box this open — a recommended Designated Bank is then never put back (recommendBank)
        bankRecommended: false, // the account in the box is the recommended (General) one, not the user's pick
        saroBalSeq: 0,         // guards that read against a newer pick
        step: 1,               // a SARO with Part 2 ($sarSaroSteps): 1 = General Information, 2 = Fund Allocation and Assignment
        allocs: [],            // its cards, one per project (addAlloc)
        allocSeq: 0,
        allocDirty: false,     // the cards were changed since the form opened — a saved SARO only sends them then (allocSend)
        ref: { saved: '', composed: '' },   // saved = the number a saved record had when it was opened; composed = the number built from the Reference No. + Sub-Program (refPreview), while it is the one shown
        budgets: null,         // { project_code: COB Approved Budget } for the Fiscal Year on the form; null = not known (loadBudgets)
        budgetFy: '', budgetsPromise: null, budgetErr: '',
    };

    /* ── HTTP ─────────────────────────────────────────────────────
       Resolves with the parsed body on { success: true }; otherwise throws the server's message (with the
       body on err.data — a create that half-failed carries the new id there). */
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
        const el = $('sar-err');
        el.textContent = msg || '';
        el.style.display = msg ? 'block' : 'none';
        if (msg) $('sar-body').scrollTop = 0;
    }

    /* ── Money inputs: comma-separated while typing, 2dp on blur ── */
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

    // one money input; also called for the inputs of NCA rows, which are added after the form is wired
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

    function wireMoney() {
        document.querySelectorAll('#sar-form input[data-money]').forEach(wireMoneyInput);
    }

    /* ── Searchable combobox ──────────────────────────────────────
       A text box + hidden value + a dropdown (the shared .nha-ss-dropdown look, positioned `fixed` from the
       box so the modal's scrolling never clips it and it floats above the overlay).
         source(q)   → the items (array or Promise)   minChars() → how much must be typed before it is asked
         local()     → true when source() returns the FULL list, filtered here with match(item)
         key / label → the saved value / the text kept in the box once picked        render(item, q) → option html
         onChange(item) → (optional) called when the USER changes the value: picks one (with that item), or empties it (no argument)
         input / hidden are element ids or the elements themselves (an NCA row's picker is made on its own elements);
         destroy() removes the dropdown and its listeners when such a row goes away. */
    function makeCombo(cfg) {
        const el = x => (typeof x === 'string' ? $(x) : x);
        const input = el(cfg.input), hidden = el(cfg.hidden);
        const box = document.createElement('div');
        box.className = 'nha-ss-dropdown';
        box.style.fontFamily = "'IBM Plex Sans', sans-serif";   // it lives on <body>, outside .nha-root, so it doesn't inherit the page font
        document.body.appendChild(box);
        let items = [], seq = 0, timer = null, atFocus = '';   // atFocus: the value when the box got focus

        const position = () => {
            const r = input.getBoundingClientRect();
            Object.assign(box.style, { position: 'fixed', left: r.left + 'px', top: (r.bottom + 2) + 'px', width: Math.max(r.width, 280) + 'px' });
        };
        const hide = () => { box.style.display = 'none'; };
        const show = html => { box.innerHTML = html; position(); box.style.display = 'block'; };
        const note = text => show(`<div class="nha-ss-empty">${esc(text)}</div>`);

        function render(list, q) {
            items = list;
            if (!list.length) return note(q ? cfg.noMatch : cfg.empty());
            show(list.slice(0, 60).map((it, i) => `<div class="nha-ss-opt" data-i="${i}">${cfg.render(it, q)}</div>`).join(''));
        }

        async function refresh(q) {
            const mine = ++seq;
            if (q.length < cfg.minChars()) return note(cfg.empty());
            note('Loading…');
            try {
                let list = await cfg.source(q);
                if (mine !== seq) return;                       // a newer keystroke superseded this one
                if (cfg.local() && q) { const ql = q.toLowerCase(); list = list.filter(it => cfg.match(it).toLowerCase().includes(ql)); }
                render(list, q);
            } catch (e) {
                if (mine === seq) note('Could not load: ' + e.message);
            }
        }

        function pick(item) {
            hidden.value = cfg.key(item);
            input.value = cfg.label(item);
            input.classList.add('sar-has-value');
            hide();
            atFocus = hidden.value;
            if (cfg.onChange) cfg.onChange(item);
        }

        input.addEventListener('input', () => {
            hidden.value = '';
            input.classList.remove('sar-has-value');
            clearTimeout(timer);
            timer = setTimeout(() => refresh(input.value.trim()), cfg.local() ? 0 : 300);
        });
        // a picked item leaves its label in the box, which is not a search term — show the full list instead
        input.addEventListener('focus', () => { atFocus = hidden.value; refresh(hidden.value ? '' : input.value.trim()); });
        input.addEventListener('blur', () => setTimeout(() => {
            hide();
            if (!hidden.value) { input.value = ''; input.classList.remove('sar-has-value'); }   // nothing picked → nothing kept
            if (hidden.value !== atFocus) { atFocus = hidden.value; if (cfg.onChange) cfg.onChange(); }   // the user emptied it
        }, 150));
        box.addEventListener('mousedown', e => {
            const el = e.target.closest('.nha-ss-opt');
            if (!el) return;
            e.preventDefault();                                  // keep focus on the input
            pick(items[Number(el.dataset.i)]);
        });
        const reposition = () => { if (box.style.display === 'block') position(); };
        window.addEventListener('scroll', reposition, true);
        window.addEventListener('resize', reposition);

        return {
            set(key, label) { hidden.value = key; input.value = label; input.classList.add('sar-has-value'); },
            reset() { hidden.value = ''; input.value = ''; input.classList.remove('sar-has-value'); hide(); },
            hide,
            value: () => hidden.value,
            destroy() {
                box.remove();
                window.removeEventListener('scroll', reposition, true);
                window.removeEventListener('resize', reposition);
            },
        };
    }

    /* ── Lookups (read once; a failed one is retried the next time the form opens) ── */
    const opt = (value, text, data = {}) => {
        const o = document.createElement('option');
        o.value = value;
        o.textContent = text;
        Object.entries(data).forEach(([k, v]) => { o.dataset[k] = v; });
        return o;
    };
    const fill = (id, first, options) => { const el = $(id); el.innerHTML = ''; el.appendChild(opt('', first)); options.forEach(o => el.appendChild(o)); };

    const LOOKUPS = {
        types: {
            label: 'tracking types', url: U.types,
            apply(rows) {
                S.types = rows
                    .filter(t => !t.deleted_at && ALLOWED_TYPES.includes(String(t.fund_tracking_code || '').toUpperCase()))
                    .map(t => ({ id: Number(t.fund_tracking_type_id), code: String(t.fund_tracking_code).toUpperCase(), name: t.fund_tracking_name || '' }));
                fill('sar-type', 'Select tracking type', S.types.map(t => opt(t.id, t.code + (t.name ? ' — ' + t.name : ''), { code: t.code })));
                renderTypeChooser();
            },
        },
        subs: {
            label: 'sub-programs', url: U.subs,
            apply(rows) { S.subs = rows; },
        },
        // Nature of Fund (a SARO's, optional): the active rows of fims.nature_of_fund, less the ones this host leaves out
        natures: {
            label: 'natures of fund', url: U.natures,
            apply(rows) {
                fill('sar-nature', '— None —', rows
                    .filter(n => n.is_active !== false && !EXCLUDE_NATURES.includes(String(n.name || '').trim().toUpperCase()))
                    .map(n => opt(n.nature_of_fund_id, n.name, { name: n.name || '' })));
            },
        },
        regions: {
            label: 'regions', url: U.regions,
            apply(rows) {
                fill('sar-supp-region', '— none —', rows
                    .filter(r => String(r.status || 'Active').toLowerCase() !== 'inactive')
                    .sort((a, b) => String(a.rc_code).localeCompare(String(b.rc_code), undefined, { numeric: true }))
                    .map(r => opt(r.rc_name, r.rc_name)));
            },
        },
        // Bank Account No.: every row of fims.bank_accounts (GET /bank-management/all). An account with no number has nothing to save, so it
        // is left out. See the Bank Account picker (bankCombo) below.
        banks: {
            label: 'bank accounts', url: U.banks,
            apply(rows) { S.banks = rows.filter(b => String(b.account_number || '').trim() !== ''); },
        },
    };

    async function ensureLookups() {
        // the regions only feed Supplemental Details — not worth a request (or a "could not load" error) when that is off
        // …and the natures of fund only feed the Nature of Fund field, which only a host that asks for it has
        const pending = Object.keys(LOOKUPS).filter(k => !S.loaded[k] && (SUPP_FIELDS || k !== 'regions') && (SHOW_NATURE || k !== 'natures'));
        const results = await Promise.allSettled(pending.map(k => api(LOOKUPS[k].url)));
        const failed = [];
        let noType = false;
        results.forEach((r, i) => {
            const k = pending[i];
            if (r.status === 'fulfilled') {
                LOOKUPS[k].apply(r.value.data || []);
                // none of the tracking types this host allows is in the database (the NDRRMC type before "03 - alter_table/88" has been run): nothing can be
                // saved, and it is read again the next time the form opens rather than remembered as loaded
                if (k === 'types' && !S.types.length) noType = true; else S.loaded[k] = true;
            }
            else failed.push(`${LOOKUPS[k].label} (${r.reason.message})`);
        });
        if (failed.length) showErr('Could not load ' + failed.join(', ') + '. Close and reopen this form to try again.');
        else if (noType) showErr('The ' + ALLOWED_TYPES.join(' / ') + ' tracking type is not set up in the system yet, so a record cannot be saved here.');
    }

    /* ── Parent Fund picker ─────────────────────────────────────── */
    const typeCodeOf = r => String(r.tracking_type?.fund_tracking_code || '').toUpperCase() || 'N/A';

    // The list the Parent Fund shows for an OR — the Trust Funds, and the NDRRMC records when the host allows ORs under those too (OR_PARENT_TYPES); all pages, read once per open
    function loadTrustFunds() {
        if (S.trustPromise) return S.trustPromise;
        S.trustPromise = (async () => {
            const rows = [];
            const types = OR_PARENT_TYPES.map(t => 'type=' + encodeURIComponent(t)).join('&');
            let page = 1, last = 1;
            do {
                const json = await api(`${U.list}?${types}&limit=500&page=${page}`);
                rows.push(...(json.data || []));
                last = json.pagination?.last_page ?? 1;
                page++;
            } while (page <= last);
            return rows;
        })();
        S.trustPromise.catch(() => { S.trustPromise = null; });   // let the next focus retry
        return S.trustPromise;
    }

    // The SAROs an NCA's "SARO Reference ID" selects from (all pages, read once per open): a plain select-from-the-list — it opens with every
    // SARO, typing only narrows it. No Approved-only filter: every SARO is offered, whatever its status.
    function loadSaros() {
        if (S.saroPromise) return S.saroPromise;
        S.saroPromise = (async () => {
            const rows = [];
            let page = 1, last = 1;
            do {
                const json = await api(`${U.list}?type=SARO&limit=500&page=${page}`);
                rows.push(...(json.data || []));
                last = json.pagination?.last_page ?? 1;
                page++;
            } while (page <= last);
            return rows;
        })();
        S.saroPromise.catch(() => { S.saroPromise = null; });   // let the next focus retry
        return S.saroPromise;
    }

    // a Trust Fund (or NDRRMC record) as the OR's parent shows by its agency and SARO ID
    const parentKindName = r => (String(r.tracking_type?.fund_tracking_code || r.type || '').trim().toUpperCase() === 'NDRRMC' ? 'NDRRMC record' : 'Trust Fund');
    const trustLabel = r => {
        const ref = r.reference_id || '';
        const head = (r.agency && r.agency.name) || r.agency_name || '';
        return head ? head + (ref ? ' — ' + ref : '') : (ref || parentKindName(r) + ' #' + r.id);
    };

    // Whether a record may be offered as a Parent Fund (search mode): its tracking type is one the host limits the search to
    // (PARENT_TYPES, empty = any) and it is not a Supplemental fund on a host that leaves those out (EXCLUDE_SUPPLEMENTAL).
    // For an NCA on a host that asks "What are you adding?" the field is the SARO it was released under, so only SAROs are offered.
    const parentAllowed = r =>
        (!PARENT_TYPES.length || PARENT_TYPES.includes(typeCodeOf(r)))
        && (!ncaUnderSaro() || typeCodeOf(r) === 'SARO')
        && !(EXCLUDE_SUPPLEMENTAL && r.is_supplemental);

    // an OR's Trust Fund and an NCA's SARO are SELECTED from a full list (opens on focus, typing only narrows it); anything else searches the API
    const parentIsList = () => S.parentMode === 'trust' || ncaUnderSaro();
    const parentCombo = makeCombo({
        input: 'sar-parent', hidden: 'sar-parent-id',
        minChars: () => (parentIsList() ? 0 : 1),
        local: () => parentIsList(),
        // search mode: ask the API (GET /fund_tracking/all?search=) on every (debounced) keystroke; trust mode / an NCA's SARO: the cached list
        source: async q => {
            const rows = S.parentMode === 'trust'
                ? await loadTrustFunds()
                : ncaUnderSaro()
                    ? await loadSaros()
                    : (await api(`${U.all}?lean=1&search=${encodeURIComponent(q)}`)).data || [];
            // a record can't be its own parent; and in search mode the host may limit the parents to some tracking types
            // and leave Supplemental funds out (the OR → Trust Fund pick-list is exempt: a Trust Fund is what it needs)
            return rows.filter(r => Number(r.id) !== S.editId && (S.parentMode === 'trust' || parentAllowed(r)));
        },
        match: r => [r.reference_id, r.agency && r.agency.name, ncaUnderSaro() ? r.description : ''].join(' '),
        key: r => r.id,
        label: r => (S.parentMode === 'trust' ? trustLabel(r) : (r.reference_id || '#' + r.id) + ' (' + typeCodeOf(r) + ')'),
        render: (r, q) => {
            if (S.parentMode === 'trust') {
                return `<span class="nha-ss-opt-label" style="white-space:normal;"><strong>${r.agency && r.agency.name ? esc(r.agency.name) : '<em>No agency</em>'}</strong><br><span class="sar-opt-sub">${r.reference_id ? hl(r.reference_id, q) : '—'}${OR_UNDER_NDRRMC ? ' · ' + esc(parentKindName(r)) : ''}</span></span>`;
            }
            return `<span class="nha-ss-opt-code">${hl(r.reference_id || '#' + r.id, q)}</span><span class="nha-ss-opt-label">${esc(typeCodeOf(r))}${r.description ? ' · ' + esc(r.description) : ''}</span>`;
        },
        empty: () => (S.parentMode === 'trust' ? (OR_UNDER_NDRRMC ? 'No trust funds or NDRRMC records found' : 'No trust funds found') : ncaUnderSaro() ? 'No SAROs found' : 'Type to search SARO IDs'),
        noMatch: 'No matching fund tracking records',
        onChange: () => syncSaroBalance(),   // an NCA's SARO was picked / emptied
    });

    /* ── Program / Sub-Program / Project (SARO only) ─────────────────
       The PROJECT is what is picked: a searchable list over fims.project (GET /project/all, read once per open — each row carries its
       program_code / program_name and sub_program_code / sub_program_name). Program and Sub-Program are read-only boxes that fill in
       from the picked project (and clear with it). Saved: fims.fund_tracking.project_code, and .sub_program = the project's sub-program
       CODE (what Status of Funds and the other readers work from). A project with no sub-program leaves Sub-Program empty; the program
       is not stored, it follows from the project. */
    const codeName = (code, name) => code + (name ? ' — ' + name : '');
    // A project shows by its NAME only (the code is still what is saved and searched); a project with no name falls back to its code
    const projectLabel = p => p.project_name || p.project_code;

    function loadProjects() {
        if (S.projectsPromise) return S.projectsPromise;
        S.projectsPromise = api(U.projects).then(json => json.data || []);
        S.projectsPromise.catch(() => { S.projectsPromise = null; });   // let the next focus retry
        return S.projectsPromise;
    }

    // The projects that already belong to ANOTHER fund record — a SARO, a Trust Fund or an NDRRMC record, any of the three: Map project_code → { reference_id, label, … }. A project belongs to one
    // fund record only, so Part 2's pickers do not offer them (the API refuses them too, so a list that cannot be read is simply empty). Read once per open, for the SARO being edited (its own projects are not "held").
    function loadHeld() {
        if (!S.heldPromise) {
            S.heldPromise = api(U.held + (S.editId ? '?except_id=' + S.editId : ''))
                .then(json => new Map((json.data || []).map(h => [h.project_code, h])))
                .catch(() => new Map());
        }
        return S.heldPromise;
    }

    // Fill the read-only Program and Sub-Program boxes from `p` — {program_code, program_name, sub_program_code, sub_program_name}, a
    // project row — or empty them (null). The sub-program code also goes into the hidden sar-sub-code, which is what is saved.
    function showParents(p) {
        const sub = p && p.sub_program_code ? String(p.sub_program_code) : '';
        $('sar-sub-code').value = sub;
        $('sar-sub').value = sub ? codeName(sub, p.sub_program_name) : '';
        $('sar-program').value = p && p.program_code ? codeName(String(p.program_code), p.program_name) : '';
    }

    const projectCombo = makeCombo({
        input: 'sar-project', hidden: 'sar-project-code',
        minChars: () => 0, local: () => true,
        source: () => loadProjects(),
        match: p => [p.project_code, p.project_name, p.program_code, p.program_name, p.sub_program_code, p.sub_program_name].join(' '),
        key: p => p.project_code,
        label: projectLabel,
        render: (p, q) => `<span class="nha-ss-opt-label" style="white-space:normal;">${hl(projectLabel(p), q)}`
            + `<br><span class="sar-opt-sub">${esc([p.program_name || p.program_code, p.sub_program_name || p.sub_program_code].filter(Boolean).join(' › ')) || '—'}</span></span>`,
        empty: () => 'No projects found', noMatch: 'No matching projects',
        // picking a project fills in its Program and Sub-Program; emptying the box (no item) empties them too
        onChange: p => showParents(p || null),
    });

    // Empty the whole chain (the type is not a SARO, or a new entry is starting)
    function clearProject() {
        projectCombo.reset();
        showParents(null);
    }

    // Show a saved record's project. Until the project list is read the box says "Loading…", and the Program / Sub-Program come from the
    // saved sub-program (S.subs) — which is all a SARO saved before it had a Project has: it shows them with no project, and saving it
    // as it is keeps that sub-program. A project that is no longer on the list (or a list that could not be read) shows as its code.
    function setProject(projectCode, subProgramCode) {
        clearProject();
        const sub = String(subProgramCode ?? '').trim();
        const code = String(projectCode ?? '').trim();
        if (sub) showParents({ sub_program_code: sub, ...(S.subs.find(s => s.sub_program_code === sub) || {}) });
        if (!code) return;
        projectCombo.set(code, 'Loading…');
        loadProjects().then(list => {
            if (projectCombo.value() !== code) return;   // another record was opened meanwhile
            const p = list.find(x => x.project_code === code);
            projectCombo.set(code, p ? projectLabel(p) : code);
            if (p) showParents(p);
        }).catch(() => { if (projectCombo.value() === code) projectCombo.set(code, code); });
    }

    /* ── SARO Part 2: Fund Allocation and Assignment ──────────────────────────────────────────────────────────────────────────────
       Only where the host sets $sarSaroSteps, and only for a SARO (stepsOn): the form is then two steps — Part 1 General Information (everything above) and
       Part 2 this: one card per project the SARO is assigned to — Project (Program and Sub-Program fill in), Approved Budget (the project's Approved Amount on the
       COB for the SARO's fiscal year, read-only: GET /fund_tracking/project-budgets) and the Allocated Amount typed in — then the Supporting Documents.
       To save, at least one project is needed, and every Allocated Amount that IS typed must be within its project's Approved Budget and the
       projects together within the SARO Amount — the amount itself is recommended, not required (a project may be saved with none: it is stored as 0.00)
       (checked here as the user types, and again by the API, which is the one that decides). The cards are sent as `allocations`. A SARO that is already saved only sends its
       cards when they were changed, so editing its wording never asks for Part 2. Each card has its own project picker (makeCombo on its own elements); a card that goes away takes its picker with it. */
    const stepsOn = () => SARO_STEPS && isSaro();
    const round2 = n => Math.round(n * 100) / 100;

    // The Approved Budget of every project for the Fiscal Year on the form: S.budgets = { project_code: amount }, or null when it is not known (not read yet, or it failed)
    function loadBudgets() {
        const fy = $('sar-year').value.trim();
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
        S.allocs.forEach((a, i) => { a.card.querySelector('.sa-title').textContent = 'Project ' + (i + 1); });
        S.allocs.forEach(a => { a.rm.style.visibility = S.allocs.length > 1 ? '' : 'hidden'; });   // the last card cannot be removed — empty it instead
    }

    // Program / Sub-Program of a card, from the project row p ({program_code, program_name, sub_program_code, sub_program_name}) or empty
    function showAllocParents(a, p) {
        const sub = p && p.sub_program_code ? String(p.sub_program_code) : '';
        a.sub.value = sub ? codeName(sub, p.sub_program_name) : '';
        a.subCode = sub;
        a.subName = sub && p.sub_program_name ? String(p.sub_program_name).trim() : '';   // the NAME is what a new SARO's Reference No. carries (refComposed)
        a.program.value = p && p.program_code ? codeName(String(p.program_code), p.program_name) : '';
    }

    function addAlloc(data) {
        data = data || {};
        const n = ++S.allocSeq;
        const card = document.createElement('div');
        card.className = 'sar-alloc-card';
        card.innerHTML = '<div class="sar-alloc-hd"><span class="sa-title"></span>'
            + '<button type="button" class="sar-alloc-rm" title="Remove this project" aria-label="Remove this project">&times;</button></div>'
            + '<div class="sar-alloc-grid">'
            + '<div class="nha-fg"><label>Project <span class="nha-req">*</span></label>'
            +   '<input type="text" class="sa-project" placeholder="Search project name…" autocomplete="off"><input type="hidden" class="sa-code" value=""></div>'
            + '<div class="nha-fg"><label>Program</label><input type="text" class="sa-program" readonly tabindex="-1" placeholder="Fills in from the project" autocomplete="off"></div>'
            + '<div class="nha-fg"><label>Sub-Program</label><input type="text" class="sa-sub" readonly tabindex="-1" placeholder="Fills in from the project" autocomplete="off"></div>'
            + '<div class="nha-fg"><label>Approved Budget (COB)</label><input type="text" class="sa-budget" readonly tabindex="-1" placeholder="—" autocomplete="off"></div>'
            + '<div class="nha-fg"><label>Allocated Amount</label><input type="text" class="sa-amount" inputmode="decimal" placeholder="0.00" autocomplete="off"></div>'
            + '<div></div></div>'
            + '<div class="sar-alloc-note"></div>';
        const q = sel => card.querySelector(sel);
        const a = { n, card, code: q('.sa-code'), project: null, program: q('.sa-program'), sub: q('.sa-sub'), subCode: '', subName: '', budget: q('.sa-budget'),
            amount: q('.sa-amount'), note: q('.sar-alloc-note'), rm: q('.sar-alloc-rm'), combo: null, amt: 0,
            // the FIRST project with no saved amount takes the SARO's remaining balance (its Amount) and follows it until the user types their own (syncAutoAlloc)
            auto: S.allocs.length === 0 && (data.allocated_amount === undefined || data.allocated_amount === null || data.allocated_amount === '') };
        a.combo = makeCombo({
            input: q('.sa-project'), hidden: a.code,
            minChars: () => 0, local: () => true,
            // a project already on another card is not offered again (the API refuses a duplicate too) — nor one that belongs to another SARO, Trust Fund or NDRRMC record (a project belongs to one fund record only)
            source: () => Promise.all([loadProjects(), loadHeld()]).then(([list, held]) => { const used = allocUsed(a); return list.filter(p => !used.has(p.project_code) && (!held.has(p.project_code) || p.project_code === a.code.value)); }),
            match: p => [p.project_code, p.project_name, p.program_code, p.program_name, p.sub_program_code, p.sub_program_name].join(' '),
            key: p => p.project_code,
            label: projectLabel,
            render: (p, qq) => `<span class="nha-ss-opt-label" style="white-space:normal;">${hl(projectLabel(p), qq)}`
                + `<br><span class="sar-opt-sub">${esc([p.program_name || p.program_code, p.sub_program_name || p.sub_program_code].filter(Boolean).join(' › ')) || '—'}</span></span>`,
            empty: () => 'No projects found', noMatch: 'No matching projects',
            onChange: p => { a.project = p || null; showAllocParents(a, p || null); S.allocDirty = true; refFollow(); refreshAllocs(); },   // refFollow: a new SARO's Reference No. carries the first project's Sub-Program
        });
        wireMoneyInput(a.amount);
        a.amount.addEventListener('input', () => { a.auto = false; S.allocDirty = true; syncAmountFromAllocs(); refreshAllocs(); });   // typed over: no longer follows the SARO Amount — and the SARO Amount follows it
        a.rm.addEventListener('click', () => {
            a.combo.destroy();
            card.remove();
            S.allocs = S.allocs.filter(x => x !== a);
            S.allocDirty = true;
            renumberAllocs();
            refFollow();   // the first project may have changed
            if (parseMoney(a.amount.value) > 0) syncAmountFromAllocs();   // a project that held an amount is gone: the SARO Amount follows the total (a blank card changes nothing)
            refreshAllocs();
        });
        $('sar-alloc-list').appendChild(card);
        S.allocs.push(a);
        renumberAllocs();

        // a saved row (or the project an older SARO had): show it — the project list gives the name, Program and Sub-Program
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

    // The Allocated Amount is the SARO's remaining balance — for a SARO being entered, its Amount (SARO Amount 120,000 → Allocated 120,000) — and allocating takes
    // NOTHING off it: there is no "Remaining" (Amount − Allocated) anywhere on the form. Only the FIRST project does this, and only while it has no saved amount; it
    // follows the SARO Amount as that is typed, until the user types an amount of their own in the card. Further projects start blank (their share is typed).
    function syncAutoAlloc() {
        const saro = parseMoney($('sar-amount').value) || 0;
        S.allocs.forEach(a => { if (a.auto) a.amount.value = saro > 0 ? fmtMoney(saro) : ''; });
    }

    // …and the other way round: changing a project's Allocated Amount changes the SARO Amount with it — the SARO Amount becomes what the projects add up to (a single
    // project: its own amount). Only a change the user makes in a card does this (not the auto-fill above, so there is no loop), and nothing happens while the
    // projects add up to nothing (a cleared / 0 card) — the SARO Amount is left as it is rather than blanked.
    function syncAmountFromAllocs() {
        const total = round2(S.allocs.reduce((t, x) => t + (parseMoney(x.amount.value) || 0), 0));
        if (!(total > 0)) return;
        $('sar-amount').value = fmtMoney(total);
        $('sar-amount').classList.remove('sar-invalid');
    }

    // totals + every card's budget and warnings. Cheap: called on every keystroke / pick.
    function allocCalc() {
        const saro = parseMoney($('sar-amount').value) || 0;
        let total = 0;
        S.allocs.forEach(a => { a.amt = parseMoney(a.amount.value) || 0; total += a.amt; });
        return { fy: $('sar-year').value.trim(), saro, total: round2(total) };
    }

    function refreshAllocs() {
        if (!$('sar-alloc-list')) return;
        const c = allocCalc();
        S.allocs.forEach(a => {
            const code = a.code.value, b = budgetOf(code);
            a.budget.value = code && b !== null ? (b > 0 ? fmtMoney(b) : '') : '';
            a.budget.placeholder = !code ? '—' : (b === null ? (S.budgetErr ? 'Could not read the COB' : 'Loading…') : 'None on the COB');
            // The Allocated Amount is recommended, not required: with none typed the card only nudges (amber) and nothing is checked against the COB.
            let msg = '', bad = false, hint = false;
            if (code && !(a.amt > 0)) { msg = 'Recommended: enter how much of this SARO goes to this project. Until then nothing is allocated to it (you can still save).'; hint = true; }
            else if (code && b === null && S.budgetErr) { msg = 'The COB could not be read (' + S.budgetErr + ') — the amount cannot be checked against it yet.'; bad = true; }
            else if (code && b !== null && b <= 0) msg = 'No Approved Budget on the COB for FY ' + c.fy + ' — no budget limit applies to this project.';   // a note only: a project with no Approved Budget is not held to one
            else if (code && b !== null && round2(a.amt - b) > 0) { msg = 'More than the project\'s Approved Budget (' + peso(b) + ') — lower it before saving.'; bad = true; }
            else if (code && b !== null) msg = 'Approved Amount of this project on the COB for FY ' + c.fy + '.';
            if (a.auto && a.amt > 0 && !bad) msg = 'The SARO\'s remaining balance — it follows the SARO Amount until you type your own, which then changes the SARO Amount too.' + (msg ? ' ' + msg : '');
            a.note.textContent = msg;
            a.note.classList.toggle('bad', bad);
            a.note.classList.toggle('hint', hint);
            a.card.classList.toggle('sar-over', bad && a.amt > 0);
        });
        const stat = (label, value, bad) => '<div class="sar-alloc-stat' + (bad ? ' bad' : '') + '"><span>' + esc(label) + '</span><strong>' + value + '</strong></div>';
        $('sar-alloc-sum').innerHTML = stat(idName(), esc($('sar-ref').value.trim() || 'Generated on save'))
            + stat('SARO Amount', peso(c.saro))
            + stat('Allocated', peso(c.total), round2(c.total - c.saro) > 0);   // red only when the projects add up to more than the SARO Amount
    }

    // What stops this SARO being SAVED with its projects, as the user sees it (the API checks the same). [] = nothing.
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
        if (round2(c.total - c.saro) > 0) out.push('The projects add up to ' + peso(c.total) + ', more than the SARO Amount (' + peso(c.saro) + ').');
        return [...new Set(out)];
    }

    // the cards that hold something, as the API wants them (+ the sub-program, which also goes on the SARO itself)
    const allocRows = () => S.allocs.filter(a => a.code.value || a.amount.value.trim())
        .map(a => ({ project_code: a.code.value, allocated_amount: a.amt = parseMoney(a.amount.value) || 0, sub_program: a.subCode }));

    // Is Part 2 sent with this save? A new SARO always sends it; a saved one only when the user touched it, so a spelling fix never asks for Part 2.
    function allocSend() {
        return !S.editId || S.allocDirty;
    }

    // a saved SARO's cards: its allocations, or — for one saved before Part 2 — the single project it had, with no amount yet (that card only counts as changed once the user types)
    function loadAllocs(r) {
        S.allocs.forEach(a => a.combo.destroy());
        S.allocs = [];
        $('sar-alloc-list').innerHTML = '';
        const saved = r && Array.isArray(r.allocations) ? r.allocations : [];
        if (saved.length) saved.forEach(addAlloc);
        else if (r && r.project_code) addAlloc({ project_code: r.project_code, sub_program_code: r.sub_program });
        else addAlloc();
        S.allocDirty = false;
    }

    function emptyAllocs() {
        S.allocs.forEach(a => a.combo.destroy());
        S.allocs = [];
        $('sar-alloc-list').innerHTML = '';
        S.allocDirty = false;
        S.budgets = null; S.budgetFy = ''; S.budgetsPromise = null; S.budgetErr = '';
    }

    // The footer follows the step. A new SARO: Part 1 Next, Part 2 Back | Save Record (it needs its projects). A saved one: Next | Update Record (Part 2 has Back | Update Record).
    function syncButtons() {
        const on = stepsOn();
        const isNew = !S.editId;
        const show = (id, v) => { $(id).style.display = v ? '' : 'none'; };
        show('sar-back', on && S.step === 2);
        show('sar-next', on && S.step === 1);
        show('sar-save', !on || S.step === 2 || !isNew);
        $('sar-next').className = 'nha-btn ' + (isNew ? 'nha-btn-primary' : 'nha-btn-ghost');
    }

    // Make the form show the step it is on (called whenever the type changes or the step does)
    function applySteps() {
        const on = stepsOn();
        if (!on) S.step = 1;
        const body = $('sar-body');
        body.classList.toggle('sar-steps', on);
        body.classList.toggle('sar-step2', on && S.step === 2);
        $('sar-pill1').classList.toggle('active', S.step === 1);
        $('sar-pill1').classList.toggle('done', S.step === 2);
        $('sar-pill2').classList.toggle('active', S.step === 2);
        syncButtons();
    }

    function setStep(n) {
        if (!stepsOn()) return;
        S.step = n;
        applySteps();
        $('sar-body').scrollTop = 0;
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

    /* ── Bank Account No. picker ────────────────────────────────────
       A searchable list over fims.bank_accounts (GET /bank-management/all, read once), the same idea as the Sub-Program picker. What is
       stored in fims.fund_tracking.bank_account_no is the account NUMBER, as text (no FK). On an NCA — its "Designated Bank" — the list and the box
       also show the account's BANK NAME and its TYPE (Current / Savings …, fims.bank_accounts.account_type) and all three are searched
       ("<number> — <bank name> · <type>"); every other type's "Bank Account No." shows and searches the number only. Closed and dormant accounts are listed too. */
    const bankNo = b => String(b.account_number).trim();
    const BANK_TYPES = { CURRENT: 'Current', SAVINGS: 'Savings', NON_DRAWING_SAVINGS: 'Non-Drawing Savings', TIME_DEPOSIT: 'Time Deposit', TRUST: 'Trust', GENERAL: 'General' };
    const bankType = b => BANK_TYPES[String(b.account_type || '').trim().toUpperCase()] || String(b.account_type || '').trim();
    const bankDesc = b => [String(b.bank_name || '').trim(), bankType(b)].filter(Boolean).join(' · ');   // "Land Bank of the Philippines · Savings"
    const bankRich = () => isNca();
    const bankLabel = b => (bankRich() && bankDesc(b) ? bankNo(b) + ' — ' + bankDesc(b) : bankNo(b));
    const bankCombo = makeCombo({
        input: 'sar-bank', hidden: 'sar-bank-no',
        minChars: () => 0, local: () => true,
        source: () => S.banks,
        match: b => (bankRich() ? bankNo(b) + ' ' + bankDesc(b) : bankNo(b)),
        key: bankNo,
        label: bankLabel,
        render: (b, q) => `<span class="nha-ss-opt-code">${hl(bankNo(b), q)}</span>` + (bankRich() && bankDesc(b) ? `<span class="nha-ss-opt-label">${hl(bankDesc(b), q)}</span>` : ''),
        empty: () => 'No bank accounts found', noMatch: 'No matching bank accounts',
        // Every pick (or clear) also syncs sar-bank-id, the real fims.bank_accounts.bank_account_id
        // (see "03 - alter_table/61") — bank_account_no alone can't tell two accounts sharing the
        // same number apart, and is the only thing Check Preparation's auto-fill can act on.
        // …and a change made by the user (a pick, or emptying the box) ends the recommendation for this open
        onChange: () => { S.bankTouched = true; S.bankRecommended = false; syncBankId(); syncBankHint(); },
    });
    /* The RECOMMENDED Designated Bank (12-21, user's request): a NEW NCA opens with a bank account whose type is GENERAL already picked — any one of them (the first Active one in the
       list, which is ordered by account name); when there is none the box stays blank. It is only a suggestion: the user can pick another account or clear the box, and once they have
       (S.bankTouched) it is never put back for this open. Never on an edit (a saved NCA keeps what it has, even nothing), and never on another type — an account recommended for an NCA
       that is then switched to another type goes with it. NOTE: Bank Management's Account Type list (Current / Savings / Non-Drawing Savings / Time Deposit / Trust) has no "General"
       yet, so until an account has that type nothing is recommended. "General" is read loosely — GENERAL, "General Fund", GENERAL_ACCOUNT… (what starts with it). */
    const isGeneralBank = b => /^GENERAL(_|$)/.test(String(b.account_type || '').trim().toUpperCase().replace(/[\s-]+/g, '_'));
    const bankActive = b => (b.status ? String(b.status).trim().toUpperCase() === 'ACTIVE' : !['f', 'false', '0', 'no'].includes(String(b.is_active).toLowerCase()));
    function recommendBank() {
        if (S.editId || S.bankTouched) return;
        if (!isNca() || noBankField()) {
            if (S.bankRecommended) { bankCombo.reset(); $('sar-bank-id').value = ''; S.bankRecommended = false; }   // it was only a suggestion for an NCA
            return;
        }
        if (bankCombo.value()) return;
        const hit = S.banks.find(b => isGeneralBank(b) && bankActive(b));
        if (!hit) return;
        setBank(bankNo(hit), hit.bank_account_id);
        S.bankRecommended = true;
    }
    function syncBankHint() {
        $('sar-bank-hint').textContent = !isNca() ? 'Optional'
            : S.bankRecommended && bankCombo.value() ? 'Recommended — the General account. Change or clear it if this NCA is credited elsewhere'
            : 'Optional — the bank account this NCA is credited to';
    }

    // sar-bank-id follows whatever account number is currently in the box, by matching it against
    // S.banks (the same list the combo searches) — unless the caller already knows the id (populate()
    // restoring a saved record), in which case that wins outright.
    function syncBankId(knownId) {
        if (knownId !== undefined && knownId !== null && knownId !== '') {
            $('sar-bank-id').value = String(knownId);
            return;
        }
        const num = bankCombo.value();
        const hit = num ? S.banks.find(b => bankNo(b) === num) : null;
        $('sar-bank-id').value = hit ? String(hit.bank_account_id) : '';
    }
    // Show the record's saved Bank Account No. A number that is not on the list (typed in free-hand when this was a text box, or imported
    // from a spreadsheet) is shown and saved again exactly as it is, so editing the record never wipes it. bankAccountId — the record's
    // own saved bank_account_id, when it has one (older rows saved before "03 - alter_table/61" don't) — is preferred over re-matching by
    // number, so a number shared by more than one account still restores the exact one that was picked.
    function setBank(value, bankAccountId) {
        const v = String(value ?? '').trim();
        if (v) {
            // the account it resolves to (its own id first, else the number) gives the box its full text; a number that is not on the list is shown as it is
            const hit = (bankAccountId ? S.banks.find(b => String(b.bank_account_id) === String(bankAccountId)) : null) || S.banks.find(b => bankNo(b) === v);
            bankCombo.set(v, hit && bankNo(hit) === v ? bankLabel(hit) : v);
        } else bankCombo.reset();
        syncBankId(bankAccountId);
    }

    /* ── Field logic ────────────────────────────────────────────── */
    const selOpt = id => { const el = $(id); return el.options[el.selectedIndex] || null; };
    // Everything Supplemental-specific on this form (Purpose instead of Name, Supplemental Details, what is
    // sent on save) goes through here, so a host that turns SUPP_FIELDS off — or is not the Supplemental page — gets the plain SARO / NCA form.
    const isSupplemental = () => SUPP_FIELDS && SUPPLEMENTAL_HOST;
    const isOr = () => ((selOpt('sar-type') || {}).dataset?.code || '').trim().toUpperCase() === 'OR';
    const isNca = () => ((selOpt('sar-type') || {}).dataset?.code || '').trim().toUpperCase() === 'NCA';
    const isSaro = () => ((selOpt('sar-type') || {}).dataset?.code || '').trim().toUpperCase() === 'SARO';
    const isNdrrmc = () => ((selOpt('sar-type') || {}).dataset?.code || '').trim().toUpperCase() === 'NDRRMC';
    const isTrustFund = () => ['TRUST FUND', 'TRUST'].includes(((selOpt('sar-type') || {}).dataset?.code || '').trim().toUpperCase());
    // An NCA, an OR, a Trust Fund and an NDRRMC record have NO generated number any more (2026-12-16): the user TYPES it in the one number field (fims.fund_tracking.reference_id)
    // and it is required. A SARO's is still generated (and editable).
    const typedNumber = () => isNca() || isOr() || isNdrrmc() || isTrustFund();
    // what the record's number field is called: the Reference ID of a SARO / Trust Fund / NDRRMC record (the column's own name, fims.fund_tracking.reference_id — the number TYPED on a
    // Funding Registry SARO is its "Reference No.", #sar-refno), the NCA Number of an NCA, the OR No. of an OR
    const idName = () => (isOr() ? 'OR No.' : isNca() ? 'NCA Number' : 'Reference ID');
    // a SARO's / an NCA's own wording for the same fields (the client's SARO and NCA Registries): its Date, Amount (and the SARO's Description); every other type keeps the plain names
    const dateName = () => (isSaro() ? 'SARO Date' : isNca() ? 'NCA Date' : 'Date');
    const amountName = () => (isSaro() ? 'SARO Amount' : isNca() ? 'NCA Amount' : 'Amount');
    const nameName = () => (isSaro() ? 'Purpose / Particulars' : 'Description');
    // Program / Sub-Program / Project: a SARO's fields, and an NDRRMC record's (it has the SARO's input fields) — no other type has them
    const hasProject = () => isSaro() || isNdrrmc();
    // The optional Nature of Fund: a SARO's, on a host that asks for it (SHOW_NATURE). An NCA, an OR and every other host have none.
    const natureOn = () => SHOW_NATURE && isSaro();
    // On a host that asks "What are you adding?": a SARO has no parent at all (the field is not on the form), and an NCA's one
    // field is the SARO it was released under ("SARO", offering SAROs only). Any other host keeps the plain "Parent Fund" field.
    // An NDRRMC record never has a parent, on any host.
    const parentHidden = () => (typeChooserOn() && isSaro()) || isNdrrmc();
    const ncaUnderSaro = () => typeChooserOn() && isNca();
    // An NCA has no Fund Source or Name (on that same host): those fields are not on the form and nothing is saved for them (see
    // syncFields). It does have a Designated Bank — the Bank Account No. field under that name.
    const ncaFieldsHidden = () => ncaUnderSaro();

    // "What are you adding?" — one button per allowed tracking type, standing in for the Tracking Type dropdown (which stays, hidden,
    // as the one place the choice is kept: the rest of the form reads it, and a button just sets it and fires its change event).
    // Only when the host asks for it (TYPE_FIRST) and there is something to choose between.
    const typeChooserOn = () => TYPE_FIRST && S.types.length > 1;
    // A host that allows ONE tracking type (the Trust Funds page: OR only) has nothing to choose: the type is selected for the user
    // (open() picks the first allowed type; an edit loads the record's own) and the Tracking Type field is not shown. It stays in the
    // DOM as the one place the type is kept, exactly as it does behind the "What are you adding?" buttons.
    const typeFixed = () => S.types.length === 1;
    // The OR form: this form held to the OR type (nothing else to choose). Its own fields are fewer — no Bank Account No.
    // (syncFields). An OR edited on a host that offers other types too (the Supplemental page) keeps the full form.
    const orForm = () => (typeFixed() || OR_FORM) && isOr();
    // The SARO of the Funding Registry (the stepper host, `stepsOn()`) has no Bank Account No. either (removed 12-10 at the user's request). An NCA keeps its Designated Bank;
    // the other hosts (SARO Registry, Supplemental Funds, NDRRMC Registry) keep the field. Like the OR form, a record saved earlier with an account number keeps it: the form
    // never sends the two bank keys (see buildPayload).
    const noBankField = () => orForm() || stepsOn();
    function renderTypeChooser() {
        const on = typeChooserOn();
        $('sar-typefirst').style.display = on && !S.typeLocked ? '' : 'none';
        $('sar-type-group').style.display = on || typeFixed() ? 'none' : '';
        if (!on) return;
        $('sar-seg').innerHTML = S.types.map(t => `<button type="button" class="sar-seg-btn" role="radio" aria-checked="false" data-id="${esc(t.id)}">
            <strong>${esc(t.code)}</strong><span>${esc(TYPE_HINTS[t.code] || t.name || '')}</span></button>`).join('');
        syncTypeChooser();
    }
    // shows the dropdown's current value on the buttons (called after anything that sets it)
    function syncTypeChooser() {
        if (!typeChooserOn()) return;
        const cur = $('sar-type').value;
        $('sar-seg').querySelectorAll('.sar-seg-btn').forEach(b => {
            const on = b.dataset.id === cur;
            b.classList.toggle('active', on);
            b.setAttribute('aria-checked', on ? 'true' : 'false');
        });
        $('sar-seg').classList.remove('sar-invalid');
    }

    // What a field is called follows the type (called from syncFields, so on every open / type change): a SARO says SARO Date, SARO Amount and Purpose / Particulars,
    // and shows its read-only Fund Source; an NCA says NCA Date, NCA Amount and Designated Bank (the Bank Account No. picker). Only the wording changes — the
    // fields are the same ones, saved to the same columns.
    function syncLabels() {
        const saro = isSaro(), nca = isNca();
        $('sar-date-label').innerHTML = dateName() + ' <span class="nha-req">*</span>';
        $('sar-amount-label').innerHTML = amountName() + ' <span class="nha-req">*</span>';
        $('sar-name-label').textContent = nameName();
        $('sar-name').placeholder = saro ? 'e.g. Purpose or particulars of this SARO' : 'e.g. Description of this fund record';
        $('sar-fundsrc-group').style.display = saro ? '' : 'none';
        $('sar-bank-label').textContent = nca ? 'Designated Bank' : 'Bank Account No.';
        $('sar-bank').placeholder = nca ? 'Search account number, bank name or type…' : 'Search account number…';
        if (bankCombo.value()) setBank(bankCombo.value(), $('sar-bank-id').value);   // an account already picked: its text follows the type (NCA: number — bank · type)
        recommendBank();                                                              // a new NCA: the General account, if there is one
        syncBankHint();
    }

    // Supplemental Funds show Purpose and Supplemental Details instead of Name.
    // An NCA has no Fund Source or Name: those fields go, and so does whatever was entered in them (a SARO's name must not
    // ride along into an NCA). Its Designated Bank (the Bank Account No. picker) stays.
    function syncFields() {
        const hide = ncaFieldsHidden();
        // On the OR form there is no Bank Account No. (it belongs to the fund the OR was received under): the field goes and
        // the form holds nothing in it. Unlike an NCA it keeps its Description, and an edit never sends it (see buildPayload).
        const noFundSrc = hide || orForm();
        const noBank = noBankField();
        $('sar-fundsrc-row').style.display = noFundSrc ? 'none' : '';
        // the Nature of Fund: a SARO's, on a host that asks for it — any other type holds nothing in it (and it is not sent: see buildPayload)
        $('sar-nature-group').style.display = natureOn() ? '' : 'none';
        if (!natureOn()) $('sar-nature').value = '';
        $('sar-bank-group').style.display = noBank ? 'none' : '';
        // the typed Reference No.: a SARO on the Funding Registry only; any other type holds nothing in it (it is not sent either)
        $('sar-refno-row').style.display = stepsOn() ? '' : 'none';
        if (!stepsOn()) $('sar-refno').value = '';
        // bankCombo.reset() clears the account NUMBER only: the hidden sar-bank-id must go with it, or a record would be saved
        // with the bank_account_id of an account picked while the form was another type (and no number to go with it)
        if (noBank) { bankCombo.reset(); $('sar-bank-id').value = ''; }
        if (hide) $('sar-name').value = '';
        // Program / Sub-Program / Project belong to a SARO and an NDRRMC record only: any other type has no such fields, and a choice made while it was
        // one of those goes with it
        const proj = hasProject();
        $('sar-project-row').style.display = proj && !stepsOn() ? '' : 'none';   // a SARO with Part 2 picks its projects there instead
        $('sar-project-hint').textContent = 'Link this ' + (isNdrrmc() ? 'NDRRMC record' : 'SARO') + ' to a project (optional) — its Program and Sub-Program fill in';
        if (!proj || stepsOn()) clearProject();
        syncLabels();
        applySteps();
        const supp = isSupplemental();
        $('sar-name-group').style.display = supp || hide ? 'none' : '';
        $('sar-purpose-group').style.display = supp ? '' : 'none';
        $('sar-supp-section').style.display = supp ? '' : 'none';
        syncNcaLayout();
    }

    // An NCA has so few fields that, in the usual sections, each would stand alone in a half-width row. On the "What are you adding?"
    // host they are gathered into one "NCA Details" section instead, in the order of the client's NCA Registry — NCA Number, NCA Date, SARO
    // Reference ID, NCA Amount (with the Fiscal Year beside it), the SARO's balance and the Designated Bank — and the usual Tracking
    // Classification / Fiscal Year / Fund Information sections step aside. The field groups are MOVED (not copied), so their ids, values
    // and listeners go with them; leaving NCA puts each back exactly where it was.
    const NCA_FIELDS = ['sar-ref-group', 'sar-date-group', 'sar-parent-group', 'sar-amount-group', 'sar-year-group', 'sar-saro-bal', 'sar-bank-group'];   // in section order
    const NCA_STEP_ASIDE = ['sar-sec-class', 'sar-sec-year', 'sar-sec-fund'];
    const ncaHome = {};
    function syncNcaLayout() {
        const on = ncaFieldsHidden();
        const grid = $('sar-nca-grid');
        if (on === (grid.dataset.on === '1')) return;   // already in the right layout
        grid.dataset.on = on ? '1' : '0';
        if (on) {
            NCA_FIELDS.forEach(id => {
                const el = $(id);
                ncaHome[id] = { parent: el.parentNode, next: el.nextSibling };
                grid.appendChild(el);
            });
        } else {
            NCA_FIELDS.slice().reverse().forEach(id => { const h = ncaHome[id]; h.parent.insertBefore($(id), h.next); });
        }
        $('sar-nca-sec').style.display = on ? '' : 'none';
        NCA_STEP_ASIDE.forEach(id => { $(id).style.display = on ? 'none' : ''; });
        $('sar-amount-hint').textContent = on ? 'Amount of this NCA — deducted from the SARO' : 'Total allotment amount';
    }

    // A SARO's Reference ID is generated (on save, by the API) but can be changed: the saved number on a saved record; on a new one empty ("Generated when saved") unless it is
    // built from the Reference No. (refPreview). An NCA, OR, Trust Fund or NDRRMC record's number is TYPED and required instead (typedNumber): starred, no "generated" wording, nothing looked up.
    // What it is called follows the type (OR No. / NCA Number / Reference ID).
    function syncReference() {
        const input = $('sar-ref'), label = $('sar-ref-label');
        const typed = typedNumber();
        input.readOnly = false;
        input.disabled = false;
        label.innerHTML = idName() + (typed ? ' <span class="nha-req">*</span>' : '');
        input.placeholder = typed ? 'Type the ' + idName() : 'Generated when saved';
        $('sar-rem-ref').textContent = typed
            ? 'Tracking Type, Fiscal Year, Date, Amount and the ' + idName() + ' are required — you type the ' + idName() + ' yourself (it must not be one another record already has)'
            : 'Tracking Type, Fiscal Year, Date and Amount are required — the ' + idName() + ' is generated when you save, or you can type your own (it must not be one another record already has)';
        refPreview();
        refHint();
    }

    // Did the user type their own number? (a new record: anything but empty or the number the form itself built from the Reference No. (composed))
    const refTyped = () => { const t = $('sar-ref').value.trim(); return t !== '' && t !== S.ref.composed; };

    // A NEW Funding Registry SARO's Reference ID = its Reference No. + "-" + the Sub-Program NAME (not its code) of its first project (Part 2), e.g. "DOC-123" +
    // "FOR ISFs Along Danger Zones" → "DOC-123-FOR ISFs Along Danger Zones"; no project (yet) or a project with no Sub-Program → just the Reference No. No Reference
    // No. → '' (the generated number is used instead). A saved record's number is never rebuilt — it is what the record's links and vouchers already show.
    function refComposed() {
        if (!stepsOn() || S.editId) return '';
        const id = $('sar-refno').value.trim();
        if (!id) return '';
        const first = S.allocs.find(a => a.code.value);
        const sub = first ? (first.subName || '') : '';   // a Sub-Program always has a name (fims.sub_program.sub_program_name is NOT NULL)
        return sub ? id + '-' + sub : id;
    }

    // The Reference No. or the project changed: a new SARO's Reference ID follows — unless the user typed a number of their own, or nothing about it changes
    // (no Reference No. before, none now: nothing to rebuild).
    function refFollow() {
        if (S.editId || !stepsOn() || refTyped()) return;
        if (refComposed() === S.ref.composed) return;
        refPreview();
        if (stepsOn()) refreshAllocs();
    }

    // The line under the field: what the number is right now
    function refHint() {
        const t = $('sar-ref').value.trim();
        $('sar-ref-hint').textContent = S.editId ? (t !== S.ref.saved ? 'Changed — it must not be used by another record' : '')
            : typedNumber() ? 'Type it in — it must not be used by another record'
            : refTyped() ? 'Your own number — it must not be used by another record'
            : S.ref.composed ? (S.ref.composed === $('sar-refno').value.trim()
                ? 'Same as the Reference No. — the project\'s Sub-Program is added once it is picked (Part 2). You can change it'
                : 'Reference No. + the project\'s Sub-Program — you can change it')
            : 'Assigned automatically when the record is saved';
    }

    // A new record's number is NOT looked up (2026-12-16: the "next number" that used to be fetched — GET /fund_tracking/next-reference — as soon as the Tracking Type and
    // Fiscal Year were known is gone, at the user's request). A new SARO's Reference ID is empty ("Generated when saved": the API generates it on save) unless the user typed
    // one or it is built from the Reference No. (refComposed). Called when the form opens, the type changes, or the Reference No. / project changes. A saved record is never rebuilt.
    function refPreview() {
        const R = S.ref, input = $('sar-ref');
        if (S.editId) { R.composed = ''; return; }
        if (typedNumber()) {
            // an NCA / OR / Trust Fund / NDRRMC record's number is typed: nothing is built. A number the form itself showed while the type was a SARO (the built one) goes;
            // one the user typed stays.
            const t = input.value.trim();
            if (t !== '' && t === R.composed) input.value = '';
            R.composed = '';
            refHint();
            return;
        }
        if (refTyped()) { refHint(); return; }   // the user typed their own number: it stays — nothing overwritten
        R.composed = '';
        input.value = '';
        // a Reference No. is typed (new Funding Registry SARO): the number is built from it + the project's Sub-Program
        const composed = refComposed();
        if (composed) { R.composed = composed; input.value = composed; }
        refHint();
    }

    // An OR is linked to a Trust Fund — or an NDRRMC record, on a host that allows it (a pick-list); anything else searches any record by SARO ID.
    // On a "What are you adding?" host a SARO has no parent field at all, and an NCA's is "SARO" (see parentHidden / ncaUnderSaro).
    function syncParentMode(keepSelection) {
        const mode = isOr() ? 'trust' : 'search';
        const hidden = mode !== 'trust' && parentHidden();
        const nca = mode !== 'trust' && ncaUnderSaro();
        const kind = hidden ? 'none' : nca ? 'saro' : mode;   // what the field is for right now
        const changed = kind !== S.parentKind;
        S.parentMode = mode;
        S.parentKind = kind;
        $('sar-parent-group').style.display = hidden ? 'none' : '';
        // a SARO has nothing in that row (the Tracking Type is the buttons above), so the row goes with the field — no empty gap
        $('sar-class-row').style.display = hidden ? 'none' : '';
        // an NCA must name its SARO; an OR's parent is always a Trust Fund (or an NDRRMC record), so the field says so
        $('sar-parent-label').innerHTML = nca ? 'SARO Reference ID <span class="nha-req">*</span>' : mode === 'trust' ? OR_PARENT_NAME : 'Parent Fund';
        // with the Tracking Type not shown (a one-type host) the Trust Fund has the whole row to itself
        $('sar-parent-group').style.gridColumn = typeFixed() || LOCK_TYPE ? '1 / -1' : '';
        $('sar-parent').placeholder = mode === 'trust' ? (OR_UNDER_NDRRMC ? 'Select a trust fund or NDRRMC record…' : 'Select a trust fund or search…') : nca ? 'Select the SARO Reference ID…' : 'Search SARO ID…';
        $('sar-parent-hint').textContent = mode === 'trust'
            ? 'Select the ' + OR_PARENT_LOWER + ' this OR is linked to'
            : nca ? 'Select the SARO this NCA was released under'
                  : 'Link this record to its parent fund (optional) — search by SARO ID';
        if (mode === 'trust') loadTrustFunds().catch(() => {});
        else if (nca) loadSaros().catch(() => {});   // read ahead, so the list is there the moment the field is opened
        // a parent picked for another kind of field isn't valid here (a SARO has none; an NCA's must be a SARO); a hidden field never keeps one
        if ((changed && !keepSelection) || hidden) parentCombo.reset();
        syncParentLock();
    }

    // An OR's Trust Fund is not changed here once it is set — it is the one the OR was added under (the "+" on the Trust Fund's row) or
    // already belongs to — so the box shows it, disabled. An OR with NO Trust Fund yet keeps an enabled box: that is how one is picked
    // for it. (The hidden id stays in sar-parent-id and is saved as it is.) Call after anything that sets or clears the parent.
    function syncParentLock() {
        const locked = S.parentMode === 'trust' && $('sar-parent-id').value !== '';
        $('sar-parent').disabled = locked;
        if (S.parentMode === 'trust') {
            $('sar-parent-hint').textContent = locked ? 'The ' + OR_PARENT_LOWER + ' this OR is recorded under' : 'Select the ' + OR_PARENT_LOWER + ' this OR is linked to';
        }
    }

    /* ── NCA under a SARO: what the SARO has left ───────────────────
       The amount of an NCA is deducted from the SARO it is released under:
           unreleased SARO amount = SARO amount − every NCA released under it (this one included).
       The SARO's stored Amount is never rewritten — it stays the original allotment (the Fund Sourcing dashboard already works out
       "available funds" as SARO total − NCA total, so writing the deduction into the SARO would deduct it twice). The registry's
       "Unreleased" column is the same sum. Here it is shown live while the NCA is being entered, and an NCA that is more than the SARO has left
       cannot be saved (save() refuses it, and so does the API — a SARO may never go negative). The SARO's NCAs are read once per pick (GET /fund_tracking/read/{id}); when an
       NCA is being edited its own saved amount is left out of "already released", since the amount typed replaces it. */
    const peso = v => '₱ ' + fmtMoney(v);
    async function syncSaroBalance() {
        const box = $('sar-saro-bal');
        const pid = Number($('sar-parent-id').value) || 0;
        if (!ncaUnderSaro() || !pid) { S.saroBalSeq++; box.style.display = 'none'; return; }

        if (S.saroBal.id !== pid) {
            const mine = ++S.saroBalSeq;
            box.className = 'sar-saro-bal';
            box.style.display = '';
            box.textContent = 'Reading the SARO…';
            try {
                const d = (await api(U.read(pid))).data || {};
                if (mine !== S.saroBalSeq) return;                       // a newer pick (or a close) superseded this read
                // every live NCA under the SARO counts — the same set the API checks the limit against
                const others = (Array.isArray(d.children) ? d.children : []).filter(c => typeCodeOf(c) === 'NCA' && Number(c.id) !== S.editId);
                S.saroBal = {
                    id: pid,
                    ref: d.reference_id || '#' + pid,
                    amount: parseFloat(d.amount) || 0,
                    released: others.reduce((s, c) => s + (parseFloat(c.amount) || 0), 0),
                };
            } catch (e) {
                if (mine !== S.saroBalSeq) return;
                box.textContent = 'Could not read the SARO\'s amount: ' + e.message;
                return;
            }
        }

        const b = S.saroBal;
        const typed = parseMoney($('sar-amount').value);
        const nca = isNaN(typed) ? 0 : typed;
        const current = b.amount - b.released - nca;
        const row = (label, value, cls = '') => `<div class="sar-bal-row ${cls}"><span>${label}</span><b>${esc(value)}</b></div>`;
        box.className = 'sar-saro-bal' + (current < 0 ? ' sar-bal-over' : '');
        box.style.display = '';
        box.innerHTML = row('SARO Amount <span class="sar-hint" style="display:inline;margin:0 0 0 4px;">' + esc(b.ref) + '</span>', peso(b.amount))
            + (b.released ? row('Less: NCAs already released', '− ' + peso(b.released), 'sar-bal-less') : '')
            + row('Less: this NCA', '− ' + peso(nca), 'sar-bal-less')
            + row('Unreleased SARO Amount', peso(current), 'sar-bal-total')
            + (current < 0 ? `<div class="sar-bal-warn">This NCA is ${esc(peso(-current))} more than the SARO has left — it cannot be saved. Lower the amount to ${esc(peso(b.amount - b.released))} or less.</div>` : '');
    }

    // The most this NCA can be: what its SARO has left (null while the SARO is unknown). The API enforces the same limit.
    const saroLeft = () => (S.saroBal.id !== null && S.saroBal.id === (Number($('sar-parent-id').value) || 0)) ? S.saroBal.amount - S.saroBal.released : null;

    /* ── Supplemental Details ───────────────────────────────────── */
    // Working days from `from` through the day BEFORE `to` (the pricing sheet's NETWORKDAYS(from, to-1, holidays)).
    // The holiday list is the same one amortization-form.php uses — extend both yearly.
    const HOLIDAYS = new Set([
        '2025-12-24', '2025-12-25', '2025-12-29', '2025-12-30', '2025-12-31',
        '2026-01-01', '2026-01-02', '2026-02-17', '2026-04-02', '2026-04-03', '2026-04-09',
        '2026-05-01', '2026-06-12', '2026-08-19', '2026-08-21', '2026-08-31', '2026-11-02',
        '2026-11-30', '2026-12-08', '2026-12-24', '2026-12-25', '2026-12-30', '2026-12-31',
    ]);
    const ymd = d => d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0') + '-' + String(d.getDate()).padStart(2, '0');

    function workdays(from, to) {
        const re = /^\d{4}-\d{2}-\d{2}$/;
        if (!re.test(from) || !re.test(to)) return '';
        const a = from.split('-').map(Number), b = to.split('-').map(Number);
        const cur = new Date(a[0], a[1] - 1, a[2]);
        const last = new Date(b[0], b[1] - 1, b[2] - 1);
        let n = 0;
        for (; cur <= last; cur.setDate(cur.getDate() + 1)) {
            const dow = cur.getDay();
            if (dow !== 0 && dow !== 6 && !HOLIDAYS.has(ymd(cur))) n++;
        }
        return n;
    }

    const sv = f => $('sar-supp-' + f).value;

    function suppRecalc() {
        $('sar-supp-days_fmd').value = workdays(sv('date_received'), sv('date_forwarded_ndrrmc'));
        $('sar-supp-days_ndrrmc').value = workdays(sv('date_forwarded_ndrrmc'), sv('date_forwarded_op'));
        $('sar-supp-days_op').value = workdays(sv('date_forwarded_op'), sv('date_approved_op'));
        const parts = ['days_fmd', 'days_ndrrmc', 'days_op'].map(sv);
        $('sar-supp-days_total').value = parts.every(v => v === '') ? '' : parts.reduce((sum, v) => sum + (Number(v) || 0), 0);
    }

    // The Status dropdown only offers Approved / Denied; with neither chosen the request is Pending. Entering a Date
    // of OP Approval picks Approved for you (unless a status was chosen by hand — data-manual); clearing it goes
    // back to Pending. DENIED is only ever set by hand: no date says "denied".
    function suppSyncStatus() {
        const sel = $('sar-supp-status');
        if (sel.value === 'DENIED' || sel.dataset.manual === '1') return;
        sel.value = sv('date_approved_op') ? 'APPROVED' : '';
    }

    // What is saved. Approved / Denied as chosen; while Pending the stored status still records how far the request
    // has got (In Process → At NDRRMC → At OP) from the routing dates, which the dashboard counts.
    function suppStatusValue() {
        const chosen = sv('status');
        if (chosen === 'APPROVED' || chosen === 'DENIED') return chosen;
        return (sv('date_forwarded_op') || sv('date_approved_op')) ? 'AT_OP' : sv('date_forwarded_ndrrmc') ? 'AT_NDRRMC' : 'IN_PROCESS';
    }

    const suppTouched = () =>
        ['status', 'region', 'budget', 'date_received', 'date_forwarded_ndrrmc', 'date_forwarded_op', 'date_approved_op'].some(f => sv(f).trim() !== '');

    function buildSupplemental() {
        const num = f => { const n = parseInt(sv(f), 10); return isNaN(n) ? null : n; };
        return {
            status: suppStatusValue(),
            regional_office: sv('region') || null,
            budgetary_requirement: parseMoney(sv('budget')) || null,
            date_received: sv('date_received') || null,
            date_forwarded_ndrrmc: sv('date_forwarded_ndrrmc') || null,
            days_fmd: num('days_fmd'),
            date_forwarded_op: sv('date_forwarded_op') || null,
            days_ndrrmc: num('days_ndrrmc'),
            date_approved_op: sv('date_approved_op') || null,
            days_op: num('days_op'),
            days_total: num('days_total'),
        };
    }

    function populateSupplemental(s) {
        const statusSel = $('sar-supp-status');
        statusSel.value = (s.status === 'APPROVED' || s.status === 'DENIED') ? s.status : '';   // In Process / At NDRRMC / At OP are "Pending"
        // Denied, or Approved with no approval date, was set by hand — keep it when the dates change later
        statusSel.dataset.manual = (s.status === 'DENIED' || (s.status === 'APPROVED' && !s.date_approved_op)) ? '1' : '';

        const region = $('sar-supp-region');
        if (s.regional_office && ![...region.options].some(o => o.value === s.regional_office)) region.appendChild(opt(s.regional_office, s.regional_office));
        region.value = s.regional_office || '';

        $('sar-supp-budget').value = s.budgetary_requirement != null ? fmtMoney(s.budgetary_requirement) : '';
        ['date_received', 'date_forwarded_ndrrmc', 'date_forwarded_op', 'date_approved_op'].forEach(f => { $('sar-supp-' + f).value = s[f] ? String(s[f]).slice(0, 10) : ''; });
        ['days_fmd', 'days_ndrrmc', 'days_op', 'days_total'].forEach(f => { $('sar-supp-' + f).value = s[f] == null ? '' : s[f]; });
    }

    /* ── Supporting Documents ───────────────────────────────────────
       Files upload one at a time via POST /upload/file (the document name is taken from the file); the saved
       record is written FIRST and only then are the documents grouped (POST /upload/multi-upload → a new
       multiple_node_id, PATCHed onto the record) — doing it the other way round left orphaned file rows behind
       whenever the record itself was rejected. Editing a record only re-groups its documents if they changed. */
    const DZ_ICON = '<svg fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M7 16a4 4 0 01-.88-7.903A5 5 0 1115.9 6H16a5 5 0 011 9.9M12 12v9m0-9l-3 3m3-3l3 3"/></svg>';

    function fmtSize(bytes) { return bytes >= 1048576 ? (bytes / 1048576).toFixed(1) + ' MB' : Math.ceil(bytes / 1024) + ' KB'; }

    // `list` is the container to add the row to — the SARO's own list by default, or an NCA row's own
    function addDocRow(label, list) {
        const row = document.createElement('div');
        row.className = 'sar-doc-row';
        row.dataset.idx = ++S.docSeq;
        row.innerHTML = `
            <div>
                <label class="sar-doc-label">${esc(label || 'Supporting Document')}</label>
                <div class="sar-dz">
                    <input type="file" accept=".pdf,.doc,.docx,.xls,.xlsx,.jpg,.jpeg,.png">
                    ${DZ_ICON}
                    <p>Drag &amp; drop a file, or click to browse</p>
                    <small>Max 25MB · PDF, DOC, XLS, JPG, PNG</small>
                </div>
                <div class="sar-chip"><span class="sar-chip-name"></span><span class="sar-chip-size"></span><button type="button" class="sar-chip-x">&#10005; Remove</button></div>
                <input type="text" class="sar-doc-link" placeholder="e.g. https://drive.google.com/…" style="display:none;margin-top:8px;">
                <p class="sar-doc-note"></p>
                <input type="hidden" class="sar-doc-name" value="">
            </div>
            <button type="button" class="sar-doc-rm" title="Remove this row" aria-label="Remove this row">
                <svg width="15" height="15" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12"/></svg>
            </button>`;
        (list || $('sar-docs')).appendChild(row);
        return row;
    }

    // A document that is already attached (edit mode): there is no local File to re-select, so the row goes straight
    // to its chip with the stored name / link — which is exactly what getDocs() reads.
    function addExistingDocRow(name, link, viewUrl) {
        const row = addDocRow(name || 'Supporting Document');
        row.querySelector('.sar-doc-name').value = name || '';
        row.querySelector('.sar-doc-link').value = link || '';
        row.querySelector('.sar-dz').style.display = 'none';
        const nameEl = row.querySelector('.sar-chip-name');
        const url = viewUrl || (/^https?:\/\//i.test(link || '') ? link : '');
        if (url) {
            const a = document.createElement('a');
            a.className = 'sar-chip-name';
            a.href = url; a.target = '_blank'; a.rel = 'noopener';
            a.textContent = name || 'Supporting Document';
            nameEl.replaceWith(a);
        } else {
            nameEl.textContent = name || 'Supporting Document';
        }
        row.querySelector('.sar-chip-size').textContent = 'Previously uploaded';
        row.querySelector('.sar-chip').style.display = 'flex';
        return row;
    }

    function docNote(row, message, isError) {
        const n = row.querySelector('.sar-doc-note');
        n.textContent = message || '';
        n.className = 'sar-doc-note' + (isError ? ' error' : '');
        n.style.display = message ? 'block' : 'none';
    }

    async function processFile(row, file) {
        docNote(row, '', false);
        // the document name always comes from the file itself — set up front so it survives an oversize fallback
        row.querySelector('.sar-doc-name').value = file.name.replace(/\.[^./]+$/, '');
        if (row.closest('#sar-docs')) S.docsDirty = true;   // (an NCA's documents are new by definition — no "changed" flag)

        if (file.size > MAX_BYTES) {
            row.querySelector('.sar-dz').style.display = 'none';
            row.querySelector('.sar-chip').style.display = 'none';
            const link = row.querySelector('.sar-doc-link');
            link.style.display = 'block';
            link.focus();
            docNote(row, 'That file is ' + fmtSize(file.size) + ', which is over the 25MB limit. Please provide a link instead.', true);
            return;
        }

        const dz = row.querySelector('.sar-dz');
        dz.classList.add('uploading');
        docNote(row, 'Uploading…', false);
        const fd = new FormData();
        fd.append('file', file);
        try {
            const json = await api(U.upload, { method: 'POST', body: fd });
            row.querySelector('.sar-doc-link').value = json.link;
            row.querySelector('.sar-chip-name').textContent = file.name;
            row.querySelector('.sar-chip-size').textContent = fmtSize(file.size);
            dz.style.display = 'none';
            row.querySelector('.sar-chip').style.display = 'flex';
            docNote(row, '', false);
        } catch (e) {
            docNote(row, e.message || 'Upload failed. Please try again or use a link instead.', true);
        } finally {
            dz.classList.remove('uploading');
        }
    }

    function clearDocFile(row) {
        row.querySelector('.sar-doc-name').value = '';
        row.querySelector('.sar-doc-link').value = '';
        const file = row.querySelector('input[type="file"]');
        if (file) file.value = '';
        row.querySelector('.sar-chip').style.display = 'none';
        row.querySelector('.sar-dz').style.display = 'block';
        docNote(row, '', false);
        if (row.closest('#sar-docs')) S.docsDirty = true;
    }

    // the documents in one list (the SARO's own by default)
    function getDocs(list) {
        return [...(list || $('sar-docs')).querySelectorAll('.sar-doc-row')].map(row => ({
            document_name: row.querySelector('.sar-doc-name').value.trim(),
            link: row.querySelector('.sar-doc-link').value.trim(),
        })).filter(d => d.document_name || d.link);
    }

    // Wires one document list (drag & drop, remove, "Add Document"); the SARO's own list and every NCA row's list use it.
    function wireDocList(list, addBtn) {
        const own = list.id === 'sar-docs';   // only the SARO's own list feeds the "documents changed" flag
        list.addEventListener('change', e => {
            if (e.target.matches('input[type="file"]') && e.target.files && e.target.files[0]) processFile(e.target.closest('.sar-doc-row'), e.target.files[0]);
        });
        list.addEventListener('input', e => { if (own && e.target.matches('.sar-doc-link')) S.docsDirty = true; });
        list.addEventListener('dragover', e => { const dz = e.target.closest('.sar-dz'); if (dz) { e.preventDefault(); dz.classList.add('drag-over'); } });
        list.addEventListener('dragleave', e => { const dz = e.target.closest('.sar-dz'); if (dz) dz.classList.remove('drag-over'); });
        list.addEventListener('drop', e => {
            const dz = e.target.closest('.sar-dz');
            if (!dz) return;
            e.preventDefault();
            dz.classList.remove('drag-over');
            if (e.dataTransfer.files && e.dataTransfer.files[0]) processFile(dz.closest('.sar-doc-row'), e.dataTransfer.files[0]);
        });
        list.addEventListener('click', e => {
            if (e.target.closest('.sar-chip-x')) clearDocFile(e.target.closest('.sar-doc-row'));
            else if (e.target.closest('.sar-doc-rm')) { e.target.closest('.sar-doc-row').remove(); if (own) S.docsDirty = true; }
        });
        addBtn.addEventListener('click', () => { addDocRow(undefined, list); if (own) S.docsDirty = true; });
    }

    const wireDocs = () => wireDocList($('sar-docs'), $('sar-doc-add'));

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
            console.warn('[sar attachDocs]', e);
            toast('The record was saved, but its supporting documents could not be attached: ' + e.message, 'warning');
        }
    }

    // A SARO with Part 2: the documents go up BEFORE the save and travel with it as multiple_node_id (one save, not a second change afterwards). Returns undefined (nothing changed), null (they were all removed) or the new node id.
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

    /* ── Payload ────────────────────────────────────────────────── */
    // Every field is always sent: null clears an optional id / code on update and is simply left out on create;
    // '' clears a text field (the API stores it as NULL).
    function buildPayload() {
        const v = id => $(id).value.trim();
        const supp = isSupplemental();
        const intOrNull = id => { const n = parseInt(v(id), 10); return isNaN(n) ? null : n; };
        const payload = {
            tracking_type_id: intOrNull('sar-type'),
            fiscal_year: intOrNull('sar-year'),
            date: v('sar-date'),                                            // typed in (YYYY-MM-DD) — nothing fills it in
            parent_id: parentHidden() ? null : intOrNull('sar-parent-id'),   // a SARO has no parent (null also clears one on update)
            description: supp ? null : v('sar-name'),                       // a Supplemental record has no description — its Purpose is the text
            amount: parseMoney(v('sar-amount')) || null,
            bank_account_no: v('sar-bank-no'),
            bank_account_id: intOrNull('sar-bank-id'),
            reference_no: v('sar-refno'),                                   // typed (blank clears it); only a Funding Registry SARO sends it — see below
        };
        // Purpose: the typed text for a Supplemental record, null (clears it) for any other. With SUPP_FIELDS off the field is
        // not on the form at all, so the key is left out and a record's stored purpose is left exactly as it is.
        if (SUPP_FIELDS) payload.purpose = supp ? v('sar-purpose') : null;
        // The Reference ID: a new record sends the number that is in the field — one the user typed (the API keeps it unless another record has it) or the one built from the
        // Reference No. An empty one is not sent: the API generates it on save. A saved record sends its number only when the user changed it.
        // (An NCA / OR / Trust Fund / NDRRMC record's number is typed and required — need() — and always goes as typed.)
        const refVal = v('sar-ref');
        if (!S.editId) {
            if (typedNumber() || refVal) payload.reference_id = refVal;
        } else if (refVal !== S.ref.saved) payload.reference_id = refVal;
        // Project and its Sub-Program: a SARO's / NDRRMC record's pick (null clears them on update). Any other type has no such fields on the form, so
        // the keys are left out and whatever the record already has stays exactly as it is.
        if (stepsOn()) {
            // Part 2 owns a SARO's projects: `allocations` is the whole set. The SARO's own project_code / sub_program follow the FIRST project (what the older screens still show).
            if (allocSend()) {
                const rows = allocRows();
                payload.allocations = rows.map(r => ({ project_code: r.project_code, allocated_amount: r.allocated_amount }));
                payload.project_code = rows[0] ? rows[0].project_code : null;
                payload.sub_program = rows[0] ? (rows[0].sub_program || null) : null;
            }
        } else if (hasProject()) {
            payload.project_code = projectCombo.value() || null;
            payload.sub_program = $('sar-sub-code').value || null;
        }
        // The Nature of Fund: a SARO's pick (null clears it on update). Any other type / host leaves the key out, so whatever the record already has stays as it is.
        if (natureOn()) payload.nature_of_fund_id = intOrNull('sar-nature');
        if (supp && (suppTouched() || S.hadSupp)) payload.supplemental = buildSupplemental();
        // The OR form and a Funding Registry SARO have no Bank Account No., so neither key is sent: a new one has none, and a record
        // saved earlier with one keeps it exactly as it is (null would clear it).
        if (noBankField()) { delete payload.bank_account_no; delete payload.bank_account_id; }
        if (!stepsOn()) delete payload.reference_no;   // the typed Reference No. belongs to a Funding Registry SARO only: any other form leaves a saved one alone
        // The Supplemental Fund Tracking page saves every record as a Supplemental fund; no other host sends the key, so an edit never changes the flag
        if (SUPPLEMENTAL_HOST) payload.is_supplemental = true;
        return payload;
    }

    /* ── Open / populate / close ────────────────────────────────── */
    function setMode() {
        // a host that fixes the type on every open (LOCK_TYPE) has the form named for it: "NCA — New Entry"
        // (S.titleHint is the type the host asked for, used until the type list has been read)
        const name = LOCK_TYPE
            ? (S.types.length > 1 && $('sar-type').value ? ((selOpt('sar-type') || {}).dataset?.code || FORM_NAME) : (S.titleHint || FORM_NAME))
            : FORM_NAME;
        $('sar-title').textContent = name + (S.editId ? ' — Edit Entry' : ' — New Entry');
        $('sar-save').textContent = S.editId ? 'Update Record' : 'Save Record';
    }

    function resetForm() {
        $('sar-form').reset();
        showErr('');
        $('sar-save').disabled = false;                  // a type that was missing from the database last time (open) switched it off
        parentCombo.reset();
        clearProject();
        S.projectsPromise = null;                        // the Project list is read again for this open: projects may have been added since
        S.heldPromise = null;                            // …and so is the list of the projects another SARO has
        bankCombo.reset();
        $('sar-bank-id').value = '';
        S.bankTouched = false; S.bankRecommended = false;   // the last form's choice (or recommendation) is gone — see recommendBank()
        $('sar-docs').innerHTML = '';
        emptyAllocs();                                   // Part 2: the cards of the last SARO (and their pickers) go
        S.step = 1;
        $('sar-form').querySelectorAll('.sar-invalid').forEach(el => el.classList.remove('sar-invalid'));
        delete $('sar-supp-status').dataset.manual;
        delete $('sar-ref').dataset.mode;
        delete $('sar-ref').dataset.auto;
        S.docsDirty = false;
        S.hadSupp = false;
        S.ref.saved = ''; S.ref.composed = '';   // the number shown for the last record is gone
        S.trustPromise = null;
        S.saroPromise = null;
        S.parentMode = 'search';
        S.parentKind = '';
        $('sar-parent').disabled = false;                // the last OR's locked Trust Fund must not carry over (syncParentLock sets it again)
        S.typeLocked = false;
        S.saroBal = { id: null, ref: '', amount: 0, released: 0 };   // read again for this open: its NCAs may have changed since
        S.saroBalSeq++;
        $('sar-saro-bal').style.display = 'none';
    }

    // select `value`, adding an option for it first when the list doesn't have it (a year / type retired since the record was saved)
    function selectValue(id, value, text) {
        const el = $(id);
        if (value === null || value === undefined || value === '') { el.value = ''; return; }
        if (![...el.options].some(o => String(o.value) === String(value))) el.appendChild(opt(value, text ?? String(value)));
        el.value = String(value);
    }

    function populate(r) {
        const type = r.tracking_type;
        selectValue('sar-type', r.tracking_type_id, type ? type.fund_tracking_code : null);
        syncParentMode(true);

        const par = (r.parent || [])[0];
        if (r.parent_id && par && !parentHidden()) {
            parentCombo.set(par.id, (par.reference_id || '#' + par.id) + ' (' + String(par.tracking_type?.fund_tracking_code || 'N/A').toUpperCase() + ')');
            if (S.parentMode === 'trust') {
                loadTrustFunds().then(list => {
                    const hit = list.find(t => Number(t.id) === Number(r.parent_id));
                    if (hit && Number($('sar-parent-id').value) === Number(r.parent_id)) $('sar-parent').value = trustLabel(hit);
                }).catch(() => {});
            }
        }
        syncParentLock();

        $('sar-year').value = r.fiscal_year != null ? String(r.fiscal_year) : '';
        $('sar-date').value = r.date ? String(r.date).slice(0, 10) : '';
        // a nature that is not on the list (a retired one, or one this host leaves out) is added to it, so an edit still shows what the record has
        selectValue('sar-nature', r.nature_of_fund_id, r.nature_of_fund ? r.nature_of_fund.name : null);
        syncFields();
        syncReference();

        // the saved project, with its Program and Sub-Program (see setProject) — a SARO on a $sarSaroSteps host has Part 2 instead: its cards
        if (stepsOn()) {
            loadAllocs(r);
            applySteps();
        } else if (hasProject()) {
            setProject(r.project_code, r.sub_program);
        }

        $('sar-ref').value = r.reference_id || '';
        S.ref.saved = r.reference_id || '';                // what the record had when it was opened: it is sent only if the user changes it
        $('sar-refno').value = r.reference_no || '';
        refHint();
        $('sar-name').value = r.description || '';
        $('sar-purpose').value = r.purpose || '';
        $('sar-amount').value = r.amount != null ? fmtMoney(r.amount) : '';
        if (stepsOn()) { syncAutoAlloc(); refreshAllocs(); }   // (the cards were loaded before the amount was set)
        if (!noBankField()) setBank(r.bank_account_no, r.bank_account_id);   // the OR form and a Funding Registry SARO have no Bank Account No. (syncFields)
        syncSaroBalance();   // an NCA being edited: its SARO's amount, with this NCA's amount deducted

        S.hadSupp = !!r.supplemental;
        if (isSupplemental() && r.supplemental) populateSupplemental(r.supplemental);

        const docs = (r.file_attachments || []).filter(a => !a.deleted_at && a.file_meta && !a.file_meta.deleted_at);
        if (docs.length) docs.forEach(a => addExistingDocRow(a.file_meta.document_name, a.file_meta.link, a.file_meta.view_url));
        else addDocRow();
    }

    // opts.type — a new entry starts with this tracking type (its code, e.g. 'NCA') instead of the first allowed one; ignored when editing.
    // opts.parent — a new NCA starts with this record already picked as its SARO ({ id, reference_id, type }): the "+" on a SARO's
    //               NCA Received cell in the registry. A new OR starts with this Trust Fund already picked as its Parent Fund
    //               ({ id, reference_id, agency_name }): the "+" on a Trust Fund's OR Total cell on the Trust Funds page. Only for an NCA /
    //               an OR (the types that have a parent field to fill); ignored when editing.
    async function open(id, opts = {}) {
        if (S.opening) return;
        S.opening = true;
        window.PagePreloader?.show();
        try {
            resetForm();
            S.editId = id ? Number(id) : null;
            S.typeLocked = LOCK_TYPE;                    // the host names the type: there is nothing to choose, on a new entry or an edit
            S.titleHint = LOCK_TYPE && !id && opts && opts.type ? String(opts.type).trim().toUpperCase() : '';
            setMode();
            $('sar-overlay').classList.add('open');
            $('sar-body').scrollTop = 0;

            await ensureLookups();

            if (S.editId) {
                try {
                    populate((await api(U.read(S.editId))).data);
                } catch (e) {
                    toast('Could not load record #' + S.editId + ': ' + e.message, 'error');
                    close();
                    return;
                }
            } else {
                // a new entry starts as the first allowed type (the Fiscal Year and the Date are left for the user to type)
                if (S.types[0]) $('sar-type').value = String(S.types[0].id);
                if (opts && opts.type) {                                  // …or this one, when the caller says so (the SARO / NCA tab)
                    const want = S.types.find(t => t.code === String(opts.type).trim().toUpperCase());
                    if (want) $('sar-type').value = String(want.id);
                    // opened with a type — a SARO from the "+" in the SARO ID header, an NCA from the "+" beside a SARO's NCA Received amount:
                    // nothing is left to choose, so "What are you adding?" stays out of the way. (Edit keeps it.)
                    S.typeLocked = LOCK_TYPE || !!want;
                    // a host that fixes the type must not fall back to the first allowed one (that would save a different kind of record under
                    // this title): the type asked for is not in the database, so say so and keep Save off
                    if (LOCK_TYPE && !want) {
                        $('sar-type').value = '';
                        $('sar-save').disabled = true;
                        showErr('The ' + String(opts.type).trim().toUpperCase() + ' tracking type is not set up in the system yet, so a record cannot be saved here.');
                    }
                }
                syncParentMode(true);
                // an NCA opened from a SARO's "+": that SARO is already picked (same label the search list gives it); the balance
                // box below then reads it
                if (opts && opts.parent && opts.parent.id && isNca() && !parentHidden()) {
                    parentCombo.set(opts.parent.id, (opts.parent.reference_id || '#' + opts.parent.id)
                        + ' (' + String(opts.parent.type || 'SARO').toUpperCase() + ')');
                } else if (opts && opts.parent && opts.parent.id && isOr() && S.parentMode === 'trust') {
                    // an OR opened from a Trust Fund's "+": that Trust Fund is already picked, labelled as the pick-list labels it
                    parentCombo.set(opts.parent.id, trustLabel(opts.parent));
                }
                syncParentLock();
                syncFields();
                syncReference();
                syncSaroBalance();
                addDocRow();
            }
            if (stepsOn()) { if (!S.allocs.length) addAlloc(); applySteps(); }   // a SARO: Part 2 starts with one empty card
            setMode();           // the title names the type the form opened with (LOCK_TYPE hosts)
            syncTypeChooser();   // the buttons show the type the form opened with (set above, or by populate())
            $('sar-typefirst').style.display = typeChooserOn() && !S.typeLocked ? '' : 'none';   // shown or hidden for THIS open
        } finally {
            S.opening = false;
            window.PagePreloader?.hide();
        }
    }

    function close() {
        $('sar-overlay').classList.remove('open');
        parentCombo.hide();
        projectCombo.hide();
        bankCombo.hide();
        S.allocs.forEach(a => a.combo.hide());
    }

    /* ── Save ───────────────────────────────────────────────────── */
    // Part 1's required fields (and an NCA's amount against its SARO's balance). Shows what is wrong and returns false, or returns true.
    function validatePart1() {
        showErr('');

        const form = $('sar-form');
        form.querySelectorAll('.sar-invalid').forEach(el => el.classList.remove('sar-invalid'));
        const missing = [];
        const need = (id, label, bad) => { if (bad) { $(id).classList.add('sar-invalid'); missing.push(label); } };
        need(typeChooserOn() ? 'sar-seg' : 'sar-type', typeChooserOn() ? 'What you are adding (SARO or NCA)' : 'Tracking Type', !$('sar-type').value);
        // an NCA must name the SARO it was released under, and release something from it (an amount above zero)
        need('sar-parent', 'SARO Reference ID', ncaUnderSaro() && !$('sar-parent-id').value);
        // a SARO's number can be changed, but a saved record cannot lose it (a new SARO left empty is simply generated) — an NCA / OR / Trust Fund / NDRRMC record's is typed and always required
        need('sar-ref', idName(), typedNumber() ? $('sar-ref').value.trim() === '' : !!S.editId && S.ref.saved !== '' && $('sar-ref').value.trim() === '');
        // Fiscal Year is typed: a 4-digit year in the range the API accepts. Date is picked: it must be filled in.
        const yr = Number($('sar-year').value);
        need('sar-year', 'Fiscal Year (a 4-digit year)', !/^\d{4}$/.test($('sar-year').value) || yr < 1900 || yr > 2200);
        need('sar-date', dateName(), !$('sar-date').value);
        need('sar-amount', amountName(), isNaN(parseMoney($('sar-amount').value)) || (ncaUnderSaro() && !(parseMoney($('sar-amount').value) > 0)));
        if (missing.length) { showErr('Please fill in the required fields: ' + missing.join(', ').replace(/\.$/, '') + '.'); return false; }   // a label that ends in a period ("Reference No.") is not doubled

        // an NCA cannot release more than its SARO has left — the SARO would go negative (the API refuses it too)
        if (ncaUnderSaro()) {
            const left = saroLeft(), typed = parseMoney($('sar-amount').value);
            if (left !== null && Math.round((typed - left) * 100) > 0) {
                $('sar-amount').classList.add('sar-invalid');
                showErr(`This NCA (${peso(typed)}) is more than SARO ${S.saroBal.ref} has left (${peso(Math.max(left, 0))}). Lower the amount to ${peso(Math.max(left, 0))} or less.`);
                return false;
            }
        }
        return true;
    }

    async function save(ev) {
        if (ev) ev.preventDefault();
        if (S.saving) return;
        if (!validatePart1()) return;
        // Part 2 has to stand up on its own when it goes with this save (the API checks the same)
        if (stepsOn() && allocSend()) {
            const problems = allocProblems();
            if (problems.length) { setStep(2); return showErr(problems.join(' ')); }
        }

        const btn = $('sar-save');
        const label = btn.textContent;
        S.saving = true;
        btn.disabled = true;
        btn.textContent = S.editId ? 'Updating…' : 'Saving…';
        window.PagePreloader?.show();
        try {
            const payload = buildPayload();
            if (stepsOn()) {
                const node = await uploadDocs();
                if (node !== undefined) payload.multiple_node_id = node;
            }
            const wasEdit = !!S.editId;
            const json = wasEdit
                ? await api(U.update(S.editId), { method: 'PATCH', body: JSON.stringify(payload) })
                : await api(U.add, { method: 'POST', body: JSON.stringify(payload) });
            const id = wasEdit ? S.editId : json.id;

            if (!stepsOn()) await attachDocs(id);   // (a SARO with Part 2 sent its documents with the save)

            close();
            toast(wasEdit ? 'Fund tracking record updated successfully.' : 'Fund tracking record saved successfully.', 'success');
            if (typeof window.sr_reload === 'function') window.sr_reload();
        } catch (e) {
            // A create that half-failed (the record is in, its supplemental details are not) reports the new id: carry on
            // in edit mode for it, so saving again updates that record instead of creating a second one.
            if (!S.editId && e.data && e.data.id) {
                S.editId = Number(e.data.id);
                setMode();
                if (typeof window.sr_reload === 'function') window.sr_reload();
                showErr(e.message + ' — the record itself is saved; fix the problem (or clear the Supplemental Details) and press Update Record.');
            } else {
                showErr(e.message);
            }
        } finally {
            S.saving = false;
            btn.disabled = false;
            if (btn.textContent.endsWith('…')) btn.textContent = S.editId ? 'Update Record' : label;
            window.PagePreloader?.hide();
        }
    }

    /* ── Wire-up (the markup exists once, here; every open starts it over via resetForm) ── */
    wireMoney();
    wireDocs();
    $('sar-form').addEventListener('submit', save);
    $('sar-form').addEventListener('keydown', e => { if (e.key === 'Enter' && e.target.tagName !== 'TEXTAREA' && e.target.type !== 'submit') e.preventDefault(); });
    $('sar-close').addEventListener('click', close);
    $('sar-cancel').addEventListener('click', close);
    // a SARO with Part 2 ($sarSaroSteps): the steps and "+ Add another project"
    $('sar-next').addEventListener('click', goNext);
    $('sar-back').addEventListener('click', () => setStep(1));
    $('sar-pill1').addEventListener('click', () => setStep(1));
    $('sar-pill2').addEventListener('click', goNext);
    $('sar-alloc-add').addEventListener('click', () => { const a = addAlloc(); S.allocDirty = true; a.card.querySelector('.sa-project').focus(); });

    // Tracking type: "OR No." label, the Trust Fund pick-list for an OR's parent, no parent field for a SARO / a "SARO" field for an
    // NCA (on a "What are you adding?" host), and the buttons of "What are you adding?"
    // (an NCA has no Fund Source, so choosing it hides that box)
    $('sar-type').addEventListener('change', () => { syncFields(); syncReference(); syncParentMode(false); syncSaroBalance(); syncTypeChooser(); });
    // the SARO's balance follows the amount being typed
    $('sar-amount').addEventListener('input', () => { if (ncaUnderSaro()) syncSaroBalance(); if (stepsOn()) { syncAutoAlloc(); refreshAllocs(); } });
    $('sar-seg').addEventListener('click', e => {
        const b = e.target.closest('.sar-seg-btn');
        if (!b || $('sar-type').value === b.dataset.id) return;
        $('sar-type').value = b.dataset.id;
        $('sar-type').dispatchEvent(new Event('change', { bubbles: true }));
    });
    $('sar-year').addEventListener('input', () => {
        const y = $('sar-year');
        y.value = y.value.replace(/\D/g, '').slice(0, 4);   // digits only, at most 4
    });
    // a new SARO's Reference ID is built from the Reference No. (+ the project's Sub-Program, see refComposed) as it is typed
    $('sar-refno').addEventListener('input', refFollow);
    // the number (#sar-ref) can be typed over: the hint and Part 2's summary follow it; left empty a new record goes back to empty (or the number built from the Reference No.) and a saved record gets its own back
    $('sar-ref').addEventListener('input', () => { refHint(); if (stepsOn()) refreshAllocs(); });
    $('sar-ref').addEventListener('change', () => {
        if ($('sar-ref').value.trim() !== '') return;
        if (S.editId) $('sar-ref').value = S.ref.saved; else refPreview();
        refHint();
        if (stepsOn()) refreshAllocs();
    });

    // the day counts only ever come from the dates; 'change' fires on user edits only, so loading a saved record never
    // overwrites its stored counts or status
    $('sar-supp-status').addEventListener('change', function () { this.dataset.manual = this.value === '' ? '' : '1'; });
    ['date_received', 'date_forwarded_ndrrmc', 'date_forwarded_op', 'date_approved_op'].forEach(f => {
        $('sar-supp-' + f).addEventListener('change', () => { suppRecalc(); suppSyncStatus(); });
    });

    window.sarModal = { open, close };
}());
</script>
