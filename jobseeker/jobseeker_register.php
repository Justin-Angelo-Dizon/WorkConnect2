<?php
// Start session and include database connection
session_start();
require_once '../includes/db_connect.php';

// Include your new Mailer Engine
require_once '../includes/mailer.php';

$error_message = "";
$success_message = "";

if ($_SERVER["REQUEST_METHOD"] == "POST") {
    // Sanitize and grab input data
    $first_name = trim($_POST['first_name']);
    $last_name = trim($_POST['last_name']);
    $email = trim($_POST['email']);
    $password = $_POST['password'];
    $confirm_password = $_POST['confirm_password'];

    // Basic Validation
    if (empty($first_name) || empty($last_name) || empty($email) || empty($password)) {
        $error_message = "All fields are required.";
    } elseif ($password !== $confirm_password) {
        $error_message = "Passwords do not match.";
    } else {
        
        // 1. STRICT DB CHECK: Does this email already exist, and what is its status?
        $check_stmt = $conn->prepare("SELECT id, account_status FROM users WHERE email = ?");
        $check_stmt->bind_param("s", $email);
        $check_stmt->execute();
        $result = $check_stmt->get_result();
        
        if ($result->num_rows > 0) {
            $existing_user = $result->fetch_assoc();
            
            // Check if the user is banned
            if ($existing_user['account_status'] === 'banned') {
                $error_message = "Registration denied: This email address is associated with a permanently banned account.";
            } else {
                $error_message = "This email is already registered. Please log in.";
            }
        } else {
            // 2. PREPARE THE DATA (But do NOT insert into database yet)
            $otp_code = sprintf("%06d", mt_rand(100000, 999999));
            $otp_expiry = time() + (15 * 60); // Unix timestamp for 15 mins from now
            $hashed_password = password_hash($password, PASSWORD_DEFAULT);
            $role = 'jobseeker';

            // 3. SEND THE EMAIL FIRST
            $subject = "Verify your WorkConnect Account";
            $htmlBody = "
                <div style='font-family: Arial, sans-serif; max-width: 600px; margin: 0 auto; padding: 20px; border: 1px solid #E0E0E0; border-radius: 10px;'>
                    <h2 style='color: #00BFA6; text-align: center;'>Welcome to WorkConnect!</h2>
                    <p style='color: #1F3348; font-size: 16px;'>Hi $first_name,</p>
                    <p style='color: #1F3348; font-size: 16px;'>Thank you for registering. To complete your account setup, please use the verification code below:</p>
                    <div style='background-color: #EDF0F2; padding: 15px; text-align: center; border-radius: 8px; margin: 25px 0;'>
                        <h1 style='color: #0D1B2A; letter-spacing: 5px; margin: 0;'>$otp_code</h1>
                    </div>
                    <p style='color: #5C6B7A; font-size: 14px; text-align: center;'>This code will expire in 15 minutes.</p>
                </div>
            ";

            if (sendWorkConnectEmail($email, $subject, $htmlBody)) {
                
                // 4. STORE IN TEMPORARY SESSION
                // We only save this if the email successfully leaves your server
                $_SESSION['temp_registration'] = [
                    'first_name' => $first_name,
                    'last_name' => $last_name,
                    'email' => $email,
                    'password' => $hashed_password,
                    'role' => $role,
                    'otp_code' => $otp_code,
                    'otp_expiry' => $otp_expiry
                ];
                
                // Redirect to the verification page
                header("Location: verify_otp.php");
                exit();

            } else {
                $error_message = "Failed to send the OTP email. Please check your internet connection and mailer settings. No account was created.";
            }
        }
        $check_stmt->close();
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Jobseeker Registration - WorkConnect</title>
    <link rel="stylesheet" href="../assets/css/jobseeker_style.css">
</head>
<body class="jobseeker-auth-body">

    <div class="auth-wrapper">
        <div class="auth-brand">
            <span class="brand-mark">W</span>
            <span class="brand-text">WorkConnect</span>
        </div>
        <div class="auth-card">
            <div class="auth-header">
                <h2>Join WorkConnect</h2>
                <p>Create your Jobseeker account to find opportunities.</p>
            </div>

            <?php if (!empty($error_message)): ?>
                <div class="alert alert-error"><?php echo $error_message; ?></div>
            <?php endif; ?>

            <form action="jobseeker_register.php" method="POST">
                <div class="form-row">
                    <div class="form-group half-width">
                        <label for="first_name">First Name</label>
                        <input type="text" id="first_name" name="first_name" required placeholder="Juan">
                    </div>
                    <div class="form-group half-width">
                        <label for="last_name">Last Name</label>
                        <input type="text" id="last_name" name="last_name" required placeholder="Dela Cruz">
                    </div>
                </div>

                <div class="form-group">
                    <label for="email">Email Address</label>
                    <input type="email" id="email" name="email" required placeholder="juan@example.com">
                </div>

                <div class="form-group">
                    <label for="password">Password</label>
                    <input type="password" id="password" name="password" required placeholder="Create a strong password">
                </div>

                <div class="form-group">
                    <label for="confirm_password">Confirm Password</label>
                    <input type="password" id="confirm_password" name="confirm_password" required placeholder="Repeat password">
                </div>

                <button type="submit" class="btn-jobseeker">Send Verification Code</button>
            </form>

            <div class="auth-footer">
                <p>Already have an account? <a href="jobseeker_login.php">Log in here</a></p>
                <p class="employer-link">Are you an employer? <a href="../employer/employer_register.php">Register your company</a></p>
            </div>
        </div>
    </div>

</body>
</html>