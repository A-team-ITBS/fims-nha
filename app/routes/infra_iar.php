<?php

namespace PHPMaker2024\FIMS;

use PHPMaker2024\FIMS\Service\InfraIarService;

$InfraIarService = new InfraIarService();

// Who is asking (Regional / District office, Accounting Department, administrator): the Infrastructure tab routes below show a Regional / District
// user their own offices' projects only and keep the Accounting Department to the pro-forma JEV — InfraIarService::forUser(). It runs AFTER the JWT
// middleware (it is added before it, so Slim runs it after) because it reads the user id that middleware sets.
$infraUser = function (\Psr\Http\Message\ServerRequestInterface $request, \Psr\Http\Server\RequestHandlerInterface $handler) use ($InfraIarService) {
    $InfraIarService->forUser((int) $request->getAttribute('user_id'));

    return $handler->handle($request);
};

// IAR Module — Infrastructure tab (fims.statement_work_accomplishments). Account Code search: GET /po-dr/accounts?all=1&search=

// What the page offers the logged-in user: { role, add, edit, proforma, status } — Regional / District office, Accounting Department, administrator (InfraIarService::capabilities())
$app->get('/infra-iar/me', function ($request, $response, $args) use ($InfraIarService) {
    return $response->withJson(['success' => true, 'data' => $InfraIarService->capabilities((int) $request->getAttribute('user_id'))]);
})->add($jwtMiddleware);

// List (paginated; ?search= on the IAR no., RFA no., project, location, program, contractor, work items)
$app->get('/infra-iar/list', function ($request, $response, $args) use ($InfraIarService) {
    $params = $request->getQueryParams();

    return $response->withJson($InfraIarService->fetchAlls(
        isset($params['page']) ? (int) $params['page'] : 1,
        isset($params['limit']) ? (int) $params['limit'] : 10,
        (string) ($params['search'] ?? ''),
        (string) ($params['rc_id'] ?? ''),        // filter: Regional Office/District Office
        (string) ($params['vendor_id'] ?? ''),    // filter: Contractor
        (string) ($params['status'] ?? '')        // a card: ongoing | transfer | completed | pending_jev
    ));
})->add($infraUser)->add($jwtMiddleware);

// Upload MOA/Transfer (Infrastructure tab → Actions): the Project Reference and the MOA / transfer documents.
$app->get('/infra-iar/moa', function ($request, $response, $args) use ($InfraIarService) {
    $params = $request->getQueryParams();

    return $response->withJson($InfraIarService->moaRead((int) ($params['id'] ?? 0)));
})->add($infraUser)->add($jwtMiddleware);

$app->post('/infra-iar/moa-save', function ($request, $response, $args) use ($InfraIarService) {
    $params = $request->getQueryParams();
    $result = $InfraIarService->moaSave((int) ($params['id'] ?? 0), $request->getParsedBody() ?: [], (int) $request->getAttribute('user_id'));

    return $response->withJson($result, $result['httpCode'] ?? ($result['success'] ? 200 : 400));
})->add($infraUser)->add($jwtMiddleware);

// Edit the Project Reference (the Project Code of the lifecycle pages): body { reference_number }.
$app->post('/infra-iar/reference-save', function ($request, $response, $args) use ($InfraIarService) {
    $params = $request->getQueryParams();
    $body   = $request->getParsedBody() ?: [];
    $result = $InfraIarService->referenceSave((int) ($params['id'] ?? 0), (string) ($body['reference_number'] ?? ''));

    return $response->withJson($result, $result['httpCode'] ?? ($result['success'] ? 200 : 400));
})->add($infraUser)->add($jwtMiddleware);

// Merchandise Inventory → Ledger Card of a project (?id= the record): the project as transferred, the dispositions (awards recorded to the Sales Register) and the balance.
$app->get('/infra-iar/ledger-card', function ($request, $response, $args) use ($InfraIarService) {
    $params = $request->getQueryParams();

    return $response->withJson($InfraIarService->ledgerCard((int) ($params['id'] ?? 0)));
})->add($jwtMiddleware);

// The cards of the Infrastructure tab: { ongoing, for_transfer, completed } by physical accomplishment.
$app->get('/infra-iar/summary', function ($request, $response, $args) use ($InfraIarService) {
    return $response->withJson($InfraIarService->infraSummary());
})->add($infraUser)->add($jwtMiddleware);

// Values of the list's Regional Office/District Office and Contractor filter dropdowns
$app->get('/infra-iar/filter-options', function ($request, $response, $args) use ($InfraIarService) {
    return $response->withJson($InfraIarService->filterOptions());
})->add($infraUser)->add($jwtMiddleware);

// RFA picker: approved Infrastructure RFAs without a PO that have no IAR yet, with the project details to load
$app->get('/infra-iar/rfas', function ($request, $response, $args) use ($InfraIarService) {
    $params = $request->getQueryParams();

    return $response->withJson($InfraIarService->searchRfas((string) ($params['search'] ?? '')));
})->add($infraUser)->add($jwtMiddleware);

// Read one (?id=)
$app->get('/infra-iar/read', function ($request, $response, $args) use ($InfraIarService) {
    $params = $request->getQueryParams();
    $result = $InfraIarService->fetchById((int) ($params['id'] ?? 0));

    return $response->withJson($result, $result['httpCode'] ?? ($result['success'] ? 200 : 404));
})->add($infraUser)->add($jwtMiddleware);

// History of a record's details (?id=): the changes logged in the UAC audit trail (uac.audit_logs)
$app->get('/infra-iar/history', function ($request, $response, $args) use ($InfraIarService) {
    $result = $InfraIarService->history((int) ($request->getQueryParams()['id'] ?? 0));

    return $response->withJson($result, $result['success'] ? 200 : 404);
})->add($infraUser)->add($jwtMiddleware);

// Add
$app->post('/infra-iar/add', function ($request, $response, $args) use ($InfraIarService) {
    $result = $InfraIarService->create($request->getParsedBody() ?: [], (int) $request->getAttribute('user_id'));

    return $response->withJson($result, $result['httpCode'] ?? ($result['success'] ? 201 : 400));
})->add($infraUser)->add($jwtMiddleware);

// Update (?id=) — location, project cost, dates, contract duration and the Statement of Work items only
$app->put('/infra-iar/update', function ($request, $response, $args) use ($InfraIarService) {
    $params = $request->getQueryParams();
    $result = $InfraIarService->update((int) ($params['id'] ?? 0), $request->getParsedBody() ?: [], (int) $request->getAttribute('user_id'));

    return $response->withJson($result, $result['httpCode'] ?? ($result['success'] ? 200 : 400));
})->add($infraUser)->add($jwtMiddleware);

// Add Accomplishment (?id=): one more Statement of Work item { description, cost, accomplishment_pct } without opening the whole edit
$app->post('/infra-iar/add-accomplishment', function ($request, $response, $args) use ($InfraIarService) {
    $params = $request->getQueryParams();
    $result = $InfraIarService->addAccomplishment((int) ($params['id'] ?? 0), $request->getParsedBody() ?: [], (int) $request->getAttribute('user_id'));

    return $response->withJson($result, $result['httpCode'] ?? ($result['success'] ? 200 : 400));
})->add($infraUser)->add($jwtMiddleware);

// Pro-forma JEV (?id=): each account entry is a debit, the total is credited to the contractor's AP sub-ledger, else "Account Payable 1" (2-01-01-010-01)
$app->get('/infra-iar/proforma', function ($request, $response, $args) use ($InfraIarService) {
    $params = $request->getQueryParams();
    $result = $InfraIarService->proforma((int) ($params['id'] ?? 0));

    return $response->withJson($result, $result['success'] ? 200 : 404);
})->add($infraUser)->add($jwtMiddleware);

// Submit the pro-forma as a Journal Entry Voucher — the same creation and auto-submit for approval as POST /po-dr/proforma-submit.
// body: { id, jev_date, fiscal_yr, book_id, particulars?, lines[] }. The JEV is recorded on the infrastructure IAR (jev_id / jev_no);
// a record that already has one cannot be submitted again (409).
$app->post('/infra-iar/proforma-submit', function ($request, $response, $args) use ($InfraIarService) {
    try {
        $body = $request->getParsedBody() ?: [];
        $id   = (int) ($body['id'] ?? 0);
        if ($id <= 0) {
            return $response->withJson(['success' => false, 'message' => 'The infrastructure IAR is required.'], 400);
        }
        if ($denied = $InfraIarService->deny('proforma', $id)) {
            return $response->withJson($denied, $denied['httpCode']);
        }
        if ($done = $InfraIarService->jevOf($id)) {
            return $response->withJson(['success' => false, 'message' => "The pro-forma was already submitted as Journal Entry Voucher {$done['jev_no']}.", 'data' => $done], 409);
        }
        $uid     = (int) $request->getAttribute('user_id');
        $voucher = new \PHPMaker2024\FIMS\Service\DisbursementVoucherService();
        $result  = $voucher->createStandaloneJev($body, $uid);
        if (!empty($result['success'])) {
            $jevId = (int) $result['data']['jev_id'];
            $InfraIarService->linkJev($id, $jevId, (string) $result['data']['jev_no']);
            $sub = $voucher->changeJevStatus($jevId, 'FOR_SECTION_CHIEF', $uid);   // DRAFT -> FOR_SECTION_CHIEF
            if (!empty($sub['success'])) {
                $result['data']['status'] = 'FOR_SECTION_CHIEF';
                $result['message']        = 'Journal Entry Voucher ' . $result['data']['jev_no'] . ' created and submitted for approval.';
            } else {
                $result['message'] = 'Journal Entry Voucher ' . $result['data']['jev_no'] . ' was created as a draft, but could not be submitted for approval: ' . ($sub['message'] ?? 'unknown error');
            }
        }

        return $response->withJson($result, $result['httpCode'] ?? ($result['success'] ? 200 : 400));
    } catch (\Exception $e) {
        LogError('POST /infra-iar/proforma-submit ' . $e->getMessage());

        return $response->withJson(['success' => false, 'message' => 'Internal server error'], 500);
    }
})->add($infraUser)->add($jwtMiddleware);

// The cards of the Work In Process page for ONE category (?account= a WIP sub-ledger; empty = all): { ongoing, for_transfer, completed } (counts)
$app->get('/infra-iar/wip-summary', function ($request, $response, $args) use ($InfraIarService) {
    $params = $request->getQueryParams();

    return $response->withJson($InfraIarService->wipSummary((string) ($params['account'] ?? '')));
})->add($jwtMiddleware);

// Merchandise Inventory page: the projects transferred to Completed Development for Sale (Land / Building) — one row per project.
// ?account= a tab (1-04-01-010-01 | -02), ?book_id= (the transfer JEV's book), ?rc_id= (Regional Office/District Office)
$app->get('/infra-iar/merchandise-inventory', function ($request, $response, $args) use ($InfraIarService) {
    $params = $request->getQueryParams();

    return $response->withJson($InfraIarService->merchandiseInventory(
        isset($params['page']) ? (int) $params['page'] : 1,
        isset($params['limit']) ? (int) $params['limit'] : 10,
        (string) ($params['search'] ?? ''),
        (string) ($params['account'] ?? ''),
        (string) ($params['book_id'] ?? ''),
        (string) ($params['rc_id'] ?? '')
    ));
})->add($jwtMiddleware);

// The tabs of the Merchandise Inventory page
$app->get('/infra-iar/mi-categories', function ($request, $response, $args) use ($InfraIarService) {
    return $response->withJson($InfraIarService->miCategories());
})->add($jwtMiddleware);

// Values of the Merchandise Inventory page's Book and Region filter dropdowns
$app->get('/infra-iar/mi-filter-options', function ($request, $response, $args) use ($InfraIarService) {
    return $response->withJson($InfraIarService->miFilterOptions());
})->add($jwtMiddleware);

// Construction in Progress page: the records whose submitted pro-forma JEV carries a CIP account — like work-in-process, but ONE list (no ?account= tab)
$app->get('/infra-iar/construction-in-progress', function ($request, $response, $args) use ($InfraIarService) {
    $params = $request->getQueryParams();

    return $response->withJson($InfraIarService->constructionInProgress(
        isset($params['page']) ? (int) $params['page'] : 1,
        isset($params['limit']) ? (int) $params['limit'] : 10,
        (string) ($params['search'] ?? ''),
        (string) ($params['account'] ?? ''),      // a tab: one CIP account (the record's stored category)
        (string) ($params['book_id'] ?? ''),
        (string) ($params['rc_id'] ?? ''),
        (string) ($params['status'] ?? '')        // the card clicked, by PHYSICAL accomplishment: ongoing (under 100%) | transfer (90%+) | completed (100%)
    ));
})->add($jwtMiddleware);

// The cards of the Construction in Progress page for ONE category (?account=; empty = all): { ongoing, for_transfer, completed } — by physical accomplishment
$app->get('/infra-iar/cip-summary', function ($request, $response, $args) use ($InfraIarService) {
    $params = $request->getQueryParams();

    return $response->withJson($InfraIarService->cipSummary((string) ($params['account'] ?? '')));
})->add($jwtMiddleware);

// The tabs of the Construction in Progress page: the CIP categories
$app->get('/infra-iar/cip-categories', function ($request, $response, $args) use ($InfraIarService) {
    return $response->withJson($InfraIarService->cipCategories());
})->add($jwtMiddleware);

$app->get('/infra-iar/cip-filter-options', function ($request, $response, $args) use ($InfraIarService) {
    return $response->withJson($InfraIarService->cipFilterOptions());
})->add($jwtMiddleware);

// Fixed Assets page: the projects transferred from Construction in Progress to Buildings / Leased Asset Improvements / Land / Other Structures / Other Land Improvements.
// Same query string as /infra-iar/merchandise-inventory (?account= a tab, ?book_id=, ?rc_id=, ?search=).
$app->get('/infra-iar/fixed-assets', function ($request, $response, $args) use ($InfraIarService) {
    $params = $request->getQueryParams();

    return $response->withJson($InfraIarService->fixedAssets(
        isset($params['page']) ? (int) $params['page'] : 1,
        isset($params['limit']) ? (int) $params['limit'] : 10,
        (string) ($params['search'] ?? ''),
        (string) ($params['account'] ?? ''),
        (string) ($params['book_id'] ?? ''),
        (string) ($params['rc_id'] ?? '')
    ));
})->add($jwtMiddleware);

// Fixed Assets page, "Depreciation Entries" tab: the submitted depreciation JEVs, latest period first (?category= an asset account, ?scope= fa | ip).
$app->get('/infra-iar/depreciation-entries', function ($request, $response, $args) use ($InfraIarService) {
    $params = $request->getQueryParams();

    return $response->withJson($InfraIarService->depreciationEntries((string) ($params['category'] ?? ''), (string) ($params['scope'] ?? 'fa')));
})->add($jwtMiddleware);

// The "Create JEV" window of one category's quarterly depreciation (?account=, ?year=, ?quarter=): book choices, particulars, Debit / Credit accounts and amount.
$app->get('/infra-iar/depreciation-proforma', function ($request, $response, $args) use ($InfraIarService) {
    $params = $request->getQueryParams();

    return $response->withJson($InfraIarService->depreciationProforma((string) ($params['account'] ?? ''), (int) ($params['year'] ?? 0), (int) ($params['quarter'] ?? 0)));
})->add($jwtMiddleware);

// Submit it as a Journal Entry Voucher (sent for approval). body: { account, year, quarter, book_id }
$app->post('/infra-iar/depreciation-submit', function ($request, $response, $args) use ($InfraIarService) {
    $result = $InfraIarService->depreciationSubmit($request->getParsedBody() ?: [], (int) $request->getAttribute('user_id'));

    return $response->withJson($result, $result['httpCode'] ?? ($result['success'] ? 200 : 400));
})->add($jwtMiddleware);
// Fixed Assets page cards: Total Fixed Assets / Accumulated Depreciation / Net Book Value and the breakdown by category.
$app->get('/infra-iar/fa-summary', function ($request, $response, $args) use ($InfraIarService) {
    return $response->withJson($InfraIarService->faSummary());
})->add($jwtMiddleware);

$app->get('/infra-iar/fa-categories', function ($request, $response, $args) use ($InfraIarService) {
    return $response->withJson($InfraIarService->faCategories());
})->add($jwtMiddleware);

// The cards under the MPLC tab: one per MPLC account { account_code, account_title, projects, total_amount }
$app->get('/infra-iar/fa-mplc-cards', function ($request, $response, $args) use ($InfraIarService) {
    return $response->withJson($InfraIarService->faMplcCards());
})->add($jwtMiddleware);

$app->get('/infra-iar/fa-filter-options', function ($request, $response, $args) use ($InfraIarService) {
    return $response->withJson($InfraIarService->faFilterOptions());
})->add($jwtMiddleware);

// Investment Property page: the projects transferred to 1-05-01-010 Land / 1-05-01-020 Buildings (approved transfers); same query string and columns as /infra-iar/fixed-assets.
$app->get('/infra-iar/investment-property', function ($request, $response, $args) use ($InfraIarService) {
    $params = $request->getQueryParams();

    return $response->withJson($InfraIarService->investmentProperty(
        isset($params['page']) ? (int) $params['page'] : 1,
        isset($params['limit']) ? (int) $params['limit'] : 10,
        (string) ($params['search'] ?? ''),
        (string) ($params['account'] ?? ''),
        (string) ($params['book_id'] ?? ''),
        (string) ($params['rc_id'] ?? '')
    ));
})->add($jwtMiddleware);

$app->get('/infra-iar/ip-categories', function ($request, $response, $args) use ($InfraIarService) {
    return $response->withJson($InfraIarService->ipCategories());
})->add($jwtMiddleware);

$app->get('/infra-iar/ip-filter-options', function ($request, $response, $args) use ($InfraIarService) {
    return $response->withJson($InfraIarService->ipFilterOptions());
})->add($jwtMiddleware);

// Property and Equipment for Distribution page: the projects transferred to 1-04-02-090-01 Land / 1-04-02-090-02 Building / Community Facilities.
// Same query string as /infra-iar/merchandise-inventory (?account= a tab, ?book_id=, ?rc_id=, ?search=).
$app->get('/infra-iar/property-distribution', function ($request, $response, $args) use ($InfraIarService) {
    $params = $request->getQueryParams();

    return $response->withJson($InfraIarService->propertyDistribution(
        isset($params['page']) ? (int) $params['page'] : 1,
        isset($params['limit']) ? (int) $params['limit'] : 10,
        (string) ($params['search'] ?? ''),
        (string) ($params['account'] ?? ''),
        (string) ($params['book_id'] ?? ''),
        (string) ($params['rc_id'] ?? '')
    ));
})->add($jwtMiddleware);

$app->get('/infra-iar/ped-categories', function ($request, $response, $args) use ($InfraIarService) {
    return $response->withJson($InfraIarService->pedCategories());
})->add($jwtMiddleware);

$app->get('/infra-iar/ped-filter-options', function ($request, $response, $args) use ($InfraIarService) {
    return $response->withJson($InfraIarService->pedFilterOptions());
})->add($jwtMiddleware);

// The billing progress of a project (?id= the SWA id) for the View window of Work-In-Process / Construction in Progress: { entries[{date, jev_no, jev_status, billed, running_total, particulars, label}], billed }
$app->get('/infra-iar/billing-progress', function ($request, $response, $args) use ($InfraIarService) {
    $result = $InfraIarService->billingProgress((int) ($request->getQueryParams()['id'] ?? 0));

    return $response->withJson($result, $result['success'] ? 200 : 404);
})->add($jwtMiddleware);

// Work-In-Process → Transfer to MI/PED: the data of the reclassification pro-forma (?id=) — the original JEV (book read-only), the old WIP account,
// the amount, the four Debit accounts and whether the project reached 90% of completion (paid / revised contract cost)
$app->get('/infra-iar/transfer-proforma', function ($request, $response, $args) use ($InfraIarService) {
    $params = $request->getQueryParams();
    $result = $InfraIarService->transferProforma((int) ($params['id'] ?? 0), ($params['kind'] ?? '') === 'fa' ? 'fa' : 'wip');   // ?kind=fa: Construction in Progress -> Fixed Assets

    return $response->withJson($result, $result['success'] ? 200 : 404);
})->add($jwtMiddleware);

// Submit the transfer: Debit the chosen new account, Credit the old WIP account, as a standalone JEV sent for approval (same creation as proforma-submit).
// body: { id, jev_date, debit_account, amount, particulars?, entries?[{account_code, debit, credit}] } — the book comes from the original JEV, 409 when already transferred. entries = the pro-forma as edited.
$app->post('/infra-iar/transfer-submit', function ($request, $response, $args) use ($InfraIarService) {
    try {
        $body = $request->getParsedBody() ?: [];
        $id   = (int) ($body['id'] ?? 0);
        if ($id <= 0) {
            return $response->withJson(['success' => false, 'message' => 'The infrastructure IAR is required.'], 400);
        }
        [$payload, $err] = $InfraIarService->prepareTransfer($id, $body, ($body['kind'] ?? '') === 'fa' ? 'fa' : 'wip');   // body.kind = 'fa': Transfer to Fixed Assets (Construction in Progress page)
        if ($err) {
            return $response->withJson(['success' => false, 'message' => $err[0]], $err[1]);
        }
        $account = $payload['_account'];
        $amount  = $payload['_amount'];
        $oldAcct = $payload['_old'] ?? $payload['lines'][1]['account_code'];   // the Credit = the old WIP account
        $lines   = $payload['lines'];
        unset($payload['_account'], $payload['_amount'], $payload['_old']);
        $uid     = (int) $request->getAttribute('user_id');
        $voucher = new \PHPMaker2024\FIMS\Service\DisbursementVoucherService();
        $result  = $voucher->createStandaloneJev($payload, $uid);
        if (!empty($result['success'])) {
            $jevId = (int) $result['data']['jev_id'];
            $InfraIarService->linkTransfer($id, $jevId, (string) $result['data']['jev_no'], $account, $amount, $oldAcct, $lines);
            $sub = $voucher->changeJevStatus($jevId, 'FOR_SECTION_CHIEF', $uid);   // DRAFT -> FOR_SECTION_CHIEF
            if (!empty($sub['success'])) {
                $result['data']['status'] = 'FOR_SECTION_CHIEF';
                $result['message']        = 'Journal Entry Voucher ' . $result['data']['jev_no'] . ' created and submitted for approval.';
            } else {
                $result['message'] = 'Journal Entry Voucher ' . $result['data']['jev_no'] . ' was created as a draft, but could not be submitted for approval: ' . ($sub['message'] ?? 'unknown error');
            }
        }

        return $response->withJson($result, $result['httpCode'] ?? ($result['success'] ? 200 : 400));
    } catch (\Exception $e) {
        LogError('POST /infra-iar/transfer-submit ' . $e->getMessage());

        return $response->withJson(['success' => false, 'message' => 'Internal server error'], 500);
    }
})->add($jwtMiddleware);

// ── Donated assets (Infrastructure IAR → Add Donated Asset): not based on an RFA — contractor, description, location, area, TCT, donated date, documents (Certification of Donation …)
//    and ONE permanent fixed-asset account entry. There is no pro-forma: saving creates the JEV (Debit that account, Credit 4-04-02-020 Donations in Kind) and sends it for approval;
//    the Fixed Assets page lists the asset once that JEV is approved.
// Options of the form: { accounts[{account_code, account_title, mplc}], books[{value, label, code}], offices[{value, label}], credit_account }
$app->get('/infra-iar/donated/options', function ($request, $response, $args) use ($InfraIarService) {
    return $response->withJson($InfraIarService->donatedOptions());
})->add($infraUser)->add($jwtMiddleware);

// The donated assets list (?page=, ?limit=, ?search=)
$app->get('/infra-iar/donated', function ($request, $response, $args) use ($InfraIarService) {
    $params = $request->getQueryParams();

    return $response->withJson($InfraIarService->donatedList(
        isset($params['page']) ? (int) $params['page'] : 1,
        isset($params['limit']) ? (int) $params['limit'] : 10,
        (string) ($params['search'] ?? ''),
        (string) ($params['rc_id'] ?? '')         // filter: Regional Office/District Office
    ));
})->add($infraUser)->add($jwtMiddleware);

// Read one with its documents (?id=)
$app->get('/infra-iar/donated/read', function ($request, $response, $args) use ($InfraIarService) {
    $params = $request->getQueryParams();
    $result = $InfraIarService->donatedRead((int) ($params['id'] ?? 0));

    return $response->withJson($result, $result['success'] ? 200 : 404);
})->add($infraUser)->add($jwtMiddleware);

// Add: { description, contractor, location, total_land_area, tct_number, donated_date, rc_id, book_id, particulars? (of the JEV), entries: [{account_code, debit, credit}] (ONE permanent fixed-asset debit + any other rows, balanced; the form pre-fills a credit of 4-04-02-020 Donations in Kind), multiple_node_id (the documents, uploaded first) }.
// Saves the donated asset and AT ONCE creates its Journal Entry Voucher (the entries as entered, in the chosen book) and sends it for
// approval — no pro-forma. When the JEV cannot be created the asset is not kept: the add is undone and the reason returned.
$app->post('/infra-iar/donated/add', function ($request, $response, $args) use ($InfraIarService) {
    try {
        $body   = $request->getParsedBody() ?: [];
        $uid    = (int) $request->getAttribute('user_id');
        $result = $InfraIarService->donatedCreate($body, $uid);
        if (empty($result['success'])) {
            return $response->withJson($result, 400);
        }
        $id  = (int) $result['data']['id'];
        $rc    = (string) ($body['rc_id'] ?? '');
        $num   = fn ($v) => (float) str_replace(',', '', (string) ($v ?? 0));
        $lines = array_map(fn ($e) => ['account_code' => trim((string) ($e['account_code'] ?? '')), 'rc_id' => $rc, 'debit' => $num($e['debit'] ?? 0), 'credit' => $num($e['credit'] ?? 0)], array_values(array_filter($body['entries'] ?? [], 'is_array')));
        [$payload, $err] = $InfraIarService->prepareDonatedJev($id, ['book_id' => $body['book_id'] ?? '', 'particulars' => $body['particulars'] ?? '', 'lines' => $lines]);        if ($err) {
            $InfraIarService->donatedDelete($id);

            return $response->withJson(['success' => false, 'message' => $err[0]], $err[1]);
        }
        $account = $payload['_account'];
        $amount  = $payload['_amount'];
        unset($payload['_account'], $payload['_amount']);
        $voucher = new \PHPMaker2024\FIMS\Service\DisbursementVoucherService();
        $jev     = $voucher->createStandaloneJev($payload, $uid);
        if (empty($jev['success'])) {
            $InfraIarService->donatedDelete($id);   // no JEV, no donated asset

            return $response->withJson(['success' => false, 'message' => 'The donated asset was not saved: the Journal Entry Voucher could not be created. ' . ($jev['errors'][0] ?? $jev['message'] ?? '')], $jev['httpCode'] ?? 400);
        }
        $jevId = (int) $jev['data']['jev_id'];
        $InfraIarService->linkDonatedJev($id, $jevId, (string) $jev['data']['jev_no'], $account, $amount, $lines);
        $sub = $voucher->changeJevStatus($jevId, 'FOR_SECTION_CHIEF', $uid);   // DRAFT -> FOR_SECTION_CHIEF
        $msg = "Donated asset {$result['data']['swa_number']} added; Journal Entry Voucher {$jev['data']['jev_no']} created and "
             . (!empty($sub['success']) ? 'submitted for approval.' : 'saved as a draft (it could not be submitted for approval: ' . ($sub['message'] ?? 'unknown error') . ').');

        return $response->withJson(['success' => true, 'message' => $msg, 'data' => $result['data'] + ['jev_id' => $jevId, 'jev_no' => $jev['data']['jev_no']]], 201);
    } catch (\Exception $ex) {
        LogError('POST /infra-iar/donated/add ' . $ex->getMessage());

        return $response->withJson(['success' => false, 'message' => 'Internal server error'], 500);
    }
})->add($infraUser)->add($jwtMiddleware);

// Update (?id=): the details (+ center / entry until the JEV is submitted); { multiple_node_id } alone only attaches the documents
$app->put('/infra-iar/donated/update', function ($request, $response, $args) use ($InfraIarService) {
    $params = $request->getQueryParams();
    $result = $InfraIarService->donatedUpdate((int) ($params['id'] ?? 0), $request->getParsedBody() ?: [], (int) $request->getAttribute('user_id'));

    return $response->withJson($result, $result['success'] ? 200 : 400);
})->add($infraUser)->add($jwtMiddleware);

// Edit → more documents (?id=): body { file_data: [{document_name, link}] } — joins them to the donated asset's own document batch (the shared upload service is not used for this)
$app->post('/infra-iar/donated/documents', function ($request, $response, $args) use ($InfraIarService) {
    $params = $request->getQueryParams();
    $body   = $request->getParsedBody() ?: [];
    $result = $InfraIarService->donatedAddDocuments((int) ($params['id'] ?? 0), is_array($body['file_data'] ?? null) ? $body['file_data'] : [], (int) $request->getAttribute('user_id'));

    return $response->withJson($result, $result['success'] ? 201 : 400);
})->add($infraUser)->add($jwtMiddleware);

// Disposed asset (Fixed Assets / Investment Property → Actions → Disposed Asset). The pro-forma JEV (?id=): the asset's OLD accounting entries reversed (debit ↔ credit), the books,
// the default book (the transfer JEV's); once disposed, the disposal JEV's own lines (read only).
$app->get('/infra-iar/disposal-proforma', function ($request, $response, $args) use ($InfraIarService) {
    $params = $request->getQueryParams();
    $result = $InfraIarService->disposalProforma((int) ($params['id'] ?? 0));

    return $response->withJson($result, $result['success'] ? 200 : 404);
})->add($jwtMiddleware);

// Submit the disposal pro-forma: creates the JEV, sends it for approval and sets the asset's status to Demolished.
// body: { id, book_id, particulars?, lines[{account_code, debit, credit}] } — the entries must balance and credit the asset's account; 409 when already disposed.
$app->post('/infra-iar/disposal-submit', function ($request, $response, $args) use ($InfraIarService) {
    try {
        $body = $request->getParsedBody() ?: [];
        $id   = (int) ($body['id'] ?? 0);
        if ($id <= 0) {
            return $response->withJson(['success' => false, 'message' => 'The asset is required.'], 400);
        }
        [$payload, $err] = $InfraIarService->prepareDisposal($id, $body);
        if ($err) {
            return $response->withJson(['success' => false, 'message' => $err[0]], $err[1]);
        }
        $amount = $payload['_amount'];
        unset($payload['_amount']);
        $uid     = (int) $request->getAttribute('user_id');
        $voucher = new \PHPMaker2024\FIMS\Service\DisbursementVoucherService();
        $result  = $voucher->createStandaloneJev($payload, $uid);
        if (!empty($result['success'])) {
            $jevId = (int) $result['data']['jev_id'];
            $InfraIarService->linkDisposal($id, $jevId, (string) $result['data']['jev_no'], $payload['lines'], $amount, $uid);
            $sub = $voucher->changeJevStatus($jevId, 'FOR_SECTION_CHIEF', $uid);   // DRAFT -> FOR_SECTION_CHIEF
            $result['message'] = 'Journal Entry Voucher ' . $result['data']['jev_no'] . ' created and ' . (!empty($sub['success']) ? 'submitted for approval' : 'saved as a draft (it could not be submitted for approval: ' . ($sub['message'] ?? 'unknown error') . ')') . '; the asset is now Demolished.';
        }

        return $response->withJson($result, $result['httpCode'] ?? ($result['success'] ? 200 : 400));
    } catch (\Exception $e) {
        LogError('POST /infra-iar/disposal-submit ' . $e->getMessage());

        return $response->withJson(['success' => false, 'message' => 'Internal server error'], 500);
    }
})->add($jwtMiddleware);
// The SWA number the next record will get (shown read-only in the Add form; the number is assigned again when saving)
$app->get('/infra-iar/next-number', function ($request, $response, $args) use ($InfraIarService) {
    return $response->withJson(['success' => true, 'data' => ['swa_number' => $InfraIarService->nextSwaNumber()]]);
})->add($jwtMiddleware);

// Work in Process page: the infrastructure records whose pro-forma JEV was submitted and carries the Work-in-Process account (1-04-03-020) — one row per project
$app->get('/infra-iar/work-in-process', function ($request, $response, $args) use ($InfraIarService) {
    $params = $request->getQueryParams();

    return $response->withJson($InfraIarService->workInProcess(
        isset($params['page']) ? (int) $params['page'] : 1,
        isset($params['limit']) ? (int) $params['limit'] : 10,
        (string) ($params['search'] ?? ''),
        (string) ($params['account'] ?? ''),      // a tab: one WIP sub-ledger (1-04-03-020-01 …)
        (string) ($params['book_id'] ?? ''),      // filter: Book of Accounts
        (string) ($params['rc_id'] ?? ''),        // filter: Region (Regional Office/District Office)
        (string) ($params['status'] ?? '')        // the card clicked: ongoing (default) | transfer (90%+, not transferred) | completed (transferred, or 100% paid)
    ));
})->add($jwtMiddleware);

// Values of the Work in Process page's Book and Region filter dropdowns
$app->get('/infra-iar/wip-filter-options', function ($request, $response, $args) use ($InfraIarService) {
    return $response->withJson($InfraIarService->wipFilterOptions());
})->add($jwtMiddleware);

// The tabs of the Work in Process page: the WIP sub-ledgers
$app->get('/infra-iar/wip-categories', function ($request, $response, $args) use ($InfraIarService) {
    return $response->withJson($InfraIarService->wipCategories());
})->add($jwtMiddleware);
