// Small helpers shared by the inner pages:
//  1. message bars get a close button, and success bars close by themselves
//  2. numbers with data-count are counted up from 0

(function () {
    "use strict";

    var reduced = window.matchMedia("(prefers-reduced-motion: reduce)").matches;

    // ---------- Message bars ----------
    function dismiss(alert) {
        alert.classList.add("hide");

        setTimeout(function () {
            alert.remove();
        }, 450);
    }

    document.querySelectorAll(".alert").forEach(function (alert) {
        var close = document.createElement("button");

        close.type = "button";
        close.className = "alert-close";
        close.setAttribute("aria-label", "Close message");
        close.innerHTML = "&times;";
        close.addEventListener("click", function () {
            dismiss(alert);
        });

        alert.appendChild(close);

        if (alert.classList.contains("alert-success")) {
            setTimeout(function () {
                dismiss(alert);
            }, 6000);
        }
    });

    // ---------- Count numbers up ----------
    document.querySelectorAll("[data-count]").forEach(function (el) {
        var target = parseInt(el.dataset.count, 10) || 0;

        if (reduced || target <= 0) {
            el.textContent = target;
            return;
        }

        var start = null;
        el.textContent = "0";

        function step(time) {
            if (start === null) {
                start = time;
            }

            var progress = Math.min((time - start) / 1000, 1);

            el.textContent = Math.round(target * (1 - Math.pow(1 - progress, 3)));

            if (progress < 1) {
                requestAnimationFrame(step);
            }
        }

        setTimeout(function () {
            requestAnimationFrame(step);
        }, 350);
    });
})();