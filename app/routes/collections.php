<?php
// __BASE__/app/routes/collections.php
// Backs app/pages/collections-page.php — see app/services/CollectionsService.php.
namespace PHPMaker2024\FIMS;

// Static routes must stay registered before the GET /{id} catch-all below —
// FastRoute errors ("shadowed by previously defined variable route") if a
// static route at the same path depth is registered after a dynamic one
// (same gotcha documented in app/routes/check-processing.php and
// app/routes/bank-management.php).
$app->get("/collections/list", function ($request, $response) {
    $service = new Service\CollectionsService();
    return $response->withHeader('Content-Type', 'application/json')->write($service->getList($request->getQueryParams()));
});

// Collections/Deposits tabs — every line flattened across every report,
// with its parent report's own date/region/office context (see
// CollectionsService::getCollectionsList()/getDepositsList()'s own
// comments). Read-only; editing still happens via the parent report's
// Register/Edit modal.
$app->get("/collections/collections-list", function ($request, $response) {
    $service = new Service\CollectionsService();
    return $response->withHeader('Content-Type', 'application/json')->write($service->getCollectionsList($request->getQueryParams()));
});

$app->get("/collections/deposits-list", function ($request, $response) {
    $service = new Service\CollectionsService();
    return $response->withHeader('Content-Type', 'application/json')->write($service->getDepositsList($request->getQueryParams()));
});

$app->get("/collections/undeposited-summary", function ($request, $response) {
    $service = new Service\CollectionsService();
    return $response->withHeader('Content-Type', 'application/json')->write($service->getUndepositedSummary($request->getQueryParams()['rc_id'] ?? ''));
});

// Monthly Collections summary — one row per Region/Office per calendar month (collection_reports'
// own total_collections/total_deposits columns, aggregated — see CollectionsService::getMonthlySummary()).
$app->get("/collections/monthly-summary", function ($request, $response) {
    $service = new Service\CollectionsService();
    return $response->withHeader('Content-Type', 'application/json')->write($service->getMonthlySummary($request->getQueryParams()));
});

$app->get("/collections/lookup/responsibility-centers", function ($request, $response) {
    $service = new Service\CollectionsService();
    return $response->withHeader('Content-Type', 'application/json')->write($service->getResponsibilityCenters());
});

// The logged-in user's own Region/Office — pre-fills the Register Collection & Deposit
// modal's Region select so picking your own region every time isn't necessary.
$app->get("/collections/my-rc", function ($request, $response) {
    $service = new Service\CollectionsService();
    return $response->withHeader('Content-Type', 'application/json')->write($service->getCurrentUserRc((int) ($request->getAttribute('user_id') ?: CurrentUserID())));
});

$app->get("/collections/lookup/gl-accounts", function ($request, $response) {
    $service = new Service\CollectionsService();
    $showAll = !empty($request->getQueryParams()['all']);
    return $response->withHeader('Content-Type', 'application/json')->write($service->getGlAccounts($showAll));
});

$app->get("/collections/lookup/bank-accounts", function ($request, $response) {
    $service = new Service\CollectionsService();
    return $response->withHeader('Content-Type', 'application/json')->write($service->getBankAccounts());
});

$app->get("/collections/{id}/jev-prefill/{leg}", function ($request, $response, $args) {
    $service = new Service\CollectionsService();
    $result  = $service->proformaJev((int) $args['id'], (string) $args['leg']);
    return $response->withJson($result, $result['httpCode'] ?? ($result['success'] ? 200 : 400));
});

$app->post("/collections/{id}/jev-prefill/{leg}", function ($request, $response, $args) {
    $data = $request->getParsedBody() ?: [];
    $service = new Service\CollectionsService();
    $result  = $service->submitJev((int) $args['id'], (string) $args['leg'], $data, (int) CurrentUserID());
    return $response->withJson($result, $result['httpCode'] ?? ($result['success'] ? 200 : 400));
});

$app->post("/collections/store", function ($request, $response) {
    $data = $request->getParsedBody();
    $service = new Service\CollectionsService();
    return $response->withHeader('Content-Type', 'application/json')->write($service->store($data));
});

$app->get("/collections/{id}", function ($request, $response, $args) {
    $service = new Service\CollectionsService();
    return $response->withHeader('Content-Type', 'application/json')->write($service->getReport($args['id']));
});

$app->post("/collections/{id}/update", function ($request, $response, $args) {
    $data = $request->getParsedBody();
    $service = new Service\CollectionsService();
    return $response->withHeader('Content-Type', 'application/json')->write($service->update($args['id'], $data));
});

$app->post("/collections/{id}/delete", function ($request, $response, $args) {
    $service = new Service\CollectionsService();
    return $response->withHeader('Content-Type', 'application/json')->write($service->delete($args['id']));
});
