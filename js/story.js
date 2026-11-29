// Story page: "Copy link" button.

(function () {
    "use strict";

    // "Back" button: if you came from the Explore page, go back to
    // exactly the same place (same search, filter and scroll position)
    var back = document.querySelector("[data-back]");

    if (back && document.referrer) {
        var from = document.createElement("a");

        from.href = document.referrer;

        if (
            from.host === window.location.host &&
            from.pathname.slice(-11) === "regrets.php" &&
            window.history.length > 1
        ) {
            back.addEventListener("click", function (event) {
                event.preventDefault();
                window.history.back();
            });
        }
    }

    var button = document.querySelector(".copy-link");
    var status = document.querySelector(".copy-status");

    if (!button || !status) {
        return;
    }

    function showDone() {
        status.textContent = "Link copied!";

        setTimeout(function () {
            status.textContent = "";
        }, 2500);
    }

    // Old way, for browsers without the clipboard feature
    function fallbackCopy(text) {
        var box = document.createElement("textarea");

        box.value = text;
        box.style.position = "fixed";
        box.style.opacity = "0";
        document.body.appendChild(box);
        box.select();

        try {
            document.execCommand("copy");
            showDone();
        } catch (error) {
            status.textContent = "Press Ctrl + C to copy the address bar.";
        }

        document.body.removeChild(box);
    }

    button.addEventListener("click", function () {
        var link = window.location.href.split("#")[0];

        if (navigator.clipboard && navigator.clipboard.writeText) {
            navigator.clipboard.writeText(link).then(showDone, function () {
                fallbackCopy(link);
            });
        } else {
            fallbackCopy(link);
        }
    });
})();