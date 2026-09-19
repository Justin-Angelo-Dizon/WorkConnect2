<?php
session_start();
require_once '../includes/db_connect.php';

// SECURITY CHECK
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    header("Location: admin_login.php");
    exit();
}

// HANDLE DELETE JOB ACTION
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'delete_job') {
    $job_id = intval($_POST['job_id']);
    
    $stmt = $conn->prepare("DELETE FROM jobs WHERE id = ?");
    $stmt->bind_param("i", $job_id);
    if ($stmt->execute()) {
        $_SESSION['flash_message'] = "<div class='alert alert-success'>Job posting successfully removed.</div>";
    } else {
        $_SESSION['flash_message'] = "<div class='alert alert-error'>Failed to remove job posting.</div>";
    }
    $stmt->close();
    header("Location: manage_jobs.php");
    exit();
}

// Fetch flash message
$message = '';
if (isset($_SESSION['flash_message'])) {
    $message = $_SESSION['flash_message'];
    unset($_SESSION['flash_message']);
}

// FETCH ALL JOBS WITH EMPLOYER DATA
$query = "
    SELECT j.id, j.title, j.type, j.is_archived, j.created_at, ep.company_name 
    FROM jobs j
    JOIN users u ON j.employer_id = u.id
    JOIN employer_profiles ep ON u.id = ep.user_id
    ORDER BY j.created_at DESC
";
$result = $conn->query($query);
$jobs = $result->fetch_all(MYSQLI_ASSOC);
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manage Jobs - Admin</title>
    <link rel="stylesheet" href="../assets/css/admin_style.css">
    <style>
        .data-table { width: 100%; border-collapse: collapse; background: white; border-radius: 8px; overflow: hidden; box-shadow: 0 4px 6px rgba(0,0,0,0.05); }
        .data-table th, .data-table td { padding: 15px; text-align: left; border-bottom: 1px solid #e2e8f0; }
        .data-table th { background-color: #f8fafc; color: #475569; font-weight: bold; text-transform: uppercase; font-size: 0.85rem; }
        .data-table tr:hover { background-color: #f1f5f9; }
        .btn-danger { background: #ef4444; color: white; padding: 6px 12px; border: none; border-radius: 4px; cursor: pointer; font-size: 0.85rem; font-weight: bold; }
        .btn-danger:hover { background: #dc2626; }
        .btn-view { background: #3b82f6; color: white; padding: 6px 12px; border-radius: 4px; text-decoration: none; font-size: 0.85rem; font-weight: bold; display: inline-block; margin-right: 5px; }
        .btn-view:hover { background: #2563eb; }
        .status-badge { padding: 4px 10px; border-radius: 12px; font-size: 0.8rem; font-weight: bold; }
        .status-active { background: #dcfce7; color: #166534; }
        .status-archived { background: #f1f5f9; color: #64748b; }
    </style>
</head>
<body>

<div class="admin-layout">
 <?php include 'admin_sidebar.php'; ?>

    <div class="admin-main">
        <div class="admin-topbar">
            <h1>System-generated job post</h1>
        </div>

        <?= $message ?>
        <p style="color: #64748b; margin-bottom: 20px;">Review all active and archived job postings across the WorkConnect platform.</p>

        <table class="data-table">
            <thead>
                <tr>
                    <th>Posted Date</th>
                    <th>Job Title</th>
                    <th>Company</th>
                    <th>Type</th>
                    <th>Status</th>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($jobs as $job): ?>
                    <tr>
                        <td style="color: #64748b; font-size: 0.9rem;"><?= date('M d, Y', strtotime($job['created_at'])) ?></td>
                        <td><strong><?= htmlspecialchars($job['title']) ?></strong></td>
                        <td><?= htmlspecialchars($job['company_name']) ?></td>
                        <td><?= htmlspecialchars($job['type']) ?></td>
                        <td>
                            <span class="status-badge <?= $job['is_archived'] ? 'status-archived' : 'status-active' ?>">
                                <?= $job['is_archived'] ? 'Archived' : 'Active' ?>
                            </span>
                        </td>
                        <td style="display: flex; gap: 5px;">
                            <a href="view_job.php?id=<?= $job['id'] ?>" class="btn-view">View</a>
                            
                            <form action="manage_jobs.php" method="POST" onsubmit="return confirm('DELETE JOB: Are you sure you want to permanently remove this posting?');" style="margin: 0;">
                                <input type="hidden" name="job_id" value="<?= $job['id'] ?>">
                                <input type="hidden" name="action" value="delete_job">
                                <button type="submit" class="btn-danger">Delete</button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

</body>
</html>