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
            color: var(--jobseeker-primary, #0d9488);
            margin-bottom: 10px;
        }
        
        .action-box p {
            color: #64748b;
            line-height: 1.5;
            margin-bottom: 20px;
            flex-grow: 1;
        }
        
        /* Highlight colors for the stats */
        .stat-card.highlight-messages {
            border-top: 4px solid #ef4444; /* Red for unread messages */
        }
        .stat-card.highlight-profile {
            border-top: 4px solid #f59e0b; /* Orange/Yellow for profile */
        }
        .stat-card.highlight-apps {
            border-top: 4px solid var(--jobseeker-primary, #0d9488); /* Teal for apps */
        }

        /* Mobile responsiveness for the action boxes */
        @media (max-width: 768px) {
            .dashboard-actions {
                flex-direction: column;
            }
        }
    </style>
</head>
<body class="jobseeker-body-bg">

    <?php include 'jobseeker_navbar.php'; ?>

    <div class="dashboard-wrapper">
        <div class="dashboard-header">
            <h1 style="color: var(--jobseeker-primary, #0d9488);">Welcome back, <?php echo htmlspecialchars($jobseeker_name); ?>!</h1>
            <p style="color: #64748b;">Ready to take the next step in your career in Valenzuela City?</p>
        </div>

        <?php if (!$has_industry): ?>
            <div style="background-color: #fef3c7; color: #92400e; padding: 15px; border-radius: 8px; margin-bottom: 25px; border-left: 4px solid #f59e0b; box-shadow: 0 2px 4px rgba(0,0,0,0.05);">
                <strong style="font-size: 1.05rem;">⚠️ Missing Job Preferences:</strong> 
                You are currently missing out on targeted job alerts! Please 
                <a href="profile_setup.php" style="color: #b45309; text-decoration: underline; font-weight: bold;">update your profile</a> 
                and select a Preferred Industry to receive emails.
            </div>
        <?php endif; ?>

        <div class="stats-grid">
            <div class="stat-card highlight-apps">
                <h3>Applications Sent</h3>
                <div class="stat-number" style="color: var(--jobseeker-primary, #0d9488);">
                    <?php echo $applications_sent; ?>
                </div>
            </div>
            
            <div class="stat-card highlight-profile">
                <h3>Profile Completeness</h3>
                <div class="stat-number" style="color: #f59e0b;">
                    <?php echo $profile_completeness; ?>
                </div>
            </div>
            
            <div class="stat-card highlight-messages">
                <h3>Unread Messages</h3>
                <div class="stat-number" style="color: <?php echo ($new_messages > 0) ? '#ef4444' : '#64748b'; ?>;">
                    <?php echo $new_messages; ?>
                </div>
            </div>
        </div>

        <div class="dashboard-actions">
            <div class="action-box">
                <div>
                    <h2>Find Your Match</h2>
                    <p>Browse the latest job openings matching your skill set in Valenzuela City.</p>
                </div>
                <a href="job_catalog.php" class="btn-jobseeker" style="text-align: center;">Search Jobs</a>
            </div>

            <div class="action-box">
                <div>
                    <h2>Career Compass</h2>
                    <p>View your personalized career trajectory and see what skills you need to level up.</p>
                </div>
                <a href="career_compass.php" class="btn-jobseeker" style="text-align: center;">View Trajectory</a>
            </div>
            
            <div class="action-box">
                <div>
                    <h2>Update Profile</h2>
                    <p>Keep your digital resume and skills updated to improve your match scores.</p>
                </div>
                <a href="profile_setup.php" class="btn-jobseeker" style="text-align: center; background-color: #f8fafc; color: var(--jobseeker-primary, #0d9488); border: 2px solid var(--jobseeker-primary, #0d9488);">Edit Profile</a>
            </div>
        </div>
    </div>

    <script src="../assets/js/navbar.js"></script>
</body>
</html>