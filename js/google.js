// Draws the Google button and sends the answer to google_login.php.
// The Client ID is public, so it is fine that it is visible here.

(function () {
    "use strict";

    var holder = document.getElementById("google-button");

    if (!holder) {
        return;
    }

    var note = document.getElementById("google-note");
    var tries = 0;

    // Google sends us a signed "credential". We post it to our own server,
    // which checks it with Google before logging anyone in.
    function onCredential(response) {
        var form = document.createElement("form");

        form.method = "POST";
        form.action = "google_login.php";

        [
            ["credential", response.credential],
            ["csrf_token", holder.dataset.csrf]
        ].forEach(function (pair) {
            var input = document.createElement("input");

            input.type = "hidden";
            input.name = pair[0];
            input.value = pair[1];
            form.appendChild(input);
        });

        document.body.appendChild(form);
        form.submit();
    }

    function start() {
        if (!window.google || !google.accounts || !google.accounts.id) {
            tries++;

            // Wait up to about 8 seconds for Google's script to arrive
            if (tries > 40) {
                if (note) {
                    note.hidden = false;
                }

                return;
            }

            setTimeout(start, 200);
            return;
        }

        var initConfig = {
            client_id: holder.dataset.clientId,
            callback: onCredential
        };
        if (holder.dataset.nonce) {
            initConfig.nonce = holder.dataset.nonce;
        }
        google.accounts.id.initialize(initConfig);

        var width = Math.max(200, Math.min(400, holder.parentElement.clientWidth || 320));
        var target = document.getElementById("google-real") || holder;

        google.accounts.id.renderButton(target, {
            type: "standard",
            theme: "outline",
            size: "large",
            shape: "pill",
            text: holder.dataset.text || "continue_with",
            logo_alignment: "left",
            width: width
        });

        // Swap the temporary button for the real one only when it is drawn
        var shown = false;

        function showReal() {
            if (!shown) {
                shown = true;
                holder.classList.add("google-ready");
            }
        }

        var frame = target.querySelector("iframe");

        if (frame) {
            frame.addEventListener("load", function () {
                setTimeout(showReal, 60);
            });
        }

        // Safety: never leave the temporary button for long
        setTimeout(showReal, frame ? 1200 : 250);
    }

    start();
})();