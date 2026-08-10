<?php
// jobseeker_inbox.php
session_start();
require_once '../includes/db_connect.php';

// SECURITY CHECK: Must be logged in
if (!isset($_SESSION['jobseeker_id']) || $_SESSION['role'] !== 'jobseeker') {
    header("Location: jobseeker_login.php");
    exit();
}

$jobseeker_id = $_SESSION['jobseeker_id'];
// Using 'chat_with' to stay consistent with the employer side
$active_chat_user_id = isset($_GET['chat_with']) ? (int)$_GET['chat_with'] : 0;

// HANDLE SENDING A NEW MESSAGE
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['message_body']) && isset($_POST['receiver_id'])) {
    $message_body = trim($_POST['message_body']);
    $receiver_id = (int)$_POST['receiver_id'];
    
    if (!empty($message_body)) {
        $insert_stmt = $conn->prepare("INSERT INTO messages (sender_id, receiver_id, message_body) VALUES (?, ?, ?)");
        $insert_stmt->bind_param("iis", $jobseeker_id, $receiver_id, $message_body);
        $insert_stmt->execute();
        $insert_stmt->close();
        
        // Redirect to avoid form resubmission on refresh
        header("Location: jobseeker_inbox.php?chat_with=" . $receiver_id);
        exit();
    }
}

// FETCH SIDEBAR CONTACTS (With Unread Count & Logo)
$contacts_query = "
    SELECT DISTINCT u.id AS employer_id, 
           COALESCE(ep.company_name, 'Company Name Not Set') AS company_name,
           ep.logo_path,
           (SELECT COUNT(*) FROM messages WHERE sender_id = u.id AND receiver_id = ? AND is_read = 0) AS unread_count
    FROM users u
    LEFT JOIN employer_profiles ep ON u.id = ep.user_id
    JOIN messages m ON (m.sender_id = u.id OR m.receiver_id = u.id)
    WHERE (m.sender_id = ? OR m.receiver_id = ?) AND u.id != ?
";
$contacts_stmt = $conn->prepare($contacts_query);
$contacts_stmt->bind_param("iiii", $jobseeker_id, $jobseeker_id, $jobseeker_id, $jobseeker_id);
$contacts_stmt->execute();
$contacts_result = $contacts_stmt->get_result();

// FETCH CHAT HISTORY
$chat_history = [];
$chat_user_name = "Select a conversation";
$chat_user_logo = '../assets/images/default_company.png'; // Default for the header

if ($active_chat_user_id > 0) {
    // 1. MARK UNREAD MESSAGES AS READ IMMEDIATELY
    $read_stmt = $conn->prepare("UPDATE messages SET is_read = 1 WHERE sender_id = ? AND receiver_id = ? AND is_read = 0");
    $read_stmt->bind_param("ii", $active_chat_user_id, $jobseeker_id);
    $read_stmt->execute();
    $read_stmt->close();

    // 2. Get the name AND logo of the company we are chatting with
    $name_stmt = $conn->prepare("SELECT company_name, logo_path FROM employer_profiles WHERE user_id = ?");
    $name_stmt->bind_param("i", $active_chat_user_id);
    $name_stmt->execute();
    $name_result = $name_stmt->get_result();
    
    if ($name_row = $name_result->fetch_assoc()) {
        $chat_user_name = $name_row['company_name'];
        
        // Format the header logo path
        if (!empty($name_row['logo_path'])) {
            if (strpos($name_row['logo_path'], '../') !== 0) {
                $chat_user_logo = '../' . ltrim($name_row['logo_path'], '/');
            } else {
                $chat_user_logo = $name_row['logo_path'];
            }
        }
    } else {
        $chat_user_name = "Employer"; 
    }
    $name_stmt->close();

    // 3. Get the actual messages
    $history_query = "
        SELECT sender_id, message_body, DATE_FORMAT(sent_at, '%b %d, %h:%i %p') as formatted_time 
        FROM messages 
        WHERE (sender_id = ? AND receiver_id = ?) OR (sender_id = ? AND receiver_id = ?)
        ORDER BY sent_at ASC
    ";
    $history_stmt = $conn->prepare($history_query);
    $history_stmt->bind_param("iiii", $jobseeker_id, $active_chat_user_id, $active_chat_user_id, $jobseeker_id);
    $history_stmt->execute();
    $history_result = $history_stmt->get_result();
    
    while ($msg = $history_result->fetch_assoc()) {
        $chat_history[] = $msg;
    }
    $history_stmt->close();
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Inbox - WorkConnect</title>
    <link rel="stylesheet" href="../assets/css/jobseeker_style.css">
</head>
<body class="jobseeker-body-bg">

    <?php include 'jobseeker_navbar.php'; ?>

    <div class="dashboard-wrapper">
        <div class="dashboard-header" style="margin-bottom: 20px;">
            <h1 style="color: var(--jobseeker-primary, #0d9488);">Messages</h1>
            <p>Communicate directly with employers regarding your applications.</p>
        </div>

        <div class="inbox-container">
            
            <div class="inbox-sidebar">
                <div class="chat-header" style="display: flex; justify-content: space-between; align-items: center;">
                    <span>Companies</span>
                </div>
                
                <div class="contact-list" id="contactList">
                    <?php if ($contacts_result->num_rows > 0): ?>
                        <?php while ($contact = $contacts_result->fetch_assoc()): ?>
                            <?php
                                // Format the sidebar logo path
                                $db_logo = $contact['logo_path'];
                                $logo_src = '../assets/images/default_company.png'; 
                                if (!empty($db_logo)) {
                                    if (strpos($db_logo, '../') !== 0) {
                                        $logo_src = '../' . ltrim($db_logo, '/');
                                    } else {
                                        $logo_src = $db_logo;
                                    }
                                }
                            ?>
                            <a href="jobseeker_inbox.php?chat_with=<?= $contact['employer_id'] ?>" 
                               class="contact-item <?= ($active_chat_user_id == $contact['employer_id']) ? 'active-contact' : '' ?>">
                                
                                <div style="display: flex; align-items: center; gap: 12px;">
                                    <img src="<?= htmlspecialchars($logo_src) ?>" alt="Logo" class="inbox-sidebar-logo">
                                    <div class="contact-name"><?= htmlspecialchars($contact['company_name']) ?></div>
                                </div>
                                
                                <?php if ($contact['unread_count'] > 0): ?>
                                    <span class="unread-badge"><?= $contact['unread_count'] ?></span>
                                <?php endif; ?>

                            </a>
                        <?php endwhile; ?>
                    <?php else: ?>
                        <div class="no-contacts">No messages yet. Apply for a job to start a conversation!</div>
                    <?php endif; ?>
                </div>
            </div>

            <div class="inbox-main">
                <div class="chat-header-main" style="display: flex; align-items: center; gap: 12px;">
                    <?php if ($active_chat_user_id > 0): ?>
                        <img src="<?= htmlspecialchars($chat_user_logo) ?>" alt="Company Logo" class="inbox-header-logo">
                    <?php endif; ?>
                    <span><?= htmlspecialchars($chat_user_name) ?></span>
                </div>
                
                <div class="chat-history" id="chatBox">
                    <?php if ($active_chat_user_id > 0): ?>
                        <?php if (empty($chat_history)): ?>
                            <div class="empty-chat-msg">Send a message to start the conversation.</div>
                        <?php else: ?>
                            <?php foreach ($chat_history as $msg): ?>
                                <?php 
                                    $is_sender = ($msg['sender_id'] == $jobseeker_id); 
                                    $bubble_class = $is_sender ? 'msg-sent' : 'msg-received';
                                ?>
                                <div class="message-wrapper <?= $is_sender ? 'wrapper-sent' : 'wrapper-received' ?>">
                                    <div class="message-bubble <?= $bubble_class ?>">
                                        <?= nl2br(htmlspecialchars($msg['message_body'])) ?>
                                        <div class="chat-timestamp"><?= $msg['formatted_time'] ?></div>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    <?php else: ?>
                        <div class="empty-chat-msg">Select a company from the sidebar to view messages.</div>
                    <?php endif; ?>
                </div>

                <?php if ($active_chat_user_id > 0): ?>
                    <form action="jobseeker_inbox.php" method="POST" class="chat-input-area">
                        <input type="hidden" name="receiver_id" value="<?= $active_chat_user_id ?>">
                        <input type="text" name="message_body" class="chat-input" placeholder="Type your message here..." required autocomplete="off">
                        <button type="submit" class="btn-send-chat">Send</button>
                    </form>
                <?php endif; ?>
            </div>

        </div>
    </div>

    <script src="../assets/js/navbar.js"></script>
    <script>
        var chatBox = document.getElementById('chatBox');
        if (chatBox) {
            chatBox.scrollTop = chatBox.scrollHeight;
        }

        // AUTO-REFRESH FUNCTION (Short Polling)
        function refreshInbox() {
            fetch(window.location.href)
                .then(response => response.text())
                .then(html => {
                    const parser = new DOMParser();
                    const doc = parser.parseFromString(html, 'text/html');
                    
                    // 1. Update the Contacts Sidebar
                    const newContactList = doc.getElementById('contactList');
                    const currentContactList = document.getElementById('contactList');
                    if(newContactList && currentContactList) {
                        currentContactList.innerHTML = newContactList.innerHTML;
                    }

                    // 2. Update the Active Chat Window
                    const newChatBox = doc.getElementById('chatBox');
                    const currentChatBox = document.getElementById('chatBox');
                    
                    if(newChatBox && currentChatBox) {
                        // Smart scroll: Only snap to bottom if the user is already at the bottom
                        let isScrolledToBottom = currentChatBox.scrollHeight - currentChatBox.clientHeight <= currentChatBox.scrollTop + 50;
                        
                        currentChatBox.innerHTML = newChatBox.innerHTML;
                        
                        if (isScrolledToBottom) {
                            currentChatBox.scrollTop = currentChatBox.scrollHeight;
                        }
                    }
                })
                .catch(error => {
                    console.error('Error auto-refreshing inbox:', error);
                });
        }

        // Run the refresh function every 5 seconds (5000 milliseconds)
        setInterval(refreshInbox, 5000);
    </script>
</body>
</html>