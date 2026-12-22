<?php

namespace PHPMaker2024\FIMS;

use PHPMaker2024\FIMS\Service\BalanceSheetPrintLogService;

// FAR 1-A / 3 / 4 / 5 print audit trail — same design as FAR 1's (far1_print_log.php) and the Trial Balance's, reusing the generic
// BalanceSheetPrintLogService (fims.report_print_log is report-type-aware). report_type is forced per report so these prints stay
// separate from each other. The quarter ('q1'..'q4') or month ('m01'..'m12') the report was run for is stored in the log's view_mode
// column; FAR 3's as-of date in period_to.
//   POST /{report}/print-log             record a print
//   GET  /{report}/print-log             the history grid
//   GET  /{report}/print-log/{id}        one log + its snapshot
//   POST /{report}/print-log/{id}/verify compare a fresh snapshot against the stored one
// {report} = far1a | far3 | far4 | far5
$FarPrintLogService = new BalanceSheetPrintLogService();

$farPrintLogs = ['far1a' => 'FAR1A', 'far3' => 'FAR3', 'far4' => 'FAR4', 'far5' => 'FAR5'];

foreach ($farPrintLogs as $path => $reportType) {
    $app->post('/' . $path . '/print-log', function ($request, $response, $args) use ($FarPrintLogService, $reportType, $path) {
        try {
            $body = $request->getParsedBody();
            if (!is_array($body) || !$body) {
                $body = json_decode((string) $request->getBody(), true) ?: [];
            }
            $body['report_type'] = $reportType;
            $ip = $request->getServerParams()['REMOTE_ADDR'] ?? null;
            $result = $FarPrintLogService->record($body, (int) $request->getAttribute('user_id'), $ip);

            return $response->withJson($result, $result['httpCode'] ?? ($result['success'] ? 200 : 400));
        } catch (\Throwable $e) {
            LogError("POST /{$path}/print-log " . $e->getMessage());

            return $response->withJson(['success' => false, 'message' => 'Internal server error'], 500);
        }
    })->add($accessMiddleware)->add($jwtMiddleware);

    $app->get('/' . $path . '/print-log', function ($request, $response, $args) use ($FarPrintLogService, $reportType, $path) {
        try {
            $filters = $request->getQueryParams();
            $filters['report_type'] = $reportType;
            $result = $FarPrintLogService->fetchAll($filters);

            return $response->withJson($result, $result['success'] ? 200 : 400);
        } catch (\Throwable $e) {
            LogError("GET /{$path}/print-log " . $e->getMessage());

            return $response->withJson(['success' => false, 'message' => 'Internal server error'], 500);
        }
    })->add($accessMiddleware)->add($jwtMiddleware);

    $app->get('/' . $path . '/print-log/{id:[0-9]+}', function ($request, $response, $args) use ($FarPrintLogService, $reportType, $path) {
        try {
            $result = $FarPrintLogService->get((int) $args['id']);
            // a log of another report is not served through this report's URL
            if (($result['success'] ?? false) && ($result['data']['report_type'] ?? '') !== $reportType) {
                $result = ['success' => false, 'message' => 'Print log not found.', 'httpCode' => 404];
            }

            return $response->withJson($result, $result['httpCode'] ?? ($result['success'] ? 200 : 400));
        } catch (\Throwable $e) {
            LogError("GET /{$path}/print-log/{id} " . $e->getMessage());

            return $response->withJson(['success' => false, 'message' => 'Internal server error'], 500);
        }
    })->add($accessMiddleware)->add($jwtMiddleware);

    $app->post('/' . $path . '/print-log/{id:[0-9]+}/verify', function ($request, $response, $args) use ($FarPrintLogService, $path) {
        try {
            $body = $request->getParsedBody();
            if (!is_array($body) || !$body) {
                $body = json_decode((string) $request->getBody(), true) ?: [];
            }
            $snapshot = is_array($body['snapshot'] ?? null) ? $body['snapshot'] : [];
            $result = $FarPrintLogService->verify((int) $args['id'], $snapshot);

            return $response->withJson($result, $result['httpCode'] ?? ($result['success'] ? 200 : 400));
        } catch (\Throwable $e) {
            LogError("POST /{$path}/print-log/{id}/verify " . $e->getMessage());

            return $response->withJson(['success' => false, 'message' => 'Internal server error'], 500);
        }
    })->add($accessMiddleware)->add($jwtMiddleware);
}
