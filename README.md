# PoorSwiss Charts: modern SVG line and bar graphs for PHP

![Example line graph](examples/previews/retirement-income.png)

No dependencies (only `mbstring`, which WordPress already needs). Tested on PHP 8.4 and 8.3.

## Install

Copy this folder into your theme or plugin, then:

```php
require_once __DIR__ . '/php-line-graph/autoload.php';
```

(or add it to Composer: the `PoorSwiss\Charts\` namespace maps to `src/`.)

## Basic use

```php
use PoorSwiss\Charts\LineChart;

$chart = new LineChart(
    title:   'Yearly income in retirement',
    xTitle:  'Age',
    yTitle:  'Income per year',
    legends: ['AVS', 'LPP'],
    xLabels: [65, 66, 67, 68],
    series:  [
        [29400, 29700, 30000, 30300], // AVS
        [24000, 24000, 24000, 24000], // LPP
    ],
);

$chart->save('/path/to/wp-content/uploads/graphs/income.svg'); // creates folders, atomic write
$svg = $chart->render();                                     // or get the SVG as a string
```

Rules:

- One legend per series, and each series has exactly one value per x label. Extra values at the end are dropped with a PHP warning (`E_USER_WARNING`).
- A series with too few values also gives a warning. Labels that no series has a value for are dropped. If another series does have a value there, the label stays and the short series repeats its last value, so fix the data: that point is not real. Pass `null` for a value you don't have.
- Series past the last legend are dropped with the same kind of warning, also from the second axis. Legends past the last series are dropped the same way. No legends at all is an error.
- Values can be ints, floats or numeric strings (`"1234.5"`), so shortcode data can be passed as is.
- `null` or `''` leaves a gap in the line (it is not drawn as zero).
- Bad input throws `InvalidArgumentException` with a message saying what is wrong; a failed write throws `RuntimeException`.

## Bar graphs

`BarChart` takes the same input as `LineChart` and draws one group of bars per x label, with one bar per series:

```php
use PoorSwiss\Charts\{BarChart, BarChartOptions, NumberFormat};

$chart = new BarChart(
    title:   'Yearly fees of two brokers',
    xTitle:  'Portfolio',
    yTitle:  'Fees per year (CHF)',
    legends: ['Broker A', 'Broker B'],
    xLabels: ["CHF 10'000", "CHF 50'000", "CHF 100'000"],
    series:  [
        [48, 122, 236], // Broker A
        [42, 65, 94],   // Broker B
    ],
    options: new BarChartOptions(numberFormat: new NumberFormat(thousandsSeparator: "'")), // optional
);

$chart->save('/path/to/wp-content/uploads/graphs/fees.svg');
```

![Bar graph](examples/previews/bar-fees.png)

- Colors, size, fonts, watermark, tooltips, warnings and input rules are the same as for line graphs. `null` or `''` leaves the bar out.
- Bars start at 0, and negative values go down from there. `yMin` can change where they start, but then their lengths no longer compare fairly.
- Each value is written at the end of its bar when all of them fit. Like tooltips, they show exact values unless `decimals` rounds them.
- Long labels under the axis wrap, up to 3 lines. When that is not enough, names are slanted, while numbers such as years are written only every few bars.

`BarChartOptions` has one option of its own:

| Option | Default | What it does |
|---|---|---|
| `valueLabels` | null | Write each value at the end of its bar. null: only when all of them fit. true: always, even if they overlap. false: never. |

It also takes these [options](#options), with the same defaults: `width`, `height`, `numberFormat`, `formatter`, `yMin`, `yMax`, `highlightY`, `colorScheme`, `interactive`, `titleColor`, `darkTitleColor`, `colors`, `darkColors`, `gradient`, `fontFamily`, `background`, `description`, `watermark`, `watermarkOpacity`, `watermarkCorner`, `better`, `language`, `betterText`, `phoneVersion` and `id`. The others only make sense for lines.

![Bar graph with negative values](examples/previews/bar-returns.png)

## Time axis

If your x values are dates, pass them as Unix timestamps in seconds and set `timeAxis`:

```php
use PoorSwiss\Charts\{LineChart, LineChartOptions, TimeAxis};

$chart = new LineChart(
    title:   'Share price',
    xTitle:  'Date',
    yTitle:  'Price',
    legends: ['Price'],
    xLabels: [1709251200, 1709510400, 1709596800], // 1, 4 and 5 March 2024
    series:  [[100.25, 101.70, 101.64]],
    options: new LineChartOptions(timeAxis: new TimeAxis(timeZone: 'Europe/Zurich')),
);
```

![Time axis over a month](examples/previews/time-axis-month.png)

- Each point is placed at its real date, so uneven gaps show as they are.
- Labels go on round dates and adapt to the range, from times within a day to centuries. Dates before 1970 (negative timestamps) work.
- Points can be in any order; they are sorted by date along with their values. Using the same timestamp twice throws.
- When points are less than 2 px apart, some get no tooltip, to keep the file small. The line still goes through every point.

| `TimeAxis` setting | Default | What it does |
|---|---|---|
| `timeZone` | PHP's default | Time zone the dates are written in, such as `'Europe/Zurich'`. WordPress sets PHP's default to UTC, so set this if your timestamps are midnight in local time. |
| `tooltipFormat` | `j M Y` | [PHP date format](https://www.php.net/manual/en/datetime.format.php) in tooltips, for example `'d.m.Y'`. By default, the time is added when several points fall on the same day. |
| `axisFormat` | automatic | PHP date format of the labels under the axis. |

![Time axis over a century](examples/previews/time-axis-century.png)

## Second Y axis

When two series have very different scales, give one of them its own axis on the right:

```php
use PoorSwiss\Charts\{LineChart, LineChartOptions, SecondAxis};

$chart = new LineChart(
    title:   'Best times to retire early (30 years) vs stock market',
    xTitle:  'Retirement date',
    yTitle:  'Money left after 30 years',        // left axis
    legends: ['Money left', 'US stocks'],
    xLabels: $dates,
    series:  [$moneyLeft, $stocks],
    options: new LineChartOptions(
        secondAxis: new SecondAxis(series: [1], title: 'Stock market value'), // 0 is the first series, 1 the second
    ),
);
```

![Two Y axes](examples/previews/second-axis.png)

- A color key next to each axis title shows which lines belong to it.
- Both axes share the same grid lines. When no round step allows that (mostly with a forced `yMin` or `yMax`), the right axis gets small marks at its own values.
- There are no end labels, as the right axis takes their place.
- `beginAtZero`, `yMin`, `yMax` and `highlightY` in `LineChartOptions` only apply to the left axis.
- The height at which the two lines cross means nothing: it depends on the two scales. Compare their shapes instead.

| `SecondAxis` setting | Default | What it does |
|---|---|---|
| `series` | required | Positions of the series on the right axis, such as `[1]` or `[1, 2]`. At least one must stay on the left. |
| `title` | none | Title of the right axis. |
| `numberFormat`, `formatter` | same as left | How its values are written, on the axis and in tooltips. |
| `beginAtZero` | true | The right axis starts at 0. Set false to zoom on the data range. |
| `yMin`, `yMax` | null | Force the range of the right axis. |

## Annotations

Write a few words next to the points that need them:

```php
$chart = new LineChart(
    title:   "Bitcoin's Third Bubble",
    xTitle:  'Time',
    yTitle:  'BTC price',
    legends: ['BTC price'],
    xLabels: $timestamps,
    series:  [$prices],
    options: new LineChartOptions(
        timeAxis: new TimeAxis(timeZone: 'UTC'),
        annotations: ['Recovery', 'All-time high', null, 'TerraUSD collapse begins'], // one per x label
    ),
);
```

![Annotations](examples/previews/annotations.png)

- Give one text per x label, in the same order, with `null` or `''` for the points without any. The list can stop early. You can also give only the ones you need by position: `[1 => 'All-time high']` (0 is the first point).
- Each text goes where it best avoids the lines, the dots and the other texts. When it can't be right next to its point, a thin line ties them together. Long texts wrap.
- With several series, the text goes on the first one that has a value at that point. Where there is none, or when `yMin` or `yMax` cuts the point off, it is not drawn.
- Texts past the last x label are dropped with a [warning](#warnings).
- They always show, also with `<img>`, and are part of the default screen reader text.

## Highlight an x value

Draw a stronger vertical line at one x value, such as a withdrawal rate:

```php
new LineChart(..., options: new LineChartOptions(highlightX: 4)); // or '4%'
```

![Highlighted withdrawal rate](examples/previews/highlight-x.png)

- Give one of the x labels. Numbers match whatever their decimals or `%` sign: `4` finds `4`, `4.0` and `4.00%`.
- A number between two labels works too: `3.8` is drawn between `3.75%` and `4.00%`.
- With `timeAxis`, give a timestamp.
- Its label is always written, in bold, even when the axis only shows some of the labels.
- A value that is not on the axis gives a [warning](#warnings) and no line.
- For a horizontal line, use `highlightY`. Both can be used together.

## Lower or higher is better

Say which way is good, with an arrow at the top right:

```php
new LineChart(..., options: new LineChartOptions(better: Better::Lower)); // or BarChartOptions
```

![Lower is better](examples/previews/better.png)

It is written in English unless you set `language`:

| `language` | `Better::Lower` | `Better::Higher` |
|---|---|---|
| `'en'` | Lower is better | Higher is better |
| `'fr'` | Plus c'est bas, mieux c'est | Plus c'est haut, mieux c'est |
| `'de'` | Niedriger ist besser | Höher ist besser |
| `'it'` | Più basso è meglio | Più alto è meglio |

- Locales work too, so in WordPress you can pass `language: determine_locale()` (`fr_FR`, `de_CH`...).
- For other words or another language, pass them as `betterText: 'Menos es mejor'`. The arrow still comes from `better`. Without `betterText`, a language that is not in the table throws.
- From a shortcode, `Better::tryFrom('lower')` gives the direction (`lower` or `higher`), or null for any other text.
- `language` only changes this text. The titles and legends are yours, and the generated screen reader text stays in English.
- It sits on the first row of the legend, and the legends wrap before they reach it. Without a legend, it goes beside the title. Where there is no room, as on phones, it gets its own row.

## Many series

The default palette has 8 colors, so more than 8 series throw. For series that go in order, such as allocations from 0% to 100% stocks, turn on the gradient. It works with any number of series:

```php
new LineChart(..., options: new LineChartOptions(gradient: true));
```

![Gradient](examples/previews/gradient.png)

- Colors go from yellow for the first series to dark purple for the last. Dark mode uses lighter tones.
- To use your own gradient, also pass the `colors` it goes through (2 or more), for example `colors: ['#9ecae1', '#08306b']`.
- When the tooltip is too tall for the image, it continues in more columns. End labels are left out when there are too many to fit.
- The legend grows with the number of series, so a graph with dozens of them needs a larger `height`.

## Phone version

A wide graph gets tiny text on a phone. With `phoneVersion`, the file also holds a second drawing, a square with larger text:

```php
new LineChart(..., options: new LineChartOptions(phoneVersion: true)); // or BarChartOptions
```

![Phone version](examples/previews/phone-version.png)

The file picks the drawing from the shape of the frame it is shown in: square on phones, wide everywhere else. So the page only has to change that shape:

```html
<figure class="graph-figure">
  <iframe class="graph" loading="lazy" src="/wp-content/uploads/graphs/income.svg" title="Yearly income in retirement"></iframe>
</figure>
```

```css
figure.graph-figure { width: 100%; max-width: 1024px; }
iframe.graph { display: block; width: 100%; aspect-ratio: 2 / 1; border: 0; }
@media (max-width: 600px) {
  iframe.graph { aspect-ratio: 1 / 1 !important; } /* also wins over a ratio set on one iframe */
}
```

- It is made for `<iframe>`, or an `<object>` with a size set in CSS. Don't use it for inline SVG or `<img>`: the file has no size of its own.
- Add the `max-width` rule once your graphs have a phone version: files without one leave empty space in a square.
- When long legends or bar names need more room, the square is drawn larger, so its text is a bit smaller.
- Graphs that are not wider than tall have no phone version.

## Warnings

`$chart->warnings()` lists the problems that did not stop the graph, so you can tie them to the graph they came from:

```php
foreach ($chart->warnings() as $warning) {
    error_log("$path: $warning"); // Series "AVS" has 5 values but there are only 4 x labels. ...
}
```

Each `ChartWarning` has `message`, `seriesIndex`, `legend`, `valueCount` and `labelCount`. `legend` is null when a series was dropped because it has no legend. When a legend was dropped because it has no series, `legend` is its name, `seriesIndex` its position and `valueCount` is 0. Both `seriesIndex` and `legend` are null when the problem is in the annotations; `valueCount` is then the number of annotations. They are also null, with a `valueCount` of 0, when `highlightX` is not on the axis. The list is empty when all is well. The same messages are also raised as PHP warnings; write `@new LineChart(...)` to only get the list.

## Options

For line graphs, pass a `LineChartOptions` with only what you want to change:

```php
use PoorSwiss\Charts\{LineChartOptions, NumberFormat, ColorScheme, EndLabels};

new LineChart(..., options: new LineChartOptions(
    numberFormat: new NumberFormat(decimals: 0, thousandsSeparator: "'", prefix: 'CHF '),
    smooth: true,
));
```

| Option | Default | What it does |
|---|---|---|
| `width`, `height` | 1024, 512 | Size of the viewBox. The SVG scales down to its container. |
| `numberFormat` | `new NumberFormat()` | `decimals`, `thousandsSeparator`, `decimalPoint`, `prefix`, `suffix`, `trimZeros`, `compactAxis` (axis shows 250k / 1.5M). Without `decimals`, tooltips show the exact values and end labels are rounded to whole numbers; setting it rounds both. With `trimZeros: true`, values rounded to `decimals` drop their extra zeros there: 1 and 2.5 instead of 1.00 and 2.50. |
| `formatter` | null | `fn(float $v): string` for full control of value text. Overrides `numberFormat`. |
| `beginAtZero` | true | Y axis starts at 0 (set false to zoom on the data range). |
| `yMin`, `yMax` | null | Force the Y axis range, for example `yMin: 50` to start the axis at 50 instead of 0. Either one can be set alone, and `yMin` overrides `beginAtZero`. |
| `highlightY` | null | Draws a stronger horizontal line at the Y value you choose, with its label in bold. For example, `highlightY: 0` shows where returns turn negative. The axis stretches to include it, unless `yMin` or `yMax` leaves it out. |
| `highlightX` | null | Draws a stronger vertical line at the x value you choose, with its label in bold. For example, `highlightX: 4` marks the 4% withdrawal rate. See [Highlight an x value](#highlight-an-x-value). |
| `smooth` | false | Smooth curves that never overshoot the data. |
| `area` | false | Light wash under each line. |
| `showPoints` | null | Dots on every point. null: only with 24 points or fewer. |
| `endLabels` | `EndLabels::Value` | Text at the end of each line: `None`, `Value`, `Name`, `NameAndValue`. Labels are spread apart so they never overlap. |
| `colorScheme` | `ColorScheme::Light` | `Light`, `Dark`, or `Auto` (follows the visitor's system dark mode). |
| `interactive` | true | Hover tooltips with all exact values for that x, unless `decimals` rounds them (pure CSS, no JavaScript). |
| `titleColor`, `darkTitleColor` | `#115583`, `#7cb8e4` | Color of the title, X title and Y title (hex), in light and dark mode. |
| `colors`, `darkColors` | built-in palette | Your own series colors (hex), in order. The built-in 8 colors are colorblind-checked. |
| `gradient` | false | Color the series along a gradient, for any number of series. See [Many series](#many-series). |
| `fontFamily` | system font stack | Use `'inherit'` to take your theme's font when the SVG is inlined. |
| `background` | true | false for a transparent background. |
| `description` | generated | Screen reader text. By default it describes each series' start and end values. |
| `watermark` | The Poor Swiss logo | Path to an `.svg`, `.png`, `.jpg` or `.webp` drawn faintly in a corner of the plot, behind the lines. It is embedded in the file, so it also shows with `<img>`. `null` for none. |
| `watermarkOpacity` | 0.18 | Opacity of the watermark, from 0 to 1. |
| `watermarkCorner` | null | Corner of the plot for the watermark: `WatermarkCorner::TopLeft`, `TopRight`, `BottomLeft` or `BottomRight`. null: the first corner that no line crosses (tried in the order bottom right, bottom left, top right, top left), or bottom right when there is none. From a shortcode, `WatermarkCorner::tryFrom('top_left')` gives the corner, or null for any other text. |
| `better` | null | `Better::Lower` or `Better::Higher` writes "Lower is better" or "Higher is better" at the top right. See [Lower or higher is better](#lower-or-higher-is-better). |
| `language` | `'en'` | Language of that text: `en`, `fr`, `de` or `it`, or a locale such as `fr_FR`. |
| `betterText` | null | Your own words for it. |
| `secondAxis` | null | Draw some series on their own Y axis, on the right. See [Second Y axis](#second-y-axis). |
| `annotations` | null | Words to write next to the points. See [Annotations](#annotations). |
| `phoneVersion` | false | Add a drawing for phones to the file. See [Phone version](#phone-version). |
| `timeAxis` | null | Treat `xLabels` as timestamps. See [Time axis](#time-axis). |
| `id` | derived from the drawing | Element id prefix. Graphs that look different get different ids, so they can share a page. Stable between runs, so files only change when the graph does. |

## Showing it in WordPress

- **Inline (recommended):** `echo file_get_contents($path);` or `echo $chart->render();` in your shortcode. Tooltips work, and `fontFamily: 'inherit'` picks up your theme font. Each graph's styles are scoped to its own id, so several graphs on one page don't clash.
- **`<img src="...svg">`:** simplest and cacheable, but browsers disable hover inside images, so there are no tooltips. The graph itself looks the same.
- **`<object data="...svg" type="image/svg+xml">`:** cacheable and tooltips work.

## Tests and examples

```sh
php tests/run.php        # 338 checks, no PHPUnit needed
php examples/demo.php    # writes 14 sample graphs to examples/output/
```
