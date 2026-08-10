<?php
session_start();
require_once '../includes/db_connect.php';
require_once '../includes/mailer.php';

// SECURITY CHECK
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'employer') {
    header("Location: employer_login.php");
    exit();
}

$employer_id = $_SESSION['user_id'];
$success_message = '';
$error_message = '';

// --- THE LIMIT CONFIGURATION ---
$max_active_jobs = 10; 
$current_active_jobs = 0;
$limit_reached = false;

// 1. GATEKEEPER CHECK: Count how many active jobs this employer currently has
$count_stmt = $conn->prepare("SELECT COUNT(*) FROM jobs WHERE employer_id = ? AND is_archived = 0");
$count_stmt->bind_param("i", $employer_id);
$count_stmt->execute();
$count_stmt->bind_result($current_active_jobs);
$count_stmt->fetch();
$count_stmt->close();

if ($current_active_jobs >= $max_active_jobs) {
    $limit_reached = true;
    $error_message = "You have reached the maximum limit of {$max_active_jobs} active job postings. You must archive older jobs before posting new ones.";
}

// HANDLE FORM SUBMISSION (Only if limit is not reached)
if ($_SERVER["REQUEST_METHOD"] == "POST" && !$limit_reached) {
    $title = trim($_POST['title']);
    $category = trim($_POST['category']); // NEW: Capture the category
    $location = trim($_POST['location']);
    $type = trim($_POST['type']);
    $salary = trim($_POST['salary']);
    $description = trim($_POST['description']);
    $requirements = trim($_POST['requirements']);

    if (empty($title) || empty($category) || empty($location) || empty($type) || empty($description)) {
        $error_message = "Please fill in all required fields.";
    } else {
        // NEW: Added 'category' to the INSERT statement
        $sql = "INSERT INTO jobs (employer_id, title, category, description, requirements, location, type, salary, is_archived) 
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, 0)"; 
        
        $stmt = $conn->prepare($sql);
        // NEW: 'isssssss' (8 parameters)
        $stmt->bind_param("isssssss", $employer_id, $title, $category, $description, $requirements, $location, $type, $salary);

        if ($stmt->execute()) {
            $success_message = "Job posted successfully! Matched jobseekers have been notified.";
            
            // --- THE SMART NOTIFICATION ENGINE (TARGETED EMAILS) ---
            // Only select jobseekers whose preferred_industry matches the job's category
            $notif_query = "
                SELECT u.first_name, u.email 
                FROM users u 
                JOIN jobseeker_profiles jp ON u.id = jp.user_id 
                WHERE u.role = 'jobseeker' AND u.is_verified = 1 AND jp.preferred_industry = ?
            ";
            
            $notif_stmt = $conn->prepare($notif_query);
            $notif_stmt->bind_param("s", $category);
            $notif_stmt->execute();
            $notif_result = $notif_stmt->get_result();
            
            if ($notif_result && $notif_result->num_rows > 0) {
                // Using 127.0.0.1 for connection reliability
                $catalog_url = "http://127.0.0.1/WorkConnect/jobseeker/job_catalog.php"; 
                
                $safe_title = htmlspecialchars($title);
                $safe_category = htmlspecialchars($category);
                $safe_location = htmlspecialchars($location);
                $safe_type = htmlspecialchars($type);
                $safe_salary = !empty($salary) ? htmlspecialchars($salary) : 'Not specified';
                
                $subject = "WorkConnect: New Job Match - " . $safe_title;
                
                while ($js = $notif_result->fetch_assoc()) {
                    $js_name = htmlspecialchars($js['first_name']);
                    $js_email = $js['email'];
                    
                    $htmlBody = "
                        <div style='font-family: Arial, sans-serif; max-width: 600px; margin: 0 auto; padding: 20px; border: 1px solid #e2e8f0; border-radius: 10px;'>
                            <h2 style='color: #0d9488;'>A New Job Matches Your Profile!</h2>
                            <p style='color: #334155; font-size: 16px;'>Hi {$js_name},</p>
                            <p style='color: #334155; font-size: 16px;'>A new opportunity in the <strong>{$safe_category}</strong> industry was just posted on WorkConnect.</p>
                            
                            <div style='background-color: #f8fafc; padding: 15px; border-radius: 8px; border-left: 4px solid #0d9488; margin: 20px 0;'>
                                <h3 style='margin-top: 0; color: #1e3a8a;'>{$safe_title}</h3>
                                <p style='margin: 5px 0; color: #475569;'>📍 <strong>Location:</strong> {$safe_location}</p>
                                <p style='margin: 5px 0; color: #475569;'>💼 <strong>Type:</strong> {$safe_type}</p>
                                <p style='margin: 5px 0; color: #475569;'>💰 <strong>Salary:</strong> {$safe_salary}</p>
                            </div>
                            
                            <p style='color: #334155; font-size: 14px;'>Log in to review the requirements and submit your application.</p>
                            <div style='text-align: center; margin-top: 30px; margin-bottom: 20px;'>
                                <a href='{$catalog_url}' style='background-color: #0d9488; color: #ffffff; text-decoration: none; padding: 12px 24px; border-radius: 5px; font-weight: bold; font-size: 16px; display: inline-block;'>View Job Catalog</a>
                            </div>
                        </div>
                    ";
                    sendWorkConnectEmail($js_email, $subject, $htmlBody);
                }
            }
            $notif_stmt->close();
            // ------------------------------------

            // Add 1 to the visual counter so the UI stays accurate after a successful post
            $current_active_jobs++;
            if ($current_active_jobs >= $max_active_jobs) {
                $limit_reached = true;
                $error_message = "You have reached the maximum limit of {$max_active_jobs} active job postings. You must archive older jobs before posting new ones.";
            }

            $_POST = array(); 
        } else {
            $error_message = "Error posting job. Please try again.";
        }
        $stmt->close();
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Create a Job - WorkConnect</title>
    <link rel="stylesheet" href="../assets/css/style.css">
    <style>
        .limit-counter {
            font-size: 0.9rem;
            color: #64748b;
            background-color: #f1f5f9;
            padding: 5px 10px;
            border-radius: 5px;
            display: inline-block;
            margin-top: 10px;
        }
        .limit-warning {
            color: #ef4444;
            font-weight: bold;
            background-color: #fef2f2;
        }
        .form-locked {
            opacity: 0.6;
            pointer-events: none;
        }
    </style>
</head>
<body class="employer-body-bg">

    <?php include 'employer_navbar.php'; ?>

    <div class="dashboard-wrapper">
        <div class="create-job-container">
            
            <div style="margin-bottom: 20px;">
                <a href="manage_jobs.php" style="color: #3b82f6; text-decoration: none; font-weight: bold;">&larr; Back to Manage Jobs</a>
            </div>

            <div class="create-job-header">
                <h2>Post a New Job</h2>
                <p>Fill out the details below to publish an opportunity to the Job Catalog.</p>
                
                <div class="limit-counter <?= $limit_reached ? 'limit-warning' : '' ?>">
                    Active Postings: <strong><?= $current_active_jobs ?> / <?= $max_active_jobs ?></strong>
                </div>
            </div>

            <?php if(!empty($error_message)): ?>
                <div class="alert alert-error">
                    <?= $error_message ?>
                </div>
            <?php endif; ?>
            
            <?php if(!empty($success_message)): ?>
                <div class="alert alert-success">
                    <?= $success_message ?>
                </div>
            <?php endif; ?>

            <form action="create_job.php" method="POST" class="<?= $limit_reached ? 'form-locked' : '' ?>">
                
                <div class="form-row">
                    <div class="form-group flex-2">
                        <label for="title" class="form-label">Job Title *</label>
                        <input type="text" id="title" name="title" class="form-control" required value="<?= htmlspecialchars($_POST['title'] ?? '') ?>" placeholder="e.g. Senior PHP Developer" <?= $limit_reached ? 'disabled' : '' ?>>
                    </div>

                    <div class="form-group flex-1">
                        <label for="category" class="form-label">Category / Industry *</label>
                        <select id="category" name="category" class="form-control select-control" required <?= $limit_reached ? 'disabled' : '' ?>>
                            <option value="">Select Category</option>
                            <option value="IT & Software" <?= (isset($_POST['category']) && $_POST['category'] == 'IT & Software') ? 'selected' : '' ?>>IT & Software</option>
                            <option value="Healthcare" <?= (isset($_POST['category']) && $_POST['category'] == 'Healthcare') ? 'selected' : '' ?>>Healthcare</option>
                            <option value="Construction & Engineering" <?= (isset($_POST['category']) && $_POST['category'] == 'Construction & Engineering') ? 'selected' : '' ?>>Construction & Engineering</option>
                            <option value="Education" <?= (isset($_POST['category']) && $_POST['category'] == 'Education') ? 'selected' : '' ?>>Education</option>
                            <option value="Retail & Sales" <?= (isset($_POST['category']) && $_POST['category'] == 'Retail & Sales') ? 'selected' : '' ?>>Retail & Sales</option>
                            <option value="Manufacturing" <?= (isset($_POST['category']) && $_POST['category'] == 'Manufacturing') ? 'selected' : '' ?>>Manufacturing</option>
                            <option value="Other" <?= (isset($_POST['category']) && $_POST['category'] == 'Other') ? 'selected' : '' ?>>Other</option>
                        </select>
                    </div>
                </div>

                <div class="form-row">
                    <div class="form-group flex-1">
                        <label for="location" class="form-label">Location *</label>
                        <input type="text" id="location" name="location" class="form-control" required value="<?= htmlspecialchars($_POST['location'] ?? '') ?>" placeholder="e.g. Marulas, Valenzuela" <?= $limit_reached ? 'disabled' : '' ?>>
                    </div>
                    
                    <div class="form-group flex-1">
                        <label for="type" class="form-label">Job Type *</label>
                        <select id="type" name="type" class="form-control select-control" required <?= $limit_reached ? 'disabled' : '' ?>>
                            <option value="">Select Type</option>
                            <option value="Full-Time" <?= (isset($_POST['type']) && $_POST['type'] == 'Full-Time') ? 'selected' : '' ?>>Full-Time</option>
                            <option value="Part-Time" <?= (isset($_POST['type']) && $_POST['type'] == 'Part-Time') ? 'selected' : '' ?>>Part-Time</option>
                            <option value="Contract" <?= (isset($_POST['type']) && $_POST['type'] == 'Contract') ? 'selected' : '' ?>>Contract</option>
                            <option value="Internship" <?= (isset($_POST['type']) && $_POST['type'] == 'Internship') ? 'selected' : '' ?>>Internship</option>
                        </select>
                    </div>
                </div>

                <div class="form-group">
                    <label for="salary" class="form-label">Salary</label>
                    <input type="text" id="salary" name="salary" class="form-control" value="<?= htmlspecialchars($_POST['salary'] ?? '') ?>" placeholder="e.g. ₱20,000 - ₱25,000" <?= $limit_reached ? 'disabled' : '' ?>>
                </div>

                <div class="form-group">
                    <label for="requirements" class="form-label">Required Skills (Comma separated) *</label>
                    <p class="form-help-text">This is crucial for the Jobseeker search filter to work correctly.</p>
                    <input type="text" id="requirements" name="requirements" class="form-control" required value="<?= htmlspecialchars($_POST['requirements'] ?? '') ?>" placeholder="e.g. PHP, MySQL, CSS, Laravel" <?= $limit_reached ? 'disabled' : '' ?>>
                </div>

                <div class="form-group">
                    <label for="description" class="form-label">Job Description *</label>
                    <textarea id="description" name="description" class="form-control" required rows="6" placeholder="Describe the day-to-day responsibilities and what you are looking for..." <?= $limit_reached ? 'disabled' : '' ?>><?= htmlspecialchars($_POST['description'] ?? '') ?></textarea>
                </div>

                <button type="submit" class="btn-primary btn-full-width" <?= $limit_reached ? 'disabled style="background-color: #94a3b8;"' : '' ?>>Publish Job Posting</button>
            </form>
        </div>
    </div>
    
    <script src="../assets/js/navbar.js"></script>
</body>
</html>