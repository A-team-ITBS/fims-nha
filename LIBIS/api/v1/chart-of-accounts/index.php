<?php
/**
 * LIBIS chart-of-accounts feed (v1) — GET /LIBIS/api/v1/chart-of-accounts
 *
 * Standalone entry that delegates to LibisChartOfAccountsService (it bypasses the PHPMaker / Slim stack, so LIBIS
 * can call this URL directly).
 * Auth: X-Authorization: Bearer <JWT> (issued by /LIBIS/api/v1/login)
 * Query: selectable (default true), search, page, per_page (max 500) — see the service.
 */

declare(strict_types=1);

require_once __DIR__ . '/../_shared/auth.php';
require_once dirname(__DIR__, 3) . '/app/services/LibisChartOfAccountsService.php';

libis_cors_headers(['GET']);
libis_guard_method(['GET']);
libis_require_auth();

$service = new \PHPMaker2024\FIMS\Libis\LibisChartOfAccountsService(libis_pdo_or_503());
libis_send($service->getChartOfAccounts($_GET));
