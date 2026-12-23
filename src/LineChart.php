<?php

declare(strict_types=1);

namespace PoorSwiss\Charts;

use PoorSwiss\Charts\Internal\AnnotationLayout;
use PoorSwiss\Charts\Internal\Gradient;
use PoorSwiss\Charts\Internal\NiceScale;
use PoorSwiss\Charts\Internal\Svg;
use PoorSwiss\Charts\Internal\TextMetrics;
use PoorSwiss\Charts\Internal\TimeScale;

/**
 * A line graph rendered as a standalone SVG.
 *
 *     $chart = new LineChart(
 *         title: 'Income in retirement',
 *         xTitle: 'Age',
 *         yTitle: 'Yearly income (CHF)',
 *         legends: ['AVS', 'LPP'],
 *         xLabels: [65, 66, 67],
 *         series: [[30000, 30000, 30500], [24000, 24000, 24000]],
 *     );
 *     $chart->save('/var/www/wp-content/uploads/graphs/income.svg');
 */
final class LineChart
{
    private const float LINE_WIDTH = 2.0;
    private const float POINT_RADIUS = 4.0;
    /** Smallest distance between two end labels. */
    private const float END_LABEL_GAP = 17.0;
    private const float HIGHLIGHT_WIDTH = 2.0;
    /** On a time axis, points closer than this (px) share one tooltip. */
    private const float MIN_TOOLTIP_SPACING = 2.0;

    /** @var list<string> */
    private readonly array $legends;
    /** @var list<string> */
    private readonly array $xLabels;
    /** @var list<list<float|null>> */
    private readonly array $series;
    /** @var list<int> Empty without a time axis. */
    private readonly array $timestamps;
    private readonly ?TimeScale $timeScale;
    private readonly LineChartOptions $options;
    /** The second axis without the series that were dropped. */
    private readonly ?SecondAxis $secondAxis;
    /** @var array<int, string> Words to write next to points, by position on the x axis, without the empty ones. */
    private readonly array $annotations;
    /** @var list<ChartWarning> */
    private readonly array $warnings;

    /**
     * @param string $title Graph title (empty string for none).
     * @param string $xTitle Title of the horizontal axis (empty string for none).
     * @param string $yTitle Title of the vertical axis (empty string for none).
     * @param list<string> $legends One name per series. Legends past the last series are dropped with an E_USER_WARNING.
     * @param list<string|int|float> $xLabels One label per point on the horizontal axis.
     *        With the timeAxis option: one Unix timestamp in seconds per point, in any order.
     * @param list<list<int|float|string|null>> $series One list of values per legend, each as long as $xLabels.
     *        Series past the last legend are dropped with an E_USER_WARNING; too few series is an error.
     *        Values past the last x label are dropped with an E_USER_WARNING; too few values is an error.
     *        null or '' leaves a gap. Numeric strings (as they come from shortcodes) are accepted.
     */
    public function __construct(
        private readonly string $title,
        private readonly string $xTitle,
        private readonly string $yTitle,
        array $legends,
        array $xLabels,
        array $series,
        ?LineChartOptions $options = null,
    ) {
        $this->options = $options ?? new LineChartOptions();

        $legends = array_values($legends);
        $xLabels = array_values($xLabels);
        $series = array_values($series);

        if ($xLabels === []) {
            throw new \InvalidArgumentException('xLabels must not be empty.');
        }
        if ($series === []) {
            throw new \InvalidArgumentException('series must contain at least one series.');
        }
        $warnings = [];
        $secondAxis = $this->options->secondAxis;
        $given = max(count($legends), count($series));
        if (count($legends) > count($series)) {
            foreach (array_slice($legends, count($series), null, true) as $s => $legend) {
                $name = is_scalar($legend) ? (string) $legend : '';
                $message = sprintf(
                    'Legend "%s" (#%d, the first one is #0) has no series: got %d legends and %d series. This legend is dropped.',
                    $name,
                    $s,
                    count($legends),
                    count($series),
                );
                $warnings[] = new ChartWarning($message, $s, $name, 0, count($xLabels));
                trigger_error($message, E_USER_WARNING);
            }
            $legends = array_slice($legends, 0, count($series));
        } elseif ($legends !== [] && count($series) > count($legends)) {
            foreach (array_slice($series, count($legends), null, true) as $s => $values) {
                $message = sprintf(
                    'Series #%d (the first one is #0) has no legend: got %d legends and %d series. This series is dropped.',
                    $s,
                    count($legends),
                    $given,
                );
                $warnings[] = new ChartWarning($message, $s, null, is_array($values) ? count($values) : 0, count($xLabels));
                trigger_error($message, E_USER_WARNING);
            }
            $series = array_slice($series, 0, count($legends));
        }
        if ($secondAxis !== null && $warnings !== []) {
            // Forget what was dropped, but leave positions that never existed for the check below.
            $kept = array_filter($secondAxis->series, static fn (int $s): bool => $s < count($series) || $s >= $given);
            $secondAxis = $kept === [] ? null : new SecondAxis(
                $kept,
                $secondAxis->title,
                $secondAxis->numberFormat,
                $secondAxis->formatter,
                $secondAxis->beginAtZero,
                $secondAxis->yMin,
                $secondAxis->yMax,
            );
        }
        $this->secondAxis = $secondAxis;
        if (count($legends) !== count($series)) {
            throw new \InvalidArgumentException(sprintf(
                'There must be one legend per series: got %d legends and %d series.',
                count($legends),
                count($series),
            ));
        }

        $colorCount = count($this->options->colors ?? Theme::LIGHT_SERIES);
        if (!$this->options->gradient && count($series) > $colorCount) {
            throw new \InvalidArgumentException(sprintf(
                'At most %d series are supported with the current colors; got %d. Turn on the gradient option, pass more colors or split the graph.',
                $colorCount,
                count($series),
            ));
        }
        if (!$this->options->gradient && $this->options->darkColors !== null && count($series) > count($this->options->darkColors)) {
            throw new \InvalidArgumentException('Not enough darkColors for the number of series.');
        }

        if ($this->secondAxis !== null) {
            foreach ($this->secondAxis->series as $s) {
                if ($s >= count($series)) {
                    throw new \InvalidArgumentException(sprintf(
                        'The second axis uses series #%d but the last series is #%d (the first one is #0).',
                        $s,
                        count($series) - 1,
                    ));
                }
            }
            if (count($this->secondAxis->series) === count($series)) {
                throw new \InvalidArgumentException('At least one series must stay on the left axis.');
            }
        }

        foreach ($legends as $i => $legend) {
            if (!is_string($legend) && !is_int($legend) && !is_float($legend)) {
                throw new \InvalidArgumentException(sprintf('Legend #%d must be a string.', $i));
            }
        }
        foreach ($xLabels as $i => $label) {
            if (!is_string($label) && !is_int($label) && !is_float($label)) {
                throw new \InvalidArgumentException(sprintf('X label #%d must be a string or a number.', $i));
            }
        }

        $clean = [];
        $hasValue = false;
        foreach ($series as $s => $values) {
            if (!is_array($values)) {
                throw new \InvalidArgumentException(sprintf('Series #%d must be a list of values.', $s));
            }
            $values = array_values($values);
            if (count($values) > count($xLabels)) {
                $message = sprintf(
                    'Series "%s" has %d values but there are only %d x labels. Values past the last label are dropped.',
                    (string) $legends[$s],
                    count($values),
                    count($xLabels),
                );
                $warnings[] = new ChartWarning($message, $s, (string) $legends[$s], count($values), count($xLabels));
                trigger_error($message, E_USER_WARNING);
                $values = array_slice($values, 0, count($xLabels));
            }
            if (count($values) < count($xLabels)) {
                throw new \InvalidArgumentException(sprintf(
                    'Series "%s" has %d values but there are %d x labels.',
                    (string) $legends[$s],
                    count($values),
                    count($xLabels),
                ));
            }
            $row = [];
            foreach ($values as $i => $v) {
                if ($v === null || (is_string($v) && trim($v) === '')) {
                    $row[] = null;
                    continue;
                }
                if (is_string($v)) {
                    $v = trim($v);
                }
                if (!is_int($v) && !is_float($v) && !(is_string($v) && is_numeric($v))) {
                    throw new \InvalidArgumentException(sprintf(
                        'Value #%d of series "%s" is not a number.',
                        $i,
                        (string) $legends[$s],
                    ));
                }
                $f = (float) $v;
                if (!is_finite($f)) {
                    throw new \InvalidArgumentException(sprintf(
                        'Value #%d of series "%s" is not finite.',
                        $i,
                        (string) $legends[$s],
                    ));
                }
                $row[] = $f;
                $hasValue = true;
            }
            $clean[] = $row;
        }

        $annotations = [];
        foreach ($this->options->annotations ?? [] as $i => $text) {
            $text = trim((string) $text);
            if ($text !== '') {
                $annotations[$i] = $text;
            }
        }
        ksort($annotations);
        $extra = array_filter($annotations, static fn (int $i): bool => $i >= count($xLabels), ARRAY_FILTER_USE_KEY);
        if ($extra !== []) {
            $message = sprintf(
                'Annotation "%s" is for point #%d (the first one is #0) but there are only %d x labels. Annotations past the last label are dropped.',
                reset($extra),
                array_key_first($extra),
                count($xLabels),
            );
            $warnings[] = new ChartWarning($message, null, null, count($this->options->annotations ?? []), count($xLabels));
            trigger_error($message, E_USER_WARNING);
            $annotations = array_diff_key($annotations, $extra);
        }

        $this->warnings = $warnings;

        if (!$hasValue) {
            throw new \InvalidArgumentException('The graph has no values to plot.');
        }

        $this->legends = array_map(static fn ($l): string => (string) $l, $legends);

        if ($this->options->timeAxis === null) {
            $this->timestamps = [];
            $this->timeScale = null;
            $this->xLabels = array_map(static fn ($l): string => (string) $l, $xLabels);
            $this->series = $clean;
            $this->annotations = $annotations;

            return;
        }

        $timestamps = [];
        foreach ($xLabels as $i => $label) {
            $timestamps[] = TimeScale::parse($label, $i);
        }
        asort($timestamps);
        $order = array_keys($timestamps);
        $timestamps = array_values($timestamps);
        for ($i = 1, $n = count($timestamps); $i < $n; $i++) {
            if ($timestamps[$i] === $timestamps[$i - 1]) {
                throw new \InvalidArgumentException(sprintf('Timestamp %d is used by more than one point.', $timestamps[$i]));
            }
        }
        $this->timestamps = $timestamps;
        $this->timeScale = new TimeScale($this->options->timeAxis, $timestamps);
        $this->xLabels = array_map($this->timeScale->format(...), $timestamps);
        $this->series = array_map(
            static fn (array $row): array => array_map(static fn (int $i): ?float => $row[$i], $order),
            $clean,
        );
        $sorted = [];
        foreach ($order as $position => $i) {
            if (isset($annotations[$i])) {
                $sorted[$position] = $annotations[$i];
            }
        }
        $this->annotations = $sorted;
    }

    /**
     * Problems in the input that did not stop the graph. Empty when there are none.
     *
     * @return list<ChartWarning>
     */
    public function warnings(): array
    {
        return $this->warnings;
    }

    /**
     * Writes the SVG to $path, creating missing folders. The write is atomic:
     * a page never reads a half-written file.
     */
    public function save(string $path): void
    {
        $dir = dirname($path);
        if (!is_dir($dir) && !@mkdir($dir, 0775, true) && !is_dir($dir)) {
            throw new \RuntimeException(sprintf('Cannot create folder "%s".', $dir));
        }

        $tmp = @tempnam($dir, '.chart-');
        if ($tmp === false) {
            throw new \RuntimeException(sprintf('Cannot write in folder "%s".', $dir));
        }

        try {
            if (@file_put_contents($tmp, $this->render()) === false) {
                throw new \RuntimeException(sprintf('Cannot write "%s".', $tmp));
            }
            @chmod($tmp, 0644);
            if (!@rename($tmp, $path)) {
                throw new \RuntimeException(sprintf('Cannot move the graph to "%s".', $path));
            }
        } finally {
            if (is_file($tmp)) {
                @unlink($tmp);
            }
        }
    }

    /** Returns the SVG document as a string. */
    public function render(): string
    {
        $o = $this->options;
        $lightColors = $o->colors;
        $darkColors = $o->darkColors ?? $o->colors;
        if ($o->gradient) {
            $lightColors = Gradient::pick(array_values($lightColors ?? Theme::LIGHT_GRADIENT), count($this->series));
            $darkColors = Gradient::pick(array_values($darkColors ?? Theme::DARK_GRADIENT), count($this->series));
        }
        $light = Theme::light($lightColors, $o->titleColor);
        $dark = Theme::dark($darkColors, $o->darkTitleColor);
        $theme = $o->colorScheme === ColorScheme::Dark ? $dark : $light;

        $W = (float) $o->width;
        $H = (float) $o->height;
        $compact = $W < 520;
        $pad = $compact ? 12.0 : 20.0;
        $titleSize = $compact ? 18.0 : 21.0;
        $legendSize = 15.0;
        $axisSize = 14.0;
        $n = count($this->xLabels);
        $seriesCount = count($this->series);
        $id = $o->id ?? $this->defaultId();

        $out = [];

        // ---------- Vertical layout: title, legend, y title ----------
        $y = $pad;
        $titleLines = $this->title === '' ? [] : TextMetrics::wrap($this->title, $titleSize, $W - 2 * $pad, true);
        $titleSvg = '';
        foreach ($titleLines as $i => $line) {
            $baseline = $y + $titleSize * 0.95 + $i * $titleSize * 1.3;
            $titleSvg .= sprintf(
                '<text class="tt" x="%s" y="%s" font-size="%s" font-weight="650" fill="%s">%s</text>',
                Svg::n($pad),
                Svg::n($baseline),
                Svg::n($titleSize),
                $theme->titles,
                Svg::esc($line),
            );
        }
        if ($titleLines !== []) {
            $y += count($titleLines) * $titleSize * 1.3 + 8;
        }

        $legendSvg = '';
        if ($seriesCount >= 2) {
            $rowHeight = 22.0;
            $x = $pad;
            $rowY = $y + 10;
            foreach ($this->legends as $s => $legend) {
                $itemWidth = 18 + 7 + TextMetrics::width($legend, $legendSize);
                if ($x > $pad && $x + $itemWidth > $W - $pad) {
                    $x = $pad;
                    $rowY += $rowHeight;
                }
                $color = $theme->series[$s];
                $legendSvg .= sprintf(
                    '<line class="s%1$d" x1="%2$s" y1="%3$s" x2="%4$s" y2="%3$s" stroke="%5$s" stroke-width="3" stroke-linecap="round"/>'
                    . '<text class="t1" x="%6$s" y="%3$s" dy="0.35em" font-size="%7$s" fill="%8$s">%9$s</text>',
                    $s,
                    Svg::n($x + 1.5),
                    Svg::n($rowY),
                    Svg::n($x + 16.5),
                    $color,
                    Svg::n($x + 25),
                    Svg::n($legendSize),
                    $theme->textPrimary,
                    Svg::esc($legend),
                );
                $x += $itemWidth + 20;
            }
            $y = $rowY + 10 + 10;
        }

        $plotTop = $y + 8;
        $plotBottom = $H - $pad - $axisSize - 10 - ($this->xTitle !== '' ? $axisSize + 12 : 0);
        if ($plotBottom - $plotTop < 40) {
            throw new \InvalidArgumentException('The graph is too short for its title and legend. Increase height.');
        }
        $plotHeight = $plotBottom - $plotTop;

        // ---------- Y scale ----------
        $second = $this->secondAxis;
        [$dataMin, $dataMax] = $this->dataRange(false, $o->beginAtZero);
        if ($o->highlightY !== null) {
            $dataMin = min($dataMin, $o->highlightY);
            $dataMax = max($dataMax, $o->highlightY);
        }
        if ($o->yMin !== null) {
            $dataMin = $o->yMin;
            if ($o->yMax === null && $dataMax < $dataMin) {
                $dataMax = $dataMin; // every value is below the forced minimum
            }
        }
        if ($o->yMax !== null) {
            $dataMax = $o->yMax;
        }
        $targetTicks = (int) max(3, min(9, round($plotHeight / 55) + 1));
        $scale = NiceScale::compute($dataMin, $dataMax, $targetTicks, $o->yMin !== null, $o->yMax !== null);
        $maxAbs = max(abs($scale->min), abs($scale->max));
        $tickLabels = [];
        foreach ($scale->ticks as $tick) {
            $tickLabels[] = $this->formatAxis($tick, $scale->decimals, $maxAbs);
        }

        $rightScale = null;
        $rightLabels = [];
        if ($second !== null) {
            $rightScale = $this->rightScale($second, $scale, $targetTicks);
            $rightMaxAbs = max(abs($rightScale->min), abs($rightScale->max));
            foreach ($rightScale->ticks as $tick) {
                $rightLabels[] = $this->formatAxis($tick, $rightScale->decimals, $rightMaxAbs, true);
            }
        }

        // The highlighted value, unless yMin or yMax leaves it out of the plot.
        $highlight = $o->highlightY;
        if ($highlight !== null && ($highlight < $scale->min - 1e-9 * $scale->step || $highlight > $scale->max + 1e-9 * $scale->step)) {
            $highlight = null;
        }
        $highlightLabel = '';
        if ($highlight !== null) {
            // It can fall between two ticks and need more decimals than they do.
            $decimals = $scale->decimals;
            while ($decimals < 10 && abs(round($highlight, $decimals) - $highlight) > $scale->step * 1e-9) {
                $decimals++;
            }
            $highlightLabel = $this->formatAxis($highlight + 0.0, $decimals, $maxAbs); // + 0.0 turns -0.0 into 0.0
        }

        // ---------- Horizontal layout ----------
        $yLabelWidth = TextMetrics::width($highlightLabel, $axisSize, true);
        foreach ($tickLabels as $label) {
            $yLabelWidth = max($yLabelWidth, TextMetrics::width($label, $axisSize));
        }
        // Time axis labels are rarely right under the first and last points: see below.
        $firstXLabelHalf = $this->timeScale === null ? TextMetrics::width($this->xLabels[0], $axisSize) / 2 : 0.0;
        $lastXLabelHalf = $this->timeScale === null ? TextMetrics::width($this->xLabels[$n - 1], $axisSize) / 2 : 0.0;

        // The Y title is drawn rotated, reading bottom to top, in a column left of the tick labels.
        // With two axes, the same columns also show which series each axis is for.
        $yTitleReserve = $this->yTitle !== '' || $second !== null ? $axisSize + 12 : 0.0;
        $plotLeft = $pad + $yTitleReserve + max($yLabelWidth + 10, $firstXLabelHalf - 4);

        $endLabels = $this->endLabelTexts();
        if ((count($endLabels) - 1) * self::END_LABEL_GAP > $plotHeight + 6) {
            // Too many to stack beside the plot without leaving it.
            $endLabels = [];
        }
        $endLabelWidth = 0.0;
        foreach ($endLabels as $text) {
            $endLabelWidth = max($endLabelWidth, TextMetrics::width($text, $axisSize, true));
        }
        $rightReserve = $endLabels !== [] ? $endLabelWidth + 12 : 0.0;
        if ($rightReserve > ($W - $plotLeft) * 0.3) {
            // Labels would squash the graph: the legend and tooltips carry them instead.
            $endLabels = [];
            $rightReserve = 0.0;
        }
        if ($second !== null) {
            $rightLabelWidth = 0.0;
            foreach ($rightLabels as $label) {
                $rightLabelWidth = max($rightLabelWidth, TextMetrics::width($label, $axisSize));
            }
            $rightReserve = $rightLabelWidth + 10 + $axisSize + 12;
        }
        $plotRight = $W - $pad - max($rightReserve, $lastXLabelHalf - 4, 6);

        $timeTicks = [];
        if ($this->timeScale !== null) {
            // Narrow the plot until the outer labels fit. That can change which dates are
            // labeled, hence the loop; it settles in one or two rounds.
            for ($round = 0; $round < 4; $round++) {
                $timeTicks = $this->timeScale->ticks($plotRight - $plotLeft, $axisSize);
                $overLeft = 0.0;
                $overRight = 0.0;
                foreach ($timeTicks as $tick) {
                    $x = $plotLeft + $tick['position'] * ($plotRight - $plotLeft);
                    $half = TextMetrics::width($tick['label'], $axisSize) / 2;
                    $overLeft = max($overLeft, $pad + $yTitleReserve - 4 - ($x - $half));
                    $overRight = max($overRight, $x + $half - ($W - $pad + 4));
                }
                if ($overLeft < 0.5 && $overRight < 0.5) {
                    break;
                }
                $plotLeft += $overLeft;
                $plotRight -= $overRight;
            }
        }
        $plotWidth = $plotRight - $plotLeft;
        if ($second !== null && $plotWidth < 40) {
            throw new \InvalidArgumentException('The graph is too narrow for two Y axes. Increase width or shorten the values with compactAxis.');
        }

        $xAt = match (true) {
            $n === 1 => static fn (int $i): float => ($plotLeft + $plotRight) / 2,
            $this->timeScale !== null => fn (int $i): float => $plotLeft + $this->timeScale->position($this->timestamps[$i]) * $plotWidth,
            default => static fn (int $i): float => $plotLeft + $i * $plotWidth / ($n - 1),
        };
        $yOn = static fn (NiceScale $on, float $v): float => $plotBottom - ($v - $on->min) / ($on->max - $on->min) * $plotHeight;
        $yAt = static fn (float $v): float => $yOn($scale, $v);

        // ---------- Grid and Y axis ----------
        $gridSvg = '';
        $highlightSvg = '';
        $highlightY = null;
        if ($highlight !== null) {
            $highlightY = $yAt($highlight);
            $highlightSvg = sprintf(
                '<line class="hl" x1="%1$s" y1="%2$s" x2="%3$s" y2="%2$s" stroke="%4$s" stroke-width="%5$s" shape-rendering="crispEdges"/>'
                . '<text class="t1" x="%6$s" y="%2$s" dy="0.32em" text-anchor="end" font-size="%7$s" font-weight="600" fill="%8$s">%9$s</text>',
                Svg::n($plotLeft),
                Svg::n($highlightY),
                Svg::n($plotRight),
                $theme->textSecondary,
                Svg::n(self::HIGHLIGHT_WIDTH),
                Svg::n($plotLeft - 10),
                Svg::n($axisSize),
                $theme->textPrimary,
                Svg::esc($highlightLabel),
            );
        }
        foreach ($scale->ticks as $i => $tick) {
            $ty = $yAt($tick);
            $isZero = abs($tick) < 1e-12;
            $isBottom = abs($ty - $plotBottom) < 0.5;
            $gridSvg .= sprintf(
                '<line class="%s" x1="%s" y1="%3$s" x2="%4$s" y2="%3$s" stroke="%5$s" stroke-width="1" shape-rendering="crispEdges"/>',
                $isZero || $isBottom ? 'base' : 'grid',
                Svg::n($plotLeft),
                Svg::n($ty),
                Svg::n($plotRight),
                $isZero || $isBottom ? $theme->baseline : $theme->grid,
            );
            if ($highlightY !== null && abs($ty - $highlightY) < $axisSize + 2) {
                continue; // the highlighted value's own label takes this place
            }
            $gridSvg .= sprintf(
                '<text class="t2" x="%s" y="%s" dy="0.32em" text-anchor="end" font-size="%s" fill="%s">%s</text>',
                Svg::n($plotLeft - 10),
                Svg::n($ty),
                Svg::n($axisSize),
                $theme->textSecondary,
                Svg::esc($tickLabels[$i]),
            );
        }
        if ($scale->min < 0 && $scale->max > 0 && !in_array(0.0, $scale->ticks, true)) {
            $zy = $yAt(0.0);
            $gridSvg .= sprintf(
                '<line class="base" x1="%s" y1="%2$s" x2="%3$s" y2="%2$s" stroke="%4$s" stroke-width="1" shape-rendering="crispEdges"/>',
                Svg::n($plotLeft),
                Svg::n($zy),
                Svg::n($plotRight),
                $theme->baseline,
            );
        }

        if ($rightScale !== null) {
            foreach ($rightScale->ticks as $i => $tick) {
                $ty = $yOn($rightScale, $tick);
                $onGrid = false;
                foreach ($scale->ticks as $leftTick) {
                    $onGrid = $onGrid || abs($yAt($leftTick) - $ty) < 0.5;
                }
                if (!$onGrid) {
                    // No grid line leads to this label: a mark shows its exact height.
                    $gridSvg .= sprintf(
                        '<line class="base" x1="%s" y1="%2$s" x2="%3$s" y2="%2$s" stroke="%4$s" stroke-width="1" shape-rendering="crispEdges"/>',
                        Svg::n($plotRight),
                        Svg::n($ty),
                        Svg::n($plotRight + 5),
                        $theme->baseline,
                    );
                }
                $gridSvg .= sprintf(
                    '<text class="t2" x="%s" y="%s" dy="0.32em" font-size="%s" fill="%s">%s</text>',
                    Svg::n($plotRight + 10),
                    Svg::n($ty),
                    Svg::n($axisSize),
                    $theme->textSecondary,
                    Svg::esc($rightLabels[$i]),
                );
            }
        }

        $yTitleSvg = '';
        if ($second !== null) {
            $middle = ($plotTop + $plotBottom) / 2;
            $yTitleSvg = $this->keyedAxisTitle($this->yTitle, false, $pad + $axisSize * 0.8, $middle, $axisSize, $theme)
                . $this->keyedAxisTitle($second->title, true, $W - $pad - $axisSize * 0.2, $middle, $axisSize, $theme);
        } elseif ($this->yTitle !== '') {
            $yTitleX = $pad + $axisSize * 0.8;
            $yTitleY = ($plotTop + $plotBottom) / 2;
            $yTitleSvg = sprintf(
                '<text class="tt" x="%1$s" y="%2$s" transform="rotate(-90 %1$s %2$s)" text-anchor="middle" font-size="%3$s" font-weight="600" fill="%4$s">%5$s</text>',
                Svg::n($yTitleX),
                Svg::n($yTitleY),
                Svg::n($axisSize),
                $theme->titles,
                Svg::esc($this->yTitle),
            );
        }

        // ---------- X axis ----------
        $xLabelBaseline = $plotBottom + 10 + $axisSize * 0.8;
        /** @var list<array{0: float, 1: string}> $xAxisLabels */
        $xAxisLabels = [];
        $xAxisSvg = '';
        if ($this->timeScale !== null) {
            foreach ($timeTicks as $tick) {
                $x = $plotLeft + $tick['position'] * $plotWidth;
                $xAxisLabels[] = [$x, $tick['label']];
                // Labels sit on round dates, not on points: a mark shows the exact spot.
                $xAxisSvg .= sprintf(
                    '<line class="base" x1="%1$s" y1="%2$s" x2="%1$s" y2="%3$s" stroke="%4$s" stroke-width="1" shape-rendering="crispEdges"/>',
                    Svg::n($x),
                    Svg::n($plotBottom),
                    Svg::n($plotBottom + 5),
                    $theme->baseline,
                );
            }
        } else {
            $maxLabelWidth = 0.0;
            foreach ($this->xLabels as $label) {
                $maxLabelWidth = max($maxLabelWidth, TextMetrics::width($label, $axisSize));
            }
            $slot = $n > 1 ? $plotWidth / ($n - 1) : $plotWidth;
            $every = $n > 1 ? max(1, (int) ceil(($maxLabelWidth + 14) / $slot)) : 1;
            // Prefer round steps (1, 2, 5, 10, ...) so labels land on readable values.
            foreach ([1, 2, 3, 4, 5, 10, 20, 25, 50, 100, 200, 250, 500, 1000] as $nice) {
                if ($nice >= $every) {
                    $every = $nice;
                    break;
                }
            }
            for ($i = 0; $i < $n; $i += $every) {
                $xAxisLabels[] = [$xAt($i), $this->xLabels[$i]];
            }
        }
        foreach ($xAxisLabels as [$x, $label]) {
            $xAxisSvg .= sprintf(
                '<text class="t2" x="%s" y="%s" text-anchor="middle" font-size="%s" fill="%s">%s</text>',
                Svg::n($x),
                Svg::n($xLabelBaseline),
                Svg::n($axisSize),
                $theme->textSecondary,
                Svg::esc($label),
            );
        }
        if ($this->xTitle !== '') {
            $xAxisSvg .= sprintf(
                '<text class="tt" x="%s" y="%s" text-anchor="middle" font-size="%s" font-weight="600" fill="%s">%s</text>',
                Svg::n(($plotLeft + $plotRight) / 2),
                Svg::n($H - $pad),
                Svg::n($axisSize),
                $theme->titles,
                Svg::esc($this->xTitle),
            );
        }

        // ---------- Series ----------
        $points = [];
        foreach ($this->series as $s => $values) {
            $row = [];
            $on = $rightScale !== null && $this->isOnRight($s) ? $rightScale : $scale;
            foreach ($values as $i => $v) {
                $row[] = $v === null ? null : [$xAt($i), $yOn($on, $v)];
            }
            $points[$s] = $row;
        }

        $clipId = $id . '-clip';
        $seriesSvg = sprintf('<g clip-path="url(#%s)">', $clipId);

        if ($o->area) {
            foreach ($points as $s => $row) {
                $on = $rightScale !== null && $this->isOnRight($s) ? $rightScale : $scale;
                $baseY = $yOn($on, min(max(0.0, $on->min), $on->max));
                foreach (Svg::runs($row) as $run) {
                    if (count($run) < 2) {
                        continue;
                    }
                    $line = $o->smooth ? Svg::smoothPath($run) : Svg::linePath($run);
                    $last = $run[count($run) - 1];
                    $d = $line . 'L' . Svg::n($last[0]) . ' ' . Svg::n($baseY) . 'L' . Svg::n($run[0][0]) . ' ' . Svg::n($baseY) . 'Z';
                    $seriesSvg .= sprintf(
                        '<path class="f%d" d="%s" fill="%s" fill-opacity="0.1" stroke="none"/>',
                        $s,
                        $d,
                        $theme->series[$s],
                    );
                }
            }
        }

        foreach ($points as $s => $row) {
            $d = $o->smooth ? Svg::smoothPath($row) : Svg::linePath($row);
            $seriesSvg .= sprintf(
                '<path class="s%d" d="%s" fill="none" stroke="%s" stroke-width="%s" stroke-linejoin="round" stroke-linecap="round"/>',
                $s,
                $d,
                $theme->series[$s],
                Svg::n(self::LINE_WIDTH),
            );
        }
        $seriesSvg .= '</g>';

        $showPoints = $o->showPoints ?? ($n <= 24);
        $pointsSvg = '';
        foreach ($points as $s => $row) {
            foreach ($row as $i => $p) {
                if ($p === null) {
                    continue;
                }
                $isolated = ($row[$i - 1] ?? null) === null && ($row[$i + 1] ?? null) === null;
                if (!$showPoints && !$isolated) {
                    continue;
                }
                $pointsSvg .= $this->dot($s, $p[0], $p[1], self::POINT_RADIUS, $theme);
            }
        }

        // ---------- End labels ----------
        $endSvg = '';
        if ($endLabels !== []) {
            $items = [];
            foreach ($endLabels as $s => $text) {
                $p = $points[$s][$n - 1];
                $items[] = ['s' => $s, 'text' => $text, 'lineY' => $p[1], 'y' => $p[1]];
                if (!$showPoints) {
                    $endSvg .= $this->dot($s, $p[0], $p[1], self::POINT_RADIUS, $theme);
                }
            }
            $items = $this->spreadLabels($items, self::END_LABEL_GAP, $plotTop, $plotBottom);
            foreach ($items as $item) {
                $labelX = $plotRight + 12;
                if (abs($item['y'] - $item['lineY']) > 1.5) {
                    $endSvg .= sprintf(
                        '<path class="grid-strong" d="M%s %sL%s %s" fill="none" stroke="%s" stroke-width="1"/>',
                        Svg::n($plotRight + 5),
                        Svg::n($item['lineY']),
                        Svg::n($labelX - 3),
                        Svg::n($item['y']),
                        $theme->baseline,
                    );
                }
                $endSvg .= sprintf(
                    '<text class="t1" x="%s" y="%s" dy="0.32em" font-size="%s" font-weight="600" fill="%s">%s</text>',
                    Svg::n($labelX),
                    Svg::n($item['y']),
                    Svg::n($axisSize),
                    $theme->textPrimary,
                    Svg::esc($item['text']),
                );
            }
        }

        // ---------- Annotations ----------
        $drawnLines = [];
        foreach ($points as $row) {
            foreach (Svg::runs($row) as $run) {
                $drawnLines[] = $o->smooth ? Svg::smoothPoints($run) : $run;
            }
        }
        $annotationSvg = '';
        $annotationBoxes = [];
        if ($this->annotations !== []) {
            [$annotationSvg, $annotationBoxes] = $this->annotationLayer(
                $points,
                $drawnLines,
                $showPoints,
                $plotLeft,
                $plotRight,
                $plotTop,
                $plotBottom,
                $highlightY,
                $axisSize,
                $theme,
            );
        }

        // ---------- Hover layer ----------
        $hoverSvg = $o->interactive
            ? $this->hoverLayer($points, $xAt, $plotLeft, $plotRight, $plotTop, $plotBottom, $W, $H, $theme, $id)
            : '';

        // ---------- What the watermark should not cover ----------
        $watermarkObstacles = $highlightY !== null ? [[[$plotLeft, $highlightY], [$plotRight, $highlightY]]] : [];
        array_push($watermarkObstacles, ...$drawnLines, ...$annotationBoxes);

        // ---------- Assemble ----------
        $titleId = $id . '-title';
        $descId = $id . '-desc';
        $out[] = sprintf(
            '<svg xmlns="http://www.w3.org/2000/svg" id="%s" class="poorswiss-chart" viewBox="0 0 %s %s" width="%2$s" height="%3$s" role="img" aria-labelledby="%s %s" font-family="%s" style="max-width:100%%;height:auto">',
            Svg::esc($id),
            Svg::n($W),
            Svg::n($H),
            Svg::esc($titleId),
            Svg::esc($descId),
            Svg::esc($o->fontFamily),
        );
        $out[] = sprintf('<title id="%s">%s</title>', Svg::esc($titleId), Svg::esc($this->title !== '' ? $this->title : 'Line graph'));
        $out[] = sprintf('<desc id="%s">%s</desc>', Svg::esc($descId), Svg::esc($o->description ?? $this->defaultDescription()));
        $out[] = '<style>' . $this->css($id, $light, $dark) . '</style>';
        $out[] = sprintf(
            '<defs><clipPath id="%s"><rect x="%s" y="%s" width="%s" height="%s"/></clipPath></defs>',
            Svg::esc($clipId),
            Svg::n($plotLeft - self::POINT_RADIUS),
            Svg::n($plotTop - self::POINT_RADIUS),
            Svg::n($plotWidth + 2 * self::POINT_RADIUS),
            Svg::n($plotHeight + 2 * self::POINT_RADIUS),
        );
        if ($o->background) {
            $out[] = sprintf('<rect class="bg" width="100%%" height="100%%" fill="%s"/>', $theme->surface);
        }
        $out[] = $titleSvg . $legendSvg . $yTitleSvg;
        $out[] = '<g>' . $gridSvg . '</g>';
        $out[] = $this->watermark($plotLeft, $plotRight, $plotTop, $plotBottom, $watermarkObstacles);
        $out[] = '<g>' . $xAxisSvg . '</g>';
        if ($highlightSvg !== '') {
            $out[] = '<g>' . $highlightSvg . '</g>';
        }
        $out[] = $seriesSvg;
        $out[] = '<g>' . $pointsSvg . '</g>';
        $out[] = '<g>' . $endSvg . '</g>';
        if ($annotationSvg !== '') {
            $out[] = '<g>' . $annotationSvg . '</g>';
        }
        $out[] = $hoverSvg;
        $out[] = '</svg>';

        return implode("\n", $out) . "\n";
    }

    // =====================================================================

    private function isOnRight(int $s): bool
    {
        return in_array($s, $this->secondAxis->series ?? [], true);
    }

    /**
     * Lowest and highest value of the series on one axis.
     *
     * @return array{0: float, 1: float}
     */
    private function dataRange(bool $right, bool $beginAtZero): array
    {
        $min = INF;
        $max = -INF;
        foreach ($this->series as $s => $values) {
            if ($this->isOnRight($s) !== $right) {
                continue;
            }
            foreach ($values as $v) {
                if ($v !== null) {
                    $min = min($min, $v);
                    $max = max($max, $v);
                }
            }
        }

        if ($min > $max) {
            return [0.0, 1.0]; // every value on this axis is a gap
        }
        if ($beginAtZero) {
            $min = min($min, 0.0);
            $max = max($max, 0.0);
        }

        return [$min, $max];
    }

    private function rightScale(SecondAxis $axis, NiceScale $left, int $targetTicks): NiceScale
    {
        [$min, $max] = $this->dataRange(true, $axis->beginAtZero);
        if ($axis->yMin !== null) {
            $min = $axis->yMin;
            if ($axis->yMax === null && $max < $min) {
                $max = $min; // every value is below the forced minimum
            }
        }
        $scale = null;
        if ($axis->yMax === null) {
            $scale = NiceScale::matching($left, $min, $max, $axis->yMin !== null);
        } else {
            $max = $axis->yMax;
        }

        return $scale ?? NiceScale::compute($min, $max, $targetTicks, $axis->yMin !== null, $axis->yMax !== null);
    }

    /**
     * Rotated axis title after one color key per series on that axis, so readers can
     * tell which line to read on which side.
     */
    private function keyedAxisTitle(string $title, bool $right, float $x, float $middle, float $size, Theme $theme): string
    {
        $keyLength = 15.0;
        $gap = 6.0;
        $keys = array_values(array_filter(array_keys($this->series), fn (int $s): bool => $this->isOnRight($s) === $right));
        $length = count($keys) * ($keyLength + $gap) - $gap;
        if ($title !== '') {
            $length += $gap + TextMetrics::width($title, $size, true);
        }

        $svg = '';
        $y = $middle + $length / 2; // drawn bottom to top, like the text
        foreach ($keys as $s) {
            $svg .= sprintf(
                '<line class="s%1$d" x1="%2$s" y1="%3$s" x2="%2$s" y2="%4$s" stroke="%5$s" stroke-width="3" stroke-linecap="round"/>',
                $s,
                Svg::n($x - $size * 0.35),
                Svg::n($y - 1.5),
                Svg::n($y - $keyLength + 1.5),
                $theme->series[$s],
            );
            $y -= $keyLength + $gap;
        }
        if ($title !== '') {
            $svg .= sprintf(
                '<text class="tt" x="%1$s" y="%2$s" transform="rotate(-90 %1$s %2$s)" font-size="%3$s" font-weight="600" fill="%4$s">%5$s</text>',
                Svg::n($x),
                Svg::n($y),
                Svg::n($size),
                $theme->titles,
                Svg::esc($title),
            );
        }

        return $svg;
    }

    /**
     * What writes the values of one axis: the right axis falls back to the left one's settings.
     *
     * @return array{0: NumberFormat, 1: \Closure|null}
     */
    private function format(bool $right): array
    {
        $axis = $right ? $this->secondAxis : null;
        if ($axis !== null && ($axis->numberFormat !== null || $axis->formatter !== null)) {
            return [$axis->numberFormat ?? $this->options->numberFormat, $axis->formatter];
        }

        return [$this->options->numberFormat, $this->options->formatter];
    }

    private function formatValue(float $value, int $s): string
    {
        [$numberFormat, $formatter] = $this->format($this->isOnRight($s));

        return $formatter !== null ? (string) $formatter($value) : $numberFormat->format($value);
    }

    private function formatTooltip(float $value, int $s): string
    {
        [$numberFormat, $formatter] = $this->format($this->isOnRight($s));

        return $formatter !== null ? (string) $formatter($value) : $numberFormat->formatTooltip($value);
    }

    private function formatAxis(float $value, int $stepDecimals, float $maxAbs, bool $right = false): string
    {
        [$numberFormat, $formatter] = $this->format($right);

        return $formatter !== null ? (string) $formatter($value) : $numberFormat->formatAxis($value, $stepDecimals, $maxAbs);
    }

    /**
     * Text of each end label, keyed by series index. Only series that have a value
     * at the last x position get one. None with a second axis: its labels are there.
     *
     * @return array<int, string>
     */
    private function endLabelTexts(): array
    {
        $mode = $this->options->endLabels;
        if ($mode === EndLabels::None || $this->secondAxis !== null) {
            return [];
        }
        $last = count($this->xLabels) - 1;
        $texts = [];
        foreach ($this->series as $s => $values) {
            $v = $values[$last];
            if ($v === null) {
                continue;
            }
            $texts[$s] = match ($mode) {
                EndLabels::Value => $this->formatValue($v, $s),
                EndLabels::Name => $this->legends[$s],
                EndLabels::NameAndValue => $this->legends[$s] . ' ' . $this->formatValue($v, $s),
            };
        }

        return $texts;
    }

    /**
     * Moves labels apart vertically so none overlap, keeping them inside the plot.
     *
     * @param list<array{s: int, text: string, lineY: float, y: float}> $items
     * @return list<array{s: int, text: string, lineY: float, y: float}>
     */
    private function spreadLabels(array $items, float $gap, float $top, float $bottom): array
    {
        usort($items, static fn (array $a, array $b): int => $a['lineY'] <=> $b['lineY']);
        $count = count($items);
        for ($i = 1; $i < $count; $i++) {
            if ($items[$i]['y'] - $items[$i - 1]['y'] < $gap) {
                $items[$i]['y'] = $items[$i - 1]['y'] + $gap;
            }
        }
        if ($count > 0 && $items[$count - 1]['y'] > $bottom) {
            $items[$count - 1]['y'] = $bottom;
            for ($i = $count - 2; $i >= 0; $i--) {
                if ($items[$i + 1]['y'] - $items[$i]['y'] < $gap) {
                    $items[$i]['y'] = $items[$i + 1]['y'] - $gap;
                }
            }
        }
        if ($count > 0 && $items[0]['y'] < $top - 6) {
            $shift = $top - 6 - $items[0]['y'];
            foreach ($items as &$item) {
                $item['y'] += $shift;
            }
            unset($item);
        }

        return $items;
    }

    /**
     * The words next to annotated points. Points outside the plot (cut by yMin or yMax) get none.
     *
     * @param array<int, list<array{0: float, 1: float}|null>> $points
     * @param list<list<array{0: float, 1: float}>> $lines The series as drawn, as polylines.
     * @return array{0: string, 1: list<list<array{0: float, 1: float}>>} The SVG, and the outline of each text.
     */
    private function annotationLayer(
        array $points,
        array $lines,
        bool $showPoints,
        float $left,
        float $right,
        float $top,
        float $bottom,
        ?float $highlightY,
        float $size,
        Theme $theme,
    ): array {
        $svg = '';
        $items = [];
        $dots = $showPoints ? array_merge(...array_map(static fn (array $row): array => array_values(array_filter($row)), array_values($points))) : [];
        foreach ($this->annotations as $i => $text) {
            foreach ($points as $s => $row) {
                $p = $row[$i];
                if ($p === null || $p[1] < $top - 0.5 || $p[1] > $bottom + 0.5) {
                    continue;
                }
                $wrapped = TextMetrics::wrap($text, $size, min(240.0, ($right - $left) * 0.45));
                $width = max(array_map(static fn (string $line): float => TextMetrics::width($line, $size), $wrapped));
                $items[] = ['x' => $p[0], 'y' => $p[1], 'lines' => $wrapped, 'width' => $width];
                if (!$showPoints) {
                    $svg .= $this->dot($s, $p[0], $p[1], self::POINT_RADIUS, $theme);
                    $dots[] = $p;
                }
                break;
            }
        }

        $layout = new AnnotationLayout($left + 4, $right, $top - 6, $bottom - 2, $lines, $dots, self::POINT_RADIUS, $highlightY);
        $boxes = [];
        $texts = '';
        foreach ($layout->place($items) as $label) {
            if ($label['leader'] !== null) {
                [[$x1, $y1], [$x2, $y2]] = $label['leader'];
                $length = max(1.0, hypot($x2 - $x1, $y2 - $y1));
                $start = (self::POINT_RADIUS + 2) / $length; // next to the dot, not over it
                $svg .= sprintf(
                    '<path class="xh" d="M%s %sL%s %s" fill="none" stroke="%s" stroke-width="1"/>',
                    Svg::n($x1 + ($x2 - $x1) * $start),
                    Svg::n($y1 + ($y2 - $y1) * $start),
                    Svg::n($x2),
                    Svg::n($y2),
                    $theme->textSecondary,
                );
            }
            $x = $label['x'] + match ($label['anchor']) {
                'start' => 0.0,
                'middle' => $label['width'] / 2,
                default => $label['width'],
            };
            foreach ($label['lines'] as $k => $line) {
                // The outline in the background's color keeps the words readable over a line.
                $texts .= sprintf(
                    '<text class="t1 an" x="%s" y="%s" dy="0.32em" text-anchor="%s" font-size="%s" fill="%s" stroke="%s" stroke-width="3" stroke-linejoin="round" paint-order="stroke">%s</text>',
                    Svg::n($x),
                    Svg::n($label['y'] + ($k + 0.5) * AnnotationLayout::LINE_HEIGHT),
                    $label['anchor'],
                    Svg::n($size),
                    $theme->textPrimary,
                    $theme->surface,
                    Svg::esc($line),
                );
            }
            [$x1, $y1, $x2, $y2] = [$label['x'], $label['y'], $label['x'] + $label['width'], $label['y'] + $label['height']];
            $boxes[] = [[$x1, $y1], [$x2, $y1], [$x2, $y2], [$x1, $y2], [$x1, $y1]];
        }

        return [$svg . $texts, $boxes];
    }

    private function dot(int $s, float $x, float $y, float $r, Theme $theme): string
    {
        return sprintf(
            '<circle class="f%d ring" cx="%s" cy="%s" r="%s" fill="%s" stroke="%s" stroke-width="2"/>',
            $s,
            Svg::n($x),
            Svg::n($y),
            Svg::n($r),
            $theme->series[$s],
            $theme->surface,
        );
    }

    /**
     * One invisible column per x position. Hovering it shows a crosshair, larger
     * dots and a tooltip with every series' value. Pure CSS, no JavaScript.
     *
     * @param array<int, list<array{0: float, 1: float}|null>> $points
     * @param \Closure(int): float $xAt
     */
    private function hoverLayer(
        array $points,
        \Closure $xAt,
        float $plotLeft,
        float $plotRight,
        float $plotTop,
        float $plotBottom,
        float $W,
        float $H,
        Theme $theme,
        string $id,
    ): string {
        $size = 14.0;
        $rowHeight = 21.0;
        $padX = 10.0;
        $headerHeight = 25.0;

        $nameWidth = 0.0;
        foreach ($this->legends as $legend) {
            $nameWidth = max($nameWidth, TextMetrics::width($legend, $size));
        }

        // With too many series to fit in one column, the tooltip continues in a second one, and so on.
        $columnGap = 22.0;
        $fitting = max(1, (int) floor(($H - 4 - $plotTop - $headerHeight - 6) / $rowHeight));
        $columns = (int) ceil(count($this->series) / $fitting);
        $perColumn = (int) ceil(count($this->series) / $columns);

        $shown = $this->tooltipPoints($xAt);
        $shownCount = count($shown);

        $svg = '<g class="hover">';
        foreach ($shown as $k => $i) {
            $x = $xAt($i);
            // Each column reaches halfway to its neighbours; the outer two are symmetric.
            $before = $k > 0 ? $x - $xAt($shown[$k - 1]) : null;
            $after = $k < $shownCount - 1 ? $xAt($shown[$k + 1]) - $x : null;
            $bandLeft = max($plotLeft - 8, $x - ($before ?? $after ?? $plotRight - $plotLeft) / 2);
            $bandRight = min($plotRight + 8, $x + ($after ?? $before ?? $plotRight - $plotLeft) / 2);

            $rows = [];
            $valueWidth = 0.0;
            foreach ($this->series as $s => $values) {
                $text = $values[$i] === null ? '–' : $this->formatTooltip($values[$i], $s);
                $rows[] = [$s, $text];
                $valueWidth = max($valueWidth, TextMetrics::width($text, $size, true));
            }
            $header = $this->xLabels[$i];
            $headerWidth = TextMetrics::width($header, $size, true);
            $columnWidth = 14 + $nameWidth + 18 + $valueWidth;
            if ($columns === 1) {
                $columnWidth = max($headerWidth, $columnWidth);
            }
            $tipWidth = max($headerWidth, $columns * $columnWidth + ($columns - 1) * $columnGap) + 2 * $padX;
            $tipHeight = $headerHeight + $perColumn * $rowHeight + 6;

            $tipX = $x + 14;
            if ($tipX + $tipWidth > $W - 4) {
                $tipX = $x - 14 - $tipWidth;
            }
            if ($tipX < 4) {
                // Fits on neither side of the point: keep it inside the image.
                $tipX = max(4.0, min($x + 14, $W - 4 - $tipWidth));
            }
            $tipY = $plotTop;

            $svg .= '<g class="h">';
            $svg .= sprintf(
                '<rect class="band" x="%s" y="%s" width="%s" height="%s" fill="#000" fill-opacity="0" pointer-events="all"/>',
                Svg::n($bandLeft),
                Svg::n($plotTop - 8),
                Svg::n(max(1.0, $bandRight - $bandLeft)),
                Svg::n($plotBottom - $plotTop + 16),
            );
            $svg .= '<g class="tip">';
            $svg .= sprintf(
                '<line class="xh" x1="%1$s" y1="%2$s" x2="%1$s" y2="%3$s" stroke="%4$s" stroke-width="1" stroke-opacity="0.6"/>',
                Svg::n($x),
                Svg::n($plotTop),
                Svg::n($plotBottom),
                $theme->textSecondary,
            );
            foreach ($points as $s => $row) {
                if ($row[$i] !== null) {
                    $svg .= $this->dot($s, $row[$i][0], $row[$i][1], 5.0, $theme);
                }
            }
            $svg .= sprintf(
                '<rect class="tipbox" x="%s" y="%s" width="%s" height="%s" rx="8" fill="%s" stroke="%s" filter="url(#%s-shadow)"/>',
                Svg::n($tipX),
                Svg::n($tipY),
                Svg::n($tipWidth),
                Svg::n($tipHeight),
                $theme->surface,
                $theme->tooltipBorder,
                Svg::esc($id),
            );
            $svg .= sprintf(
                '<text class="t1" x="%s" y="%s" font-size="%s" font-weight="650" fill="%s">%s</text>',
                Svg::n($tipX + $padX),
                Svg::n($tipY + 19),
                Svg::n($size),
                $theme->textPrimary,
                Svg::esc($header),
            );
            foreach ($rows as $r => [$s, $text]) {
                $ry = $tipY + $headerHeight + $r % $perColumn * $rowHeight + 10;
                $rowLeft = $tipX + $padX + intdiv($r, $perColumn) * ($columnWidth + $columnGap);
                $svg .= sprintf(
                    '<line class="s%1$d" x1="%2$s" y1="%3$s" x2="%4$s" y2="%3$s" stroke="%5$s" stroke-width="3" stroke-linecap="round"/>',
                    $s,
                    Svg::n($rowLeft + 1.5),
                    Svg::n($ry),
                    Svg::n($rowLeft + 9.5),
                    $theme->series[$s],
                );
                $svg .= sprintf(
                    '<text class="t2" x="%s" y="%s" dy="0.32em" font-size="%s" fill="%s">%s</text>',
                    Svg::n($rowLeft + 14),
                    Svg::n($ry),
                    Svg::n($size),
                    $theme->textSecondary,
                    Svg::esc($this->legends[$s]),
                );
                $svg .= sprintf(
                    '<text class="t1" x="%s" y="%s" dy="0.32em" text-anchor="end" font-size="%s" font-weight="600" fill="%s">%s</text>',
                    Svg::n($rowLeft + $columnWidth),
                    Svg::n($ry),
                    Svg::n($size),
                    $theme->textPrimary,
                    Svg::esc($text),
                );
            }
            $svg .= '</g></g>';
        }
        $svg .= '</g>';

        $filter = sprintf(
            '<defs><filter id="%s-shadow" x="-20%%" y="-20%%" width="140%%" height="160%%">'
            . '<feDropShadow dx="0" dy="2" stdDeviation="4" flood-color="#000" flood-opacity="0.12"/></filter></defs>',
            Svg::esc($id),
        );

        return $filter . $svg;
    }

    /**
     * Indexes of the points that get a tooltip. On a time axis, points can be far
     * closer than a mouse can tell apart (a century of daily values): leaving some
     * out keeps the file small. The line itself still goes through every point.
     *
     * @param \Closure(int): float $xAt
     * @return list<int>
     */
    private function tooltipPoints(\Closure $xAt): array
    {
        $n = count($this->xLabels);
        if ($this->timeScale === null || $n < 3) {
            return range(0, $n - 1);
        }

        $end = $xAt($n - 1);
        $shown = [0];
        $previous = $xAt(0);
        for ($i = 1; $i < $n - 1; $i++) {
            $x = $xAt($i);
            if ($x - $previous >= self::MIN_TOOLTIP_SPACING && $end - $x >= self::MIN_TOOLTIP_SPACING) {
                $shown[] = $i;
                $previous = $x;
            }
        }
        $shown[] = $n - 1;

        return $shown;
    }

    /**
     * The watermark image, embedded as a data URI so it also shows when the SVG
     * is loaded with <img> (which blocks external files), and so its own ids and
     * styles can never clash with the graph's. Sits in a corner of the plot,
     * behind the lines.
     *
     * @param list<list<array{0: float, 1: float}>> $lines What the watermark should stay clear of, as polylines.
     */
    private function watermark(float $left, float $right, float $top, float $bottom, array $lines): string
    {
        $path = $this->options->watermark;
        if ($path === null || $this->options->watermarkOpacity <= 0.0) {
            return '';
        }

        $bytes = @file_get_contents($path);
        if ($bytes === false || $bytes === '') {
            throw new \RuntimeException(sprintf('Cannot read the watermark "%s".', $path));
        }
        $mime = match (strtolower(pathinfo($path, PATHINFO_EXTENSION))) {
            'svg' => 'image/svg+xml',
            'png' => 'image/png',
            'jpg', 'jpeg' => 'image/jpeg',
            'webp' => 'image/webp',
            default => throw new \InvalidArgumentException('The watermark must be an .svg, .png, .jpg or .webp file.'),
        };

        // The box scales with the plot; the image keeps its proportions inside
        // it and hugs the corner.
        $inset = 8.0;
        $height = max(14.0, min(40.0, ($bottom - $top) * 0.12));
        $width = min(($right - $left) * 0.35, $height * 10);

        $corner = $this->options->watermarkCorner;
        if ($corner === null) {
            // Only the part of the box that the image fills has to be free.
            $ratio = self::imageRatio($bytes, $mime) ?? $width / $height;
            $corner = self::freeCorner(
                $left + $inset,
                $right - $inset,
                $top + $inset,
                $bottom - $inset,
                min($width, $height * $ratio),
                min($height, $width / $ratio),
                $lines,
            );
        }
        $atLeft = $corner === WatermarkCorner::TopLeft || $corner === WatermarkCorner::BottomLeft;
        $atTop = $corner === WatermarkCorner::TopLeft || $corner === WatermarkCorner::TopRight;

        return sprintf(
            '<image class="wm" x="%s" y="%s" width="%s" height="%s" preserveAspectRatio="%s%s meet" opacity="%s" href="data:%s;base64,%s" aria-hidden="true"/>',
            Svg::n($atLeft ? $left + $inset : $right - $inset - $width),
            Svg::n($atTop ? $top + $inset : $bottom - $inset - $height),
            Svg::n($width),
            Svg::n($height),
            $atLeft ? 'xMin' : 'xMax',
            $atTop ? 'YMin' : 'YMax',
            Svg::n($this->options->watermarkOpacity),
            $mime,
            base64_encode($bytes),
        );
    }

    /**
     * The first corner where an image of this size touches none of the lines.
     * Bottom right when every corner is taken.
     *
     * @param list<list<array{0: float, 1: float}>> $lines
     */
    private static function freeCorner(
        float $left,
        float $right,
        float $top,
        float $bottom,
        float $width,
        float $height,
        array $lines,
    ): WatermarkCorner {
        $corners = [
            [WatermarkCorner::BottomRight, $right - $width, $bottom - $height],
            [WatermarkCorner::BottomLeft, $left, $bottom - $height],
            [WatermarkCorner::TopRight, $right - $width, $top],
            [WatermarkCorner::TopLeft, $left, $top],
        ];
        $margin = self::POINT_RADIUS + 2; // room for the dots and the thickness of the lines

        foreach ($corners as [$corner, $x, $y]) {
            foreach ($lines as $line) {
                foreach ($line as $i => $point) {
                    // The first point is tested alone, for lines of a single point.
                    if (Svg::segmentTouches($line[max(0, $i - 1)], $point, $x - $margin, $y - $margin, $x + $width + $margin, $y + $height + $margin)) {
                        continue 3;
                    }
                }
            }

            return $corner;
        }

        return WatermarkCorner::BottomRight;
    }

    /** Width of an image divided by its height, or null when the file does not say. */
    private static function imageRatio(string $bytes, string $mime): ?float
    {
        if ($mime === 'image/svg+xml') {
            $number = '([0-9.]+(?:[eE][+-]?[0-9]+)?)';
            $found = preg_match('/<svg\b[^>]*\sviewBox\s*=\s*["\']\s*[^\s,"\']+[\s,]+[^\s,"\']+[\s,]+' . $number . '[\s,]+' . $number . '/', $bytes, $m);
            [$width, $height] = $found === 1 ? [(float) $m[1], (float) $m[2]] : [0.0, 0.0];
        } else {
            [$width, $height] = @getimagesizefromstring($bytes) ?: [0, 0];
        }

        return $width > 0 && $height > 0 ? $width / $height : null;
    }

    private function css(string $id, Theme $light, Theme $dark): string
    {
        $sel = '#' . $id;
        $css = sprintf('%1$s .hover .tip{opacity:0;transition:opacity .12s ease;pointer-events:none}', $sel)
            . sprintf('%1$s .hover .h:hover .tip{opacity:1}', $sel)
            . sprintf('%1$s text{font-variant-numeric:tabular-nums}', $sel);

        if ($this->options->colorScheme === ColorScheme::Auto) {
            $css .= '@media (prefers-color-scheme: dark){' . $this->themeRules($sel, $dark) . '}';
        }

        return $css;
    }

    /** CSS rules that repaint every themed element in $theme's colors. */
    private function themeRules(string $sel, Theme $t): string
    {
        $css = sprintf(
            '%1$s .bg{fill:%2$s}%1$s .t1{fill:%3$s}%1$s .t2{fill:%4$s}%1$s .grid{stroke:%5$s}'
            . '%1$s .base,%1$s .grid-strong{stroke:%6$s}%1$s .ring{stroke:%2$s}%1$s .xh,%1$s .hl{stroke:%4$s}'
            . '%1$s .tipbox{fill:%2$s;stroke:%7$s}%1$s .tt{fill:%8$s}',
            $sel,
            $t->surface,
            $t->textPrimary,
            $t->textSecondary,
            $t->grid,
            $t->baseline,
            $t->tooltipBorder,
            $t->titles,
        );
        if ($this->annotations !== []) {
            $css .= sprintf('%s .an{stroke:%s}', $sel, $t->surface);
        }
        foreach ($this->series as $s => $_) {
            $css .= sprintf('%1$s .s%2$d{stroke:%3$s}%1$s .f%2$d{fill:%3$s}', $sel, $s, $t->series[$s]);
        }

        return $css;
    }

    private function defaultId(): string
    {
        $data = [$this->title, $this->legends, $this->xLabels, $this->series];
        if ($this->timestamps !== []) {
            $data[] = $this->timestamps;
        }
        if ($this->secondAxis !== null) {
            $data[] = $this->secondAxis->series;
        }
        if ($this->annotations !== []) {
            $data[] = $this->annotations;
        }

        return 'lc-' . hash('crc32b', serialize($data));
    }

    private function defaultDescription(): string
    {
        $n = count($this->xLabels);
        $text = sprintf(
            'Line graph of %s over %s, from %s to %s.',
            implode(', ', $this->legends),
            $this->xTitle !== '' ? $this->xTitle : 'the x axis',
            $this->xLabels[0],
            $this->xLabels[$n - 1],
        );
        $parts = [];
        foreach ($this->series as $s => $values) {
            $first = null;
            $last = null;
            foreach ($values as $v) {
                if ($v !== null) {
                    $first ??= $v;
                    $last = $v;
                }
            }
            if ($first !== null) {
                $parts[] = sprintf('%s goes from %s to %s', $this->legends[$s], $this->formatValue($first, $s), $this->formatValue($last, $s));
            }
        }

        $text .= $parts !== [] ? ' ' . implode('; ', $parts) . '.' : '';

        $notes = [];
        foreach ($this->annotations as $i => $annotation) {
            $notes[] = $this->xLabels[$i] . ': ' . $annotation;
        }

        return $text . ($notes !== [] ? ' Annotations: ' . implode('; ', $notes) . '.' : '');
    }
}
