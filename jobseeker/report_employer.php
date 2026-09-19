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
        /* CSS Override to match the Teal/Dark Blue Theme */
        .report-container {
            background-color: #ffffff;
            border-radius: 8px;
            box-shadow: 0 4px 6px rgba(0, 0, 0, 0.05);
            border-top: 4px solid #0d9488; /* Changed from red to theme teal */
            max-width: 700px;
            margin: 20px auto;
            padding: 30px;
        }

        .report-header h2 {
            color: #0f172a; /* Changed from red to theme dark blue */
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 10px;
            margin-top: 0;
            margin-bottom: 10px;
        }

        .report-header svg {
            color: #0d9488; /* Match SVG icon to theme teal */
        }

        .report-header p {
            color: #64748b;
            text-align: center;
            margin-bottom: 25px;
            font-size: 0.95rem;
            line-height: 1.5;
        }

        .btn-theme-solid {
            background-color: #0d9488; /* Theme Teal */
            color: white;
            padding: 12px 20px;
            border: none;
            border-radius: 6px;
            cursor: pointer;
            font-weight: bold;
            width: 100%;
            font-size: 1rem;
            transition: background 0.2s;
        }

        .btn-theme-solid:hover {
            background-color: #0f766e; /* Darker Teal on hover */
        }

        /* Go Back Link */
        .back-link-container {
            max-width: 700px;
            margin: 0 auto 15px auto;
        }
        .back-link {
            color: #64748b;
            text-decoration: none;
            font-weight: bold;
            font-size: 0.9rem;
            transition: color 0.2s;
        }
        .back-link:hover {
            color: #0f172a;
        }

        .help-text {
            display: block;
            font-size: 0.8rem;
            color: #94a3b8;
        }
    </style>
</head>
<body class="jobseeker-body-bg">

    <?php include 'jobseeker_navbar.php'; ?>

    <div class="dashboard-wrapper">
        <div class="back-link-container">
            <a href="javascript:history.back()" class="back-link">← Go Back</a>
        </div>

        <div class="report-container">
            <div class="report-header">
                <h2>
                    <!-- Updated SVG to a shield to match the security theme -->
                    <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                        <path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/>
                    </svg>
                    Report an Issue
                </h2>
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
                        <span class="help-text" style="margin-top: 6px;">This helps our admins resolve the ticket faster.</span>
                    </div>

                    <button type="submit" class="btn-theme-solid">Submit Official Report</button>
                </form>

            <?php endif; ?>
        </div>
    </div>

    <script src="../assets/js/jobseeker_sidebar.js"></script>
</body>
</html>