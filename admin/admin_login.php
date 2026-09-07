<?php
session_start();
require_once '../includes/db_connect.php';

// If already logged in as admin, redirect to dashboard
if (isset($_SESSION['user_id']) && isset($_SESSION['role']) && $_SESSION['role'] === 'admin') {
    header("Location: admin_dashboard.php");
    exit();
}

$error_message = '';

if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $email = trim($_POST['email']);
    $password = $_POST['password'];

    if (empty($email) || empty($password)) {
        $error_message = "Please enter both email and password.";
    } else {
        // Highly Secure: Only query users who are explicitly marked as 'admin'
        $stmt = $conn->prepare("SELECT id, password, first_name, last_name, role FROM users WHERE email = ? AND role = 'admin'");
        $stmt->bind_param("s", $email);
        $stmt->execute();
        $result = $stmt->get_result();

        if ($result->num_rows === 1) {
            $user = $result->fetch_assoc();
            
            // Verify the hashed password
            if (password_verify($password, $user['password'])) {
                
                // Highly Secure: Regenerate session ID to prevent session fixation attacks
                session_regenerate_id(true);

                // Set Admin Sessions
                $_SESSION['user_id'] = $user['id'];
                $_SESSION['role'] = $user['role'];
                $_SESSION['admin_name'] = $user['first_name'] . ' ' . $user['last_name'];

                header("Location: admin_dashboard.php");
                exit();
            } else {
                // Generic error to prevent email enumeration
                $error_message = "Invalid email or password.";
            }
        } else {
            $error_message = "Invalid email or password.";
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
    <title>Admin Portal - WorkConnect</title>
    <link rel="stylesheet" href="../assets/css/admin_style.css">
</head>
<body class="admin-body-bg">

    <div class="admin-login-container">
        <div class="admin-header">
            <h1>WorkConnect</h1>
            <p>System Administration Portal</p>
        </div>

        <?php if (!empty($error_message)): ?>
            <div class="admin-alert-error"><?= htmlspecialchars($error_message) ?></div>
        <?php endif; ?>

        <form action="admin_login.php" method="POST">
            <div class="admin-form-group">
                <label for="email">Administrator Email</label>
                <input type="email" id="email" name="email" class="admin-form-control" required autocomplete="email">
            </div>

            <div class="admin-form-group">
                <label for="password">Password</label>
                <input type="password" id="password" name="password" class="admin-form-control" required autocomplete="current-password">
            </div>

            <button type="submit" class="btn-admin">Authenticate &rarr;</button>
        </form>

        <a href="admin_create_account.php" class="admin-back-link">Create Admin Account</a>
        <a href="../index.php" class="admin-back-link">&larr; Return to Public Site</a>
    </div>

</body>
</html>