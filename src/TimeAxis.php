<?php

declare(strict_types=1);

namespace PoorSwiss\Charts;

/**
 * Turns the horizontal axis into a time axis. The graph's xLabels must then be
 * Unix timestamps in seconds (negative before 1970).
 *
 * Example: new TimeAxis(tooltipFormat: 'd.m.Y', timeZone: 'Europe/Zurich')
 */
final readonly class TimeAxis
{
    public \DateTimeZone $timeZone;

    /**
     * @param string|null $tooltipFormat PHP date() format of the date in tooltips. null: "5 Mar 2024",
     *                                   plus the time when several points fall on the same day.
     * @param string|null $axisFormat PHP date() format of the labels under the axis. null: picked to
     *                                fit the range (times, days, months or years).
     * @param \DateTimeZone|string|null $timeZone Time zone the dates are written in, such as 'Europe/Zurich'.
     *                                            null: PHP's default time zone, as date() uses.
     */
    public function __construct(
        public ?string $tooltipFormat = null,
        public ?string $axisFormat = null,
        \DateTimeZone|string|null $timeZone = null,
    ) {
        if ($tooltipFormat === '' || $axisFormat === '') {
            throw new \InvalidArgumentException('Date formats must not be empty.');
        }
        if (!$timeZone instanceof \DateTimeZone) {
            try {
                $timeZone = new \DateTimeZone($timeZone ?? date_default_timezone_get());
            } catch (\Exception $e) {
                throw new \InvalidArgumentException(sprintf('Unknown time zone "%s".', $timeZone), 0, $e);
            }
        }
        $this->timeZone = $timeZone;
    }
}
