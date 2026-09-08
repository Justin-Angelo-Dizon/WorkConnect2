<?php
session_start();

// Connect to your database
require_once '../includes/db_connect.php';

// SECURITY CHECK (Using 'or' instead of symbols)
if (!isset($_SESSION['jobseeker_id']) or$_SESSION['role'] !== 'jobseeker') {
    header("Location: jobseeker_login.php");
    exit();
}

$user_id =$_SESSION['jobseeker_id'];

// 1. CHECK IF THE PROFILE IS SET UP AND HAS ENOUGH INFO
$stmt =$conn->prepare("SELECT education, skills, certifications FROM jobseeker_profiles WHERE user_id = ?");
$stmt->bind_param("i", $user_id);$stmt->execute();
$result =$stmt->get_result();

$profile_is_setup = false;
$insufficient_info = false; 
$user_edu = "";
$user_skills = "";
$user_certs = "";

if ($result->num_rows > 0) {
    $profile =$result->fetch_assoc();
    $edu_text = trim($profile['education']);
    $skills_text = trim($profile['skills']);
    $user_certs = trim($profile['certifications'] ?? ''); 
    
    // Verify that the required fields actually have text in them
    if (!empty($edu_text) && !empty($skills_text)) {
        if (strlen($edu_text) < 2 or strlen($skills_text) < 2) {$insufficient_info = true;
        } else {
            $profile_is_setup = true;
            $user_edu =$edu_text;
            $user_skills =$skills_text;
        }
    }
}
$stmt->close();

// --- FETCH LOCAL INDUSTRIES FROM ACTIVE JOB POSTINGS ---
$ind_query =$conn->query("SELECT DISTINCT category FROM jobs WHERE status = 'active' AND is_archived = 0 AND category IS NOT NULL AND category != ''");
$local_industries = [];
if ($ind_query) {
    while ($row =$ind_query->fetch_assoc()) {
        $local_industries[] =$row['category'];
    }
}
// Create a string of industries for the AI prompt
$industry_list_string = empty($local_industries) ? "Manufacturing, Logistics, IT/BPO" : implode(", ", $local_industries);

// 2. THE GEMINI API INTEGRATION
function getAICareerTrajectory($skills, $edu,$certs, $industry_list_string) {$apiKey = GEMINI_API_KEY;

    if (empty($apiKey)) {$GLOBALS['career_compass_debug'] = 'GEMINI_API_KEY is missing from your .env file.';
        return false;
    }

    $model = 'gemini-2.5-flash';$url = "https://generativelanguage.googleapis.com/v1beta/models/{$model}:generateContent?key=" . $apiKey;

    $prompt = "You are an expert career counselor specializing in the local job market of Valenzuela City, Philippines. 
               Based on this Education: '$edu', Skills: '$skills', and Certifications/Licenses: '$certs', provide a 5-year career progression path. 
               CRITICAL: The progression MUST flow from Junior Level (Year 1) -> Mid-Level (Year 3) -> Senior Level (Year 5).
               
               Respond ONLY with a valid JSON array of EXACTLY 3 objects. 
               Object 1 must represent 'Year 1 (Junior Level)'.
               Object 2 must represent 'Year 3 (Mid-Level)'.
               Object 3 must represent 'Year 5 (Senior Level)'.
               
               Each object MUST have a 'year' key (e.g., 'Year 1 (Junior)'), a 'suggested_industry' key (you MUST pick the closest match from this list: $industry_list_string, or output 'Other'), and a 'roles' key.
               The 'roles' key MUST be an array containing EXACTLY 3 different job role options appropriate for that specific level.
               Each job role object MUST have these exact keys: 'title', 'focus', and 'skills_to_learn' (which must be an array of string tags). Do not include markdown formatting.";

    $payload = [
        "contents" => [
            ["parts" => [["text" => $prompt]]]
        ],
        "generationConfig" => [
            "response_mime_type" => "application/json"
        ]
    ];

    $max_attempts = 2;
    $response = false;
    $curl_error = '';$http_code = 0;

    for ($attempt = 1; $attempt <= $max_attempts; $attempt++) {
        $ch = curl_init($url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($payload));
        curl_setopt($ch, CURLOPT_HTTPHEADER, [
            'Content-Type: application/json'
        ]);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
        curl_setopt($ch, CURLOPT_TIMEOUT, 30);

        $response = curl_exec($ch);
        $curl_error = curl_error($ch);
        $http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($response !== false &&$http_code === 429 && $attempt <$max_attempts) {
            usleep(800000); 
            continue;
        }
        break;
    }

    if ($response === false) {
        $GLOBALS['career_compass_debug'] = 'cURL error: ' .$curl_error;
        return false;
    }

    if ($http_code !== 200) {$GLOBALS['career_compass_debug'] = "Gemini API returned HTTP {$http_code}. See PHP error log for the full response.";
        return false;
    }

    $decoded_response = json_decode($response, true);
    $model_text =$decoded_response['candidates'][0]['content']['parts'][0]['text'] ?? null;

    if (!is_string($model_text)) {$GLOBALS['career_compass_debug'] = 'Gemini response did not contain the expected text field.';
        return false;
    }

    $model_text = trim($model_text);
    if (strpos($model_text, '```json') === 0) {
        $model_text = substr($model_text, 7);
        $model_text = substr($model_text, 0, -3);
        $model_text = trim($model_text);
    }

    $trajectory = json_decode($model_text, true);

    if (json_last_error() !== JSON_ERROR_NONE or !is_array($trajectory)) {
        $GLOBALS['career_compass_debug'] = 'Could not parse the JSON career trajectory returned by the model.';
        return false;
    }

    return $trajectory;
}

// 3. GENERATE TRAJECTORY ONLY IF PROFILE EXISTS AND IS SUFFICIENT
$trajectory_timeline = [];
$api_failed = false;
$show_industry_warning = false;
$show_industry_success = false;
$ai_suggested_industry = "";

if ($profile_is_setup && !$insufficient_info) {
    $trajectory_timeline = getAICareerTrajectory($user_skills, $user_edu, $user_certs, $industry_list_string);
    if ($trajectory_timeline === false) {
        $api_failed = true;
    } else {
        $ai_suggested_industry = $trajectory_timeline[0]['suggested_industry'] ?? 'Other';
        
        // NEW LOGIC: Trigger either a warning OR a success message based on availability
        if ($ai_suggested_industry === 'Other' or !in_array($ai_suggested_industry, $local_industries)) {
            $show_industry_warning = true;
        } else {
            $show_industry_success = true;
        }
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
        /* Negative Warning Alert */
        .industry-alert { background-color: #fffbeb; color: #b45309; border: 1px solid #fde68a; padding: 15px 20px; border-radius: 8px; margin-bottom: 25px; display: flex; align-items: flex-start; gap: 10px; }
        .industry-alert svg { flex-shrink: 0; width: 24px; height: 24px; }

        /* Positive Success Alert */
        .industry-success { background-color: #f0fdf4; color: #0f766e; border: 1px solid #99f6e4; padding: 15px 20px; border-radius: 8px; margin-bottom: 25px; display: flex; align-items: flex-start; gap: 10px; }
        .industry-success svg { flex-shrink: 0; width: 24px; height: 24px; color: #0d9488; }
        
        /* Horizontal Progression Layout CSS */
        .progression-horizontal {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 25px;
            margin: 40px auto;
            max-width: 1200px;
        }

        .timeline-column {
            background: #f8fafc;
            border: 1px solid #e2e8f0;
            border-radius: 16px;
            padding: 20px;
            position: relative;
        }

        .column-header {
            text-align: center;
            margin-bottom: 25px;
            position: relative;
        }
        
        @media (min-width: 993px) {
            .column-header::before {
                content: '';
                position: absolute;
                top: 50%;
                left: -50%;
                width: 100%;
                height: 4px;
                background: #cbd5e1;
                z-index: 0;
            }
            .timeline-column:first-child .column-header::before {
                display: none;
            }
        }

        .year-badge {
            position: relative;
            z-index: 1;
            background: #0ea5e9;
            color: white;
            padding: 12px 24px;
            border-radius: 30px;
            font-weight: 800;
            font-size: 1.1rem;
            box-shadow: 0 4px 10px rgba(14, 165, 233, 0.3);
            display: inline-block;
        }

        .roles-container {
            display: flex;
            flex-direction: column;
            gap: 20px;
        }

        .role-card {
            background: white;
            border: 1px solid #e2e8f0;
            border-radius: 12px;
            padding: 20px;
            box-shadow: 0 2px 4px rgba(0,0,0,0.02);
            transition: transform 0.2s, box-shadow 0.2s;
            display: flex;
            flex-direction: column;
        }
        
        .role-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 8px 15px rgba(0,0,0,0.08);
            border-color: #bae6fd;
        }

        .role-title { color: #0f172a; margin: 0 0 10px 0; font-size: 1.2rem; font-weight: 700; line-height: 1.3;}
        .role-focus { color: #475569; font-size: 0.95rem; margin-bottom: 15px; line-height: 1.5; flex-grow: 1; }
        
        .skills-title { font-size: 0.85rem; font-weight: 700; color: #334155; margin-bottom: 10px; text-transform: uppercase; letter-spacing: 0.5px; }
        .skill-tags { display: flex; flex-wrap: wrap; gap: 6px; margin-bottom: 20px; }
        .skill-badge { background: #f8fafc; color: #0ea5e9; padding: 5px 10px; border-radius: 20px; font-size: 0.8rem; font-weight: 600; border: 1px solid #bae6fd; }
        
        .btn-view-job { display: inline-flex; justify-content: center; align-items: center; gap: 8px; background: #0ea5e9; color: white; padding: 12px; border-radius: 8px; text-decoration: none; font-size: 0.9rem; font-weight: bold; transition: background 0.2s; margin-top: auto; }
        .btn-view-job:hover { background: #0284c7; }
        
        @media (max-width: 992px) {
            .progression-horizontal { grid-template-columns: 1fr; }
        }
    </style>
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
                <p>Your connected 5-year trajectory options based on your skills, education, and certifications.</p>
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
                        <p class="dev-diagnostics" style="margin-top:10px; font-size:0.9rem; color:#dc2626;">
                            <strong>Dev diagnostics:</strong> <?php echo htmlspecialchars($GLOBALS['career_compass_debug']); ?>
                        </p>
                    <?php endif; ?>
                </div>

            <?php else: ?>
                
                <!-- NEGATIVE ALERT: NO JOBS FOUND -->
                <?php if ($show_industry_warning): ?>
                    <div class="industry-alert">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                            <path d="m21.73 18-8-14a2 2 0 0 0-3.48 0l-8 14A2 2 0 0 0 4 21h16a2 2 0 0 0 1.73-3Z"/><path d="M12 9v4"/><path d="M12 17h.01"/>
                        </svg>
                        <div>
                            <strong style="display:block; margin-bottom: 5px;">No Local Vacancies Found</strong>
                            Currently, no industry like this in Valenzuela exists on our platform. The AI suggested <strong><?php echo htmlspecialchars($ai_suggested_industry); ?></strong>, but there are no active job posts for this sector right now.
                        </div>
                    </div>
                <?php endif; ?>

                <!-- POSITIVE ALERT: JOBS FOUND (Based on User Request) -->
                <?php if ($show_industry_success): ?>
                    <div class="industry-success">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                            <path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"></path><polyline points="22 4 12 14.01 9 11.01"></polyline>
                        </svg>
                        <div>
                            <strong style="display:block; margin-bottom: 5px;">Active Local Vacancies Found!</strong>
                            This career path industry (<strong><?php echo htmlspecialchars($ai_suggested_industry); ?></strong>) is available in Valenzuela City based on active job postings.
                        </div>
                    </div>
                <?php endif; ?>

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

                <!-- HORIZONTAL COLUMN LAYOUT -->
                <div class="progression-horizontal">
                    <?php foreach ($trajectory_timeline as $phase): ?>
                        <div class="timeline-column">
                            
                            <!-- Year Badge at the Top -->
                            <div class="column-header">
                                <div class="year-badge"><?php echo htmlspecialchars($phase['year']); ?></div>
                            </div>
                            
                            <!-- 3 Roles Stacking Vertically in the Bottom -->
                            <div class="roles-container">
                                <?php if (isset($phase['roles']) && is_array($phase['roles'])): ?>
                                    <?php foreach ($phase['roles'] as $role): ?>
                                        <div class="role-card">
                                            <h3 class="role-title"><?php echo htmlspecialchars($role['title']); ?></h3>
                                            <p class="role-focus"><?php echo htmlspecialchars($role['focus']); ?></p>
                                            
                                            <div class="skills-title">Target Skills:</div>
                                            <div class="skill-tags">
                                                <?php 
                                                $skills_list = is_array($role['skills_to_learn']) ? $role['skills_to_learn'] : explode(',', $role['skills_to_learn']);
                                                foreach ($skills_list as $skill): ?>
                                                    <span class="skill-badge"><?php echo htmlspecialchars(trim($skill)); ?></span>
                                                <?php endforeach; ?>
                                            </div>

                                            <a href="job_catalog.php?search=<?php echo urlencode($role['title']); ?>&category=<?php echo urlencode($ai_suggested_industry); ?>" class="btn-view-job">
                                                <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
                                                    <circle cx="11" cy="11" r="8"/>
                                                    <path d="m21 21-4.3-4.3"/>
                                                </svg>
                                                Search Roles
                                            </a>
                                        </div>
                                    <?php endforeach; ?>
                                <?php else: ?>
                                    <p style="color: #dc2626;">Error: AI response format was invalid for this level.</p>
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