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
    $check_stmt = $conn->prepare("SELECT jobseeker_id FROM saved_jobs WHERE jobseeker_id = ? AND job_id = ?");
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
$filter_location = $_GET['location'] ?? '';
$filter_min_salary = $_GET['min_salary'] ?? ''; // Salary filter variable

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

// Location fuzzy search logic
if (!empty($filter_location)) {
    $sql .= " AND j.location LIKE ?";
    $location_term = "%" . $filter_location . "%";
    $params[] = $location_term;
    $types .= "s";
}

if (!empty($filter_type)) {
    $sql .= " AND LOWER(TRIM(j.type)) = LOWER(?)";
    $params[] = trim($filter_type);
    $types .= "s";
}

// Minimum Salary filter logic (Satisfies TC_JS_017)
if (!empty($filter_min_salary) && is_numeric($filter_min_salary)) {
    // Strips out "Php" and commas so the database can accurately compare the numbers
    $sql .= " AND CAST(TRIM(REPLACE(REPLACE(LOWER(j.salary), 'php', ''), ',', '')) AS UNSIGNED) >= ?";
    $params[] = intval($filter_min_salary);
    $types .= "i";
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
        
        <div class="dashboard-header-row">
            <div>
                <h1 class="page-title">Job Catalog</h1>
                <p class="page-subtitle">Browse and save the latest opportunities in Valenzuela City.</p>
            </div>

            <div class="header-actions">
                <a href="my_applications.php" class="btn-secondary">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="5" y="3" width="14" height="18" rx="2"/><path d="m9 12 2 2 4-4"/></svg>
                    My Applications
                </a>

                <a href="saved_jobs.php" class="btn-secondary">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M6 3h12v18l-6-4-6 4V3z"/></svg>
                    View Saved Jobs
                </a>
            </div>
        </div>

        <form method="GET" action="job_catalog.php" class="search-filter-toolbar" style="display: flex; gap: 10px; flex-wrap: wrap;">

            <div class="search-input-wrap" style="flex: 1.5; min-width: 250px;">
                <span class="icon"><svg viewBox="0 0 24 24"><circle cx="11" cy="11" r="7"/><path d="m21 21-4.3-4.3"/></svg></span>
                <input type="text" name="search" class="search-input" placeholder="Search by job title or skills..." value="<?= htmlspecialchars($search_query) ?>" style="width: 100%;">
            </div>

            <div class="search-input-wrap" style="flex: 1; min-width: 150px;">
                <span class="icon"><svg viewBox="0 0 24 24"><path d="M20 10c0 6-8 12-8 12s-8-6-8-12a8 8 0 0 1 16 0Z"/><circle cx="12" cy="10" r="3"/></svg></span>
                <input type="text" name="location" class="search-input" placeholder="City or Barangay..." value="<?= htmlspecialchars($filter_location) ?>" style="width: 100%;">
            </div>

            <!-- NEW: Minimum Salary Dropdown -->
            <select name="min_salary" class="filter-select" style="min-width: 130px;">
                <option value="">Any Salary</option>
                <option value="10000" <?= $filter_min_salary === '10000' ? 'selected' : '' ?>>₱10,000+</option>
                <option value="15000" <?= $filter_min_salary === '15000' ? 'selected' : '' ?>>₱15,000+</option>
                <option value="20000" <?= $filter_min_salary === '20000' ? 'selected' : '' ?>>₱20,000+</option>
                <option value="30000" <?= $filter_min_salary === '30000' ? 'selected' : '' ?>>₱30,000+</option>
                <option value="50000" <?= $filter_min_salary === '50000' ? 'selected' : '' ?>>₱50,000+</option>
            </select>

            <select name="type" class="filter-select" style="min-width: 130px;">
                <option value="">All Types</option>
                <option value="Full-Time" <?= $filter_type === 'Full-Time' ? 'selected' : '' ?>>Full-Time</option>
                <option value="Part-Time" <?= $filter_type === 'Part-Time' ? 'selected' : '' ?>>Part-Time</option>
                <option value="Contract" <?= $filter_type === 'Contract' ? 'selected' : '' ?>>Contract</option>
                <option value="Internship" <?= $filter_type === 'Internship' ? 'selected' : '' ?>>Internship</option>
            </select>
            
            <button type="submit" class="btn-jobseeker btn-search">Search</button>

            <?php if (!empty($search_query) || !empty($filter_type) || !empty($filter_location) || !empty($filter_min_salary)): ?>
                <a href="job_catalog.php" class="btn-clear-search" style="padding: 10px 15px; color: #64748b; text-decoration: none;">Clear Filters</a>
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

                        <div class="job-badges-row">
                            <?php if (!empty($job['type'])): ?><span class="job-type-pill"><?= htmlspecialchars($job['type']) ?></span><?php endif; ?>
                            <?php if (!empty($job['category'])): ?><span class="job-category-pill"><?= htmlspecialchars($job['category']) ?></span><?php endif; ?>
                        </div>

                        <div class="job-meta-card">
                            <div class="job-meta-row"><span class="icon"><svg viewBox="0 0 24 24"><path d="M20 10c0 6-8 12-8 12s-8-6-8-12a8 8 0 0 1 16 0Z"/><circle cx="12" cy="10" r="3"/></svg></span> <?= !empty($job['location']) ? htmlspecialchars($job['location']) : 'Location not set' ?></div>
                            <div class="job-meta-row"><span class="icon"><svg viewBox="0 0 24 24"><rect x="2" y="7" width="20" height="14" rx="2"/><path d="M16 21V5a2 2 0 0 0-2-2h-4a2 2 0 0 0-2 2v16"/></svg></span> <?= !empty($job['type']) ? htmlspecialchars($job['type']) : 'Type not specified' ?></div>
                            <div class="job-meta-row"><span class="icon"><svg viewBox="0 0 24 24"><circle cx="12" cy="12" r="9"/><path d="M12 7v10"/><path d="M15 9.5c0-1.4-1.3-2.5-3-2.5s-3 1.1-3 2.5S10.3 12 12 12s3 1.1 3 2.5-1.3 2.5-3 2.5-3-1.1-3-2.5"/></svg></span> <?= !empty($job['salary']) ? htmlspecialchars($job['salary']) : 'Salary not specified' ?></div>
                            <div class="job-posted-date">Posted <?= date('M d, Y', strtotime($job['created_at'])) ?></div>
                        </div>

                        <div class="card-actions">
                            <form method="POST" action="job_catalog.php?<?= $_SERVER['QUERY_STRING'] ?>" class="save-job-form">
                                <input type="hidden" name="job_id" value="<?= $job['id'] ?>">
                                <button type="submit" name="toggle_save" class="btn-save <?= $is_saved ? 'btn-saved-active' : '' ?>" title="<?= $is_saved ? 'Unsave Job' : 'Save Job' ?>">
                                    <svg viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M6 3h12v18l-6-4-6 4V3z"/></svg>
                                </button>
                            </form>
                            <a href="job_details.php?id=<?= $job['id'] ?>" class="btn-jobseeker btn-view-catalog">View Details</a>
                        </div>
                    </div>
                <?php endforeach; ?>
            <?php else: ?>
                <div class="empty-state">
                    <span class="empty-state-icon">
                        <svg xmlns="http://www.w3.org/2000/svg" width="28" height="28" viewBox="0 0 24 24" fill="none" stroke="#000000" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                            <circle cx="11" cy="11" r="8"/>
                            <path d="m21 21-4.35-4.35"/>
                        </svg>
                    </span>
                    <h3>No jobs found matching your search.</h3>
                    <p>Try adjusting your filters or searching for different skills. New opportunities in Valenzuela City are posted regularly, so check back soon.</p>
                    <?php if (!empty($search_query) || !empty($filter_type) || !empty($filter_location) || !empty($filter_min_salary)): ?>
                        <a href="job_catalog.php" class="btn-secondary">Clear Filters</a>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
        </div>
    </div>
    
    <script src="../assets/js/jobseeker_sidebar.js"></script>
</body>
</html>