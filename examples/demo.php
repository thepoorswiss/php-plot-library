<?php

declare(strict_types=1);

require __DIR__ . '/../autoload.php';

use PoorSwiss\Charts\ColorScheme;
use PoorSwiss\Charts\EndLabels;
use PoorSwiss\Charts\LineChart;
use PoorSwiss\Charts\LineChartOptions;
use PoorSwiss\Charts\NumberFormat;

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

echo "Wrote graphs to $out\n";
