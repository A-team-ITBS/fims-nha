<?php
// __BASE__/app/routes/or_si_registry.php
// Backs app/pages/or-si-registry-page.php — see app/services/OrSiRegistryService.php.
namespace PHPMaker2024\FIMS;

$app->get('/or-si-registry/series', function ($request, $response) {
    $service = new Service\OrSiRegistryService();
    return $response->withHeader('Content-Type', 'application/json')->write($service->getSeriesList($request->getQueryParams()));
})->add($accessMiddleware)->add($jwtMiddleware);

$app->post('/or-si-registry/series/save', function ($request, $response) {
    $service = new Service\OrSiRegistryService();
    $data = $request->getParsedBody() ?: [];
    return $response->withHeader('Content-Type', 'application/json')->write($service->saveSeries($data, (int) $request->getAttribute('user_id')));
})->add($accessMiddleware)->add($jwtMiddleware);

$app->post('/or-si-registry/series/save-batch', function ($request, $response) {
    $service = new Service\OrSiRegistryService();
    $body = $request->getParsedBody() ?: [];
    $items = is_array($body['items'] ?? null) ? $body['items'] : [];
    return $response->withHeader('Content-Type', 'application/json')->write($service->saveSeriesBatch($items, (int) $request->getAttribute('user_id')));
})->add($accessMiddleware)->add($jwtMiddleware);
