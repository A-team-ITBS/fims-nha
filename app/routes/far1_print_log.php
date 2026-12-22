<?php

namespace PHPMaker2024\FIMS;

use PHPMaker2024\FIMS\Service\BalanceSheetPrintLogService;

// FAR 1 print audit trail — same design as the Trial Balance's, reusing the generic
// BalanceSheetPrintLogService (fims.report_print_log is report-type-aware). report_type is forced to 'FAR1'
// here so these prints stay separate from the other reports. The FAR 1 quarter ('q1'..'q4') is stored in the
// log's view_mode column.
//   POST /far1/print-log             record a print
//   GET  /far1/print-log             the history grid
//   GET  /far1/print-log/{id}        one log + its snapshot
//   POST /far1/print-log/{id}/verify compare a fresh snapshot against the stored one
$Far1PrintLogService = new BalanceSheetPrintLogService();

$app->post('/far1/print-log', function ($request, $response, $args) use ($Far1PrintLogService) {
    try {
        $body = $request->getParsedBody();
        if (!is_array($body) || !$body) {
            $body = json_decode((string) $request->getBody(), true) ?: [];
        }
        $body['report_type'] = 'FAR1';
        $ip = $request->getServerParams()['REMOTE_ADDR'] ?? null;
        $result = $Far1PrintLogService->record($body, (int) $request->getAttribute('user_id'), $ip);

        return $response->withJson($result, $result['httpCode'] ?? ($result['success'] ? 200 : 400));
    } catch (\Throwable $e) {
        LogError('POST /far1/print-log ' . $e->getMessage());

        return $response->withJson(['success' => false, 'message' => 'Internal server error'], 500);
    }
})->add($accessMiddleware)->add($jwtMiddleware);

$app->get('/far1/print-log', function ($request, $response, $args) use ($Far1PrintLogService) {
    try {
        $filters = $request->getQueryParams();
        $filters['report_type'] = 'FAR1';
        $result = $Far1PrintLogService->fetchAll($filters);

        return $response->withJson($result, $result['success'] ? 200 : 400);
    } catch (\Throwable $e) {
        LogError('GET /far1/print-log ' . $e->getMessage());

        return $response->withJson(['success' => false, 'message' => 'Internal server error'], 500);
    }
})->add($accessMiddleware)->add($jwtMiddleware);

$app->get('/far1/print-log/{id:[0-9]+}', function ($request, $response, $args) use ($Far1PrintLogService) {
    try {
        $result = $Far1PrintLogService->get((int) $args['id']);

        return $response->withJson($result, $result['httpCode'] ?? ($result['success'] ? 200 : 400));
    } catch (\Throwable $e) {
        LogError('GET /far1/print-log/{id} ' . $e->getMessage());

        return $response->withJson(['success' => false, 'message' => 'Internal server error'], 500);
    }
})->add($accessMiddleware)->add($jwtMiddleware);

$app->post('/far1/print-log/{id:[0-9]+}/verify', function ($request, $response, $args) use ($Far1PrintLogService) {
    try {
        $body = $request->getParsedBody();
        if (!is_array($body) || !$body) {
            $body = json_decode((string) $request->getBody(), true) ?: [];
        }
        $snapshot = is_array($body['snapshot'] ?? null) ? $body['snapshot'] : [];
        $result = $Far1PrintLogService->verify((int) $args['id'], $snapshot);

        return $response->withJson($result, $result['httpCode'] ?? ($result['success'] ? 200 : 400));
    } catch (\Throwable $e) {
        LogError('POST /far1/print-log/{id}/verify ' . $e->getMessage());

        return $response->withJson(['success' => false, 'message' => 'Internal server error'], 500);
    }
})->add($accessMiddleware)->add($jwtMiddleware);
