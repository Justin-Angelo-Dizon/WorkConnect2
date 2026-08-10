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
$success_message = "";
$error_message = "";

// 1. FETCH EXISTING DATA: Pre-fill the form if the user already has a profile
$stmt = $conn->prepare("SELECT * FROM jobseeker_profiles WHERE user_id = ?");
$stmt->bind_param("i", $user_id);
$stmt->execute();
$result = $stmt->get_result();
$profile = $result->fetch_assoc();
$stmt->close();

// 2. HANDLE FORM SUBMISSION: Save or Update the data
if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $phone = trim($_POST['phone']); 
    $edu = trim($_POST['education']);
    $exp = trim($_POST['experience']);
    $skl = trim($_POST['skills']);
    $certifications = trim($_POST['certifications']); 
    $industry = trim($_POST['preferred_industry']);
    
    // Default to existing paths so we don't accidentally overwrite them
    $cv_path = $profile['cv_path'] ?? null; 
    $profile_pic_path = $profile['profile_picture'] ?? null;

    // --- HANDLE PROFILE PICTURE UPLOAD LOGIC ---
    if (isset($_FILES['profile_picture']) && $_FILES['profile_picture']['error'] === UPLOAD_ERR_OK) {
        $pic_upload_dir = '../uploads/profile_pictures/';
        if (!is_dir($pic_upload_dir)) {
            mkdir($pic_upload_dir, 0777, true);
        }

        $pic_name = $_FILES['profile_picture']['name'];
        $pic_tmp = $_FILES['profile_picture']['tmp_name'];
        $pic_ext = strtolower(pathinfo($pic_name, PATHINFO_EXTENSION));
        $allowed_pic_ext = ['jpg', 'jpeg', 'png', 'gif'];

        if (in_array($pic_ext, $allowed_pic_ext)) {
            $new_pic_name = 'avatar_user_' . $user_id . '_' . time() . '.' . $pic_ext;
            $pic_destination = $pic_upload_dir . $new_pic_name;
            
            if (move_uploaded_file($pic_tmp, $pic_destination)) {
                $profile_pic_path = $pic_destination;
            } else {
                $error_message .= "Failed to save the profile picture. ";
            }
        } else {
            $error_message .= "Invalid image format. Please use JPG, PNG, or GIF. ";
        }
    }

    // --- HANDLE RESUME UPLOAD LOGIC ---
    if (isset($_FILES['resume']) && $_FILES['resume']['error'] === UPLOAD_ERR_OK) {
        $upload_dir = '../uploads/resumes/';
        if (!is_dir($upload_dir)) {
            mkdir($upload_dir, 0777, true);
        }

        $file_name = $_FILES['resume']['name'];
        $file_tmp = $_FILES['resume']['tmp_name'];
        $file_ext = strtolower(pathinfo($file_name, PATHINFO_EXTENSION));
        $allowed_ext = ['pdf', 'doc', 'docx'];
        
        if (in_array($file_ext, $allowed_ext)) {
            $new_file_name = 'resume_user_' . $user_id . '_' . time() . '.' . $file_ext;
            $destination = $upload_dir . $new_file_name;
            
            if (move_uploaded_file($file_tmp, $destination)) {
                $cv_path = $destination; 
            } else {
                $error_message .= "Failed to save the uploaded resume. ";
            }
        } else {
            $error_message .= "Invalid resume format. Please upload PDF, DOC, or DOCX. ";
        }
    }

    // Only proceed to save to DB if there wasn't a file upload error
    if (empty($error_message)) {
        $check_stmt = $conn->prepare("SELECT user_id FROM jobseeker_profiles WHERE user_id = ?");
        $check_stmt->bind_param("i", $user_id);
        $check_stmt->execute();
        $profile_exists = $check_stmt->get_result()->num_rows > 0;
        $check_stmt->close();

        if ($profile_exists) {
            $sql = "UPDATE jobseeker_profiles SET phone = ?, education = ?, experience = ?, skills = ?, certifications = ?, preferred_industry = ?, cv_path = ?, profile_picture = ? WHERE user_id = ?";
            $save_stmt = $conn->prepare($sql);
            $save_stmt->bind_param("ssssssssi", $phone, $edu, $exp, $skl, $certifications, $industry, $cv_path, $profile_pic_path, $user_id);
        } else {
            $sql = "INSERT INTO jobseeker_profiles (user_id, phone, education, experience, skills, certifications, preferred_industry, cv_path, profile_picture) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)";
            $save_stmt = $conn->prepare($sql);
            $save_stmt->bind_param("issssssss", $user_id, $phone, $edu, $exp, $skl, $certifications, $industry, $cv_path, $profile_pic_path);
        }
        
        if ($save_stmt->execute()) {
            $success_message = "Profile successfully updated! Your Career Compass will now use these details.";
            $profile = [
                'phone' => $phone, 
                'education' => $edu, 
                'experience' => $exp, 
                'skills' => $skl,
                'certifications' => $certifications, 
                'preferred_industry' => $industry, 
                'cv_path' => $cv_path,
                'profile_picture' => $profile_pic_path
            ];
        } else {
            $error_message = "Error saving profile to the database. Please try again.";
        }
        $save_stmt->close();
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Profile Setup - WorkConnect</title>
    <link rel="stylesheet" href="../assets/css/jobseeker_style.css">
    <style>
        .help-text { font-size: 0.85rem; color: #64748b; margin-top: -5px; margin-bottom: 10px; display: block; }

        /* TAG INPUT STYLES */
        .tag-input-wrapper {
            border: 1px solid #cbd5e1;
            border-radius: 6px;
            padding: 8px;
            background-color: #f8fafc;
            position: relative;
            display: flex;
            flex-wrap: wrap;
            gap: 8px;
            align-items: center;
        }

        .tag-box {
            background-color: var(--jobseeker-primary, #008080);
            color: white;
            padding: 5px 12px;
            border-radius: 20px;
            font-size: 0.85rem;
            font-weight: bold;
            display: flex;
            align-items: center;
            gap: 8px;
            animation: fadeIn 0.2s ease-in-out;
        }

        .tag-box .remove-tag {
            cursor: pointer;
            font-weight: bold;
            color: #cbd5e1;
            transition: color 0.2s;
        }

        .tag-box .remove-tag:hover {
            color: #f87171;
        }

        .tag-input-field {
            border: none;
            background: transparent;
            outline: none;
            flex-grow: 1;
            min-width: 150px;
            font-size: 1rem;
            padding: 5px;
        }

        /* SUGGESTIONS DROPDOWN */
        .suggestions-list {
            position: absolute;
            top: 100%;
            left: 0;
            right: 0;
            background: white;
            border: 1px solid #cbd5e1;
            border-radius: 6px;
            box-shadow: 0 4px 6px rgba(0,0,0,0.1);
            max-height: 200px;
            overflow-y: auto;
            z-index: 1000;
            display: none;
        }

        .suggestion-item {
            padding: 10px 15px;
            cursor: pointer;
            font-size: 0.9rem;
            border-bottom: 1px solid #f1f5f9;
        }

        .suggestion-item:hover {
            background-color: #f1f5f9;
            color: var(--jobseeker-primary, #008080);
            font-weight: bold;
        }

        @keyframes fadeIn {
            from { opacity: 0; transform: scale(0.9); }
            to { opacity: 1; transform: scale(1); }
        }
    </style>
</head>
<body>

    <?php include 'jobseeker_navbar.php'; ?>

    <div class="dashboard-wrapper">
        <div class="profile-container">
            
            <div class="dashboard-header" style="display: flex; justify-content: space-between; align-items: flex-start; flex-wrap: wrap; gap: 15px; margin-bottom: 25px; border-bottom: 1px solid #e2e8f0; padding-bottom: 15px;">
                <div style="flex: 1;">
                    <h2 style="margin: 0 0 8px 0; color: #1e293b;">Build Your Digital Resume</h2>
                    <p style="margin: 0; color: #64748b; font-size: 0.95rem;">Make a strong impression on employers and ensure accurate job matches through your Career Compass.</p>
                </div>
                <div>
                    <a href="career_compass.php" style="background-color: transparent; color: #008080; border: 2px solid #008080; text-decoration: none; padding: 8px 16px; border-radius: 6px; display: inline-block; font-weight: bold; transition: all 0.2s ease;">
                        🧭 View Career Compass
                    </a>
                </div>
            </div>

            <?php if (!empty($success_message)): ?>
                <div class="alert alert-success"><?php echo $success_message; ?></div>
            <?php endif; ?>
            
            <?php if (!empty($error_message)): ?>
                <div class="alert alert-error"><?php echo $error_message; ?></div>
            <?php endif; ?>

            <form action="profile_setup.php" method="POST" enctype="multipart/form-data">
                
                <div class="avatar-wrapper">
                    <?php 
                        $default_avatar = "https://ui-avatars.com/api/?name=" . urlencode($_SESSION['jobseeker_name'] ?? 'User') . "&background=random";
                        $display_pic = !empty($profile['profile_picture']) ? htmlspecialchars($profile['profile_picture']) : $default_avatar;
                    ?>
                    <img src="<?php echo $display_pic; ?>" alt="Profile Picture" class="avatar-preview" id="avatarPreview">
                    <label for="profile_picture" class="btn-upload-avatar">Choose Profile Photo</label>
                    <input type="file" name="profile_picture" id="profile_picture" accept="image/jpeg, image/png, image/gif" style="display: none;" onchange="previewImage(event)">
                </div>

                <h3 class="section-title">Contact Information</h3>
                <div class="form-group">
                    <label>Phone Number</label>
                    <input type="tel" name="phone" class="form-control" 
                           value="<?php echo htmlspecialchars($profile['phone'] ?? ''); ?>" 
                           placeholder="e.g. 09123456789" required>
                </div>

                <h3 class="section-title">Job Preferences</h3>
                <div class="form-group">
                    <label>Preferred Industry *</label>
                    <span class="help-text">We will send you an email alert when employers post jobs in this industry.</span>
                    <select name="preferred_industry" class="form-control" style="padding: 10px; border: 1px solid #cbd5e1; border-radius: 6px; width: 100%;" required>
                        <option value="">Select your primary industry...</option>
                        <option value="IT & Software" <?= (isset($profile['preferred_industry']) && $profile['preferred_industry'] == 'IT & Software') ? 'selected' : '' ?>>IT & Software</option>
                        <option value="Healthcare" <?= (isset($profile['preferred_industry']) && $profile['preferred_industry'] == 'Healthcare') ? 'selected' : '' ?>>Healthcare</option>
                        <option value="Construction & Engineering" <?= (isset($profile['preferred_industry']) && $profile['preferred_industry'] == 'Construction & Engineering') ? 'selected' : '' ?>>Construction & Engineering</option>
                        <option value="Education" <?= (isset($profile['preferred_industry']) && $profile['preferred_industry'] == 'Education') ? 'selected' : '' ?>>Education</option>
                        <option value="Retail & Sales" <?= (isset($profile['preferred_industry']) && $profile['preferred_industry'] == 'Retail & Sales') ? 'selected' : '' ?>>Retail & Sales</option>
                        <option value="Manufacturing" <?= (isset($profile['preferred_industry']) && $profile['preferred_industry'] == 'Manufacturing') ? 'selected' : '' ?>>Manufacturing</option>
                        <option value="Other" <?= (isset($profile['preferred_industry']) && $profile['preferred_industry'] == 'Other') ? 'selected' : '' ?>>Other</option>
                    </select>
                </div>

                <h3 class="section-title">Education</h3>
                <div class="form-group">
                    <label>Highest Attainment</label>
                    <input type="text" name="education" class="form-control" 
                           value="<?php echo htmlspecialchars($profile['education'] ?? ''); ?>" 
                           placeholder="e.g. BS Information Technology" required>
                </div>

                <h3 class="section-title">Skills & Credentials</h3>
                
                <div class="form-group">
                    <label>Technical Skills *</label>
                    <div class="tag-input-wrapper" id="skills-wrapper">
                        <div id="skills-container" style="display: contents;"></div>
                        <input type="text" id="skills-input" class="tag-input-field" placeholder="Type a skill and press Enter...">
                        <div id="skills-suggestions" class="suggestions-list"></div>
                    </div>
                    <input type="hidden" name="skills" id="skills-hidden" value="<?php echo htmlspecialchars($profile['skills'] ?? ''); ?>" required>
                </div>

                <div class="form-group">
                    <label>Certifications / Licenses (Optional)</label>
                    <span class="help-text">List any NCII, professional licenses, or online certificates you hold.</span>
                    <div class="tag-input-wrapper" id="certs-wrapper">
                        <div id="certs-container" style="display: contents;"></div>
                        <input type="text" id="certs-input" class="tag-input-field" placeholder="Type a certification and press Enter...">
                        <div id="certs-suggestions" class="suggestions-list"></div>
                    </div>
                    <input type="hidden" name="certifications" id="certs-hidden" value="<?php echo htmlspecialchars($profile['certifications'] ?? ''); ?>">
                </div>

                <h3 class="section-title">Experience</h3>
                <div class="form-group">
                    <label>Summary of Experience</label>
                    <textarea name="experience" class="form-control" 
                              placeholder="Describe your previous work, capstone projects, or internships..."><?php echo htmlspecialchars($profile['experience'] ?? ''); ?></textarea>
                </div>

                <h3 class="section-title">Resume / CV Document</h3>
                <div class="form-group file-upload-box">
                    <label>Upload your Resume (PDF, DOC, or DOCX)</label>
                    <input type="file" name="resume" class="form-control-file" accept=".pdf,.doc,.docx">
                    
                    <?php if (!empty($profile['cv_path'])): ?>
                        <div class="current-file-link">
                            <strong>Current File:</strong> <a href="<?php echo htmlspecialchars($profile['cv_path']); ?>" target="_blank">View Uploaded Resume</a>
                        </div>
                    <?php endif; ?>
                </div>

                <button type="submit" class="btn-jobseeker">Save & Update Profile</button>
            </form>
        </div>
    </div>

    <script>
        // Image Preview
        function previewImage(event) {
            var reader = new FileReader();
            reader.onload = function() {
                var output = document.getElementById('avatarPreview');
                output.src = reader.result;
            };
            if(event.target.files[0]) {
                reader.readAsDataURL(event.target.files[0]);
            }
        }

        // 1. MASSIVE SKILL DICTIONARY
        const skillDictionary = [
            "PHP", "MySQL", "JavaScript", "HTML5", "CSS3", "Laravel", "React.js", "Node.js", 
            "Python", "Java", "C++", "C#", "Git/GitHub", "WordPress", "Bootstrap", "Tailwind CSS",
            "API Integration", "Database Management", "System Administration", "Cybersecurity",
            "Project Management", "Data Analysis", "Microsoft Excel", "Microsoft Office", 
            "Customer Service", "Sales & Marketing", "Social Media Management", "SEO/SEM", 
            "Human Resources (HR)", "Accounting", "Bookkeeping", "Technical Writing",
            "Supply Chain Management", "Inventory Control", "Warehouse Operations", "Logistics Planning",
            "AutoCAD", "Quality Control (QC)", "Quality Assurance (QA)", "Occupational Health & Safety (OSH)",
            "Welding (SMAW/FCAW)", "Machining", "Forklift Operation", "Electrical Troubleshooting",
            "Leadership", "Teamwork", "Problem Solving", "Time Management", "Public Speaking", "Bilingual"
        ];

        // 2. MASSIVE CERTIFICATION DICTIONARY
        const certDictionary = [
            "TESDA NC II Computer Systems Servicing", "TESDA NC II Bookkeeping", 
            "TESDA NC II Shielded Metal Arc Welding (SMAW)", "TESDA NC II Food and Beverage Services",
            "TESDA NC II Bread and Pastry Production", "TESDA NC II Electrical Installation & Maintenance",
            "TESDA NC II Machining", "TESDA NC II Automotive Servicing",
            "Google IT Support Professional Certificate", "Google Data Analytics Professional Certificate",
            "Cisco Certified Network Associate (CCNA)", "CompTIA A+", "CompTIA Security+",
            "AWS Certified Cloud Practitioner", "Microsoft Certified: Azure Fundamentals",
            "Civil Service Eligibility (Professional)", "Civil Service Eligibility (Sub-Professional)",
            "PRC Licensed Nurse (RN)", "PRC Licensed Certified Public Accountant (CPA)", 
            "PRC Licensed Professional Teacher (LPT)", "PRC Licensed Civil Engineer",
            "Lean Six Sigma Yellow Belt", "Lean Six Sigma Green Belt", "Certified ScrumMaster (CSM)"
        ];

        // THE FIX: Create a global object to hold separate delete functions!
        window.tagRemovers = {};

        // 3. TAG ENGINE LOGIC
        function setupTagInput(inputId, containerId, hiddenId, suggestionsId, dictionary) {
            const inputField = document.getElementById(inputId);
            const container = document.getElementById(containerId);
            const hiddenInput = document.getElementById(hiddenId);
            const suggestionsBox = document.getElementById(suggestionsId);
            
            // Load existing tags from DB
            let tags = hiddenInput.value.split(',').map(tag => tag.trim()).filter(tag => tag !== "");
            
            // Register a unique delete function just for this specific input
            window.tagRemovers[inputId] = function(index) {
                tags.splice(index, 1);
                renderTags();
            };

            function renderTags() {
                container.innerHTML = '';
                tags.forEach((tag, index) => {
                    const tagEl = document.createElement('div');
                    tagEl.className = 'tag-box';
                    tagEl.innerHTML = `
                        ${tag} 
                        <span class="remove-tag" onclick="window.tagRemovers['${inputId}'](${index})">✕</span>
                    `;
                    container.appendChild(tagEl);
                });
                hiddenInput.value = tags.join(', '); // Sync hidden field
            }

            function addTag(tagText) {
                tagText = tagText.trim();
                // Prevent empty or exact duplicates
                if (tagText.length > 0 && !tags.includes(tagText)) {
                    tags.push(tagText);
                    renderTags();
                }
                inputField.value = '';
                suggestionsBox.style.display = 'none';
            }

            // Suggestions Dropdown Logic
            inputField.addEventListener('input', function() {
                const val = this.value.toLowerCase();
                suggestionsBox.innerHTML = '';
                
                if (val.length === 0) {
                    suggestionsBox.style.display = 'none';
                    return;
                }

                const matches = dictionary.filter(item => item.toLowerCase().includes(val));
                
                if (matches.length > 0) {
                    suggestionsBox.style.display = 'block';
                    matches.forEach(match => {
                        const div = document.createElement('div');
                        div.className = 'suggestion-item';
                        div.innerHTML = match;
                        div.onclick = function() { addTag(match); };
                        suggestionsBox.appendChild(div);
                    });
                } else {
                    suggestionsBox.style.display = 'none';
                }
            });

            // Prevent form submit on Enter, add tag instead
            inputField.addEventListener('keydown', function(e) {
                if (e.key === 'Enter' || e.key === ',') {
                    e.preventDefault(); 
                    addTag(this.value);
                }
            });

            // Click outside to close suggestions
            document.addEventListener('click', function(e) {
                if (e.target !== inputField) {
                    suggestionsBox.style.display = 'none';
                }
            });

            // Initial render on load
            renderTags();
        }

        // Initialize both Tag Inputs
        setupTagInput('skills-input', 'skills-container', 'skills-hidden', 'skills-suggestions', skillDictionary);
        setupTagInput('certs-input', 'certs-container', 'certs-hidden', 'certs-suggestions', certDictionary);

    </script>
    <script src="../assets/js/navbar.js"></script>
</body>
</html>