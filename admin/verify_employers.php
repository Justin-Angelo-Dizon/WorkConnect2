<?php
session_start();
require_once '../includes/db_connect.php';
require_once '../includes/mailer.php'; // We will email them when approved/rejected!

// SECURITY CHECK: Kick out anyone who isn't an admin
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    header("Location: admin_login.php");
    exit();
}

// --- HANDLE APPROVE / REJECT ACTIONS ---
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && isset($_POST['emp_id'])) {
    $emp_id = intval($_POST['emp_id']);
    $action = $_POST['action'];

    // First, fetch their details so we can email them and handle files
    $stmt = $conn->prepare("SELECT u.email, ep.company_name, ep.dti_sec_doc, ep.mayors_permit_doc, ep.bir_doc 
                            FROM users u JOIN employer_profiles ep ON u.id = ep.user_id WHERE u.id = ?");
    $stmt->bind_param("i", $emp_id);
    $stmt->execute();
    $emp_data = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if ($emp_data) {
        if ($action === 'approve') {
            // Update the database
            $update_stmt = $conn->prepare("UPDATE users SET is_verified = 1 WHERE id = ?");
            $update_stmt->bind_param("i", $emp_id);
            if ($update_stmt->execute()) {
                // Send Approval Email
                $subject = "WorkConnect: Employer Account Approved!";
                $htmlBody = "
                    <div style='font-family: Arial, sans-serif; padding: 20px; border: 1px solid #e2e8f0; border-radius: 10px;'>
                        <h2 style='color: #16a34a;'>Account Verified!</h2>
                        <p>Hi <strong>{$emp_data['company_name']}</strong>,</p>
                        <p>Our admin team has reviewed your business documents and approved your account.</p>
                        <p>You can now log in to WorkConnect and start posting jobs!</p>
                        <a href='http://localhost/WorkConnect/employer/employer_login.php' style='display:inline-block; background:#0f172a; color:white; padding:10px 20px; text-decoration:none; border-radius:5px;'>Log In Now</a>
                    </div>
                ";
                sendWorkConnectEmail($emp_data['email'], $subject, $htmlBody);
                $_SESSION['flash_message'] = "<div class='alert alert-success'>{$emp_data['company_name']} has been approved.</div>";
            }
            $update_stmt->close();
            
        } elseif ($action === 'reject') {
            // BEST PRACTICE: Delete their uploaded files from your server to save space!
            $files_to_delete = [$emp_data['dti_sec_doc'], $emp_data['mayors_permit_doc'], $emp_data['bir_doc']];
            foreach ($files_to_delete as $file_path) {
                if (!empty($file_path) && file_exists($file_path)) {
                    unlink($file_path); 
                }
            }

            // Delete user from DB
            $del_prof = $conn->prepare("DELETE FROM employer_profiles WHERE user_id = ?");
            $del_prof->bind_param("i", $emp_id);
            $del_prof->execute();
            
            $del_user = $conn->prepare("DELETE FROM users WHERE id = ?");
            $del_user->bind_param("i", $emp_id);
            
            if ($del_user->execute()) {
                // Send Rejection Email
                $subject = "WorkConnect: Account Registration Update";
                $htmlBody = "
                    <div style='font-family: Arial, sans-serif; padding: 20px; border: 1px solid #e2e8f0; border-radius: 10px;'>
                        <h2 style='color: #ef4444;'>Registration Declined</h2>
                        <p>Hi <strong>{$emp_data['company_name']}</strong>,</p>
                        <p>We reviewed your registration but were unable to verify your business documents. This could be due to expired, blurry, or invalid files.</p>
                        <p>Please return to our platform and register again with clear, up-to-date business permits.</p>
                    </div>
                ";
                sendWorkConnectEmail($emp_data['email'], $subject, $htmlBody);
                $_SESSION['flash_message'] = "<div class='alert alert-error'>{$emp_data['company_name']} has been rejected and their files deleted.</div>";
            }
        }
    }

    // PRG Pattern: Redirect to avoid double-submission
    header("Location: verify_employers.php");
    exit();
}

// Fetch flash message
$message = '';
if (isset($_SESSION['flash_message'])) {
    $message = $_SESSION['flash_message'];
    unset($_SESSION['flash_message']);
}

// --- FETCH ALL PENDING EMPLOYERS ---
$query = "SELECT u.id as emp_id, u.email, u.created_at, 
                 ep.company_name, ep.dti_sec_doc, ep.mayors_permit_doc, ep.bir_doc 
          FROM users u 
          JOIN employer_profiles ep ON u.id = ep.user_id 
          WHERE u.role = 'employer' AND u.is_verified = 0 
          ORDER BY u.created_at ASC";
$result = $conn->query($query);
$pending_employers = $result->fetch_all(MYSQLI_ASSOC);

?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Verify Employers - Admin Portal</title>
    <link rel="stylesheet" href="../assets/css/admin_style.css">
</head>
<body>

<div class="admin-layout">
   <?php include 'admin_sidebar.php'; ?>

    <div class="admin-main">
        <div class="admin-topbar">
            <h1>Pending Employer Verifications</h1>
            <div class="admin-profile">👋 Hello, <?= htmlspecialchars($_SESSION['admin_name'] ?? 'Administrator') ?></div>
        </div>

        <?= $message ?>

        <?php if (count($pending_employers) > 0): ?>
            <p style="color: #64748b; margin-bottom: 20px;">Review the business documents below to ensure platform legitimacy. Click "Approve" to activate the account or "Reject" to delete it.</p>
            
            <div class="verification-grid">
                <?php foreach ($pending_employers as $emp): ?>
                    <div class="verify-card">
                        <div class="verify-header">
                            <h3><?= htmlspecialchars($emp['company_name']) ?></h3>
                            <span class="date-badge">Joined: <?= date('M d, Y', strtotime($emp['created_at'])) ?></span>
                        </div>
                        
                        <div class="verify-contact">
                            📧 <a href="mailto:<?= htmlspecialchars($emp['email']) ?>"><?= htmlspecialchars($emp['email']) ?></a>
                        </div>

                        <div class="documents-section">
                            <h4>Uploaded Documents:</h4>
                            <ul class="doc-list">
                                <li>
                                    <strong>DTI / SEC:</strong> 
                                    <a href="<?= htmlspecialchars($emp['dti_sec_doc']) ?>" target="_blank" class="btn-view-doc">📄 View File</a>
                                </li>
                                <li>
                                    <strong>Mayor's Permit:</strong> 
                                    <a href="<?= htmlspecialchars($emp['mayors_permit_doc']) ?>" target="_blank" class="btn-view-doc">📄 View File</a>
                                </li>
                                <li>
                                    <strong>BIR Form 2303:</strong> 
                                    <a href="<?= htmlspecialchars($emp['bir_doc']) ?>" target="_blank" class="btn-view-doc">📄 View File</a>
                                </li>
                            </ul>
                        </div>

                        <div class="verify-actions">
                            <form action="verify_employers.php" method="POST" onsubmit="return confirm('Approve this employer? They will be granted access immediately.');">
                                <input type="hidden" name="emp_id" value="<?= $emp['emp_id'] ?>">
                                <input type="hidden" name="action" value="approve">
                                <button type="submit" class="btn-approve">✔️ Approve</button>
                            </form>

                            <form action="verify_employers.php" method="POST" onsubmit="return confirm('REJECT this employer? This will DELETE their account and files permanently.');">
                                <input type="hidden" name="emp_id" value="<?= $emp['emp_id'] ?>">
                                <input type="hidden" name="action" value="reject">
                                <button type="submit" class="btn-reject">❌ Reject & Delete</button>
                            </form>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php else: ?>
            <div style="background: white; padding: 50px; text-align: center; border-radius: 10px; border: 1px dashed #cbd5e1;">
                <h2 style="color: #475569;">You're all caught up!</h2>
                <p style="color: #94a3b8;">There are currently no employer accounts waiting for verification.</p>
            </div>
        <?php endif; ?>

    </div>
</div>

</body>
</html>