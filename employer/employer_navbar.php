<?php
// Get the current file name (e.g., 'manage_jobs.php' or 'employer_dashboard.php')
$current_page = basename($_SERVER['PHP_SELF']);

// Small helper so every link below stays a one-liner
function wc_emp_nav_active($current_page, $pages) {
    return in_array($current_page, $pages) ? 'active' : '';
}

// Grab the company name for the topbar (best-effort; never blocks the page)
$navbar_company_name = 'Employer';
if (isset($conn) && isset($_SESSION['user_id'])) {
    if ($stmt_navbar = $conn->prepare("SELECT company_name FROM employer_profiles WHERE user_id = ?")) {
        $stmt_navbar->bind_param("i", $_SESSION['user_id']);
        $stmt_navbar->execute();
        $stmt_navbar->bind_result($navbar_company_name_result);
        if ($stmt_navbar->fetch() && !empty($navbar_company_name_result)) {
            $navbar_company_name = $navbar_company_name_result;
        }
        $stmt_navbar->close();
    }
}
$navbar_company_initial = strtoupper(substr($navbar_company_name, 0, 1));
?>

<!-- Mobile top bar: only visible on small screens, opens the sidebar drawer -->
<header class="mobile-topbar">
    <span class="mobile-topbar-brand">WorkConnect</span>
    <button class="sidebar-toggle" id="sidebar-toggle-btn" aria-label="Open menu" aria-expanded="false" aria-controls="employer-sidebar">
        &#9776;
    </button>
</header>

<!-- Desktop top bar -->
<header class="app-topbar">
    <a href="employer_inbox.php" class="topbar-icon-btn" aria-label="Messages">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M18 8A6 6 0 0 0 6 8c0 7-3 9-3 9h18s-3-2-3-9"/><path d="M13.73 21a2 2 0 0 1-3.46 0"/></svg>
    </a>
    <a href="company_profile.php" class="topbar-icon-btn" aria-label="Settings">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 1 1-2.83 2.83l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 0 1-4 0v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 1 1-2.83-2.83l.06-.06a1.65 1.65 0 0 0 .33-1.82 1.65 1.65 0 0 0-1.51-1H3a2 2 0 0 1 0-4h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 1 1 2.83-2.83l.06.06a1.65 1.65 0 0 0 1.82.33H9a1.65 1.65 0 0 0 1-1.51V3a2 2 0 0 1 4 0v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 1 1 2.83 2.83l-.06.06a1.65 1.65 0 0 0-.33 1.82V9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 0 1 0 4h-.09a1.65 1.65 0 0 0-1.51 1z"/></svg>
    </a>
    <div class="topbar-user">
        <div class="topbar-user-text">
            <div class="topbar-user-name"><?php echo htmlspecialchars($navbar_company_name); ?></div>
            <div class="topbar-user-role">Employer</div>
        </div>
        <div class="topbar-avatar"><?php echo htmlspecialchars($navbar_company_initial); ?></div>
    </div>
</header>

<div class="sidebar-overlay" id="sidebar-overlay"></div>

<aside class="employer-sidebar" id="employer-sidebar">
    <div class="sidebar-brand">
        <span class="brand-mark">W</span>
        <span class="brand-text-group">
            <span class="brand-text">WorkConnect</span>
            <span class="brand-sub">Employer</span>
        </span>
    </div>

    <nav class="sidebar-nav">
        <a href="employer_dashboard.php" class="sidebar-link <?php echo wc_emp_nav_active($current_page, ['employer_dashboard.php']); ?>">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 10.5 12 3l9 7.5"/><path d="M5 9.5V21h14V9.5"/><path d="M9 21v-6h6v6"/></svg>
            <span>Home</span>
        </a>

        <a href="manage_jobs.php" class="sidebar-link <?php echo wc_emp_nav_active($current_page, ['manage_jobs.php', 'create_job.php', 'edit_job.php']); ?>">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M14 3v4a1 1 0 0 0 1 1h4"/><path d="M17 21H7a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h7l5 5v11a2 2 0 0 1-2 2Z"/><path d="M9 13h6"/><path d="M9 17h4"/></svg>
            <span>Manage Jobs</span>
        </a>

        <a href="employer_applicants.php" class="sidebar-link <?php echo wc_emp_nav_active($current_page, ['employer_applicants.php', 'applicant_details.php']); ?>">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M22 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></svg>
            <span>Applicants</span>
        </a>

        <a href="employer_inbox.php" class="sidebar-link <?php echo wc_emp_nav_active($current_page, ['employer_inbox.php']); ?>">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="5" width="18" height="14" rx="2"/><path d="m3 7 9 6 9-6"/></svg>
            <span>Inbox</span>
        </a>

        <a href="my_reports.php" class="sidebar-link <?php echo wc_emp_nav_active($current_page, ['my_reports.php', 'submit_report.php']); ?>">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 9v4"/><path d="M12 17h.01"/><path d="M10.3 3.9 2.5 17.5A1.5 1.5 0 0 0 3.8 20h16.4a1.5 1.5 0 0 0 1.3-2.5L13.7 3.9a1.5 1.5 0 0 0-2.6 0Z"/></svg>
            <span>Reports</span>
        </a>

        <a href="company_profile.php" class="sidebar-link <?php echo wc_emp_nav_active($current_page, ['company_profile.php']); ?>">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="4" width="18" height="16" rx="2"/><path d="M3 10h18"/><path d="M8 4v6"/></svg>
            <span>Profile</span>
        </a>
    </nav>

    <div class="sidebar-footer">
        <a href="logout.php" class="sidebar-link">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><path d="M16 17l5-5-5-5"/><path d="M21 12H9"/></svg>
            <span>Logout</span>
        </a>
    </div>
</aside>
