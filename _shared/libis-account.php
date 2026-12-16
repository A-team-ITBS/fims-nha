<?php
/**
 * LIBIS accounts — the one definition of "this account belongs to LIBIS".
 * ===========================================================================
 *
 * A LIBIS account is a uac.users row whose `profile` (a JSON text) contains "system":"LIBIS" — the marker
 * _assets/sql/00 - uac/04 - seed_data/10 - libis_service_account.sql puts on `libis_service`. The match is
 * case-insensitive. Anything else (no profile, empty, not JSON, no "system", another system) is not a LIBIS account.
 *
 * Who uses it, and how each one fails when it cannot tell:
 *
 *   LIBIS/api/v1/_shared/auth.php   libis_is_libis_account()   Only a LIBIS account may use the LIBIS API (login,
 *                                                              logout, every call).                  Fails CLOSED.
 *   app/api.php  (login route)      POST /api/login           A LIBIS account is answered like a wrong password: no
 *                                                              FIMS token is ever issued to it. Attached to the route,
 *                                                              so it sees the parsed credentials, whatever the format.
 *   app/api.php  (every response)   a token about to be issued Withheld if it belongs to a LIBIS account, and the
 *                                                              session the login created is destroyed.      Fails OPEN.
 *   app/api.php  (every request)    any FIMS bearer token      A token that belongs to a LIBIS account is refused
 *                                                              (401) on every API route, generated ones too. OPEN.
 *   app/api.php  ($jwtMiddleware)   browser session            A live FIMS session of a LIBIS account is refused on
 *                                                              the custom routes.                    Fails OPEN.
 *   models/Login.php                userLoggingIn()            The web login form refuses it like a wrong password.
 *                                                              (Generated file — mirrored in _source/FIMS.pmp as the
 *                                                              login page's User_LoggingIn event.)   Fails OPEN.
 *   _shared/auth.php                isLibisOnlyAccount()       The older name of the user-name check below.
 *
 * (POST /api/login does NOT run models/Login.php — it goes straight to controllers/ApiController.php — which is why
 * it has its own guard in app/api.php.)
 *
 * FIMS side fails open because a database hiccup must never lock people out of FIMS (and every FIMS route needs the
 * database anyway); the LIBIS side fails closed because there the account check IS the authorization.
 *
 * Do not remove the marker from `profile` of a LIBIS account: it would stop working on the LIBIS API at once.
 * ===========================================================================
 */

declare(strict_types=1);

if (defined('LIBIS_ACCOUNT_SHARED_LOADED')) {
    return;
}
define('LIBIS_ACCOUNT_SHARED_LOADED', true);

require_once __DIR__ . '/load-env.php';

/**
 * Does this uac.users.profile text mark a LIBIS account? Pure: no database. True only on a positive match.
 */
function libis_account_marked(?string $profile): bool
{
    if ($profile === null || trim($profile) === '') {
        return false;
    }
    $decoded = json_decode($profile, true);
    if (!is_array($decoded) || !is_string($decoded['system'] ?? null)) {
        return false;
    }

    return strtoupper(trim($decoded['system'])) === 'LIBIS';
}

/**
 * Is any account with this user name a LIBIS account?  Opens its own connection (the .env DB_* values).
 * Returns false on any database problem (fail open — see the header). The user name is compared without regard to
 * case, so the check cannot be sidestepped by typing the name in another case.
 */
function libis_account_is_libis_username(string $username): bool
{
    $username = trim($username);
    if ($username === '') {
        return false;
    }

    return libis_account_any_marked('lower(username) = lower(:v)', $username, PDO::PARAM_STR);
}

/** Is the account with this user id a LIBIS account?  Same connection and fail-open rule as above. */
function libis_account_is_libis_user_id(int $userId): bool
{
    if ($userId <= 0) {
        return false;
    }

    return libis_account_any_marked('user_id = :v', $userId, PDO::PARAM_INT);
}

/** @internal  $where is one of the two literals above, never user input. */
function libis_account_any_marked(string $where, string|int $value, int $paramType): bool
{
    static $pdo = null; // one connection per request, however many names are checked
    try {
        $pdo ??= new PDO(
            sprintf(
                'pgsql:host=%s;port=%s;dbname=%s',
                (string) env('DB_HOST', 'localhost'),
                (string) env('DB_PORT', '5432'),
                (string) env('DB_NAME', 'fims')
            ),
            (string) env('DB_USER', 'postgres'),
            (string) env('DB_PASSWORD', ''),
            [
                PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES   => false,
                PDO::ATTR_TIMEOUT            => 5,
            ]
        );
        $stmt = $pdo->prepare('SELECT profile FROM uac.users WHERE ' . $where);
        $stmt->bindValue(':v', $value, $paramType);
        $stmt->execute();
        foreach ($stmt->fetchAll() as $row) {
            if (libis_account_marked($row['profile'] ?? null)) {
                return true;
            }
        }
    } catch (Throwable $e) {
        error_log('[libis-account] lookup failed, treating the account as not LIBIS: ' . $e->getMessage());
    }

    return false;
}

/**
 * Every value a request body or query carries under a key named $field (case-insensitive), at any depth, as strings.
 * Takes whatever the body parser produced — array (form, JSON), object (XML) — so it does not matter which format the
 * credentials arrived in, or whether the name is a scalar, a list or nested: every leaf under that key is returned.
 *
 * @return list<string>
 */
function libis_account_names_in(mixed $data, string $field, int $depth = 0): array
{
    if ($depth > 8) {
        return [];
    }
    if (is_object($data)) {
        $data = json_decode((string) json_encode($data), true); // SimpleXMLElement & co. -> array
    }
    if (!is_array($data)) {
        return [];
    }
    $found = [];
    foreach ($data as $key => $value) {
        if (strcasecmp((string) $key, $field) === 0) {
            if (is_object($value)) {
                $value = json_decode((string) json_encode($value), true);
            }
            if (is_array($value)) {
                array_walk_recursive($value, static function ($leaf) use (&$found): void {
                    if (is_scalar($leaf)) {
                        $found[] = (string) $leaf;
                    }
                });
            } elseif (is_scalar($value)) {
                $found[] = (string) $value;
            }
        } elseif (is_array($value) || is_object($value)) {
            array_push($found, ...libis_account_names_in($value, $field, $depth + 1));
        }
    }

    return $found;
}

/** Is any of these names a LIBIS account? (the first hit wins; same fail-open rule) */
function libis_account_any_username(array $names): bool
{
    foreach (array_unique($names) as $name) {
        if (libis_account_is_libis_username((string) $name)) {
            return true;
        }
    }

    return false;
}
