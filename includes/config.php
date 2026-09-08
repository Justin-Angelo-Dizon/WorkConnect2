<?php
// includes/config.php

// 1. Securely load the hidden .env file
//
// ROOT CAUSE of "GEMINI_API_KEY is missing from your .env file":
// This previously used parse_ini_file(), which is fragile for .env-style files.
// A single problematic line ANYWHERE in .env (an unquoted value containing a space,
// a '%', an '=' sign, etc. — e.g. a Gmail App Password pasted with spaces like
// "abcd efgh ijkl mnop", or an unescaped character in BASE_URL/LIVE_BASE_URL) makes
// parse_ini_file() return `false` for the WHOLE FILE, not just that line. When that
// happens the old code did `foreach (false as ...)`, which PHP silently no-ops on
// (after a warning), so NONE of the variables get loaded — including GEMINI_API_KEY —
// even though the .env file and the key itself are perfectly fine. That is almost
// certainly why the key "disappeared" between the previous test and this one, with no
// actual edit to the Gemini line itself.
//
// Fix: replace parse_ini_file() with a small, dependency-free .env line parser that
// tolerates unquoted spaces/special characters, strips optional quotes, and only
// skips truly blank/comment lines — instead of failing the entire file on one bad line.
$envFile = dirname(__DIR__) . '/.env';
$envLoaded = false;

if (file_exists($envFile)) {
    $rawLines = file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    if ($rawLines !== false) {
        foreach ($rawLines as $line) {
            $line = trim($line);
            // Strip a UTF-8 BOM if present on the very first line (common when a
            // .env is saved from Notepad on Windows).
            $line = preg_replace('/^\xEF\xBB\xBF/', '', $line);

            if ($line === '' || $line[0] === '#' || $line[0] === ';') {
                continue; // blank line or comment
            }
            if (strpos($line, '=') === false) {
                continue; // not a KEY=VALUE line
            }

            [$key, $value] = explode('=', $line, 2);
            $key = trim($key);
            $value = trim($value);

            // Strip a single pair of matching surrounding quotes, if present.
            if (strlen($value) >= 2) {
                $first = $value[0];
                $last = substr($value, -1);
                if (($first === '"' && $last === '"') || ($first === "'" && $last === "'")) {
                    $value = substr($value, 1, -1);
                }
            }

            if ($key === '') {
                continue;
            }

            putenv("$key=$value");
            $_ENV[$key] = $value;
        }
        $envLoaded = true;
    } else {
        error_log('config.php: .env exists but could not be read (file() returned false). Check file permissions.');
    }
} else {
    error_log("config.php: .env file not found at expected path: {$envFile}");
}

// Safe diagnostics only — never logs the actual key/secret values.
$gk = getenv('GEMINI_API_KEY');
error_log('config.php: .env loaded=' . ($envLoaded ? 'yes' : 'no') . ', GEMINI_API_KEY present=' . ($gk !== false && $gk !== '' ? 'yes' : 'no') . ', length=' . ($gk !== false ? strlen($gk) : 0));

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