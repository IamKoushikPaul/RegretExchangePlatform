<?php
// Creating notifications that open the right page when clicked.
// No runtime ALTER TABLE is performed; import database_schema.sql to ensure
// the "link" column exists.

require_once __DIR__ . "/helpers.php";

// Only these internal relative links may be stored or followed
function notify_safe_link(?string $link): ?string
{
    if ($link === null || $link === "") {
        return null;
    }

    $allowed = '~^(regret\.php\?id=\d+(#comments|#comment-\d+)?|feed\.php\?post=\d+(#comments|#comment-\d+)?|feed\.php(\?filter=(mine|saved))?|my_regrets\.php|notifications\.php)$~';

    return preg_match($allowed, $link) ? $link : null;
}

function notify_user(mysqli $conn, int $userId, string $message, ?string $link = null): void
{
    $link = notify_safe_link($link);

    try {
        if (db_has_column($conn, "notifications", "link")) {
            $stmt = $conn->prepare("INSERT INTO notifications (user_id, message, link) VALUES (?, ?, ?)");
            $stmt->bind_param("iss", $userId, $message, $link);
        } else {
            $stmt = $conn->prepare("INSERT INTO notifications (user_id, message) VALUES (?, ?)");
            $stmt->bind_param("is", $userId, $message);
        }

        $stmt->execute();
        $stmt->close();
    } catch (Throwable $e) {
        error_log("Notify error: " . $e->getMessage());
    }
}

/** Delete notifications linking to a deleted regret story or feed post. */
function notify_cleanup_for_link(mysqli $conn, string $prefix): void
{
    if (!db_has_column($conn, "notifications", "link")) {
        return;
    }

    try {
        $like = addcslashes($prefix, "%_\\") . "%";
        $exact = $prefix;
        $hash  = $prefix . "#%";

        $stmt = $conn->prepare(
            "DELETE FROM notifications WHERE link = ? OR link LIKE ?"
        );
        $stmt->bind_param("ss", $exact, $hash);
        $stmt->execute();
        $stmt->close();
        unset($like);
    } catch (Throwable $e) {
        error_log("Notify cleanup error: " . $e->getMessage());
    }
}

// Can this notification be opened?
function notify_is_linkable(?string $link, string $message): bool
{
    if (notify_safe_link($link) !== null) {
        return true;
    }

    return (bool) preg_match('/ (commented on|liked|found) your (regret story|feed post)/', $message);
}

// Legacy fallback for notifications created before the "link" column existed.
// Only returns a link if an exact single user matches the display name so we
// never link to the wrong person when two users share a name.
function notify_guess_link(mysqli $conn, int $userId, string $message, string $createdAt): ?string
{
    if (!preg_match('/^(.+) (commented on|liked|found) your (regret story|feed post)/', $message, $m)) {
        return null;
    }

    [, $name, $verb, $what] = $m;

    try {
        // Guard against colliding display names
        $uStmt = $conn->prepare("SELECT user_id FROM users WHERE name = ? LIMIT 2");
        $uStmt->bind_param("s", $name);
        $uStmt->execute();
        $uRows = $uStmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $uStmt->close();

        if (count($uRows) !== 1) {
            return null;
        }
        $actorId = (int) $uRows[0]["user_id"];

        if ($what === "regret story" && $verb === "commented on") {
            $sql = "SELECT c.regret_id AS a, c.comment_id AS b
                    FROM comments c
                    JOIN regrets r ON r.regret_id = c.regret_id
                    WHERE r.user_id = ? AND c.user_id = ?
                    ORDER BY ABS(TIMESTAMPDIFF(SECOND, c.created_at, ?)) LIMIT 1";
            $make = fn($row) => "regret.php?id=" . (int) $row["a"] . "#comment-" . (int) $row["b"];
        } elseif ($what === "regret story") {
            $sql = "SELECT s.regret_id AS a, 0 AS b
                    FROM supports s
                    JOIN regrets r ON r.regret_id = s.regret_id
                    WHERE r.user_id = ? AND s.user_id = ?
                    ORDER BY ABS(TIMESTAMPDIFF(SECOND, s.created_at, ?)) LIMIT 1";
            $make = fn($row) => "regret.php?id=" . (int) $row["a"];
        } elseif ($verb === "commented on") {
            $sql = "SELECT c.post_id AS a, c.comment_id AS b
                    FROM feed_comments c
                    JOIN feed_posts p ON p.post_id = c.post_id
                    WHERE p.user_id = ? AND c.user_id = ?
                    ORDER BY ABS(TIMESTAMPDIFF(SECOND, c.created_at, ?)) LIMIT 1";
            $make = fn($row) => "feed.php?post=" . (int) $row["a"] . "#comment-" . (int) $row["b"];
        } else {
            $sql = "SELECT l.post_id AS a, 0 AS b
                    FROM feed_likes l
                    JOIN feed_posts p ON p.post_id = l.post_id
                    WHERE p.user_id = ? AND l.user_id = ?
                    ORDER BY ABS(TIMESTAMPDIFF(SECOND, l.created_at, ?)) LIMIT 1";
            $make = fn($row) => "feed.php?post=" . (int) $row["a"];
        }

        $stmt = $conn->prepare($sql);
        $stmt->bind_param("iis", $userId, $actorId, $createdAt);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        return $row ? $make($row) : null;
    } catch (Throwable $e) {
        return null;
    }
}
