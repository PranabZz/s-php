<?php

namespace Sphp\Core;

class Request
{
    private static ?array $cachedJson = null;

    public static function method(): string
    {
        $method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
        if ($method === 'POST') {
            $override = $_POST['_method'] ?? $_SERVER['HTTP_X_HTTP_METHOD_OVERRIDE'] ?? null;
            if (is_string($override)) {
                $upper = strtoupper(trim($override));
                if (in_array($upper, ['PUT', 'PATCH', 'DELETE'], true)) {
                    return $upper;
                }
            }
        }
        return $method;
    }

    public static function path(): string
    {
        return strtok($_SERVER['REQUEST_URI'] ?? '/', '?') ?: '/';
    }

    public static function query(?string $key = null, mixed $default = null): mixed
    {
        if ($key === null) {
            return $_GET;
        }
        return $_GET[$key] ?? $default;
    }

    public static function json(): array
    {
        if (self::$cachedJson !== null) {
            return self::$cachedJson;
        }
        $contentType = strtolower((string) ($_SERVER['CONTENT_TYPE'] ?? ''));
        if (!str_contains($contentType, 'application/json')) {
            return [];
        }
        $raw = file_get_contents('php://input');
        if (!is_string($raw) || trim($raw) === '') {
            return [];
        }
        $decoded = json_decode($raw, true);
        return self::$cachedJson = is_array($decoded) ? $decoded : [];
    }

    public static function resetCache(): void
    {
        self::$cachedJson = null;
    }

    public static function all(): array
    {
        return array_merge($_GET, $_POST, self::json());
    }

    public static function input(?string $key = null, mixed $default = null): mixed
    {
        $data = self::all();
        if ($key === null) {
            return $data;
        }
        return $data[$key] ?? $default;
    }

    public static function only(array $keys): array
    {
        $data = self::all();
        $out = [];
        foreach ($keys as $key) {
            if (array_key_exists($key, $data)) {
                $out[$key] = $data[$key];
            }
        }
        return $out;
    }

    public static function file(string $key): ?array
    {
        return isset($_FILES[$key]) && ($_FILES[$key]['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE
            ? $_FILES[$key]
            : null;
    }

    public static function header(string $name, mixed $default = null): mixed
    {
        $serverKey = 'HTTP_' . strtoupper(str_replace('-', '_', $name));
        if (isset($_SERVER[$serverKey])) {
            return $_SERVER[$serverKey];
        }
        if (function_exists('getallheaders')) {
            foreach (getallheaders() as $k => $v) {
                if (strcasecmp((string) $k, $name) === 0) {
                    return $v;
                }
            }
        }
        return $default;
    }

    public static function bearerToken(): ?string
    {
        $auth = (string) self::header('Authorization', '');
        if (preg_match('/^Bearer\s+(.+)$/i', trim($auth), $m)) {
            return trim($m[1]);
        }
        return null;
    }

    public static function expectsJson(): bool
    {
        return ErrorHandler::isJsonRequest();
    }

    public static function validate(array $rules, ?Database $db = null): array
    {
        return Validator::make(self::all(), $rules, $db);
    }

    /**
     * Backwards-compatible helper returning POST/JSON payload (or GET on GET requests).
     */
    public static function request(): array
    {
        $method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
        if (in_array($method, ['POST', 'PUT', 'PATCH', 'DELETE'], true)) {
            $json = self::json();
            return !empty($json) ? $json : $_POST;
        }
        return $_GET;
    }
}
