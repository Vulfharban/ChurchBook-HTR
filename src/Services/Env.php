<?php

declare(strict_types=1);

namespace Genea\ChurchBookHtr\Services;

/**
 * Minimal zero-dependency .env reader for plugin configuration.
 */
final class Env
{
    /** @var array<string, array<string, string>> */
    private static array $cache = [];

    public static function get(string $pluginRoot, string $key, string $default = ''): string
    {
        $fromProcess = getenv($key);
        if (is_string($fromProcess) && $fromProcess !== '') {
            return $fromProcess;
        }

        $root = rtrim(str_replace('\\', '/', $pluginRoot), '/');
        if (!isset(self::$cache[$root])) {
            self::$cache[$root] = self::loadFile($root . '/.env');
        }

        return self::$cache[$root][$key] ?? $default;
    }

    public static function hasEnvFile(string $pluginRoot): bool
    {
        return is_file(rtrim(str_replace('\\', '/', $pluginRoot), '/') . '/.env');
    }

    /**
     * @return array<string, string>
     */
    private static function loadFile(string $path): array
    {
        if (!is_file($path)) {
            return [];
        }
        $lines = @file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [];
        $vars = [];
        foreach ($lines as $line) {
            $line = trim($line);
            if ($line === '' || str_starts_with($line, '#') || !str_contains($line, '=')) {
                continue;
            }
            [$k, $v] = explode('=', $line, 2);
            $k = trim($k);
            $v = trim($v);
            if ($v !== '' && (($v[0] === '"' && str_ends_with($v, '"')) || ($v[0] === "'" && str_ends_with($v, "'")))) {
                $v = substr($v, 1, -1);
            }
            if ($k !== '') {
                $vars[$k] = $v;
            }
        }
        return $vars;
    }
}
