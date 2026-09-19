<?php
// Start the session FIRST before doing anything else
session_start();

// If the jobseeker is already logged in, redirect them directly to their dashboard
if (isset($_SESSION['jobseeker_id'])) {
    header("Location: jobseeker_dashboard.php");
    exit();
}

require_once '../includes/db_connect.php';

$error_message = "";

if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $email = trim($_POST['email']);
    $password = trim($_POST['password']);

    // Basic Validation
    if (empty($email) || empty($password)) {
        $error_message = "Please enter both email and password.";
    } else {
        // --- SECURE DATABASE CHECK ---
        
        // 1. Prepare the statement to fetch the user by email and ensure they are a jobseeker
        $stmt = $conn->prepare("SELECT id, first_name, password FROM users WHERE email = ? AND role = 'jobseeker'");
        $stmt->bind_param("s", $email);
        $stmt->execute();
        $result = $stmt->get_result();

        // 2. Check if a user exists with that email
        if ($result->num_rows === 1) {
            $user = $result->fetch_assoc();
            
            // 3. Verify the hashed password
            if (password_verify($password, $user['password'])) {
                // Password is correct! Set session variables
                $_SESSION['jobseeker_id'] = $user['id'];
                $_SESSION['jobseeker_name'] = $user['first_name'];
                $_SESSION['role'] = 'jobseeker';
                
                // Redirect to the dashboard
                header("Location: jobseeker_dashboard.php");
                exit();
            } else {
                $error_message = "Invalid password.";
            }
        } else {
            $error_message = "No jobseeker account found with that email.";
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
    <title>Jobseeker Login - WorkConnect</title>
    <link rel="stylesheet" href="../assets/css/jobseeker_style.css">
    <style>
        /* Updated Modern Button Style - Dark to Teal */
        .btn-jobseeker {
            background-color: #0f172a; /* Sleek dark slate/black */
            color: white;
            padding: 14px 20px;
            border: none;
            border-radius: 8px; /* Clean rounded corners */
            cursor: pointer;
            font-weight: bold;
            font-size: 1rem;
            width: 100%; /* Full width for the form */
            transition: background-color 0.3s ease, transform 0.1s ease;
            display: inline-block;
            text-align: center;
            margin-top: 10px;
        }

        .btn-jobseeker:hover {
            background-color: #0d9488; /* Lights up with Brand Teal on hover */
        }

        .btn-jobseeker:active {
            transform: scale(0.98); /* Slight click 'press' effect */
        }
    </style>
</head>
<body class="jobseeker-auth-body">

    <div class="auth-wrapper">
        <div class="auth-brand">
            <span class="brand-mark">W</span>
            <span class="brand-text">WorkConnect</span>
        </div>
        <div class="auth-card">
            <div class="auth-header">
                <h2>Welcome Back</h2>
                <p>Log in to your Jobseeker account to continue.</p>
            </div>

            <!-- SUCCESS MESSAGE (Properly placed inside the card) -->
            <?php if (isset($_SESSION['registration_success'])): ?>
                <div class="alert alert-success" style="padding: 15px; background: #dcfce7; color: #166534; border: 1px solid #bbf7d0; border-radius: 6px; margin-bottom: 20px; text-align: center; font-weight: bold;">
                    <?= $_SESSION['registration_success']; ?>
                    <?php unset($_SESSION['registration_success']); // Clear it so it doesn't show forever ?>
                </div>
            <?php endif; ?>

            <!-- ERROR MESSAGE -->
            <?php if (!empty($error_message)): ?>
                <div class="alert alert-error" style="padding: 15px; background: #fee2e2; color: #991b1b; border: 1px solid #f87171; border-radius: 6px; margin-bottom: 20px; text-align: center;">
                    <?php echo $error_message; ?>
                </div>
            <?php endif; ?>

            <form action="jobseeker_login.php" method="POST">
                <div class="form-group">
                    <label for="email">Email Address</label>
                    <input type="email" id="email" name="email" required placeholder="Enter your registered email">
                </div>

                <div class="form-group">
                    <label for="password">Password</label>
                    <input type="password" id="password" name="password" required placeholder="Enter your password">
                </div>

                <button type="submit" class="btn-jobseeker">Log In</button>
            </form>

            <div class="auth-footer">
                <p>Don't have an account? <a href="jobseeker_register.php">Register here</a></p>
                <p class="employer-link">Are you an employer? <a href="../employer/employer_login.php">Log in to company portal</a></p>
            </div>
        </div>
    </div>

</body>
</html>