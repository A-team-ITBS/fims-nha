<?php
/**
 * LIBIS login (v1) — POST /LIBIS/api/v1/login
 *
 * Checks a LIBIS account (the LIBIS service account, uac.users 'libis_service' — see
 * _assets/sql/00 - uac/04 - seed_data/10 - libis_service_account.sql) and issues the HS512 JWT LIBIS sends as
 * `X-Authorization: Bearer <JWT>` on every other /LIBIS/api/v1 call. The token is registered in uac.jwt_sessions, which
 * is what makes it revocable (logout, a newer login, a discrepancy, the account being switched off).
 *
 * Request (any of):
 *   - application/x-www-form-urlencoded  — what Swagger UI sends
 *   - application/json
 *   fields: username, password.   (Not accepted in the query string: URLs end up in access logs.)
 *
 * Response 200:  { "JWT": "eyJ0eXAi...", "issued_at": "...", "expires_at": "..." }   — the only answer without the envelope
 *
 * Only a LIBIS account may log in: its uac.users.profile has "system":"LIBIS" (libis_is_libis_account()). Any other FIMS
 * account is answered 401 "Invalid credentials." — even with the right password, and with the same words as a wrong
 * password, so this endpoint cannot be used to find out whether someone else's password is right. It counts as a
 * failed attempt for the rate limit, and the reason is written to the PHP error log.
 *
 * Errors:  400 username/password missing · 401 invalid credentials / not a LIBIS account · 405 not POST
 *          · 429 too many failures (Retry-After) · 503 database unreachable
 *
 * Lifetime: LIBIS_JWT_EXPIRE_TIME seconds from .env; unset = about 10 years, i.e. a session ends only by being revoked
 * (logout / a new login for the same account), as in the earlier LIBIS module. Set it (e.g. 3600) to make tokens expire.
 */

declare(strict_types=1);

require_once __DIR__ . '/../_shared/auth.php';

libis_cors_headers(['POST']);
libis_guard_method(['POST']);

$retryAfter = libis_login_blocked();
if ($retryAfter !== null) {
    header('Retry-After: ' . $retryAfter);
    libis_error(429, 'Too many failed attempts. Please try again later.');
}

$body     = libis_read_json_body();
$username = trim((string) ($body['username'] ?? ''));
$password = (string) ($body['password'] ?? '');
if ($username === '' || $password === '') {
    libis_error(400, 'Username and password are required.');
}

$pdo = libis_pdo_or_503();

try {
    $stmt = $pdo->prepare(
        'SELECT user_id, username, password_hash, user_level_id, is_active, profile
           FROM uac.users
          WHERE username = :u
          LIMIT 1'
    );
    $stmt->execute([':u' => $username]);
    $row = $stmt->fetch();
} catch (Throwable $e) {
    error_log('[libis-v1-login] user lookup failed: ' . $e->getMessage());
    libis_error(503, 'FIMS service is currently unavailable.');
}

// FIMS runs with CASE_SENSITIVE_PASSWORD = false (src/config.php): every login path lowercases the typed password before
// checking it and every save path lowercases before hashing (phpfn.php ComparePassword()), so the stored hash is of the
// LOWERCASED password. Checking the raw text here would reject any password with a letter in it.
$passwordOk = $row
    && filter_var($row['is_active'], FILTER_VALIDATE_BOOLEAN)
    && password_verify(strtolower($password), (string) $row['password_hash']);
if ($passwordOk && !libis_is_libis_account($row['profile'] ?? null)) {
    // Right password, but not a LIBIS account: same answer as a wrong password (see the header), logged for the admin.
    error_log('[libis-v1-login] refused: user_id ' . (int) $row['user_id'] . ' is not a LIBIS account (profile has no system=LIBIS)');
    $passwordOk = false;
}
if (!$passwordOk) {
    libis_login_failed();
    libis_error(401, 'Invalid credentials.');
}
libis_login_ok();

$userId = (int) $row['user_id'];

// One active session per (user, system): retire this account's live LIBIS session(s) before issuing the new one.
// Scoped to system = 'LIBIS', so a LIBIS login never touches a session issued for another surface.
try {
    $pdo->prepare(
        'UPDATE uac.jwt_sessions
            SET revoked_at = CURRENT_TIMESTAMP, revoke_reason = :reason
          WHERE user_id = :u AND system = :s AND revoked_at IS NULL'
    )->execute([':u' => $userId, ':s' => 'LIBIS', ':reason' => 'superseded-by-new-login']);
} catch (Throwable $e) {
    // Fail closed: not retiring the old row would hand out a second live token.
    error_log('[libis-v1-login] retire old session failed: ' . $e->getMessage());
    libis_error(503, 'FIMS service is currently unavailable.');
}

$ttl       = (int) libis_env('LIBIS_JWT_EXPIRE_TIME', '315360000');
$now       = time();
$expiresAt = $now + max(60, $ttl);
// Payload keys are user_id / user_level_id on purpose, NOT the userid / userlevel of an app token — see _shared/auth.php.
$jwt = libis_issue_jwt([
    'user_id'       => $userId,
    'username'      => $row['username'],
    'user_level_id' => $row['user_level_id'],
    'system'        => 'LIBIS',
    'iat'           => $now,
    'exp'           => $expiresAt,
    // Unique per token. Without it two logins of the same account in the same second are the same string, and the
    // session registry (unique on the token hash) would refuse the second one.
    'jti'           => bin2hex(random_bytes(8)),
]);

// Register the session. If this fails the token is NOT handed out: it would answer 401 to every call anyway.
$params = [
    ':h'   => hash('sha256', $jwt),
    ':u'   => $userId,
    ':s'   => 'LIBIS',
    ':iat' => $now,
    ':exp' => $expiresAt,
    ':ip'  => $_SERVER['REMOTE_ADDR'] ?? null,
    ':ua'  => isset($_SERVER['HTTP_USER_AGENT']) ? substr((string) $_SERVER['HTTP_USER_AGENT'], 0, 500) : null,
];
try {
    $ins = $pdo->prepare(
        'INSERT INTO uac.jwt_sessions (token_hash, user_id, system, issued_at, expires_at, client_ip, user_agent)
         VALUES (:h, :u, :s, to_timestamp(:iat), to_timestamp(:exp), :ip, :ua)'
    );
    try {
        $ins->execute($params);
    } catch (PDOException $e) {
        // A restored / copied database leaves the sequence behind MAX(session_id), so nextval() hands out a taken key:
        // resync it once and retry. Anything else is a real failure.
        if ($e->getCode() !== '23505' || !str_contains($e->getMessage(), 'jwt_sessions_pkey')) {
            throw $e;
        }
        error_log('[libis-v1-login] jwt_sessions sequence is behind MAX(session_id); resyncing');
        $pdo->query(
            "SELECT setval('uac.jwt_sessions_session_id_seq', COALESCE((SELECT MAX(session_id) FROM uac.jwt_sessions), 0) + 1, false)"
        );
        $ins->execute($params);
    }
} catch (Throwable $e) {
    error_log('[libis-v1-login] session insert failed: ' . $e->getMessage());
    libis_error(503, 'FIMS service is currently unavailable.');
}

try {
    $pdo->prepare('UPDATE uac.users SET last_login = NOW() WHERE user_id = :id')->execute([':id' => $userId]);
} catch (Throwable $e) {
    // best effort
}

libis_respond(200, [
    'JWT'        => $jwt,
    'issued_at'  => date('c', $now),
    'expires_at' => date('c', $expiresAt),
]);
