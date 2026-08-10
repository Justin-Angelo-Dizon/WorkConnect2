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
    <style>
        /* Status Badge Colors */
        .status-pending { background-color: #f1f5f9; color: #475569; border: 1px solid #cbd5e1; }
        .status-review { background-color: #fef3c7; color: #d97706; border: 1px solid #fde68a; }
        .status-shortlisted { background-color: #dcfce7; color: #166534; border: 1px solid #bbf7d0; }
        .status-rejected { background-color: #fee2e2; color: #991b1b; border: 1px solid #fecaca; }
        .status-hired { background-color: #dbeafe; color: #1e40af; border: 1px solid #bfdbfe; } /* Added Hired color just in case! */
        .app-status-badge { padding: 6px 12px; border-radius: 20px; font-size: 0.85rem; font-weight: bold; display: inline-block; text-align: center; min-width: 90px; }
        
        /* Smooth transition for when the table updates */
        #app-table-wrapper { transition: opacity 0.3s ease; }
    </style>
</head>
<body class="jobseeker-body-bg">

    <?php include 'jobseeker_navbar.php'; ?>

    <div class="dashboard-wrapper">
        <div class="dashboard-header" style="margin-bottom: 30px; display: flex; justify-content: space-between; align-items: center;">
            <div>
                <h1 style="color: var(--jobseeker-primary, #1e3a8a);">Application Tracker</h1>
                <p style="color: #64748b;">Monitor the status of your submitted job applications in real-time.</p>
            </div>
            <div style="font-size: 0.85rem; color: #10b981; display: flex; align-items: center; gap: 5px;">
                <span style="display: inline-block; width: 8px; height: 8px; background-color: #10b981; border-radius: 50%; animation: pulse 2s infinite;"></span>
                Live Updates Active
            </div>
        </div>

        <div id="app-table-wrapper" class="app-table-container" style="background: white; padding: 20px; border-radius: 8px; box-shadow: 0 4px 6px rgba(0,0,0,0.05); border: 1px solid #e2e8f0;">
            <?php if (count($applications) > 0): ?>
                <table class="app-data-table" style="width: 100%; border-collapse: collapse; text-align: left;">
                    <thead>
                        <tr style="background-color: #f8fafc; border-bottom: 2px solid #e2e8f0;">
                            <th style="padding: 15px;">Job Title</th>
                            <th style="padding: 15px;">Company</th>
                            <th style="padding: 15px;">Date Applied</th>
                            <th style="padding: 15px;">Status</th>
                            <th style="padding: 15px;">Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($applications as $app): ?>
                            <tr style="border-bottom: 1px solid #e2e8f0;">
                                <td data-label="Job Title" style="padding: 15px; color: #0f172a;"><strong><?php echo htmlspecialchars($app['title']); ?></strong></td>
                                <td data-label="Company" style="padding: 15px; color: #475569;"><?php echo htmlspecialchars($app['company']); ?></td>
                                <td data-label="Date Applied" style="padding: 15px; color: #475569;"><?php echo htmlspecialchars($app['date_applied']); ?></td>
                                <td data-label="Status" style="padding: 15px;">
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
                                <td data-label="Action" style="padding: 15px;">
                                    <a href="job_details.php?id=<?php echo $app['job_id']; ?>" style="color: #3b82f6; text-decoration: none; font-weight: bold;">View Job</a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php else: ?>
                <div class="no-results" style="padding: 40px; text-align: center;">
                    <h3 style="color: #475569; margin-bottom: 10px;">You haven't applied to any jobs yet.</h3>
                    <p style="color: #94a3b8; margin-bottom: 20px;">Head over to the Job Catalog to find your next opportunity!</p>
                    <a href="job_catalog.php" class="btn-jobseeker" style="display: inline-block; background-color: #1e3a8a; color: white; text-decoration: none; padding: 12px 24px; border-radius: 6px; font-weight: bold;">Browse Jobs</a>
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
    
    <style>
        /* Pulse animation for the live indicator */
        @keyframes pulse {
            0% { box-shadow: 0 0 0 0 rgba(16, 185, 129, 0.7); }
            70% { box-shadow: 0 0 0 6px rgba(16, 185, 129, 0); }
            100% { box-shadow: 0 0 0 0 rgba(16, 185, 129, 0); }
        }
    </style>

    <script src="../assets/js/navbar.js"></script>
</body>
</html>