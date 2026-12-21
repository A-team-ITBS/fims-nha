<?php

namespace PHPMaker2024\FIMS;

use PHPMaker2024\FIMS\Service\AdminFeeService;

/**
 * Administration Fee API — pages app/pages/admin-fee-page.php and app/pages/admin-fee-rates-page.php (AdminFeeService).
 *   GET  /admin-fee/rates          the rates (+ permissions)
 *   POST /admin-fee/rates          add a rate        PUT /admin-fee/rates/{id}   edit a rate (Accounting)
 *   DELETE /admin-fee/rates/{id}   delete a rate not used by any billing (Accounting)
 */
$AdminFeeService = new AdminFeeService();

$afeeReply = function ($response, array $result, int $ok = 200) {
    return $response->withJson($result, $result['success'] ? $ok : (int) ($result['httpCode'] ?? 400));
};
$afeeBody = fn ($request) => (array) ($request->getParsedBody() ?? []);
$afeeUser = fn ($request) => (int) $request->getAttribute('user_id');

$app->get('/admin-fee/rates', function ($request, $response) use ($AdminFeeService, $afeeReply) {
    return $afeeReply($response, $AdminFeeService->rates());
})->add($accessMiddleware)->add($jwtMiddleware);

$app->post('/admin-fee/rates', function ($request, $response) use ($AdminFeeService, $afeeReply, $afeeBody, $afeeUser) {
    return $afeeReply($response, $AdminFeeService->saveRate($afeeBody($request), $afeeUser($request)), 201);
})->add($accessMiddleware)->add($jwtMiddleware);

$app->put('/admin-fee/rates/{id:[0-9]+}', function ($request, $response, $args) use ($AdminFeeService, $afeeReply, $afeeBody, $afeeUser) {
    return $afeeReply($response, $AdminFeeService->saveRate($afeeBody($request), $afeeUser($request), (int) $args['id']));
})->add($accessMiddleware)->add($jwtMiddleware);

// ── Billings (the Admin Fee page's table) ──
//   GET    /admin-fee/billings        every row + totals, the Active rate, permissions
//   GET    /admin-fee/available-dvs   released project-billing DVs not in the table (?search=&program_code=&released_from=&released_to=)
//   POST   /admin-fee/billings        add the picked DVs as DRAFT rows {dv_ids: [...]} (Accounting)
//   DELETE /admin-fee/billings/{id}   remove a DRAFT row (Accounting)
$app->get('/admin-fee/billings', function ($request, $response) use ($AdminFeeService, $afeeReply) {
    return $afeeReply($response, $AdminFeeService->billings());
})->add($accessMiddleware)->add($jwtMiddleware);

$app->get('/admin-fee/available-dvs', function ($request, $response) use ($AdminFeeService, $afeeReply) {
    return $afeeReply($response, $AdminFeeService->availableDvs($request->getQueryParams()));
})->add($accessMiddleware)->add($jwtMiddleware);

// ── Schedule (BAPD's "Administration Fee of «fund» / For the period …", plan AFEE-SCHED-1210) ──
//   GET    /admin-fee/schedule        read-only: one fund's schedule for a period — month groups, prior-period lines, totals, and the
//                                     funds that have billings (?program_code=&sub_program_code=&from=YYYY-MM&to=YYYY-MM; default this quarter)
$app->get('/admin-fee/schedule', function ($request, $response) use ($AdminFeeService, $afeeReply) {
    return $afeeReply($response, $AdminFeeService->schedule($request->getQueryParams()));
})->add($accessMiddleware)->add($jwtMiddleware);

//   GET    /admin-fee/schedule/export the same schedule as BAPD's Excel sheet: { success, filename, mime, data (base64 .xlsx) }
//                                     (same filters + &expenses=&prepared_name=&prepared_position=&reviewed_name=&reviewed_position=
//                                     &certified_name=&certified_position=)
$app->get('/admin-fee/schedule/export', function ($request, $response) use ($AdminFeeService, $afeeReply) {
    return $afeeReply($response, $AdminFeeService->scheduleXlsx($request->getQueryParams()));
})->add($accessMiddleware)->add($jwtMiddleware);

$app->post('/admin-fee/billings', function ($request, $response) use ($AdminFeeService, $afeeReply, $afeeBody, $afeeUser) {
    return $afeeReply($response, $AdminFeeService->addBillings($afeeBody($request), $afeeUser($request)), 201);
})->add($accessMiddleware)->add($jwtMiddleware);

$app->delete('/admin-fee/billings/{id:[0-9]+}', function ($request, $response, $args) use ($AdminFeeService, $afeeReply) {
    return $afeeReply($response, $AdminFeeService->removeBilling((int) $args['id']));
})->add($accessMiddleware)->add($jwtMiddleware);

//   POST   /admin-fee/billings/submit   Accounting: every DRAFT row → FOR_FMD
$app->post('/admin-fee/billings/submit', function ($request, $response) use ($AdminFeeService, $afeeReply, $afeeUser) {
    return $afeeReply($response, $AdminFeeService->submitToFmd($afeeUser($request)));
})->add($accessMiddleware)->add($jwtMiddleware);

//   POST   /admin-fee/billings/{id}/decide   FMD: {decision: APPROVED | DISAPPROVED | '' (undo), remarks} on a FOR_FMD row
//   POST   /admin-fee/billings/return        FMD: every FOR_FMD row decided → back to Accounting as APPROVED / DISAPPROVED
$app->post('/admin-fee/billings/{id:[0-9]+}/decide', function ($request, $response, $args) use ($AdminFeeService, $afeeReply, $afeeBody, $afeeUser) {
    return $afeeReply($response, $AdminFeeService->fmdDecide((int) $args['id'], $afeeBody($request), $afeeUser($request)));
})->add($accessMiddleware)->add($jwtMiddleware);

$app->post('/admin-fee/billings/return', function ($request, $response) use ($AdminFeeService, $afeeReply, $afeeUser) {
    return $afeeReply($response, $AdminFeeService->submitToAccounting($afeeUser($request)));
})->add($accessMiddleware)->add($jwtMiddleware);

//   PATCH  /admin-fee/billings/{id}/rfa      FMD: {allocation_id} — the RFA just raised for an APPROVED billing's fee ("Create RFA" → RFA/LAA Memo
//                                            Request page ?afee={id} → memo-req-page.php mrq_onMemoSaved()); the Admin Fee DV must cite it (403 for non-FMD)
$app->patch('/admin-fee/billings/{id:[0-9]+}/rfa', function ($request, $response, $args) use ($AdminFeeService, $afeeReply, $afeeBody) {
    return $afeeReply($response, $AdminFeeService->linkRfa((int) $args['id'], $afeeBody($request)));
})->add($accessMiddleware)->add($jwtMiddleware);

//   GET    /admin-fee/billings/{id}/rfa-seed FMD: what "Create RFA" opens the RFA form with — the billing's parent CBA and the fee spread over its
//                                            budget lines ({parent_cba_id, parent_cba_number, lines: [{budget_line_item_id, amount}], note}); 403 for non-FMD
$app->get('/admin-fee/billings/{id:[0-9]+}/rfa-seed', function ($request, $response, $args) use ($AdminFeeService, $afeeReply) {
    return $afeeReply($response, $AdminFeeService->rfaSeed((int) $args['id']));
})->add($accessMiddleware)->add($jwtMiddleware);

//   GET    /admin-fee/dv-data/{id}   Accounting: the Voucher form's fill for the Admin Fee DV of one APPROVED billing (one DV per billing, on FMD's Approved RFA)
$app->get('/admin-fee/dv-data/{id:[0-9]+}', function ($request, $response, $args) use ($AdminFeeService, $afeeReply) {
    return $afeeReply($response, $AdminFeeService->dvData((int) $args['id']));
})->add($accessMiddleware)->add($jwtMiddleware);

$app->delete('/admin-fee/rates/{id:[0-9]+}', function ($request, $response, $args) use ($AdminFeeService, $afeeReply) {
    return $afeeReply($response, $AdminFeeService->deleteRate((int) $args['id']));
})->add($accessMiddleware)->add($jwtMiddleware);
