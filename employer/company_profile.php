<?php
// company_profile.php
session_start();

// 1. FIXED: Correct path to the database connection
require_once '../includes/db_connect.php';

// Security Check
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'employer') {
    header("Location: employer_login.php");
    exit();
}

$user_id = $_SESSION['user_id'];
$success_message = '';
$error_message = '';

// FETCH EXISTING DATA to pre-fill the form
$stmt = $conn->prepare("SELECT company_name, company_description, website, logo_path FROM employer_profiles WHERE user_id = ?");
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
    
    // Keep the old logo path by default in case they don't upload a new one
    $logo_path = $profile['logo_path'] ?? null; 

    // Handle Logo File Upload
    if (isset($_FILES['logo']) && $_FILES['logo']['error'] === UPLOAD_ERR_OK) {
        $allowed_types = ['image/jpeg', 'image/png', 'image/gif', 'image/jpg'];
        $file_type = $_FILES['logo']['type'];
        
        if (in_array($file_type, $allowed_types)) {
            // 2. FIXED: Pointed the target directory to the root uploads folder
            $target_dir = "../uploads/logos/";
            if (!is_dir($target_dir)) {
                mkdir($target_dir, 0777, true); 
            }

            // Generate a unique name
            $file_extension = pathinfo($_FILES['logo']['name'], PATHINFO_EXTENSION);
            $new_filename = 'logo_emp_' . $user_id . '_' . time() . '.' . $file_extension;
            $upload_destination = $target_dir . $new_filename;

            // Move the file
            if (move_uploaded_file($_FILES['logo']['tmp_name'], $upload_destination)) {
                $logo_path = $upload_destination; // Update the path to save in the DB
            } else {
                $error_message = "Failed to upload file. Check folder permissions.";
            }
        } else {
            $error_message = "Invalid file type. Only JPG, PNG, and GIF are allowed.";
        }
    }

    // UPDATE OR INSERT THE DATABASE
    if (empty($error_message)) {
        // 3. FIXED: Check if the profile already exists before trying to update!
        $check_stmt = $conn->prepare("SELECT user_id FROM employer_profiles WHERE user_id = ?");
        $check_stmt->bind_param("i", $user_id);
        $check_stmt->execute();
        $profile_exists = $check_stmt->get_result()->num_rows > 0;
        $check_stmt->close();

        if ($profile_exists) {
            $sql = "UPDATE employer_profiles SET company_name = ?, company_description = ?, website = ?, logo_path = ? WHERE user_id = ?";
            $save_stmt = $conn->prepare($sql);
            $save_stmt->bind_param("ssssi", $company_name, $description, $website, $logo_path, $user_id);
        } else {
            $sql = "INSERT INTO employer_profiles (user_id, company_name, company_description, website, logo_path) VALUES (?, ?, ?, ?, ?)";
            $save_stmt = $conn->prepare($sql);
            $save_stmt->bind_param("issss", $user_id, $company_name, $description, $website, $logo_path);
        }
        
        if ($save_stmt->execute()) {
            $success_message = "Company profile updated successfully!";
            // Update the live profile array so the image/text updates immediately
            $profile = [
                'company_name' => $company_name,
                'company_description' => $description,
                'website' => $website,
                'logo_path' => $logo_path
            ];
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
                <p>Update your details so jobseekers know who they are applying to.</p>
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
                    
                    <?php if (!empty($profile['logo_path'])): ?>
                        <p style="margin-top: 15px; font-size: 0.9rem; color: #64748b;">Current Logo Active ✅</p>
                    <?php endif; ?>
                </div>

                <button type="submit" style="background-color: #1e3a8a; color: white; border: none; padding: 12px 24px; border-radius: 6px; cursor: pointer; font-weight: bold; width: 100%; font-size: 1.1rem; transition: background 0.2s;">Save Profile Changes</button>
            </form>
        </div>
    </div>
    
    <script src="../assets/js/employer_sidebar.js"></script>
</body>
</html>