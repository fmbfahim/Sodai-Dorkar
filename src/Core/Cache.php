<?php

namespace Core;

/**
 * High-Speed Two-Tier Cache (L1 In-Memory + L2 Atomic File Cache)
 * Supports namespaced buckets for targeted invalidation (settings, categories, catalog, etc.)
 */
class Cache {
    private static array $memory = [];
    private static ?string $cacheDir = null;

    private static function dir(): string {
        if (self::$cacheDir === null) {
            self::$cacheDir = dirname(__DIR__, 2) . '/storage/cache';
        }
        if (!is_dir(self::$cacheDir)) {
            @mkdir(self::$cacheDir, 0755, true);
        }
        return self::$cacheDir;
    }

    private static function filePath(string $key, string $bucket = 'default'): string {
        $safeBucket = preg_replace('/[^a-zA-Z0-9_-]/', '', $bucket) ?: 'default';
        $bucketDir = self::dir() . '/' . $safeBucket;
        if (!is_dir($bucketDir)) {
            @mkdir($bucketDir, 0755, true);
        }
        return $bucketDir . '/' . hash('sha256', $key) . '.cache';
    }

    /**
     * Get an item from cache (L1 memory -> L2 file)
     */
    public static function get(string $key, string $bucket = 'default', $default = null) {
        $memKey = $bucket . ':' . $key;
        if (array_key_exists($memKey, self::$memory)) {
            return self::$memory[$memKey];
        }

        $path = self::filePath($key, $bucket);
        if (!file_exists($path)) {
            return $default;
        }

        $raw = @file_get_contents($path);
        if ($raw === false || $raw === '') {
            return $default;
        }

        $payload = @unserialize($raw);
        if (!is_array($payload) || !isset($payload['exp']) || !array_key_exists('val', $payload)) {
            @unlink($path);
            return $default;
        }

        if ($payload['exp'] > 0 && time() > $payload['exp']) {
            @unlink($path);
            return $default;
        }

        self::$memory[$memKey] = $payload['val'];
        return $payload['val'];
    }

    /**
     * Store an item in cache atomically
     */
    public static function set(string $key, $value, int $ttlSeconds = 300, string $bucket = 'default'): bool {
        $memKey = $bucket . ':' . $key;
        self::$memory[$memKey] = $value;

        $path = self::filePath($key, $bucket);
        $payload = serialize([
            'exp' => $ttlSeconds > 0 ? (time() + $ttlSeconds) : 0,
            'val' => $value,
        ]);

        // Atomic write: write to temp file then rename so concurrent readers never see half-written files
        $tmp = $path . '.' . uniqid('tmp_', true);
        if (@file_put_contents($tmp, $payload, LOCK_EX) !== false) {
            if (@rename($tmp, $path)) {
                return true;
            }
            @unlink($tmp);
        }

        return @file_put_contents($path, $payload, LOCK_EX) !== false;
    }

    /**
     * Fetch from cache or compute and store via callback
     */
    public static function remember(string $key, int $ttlSeconds, callable $callback, string $bucket = 'default') {
        $sentinel = new \stdClass();
        $cached = self::get($key, $bucket, $sentinel);
        if ($cached !== $sentinel) {
            return $cached;
        }

        $value = $callback();
        self::set($key, $value, $ttlSeconds, $bucket);
        return $value;
    }

    /**
     * Delete a single cached key
     */
    public static function forget(string $key, string $bucket = 'default'): void {
        unset(self::$memory[$bucket . ':' . $key]);
        $path = self::filePath($key, $bucket);
        if (file_exists($path)) {
            @unlink($path);
        }
    }

    /**
     * Clear all cached entries within a bucket (e.g., 'catalog', 'categories', 'settings')
     */
    public static function flushBucket(string $bucket): void {
        $prefix = $bucket . ':';
        foreach (array_keys(self::$memory) as $k) {
            if (strpos($k, $prefix) === 0) {
                unset(self::$memory[$k]);
            }
        }

        $safeBucket = preg_replace('/[^a-zA-Z0-9_-]/', '', $bucket) ?: 'default';
        $bucketDir = self::dir() . '/' . $safeBucket;
        if (!is_dir($bucketDir)) {
            return;
        }

        foreach (glob($bucketDir . '/*.cache') ?: [] as $file) {
            @unlink($file);
        }
    }

    /**
     * Clear all application caches
     */
    public static function flushAll(): int {
        self::$memory = [];
        $count = 0;
        $baseDir = self::dir();
        if (!is_dir($baseDir)) {
            return 0;
        }

        $it = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($baseDir, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($it as $item) {
            if ($item->isFile() && substr($item->getFilename(), -6) === '.cache') {
                if (@unlink($item->getPathname())) {
                    $count++;
                }
            }
        }
        return $count;
    }

    /**
     * Run a one-time schema check/DDL guard using a persistent flag file (never runs on normal traffic)
     */
    public static function runSchemaOnce(string $name, callable $callback): void {
        static $ranInMemory = [];
        if (isset($ranInMemory[$name])) {
            return;
        }
        $ranInMemory[$name] = true;

        $safeName = preg_replace('/[^a-zA-Z0-9_-]/', '', $name) ?: 'schema';
        $flagFile = self::dir() . '/schema_' . $safeName . '.flag';
        if (file_exists($flagFile)) {
            return;
        }

        try {
            $callback();
            @file_put_contents($flagFile, (string)time(), LOCK_EX);
        } catch (\Throwable $e) {
            error_log("Cache::runSchemaOnce({$safeName}) error: " . $e->getMessage());
        }
    }

    /**
     * Convenience helper to invalidate storefront catalog caches after admin updates
     */
    public static function invalidateStorefront(): void {
        self::flushBucket('catalog');
        self::flushBucket('categories');
        self::flushBucket('settings');
        self::flushBucket('notifications');
    }

    /**
     * Get cache stats (file count & total KB) for Admin UI
     */
    public static function stats(): array {
        $baseDir = self::dir();
        $files = 0;
        $bytes = 0;
        if (is_dir($baseDir)) {
            $it = new \RecursiveIteratorIterator(
                new \RecursiveDirectoryIterator($baseDir, \FilesystemIterator::SKIP_DOTS)
            );
            foreach ($it as $item) {
                if ($item->isFile() && substr($item->getFilename(), -6) === '.cache') {
                    $files++;
                    $bytes += (int)$item->getSize();
                }
            }
        }
        return [
            'files' => $files,
            'size_kb' => round($bytes / 1024, 1),
        ];
    }
}
