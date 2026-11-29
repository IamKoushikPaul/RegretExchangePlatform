// Login / register / password pages:
// the submit button shows "Please wait..." so nobody clicks it twice.

(function () {
    "use strict";

    // ---------- Icons inside the fields (mail, lock, person) ----------
    var ICONS = {
        mail: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="5" width="18" height="14" rx="2"/><path d="M3 7l9 6 9-6"/></svg>',
        lock: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="4" y="11" width="16" height="10" rx="2"/><path d="M8 11V8a4 4 0 0 1 8 0v3"/></svg>',
        user: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="8" r="4"/><path d="M4 21c0-4 4-6 8-6s8 2 8 6"/></svg>'
    };

    function addIcon(input, kind) {
        // The password box already has a wrapper (for the eye button)
        var holder = input.closest(".password-wrap");

        if (!holder) {
            holder = document.createElement("div");
            holder.className = "field-wrap";
            input.parentNode.insertBefore(holder, input);
            holder.appendChild(input);
        }

        var icon = document.createElement("span");

        icon.className = "field-icon";
        icon.setAttribute("aria-hidden", "true");
        icon.innerHTML = ICONS[kind];
        holder.appendChild(icon);
    }

    document.querySelectorAll(".auth-page input").forEach(function (input) {
        if (input.closest(".password-wrap")) {
            addIcon(input, "lock");
        } else if (input.type === "email" || input.name === "email") {
            addIcon(input, "mail");
        } else if (input.name === "name") {
            addIcon(input, "user");
        }
    });

    document.querySelectorAll(".auth-page form").forEach(function (form) {
        form.addEventListener("submit", function () {
            // Wait a moment: the form checker may have stopped the submit
            setTimeout(function () {
                if (form.dataset.sent === "1") {
                    return;
                }

                // (Some other script called preventDefault) -> do nothing
                if (form.querySelector(".is-invalid")) {
                    return;
                }

                var button = form.querySelector('button[type="submit"]');

                if (!button) {
                    return;
                }

                form.dataset.sent = "1";
                button.classList.add("is-loading");
                button.dataset.label = button.textContent;
                button.textContent = "Please wait...";
                button.disabled = true;
            }, 0);
        });
    });

    // If the person comes back with the browser Back button, reset the button
    window.addEventListener("pageshow", function (event) {
        if (!event.persisted) {
            return;
        }

        document.querySelectorAll(".auth-page button.is-loading").forEach(function (button) {
            button.disabled = false;
            button.classList.remove("is-loading");
            button.textContent = button.dataset.label || "Submit";
            button.form.dataset.sent = "";
        });
    });
})();