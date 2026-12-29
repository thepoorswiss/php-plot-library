<?php

declare(strict_types=1);

require __DIR__ . '/../autoload.php';

use PoorSwiss\Charts\BarChart;
use PoorSwiss\Charts\BarChartOptions;
use PoorSwiss\Charts\Better;
use PoorSwiss\Charts\ColorScheme;
use PoorSwiss\Charts\EndLabels;
use PoorSwiss\Charts\LineChart;
use PoorSwiss\Charts\LineChartOptions;
use PoorSwiss\Charts\NumberFormat;
use PoorSwiss\Charts\SecondAxis;
use PoorSwiss\Charts\TimeAxis;

$out = __DIR__ . '/output';
$chf = new NumberFormat(decimals: 0, thousandsSeparator: "'", prefix: 'CHF ');

// 1. Retirement income by age, three sources.
$ages = range(65, 95);
$avs = $lpp = $pillar3 = [];
foreach ($ages as $i => $age) {
    $avs[] = round(29400 * 1.01 ** $i);
    $lpp[] = 24000;
    $pillar3[] = $age < 75 ? 12000 : null; // the 3rd pillar runs out at 75: a gap, not a zero
}
(new LineChart(
    title: 'Yearly income in retirement',
    xTitle: 'Age',
    yTitle: 'Income per year',
    legends: ['AVS (1st pillar)', 'LPP (2nd pillar)', '3rd pillar withdrawals'],
    xLabels: $ages,
    series: [$avs, $lpp, $pillar3],
    options: new LineChartOptions(numberFormat: $chf),
))->save("$out/retirement-income.svg");

// 2. Portfolio growth, smooth with area, compact axis, auto dark mode.
$years = range(2025, 2055);
$stocks = $bonds = $mixed = [];
foreach ($years as $i => $y) {
    $stocks[] = round(100000 * 1.07 ** $i);
    $bonds[] = round(100000 * 1.025 ** $i);
    $mixed[] = round(100000 * 1.055 ** $i);
}
(new LineChart(
    title: 'How CHF 100\'000 grows over 30 years',
    xTitle: 'Year',
    yTitle: 'Portfolio value',
    legends: ['100% stocks', '60/40', '100% bonds'],
    xLabels: $years,
    series: [$stocks, $mixed, $bonds],
    options: new LineChartOptions(
        numberFormat: new NumberFormat(thousandsSeparator: "'", prefix: 'CHF ', compactAxis: true),
        colorScheme: ColorScheme::Auto,
        smooth: true,
        area: true,
    ),
))->save("$out/portfolio-growth.svg");

// 3. Percentages with negatives, few points, dark theme, data straight from a shortcode (strings).
(new LineChart(
    title: 'Annual returns',
    xTitle: '',
    yTitle: 'Return',
    legends: ['World stocks', 'Swiss bonds'],
    xLabels: ['2018', '2019', '2020', '2021', '2022', '2023', '2024'],
    series: [
        explode(',', '-8.2,26.6,16.3,21.8,-18.1,22.2,17.5'),
        explode(',', '0.1,3.0,0.9,-1.8,-12.1,7.4,5.4'),
    ],
    options: new LineChartOptions(
        numberFormat: new NumberFormat(decimals: 1, suffix: '%'),
        colorScheme: ColorScheme::Dark,
        endLabels: EndLabels::NameAndValue,
    ),
))->save("$out/annual-returns.svg");

// 4. Single series, small mobile size.
(new LineChart(
    title: 'Savings rate',
    xTitle: 'Month',
    yTitle: '',
    legends: ['Savings rate'],
    xLabels: ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'],
    series: [[48, 52, 50, 55, 61, 58, 40, 45, 57, 60, 59, 63]],
    options: new LineChartOptions(width: 400, height: 280, numberFormat: new NumberFormat(suffix: '%')),
))->save("$out/savings-rate.svg");

// 5. Time axis over a month: daily values, with no data on weekends.
$zone = new DateTimeZone('Europe/Zurich');
$times = $prices = [];
$price = 100.0;
for ($d = new DateTimeImmutable('2024-03-01', $zone); $d->format('Y-m') === '2024-03'; $d = $d->modify('+1 day')) {
    if ((int) $d->format('N') <= 5) {
        $i = count($times);
        $price += sin($i * 1.7) * 1.2 + 0.25;
        $times[] = $d->getTimestamp();
        $prices[] = round($price, 2);
    }
}
(new LineChart(
    title: 'Share price in March 2024',
    xTitle: 'Date',
    yTitle: 'Price',
    legends: ['Price'],
    xLabels: $times,
    series: [$prices],
    options: new LineChartOptions(
        numberFormat: new NumberFormat(decimals: 2, prefix: 'CHF '),
        beginAtZero: false,
        timeAxis: new TimeAxis(timeZone: $zone),
    ),
))->save("$out/time-month.svg");

// 6. Time axis over a century: monthly values, with timestamps before 1970.
$times = $stocks = $inflation = [];
for ($d = new DateTimeImmutable('1924-01-01', $zone), $i = 0; $d->format('Y') < 2025; $d = $d->modify('+1 month'), $i++) {
    $times[] = $d->getTimestamp();
    $stocks[] = round(100 * 1.0035 ** $i * (1 + 0.18 * sin($i / 23) + 0.06 * sin($i / 5)), 2);
    $inflation[] = round(100 * 1.0018 ** $i, 2);
}
(new LineChart(
    title: 'A century of growth (made-up data)',
    xTitle: 'Year',
    yTitle: 'Value of CHF 100',
    legends: ['Stocks', 'Inflation'],
    xLabels: $times,
    series: [$stocks, $inflation],
    options: new LineChartOptions(
        numberFormat: $chf,
        timeAxis: new TimeAxis(tooltipFormat: 'M Y', timeZone: $zone),
    ),
))->save("$out/time-century.svg");

// 7. A highlighted 0% line: where an investment turns from a loss into a profit.
$months = range(12, 240, 12);
$worst = static fn (float $start, float $end, float $speed): array => array_map(
    static fn (int $m): float => round($end - ($end - $start) * exp(-$m / $speed), 1),
    $months,
);
(new LineChart(
    title: 'Worst yearly returns by holding period (made-up data)',
    xTitle: 'Holding period (months)',
    yTitle: 'Worst yearly return',
    legends: ['Stocks', 'Bonds', 'Gold'],
    xLabels: $months,
    series: [$worst(-75, 3.5, 45), $worst(-32, 1.2, 60), $worst(-48, -3, 70)],
    options: new LineChartOptions(
        numberFormat: new NumberFormat(decimals: 1, suffix: '%'),
        highlightY: 0,
    ),
))->save("$out/highlight-zero.svg");

// 8. Two Y axes: what is left after 30 years of retirement, against the stock market at the start.
// The market is a seeded random walk; both series are logarithms, as they grow exponentially.
mt_srand(29);
$returns = $market = [];
$level = 0.0;
for ($i = 0; $i < 12 * 154; $i++) {
    $trend = 0.0055 + 0.0085 * sin($i / 38) + 0.004 * sin($i / 97);
    $returns[] = $trend + 0.035 * (mt_rand() / mt_getrandmax() + mt_rand() / mt_getrandmax() - 1);
    $market[] = $level += $returns[$i];
}
$times = $left = $stocks = [];
for ($start = 0; $start < 12 * 124; $start++) {
    $portfolio = 1000.0;
    for ($i = $start; $i < $start + 360 && $portfolio > 0; $i++) {
        $portfolio = ($portfolio - 1000 * 0.04 / 12) * exp($returns[$i]);
    }
    $times[] = gmmktime(0, 0, 0, 1 + $start, 1, 1871);
    $left[] = $portfolio >= 1 ? round(log($portfolio), 2) : 0;
    $stocks[] = round(5 + $market[$start], 2);
}
(new LineChart(
    title: 'Best times to retire early (30 years) vs stock market (made-up data)',
    xTitle: 'Retirement date',
    yTitle: 'Money left after 30 years (log)',
    legends: ['Money left after 30 years', 'US stocks'],
    xLabels: $times,
    series: [$left, $stocks],
    options: new LineChartOptions(
        numberFormat: new NumberFormat(decimals: 1),
        timeAxis: new TimeAxis(tooltipFormat: 'M Y', timeZone: 'UTC'),
        secondAxis: new SecondAxis(series: [1], title: 'Stock market value (log)', beginAtZero: false),
    ),
))->save("$out/second-axis.svg");

// 9. Words next to the points. Prices are approximate.
$events = [
    ['2021-07-01', 36000, 'Recovery'],
    ['2021-11-10', 69000, 'All-time high'],
    ['2022-01-24', 33000, null],
    ['2022-05-09', 34000, 'TerraUSD collapse begins'],
    ['2022-06-12', 22500, 'Celsius halts withdrawals'],
    ['2022-11-11', 16500, 'FTX bankruptcy'],
    ['2022-12-31', 16500, null],
];
(new LineChart(
    title: "Bitcoin's Third Bubble",
    xTitle: 'Time',
    yTitle: 'BTC price',
    legends: ['BTC price'],
    xLabels: array_map(static fn (array $e): int => (int) strtotime($e[0] . ' UTC'), $events),
    series: [array_column($events, 1)],
    options: new LineChartOptions(
        numberFormat: new NumberFormat(decimals: 0, thousandsSeparator: "'", prefix: '$'),
        timeAxis: new TimeAxis(timeZone: 'UTC'),
        annotations: array_column($events, 2),
    ),
))->save("$out/annotations.svg");

// 10. Many series that go in order: a gradient instead of the 8 default colors. The data is made up.
$years = range(0, 30);
$legends = $allocations = [];
for ($percent = 0; $percent <= 100; $percent += 10) {
    $legends[] = $percent === 0 ? '100% US Bonds' : "$percent% US Stocks";
    $yearly = 1.02 + 0.05 * $percent / 100;
    $allocations[] = array_map(
        static fn (int $y): float => round(1000 * $yearly ** $y * (1 + 0.0012 * $percent * sin($y / 2.3) * min(1, $y / 5))),
        $years,
    );
}
(new LineChart(
    title: 'Growth of $1000 by allocation (made-up data)',
    xTitle: 'Years',
    yTitle: 'Portfolio value',
    legends: $legends,
    xLabels: $years,
    series: $allocations,
    options: new LineChartOptions(
        numberFormat: new NumberFormat(decimals: 0, thousandsSeparator: "'", prefix: '$'),
        gradient: true,
    ),
))->save("$out/gradient.svg");

// 11. Bars: one group per scenario, one bar per broker. The fees are made up.
(new BarChart(
    title: 'Yearly fees of two brokers (made-up data)',
    xTitle: 'Portfolio and monthly investment',
    yTitle: 'Fees per year (CHF)',
    legends: ['Broker A', 'Broker B'],
    xLabels: [
        "CHF 1'000, 100 per month",
        "CHF 10'000, 500 per month",
        "CHF 50'000, 1'000 per month",
        "CHF 100'000, 2'000 per month",
        "CHF 250'000, 3'000 per month",
    ],
    series: [[24, 48, 122, 236, 498], [31, 42, 65, 94, 151]],
    options: new BarChartOptions(numberFormat: new NumberFormat(thousandsSeparator: "'")),
))->save("$out/bar-fees.svg");

// 12. Bars with negative values, in dark mode.
(new BarChart(
    title: 'Yearly returns (made-up data)',
    xTitle: '',
    yTitle: 'Return',
    legends: ['World stocks', 'Swiss bonds'],
    xLabels: range(2018, 2024),
    series: [[-8.2, 26.6, 16.3, 21.8, -18.1, 22.2, 17.5], [0.1, 3.0, 0.9, -1.8, -12.1, 7.4, 5.4]],
    options: new BarChartOptions(
        numberFormat: new NumberFormat(decimals: 1, suffix: '%'),
        colorScheme: ColorScheme::Dark,
    ),
))->save("$out/bar-returns.svg");

// 13. A highlighted withdrawal rate. The data is made up.
$rates = array_map(static fn (int $i): string => number_format(3 + $i * 0.25, 2) . '%', range(0, 12));
$success = static fn (float $middle, float $speed): array => array_map(
    static fn (string $rate): float => round(100 / (1 + exp(((float) $rate - $middle) * $speed)), 1),
    $rates,
);
(new LineChart(
    title: 'Success rate by withdrawal rate, over 30 years (made-up data)',
    xTitle: 'Withdrawal rate',
    yTitle: 'Success rate',
    legends: ['100% stocks', '60% stocks', '20% stocks'],
    xLabels: $rates,
    series: [$success(5.6, 1.9), $success(5.1, 2.3), $success(4.3, 2.6)],
    options: new LineChartOptions(
        numberFormat: new NumberFormat(decimals: 1, suffix: '%'),
        highlightX: 4,
    ),
))->save("$out/highlight-x.svg");

// 14. Which way is better, beside a legend of several rows. The data is made up.
$fees = [];
foreach (range(0, 8) as $s) {
    $fees[] = array_map(static fn (int $i): int => (int) round(40 + 12 * $s + $i * (10 + 7 * $s)), range(0, 9));
}
(new LineChart(
    title: 'Yearly fees by portfolio size (made-up data)',
    xTitle: 'Portfolio (CHF)',
    yTitle: 'Fees per year (CHF)',
    legends: array_map(static fn (string $letter): string => "Online broker $letter", range('A', 'I')),
    xLabels: array_map(static fn (int $i): string => $i . "0'000", range(1, 10)),
    series: $fees,
    options: new LineChartOptions(gradient: true, better: Better::Lower),
))->save("$out/better.svg");

echo "Wrote graphs to $out\n";
