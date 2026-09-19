<?php
session_start();

// SECURITY CHECK: Must be logged in as a jobseeker
if (!isset($_SESSION['jobseeker_id']) || $_SESSION['role'] !== 'jobseeker') {
    header("Location: jobseeker_login.php");
    exit();
}

require_once '../includes/db_connect.php';

$jobseeker_id = $_SESSION['jobseeker_id'];
$message = "";

// --- NEW: HANDLE WITHDRAWAL (TC_JS_031) ---
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['withdraw_job_id'])) {
    $withdraw_id = intval($_POST['withdraw_job_id']);
    
    // Only allow withdrawal if the application is still Pending or Under Review
    $del_stmt = $conn->prepare("DELETE FROM applications WHERE jobseeker_id = ? AND job_id = ? AND status IN ('Pending', 'Under Review')");
    $del_stmt->bind_param("ii", $jobseeker_id, $withdraw_id);
    
    if ($del_stmt->execute() && $del_stmt->affected_rows > 0) {
        $message = "<div class='alert alert-success' style='padding: 15px; background: #dcfce7; color: #166534; border-radius: 5px; margin-bottom: 20px; border: 1px solid #bbf7d0;'>Your application has been successfully withdrawn.</div>";
    } else {
        $message = "<div class='alert alert-error' style='padding: 15px; background: #fee2e2; color: #991b1b; border-radius: 5px; margin-bottom: 20px; border: 1px solid #f87171;'>Cannot withdraw this application. It may have already been processed by the employer.</div>";
    }
    $del_stmt->close();
}

// --- REAL DATABASE FETCH ---
$sql = "SELECT 
            a.job_id, 
            a.status, 
            DATE_FORMAT(a.applied_at, '%b %d, %Y') AS date_applied,
            j.title, 
            COALESCE(ep.company_name, 'Company Name Not Set') AS company
        FROM applications a
        JOIN jobs j ON a.job_id = j.id
        LEFT JOIN employer_profiles ep ON j.employer_id = ep.user_id
        WHERE a.jobseeker_id = ?
        ORDER BY a.applied_at DESC";

$stmt = $conn->prepare($sql);
$stmt->bind_param("i", $jobseeker_id);
$stmt->execute();
$result = $stmt->get_result();

// Fetch all rows into an array
$applications = $result->fetch_all(MYSQLI_ASSOC);
$stmt->close();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>My Applications - WorkConnect</title>
    <link rel="stylesheet" href="../assets/css/jobseeker_style.css">
    <style>
        .btn-withdraw {
            background-color: #ef4444; 
            color: white; 
            border: none; 
            padding: 6px 12px; 
            border-radius: 4px; 
            cursor: pointer; 
            font-size: 0.85rem; 
            font-weight: bold;
            transition: background 0.2s;
        }
        .btn-withdraw:hover {
            background-color: #dc2626;
        }
        .action-flex {
            display: flex;
            align-items: center;
            gap: 15px;
        }
    </style>
</head>
<body class="jobseeker-body-bg">

    <?php include 'jobseeker_navbar.php'; ?>

    <div class="dashboard-wrapper">
        <div class="dashboard-header-row">
            <div>
                <h1 class="page-title">Application Tracker</h1>
                <p class="page-subtitle">Monitor the status of your submitted job applications in real-time.</p>
            </div>
            <div class="live-indicator">
                <span class="live-dot"></span>
                Live Updates Active
            </div>
        </div>

        <?= $message ?>

        <div id="app-table-wrapper" class="app-table-container">
            <?php if (count($applications) > 0): ?>
                <table class="app-data-table">
                    <thead>
                        <tr>
                            <th>Job Title</th>
                            <th>Company</th>
                            <th>Date Applied</th>
                            <th>Status</th>
                            <th>Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($applications as $app): ?>
                            <tr>
                                <td data-label="Job Title"><strong><?php echo htmlspecialchars($app['title']); ?></strong></td>
                                <td data-label="Company"><?php echo htmlspecialchars($app['company']); ?></td>
                                <td data-label="Date Applied" style="color: #64748b;"><?php echo htmlspecialchars($app['date_applied']); ?></td>
                                <td data-label="Status">
                                    <?php 
                                        // Dynamically assign the CSS class based on the exact text the employer selected
                                        $status_class = 'status-pending'; // Default
                                        if ($app['status'] == 'Under Review') $status_class = 'status-review';
                                        if ($app['status'] == 'Shortlisted') $status_class = 'status-shortlisted';
                                        if ($app['status'] == 'Rejected') $status_class = 'status-rejected';
                                        if ($app['status'] == 'Hired') $status_class = 'status-hired';
                                    ?>
                                    <span class="app-status-badge <?php echo $status_class; ?>">
                                        <?php echo htmlspecialchars($app['status']); ?>
                                    </span>
                                </td>
                                <td data-label="Action">
                                    <div class="action-flex">
                                        <a href="job_details.php?id=<?php echo $app['job_id']; ?>" class="table-link" style="color: #0d9488; font-weight: bold; text-decoration: none;">View Job</a>
                                        
                                        <!-- NEW: Show Withdraw button only if eligible -->
                                        <?php if (in_array($app['status'], ['Pending', 'Under Review'])): ?>
                                            <form method="POST" action="my_applications.php" style="margin: 0;" onsubmit="return confirm('Are you sure you want to withdraw your application? This action cannot be undone.');">
                                                <input type="hidden" name="withdraw_job_id" value="<?php echo $app['job_id']; ?>">
                                                <button type="submit" class="btn-withdraw">Withdraw</button>
                                            </form>
                                        <?php endif; ?>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php else: ?>
                <div class="empty-state">
                    <span class="empty-state-icon">
                        <svg xmlns="http://www.w3.org/2000/svg" width="28" height="28" viewBox="0 0 24 24" fill="none" stroke="#000000" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                            <path d="M22 19a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h5l2 3h9a2 2 0 0 1 2 2z"/>
                            <circle cx="11" cy="13" r="3"/>
                            <path d="m13.2 15.2 2.8 2.8"/>
                        </svg>
                    </span>
                    <h3>You haven't applied to any jobs yet.</h3>
                    <p>Head over to the Job Catalog to find your next opportunity.</p>
                    <a href="job_catalog.php" class="btn-jobseeker" style="display: inline-block; padding: 10px 20px; background-color: #0d9488; color: white; text-decoration: none; border-radius: 6px; font-weight: bold;">Browse Jobs</a>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <script>
        // Function to fetch updates silently in the background
        function fetchApplicationUpdates() {
            // Call this exact same page URL
            fetch(window.location.href)
                .then(response => response.text()) // Get the raw HTML
                .then(html => {
                    // Create a temporary DOM parser
                    const parser = new DOMParser();
                    const doc = parser.parseFromString(html, 'text/html');
                    
                    // Extract just the table wrapper from the new HTML
                    const newTableContent = doc.getElementById('app-table-wrapper').innerHTML;
                    
                    // Replace the current table with the fresh data
                    document.getElementById('app-table-wrapper').innerHTML = newTableContent;
                })
                .catch(error => console.error('Error fetching real-time updates:', error));
        }

        // Run the fetch function every 10 seconds (10000 milliseconds)
        setInterval(fetchApplicationUpdates, 10000);
    </script>

    <script src="../assets/js/jobseeker_sidebar.js"></script>
</body>
</html>