<?php

/**
 * Swagger UI for the FIMS application API — open /swagger-docs/fims/swagger-ui.php.
 * Renders the document that api-docs.php (same folder) generates. Development only: see _shared/swagger-access.php.
 */

require_once __DIR__ . '/../../_shared/swagger-serve.php';

swaggerRenderUi([
    'dir'   => __DIR__,
    'title' => 'NHA FIMS — API documentation',
    'spec'  => './api-docs.php',
]);
