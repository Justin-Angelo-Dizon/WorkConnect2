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
    // API Key is now securely pulled from config.php (via .env)
    $apiKey = GEMINI_API_KEY;
    
    $url = "https://generativelanguage.googleapis.com/v1beta/models/gemini-2.5-flash:generateContent?key=" . $apiKey;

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

    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($payload));
    curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false); 

    $response = curl_exec($ch);
    $http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($http_code == 200 && $response) {
        $result_data = json_decode($response, true);
        if (isset($result_data['candidates'][0]['content']['parts'][0]['text'])) {
            $ai_json_text = $result_data['candidates'][0]['content']['parts'][0]['text'];
            $parsed_json = json_decode($ai_json_text, true);
            
            if (is_array($parsed_json)) {
                return $parsed_json;
            }
        }
    }

    return false; 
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
    <style>
        .role-card {
            background-color: #f8fafc;
            border: 1px solid #e2e8f0;
            border-radius: 8px;
            padding: 20px;
            margin-bottom: 15px;
            box-shadow: 0 2px 4px rgba(0,0,0,0.02);
            transition: transform 0.2s;
        }
        .role-card:hover {
            transform: translateY(-2px);
            border-color: #cbd5e1;
            box-shadow: 0 4px 6px rgba(0,0,0,0.05);
        }
        .role-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 10px;
            margin-bottom: 10px;
            padding-bottom: 10px;
            border-bottom: 1px solid #e2e8f0;
        }
        .role-title {
            margin: 0;
            color: #0f172a;
            font-size: 1.25rem;
        }
        
        /* THE FIX: Button is now directly tied to your global theme variable! */
        .btn-view-job {
            background-color: var(--jobseeker-primary, #008080);
            color: white;
            text-decoration: none;
            padding: 8px 16px;
            border-radius: 6px;
            font-size: 0.85rem;
            font-weight: bold;
            transition: all 0.3s ease;
            white-space: nowrap;
            border: 1px solid transparent;
        }
        .btn-view-job:hover {
            opacity: 0.9;
            transform: translateY(-1px);
            box-shadow: 0 4px 6px rgba(0,0,0,0.1);
        }
    </style>
</head>
<body>

    <?php include 'jobseeker_navbar.php'; ?>

    <div class="dashboard-wrapper">
        <div class="dashboard-header" style="text-align: center; margin-bottom: 40px;">
            <h1 style="color: var(--jobseeker-primary);">AI Career Compass 🧭</h1>
            <p>Your multi-path 5-year trajectory based on your skills, education, and certifications.</p>
        </div>

        <div class="compass-container">
            
            <?php if (!$profile_is_setup && !$insufficient_info): ?>
                <div style="text-align: center; padding: 40px; background-color: #FFFBEB; border: 1px solid #FEF08A; border-radius: 8px;">
                    <h2 style="color: #B45309; margin-bottom: 10px;">⚠️ Profile Not Setup</h2>
                    <p style="color: #92400E; margin-bottom: 20px;">You need to input your education and skills before the AI can generate your career compass.</p>
                    <a href="profile_setup.php" class="btn-jobseeker" style="display: inline-block; width: auto; padding: 12px 24px;">Setup Profile Now</a>
                </div>

            <?php elseif ($insufficient_info): ?>
                <div style="text-align: center; padding: 40px; background-color: #FFFBEB; border: 1px solid #FEF08A; border-radius: 8px;">
                    <h2 style="color: #B45309; margin-bottom: 10px;">⚠️ Insufficient Information Provided</h2>
                    <p style="color: #92400E; margin-bottom: 20px;">Your entered Education or Skills are too short for the AI to analyze effectively. Please enter sufficient, descriptive details about your background to generate an accurate career roadmap.</p>
                    <a href="profile_setup.php" class="btn-jobseeker" style="display: inline-block; width: auto; padding: 12px 24px;">Update Profile Details</a>
                </div>

            <?php elseif ($api_failed): ?>
                <div style="text-align: center; padding: 40px; background-color: #FEF2F2; border: 1px solid #FECACA; border-radius: 8px;">
                    <h2 style="color: #B91C1C; margin-bottom: 10px;">❌ API Connection Failed</h2>
                    <p style="color: #991B1B;">We could not reach the Gemini AI service. Please verify your API key or check your internet connection and try again.</p>
                </div>

            <?php else: ?>
                <div class="current-profile-summary">
                    <h3>Profile Baseline Analyzed by AI:</h3>
                    <p><strong>Education:</strong> <?php echo htmlspecialchars($user_edu); ?></p>
                    <p><strong>Active Skills:</strong> <?php echo htmlspecialchars($user_skills); ?></p>
                    <p><strong>Certifications:</strong> <?php echo !empty($user_certs) ? htmlspecialchars($user_certs) : '<span style="color:#94a3b8; font-style:italic;">None provided</span>'; ?></p>
                </div>

                <div class="timeline">
                    <?php foreach ($trajectory_timeline as $phase): ?>
                        <div class="timeline-item">
                            <div class="timeline-dot" style="background-color: var(--jobseeker-primary, #008080); border-color: #cbd5e1;"></div>
                            <div class="timeline-content" style="background: transparent; border: none; box-shadow: none; padding: 0;">
                                
                                <h2 class="timeline-year" style="color: var(--jobseeker-primary, #008080); font-size: 1.8rem; margin-bottom: 20px; padding-left: 5px; border-bottom: 3px solid var(--jobseeker-primary, #008080); display: inline-block;"><?php echo htmlspecialchars($phase['year']); ?></h2>
                                
                                <?php if (isset($phase['roles']) && is_array($phase['roles'])): ?>
                                    <?php foreach ($phase['roles'] as $role): ?>
                                        <div class="role-card">
                                            <div class="role-header">
                                                <h3 class="role-title"><?php echo htmlspecialchars($role['title']); ?></h3>
                                                
                                                <a href="job_catalog.php?search=<?php echo urlencode($role['title']); ?>" class="btn-view-job">
                                                    🔍 View Local Jobs
                                                </a>
                                            </div>
                                            
                                            <p class="timeline-focus" style="margin-top: 0; color: #475569; line-height: 1.5;"><?php echo htmlspecialchars($role['focus']); ?></p>
                                            
                                            <div class="skills-to-learn" style="margin-top: 15px;">
                                                <strong style="color: #334155; font-size: 0.9rem;">Recommended Skills to Learn:</strong>
                                                <div class="skill-tags" style="margin-top: 8px;">
                                                    <?php 
                                                    $skills_list = is_array($role['skills_to_learn']) ? $role['skills_to_learn'] : explode(',', $role['skills_to_learn']);
                                                    foreach ($skills_list as $skill): ?>
                                                        <span class="skill-badge" style="background-color: #e2e8f0; color: #334155; border: 1px solid #cbd5e1;"><?php echo htmlspecialchars(trim($skill)); ?></span>
                                                    <?php endforeach; ?>
                                                </div>
                                            </div>
                                        </div>
                                    <?php endforeach; ?>
                                <?php else: ?>
                                    <p style="color: #ef4444;">Error: AI did not return role arrays properly.</p>
                                <?php endif; ?>

                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>

        </div>
    </div>

    <script src="../assets/js/navbar.js"></script>
</body>
</html>