<?php

declare(strict_types=1);

/**
 * Lightweight zero-dependency test runner for `tests/Unit/*Test.php`.
 * Works immediately without Composer/PHPUnit installed:
 *   php tests/run.php
 */

require __DIR__ . '/bootstrap.php';

final class Assert
{
    public static int $assertions = 0;

    public static function true(bool $cond, string $msg = ''): void
    {
        self::$assertions++;
        if (!$cond) {
            throw new RuntimeException($msg !== '' ? $msg : 'Expected true, got false');
        }
    }

    public static function false(bool $cond, string $msg = ''): void
    {
        self::$assertions++;
        if ($cond) {
            throw new RuntimeException($msg !== '' ? $msg : 'Expected false, got true');
        }
    }

    public static function same(mixed $expected, mixed $actual, string $msg = ''): void
    {
        self::$assertions++;
        if ($expected !== $actual) {
            throw new RuntimeException(
                ($msg !== '' ? $msg . ': ' : '') .
                'Expected ' . var_export($expected, true) . ', got ' . var_export($actual, true)
            );
        }
    }

    public static function contains(string $needle, string $haystack, string $msg = ''): void
    {
        self::$assertions++;
        if (!str_contains($haystack, $needle)) {
            throw new RuntimeException(
                ($msg !== '' ? $msg . ': ' : '') .
                'Expected string to contain ' . var_export($needle, true) . ', got ' . var_export($haystack, true)
            );
        }
    }
}

$files = glob(__DIR__ . '/Unit/*Test.php') ?: [];
sort($files);

$passed = 0;
$failed = 0;

foreach ($files as $file) {
    $fns = require $file;
    $label = basename($file, '.php');
    if (!is_array($fns)) {
        continue;
    }
    foreach ($fns as $name => $fn) {
        try {
            $fn();
            $passed++;
            echo "[PASS] {$label}::{$name}\n";
        } catch (Throwable $e) {
            $failed++;
            echo "[FAIL] {$label}::{$name} — {$e->getMessage()}\n";
        }
    }
}

echo "\nSummary: {$passed} passed, {$failed} failed, " . Assert::$assertions . " assertions.\n";
exit($failed > 0 ? 1 : 0);
