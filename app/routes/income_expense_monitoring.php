<?php

namespace PHPMaker2024\FIMS;

use PHPMaker2024\FIMS\Service\IncomeExpenseMonitoringService;

/*
 * Income and Expense Monitoring — GL-based revenue, expenses and surplus / (deficit) per office (the 17 regional offices and the
 * head-office staff departments) and per book, plus the consolidated total. Read-only, backs app/pages/income-expense-monitoring-page.php
 * (IncomeExpenseMonitoringPage). See IncomeExpenseMonitoringService for what each figure means.
 *
 *   GET /income-expense-monitoring/filters   the drop-downs: fiscal_years, books
 *   GET /income-expense-monitoring/summary   offices (tree), books, totals, unassigned, pending (not posted yet), closing;
 *                                            filters: fiscal_year, month_from, month_to (1–12), book_id
 *   GET /income-expense-monitoring/detail    one office / book: accounts + JEVs; same filters + scope = all · rc:<rc_id> · own:<rc_id>
 *                                            · __none · book:<book_id> · book:__none
 */

$IncomeExpenseMonitoringService = new IncomeExpenseMonitoringService();

/** Runs $call and answers its JSON — 200 on success, the result's own httpCode (default 500) otherwise. */
$iemRespond = static function ($response, callable $call, string $what) {
    try {
        $result = $call();
        $code = $result['success'] ? 200 : ($result['httpCode'] ?? 500);
        unset($result['httpCode']);

        return $response->withJson($result, $code);
    } catch (\Throwable $e) {
        LogError("GET {$what} " . $e->getMessage());

        return $response->withJson(['success' => false, 'message' => 'Internal server error'], 500);
    }
};

$app->get('/income-expense-monitoring/filters', function ($request, $response, $args) use ($IncomeExpenseMonitoringService, $iemRespond) {
    return $iemRespond($response, fn () => $IncomeExpenseMonitoringService->filters(), '/income-expense-monitoring/filters');
})->add($accessMiddleware)->add($jwtMiddleware);

$app->get('/income-expense-monitoring/summary', function ($request, $response, $args) use ($IncomeExpenseMonitoringService, $iemRespond) {
    return $iemRespond($response, fn () => $IncomeExpenseMonitoringService->summary($request->getQueryParams()), '/income-expense-monitoring/summary');
})->add($accessMiddleware)->add($jwtMiddleware);

$app->get('/income-expense-monitoring/detail', function ($request, $response, $args) use ($IncomeExpenseMonitoringService, $iemRespond) {
    $params = $request->getQueryParams();

    return $iemRespond(
        $response,
        fn () => $IncomeExpenseMonitoringService->detail($params, (string) ($params['scope'] ?? 'all')),
        '/income-expense-monitoring/detail'
    );
})->add($accessMiddleware)->add($jwtMiddleware);
