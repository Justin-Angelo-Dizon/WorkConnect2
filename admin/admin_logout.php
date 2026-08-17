<?php
// admin_logout.php
session_start();

// 1. Unset all of the session variables
$_SESSION = array();

// 2. Destroy the session cookie to completely wipe the trace
if (ini_get("session.use_cookies")) {
    $params = session_get_cookie_params();
    setcookie(session_name(), '', time() - 42000,
        $params["path"], $params["domain"],
        $params["secure"], $params["httponly"]
    );
}

// 3. Destroy the session entirely
session_destroy();

// 4. Redirect safely back to the login gateway
header("Location: admin_login.php");
exit();
?>