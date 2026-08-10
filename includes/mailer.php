<?php
// includes/mailer.php
use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

// 1. Include Composer autoload
require_once __DIR__ . '/../vendor/autoload.php'; 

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
    $mail = new PHPMailer(true);

    try {
        // Server settings
        $mail->isSMTP();
        $mail->Host       = 'smtp.gmail.com';
        $mail->SMTPAuth   = true;
        
        // 3. Use the constants from config.php instead of hardcoding
        $mail->Username   = MAIL_USERNAME; 
        $mail->Password   = MAIL_PASSWORD; 
        
        $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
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
    } catch (Exception $e) {
        // In a production environment, you would log $mail->ErrorInfo
        return false;
    }
}
?>