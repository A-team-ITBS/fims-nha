<?php

namespace PHPMaker2024\FIMS;

use PHPMaker2024\FIMS\Service\LibisSalesService;

$LibisSalesService = new LibisSalesService();

// Merchandise Inventory page, tab "Sales Register" (app/pages/merchandise-inventory-page.php): the sales of LIBIS (GET {LIBIS_API_BASE}/fims/lot-sales, Bearer LIBIS_API_KEY in .env),
// one project at a time — the project is the Merchandise Inventory project's Project Reference (the LIBIS project code).

// The picker: the Merchandise Inventory projects that have a Project Reference → { data: [{ project_code, project_name, records }] }
$app->get('/libis-sales/projects', function ($request, $response, $args) use ($LibisSalesService) {
    return $response->withJson($LibisSalesService->projects());
})->add($jwtMiddleware);

// The Sales Register of ONE project: ?project_code= (required), ?search= (awardee / lot / sales report no.), ?page=, ?limit= (default 20)
// → { data: [{ common_code, awardee_name, no_of_accounts, area_sqm, price_per_sqm, total_selling_price, sales_report_no, sales_register_date, remarks, … }], pagination, totals }
$app->get('/libis-sales/register', function ($request, $response, $args) use ($LibisSalesService) {
    $params = $request->getQueryParams();
    $result = $LibisSalesService->salesRegister(
        (string) ($params['project_code'] ?? ''),
        (string) ($params['search'] ?? ''),
        isset($params['page']) ? (int) $params['page'] : 1,
        isset($params['limit']) ? (int) $params['limit'] : 20
    );

    return $response->withJson($result, $result['success'] ? 200 : 400);   // not 502: that is the status of a broken gateway — a LIBIS problem is reported with its own message
})->add($jwtMiddleware);

// The Sales Adjustments of ONE project (cancellations, price changes, area increases / decreases reported by LIBIS): ?project_code= (required), ?type=, ?search=, ?page=, ?limit=
$app->get('/libis-sales/adjustments', function ($request, $response, $args) use ($LibisSalesService) {
    $params = $request->getQueryParams();
    $result = $LibisSalesService->salesAdjustments(
        (string) ($params['project_code'] ?? ''),
        (string) ($params['type'] ?? ''),
        (string) ($params['search'] ?? ''),
        isset($params['page']) ? (int) $params['page'] : 1,
        isset($params['limit']) ? (int) $params['limit'] : 20
    );

    return $response->withJson($result, $result['success'] ? 200 : 400);
})->add($jwtMiddleware);
// Sales Adjustment → "Record selected cancellations": (1) the pro-forma JEV window, (2) the submit. body { items: [{ common_code, project_code }] } (all of ONE project)
$app->post('/libis-sales/cancel-proforma', function ($request, $response, $args) use ($LibisSalesService) {
    $body   = $request->getParsedBody() ?: [];
    $result = $LibisSalesService->cancellationProforma(is_array($body['items'] ?? null) ? $body['items'] : []);

    return $response->withJson($result, $result['success'] ? 200 : 400);
})->add($jwtMiddleware);

$app->post('/libis-sales/cancel-record', function ($request, $response, $args) use ($LibisSalesService) {
    $body   = $request->getParsedBody() ?: [];
    $result = $LibisSalesService->recordCancellation($body, (int) $request->getAttribute('user_id'));

    return $response->withJson($result, $result['success'] ? 200 : 400);
})->add($jwtMiddleware);
// "Record selected awards to Sales Register" (1): the pro-forma JEV window. body { items: [{ common_code, project_code? }] }
// → { data: { lots, accounts, area_sqm, total_selling_price, particulars, credit, credit_options[], books[], skipped } }
$app->post('/libis-sales/proforma', function ($request, $response, $args) use ($LibisSalesService) {
    $body   = $request->getParsedBody() ?: [];
    $result = $LibisSalesService->proforma(is_array($body['items'] ?? null) ? $body['items'] : []);

    return $response->withJson($result, $result['success'] ? 200 : 400);
})->add($jwtMiddleware);

// (2): submit the pro-forma JEV and record the awards. body { items[], book_id, particulars?, credit_account, debits: [{ account_code, amount }] }
// — the lots are read again from LIBIS; only common_code, no. of accounts, price per sqm, total selling price, SR number and SR date are saved (fims.merchandise_inventory), with the JEV.
$app->post('/libis-sales/record', function ($request, $response, $args) use ($LibisSalesService) {
    $result = $LibisSalesService->record($request->getParsedBody() ?: [], (int) $request->getAttribute('user_id'));

    return $response->withJson($result, $result['httpCode'] ?? ($result['success'] ? 200 : 400));
})->add($jwtMiddleware);
