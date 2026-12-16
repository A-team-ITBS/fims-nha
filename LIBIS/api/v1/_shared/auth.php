<?php
/**
 * LIBIS v1 — shared helpers of the standalone endpoints under LIBIS/api/v1/*
 * ===========================================================================
 *
 * Every endpoint is its own small PHP file (LIBIS/api/v1/<name>/index.php) that bypasses Slim / PHPMaker, so LIBIS
 * can call it without the FIMS app stack. They all include this file.
 *
 * Responses:
 *   libis_respond(int $status, array $body)   — write JSON and exit
 *   libis_error(int $status, string $message) — the error envelope  { status, success:false, data:null, message }
 *   libis_send(array $result)                 — answer with what a service returned (its own 'status')
 *   libis_cors_headers(array $methods)        — CORS + JSON content type + no-store
 *   libis_guard_method(array $methods)        — answers OPTIONS, 405s any other verb
 *   libis_read_json_body(): array             — JSON body, else the form fields
 *
 * Database / config (the same .env the app reads, through _shared/load-env.php):
 *   libis_env(string $key, string $default)   — one .env value
 *   libis_pdo(): PDO                          — the request's one connection (throws)
 *   libis_pdo_or_503(): PDO                   — the same, answering 503 when the database is down
 *
 * Tokens (HS512, signed with JWT_SECRET):
 *   libis_issue_jwt(array $payload): string
 *   libis_is_libis_account(?string $profile)  — is this account a LIBIS account? (login and every token check)
 *   libis_require_auth(): array               — verifies the bearer token and returns its payload
 *   libis_revoke_session(PDO, hash, reason)   — soft-revokes a session row of uac.jwt_sessions
 *
 * Login throttling (failures only — the app's /api uses the same numbers):
 *   libis_login_blocked(): ?int   libis_login_failed(): void   libis_login_ok(): void
 *
 * WHY THE TOKEN IS NOT A FIMS /api TOKEN. The token is signed with the same JWT_SECRET as the rest of FIMS, but its
 * payload uses `user_id` / `user_level_id` (never `userid` / `userlevel`), which is what the app's $jwtMiddleware
 * (app/api.php) reads — so it answers 401 to a LIBIS token. And libis_require_auth() accepts ONLY a token that has a
 * live row in uac.jwt_sessions, which a token of the app never has. Do not "harmonise" the payload keys.
 *
 * WHO MAY USE THIS API. Only a LIBIS account — one whose uac.users.profile (JSON text) has "system":"LIBIS", the marker
 * _assets/sql/00 - uac/04 - seed_data/10 - libis_service_account.sql puts on `libis_service` and the app's own
 * the FIMS side reads too (_shared/libis-account.php). login refuses any other account (401, even with the right password) and
 * libis_require_auth() refuses any token of one (logout and every other call), so taking the marker off an account ends
 * its tokens at once. Fail closed: no profile / not JSON / no "system" = not a LIBIS account.
 * ===========================================================================
 */

declare(strict_types=1);

if (defined('LIBIS_AUTH_SHARED_LOADED')) {
    return;
}
define('LIBIS_AUTH_SHARED_LOADED', true);

date_default_timezone_set('Asia/Manila');

// LIBIS/api/v1/_shared → repo root is 4 levels up.
require_once dirname(__DIR__, 4) . '/_shared/load-env.php';
require_once dirname(__DIR__, 4) . '/_shared/libis-account.php';   // the one definition of "a LIBIS account"

const LIBIS_API_VERSION = '1.0.0';

// Same policy as the app's /api (app/api.php): 10 failures within 15 minutes lock the address out for 15 minutes.
const LIBIS_RL_MAX_ATTEMPTS = 10;
const LIBIS_RL_WINDOW       = 900;
const LIBIS_RL_LOCKOUT      = 900;

// ─── responses ──────────────────────────────────────────────────────────────

function libis_cors_headers(array $allowedMethods): void
{
    header('Access-Control-Allow-Origin: *');
    header('Access-Control-Allow-Methods: ' . implode(', ', $allowedMethods) . ', OPTIONS');
    header('Access-Control-Allow-Headers: Content-Type, Authorization, X-Authorization');
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
}

function libis_respond(int $status, array $body): void
{
    http_response_code($status);
    echo json_encode($body, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

function libis_error(int $status, string $message): void
{
    libis_respond($status, ['status' => $status, 'success' => false, 'data' => null, 'message' => $message]);
}

/** Answer with what a service returned: { status, success, data, message? } — `status` is the HTTP status too. */
function libis_send(array $result): void
{
    libis_respond((int) ($result['status'] ?? 500), $result);
}

function libis_guard_method(array $allowedMethods): void
{
    $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
    if ($method === 'OPTIONS') {
        http_response_code(204);
        exit;
    }
    if (!in_array($method, $allowedMethods, true)) {
        header('Allow: ' . implode(', ', $allowedMethods));
        libis_error(405, 'Method not allowed. Use ' . implode(' or ', $allowedMethods) . '.');
    }
}

function libis_read_json_body(): array
{
    $raw = file_get_contents('php://input');
    if ($raw !== false && $raw !== '') {
        $decoded = json_decode($raw, true);
        if (is_array($decoded)) {
            return $decoded;
        }
    }

    return !empty($_POST) ? $_POST : [];
}

// ─── config + database ──────────────────────────────────────────────────────

function libis_env(string $key, string $default = ''): string
{
    $value = env($key, $default);

    return $value === null ? $default : (string) $value;
}

function libis_pdo(): PDO
{
    static $pdo = null;
    if ($pdo === null) {
        $pdo = new PDO(
            sprintf(
                'pgsql:host=%s;port=%s;dbname=%s',
                libis_env('DB_HOST', 'localhost'),
                libis_env('DB_PORT', '5432'),
                libis_env('DB_NAME', 'fims')
            ),
            libis_env('DB_USER', 'postgres'),
            libis_env('DB_PASSWORD', ''),
            [
                PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES   => false,
            ]
        );
    }

    return $pdo;
}

function libis_pdo_or_503(): PDO
{
    try {
        return libis_pdo();
    } catch (Throwable $e) {
        error_log('[libis-v1] DB connect failed: ' . $e->getMessage());
        libis_error(503, 'FIMS service is currently unavailable.');
    }
}

// ─── tokens ─────────────────────────────────────────────────────────────────

function libis_b64url_encode(string $data): string
{
    return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
}

function libis_b64url_decode(string $data): ?string
{
    $pad = strlen($data) % 4;
    if ($pad) {
        $data .= str_repeat('=', 4 - $pad);
    }
    $decoded = base64_decode(strtr($data, '-_', '+/'), true);

    return $decoded === false ? null : $decoded;
}

function libis_jwt_secret(): string
{
    $secret = libis_env('JWT_SECRET');
    if ($secret === '') {
        error_log('[libis-v1] JWT_SECRET is missing from .env');
        libis_error(503, 'Server misconfigured (JWT_SECRET).');
    }

    return $secret;
}

function libis_issue_jwt(array $payload): string
{
    $seg1 = libis_b64url_encode(json_encode(['typ' => 'JWT', 'alg' => 'HS512'], JSON_UNESCAPED_SLASHES));
    $seg2 = libis_b64url_encode(json_encode($payload, JSON_UNESCAPED_SLASHES));
    $sig  = hash_hmac('sha512', $seg1 . '.' . $seg2, libis_jwt_secret(), true);

    return $seg1 . '.' . $seg2 . '.' . libis_b64url_encode($sig);
}

/** The raw bearer token of the request (X-Authorization, else Authorization), or null. */
function libis_get_bearer_token(): ?string
{
    $headers = function_exists('getallheaders') ? getallheaders() : [];
    $headers = array_change_key_case($headers ?: [], CASE_LOWER);
    $raw = $headers['x-authorization']
        ?? $_SERVER['HTTP_X_AUTHORIZATION']
        ?? $headers['authorization']
        ?? $_SERVER['HTTP_AUTHORIZATION']
        ?? null;
    if (!$raw) {
        return null;
    }
    $raw = trim((string) $raw);
    if (stripos($raw, 'Bearer ') === 0) {
        $token = trim(substr($raw, 7));

        return $token !== '' ? $token : null;
    }
    if (strpos($raw, ' ') !== false) {
        return null;
    }

    return $raw;
}

/** SHA-256 hex of the bearer token — what uac.jwt_sessions.token_hash holds. */
function libis_current_token_hash(): ?string
{
    $token = libis_get_bearer_token();

    return $token ? hash('sha256', $token) : null;
}

/** Soft-revoke a session by token hash (audit trail kept). Idempotent and best-effort: it never blocks the caller's own answer. */
function libis_revoke_session(PDO $pdo, string $tokenHash, string $reason): void
{
    try {
        $pdo->prepare(
            'UPDATE uac.jwt_sessions
                SET revoked_at = CURRENT_TIMESTAMP, revoke_reason = :r
              WHERE token_hash = :h AND revoked_at IS NULL'
        )->execute([':h' => $tokenHash, ':r' => $reason]);
    } catch (Throwable $e) {
        error_log('[libis-v1-auth] revoke failed: ' . $e->getMessage());
    }
}

/**
 * Is this account a LIBIS account? `$profile` is uac.users.profile: a JSON text with "system":"LIBIS" on a LIBIS account
 * (matched case-insensitively, as the app's isLibisOnlyAccount() does). Anything else — NULL, empty, not JSON, no
 * "system", another system — is NOT a LIBIS account: this answers true only on a positive match.
 */
function libis_is_libis_account(?string $profile): bool
{
    return libis_account_marked($profile);   // _shared/libis-account.php — shared with the FIMS login and API
}

/**
 * Verify the bearer token and return its payload (plus `_token_hash`), or answer 401 / 503 and stop.
 *
 * 1. signature (HS512) and the `exp` claim;
 * 2. the token has a live row in uac.jwt_sessions — it was issued by /LIBIS/api/v1/login (system 'LIBIS'), is not
 *    revoked, has not expired by the database clock, belongs to the user the payload names, and its `exp` is the
 *    stored expiry;
 * 3. the user is still active (deactivating the account ends its tokens at once);
 * 4. the user is a LIBIS account (libis_is_libis_account) — a token of any other account is refused, and its session
 *    revoked ('not-libis-account').
 *
 * Any discrepancy soft-revokes the session row (audit trail) and answers 401. A database error answers 503 (fail
 * closed: every endpoint depends on the database anyway).
 */
function libis_require_auth(): array
{
    $deny = static fn () => libis_error(401, 'Invalid authorization.');

    $token = libis_get_bearer_token();
    if (!$token) {
        $deny();
    }
    $secret = libis_jwt_secret();

    $parts = explode('.', $token);
    if (count($parts) !== 3) {
        error_log('[libis-v1-auth] token rejected: malformed (segment count)');
        $deny();
    }
    [$seg1, $seg2, $seg3] = $parts;

    $headerJson = libis_b64url_decode($seg1);
    $header     = $headerJson !== null ? json_decode($headerJson, true) : null;
    if (!is_array($header) || ($header['alg'] ?? '') !== 'HS512') {
        error_log('[libis-v1-auth] token rejected: header/alg mismatch');
        $deny();
    }

    $expectedSig = hash_hmac('sha512', $seg1 . '.' . $seg2, $secret, true);
    $actualSig   = libis_b64url_decode($seg3);
    if ($actualSig === null || !hash_equals($expectedSig, $actualSig)) {
        error_log('[libis-v1-auth] token rejected: bad signature');
        $deny();
    }

    $payloadJson = libis_b64url_decode($seg2);
    $payload     = $payloadJson !== null ? json_decode($payloadJson, true) : null;
    if (!is_array($payload)) {
        error_log('[libis-v1-auth] token rejected: payload not JSON');
        $deny();
    }
    if (!isset($payload['exp']) || !is_numeric($payload['exp']) || (int) $payload['exp'] <= time()) {
        error_log('[libis-v1-auth] token rejected: missing/expired exp claim');
        $deny();
    }

    $tokenHash = hash('sha256', $token);
    $pdo       = libis_pdo_or_503();

    try {
        $stmt = $pdo->prepare(
            'SELECT s.user_id, s.expires_at, s.revoked_at, u.is_active, u.profile
               FROM uac.jwt_sessions s
               JOIN uac.users u ON u.user_id = s.user_id
              WHERE s.token_hash = :h AND s.system = \'LIBIS\'
              LIMIT 1'
        );
        $stmt->execute([':h' => $tokenHash]);
        $session = $stmt->fetch();
    } catch (Throwable $e) {
        error_log('[libis-v1-auth] session lookup failed: ' . $e->getMessage());
        libis_error(503, 'FIMS service is currently unavailable.');
    }

    if (!$session) {
        error_log('[libis-v1-auth] token rejected: no session row (forged or purged)');
        $deny();
    }
    if (!empty($session['revoked_at'])) {
        error_log('[libis-v1-auth] token rejected: session revoked at ' . $session['revoked_at']);
        $deny();
    }
    $expiresAtEpoch = strtotime((string) $session['expires_at']);
    if ($expiresAtEpoch === false || $expiresAtEpoch <= time()) {
        libis_revoke_session($pdo, $tokenHash, 'expired');
        error_log('[libis-v1-auth] token rejected: database expiry passed');
        $deny();
    }
    if ((int) ($payload['user_id'] ?? 0) !== (int) $session['user_id']) {
        libis_revoke_session($pdo, $tokenHash, 'discrepancy');
        error_log('[libis-v1-auth] token rejected: user_id mismatch (payload vs session)');
        $deny();
    }
    if ((int) $payload['exp'] !== $expiresAtEpoch) {
        libis_revoke_session($pdo, $tokenHash, 'discrepancy');
        error_log('[libis-v1-auth] token rejected: exp claim does not match the stored expiry');
        $deny();
    }
    if (!filter_var($session['is_active'], FILTER_VALIDATE_BOOLEAN)) {
        libis_revoke_session($pdo, $tokenHash, 'user-inactive');
        error_log('[libis-v1-auth] token rejected: the account is no longer active');
        $deny();
    }
    if (!libis_is_libis_account($session['profile'] ?? null)) {
        libis_revoke_session($pdo, $tokenHash, 'not-libis-account');
        error_log('[libis-v1-auth] token rejected: user_id ' . (int) $session['user_id'] . ' is not a LIBIS account (profile has no system=LIBIS)');
        $deny();
    }

    $payload['_token_hash'] = $tokenHash;

    return $payload;
}

// ─── login throttling ───────────────────────────────────────────────────────

function libis_rl_key(): string
{
    // REMOTE_ADDR only — X-Forwarded-For is client-controlled, so it must not decide who is locked out (same as app/api.php).
    return 'rl_libis_' . md5((string) ($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0'));
}

function libis_rl_read(string $key): array
{
    if (function_exists('apcu_fetch')) {
        $data = apcu_fetch($key, $ok);

        return ($ok && is_array($data)) ? $data : [];
    }
    $file = sys_get_temp_dir() . DIRECTORY_SEPARATOR . $key . '.json';
    if (is_file($file)) {
        $data = json_decode((string) file_get_contents($file), true);

        return is_array($data) ? $data : [];
    }

    return [];
}

function libis_rl_write(string $key, array $data, int $ttl): void
{
    if (function_exists('apcu_store')) {
        apcu_store($key, $data, $ttl);

        return;
    }
    @file_put_contents(sys_get_temp_dir() . DIRECTORY_SEPARATOR . $key . '.json', json_encode($data), LOCK_EX);
}

/** Seconds left of the lockout when this address is locked out, else null. */
function libis_login_blocked(): ?int
{
    $data = libis_rl_read(libis_rl_key());
    if (!empty($data['blocked_until']) && $data['blocked_until'] > time()) {
        return (int) $data['blocked_until'] - time();
    }

    return null;
}

function libis_login_failed(): void
{
    $key  = libis_rl_key();
    $now  = time();
    $data = libis_rl_read($key);
    if (empty($data) || $now - (int) ($data['window_start'] ?? 0) >= LIBIS_RL_WINDOW) {
        $data = ['attempts' => 0, 'window_start' => $now, 'blocked_until' => 0];
    }
    $data['attempts']++;
    if ($data['attempts'] >= LIBIS_RL_MAX_ATTEMPTS) {
        $data['blocked_until'] = $now + LIBIS_RL_LOCKOUT;
    }
    libis_rl_write($key, $data, LIBIS_RL_WINDOW + LIBIS_RL_LOCKOUT);
}

function libis_login_ok(): void
{
    $key = libis_rl_key();
    if (function_exists('apcu_delete')) {
        apcu_delete($key);

        return;
    }
    $file = sys_get_temp_dir() . DIRECTORY_SEPARATOR . $key . '.json';
    if (is_file($file)) {
        @unlink($file);
    }
}
