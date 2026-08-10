<?php
session_start();
require_once '../includes/db_connect.php';

// SECURITY CHECK
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    header("Location: admin_login.php");
    exit();
}

// --- 1. FETCH AGGREGATE SYSTEM DATA ---

// User Statistics
$users_res = $conn->query("SELECT role, COUNT(*) as count FROM users GROUP BY role");
$user_stats = [];
while ($row = $users_res->fetch_assoc()) {
    $user_stats[$row['role']] = $row['count'];
}
$total_jobseekers = $user_stats['jobseeker'] ?? 0;
$total_employers = $user_stats['employer'] ?? 0;
$total_users = $total_jobseekers + $total_employers; // Exclude admins from the public count

// Job Statistics
$jobs_res = $conn->query("SELECT is_archived, COUNT(*) as count FROM jobs GROUP BY is_archived");
$active_jobs = 0;
$archived_jobs = 0;
while ($row = $jobs_res->fetch_assoc()) {
    if ($row['is_archived'] == 0) $active_jobs = $row['count'];
    if ($row['is_archived'] == 1) $archived_jobs = $row['count'];
}
$total_jobs = $active_jobs + $archived_jobs;

// Application Success Metrics (How many people actually got hired?)
$app_res = $conn->query("SELECT status, COUNT(*) as count FROM applications GROUP BY status");
$app_stats = [
    'Pending' => 0, 'Under Review' => 0, 'Shortlisted' => 0, 'Hired' => 0, 'Rejected' => 0
];
$total_applications = 0;
while ($row = $app_res->fetch_assoc()) {
    $app_stats[$row['status']] = $row['count'];
    $total_applications += $row['count'];
}

// --- 2. FETCH RECENT SUCCESSFUL HIRES FOR THE REPORT ---
$hires_query = "
    SELECT a.applied_at, j.title, ep.company_name, u.first_name, u.last_name 
    FROM applications a
    JOIN jobs j ON a.job_id = j.id
    JOIN users u ON a.jobseeker_id = u.id
    JOIN employer_profiles ep ON j.employer_id = ep.user_id
    WHERE a.status = 'Hired'
    ORDER BY a.applied_at DESC
    LIMIT 10
";
$recent_hires = $conn->query($hires_query)->fetch_all(MYSQLI_ASSOC);
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>System Reports - Admin</title>
    <link rel="stylesheet" href="../assets/css/admin_style.css">
</head>
<body>

<div class="admin-layout">
   <?php include 'admin_sidebar.php'; ?>

    <div class="admin-main">
        <div class="admin-topbar no-print">
            <h1>Platform Analytics & Reports</h1>
            <button onclick="window.print()" class="btn-primary" style="padding: 10px 20px; font-size: 1rem;">🖨️ Print to PDF</button>
        </div>

        <div class="printable-report">
            <div class="report-header">
                <h2>WorkConnect System Report</h2>
                <p>Generated on: <strong><?= date('F d, Y - h:i A') ?></strong></p>
                <hr style="margin-top: 15px; border: 1px solid #e2e8f0;">
            </div>

            <h3 class="report-section-title">1. User Demographics</h3>
            <div class="report-grid">
                <div class="report-stat-box">
                    <div class="stat-label">Total Registered Users</div>
                    <div class="stat-number"><?= number_format($total_users) ?></div>
                </div>
                <div class="report-stat-box">
                    <div class="stat-label">Total Jobseekers</div>
                    <div class="stat-number"><?= number_format($total_jobseekers) ?></div>
                </div>
                <div class="report-stat-box">
                    <div class="stat-label">Total Employers</div>
                    <div class="stat-number"><?= number_format($total_employers) ?></div>
                </div>
            </div>

            <h3 class="report-section-title">2. Job Market Health</h3>
            <div class="report-grid">
                <div class="report-stat-box">
                    <div class="stat-label">Total Jobs Created</div>
                    <div class="stat-number"><?= number_format($total_jobs) ?></div>
                </div>
                <div class="report-stat-box">
                    <div class="stat-label">Active Job Postings</div>
                    <div class="stat-number text-green"><?= number_format($active_jobs) ?></div>
                </div>
                <div class="report-stat-box">
                    <div class="stat-label">Total Applications Sent</div>
                    <div class="stat-number"><?= number_format($total_applications) ?></div>
                </div>
            </div>

            <h3 class="report-section-title">3. Employment Success Metrics</h3>
            <div class="report-grid" style="grid-template-columns: repeat(4, 1fr);">
                <div class="report-stat-box">
                    <div class="stat-label">Pending / Review</div>
                    <div class="stat-number"><?= number_format($app_stats['Pending'] + $app_stats['Under Review']) ?></div>
                </div>
                <div class="report-stat-box">
                    <div class="stat-label">Shortlisted</div>
                    <div class="stat-number text-blue"><?= number_format($app_stats['Shortlisted']) ?></div>
                </div>
                <div class="report-stat-box" style="border-bottom: 4px solid #10b981;">
                    <div class="stat-label">Successfully Hired</div>
                    <div class="stat-number text-green"><?= number_format($app_stats['Hired']) ?></div>
                </div>
                <div class="report-stat-box">
                    <div class="stat-label">Rejected</div>
                    <div class="stat-number text-red"><?= number_format($app_stats['Rejected']) ?></div>
                </div>
            </div>

            <h3 class="report-section-title">4. Recent Successful Placements</h3>
            <?php if (count($recent_hires) > 0): ?>
                <table class="report-table">
                    <thead>
                        <tr>
                            <th>Date Applied</th>
                            <th>Applicant Name</th>
                            <th>Job Title</th>
                            <th>Hiring Company</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($recent_hires as $hire): ?>
                            <tr>
                                <td><?= date('M d, Y', strtotime($hire['applied_at'])) ?></td>
                                <td><strong><?= htmlspecialchars($hire['first_name'] . ' ' . $hire['last_name']) ?></strong></td>
                                <td><?= htmlspecialchars($hire['title']) ?></td>
                                <td><?= htmlspecialchars($hire['company_name']) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php else: ?>
                <p style="color: #64748b; font-style: italic;">No hiring data available yet.</p>
            <?php endif; ?>

            <div class="report-footer">
                <p>End of Official Report. System Administered by WorkConnect Team.</p>
            </div>
        </div>

    </div>
</div>

</body>
</html>