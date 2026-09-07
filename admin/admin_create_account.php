<?php
session_start();
require_once '../includes/db_connect.php';

$error_message = '';
$success_message = '';
$email = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';
    $confirm_password = $_POST['confirm_password'] ?? '';

    if ($email === '' || $password === '' || $confirm_password === '') {
        $error_message = 'Please complete all fields.';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error_message = 'Please enter a valid email address.';
    } elseif ($password !== $confirm_password) {
        $error_message = 'Passwords do not match.';
    } else {
        $check_stmt = $conn->prepare('SELECT id FROM users WHERE email = ? LIMIT 1');

        if (!$check_stmt) {
            $error_message = 'Unable to create the account right now. Please try again later.';
        } else {
            $check_stmt->bind_param('s', $email);
            $check_stmt->execute();
            $check_result = $check_stmt->get_result();

            if ($check_result->num_rows > 0) {
                $error_message = 'An account with that email already exists.';
            } else {
                $hashed_password = password_hash($password, PASSWORD_DEFAULT);

                if ($hashed_password === false) {
                    $error_message = 'Unable to create the account right now. Please try again later.';
                } else {
                    $insert_stmt = $conn->prepare(
                        "INSERT INTO users (email, password, first_name, last_name, role, is_verified, account_status) VALUES (?, ?, 'Admin', 'User', 'admin', 1, 'active')"
                    );

                    if (!$insert_stmt) {
                        $error_message = 'Unable to create the account right now. Please try again later.';
                    } else {
                        $insert_stmt->bind_param('ss', $email, $hashed_password);

                        if ($insert_stmt->execute()) {
                            $success_message = 'Admin account created successfully.';
                            $email = '';
                        } else {
                            $error_message = 'Unable to create the account right now. Please try again later.';
                        }

                        $insert_stmt->close();
                    }
                }
            }

            $check_stmt->close();
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Create Admin Account - WorkConnect</title>
    <link rel="stylesheet" href="../assets/css/admin_style.css">
</head>
<body class="admin-body-bg">

    <div class="admin-login-container">
        <div class="admin-header">
            <h1>WorkConnect</h1>
            <p>Create an administrator account</p>
        </div>

        <?php if ($error_message !== ''): ?>
            <div class="admin-alert-error"><?= htmlspecialchars($error_message) ?></div>
        <?php endif; ?>

        <?php if ($success_message !== ''): ?>
            <div class="admin-alert-success"><?= htmlspecialchars($success_message) ?></div>
            <a href="admin_login.php" class="btn-admin" style="display: block; box-sizing: border-box; text-align: center; text-decoration: none;">Go to Admin Login</a>
        <?php else: ?>
            <form action="admin_create_account.php" method="POST">
                <div class="admin-form-group">
                    <label for="email">Administrator Email</label>
                    <input type="email" id="email" name="email" class="admin-form-control" value="<?= htmlspecialchars($email) ?>" required autocomplete="email">
                </div>

                <div class="admin-form-group">
                    <label for="password">Password</label>
                    <input type="password" id="password" name="password" class="admin-form-control" required autocomplete="new-password">
                </div>

                <div class="admin-form-group">
                    <label for="confirm_password">Confirm Password</label>
                    <input type="password" id="confirm_password" name="confirm_password" class="admin-form-control" required autocomplete="new-password">
                </div>

                <button type="submit" class="btn-admin">Create Admin Account</button>
            </form>
        <?php endif; ?>

        <a href="admin_login.php" class="admin-back-link">&larr; Back to Admin Login</a>
    </div>

</body>
</html>