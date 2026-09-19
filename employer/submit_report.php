<?php
// submit_report.php
session_start();
require '../includes/db_connect.php'; 

// Security Check
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'employer') {
    header("Location: employer_login.php");
    exit();
}

$employer_id = $_SESSION['user_id'];
$success_message = '';
$error_message = '';

// --- NEW FEATURE: Fetch applicants who have applied to this employer's jobs ---
// We use DISTINCT so if a user applied to 2 jobs, their name only shows up once in the dropdown
$applicant_query = "
    SELECT DISTINCT u.id, u.first_name, u.last_name 
    FROM users u
    JOIN applications a ON u.id = a.jobseeker_id
    JOIN jobs j ON a.job_id = j.id
    WHERE j.employer_id = ?
    ORDER BY u.first_name ASC
";
$stmt_app = $conn->prepare($applicant_query);
$stmt_app->bind_param("i", $employer_id);
$stmt_app->execute();
$applicants = $stmt_app->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt_app->close();
// ------------------------------------------------------------------------------

if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $report_type_raw = $_POST['report_type'];
    $reason = trim($_POST['reason']);
    $evidence_link = trim($_POST['evidence_link'] ?? '');
    
    // Map the form input to the strict ENUM required by our database
    $db_reported_type = ($report_type_raw === 'bug') ? 'Bug' : 'Jobseeker';

    // If it's a bug, there is no specific entity ID. Otherwise, grab the ID from the dropdown.
    $entity_id = NULL;
    if ($db_reported_type === 'Jobseeker' && !empty($_POST['entity_id'])) {
        $entity_id = (int)$_POST['entity_id'];
    }

    if (empty($reason)) {
        $error_message = "Please provide details for your report.";
    } elseif ($db_reported_type === 'Jobseeker' && empty($entity_id)) {
        $error_message = "Please select an applicant from the dropdown to report.";
    } else {
        
        // Format the reason beautifully for the Admin Dashboard
        $full_reason = htmlspecialchars($reason);
        if (!empty($evidence_link)) {
            $full_reason .= "\n\nEvidence Link: " . htmlspecialchars($evidence_link);
        }

        // Insert into the reports table using the correct column names
        $stmt = $conn->prepare("INSERT INTO reports (reporter_id, reported_type, reported_id, reason) VALUES (?, ?, ?, ?)");
        
        $stmt->bind_param("isis", $employer_id, $db_reported_type, $entity_id, $full_reason);

        if ($stmt->execute()) {
            $success_message = "Your report has been successfully submitted to the Admin. We will review it shortly.";
            $_POST = array(); // Clear the form
        } else {
            $error_message = "Error submitting report. Please try again later.";
        }
        $stmt->close();
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Submit a Report - WorkConnect</title>
    <link rel="stylesheet" href="../assets/css/style.css">
    <link rel="stylesheet" href="../assets/css/employer_style.css">
    <style>
        .btn-theme-solid {
            background-color: #4f46e5; /* Matches the employer sidebar active state */
            color: white;
            transition: background 0.2s;
        }
        .btn-theme-solid:hover {
            background-color: #4338ca;
        }
    </style>
</head>
<body class="employer-body-bg">

<?php include 'employer_navbar.php'; ?>

    <div class="profile-container" style="max-width: 600px; margin: 40px auto; background: white; padding: 30px; border-radius: 10px; box-shadow: 0 4px 6px rgba(0,0,0,0.05); border-top: 4px solid #4f46e5;">
        
        <div class="back-link-container" style="margin-bottom: 20px;">
            <a href="my_reports.php" style="color: #64748b; text-decoration: none; font-size: 0.9rem; font-weight: bold; transition: color 0.2s;" onmouseover="this.style.color='#0f172a'" onmouseout="this.style.color='#64748b'">← Back to My Reports</a>
        </div>

        <div class="auth-header" style="text-align: left; margin-bottom: 25px;">
            <h2 style="color: #0f172a; margin-top: 0; display: flex; align-items: center; gap: 10px;">
                <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="#4f46e5" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/></svg>
                Submit a Report
            </h2>
            <p style="color: #64748b; font-size: 0.95rem; line-height: 1.5;">Help us keep WorkConnect safe. Report inappropriate applicants, spam, or platform bugs directly to the system administrator.</p>
        </div>

        <?php if(!empty($error_message)): ?>
            <div style="color: #b91c1c; background: #fee2e2; padding: 15px; border-radius: 8px; border: 1px solid #fecaca; margin-bottom: 20px; font-weight: bold;">
                <?= $error_message ?>
            </div>
        <?php endif; ?>
        
        <?php if(!empty($success_message)): ?>
            <div style="color: #166534; background: #dcfce7; padding: 15px; border-radius: 8px; border: 1px solid #bbf7d0; margin-bottom: 20px;">
                <strong>Success!</strong> <?= $success_message ?>
                <br><br>
                <a href="my_reports.php" style="color: #166534; font-weight: bold; text-decoration: underline;">View my submitted reports &rarr;</a>
            </div>
        <?php else: ?>

            <form action="submit_report.php" method="POST">
                
                <div class="form-group" style="margin-bottom: 20px;">
                    <label for="report_type" style="display: block; font-weight: bold; margin-bottom: 8px; color: #1e293b;">What are you reporting? *</label>
                    <select name="report_type" id="report_type" required style="width: 100%; padding: 12px; border-radius: 6px; border: 1px solid #cbd5e1; font-size: 1rem; background-color: #f8fafc; outline: none; transition: border-color 0.2s;" onfocus="this.style.borderColor='#4f46e5'" onblur="this.style.borderColor='#cbd5e1'" onchange="toggleEntityField()">
                        <option value="user" <?= (isset($_POST['report_type']) && $_POST['report_type'] == 'user') ? 'selected' : '' ?>>A Suspicious Jobseeker / Applicant</option>
                        <option value="bug" <?= (isset($_POST['report_type']) && $_POST['report_type'] == 'bug') ? 'selected' : '' ?>>A Technical Bug / Platform Issue</option>
                    </select>
                </div>

                <div class="form-group" id="entity_id_group" style="margin-bottom: 20px;">
                    <label for="entity_id" style="display: block; font-weight: bold; margin-bottom: 8px; color: #1e293b;">Select the Applicant *</label>
                    
                    <?php if (count($applicants) > 0): ?>
                        <select name="entity_id" id="entity_id" style="width: 100%; padding: 12px; border-radius: 6px; border: 1px solid #cbd5e1; font-size: 1rem; background-color: #f8fafc; outline: none; transition: border-color 0.2s;" onfocus="this.style.borderColor='#4f46e5'" onblur="this.style.borderColor='#cbd5e1'">
                            <option value="">-- Choose an applicant from your jobs --</option>
                            <?php foreach ($applicants as $app): ?>
                                <option value="<?= $app['id'] ?>"><?= htmlspecialchars($app['first_name'] . ' ' . $app['last_name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    <?php else: ?>
                        <div style="padding: 12px; background: #f1f5f9; border-radius: 6px; border: 1px dashed #cbd5e1; color: #64748b; font-size: 0.9rem;">
                            No applicants have applied to your jobs yet. You can only report applicants who have interacted with your company.
                        </div>
                    <?php endif; ?>
                </div>

                <div class="form-group" style="margin-bottom: 20px;">
                    <label for="reason" style="display: block; font-weight: bold; margin-bottom: 8px; color: #1e293b;">Report Details *</label>
                    <textarea id="reason" name="reason" class="form-control" required placeholder="Please describe the issue in detail... (e.g., 'This applicant submitted a fake diploma' or 'The inbox page is crashing.')" style="width: 100%; min-height: 150px; padding: 12px; border-radius: 6px; border: 1px solid #cbd5e1; outline: none; resize: vertical; box-sizing: border-box; transition: border-color 0.2s;" onfocus="this.style.borderColor='#4f46e5'" onblur="this.style.borderColor='#cbd5e1'"><?= htmlspecialchars($_POST['reason'] ?? '') ?></textarea>
                </div>

                <div class="form-group" style="margin-bottom: 25px;">
                    <label for="evidence_link" style="display: block; font-weight: bold; margin-bottom: 8px; color: #1e293b;">Evidence Link (Optional)</label>
                    <input type="text" id="evidence_link" name="evidence_link" class="form-control" placeholder="Link to a screenshot or external proof (e.g., Google Drive link)" value="<?= htmlspecialchars($_POST['evidence_link'] ?? '') ?>" style="width: 100%; padding: 12px; border-radius: 6px; border: 1px solid #cbd5e1; outline: none; box-sizing: border-box; transition: border-color 0.2s;" onfocus="this.style.borderColor='#4f46e5'" onblur="this.style.borderColor='#cbd5e1'">
                    <small style="color: #64748b; font-size: 0.85rem; display: block; margin-top: 5px;">This helps our admins resolve the ticket faster.</small>
                </div>

                <button type="submit" class="btn-theme-solid" style="width: 100%; padding: 14px; font-size: 1.05rem; font-weight: bold; border: none; border-radius: 6px; cursor: pointer;">Submit Official Report</button>
            </form>
            
        <?php endif; ?>
    </div>

    <script>
        function toggleEntityField() {
            var reportType = document.getElementById("report_type").value;
            var entityGroup = document.getElementById("entity_id_group");
            
            if (reportType === "bug") {
                entityGroup.style.display = "none";
            } else {
                entityGroup.style.display = "block";
            }
        }
        
        // Run on page load to set the initial state correctly
        window.onload = toggleEntityField;
    </script>
 <script src="../assets/js/employer_sidebar.js"></script>
</body>
</html>