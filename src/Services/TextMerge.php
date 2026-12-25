<?php

declare(strict_types=1);

namespace Genea\ChurchBookHtr\Services;

/**
 * Safely merges AI HTR output into existing user transcriptions WITHOUT ever
 * deleting or overwriting user-confirmed words.
 *
 * Only tokens containing uncertainty markers ('[?]', '[??]', '...', '...?', or 'Wort?')
 * are candidates for replacement when the AI provides a clean, non-uncertain token
 * at the aligned position.
 */
final class TextMerge
{
    /**
     * Checks whether a single whitespace-delimited token is an uncertainty placeholder.
     */
    public static function isUncertainToken(string $token): bool
    {
        $t = trim($token);
        if ($t === '') {
            return false;
        }
        return str_contains($t, '[?]')
            || str_contains($t, '[??]')
            || str_contains($t, '...')
            || (bool) preg_match('/\S+\?(?=[.,;:!\)\]]*$)/u', $t);
    }

    /**
     * Checks whether a text contains at least one uncertain token.
     */
    public static function hasUncertainTokens(string $text): bool
    {
        $tokens = preg_split('/\s+/u', trim($text), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        foreach ($tokens as $tok) {
            if (self::isUncertainToken($tok)) {
                return true;
            }
        }
        return false;
    }

    /**
     * Replaces ONLY uncertain tokens in $userText using aligned non-uncertain tokens from $aiText.
     *
     * @return array{merged:string, replaced:array<int, array{from:string, to:string}>, skipped:int}
     */
    public static function mergeUncertainWords(string $userText, string $aiText): array
    {
        $userTrim = trim($userText);
        if ($userTrim === '') {
            return ['merged' => trim($aiText), 'replaced' => [], 'skipped' => 0];
        }
        if (!self::hasUncertainTokens($userText) || trim($aiText) === '') {
            return ['merged' => $userText, 'replaced' => [], 'skipped' => 0];
        }

        $userLines = preg_split('/\r\n|\r|\n/', $userText) ?: [];
        $aiLines   = preg_split('/\r\n|\r|\n/', $aiText) ?: [];

        $mergedLines = [];
        $replaced = [];
        $skipped = 0;

        foreach ($userLines as $li => $uLine) {
            if (!self::hasUncertainTokens($uLine)) {
                $mergedLines[] = $uLine;
                continue;
            }
            $aLine = $aiLines[$li] ?? '';
            if (trim($aLine) === '') {
                $mergedLines[] = $uLine;
                continue;
            }

            // Tokenize keeping exact whitespace separators from user line
            $uParts = preg_split('/(\s+)/u', $uLine, -1, PREG_SPLIT_DELIM_CAPTURE) ?: [];
            $uWords = [];
            $uPartIdx = [];
            foreach ($uParts as $pi => $part) {
                if ($part !== '' && !preg_match('/^\s+$/u', $part)) {
                    $uWords[] = $part;
                    $uPartIdx[] = $pi;
                }
            }
            $aWords = preg_split('/\s+/u', trim($aLine), -1, PREG_SPLIT_NO_EMPTY) ?: [];

            foreach ($uWords as $wi => $word) {
                if (!self::isUncertainToken($word)) {
                    continue;
                }
                $candidate = self::findAlignedAiToken($uWords, $wi, $aWords);
                if ($candidate === null || self::isUncertainToken($candidate)) {
                    $skipped++;
                    continue;
                }

                // Preserve trailing punctuation from user token (e.g. "Sophir?," -> "Sophia,")
                $cleanCandidate = rtrim($candidate, ".,;:!");
                $trailing = '';
                if (preg_match('/([.,;:!]+)$/u', $word, $pm)) {
                    $trailing = $pm[1];
                }
                $replacement = $cleanCandidate . $trailing;
                if ($replacement === '' || $replacement === $word) {
                    $skipped++;
                    continue;
                }

                $uParts[$uPartIdx[$wi]] = $replacement;
                $replaced[] = ['from' => $word, 'to' => $replacement];
            }

            $mergedLines[] = implode('', $uParts);
        }

        return [
            'merged'   => implode("\n", $mergedLines),
            'replaced' => $replaced,
            'skipped'  => $skipped,
        ];
    }

    /**
     * Finds the best matching AI word for uncertain word at index $wi in $uWords:
     * 1. Prefer exact surrounding context anchor (previous AND next word match).
     * 2. Fallback to previous OR next word anchor match.
     * 3. Final fallback to same word index if line lengths match closely (<= 2 diff).
     *
     * @param array<int, string> $uWords
     * @param array<int, string> $aWords
     */
    private static function findAlignedAiToken(array $uWords, int $wi, array $aWords): ?string
    {
        $aCount = count($aWords);
        if ($aCount === 0) {
            return null;
        }
        $norm = static fn(string $s): string => mb_strtolower(trim($s, ".,;:!?()[]\"'"), 'UTF-8');

        $prevAnchor = ($wi > 0 && !self::isUncertainToken($uWords[$wi - 1])) ? $norm($uWords[$wi - 1]) : '';
        $nextAnchor = ($wi + 1 < count($uWords) && !self::isUncertainToken($uWords[$wi + 1])) ? $norm($uWords[$wi + 1]) : '';

        // 1) Both neighbors match
        if ($prevAnchor !== '' && $nextAnchor !== '') {
            for ($ai = 1; $ai < $aCount - 1; $ai++) {
                if ($norm($aWords[$ai - 1]) === $prevAnchor && $norm($aWords[$ai + 1]) === $nextAnchor) {
                    return $aWords[$ai];
                }
            }
        }
        // 2) Previous anchor matches
        if ($prevAnchor !== '') {
            for ($ai = 0; $ai < $aCount - 1; $ai++) {
                if ($norm($aWords[$ai]) === $prevAnchor) {
                    return $aWords[$ai + 1];
                }
            }
        }
        // 3) Next anchor matches
        if ($nextAnchor !== '') {
            for ($ai = 1; $ai < $aCount; $ai++) {
                if ($norm($aWords[$ai]) === $nextAnchor) {
                    return $aWords[$ai - 1];
                }
            }
        }
        // 4) Positional fallback when line lengths are similar
        if (abs(count($uWords) - $aCount) <= 2 && isset($aWords[$wi])) {
            return $aWords[$wi];
        }
        return null;
    }
}
