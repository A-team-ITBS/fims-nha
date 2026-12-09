<?php

namespace PHPMaker2024\FIMS;

use PHPMaker2024\FIMS\Service\FundTrackingAllocationService;
use PHPMaker2024\FIMS\Service\FundTrackingServices;

// =============================================================================
// Route file : fund_tracking.php
// Service    : FundTrackingServices (app/services/fund_trackingServices.php)
// Table      : fims.fund_tracking — lookups fims.fund_tracking_type,
//              fims.agency (no Nature of Fund any more — 12-08; `is_supplemental` marks a Supplemental fund)
// Soft-deleted via deleted_at. user_id is the verified (JWT) user — it is
// never read from the request body. A record carries `unreleased` (NUMERIC 18,2) and `sub_program` (VARCHAR 225) — the API returns both.
// `unreleased` is the balance of a SARO (its amount less its NCAs): the API works it out and keeps it up to date, on SAROs only. Its `date` is entered on the
// SARO / NCA / Supplemental form; a request that sends none is dated the day it is created.
// =============================================================================

$Services = new FundTrackingServices();
// Fund Allocation and Assignment (Part 2) and the Draft / For Approval / Approved / Returned flow of a SARO, a Trust Fund and an NDRRMC record
$Allocations = new FundTrackingAllocationService();

// The verified (JWT) user's id, or null when the request carries none. Only the
// routes behind $jwtMiddleware have the `user_id` attribute.
$fundTrackingUserId = function ($request): ?int {
    $id = (int) $request->getAttribute('user_id');

    return $id > 0 ? $id : null;
};

// Who may write fund records: the Financial Management Department (the user's RC, by rc_code) and the superadmin — FundTrackingAllocationService::canManageFunds.
// Everybody else (Accounting, the other offices, a user with no RC) only reads. Called first by every write route below — add, update, delete, submit,
// import, import-trust-fund; approve / return check it inside FundTrackingAllocationService (actor()). Returns the 403 response to send, or null to go on.
// It applies to every page on this API (Funding Registry, SARO Registry, Trust Funds, NDRRMC Registry, Supplemental Funds).
$fundTrackingDenied = function ($request, $response) use ($fundTrackingUserId) {
    if (FundTrackingAllocationService::canManageFunds($fundTrackingUserId($request))) {
        return null;
    }

    return $response->withJson([
        'success' => false,
        'message' => 'Only the Financial Management Department can add, change or delete fund records.',
    ], 403);
};

// -----------------------------------------------------------------------
// GET /fund_tracking/all — full list, no pagination (public — no JWT)
// Query params: search — matched against reference_id (ILIKE, partial)
//               lean   — 1/true: skip the nested parent/children relations
//                        (pickers that only need the record itself)
// -----------------------------------------------------------------------
$app->get('/fund_tracking/all', function ($request, $response, $args) use ($Services) {
    try {
        $params = $request->getQueryParams();
        $search = $params['search'] ?? null;
        $lean = in_array(strtolower((string) ($params['lean'] ?? '')), ['1', 'true', 'yes'], true);
        $result = $Services->fetchAlls(null, 10, $search, $lean);

        return $response->withJson($result);
    } catch (\Exception $e) {
        return $response->withJson(['success' => false, 'message' => $e->getMessage()], 400);
    }
});

// -----------------------------------------------------------------------
// GET /fund_tracking/list — paginated + filtered list
// Query params: page, limit, tracking_type_id,
//               fiscal_year — one fiscal year (e.g. 2026),
//               fiscal_year_from / fiscal_year_to — inclusive year range
//               (e.g. 2010-2012), matched against fund_tracking.fiscal_year.
//               Independent of fiscal_year; both may be applied.
//               status_id — a fims.settings_status id,
//               reference_id — ILIKE partial match, e.g.
//               ?page=1&limit=10&search=009911 (also accepts reference_number
//               or the legacy saro_reference_number as param names),
//               type (repeatable — e.g. ?type=SARO&type=NCA — filters to
//               only those tracking types, matched by code or id),
//               supplemental — 1: only the Supplemental records (is_supplemental), any tracking type,
//               exclude_supplemental — 1: the opposite — Supplemental records are left out, as are
//               such records among each row's children,
//               supplemental_tree — with roots_only + supplemental: root rows are the Supplemental
//               records and the parents that have one (see FundTrackingServices::fetchFiltered()),
//               tracking_group — with supplemental: SARO_NCA or NO_SARO_NCA, keeps
//               only the records tied to a SARO/NCA (own tracking type or parent's) or not,
//               supplemental_status — with supplemental: PENDING, APPROVED or
//               DENIED (PENDING = In Process / At NDRRMC / At OP),
//               root_type — with roots_only, only root rows of this tracking
//               type; `type` still decides which children come back, e.g.
//               ?type=TRUST&type=OR&roots_only=1&root_type=TRUST
//               lists Trust Funds (not parentless ORs), each with its ORs.
//               agency_or_program_search — free text against the agency name.
// -----------------------------------------------------------------------
$app->get('/fund_tracking/list', function ($request, $response, $args) use ($Services, $fundTrackingUserId) {
    try {
        $params = $request->getQueryParams();

        // ?type=SARO&type=NCA — PHP's native query-string parsing collapses
        // repeated non-array keys down to the last value, so getQueryParams()
        // alone only ever sees "NCA". Parse the raw query string ourselves
        // to collect every occurrence of `type`.
        $types = $Services->parseRepeatedParam($request->getUri()->getQuery(), 'type');
        if (!empty($types)) {
            $params['type'] = $types;
        }

        $result = $Services->setViewer($fundTrackingUserId($request))->fetchFiltered($params);

        return $response->withJson($result);
    } catch (\Exception $e) {
        return $response->withJson(['success' => false, 'message' => $e->getMessage()], 400);
    }
})->add($jwtMiddleware);

// -----------------------------------------------------------------------
// GET /fund_tracking/read/{id} — single record with nested JOINs
// A SARO, a Trust Fund and an NDRRMC record also carry (FundTrackingAllocationService):
//   allocations      Part 2 — [{ id, project_code, project_name, program_code, program_name, sub_program_code, sub_program_name, approved_budget,
//                    allocated_amount, sort_order }] (approved_budget = the project's COB Approved Amount as it was when the row was saved)
//   allocated_total  what they add up to (and allocation_count — the list rows have these two as well)
//   approval         { status (DRAFT | FOR_APPROVAL | APPROVED | RETURNED), label, status_id, color, legacy, locked, can_edit, can_submit, can_approve,
//                    can_return, remarks } — what the signed-in user may do with it; `legacy` = saved before the flow (shown as APPROVED)
//   status_history   [{ status, label, remarks, changed_by, changed_by_name, changed_at }], oldest first
// -----------------------------------------------------------------------
$app->get('/fund_tracking/read/{id}', function ($request, $response, $args) use ($Services, $fundTrackingUserId) {
    try {
        $result = $Services->setViewer($fundTrackingUserId($request))->fetchById($args['id']);
        $status = $result['success'] ? 200 : 404;

        return $response->withJson($result, $status);
    } catch (\Exception $e) {
        return $response->withJson(['success' => false, 'message' => $e->getMessage()], 400);
    }
})->add($jwtMiddleware);

// -----------------------------------------------------------------------
// GET /fund_tracking/jev-amount?reference_id=… — the Journal Entry Voucher(s) that carry that reference number (an NCA's number) and what they add up to (JWT)
// No form calls it any more (the SARO form used it to fill a SARO's Amount until the JEV moved from the SARO to the NCA). The JEV's "Reference No." is text and the NCA need not exist yet,
// matched ignoring case and spaces. `data`: { reference_id, jev_count, jevs: [{ jev_id, jev_no, jev_date, jev_status, particulars, total_debit }], amount }
// — `amount` is the total of the JEVs that are not REVERSED, null when there is none to take.
// -----------------------------------------------------------------------
$app->get('/fund_tracking/jev-amount', function ($request, $response, $args) use ($Services) {
    try {
        $result = $Services->fetchJevAmountByReference($request->getQueryParams()['reference_id'] ?? '');

        return $response->withJson($result, $result['success'] ? 200 : 400);
    } catch (\Exception $e) {
        return $response->withJson(['success' => false, 'message' => $e->getMessage()], 400);
    }
})->add($jwtMiddleware);

// -----------------------------------------------------------------------
// GET /fund_tracking/next-reference?tracking_type_id=…&fiscal_year=…[&date=YYYY-MM-DD] — the Reference No. the next new record of that type would get (JWT)
// The forms show it in their read-only Reference field as soon as the type and Fiscal Year are known. NOTHING is reserved: POST /fund_tracking/add
// re-checks the number the form sends back (`reference_suggested`: true) under its lock and issues the next free one when it was taken meanwhile.
// `data`: { reference_id, fiscal_year } — `fiscal_year` is the year the number carries (the one asked for, else the date's, else this year). `400` when
// tracking_type_id is missing or unknown.
// -----------------------------------------------------------------------
$app->get('/fund_tracking/next-reference', function ($request, $response, $args) use ($Services) {
    try {
        $q = $request->getQueryParams();
        $result = $Services->previewReferenceNumber($q['tracking_type_id'] ?? null, $q['fiscal_year'] ?? null, $q['date'] ?? null);

        return $response->withJson($result, $result['success'] ? 200 : 400);
    } catch (\Exception $e) {
        return $response->withJson(['success' => false, 'message' => $e->getMessage()], 400);
    }
})->add($jwtMiddleware);

// -----------------------------------------------------------------------
// GET /fund_tracking/external-funds — the external funds entered so far (JWT)
// What the Trust Fund form's "Name of External Fund" box (shown for Fund Source "Other External Funds") offers. `data`: ["Name", …] — the distinct
// `external_fund_name` of the live records with that fund source, A–Z, names that differ only in letter case counted once. There is no table of
// external funds: a new one is added by saving a record with its name (POST /fund_tracking/add, `external_fund_name`).
// -----------------------------------------------------------------------
$app->get('/fund_tracking/external-funds', function ($request, $response, $args) use ($Services) {
    try {
        $result = $Services->fetchExternalFunds();

        return $response->withJson($result, $result['success'] ? 200 : 400);
    } catch (\Exception $e) {
        return $response->withJson(['success' => false, 'message' => $e->getMessage()], 400);
    }
})->add($jwtMiddleware);

// -----------------------------------------------------------------------
// GET /fund_tracking/project-budgets?fiscal_year=2026 — the Approved Budget of every project on the COB for that fiscal year (JWT)
// What Part 2 of the SARO form shows next to the project a SARO is assigned to. "Approved Budget" = the project's Approved Amount on the COB
// (budget_line_items.suggested_amount of the Approved budget requests, across every office), not the revised amount. Projects with none are left out.
// `data`: { fiscal_year, budgets: { "<project_code>": <amount>, … } }
// -----------------------------------------------------------------------
$app->get('/fund_tracking/project-budgets', function ($request, $response, $args) use ($Allocations) {
    try {
        $result = $Allocations->projectBudgets((int) ($request->getQueryParams()['fiscal_year'] ?? 0));

        return $response->withJson($result, $result['success'] ? 200 : 400);
    } catch (\Exception $e) {
        return $response->withJson(['success' => false, 'message' => $e->getMessage()], 400);
    }
})->add($jwtMiddleware);

// -----------------------------------------------------------------------
// GET /fund_tracking/projects-held?kind=SARO|TRUST|NDRRMC[&except_id=12] — the projects that already belong to another fund of that kind (JWT)
// A project is funded by ONE SARO (Trust Fund, NDRRMC record): Part 2 of the forms leaves these out of their project pickers, and the save refuses them anyway
// (FundTrackingAllocationService::prepare). `except_id` = the fund being edited (its own projects are not "held"). `kind` also takes "TRUST FUND".
// `data`: [{ project_code, fund_id, reference_id, label }, …] — label = "SARO" / "Trust Fund" / "NDRRMC record"
// -----------------------------------------------------------------------
$app->get('/fund_tracking/projects-held', function ($request, $response, $args) use ($Allocations) {
    try {
        $q = $request->getQueryParams();
        $kind = FundTrackingAllocationService::kindOfTypeCode((string) ($q['kind'] ?? ''));
        if ($kind === null) {
            return $response->withJson(['success' => false, 'message' => 'kind must be SARO, TRUST or NDRRMC.'], 400);
        }
        $except = isset($q['except_id']) && ctype_digit((string) $q['except_id']) ? (int) $q['except_id'] : null;
        $rows = [];
        foreach ($Allocations->projectsHeld($kind, $except) as $code => $h) {
            $rows[] = ['project_code' => (string) $code] + $h;
        }

        return $response->withJson(['success' => true, 'data' => $rows]);
    } catch (\Exception $e) {
        return $response->withJson(['success' => false, 'message' => $e->getMessage()], 400);
    }
})->add($jwtMiddleware);

// -----------------------------------------------------------------------
// POST /fund_tracking/submit/{id} — Submit for Approval of a SARO / Trust Fund / NDRRMC record: DRAFT / RETURNED -> FOR_APPROVAL (JWT)
// POST /fund_tracking/approve/{id} — FOR_APPROVAL -> APPROVED, only for the FMD (rc_code 35-074-0000000-032) or the admin / superadmin (settings_status.next_actors is no longer consulted)
// POST /fund_tracking/return/{id} — FOR_APPROVAL -> RETURNED, same actors; body { remarks } is required (the reason)
// The same checks as Submit for Approval on the form (Part 1 complete — a SARO's General Information, a Trust Fund's / NDRRMC record's funding agreement —,
// at least one project, each amount > 0 and within the project's COB Approved Budget, all of them within the SARO Amount / Approved Funding Amount).
// A For Approval record is locked: /update refuses it unless the caller is an approver. The three kinds share the approvers: the FMD and the admin / superadmin.
// Every change is written to fims.status_change_log (status_for = 'fund_tracking'). Returns { success, message, id, approval } — 404 no such SARO / Trust Fund / NDRRMC record, 400 any other type of record,
// 403 not the FMD / admin, 409 not in the status the action starts from (or changed meanwhile), 422 the checks failed / no remarks.
// -----------------------------------------------------------------------
$app->post('/fund_tracking/submit/{id}', function ($request, $response, $args) use ($Allocations, $fundTrackingUserId, $fundTrackingDenied) {
    if ($denied = $fundTrackingDenied($request, $response)) {
        return $denied;
    }
    try {
        $result = $Allocations->submit((int) $args['id'], $fundTrackingUserId($request));

        return $response->withJson($result, $result['success'] ? 200 : ($result['httpCode'] ?? 400));
    } catch (\Exception $e) {
        return $response->withJson(['success' => false, 'message' => $e->getMessage()], 400);
    }
})->add($jwtMiddleware);

$app->post('/fund_tracking/approve/{id}', function ($request, $response, $args) use ($Allocations, $fundTrackingUserId) {
    try {
        $result = $Allocations->approve((int) $args['id'], $fundTrackingUserId($request));

        return $response->withJson($result, $result['success'] ? 200 : ($result['httpCode'] ?? 400));
    } catch (\Exception $e) {
        return $response->withJson(['success' => false, 'message' => $e->getMessage()], 400);
    }
})->add($jwtMiddleware);

$app->post('/fund_tracking/return/{id}', function ($request, $response, $args) use ($Allocations, $fundTrackingUserId) {
    try {
        $body = $request->getParsedBody() ?? [];
        $result = $Allocations->returnBack((int) $args['id'], $fundTrackingUserId($request), (string) ($body['remarks'] ?? ''));

        return $response->withJson($result, $result['success'] ? 200 : ($result['httpCode'] ?? 400));
    } catch (\Exception $e) {
        return $response->withJson(['success' => false, 'message' => $e->getMessage()], 400);
    }
})->add($jwtMiddleware);

// -----------------------------------------------------------------------
// POST /fund_tracking/add — create new record
// Body (JSON): tracking_type_id (required), fiscal_year, reference_id
//              (optional — GENERATED when left out: "<PREFIX>-<FISCAL YEAR>-<NNNN>", e.g. SARO-2026-0001; the response carries it as `reference_id`),
//              is_supplemental (boolean, default false —
//              "03 - alter_table/93"), description, sub_program, project_code, amount, bank_account_no,
//              agency_name (the agency's name as text), remarks, purpose,
//              and — Part 1 of a Trust Fund / NDRRMC record, all optional ("03 - alter_table/91"): fund_source (TF_NGA | TF_LGU | NDRRMC | OTHER_EXTERNAL),
//              funding_authority_type (MOA | FUND_TRANSFER_AGREEMENT | GRANT_AGREEMENT | OTHERS), document_reference_no, agreement_date (YYYY-MM-DD),
//              subject_to_liquidation (boolean, never null — an empty value is false) and liquidation_deadline (YYYY-MM-DD; required while subject to
//              liquidation, cleared when not; a code outside the lists is a 400), and external_fund_name (≤ 200 characters — the name of the external fund:
//              required while fund_source is OTHER_EXTERNAL, cleared for any other source; "03 - alter_table/92"). Every read returns them, with fund_source_label / funding_authority_type_label,
//              multiple_node_id, status_id, parent_id, and optionally
//              `supplemental` {…}, and `date` (YYYY-MM-DD, entered on the form — a request without one is dated today); a
//              `sub_program_code` and `unreleased` in the body are ignored (`unreleased` is worked out by the API; `sub_program` — up to 225 characters, the SARO form sends the sub-program code of its project — is accepted; `project_code` is the fims.project the SARO is for and must exist).
//              And, for a SARO only, optionally `ncas`: [{ reference_id
//              (required), description, amount, bank_account_no, fiscal_year,
//              is_supplemental }, …]
//              — NCA records created under the new SARO (parent_id = the SARO).
//              fiscal_year and is_supplemental are the SARO's
//              unless the item has its own: a key left out inherits the SARO's
//              value, a value overrides it (and must exist), an explicit null
//              means none. The SARO and all its NCAs are saved in one transaction:
//              if any NCA is invalid, nothing is saved (400, the message names
//              "NCA #n").
//              And, for a Trust Fund only, optionally `ors`: [{ reference_id
//              (required), description, amount, bank_account_no, remarks, fiscal_year,
//              is_supplemental, agency_name }, …] — OR records created under
//              the new Trust Fund (parent_id = the Trust Fund), same rules as
//              `ncas`: a key left out inherits the Trust Fund's value (fiscal
//              year, is_supplemental flag and agency), one saved transaction, "OR #n"
//              in the message.
// A SARO, a Trust Fund and an NDRRMC record also take (see FundTrackingAllocationService) — and only those: any other type sending them gets a 400 —
//   allocations: [{ project_code, allocated_amount }, …] — Part 2, Fund Allocation and Assignment (replaced as a set; omit to leave it as it is)
//   save_as: 'draft' | 'submit' — Save as Draft (status DRAFT) / Submit for Approval (FOR_APPROVAL); omit to leave the status as it is (a record created
//            with no save_as has none: it is shown as Approved, like those saved before the flow existed)
// A draft only needs a chosen project and a numeric amount per row. A submit — and any save of an approved record — also needs Part 1 complete (a Trust
// Fund / NDRRMC record: Reference ID, Fiscal Year, Fund Source, Funding Agency, Type of Funding Authority, Document Reference No., Date of Agreement,
// Approved Funding Amount and, when subject to liquidation, the Liquidation Deadline), at least one project (a submit), each amount > 0 and no more than
// the project's COB Approved Budget for the record's fiscal year, and the amounts together no more than the record's own amount. The body's `status_id`
// is ignored for these three types.
// An NCA's amount is deducted from the SARO it is released under (parent_id), so a SARO can never go negative: an NCA is
// refused (400) when its amount is more than the SARO has left (the SARO's amount less the NCAs already under it), and so is a
// SARO sent with `ncas` that add up to more than its own amount. The SARO's stored amount is never rewritten. The Excel import
// is not held to this (it loads historical sheets as they are).
// user_id is the JWT user. Returns { success, message, id, nca_ids, or_ids } —
// nca_ids / or_ids in the order the children were sent.
// -----------------------------------------------------------------------
$app->post('/fund_tracking/add', function ($request, $response, $args) use ($Services, $fundTrackingUserId, $fundTrackingDenied) {
    if ($denied = $fundTrackingDenied($request, $response)) {
        return $denied;
    }
    try {
        $body = $request->getParsedBody() ?? [];
        $result = $Services->create($body, $fundTrackingUserId($request));
        $status = $result['success'] ? 201 : 400;

        return $response->withJson($result, $status);
    } catch (\Exception $e) {
        return $response->withJson(['success' => false, 'message' => $e->getMessage()], 400);
    }
})->add($jwtMiddleware);

// -----------------------------------------------------------------------
// PATCH /fund_tracking/update/{id} — update existing record
// Partial: only the fields sent change. For the optional ids / codes
// (fiscal_year, parent_id, multiple_node_id, status_id)
// '' leaves the value alone and null clears it. `date` never changes.
// Changing an NCA's amount, SARO (parent_id) or type is held to the same limit as /add: it must fit into what its SARO has left,
// not counting the NCA's own saved amount (400 otherwise). The other way round, a SARO's amount cannot be lowered below the NCAs
// already released under it (400): only a decrease below their total is refused, so saving it unchanged or raising it always works.
// A SARO / Trust Fund / NDRRMC record takes `allocations` and `save_as` here too (see /add). Save as Draft only works from DRAFT / RETURNED, Submit from
// DRAFT / RETURNED; a FOR_APPROVAL record is locked (400) unless the caller is of the FMD or the admin; an approved (or legacy) one stays editable. Without
// `allocations` the record's amount still cannot be lowered below what is already allocated to its projects.
// -----------------------------------------------------------------------
$app->patch('/fund_tracking/update/{id}', function ($request, $response, $args) use ($Services, $fundTrackingUserId, $fundTrackingDenied) {
    if ($denied = $fundTrackingDenied($request, $response)) {
        return $denied;
    }
    try {
        $body = $request->getParsedBody() ?? [];
        $result = $Services->update($args['id'], $body, $fundTrackingUserId($request));
        $status = $result['success'] ? 200 : 400;

        return $response->withJson($result, $status);
    } catch (\Exception $e) {
        return $response->withJson(['success' => false, 'message' => $e->getMessage()], 400);
    }
})->add($jwtMiddleware);

// -----------------------------------------------------------------------
// DELETE /fund_tracking/delete/{id} — soft delete (stamps deleted_at).
// 404 when the record doesn't exist; 409 while other records still have it
// as their parent_id.
// -----------------------------------------------------------------------
$app->delete('/fund_tracking/delete/{id}', function ($request, $response, $args) use ($Services, $fundTrackingDenied) {
    if ($denied = $fundTrackingDenied($request, $response)) {
        return $denied;
    }
    try {
        $result = $Services->delete($args['id']);
        $status = $result['success'] ? 200 : ($result['httpCode'] ?? 404);

        return $response->withJson($result, $status);
    } catch (\Exception $e) {
        return $response->withJson(['success' => false, 'message' => $e->getMessage()], 400);
    }
})->add($jwtMiddleware);

// -----------------------------------------------------------------------
// POST /fund_tracking/import — bulk import (SARO / NCA Registry Excel)
//
// Used by the browser import page (import-fund-tracking.php), which parses
// the Excel file entirely in-browser with SheetJS, maps the columns, then
// POSTs the mapped row array as JSON. No file upload — same pattern as
// COB V3's "PATH A" (application/json) import route.
//
// Body (JSON): { "rows": [ {...}, ... ] } — user_id of every imported record is
// the JWT user (a `created_by` in the body is ignored).
// Row keys (all optional except a fully-blank row, which is silently
// skipped): fiscal_year (a nature_of_fund column is no longer read),
//           saro_reference_number (→ reference_id),
//           saro_name (→ description, falls back to nca_release_reference),
//           saro_date (→ date), amount,
//           nca_release_reference, nca_amount, nca_date,
//           bank_account_no, saro_multiple_node_id, nca_multiple_node_id
// A sheet's sub_program / program / unreleased_saro / unreleased_nca columns are
// not read (a SARO's unreleased is worked out by the API from its NCAs); a row without a
// date is dated the day it is imported.
//
// "tracking_type_id" is intentionally NOT part of this import: it is resolved
// to SARO / NCA by code for the SARO / NCA side of each row.
//
// bank_account_no: raw "BANK ACCOUNT NUMBER" cell (e.g. "LBP#0702-1068-34")
// — stored on the NCA record only, stripped down to the part after the
// last "#" (e.g. "0702-1068-34") by extractBankAccountNo().
// saro_multiple_node_id / nca_multiple_node_id: resolved client-side by
// import-fund-tracking.php from the "SARO LINK" / "NCA LINK" columns via
// the same POST /upload/multi-upload call used by saro-processing-form.php
// — stored as each record's own multiple_node_id.
//
// Returns: { success, imported, duplicates, skipped, errors[], row_results[], message }
// -----------------------------------------------------------------------
$app->post('/fund_tracking/import', function ($request, $response, $args) use ($Services, $fundTrackingUserId, $fundTrackingDenied) {
    if ($denied = $fundTrackingDenied($request, $response)) {
        return $denied;
    }
    try {
        // getParsedBody() may return null if the JWT middleware already
        // consumed php://input; fall back to re-reading the raw body stream.
        $body = $request->getParsedBody();
        if (empty($body)) {
            $raw = (string) $request->getBody();
            $body = $raw !== '' ? json_decode($raw, true) : null;
        }

        if (empty($body) || !is_array($body)) {
            return $response->withJson([
                'success' => false,
                'message' => 'Request body is empty or not valid JSON.',
            ], 422);
        }

        $rows = $body['rows'] ?? null;
        if (empty($rows) || !is_array($rows)) {
            return $response->withJson([
                'success' => false,
                'message' => '"rows" must be a non-empty array of fund tracking objects.',
            ], 422);
        }

        $result = $Services->importFromExcel($rows, $fundTrackingUserId($request));

        if ($result['success'] && !empty($result['errors'])) {
            return $response->withJson($result, 207);
        }

        return $response->withJson($result, $result['success'] ? 201 : 422);
    } catch (\Exception $e) {
        return $response->withJson(['success' => false, 'message' => $e->getMessage()], 400);
    }
})->add($jwtMiddleware);

// -----------------------------------------------------------------------
// POST /fund_tracking/import-trust-fund — bulk import (Trust Fund Registry)
//
// Used by the browser import page (import-trust-fund.php), same in-browser
// SheetJS parse + column-map + JSON POST pattern as /fund_tracking/import.
// Every row still lands in fims.fund_tracking (not a separate table) —
// tracking_type_id is always resolved to 'TRUST' server-side.
//
// Body (JSON): { "rows": [ {...}, ... ] } — user_id is the JWT user.
// Row keys: agency, reference_number, amount, date, remarks (a sheet's
// sub_program / program column is not read) — see FundTrackingServices::importTrustFundFromExcel()
// for full field mapping, carry-forward, and parent-link rules.
//
// Returns: { success, imported, duplicates, skipped, errors[], row_results[], message }
// -----------------------------------------------------------------------
$app->post('/fund_tracking/import-trust-fund', function ($request, $response, $args) use ($Services, $fundTrackingUserId, $fundTrackingDenied) {
    if ($denied = $fundTrackingDenied($request, $response)) {
        return $denied;
    }
    try {
        $body = $request->getParsedBody();
        if (empty($body)) {
            $raw = (string) $request->getBody();
            $body = $raw !== '' ? json_decode($raw, true) : null;
        }

        if (empty($body) || !is_array($body)) {
            return $response->withJson([
                'success' => false,
                'message' => 'Request body is empty or not valid JSON.',
            ], 422);
        }

        $rows = $body['rows'] ?? null;
        if (empty($rows) || !is_array($rows)) {
            return $response->withJson([
                'success' => false,
                'message' => '"rows" must be a non-empty array of trust fund row objects.',
            ], 422);
        }

        $result = $Services->importTrustFundFromExcel($rows, $fundTrackingUserId($request));

        if ($result['success'] && !empty($result['errors'])) {
            return $response->withJson($result, 207);
        }

        return $response->withJson($result, $result['success'] ? 201 : 422);
    } catch (\Exception $e) {
        return $response->withJson(['success' => false, 'message' => $e->getMessage()], 400);
    }
})->add($jwtMiddleware);

// -----------------------------------------------------------------------
// GET /fund_tracking/fund_sourcing_determination — SARO/NCA/Trust/Supplemental
// summary (public — no JWT, matches /fund_tracking/all)
// SRS Ref: 1.2.1.3.1 — SARO Allocations, NCA Received, Available Funds
//          1.2.1.3.2 — Trust Funds and Supplemental Funds
// Query params (all optional): fiscal_year, fiscal_year_from / fiscal_year_to
// (inclusive range, matched against fund_tracking.fiscal_year; independent of
// fiscal_year), exclude_supplemental (1 — leaves the Supplemental records out of the
// SARO / NCA / Trust totals; the Supplemental total itself is not affected).
// The response also has `ndrrmc_funds` { ndrrmc_amount, ndrrmc_record_count } — the NDRRMC tracking type's total, for the NDRRMC Registry's
// cards (it follows the same filters and is not part of the SARO / NCA / Trust figures). `or_funds` { or_amount, or_record_count } is the same for the OR
// tracking type (Official Receipts under Trust Funds) — the Funding Registry's Trust Fund card.
// approved_only=1 (the Funding Registry's cards) leaves every SARO / Trust Fund / NDRRMC record that is not yet Approved (Draft, For Approval, Returned) out of
// all the amounts and counts; one with no status counts as approved, and an NCA / OR follows the record it hangs under. Without it nothing is left out.
// -----------------------------------------------------------------------
$app->get('/fund_tracking/fund_sourcing_determination', function ($request, $response, $args) use ($Services) {
    try {
        $params = $request->getQueryParams();
        $fiscalYear = !empty($params['fiscal_year']) ? (int) $params['fiscal_year'] : null;
        $fiscalYearFrom = isset($params['fiscal_year_from']) && $params['fiscal_year_from'] !== '' ? (int) $params['fiscal_year_from'] : null;
        $fiscalYearTo = isset($params['fiscal_year_to']) && $params['fiscal_year_to'] !== '' ? (int) $params['fiscal_year_to'] : null;
        $excludeSupplemental = isset($params['exclude_supplemental']) && is_string($params['exclude_supplemental']) && in_array(strtolower($params['exclude_supplemental']), ['1', 'true', 'yes'], true);

        $approvedOnly = isset($params['approved_only']) && is_string($params['approved_only']) && in_array(strtolower($params['approved_only']), ['1', 'true', 'yes'], true);

        $result = $Services->fetchFundSourcingDetermination($fiscalYear, $fiscalYearFrom, $fiscalYearTo, $excludeSupplemental, $approvedOnly);

        return $response->withJson($result);
    } catch (\Exception $e) {
        return $response->withJson(['success' => false, 'message' => $e->getMessage()], 400);
    }
});

// -----------------------------------------------------------------------
// GET /fund_tracking/supplemental_status_summary — SUPPLEMENTAL records counted
// per status (IN_PROCESS / AT_NDRRMC / AT_OP / APPROVED / DENIED) for the
// FMD/SupplementalPage dashboard (public — no JWT, matches /fund_tracking/all)
// Query params (optional): fiscal_year, tracking_group (SARO_NCA | NO_SARO_NCA)
// Needs fmd.supplemental_fund_details, which has no SQL in this repo yet.
// -----------------------------------------------------------------------
$app->get('/fund_tracking/supplemental_status_summary', function ($request, $response, $args) use ($Services) {
    try {
        $params = $request->getQueryParams();
        $fiscalYear = !empty($params['fiscal_year']) ? (int) $params['fiscal_year'] : null;
        $trackingGroup = !empty($params['tracking_group']) ? (string) $params['tracking_group'] : null;

        return $response->withJson($Services->fetchSupplementalStatusSummary($fiscalYear, $trackingGroup));
    } catch (\Exception $e) {
        return $response->withJson(['success' => false, 'message' => $e->getMessage()], 400);
    }
});

// -----------------------------------------------------------------------
// GET /fund_tracking/dashboard — Fund Sourcing Dashboard (public — no JWT,
// matches /fund_tracking/all): SARO/NCA/Available Funds and Trust/Supplemental
// Funds in one payload (`government_funds`, `special_funds`).
// SRS Ref: 1.2.1.1.2 — SARO Allocations, NCA Received, Available Funds
//          1.2.1.1.3 — Trust Funds and Supplemental Funds
// Query params: fiscal_year (optional).
// The Cross-Access / Borrowing section (SRS 1.2.1.1.1) is not part of the
// payload: its source table (treasury.fund_transfers) does not exist here.
// -----------------------------------------------------------------------
$app->get('/fund_tracking/dashboard', function ($request, $response, $args) use ($Services) {
    try {
        $params = $request->getQueryParams();
        $fiscalYear = !empty($params['fiscal_year']) ? (int) $params['fiscal_year'] : null;

        $result = $Services->fetchFundSourcingDashboard($fiscalYear);

        return $response->withJson($result);
    } catch (\Exception $e) {
        return $response->withJson(['success' => false, 'message' => $e->getMessage()], 400);
    }
});
