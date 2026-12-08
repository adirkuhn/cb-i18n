<?php

namespace CbI18n\Integrations;

use CbI18n\Infrastructure\TranslationRepository;
use CbI18n\LanguageRegistry;
use CbI18n\SearchResultsLocalizer;
use CbI18n\UrlLanguage;

/**
 * FiboSearch Pro:
 * - index: translated product names are added to each product's searchable
 *   row, so "kaasbroodjes" finds the pão de queijo mix in any language;
 * - dropdown: the fast endpoint (SHORTINIT, plugins not loaded) loads
 *   wp-content/fibosearch.php, which calls fastEndpoint() to show
 *   translated names and language-prefixed links.
 */
final class FiboSearch
{
    public function __construct(private readonly LanguageRegistry $registry, private readonly TranslationRepository $repository)
    {
    }

    public function registerIndexer(): void
    {
        add_filter('dgwt/wcas/indexer/items_row', [$this, 'addTranslationsToRow']);
    }

    public function addTranslationsToRow(mixed $row): mixed
    {
        if (!is_array($row) || empty($row['ID'])) {
            return $row;
        }
        $names = [];
        foreach ($this->registry->extra() as $language) {
            $name = $this->repository->value('product', (int) $row['ID'], 'name', $language->code);
            if ($name !== null) {
                $names[] = $name;
            }
        }
        if ($names !== []) {
            $row['cb_i18n_names'] = implode(' | ', $names);
        }

        return $row;
    }

    /** Called from wp-content/fibosearch.php inside FiboSearch's SHORTINIT endpoint. */
    public static function fastEndpoint(): void
    {
        global $wpdb;
        $registry = LanguageRegistry::fromArray((array) get_option('cb_i18n_languages', []));
        $home = (string) get_option('home');
        $urls = new UrlLanguage($home);
        $refererPath = (string) parse_url((string) ($_SERVER['HTTP_REFERER'] ?? ''), PHP_URL_PATH);
        // Only admins can open pages of a hidden language, so a /xx/ referer is enough here.
        [$lang] = $urls->detect($refererPath === '' ? '/' : $refererPath, $registry->routableCodes(true));
        if ($lang === null) {
            return;
        }

        $repository = new TranslationRepository($wpdb);
        $lookup = static function (string $type) use ($repository, $lang): \Closure {
            return static function (array $ids) use ($repository, $lang, $type): array {
                $repository->prime($type, $ids, $lang);
                $names = [];
                foreach ($ids as $id) {
                    $name = $repository->value($type, $id, 'name', $lang);
                    if ($name !== null) {
                        $names[$id] = $name;
                    }
                }

                return $names;
            };
        };
        $localizer = new SearchResultsLocalizer($urls, $lang);
        add_filter('dgwt/wcas/tnt/search_results/output', static fn($output) => is_array($output) ? $localizer->localize($output, $lookup('product'), $lookup('product_cat')) : $output);
    }
}
