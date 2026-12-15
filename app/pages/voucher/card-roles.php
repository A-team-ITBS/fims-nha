<?php
namespace PHPMaker2024\FIMS;

// Who sees the DV's role cards — shared by the add / edit form (form.php) and the View modal (readone.php), which show the SAME cards:
//   $_vf_showBoxA  Certification (Box A)                              Originating (Regional / District) + superadmin
//   $_vf_showBoxB  Obligation, Object Code (Box B), Funds Certification  FMD + superadmin
//   $_vf_showAcct  Accounting Entry (Box B), Pre-Audit Checklist, Journal, Accounting Certification  Accounting + superadmin
// Display only (the API is what enforces anything). Included once per request.
// The role is read from the user's own rc_code (fims.responsibility_code) — the organisation's code for the unit, never the surrogate rc_id.
// The codes are inlined (they mirror GlobalService::CENTRAL_REVIEW_RC_CODE_FROM / CENTRAL_REVIEW_RC_CODE and Accounting's 35-074-0000000-031):
// app/lib is NOT autoloaded in page context (only app/api.php requires it), so Service\GlobalService can't be called from here — doing so
// threw, the catch below swallowed it and every non-superadmin saw no card at all.
//   Originating (Regional / District office): rc_code at or after 35-074-0000001-000 (the central departments sort before it)
//   FMD: 35-074-0000000-032        Accounting: 35-074-0000000-031        superadmin: user level -1 (or the built-in administrator, user id -1)
$_vf_showBoxA = false;
$_vf_showBoxB = false;
$_vf_showAcct = false;
try {
    $_vf_uid   = (int) CurrentUserID();
    $_vf_level = (string) CurrentUserLevel();
    $_vf_isSuper = $_vf_uid === -1 || in_array(-1, array_map('intval', explode(',', $_vf_level)), true);
    if (!$_vf_isSuper && $_vf_uid > 0) {
        $_vf_row = ExecuteRow(
            'SELECT u.user_level_id, rc.rc_code FROM uac.users u LEFT JOIN fims.responsibility_code rc ON rc.rc_id = u.rc_id WHERE u.user_id = ' . $_vf_uid,
            'DB'
        );
        $_vf_isSuper = $_vf_row && in_array(-1, array_map('intval', explode(',', (string) $_vf_row['user_level_id'])), true);
        $_vf_rc = trim((string) ($_vf_row['rc_code'] ?? ''));
        $_vf_showBoxA = $_vf_rc !== '' && strcmp($_vf_rc, '35-074-0000001-000') >= 0;
        $_vf_showBoxB = $_vf_rc === '35-074-0000000-032';
        $_vf_showAcct = $_vf_rc === '35-074-0000000-031';
    }
    if ($_vf_isSuper) {
        $_vf_showBoxA = $_vf_showBoxB = $_vf_showAcct = true;
    }
} catch (\Throwable $e) {
    $_vf_showBoxA = false;
    $_vf_showBoxB = false;
    $_vf_showAcct = false;
    LogError('voucher/card-roles: could not tell the user\'s role — ' . $e->getMessage());
}
