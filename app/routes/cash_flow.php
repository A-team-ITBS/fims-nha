<?php

namespace PHPMaker2024\FIMS;

use PHPMaker2024\FIMS\Service\CashFlowService;
use PHPMaker2024\FIMS\Service\CashFlowDetailedLineService;

// Statement of Cash Flows — read-only, mirrors app/routes/income_statement.php (see
// CashFlowService.php for how each line is derived).
$CashFlowService = new CashFlowService();
$CashFlowLineService = new CashFlowDetailedLineService();

// Request body as an array (JSON or form), for the line-setup CRUD below.
$cfBody = static function ($request): array {
    $b = $request->getParsedBody();
    if (is_array($b) && $b) {
        return $b;
    }
    $raw = (string) $request->getBody();
    $j = json_decode($raw, true);

    return is_array($j) ? $j : [];
};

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

// ── Detailed line layout CRUD (the "Cash Flow Line Setup" page) ────────────────────────────────────

// GET /cash_flow/detailed/lines?layout=detailed|standard — the editable layout rows (seeds on first call).
$app->get('/cash_flow/detailed/lines', function ($request, $response, $args) use ($CashFlowLineService) {
    try {
        $layout = $request->getQueryParams()['layout'] ?? 'detailed';
        $layout = in_array($layout, ['detailed', 'standard', 'indirect'], true) ? $layout : 'detailed';

        return $response->withJson(['success' => true, 'data' => $CashFlowLineService->listLines($layout)], 200);
    } catch (\Exception $e) {
        LogError('GET /cash_flow/detailed/lines ' . $e->getMessage());

        return $response->withJson(['success' => false, 'message' => 'Failed to load cash-flow lines.'], 500);
    }
})->add($accessMiddleware)->add($jwtMiddleware);

// POST /cash_flow/detailed/lines — add a line.
$app->post('/cash_flow/detailed/lines', function ($request, $response, $args) use ($CashFlowLineService, $cfBody) {
    try {
        $result = $CashFlowLineService->createLine($cfBody($request));

        return $response->withJson($result, $result['success'] ? 200 : 400);
    } catch (\Exception $e) {
        LogError('POST /cash_flow/detailed/lines ' . $e->getMessage());

        return $response->withJson(['success' => false, 'message' => 'Failed to add the line.'], 500);
    }
})->add($accessMiddleware)->add($jwtMiddleware);

// PUT /cash_flow/detailed/lines/{id} — edit a line.
$app->put('/cash_flow/detailed/lines/{id}', function ($request, $response, $args) use ($CashFlowLineService, $cfBody) {
    try {
        $result = $CashFlowLineService->updateLine((int) $args['id'], $cfBody($request));

        return $response->withJson($result, $result['success'] ? 200 : 400);
    } catch (\Exception $e) {
        LogError('PUT /cash_flow/detailed/lines ' . $e->getMessage());

        return $response->withJson(['success' => false, 'message' => 'Failed to update the line.'], 500);
    }
})->add($accessMiddleware)->add($jwtMiddleware);

// DELETE /cash_flow/detailed/lines/{id} — remove a line.
$app->delete('/cash_flow/detailed/lines/{id}', function ($request, $response, $args) use ($CashFlowLineService) {
    try {
        $result = $CashFlowLineService->deleteLine((int) $args['id']);

        return $response->withJson($result, $result['success'] ? 200 : 400);
    } catch (\Exception $e) {
        LogError('DELETE /cash_flow/detailed/lines ' . $e->getMessage());

        return $response->withJson(['success' => false, 'message' => 'Failed to delete the line.'], 500);
    }
})->add($accessMiddleware)->add($jwtMiddleware);
