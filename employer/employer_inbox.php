<?php
// employer_inbox.php
session_start();
require_once '../includes/db_connect.php';

// Security Check
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'employer') {
    header("Location: employer_login.php");
    exit();
}

$employer_id = $_SESSION['user_id'];
$active_chat_user_id = isset($_GET['chat_with']) ? (int)$_GET['chat_with'] : 0;

// HANDLE SENDING A MESSAGE
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['message_body']) && isset($_POST['receiver_id'])) {
    $message_body = trim($_POST['message_body']);
    $receiver_id = (int)$_POST['receiver_id'];
    
    if (!empty($message_body)) {
        $insert_stmt = $conn->prepare("INSERT INTO messages (sender_id, receiver_id, message_body) VALUES (?, ?, ?)");
        $insert_stmt->bind_param("iis", $employer_id, $receiver_id, $message_body);
        $insert_stmt->execute();
        $insert_stmt->close();
        
        // Redirect to avoid form resubmission on refresh
        header("Location: employer_inbox.php?chat_with=" . $receiver_id);
        exit();
    }
}

// FETCH SIDEBAR CONTACTS (With Unread Count & Profile Picture)
$contacts_query = "
    SELECT DISTINCT u.id AS jobseeker_id, u.first_name, u.last_name,
           (SELECT COUNT(*) FROM messages WHERE sender_id = u.id AND receiver_id = ? AND is_read = 0) AS unread_count,
           (SELECT profile_picture FROM jobseeker_profiles WHERE user_id = u.id LIMIT 1) AS profile_picture
    FROM users u
    JOIN messages m ON (m.sender_id = u.id OR m.receiver_id = u.id)
    WHERE (m.sender_id = ? OR m.receiver_id = ?) AND u.id != ?
";
$contacts_stmt = $conn->prepare($contacts_query);
$contacts_stmt->bind_param("iiii", $employer_id, $employer_id, $employer_id, $employer_id); 
$contacts_stmt->execute();
$contacts_result = $contacts_stmt->get_result();

// FETCH CHAT HISTORY & ACTIVE USER INFO
$chat_history = [];
$chat_user_name = "Select a conversation";
$chat_user_pic = "";

if ($active_chat_user_id > 0) {
    // 1. MARK UNREAD MESSAGES AS READ IMMEDIATELY
    $read_stmt = $conn->prepare("UPDATE messages SET is_read = 1 WHERE sender_id = ? AND receiver_id = ? AND is_read = 0");
    $read_stmt->bind_param("ii", $active_chat_user_id, $employer_id);
    $read_stmt->execute();
    $read_stmt->close();

    // 2. Get the name and profile picture of the person
    $name_stmt = $conn->prepare("
        SELECT first_name, last_name, 
               (SELECT profile_picture FROM jobseeker_profiles WHERE user_id = users.id LIMIT 1) as profile_picture
        FROM users 
        WHERE id = ?
    ");
    $name_stmt->bind_param("i", $active_chat_user_id);
    $name_stmt->execute();
    $name_result = $name_stmt->get_result();
    if ($name_row = $name_result->fetch_assoc()) {
        $chat_user_name = $name_row['first_name'] . ' ' . $name_row['last_name'];
        $chat_user_pic = $name_row['profile_picture'];
    }
    $name_stmt->close();

    // Setup active user avatar fallback
    $active_user_default_avatar = "https://ui-avatars.com/api/?name=" . urlencode($chat_user_name) . "&background=random";
    $active_user_display_pic = !empty($chat_user_pic) ? htmlspecialchars($chat_user_pic) : $active_user_default_avatar;

    // 3. Get the actual messages
    $history_query = "
        SELECT sender_id, message_body, DATE_FORMAT(sent_at, '%b %d, %h:%i %p') as formatted_time 
        FROM messages 
        WHERE (sender_id = ? AND receiver_id = ?) OR (sender_id = ? AND receiver_id = ?)
        ORDER BY sent_at ASC
    ";
    $history_stmt = $conn->prepare($history_query);
    $history_stmt->bind_param("iiii", $employer_id, $active_chat_user_id, $active_chat_user_id, $employer_id);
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
    <title>Employer Inbox - WorkConnect</title>
    <link rel="stylesheet" href="../assets/css/style.css">
    <link rel="stylesheet" href="../assets/css/employer_style.css">
</head>
<body class="employer-body-bg">

  <?php include 'employer_navbar.php'; ?>

    <div class="dashboard-wrapper">
        <div class="inbox-container">
            
            <div class="inbox-sidebar">
                <div class="chat-header" style="display: flex; justify-content: space-between; align-items: center;">
                    <span>Conversations</span>
                </div>

                <div class="contact-list" id="contactList">
                    <?php if ($contacts_result->num_rows > 0): ?>
                        <?php while ($contact = $contacts_result->fetch_assoc()): ?>
                            <?php 
                                // Sidebar Avatar Fallback
                                $contact_default = "https://ui-avatars.com/api/?name=" . urlencode($contact['first_name'] . ' ' . $contact['last_name']) . "&background=random";
                                $contact_pic = !empty($contact['profile_picture']) ? htmlspecialchars($contact['profile_picture']) : $contact_default;
                            ?>
                            <a href="employer_inbox.php?chat_with=<?= $contact['jobseeker_id'] ?>" 
                               class="contact-item <?= ($active_chat_user_id == $contact['jobseeker_id']) ? 'active-contact' : '' ?>" style="display: flex; align-items: center; justify-content: space-between;">
                                
                                <div style="display: flex; align-items: center; gap: 10px;">
                                    <img src="<?= $contact_pic ?>" alt="Avatar" style="width: 35px; height: 35px; border-radius: 50%; object-fit: cover;">
                                    <div class="contact-name"><?= htmlspecialchars($contact['first_name'] . ' ' . $contact['last_name']) ?></div>
                                </div>
                                
                                <?php if ($contact['unread_count'] > 0): ?>
                                    <span class="unread-badge"><?= $contact['unread_count'] ?></span>
                                <?php endif; ?>
                                
                            </a>
                        <?php endwhile; ?>
                    <?php else: ?>
                        <div class="no-contacts">No active conversations.</div>
                    <?php endif; ?>
                </div>
            </div>

            <div class="inbox-main">
                <div class="chat-header-main" style="display: flex; align-items: center; gap: 15px;">
                    <?php if ($active_chat_user_id > 0): ?>
                        <img src="<?= $active_user_display_pic ?>" alt="User Avatar" style="width: 40px; height: 40px; border-radius: 50%; object-fit: cover; border: 2px solid #008080;">
                    <?php endif; ?>
                    <?= htmlspecialchars($chat_user_name) ?>
                </div>
                
                <div class="chat-history" id="chatBox">
                    <?php if ($active_chat_user_id > 0): ?>
                        <?php if (empty($chat_history)): ?>
                            <div class="empty-chat-msg">Send a message to start the conversation.</div>
                        <?php else: ?>
                            <?php foreach ($chat_history as $msg): ?>
                                <?php 
                                    $is_sender = ($msg['sender_id'] == $employer_id); 
                                    $bubble_class = $is_sender ? 'msg-sent' : 'msg-received';
                                ?>
                                <div class="message-wrapper <?= $is_sender ? 'wrapper-sent' : 'wrapper-received' ?>" style="display: flex; align-items: flex-end; gap: 8px; <?= $is_sender ? 'justify-content: flex-end;' : '' ?>">
                                    
                                    <?php if (!$is_sender): ?>
                                        <img src="<?= $active_user_display_pic ?>" alt="Avatar" style="width: 28px; height: 28px; border-radius: 50%; object-fit: cover; margin-bottom: 5px;">
                                    <?php endif; ?>

                                    <div class="message-bubble <?= $bubble_class ?>">
                                        <?= nl2br(htmlspecialchars($msg['message_body'])) ?>
                                        <div class="chat-timestamp"><?= $msg['formatted_time'] ?></div>
                                    </div>
                                    
                                </div>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    <?php else: ?>
                        <div class="empty-chat-msg">Select a contact from the sidebar to view messages.</div>
                    <?php endif; ?>
                </div>

                <?php if ($active_chat_user_id > 0): ?>
                    <form action="employer_inbox.php" method="POST" class="chat-input-area">
                        <input type="hidden" name="receiver_id" value="<?= $active_chat_user_id ?>">
                        <input type="text" name="message_body" class="chat-input" placeholder="Type a message..." required autocomplete="off">
                        <button type="submit" class="btn-send-chat">Send</button>
                    </form>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <script src="../assets/js/employer_sidebar.js"></script>
    
    <script>
        // Auto-scroll to bottom of chat on page load
        var chatBox = document.getElementById("chatBox");
        if(chatBox) {
            chatBox.scrollTop = chatBox.scrollHeight;
        }

        // AUTO-REFRESH FUNCTION (Short Polling)
        function refreshInbox() {
            // Fetch the exact same page URL silently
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
                        // Only scroll to bottom if a NEW message arrived to prevent annoying jumps while reading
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

        // Run the refresh function every 10 seconds (10000 milliseconds)
        setInterval(refreshInbox, 10000);
    </script>
</body>
</html>