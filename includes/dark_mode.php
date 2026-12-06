<?php
// Dark mode switch (Light / Dark / System).
// Add this line near the top of includes/navbar.php and includes/auth_side.php:
//     require_once __DIR__ . "/dark_mode.php";
// Colours live in css/theme.css (section 29).
if (defined("DARK_MODE_LOADED")) {
    return;
}
define("DARK_MODE_LOADED", true);
?>
<script>
(function () {
    var KEY = "regret-theme";
    var root = document.documentElement;
    var media = window.matchMedia("(prefers-color-scheme: dark)");

    function saved() {
        try { return localStorage.getItem(KEY) || "system"; } catch (e) { return "system"; }
    }

    function apply(mode) {
        var dark = mode === "dark" || (mode === "system" && media.matches);
        root.setAttribute("data-theme", dark ? "dark" : "light");
        root.setAttribute("data-theme-mode", mode);

        document.querySelectorAll(".theme-switch button").forEach(function (b) {
            b.setAttribute("aria-pressed", b.dataset.mode === mode ? "true" : "false");
        });
    }

    // Set it right away so the page never flashes the wrong colours
    apply(saved());

    function onSystemChange() {
        if (saved() === "system") { apply("system"); }
    }

    if (media.addEventListener) { media.addEventListener("change", onSystemChange); }
    else if (media.addListener) { media.addListener(onSystemChange); }

    var ICONS = {
        light: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="4"/><path d="M12 2v2M12 20v2M4.9 4.9l1.4 1.4M17.7 17.7l1.4 1.4M2 12h2M20 12h2M4.9 19.1l1.4-1.4M17.7 6.3l1.4-1.4"/></svg>',
        dark: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 12.8A9 9 0 1 1 11.2 3a7 7 0 0 0 9.8 9.8z"/></svg>',
        system: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="2" y="4" width="20" height="13" rx="2"/><path d="M8 21h8M12 17v4"/></svg>'
    };
    var LABELS = { light: "Light mode", dark: "Dark mode", system: "System (auto)" };

    function build() {
        var holder = document.createElement("div");
        holder.className = "theme-switch";
        holder.setAttribute("role", "group");
        holder.setAttribute("aria-label", "Colour theme");

        ["light", "dark", "system"].forEach(function (mode) {
            var b = document.createElement("button");
            b.type = "button";
            b.dataset.mode = mode;
            b.title = LABELS[mode];
            b.setAttribute("aria-label", LABELS[mode]);
            b.innerHTML = ICONS[mode];
            b.addEventListener("click", function () {
                try { localStorage.setItem(KEY, mode); } catch (e) {}
                root.classList.add("theme-anim");
                apply(mode);
                setTimeout(function () { root.classList.remove("theme-anim"); }, 450);
            });
            holder.appendChild(b);
        });

        var nav = document.getElementById("main-nav");

        if (nav) {
            nav.appendChild(holder);
        } else {
            holder.classList.add("floating");
            document.body.appendChild(holder);
        }

        apply(saved());
    }

    if (document.readyState === "loading") {
        document.addEventListener("DOMContentLoaded", build);
    } else {
        build();
    }
})();
</script>