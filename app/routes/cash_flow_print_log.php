<?php

namespace PHPMaker2024\FIMS;

use PHPMaker2024\FIMS\Service\BalanceSheetPrintLogService;

// Statement of Cash Flows print audit trail — same design as the Balance Sheet's, reusing the generic
// BalanceSheetPrintLogService (fims.report_print_log is report-type-aware). report_type is forced to 'CF'
// here so these prints stay separate from the other statements.
// Every print starts a DRAFT -> PREPARED -> REVIEWED -> CERTIFIED workflow (same shape as Trial
// Balance's / Balance Sheet's / Income Statement's / Statement of Changes's; who may act at each step
// is settings_status.next_actors, status_for = 'report_print_log'). Only CERTIFIED counts as
// approved — the grid defaults to showing just that.
//   POST /cash-flow/print-log               record a print (starts at DRAFT)
//   GET  /cash-flow/print-log               the history grid (?approval=approved|pending|all, default approved)
//   GET  /cash-flow/print-log/{id}           one log + its snapshot + workflow state
//   POST /cash-flow/print-log/{id}/verify    compare a fresh snapshot against the stored one
//   POST /cash-flow/print-log/{id}/prepare   DRAFT -> PREPARED
//   POST /cash-flow/print-log/{id}/review    PREPARED -> REVIEWED
//   POST /cash-flow/print-log/{id}/certify   REVIEWED -> CERTIFIED (= approved)
//   POST /cash-flow/print-log/{id}/return    back to DRAFT
$CashFlowPrintLogService = new BalanceSheetPrintLogService();

$app->post('/cash-flow/print-log', function ($request, $response, $args) use ($CashFlowPrintLogService) {
    try {
        $body = $request->getParsedBody();
        if (!is_array($body) || !$body) {
            $body = json_decode((string) $request->getBody(), true) ?: [];
        }
        $body['report_type'] = 'CF';
        $ip = $request->getServerParams()['REMOTE_ADDR'] ?? null;
        $result = $CashFlowPrintLogService->record($body, (int) $request->getAttribute('user_id'), $ip);

        return $response->withJson($result, $result['httpCode'] ?? ($result['success'] ? 200 : 400));
    } catch (\Throwable $e) {
        LogError('POST /cash-flow/print-log ' . $e->getMessage());

        return $response->withJson(['success' => false, 'message' => 'Internal server error'], 500);
    }
})->add($accessMiddleware)->add($jwtMiddleware);

$app->get('/cash-flow/print-log', function ($request, $response, $args) use ($CashFlowPrintLogService) {
    try {
        $filters = $request->getQueryParams();
        $filters['report_type'] = 'CF';
        $filters['approval'] = (string) ($filters['approval'] ?? 'approved');
        $result = $CashFlowPrintLogService->fetchAll($filters);

        return $response->withJson($result, $result['success'] ? 200 : 400);
    } catch (\Throwable $e) {
        LogError('GET /cash-flow/print-log ' . $e->getMessage());

        return $response->withJson(['success' => false, 'message' => 'Internal server error'], 500);
    }
})->add($accessMiddleware)->add($jwtMiddleware);

$app->get('/cash-flow/print-log/{id:[0-9]+}', function ($request, $response, $args) use ($CashFlowPrintLogService) {
    try {
        $result = $CashFlowPrintLogService->get((int) $args['id']);

        return $response->withJson($result, $result['httpCode'] ?? ($result['success'] ? 200 : 400));
    } catch (\Throwable $e) {
        LogError('GET /cash-flow/print-log/{id} ' . $e->getMessage());

        return $response->withJson(['success' => false, 'message' => 'Internal server error'], 500);
    }
})->add($accessMiddleware)->add($jwtMiddleware);

$app->post('/cash-flow/print-log/{id:[0-9]+}/verify', function ($request, $response, $args) use ($CashFlowPrintLogService) {
    try {
        $body = $request->getParsedBody();
        if (!is_array($body) || !$body) {
            $body = json_decode((string) $request->getBody(), true) ?: [];
        }
        $snapshot = is_array($body['snapshot'] ?? null) ? $body['snapshot'] : [];
        $result = $CashFlowPrintLogService->verify((int) $args['id'], $snapshot);

        return $response->withJson($result, $result['httpCode'] ?? ($result['success'] ? 200 : 400));
    } catch (\Throwable $e) {
        LogError('POST /cash-flow/print-log/{id}/verify ' . $e->getMessage());

        return $response->withJson(['success' => false, 'message' => 'Internal server error'], 500);
    }
})->add($accessMiddleware)->add($jwtMiddleware);

foreach (['prepare', 'review', 'certify', 'return'] as $cfh_action) {
    $app->post("/cash-flow/print-log/{id:[0-9]+}/{$cfh_action}", function ($request, $response, $args) use ($CashFlowPrintLogService, $cfh_action) {
        try {
            $result = $CashFlowPrintLogService->workflow((int) $args['id'], $cfh_action, (int) $request->getAttribute('user_id'));

            return $response->withJson($result, $result['httpCode'] ?? ($result['success'] ? 200 : 400));
        } catch (\Throwable $e) {
            LogError("POST /cash-flow/print-log/{id}/{$cfh_action} " . $e->getMessage());

            return $response->withJson(['success' => false, 'message' => 'Internal server error'], 500);
        }
    })->add($accessMiddleware)->add($jwtMiddleware);
}
