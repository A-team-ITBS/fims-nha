<?php
/**
 * LIBIS logout (v1) — POST /LIBIS/api/v1/logout
 *
 * Soft-revokes the caller's own session row in uac.jwt_sessions, so the token is refused from now on (the JWT itself
 * cannot be "deleted"; the registry is what decides).
 *
 * Auth: X-Authorization: Bearer <JWT> — must still be valid: a revoked or expired token cannot revoke itself again,
 * and it must belong to a LIBIS account (libis_require_auth(): any other account is refused).
 *
 * Response 200:  { "status": 200, "success": true, "data": null, "message": "Logged out. Token has been revoked." }
 * Errors:        401 no / bad / revoked / expired token, or not a LIBIS account · 405 not POST · 503 database unreachable
 */

declare(strict_types=1);

require_once __DIR__ . '/../_shared/auth.php';

libis_cors_headers(['POST']);
libis_guard_method(['POST']);

$payload   = libis_require_auth();
$tokenHash = (string) ($payload['_token_hash'] ?? libis_current_token_hash());

libis_revoke_session(libis_pdo_or_503(), $tokenHash, 'logout');

libis_respond(200, [
    'status'  => 200,
    'success' => true,
    'data'    => null,
    'message' => 'Logged out. Token has been revoked.',
]);
