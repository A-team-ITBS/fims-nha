<?php

namespace PHPMaker2024\FIMS;

use PHPMaker2024\FIMS\Service\BudgetAllocationService;
use PHPMaker2024\FIMS\Service\GlobalService;

$BudgetAllocationService = new BudgetAllocationService();

/**
 * Query-string filters shared by /all and /list.
 * search, fiscal_year, status_id, status (a status name, e.g. Approved), allocation_type, exclude_id,
 * document_type (CO / COE / CO,COE), class_totals (1: each row also carries ps_total / mooe_total / equipment_total), category_id, requesting_rc_id / requesting_district_id (narrow to one requesting office / district —
 * on top of the office scope below, so they never widen it), with_balance (1: only rows still holding an active
 * earmark — see BudgetAllocationService::fetchAlls()), sort_by / sort_dir (list only: see BudgetAllocationService::orderSql()).
 */
$budgetAllocationFilters = static function (array $p): array {
    return [
        'search' => (string) ($p['search'] ?? ''),
        'fiscal_year' => $p['fiscal_year'] ?? null,
        'status_id' => $p['status_id'] ?? null,
        'status' => (string) ($p['status'] ?? ''),
        'allocation_type' => (string) ($p['allocation_type'] ?? ''),
        'exclude_id' => $p['exclude_id'] ?? null,
        'with_balance' => $p['with_balance'] ?? null,
        'document_type' => (string) ($p['document_type'] ?? ''),
        'class_totals' => $p['class_totals'] ?? null,
        'category_id' => $p['category_id'] ?? null,
        'requesting_rc_id' => (string) ($p['requesting_rc_id'] ?? ''),
        'requesting_district_id' => $p['requesting_district_id'] ?? null,
        'sort_by' => (string) ($p['sort_by'] ?? ''),
        'sort_dir' => (string) ($p['sort_dir'] ?? ''),
    ];
};

/**
 * The filters of a LIST request, plus the OFFICE SCOPE — decided here, from the logged-in user, never by the client. It is
 * the rule the budget requests use (GlobalService::resolveBudgetReqRcFilter), applied to the request's requesting office:
 *  - a user with an office sees that office's requests and those of the offices under it (a client-sent rc_id is ignored);
 *  - a superadmin / a user without an office sees every office, and may narrow with ?rc_id=;
 *  - the central review office (FMD) sees every office, but only when the page says ?central=1 — the parameter alone grants
 *    nothing, the caller's own office is checked server-side.
 */
$budgetAllocationScopedFilters = static function ($request, array $p) use ($budgetAllocationFilters): array {
    $filters = $budgetAllocationFilters($p);
    $scope = GlobalService::getUserRcScope((int) $request->getAttribute('user_id'));
    $filters['rc_id'] = GlobalService::resolveBudgetReqRcFilter($scope, $p);

    return $filters;
};

// Departments for the Requesting Department / District pickers
$app->get('/budget_allocation/departments', function ($request, $response, $args) use ($BudgetAllocationService) {
    try {
        $result = $BudgetAllocationService->fetchDepartments();

        return $response->withJson($result, $result['success'] ? 200 : 500);
    } catch (\Exception $e) {
        LogError('GET /budget_allocation/departments '.$e->getMessage());

        return $response->withJson(['success' => false, 'message' => 'Internal server error'], 500);
    }
})->add($accessMiddleware)->add($jwtMiddleware);

// Statuses defined for memo requests (Status filter / form select)
$app->get('/budget_allocation/statuses', function ($request, $response, $args) use ($BudgetAllocationService) {
    try {
        $result = $BudgetAllocationService->fetchStatuses();

        return $response->withJson($result, $result['success'] ? 200 : 500);
    } catch (\Exception $e) {
        LogError('GET /budget_allocation/statuses '.$e->getMessage());

        return $response->withJson(['success' => false, 'message' => 'Internal server error'], 500);
    }
})->add($accessMiddleware)->add($jwtMiddleware);

// The SAROs an RFA can be charged to (the RFA form's SARO field): every live SARO, newest fiscal year first —
// [{ id, reference_id (the SARO number), description, fiscal_year, amount, date, authority_adjustment, charged, balance, project_code, … }]. Optional
// ?project_code= narrows to the SARO(s) tagged to that project (fims.fund_tracking.project_code — "02 -
// alter_table/91", set on the SARO's own form) — what the RFA/LAA form's SARO section reads to show its project's
// already-tagged SARO, read-only, instead of offering every live one to pick from.
$app->get('/budget_allocation/saros', function ($request, $response, $args) use ($BudgetAllocationService) {
    try {
        $result = $BudgetAllocationService->fetchSaros((string) ($request->getQueryParams()['project_code'] ?? ''));

        return $response->withJson($result, $result['success'] ? 200 : 500);
    } catch (\Exception $e) {
        LogError('GET /budget_allocation/saros '.$e->getMessage());

        return $response->withJson(['success' => false, 'message' => 'Internal server error'], 500);
    }
})->add($accessMiddleware)->add($jwtMiddleware);

// Fetch all — no pagination (for dropdowns, e.g. the Parent picker)
$app->get('/budget_allocation/all', function ($request, $response, $args) use ($BudgetAllocationService, $budgetAllocationScopedFilters) {
    try {
        $result = $BudgetAllocationService->fetchAlls(null, 10, $budgetAllocationScopedFilters($request, $request->getQueryParams()));

        return $response->withJson($result, $result['success'] ? 200 : 500);
    } catch (\Exception $e) {
        LogError('GET /budget_allocation/all '.$e->getMessage());

        return $response->withJson(['success' => false, 'message' => 'Internal server error'], 500);
    }
})->add($accessMiddleware)->add($jwtMiddleware);

// Fetch all (with pagination + summary). Optional: page, limit + the filters above
$app->get('/budget_allocation/list', function ($request, $response, $args) use ($BudgetAllocationService, $budgetAllocationFilters) {
    try {
        $params = $request->getQueryParams();
        $page = isset($params['page']) ? (int) $params['page'] : 1;
        $limit = isset($params['limit']) ? (int) $params['limit'] : 10;

        // Scope the list to the logged-in user's RC, same rule as /budget_req/list:
        //  - a Regional user sees its own memo requests plus its district offices';
        //  - a District user sees only its own;
        //  - FMD (the central review RC) sees every RC — central=1 is forced here because the page
        //    doesn't send it, and resolveBudgetReqRcFilter() still verifies the user's RC server-side,
        //    so it grants nothing to anyone else;
        //  - a superadmin / user without an RC is unrestricted.
        $scope = GlobalService::getUserRcScope((int) $request->getAttribute('user_id'));
        $filters = $budgetAllocationFilters($params);
        $filters['rc_id'] = GlobalService::resolveBudgetReqRcFilter($scope, $params + ['central' => '1']);

        $result = $BudgetAllocationService->fetchAlls($page, $limit, $filters);

        return $response->withJson($result, $result['success'] ? 200 : 500);
    } catch (\Exception $e) {
        LogError('GET /budget_allocation/list '.$e->getMessage());

        return $response->withJson(['success' => false, 'message' => 'Internal server error'], 500);
    }
})->add($accessMiddleware)->add($jwtMiddleware);

// Read one
$app->get('/budget_allocation/read/{id}', function ($request, $response, $args) use ($BudgetAllocationService) {
    try {
        $result = $BudgetAllocationService->fetchById($args['id'], true);   // + file_attachments[]
        if ($result['success']) {
            // where it stands in FMD's review chain, and whether the caller may decide it now (the Process modal's buttons)
            $result['data']['review'] = $BudgetAllocationService->reviewInfo($result['data'], (int) $request->getAttribute('user_id'));
        }

        return $response->withJson($result, $result['success'] ? 200 : 404);
    } catch (\Exception $e) {
        LogError('GET /budget_allocation/read '.$e->getMessage());

        return $response->withJson(['success' => false, 'message' => 'Internal server error'], 500);
    }
})->add($accessMiddleware)->add($jwtMiddleware);

// Add — the creator (user_id) comes from the verified JWT, never from the body
$app->post('/budget_allocation/add', function ($request, $response, $args) use ($BudgetAllocationService) {
    try {
        $userId = $request->getAttribute('user_id');
        $result = $BudgetAllocationService->create(
            $request->getParsedBody() ?: [],
            $userId !== null ? (int) $userId : null
        );

        return $response->withJson($result, $result['success'] ? 201 : 400);
    } catch (\Exception $e) {
        LogError('POST /budget_allocation/add '.$e->getMessage());

        return $response->withJson(['success' => false, 'message' => 'Internal server error'], 500);
    }
})->add($accessMiddleware)->add($jwtMiddleware);

// Update (PATCH — only the fields sent are changed)
$app->patch('/budget_allocation/update/{id}', function ($request, $response, $args) use ($BudgetAllocationService) {
    try {
        $userId = (int) $request->getAttribute('user_id');
        $result = $BudgetAllocationService->update($args['id'], $request->getParsedBody() ?: [], $userId > 0 ? $userId : null);

        return $response->withJson($result, $result['success'] ? 200 : 400);
    } catch (\Exception $e) {
        LogError('PATCH /budget_allocation/update '.$e->getMessage());

        return $response->withJson(['success' => false, 'message' => 'Internal server error'], 500);
    }
})->add($accessMiddleware)->add($jwtMiddleware);

// Delete (soft)
// Review — the Financial Management Department (FMD) approves or returns a request, one step at a time:
// For Review (Budget Officer) -> For Division Chief (FMD Division Chief) -> For Division Manager
// (FMD Division Manager) -> For Department Manager (FMD Department Manager) -> Approved. Body: { "decision": "approve" |
// "return", "remarks"?: string }. "approve" moves it to the next status (the allocation number itself is given earlier,
// at the Budget Officer's step — see /budget_allocation/reserve_number below; the last approval only still numbers a
// request that somehow reached it without one). "return" goes ONE step back (the Budget Officer's:
// 'Returned', the requesting office) and REQUIRES remarks (the reason, saved on budget_allocation.remarks). Anyone
// outside FMD, or without the user level of the current step, gets 403 — except a superadmin (user level -1), who may
// decide at every step — see BudgetAllocationService::process().
$app->patch('/budget_allocation/process/{id}', function ($request, $response, $args) use ($BudgetAllocationService) {
    try {
        $body = $request->getParsedBody();
        $decision = is_array($body) && is_scalar($body['decision'] ?? null) ? (string) $body['decision'] : '';
        $remarks = is_array($body) && is_string($body['remarks'] ?? null) ? $body['remarks'] : null;
        $result = $BudgetAllocationService->process($args['id'], $decision, (int) $request->getAttribute('user_id'), $remarks);

        return $response->withJson($result, $result['success'] ? 200 : (!empty($result['forbidden']) ? 403 : 400));
    } catch (\Exception $e) {
        LogError('PATCH /budget_allocation/process '.$e->getMessage());

        return $response->withJson(['success' => false, 'message' => 'Internal server error'], 500);
    }
})->add($accessMiddleware)->add($jwtMiddleware);

// Allocation number — given at the BUDGET OFFICER's step, not at the final approval: the Process modal
// (readone/memo-process-readone.php) asks for it as it opens, so the first step of the chain — the one that prints the
// certificate — already sees the real CBA / RFA / LAA number instead of an empty spot, and every later step and the
// final approval keep that same number. No body. Idempotent: a request that already has a number gets that one back
// and nothing is written. Only an FMD user holding the Budget Officer user level, on a request that is AT their step
// ('For Review' / 'Returned to Budget Officer'), may ask — anyone else gets 403, except a superadmin (user level -1).
// See BudgetAllocationService::reserveAllocationNumber().
$app->post('/budget_allocation/reserve_number/{id}', function ($request, $response, $args) use ($BudgetAllocationService) {
    try {
        $result = $BudgetAllocationService->reserveAllocationNumber($args['id'], (int) $request->getAttribute('user_id'));

        return $response->withJson($result, $result['success'] ? 200 : (!empty($result['forbidden']) ? 403 : 400));
    } catch (\Exception $e) {
        LogError('POST /budget_allocation/reserve_number '.$e->getMessage());

        return $response->withJson(['success' => false, 'message' => 'Internal server error'], 500);
    }
})->add($accessMiddleware)->add($jwtMiddleware);

$app->delete('/budget_allocation/delete/{id}', function ($request, $response, $args) use ($BudgetAllocationService) {
    try {
        $userId = (int) $request->getAttribute('user_id');
        $result = $BudgetAllocationService->delete($args['id'], $userId > 0 ? $userId : null);

        return $response->withJson($result, $result['success'] ? 200 : 400);
    } catch (\Exception $e) {
        LogError('DELETE /budget_allocation/delete '.$e->getMessage());

        return $response->withJson(['success' => false, 'message' => 'Internal server error'], 500);
    }
})->add($accessMiddleware)->add($jwtMiddleware);
