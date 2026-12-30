<?php

declare(strict_types=1);

namespace PoorSwiss\Charts;

/**
 * Optional settings for a bar graph. The ones it shares with LineChartOptions
 * have the same names, meanings and defaults.
 */
final readonly class BarChartOptions
{
    /**
     * The settings that all graphs share, checked by LineChartOptions.
     *
     * @internal
     */
    public LineChartOptions $shared;

    /**
     * @param int $width Width of the SVG viewBox in px. The SVG scales to its container.
     * @param int $height Height of the SVG viewBox in px.
     * @param ColorScheme $colorScheme Light, Dark, or Auto (follows the visitor's system).
     * @param NumberFormat|null $numberFormat How values are written (decimals, separators, CHF prefix, % suffix...).
     *                                        Tooltips and value labels show exact values unless it sets decimals.
     * @param (\Closure(float): string)|null $formatter Full control over value text. Overrides $numberFormat everywhere.
     * @param float|null $yMin Force the bottom of the Y axis. By default bars start at 0, so that their lengths compare fairly.
     * @param float|null $yMax Force the top of the Y axis. Bars that go past it are cut there.
     * @param bool|null $valueLabels Write each value at the end of its bar. null: only when all of them fit.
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
     *                               the plot, behind the bars. Default: The Poor Swiss logo. null: no watermark.
     * @param float $watermarkOpacity Opacity of the watermark, from 0 (invisible) to 1.
     * @param float|null $highlightY Draw a stronger horizontal line at this Y value, over the bars. The Y axis stretches
     *                               to include it, unless $yMin or $yMax leaves it out: then it is not drawn. null: no line.
     * @param WatermarkCorner|null $watermarkCorner Corner of the plot for the watermark. null: the first corner that no
     *                                              bar reaches, or the bottom right one when there is none.
     * @param bool $gradient Color the series along a gradient, from the first series to the last. $colors and
     *                       $darkColors, when given, are then the colors that the gradient goes through (2 or more).
     * @param bool $phoneVersion Add a second drawing for phones to the file: a square with larger text. The file shows it
     *                           when its frame is about square. For <iframe> and <object>, see the README.
     * @param Better|null $better Say at the top right, with an arrow, whether lower or higher values are better. null: say nothing.
     * @param string $language Language of that text: 'en', 'fr', 'de' or 'it'. Locales such as 'fr_FR' work too.
     * @param string|null $betterText Your own words for it, in any language. null or '': the built-in text in $language.
     */
    public function __construct(
        int $width = 1024,
        int $height = 512,
        ColorScheme $colorScheme = ColorScheme::Light,
        ?NumberFormat $numberFormat = null,
        ?\Closure $formatter = null,
        ?float $yMin = null,
        ?float $yMax = null,
        public ?bool $valueLabels = null,
        bool $interactive = true,
        ?array $colors = null,
        ?array $darkColors = null,
        string $titleColor = Theme::LIGHT_TITLES,
        string $darkTitleColor = Theme::DARK_TITLES,
        string $fontFamily = LineChartOptions::DEFAULT_FONT_FAMILY,
        bool $background = true,
        ?string $description = null,
        ?string $id = null,
        ?string $watermark = LineChartOptions::DEFAULT_WATERMARK,
        float $watermarkOpacity = LineChartOptions::DEFAULT_WATERMARK_OPACITY,
        ?float $highlightY = null,
        ?WatermarkCorner $watermarkCorner = null,
        bool $gradient = false,
        bool $phoneVersion = false,
        ?Better $better = null,
        string $language = 'en',
        ?string $betterText = null,
    ) {
        $this->shared = new LineChartOptions(
            width: $width,
            height: $height,
            colorScheme: $colorScheme,
            numberFormat: $numberFormat,
            formatter: $formatter,
            yMin: $yMin,
            yMax: $yMax,
            interactive: $interactive,
            colors: $colors,
            darkColors: $darkColors,
            titleColor: $titleColor,
            darkTitleColor: $darkTitleColor,
            fontFamily: $fontFamily,
            background: $background,
            description: $description,
            id: $id,
            watermark: $watermark,
            watermarkOpacity: $watermarkOpacity,
            highlightY: $highlightY,
            watermarkCorner: $watermarkCorner,
            gradient: $gradient,
            phoneVersion: $phoneVersion,
            better: $better,
            language: $language,
            betterText: $betterText,
        );
    }
}
