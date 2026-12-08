<?php

namespace CbI18n\Integrations;

use CbI18n\Infrastructure\TranslationRepository;
use CbI18n\Language;
use CbI18n\LanguageRegistry;
use CbI18n\UrlLanguage;

/**
 * One Yoast sitemap per live language (nl-sitemap.xml), listed in
 * sitemap_index.xml. It holds only pages that really exist in that
 * language: the homepage, pages with a language copy, and products and
 * categories with a translated name.
 */
final class YoastSitemap
{
    public function __construct(
        private readonly LanguageRegistry $registry,
        private readonly TranslationRepository $repository,
        private readonly UrlLanguage $urls,
    ) {
    }

    public function register(): void
    {
        $live = array_values(array_filter($this->registry->extra(), fn(Language $l) => $l->state === Language::LIVE));
        if ($live === []) {
            return;
        }
        add_action('init', function () use ($live): void {
            global $wpseo_sitemaps;
            if (!is_object($wpseo_sitemaps) || !method_exists($wpseo_sitemaps, 'register_sitemap')) {
                return;
            }
            foreach ($live as $language) {
                $wpseo_sitemaps->register_sitemap($language->code, fn() => $this->render($language->code));
            }
        }, 20);
        add_filter('wpseo_sitemap_index', function (mixed $xml) use ($live): string {
            foreach ($live as $language) {
                $links = $this->links($language->code);
                $mod = max(array_merge([''], array_column($links, 'mod')));
                $xml .= "\t<sitemap>\n\t\t<loc>" . esc_url(home_url('/' . $language->code . '-sitemap.xml')) . "</loc>\n"
                    . ($mod !== '' ? "\t\t<lastmod>" . esc_html($mod) . "</lastmod>\n" : '')
                    . "\t</sitemap>\n";
            }

            return (string) $xml;
        });
    }

    public function render(string $lang): void
    {
        global $wpseo_sitemaps;
        $renderer = new \WPSEO_Sitemaps_Renderer();
        $wpseo_sitemaps->set_sitemap($renderer->get_sitemap($this->links($lang), $lang, 1));
    }

    /** @return list<array{loc:string, mod?:string}> */
    public function links(string $lang): array
    {
        $links = [['loc' => $this->urls->localize(home_url('/'), $lang)]];
        $frontPage = (int) get_option('page_on_front');

        foreach ($this->repository->translatedObjects('page', 'copy', $lang) as $id => $updated) {
            if ($id !== $frontPage && $this->indexablePost($id, 'page')) {
                $links[] = $this->link((string) get_permalink($id), $updated, $lang);
            }
        }
        foreach ($this->repository->translatedObjects('product_cat', 'name', $lang) as $id => $updated) {
            $url = get_term_link($id, 'product_cat');
            if (is_string($url) && (int) get_term_meta($id, 'wpseo_noindex', true) !== 1) {
                $links[] = $this->link($url, $updated, $lang);
            }
        }
        foreach ($this->repository->translatedObjects('product', 'name', $lang) as $id => $updated) {
            if ($this->indexablePost($id, 'product')) {
                $links[] = $this->link((string) get_permalink($id), $updated, $lang);
            }
        }

        return $links;
    }

    private function link(string $url, string $updatedGmt, string $lang): array
    {
        $time = strtotime($updatedGmt . ' UTC');

        return ['loc' => $this->urls->localize($url, $lang)] + ($time ? ['mod' => gmdate('c', $time)] : []);
    }

    private function indexablePost(int $id, string $type): bool
    {
        return get_post_type($id) === $type
            && get_post_status($id) === 'publish'
            && get_post_meta($id, '_yoast_wpseo_meta-robots-noindex', true) !== '1';
    }
}
