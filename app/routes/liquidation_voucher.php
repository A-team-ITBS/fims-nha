<?php

namespace PHPMaker2024\FIMS;

use PHPMaker2024\FIMS\Service\LiquidationVoucherService;

/**
 * Liquidation Vouchers (LV) — fims.liquidations_voucher, the Liquidation Voucher page (app/pages/liquidation-voucher-page.php).
 * Global: a source document is a PCV today, a DV later (see LiquidationVoucherService).
 */
$LiquidationVoucherService = new LiquidationVoucherService();

$lvGuard = static function (callable $fn, string $label) {
    // not static: Slim binds route callables to its container, which fails on a static closure
    return function ($request, $response, $args) use ($fn, $label) {
        try {
            [$result, $okCode] = $fn($request, $args);

            return $response->withJson($result, $result['success'] ? $okCode : 400);
        } catch (\Exception $e) {
            LogError($label . ' ' . $e->getMessage());

            return $response->withJson(['success' => false, 'message' => 'Internal server error'], 500);
        }
    };
};

$app->get('/liquidation-vouchers/list', $lvGuard(function ($request) use ($LiquidationVoucherService) {
    $p = $request->getQueryParams();

    return [$LiquidationVoucherService->fetchAll((int) ($p['page'] ?? 1), (int) ($p['limit'] ?? 15),
        ['source_type' => (string) ($p['source_type'] ?? ''), 'search' => (string) ($p['search'] ?? '')]), 200];
}, 'GET /liquidation-vouchers/list'))->add($accessMiddleware)->add($jwtMiddleware);

// Documents still to liquidate (Issued PCVs with no liquidation yet): ?type=PCV
$app->get('/liquidation-vouchers/sources', $lvGuard(function ($request) use ($LiquidationVoucherService) {
    return [$LiquidationVoucherService->sources((string) ($request->getQueryParams()['type'] ?? 'PCV')), 200];
}, 'GET /liquidation-vouchers/sources'))->add($accessMiddleware)->add($jwtMiddleware);

// The liquidation of one source document: ?type=PCV&id=12
$app->get('/liquidation-vouchers/by-source', $lvGuard(function ($request) use ($LiquidationVoucherService) {
    $p = $request->getQueryParams();

    return [$LiquidationVoucherService->fetchBySource((string) ($p['type'] ?? ''), (int) ($p['id'] ?? 0)), 200];
}, 'GET /liquidation-vouchers/by-source'))->add($accessMiddleware)->add($jwtMiddleware);

$app->get('/liquidation-vouchers/read/{id}', $lvGuard(function ($request, $args) use ($LiquidationVoucherService) {
    return [$LiquidationVoucherService->fetchById($args['id']), 200];
}, 'GET /liquidation-vouchers/read'))->add($accessMiddleware)->add($jwtMiddleware);

$app->post('/liquidation-vouchers/add', $lvGuard(function ($request) use ($LiquidationVoucherService) {
    $userId = (int) $request->getAttribute('user_id');

    return [$LiquidationVoucherService->create($request->getParsedBody() ?: [], $userId > 0 ? $userId : null), 201];
}, 'POST /liquidation-vouchers/add'))->add($accessMiddleware)->add($jwtMiddleware);
