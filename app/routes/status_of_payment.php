<?php

namespace PHPMaker2024\FIMS;

use PHPMaker2024\FIMS\Service\StatusOfPaymentService;

// Status of Payment on Contracts — read-only, mirrors app/routes/scbaa.php.
// See StatusOfPaymentService.php for how each figure is derived.
$StatusOfPaymentService = new StatusOfPaymentService();

// GET /status_of_payment/contracts — list of contracts for the picker
$app->get('/status_of_payment/contracts', function ($request, $response, $args) use ($StatusOfPaymentService) {
    try {
        $result = $StatusOfPaymentService->fetchContracts();

        return $response->withJson($result, $result['success'] ? 200 : 500);
    } catch (\Exception $e) {
        LogError('GET /status_of_payment/contracts ' . $e->getMessage());

        return $response->withJson(['success' => false, 'message' => 'Internal server error'], 500);
    }
})->add($accessMiddleware)->add($jwtMiddleware);

// GET /status_of_payment?contract_id=1
$app->get('/status_of_payment', function ($request, $response, $args) use ($StatusOfPaymentService) {
    try {
        $params = $request->getQueryParams();
        if (empty($params['contract_id'])) {
            return $response->withJson(['success' => false, 'message' => 'contract_id is required'], 400);
        }
        $result = $StatusOfPaymentService->fetchStatusOfPayment((int) $params['contract_id']);

        return $response->withJson($result, $result['success'] ? 200 : 500);
    } catch (\Exception $e) {
        LogError('GET /status_of_payment ' . $e->getMessage());

        return $response->withJson(['success' => false, 'message' => 'Internal server error'], 500);
    }
})->add($accessMiddleware)->add($jwtMiddleware);
