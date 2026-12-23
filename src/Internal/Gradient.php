<?php

declare(strict_types=1);

namespace PoorSwiss\Charts\Internal;

/**
 * Picks any number of evenly spread colors along a gradient. Colors are mixed
 * in OKLab, where a mix of two colors looks halfway between them, without
 * the muddy tones that mixing plain RGB values gives.
 *
 * @internal
 */
final class Gradient
{
    /**
     * @param list<string> $stops Hex colors the gradient goes through, at equal distances. At least 2.
     * @param int $count How many colors to pick, from the first stop to the last. A single color comes from the middle.
     * @return list<string>
     */
    public static function pick(array $stops, int $count): array
    {
        $labs = array_map(self::toLab(...), $stops);
        $lastStop = count($stops) - 1;

        $colors = [];
        for ($i = 0; $i < $count; $i++) {
            $position = $count === 1 ? $lastStop / 2 : $i * $lastStop / ($count - 1);
            $from = min((int) $position, $lastStop - 1);
            $part = $position - $from;
            $mixed = [];
            foreach ($labs[$from] as $c => $value) {
                $mixed[] = $value + ($labs[$from + 1][$c] - $value) * $part;
            }
            $colors[] = self::toHex($mixed);
        }

        return $colors;
    }

    /** @return array{0: float, 1: float, 2: float} */
    private static function toLab(string $hex): array
    {
        $digits = substr($hex, 1);
        if (strlen($digits) === 3) {
            $digits = $digits[0] . $digits[0] . $digits[1] . $digits[1] . $digits[2] . $digits[2];
        }
        [$r, $g, $b] = array_map(static function (string $pair): float {
            $c = hexdec($pair) / 255;

            return $c <= 0.04045 ? $c / 12.92 : (($c + 0.055) / 1.055) ** 2.4;
        }, str_split($digits, 2));

        $l = (0.4122214708 * $r + 0.5363325363 * $g + 0.0514459929 * $b) ** (1 / 3);
        $m = (0.2119034982 * $r + 0.6806995451 * $g + 0.1073969566 * $b) ** (1 / 3);
        $s = (0.0883024619 * $r + 0.2817188376 * $g + 0.6299787005 * $b) ** (1 / 3);

        return [
            0.2104542553 * $l + 0.7936177850 * $m - 0.0040720468 * $s,
            1.9779984951 * $l - 2.4285922050 * $m + 0.4505937099 * $s,
            0.0259040371 * $l + 0.7827717662 * $m - 0.8086757660 * $s,
        ];
    }

    /** @param array{0: float, 1: float, 2: float} $lab */
    private static function toHex(array $lab): string
    {
        [$L, $a, $b] = $lab;
        $l = ($L + 0.3963377774 * $a + 0.2158037573 * $b) ** 3;
        $m = ($L - 0.1055613458 * $a - 0.0638541728 * $b) ** 3;
        $s = ($L - 0.0894841775 * $a - 1.2914855480 * $b) ** 3;

        $hex = '#';
        foreach ([
            4.0767416621 * $l - 3.3077115913 * $m + 0.2309699292 * $s,
            -1.2684380046 * $l + 2.6097574011 * $m - 0.3413193965 * $s,
            -0.0041960863 * $l - 0.7034186147 * $m + 1.7076147010 * $s,
        ] as $c) {
            $c = min(1.0, max(0.0, $c));
            $c = $c <= 0.0031308 ? 12.92 * $c : 1.055 * $c ** (1 / 2.4) - 0.055;
            $hex .= sprintf('%02x', (int) round($c * 255));
        }

        return $hex;
    }
}
