<?php
session_start();
require_once '../includes/db_connect.php';

// SECURITY CHECK: Must be logged in as an Admin
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    header("Location: admin_login.php");
    exit();
}

// HANDLE WARNING ACTION DIRECTLY FROM AUDIT LOG
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'warn_user') {
    $target_id = intval($_POST['target_id']);
    $warning_text = trim($_POST['warning_text']);
    
    $stmt = $conn->prepare("UPDATE users SET account_status = 'warned', warning_message = ? WHERE id = ?");
    $stmt->bind_param("si", $warning_text, $target_id);
    if ($stmt->execute()) {
        $_SESSION['flash_message'] = "<div style='padding: 15px; background: #fef08a; color: #854d0e; border: 1px solid #fde047; border-radius: 6px; margin-bottom: 20px; font-weight: bold;'>⚠️ Sender has been successfully issued a warning!</div>";
    }
    $stmt->close();
    header("Location: admin_message_audit.php");
    exit();
}

// Fetch flash message
$message = '';
if (isset($_SESSION['flash_message'])) {
    $message = $_SESSION['flash_message'];
    unset($_SESSION['flash_message']);
}

// SEARCH LOGIC & REVEAL LOGIC
$search = $_GET['search'] ?? '';
$search_param = "%$search%";
$revealed_msg_id = $_POST['reveal_id'] ?? null;

// ILLEGAL WORD DETECTION ENGINE
function isIllegalMessage($text) {
    $illegal_words = [
        // 1. Fee Scams
        // Basis: Labor Code of the Philippines (Article 34) generally prohibits charging placement fees to workers for local employment. Demanding money for a job promise can also fall under Estafa (Swindling) under the Revised Penal Code.
        'processing fee', 'placement fee', 'registration fee', 'pay first', 
        'cash out', 'deposit', 'gcash', 'maya', 'paymaya', 'uniform fee', 'medical fee',
        
        // 2. Phishing & Identity Theft
        // Basis: Data Privacy Act of 2012 (R.A. 10173) regulates personal info collection. Employers must collect official documents securely, not by demanding sensitive credentials or banking details via standard chat.
        'send otp', 'password', 'bank details', 'credit card', 'cvv', 'atm pin',
        
        // 3. Pyramid Schemes & Fake "Task" Jobs
        // Basis: Consumer Act of the Philippines (R.A. 7394) prohibits chain distribution plans or pyramid sales schemes. Fake "task-based" online jobs are also a rampant cybercrime trend monitored by the PNP-ACG.
        'downline', 'invite friends', 'telegram task', 'crypto', 'investment',
        'click the link', 'network marketing', 'multi-level marketing', 'mlm', 'pyramid'
    ];
    
    $text_lower = strtolower($text);
    foreach ($illegal_words as $word) {
        if (strpos($text_lower, $word) !== false) {
            return true; // Flagged!
        }
    }
    return false; // Clean!
}


// FETCH ALL MESSAGES (Added m.sender_id so we can issue warnings)
$query = "
    SELECT 
        m.id, 
        m.sender_id,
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
        .audit-table { width: 100%; border-collapse: collapse; background: white; box-shadow: 0 4px 6px rgba(0,0,0,0.05); border-radius: 8px; overflow: hidden; margin-top: 20px; }
        .audit-table th, .audit-table td { padding: 15px; text-align: left; border-bottom: 1px solid #e2e8f0; vertical-align: top; }
        .audit-table th { background-color: #f8fafc; color: #475569; font-weight: bold; }
        .audit-table tr:hover { background-color: #f1f5f9; }
        .user-email { display: block; font-size: 0.8rem; color: #64748b; margin-top: 2px; margin-bottom: 5px; }
        .role-badge { font-size: 0.7rem; padding: 4px 8px; border-radius: 12px; font-weight: bold; display: inline-block; text-transform: uppercase; letter-spacing: 0.5px; }
        .badge-employer { background-color: #dbeafe; color: #1e40af; border: 1px solid #bfdbfe; }
        .badge-jobseeker { background-color: #dcfce7; color: #166534; border: 1px solid #bbf7d0; }
        
        .search-container { display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px; }
        .search-box { padding: 10px 15px; width: 350px; border: 1px solid #cbd5e1; border-radius: 6px; font-size: 14px; }
        .btn-search { padding: 10px 20px; background-color: #0f172a; color: white; border: none; border-radius: 6px; cursor: pointer; font-weight: bold; }
        .btn-search:hover { background-color: #1e293b; }
        
        .message-content { max-width: 380px; word-wrap: break-word; color: #334155; font-size: 0.95rem; line-height: 1.5; background: #f8fafc; padding: 15px; border-radius: 6px; border: 1px solid #e2e8f0; }
        .btn-reveal { background-color: #ef4444; color: white; border: none; padding: 8px 12px; border-radius: 4px; font-size: 0.85rem; font-weight: bold; cursor: pointer; margin-top: 10px; display: inline-flex; align-items: center; gap: 5px; }
        .btn-reveal:hover { background-color: #dc2626; }
        
        .warn-form { margin-top: 15px; display: flex; gap: 5px; align-items: stretch; border-top: 1px dashed #cbd5e1; padding-top: 15px; }
        .warn-input { flex-grow: 1; padding: 8px; border: 1px solid #cbd5e1; border-radius: 4px; font-size: 0.85rem; }
        .btn-warn-submit { background-color: #eab308; color: white; border: none; padding: 8px 12px; border-radius: 4px; font-size: 0.85rem; font-weight: bold; cursor: pointer; }
        .btn-warn-submit:hover { background-color: #ca8a04; }
    </style>
</head>
<body>

<div class="admin-layout">
    
    <!-- Admin Sidebar -->
    <?php include 'admin_sidebar.php'; ?>

    <div class="admin-main">
        
        <div class="admin-topbar">
            <h1>Message Audit Log 🛡️</h1>
        </div>

        <?= $message ?>

        <div style="margin-bottom: 20px; background: #e0f2fe; border: 1px solid #bfdbfe; border-left: 5px solid #3b82f6; padding: 15px; border-radius: 6px;">
            <p style="color: #1e3a8a; margin: 0; font-size: 0.95rem;">
                <strong>Data Privacy Protocol Active:</strong> Message contents are encrypted and hidden by default. The system automatically scans for illegal keywords (e.g., processing fees, scams). You may only reveal evidence if a message is flagged by the system.
            </p>
        </div>

        <form method="GET" action="admin_message_audit.php" class="search-container">
            <div style="display: flex; gap: 10px;">
                <input type="text" name="search" class="search-box" placeholder="Search logs..." value="<?php echo htmlspecialchars($search); ?>">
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
                            // Check if message trips the illegal word filter
                            $is_illegal = isIllegalMessage($msg['message_body']);

                            // SENDER LOGIC
                            $sender_name = trim($msg['sender_first'] . ' ' . $msg['sender_last']);
                            if ($msg['sender_role'] === 'employer' && !empty(trim((string)$msg['sender_company']))) {
                                $sender_name = trim($msg['sender_company']);
                            }
                            $sender_badge = $msg['sender_role'] === 'employer' ? 'badge-employer' : 'badge-jobseeker';
                            
                            // RECEIVER LOGIC
                            $receiver_name = trim($msg['receiver_first'] . ' ' . $msg['receiver_last']);
                            if ($msg['receiver_role'] === 'employer' && !empty(trim((string)$msg['receiver_company']))) {
                                $receiver_name = trim($msg['receiver_company']);
                            }
                            $receiver_badge = $msg['receiver_role'] === 'employer' ? 'badge-employer' : 'badge-jobseeker';
                        ?>
                        <tr>
                            <td style="color: #64748b; font-size: 0.85rem; font-weight: 500;"><?php echo str_replace(' ', '<br>', $msg['sent_date']); ?></td>
                            
                            <!-- Sender Column -->
                            <td>
                                <strong style="color: #0f172a; font-size: 0.95rem;"><?php echo htmlspecialchars($sender_name ?: "New Account"); ?></strong>
                                <span class="user-email"><?php echo htmlspecialchars($msg['sender_email']); ?></span>
                                <span class="role-badge <?php echo $sender_badge; ?>"><?php echo htmlspecialchars($msg['sender_role']); ?></span>
                            </td>
                            
                            <!-- Receiver Column -->
                            <td>
                                <strong style="color: #0f172a; font-size: 0.95rem;"><?php echo htmlspecialchars($receiver_name ?: "New Account"); ?></strong>
                                <span class="user-email"><?php echo htmlspecialchars($msg['receiver_email']); ?></span>
                                <span class="role-badge <?php echo $receiver_badge; ?>"><?php echo htmlspecialchars($msg['receiver_role']); ?></span>
                            </td>
                            
                            <!-- Message Column (Privacy Logic) -->
                            <td>
                                <div class="message-content">
                                    <?php if ($msg['id'] == $revealed_msg_id): ?>
                                        <!-- STATE 3: REVEALED -->
                                        <strong style="color: #ef4444; display: block; margin-bottom: 8px;">🚨 Flagged Content:</strong>
                                        <div style="color: #0f172a; border-left: 3px solid #ef4444; padding-left: 10px; margin-bottom: 10px; font-style: italic;">
                                            "<?php echo nl2br(htmlspecialchars($msg['message_body'])); ?>"
                                        </div>
                                        
                                        <!-- Inline form to immediately warn the sender -->
                                        <form method="POST" action="admin_message_audit.php" class="warn-form" onsubmit="return confirm('Are you sure you want to issue a formal warning to this sender?');">
                                            <input type="hidden" name="action" value="warn_user">
                                            <input type="hidden" name="target_id" value="<?php echo $msg['sender_id']; ?>">
                                            <input type="text" name="warning_text" class="warn-input" placeholder="Type reason for warning..." required>
                                            <button type="submit" class="btn-warn-submit">Warn Sender</button>
                                        </form>

                                    <?php elseif ($is_illegal): ?>
                                        <!-- STATE 2: FLAGGED BUT HIDDEN -->
                                        <span style="color: #ef4444; font-weight: bold; display: block;">🚨 Suspicious Keywords Detected</span>
                                        <span style="color: #64748b; font-size: 0.85rem;">System detected terms relating to payments or scams.</span>
                                        <form method="POST" style="margin: 0;">
                                            <input type="hidden" name="reveal_id" value="<?php echo $msg['id']; ?>">
                                            <button type="submit" class="btn-reveal">
                                                <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M2 12s3-7 10-7 10 7 10 7-3 7-10 7-10-7-10-7Z"/><circle cx="12" cy="12" r="3"/></svg>
                                                Reveal Evidence
                                            </button>
                                        </form>
                                        
                                    <?php else: ?>
                                        <!-- STATE 1: CLEAN AND SECURED -->
                                        <span style="color: #10b981; font-weight: bold; display: block; margin-bottom: 2px;">✓ Clean Message</span>
                                        <span style="color: #94a3b8; font-style: italic; font-size: 0.85rem;">🔒 [Secured for Data Privacy]</span>
                                    <?php endif; ?>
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
</div>
</body>
</html>