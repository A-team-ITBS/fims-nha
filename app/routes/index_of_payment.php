<?php

namespace PHPMaker2024\FIMS;

use PHPMaker2024\FIMS\Service\IndexOfPaymentService;

// Index of Payment (utilities) — read-only, mirrors app/routes/status_of_payment.php.
// See IndexOfPaymentService.php for how each figure is derived.
$IndexOfPaymentService = new IndexOfPaymentService();

// GET /index_of_payment/accounts — list of utility accounts for the picker
$app->get('/index_of_payment/accounts', function ($request, $response, $args) use ($IndexOfPaymentService) {
    try {
        $result = $IndexOfPaymentService->fetchUtilityAccounts();

        return $response->withJson($result, $result['success'] ? 200 : 500);
    } catch (\Exception $e) {
        LogError('GET /index_of_payment/accounts ' . $e->getMessage());

        return $response->withJson(['success' => false, 'message' => 'Internal server error'], 500);
    }
})->add($accessMiddleware)->add($jwtMiddleware);

// GET /index_of_payment?utility_account_id=1
$app->get('/index_of_payment', function ($request, $response, $args) use ($IndexOfPaymentService) {
    try {
        $params = $request->getQueryParams();
        if (empty($params['utility_account_id'])) {
            return $response->withJson(['success' => false, 'message' => 'utility_account_id is required'], 400);
        }
        $result = $IndexOfPaymentService->fetchIndexOfPayment((int) $params['utility_account_id']);

        return $response->withJson($result, $result['success'] ? 200 : 500);
    } catch (\Exception $e) {
        LogError('GET /index_of_payment ' . $e->getMessage());

        return $response->withJson(['success' => false, 'message' => 'Internal server error'], 500);
    }
})->add($accessMiddleware)->add($jwtMiddleware);
