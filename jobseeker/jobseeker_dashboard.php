<?php
session_start();

require_once '../includes/db_connect.php';

// SECURITY CHECK: If the user is not logged in as a jobseeker, kick them back to the login page
if (!isset($_SESSION['jobseeker_id']) || $_SESSION['role'] !== 'jobseeker') {
    header("Location: jobseeker_login.php");
    exit();
}

$jobseeker_id = $_SESSION['jobseeker_id'];

// 1. Grab the name dynamically from the active session
$jobseeker_name = $_SESSION['jobseeker_name'] ?? 'Applicant';

// ---------------------------------------------------------
// LIVE WARNING & BAN STATUS CHECK
// ---------------------------------------------------------
$stmt_status = $conn->prepare("SELECT account_status, warning_message FROM users WHERE id = ?");
$stmt_status->bind_param("i", $jobseeker_id);
$stmt_status->execute();
$status_result = $stmt_status->get_result();
$user_data = $status_result->fetch_assoc();
$live_status = $user_data['account_status'] ?? 'active';
$warning_msg = $user_data['warning_message'] ?? '';
$stmt_status->close();

// If they are banned while logged in, log them out immediately
if ($live_status === 'banned') {
    session_destroy();
    header("Location: jobseeker_login.php");
    exit();
}

// ---------------------------------------------------------
// FETCH REAL DASHBOARD METRICS
// ---------------------------------------------------------

// 1. Count Applications Sent
$app_stmt = $conn->prepare("SELECT COUNT(*) FROM applications WHERE jobseeker_id = ?");
$app_stmt->bind_param("i", $jobseeker_id);
$app_stmt->execute();
$app_stmt->bind_result($applications_sent);
$app_stmt->fetch();
$app_stmt->close();

// 2. Count Unread Messages
$msg_stmt = $conn->prepare("SELECT COUNT(*) FROM messages WHERE receiver_id = ? AND is_read = 0");
$msg_stmt->bind_param("i", $jobseeker_id);
$msg_stmt->execute();
$msg_stmt->bind_result($new_messages);
$msg_stmt->fetch();
$msg_stmt->close();

// 3. Calculate Profile Completeness (Now includes preferred_industry)
$prof_stmt = $conn->prepare("SELECT education, experience, skills, preferred_industry, cv_path FROM jobseeker_profiles WHERE user_id = ?");
$prof_stmt->bind_param("i", $jobseeker_id);
$prof_stmt->execute();
$prof_result = $prof_stmt->get_result();

$completeness_percentage = 0; 
$has_industry = false; // Flag to trigger the warning banner

if ($prof_row = $prof_result->fetch_assoc()) {
    $total_fields = 5; // Edu, Exp, Skills, Industry, CV 
    $filled_fields = 0;
    
    if (!empty($prof_row['education'])) $filled_fields++;
    if (!empty($prof_row['experience'])) $filled_fields++;
    if (!empty($prof_row['skills'])) $filled_fields++;
    if (!empty($prof_row['cv_path'])) $filled_fields++;
    if (!empty($prof_row['preferred_industry'])) {
        $filled_fields++;
        $has_industry = true;
    }
    
    $completeness_percentage = round(($filled_fields / $total_fields) * 100);
}
$prof_stmt->close();

$profile_completeness = $completeness_percentage . "%";
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Jobseeker Dashboard - WorkConnect</title>
    <link rel="stylesheet" href="../assets/css/jobseeker_style.css">
</head>
<body class="jobseeker-body-bg">

    <?php include 'jobseeker_navbar.php'; ?>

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
            <h1 class="page-title">Welcome back, <?php echo htmlspecialchars($jobseeker_name); ?>!</h1>
            <p class="page-subtitle">Ready to take the next step in your career in Valenzuela City?</p>
        </div>

        <?php if (!$has_industry): ?>
            <div class="notice-banner">
                <span class="icon"><svg viewBox="0 0 24 24"><path d="M12 9v4"/><path d="M12 17h.01"/><path d="M10.3 3.9 2.5 17.5A1.5 1.5 0 0 0 3.8 20h16.4a1.5 1.5 0 0 0 1.3-2.5L13.7 3.9a1.5 1.5 0 0 0-2.6 0Z"/></svg></span>
                <span>
                    <strong>Missing Job Preferences:</strong>
                    You are currently missing out on targeted job alerts! Please
                    <a href="profile_setup.php">update your profile</a>
                    and select a Preferred Industry to receive emails.
                </span>
            </div>
        <?php endif; ?>

        <div class="stats-grid">
            <div class="stat-card stat-card-primary highlight-apps">
                <div class="stat-top-row">
                    <span class="stat-icon">
                        <svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                            <rect x="5" y="3" width="14" height="18" rx="2"/>
                            <path d="m9 12 2 2 4-4"/>
                        </svg>
                    </span>
                </div>
                <div class="stat-body">
                    <h3>Applications Sent</h3>
                    <div class="stat-number"><?php echo $applications_sent; ?></div>
                </div>
            </div>

            <div class="stat-card highlight-profile">
                <div class="stat-top-row">
                    <span class="stat-icon">
                        <svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                            <circle cx="12" cy="8" r="4"/>
                            <path d="M4 21c1.5-4.5 5-6.5 8-6.5s6.5 2 8 6.5"/>
                        </svg>
                    </span>
                    <?php if ($completeness_percentage >= 100): ?>
                        <span class="stat-badge">Complete</span>
                    <?php endif; ?>
                </div>
                <div class="stat-body">
                    <h3>Profile Completeness</h3>
                    <div class="stat-number"><?php echo $profile_completeness; ?></div>
                </div>
            </div>

            <div class="stat-card highlight-messages">
                <div class="stat-top-row">
                    <span class="stat-icon">
                        <svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                            <rect x="3" y="5" width="18" height="14" rx="2"/>
                            <path d="m3 7 9 6 9-6"/>
                        </svg>
                    </span>
                    <?php if ($new_messages > 0): ?>
                        <span class="stat-badge">New</span>
                    <?php endif; ?>
                </div>
                <div class="stat-body">
                    <h3>Unread Messages</h3>
                    <div class="stat-number"><?php echo $new_messages; ?></div>
                </div>
            </div>
        </div>

        <div class="dashboard-actions">
            <div class="action-box">
                <div>
                    <span class="action-box-icon">
                        <svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="#000000" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                            <circle cx="11" cy="11" r="7"/>
                            <path d="m21 21-4.3-4.3"/>
                        </svg>
                    </span>
                    <h2>Find Your Match</h2>
                    <p>Browse the latest job openings matching your skill set in Valenzuela City.</p>
                </div>
                <a href="job_catalog.php" class="btn-jobseeker">Search Jobs</a>
            </div>

            <div class="action-box compass">
                <div>
                    <span class="action-box-icon">
                        <svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="#000000" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                            <circle cx="12" cy="12" r="9"/>
                            <polygon points="14.5 9.5 12.8 12.8 9.5 14.5 11.2 11.2 14.5 9.5"/>
                        </svg>
                    </span>
                    <h2>Career Compass</h2>
                    <p>View your personalized career trajectory and see what skills you need to level up.</p>
                </div>
                <a href="career_compass.php" class="btn-jobseeker">View Trajectory</a>
            </div>

            <div class="action-box">
                <div>
                    <span class="action-box-icon">
                        <svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="#000000" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                            <circle cx="12" cy="8" r="4"/>
                            <path d="M4 21c1.5-4.5 5-6.5 8-6.5s6.5 2 8 6.5"/>
                        </svg>
                    </span>
                    <h2>Update Profile</h2>
                    <p>Keep your digital resume and skills updated to improve your match scores.</p>
                </div>
                <a href="profile_setup.php" class="btn-jobseeker-outline">Edit Profile</a>
            </div>
        </div>
    </div>

    <script src="../assets/js/jobseeker_sidebar.js"></script>
</body>
</html>