<?php
// English / Bangla switch.
// Loaded once by includes/navbar.php and includes/auth_side.php.
// The switch itself is printed inside the menu with render_lang_switch().
// The words and their Bangla are in js/lang.js.

// Prints the 2-button switch as normal HTML (so it is there from the first
// paint and the menu never grows after the page loads). Call it inside <nav>.
function render_lang_switch(): void
{
    echo '<div class="theme-switch lang-switch notranslate" translate="no" role="group" aria-label="Language">';
    echo '<button type="button" data-lang="en" title="English" aria-pressed="true">EN</button>';
    echo '<button type="button" data-lang="bn" title="বাংলা" aria-pressed="false">বাং</button>';
    echo '</div>';
}
?>
<link
    rel="stylesheet"
    href="css/lang.css?v=<?= @filemtime(__DIR__ . "/../css/lang.css") ?: 1 ?>"
>
<script src="js/lang.js?v=<?= @filemtime(__DIR__ . "/../js/lang.js") ?: 1 ?>" defer></script>
