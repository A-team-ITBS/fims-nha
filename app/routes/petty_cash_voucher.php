<?php

namespace PHPMaker2024\FIMS;

use PHPMaker2024\FIMS\Service\PettyCashVoucherService;

/**
 * Petty Cash Vouchers (PCV) — fims.petty_cash_vouchers, the Petty Cash Voucher tab of
 * app/pages/pcf-page.php (form/pcv-form.php). Step 4 of the Petty Cash flow — see
 * PettyCashVoucherService's own docblock.
 */
$PettyCashVoucherService = new PettyCashVoucherService();

$pettyCashVoucherFilters = static function (array $p): array {
    return [
        'search' => (string) ($p['search'] ?? ''),
        'status_code' => (string) ($p['status_code'] ?? ''),
        'petty_cash_fund_id' => $p['petty_cash_fund_id'] ?? null,
    ];
};

// The statuses defined for this module (the tab's Status filter).
$app->get('/petty-cash-vouchers/statuses', function ($request, $response, $args) use ($PettyCashVoucherService) {
    try {
        $result = $PettyCashVoucherService->fetchStatuses();

        return $response->withJson($result, $result['success'] ? 200 : 500);
    } catch (\Exception $e) {
        LogError('GET /petty-cash-vouchers/statuses ' . $e->getMessage());

        return $response->withJson(['success' => false, 'message' => 'Internal server error'], 500);
    }
})->add($accessMiddleware)->add($jwtMiddleware);

// Replenishment step 1: the totals for one fund over a period (?petty_cash_fund_id=&from=YYYY-MM-DD&to=YYYY-MM-DD).
$app->get('/petty-cash-vouchers/replenishment-summary', function ($request, $response, $args) use ($PettyCashVoucherService) {
    try {
        $p = $request->getQueryParams();
        // ?pcv_ids=1,2,3 — the PCVs picked for this replenishment (absent = all liquidated ones in the period; present but empty = none).
        $ids = array_key_exists('pcv_ids', $p) ? array_filter(array_map('intval', explode(',', (string) $p['pcv_ids']))) : null;
        $result = $PettyCashVoucherService->replenishmentSummary((int) ($p['petty_cash_fund_id'] ?? 0), (string) ($p['from'] ?? ''), (string) ($p['to'] ?? ''), $ids, (int) ($p['except'] ?? 0));

        return $response->withJson($result, $result['success'] ? 200 : 400);
    } catch (\Exception $e) {
        LogError('GET /petty-cash-vouchers/replenishment-summary ' . $e->getMessage());

        return $response->withJson(['success' => false, 'message' => 'Internal server error'], 500);
    }
})->add($accessMiddleware)->add($jwtMiddleware);

// ── Replenishment records (step 9) — PettyCashVoucherService, "01 - table/68" ─────────────────────────────────────────────
$pcvRepRoute = static function ($app, string $method, string $path, callable $run) use ($accessMiddleware, $jwtMiddleware) {
    $app->{$method}($path, function ($request, $response, $args) use ($run, $method, $path) {
        try {
            $userId = (int) $request->getAttribute('user_id');
            $result = $run($request, $args, $userId > 0 ? $userId : null);

            return $response->withJson($result, $result['success'] ? ($method === 'post' ? 201 : 200) : 400);
        } catch (\Exception $e) {
            LogError(strtoupper($method) . ' ' . $path . ' ' . $e->getMessage());

            return $response->withJson(['success' => false, 'message' => 'Internal server error'], 500);
        }
    })->add($accessMiddleware)->add($jwtMiddleware);
};

// A fund's replenishment records (?petty_cash_fund_id=), or all of them
$pcvRepRoute($app, 'get', '/petty-cash-vouchers/replenishments', static function ($request) use ($PettyCashVoucherService) {
    $q = $request->getQueryParams();
    $fundId = (int) ($q['petty_cash_fund_id'] ?? 0);
    $allocationId = (int) ($q['allocation_id'] ?? 0);

    return $PettyCashVoucherService->fetchReplenishments($fundId > 0 ? $fundId : null, $allocationId > 0 ? $allocationId : null);
});
// One record with its PCVs — what the replenishment DV is prefilled from
$pcvRepRoute($app, 'get', '/petty-cash-vouchers/replenishments/{id}', static function ($request, $args) use ($PettyCashVoucherService) {
    return $PettyCashVoucherService->fetchReplenishment((int) $args['id']);
});
// Save what the Replenish modal selected (its "Create RFA" button) — body: { petty_cash_fund_id, from, to, pcv_ids: [] }
$pcvRepRoute($app, 'post', '/petty-cash-vouchers/replenishments', static function ($request, $args, $userId) use ($PettyCashVoucherService) {
    $b = $request->getParsedBody() ?: [];

    return $PettyCashVoucherService->saveReplenishment(
        (int) ($b['petty_cash_fund_id'] ?? 0), (string) ($b['from'] ?? ''), (string) ($b['to'] ?? ''),
        is_array($b['pcv_ids'] ?? null) ? $b['pcv_ids'] : [], $userId
    );
});
$pcvRepRoute($app, 'patch', '/petty-cash-vouchers/replenishments/{id}/cancel', static function ($request, $args, $userId) use ($PettyCashVoucherService) {
    return $PettyCashVoucherService->cancelReplenishment((int) $args['id'], $userId);
});
// Custodian: edit a Draft (its period / PCVs) — body: { from, to, pcv_ids }
$pcvRepRoute($app, 'patch', '/petty-cash-vouchers/replenishments/{id}', static function ($request, $args, $userId) use ($PettyCashVoucherService) {
    $b = $request->getParsedBody() ?: [];

    return $PettyCashVoucherService->updateReplenishment((int) $args['id'], (string) ($b['from'] ?? ''), (string) ($b['to'] ?? ''), is_array($b['pcv_ids'] ?? null) ? $b['pcv_ids'] : [], $userId);
});
// Custodian: submit the Draft to Accounting (it can't be cancelled after this).
$pcvRepRoute($app, 'patch', '/petty-cash-vouchers/replenishments/{id}/submit', static function ($request, $args, $userId) use ($PettyCashVoucherService) {
    return $PettyCashVoucherService->submitReplenishmentToAccounting((int) $args['id'], $userId);
});
// Accounting: approve the review (all checks ticked) / return the WHOLE record — body: { remarks }
$pcvRepRoute($app, 'patch', '/petty-cash-vouchers/replenishments/{id}/approve', static function ($request, $args, $userId) use ($PettyCashVoucherService) {
    return $PettyCashVoucherService->approveReplenishment((int) $args['id'], $userId);
});
$pcvRepRoute($app, 'patch', '/petty-cash-vouchers/replenishments/{id}/return', static function ($request, $args, $userId) use ($PettyCashVoucherService) {
    $b = $request->getParsedBody() ?: [];

    return $PettyCashVoucherService->returnReplenishment((int) $args['id'], (string) ($b['remarks'] ?? ''), $userId);
});
// Accounting review. Return one PCV for compliance — body: { petty_cash_voucher_id, remarks, checks: {docs, purpose, no_claim, no_dup} }
// Step 13b — the custodian confirms the replenished money was received (DV Released) — body: { remarks? }
$pcvRepRoute($app, 'patch', '/petty-cash-vouchers/replenishments/{id}/receive', static function ($request, $args, $userId) use ($PettyCashVoucherService) {
    $b = $request->getParsedBody() ?: [];

    return $PettyCashVoucherService->confirmReplenishmentReceipt((int) $args['id'], (string) ($b['remarks'] ?? ''), $userId);
});
// One of the four checks ticked / unticked — body: { petty_cash_voucher_id, check: docs|purpose|no_claim|no_dup, value }
$pcvRepRoute($app, 'patch', '/petty-cash-vouchers/replenishments/{id}/check', static function ($request, $args) use ($PettyCashVoucherService) {
    $b = $request->getParsedBody() ?: [];

    return $PettyCashVoucherService->setReplenishmentCheck((int) $args['id'], (int) ($b['petty_cash_voucher_id'] ?? 0), (string) ($b['check'] ?? ''), filter_var($b['value'] ?? false, FILTER_VALIDATE_BOOLEAN));
});

$pcvRepRoute($app, 'patch', '/petty-cash-vouchers/replenishments/{id}/return-item', static function ($request, $args, $userId) use ($PettyCashVoucherService) {
    $b = $request->getParsedBody() ?: [];

    return $PettyCashVoucherService->returnReplenishmentItem((int) $args['id'], (int) ($b['petty_cash_voucher_id'] ?? 0), (string) ($b['remarks'] ?? ''),
        is_array($b['checks'] ?? null) ? $b['checks'] : [], $userId);
});
// Body: { allocation_id } — written back by the RFA / LAA Memo Request page once the RFA raised for the replenishment saves
$pcvRepRoute($app, 'patch', '/petty-cash-vouchers/replenishments/{id}/rfa', static function ($request, $args) use ($PettyCashVoucherService) {
    $b = $request->getParsedBody() ?: [];

    return $PettyCashVoucherService->linkReplenishmentRfa((int) $args['id'], (int) ($b['allocation_id'] ?? 0));
});

// The registry list: page, limit + the filters above. `summary` covers every matching row.
$app->get('/petty-cash-vouchers/list', function ($request, $response, $args) use ($PettyCashVoucherService, $pettyCashVoucherFilters) {
    try {
        $params = $request->getQueryParams();
        $page = isset($params['page']) ? (int) $params['page'] : 1;
        $limit = isset($params['limit']) ? (int) $params['limit'] : 15;

        $result = $PettyCashVoucherService->fetchAll($page, $limit, $pettyCashVoucherFilters($params));

        return $response->withJson($result, $result['success'] ? 200 : 500);
    } catch (\Exception $e) {
        LogError('GET /petty-cash-vouchers/list ' . $e->getMessage());

        return $response->withJson(['success' => false, 'message' => 'Internal server error'], 500);
    }
})->add($accessMiddleware)->add($jwtMiddleware);

// One voucher.
$app->get('/petty-cash-vouchers/read/{id}', function ($request, $response, $args) use ($PettyCashVoucherService) {
    try {
        $result = $PettyCashVoucherService->fetchById($args['id']);

        return $response->withJson($result, $result['success'] ? 200 : 404);
    } catch (\Exception $e) {
        LogError('GET /petty-cash-vouchers/read ' . $e->getMessage());

        return $response->withJson(['success' => false, 'message' => 'Internal server error'], 500);
    }
})->add($accessMiddleware)->add($jwtMiddleware);

// Record a new PCV — the creator (created_by) comes from the verified JWT, never from the body.
$app->post('/petty-cash-vouchers/add', function ($request, $response, $args) use ($PettyCashVoucherService) {
    try {
        $userId = $request->getAttribute('user_id');
        $result = $PettyCashVoucherService->create(
            $request->getParsedBody() ?: [],
            $userId !== null ? (int) $userId : null
        );

        return $response->withJson($result, $result['success'] ? 201 : 400);
    } catch (\Exception $e) {
        LogError('POST /petty-cash-vouchers/add ' . $e->getMessage());

        return $response->withJson(['success' => false, 'message' => 'Internal server error'], 500);
    }
})->add($accessMiddleware)->add($jwtMiddleware);

// Delete (soft) — only while still Issued; the row stays so its PCV number is never reissued.
$app->delete('/petty-cash-vouchers/delete/{id}', function ($request, $response, $args) use ($PettyCashVoucherService) {
    try {
        $userId = (int) $request->getAttribute('user_id');
        $result = $PettyCashVoucherService->delete($args['id'], $userId > 0 ? $userId : null);

        return $response->withJson($result, $result['success'] ? 200 : 400);
    } catch (\Exception $e) {
        LogError('DELETE /petty-cash-vouchers/delete ' . $e->getMessage());

        return $response->withJson(['success' => false, 'message' => 'Internal server error'], 500);
    }
})->add($accessMiddleware)->add($jwtMiddleware);
