<?php

namespace PHPMaker2024\FIMS;

use PHPMaker2024\FIMS\Service\ProjectLedgerService;

/*
 * Project Subsidiary Ledger — the posted General Ledger lines of each project, by account, rolled up Program › Sub-Program › Region ›
 * Project. Read-only, backs app/pages/project-ledger-page.php (ProjectLedgerPage). See ProjectLedgerService for how a line is tied to
 * a project.
 *
 *   GET /project-ledger/filters          the drop-downs: fiscal_years (with project postings), books, programs, regions
 *   GET /project-ledger/summary          the tree (data) + totals, each project with its accounts (no lines); filters: fiscal_year
 *                                        (default the latest), book_id, program_code, region_id ('central' = Central Office), q,
 *                                        accounts = all | cost
 *   GET /project-ledger/project/{code}   one project: header + accounts with beginning balance, the year's lines (running balance),
 *                                        ending balance; filters fiscal_year, book_id, accounts
 */

$ProjectLedgerService = new ProjectLedgerService();

/** Runs $call and answers its JSON — 200 on success, the result's own httpCode (default 500) otherwise. */
$plRespond = static function ($response, callable $call, string $what) {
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

$app->get('/project-ledger/filters', function ($request, $response, $args) use ($ProjectLedgerService, $plRespond) {
    return $plRespond($response, fn () => $ProjectLedgerService->filters(), '/project-ledger/filters');
})->add($accessMiddleware)->add($jwtMiddleware);

$app->get('/project-ledger/summary', function ($request, $response, $args) use ($ProjectLedgerService, $plRespond) {
    return $plRespond($response, fn () => $ProjectLedgerService->summary($request->getQueryParams()), '/project-ledger/summary');
})->add($accessMiddleware)->add($jwtMiddleware);

$app->get('/project-ledger/project/{code}', function ($request, $response, $args) use ($ProjectLedgerService, $plRespond) {
    return $plRespond(
        $response,
        fn () => $ProjectLedgerService->project(rawurldecode((string) $args['code']), $request->getQueryParams()),
        '/project-ledger/project'
    );
})->add($accessMiddleware)->add($jwtMiddleware);
