<?php
// employer_login.php
session_start();
require 'db_connect.php';

$error_message = '';

if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $email = trim($_POST['email']);
    $password = $_POST['password'];

    if (empty($email) || empty($password)) {
        $error_message = "Please enter both email and password.";
    } else {
        // Query the database for the user (Added 'is_verified' to the SELECT)
        $stmt = $conn->prepare("SELECT id, password, role, account_status, is_verified FROM users WHERE email = ?");
        $stmt->bind_param("s", $email);
        $stmt->execute();
        $result = $stmt->get_result();

        if ($result->num_rows === 1) {
            $user = $result->fetch_assoc();

            // Verify they are an employer
            if ($user['role'] !== 'employer') {
                $error_message = "Access denied. This portal is for employers only.";
            } 
            // Prevent login if the Admin hasn't approved their business documents yet
            elseif ($user['is_verified'] == 0) {
                $error_message = "Your account is still pending verification. Please wait for Admin approval.";
            }
            // Block ONLY banned accounts (Allows 'active' AND 'warned' users to log in)
            elseif ($user['account_status'] === 'banned') {
                $error_message = "Your account has been permanently suspended. Please contact the administrator.";
            } 
            // Verify the hashed password
            elseif (password_verify($password, $user['password'])) {
                // Login successful! Set session variables
                $_SESSION['user_id'] = $user['id'];
                $_SESSION['role'] = $user['role'];
                $_SESSION['logged_in'] = true;

                // Redirect to the dashboard
                header("Location: employer_dashboard.php");
                exit();
            } else {
                $error_message = "Incorrect password.";
            }
        } else {
            $error_message = "No account found with that email address.";
        }
        $stmt->close();
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Employer Login - WorkConnect</title>
    <link rel="stylesheet" href="../assets/css/style.css">
    <link rel="stylesheet" href="../assets/css/employer_style.css">
</head>
<body class="employer-auth-body">

<div class="auth-wrapper" style="width: 100%; max-width: 440px;">
    <div class="auth-brand">
        <span class="brand-mark">W</span>
        <span class="brand-text">WorkConnect</span>
        <span class="brand-tag">Employer</span>
    </div>
    <div class="auth-container">
        <div class="auth-header">
            <h2>Employer Portal</h2>
            <p>Welcome back! Log in to manage your job postings.</p>
        </div>

        <?php if(!empty($error_message)): ?>
            <div class="alert alert-error"><?= $error_message ?></div>
        <?php endif; ?>

        <form action="employer_login.php" method="POST">
            <div class="form-group">
                <label for="email">Email Address</label>
                <input type="email" id="email" name="email" required placeholder="Enter your email">
            </div>

            <div class="form-group">
                <label for="password">Password</label>
                <input type="password" id="password" name="password" required placeholder="Enter your password">
            </div>

            <button type="submit" class="btn-primary">Log In</button>
        </form>

        <div class="auth-footer">
            <p>Don't have an account yet? <a href="employer_register.php">Register your company</a></p>
        </div>
    </div>
</div>
</body>
</html>