<?php

namespace PHPMaker2024\FIMS;

use PHPMaker2024\FIMS\Service\DofFinancingService;

// DOF Net Domestic Financing (Annex A-5) — read-only, mirrors app/routes/scbaa.php.
// See DofFinancingService.php for how each balance/flow is derived.
$DofFinancingService = new DofFinancingService();

// GET /dof/net-domestic-financing?fiscal_yr=2026&month=12&book_id=1
// All params optional (default: current year, current month, all books / consolidated).
$app->get('/dof/net-domestic-financing', function ($request, $response, $args) use ($DofFinancingService) {
    try {
        $params = $request->getQueryParams();
        $result = $DofFinancingService->fetchFinancing(
            isset($params['fiscal_yr']) && $params['fiscal_yr'] !== '' ? (int) $params['fiscal_yr'] : null,
            isset($params['month']) && $params['month'] !== '' ? (int) $params['month'] : null,
            isset($params['book_id']) && $params['book_id'] !== '' ? (int) $params['book_id'] : null
        );

        return $response->withJson($result, $result['success'] ? 200 : 500);
    } catch (\Exception $e) {
        LogError('GET /dof/net-domestic-financing ' . $e->getMessage());

        return $response->withJson(['success' => false, 'message' => 'Internal server error'], 500);
    }
})->add($accessMiddleware)->add($jwtMiddleware);
