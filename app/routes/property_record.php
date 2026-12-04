<?php

namespace PHPMaker2024\FIMS;

use PHPMaker2024\FIMS\Service\PropertyRecordService;

$PropertyRecordService = new PropertyRecordService();

// Property Records. The user searches a PO number in the Property Inventory System (PIS), picks items and saves them to
// fims.property_records (one row per PO, the picked items as JSONB).

// Search: the PO's items (status 1-4) from PIS + which are already saved + the PO's ONE responsibility center
// GET /property-record/search?po_number=…   → { success, data: { items[], rc{}, summary{}, saved_count, hidden_by_status, … } }
$app->get('/property-record/search', function ($request, $response, $args) use ($PropertyRecordService) {
    $params = $request->getQueryParams();
    $result = $PropertyRecordService->search((string) ($params['po_number'] ?? ''));

    return $response->withJson($result, $result['success'] ? 200 : 400);
})->add($jwtMiddleware);

// Save the SELECTED items: { po_number, inv_ids: [51422, …] }  (PIS is asked again; only the saved PIS fields are kept)
$app->post('/property-record/save', function ($request, $response, $args) use ($PropertyRecordService) {
    $body   = $request->getParsedBody() ?: [];
    $result = $PropertyRecordService->save(
        (string) ($body['po_number'] ?? ''),
        is_array($body['inv_ids'] ?? null) ? $body['inv_ids'] : [],
        (int) $request->getAttribute('user_id')
    );

    return $response->withJson($result, $result['success'] ? 201 : 400);
})->add($jwtMiddleware);

// The items entered in the IAR module for the property accounts (description, serial / property no., amount, delivery date, PO's RC)
// GET /property-record/iar-items   → { success, data: { items[] } }
$app->get('/property-record/iar-items', function ($request, $response, $args) use ($PropertyRecordService) {
    $result = $PropertyRecordService->iarItems();

    return $response->withJson($result, $result['success'] ? 200 : 400);
})->add($jwtMiddleware);

// Submit the depreciation pro-forma as a Journal Entry Voucher (sent for approval). body: { jev_date, book_id, particulars, lines[] }
$app->post('/property-record/proforma-submit', function ($request, $response, $args) use ($PropertyRecordService) {
    $result = $PropertyRecordService->submitProforma($request->getParsedBody() ?: [], (int) $request->getAttribute('user_id'));

    return $response->withJson($result, $result['httpCode'] ?? ($result['success'] ? 200 : 400));
})->add($jwtMiddleware);

// The JEV a depreciation pro-forma was already submitted as (null when it was not): ?book_id=1&p[]=<particulars>&p[]=<standard particulars>
$app->get('/property-record/proforma-jev', function ($request, $response, $args) use ($PropertyRecordService) {
    $params = $request->getQueryParams();

    return $response->withJson(['success' => true, 'data' => $PropertyRecordService->proformaJev((int) ($params['book_id'] ?? 0), (array) ($params['p'] ?? []))]);
})->add($jwtMiddleware);

// Titles of chart-of-accounts codes (the depreciation pro-forma JEV)
// GET /property-record/account-titles?codes=5-05-01-050-02,1-06-05-021   → { success, data: { code: title } }
$app->get('/property-record/account-titles', function ($request, $response, $args) use ($PropertyRecordService) {
    $params = $request->getQueryParams();
    $result = $PropertyRecordService->accountTitles(explode(',', (string) ($params['codes'] ?? '')));

    return $response->withJson($result, $result['success'] ? 200 : 400);
})->add($jwtMiddleware);

// Everything that is saved (items of every PO, with the PO's responsibility center) + the numbers for the cards
// GET /property-record/list   → { success, data: { items[], po_count, summary{} } }
$app->get('/property-record/list', function ($request, $response, $args) use ($PropertyRecordService) {
    $result = $PropertyRecordService->listSaved();

    return $response->withJson($result, $result['success'] ? 200 : 400);
})->add($jwtMiddleware);

// ── Donated assets (Add Donated Asset): the PIS donations (status SERV 4, PAR only) with their own token (PIS_DONATION_TOKEN)
// GET /property-record/donations?search=&page=&limit=   → { success, data: [items…], pagination }   (items not saved yet, with the matched responsibility center)
$app->get('/property-record/donations', function ($request, $response, $args) use ($PropertyRecordService) {
    $params = $request->getQueryParams();
    $result = $PropertyRecordService->donationItems((string) ($params['search'] ?? ''), (int) ($params['page'] ?? 1), (int) ($params['limit'] ?? 15));

    return $response->withJson($result, $result['success'] ? 200 : 400);
})->add($jwtMiddleware);

// The books of the donation's pro-forma and the credit account (4-04-02-020 Donations in Kind)
$app->get('/property-record/donation-options', function ($request, $response, $args) use ($PropertyRecordService) {
    return $response->withJson($PropertyRecordService->donationOptions());
})->add($jwtMiddleware);

// Save the selected donations and create + submit their JEV: { items[{inv_id, description, rc_id, department}], book_id, particulars?, entries[{account_code, debit, credit}], multiple_node_id (the Deed of Donation) }
$app->post('/property-record/donation-add', function ($request, $response, $args) use ($PropertyRecordService) {
    $result = $PropertyRecordService->donationAdd($request->getParsedBody() ?: [], (int) $request->getAttribute('user_id'));

    return $response->withJson($result, $result['success'] ? 201 : ($result['httpCode'] ?? 400));
})->add($jwtMiddleware);

// The donated assets (property) list, newest first: ?search=&page=&limit= → { success, data: [donations…], pagination }
$app->get('/property-record/donated', function ($request, $response, $args) use ($PropertyRecordService) {
    $params = $request->getQueryParams();
    $result = $PropertyRecordService->donatedList((string) ($params['search'] ?? ''), (int) ($params['page'] ?? 1), (int) ($params['limit'] ?? 15));

    return $response->withJson($result, $result['success'] ? 200 : 400);
})->add($jwtMiddleware);

// One donation with its items and Deed documents (?id=)
$app->get('/property-record/donated/read', function ($request, $response, $args) use ($PropertyRecordService) {
    $params = $request->getQueryParams();
    $result = $PropertyRecordService->donatedRead((int) ($params['id'] ?? 0));

    return $response->withJson($result, $result['success'] ? 200 : 404);
})->add($jwtMiddleware);

// ── Depreciation Entries tab (like Fixed Assets): ONE depreciation JEV per category and quarter, from ALL the items (IAR + PIS + the donated assets)
// The submitted depreciation JEVs (one per quarter: ALL the categories are in one JEV)
$app->get('/property-record/depreciation-entries', function ($request, $response, $args) use ($PropertyRecordService) {
    $result = $PropertyRecordService->depreciationEntries();

    return $response->withJson($result, $result['success'] ? 200 : 400);
})->add($jwtMiddleware);

// The "Create JEV" pro-forma of a quarter (?year=, ?quarter=): all the categories in one JEV
$app->get('/property-record/depreciation-proforma', function ($request, $response, $args) use ($PropertyRecordService) {
    $params = $request->getQueryParams();
    $result = $PropertyRecordService->depreciationProforma((int) ($params['year'] ?? 0), (int) ($params['quarter'] ?? 0));

    return $response->withJson($result, $result['success'] ? 200 : 400);
})->add($jwtMiddleware);

// Create + submit the JEV: { year, quarter, book_id, particulars? }
$app->post('/property-record/depreciation-submit', function ($request, $response, $args) use ($PropertyRecordService) {
    $result = $PropertyRecordService->depreciationSubmit($request->getParsedBody() ?: [], (int) $request->getAttribute('user_id'));

    return $response->withJson($result, $result['httpCode'] ?? ($result['success'] ? 200 : 400));
})->add($jwtMiddleware);

// Edit the Location / Property Number / Item Description of the items of the register
$app->post('/property-record/item-edit', function ($request, $response, $args) use ($PropertyRecordService) {
    $result = $PropertyRecordService->itemEdit($request->getParsedBody() ?: [], (int) $request->getAttribute('user_id'));

    return $response->withJson($result, $result['success'] ? 200 : 400);
})->add($jwtMiddleware);

// The items of ALL the categories for the Quarterly Depreciation Schedule (?year=, ?quarter=)
$app->get('/property-record/depreciation-schedule', function ($request, $response, $args) use ($PropertyRecordService) {
    $params = $request->getQueryParams();
    $result = $PropertyRecordService->depreciationSchedule((int) ($params['year'] ?? 0), (int) ($params['quarter'] ?? 0));

    return $response->withJson($result, $result['success'] ? 200 : 400);
})->add($jwtMiddleware);
