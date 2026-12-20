<?php

declare(strict_types=1);

namespace PoorSwiss\Charts;

/**
 * How numbers are written in the graph (axis, tooltips, end labels).
 *
 * Example: new NumberFormat(decimals: 0, thousandsSeparator: "'", prefix: 'CHF ')
 * formats 12345.6 as "CHF 12'346".
 */
final readonly class NumberFormat
{
    public function __construct(
        public int $decimals = 0,
        public string $thousandsSeparator = ',',
        public string $decimalPoint = '.',
        public string $prefix = '',
        public string $suffix = '',
        /** Write large axis values as 1.5k, 2M, 3B instead of 1,500 / 2,000,000. */
        public bool $compactAxis = false,
    ) {
        if ($decimals < 0 || $decimals > 10) {
            throw new \InvalidArgumentException('NumberFormat decimals must be between 0 and 10.');
        }
    }

    /** Formats a value as shown in tooltips and end labels. */
    public function format(float $value, ?int $decimals = null): string
    {
        $decimals ??= $this->decimals;
        $rounded = round($value, $decimals);
        $sign = $rounded < 0 ? '-' : '';
        $body = number_format(abs($rounded), $decimals, $this->decimalPoint, $this->thousandsSeparator);

        return $sign . $this->prefix . $body . $this->suffix;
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
