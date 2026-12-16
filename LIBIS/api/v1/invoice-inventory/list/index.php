<?php
/**
 * LIBIS invoice inventory (v1) — GET /LIBIS/api/v1/invoice-inventory/list   (API 4, FR-TR-002)
 *
 * Lists / searches the invoice series, each with its per-officer stock.
 * Standalone entry that delegates to LibisInvoiceInventoryService::listSeries().
 * Auth: X-Authorization: Bearer <JWT> (issued by /LIBIS/api/v1/login)
 * Query (all optional): invoice_type, year_issued, status (ACTIVE | DEPLETED | CANCELLED), officer_id, search, page, per_page (max 100).
 */

declare(strict_types=1);

require_once __DIR__ . '/../../_shared/auth.php';
require_once dirname(__DIR__, 4) . '/app/services/LibisInvoiceInventoryService.php';

libis_cors_headers(['GET']);
libis_guard_method(['GET']);
libis_require_auth();

$service = new \PHPMaker2024\FIMS\Libis\LibisInvoiceInventoryService(libis_pdo_or_503());
libis_send($service->listSeries($_GET));
