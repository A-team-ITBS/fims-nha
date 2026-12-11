<?php

namespace PHPMaker2024\FIMS;

use PHPMaker2024\FIMS\Service\CashFlowService;

// Statement of Cash Flows — read-only, mirrors app/routes/income_statement.php (see
// CashFlowService.php for how each line is derived).
$CashFlowService = new CashFlowService();

// A query param that is a valid YYYY-MM-DD date, else null (so only safe literals reach the SQL window).
$cfDate = static function ($params, string $key): ?string {
    $v = $params[$key] ?? '';

    return is_string($v) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) ? $v : null;
};

// GET /cash_flow?fiscal_yr=2026&book_id=1&method=indirect&period_from=2026-01-01&period_to=2026-06-30
// fiscal_yr and book_id are optional (default: current year, all books)
// method is optional (default: 'indirect', or 'direct')
$app->get('/cash_flow', function ($request, $response, $args) use ($CashFlowService, $cfDate) {
    try {
        $params = $request->getQueryParams();
        $method = isset($params['method']) && in_array($params['method'], ['direct', 'indirect'], true) ? $params['method'] : 'indirect';
        $result = $CashFlowService->fetchCashFlow(
            isset($params['fiscal_yr']) && $params['fiscal_yr'] !== '' ? (int) $params['fiscal_yr'] : null,
            isset($params['book_id']) && $params['book_id'] !== '' ? (int) $params['book_id'] : null,
            $method,
            $cfDate($params, 'period_from'),
            $cfDate($params, 'period_to')
        );

        return $response->withJson($result, $result['success'] ? 200 : 500);
    } catch (\Exception $e) {
        LogError('GET /cash_flow ' . $e->getMessage());

        return $response->withJson(['success' => false, 'message' => 'Internal server error'], 500);
    }
})->add($accessMiddleware)->add($jwtMiddleware);

// GET /cash_flow/consolidated?fiscal_yr=2026&method=direct — the multi-entity roll-up (Main Office,
// NGC, MPLC/PPMO side by side + TOTAL) for one fiscal year. fiscal_yr and method are optional
// (default: current year, indirect). No Book filter — every office is a column.
$app->get('/cash_flow/consolidated', function ($request, $response, $args) use ($CashFlowService, $cfDate) {
    try {
        $params = $request->getQueryParams();
        $method = isset($params['method']) && in_array($params['method'], ['direct', 'indirect'], true) ? $params['method'] : 'indirect';
        $result = $CashFlowService->fetchCashFlowConsolidated(
            isset($params['fiscal_yr']) && $params['fiscal_yr'] !== '' ? (int) $params['fiscal_yr'] : null,
            $method,
            $cfDate($params, 'period_from'),
            $cfDate($params, 'period_to')
        );

        return $response->withJson($result, $result['success'] ? 200 : 500);
    } catch (\Exception $e) {
        LogError('GET /cash_flow/consolidated ' . $e->getMessage());

        return $response->withJson(['success' => false, 'message' => 'Internal server error'], 500);
    }
})->add($accessMiddleware)->add($jwtMiddleware);

// GET /cash_flow/detailed?fiscal_yr=2026&book_id=1&period_from=&period_to= — the printed "Detailed
// Statements of Cash Flow": the Direct method broken into Cash Inflows / Cash Outflows with the full
// named-line breakdown, Current Year and Previous Year. fiscal_yr/book_id/period are optional.
$app->get('/cash_flow/detailed', function ($request, $response, $args) use ($CashFlowService, $cfDate) {
    try {
        $params = $request->getQueryParams();
        $result = $CashFlowService->fetchCashFlowDetailed(
            isset($params['fiscal_yr']) && $params['fiscal_yr'] !== '' ? (int) $params['fiscal_yr'] : null,
            isset($params['book_id']) && $params['book_id'] !== '' ? (int) $params['book_id'] : null,
            $cfDate($params, 'period_from'),
            $cfDate($params, 'period_to')
        );

        return $response->withJson($result, $result['success'] ? 200 : 500);
    } catch (\Exception $e) {
        LogError('GET /cash_flow/detailed ' . $e->getMessage());

        return $response->withJson(['success' => false, 'message' => 'Internal server error'], 500);
    }
})->add($accessMiddleware)->add($jwtMiddleware);
