<?php

namespace PHPMaker2024\FIMS;

use PHPMaker2024\FIMS\Service\GlobalService;
use PHPMaker2024\FIMS\Service\PrintPayloadService;
use PHPMaker2024\FIMS\Service\PrintService;

// Printed forms — one endpoint for every form (CBA, CAF, RFA, LAA, …), run by
// PrintService (the forms are registered in PrintService::DOCS).
// Preview modal: app/pages/readone/print-preview-readone.php (prp_open(payload, { type })).
$PrintService = new PrintService();
$PrintPayloadService = new PrintPayloadService();

// The print payload of a SAVED record, so a list can print it without opening a form:
//   GET /print/payload/allocation/{id}   a memo request (CBA / RFA / LAA) -> { success, doc: CBA|RFA|LAA, payload }
//   GET /print/payload/caf/{id}          a CAF                            -> { success, doc: CAF, payload }
// The page then calls prp_open(payload, { type: doc }) — the preview, PDF and DOCX all go through POST /print/{doc} below.
// The CBA / LAA forms and the CAF are for FMD users and administrators to print: for any other user both answer 403. An RFA is also
// printed by the office that raised it and by the Region above that office (GlobalService::canPrintRfa, against the record's
// requesting office); for anyone else the allocation endpoint answers 403 too.
$app->get('/print/payload/allocation/{id:[0-9]+}', function ($request, $response, $args) use ($PrintPayloadService) {
    try {
        $result = $PrintPayloadService->forAllocation($args['id'], (int) $request->getAttribute('user_id'));

        return $response->withJson($result, $result['httpCode'] ?? ($result['success'] ? 200 : 400));
    } catch (\Throwable $e) {
        LogError('GET /print/payload/allocation ' . $e->getMessage());

        return $response->withJson(['success' => false, 'message' => 'Internal server error'], 500);
    }
})->add($accessMiddleware)->add($jwtMiddleware);

$app->get('/print/payload/caf/{id:[0-9]+}', function ($request, $response, $args) use ($PrintPayloadService) {
    try {
        $result = $PrintPayloadService->forCaf($args['id'], (int) $request->getAttribute('user_id'));

        return $response->withJson($result, $result['httpCode'] ?? ($result['success'] ? 200 : 400));
    } catch (\Throwable $e) {
        LogError('GET /print/payload/caf ' . $e->getMessage());

        return $response->withJson(['success' => false, 'message' => 'Internal server error'], 500);
    }
})->add($accessMiddleware)->add($jwtMiddleware);

// GET /print/payload/caf-preview/{allocationId} — an RFA that has no fims.caf row yet (still under review): what its CAF would
// read, built straight from the RFA itself. Same FMD/admin gate as the real GET /print/payload/caf/{id} above.
$app->get('/print/payload/caf-preview/{allocationId:[0-9]+}', function ($request, $response, $args) use ($PrintPayloadService) {
    try {
        $result = $PrintPayloadService->forCafPreview($args['allocationId'], (int) $request->getAttribute('user_id'));

        return $response->withJson($result, $result['httpCode'] ?? ($result['success'] ? 200 : 400));
    } catch (\Throwable $e) {
        LogError('GET /print/payload/caf-preview ' . $e->getMessage());

        return $response->withJson(['success' => false, 'message' => 'Internal server error'], 500);
    }
})->add($accessMiddleware)->add($jwtMiddleware);

// Print a form from a payload. {doc} = cba | caf | rfa | laa
// Body: { format: html|pdf|docx, ...payload } — payload fields are documented on each
// form's model() (CbaPrintService, CafPrintService, RfaPrintService, LaaPrintService); `letterhead`
// = this print's header items + footer_text (see LetterheadLayoutService).
// html → { success, html };  pdf / docx → { success, filename, mime, data: base64 }
// {doc} = cba | laa | caf (PrintPayloadService::FMD_ONLY_DOCS) is for FMD users (uac.users.rc_id ->
// fims.responsibility_code.rc_code is the FMD's) and superadmins to print: 403 for anyone else — the preview, the PDF and the
// DOCX all come through here, so none of them can be reached with the button hidden. {doc} = rfa is also open to any user with an
// office (the originating office, or a Region): this route renders a payload and names no record, so which RFAs a user may print is
// decided where the record is read — GET /print/payload/allocation/{id}. The one thing this route does read off a record is the RFA's
// number: it is printed only for an Approved RFA (by the payload's allocation_id) and left blank before that. The other forms are not restricted.
$app->post('/print/{doc:[A-Za-z][A-Za-z0-9]*}', function ($request, $response, $args) use ($PrintService) {   // digits allowed after the first letter: BIR2307
    try {
        $userId = (int) $request->getAttribute('user_id');
        $doc = strtoupper((string) $args['doc']);
        if (in_array($doc, PrintPayloadService::FMD_ONLY_DOCS, true) && !GlobalService::canPrintAllocationForm($userId)) {
            return $response->withJson(['success' => false, 'message' => PrintPayloadService::PRINT_DENIED], 403);
        }
        if ($doc === 'RFA' && !GlobalService::canPrintRfa($userId)) {
            return $response->withJson(['success' => false, 'message' => PrintPayloadService::RFA_PRINT_DENIED], 403);
        }
        $body = $request->getParsedBody();
        if (!is_array($body) || !$body) {
            $body = json_decode((string) $request->getBody(), true) ?: [];
        }
        $format = (string) ($body['format'] ?? 'html');
        unset($body['format']);
        // The AMOUNTS in the RFA's Part II (a–g, h, i, j) and the Finance Unit Head's NAME (under RECOMMENDING APPROVAL) are the
        // Finance Unit's, so they are printed for FMD users and superadmins ONLY — the originating office's copy (and a Region's print
        // of a district's RFA) has the same form with those slots blank. Decided here from the logged-in user and written over
        // whatever the payload said, so a client cannot ask for them: the preview, the PDF and the DOCX all take the same flag
        // (RfaPrintService::model() 'show_part2_amounts').
        //
        // FMD's second print, `part2_only` ("Part II only"): the originating office's printed copy is sent to FMD and FMD prints its own
        // part ONTO that sheet — so this print keeps the whole form's layout but shows ONLY those amounts and the FMD Department
        // Manager's name (RfaPrintService::html() / scripts/gen_rfa_docx.js: everything else is white, so the values land exactly where
        // the template has them). It is FMD's own part, so it follows the same rule as the amounts: honoured for FMD users and
        // superadmins only, forced off for anyone else.
        if ($doc === 'RFA') {
            $canFmdPart = GlobalService::canPrintAllocationForm($userId);
            $body['show_part2_amounts'] = $canFmdPart;
            $body['part2_only'] = $canFmdPart && filter_var($body['part2_only'] ?? false, FILTER_VALIDATE_BOOLEAN);

            // The RFA No. is generated at the Budget Officer's step (BudgetAllocationService::reserveAllocationNumber, as the Process
            // modal opens), so an RFA still with its requesting office has none and the spot on the form stays blank — whatever number
            // the browser worked out for its preview is thrown away either way. It prints only for a saved RFA that HAS been given its
            // number (the payload's allocation_id), read from the record, and only if this user may print that RFA. Nothing sent = blank.
            $rfaNumber = '';
            $rfaId = (int) ($body['allocation_id'] ?? 0);
            if ($rfaId > 0) {
                $rec = (new Service\BudgetAllocationService())->printableRfaNumber($rfaId);
                if ($rec['number'] !== '' && GlobalService::canPrintRfa($userId, $rec['requesting_rc_id'])) {
                    $rfaNumber = $rec['number'];
                }
            }
            $body['allocation_number'] = $rfaNumber;
            $body['rfa_no'] = $rfaNumber;
        }

        $result = $PrintService->print($args['doc'], $body, $format);

        return $response->withJson($result, $result['httpCode'] ?? ($result['success'] ? 200 : 400));
    } catch (\Throwable $e) {
        LogError('POST /print/' . $args['doc'] . ' ' . $e->getMessage());

        return $response->withJson(['success' => false, 'message' => 'Internal server error'], 500);
    }
})->add($accessMiddleware)->add($jwtMiddleware);

// The General Ledger sheets an account can print — every (book, fiscal year) it has postings or an Opening Balance in
// (GeneralLedgerPrintService::availableSheets): ?account_code=…[&fiscal_yr=…] → { success, data: [{ book_id, book_name,
// fiscal_yr, postings }] }. The General Ledger page's Print menu lists these, so the user only picks what exists.
$app->get('/print/gl-sheets', function ($request, $response, $args) {
    try {
        $params = $request->getQueryParams();
        $code   = trim((string) ($params['account_code'] ?? ''));
        if ($code === '') {
            return $response->withJson(['success' => false, 'message' => 'account_code is required.'], 400);
        }
        $fy = isset($params['fiscal_yr']) && ctype_digit((string) $params['fiscal_yr']) ? (int) $params['fiscal_yr'] : null;

        return $response->withJson(['success' => true, 'data' => Service\GeneralLedgerPrintService::availableSheets($code, $fy)]);
    } catch (\Throwable $e) {
        LogError('GET /print/gl-sheets ' . $e->getMessage());

        return $response->withJson(['success' => false, 'message' => 'Internal server error'], 500);
    }
})->add($accessMiddleware)->add($jwtMiddleware);

// Opening balances for the General Ledger page's Detailed print — ?codes=a,b,c&fiscal_yr=2025[&book_id=1][&sign=1|-1]
// → { success, data: { code: opening } }, each signed on the account's normal side (sign 1 = debit-normal, -1 = credit-normal;
// GeneralLedgerPrintService::openingBalance — the account's own Opening Balance plus its SL accounts', for the book).
$app->get('/print/gl-opening', function ($request, $response, $args) {
    try {
        $params = $request->getQueryParams();
        $year   = isset($params['fiscal_yr']) && ctype_digit((string) $params['fiscal_yr']) ? (int) $params['fiscal_yr'] : 0;
        $book   = isset($params['book_id']) && ctype_digit((string) $params['book_id']) ? (int) $params['book_id'] : null;
        $sign   = ((string) ($params['sign'] ?? '1')) === '-1' ? -1 : 1;
        $codes  = array_slice(array_values(array_unique(array_filter(array_map('trim', explode(',', (string) ($params['codes'] ?? '')))))), 0, 200);
        if (!$codes || $year <= 0) {
            return $response->withJson(['success' => false, 'message' => 'codes and fiscal_yr are required.'], 400);
        }
        $out = [];
        foreach ($codes as $code) {
            $out[$code] = Service\GeneralLedgerPrintService::openingBalance($code, $year, $book, $sign);
        }

        return $response->withJson(['success' => true, 'data' => $out]);
    } catch (\Throwable $e) {
        LogError('GET /print/gl-opening ' . $e->getMessage());

        return $response->withJson(['success' => false, 'message' => 'Internal server error'], 500);
    }
})->add($accessMiddleware)->add($jwtMiddleware);

// The BIR 2307 of a DV, prefilled for the print preview's edit panel (Bir2307PrintService::prefill()):
// { success, data: { editable: { payee_*, signatory_* }, locked: { dv_no, period, payor_*, rows } } } — 400 when the DV
// has no EWT / percentage-tax line to certify.
$app->get('/print/prefill/bir2307/{id:[0-9]+}', function ($request, $response, $args) {
    try {
        // ?record= — a CoSW payroll DV: the worker (payroll_record_id) whose 2307 it is (default: the first worker with tax)
        return $response->withJson(['success' => true, 'data' => (new Service\Bir2307PrintService())->prefill((int) $args['id'],
            (int) ($request->getQueryParams()['record'] ?? 0))]);
    } catch (\InvalidArgumentException $e) {
        return $response->withJson(['success' => false, 'message' => $e->getMessage()], 400);
    } catch (\Throwable $e) {
        LogError('GET /print/prefill/bir2307 ' . $e->getMessage());

        return $response->withJson(['success' => false, 'message' => 'Internal server error'], 500);
    }
})->add($accessMiddleware)->add($jwtMiddleware);

// The annualization worksheet as Excel (the print preview's "Export to Excel"): { fiscal_yr, employee_id } →
// { success, filename, mime, data (base64 .xlsx) } — 400 when the employee has no payroll that year.
$app->post('/print/annualws/excel', function ($request, $response, $args) {
    try {
        $svc = new Service\AnnualizationPrintService();
        $d   = $svc->model($request->getParsedBody() ?: []);

        return $response->withJson(['success' => true, 'filename' => $d['file_base'] . '.xlsx',
            'mime' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'data' => base64_encode($svc->xlsx($d))]);
    } catch (\InvalidArgumentException $e) {
        return $response->withJson(['success' => false, 'message' => $e->getMessage()], 400);
    } catch (\Throwable $e) {
        LogError('POST /print/annualws/excel ' . $e->getMessage());

        return $response->withJson(['success' => false, 'message' => 'Internal server error'], 500);
    }
})->add($accessMiddleware)->add($jwtMiddleware);

// The GCG report as Excel (the print preview's Export to Excel): { fiscal_yr, period } → { success, filename, mime, data (base64) }
$app->post('/print/gcg/excel', function ($request, $response, $args) {
    try {
        $svc = new Service\GcgReportPrintService();
        $d   = $svc->model($request->getParsedBody() ?: []);

        return $response->withJson(['success' => true, 'filename' => $d['file_base'] . '.xlsx',
            'mime' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'data' => base64_encode($svc->xlsx($d))]);
    } catch (\InvalidArgumentException $e) {
        return $response->withJson(['success' => false, 'message' => $e->getMessage()], 400);
    } catch (\Throwable $e) {
        LogError('POST /print/gcg/excel ' . $e->getMessage());

        return $response->withJson(['success' => false, 'message' => 'Internal server error'], 500);
    }
})->add($accessMiddleware)->add($jwtMiddleware);

// The Status of Funds statement as Excel (the statement dialog's "Download Excel" on the Status of Funds page): the same payload as POST /print/sof (saro, ncas,
// obligations, rc_name, note, unit — the amounts come out in that Amount Unit, as on the PDF) → { success, filename, mime, data (base64 .xlsx) }
$app->post('/print/sof/excel', function ($request, $response, $args) {
    try {
        $body = $request->getParsedBody();
        if (!is_array($body) || !$body) {
            $body = json_decode((string) $request->getBody(), true) ?: [];
        }
        $svc = new Service\StatusOfFundPrintService();
        $d   = $svc->model($body);

        return $response->withJson(['success' => true, 'filename' => $d['file_base'] . '.xlsx',
            'mime' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'data' => base64_encode($svc->xlsx($d))]);
    } catch (\InvalidArgumentException $e) {
        return $response->withJson(['success' => false, 'message' => $e->getMessage()], 400);
    } catch (\Throwable $e) {
        LogError('POST /print/sof/excel ' . $e->getMessage());

        return $response->withJson(['success' => false, 'message' => 'Internal server error'], 500);
    }
})->add($accessMiddleware)->add($jwtMiddleware);

// The List of Due and Demandable Accounts Payable of a SARO as Excel (the Status of Funds statement dialog's "Download Excel" when that report is picked): the same payload as
// POST /print/due → { success, filename, mime, data (base64 .xlsx) }
$app->post('/print/due/excel', function ($request, $response, $args) {
    try {
        $body = $request->getParsedBody();
        if (!is_array($body) || !$body) {
            $body = json_decode((string) $request->getBody(), true) ?: [];
        }
        $svc = new Service\DueAccountsPayablePrintService();
        $d   = $svc->model($body);

        return $response->withJson(['success' => true, 'filename' => $d['file_base'] . '.xlsx',
            'mime' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'data' => base64_encode($svc->xlsx($d))]);
    } catch (\InvalidArgumentException $e) {
        return $response->withJson(['success' => false, 'message' => $e->getMessage()], 400);
    } catch (\Throwable $e) {
        LogError('POST /print/due/excel ' . $e->getMessage());

        return $response->withJson(['success' => false, 'message' => 'Internal server error'], 500);
    }
})->add($accessMiddleware)->add($jwtMiddleware);

// The BIR 2316 of an employee for a year, prefilled for the print preview's Edit Form (Bir2316PrintService::prefill()):
// ?year=&employee_id= → { success, data: { editable, locked } } — 400 when the employee isn't annualized for that year.
$app->get('/print/prefill/bir2316', function ($request, $response, $args) {
    try {
        $q = $request->getQueryParams();

        return $response->withJson(['success' => true, 'data' => (new Service\Bir2316PrintService())->prefill((int) ($q['year'] ?? 0), (int) ($q['employee_id'] ?? 0))]);
    } catch (\InvalidArgumentException $e) {
        return $response->withJson(['success' => false, 'message' => $e->getMessage()], 400);
    } catch (\Throwable $e) {
        LogError('GET /print/prefill/bir2316 ' . $e->getMessage());

        return $response->withJson(['success' => false, 'message' => 'Internal server error'], 500);
    }
})->add($accessMiddleware)->add($jwtMiddleware);

// BIR 1601-C of a month, prefilled for the print preview's Edit Form (Bir1601cPrintService::prefill()): ?year=&month= → { success,
// data: { editable, locked: { figures i14–i36, payrolls, remittances, agent_* } } } — 400 when the month has no employee payroll.
$app->get('/print/prefill/bir1601c', function ($request, $response, $args) {
    try {
        $q = $request->getQueryParams();

        return $response->withJson(['success' => true, 'data' => (new Service\Bir1601cPrintService())->prefill((int) ($q['year'] ?? 0), (int) ($q['month'] ?? 0))]);
    } catch (\InvalidArgumentException $e) {
        return $response->withJson(['success' => false, 'message' => $e->getMessage()], 400);
    } catch (\Throwable $e) {
        LogError('GET /print/prefill/bir1601c ' . $e->getMessage());

        return $response->withJson(['success' => false, 'message' => 'Internal server error'], 500);
    }
})->add($accessMiddleware)->add($jwtMiddleware);

// BIR 0619-E of a month (Remittance List), prefilled for the print preview's Edit Form (Bir0619ePrintService::prefill()): ?year=&month= →
// { success, data: { editable, locked: { figures i14–i18, atc, remit_dvs, agent_* } } } — 400 for a quarter's 3rd month or a month without EWT.
$app->get('/print/prefill/bir0619e', function ($request, $response, $args) {
    try {
        $q = $request->getQueryParams();

        return $response->withJson(['success' => true, 'data' => (new Service\Bir0619ePrintService())->prefill((int) ($q['year'] ?? 0), (int) ($q['month'] ?? 0))]);
    } catch (\InvalidArgumentException $e) {
        return $response->withJson(['success' => false, 'message' => $e->getMessage()], 400);
    } catch (\Throwable $e) {
        LogError('GET /print/prefill/bir0619e ' . $e->getMessage());

        return $response->withJson(['success' => false, 'message' => 'Internal server error'], 500);
    }
})->add($accessMiddleware)->add($jwtMiddleware);

// BIR 1600-PT of a month (Remittance List), prefilled for the print preview's Edit Form (Bir1600ptPrintService::prefill()): ?year=&month= →
// { success, data: { editable, locked: { figures i18–i27, atc, payees, remit_dvs, agent_* } } } — 400 for a month without percentage tax.
$app->get('/print/prefill/bir1600pt', function ($request, $response, $args) {
    try {
        $q = $request->getQueryParams();

        return $response->withJson(['success' => true, 'data' => (new Service\Bir1600ptPrintService())->prefill((int) ($q['year'] ?? 0), (int) ($q['month'] ?? 0))]);
    } catch (\InvalidArgumentException $e) {
        return $response->withJson(['success' => false, 'message' => $e->getMessage()], 400);
    } catch (\Throwable $e) {
        LogError('GET /print/prefill/bir1600pt ' . $e->getMessage());

        return $response->withJson(['success' => false, 'message' => 'Internal server error'], 500);
    }
})->add($accessMiddleware)->add($jwtMiddleware);

// BIR 1600-VT of a month (Remittance List), prefilled for the print preview's Edit Form (Bir1600vtPrintService::prefill()): ?year=&month= →
// { success, data: { editable, locked: { figures i18–i27, atc, payees, remit_dvs, agent_* } } } — 400 for a month without withholding VAT.
$app->get('/print/prefill/bir1600vt', function ($request, $response, $args) {
    try {
        $q = $request->getQueryParams();

        return $response->withJson(['success' => true, 'data' => (new Service\Bir1600vtPrintService())->prefill((int) ($q['year'] ?? 0), (int) ($q['month'] ?? 0))]);
    } catch (\InvalidArgumentException $e) {
        return $response->withJson(['success' => false, 'message' => $e->getMessage()], 400);
    } catch (\Throwable $e) {
        LogError('GET /print/prefill/bir1600vt ' . $e->getMessage());

        return $response->withJson(['success' => false, 'message' => 'Internal server error'], 500);
    }
})->add($accessMiddleware)->add($jwtMiddleware);

// BIR 1601-EQ of a quarter (Remittance List — ?month= is any month of it), prefilled for the print preview's Edit Form (Bir1601eqPrintService::prefill()):
// ?year=&month= → { success, data: { editable, locked: { figures i19–i31, months, atc, remit_dvs, agent_* } } } — 400 for a quarter without EWT.
$app->get('/print/prefill/bir1601eq', function ($request, $response, $args) {
    try {
        $q = $request->getQueryParams();

        return $response->withJson(['success' => true, 'data' => (new Service\Bir1601eqPrintService())->prefill((int) ($q['year'] ?? 0), (int) ($q['month'] ?? 0))]);
    } catch (\InvalidArgumentException $e) {
        return $response->withJson(['success' => false, 'message' => $e->getMessage()], 400);
    } catch (\Throwable $e) {
        LogError('GET /print/prefill/bir1601eq ' . $e->getMessage());

        return $response->withJson(['success' => false, 'message' => 'Internal server error'], 500);
    }
})->add($accessMiddleware)->add($jwtMiddleware);

// BIR 1604-C of a year, prefilled for the print preview's Edit Form (Bir1604cPrintService::prefill()): ?year= → { success, data: { editable
// (months: date / bank / TRA / adjustment / penalties), locked: { taxes [12], agent_*, employees } } } — 400 when the year has no payroll tax.
$app->get('/print/prefill/bir1604c', function ($request, $response, $args) {
    try {
        return $response->withJson(['success' => true, 'data' => (new Service\Bir1604cPrintService())->prefill((int) ($request->getQueryParams()['year'] ?? 0))]);
    } catch (\InvalidArgumentException $e) {
        return $response->withJson(['success' => false, 'message' => $e->getMessage()], 400);
    } catch (\Throwable $e) {
        LogError('GET /print/prefill/bir1604c ' . $e->getMessage());

        return $response->withJson(['success' => false, 'message' => 'Internal server error'], 500);
    }
})->add($accessMiddleware)->add($jwtMiddleware);

// The 1604-C's alphalist of employees (Schedule 1) as Excel — the print preview's Export to Excel: { fiscal_yr } → { success, filename, mime,
// data (base64 .xlsx) } — 400 when the year has not been annualized.
$app->post('/print/bir1604c/excel', function ($request, $response, $args) {
    try {
        $svc = new Service\Bir1604cPrintService();
        $m   = $svc->model($request->getParsedBody() ?: []);

        return $response->withJson(['success' => true, 'filename' => 'BIR1604C-Alphalist-' . (int) ($m['data']['year'] ?? 0) . '.xlsx',
            'mime' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'data' => base64_encode($svc->xlsx($m))]);
    } catch (\InvalidArgumentException $e) {
        return $response->withJson(['success' => false, 'message' => $e->getMessage()], 400);
    } catch (\Throwable $e) {
        LogError('POST /print/bir1604c/excel ' . $e->getMessage());

        return $response->withJson(['success' => false, 'message' => 'Internal server error'], 500);
    }
})->add($accessMiddleware)->add($jwtMiddleware);

// BIR 1604-E of a year (Remittance List), prefilled for the print preview's Edit Form (Bir1604ePrintService::prefill()): ?year= → { success,
// data: { editable (quarters: date / bank / TRA / penalties), locked: { quarters [4 × tax, remit_dvs], payees, agent_* } } } — 400 for a year without EWT.
$app->get('/print/prefill/bir1604e', function ($request, $response, $args) {
    try {
        return $response->withJson(['success' => true, 'data' => (new Service\Bir1604ePrintService())->prefill((int) ($request->getQueryParams()['year'] ?? 0))]);
    } catch (\InvalidArgumentException $e) {
        return $response->withJson(['success' => false, 'message' => $e->getMessage()], 400);
    } catch (\Throwable $e) {
        LogError('GET /print/prefill/bir1604e ' . $e->getMessage());

        return $response->withJson(['success' => false, 'message' => 'Internal server error'], 500);
    }
})->add($accessMiddleware)->add($jwtMiddleware);

// The 1604-E's alphalist of payees (Schedule 3) as Excel — the print preview's "Alphalist (Excel)": { fiscal_yr } → { success, filename, mime,
// data (base64 .xlsx) } — 400 for a year without EWT.
$app->post('/print/bir1604e/excel', function ($request, $response, $args) {
    try {
        $svc = new Service\Bir1604ePrintService();
        $m   = $svc->model($request->getParsedBody() ?: []);

        return $response->withJson(['success' => true, 'filename' => 'BIR1604E-Alphalist-' . (int) ($m['data']['year'] ?? 0) . '.xlsx',
            'mime' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'data' => base64_encode($svc->xlsx($m))]);
    } catch (\InvalidArgumentException $e) {
        return $response->withJson(['success' => false, 'message' => $e->getMessage()], 400);
    } catch (\Throwable $e) {
        LogError('POST /print/bir1604e/excel ' . $e->getMessage());

        return $response->withJson(['success' => false, 'message' => 'Internal server error'], 500);
    }
})->add($accessMiddleware)->add($jwtMiddleware);

// Current holder of a signatory role: ?role=FMD%20Department%20Manager → { success, name|null }
// name is "FIRST M. LAST[, SUFFIX]"; add &format=first_last for just "FIRST LAST" (what the CBA prints for the
// FMD Department Manager — the user holding that uac.user_levels role, first_name + last_name of uac.users).
$app->get('/print/resolve-signatory', function ($request, $response, $args) {
    try {
        $query = $request->getQueryParams();
        $role  = trim((string) ($query['role'] ?? ''));
        if (!in_array($role, PrintService::SIGNATORY_ROLES, true)) {
            return $response->withJson(['success' => false, 'message' => 'Unsupported role.'], 400);
        }
        $firstLastOnly = (string) ($query['format'] ?? '') === 'first_last';

        return $response->withJson(['success' => true, 'name' => PrintService::resolveSignatoryName($role, $firstLastOnly)]);
    } catch (\Throwable $e) {
        LogError('GET /print/resolve-signatory ' . $e->getMessage());

        return $response->withJson(['success' => false, 'message' => 'Internal server error'], 500);
    }
})->add($accessMiddleware)->add($jwtMiddleware);
