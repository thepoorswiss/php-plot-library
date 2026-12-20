<?php

declare(strict_types=1);

namespace PoorSwiss\Charts;

/**
 * Colors of one graph mode. The eight series colors are a colorblind-checked
 * palette and are used in this fixed order.
 */
final readonly class Theme
{
    public const array LIGHT_SERIES = [
        '#257de0', // blue
        '#f47230', // orange
        '#00b894', // aqua
        '#f2a600', // yellow
        '#ee7fac', // magenta
        '#008a17', // green
        '#6a4ce2', // violet
        '#ec4647', // red
    ];

    public const array DARK_SERIES = [
        '#338ced',
        '#e76624',
        '#00a888',
        '#d28e05',
        '#e24d8b',
        '#0aac23',
        '#9887ef',
        '#eb6263',
    ];

    /**
     * @param list<string> $series
     */
    public function __construct(
        public string $surface,
        public string $textPrimary,
        public string $textSecondary,
        public string $grid,
        public string $baseline,
        public string $tooltipBorder,
        public array $series,
        public string $titles = '#115583',
    ) {
    }

    public const string LIGHT_TITLES = '#115583';
    public const string DARK_TITLES = '#7cb8e4';

    /** @param list<string>|null $series */
    public static function light(?array $series = null, ?string $titles = null): self
    {
        return new self(
            surface: '#ffffff',
            textPrimary: '#191919',
            textSecondary: '#666666',
            grid: '#e9e9e9',
            baseline: '#bdbdbd',
            tooltipBorder: '#dddddd',
            series: $series ?? self::LIGHT_SERIES,
            titles: $titles ?? self::LIGHT_TITLES,
        );
    }

    /** @param list<string>|null $series */
    public static function dark(?array $series = null, ?string $titles = null): self
    {
        return new self(
            surface: '#191919',
            textPrimary: '#efefef',
            textSecondary: '#9c9c9c',
            grid: '#2e2e2e',
            baseline: '#5a5a5a',
            tooltipBorder: '#3a3a3a',
            series: $series ?? self::DARK_SERIES,
            titles: $titles ?? self::DARK_TITLES,
        );
    }
}
