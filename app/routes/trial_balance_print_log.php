<?php

namespace PHPMaker2024\FIMS;

use PHPMaker2024\FIMS\Service\BalanceSheetPrintLogService;

// Trial Balance print audit trail — same design as the Balance Sheet's, reusing the generic
// BalanceSheetPrintLogService (fims.report_print_log is report-type-aware). report_type is forced to 'TB'
// here so these prints stay separate from the other statements. The TB's accounting-cycle stage
// (preclosing | adjusted | postclosing | worksheet) is stored in the log's view_mode column.
//   POST /trial-balance/print-log             record a print
//   GET  /trial-balance/print-log             the history grid
//   GET  /trial-balance/print-log/{id}        one log + its snapshot
//   POST /trial-balance/print-log/{id}/verify compare a fresh snapshot against the stored one
$TrialBalancePrintLogService = new BalanceSheetPrintLogService();

$app->post('/trial-balance/print-log', function ($request, $response, $args) use ($TrialBalancePrintLogService) {
    try {
        $body = $request->getParsedBody();
        if (!is_array($body) || !$body) {
            $body = json_decode((string) $request->getBody(), true) ?: [];
        }
        $body['report_type'] = 'TB';
        $ip = $request->getServerParams()['REMOTE_ADDR'] ?? null;
        $result = $TrialBalancePrintLogService->record($body, (int) $request->getAttribute('user_id'), $ip);

        return $response->withJson($result, $result['httpCode'] ?? ($result['success'] ? 200 : 400));
    } catch (\Throwable $e) {
        LogError('POST /trial-balance/print-log ' . $e->getMessage());

        return $response->withJson(['success' => false, 'message' => 'Internal server error'], 500);
    }
})->add($accessMiddleware)->add($jwtMiddleware);

$app->get('/trial-balance/print-log', function ($request, $response, $args) use ($TrialBalancePrintLogService) {
    try {
        $filters = $request->getQueryParams();
        $filters['report_type'] = 'TB';
        $result = $TrialBalancePrintLogService->fetchAll($filters);

        return $response->withJson($result, $result['success'] ? 200 : 400);
    } catch (\Throwable $e) {
        LogError('GET /trial-balance/print-log ' . $e->getMessage());

        return $response->withJson(['success' => false, 'message' => 'Internal server error'], 500);
    }
})->add($accessMiddleware)->add($jwtMiddleware);

$app->get('/trial-balance/print-log/{id:[0-9]+}', function ($request, $response, $args) use ($TrialBalancePrintLogService) {
    try {
        $result = $TrialBalancePrintLogService->get((int) $args['id']);

        return $response->withJson($result, $result['httpCode'] ?? ($result['success'] ? 200 : 400));
    } catch (\Throwable $e) {
        LogError('GET /trial-balance/print-log/{id} ' . $e->getMessage());

        return $response->withJson(['success' => false, 'message' => 'Internal server error'], 500);
    }
})->add($accessMiddleware)->add($jwtMiddleware);

$app->post('/trial-balance/print-log/{id:[0-9]+}/verify', function ($request, $response, $args) use ($TrialBalancePrintLogService) {
    try {
        $body = $request->getParsedBody();
        if (!is_array($body) || !$body) {
            $body = json_decode((string) $request->getBody(), true) ?: [];
        }
        $snapshot = is_array($body['snapshot'] ?? null) ? $body['snapshot'] : [];
        $result = $TrialBalancePrintLogService->verify((int) $args['id'], $snapshot);

        return $response->withJson($result, $result['httpCode'] ?? ($result['success'] ? 200 : 400));
    } catch (\Throwable $e) {
        LogError('POST /trial-balance/print-log/{id}/verify ' . $e->getMessage());

        return $response->withJson(['success' => false, 'message' => 'Internal server error'], 500);
    }
})->add($accessMiddleware)->add($jwtMiddleware);
