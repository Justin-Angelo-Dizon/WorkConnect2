<?php
session_start();

// Connect to your database
require_once '../includes/db_connect.php';

// SECURITY CHECK
if (!isset($_SESSION['jobseeker_id']) || $_SESSION['role'] !== 'jobseeker') {
    header("Location: jobseeker_login.php");
    exit();
}

$user_id = $_SESSION['jobseeker_id'];

// 1. CHECK IF THE PROFILE IS SET UP AND HAS ENOUGH INFO
$stmt = $conn->prepare("SELECT education, skills, certifications FROM jobseeker_profiles WHERE user_id = ?");
$stmt->bind_param("i", $user_id);
$stmt->execute();
$result = $stmt->get_result();

$profile_is_setup = false;
$insufficient_info = false; 
$user_edu = "";
$user_skills = "";
$user_certs = "";

if ($result->num_rows > 0) {
    $profile = $result->fetch_assoc();
    $edu_text = trim($profile['education']);
    $skills_text = trim($profile['skills']);
    $user_certs = trim($profile['certifications'] ?? ''); 
    
    // Verify that the required fields actually have text in them
    if (!empty($edu_text) && !empty($skills_text)) {
        if (strlen($edu_text) < 8 || strlen($skills_text) < 8) {
            $insufficient_info = true;
        } else {
            $profile_is_setup = true;
            $user_edu = $edu_text;
            $user_skills = $skills_text;
        }
    }
}
$stmt->close();

// 2. THE GEMINI API INTEGRATION
function getAICareerTrajectory($skills, $edu, $certs) {
    $apiKey = GEMINI_API_KEY;

    if (empty($apiKey)) {
        error_log('Career Compass: GEMINI_API_KEY is not set in .env');
        $GLOBALS['career_compass_debug'] = 'GEMINI_API_KEY is missing from your .env file.';
        return false;
    }

    // NOTE: 'gemini-3.6-flash' is not a valid/published Gemini model id, which is what was
    // causing every request to fail. The README and original integration both target the
    // Gemini 2.5 Flash model, so that's restored here.
    $model = 'gemini-2.5-flash';
    $url = "https://generativelanguage.googleapis.com/v1beta/models/{$model}:generateContent";

    $prompt = "You are an expert career counselor specializing in the local job market of Valenzuela City, Philippines (an industrial, manufacturing, logistics, and growing IT commercial hub). 
               Based on this Education: '$edu', Skills: '$skills', and Certifications/Licenses: '$certs', provide a realistic 5-year career path. 
               CRITICAL: The career roles MUST be highly practical and attainable for someone living and working in or near Valenzuela City. Do NOT suggest unrealistic roles (e.g., Astronaut).
               
               Respond ONLY with a valid JSON array of EXACTLY 3 objects representing 'Year 1', 'Year 3', and 'Year 5'. 
               Each year object MUST have a 'year' key and a 'roles' key.
               The 'roles' key MUST be an array containing EXACTLY 3 different job role options.
               Each job role object MUST have these exact keys: 'title', 'focus', and 'skills_to_learn' (which must be an array of string tags). Do not include markdown formatting.";

    $payload = [
        "contents" => [
            ["parts" => [["text" => $prompt]]]
        ],
        "generationConfig" => [
            "response_mime_type" => "application/json"
        ]
    ];

    // Limited retry strategy for HTTP 429 (rate limit / quota).
    // Max 2 attempts total (1 retry), with a short backoff. This intentionally
    // does NOT loop forever and does NOT retry on non-429 errors.
    $max_attempts = 2;
    $response = false;
    $curl_error = '';
    $http_code = 0;

    for ($attempt = 1; $attempt <= $max_attempts; $attempt++) {
        $ch = curl_init($url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($payload));
        curl_setopt($ch, CURLOPT_HTTPHEADER, [
            'Content-Type: application/json',
            'x-goog-api-key: ' . $apiKey,
        ]);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
        curl_setopt($ch, CURLOPT_TIMEOUT, 30);

        $response = curl_exec($ch);
        $curl_error = curl_error($ch);
        $http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($response !== false && $http_code === 429 && $attempt < $max_attempts) {
            error_log("Career Compass: Gemini API HTTP 429 on attempt {$attempt}, retrying once after backoff.");
            usleep(800000); // 0.8s backoff, single retry only
            continue;
        }
        break;
    }

    if ($response === false) {
        error_log('Career Compass: Gemini cURL error: ' . $curl_error);
        $GLOBALS['career_compass_debug'] = 'cURL error: ' . $curl_error;
        return false;
    }

    if ($http_code === 429) {
        error_log("Career Compass: Gemini API still rate-limited (HTTP 429) after retry: {$response}");
        $GLOBALS['career_compass_debug'] = 'Gemini API rate limit/quota exceeded (HTTP 429) after 1 retry. Please try again in a moment, or check your Gemini API usage/plan limits.';
        return false;
    }

    if ($http_code !== 200) {
        error_log("Career Compass: Gemini API returned HTTP {$http_code}: {$response}");
        $GLOBALS['career_compass_debug'] = "Gemini API returned HTTP {$http_code}. See PHP error log for the full response.";
        return false;
    }

    $decoded_response = json_decode($response, true);
    $model_text = $decoded_response['candidates'][0]['content']['parts'][0]['text'] ?? null;

    if (!is_string($model_text)) {
        error_log('Career Compass: unexpected Gemini response shape: ' . $response);
        $GLOBALS['career_compass_debug'] = 'Gemini response did not contain the expected candidates[0].content.parts[0].text field.';
        return false;
    }

    $trajectory = json_decode($model_text, true);

    if (json_last_error() !== JSON_ERROR_NONE || !is_array($trajectory)) {
        error_log('Career Compass: could not parse JSON returned by the model: ' . $model_text);
        $GLOBALS['career_compass_debug'] = 'Could not parse the JSON career trajectory returned by the model.';
        return false;
    }

    return $trajectory;
}

// 3. GENERATE TRAJECTORY ONLY IF PROFILE EXISTS AND IS SUFFICIENT
$trajectory_timeline = [];
$api_failed = false;

if ($profile_is_setup && !$insufficient_info) {
    $trajectory_timeline = getAICareerTrajectory($user_skills, $user_edu, $user_certs);
    if ($trajectory_timeline === false) {
        $api_failed = true;
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Career Compass - WorkConnect</title>
    <link rel="stylesheet" href="../assets/css/jobseeker_style.css">
</head>
<body class="jobseeker-body-bg">

    <?php include 'jobseeker_navbar.php'; ?>

    <div class="dashboard-wrapper">
        <div class="compass-hero">
            <span class="compass-icon">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M12 2v4M12 18v4M4.93 4.93l2.83 2.83M16.24 16.24l2.83 2.83M2 12h4M18 12h4M4.93 19.07l2.83-2.83M16.24 7.76l2.83-2.83"/>
                </svg>
            </span>
            <div class="compass-hero-text">
                <h1>AI Career Compass</h1>
                <p>Your multi-path 5-year trajectory based on your skills, education, and certifications.</p>
            </div>
        </div>

        <div class="compass-container">
            
            <?php if (!$profile_is_setup && !$insufficient_info): ?>
                <div class="compass-status-card warning">
                    <h2>Profile Not Setup</h2>
                    <p>You need to input your education and skills before the AI can generate your career compass.</p>
                    <a href="profile_setup.php" class="btn-jobseeker">Setup Profile Now</a>
                </div>

            <?php elseif ($insufficient_info): ?>
                <div class="compass-status-card warning">
                    <h2>Insufficient Information Provided</h2>
                    <p>Your entered Education or Skills are too short for the AI to analyze effectively. Please enter sufficient, descriptive details about your background to generate an accurate career roadmap.</p>
                    <a href="profile_setup.php" class="btn-jobseeker">Update Profile Details</a>
                </div>

            <?php elseif ($api_failed): ?>
                <div class="compass-status-card error">
                    <h2>API Connection Failed</h2>
                    <p>We could not reach the Gemini AI service. Please try again in a moment.</p>
                    <?php if (defined('APP_ENV') && APP_ENV === 'development' && !empty($GLOBALS['career_compass_debug'])): ?>
                        <p class="dev-diagnostics">
                            <strong>Dev diagnostics:</strong> <?php echo htmlspecialchars($GLOBALS['career_compass_debug']); ?><br>
                            Full details are also written to your PHP error log.
                        </p>
                    <?php endif; ?>
                </div>

            <?php else: ?>
                <!-- Profile Baseline Card -->
                <div class="current-profile-summary">
                    <h3>Profile Baseline Analyzed by AI</h3>
                    <div class="baseline-grid">
                        <div class="baseline-field">
                            <span class="baseline-field-label">Education</span>
                            <span class="baseline-field-value"><?php echo htmlspecialchars($user_edu); ?></span>
                        </div>
                        <div class="baseline-field">
                            <span class="baseline-field-label">Active Skills</span>
                            <span class="baseline-field-value"><?php echo htmlspecialchars($user_skills); ?></span>
                        </div>
                        <div class="baseline-field">
                            <span class="baseline-field-label">Certifications</span>
                            <span class="baseline-field-value"><?php echo !empty($user_certs) ? htmlspecialchars($user_certs) : '<span style="color:var(--cc-text-muted); font-style:italic;">None provided</span>'; ?></span>
                        </div>
                    </div>
                </div>

                <!-- Straight Vertical Timeline -->
                <div class="timeline">
                    <?php foreach ($trajectory_timeline as $phase): ?>
                        <div class="timeline-item">
                            <div class="timeline-dot"></div>
                            <span class="timeline-year"><?php echo htmlspecialchars($phase['year']); ?></span>
                            
                            <div class="timeline-content">
                                <?php if (isset($phase['roles']) && is_array($phase['roles'])): ?>
                                    <?php foreach ($phase['roles'] as $role): ?>
                                        <div class="role-card">
                                            <div class="role-header">
                                                <div class="role-title-area">
                                                    <div class="role-icon-box">
                                                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                                            <rect x="2" y="7" width="20" height="14" rx="2" ry="2"/>
                                                            <path d="M16 21V5a2 2 0 0 0-2-2h-4a2 2 0 0 0-2 2v16"/>
                                                        </svg>
                                                    </div>
                                                    <div>
                                                        <h3 class="role-title"><?php echo htmlspecialchars($role['title']); ?></h3>
                                                        <p class="timeline-focus"><?php echo htmlspecialchars($role['focus']); ?></p>
                                                    </div>
                                                </div>
                                                
                                                <a href="job_catalog.php?search=<?php echo urlencode($role['title']); ?>" class="btn-view-job">
                                                    <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                                                        <circle cx="11" cy="11" r="7"/>
                                                        <path d="m21 21-4.3-4.3"/>
                                                    </svg>
                                                    View Local Jobs
                                                </a>
                                            </div>
                                            
                                            <div class="skills-to-learn">
                                                <strong>Recommended Skills to Learn:</strong>
                                                <div class="skill-tags">
                                                    <?php 
                                                    $skills_list = is_array($role['skills_to_learn']) ? $role['skills_to_learn'] : explode(',', $role['skills_to_learn']);
                                                    foreach ($skills_list as $skill): ?>
                                                        <span class="skill-badge"><?php echo htmlspecialchars(trim($skill)); ?></span>
                                                    <?php endforeach; ?>
                                                </div>
                                            </div>
                                        </div>
                                    <?php endforeach; ?>
                                <?php else: ?>
                                    <p style="color: var(--cc-navy);">Error: AI did not return role arrays properly.</p>
                                <?php endif; ?>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>

        </div>
    </div>

    <script src="../assets/js/jobseeker_sidebar.js"></script>
</body>
</html>