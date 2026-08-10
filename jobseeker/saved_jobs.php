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
        <div class="dashboard-header" style="margin-bottom: 30px;">
            <h1 style="color: var(--jobseeker-primary, #1e3a8a);">Saved Jobs</h1>
            <p style="color: #64748b;">Jobs you have bookmarked for later.</p>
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
                            <a href="job_details.php?id=<?= $job['id'] ?>" class="btn-jobseeker" style="text-decoration: none; padding: 10px 20px; text-align: center;">View Job</a>
                            
                            <form method="POST" action="saved_jobs.php" class="unsave-form">
                                <input type="hidden" name="job_id" value="<?= $job['id'] ?>">
                                <button type="submit" name="unsave_job" class="btn-remove-saved">❌ Remove</button>
                            </form>
                        </div>
                    </div>
                <?php endforeach; ?>
            <?php else: ?>
                <div class="no-results-card">
                    <h3>You haven't saved any jobs yet.</h3>
                    <p>Click the heart icon on any job in the catalog to save it here.</p>
                    <a href="job_catalog.php" class="btn-jobseeker" style="display: inline-block; text-decoration: none; margin-top: 15px;">Go to Job Catalog</a>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <script src="../assets/js/navbar.js"></script>
</body>
</html>