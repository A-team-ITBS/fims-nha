<?php

namespace PHPMaker2024\FIMS;

use PHPMaker2024\FIMS\Service\DofCashFlowService;

// DOF Statement of Cash Flow (treasury, monthly) — read-only, mirrors app/routes/scbaa.php.
// See DofCashFlowService.php for how each line/amount is derived.
$DofCashFlowService = new DofCashFlowService();

// GET /dof/cash-flow?fiscal_yr=2024&month=9&book_id=1
// All params optional (default: current year, current month, all books / consolidated).
$app->get('/dof/cash-flow', function ($request, $response, $args) use ($DofCashFlowService) {
    try {
        $params = $request->getQueryParams();
        $result = $DofCashFlowService->fetchCashFlow(
            isset($params['fiscal_yr']) && $params['fiscal_yr'] !== '' ? (int) $params['fiscal_yr'] : null,
            isset($params['month']) && $params['month'] !== '' ? (int) $params['month'] : null,
            isset($params['book_id']) && $params['book_id'] !== '' ? (int) $params['book_id'] : null
        );

        return $response->withJson($result, $result['success'] ? 200 : 500);
    } catch (\Exception $e) {
        LogError('GET /dof/cash-flow ' . $e->getMessage());

        return $response->withJson(['success' => false, 'message' => 'Internal server error'], 500);
    }
})->add($accessMiddleware)->add($jwtMiddleware);
