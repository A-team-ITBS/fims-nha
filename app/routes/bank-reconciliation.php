<?php
// __BASE__/app/routes/bank-reconciliation.php
// Backs app/pages/bank-reconciliation-page.php — see app/services/BankReconciliationService.php.
namespace PHPMaker2024\FIMS;

$app->get("/bank-reconciliation/list", function ($request, $response) {
    $service = new Service\BankReconciliationService();
    return $response->withHeader('Content-Type', 'application/json')->write($service->getList($request->getQueryParams()));
});

$app->get("/bank-reconciliation/bank-accounts", function ($request, $response) {
    $service = new Service\BankReconciliationService();
    return $response->withHeader('Content-Type', 'application/json')->write($service->getBankAccounts());
});

$app->get("/bank-reconciliation/book-balance", function ($request, $response) {
    $params = $request->getQueryParams();
    $service = new Service\BankReconciliationService();
    return $response->withHeader('Content-Type', 'application/json')->write($service->getBookBalance($params['bank_account_id'] ?? 0, $params['as_of_date'] ?? date('Y-m-d')));
});

$app->get("/bank-reconciliation/history/{bank_account_id}", function ($request, $response, $args) {
    $service = new Service\BankReconciliationService();
    return $response->withHeader('Content-Type', 'application/json')->write($service->getHistory($args['bank_account_id']));
});

$app->get("/bank-reconciliation/ledger", function ($request, $response) {
    $params = $request->getQueryParams();
    $service = new Service\BankReconciliationService();
    return $response->withHeader('Content-Type', 'application/json')->write(
        $service->getLedger($params['bank_account_id'] ?? 0, $params['period_start'] ?? date('Y-m-01'), $params['as_of_date'] ?? date('Y-m-d'))
    );
});

$app->post("/bank-reconciliation/{id}/manual-line", function ($request, $response, $args) {
    $data = $request->getParsedBody();
    $service = new Service\BankReconciliationService();
    return $response->withHeader('Content-Type', 'application/json')->write($service->addManualLine($args['id'], $data));
});

$app->delete("/bank-reconciliation/manual-line/{manual_line_id}", function ($request, $response, $args) {
    $service = new Service\BankReconciliationService();
    return $response->withHeader('Content-Type', 'application/json')->write($service->deleteManualLine($args['manual_line_id']));
});

$app->post("/bank-reconciliation/clear-item", function ($request, $response) {
    $data = $request->getParsedBody();
    $service = new Service\BankReconciliationService();
    return $response->withHeader('Content-Type', 'application/json')->write(
        $service->setCleared($data['bank_account_id'] ?? 0, $data['gl_id'] ?? 0, !empty($data['cleared']), $data['soa_transaction_id'] ?? null)
    );
});

$app->post("/bank-reconciliation/save", function ($request, $response) {
    $data = $request->getParsedBody();
    $service = new Service\BankReconciliationService();
    return $response->withHeader('Content-Type', 'application/json')->write($service->save($data));
});

$app->post("/bank-reconciliation/{id}/workflow", function ($request, $response, $args) {
    $data = $request->getParsedBody();
    $service = new Service\BankReconciliationService();
    return $response->withHeader('Content-Type', 'application/json')->write($service->workflow($args['id'], (string) ($data['action'] ?? '')));
});

$app->get("/bank-reconciliation/{id}/jev-preview", function ($request, $response, $args) {
    $service = new Service\BankReconciliationService();
    return $response->withHeader('Content-Type', 'application/json')->write($service->getJevPreview($args['id']));
});

// Prefill for the standard Journal Entry Voucher "Add" form — see
// app/pages/journal-entry-voucher.php::jaf_openAddFromBankReconciliation().
$app->get("/bank-reconciliation/{id}/jev-prefill", function ($request, $response, $args) {
    $service = new Service\BankReconciliationService();
    return $response->withHeader('Content-Type', 'application/json')->write($service->jevPrefill($args['id']));
});

// Links a JEV just created via that Add form back onto this reconciliation — see jaf_save()'s post-save callback.
$app->post("/bank-reconciliation/{id}/link-jev", function ($request, $response, $args) {
    $data = $request->getParsedBody();
    $service = new Service\BankReconciliationService();
    return $response->withHeader('Content-Type', 'application/json')->write($service->linkJev($args['id'], $data['jev_id'] ?? 0));
});

// Review chain for the adjusting JEV, driven from the reconciliation listing (one step per call).
$app->post("/bank-reconciliation/{id}/jev-advance", function ($request, $response, $args) {
    $service = new Service\BankReconciliationService();
    return $response->withHeader('Content-Type', 'application/json')->write($service->advanceJev($args['id'], (int) CurrentUserID()));
});

$app->get("/bank-reconciliation/{id}", function ($request, $response, $args) {
    $service = new Service\BankReconciliationService();
    return $response->withHeader('Content-Type', 'application/json')->write($service->getOne($args['id']));
});
