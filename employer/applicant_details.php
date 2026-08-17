<?php
// applicant_details.php
session_start();
require_once '../includes/db_connect.php';
require_once '../includes/mailer.php';

// Security Check
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'employer') {
    header("Location: employer_login.php");
    exit();
}

$employer_id = $_SESSION['user_id'];

// Check if an application ID was passed in the URL or via POST
if (!isset($_GET['id']) && !isset($_POST['app_id'])) {
    header("Location: employer_applicants.php");
    exit();
}

$app_id = isset($_GET['id']) ? intval($_GET['id']) : intval($_POST['app_id']);

// 1. FETCH APPLICANT DETAILS FIRST 
// UPDATED: Now fetches 'a.application_resume_path' instead of the global profile CV
$query = "
    SELECT 
        a.id AS app_id, a.status, DATE_FORMAT(a.applied_at, '%M %d, %Y') AS applied_date, a.cover_letter,
        a.application_resume_path,
        j.title AS job_title, j.type AS job_type, j.id AS actual_job_id,
        u.first_name, u.last_name, u.email, u.id AS user_account_id,
        jp.skills, jp.education, jp.experience, jp.phone, jp.employment_status
    FROM applications a
    JOIN jobs j ON a.job_id = j.id
    JOIN users u ON a.jobseeker_id = u.id
    LEFT JOIN jobseeker_profiles jp ON u.id = jp.user_id
    WHERE a.id = ? AND j.employer_id = ?
";

$stmt = $conn->prepare($query);
$stmt->bind_param("ii", $app_id, $employer_id);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows === 0) {
    echo "<div class='access-denied-container'><h2>Access Denied or Application Not Found.</h2><a href='employer_applicants.php'>Return to Dashboard</a></div>";
    exit();
}

$applicant = $result->fetch_assoc();
$stmt->close();

// 2. HANDLE STATUS UPDATE & SEND NOTIFICATION
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['new_status'])) {
    $new_status = $_POST['new_status'];
    $jobseeker_id = $applicant['user_account_id'];
    $job_type = $applicant['job_type'];
    
    $conn->begin_transaction();

    try {
        // Update application status
        $update_query = "
            UPDATE applications a
            JOIN jobs j ON a.job_id = j.id
            SET a.status = ?
            WHERE a.id = ? AND j.employer_id = ?
        ";
        $stmt_update = $conn->prepare($update_query);
        $stmt_update->bind_param("sii", $new_status, $app_id, $employer_id);
        $stmt_update->execute();

        // THE HIRED LOGIC: Update global employment status if they were hired
        if ($new_status === 'Hired') {
            $emp_status = ($job_type === 'Full-Time') ? 'Employed (Full-Time)' : 'Employed (Part-Time/Contract)';
            
            $hired_query = "UPDATE jobseeker_profiles SET employment_status = ? WHERE user_id = ?";
            $hired_stmt = $conn->prepare($hired_query);
            $hired_stmt->bind_param("si", $emp_status, $jobseeker_id);
            $hired_stmt->execute();
            $hired_stmt->close();
        }

        $conn->commit();

        // --- THE NOTIFICATION ENGINE ---
        $subject = "Application Update: " . $applicant['job_title'];
        
        $badge_color = '#64748b'; // Default Gray
        if ($new_status === 'Under Review') $badge_color = '#eab308'; // Yellow
        if ($new_status === 'Shortlisted') $badge_color = '#3b82f6'; // Blue
        if ($new_status === 'Hired') $badge_color = '#22c55e'; // Green
        if ($new_status === 'Rejected') $badge_color = '#ef4444'; // Red

        $login_url = "http://localhost/WorkConnect/jobseeker/jobseeker_login.php"; 

        $htmlBody = "
            <div style='font-family: Arial, sans-serif; max-width: 600px; margin: 0 auto; padding: 20px; border: 1px solid #e2e8f0; border-radius: 10px;'>
                <h2 style='color: #1e3a8a;'>Application Status Update</h2>
                <p style='color: #334155; font-size: 16px;'>Hi {$applicant['first_name']},</p>
                <p style='color: #334155; font-size: 16px;'>The employer has updated the status of your application for the <strong>{$applicant['job_title']}</strong> position.</p>
                
                <div style='text-align: center; margin: 30px 0;'>
                    <span style='background-color: {$badge_color}; color: white; padding: 10px 20px; border-radius: 6px; font-weight: bold; font-size: 16px; letter-spacing: 1px;'>
                        " . strtoupper($new_status) . "
                    </span>
                </div>
                
                " . ($new_status === 'Hired' ? "<p style='color: #22c55e; font-weight: bold; text-align: center; font-size: 18px;'>Congratulations on the new job!</p>" : "") . "
                
                <p style='color: #64748b; font-size: 14px;'>Log in to your WorkConnect dashboard to view more details or reply to any messages from the employer.</p>
                
                <div style='text-align: center; margin-top: 30px; margin-bottom: 20px;'>
                    <a href='{$login_url}' style='background-color: #0d9488; color: #ffffff; text-decoration: none; padding: 12px 24px; border-radius: 5px; font-weight: bold; font-size: 16px; display: inline-block;'>View Dashboard</a>
                </div>
            </div>
        ";

        if (sendWorkConnectEmail($applicant['email'], $subject, $htmlBody)) {
            $_SESSION['flash_message'] = "<div class='alert alert-success'>Application status updated to <strong>" . htmlspecialchars($new_status) . "</strong>. The applicant has been notified via email.</div>";
        } else {
            $_SESSION['flash_message'] = "<div class='alert alert-success'>Application status updated, but we encountered an error sending the email notification.</div>";
        }

    } catch (Exception $e) {
        $conn->rollback();
        $_SESSION['flash_message'] = "<div class='alert alert-error'>Database Error updating status.</div>";
    }

    // IMPORTANT FIX: Redirect back to the GET version of this page so the URL stays intact and the back button works!
    header("Location: applicant_details.php?id=" . $app_id);
    exit();
}

// Retrieve any flash message set during the redirect
$message = '';
if (isset($_SESSION['flash_message'])) {
    $message = $_SESSION['flash_message'];
    unset($_SESSION['flash_message']); // Clear it so it only shows once
}

?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Applicant Details - WorkConnect</title>
    <link rel="stylesheet" href="../assets/css/style.css">
    <link rel="stylesheet" href="../assets/css/employer_style.css"> 
    <style>
        .employment-badge {
            display: inline-block;
            padding: 4px 10px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: bold;
            margin-left: 10px;
            vertical-align: middle;
        }
        .emp-fulltime { background-color: #dcfce3; color: #16a34a; border: 1px solid #16a34a; }
        .emp-parttime { background-color: #fef9c3; color: #ca8a04; border: 1px solid #ca8a04; }
        .emp-unemployed { display: none; } /* Don't clutter UI if unemployed */
    </style>
</head>
<body class="employer-body-bg">

    <?php include 'employer_navbar.php'; ?>

    <div class="dashboard-wrapper">
        <div class="profile-container applicant-details-card">
            
            <div class="back-link-wrapper">
                <a href="employer_applicants.php" class="back-link">&larr; Back to Applicant List</a>
            </div>

            <div class="auth-header applicant-header">
                <h2 class="applicant-name">
                    <?= htmlspecialchars($applicant['first_name'] . ' ' . $applicant['last_name']) ?>
                    
                    <?php if ($applicant['employment_status'] === 'Employed (Full-Time)'): ?>
                        <span class="employment-badge emp-fulltime">Currently Employed (Full-Time)</span>
                    <?php elseif ($applicant['employment_status'] === 'Employed (Part-Time/Contract)'): ?>
                        <span class="employment-badge emp-parttime">Employed (Part-Time/Contract)</span>
                    <?php endif; ?>
                </h2>
                
                <p class="applicant-applied-for">Applied for: <strong><?= htmlspecialchars($applicant['job_title']) ?> (<?= htmlspecialchars($applicant['job_type']) ?>)</strong> on <?= $applicant['applied_date'] ?></p>
                
                <div class="applicant-contact" style="margin-top: 10px; background-color: #f8fafc; padding: 15px; border-radius: 8px; border: 1px solid #e2e8f0; display: inline-block; text-align: left;">
                    <div style="margin-bottom: 5px;">📧 <strong>Email:</strong> <a href="mailto:<?= htmlspecialchars($applicant['email']) ?>" style="color: #008080; text-decoration: none;"><?= htmlspecialchars($applicant['email']) ?></a></div>
                    <div>📞 <strong>Phone:</strong> <?= !empty($applicant['phone']) ? htmlspecialchars($applicant['phone']) : '<span style="color: #94a3b8; font-style: italic;">Not provided</span>' ?></div>
                </div>
            </div>

            <?= $message ?>

            <form action="applicant_details.php?id=<?= $applicant['app_id'] ?>" method="POST" class="status-update-form">
                <input type="hidden" name="app_id" value="<?= $applicant['app_id'] ?>">
                <label for="new_status" class="status-label">Application Status:</label>
                <select name="new_status" id="new_status" class="status-select">
                    <option value="Pending" <?= $applicant['status'] == 'Pending' ? 'selected' : '' ?>>Pending</option>
                    <option value="Under Review" <?= $applicant['status'] == 'Under Review' ? 'selected' : '' ?>>Under Review</option>
                    <option value="Shortlisted" <?= $applicant['status'] == 'Shortlisted' ? 'selected' : '' ?>>Shortlisted</option>
                    <option value="Hired" <?= $applicant['status'] == 'Hired' ? 'selected' : '' ?> style="font-weight:bold; color:green;">Hired</option>
                    <option value="Rejected" <?= $applicant['status'] == 'Rejected' ? 'selected' : '' ?>>Rejected</option>
                </select>
                <button type="submit" class="btn-update-status">Update & Notify Applicant</button>
            </form>

            <div class="details-section">
                <h3 class="section-title">Cover Letter</h3>
                <div class="details-content cover-letter-box">
                    "<?= nl2br(htmlspecialchars($applicant['cover_letter'] ?? 'No cover letter provided.')) ?>"
                </div>
            </div>

            <div class="details-section">
                <h3 class="section-title">Key Skills (From Profile)</h3>
                <div class="details-content standard-text"><?= htmlspecialchars($applicant['skills'] ?? 'No skills listed.') ?></div>
            </div>

            <div class="details-section">
                <h3 class="section-title">Experience (From Profile)</h3>
                <div class="details-content standard-text"><?= nl2br(htmlspecialchars($applicant['experience'] ?? 'No experience listed.')) ?></div>
            </div>

            <div class="details-section">
                <h3 class="section-title">Education (From Profile)</h3>
                <div class="details-content standard-text"><?= htmlspecialchars($applicant['education'] ?? 'No education listed.') ?></div>
            </div>

            <div class="action-buttons-wrapper">
                <a href="employer_inbox.php?chat_with=<?= $applicant['user_account_id'] ?>" class="btn-message-applicant">💬 Message Applicant</a>
            </div>

            <!-- UPDATED: Now checks for and displays the specific Application Resume -->
            <div class="details-section cv-section">
                <h3 class="section-title">Tailored Resume / CV</h3>
                <?php if (!empty($applicant['application_resume_path'])): ?>
                    <a href="<?= htmlspecialchars($applicant['application_resume_path']) ?>" target="_blank" class="btn-view-cv">📄 📄 View / Download Applicant Resume</a>
                <?php else: ?>
                    <p class="no-cv-text" style="color: #64748b; font-style: italic;">The applicant did not attach a specific CV for this application.</p>
                <?php endif; ?>
            </div>

        </div>
    </div>
    
    <script src="../assets/js/employer_sidebar.js"></script>
</body>
</html>