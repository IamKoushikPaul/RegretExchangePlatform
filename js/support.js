// Helpful (support) button: works without reloading the page.
// If anything fails, the form is sent the normal way, so the button
// still works (just with a page reload).

document.querySelectorAll(".support-form").forEach(function (form) {
    var button = form.querySelector(".support-button");
    var label = form.querySelector(".support-label");
    var count = form.querySelector(".support-count");
    var message = form.querySelector(".support-message");

    form.addEventListener("submit", function (event) {
        event.preventDefault();

        // Ignore extra clicks while the first one is still working
        if (button.disabled) {
            return;
        }

        button.disabled = true;
        message.textContent = "";

        fetch(form.action, {
            method: "POST",
            body: new FormData(form),
            headers: { "X-Requested-With": "XMLHttpRequest" },
            credentials: "same-origin"
        })
            .then(function (response) {
                return response.json();
            })
            .then(function (data) {
                // Not logged in: go to the login page
                if (data.login) {
                    window.location.href = "login.php";
                    return;
                }

                if (!data.ok) {
                    message.textContent = data.message || "Something went wrong.";
                    return;
                }

                // Update the button text, colour and the number
                label.textContent = data.supported ? "Supported" : "Helpful";
                button.classList.toggle("supported", data.supported);
                count.textContent = data.count;

                // Small "pop" animation
                button.classList.remove("pop");
                void button.offsetWidth;
                button.classList.add("pop");
            })
            .catch(function () {
                // JavaScript way failed: send the form normally
                form.submit();
            })
            .finally(function () {
                button.disabled = false;
            });
    });
});