<?php

namespace PHPMaker2024\FIMS;

use PHPMaker2024\FIMS\Service\BalanceSheetPrintLogService;

// Statement of Changes in Net Assets/Equity print audit trail — same design as the Balance Sheet's,
// reusing the generic BalanceSheetPrintLogService (fims.report_print_log is report-type-aware).
// report_type is forced to 'SC' here so these prints stay separate from the other statements.
//   POST /statement-of-changes/print-log             record a print
//   GET  /statement-of-changes/print-log             the history grid
//   GET  /statement-of-changes/print-log/{id}        one log + its snapshot
//   POST /statement-of-changes/print-log/{id}/verify compare a fresh snapshot against the stored one
$StatementOfChangesPrintLogService = new BalanceSheetPrintLogService();

$app->post('/statement-of-changes/print-log', function ($request, $response, $args) use ($StatementOfChangesPrintLogService) {
    try {
        $body = $request->getParsedBody();
        if (!is_array($body) || !$body) {
            $body = json_decode((string) $request->getBody(), true) ?: [];
        }
        $body['report_type'] = 'SC';
        $ip = $request->getServerParams()['REMOTE_ADDR'] ?? null;
        $result = $StatementOfChangesPrintLogService->record($body, (int) $request->getAttribute('user_id'), $ip);

        return $response->withJson($result, $result['httpCode'] ?? ($result['success'] ? 200 : 400));
    } catch (\Throwable $e) {
        LogError('POST /statement-of-changes/print-log ' . $e->getMessage());

        return $response->withJson(['success' => false, 'message' => 'Internal server error'], 500);
    }
})->add($accessMiddleware)->add($jwtMiddleware);

$app->get('/statement-of-changes/print-log', function ($request, $response, $args) use ($StatementOfChangesPrintLogService) {
    try {
        $filters = $request->getQueryParams();
        $filters['report_type'] = 'SC';
        $result = $StatementOfChangesPrintLogService->fetchAll($filters);

        return $response->withJson($result, $result['success'] ? 200 : 400);
    } catch (\Throwable $e) {
        LogError('GET /statement-of-changes/print-log ' . $e->getMessage());

        return $response->withJson(['success' => false, 'message' => 'Internal server error'], 500);
    }
})->add($accessMiddleware)->add($jwtMiddleware);

$app->get('/statement-of-changes/print-log/{id:[0-9]+}', function ($request, $response, $args) use ($StatementOfChangesPrintLogService) {
    try {
        $result = $StatementOfChangesPrintLogService->get((int) $args['id']);

        return $response->withJson($result, $result['httpCode'] ?? ($result['success'] ? 200 : 400));
    } catch (\Throwable $e) {
        LogError('GET /statement-of-changes/print-log/{id} ' . $e->getMessage());

        return $response->withJson(['success' => false, 'message' => 'Internal server error'], 500);
    }
})->add($accessMiddleware)->add($jwtMiddleware);

$app->post('/statement-of-changes/print-log/{id:[0-9]+}/verify', function ($request, $response, $args) use ($StatementOfChangesPrintLogService) {
    try {
        $body = $request->getParsedBody();
        if (!is_array($body) || !$body) {
            $body = json_decode((string) $request->getBody(), true) ?: [];
        }
        $snapshot = is_array($body['snapshot'] ?? null) ? $body['snapshot'] : [];
        $result = $StatementOfChangesPrintLogService->verify((int) $args['id'], $snapshot);

        return $response->withJson($result, $result['httpCode'] ?? ($result['success'] ? 200 : 400));
    } catch (\Throwable $e) {
        LogError('POST /statement-of-changes/print-log/{id}/verify ' . $e->getMessage());

        return $response->withJson(['success' => false, 'message' => 'Internal server error'], 500);
    }
})->add($accessMiddleware)->add($jwtMiddleware);
