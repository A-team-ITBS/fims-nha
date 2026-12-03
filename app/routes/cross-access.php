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

$app->get('/cross-access/accounts/{id:[0-9]+}/balance', function ($request, $response, $args) use ($CrossAccessService, $caReply) {
    return $caReply($response, $CrossAccessService->getAccountBalance((int) $args['id']));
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
