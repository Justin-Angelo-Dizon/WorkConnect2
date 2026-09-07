<?php
session_start();

// SECURITY CHECK: Must be logged in as a jobseeker
if (!isset($_SESSION['jobseeker_id']) || $_SESSION['role'] !== 'jobseeker') {
    header("Location: jobseeker_login.php");
    exit();
}

require_once '../includes/db_connect.php';

$jobseeker_id = $_SESSION['jobseeker_id'];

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
                                <td data-label="Date Applied"><?php echo htmlspecialchars($app['date_applied']); ?></td>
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
                                    <a href="job_details.php?id=<?php echo $app['job_id']; ?>" class="table-link">View Job</a>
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
    <a href="job_catalog.php" class="btn-jobseeker">Browse Jobs</a>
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

        // Run the fetch function every 5 seconds (5000 milliseconds)
        setInterval(fetchApplicationUpdates, 5000);
    </script>

    <script src="../assets/js/jobseeker_sidebar.js"></script>
</body>
</html>