<?php
session_start();
require_once '../includes/db_connect.php';

// SECURITY CHECK
if (!isset($_SESSION['jobseeker_id']) || $_SESSION['role'] !== 'jobseeker') {
    header("Location: jobseeker_login.php");
    exit();
}

$jobseeker_id = $_SESSION['jobseeker_id'];

// HANDLE UNSAVE ACTION FROM THIS PAGE
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['unsave_job'])) {
    $target_job_id = intval($_POST['job_id']);
    
    $del_stmt = $conn->prepare("DELETE FROM saved_jobs WHERE jobseeker_id = ? AND job_id = ?");
    $del_stmt->bind_param("ii", $jobseeker_id, $target_job_id);
    $del_stmt->execute();
    
    // Refresh page
    header("Location: saved_jobs.php");
    exit();
}

// FETCH REAL SAVED JOBS
$sql = "SELECT j.*, COALESCE(ep.company_name, 'Company Name Not Set') AS company_name, sj.saved_at
        FROM saved_jobs sj
        JOIN jobs j ON sj.job_id = j.id
        LEFT JOIN employer_profiles ep ON j.employer_id = ep.user_id
        WHERE sj.jobseeker_id = ?
        ORDER BY sj.saved_at DESC";

$stmt = $conn->prepare($sql);
$stmt->bind_param("i", $jobseeker_id);
$stmt->execute();
$saved_jobs = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Saved Jobs - WorkConnect</title>
    <link rel="stylesheet" href="../assets/css/jobseeker_style.css">
</head>
<body class="jobseeker-body-bg">

    <?php include 'jobseeker_navbar.php'; ?>

    <div class="dashboard-wrapper">
        <div class="dashboard-header">
            <h1 class="page-title">Saved Jobs</h1>
            <p class="page-subtitle">Jobs you have bookmarked for later.</p>
        </div>

        <div class="saved-jobs-container">
            <?php if (count($saved_jobs) > 0): ?>
                <?php foreach ($saved_jobs as $job): ?>
                    <div class="saved-card">
                        <div class="job-info">
                            <h3><?= htmlspecialchars($job['title']) ?></h3>
                            <p><strong><?= htmlspecialchars($job['company_name']) ?></strong> • <?= htmlspecialchars($job['location']) ?></p>
                            <p class="saved-date">Saved on <?= date('M d, Y', strtotime($job['saved_at'])) ?></p>
                        </div>
                        
                        <div class="saved-actions">
                            <a href="job_details.php?id=<?= $job['id'] ?>" class="btn-secondary">View Job</a>
                            
                            <form method="POST" action="saved_jobs.php" class="unsave-form">
                                <input type="hidden" name="job_id" value="<?= $job['id'] ?>">
                                <button type="submit" name="unsave_job" class="btn-remove-saved">
                                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M18 6 6 18"/><path d="m6 6 12 12"/></svg>
                                    Remove
                                </button>
                            </form>
                        </div>
                    </div>
                <?php endforeach; ?>
            <?php else: ?>
                <div class="empty-state">
                    <span class="empty-state-icon"><svg viewBox="0 0 24 24"><path d="M6 3h12v18l-6-4-6 4V3z"/></svg></span>
                    <h3>You haven't saved any jobs yet.</h3>
                    <p>Tap the save button on any job in the catalog to bookmark it here for later.</p>
                    <a href="job_catalog.php" class="btn-jobseeker">Go to Job Catalog</a>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <script src="../assets/js/jobseeker_sidebar.js"></script>
</body>
</html>