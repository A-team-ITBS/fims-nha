<?php

namespace PHPMaker2024\FIMS;

use PHPMaker2024\FIMS\Service\FundUtilizationService;
use PHPMaker2024\FIMS\Service\StatusOfFundService;

/*
 * Fund Utilization Monitoring — read-only, backs app/pages/fund-utilization-monitoring-page.php (menu Monitoring → Fund Utilization Monitoring).
 * The register of the SAROs, Trust Funds and NDRRMC records with how much of each has been used, and the Status of Funds statement of any one of them — see
 * FundUtilizationService for what each figure and filter means.
 *
 *   GET /fund_utilization/list                  every fund of the three kinds, with its figures: rows + per-kind counts and summary.
 *                                               fiscal_year, region_id (an RC id, or 'central'), program_code, project_code, search — all optional;
 *                                               with_options=1 also returns `options` (fiscal_years, regions, programs, projects — each project says its program_code), of every
 *                                               fund, for the page's filters: the page asks for it once, when it opens
 *   GET /fund_utilization/statement/{id}?rc_id= the Status of Funds statement of one fund (SARO / Trust Fund / NDRRMC) — the shape of GET /status_of_fund/statement/{id}, plus `fund`;
 *                                               rc_id keeps one RC's RFAs / LAAs. 404 for an id that is none of the three
 *
 * The statement is printed as a PDF with the Status of Funds print: POST /print/sof (the payload says `fund_label` for a Trust Fund / NDRRMC record).
 */

$FundUtilizationService = new FundUtilizationService();
$FundUtilizationStatement = new StatusOfFundService();

$app->get('/fund_utilization/list', function ($request, $response, $args) use ($FundUtilizationService) {
    $result = $FundUtilizationService->fetchList($request->getQueryParams());

    return $response->withJson($result, $result['success'] ? 200 : ($result['status'] ?? 500));
})->add($accessMiddleware)->add($jwtMiddleware);

$app->get('/fund_utilization/statement/{id:[0-9]+}', function ($request, $response, $args) use ($FundUtilizationStatement) {
    $result = $FundUtilizationStatement->fetchFundStatement((int) $args['id'], trim((string) ($request->getQueryParams()['rc_id'] ?? '')));

    return $response->withJson($result, $result['success'] ? 200 : ($result['status'] ?? 500));
})->add($accessMiddleware)->add($jwtMiddleware);
