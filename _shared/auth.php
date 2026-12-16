<?php
// _shared/auth.php - Authentication helper functions

/**
 * Get system configuration array safely
 * @return array
 */

function getSystemConfig() {
    global $SYSTEM;
    
    // If global is already set, use it
    if (isset($SYSTEM) && is_array($SYSTEM)) {
        return $SYSTEM;
    }
    
    // Otherwise, load it from file
    $systemFile = __DIR__ . "/system.php";
    if (file_exists($systemFile)) {
        require($systemFile);
        return $SYSTEM;
    }
    
    return [];
}

/**
 * Check if user is logged in to any subsystem
 * @return bool
 */
function isAnyUserLoggedIn() {
    $SYSTEM = getSystemConfig();
    $subsystems = array_keys($SYSTEM);
    
    foreach ($subsystems as $subsystem) {
        $userNameKey = "{$subsystem}_Status_UserName";
        $userIdKey = "{$subsystem}_Status_UserID";
        
        if (!empty($_SESSION[$userNameKey]) && !empty($_SESSION[$userIdKey])) {
            return true;
        }
    }
    
    return false;
}

/**
 * Get the currently logged in user's username from any subsystem
 * @return string|null
 */
function getLoggedInUsername() {
    $SYSTEM = getSystemConfig();
    $subsystems = array_keys($SYSTEM);
    
    foreach ($subsystems as $subsystem) {
        $userNameKey = "{$subsystem}_Status_UserName";
        $userIdKey = "{$subsystem}_Status_UserID";
        
        if (!empty($_SESSION[$userNameKey]) && !empty($_SESSION[$userIdKey])) {
            return $_SESSION[$userNameKey];
        }
    }
    
    return null;
}

/**
 * Get the system where user is currently logged in
 * @return string|null
 */
function getLoggedInSystem() {
    $SYSTEM = getSystemConfig();
    $subsystems = array_keys($SYSTEM);
    
    foreach ($subsystems as $subsystem) {
        $userNameKey = "{$subsystem}_Status_UserName";
        $userIdKey = "{$subsystem}_Status_UserID";
        
        if (!empty($_SESSION[$userNameKey]) && !empty($_SESSION[$userIdKey])) {
            return $subsystem;
        }
    }
    
    return null;
}

/**
 * Detect whether the given username belongs to a LIBIS-only account (i.e. a
 * service account created for the LIBIS integration surface). Such accounts
 * MUST NOT be allowed to sign in through the FIMS UI login page — they are
 * intended only for programmatic use via `POST /LIBIS/api/v1/login`, which has
 * its own direct DB path and bypasses this check.
 *
 * Matching rule: an account is considered LIBIS-only when its
 * `uac.users.profile` JSON contains:
 *   - "system" = "LIBIS"
 *
 * Populated by `_assets/sql/00 - uac/04 - seed_data/10 - libis_service_account.sql`.
 * Used by models/Login.php (userLoggingIn) and app/api.php; the logic lives in _shared/libis-account.php.
 *
 * Fail-open behaviour: on any DB error, malformed JSON, or missing profile,
 * this returns `false` (i.e. allows the login attempt to continue to the
 * regular password check). A DB blip must NEVER lock human users out of FIMS.
 *
 * @param string $username Username as submitted on the login form.
 * @return bool            True when the account is LIBIS-only and MUST be rejected.
 */
function isLibisOnlyAccount(string $username): bool
{
    // One definition for the whole project: _shared/libis-account.php (fails open on any database error, as above).
    require_once __DIR__ . '/libis-account.php';

    return libis_account_is_libis_username($username);
}

/**
 * Get greeting based on time of day
 * @return string
 */
function getTimeBasedGreeting($username = 'User') {
    date_default_timezone_set('Asia/Manila');

    $hour = date('G');
    if ($hour >= 5 && $hour < 12) {
        return "Good morning, $username!";
    } elseif ($hour >= 12 && $hour < 17) {
        return "Good afternoon, $username!";
    } elseif ($hour >= 17 && $hour < 21) {
        return "Good evening, $username!";
    } else {
        return "Good night, $username!";
    }
}

