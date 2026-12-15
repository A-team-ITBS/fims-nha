<?php

/**
 * Swagger UI for the LIBIS routes of FIMS — open /swagger-docs/libis/swagger-ui.php.
 * Renders the document that api-docs.php (same folder) generates. Development only: see _shared/swagger-access.php.
 */

require_once __DIR__ . '/../../_shared/swagger-serve.php';

swaggerRenderUi([
    'dir'   => __DIR__,
    'title' => 'NHA FIMS — LIBIS API documentation',
    'spec'  => './api-docs.php',
    // A LIBIS token is not an app token (and the other way round): do not share the "authorized" browser storage with the FIMS page.
    'persistAuthorization' => false,
]);
