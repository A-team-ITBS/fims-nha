<?php

namespace PHPMaker2024\FIMS;

use PHPMaker2024\FIMS\Service\PettyCashFundService;

/**
 * Petty Cash Fund Registry — fims.petty_cash_funds, the page app/pages/pcf-page.php.
 *
 * A fund is established FOR an accountable officer who is already in the Accountable Officer
 * Registry (/accountable-officers), which supplies the custodian's office and GL/SL tagging —
 * see /petty-cash-funds/officer-defaults/{id} and PettyCashFundService's own docblock.
 *
 * There is no approval process on a fund yet: an established fund is Active at once. The status
 * plumbing is in place for one (see /status/{id} and the service's REVIEW_STEPS), so adding the
 * chain later does not change this file's shape.
 */
$PettyCashFundService = new PettyCashFundService();

/** Filters shared by /list and /all — see PettyCashFundService::fetchAll(). */
$pettyCashFundFilters = static function (array $p): array {
    return [
        'search' => (string) ($p['search'] ?? ''),
        'status_id' => $p['status_id'] ?? null,
        'status_code' => (string) ($p['status_code'] ?? ''),
        'rc_id' => (string) ($p['rc_id'] ?? ''),
        'type_of_fund_id' => $p['type_of_fund_id'] ?? null,
        'accountable_officer_id' => $p['accountable_officer_id'] ?? null,
        'acknowledged' => $p['acknowledged'] ?? null,
    ];
};

// The statuses defined for this module (the page's Status filter, and the Close / Activate actions)
$app->get('/petty-cash-funds/statuses', function ($request, $response, $args) use ($PettyCashFundService) {
    try {
        $result = $PettyCashFundService->fetchStatuses();

        return $response->withJson($result, $result['success'] ? 200 : 500);
    } catch (\Exception $e) {
        LogError('GET /petty-cash-funds/statuses ' . $e->getMessage());

        return $response->withJson(['success' => false, 'message' => 'Internal server error'], 500);
    }
})->add($accessMiddleware)->add($jwtMiddleware);

// The custodian picker has no endpoint of its own: it reads the shared
// GET /accountable-officers/all?status=ACTIVE&with_accountability=1 — the registry, filtered server-
// side to the officers who may actually hold a fund. An officer with no accountability amount is not
// returned at all, so the picker cannot offer what /petty-cash-funds/add would only refuse (that
// refusal still stands in PettyCashFundService::create(), since the picker is only a convenience).

// What the establishment form fills in once a custodian is picked: their office, GL account and
// sub-ledger, straight from the Accountable Officer Registry. Read-only — nothing is written.
$app->get('/petty-cash-funds/officer-defaults/{id}', function ($request, $response, $args) use ($PettyCashFundService) {
    try {
        $result = $PettyCashFundService->officerDefaults($args['id']);

        return $response->withJson($result, $result['success'] ? 200 : 404);
    } catch (\Exception $e) {
        LogError('GET /petty-cash-funds/officer-defaults ' . $e->getMessage());

        return $response->withJson(['success' => false, 'message' => 'Internal server error'], 500);
    }
})->add($accessMiddleware)->add($jwtMiddleware);

// Every matching fund, unpaginated (dropdowns)
$app->get('/petty-cash-funds/all', function ($request, $response, $args) use ($PettyCashFundService, $pettyCashFundFilters) {
    try {
        $result = $PettyCashFundService->fetchAll(null, 0, $pettyCashFundFilters($request->getQueryParams()));

        return $response->withJson($result, $result['success'] ? 200 : 500);
    } catch (\Exception $e) {
        LogError('GET /petty-cash-funds/all ' . $e->getMessage());

        return $response->withJson(['success' => false, 'message' => 'Internal server error'], 500);
    }
})->add($accessMiddleware)->add($jwtMiddleware);

// The registry list: page, limit + the filters above. `summary` covers every matching row (the KPI cards).
$app->get('/petty-cash-funds/list', function ($request, $response, $args) use ($PettyCashFundService, $pettyCashFundFilters) {
    try {
        $params = $request->getQueryParams();
        $page = isset($params['page']) ? (int) $params['page'] : 1;
        $limit = isset($params['limit']) ? (int) $params['limit'] : 15;

        $result = $PettyCashFundService->fetchAll($page, $limit, $pettyCashFundFilters($params));

        return $response->withJson($result, $result['success'] ? 200 : 500);
    } catch (\Exception $e) {
        LogError('GET /petty-cash-funds/list ' . $e->getMessage());

        return $response->withJson(['success' => false, 'message' => 'Internal server error'], 500);
    }
})->add($accessMiddleware)->add($jwtMiddleware);

// One fund + its supporting documents (file_attachments[])
$app->get('/petty-cash-funds/read/{id}', function ($request, $response, $args) use ($PettyCashFundService) {
    try {
        $result = $PettyCashFundService->fetchById($args['id']);

        return $response->withJson($result, $result['success'] ? 200 : 404);
    } catch (\Exception $e) {
        LogError('GET /petty-cash-funds/read ' . $e->getMessage());

        return $response->withJson(['success' => false, 'message' => 'Internal server error'], 500);
    }
})->add($accessMiddleware)->add($jwtMiddleware);

// Establish a fund — the creator (created_by) comes from the verified JWT, never from the body
$app->post('/petty-cash-funds/add', function ($request, $response, $args) use ($PettyCashFundService) {
    try {
        $userId = $request->getAttribute('user_id');
        $result = $PettyCashFundService->create(
            $request->getParsedBody() ?: [],
            $userId !== null ? (int) $userId : null
        );

        return $response->withJson($result, $result['success'] ? 201 : 400);
    } catch (\Exception $e) {
        LogError('POST /petty-cash-funds/add ' . $e->getMessage());

        return $response->withJson(['success' => false, 'message' => 'Internal server error'], 500);
    }
})->add($accessMiddleware)->add($jwtMiddleware);

// Custodian acknowledges receiving the fund's money (the funding DV must be Released) — body: { remarks?: string }
$app->post('/petty-cash-funds/acknowledge/{id}', function ($request, $response, $args) use ($PettyCashFundService) {
    try {
        $userId = (int) $request->getAttribute('user_id');
        $result = $PettyCashFundService->acknowledge($args['id'], $request->getParsedBody() ?: [], $userId > 0 ? $userId : null);

        return $response->withJson($result, $result['success'] ? 200 : 400);
    } catch (\Exception $e) {
        LogError('POST /petty-cash-funds/acknowledge ' . $e->getMessage());

        return $response->withJson(['success' => false, 'message' => 'Internal server error'], 500);
    }
})->add($accessMiddleware)->add($jwtMiddleware);

// Update (PATCH — only the fields sent are changed). status_id is NOT one of them: it moves
// through /status/{id} below, so an edit can never skip a review chain once one exists.
$app->patch('/petty-cash-funds/update/{id}', function ($request, $response, $args) use ($PettyCashFundService) {
    try {
        $userId = (int) $request->getAttribute('user_id');
        $result = $PettyCashFundService->update($args['id'], $request->getParsedBody() ?: [], $userId > 0 ? $userId : null);

        return $response->withJson($result, $result['success'] ? 200 : 400);
    } catch (\Exception $e) {
        LogError('PATCH /petty-cash-funds/update ' . $e->getMessage());

        return $response->withJson(['success' => false, 'message' => 'Internal server error'], 500);
    }
})->add($accessMiddleware)->add($jwtMiddleware);

// Move a fund to another status, by status CODE. Body: { "status_code": "CLOSED", "remarks"?: string }.
// Today that is just Close / re-Activate; it is also where an approval chain would be enforced
// (PettyCashFundService::changeStatus(), whose REVIEW_STEPS check is already written).
$app->patch('/petty-cash-funds/status/{id}', function ($request, $response, $args) use ($PettyCashFundService) {
    try {
        $body = $request->getParsedBody();
        $statusCode = is_array($body) && is_scalar($body['status_code'] ?? null) ? (string) $body['status_code'] : '';
        $remarks = is_array($body) && is_string($body['remarks'] ?? null) ? $body['remarks'] : null;
        $result = $PettyCashFundService->changeStatus($args['id'], $statusCode, (int) $request->getAttribute('user_id'), $remarks);

        return $response->withJson($result, $result['success'] ? 200 : 400);
    } catch (\Exception $e) {
        LogError('PATCH /petty-cash-funds/status ' . $e->getMessage());

        return $response->withJson(['success' => false, 'message' => 'Internal server error'], 500);
    }
})->add($accessMiddleware)->add($jwtMiddleware);

// ── Fund Closure (PCF Management) ─────────────────────────────────────────────────────────────────────
// Closure requests: every fund's, or one fund's with ?petty_cash_fund_id=
$app->get('/petty-cash-funds/closures', function ($request, $response, $args) use ($PettyCashFundService) {
    try {
        $fundId = (int) ($request->getQueryParams()['petty_cash_fund_id'] ?? 0);
        $result = $PettyCashFundService->fetchClosures($fundId > 0 ? $fundId : null);

        return $response->withJson($result, $result['success'] ? 200 : 500);
    } catch (\Exception $e) {
        LogError('GET /petty-cash-funds/closures ' . $e->getMessage());

        return $response->withJson(['success' => false, 'message' => 'Internal server error'], 500);
    }
})->add($accessMiddleware)->add($jwtMiddleware);

// File a closure request for a fund — body: { reason, multiple_node_id (authority document batch) }. The fund becomes For Closure.
$app->post('/petty-cash-funds/closure-request/{id}', function ($request, $response, $args) use ($PettyCashFundService) {
    try {
        $userId = (int) $request->getAttribute('user_id');
        $result = $PettyCashFundService->requestClosure($args['id'], $request->getParsedBody() ?: [], $userId > 0 ? $userId : null);

        return $response->withJson($result, $result['success'] ? 201 : 400);
    } catch (\Exception $e) {
        LogError('POST /petty-cash-funds/closure-request ' . $e->getMessage());

        return $response->withJson(['success' => false, 'message' => 'Internal server error'], 500);
    }
})->add($accessMiddleware)->add($jwtMiddleware);

// Approve / reject a pending closure request — body: { action: 'approve'|'reject', remarks?: string }
$app->patch('/petty-cash-funds/closure-review/{id}', function ($request, $response, $args) use ($PettyCashFundService) {
    try {
        $body = $request->getParsedBody();
        $action = is_array($body) && is_scalar($body['action'] ?? null) ? (string) $body['action'] : '';
        $remarks = is_array($body) && is_string($body['remarks'] ?? null) ? $body['remarks'] : null;
        $userId = (int) $request->getAttribute('user_id');
        $result = $PettyCashFundService->reviewClosure($args['id'], $action, $remarks, $userId > 0 ? $userId : null);

        return $response->withJson($result, $result['success'] ? 200 : 400);
    } catch (\Exception $e) {
        LogError('PATCH /petty-cash-funds/closure-review ' . $e->getMessage());

        return $response->withJson(['success' => false, 'message' => 'Internal server error'], 500);
    }
})->add($accessMiddleware)->add($jwtMiddleware);

// ── Fund Adjustment (PCF Management) ──────────────────────────────────────────────────────────────────
$app->get('/petty-cash-funds/adjustments', function ($request, $response, $args) use ($PettyCashFundService) {
    try {
        $fundId = (int) ($request->getQueryParams()['petty_cash_fund_id'] ?? 0);
        $result = $PettyCashFundService->fetchAdjustments($fundId > 0 ? $fundId : null);

        return $response->withJson($result, $result['success'] ? 200 : 500);
    } catch (\Exception $e) {
        LogError('GET /petty-cash-funds/adjustments ' . $e->getMessage());

        return $response->withJson(['success' => false, 'message' => 'Internal server error'], 500);
    }
})->add($accessMiddleware)->add($jwtMiddleware);

// body: { adjustment_type: INCREASE|DECREASE, new_amount, reason, multiple_node_id (supporting documents) }
$app->post('/petty-cash-funds/adjustment-request/{id}', function ($request, $response, $args) use ($PettyCashFundService) {
    try {
        $userId = (int) $request->getAttribute('user_id');
        $result = $PettyCashFundService->requestAdjustment($args['id'], $request->getParsedBody() ?: [], $userId > 0 ? $userId : null);

        return $response->withJson($result, $result['success'] ? 201 : 400);
    } catch (\Exception $e) {
        LogError('POST /petty-cash-funds/adjustment-request ' . $e->getMessage());

        return $response->withJson(['success' => false, 'message' => 'Internal server error'], 500);
    }
})->add($accessMiddleware)->add($jwtMiddleware);

// body: { action: 'approve'|'reject', remarks?: string }
$app->patch('/petty-cash-funds/adjustment-review/{id}', function ($request, $response, $args) use ($PettyCashFundService) {
    try {
        $body = $request->getParsedBody();
        $action = is_array($body) && is_scalar($body['action'] ?? null) ? (string) $body['action'] : '';
        $remarks = is_array($body) && is_string($body['remarks'] ?? null) ? $body['remarks'] : null;
        $userId = (int) $request->getAttribute('user_id');
        $result = $PettyCashFundService->reviewAdjustment($args['id'], $action, $remarks, $userId > 0 ? $userId : null);

        return $response->withJson($result, $result['success'] ? 200 : 400);
    } catch (\Exception $e) {
        LogError('PATCH /petty-cash-funds/adjustment-review ' . $e->getMessage());

        return $response->withJson(['success' => false, 'message' => 'Internal server error'], 500);
    }
})->add($accessMiddleware)->add($jwtMiddleware);

// Delete (soft) — the row stays, so its PCF number is never reissued
$app->delete('/petty-cash-funds/delete/{id}', function ($request, $response, $args) use ($PettyCashFundService) {
    try {
        $userId = (int) $request->getAttribute('user_id');
        $result = $PettyCashFundService->delete($args['id'], $userId > 0 ? $userId : null);

        return $response->withJson($result, $result['success'] ? 200 : 400);
    } catch (\Exception $e) {
        LogError('DELETE /petty-cash-funds/delete ' . $e->getMessage());

        return $response->withJson(['success' => false, 'message' => 'Internal server error'], 500);
    }
})->add($accessMiddleware)->add($jwtMiddleware);
