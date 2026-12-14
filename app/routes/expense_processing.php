<?php

namespace PHPMaker2024\FIMS;

use PHPMaker2024\FIMS\Service\ExpenseProcessingService;

/*
 * Expense Processing — one list of the expense DVs and JEVs (debits on 5-… accounts) with their status. Read-only, backs
 * app/pages/expense-processing-page.php (ExpenseProcessingPage). See ExpenseProcessingService for what is listed and how.
 *
 *   GET /expense-processing/filters   the drop-downs: fiscal_years, books, groups (5-01 … 5-05), stages
 *   GET /expense-processing/list      the rows (data) + totals per stage; filters: fiscal_year, stage, group, book_id, date_from,
 *                                     date_to, q — and kind (DV | JEV), which the page no longer offers (its Type filter was removed
 *                                     2026-12-14; the page's Stage filter is labelled "Status")
 */

$ExpenseProcessingService = new ExpenseProcessingService();

/** Runs $call and answers its JSON — 200 on success, the result's own httpCode (default 500) otherwise. */
$epRespond = static function ($response, callable $call, string $what) {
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

$app->get('/expense-processing/filters', function ($request, $response, $args) use ($ExpenseProcessingService, $epRespond) {
    return $epRespond($response, fn () => $ExpenseProcessingService->filters(), '/expense-processing/filters');
})->add($accessMiddleware)->add($jwtMiddleware);

$app->get('/expense-processing/list', function ($request, $response, $args) use ($ExpenseProcessingService, $epRespond) {
    return $epRespond($response, fn () => $ExpenseProcessingService->list($request->getQueryParams()), '/expense-processing/list');
})->add($accessMiddleware)->add($jwtMiddleware);
