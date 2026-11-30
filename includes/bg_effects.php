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
    echo '<span class="fx-beam b2 x" style="--d:11s"></span>';

    // Far layer: stars and drifting shapes (moves a little with the mouse)
    echo '<div class="fx-layer far" style="--k:-8">';

    for ($i = 0; $i < 11; $i++) {
        printf(
            '<span class="fx-star' . ($i >= 5 ? ' x' : '') . '" style="--x:%s%%;--y:%s%%;--s:%spx;--c:%s;--t:%ss;--d:-%ss"></span>',
            fx_rand(2, 97), fx_rand(3, 92), fx_rand(8, 20),
            fx_pick($starsC), fx_rand(2.6, 5.4), fx_rand(0, 6)
        );
    }

    for ($i = 0; $i < 6; $i++) {
        $kind = $kinds[$i % count($kinds)] . ($i >= 3 ? ' x' : '');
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

    for ($i = 0; $i < 13; $i++) {
        printf(
            '<span class="fx-bubble' . ($i >= 6 ? ' x' : '') . '" style="--x:%s%%;--s:%spx;--sw:%spx;--t:%ss;--d:-%ss"></span>',
            fx_rand(1, 97), fx_rand(10, 46), fx_rand(-70, 70),
            fx_rand(13, 26), fx_rand(0, 22)
        );
    }

    echo '</div>';

    // Waves along the bottom
    echo '<span class="fx-wave w1"></span><span class="fx-wave w2 x"></span>';
    echo '</div>';

    if ($scriptDone) {
        return;
    }

    $scriptDone = true;
    ?>
<script>
(function () {
    "use strict";

    // Weak computers / low memory get a lighter background automatically
    var cores  = navigator.hardwareConcurrency || 8;
    var memory = navigator.deviceMemory || 8;

    if (cores <= 4 || memory <= 4) {
        document.documentElement.classList.add("fx-lite");
    }

    // Background follows the mouse a little (not on phones or with reduced motion)
    var layers = document.querySelectorAll(".fx-layer");

    if (!layers.length
        || window.matchMedia("(prefers-reduced-motion: reduce)").matches
        || window.matchMedia("(pointer: coarse)").matches) {
        return;
    }

    var items = [];

    layers.forEach(function (layer) {
        var k = parseFloat(getComputedStyle(layer).getPropertyValue("--k")) || 0;
        items.push({ el: layer, k: k });
    });

    var tx = 0, ty = 0, cx = 0, cy = 0, frame = null;

    function loop() {
        cx += (tx - cx) * 0.1;
        cy += (ty - cy) * 0.1;

        items.forEach(function (item) {
            item.el.style.transform =
                "translate3d(" + (cx * item.k).toFixed(1) + "px," + (cy * item.k * 0.7).toFixed(1) + "px,0)";
        });

        frame = (Math.abs(tx - cx) > 0.002 || Math.abs(ty - cy) > 0.002)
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