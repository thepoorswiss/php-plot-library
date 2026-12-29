<?php

declare(strict_types=1);

namespace PoorSwiss\Charts;

use PoorSwiss\Charts\Internal\AnnotationLayout;
use PoorSwiss\Charts\Internal\Plot;
use PoorSwiss\Charts\Internal\Svg;
use PoorSwiss\Charts\Internal\TextMetrics;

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
final class LineChart extends Chart
{
    private const float LINE_WIDTH = 2.0;

    protected function kind(): string
    {
        return 'Line graph';
    }

    protected function idPrefix(): string
    {
        return 'lc';
    }

    protected function xAt(int $i, Plot $plot): float
    {
        $n = count($this->xLabels);

        return match (true) {
            $n === 1 => ($plot->left + $plot->right) / 2,
            $this->timeScale !== null => $plot->left + $this->timeScale->position($this->timestamps[$i]) * $plot->width(),
            default => $plot->left + $i * $plot->width() / ($n - 1),
        };
    }

    protected function xLabelOverhang(): array
    {
        $last = $this->xLabels[count($this->xLabels) - 1];

        return [TextMetrics::width($this->xLabels[0], self::AXIS_SIZE) / 2, TextMetrics::width($last, self::AXIS_SIZE) / 2];
    }

    protected function categoryLabels(Plot $plot): array
    {
        $n = count($this->xLabels);
        $maxWidth = max(array_map(static fn (string $label): float => TextMetrics::width($label, self::AXIS_SIZE), $this->xLabels));
        $every = $n > 1 ? self::labelStep($maxWidth, $plot->width() / ($n - 1)) : 1;
        $labels = [];
        for ($i = 0; $i < $n; $i += $every) {
            $labels[] = [$this->xAt($i, $plot), [$this->xLabels[$i]], false];
        }

        return $labels;
    }

    protected function colorKey(int $s, float $x, float $y, float $length, Theme $theme): string
    {
        return sprintf(
            '<line class="s%1$d" x1="%2$s" y1="%3$s" x2="%4$s" y2="%3$s" stroke="%5$s" stroke-width="3" stroke-linecap="round"/>',
            $s,
            Svg::n($x),
            Svg::n($y),
            Svg::n($x + $length),
            $theme->series[$s],
        );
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
        $o = $this->options;
        $n = count($this->xLabels);

        $seriesSvg = sprintf('<g clip-path="url(#%s)">', $clipId);

        if ($o->area) {
            foreach ($points as $s => $row) {
                foreach (Svg::runs($row) as $run) {
                    if (count($run) < 2) {
                        continue;
                    }
                    $line = $o->smooth ? Svg::smoothPath($run) : Svg::linePath($run);
                    $last = $run[count($run) - 1];
                    $d = $line . 'L' . Svg::n($last[0]) . ' ' . Svg::n($baseY[$s]) . 'L' . Svg::n($run[0][0]) . ' ' . Svg::n($baseY[$s]) . 'Z';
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
            $items = $this->spreadLabels($items, self::END_LABEL_GAP, $plot->top, $plot->bottom);
            foreach ($items as $item) {
                $labelX = $plot->right + 12;
                if (abs($item['y'] - $item['lineY']) > 1.5) {
                    $endSvg .= sprintf(
                        '<path class="grid-strong" d="M%s %sL%s %s" fill="none" stroke="%s" stroke-width="1"/>',
                        Svg::n($plot->right + 5),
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
                    Svg::n(self::AXIS_SIZE),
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
                $plot->left,
                $plot->right,
                $plot->top,
                $plot->bottom,
                $highlightX,
                $highlightY,
                self::AXIS_SIZE,
                $theme,
            );
        }

        $over = [$seriesSvg, '<g>' . $pointsSvg . '</g>', '<g>' . $endSvg . '</g>'];
        if ($annotationSvg !== '') {
            $over[] = '<g>' . $annotationSvg . '</g>';
        }

        return [[], $over, [...$drawnLines, ...$annotationBoxes]];
    }

    /** A crosshair and larger dots. */
    protected function hoverMark(int $i, array $points, Plot $plot, Theme $theme): string
    {
        $x = $this->xAt($i, $plot);
        $svg = sprintf(
            '<line class="xh" x1="%1$s" y1="%2$s" x2="%1$s" y2="%3$s" stroke="%4$s" stroke-width="1" stroke-opacity="0.6"/>',
            Svg::n($x),
            Svg::n($plot->top),
            Svg::n($plot->bottom),
            $theme->textSecondary,
        );
        foreach ($points as $s => $row) {
            if ($row[$i] !== null) {
                $svg .= $this->dot($s, $row[$i][0], $row[$i][1], 5.0, $theme);
            }
        }

        return $svg;
    }

    protected function tooltipDistance(Plot $plot): float
    {
        return 14.0;
    }

    /**
     * Text of each end label, keyed by series index. Only series that have a value
     * at the last x position get one. None with a second axis: its labels are there.
     *
     * @return array<int, string>
     */
    protected function endLabelTexts(): array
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
        ?float $highlightX,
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

        $layout = new AnnotationLayout($left + 4, $right, $top - 6, $bottom - 2, $lines, $dots, self::POINT_RADIUS, $highlightY, $highlightX);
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

    protected function defaultDescription(): string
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
