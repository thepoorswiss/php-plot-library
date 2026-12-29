<?php

declare(strict_types=1);

namespace PoorSwiss\Charts;

/** A problem in the input that a graph worked around. See Chart::warnings(). */
final readonly class ChartWarning implements \Stringable
{
    /**
     * @param string $message Full text, the same as the PHP warning.
     * @param int|null $seriesIndex Position of the series in the $series argument, or of a dropped legend in $legends, from 0. null: the problem is in the annotations or highlightX.
     * @param string|null $legend Legend of that series. null: the series was dropped because it has none, or see $seriesIndex.
     * @param int $valueCount Number of values the series was given (0 for a legend without a series), number of annotations, or 0 for highlightX.
     * @param int $labelCount Number of x labels.
     */
    public function __construct(
        public string $message,
        public ?int $seriesIndex,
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
