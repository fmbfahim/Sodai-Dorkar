<?php

namespace Core;

/**
 * Central Security Utility:
 * - Force HTTPS (301) on production domains (skips localhost / 127.0.0.1)
 * - HTTP Security Headers (HSTS, X-Frame-Options, X-Content-Type-Options, Referrer-Policy, Permissions-Policy)
 * - Safe Image Upload Validator (MIME + getimagesize + polyglot scan + safe randomized extension)
 * - File-Based Login Rate Limiter (Brute-Force Protection)
 * - Strict Same-Origin URL Validator (Anti-Open-Redirect)
 */
class Security {

    /**
     * Check whether the current host is a local development host
     */
    public static function isLocalHost(): bool {
        $host = strtolower(explode(':', $_SERVER['HTTP_HOST'] ?? '')[0]);
        return in_array($host, ['localhost', '127.0.0.1', '::1', ''], true)
            || str_ends_with($host, '.local')
            || str_ends_with($host, '.test');
    }

    /**
     * Check if the current request is served over HTTPS
     */
    public static function isHttps(): bool {
        return (!empty($_SERVER['HTTPS']) && strtolower((string)$_SERVER['HTTPS']) !== 'off')
            || (!empty($_SERVER['HTTP_X_FORWARDED_PROTO']) && strtolower((string)$_SERVER['HTTP_X_FORWARDED_PROTO']) === 'https')
            || (!empty($_SERVER['HTTP_X_FORWARDED_SSL']) && strtolower((string)$_SERVER['HTTP_X_FORWARDED_SSL']) === 'on')
            || (!empty($_SERVER['SERVER_PORT']) && (int)$_SERVER['SERVER_PORT'] === 443);
    }

    /**
     * Enforce HTTPS (301 Permanent Redirect) on production GET/HEAD requests
     */
    public static function enforceHttps(): void {
        if (PHP_SAPI === 'cli' || self::isLocalHost() || self::isHttps()) {
            return;
        }
        $method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
        if (!in_array($method, ['GET', 'HEAD'], true)) {
            return;
        }
        $host = preg_replace('/[^a-zA-Z0-9.\-:]/', '', $_SERVER['HTTP_HOST'] ?? '');
        $uri  = $_SERVER['REQUEST_URI'] ?? '/';
        if (!empty($host)) {
            header('HTTP/1.1 301 Moved Permanently');
            header('Location: https://' . $host . $uri, true, 301);
            exit;
        }
    }

    /**
     * Send hardened HTTP security headers and suppress PHP version disclosure
     */
    public static function sendSecurityHeaders(): void {
        if (PHP_SAPI === 'cli' || headers_sent()) {
            return;
        }

        // Hide PHP/server version disclosure
        @header_remove('X-Powered-By');
        @header_remove('Server');

        // Prevent MIME-type sniffing & clickjacking
        header('X-Content-Type-Options: nosniff');
        header('X-Frame-Options: SAMEORIGIN');
        header('Referrer-Policy: strict-origin-when-cross-origin');
        header('Permissions-Policy: camera=(), microphone=(self), geolocation=(self), payment=()');
        header('X-XSS-Protection: 0');

        // Enable HSTS when served over HTTPS on production domains
        if (self::isHttps() && !self::isLocalHost()) {
            header('Strict-Transport-Security: max-age=31536000; includeSubDomains');
        }
    }

    /**
     * Get the real client IP address safely
     */
    public static function clientIp(): string {
        $ip = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
        if (!empty($_SERVER['HTTP_CF_CONNECTING_IP']) && filter_var($_SERVER['HTTP_CF_CONNECTING_IP'], FILTER_VALIDATE_IP)) {
            $ip = $_SERVER['HTTP_CF_CONNECTING_IP'];
        }
        return filter_var($ip, FILTER_VALIDATE_IP) ? $ip : '0.0.0.0';
    }

    /**
     * Strictly validate that a redirect URL belongs to the exact same origin
     */
    public static function isSafeSameOriginUrl(string $url): bool {
        $url = trim($url);
        if ($url === '' || strpos($url, "\r") !== false || strpos($url, "\n") !== false) {
            return false;
        }
        // Relative path starting with single '/' (not '//evil.com')
        if ($url[0] === '/' && ($url === '/' || $url[1] !== '/')) {
            return true;
        }
        $parsed = parse_url($url);
        if (!$parsed || empty($parsed['host'])) {
            return false;
        }
        $scheme = strtolower($parsed['scheme'] ?? '');
        if (!in_array($scheme, ['http', 'https'], true)) {
            return false;
        }
        $currentHost = strtolower(explode(':', $_SERVER['HTTP_HOST'] ?? '')[0]);
        $targetHost  = strtolower($parsed['host']);
        return $currentHost !== '' && $targetHost === $currentHost;
    }

    /**
     * Hardened Image Upload Handler:
     * - Verifies real MIME type via finfo + getimagesize
     * - Rejects PHP/script polyglot payloads inside image bytes
     * - Never trusts user-supplied filename or extension
     * - Writes with safe randomized filename & 0644 permissions
     *
     * @return string|null Saved filename (basename only) or null if invalid
     */
    public static function saveUploadedImage(array $file, string $targetDir, string $prefix = 'img', int $maxBytes = 5242880): ?string {
        if (empty($file['tmp_name']) || !isset($file['error']) || (int)$file['error'] !== UPLOAD_ERR_OK) {
            return null;
        }
        if (!is_uploaded_file($file['tmp_name'])) {
            return null;
        }
        $size = isset($file['size']) ? (int)$file['size'] : (int)@filesize($file['tmp_name']);
        if ($size <= 0 || $size > $maxBytes) {
            return null;
        }

        $mimeToExt = [
            'image/jpeg' => 'jpg',
            'image/png'  => 'png',
            'image/webp' => 'webp',
            'image/gif'  => 'gif',
        ];

        $mime = '';
        if (function_exists('finfo_open')) {
            $finfo = @finfo_open(FILEINFO_MIME_TYPE);
            if ($finfo) {
                $mime = (string)@finfo_file($finfo, $file['tmp_name']);
                @finfo_close($finfo);
            }
        }
        if ($mime === '' && function_exists('mime_content_type')) {
            $mime = (string)@mime_content_type($file['tmp_name']);
        }

        if (!isset($mimeToExt[$mime])) {
            return null;
        }

        // Verify valid image dimensions/structure via getimagesize
        $imgInfo = @getimagesize($file['tmp_name']);
        if ($imgInfo === false || empty($imgInfo['mime']) || !isset($mimeToExt[$imgInfo['mime']])) {
            return null;
        }

        // Polyglot defense: scan for embedded PHP/HTML script tags inside file content
        $rawHead = @file_get_contents($file['tmp_name'], false, null, 0, 65536);
        if ($rawHead !== false && preg_match('/<\?php|<\?=|<script\b/i', $rawHead)) {
            return null;
        }

        $safeExt = $mimeToExt[$imgInfo['mime']];
        $safePrefix = preg_replace('/[^a-zA-Z0-9_-]/', '', $prefix) ?: 'img';

        $targetDir = rtrim($targetDir, "/\\") . DIRECTORY_SEPARATOR;
        if (!is_dir($targetDir)) {
            @mkdir($targetDir, 0755, true);
        }

        try {
            $rand = bin2hex(random_bytes(6));
        } catch (\Throwable $e) {
            $rand = substr(md5(uniqid('', true)), 0, 12);
        }

        $fileName = $safePrefix . '_' . time() . '_' . $rand . '.' . $safeExt;
        $destPath = $targetDir . $fileName;

        if (@move_uploaded_file($file['tmp_name'], $destPath)) {
            @chmod($destPath, 0644);
            return $fileName;
        }

        return null;
    }

    /**
     * File-based Brute-Force Rate Limiter
     */
    private static function rateLimitPath(string $bucket, string $identifier): string {
        $dir = dirname(__DIR__, 2) . '/storage/rate_limits';
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }
        $key = hash('sha256', $bucket . '|' . $identifier);
        return $dir . '/' . $key . '.json';
    }

    /**
     * Check if a client/account is temporarily locked out due to too many failed attempts
     * @return array{blocked: bool, retry_after: int, attempts: int}
     */
    public static function checkRateLimit(string $bucket, string $identifier, int $maxAttempts = 6, int $windowSeconds = 900): array {
        $path = self::rateLimitPath($bucket, $identifier);
        $now = time();
        $attempts = [];

        if (file_exists($path)) {
            $raw = @file_get_contents($path);
            $decoded = $raw ? json_decode($raw, true) : null;
            if (is_array($decoded)) {
                foreach ($decoded as $ts) {
                    if (is_int($ts) && ($now - $ts) < $windowSeconds) {
                        $attempts[] = $ts;
                    }
                }
            }
        }

        if (count($attempts) >= $maxAttempts) {
            $oldest = min($attempts);
            $retryAfter = max(1, $windowSeconds - ($now - $oldest));
            return ['blocked' => true, 'retry_after' => $retryAfter, 'attempts' => count($attempts)];
        }

        return ['blocked' => false, 'retry_after' => 0, 'attempts' => count($attempts)];
    }

    /**
     * Record a failed attempt for rate limiting
     */
    public static function recordRateLimitAttempt(string $bucket, string $identifier, int $windowSeconds = 900): void {
        $path = self::rateLimitPath($bucket, $identifier);
        $now = time();
        $attempts = [];

        if (file_exists($path)) {
            $raw = @file_get_contents($path);
            $decoded = $raw ? json_decode($raw, true) : null;
            if (is_array($decoded)) {
                foreach ($decoded as $ts) {
                    if (is_int($ts) && ($now - $ts) < $windowSeconds) {
                        $attempts[] = $ts;
                    }
                }
            }
        }

        $attempts[] = $now;
        @file_put_contents($path, json_encode($attempts), LOCK_EX);
    }

    /**
     * Clear failed attempts after successful login
     */
    public static function clearRateLimit(string $bucket, string $identifier): void {
        $path = self::rateLimitPath($bucket, $identifier);
        if (file_exists($path)) {
            @unlink($path);
        }
    }
}
