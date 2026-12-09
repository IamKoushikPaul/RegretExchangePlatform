<?php
// Creating notifications that open the right page when clicked.
//
//   notify_user($conn, $userId, "Sam commented on your story.", "regret.php?id=5#comments");
//
// The "link" column is added to the notifications table automatically
// the first time it is needed, so there is nothing to set up by hand.

// Only these kinds of links may be stored or followed (no other sites)
function notify_safe_link(?string $link): ?string
{
    if ($link === null || $link === "") {
        return null;
    }

    $allowed = '~^(regret\.php\?id=\d+(#comments|#comment-\d+)?|feed\.php\?post=\d+(#comments|#comment-\d+)?|feed\.php(\?filter=(mine|saved))?|my_regrets\.php|notifications\.php)$~';

    return preg_match($allowed, $link) ? $link : null;
}

function notify_ensure_link_column(mysqli $conn): void
{
    static $checked = false;

    if ($checked) {
        return;
    }

    $checked = true;

    $res = $conn->query("SHOW COLUMNS FROM notifications LIKE 'link'");

    if ($res && $res->num_rows === 0) {
        $conn->query("ALTER TABLE notifications ADD COLUMN link VARCHAR(255) NULL");
    }
}

function notify_user(mysqli $conn, int $userId, string $message, ?string $link = null): void
{
    $link = notify_safe_link($link);

    try {
        notify_ensure_link_column($conn);

        $stmt = $conn->prepare("INSERT INTO notifications (user_id, message, link) VALUES (?, ?, ?)");
        $stmt->bind_param("iss", $userId, $message, $link);
    } catch (Throwable $e) {
        // If the column could not be added, still send the notification (without a link)
        $stmt = $conn->prepare("INSERT INTO notifications (user_id, message) VALUES (?, ?)");
        $stmt->bind_param("is", $userId, $message);
    }

    $stmt->execute();
    $stmt->close();
}

// Can this notification be opened? (it has a link, or it is an old one we can work out)
function notify_is_linkable(?string $link, string $message): bool
{
    if (notify_safe_link($link) !== null) {
        return true;
    }

    return (bool) preg_match('/ (commented on|liked|found) your (regret story|feed post)/', $message);
}

// Notifications made BEFORE links existed only have text, like
// "Sam commented on your regret story." We find the exact story/post/comment
// by looking for what Sam really did to you, closest to the time of the notification.
function notify_guess_link(mysqli $conn, int $userId, string $message, string $createdAt): ?string
{
    if (!preg_match('/^(.+) (commented on|liked|found) your (regret story|feed post)/', $message, $m)) {
        return null;
    }

    [, $name, $verb, $what] = $m;

    // [SQL, how to build the link from the row]
    if ($what === "regret story" && $verb === "commented on") {
        $sql = "SELECT c.regret_id AS a, c.comment_id AS b
                FROM comments c
                JOIN users u   ON u.user_id = c.user_id
                JOIN regrets r ON r.regret_id = c.regret_id
                WHERE r.user_id = ? AND u.name = ?
                ORDER BY ABS(TIMESTAMPDIFF(SECOND, c.created_at, ?)) LIMIT 1";
        $make = fn($row) => "regret.php?id=" . (int) $row["a"] . "#comment-" . (int) $row["b"];
    } elseif ($what === "regret story") {
        $sql = "SELECT s.regret_id AS a, 0 AS b
                FROM supports s
                JOIN users u   ON u.user_id = s.user_id
                JOIN regrets r ON r.regret_id = s.regret_id
                WHERE r.user_id = ? AND u.name = ?
                ORDER BY ABS(TIMESTAMPDIFF(SECOND, s.created_at, ?)) LIMIT 1";
        $make = fn($row) => "regret.php?id=" . (int) $row["a"];
    } elseif ($verb === "commented on") {
        $sql = "SELECT c.post_id AS a, c.comment_id AS b
                FROM feed_comments c
                JOIN users u       ON u.user_id = c.user_id
                JOIN feed_posts p  ON p.post_id = c.post_id
                WHERE p.user_id = ? AND u.name = ?
                ORDER BY ABS(TIMESTAMPDIFF(SECOND, c.created_at, ?)) LIMIT 1";
        $make = fn($row) => "feed.php?post=" . (int) $row["a"] . "#comment-" . (int) $row["b"];
    } else {
        $sql = "SELECT l.post_id AS a, 0 AS b
                FROM feed_likes l
                JOIN users u       ON u.user_id = l.user_id
                JOIN feed_posts p  ON p.post_id = l.post_id
                WHERE p.user_id = ? AND u.name = ?
                ORDER BY ABS(TIMESTAMPDIFF(SECOND, l.created_at, ?)) LIMIT 1";
        $make = fn($row) => "feed.php?post=" . (int) $row["a"];
    }

    try {
        $stmt = $conn->prepare($sql);
        $stmt->bind_param("iss", $userId, $name, $createdAt);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        return $row ? $make($row) : null;
    } catch (Throwable $e) {
        // For example the "supports" table has no time column: fall back below
        if ($what === "regret story" && $verb === "found") {
            try {
                $stmt = $conn->prepare("SELECT s.regret_id AS a
                    FROM supports s
                    JOIN users u   ON u.user_id = s.user_id
                    JOIN regrets r ON r.regret_id = s.regret_id
                    WHERE r.user_id = ? AND u.name = ?
                    ORDER BY s.regret_id DESC LIMIT 1");
                $stmt->bind_param("is", $userId, $name);
                $stmt->execute();
                $row = $stmt->get_result()->fetch_assoc();
                $stmt->close();

                return $row ? "regret.php?id=" . (int) $row["a"] : null;
            } catch (Throwable $e2) {
                return null;
            }
        }

        return null;
    }
}