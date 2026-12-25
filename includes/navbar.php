<?php
// Highlights the link of the page you are on
$currentPage = basename($_SERVER["SCRIPT_NAME"] ?? "");
$active = function (array $pages) use ($currentPage): string {
    return in_array($currentPage, $pages, true) ? "active" : "";
};

// Number of unread notifications (reuses $unreadCount if the page already computed it)
if (!isset($unreadCount)) {
    $unreadCount = 0;

    if (isset($_SESSION["user_id"])) {
        try {
            if (!isset($conn)) {
                require_once __DIR__ . "/database.php";
            }

            $notifyStmt = $conn->prepare(
                "SELECT COUNT(*) FROM notifications WHERE user_id = ? AND is_read = 0"
            );
            $notifyUserId = (int) $_SESSION["user_id"];
            $notifyStmt->bind_param("i", $notifyUserId);
            $notifyStmt->execute();
            $unreadCount = (int) $notifyStmt->get_result()->fetch_row()[0];
            $notifyStmt->close();
        } catch (Throwable $e) {
            $unreadCount = 0;
        }
    }
}

require_once __DIR__ . "/csrf.php";

// Admin only: reports that wait for a decision (red badge in the Admin menu)
$navIsAdmin = ($_SESSION["user_role"] ?? "") === "admin";
$navPendingReports = 0;

if ($navIsAdmin && isset($conn)) {
    try {
        $navPendingReports = (int) $conn->query(
            "SELECT COUNT(*) FROM reports WHERE status = 'pending'"
        )->fetch_row()[0];
    } catch (Throwable $e) {
        $navPendingReports = 0;
    }
}

$adminMenuLinks = [
    ["admin_statistics.php",    "Overview"],
    ["admin_users.php",         "Users"],
    ["admin_stories.php",       "Stories"],
    ["admin_comments.php",      "Comments"],
    ["admin_feed.php",          "Feed"],
    ["admin_reports.php",       "Reports"],
    ["admin_categories.php",    "Categories"],
    ["admin_announcements.php", "Announcements"],
    ["admin_logs.php",          "Activity Log"],
];

$adminIsOpen = str_starts_with($currentPage, "admin_") && $currentPage !== "admin_login.php";
?>
<?php require_once __DIR__ . "/dark_mode.php"; ?>
<?php
// English / Bangla switch. If its file is missing, the page still works
// (just without the switch) instead of stopping with a blank screen.
if (is_file(__DIR__ . "/lang_switch.php")) {
    require_once __DIR__ . "/lang_switch.php";
}

if (!function_exists("render_lang_switch")) {
    function render_lang_switch(): void
    {
    }
}
?>
<link
    rel="stylesheet"
    href="css/inner-pages.css?v=<?= @filemtime(__DIR__ . "/../css/inner-pages.css") ?: 1 ?>"
>
<link
    rel="stylesheet"
    href="css/theme.css?v=<?= @filemtime(__DIR__ . "/../css/theme.css") ?: 1 ?>"
>
<div class="scroll-progress" aria-hidden="true"><span></span></div>
<header class="navbar has-toggle">
    <a class="logo" href="<?= isset($_SESSION["user_id"]) ? "dashboard.php" : "index.php" ?>">
        Regret<span>Exchange</span>
    </a>

    <button
        class="nav-toggle"
        type="button"
        aria-label="Open menu"
        aria-expanded="false"
        aria-controls="main-nav"
    >
        <span></span>
        <span></span>
        <span></span>
    </button>

    <nav id="main-nav">
        <?php if (!isset($_SESSION["user_id"])): ?>
            <a class="<?= $active(["index.php"]) ?>" href="index.php">Home</a>
        <?php endif; ?>
        <a class="<?= $active(["categories.php"]) ?>" href="categories.php">Categories</a>
        <a class="<?= $active(["regrets.php", "regret.php"]) ?>" href="regrets.php">Explore</a>
        <?php if (!isset($_SESSION["user_id"])): ?>
            <a href="<?= !empty($showAbout) ? "#about" : "index.php#about" ?>">About</a>
        <?php endif; ?>

        <?php if (isset($_SESSION["user_id"])): ?>
            <a class="<?= $active(["feed.php"]) ?>" href="feed.php">Feed</a>
            <a class="<?= $active(["dashboard.php"]) ?>" href="dashboard.php">Dashboard</a>
            <a class="nav-notify <?= $active(["notifications.php"]) ?>" href="notifications.php">
                Notifications<?php if ($unreadCount > 0): ?><span class="nav-badge"><?= $unreadCount > 99 ? "99+" : $unreadCount ?></span><?php endif; ?>
            </a>

            <?php if ($navIsAdmin): ?>
                <div class="nav-dropdown">
                    <button
                        type="button"
                        class="nav-admin-btn <?= $adminIsOpen ? "active" : "" ?>"
                        aria-haspopup="true"
                        aria-expanded="false"
                    >
                        Admin Panel
                        <?php if ($navPendingReports > 0): ?>
                            <span class="nav-badge"><?= $navPendingReports ?></span>
                        <?php endif; ?>
                        <span class="caret" aria-hidden="true"></span>
                    </button>

                    <div class="nav-dropdown-menu">
                        <?php foreach ($adminMenuLinks as [$file, $label]): ?>
                            <a
                                href="<?= $file ?>"
                                class="<?= $currentPage === $file ? "active" : "" ?>"
                            >
                                <?= htmlspecialchars($label) ?>
                                <?php if ($file === "admin_reports.php" && $navPendingReports > 0): ?>
                                    <span class="nav-badge"><?= $navPendingReports ?></span>
                                <?php endif; ?>
                            </a>
                        <?php endforeach; ?>
                    </div>
                </div>
            <?php endif; ?>
            <form method="POST" action="logout.php" style="display:inline;margin:0;">
                <?= csrf_field() ?>
                <button type="submit" class="nav-button" style="border:none;cursor:pointer;font:inherit;">Logout</button>
            </form>
        <?php else: ?>
            <a class="nav-button" href="login.php">Login</a>
            <a class="nav-button register" href="register.php">Register</a>
        <?php endif; ?>

        <?php render_lang_switch(); ?>
        <?php render_theme_switch(); ?>
    </nav>
</header>

<script>
    // Menu button for small screens
    (function () {
        var button = document.querySelector(".nav-toggle");
        var nav = document.getElementById("main-nav");

        if (!button || !nav) {
            return;
        }

        button.addEventListener("click", function () {
            var open = nav.classList.toggle("open");

            button.classList.toggle("open", open);
            button.setAttribute("aria-expanded", open ? "true" : "false");
        });
    })();

    // Top bar gets smaller when you scroll, and a colour line shows how
    // far down the page you are
    (function () {
        var bar = document.querySelector(".navbar");
        var line = document.querySelector(".scroll-progress span");

        if (!bar || !line) {
            return;
        }

        var waiting = false;

        function update() {
            var top = window.scrollY || document.documentElement.scrollTop;
            var height = document.documentElement.scrollHeight - window.innerHeight;

            bar.classList.toggle("scrolled", top > 10);
            line.style.transform = "scaleX(" + (height > 0 ? top / height : 0) + ")";
            waiting = false;
        }

        window.addEventListener("scroll", function () {
            if (!waiting) {
                waiting = true;
                window.requestAnimationFrame(update);
            }
        }, { passive: true });

        update();
    })();

    // Admin Panel drop-down menu
    (function () {
        var drop = document.querySelector(".nav-dropdown");

        if (!drop) {
            return;
        }

        var toggle = drop.querySelector(".nav-admin-btn");

        function setOpen(open) {
            drop.classList.toggle("open", open);
            toggle.setAttribute("aria-expanded", open ? "true" : "false");
        }

        toggle.addEventListener("click", function (event) {
            event.stopPropagation();
            setOpen(!drop.classList.contains("open"));
        });

        // Click anywhere else, or press Escape, to close it
        document.addEventListener("click", function (event) {
            if (!drop.contains(event.target)) {
                setOpen(false);
            }
        });

        document.addEventListener("keydown", function (event) {
            if (event.key === "Escape") {
                setOpen(false);
            }
        });
    })();

    // About: highlight About (not Home) while the About section is on screen
    (function () {
        var about = document.getElementById("about");
        var links = document.querySelectorAll("#main-nav a");
        var aboutLink = null;
        var homeLink = null;

        links.forEach(function (a) {
            var href = a.getAttribute("href") || "";
            if (href === "#about" || href === "index.php#about") { aboutLink = a; }
            if (href === "index.php") { homeLink = a; }
        });

        if (!about || !aboutLink || !homeLink) {
            return;
        }

        function show(isAbout) {
            aboutLink.classList.toggle("active", isAbout);
            homeLink.classList.toggle("active", !isAbout);
        }

        aboutLink.addEventListener("click", function () { show(true); });
        homeLink.addEventListener("click", function () { show(false); });

        function check() {
            var rect = about.getBoundingClientRect();
            var mid = window.innerHeight * 0.4;
            show(rect.top <= mid && rect.bottom > mid);
        }

        window.addEventListener("scroll", check, { passive: true });
        window.addEventListener("load", check);
        check();
    })();
</script>