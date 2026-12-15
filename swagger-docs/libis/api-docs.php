<?php

/**
 * OpenAPI 3.0 document of the LIBIS integration API — what FIMS offers to LIBIS (Land Information & Billing System), every path under
 * /LIBIS/api/v1/ (health, login, logout, chart-of-accounts, bank-accounts, invoice-inventory/register|deliver|list|tag-status).
 * Viewer: swagger-ui.php (same folder).
 *
 * The endpoints are served by this FIMS from the LIBIS/ module (system_docs/libis/README.md). They bypass Slim, so there is no route file to generate
 * the document from: the operations are written out in operations.php. The routes FIMS does have that deal with LIBIS data (/api/libis-sales/*)
 * and the chart-of-accounts and bank-management routes are in the FIMS document, ../fims/.
 *
 * Development only — see _shared/swagger-access.php (404 in production unless SWAGGER_ENABLED=true).
 */

require_once __DIR__ . '/../../_shared/swagger-serve.php';

swaggerServeSpec([
    'dir'         => __DIR__,
    'sources'     => [__FILE__, __DIR__ . '/operations.php'],
    'routes'      => [],                // nothing is read from route files: the operations are written out in operations.php
    'services'    => [],
    'login'       => false,             // the document has its own login, /LIBIS/api/v1/login
    'title'       => 'NHA FIMS — LIBIS Integration API',
    'description' => 'The API FIMS offers to **LIBIS** (Land Information & Billing System), all under `/LIBIS/api/v1/`. '
        . 'FIMS is the source of truth for the NGAS chart of accounts, the NHA bank listing and the Treasury invoice (OR / SI) inventory. '
        . 'LIBIS signs in with the `libis_service` account (**POST /LIBIS/api/v1/login**, an HS512 JWT) and sends `X-Authorization: Bearer <token>` on every other call; '
        . 'a new login revokes the previous token, and **Authorize** below takes `Bearer <token>` (the `JWT` the login returned). '
        . "\n\n"
        . '| | Endpoint | Purpose |' . "\n"
        . '|---|---|---|' . "\n"
        . '| 1 | `GET /chart-of-accounts` | Chart of accounts of the LIBIS ACCT_TYPE file, for the Order-of-Payment dropdown (read-only) |' . "\n"
        . '| 2 | `POST /invoice-inventory/register` | Register an invoice (OR / SI) series |' . "\n"
        . '| 3 | `POST /invoice-inventory/deliver` | Record a booklet delivery to an accountable officer |' . "\n"
        . '| 4 | `GET /invoice-inventory/list` | Series with per-officer stock |' . "\n"
        . '| 5 | `POST /invoice-inventory/tag-status` | Tag a series `ACTIVE` / `DEPLETED` |' . "\n"
        . '| 6 | `GET /bank-accounts` | NHA bank listing (read-only) |' . "\n\n"
        . 'Every answer except login and health is the envelope `{ "status", "success", "data", "message" }`; `status` mirrors the HTTP status '
        . '(400 validation, 401 bad / revoked token, 404 nothing found, 405 wrong method, 409 conflict, 429 login locked, 503 FIMS/database unreachable). '
        . "\n\n"
        . '*Try it out* calls the real endpoints of the server this page is on, and needs the LIBIS set-up in that database (see `system_docs/libis/README.md`: the `or_si_deliveries` and `libis_account_types` tables (with their seed) and the `libis_service` account with a password). '
        . 'The shapes differ from the earlier system\'s LIBIS module in places (the chart-of-accounts columns, `fund_source` text, DORMANT bank status, ...) — the list is in the README.',
    'version'     => '1.0.0',
    'configure'   => require __DIR__ . '/operations.php',
]);
