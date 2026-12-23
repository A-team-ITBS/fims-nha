<?php

namespace PHPMaker2024\FIMS;

use PHPMaker2024\FIMS\Service\BalanceSheetPrintLogService;

// Balance Sheet print audit trail — one row per explicit Print / Download of the Balance Sheet,
// with a snapshot of the exact figures + a checksum, so the Balance Sheet Print History page can
// later tell whether anything was edited after a copy was printed.
// Every print starts a DRAFT -> PREPARED -> REVIEWED -> CERTIFIED workflow (same shape as Trial
// Balance's / Bank Reconciliation's; who may act at each step is settings_status.next_actors,
// status_for = 'report_print_log'). Only CERTIFIED counts as approved — the grid defaults to
// showing just that.
//   POST /balance-sheet/print-log               record a print (starts at DRAFT) (balance-sheet-page.php, on Print/Download)
//   GET  /balance-sheet/print-log               the history grid (?approval=approved|pending|all, default approved)
//   GET  /balance-sheet/print-log/{id}           one log + its snapshot + workflow state (View printed copy)
//   POST /balance-sheet/print-log/{id}/verify    compare a fresh snapshot against the stored one (Check for changes)
//   POST /balance-sheet/print-log/{id}/prepare   DRAFT -> PREPARED
//   POST /balance-sheet/print-log/{id}/review    PREPARED -> REVIEWED
//   POST /balance-sheet/print-log/{id}/certify   REVIEWED -> CERTIFIED (= approved)
//   POST /balance-sheet/print-log/{id}/return    back to DRAFT
// Service: app/services/BalanceSheetPrintLogService.php. Backed by fims.report_print_log.
$BalanceSheetPrintLogService = new BalanceSheetPrintLogService();

$app->post('/balance-sheet/print-log', function ($request, $response, $args) use ($BalanceSheetPrintLogService) {
    try {
        $body = $request->getParsedBody();
        if (!is_array($body) || !$body) {
            $body = json_decode((string) $request->getBody(), true) ?: [];
        }
        $ip = $request->getServerParams()['REMOTE_ADDR'] ?? null;
        $result = $BalanceSheetPrintLogService->record($body, (int) $request->getAttribute('user_id'), $ip);

        return $response->withJson($result, $result['httpCode'] ?? ($result['success'] ? 200 : 400));
    } catch (\Throwable $e) {
        LogError('POST /balance-sheet/print-log ' . $e->getMessage());

        return $response->withJson(['success' => false, 'message' => 'Internal server error'], 500);
    }
})->add($accessMiddleware)->add($jwtMiddleware);

$app->get('/balance-sheet/print-log', function ($request, $response, $args) use ($BalanceSheetPrintLogService) {
    try {
        $filters = $request->getQueryParams();
        $filters['approval'] = (string) ($filters['approval'] ?? 'approved');
        $result = $BalanceSheetPrintLogService->fetchAll($filters);

        return $response->withJson($result, $result['success'] ? 200 : 400);
    } catch (\Throwable $e) {
        LogError('GET /balance-sheet/print-log ' . $e->getMessage());

        return $response->withJson(['success' => false, 'message' => 'Internal server error'], 500);
    }
})->add($accessMiddleware)->add($jwtMiddleware);

$app->get('/balance-sheet/print-log/{id:[0-9]+}', function ($request, $response, $args) use ($BalanceSheetPrintLogService) {
    try {
        $result = $BalanceSheetPrintLogService->get((int) $args['id']);

        return $response->withJson($result, $result['httpCode'] ?? ($result['success'] ? 200 : 400));
    } catch (\Throwable $e) {
        LogError('GET /balance-sheet/print-log/{id} ' . $e->getMessage());

        return $response->withJson(['success' => false, 'message' => 'Internal server error'], 500);
    }
})->add($accessMiddleware)->add($jwtMiddleware);

$app->post('/balance-sheet/print-log/{id:[0-9]+}/verify', function ($request, $response, $args) use ($BalanceSheetPrintLogService) {
    try {
        $body = $request->getParsedBody();
        if (!is_array($body) || !$body) {
            $body = json_decode((string) $request->getBody(), true) ?: [];
        }
        $snapshot = is_array($body['snapshot'] ?? null) ? $body['snapshot'] : [];
        $result = $BalanceSheetPrintLogService->verify((int) $args['id'], $snapshot);

        return $response->withJson($result, $result['httpCode'] ?? ($result['success'] ? 200 : 400));
    } catch (\Throwable $e) {
        LogError('POST /balance-sheet/print-log/{id}/verify ' . $e->getMessage());

        return $response->withJson(['success' => false, 'message' => 'Internal server error'], 500);
    }
})->add($accessMiddleware)->add($jwtMiddleware);

foreach (['prepare', 'review', 'certify', 'return'] as $bph_action) {
    $app->post("/balance-sheet/print-log/{id:[0-9]+}/{$bph_action}", function ($request, $response, $args) use ($BalanceSheetPrintLogService, $bph_action) {
        try {
            $result = $BalanceSheetPrintLogService->workflow((int) $args['id'], $bph_action, (int) $request->getAttribute('user_id'));

            return $response->withJson($result, $result['httpCode'] ?? ($result['success'] ? 200 : 400));
        } catch (\Throwable $e) {
            LogError("POST /balance-sheet/print-log/{id}/{$bph_action} " . $e->getMessage());

            return $response->withJson(['success' => false, 'message' => 'Internal server error'], 500);
        }
    })->add($accessMiddleware)->add($jwtMiddleware);
}
