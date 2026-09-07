<?php
// employer_register.php
session_start();
require '../includes/db_connect.php'; 
require_once '../includes/mailer.php'; 

$error_message = '';
$success_message = '';
$show_otp_form = false;

// --- STEP 2: HANDLE OTP VERIFICATION ---
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['verify_otp'])) {
    $entered_otp = trim($_POST['otp_code']);
    
    if (isset($_SESSION['employer_otp']) && $entered_otp == $_SESSION['employer_otp']) {
        $reg_data = $_SESSION['employer_reg_data'];
        
        $role = 'employer';
        $is_verified = 0; 

        $conn->begin_transaction();

        try {
            $stmt1 = $conn->prepare("INSERT INTO users (email, password, role, is_verified) VALUES (?, ?, ?, ?)");
            $stmt1->bind_param("sssi", $reg_data['email'], $reg_data['password'], $role, $is_verified);
            $stmt1->execute();
            
            $user_id = $conn->insert_id; 

            $stmt2 = $conn->prepare("INSERT INTO employer_profiles (user_id, company_name, dti_sec_doc, mayors_permit_doc, bir_doc) VALUES (?, ?, ?, ?, ?)");
            $stmt2->bind_param("issss", $user_id, $reg_data['company_name'], $reg_data['dti_sec'], $reg_data['mayors_permit'], $reg_data['bir_doc']);
            $stmt2->execute();

            $conn->commit();
            
            $success_message = "<strong>Registration Submitted!</strong><br>We have received your business documents. Our Admin team will verify your account shortly. You will be able to log in once approved.";
            
            unset($_SESSION['employer_otp']);
            unset($_SESSION['employer_reg_data']);
            
            $stmt1->close();
            $stmt2->close();
        } catch (mysqli_sql_exception $exception) {
            $conn->rollback();
            $error_message = "Registration failed due to a database error.";
        }
    } else {
        $error_message = "Invalid OTP. Please try again.";
        $show_otp_form = true;
    }
}

// --- STEP 1: HANDLE INITIAL REGISTRATION FORM ---
elseif ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['register_company'])) {
    $company_name = trim($_POST['company_name']);
    $email = trim($_POST['email']);
    $password = $_POST['password'];
    $confirm_password = $_POST['confirm_password'];
    $terms_agreed = isset($_POST['terms']); 

    $email_check_stmt = $conn->prepare("SELECT id, account_status FROM users WHERE email = ?");
    $email_check_stmt->bind_param("s", $email);
    $email_check_stmt->execute();
    $result = $email_check_stmt->get_result();

    if ($result->num_rows > 0) {
        $existing_user = $result->fetch_assoc();
        if ($existing_user['account_status'] === 'banned') {
            $error_message = "Registration denied: This email address is associated with a permanently suspended company account.";
        } else {
            $error_message = "This email is already registered. Please log in.";
        }
    } 
    elseif (empty($company_name) || empty($email) || empty($password)) {
        $error_message = "All text fields are required.";
    } elseif ($password !== $confirm_password) {
        $error_message = "Passwords do not match!";
    } elseif (!$terms_agreed) {
        $error_message = "You must agree to the Terms of Service and Privacy Policy to register.";
    } elseif (!isset($_FILES['dti_sec']) || !isset($_FILES['mayors_permit']) || !isset($_FILES['bir_doc'])) {
        $error_message = "Please upload all three required business documents.";
    } else {
        $upload_dir = '../uploads/employer_documents/';
        if (!is_dir($upload_dir)) mkdir($upload_dir, 0755, true);

        $allowed_types = ['application/pdf', 'image/jpeg', 'image/png', 'image/jpg'];
        $uploaded_paths = [];
        $file_error = false;

        $documents = [
            'dti_sec' => $_FILES['dti_sec'],
            'mayors_permit' => $_FILES['mayors_permit'],
            'bir_doc' => $_FILES['bir_doc']
        ];

        foreach ($documents as $doc_key => $file) {
            if ($file['error'] === UPLOAD_ERR_OK) {
                if (!in_array($file['type'], $allowed_types)) {
                    $error_message = "Invalid file type. Only PDF, JPG, and PNG are allowed.";
                    $file_error = true;
                    break;
                }
                
                $file_extension = pathinfo($file['name'], PATHINFO_EXTENSION);
                $new_filename = $doc_key . '_' . time() . '_' . uniqid() . '.' . $file_extension;
                $target_path = $upload_dir . $new_filename;

                if (move_uploaded_file($file['tmp_name'], $target_path)) {
                    $uploaded_paths[$doc_key] = $target_path;
                } else {
                    $error_message = "Failed to save uploaded files. Please check folder permissions.";
                    $file_error = true;
                    break;
                }
            } else {
                $error_message = "Error uploading one or more files.";
                $file_error = true;
                break;
            }
        }

        if (!$file_error) {
            $otp = rand(100000, 999999);
            $_SESSION['employer_otp'] = $otp;
            $_SESSION['employer_reg_data'] = [
                'company_name' => $company_name,
                'email' => $email,
                'password' => password_hash($password, PASSWORD_DEFAULT),
                'dti_sec' => $uploaded_paths['dti_sec'],
                'mayors_permit' => $uploaded_paths['mayors_permit'],
                'bir_doc' => $uploaded_paths['bir_doc']
            ];

            $subject = "WorkConnect: Verify Your Employer Account";
            $htmlBody = "
                <div style='font-family: Arial, sans-serif; padding: 20px; border: 1px solid #e2e8f0; border-radius: 10px; max-width: 600px;'>
                    <h2 style='color: #0f172a;'>Account Verification</h2>
                    <p>Hi <strong>" . htmlspecialchars($company_name) . "</strong>,</p>
                    <p>Thank you for registering on WorkConnect. To complete your application, please enter the following One-Time Password (OTP):</p>
                    <div style='background-color: #f8fafc; padding: 15px; border-left: 4px solid #3b82f6; margin: 20px 0; font-size: 24px; font-weight: bold; letter-spacing: 5px; text-align: center;'>
                        {$otp}
                    </div>
                    <p>If you did not request this, please ignore this email.</p>
                </div>
            ";
            
            sendWorkConnectEmail($email, $subject, $htmlBody);
            $show_otp_form = true;
        }
    }
    $email_check_stmt->close();
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Employer Registration - WorkConnect</title>
    <link rel="stylesheet" href="../assets/css/style.css">
    <link rel="stylesheet" href="../assets/css/employer_style.css">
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
<body class="employer-auth-body">

<div class="auth-wrapper" style="width: 100%; max-width: 600px;">
    <div class="auth-brand">
        <span class="brand-mark">W</span>
        <span class="brand-text">WorkConnect</span>
        <span class="brand-tag">Employer</span>
    </div>
    <div class="auth-container" style="max-width: 600px;"> 
        <div class="auth-header">
            <h2>Create Employer Account</h2>
            <p>Join WorkConnect to find the best talent in Valenzuela City. <br><strong style="color: #B91C1C;">Account requires Admin Verification.</strong></p>
        </div>

        <?php if(!empty($error_message)): ?>
            <div class="alert alert-error"><?= $error_message ?></div>
        <?php endif; ?>
        
        <?php if(!empty($success_message)): ?>
            <div class="alert alert-success"><?= $success_message ?></div>
            <div class="auth-footer" style="margin-top: 20px;">
                <a href="employer_login.php" class="btn-primary" style="text-decoration: none; display: inline-block;">Return to Login</a>
            </div>

        <?php elseif($show_otp_form): ?>
            <form action="employer_register.php" method="POST">
                <h3 style="text-align: center; color: var(--text-main); margin-bottom: 10px;">Email Verification</h3>
                <p style="text-align: center; color: var(--text-muted); font-size: 0.95rem; margin-bottom: 25px;">
                    We have sent a 6-digit code to <strong><?= htmlspecialchars($_SESSION['employer_reg_data']['email']) ?></strong>.
                </p>
                
                <div class="form-group">
                    <input type="text" name="otp_code" class="form-control otp-input" required maxlength="6" placeholder="------" autocomplete="off" style="text-align: center; font-size: 1.5rem; letter-spacing: 5px;">
                </div>

                <button type="submit" name="verify_otp" class="btn-primary" style="margin-top: 15px;">Verify & Submit Documents</button>
            </form>

        <?php else: ?>
            <form action="employer_register.php" method="POST" enctype="multipart/form-data">
                
                <h3 class="section-title" style="margin-top: 0;">1. Company Details</h3>
                
                <div class="form-group">
                    <label for="company_name">Company Name *</label>
                    <input type="text" id="company_name" name="company_name" required value="<?= htmlspecialchars($_POST['company_name'] ?? '') ?>" placeholder="e.g. Tech Solutions Inc.">
                </div>

                <div class="form-group">
                    <label for="email">Company Email *</label>
                    <input type="email" id="email" name="email" required value="<?= htmlspecialchars($_POST['email'] ?? '') ?>" placeholder="hr@company.com">
                </div>

                <div class="form-group">
                    <label for="password">Password *</label>
                    <input type="password" id="password" name="password" required placeholder="Create a strong password">
                </div>

                <div class="form-group">
                    <label for="confirm_password">Confirm Password *</label>
                    <input type="password" id="confirm_password" name="confirm_password" required placeholder="Confirm your password">
                </div>

                <h3 class="section-title">2. Business Verification Documents</h3>
                <p style="font-size: 0.85rem; color: var(--text-muted); margin-bottom: 15px; margin-top: -8px;">To ensure platform safety, all employers must upload valid business documents. Supported formats: PDF, JPG, PNG.</p>

                <div class="file-upload-group">
                    <label for="dti_sec">1. DTI or SEC Registration Certificate *</label>
                    <div class="file-help-text">Proof of legal business registration.</div>
                    <input type="file" id="dti_sec" name="dti_sec" accept=".pdf, .jpg, .jpeg, .png" required>
                </div>

                <div class="file-upload-group">
                    <label for="mayors_permit">2. Current Mayor's / Business Permit *</label>
                    <div class="file-help-text">Valid permit for the current year.</div>
                    <input type="file" id="mayors_permit" name="mayors_permit" accept=".pdf, .jpg, .jpeg, .png" required>
                </div>

                <div class="file-upload-group">
                    <label for="bir_doc">3. BIR Certificate of Registration (Form 2303) *</label>
                    <div class="file-help-text">Proof of tax registration.</div>
                    <input type="file" id="bir_doc" name="bir_doc" accept=".pdf, .jpg, .jpeg, .png" required>
                </div>

                <!-- DATA PRIVACY CONSENT CHECKBOX -->
                <div class="form-group" style="display: flex; align-items: flex-start; gap: 10px; margin-top: 25px; margin-bottom: 20px; padding: 15px; background-color: #f8fafc; border: 1px solid #e2e8f0; border-radius: 6px;">
                    <input type="checkbox" id="terms" name="terms" required style="margin-top: 4px; cursor: pointer; width: 18px; height: 18px;" <?= isset($_POST['terms']) ? 'checked' : '' ?>>
                    <label for="terms" style="font-size: 0.85rem; color: #475569; font-weight: normal; cursor: pointer; line-height: 1.4;">
                        I agree to the <a href="#" onclick="openLegalModal('tosModal'); return false;" style="color: #2563eb; text-decoration: underline;">Terms of Service</a> and <a href="#" onclick="openLegalModal('privacyModal'); return false;" style="color: #2563eb; text-decoration: underline;">Privacy Policy</a>. I consent to platform moderation and data processing in accordance with the <strong>Data Privacy Act of 2012</strong>.
                    </label>
                </div>

                <button type="submit" name="register_company" class="btn-primary" style="margin-top: 10px;">Send Verification Code</button>
            </form>

            <div class="auth-footer">
                <p>Already have an account? <a href="employer_login.php">Log in here</a></p>
            </div>
        <?php endif; ?>
    </div>
</div>

<!-- TERMS OF SERVICE MODAL -->
<div id="tosModal" class="legal-modal-overlay">
    <div class="legal-modal-content">
        <span class="close-modal" onclick="closeLegalModal('tosModal')">&times;</span>
        <h2 style="color: #0f172a; border-bottom: 2px solid #e2e8f0; padding-bottom: 10px;">Terms of Service</h2>
        <div class="legal-body">
            <p>Welcome to WorkConnect, the localized job portal for Valenzuela City. By registering an Employer account, you agree to abide by these terms.</p>
            
            <h3>1. Legitimate Recruitment</h3>
            <p>You agree to post only legitimate job openings. All submitted business documents (DTI/SEC, Mayor's Permit, BIR) must be authentic. Falsifying documents is a legal offense.</p>
            
            <h3>2. Prohibited Conduct</h3>
            <p>Scamming, phishing, requesting illegal placement fees, and operating pyramid/networking schemes are strictly prohibited. Employers found violating these rules will be subject to our 3-strike warning system and permanent bans.</p>
            
            <h3>3. Account Auditing</h3>
            <p>The administrators of WorkConnect reserve the right to audit employer accounts, review reported messages, and suspend or permanently ban accounts that violate local labor laws.</p>
        </div>
    </div>
</div>

<!-- PRIVACY POLICY MODAL -->
<div id="privacyModal" class="legal-modal-overlay">
    <div class="legal-modal-content">
        <span class="close-modal" onclick="closeLegalModal('privacyModal')">&times;</span>
        <h2 style="color: #0f172a; border-bottom: 2px solid #e2e8f0; padding-bottom: 10px;">Privacy Policy</h2>
        <div class="legal-body">
            <p>WorkConnect is committed to protecting your company information in compliance with the <strong>Data Privacy Act of 2012 (R.A. 10173)</strong>.</p>
            
            <h3>1. Document Collection</h3>
            <p>We collect legal business documents exclusively for the purpose of validating the authenticity of your business. These documents are securely stored and are only accessible by system administrators.</p>
            
            <h3>2. Data Security</h3>
            <p>Your passwords and confidential data are encrypted. We implement strict security measures to prevent unauthorized access.</p>
            
            <h3>3. Message Moderation</h3>
            <p>To protect jobseekers from scams, direct messages are monitored by an automated keyword detection engine. If a message is flagged for suspicious activity (e.g., requesting illegal fees), platform administrators are legally authorized to reveal the message evidence to investigate the violation.</p>
        </div>
    </div>
</div>

<!-- Modal Scripts -->
<script>
    function openLegalModal(modalId) {
        document.getElementById(modalId).style.display = 'flex';
        document.body.style.overflow = 'hidden'; 
    }
    function closeLegalModal(modalId) {
        document.getElementById(modalId).style.display = 'none';
        document.body.style.overflow = 'auto';
    }
    window.onclick = function(event) {
        if (event.target.classList.contains('legal-modal-overlay')) {
            event.target.style.display = 'none';
            document.body.style.overflow = 'auto';
        }
    }
</script>

</body>
</html>