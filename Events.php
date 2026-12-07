<?php

/** Chloe Wist, Hazel Lim, Jonathan Smith, Ethan Janssen
 *
 * This file will create the events page that allows users
 * to browse events and view and edit their RSVP statuses.
 */

// Connects to database
require_once "helpers/config.php";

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

// Gets the selected event tab from the URL
$tab = $_GET["tab"] ?? "invited";

// Defines the available event tabs
$valid_tabs = ["invited", "signedup", "yourareas", "all", "past"];

// Defaults to Invited if the selected tab is invalid
if (!in_array($tab, $valid_tabs)) {
    $tab = "invited";
}

if ($tab === "invited") {
    // Gets events that the logged-in user has been invited to
    $sql = "SELECT event_details.*, location.*, event_signup.status
            FROM event_details
            JOIN location
                ON event_details.location_id = location.location_id
            JOIN event_signup
                ON event_details.event_id = event_signup.event_id
            WHERE event_signup.user_id = ?
                AND event_signup.is_invited = TRUE
                AND TIMESTAMP(event_details.event_date, event_details.end_time) >= NOW()
            ORDER BY event_details.event_date ASC, event_details.start_time ASC";
} elseif ($tab === "signedup") {
    // Gets upcoming events the user has signed up for
    $sql = "SELECT event_details.*, location.*, event_signup.status
            FROM event_details
            JOIN location
                ON event_details.location_id = location.location_id
            JOIN event_signup
                ON event_details.event_id = event_signup.event_id
            WHERE event_signup.user_id = ?
                AND event_signup.status IN ('Yes', 'Maybe')
                AND TIMESTAMP(event_details.event_date, event_details.end_time) >= NOW()
            ORDER BY event_details.event_date ASC, event_details.start_time ASC";
} elseif ($tab === "yourareas") {
    // Gets upcoming events assigned to the user's areas
    $sql = "SELECT DISTINCT event_details.*, location.*, event_signup.status,
                (SELECT GROUP_CONCAT(area.area_name ORDER BY area.area_name SEPARATOR ', ')
                FROM event_to_area
                JOIN area
                    ON event_to_area.area_id = area.area_id
                WHERE event_to_area.event_id = event_details.event_id) AS area_names
            FROM event_details
            JOIN location
                ON event_details.location_id = location.location_id
            LEFT JOIN event_signup
                ON event_details.event_id = event_signup.event_id
                AND event_signup.user_id = ?
            JOIN event_to_area
                ON event_details.event_id = event_to_area.event_id
            JOIN user_to_area
                ON event_to_area.area_id = user_to_area.area_id
            WHERE user_to_area.user_id = ?
                AND TIMESTAMP(event_details.event_date, event_details.end_time) >= NOW()
            ORDER BY event_details.event_date ASC, event_details.start_time ASC";
} elseif ($tab === "all") {
    // Gets all upcoming events
    $sql = "SELECT event_details.*, location.*, event_signup.status,
                (SELECT GROUP_CONCAT(area.area_name ORDER BY area.area_name SEPARATOR ', ')
                FROM event_to_area
                JOIN area
                    ON event_to_area.area_id = area.area_id
                WHERE event_to_area.event_id = event_details.event_id) AS area_names
            FROM event_details
            JOIN location
                ON event_details.location_id = location.location_id
            LEFT JOIN event_signup
                ON event_details.event_id = event_signup.event_id
                AND event_signup.user_id = ?
            WHERE TIMESTAMP(event_details.event_date, event_details.end_time) >= NOW()
            ORDER BY event_details.event_date ASC, event_details.start_time ASC";
} elseif ($tab === "past") {
    // Gets all events that have already ended
    $sql = "SELECT event_details.*, location.*, event_signup.status
            FROM event_details
            JOIN location
                ON event_details.location_id = location.location_id
            LEFT JOIN event_signup
                ON event_details.event_id = event_signup.event_id
                AND event_signup.user_id = ?
            WHERE TIMESTAMP(event_details.event_date, event_details.end_time) < NOW()
            ORDER BY event_details.event_date DESC, event_details.start_time DESC";
}

// Executes the query for the selected tab
$stmt = $conn->prepare($sql);
if ($tab === "yourareas") {
    $stmt->bind_param("ii", $user_id, $user_id);
} else {
    $stmt->bind_param("i", $user_id);
}
$stmt->execute();
$result = $stmt->get_result();

?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Events</title>
    <link rel="stylesheet" href="styles/main.css">
    <link rel="stylesheet" href="styles/events.css">
</head>

<body>
    <?php
    // Displays the shared dashboard header
    $title = "Events";
    include "helpers/header.php";
    ?>

    <div class="page">
        <main>
            <p>Browse upcoming events and manage your RSVPs.</p>

            <nav class="event-tabs">
                <a href="Events.php?tab=invited"
                class="<?php echo ($tab === 'invited') ? 'active' : ''; ?>">
                    Invited
                </a>

                <a href="Events.php?tab=signedup"
                class="<?php echo ($tab === 'signedup') ? 'active' : ''; ?>">
                    Signed Up
                </a>

                <a href="Events.php?tab=yourareas"
                class="<?php echo ($tab === 'yourareas') ? 'active' : ''; ?>">
                    Your Areas
                </a>

                <a href="Events.php?tab=all"
                class="<?php echo ($tab === 'all') ? 'active' : ''; ?>">
                    All Events
                </a>

                <a href="Events.php?tab=past"
                class="<?php echo ($tab === 'past') ? 'active' : ''; ?>">
                    Past
                </a>
            </nav>

            <section class="event-list">
                <?php
                if ($result->num_rows > 0) {
                    while ($event = $result->fetch_assoc()) {
                        // Formats the event date
                        $month = date("M", strtotime($event["event_date"]));
                        $day = date("d", strtotime($event["event_date"]));
                        $weekday = date("D", strtotime($event["event_date"]));

                        // Formats the event start and end times
                        $start_time = date("g:i A", strtotime($event["start_time"]));
                        $end_time = date("g:i A", strtotime($event["end_time"]));
                        ?>
                        <a class="event-card"
                            href="Event.php?event_id=<?php echo $event["event_id"]; ?>">

                            <div class="event-date">
                                <span class="event-month">
                                    <?php echo $month; ?>
                                </span>

                                <span class="event-day">
                                    <?php echo $day; ?>
                                </span>

                                <span class="event-weekday">
                                    <?php echo $weekday; ?>
                                </span>
                            </div>

                            <div class="event-info">
                                <h2><?php echo htmlspecialchars($event["event_name"]); ?></h2>

                                <p>
                                    <?php echo $start_time; ?>
                                    -
                                    <?php echo $end_time; ?>
                                </p>

                                <p>
                                    <?php echo htmlspecialchars($event["address"]); ?>
                                </p>

                                <?php
                                // Displays the event's areas on the Your Areas and All Events tabs
                                if ($tab === "yourareas" || $tab === "all") {
                                    ?>
                                    <p>
                                        Areas: <?php echo htmlspecialchars($event["area_names"] ?? "None"); ?>
                                    </p>
                                    <?php
                                }
                                ?>
                            </div>

                            <?php
                            // Gets the user's RSVP status
                            $status = $event["status"] ?? "No Reply";
                            ?>

                            <div class="event-rsvp" data-status="<?php echo htmlspecialchars($status); ?>">
                                <?php echo htmlspecialchars($status); ?>
                            </div>

                        </a>
                        <?php
                    }
                } else {
                    echo "<p>No events found.</p>";
                }
                ?>
            </section>
        </main>
    </div>
</body>
</html>