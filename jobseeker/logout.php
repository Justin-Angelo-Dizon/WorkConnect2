<?php
// 1. Initialize the session
session_start();

// 2. Unset all of the session variables
$_SESSION = array();

// 3. Destroy the session entirely on the server
session_destroy();

// 4. Redirect the user back to the main role selection page (index.php)
// Since this file is inside the /jobseeker or /employer folder, we use '../' to go up one level
header("Location: ../index.php");
exit();
?>  