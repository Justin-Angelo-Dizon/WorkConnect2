<?php
session_start();
require_once '../includes/db_connect.php';

// SECURITY CHECK
if (!isset($_SESSION['jobseeker_id']) || $_SESSION['role'] !== 'jobseeker') {
    header("Location: jobseeker_login.php");
    exit();
}

$jobseeker_id = $_SESSION['jobseeker_id'];

// HANDLE SAVE / UNSAVE ACTION
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['toggle_save'])) {
    $target_job_id = intval($_POST['job_id']);
    
    // Check if it is already saved
    $check_stmt = $conn->prepare("SELECT id FROM saved_jobs WHERE jobseeker_id = ? AND job_id = ?");
    $check_stmt->bind_param("ii", $jobseeker_id, $target_job_id);
    $check_stmt->execute();
    $is_already_saved = $check_stmt->get_result()->num_rows > 0;
    $check_stmt->close();

    if ($is_already_saved) {
        $del_stmt = $conn->prepare("DELETE FROM saved_jobs WHERE jobseeker_id = ? AND job_id = ?");
        $del_stmt->bind_param("ii", $jobseeker_id, $target_job_id);
        $del_stmt->execute();
    } else {
        $ins_stmt = $conn->prepare("INSERT INTO saved_jobs (jobseeker_id, job_id) VALUES (?, ?)");
        $ins_stmt->bind_param("ii", $jobseeker_id, $target_job_id);
        $ins_stmt->execute();
    }
    
    $query_string = $_SERVER['QUERY_STRING'] ? '?' . $_SERVER['QUERY_STRING'] : '';
    header("Location: job_catalog.php" . $query_string);
    exit();
}

// 1. Fetch all saved jobs for this user (Used for the ❤️ toggle UI on cards)
$saved_jobs_array = [];
$saved_query = $conn->prepare("SELECT job_id FROM saved_jobs WHERE jobseeker_id = ?");
$saved_query->bind_param("i", $jobseeker_id);
$saved_query->execute();
$saved_res = $saved_query->get_result();
while ($row = $saved_res->fetch_assoc()) {
    $saved_jobs_array[] = $row['job_id'];
}
$saved_query->close();

// --- SEARCH AND FILTER LOGIC ---
$search_query = $_GET['search'] ?? '';
$filter_type = $_GET['type'] ?? '';

// NEW: Added "AND j.is_archived = 0" to ensure hidden jobs don't show up!
$sql = "SELECT j.*, 
               COALESCE(ep.company_name, 'Company Name Not Set') AS company_name,
               ep.logo_path 
        FROM jobs j 
        LEFT JOIN employer_profiles ep ON j.employer_id = ep.user_id 
        WHERE j.status = 'active' AND j.is_archived = 0"; 

$params = [];
$types = "";

if (!empty($search_query)) {
    $sql .= " AND (j.title LIKE ? OR j.requirements LIKE ?)";
    $search_term = "%" . $search_query . "%";
    $params[] = $search_term;
    $params[] = $search_term;
    $types .= "ss";
}

if (!empty($filter_type)) {
    $sql .= " AND j.type = ?";
    $params[] = $filter_type;
    $types .= "s";
}

$sql .= " ORDER BY j.created_at DESC";

$stmt = $conn->prepare($sql);
if (!empty($params)) {
    $stmt->bind_param($types, ...$params); 
}
$stmt->execute();
$jobs = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Job Catalog - WorkConnect</title>
    <link rel="stylesheet" href="../assets/css/jobseeker_style.css">
</head>
<body class="jobseeker-body-bg">

    <?php include 'jobseeker_navbar.php'; ?>

   <div class="dashboard-wrapper">
        
        <div class="dashboard-header" style="margin-bottom: 20px; display: flex; justify-content: space-between; align-items: flex-start; flex-wrap: wrap; gap: 15px;">
            <div>
                <h1 style="color: var(--jobseeker-primary, #1e3a8a); margin: 0 0 5px 0;">Job Catalog</h1>
                <p style="margin: 0; color: #64748b;">Browse and save the latest opportunities in Valenzuela City.</p>
            </div>
            
            <div style="display: flex; gap: 10px; flex-wrap: wrap;">
                <a href="my_applications.php" style="background-color: transparent; color: #008080; border: 2px solid #008080; text-decoration: none; padding: 8px 16px; border-radius: 6px; display: inline-block; font-weight: bold; transition: all 0.2s ease;">
                    📝 My Applications
                </a>

                <a href="saved_jobs.php" style="background-color: transparent; color: #008080; border: 2px solid #008080; text-decoration: none; padding: 8px 16px; border-radius: 6px; display: inline-block; font-weight: bold; transition: all 0.2s ease;">
                    ❤️ View Saved Jobs
                </a>
            </div>
        </div>

        <form method="GET" action="job_catalog.php" class="search-filter-container" style="display: flex; gap: 10px; align-items: center; flex-wrap: wrap; margin-bottom: 30px;">
            
            <input type="text" name="search" class="search-input" placeholder="Search by job title or skills..." value="<?= htmlspecialchars($search_query) ?>" style="flex-grow: 1;">
            
            <select name="type" class="filter-select">
                <option value="">All Job Types</option>
                <option value="Full-Time" <?= $filter_type === 'Full-Time' ? 'selected' : '' ?>>Full-Time</option>
                <option value="Part-Time" <?= $filter_type === 'Part-Time' ? 'selected' : '' ?>>Part-Time</option>
                <option value="Contract" <?= $filter_type === 'Contract' ? 'selected' : '' ?>>Contract</option>
                <option value="Internship" <?= $filter_type === 'Internship' ? 'selected' : '' ?>>Internship</option>
            </select>
            
            <button type="submit" class="btn-jobseeker btn-search">Search</button>

            <?php if (!empty($search_query) || !empty($filter_type)): ?>
                <a href="job_catalog.php" class="btn-clear-search">Clear Filters</a>
            <?php endif; ?>
        </form>

        <div class="job-grid">
            <?php if (count($jobs) > 0): ?>
                <?php foreach ($jobs as $job): ?>
                <?php 
                    $is_saved = in_array($job['id'], $saved_jobs_array); 
                    $db_logo = $job['logo_path'];
                    $logo_src = '../assets/images/default_company.png'; 
                    
                    if (!empty($db_logo)) {
                        if (strpos($db_logo, '../') !== 0) {
                            $logo_src = '../' . ltrim($db_logo, '/');
                        } else {
                            $logo_src = $db_logo;
                        }
                    }
                ?>
                    <div class="job-card">
                        
                        <div class="card-header-flex">
                            <img src="<?= htmlspecialchars($logo_src) ?>" alt="Company Logo" class="catalog-company-logo">
                            <div class="card-header-text">
                                <h2 class="job-title-card"><?= htmlspecialchars($job['title']) ?></h2>
                                <div class="company-name-card"><?= htmlspecialchars($job['company_name']) ?></div>
                            </div>
                        </div>
                        
                        <div class="job-meta-card">
                            <div style="margin-bottom: 5px;">📍 <?= !empty($job['location']) ? htmlspecialchars($job['location']) : 'Location not set' ?></div>
                            <div style="margin-bottom: 5px;">💼 <?= !empty($job['type']) ? htmlspecialchars($job['type']) : 'Type not specified' ?></div>
                            <div style="margin-bottom: 5px;">💰 <?= !empty($job['salary']) ? htmlspecialchars($job['salary']) : 'Salary not specified' ?></div>
                        </div>

                        <div class="card-actions">
                            <a href="job_details.php?id=<?= $job['id'] ?>" class="btn-jobseeker btn-view-catalog">View Details</a>
                            
                            <form method="POST" action="job_catalog.php?<?= $_SERVER['QUERY_STRING'] ?>" class="save-job-form">
                                <input type="hidden" name="job_id" value="<?= $job['id'] ?>">
                                <button type="submit" name="toggle_save" class="btn-save <?= $is_saved ? 'btn-saved-active' : '' ?>" title="<?= $is_saved ? 'Unsave Job' : 'Save Job' ?>">
                                    <?= $is_saved ? '❤️ Saved' : '🤍 Save' ?>
                                </button>
                            </form>
                        </div>
                    </div>
                <?php endforeach; ?>
            <?php else: ?>
                <div class="no-results-card">
                    <h3>No jobs found matching your search.</h3>
                    <p>Try adjusting your filters or searching for different skills.</p>
                </div>
            <?php endif; ?>
        </div>
    </div>
    
    <script src="../assets/js/navbar.js"></script>
</body>
</html>