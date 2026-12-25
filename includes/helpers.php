<?php
// Shared helpers used across user, feed, and admin pages.

if (!defined("AVATAR_DIR")) {
    define("AVATAR_DIR", __DIR__ . "/../uploads/avatars/");
}
if (!defined("AVATAR_MAX_BYTES")) {
    define("AVATAR_MAX_BYTES", 2 * 1024 * 1024); // 2 MB
}
if (!defined("IMAGE_MAX_DIMENSION")) {
    define("IMAGE_MAX_DIMENSION", 4096); // max width or height (px)
}
if (!defined("IMAGE_MAX_PIXELS")) {
    define("IMAGE_MAX_PIXELS", 20_000_000); // 20 megapixels (anti-decompression-bomb)
}
if (!defined("MAX_PASSWORD_BYTES")) {
    define("MAX_PASSWORD_BYTES", 72); // bcrypt effective limit; prevents DoS hashing huge inputs
}

/** "5 minutes ago", "2 days ago" ... */
if (!function_exists("time_ago")) {
    function time_ago(int $seconds): string
    {
        if ($seconds < 60) {
            return "Just now";
        }

        foreach ([
            [31536000, "year"],
            [2592000,  "month"],
            [86400,    "day"],
            [3600,     "hour"],
            [60,       "minute"],
        ] as [$length, $name]) {
            if ($seconds >= $length) {
                $value = intdiv($seconds, $length);
                return $value . " " . $name . ($value === 1 ? "" : "s") . " ago";
            }
        }

        return "Just now";
    }
}

/** Returns safe avatar URL or null. */
if (!function_exists("safe_avatar_url")) {
    function safe_avatar_url(?string $file): ?string
    {
        if ($file && preg_match('/^[a-f0-9]{32}\.(jpg|png|webp)$/', $file)) {
            return "uploads/avatars/" . $file;
        }
        return null;
    }
}

/** Renders an avatar <img> or initial circle. */
if (!function_exists("avatar_html")) {
    function avatar_html(string $name, ?string $pictureFile, string $class = "avatar"): string
    {
        $url = safe_avatar_url($pictureFile);
        if ($url !== null) {
            return '<img class="' . htmlspecialchars($class) . '" src="'
                . htmlspecialchars($url) . '" alt="' . htmlspecialchars($name) . '">';
        }
        $initial = htmlspecialchars(mb_strtoupper(mb_substr($name, 0, 1)) ?: "U");
        return '<span class="' . htmlspecialchars($class) . ' initial">' . $initial . '</span>';
    }
}

/**
 * Re-encodes an uploaded image via GD to strip EXIF/GPS metadata and guard
 * against decompression bombs and polyglot payloads.
 */
if (!function_exists("save_sanitized_image")) {
    function save_sanitized_image(
        array $file,
        string $destDir,
        int $maxBytes,
        int $maxWidth,
        string &$error,
        string $label = "Image"
    ): ?string {
        $code = $file["error"] ?? UPLOAD_ERR_NO_FILE;

        if ($code === UPLOAD_ERR_NO_FILE) {
            return null;
        }

        $maxMb = max(1, (int) round($maxBytes / (1024 * 1024)));

        if ($code === UPLOAD_ERR_INI_SIZE || $code === UPLOAD_ERR_FORM_SIZE) {
            $error = $label . " must be {$maxMb} MB or smaller.";
            return null;
        }

        if ($code !== UPLOAD_ERR_OK) {
            $error = $label . " upload failed. Please try again.";
            return null;
        }

        if (($file["size"] ?? 0) > $maxBytes) {
            $error = $label . " must be {$maxMb} MB or smaller.";
            return null;
        }

        if (!is_uploaded_file($file["tmp_name"])) {
            $error = "Invalid upload.";
            return null;
        }

        $info = @getimagesize($file["tmp_name"]);
        $allowed = [
            IMAGETYPE_JPEG => "jpg",
            IMAGETYPE_PNG  => "png",
            IMAGETYPE_WEBP => "webp",
        ];

        if (!$info || !isset($allowed[$info[2]])) {
            $error = $label . " must be a JPG, PNG or WEBP image.";
            return null;
        }

        [$width, $height, $type] = $info;
        if (
            $width < 1 || $height < 1
            || $width > IMAGE_MAX_DIMENSION || $height > IMAGE_MAX_DIMENSION
            || ($width * $height) > IMAGE_MAX_PIXELS
        ) {
            $error = $label . " dimensions are too large (max " . IMAGE_MAX_DIMENSION . "px).";
            return null;
        }

        if (!is_dir($destDir)) {
            mkdir($destDir, 0755, true);
        }

        // Harden upload directory if missing
        $htaccess = rtrim($destDir, "/\\") . "/.htaccess";
        if (!file_exists($htaccess)) {
            file_put_contents(
                $htaccess,
                "Options -Indexes\n"
                . "<FilesMatch \"\\.(php|php[0-9]|phtml|pht|phar|inc|htaccess|htpasswd|cgi|pl|py|sh|svg)$\">\n"
                . "    Require all denied\n"
                . "</FilesMatch>\n"
            );
        }

        $fileName = bin2hex(random_bytes(16)) . "." . $allowed[$type];
        $dest = rtrim($destDir, "/\\") . "/" . $fileName;
        $saved = false;

        $canGd = function_exists("imagecreatefromstring") && function_exists("imagescale");
        if ($canGd && ($type !== IMAGETYPE_WEBP || function_exists("imagewebp"))) {
            $raw = @file_get_contents($file["tmp_name"]);
            $img = $raw !== false ? @imagecreatefromstring($raw) : false;
            unset($raw);

            if ($img) {
                if ($type === IMAGETYPE_JPEG && function_exists("exif_read_data")) {
                    $exif = @exif_read_data($file["tmp_name"]);
                    $angle = [3 => 180, 6 => -90, 8 => 90][$exif["Orientation"] ?? 1] ?? 0;
                    if ($angle !== 0) {
                        $rotated = imagerotate($img, $angle, 0);
                        if ($rotated) {
                            $img = $rotated;
                        }
                    }
                }

                if ($type !== IMAGETYPE_JPEG) {
                    imagealphablending($img, false);
                    imagesavealpha($img, true);
                }

                if (imagesx($img) > $maxWidth) {
                    $scaled = imagescale($img, $maxWidth);
                    if ($scaled) {
                        if ($type !== IMAGETYPE_JPEG) {
                            imagealphablending($scaled, false);
                            imagesavealpha($scaled, true);
                        }
                        $img = $scaled;
                    }
                }

                if ($type === IMAGETYPE_JPEG) {
                    $saved = imagejpeg($img, $dest, 85);
                } elseif ($type === IMAGETYPE_PNG) {
                    $saved = imagepng($img, $dest, 6);
                } else {
                    $saved = imagewebp($img, $dest, 85);
                }
            }
        }

        if (!$saved && !move_uploaded_file($file["tmp_name"], $dest)) {
            $error = "Could not save the " . strtolower($label) . ".";
            return null;
        }

        return $fileName;
    }
}

if (!function_exists("save_profile_picture")) {
    function save_profile_picture(array $file, string &$error): ?string
    {
        return save_sanitized_image($file, AVATAR_DIR, AVATAR_MAX_BYTES, 512, $error, "Profile picture");
    }
}

if (!function_exists("delete_profile_picture")) {
    function delete_profile_picture(?string $fileName): void
    {
        if ($fileName && preg_match('/^[a-f0-9]{32}\.(jpg|png|webp)$/', $fileName)) {
            @unlink(AVATAR_DIR . $fileName);
        }
    }
}

/**
 * Simple file-based IP rate limiter (no schema changes required).
 * Returns true if the request is allowed, false if limit exceeded.
 */
if (!function_exists("rate_limit_allow")) {
    function rate_limit_allow(string $bucket, int $maxHits, int $windowSeconds): bool
    {
        $ip = $_SERVER["REMOTE_ADDR"] ?? "unknown";
        $dir = rtrim(sys_get_temp_dir(), "/\\") . "/regret_rl";

        if (!is_dir($dir)) {
            @mkdir($dir, 0700, true);
        }

        $file = $dir . "/" . hash("sha256", $bucket . "|" . $ip) . ".json";
        $now = time();

        $fp = @fopen($file, "c+");
        if (!$fp) {
            return true; // fail open if temp dir is unwritable
        }

        $allowed = true;
        if (flock($fp, LOCK_EX)) {
            $raw = stream_get_contents($fp);
            $hits = json_decode($raw ?: "[]", true);
            if (!is_array($hits)) {
                $hits = [];
            }

            $hits = array_values(array_filter(
                $hits,
                static fn($ts) => is_int($ts) && ($now - $ts) < $windowSeconds
            ));

            if (count($hits) >= $maxHits) {
                $allowed = false;
            } else {
                $hits[] = $now;
            }

            ftruncate($fp, 0);
            rewind($fp);
            fwrite($fp, json_encode($hits));
            fflush($fp);
            flock($fp, LOCK_UN);
        }

        fclose($fp);
        return $allowed;
    }
}

/** Returns the client IP address truncated to 45 chars (IPv6 max). */
if (!function_exists("client_ip")) {
    function client_ip(): string
    {
        return mb_substr((string) ($_SERVER["REMOTE_ADDR"] ?? ""), 0, 45);
    }
}

/**
 * Safe HMAC secret for password reset & email verification codes.
 * Uses APP_SECRET from mail_config.php / env, falling back to a
 * deterministic host-bound key only if unconfigured.
 */
if (!function_exists("app_hmac_secret")) {
    function app_hmac_secret(): string
    {
        if (defined("APP_SECRET") && APP_SECRET !== "" && !str_starts_with(APP_SECRET, "CHANGE_ME_")) {
            return APP_SECRET;
        }
        $env = getenv("APP_SECRET");
        if (is_string($env) && $env !== "") {
            return $env;
        }
        // Fallback so fresh installs don't crash, though admins should set APP_SECRET
        return hash("sha256", __DIR__ . "|" . (defined("MAIL_PASSWORD") ? MAIL_PASSWORD : ""));
    }
}

/** Checks whether a column exists on a table (cached per request). */
if (!function_exists("db_has_column")) {
    function db_has_column(mysqli $conn, string $table, string $column): bool
    {
        static $cache = [];
        $key = $table . "." . $column;
        if (isset($cache[$key])) {
            return $cache[$key];
        }

        $allowedTables = ["users", "notifications", "feed_posts", "feed_comments", "regrets"];
        if (!in_array($table, $allowedTables, true) || !preg_match('/^[a-z0-9_]+$/', $column)) {
            return $cache[$key] = false;
        }

        try {
            $res = $conn->query("SHOW COLUMNS FROM `{$table}` LIKE '{$column}'");
            return $cache[$key] = ($res && $res->num_rows > 0);
        } catch (Throwable $e) {
            return $cache[$key] = false;
        }
    }
}

/** Builds clean pagination query link keeping existing params. */
if (!function_exists("page_url")) {
    function page_url(string $base, array $params, int $page): string
    {
        $params["page"] = $page;
        return $base . "?" . http_build_query($params);
    }
}
