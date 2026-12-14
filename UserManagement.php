<?php
// Chloe Wist, Hazel Lim, Jonathan Smith, Ethan Janssen
// 11/7/26
// User Management Page
// Code was made with the help of Claude AI 

$title = "User Management";
// Connect to the database
require_once "helpers/config.php";
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

// If there is no session, start it
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
// Require login
if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}
$myId = (int) $_SESSION['user_id'];

// Look up my role in the database (not the session), so role changes apply immediately
$stmt = $conn->prepare('SELECT r.role_name FROM users u JOIN roles r ON r.role_id = u.role_id WHERE u.user_id = ? AND u.active_user = 1');
$stmt->bind_param("i", $myId);
$stmt->execute();
$row = $stmt->get_result()->fetch_assoc();
$stmt->close();

$myRole = $row['role_name'] ?? null;
if (!in_array($myRole, ['Owner', 'Admin'], true)) {
    header('Location: UserDashboard.php');
    exit('Only Owners and Admins can access this page.');
}
$isOwner = ($myRole === 'Owner');
$_SESSION['role'] = $myRole;

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

const Employee_roles = ['Facilitator', 'Volunteer'];

// Can the logged-in user manage this target user?
function can_Manage(mysqli $conn, bool $isOwner, int $myId, int $targetId): bool {
    // find the target's role name (no row = user doesn't exist)
    $stmt = $conn->prepare("SELECT roles.role_name FROM users JOIN roles on users.role_id = roles.role_id 
    WHERE users.user_id = ?");
    $stmt->bind_param("i",$targetId);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    if ($row == null) {
        return false;
    }

    // Owners can manage anyone who exists
    if($isOwner) {
        return true;
    } 
    // Admin rules: not yourself, only employee roles, only users who share an area
    if($targetId == $myId) {
        return false;
    }
    if(!in_array($row['role_name'],Employee_roles,true)) {
        return false;
    }

    $stmt = $conn->prepare("SELECT 1 FROM user_to_area a JOIN user_to_area b on a.area_id = b.area_id WHERE a.user_id = ? and b.user_id = ? LIMIT 1");
    $stmt->bind_param("ii",$myId,$targetId);
    $stmt->execute();
    $sharesarea = $stmt->get_result()->num_rows > 0;
    $stmt->close();
    return $sharesarea;
}


function get_target_info(mysqli $conn, int $targetId): array {
    $stmt = $conn->prepare(
        "SELECT (SELECT COUNT(*) FROM users u JOIN roles r ON r.role_id = u.role_id
                 WHERE r.role_name = 'Owner' AND u.active_user = 1) AS active_owner_count,
                (SELECT r.role_name FROM users u JOIN roles r ON r.role_id = u.role_id WHERE u.user_id = ?) AS target_role,
                (SELECT u.active_user FROM users u WHERE u.user_id = ?) AS target_active"
    );
    $stmt->bind_param("ii", $targetId, $targetId);
    $stmt->execute();
    $info = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    return $info ?? [];
}

// Phone check for this page: optional leading +, then digits, spaces, dots, dashes and parentheses.
// Must contain 10 to 15 digits and fit the database column (20 characters).
function valid_phone(string $phone): bool {
    if (strlen($phone) > 20) { return false; }
    if (!preg_match('/^\+?[0-9\s().-]+$/', $phone)) { return false; }
    $digits = strlen(preg_replace('/\D/', '', $phone));
    return $digits >= 10 && $digits <= 15;
}

$roles = $conn->query('SELECT role_id, role_name FROM roles ORDER BY role_id')->fetch_all(MYSQLI_ASSOC);
$areas = $conn->query('SELECT area_id, area_name FROM area ORDER BY area_name')->fetch_all(MYSQLI_ASSOC);

// Owners can use every area. Admins only the areas they belong to.
$stmt = $conn->prepare('SELECT area_id FROM user_to_area WHERE user_id = ?');
$stmt->bind_param("i", $myId);
$stmt->execute();
$myAreaIds = array_map('intval', array_column($stmt->get_result()->fetch_all(MYSQLI_ASSOC), 'area_id'));
$stmt->close();

$manageableAreas = $isOwner
    ? $areas
    : array_values(array_filter($areas, fn($a) => in_array((int) $a['area_id'], $myAreaIds, true)));

// Owners can create any role. Admins only the employee roles.
$creatableroles = $isOwner
    ? $roles
    : array_values(array_filter($roles, fn($r) => in_array($r['role_name'], Employee_roles, true)));

// Used only when creating an account fails: keeps the Create form open and filled in
$createError = '';
$old         = [];

// ---------- Handle form submissions (runs BEFORE the users are loaded) ----------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $action = $_POST['action'] ?? '';
    $adminActions = ['save_user', 'create_user', 'delete_user', 'deactivate_user', 'reactivate_user'];

    if (!$isOwner && !in_array($action, $adminActions, true)) {
        http_response_code(403);
        exit('Only Owners can make that change.');
    }
    if (!hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'] ?? '')) {
        http_response_code(403);
        exit('Invalid request. Please go back and try again.');
    }

    $targetId = (int) ($_POST['user_id'] ?? 0);
    $message  = 'Unknown action.';

    // ----- Save everything from the Edit popup in one go -----
    if ($action === 'save_user') {

        if (!can_Manage($conn, $isOwner, $myId, $targetId)) {
            $message = "You can't manage that user.";
        }
        else {
            // The username is NOT read here: it can't be changed after the account is created
            $first        = trim($_POST['first_name'] ?? '');
            $last         = trim($_POST['last_name'] ?? '');
            $email        = trim($_POST['email'] ?? '');
            $confirmEmail = trim($_POST['confirm_email'] ?? '');
            $phone        = trim($_POST['phone'] ?? '');
            $newPassword  = $_POST['new_password'] ?? '';
            $roleId       = (int) ($_POST['role_id'] ?? 0);

            $validAreaIds = array_map('intval', array_column($manageableAreas, 'area_id'));
            $areaIds = array_unique(array_filter(
                array_map('intval', (array) ($_POST['area_ids'] ?? [])),
                fn($id) => in_array($id, $validAreaIds, true)
            ));

            // Only Owners change roles. Find the new role's name and the Owner count.
            $newRoleName = null;
            if ($isOwner) {
                foreach ($roles as $role) {
                    if ((int) $role['role_id'] === $roleId) {
                        $newRoleName = $role['role_name'];
                    }
                }
            }
            $info = get_target_info($conn,$targetId);

            if((int) $info['target_active'] !== 1) {
                $message = "Deactivated accounts can't be edited.";
            }
            elseif ($first === '' || $last === '' || $phone === '') {
                $message = "Please fill in every field.";
            }
            elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $message = "Please enter a valid email.";
            }
            elseif (strcasecmp($email, $confirmEmail) !== 0) {
                $message = "The email addresses don't match.";
            }
            elseif (!valid_phone($phone)) {
                $message = "Please enter a valid phone number (10 to 15 digits).";
            }
            elseif ($newPassword !== '' && strlen($newPassword) < 8) {
                $message = "Password must be at least 8 characters.";
            }
            elseif ($isOwner && $newRoleName === null) {
                $message = "That role doesn't exist.";
            }
            elseif ($isOwner && $info['target_role'] === 'Owner' && $newRoleName !== 'Owner' && (int) $info['active_owner_count'] <= 1) {
                $message = "You can't remove the last Owner. Make someone else an Owner first.";
            }
            else {
                try {
                    $conn->begin_transaction();

                    // Basic information (no username)
                    $stmt = $conn->prepare("UPDATE users SET first_name = ?, last_name = ?, email = ?, phone_number = ? WHERE user_id = ?");
                    $stmt->bind_param("ssssi", $first, $last, $email, $phone, $targetId);
                    $stmt->execute();
                    $stmt->close();

                    // Password, only if one was typed
                    if ($newPassword !== '') {
                        $hash = password_hash($newPassword, PASSWORD_DEFAULT);
                        $stmt = $conn->prepare('UPDATE users SET password_hash = ? WHERE user_id = ?');
                        $stmt->bind_param("si", $hash, $targetId);
                        $stmt->execute();
                        $stmt->close();
                    }

                    // Role, Owners only
                    if ($isOwner) {
                        $stmt = $conn->prepare('UPDATE users SET role_id = ? WHERE user_id = ?');
                        $stmt->bind_param("ii", $roleId, $targetId);
                        $stmt->execute();
                        $stmt->close();
                    }

                    // areas: Owners replace the whole set, Admins only touch their own areas
                    if ($isOwner) {
                        $stmt = $conn->prepare('DELETE FROM user_to_area WHERE user_id = ?');
                        $stmt->bind_param("i", $targetId);
                        $stmt->execute();
                        $stmt->close();
                    } else {
                        $stmt = $conn->prepare('DELETE FROM user_to_area WHERE user_id = ? AND area_id = ?');
                        foreach ($myAreaIds as $areaId) {
                            $stmt->bind_param("ii", $targetId, $areaId);
                            $stmt->execute();
                        }
                        $stmt->close();
                    }
                    $stmt = $conn->prepare('INSERT INTO user_to_area (user_id, area_id) VALUES (?, ?)');
                    foreach ($areaIds as $areaId) {
                        $stmt->bind_param("ii", $targetId, $areaId);
                        $stmt->execute();
                    }
                    $stmt->close();

                    $conn->commit();

                    // Keep the session in step if an Owner changed their own role
                    if ($targetId === $myId && $isOwner) {
                        $_SESSION['role'] = $newRoleName;
                    }
                    $message = "Changes saved.";
                }
                catch (mysqli_sql_exception $e) {
                    $conn->rollback();
                    $message = ($e->getCode() === 1062)
                        ? "That email is already in use."
                        : "Could not save the changes.";
                }
            }
        }
    }

    // ------ Deactivate User -------
    else if ($action === 'deactivate_user') {
        $info = get_target_info($conn,$targetId);

        if($targetId === $myId) {
            $message = "You can't deactivate your own account.";
        }
        else if(!can_Manage($conn,$isOwner,$myId,$targetId)) {
            $message = "You can't manage that user.";
        }
        else if((int) $info['target_active'] === 0) {
            $message = "That account is already deactivated.";
        }
        else if ($info['target_role'] === 'Owner' && (int) $info['active_owner_count'] <= 1) {
            $message = "You can't deactivate the last active Owner.";
        }
        else {
            $stmt = $conn->prepare("UPDATE users SET active_user = 0 WHERE user_id = ?");
            $stmt->bind_param('i',$targetId);
            $stmt->execute();
            $stmt->close();
            $message = "Account deactivated";
        }
    }

    // ------ Reactivate User -------
    elseif ($action === 'reactivate_user') {
        $info = get_target_info($conn,$targetId);

        if(!can_Manage($conn,$isOwner,$myId,$targetId)) {
            $message = "You can't manage that user.";
        }
        else if((int) $info['target_active'] !== 0) {
            $message = "That account is already active.";
        }
        else{
            $stmt = $conn->prepare("UPDATE users SET active_user = 1 WHERE user_id = ?");
            $stmt->bind_param("i",$targetId);
            $stmt->execute();
            $stmt->close();
            $message = "Account reactivated";
        }
    }

    // ----- Delete an account -----
    elseif ($action === 'delete_user') {

        $stmt = $conn->prepare("SELECT
            (SELECT COUNT(*) FROM users u
            JOIN roles r ON r.role_id = u.role_id
            WHERE r.role_name = 'Owner' AND u.active_user = 1) AS active_owner_count,

            (SELECT r.role_name FROM users u
            JOIN roles r ON r.role_id = u.role_id
            WHERE u.user_id = ?) AS target_role,

            (SELECT u.active_user FROM users u
            WHERE u.user_id = ?) AS target_active");

        $stmt->bind_param("ii", $targetId, $targetId);
        $stmt->execute();
        $info = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if ($targetId === $myId) {
            $message = "You cannot delete your own account";
        }
        elseif (!can_Manage($conn, $isOwner, $myId, $targetId)) {
            $message = "You can't manage that user";
        }
        elseif ($info['target_role'] === "Owner" && (int) $info['target_active'] === 1 && (int) $info["active_owner_count"] <= 1) {
            $message = "You can't delete the last active Owner.";
        }
        else {
            try {
                $conn->begin_transaction();

                foreach (['activity_log', 'user_to_area', 'event_signup', 'availability'] as $table) {
                    $stmt = $conn->prepare("DELETE FROM $table WHERE user_id = ?");
                    $stmt->bind_param("i", $targetId);
                    $stmt->execute();
                    $stmt->close();
                }

                $stmt = $conn->prepare("DELETE FROM users WHERE user_id = ?");
                $stmt->bind_param("i", $targetId);
                $stmt->execute();
                $stmt->close();

                $conn->commit();
                $message = "Account Deleted";
            }
            catch (mysqli_sql_exception $e) {
                $conn->rollback();
                $message = ($e->getCode() === 1451)
                    ? "This user still manages events or created sessions. Reassign those first."
                    : "Could not delete the account.";
            }
        }
    }

    // ----- Create an account -----
    elseif ($action === "create_user") {
        $first        = trim($_POST['first_name'] ?? '');
        $last         = trim($_POST['last_name'] ?? '');
        $username     = trim($_POST['username'] ?? '');
        $email        = trim($_POST['email'] ?? '');
        $confirmEmail = trim($_POST['confirm_email'] ?? '');
        $phone        = trim($_POST['phone'] ?? '');
        $password     = $_POST['password'] ?? '';          // not trimmed: spaces can be part of a password
        $roleId       = (int) ($_POST['role_id'] ?? 0);

        $validRoleids = array_map('intval', array_column($creatableroles, 'role_id'));
        $validAreaIds = array_map('intval', array_column($manageableAreas, 'area_id'));
        $areaIds = array_unique(array_filter(
            array_map('intval', (array) ($_POST['area_ids'] ?? [])),
            fn($id) => in_array($id, $validAreaIds, true)
        ));

        $created = false;   // becomes true only if the account is really created

        // Remember what was typed (never the passwords) so a failed attempt can refill the form
        $old = [
            'first_name'    => $first,
            'last_name'     => $last,
            'username'      => $username,
            'email'         => $email,
            'confirm_email' => $confirmEmail,
            'phone'         => $phone,
            'role_id'       => $roleId,
            'area_ids'      => array_values($areaIds),
        ];

        if ($first === '' || $last === '' || $phone === '') {
            $message = "Please fill in every field.";
        }
        elseif (!preg_match('/^[A-Za-z0-9_]{3,20}$/', $username)) {
            $message = "Username must be 3-20 letters, numbers or underscores.";
        }
        elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $message = "Please enter a valid email.";
        }
        elseif (strcasecmp($email, $confirmEmail) !== 0) {
            $message = "The email addresses don't match.";
        }
        elseif (!valid_phone($phone)) {
            $message = "Please enter a valid phone number (10 to 15 digits).";
        }
        elseif (strlen($password) < 8 || trim($password) === '') {
            $message = "Password must be at least 8 characters and can't be only spaces.";
        }
        elseif (!in_array($roleId, $validRoleids, true)) {
            $message = "You can't create an account with that role.";
        }
        elseif (!$isOwner && empty($areaIds)) {
            $message = "Please choose at least one of your areas.";
        }
        else {
            try {
                $conn->begin_transaction();

                $hash = password_hash($password, PASSWORD_DEFAULT);
                $stmt = $conn->prepare(
                    'INSERT INTO users (role_id, first_name, last_name, username, email, phone_number, password_hash, active_user)
                    VALUES (?, ?, ?, ?, ?, ?, ?, 1)'
                );
                $stmt->bind_param("issssss", $roleId, $first, $last, $username, $email, $phone, $hash);
                $stmt->execute();
                $newUserid = $conn->insert_id;
                $stmt->close();

                $stmt = $conn->prepare('INSERT INTO user_to_area (user_id, area_id) VALUES (?,?)');
                foreach ($areaIds as $areaId) {
                    $stmt->bind_param('ii', $newUserid, $areaId);
                    $stmt->execute();
                }
                $stmt->close();

                $conn->commit();
                $created = true;
                $message = "Account created for " . $username . ".";
            }
            catch (mysqli_sql_exception $e) {
                $conn->rollback();
                $message = ($e->getCode() === 1062)
                    ? "That username or email is already in use."
                    : "Could not create the account.";
            }
        }
    }

    if ($action === 'create_user' && !$created) {
        // Creating failed: stay on this page with the form open and filled in, so nothing typed is lost
        $createError = $message;
    }
    else {
        $_SESSION['flash'] = $message;
        $redirect = basename($_SERVER['PHP_SELF']);
        if (($_POST['tab'] ?? '') === 'deactivated') {
            $redirect .= '?tab=deactivated';
        }
        header('Location: ' . $redirect);
        exit;
    }
}

$tab = (($_GET['tab'] ?? '') === 'deactivated') ? 'deactivated' : 'active';
$wantActive = (($tab === 'active') ? 1 : 0);

// ---------- Load the users to display ----------
if($isOwner) {
    $stmt = $conn->prepare("SELECT u.user_id, u.first_name, u.last_name, u.username, u.email, u.phone_number,
    u.role_id, r.role_name FROM users u JOIN roles r ON r.role_id = u.role_id
    WHERE u.active_user = ?
    ORDER BY u.last_name");
    $stmt->bind_param("i",$wantActive);

}
else {
    $stmt = $conn->prepare("SELECT u.user_id, u.first_name, u.last_name, u.username, u.email, u.phone_number,
    u.role_id, r.role_name FROM users u JOIN roles r ON r.role_id = u.role_id
    WHERE u.active_user = ?
    AND u.user_id IN (SELECT user_id FROM user_to_area WHERE area_id IN 
        (SELECT area_id FROM user_to_area WHERE user_id = ?))
    ORDER BY u.last_name");
    $stmt->bind_param("ii",$wantActive, $myId);
}
$stmt->execute();
$users = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

// Lookup of each user's areas, e.g. $userareas[3] = [1, 2]
$userareas = [];
$res = $conn->query('SELECT user_id, area_id FROM user_to_area');
foreach ($res->fetch_all(MYSQLI_ASSOC) as $areaRow) {
    $userareas[(int) $areaRow['user_id']][] = (int) $areaRow['area_id'];
}

function h($s) { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }    
?>
<!DOCTYPE html>
<html>
<head>
    <title>User Management</title>
    <link rel="stylesheet" href="styles/main.css">
    <link rel="stylesheet" href="styles/usermanagement.css">

</head>
<body>
    <?php include("helpers/header.php"); ?>

    <div class="page-container">
        <?php if (!empty($_SESSION['flash'])): ?>
            <p class="flash"><?= h($_SESSION['flash']) ?></p>
            <?php unset($_SESSION['flash']); ?>
        <?php endif; ?>

        <div class="card user-management">
            <h2>Users</h2>
            <div class="tabs">
                <a href="UserManagement.php" class="<?= $tab === 'active' ? 'tab-active' : '' ?>">Active</a>
                <a href="UserManagement.php?tab=deactivated" class="<?= $tab === 'deactivated' ? 'tab-active' : '' ?>">Deactivated</a>
            </div>

            <?php if (empty($users)): ?>
                <p><?= ($tab === 'active' ? 'No users to show.' : 'No deactivated users.') . (!$isOwner ? ' You may not be assigned to an area yet.' : '') ?></p>
            <?php endif; ?>

            <!-- Filter bar (outside any form, so nothing here is submitted) -->
            <div class="filters">
                <input type="search" id="filterText" placeholder="Search name, username or email">

                <select id="filterRole">
                    <option value="">All roles</option>
                    <?php foreach($roles as $role): ?>
                        <option value="<?= (int) $role['role_id'] ?>"><?= h($role['role_name']) ?></option>
                    <?php endforeach; ?>
                </select>

                <select id="filterarea">
                    <option value="">All areas</option>
                    <?php foreach($manageableAreas as $area): ?>
                        <option value="<?= (int) $area['area_id'] ?>"><?= h($area['area_name']) ?></option>
                    <?php endforeach; ?>
                </select>

                <span id="filterCount"></span>
            </div>

            <div class="user-list">
                <?php foreach($users as $user): ?>
                    <?php
                        $uid = (int) $user['user_id'];
                        // Owners can manage anyone. Admins only employees who aren't themselves.
                        $canManageRow = can_Manage($conn, $isOwner, $myId, $uid);
                    ?>
                    <div class="user-row"
                         data-name="<?= h(strtolower($user['first_name'] . ' ' . $user['last_name'])) ?>"
                         data-username="<?= h(strtolower($user['username'])) ?>"
                         data-email="<?= h(strtolower($user['email'])) ?>"
                         data-role="<?= (int) $user['role_id'] ?>"
                         data-areas="<?= h(implode(',', $userareas[$uid] ?? [])) ?>">

                        <span class="name">
                            <?= h($user['first_name'] . ' ' . $user['last_name']) ?>
                            <small><?= h($user['username']) ?> · <?= h($user['email']) ?></small>
                        </span>
                        <span><?= h($user['role_name']) ?></span>

                        <?php if ($canManageRow): ?>
                            <button type="button" class="btn-edit" data-open="edit-<?= $uid ?>">Edit</button>

                            <?php if ($tab === 'deactivated'): ?>
                                <dialog class="edit-dialog" id="edit-<?= $uid ?>">
                                    <div class="edit-form">
                                        <h3><?= h($user['first_name'] . ' ' . $user['last_name']) ?> (deactivated)</h3>
                                        <p class="hint">This account is deactivated. It can't log in or be edited.</p>
                                        <div class="edit-actions">
                                            <button type="button" class="btn-secondary" data-close>Close</button>
                                        </div>
                                    </div>

                                    <div class="delete-zone">
                                        <span>Reactivate to restore access, or delete permanently.</span>
                                        <div class="zone-buttons">
                                            <!-- Reactivate form -->
                                            <form method="POST">
                                                <input type="hidden" name="csrf_token" value="<?= h($_SESSION['csrf_token']) ?>">
                                                <input type="hidden" name="action" value="reactivate_user">
                                                <input type="hidden" name="user_id" value="<?= $uid ?>">
                                                <input type="hidden" name="tab" value="deactivated">
                                                <button type="submit">Reactivate</button>
                                            </form>

                                            <!-- Delete form -->
                                            <?php if ($uid !== $myId): ?>
                                                <form method="POST" onsubmit="return confirm('Delete this user permanently? This cannot be undone.');">
                                                    <input type="hidden" name="csrf_token" value="<?= h($_SESSION['csrf_token']) ?>">
                                                    <input type="hidden" name="action" value="delete_user">
                                                    <input type="hidden" name="user_id" value="<?= $uid ?>">
                                                    <input type="hidden" name="tab" value="deactivated">
                                                    <button type="submit">Delete user</button>
                                                </form>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                </dialog>

                            <?php else: ?>

                                <dialog class="edit-dialog" id="edit-<?= $uid ?>">
                                    <form method="POST" class="edit-form">
                                        <input type="hidden" name="csrf_token" value="<?= h($_SESSION['csrf_token']) ?>">
                                        <input type="hidden" name="action"  value="save_user">
                                        <input type="hidden" name="user_id" value="<?= $uid ?>">

                                        <h3>Edit <?= h($user['first_name'] . ' ' . $user['last_name']) ?></h3>

                                        <div class="edit-grid">
                                            <label class="field">First name
                                                <input type="text" name="first_name" value="<?= h($user['first_name']) ?>" required></label>
                                            <label class="field">Last name
                                                <input type="text" name="last_name" value="<?= h($user['last_name']) ?>" required></label>
                                            <!-- Username is shown but locked. It has no name, so it is never submitted. -->
                                            <label class="field">Username <span class="hint">(can't be changed)</span>
                                                <input type="text" value="<?= h($user['username']) ?>" readonly></label>
                                            <label class="field">Phone
                                                <input type="tel" name="phone" value="<?= h($user['phone_number']) ?>" maxlength="20"
                                                       pattern="\+?[0-9\s.\(\)\-]{10,20}"
                                                       title="10 to 15 digits. Spaces, dashes, dots and parentheses are allowed." required></label>
                                            <label class="field wide">Email
                                                <input type="email" name="email" value="<?= h($user['email']) ?>" required></label>
                                            <label class="field wide">Confirm email
                                                <input type="email" name="confirm_email" value="<?= h($user['email']) ?>" autocomplete="off" required></label>

                                            <?php if ($isOwner): ?>
                                                <label class="field wide">Role
                                                    <select name="role_id">
                                                        <?php foreach($roles as $role): ?>
                                                            <option value="<?= (int) $role['role_id'] ?>"
                                                                <?= $role['role_id'] == $user['role_id'] ? 'selected' : '' ?>>
                                                                <?= h($role['role_name']) ?>
                                                            </option>
                                                        <?php endforeach; ?>
                                                    </select></label>
                                            <?php endif; ?>

                                            <label class="field wide">New password <span class="hint">(leave blank to keep the current one)</span>
                                                <input type="password" name="new_password" minlength="8" autocomplete="new-password"></label>
                                        </div>

                                        <fieldset>
                                            <legend>Areas</legend>
                                            <?php foreach($manageableAreas as $area): ?>
                                                <label>
                                                    <input type="checkbox" name="area_ids[]" value="<?= (int) $area['area_id'] ?>"
                                                        <?= in_array((int) $area['area_id'], $userareas[$uid] ?? [], true) ? 'checked' : '' ?>>
                                                    <?= h($area['area_name']) ?>
                                                </label>
                                            <?php endforeach; ?>
                                        </fieldset>

                                        <div class="edit-actions">
                                            <button type="button" class="btn-secondary" data-close>Cancel</button>
                                            <button type="submit">Save changes</button>
                                        </div>
                                    </form>

                                    <?php if ($uid !== $myId): ?>
                                        <div class="delete-zone">
                                            <span>Deactivate blocks login but keeps the account. Delete removes it permanently.</span>
                                            <div class="zone-buttons">
                                                <form method="POST" onsubmit="return confirm('Deactivate this user? They will no longer be able to log in.');">
                                                    <input type="hidden" name="csrf_token" value="<?= h($_SESSION['csrf_token']) ?>">
                                                    <input type="hidden" name="action"  value="deactivate_user">
                                                    <input type="hidden" name="user_id" value="<?= $uid ?>">
                                                    <button type="submit">Deactivate</button>
                                                </form>
                                                <form method="POST" onsubmit="return confirm('Delete this user? This cannot be undone.');">
                                                    <input type="hidden" name="csrf_token" value="<?= h($_SESSION['csrf_token']) ?>">
                                                    <input type="hidden" name="action"  value="delete_user">
                                                    <input type="hidden" name="user_id" value="<?= $uid ?>">
                                                    <button type="submit">Delete user</button>
                                                </form>
                                            </div>
                                        </div>
                                    <?php endif; ?>
                                </dialog>
                            <?php endif; ?>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
            </div>

            <details id="createDetails"<?= $createError !== '' ? ' open' : '' ?>>
                <summary>Create Account</summary>
                <form method="POST" class="edit-dialog create-form">
                    <input type="hidden" name="csrf_token" value="<?= h($_SESSION['csrf_token']) ?>">
                    <input type="hidden" name="action" value="create_user">

                    <?php if ($createError !== ''): ?>
                        <p class="fail"><?= h($createError) ?></p>
                    <?php endif; ?>

                    <div class="edit-grid">
                        <label class="field">First name
                            <input type="text" name="first_name" value="<?= h($old['first_name'] ?? '') ?>" required></label>
                        <label class="field">Last name
                            <input type="text" name="last_name" value="<?= h($old['last_name'] ?? '') ?>" required></label>
                        <label class="field">Username
                            <input type="text" name="username" value="<?= h($old['username'] ?? '') ?>" placeholder="3-20 characters" maxlength="20" required></label>
                        <label class="field">Phone
                            <input type="tel" name="phone" value="<?= h($old['phone'] ?? '') ?>" maxlength="20"
                                   pattern="\+?[0-9\s.\(\)\-]{10,20}"
                                   title="10 to 15 digits. Spaces, dashes, dots and parentheses are allowed." required></label>
                        <label class="field wide">Email
                            <input type="email" name="email" value="<?= h($old['email'] ?? '') ?>" required></label>
                        <label class="field wide">Confirm email
                            <input type="email" name="confirm_email" value="<?= h($old['confirm_email'] ?? '') ?>" autocomplete="off" required></label>
                        <label class="field">Temporary password
                            <input type="password" name="password" placeholder="8+ characters"
                                   minlength="8" pattern=".*\S.*"
                                   title="At least 8 characters, and not only spaces."
                                   autocomplete="new-password" required>
                            <small class="hint">At least 8 characters.</small></label>
                        <label class="field">Role
                            <select name="role_id" required>
                                <?php foreach($creatableroles as $role): ?>
                                    <option value="<?= (int) $role['role_id'] ?>"
                                        <?= (int) ($old['role_id'] ?? 0) === (int) $role['role_id'] ? 'selected' : '' ?>>
                                        <?= h($role['role_name']) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select></label>
                    </div>

                    <fieldset>
                        <legend>Areas</legend>
                        <?php if (empty($manageableAreas)): ?>
                            <span>You aren't assigned to an area yet, so you can't create accounts.</span>
                        <?php endif; ?>
                        <?php foreach($manageableAreas as $area): ?>
                            <label>
                                <input type="checkbox" name="area_ids[]" value="<?= (int) $area['area_id'] ?>"
                                    <?= in_array((int) $area['area_id'], $old['area_ids'] ?? [], true) ? 'checked' : '' ?>>
                                <?= h($area['area_name']) ?>
                            </label>
                        <?php endforeach; ?>
                    </fieldset>

                    <div class="edit-actions">
                        <button type="submit">Create account</button>
                    </div>
                </form>
            </details>
        </div>
    </div>

    <script>
        // ----- Filtering -----
        const rows    = document.querySelectorAll('.user-row');
        const text    = document.getElementById('filterText');
        const roleSel = document.getElementById('filterRole');
        const areaSel = document.getElementById('filterarea');
        const count   = document.getElementById('filterCount');

        function applyFilters() {
            const q    = text.value.trim().toLowerCase();
            const role = roleSel.value;
            const area = areaSel.value;
            let shown = 0;

            rows.forEach(row => {
                const areas = row.dataset.areas ? row.dataset.areas.split(',') : [];

                const matchesText = q === ''
                    || row.dataset.name.includes(q)
                    || row.dataset.username.includes(q)
                    || row.dataset.email.includes(q);
                const matchesRole = role === '' || row.dataset.role === role;
                const matchesarea = area === '' || areas.includes(area);

                const visible = matchesText && matchesRole && matchesarea;
                row.hidden = !visible;
                if (visible) shown++;
            });

            count.textContent = shown + ' of ' + rows.length + ' users';
        }

        [text, roleSel, areaSel].forEach(el => el.addEventListener('input', applyFilters));
        applyFilters();

        // ----- Password: show the browser's own popup (like 'Please fill out this field') when it's invalid -----
        // An empty box is left alone, so the normal 'Please fill out this field' still appears for required boxes.
        document.querySelectorAll('input[name="password"], input[name="new_password"]').forEach(box => {
            const checkPassword = () => {
                const v = box.value;
                box.setCustomValidity(
                    (v !== '' && (v.length < 8 || v.trim() === ''))
                        ? "Password must be at least 8 characters and can't be only spaces."
                        : '');
            };
            box.addEventListener('input', checkPassword);
            checkPassword();
        });

        // ----- Confirm email: warn right away if the two boxes differ (the server checks again) -----
        document.querySelectorAll('input[name="confirm_email"]').forEach(confirmBox => {
            const emailBox = confirmBox.closest('form').querySelector('input[name="email"]');
            const check = () => confirmBox.setCustomValidity(
                confirmBox.value.toLowerCase() === emailBox.value.toLowerCase() ? '' : "Email addresses don't match.");
            emailBox.addEventListener('input', check);
            confirmBox.addEventListener('input', check);
            check();
        });

        <?php if ($createError !== ''): ?>
        // A failed create keeps the form open: scroll down to it so the message is seen
        document.getElementById('createDetails').scrollIntoView({ behavior: 'smooth', block: 'center' });
        <?php endif; ?>

        // ----- Edit popups -----
        // Open a user's popup
        document.querySelectorAll('[data-open]').forEach(btn => {
            btn.addEventListener('click', () => document.getElementById(btn.dataset.open).showModal());
        });
        // Cancel buttons close the popup they're in
        document.querySelectorAll('dialog [data-close]').forEach(btn => {
            btn.addEventListener('click', () => btn.closest('dialog').close());
        });
        // Clicking the dimmed area outside the popup closes it
        document.querySelectorAll('dialog.edit-dialog').forEach(dlg => {
            dlg.addEventListener('click', e => { if (e.target === dlg) dlg.close(); });
        });
    </script>
</body>

</html>
