<?php
/**
 * Temporary admin bootstrap for WorkConnect.
 * This script uses the app's existing database connection and creates the first admin account
 * if it does not already exist. Delete the file after it has been used successfully.
 */

require_once __DIR__ . '/includes/db_connect.php';

$email = 'admin@workconnect.com';
$password = 'admin123';
$first_name = 'Admin';
$last_name = 'User';

$message = '';
$message_type = 'info';

try {
    $check_stmt = $conn->prepare("SELECT id FROM users WHERE email = ? LIMIT 1");
    if (!$check_stmt) {
        throw new Exception('Database prepare failed: ' . $conn->error);
    }

    $check_stmt->bind_param('s', $email);
    $check_stmt->execute();
    $check_result = $check_stmt->get_result();

    if ($check_result->num_rows > 0) {
        $message = "Admin account already exists for {$email}. No duplicate account was created.";
        $message_type = 'warning';
    } else {
        $hashed_password = password_hash($password, PASSWORD_DEFAULT);
        if ($hashed_password === false) {
            throw new Exception('Password hashing failed.');
        }

        $insert_stmt = $conn->prepare(
            "INSERT INTO users (email, password, first_name, last_name, role, is_verified, account_status) VALUES (?, ?, ?, ?, 'admin', 1, 'active')"
        );
        if (!$insert_stmt) {
            throw new Exception('Database prepare failed: ' . $conn->error);
        }

        $insert_stmt->bind_param('ssss', $email, $hashed_password, $first_name, $last_name);
        if (!$insert_stmt->execute()) {
            throw new Exception('Insert failed: ' . $insert_stmt->error);
        }

        $message = "Admin account created successfully.<br><br>"
            . "Email: <strong>{$email}</strong><br>"
            . "Password: <strong>{$password}</strong><br>"
            . "Name: <strong>{$first_name} {$last_name}</strong><br>"
            . "Role: <strong>admin</strong><br>"
            . "Verified: <strong>1</strong><br>"
            . "Account Status: <strong>active</strong>";
        $message_type = 'success';

        $insert_stmt->close();
    }

    $check_stmt->close();
} catch (Throwable $e) {
    $message = 'Error: ' . htmlspecialchars($e->getMessage());
    $message_type = 'error';
}

$conn->close();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>WorkConnect Admin Setup</title>
    <style>
        body {
            font-family: Arial, sans-serif;
            background: #f4f7fb;
            margin: 0;
            display: flex;
            align-items: center;
            justify-content: center;
            min-height: 100vh;
        }
        .card {
            max-width: 700px;
            width: 90%;
            background: #fff;
            border-radius: 12px;
            box-shadow: 0 10px 25px rgba(0, 0, 0, 0.08);
            padding: 30px;
        }
        h1 {
            margin-top: 0;
            color: #1f2937;
        }
        .message {
            margin-top: 20px;
            padding: 18px 20px;
            border-radius: 8px;
            line-height: 1.6;
            font-size: 15px;
        }
        .success {
            background: #e8f7ee;
            border: 1px solid #b8e6c8;
            color: #1f5f3b;
        }
        .warning {
            background: #fff7db;
            border: 1px solid #efd88a;
            color: #7a5c00;
        }
        .error {
            background: #fdecea;
            border: 1px solid #f7b7b1;
            color: #8b1e1e;
        }
        .info {
            background: #edf4ff;
            border: 1px solid #bfd2f5;
            color: #1d4f91;
        }
        .note {
            margin-top: 20px;
            font-size: 14px;
            color: #4b5563;
        }
        code {
            background: #f3f4f6;
            padding: 2px 6px;
            border-radius: 4px;
            font-family: Consolas, monospace;
        }
    </style>
</head>
<body>
    <div class="card">
        <h1>WorkConnect Admin Setup</h1>
        <div class="message <?= htmlspecialchars($message_type) ?>">
            <?= $message ?>
        </div>

        <div class="note">
            This is a temporary setup file. Delete it after the admin account is confirmed.
        </div>
    </div>
</body>
</html>
