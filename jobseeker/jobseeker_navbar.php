<?php
// Get the current file name (e.g., 'job_catalog.php' or 'jobseeker_dashboard.php')
$current_page = basename($_SERVER['PHP_SELF']);

// Small helper so every link below stays a one-liner
function wc_nav_active($current_page, $pages) {
    return in_array($current_page, $pages) ? 'active' : '';
}

$navbar_jobseeker_name = $_SESSION['jobseeker_name'] ?? 'Applicant';
$navbar_jobseeker_initial = strtoupper(substr($navbar_jobseeker_name, 0, 1));
?>

<!-- Mobile top bar: only visible on small screens, opens the sidebar drawer -->
<header class="mobile-topbar">
    <span class="mobile-topbar-brand">WorkConnect</span>
    <button class="sidebar-toggle" id="sidebar-toggle-btn" aria-label="Open menu" aria-expanded="false" aria-controls="jobseeker-sidebar">
        &#9776;
    </button>
</header>

<!-- Desktop top bar -->
<header class="app-topbar">
    <a href="jobseeker_inbox.php" class="topbar-icon-btn" aria-label="Messages">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M18 8A6 6 0 0 0 6 8c0 7-3 9-3 9h18s-3-2-3-9"/><path d="M13.73 21a2 2 0 0 1-3.46 0"/></svg>
    </a>
    <a href="profile_setup.php" class="topbar-icon-btn" aria-label="Settings">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 1 1-2.83 2.83l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 0 1-4 0v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 1 1-2.83-2.83l.06-.06a1.65 1.65 0 0 0 .33-1.82 1.65 1.65 0 0 0-1.51-1H3a2 2 0 0 1 0-4h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 1 1 2.83-2.83l.06.06a1.65 1.65 0 0 0 1.82.33H9a1.65 1.65 0 0 0 1-1.51V3a2 2 0 0 1 4 0v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 1 1 2.83 2.83l-.06.06a1.65 1.65 0 0 0-.33 1.82V9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 0 1 0 4h-.09a1.65 1.65 0 0 0-1.51 1z"/></svg>
    </a>
    <div class="topbar-user">
        <div class="topbar-user-text">
            <div class="topbar-user-name"><?php echo htmlspecialchars($navbar_jobseeker_name); ?></div>
            <div class="topbar-user-role">Jobseeker</div>
        </div>
        <div class="topbar-avatar"><?php echo htmlspecialchars($navbar_jobseeker_initial); ?></div>
    </div>
</header>

<div class="sidebar-overlay" id="sidebar-overlay"></div>

<aside class="jobseeker-sidebar" id="jobseeker-sidebar">
    <div class="sidebar-brand">
        <span class="brand-mark">W</span>
        <span class="brand-text">WorkConnect</span>
    </div>

    <nav class="sidebar-nav">
        <a href="jobseeker_dashboard.php" class="sidebar-link <?php echo wc_nav_active($current_page, ['jobseeker_dashboard.php']); ?>">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 10.5 12 3l9 7.5"/><path d="M5 9.5V21h14V9.5"/><path d="M9 21v-6h6v6"/></svg>
            <span>Home</span>
        </a>

        <a href="job_catalog.php" class="sidebar-link <?php echo wc_nav_active($current_page, ['job_catalog.php', 'job_details.php']); ?>">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="11" cy="11" r="7"/><path d="m21 21-4.3-4.3"/></svg>
            <span>Find Jobs</span>
        </a>

        <a href="saved_jobs.php" class="sidebar-link <?php echo wc_nav_active($current_page, ['saved_jobs.php']); ?>">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M6 3h12v18l-6-4-6 4V3z"/></svg>
            <span>Saved Jobs</span>
        </a>

        <a href="my_applications.php" class="sidebar-link <?php echo wc_nav_active($current_page, ['my_applications.php']); ?>">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="5" y="3" width="14" height="18" rx="2"/><path d="M9 3v0"/><path d="m9 12 2 2 4-4"/></svg>
            <span>My Applications</span>
        </a>

        <a href="career_compass.php" class="sidebar-link compass-link <?php echo wc_nav_active($current_page, ['career_compass.php']); ?>">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="9"/><polygon points="14.5 9.5 12.8 12.8 9.5 14.5 11.2 11.2 14.5 9.5"/></svg>
            <span>Career Compass</span>
        </a>

        <a href="profile_setup.php" class="sidebar-link <?php echo wc_nav_active($current_page, ['profile_setup.php']); ?>">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="8" r="4"/><path d="M4 21c1.5-4.5 5-6.5 8-6.5s6.5 2 8 6.5"/></svg>
            <span>My Profile</span>
        </a>

        <a href="jobseeker_inbox.php" class="sidebar-link <?php echo wc_nav_active($current_page, ['jobseeker_inbox.php']); ?>">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="5" width="18" height="14" rx="2"/><path d="m3 7 9 6 9-6"/></svg>
            <span>Inbox</span>
        </a>

        <a href="my_reports.php" class="sidebar-link <?php echo wc_nav_active($current_page, ['my_reports.php', 'report_employer.php']); ?>">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 9v4"/><path d="M12 17h.01"/><path d="M10.3 3.9 2.5 17.5A1.5 1.5 0 0 0 3.8 20h16.4a1.5 1.5 0 0 0 1.3-2.5L13.7 3.9a1.5 1.5 0 0 0-2.6 0Z"/></svg>
            <span>Reports</span>
        </a>
    </nav>

    <div class="sidebar-footer">
        <a href="logout.php" class="sidebar-link">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><path d="M16 17l5-5-5-5"/><path d="M21 12H9"/></svg>
            <span>Logout</span>
        </a>
    </div>
</aside>
