<?php
namespace PHPMaker2024\FIMS;

$investmentsService = new \PHPMaker2024\FIMS\Service\InvestmentsService();

// ── Lookups ───────────────────────────────────────────────────────────────────
$app->get('/investments/lookups/bank-accounts', function ($req, $res) use ($investmentsService) {
    return $res->withJson($investmentsService->getBankAccounts());
})->add($jwtMiddleware);

$app->get('/investments/lookups/fund-sources', function ($req, $res) use ($investmentsService) {
    return $res->withJson($investmentsService->getFundSources());
})->add($jwtMiddleware);

$app->get('/investments/lookups/fiscal-years', function ($req, $res) use ($investmentsService) {
    return $res->withJson($investmentsService->getFiscalYears());
})->add($jwtMiddleware);

$app->get('/investments/lookups/next-ref', function ($req, $res) use ($investmentsService) {
    return $res->withJson($investmentsService->getNextReferenceNo($req->getQueryParams()));
})->add($jwtMiddleware);

// ── Dashboard ─────────────────────────────────────────────────────────────────
$app->get('/investments/dashboard-kpis', function ($req, $res) use ($investmentsService) {
    return $res->withJson($investmentsService->getDashboardKpis($req->getQueryParams()));
})->add($jwtMiddleware);

$app->get('/investments/cash-flow-chart', function ($req, $res) use ($investmentsService) {
    return $res->withJson($investmentsService->getCashFlowChart($req->getQueryParams()));
})->add($jwtMiddleware);

$app->get('/investments/fund-distribution-chart', function ($req, $res) use ($investmentsService) {
    return $res->withJson($investmentsService->getFundDistributionChart($req->getQueryParams()));
})->add($jwtMiddleware);

$app->get('/investments/bank-distribution-chart', function ($req, $res) use ($investmentsService) {
    return $res->withJson($investmentsService->getBankDistributionChart($req->getQueryParams()));
})->add($jwtMiddleware);

$app->get('/investments/recent-activities', function ($req, $res) use ($investmentsService) {
    return $res->withJson($investmentsService->getRecentActivities($req->getQueryParams()));
})->add($jwtMiddleware);

$app->get('/investments/schedule', function ($req, $res) use ($investmentsService) {
    return $res->withJson($investmentsService->getScheduleOfInvestments($req->getQueryParams()));
})->add($jwtMiddleware);

// ── Placement Processing ──────────────────────────────────────────────────────
$app->get('/investments/placement-kpis', function ($req, $res) use ($investmentsService) {
    return $res->withJson($investmentsService->getPlacementKpis());
})->add($jwtMiddleware);

$app->get('/investments/placement-requests', function ($req, $res) use ($investmentsService) {
    return $res->withJson($investmentsService->getPlacementRequests($req->getQueryParams()));
})->add($jwtMiddleware);

$app->patch('/investments/{id}/placement-status', function ($req, $res, $args) use ($investmentsService) {
    return $res->withJson($investmentsService->updatePlacementStatus((int)$args['id'], (array)$req->getParsedBody()));
})->add($jwtMiddleware);

// ── Interest Tracking ─────────────────────────────────────────────────────────
$app->get('/investments/interest-kpis', function ($req, $res) use ($investmentsService) {
    return $res->withJson($investmentsService->getInterestKpis());
})->add($jwtMiddleware);

$app->get('/investments/interest-queue', function ($req, $res) use ($investmentsService) {
    return $res->withJson($investmentsService->getInterestValidationQueue($req->getQueryParams()));
})->add($jwtMiddleware);

$app->get('/investments/interest-log', function ($req, $res) use ($investmentsService) {
    return $res->withJson($investmentsService->getInterestLog($req->getQueryParams()));
})->add($jwtMiddleware);

$app->post('/investments/interest-log', function ($req, $res) use ($investmentsService) {
    return $res->withJson($investmentsService->logInterestTransaction((array)$req->getParsedBody()));
})->add($jwtMiddleware);

$app->patch('/investments/interest-log/{id}/validate', function ($req, $res, $args) use ($investmentsService) {
    $b = (array)$req->getParsedBody();
    return $res->withJson($investmentsService->validateInterestTransaction((int)$args['id'], $b['validation_status'] ?? 'VALIDATED'));
})->add($jwtMiddleware);

// ── Maturity Monitoring ───────────────────────────────────────────────────────
$app->get('/investments/maturity-kpis', function ($req, $res) use ($investmentsService) {
    return $res->withJson($investmentsService->getMaturityKpis());
})->add($jwtMiddleware);

$app->get('/investments/upcoming-maturities', function ($req, $res) use ($investmentsService) {
    return $res->withJson($investmentsService->getUpcomingMaturities($req->getQueryParams()));
})->add($jwtMiddleware);

$app->get('/investments/recently-matured', function ($req, $res) use ($investmentsService) {
    return $res->withJson($investmentsService->getRecentlyMatured($req->getQueryParams()));
})->add($jwtMiddleware);

$app->patch('/investments/{id}/maturity-decision', function ($req, $res, $args) use ($investmentsService) {
    return $res->withJson($investmentsService->saveMaturityDecision((int)$args['id'], (array)$req->getParsedBody()));
})->add($jwtMiddleware);

// ── Forecast ──────────────────────────────────────────────────────────────────
$app->get('/investments/forecast-kpis', function ($req, $res) use ($investmentsService) {
    return $res->withJson($investmentsService->getForecastKpis($req->getQueryParams()));
})->add($jwtMiddleware);

$app->get('/investments/forecast-analysis', function ($req, $res) use ($investmentsService) {
    return $res->withJson($investmentsService->getForecastAnalysis($req->getQueryParams()));
})->add($jwtMiddleware);

$app->get('/investments/forecast-timeseries', function ($req, $res) use ($investmentsService) {
    return $res->withJson($investmentsService->getForecastTimeSeries($req->getQueryParams()));
})->add($jwtMiddleware);

$app->get('/investments/forecast-flow-weekly', function ($req, $res) use ($investmentsService) {
    return $res->withJson($investmentsService->getForecastFlowWeekly($req->getQueryParams()));
})->add($jwtMiddleware);

$app->get('/investments/forecast-stats', function ($req, $res) use ($investmentsService) {
    return $res->withJson($investmentsService->getForecastDescriptiveStats($req->getQueryParams()));
})->add($jwtMiddleware);

// ── Reports ───────────────────────────────────────────────────────────────────
$app->get('/investments/report-kpis', function ($req, $res) use ($investmentsService) {
    return $res->withJson($investmentsService->getReportKpis());
})->add($jwtMiddleware);

$app->get('/investments/portfolio-analytics', function ($req, $res) use ($investmentsService) {
    return $res->withJson($investmentsService->getPortfolioAnalytics());
})->add($jwtMiddleware);

$app->get('/investments/reports-log', function ($req, $res) use ($investmentsService) {
    return $res->withJson($investmentsService->getReportsLog($req->getQueryParams()));
})->add($jwtMiddleware);

$app->post('/investments/reports-log', function ($req, $res) use ($investmentsService) {
    return $res->withJson($investmentsService->saveReportLog((array)$req->getParsedBody()));
})->add($jwtMiddleware);

// ── Existing CRUD ─────────────────────────────────────────────────────────────
$app->get('/investments/kpis', function ($req, $res) use ($investmentsService) {
    return $res->withJson($investmentsService->getKpis($req->getQueryParams()));
})->add($jwtMiddleware);

$app->get('/investments/list', function ($req, $res) use ($investmentsService) {
    return $res->withJson($investmentsService->getInvestments($req->getQueryParams()));
})->add($jwtMiddleware);

$app->get('/investments/maturity-schedule', function ($req, $res) use ($investmentsService) {
    return $res->withJson($investmentsService->getMaturitySchedule($req->getQueryParams()));
})->add($jwtMiddleware);

$app->get('/investments/portfolio-summary', function ($req, $res) use ($investmentsService) {
    return $res->withJson($investmentsService->getPortfolioSummary($req->getQueryParams()));
})->add($jwtMiddleware);

$app->get('/investments/{id}', function ($req, $res, $args) use ($investmentsService) {
    return $res->withJson($investmentsService->getInvestmentById((int)$args['id']));
})->add($jwtMiddleware);

$app->post('/investments', function ($req, $res) use ($investmentsService) {
    return $res->withJson($investmentsService->saveInvestment((array)$req->getParsedBody()));
})->add($jwtMiddleware);

$app->put('/investments/{id}', function ($req, $res, $args) use ($investmentsService) {
    return $res->withJson($investmentsService->updateInvestment((int)$args['id'], (array)$req->getParsedBody()));
})->add($jwtMiddleware);
