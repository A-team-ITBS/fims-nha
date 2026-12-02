<?php

namespace PHPMaker2024\FIMS;

use PHPMaker2024\FIMS\Service\FtlaService;

// Fund Transfer Letter of Advice (FTLA) — backs app/pages/ftla-page.php,
// app/pages/form/ftla-form.php and app/pages/readone/ftla-readone.php.
// Literal routes (bank-accounts, kpis, list, …) are registered BEFORE the
// generic /ftla/{id} — Slim/FastRoute tries alternatives in registration
// order, so {id} would otherwise swallow them (e.g. "list" as id="list").
$FtlaService = new FtlaService();

/** The verified user's id from the JWT middleware, or 0. */
$ftlaUserId = static function ($request): int {
    $userId = $request->getAttribute('user_id');

    return $userId !== null && $userId !== '' ? (int) $userId : 0;
};

// One-time backfill of FTLA JEVs for records already in a trigger status without one.
// POST /ftla/backfill-jev  (add ?dry_run=1 to only list what would be posted).
$app->post('/ftla/backfill-jev', function ($request, $response, $args) use ($FtlaService, $ftlaUserId) {
    try {
        $dryRun = !empty($request->getQueryParams()['dry_run']);
        $result = $FtlaService->backfillJevs($ftlaUserId($request), $dryRun);

        return $response->withJson($result, 200);
    } catch (\Exception $e) {
        LogError('POST /ftla/backfill-jev ' . $e->getMessage());

        return $response->withJson(['success' => false, 'message' => 'Internal server error'], 500);
    }
})->add($accessMiddleware)->add($jwtMiddleware);

$app->get('/ftla/transfer-types', function ($request, $response, $args) use ($FtlaService) {
    try {
        $result = $FtlaService->getTransferTypes();

        return $response->withJson($result, $result['success'] ? 200 : 500);
    } catch (\Exception $e) {
        LogError('GET /ftla/transfer-types ' . $e->getMessage());

        return $response->withJson(['success' => false, 'message' => 'Internal server error'], 500);
    }
})->add($accessMiddleware)->add($jwtMiddleware);

$app->get('/ftla/used-dv-numbers', function ($request, $response, $args) use ($FtlaService) {
    try {
        $excludeId = (int) ($request->getQueryParams()['exclude_id'] ?? 0);
        $result    = ['success' => true, 'data' => $FtlaService->getUsedDvNumbers($excludeId)];

        return $response->withJson($result, 200);
    } catch (\Exception $e) {
        LogError('GET /ftla/used-dv-numbers ' . $e->getMessage());

        return $response->withJson(['success' => false, 'message' => 'Internal server error'], 500);
    }
})->add($accessMiddleware)->add($jwtMiddleware);

$app->get('/ftla/dv-rfa', function ($request, $response, $args) use ($FtlaService) {
    try {
        $dvNo   = (string) ($request->getQueryParams()['dv_no'] ?? '');
        $result = ['success' => true, 'data' => $FtlaService->getRfaForDv($dvNo)];

        return $response->withJson($result, 200);
    } catch (\Exception $e) {
        LogError('GET /ftla/dv-rfa ' . $e->getMessage());

        return $response->withJson(['success' => false, 'message' => 'Internal server error'], 500);
    }
})->add($accessMiddleware)->add($jwtMiddleware);

// LAA / RFA Number dropdowns (FTLA Request Memo + FTLA form): every Approved allocation of ?type=RFA|LAA,
// not office-scoped (an RFA also carries its budget / remaining) — see FtlaService::getAllocationOptions().
$app->get('/ftla/allocations', function ($request, $response, $args) use ($FtlaService) {
    try {
        $result = $FtlaService->getAllocationOptions((string) ($request->getQueryParams()['type'] ?? ''));

        return $response->withJson($result, $result['success'] ? 200 : 400);
    } catch (\Exception $e) {
        LogError('GET /ftla/allocations ' . $e->getMessage());

        return $response->withJson(['success' => false, 'message' => 'Internal server error'], 500);
    }
})->add($accessMiddleware)->add($jwtMiddleware);

$app->get('/ftla/bank-accounts',function ($request, $response, $args) use ($FtlaService) {
    try {
        $all    = filter_var($request->getQueryParams()['all'] ?? false, FILTER_VALIDATE_BOOLEAN);
        $result = $FtlaService->getBankAccounts($all);

        return $response->withJson($result, $result['success'] ? 200 : 500);
    } catch (\Exception $e) {
        LogError('GET /ftla/bank-accounts ' . $e->getMessage());

        return $response->withJson(['success' => false, 'message' => 'Internal server error'], 500);
    }
})->add($accessMiddleware)->add($jwtMiddleware);

$app->get('/ftla/kpis', function ($request, $response, $args) use ($FtlaService) {
    try {
        $result = $FtlaService->getKpis();

        return $response->withJson($result, $result['success'] ? 200 : 500);
    } catch (\Exception $e) {
        LogError('GET /ftla/kpis ' . $e->getMessage());

        return $response->withJson(['success' => false, 'message' => 'Internal server error'], 500);
    }
})->add($accessMiddleware)->add($jwtMiddleware);

$app->get('/ftla/list', function ($request, $response, $args) use ($FtlaService) {
    try {
        $result = $FtlaService->getList($request->getQueryParams());

        return $response->withJson($result, $result['success'] ? 200 : 500);
    } catch (\Exception $e) {
        LogError('GET /ftla/list ' . $e->getMessage());

        return $response->withJson(['success' => false, 'message' => 'Internal server error'], 500);
    }
})->add($accessMiddleware)->add($jwtMiddleware);

$app->get('/ftla/default-signatories', function ($request, $response, $args) use ($FtlaService) {
    try {
        $result = $FtlaService->getDefaultSignatories();

        return $response->withJson($result, $result['success'] ? 200 : 500);
    } catch (\Exception $e) {
        LogError('GET /ftla/default-signatories ' . $e->getMessage());

        return $response->withJson(['success' => false, 'message' => 'Internal server error'], 500);
    }
})->add($accessMiddleware)->add($jwtMiddleware);

$app->get('/ftla/workflow-meta', function ($request, $response, $args) use ($FtlaService) {
    try {
        $result = $FtlaService->fetchWorkflowMeta();

        return $response->withJson($result, $result['success'] ? 200 : 500);
    } catch (\Exception $e) {
        LogError('GET /ftla/workflow-meta ' . $e->getMessage());

        return $response->withJson(['success' => false, 'message' => 'Internal server error'], 500);
    }
})->add($accessMiddleware)->add($jwtMiddleware);

$app->get('/ftla/workflow-steps', function ($request, $response, $args) use ($FtlaService) {
    try {
        $result = $FtlaService->fetchWorkflowSteps();

        return $response->withJson($result, $result['success'] ? 200 : 500);
    } catch (\Exception $e) {
        LogError('GET /ftla/workflow-steps ' . $e->getMessage());

        return $response->withJson(['success' => false, 'message' => 'Internal server error'], 500);
    }
})->add($accessMiddleware)->add($jwtMiddleware);

// Attachment upload — BEFORE /{id} to avoid route conflict.
$app->post('/ftla/attachment', function ($request, $response, $args) use ($FtlaService, $ftlaUserId) {
    try {
        $result = $FtlaService->uploadAttachment(
            $request->getParsedBody() ?: [],
            $request->getUploadedFiles(),
            $ftlaUserId($request)
        );

        return $response->withJson($result, $result['success'] ? 201 : 400);
    } catch (\Exception $e) {
        LogError('POST /ftla/attachment ' . $e->getMessage());

        return $response->withJson(['success' => false, 'message' => 'Internal server error'], 500);
    }
})->add($accessMiddleware)->add($jwtMiddleware);

// Create. body.status: DRAFT (default on "Save Draft") | omitted (= "Submit")
$app->post('/ftla/add', function ($request, $response, $args) use ($FtlaService, $ftlaUserId) {
    try {
        $result = $FtlaService->create($request->getParsedBody() ?: [], $ftlaUserId($request));

        return $response->withJson($result, $result['httpCode'] ?? ($result['success'] ? 201 : 400));
    } catch (\Exception $e) {
        LogError('POST /ftla/add ' . $e->getMessage());

        return $response->withJson(['success' => false, 'message' => 'Internal server error'], 500);
    }
})->add($accessMiddleware)->add($jwtMiddleware);

// ── FTLA Request Memo (ftla-page.php): saved as a Draft FTLA marked memo_status — see FtlaService::saveMemo() ──
// List: ?memo_status=DRAFT|SUBMITTED&search=&page=&page_size=
$app->get('/ftla/memo/list', function ($request, $response, $args) use ($FtlaService) {
    try {
        $result = $FtlaService->getMemoList($request->getQueryParams());

        return $response->withJson($result, $result['success'] ? 200 : 500);
    } catch (\Exception $e) {
        LogError('GET /ftla/memo/list ' . $e->getMessage());

        return $response->withJson(['success' => false, 'message' => 'Internal server error'], 500);
    }
})->add($accessMiddleware)->add($jwtMiddleware);

// The memo form's Type options + the user's default (Accounting RC 012 → Admin Fee Fund Transfer, else Regional Fund Transfer)
$app->get('/ftla/memo/defaults', function ($request, $response, $args) use ($FtlaService, $ftlaUserId) {
    try {
        return $response->withJson($FtlaService->memoDefaults($ftlaUserId($request)), 200);
    } catch (\Exception $e) {
        LogError('GET /ftla/memo/defaults ' . $e->getMessage());

        return $response->withJson(['success' => false, 'message' => 'Internal server error'], 500);
    }
})->add($accessMiddleware)->add($jwtMiddleware);

$app->get('/ftla/memo/{id:[0-9]+}',function ($request, $response, $args) use ($FtlaService) {
    try {
        $result = $FtlaService->getMemo((int) $args['id']);

        return $response->withJson($result, $result['httpCode'] ?? ($result['success'] ? 200 : 500));
    } catch (\Exception $e) {
        LogError('GET /ftla/memo/{id} ' . $e->getMessage());

        return $response->withJson(['success' => false, 'message' => 'Internal server error'], 500);
    }
})->add($accessMiddleware)->add($jwtMiddleware);

// Save: POST /ftla/memo (new) | POST /ftla/memo/{id} (update a DRAFT memo). ?submit=1 also submits it to Treasury (locks it).
$ftlaSaveMemo = function ($request, $response, $args) use ($FtlaService, $ftlaUserId) {
    try {
        $id     = isset($args['id']) ? (int) $args['id'] : null;
        $submit = filter_var($request->getQueryParams()['submit'] ?? false, FILTER_VALIDATE_BOOLEAN);
        $result = $FtlaService->saveMemo($id, $request->getParsedBody() ?: [], $ftlaUserId($request), $submit);

        return $response->withJson($result, $result['httpCode'] ?? ($result['success'] ? ($id ? 200 : 201) : 400));
    } catch (\Exception $e) {
        LogError('POST /ftla/memo ' . $e->getMessage());

        return $response->withJson(['success' => false, 'message' => 'Internal server error'], 500);
    }
};
$app->post('/ftla/memo', $ftlaSaveMemo)->add($accessMiddleware)->add($jwtMiddleware);
$app->post('/ftla/memo/{id:[0-9]+}', $ftlaSaveMemo)->add($accessMiddleware)->add($jwtMiddleware);

// Single record.
$app->get('/ftla/{id}',function ($request, $response, $args) use ($FtlaService) {
    try {
        $result = $FtlaService->getRecord((int) $args['id']);

        return $response->withJson($result, $result['httpCode'] ?? ($result['success'] ? 200 : 500));
    } catch (\Exception $e) {
        LogError('GET /ftla/{id} ' . $e->getMessage());

        return $response->withJson(['success' => false, 'message' => 'Internal server error'], 500);
    }
})->add($accessMiddleware)->add($jwtMiddleware);

// Update — full edit (form modal) or a bare {status[, remarks]} advance (list page / status modal).
$app->post('/ftla/update/{id}', function ($request, $response, $args) use ($FtlaService, $ftlaUserId) {
    try {
        $body   = $request->getParsedBody() ?: [];
        $result = $FtlaService->update($args['id'], $body, $ftlaUserId($request), isset($body['remarks']) ? (string) $body['remarks'] : null);

        return $response->withJson($result, $result['httpCode'] ?? ($result['success'] ? 200 : 400));
    } catch (\Exception $e) {
        LogError('POST /ftla/update ' . $e->getMessage());

        return $response->withJson(['success' => false, 'message' => 'Internal server error'], 500);
    }
})->add($accessMiddleware)->add($jwtMiddleware);

$app->get('/ftla/{id}/timeline', function ($request, $response, $args) use ($FtlaService) {
    try {
        $result = $FtlaService->getTimeline((int) $args['id']);

        return $response->withJson($result, $result['success'] ? 200 : 500);
    } catch (\Exception $e) {
        LogError('GET /ftla/{id}/timeline ' . $e->getMessage());

        return $response->withJson(['success' => false, 'message' => 'Internal server error'], 500);
    }
})->add($accessMiddleware)->add($jwtMiddleware);

$app->get('/ftla/{id}/history', function ($request, $response, $args) use ($FtlaService) {
    try {
        $result = $FtlaService->getHistory((int) $args['id']);

        return $response->withJson($result, $result['success'] ? 200 : 500);
    } catch (\Exception $e) {
        LogError('GET /ftla/{id}/history ' . $e->getMessage());

        return $response->withJson(['success' => false, 'message' => 'Internal server error'], 500);
    }
})->add($accessMiddleware)->add($jwtMiddleware);

$app->get('/ftla/{id}/utilization', function ($request, $response, $args) use ($FtlaService) {
    try {
        $result = $FtlaService->getDvUtilization((int) $args['id']);

        return $response->withJson($result, $result['success'] ? 200 : 500);
    } catch (\Exception $e) {
        LogError('GET /ftla/{id}/utilization ' . $e->getMessage());

        return $response->withJson(['success' => false, 'message' => 'Internal server error'], 500);
    }
})->add($accessMiddleware)->add($jwtMiddleware);

$app->post('/ftla/{id}/print-docx', function ($request, $response, $args) use ($FtlaService) {
    try {
        $result = $FtlaService->printDocx((int) $args['id'], $request->getParsedBody() ?: []);

        return $response->withJson($result, $result['success'] ? 200 : ($result['httpCode'] ?? 501));
    } catch (\Exception $e) {
        LogError('POST /ftla/{id}/print-docx ' . $e->getMessage());

        return $response->withJson(['success' => false, 'message' => 'Internal server error'], 500);
    }
})->add($accessMiddleware)->add($jwtMiddleware);

$app->post('/ftla/{id}/print-pdf', function ($request, $response, $args) use ($FtlaService) {
    try {
        $result = $FtlaService->printPdf((int) $args['id'], $request->getParsedBody() ?: []);

        return $response->withJson($result, $result['success'] ? 200 : ($result['httpCode'] ?? 501));
    } catch (\Exception $e) {
        LogError('POST /ftla/{id}/print-pdf ' . $e->getMessage());

        return $response->withJson(['success' => false, 'message' => 'Internal server error'], 500);
    }
})->add($accessMiddleware)->add($jwtMiddleware);
