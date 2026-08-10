<?php
// employer_dashboard.php
session_start();
require_once '../includes/db_connect.php';

// 1. Security Check: Ensure user is logged in and is an employer
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'employer') {
    header("Location: employer_login.php");
    exit();
}

$user_id = $_SESSION['user_id'];

// 2. Fetch the Company Name
$stmt_profile = $conn->prepare("SELECT company_name FROM employer_profiles WHERE user_id = ?");
$stmt_profile->bind_param("i", $user_id);
$stmt_profile->execute();
$profile_result = $stmt_profile->get_result();
$profile = $profile_result->fetch_assoc();
$company_name = $profile['company_name'] ?? 'Employer'; // Fallback if name is missing
$stmt_profile->close();

// 3. Count Active Jobs for this specific employer
$stmt_jobs = $conn->prepare("SELECT COUNT(*) AS active_jobs FROM jobs WHERE employer_id = ? AND status = 'active'");
$stmt_jobs->bind_param("i", $user_id);
$stmt_jobs->execute();
$jobs_result = $stmt_jobs->get_result();
$jobs_data = $jobs_result->fetch_assoc();
$active_jobs_count = $jobs_data['active_jobs'];
$stmt_jobs->close();

// 4. Count New (Pending) Applicants for this employer's jobs
$stmt_apps = $conn->prepare("
    SELECT COUNT(a.id) AS pending_applicants 
    FROM applications a 
    JOIN jobs j ON a.job_id = j.id 
    WHERE j.employer_id = ? AND a.status = 'Pending'
");
$stmt_apps->bind_param("i", $user_id);
$stmt_apps->execute();
$apps_result = $stmt_apps->get_result();
$apps_data = $apps_result->fetch_assoc();
$pending_applicants_count = $apps_data['pending_applicants'];
$stmt_apps->close();

// 5. Count Unread Messages from Jobseekers
$stmt_msg = $conn->prepare("SELECT COUNT(*) AS unread FROM messages WHERE receiver_id = ? AND is_read = 0");
$stmt_msg->bind_param("i", $user_id);
$stmt_msg->execute();
$msg_result = $stmt_msg->get_result();
$msg_data = $msg_result->fetch_assoc();
$unread_messages = $msg_data['unread'];
$stmt_msg->close();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Employer Dashboard - WorkConnect</title>
    <link rel="stylesheet" href="../assets/css/style.css">
    <style>
        /* Ensuring the action boxes align perfectly side-by-side on desktop */
        .dashboard-actions {
            display: flex;
            gap: 20px;
            margin-top: 20px;
        }
        
        .action-box {
            flex: 1;
            background-color: white;
            padding: 30px;
            border-radius: 8px;
            box-shadow: 0 4px 6px rgba(0,0,0,0.05);
            border: 1px solid #e2e8f0;
            display: flex;
            flex-direction: column;
            justify-content: space-between;
        }
        
        .action-box h2 {
            color: #1e3a8a; /* Deep Navy Blue */
            margin-bottom: 10px;
        }
        
        .action-box p {
            color: #64748b;
            line-height: 1.5;
            margin-bottom: 20px;
            flex-grow: 1;
        }
        
        /* Employer Theme Colors for Stats */
        .stat-card.highlight-jobs {
            border-top: 4px solid #3498db; /* Primary Blue */
        }
        .stat-card.highlight-apps {
            border-top: 4px solid #1e3a8a; /* Deep Navy Blue */
        }
        .stat-card.highlight-messages {
            border-top: 4px solid #e74c3c; /* Alert Red */
        }

        /* Mobile responsiveness for the action boxes */
        @media (max-width: 768px) {
            .dashboard-actions {
                flex-direction: column;
            }
        }
    </style>
</head>
<body class="employer-body-bg" style="align-items: flex-start;"> 
    <?php include 'employer_navbar.php'; ?>

    <div class="dashboard-wrapper">
        <div class="dashboard-header">
            <h1 style="color: #1e3a8a;">Welcome, <?= htmlspecialchars($company_name) ?>!</h1>
            <p style="color: #64748b; margin-top: 5px;">Here is what is happening with your job postings today.</p>
        </div>

        <div class="stats-grid">
            <div class="stat-card highlight-jobs">
                <h3>Active Job Postings</h3>
                <div class="stat-number" style="color: #3498db;"><?= $active_jobs_count ?></div>
            </div>
            
            <div class="stat-card highlight-apps">
                <h3>New Applicants (Pending)</h3>
                <div class="stat-number" style="color: <?= ($pending_applicants_count > 0) ? '#1e3a8a' : '#64748b'; ?>;">
                    <?= $pending_applicants_count ?>
                </div>
            </div>

            <div class="stat-card highlight-messages">
                <h3>Unread Messages</h3>
                <div class="stat-number" style="color: <?= ($unread_messages > 0) ? '#e74c3c' : '#64748b'; ?>;">
                    <?= $unread_messages ?>
                </div>
            </div>
        </div>

        <div class="dashboard-actions">
            <div class="action-box">
                <div>
                    <h2>Post a New Job</h2>
                    <p>Create a new listing to attract top talent in Valenzuela City.</p>
                </div>
                <a href="create_job.php" class="btn-primary" style="text-align: center;">+ Create Listing</a>
            </div>

            <div class="action-box">
                <div>
                    <h2>Review Applicants</h2>
                    <p>Evaluate incoming resumes, update applicant statuses, and find your perfect match.</p>
                </div>
                <a href="employer_applicants.php" class="btn-primary" style="text-align: center;">View Candidates</a>
            </div>
            
            <div class="action-box">
                <div>
                    <h2>Company Profile</h2>
                    <p>Ensure your company details and logo are up to date to attract better candidates.</p>
                </div>
                <a href="company_profile.php" class="btn-secondary" style="text-align: center;">Edit Profile</a>
            </div>
        </div>  
    </div>

    <script src="../assets/js/navbar.js"></script>
</body>
</html>