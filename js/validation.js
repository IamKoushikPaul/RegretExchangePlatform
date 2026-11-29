// Form helpers: live checks, password strength, character counter and
// photo preview. The PHP code still checks everything again on the server,
// so this file only makes the forms nicer to use.

(function () {
    "use strict";

    var EMAIL_PATTERN = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;
    var PHOTO_TYPES = ["image/jpeg", "image/png", "image/webp"];

    // Put a new element right after a field (and after earlier extras)
    function addAfter(field, element) {
        var reference = field._lastExtra
            || field.closest(".password-wrap, .field-wrap")
            || field;

        reference.insertAdjacentElement("afterend", element);
        field._lastExtra = element;
    }

    // The message line under a field (created the first time it is needed)
    function messageFor(field) {
        if (!field._message) {
            var message = document.createElement("small");

            message.className = "field-msg";
            message.setAttribute("aria-live", "polite");
            addAfter(field, message);
            field._message = message;
        }

        return field._message;
    }

    function showMessage(field, text, good) {
        var message = messageFor(field);

        message.textContent = text;
        message.className = "field-msg " + (text ? (good ? "good" : "bad") : "");

        field.classList.toggle("is-invalid", !!text && !good);
        field.classList.toggle("is-valid", !!text && good);
    }

    // ---------- Rules: returns an error text, or "" when the field is fine ----------
    function checkField(field) {
        var value = field.value;

        if (field.hasAttribute("required") && value.trim() === "") {
            return "This field is required.";
        }

        if (value === "") {
            return "";
        }

        var isEmail = field.type === "email"
            || field.dataset.validateType === "email";

        if (isEmail && !EMAIL_PATTERN.test(value.trim())) {
            return "Please enter a valid email address.";
        }

        var min = parseInt(field.getAttribute("minlength"), 10);

        if (min && value.length < min) {
            return "Please use at least " + min + " characters.";
        }

        if (field.dataset.match) {
            var other = document.getElementById(field.dataset.match);

            if (other && other.value !== value) {
                return "Passwords do not match.";
            }
        }

        return "";
    }

    function validateField(field, showGood) {
        var error = checkField(field);

        if (error) {
            showMessage(field, error, false);
        } else if (showGood && field.value !== "" && field.dataset.match) {
            showMessage(field, "Passwords match.", true);
        } else {
            showMessage(field, "", false);
        }

        return error === "";
    }

    // ---------- Password strength bar ----------
    function strengthScore(password) {
        var score = 0;

        if (password.length >= 8) { score++; }
        if (password.length >= 12) { score++; }
        if (/[a-z]/.test(password) && /[A-Z]/.test(password)) { score++; }
        if (/\d/.test(password)) { score++; }
        if (/[^A-Za-z0-9]/.test(password)) { score++; }

        return score;
    }

    function setupStrength(field) {
        var box = document.createElement("div");

        box.className = "strength";
        box.innerHTML =
            '<div class="strength-bars"><span></span><span></span><span></span></div>' +
            '<div class="strength-label"></div>';

        addAfter(field, box);

        var bars = box.querySelectorAll(".strength-bars span");
        var label = box.querySelector(".strength-label");
        var colors = ["#dc2626", "#f59e0b", "#16a34a"];

        function update() {
            var password = field.value;

            bars.forEach(function (bar) {
                bar.style.background = "";
            });

            if (password === "") {
                label.textContent = "";
                return;
            }

            if (password.length < 8) {
                bars[0].style.background = colors[0];
                label.textContent = "Too short (use at least 8 characters)";
                label.style.color = colors[0];
                return;
            }

            var score = strengthScore(password);
            var level = score <= 2 ? 0 : (score === 3 ? 1 : 2);
            var names = ["Weak", "Medium", "Strong"];

            for (var i = 0; i <= level; i++) {
                bars[i].style.background = colors[level];
            }

            label.textContent = "Password strength: " + names[level];
            label.style.color = colors[level];
        }

        field.addEventListener("input", update);
        update();
    }

    // ---------- Character counter ----------
    function setupCounter(field) {
        var max = parseInt(field.getAttribute("maxlength"), 10);

        if (!max) {
            return;
        }

        var counter = document.createElement("small");

        counter.className = "field-counter";
        addAfter(field, counter);

        function update() {
            counter.textContent = field.value.length + " / " + max;
            counter.classList.toggle("warn", field.value.length >= max * 0.9);
        }

        field.addEventListener("input", update);
        update();
    }

    // ---------- Photo preview ----------
    function setupPreview(field) {
        var maxMb = parseFloat(field.dataset.maxMb) || 2;
        var image = document.createElement("img");
        var currentUrl = null;

        image.className = "photo-preview";
        image.alt = "Preview of the chosen photo";
        image.hidden = true;
        addAfter(field, image);

        function clearPreview() {
            if (currentUrl) {
                URL.revokeObjectURL(currentUrl);
                currentUrl = null;
            }

            image.hidden = true;
            image.removeAttribute("src");
        }

        field.addEventListener("change", function () {
            var file = field.files && field.files[0];

            clearPreview();
            showMessage(field, "", false);

            if (!file) {
                return;
            }

            if (PHOTO_TYPES.indexOf(file.type) === -1) {
                showMessage(field, "Please choose a JPG, PNG or WEBP image.", false);
                field.value = "";
                return;
            }

            if (file.size > maxMb * 1024 * 1024) {
                showMessage(field, "This photo is too big. The limit is " + maxMb + " MB.", false);
                field.value = "";
                return;
            }

            currentUrl = URL.createObjectURL(file);
            image.src = currentUrl;
            image.hidden = false;

            showMessage(
                field,
                file.name + " (" + (file.size / 1024).toFixed(0) + " KB)",
                true
            );
        });
    }

    // ---------- Connect everything ----------
    document.querySelectorAll("form[data-validate]").forEach(function (form) {
        // Our own messages replace the browser's pop-up messages
        form.setAttribute("novalidate", "");

        var fields = form.querySelectorAll("input, textarea, select");

        fields.forEach(function (field) {
            var skip = ["hidden", "file", "submit", "button", "checkbox"];

            if (field.hasAttribute("data-strength")) {
                setupStrength(field);
            }

            if (field.hasAttribute("data-counter")) {
                setupCounter(field);
            }

            if (field.hasAttribute("data-preview")) {
                setupPreview(field);
            }

            if (skip.indexOf(field.type) !== -1) {
                return;
            }

            var touched = false;

            field.addEventListener("blur", function () {
                touched = true;
                validateField(field, true);
            });

            field.addEventListener("input", function () {
                if (touched) {
                    validateField(field, true);
                }

                // When the first password changes, re-check the confirm box
                fields.forEach(function (other) {
                    if (other.dataset.match === field.id && other.value !== "") {
                        validateField(other, true);
                    }
                });
            });
        });

        // Stop the form if something is wrong (PHP checks again anyway)
        form.addEventListener("submit", function (event) {
            var firstBad = null;

            fields.forEach(function (field) {
                var skip = ["hidden", "file", "submit", "button", "checkbox"];

                if (skip.indexOf(field.type) !== -1) {
                    return;
                }

                if (!validateField(field, false) && !firstBad) {
                    firstBad = field;
                }
            });

            if (firstBad) {
                event.preventDefault();
                firstBad.focus();
                firstBad.scrollIntoView({ behavior: "smooth", block: "center" });
            }
        });
    });
})();