<?php
session_start();
require_once '../includes/db_connect.php';
require_once '../includes/mailer.php';

// SECURITY CHECK
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    header("Location: admin_login.php");
    exit();
}

// Ensure an ID is passed
if (!isset($_GET['id']) && !isset($_POST['report_id'])) {
    header("Location: manage_reports.php");
    exit();
}

$report_id = isset($_GET['id']) ? intval($_GET['id']) : intval($_POST['report_id']);

// --- 1. HANDLE ADMIN ACTIONS (POST) ---
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    $action = $_POST['action'];
    $reported_type = $_POST['reported_type'];   
    $reported_id = intval($_POST['reported_id']);
    
    $conn->begin_transaction();
    try {
        if ($action === 'dismiss') {
            $conn->query("UPDATE reports SET status = 'Dismissed' WHERE id = $report_id");
            $_SESSION['flash_message'] = "<div class='alert alert-success'>Report dismissed successfully.</div>";
            
        } elseif ($action === 'resolve_only') {
            $conn->query("UPDATE reports SET status = 'Resolved' WHERE id = $report_id");
            $_SESSION['flash_message'] = "<div class='alert alert-success'>Report marked as resolved.</div>";
            
        } elseif ($action === 'delete_job' && $reported_type === 'Job') {
            $del_job = $conn->prepare("DELETE FROM jobs WHERE id = ?");
            $del_job->bind_param("i", $reported_id);
            $del_job->execute();
            
            $conn->query("UPDATE reports SET status = 'Resolved' WHERE id = $report_id");
            $_SESSION['flash_message'] = "<div class='alert alert-success'>The job posting was deleted and the report was resolved.</div>";
            
        } elseif ($action === 'ban_user' && in_array($reported_type, ['Employer', 'Jobseeker'])) {
            $del_user = $conn->prepare("DELETE FROM users WHERE id = ?");
            $del_user->bind_param("i", $reported_id);
            $del_user->execute();
            
            $conn->query("UPDATE reports SET status = 'Resolved' WHERE id = $report_id");
            $_SESSION['flash_message'] = "<div class='alert alert-success'>The user has been permanently banned from WorkConnect.</div>";
            
        } elseif ($action === 'reset_status' && $reported_type === 'Bug') {
            // NEW FEATURE: Handle the Employment Status Appeal
            // 1. Change the past application from Hired to Resigned so the employer knows
            $update_app = $conn->prepare("UPDATE applications SET status = 'Resigned' WHERE jobseeker_id = ? AND status = 'Hired'");
            $update_app->bind_param("i", $reported_id);
            $update_app->execute();

            // 2. Change their profile status back to Unemployed
            $update_prof = $conn->prepare("UPDATE jobseeker_profiles SET employment_status = 'Unemployed' WHERE user_id = ?");
            $update_prof->bind_param("i", $reported_id);
            $update_prof->execute();

            // 3. Resolve the ticket
            $conn->query("UPDATE reports SET status = 'Resolved' WHERE id = $report_id");
            $_SESSION['flash_message'] = "<div class='alert alert-success'>The Jobseeker's 'Hired' tag was removed. They can now apply to full-time jobs again.</div>";
        }
        
        $conn->commit();
    } catch (Exception $e) {
        $conn->rollback();
        $_SESSION['flash_message'] = "<div class='alert alert-error'>Database error processing action.</div>";
    }
    
    // PRG Pattern
    header("Location: report_details.php?id=" . $report_id);
    exit();
}

// --- 2. FETCH REPORT DATA ---
$query = "
    SELECT r.*, u.first_name, u.last_name, u.email as reporter_email 
    FROM reports r
    JOIN users u ON r.reporter_id = u.id
    WHERE r.id = ?
";
$stmt = $conn->prepare($query);
$stmt->bind_param("i", $report_id);
$stmt->execute();
$report = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$report) {
    die("Report not found.");
}

// --- 3. FETCH CONTEXT (What exactly was reported?) ---
$context_name = "Unknown or Deleted";
$context_details = "";

if ($report['reported_type'] === 'Job') {
    $ctx_stmt = $conn->prepare("SELECT title, company_name FROM jobs JOIN users ON jobs.employer_id = users.id WHERE jobs.id = ?");
    $ctx_stmt->bind_param("i", $report['reported_id']);
    $ctx_stmt->execute();
    $ctx_res = $ctx_stmt->get_result()->fetch_assoc();
    if ($ctx_res) {
        $context_name = "Job Posting: " . $ctx_res['title'];
        $context_details = "Posted by: " . $ctx_res['company_name'];
    }
    $ctx_stmt->close();
} elseif (in_array($report['reported_type'], ['Employer', 'Jobseeker', 'Bug'])) {
    // If it is an Employer, Jobseeker, OR a Bug tied to a specific User ID (like our appeal)
    if (!empty($report['reported_id'])) {
        $ctx_stmt = $conn->prepare("SELECT first_name, last_name, email FROM users WHERE id = ?");
        $ctx_stmt->bind_param("i", $report['reported_id']);
        $ctx_stmt->execute();
        $ctx_res = $ctx_stmt->get_result()->fetch_assoc();
        if ($ctx_res) {
            $prefix = ($report['reported_type'] === 'Bug') ? "User Appeal: " : "User: ";
            $context_name = $prefix . $ctx_res['first_name'] . " " . $ctx_res['last_name'];
            $context_details = "Email: " . $ctx_res['email'];
        }
        $ctx_stmt->close();
    } else {
        $context_name = "System Issue / General Bug";
        $context_details = "No specific entity targeted.";
    }
}

// Fetch Flash Message
$message = '';
if (isset($_SESSION['flash_message'])) {
    $message = $_SESSION['flash_message'];
    unset($_SESSION['flash_message']);
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Report Details - Admin</title>
    <link rel="stylesheet" href="../assets/css/admin_style.css">
    <style>
        .report-card { background: white; padding: 30px; border-radius: 10px; box-shadow: 0 4px 6px rgba(0,0,0,0.05); border-top: 4px solid #f59e0b; margin-bottom: 30px; }
        .report-meta { display: flex; gap: 30px; margin-bottom: 20px; padding-bottom: 20px; border-bottom: 1px solid #e2e8f0; }
        .meta-item { display: flex; flex-direction: column; }
        .meta-label { font-size: 0.85rem; color: #64748b; text-transform: uppercase; font-weight: bold; margin-bottom: 5px; }
        .meta-value { font-size: 1.1rem; color: #0f172a; font-weight: bold; }
        
        .reason-box { background: #f8fafc; padding: 20px; border-radius: 8px; border: 1px solid #cbd5e1; font-size: 1rem; color: #334155; line-height: 1.6; margin-bottom: 30px; }
        
        .action-panel { display: flex; gap: 15px; flex-wrap: wrap; background: #f1f5f9; padding: 20px; border-radius: 8px; border: 1px dashed #94a3b8; }
        .action-panel form { margin: 0; }
        
        .btn-action { padding: 10px 20px; border: none; border-radius: 6px; font-weight: bold; cursor: pointer; font-size: 0.95rem; }
        .btn-resolve { background: #10b981; color: white; }
        .btn-dismiss { background: #64748b; color: white; }
        .btn-severe { background: #ef4444; color: white; }
        .btn-warning { background: #f59e0b; color: white; }
        
        .badge { padding: 4px 10px; border-radius: 20px; font-size: 0.85rem; font-weight: bold; }
        .bg-pending { background: #fef3c7; color: #b45309; }
        .bg-resolved { background: #dcfce7; color: #166534; }
        .bg-dismissed { background: #f1f5f9; color: #475569; }
    </style>
</head>
<body>

<div class="admin-layout">
  <?php include 'admin_sidebar.php'; ?>

    <div class="admin-main">
        <div class="admin-topbar">
            <h1>Ticket #<?= str_pad($report['id'], 4, '0', STR_PAD_LEFT) ?></h1>
            <a href="manage_reports.php" style="color: #3b82f6; text-decoration: none; font-weight: bold;">&larr; Back to Inbox</a>
        </div>

        <?= $message ?>

        <div class="report-card">
            <?php 
                $status_class = 'bg-pending';
                if ($report['status'] === 'Resolved') $status_class = 'bg-resolved';
                if ($report['status'] === 'Dismissed') $status_class = 'bg-dismissed';
            ?>
            <div style="margin-bottom: 20px;">
                <span class="badge <?= $status_class ?>">Status: <?= htmlspecialchars($report['status']) ?></span>
            </div>

            <div class="report-meta">
                <div class="meta-item">
                    <span class="meta-label">Submitted By</span>
                    <span class="meta-value"><?= htmlspecialchars($report['first_name'] . ' ' . $report['last_name']) ?></span>
                    <a href="mailto:<?= htmlspecialchars($report['reporter_email']) ?>" style="font-size: 0.85rem; color: #3b82f6;"><?= htmlspecialchars($report['reporter_email']) ?></a>
                </div>
                
                <div class="meta-item">
                    <span class="meta-label">Reported Category</span>
                    <span class="meta-value"><?= htmlspecialchars($report['reported_type']) ?></span>
                </div>

                <div class="meta-item" style="flex: 1;">
                    <span class="meta-label">Target Entity Details</span>
                    <span class="meta-value" style="color: #ef4444;"><?= htmlspecialchars($context_name) ?></span>
                    <span style="font-size: 0.85rem; color: #64748b;"><?= htmlspecialchars($context_details) ?></span>
                </div>
            </div>

            <h3 style="margin-top: 0; color: #0f172a; margin-bottom: 10px;">Full Complaint / Reason:</h3>
            <div class="reason-box">
                <?= nl2br(htmlspecialchars($report['reason'])) ?>
            </div>

            <?php if ($report['status'] === 'Pending'): ?>
                <h3 style="margin-top: 0; color: #0f172a; margin-bottom: 15px;">Moderation Actions</h3>
                <div class="action-panel">
                    
                    <form action="report_details.php" method="POST" onsubmit="return confirm('Dismiss this report? No action will be taken against the target.');">
                        <input type="hidden" name="report_id" value="<?= $report['id'] ?>">
                        <input type="hidden" name="reported_type" value="<?= $report['reported_type'] ?>">
                        <input type="hidden" name="reported_id" value="<?= $report['reported_id'] ?>">
                        <input type="hidden" name="action" value="dismiss">
                        <button type="submit" class="btn-action btn-dismiss">👀 Dismiss Report (False Alarm)</button>
                    </form>

                    <form action="report_details.php" method="POST" onsubmit="return confirm('Mark as resolved?');">
                        <input type="hidden" name="report_id" value="<?= $report['id'] ?>">
                        <input type="hidden" name="reported_type" value="<?= $report['reported_type'] ?>">
                        <input type="hidden" name="reported_id" value="<?= $report['reported_id'] ?>">
                        <input type="hidden" name="action" value="resolve_only">
                        <button type="submit" class="btn-action btn-resolve">✔️ Mark as Resolved</button>
                    </form>

                    <div style="width: 100%; border-top: 1px solid #cbd5e1; margin: 10px 0;"></div>

                    <?php if ($report['reported_type'] === 'Job'): ?>
                        <form action="report_details.php" method="POST" onsubmit="return confirm('SEVERE ACTION: Are you sure you want to permanently DELETE this job posting?');">
                            <input type="hidden" name="report_id" value="<?= $report['id'] ?>">
                            <input type="hidden" name="reported_type" value="<?= $report['reported_type'] ?>">
                            <input type="hidden" name="reported_id" value="<?= $report['reported_id'] ?>">
                            <input type="hidden" name="action" value="delete_job">
                            <button type="submit" class="btn-action btn-severe">⚠️ Delete Job Posting</button>
                        </form>
                    <?php elseif (in_array($report['reported_type'], ['Employer', 'Jobseeker'])): ?>
                        <form action="report_details.php" method="POST" onsubmit="return confirm('SEVERE ACTION: Are you sure you want to permanently BAN this user and delete their account?');">
                            <input type="hidden" name="report_id" value="<?= $report['id'] ?>">
                            <input type="hidden" name="reported_type" value="<?= $report['reported_type'] ?>">
                            <input type="hidden" name="reported_id" value="<?= $report['reported_id'] ?>">
                            <input type="hidden" name="action" value="ban_user">
                            <button type="submit" class="btn-action btn-severe">⚠️ Ban User (Delete Account)</button>
                        </form>
                    <?php elseif ($report['reported_type'] === 'Bug' && !empty($report['reported_id'])): ?>
                        <form action="report_details.php" method="POST" onsubmit="return confirm('Reset Employment Status: Are you sure you want to revert this user to Unemployed so they can apply to jobs again?');">
                            <input type="hidden" name="report_id" value="<?= $report['id'] ?>">
                            <input type="hidden" name="reported_type" value="<?= $report['reported_type'] ?>">
                            <input type="hidden" name="reported_id" value="<?= $report['reported_id'] ?>">
                            <input type="hidden" name="action" value="reset_status">
                            <button type="submit" class="btn-action btn-warning">♻️ Reset Jobseeker Status</button>
                        </form>
                    <?php endif; ?>
                    
                </div>
            <?php else: ?>
                <div style="background: #f1f5f9; padding: 15px; border-radius: 8px; color: #475569; font-weight: bold; text-align: center;">
                    🔒 This ticket has been closed and can no longer be modified.
                </div>
            <?php endif; ?>

        </div>
    </div>
</div>

</body>
</html>