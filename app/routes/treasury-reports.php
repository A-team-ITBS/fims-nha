<?php

namespace PHPMaker2024\FIMS;

use PHPMaker2024\FIMS\Service\TreasuryReportsService;

/**
 * Treasury Reports API — backs app/pages/treasury-reports-page.php (TreasuryReportsService).
 *   GET /treasury-reports/lookups   bank accounts / departments / check series for the filter bar
 *   GET /treasury-reports/generate  ?report=disbursements|checks|ckdr|cdm|radai|raf|cashposition|drftla&...
 */
$TreasuryReportsService = new TreasuryReportsService();

$app->get('/treasury-reports/lookups', function ($request, $response) use ($TreasuryReportsService) {
    try {
        $result = $TreasuryReportsService->getLookups();

        return $response->withJson($result, $result['success'] ? 200 : 500);
    } catch (\Exception $e) {
        LogError('GET /treasury-reports/lookups ' . $e->getMessage());

        return $response->withJson(['success' => false, 'message' => 'Internal server error'], 500);
    }
})->add($accessMiddleware)->add($jwtMiddleware);

$app->get('/treasury-reports/generate', function ($request, $response) use ($TreasuryReportsService) {
    try {
        $result = json_decode($TreasuryReportsService->generate($request->getQueryParams()), true);

        return $response->withJson($result, $result['success'] ? 200 : 400);
    } catch (\Exception $e) {
        LogError('GET /treasury-reports/generate ' . $e->getMessage());

        return $response->withJson(['success' => false, 'message' => 'Internal server error'], 500);
    }
})->add($accessMiddleware)->add($jwtMiddleware);
