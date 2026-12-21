<?php
namespace PHPMaker2024\FIMS;

$interestsService = new \PHPMaker2024\FIMS\Service\InterestsService();

$app->get('/interests/lookups/bank-accounts', function ($request, $response) use ($interestsService) {
    return $response->withJson($interestsService->getBankAccounts());
})->add($jwtMiddleware);

$app->get('/interests/lookups/fund-sources', function ($request, $response) use ($interestsService) {
    return $response->withJson($interestsService->getFundSources());
})->add($jwtMiddleware);

$app->get('/interests/lookups/fiscal-years', function ($request, $response) use ($interestsService) {
    return $response->withJson($interestsService->getFiscalYears());
})->add($jwtMiddleware);

$app->get('/interests/lookups/investments', function ($request, $response) use ($interestsService) {
    return $response->withJson($interestsService->getInvestments());
})->add($jwtMiddleware);

$app->get('/interests/kpis', function ($request, $response) use ($interestsService) {
    return $response->withJson($interestsService->getKpis($request->getQueryParams()));
})->add($jwtMiddleware);

$app->get('/interests/ledger', function ($request, $response) use ($interestsService) {
    return $response->withJson($interestsService->getInterestLedger($request->getQueryParams()));
})->add($jwtMiddleware);

$app->get('/interests/summary-by-fund-source', function ($request, $response) use ($interestsService) {
    return $response->withJson($interestsService->getSummaryByFundSource($request->getQueryParams()));
})->add($jwtMiddleware);

$app->get('/interests/{id}', function ($request, $response, $args) use ($interestsService) {
    return $response->withJson($interestsService->getInterestById((int)$args['id']));
})->add($jwtMiddleware);

$app->post('/interests', function ($request, $response) use ($interestsService) {
    return $response->withJson($interestsService->saveInterest((array)$request->getParsedBody()));
})->add($jwtMiddleware);

$app->put('/interests/{id}', function ($request, $response, $args) use ($interestsService) {
    return $response->withJson($interestsService->updateInterest((int)$args['id'], (array)$request->getParsedBody()));
})->add($jwtMiddleware);
