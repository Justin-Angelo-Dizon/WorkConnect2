<?php
session_start();
require_once '../includes/db_connect.php';
require_once '../includes/mailer.php'; 

// SECURITY CHECK: Must be logged in as a jobseeker
if (!isset($_SESSION['jobseeker_id']) || $_SESSION['role'] !== 'jobseeker') {
    header("Location: jobseeker_login.php");
    exit();
}

$jobseeker_id = $_SESSION['jobseeker_id'];
$job_id = $_GET['id'] ?? 0;
$success_message = "";
$error_message = "";

// CATCH THE REDIRECT SUCCESS MESSAGE
if (isset($_SESSION['flash_success'])) {
    $success_message = $_SESSION['flash_success'];
    unset($_SESSION['flash_success']); 
}

// 1. FETCH REAL JOB DATA 
$stmt = $conn->prepare("SELECT jobs.*, users.company_name, users.email AS employer_email FROM jobs JOIN users ON jobs.employer_id = users.id WHERE jobs.id = ?");
$stmt->bind_param("i", $job_id);
$stmt->execute();
$job = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$job) {
    die("Job not found. It may have been removed by the employer.");
}

// 2. FETCH JOBSEEKER EMPLOYMENT STATUS AND SAVED RESUME
$profile_stmt = $conn->prepare("SELECT employment_status, cv_path FROM jobseeker_profiles WHERE user_id = ?");
$profile_stmt->bind_param("i", $jobseeker_id);
$profile_stmt->execute();
$profile_result = $profile_stmt->get_result();
$jobseeker_profile = $profile_result->fetch_assoc();
$profile_stmt->close();

$employment_status = $jobseeker_profile['employment_status'] ?? 'Unemployed';
$default_cv_path = $jobseeker_profile['cv_path'] ?? null; // Fetch their saved profile resume!

// 3. THE BLOCK LOGIC
$is_blocked = ($employment_status === 'Employed (Full-Time)' && $job['type'] === 'Full-Time');

// 4. CHECK IF ALREADY APPLIED
$check_stmt = $conn->prepare("SELECT id FROM applications WHERE job_id = ? AND jobseeker_id = ?");
$check_stmt->bind_param("ii", $job_id, $jobseeker_id);
$check_stmt->execute();
$has_applied = $check_stmt->get_result()->num_rows > 0;
$check_stmt->close();

// 5. HANDLE APPLICATION SUBMISSION
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['apply_job'])) {
    
    if ($is_blocked) {
        $error_message = "Action denied. You are currently hired full-time and cannot apply for another full-time position.";
    } elseif ($has_applied) {
        $error_message = "You have already applied for this position.";
    } else {
        $cover_letter = trim($_POST['cover_letter']);
        $resume_choice = $_POST['resume_choice'] ?? 'new';
        $resume_path = null;

        // --- HANDLE RESUME CHOICE ---
        if ($resume_choice === 'default') {
            if (!empty($default_cv_path)) {
                $resume_path = $default_cv_path; // Use the one already saved in their profile
            } else {
                $error_message = "You do not have a default resume saved in your profile.";
            }
        } else {
            // --- HANDLE SPECIFIC RESUME UPLOAD ---
            if (isset($_FILES['application_resume']) && $_FILES['application_resume']['error'] === UPLOAD_ERR_OK) {
                $upload_dir = '../uploads/application_resumes/';
                
                if (!is_dir($upload_dir)) {
                    mkdir($upload_dir, 0777, true);
                }

                $file_name = $_FILES['application_resume']['name'];
                $file_tmp = $_FILES['application_resume']['tmp_name'];
                $file_ext = strtolower(pathinfo($file_name, PATHINFO_EXTENSION));
                $allowed_ext = ['pdf', 'doc', 'docx'];
                
                if (in_array($file_ext, $allowed_ext)) {
                    $new_file_name = 'app_resume_job' . $job_id . '_user' . $jobseeker_id . '_' . time() . '.' . $file_ext;
                    $destination = $upload_dir . $new_file_name;
                    
                    if (move_uploaded_file($file_tmp, $destination)) {
                        $resume_path = $destination; 
                    } else {
                        $error_message = "Failed to save the uploaded resume.";
                    }
                } else {
                    $error_message = "Invalid resume format. Please upload PDF, DOC, or DOCX.";
                }
            } else {
                $error_message = "Please upload a specific resume for this application.";
            }
        }

        // --- PROCEED ONLY IF NO ERRORS ---
        if (empty($error_message) && !empty($resume_path)) {
            $apply_stmt = $conn->prepare("INSERT INTO applications (job_id, jobseeker_id, cover_letter, application_resume_path) VALUES (?, ?, ?, ?)");
            $apply_stmt->bind_param("iiss", $job_id, $jobseeker_id, $cover_letter, $resume_path);
            
            if ($apply_stmt->execute()) {
                
                // Automated In-App Message
                $employer_id = $job['employer_id'];
                $automated_msg = "Hello! I have just submitted my application for your " . $job['title'] . " position.\n\nMy Cover Letter:\n\"" . $cover_letter . "\"";

                $msg_stmt = $conn->prepare("INSERT INTO messages (sender_id, receiver_id, message_body) VALUES (?, ?, ?)");
                $msg_stmt->bind_param("iis", $jobseeker_id, $employer_id, $automated_msg);
                $msg_stmt->execute();
                $msg_stmt->close();
                
                // Email Notification to Employer
                $js_stmt = $conn->prepare("SELECT first_name, last_name FROM users WHERE id = ?");
                $js_stmt->bind_param("i", $jobseeker_id);
                $js_stmt->execute();
                $js_res = $js_stmt->get_result()->fetch_assoc();
                $applicant_name = $js_res['first_name'] . ' ' . $js_res['last_name'];
                $js_stmt->close();

                $subject = "WorkConnect: New Applicant for " . $job['title'];
                $htmlBody = "
                    <div style='font-family: Arial, sans-serif; padding: 20px; border: 1px solid #E0E0E0; border-radius: 10px; max-width: 600px;'>
                        <h2 style='color: #3b82f6;'>New Application Received!</h2>
                        <p>Hi <strong>" . htmlspecialchars($job['company_name']) . "</strong>,</p>
                        <p>Great news! <strong>" . htmlspecialchars($applicant_name) . "</strong> has just submitted an application for your <strong>" . htmlspecialchars($job['title']) . "</strong> position.</p>
                        <p>Log in to your WorkConnect Employer Dashboard to review their tailored cover letter and resume.</p>
                        <a href='http://127.0.0.1/WorkConnect/employer/employer_login.php' style='display:inline-block; background:#0D1B2A; color:white; padding:12px 24px; text-decoration:none; border-radius:6px; font-weight: bold; margin-top: 15px;'>Review Application</a>
                    </div>
                ";
                sendWorkConnectEmail($job['employer_email'], $subject, $htmlBody);
                
                $apply_stmt->close();

                $_SESSION['flash_success'] = "Application submitted! The employer will review your tailored resume and cover letter.";
                header("Location: job_details.php?id=" . $job_id);
                exit();
                
            } else {
                $error_message = "Failed to submit application. Please try again.";
                $apply_stmt->close();
            }
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo htmlspecialchars($job['title']); ?> - WorkConnect</title>
    <link rel="stylesheet" href="../assets/css/jobseeker_style.css">
</head>
<body class="jobseeker-body-bg">

    <?php include 'jobseeker_navbar.php'; ?>

    <div class="dashboard-wrapper">
        <div class="back-link-container">
            <a href="job_catalog.php" class="back-link">← Back to Job Catalog</a>
        </div>

        <?php if (!empty($success_message)): ?>
            <div class="alert alert-success"><?php echo $success_message; ?></div>
        <?php endif; ?>
        <?php if (!empty($error_message)): ?>
            <div class="alert alert-error"><?php echo $error_message; ?></div>
        <?php endif; ?>

        <div class="job-details-layout">
            <div class="job-main-content">
                <div class="job-header">
                    <h1 class="job-title-large"><?php echo htmlspecialchars($job['title']); ?></h1>
                    <h2 class="job-company-large"><?php echo htmlspecialchars($job['company_name']); ?></h2>
                    
                    <div class="job-meta-tags">
                        <span class="meta-tag"><span class="icon"><svg viewBox="0 0 24 24"><path d="M20 10c0 6-8 12-8 12s-8-6-8-12a8 8 0 0 1 16 0Z"/><circle cx="12" cy="10" r="3"/></svg></span> <?php echo htmlspecialchars($job['location']); ?></span>
                        <span class="meta-tag"><span class="icon"><svg viewBox="0 0 24 24"><rect x="2" y="7" width="20" height="14" rx="2"/><path d="M16 21V5a2 2 0 0 0-2-2h-4a2 2 0 0 0-2 2v16"/></svg></span> <?php echo htmlspecialchars($job['type']); ?></span>
                        <span class="meta-tag"><span class="icon"><svg viewBox="0 0 24 24"><circle cx="12" cy="12" r="9"/><path d="M12 7v10"/><path d="M15 9.5c0-1.4-1.3-2.5-3-2.5s-3 1.1-3 2.5S10.3 12 12 12s3 1.1 3 2.5-1.3 2.5-3 2.5-3-1.1-3-2.5"/></svg></span> <?php echo htmlspecialchars($job['salary']); ?></span>
                        <span class="meta-tag"><span class="icon"><svg viewBox="0 0 24 24"><circle cx="12" cy="12" r="9"/><polyline points="12 7 12 12 15 14"/></svg></span> Posted <?php echo date('M d, Y', strtotime($job['created_at'])); ?></span>
                    </div>
                </div>

                <div class="job-description-section">
                    <h3>Job Description</h3>
                    <p><?php echo nl2br(htmlspecialchars($job['description'])); ?></p>
                </div>

                <div class="job-requirements-section">
                    <h3>Required Skills</h3>
                    <div class="skill-tags">
                        <?php 
                        $skills = explode(',', $job['requirements']);
                        foreach ($skills as $skill): 
                            if (!empty(trim($skill))): ?>
                                <span class="skill-badge-dark"><?php echo htmlspecialchars(trim($skill)); ?></span>
                            <?php endif; 
                        endforeach; ?>
                    </div>
                </div>
            </div>

            <div class="job-sidebar">
                <div class="action-card">
                    
                    <?php if ($is_blocked): ?>
                        <div class="status-panel blocked">
                            <strong class="status-title">Action Blocked</strong>
                            <p>You are currently marked as <strong>Employed (Full-Time)</strong> in the system. You cannot apply for another Full-Time position.</p>
                        </div>
                        
                        <div class="appeal-box">
                            <p>Did you resign, or is this status incorrect?</p>
                            <a href="report_employer.php?type=Bug&id=<?php echo $jobseeker_id; ?>" class="btn-secondary">
                                Appeal Employment Status
                            </a>
                        </div>

                    <?php elseif ($has_applied): ?>
                        <div class="status-panel applied">
                            <strong class="status-title">Application Sent!</strong>
                            The employer is reviewing your tailored application.
                        </div>
                    <?php else: ?>
                        <form action="job_details.php?id=<?php echo $job_id; ?>" method="POST" enctype="multipart/form-data">
                            
                            <label class="action-card-label">
                                Choose Your Resume *
                            </label>

                            <!-- NEW: RESUME CHOICE SECTION -->
                            <div class="radio-group-box">
                                <?php if (!empty($default_cv_path)): ?>
                                    <label class="radio-option" for="radio_default">
                                        <input type="radio" name="resume_choice" value="default" id="radio_default" checked onchange="toggleResumeUpload()"> 
                                        <span class="radio-option-body">
                                            <strong>Use Default Resume</strong>
                                            <a href="<?php echo htmlspecialchars($default_cv_path); ?>" target="_blank" class="radio-option-link">(View Current)</a>
                                        </span>
                                    </label>
                                <?php else: ?>
                                    <label class="radio-option disabled">
                                        <input type="radio" name="resume_choice" value="default" disabled> 
                                        <span class="radio-option-body">
                                            <strong>Use Default Resume</strong>
                                            <span class="radio-option-note">(No resume saved in profile)</span>
                                        </span>
                                    </label>
                                <?php endif; ?>

                                <label class="radio-option" for="radio_new">
                                    <input type="radio" name="resume_choice" value="new" id="radio_new" <?php echo empty($default_cv_path) ? 'checked' : ''; ?> onchange="toggleResumeUpload()"> 
                                    <span class="radio-option-body"><strong>Upload Tailored Resume</strong></span>
                                </label>
                            </div>

                            <!-- NEW: DYNAMIC UPLOAD SECTION -->
                            <div id="upload_section" class="form-group" style="<?php echo empty($default_cv_path) ? 'display:block;' : 'display:none;'; ?>">
                                <span class="help-text" style="margin-top: 0;">
                                    Upload a specific resume tailored just for this position.
                                </span>
                                <input type="file" name="application_resume" id="application_resume" accept=".pdf,.doc,.docx" class="form-control-file" <?php echo empty($default_cv_path) ? 'required' : ''; ?>>
                            </div>

                            <label class="action-card-label">
                                Your Cover Letter *
                            </label>
                            <p class="action-card-sub">
                                Take your time to explain why your skills make you the best candidate for this position.
                            </p>
                            
                            <div class="form-group">
                                <textarea name="cover_letter" class="form-control" rows="12" placeholder="Dear Hiring Manager..." required></textarea>
                            </div>
                            
                            <button type="submit" name="apply_job" class="btn-jobseeker btn-large btn-block">
                                Submit Application
                            </button>
                        </form>

                        <!-- NEW: JAVASCRIPT TO TOGGLE FILE INPUT VISIBILITY -->
                        <script>
                            function toggleResumeUpload() {
                                var newRadio = document.getElementById('radio_new');
                                var uploadSection = document.getElementById('upload_section');
                                var fileInput = document.getElementById('application_resume');
                                
                                if (newRadio.checked) {
                                    uploadSection.style.display = 'block';
                                    fileInput.required = true; // Make file upload required ONLY if this is selected
                                } else {
                                    uploadSection.style.display = 'none';
                                    fileInput.required = false; // Remove requirement if using default
                                }
                            }
                        </script>
                    <?php endif; ?>

                    <?php if (!$is_blocked): ?>
                        <hr class="sidebar-divider">
                    <?php endif; ?>
                    
                    <a href="report_employer.php?type=job&id=<?php echo $job_id; ?>" class="btn-report">
                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 9v4"/><path d="M12 17h.01"/><path d="M10.3 3.9 2.5 17.5A1.5 1.5 0 0 0 3.8 20h16.4a1.5 1.5 0 0 0 1.3-2.5L13.7 3.9a1.5 1.5 0 0 0-2.6 0Z"/></svg>
                        Report this Job Posting
                    </a>
                </div>
            </div>
        </div>
    </div>
    <script src="../assets/js/jobseeker_sidebar.js"></script>
</body>
</html>