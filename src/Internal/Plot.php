<?php

declare(strict_types=1);

namespace PoorSwiss\Charts\Internal;

/**
 * The area between the axes, in px.
 *
 * @internal
 */
final readonly class Plot
{
    public function __construct(
        public float $left,
        public float $right,
        public float $top,
        public float $bottom,
    ) {
    }

    public function width(): float
    {
        return $this->right - $this->left;
    }
}
