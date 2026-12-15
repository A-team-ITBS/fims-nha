<?php
/**
 * LIBIS invoice inventory (v1) — POST /LIBIS/api/v1/invoice-inventory/deliver   (API 3, FR-TR-001)
 *
 * Records a delivery of booklets from a series to an accountable officer (fims.or_si_deliveries). Register the series first to get its series_id.
 * Standalone entry that delegates to LibisInvoiceInventoryService::recordDelivery().
 * Auth: X-Authorization: Bearer <JWT> (issued by /LIBIS/api/v1/login)
 * Body (JSON or form): series_id, officer_id, delivery_date, booklets_delivered, series_from, series_to, delivery_type, raf_reference, remarks.
 */

declare(strict_types=1);

require_once __DIR__ . '/../../_shared/auth.php';
require_once dirname(__DIR__, 4) . '/app/services/LibisInvoiceInventoryService.php';

libis_cors_headers(['POST']);
libis_guard_method(['POST']);
$auth = libis_require_auth();

$service = new \PHPMaker2024\FIMS\Libis\LibisInvoiceInventoryService(libis_pdo_or_503());
libis_send($service->recordDelivery(libis_read_json_body(), (int) $auth['user_id']));
