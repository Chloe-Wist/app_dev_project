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