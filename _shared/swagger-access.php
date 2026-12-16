<?php

/**
 * Gate + base-path helpers shared by the Swagger pages in swagger-docs/ (each folder has an api-docs.php, the OpenAPI document, and a
 * swagger-ui.php, the viewer).
 *
 * The documents list every internal endpoint of the system, so they are served in development and answer a plain 404 in production —
 * the same rule as POST /api/notifications/test. Production is whatever the app itself says it is: "ENVIRONMENT" in src/config.php
 * (what IsProduction() reads) or APP_ENV in .env. To publish the docs on a production server on purpose, set SWAGGER_ENABLED=true in
 * .env; SWAGGER_ENABLED=false switches them off anywhere.
 */

require_once __DIR__ . '/load-env.php';

function swaggerDocsEnabled(): bool
{
    $explicit = env('SWAGGER_ENABLED');
    if ($explicit !== null) {
        return (bool) $explicit;
    }

    $environment = '';
    $config = @file_get_contents(dirname(__DIR__) . '/src/config.php');
    if ($config !== false && preg_match('/[\'"]ENVIRONMENT[\'"]\s*=>\s*[\'"]([^\'"]+)[\'"]/', $config, $m)) {
        $environment = strtolower(trim($m[1]));
    }

    return $environment !== 'production' && strtolower((string) env('APP_ENV', '')) !== 'production';
}

function swaggerRequireEnabled(): void
{
    if (swaggerDocsEnabled()) {
        return;
    }
    http_response_code(404);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'Not found';
    exit;
}

/**
 * Where the app is mounted, for the document's "servers" entry: "/" on a normal deployment, "/fims-nha" on the sub-folder one
 * (nginx hands that folder to PHP as FIMS_SUBPATH — see _shared/subfolder-prefix.php). No trailing slash, the paths start with /api.
 *
 * $docsDir is the folder of the script that is running (its __DIR__): the docs live in swagger-docs/<name>/, so that part of the
 * script's URL is not the mount point and is taken off.
 */
function swaggerBasePath(?string $docsDir = null): string
{
    $prefix = $_SERVER['FIMS_SUBPATH'] ?? '';
    if ($prefix === '') {
        $dir = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/')), '/');
        if ($docsDir !== null) {
            $root = str_replace('\\', '/', dirname(__DIR__));
            $rel  = '/' . trim(substr(str_replace('\\', '/', $docsDir), strlen($root)), '/');
            if ($rel !== '/' && substr($dir, -strlen($rel)) === $rel) {
                $dir = substr($dir, 0, -strlen($rel));
            }
        }
        $prefix = $dir;
    }
    $prefix = trim(preg_replace('#[^A-Za-z0-9_\-./]#', '', (string) $prefix), '/');

    return $prefix === '' ? '/' : '/' . $prefix;
}
