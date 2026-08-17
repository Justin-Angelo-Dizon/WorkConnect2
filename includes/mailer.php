<?php
// includes/mailer.php

// 1. Include Composer autoload IF IT EXISTS.
// Root cause of the create_job.php fatal error: composer dependencies were never
// installed, so vendor/autoload.php does not exist on disk. Composer dependencies
// are intentionally excluded from version control (see .gitignore), so this is
// expected on a freshly cloned/copied project and must be installed locally with:
//   composer install
// (run from the WorkConnect project root, where composer.json/composer.lock live).
//
// We no longer require_once this unconditionally, because a missing vendor folder
// must not fatal-crash every page that includes mailer.php (e.g. create_job.php).
// Email sending is disabled gracefully until composer install is run; nothing else
// about job creation is affected.
define('WORKCONNECT_MAILER_AVAILABLE', file_exists(__DIR__ . '/../vendor/autoload.php'));

if (WORKCONNECT_MAILER_AVAILABLE) {
    require_once __DIR__ . '/../vendor/autoload.php';
}

// 2. Include your new secure config file
require_once __DIR__ . '/config.php';

/**
 * Sends an email using Gmail SMTP
 * @param string $toRecipient Email address of the receiver
 * @param string $subject Subject line of the email
 * @param string $htmlBody The HTML content of the email
 * @return bool True if sent, False if failed
 */
function sendWorkConnectEmail($toRecipient, $subject, $htmlBody) {
    if (!WORKCONNECT_MAILER_AVAILABLE) {
        error_log('sendWorkConnectEmail: vendor/autoload.php is missing. Run "composer install" in the project root to enable email sending.');
        return false;
    }

    $mail = new \PHPMailer\PHPMailer\PHPMailer(true);

    try {
        // Server settings
        $mail->isSMTP();
        $mail->Host       = 'smtp.gmail.com';
        $mail->SMTPAuth   = true;
        
        // 3. Use the constants from config.php instead of hardcoding
        $mail->Username   = MAIL_USERNAME; 
        $mail->Password   = MAIL_PASSWORD; 
        
        $mail->SMTPSecure = \PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_STARTTLS;
        $mail->Port       = 587;

        // Sender Info
        $mail->setFrom(MAIL_USERNAME, MAIL_FROM_NAME);
        
        // Recipient
        $mail->addAddress($toRecipient);

        // Content
        $mail->isHTML(true);
        $mail->Subject = $subject;
        $mail->Body    = $htmlBody;
        
        // Plain text fallback
        $mail->AltBody = strip_tags($htmlBody);

        $mail->send();
        return true;
    } catch (\PHPMailer\PHPMailer\Exception $e) {
        error_log('sendWorkConnectEmail: PHPMailer error: ' . $e->getMessage());
        return false;
    }
}
?>