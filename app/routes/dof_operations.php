<?php

namespace PHPMaker2024\FIMS;

use PHPMaker2024\FIMS\Service\DofOperationsService;

// DOF Statement of Financial Operations (Table 31) — read-only, mirrors app/routes/scbaa.php.
// See DofOperationsService.php for how each line/column is derived.
$DofOperationsService = new DofOperationsService();

// GET /dof/financial-operations?fiscal_yr=2026&month=12&book_id=1
// All params optional (default: current year, current month, all books / consolidated).
$app->get('/dof/financial-operations', function ($request, $response, $args) use ($DofOperationsService) {
    try {
        $params = $request->getQueryParams();
        $result = $DofOperationsService->fetchOperations(
            isset($params['fiscal_yr']) && $params['fiscal_yr'] !== '' ? (int) $params['fiscal_yr'] : null,
            isset($params['month']) && $params['month'] !== '' ? (int) $params['month'] : null,
            isset($params['book_id']) && $params['book_id'] !== '' ? (int) $params['book_id'] : null
        );

        return $response->withJson($result, $result['success'] ? 200 : 500);
    } catch (\Exception $e) {
        LogError('GET /dof/financial-operations ' . $e->getMessage());

        return $response->withJson(['success' => false, 'message' => 'Internal server error'], 500);
    }
})->add($accessMiddleware)->add($jwtMiddleware);
