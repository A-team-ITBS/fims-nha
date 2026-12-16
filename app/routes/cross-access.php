<?php

namespace PHPMaker2024\FIMS;

use PHPMaker2024\FIMS\Service\CrossAccessService;

/**
 * Cross Access & Reversion of Cash API — backs app/pages/cross-access-and-reversion-page.php
 * (CrossAccessService). The "Cash Movements" tab is NOT served here — it reuses the generic
 * FTLA endpoints directly (GET /ftla/list?transfer_type=..., GET /ftla/{id}, POST /ftla/add,
 * POST /ftla/update/{id}, GET /ftla/bank-accounts — see FtlaService), scoped client-side to
 * transfer_type IN ('CROSS_ACCESS','INTER_ACCOUNT','POOL_MOVEMENT','REVERSION'). This file only
 * adds the type-scoped stats card, the account-balance lookup, and Cash Pooling CRUD + the
 * Pool Movement endpoint (which itself calls FtlaService::create() under the hood).
 */
$CrossAccessService = new CrossAccessService();

$caReply = function ($response, array $result, int $ok = 200) {
    return $response->withJson($result, $result['success'] ? $ok : (int) ($result['httpCode'] ?? 400));
};
$caBody = fn ($request) => (array) ($request->getParsedBody() ?? []);
$caUser = fn ($request) => (int) $request->getAttribute('user_id');

$app->get('/cross-access/stats', function ($request, $response) use ($CrossAccessService, $caReply) {
    return $caReply($response, $CrossAccessService->getStats());
})->add($accessMiddleware)->add($jwtMiddleware);

// The logged-in user's own scope on this page — is_treasury (rc_id '014') or not — so the
// frontend can hide Treasury-only buttons (Approve/Reject/Generate FTLA) from FMD and FMD-only
// buttons (Request Movement/Request New Pool/Upload Document) from Treasury.
$app->get('/cross-access/my-scope', function ($request, $response) use ($CrossAccessService, $caReply, $caUser) {
    return $caReply($response, $CrossAccessService->getCurrentUserScope($caUser($request)));
})->add($accessMiddleware)->add($jwtMiddleware);

$app->get('/cross-access/accounts/{id:[0-9]+}/balance', function ($request, $response, $args) use ($CrossAccessService, $caReply) {
    return $caReply($response, $CrossAccessService->getAccountBalance((int) $args['id']));
})->add($accessMiddleware)->add($jwtMiddleware);

// ── Reversion Monitoring — is_temporary CROSS_ACCESS/INTER_ACCOUNT transfers overdue or due
// soon for their own REVERSION movement back. ──
$app->get('/cross-access/reversion-stats', function ($request, $response) use ($CrossAccessService, $caReply) {
    return $caReply($response, $CrossAccessService->getReversionStats());
})->add($accessMiddleware)->add($jwtMiddleware);

$app->get('/cross-access/reversion-monitoring', function ($request, $response) use ($CrossAccessService, $caReply) {
    return $caReply($response, $CrossAccessService->getReversionMonitoring($request->getQueryParams()));
})->add($accessMiddleware)->add($jwtMiddleware);

$app->get('/cross-access/outstanding-temporary-transfers', function ($request, $response) use ($CrossAccessService, $caReply) {
    return $caReply($response, $CrossAccessService->getOutstandingTemporaryTransfers());
})->add($accessMiddleware)->add($jwtMiddleware);

// ── Cash Pooling Arrangements (fims.cash_pools) ──
$app->get('/cross-access/pools', function ($request, $response) use ($CrossAccessService, $caReply) {
    return $caReply($response, $CrossAccessService->getPools($request->getQueryParams()));
})->add($accessMiddleware)->add($jwtMiddleware);

$app->get('/cross-access/pools/{id:[0-9]+}', function ($request, $response, $args) use ($CrossAccessService, $caReply) {
    return $caReply($response, $CrossAccessService->getPool((int) $args['id']));
})->add($accessMiddleware)->add($jwtMiddleware);

$app->get('/cross-access/pools/{id:[0-9]+}/balances', function ($request, $response, $args) use ($CrossAccessService, $caReply) {
    return $caReply($response, $CrossAccessService->getPoolWithBalances((int) $args['id']));
})->add($accessMiddleware)->add($jwtMiddleware);

$app->post('/cross-access/pools', function ($request, $response) use ($CrossAccessService, $caReply, $caBody, $caUser) {
    return $caReply($response, $CrossAccessService->createPool($caBody($request), $caUser($request)), 201);
})->add($accessMiddleware)->add($jwtMiddleware);

$app->post('/cross-access/pools/{id:[0-9]+}', function ($request, $response, $args) use ($CrossAccessService, $caReply, $caBody, $caUser) {
    return $caReply($response, $CrossAccessService->updatePool((int) $args['id'], $caBody($request), $caUser($request)));
})->add($accessMiddleware)->add($jwtMiddleware);

$app->delete('/cross-access/pools/{id:[0-9]+}', function ($request, $response, $args) use ($CrossAccessService, $caReply) {
    return $caReply($response, $CrossAccessService->deletePool((int) $args['id']));
})->add($accessMiddleware)->add($jwtMiddleware);

// ── Pool Movement — validated here, created as a fund_transfers row via FtlaService::create() ──
$app->post('/cross-access/pool-movements', function ($request, $response) use ($CrossAccessService, $caReply, $caBody, $caUser) {
    return $caReply($response, $CrossAccessService->createPoolMovement($caBody($request), $caUser($request)), 201);
})->add($accessMiddleware)->add($jwtMiddleware);

// ── Movement Requests (Cash Movements: CROSS_ACCESS/INTER_ACCOUNT/REVERSION) — "Request
// Movement" no longer creates the fund_transfers row directly; Approve does. ──
// One combined list for the page's "Movements" tab: Movement Requests (with their FTLA joined in)
// plus standalone FTLAs — see CrossAccessService::getCombinedMovements().
$app->get('/cross-access/all-movements', function ($request, $response) use ($CrossAccessService, $caReply, $caUser) {
    return $caReply($response, $CrossAccessService->getCombinedMovements($request->getQueryParams(), $caUser($request)));
})->add($accessMiddleware)->add($jwtMiddleware);

$app->get('/cross-access/movement-requests', function ($request, $response) use ($CrossAccessService, $caReply, $caUser) {
    return $caReply($response, $CrossAccessService->getMovementRequests($request->getQueryParams(), $caUser($request)));
})->add($accessMiddleware)->add($jwtMiddleware);

$app->post('/cross-access/movement-requests', function ($request, $response) use ($CrossAccessService, $caReply, $caBody, $caUser) {
    return $caReply($response, $CrossAccessService->requestMovement($caBody($request), $caUser($request)), 201);
})->add($accessMiddleware)->add($jwtMiddleware);

// The Movement Request form's "Linked DV" picker (see CrossAccessService::getDvsForLinking()).
$app->get('/cross-access/dvs-for-linking', function ($request, $response) use ($CrossAccessService, $caReply) {
    return $caReply($response, $CrossAccessService->getDvsForLinking());
})->add($accessMiddleware)->add($jwtMiddleware);

// Treasury asking FMD to submit a Cross Access Movement Request (see CrossAccessService::notifyFmd()).
$app->post('/cross-access/notify-fmd', function ($request, $response) use ($CrossAccessService, $caReply, $caBody, $caUser) {
    return $caReply($response, $CrossAccessService->notifyFmd($caBody($request), $caUser($request)));
})->add($accessMiddleware)->add($jwtMiddleware);

$app->post('/cross-access/movement-requests/{id:[0-9]+}/approve', function ($request, $response, $args) use ($CrossAccessService, $caReply, $caUser) {
    return $caReply($response, $CrossAccessService->approveMovementRequest((int) $args['id'], $caUser($request)));
})->add($accessMiddleware)->add($jwtMiddleware);

$app->post('/cross-access/movement-requests/{id:[0-9]+}/reject', function ($request, $response, $args) use ($CrossAccessService, $caReply, $caBody, $caUser) {
    return $caReply($response, $CrossAccessService->rejectMovementRequest((int) $args['id'], $caBody($request), $caUser($request)));
})->add($accessMiddleware)->add($jwtMiddleware);

// FMD's step after Treasury's approval — the file itself is uploaded through the shared
// /api/upload/file endpoint first; this just links the returned URL onto the request.
$app->post('/cross-access/movement-requests/{id:[0-9]+}/upload-document', function ($request, $response, $args) use ($CrossAccessService, $caReply, $caBody, $caUser) {
    $body = $caBody($request);
    return $caReply($response, $CrossAccessService->uploadMovementDocument((int) $args['id'], trim((string) ($body['document_url'] ?? '')), $caUser($request)));
})->add($accessMiddleware)->add($jwtMiddleware);

// Treasury's final step — generates the actual FTLA (FtlaService::create()), gated on the
// approved supporting document being on file.
$app->post('/cross-access/movement-requests/{id:[0-9]+}/generate', function ($request, $response, $args) use ($CrossAccessService, $caReply, $caUser) {
    return $caReply($response, $CrossAccessService->generateMovementFtla((int) $args['id'], $caUser($request)));
})->add($accessMiddleware)->add($jwtMiddleware);

// ── Pool Requests (Cash Pooling) — "New Pool" no longer creates fims.cash_pools directly;
// Approve does, via the same createPool() a direct create would have gone through. ──
$app->get('/cross-access/pool-requests', function ($request, $response) use ($CrossAccessService, $caReply, $caUser) {
    return $caReply($response, $CrossAccessService->getPoolRequests($request->getQueryParams(), $caUser($request)));
})->add($accessMiddleware)->add($jwtMiddleware);

$app->post('/cross-access/pool-requests', function ($request, $response) use ($CrossAccessService, $caReply, $caBody, $caUser) {
    return $caReply($response, $CrossAccessService->requestPool($caBody($request), $caUser($request)), 201);
})->add($accessMiddleware)->add($jwtMiddleware);

$app->post('/cross-access/pool-requests/{id:[0-9]+}/approve', function ($request, $response, $args) use ($CrossAccessService, $caReply, $caUser) {
    return $caReply($response, $CrossAccessService->approvePoolRequest((int) $args['id'], $caUser($request)));
})->add($accessMiddleware)->add($jwtMiddleware);

$app->post('/cross-access/pool-requests/{id:[0-9]+}/reject', function ($request, $response, $args) use ($CrossAccessService, $caReply, $caBody, $caUser) {
    return $caReply($response, $CrossAccessService->rejectPoolRequest((int) $args['id'], $caBody($request), $caUser($request)));
})->add($accessMiddleware)->add($jwtMiddleware);
