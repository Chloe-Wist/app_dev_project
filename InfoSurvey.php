<?php

/** Chloe Wist, Hazel Lim, Jonathan Smith, Ethan Janssen
 * 
 * This file will create the info survey page for the viewer-facing simulation
 * that allows users to enter details about themselves before entering the simulation.
 * 
 * TODO: Add instructions for the simulation
 * TODO: Prevent duplicate analytics records from repeated survey submissions
*/

// Starts a PHP session
session_start();

// Connects to database
require_once "helpers/config.php";

// Includes CSRF token functions
require_once "helpers/csrf.php";

// Redirects viewer if they did not enter through a valid session
if (!isset($_SESSION["session_id"])) {
    header("Location: SimulationLanding.php");
    exit();
}

// Checks whether the viewer's session is still active
$sessions = $conn->prepare(
    "SELECT session_id
     FROM sessions
     WHERE session_id = ?
        AND start_date_time <= NOW()
        AND (end_date_time IS NULL OR end_date_time >= NOW())"
);

$sessions->bind_param("i", $_SESSION["session_id"]);
$sessions->execute();

$sessionResults = $sessions->get_result();
$sessions->close();

// Redirects viewer if the session is no longer active
if ($sessionResults->num_rows == 0) {
    unset($_SESSION["session_id"]);
    unset($_SESSION["version_id"]);

    header("Location: SimulationLanding.php");
    exit();
}

$message = "";

// Processes the viewer's information when the form is submitted
if ($_SERVER["REQUEST_METHOD"] == "POST") {

    // Validates the submitted CSRF token
    validate_csrf_token($_POST["csrf_token"] ?? "");

    $firstName = trim($_POST["first_name"]);
    $lastName = trim($_POST["last_name"]);
    $email = trim($_POST["email"]);
    $jobTitle = trim($_POST["job_title"]);
    $industryID = $_POST["industry_id"];
    $language = $_POST["language"];

    // Finds the published version matching the selected industry and language
    $versions = $conn->prepare(
        "SELECT version.version_id
        FROM version
        JOIN simulation
            ON version.simulation_id = simulation.simulation_id
        JOIN simulation_to_session
            ON simulation.simulation_id = simulation_to_session.simulation_id
        WHERE simulation_to_session.session_id = ?
            AND simulation.industry_id = ?
            AND version.version_language = ?
            AND version.is_published = 'Published'"
    );

    $versions->bind_param(
        "iis",
        $_SESSION["session_id"],
        $industryID,
        $language
    );

    $versions->execute();

    $versionResults = $versions->get_result();

    if ($versionResults->num_rows == 0) {
        $message = "Unable to find a matching simulation.";
    } else {
        $version = $versionResults->fetch_assoc();
        // Stores the version ID for use in SimulationPage.php
        $_SESSION["version_id"] = $version["version_id"];

        // Saves the viewer's information to database
        $analytics = $conn->prepare(
            "INSERT INTO analytics
                (session_id, first_name, last_name, email, job_title, industry_id)
            VALUES (?, ?, ?, ?, ?, ?)"
        );

        $analytics->bind_param(
            "issssi",
            $_SESSION["session_id"],
            $firstName,
            $lastName,
            $email,
            $jobTitle,
            $industryID
        );

        $analytics->execute();
        
        header("Location: SimulationPage.php");
        exit();
    }
}

// Gets the industries available for simulations allowed in this session
$industries = $conn->prepare(
    "SELECT DISTINCT industry.industry_id, industry.industry_name
     FROM industry
     JOIN simulation
        ON industry.industry_id = simulation.industry_id
     JOIN simulation_to_session
        ON simulation.simulation_id = simulation_to_session.simulation_id
     WHERE simulation_to_session.session_id = ?
     ORDER BY industry.industry_name"
);

$industries->bind_param("i", $_SESSION["session_id"]);
$industries->execute();

$industryResults = $industries->get_result();

// Gets the published languages available for simulations allowed in this session
$languages = $conn->prepare(
    "SELECT DISTINCT simulation.industry_id, version.version_language
     FROM version
     JOIN simulation
        ON version.simulation_id = simulation.simulation_id
     JOIN simulation_to_session
        ON simulation.simulation_id = simulation_to_session.simulation_id
     WHERE simulation_to_session.session_id = ?
        AND version.is_published = 'Published'
     ORDER BY version.version_language"
);

$languages->bind_param("i", $_SESSION["session_id"]);
$languages->execute();

$languageResults = $languages->get_result();

?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Viewer Information</title>
    <link rel="stylesheet" href="styles/main.css">
</head>

<body>
    <div class="page">
        <div class="form">
            <!-- TODO: Replace with simulation instructions provided by client -->
            <h1>Simulation Instructions</h1>
            
            <p>
                Please enter your information below and select the appropriate
                industry and language to continue to the simulation.
            </p>

            <?php if (!empty($message)): ?>
                <div class="error">
                    <?php echo htmlspecialchars($message); ?>
                </div>
            <?php endif; ?>

            <form method="POST" action="InfoSurvey.php">

                <input type="hidden" name="csrf_token"
                    value="<?php echo htmlspecialchars(get_csrf_token()); ?>">

                <label for="first-name">First Name</label>
                <input
                    type="text"
                    id="first-name"
                    name="first_name"
                    required
                >

                <label for="last-name">Last Name</label>
                <input
                    type="text"
                    id="last-name"
                    name="last_name"
                    required
                >

                <label for="email">Email</label>
                <input
                    type="email"
                    id="email"
                    name="email"
                    required
                >

                <label for="industry">Industry</label>
                <select id="industry" name="industry_id" required>
                    <option value="">Select an industry</option>

                    <?php while ($industry = $industryResults->fetch_assoc()): ?>
                        <option value="<?php echo $industry["industry_id"]; ?>">
                            <?php echo htmlspecialchars($industry["industry_name"]); ?>
                        </option>
                    <?php endwhile; ?>

                </select>

                <label for="job-title">Job Title</label>
                <input
                    type="text"
                    id="job-title"
                    name="job_title"
                    required
                >

                <label for="language">Language</label>
                <select id="language" name="language" required>
                    <option value="">Select a language</option>

                    <?php while ($language = $languageResults->fetch_assoc()): ?>
                        <option
                            value="<?php echo htmlspecialchars($language["version_language"]); ?>"
                            data-industry="<?php echo $language["industry_id"]; ?>"
                            hidden
                        >
                            <?php echo htmlspecialchars($language["version_language"]); ?>
                        </option>
                    <?php endwhile; ?>

                </select>

                <button class="button-primary" type="submit">
                    Continue
                </button>

            </form>
        </div>
    </div>

    <script>
        const industrySelect = document.getElementById("industry");
        const languageSelect = document.getElementById("language");

        // Filters the language options based on the selected industry
        industrySelect.addEventListener("change", function() {
            const selectedIndustry = industrySelect.value;

            // Resets the language when the industry changes
            languageSelect.value = "";

            for (const option of languageSelect.options) {
                if (option.value === "") {
                    continue;
                }

                if (option.dataset.industry === selectedIndustry) {
                    option.hidden = false;
                } else {
                    option.hidden = true;
                }
            }
        });
    </script>
</body>
</html>