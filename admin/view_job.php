<?php
session_start();
require_once '../includes/db_connect.php';

// SECURITY CHECK
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    header("Location: admin_login.php");
    exit();
}

$job_id = $_GET['id'] ?? 0;

// FETCH JOB DATA
$stmt = $conn->prepare("SELECT jobs.*, users.email, employer_profiles.company_name 
                        FROM jobs 
                        JOIN users ON jobs.employer_id = users.id 
                        JOIN employer_profiles ON users.id = employer_profiles.user_id 
                        WHERE jobs.id = ?");
$stmt->bind_param("i", $job_id);
$stmt->execute();
$job = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$job) {
    die("Job not found or has been deleted.");
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>View Job - Admin</title>
    <link rel="stylesheet" href="../assets/css/admin_style.css">
    <style>
        .job-card { background: white; padding: 30px; border-radius: 8px; box-shadow: 0 4px 6px rgba(0,0,0,0.05); max-width: 800px; margin-top: 20px; }
        .job-title { font-size: 1.8rem; color: #0f172a; margin-bottom: 5px; margin-top: 0; }
        .company-name { font-size: 1.2rem; color: #3b82f6; margin-bottom: 20px; font-weight: bold; }
        .meta-tags { display: flex; gap: 15px; margin-bottom: 25px; flex-wrap: wrap; }
        .tag { background: #f1f5f9; padding: 6px 12px; border-radius: 6px; font-size: 0.9rem; color: #475569; border: 1px solid #e2e8f0; font-weight: bold; }
        .section-title { font-size: 1.1rem; color: #0f172a; border-bottom: 2px solid #e2e8f0; padding-bottom: 8px; margin-top: 30px; margin-bottom: 15px; }
        .job-text { line-height: 1.6; color: #334155; font-size: 1rem; }
    </style>
</head>
<body>

<div class="admin-layout">
   <?php include 'admin_sidebar.php'; ?>

    <div class="admin-main">
        <div class="admin-topbar">
            <h1>Job Details Review</h1>
            <a href="manage_jobs.php" style="color: #64748b; text-decoration: none; font-weight: bold;">&larr; Back to Jobs</a>
        </div>

        <div class="job-card">
            <h1 class="job-title"><?= htmlspecialchars($job['title']) ?></h1>
            <div class="company-name"><?= htmlspecialchars($job['company_name']) ?></div>

            <div class="meta-tags">
                <span class="tag">📍 <?= htmlspecialchars($job['location']) ?></span>
                <span class="tag">💼 <?= htmlspecialchars($job['type']) ?></span>
                <span class="tag">💰 <?= htmlspecialchars($job['salary']) ?></span>
                <span class="tag">📅 Posted: <?= date('M d, Y', strtotime($job['created_at'])) ?></span>
                <span class="tag">
                    <?= $job['is_archived'] ? '🛑 ARCHIVED' : '🟢 ACTIVE' ?>
                </span>
            </div>

            <h3 class="section-title">Job Description</h3>
            <div class="job-text">
                <?= nl2br(htmlspecialchars($job['description'])) ?>
            </div>

            <h3 class="section-title">Requirements / Skills</h3>
            <div class="job-text" style="background: #f8fafc; padding: 15px; border-radius: 6px; border: 1px dashed #cbd5e1;">
                <?= htmlspecialchars($job['requirements']) ?>
            </div>

            <div style="margin-top: 40px; border-top: 1px solid #e2e8f0; padding-top: 20px;">
                <form action="manage_jobs.php" method="POST" onsubmit="return confirm('DELETE JOB: Are you sure you want to permanently remove this posting?');">
                    <input type="hidden" name="job_id" value="<?= $job['id'] ?>">
                    <input type="hidden" name="action" value="delete_job">
                    <button type="submit" style="background: #ef4444; color: white; border: none; padding: 10px 20px; border-radius: 6px; font-weight: bold; cursor: pointer;">
                        ⚠️ Delete this Job Posting
                    </button>
                </form>
            </div>
        </div>
    </div>
</div>

</body>
</html>