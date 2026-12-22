<?php

declare(strict_types=1);

namespace PoorSwiss\Charts\Internal;

/**
 * Picks a round axis range and round tick values (1, 2, 2.5, 5 × 10^n steps).
 *
 * @internal
 */
final readonly class NiceScale
{
    /**
     * @param list<float> $ticks
     */
    private function __construct(
        public float $min,
        public float $max,
        public float $step,
        public array $ticks,
        public int $decimals,
    ) {
    }

    public static function compute(float $dataMin, float $dataMax, int $targetTicks, bool $fixedMin = false, bool $fixedMax = false): self
    {
        $targetTicks = max(2, $targetTicks);

        if ($dataMax < $dataMin) {
            [$dataMin, $dataMax] = [$dataMax, $dataMin];
        }

        if ($dataMax - $dataMin < 1e-12) {
            $pad = abs($dataMax) > 1e-12 ? abs($dataMax) * 0.1 : 1.0;
            if (!$fixedMin) {
                $dataMin = $dataMin >= 0 && $dataMin - $pad < 0 ? 0.0 : $dataMin - $pad;
            }
            if (!$fixedMax || $dataMax - $dataMin < 1e-12) {
                $dataMax += $pad;
            }
        }

        $range = self::niceNumber($dataMax - $dataMin, false);
        $step = self::niceNumber($range / ($targetTicks - 1), true);
        if ($fixedMin && !$fixedMax) {
            $step = self::stepThrough($dataMin, $dataMax, $step, $targetTicks);
        }

        $min = $fixedMin ? $dataMin : floor($dataMin / $step + 1e-9) * $step;
        $max = $fixedMax ? $dataMax : ceil($dataMax / $step - 1e-9) * $step;

        $decimals = 0;
        while ($decimals < 10 && abs(round($step, $decimals) - $step) > $step * 1e-9) {
            $decimals++;
        }

        $ticks = [];
        $first = ceil($min / $step - 1e-9) * $step;
        for ($v = $first, $i = 0; $v <= $max + $step * 1e-6 && $i < 50; $i++, $v = $first + $i * $step) {
            $ticks[] = round($v, $decimals + 2) + 0.0; // + 0.0 turns -0.0 into 0.0
        }

        return new self($min, $max, $step, $ticks, $decimals);
    }

    /**
     * A scale for a second axis whose ticks sit at the same heights as $other's, so both
     * axes share one set of grid lines. null when no round step does that.
     */
    public static function matching(self $other, float $dataMin, float $dataMax, bool $fixedMin = false): ?self
    {
        $count = count($other->ticks);
        if ($count < 2 || abs($other->ticks[0] - $other->min) > $other->step * 1e-6) {
            return null;
        }
        if ($dataMax - $dataMin < 1e-12) {
            $pad = abs($dataMax) > 1e-12 ? abs($dataMax) * 0.1 : 1.0;
            if (!$fixedMin) {
                $dataMin = $dataMin >= 0 && $dataMin - $pad < 0 ? 0.0 : $dataMin - $pad;
            }
            $dataMax += $pad;
        }

        $steps = ($other->max - $other->min) / $other->step; // not whole when yMax is forced
        $smallest = ($dataMax - $dataMin) / $steps;
        $exponent = floor(log10($smallest));
        foreach ([$exponent, $exponent + 1] as $e) {
            foreach ([1, 1.5, 2, 2.5, 3, 4, 5, 6, 8] as $f) {
                $step = $f * 10 ** $e;
                $min = floor($dataMin / $step + 1e-9) * $step;
                if ($min + $steps * $step < $dataMax - $step * 1e-9) {
                    continue;
                }
                if ($fixedMin && abs($min - $dataMin) > $step * 1e-6) {
                    continue;
                }
                if ($step > $smallest * 3) {
                    return null; // it would flatten the lines
                }
                $decimals = 0;
                while ($decimals < 10 && abs(round($step, $decimals) - $step) > $step * 1e-9) {
                    $decimals++;
                }
                $ticks = [];
                for ($i = 0; $i < $count; $i++) {
                    $ticks[] = round($min + $i * $step, $decimals + 2) + 0.0;
                }

                return new self($min, $min + $steps * $step, $step, $ticks, $decimals);
            }
        }

        return null;
    }

    /**
     * With a forced minimum, prefer a round step that the minimum is a multiple of,
     * so the bottom of the axis gets a label. Falls back to $step when none fits.
     */
    private static function stepThrough(float $min, float $max, float $step, int $targetTicks): float
    {
        $best = null;
        $bestScore = INF;
        $exponent = floor(log10($step));
        foreach ([$exponent - 1, $exponent, $exponent + 1] as $e) {
            foreach ([1, 2, 2.5, 5] as $f) {
                $candidate = $f * 10 ** $e;
                $ratio = $min / $candidate;
                if (abs($ratio - round($ratio)) > 1e-9 * max(1.0, abs($ratio))) {
                    continue;
                }
                $ticks = ceil(($max - $min) / $candidate - 1e-9) + 1;
                if ($ticks < 3 || $ticks > max($targetTicks + 2, 4)) {
                    continue;
                }
                $score = abs($ticks - $targetTicks) + ($f === 2.5 ? 0.5 : 0);
                if ($score < $bestScore) {
                    $best = $candidate;
                    $bestScore = $score;
                }
            }
        }

        return $best ?? $step;
    }

    private static function niceNumber(float $x, bool $round): float
    {
        $exponent = floor(log10($x));
        $fraction = $x / 10 ** $exponent;

        if ($round) {
            $nice = match (true) {
                $fraction < 1.5 => 1,
                $fraction < 2.25 => 2,
                $fraction < 3.5 => 2.5,
                $fraction < 7.5 => 5,
                default => 10,
            };
        } else {
            $nice = match (true) {
                $fraction <= 1 => 1,
                $fraction <= 2 => 2,
                $fraction <= 5 => 5,
                default => 10,
            };
        }

        return $nice * 10 ** $exponent;
    }
}
