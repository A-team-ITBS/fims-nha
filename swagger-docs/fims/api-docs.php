<?php

/**
 * OpenAPI 3.0 document of the FIMS application API — the custom routes of the whole system. Viewer: swagger-ui.php (same folder).
 *
 * Swaggerize (_shared/Swaggerize.php) reads the route files app/routes/[!_]*.php — the same files app/api.php loads — and the services
 * behind them, so the document follows the code: add a route file or a route and it is listed on the next load. Everything is under /api
 * (api/index.php sets that base path). A route is marked locked when its statement carries ->add($jwtMiddleware).
 *
 * This is NOT the PHPMaker generic CRUD API (/api/list/{table}, /api/view/..., /api/add/...): that one is described by the stock
 * Swagger of the framework (swagger/, GET /api/Service). The LIBIS integration API (/LIBIS/api/v1/*) has a document of its own: ../libis/.
 *
 * Development only — see _shared/swagger-access.php (404 in production unless SWAGGER_ENABLED=true).
 */

require_once __DIR__ . '/../../_shared/swagger-serve.php';

swaggerServeSpec([
    'dir'         => __DIR__,
    'sources'     => [__FILE__, __DIR__ . '/route-details.php'],
    'title'       => 'NHA FIMS — API',
    'description' => 'Custom API of the NHA Financial Information Management System: every route registered from `app/routes/*.php`, all under `/api`. '
        . 'A locked route needs a JWT from **POST /api/login**, sent as `X-Authorization: Bearer <token>` (`Authorization: Bearer <token>` also works); '
        . 'a browser that is already signed in to FIMS is accepted on its session cookie, so *Try it out* works without a token. '
        . 'A route without the lock has no authentication check of its own at the route layer. '
        . 'Generated from the route files — the summary and description of an operation are the comment written above the route.',
    'version'     => '1.0.0',
    'configure'   => require __DIR__ . '/route-details.php',   // hand-written details of the LIBIS Sales, Chart Of Accounts and Bank Management routes
]);
