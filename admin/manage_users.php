<?php
session_start();
require_once '../includes/db_connect.php';

// SECURITY CHECK
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    header("Location: admin_login.php");
    exit();
}

// HANDLE BAN/DELETE ACTION
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'ban_user') {
    $target_id = intval($_POST['target_id']);
    
    // Prevent admin from deleting themselves!
    if ($target_id !== $_SESSION['user_id']) {
        $stmt = $conn->prepare("DELETE FROM users WHERE id = ?");
        $stmt->bind_param("i", $target_id);
        if ($stmt->execute()) {
            $_SESSION['flash_message'] = "<div class='alert alert-success'>User successfully banned and removed from the system.</div>";
        } else {
            $_SESSION['flash_message'] = "<div class='alert alert-error'>Failed to ban user.</div>";
        }
        $stmt->close();
    }
    header("Location: manage_users.php");
    exit();
}

// Fetch flash message
$message = '';
if (isset($_SESSION['flash_message'])) {
    $message = $_SESSION['flash_message'];
    unset($_SESSION['flash_message']);
}

// FETCH ALL USERS (Except Admins) AND THEIR COMPANY NAME IF APPLICABLE
$query = "
    SELECT u.id, u.first_name, u.last_name, u.email, u.role, u.is_verified, u.created_at, ep.company_name 
    FROM users u
    LEFT JOIN employer_profiles ep ON u.id = ep.user_id 
    WHERE u.role != 'admin' 
    ORDER BY u.created_at DESC
";
$result = $conn->query($query);
$users = $result->fetch_all(MYSQLI_ASSOC);
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manage Users - Admin</title>
    <link rel="stylesheet" href="../assets/css/admin_style.css">
    <style>
        .data-table { width: 100%; border-collapse: collapse; background: white; border-radius: 8px; overflow: hidden; box-shadow: 0 4px 6px rgba(0,0,0,0.05); }
        .data-table th, .data-table td { padding: 15px; text-align: left; border-bottom: 1px solid #e2e8f0; }
        .data-table th { background-color: #f8fafc; color: #475569; font-weight: bold; text-transform: uppercase; font-size: 0.85rem; }
        .data-table tr:hover { background-color: #f1f5f9; }
        .btn-danger { background: #ef4444; color: white; padding: 6px 12px; border: none; border-radius: 4px; cursor: pointer; font-size: 0.85rem; font-weight: bold; }
        .btn-danger:hover { background: #dc2626; }
        .role-badge { padding: 4px 10px; border-radius: 12px; font-size: 0.8rem; font-weight: bold; }
        .role-employer { background: #e0e7ff; color: #4338ca; }
        .role-jobseeker { background: #dcfce7; color: #166534; }
    </style>
</head>
<body>

<div class="admin-layout">
  <?php include 'admin_sidebar.php'; ?>

    <div class="admin-main">
        <div class="admin-topbar">
            <h1>User Management</h1>
        </div>

        <?= $message ?>
        <p style="color: #64748b; margin-bottom: 20px;">View all active Jobseekers and Employers on the platform. Use the action buttons to remove malicious accounts.</p>

        <table class="data-table">
            <thead>
                <tr>
                    <th>Joined Date</th>
                    <th>Name / Company</th>
                    <th>Email</th>
                    <th>Role</th>
                    <th>Action</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($users as $u): ?>
                    <?php
                        // Determine whether to show Company Name or Real Name
                        $display_name = ($u['role'] === 'employer' && !empty($u['company_name'])) 
                            ? $u['company_name'] 
                            : trim($u['first_name'] . ' ' . $u['last_name']);
                            
                        // Fallback in case a user has absolutely no name set
                        if (empty($display_name)) {
                            $display_name = "Unknown User";
                        }
                    ?>
                    <tr>
                        <td style="color: #64748b; font-size: 0.9rem;"><?= date('M d, Y', strtotime($u['created_at'])) ?></td>
                        <td><strong><?= htmlspecialchars($display_name) ?></strong></td>
                        <td><?= htmlspecialchars($u['email']) ?></td>
                        <td>
                            <span class="role-badge <?= $u['role'] === 'employer' ? 'role-employer' : 'role-jobseeker' ?>">
                                <?= ucfirst($u['role']) ?>
                            </span>
                        </td>
                        <td>
                            <form action="manage_users.php" method="POST" onsubmit="return confirm('PERMANENT BAN: Are you sure you want to delete this user completely?');">
                                <input type="hidden" name="target_id" value="<?= $u['id'] ?>">
                                <input type="hidden" name="action" value="ban_user">
                                <button type="submit" class="btn-danger">Ban User</button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

</body>
</html>