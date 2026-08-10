<?php
session_start();

// SECURITY CHECK: Must be logged in
if (!isset($_SESSION['jobseeker_id']) || $_SESSION['role'] !== 'jobseeker') {
    header("Location: jobseeker_login.php");
    exit();
}

require_once '../includes/db_connect.php'; 

// Fetch URL parameters (e.g., report_employer.php?type=job&id=15)
$reported_type_raw = $_GET['type'] ?? 'general'; 
$reported_id = isset($_GET['id']) && is_numeric($_GET['id']) ? intval($_GET['id']) : null;

// Map the URL parameter to the strict ENUM required by our database
$db_reported_type = 'Bug'; // Default fallback
if ($reported_type_raw === 'job') {
    $db_reported_type = 'Job';
} elseif ($reported_type_raw === 'employer') {
    $db_reported_type = 'Employer';
}

$success_message = "";
$error_message = "";

if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $report_category = $_POST['report_category'];
    $report_description = trim($_POST['report_description']);
    $evidence_link = trim($_POST['evidence_link']);
    
    if (empty($report_description) || empty($report_category)) {
        $error_message = "Please select a category and provide details about the issue.";
    } else {
        // Format the reason beautifully for the Admin Dashboard
        $full_reason = "Category: " . htmlspecialchars($report_category) . "\n\n";
        $full_reason .= "Details:\n" . htmlspecialchars($report_description);
        
        if (!empty($evidence_link)) {
            $full_reason .= "\n\nEvidence Link: " . htmlspecialchars($evidence_link);
        }

        // Insert directly into the reports table
        $stmt = $conn->prepare("INSERT INTO reports (reporter_id, reported_type, reported_id, reason) VALUES (?, ?, ?, ?)");
        
        // "isis" = Integer, String, Integer, String
        $reporter_id = $_SESSION['jobseeker_id'];
        $stmt->bind_param("isis", $reporter_id, $db_reported_type, $reported_id, $full_reason);
        
        if ($stmt->execute()) {
            $success_message = "Your report has been submitted successfully. Our admin team will review this shortly. Thank you for keeping WorkConnect safe.";
        } else {
            $error_message = "A database error occurred while submitting your report. Please try again.";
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
    <title>Report an Issue - WorkConnect</title>
    <link rel="stylesheet" href="../assets/css/jobseeker_style.css">
    <style>
        .report-container { max-width: 600px; margin: 0 auto; background: white; padding: 30px; border-radius: 10px; box-shadow: 0 4px 6px rgba(0,0,0,0.05); border-top: 4px solid var(--error-text); }
        .report-header { margin-bottom: 20px; }
        .report-header h2 { color: var(--error-text); margin-top: 0; }
        .report-header p { color: var(--text-muted); font-size: 0.95rem; line-height: 1.5; }
        .btn-report-submit { background: var(--error-text); color: white; border: none; padding: 12px 20px; border-radius: 5px; font-weight: bold; cursor: pointer; width: 100%; font-size: 1rem; }
        .btn-report-submit:hover { background: #dc2626; }
    </style>
</head>
<body>

    <?php include 'jobseeker_navbar.php'; ?>

    <div class="dashboard-wrapper">
        <div class="back-link-container">
            <a href="javascript:history.back()" class="back-link">← Go Back</a>
        </div>

        <div class="report-container">
            <div class="report-header">
                <h2>⚠️ Report an Issue</h2>
                <p>WorkConnect maintains strict guidelines for employers. If you experience harassment, fake job postings, or suspicious behavior, report it here.</p>
            </div>

            <?php if (!empty($error_message)): ?>
                <div class="alert alert-error"><?php echo $error_message; ?></div>
            <?php endif; ?>

            <?php if (!empty($success_message)): ?>
                <div class="alert alert-success">
                    <?php echo $success_message; ?>
                    <br><br>
                    <a href="my_reports.php" style="color: var(--success-text); font-weight: bold; text-decoration: underline;">View My Reports →</a>
                </div>
            <?php else: ?>

                <form action="report_employer.php?type=<?php echo htmlspecialchars($reported_type_raw); ?>&id=<?php echo htmlspecialchars($reported_id); ?>" method="POST">
                    
                    <div class="form-group">
                        <label for="report_category">Reason for Report</label>
                        <select id="report_category" name="report_category" class="form-control" required>
                            <option value="">-- Select a reason --</option>
                            <option value="Fake or Misleading Job Posting">Fake or Misleading Job Posting</option>
                            <option value="Scam / Asking for Money">Scam / Asking for Money</option>
                            <option value="Harassment or Abusive Messages">Harassment or Abusive Messages</option>
                            <option value="Discriminatory Hiring Practices">Discriminatory Hiring Practices</option>
                            <option value="Other">Other</option>
                        </select>
                    </div>

                    <div class="form-group">
                        <label for="report_description">Detailed Description</label>
                        <textarea id="report_description" name="report_description" class="form-control" rows="5" required placeholder="Please explain exactly what happened. Include specific details here..."></textarea>
                    </div>

                    <div class="form-group">
                        <label for="report_evidence">Evidence Link (Optional)</label>
                        <input type="text" id="evidence_link" name="evidence_link" class="form-control" placeholder="Link to a screenshot or external proof (e.g., Google Drive link)">
                        <small style="color: var(--text-muted); display: block; margin-top: 5px;">This helps our admins resolve the ticket faster.</small>
                    </div>

                    <button type="submit" class="btn-report-submit">Submit Official Report</button>
                </form>

            <?php endif; ?>
        </div>
    </div>

    <script src="../assets/js/navbar.js"></script>
</body>
</html>