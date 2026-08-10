
<?php
session_start();
require_once '../includes/db_connect.php';

// Security Kick-Out: If they don't have a pending registration, send them away
if (!isset($_SESSION['temp_registration'])) {
    header("Location: jobseeker_register.php");
    exit();
}

$error_message = "";
$success_message = "";
$user_email = $_SESSION['temp_registration']['email'];

if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $entered_otp = trim($_POST['otp_code']);
    $temp_data = $_SESSION['temp_registration'];

    // 1. VALIDATION CHECKS
    if (empty($entered_otp)) {
        $error_message = "Please enter the 6-digit verification code.";
    } elseif (time() > $temp_data['otp_expiry']) {
        // The 15 minutes are up!
        $error_message = "This verification code has expired. Please return to the registration page and try again.";
        unset($_SESSION['temp_registration']); // Destroy the expired data
    } elseif ($entered_otp !== $temp_data['otp_code']) {
        // Wrong code typed
        $error_message = "Invalid verification code. Please check your email and try again.";
    } else {
        
        // 2. OTP IS VALID! Time to officially create the account.
        $first_name = $temp_data['first_name'];
        $last_name = $temp_data['last_name'];
        $email = $temp_data['email'];
        $hashed_password = $temp_data['password']; // Already hashed from the previous page
        $role = $temp_data['role'];

        // We check if this is a brand new user, or an old "unverified" ghost user that we just need to update
        $check_stmt = $conn->prepare("SELECT id FROM users WHERE email = ?");
        $check_stmt->bind_param("s", $email);
        $check_stmt->execute();
        $check_stmt->store_result();

        if ($check_stmt->num_rows > 0) {
            // Update the ghost user and mark them as verified
            $stmt = $conn->prepare("UPDATE users SET first_name=?, last_name=?, password=?, is_verified=1 WHERE email=?");
            $stmt->bind_param("ssss", $first_name, $last_name, $hashed_password, $email);
        } else {
            // Insert a completely new verified user
            $stmt = $conn->prepare("INSERT INTO users (first_name, last_name, email, password, role, is_verified) VALUES (?, ?, ?, ?, ?, 1)");
            $stmt->bind_param("sssss", $first_name, $last_name, $email, $hashed_password, $role);
        }

        if ($stmt->execute()) {
            // Success! Destroy the temporary session so they can't submit it again
            unset($_SESSION['temp_registration']);
            
            // Set a special session variable to show a success message on the login page
            $_SESSION['registration_success'] = "Account verified successfully! You can now log in.";
            
            header("Location: jobseeker_login.php");
            exit();
        } else {
            $error_message = "A database error occurred while creating your account. Please try again.";
        }
        
        $stmt->close();
        $check_stmt->close();
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Verify Account - WorkConnect</title>
    <link rel="stylesheet" href="../assets/css/jobseeker_style.css">
    <style>
        .otp-input {
            text-align: center;
            font-size: 1.5rem;
            letter-spacing: 8px;
            font-weight: bold;
        }
        .instruction-text {
            color: #475569;
            text-align: center;
            margin-bottom: 20px;
            line-height: 1.5;
        }
        .email-highlight {
            font-weight: bold;
            color: #0d9488;
        }
    </style>
</head>
<body class="jobseeker-auth-body">

    <div class="auth-wrapper">
        <div class="auth-card">
            <div class="auth-header">
                <h2>Email Verification</h2>
                <p>We've sent a 6-digit code to your inbox.</p>
            </div>

            <p class="instruction-text">
                Please enter the verification code sent to <br>
                <span class="email-highlight"><?= htmlspecialchars($user_email) ?></span>
            </p>

            <?php if (!empty($error_message)): ?>
                <div class="alert alert-error"><?php echo $error_message; ?></div>
            <?php endif; ?>

            <form action="verify_otp.php" method="POST">
                <div class="form-group">
                    <input type="text" name="otp_code" class="form-control otp-input" placeholder="000000" maxlength="6" required autocomplete="off" autofocus>
                </div>

                <button type="submit" class="btn-jobseeker">Verify & Create Account</button>
            </form>

            <div class="auth-footer" style="margin-top: 25px;">
                <p>Didn't receive the email? Check your spam folder or <br> <a href="jobseeker_register.php">register again</a> to resend.</p>
            </div>
        </div>
    </div>

</body>
</html>