<?php

/** Chloe Wist, Hazel Lim, Jonathan Smith, Ethan Janssen
 *
 * This file displays the details of a selected event
 * and allows users to view and edit their RSVP status.
 *
 * TODO: Integrate notifications to event overseer when RSVP changes to No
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

// Gets the logged-in user's ID
$user_id = $_SESSION["user_id"];

// Gets the selected event's ID from the URL
$event_id = $_GET["event_id"] ?? null;

// Redirects to Events.php if the event ID is missing or invalid
if (!filter_var($event_id, FILTER_VALIDATE_INT) || $event_id <= 0) {
    header("Location: Events.php");
    exit();
}

// Gets the selected event, its location, and the user's RSVP status
$sql = "SELECT event_details.*, location.*, event_signup.status,
            TIMESTAMP(event_details.event_date, event_details.end_time) < NOW() AS is_past
        FROM event_details
        JOIN location
            ON event_details.location_id = location.location_id
        LEFT JOIN event_signup
            ON event_details.event_id = event_signup.event_id
            AND event_signup.user_id = ?
        WHERE event_details.event_id = ?";

// Executes the query
$stmt = $conn->prepare($sql);
$stmt->bind_param("ii", $user_id, $event_id);
$stmt->execute();
$result = $stmt->get_result();

// Redirects to Events.php if the event does not exist
if ($result->num_rows === 0) {
    header("Location: Events.php");
    exit();
}

// Retrieves the selected event
$event = $result->fetch_assoc();

// Formats the event date and times
$event_date = date("l, F j, Y", strtotime($event["event_date"]));
$start_time = date("g:i A", strtotime($event["start_time"]));
$end_time = date("g:i A", strtotime($event["end_time"]));

// Determines whether the event has already ended
$is_past = (bool) $event["is_past"];

// Constructs the full event address
$address = $event["address"] . ", " . $event["city"] . ", "
           . $event["state"] . " " . $event["zip_code"];

// Constructs a Google search URL for the event address
$address_url = "https://www.google.com/search?q=" . urlencode($address);

// Gets the user's current RSVP status
$status = $event["status"] ?? "No Reply";

// Gets the users who have signed up for the event
$sql = "SELECT users.first_name, users.last_name
        FROM event_signup
        JOIN users
            ON event_signup.user_id = users.user_id
        WHERE event_signup.event_id = ?
            AND event_signup.status = 'Yes'
        ORDER BY users.first_name, users.last_name";

$stmt = $conn->prepare($sql);
$stmt->bind_param("i", $event_id);
$stmt->execute();

$attendees = $stmt->get_result();
$attendee_count = $attendees->num_rows;

$stmt->close();

// Handles RSVP submissions
if ($_SERVER["REQUEST_METHOD"] === "POST") {

    // Validates the submitted CSRF token
    validate_csrf_token($_POST["csrf_token"] ?? "");

    // Prevents RSVP changes for past events
    if ($is_past) {
        http_response_code(403);
        exit("RSVPs cannot be changed for past events.");
    }

    // Gets and validates the submitted RSVP status
    $new_status = $_POST["status"] ?? "";
    $valid_statuses = ["Yes", "Maybe", "No"];

    if (!in_array($new_status, $valid_statuses, true)) {
        http_response_code(400);
        exit("Invalid RSVP status.");
    }

    // Inserts or updates the user's RSVP
    $sql = "INSERT INTO event_signup (event_id, user_id, status)
            VALUES (?, ?, ?)
            ON DUPLICATE KEY UPDATE status = VALUES(status)";

    $stmt = $conn->prepare($sql);
    $stmt->bind_param("iis", $event_id, $user_id, $new_status);
    $stmt->execute();

    // Redirects back to the event page to display the updated RSVP
    header("Location: Event.php?event_id=" . $event_id);
    exit();
}

?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Event Details</title>
    <link rel="stylesheet" href="styles/main.css">
    <link rel="stylesheet" href="styles/event.css">
</head>

<body>
    <?php
    // Displays the shared dashboard header
    $title = "Event Details";
    include "helpers/header.php";
    ?>

    <div class="page">
        <main>
            <a href="Events.php" class="back-link">Back to Events</a>

            <h1 class="event-title">
                <?php echo htmlspecialchars($event["event_name"]); ?>
            </h1>

                <section class="event-response">
                    <?php if (!$is_past) { ?>
                        <p>Are you going?</p>

                        <form method="POST">
                            <input type="hidden" name="csrf_token"
                                value="<?php echo htmlspecialchars(get_csrf_token()); ?>">

                            <button type="submit" name="status" value="Yes"
                                class="<?php echo ($status === 'Yes') ? 'selected' : ''; ?>">
                                Yes
                            </button>

                            <button type="submit" name="status" value="Maybe"
                                class="<?php echo ($status === 'Maybe') ? 'selected' : ''; ?>">
                                Maybe
                            </button>

                            <button type="submit" name="status" value="No"
                                class="<?php echo ($status === 'No') ? 'selected' : ''; ?>">
                                No
                            </button>
                        </form>
                    <?php } else { ?>
                        <p>
                            <strong>Response:</strong>
                            <?php echo htmlspecialchars($status); ?>
                        </p>

                        <p>This event has ended. RSVPs can no longer be changed.</p>
                    <?php } ?>
                </section>

            <section class="event-details">

                <p>
                    <strong>Date:</strong>
                    <?php echo $event_date; ?>
                </p>

                <p>
                    <strong>Time:</strong>
                    <?php echo $start_time . " - " . $end_time; ?>
                </p>

                <p>
                    <strong>Location:</strong>
                    <a href="<?php echo htmlspecialchars($address_url); ?>"
                        target="_blank" rel="noopener noreferrer">
                         <?php echo htmlspecialchars($address); ?>
                    </a>
                </p>

                <?php if (!empty($event["client_name"])) { ?>
                    <p>
                        <strong>Client:</strong>
                        <?php echo htmlspecialchars($event["client_name"]); ?>
                    </p>
                <?php } ?>

                <p>
                    <strong>Attendees:</strong>
                    <?php echo $attendee_count; ?>
                    <button type="button" class="view-attendees" id="view-attendees">
                        View attendees
                    </button>
                </p>

                <h2>Description</h2>
                <p>
                    <?php echo htmlspecialchars($event["event_description"]); ?>
                </p>
            </section>

            <dialog id="attendees-dialog">
                <h2>Attendees (<?php echo $attendee_count; ?>)</h2>

                <?php if ($attendee_count === 0) { ?>
                    <p>No one has signed up yet.</p>
                <?php } else { ?>
                    <ul>
                        <?php while ($attendee = $attendees->fetch_assoc()) { ?>
                            <li>
                                <?php echo htmlspecialchars(
                                    $attendee["first_name"] . " " . $attendee["last_name"]
                                ); ?>
                            </li>
                        <?php } ?>
                    </ul>
                <?php } ?>

                <button type="button" id="close-attendees">Close</button>
            </dialog>
        </main>
    </div>

<script>
    const attendeesDialog = document.getElementById("attendees-dialog");
    const viewAttendees = document.getElementById("view-attendees");
    const closeAttendees = document.getElementById("close-attendees");

    // Opens the attendees popup
    viewAttendees.addEventListener("click", function() {
        attendeesDialog.showModal();
    });

    // Closes the attendees popup
    closeAttendees.addEventListener("click", function() {
        attendeesDialog.close();
    });
</script>

</body>
</html>