<?php

/** Chloe Wist, Hazel Lim, Jonathan Smith, Ethan Janssen
 * 
 * This file will create the availability page that allows users
 * to enter and manage their weekly availability.
 */

// Connects to database
require_once "helpers/config.php";

// Includes CSRF token functions
require_once "helpers/csrf.php";

// Starts a PHP session if one has not already been started
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Redirects user to login page if they are not logged in
if (!isset($_SESSION["user_id"])) {
    header("Location: login.php");
    exit();
}

$message = "";

// Stores the availability period being edited
$editAvailability = null;

// Gets the selected availability period for editing
if (isset($_GET["edit"])) {
    $availabilityID = $_GET["edit"];

    $availability = $conn->prepare(
        "SELECT availability_id, day, start_time, end_time
         FROM availability
         WHERE availability_id = ?
            AND user_id = ?"
    );

    $availability->bind_param(
        "ii",
        $availabilityID,
        $_SESSION["user_id"]
    );

    $availability->execute();
    $editAvailability = $availability->get_result()->fetch_assoc();
    $availability->close();

    if (!$editAvailability) {
        header("Location: Availability.php");
        exit();
    }
}

// Processes availability changes when a form is submitted
if ($_SERVER["REQUEST_METHOD"] == "POST") {

    // Validates the submitted CSRF token
    validate_csrf_token($_POST["csrf_token"] ?? "");

    $userID = $_SESSION["user_id"];

    // Adds a new availability period
    if ($_POST["action"] == "add") {
        $day = $_POST["day"];
        $startTime = $_POST["start_time"];
        $endTime = $_POST["end_time"];

        if ($endTime <= $startTime) {
            $message = "End time must be later than start time.";
        } else {
            // Checks whether the new availability overlaps an existing period
            $overlap = $conn->prepare(
                "SELECT availability_id
                FROM availability
                WHERE user_id = ?
                    AND day = ?
                    AND start_time < ?
                    AND end_time > ?"
            );

            $overlap->bind_param(
                "isss",
                $userID,
                $day,
                $endTime,
                $startTime
            );

            $overlap->execute();
            $overlapResults = $overlap->get_result();
            $overlap->close();

            if ($overlapResults->num_rows > 0) {
                $message = "This availability overlaps an existing period.";
            } else {
                // Adds the availability period to the database
                $availability = $conn->prepare(
                    "INSERT INTO availability (user_id, day, start_time, end_time)
                    VALUES (?, ?, ?, ?)"
                );

                $availability->bind_param(
                    "isss",
                    $userID,
                    $day,
                    $startTime,
                    $endTime
                );

                $availability->execute();
                $availability->close();

                header("Location: Availability.php");
                exit();
            }
        }
    }

    // Edits an existing availability period
    elseif ($_POST["action"] == "edit") {
        if (!$editAvailability) {
            header("Location: Availability.php");
            exit();
        }

        $availabilityID = $editAvailability["availability_id"];
        $day = $editAvailability["day"];
        $startTime = $_POST["start_time"];
        $endTime = $_POST["end_time"];

        if ($endTime <= $startTime) {
            $message = "End time must be later than start time.";
        } else {
            // Checks whether the edited availability overlaps another period
            $overlap = $conn->prepare(
                "SELECT availability_id
                FROM availability
                WHERE user_id = ?
                    AND day = ?
                    AND start_time < ?
                    AND end_time > ?
                    AND availability_id != ?"
            );

            $overlap->bind_param(
                "isssi",
                $userID,
                $day,
                $endTime,
                $startTime,
                $availabilityID
            );

            $overlap->execute();
            $overlapResults = $overlap->get_result();
            $overlap->close();

            if ($overlapResults->num_rows > 0) {
                $message = "This availability overlaps an existing period.";
            } else {
                // Updates the availability period in the database
                $availability = $conn->prepare(
                    "UPDATE availability
                    SET start_time = ?, end_time = ?
                    WHERE availability_id = ?
                        AND user_id = ?"
                );

                $availability->bind_param(
                    "ssii",
                    $startTime,
                    $endTime,
                    $availabilityID,
                    $userID
                );

                $availability->execute();
                $availability->close();

                header("Location: Availability.php");
                exit();
            }
        }
    }

    // Deletes an availability period
    elseif ($_POST["action"] == "delete") {
        $availabilityID = $_POST["availability_id"];

        $availability = $conn->prepare(
            "DELETE FROM availability
             WHERE availability_id = ?
                AND user_id = ?"
        );

        $availability->bind_param(
            "ii",
            $availabilityID,
            $userID
        );

        $availability->execute();
        $availability->close();

        header("Location: Availability.php");
        exit();
    }
}

// Gets the availability periods for the logged-in user
$availability = $conn->prepare(
    "SELECT availability_id, day, start_time, end_time
     FROM availability
     WHERE user_id = ?
     ORDER BY FIELD(
        day,
        'Monday',
        'Tuesday',
        'Wednesday',
        'Thursday',
        'Friday',
        'Saturday',
        'Sunday'
     ), start_time"
);

$availability->bind_param("i", $_SESSION["user_id"]);
$availability->execute();

$availabilityResults = $availability->get_result();
$availability->close();

?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Availability</title>
    <link rel="stylesheet" href="styles/main.css">
    <link rel="stylesheet" href="styles/availability.css">
</head>

<body>
    <!-- Displays the shared dashboard header -->
    <?php
    $title = "Availability";
    include "helpers/header.php";
    ?>

    <div class="page">

        <main class="availability">
            <h1>
                <?php echo $editAvailability ? "Edit Availability" : "Add Availability"; ?>
            </h1>
            <p>Enter and manage your weekly availability.</p>

            <?php if (!empty($message)): ?>
                <div class="message" role="alert">
                    <?php echo htmlspecialchars($message); ?>
                </div>
            <?php endif; ?>

            <form method="POST"
                action="Availability.php<?php echo $editAvailability ? "?edit=" . $editAvailability["availability_id"] : ""; ?>">
                <input type="hidden" name="csrf_token"
                    value="<?php echo htmlspecialchars(get_csrf_token()); ?>">
                    
                <input type="hidden" name="action"
                    value="<?php echo $editAvailability ? "edit" : "add"; ?>">

                <label for="day">Day</label>
                <?php if ($editAvailability): ?>
                    <input type="text" id="day"
                        value="<?php echo htmlspecialchars($editAvailability["day"]); ?>"
                        disabled>
                <?php else: ?>
                    <select id="day" name="day" required>
                        <option value="">Select a day</option>
                        <option value="Monday">Monday</option>
                        <option value="Tuesday">Tuesday</option>
                        <option value="Wednesday">Wednesday</option>
                        <option value="Thursday">Thursday</option>
                        <option value="Friday">Friday</option>
                        <option value="Saturday">Saturday</option>
                        <option value="Sunday">Sunday</option>
                    </select>
                <?php endif; ?>

                <label for="start_time">Start Time</label>
                <input
                    type="time"
                    id="start_time"
                    name="start_time"
                    value="<?php echo $editAvailability ? date("H:i", strtotime($editAvailability["start_time"])) : ""; ?>"
                    required
                >

                <label for="end_time">End Time</label>
                <input
                    type="time"
                    id="end_time"
                    name="end_time"
                    value="<?php echo $editAvailability ? date("H:i", strtotime($editAvailability["end_time"])) : ""; ?>"
                    required
                >

                <button class="button-primary" type="submit">
                    <?php echo $editAvailability ? "Save Changes" : "Add Availability"; ?>
                </button>

                <?php if ($editAvailability): ?>
                    <a href="Availability.php">Cancel</a>
                <?php endif; ?>
            </form>

            <h2>Your Availability</h2>

            <?php if ($availabilityResults->num_rows == 0): ?>
                <p>No availability has been added yet.</p>
            <?php else: ?>
                <table>
                    <thead>
                        <tr>
                            <th>Day</th>
                            <th>Start Time</th>
                            <th>End Time</th>
                            <th>Action</th>
                        </tr>
                    </thead>

                    <tbody>
                        <?php while ($row = $availabilityResults->fetch_assoc()): ?>
                            <tr>
                                <td><?php echo htmlspecialchars($row["day"]); ?></td>
                                <td>
                                    <?php echo date("g:i A", strtotime($row["start_time"])); ?>
                                </td>
                                <td>
                                    <?php echo date("g:i A", strtotime($row["end_time"])); ?>
                                </td>
                                <td>
                                    <a href="Availability.php?edit=<?php echo $row["availability_id"]; ?>">
                                        Edit
                                    </a>

                                    <form method="POST" action="Availability.php">
                                        <input type="hidden" name="csrf_token"
                                            value="<?php echo htmlspecialchars(get_csrf_token()); ?>">

                                        <input type="hidden" name="action" value="delete">
                                        <input
                                            type="hidden"
                                            name="availability_id"
                                            value="<?php echo $row["availability_id"]; ?>"
                                        >

                                        <button type="submit">
                                            Delete
                                        </button>
                                    </form>
                                </td>
                            </tr>
                        <?php endwhile; ?>
                    </tbody>
                </table>
            <?php endif; ?>

        </main>

    </div>
</body>
</html>