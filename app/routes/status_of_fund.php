<?php

namespace PHPMaker2024\FIMS;

use PHPMaker2024\FIMS\Service\StatusOfFundService;

/*
 * Status of Funds — monitoring. Read-only, backs app/pages/status-of-fund-page.php (sidebar Registry → Status of Funds).
 * A fund source is NG Subsidy (SARO + NCA records, and NG SUPPORT budget lines), Trust Funds (Trust Fund + OR records, and TRUST FUND budget lines) or
 * Corporate Receipts (CORPORATE RECEIPT budget lines) — see StatusOfFundService for what each figure means.
 *
 *   GET /status_of_fund/overview?fiscal_year=      one summary row per fund source + totals + the fiscal years on offer
 *   GET /status_of_fund/source/{key}?fiscal_year=  one fund source in full (key: NG | TRUST | CORP): its figures, the per-program
 *                                                  split (NG / CORP) and the per-trust-fund split (TRUST). 404 for another key
 *
 *   GET /status_of_fund/saros?fiscal_year=         the SAROs a statement can be printed for
 *   GET /status_of_fund/statement/{id}?rc_id=      the statement of one SARO — the SARO, its NCAs and the RFAs / LAAs obligated under it; rc_id keeps one RC's
 *
 * fiscal_year omitted = every year combined. The statement is printed as a PDF: POST /print/sof (PrintService, StatusOfFundPrintService), or taken as an Excel file: POST /print/sof/excel (app/routes/print.php → StatusOfFundPrintService::xlsx()). The same statement also prints as the List of Due and Demandable Accounts Payable: POST /print/due, POST /print/due/excel (DueAccountsPayablePrintService).
 */

$StatusOfFundService = new StatusOfFundService();

$sofYear = static function ($request): ?int {
    $v = $request->getQueryParams()['fiscal_year'] ?? '';

    return $v !== '' && is_numeric($v) ? (int) $v : null;
};

$app->get('/status_of_fund/overview', function ($request, $response, $args) use ($StatusOfFundService, $sofYear) {
    $result = $StatusOfFundService->fetchOverview($sofYear($request));

    return $response->withJson($result, $result['success'] ? 200 : 500);
})->add($accessMiddleware)->add($jwtMiddleware);

$app->get('/status_of_fund/source/{key}', function ($request, $response, $args) use ($StatusOfFundService, $sofYear) {
    $result = $StatusOfFundService->fetchSource((string) $args['key'], $sofYear($request));

    return $response->withJson($result, $result['success'] ? 200 : ($result['status'] ?? 500));
})->add($accessMiddleware)->add($jwtMiddleware);

$app->get('/status_of_fund/saros', function ($request, $response, $args) use ($StatusOfFundService, $sofYear) {
    $result = $StatusOfFundService->fetchSaros($sofYear($request));

    return $response->withJson($result, $result['success'] ? 200 : ($result['status'] ?? 500));
})->add($accessMiddleware)->add($jwtMiddleware);

$app->get('/status_of_fund/statement/{id:[0-9]+}', function ($request, $response, $args) use ($StatusOfFundService) {
    $result = $StatusOfFundService->fetchStatement((int) $args['id'], trim((string) ($request->getQueryParams()['rc_id'] ?? '')));

    return $response->withJson($result, $result['success'] ? 200 : ($result['status'] ?? 500));
})->add($accessMiddleware)->add($jwtMiddleware);
