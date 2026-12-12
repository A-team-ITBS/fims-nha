<?php

namespace PHPMaker2024\FIMS;

use PHPMaker2024\FIMS\Service\ScbaaService;

// Statement of Comparison of Budget and Actual Amounts (SCBAA) — read-only, mirrors
// app/routes/cash_flow.php. See ScbaaService.php for how each line/column is derived.
$ScbaaService = new ScbaaService();

// GET /scbaa?fiscal_yr=2026&book_id=1
// fiscal_yr and book_id are optional (default: current year, all books / consolidated).
$app->get('/scbaa', function ($request, $response, $args) use ($ScbaaService) {
    try {
        $params = $request->getQueryParams();
        $result = $ScbaaService->fetchScbaa(
            isset($params['fiscal_yr']) && $params['fiscal_yr'] !== '' ? (int) $params['fiscal_yr'] : null,
            isset($params['book_id']) && $params['book_id'] !== '' ? (int) $params['book_id'] : null
        );

        return $response->withJson($result, $result['success'] ? 200 : 500);
    } catch (\Exception $e) {
        LogError('GET /scbaa ' . $e->getMessage());

        return $response->withJson(['success' => false, 'message' => 'Internal server error'], 500);
    }
})->add($accessMiddleware)->add($jwtMiddleware);
