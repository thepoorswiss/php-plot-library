<?php

declare(strict_types=1);

namespace PoorSwiss\Charts;

/**
 * Optional settings for a line graph. Every setting has a sensible default,
 * so pass only what you want to change (named arguments).
 */
final readonly class LineChartOptions
{
    /** The Poor Swiss logo, shipped with the library. */
    public const string DEFAULT_WATERMARK = __DIR__ . '/../assets/logo.svg';
    public const float DEFAULT_WATERMARK_OPACITY = 0.18;
    public const string DEFAULT_FONT_FAMILY = 'system-ui, -apple-system, "Segoe UI", Roboto, "Helvetica Neue", Arial, sans-serif';

    public NumberFormat $numberFormat;

    /**
     * @param int $width Width of the SVG viewBox in px. The SVG scales to its container.
     * @param int $height Height of the SVG viewBox in px.
     * @param ColorScheme $colorScheme Light, Dark, or Auto (follows the visitor's system).
     * @param NumberFormat|null $numberFormat How values are written (decimals, separators, CHF prefix, % suffix...). Tooltips show exact values unless it sets decimals.
     * @param (\Closure(float): string)|null $formatter Full control over value text. Overrides $numberFormat everywhere.
     * @param bool $beginAtZero Start the Y axis at 0 when all values are positive (and end at 0 when all are negative).
     * @param float|null $yMin Force the bottom of the Y axis (overrides $beginAtZero). Labeled when a round step reaches it.
     * @param float|null $yMax Force the top of the Y axis.
     * @param bool|null $showPoints Draw a dot on every data point. null: only when there are 24 points or fewer.
     * @param bool $smooth Draw smooth curves (they never overshoot the data).
     * @param bool $area Add a light wash under each line.
     * @param EndLabels $endLabels What to write at the right end of each line.
     * @param bool $interactive Add hover tooltips (work when the SVG is inlined in the page or loaded with <object>).
     * @param list<string>|null $colors Series colors for light mode (hex), in order. Default: built-in palette.
     * @param list<string>|null $darkColors Series colors for dark mode (hex), in order.
     * @param string $titleColor Color (hex) of the title, X title and Y title in light mode.
     * @param string $darkTitleColor Color (hex) of the title, X title and Y title in dark mode.
     * @param string $fontFamily CSS font stack. Use "inherit" to take the page's font when inlined.
     * @param bool $background Paint the surface color behind the graph (false: transparent).
     * @param string|null $description Text for screen readers. Default: generated from the data.
     * @param string|null $id Element id prefix. Default: derived from the drawing, stable between runs.
     * @param string|null $watermark Path to an SVG, PNG, JPEG or WebP image drawn faintly in a corner of
     *                               the plot, behind the lines. Default: The Poor Swiss logo. null: no watermark.
     * @param float $watermarkOpacity Opacity of the watermark, from 0 (invisible) to 1.
     * @param TimeAxis|null $timeAxis Treat xLabels as Unix timestamps in seconds and place each point at its date.
     *                                null: xLabels are plain labels, drawn at equal distances.
     * @param float|null $highlightY Draw a stronger horizontal line at this Y value, for example 0 to show where
     *                               returns turn negative. The Y axis stretches to include it, unless $yMin or
     *                               $yMax leaves it out: then it is not drawn. null: no line.
     * @param SecondAxis|null $secondAxis Draw some of the series on a second Y axis, on the right. $beginAtZero, $yMin,
     *                                    $yMax and $highlightY then only apply to the left axis, and $endLabels are
     *                                    not drawn: the right axis takes their place. null: one axis for all series.
     * @param WatermarkCorner|null $watermarkCorner Corner of the plot for the watermark. null: the first corner that no
     *                                              line crosses, or the bottom right one when there is none.
     * @param array<int, string|int|float|null>|null $annotations Words to write next to the points, such as 'All-time high':
     *                              one per x label, in the same order, with null or '' for the points without any.
     *                              Or only the ones you need, by position: [1 => 'All-time high']. They go on the
     *                              first series that has a value there. null: none.
     * @param bool $gradient Color the series along a gradient, from the first series to the last. Works with any number
     *                       of series and suits series that go in order, such as 0% to 100% stocks. $colors and
     *                       $darkColors, when given, are then the colors that the gradient goes through (2 or more).
     * @param bool $phoneVersion Add a second drawing for phones to the file: a square with larger text. The file shows it
     *                           when its frame is about square. For <iframe> and <object>, see the README.
     * @param string|int|float|null $highlightX Draw a stronger vertical line at this x value, for example '4%' or 4 for a
     *                              withdrawal rate. It is one of the x labels, or a number between two of them. With
     *                              $timeAxis, a timestamp. Not on the axis: a warning, and no line. null or '': no line.
     * @param Better|null $better Say at the top right, with an arrow, whether lower or higher values are better. null: say nothing.
     * @param string $language Language of that text: 'en', 'fr', 'de' or 'it'. Locales such as 'fr_FR' work too.
     * @param string|null $betterText Your own words for it, in any language. null or '': the built-in text in $language.
     */
    public function __construct(
        public int $width = 1024,
        public int $height = 512,
        public ColorScheme $colorScheme = ColorScheme::Light,
        ?NumberFormat $numberFormat = null,
        public ?\Closure $formatter = null,
        public bool $beginAtZero = true,
        public ?float $yMin = null,
        public ?float $yMax = null,
        public ?bool $showPoints = null,
        public bool $smooth = false,
        public bool $area = false,
        public EndLabels $endLabels = EndLabels::Value,
        public bool $interactive = true,
        public ?array $colors = null,
        public ?array $darkColors = null,
        public string $titleColor = Theme::LIGHT_TITLES,
        public string $darkTitleColor = Theme::DARK_TITLES,
        public string $fontFamily = self::DEFAULT_FONT_FAMILY,
        public bool $background = true,
        public ?string $description = null,
        public ?string $id = null,
        public ?string $watermark = self::DEFAULT_WATERMARK,
        public float $watermarkOpacity = self::DEFAULT_WATERMARK_OPACITY,
        public ?TimeAxis $timeAxis = null,
        public ?float $highlightY = null,
        public ?SecondAxis $secondAxis = null,
        public ?WatermarkCorner $watermarkCorner = null,
        public ?array $annotations = null,
        public bool $gradient = false,
        public bool $phoneVersion = false,
        public string|int|float|null $highlightX = null,
        public ?Better $better = null,
        public string $language = 'en',
        public ?string $betterText = null,
    ) {
        $this->numberFormat = $numberFormat ?? new NumberFormat();

        if ($width < 240 || $width > 10000) {
            throw new \InvalidArgumentException('width must be between 240 and 10000.');
        }
        if ($height < 160 || $height > 10000) {
            throw new \InvalidArgumentException('height must be between 160 and 10000.');
        }
        if (($yMin !== null && !is_finite($yMin)) || ($yMax !== null && !is_finite($yMax))) {
            throw new \InvalidArgumentException('yMin and yMax must be finite numbers.');
        }
        if ($yMin !== null && $yMax !== null && $yMin >= $yMax) {
            throw new \InvalidArgumentException('yMin must be smaller than yMax.');
        }
        if ($highlightY !== null && !is_finite($highlightY)) {
            throw new \InvalidArgumentException('highlightY must be a finite number.');
        }
        if (is_float($highlightX) && !is_finite($highlightX)) {
            throw new \InvalidArgumentException('highlightX must be a finite number or an x label.');
        }
        foreach ([$colors, $darkColors, [$titleColor, $darkTitleColor]] as $list) {
            foreach ($list ?? [] as $color) {
                if (!is_string($color) || preg_match('/^#(?:[0-9a-fA-F]{3}|[0-9a-fA-F]{6})$/', $color) !== 1) {
                    throw new \InvalidArgumentException('Colors must be hex strings like #257de0.');
                }
            }
        }
        if ($gradient && (($colors !== null && count($colors) < 2) || ($darkColors !== null && count($darkColors) < 2))) {
            throw new \InvalidArgumentException('A gradient needs at least 2 colors.');
        }
        if ($id !== null && preg_match('/^[A-Za-z][A-Za-z0-9_-]*$/', $id) !== 1) {
            throw new \InvalidArgumentException('id must start with a letter and contain only letters, digits, - and _.');
        }
        if ($watermark !== null && !is_readable($watermark)) {
            throw new \InvalidArgumentException(sprintf('Cannot read the watermark "%s".', $watermark));
        }
        if ($watermarkOpacity < 0 || $watermarkOpacity > 1) {
            throw new \InvalidArgumentException('watermarkOpacity must be between 0 and 1.');
        }
        foreach ($annotations ?? [] as $i => $annotation) {
            if (!is_int($i) || $i < 0) {
                throw new \InvalidArgumentException('Annotations take point positions: 0 for the first point, 1 for the second...');
            }
            if ($annotation !== null && !is_string($annotation) && !is_int($annotation) && !is_float($annotation)) {
                throw new \InvalidArgumentException(sprintf('Annotation #%d must be a string.', $i));
            }
        }
        $this->betterLabel(); // throws when the language has no built-in text
        if (preg_match('/[<>{};]/', $fontFamily) === 1) {
            throw new \InvalidArgumentException('fontFamily contains invalid characters.');
        }
    }

    /**
     * The words that say which way is better. Null when the graph doesn't say it.
     *
     * @internal
     */
    public function betterLabel(): ?string
    {
        if ($this->better === null) {
            return null;
        }
        $own = trim($this->betterText ?? '');

        return $own !== '' ? $own : $this->better->text($this->language);
    }

    /**
     * The same options for another size of the graph.
     *
     * @internal
     */
    public function resized(int $width, int $height, ?string $id): self
    {
        // Every property has the name of its constructor parameter.
        return new self(...['width' => $width, 'height' => $height, 'id' => $id] + get_object_vars($this));
    }
}
