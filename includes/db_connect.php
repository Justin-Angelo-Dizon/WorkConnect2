<?php
// includes/db_connect.php

// Pull in the master configuration
require_once __DIR__ . '/config.php';

// Connect using the constants defined in config.php
$conn = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME);

if ($conn->connect_error) {
    // In production, you might want to log this error instead of showing it to the user
    die("Database Connection Failed: " . $conn->connect_error);
}
?>