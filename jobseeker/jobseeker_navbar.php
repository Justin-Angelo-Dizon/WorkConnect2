<?php
// Get the current file name (e.g., 'job_catalog.php' or 'jobseeker_dashboard.php')
$current_page = basename($_SERVER['PHP_SELF']);
?>

<nav class="navbar">
    <div class="navbar-brand">WorkConnect</div>
    <button class="hamburger" id="hamburger-btn">&#9776;</button>
    <div class="navbar-links" id="nav-links">
        <a href="jobseeker_dashboard.php" class="<?php echo ($current_page == 'jobseeker_dashboard.php') ? 'active' : ''; ?>">Home</a>
        
        <a href="job_catalog.php" class="<?php echo ($current_page == 'job_catalog.php' || $current_page == 'job_details.php') ? 'active' : ''; ?>">Find Jobs</a>
        <a href="profile_setup.php" class="<?php echo ($current_page == 'profile_setup.php') ? 'active' : ''; ?>">My Profile</a>
        <a href="jobseeker_inbox.php" class="<?php echo ($current_page == 'jobseeker_inbox.php') ? 'active' : ''; ?>">Inbox</a>
        
        <a href="my_reports.php" class="<?php echo ($current_page == 'my_reports.php' || $current_page == 'report_employer.php') ? 'active' : ''; ?>">Reports</a>
        
        <a href="logout.php">Logout</a>
    </div>
</nav>