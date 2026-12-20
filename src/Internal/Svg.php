<?php

declare(strict_types=1);

namespace PoorSwiss\Charts\Internal;

/**
 * @internal
 */
final class Svg
{
    /** Escapes text for use in SVG content and attributes. */
    public static function esc(string $text): string
    {
        return htmlspecialchars($text, ENT_XML1 | ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    /** Writes a coordinate with at most 2 decimals, locale independent. */
    public static function n(float $value): string
    {
        $s = rtrim(rtrim(sprintf('%.2F', $value), '0'), '.');

        return $s === '-0' ? '0' : $s;
    }

    /**
     * Straight path through points, broken where a point is null.
     *
     * @param list<array{0: float, 1: float}|null> $points
     */
    public static function linePath(array $points): string
    {
        $d = '';
        $pen = false;
        foreach ($points as $p) {
            if ($p === null) {
                $pen = false;
                continue;
            }
            $d .= ($pen ? 'L' : 'M') . self::n($p[0]) . ' ' . self::n($p[1]);
            $pen = true;
        }

        return $d;
    }

    /**
     * Smooth path (monotone cubic, Fritsch-Carlson) that never overshoots the data,
     * broken where a point is null.
     *
     * @param list<array{0: float, 1: float}|null> $points
     */
    public static function smoothPath(array $points): string
    {
        $d = '';
        foreach (self::runs($points) as $run) {
            $d .= self::smoothRun($run);
        }

        return $d;
    }

    /**
     * @param list<array{0: float, 1: float}|null> $points
     * @return list<list<array{0: float, 1: float}>>
     */
    public static function runs(array $points): array
    {
        $runs = [];
        $current = [];
        foreach ($points as $p) {
            if ($p === null) {
                if ($current !== []) {
                    $runs[] = $current;
                }
                $current = [];
                continue;
            }
            $current[] = $p;
        }
        if ($current !== []) {
            $runs[] = $current;
        }

        return $runs;
    }

    /** @param list<array{0: float, 1: float}> $pts */
    private static function smoothRun(array $pts): string
    {
        $n = count($pts);
        $d = 'M' . self::n($pts[0][0]) . ' ' . self::n($pts[0][1]);
        if ($n < 3) {
            return $n === 2 ? $d . 'L' . self::n($pts[1][0]) . ' ' . self::n($pts[1][1]) : $d;
        }

        $slopes = [];
        for ($i = 0; $i < $n - 1; $i++) {
            $dx = $pts[$i + 1][0] - $pts[$i][0];
            $slopes[] = $dx == 0.0 ? 0.0 : ($pts[$i + 1][1] - $pts[$i][1]) / $dx;
        }

        $tangents = [$slopes[0]];
        for ($i = 1; $i < $n - 1; $i++) {
            $tangents[] = $slopes[$i - 1] * $slopes[$i] <= 0 ? 0.0 : ($slopes[$i - 1] + $slopes[$i]) / 2;
        }
        $tangents[] = $slopes[$n - 2];

        for ($i = 0; $i < $n - 1; $i++) {
            if ($slopes[$i] == 0.0) {
                $tangents[$i] = 0.0;
                $tangents[$i + 1] = 0.0;
                continue;
            }
            $a = $tangents[$i] / $slopes[$i];
            $b = $tangents[$i + 1] / $slopes[$i];
            $h = $a * $a + $b * $b;
            if ($h > 9) {
                $t = 3 / sqrt($h);
                $tangents[$i] = $t * $a * $slopes[$i];
                $tangents[$i + 1] = $t * $b * $slopes[$i];
            }
        }

        for ($i = 0; $i < $n - 1; $i++) {
            [$x0, $y0] = $pts[$i];
            [$x1, $y1] = $pts[$i + 1];
            $h = ($x1 - $x0) / 3;
            $d .= 'C' . self::n($x0 + $h) . ' ' . self::n($y0 + $h * $tangents[$i])
                . ' ' . self::n($x1 - $h) . ' ' . self::n($y1 - $h * $tangents[$i + 1])
                . ' ' . self::n($x1) . ' ' . self::n($y1);
        }

        return $d;
    }
}
