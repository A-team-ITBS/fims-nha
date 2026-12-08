<?php

namespace PHPMaker2024\FIMS;

use PHPMaker2024\FIMS\Service\SpecialProgramFundLedgerService;

/*
 * Special Program Fund Ledger — the cash book of the Subsidy (NG Subsidy) and Trust funds: receipts, disbursements, running balance.
 * Read-only, backs app/pages/special-program-fund-ledger-page.php (SpecialProgramFundLedgerPage). See SpecialProgramFundLedgerService
 * for what each fund holds (the same rules as Status of Funds).
 *
 *   GET /special-program-fund-ledger/filters   the drop-downs: funds, fiscal_years, programs, trust_funds
 *   GET /special-program-fund-ledger/ledger    one fund's rows (data, with the running balance) + opening + totals + reconciliation;
 *                                              filters: fund (SUBSIDY | TRUST, required), fiscal_year, date_from, date_to,
 *                                              program_code (SUBSIDY), trust_fund_id (TRUST), q
 */

$SpecialProgramFundLedgerService = new SpecialProgramFundLedgerService();

/** Runs $call and answers its JSON — 200 on success, the result's own httpCode (default 500) otherwise. */
$spfRespond = static function ($response, callable $call, string $what) {
    try {
        $result = $call();
        $code = $result['success'] ? 200 : ($result['httpCode'] ?? 500);
        unset($result['httpCode']);

        return $response->withJson($result, $code);
    } catch (\Throwable $e) {
        LogError("GET {$what} " . $e->getMessage());

        return $response->withJson(['success' => false, 'message' => 'Internal server error'], 500);
    }
};

$app->get('/special-program-fund-ledger/filters', function ($request, $response, $args) use ($SpecialProgramFundLedgerService, $spfRespond) {
    return $spfRespond($response, fn () => $SpecialProgramFundLedgerService->filters(), '/special-program-fund-ledger/filters');
})->add($accessMiddleware)->add($jwtMiddleware);

$app->get('/special-program-fund-ledger/ledger', function ($request, $response, $args) use ($SpecialProgramFundLedgerService, $spfRespond) {
    return $spfRespond($response, fn () => $SpecialProgramFundLedgerService->ledger($request->getQueryParams()), '/special-program-fund-ledger/ledger');
})->add($accessMiddleware)->add($jwtMiddleware);
