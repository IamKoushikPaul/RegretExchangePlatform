<?php
// Live background effects for every page except the home page
// (the home page has its own). Bubbles rise, stars twinkle, shapes drift
// and spin, light beams and waves move, and everything shifts a little
// when you move the mouse. All the looks are in css/theme.css (section 23).

function fx_rand(float $min, float $max): float
{
    return mt_rand((int) round($min * 100), (int) round($max * 100)) / 100;
}

function fx_pick(array $list): string
{
    return $list[array_rand($list)];
}

function render_bg_effects(): void
{
    static $scriptDone = false;

    $tints  = ["124,58,237", "192,38,211", "236,72,153", "99,102,241", "167,139,250"];
    $starsC = ["#a78bfa", "#f0abfc", "#c4b5fd", "#f9a8d4", "#ffffff"];
    $kinds  = ["ring", "squircle", "diamond", "plus", "tri", "dots", "ring", "squircle"];

    echo '<div class="fx" aria-hidden="true">';

    // Soft light beams that sweep across the page
    echo '<span class="fx-beam" style="--d:2s"></span>';
    echo '<span class="fx-beam b2" style="--d:11s"></span>';

    // Far layer: stars and drifting shapes (moves a little with the mouse)
    echo '<div class="fx-layer far" style="--k:-8">';

    for ($i = 0; $i < 18; $i++) {
        printf(
            '<span class="fx-star" style="--x:%s%%;--y:%s%%;--s:%spx;--c:%s;--t:%ss;--d:-%ss"></span>',
            fx_rand(2, 97), fx_rand(3, 92), fx_rand(8, 20),
            fx_pick($starsC), fx_rand(2.6, 5.4), fx_rand(0, 6)
        );
    }

    for ($i = 0; $i < 9; $i++) {
        $kind = $kinds[$i % count($kinds)];
        $tint = fx_pick($tints);
        printf(
            '<span class="fx-shape %s" style="--x:%s%%;--y:%s%%;--s:%spx;--c:rgba(%s,.38);--dx:%spx;--dy:%spx;--t:%ss;--t2:%ss;--d:-%ss"></span>',
            $kind, fx_rand(3, 94), fx_rand(6, 88), fx_rand(28, 74), $tint,
            fx_rand(-60, 60), fx_rand(-70, 70), fx_rand(9, 18),
            fx_rand(40, 90), fx_rand(0, 9)
        );
    }

    echo '</div>';

    // Near layer: glass bubbles that float up (moves more with the mouse)
    echo '<div class="fx-layer near" style="--k:-24">';

    for ($i = 0; $i < 22; $i++) {
        printf(
            '<span class="fx-bubble" style="--x:%s%%;--s:%spx;--sw:%spx;--t:%ss;--d:-%ss"></span>',
            fx_rand(1, 97), fx_rand(10, 46), fx_rand(-70, 70),
            fx_rand(13, 26), fx_rand(0, 22)
        );
    }

    echo '</div>';

    // Waves along the bottom
    echo '<span class="fx-wave w1"></span><span class="fx-wave w2"></span>';
    echo '</div>';

    if ($scriptDone) {
        return;
    }

    $scriptDone = true;
    ?>
<script>
// Background follows the mouse a little (not on phones or with reduced motion)
(function () {
    "use strict";

    var layers = document.querySelectorAll(".fx");

    if (!layers.length
        || window.matchMedia("(prefers-reduced-motion: reduce)").matches
        || window.matchMedia("(pointer: coarse)").matches) {
        return;
    }

    var tx = 0, ty = 0, cx = 0, cy = 0, frame = null;

    function loop() {
        cx += (tx - cx) * 0.08;
        cy += (ty - cy) * 0.08;

        layers.forEach(function (layer) {
            layer.style.setProperty("--mx", cx.toFixed(3));
            layer.style.setProperty("--my", cy.toFixed(3));
        });

        frame = (Math.abs(tx - cx) > 0.001 || Math.abs(ty - cy) > 0.001)
            ? requestAnimationFrame(loop)
            : null;
    }

    window.addEventListener("mousemove", function (event) {
        tx = event.clientX / window.innerWidth * 2 - 1;
        ty = event.clientY / window.innerHeight * 2 - 1;

        if (!frame) {
            frame = requestAnimationFrame(loop);
        }
    }, { passive: true });
})();
</script>
    <?php
}

// Background behind the login / register / password pages
function render_auth_bg(): void
{
    echo '<div class="auth-bg" aria-hidden="true">';
    echo '<span class="blob b1"></span><span class="blob b2"></span><span class="blob b3"></span>';
    echo '<span class="blob b4"></span><span class="blob b5"></span>';
    render_bg_effects();
    echo '</div>';
}