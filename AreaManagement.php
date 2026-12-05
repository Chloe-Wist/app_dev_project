<?php
    // Jonathan Smith, Chloe Wist, Hazel Lim, Ethan Janssen
    // 12/01/26
    // Area Management Page

    $title = "Area Management";
    // Connect to database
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

    $stmt = $conn->prepare('SELECT r.Role_Name FROM Users u JOIN Roles r ON r.Role_ID = u.Role_ID WHERE u.User_ID = ?');
    $stmt->bind_param("i", $myId);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    $myRole = $row['Role_Name'] ?? null;
    if($myRole != 'Owner') {
        header('Location: UserDashboard.php');
        exit('Only Owners can access this page.');
    }

    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }


    // ----- Create an Area -----
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {

        if (!hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'] ?? '')) {
            http_response_code(403);
            exit('Invalid request. Please go back and try again.');
        }

        $action = $_POST['action'] ?? '';
        $message = "Unknown Action";
        if($action === 'create_area') {
            $area_name        = trim($_POST['area_name'] ?? '');
            $area_description = trim($_POST['area_description'] ?? '');

            // Checks if an area with the same name already exists
            $stmt = $conn->prepare('SELECT 1 FROM Area WHERE Area_Name = ? LIMIT 1');
            $stmt->bind_param("s", $area_name);
            $stmt->execute();
            $nameTaken = $stmt->get_result()->num_rows > 0;
            $stmt->close();

            if($area_name === '') {
                $message = "Please fill in the Area Name";
            }
            else if(mb_strlen($area_name, 'UTF-8') > 50) {
                $message = "Area Name cannot be more than 50 characters long";
            }
            else if ($nameTaken) {
                $message = "An area with that name already exists.";
            }
            else{

                $stmt = $conn->prepare('INSERT INTO Area (Area_Name, Area_Description) VALUES (?,?)');
                $stmt->bind_param("ss", $area_name, $area_description);
                $stmt->execute();
                $stmt->close();

                $message = "Area Created";
            }
        }
        else if($action === 'edit_area') {
            $areaID           = (int) ($_POST['area_id'] ?? 0);
            $area_name        = trim($_POST['area_name'] ?? '');
            $area_description = trim($_POST['area_description'] ?? '');

            // Checks if area exists
            $stmt = $conn->prepare('SELECT 1 FROM Area WHERE Area_ID = ?');
            $stmt->bind_param("i", $areaID);
            $stmt->execute();
            $exists = $stmt->get_result()->num_rows > 0;
            $stmt->close();

            // Checks if another area is sharing it's name
            $stmt = $conn->prepare('SELECT 1 FROM Area WHERE Area_Name = ? AND Area_ID <> ? LIMIT 1');
            $stmt->bind_param("si", $area_name, $areaID);
            $stmt->execute();
            $nameTaken = $stmt->get_result()->num_rows > 0;
            $stmt->close();

            if(!$exists) {
                $message = "That area doesn't exist";
            }
            else if ($area_name === '') {
                $message = "Please fill in the Area Name";
            }
            elseif (mb_strlen($area_name, 'UTF-8') > 50) {
                $message = "Area Name cannot be more than 50 characters long";
            }
            else if($nameTaken) {
                $message = "An Area with that name already exists";
            }
            else {
                $stmt = $conn->prepare("UPDATE Area SET Area_Name = ?, Area_Description = ? WHERE Area_ID = ?");
                $stmt->bind_param('ssi',$area_name,$area_description,$areaID);
                $stmt->execute();
                $stmt->close();

                $message = "Area Updated.";
            }
        }
        elseif($action === 'delete_area') {
            $areaId = (int) ($_POST['area_id'] ?? 0);
            
            $stmt = $conn->prepare('SELECT 1 FROM Area WHERE Area_ID = ?');
            $stmt->bind_param("i", $areaId);
            $stmt->execute();
            $exists = $stmt->get_result()->num_rows > 0;
            $stmt->close();

            if(!$exists) {
                $message = "That area doesn't exist";
            }
            else {
                try {
                    $conn->begin_transaction();

                    foreach(['User_to_Area', 'Event_to_Area'] as $table) {
                        $stmt = $conn->prepare("DELETE FROM $table WHERE Area_ID = ?");
                        $stmt->bind_param("i",$areaId);
                        $stmt->execute();
                        $stmt->close();
                    }

                    $stmt = $conn->prepare('DELETE FROM Area WHERE Area_ID = ?');
                    $stmt->bind_param('i', $areaId);
                    $stmt->execute();
                    $stmt->close();

                    $conn->commit();

                    $message = "Area deleted.";
                }
                catch (mysqli_sql_exception $e) {
                    $conn->rollback();
                    $message = "Could not delete Area";
                }
            }
        }
        $_SESSION['flash'] = $message;
        header('Location: ' . basename($_SERVER['PHP_SELF']));
        exit;
    }

    $flash = $_SESSION['flash'] ?? null;
    unset($_SESSION['flash']);

        $areas = $conn->query('SELECT a.Area_ID, a.Area_Name, a.Area_Description,
                (SELECT COUNT(*) FROM User_to_Area ua WHERE ua.Area_ID = a.Area_ID)  AS user_count,
                (SELECT COUNT(*) FROM Event_to_Area ea WHERE ea.Area_ID = a.Area_ID) AS event_count
         FROM Area a ORDER BY a.Area_Name'
    )->fetch_all(MYSQLI_ASSOC);
    function h($s) { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); } 
?>
<!DOCTYPE html>
<html>
<head>
    <title>Area Management</title>
    <link rel="stylesheet" href="styles/main.css">
    <link rel="stylesheet" href="styles/usermanagement.css">
</head>
<body>
    <?php include("helpers/header.php"); ?>

    <div class="page-container">
        <?php if ($flash): ?>
            <p class="flash"><?= h($flash) ?></p>
        <?php endif; ?>

        <div class="card user-management">
            <h2>Areas</h2>

            <?php if (empty($areas)): ?>
                <p>No areas yet. Create one below.</p>
            <?php endif; ?>

            <div class="user-list">
                <?php foreach($areas as $area): ?>
                    <?php $aid = (int) $area['Area_ID']; ?>
                    <div class="user-row">
                        <span class="name">
                            <?= h($area['Area_Name']) ?>
                            <small><?= h($area['Area_Description'] ?? '') ?></small>
                        </span>
                        <span><?= (int) $area['user_count'] ?> users · <?= (int) $area['event_count'] ?> events</span>

                        <button type="button" class="btn-edit" data-open="area-<?= $aid ?>">Edit</button>

                        <dialog class="edit-dialog" id="area-<?= $aid ?>">
                            <form method="POST" class="edit-form">
                                <input type="hidden" name="csrf_token" value="<?= h($_SESSION['csrf_token']) ?>">
                                <input type="hidden" name="action"  value="edit_area">
                                <input type="hidden" name="area_id" value="<?= $aid ?>">

                                <h3>Edit <?= h($area['Area_Name']) ?></h3>

                                <div class="edit-grid">
                                    <label class="field wide">Name
                                        <input type="text" name="area_name" value="<?= h($area['Area_Name']) ?>" maxlength="50" required></label>
                                    <label class="field wide">Description
                                        <textarea name="area_description" rows="3"><?= h($area['Area_Description'] ?? '') ?></textarea></label>
                                </div>

                                <div class="edit-actions">
                                    <button type="button" class="btn-secondary" data-close>Cancel</button>
                                    <button type="submit">Save changes</button>
                                </div>
                            </form>

                            <!-- Separate form: forms can't be nested -->
                            <form method="POST" class="delete-zone"
                                  onsubmit="return confirm('Delete this area? <?= (int) $area['user_count'] ?> user(s) and <?= (int) $area['event_count'] ?> event(s) will be unassigned from it.');">
                                <input type="hidden" name="csrf_token" value="<?= h($_SESSION['csrf_token']) ?>">
                                <input type="hidden" name="action"  value="delete_area">
                                <input type="hidden" name="area_id" value="<?= $aid ?>">
                                <span>Permanently remove this area.</span>
                                <button type="submit">Delete area</button>
                            </form>
                        </dialog>
                    </div>
                <?php endforeach; ?>
            </div>

            <details>
                <summary>Create Area</summary>
                <form method="POST" class="edit-dialog create-form">
                    <input type="hidden" name="csrf_token" value="<?= h($_SESSION['csrf_token']) ?>">
                    <input type="hidden" name="action" value="create_area">

                    <div class="edit-grid">
                        <label class="field wide">Name
                            <input type="text" name="area_name" maxlength="50" required></label>
                        <label class="field wide">Description
                            <textarea name="area_description" rows="3"></textarea></label>
                    </div>

                    <div class="edit-actions">
                        <button type="submit">Create area</button>
                    </div>
                </form>
            </details>
        </div>
    </div>

    <script>
        // Open an area's popup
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