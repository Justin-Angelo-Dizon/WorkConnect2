<?php
// includes/config.php

// 1. Securely load the hidden .env file
$envFile = dirname(__DIR__) . '/.env';
if (file_exists($envFile)) {
    $envVariables = parse_ini_file($envFile);
    foreach ($envVariables as $key => $value) {
        putenv("$key=$value");
        $_ENV[$key] = $value;
    }
}

/**
 * ENVIRONMENT SETTINGS
 */
define('APP_ENV', getenv('APP_ENV') ?: 'development'); 

if (APP_ENV === 'development') {
    // --- LOCALHOST SETTINGS ---
    define('BASE_URL', getenv('BASE_URL') ?: 'http://localhost/WorkConnect');
    define('DB_HOST', getenv('DB_HOST') ?: 'localhost');
    define('DB_USER', getenv('DB_USER') ?: 'root');
    define('DB_PASS', getenv('DB_PASS') ?: ''); 
    define('DB_NAME', getenv('DB_NAME') ?: 'workconnect_db'); 
} else {
    // --- LIVE SERVER SETTINGS ---
    define('BASE_URL', getenv('LIVE_BASE_URL'));
    define('DB_HOST', getenv('LIVE_DB_HOST')); 
    define('DB_USER', getenv('LIVE_DB_USER'));
    define('DB_PASS', getenv('LIVE_DB_PASS'));
    define('DB_NAME', getenv('LIVE_DB_NAME'));
}

/**
 * SECURE API AND MAIL SETTINGS
 */
define('MAIL_USERNAME', getenv('MAIL_USERNAME'));
define('MAIL_PASSWORD', getenv('MAIL_PASSWORD'));
define('MAIL_FROM_NAME', getenv('MAIL_FROM_NAME') ?: 'WorkConnect Valenzuela');
define('GEMINI_API_KEY', getenv('GEMINI_API_KEY'));
?>  