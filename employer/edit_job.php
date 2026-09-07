<?php
// edit_job.php
session_start();
require_once '../includes/db_connect.php';

// Security Check
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'employer') {
    header("Location: employer_login.php");
    exit();
}

$employer_id = $_SESSION['user_id'];
$error_message = '';
$success_message = '';

// Check if a job ID was passed
if (!isset($_GET['id']) && !isset($_POST['job_id'])) {
    header("Location: manage_jobs.php");
    exit();
}

$job_id = isset($_GET['id']) ? (int)$_GET['id'] : (int)$_POST['job_id'];

// 1. FETCH EXISTING JOB DATA FIRST
$stmt = $conn->prepare("SELECT * FROM jobs WHERE id = ? AND employer_id = ?");
$stmt->bind_param("ii", $job_id, $employer_id);
$stmt->execute();
$result = $stmt->get_result();

// If the query returns 0 rows, they are trying to edit a job that doesn't belong to them
if ($result->num_rows === 0) {
    die("<div style='text-align:center; padding: 50px; font-family: sans-serif;'><h2>Access Denied or Job Not Found.</h2><a href='manage_jobs.php'>Return to Dashboard</a></div>");
}

$job = $result->fetch_assoc();
$stmt->close();

// 2. HANDLE FORM SUBMISSION (Updating the data only)
if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $title = trim($_POST['title']);
    $type = trim($_POST['type']); 
    $location = trim($_POST['location']);
    $salary = trim($_POST['salary']); 
    $requirements = trim($_POST['requirements']);
    $description = trim($_POST['description']);

    if (empty($title) || empty($type) || empty($location) || empty($requirements) || empty($description)) {
        $error_message = "Please fill in all required fields.";
    } else {
        // Update query (No longer touches status or is_archived)
        $update_stmt = $conn->prepare("UPDATE jobs SET title=?, type=?, location=?, salary=?, requirements=?, description=? WHERE id=? AND employer_id=?");
        
        // "ssssssii" = 6 strings, 2 integers
        $update_stmt->bind_param("ssssssii", $title, $type, $location, $salary, $requirements, $description, $job_id, $employer_id);

        if ($update_stmt->execute()) {
            $success_message = "Job posting updated successfully!";
            
            // Update the local $job array so the form reflects the new changes immediately
            $job['title'] = $title;
            $job['type'] = $type;
            $job['location'] = $location;
            $job['salary'] = $salary;
            $job['requirements'] = $requirements;
            $job['description'] = $description;
        } else {
            $error_message = "Error updating job. Please try again.";
        }
        $update_stmt->close();
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Edit Job - WorkConnect</title>
    <link rel="stylesheet" href="../assets/css/style.css">
    <link rel="stylesheet" href="../assets/css/employer_style.css">
</head>
<body class="employer-body-bg">
    
    <?php include 'employer_navbar.php'; ?>

    <div class="dashboard-wrapper">
        <div class="create-job-container">
            
            <div style="margin-bottom: 20px;">
                <a href="manage_jobs.php" style="color: #3b82f6; text-decoration: none; font-weight: bold;">&larr; Back to Manage Jobs</a>
            </div>

            <div class="create-job-header">
                <h2>Edit Job Posting</h2>
                <p>Update the details of your job listing.</p>
            </div>

            <?php if(!empty($error_message)): ?>
                <div class="alert alert-error">
                    <?= $error_message ?>
                </div>
            <?php endif; ?>
            
            <?php if(!empty($success_message)): ?>
                <div class="alert alert-success">
                    <?= $success_message ?>
                </div>
            <?php endif; ?>

            <form action="edit_job.php" method="POST">
                <input type="hidden" name="job_id" value="<?= $job['id'] ?>">

                <div class="form-row">
                    <div class="form-group flex-2">
                        <label for="title" class="form-label">Job Title *</label>
                        <input type="text" id="title" name="title" class="form-control" required value="<?= htmlspecialchars($job['title']) ?>">
                    </div>

                    <div class="form-group flex-1">
                        <label for="type" class="form-label">Job Type *</label>
                        <select id="type" name="type" class="form-control select-control" required>
                            <option value="Full-Time" <?= $job['type'] == 'Full-Time' ? 'selected' : '' ?>>Full-Time</option>
                            <option value="Part-Time" <?= $job['type'] == 'Part-Time' ? 'selected' : '' ?>>Part-Time</option>
                            <option value="Contract" <?= $job['type'] == 'Contract' ? 'selected' : '' ?>>Contract</option>
                            <option value="Internship" <?= $job['type'] == 'Internship' ? 'selected' : '' ?>>Internship</option>
                        </select>
                    </div>
                </div>

                <div class="form-row">
                    <div class="form-group flex-1">
                        <label for="location" class="form-label">Location *</label>
                        <input type="text" id="location" name="location" class="form-control" required value="<?= htmlspecialchars($job['location']) ?>">
                    </div>

                    <div class="form-group flex-1">
                        <label for="salary" class="form-label">Salary</label>
                        <input type="text" id="salary" name="salary" class="form-control" value="<?= htmlspecialchars($job['salary'] ?? '') ?>">
                    </div>
                </div>

                <div class="form-group">
                    <label for="requirements" class="form-label">Required Skills (Comma separated) *</label>
                    <textarea id="requirements" name="requirements" class="form-control" required rows="2"><?= htmlspecialchars($job['requirements']) ?></textarea>
                </div>

                <div class="form-group">
                    <label for="description" class="form-label">Full Job Description *</label>
                    <textarea id="description" name="description" class="form-control" required rows="6"><?= htmlspecialchars($job['description']) ?></textarea>
                </div>

                <button type="submit" class="btn-primary btn-full-width" style="background-color: #f59e0b;">Update Job Posting</button>
            </form>
        </div>
    </div>
    
    <script src="../assets/js/employer_sidebar.js"></script>
</body>
</html>