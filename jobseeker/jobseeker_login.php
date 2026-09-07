<?php if (isset($_SESSION['registration_success'])): ?>
    <div class="alert alert-success">
        <?= $_SESSION['registration_success']; ?>
        <?php unset($_SESSION['registration_success']); // Clear it so it doesn't show forever ?>
    </div>
<?php endif; ?>
<?php
// Start the session to manage user login state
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
        // --- SECURE DATABASE CHECK (Commented out until DB is connected) ---
        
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

            <?php if (!empty($error_message)): ?>
                <div class="alert alert-error"><?php echo $error_message; ?></div>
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