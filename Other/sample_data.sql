-- Sample users for each role + one deactivated user
INSERT INTO users (username, email, password_hash, role_id,
	first_name, last_name, phone_number, active_user)
VALUES ('Owner', 'o@hil.com', '1', 1, 'Alice', 'Greene', '4842121212', TRUE),
	('Admin', 'a@hil.com', '1', 2, 'Roberto', 'Rock', '6101313131', TRUE),
    ('Facilitator', 'f@hil.com', '1', 3, 'Jennifer', 'Brown', '2127373737', TRUE),
    ('Volunteer', 'v@hil.com', '1', 4, 'Don', 'White', '7170909090', TRUE),
    ('Deactivated User', 'd@hil.com', '1', 4, 'Jane', 'Doe', '7175057585', FALSE);



-- Sample sessions for testing future, expired, active, and multi-simulation access
INSERT INTO sessions
    (session_name, created_by, passcode, start_date_time, end_date_time)
VALUES
    ('Future Test Session', 3, 'FUTURE26',
     '2027-11-01 12:00:00', '2027-11-01 15:00:00'),
    ('Active Test Session', 3, 'ACTIVE26',
     '2026-10-01 12:00:00', '2027-01-01 15:00:00'),
    ('Expired Test Session', 3, 'EXPIRED26',
     '2026-10-01 12:00:00', '2026-10-20 15:00:00'),
    ('Active Multi-Simulation Session', 3, 'MULTI26',
     '2026-10-01 12:00:00', '2027-11-01 15:00:00');



-- Sample industries used by simulations 
-- (remove law enforcement and young adults after adding feature of when you create a new simulation, it creates a new industry)
INSERT INTO industry (industry_name, industry_description)
VALUES ('General Adult', 'General adult audience'),
	('Healthcare', 'Healthcare industry'),
    ('Law Enforcement', 'Law enforcement industry'),
    ('Young Adults', 'Young adult audience');



-- Sample simulations for General Adult and Healthcare
INSERT INTO simulation (simulation_title, simulation_description, industry_id)
VALUES
    ('General Adult Simulation',
     'A human trafficking awareness simulation designed for a general adult audience.', 1),
    ('Healthcare Simulation',
     'A human trafficking awareness simulation designed for healthcare professionals.', 2);

-- General Adult has two published languages and one unpublished language
INSERT INTO version (simulation_id, is_published, version_language)
VALUES (1, 'Published', 'English'),
	(1, 'Published', 'Spanish'),
    (1, 'Unpublished', 'German'),
    (2, 'Published', 'English');



-- Sample pages based on the General Adult simulation provided by HIL
-- Other versions contain placeholder start pages
INSERT INTO pages (version_id, page_name, page_type)
VALUES
    (1, 'Introduction', 'Start'),
    (1, 'Abuse/Coercion Happens #1', 'Middle'),
    (1, 'Church #1', 'End'),
    (1, 'Return to Trafficker #2', 'End'),
    (2, 'Introduction', 'Start'),
    (3, 'Introduction', 'Start'),
    (4, 'Introduction', 'Start');



-- Sample page content for General Adult English
-- Each record represents a separate content card
INSERT INTO page_content (page_id, page_content)
VALUES
    -- Introduction
    (1, 'Your name is <strong>Emma Jackson</strong>, and you are <strong>nineteen years old</strong>. You grew up in a middle-class neighborhood on the outskirts of Millersville, Pennsylvania, USA. You had both money and a good education- you even attended church every week. Nobody could have predicted where your life would lead.'),

    (1, 'Both of your parents had successful jobs and constantly worked overtime. They provided everything you could have wanted: nice clothes, a car, education at an expensive private school... Yet after all of this, the one thing you craved was their love and affection. You struggled with constant feelings of self-doubt and depression. You continually asked yourself,'),

    (1, '<strong>“Will I ever be loved?”</strong>'),

    (1, 'In high school, you felt lost in a sea of faces. Your depression led you to withdraw from your peers. Although you looked composed from the outside, there was a tumultuous storm inside of you, crying out to be loved and noticed.'),

    (1, 'Social media was your one outlet. It felt safe. When you were seventeen, a young man messaged you on Instagram. His name was Colton. He was twenty-four, and he was the first person who ever made you feel loved. He let you know that you were beautiful and smart and that you deserved to be treated like a queen.'),

    (1, 'You messaged Colton often and eventually met him, then started dating. It felt so good to be with somebody who cared about you. After eight months of secretly dating, Colton asked you if you would move in with him. This was your chance for a happy life. You ran away from home that night and moved into Colton''s apartment.'),

    (1, 'Life was pretty good for the first few months with Colton. He kept telling you how beautiful you were and bought you expensive jewelry. You had not been in contact with your parents and did not particularly miss them. Colton spent a lot of time at work, but you tried to understand that he was busy and could not always be with you.'),

    (1, '<strong>What happens next?</strong>'),

    -- Abuse/Coercion Happens #1
    (2, '<strong>Abuse/Coercion Happens #1</strong>'),

    (2, 'About six months after you moved in, Colton began coercing you into sexual exploitation for money. You felt trapped and afraid of what would happen if you refused.'),

    (2, 'You still loved Colton and looked to him for safety, but you also felt ashamed, exposed, and trapped in a world you never wanted to be a part of.'),

    (2, 'Colton allows you to go to the store with Tracy one afternoon to get food for the house. Across from the store, you see a church. You watch as Tracy examines the different types of bread and flirts with the man at the counter. She is distracted, and you can see that you might be able to escape for just a minute.'),

    (2, 'You have not been outside for weeks, and you feel so drawn to the church that you can barely resist. You feel that being in a church and praying for a minute will comfort you at least a little.'),

    (2, '<strong>What happens next?</strong>'),

    (2, 'If you feel there is little harm in stopping in the church for a while, go to <strong>Church #1</strong>.'),

    (2, 'If you do not want to take the risk of a beating, go to <strong>Return to Trafficker #2</strong>.'),

    -- Church #1
    (3, '<strong>Church #1</strong>'),

    (3, 'You slip out of the grocery store and run across the street. The church is quiet and empty. You take a few deep breaths as you savor being alone for the first time in months and take a seat on the pew.'),

    (3, 'Suddenly, you hear the church door swing open; it is Tracy. She is clearly angry and tells you that you must return with her.'),

    (3, '<em>End of sample simulation. Story to be continued.</em>'),

    -- Return to Trafficker #2
    (4, '<strong>Return to Trafficker #2</strong>'),

    (4, 'You return to the house and join the women again. You continue to experience abuse from Colton.'),

    (4, 'After several nights, Colton takes you to a clinic because of your injuries. During your examination, a nurse brings in a police officer to ask you some questions.'),

    (4, 'The officer offers to help you, but you remember the threats Colton has made against you and your family.'),

    (4, '<em>End of sample simulation. Story to be continued.</em>');



-- Sample choices for testing branching simulation paths
INSERT INTO choice (page_id, choice_text, next_page_id)
VALUES
    (1, 'Abuse/Coercion Happens #1', 2),
    (2, 'Church #1', 3),
    (2, 'Return to Trafficker #2', 4);



-- Restricts ACTIVE26 (Session_ID 2) to the General Adult simulation only
INSERT INTO simulation_to_session (session_id, simulation_id)
VALUES (2, 1);

-- Allows MULTI26 to access both General Adult and Healthcare simulations
INSERT INTO simulation_to_session (session_id,simulation_id)
VALUES (4, 1), (4, 2);



-- Sample areas provided by Hope Inspire Love
INSERT INTO area (area_name)
VALUES
    ('Outdoor Market'),
    ('Indoor Market'),
    ('Pop-up Shop'),
    ('Gala'),
    ('Freedom Walk'),
    ('Training: Education'),
    ('Training: Seminar');



-- Sample user area assignments
INSERT INTO user_to_area (user_id, area_id)
VALUES
    (1, 1),
    (1, 6),
    (2, 4),
    (2, 5),
    (3, 6),
    (3, 7),
    (4, 1),
    (4, 2),
    (4, 3);



-- Sample event locations
INSERT INTO location (location_name, address, city, state, zip_code)
VALUES
    ('Gray Apple Market', '2700 N Susquehanna Trail', 'York', 'PA', '17403'),
    ('Community Center', '123 Main Street', 'Harrisburg', 'PA', '17101'),
    ('Event Hall', '456 Market Street', 'Lancaster', 'PA', '17603'),
    ('Community Park', '789 Park Avenue', 'Mechanicsburg', 'PA', '17055');



-- Sample events for testing upcoming and past events
-- Six upcoming events and three past events
INSERT INTO event_details (
    event_name, event_description, event_date,
    start_time, end_time, manager_id, location_id
)
VALUES
    ('Gray Apple Holiday Market',
     'As a reminder, the event is in the field next to Gray Apple''s store at 2700 N Susquehanna Trail in York, not at the usual field for those of you who''ve been to Gray Apple''s markets before.

Vendor parking is available at Zirkle''s Garage and in the development behind Gray Apple, with overflow parking at Sinking Springs. They''ve asked that we please do not block driveways or park in designated no-parking areas. Please let me know if you have any questions.

Thank you again for being a part of our mission. We simply can''t do this without volunteers like you!!',
     '2027-05-01', '07:00:00', '17:30:00', 1, 1),

    ('Spring Indoor Market',
     'Assist with booth setup, merchandise sales, and community outreach.',
     '2027-05-08', '09:00:00', '15:00:00', 1, 2),

    ('Annual Fundraising Gala',
     'An evening of fundraising and raising awareness of human trafficking.',
     '2027-05-15', '18:00:00', '21:00:00', 2, 3),

    ('Volunteer Training',
     'Training for new and returning volunteers on outreach and event responsibilities.',
     '2027-05-18', '13:00:00', '16:00:00', 3, 2),

    ('Freedom Walk',
     'A community walk to raise awareness of human trafficking.',
     '2027-05-22', '10:00:00', '14:00:00', 2, 4),

    ('Human Trafficking Awareness Seminar',
     'An educational seminar on recognizing and responding to human trafficking.',
     '2027-05-29', '10:00:00', '12:00:00', 3, 2),

    ('Fall Pop-up Shop',
     'Merchandise sales and community outreach.',
     '2026-10-15', '10:00:00', '14:00:00', 1, 2),

    ('Volunteer Education Workshop',
     'An educational workshop for volunteers.',
     '2026-11-05', '14:00:00', '16:00:00', 3, 2),

    ('Fall Fundraising Gala',
     'A fundraising event supporting Hope Inspire Love.',
     '2026-09-20', '18:00:00', '21:00:00', 2, 3);



-- Sample event area assignments
-- Includes events with single and multiple areas
INSERT INTO event_to_area (event_id, area_id)
VALUES
    (1, 1),
    (2, 2),
    (3, 4),
    (4, 6),
    (5, 5),
    (6, 6),
    (6, 7),
    (7, 3),
    (8, 6),
    (8, 7),
    (9, 4);



-- Sample event invitations and RSVP statuses
-- Includes invited and non-invited users with different RSVP statuses
INSERT INTO event_signup (event_id, user_id, status, is_invited)
VALUES
    (1, 1, 'No Reply', TRUE),
    (2, 1, 'No Reply', TRUE),
    (3, 1, 'Yes', TRUE),
    (5, 1, 'Maybe', FALSE),
    (6, 1, 'No', TRUE),

    (1, 2, 'Yes', TRUE),
    (1, 3, 'Yes', TRUE),
    (1, 4, 'Yes', TRUE),
    (2, 4, 'Maybe', TRUE),
    (4, 3, 'Yes', TRUE),
    (5, 4, 'No Reply', TRUE),
    (7, 4, 'Yes', TRUE),
    (8, 3, 'Yes', TRUE);