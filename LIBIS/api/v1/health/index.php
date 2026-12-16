<?php
/**
 * LIBIS health check (v1) — GET /LIBIS/api/v1/health
 *
 * Unauthenticated liveness / readiness probe, so an uptime monitor can tell the service is up even when sign-in is
 * misconfigured:
 *
 *   { "status": "ok", "version": "1.0.0", "timestamp": "2026-12-15T09:00:00+08:00", "database": "ok" }
 *
 * Every real endpoint depends on Postgres, so the probe pings it: reachable → 200 "ok"; not → 503 "degraded". It always
 * answers structured JSON, never a bare 500 / HTML page, and never says why the database is down.
 */

declare(strict_types=1);

require_once __DIR__ . '/../_shared/auth.php';

libis_cors_headers(['GET']);
libis_guard_method(['GET']);

$dbStatus = 'unreachable';
$httpCode = 503;
$status   = 'degraded';

try {
    libis_pdo()->query('SELECT 1');
    $dbStatus = 'ok';
    $httpCode = 200;
    $status   = 'ok';
} catch (Throwable $e) {
    error_log('[libis-v1-health] ' . $e->getMessage());
}

libis_respond($httpCode, [
    'status'    => $status,
    'version'   => LIBIS_API_VERSION,
    'timestamp' => date('c'),
    'database'  => $dbStatus,
]);
