<?php

declare(strict_types=1);

namespace Genea\ChurchBookHtr\Domain;

/**
 * Page layout archetypes for church book scans.
 */
final class LayoutTypes
{
    public const ALL = [
        'auto'      => 'Automatisch erkennen',
        'single'    => 'Einzelseite (1 Spalte)',
        'double_lr' => 'Doppelseite (Links / Rechts)',
        'two_col'   => 'Zweispaltig je Seite',
        'blocks'    => 'Nebeneinanderliegende Blöcke',
        'free'      => 'Frei / Unstrukturiert',
    ];

    public static function isValid(string $code): bool
    {
        return array_key_exists($code, self::ALL);
    }

    public static function label(string $code): string
    {
        return self::ALL[$code] ?? $code;
    }

    /**
     * @return array<string, string>
     */
    public static function options(bool $includeAuto = true): array
    {
        if ($includeAuto) {
            return self::ALL;
        }
        $copy = self::ALL;
        unset($copy['auto']);
        return $copy;
    }
}
