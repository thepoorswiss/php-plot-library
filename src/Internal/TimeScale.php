<?php

declare(strict_types=1);

namespace PoorSwiss\Charts\Internal;

use PoorSwiss\Charts\TimeAxis;

/**
 * Places labels on round dates (times, days, months or years) for a time axis.
 *
 * @internal
 */
final readonly class TimeScale
{
    /** 0001-01-01 and 9999-12-31, with a day of margin for time zones. */
    private const int MIN_TIMESTAMP = -62135510400;
    private const int MAX_TIMESTAMP = 253402214400;

    private const int DAY = 86400;

    /** Smallest free space between two labels, in px. */
    private const float LABEL_GAP = 20.0;

    /** Label steps from finest to coarsest: unit, step, approximate length in seconds. */
    private const array STEPS = [
        ['minute', 1, 60],
        ['minute', 5, 300],
        ['minute', 10, 600],
        ['minute', 15, 900],
        ['minute', 30, 1800],
        ['hour', 1, 3600],
        ['hour', 2, 7200],
        ['hour', 3, 10800],
        ['hour', 6, 21600],
        ['hour', 12, 43200],
        ['day', 1, self::DAY],
        ['day', 2, 2 * self::DAY],
        ['day', 5, 5 * self::DAY],
        ['day', 10, 10 * self::DAY],
        ['day', 15, 15 * self::DAY],
        ['month', 1, 30 * self::DAY],
        ['month', 2, 61 * self::DAY],
        ['month', 3, 91 * self::DAY],
        ['month', 6, 182 * self::DAY],
        ['year', 1, 365 * self::DAY],
        ['year', 2, 2 * 365 * self::DAY],
        ['year', 5, 5 * 365 * self::DAY],
        ['year', 10, 10 * 365 * self::DAY],
        ['year', 20, 20 * 365 * self::DAY],
        ['year', 50, 50 * 365 * self::DAY],
        ['year', 100, 100 * 365 * self::DAY],
        ['year', 200, 200 * 365 * self::DAY],
        ['year', 500, 500 * 365 * self::DAY],
        ['year', 1000, 1000 * 365 * self::DAY],
    ];

    /** Days of the month that get a label, by day step. They restart on the 1st of each month. */
    private const array MONTH_DAYS = [
        2 => [1, 3, 5, 7, 9, 11, 13, 15, 17, 19, 21, 23, 25, 27, 29],
        5 => [1, 5, 10, 15, 20, 25],
        10 => [1, 10, 20],
        15 => [1, 15],
    ];

    private string $tooltipFormat;

    /** Finest unit worth labeling: monthly data gets no day labels, daily data no hours. */
    private string $dataUnit;

    /** @param non-empty-list<int> $timestamps In ascending order, without duplicates. */
    public function __construct(private TimeAxis $axis, private array $timestamps)
    {
        $this->dataUnit = match (true) {
            $this->severalPointsPer('Y-m-d') => 'minute',
            $this->severalPointsPer('Y-m') => 'day',
            $this->severalPointsPer('Y') => 'month',
            default => 'year',
        };
        $this->tooltipFormat = $axis->tooltipFormat ?? ($this->dataUnit === 'minute' ? 'j M Y H:i' : 'j M Y');
    }

    /** Reads one timestamp, given as a number or a numeric string. */
    public static function parse(string|int|float $value, int $index): int
    {
        if (is_string($value)) {
            $value = trim($value);
        }
        if (!is_numeric($value)) {
            throw new \InvalidArgumentException(sprintf(
                'X label #%d must be a Unix timestamp in seconds when timeAxis is set.',
                $index,
            ));
        }
        $number = (float) $value;
        if (!($number >= self::MIN_TIMESTAMP && $number <= self::MAX_TIMESTAMP)) {
            throw new \InvalidArgumentException(sprintf(
                'Timestamp #%d is outside the years 1 to 9999. Timestamps must be in seconds, not milliseconds.',
                $index,
            ));
        }

        return (int) floor($number);
    }

    /** The date as shown in tooltips. */
    public function format(int $timestamp): string
    {
        return $this->at($timestamp)->format($this->tooltipFormat);
    }

    /** Where a timestamp sits between the first (0.0) and the last (1.0) point. */
    public function position(int $timestamp): float
    {
        $first = $this->timestamps[0];
        $range = $this->timestamps[count($this->timestamps) - 1] - $first;

        return $range === 0 ? 0.5 : ($timestamp - $first) / $range;
    }

    /**
     * Labels for an axis of $width px: the finest round step whose labels fit.
     *
     * @return list<array{position: float, label: string}>
     */
    public function ticks(float $width, float $fontSize): array
    {
        $count = count($this->timestamps);
        $range = $this->timestamps[$count - 1] - $this->timestamps[0];
        if ($range > 0) {
            $finer = [];
            $coarser = [];
            $reached = false;
            foreach (self::STEPS as $step) {
                $reached = $reached || $step[0] === $this->dataUnit;
                if ($reached) {
                    $coarser[] = $step;
                } elseif ($step[0] === 'day' || $step[0] === 'month') {
                    array_unshift($finer, $step);
                }
            }
            // Finer steps than the data only when nothing else gives two labels,
            // such as yearly points on 31 December 2023 and 1 January 2024.
            foreach ([...$coarser, ...$finer] as [$unit, $size, $seconds]) {
                if ($range / $seconds * self::LABEL_GAP > $width) {
                    continue; // far too many labels: don't even list them
                }
                $ticks = $this->label($this->roundDates($unit, $size), $unit);
                if (count($ticks) >= 2 && $this->fits($ticks, $width, $fontSize)) {
                    return $ticks;
                }
            }
        }

        // No round dates to show: label the first and last points themselves.
        $format = $this->axis->axisFormat ?? $this->tooltipFormat;
        $ticks = [];
        foreach (array_unique([$this->timestamps[0], $this->timestamps[$count - 1]]) as $t) {
            $ticks[] = ['position' => $this->position($t), 'label' => $this->at($t)->format($format)];
        }

        return $this->fits($ticks, $width, $fontSize) ? $ticks : [$ticks[0]];
    }

    /** Whether any two points share the same date when written in $format. */
    private function severalPointsPer(string $format): bool
    {
        $previous = null;
        foreach ($this->timestamps as $t) {
            $current = $this->at($t)->format($format);
            if ($current === $previous) {
                return true;
            }
            $previous = $current;
        }

        return false;
    }

    private function at(int $timestamp): \DateTimeImmutable
    {
        return (new \DateTimeImmutable('@' . $timestamp))->setTimezone($this->axis->timeZone);
    }

    /**
     * Every round date of a step between the first and the last point. Works on
     * calendar dates, so month lengths, leap years and clock changes are right.
     *
     * @return list<\DateTimeImmutable>
     */
    private function roundDates(string $unit, int $step): array
    {
        $first = $this->timestamps[0];
        $last = $this->timestamps[count($this->timestamps) - 1];
        $start = $this->at($first);
        $end = $this->at($last);
        $dates = [];

        if ($unit === 'minute') {
            $seconds = $step * 60;
            $local = $first + $start->getOffset();
            for ($t = $first - (($local % $seconds) + $seconds) % $seconds; $t <= $last; $t += $seconds) {
                $dates[] = $this->at($t);
            }
        } elseif ($unit === 'hour') {
            for ($day = $start->setTime(0, 0); $day <= $end; $day = $day->modify('+1 day')->setTime(0, 0)) {
                for ($hour = 0; $hour < 24; $hour += $step) {
                    $date = $day->setTime($hour, 0);
                    if ((int) $date->format('G') === $hour) { // false for the hour skipped by summer time
                        $dates[] = $date;
                    }
                }
            }
        } elseif ($unit === 'day') {
            for ($day = $start->setTime(0, 0); $day <= $end; $day = $day->modify('+1 day')->setTime(0, 0)) {
                if ($step === 1 || in_array((int) $day->format('j'), self::MONTH_DAYS[$step], true)) {
                    $dates[] = $day;
                }
            }
        } else {
            $months = $unit === 'year' ? $step * 12 : $step;
            $index = (int) $start->format('Y') * 12 + (int) $start->format('n') - 1;
            for ($m = intdiv($index, $months) * $months; ; $m += $months) {
                $date = $start->setDate(intdiv($m, 12), $m % 12 + 1, 1)->setTime(0, 0);
                if ($date > $end) {
                    break;
                }
                $dates[] = $date;
            }
        }

        return array_values(array_filter(
            $dates,
            static fn (\DateTimeImmutable $d): bool => $d->getTimestamp() >= $first && $d->getTimestamp() <= $last,
        ));
    }

    /**
     * Writes each date as briefly as its unit allows. The year (or the day, for
     * times) is added on the first label and where it changes.
     *
     * @param list<\DateTimeImmutable> $dates
     * @return list<array{position: float, label: string}>
     */
    private function label(array $dates, string $unit): array
    {
        [$short, $full, $context] = match ($unit) {
            'minute', 'hour' => ['H:i', 'j M H:i', 'Y-m-d'],
            'day' => ['j M', 'j M Y', 'Y'],
            'month' => ['M', 'M Y', 'Y'],
            default => ['Y', 'Y', 'Y'],
        };
        $ticks = [];
        $previous = null;
        foreach ($dates as $date) {
            $current = $date->format($context);
            $format = $this->axis->axisFormat ?? ($current === $previous ? $short : $full);
            $ticks[] = ['position' => $this->position($date->getTimestamp()), 'label' => $date->format($format)];
            $previous = $current;
        }

        return $ticks;
    }

    /** @param list<array{position: float, label: string}> $ticks */
    private function fits(array $ticks, float $width, float $fontSize): bool
    {
        for ($i = 1, $n = count($ticks); $i < $n; $i++) {
            if ($ticks[$i]['label'] === $ticks[$i - 1]['label']) {
                return false; // axisFormat is too coarse for this step, e.g. 'Y' on months
            }
            $needed = (TextMetrics::width($ticks[$i - 1]['label'], $fontSize) + TextMetrics::width($ticks[$i]['label'], $fontSize)) / 2;
            if (($ticks[$i]['position'] - $ticks[$i - 1]['position']) * $width < $needed + self::LABEL_GAP) {
                return false;
            }
        }

        return true;
    }
}
