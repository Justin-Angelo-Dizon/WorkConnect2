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
    $terms_agreed = isset($_POST['terms']); // Check if the terms checkbox was checked

    // Basic Validation
    if (empty($first_name) || empty($last_name) || empty($email) || empty($password)) {
        $error_message = "All fields are required.";
    } elseif ($password !== $confirm_password) {
        $error_message = "Passwords do not match.";
    } elseif (!$terms_agreed) {
        $error_message = "You must agree to the Terms of Service and Privacy Policy to register.";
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
    <style>
        /* Modal Styles */
        .legal-modal-overlay { display: none; position: fixed; z-index: 10000; left: 0; top: 0; width: 100%; height: 100%; background-color: rgba(15, 23, 42, 0.6); align-items: center; justify-content: center; backdrop-filter: blur(2px); }
        .legal-modal-content { background-color: #fff; padding: 30px; border-radius: 12px; width: 90%; max-width: 600px; max-height: 80vh; overflow-y: auto; position: relative; box-shadow: 0 20px 25px -5px rgba(0, 0, 0, 0.1); }
        .close-modal { position: absolute; top: 15px; right: 20px; font-size: 28px; font-weight: bold; color: #94a3b8; cursor: pointer; line-height: 1; }
        .close-modal:hover { color: #0f172a; }
        .legal-body { margin-top: 20px; font-size: 0.95rem; line-height: 1.6; color: #475569; }
        .legal-body h3 { color: #0f172a; margin-top: 20px; margin-bottom: 10px; font-size: 1.1rem; }
        .legal-body p { margin-bottom: 15px; }
    </style>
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
                        <input type="text" id="first_name" name="first_name" required placeholder="Juan" value="<?php echo htmlspecialchars($_POST['first_name'] ?? ''); ?>">
                    </div>
                    <div class="form-group half-width">
                        <label for="last_name">Last Name</label>
                        <input type="text" id="last_name" name="last_name" required placeholder="Dela Cruz" value="<?php echo htmlspecialchars($_POST['last_name'] ?? ''); ?>">
                    </div>
                </div>

                <div class="form-group">
                    <label for="email">Email Address</label>
                    <input type="email" id="email" name="email" required placeholder="juan@example.com" value="<?php echo htmlspecialchars($_POST['email'] ?? ''); ?>">
                </div>

                <div class="form-group">
                    <label for="password">Password</label>
                    <input type="password" id="password" name="password" required placeholder="Create a strong password">
                </div>

                <div class="form-group">
                    <label for="confirm_password">Confirm Password</label>
                    <input type="password" id="confirm_password" name="confirm_password" required placeholder="Repeat password">
                </div>

                <!-- DATA PRIVACY CONSENT CHECKBOX -->
                <div class="form-group" style="display: flex; align-items: flex-start; gap: 10px; margin-bottom: 20px; padding: 10px; background-color: #f8fafc; border: 1px solid #e2e8f0; border-radius: 6px;">
                    <input type="checkbox" id="terms" name="terms" required style="margin-top: 4px; cursor: pointer; width: 18px; height: 18px;" <?= isset($_POST['terms']) ? 'checked' : '' ?>>
                    <label for="terms" style="font-size: 0.85rem; color: #475569; font-weight: normal; cursor: pointer; line-height: 1.4;">
                        I agree to the <a href="#" onclick="openLegalModal('tosModal'); return false;" style="color: #0d9488; text-decoration: underline;">Terms of Service</a> and <a href="#" onclick="openLegalModal('privacyModal'); return false;" style="color: #0d9488; text-decoration: underline;">Privacy Policy</a>. I consent to platform moderation and data processing in accordance with the <strong>Data Privacy Act of 2012</strong>.
                    </label>
                </div>

                <button type="submit" class="btn-jobseeker">Send Verification Code</button>
            </form>

            <div class="auth-footer">
                <p>Already have an account? <a href="jobseeker_login.php">Log in here</a></p>
                <p class="employer-link">Are you an employer? <a href="../employer/employer_register.php">Register your company</a></p>
            </div>
        </div>
    </div>

    <!-- TERMS OF SERVICE MODAL -->
    <div id="tosModal" class="legal-modal-overlay">
        <div class="legal-modal-content">
            <span class="close-modal" onclick="closeLegalModal('tosModal')">&times;</span>
            <h2 style="color: #0f172a; border-bottom: 2px solid #e2e8f0; padding-bottom: 10px;">Terms of Service</h2>
            <div class="legal-body">
                <p>Welcome to WorkConnect, the localized job portal for Valenzuela City. By registering a Jobseeker account, you agree to abide by these terms.</p>
                
                <h3>1. Proper Usage</h3>
                <p>You agree to use this platform strictly for legitimate employment searching. You will not submit false information, fake documents, or misleading credentials in your profile or job applications.</p>
                
                <h3>2. Prohibited Conduct</h3>
                <p>Harassment, scamming, and exploiting the platform are strictly prohibited. Violators will be subject to a 3-strike warning system, leading to a permanent ban from the WorkConnect platform.</p>
                
                <h3>3. Account Termination</h3>
                <p>The administrators of WorkConnect reserve the right to suspend or permanently ban any account that violates local laws or platform policies.</p>
            </div>
        </div>
    </div>

    <!-- PRIVACY POLICY MODAL -->
    <div id="privacyModal" class="legal-modal-overlay">
        <div class="legal-modal-content">
            <span class="close-modal" onclick="closeLegalModal('privacyModal')">&times;</span>
            <h2 style="color: #0f172a; border-bottom: 2px solid #e2e8f0; padding-bottom: 10px;">Privacy Policy</h2>
            <div class="legal-body">
                <p>WorkConnect is committed to protecting your personal information in compliance with the <strong>Data Privacy Act of 2012 (R.A. 10173)</strong>.</p>
                
                <h3>1. Data Collection</h3>
                <p>We collect essential data (name, email, resume, and skills) to facilitate the job matching process and generate your personalized Career Compass trajectory.</p>
                
                <h3>2. Data Protection</h3>
                <p>Your passwords are encrypted using industry-standard bcrypt hashing. Your resumes and profile details are securely stored and only shared with legitimate employers you apply to.</p>
                
                <h3>3. Message Moderation & Auditing</h3>
                <p>Direct messages between users are considered private. However, to ensure your safety and protect the community from scams, our system utilizes an automated keyword detection engine. If a message is flagged for suspicious activity, platform administrators are legally authorized to review the flagged message evidence to take disciplinary action.</p>
            </div>
        </div>
    </div>

    <!-- Modal Scripts -->
    <script>
        function openLegalModal(modalId) {
            document.getElementById(modalId).style.display = 'flex';
            document.body.style.overflow = 'hidden'; // Prevent background scrolling
        }
        function closeLegalModal(modalId) {
            document.getElementById(modalId).style.display = 'none';
            document.body.style.overflow = 'auto'; // Restore background scrolling
        }
        // Close modal if user clicks outside the box
        window.onclick = function(event) {
            if (event.target.classList.contains('legal-modal-overlay')) {
                event.target.style.display = 'none';
                document.body.style.overflow = 'auto';
            }
        }
    </script>

</body>
</html>