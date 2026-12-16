<?php

namespace PHPMaker2024\FIMS;

use PHPMaker2024\FIMS\Service\BudgetReqCobReportService;
use PHPMaker2024\FIMS\Service\BudgetReqService;
use PHPMaker2024\FIMS\Service\GlobalService;

$BudgetReqService = new BudgetReqService();
$BudgetReqCobReportService = new BudgetReqCobReportService();

// FormData submissions (new supporting-document files attached) send the
// normal payload as a JSON string in the 'data' field, with the files
// themselves as doc_file_0, doc_file_1, ... (one flat index across every
// project in the request); a plain JSON POST/PUT (no new files) decodes
// directly. Only when files are actually present does
// uploadSupportingDocFiles() run — a save with no documents at all is
// unaffected either way.
$budgetReqParseBody = function ($request) use ($BudgetReqService) {
    $raw  = $request->getParsedBody();
    $body = isset($raw['data']) ? (json_decode($raw['data'], true) ?? []) : ($raw ?? []);

    $uploadedFiles = $request->getUploadedFiles();
    if (!empty($uploadedFiles)) {
        $keyPrefix = (string) ($body['budget_reference_number'] ?? $body['fiscal_yr'] ?? '');

        // /program/update (and the legacy single-Program /add body): projects sit at the top level.
        if (!empty($body['projects']) && is_array($body['projects'])) {
            $body['projects'] = $BudgetReqService->uploadSupportingDocFiles($body['projects'], $uploadedFiles, $keyPrefix);
        }
        // POST /budget_req/add: every Program block of one save comes in together (programs[]), so
        // the projects are nested one level deeper. The doc_file_N index stays flat across the WHOLE
        // request either way — see form/budget-req-form.php's bgr_getProjectDocPayload().
        if (!empty($body['programs']) && is_array($body['programs'])) {
            foreach ($body['programs'] as &$program) {
                if (!empty($program['projects']) && is_array($program['projects'])) {
                    $program['projects'] = $BudgetReqService->uploadSupportingDocFiles($program['projects'], $uploadedFiles, $keyPrefix);
                }
            }
            unset($program);
        }
    }

    return $body;
};

// Same idea as $budgetReqParseBody above, but for a COE request: one flat
// "supporting_documents" array (no per-project nesting) uploaded under a key prefix of
// just the budget_reference_number (uploadCoeSupportingDocFiles()).
$budgetReqCoeParseBody = function ($request) use ($BudgetReqService) {
    $raw  = $request->getParsedBody();
    $body = isset($raw['data']) ? (json_decode($raw['data'], true) ?? []) : ($raw ?? []);

    $uploadedFiles = $request->getUploadedFiles();
    if (!empty($uploadedFiles) && !empty($body['supporting_documents']) && is_array($body['supporting_documents'])) {
        $body['supporting_documents'] = $BudgetReqService->uploadCoeSupportingDocFiles(
            $body['supporting_documents'],
            $uploadedFiles,
            (string) ($body['budget_reference_number'] ?? $body['fiscal_yr'] ?? '')
        );
    }

    return $body;
};

// Fetch all — no pagination
$app->get('/budget_req/all', function ($request, $response, $args) use ($BudgetReqService) {
    try {
        $params = $request->getQueryParams();
        $scope  = GlobalService::getUserRcScope((int) $request->getAttribute('user_id'));
        $rcId   = GlobalService::resolveBudgetReqRcFilter($scope, $params);
        // exclude_supplemental=1: leave out the projects added by approved SUPPLEMENTAL budget revisions (they were never part of a proposal) — the Budget Requirements
        // "View Proposal" asks for it. Off by default: the Budget Amendment form's line picker reads this same list and must still see those lines.
        // (A named argument: fetchAlls() has gained parameters before $excludeSupplemental, and a positional `true` silently landed on the wrong one.)
        $noSupp = in_array(strtolower(trim((string) ($params['exclude_supplemental'] ?? ''))), ['1', 'true', 'yes'], true);
        $result = $BudgetReqService->fetchAlls(null, 10, $params['fiscal_yr'] ?? '', $params['program_code'] ?? '', $rcId, $params['rc_code_from'] ?? '', (int) $request->getAttribute('user_id'), excludeSupplemental: $noSupp, keepPrograms: in_array(strtolower(trim((string) ($params['include_programs'] ?? ''))), ['1', 'true', 'yes'], true));

        return $response->withJson($result);
    } catch (\Exception $e) {
        return $response->withJson(['success' => false, 'message' => $e->getMessage()], 400);
    }
})->add($jwtMiddleware);

// COE's own chart-of-accounts tree (5-01/5-02), across whatever headers this RC scope + fiscal year covers —
// not restricted to Approved (see BudgetReqService::fetchCoeTree). Backs the "View Proposal" COB's
// "CORPORATE OPERATING EXPENDITURE" table (bgrv_openCobModal, budget-req-readone.php), replacing its old flat
// PS/MOOE two-row summary with real account-level detail. Same RC-scoping as /budget_req/all.
$app->get('/budget_req/coe-tree', function ($request, $response, $args) use ($BudgetReqService) {
    try {
        $params = $request->getQueryParams();
        $scope  = GlobalService::getUserRcScope((int) $request->getAttribute('user_id'));
        $rcId   = GlobalService::resolveBudgetReqRcFilter($scope, $params);
        $result = $BudgetReqService->fetchCoeTree((string) ($params['fiscal_yr'] ?? ''), $rcId, (string) ($params['rc_code_from'] ?? ''));

        return $response->withJson($result, $result['success'] ? 200 : 400);
    } catch (\Exception $e) {
        return $response->withJson(['success' => false, 'message' => $e->getMessage()], 400);
    }
})->add($jwtMiddleware);

// Grand total — SUM(proposed_amount) across every fiscal year/program/status,
// not just whatever the list's current filters narrow it down to. Used by
// the "View as COB" overview. Same RC-scoping as /budget_req/all.
$app->get('/budget_req/grand-total', function ($request, $response, $args) use ($BudgetReqService) {
    try {
        $params = $request->getQueryParams();
        $scope  = GlobalService::getUserRcScope((int) $request->getAttribute('user_id'));
        $rcId   = $scope['rc_id'] ?? ($params['rc_id'] ?? '');
        $result = $BudgetReqService->fetchGrandTotalAmount($rcId);

        return $response->withJson($result);
    } catch (\Exception $e) {
        return $response->withJson(['success' => false, 'message' => $e->getMessage()], 400);
    }
})->add($jwtMiddleware);

// Fetch all (with pagination)
$app->get('/budget_req/list', function ($request, $response, $args) use ($BudgetReqService) {
    try {
        $params = $request->getQueryParams();
        $page   = isset($params['page']) ? (int) $params['page'] : 1;
        $limit  = isset($params['limit']) ? (int) $params['limit'] : 10;

        $scope  = GlobalService::getUserRcScope((int) $request->getAttribute('user_id'));
        $rcId   = GlobalService::resolveBudgetReqRcFilter($scope, $params);

        // the Budget Requirements list is the PROPOSAL list: the projects added by approved SUPPLEMENTAL revisions are not in it (named — see /budget_req/all)
        $result = $BudgetReqService->fetchAlls($page, $limit, $params['fiscal_yr'] ?? '', $params['program_code'] ?? '', $rcId, $params['rc_code_from'] ?? '', (int) $request->getAttribute('user_id'), excludeSupplemental: true);
        if ($result['success']) {
            // where each row stands in FMD's review chain, and whether the caller may decide it now (the row actions)
            $result['data'] = $BudgetReqService->withReview($result['data'], (int) $request->getAttribute('user_id'));
        }

        return $response->withJson($result);
    } catch (\Exception $e) {
        return $response->withJson(['success' => false, 'message' => $e->getMessage()], 400);
    }
})->add($jwtMiddleware);

// Read one
$app->get('/budget_req/read/{id}', function ($request, $response, $args) use ($BudgetReqService) {
    try {
        $result = $BudgetReqService->fetchById($args['id']);
        if ($result['success']) {
            $result['data']['review'] = $BudgetReqService->reviewInfo($result['data'], (int) $request->getAttribute('user_id'));
            $result['data']['co_review'] = $BudgetReqService->reviewInfo($result['data'], (int) $request->getAttribute('user_id'), 'co');
        }

        return $response->withJson($result);
    } catch (\Exception $e) {
        return $response->withJson(['success' => false, 'message' => $e->getMessage()], 400);
    }
})->add($jwtMiddleware);

// A Project's own remaining balance from the PRECEDING fiscal year — informational reference only
// (form/budget-req-form.php shows it next to an existing project picked for a new fiscal year's
// request; never auto-filled). See BudgetReqService::priorYearProjectBalance()'s own doc comment.
$app->get('/budget_req/project-prior-balance', function ($request, $response, $args) use ($BudgetReqService) {
    try {
        $params = $request->getQueryParams();
        $projectCode = trim((string) ($params['project_code'] ?? ''));
        $fiscalYr = (int) ($params['fiscal_yr'] ?? 0);
        if ($projectCode === '' || $fiscalYr <= 0) {
            return $response->withJson(['success' => false, 'message' => 'project_code and fiscal_yr are required.'], 400);
        }
        $result = $BudgetReqService->priorYearProjectBalance($projectCode, $fiscalYr);

        return $response->withJson($result, $result['success'] ? 200 : 400);
    } catch (\Exception $e) {
        return $response->withJson(['success' => false, 'message' => $e->getMessage()], 400);
    }
})->add($jwtMiddleware);

// Add one or more Programs (+ their project blocks + line items) to the budget
// request for the given (fiscal year, Region) — creates that request (status Draft)
// if it doesn't exist yet, or appends to it if it does and is still Draft.
// Rejected if that fiscal year's request has moved past Draft.
// body: { fiscal_yr, rc_id, programs: [ { program_code, sub_program_code, projects: [ { project_code, line_items: [{ account_id, particulars, proposed_amount }, ...] }, ... ] }, ... ] }
// The form's "+ Add Program" blocks are all sent in this ONE call, saved in ONE transaction —
// posting them one per call would let the first block's own program_submitted_at stamp lock the
// rest out; see BudgetReqService::addPrograms()'s own doc comment.
// The older single-Program body ({ program_code, sub_program_code, projects }, no programs[]) is
// still accepted and treated as a one-block batch.
$app->post('/budget_req/add', function ($request, $response, $args) use ($BudgetReqService, $budgetReqParseBody) {
    try {
        $body     = $budgetReqParseBody($request);
        $programs = $body['programs'] ?? null;

        if (!is_array($programs) || empty($programs)) {
            $projects = $body['projects'] ?? [];
            if (!is_array($projects) || empty($projects)) {
                return $response->withJson(['success' => false, 'message' => 'programs is required and must be a non-empty array.'], 400);
            }
            $programs = [[
                'program_code' => $body['program_code'] ?? '',
                'sub_program_code' => $body['sub_program_code'] ?? '',
                'projects' => $projects,
            ]];
        }

        // Program/Sub-Program/Project origination is reserved for FMD (or a superadmin) — a Regional / District
        // office now files a COE request only (POST /budget_req/add-coe, no such restriction there). Mirrors the
        // client-side hide in budget-req-page.php ($_bgr_canAddProgram), enforced here too so the rule holds even
        // if this endpoint is called directly.
        $userId = (int) $request->getAttribute('user_id');
        if (!GlobalService::isFmdUser($userId) && !GlobalService::isSuperAdminUser($userId)) {
            return $response->withJson(['success' => false, 'message' =>
                'Program-based budget requests are reserved for FMD. Your office may only submit a COE budget request.'], 403);
        }

        // rc_id: which Region this budget request is FOR, not the (FMD) caller's own account — picked
        // on the form's own #bgr-region (form/budget-req-form.php) and required there before this is
        // ever called. ONE header per (fiscal_yr, rc_id) (see
        // BudgetReqService::fetchHeaderByFiscalYearAndRc()), so this is what decides whether a Program
        // joins an existing request for that Region or starts a new one.
        $rcId = trim((string) ($body['rc_id'] ?? ''));
        if ($rcId === '') {
            return $response->withJson(['success' => false, 'message' => 'Select a region for this budget request.'], 400);
        }
        $body['rc_id'] = $rcId;

        $result = $BudgetReqService->addPrograms($body, $programs);

        return $response->withJson($result, $result['success'] ? 201 : 400);
    } catch (\Exception $e) {
        return $response->withJson(['success' => false, 'message' => $e->getMessage()], 400);
    }
})->add($jwtMiddleware);

// Update one Program's project blocks + line items (fully replaced).
// Sibling programs under the same budget request are untouched. Rejected
// once that request has moved past Draft.
// body: { program_code, sub_program_code, projects: [...] }
// Accepts PUT (plain JSON) or POST (FormData with new attachment files) —
// PHP only populates $_FILES/multipart bodies on POST, so a save with new
// documents to upload must come in as POST; everything else still works as PUT.
$app->map(['PUT', 'POST'], '/budget_req/program/update/{budget_req_program_id}', function ($request, $response, $args) use ($BudgetReqService, $budgetReqParseBody) {
    try {
        $body     = $budgetReqParseBody($request);
        $projects = $body['projects'] ?? [];

        if (!is_array($projects) || empty($projects)) {
            return $response->withJson(['success' => false, 'message' => 'projects is required and must be a non-empty array.'], 400);
        }

        // Same restriction as POST /budget_req/add — see its comment.
        $userId = (int) $request->getAttribute('user_id');
        if (!GlobalService::isFmdUser($userId) && !GlobalService::isSuperAdminUser($userId)) {
            return $response->withJson(['success' => false, 'message' =>
                'Program-based budget requests are reserved for FMD. Your office may only submit a COE budget request.'], 403);
        }

        $result = $BudgetReqService->updateProgram($args['budget_req_program_id'], $body, $projects);

        return $response->withJson($result, $result['success'] ? 200 : 400);
    } catch (\Exception $e) {
        return $response->withJson(['success' => false, 'message' => $e->getMessage()], 400);
    }
})->add($jwtMiddleware);

// Add a batch of line items — NO Program/Sub-Program/Project at all — to the SAME header
// a regular /add would use for the given fiscal year + office (one budget_req row per
// (fiscal_yr, rc_id) — see migration 45). Creates it (status Draft) if it doesn't exist
// yet, or appends to it if it does and is still Draft/Returned; a header can end up with
// Programs, COE line items, or both. body: { fiscal_yr, line_items: [{ account_id, particulars, proposed_amount }, ...], supporting_documents: [...] }
$app->post('/budget_req/add-coe', function ($request, $response, $args) use ($BudgetReqService, $budgetReqCoeParseBody) {
    try {
        $body      = $budgetReqCoeParseBody($request);
        $lineItems = $body['line_items'] ?? [];

        if (!is_array($lineItems) || empty($lineItems)) {
            return $response->withJson(['success' => false, 'message' => 'line_items is required and must be a non-empty array.'], 400);
        }

        // rc_id is auto-detected from the caller's own account — same rule as /add.
        $rcId = GlobalService::getUserRcId();
        if ($rcId === null) {
            return $response->withJson(['success' => false, 'message' =>
                'Your account has no RC assigned (uac.users.rc_id). Ask an administrator to set it.'], 400);
        }
        $body['rc_id'] = $rcId;

        $result = $BudgetReqService->addCoeRequest($body, $lineItems, $body['supporting_documents'] ?? []);

        return $response->withJson($result, $result['success'] ? 201 : 400);
    } catch (\Exception $e) {
        return $response->withJson(['success' => false, 'message' => $e->getMessage()], 400);
    }
})->add($jwtMiddleware);

// Fully replaces a COE request's line items + supporting documents. Rejected once that
// request has moved past Draft/Returned. Accepts PUT (plain JSON) or POST (FormData
// with new attachment files) — same PUT-vs-POST rule as /program/update above.
// body: { line_items: [...], supporting_documents: [...] }
$app->map(['PUT', 'POST'], '/budget_req/coe/update/{budget_reference_number}', function ($request, $response, $args) use ($BudgetReqService, $budgetReqCoeParseBody) {
    try {
        $body      = $budgetReqCoeParseBody($request);
        $lineItems = $body['line_items'] ?? [];

        if (!is_array($lineItems) || empty($lineItems)) {
            return $response->withJson(['success' => false, 'message' => 'line_items is required and must be a non-empty array.'], 400);
        }

        $result = $BudgetReqService->updateCoeRequest($args['budget_reference_number'], $lineItems, $body['supporting_documents'] ?? []);

        return $response->withJson($result, $result['success'] ? 200 : 400);
    } catch (\Exception $e) {
        return $response->withJson(['success' => false, 'message' => $e->getMessage()], 400);
    }
})->add($jwtMiddleware);

// Submits ONE side of the request — ?side=co (-> "For Endorsement", the Budget Head) or ?side=coe (-> "For Review"), required. Never both
// at once even if the other side also has new content: see BudgetReqService::submitForReview()'s own
// doc comment for why (one office's submit must never sweep in the other office's unsubmitted side).
$app->put('/budget_req/submit-for-review/{id}', function ($request, $response, $args) use ($BudgetReqService) {
    try {
        $side = (string) ($request->getQueryParams()['side'] ?? '');
        $result = $BudgetReqService->submitForReview($args['id'], (int) $request->getAttribute('user_id'), $side);

        return $response->withJson($result, $result['success'] ? 200 : (!empty($result['forbidden']) ? 403 : 400));
    } catch (\Exception $e) {
        return $response->withJson(['success' => false, 'message' => $e->getMessage()], 400);
    }
})->add($jwtMiddleware);

// The review chain (BudgetReqService::REVIEW_STEPS): For Review -> [Budget Officer: endorse] -> For Endorsement ->
// [Budget Head: approve] -> Approved, and a Return goes ONE step back. The three calls below act as the logged-in
// user (the verified JWT's user_id): only an FMD user holding the user level of the request's CURRENT step may act —
// anyone else gets 403 (the service sets `forbidden` for that).

// Budget Processing "Endorse" (Budget Officer) — saves each line item's type_of_fund_id (required)
// and component_id (optional — hidden in budget-processing-form.php's own UI) and moves a
// "For Review" / "Returned to Budget Officer" request to "For Endorsement".
$app->put('/budget_req/endorse/{id}', function ($request, $response, $args) use ($BudgetReqService) {
    try {
        $body   = $request->getParsedBody();
        $items  = is_array($body['items'] ?? null) ? $body['items'] : [];
        $result = $BudgetReqService->endorse($args['id'], $items, (int) $request->getAttribute('user_id'));

        return $response->withJson($result, $result['success'] ? 200 : (!empty($result['forbidden']) ? 403 : 400));
    } catch (\Exception $e) {
        return $response->withJson(['success' => false, 'message' => $e->getMessage()], 400);
    }
})->add($jwtMiddleware);

// Budget Preview "Approve" (Budget Head) — moves a "For Endorsement" request to "Approved". ?side=co approves the CO side (default: COE).
$app->put('/budget_req/approve/{id}', function ($request, $response, $args) use ($BudgetReqService) {
    try {
        $result = $BudgetReqService->approve($args['id'], (int) $request->getAttribute('user_id'), (string) ($request->getQueryParams()['side'] ?? 'coe'));

        return $response->withJson($result, $result['success'] ? 200 : (!empty($result['forbidden']) ? 403 : 400));
    } catch (\Exception $e) {
        return $response->withJson(['success' => false, 'message' => $e->getMessage()], 400);
    }
})->add($jwtMiddleware);

// Budget Processing / Budget Preview "Return" — ONE step back and saves the (required) reason in
// budget_req.remarks: the Budget Head's return gives "Returned to Budget Officer", the Budget Officer's gives
// "Returned" (the originating office).   body: { remarks }
$app->put('/budget_req/return/{id}', function ($request, $response, $args) use ($BudgetReqService) {
    try {
        $body   = $request->getParsedBody();
        $result = $BudgetReqService->returnRequest(
            $args['id'],
            is_array($body) && is_string($body['remarks'] ?? null) ? $body['remarks'] : null,
            (int) $request->getAttribute('user_id'),
            (string) ($request->getQueryParams()['side'] ?? 'coe')
        );

        return $response->withJson($result, $result['success'] ? 200 : (!empty($result['forbidden']) ? 403 : 400));
    } catch (\Exception $e) {
        return $response->withJson(['success' => false, 'message' => $e->getMessage()], 400);
    }
})->add($jwtMiddleware);

// Delete
$app->delete('/budget_req/delete/{id}', function ($request, $response, $args) use ($BudgetReqService) {
    try {
        $result = $BudgetReqService->delete($args['id']);

        return $response->withJson($result, $result['success'] ? 200 : 400);
    } catch (\Exception $e) {
        return $response->withJson(['success' => false, 'message' => $e->getMessage()], 400);
    }
})->add($jwtMiddleware);

// Delete one Program from its budget request — if it was the last Program
// left, the now-empty header is removed too. Rejected once the request has
// left Draft (same rule as program update).
$app->delete('/budget_req/program/delete/{budget_req_program_id}', function ($request, $response, $args) use ($BudgetReqService) {
    try {
        $result = $BudgetReqService->deleteProgram($args['budget_req_program_id']);

        return $response->withJson($result, $result['success'] ? 200 : 400);
    } catch (\Exception $e) {
        return $response->withJson(['success' => false, 'message' => $e->getMessage()], 400);
    }
})->add($jwtMiddleware);

// Deletes a header's own headless (COE) line items only — sibling Programs under the same
// header, if any, are untouched. If it had no Programs either, the now-empty header is
// removed too (same rule as /program/delete above).
$app->delete('/budget_req/coe/delete/{budget_reference_number}', function ($request, $response, $args) use ($BudgetReqService) {
    try {
        $result = $BudgetReqService->deleteCoeLineItems($args['budget_reference_number']);

        return $response->withJson($result, $result['success'] ? 200 : 400);
    } catch (\Exception $e) {
        return $response->withJson(['success' => false, 'message' => $e->getMessage()], 400);
    }
})->add($jwtMiddleware);

// Lists one project's supporting documents (each with a presigned view_url
// for an upload, or its raw external_link). Scoped by (budget_req_program_id,
// project_code) — see fims_budget_req_project_attachment.sql for why.
// A COE request has no Project to scope by — pass budget_reference_number ALONE
// (no budget_req_program_id/project_code) to list its headless attachments instead.
$app->get('/budget_req_project_attachment/list', function ($request, $response, $args) use ($BudgetReqService) {
    try {
        $params             = $request->getQueryParams();
        $budgetReqProgramId = (int) ($params['budget_req_program_id'] ?? 0);
        $projectCode        = trim((string) ($params['project_code'] ?? ''));
        $budgetReferenceNumber = trim((string) ($params['budget_reference_number'] ?? ''));

        if ($budgetReqProgramId <= 0 && $projectCode === '' && $budgetReferenceNumber !== '') {
            $result = $BudgetReqService->fetchAttachmentsForRequest($budgetReferenceNumber);

            return $response->withJson($result, $result['success'] ? 200 : 400);
        }

        if ($budgetReqProgramId <= 0 || $projectCode === '') {
            return $response->withJson(['success' => false, 'message' => 'budget_req_program_id and project_code are required (or budget_reference_number alone, for a COE request).'], 400);
        }

        $result = $BudgetReqService->fetchAttachmentsForProject($budgetReqProgramId, $projectCode);

        return $response->withJson($result, $result['success'] ? 200 : 400);
    } catch (\Exception $e) {
        return $response->withJson(['success' => false, 'message' => $e->getMessage()], 400);
    }
})->add($jwtMiddleware);

// Deletes one attachment — rejected unless its parent request is still Draft.
$app->delete('/budget_req_project_attachment/delete/{id}', function ($request, $response, $args) use ($BudgetReqService) {
    try {
        $result = $BudgetReqService->deleteAttachment((int) $args['id']);

        return $response->withJson($result, $result['success'] ? 200 : 400);
    } catch (\Exception $e) {
        return $response->withJson(['success' => false, 'message' => $e->getMessage()], 400);
    }
})->add($jwtMiddleware);

// "Print COB" -> "Per Region" / "Per Program" (readone/budget-req-readone.php, bgrv_printCob()): a real .xlsx —
// Capital Outlay either broken down by Regional office (each row also rolling up its nested District offices) or
// as the full Program -> Sub-Program -> Project tree, plus one combined Corporate Operating Expenditure total
// (Personnel Services / MOOE) either way. Built from the SAME budget_req / budget_line_items tables the "View as
// COB" modal reads (any status, not just Approved) — see BudgetReqCobReportService::report(). Same RC-scoping
// convention as /budget_req/all (GlobalService::resolveBudgetReqRcFilter()): a Regional/District user only ever
// sees their own office's, a central reviewer with central=1 sees every office's.
// query: mode ('region' | 'program', required), fiscal_yr (optional, '' = every year),
//        format ('xlsx' default — "Export to Excel", or 'pdf' — "Preview and Print")
// response: { success: true, filename, mime, data: base64 } | { success: false, message }
$app->get('/budget_req/cob-print', function ($request, $response, $args) use ($BudgetReqCobReportService) {
    try {
        $params = $request->getQueryParams();
        $scope  = GlobalService::getUserRcScope((int) $request->getAttribute('user_id'));
        $rcId   = GlobalService::resolveBudgetReqRcFilter($scope, $params);
        $result = $BudgetReqCobReportService->report(
            (string) ($params['mode'] ?? ''),
            (string) ($params['fiscal_yr'] ?? ''),
            $rcId,
            (string) ($params['format'] ?? 'xlsx')
        );
        $code   = $result['success'] ? 200 : ($result['httpCode'] ?? 400);
        unset($result['httpCode']);

        return $response->withJson($result, $code);
    } catch (\Exception $e) {
        return $response->withJson(['success' => false, 'message' => $e->getMessage()], 400);
    }
})->add($jwtMiddleware);
