<?php

namespace PHPMaker2024\FIMS;

use PHPMaker2024\FIMS\Service\GlobalService;
use PHPMaker2024\FIMS\Service\CashAdvanceService;

/**
 * Regional Operating Cash Advance — Authority and Schedule Registry (fims.cash_advances), the page
 * app/pages/ca-page.php.
 *
 * An authority is registered FOR a Special Disbursing Officer who is already in the Accountable Officer Registry
 * (/accountable-officers), which supplies the designation order, fidelity bond and approved accountability — see
 * /cash-advances/officer-defaults/{id} and CashAdvanceService's own docblock.
 *
 *   GET    /cash-advances/lookups                  statuses + release frequencies (filters, form options)
 *   GET    /cash-advances/officer-defaults/{id}    the SDO's registry facts (read-only)
 *   GET    /cash-advances/bank-accounts?rc_id=     the region's active bank accounts (Bank Registry)
 *   GET    /cash-advances/budget-reference?rc_id=&fiscal_yr=   the region's approved COB budget (CobService)
 *   GET    /cash-advances/all | /list | /read/{id}
 *   POST   /cash-advances/add                      save a new authority as a Draft
 *   PATCH  /cash-advances/update/{id}              edit a Draft / Returned one
 *   PATCH  /cash-advances/submit/{id}              Draft / Returned -> For Approval
 *   PATCH  /cash-advances/review/{id}              { action: approve|return, remarks? } For Approval -> Approved / Returned
 *   DELETE /cash-advances/delete/{id}              soft delete (Draft / Returned only)
 *
 * Like the COB, the list and the budget are limited to the caller's own RC (and everything under it); the central
 * review RC sees every RC when the request carries central=1 — the server checks the caller's own RC, so the
 * parameter alone grants nothing (GlobalService::resolveBudgetReqRcFilter()).
 */
$CashAdvanceService = new CashAdvanceService();

/** The RC the caller is limited to ('' = every RC) — comes from the logged-in user, never from a filter. */
$caScopeRcId = static function ($request): string {
    $scope = GlobalService::getUserRcScope((int) $request->getAttribute('user_id'));

    return GlobalService::resolveBudgetReqRcFilter($scope, $request->getQueryParams());
};

/** Filters shared by /list and /all. */
$caFilters = static function (array $p): array {
    return [
        'search' => (string) ($p['search'] ?? ''),
        'status_id' => $p['status_id'] ?? null,
        'status_code' => (string) ($p['status_code'] ?? ''),
        'rc_id' => (string) ($p['rc_id'] ?? ''),
        'fiscal_yr' => $p['fiscal_yr'] ?? null,
        'type_of_fund_id' => $p['type_of_fund_id'] ?? null,
        'accountable_officer_id' => $p['accountable_officer_id'] ?? null,
    ];
};

$app->get('/cash-advances/lookups', function ($request, $response, $args) use ($CashAdvanceService) {
    try {
        $result = $CashAdvanceService->fetchLookups();

        return $response->withJson($result, $result['success'] ? 200 : 500);
    } catch (\Exception $e) {
        LogError('GET /cash-advances/lookups ' . $e->getMessage());

        return $response->withJson(['success' => false, 'message' => 'Internal server error'], 500);
    }
})->add($accessMiddleware)->add($jwtMiddleware);

$app->get('/cash-advances/officer-defaults/{id}', function ($request, $response, $args) use ($CashAdvanceService) {
    try {
        $result = $CashAdvanceService->officerDefaults($args['id']);

        return $response->withJson($result, $result['success'] ? 200 : 404);
    } catch (\Exception $e) {
        LogError('GET /cash-advances/officer-defaults ' . $e->getMessage());

        return $response->withJson(['success' => false, 'message' => 'Internal server error'], 500);
    }
})->add($accessMiddleware)->add($jwtMiddleware);

$app->get('/cash-advances/bank-accounts', function ($request, $response, $args) use ($CashAdvanceService) {
    try {
        $result = $CashAdvanceService->bankAccounts((string) ($request->getQueryParams()['rc_id'] ?? ''));

        return $response->withJson($result, $result['success'] ? 200 : 500);
    } catch (\Exception $e) {
        LogError('GET /cash-advances/bank-accounts ' . $e->getMessage());

        return $response->withJson(['success' => false, 'message' => 'Internal server error'], 500);
    }
})->add($accessMiddleware)->add($jwtMiddleware);

$app->get('/cash-advances/budget-reference', function ($request, $response, $args) use ($CashAdvanceService, $caScopeRcId) {
    try {
        $p = $request->getQueryParams();
        $result = $CashAdvanceService->budgetReference((string) ($p['rc_id'] ?? ''), (int) ($p['fiscal_yr'] ?? 0), $caScopeRcId($request));

        return $response->withJson($result, $result['success'] ? 200 : 400);
    } catch (\Exception $e) {
        LogError('GET /cash-advances/budget-reference ' . $e->getMessage());

        return $response->withJson(['success' => false, 'message' => 'Internal server error'], 500);
    }
})->add($accessMiddleware)->add($jwtMiddleware);

// Every matching record, unpaginated (dropdowns)
$app->get('/cash-advances/all', function ($request, $response, $args) use ($CashAdvanceService, $caFilters, $caScopeRcId) {
    try {
        $result = $CashAdvanceService->fetchAll(null, 0, $caFilters($request->getQueryParams()), $caScopeRcId($request));

        return $response->withJson($result, $result['success'] ? 200 : 500);
    } catch (\Exception $e) {
        LogError('GET /cash-advances/all ' . $e->getMessage());

        return $response->withJson(['success' => false, 'message' => 'Internal server error'], 500);
    }
})->add($accessMiddleware)->add($jwtMiddleware);

// The registry list: page, limit + the filters above. `summary` covers every matching row (the KPI cards).
$app->get('/cash-advances/list', function ($request, $response, $args) use ($CashAdvanceService, $caFilters, $caScopeRcId) {
    try {
        $params = $request->getQueryParams();
        $page = isset($params['page']) ? (int) $params['page'] : 1;
        $limit = isset($params['limit']) ? (int) $params['limit'] : 15;
        $result = $CashAdvanceService->fetchAll($page, $limit, $caFilters($params), $caScopeRcId($request));

        return $response->withJson($result, $result['success'] ? 200 : 500);
    } catch (\Exception $e) {
        LogError('GET /cash-advances/list ' . $e->getMessage());

        return $response->withJson(['success' => false, 'message' => 'Internal server error'], 500);
    }
})->add($accessMiddleware)->add($jwtMiddleware);

// One record + its supporting documents (file_attachments[])
$app->get('/cash-advances/read/{id}', function ($request, $response, $args) use ($CashAdvanceService) {
    try {
        $result = $CashAdvanceService->fetchById($args['id']);

        return $response->withJson($result, $result['success'] ? 200 : 404);
    } catch (\Exception $e) {
        LogError('GET /cash-advances/read ' . $e->getMessage());

        return $response->withJson(['success' => false, 'message' => 'Internal server error'], 500);
    }
})->add($accessMiddleware)->add($jwtMiddleware);

// Save a new authority as a Draft — the creator comes from the verified JWT, never from the body
$app->post('/cash-advances/add', function ($request, $response, $args) use ($CashAdvanceService) {
    try {
        $userId = (int) $request->getAttribute('user_id');
        $result = $CashAdvanceService->create($request->getParsedBody() ?: [], $userId > 0 ? $userId : null);

        return $response->withJson($result, $result['success'] ? 201 : 400);
    } catch (\Exception $e) {
        LogError('POST /cash-advances/add ' . $e->getMessage());

        return $response->withJson(['success' => false, 'message' => 'Internal server error'], 500);
    }
})->add($accessMiddleware)->add($jwtMiddleware);

// Update (PATCH — only the fields sent are changed). status moves through /submit and /review, never here.
$app->patch('/cash-advances/update/{id}', function ($request, $response, $args) use ($CashAdvanceService) {
    try {
        $userId = (int) $request->getAttribute('user_id');
        $result = $CashAdvanceService->update($args['id'], $request->getParsedBody() ?: [], $userId > 0 ? $userId : null);

        return $response->withJson($result, $result['success'] ? 200 : 400);
    } catch (\Exception $e) {
        LogError('PATCH /cash-advances/update ' . $e->getMessage());

        return $response->withJson(['success' => false, 'message' => 'Internal server error'], 500);
    }
})->add($accessMiddleware)->add($jwtMiddleware);

$app->patch('/cash-advances/submit/{id}', function ($request, $response, $args) use ($CashAdvanceService) {
    try {
        $userId = (int) $request->getAttribute('user_id');
        $result = $CashAdvanceService->submit($args['id'], $userId > 0 ? $userId : null);

        return $response->withJson($result, $result['success'] ? 200 : 400);
    } catch (\Exception $e) {
        LogError('PATCH /cash-advances/submit ' . $e->getMessage());

        return $response->withJson(['success' => false, 'message' => 'Internal server error'], 500);
    }
})->add($accessMiddleware)->add($jwtMiddleware);

// body: { action: 'approve'|'return', remarks?: string } — remarks are required when returning
$app->patch('/cash-advances/review/{id}', function ($request, $response, $args) use ($CashAdvanceService) {
    try {
        $body = $request->getParsedBody();
        $action = is_array($body) && is_scalar($body['action'] ?? null) ? (string) $body['action'] : '';
        $remarks = is_array($body) && is_string($body['remarks'] ?? null) ? $body['remarks'] : null;
        $userId = (int) $request->getAttribute('user_id');
        $result = $CashAdvanceService->review($args['id'], $action, $remarks, $userId > 0 ? $userId : null);

        return $response->withJson($result, $result['success'] ? 200 : 400);
    } catch (\Exception $e) {
        LogError('PATCH /cash-advances/review ' . $e->getMessage());

        return $response->withJson(['success' => false, 'message' => 'Internal server error'], 500);
    }
})->add($accessMiddleware)->add($jwtMiddleware);

// Delete (soft) — the row stays, so its registration number is never reissued
$app->delete('/cash-advances/delete/{id}', function ($request, $response, $args) use ($CashAdvanceService) {
    try {
        $userId = (int) $request->getAttribute('user_id');
        $result = $CashAdvanceService->delete($args['id'], $userId > 0 ? $userId : null);

        return $response->withJson($result, $result['success'] ? 200 : 400);
    } catch (\Exception $e) {
        LogError('DELETE /cash-advances/delete ' . $e->getMessage());

        return $response->withJson(['success' => false, 'message' => 'Internal server error'], 500);
    }
})->add($accessMiddleware)->add($jwtMiddleware);
