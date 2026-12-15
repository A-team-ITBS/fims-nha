<?php
/**
 * LIBIS invoice inventory (v1) — POST /LIBIS/api/v1/invoice-inventory/register   (API 2, FR-TR-001)
 *
 * Registers an invoice series (an OR / Sales Invoice booklet range) in fims.or_si_series — the same records the Treasury OR/SI Series Management page keeps.
 * Standalone entry that delegates to LibisInvoiceInventoryService::registerSeries().
 * Auth: X-Authorization: Bearer <JWT> (issued by /LIBIS/api/v1/login)
 * Body (JSON or form): series_code, invoice_type, year_issued, series_from, series_to, low_stock_threshold (optional).
 */

declare(strict_types=1);

require_once __DIR__ . '/../../_shared/auth.php';
require_once dirname(__DIR__, 4) . '/app/services/LibisInvoiceInventoryService.php';

libis_cors_headers(['POST']);
libis_guard_method(['POST']);
$auth = libis_require_auth();

$service = new \PHPMaker2024\FIMS\Libis\LibisInvoiceInventoryService(libis_pdo_or_503());
libis_send($service->registerSeries(libis_read_json_body(), (int) $auth['user_id']));
