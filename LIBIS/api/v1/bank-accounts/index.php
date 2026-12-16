<?php
/**
 * LIBIS bank listing (v1) — GET /LIBIS/api/v1/bank-accounts   (API 6)
 *
 * Standalone entry that delegates to LibisBankAccountsService.
 * Auth: X-Authorization: Bearer <JWT> (issued by /LIBIS/api/v1/login)
 * Query (all optional): status (ACTIVE | DORMANT | CLOSED | ALL, default ACTIVE), bank_name, account_type, fund_source,
 *   region_id, is_main_depository, search, page, per_page (max 500) — see the service.
 */

declare(strict_types=1);

require_once __DIR__ . '/../_shared/auth.php';
require_once dirname(__DIR__, 3) . '/app/services/LibisBankAccountsService.php';

libis_cors_headers(['GET']);
libis_guard_method(['GET']);
libis_require_auth();

$service = new \PHPMaker2024\FIMS\Libis\LibisBankAccountsService(libis_pdo_or_503());
libis_send($service->getBankAccounts($_GET));
