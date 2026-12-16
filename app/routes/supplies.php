<?php

namespace PHPMaker2024\FIMS;

use PHPMaker2024\FIMS\Service\SuppliesService;

$SuppliesService = new SuppliesService();

// Supplies & Materials (app/pages/supplies-and-materials-page.php): the master list of supply items (supplies_template) and what is on hand (supplies_inventory).

// The categories an item can be saved under (the GL / SL accounts of 1-04-04): [{ value, title, label }]
$app->get('/supplies/categories', function ($request, $response, $args) use ($SuppliesService) {
    return $response->withJson($SuppliesService->categories());
})->add($jwtMiddleware);

// The responsibility centers the supplies can be issued to: [{ value (rc_id), code, label (name) }]
$app->get('/supplies/responsibility-centers', function ($request, $response, $args) use ($SuppliesService) {
    return $response->withJson($SuppliesService->responsibilityCenters());
})->add($jwtMiddleware);

// The items and the amount on hand per category: { <account code>: { items, total_amount } }
$app->get('/supplies/summary', function ($request, $response, $args) use ($SuppliesService) {
    return $response->withJson($SuppliesService->summary());
})->add($jwtMiddleware);

// The items (?category= an account code, '' = all; ?search=; ?page=; ?limit=; ?month= YYYY-MM; ?with_amount=1 = only the items with an amount; sorted by the item description)
$app->get('/supplies/list', function ($request, $response, $args) use ($SuppliesService) {
    $p = $request->getQueryParams();

    return $response->withJson($SuppliesService->fetchAlls(
        (string) ($p['category'] ?? ''),
        (string) ($p['search'] ?? ''),
        isset($p['page']) ? (int) $p['page'] : 1,
        isset($p['limit']) ? (int) $p['limit'] : 15,
        (string) ($p['month'] ?? ''),             // YYYY-MM: the total amount of that month's entries
        filter_var($p['with_amount'] ?? false, FILTER_VALIDATE_BOOLEAN),   // only the items that have an amount (the page's list)
        (string) ($p['status'] ?? ''),            // 'posted' = taken to the books by a JEV (the category tabs), 'pending' = issuances not yet in a JEV
        (string) ($p['date_from'] ?? ''),         // YYYY-MM-DD … As of Date: the entries created in that range (the category tabs)
        (string) ($p['date_to'] ?? '')
    ));
})->add($jwtMiddleware);

// Add Supplies: { item_code, amount } for an item of the template, or { new_item: { item_code, item_description, category }, amount } to create the item first — the amount is added to the item's total
$app->post('/supplies/stock', function ($request, $response, $args) use ($SuppliesService) {
    $result = $SuppliesService->stockIn($request->getParsedBody() ?: [], (int) $request->getAttribute('user_id'));

    return $response->withJson($result, $result['success'] ? 201 : 400);
})->add($jwtMiddleware);

// Add a supply item to the template only: { item_code, item_description, category } — the code and the name cannot repeat
$app->post('/supplies/add', function ($request, $response, $args) use ($SuppliesService) {
    $result = $SuppliesService->create($request->getParsedBody() ?: [], (int) $request->getAttribute('user_id'));

    return $response->withJson($result, $result['success'] ? 201 : 400);
})->add($jwtMiddleware);

// Accounting Entries: ONE JEV per month for ALL the categories (like the Depreciation Entries of Property Records, monthly).
// The submitted monthly JEVs, latest month first
$app->get('/supplies/accounting-entries', function ($request, $response, $args) use ($SuppliesService) {
    return $response->withJson($SuppliesService->accountingEntries());
})->add($jwtMiddleware);

// The month's pro-forma (?month=YYYY-MM): Dr the supplies expense / Cr the supplies inventory account of each category with an amount that month
$app->get('/supplies/accounting-proforma', function ($request, $response, $args) use ($SuppliesService) {
    $result = $SuppliesService->accountingProforma((string) ($request->getQueryParams()['month'] ?? ''));

    return $response->withJson($result, $result['success'] ? 200 : 400);
})->add($jwtMiddleware);

// Create + submit the month's JEV: { month, book_id, particulars?, entries?[{account_code, debit, credit}] } — once per month (409 when it already exists)
$app->post('/supplies/accounting-submit', function ($request, $response, $args) use ($SuppliesService) {
    $result = $SuppliesService->accountingSubmit($request->getParsedBody() ?: [], (int) $request->getAttribute('user_id'));

    return $response->withJson($result, $result['httpCode'] ?? ($result['success'] ? 200 : 400));
})->add($jwtMiddleware);
