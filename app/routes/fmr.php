<?php

namespace PHPMaker2024\FIMS;

use PHPMaker2024\FIMS\Service\FmrService;
use PHPMaker2024\FIMS\Service\GlobalService;

/*
 * Financial Monitoring Report (FMR) — backs app/pages/fmr-page.php. Read-only, and nothing is stored: a report is generated from the COB (the Approved budget
 * requests) every time it is asked for — see FmrService for the seven reports and where each figure comes from.
 *
 *   GET /fmr/options                 what the form offers: fiscal_years (those that have approved data), the seven reports (id, name, description, levels), the units
 *   GET /fmr/summary                 the KPI cards for the Fiscal Year range: requests, revised budget, obligated, disbursed, payable, balance, rates
 *   GET /fmr/report                  report = fundsraised | fundsobligated | obligatedbyuse | disbursedbyuse | fundsvstarget | statusoffunds | corpreceipts,
 *                                    unit (full | thousand | million | billion), title (the report's own title line), depth (0 = the first level only; clamped to the report's
 *                                    own levels; omitted = all the way down), format = json (the report's header, row_count, report_html and print_html — the two looks)
 *                                    | pdf | xlsx (the file: { filename, mime, data: base64 })
 *
 * Filters, all optional and the COB's own (CobService::normalizeFilters()): fiscal_yr_from, fiscal_yr_to (the form's "Fiscal Year From / To"), fiscal_yr,
 * type_of_fund_id, component_id, program_code, project_code, region_id ('central' = the central offices), search.
 *
 * Same visibility as the COB: a user who belongs to an RC sees that RC and its descendants; a superadmin / user without an RC sees every RC; the central review RC
 * (FMD) sees every RC when the request carries central=1 — the server checks the caller's own RC, so the parameter alone grants nothing.
 */

$FmrService = new FmrService();

/** The RC the caller is limited to ('' = every RC) — security, so it comes from the logged-in user, never from a filter. */
$fmrScopeRcId = static function ($request): string {
    $scope = GlobalService::getUserRcScope((int) $request->getAttribute('user_id'));

    return GlobalService::resolveBudgetReqRcFilter($scope, $request->getQueryParams());
};

/** Runs $call and answers its JSON — 200 on success, the result's own httpCode (default 500) otherwise. */
$fmrRespond = static function ($response, callable $call, string $what) {
    try {
        $result = $call();
        $code = $result['success'] ? 200 : ($result['httpCode'] ?? 500);
        unset($result['httpCode']);

        return $response->withJson($result, $code);
    } catch (\Throwable $e) {
        LogError("GET {$what} ".$e->getMessage());

        return $response->withJson(['success' => false, 'message' => 'Internal server error'], 500);
    }
};

$app->get('/fmr/options', function ($request, $response, $args) use ($FmrService, $fmrScopeRcId, $fmrRespond) {
    return $fmrRespond($response, fn () => $FmrService->options($fmrScopeRcId($request)), '/fmr/options');
})->add($accessMiddleware)->add($jwtMiddleware);

$app->get('/fmr/summary', function ($request, $response, $args) use ($FmrService, $fmrScopeRcId, $fmrRespond) {
    return $fmrRespond($response, fn () => $FmrService->summary($request->getQueryParams(), $fmrScopeRcId($request)), '/fmr/summary');
})->add($accessMiddleware)->add($jwtMiddleware);

$app->get('/fmr/report', function ($request, $response, $args) use ($FmrService, $fmrScopeRcId, $fmrRespond) {
    $params = $request->getQueryParams();

    return $fmrRespond($response, fn () => $FmrService->report(
        (string) ($params['report'] ?? ''),
        $params,
        $fmrScopeRcId($request),
        (string) ($params['unit'] ?? 'full'),
        (string) ($params['title'] ?? ''),
        isset($params['depth']) && is_numeric($params['depth']) ? (int) $params['depth'] : 99,
        (string) ($params['format'] ?? 'json')
    ), '/fmr/report');
})->add($accessMiddleware)->add($jwtMiddleware);
