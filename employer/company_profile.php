<?php
// company_profile.php
session_start();
require_once '../includes/db_connect.php';

// Security Check
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'employer') {
    header("Location: employer_login.php");
    exit();
}

$user_id = $_SESSION['user_id'];
$success_message = '';
$error_message = '';

// FETCH EXISTING DATA
$stmt = $conn->prepare("SELECT company_name, company_description, website, logo_path, dti_sec_doc, mayors_permit_doc, bir_doc FROM employer_profiles WHERE user_id = ?");
$stmt->bind_param("i", $user_id);
$stmt->execute();
$result = $stmt->get_result();
$profile = $result->fetch_assoc();
$stmt->close();

// HANDLE FORM SUBMISSION
if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $company_name = trim($_POST['company_name']);
    $description = trim($_POST['company_description']);
    $website = trim($_POST['website']);
    
    // Keep old paths by default
    $logo_path = $profile['logo_path'] ?? null; 
    $dti_path = $profile['dti_sec_doc'] ?? null;
    $mayors_path = $profile['mayors_permit_doc'] ?? null;
    $bir_path = $profile['bir_doc'] ?? null;

    $allowed_image_types = ['image/jpeg', 'image/png', 'image/gif', 'image/jpg'];
    $allowed_doc_types = ['image/jpeg', 'image/png', 'image/jpg', 'application/pdf'];
    
    $upload_errors = false;

    // Helper function for uploads
    function handleUpload($file_array, $allowed_types, $prefix, $user_id, &$error_msg) {
        if (isset($file_array) && $file_array['error'] === UPLOAD_ERR_OK) {
            if (in_array($file_array['type'], $allowed_types)) {
                $target_dir = ($prefix === 'logo') ? "../uploads/logos/" : "../uploads/employer_documents/";
                if (!is_dir($target_dir)) mkdir($target_dir, 0777, true); 

                $ext = pathinfo($file_array['name'], PATHINFO_EXTENSION);
                $new_filename = $prefix . '_emp_' . $user_id . '_' . time() . '.' . $ext;
                $dest = $target_dir . $new_filename;

                if (move_uploaded_file($file_array['tmp_name'], $dest)) {
                    return $dest; // Success
                } else {
                    $error_msg = "Failed to move uploaded file. Check folder permissions.";
                }
            } else {
                $error_msg = "Invalid file type for " . $prefix . ".";
            }
        }
        return null;
    }

    // Process Uploads
    $new_logo = handleUpload($_FILES['logo'], $allowed_image_types, 'logo', $user_id, $error_message);
    if ($new_logo) $logo_path = $new_logo;

    $new_dti = handleUpload($_FILES['dti_sec'], $allowed_doc_types, 'dti_sec', $user_id, $error_message);
    if ($new_dti) $dti_path = $new_dti;

    $new_mayors = handleUpload($_FILES['mayors_permit'], $allowed_doc_types, 'mayors_permit', $user_id, $error_message);
    if ($new_mayors) $mayors_path = $new_mayors;

    $new_bir = handleUpload($_FILES['bir_doc'], $allowed_doc_types, 'bir_doc', $user_id, $error_message);
    if ($new_bir) $bir_path = $new_bir;

    // UPDATE DATABASE
    if (empty($error_message)) {
        $check_stmt = $conn->prepare("SELECT user_id FROM employer_profiles WHERE user_id = ?");
        $check_stmt->bind_param("i", $user_id);
        $check_stmt->execute();
        $profile_exists = $check_stmt->get_result()->num_rows > 0;
        $check_stmt->close();

        if ($profile_exists) {
            $sql = "UPDATE employer_profiles SET company_name = ?, company_description = ?, website = ?, logo_path = ?, dti_sec_doc = ?, mayors_permit_doc = ?, bir_doc = ? WHERE user_id = ?";
            $save_stmt = $conn->prepare($sql);
            $save_stmt->bind_param("sssssssi", $company_name, $description, $website, $logo_path, $dti_path, $mayors_path, $bir_path, $user_id);
        } else {
            // Failsafe in case profile row is missing
            $sql = "INSERT INTO employer_profiles (user_id, company_name, company_description, website, logo_path, dti_sec_doc, mayors_permit_doc, bir_doc) VALUES (?, ?, ?, ?, ?, ?, ?, ?)";
            $save_stmt = $conn->prepare($sql);
            $save_stmt->bind_param("isssssss", $user_id, $company_name, $description, $website, $logo_path, $dti_path, $mayors_path, $bir_path);
        }
        
        if ($save_stmt->execute()) {
            $success_message = "Company profile and documents updated successfully!";
            $profile['company_name'] = $company_name;
            $profile['company_description'] = $description;
            $profile['website'] = $website;
            $profile['logo_path'] = $logo_path;
            $profile['dti_sec_doc'] = $dti_path;
            $profile['mayors_permit_doc'] = $mayors_path;
            $profile['bir_doc'] = $bir_path;
        } else {
            $error_message = "Error updating database.";
        }
        $save_stmt->close();
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Company Profile - WorkConnect</title>
    <link rel="stylesheet" href="../assets/css/style.css">
    <link rel="stylesheet" href="../assets/css/employer_style.css">
</head>
<body class="employer-body-bg">

    <?php include 'employer_navbar.php'; ?>

    <div class="dashboard-wrapper">
        <div class="profile-container" style="max-width: 800px; margin: 40px auto; background: white; padding: 30px; border-radius: 8px; box-shadow: 0 4px 6px rgba(0,0,0,0.05);">
            
            <div class="auth-header" style="text-align: center; margin-bottom: 30px; border-bottom: 2px solid #f1f5f9; padding-bottom: 20px;">
                <?php if (!empty($profile['logo_path'])): ?>
                    <img src="<?= htmlspecialchars($profile['logo_path']) ?>" alt="Company Logo" style="max-width: 150px; border-radius: 8px; margin-bottom: 15px;">
                <?php endif; ?>

                <h2>Company Profile</h2>
                <p>Update your details and maintain your legal business documents to avoid suspension.</p>
            </div>

            <?php if(!empty($error_message)): ?>
                <div class="alert alert-error" style="margin-bottom: 20px;">
                    <?= $error_message ?>
                </div>
            <?php endif; ?>
            
            <?php if(!empty($success_message)): ?>
                <div class="alert alert-success" style="margin-bottom: 20px;">
                    <?= $success_message ?>
                </div>
            <?php endif; ?>

            <form action="company_profile.php" method="POST" enctype="multipart/form-data">
                
                <h3 style="margin-bottom: 15px; color: #0f172a; border-bottom: 1px solid #e2e8f0; padding-bottom: 5px;">Public Details</h3>

                <div class="form-group" style="margin-bottom: 20px;">
                    <label for="company_name" style="display: block; font-weight: bold; margin-bottom: 8px; color: #334155;">Company Name *</label>
                    <input type="text" id="company_name" name="company_name" required value="<?= htmlspecialchars($profile['company_name'] ?? '') ?>" style="width: 100%; padding: 10px; border: 1px solid #cbd5e1; border-radius: 6px; box-sizing: border-box;">
                </div>

                <div class="form-group" style="margin-bottom: 20px;">
                    <label for="website" style="display: block; font-weight: bold; margin-bottom: 8px; color: #334155;">Company Website</label>
                    <input type="url" id="website" name="website" placeholder="https://www.yourcompany.com" value="<?= htmlspecialchars($profile['website'] ?? '') ?>" style="width: 100%; padding: 10px; border: 1px solid #cbd5e1; border-radius: 6px; box-sizing: border-box;">
                </div>

                <div class="form-group" style="margin-bottom: 20px;">
                    <label for="company_description" style="display: block; font-weight: bold; margin-bottom: 8px; color: #334155;">Company Description</label>
                    <textarea id="company_description" name="company_description" rows="5" placeholder="Tell jobseekers about your mission, culture, and what you do..." style="width: 100%; padding: 10px; border: 1px solid #cbd5e1; border-radius: 6px; box-sizing: border-box; resize: vertical;"><?= htmlspecialchars($profile['company_description'] ?? '') ?></textarea>
                </div>

                <div class="form-group" style="margin-bottom: 30px; background: #f8fafc; padding: 15px; border: 1px dashed #cbd5e1; border-radius: 6px;">
                    <label for="logo" style="display: block; font-weight: bold; margin-bottom: 8px; color: #334155;">Company Logo (JPG, PNG, GIF)</label>
                    <input type="file" id="logo" name="logo" accept="image/png, image/jpeg, image/gif" style="width: 100%;">
                </div>

                <h3 style="margin-bottom: 15px; margin-top: 30px; color: #0f172a; border-bottom: 1px solid #e2e8f0; padding-bottom: 5px;">Business Verification Documents</h3>
                <p style="font-size: 0.85rem; color: #64748b; margin-bottom: 20px;">If you received a warning from the Admin, please upload your updated documents below. (PDF, JPG, PNG)</p>

                <!-- DTI/SEC -->
                <div class="form-group" style="margin-bottom: 20px; background: #f8fafc; padding: 15px; border: 1px solid #e2e8f0; border-radius: 6px;">
                    <label for="dti_sec" style="display: block; font-weight: bold; margin-bottom: 5px; color: #334155;">1. DTI or SEC Registration Certificate</label>
                    <input type="file" id="dti_sec" name="dti_sec" accept=".pdf, .jpg, .jpeg, .png" style="width: 100%; margin-bottom: 10px;">
                    <?php if (!empty($profile['dti_sec_doc'])): ?>
                        <div style="font-size: 0.85rem; color: #166534; font-weight: bold;">Current File: <a href="<?= htmlspecialchars($profile['dti_sec_doc']) ?>" target="_blank" style="color: #2563eb;">View File</a> ✅</div>
                    <?php endif; ?>
                </div>

                <!-- Mayor's Permit -->
                <div class="form-group" style="margin-bottom: 20px; background: #f8fafc; padding: 15px; border: 1px solid #e2e8f0; border-radius: 6px;">
                    <label for="mayors_permit" style="display: block; font-weight: bold; margin-bottom: 5px; color: #334155;">2. Mayor's / Business Permit</label>
                    <input type="file" id="mayors_permit" name="mayors_permit" accept=".pdf, .jpg, .jpeg, .png" style="width: 100%; margin-bottom: 10px;">
                    <?php if (!empty($profile['mayors_permit_doc'])): ?>
                        <div style="font-size: 0.85rem; color: #166534; font-weight: bold;">Current File: <a href="<?= htmlspecialchars($profile['mayors_permit_doc']) ?>" target="_blank" style="color: #2563eb;">View File</a> ✅</div>
                    <?php endif; ?>
                </div>

                <!-- BIR Form -->
                <div class="form-group" style="margin-bottom: 30px; background: #f8fafc; padding: 15px; border: 1px solid #e2e8f0; border-radius: 6px;">
                    <label for="bir_doc" style="display: block; font-weight: bold; margin-bottom: 5px; color: #334155;">3. BIR Certificate of Registration (Form 2303)</label>
                    <input type="file" id="bir_doc" name="bir_doc" accept=".pdf, .jpg, .jpeg, .png" style="width: 100%; margin-bottom: 10px;">
                    <?php if (!empty($profile['bir_doc'])): ?>
                        <div style="font-size: 0.85rem; color: #166534; font-weight: bold;">Current File: <a href="<?= htmlspecialchars($profile['bir_doc']) ?>" target="_blank" style="color: #2563eb;">View File</a> ✅</div>
                    <?php endif; ?>
                </div>

                <button type="submit" style="background-color: #1e3a8a; color: white; border: none; padding: 12px 24px; border-radius: 6px; cursor: pointer; font-weight: bold; width: 100%; font-size: 1.1rem; transition: background 0.2s;">Save Profile & Documents</button>
            </form>
        </div>
    </div>
    
    <script src="../assets/js/employer_sidebar.js"></script>
</body>
</html>