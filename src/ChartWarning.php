<?php

declare(strict_types=1);

namespace PoorSwiss\Charts;

/** A problem in the input that LineChart worked around. See LineChart::warnings(). */
final readonly class ChartWarning implements \Stringable
{
    /**
     * @param string $message Full text, the same as the PHP warning.
     * @param int $seriesIndex Position of the series in the $series argument, from 0.
     * @param string|null $legend Legend of that series. null: the series was dropped because it has none.
     * @param int $valueCount Number of values the series was given.
     * @param int $labelCount Number of x labels.
     */
    public function __construct(
        public string $message,
        public int $seriesIndex,
        public ?string $legend,
        public int $valueCount,
        public int $labelCount,
    ) {
    }

    public function __toString(): string
    {
        return $this->message;
    }
}
