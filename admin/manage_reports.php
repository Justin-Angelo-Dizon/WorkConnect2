<?php
session_start();
require_once '../includes/db_connect.php';

// SECURITY CHECK
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    header("Location: admin_login.php");
    exit();
}

// FETCH ALL REPORTS, joining the users AND employer_profiles tables to get the correct names
$query = "
    SELECT r.*, u.first_name, u.last_name, u.role AS reporter_role, ep.company_name
    FROM reports r
    JOIN users u ON r.reporter_id = u.id
    LEFT JOIN employer_profiles ep ON u.id = ep.user_id
    ORDER BY 
        CASE WHEN r.status = 'Pending' THEN 1 ELSE 2 END, -- Put Pending reports at the top!
        r.created_at DESC
";
$result = $conn->query($query);
$reports = $result->fetch_all(MYSQLI_ASSOC);
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manage Reports - Admin</title>
    <link rel="stylesheet" href="../assets/css/admin_style.css">
    <style>
        /* Unified Admin Table Styling */
        .data-table { width: 100%; border-collapse: collapse; background: white; border-radius: 8px; overflow: hidden; box-shadow: 0 4px 6px rgba(0,0,0,0.05); }
        .data-table th, .data-table td { padding: 15px; text-align: left; border-bottom: 1px solid #e2e8f0; vertical-align: middle; }
        .data-table th { background-color: #f8fafc; color: #475569; font-weight: bold; text-transform: uppercase; font-size: 0.85rem; letter-spacing: 0.5px; }
        .data-table tr:hover { background-color: #f1f5f9; }
        
        /* Badges & Buttons */
        .badge { padding: 6px 12px; border-radius: 20px; font-size: 0.8rem; font-weight: bold; display: inline-block; text-align: center; min-width: 75px; }
        .badge-pending { background: #fee2e2; color: #b91c1c; border: 1px solid #fecaca; }
        .badge-resolved { background: #dcfce7; color: #166534; border: 1px solid #bbf7d0; }
        .badge-dismissed { background: #f1f5f9; color: #64748b; border: 1px solid #cbd5e1; }
        
        .btn-view { background: #3b82f6; color: white; padding: 8px 16px; border-radius: 6px; text-decoration: none; font-size: 0.85rem; font-weight: bold; transition: background 0.2s; display: inline-block; }
        .btn-view:hover { background: #2563eb; }

        /* Reporter Info Styling */
        .reporter-info { display: flex; flex-direction: column; gap: 4px; }
        .reporter-role { font-size: 0.7rem; background: #e2e8f0; color: #475569; padding: 2px 6px; border-radius: 4px; width: fit-content; text-transform: uppercase; font-weight: bold; }
        .preview-text { color: #475569; font-size: 0.9rem; max-width: 300px; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; display: block; }
    </style>
</head>
<body>

<div class="admin-layout">
   <?php include 'admin_sidebar.php'; ?>

    <div class="admin-main">
        <div class="admin-topbar">
            <h1>System Moderation Inbox</h1>
        </div>

        <p style="color: #64748b; margin-bottom: 25px; font-size: 1.05rem;">Review user complaints regarding fake jobs, abusive employers, or spam applicants.</p>

        <?php if (count($reports) > 0): ?>
            <table class="data-table">
                <thead>
                    <tr>
                        <th>Date</th>
                        <th>Reporter</th>
                        <th>Target Entity</th>
                        <th>Reason Preview</th>
                        <th>Status</th>
                        <th>Action</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($reports as $report): ?>
                        <?php 
                            // 1. Assign Badge Colors
                            $badge_class = 'badge-pending';
                            if ($report['status'] === 'Resolved') $badge_class = 'badge-resolved';
                            if ($report['status'] === 'Dismissed') $badge_class = 'badge-dismissed';
                            
                            // 2. Clean the Reason text
                            $clean_reason = str_replace(array("\r", "\n"), ' ', $report['reason']);
                            $short_reason = substr($clean_reason, 0, 55) . (strlen($clean_reason) > 55 ? '...' : '');

                            // 3. Determine Reporter Display Name (Company vs Jobseeker)
                            $reporter_name = ($report['reporter_role'] === 'employer' && !empty($report['company_name'])) 
                                ? $report['company_name'] 
                                : trim($report['first_name'] . ' ' . $report['last_name']);
                            
                            // Fallback if somehow both are completely empty
                            if (empty($reporter_name)) $reporter_name = "Unknown User";
                        ?>
                        <tr>
                            <td style="color: #64748b; font-size: 0.9rem;">
                                <strong><?= date('M d', strtotime($report['created_at'])) ?></strong><br>
                                <span style="font-size: 0.8rem;"><?= date('Y', strtotime($report['created_at'])) ?></span>
                            </td>
                            <td>
                                <div class="reporter-info">
                                    <strong><?= htmlspecialchars($reporter_name) ?></strong>
                                    <span class="reporter-role"><?= htmlspecialchars($report['reporter_role']) ?></span>
                                </div>
                            </td>
                            <td>
                                <span style="background: #f8fafc; padding: 4px 8px; border: 1px solid #e2e8f0; border-radius: 4px; font-size: 0.85rem; font-weight: bold; color: #334155;">
                                    <?= htmlspecialchars($report['reported_type']) ?>
                                </span>
                            </td>
                            <td>
                                <span class="preview-text">"<?= htmlspecialchars($short_reason) ?>"</span>
                            </td>
                            <td>
                                <span class="badge <?= $badge_class ?>"><?= htmlspecialchars($report['status']) ?></span>
                            </td>
                            <td>
                                <a href="report_details.php?id=<?= $report['id'] ?>" class="btn-view">Review Ticket &rarr;</a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php else: ?>
            <div style="background: white; padding: 60px 20px; text-align: center; border-radius: 10px; border: 2px dashed #cbd5e1; box-shadow: 0 4px 6px rgba(0,0,0,0.02);">
                <div style="font-size: 3rem; margin-bottom: 15px;">📥</div>
                <h2 style="color: #0f172a; margin-top: 0;">Inbox Zero!</h2>
                <p style="color: #64748b; max-width: 400px; margin: 0 auto;">There are currently no active reports or complaints on the platform. Great job maintaining a safe environment!</p>
            </div>
        <?php endif; ?>

    </div>
</div>

</body>
</html>