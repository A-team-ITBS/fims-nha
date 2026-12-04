<?php

namespace PHPMaker2024\FIMS;

use PHPMaker2024\FIMS\Service\BudgetLineItemService;
use PHPMaker2024\FIMS\Service\GlobalService;

$BudgetLineItemService = new BudgetLineItemService();

// Fetch all — no pagination
$app->get('/budget_line_item/all', function ($request, $response, $args) use ($BudgetLineItemService) {
    try {
        $params = $request->getQueryParams();
        $result = $BudgetLineItemService->fetchAlls(null, 10, $params['fiscal_yr'] ?? '');

        return $response->withJson($result);
    } catch (\Exception $e) {
        return $response->withJson(['success' => false, 'message' => $e->getMessage()], 400);
    }
})->add($jwtMiddleware);

// Fetch all (with pagination) — used by the Chart of Accounts filtered list view
$app->get('/budget_line_item/list', function ($request, $response, $args) use ($BudgetLineItemService) {
    try {
        $params = $request->getQueryParams();
        $page   = isset($params['page']) ? (int) $params['page'] : 1;
        $limit  = isset($params['limit']) ? (int) $params['limit'] : 10;

        $result = $BudgetLineItemService->fetchAlls($page, $limit, $params['fiscal_yr'] ?? '');

        return $response->withJson($result);
    } catch (\Exception $e) {
        return $response->withJson(['success' => false, 'message' => $e->getMessage()], 400);
    }
})->add($jwtMiddleware);

// Line items of APPROVED budget requests — the Memo Request form's COB list (Type of Fund + Account Code).
// Optional: program_code, sub_program_code, project_code, fiscal_yr, type_of_fund_id — each narrows the list to what is attached to it.
// Scoped to the caller's own office (plus its descendants) — GlobalService::getUserRcScope(), same
// convention /budget_req/list uses — an admin (rc_id null) sees every office's, unrestricted.
$app->get('/budget_line_item/approved', function ($request, $response, $args) use ($BudgetLineItemService) {
    try {
        $params = $request->getQueryParams();
        $scope  = GlobalService::getUserRcScope((int) $request->getAttribute('user_id'));
        $result = $BudgetLineItemService->fetchApproved(
            (string) ($params['program_code'] ?? ''),
            (string) ($params['sub_program_code'] ?? ''),
            (string) ($params['project_code'] ?? ''),
            (string) ($params['fiscal_yr'] ?? ''),
            (string) ($params['type_of_fund_id'] ?? ''),
            (string) ($scope['rc_id'] ?? '')
        );

        return $response->withJson($result, $result['success'] ? 200 : 500);
    } catch (\Exception $e) {
        LogError('GET /budget_line_item/approved ' . $e->getMessage());

        return $response->withJson(['success' => false, 'message' => 'Internal server error'], 500);
    }
})->add($accessMiddleware)->add($jwtMiddleware);

// Types of fund that exist on APPROVED line items — the Memo Request form's Type of Fund dropdown. Optional:
// program_code, sub_program_code, project_code, fiscal_yr — the same filters as /budget_line_item/approved (but no type_of_fund_id).
// Same rc_id scoping as /budget_line_item/approved, so the two always agree on which office's requests are in play.
$app->get('/budget_line_item/approved/type_of_fund', function ($request, $response, $args) use ($BudgetLineItemService) {
    try {
        $params = $request->getQueryParams();
        $scope  = GlobalService::getUserRcScope((int) $request->getAttribute('user_id'));
        $result = $BudgetLineItemService->fetchApprovedTypesOfFund(
            (string) ($params['program_code'] ?? ''),
            (string) ($params['sub_program_code'] ?? ''),
            (string) ($params['project_code'] ?? ''),
            (string) ($params['fiscal_yr'] ?? ''),
            (string) ($scope['rc_id'] ?? '')
        );

        return $response->withJson($result, $result['success'] ? 200 : 500);
    } catch (\Exception $e) {
        LogError('GET /budget_line_item/approved/type_of_fund ' . $e->getMessage());

        return $response->withJson(['success' => false, 'message' => 'Internal server error'], 500);
    }
})->add($accessMiddleware)->add($jwtMiddleware);

// Earmarks against one line item — the "why is the available balance lower than the line's revised
// amount" drill-down: one row per Approved CBA/CFA reservation (active/released) or RFA/LAA conversion
// (converted), each carrying its own allocation's reference number, type and status.
$app->get('/budget_line_item/{id}/earmarks', function ($request, $response, $args) use ($BudgetLineItemService) {
    try {
        $result = $BudgetLineItemService->fetchEarmarks((int) $args['id']);

        return $response->withJson($result, $result['success'] ? 200 : 500);
    } catch (\Exception $e) {
        LogError('GET /budget_line_item/{id}/earmarks ' . $e->getMessage());

        return $response->withJson(['success' => false, 'message' => 'Internal server error'], 500);
    }
})->add($accessMiddleware)->add($jwtMiddleware);

// The SAME live fields /budget_line_item/approved shows (Component, Sub-Component, Source of Fund, Program
// Source, Available Amount), by budget_line_item_id instead of "approved for this project" — for the Memo
// Request Process modal's own "Budget Details" card (memo-process-readone.php), which already knows which
// line(s) a request references (budget_allocation.line_transaction) but never fetched their live details.
// ?ids=1,2,3 (comma-separated budget_line_item_id values); unknown/deleted ids are silently dropped.
$app->get('/budget_line_item/by_ids', function ($request, $response, $args) use ($BudgetLineItemService) {
    try {
        $ids = array_filter(explode(',', (string) ($request->getQueryParams()['ids'] ?? '')), fn ($v) => trim($v) !== '');
        $result = $BudgetLineItemService->fetchByIds($ids);

        return $response->withJson($result, $result['success'] ? 200 : 500);
    } catch (\Exception $e) {
        LogError('GET /budget_line_item/by_ids ' . $e->getMessage());

        return $response->withJson(['success' => false, 'message' => 'Internal server error'], 500);
    }
})->add($accessMiddleware)->add($jwtMiddleware);

// Read one
$app->get('/budget_line_item/read/{id}', function ($request, $response, $args) use ($BudgetLineItemService) {
    try {
        $result = $BudgetLineItemService->fetchById($args['id']);

        return $response->withJson($result);
    } catch (\Exception $e) {
        return $response->withJson(['success' => false, 'message' => $e->getMessage()], 400);
    }
})->add($jwtMiddleware);

// Add — attach one more line item to an existing header
$app->post('/budget_line_item/add', function ($request, $response, $args) use ($BudgetLineItemService) {
    try {
        $body   = $request->getParsedBody();
        $result = $BudgetLineItemService->create($body);

        return $response->withJson($result, $result['success'] ? 201 : 400);
    } catch (\Exception $e) {
        return $response->withJson(['success' => false, 'message' => $e->getMessage()], 400);
    }
})->add($jwtMiddleware);

// Update
$app->put('/budget_line_item/update/{id}', function ($request, $response, $args) use ($BudgetLineItemService) {
    try {
        $body   = $request->getParsedBody();
        $result = $BudgetLineItemService->update($args['id'], $body);

        return $response->withJson($result, $result['success'] ? 200 : 400);
    } catch (\Exception $e) {
        return $response->withJson(['success' => false, 'message' => $e->getMessage()], 400);
    }
})->add($jwtMiddleware);

// Delete
$app->delete('/budget_line_item/delete/{id}', function ($request, $response, $args) use ($BudgetLineItemService) {
    try {
        $result = $BudgetLineItemService->delete($args['id']);

        return $response->withJson($result, $result['success'] ? 200 : 400);
    } catch (\Exception $e) {
        return $response->withJson(['success' => false, 'message' => $e->getMessage()], 400);
    }
})->add($jwtMiddleware);
