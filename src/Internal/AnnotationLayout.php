<?php

declare(strict_types=1);

namespace PoorSwiss\Charts\Internal;

/**
 * Finds a place for the words next to each annotated point: close to the point,
 * inside the plot, and clear of the lines, the dots and the other annotations.
 *
 * @internal
 */
final class AnnotationLayout
{
    public const float LINE_HEIGHT = 17.0;

    /** Space between a point's center and its words. */
    private const float GAP = 11.0;
    /** How far the words can move away from their point, on top of GAP, when the closer places are taken. */
    private const array DISTANCES = [0.0, 14.0, 28.0, 46.0, 66.0, 90.0];

    private const int MAX_ROUNDS = 5;

    // What a place costs for each thing it covers. The cheapest place wins.
    private const float COVERS_TEXT = 100.0;
    private const float COVERS_LINE = 12.0;
    private const float COVERS_DOT = 12.0;
    private const float COVERS_RULE = 3.0;
    /** Without a leader, readers tie the words to the nearest dot: it has to be the right one. */
    private const float NEARER_TO_ANOTHER_DOT = 8.0;
    private const float LEADER_CROSSES_LINE = 4.0;
    private const float PER_DISTANCE_STEP = 1.0;

    /**
     * @param float $left Edges of the area the words must stay in.
     * @param list<list<array{0: float, 1: float}>> $lines The drawn series, as polylines.
     * @param list<array{0: float, 1: float}> $dots Centers of the drawn dots.
     * @param float|null $ruleY Height of the highlighted horizontal line.
     * @param float|null $ruleX Horizontal position of the highlighted vertical line.
     */
    public function __construct(
        private readonly float $left,
        private readonly float $right,
        private readonly float $top,
        private readonly float $bottom,
        private readonly array $lines,
        private readonly array $dots,
        private readonly float $dotRadius,
        private readonly ?float $ruleY,
        private readonly ?float $ruleX = null,
    ) {
    }

    /**
     * @param list<array{x: float, y: float, lines: list<string>, width: float}> $items
     * @return list<array{x: float, y: float, width: float, height: float, anchor: string, lines: list<string>, leader: array{0: array{0: float, 1: float}, 1: array{0: float, 1: float}}|null}>
     *         x and y are the top left corner of the words; leader ties them to a point they are not next to.
     */
    public function place(array $items): array
    {
        $placed = [];
        for ($round = 0; $round < self::MAX_ROUNDS; $round++) {
            $before = $placed;
            foreach ($items as $i => $item) {
                // From the second round on, each text can also move out of the way of the later ones.
                $others = $placed;
                unset($others[$i]);
                $placed[$i] = $this->bestPlace($item, $others);
            }
            if ($placed === $before) {
                break;
            }
        }

        return array_values($placed);
    }

    /**
     * @param array{x: float, y: float, lines: list<string>, width: float} $item
     * @param array<int, array<string, mixed>> $others Places of the other texts.
     * @return array<string, mixed>
     */
    private function bestPlace(array $item, array $others): array
    {
        $height = count($item['lines']) * self::LINE_HEIGHT;
        $reach = $item['width'] + self::GAP + self::DISTANCES[count(self::DISTANCES) - 1];
        $segments = $this->segmentsBetween($item['x'] - $reach, $item['x'] + $reach);

        $dots = array_filter($this->dots, static fn (array $dot): bool => abs($dot[0] - $item['x']) <= $reach + 20);

        $best = [];
        $bestCost = INF;
        foreach ($this->candidates($item['x'], $item['y'], $item['width'], $height) as [$cost, $x, $y, $anchor, $leader]) {
            if ($cost >= $bestCost) {
                continue;
            }
            $cost += $this->cost([$item['x'], $item['y']], $x, $y, $item['width'], $height, $leader, $segments, $dots, $others);
            if ($cost < $bestCost) {
                $bestCost = $cost;
                $best = [
                    'x' => $x,
                    'y' => $y,
                    'width' => $item['width'],
                    'height' => $height,
                    'anchor' => $anchor,
                    'lines' => $item['lines'],
                    'leader' => $leader,
                ];
            }
        }

        return $best;
    }

    /**
     * Places to try, the preferred ones first: above, beside, then below the point,
     * and the same ones further away.
     *
     * @return iterable<array{0: float, 1: float, 2: float, 3: string, 4: array{0: array{0: float, 1: float}, 1: array{0: float, 1: float}}|null}>
     */
    private function candidates(float $px, float $py, float $width, float $height): iterable
    {
        $maxX = max($this->left, $this->right - $width);
        $maxY = max($this->top, $this->bottom - $height);

        foreach (self::DISTANCES as $step => $distance) {
            $gap = self::GAP + $distance;
            $above = $py - $gap - $height + 3; // the text's own line spacing already leaves some room
            $below = $py + $gap - 3;
            $places = [
                [0.0, $px - $width / 2, $above, 'middle'],
                [0.2, $px - 6, $above, 'start'],
                [0.3, $px - $width + 6, $above, 'end'],
                [0.4, $px + $gap, $py - $height / 2, 'start'],
                [0.5, $px - $gap - $width, $py - $height / 2, 'end'],
                [0.6, $px - $width / 2, $below, 'middle'],
                [0.7, $px - 6, $below, 'start'],
                [0.8, $px - $width + 6, $below, 'end'],
                [0.9, $px + $gap, $below, 'start'],
                [0.9, $px - $gap - $width, $above, 'end'],
                [0.9, $px + $gap, $above, 'start'],
                [0.9, $px - $gap - $width, $below, 'end'],
            ];
            foreach ($places as [$preference, $x, $y, $anchor]) {
                $fitX = min(max($x, $this->left), $maxX);
                $fitY = min(max($y, $this->top), $maxY);
                // Moved back inside the plot, the words must still not cover their own point.
                if ($px > $fitX - 4 && $px < $fitX + $width + 4 && $py > $fitY - 4 && $py < $fitY + $height + 4) {
                    continue;
                }
                $leader = null;
                if ($step > 0) {
                    $endX = min(max($px, $fitX), $fitX + $width);
                    $endY = min(max($py, $fitY), $fitY + $height);
                    $leader = [[$px, $py], [$endX, $endY]];
                }
                yield [$step * self::PER_DISTANCE_STEP + $preference, $fitX, $fitY, $anchor, $leader];
            }
        }

        // A plot too small for all of the above: anywhere is better than nowhere.
        yield [1000.0, min(max($px - $width / 2, $this->left), $maxX), min(max($py - $height, $this->top), $maxY), 'middle', null];
    }

    /**
     * @param array{0: float, 1: float} $point The annotated point.
     * @param array{0: array{0: float, 1: float}, 1: array{0: float, 1: float}}|null $leader
     * @param list<array{0: array{0: float, 1: float}, 1: array{0: float, 1: float}}> $segments
     * @param array<int, array{0: float, 1: float}> $dots
     * @param array<int, array<string, mixed>> $placed
     */
    private function cost(
        array $point,
        float $x,
        float $y,
        float $width,
        float $height,
        ?array $leader,
        array $segments,
        array $dots,
        array $placed,
    ): float {
        $right = $x + $width;
        $bottom = $y + $height;
        $cost = 0.0;

        foreach ($placed as $other) {
            $otherRight = $other['x'] + $other['width'];
            $otherBottom = $other['y'] + $other['height'];
            if ($x < $otherRight + 6 && $right > $other['x'] - 6 && $y < $otherBottom && $bottom > $other['y']) {
                $cost += self::COVERS_TEXT;
            }
            if ($leader !== null && Svg::segmentTouches($leader[0], $leader[1], $other['x'], $other['y'], $otherRight, $otherBottom)) {
                $cost += self::COVERS_TEXT;
            }
            if ($other['leader'] !== null && Svg::segmentTouches($other['leader'][0], $other['leader'][1], $x, $y, $right, $bottom)) {
                $cost += self::COVERS_TEXT;
            }
        }

        foreach ($segments as [$a, $b]) {
            if (Svg::segmentTouches($a, $b, $x - 3, $y - 1, $right + 3, $bottom + 1)) {
                $cost += self::COVERS_LINE;
                break;
            }
        }
        if ($leader !== null) {
            foreach ($segments as [$a, $b]) {
                if (self::cross($leader[0], $leader[1], $a, $b)) {
                    $cost += self::LEADER_CROSSES_LINE;
                    break;
                }
            }
        }

        $r = $this->dotRadius + 1;
        $gapTo = static fn (float $px, float $py): float => hypot(max($x - $px, 0.0, $px - $right), max($y - $py, 0.0, $py - $bottom));
        $ownGap = $gapTo($point[0], $point[1]);
        $misleads = false;
        foreach ($dots as [$dx, $dy]) {
            $isOther = hypot($dx - $point[0], $dy - $point[1]) > 0.5;
            $misleads = $misleads || ($leader === null && $isOther && $gapTo($dx, $dy) < $ownGap + 3);
            if ($dx > $x - $r && $dx < $right + $r && $dy > $y - $r && $dy < $bottom + $r) {
                $cost += self::COVERS_DOT;
            }
            if (
                $leader !== null
                && $isOther
                && Svg::segmentTouches($leader[0], $leader[1], $dx - $r, $dy - $r, $dx + $r, $dy + $r)
            ) {
                $cost += self::LEADER_CROSSES_LINE;
            }
        }
        if ($misleads) {
            $cost += self::NEARER_TO_ANOTHER_DOT;
        }
        if ($this->ruleY !== null && $this->ruleY > $y && $this->ruleY < $bottom) {
            $cost += self::COVERS_RULE;
        }
        if ($this->ruleX !== null && $this->ruleX > $x - 3 && $this->ruleX < $right + 3) {
            $cost += self::COVERS_RULE;
        }

        return $cost;
    }

    /**
     * The parts of the series between two x positions, so long series stay fast.
     *
     * @return list<array{0: array{0: float, 1: float}, 1: array{0: float, 1: float}}>
     */
    private function segmentsBetween(float $from, float $to): array
    {
        $segments = [];
        foreach ($this->lines as $line) {
            for ($i = 1, $n = count($line); $i < $n; $i++) {
                if ($line[$i][0] >= $from && $line[$i - 1][0] <= $to) {
                    $segments[] = [$line[$i - 1], $line[$i]];
                }
            }
        }

        return $segments;
    }

    /**
     * Whether two segments cross. Only touching, as a leader does where it starts, does not count.
     *
     * @param array{0: float, 1: float} $a
     * @param array{0: float, 1: float} $b
     * @param array{0: float, 1: float} $c
     * @param array{0: float, 1: float} $d
     */
    private static function cross(array $a, array $b, array $c, array $d): bool
    {
        $side = static fn (array $p, array $q, array $r): float => ($q[0] - $p[0]) * ($r[1] - $p[1]) - ($q[1] - $p[1]) * ($r[0] - $p[0]);

        return $side($a, $b, $c) * $side($a, $b, $d) < -1e-6 && $side($c, $d, $a) * $side($c, $d, $b) < -1e-6;
    }
}
