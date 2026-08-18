<?php
// my_reports.php
session_start();
require '../includes/db_connect.php'; // Adjusted path assuming it's in includes

// Security Check
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'employer') {
    header("Location: employer_login.php");
    exit();
}

$employer_id = $_SESSION['user_id'];

// --- REAL DATABASE FETCH ---
// We use LEFT JOINs to fetch the target's name dynamically depending on what type of entity was reported.
$query = "
    SELECT 
        r.id, 
        r.created_at, 
        r.reported_type, 
        r.reason, 
        r.status,
        j.title AS job_title,
        ep.company_name,
        u.first_name, 
        u.last_name
    FROM reports r
    LEFT JOIN jobs j ON r.reported_type = 'Job' AND r.reported_id = j.id
    LEFT JOIN employer_profiles ep ON r.reported_type = 'Employer' AND r.reported_id = ep.user_id
    LEFT JOIN users u ON r.reported_type = 'Jobseeker' AND r.reported_id = u.id
    WHERE r.reporter_id = ?
    ORDER BY r.created_at DESC
";

$stmt = $conn->prepare($query);
$stmt->bind_param("i", $employer_id);
$stmt->execute();
$result = $stmt->get_result();
$stmt->close();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>My Reports - WorkConnect</title>
    <link rel="stylesheet" href="../assets/css/style.css">
    <link rel="stylesheet" href="../assets/css/employer_style.css">
    <style>
        .ticket-pending { background-color: #fee2e2; color: #b91c1c; border: 1px solid #fecaca; padding: 4px 10px; border-radius: 12px; font-size: 0.85rem; font-weight: bold; }
        .ticket-resolved { background-color: #dcfce7; color: #166534; border: 1px solid #bbf7d0; padding: 4px 10px; border-radius: 12px; font-size: 0.85rem; font-weight: bold; }
        .ticket-dismissed { background-color: #f1f5f9; color: #475569; border: 1px solid #cbd5e1; padding: 4px 10px; border-radius: 12px; font-size: 0.85rem; font-weight: bold; }
    </style>
</head>
<body class="employer-body-bg">

<?php include 'employer_navbar.php'; ?>

    <div class="table-container" style="max-width: 1100px; margin: 40px auto; padding: 20px; background: white; border-radius: 10px; box-shadow: 0 4px 6px rgba(0,0,0,0.05);">
        <div class="auth-header" style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px; border-bottom: 2px solid #f1f5f9; padding-bottom: 20px;">
            <div style="text-align: left;">
                <h2 style="margin: 0; color: #0f172a;">My Submitted Reports</h2>
                <p style="margin: 5px 0 0 0; color: #64748b;">Track the status of the issues and users you have reported.</p>
            </div>
            <a href="submit_report.php" class="btn-primary" style="width: auto; padding: 10px 20px; text-decoration: none; background-color: #ef4444;">+ Submit New Report</a>
        </div>

        <?php if ($result->num_rows > 0): ?>
            <div style="overflow-x: auto;">
                <table class="data-table" style="width: 100%; border-collapse: collapse;">
                    <thead>
                        <tr style="background-color: #f8fafc; border-bottom: 2px solid #e2e8f0; text-align: left;">
                            <th style="padding: 15px; color: #475569; font-size: 0.9rem; text-transform: uppercase;">Ticket ID</th>
                            <th style="padding: 15px; color: #475569; font-size: 0.9rem; text-transform: uppercase;">Date Submitted</th>
                            <th style="padding: 15px; color: #475569; font-size: 0.9rem; text-transform: uppercase;">Reported Entity</th>
                            <th style="padding: 15px; color: #475569; font-size: 0.9rem; text-transform: uppercase; width: 40%;">Report Details</th>
                            <th style="padding: 15px; color: #475569; font-size: 0.9rem; text-transform: uppercase;">Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php while ($row = $result->fetch_assoc()): 
                            
                            // Determine the Target Name dynamically based on the DB
                            $target_name = "Unknown / Deleted";
                            if ($row['reported_type'] === 'Job' && !empty($row['job_title'])) {
                                $target_name = "Job: " . $row['job_title'];
                            } elseif ($row['reported_type'] === 'Employer' && !empty($row['company_name'])) {
                                $target_name = "Company: " . $row['company_name'];
                            } elseif ($row['reported_type'] === 'Jobseeker' && !empty($row['first_name'])) {
                                $target_name = "Applicant: " . $row['first_name'] . " " . $row['last_name'];
                            } elseif ($row['reported_type'] === 'Bug') {
                                $target_name = "System Issue / Bug";
                            }
                            
                            // Map DB Status to CSS Class
                            $status_class = 'ticket-pending';
                            if ($row['status'] == 'Resolved') $status_class = 'ticket-resolved';
                            if ($row['status'] == 'Dismissed') $status_class = 'ticket-dismissed';
                        ?>
                            <tr style="border-bottom: 1px solid #e2e8f0;">
                                <td style="padding: 15px; font-weight: bold; color: #64748b;">
                                    TKT-<?= str_pad($row['id'], 4, '0', STR_PAD_LEFT) ?>
                                </td>
                                <td style="padding: 15px; font-size: 0.9rem; color: #475569;">
                                    <?= date('M d, Y - h:i A', strtotime($row['created_at'])) ?>
                                </td>
                                <td style="padding: 15px;">
                                    <span style="font-weight: 600; color: #0f172a;"><?= htmlspecialchars($row['reported_type']) ?></span><br>
                                    <small style="color: #64748b;"><?= htmlspecialchars($target_name) ?></small>
                                </td>
                                <td style="padding: 15px;">
                                    <div style="line-height: 1.5; color: #334155; font-size: 0.95rem;">
                                        <?= nl2br(htmlspecialchars($row['reason'])) ?>
                                    </div>
                                </td>
                                <td style="padding: 15px;">
                                    <span class="<?= $status_class ?>">
                                        <?= htmlspecialchars($row['status']) ?>
                                    </span>
                                </td>
                            </tr>
                        <?php endwhile; ?>
                    </tbody>
                </table>
            </div>
        <?php else: ?>
            <div style="text-align: center; padding: 40px; background-color: #f8fafc; border-radius: 8px; border: 1px dashed #cbd5e1;">
                <p style="color: #64748b; margin-bottom: 10px; font-size: 1.1rem;">You have not submitted any reports yet.</p>
                <p style="color: #94a3b8; font-size: 0.9rem;">If you encounter abusive applicants or platform bugs, click "Submit New Report" above.</p>
            </div>
        <?php endif; ?>
    </div>
 <script src="../assets/js/employer_sidebar.js"></script>
</body>
</html>