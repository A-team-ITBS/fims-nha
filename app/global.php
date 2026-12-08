<?php

namespace PHPMaker2024\FIMS;

include_once(dirname(__DIR__, 1) . "/app/lib/ApiService.php");
include_once(dirname(__DIR__, 1) . "/app/lib/NotificationManager.php");
include_once(dirname(__DIR__, 1) . "/app/lib/UserAccessService.php");
include_once(dirname(__DIR__, 1) . "/_shared/storage.php");


function ValidateJWT($request, $response)
{
    $authHeader = $request->getHeaderLine('Authorization');
    $jwt = str_replace('Bearer ', '', $authHeader);

    // Decode the JWT
    $payload = DecodeJwt($jwt);

    // If the JWT is invalid, return a 401 Unauthorized response
    if (isset($payload['failureMessage']) || !isset($jwt) || empty($jwt)) {
        $response = $response->withHeader('Content-Type', 'application/json');
        $response->getBody()->write(json_encode(['error' => 'Unauthorized']));
        return $response;
    }

    // If the JWT is valid, return null
    return null;
}


function AppConfig($option)
{
    $config["SYSTEM_CODE_PATH"] = "UAC";
    $config["UAC.users.photo"] = "s3://pg-itbs-dev/GF360/UAC/photo";


    return $config[$option];
}

function GetFilterValue($table = "", $field = "")
{
    # Use this to filter Specific fields on the table
    # You can able to use User Level or User Info to filter the data   

    if ($table == "audit_logs" && $field == "script") {
        return "script like '/".AppConfig("SYSTEM_CODE_PATH")."/%'";
    }

    if ($table == "systems" && $field == "system_code") {
        return "system_code like '%".AppConfig("SYSTEM_CODE_PATH")."%'";
    }

    if ($table == "users" && $field == "user_id") {
        return "user_id  IN (
                    SELECT user_id FROM user_level_assignments WHERE system_id in (
                        SELECT system_id FROM systems WHERE system_code like '%".AppConfig("SYSTEM_CODE_PATH")."%'
                    )
                )";
    }

    return "";
}
function GetDefaultValue($table = "", $field = "")
{
    # Use this to set default value Specific fields on the table
    # You can able to use User Level or User Info to filter the data
    return "";
}


// Sidebar: make the System Administrator (-1) menu follow the User Access matrix.
// AllowListMenu() (src/phpfn.php, PHPMaker-generated) always returns true for -1,
// so unchecked modules still showed for superadmin. Here, if the -1 level has a
// permission row for the menu item's module WITHOUT the List bit, the item is hidden.
// Menu only - page/API access for -1 is still unrestricted. Modules with no -1 row
// stay visible. Parent groups with no visible children are hidden by Menu::renderItem().
AddListener(MenuItemAddingEvent::NAME, function (MenuItemAddingEvent $event) {
    static $adminPrivByRoute = null;
    $item = $event->getMenuItem();
    if (!$item->Allowed || $item->IsCustomUrl || $item->Url == "" || !IsLoggedIn()) {
        return;
    }
    if (!in_array(AdvancedSecurity::ADMIN_USER_LEVEL_ID, (array)CurrentUserLevels())) {
        return;
    }
    if ($adminPrivByRoute === null) {
        $adminPrivByRoute = [];
        $privByTable = [];
        $rows = Session(SESSION_USER_LEVEL_PRIVS);
        if (is_array($rows)) {
            foreach ($rows as $row) {
                if ((string)($row[1] ?? '') === (string)AdvancedSecurity::ADMIN_USER_LEVEL_ID) {
                    $privByTable[$row[0]] = (int)($row[2] ?? 0);
                }
            }
        }
        foreach ($GLOBALS["USER_LEVEL_TABLES"] ?? [] as $table) {
            $key = ($table[4] ?? '') . ($table[0] ?? '');
            if (isset($table[5]) && array_key_exists($key, $privByTable)) {
                $adminPrivByRoute[$table[5]] = $privByTable[$key];
            }
        }
    }
    if (array_key_exists($item->Url, $adminPrivByRoute)
        && !($adminPrivByRoute[$item->Url] & Allow::LIST->value)) {
        $item->Allowed = false;
    }
});
