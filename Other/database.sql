-- Document made by Jonathan Smith
-- Comments with ? at start = questions about how something works or changes made from ERD diagram
-- Comments with ! at start = explanation about a choice
-- Comment with ~ at start = Unfinished work
-- (Jonathan) There are some changes here that I have not made to the ERD yet
-- (Hazel) I synchronized this script with the ERD and ERD document on 10/9/2026 5:30PM.

-- Recent Changes(Oct 20th)
-- Location, Event, and Event_Document come before Sessions so it can use the foreign key properly. 
-- Removed Sim and Schedule roles and combined them into Roles table.

CREATE DATABASE IF NOT EXISTS erd;

USE erd;

-- !Merged Sim and schd role into Roles table
CREATE TABLE IF NOT EXISTS roles (
    role_id INT AUTO_INCREMENT PRIMARY KEY,
    role_name VARCHAR(50) NOT NULL,
    role_description TEXT
);

CREATE TABLE IF NOT EXISTS users (
    user_id INT AUTO_INCREMENT PRIMARY KEY,
    role_id INT NOT NULL,
    first_name VARCHAR(50) NOT NULL,
    last_name VARCHAR(50) NOT NULL,
    username VARCHAR(20) NOT NULL UNIQUE,
    email VARCHAR(255) NOT NULL UNIQUE,
    phone_number VARCHAR(10) NOT NULL,
    creation_date DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    password_hash VARCHAR(255) NOT NULL,
    photo VARCHAR(500),
    active_user BOOLEAN DEFAULT TRUE,

    -- Foreign Keys:
    FOREIGN KEY (role_id) REFERENCES roles(role_id)
);

CREATE TABLE IF NOT EXISTS activity_log (
    log_id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT,
    time_stamp DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL,
    -- ?: User_Action can change from varchar to enum if we know what actions will be done
    user_action VARCHAR(50) NOT NULL,

    -- Foreign Keys
    FOREIGN KEY (user_id) REFERENCES users(user_id)
);

CREATE TABLE IF NOT EXISTS access_request (
    request_id INT AUTO_INCREMENT PRIMARY KEY,
    first_name VARCHAR(50) NOT NULL,
    last_name VARCHAR(50) NOT NULL,
    company VARCHAR(100) NOT NULL,
    email VARCHAR(255) NOT NULL,
    reason TEXT
);


CREATE TABLE IF NOT EXISTS location (
    location_id INT AUTO_INCREMENT PRIMARY KEY,
    location_name VARCHAR(255) NOT NULL,
    address VARCHAR(255) NOT NULL,
    city VARCHAR(50) NOT NULL,
    state VARCHAR(50) NOT NULL,
    zip_code VARCHAR(10) NOT NULL
);

CREATE TABLE IF NOT EXISTS event_details (
    event_id INT AUTO_INCREMENT PRIMARY KEY,
    event_name VARCHAR(100) NOT NULL,
    event_description TEXT NOT NULL,
    event_date DATE NOT NULL,
    start_time TIME NOT NULL,
    end_time TIME NOT NULL,
    manager_id INT NOT NULL,
    location_id INT NOT NULL,
    client_name VARCHAR(100),

    -- Foreign Keys
    FOREIGN KEY (manager_id) REFERENCES users(user_id),
    FOREIGN KEY (location_id) REFERENCES location(location_id)
);

CREATE TABLE IF NOT EXISTS event_document (
    document_id INT AUTO_INCREMENT PRIMARY KEY,
    event_id INT NOT NULL,
    document_name VARCHAR(100) NOT NULL,
    document_path VARCHAR(500) NOT NULL,
    upload_date DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,

    -- Foreign Keys
    FOREIGN KEY (event_id) REFERENCES event_details(event_id) ON DELETE CASCADE
);


CREATE TABLE IF NOT EXISTS industry (
    industry_id INT AUTO_INCREMENT PRIMARY KEY,
    industry_name VARCHAR(100) NOT NULL,
    industry_description TEXT
);

CREATE TABLE IF NOT EXISTS sessions (
    session_id INT AUTO_INCREMENT PRIMARY KEY,
    session_name VARCHAR(50) NOT NULL,
    created_by INT NOT NULL,
    passcode VARCHAR(50) NOT NULL UNIQUE,
    start_date_time DATETIME NOT NULL,
    end_date_time DATETIME,
    event_id int, 

    -- Foreign Keys
    FOREIGN KEY (created_by) REFERENCES users(user_id),
    FOREIGN KEY (event_id) REFERENCES event_details(event_id)
);

CREATE TABLE IF NOT EXISTS analytics (
    analytic_id INT AUTO_INCREMENT PRIMARY KEY,
    session_id INT NOT NULL,
    first_name VARCHAR(50) NOT NULL,
    last_name VARCHAR(50) NOT NULL,
    email VARCHAR(255) NOT NULL,
    job_title VARCHAR(50) NOT NULL,
    industry_id INT NOT NULL,

    -- Foreign Keys
    FOREIGN KEY (session_id) REFERENCES sessions(session_id),
    FOREIGN KEY (industry_id) REFERENCES industry(industry_id)
);

CREATE TABLE IF NOT EXISTS simulation (
    simulation_id INT AUTO_INCREMENT PRIMARY KEY,
    simulation_title text,
    simulation_description TEXT,
    creation_date DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    last_edited_date DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    industry_id INT NOT NULL UNIQUE,

    -- Foreign Keys
    FOREIGN KEY (industry_id) REFERENCES industry(industry_id)
);

-- !: Junction table so sessions and simulations can be linked many-to-many
CREATE TABLE IF NOT EXISTS simulation_to_session (
    session_id INT NOT NULL,
    simulation_id INT NOT NULL,
 
    PRIMARY KEY (session_id, simulation_id),
 
    -- Foreign Keys
    FOREIGN KEY (session_id) REFERENCES sessions(session_id),
    FOREIGN KEY (simulation_id) REFERENCES simulation(simulation_id)
);

CREATE TABLE IF NOT EXISTS version (
    version_id INT AUTO_INCREMENT PRIMARY KEY,
    simulation_id INT NOT NULL,
    version_title text,
    is_published ENUM('Published','Unpublished') NOT NULL,
    creation_date DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    last_edited_date DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    version_language VARCHAR(30) NOT NULL,

    -- Foreign Keys
    FOREIGN KEY (simulation_id) REFERENCES simulation(simulation_id)
);

CREATE TABLE IF NOT EXISTS pages (
    page_id INT PRIMARY KEY AUTO_INCREMENT,
    version_id INT NOT NULL,
    page_name VARCHAR(100),
    page_type ENUM('Start', 'End', 'Middle', 'Orphaned') DEFAULT 'Middle',

    -- Foreign Keys
    FOREIGN KEY (version_id) REFERENCES version(version_id)
);

CREATE TABLE IF NOT EXISTS page_content (
    page_content_id INT PRIMARY KEY AUTO_INCREMENT,
    page_id INT NOT NULL,
    -- !: Using JSON instead of BLOB as storing a combination of images, text and videos would cause problems with the database.
    -- This also lets us be able to search for videos, images, etc. in the database by using JSON_EXTRACT() or ->> shortcut
    page_content TEXT, -- Change to JSON later

    -- Foreign Keys
    FOREIGN KEY (page_id) REFERENCES pages(page_id)
);

CREATE TABLE IF NOT EXISTS choice (
    choice_id INT AUTO_INCREMENT PRIMARY KEY,
    page_id INT NOT NULL,
    choice_text TEXT NOT NULL, -- Change to JSON later
    next_page_id INT,

    -- Foreign Keys
    FOREIGN KEY (next_page_id) REFERENCES pages(page_id),
    FOREIGN KEY (page_id) REFERENCES pages(page_id)
);

CREATE TABLE IF NOT EXISTS area (
    area_id INT AUTO_INCREMENT PRIMARY KEY,
    area_name VARCHAR(50) NOT NULL,
    area_description TEXT
);

CREATE TABLE IF NOT EXISTS user_to_area (
    user_id INT NOT NULL,
    area_id INT NOT NULL,

    PRIMARY KEY (user_id, area_id),

    -- Foreign Keys
    FOREIGN KEY (user_id) REFERENCES users(user_id),
    FOREIGN KEY (area_id) REFERENCES area(area_id)
);



CREATE TABLE IF NOT EXISTS event_to_area (
    event_id INT NOT NULL,
    area_id INT NOT NULL,

    PRIMARY KEY (event_id, area_id),

    -- Foreign Keys
    FOREIGN KEY (event_id) REFERENCES event_details(event_id),
    FOREIGN KEY (area_id) REFERENCES area(area_id)
);

CREATE TABLE IF NOT EXISTS event_signup (
    event_id INT NOT NULL,
    user_id INT NOT NULL,
    status ENUM('Yes','Maybe','No','No Reply') NOT NULL DEFAULT 'No Reply',
    is_invited BOOLEAN NOT NULL DEFAULT FALSE,

    PRIMARY KEY (event_id, user_id),

    -- Foreign Keys
    FOREIGN KEY (event_id) REFERENCES event_details(event_id),
    FOREIGN KEY (user_id) REFERENCES users(user_id)
);

CREATE TABLE IF NOT EXISTS availability (
    availability_id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    day ENUM('Monday','Tuesday','Wednesday','Thursday','Friday','Saturday','Sunday') NOT NULL,
    start_time TIME NOT NULL,
    end_time TIME NOT NULL,

    -- Foreign Keys
    FOREIGN KEY (user_id) REFERENCES users(user_id)
);

-- Insert non changing data
INSERT INTO roles (role_name) 
VALUES ('Owner'), ('Admin'), ('Facilitator'), ('Volunteer');
