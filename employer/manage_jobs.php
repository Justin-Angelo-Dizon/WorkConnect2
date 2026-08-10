<?php
// manage_jobs.php
session_start();
require_once '../includes/db_connect.php';

// Security Check
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'employer') {
    header("Location: employer_login.php");
    exit();
}

$employer_id = $_SESSION['user_id'];
$message = '';
$max_active_jobs = 10;

// HANDLE DELETE REQUEST
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['delete_job_id'])) {
    $job_id_to_delete = $_POST['delete_job_id'];
    $delete_stmt = $conn->prepare("DELETE FROM jobs WHERE id = ? AND employer_id = ?");
    $delete_stmt->bind_param("ii", $job_id_to_delete, $employer_id);
    
    if ($delete_stmt->execute()) {
        $message = "<div style='color: #27ae60; background: #d5f5e3; padding: 10px; border-radius: 5px; margin-bottom: 15px;'>Job deleted successfully.</div>";
    } else {
        $message = "<div style='color: #e74c3c; background: #fadbd8; padding: 10px; border-radius: 5px; margin-bottom: 15px;'>Error deleting job.</div>";
    }
    $delete_stmt->close();
}

// FETCH ACTIVE JOB COUNT (Baseline check)
$count_stmt = $conn->prepare("SELECT COUNT(*) FROM jobs WHERE employer_id = ? AND is_archived = 0");
$count_stmt->bind_param("i", $employer_id);
$count_stmt->execute();
$count_stmt->bind_result($current_active_jobs);
$count_stmt->fetch();
$count_stmt->close();

// HANDLE ARCHIVE / UNARCHIVE TOGGLE
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['toggle_archive_id'])) {
    $toggle_id = (int)$_POST['toggle_archive_id'];
    $current_status = (int)$_POST['current_archive_status'];
    
    if ($current_status === 1) {
        // They want to UNARCHIVE. Check if they have room first!
        if ($current_active_jobs >= $max_active_jobs) {
            $message = "<div style='color: #e74c3c; background: #fadbd8; padding: 10px; border-radius: 5px; margin-bottom: 15px;'><strong>Action Blocked:</strong> You cannot unarchive this job. You are already at the maximum limit of {$max_active_jobs} active postings.</div>";
        } else {
            // Safe to unarchive
            $stmt = $conn->prepare("UPDATE jobs SET is_archived = 0 WHERE id = ? AND employer_id = ?");
            $stmt->bind_param("ii", $toggle_id, $employer_id);
            $stmt->execute();
            $stmt->close();
            $current_active_jobs++; // Update tracker visually
            $message = "<div style='color: #27ae60; background: #d5f5e3; padding: 10px; border-radius: 5px; margin-bottom: 15px;'>Job is now Active and visible to candidates.</div>";
        }
    } else {
        // They want to ARCHIVE. (Always allowed)
        $stmt = $conn->prepare("UPDATE jobs SET is_archived = 1 WHERE id = ? AND employer_id = ?");
        $stmt->bind_param("ii", $toggle_id, $employer_id);
        $stmt->execute();
        $stmt->close();
        $current_active_jobs--; // Update tracker visually
        $message = "<div style='color: #2c3e50; background: #e2e8f0; padding: 10px; border-radius: 5px; margin-bottom: 15px;'>Job successfully archived. Space freed up!</div>";
    }
}

// Recalculate if limit is reached for the UI badge
$limit_reached = ($current_active_jobs >= $max_active_jobs);

// FETCH ALL JOBS FOR THIS EMPLOYER (Sorted with Active jobs at the top, then by date)
$stmt = $conn->prepare("
    SELECT id, title, type, location, is_archived, DATE_FORMAT(created_at, '%M %d, %Y') as posted_date 
    FROM jobs 
    WHERE employer_id = ? 
    ORDER BY is_archived ASC, created_at DESC
");
$stmt->bind_param("i", $employer_id);
$stmt->execute();
$result = $stmt->get_result();
$stmt->close();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manage Jobs - WorkConnect</title>
    <link rel="stylesheet" href="../assets/css/style.css">
    <style>
        .capacity-tracker {
            background-color: #f1f5f9;
            padding: 8px 15px;
            border-radius: 6px;
            font-size: 14px;
            color: #334155;
            font-weight: bold;
            margin-right: 15px;
            border: 1px solid #cbd5e1;
        }
        .capacity-warning {
            background-color: #fef2f2;
            color: #ef4444;
            border-color: #fecaca;
        }
        .btn-disabled {
            background-color: #94a3b8 !important;
            cursor: not-allowed;
            pointer-events: none;
        }
        .badge-active {
            background-color: #dcfce3;
            color: #16a34a;
            padding: 5px 10px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: bold;
        }
        .badge-archived {
            background-color: #f1f5f9;
            color: #64748b;
            padding: 5px 10px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: bold;
        }
        .row-archived {
            opacity: 0.75;
            background-color: #f8fafc;
        }
        .btn-toggle-archive {
            background-color: #f59e0b; /* Amber */
            color: white;
            border: none;
            padding: 5px 10px;
            border-radius: 4px;
            cursor: pointer;
            font-size: 12px;
            font-weight: bold;
        }
        .btn-toggle-unarchive {
            background-color: #10b981; /* Emerald */
            color: white;
            border: none;
            padding: 5px 10px;
            border-radius: 4px;
            cursor: pointer;
            font-size: 12px;
            font-weight: bold;
        }
    </style>
</head>
<body style="align-items: flex-start;" class="employer-body-bg">

    <?php include 'employer_navbar.php'; ?>

    <div class="table-container">
        <div class="auth-header" style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px; flex-wrap: wrap; gap: 15px;">
            <div style="text-align: left;">
                <h2>Manage Job Postings</h2>
                <p>View, edit, or archive your job listings.</p>
            </div>
            
            <div style="display: flex; align-items: center;">
                <div class="capacity-tracker <?= $limit_reached ? 'capacity-warning' : '' ?>">
                    Active Slots: <?= $current_active_jobs ?> / <?= $max_active_jobs ?>
                </div>
                
                <a href="create_job.php" class="btn-primary <?= $limit_reached ? 'btn-disabled' : '' ?>" style="width: auto; padding: 10px 20px; text-decoration: none;">
                    <?= $limit_reached ? 'Limit Reached' : '+ Post New Job' ?>
                </a>
            </div>
        </div>

        <?= $message ?> 
        
        <?php if ($result->num_rows > 0): ?>
            <div style="overflow-x: auto;">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>Job Title</th>
                            <th>Job Type</th>
                            <th>Location</th>
                            <th>Posted Date</th>
                            <th>Visibility</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php while ($job = $result->fetch_assoc()): ?>
                            <tr class="<?= $job['is_archived'] == 1 ? 'row-archived' : '' ?>">
                                <td style="font-weight: 600; color: #2c3e50;"><?= htmlspecialchars($job['title']) ?></td>
                                <td><?= htmlspecialchars($job['type']) ?></td>
                                <td><?= htmlspecialchars($job['location']) ?></td>
                                <td><?= $job['posted_date'] ?></td>
                                <td>
                                    <?php if ($job['is_archived'] == 0): ?>
                                        <span class="badge-active">🟢 Active</span>
                                    <?php else: ?>
                                        <span class="badge-archived">📦 Archived</span>
                                    <?php endif; ?>
                                </td>
                                <td class="action-buttons">
                                    <a href="edit_job.php?id=<?= $job['id'] ?>" class="btn-sm btn-edit">Edit</a>
                                    
                                    <form action="manage_jobs.php" method="POST" style="display: inline-block;">
                                        <input type="hidden" name="toggle_archive_id" value="<?= $job['id'] ?>">
                                        <input type="hidden" name="current_archive_status" value="<?= $job['is_archived'] ?>">
                                        <?php if ($job['is_archived'] == 0): ?>
                                            <button type="submit" class="btn-toggle-archive" title="Hide this job to free up a slot">Archive</button>
                                        <?php else: ?>
                                            <button type="submit" class="btn-toggle-unarchive" title="Make this job active again">Unarchive</button>
                                        <?php endif; ?>
                                    </form>

                                    <form action="manage_jobs.php" method="POST" class="delete-form" onsubmit="return confirm('Are you sure you want to completely delete this job? If you just want to hide it, click Archive instead.');" style="display: inline-block;">
                                        <input type="hidden" name="delete_job_id" value="<?= $job['id'] ?>">
                                        <button type="submit" class="btn-sm btn-delete">Delete</button>
                                    </form>
                                </td>
                            </tr>
                        <?php endwhile; ?>
                    </tbody>
                </table>
            </div>
        <?php else: ?>
            <div style="text-align: center; padding: 40px; background-color: #f9f9f9; border-radius: 8px; border: 1px dashed #ccc;">
                <p style="color: #7f8c8d; margin-bottom: 15px;">You haven't posted any jobs yet.</p>
                <a href="create_job.php" class="btn-primary" style="text-decoration: none; width: auto; display: inline-block;">Post Your First Job</a>
            </div>
        <?php endif; ?>
    </div>
    
    <script src="../assets/js/navbar.js"></script>
</body>
</html>