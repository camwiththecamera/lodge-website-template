<?php
// Signs the current user out and returns to the sign-in page.
// A member's remember-me token is cleared too, so this phone will ask
// for a password at the next sign-in.

require __DIR__ . '/lib.php';
portal_session_start();

$rememberUserId = null;
if (!empty($_SESSION['user_id'])) {
    $rememberUserId = (int)$_SESSION['user_id'];
}
remember_clear($rememberUserId);

$_SESSION = array();
if (ini_get('session.use_cookies')) {
    $params = session_get_cookie_params();
    setcookie(session_name(), '', time() - 42000, $params['path'], $params['domain'], $params['secure'], $params['httponly']);
}
session_destroy();

header('Location: login.php');
exit;
