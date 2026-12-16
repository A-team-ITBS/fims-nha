<?php

namespace PHPMaker2024\FIMS; // Change this to your name space
use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;
use Psr\Http\Server\RequestHandlerInterface as RequestHandler;

// Bootstrap PagePermission for API routes
require_once dirname(__DIR__, 1) . '/_shared/PagePermission.php';
require_once dirname(__DIR__, 1) . '/_shared/libis-account.php';
\PagePermission::boot('PHPMaker2024\\FIMS');

// ---------------------------------------------------------------------------
// Brute-force / rate-limit helpers
// Tracks failed auth attempts per IP using APCu (preferred) or temp-file fallback.
// Config: 10 failures within a 15-minute window → 15-minute lockout.
// ---------------------------------------------------------------------------
const RATELIMIT_MAX_ATTEMPTS = 10;
const RATELIMIT_WINDOW       = 900; // 15 minutes
const RATELIMIT_LOCKOUT      = 900; // 15 minutes

function apiGetClientIp(): string
{
    // REMOTE_ADDR is the reliable source; nginx in this project does not forward
    // a proxy IP header, so we do NOT trust X-Forwarded-For to prevent IP spoofing.
    return $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
}

function apiRateLimitKey(string $ip): string
{
    return 'rl_api_' . md5($ip);
}

function apiRateLimitRead(string $key): array
{
    if (function_exists('apcu_fetch')) {
        $data = apcu_fetch($key, $ok);
        return ($ok && is_array($data)) ? $data : [];
    }
    $file = sys_get_temp_dir() . DIRECTORY_SEPARATOR . $key . '.json';
    if (is_file($file)) {
        $data = json_decode(file_get_contents($file), true);
        return is_array($data) ? $data : [];
    }
    return [];
}

function apiRateLimitWrite(string $key, array $data, int $ttl): void
{
    if (function_exists('apcu_store')) {
        apcu_store($key, $data, $ttl);
        return;
    }
    $file = sys_get_temp_dir() . DIRECTORY_SEPARATOR . $key . '.json';
    file_put_contents($file, json_encode($data), LOCK_EX);
}

/**
 * Check if IP is currently rate-limited.
 * Returns ['blocked' => bool, 'retry_after' => int].
 */
function apiCheckRateLimit(string $ip): array
{
    $key  = apiRateLimitKey($ip);
    $now  = time();
    $data = apiRateLimitRead($key);

    if (empty($data)) {
        return ['blocked' => false];
    }

    // Active lockout?
    if (!empty($data['blocked_until']) && $data['blocked_until'] > $now) {
        return ['blocked' => true, 'retry_after' => $data['blocked_until'] - $now];
    }

    // Expired window — clean slate
    if ($now - ($data['window_start'] ?? 0) >= RATELIMIT_WINDOW) {
        apiRateLimitWrite($key, ['attempts' => 0, 'window_start' => $now, 'blocked_until' => 0], RATELIMIT_WINDOW);
    }

    return ['blocked' => false];
}

/** Increment failure counter for an IP; impose lockout when threshold is reached. */
function apiRecordFailedAttempt(string $ip): void
{
    $key  = apiRateLimitKey($ip);
    $now  = time();
    $data = apiRateLimitRead($key);

    if (empty($data) || $now - ($data['window_start'] ?? 0) >= RATELIMIT_WINDOW) {
        $data = ['attempts' => 0, 'window_start' => $now, 'blocked_until' => 0];
    }

    $data['attempts']++;
    if ($data['attempts'] >= RATELIMIT_MAX_ATTEMPTS) {
        $data['blocked_until'] = $now + RATELIMIT_LOCKOUT;
    }

    apiRateLimitWrite($key, $data, RATELIMIT_WINDOW + RATELIMIT_LOCKOUT);
}

/** Clear failure counter for an IP on successful authentication. */
function apiResetRateLimit(string $ip): void
{
    $key = apiRateLimitKey($ip);
    if (function_exists('apcu_delete')) {
        apcu_delete($key);
        return;
    }
    $file = sys_get_temp_dir() . DIRECTORY_SEPARATOR . $key . '.json';
    if (is_file($file)) {
        @unlink($file);
    }
}
// ---------------------------------------------------------------------------

$jwtMiddleware = function (Request $request, RequestHandler $handler): Response {
    // --- Brute-force protection ---
    $clientIp  = apiGetClientIp();
    $rateLimit = apiCheckRateLimit($clientIp);
    if ($rateLimit['blocked']) {
        $response = new \Nyholm\Psr7\Response();
        $response = $response->withHeader('Content-Type', 'application/json');
        $response = $response->withHeader('Retry-After', (string) ($rateLimit['retry_after'] ?? RATELIMIT_LOCKOUT));
        $response->getBody()->write(json_encode(['error' => 'Too Many Requests', 'message' => 'Too many failed attempts. Please try again later.']));
        return $response->withStatus(429);
    }

    // Ensure session data is available for session-based API calls.
    if (session_status() !== PHP_SESSION_ACTIVE) {
        @session_start();
    }

    // SESSION_USER_ID/SESSION_USER_LEVEL_ID/SESSION_USER_NAME (src/constants.php)
    // resolve to "FIMS_Status_UserID" etc. in this project (PROJECT_NAME =
    // "FIMS") — the literal "UAC_Status_*"/"ACCOUNTING_Status_*" keys below are
    // kept only as a fallback for a shared SSO session with those sibling apps,
    // if one is ever set up; they don't exist in this project's own session.
    $sessionUserId = (int) ($_SESSION[SESSION_USER_ID] ?? $_SESSION['UAC_Status_UserID'] ?? $_SESSION['ACCOUNTING_Status_UserID'] ?? 0);
    // NOTE: user_level_id can be a comma-separated multi-role string (e.g.
    // "4001,9006"). Do NOT (int) cast this — PHP's int cast truncates at the
    // first comma, silently dropping every role after the first, and that
    // truncated value gets written back into this system's own session via
    // Security->loginUser() below, breaking access for the rest of the session.
    $sessionUserLevel = $_SESSION[SESSION_USER_LEVEL_ID] ?? $_SESSION['UAC_Status_UserLevel'] ?? $_SESSION['ACCOUNTING_Status_UserLevel'] ?? (string) AdvancedSecurity::ANONYMOUS_USER_LEVEL_ID;
    $sessionUsername = (string) ($_SESSION[SESSION_USER_NAME] ?? $_SESSION['UAC_Status_UserName'] ?? $_SESSION['ACCOUNTING_Status_UserName'] ?? '');

    // Release the session lock now, before the JWT decode / loginUser() DB work below. PHP's file
    // session handler holds an exclusive lock from session_start() until the request ends (or this
    // call), so the 5-8 API calls a page fires on load queued behind one another — each one waiting
    // for the previous one's auth work to finish — instead of running in parallel: a long loading
    // screen. $_SESSION stays readable in memory (and loginUser() may still set values in it for
    // this request); only writes are no longer persisted, so this is limited to GET (read-only)
    // requests. POST/PUT/DELETE keep the lock since some of those legitimately update the session.
    if ($request->getMethod() === 'GET' && session_status() === PHP_SESSION_ACTIVE) {
        session_write_close();
    }

    $authHeader = $request->getHeaderLine('Authorization');
    if (!$authHeader) {
        $authHeader = $request->getHeaderLine('X-Authorization');
    }

    $payload = null;
    $jwt = '';

    // If request has no bearer token but a logged-in session exists, trust session.
    // NOTE: the superadmin's session user id is -1 (ADMIN_USER_LEVEL_ID), so test
    // "logged in" as != 0, not > 0, or the superadmin is wrongly rejected.
    if (!$authHeader && $sessionUserId !== 0) {
        $payload = [
            'username' => $sessionUsername,
            'userid' => $sessionUserId,
            'parentuserid' => null,
            'userlevel' => $sessionUserLevel,
            'userprimarykey' => null,
            'permission' => 0
        ];
    } else {
        if (!$authHeader) {
            $authHeader = GetJwtToken();
        }
        $jwt = str_replace('Bearer ', '', $authHeader);

        // Decode the JWT
        $payload = DecodeJwt($jwt);
    }

    // If the JWT/session payload is invalid, return a 401 Unauthorized response
    if (!is_array($payload) || isset($payload['failureMessage']) || (empty($jwt) && $sessionUserId === 0)) {
        apiRecordFailedAttempt($clientIp);
        $response = new \Nyholm\Psr7\Response();
        $response = $response->withHeader('Content-Type', 'application/json');
        $response->getBody()->write(json_encode(['error' => 'Unauthorized']));
        return $response->withStatus(401);
    }

    // Reject unauthenticated (anonymous) users.
    // GetJwtToken() always returns a valid JWT, including anonymous users.
    // A logged-in app/UAC session is allowed even when bearer token is missing.
    $jwtUserLevel = (int) ($payload['userlevel'] ?? AdvancedSecurity::ANONYMOUS_USER_LEVEL_ID);
    $jwtUserId = (int) ($payload['userid'] ?? 0);
    if ($jwtUserLevel == AdvancedSecurity::ANONYMOUS_USER_LEVEL_ID && $sessionUserId === 0 && $jwtUserId <= 0) {
        apiRecordFailedAttempt($clientIp);
        $response = new \Nyholm\Psr7\Response();
        $response = $response->withHeader('Content-Type', 'application/json');
        $response->getBody()->write(json_encode(['error' => 'Unauthorized', 'message' => 'Login required']));
        return $response->withStatus(401);
    }

    // A LIBIS account (uac.users.profile "system":"LIBIS") is not a FIMS user. A FIMS token of one is already refused
    // by the app-level guard below (which tells us here whom it checked); this covers the other way in — a browser
    // SESSION of one — and the token case when the guard did not run. Fails open (see libis_account_marked_by_user_id).
    $libisCheckId = $jwtUserId > 0 ? $jwtUserId : $sessionUserId;
    if ($libisCheckId > 0 && $request->getAttribute('libis_checked_user_id') !== $libisCheckId
        && libis_account_marked_by_user_id($libisCheckId)) {
        $response = new \Nyholm\Psr7\Response();
        $response = $response->withHeader('Content-Type', 'application/json');
        $response->getBody()->write(json_encode(['error' => 'Unauthorized', 'message' => 'A LIBIS account cannot use the FIMS API.']));
        return $response->withStatus(401);
    }

    // Login the user via Security so that CurrentUserID() works in services.
    // The custom $jwtMiddleware doesn't call Security->loginUser() unlike the
    // PHPMaker JwtMiddleware class, so user_id from JWT is always -1 (guest).
    //
    // $Language must be set up BEFORE loginUser(): it calls setupUserLevel() ->
    // setupUserLevelEx() (src/AdvancedSecurity.php), which — the first time ever
    // (no Anonymous row yet in the user-level table) — dereferences the global
    // $Language to phrase("UserAnonymous"). ApiPermissionMiddleware::__invoke()
    // already does this same assignment (src/ApiPermissionMiddleware.php:63),
    // but that class is only wired onto PHPMaker's own catch-all API route
    // (src/apiroutes.php) — every custom route under app/routes/*.php goes
    // through this $jwtMiddleware instead, which never did this, so any of
    // those routes hit first (on a fresh DB, before the Anonymous row exists)
    // fatals with "Call to a member function phrase() on null".
    global $Language, $Security;
    $Language = Container("app.language");
    $Security = Container("app.security");
    $Security->loginUser(
        $payload['username'] ?? '',
        $payload['userid'] ?? null,
        $payload['parentuserid'] ?? null,
        $payload['userlevel'] ?? AdvancedSecurity::ANONYMOUS_USER_LEVEL_ID,
        $payload['userprimarykey'] ?? null,
        $payload['permission'] ?? 0
    );

    // Successful authentication — reset brute-force counter for this IP.
    apiResetRateLimit($clientIp);

    // userid in the JWT may be null/-1 if auth was done through UAC (a separate app).
    // Fall back to common session keys that UAC sets so write operations get the real ID.
    $user_id = (int) ($payload['userid'] ?? 0);
    if ($user_id <= 0) {
        $user_id = (int) ($_SESSION['UAC_Status_UserID']
            ?? $_SESSION['ACCOUNTING_Status_UserID']
            ?? 0);
    }
    $request = $request->withAttribute('user_id', $user_id);

    $user_level = (int) ($payload['userlevel'] ?? AdvancedSecurity::ANONYMOUS_USER_LEVEL_ID);
    if ($user_level === AdvancedSecurity::ANONYMOUS_USER_LEVEL_ID) {
        $user_level = (int) ($_SESSION['UAC_Status_UserLevel'] ?? $_SESSION['ACCOUNTING_Status_UserLevel'] ?? AdvancedSecurity::ANONYMOUS_USER_LEVEL_ID);
    }
    $request = $request->withAttribute('user_level', $user_level);

    // If the JWT/session is valid, pass the request to the next middleware
    $response = $handler->handle($request);
    return $response;
};

// Access middleware for permission checking
$accessMiddleware = function (Request $request, RequestHandler $handler): Response {
    // Add your access control logic here
    // Example: Check user permissions based on endpoint and method

    $response = $handler->handle($request);
    return $response;
};

// ---------------------------------------------------------------------------
// A LIBIS account (uac.users.profile "system":"LIBIS", e.g. libis_service) is for the LIBIS API only
// (/LIBIS/api/v1/*). It must never obtain or use a FIMS token. Three independent layers, so that no single way of
// sending the request (or a future change to one layer) opens a hole:
//
//   1. THE LOGIN ROUTE ("login" = POST /api/login, the call that mints FIMS tokens) refuses a LIBIS user name with an
//      empty 401 — identical to a wrong password, no hint that the account exists or what it is. The guard is
//      attached to the ROUTE, so it runs after routing and body parsing and reads the very data the login code reads:
//      form, JSON, XML, multipart, the name in the query or the body, twice, as a list — every value under the
//      user-name key is checked, wherever it came from. (A guard in front of body parsing was bypassed that way.)
//   2. EVERY REQUEST carrying a FIMS bearer token (either header) whose owner is a LIBIS account is refused (401) —
//      on all routes, the generated ones too — covering tokens issued before the marker was set.
//   3. EVERY RESPONSE that would hand out a FIMS token is inspected: a token issued to a LIBIS account is withheld
//      (empty 401) and the session that login created is destroyed, whichever route or format got it that far.
//
// All three fail open on a database error (see _shared/libis-account.php). The web login form is guarded separately in
// models/Login.php::userLoggingIn (POST /api/login does NOT run that model).
// ---------------------------------------------------------------------------

/**
 * Is the uac.users row with this id a LIBIS account? Uses the app's own connection (one primary-key lookup).
 * Fails open: a database error returns false, never blocks anybody (every route needs the database anyway).
 */
function libis_account_marked_by_user_id(int $userId): bool
{
    if ($userId <= 0) {
        return false; // the superadmin's id is -1 and is never a LIBIS account
    }
    try {
        $profile = ExecuteScalar('SELECT profile FROM uac.users WHERE user_id = ' . $userId);
    } catch (\Throwable $e) {
        return false;
    }

    return libis_account_marked(is_string($profile) ? $profile : null);
}

/** Do these decoded JWT claims belong to a LIBIS account? Looks at the user id; with no id, at the user name. */
function libis_claims_are_libis($claims): bool
{
    if (!is_array($claims)) {
        return false;
    }
    $userId = (int) ($claims['userid'] ?? 0);
    if ($userId > 0) {
        return libis_account_marked_by_user_id($userId);
    }
    $name = $claims['username'] ?? '';

    return is_string($name) && $name !== '' && libis_account_is_libis_username($name);
}

/** The ways the API's consumers cut "Bearer " off a header value (they differ), plus the value itself. */
function libis_token_candidates(string $header): array
{
    $header = trim($header);

    return $header === '' ? [] : array_values(array_unique([
        $header,
        trim((string) preg_replace('/^Bearer\s+/i', '', $header)),
        trim(str_replace('Bearer ', '', $header)),
    ]));
}

function libis_unauthorized(string $message = ''): Response
{
    $response = new \Nyholm\Psr7\Response(401);
    if ($message === '') {
        return $response; // empty body: exactly what a wrong password gets
    }
    $response = $response->withHeader('Content-Type', 'application/json');
    $response->getBody()->write(json_encode(['error' => 'Unauthorized', 'message' => $message]));

    return $response;
}

// Layer 1 — the login route itself.
try {
    $app->getRouteCollector()->getNamedRoute('login')->add(function (Request $request, RequestHandler $handler): Response {
        $field = (string) Config('API_LOGIN_USERNAME');
        $names = libis_account_names_in($request->getQueryParams(), $field);
        array_push($names, ...libis_account_names_in($request->getParsedBody(), $field));
        if ($names && libis_account_any_username($names)) {
            error_log('[fims-api-login] a LIBIS account tried to get a FIMS token; refused');

            return libis_unauthorized();
        }

        return $handler->handle($request);
    });
} catch (\Throwable $e) {
    // Layers 2 and 3 still stop a token being issued or used; but say loudly that layer 1 is missing.
    error_log('[fims-api-login] LIBIS guard NOT attached to the login route: ' . $e->getMessage());
}

// Layers 2 and 3 — every request and every response.
$app->add(function (Request $request, RequestHandler $handler): Response {
    // 2. a FIMS token of a LIBIS account (X-Authorization and Authorization are both looked at — the API's consumers
    //    read different ones first)
    foreach ([(string) Config('JWT.AUTH_HEADER'), 'Authorization'] as $headerName) {
        foreach (libis_token_candidates($request->getHeaderLine($headerName)) as $token) {
            $claims = DecodeJwt($token);
            if (!is_array($claims) || isset($claims['failureMessage'])) {
                continue;
            }
            $userId = (int) ($claims['userid'] ?? 0);
            if ($userId > 0) {
                // Remember who was checked so $jwtMiddleware does not look the same account up again.
                $request = $request->withAttribute('libis_checked_user_id', $userId);
            }
            if (libis_claims_are_libis($claims)) {
                return libis_unauthorized('A LIBIS account cannot use the FIMS API.');
            }
        }
    }

    $response = $handler->handle($request);

    // 3. a token about to leave the server: {"JWT":"..."} is small, so only small JSON answers are looked at
    if ($response->getStatusCode() === 200 && stripos($response->getHeaderLine('Content-Type'), 'json') !== false) {
        $body = $response->getBody();
        $size = $body->getSize();
        if ($size !== null && $size > 0 && $size <= 4096 && $body->isSeekable()) {
            $text = (string) $body;
            $body->rewind();
            if (strpos($text, '"JWT"') !== false) {
                $issued = json_decode($text, true);
                if (is_array($issued) && is_string($issued['JWT'] ?? null) && libis_claims_are_libis(DecodeJwt($issued['JWT']))) {
                    error_log('[fims-api-login] a FIMS token for a LIBIS account was about to be issued; withheld');
                    if (session_status() === PHP_SESSION_ACTIVE) { // the login created a session: do not leave it usable
                        $_SESSION = [];
                        session_destroy();
                    }

                    return libis_unauthorized();
                }
            }
        }
    }

    return $response;
});

// Service classes and route files are auto-discovered — drop a new .php file
// into app/services/ or app/routes/ (not starting with "_") and it's picked
// up automatically, no manual include() needed here.
$appBase = dirname(__DIR__, 1) . '/app/';

// Shared helpers (app/lib is not auto-discovered): GlobalService::generateProgramCode(), …
require_once $appBase . 'lib/GlobalService.php';

foreach (glob($appBase . 'services/[!_]*.php') ?: [] as $f) {
    require_once $f;
}

foreach (glob($appBase . 'routes/[!_]*.php') ?: [] as $f) {
    require_once $f;
}
