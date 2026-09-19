<?php
session_start();

// SECURITY CHECK: Reverted back to your correct session variable
if (!isset($_SESSION['jobseeker_id']) || $_SESSION['role'] !== 'jobseeker') {
    header("Location: jobseeker_login.php");
    exit();
}

require_once '../includes/db_connect.php'; 

// Use the jobseeker_id for the database query
$user_id = $_SESSION['jobseeker_id'];

// --- REAL DATABASE FETCH ---
// Use LEFT JOINs to fetch the target's name dynamically depending on what type of entity was reported.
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
$stmt->bind_param("i", $user_id);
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
    <style>
        /* Table Styles */
        .app-data-table { width: 100%; border-collapse: collapse; background: white; border-radius: 8px; overflow: hidden; box-shadow: 0 4px 6px rgba(0,0,0,0.05); margin-top: 20px; }
        .app-data-table th, .app-data-table td { padding: 15px; text-align: left; border-bottom: 1px solid #e2e8f0; vertical-align: top; }
        .app-data-table th { background-color: #f8fafc; color: #475569; font-weight: bold; text-transform: uppercase; font-size: 0.85rem; }
        .app-data-table tr:hover { background-color: #f1f5f9; }
        
        /* Status Badges */
        .app-status-badge { padding: 5px 10px; border-radius: 12px; font-size: 0.85rem; font-weight: bold; display: inline-block; }
        .status-pending { background-color: #fef08a; color: #854d0e; border: 1px solid #fde047; }
        .status-resolved { background-color: #dcfce7; color: #166534; border: 1px solid #bbf7d0; }
        .status-dismissed { background-color: #fee2e2; color: #991b1b; border: 1px solid #f87171; }
        
        /* Empty State */
        .empty-state { text-align: center; padding: 50px; background: white; border-radius: 8px; border: 1px solid #e2e8f0; margin-top: 20px; }
        .empty-state-icon { display: inline-flex; align-items: center; justify-content: center; width: 60px; height: 60px; margin-bottom: 15px; background: #f1f5f9; border-radius: 50%; color: #64748b; }
        .empty-state h3 { color: #0f172a; margin-bottom: 10px; }
        .empty-state p { color: #64748b; margin-bottom: 20px; }
        
        /* Fixed Button and Layout */
        .btn-jobseeker { display: inline-block !important; padding: 10px 20px; background-color: #0d9488; color: white; text-decoration: none; border-radius: 6px; font-weight: bold; transition: background 0.2s; white-space: nowrap; width: auto !important; }
        .btn-jobseeker:hover { background-color: #0f766e; }

        .dashboard-header-flex { display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px; gap: 20px; }
        .header-text-col { flex: 1; }
        .header-btn-col { flex-shrink: 0; }

        /* Responsive handling for smaller screens */
        @media (max-width: 768px) {
            .dashboard-header-flex { flex-direction: column; align-items: flex-start; gap: 10px; }
        }
    </style>
</head>
<body class="jobseeker-body-bg">

    <?php include 'jobseeker_navbar.php'; ?>

    <div class="dashboard-wrapper">
        
        <!-- Fixed Header Layout -->
        <div class="dashboard-header-flex">
            <div class="header-text-col">
                <h1 class="page-title" style="margin-bottom: 5px;">My Submitted Reports</h1>
                <p class="page-subtitle" style="margin-top: 0;">Track the status of the issues and users you have reported to the admin team.</p>
            </div>
            <div class="header-btn-col">
                <a href="report_employer.php" class="btn-jobseeker">+ Submit New Report</a>
            </div>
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
                                <td data-label="Ticket ID"><strong><?php echo htmlspecialchars($ticket_id); ?></strong></td>
                                <td data-label="Date Submitted" style="color: #64748b; font-size: 0.9rem;"><?php echo $date_submitted; ?></td>
                                <td data-label="Category">
                                    <strong style="color: #0f172a;"><?php echo htmlspecialchars($report['reported_type']); ?></strong>
                                    <div style="font-size: 0.85rem; color: #64748b; margin-top: 4px; line-height: 1.4; max-width: 250px;">
                                        "<?php echo htmlspecialchars(substr($report['reason'], 0, 45)) . (strlen($report['reason']) > 45 ? '...' : ''); ?>"
                                    </div>
                                </td>
                                <td data-label="Reported Entity" style="color: #334155;"><?php echo htmlspecialchars($target_name); ?></td>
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
                <div class="empty-state">
                    <span class="empty-state-icon">
                        <svg xmlns="http://www.w3.org/2000/svg" width="28" height="28" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                            <path d="M20 13c0 5-3.5 7.5-7.66 8.95a1 1 0 0 1-.67-.01C7.5 20.5 4 18 4 13V6a1 1 0 0 1 1-1c2 0 4.5-1.2 6.24-2.72a1.17 1.17 0 0 1 1.52 0C14.51 3.81 17 5 19 5a1 1 0 0 1 1 1z"/>
                            <path d="m9 12 2 2 4-4"/>
                        </svg>
                    </span>
                    <h3>You have not submitted any reports.</h3>
                    <p>If you encounter a suspicious employer or a violation of platform rules, let us know.</p>
                    <a href="report_employer.php" class="btn-jobseeker">Submit a Report</a>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <script src="../assets/js/jobseeker_sidebar.js"></script>
</body>
</html>