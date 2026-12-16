<?php

namespace PHPMaker2024\FIMS;

use PHPMaker2024\FIMS\Service\RequirementsChecklistService;

$RequirementsChecklistService = new RequirementsChecklistService();

// Requirements Checklist items (fims.requirements_checklist_items) — the Memo Request form's CBA/RFA/LAA
// checklist, and its read-only mirror on the Process/View modal:
//   GET  /requirements_checklist/all?doc_type=CBA   every item for that doc_type (active and inactive)
//   POST /requirements_checklist/add                { doc_type, item_key?, label, sort_order?, status? }
//   PUT  /requirements_checklist/update/{id}         { label, sort_order?, status? } — doc_type/item_key fixed
$app->get('/requirements_checklist/all', function ($request, $response, $args) use ($RequirementsChecklistService) {
    try {
        $params = $request->getQueryParams();
        $result = $RequirementsChecklistService->fetchAll((string) ($params['doc_type'] ?? ''));

        return $response->withJson($result, $result['success'] ? 200 : 500);
    } catch (\Exception $e) {
        LogError('GET /requirements_checklist/all ' . $e->getMessage());

        return $response->withJson(['success' => false, 'message' => 'Internal server error'], 500);
    }
})->add($jwtMiddleware);

$app->post('/requirements_checklist/add', function ($request, $response, $args) use ($RequirementsChecklistService) {
    try {
        $result = $RequirementsChecklistService->save(null, $request->getParsedBody() ?: [], (int) $request->getAttribute('user_id'));

        return $response->withJson($result, $result['success'] ? 201 : 400);
    } catch (\Exception $e) {
        LogError('POST /requirements_checklist/add ' . $e->getMessage());

        return $response->withJson(['success' => false, 'message' => 'Internal server error'], 500);
    }
})->add($jwtMiddleware);

$app->put('/requirements_checklist/update/{id:[0-9]+}', function ($request, $response, $args) use ($RequirementsChecklistService) {
    try {
        $result = $RequirementsChecklistService->save((int) $args['id'], $request->getParsedBody() ?: [], (int) $request->getAttribute('user_id'));

        return $response->withJson($result, $result['success'] ? 200 : 400);
    } catch (\Exception $e) {
        LogError('PUT /requirements_checklist/update ' . $e->getMessage());

        return $response->withJson(['success' => false, 'message' => 'Internal server error'], 500);
    }
})->add($jwtMiddleware);
