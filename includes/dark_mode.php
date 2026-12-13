<?php
// Dark mode switch (Light / Dark / System).
// Add this line near the top of includes/navbar.php and includes/auth_side.php:
//     require_once __DIR__ . "/dark_mode.php";
// Colours live in css/theme.css (section 29).
if (defined("DARK_MODE_LOADED")) {
    return;
}
define("DARK_MODE_LOADED", true);

// Prints the 3-button switch as normal HTML (so it is there from the first
// paint and the menu never grows after the page loads). Call it inside <nav>.
function render_theme_switch(): void
{
    $icons = [
        "light"  => '<circle cx="12" cy="12" r="4"/><path d="M12 2v2M12 20v2M4.9 4.9l1.4 1.4M17.7 17.7l1.4 1.4M2 12h2M20 12h2M4.9 19.1l1.4-1.4M17.7 6.3l1.4-1.4"/>',
        "dark"   => '<path d="M21 12.8A9 9 0 1 1 11.2 3a7 7 0 0 0 9.8 9.8z"/>',
        "system" => '<rect x="2" y="4" width="20" height="13" rx="2"/><path d="M8 21h8M12 17v4"/>',
    ];
    $labels = ["light" => "Light mode", "dark" => "Dark mode", "system" => "System (auto)"];

    echo '<div class="theme-switch" role="group" aria-label="Colour theme">';
    foreach ($icons as $mode => $paths) {
        echo '<button type="button" data-mode="' . $mode . '" title="' . $labels[$mode]
            . '" aria-label="' . $labels[$mode] . '" aria-pressed="false">'
            . '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">'
            . $paths . '</svg></button>';
    }
    echo '</div>';
}
?>
<!-- Fonts: loaded in parallel with the page (not through @import inside theme.css) -->
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700;800&family=Hind+Siliguri:wght@400;500;600;700&display=block">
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

        // (the English / Bangla switch looks the same but is not the theme switch)
        document.querySelectorAll(".theme-switch:not(.lang-switch) button").forEach(function (b) {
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

    function bind(holder) {
        holder.querySelectorAll("button").forEach(function (b) {
            // A mouse click must not focus the button (the browser would scroll to it)
            b.addEventListener("mousedown", function (e) { e.preventDefault(); });
            b.addEventListener("click", function () {
                var mode = b.dataset.mode;
                try { localStorage.setItem(KEY, mode); } catch (e) {}
                root.classList.add("theme-anim");
                apply(mode);
                setTimeout(function () { root.classList.remove("theme-anim"); }, 450);
            });
        });
    }

    function build() {
        // The menu already contains the switch (printed by PHP): just wire it up
        var existing = document.querySelector(".theme-switch:not(.lang-switch)");

        if (existing) {
            bind(existing);
            apply(saved());
            return;
        }

        // Pages without a menu (login, register ...): add a floating switch
        var holder = document.createElement("div");
        holder.className = "theme-switch floating";
        holder.setAttribute("role", "group");
        holder.setAttribute("aria-label", "Colour theme");

        ["light", "dark", "system"].forEach(function (mode) {
            var b = document.createElement("button");
            b.type = "button";
            b.dataset.mode = mode;
            b.title = LABELS[mode];
            b.setAttribute("aria-label", LABELS[mode]);
            b.innerHTML = ICONS[mode];
            holder.appendChild(b);
        });

        bind(holder);
        document.body.appendChild(holder);
        apply(saved());
    }

    if (document.readyState === "loading") {
        document.addEventListener("DOMContentLoaded", build);
    } else {
        build();
    }
})();
</script>