<?php
// Get the current file name (e.g., 'admin_dashboard.php')
$current_page = basename($_SERVER['PHP_SELF']);

// 1. Independent Global Queries for Sidebar Badges
// This ensures the badges show up on EVERY page without crashing
$sidebar_pending_employers = 0;
$sidebar_pending_reports = 0;

if (isset($conn)) {
    // Check for pending employers
    $emp_res = $conn->query("SELECT COUNT(*) AS total FROM users WHERE role = 'employer' AND is_verified = 0");
    if ($emp_res) $sidebar_pending_employers = $emp_res->fetch_assoc()['total'];

    // Check for pending reports
    $rep_res = $conn->query("SELECT COUNT(*) AS total FROM reports WHERE status = 'Pending'");
    if ($rep_res) $sidebar_pending_reports = $rep_res->fetch_assoc()['total'];
}
?>

<div class="admin-sidebar no-print">
    <h2>WorkConnect<br><span class="admin-subtitle">Admin Portal</span></h2>
    <ul>
        <li>
            <a href="admin_dashboard.php" class="<?= ($current_page == 'admin_dashboard.php') ? 'active' : ''; ?>">
                📊 Dashboard
            </a>
        </li>
        <li>
            <a href="manage_users.php" class="<?= ($current_page == 'manage_users.php') ? 'active' : ''; ?>">
                👥 Manage Users
            </a>
        </li>
        <li>
            <a href="manage_jobs.php" class="<?= ($current_page == 'manage_jobs.php') ? 'active' : ''; ?>">
                💼 Manage Jobs
            </a>
        </li>
        <li>
            <a href="verify_employers.php" class="<?= ($current_page == 'verify_employers.php') ? 'active' : ''; ?>">
                🏢 Verify Employers
                <?php if ($sidebar_pending_employers > 0): ?>
                    <span class='attention-badge'><?= $sidebar_pending_employers ?></span>
                <?php endif; ?>
            </a>
        </li>
        <li>
            <a href="manage_reports.php" class="<?= ($current_page == 'manage_reports.php' || $current_page == 'report_details.php') ? 'active' : ''; ?>">
                ⚠️ Manage Reports
                <?php if ($sidebar_pending_reports > 0): ?>
                    <span class='attention-badge'><?= $sidebar_pending_reports ?></span>
                <?php endif; ?>
            </a>
        </li>
        
        <!-- NEW: Message Audit Link added here for Trust & Safety grouping -->
        <li>
            <a href="admin_message_audit.php" class="<?= ($current_page == 'admin_message_audit.php') ? 'active' : ''; ?>">
                🛡️ Message Audit
            </a>
        </li>

        <li>
            <a href="system_reports.php" class="<?= ($current_page == 'system_reports.php') ? 'active' : ''; ?>">
                📈 System Reports
            </a>
        </li>
        <li class="logout-item">
            <a href="admin_logout.php" class="logout-btn">
                🚪 Logout
            </a>
        </li>
    </ul>
</div>