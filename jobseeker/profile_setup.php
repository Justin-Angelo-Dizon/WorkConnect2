<?php
session_start();

require_once '../includes/db_connect.php';

if (!isset($_SESSION['jobseeker_id']) || $_SESSION['role'] !== 'jobseeker') {
    header("Location: jobseeker_login.php");
    exit();
}

$user_id = $_SESSION['jobseeker_id'];
$success_message = "";
$error_message = "";
$debug_info = "";

if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_FILES['resume'])) {
    $upload_max = ini_get('upload_max_filesize');
    $post_max = ini_get('post_max_size');
    $debug_info = "upload_max_filesize: $upload_max | post_max_size: $post_max";
}

$stmt = $conn->prepare("SELECT * FROM jobseeker_profiles WHERE user_id = ?");
$stmt->bind_param("i", $user_id);
$stmt->execute();
$result = $stmt->get_result();
$profile = $result->fetch_assoc();
$stmt->close();

if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $phone = trim($_POST['phone']); 
    $edu = trim($_POST['education']);
    $exp = trim($_POST['experience']);
    $skl = trim($_POST['skills']);
    $certifications = trim($_POST['certifications']); 
    $industry = trim($_POST['preferred_industry']);
    
    $cv_path = $profile['cv_path'] ?? null; 
    $profile_pic_path = $profile['profile_picture'] ?? null;

    // --- NEW: HANDLE RESUME REMOVAL ---
    if (isset($_POST['remove_resume_flag']) && $_POST['remove_resume_flag'] === '1') {
        // Delete the physical file from the server to save space
        if (!empty($cv_path) && file_exists($cv_path)) {
            unlink($cv_path); 
        }
        $cv_path = null; // Clear it from the database
    }

    if (isset($_FILES['profile_picture']) && $_FILES['profile_picture']['error'] === UPLOAD_ERR_OK) {
        $pic_upload_dir = '../uploads/profile_pictures/';
        if (!file_exists($pic_upload_dir)) {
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

    if (isset($_FILES['resume']) && $_FILES['resume']['error'] !== UPLOAD_ERR_NO_FILE) {

        if ($_FILES['resume']['error'] !== UPLOAD_ERR_OK) {
            switch ($_FILES['resume']['error']) {
                case UPLOAD_ERR_INI_SIZE:
                case UPLOAD_ERR_FORM_SIZE:
                    $error_message .= "Your resume file is too large for the server's upload limit. Please upload a smaller file. ";
                    break;
                case UPLOAD_ERR_PARTIAL:
                    $error_message .= "The resume upload was interrupted. Please try again. ";
                    break;
                case UPLOAD_ERR_NO_TMP_DIR:
                case UPLOAD_ERR_CANT_WRITE:
                    error_log('profile_setup: resume upload failed, PHP error code ' . $_FILES['resume']['error'] . ' (server tmp/upload dir issue).');
                    $error_message .= "The server could not process the resume upload right now. Please try again shortly. ";
                    break;
                default:
                    error_log('profile_setup: resume upload failed, PHP error code ' . $_FILES['resume']['error']);
                    $error_message .= "Failed to upload the resume. ";
            }
        } else {
            $upload_dir = '../uploads/resumes/';
            if (!file_exists($upload_dir)) {
                mkdir($upload_dir, 0777, true);
            }

            if (!is_writable($upload_dir)) {
                error_log("profile_setup: resume upload directory is not writable: {$upload_dir}");
                $error_message .= "The server's resume upload folder is not writable. Please contact support. ";
            } else {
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
                        error_log("profile_setup: move_uploaded_file() failed for {$file_tmp} -> {$destination}");
                        $error_message .= "Failed to save the uploaded resume. ";
                    }
                } else {
                    $error_message .= "Invalid resume format. Please upload PDF, DOC, or DOCX. ";
                }
            }
        }
    }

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
        .btn-choose-file { cursor: pointer; display: inline-flex; align-items: center; justify-content: center; }
        .remove-resume-btn { background: none; border: none; color: #ef4444; font-size: 0.85rem; font-weight: bold; cursor: pointer; padding: 5px 10px; border-radius: 4px; transition: background 0.2s; }
        .remove-resume-btn:hover { background: #fee2e2; }
        .no-resume-text { color: #64748b; font-size: 0.9rem; font-style: italic; margin-top: 15px; }
    </style>
</head>
<body class="jobseeker-body-bg">

    <?php include 'jobseeker_navbar.php'; ?>

    <div class="dashboard-wrapper">
        <div class="profile-container">
            
            <div class="profile-header-row">
                <div>
                    <h2>Build Your Digital Resume</h2>
                    <p>Make a strong impression on employers and ensure accurate job matches through your Career Compass.</p>
                </div>
                <div>
                    <a href="career_compass.php" class="btn-secondary">
                        <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="9"/><polygon points="14.5 9.5 12.8 12.8 9.5 14.5 11.2 11.2 14.5 9.5"/></svg>
                        View Career Compass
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
                
                <!-- Hidden input to tell PHP if we need to delete the resume -->
                <input type="hidden" name="remove_resume_flag" id="remove_resume_flag" value="0">

                <div class="avatar-wrapper">
                    <?php 
                        $default_avatar = "https://ui-avatars.com/api/?name=" . urlencode($_SESSION['jobseeker_name'] ?? 'User') . "&background=random";
                        $display_pic = !empty($profile['profile_picture']) ? htmlspecialchars($profile['profile_picture']) : $default_avatar;
                    ?>
                    <img src="<?php echo $display_pic; ?>" alt="Profile Picture" class="avatar-preview" id="avatarPreview">
                    <label for="profile_picture" class="btn-upload-avatar">
                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M23 19a2 2 0 0 1-2 2H3a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h4l2-3h6l2 3h4a2 2 0 0 1 2 2z"/><circle cx="12" cy="13" r="4"/></svg>
                        Choose Profile Photo
                    </label>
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
                    <select name="preferred_industry" class="form-control" required>
                        <option value="">Select your primary industry...</option>
                        <!-- UPDATED TO MATCH EXACTLY WITH EMPLOYER CATEGORIES -->
                        <option value="Manufacturing" <?= (isset($profile['preferred_industry']) && $profile['preferred_industry'] == 'Manufacturing') ? 'selected' : '' ?>>Manufacturing (Plastics & Metals)</option>
                        <option value="Food Processing" <?= (isset($profile['preferred_industry']) && $profile['preferred_industry'] == 'Food Processing') ? 'selected' : '' ?>>Food Processing</option>
                        <option value="Logistics" <?= (isset($profile['preferred_industry']) && $profile['preferred_industry'] == 'Logistics') ? 'selected' : '' ?>>Logistics & Warehousing</option>
                        <option value="IT/BPO" <?= (isset($profile['preferred_industry']) && $profile['preferred_industry'] == 'IT/BPO') ? 'selected' : '' ?>>IT/BPO</option>
                        <option value="Retail" <?= (isset($profile['preferred_industry']) && $profile['preferred_industry'] == 'Retail') ? 'selected' : '' ?>>Retail</option>
                        <option value="Healthcare" <?= (isset($profile['preferred_industry']) && $profile['preferred_industry'] == 'Healthcare') ? 'selected' : '' ?>>Healthcare</option>
                        <option value="Construction & Engineering" <?= (isset($profile['preferred_industry']) && $profile['preferred_industry'] == 'Construction & Engineering') ? 'selected' : '' ?>>Construction & Engineering</option>
                        <option value="Education" <?= (isset($profile['preferred_industry']) && $profile['preferred_industry'] == 'Education') ? 'selected' : '' ?>>Education</option>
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
                    <span class="icon file-upload-icon"><svg viewBox="0 0 24 24"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="17 8 12 3 7 8"/><line x1="12" y1="3" x2="12" y2="15"/></svg></span>
                    <div class="file-upload-title">Upload your Resume</div>
                    <div class="file-upload-hint">PDF, DOC, or DOCX</div>
                    
                    <label for="resume" class="btn-choose-file">
                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="17 8 12 3 7 8"/><line x1="12" y1="3" x2="12" y2="15"/></svg>
                        <span id="resume-filename">Choose File</span>
                    </label>
                    
                    <input type="file" id="resume" name="resume" accept=".pdf,.doc,.docx" style="display: none;" onchange="handleNewUpload(this)">
                    
                    <!-- NEW: Resume Display & Removal System -->
                    <?php if (!empty($profile['cv_path'])): ?>
                        <div id="current-file-box" class="current-file-link" style="margin-top: 15px; display: flex; align-items: center; justify-content: center; gap: 15px;">
                            <div>
                                <strong>Current File:</strong> 
                                <a href="<?php echo htmlspecialchars($profile['cv_path']); ?>" target="_blank" style="margin-left: 5px;">
                                    <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>
                                    View Resume
                                </a>
                            </div>
                            <button type="button" class="remove-resume-btn" onclick="removeResume()">✕ Remove</button>
                        </div>
                    <?php endif; ?>
                    
                    <!-- This will show if the user has no resume OR if they click "Remove" -->
                    <div id="no-resume-text" class="no-resume-text" style="display: <?php echo empty($profile['cv_path']) ? 'block' : 'none'; ?>">
                        No resume attached.
                    </div>

                </div>

                <button type="submit" class="btn-jobseeker" style="margin-top: 20px;">Save & Update Profile</button>
            </form>
        </div>
    </div>

    <script>
        // --- NEW: Handle removing the resume ---
        function removeResume() {
            // Hide the current file link and remove button
            var fileBox = document.getElementById('current-file-box');
            if(fileBox) fileBox.style.display = 'none';
            
            // Show the "No resume attached" text
            document.getElementById('no-resume-text').style.display = 'block';
            
            // Set the hidden flag so PHP knows to delete it from the DB
            document.getElementById('remove_resume_flag').value = '1';
            
            // Also clear the file input just in case they selected a file then decided to remove
            document.getElementById('resume').value = "";
            document.getElementById('resume-filename').textContent = "Choose File";
        }

        // --- NEW: Handle when they select a new file ---
        function handleNewUpload(input) {
            // Update the filename text
            document.getElementById('resume-filename').textContent = input.files[0] ? input.files[0].name : 'Choose File';
            
            // If they upload a new file, they aren't "removing" their resume anymore, they are replacing it
            if(input.files[0]) {
                document.getElementById('remove_resume_flag').value = '0';
                
                // Hide the "No resume attached" text
                document.getElementById('no-resume-text').style.display = 'none';
                
                // Hide the old file link because it's being replaced
                var fileBox = document.getElementById('current-file-box');
                if(fileBox) fileBox.style.display = 'none';
            }
        }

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

        window.tagRemovers = {};

        function setupTagInput(inputId, containerId, hiddenId, suggestionsId, dictionary) {
            const inputField = document.getElementById(inputId);
            const container = document.getElementById(containerId);
            const hiddenInput = document.getElementById(hiddenId);
            const suggestionsBox = document.getElementById(suggestionsId);
            
            let tags = hiddenInput.value.split(',').map(tag => tag.trim()).filter(tag => tag !== "");
            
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
                hiddenInput.value = tags.join(', ');
            }

            function addTag(tagText) {
                tagText = tagText.trim();
                if (tagText.length > 0 && !tags.includes(tagText)) {
                    tags.push(tagText);
                    renderTags();
                }
                inputField.value = '';
                suggestionsBox.style.display = 'none';
            }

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

            inputField.addEventListener('keydown', function(e) {
                if (e.key === 'Enter' || e.key === ',') {
                    e.preventDefault(); 
                    addTag(this.value);
                }
            });

            document.addEventListener('click', function(e) {
                if (e.target !== inputField) {
                    suggestionsBox.style.display = 'none';
                }
            });

            renderTags();
        }

        setupTagInput('skills-input', 'skills-container', 'skills-hidden', 'skills-suggestions', skillDictionary);
        setupTagInput('certs-input', 'certs-container', 'certs-hidden', 'certs-suggestions', certDictionary);
    </script>
    <script src="../assets/js/jobseeker_sidebar.js"></script>
</body>
</html>