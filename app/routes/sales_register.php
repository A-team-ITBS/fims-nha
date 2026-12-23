<?php

namespace PHPMaker2024\FIMS;

use PHPMaker2024\FIMS\Service\SalesRegisterService;

$SalesRegisterService = new SalesRegisterService();

// Merchandise Inventory page, tab "Sales Register" (app/pages/merchandise-inventory-page.php): the monthly Sales Register EXCEL is uploaded and its lines are PARKED
// (fims.merchandise_inventory, type SALES_REGISTER) until the JEV is created. LIBIS is not called any more.

// kind = SR (Sales Register) | CX (Cancellation of Sales) | TSP (Change in TSP / Lot Area) | ADJ (other adjustment)
// Upload the workbook (multipart field sr_file + kind) → { parked, duplicates[], skipped[], period, label }
$app->post('/sales-register/upload', function ($request, $response, $args) use ($SalesRegisterService) {
    $files  = $request->getUploadedFiles();
    $result = $SalesRegisterService->upload($files['sr_file'] ?? null, (int) $request->getAttribute('user_id'), (string) (($request->getParsedBody() ?: [])['kind'] ?? 'SR'), (array) (json_decode((string) (($request->getParsedBody() ?: [])['rc_map'] ?? ''), true) ?: []), (array) (json_decode((string) (($request->getParsedBody() ?: [])['edits'] ?? ''), true) ?: []));

    return $response->withJson($result, $result['success'] ? 200 : 400);
})->add($jwtMiddleware);

// The parked / recorded lines: ?month=YYYY-MM &status=parked|recorded|all &search= &page= &limit=
$app->get('/sales-register/lines', function ($request, $response, $args) use ($SalesRegisterService) {
    $p      = $request->getQueryParams();
    $result = $SalesRegisterService->lines((string) ($p['month'] ?? ''), (string) ($p['status'] ?? 'parked'), (string) ($p['search'] ?? ''), isset($p['page']) ? (int) $p['page'] : 1, isset($p['limit']) ? (int) $p['limit'] : 40, (string) ($p['kind'] ?? 'SR'));

    return $response->withJson($result, $result['success'] ? 200 : 400);
})->add($jwtMiddleware);

// The JEVs created from the uploaded lines (the Recorded status of the list): ?kind=ALL|SR|CX|TSP|ADJ &month= &search=
$app->get('/sales-register/entries', function ($request, $response, $args) use ($SalesRegisterService) {
    $p      = $request->getQueryParams();
    $result = $SalesRegisterService->accountingEntries((string) ($p['kind'] ?? 'ALL'), (string) ($p['month'] ?? ''), (string) ($p['search'] ?? ''));

    return $response->withJson($result, $result['success'] ? 200 : 400);
})->add($jwtMiddleware);

// Remove parked lines: { ids: [] }
$app->post('/sales-register/remove', function ($request, $response, $args) use ($SalesRegisterService) {
    $body   = $request->getParsedBody() ?: [];
    $result = $SalesRegisterService->remove(is_array($body['ids'] ?? null) ? $body['ids'] : []);

    return $response->withJson($result, $result['success'] ? 200 : 400);
})->add($jwtMiddleware);

// Create JEV: (1) the pro-forma window, (2) the submit. body { ids: [] } / { ids, book_id, particulars, entries }
$app->post('/sales-register/proforma', function ($request, $response, $args) use ($SalesRegisterService) {
    $body   = $request->getParsedBody() ?: [];
    $result = $SalesRegisterService->proforma(is_array($body['ids'] ?? null) ? $body['ids'] : [], (string) ($body['kind'] ?? 'SR'));

    return $response->withJson($result, $result['success'] ? 200 : 400);
})->add($jwtMiddleware);

$app->post('/sales-register/record', function ($request, $response, $args) use ($SalesRegisterService) {
    $body   = $request->getParsedBody() ?: [];
    $result = $SalesRegisterService->record($body, (int) $request->getAttribute('user_id'));

    return $response->withJson($result, $result['success'] ? 200 : 400);
})->add($jwtMiddleware);

// The responsibility center the user selects for parked lines whose RC is not in the Responsibility Codes: { ids: [], rc_id, kind }
$app->post('/sales-register/rc', function ($request, $response, $args) use ($SalesRegisterService) {
    $body   = $request->getParsedBody() ?: [];
    $result = $SalesRegisterService->setRc(is_array($body['ids'] ?? null) ? $body['ids'] : [], (string) ($body['rc_id'] ?? ''), (string) ($body['kind'] ?? 'SR'));

    return $response->withJson($result, $result['success'] ? 200 : 400);
})->add($jwtMiddleware);

// Reads the chosen Excel file WITHOUT saving it (the preview of the Upload window): multipart sr_file + kind → { lines[], skipped[] } or the format error
$app->post('/sales-register/preview', function ($request, $response, $args) use ($SalesRegisterService) {
    $files  = $request->getUploadedFiles();
    $result = $SalesRegisterService->preview($files['sr_file'] ?? null, (string) (($request->getParsedBody() ?: [])['kind'] ?? 'SR'));

    return $response->withJson($result, $result['success'] ? 200 : 400);
})->add($jwtMiddleware);
