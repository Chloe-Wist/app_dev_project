<?php
// Ensure session is started
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
// Require login
if (!isset($_SESSION['user_id'])) {
    header('Location: loginPage.php');
    exit;
}

require_once "helpers/config.php";
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
$user_id = (int) $_SESSION['user_id'];

function user_can_manage(mysqli $conn, int $user_id): bool {
    $stmt = $conn->prepare(
        "SELECT 1 FROM Users u
         JOIN Roles r ON r.Role_ID = u.Role_ID
         WHERE u.User_ID = ? AND r.Role_Name IN ('Owner', 'Admin')"
    );
    $stmt->bind_param("i", $user_id);
    $stmt->execute();
    $ok = $stmt->get_result()->num_rows > 0;
    $stmt->close();
    return $ok;
}

function simulation_exists(mysqli $conn, int $simulation_id): bool {
    $stmt = $conn->prepare("SELECT 1 FROM Simulation WHERE Simulation_ID = ?");
    $stmt->bind_param("i", $simulation_id);
    $stmt->execute();
    $ok = $stmt->get_result()->num_rows > 0;
    $stmt->close();
    return $ok;
}

function first_version_id(mysqli $conn, int $simulation_id): ?int {
    $stmt = $conn->prepare("SELECT MIN(Version_ID) AS v FROM Version WHERE Simulation_ID = ?");
    $stmt->bind_param("i", $simulation_id);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    return $row && $row['v'] !== null ? (int) $row['v'] : null;
}

if (!user_can_manage($conn, $user_id)) {
    http_response_code(403);
    exit('You do not have permission to manage simulations.');
}

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

if ($_SERVER['REQUEST_METHOD'] === 'POST'
    && !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'] ?? '')) {
    http_response_code(403);
    exit('Invalid request. Please go back and try again.');
}

$action_error = "";

if (isset($_POST['create_story'])) {
    $industry_id = (int) ($_POST['industry_id'] ?? 0);
    try {
        $conn->begin_transaction();

        $stmt = $conn->prepare("INSERT INTO Simulation (Industry_ID) VALUES (?)");
        $stmt->bind_param("i", $industry_id);
        $stmt->execute();
        $new_simulation_id = $conn->insert_id;
        $stmt->close();

        $stmt = $conn->prepare(
            "INSERT INTO Version (Simulation_ID, Is_Published, Version_Language) VALUES (?, 'Unpublished', 'English')"
        );
        $stmt->bind_param("i", $new_simulation_id);
        $stmt->execute();
        $new_version_id = $conn->insert_id;
        $stmt->close();

        $stmt = $conn->prepare(
            "INSERT INTO Pages (Version_ID, Page_Name, page_type) VALUES (?, 'Start', 'Start')"
        );
        $stmt->bind_param("i", $new_version_id);
        $stmt->execute();
        $stmt->close();

        $conn->commit();
        header("Location: SimulationEditor.php?version_id=" . $new_version_id);
        exit;
    } catch (Exception $e) {
        $conn->rollback();
        $action_error = "Failed to create simulation. Choose an industry that doesn't have one yet.";
    }
}

if (isset($_POST['play_story'])) {
    $vid = first_version_id($conn, (int) $_POST['play_story']);
    if ($vid !== null) {
        header("Location: SimulationPage.php?version_id=" . $vid);
        exit;
    }
    $action_error = "That simulation has no version to play.";
}

if (isset($_POST['edit_story'])) {
    $vid = first_version_id($conn, (int) $_POST['edit_story']);
    if ($vid !== null) {
        header("Location: SimulationEditor.php?version_id=" . $vid);
        exit;
    }
    $action_error = "That simulation has no version to edit.";
}

// Variable Declaration
$story_list = [];
    // This array holds the ID of all the stories the user has.
    // The name and public variables are changeable in this interface.

// Currently, for each story in the list, the program will create a set of buttons.
// One button to play the story,
// One button to edit the story,
// And one button to toggle the public/private state of the story.

// The id will be displayed for each story so that people can share each other's ID's for public story searching.


// Additionally, there is a New Story button. When pressed, it takes you straight to the editor. (With a new story added to the database.)

?>

<!DOCTYPE html>
<html lang="en">
    <head>
        <meta charset="UTF-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0">
        <title>User Stories</title>
                <link rel="stylesheet" href="styles/navbar.css">
                <link rel="stylesheet" href="styles/main.css">
                <link rel="stylesheet" href="styles/simulationManagement.css">
    </head>
    <body>

    <?php 
    $title = "Simulation Management";
    include("helpers/header.php");
    ?>

        <div class="page-container">
            <div class="row">
                <a class="btn btn-blue fixed-top-left" href="UserDashboard.php">Back</a>
            </div>

<?php
// Updates the story information
    if (isset($_POST['save_edits']) && isset($_POST['story_id'])) {
        foreach ($_POST['story_id'] as $i => $raw_id) {
            $id = (int) $raw_id;
            $published = isset($_POST['public'][$i]) ? 'Published' : 'Unpublished';

        try {
            $conn->begin_transaction();

            // $stmt = $conn->prepare("UPDATE Simulation SET Simulation_Description = ? WHERE Simulation_ID = ?");
            
            $stmt = $conn->prepare("UPDATE Version SET Is_Published = ? WHERE Simulation_ID = ?");
            $stmt->bind_param("si", $published, $id);
            $stmt->execute();
            $stmt->close();

            $conn->commit();
            echo "<p class='success'>Simulation " . ((int) $i + 1) . " Updated</p>";
            } catch (Exception $e) {
                $conn->rollback();
                echo "<p class='fail'>Story " . ((int) $i + 1) . " Failed to Update</p>";
            }
        }
    }

    if ($action_error !== "") {
        echo "<p class='fail'>" . htmlspecialchars($action_error) . "</p>";
    }

    // Delete Story
    if(isset($_POST['delete_story_start'])) {
        $id = (int) $_POST['delete_story_start'];
        $stmt = $conn->prepare(
            "SELECT s.Simulation_Description, i.Industry_Name
            FROM Simulation s
            JOIN Industry i ON i.Industry_ID = s.Industry_ID
            WHERE s.Simulation_ID = ?"
        );
        $stmt->bind_param("i", $id);
        $stmt->execute();
        $result = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        $stmt = $conn->prepare(
            "SELECT s.Session_ID, s.Session_Name
             FROM Simulation_to_Session sts
             JOIN Sessions s ON s.Session_ID = sts.Session_ID
             WHERE sts.Simulation_ID = ?
             ORDER BY s.Session_Name"
        );
        $stmt->bind_param("i", $id);
        $stmt->execute();
        $linked_sessions = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();

        if ($linked_sessions) {
            ?>
            <dialog id="inUseDialog"
                    style="max-width:480px;background:#fff;color:#111;border:2px solid #333;border-radius:8px;padding:20px;">
                <h3 style="margin-top:0;">This simulation can't be deleted</h3>
                <p>It is hosted by <?= count($linked_sessions) ?> session(s). Delete those sessions or switch them to another simulation first.</p>
                <?php foreach ($linked_sessions as $ls): ?>
                    <p style="display:flex;justify-content:space-between;align-items:center;gap:12px;">
                        <span><?= htmlspecialchars($ls['Session_Name']) ?></span>
                        <a class="btn btn-blue" href="SessionManagement.php?session_id=<?= (int) $ls['Session_ID'] ?>">See session</a>
                    </p>
                <?php endforeach; ?>
                <button type="button" class="btn" onclick="this.closest('dialog').close()">Close</button>
            </dialog>
            <script>document.getElementById('inUseDialog').showModal();</script>
            <?php
        } elseif ($result) {
        ?>
        <div class="card">
        <form method="POST" action="SimulationManagement.php">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token']) ?>">
            <p class='warning'>Are you sure you want to delete this story? 
                Deleted stories cannot be recovered.<br>
                Story ID: <?=$id?><br>
                Simulation: <?= htmlspecialchars($result['Industry_Name']) ?><br>
                </p>
            <input type="radio" name="delete_story" value="<?=$id?>">
            Yes, delete this story.<br>
            <input type="radio" name="delete_story" value="cancel" checked>
            No, do not delete this story.<br>
            <input type="submit" class="btn btn-red" value="Confirm">
        </form>
        </div>
        <?php }
    }

    if (isset($_POST['delete_story'])) {
        $story_id = $_POST['delete_story'];

        if ($story_id !== 'cancel') {
            $story_id = (int) $story_id;

            $stmt = $conn->prepare("SELECT COUNT(*) AS n FROM Simulation_to_Session WHERE Simulation_ID = ?");
            $stmt->bind_param("i", $story_id);
            $stmt->execute();
            $in_use = (int) $stmt->get_result()->fetch_assoc()['n'];
            $stmt->close();

            if (!simulation_exists($conn, $story_id)) {
                echo "<p class='fail'>Failed to Delete Story</p>";
            } elseif ($in_use > 0) {
                echo "<p class='fail'>This simulation is hosted by $in_use session(s). Delete those sessions or switch them to another simulation first.</p>";
            } else {
                try {
                    $conn->begin_transaction();
                    $pages = "SELECT p.Page_ID FROM Pages p
                        JOIN Version v ON v.Version_ID = p.Version_ID
                        WHERE v.Simulation_ID = ?";
                    $statements = [
                        "DELETE FROM Choice WHERE Page_ID IN ($pages)",
                        "DELETE FROM Choice WHERE Next_Page_ID IN ($pages)",
                        "DELETE FROM Page_Content WHERE Page_ID IN ($pages)",
                        "DELETE FROM Pages WHERE Version_ID IN (SELECT Version_ID FROM Version WHERE Simulation_ID = ?)",
                        "DELETE FROM Version WHERE Simulation_ID = ?",
                        "DELETE FROM Simulation WHERE Simulation_ID = ?"
                    ];
                    foreach ($statements as $sql) {
                        $stmt = $conn->prepare($sql);
                        $stmt->bind_param("i", $story_id);
                        $stmt->execute();
                        $stmt->close();
                    }
                    $conn->commit();
                    echo "<p class='success'>Story Deleted</p>";
                } catch (Exception $e) {
                    $conn->rollback();
                    echo "<p class='fail'>Failed to Delete Story</p>";
                }
            }
        } else {
            echo "<p class='warning'>Deletion Canceled</p>";
        }
    }
    

    $stmt = $conn->prepare(
        "SELECT s.Simulation_ID AS id,
                (SELECT p.Page_Name
                   FROM Pages p
                   JOIN Version v ON v.Version_ID = p.Version_ID
                  WHERE v.Simulation_ID = s.Simulation_ID
                    AND p.page_type = 'Start'
                  ORDER BY v.Version_ID
                  LIMIT 1) AS story_title,
                i.Industry_Name,
                EXISTS (SELECT 1 FROM Version v
                        WHERE v.Simulation_ID = s.Simulation_ID
                          AND v.Is_Published = 'Published') AS public
         FROM Simulation s
         JOIN Industry i ON i.Industry_ID = s.Industry_ID
         ORDER BY s.Simulation_ID"
    );
    $stmt->execute();
    $story_list = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();

    // Industries that don't have a simulation yet (for the Create dropdown)
    $industry_options = $conn->query(
        "SELECT i.Industry_ID, i.Industry_Name
         FROM Industry i
         LEFT JOIN Simulation s ON s.Industry_ID = i.Industry_ID
         WHERE s.Simulation_ID IS NULL
         ORDER BY i.Industry_Name"
    )->fetch_all(MYSQLI_ASSOC);
    ?>

    <!--List of Stories User has Created-->
    <div class="card"><h2 style="margin:0;color:#fff;">Your Stories</h2></div>

    <form id="user_stories_form" method="POST" action="SimulationManagement.php">
    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token']) ?>">
    <button type="submit" name="save_edits" value="1" tabindex="-1" aria-hidden="true"
            style="position:absolute;left:-9999px;">Save Edits</button>

    <?php
        foreach ($story_list as $i => $story):
    ?>

    <div class="card">
        <!--Story ID-->
            <p> Story ID: <?php echo $story["id"]; ?> </p>
            <input type="hidden" name="story_id[<?php echo $i; ?>]" value="<?=$story["id"]?>">
            <p> Industry: <?php echo htmlspecialchars($story["Industry_Name"]); ?> </p>
            <!--Story Title-->
            <p> Story Title:
                <span class="story-title-display"><?php echo htmlspecialchars($story["story_title"] ?? "Untitled"); ?></span>
            </p>

        <!--Public vs Private Setting-->
                Public:
                <!-- Rounded switch -->
                <label class="switch">
                    <input type="checkbox" name="public[<?php echo $i; ?>]" 
                        <?php echo ($story["public"] ? 'checked' : ''); ?>>
                    <span class="slider_round"></span>
                </label>
                <!-- https://www.w3schools.com/howto/howto_css_switch.asp -->
                 <br>
                <button class="btn btn-red" type="submit" name="delete_story_start" value="<?=$story["id"]?>"> Delete Story </button>
                <br>
                
                <button class="btn" type="submit" name="play_story" value="<?php echo $story["id"]; ?>"> Play Story </button>
                <button class="btn" type="submit" name="edit_story" value="<?php echo $story["id"]; ?>"> Edit Story </button>

        
    </div>

    <?php endforeach; ?>
    <br>
    <?php if ($industry_options): ?>
        <label for="industry_id">Industry:</label>
        <select name="industry_id" id="industry_id">
            <?php foreach ($industry_options as $opt): ?>
                <option value="<?= (int) $opt['Industry_ID'] ?>">
                    <?= htmlspecialchars($opt['Industry_Name']) ?>
                </option>
            <?php endforeach; ?>
        </select>
        <button class="btn" type="submit" name="create_story"> Create Simulation </button>
    <?php else: ?>
        <p>Every industry already has a simulation, or no industries exist yet.</p>
    <?php endif; ?>


    </form>
    </div>

    <!-- Floating action button bottom-right: Save only -->
    <div class="fab-container">
        <button class="btn btn-green" type="submit" name="save_edits" form="user_stories_form">Save Edits</button>
    </div>

    <!-- php include("helpers/footer.php"); -->
    </body>

</html>
