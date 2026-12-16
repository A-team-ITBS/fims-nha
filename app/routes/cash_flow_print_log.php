<?php

namespace PHPMaker2024\FIMS;

use PHPMaker2024\FIMS\Service\BalanceSheetPrintLogService;

// Statement of Cash Flows print audit trail — same design as the Balance Sheet's, reusing the generic
// BalanceSheetPrintLogService (fims.report_print_log is report-type-aware). report_type is forced to 'CF'
// here so these prints stay separate from the other statements.
//   POST /cash-flow/print-log             record a print
//   GET  /cash-flow/print-log             the history grid
//   GET  /cash-flow/print-log/{id}        one log + its snapshot
//   POST /cash-flow/print-log/{id}/verify compare a fresh snapshot against the stored one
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
