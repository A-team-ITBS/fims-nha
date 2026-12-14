<?php
// __BASE__/app/routes/actual_fund_receipt.php
// Backs app/pages/actual-fund-receipt-page.php — see app/services/ActualFundReceiptService.php.
//
// Reading is open to every signed-in user; recording (save / delete) is Treasury's and the superadmin's only — the service answers 403 for anybody else.
// Static routes first (FastRoute shadows a static route registered after a dynamic one at the same depth — same note as app/routes/collections.php).
namespace PHPMaker2024\FIMS;

// the receipts, with the fund each is for — also says whether this user may record (`can_record`)
$app->get('/actual-fund-receipts/list', function ($request, $response) {
    $service = new Service\ActualFundReceiptService();
    return $response->withHeader('Content-Type', 'application/json')->write($service->getList($request->getQueryParams(), (int) $request->getAttribute('user_id')));
})->add($accessMiddleware)->add($jwtMiddleware);

// the NCAs / funding agreements a receipt can be recorded for (?kind=NCA|AGREEMENT)
$app->get('/actual-fund-receipts/sources', function ($request, $response) {
    $service = new Service\ActualFundReceiptService();
    return $response->withHeader('Content-Type', 'application/json')->write($service->getSources($request->getQueryParams()));
})->add($accessMiddleware)->add($jwtMiddleware);

// one fund as FMD registered it + what has been received against it
$app->get('/actual-fund-receipts/fund/{id}', function ($request, $response, $args) {
    $service = new Service\ActualFundReceiptService();
    return $response->withHeader('Content-Type', 'application/json')->write($service->getFund((int) $args['id']));
})->add($accessMiddleware)->add($jwtMiddleware);

// record a receipt (no receipt_id) or correct one
$app->post('/actual-fund-receipts/save', function ($request, $response) {
    $service = new Service\ActualFundReceiptService();
    $data = $request->getParsedBody() ?: [];
    return $response->withHeader('Content-Type', 'application/json')->write($service->save($data, (int) $request->getAttribute('user_id')));
})->add($accessMiddleware)->add($jwtMiddleware);

$app->delete('/actual-fund-receipts/delete/{id}', function ($request, $response, $args) {
    $service = new Service\ActualFundReceiptService();
    return $response->withHeader('Content-Type', 'application/json')->write($service->delete((int) $args['id'], (int) $request->getAttribute('user_id')));
})->add($accessMiddleware)->add($jwtMiddleware);
