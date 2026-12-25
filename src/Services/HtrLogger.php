<?php

declare(strict_types=1);

namespace Genea\ChurchBookHtr\Services;

/**
 * Lightweight, rotating file logger for ChurchBook HTR (storage/logs/htr.log).
 * Automatically masks potential API keys and keeps the log compact (max 2 MB).
 */
final class HtrLogger
{
    private const MAX_BYTES = 2 * 1024 * 1024;

    public static function logFile(string $pluginRoot): string
    {
        return rtrim($pluginRoot, "/\\") . DIRECTORY_SEPARATOR . 'storage' . DIRECTORY_SEPARATOR . 'logs' . DIRECTORY_SEPARATOR . 'htr.log';
    }

    public static function info(string $pluginRoot, string $area, string $message, array $context = []): void
    {
        self::write($pluginRoot, 'INFO', $area, $message, $context);
    }

    public static function warn(string $pluginRoot, string $area, string $message, array $context = []): void
    {
        self::write($pluginRoot, 'WARN', $area, $message, $context);
    }

    public static function error(string $pluginRoot, string $area, string $message, array $context = []): void
    {
        self::write($pluginRoot, 'ERROR', $area, $message, $context);
    }

    /**
     * @param array<string, mixed> $context
     */
    private static function write(string $pluginRoot, string $level, string $area, string $message, array $context = []): void
    {
        $file = self::logFile($pluginRoot);
        $dir = dirname($file);
        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }

        // Rotate once file exceeds MAX_BYTES
        if (is_file($file) && (@filesize($file) ?: 0) > self::MAX_BYTES) {
            @rename($file, $file . '.1');
        }

        $safeMsg = self::maskSecrets($message);
        $ctxStr = '';
        if ($context !== []) {
            $json = json_encode($context, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            if ($json !== false) {
                $ctxStr = ' ' . self::maskSecrets($json);
            }
        }

        $line = sprintf("[%s] %-5s [%s] %s%s\n", date('Y-m-d H:i:s'), $level, $area, $safeMsg, $ctxStr);
        @file_put_contents($file, $line, FILE_APPEND | LOCK_EX);
    }

    /**
     * Returns the last $maxLines lines of the log file (newest at bottom).
     */
    public static function tail(string $pluginRoot, int $maxLines = 120): string
    {
        $file = self::logFile($pluginRoot);
        if (!is_file($file)) {
            return '';
        }
        $lines = @file($file, FILE_IGNORE_NEW_LINES) ?: [];
        if (count($lines) > $maxLines) {
            $lines = array_slice($lines, -$maxLines);
        }
        return implode("\n", $lines);
    }

    public static function clear(string $pluginRoot): void
    {
        $file = self::logFile($pluginRoot);
        if (is_file($file)) {
            @unlink($file);
        }
    }

    private static function maskSecrets(string $text): string
    {
        $text = (string) preg_replace('/AIza[0-9A-Za-z\-_]{20,}/', 'AIza***', $text);
        $text = (string) preg_replace('/(Bearer\s+)[A-Za-z0-9\-_\.]{12,}/i', '$1***', $text);
        return $text;
    }
}
