<?php

declare(strict_types=1);

namespace PoorSwiss\Charts;

/**
 * Adds a second Y axis on the right, with its own scale, for the series you choose.
 *
 * Example: new SecondAxis(series: [1], title: 'Stock market value')
 */
final readonly class SecondAxis
{
    /** @var list<int> */
    public array $series;

    /**
     * @param list<int> $series Positions of the series drawn on this axis: 0 is the first one, 1 the second.
     *                          At least one series must stay on the left axis.
     * @param string $title Title of the axis (empty string for none).
     * @param NumberFormat|null $numberFormat How this axis' values are written. null: same as the left axis.
     * @param (\Closure(float): string)|null $formatter Full control over this axis' value text. Overrides $numberFormat.
     * @param bool $beginAtZero Start the axis at 0 when all its values are positive (and end at 0 when all are negative).
     * @param float|null $yMin Force the bottom of the axis (overrides $beginAtZero).
     * @param float|null $yMax Force the top of the axis.
     */
    public function __construct(
        array $series,
        public string $title = '',
        public ?NumberFormat $numberFormat = null,
        public ?\Closure $formatter = null,
        public bool $beginAtZero = true,
        public ?float $yMin = null,
        public ?float $yMax = null,
    ) {
        if ($series === []) {
            throw new \InvalidArgumentException('The second axis needs at least one series.');
        }
        foreach ($series as $s) {
            if (!is_int($s) || $s < 0) {
                throw new \InvalidArgumentException('The second axis takes series positions: 0 for the first series, 1 for the second...');
            }
        }
        if (($yMin !== null && !is_finite($yMin)) || ($yMax !== null && !is_finite($yMax))) {
            throw new \InvalidArgumentException('yMin and yMax must be finite numbers.');
        }
        if ($yMin !== null && $yMax !== null && $yMin >= $yMax) {
            throw new \InvalidArgumentException('yMin must be smaller than yMax.');
        }
        $this->series = array_values(array_unique($series));
    }
}
