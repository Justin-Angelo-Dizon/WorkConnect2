<?php
session_start();

// SECURITY CHECK: Must be logged in
if (!isset($_SESSION['jobseeker_id']) || $_SESSION['role'] !== 'jobseeker') {
    header("Location: jobseeker_login.php");
    exit();
}

require_once '../includes/db_connect.php'; 

$jobseeker_id = $_SESSION['jobseeker_id'];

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
$stmt->bind_param("i", $jobseeker_id);
$stmt->execute();
$result = $stmt->get_result();
$my_reports = $result->fetch_all(MYSQLI_ASSOC);
$stmt->close();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>My Reports - WorkConnect</title>
    <link rel="stylesheet" href="../assets/css/jobseeker_style.css">
</head>
<body>

    <?php include 'jobseeker_navbar.php'; ?>

    <div class="dashboard-wrapper">
        <div class="dashboard-header">
            <h1 style="color: var(--error-text);">My Submitted Reports</h1>
            <p>Track the status of the issues and users you have reported to the admin team.</p>
        </div>

        <div class="app-table-container">
            <?php if (count($my_reports) > 0): ?>
                <table class="app-data-table">
                    <thead>
                        <tr>
                            <th>Ticket ID</th>
                            <th>Date Submitted</th>
                            <th>Category</th>
                            <th>Reported Entity</th>
                            <th>Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($my_reports as $report): 
                            // 1. Format the Ticket ID
                            $ticket_id = 'TKT-' . str_pad($report['id'], 4, '0', STR_PAD_LEFT);
                            
                            // 2. Format the Date
                            $date_submitted = date('M d, Y', strtotime($report['created_at']));
                            
                            // 3. Determine the Target Name based on the reported_type
                            $target_name = "Unknown / Deleted"; // Fallback if admin deleted the target
                            if ($report['reported_type'] === 'Job' && !empty($report['job_title'])) {
                                $target_name = "Job: " . $report['job_title'];
                            } elseif ($report['reported_type'] === 'Employer' && !empty($report['company_name'])) {
                                $target_name = "Company: " . $report['company_name'];
                            } elseif ($report['reported_type'] === 'Jobseeker' && !empty($report['first_name'])) {
                                $target_name = "User: " . $report['first_name'] . " " . $report['last_name'];
                            } elseif ($report['reported_type'] === 'Bug') {
                                $target_name = "System Issue";
                            }

                            // 4. Determine CSS class based on Admin's action
                            $status_class = 'status-pending'; 
                            if ($report['status'] === 'Resolved') $status_class = 'status-resolved';
                            if ($report['status'] === 'Dismissed') $status_class = 'status-dismissed';
                        ?>
                            <tr>
                                <td data-label="Ticket ID"><strong><?php echo $ticket_id; ?></strong></td>
                                <td data-label="Date Submitted"><?php echo $date_submitted; ?></td>
                                <td data-label="Category">
                                    <strong><?php echo htmlspecialchars($report['reported_type']); ?></strong>
                                    <div style="font-size: 0.8rem; color: #64748b; margin-top: 4px;">
                                        "<?php echo htmlspecialchars(substr($report['reason'], 0, 30)) . (strlen($report['reason']) > 30 ? '...' : ''); ?>"
                                    </div>
                                </td>
                                <td data-label="Reported Entity"><?php echo htmlspecialchars($target_name); ?></td>
                                <td data-label="Status">
                                    <span class="app-status-badge <?php echo $status_class; ?>">
                                        <?php echo htmlspecialchars($report['status']); ?>
                                    </span>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php else: ?>
                <div class="no-results" style="padding: 40px; text-align: center;">
                    <h3>You have not submitted any reports.</h3>
                    <p>If you encounter suspicious behavior, use the "Report" button on a job listing.</p>
                    <a href="job_catalog.php" class="btn-jobseeker" style="display: inline-block; width: auto; padding: 10px 20px; margin-top: 15px;">Browse Jobs</a>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <script src="../assets/js/navbar.js"></script>
</body>
</html>