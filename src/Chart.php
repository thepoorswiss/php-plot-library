<?php

declare(strict_types=1);

namespace PoorSwiss\Charts;

use PoorSwiss\Charts\Internal\Gradient;
use PoorSwiss\Charts\Internal\NiceScale;
use PoorSwiss\Charts\Internal\Plot;
use PoorSwiss\Charts\Internal\Svg;
use PoorSwiss\Charts\Internal\TextMetrics;
use PoorSwiss\Charts\Internal\TimeScale;

/**
 * What every kind of graph has in common: checking the input, title, legend, axes, grid,
 * tooltips, watermark, colors and saving. The subclasses draw the data itself.
 */
abstract class Chart
{
    protected const float POINT_RADIUS = 4.0;
    protected const float LEGEND_SIZE = 15.0;
    /** Width of the arrow before "Lower is better", with the gap after it. */
    private const float BETTER_ARROW_ROOM = 16.0;
    protected const float AXIS_SIZE = 14.0;
    /** Distance between two lines of the same label under the axis. */
    protected const float LABEL_LINE_HEIGHT = 18.0;
    /** Angle of slanted labels under the axis, in degrees. */
    protected const float LABEL_SLANT = 35.0;
    /** Smallest distance between two end labels. */
    protected const float END_LABEL_GAP = 17.0;
    private const float HIGHLIGHT_WIDTH = 2.0;
    /** On a time axis, points closer than this (px) share one tooltip. */
    private const float MIN_TOOLTIP_SPACING = 2.0;
    /** Stands for the id until the drawing is done. SVG text can't contain null characters, so it never clashes. */
    private const string ID_PLACEHOLDER = "\0id\0";
    /** Sides of the phone drawing to try, from the largest text to the smallest. It is always a square. */
    private const array PHONE_SIZES = [400, 460, 530, 610, 700];

    /** @var list<string> */
    protected readonly array $legends;
    /** @var list<string> */
    protected readonly array $xLabels;
    /** @var list<list<float|null>> */
    protected readonly array $series;
    /** @var list<int> Empty without a time axis. */
    protected readonly array $timestamps;
    protected readonly ?TimeScale $timeScale;
    protected LineChartOptions $options;
    /** Whether everything had enough room in the last drawing. Only the phone drawing looks at it. */
    protected bool $fits = true;
    /** The second axis without the series that were dropped. */
    protected readonly ?SecondAxis $secondAxis;
    /** @var array<int, string> Words to write next to points, by position on the x axis, without the empty ones. */
    protected readonly array $annotations;
    /** @var array{0: float, 1: string}|null Where the highlighted vertical line is (a position among the labels, or a timestamp), and its label. */
    private readonly ?array $highlightedX;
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
     *        Values past the last x label are dropped with an E_USER_WARNING. With too few values, also with a warning,
     *        labels that no series reaches are dropped, and otherwise the last value is repeated.
     *        null or '' leaves a gap. Numeric strings (as they come from shortcodes) are accepted.
     */
    public function __construct(
        private readonly string $title,
        protected readonly string $xTitle,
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

        // Labels that no series reaches are dropped, except when there is no value at all (an error, below).
        $labelCount = count($xLabels);
        $longest = max(array_map(static fn ($values): int => is_array($values) ? count($values) : 0, $series));
        $givenLabels = $xLabels;
        if ($longest > 0 && $longest < $labelCount) {
            $xLabels = array_slice($xLabels, 0, $longest);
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
            if (count($values) < $labelCount) {
                $fixes = [];
                if (count($values) < count($xLabels)) {
                    // Other series have real values there, so the labels must stay.
                    $fixes[] = $values === [] ? 'This series is left empty.' : 'Its last value is repeated.';
                }
                if (count($xLabels) < $labelCount) {
                    $fixes[] = 'Labels that no series has a value for are dropped.';
                }
                $message = sprintf(
                    'Series "%s" has %d values but there are %d x labels: nothing from label "%s" on. %s',
                    (string) $legends[$s],
                    count($values),
                    $labelCount,
                    (string) $givenLabels[count($values)],
                    implode(' ', $fixes),
                );
                $warnings[] = new ChartWarning($message, $s, (string) $legends[$s], count($values), $labelCount);
                trigger_error($message, E_USER_WARNING);
                $values = array_pad($values, count($xLabels), $values === [] ? null : $values[array_key_last($values)]);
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

        $highlightX = $this->options->highlightX;
        $highlightedX = null;
        if ($highlightX !== null && trim((string) $highlightX) !== '') {
            $highlightedX = self::locateX(trim((string) $highlightX), array_map(static fn ($l): string => trim((string) $l), $xLabels), $this->options->timeAxis !== null);
            if ($highlightedX === null) {
                $message = sprintf(
                    'highlightX "%s" is not on the x axis, which goes from "%s" to "%s". The line is not drawn.',
                    trim((string) $highlightX),
                    (string) $xLabels[0],
                    (string) $xLabels[count($xLabels) - 1],
                );
                $warnings[] = new ChartWarning($message, null, null, 0, count($xLabels));
                trigger_error($message, E_USER_WARNING);
            }
        }
        $this->highlightedX = $highlightedX;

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
        $phone = $this->options->phoneVersion ? $this->phoneDrawing() : null;
        if ($phone === null) {
            return $this->drawing(false);
        }

        // Media queries in an SVG file are about the frame that shows it, so the page picks the
        // drawing with the shape of that frame. The switch is halfway between both shapes.
        $switch = (int) round(sqrt($this->options->width / $this->options->height) * 1000);

        return '<svg xmlns="http://www.w3.org/2000/svg" width="100%" height="100%">' . "\n"
            . '<title>' . Svg::esc($this->title !== '' ? $this->title : $this->kind()) . "</title>\n"
            . '<style>.chart-phone{display:none}@media (max-aspect-ratio:' . $switch . '/1000){.chart-wide{display:none}.chart-phone{display:inline}}</style>' . "\n"
            . '<g class="chart-wide">' . $this->drawing(true) . "</g>\n"
            . '<g class="chart-phone">' . $phone . "</g>\n"
            . "</svg>\n";
    }

    /** The same graph drawn on a small square. Null when the graph isn't wide, or can't fit. */
    private function phoneDrawing(): ?string
    {
        $o = $this->options;
        if ($o->width <= $o->height) {
            return null;
        }

        $svg = null;
        $phone = clone $this;
        foreach (self::PHONE_SIZES as $size) {
            $phone->options = $o->resized($size, $size, $o->id === null ? null : $o->id . '-phone');
            $phone->fits = true;
            try {
                $svg = $phone->drawing(true);
            } catch (\InvalidArgumentException) {
                continue; // too small for its title, legend and labels
            }
            if ($phone->fits) {
                break;
            }
        }

        return $svg;
    }

    /** @param bool $nested Fill the SVG around it, instead of having a size of its own. */
    private function drawing(bool $nested): string
    {
        $id = $this->options->id;
        if ($id !== null) {
            return $this->draw($id, 0.0, $nested);
        }

        // The id comes from the drawing itself, so graphs only share one when they are identical.
        // Otherwise, two graphs in one page could take each other's colors and drawing area.
        $svg = $this->draw(self::ID_PLACEHOLDER, 0.0, $nested);

        return str_replace(self::ID_PLACEHOLDER, $this->idPrefix() . '-' . hash('crc32b', $svg), $svg);
    }

    /** An arrow and "Lower is better", ending at $right. $y is the middle of the text. */
    private function betterMark(string $text, float $right, float $y, float $width, Theme $theme): string
    {
        // Drawn rather than typed, so that it looks the same in every font. The text starts right
        // after it, so that the gap between them doesn't depend on the font either.
        $x = $right - $width;
        $way = $this->options->better === Better::Lower ? 1 : -1;

        return sprintf(
            '<path class="hl better" d="M%1$s %2$sV%3$sM%4$s %5$sL%1$s %3$sL%6$s %5$s" fill="none" stroke="%7$s" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round"/>'
            . '<text class="t2" x="%8$s" y="%9$s" dy="0.35em" font-size="%10$s" fill="%7$s">%11$s</text>',
            Svg::n($x + 5),
            Svg::n($y - 5.5 * $way),
            Svg::n($y + 5.5 * $way),
            Svg::n($x + 0.75),
            Svg::n($y + 1.25 * $way),
            Svg::n($x + 9.25),
            $theme->textSecondary,
            Svg::n($x + self::BETTER_ARROW_ROOM),
            Svg::n($y),
            Svg::n(self::LEGEND_SIZE),
            Svg::esc($text),
        );
    }

    /** @param float $labelRoom Height to leave under the axis, past the first line of its labels. */
    private function draw(string $id, float $labelRoom, bool $nested): string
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
        $legendSize = self::LEGEND_SIZE;
        $axisSize = self::AXIS_SIZE;
        $n = count($this->xLabels);
        $seriesCount = count($this->series);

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

        // Which way is better goes at the top right: on the first row of the legend, or on the last
        // line of the title when there is no legend. It gets a row of its own if it doesn't fit there.
        $better = $o->betterLabel();
        $betterSvg = '';
        $betterWidth = $better === null ? 0.0 : self::BETTER_ARROW_ROOM + TextMetrics::width($better, $legendSize);
        $firstRowRight = $W - $pad;
        if ($better !== null) {
            $free = $W - 2 * $pad - $betterWidth - 24;
            $betterY = $y + 10;
            if ($seriesCount >= 2 && 25 + TextMetrics::width($this->legends[0], $legendSize) <= $free) {
                $firstRowRight = $pad + $free;
            } elseif ($seriesCount < 2 && $titleLines !== [] && TextMetrics::width($titleLines[count($titleLines) - 1], $titleSize, true) <= $free) {
                $betterY = $baseline - $legendSize * 0.35;
            } else {
                $y += $seriesCount >= 2 ? 22 : 28;
            }
            $betterSvg = $this->betterMark($better, $W - $pad, $betterY, $betterWidth, $theme);
        }

        $legendSvg = '';
        if ($seriesCount >= 2) {
            $rowHeight = 22.0;
            $x = $pad;
            $rowY = $y + 10;
            $rowRight = $firstRowRight;
            foreach ($this->legends as $s => $legend) {
                $itemWidth = 18 + 7 + TextMetrics::width($legend, $legendSize);
                if ($x > $pad && $x + $itemWidth > $rowRight) {
                    $x = $pad;
                    $rowRight = $W - $pad;
                    $rowY += $rowHeight;
                }
                $legendSvg .= $this->colorKey($s, $x + 1.5, $rowY, 15.0, $theme) . sprintf(
                    '<text class="t1" x="%s" y="%s" dy="0.35em" font-size="%s" fill="%s">%s</text>',
                    Svg::n($x + 25),
                    Svg::n($rowY),
                    Svg::n($legendSize),
                    $theme->textPrimary,
                    Svg::esc($legend),
                );
                $x += $itemWidth + 20;
            }
            $y = $rowY + 10 + 10;
        }

        $plotTop = $y + 8;
        $plotBottom = $H - $pad - $axisSize - 10 - $labelRoom - ($this->xTitle !== '' ? $axisSize + 12 : 0);
        if ($plotBottom - $plotTop < 40) {
            throw new \InvalidArgumentException('The graph is too short for its title, legend and labels. Increase height.');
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
        [$dataMin, $dataMax] = $this->widenRange($dataMin, $dataMax, $plotHeight);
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
        [$firstXLabelHalf, $lastXLabelHalf] = $this->timeScale === null ? $this->xLabelOverhang() : [0.0, 0.0];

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

        $plot = new Plot($plotLeft, $plotRight, $plotTop, $plotBottom);
        $categoryLabels = $this->timeScale === null ? $this->categoryLabels($plot) : [];
        $neededRoom = 0.0;
        foreach ($categoryLabels as [, $lines, $slanted]) {
            $neededRoom = max($neededRoom, $slanted
                ? TextMetrics::width($lines[0], $axisSize) * sin(deg2rad(self::LABEL_SLANT))
                : (count($lines) - 1) * self::LABEL_LINE_HEIGHT);
        }
        if ($neededRoom > $labelRoom + 0.01) {
            return $this->draw($id, $neededRoom, $nested); // with a plot short enough for them
        }

        $this->fits = $this->fits
            && $plotHeight >= $H * 0.4
            && $plotWidth >= $W * 0.45
            && TextMetrics::width($this->xTitle, $axisSize, true) <= $W - 2 * $pad
            && TextMetrics::width($this->yTitle, $axisSize, true) <= $plotHeight + 20;
        $this->fits = $this->fits && $betterWidth <= $W - 2 * $pad;
        if ($seriesCount >= 2) {
            foreach ($this->legends as $legend) {
                $this->fits = $this->fits && 25 + TextMetrics::width($legend, $legendSize) <= $W - 2 * $pad;
            }
        }

        $xAt = fn (int $i): float => $this->xAt($i, $plot);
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
        $highlightX = null;
        if ($this->highlightedX !== null) {
            [$position, $highlightXLabel] = $this->highlightedX;
            if ($this->timeScale !== null) {
                $highlightX = $plotLeft + $this->timeScale->position((int) $position) * $plotWidth;
                $highlightXLabel = $this->timeScale->format((int) $position);
            } else {
                $before = $xAt((int) floor($position));
                $highlightX = $before + ($position - floor($position)) * ($xAt((int) ceil($position)) - $before);
            }
            $highlightSvg .= sprintf(
                '<line class="hl" x1="%1$s" y1="%2$s" x2="%1$s" y2="%3$s" stroke="%4$s" stroke-width="%5$s" shape-rendering="crispEdges"/>',
                Svg::n($highlightX),
                Svg::n($plotTop),
                Svg::n($plotBottom),
                $theme->textSecondary,
                Svg::n(self::HIGHLIGHT_WIDTH),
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
        $xAxisLabels = $categoryLabels;
        $xAxisSvg = '';
        if ($this->timeScale !== null) {
            foreach ($timeTicks as $tick) {
                $x = $plotLeft + $tick['position'] * $plotWidth;
                $xAxisLabels[] = [$x, [$tick['label']], false];
                // Labels sit on round dates, not on points: a mark shows the exact spot.
                $xAxisSvg .= sprintf(
                    '<line class="base" x1="%1$s" y1="%2$s" x2="%1$s" y2="%3$s" stroke="%4$s" stroke-width="1" shape-rendering="crispEdges"/>',
                    Svg::n($x),
                    Svg::n($plotBottom),
                    Svg::n($plotBottom + 5),
                    $theme->baseline,
                );
            }
        }
        if ($highlightX !== null) {
            // Its label stays inside the image, and takes the place of the ones it would touch.
            $labelHalf = TextMetrics::width($highlightXLabel, $axisSize, true) / 2;
            $labelX = max($pad + $yTitleReserve - 4 + $labelHalf, min($highlightX, $W - $pad + 4 - $labelHalf));
            $xAxisLabels = array_filter($xAxisLabels, static fn (array $label): bool
                => abs($label[0] - $labelX) >= $labelHalf + TextMetrics::width($label[1][0], $axisSize) / 2 + 8);
            $highlightSvg .= sprintf(
                '<text class="t1" x="%s" y="%s" text-anchor="middle" font-size="%s" font-weight="600" fill="%s">%s</text>',
                Svg::n($labelX),
                Svg::n($xLabelBaseline),
                Svg::n($axisSize),
                $theme->textPrimary,
                Svg::esc($highlightXLabel),
            );
        }
        foreach ($xAxisLabels as [$x, $lines, $slanted]) {
            foreach ($lines as $k => $line) {
                $xAxisSvg .= sprintf(
                    '<text class="t2" x="%s" y="%s"%s font-size="%s" fill="%s">%s</text>',
                    Svg::n($x),
                    Svg::n($xLabelBaseline + $k * self::LABEL_LINE_HEIGHT),
                    $slanted
                        ? sprintf(' text-anchor="end" transform="rotate(-%s %s %s)"', Svg::n(self::LABEL_SLANT), Svg::n($x), Svg::n($xLabelBaseline))
                        : ' text-anchor="middle"',
                    Svg::n($axisSize),
                    $theme->textSecondary,
                    Svg::esc($line),
                );
            }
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
        $baseY = [];
        foreach ($this->series as $s => $_) {
            $on = $rightScale !== null && $this->isOnRight($s) ? $rightScale : $scale;
            $baseY[$s] = $yOn($on, min(max(0.0, $on->min), $on->max));
        }
        [$behindHighlight, $overHighlight, $obstacles] = $this->marks($points, $baseY, $plot, $endLabels, $highlightX, $highlightY, $clipId, $theme);

        // ---------- Hover layer ----------
        $hoverSvg = $o->interactive
            ? $this->hoverLayer($points, $plot, $W, $H, $theme, $id)
            : '';

        // ---------- What the watermark should not cover ----------
        $watermarkObstacles = $highlightY !== null ? [[[$plotLeft, $highlightY], [$plotRight, $highlightY]]] : [];
        if ($highlightX !== null) {
            $watermarkObstacles[] = [[$highlightX, $plotTop], [$highlightX, $plotBottom]];
        }
        array_push($watermarkObstacles, ...$obstacles);

        // ---------- Assemble ----------
        $titleId = $id . '-title';
        $descId = $id . '-desc';
        $out[] = sprintf(
            '<svg xmlns="http://www.w3.org/2000/svg" id="%s" class="poorswiss-chart" viewBox="0 0 %s %s" %s role="img" aria-labelledby="%s %s" font-family="%s"%s>',
            Svg::esc($id),
            Svg::n($W),
            Svg::n($H),
            $nested ? 'width="100%" height="100%"' : sprintf('width="%s" height="%s"', Svg::n($W), Svg::n($H)),
            Svg::esc($titleId),
            Svg::esc($descId),
            Svg::esc($o->fontFamily),
            $nested ? '' : ' style="max-width:100%;height:auto"',
        );
        $out[] = sprintf('<title id="%s">%s</title>', Svg::esc($titleId), Svg::esc($this->title !== '' ? $this->title : $this->kind()));
        $out[] = sprintf('<desc id="%s">%s</desc>', Svg::esc($descId), Svg::esc($o->description ?? $this->defaultDescription() . ($better !== null ? " $better." : '')));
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
        $out[] = $titleSvg . $legendSvg . $betterSvg . $yTitleSvg;
        $out[] = '<g>' . $gridSvg . '</g>';
        $out[] = $this->watermark($plotLeft, $plotRight, $plotTop, $plotBottom, $watermarkObstacles);
        $out[] = '<g>' . $xAxisSvg . '</g>';
        array_push($out, ...$behindHighlight);
        if ($highlightSvg !== '') {
            $out[] = '<g>' . $highlightSvg . '</g>';
        }
        array_push($out, ...$overHighlight);
        $out[] = $hoverSvg;
        $out[] = '</svg>';

        return implode("\n", $out) . "\n";
    }

    // ===================== What each kind of graph decides =====================

    /** Such as "Line graph". Starts the screen reader text, and stands in for a missing title. */
    abstract protected function kind(): string;

    /** Start of the default element ids, so two kinds of graphs of the same data never share one. */
    abstract protected function idPrefix(): string;

    /** Horizontal center of position $i. */
    abstract protected function xAt(int $i, Plot $plot): float;

    /**
     * How far the first and the last label reach past the ends of the axis.
     *
     * @return array{0: float, 1: float}
     */
    abstract protected function xLabelOverhang(): array;

    /**
     * The labels under the axis: where each is centered, its lines of text, and whether it is
     * slanted. A slanted label has one line, that ends where it would be centered.
     *
     * @return list<array{0: float, 1: list<string>, 2: bool}>
     */
    abstract protected function categoryLabels(Plot $plot): array;

    /** The sample of a series' color in the legend and tooltips. $y is its middle. */
    abstract protected function colorKey(int $s, float $x, float $y, float $length, Theme $theme): string;

    /**
     * The data itself.
     *
     * @param array<int, list<array{0: float, 1: float}|null>> $points Position of each value, by series. null: a gap.
     * @param array<int, float> $baseY Height of zero for each series, or the edge of the plot closest to it.
     * @param array<int, string> $endLabels
     * @return array{0: list<string>, 1: list<string>, 2: list<list<array{0: float, 1: float}>>}
     *         SVG to draw behind the highlighted lines, SVG to draw over them, and what the
     *         watermark should not cover, as polylines.
     */
    abstract protected function marks(
        array $points,
        array $baseY,
        Plot $plot,
        array $endLabels,
        ?float $highlightX,
        ?float $highlightY,
        string $clipId,
        Theme $theme,
    ): array;

    /**
     * What shows, besides the tooltip, when hovering position $i.
     *
     * @param array<int, list<array{0: float, 1: float}|null>> $points
     */
    abstract protected function hoverMark(int $i, array $points, Plot $plot, Theme $theme): string;

    /** Distance from the center of a position to its tooltip. */
    abstract protected function tooltipDistance(Plot $plot): float;

    /** Screen reader text, unless the options give one. */
    abstract protected function defaultDescription(): string;

    /**
     * Makes room on the Y axis for what is drawn past the values.
     *
     * @return array{0: float, 1: float}
     */
    protected function widenRange(float $min, float $max, float $plotHeight): array
    {
        return [$min, $max];
    }

    /**
     * Text at the right end of each series, keyed by series index.
     *
     * @return array<int, string>
     */
    protected function endLabelTexts(): array
    {
        return [];
    }

    /** Is some text over the data outlined in the background's color (class an)? */
    protected function outlinesText(): bool
    {
        return $this->annotations !== [];
    }

    /** With labels this wide and this far apart, write one in how many? */
    protected static function labelStep(float $maxWidth, float $spacing): int
    {
        $every = max(1, (int) ceil(($maxWidth + 14) / $spacing));
        // Prefer round steps (1, 2, 5, 10, ...) so labels land on readable values.
        foreach ([1, 2, 3, 4, 5, 10, 20, 25, 50, 100, 200, 250, 500, 1000] as $nice) {
            if ($nice >= $every) {
                return $nice;
            }
        }

        return $every;
    }

    // =====================================================================

    /**
     * Finds an x value among the labels: the label with the same text, else the same number
     * ("4" finds "4.0%"), else the place between the two numbers around it.
     *
     * @param list<string> $labels Timestamps on a time axis.
     * @return array{0: float, 1: string}|null The position (a timestamp on a time axis) and its label. null: not on the axis.
     */
    private static function locateX(string $value, array $labels, bool $time): ?array
    {
        if ($time) {
            // Labels that are not timestamps are reported later, by the time axis.
            $found = is_numeric($value) && (float) $value >= (float) min($labels) && (float) $value <= (float) max($labels);

            return $found ? [round((float) $value), ''] : null;
        }

        $same = array_search($value, $labels, true);
        if ($same !== false) {
            return [(float) $same, $labels[$same]];
        }

        $number = static function (string $text): ?float {
            $text = rtrim($text, '% ');

            return is_numeric($text) ? (float) $text : null;
        };
        $x = $number($value);
        if ($x === null) {
            return null;
        }
        $numbers = array_map($number, $labels);
        foreach ($numbers as $i => $n) {
            if ($n !== null && abs($n - $x) <= 1e-9 * max(1.0, abs($x))) {
                return [(float) $i, $labels[$i]];
            }
        }
        for ($i = 1, $count = count($numbers); $i < $count; $i++) {
            [$a, $b] = [$numbers[$i - 1], $numbers[$i]];
            if ($a !== null && $b !== null && $x > min($a, $b) && $x < max($a, $b)) {
                $percent = str_ends_with($labels[$i], '%') && !str_ends_with($value, '%');

                return [$i - 1 + ($x - $a) / ($b - $a), $value . ($percent ? '%' : '')];
            }
        }

        return null;
    }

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

    protected function formatValue(float $value, int $s): string
    {
        [$numberFormat, $formatter] = $this->format($this->isOnRight($s));

        return $formatter !== null ? (string) $formatter($value) : $numberFormat->format($value);
    }

    protected function formatTooltip(float $value, int $s): string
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
     * One invisible column per x position. Hovering it shows its mark and a tooltip
     * with every series' value. Pure CSS, no JavaScript.
     *
     * @param array<int, list<array{0: float, 1: float}|null>> $points
     */
    private function hoverLayer(
        array $points,
        Plot $plot,
        float $W,
        float $H,
        Theme $theme,
        string $id,
    ): string {
        $xAt = fn (int $i): float => $this->xAt($i, $plot);
        $distance = $this->tooltipDistance($plot);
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
        $fitting = max(1, (int) floor(($H - 4 - $plot->top - $headerHeight - 6) / $rowHeight));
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
            $bandLeft = max($plot->left - 8, $x - ($before ?? $after ?? $plot->right - $plot->left) / 2);
            $bandRight = min($plot->right + 8, $x + ($after ?? $before ?? $plot->right - $plot->left) / 2);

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
            $this->fits = $this->fits && $tipWidth <= $W - 8;

            $tipX = $x + $distance;
            if ($tipX + $tipWidth > $W - 4) {
                $tipX = $x - $distance - $tipWidth;
            }
            if ($tipX < 4) {
                // Fits on neither side of the point: keep it inside the image.
                $tipX = max(4.0, min($x + $distance, $W - 4 - $tipWidth));
            }
            $tipY = $plot->top;

            $svg .= '<g class="h">';
            $svg .= sprintf(
                '<rect class="band" x="%s" y="%s" width="%s" height="%s" fill="#000" fill-opacity="0" pointer-events="all"/>',
                Svg::n($bandLeft),
                Svg::n($plot->top - 8),
                Svg::n(max(1.0, $bandRight - $bandLeft)),
                Svg::n($plot->bottom - $plot->top + 16),
            );
            $svg .= '<g class="tip">';
            $svg .= $this->hoverMark($i, $points, $plot, $theme);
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
                $svg .= $this->colorKey($s, $rowLeft + 1.5, $ry, 8.0, $theme);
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
        if ($this->outlinesText()) {
            $css .= sprintf('%s .an{stroke:%s}', $sel, $t->surface);
        }
        foreach ($this->series as $s => $_) {
            $css .= sprintf('%1$s .s%2$d{stroke:%3$s}%1$s .f%2$d{fill:%3$s}', $sel, $s, $t->series[$s]);
        }

        return $css;
    }
}
