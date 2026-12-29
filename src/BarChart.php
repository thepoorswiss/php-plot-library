<?php

declare(strict_types=1);

namespace PoorSwiss\Charts;

use PoorSwiss\Charts\Internal\Plot;
use PoorSwiss\Charts\Internal\Svg;
use PoorSwiss\Charts\Internal\TextMetrics;

/**
 * A bar graph rendered as a standalone SVG: one group of vertical bars per x label,
 * with one bar per series.
 *
 *     $chart = new BarChart(
 *         title: 'Yearly fees',
 *         xTitle: 'Portfolio',
 *         yTitle: 'Fees per year (CHF)',
 *         legends: ['Broker A', 'Broker B'],
 *         xLabels: ["10'000", "100'000"],
 *         series: [[45, 210], [60, 95]],
 *     );
 *     $chart->save('/var/www/wp-content/uploads/graphs/fees.svg');
 */
final class BarChart extends Chart
{
    private const float MAX_BAR_WIDTH = 64.0;
    /** Share of the width that bars take, the rest being the space between groups. */
    private const float GROUP_SHARE = 0.76;
    private const float CORNER_RADIUS = 3.0;
    /** Lines that a label under the axis can wrap to. */
    private const int MAX_LABEL_LINES = 3;
    /** Room that a value takes past the end of its bar. */
    private const float VALUE_LABEL_HEIGHT = 20.0;

    private readonly ?bool $valueLabels;

    /**
     * @param string $title Graph title (empty string for none).
     * @param string $xTitle Title of the horizontal axis (empty string for none).
     * @param string $yTitle Title of the vertical axis (empty string for none).
     * @param list<string> $legends One name per series. Legends past the last series are dropped with an E_USER_WARNING.
     * @param list<string|int|float> $xLabels One label per group of bars.
     * @param list<list<int|float|string|null>> $series One list of values per legend, each as long as $xLabels.
     *        Checked as in LineChart. null or '' leaves the bar out.
     */
    public function __construct(
        string $title,
        string $xTitle,
        string $yTitle,
        array $legends,
        array $xLabels,
        array $series,
        ?BarChartOptions $options = null,
    ) {
        $options ??= new BarChartOptions();
        $this->valueLabels = $options->valueLabels;
        parent::__construct($title, $xTitle, $yTitle, $legends, $xLabels, $series, $options->shared);
    }

    protected function kind(): string
    {
        return 'Bar graph';
    }

    protected function idPrefix(): string
    {
        return 'bc';
    }

    /** Each group has an equal share of the width, and sits in its middle. */
    protected function xAt(int $i, Plot $plot): float
    {
        return $plot->left + ($i + 0.5) * $plot->width() / count($this->xLabels);
    }

    /** None: the outer groups leave room for their labels. */
    protected function xLabelOverhang(): array
    {
        return [0.0, 0.0];
    }

    /**
     * Wraps the labels under their group. When that is not enough, names are slanted so that
     * none goes missing. For numbers such as years, or when names do not fit either, only
     * some are written.
     */
    protected function categoryLabels(Plot $plot): array
    {
        $slot = $plot->width() / count($this->xLabels);
        $labels = [];
        $fits = true;
        foreach ($this->xLabels as $i => $label) {
            $lines = TextMetrics::wrap($label, self::AXIS_SIZE, $slot - 10) ?: [''];
            $labels[] = [$this->xAt($i, $plot), $lines, false];
            $fits = $fits && count($lines) <= self::MAX_LABEL_LINES && self::widest($lines) <= $slot - 4;
        }
        if ($fits) {
            return $labels;
        }
        if ($this->canSlant($plot, $slot)) {
            return array_map(fn (string $label, int $i): array => [$this->xAt($i, $plot), [$label], true], $this->xLabels, array_keys($this->xLabels));
        }

        $labels = [];
        $this->fits = $this->fits && $this->hasNumericLabels(); // names would go missing
        $every = self::labelStep(self::widest($this->xLabels), $slot);
        for ($i = 0, $n = count($this->xLabels); $i < $n; $i += $every) {
            // Kept inside the image, even when wider than what is left at its sides.
            $half = TextMetrics::width($this->xLabels[$i], self::AXIS_SIZE) / 2;
            $x = min($this->xAt($i, $plot), $this->options->width - 4 - $half);
            $labels[] = [max($x, 4 + $half), [$this->xLabels[$i]], false];
        }

        return $labels;
    }

    private function hasNumericLabels(): bool
    {
        return array_filter($this->xLabels, is_numeric(...)) === $this->xLabels;
    }

    private function canSlant(Plot $plot, float $slot): bool
    {
        if ($this->hasNumericLabels()) {
            return false; // the ones left out are easy to guess
        }
        $angle = deg2rad(self::LABEL_SLANT);
        if ($slot * sin($angle) < self::AXIS_SIZE + 1 || self::widest($this->xLabels) * sin($angle) > $this->options->height * 0.3) {
            return false; // they would touch each other, or squash the graph
        }
        foreach ($this->xLabels as $i => $label) {
            if ($this->xAt($i, $plot) - TextMetrics::width($label, self::AXIS_SIZE) * cos($angle) < 4) {
                return false; // out of the image
            }
        }

        return true;
    }

    /** @param list<string> $texts */
    private static function widest(array $texts): float
    {
        return max(array_map(static fn (string $text): float => TextMetrics::width($text, self::AXIS_SIZE), $texts));
    }

    protected function colorKey(int $s, float $x, float $y, float $length, Theme $theme): string
    {
        $size = min(12.0, $length + 1);

        return sprintf(
            '<rect class="f%d" x="%s" y="%s" width="%4$s" height="%4$s" rx="2.5" fill="%5$s"/>',
            $s,
            Svg::n($x),
            Svg::n($y - $size / 2),
            Svg::n($size),
            $theme->series[$s],
        );
    }

    /** Values of negative bars are written under them: keeps them off the labels of the axis. */
    protected function widenRange(float $min, float $max, float $plotHeight): array
    {
        if ($this->valueLabels !== false && $min < 0 && $this->options->yMin === null) {
            $min -= ($max - $min) * self::VALUE_LABEL_HEIGHT / $plotHeight;
        }

        return [$min, $max];
    }

    protected function outlinesText(): bool
    {
        return $this->valueLabels !== false;
    }

    /**
     * Width of a group, of a bar, and of the space between two bars.
     *
     * @return array{0: float, 1: float, 2: float}
     */
    private function barSizes(Plot $plot): array
    {
        $count = count($this->series);
        $group = $plot->width() / count($this->xLabels) * self::GROUP_SHARE;
        $gap = match (true) {
            $group / $count >= 8 => 2.0,
            $group / $count >= 4 => 1.0,
            default => 0.0,
        };
        $bar = min(self::MAX_BAR_WIDTH, ($group - ($count - 1) * $gap) / $count);

        return [$count * $bar + ($count - 1) * $gap, $bar, $gap];
    }

    protected function marks(
        array $points,
        array $baseY,
        Plot $plot,
        array $endLabels,
        ?float $highlightX,
        ?float $highlightY,
        string $clipId,
        Theme $theme,
    ): array {
        [$group, $width, $gap] = $this->barSizes($plot);

        $barsSvg = '';
        $bars = [];   // [left, top, right, bottom]
        $labels = []; // the same, then the text
        foreach ($points as $s => $row) {
            $base = $baseY[$s];
            foreach ($row as $i => $p) {
                if ($p === null) {
                    continue;
                }
                $value = $this->series[$s][$i];
                $left = $p[0] - $group / 2 + $s * ($width + $gap);
                $end = max($plot->top, min($plot->bottom, $p[1])); // yMin and yMax can cut it
                if (abs($end - $base) > 0.01) {
                    $barsSvg .= sprintf(
                        '<path class="f%d" d="%s" fill="%s"/>',
                        $s,
                        self::barPath($left, $width, $base, $end),
                        $theme->series[$s],
                    );
                    $bars[] = [$left, min($base, $end), $left + $width, max($base, $end)];
                } elseif (abs($p[1] - $base) > 0.01) {
                    continue; // entirely cut off by yMin or yMax: a value there would read as its height
                }

                $text = $this->formatTooltip($value, $s);
                $half = TextMetrics::width($text, self::AXIS_SIZE, true) / 2;
                $center = $left + $width / 2;
                $labelTop = $value < 0 ? $end + 3 : $end - self::VALUE_LABEL_HEIGHT + 3;
                $labels[] = [$center - $half, $labelTop, $center + $half, $labelTop + self::VALUE_LABEL_HEIGHT - 6, $text];
            }
        }

        if ($this->valueLabels === false || ($this->valueLabels === null && !$this->labelsFit($labels, $bars))) {
            $labels = [];
        }
        $labelsSvg = '';
        foreach ($labels as [$x1, $y1, $x2, $y2, $text]) {
            // The outline in the background's color keeps it readable over the grid.
            $labelsSvg .= sprintf(
                '<text class="t1 an" x="%s" y="%s" dy="0.32em" text-anchor="middle" font-size="%s" font-weight="600" fill="%s" stroke="%s" stroke-width="3" stroke-linejoin="round" paint-order="stroke">%s</text>',
                Svg::n(($x1 + $x2) / 2),
                Svg::n(($y1 + $y2) / 2),
                Svg::n(self::AXIS_SIZE),
                $theme->textPrimary,
                $theme->surface,
                Svg::esc($text),
            );
        }

        $obstacles = [];
        foreach ([...$bars, ...$labels] as [$x1, $y1, $x2, $y2]) {
            // The diagonals too: a small watermark could sit inside a wide bar without touching its sides.
            $obstacles[] = [[$x1, $y1], [$x2, $y1], [$x2, $y2], [$x1, $y2], [$x1, $y1], [$x2, $y2], [$x2, $y1], [$x1, $y2]];
        }

        return [['<g>' . $barsSvg . '</g>'], $labelsSvg !== '' ? ['<g>' . $labelsSvg . '</g>'] : [], $obstacles];
    }

    /** A bar with rounded corners at its end, and square ones where it starts. */
    private static function barPath(float $left, float $width, float $base, float $end): string
    {
        $r = min(self::CORNER_RADIUS, $width / 2, abs($end - $base));
        $inner = $end + ($end < $base ? $r : -$r);
        $right = $left + $width;

        return sprintf(
            'M%1$s %2$sV%3$sQ%1$s %4$s %5$s %4$sH%6$sQ%7$s %4$s %7$s %3$sV%2$sZ',
            Svg::n($left),
            Svg::n($base),
            Svg::n($inner),
            Svg::n($end),
            Svg::n($left + $r),
            Svg::n($right - $r),
            Svg::n($right),
        );
    }

    /**
     * Can every value be written without touching a bar or another value?
     *
     * @param list<array{0: float, 1: float, 2: float, 3: float, 4: string}> $labels
     * @param list<array{0: float, 1: float, 2: float, 3: float}> $bars
     */
    private function labelsFit(array $labels, array $bars): bool
    {
        if (count($labels) > 200) {
            return false; // no need to compare them all
        }
        foreach ($labels as $k => [$x1, $y1, $x2, $y2]) {
            if ($x1 < 2 || $x2 > $this->options->width - 2) {
                return false;
            }
            foreach ([...array_slice($labels, $k + 1), ...$bars] as $other) {
                if ($x1 < $other[2] + 2 && $x2 > $other[0] - 2 && $y1 < $other[3] && $y2 > $other[1]) {
                    return false;
                }
            }
        }

        return true;
    }

    /** A light wash over the whole group. */
    protected function hoverMark(int $i, array $points, Plot $plot, Theme $theme): string
    {
        $slot = $plot->width() / count($this->xLabels);
        $width = min($slot, $this->barSizes($plot)[0] + 16);

        return sprintf(
            '<rect x="%s" y="%s" width="%s" height="%s" rx="4" fill="#808080" fill-opacity="0.14"/>',
            Svg::n($this->xAt($i, $plot) - $width / 2),
            Svg::n($plot->top),
            Svg::n($width),
            Svg::n($plot->bottom - $plot->top),
        );
    }

    /** Beside the group, so the tooltip does not cover the bars it is about. */
    protected function tooltipDistance(Plot $plot): float
    {
        return $this->barSizes($plot)[0] / 2 + 12;
    }

    protected function defaultDescription(): string
    {
        $text = sprintf('Bar graph of %s by %s.', implode(', ', $this->legends), $this->xTitle !== '' ? $this->xTitle : 'category');

        if (count($this->xLabels) * count($this->series) <= 60) {
            foreach ($this->xLabels as $i => $label) {
                $values = [];
                foreach ($this->series as $s => $row) {
                    if ($row[$i] !== null) {
                        $values[] = $this->legends[$s] . ' ' . $this->formatTooltip($row[$i], $s);
                    }
                }
                $text .= sprintf(' %s: %s.', $label, $values !== [] ? implode(', ', $values) : 'no value');
            }

            return $text;
        }

        // Too much to listen to: only the range of each series.
        foreach ($this->series as $s => $row) {
            $values = array_filter($row, static fn (?float $v): bool => $v !== null);
            if ($values !== []) {
                $text .= sprintf(' %s goes from %s to %s.', $this->legends[$s], $this->formatTooltip(min($values), $s), $this->formatTooltip(max($values), $s));
            }
        }

        return $text;
    }
}
