<?php

namespace PHPMaker2024\FIMS;

use PHPMaker2024\FIMS\Service\BalanceSheetPrintLogService;

// Income Statement print audit trail — same design as the Balance Sheet's, reusing the generic
// BalanceSheetPrintLogService (fims.report_print_log is report-type-aware). report_type is forced to
// 'IS' here so the Income Statement's prints stay separate from the Balance Sheet's.
//   POST /income-statement/print-log             record a print           (income-statement-page.php, on Print/Download)
//   GET  /income-statement/print-log             the history grid         (income-statement-print-history-page.php)
//   GET  /income-statement/print-log/{id}        one log + its snapshot   (View printed copy)
//   POST /income-statement/print-log/{id}/verify compare a fresh snapshot against the stored one (Check for changes)
$IncomeStatementPrintLogService = new BalanceSheetPrintLogService();

$app->post('/income-statement/print-log', function ($request, $response, $args) use ($IncomeStatementPrintLogService) {
    try {
        $body = $request->getParsedBody();
        if (!is_array($body) || !$body) {
            $body = json_decode((string) $request->getBody(), true) ?: [];
        }
        $body['report_type'] = 'IS';   // keep IS prints separate from BS, regardless of what the client sends
        $ip = $request->getServerParams()['REMOTE_ADDR'] ?? null;
        $result = $IncomeStatementPrintLogService->record($body, (int) $request->getAttribute('user_id'), $ip);

        return $response->withJson($result, $result['httpCode'] ?? ($result['success'] ? 200 : 400));
    } catch (\Throwable $e) {
        LogError('POST /income-statement/print-log ' . $e->getMessage());

        return $response->withJson(['success' => false, 'message' => 'Internal server error'], 500);
    }
})->add($accessMiddleware)->add($jwtMiddleware);

$app->get('/income-statement/print-log', function ($request, $response, $args) use ($IncomeStatementPrintLogService) {
    try {
        $filters = $request->getQueryParams();
        $filters['report_type'] = 'IS';
        $result = $IncomeStatementPrintLogService->fetchAll($filters);

        return $response->withJson($result, $result['success'] ? 200 : 400);
    } catch (\Throwable $e) {
        LogError('GET /income-statement/print-log ' . $e->getMessage());

        return $response->withJson(['success' => false, 'message' => 'Internal server error'], 500);
    }
})->add($accessMiddleware)->add($jwtMiddleware);

$app->get('/income-statement/print-log/{id:[0-9]+}', function ($request, $response, $args) use ($IncomeStatementPrintLogService) {
    try {
        $result = $IncomeStatementPrintLogService->get((int) $args['id']);

        return $response->withJson($result, $result['httpCode'] ?? ($result['success'] ? 200 : 400));
    } catch (\Throwable $e) {
        LogError('GET /income-statement/print-log/{id} ' . $e->getMessage());

        return $response->withJson(['success' => false, 'message' => 'Internal server error'], 500);
    }
})->add($accessMiddleware)->add($jwtMiddleware);

$app->post('/income-statement/print-log/{id:[0-9]+}/verify', function ($request, $response, $args) use ($IncomeStatementPrintLogService) {
    try {
        $body = $request->getParsedBody();
        if (!is_array($body) || !$body) {
            $body = json_decode((string) $request->getBody(), true) ?: [];
        }
        $snapshot = is_array($body['snapshot'] ?? null) ? $body['snapshot'] : [];
        $result = $IncomeStatementPrintLogService->verify((int) $args['id'], $snapshot);

        return $response->withJson($result, $result['httpCode'] ?? ($result['success'] ? 200 : 400));
    } catch (\Throwable $e) {
        LogError('POST /income-statement/print-log/{id}/verify ' . $e->getMessage());

        return $response->withJson(['success' => false, 'message' => 'Internal server error'], 500);
    }
})->add($accessMiddleware)->add($jwtMiddleware);
