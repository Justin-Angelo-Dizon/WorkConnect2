<?php
// index.php
session_start();

// If a user is already logged in, redirect them to their respective dashboard folder
if (isset($_SESSION['role'])) {
    if ($_SESSION['role'] === 'employer') {
        header("Location: employer/employer_dashboard.php");
        exit();
    } elseif ($_SESSION['role'] === 'jobseeker') {
        header("Location: jobseeker/jobseeker_dashboard.php");
        exit();
    } elseif ($_SESSION['role'] === 'admin') {
        header("Location: admin/admin_dashboard.php");
        exit();
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Welcome to WorkConnect</title>
    <link rel="stylesheet" href="assets/css/style.css">
    <style>
        .admin-footer-link {
            color: #94a3b8;
            text-decoration: none;
            font-size: 0.85rem;
            transition: color 0.2s ease;
        }
        .admin-footer-link:hover {
            color: #1e3a8a; /* WorkConnect Primary Blue */
            text-decoration: underline;
        }
    </style>
</head>
<body>

    <div class="landing-container">
        
        <div class="landing-header">
            <h1>WorkConnect</h1>
            <p>Bridging the gap between local talent and opportunities in Valenzuela City.</p>
        </div>

        <div class="role-cards-wrapper">
            
            <a href="jobseeker/jobseeker_login.php" class="role-card">
                <div class="role-icon">🧑‍💻</div>
                <h3>I am a Jobseeker</h3>
                <p>Build your profile, discover jobs that match your skills, and plan your career path with our AI compass.</p>
                <div class="role-btn">Find Jobs</div>
            </a>

            <a href="employer/employer_login.php" class="role-card">
                <div class="role-icon">🏢</div>
                <h3>I am an Employer</h3>
                <p>Post job openings, manage applicants, and find the perfect candidates to grow your company.</p>
                <div class="role-btn">Hire Talent</div>
            </a>

        </div>
        
        <div style="text-align: center; margin-top: 50px;">
            <a href="admin/admin_login.php" class="admin-footer-link">
                &copy; <?= date('Y') ?> WorkConnect Valenzuela | Admin Portal
            </a>
        </div>
        
    </div>

</body>
</html>