<?php

declare(strict_types=1);

namespace Genea\ChurchBookHtr\Domain;

/**
 * Supported church book languages and historical scripts.
 */
final class Languages
{
    public const ALL = [
        'de_kurrent'       => ['label' => 'Deutsch (Kurrent)', 'script' => 'Kurrent', 'lang' => 'de'],
        'de_kurrent_la'    => ['label' => 'Deutsch (Kurrent) + Latein', 'script' => 'Kurrent/Latein', 'lang' => 'de'],
        'de_suetterlin'    => ['label' => 'Deutsch (Sütterlin)', 'script' => 'Sütterlin', 'lang' => 'de'],
        'de_suetterlin_la' => ['label' => 'Deutsch (Sütterlin) + Latein', 'script' => 'Sütterlin/Latein', 'lang' => 'de'],
        'pl'               => ['label' => 'Polnisch', 'script' => 'Polnisch', 'lang' => 'pl'],
        'pl_la'            => ['label' => 'Polnisch + Latein', 'script' => 'Polnisch/Latein', 'lang' => 'pl'],
        'la'               => ['label' => 'Latein', 'script' => 'Latein', 'lang' => 'la'],
        'ru'               => ['label' => 'Russisch (Kyrillisch)', 'script' => 'Kyrillisch', 'lang' => 'ru'],
    ];

    public static function isValid(string $code): bool
    {
        return array_key_exists($code, self::ALL);
    }

    public static function label(string $code): string
    {
        return self::ALL[$code]['label'] ?? $code;
    }

    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        $out = [];
        foreach (self::ALL as $code => $meta) {
            $out[$code] = $meta['label'];
        }
        return $out;
    }
}
