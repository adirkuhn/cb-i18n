<?php

namespace CbI18n;

/**
 * Localizes FiboSearch dropdown results: translated product and category
 * names (when they exist) and language-prefixed links.
 */
final class SearchResultsLocalizer
{
    public function __construct(private readonly UrlLanguage $urls, private readonly string $lang)
    {
    }

    /**
     * @param callable(list<int>): array<int,string> $productNames id => translated name
     * @param callable(list<int>): array<int,string> $termNames    id => translated name
     */
    public function localize(array $output, callable $productNames, callable $termNames): array
    {
        if (!isset($output['suggestions']) || !is_array($output['suggestions'])) {
            return $output;
        }
        $suggestions = $output['suggestions'];

        $productIds = [];
        $termIds = [];
        foreach ($suggestions as $s) {
            if (($s['type'] ?? '') === 'product' && !empty($s['post_id'])) {
                $productIds[] = (int) $s['post_id'];
            } elseif (($s['type'] ?? '') === 'taxonomy' && ($s['taxonomy'] ?? '') === 'product_cat' && !empty($s['term_id'])) {
                $termIds[] = (int) $s['term_id'];
            }
        }
        $products = $productIds === [] ? [] : $productNames($productIds);
        $terms = $termIds === [] ? [] : $termNames($termIds);

        foreach ($suggestions as &$s) {
            if (!is_array($s)) {
                continue;
            }
            $type = $s['type'] ?? '';
            if ($type === 'product' && isset($products[(int) ($s['post_id'] ?? 0)])) {
                $s['value'] = $products[(int) $s['post_id']];
            } elseif ($type === 'taxonomy' && isset($terms[(int) ($s['term_id'] ?? 0)])) {
                $s['value'] = $terms[(int) $s['term_id']];
            }
            if (isset($s['url']) && is_string($s['url'])) {
                $s['url'] = $this->urls->localize($s['url'], $this->lang);
            }
        }
        $output['suggestions'] = $suggestions;

        return $output;
    }
}
