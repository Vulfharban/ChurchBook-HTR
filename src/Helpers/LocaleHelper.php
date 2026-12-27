<?php

declare(strict_types=1);

namespace Genea\ChurchBookHtr\Helpers;

use Fisharebest\Webtrees\I18N;

/**
 * Lightweight locale selector & dictionary translator for ChurchBook HTR:
 * - German (DACH: de, de-DE, de-AT, de-CH, de-LU, de-LI) stays German.
 * - Any other Webtrees language falls back cleanly to English.
 *
 * Translation files live in `resources/lang/de.php` and `resources/lang/en.php`.
 */
final class LocaleHelper
{
    /** @var array<string, array<string, string>> */
    private static array $catalogs = [];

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

    /**
     * Translates a message key using `resources/lang/{de,en}.php`.
     * Fallback chain: current locale -> en -> de -> $key.
     *
     * @param array<string, string|int|float> $params
     */
    public static function tr(string $key, array $params = [], ?string $forceLocale = null): string
    {
        $locale = $forceLocale !== null ? self::resolveLocale($forceLocale) : self::current();
        $msg = self::loadCatalog($locale)[$key]
            ?? self::loadCatalog('en')[$key]
            ?? self::loadCatalog('de')[$key]
            ?? $key;

        if ($params !== []) {
            $replace = [];
            foreach ($params as $k => $v) {
                $replace[':' . $k] = (string) $v;
            }
            $msg = strtr($msg, $replace);
        }
        return $msg;
    }

    /**
     * @return array<string, string>
     */
    private static function loadCatalog(string $locale): array
    {
        if (isset(self::$catalogs[$locale])) {
            return self::$catalogs[$locale];
        }
        $file = dirname(__DIR__, 2) . '/resources/lang/' . $locale . '.php';
        $data = is_file($file) ? require $file : [];
        self::$catalogs[$locale] = is_array($data) ? $data : [];
        return self::$catalogs[$locale];
    }
}
