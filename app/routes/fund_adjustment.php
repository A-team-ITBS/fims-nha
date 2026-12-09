<?php

namespace PHPMaker2024\FIMS;

use PHPMaker2024\FIMS\Service\FundAdjustmentService;

// -----------------------------------------------------------------------
// Fund Adjustment and Realignment (FundAdjustmentService; tables fims.fund_adjustment / _line / _attachment — "01 - table/62").
// Modifies a previously released funding authority (SARO / Trust Fund / NDRRMC) and the fund assignment of its projects, with an approval. Never touches the COB.
// Every route is behind the JWT; the acting user is the signed-in one. Answers { success, message, ... } — on a failure with the status the service names (httpCode):
//   404 no such request / funding, 403 not an approver, 409 not in the status the action starts from (or changed meanwhile), 422 the checks failed / no remarks.
// -----------------------------------------------------------------------

$fundAdjustmentService = function ($request): FundAdjustmentService {
    $id = (int) $request->getAttribute('user_id');

    return (new FundAdjustmentService())->setViewer($id > 0 ? $id : null);   // the built-in administrator has no positive id: the service then reads the session's
};

// A save with new supporting-document FILES is multipart: the normal body as a JSON string in the 'data' field, the files as doc_file_0, doc_file_1, …
// (the same convention as the Budget Amendment request). Any other save is a plain JSON body.
$fundAdjustmentBody = function ($request): array {
    $raw = $request->getParsedBody();
    if (is_array($raw) && isset($raw['data']) && is_string($raw['data'])) {
        return json_decode($raw['data'], true) ?? [];
    }

    return is_array($raw) ? $raw : [];
};

$fundAdjustmentReply = function ($response, array $result, int $okCode = 200) {
    return $response->withJson($result, $result['success'] ? ($result['httpCode'] ?? $okCode) : ($result['httpCode'] ?? 400));
};

// GET /fund_adjustment/funds — the fundings a request can amend (an approved SARO, a Trust Fund, an NDRRMC record), for the picker
$app->get('/fund_adjustment/funds', function ($request, $response, $args) use ($fundAdjustmentService, $fundAdjustmentReply) {
    try {
        return $fundAdjustmentReply($response, $fundAdjustmentService($request)->funds());
    } catch (\Exception $e) {
        return $response->withJson(['success' => false, 'message' => $e->getMessage()], 400);
    }
})->add($jwtMiddleware);

// GET /fund_adjustment/fund/{id} — one funding as the form shows it: `fund` (details), `status` (Part 2, Current Funding Status), `assignments` (its projects and what each is assigned now), `elsewhere` (the projects that belong to another funding of the same kind — not offered as a To / increase project)
$app->get('/fund_adjustment/fund/{id}', function ($request, $response, $args) use ($fundAdjustmentService, $fundAdjustmentReply) {
    try {
        return $fundAdjustmentReply($response, $fundAdjustmentService($request)->fundContext((int) $args['id']));
    } catch (\Exception $e) {
        return $response->withJson(['success' => false, 'message' => $e->getMessage()], 400);
    }
})->add($jwtMiddleware);

// GET /fund_adjustment/list?page=&limit= — paged, newest first. Filters: fiscal_year, status (DRAFT | FOR_APPROVAL | APPROVED | RETURNED), adjustment_type, fund_tracking_id, search.
// GET /fund_adjustment/all — the same without paging. Both carry `summary` (the matching requests counted by status).
$app->get('/fund_adjustment/list', function ($request, $response, $args) use ($fundAdjustmentService, $fundAdjustmentReply) {
    try {
        $params = $request->getQueryParams();

        return $fundAdjustmentReply($response, $fundAdjustmentService($request)->fetchAlls(max(1, (int) ($params['page'] ?? 1)), (int) ($params['limit'] ?? 10), $params));
    } catch (\Exception $e) {
        return $response->withJson(['success' => false, 'message' => $e->getMessage()], 400);
    }
})->add($jwtMiddleware);

$app->get('/fund_adjustment/all', function ($request, $response, $args) use ($fundAdjustmentService, $fundAdjustmentReply) {
    try {
        return $fundAdjustmentReply($response, $fundAdjustmentService($request)->fetchAlls(null, 10, $request->getQueryParams()));
    } catch (\Exception $e) {
        return $response->withJson(['success' => false, 'message' => $e->getMessage()], 400);
    }
})->add($jwtMiddleware);

// GET /fund_adjustment/read/{id} — one request whole: its funding, lines (Part 3), documents, status trail, `funding_status` (Part 2) and what the caller may do (can_edit … can_return)
$app->get('/fund_adjustment/read/{id}', function ($request, $response, $args) use ($fundAdjustmentService, $fundAdjustmentReply) {
    try {
        return $fundAdjustmentReply($response, $fundAdjustmentService($request)->fetchById((int) $args['id']));
    } catch (\Exception $e) {
        return $response->withJson(['success' => false, 'message' => $e->getMessage()], 400);
    }
})->add($jwtMiddleware);

// POST /fund_adjustment/add — files a request. Body: fund_tracking_id, adjustment_type (REALIGNMENT | INCREASE | REDUCTION), adjustment_date (YYYY-MM-DD, today when omitted), reason,
// document_ref_no, lines [{ line_role (FROM + TO for a realignment, TARGET otherwise), project_code, amount }], supporting_documents [{ attachment_id } | { document_name, link } |
// { document_name, file_index }], save_as ('draft' default | 'submit'). 201 + { id, adjustment_no, status }
$app->post('/fund_adjustment/add', function ($request, $response, $args) use ($fundAdjustmentService, $fundAdjustmentBody, $fundAdjustmentReply) {
    try {
        return $fundAdjustmentReply($response, $fundAdjustmentService($request)->create($fundAdjustmentBody($request), $request->getUploadedFiles()), 201);
    } catch (\Exception $e) {
        return $response->withJson(['success' => false, 'message' => $e->getMessage()], 400);
    }
})->add($jwtMiddleware);

// PUT | POST /fund_adjustment/update/{id} — edits a DRAFT / RETURNED request (the whole request again); POST for a save with new files. save_as 'submit' also submits it.
$app->map(['PUT', 'POST'], '/fund_adjustment/update/{id}', function ($request, $response, $args) use ($fundAdjustmentService, $fundAdjustmentBody, $fundAdjustmentReply) {
    try {
        return $fundAdjustmentReply($response, $fundAdjustmentService($request)->update((int) $args['id'], $fundAdjustmentBody($request), $request->getUploadedFiles()));
    } catch (\Exception $e) {
        return $response->withJson(['success' => false, 'message' => $e->getMessage()], 400);
    }
})->add($jwtMiddleware);

// POST /fund_adjustment/submit/{id} — Draft / Returned -> For Approval (the strict checks)
// POST /fund_adjustment/approve/{id} — For Approval -> Approved, FMD / superadmin only; applies it (the fund assignment follows; an increase / reduction also moves the funding authority)
// POST /fund_adjustment/return/{id} — For Approval -> Returned, FMD / superadmin only; body { remarks } is required
$app->post('/fund_adjustment/submit/{id}', function ($request, $response, $args) use ($fundAdjustmentService, $fundAdjustmentReply) {
    try {
        return $fundAdjustmentReply($response, $fundAdjustmentService($request)->submit((int) $args['id']));
    } catch (\Exception $e) {
        return $response->withJson(['success' => false, 'message' => $e->getMessage()], 400);
    }
})->add($jwtMiddleware);

$app->post('/fund_adjustment/approve/{id}', function ($request, $response, $args) use ($fundAdjustmentService, $fundAdjustmentReply) {
    try {
        return $fundAdjustmentReply($response, $fundAdjustmentService($request)->approve((int) $args['id']));
    } catch (\Exception $e) {
        return $response->withJson(['success' => false, 'message' => $e->getMessage()], 400);
    }
})->add($jwtMiddleware);

$app->post('/fund_adjustment/return/{id}', function ($request, $response, $args) use ($fundAdjustmentService, $fundAdjustmentReply) {
    try {
        $body = $request->getParsedBody() ?? [];

        return $fundAdjustmentReply($response, $fundAdjustmentService($request)->returnBack((int) $args['id'], (string) ($body['remarks'] ?? '')));
    } catch (\Exception $e) {
        return $response->withJson(['success' => false, 'message' => $e->getMessage()], 400);
    }
})->add($jwtMiddleware);

// DELETE /fund_adjustment/delete/{id} — soft delete of a Draft / Returned request
// DELETE /fund_adjustment/attachment/delete/{id} — removes one saved supporting document (and its stored file), while the request is a Draft / Returned
$app->delete('/fund_adjustment/delete/{id}', function ($request, $response, $args) use ($fundAdjustmentService, $fundAdjustmentReply) {
    try {
        return $fundAdjustmentReply($response, $fundAdjustmentService($request)->delete((int) $args['id']));
    } catch (\Exception $e) {
        return $response->withJson(['success' => false, 'message' => $e->getMessage()], 400);
    }
})->add($jwtMiddleware);

$app->delete('/fund_adjustment/attachment/delete/{id}', function ($request, $response, $args) use ($fundAdjustmentService, $fundAdjustmentReply) {
    try {
        return $fundAdjustmentReply($response, $fundAdjustmentService($request)->deleteAttachment((int) $args['id']));
    } catch (\Exception $e) {
        return $response->withJson(['success' => false, 'message' => $e->getMessage()], 400);
    }
})->add($jwtMiddleware);
