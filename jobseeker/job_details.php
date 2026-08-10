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
                    <div style='font-family: Arial, sans-serif; padding: 20px; border: 1px solid #e2e8f0; border-radius: 10px; max-width: 600px;'>
                        <h2 style='color: #3b82f6;'>New Application Received!</h2>
                        <p>Hi <strong>" . htmlspecialchars($job['company_name']) . "</strong>,</p>
                        <p>Great news! <strong>" . htmlspecialchars($applicant_name) . "</strong> has just submitted an application for your <strong>" . htmlspecialchars($job['title']) . "</strong> position.</p>
                        <p>Log in to your WorkConnect Employer Dashboard to review their tailored cover letter and resume.</p>
                        <a href='http://127.0.0.1/WorkConnect/employer/employer_login.php' style='display:inline-block; background:#0f172a; color:white; padding:12px 24px; text-decoration:none; border-radius:6px; font-weight: bold; margin-top: 15px;'>Review Application</a>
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
<body>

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
                        <span class="meta-tag">📍 <?php echo htmlspecialchars($job['location']); ?></span>
                        <span class="meta-tag">💼 <?php echo htmlspecialchars($job['type']); ?></span>
                        <span class="meta-tag">💰 <?php echo htmlspecialchars($job['salary']); ?></span>
                        <span class="meta-tag">🕒 Posted <?php echo date('M d, Y', strtotime($job['created_at'])); ?></span>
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
                        <div class="alert alert-error" style="text-align: center; margin-bottom: 15px; background-color: #fee2e2; color: #b91c1c; border: 1px solid #fecaca; padding: 20px; border-radius: 8px;">
                            <strong style="display: block; font-size: 1.2rem; margin-bottom: 8px;">Action Blocked 🛑</strong>
                            <p style="font-size: 0.95rem; margin-bottom: 0; line-height: 1.5;">You are currently marked as <strong>Employed (Full-Time)</strong> in the system. You cannot apply for another Full-Time position.</p>
                        </div>
                        
                        <div style="text-align: center; margin-bottom: 20px; padding-bottom: 20px; border-bottom: 1px solid #e2e8f0;">
                            <p style="font-size: 0.85rem; color: #64748b; margin-bottom: 10px;">Did you resign, or is this status incorrect?</p>
                            <a href="report_employer.php?type=Bug&id=<?php echo $jobseeker_id; ?>" style="background-color: #f59e0b; color: white; padding: 8px 15px; border-radius: 5px; text-decoration: none; font-size: 0.9rem; font-weight: bold; display: inline-block; transition: background 0.3s;">
                                🔄 Appeal Employment Status
                            </a>
                        </div>

                    <?php elseif ($has_applied): ?>
                        <div class="alert alert-success" style="text-align: center; margin-bottom: 0; background-color: #dcfce7; color: #166534; border: 1px solid #bbf7d0; padding: 20px; border-radius: 8px;">
                            <strong style="display: block; font-size: 1.2rem; margin-bottom: 5px;">Application Sent! ✔️</strong>
                            The employer is reviewing your tailored application.
                        </div>
                    <?php else: ?>
                        <form action="job_details.php?id=<?php echo $job_id; ?>" method="POST" enctype="multipart/form-data">
                            
                            <label style="display: block; text-align: left; font-weight: bold; margin-bottom: 12px; font-size: 1.1rem; color: var(--jobseeker-primary, #1e3a8a);">
                                Choose Your Resume *
                            </label>

                            <!-- NEW: RESUME CHOICE SECTION -->
                            <div style="margin-bottom: 20px; text-align: left; background: #f8fafc; padding: 15px; border-radius: 8px; border: 1px solid #cbd5e1;">
                                <?php if (!empty($default_cv_path)): ?>
                                    <label style="display: block; margin-bottom: 10px; cursor: pointer;">
                                        <input type="radio" name="resume_choice" value="default" id="radio_default" checked onchange="toggleResumeUpload()"> 
                                        <strong>Use Default Resume</strong>
                                        <a href="<?php echo htmlspecialchars($default_cv_path); ?>" target="_blank" style="font-size: 0.8rem; color: #3b82f6; text-decoration: none; margin-left: 10px;">(View Current)</a>
                                    </label>
                                <?php else: ?>
                                    <label style="display: block; margin-bottom: 10px; color: #94a3b8; cursor: not-allowed;">
                                        <input type="radio" name="resume_choice" value="default" disabled> 
                                        <strong>Use Default Resume</strong> <span style="font-size: 0.8rem;">(No resume saved in profile)</span>
                                    </label>
                                <?php endif; ?>

                                <label style="display: block; cursor: pointer;">
                                    <input type="radio" name="resume_choice" value="new" id="radio_new" <?php echo empty($default_cv_path) ? 'checked' : ''; ?> onchange="toggleResumeUpload()"> 
                                    <strong>Upload Tailored Resume</strong>
                                </label>
                            </div>

                            <!-- NEW: DYNAMIC UPLOAD SECTION -->
                            <div id="upload_section" style="<?php echo empty($default_cv_path) ? 'display:block;' : 'display:none;'; ?>">
                                <p style="text-align: left; font-size: 0.85rem; color: #64748b; margin-bottom: 10px; margin-top: -5px;">
                                    Upload a specific resume tailored just for this position.
                                </p>
                                <input type="file" name="application_resume" id="application_resume" accept=".pdf,.doc,.docx" class="form-control" style="margin-bottom: 20px; width: 100%; padding: 10px; border: 1px dashed #cbd5e1; background-color: #f8fafc; border-radius: 6px;" <?php echo empty($default_cv_path) ? 'required' : ''; ?>>
                            </div>

                            <label style="display: block; text-align: left; font-weight: bold; margin-bottom: 8px; font-size: 1.1rem; color: var(--jobseeker-primary, #1e3a8a);">
                                Your Cover Letter *
                            </label>
                            <p style="text-align: left; font-size: 0.9rem; color: #64748b; margin-bottom: 15px;">
                                Take your time to explain why your skills make you the best candidate for this position.
                            </p>
                            
                            <textarea name="cover_letter" class="form-control" rows="12" placeholder="Dear Hiring Manager..." required 
                                      style="margin-bottom: 20px; resize: vertical; padding: 15px; font-size: 1rem; line-height: 1.6; border: 2px solid #cbd5e1; border-radius: 8px; width: 100%; box-sizing: border-box; background-color: #f8fafc;"></textarea>
                            
                            <button type="submit" name="apply_job" class="btn-jobseeker btn-large" style="width: 100%; padding: 15px; font-size: 1.1rem;">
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
                        <hr class="sidebar-divider" style="margin: 25px 0; border: 0; border-top: 1px solid #e2e8f0;">
                    <?php endif; ?>
                    
                    <a href="report_employer.php?type=job&id=<?php echo $job_id; ?>" class="btn-report" style="display: block; text-align: center; color: #ef4444; text-decoration: none; font-weight: bold;">
                        ⚠️ Report this Job Posting
                    </a>
                </div>
            </div>
        </div>
    </div>
    <script src="../assets/js/navbar.js"></script>
</body>
</html>