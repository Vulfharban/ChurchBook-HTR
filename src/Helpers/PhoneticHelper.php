<?php

declare(strict_types=1);

namespace Genea\ChurchBookHtr\Helpers;

/**
 * Kölner Phonetik (Cologne Phonetics) helper adapted from `webtrees-datencheck-plugin`.
 * Matches historical German spelling variations (e.g. Schmidt/Schmitt/Schmid, Meyer/Meier/Maier).
 */
final class PhoneticHelper
{
    public static function cologneEncode(string $text): string
    {
        if ($text === '') {
            return '';
        }

        $text = mb_strtoupper($text, 'UTF-8');
        $text = (string) preg_replace('/[^A-ZÄÖÜ]/u', '', $text);
        if ($text === '') {
            return '';
        }

        $text = str_replace(['Ä', 'Ö', 'Ü'], ['AE', 'OE', 'UE'], $text);
        $len = mb_strlen($text, 'UTF-8');
        $code = '';

        for ($i = 0; $i < $len; $i++) {
            $char = mb_substr($text, $i, 1, 'UTF-8');
            $prev = $i > 0 ? mb_substr($text, $i - 1, 1, 'UTF-8') : '';
            $next = $i < $len - 1 ? mb_substr($text, $i + 1, 1, 'UTF-8') : '';
            $digit = self::encodeChar($char, $prev, $next);
            if ($digit !== '' && ($code === '' || substr($code, -1) !== $digit)) {
                $code .= $digit;
            }
        }

        if (strlen($code) > 1) {
            $code = substr($code, 0, 1) . str_replace('0', '', substr($code, 1));
        }

        return $code;
    }

    private static function encodeChar(string $char, string $prev, string $next): string
    {
        return match ($char) {
            'A', 'E', 'I', 'J', 'O', 'U', 'Y' => '0',
            'B' => '1',
            'P' => $next === 'H' ? '3' : '1',
            'D', 'T' => in_array($next, ['C', 'S', 'Z'], true) ? '8' : '2',
            'F', 'V', 'W' => '3',
            'G', 'K', 'Q' => '4',
            'C' => ($prev === '')
                ? (in_array($next, ['A', 'H', 'K', 'L', 'O', 'Q', 'R', 'U', 'X'], true) ? '4' : '8')
                : ((in_array($prev, ['S', 'Z'], true))
                    ? '8'
                    : (in_array($next, ['A', 'H', 'K', 'O', 'Q', 'U', 'X'], true) ? '4' : '8')),
            'X' => in_array($prev, ['C', 'K', 'Q'], true) ? '8' : '48',
            'L' => '5',
            'M', 'N' => '6',
            'R' => '7',
            'S', 'Z' => '8',
            default => '',
        };
    }
}
