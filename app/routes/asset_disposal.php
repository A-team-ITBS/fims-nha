<?php

namespace PHPMaker2024\FIMS;

use PHPMaker2024\FIMS\Service\AssetDisposalService;

// Asset Disposal — PIS entries: the items the Property Inventory System dropped (status 5 Disposed · 6 Destroyed · 7 Donation · 8 Transfer).
// GET /asset-disposal/pis-entries   → { success, data: { rows[], by_status[], categories[], total } }
$app->get('/asset-disposal/pis-entries', function ($request, $response, $args) {
    $result = (new AssetDisposalService())->entries();

    return $response->withJson($result, $result['success'] ? 200 : 400);
})->add($jwtMiddleware);

// Transfer: a PIS item becomes a disposal entry (Manual JEV).  POST /asset-disposal/transfer { inv_id, entry_date?, reference_no?, remarks?, total_carrying_amount?, total_selling_price?, gain_on_sale? }
$app->post('/asset-disposal/transfer', function ($request, $response, $args) {
    $result = (new AssetDisposalService())->transfer($request->getParsedBody() ?: [], (int) $request->getAttribute('user_id'));

    return $response->withJson($result, $result['success'] ? 201 : ($result['httpCode'] ?? 400));
})->add($jwtMiddleware);

// Manual JEV: the entries with no JEV yet.  GET /asset-disposal/manual-jev
$app->get('/asset-disposal/manual-jev', function ($request, $response, $args) {
    $result = (new AssetDisposalService())->manualJev();

    return $response->withJson($result, $result['success'] ? 200 : 400);
})->add($jwtMiddleware);

// An entry with no JEV goes back to the PIS Entries.  POST /asset-disposal/entry-remove { entry_id }
$app->post('/asset-disposal/entry-remove', function ($request, $response, $args) {
    $body   = $request->getParsedBody() ?: [];
    $result = (new AssetDisposalService())->remove((int) ($body['entry_id'] ?? 0));

    return $response->withJson($result, $result['success'] ? 200 : ($result['httpCode'] ?? 400));
})->add($jwtMiddleware);

// Historical Records: the JEVs of the entries.  GET /asset-disposal/historical
$app->get('/asset-disposal/historical', function ($request, $response, $args) {
    $result = (new AssetDisposalService())->historical();

    return $response->withJson($result, $result['success'] ? 200 : 400);
})->add($jwtMiddleware);

// The pro-forma JEV of the ticked entries.  GET /asset-disposal/proforma?ids=1,2
$app->get('/asset-disposal/proforma', function ($request, $response, $args) {
    $params = $request->getQueryParams();
    $result = (new AssetDisposalService())->proforma(array_filter(explode(',', (string) ($params['ids'] ?? ''))));

    return $response->withJson($result, $result['success'] ? 200 : 400);
})->add($jwtMiddleware);

// Create the JEV (and send it for approval).  POST /asset-disposal/jev-submit { ids[], book_id, particulars?, entries[{account_code, debit, credit}] }
$app->post('/asset-disposal/jev-submit', function ($request, $response, $args) {
    $result = (new AssetDisposalService())->submit($request->getParsedBody() ?: [], (int) $request->getAttribute('user_id'));

    return $response->withJson($result, $result['success'] ? 201 : ($result['httpCode'] ?? 400));
})->add($jwtMiddleware);

// Edit an entry with no JEV (the details of the PIS item — the book value included — and the worksheet).  POST /asset-disposal/entry-update { entry_id, jev_prompt_type, description?, end_user?, date_acquired?, property_no?, acquisition_cost?, monthly_depreciation?, prior_year_depreciation?, book_value?, total_carrying_amount?, total_selling_price?, gain_on_sale? }
$app->post('/asset-disposal/entry-update', function ($request, $response, $args) {
    $result = (new AssetDisposalService())->update($request->getParsedBody() ?: []);

    return $response->withJson($result, $result['success'] ? 200 : ($result['httpCode'] ?? 400));
})->add($jwtMiddleware);

// Disposed Assets: the dropped items whose disposal JEV is posted, with the breakdown by category.  GET /asset-disposal/disposed
$app->get('/asset-disposal/disposed', function ($request, $response, $args) {
    $result = (new AssetDisposalService())->disposed();

    return $response->withJson($result, $result['success'] ? 200 : 400);
})->add($jwtMiddleware);
