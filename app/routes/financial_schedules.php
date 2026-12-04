<?php

namespace PHPMaker2024\FIMS;

use PHPMaker2024\FIMS\Service\FinancialScheduleService;

$FinancialScheduleService = new FinancialScheduleService();

// Financial Schedules page (app/pages/financial-schedules-page.php): the schedule of ONE account — like the General Ledger, grouped by responsibility center, one line per project.

// The Book choices of the page's filter: { books: [{value, label}] }
$app->get('/financial-schedules/options', function ($request, $response, $args) use ($FinancialScheduleService) {
    return $response->withJson($FinancialScheduleService->options());
})->add($jwtMiddleware);

// Account search (?search= on the code / title; the accounts posted to directly — one with sub-ledgers is not offered): { data: [{account_code, account_title}] }
$app->get('/financial-schedules/accounts', function ($request, $response, $args) use ($FinancialScheduleService) {
    $params = $request->getQueryParams();

    return $response->withJson($FinancialScheduleService->searchAccounts((string) ($params['search'] ?? '')));
})->add($jwtMiddleware);

// The schedule: ?account= (required; its sub-ledgers are included), ?as_of= (YYYY-MM-DD, default today), ?book_id= (optional), ?rc_id= (optional)
// → { account{code, title}, as_of, groups[{ name, total, offices[{ levels[], name, total, projects[{ location, contractor, contract, project_code, amount }] }] }], total }
$app->get('/financial-schedules/schedule', function ($request, $response, $args) use ($FinancialScheduleService) {
    $params = $request->getQueryParams();
    $result = $FinancialScheduleService->schedule(
        (string) ($params['account'] ?? ''),
        (string) (($params['as_of'] ?? '') ?: date('Y-m-d')),
        (string) ($params['book_id'] ?? ''),
        (string) ($params['rc_id'] ?? '')
    );

    return $response->withJson($result, $result['success'] ? 200 : 400);
})->add($jwtMiddleware);
