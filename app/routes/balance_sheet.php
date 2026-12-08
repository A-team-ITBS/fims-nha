<?php

namespace PHPMaker2024\FIMS;

use PHPMaker2024\FIMS\Service\BalanceSheetService;

// Balance Sheet — read-only, one endpoint (see BalanceSheetService.php for how it's derived).
$BalanceSheetService = new BalanceSheetService();

// "Asset,Liability" (or account_type[]=Asset&account_type[]=Liability) -> ['Asset', 'Liability']
$bsList = function ($v): array {
    $items = is_array($v) ? $v : explode(',', (string) $v);

    return array_values(array_filter(array_map(fn ($x) => trim((string) $x), $items), fn ($x) => $x !== ''));
};

// GET /balance_sheet/filters — options for the page's GL Account multi-select filter: the chart's account types
// (Asset, Liability, Equity, Revenue, Expense).
$app->get('/balance_sheet/filters', function ($request, $response, $args) use ($BalanceSheetService) {
    try {
        $result = $BalanceSheetService->filters();

        return $response->withJson($result, $result['success'] ? 200 : 500);
    } catch (\Exception $e) {
        LogError('GET /balance_sheet/filters ' . $e->getMessage());

        return $response->withJson(['success' => false, 'message' => 'Internal server error'], 500);
    }
})->add($accessMiddleware)->add($jwtMiddleware);

// GET /balance_sheet?fiscal_yr=2026&book_id=1&view_mode=detailed&account_type=Asset,Liability
// — all optional (default: current year, all books, consolidated, every account type, every posting).
// view_mode is one of "consolidated" (group subtotals only), "detailed" (every account), "condensed"
// (section totals only). account_type is a comma-separated list (see BalanceSheetService::filterSql()).
$app->get('/balance_sheet', function ($request, $response, $args) use ($BalanceSheetService, $bsList) {
    try {
        $params = $request->getQueryParams();
        $result = $BalanceSheetService->fetchBalanceSheet(
            isset($params['fiscal_yr']) && $params['fiscal_yr'] !== '' ? (int) $params['fiscal_yr'] : null,
            isset($params['book_id']) && $params['book_id'] !== '' ? (int) $params['book_id'] : null,
            isset($params['view_mode']) && $params['view_mode'] !== '' ? (string) $params['view_mode'] : null,
            $bsList($params['account_type'] ?? '')
        );

        return $response->withJson($result, $result['success'] ? 200 : 500);
    } catch (\Exception $e) {
        LogError('GET /balance_sheet ' . $e->getMessage());

        return $response->withJson(['success' => false, 'message' => 'Internal server error'], 500);
    }
})->add($accessMiddleware)->add($jwtMiddleware);

// GET /balance_sheet/consolidated?fiscal_yr=2026&account_type=…&rc_id=… — the multi-entity roll-up
// (Main Office, CISFA, NGC, MPLC/PPMO side by side + TOTAL), "as at" one fiscal year-end. No
// Adjustments or Eliminating-entry column yet. account_type as for GET /balance_sheet.
$app->get('/balance_sheet/consolidated', function ($request, $response, $args) use ($BalanceSheetService, $bsList) {
    try {
        $params = $request->getQueryParams();
        $result = $BalanceSheetService->fetchConsolidatedBalanceSheet(
            isset($params['fiscal_yr']) && $params['fiscal_yr'] !== '' ? (int) $params['fiscal_yr'] : null,
            $bsList($params['account_type'] ?? '')
        );

        return $response->withJson($result, $result['success'] ? 200 : 500);
    } catch (\Exception $e) {
        LogError('GET /balance_sheet/consolidated ' . $e->getMessage());

        return $response->withJson(['success' => false, 'message' => 'Internal server error'], 500);
    }
})->add($accessMiddleware)->add($jwtMiddleware);
