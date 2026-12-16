<?php

namespace PHPMaker2024\FIMS;

use PHPMaker2024\FIMS\Service\CibrService;

$CibrService = new CibrService();

// Paginated list — app/pages/cibr-page.php's own table + summary cards. Optional: page, limit,
// bank_account_id, status, date_from, date_to, search, sort_by (cibr_number|transaction_date|
// total_amount), sort_dir. Scoped to the caller's own office (plus its descendants) via
// GlobalService::getUserRcScope() — a superadmin sees every office's.
$app->get('/cibr/list', function ($request, $response, $args) use ($CibrService) {
    try {
        $result = $CibrService->fetchList($request->getQueryParams(), (int) $request->getAttribute('user_id'));

        return $response->withJson($result, $result['success'] ? 200 : 500);
    } catch (\Exception $e) {
        LogError('GET /cibr/list '.$e->getMessage());

        return $response->withJson(['success' => false, 'message' => 'Internal server error'], 500);
    }
})->add($jwtMiddleware);

// One entry + its linked Disbursement Vouchers.
$app->get('/cibr/read/{id}', function ($request, $response, $args) use ($CibrService) {
    try {
        $result = $CibrService->fetchEntry((string) $args['id']);

        return $response->withJson($result, $result['success'] ? 200 : ($result['httpCode'] ?? 400));
    } catch (\Exception $e) {
        LogError('GET /cibr/read/{id} '.$e->getMessage());

        return $response->withJson(['success' => false, 'message' => 'Internal server error'], 500);
    }
})->add($jwtMiddleware);

// Bank account options — the page's own "Bank Account" filter, and the eventual form's picker.
// ?all=1 includes inactive accounts (default: active only).
$app->get('/cibr/bank-accounts', function ($request, $response, $args) use ($CibrService) {
    try {
        $all = filter_var($request->getQueryParams()['all'] ?? false, FILTER_VALIDATE_BOOLEAN);
        $result = $CibrService->fetchBankAccounts($all);

        return $response->withJson($result, $result['success'] ? 200 : 500);
    } catch (\Exception $e) {
        LogError('GET /cibr/bank-accounts '.$e->getMessage());

        return $response->withJson(['success' => false, 'message' => 'Internal server error'], 500);
    }
})->add($jwtMiddleware);

// Disbursement Vouchers a new/edited CIBR entry may register: RELEASED and not already linked to
// ANOTHER entry. ?bank_account_id narrows to DVs paid from that account; ?exclude_cibr_id (editing
// an existing entry) keeps that entry's own already-linked DVs in the list too.
$app->get('/cibr/eligible-dvs', function ($request, $response, $args) use ($CibrService) {
    try {
        $params = $request->getQueryParams();
        $bankAccountId = isset($params['bank_account_id']) && $params['bank_account_id'] !== ''
            ? (int) $params['bank_account_id'] : null;
        $excludeCibrId = isset($params['exclude_cibr_id']) && $params['exclude_cibr_id'] !== ''
            ? (string) $params['exclude_cibr_id'] : null;
        $result = $CibrService->fetchEligibleDvs($bankAccountId, $excludeCibrId, (string) ($params['search'] ?? ''));

        return $response->withJson($result, $result['success'] ? 200 : 500);
    } catch (\Exception $e) {
        LogError('GET /cibr/eligible-dvs '.$e->getMessage());

        return $response->withJson(['success' => false, 'message' => 'Internal server error'], 500);
    }
})->add($jwtMiddleware);

// Create a new CIBR entry — body: { transaction_date, dv_ids[], status? (DRAFT|POSTED, default
// DRAFT), reference_number?, particulars?, beginning_balance? }. bank_account_id is NEVER supplied
// by the caller — it's derived from the DVs' own released checks, which must all agree on one.
$app->post('/cibr/add', function ($request, $response, $args) use ($CibrService) {
    try {
        $body = $request->getParsedBody() ?? [];
        $result = $CibrService->create($body, (int) $request->getAttribute('user_id'));

        return $response->withJson($result, $result['success'] ? 201 : 422);
    } catch (\Exception $e) {
        LogError('POST /cibr/add '.$e->getMessage());

        return $response->withJson(['success' => false, 'message' => 'Internal server error'], 500);
    }
})->add($jwtMiddleware);

// Update a DRAFT entry — same body shape as add; replaces its linked DV set. Refused once the
// entry is no longer DRAFT.
$app->put('/cibr/update/{id}', function ($request, $response, $args) use ($CibrService) {
    try {
        $body = $request->getParsedBody() ?? [];
        $result = $CibrService->update((string) $args['id'], $body, (int) $request->getAttribute('user_id'));

        return $response->withJson($result, $result['success'] ? 200 : 422);
    } catch (\Exception $e) {
        LogError('PUT /cibr/update/{id} '.$e->getMessage());

        return $response->withJson(['success' => false, 'message' => 'Internal server error'], 500);
    }
})->add($jwtMiddleware);

// Post a DRAFT entry to the register — finalizes it, locking out further edits.
$app->patch('/cibr/post/{id}', function ($request, $response, $args) use ($CibrService) {
    try {
        $result = $CibrService->postEntry((string) $args['id'], (int) $request->getAttribute('user_id'));

        return $response->withJson($result, $result['success'] ? 200 : 409);
    } catch (\Exception $e) {
        LogError('PATCH /cibr/post/{id} '.$e->getMessage());

        return $response->withJson(['success' => false, 'message' => 'Internal server error'], 500);
    }
})->add($jwtMiddleware);

// Delete a DRAFT entry — releases its linked DVs (cibr_id back to NULL) and removes the header row.
$app->delete('/cibr/delete/{id}', function ($request, $response, $args) use ($CibrService) {
    try {
        $result = $CibrService->delete((string) $args['id']);

        return $response->withJson($result, $result['success'] ? 200 : 409);
    } catch (\Exception $e) {
        LogError('DELETE /cibr/delete/{id} '.$e->getMessage());

        return $response->withJson(['success' => false, 'message' => 'Internal server error'], 500);
    }
})->add($jwtMiddleware);
