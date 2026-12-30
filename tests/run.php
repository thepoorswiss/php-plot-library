<?php

declare(strict_types=1);

// Dependency-free test runner: php tests/run.php

require __DIR__ . '/../autoload.php';

use PoorSwiss\Charts\BarChart;
use PoorSwiss\Charts\BarChartOptions;
use PoorSwiss\Charts\Better;
use PoorSwiss\Charts\ColorScheme;
use PoorSwiss\Charts\EndLabels;
use PoorSwiss\Charts\Internal\NiceScale;
use PoorSwiss\Charts\Internal\Svg;
use PoorSwiss\Charts\Internal\TextMetrics;
use PoorSwiss\Charts\LineChart;
use PoorSwiss\Charts\LineChartOptions;
use PoorSwiss\Charts\NumberFormat;
use PoorSwiss\Charts\SecondAxis;
use PoorSwiss\Charts\Theme;
use PoorSwiss\Charts\TimeAxis;
use PoorSwiss\Charts\WatermarkCorner;

$failures = 0;
$count = 0;

function check(string $name, bool $ok): void
{
    global $failures, $count;
    $count++;
    if (!$ok) {
        $failures++;
        echo "FAIL: $name\n";
    }
}

function throws(string $name, callable $fn, string $class = InvalidArgumentException::class): void
{
    try {
        $fn();
        check("$name (no exception)", false);
    } catch (Throwable $e) {
        check("$name (got " . $e::class . ': ' . $e->getMessage() . ')', $e instanceof $class);
    }
}

function chart(array $overrides = []): LineChart
{
    $args = array_merge([
        'title' => 'T',
        'xTitle' => 'X',
        'yTitle' => 'Y',
        'legends' => ['A', 'B'],
        'xLabels' => [1, 2, 3],
        'series' => [[1, 2, 3], [3, 2, 1]],
    ], $overrides);

    return new LineChart(...$args);
}

function parses(string $svg): bool
{
    $prev = libxml_use_internal_errors(true);
    $doc = new DOMDocument();
    $ok = $doc->loadXML($svg) && $doc->documentElement?->nodeName === 'svg';
    libxml_use_internal_errors($prev);

    return $ok;
}

// ---- NumberFormat
$f = new NumberFormat(decimals: 0, thousandsSeparator: "'", prefix: 'CHF ');
check('format CHF', $f->format(12345.6) === "CHF 12'346");
check('format negative', $f->format(-1500) === "-CHF 1'500");
check('format no -0', $f->format(-0.2) === 'CHF 0');
check('format percent', (new NumberFormat(decimals: 1, suffix: '%'))->format(3.14159) === '3.1%');
$c = new NumberFormat(prefix: '$', compactAxis: true);
check('compact k', $c->formatAxis(250000, 0, 800000) === '$250k');
check('compact M', $c->formatAxis(1500000, 0, 2000000) === '$1.5M');
check('compact zero', $c->formatAxis(0, 0, 800000) === '$0');
check('compact small', $c->formatAxis(500, 0, 900) === '$500');
$exact = new NumberFormat(suffix: '%');
foreach ([
    '3.87%' => 3.87, '4%' => 4.0, '0%' => 0.0, '-0.125%' => -0.125, '1,234.5678%' => 1234.5678, '1,200%' => 1200.0,
    '0.3%' => 0.1 + 0.2, '0.00000012%' => 1.2e-7, '1,000,000,000,000,000,000%' => 1e18, '3.3333333333333%' => 10 / 3,
] as $expected => $value) {
    check("tooltip shows $expected, got " . $exact->formatTooltip($value), $exact->formatTooltip($value) === $expected);
}
check('tooltip follows explicit decimals', (new NumberFormat(decimals: 1))->formatTooltip(3.87) === '3.9');
check('end labels stay whole without decimals', $exact->format(3.87) === '4%');
$hover = static fn (LineChartOptions $o): string => explode('<g class="hover">', chart(['series' => [[3.87, 2, 3], [3, 2, 1]], 'options' => $o])->render())[1];
check('hover shows exact values by default', str_contains($hover(new LineChartOptions()), '>3.87</text>'));
check('hover rounds when decimals are set', !str_contains($hover(new LineChartOptions(numberFormat: new NumberFormat(decimals: 0))), '3.87'));
check('hover on the second axis is exact too', str_contains($hover(new LineChartOptions(secondAxis: new SecondAxis([0], numberFormat: new NumberFormat(suffix: '%')))), '>3.87%</text>'));
$trim = new NumberFormat(decimals: 2, suffix: '%', trimZeros: true);
foreach (['1%' => 1.0, '2.5%' => 2.5, '3.87%' => 3.874, '2%' => 1.999, '0%' => -0.001, '1,200%' => 1200.0, '-0.1%' => -0.1] as $expected => $value) {
    check("trimZeros writes $expected, got " . $trim->formatTooltip($value), $trim->formatTooltip($value) === $expected && $trim->format($value) === $expected);
}
check('zeros are kept by default', (new NumberFormat(decimals: 2))->formatTooltip(1.0) === '1.00');
check('trimZeros keeps axis labels aligned', $trim->formatAxis(1.0, 1, 2.0) === '1.0%');
check('trimZeros without decimals stays exact', (new NumberFormat(trimZeros: true))->formatTooltip(3.875) === '3.875');
check('hover trims zeros', str_contains($hover(new LineChartOptions(numberFormat: $trim)), '>2%</text>'));
check('hover trims zeros but keeps decimals', str_contains($hover(new LineChartOptions(numberFormat: $trim)), '>3.87%</text>'));
throws('bad decimals', fn () => new NumberFormat(decimals: -1));

// ---- NiceScale
$s = NiceScale::compute(0, 63, 4);
check('nice 0..63 -> 0..75 by 25', $s->min == 0 && $s->max == 75 && $s->step == 25 && count($s->ticks) === 4);
$s = NiceScale::compute(-18.1, 26.6, 6);
check('nice negatives', $s->min == -20 && $s->max == 30 && $s->step == 10);
check('nice ticks include 0', in_array(0.0, $s->ticks, true));
$s = NiceScale::compute(0.1, 0.9, 5);
check('nice decimals', $s->decimals >= 1);
$s = NiceScale::compute(5, 5, 5);
check('nice flat line', $s->max > $s->min && $s->min <= 5 && $s->max >= 5);
$s = NiceScale::compute(0, 0, 5);
check('nice all zero', $s->max > 0);
$s = NiceScale::compute(0, 100, 5, false, true);
check('fixed max kept', $s->max == 100);
$s = NiceScale::compute(50, 150, 6, true);
check('fixed min kept', $s->min == 50 && $s->max >= 150);
check('fixed min is labeled', $s->ticks[0] == 50.0);
$s = NiceScale::compute(93, 150, 6, true);
check('odd fixed min keeps round ticks', $s->min == 93 && $s->ticks[0] == 100.0);
$s = NiceScale::compute(-40, 26.6, 6, true);
check('negative fixed min is labeled', $s->min == -40 && $s->ticks[0] == -40.0 && in_array(0.0, $s->ticks, true));

// ---- Validation
throws('no legends', fn () => chart(['legends' => []]));

// Extra values are dropped with a warning that names the series.
$warnings = [];
set_error_handler(static function (int $level, string $message) use (&$warnings): bool {
    $warnings[] = [$level, $message];

    return true;
});
$extra = chart(['series' => [[3, 2, 1], [1, 2, 3, 99, 'abc']]]);
$exact = chart(['series' => [[3, 2, 1], [1, 2, 3]]]);
restore_error_handler();
check('one warning for extra values', count($warnings) === 1 && $warnings[0][0] === E_USER_WARNING);
check('warning names series and counts', str_contains($warnings[0][1] ?? '', 'Series "B" has 5 values but there are only 3 x labels'));
check('extra values dropped', $extra->render() === $exact->render());
check('no warnings for good input', $exact->warnings() === []);
$list = $extra->warnings();
check('warnings() details', count($list) === 1 && $list[0]->seriesIndex === 1 && $list[0]->legend === 'B'
    && $list[0]->valueCount === 5 && $list[0]->labelCount === 3);
check('warnings() text matches PHP warning', (string) ($list[0] ?? '') === ($warnings[0][1] ?? null));

// Missing values: labels nobody reaches are dropped, otherwise the last value is repeated.
$warnings = [];
set_error_handler(static function (int $level, string $message) use (&$warnings): bool {
    $warnings[] = [$level, $message];

    return true;
});
$short = chart(['series' => [[3, 2, 1], [1, 2]]]);
$list = $short->warnings();
check('missing value: one warning', count($list) === 1 && $warnings === [[E_USER_WARNING, (string) $list[0]]]);
check('missing value: details', $list[0]->seriesIndex === 1 && $list[0]->legend === 'B' && $list[0]->valueCount === 2 && $list[0]->labelCount === 3
    && str_contains($list[0]->message, 'Series "B" has 2 values but there are 3 x labels: nothing from label "3" on. Its last value is repeated.'));
check('missing value: last one repeated', $short->render() === chart(['series' => [[3, 2, 1], [1, 2, 2]]])->render());
$short = chart(['series' => [[3, 2], [1, 2]]]);
check('label without any value dropped', $short->render() === chart(['xLabels' => [1, 2], 'series' => [[3, 2], [1, 2]]])->render());
check('dropped label: one warning per series', count($short->warnings()) === 2 && $short->warnings()[0]->labelCount === 3
    && str_ends_with($short->warnings()[0]->message, 'on. Labels that no series has a value for are dropped.'));
$short = chart(['series' => [[3, 2], [1]]]);
check('label dropped and value repeated', $short->render() === chart(['xLabels' => [1, 2], 'series' => [[3, 2], [1, 1]]])->render());
$short = chart(['series' => [[1, 2, 3, 4], [1, 2]]]);
check('one series too long, one too short', count($short->warnings()) === 2 && $short->render() === chart(['series' => [[1, 2, 3], [1, 2, 2]]])->render());
$short = chart(['series' => [[1, 2, 3], []]]);
check('series without values left empty', $short->render() === chart(['series' => [[1, 2, 3], [null, null, null]]])->render());
$short = chart(['series' => [[1, 2, 3], [1, '']]]);
check('trailing gap stays a gap', $short->render() === chart(['series' => [[1, 2, 3], [1, null, null]]])->render());
throws('all series empty', fn () => chart(['series' => [[], []]]));
$time = static fn (array $labels, array $series): string
    => chart(['xLabels' => $labels, 'series' => $series, 'options' => new LineChartOptions(timeAxis: new TimeAxis())])->render();
$days = [1700000000, 1710000000, 1720000000];
check('missing value on a time axis', $time($days, [[1, 2, 3], [1, 2]]) === $time($days, [[1, 2, 3], [1, 2, 2]]));
check('dropped label on a time axis', $time($days, [[1, 2], [2, 1]]) === $time(array_slice($days, 0, 2), [[1, 2], [2, 1]]));
$bars = static fn (array $series): string => (new BarChart('T', 'X', 'Y', ['A', 'B'], [1, 2, 3], $series))->render();
check('missing value in a bar graph', $bars([[1, 2, 3], [1, 2]]) === $bars([[1, 2, 3], [1, 2, 2]]));
restore_error_handler();

// Series without a legend are dropped with a warning, also from the second axis.
$warnings = [];
set_error_handler(static function (int $level, string $message) use (&$warnings): bool {
    $warnings[] = [$level, $message];

    return true;
});
$three = [[1, 2, 3], [3, 2, 1], [1000, 'abc']];
$extra = chart(['series' => $three]);
$list = $extra->warnings();
check('extra series: one warning', count($warnings) === 1 && $warnings[0] === [E_USER_WARNING, (string) $list[0]]);
check('extra series: details', count($list) === 1 && $list[0]->seriesIndex === 2 && $list[0]->legend === null
    && $list[0]->valueCount === 2 && $list[0]->labelCount === 3 && str_contains($list[0]->message, 'got 2 legends and 3 series'));
check('extra series dropped', $extra->render() === chart()->render());
$nine = chart(['legends' => range(1, 8), 'series' => array_fill(0, 9, [1, 2, 3])]);
check('9 series with 8 legends', parses($nine->render()) && count($nine->warnings()) === 1);

// Legends without a series are dropped with a warning, also from the second axis.
$warnings = [];
set_error_handler(static function (int $level, string $message) use (&$warnings): bool {
    $warnings[] = [$level, $message];

    return true;
});
$extra = chart(['legends' => ['A', 'B', 'Ghost', 'Phantom']]);
$list = $extra->warnings();
check('extra legends: one warning each', count($list) === 2 && $warnings === array_map(static fn ($w): array => [E_USER_WARNING, (string) $w], $list));
check('extra legends: details', $list[0]->seriesIndex === 2 && $list[0]->legend === 'Ghost' && $list[0]->valueCount === 0
    && $list[0]->labelCount === 3 && str_contains($list[0]->message, 'got 4 legends and 2 series'));
check('extra legends: same graph as without them', $extra->render() === chart()->render());
$withAxis = static fn (array $on): LineChart => chart(['legends' => ['A', 'B', 'Ghost'], 'options' => new LineChartOptions(secondAxis: new SecondAxis($on))]);
check('extra legend leaves the second axis', $withAxis([1, 2])->render() === chart(['options' => new LineChartOptions(secondAxis: new SecondAxis([1]))])->render());
check('extra legend alone on the second axis', $withAxis([2])->render() === chart()->render());
throws('second axis past the extra legends', fn () => $withAxis([3]));
restore_error_handler();

check('both kinds of warnings', count(chart(['series' => [[1, 2, 3, 4], [3, 2, 1], [1, 2, 3]]])->warnings()) === 2);
$onRight = static fn (array $positions, array $series): string
    => chart(['series' => $series, 'options' => new LineChartOptions(secondAxis: new SecondAxis($positions, 'Right'))])->render();
check('dropped series leaves the second axis', $onRight([1, 2], $three) === $onRight([1], array_slice($three, 0, 2)));
check('no second axis when all its series are dropped', $onRight([2], $three) === chart()->render());
throws('second axis position that never existed', fn () => $onRight([3], $three));
restore_error_handler();
throws('non numeric value', fn () => chart(['series' => [[1, 'abc', 3], [1, 2, 3]]]));
throws('empty x labels', fn () => chart(['xLabels' => [], 'series' => [[], []]]));
throws('no series', fn () => chart(['legends' => [], 'series' => []]));
throws('all null', fn () => chart(['series' => [[null, null, null], ['', '', '']]]));
throws('too many series', fn () => chart(['legends' => range(1, 9), 'series' => array_fill(0, 9, [1, 2, 3])]));
throws('bad color', fn () => new LineChartOptions(colors: ['red']));
throws('bad size', fn () => new LineChartOptions(width: 10));
throws('bad id', fn () => new LineChartOptions(id: '1"><script>'));
throws('yMin >= yMax', fn () => new LineChartOptions(yMin: 5, yMax: 5));
throws('yMin infinite', fn () => new LineChartOptions(yMin: INF));
throws('yMax NaN', fn () => new LineChartOptions(yMax: NAN));
throws('NaN', fn () => chart(['series' => [[1, NAN, 3], [1, 2, 3]]]));

// ---- Rendering
$svg = chart(['options' => new LineChartOptions(yMin: 50)])->render();
check('yMin overrides beginAtZero', parses($svg) && str_contains($svg, '>50<') && !str_contains($svg, '>0<'));
$svg = chart(['options' => new LineChartOptions(yMin: 200)])->render();
check('yMin above all values', parses($svg) && str_contains($svg, '>200<'));

$svg = chart()->render();
check('valid xml', parses($svg));
check('has 2 lines', substr_count($svg, 'class="s0" d="M') === 1 && substr_count($svg, 'class="s1" d="M') === 1);
check('deterministic', $svg === chart()->render());
check('no php notices in output', !str_contains($svg, 'Warning') && !str_contains($svg, 'Deprecated'));

$svg = chart(['title' => '<script>alert(1)</script> & "x"', 'legends' => ['<b>', "O'Neil"]])->render();
check('escaped title', !str_contains($svg, '<script>') && str_contains($svg, '&lt;script&gt;'));
check('escaped xml valid', parses($svg));

$svg = chart(['series' => [['1', ' 2 ', '3.5'], ['', '2', null]]])->render();
check('numeric strings + gaps parse', parses($svg));

// Gap: series with a null in the middle is drawn as two pieces.
$svg = chart(['xLabels' => [1, 2, 3, 4, 5], 'series' => [[1, 2, null, 4, 5], [1, 1, 1, 1, 1]]])->render();
preg_match('/class="s0" d="([^"]+)"/', $svg, $m);
check('gap breaks line', substr_count($m[1], 'M') === 2);

// Single point, single series.
$svg = chart(['legends' => ['Only'], 'xLabels' => ['2024'], 'series' => [[42]]])->render();
check('single point renders', parses($svg) && str_contains($svg, '<circle'));
check('single series has no legend swatch', !str_contains($svg, 'stroke-width="3" stroke-linecap="round"/><text class="t1"'));

// Negative only + all options.
$opts = new LineChartOptions(
    width: 360,
    height: 240,
    colorScheme: ColorScheme::Auto,
    smooth: true,
    area: true,
    endLabels: EndLabels::NameAndValue,
    showPoints: true,
    formatter: fn (float $v): string => number_format($v, 2) . ' pts',
    background: false,
    id: 'my-chart',
);
$svg = chart(['series' => [[-1, -5, -3], [-2, -2, -8]], 'options' => $opts])->render();
check('all options valid', parses($svg));
check('auto dark css', str_contains($svg, 'prefers-color-scheme: dark'));
check('custom id', str_contains($svg, 'id="my-chart"'));
check('formatter used', str_contains($svg, ' pts'));
check('no background', !str_contains($svg, 'class="bg"'));

$svg = chart(['options' => new LineChartOptions(interactive: false)])->render();
check('non interactive has no hover', !str_contains($svg, 'class="hover"'));

$svg = chart(['options' => new LineChartOptions(colorScheme: ColorScheme::Dark)])->render();
check('dark surface', str_contains($svg, 'fill="#191919"'));

// Y title is vertical.
$svg = chart()->render();
check('y title rotated', (bool) preg_match('/<text class="tt"[^>]*transform="rotate\\(-90 [^"]*"[^>]*>Y</', $svg));
$svg = chart(['yTitle' => ''])->render();
check('no y title, no rotation', !str_contains($svg, 'rotate(-90'));

// Title colors.
$svg = chart()->render();
check('default title color', substr_count($svg, 'class="tt"') === 3 && substr_count($svg, 'fill="#115583"') === 3);
$svg = chart(['options' => new LineChartOptions(titleColor: '#ff0000')])->render();
check('custom title color', substr_count($svg, 'fill="#ff0000"') === 3 && !str_contains($svg, '#115583'));
$svg = chart(['options' => new LineChartOptions(colorScheme: ColorScheme::Dark, darkTitleColor: '#abcdef')])->render();
check('dark title color', substr_count($svg, 'fill="#abcdef"') === 3);
$svg = chart(['options' => new LineChartOptions(colorScheme: ColorScheme::Auto)])->render();
check('auto title color switches', str_contains($svg, '.tt{fill:#7cb8e4}'));
throws('bad title color', fn () => new LineChartOptions(titleColor: 'blue'));

// Many points: labels are thinned, no dots on every point.
$n = 200;
$svg = chart(['xLabels' => range(1, $n), 'series' => [range(1, $n), array_reverse(range(1, $n))]])->render();
preg_match_all('/<text class="t2" x="[^"]+" y="[^"]+" text-anchor="middle" font-size="14"/', $svg, $mm);
check('x labels thinned', count($mm[0]) >= 2 && count($mm[0]) <= 25);
check('no point dots for long series', substr_count($svg, 'r="4"') <= 2);

// Long title wraps.
$svg = chart(['title' => str_repeat('Very long title words ', 12)])->render();
check('long title wraps', substr_count($svg, 'font-weight="650" fill') >= 2);

// Too short for its content.
throws('too short', fn () => chart([
    'legends' => range(1, 8),
    'series' => array_fill(0, 8, [1, 2, 3]),
    'title' => str_repeat('Long title ', 20),
    'options' => new LineChartOptions(width: 240, height: 160),
])->render());

// ---- Watermark
$svg = chart()->render();
check('logo watermark by default', parses($svg) && substr_count($svg, 'class="wm"') === 1 && str_contains($svg, 'href="data:image/svg+xml;base64,'));
$svg = chart(['options' => new LineChartOptions(watermark: null)])->render();
check('watermark can be turned off', !str_contains($svg, 'class="wm"'));
$svg = chart(['options' => new LineChartOptions(watermarkOpacity: 0.0)])->render();
check('zero opacity draws no watermark', !str_contains($svg, 'class="wm"'));
$svg = chart(['options' => new LineChartOptions(watermarkOpacity: 0.5)])->render();
check('watermark opacity', str_contains($svg, 'opacity="0.5" href="data:'));
$png = sys_get_temp_dir() . '/wm-' . bin2hex(random_bytes(4)) . '.png';
file_put_contents($png, base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg=='));
$svg = chart(['options' => new LineChartOptions(watermark: $png)])->render();
check('custom png watermark', str_contains($svg, 'href="data:image/png;base64,'));
@unlink($png);
throws('missing watermark file', fn () => new LineChartOptions(watermark: '/nope/logo.svg'));
throws('watermark opacity out of range', fn () => new LineChartOptions(watermarkOpacity: 1.5));
throws('watermark of unknown type', fn () => chart(['options' => new LineChartOptions(watermark: __FILE__)])->render());

// Watermark corner: found automatically, or chosen.
/** @param list<list<int|float|null>> $series */
function corner(array $series, mixed ...$options): string
{
    $svg = chart([
        'legends' => array_slice(['A', 'B', 'C', 'D'], 0, count($series)),
        'xLabels' => range(1, count($series[0])),
        'series' => $series,
        'options' => new LineChartOptions(...$options),
    ])->render();
    preg_match('/class="wm" x="([^"]+)" y="([^"]+)" [^>]*preserveAspectRatio="xM(in|ax)YM(in|ax) meet"/', $svg, $m);
    // The position must agree with the alignment inside the box.
    $left = (float) $m[1] < 300;
    $top = (float) $m[2] < 250;

    return $left === ($m[3] === 'in') && $top === ($m[4] === 'in') ? ($top ? 'top ' : 'bottom ') . ($left ? 'left' : 'right') : 'inconsistent';
}

$high = [9, 9, 9, 9, 9, 9, 9, 9, 9, 9, 9];
$fall = [10, 9, 8, 7, 6, 5, 4, 3, 2, 1, 0];
$rise = array_reverse($fall);
$low = array_fill(0, 11, 0.7);
$peak = [5, 5, 5, 5, 5, 10, 5, 5, 5, 5, 5];
check('watermark stays bottom right when free', corner([$high]) === 'bottom right');
check('watermark avoids a falling line', corner([$fall]) === 'bottom left');
check('watermark goes top right', corner([$low, [10, 5, 1, 1, 1, 1, 1, 1, 1, 1, 1]]) === 'top right');
check('watermark goes top left', corner([$low, $rise]) === 'top left');
check('watermark falls back to bottom right', corner([$rise, $fall]) === 'bottom right');
check('watermark ignores gaps', corner([[10, 9, 8, 7, 6, 5, null, null, null, null, null]]) === 'bottom right');
check('watermark avoids an isolated point', corner([[9, 9, 9, 9, null, null, null, null, 0.7, null, null]]) === 'bottom left');
check('watermark avoids a segment between two far points', corner([[10, 0]]) === 'bottom left');
check('watermark avoids the highlighted line', corner([array_fill(0, 11, 5), $peak], highlightY: 0.7) === 'top right');
check('watermark ignores what is cut off by yMin', corner([$fall], yMin: 9.0, yMax: 10.0) === 'bottom right');
check('watermark works with smooth lines', corner([$fall], smooth: true) === 'bottom left');
check('watermark corner can be chosen', corner([$fall], watermarkCorner: WatermarkCorner::BottomRight) === 'bottom right'
    && corner([$high], watermarkCorner: WatermarkCorner::BottomLeft) === 'bottom left'
    && corner([$high], watermarkCorner: WatermarkCorner::TopRight) === 'top right'
    && corner([$high], watermarkCorner: WatermarkCorner::TopLeft) === 'top left');
// This line passes under a wide logo but beside a square one.
$square = sys_get_temp_dir() . '/wm-' . bin2hex(random_bytes(4)) . '.svg';
file_put_contents($square, '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 10 10"><rect width="10" height="10"/></svg>');
$dip = [9, 9, 9, 9, 9, 9, 9, 0.7, 9, 9, 9];
check('watermark uses the real image shape', corner([$dip]) === 'bottom left' && corner([$dip], watermark: $square) === 'bottom right');
@unlink($square);

// Smooth points lie on the drawn curve: they pass through the data and never overshoot.
$pts = [[0.0, 0.0], [30.0, 50.0], [60.0, 50.0], [90.0, 10.0]];
$curve = Svg::smoothPoints($pts);
check('smooth points keep the data points', array_filter($pts, fn (array $p): bool => !in_array($p, $curve, true)) === []);
check('smooth points never overshoot', max(array_column($curve, 1)) <= 50.0 + 1e-9 && min(array_column($curve, 1)) >= 0.0);
check('segment crossing a box', Svg::segmentTouches([0, 0], [10, 10], 4, 4, 6, 6));
check('segment passing beside a box', !Svg::segmentTouches([0, 0], [10, 10], 6, 1, 8, 3));
check('segment ending before a box', !Svg::segmentTouches([0, 0], [3, 3], 4, 4, 6, 6));

// ---- Time axis
/** @param list<int|string> $timestamps */
function timeChart(array $timestamps, ?TimeAxis $axis = null, array $options = []): string
{
    return chart([
        'legends' => ['A'],
        'xLabels' => $timestamps,
        'series' => [range(1, count($timestamps))],
        'options' => new LineChartOptions(...$options, timeAxis: $axis ?? new TimeAxis(timeZone: 'UTC')),
    ])->render();
}

/** @return list<string> Labels under the X axis. */
function axisLabels(string $svg): array
{
    preg_match_all('/<text class="t2"[^>]*text-anchor="middle"[^>]*>([^<]*)</', $svg, $m);

    return $m[1];
}

/** @return list<string> Tooltip dates. */
function tooltipDates(string $svg): array
{
    preg_match_all('/<text class="t1"[^>]*font-weight="650"[^>]*>([^<]*)</', $svg, $m);

    return $m[1];
}

/** @return list<int> One timestamp per step, from $from to $to included. */
function dates(string $from, string $to, string $step, string $zone = 'UTC'): array
{
    $dates = [];
    $end = new DateTimeImmutable($to, new DateTimeZone($zone));
    for ($d = new DateTimeImmutable($from, new DateTimeZone($zone)); $d <= $end; $d = $d->modify($step)) {
        $dates[] = $d->getTimestamp();
    }

    return $dates;
}

$svg = timeChart(dates('2024-03-01', '2024-03-31', '+1 day'));
check('days over a month', parses($svg) && axisLabels($svg) === ['1 Mar 2024', '5 Mar', '10 Mar', '15 Mar', '20 Mar', '25 Mar']);
check('tooltip has the full date', tooltipDates($svg)[1] === '2 Mar 2024');
$labels = axisLabels(timeChart(dates('2023-10-01', '2024-06-01', '+1 month')));
check('months, year where it changes', $labels === ['Oct 2023', 'Nov', 'Dec', 'Jan 2024', 'Feb', 'Mar', 'Apr', 'May', 'Jun']);
$labels = axisLabels(timeChart(dates('1924-01-01', '2024-01-01', '+1 year')));
check('a century, before 1970', $labels === array_map(strval(...), range(1930, 2020, 10)));
$svg = timeChart(dates('1924-01-01', '2024-01-01', '+1 day'));
preg_match('/class="s0" d="([^"]+)"/', $svg, $m);
check('a century of days: every point drawn', preg_match_all('/[ML]/', $m[1]) === count(dates('1924-01-01', '2024-01-01', '+1 day')));
$tips = tooltipDates($svg);
check('a century of days: tooltips thinned', count($tips) > 300 && count($tips) < 600 && $tips[0] === '1 Jan 1924' && end($tips) === '1 Jan 2024');
$svg = timeChart(dates('2024-03-05 08:00', '2024-03-05 18:00', '+1 hour'));
check('times within a day', axisLabels($svg)[0] === '5 Mar 08:00' && axisLabels($svg)[1] === '09:00' && tooltipDates($svg)[0] === '5 Mar 2024 08:00');

// Points sit at their real dates: 10 days out of 40 is a quarter of the way.
$day = 86400;
preg_match('/class="s0" d="M([\d.]+) [\d.]+L([\d.]+) [\d.]+L([\d.]+) /', timeChart([0, 10 * $day, 40 * $day]), $m);
check('uneven gaps', abs(($m[2] - $m[1]) / ($m[3] - $m[1]) - 0.25) < 0.001);

$svg = chart(['xLabels' => ['200000', 0, -200000], 'options' => new LineChartOptions(timeAxis: new TimeAxis(timeZone: 'UTC'))])->render();
$sorted = chart(['xLabels' => [-200000, 0, 200000], 'series' => [[3, 2, 1], [1, 2, 3]], 'options' => new LineChartOptions(timeAxis: new TimeAxis(timeZone: 'UTC'))])->render();
check('unsorted numeric strings are sorted with their values', $svg === $sorted);

$swiss = dates('2024-03-01', '2024-04-30', '+1 day', 'Europe/Zurich');
$svg = timeChart($swiss, new TimeAxis(tooltipFormat: 'd.m.Y', axisFormat: 'd.m.', timeZone: 'Europe/Zurich'));
check('time zone and formats, across summer time', tooltipDates($svg)[0] === '01.03.2024' && in_array('30.04.2024', tooltipDates($svg), true)
    && axisLabels($svg)[0] === '01.03.' && in_array('01.04.', axisLabels($svg), true));
$labels = axisLabels(timeChart(dates('2020-01-01', '2024-01-01', '+1 month'), new TimeAxis(axisFormat: 'Y', timeZone: 'UTC')));
check('coarse axisFormat never repeats a label', $labels === ['2020', '2021', '2022', '2023', '2024']);
check('one date', axisLabels(timeChart([0])) === ['1 Jan 1970']);
check('two dates around new year', axisLabels(timeChart(dates('2023-12-31', '2024-01-01', '+1 day'))) === ['31 Dec 2023', '1 Jan 2024']);

// Any range and size: labels exist, never overlap and stay inside the graph.
$bad = [];
foreach ([240, 400, 1024] as $width) {
    foreach ([1, 59, 3600, 7200, $day, 3 * $day, 20 * $day, 45 * $day, 200 * $day, 900 * $day, 9000 * $day, 36525 * $day, 300000 * $day] as $range) {
        foreach ([2, 7, 40] as $points) {
            $times = array_values(array_unique(array_map(fn (int $i): int => 1700000000 - intdiv($range * $i, $points - 1), range(0, $points - 1))));
            $svg = timeChart($times, null, ['width' => $width]);
            preg_match_all('/<text class="t2" x="([^"]+)"[^>]*text-anchor="middle"[^>]*>([^<]*)</', $svg, $m, PREG_SET_ORDER);
            $right = 0.0;
            foreach ($m as [, $x, $text]) {
                $half = TextMetrics::width($text, 14.0) / 2;
                if ($x - $half < $right || $x + $half > $width) {
                    $bad[] = "$width px, $range s, $points points: $text";
                }
                $right = $x + $half;
            }
            if ($m === []) {
                $bad[] = "$width px, $range s, $points points: no label";
            }
        }
    }
}
check('labels fit at any range: ' . implode('; ', $bad), $bad === []);

throws('text label on a time axis', fn () => timeChart([0, 'March']));
throws('milliseconds', fn () => timeChart([1700000000000, 1700000001000]));
throws('repeated timestamp', fn () => timeChart([5, 5]));
throws('unknown time zone', fn () => new TimeAxis(timeZone: 'Mars/Base'));
throws('empty date format', fn () => new TimeAxis(tooltipFormat: ''));

// ---- Highlighted line
$hl = static function (array $series, mixed ...$options): string {
    return chart(['series' => $series, 'options' => new LineChartOptions(...$options)])->render();
};
$mixed = [[-10, 5, 20], [3, 2, 1]];
check('no highlight by default', !str_contains($hl($mixed), 'class="hl"'));
$svg = $hl($mixed, highlightY: 0);
check('highlight drawn once', parses($svg) && substr_count($svg, 'class="hl"') === 1);
check('highlight replaces the tick label', substr_count($svg, '>0</text>') === 1 && str_contains($svg, 'font-weight="600" fill="#191919">0</text>'));
preg_match('/class="hl" x1="[^"]+" y1="([^"]+)"/', $svg, $m);
check('highlight sits on the zero line', str_contains($svg, 'class="base"') && (bool) preg_match('/class="base" x1="[^"]+" y1="' . preg_quote($m[1], '/') . '"/', $svg));
check('highlight is under the series', strpos($svg, 'class="hl"') < strpos($svg, 'class="s0" d="M'));
check('highlight between ticks keeps its decimals', str_contains($hl($mixed, highlightY: 7.25), '>7.25</text>'));
check('axis stretches to the highlight', str_contains($hl([[1, 2, 3], [3, 2, 1]], highlightY: 50), 'class="hl"'));
check('axis stretches down without beginAtZero', str_contains($hl([[50, 52, 53], [53, 52, 51]], beginAtZero: false, highlightY: 0), '>0</text>'));
check('highlight outside yMin is not drawn', !str_contains($hl([[50, 52, 53], [53, 52, 51]], yMin: 50, highlightY: 0), 'class="hl"'));
check('highlight -0.0', !str_contains($hl($mixed, highlightY: -0.0), '>-0<'));
check('highlight follows dark mode', str_contains($hl($mixed, highlightY: 0, colorScheme: ColorScheme::Auto), ' .hl{stroke:#9c9c9c}'));
throws('highlight NaN', fn () => new LineChartOptions(highlightY: NAN));

// ---- Highlighted x value
/** @return array{0: float, 1: string}|null Where the vertical line is, and the bold label under the axis. */
$vertical = static function (string $svg): ?array {
    if (preg_match('/class="hl" x1="([^"]+)" y1="[^"]+" x2="\\1"/', $svg, $line) !== 1) {
        return null;
    }
    preg_match('/text-anchor="middle" font-size="14" font-weight="600" fill="#191919">([^<]*)</', $svg, $label);

    return [(float) $line[1], $label[1] ?? ''];
};
$rates = ['3.00%', '3.50%', '4.00%', '4.50%', '5.00%'];
$hx = static fn (mixed $x, array $labels = ['3.00%', '3.50%', '4.00%', '4.50%', '5.00%'], mixed ...$options): string => chart([
    'xLabels' => $labels,
    'series' => [range(1, count($labels)), range(count($labels), 1)],
    'options' => new LineChartOptions(...$options, highlightX: $x),
])->render();
$svg = $hx('4.00%');
$at4 = $vertical($svg);
preg_match_all('/<circle class="f0 ring" cx="([^"]+)"/', $svg, $m);
check('highlightX drawn once, on its point', parses($svg) && substr_count($svg, 'class="hl"') === 1 && $at4 !== null && $at4[0] === (float) $m[1][2]);
check('highlightX label replaces the normal one', $at4[1] === '4.00%' && !str_contains($svg, 'fill="#5c5c5c">4.00%<') && preg_match_all('/class="t2"[^>]*text-anchor="middle"[^>]*>[^<]*</', $svg) === 4);
check('highlightX is under the series', strpos($svg, 'class="hl"') < strpos($svg, 'class="s0" d="M'));
check('highlightX matches numbers', $vertical($hx(4)) === $at4 && $vertical($hx(4.0)) === $at4 && $vertical($hx('4%')) === $at4 && $vertical($hx(' 4.0 ')) === $at4);
$between = $vertical($hx(3.8));
$at35 = $vertical($hx(3.5));
check('highlightX between two labels', $between[1] === '3.8%' && abs($between[0] - ($at35[0] + 0.6 * ($at4[0] - $at35[0]))) < 0.02);
check('highlightX on descending labels', $vertical($hx(3.5, [5, 4, 3]))[1] === '3.5');
check('highlightX on text labels', $vertical($hx('Feb', ['Jan', 'Feb', 'Mar']))[1] === 'Feb');
check('highlightX on the first and last label', $vertical($hx(3)) !== null && $vertical($hx(5)) !== null);
check('highlightX empty changes nothing', $hx('') === $hx(null) && $vertical($hx(null)) === null);
check('highlightX label shows even when the axis skips it', $vertical($hx(37, range(0, 100)))[1] === '37');
check('highlightX with highlightY', substr_count($hx(4, highlightY: 2), 'class="hl"') === 2);
check('highlightX in the phone version', substr_count($hx(4, phoneVersion: true), 'class="hl"') === 2);
check('watermark avoids highlightX', corner([array_fill(0, 11, 5)], highlightX: 10.5) === 'bottom left');
foreach ([9, 'Feb', 2.99] as $x) {
    $chart = @chart(['xLabels' => $rates, 'series' => [[1, 2, 3, 4, 5], [5, 4, 3, 2, 1]], 'options' => new LineChartOptions(highlightX: $x)]);
    check("highlightX $x off the axis gives a warning and no line", count($chart->warnings()) === 1
        && str_contains($chart->warnings()[0]->message, "highlightX \"$x\"") && $vertical($chart->render()) === null);
}
$dates = [1709251200, 1709510400, 1709596800]; // 1, 4 and 5 March 2024
$onTime = static fn (int|string $x): LineChart => @chart(['xLabels' => $dates, 'options' => new LineChartOptions(timeAxis: new TimeAxis(timeZone: 'UTC'), highlightX: $x)]);
check('highlightX on a time axis', $vertical($onTime(1709337600)->render())[1] === '2 Mar 2024' && $vertical($onTime('1709596800')->render())[1] === '5 Mar 2024');
check('highlightX outside a time axis', count($onTime(1609337600)->warnings()) === 1 && count($onTime('March')->warnings()) === 1);
throws('highlightX NaN', fn () => new LineChartOptions(highlightX: NAN));

// ---- Second Y axis
$dual = static fn (array $series, SecondAxis $axis, mixed ...$options): string
    => chart(['series' => $series, 'options' => new LineChartOptions(...$options, secondAxis: $axis)])->render();
$rightLabels = static function (string $svg): array {
    preg_match_all('/<text class="t2" x="[^"]+" y="([^"]+)" dy="0.32em" font-size="14" fill="[^"]+">([^<]*)</', explode('class="hover"', $svg)[0], $m);
    return array_combine($m[2], $m[1]);
};
$leftLabels = static function (string $svg): array {
    preg_match_all('/<text class="t2" x="[^"]+" y="([^"]+)" dy="0.32em" text-anchor="end"[^>]*>([^<]*)</', $svg, $m);
    return array_combine($m[2], $m[1]);
};
$lineY = static function (string $svg, int $s): array {
    preg_match('/class="s' . $s . '" d="([^"]+)"/', $svg, $m);
    preg_match_all('/[ML][\d.]+ ([\d.]+)/', $m[1], $y);
    return array_map(floatval(...), $y[1]);
};
$far = [[1, 2, 3], [1000, 3000, 2000]];
$svg = $dual($far, new SecondAxis([1], 'Right <title>', new NumberFormat(suffix: ' pts')));
check('second axis is valid xml with its title', parses($svg) && str_contains($svg, '>Right &lt;title&gt;</text>') && str_contains($svg, '>Y</text>'));
$right = $rightLabels($svg);
check('second axis labels use its own format', isset($right['0 pts'], $right['3,000 pts']));
check('both axes share the grid lines', array_values($right) === array_values($leftLabels($svg)) && count($right) >= 3);
check('series are placed on their own axis', abs($lineY($svg, 0)[2] - (float) $leftLabels($svg)['3']) < 0.02
    && abs($lineY($svg, 1)[1] - (float) $right['3,000 pts']) < 0.02);
check('tooltip uses the format of each axis', str_contains($svg, '>2,000 pts</text>') && str_contains($svg, 'B goes from 1,000 pts to 2,000 pts') && str_contains($svg, 'A goes from 1 to 3;'));
check('no end labels with a second axis', !str_contains($dual($far, new SecondAxis([1]), endLabels: EndLabels::NameAndValue), '>A 3</text>'));
check('no second axis by default', $rightLabels(chart()->render()) === []);
$svg = $dual($far, new SecondAxis([1]), numberFormat: new NumberFormat(prefix: 'CHF '));
check('second axis defaults to the left format', isset($rightLabels($svg)['CHF 3,000']));
$svg = $dual($far, new SecondAxis([1], formatter: fn (float $v): string => "r$v"), formatter: fn (float $v): string => "l$v");
check('second axis formatter', isset($rightLabels($svg)['r3000'], $leftLabels($svg)['l3']));
$svg = $dual([[1, 2, 3], [52, 55, 58]], new SecondAxis([1], yMin: 50));
check('second axis yMin is the bottom, on the grid', array_key_first($rightLabels($svg)) === 50 && array_values($rightLabels($svg)) === array_values($leftLabels($svg)));
$svg = $dual([[1, 2, 3], [52, 55, 58]], new SecondAxis([1], yMin: 50, yMax: 60));
check('second axis yMin and yMax', array_key_first($rightLabels($svg)) === 50 && array_key_last($rightLabels($svg)) === 60);
check('all gaps on the second axis', parses($dual([[1, 2, 3], [null, null, null]], new SecondAxis([1]))));
check('all gaps on the left axis', parses($dual([[null, null, null], [1, 2, 3]], new SecondAxis([1]))));
check('second axis can take the first series', isset($rightLabels($dual([[1000, 3000, 2000], [1, 2, 3]], new SecondAxis([0])))['3,000']));

// Any pair of ranges: every value stays inside the plot, and a shared grid is really shared.
$bad = [];
$ranges = [[0, 1], [5, 5], [0, 0], [-18.1, 26.6], [-90, -20], [6.9, 15.8], [0.001, 0.004], [98000, 101000], [3, 4.2e7]];
foreach ($ranges as [$a, $b]) {
    foreach ($ranges as [$c, $d]) {
        foreach ([true, false] as $zero) {
            $svg = $dual([[$a, $b, $a], [$c, $d, $c]], new SecondAxis([1], beginAtZero: $zero, numberFormat: new NumberFormat(decimals: 3)), numberFormat: new NumberFormat(decimals: 3));
            $grid = array_values($leftLabels($svg));
            foreach ([0, 1] as $s) {
                $ys = $lineY($svg, $s);
                if (max($ys) > (float) $grid[0] + 0.02 || min($ys) < (float) end($grid) - 0.02) {
                    $bad[] = "$a..$b / $c..$d: series $s leaves the plot";
                }
            }
            if (array_values($rightLabels($svg)) !== $grid) {
                $bad[] = "$a..$b / $c..$d: grid not shared";
            }
        }
    }
}
check('axes fit any pair of ranges: ' . implode('; ', $bad), $bad === []);
throws('second axis without series', fn () => new SecondAxis([]));
throws('second axis with a legend name', fn () => new SecondAxis(['B']));
throws('second axis with an unknown series', fn () => $dual($far, new SecondAxis([2])));
throws('second axis with every series', fn () => $dual($far, new SecondAxis([0, 1])));
throws('second axis yMin >= yMax', fn () => new SecondAxis([1], yMin: 5, yMax: 5));
throws('second axis on a too narrow graph', fn () => $dual([[1e9, 1, 1], [1e9, 1, 1]], new SecondAxis([1]), width: 240));

// ---- Annotations
$texts = static function (string $svg): array {
    preg_match_all('/<text class="t1 an" x="([^"]+)" y="([^"]+)" dy="0.32em" text-anchor="([^"]+)"[^>]*>([^<]*)</', $svg, $m, PREG_SET_ORDER);
    return array_map(static function (array $t): array {
        $width = PoorSwiss\Charts\Internal\TextMetrics::width(html_entity_decode($t[4], ENT_QUOTES), 14.0);
        $left = (float) $t[1] - match ($t[3]) { 'start' => 0, 'middle' => $width / 2, default => $width };
        return ['text' => $t[4], 'left' => $left, 'right' => $left + $width, 'top' => (float) $t[2] - 8.5, 'bottom' => (float) $t[2] + 8.5];
    }, $m);
};
$annotated = static fn (?array $annotations, array $chart = [], mixed ...$options): string
    => chart($chart + ['options' => new LineChartOptions(...$options, annotations: $annotations)])->render();

$svg = $annotated(['Start', null, '<b> & end']);
check('annotations are drawn and escaped', parses($svg) && array_column($texts($svg), 'text') === ['Start', '&lt;b&gt; &amp; end']);
check('annotations are in the description', str_contains($svg, 'Annotations: 1: Start; 3: &lt;b&gt; &amp; end.'));
check('annotations by position', $texts($annotated([1 => 'Middle']))[0]['text'] === 'Middle');
check('annotations are under the tooltips', strpos($svg, 'class="t1 an"') < strpos($svg, 'class="hover"'));
check('empty annotations change nothing', $annotated([null, '', ' ']) === chart()->render() && $annotated([]) === chart()->render() && $annotated(null) === chart()->render());
check('annotation follows dark mode', str_contains($annotated(['A'], colorScheme: ColorScheme::Auto), ' .an{stroke:#191919}'));
check('annotation goes to the first series with a value', count($texts($annotated([1 => 'Gap'], ['series' => [[1, null, 3], [3, 2, 1]]]))) === 1);
check('no annotation where every series has a gap', $texts($annotated([1 => 'Gap'], ['series' => [[1, null, 3], [3, null, 1]]])) === []);
check('no annotation outside the plot', array_column($texts($annotated(['Low', null, 'High'], ['legends' => ['A'], 'series' => [[1, 60, 90]]], yMin: 50)), 'text') === ['High']);
$svg = $annotated([50 => 'Here'], ['legends' => ['A'], 'xLabels' => range(1, 100), 'series' => [range(1, 100)]], endLabels: EndLabels::None);
check('annotated point gets a dot on a long series', substr_count($svg, 'r="4"') === 1);
check('annotations follow their point when dates are sorted', str_contains(
    $annotated(['Later', 'Earlier'], ['legends' => ['A'], 'xLabels' => [86400 * 40, 0], 'series' => [[1, 2]]], timeAxis: new TimeAxis(timeZone: 'UTC')),
    'Annotations: 1 Jan 1970: Earlier; 10 Feb 1970: Later.',
));
check('long annotation wraps', count($texts($annotated([1 => str_repeat('many words ', 8)]))) >= 2);
$chart = @chart(['options' => new LineChartOptions(annotations: ['a', 'b', 'c', 'too far', ''])]);
check('annotations past the last label are dropped with a warning', count($chart->warnings()) === 1
    && $chart->warnings()[0]->seriesIndex === null && str_contains((string) $chart->warnings()[0], '"too far"') && count($texts($chart->render())) === 3);
throws('annotation with a text key', fn () => new LineChartOptions(annotations: ['2024x' => 'a']));
throws('annotation that is not text', fn () => new LineChartOptions(annotations: [['a']]));

// Random graphs: texts stay inside the image and never cover each other.
mt_srand(7);
$bad = [];
for ($round = 0; $round < 60; $round++) {
    $size = mt_rand(1, 10);
    $values = static fn (): array => array_map(static fn (): int => mt_rand(-50, 100), range(1, $size));
    $svg = $annotated(
        array_map(static fn (int $i): string => "Event number $i", range(1, $size)),
        ['xLabels' => range(1, $size), 'series' => [$values(), $values()]],
        smooth: $round % 2 === 0,
    );
    $boxes = $texts($svg);
    foreach ($boxes as $i => $a) {
        if ($a['left'] < 0 || $a['right'] > 1024 || $a['top'] < 0 || $a['bottom'] > 512) {
            $bad[] = "round $round: {$a['text']} leaves the image";
        }
        foreach (array_slice($boxes, $i + 1) as $b) {
            if ($a['left'] < $b['right'] && $a['right'] > $b['left'] && $a['top'] < $b['bottom'] - 0.1 && $a['bottom'] > $b['top'] + 0.1) {
                $bad[] = "round $round: {$a['text']} covers {$b['text']}";
            }
        }
    }
}
check('annotations never overlap: ' . implode('; ', $bad), $bad === []);

// ---- Gradient
$many = static fn (int $n, LineChartOptions $o): LineChart => chart([
    'legends' => array_map(static fn (int $i): string => "Series $i", range(1, $n)),
    'series' => array_map(static fn (int $i): array => [$i, $i + 1, $i * 2], range(1, $n)),
    'options' => $o,
]);
$strokes = static function (string $svg): array {
    preg_match_all('/<path class="s\d+" d="[^"]*" fill="none" stroke="([^"]+)"/', $svg, $m);

    return $m[1];
};
check('gradient of 11 is the built-in one', $strokes($many(11, new LineChartOptions(gradient: true))->render()) === Theme::LIGHT_GRADIENT);
check('dark gradient of 11', $strokes($many(11, new LineChartOptions(gradient: true, colorScheme: ColorScheme::Dark))->render()) === Theme::DARK_GRADIENT);
foreach ([1, 2, 3, 9, 25, 40] as $n) {
    $svg = $many($n, new LineChartOptions(gradient: true, colorScheme: ColorScheme::Auto))->render();
    $c = $strokes($svg);
    check("gradient with $n series", parses($svg) && count($c) === $n && count(array_unique($c)) === $n);
    check("gradient with $n series keeps its ends", $n === 1 || ($c[0] === '#e0b000' && $c[$n - 1] === '#440154'));
}
check('auto gradient has dark colors', str_contains($many(11, new LineChartOptions(gradient: true, colorScheme: ColorScheme::Auto))->render(), '.s10{stroke:' . Theme::DARK_GRADIENT[10] . '}'));
$c = $strokes($many(12, new LineChartOptions(gradient: true, colors: ['#fff', '#000000']))->render());
check('custom gradient', $c[0] === '#ffffff' && $c[11] === '#000000' && count(array_unique($c)) === 12);
check('default colors without gradient', $strokes($many(8, new LineChartOptions())->render()) === Theme::LIGHT_SERIES);
throws('9 series without gradient', fn () => $many(9, new LineChartOptions()));
throws('gradient of 1 color', fn () => new LineChartOptions(gradient: true, colors: ['#123456']));

// Tooltips and end labels of many series stay inside the image.
foreach ([[8, 512], [11, 512], [25, 512], [40, 512], [11, 260]] as [$n, $height]) {
    $svg = $many($n, new LineChartOptions(height: $height, gradient: true))->render();
    preg_match_all('/<rect class="tipbox" x="([^"]+)" y="([^"]+)" width="([^"]+)" height="([^"]+)"/', $svg, $m, PREG_SET_ORDER);
    $inside = $m !== [];
    foreach ($m as [, $x, $y, $w, $h]) {
        $inside = $inside && $x >= 0 && $x + $w <= 1024 && $y >= 0 && $y + $h <= $height;
    }
    check("tooltips of $n series fit in $height px", $inside);
    preg_match_all('/<text class="t1" x="[^"]+" y="([^"]+)" dy="0.32em" font-size="14" font-weight="600"/', $svg, $m);
    check("end labels of $n series fit in $height px", $m[1] === [] || max($m[1]) < $height - 40);
}

// ---- Bar graphs
$bars = static fn (array $series, ?BarChartOptions $o = null, ?array $x = null, array $legends = ['A', 'B', 'C']): BarChart
    => new BarChart('T', 'X', 'Y', array_slice($legends, 0, count($series)), $x ?? array_slice(['one', 'two', 'three'], 0, count($series[0])), $series, $o);
$barCount = static fn (string $svg): int => preg_match_all('/<path class="f\d" d="M/', $svg);
$valueLabels = static function (string $svg): array {
    preg_match_all('/<text class="t1 an"[^>]*>([^<]*)</', $svg, $m);

    return $m[1];
};

$svg = $bars([[10, 20, 30], [5, 15, 25]])->render();
check('bars parse', parses($svg));
check('one bar per value', $barCount($svg) === 6);
check('bars write their values', $valueLabels($svg) === ['10', '20', '30', '5', '15', '25']);
check('bars have one tooltip per group', substr_count($svg, 'class="h"') === 3);
check('bars have the watermark', str_contains($svg, 'class="wm"'));
check('bars use the palette', str_contains($svg, 'fill="' . Theme::LIGHT_SERIES[0] . '"') && str_contains($svg, 'fill="' . Theme::LIGHT_SERIES[1] . '"'));
check('bars use the title color', substr_count($svg, 'fill="' . Theme::LIGHT_TITLES . '"') === 3);
check('bars have the same default size', str_contains($svg, 'viewBox="0 0 1024 512"'));
check('bars describe their values', str_contains($svg, 'Bar graph of A, B by X. one: A 10, B 5. two: A 20, B 15.'));
check('bars and lines never share an id', !str_contains($svg, 'id="lc-') && str_contains($svg, 'id="bc-'));
check('bars render the same twice', $svg === $bars([[10, 20, 30], [5, 15, 25]])->render());

$svg = $bars([[10, null, 0], ['5', '', ' 2.5 ']])->render();
check('gaps and zeros have no bar', $barCount($svg) === 3);
check('zero is written, gaps are not', $valueLabels($svg) === ['10', '0', '5', '2.5']);

check('value labels off', $valueLabels($bars([[1, 2]], new BarChartOptions(valueLabels: false))->render()) === []);
$long = [[1234567.89, 1234567.89, 1234567.89], [1234567.89, 1234567.89, 1234567.89], [1, 2, 3]];
check('value labels hidden when they do not fit', $valueLabels($bars($long)->render()) === []);
check('value labels can be forced', count($valueLabels($bars($long, new BarChartOptions(valueLabels: true))->render())) === 9);

// Negative values hang from zero, and their labels stay above the axis.
$svg = $bars([[-20, 10]])->render();
preg_match_all('/<path class="f0" d="M\S+ ([\d.]+)V\S+Q\S+ ([\d.]+) /', $svg, $m);
check('bars start at zero, on both sides', $m[1][0] === $m[1][1] && $m[2][0] > $m[1][0] && $m[2][1] < $m[1][1]);
preg_match('/<text class="t1 an" x="\S+" y="([\d.]+)"[^>]*>-20</', $svg, $label);
preg_match('/<text class="t2" x="\S+" y="([\d.]+)" text-anchor="middle"/', $svg, $axis);
check('negative values clear the axis labels', $label[1] + 16 < $axis[1]);

// Bars cut by the range end at its edge, and those outside it are not drawn.
$svg = $bars([[60, 400, 40]], new BarChartOptions(yMin: 50, yMax: 100))->render();
check('bars outside the range are not drawn', $barCount($svg) === 2 && $valueLabels($svg) === ['60', '400']);

// Labels under the axis: wrapped, then slanted, then thinned out.
$axisTexts = static fn (string $svg): int => preg_match_all('/<text class="t2" x="\S+" y="\S+" text-anchor="(?:middle|end)" (?:transform="[^"]*" )?font-size/', $svg);
$svg = $bars([[1, 2, 3, 4, 5, 6]], null, array_fill(0, 6, 'Portfolio of 10000 francs, 500 monthly'))->render();
check('long bar labels wrap', $axisTexts($svg) >= 12 && !str_contains($svg, 'rotate(-35'));
$svg = $bars([range(1, 14)], null, array_fill(0, 14, 'Interactive Brokers'))->render();
check('names that do not fit are slanted', $axisTexts($svg) === 14 && substr_count($svg, 'rotate(-35') === 14 && parses($svg));
$svg = $bars([range(1, 60)], null, range(1960, 2019))->render();
check('years are thinned out', $axisTexts($svg) < 60 && !str_contains($svg, 'rotate(-35'));
check('hundreds of bars parse', parses($bars([range(1, 400), range(1, 400)], null, range(1, 400))->render()));

// The watermark takes a corner that no bar reaches.
preg_match('/<image class="wm" x="([\d.]+)" y="([\d.]+)"/', $bars([[1, 2, 100]])->render(), $m);
check('watermark avoids the bars', $m[1] < 200 && $m[2] < 200);

// The rest of the shared logic.
$chart = @$bars([[1, 2, 3, 4], [1, 2, 3]], null, ['a', 'b', 'c']);
check('bars warn about extra values', count($chart->warnings()) === 1 && $chart->warnings()[0]->legend === 'A');
throws('bars without values', fn () => $bars([[null, null]]));
throws('bars check their options', fn () => new BarChartOptions(colors: ['red']));
$svg = $bars([[1, 2], [3, 4]], new BarChartOptions(colorScheme: ColorScheme::Auto, highlightY: 2.5, interactive: false))->render();
check('bars follow dark mode', str_contains($svg, 'prefers-color-scheme: dark') && str_contains($svg, '.an{stroke:#191919}'));
check('bars highlight a line, over the bars', strpos($svg, 'class="hl"') > strrpos($svg, '<path class="f1"'));
check('bars without tooltips', !str_contains($svg, 'class="hover"'));

// ---- Default ids
$idOf = static function (LineChart|BarChart $chart): string {
    preg_match('/<svg [^>]*?\bid="([^"]*)"/', $chart->render(), $m);

    return $m[1] ?? '';
};
$with = static fn (mixed ...$options): string => $idOf(chart(['options' => new LineChartOptions(...$options)]));
$ids = [
    'default' => $with(),
    'size' => $with(width: 400, height: 340),
    'dark' => $with(colorScheme: ColorScheme::Dark),
    'auto' => $with(colorScheme: ColorScheme::Auto),
    'dark title, only used in dark mode' => $with(colorScheme: ColorScheme::Auto, darkTitleColor: '#ffffff'),
    'colors' => $with(colors: ['#112233', '#445566']),
    'gradient' => $with(gradient: true),
    'smooth' => $with(smooth: true),
    'range' => $with(yMin: 1),
    'formatter' => $with(formatter: static fn (float $v): string => "$v CHF"),
    'watermark' => $with(watermark: null),
    'tooltips' => $with(interactive: false),
    'axis title' => $idOf(chart(['xTitle' => 'Other'])),
];
check('graphs that differ have different ids', count(array_unique($ids)) === count($ids));
check('default ids are valid', count(preg_grep('/^lc-[0-9a-f]{8}$/', $ids)) === count($ids));
check('default ids are stable', $with() === $ids['default'] && $with(smooth: true) === $ids['smooth']);
check('bar options change the id', $idOf($bars([[1, 2]], new BarChartOptions(valueLabels: true))) !== $idOf($bars([[1, 2]], new BarChartOptions(valueLabels: false))));
$svg = chart(['options' => new LineChartOptions(colorScheme: ColorScheme::Auto)])->render();
check('no trace of the id placeholder', !str_contains($svg, "\0") && parses($svg));
preg_match_all('/url\(#([^)]+)\)/', $svg, $m);
check('references lead to an element', $m[1] !== [] && array_filter($m[1], static fn (string $ref): bool => !str_contains($svg, "id=\"$ref\"")) === []);

// ---- Phone version
$file = static fn (array $overrides = [], mixed ...$options): string => chart($overrides + ['options' => new LineChartOptions(...['phoneVersion' => true] + $options)])->render();
$boxes = static function (string $svg): array {
    preg_match_all('/viewBox="0 0 (\d+) (\d+)"/', $svg, $m);

    return array_map(static fn (string $w, string $h): string => "{$w}x$h", $m[1], $m[2]);
};
$svg = $file();
check('phone version parses', parses($svg));
check('phone version has both drawings', $boxes($svg) === ['1024x512', '400x400']);
check('phone version switches between both shapes', str_contains($svg, '@media (max-aspect-ratio:1414/1000)'));
preg_match_all('/\bid="([^"]+)"/', $svg, $m);
check('phone version has no id twice', $m[1] === array_unique($m[1]));
check('phone version is stable', $svg === $file());
check('phone version is off by default', $boxes(chart()->render()) === ['1024x512']);
check('phone version with an id', str_contains($file([], id: 'mine'), 'id="mine"') && str_contains($file([], id: 'mine'), 'id="mine-phone"'));
check('no phone version of a tall graph', $boxes($file([], width: 400, height: 600)) === ['400x600']);
$long = 'A legend that is a good bit too long for the width of a phone';
$size = (int) $boxes($file(['legends' => [$long, 'B']]))[1];
check('phone version makes room for long legends', $size > 400 && $size < 700);
check('phone version of a time axis', parses($file(['xLabels' => [0, 86400, 172800]], timeAxis: new TimeAxis('UTC'))));
$labels = ["CHF 1'000, 100 per month", "CHF 10'000, 500 per month", "CHF 50'000, 1'000 per month", "CHF 100'000, 2'000 per month", "CHF 250'000, 3'000 per month"];
$svg = $bars([range(1, 5)], new BarChartOptions(phoneVersion: true, interactive: false), $labels)->render();
$phone = substr($svg, (int) strpos($svg, '<g class="chart-phone">'));
$phone = substr($phone, (int) strpos($phone, '</desc>'));
check('phone version keeps the name of every bar', parses($svg) && substr_count($phone, '>CHF') === 5);
$chart = @chart(['series' => [[1, 2, 3, 4], [3, 2, 1]], 'options' => new LineChartOptions(phoneVersion: true)]);
$before = $chart->warnings();
$chart->render();
check('phone version does not repeat warnings', count($before) === 1 && $chart->warnings() === $before);

// ---- Lower or higher is better
$many = static fn (int $n, mixed ...$options): string => chart([
    'legends' => array_map(static fn (int $i): string => "Broker number $i", range(1, $n)),
    'series' => array_map(static fn (int $i): array => [$i, $i + 2, $i + 1], range(1, $n)),
    'options' => new LineChartOptions(...['gradient' => true] + $options),
])->render();
// Left edge of the arrow, and height of its text.
$mark = static function (string $svg): array {
    preg_match('/class="hl better" d="M[\d.]+ [\d.]+V[\d.]+M([\d.]+) .*?<text class="t2" x="[\d.]+" y="([\d.]+)"/', $svg, $m);

    return [(float) ($m[1] ?? -1), (float) ($m[2] ?? -1)];
};
// Right edge and height of each legend.
$legendsAt = static function (string $svg): array {
    preg_match_all('/<text class="t1" x="([\d.]+)" y="([\d.]+)" dy="0.35em" font-size="15"[^>]*>(Broker number \d+)</', $svg, $m, PREG_SET_ORDER);

    return array_map(static fn (array $l): array => [(float) $l[1] + TextMetrics::width($l[3], 15), (float) $l[2]], $m);
};
check('no direction by default', !str_contains($many(2), 'better'));
$svg = $many(2, better: Better::Lower);
check('lower is better', parses($svg) && str_contains($svg, '>Lower is better</text>') && str_contains($svg, 'Lower is better.</desc>'));
check('higher is better', str_contains($many(2, better: Better::Higher), '>Higher is better</text>'));
check('direction in French, from a locale', str_contains($many(2, better: Better::Lower, language: 'fr_FR'), Svg::esc("Plus c'est bas, mieux c'est") . '</text>'));
check('direction in German', str_contains($many(2, better: Better::Higher, language: 'de'), '>Höher ist besser</text>'));
check('direction in Italian', str_contains($many(2, better: Better::Lower, language: 'it-CH'), '>Più basso è meglio</text>'));
check('own words win, in any language', str_contains($many(2, better: Better::Lower, language: 'es', betterText: 'Menos <es> mejor'), '>Menos &lt;es&gt; mejor</text>'));
check('empty words mean the built-in ones', str_contains($many(2, better: Better::Lower, betterText: ''), '>Lower is better</text>'));
throws('direction in an unknown language', fn () => new LineChartOptions(better: Better::Lower, language: 'es'));
check('language does not matter without a direction', parses($many(2, language: 'es')));
foreach ([[14, 1024, 'en'], [14, 1024, 'fr'], [30, 1024, 'de'], [5, 400, 'en'], [5, 400, 'fr'], [2, 240, 'fr']] as [$n, $width, $language]) {
    $svg = $many($n, better: Better::Higher, language: $language, width: $width, endLabels: EndLabels::None);
    [$left, $height] = $mark($svg);
    $all = $legendsAt($svg);
    $beside = array_filter($all, static fn (array $l): bool => abs($l[1] - $height) < 20 && $l[0] > $left - 10);
    check("$n legends stay clear of the direction ($width px, $language)", count($all) === $n && $beside === [] && $left > 0);
}
$rows = array_column($legendsAt($many(14, better: Better::Lower)), 1);
check('direction is on the first row of many legends', count(array_unique($rows)) >= 3 && $mark($many(14, better: Better::Lower))[1] === min($rows));
$plotTop = static fn (string $svg): string => preg_match('/<clipPath[^>]*><rect x="[\d.]+" y="([\d.]+)"/', $svg, $m) === 1 ? $m[1] : '';
check('direction takes no height beside a short title', $plotTop($many(1, better: Better::Lower)) === $plotTop($many(1)));
check('direction in the phone version', substr_count($many(5, better: Better::Lower, phoneVersion: true), '>Lower is better</text>') === 2);
$svg = $bars([[1, 2], [3, 4]], new BarChartOptions(better: Better::Lower, language: 'de'))->render();
check('direction on bars', parses($svg) && str_contains($svg, '>Niedriger ist besser</text>'));
check('own words on bars', str_contains($bars([[1, 2]], new BarChartOptions(better: Better::Higher, betterText: 'More!'))->render(), '>More!</text>'));

// ---- save()
$dir = sys_get_temp_dir() . '/chart-test-' . bin2hex(random_bytes(4)) . '/nested/deeper';
$path = "$dir/out.svg";
chart()->save($path);
check('save creates folders and file', is_file($path) && parses((string) file_get_contents($path)));
check('save leaves no temp file', count(glob("$dir/.chart-*") ?: []) === 0);
chart()->save($path); // overwrite
check('save overwrites', is_file($path));
throws('save to unwritable path', fn () => chart()->save('/proc/nope/x.svg'), RuntimeException::class);

echo $failures === 0 ? "OK ($count checks)\n" : "$failures of $count checks failed\n";
exit($failures === 0 ? 0 : 1);
