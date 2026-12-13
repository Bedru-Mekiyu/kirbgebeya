<?php

namespace App\Services;

/**
 * Decides where each home page promo banner goes, so that banners are spread between product
 * sections and a banner advertising a category sits directly above that category's row.
 */
class HomeBannerLayout
{
    /** Slot used when the page has no product section at all. */
    public const TOP = '_top';

    /**
     * @param array $rows         [['label' => string, 'items' => [['src' => , 'link' => ], ...]], ...]
     * @param array $sections     keys of what actually renders, in page order; a category row is "category:{id}"
     * @param array $categoryRows [categoryId => slug] of the category rows that render
     * @return array ['after' => [sectionKey => rows], 'categories' => [categoryId => items above that row]]
     */
    public static function plan(array $rows, array $sections, array $categoryRows): array
    {
        $categories = [];
        $general = [];

        foreach ($rows as $row) {
            $rest = [];
            foreach ($row['items'] as $item) {
                $categoryId = self::matchCategory($item['link'] ?? '', $categoryRows);
                if ($categoryId === null) {
                    $rest[] = $item;
                } else {
                    $categories[$categoryId][] = $item;
                }
            }
            if ($rest) {
                $general[] = ['label' => $row['label'], 'items' => $rest];
            }
        }

        // The gap below a section is taken when the category row that follows carries its own banner.
        $sections = array_values($sections);
        $gaps = [];
        foreach ($sections as $position => $key) {
            $next = $sections[$position + 1] ?? '';
            $taken = str_starts_with($next, 'category:') && isset($categories[substr($next, 9)]);
            if (!$taken) {
                $gaps[] = $key;
            }
        }
        // Not enough room between and below the sections: use the top of the page too.
        if (count($general) > count($gaps) && !isset($categories[substr($sections[0] ?? '', 9)])) {
            array_unshift($gaps, self::TOP);
        }

        $after = [];
        foreach ($general as $index => $row) {
            $after[$gaps[min($index, max(count($gaps) - 1, 0))] ?? self::TOP][] = $row;
        }

        return ['after' => $after, 'categories' => $categories];
    }

    /** Category slug a link points at, or null when it is not a category link. */
    public static function categorySlug(string $link): ?string
    {
        $path = (string) parse_url($link, PHP_URL_PATH);

        return preg_match('#/category/([^/]+)/?$#', $path, $match) ? rawurldecode($match[1]) : null;
    }

    private static function matchCategory(string $link, array $categoryRows): int|string|null
    {
        $slug = self::categorySlug($link);
        if ($slug === null) {
            return null;
        }
        foreach ($categoryRows as $categoryId => $rowSlug) {
            if (strcasecmp($slug, (string) $rowSlug) === 0) {
                return $categoryId;
            }
        }

        return null;
    }
}
