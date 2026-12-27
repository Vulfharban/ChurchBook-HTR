<?php

declare(strict_types=1);

namespace Genea\ChurchBookHtr\Helpers;

use Fisharebest\Webtrees\I18N;

/**
 * Lightweight locale selector for ChurchBook HTR:
 * - German (DACH: de, de-DE, de-AT, de-CH, de-LU, de-LI) stays German.
 * - Any other Webtrees language falls back cleanly to English.
 */
final class LocaleHelper
{
    public static function current(): string
    {
        $tag = '';
        if (class_exists(I18N::class) && method_exists(I18N::class, 'languageTag')) {
            try {
                $tag = strtolower(trim((string) I18N::languageTag()));
            } catch (\Throwable) {
                $tag = '';
            }
        }
        return self::resolveLocale($tag);
    }

    public static function resolveLocale(string $languageTag): string
    {
        $tag = strtolower(str_replace('_', '-', trim($languageTag)));
        if ($tag === 'de' || str_starts_with($tag, 'de-')) {
            return 'de';
        }
        return 'en';
    }

    public static function isGerman(): bool
    {
        return self::current() === 'de';
    }

    public static function t(string $de, string $en): string
    {
        return self::isGerman() ? $de : $en;
    }
}
