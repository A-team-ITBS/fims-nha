<?php
/**
 * LIBIS invoice inventory (v1) — POST /LIBIS/api/v1/invoice-inventory/tag-status   (API 5, FR-TR-002)
 *
 * Moves a series to ACTIVE or DEPLETED (fims.or_si_series.status).
 * Standalone entry that delegates to LibisInvoiceInventoryService::tagSeriesStatus().
 * Auth: X-Authorization: Bearer <JWT> (issued by /LIBIS/api/v1/login)
 * Body (JSON or form): series_id, status (ACTIVE | DEPLETED).
 */

declare(strict_types=1);

require_once __DIR__ . '/../../_shared/auth.php';
require_once dirname(__DIR__, 4) . '/app/services/LibisInvoiceInventoryService.php';

libis_cors_headers(['POST']);
libis_guard_method(['POST']);
$auth = libis_require_auth();

$service = new \PHPMaker2024\FIMS\Libis\LibisInvoiceInventoryService(libis_pdo_or_503());
libis_send($service->tagSeriesStatus(libis_read_json_body(), (int) $auth['user_id']));
