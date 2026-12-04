<?php

namespace PHPMaker2024\FIMS;

use PHPMaker2024\FIMS\Service\ProjectCostingService;

/*
 * Project Costing — the cost accumulated per Program › Sub-Program › Region › Project. Read-only, backs
 * app/pages/project-costing-page.php (ProjectCostingPage). See ProjectCostingService for what each figure means.
 *
 *   GET /project-costing/filters          the drop-downs: fiscal_years, programs, regions that have project data
 *   GET /project-costing/summary          the tree (data) + totals; filters: fiscal_year, program_code, region_id ('central' = Central Office), q
 *   GET /project-costing/project/{code}   one project for the detail modal: project, allocations (RFA / LAA), dvs, jevs (with lines), swas
 *                                         (same fiscal_year filter)
 */

$ProjectCostingService = new ProjectCostingService();

/** Runs $call and answers its JSON — 200 on success, the result's own httpCode (default 500) otherwise. */
$pcRespond = static function ($response, callable $call, string $what) {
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

$app->get('/project-costing/filters', function ($request, $response, $args) use ($ProjectCostingService, $pcRespond) {
    return $pcRespond($response, fn () => $ProjectCostingService->filters(), '/project-costing/filters');
})->add($accessMiddleware)->add($jwtMiddleware);

$app->get('/project-costing/summary', function ($request, $response, $args) use ($ProjectCostingService, $pcRespond) {
    return $pcRespond($response, fn () => $ProjectCostingService->summary($request->getQueryParams()), '/project-costing/summary');
})->add($accessMiddleware)->add($jwtMiddleware);

$app->get('/project-costing/project/{code}', function ($request, $response, $args) use ($ProjectCostingService, $pcRespond) {
    return $pcRespond(
        $response,
        fn () => $ProjectCostingService->project(rawurldecode((string) $args['code']), $request->getQueryParams()),
        '/project-costing/project'
    );
})->add($accessMiddleware)->add($jwtMiddleware);
