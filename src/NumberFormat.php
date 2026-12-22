<?php

declare(strict_types=1);

namespace PoorSwiss\Charts;

/**
 * How numbers are written in the graph (axis, tooltips, end labels).
 *
 * Example: new NumberFormat(decimals: 0, thousandsSeparator: "'", prefix: 'CHF ')
 * formats 12345.6 as "CHF 12'346".
 *
 * Without $decimals, tooltips show the exact value (12345.6) and end labels are
 * rounded to whole numbers. Setting it applies the same rounding to both.
 */
final readonly class NumberFormat
{
    public function __construct(
        /** null: exact values in tooltips, no decimals in end labels. */
        public ?int $decimals = null,
        public string $thousandsSeparator = ',',
        public string $decimalPoint = '.',
        public string $prefix = '',
        public string $suffix = '',
        /** Write large axis values as 1.5k, 2M, 3B instead of 1,500 / 2,000,000. */
        public bool $compactAxis = false,
        /** After rounding to $decimals, write 1 and 2.5 instead of 1.00 and 2.50 in tooltips and end labels. */
        public bool $trimZeros = false,
    ) {
        if ($decimals !== null && ($decimals < 0 || $decimals > 10)) {
            throw new \InvalidArgumentException('NumberFormat decimals must be between 0 and 10.');
        }
    }

    /** Formats a value as shown in end labels: rounded to $decimals, or to a whole number without it. */
    public function format(float $value, ?int $decimals = null): string
    {
        if ($decimals === null) {
            $decimals = $this->decimals ?? 0;
            if ($this->trimZeros) {
                $decimals = min($decimals, self::exactDecimals(round($value, $decimals)));
            }
        }
        $rounded = round($value, $decimals);
        $sign = $rounded < 0 ? '-' : '';
        $body = number_format(abs($rounded), $decimals, $this->decimalPoint, $this->thousandsSeparator);

        return $sign . $this->prefix . $body . $this->suffix;
    }

    /** Formats a value as shown in tooltips: exact, unless $decimals asks for rounding. */
    public function formatTooltip(float $value): string
    {
        return $this->format($value, $this->decimals === null ? self::exactDecimals($value) : null);
    }

    /**
     * Formats an axis tick. $stepDecimals is the number of decimals needed to tell
     * two neighbouring ticks apart.
     */
    public function formatAxis(float $value, int $stepDecimals, float $maxAbs): string
    {
        if ($this->compactAxis && $maxAbs >= 1000 && $value != 0.0) {
            foreach ([[1e9, 'B'], [1e6, 'M'], [1e3, 'k']] as [$divisor, $unit]) {
                if ($maxAbs >= $divisor) {
                    $scaled = $value / $divisor;
                    $decimals = self::decimalsFor($scaled);
                    $sign = $scaled < 0 ? '-' : '';
                    $body = number_format(abs($scaled), $decimals, $this->decimalPoint, $this->thousandsSeparator);

                    return $sign . $this->prefix . $body . $unit . $this->suffix;
                }
            }
        }

        return $this->format($value, $stepDecimals);
    }

    /**
     * Smallest number of decimals that writes $value exactly. Stops at 14 significant
     * digits, so 0.1 + 0.2 is written 0.3 and not 0.30000000000000004.
     */
    private static function exactDecimals(float $value): int
    {
        if ($value == 0.0) {
            return 0;
        }
        // "3.8700000000000e+0": the digits after the point, without trailing zeros, shifted by the exponent.
        [$mantissa, $exponent] = explode('e', sprintf('%.13e', abs($value)));
        $digits = strlen(rtrim(substr($mantissa, 2), '0'));

        return max(0, $digits - (int) $exponent);
    }

    /** Smallest number of decimals (max 3) that writes $value exactly. */
    private static function decimalsFor(float $value): int
    {
        for ($d = 0; $d < 3; $d++) {
            if (abs(round($value, $d) - $value) < 1e-9) {
                return $d;
            }
        }

        return 3;
    }
}
