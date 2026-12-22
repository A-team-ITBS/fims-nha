<?php

namespace PHPMaker2024\FIMS;

use PHPMaker2024\FIMS\Service\BalanceSheetPrintLogService;

// Income Statement print audit trail — same design as the Balance Sheet's, reusing the generic
// BalanceSheetPrintLogService (fims.report_print_log is report-type-aware). report_type is forced to
// 'IS' here so the Income Statement's prints stay separate from the Balance Sheet's.
// Every print starts a DRAFT -> PREPARED -> REVIEWED -> CERTIFIED workflow (same shape as Trial
// Balance's / Balance Sheet's / Bank Reconciliation's; who may act at each step is
// settings_status.next_actors, status_for = 'report_print_log'). Only CERTIFIED counts as approved —
// the grid defaults to showing just that.
//   POST /income-statement/print-log               record a print (starts at DRAFT) (income-statement-page.php, on Print/Download)
//   GET  /income-statement/print-log               the history grid (?approval=approved|pending|all, default approved)
//   GET  /income-statement/print-log/{id}           one log + its snapshot + workflow state (View printed copy)
//   POST /income-statement/print-log/{id}/verify    compare a fresh snapshot against the stored one (Check for changes)
//   POST /income-statement/print-log/{id}/prepare   DRAFT -> PREPARED
//   POST /income-statement/print-log/{id}/review    PREPARED -> REVIEWED
//   POST /income-statement/print-log/{id}/certify   REVIEWED -> CERTIFIED (= approved)
//   POST /income-statement/print-log/{id}/return    back to DRAFT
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
        $filters['approval'] = (string) ($filters['approval'] ?? 'approved');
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

foreach (['prepare', 'review', 'certify', 'return'] as $ish_action) {
    $app->post("/income-statement/print-log/{id:[0-9]+}/{$ish_action}", function ($request, $response, $args) use ($IncomeStatementPrintLogService, $ish_action) {
        try {
            $result = $IncomeStatementPrintLogService->workflow((int) $args['id'], $ish_action, (int) $request->getAttribute('user_id'));

            return $response->withJson($result, $result['httpCode'] ?? ($result['success'] ? 200 : 400));
        } catch (\Throwable $e) {
            LogError("POST /income-statement/print-log/{id}/{$ish_action} " . $e->getMessage());

            return $response->withJson(['success' => false, 'message' => 'Internal server error'], 500);
        }
    })->add($accessMiddleware)->add($jwtMiddleware);
}
