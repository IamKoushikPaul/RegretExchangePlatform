<?php
// Hardened session startup and security headers.
// Safe to require_once multiple times and before/after session_start().

if (!function_exists("is_https_request")) {
    function is_https_request(): bool
    {
        return (!empty($_SERVER["HTTPS"]) && $_SERVER["HTTPS"] !== "off")
            || (($_SERVER["HTTP_X_FORWARDED_PROTO"] ?? "") === "https")
            || ((int) ($_SERVER["SERVER_PORT"] ?? 0) === 443);
    }
}

if (!function_exists("is_ajax_request")) {
    function is_ajax_request(): bool
    {
        if (($_SERVER["HTTP_X_REQUESTED_WITH"] ?? "") === "XMLHttpRequest") {
            return true;
        }
        $script = basename($_SERVER["SCRIPT_NAME"] ?? "");
        return $script === "feed_api.php";
    }
}

if (!function_exists("send_security_headers")) {
    function send_security_headers(): void
    {
        if (headers_sent()) {
            return;
        }

        header("X-Frame-Options: DENY");
        header("X-Content-Type-Options: nosniff");
        header("Referrer-Policy: strict-origin-when-cross-origin");
        header("Permissions-Policy: geolocation=(), microphone=(), camera=()");

        if (is_https_request()) {
            header("Strict-Transport-Security: max-age=31536000; includeSubDomains");
        }
    }
}

if (!function_exists("start_secure_session")) {
    function start_secure_session(): void
    {
        send_security_headers();

        if (session_status() === PHP_SESSION_ACTIVE) {
            return;
        }

        $secure = is_https_request();
        $params = session_get_cookie_params();

        session_set_cookie_params([
            "lifetime" => 0,
            "path"     => $params["path"] ?: "/",
            "domain"   => $params["domain"] ?: "",
            "secure"   => $secure,
            "httponly" => true,
            "samesite" => "Lax",
        ]);

        ini_set("session.use_strict_mode", "1");
        ini_set("session.use_only_cookies", "1");

        session_start();
    }
}

if (!function_exists("destroy_session_and_cookie")) {
    function destroy_session_and_cookie(): void
    {
        $_SESSION = [];

        if (ini_get("session.use_cookies")) {
            $params = session_get_cookie_params();
            setcookie(
                session_name(),
                "",
                [
                    "expires"  => time() - 42000,
                    "path"     => $params["path"] ?: "/",
                    "domain"   => $params["domain"] ?: "",
                    "secure"   => (bool) $params["secure"],
                    "httponly" => true,
                    "samesite" => $params["samesite"] ?: "Lax",
                ]
            );
        }

        if (session_status() === PHP_SESSION_ACTIVE) {
            session_destroy();
        }
    }
}

// Auto-apply security headers whenever included
send_security_headers();
