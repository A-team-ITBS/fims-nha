<?php

namespace PHPMaker2024\FIMS;

use PHPMaker2024\FIMS\Service\AgencyServices;

// =============================================================================
// Route file : agency.php
// Table      : fims.agency
// Base path  : /agency
//
// Endpoints
// ─────────────────────────────────────────────────────────────────────────────
//  GET    /agency/all          List all (no pagination, public — no JWT)
//  GET    /agency/list         Paginated list
//  GET    /agency/read/{id}    Read one
//  POST   /agency/add          Create
//  PATCH  /agency/update/{id}  Update
//  DELETE /agency/delete/{id}  Delete (SOFT delete — only sets deleted_at; refused while a fund record names the agency)
//
// The Funding Agency page (Agency -> General Ledger -> Subsidiary Ledger) — all JWT:
//  GET    /agency/register                 The register: ?search & status (active|inactive|all) & page & limit; rows carry the agency's GL / SL account (gl_account_*, sl_account_*) + fund_count, and a summary
//  GET    /agency/gl-options               GL accounts to pick from (?search): Active chart-of-accounts accounts whose code has 4 segments (x-xx-xx-xxx)
//  GET    /agency/sl-options/{gl_id}       SL accounts of that GL account (?search): its Active children with the 5th segment (x-xx-xx-xxx-xx); {gl_id} = the GL's chart_of_accounts.account_id
//  The agency's GL / SL are saved with POST /agency/add and PATCH /agency/update/{id}: coa_account_id (the GL's account_id) and sl_code (the SL's account_id), both optional; fund_cluster is free text.
//  Its bank account too: bank_account_id (a fims.bank_accounts id, optional — '' / null clears it; 400 when it matches no bank account; "02 - alter_table/110"). The register rows carry
//  bank_account_number / bank_account_name / bank_name / bank_account_type; /agency/all (public) carries only the bank_account_id.
//  POST /agency/add also takes auto_ledger (+ sl_title): the agency gets its own sub-ledger under its GL (Accounts Payable when no GL is sent), titled with its name — see AgencyServices::create().
// =============================================================================

$Services = new AgencyServices();

// Fetch all — no pagination
$app->get('/agency/all', function ($request, $response, $args) use ($Services) {
    try {
        $result = $Services->fetchAlls();

        return $response->withJson($result);
    } catch (\Exception $e) {
        return $response->withJson([
            'success' => false,
            'message' => $e->getMessage(),
        ], 400);
    }
});

// Fetch all (with pagination)
$app->get('/agency/list', function ($request, $response, $args) use ($Services) {
    try {
        $params = $request->getQueryParams();
        $page = isset($params['page']) ? (int) $params['page'] : 1;
        $limit = isset($params['limit']) ? (int) $params['limit'] : 10;

        $result = $Services->fetchAlls($page, $limit);

        return $response->withJson($result);
    } catch (\Exception $e) {
        return $response->withJson([
            'success' => false,
            'message' => $e->getMessage(),
        ], 400);
    }
})->add($jwtMiddleware);

// Read one
$app->get('/agency/read/{id}', function ($request, $response, $args) use ($Services) {
    try {
        $result = $Services->fetchById($args['id']);

        return $response->withJson($result, $result['success'] ? 200 : 404);
    } catch (\Exception $e) {
        return $response->withJson([
            'success' => false,
            'message' => $e->getMessage(),
        ], 400);
    }
})->add($jwtMiddleware);

// Add
$app->post('/agency/add', function ($request, $response, $args) use ($Services) {
    try {
        $body = $request->getParsedBody();
        $result = $Services->create($body);

        return $response->withJson($result, $result['success'] ? 201 : 422);
    } catch (\Exception $e) {
        return $response->withJson([
            'success' => false,
            'message' => $e->getMessage(),
        ], 400);
    }
})->add($jwtMiddleware);

// Update
$app->patch('/agency/update/{id}', function ($request, $response, $args) use ($Services) {
    try {
        $body = $request->getParsedBody();
        $result = $Services->update($args['id'], $body);

        return $response->withJson($result, $result['success'] ? 200 : 422);
    } catch (\Exception $e) {
        return $response->withJson([
            'success' => false,
            'message' => $e->getMessage(),
        ], 400);
    }
})->add($jwtMiddleware);

// Delete
$app->delete('/agency/delete/{id}', function ($request, $response, $args) use ($Services) {
    try {
        $result = $Services->delete($args['id']);

        return $response->withJson($result, $result['success'] ? 200 : 404);
    } catch (\Exception $e) {
        return $response->withJson([
            'success' => false,
            'message' => $e->getMessage(),
        ], 400);
    }
})->add($jwtMiddleware);

// ─── Funding Agency page: register ──────────────────────────────────────────
$app->get('/agency/register', function ($request, $response, $args) use ($Services) {
    try {
        return $response->withJson($Services->fetchRegister($request->getQueryParams()));
    } catch (\Exception $e) {
        return $response->withJson(['success' => false, 'message' => $e->getMessage()], 400);
    }
})->add($jwtMiddleware);

// ─── Funding Agency page: the GL / SL pickers (chart of accounts, by account code) ──────────────────
$app->get('/agency/gl-options', function ($request, $response, $args) use ($Services) {
    try {
        $p = $request->getQueryParams();

        return $response->withJson($Services->glOptions((string) ($p['search'] ?? '')));
    } catch (\Exception $e) {
        return $response->withJson(['success' => false, 'message' => $e->getMessage()], 400);
    }
})->add($jwtMiddleware);

$app->get('/agency/sl-options/{id}', function ($request, $response, $args) use ($Services) {
    try {
        $p = $request->getQueryParams();
        $result = $Services->slOptions((string) $args['id'], (string) ($p['search'] ?? ''));

        return $response->withJson($result, $result['success'] ? 200 : 422);
    } catch (\Exception $e) {
        return $response->withJson(['success' => false, 'message' => $e->getMessage()], 400);
    }
})->add($jwtMiddleware);
