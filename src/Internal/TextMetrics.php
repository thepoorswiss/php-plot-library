<?php

declare(strict_types=1);

namespace PoorSwiss\Charts\Internal;

/**
 * Estimates rendered text width without a font file (no GD/Imagick needed).
 * Widths are tuned for common sans-serif system fonts and err slightly wide.
 *
 * @internal
 */
final class TextMetrics
{
    public static function width(string $text, float $fontSize, bool $bold = false): float
    {
        $units = 0.0;
        $chars = mb_str_split(Svg::decode($text));

        foreach ($chars as $char) {
            $units += match (true) {
                str_contains("il.,:;'|!’`", $char) => 0.28,
                str_contains('fjrtI()[] -', $char) => 0.36,
                str_contains('mwMW%@', $char) => 0.88,
                ctype_digit($char) => 0.58,
                ctype_upper($char) => 0.68,
                default => 0.56,
            };
        }

        return $units * $fontSize * ($bold ? 1.07 : 1.0);
    }

    /**
     * Breaks text into lines no wider than $maxWidth.
     *
     * @return list<string>
     */
    public static function wrap(string $text, float $fontSize, float $maxWidth, bool $bold = false): array
    {
        $words = preg_split('/\s+/u', trim($text)) ?: [];
        $lines = [];
        $line = '';

        foreach ($words as $word) {
            $candidate = $line === '' ? $word : $line . ' ' . $word;
            if ($line !== '' && self::width($candidate, $fontSize, $bold) > $maxWidth) {
                $lines[] = $line;
                $line = $word;
            } else {
                $line = $candidate;
            }
        }

        if ($line !== '') {
            $lines[] = $line;
        }

        return $lines;
    }
}
