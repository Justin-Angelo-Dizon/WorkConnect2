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

// 2. LIVE STATUS CHECK: Fetch account status and warning message
$stmt_status = $conn->prepare("SELECT account_status, warning_message FROM users WHERE id = ?");
$stmt_status->bind_param("i", $user_id);
$stmt_status->execute();
$status_result = $stmt_status->get_result();
$user_data = $status_result->fetch_assoc();
$live_status = $user_data['account_status'] ?? 'active';
$warning_msg = $user_data['warning_message'] ?? '';
$stmt_status->close();

// If they are banned while logged in, log them out immediately
if ($live_status === 'banned') {
    session_destroy();
    header("Location: employer_login.php");
    exit();
}

// 3. Fetch the Company Name
$stmt_profile = $conn->prepare("SELECT company_name FROM employer_profiles WHERE user_id = ?");
$stmt_profile->bind_param("i", $user_id);
$stmt_profile->execute();
$profile_result = $stmt_profile->get_result();
$profile = $profile_result->fetch_assoc();
$company_name = $profile['company_name'] ?? 'Employer'; // Fallback if name is missing
$stmt_profile->close();

// 4. Count Active Jobs for this specific employer
$stmt_jobs = $conn->prepare("SELECT COUNT(*) AS active_jobs FROM jobs WHERE employer_id = ? AND status = 'active'");
$stmt_jobs->bind_param("i", $user_id);
$stmt_jobs->execute();
$jobs_result = $stmt_jobs->get_result();
$jobs_data = $jobs_result->fetch_assoc();
$active_jobs_count = $jobs_data['active_jobs'];
$stmt_jobs->close();

// 5. Count New (Pending) Applicants for this employer's jobs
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

// 6. Count Unread Messages from Jobseekers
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
    <link rel="stylesheet" href="../assets/css/employer_style.css">
</head>
<body class="employer-body-bg">
    <?php include 'employer_navbar.php'; ?>

    <div class="dashboard-wrapper">
        
        <!-- ACCOUNT WARNING BANNER (Polished Dashboard Card UI) -->
        <?php if ($live_status === 'warned'): ?>
            <div style="margin-bottom: 25px; box-sizing: border-box; width: 100%;">
                <div style="background: linear-gradient(to right, #fef2f2, #fff5f5); border: 1px solid #fecaca; border-left: 6px solid #ef4444; border-radius: 8px; padding: 15px 20px; display: flex; align-items: center; gap: 15px; box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.05);">
                    <div style="background: #fee2e2; padding: 10px; border-radius: 50%; display: flex; align-items: center; justify-content: center; flex-shrink: 0;">
                        <svg style="width: 24px; height: 24px; color: #dc2626;" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
                            <path d="M10.29 3.86L1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"></path>
                            <line x1="12" y1="9" x2="12" y2="13"></line><line x1="12" y1="17" x2="12.01" y2="17"></line>
                        </svg>
                    </div>
                    <div style="text-align: left;">
                        <strong style="color: #991b1b; display: block; font-size: 1rem; margin-bottom: 3px; letter-spacing: 0.5px;">ACCOUNT WARNING</strong>
                        <span style="color: #7f1d1d; font-size: 0.95rem; line-height: 1.4; display: block;"><?= htmlspecialchars($warning_msg) ?></span>
                    </div>
                </div>
            </div>
        <?php endif; ?>

        <div class="dashboard-header">
            <h1 class="page-title">Welcome, <?= htmlspecialchars($company_name) ?>!</h1>
            <p class="page-subtitle">Here is what is happening with your job postings today.</p>
        </div>

        <div class="stats-grid">
            <div class="stat-card stat-card-primary highlight-jobs">
                <div class="stat-top-row">
                    <span class="stat-icon">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M14 3v4a1 1 0 0 0 1 1h4"/><path d="M17 21H7a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h7l5 5v11a2 2 0 0 1-2 2Z"/><path d="M9 13h6"/><path d="M9 17h4"/></svg>
                    </span>
                </div>
                <div class="stat-body">
                    <span class="stat-label">Active Job Postings</span>
                    <div class="stat-number"><?= $active_jobs_count ?></div>
                </div>
            </div>

            <div class="stat-card highlight-apps">
                <div class="stat-top-row">
                    <span class="stat-icon">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M22 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></svg>
                    </span>
                    <?php if ($pending_applicants_count > 0): ?>
                        <span class="stat-badge">Needs review</span>
                    <?php endif; ?>
                </div>
                <div class="stat-body">
                    <span class="stat-label">New Applicants (Pending)</span>
                    <div class="stat-number"><?= $pending_applicants_count ?></div>
                </div>
            </div>

            <div class="stat-card highlight-messages">
                <div class="stat-top-row">
                    <span class="stat-icon">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="5" width="18" height="14" rx="2"/><path d="m3 7 9 6 9-6"/></svg>
                    </span>
                    <?php if ($unread_messages > 0): ?>
                        <span class="stat-badge">New</span>
                    <?php endif; ?>
                </div>
                <div class="stat-body">
                    <span class="stat-label">Unread Messages</span>
                    <div class="stat-number"><?= $unread_messages ?></div>
                </div>
            </div>
        </div>

        <div class="dashboard-actions">
            <div class="action-box">
                <div>
                    <span class="action-box-icon">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 5v14M5 12h14"/></svg>
                    </span>
                    <h2>Post a New Job</h2>
                    <p>Create a new listing to attract top talent in Valenzuela City.</p>
                </div>
                <a href="create_job.php" class="btn-primary">+ Create Listing</a>
            </div>

            <div class="action-box">
                <div>
                    <span class="action-box-icon">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M22 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></svg>
                    </span>
                    <h2>Review Applicants</h2>
                    <p>Evaluate incoming resumes, update applicant statuses, and find your perfect match.</p>
                </div>
                <a href="employer_applicants.php" class="btn-primary">View Candidates</a>
            </div>
            
            <div class="action-box">
                <div>
                    <span class="action-box-icon">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="4" width="18" height="16" rx="2"/><path d="M3 10h18"/><path d="M8 4v6"/></svg>
                    </span>
                    <h2>Company Profile</h2>
                    <p>Ensure your company details and logo are up to date to attract better candidates.</p>
                </div>
                <a href="company_profile.php" class="btn-secondary">Edit Profile</a>
            </div>
        </div>  
    </div>

    <script src="../assets/js/employer_sidebar.js"></script>
</body>
</html>