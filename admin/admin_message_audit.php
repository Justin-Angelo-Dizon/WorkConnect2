<?php
session_start();
require_once '../includes/db_connect.php';

// SECURITY CHECK: Must be logged in as an Admin
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    header("Location: admin_login.php");
    exit();
}

// SEARCH LOGIC
$search = $_GET['search'] ?? '';
$search_param = "%$search%";

// FETCH ALL MESSAGES
$query = "
    SELECT 
        m.id, 
        m.message_body, 
        DATE_FORMAT(m.sent_at, '%M %d, %Y %h:%i %p') AS sent_date,
        m.is_read,
        s.first_name AS sender_first, 
        s.last_name AS sender_last, 
        COALESCE(ep_s.company_name, s.company_name) AS sender_company,
        s.email AS sender_email,
        s.role AS sender_role,
        r.first_name AS receiver_first, 
        r.last_name AS receiver_last,
        COALESCE(ep_r.company_name, r.company_name) AS receiver_company,
        r.email AS receiver_email,
        r.role AS receiver_role
    FROM messages m
    JOIN users s ON m.sender_id = s.id
    LEFT JOIN employer_profiles ep_s ON s.id = ep_s.user_id
    JOIN users r ON m.receiver_id = r.id
    LEFT JOIN employer_profiles ep_r ON r.id = ep_r.user_id
    WHERE 
        s.first_name LIKE ? OR 
        s.last_name LIKE ? OR 
        ep_s.company_name LIKE ? OR 
        s.email LIKE ? OR
        r.first_name LIKE ? OR 
        r.last_name LIKE ? OR 
        ep_r.company_name LIKE ? OR
        r.email LIKE ? OR
        m.message_body LIKE ?
    ORDER BY m.sent_at DESC
    LIMIT 100
";

$stmt = $conn->prepare($query);
$stmt->bind_param("sssssssss", $search_param, $search_param, $search_param, $search_param, $search_param, $search_param, $search_param, $search_param, $search_param);
$stmt->execute();
$result = $stmt->get_result();
$messages = $result->fetch_all(MYSQLI_ASSOC);
$stmt->close();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Message Audit Log - WorkConnect Admin</title>
    <link rel="stylesheet" href="../assets/css/admin_style.css">
    <style>
        /* THE FINAL LAYOUT FIX */
        body {
            background-color: #f1f5f9;
            margin: 0;
            padding: 0;
            font-family: Arial, sans-serif;
            display: flex; /* Put them side-by-side */
            min-height: 100vh;
            align-items: flex-start; /* Prevents stretching weirdness */
        }
        
        /* Force the sidebar to NEVER shrink and stay exactly 250px */
        .admin-sidebar {
            flex-shrink: 0 !important; 
            width: 250px !important;
        }

        .dashboard-wrapper {
            flex-grow: 1; /* Take up the rest of the screen smoothly */
            padding: 40px;
            box-sizing: border-box;
            width: calc(100% - 250px); /* Prevent pushing the screen wide */
            margin-left: 0; /* Reset margin since flex handles alignment */
        }

        .audit-table {
            width: 100%;
            border-collapse: collapse;
            background: white;
            box-shadow: 0 4px 6px rgba(0,0,0,0.05);
            border-radius: 8px;
            overflow: hidden;
            margin-top: 20px;
        }
        .audit-table th, .audit-table td {
            padding: 15px;
            text-align: left;
            border-bottom: 1px solid #e2e8f0;
            vertical-align: top;
        }
        .audit-table th {
            background-color: #f8fafc;
            color: #475569;
            font-weight: bold;
        }
        .audit-table tr:hover {
            background-color: #f1f5f9;
        }
        .user-email {
            display: block;
            font-size: 0.8rem;
            color: #64748b;
            margin-top: 2px;
            margin-bottom: 5px;
        }
        .role-badge {
            font-size: 0.7rem;
            padding: 4px 8px;
            border-radius: 12px;
            font-weight: bold;
            display: inline-block;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }
        .badge-employer { background-color: #dbeafe; color: #1e40af; border: 1px solid #bfdbfe; }
        .badge-jobseeker { background-color: #dcfce7; color: #166534; border: 1px solid #bbf7d0; }
        .search-container {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 20px;
        }
        .search-box {
            padding: 10px 15px;
            width: 350px;
            border: 1px solid #cbd5e1;
            border-radius: 6px;
            font-size: 14px;
        }
        .btn-search {
            padding: 10px 20px;
            background-color: #0f172a;
            color: white;
            border: none;
            border-radius: 6px;
            cursor: pointer;
            font-weight: bold;
        }
        .btn-search:hover { background-color: #1e293b; }
        .message-content {
            max-width: 350px;
            word-wrap: break-word;
            color: #334155;
            font-size: 0.95rem;
            line-height: 1.5;
            background: #f8fafc;
            padding: 10px;
            border-radius: 6px;
            border: 1px solid #e2e8f0;
        }
    </style>
</head>
<body>

    <!-- Admin Sidebar -->
    <?php include 'admin_sidebar.php'; ?>

    <div class="dashboard-wrapper">
        
        <div style="margin-bottom: 30px;">
            <h1 style="color: #0f172a; margin-bottom: 5px;">Message Audit Log 🛡️</h1>
            <p style="color: #64748b;">Monitor platform communications. You can now search by user email addresses as well!</p>
        </div>

        <form method="GET" action="admin_message_audit.php" class="search-container">
            <div style="display: flex; gap: 10px;">
                <input type="text" name="search" class="search-box" placeholder="Search by name, company, email, or message..." value="<?php echo htmlspecialchars($search); ?>">
                <button type="submit" class="btn-search">Search Logs</button>
                <?php if (!empty($search)): ?>
                    <a href="admin_message_audit.php" style="padding: 10px 20px; background-color: #e2e8f0; color: #475569; text-decoration: none; border-radius: 6px; font-weight: bold; line-height: 20px;">Clear</a>
                <?php endif; ?>
            </div>
        </form>

        <?php if (count($messages) > 0): ?>
            <table class="audit-table">
                <thead>
                    <tr>
                        <th style="width: 15%;">Date & Time</th>
                        <th style="width: 20%;">Sender</th>
                        <th style="width: 20%;">Receiver</th>
                        <th style="width: 35%;">Message Content</th>
                        <th style="width: 10%;">Status</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($messages as $msg): ?>
                        <?php 
                            // --- SENDER LOGIC ---
                            $sender_name = trim($msg['sender_first'] . ' ' . $msg['sender_last']);
                            if ($msg['sender_role'] === 'employer' && !empty(trim((string)$msg['sender_company']))) {
                                $sender_name = trim($msg['sender_company']);
                            }
                            if (empty($sender_name)) {
                                $sender_name = "New Account"; 
                            }
                            $sender_badge = $msg['sender_role'] === 'employer' ? 'badge-employer' : 'badge-jobseeker';
                            
                            // --- RECEIVER LOGIC ---
                            $receiver_name = trim($msg['receiver_first'] . ' ' . $msg['receiver_last']);
                            if ($msg['receiver_role'] === 'employer' && !empty(trim((string)$msg['receiver_company']))) {
                                $receiver_name = trim($msg['receiver_company']);
                            }
                            if (empty($receiver_name)) {
                                $receiver_name = "New Account";
                            }
                            $receiver_badge = $msg['receiver_role'] === 'employer' ? 'badge-employer' : 'badge-jobseeker';
                        ?>
                        <tr>
                            <td style="color: #64748b; font-size: 0.85rem; font-weight: 500;"><?php echo str_replace(' ', '<br>', $msg['sent_date']); ?></td>
                            
                            <!-- Sender Column -->
                            <td>
                                <strong style="color: #0f172a; font-size: 0.95rem;"><?php echo htmlspecialchars($sender_name); ?></strong>
                                <span class="user-email"><?php echo htmlspecialchars($msg['sender_email']); ?></span>
                                <span class="role-badge <?php echo $sender_badge; ?>"><?php echo htmlspecialchars($msg['sender_role']); ?></span>
                            </td>
                            
                            <!-- Receiver Column -->
                            <td>
                                <strong style="color: #0f172a; font-size: 0.95rem;"><?php echo htmlspecialchars($receiver_name); ?></strong>
                                <span class="user-email"><?php echo htmlspecialchars($msg['receiver_email']); ?></span>
                                <span class="role-badge <?php echo $receiver_badge; ?>"><?php echo htmlspecialchars($msg['receiver_role']); ?></span>
                            </td>
                            
                            <!-- Message Column -->
                            <td>
                                <div class="message-content">
                                    "<?php echo nl2br(htmlspecialchars($msg['message_body'])); ?>"
                                </div>
                            </td>
                            
                            <!-- Status Column -->
                            <td>
                                <?php if ($msg['is_read']): ?>
                                    <span style="color: #10b981; font-weight: bold; font-size: 0.85rem;">✓ Read</span>
                                <?php else: ?>
                                    <span style="color: #94a3b8; font-weight: bold; font-size: 0.85rem;">• Unread</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php else: ?>
            <div style="text-align: center; padding: 50px; background: white; border-radius: 8px; border: 1px solid #e2e8f0;">
                <h3 style="color: #475569;">No messages found.</h3>
                <p style="color: #94a3b8;">Try adjusting your search terms.</p>
            </div>
        <?php endif; ?>

    </div>
</body>
</html>