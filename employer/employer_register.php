<?php
// employer_register.php
session_start();
require '../includes/db_connect.php'; 
require_once '../includes/mailer.php'; // Required for sending the OTP email

$error_message = '';
$success_message = '';
$show_otp_form = false;

// --- STEP 2: HANDLE OTP VERIFICATION ---
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['verify_otp'])) {
    $entered_otp = trim($_POST['otp_code']);
    
    if (isset($_SESSION['employer_otp']) && $entered_otp == $_SESSION['employer_otp']) {
        // OTP is correct! Grab the saved data and insert into DB
        $reg_data = $_SESSION['employer_reg_data'];
        
        $role = 'employer';
        $is_verified = 0; // CRITICAL: Set to 0 so they cannot log in yet!

        $conn->begin_transaction();

        try {
            // Insert into the users table
            $stmt1 = $conn->prepare("INSERT INTO users (email, password, role, is_verified) VALUES (?, ?, ?, ?)");
            $stmt1->bind_param("sssi", $reg_data['email'], $reg_data['password'], $role, $is_verified);
            $stmt1->execute();
            
            $user_id = $conn->insert_id; 

            // Insert into the employer_profiles table with document paths
            $stmt2 = $conn->prepare("INSERT INTO employer_profiles (user_id, company_name, dti_sec_doc, mayors_permit_doc, bir_doc) VALUES (?, ?, ?, ?, ?)");
            $stmt2->bind_param("issss", $user_id, $reg_data['company_name'], $reg_data['dti_sec'], $reg_data['mayors_permit'], $reg_data['bir_doc']);
            $stmt2->execute();

            $conn->commit();
            
            $success_message = "<strong>Registration Submitted!</strong><br>We have received your business documents. Our Admin team will verify your account shortly. You will be able to log in once approved.";
            
            // Clean up session data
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
        $show_otp_form = true; // Keep showing the OTP form
    }
}

// --- STEP 1: HANDLE INITIAL REGISTRATION FORM ---
elseif ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['register_company'])) {
    $company_name = trim($_POST['company_name']);
    $email = trim($_POST['email']);
    $password = $_POST['password'];
    $confirm_password = $_POST['confirm_password'];

    // 1. Check for Duplicate Email FIRST (Before processing file uploads)
    $email_check_stmt = $conn->prepare("SELECT id FROM users WHERE email = ?");
    $email_check_stmt->bind_param("s", $email);
    $email_check_stmt->execute();
    $email_exists = $email_check_stmt->get_result()->num_rows > 0;
    $email_check_stmt->close();

    if ($email_exists) {
        $error_message = "please use another email to create acc";
    } 
    // 2. Basic Validation
    elseif (empty($company_name) || empty($email) || empty($password)) {
        $error_message = "All text fields are required.";
    } elseif ($password !== $confirm_password) {
        $error_message = "Passwords do not match!";
    } elseif (!isset($_FILES['dti_sec']) || !isset($_FILES['mayors_permit']) || !isset($_FILES['bir_doc'])) {
        $error_message = "Please upload all three required business documents.";
    } else {
        // 3. File Upload Handling
        $upload_dir = '../uploads/employer_documents/';
        
        // Create directory if it doesn't exist
        if (!is_dir($upload_dir)) {
            mkdir($upload_dir, 0755, true);
        }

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
                
                // Generate a unique filename to prevent overwriting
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

        // 4. Generate OTP & Send Email (Only if files uploaded successfully)
        if (!$file_error) {
            $otp = rand(100000, 999999);
            
            // Save data temporarily in session
            $_SESSION['employer_otp'] = $otp;
            $_SESSION['employer_reg_data'] = [
                'company_name' => $company_name,
                'email' => $email,
                'password' => password_hash($password, PASSWORD_DEFAULT),
                'dti_sec' => $uploaded_paths['dti_sec'],
                'mayors_permit' => $uploaded_paths['mayors_permit'],
                'bir_doc' => $uploaded_paths['bir_doc']
            ];

            // Send OTP Email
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
            
            // Switch UI to show OTP Form
            $show_otp_form = true;
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Employer Registration - WorkConnect</title>
    <link rel="stylesheet" href="../assets/css/style.css">
    <style>
        .file-upload-group {
            background-color: #f8fafc;
            padding: 15px;
            border: 1px dashed #cbd5e1;
            border-radius: 5px;
            margin-bottom: 15px;
        }
        .file-upload-group label {
            font-weight: bold;
            color: #334155;
            display: block;
            margin-bottom: 5px;
        }
        .file-help-text {
            font-size: 0.8rem;
            color: #64748b;
            margin-bottom: 8px;
        }
        .otp-input {
            font-size: 2rem;
            letter-spacing: 10px;
            text-align: center;
            font-weight: bold;
            padding: 15px;
            color: #0f172a;
        }
    </style>
</head>
<body>

<div class="auth-container" style="max-width: 600px;"> 
    <div class="auth-header">
        <h2>Create Employer Account</h2>
        <p>Join WorkConnect to find the best talent in Valenzuela City. <br><strong style="color: #ef4444;">Account requires Admin Verification.</strong></p>
    </div>

    <?php if(!empty($error_message)): ?>
        <div style="color: #e74c3c; background: #fadbd8; padding: 10px; border-radius: 5px; margin-bottom: 15px; text-align: center; font-size: 0.9rem;">
            <?= $error_message ?>
        </div>
    <?php endif; ?>
    
    <?php if(!empty($success_message)): ?>
        <div style="color: #27ae60; background: #dcfce3; border: 1px solid #22c55e; padding: 15px; border-radius: 5px; margin-bottom: 15px; text-align: center; font-size: 0.95rem;">
            <?= $success_message ?>
        </div>
        <div class="auth-footer" style="margin-top: 20px;">
            <a href="employer_login.php" class="btn-primary" style="text-decoration: none; display: inline-block;">Return to Login</a>
        </div>

    <?php elseif($show_otp_form): ?>
        <form action="employer_register.php" method="POST">
            <h3 style="text-align: center; color: #0f172a; margin-bottom: 10px;">Email Verification</h3>
            <p style="text-align: center; color: #64748b; font-size: 0.95rem; margin-bottom: 25px;">
                We have sent a 6-digit code to <strong><?= htmlspecialchars($_SESSION['employer_reg_data']['email']) ?></strong>.
            </p>
            
            <div class="form-group">
                <input type="text" name="otp_code" class="form-control otp-input" required maxlength="6" placeholder="------" autocomplete="off">
            </div>

            <button type="submit" name="verify_otp" class="btn-primary" style="margin-top: 15px;">Verify & Submit Documents</button>
        </form>

    <?php else: ?>
        <form action="employer_register.php" method="POST" enctype="multipart/form-data">
            
            <h3 style="font-size: 1.1rem; color: #0f172a; margin-bottom: 15px; border-bottom: 2px solid #e2e8f0; padding-bottom: 5px;">1. Company Details</h3>
            
            <div class="form-group">
                <label for="company_name">Company Name</label>
                <input type="text" id="company_name" name="company_name" required value="<?= htmlspecialchars($_POST['company_name'] ?? '') ?>" placeholder="e.g. Tech Solutions Inc.">
            </div>

            <div class="form-group">
                <label for="email">Company Email</label>
                <input type="email" id="email" name="email" required value="<?= htmlspecialchars($_POST['email'] ?? '') ?>" placeholder="hr@company.com">
            </div>

            <div class="form-group">
                <label for="password">Password</label>
                <input type="password" id="password" name="password" required placeholder="Create a strong password">
            </div>

            <div class="form-group">
                <label for="confirm_password">Confirm Password</label>
                <input type="password" id="confirm_password" name="confirm_password" required placeholder="Confirm your password">
            </div>

            <h3 style="font-size: 1.1rem; color: #0f172a; margin-bottom: 15px; margin-top: 30px; border-bottom: 2px solid #e2e8f0; padding-bottom: 5px;">2. Business Verification Documents</h3>
            <p style="font-size: 0.85rem; color: #64748b; margin-bottom: 15px;">To ensure platform safety, all employers must upload valid business documents. Supported formats: PDF, JPG, PNG.</p>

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

            <button type="submit" name="register_company" class="btn-primary" style="margin-top: 20px;">Send Verification Code</button>
        </form>

        <div class="auth-footer">
            <p>Already have an account? <a href="employer_login.php">Log in here</a></p>
        </div>
    <?php endif; ?>
</div>

</body>
</html>