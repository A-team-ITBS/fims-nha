<?php

namespace PHPMaker2024\FIMS;

use PHPMaker2024\FIMS\Service\FinancialScheduleService;
use PHPMaker2024\FIMS\Service\FinancialScheduleFormatService;
use PHPMaker2024\FIMS\Service\FinancialScheduleEntryService;

$FinancialScheduleService = new FinancialScheduleService();
$FinancialScheduleFormatService = new FinancialScheduleFormatService();
$FinancialScheduleEntryService  = new FinancialScheduleEntryService();

// Request body as an array (JSON or form), for the format/entries CRUD below.
$fscBody = static function ($request): array {
    $b = $request->getParsedBody();
    if (is_array($b) && $b) {
        return $b;
    }
    $raw = (string) $request->getBody();
    $j   = json_decode($raw, true);

    return is_array($j) ? $j : [];
};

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

// ── Financial Schedule Format Setup (any account code can define its own report layout) ───────────

// GET /financial-schedules/formats — every format, for the setup grid.
$app->get('/financial-schedules/formats', function ($request, $response, $args) use ($FinancialScheduleFormatService) {
    return $response->withJson($FinancialScheduleFormatService->list());
})->add($jwtMiddleware);

// GET /financial-schedules/formats/by-account?account= — the format of one account, or { success:true, data:null } if it has none.
$app->get('/financial-schedules/formats/by-account', function ($request, $response, $args) use ($FinancialScheduleFormatService) {
    $params = $request->getQueryParams();

    return $response->withJson(['success' => true, 'data' => $FinancialScheduleFormatService->formatFor((string) ($params['account'] ?? ''))]);
})->add($jwtMiddleware);

// POST /financial-schedules/formats — add a format.
$app->post('/financial-schedules/formats', function ($request, $response, $args) use ($FinancialScheduleFormatService, $fscBody) {
    $result = $FinancialScheduleFormatService->create($fscBody($request));

    return $response->withJson($result, $result['success'] ? 200 : 400);
})->add($jwtMiddleware);

// PUT /financial-schedules/formats/{id} — edit a format.
$app->put('/financial-schedules/formats/{id}', function ($request, $response, $args) use ($FinancialScheduleFormatService, $fscBody) {
    $result = $FinancialScheduleFormatService->update((int) $args['id'], $fscBody($request));

    return $response->withJson($result, $result['success'] ? 200 : 400);
})->add($jwtMiddleware);

// DELETE /financial-schedules/formats/{id} — remove a format (the account falls back to its default layout).
$app->delete('/financial-schedules/formats/{id}', function ($request, $response, $args) use ($FinancialScheduleFormatService) {
    $result = $FinancialScheduleFormatService->delete((int) $args['id']);

    return $response->withJson($result, $result['success'] ? 200 : 400);
})->add($jwtMiddleware);

// ── Financial Schedule Manual Entries (rows behind a 'manual'-source format) ───────────────────────

// GET /financial-schedules/entries?account=&as_of= — the exact snapshot's rows (for editing), empty if none exists yet for that date.
$app->get('/financial-schedules/entries', function ($request, $response, $args) use ($FinancialScheduleEntryService) {
    $params = $request->getQueryParams();

    return $response->withJson(['success' => true, 'data' => $FinancialScheduleEntryService->listForSnapshot((string) ($params['account'] ?? ''), (string) ($params['as_of'] ?? ''))]);
})->add($jwtMiddleware);

// GET /financial-schedules/entries/dates?account= — the as-of dates a snapshot exists for, newest first.
$app->get('/financial-schedules/entries/dates', function ($request, $response, $args) use ($FinancialScheduleEntryService) {
    $params = $request->getQueryParams();

    return $response->withJson(['success' => true, 'data' => $FinancialScheduleEntryService->snapshotDates((string) ($params['account'] ?? ''))]);
})->add($jwtMiddleware);

// POST /financial-schedules/entries — add a row.
$app->post('/financial-schedules/entries', function ($request, $response, $args) use ($FinancialScheduleEntryService, $fscBody) {
    $result = $FinancialScheduleEntryService->create($fscBody($request));

    return $response->withJson($result, $result['success'] ? 200 : 400);
})->add($jwtMiddleware);

// PUT /financial-schedules/entries/{id} — edit a row.
$app->put('/financial-schedules/entries/{id}', function ($request, $response, $args) use ($FinancialScheduleEntryService, $fscBody) {
    $result = $FinancialScheduleEntryService->update((int) $args['id'], $fscBody($request));

    return $response->withJson($result, $result['success'] ? 200 : 400);
})->add($jwtMiddleware);

// DELETE /financial-schedules/entries/{id} — remove a row.
$app->delete('/financial-schedules/entries/{id}', function ($request, $response, $args) use ($FinancialScheduleEntryService) {
    $result = $FinancialScheduleEntryService->delete((int) $args['id']);

    return $response->withJson($result, $result['success'] ? 200 : 400);
})->add($jwtMiddleware);
