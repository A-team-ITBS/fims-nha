<?php

namespace PHPMaker2024\FIMS;

use PHPMaker2024\FIMS\Service\RemittanceListService;

/**
 * Remittance List (Deductions) API — the page app/pages/remittance-list-page.php (Reports menu). The page has a month filter, a summary of the
 * month's remittance and ONE "Create DV" button: it opens the new-DV form (the Voucher page's own, shown on the Remittance List page) filled
 * with dv-data below — every BIR tax (EWT · Withholding VAT · Percentage Tax; not Penalty Tax) of every vendor of the month in the one DV; saving that form creates
 * the DV through DisbursementVoucherService::create(), which links the month's vouchers.
 *   GET /remittance-list/by-dv?page=&limit=&fiscal_yr=&period=&type=&agency=&status=&search=  one page of VOUCHERS, each with its matching lines + totals
 *   GET /remittance-list/list?page=&limit=&fiscal_yr=&period=&type=&agency=&status=&search=   one page of withheld lines (flat) + totals
 *   GET /remittance-list/all?fiscal_yr=&period=&type=&agency=&status=&search=                 every matching line (the page's CSV export)
 *   GET /remittance-list/periods?fiscal_yr=                                                     the months that have BIR tax withheld (the month filter's options)
 *   GET /remittance-list/summary?fiscal_yr=&period=                                             the month's remittance: per BIR tax (and the rates of what is ready) — withheld / ready to remit / in a Remittance DV / remitted — and its DVs
 *   GET /remittance-list/tax-summary?period=YYYY-MM                                             the "Summary of Tax Deductions" of ONE month in detail: totals, per tax and ATC code, per vendor (with TIN), and the Remittance DVs already made
 *   GET /remittance-list/taxes?fiscal_yr=&period=&scope={OPEN|REMITTED|ALL}                     the month's tax lines: OPEN = what the next Create DV pays, REMITTED = already in a Remittance DV, ALL = both (the page's summary of taxes withheld)
 *   GET /remittance-list/breakdown?period=YYYY-MM                                               the month's tax lines by ATC code for the breakdown under each tax: { EWT | VAT | PT: { rows, base, amount } } (EWT rows pair an individual's code with a non-individual's)
 *   GET /remittance-list/tax-rows?period=YYYY-MM                                                Tab 1: the month's taxes by ATC code, flat: { EWT | VAT | PT: { rows, base, amount } }
 *   GET /remittance-list/schedule?period=YYYY-MM&tax={EWT|VAT|PT}                                Tab 2: the Schedule of Internal Revenue Taxes Withheld — lines by fund (the check's bank account) in check-number order, OTHERS = no check
 *   GET /remittance-list/alphalist?period=YYYY-MM&tax={EWT|VAT|PT}                               Tab 3: the Alphabetical List of Payees — one row per TIN and ATC code, with the withholding agent
 *   GET /remittance-list/atc-codes?period=YYYY-MM                                           the sheet of BIR Form 0619-E / 1601-EQ for the month: only the ATC codes of its EWT lines on the remit list (wording and rate from fims.atc_codes), [{individual, non_individual, nature, rate}] — the page's "BIR Form" preview
 *   GET /remittance-list/treasury?fiscal_yr=                                                    Check Preparation > Remittances > BIR (Tax): the Remittance DVs at Treasury / released, with their BIR returns and receipt
 *   GET /remittance-list/dv-data/{YYYY-MM}                                                      Remittance DV form fill for that month's withholding (all taxes, all vendors)
 *   POST /remittance-list/dv/{id}/remit     {bank_account_id, receipt_no, receipt_date, receipt_document_url, form_refs?{EWT,VAT,PT}}   Treasury: pay BIR, release the FOR_TREASURY DV and file the receipt — no check, no FTLA
 *   POST /remittance-list/dv/{id}/receipt   {receipt_no, receipt_date, receipt_document_url, bank_account_id?, form_refs?}               Treasury / Accounting: file the receipt of a DV released some other way
 * period = 'YYYY-MM' (the date of the voucher's check (its DV date until a check is prepared)). See RemittanceListService for what is listed and when a voucher's deductions appear.
 */
$RemittanceListService = new RemittanceListService();
$remittanceListKeys    = ['fiscal_yr', 'period', 'type', 'agency', 'status', 'search'];

$app->get('/remittance-list/list', function ($request, $response, $args) use ($RemittanceListService, $remittanceListKeys) {
    try {
        $params  = $request->getQueryParams();
        $filters = array_intersect_key($params, array_flip($remittanceListKeys));
        $result  = $RemittanceListService->fetchAlls(
            isset($params['page']) ? (int) $params['page'] : 1,
            isset($params['limit']) ? (int) $params['limit'] : 15,
            $filters
        );

        return $response->withJson($result, $result['success'] ? 200 : 500);
    } catch (\Exception $e) {
        LogError('GET /remittance-list/list ' . $e->getMessage());

        return $response->withJson(['success' => false, 'message' => 'Internal server error'], 500);
    }
})->add($accessMiddleware)->add($jwtMiddleware);

// One entry per voucher, its matching deduction / ATC lines under `items` (the page's default "By voucher" view)
$app->get('/remittance-list/by-dv', function ($request, $response, $args) use ($RemittanceListService, $remittanceListKeys) {
    try {
        $params  = $request->getQueryParams();
        $filters = array_intersect_key($params, array_flip($remittanceListKeys));
        $result  = $RemittanceListService->fetchByDv(
            isset($params['page']) ? (int) $params['page'] : 1,
            isset($params['limit']) ? (int) $params['limit'] : 15,
            $filters
        );

        return $response->withJson($result, $result['success'] ? 200 : 500);
    } catch (\Exception $e) {
        LogError('GET /remittance-list/by-dv ' . $e->getMessage());

        return $response->withJson(['success' => false, 'message' => 'Internal server error'], 500);
    }
})->add($accessMiddleware)->add($jwtMiddleware);

// The month filter's options: every month that has deductions, newest first, with what was withheld and what is ready to remit
$app->get('/remittance-list/periods', function ($request, $response, $args) use ($RemittanceListService) {
    try {
        $result = $RemittanceListService->fetchPeriods(array_intersect_key($request->getQueryParams(), ['fiscal_yr' => 1]));

        return $response->withJson($result, $result['success'] ? 200 : 500);
    } catch (\Exception $e) {
        LogError('GET /remittance-list/periods ' . $e->getMessage());

        return $response->withJson(['success' => false, 'message' => 'Internal server error'], 500);
    }
})->add($accessMiddleware)->add($jwtMiddleware);

// The summary of the remittance for the chosen month (none = every month): per BIR tax and rate, where it stands, and the Remittance DVs already made
$app->get('/remittance-list/summary', function ($request, $response, $args) use ($RemittanceListService) {
    try {
        $result = $RemittanceListService->fetchSummary(array_intersect_key($request->getQueryParams(), ['fiscal_yr' => 1, 'period' => 1]));

        return $response->withJson($result, $result['success'] ? 200 : 500);
    } catch (\Exception $e) {
        LogError('GET /remittance-list/summary ' . $e->getMessage());

        return $response->withJson(['success' => false, 'message' => 'Internal server error'], 500);
    }
})->add($accessMiddleware)->add($jwtMiddleware);

// The page's "Summary of Tax Deductions": per month of a year, what each BIR tax withheld and how much of it is remitted / ready / not released yet
$app->get('/remittance-list/tax-summary', function ($request, $response, $args) use ($RemittanceListService) {
    try {
        $result = $RemittanceListService->fetchMonthDetail((string) ($request->getQueryParams()['period'] ?? ''));

        return $response->withJson($result, $result['success'] ? 200 : 400);
    } catch (\Exception $e) {
        LogError('GET /remittance-list/tax-summary ' . $e->getMessage());

        return $response->withJson(['success' => false, 'message' => 'Internal server error'], 500);
    }
})->add($accessMiddleware)->add($jwtMiddleware);

// The tax lines of the month: scope OPEN = still to remit, REMITTED = already in a Remittance DV, ALL = both (the page's summary of taxes withheld)
$app->get('/remittance-list/taxes', function ($request, $response, $args) use ($RemittanceListService) {
    try {
        $result = $RemittanceListService->fetchTaxLines(array_intersect_key($request->getQueryParams(), ['fiscal_yr' => 1, 'period' => 1, 'scope' => 1]));

        return $response->withJson($result, $result['success'] ? 200 : 500);
    } catch (\Exception $e) {
        LogError('GET /remittance-list/taxes ' . $e->getMessage());

        return $response->withJson(['success' => false, 'message' => 'Internal server error'], 500);
    }
})->add($accessMiddleware)->add($jwtMiddleware);

// The breakdown under each tax of the page's summary: the month's tax lines grouped by ATC code (EWT: an individual's code beside a non-individual's), with tax base and tax withheld
$app->get('/remittance-list/breakdown', function ($request, $response, $args) use ($RemittanceListService) {
    try {
        $result = $RemittanceListService->fetchTaxBreakdown(array_intersect_key($request->getQueryParams(), ['period' => 1]));

        return $response->withJson($result, $result['success'] ? 200 : 400);
    } catch (\Exception $e) {
        LogError('GET /remittance-list/breakdown ' . $e->getMessage());

        return $response->withJson(['success' => false, 'message' => 'Internal server error'], 500);
    }
})->add($accessMiddleware)->add($jwtMiddleware);

// Tab 1 — the month's taxes by ATC code, flat (the workbook's SUMMARY sheet)
$app->get('/remittance-list/tax-rows', function ($request, $response, $args) use ($RemittanceListService) {
    try {
        $result = $RemittanceListService->fetchTaxRows(array_intersect_key($request->getQueryParams(), ['period' => 1]));

        return $response->withJson($result, $result['success'] ? 200 : 400);
    } catch (\Exception $e) {
        LogError('GET /remittance-list/tax-rows ' . $e->getMessage());

        return $response->withJson(['success' => false, 'message' => 'Internal server error'], 500);
    }
})->add($accessMiddleware)->add($jwtMiddleware);

// Tab 2 — the Schedule of Internal Revenue Taxes Withheld of one tax, by fund (bank account of the check) and in check-number order
$app->get('/remittance-list/schedule', function ($request, $response, $args) use ($RemittanceListService) {
    try {
        $result = $RemittanceListService->fetchSchedule(array_intersect_key($request->getQueryParams(), ['period' => 1, 'tax' => 1]));

        return $response->withJson($result, $result['success'] ? 200 : 400);
    } catch (\Exception $e) {
        LogError('GET /remittance-list/schedule ' . $e->getMessage());

        return $response->withJson(['success' => false, 'message' => 'Internal server error'], 500);
    }
})->add($accessMiddleware)->add($jwtMiddleware);

// Tab 3 — the Alphabetical List of Payees (one row per TIN and ATC code) attached to the month's BIR return
$app->get('/remittance-list/alphalist', function ($request, $response, $args) use ($RemittanceListService) {
    try {
        $result = $RemittanceListService->fetchAlphalist(array_intersect_key($request->getQueryParams(), ['period' => 1, 'tax' => 1]));

        return $response->withJson($result, $result['success'] ? 200 : 400);
    } catch (\Exception $e) {
        LogError('GET /remittance-list/alphalist ' . $e->getMessage());

        return $response->withJson(['success' => false, 'message' => 'Internal server error'], 500);
    }
})->add($accessMiddleware)->add($jwtMiddleware);

// The ATC codes of BIR Form 0619-E / 1601-EQ for the chosen month (the page's "BIR Form" preview and its Excel download): only those of the EWT lines on the remit list, an individual's beside a non-individual's
$app->get('/remittance-list/atc-codes', function ($request, $response, $args) use ($RemittanceListService) {
    try {
        $result = $RemittanceListService->fetchEwtAtcSheet(array_intersect_key($request->getQueryParams(), ['fiscal_yr' => 1, 'period' => 1]));

        return $response->withJson($result, $result['success'] ? 200 : 400);
    } catch (\Exception $e) {
        LogError('GET /remittance-list/atc-codes ' . $e->getMessage());

        return $response->withJson(['success' => false, 'message' => 'Internal server error'], 500);
    }
})->add($accessMiddleware)->add($jwtMiddleware);

// DV form fill for a month's Remittance DV (Voucher?remit_period=YYYY-MM): claimant = BIR, the month's total, breakdown by tax and rate, entry Dr liabilities / Cr Accounts Payable
$app->get('/remittance-list/dv-data/{period:[0-9]{4}-[0-9]{2}}', function ($request, $response, $args) use ($RemittanceListService) {
    try {
        $result = $RemittanceListService->dvData((string) $args['period']);

        return $response->withJson($result, $result['httpCode'] ?? ($result['success'] ? 200 : 400));   // 403 for anyone but Accounting
    } catch (\Exception $e) {
        LogError('GET /remittance-list/dv-data ' . $e->getMessage());

        return $response->withJson(['success' => false, 'message' => 'Internal server error'], 500);
    }
})->add($accessMiddleware)->add($jwtMiddleware);

// Treasury pays BIR for a Remittance DV that is FOR_TREASURY: posts the payment entry, releases the DV and files BIR's receipt + proof in one step (remit);
// `receipt` is the fallback that only files the receipt of a DV released some other way (Treasury / Accounting).
$app->post('/remittance-list/dv/{id:[0-9]+}/{action:remit|receipt}', function ($request, $response, $args) use ($RemittanceListService) {
    try {
        $id   = (int) $args['id'];
        $uid  = (int) $request->getAttribute('user_id');
        $body = $request->getParsedBody() ?: [];
        $r    = $args['action'] === 'remit' ? $RemittanceListService->remit($id, $body, $uid) : $RemittanceListService->recordReceipt($id, $body, $uid);

        return $response->withJson($r, $r['httpCode'] ?? ($r['success'] ? 200 : 400));
    } catch (\Exception $e) {
        LogError('POST /remittance-list/dv/' . ($args['id'] ?? '') . '/' . ($args['action'] ?? '') . ' ' . $e->getMessage());

        return $response->withJson(['success' => false, 'message' => 'Internal server error'], 500);
    }
})->add($accessMiddleware)->add($jwtMiddleware);

// Check Preparation > Remittances > BIR (Tax): the Remittance DVs at Treasury (FOR_TREASURY) and the released ones, each with its BIR returns and BIR's receipt
$app->get('/remittance-list/treasury', function ($request, $response, $args) use ($RemittanceListService) {
    try {
        $result = $RemittanceListService->treasuryList(array_intersect_key($request->getQueryParams(), ['fiscal_yr' => 1]));

        return $response->withJson($result, $result['success'] ? 200 : 500);
    } catch (\Exception $e) {
        LogError('GET /remittance-list/treasury ' . $e->getMessage());

        return $response->withJson(['success' => false, 'message' => 'Internal server error'], 500);
    }
})->add($accessMiddleware)->add($jwtMiddleware);

$app->get('/remittance-list/all', function ($request, $response, $args) use ($RemittanceListService, $remittanceListKeys) {
    try {
        $filters = array_intersect_key($request->getQueryParams(), array_flip($remittanceListKeys));
        $result  = $RemittanceListService->fetchAlls(null, 15, $filters);

        return $response->withJson($result, $result['success'] ? 200 : 500);
    } catch (\Exception $e) {
        LogError('GET /remittance-list/all ' . $e->getMessage());

        return $response->withJson(['success' => false, 'message' => 'Internal server error'], 500);
    }
})->add($accessMiddleware)->add($jwtMiddleware);
