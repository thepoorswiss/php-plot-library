<?php

declare(strict_types=1);

namespace PoorSwiss\Charts;

/** Which way is good on a graph, for the small "Lower is better" label. */
enum Better: string
{
    case Lower = 'lower';
    case Higher = 'higher';

    /** Built-in words, by language: lower, then higher. Add a line here for another language. */
    private const array WORDS = [
        'en' => ['Lower is better', 'Higher is better'],
        'fr' => ["Plus c'est bas, mieux c'est", "Plus c'est haut, mieux c'est"],
        'de' => ['Niedriger ist besser', 'Höher ist besser'],
        'it' => ['Più basso è meglio', 'Più alto è meglio'],
    ];

    /** @param string $language Language code or locale, such as 'fr', 'fr_FR' or 'de-CH'. */
    public function text(string $language = 'en'): string
    {
        $code = strtolower((string) strtok($language, '_-'));
        $words = self::WORDS[$code] ?? throw new \InvalidArgumentException(sprintf(
            'No built-in text for the language "%s", only for %s. Pass betterText for other languages.',
            $language,
            implode(', ', array_keys(self::WORDS)),
        ));

        return $words[$this === self::Lower ? 0 : 1];
    }
}
