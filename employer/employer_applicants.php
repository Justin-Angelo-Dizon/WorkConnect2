<?php
session_start();
require_once '../includes/db_connect.php';

// SECURITY CHECK
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'employer') {
    header("Location: employer_login.php");
    exit();
}

$employer_id = $_SESSION['user_id']; 

// Fetch all applications using strict subqueries with LIMIT 1 to prevent any duplicate rows
$sql = "SELECT applications.id as app_id, applications.cover_letter, applications.status, applications.applied_at,
               jobs.title as job_title, 
               users.first_name, users.last_name, users.email,
               (SELECT profile_picture FROM jobseeker_profiles WHERE user_id = users.id LIMIT 1) as profile_picture,
               (SELECT employment_status FROM jobseeker_profiles WHERE user_id = users.id LIMIT 1) as employment_status
        FROM applications
        JOIN jobs ON applications.job_id = jobs.id
        JOIN users ON applications.jobseeker_id = users.id
        WHERE jobs.employer_id = ?
        GROUP BY applications.id 
        ORDER BY applications.applied_at DESC";

$stmt = $conn->prepare($sql);
$stmt->bind_param("i", $employer_id);
$stmt->execute();
$applicants = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="stylesheet" href="../assets/css/style.css">
    <title>Applicant Tracker - WorkConnect</title>
    <style>
        .employment-badge {
            display: inline-block;
            padding: 3px 8px;
            border-radius: 12px;
            font-size: 11px;
            font-weight: bold;
            margin-left: 8px;
            vertical-align: middle;
        }
        .emp-fulltime { background-color: #dcfce3; color: #16a34a; border: 1px solid #16a34a; }
        .emp-parttime { background-color: #fef9c3; color: #ca8a04; border: 1px solid #ca8a04; }
        
        /* Dedicated status color for "Hired" applications */
        .status-hired {
            background-color: #dcfce3;
            color: #16a34a;
        }
    </style>
</head>
<body class="employer-body-bg">
    
    <?php include 'employer_navbar.php'; ?>

    <div class="dashboard-wrapper">
        <div class="dashboard-header">
            <h2>Applicant Tracker</h2>
            <p>Review the jobseekers who have applied to your postings.</p>
        </div>

        <div class="applicants-list">
            <?php if (count($applicants) > 0): ?>
                <?php foreach ($applicants as $app): ?>
                    <?php 
                        // Dynamically pick the right color badge based on their application status
                        $status_lower = strtolower($app['status']);
                        $badge_class = 'status-pending'; // Default orange
                        if ($status_lower == 'under review' || $status_lower == 'review') $badge_class = 'status-review'; // Blue
                        if ($status_lower == 'shortlisted') $badge_class = 'status-shortlisted'; // Purple
                        if ($status_lower == 'hired') $badge_class = 'status-hired'; // Green
                        if ($status_lower == 'rejected') $badge_class = 'status-rejected'; // Red
                        
                        // Set up the profile picture or default avatar
                        $default_avatar = "https://ui-avatars.com/api/?name=" . urlencode($app['first_name'] . ' ' . $app['last_name']) . "&background=random";
                        $display_pic = !empty($app['profile_picture']) ? htmlspecialchars($app['profile_picture']) : $default_avatar;
                    ?>
                    <div class="applicant-card">
                        
                        <div class="applicant-card-header" style="display: flex; align-items: center; gap: 15px; margin-bottom: 15px;">
                            <img src="<?= $display_pic ?>" alt="Applicant Photo" style="width: 60px; height: 60px; border-radius: 50%; object-fit: cover; border: 2px solid #008080;">
                            <div>
                                <h3 class="applicant-name" style="margin: 0; display: flex; align-items: center; flex-wrap: wrap; gap: 5px;">
                                    <?= htmlspecialchars($app['first_name'] . ' ' . $app['last_name']); ?>
                                    
                                    <?php if ($app['employment_status'] === 'Employed (Full-Time)'): ?>
                                        <span class="employment-badge emp-fulltime">Hired Elsewhere (Full-Time)</span>
                                    <?php elseif ($app['employment_status'] === 'Employed (Part-Time/Contract)'): ?>
                                        <span class="employment-badge emp-parttime">Employed (Part-Time)</span>
                                    <?php endif; ?>
                                </h3>
                                <div class="job-applied" style="margin-top: 5px;">Applied for: <strong><?= htmlspecialchars($app['job_title']); ?></strong></div>
                            </div>
                        </div>
                        
                        <div class="applicant-meta">
                            <span>📧 <?= htmlspecialchars($app['email']); ?></span>
                            <span>📅 <?= date('M d, Y', strtotime($app['applied_at'])); ?></span>
                        </div>
                        
                        <h4 style="margin: 15px 0 5px 0; color: #475569; font-size: 0.9rem;">Cover Letter Preview:</h4>
                        <div class="cover-letter-preview">
                            "<?php 
                            // Show only the first 150 characters of the cover letter
                            $preview = substr($app['cover_letter'], 0, 150);
                            echo htmlspecialchars($preview) . (strlen($app['cover_letter']) > 150 ? '...' : ''); 
                            ?>"
                        </div>

                        <div class="action-footer">
                            <div class="status-container">
                                <strong>Status:</strong> 
                                <span class="status-badge <?= $badge_class ?>"><?= ucfirst(htmlspecialchars($app['status'])); ?></span>
                            </div>
                            <a href="applicant_details.php?id=<?= $app['app_id']; ?>" class="btn-primary" style="width: auto; padding: 10px 20px;">
                                View Full Details &rarr;
                            </a>
                        </div>
                    </div>
                <?php endforeach; ?>
            <?php else: ?>
                <div style="background: white; padding: 40px; text-align: center; border-radius: 8px; box-shadow: 0 4px 6px rgba(0,0,0,0.05); border: 1px solid #e2e8f0;">
                    <h3 style="color: #475569;">No applicants yet.</h3>
                    <p style="color: #94a3b8;">Once jobseekers apply to your postings, they will appear here.</p>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <script src="../assets/js/navbar.js"></script>
</body>
</html>