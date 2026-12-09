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