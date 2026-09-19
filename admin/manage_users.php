<?php
session_start();
require_once '../includes/db_connect.php';

// SECURITY CHECK
if (!isset($_SESSION['user_id']) or $_SESSION['role'] !== 'admin') {
    header("Location: admin_login.php");
    exit();
}

// HANDLE ACTIONS (BAN, WARN, UNWARN, ADD PARTNER)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    
    // ACTION: ADD PARTNER COMPANY (Guidance Office)
    if ($_POST['action'] === 'add_partner') {
        $company_name = trim($_POST['company_name']);
        $email = trim($_POST['email']);
        $password = $_POST['password'];

        // Check if email exists
        $check = $conn->prepare("SELECT id FROM users WHERE email = ?");
        $check->bind_param("s", $email);
        $check->execute();
        if ($check->get_result()->num_rows > 0) {
            $_SESSION['flash_message'] = "<div class='alert alert-error' style='padding: 15px; background: #fee2e2; color: #991b1b; border-radius: 5px; margin-bottom: 20px;'>That email is already registered in the system.</div>";
        } else {
            $hashed_password = password_hash($password, PASSWORD_DEFAULT);
            $role = 'employer';
            $is_verified = 1; // Auto-verify trusted school partners
            $status = 'active';

            $conn->begin_transaction();
            try {
                $stmt1 = $conn->prepare("INSERT INTO users (email, password, role, is_verified, account_status) VALUES (?, ?, ?, ?, ?)");
                $stmt1->bind_param("sssis", $email, $hashed_password, $role, $is_verified, $status);
                $stmt1->execute();
                $new_user_id = $conn->insert_id;

                // Use placeholder text for mandatory documents since they are a trusted partner
                $exempt_doc = 'Verified_School_Partner';
                $stmt2 = $conn->prepare("INSERT INTO employer_profiles (user_id, company_name, dti_sec_doc, mayors_permit_doc, bir_doc) VALUES (?, ?, ?, ?, ?)");
                $stmt2->bind_param("issss", $new_user_id, $company_name, $exempt_doc, $exempt_doc, $exempt_doc);
                $stmt2->execute();

                $conn->commit();
                $_SESSION['flash_message'] = "<div class='alert alert-success' style='padding: 15px; background: #dcfce7; color: #166534; border-radius: 5px; margin-bottom: 20px;'>Partner Company '{$company_name}' was successfully added and verified!</div>";
            } catch (Exception $e) {
                $conn->rollback();
                $_SESSION['flash_message'] = "<div class='alert alert-error' style='padding: 15px; background: #fee2e2; color: #991b1b; border-radius: 5px; margin-bottom: 20px;'>Database error while adding partner company.</div>";
            }
        }
        $check->close();
    }
    // ACTIONS FOR EXISTING USERS (Warn, Ban, Unwarn)
    elseif (isset($_POST['target_id'])) {
        $target_id = intval($_POST['target_id']);
        
        // Prevent admin from targeting themselves
        if ($target_id !== $_SESSION['user_id']) {
            
            // ACTION: WARN USER (WITH 3-STRIKE RULE)
            if ($_POST['action'] === 'warn_user') {
                $warning_text = trim($_POST['warning_text']);
                
                // Check their current warning count
                $count_stmt = $conn->prepare("SELECT warning_count FROM users WHERE id = ?");
                $count_stmt->bind_param("i", $target_id);
                $count_stmt->execute();
                $count_result = $count_stmt->get_result();
                $user_data = $count_result->fetch_assoc();
                $current_count = $user_data['warning_count'] ?? 0;
                $count_stmt->close();
                
                $new_count = $current_count + 1;
                
                // If they hit 3 warnings, BAN them automatically
                if ($new_count >= 3) {
                    $ban_reason = "Banned automatically after 3 warnings. Final violation: " . $warning_text;
                    $stmt = $conn->prepare("UPDATE users SET account_status = 'banned', warning_message = ?, warning_count = ? WHERE id = ?");
                    $stmt->bind_param("sii", $ban_reason, $new_count, $target_id);
                    if ($stmt->execute()) {
                        $_SESSION['flash_message'] = "<div class='alert alert-error' style='padding: 15px; background: #fee2e2; color: #991b1b; border: 1px solid #f87171; border-radius: 5px; margin-bottom: 20px; font-weight: bold;'>User has reached 3 warnings and has been PERMANENTLY BANNED.</div>";
                    }
                    $stmt->close();
                } else {
                    // Otherwise, just issue the warning
                    $stmt = $conn->prepare("UPDATE users SET account_status = 'warned', warning_message = ?, warning_count = ? WHERE id = ?");
                    $stmt->bind_param("sii", $warning_text, $new_count, $target_id);
                    if ($stmt->execute()) {
                        $_SESSION['flash_message'] = "<div class='alert alert-warning' style='padding: 15px; background: #fef08a; color: #854d0e; border: 1px solid #fde047; border-radius: 5px; margin-bottom: 20px; font-weight: bold;'>User has been issued Warning #{$new_count}.</div>";
                    }
                    $stmt->close();
                }
            }
            
            // ACTION: UNWARN USER (Restore to Active and reset counter)
            elseif ($_POST['action'] === 'unwarn_user') {
                $stmt = $conn->prepare("UPDATE users SET account_status = 'active', warning_message = NULL, warning_count = 0 WHERE id = ?");
                $stmt->bind_param("i", $target_id);
                if ($stmt->execute()) {
                    $_SESSION['flash_message'] = "<div class='alert alert-success' style='padding: 15px; background: #dcfce7; color: #166534; border-radius: 5px; margin-bottom: 20px;'>Warning lifted. The account is now fully active.</div>";
                }
                $stmt->close();
            }

            // ACTION: MANUAL BAN USER
            elseif ($_POST['action'] === 'ban_user') {
                $stmt = $conn->prepare("UPDATE users SET account_status = 'banned' WHERE id = ?");
                $stmt->bind_param("i", $target_id);
                if ($stmt->execute()) {
                    $_SESSION['flash_message'] = "<div class='alert alert-error' style='padding: 15px; background: #fee2e2; color: #991b1b; border-radius: 5px; margin-bottom: 20px;'>User account has been manually banned.</div>";
                }
                $stmt->close();
            }
        }
    }
    
    header("Location: manage_users.php");
    exit();
}

// Fetch flash message
$message = '';
if (isset($_SESSION['flash_message'])) {
    $message = $_SESSION['flash_message'];
    unset($_SESSION['flash_message']);
}

// SEARCH AND FILTER LOGIC
$filter_industry = isset($_GET['industry']) ? $_GET['industry'] : '';
$search_query = isset($_GET['search']) ? trim($_GET['search']) : ''; // NEW: Text search variable

// FETCH ALL USERS (Added warning_count to the SELECT query)
$query = "
    SELECT u.id, u.first_name, u.last_name, u.email, u.role, u.account_status, u.warning_count, u.created_at, 
           ep.company_name,
           jp.preferred_industry AS jobseeker_industry
    FROM users u
    LEFT JOIN employer_profiles ep ON u.id = ep.user_id AND u.role = 'employer'
    LEFT JOIN jobseeker_profiles jp ON u.id = jp.user_id AND u.role = 'jobseeker'
    WHERE u.role != 'admin'
";

// Apply industry filter
if (!empty($filter_industry)) {
    $safe_industry = $conn->real_escape_string($filter_industry);
    $query .= " AND (jp.preferred_industry = '$safe_industry' OR u.id IN (SELECT employer_id FROM jobs WHERE category = '$safe_industry'))";
}

// NEW: Apply text search filter (Satisfies TC_AD_021)
if (!empty($search_query)) {
    $safe_search = $conn->real_escape_string($search_query);
    $query .= " AND (
        u.first_name LIKE '%$safe_search%' OR 
        u.last_name LIKE '%$safe_search%' OR 
        CONCAT(u.first_name, ' ', u.last_name) LIKE '%$safe_search%' OR 
        u.email LIKE '%$safe_search%' OR 
        ep.company_name LIKE '%$safe_search%'
    )";
}

$query .= " ORDER BY u.created_at DESC";
$result = $conn->query($query);

// Error Handling
if (!$result) {
    die("<div style='padding: 20px; background: #fee2e2; color: #991b1b;'><strong>Database Query Failed:</strong> " . $conn->error . "</div>");
}

$users = $result->fetch_all(MYSQLI_ASSOC);

// Separate users into two arrays for the tabs
$jobseekers = array_filter($users, function($u) { return $u['role'] === 'jobseeker'; });
$employers = array_filter($users, function($u) { return $u['role'] === 'employer'; });
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manage Users - Admin</title>
    <link rel="stylesheet" href="../assets/css/admin_style.css">
    <style>
        .data-table { width: 100%; border-collapse: collapse; background: white; border-radius: 8px; overflow: hidden; box-shadow: 0 4px 6px rgba(0,0,0,0.05); }
        .data-table th, .data-table td { padding: 15px; text-align: left; border-bottom: 1px solid #e2e8f0; }
        .data-table th { background-color: #f8fafc; color: #475569; font-weight: bold; text-transform: uppercase; font-size: 0.85rem; }
        .data-table tr:hover { background-color: #f1f5f9; }
        
        /* Action Buttons */
        .btn-danger { background: #ef4444; color: white; padding: 6px 12px; border: none; border-radius: 4px; cursor: pointer; font-size: 0.85rem; font-weight: bold; }
        .btn-danger:hover { background: #dc2626; }
        .btn-danger:disabled { background: #fca5a5; cursor: not-allowed; }
        
        .btn-warning { background: #eab308; color: white; padding: 6px 12px; border: none; border-radius: 4px; cursor: pointer; font-size: 0.85rem; font-weight: bold; margin-right: 5px; }
        .btn-warning:hover { background: #ca8a04; }

        .btn-success { background: #10b981; color: white; padding: 6px 12px; border: none; border-radius: 4px; cursor: pointer; font-size: 0.85rem; font-weight: bold; margin-right: 5px; }
        .btn-success:hover { background: #059669; }
        
        .btn-primary { background: #3b82f6; color: white; padding: 10px 20px; border: none; border-radius: 6px; cursor: pointer; font-weight: bold; }
        .btn-primary:hover { background: #2563eb; }

        /* Status Badges */
        .status-badge { padding: 4px 10px; border-radius: 12px; font-size: 0.8rem; font-weight: bold; }
        .status-active { background: #dcfce7; color: #166534; }
        .status-warned { background: #fef08a; color: #854d0e; border: 1px solid #fde047; }
        .status-banned { background: #fee2e2; color: #991b1b; border: 1px solid #f87171; }

        .filter-container { background: white; padding: 15px; border-radius: 8px; margin-bottom: 20px; box-shadow: 0 2px 4px rgba(0,0,0,0.05); display: flex; align-items: center; gap: 15px; }
        .filter-container select { padding: 8px; border: 1px solid #cbd5e1; border-radius: 4px; outline: none; }
        .filter-container button { padding: 8px 15px; background: #3b82f6; color: white; border: none; border-radius: 4px; cursor: pointer; font-weight: bold; }
        .filter-container button:hover { background: #2563eb; }
        .filter-container a.reset-btn { text-decoration: none; padding: 8px 15px; background: #94a3b8; color: white; border-radius: 4px; font-size: 0.9rem; font-weight: bold;}
        .filter-container a.reset-btn:hover { background: #64748b; }
        .text-muted { color: #94a3b8; font-style: italic; }

        /* TABS CSS */
        .tab-container { margin-bottom: 20px; border-bottom: 2px solid #e2e8f0; display: flex; gap: 10px; }
        .tab-btn { padding: 12px 25px; border: none; background: none; cursor: pointer; font-size: 1rem; font-weight: bold; color: #64748b; border-bottom: 3px solid transparent; transition: 0.3s; }
        .tab-btn:hover { color: #3b82f6; }
        .tab-btn.active { color: #3b82f6; border-bottom-color: #3b82f6; }
        .tab-content { display: none; animation: fadeIn 0.3s; }
        .tab-content.active { display: block; }
        @keyframes fadeIn { from { opacity: 0; } to { opacity: 1; } }
        
        .action-cell { display: flex; align-items: center; gap: 5px; }

        /* Modal Styles */
        .modal-overlay { display: none; position: fixed; z-index: 1000; left: 0; top: 0; width: 100%; height: 100%; background: rgba(15, 23, 42, 0.6); align-items: center; justify-content: center; backdrop-filter: blur(2px); }
        .modal-content { background: white; padding: 30px; border-radius: 8px; width: 90%; max-width: 450px; box-shadow: 0 10px 15px rgba(0,0,0,0.1); position: relative; }
        .close-modal { position: absolute; top: 15px; right: 20px; font-size: 24px; cursor: pointer; color: #64748b; line-height: 1; font-weight: bold; }
        .close-modal:hover { color: #0f172a; }
        .form-group label { display: block; margin-bottom: 5px; font-weight: bold; color: #334155; font-size: 0.9rem; }
        .form-group input { width: 100%; padding: 10px; border: 1px solid #cbd5e1; border-radius: 4px; box-sizing: border-box; margin-bottom: 15px; }
    </style>
</head>
<body>

<div class="admin-layout">
  <?php include 'admin_sidebar.php'; ?>

    <div class="admin-main">
        <div class="admin-topbar">
            <h1>User Management</h1>
        </div>

        <?= $message ?>

        <!-- Search and Industry Filter Form -->
        <div class="filter-container">
            <form method="GET" action="manage_users.php" style="display: flex; align-items: center; gap: 10px; width: 100%; flex-wrap: wrap;">
                
                <input type="text" name="search" placeholder="Search name, email, or company..." value="<?= htmlspecialchars($search_query) ?>" style="flex: 1; min-width: 200px; padding: 8px; border: 1px solid #cbd5e1; border-radius: 4px; outline: none;">

                <label for="industry" style="font-weight: bold; color: #334155; white-space: nowrap;">Filter by Industry:</label>
                <select name="industry" id="industry">
                    <option value="">All Industries</option>
                    <option value="Manufacturing" <?= ($filter_industry == 'Manufacturing') ? 'selected' : '' ?>>Manufacturing (Plastics & Metals)</option>
                    <option value="Food Processing" <?= ($filter_industry == 'Food Processing') ? 'selected' : '' ?>>Food Processing</option>
                    <option value="Logistics" <?= ($filter_industry == 'Logistics') ? 'selected' : '' ?>>Logistics & Warehousing</option>
                    <option value="IT/BPO" <?= ($filter_industry == 'IT/BPO') ? 'selected' : '' ?>>IT/BPO</option>
                    <option value="Retail" <?= ($filter_industry == 'Retail') ? 'selected' : '' ?>>Retail</option>
                    <option value="Healthcare" <?= ($filter_industry == 'Healthcare') ? 'selected' : '' ?>>Healthcare</option>
                </select>
                
                <button type="submit">Search & Filter</button>
                <a href="manage_users.php" class="reset-btn">Reset</a>
            </form>
        </div>

        <!-- TABS NAV -->
        <div class="tab-container">
            <button class="tab-btn active" onclick="openTab(event, 'jobseekers-tab')">Jobseekers (<?= count($jobseekers) ?>)</button>
            <button class="tab-btn" onclick="openTab(event, 'employers-tab')">Employers (<?= count($employers) ?>)</button>
        </div>

        <!-- JOBSEEKERS TAB -->
        <div id="jobseekers-tab" class="tab-content active">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>Joined Date</th>
                        <th>Name</th>
                        <th>Email</th>
                        <th>Preferred Industry</th>
                        <th>Status</th>
                        <th>Action</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (count($jobseekers) > 0): ?>
                        <?php foreach ($jobseekers as $u): ?>
                            <tr>
                                <td style="color: #64748b; font-size: 0.9rem;"><?= date('M d, Y', strtotime($u['created_at'])) ?></td>
                                <td>
                                    <strong><?= !empty($u['first_name']) ? htmlspecialchars($u['first_name'] . ' ' . $u['last_name']) : '<span class="text-muted">Not provided</span>' ?></strong>
                                </td>
                                <td><?= htmlspecialchars($u['email']) ?></td>
                                <td><?= !empty($u['jobseeker_industry']) ? htmlspecialchars($u['jobseeker_industry']) : '<span class="text-muted">None</span>' ?></td>
                                <td>
                                    <?php 
                                        $status_class = 'status-active';
                                        $status_text = ucfirst($u['account_status'] ?? 'Active');
                                        $warn_count = $u['warning_count'] ?? 0;

                                        if ($u['account_status'] === 'banned') {
                                            $status_class = 'status-banned';
                                        } elseif ($u['account_status'] === 'warned') {
                                            $status_class = 'status-warned';
                                            $status_text .= " ({$warn_count}/3)";
                                        }
                                    ?>
                                    <span class="status-badge <?= $status_class ?>"><?= $status_text ?></span>
                                </td>
                                <td class="action-cell">
                                    <?php if ($u['account_status'] === 'banned'): ?>
                                        <button class="btn-danger" disabled>Banned</button>
                                    <?php else: ?>
                                        
                                        <!-- Show Unwarn if Warned, else Show Warn -->
                                        <?php if ($u['account_status'] === 'warned'): ?>
                                            <form action="manage_users.php" method="POST" style="display:inline;">
                                                <input type="hidden" name="target_id" value="<?= $u['id'] ?>">
                                                <input type="hidden" name="action" value="unwarn_user">
                                                <button type="submit" class="btn-success">Unwarn</button>
                                            </form>
                                            
                                            <!-- Additional Warn Button to increment strike -->
                                            <form action="manage_users.php" method="POST" id="warn_form_<?= $u['id'] ?>" style="display:inline;">
                                                <input type="hidden" name="target_id" value="<?= $u['id'] ?>">
                                                <input type="hidden" name="action" value="warn_user">
                                                <input type="hidden" name="warning_text" id="warning_text_<?= $u['id'] ?>">
                                                <button type="button" class="btn-warning" onclick="issueWarning(<?= $u['id'] ?>, <?= $warn_count + 1 ?>)">Strike <?= $warn_count + 1 ?></button>
                                            </form>
                                        <?php else: ?>
                                            <form action="manage_users.php" method="POST" id="warn_form_<?= $u['id'] ?>" style="display:inline;">
                                                <input type="hidden" name="target_id" value="<?= $u['id'] ?>">
                                                <input type="hidden" name="action" value="warn_user">
                                                <input type="hidden" name="warning_text" id="warning_text_<?= $u['id'] ?>">
                                                <button type="button" class="btn-warning" onclick="issueWarning(<?= $u['id'] ?>, 1)">Warn</button>
                                            </form>
                                        <?php endif; ?>
                                        
                                        <!-- Ban Button (Always available unless already banned) -->
                                        <form action="manage_users.php" method="POST" onsubmit="return confirm('PERMANENT BAN: Are you sure you want to suspend this jobseeker?');" style="display:inline;">
                                            <input type="hidden" name="target_id" value="<?= $u['id'] ?>">
                                            <input type="hidden" name="action" value="ban_user">
                                            <button type="submit" class="btn-danger">Ban</button>
                                        </form>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr><td colspan="6" style="text-align: center; padding: 30px; color: #64748b;">No jobseekers found matching your criteria.</td></tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>

        <!-- EMPLOYERS TAB -->
        <div id="employers-tab" class="tab-content">
            
            <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 15px;">
                <p style="color: #64748b; margin: 0;">Manage registered employers and school partner companies.</p>
                <button onclick="document.getElementById('addPartnerModal').style.display='flex'" class="btn-primary">+ Add Partner Company</button>
            </div>

            <table class="data-table">
                <thead>
                    <tr>
                        <th>Joined Date</th>
                        <th>Company Name</th>
                        <th>Contact Email</th>
                        <th>Status</th>
                        <th>Action</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (count($employers) > 0): ?>
                        <?php foreach ($employers as $u): ?>
                            <tr>
                                <td style="color: #64748b; font-size: 0.9rem;"><?= date('M d, Y', strtotime($u['created_at'])) ?></td>
                                <td>
                                    <strong><?= !empty($u['company_name']) ? htmlspecialchars($u['company_name']) : '<span class="text-muted">Incomplete Profile</span>' ?></strong>
                                </td>
                                <td><?= htmlspecialchars($u['email']) ?></td>
                                <td>
                                    <?php 
                                        $status_class = 'status-active';
                                        $status_text = ucfirst($u['account_status'] ?? 'Active');
                                        $warn_count = $u['warning_count'] ?? 0;

                                        if ($u['account_status'] === 'banned') {
                                            $status_class = 'status-banned';
                                        } elseif ($u['account_status'] === 'warned') {
                                            $status_class = 'status-warned';
                                            $status_text .= " ({$warn_count}/3)";
                                        }
                                    ?>
                                    <span class="status-badge <?= $status_class ?>"><?= $status_text ?></span>
                                </td>
                                <td class="action-cell">
                                    <?php if ($u['account_status'] === 'banned'): ?>
                                        <button class="btn-danger" disabled>Banned</button>
                                    <?php else: ?>

                                        <!-- Show Unwarn if Warned, else Show Warn -->
                                        <?php if ($u['account_status'] === 'warned'): ?>
                                            <form action="manage_users.php" method="POST" style="display:inline;">
                                                <input type="hidden" name="target_id" value="<?= $u['id'] ?>">
                                                <input type="hidden" name="action" value="unwarn_user">
                                                <button type="submit" class="btn-success">Unwarn</button>
                                            </form>
                                            
                                            <!-- Additional Warn Button to increment strike -->
                                            <form action="manage_users.php" method="POST" id="warn_form_<?= $u['id'] ?>" style="display:inline;">
                                                <input type="hidden" name="target_id" value="<?= $u['id'] ?>">
                                                <input type="hidden" name="action" value="warn_user">
                                                <input type="hidden" name="warning_text" id="warning_text_<?= $u['id'] ?>">
                                                <button type="button" class="btn-warning" onclick="issueWarning(<?= $u['id'] ?>, <?= $warn_count + 1 ?>)">Strike <?= $warn_count + 1 ?></button>
                                            </form>
                                        <?php else: ?>
                                            <form action="manage_users.php" method="POST" id="warn_form_<?= $u['id'] ?>" style="display:inline;">
                                                <input type="hidden" name="target_id" value="<?= $u['id'] ?>">
                                                <input type="hidden" name="action" value="warn_user">
                                                <input type="hidden" name="warning_text" id="warning_text_<?= $u['id'] ?>">
                                                <button type="button" class="btn-warning" onclick="issueWarning(<?= $u['id'] ?>, 1)">Warn</button>
                                            </form>
                                        <?php endif; ?>

                                        <!-- Ban Button -->
                                        <form action="manage_users.php" method="POST" onsubmit="return confirm('PERMANENT BAN: Are you sure you want to suspend this employer?');" style="display:inline;">
                                            <input type="hidden" name="target_id" value="<?= $u['id'] ?>">
                                            <input type="hidden" name="action" value="ban_user">
                                            <button type="submit" class="btn-danger">Ban</button>
                                        </form>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr><td colspan="5" style="text-align: center; padding: 30px; color: #64748b;">No employers found matching your criteria.</td></tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>

    </div>
</div>

<!-- ADD PARTNER COMPANY MODAL -->
<div id="addPartnerModal" class="modal-overlay">
    <div class="modal-content">
        <span class="close-modal" onclick="document.getElementById('addPartnerModal').style.display='none'">&times;</span>
        <h2 style="margin-top: 0; color: #0f172a; border-bottom: 2px solid #e2e8f0; padding-bottom: 10px;">Add Partner Company</h2>
        <p style="font-size: 0.85rem; color: #64748b; margin-bottom: 20px;">Trusted partner companies are automatically verified and do not require initial business document uploads.</p>
        
        <form action="manage_users.php" method="POST">
            <input type="hidden" name="action" value="add_partner">
            
            <div class="form-group">
                <label for="company_name">Company Name *</label>
                <input type="text" id="company_name" name="company_name" required placeholder="e.g. Guidance Partner Corp">
            </div>
            
            <div class="form-group">
                <label for="email">Contact Email *</label>
                <input type="email" id="email" name="email" required placeholder="partner@company.com">
            </div>
            
            <div class="form-group">
                <label for="password">Temporary Password *</label>
                <input type="password" id="password" name="password" required placeholder="Create a password for the partner">
            </div>
            
            <button type="submit" class="btn-primary" style="width: 100%; margin-top: 10px;">Create Partner Account</button>
        </form>
    </div>
</div>

<!-- JAVASCRIPT FOR TAB SWITCHING AND WARNINGS -->
<script>
function openTab(evt, tabName) {
    var i, tabcontent, tablinks;
    
    tabcontent = document.getElementsByClassName("tab-content");
    for (i = 0; i < tabcontent.length; i++) {
        tabcontent[i].style.display = "none";
        tabcontent[i].classList.remove("active");
    }
    
    tablinks = document.getElementsByClassName("tab-btn");
    for (i = 0; i < tablinks.length; i++) {
        tablinks[i].className = tablinks[i].className.replace(" active", "");
    }
    
    document.getElementById(tabName).style.display = "block";
    document.getElementById(tabName).classList.add("active");
    evt.currentTarget.className += " active";
}

function issueWarning(userId, strikeNumber) {
    let msg = "Enter the warning message for this user. This will be visible on their dashboard.\n\nNote: Strike 3 will result in an automatic ban.";
    if(strikeNumber === 3) {
        msg = "FINAL WARNING (STRIKE 3) - Submitting this will PERMANENTLY BAN the user. Enter ban reason:";
    }
    
    let reason = prompt(msg);
    if (reason != null && reason.trim() !== "") {
        document.getElementById('warning_text_' + userId).value = reason;
        document.getElementById('warn_form_' + userId).submit();
    }
}

// Close modal if user clicks outside the box
window.onclick = function(event) {
    let modal = document.getElementById('addPartnerModal');
    if (event.target == modal) {
        modal.style.display = "none";
    }
}
</script>

</body>
</html>