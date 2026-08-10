<?php
// admin_dashboard.php
session_start();
require_once '../includes/db_connect.php';

// SECURITY CHECK: Kick out anyone who isn't an admin
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    header("Location: admin_login.php");
    exit();
}

// 1. FETCH EXECUTIVE SUMMARY METRICS
// Total Jobseekers
$res_jobseekers = $conn->query("SELECT COUNT(*) AS total FROM users WHERE role = 'jobseeker'");
$total_jobseekers = $res_jobseekers->fetch_assoc()['total'];

// Total Employers
$res_employers = $conn->query("SELECT COUNT(*) AS total FROM users WHERE role = 'employer'");
$total_employers = $res_employers->fetch_assoc()['total'];

// Pending Employer Verifications
$res_pending_emp = $conn->query("SELECT COUNT(*) AS total FROM users WHERE role = 'employer' AND is_verified = 0");
$pending_employers = $res_pending_emp->fetch_assoc()['total'];

// Active Jobs
$res_jobs = $conn->query("SELECT COUNT(*) AS total FROM jobs WHERE is_archived = 0");
$active_jobs = $res_jobs->fetch_assoc()['total'];

// Pending Reports & Appeals
$res_reports = $conn->query("SELECT COUNT(*) AS total FROM reports WHERE status = 'Pending'");
$pending_reports = $res_reports ? $res_reports->fetch_assoc()['total'] : 0; 

// 2. FETCH LATEST PENDING REPORTS FOR THE MINI-TABLE
$recent_reports_query = "
    SELECT r.id, r.reported_type, r.created_at, u.first_name, u.last_name 
    FROM reports r
    JOIN users u ON r.reporter_id = u.id
    WHERE r.status = 'Pending'
    ORDER BY r.created_at DESC
    LIMIT 5
";
$recent_reports_result = $conn->query($recent_reports_query);
$recent_reports = $recent_reports_result ? $recent_reports_result->fetch_all(MYSQLI_ASSOC) : [];
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Dashboard - WorkConnect</title>
    <link rel="stylesheet" href="../assets/css/admin_style.css">
    <style>
        .dashboard-grid { display: grid; grid-template-columns: 2fr 1fr; gap: 20px; margin-top: 30px; }
        
        .status-panel, .recent-panel { background: white; padding: 25px; border-radius: 8px; box-shadow: 0 4px 6px rgba(0,0,0,0.05); }
        .status-panel h3, .recent-panel h3 { margin-top: 0; color: #0f172a; border-bottom: 2px solid #f1f5f9; padding-bottom: 10px; margin-bottom: 20px; }
        
        .alert-item { padding: 15px; border-radius: 6px; margin-bottom: 15px; border-left: 4px solid; display: flex; justify-content: space-between; align-items: center; }
        .alert-warning { background: #fffbeb; border-color: #f59e0b; color: #b45309; }
        .alert-danger { background: #fef2f2; border-color: #ef4444; color: #b91c1c; }
        .alert-success { background: #f0fdf4; border-color: #22c55e; color: #15803d; }
        
        .btn-sm { padding: 6px 12px; border-radius: 4px; font-size: 0.85rem; font-weight: bold; text-decoration: none; color: white; }
        .btn-warning { background: #f59e0b; }
        .btn-danger { background: #ef4444; }

        .mini-table { width: 100%; border-collapse: collapse; }
        .mini-table th, .mini-table td { padding: 10px 5px; text-align: left; border-bottom: 1px solid #e2e8f0; font-size: 0.9rem; }
        .mini-table th { color: #64748b; font-weight: bold; text-transform: uppercase; font-size: 0.75rem; }
    </style>
</head>
<body>

<div class="admin-layout">
    <?php include 'admin_sidebar.php'; ?>

    <div class="admin-main">
        <div class="admin-topbar">
            <h1>System Overview</h1>
            <div class="admin-profile">
                👋 Hello, <?= htmlspecialchars($_SESSION['admin_name'] ?? 'Administrator') ?>
            </div>
        </div>

        <div class="metrics-grid">
            <div class="metric-card card-blue">
                <div class="metric-title">Registered Jobseekers</div>
                <div class="metric-value"><?= number_format($total_jobseekers) ?></div>
            </div>
            
            <div class="metric-card card-green">
                <div class="metric-title">Active Job Postings</div>
                <div class="metric-value"><?= number_format($active_jobs) ?></div>
            </div>
            
            <div class="metric-card card-orange">
                <div class="metric-title">Pending Employers</div>
                <div class="metric-value <?= $pending_employers > 0 ? 'text-orange' : '' ?>">
                    <?= number_format($pending_employers) ?>
                </div>
            </div>

            <div class="metric-card card-red">
                <div class="metric-title">Unresolved Reports</div>
                <div class="metric-value <?= $pending_reports > 0 ? 'text-red' : '' ?>">
                    <?= number_format($pending_reports) ?>
                </div>
            </div>
        </div>

        <div class="dashboard-grid">
            <div class="status-panel">
                <h3>⚠️ Action Items</h3>
                
                <?php if ($pending_employers == 0 && $pending_reports == 0): ?>
                    <div class="alert-item alert-success">
                        <div>
                            <strong>All Clear!</strong><br>
                            <span style="font-size: 0.9rem;">There are no pending verifications or unresolved reports. The platform is running smoothly.</span>
                        </div>
                    </div>
                <?php endif; ?>

                <?php if ($pending_employers > 0): ?>
                    <div class="alert-item alert-warning">
                        <div>
                            <strong>Employer Verification Needed</strong><br>
                            <span style="font-size: 0.9rem;">There are <?= $pending_employers ?> employer(s) waiting for their business documents to be reviewed.</span>
                        </div>
                        <a href="verify_employers.php" class="btn-sm btn-warning">Review &rarr;</a>
                    </div>
                <?php endif; ?>

                <?php if ($pending_reports > 0): ?>
                    <div class="alert-item alert-danger">
                        <div>
                            <strong>Moderation Required</strong><br>
                            <span style="font-size: 0.9rem;">There are <?= $pending_reports ?> unresolved complaint(s) or user appeals in the inbox.</span>
                        </div>
                        <a href="manage_reports.php" class="btn-sm btn-danger">Resolve &rarr;</a>
                    </div>
                <?php endif; ?>
            </div>

            <div class="recent-panel">
                <h3>📥 Recent Inbox Activity</h3>
                <?php if (count($recent_reports) > 0): ?>
                    <table class="mini-table">
                        <thead>
                            <tr>
                                <th>Ticket</th>
                                <th>Type</th>
                                <th>Reporter</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($recent_reports as $rep): ?>
                                <tr>
                                    <td>
                                        <a href="report_details.php?id=<?= $rep['id'] ?>" style="color: #3b82f6; font-weight: bold; text-decoration: none;">
                                            #<?= str_pad($rep['id'], 4, '0', STR_PAD_LEFT) ?>
                                        </a>
                                    </td>
                                    <td>
                                        <span style="background: #f1f5f9; padding: 2px 6px; border-radius: 4px; font-size: 0.8rem; color: #475569;">
                                            <?= htmlspecialchars($rep['reported_type']) ?>
                                        </span>
                                    </td>
                                    <td><?= htmlspecialchars($rep['first_name'] . ' ' . substr($rep['last_name'], 0, 1) . '.') ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                    <div style="text-align: center; margin-top: 15px;">
                        <a href="manage_reports.php" style="font-size: 0.85rem; color: #64748b; text-decoration: none;">View All Reports</a>
                    </div>
                <?php else: ?>
                    <p style="color: #64748b; font-size: 0.9rem; text-align: center; margin-top: 30px;">No new reports received.</p>
                <?php endif; ?>
            </div>
        </div>

    </div>
</div>

</body>
</html>