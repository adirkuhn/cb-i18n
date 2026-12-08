<?php

namespace CbI18n\Integrations;

use CbI18n\Infrastructure\TranslationRepository;
use CbI18n\Language;
use CbI18n\LanguageRegistry;
use CbI18n\UrlLanguage;

/**
 * Yoast SEO on translated pages. Yoast stores titles, descriptions and
 * permalinks per object in its own tables, so on /nl/ they would stay
 * Portuguese and point at Portuguese URLs. This swaps in the translation
 * (when there is one) and prefixes every site URL Yoast prints.
 */
final class Yoast
{
    private const DESCRIPTION_LENGTH = 155;

    public function __construct(
        private readonly TranslationRepository $repository,
        private readonly UrlLanguage $urls,
        private readonly string $lang,
    ) {
    }

    public function register(): void
    {
        foreach (['wpseo_title', 'wpseo_opengraph_title', 'wpseo_twitter_title'] as $hook) {
            add_filter($hook, [$this, 'title'], 20);
        }
        foreach (['wpseo_metadesc', 'wpseo_opengraph_desc', 'wpseo_twitter_description'] as $hook) {
            add_filter($hook, [$this, 'description'], 20);
        }
        foreach (['wpseo_canonical', 'wpseo_opengraph_url', 'wpseo_adjacent_rel_url'] as $hook) {
            add_filter($hook, [$this, 'url'], 20);
        }
        // Yoast reads the swapped-in private page copy; correct what it prints.
        add_filter('wpseo_canonical', [$this, 'copyCanonical'], 30);
        add_filter('wpseo_robots_array', [$this, 'copyRobots'], 30);
        add_filter('wpseo_breadcrumb_links', [$this, 'breadcrumbs'], 20);
        add_filter('wpseo_schema_graph', [$this, 'schema'], 20);
    }

    /**
     * hreflang alternates for every page, in every live language plus
     * Portuguese (also x-default). Hidden languages are never announced.
     */
    public static function registerHreflang(LanguageRegistry $registry, UrlLanguage $urls, string $currentUrl): void
    {
        $live = array_values(array_filter($registry->extra(), fn(Language $l) => $l->state === Language::LIVE));
        if ($live === []) {
            return;
        }
        $known = array_map(static fn(Language $l) => $l->code, $registry->extra());
        add_action('wp_head', static function () use ($registry, $urls, $currentUrl, $live, $known): void {
            if (is_404() || is_search() || is_admin() || !empty($_GET)) {
                return;
            }
            $default = $urls->switchTo($currentUrl, null, $known);
            printf('<link rel="alternate" hreflang="%s" href="%s" />' . "\n", esc_attr(str_replace('_', '-', $registry->default()->locale)), esc_url($default));
            foreach ($live as $language) {
                printf('<link rel="alternate" hreflang="%s" href="%s" />' . "\n", esc_attr(str_replace('_', '-', $language->locale)), esc_url($urls->switchTo($currentUrl, $language->code, $known)));
            }
            printf('<link rel="alternate" hreflang="x-default" href="%s" />' . "\n", esc_url($default));
        }, 2);
    }

    public function title(mixed $title): mixed
    {
        $name = $this->translatedName();

        return $name === null ? $title : $name . ' - ' . get_bloginfo('name');
    }

    public function description(mixed $description): mixed
    {
        $text = $this->translatedDescription();

        return $text === null ? $description : $text;
    }

    public function url(mixed $url): mixed
    {
        return is_string($url) ? $this->urls->localize($this->replaceCopyUrl($url), $this->lang) : $url;
    }

    /** Canonical of a page copy = the original page's URL in this language. */
    public function copyCanonical(mixed $url): mixed
    {
        $pair = $this->swappedCopy();

        return $pair === null ? $url : $this->urls->localize((string) get_permalink($pair[0]), $this->lang);
    }

    /** A private copy would be noindex; it stands in for a public page. */
    public function copyRobots(mixed $robots): mixed
    {
        if ($this->swappedCopy() === null || !is_array($robots)) {
            return $robots;
        }
        $robots['index'] = 'index';
        $robots['follow'] = 'follow';

        return $robots;
    }

    public function breadcrumbs(mixed $links): mixed
    {
        if (!is_array($links)) {
            return $links;
        }
        foreach ($links as &$link) {
            if (!is_array($link)) {
                continue;
            }
            if (isset($link['url']) && is_string($link['url'])) {
                $link['url'] = $this->urls->localize($link['url'], $this->lang);
            }
            $text = null;
            if (!empty($link['id'])) {
                $text = $this->postName((int) $link['id']);
            } elseif (!empty($link['term_id'])) {
                $text = $this->repository->value('product_cat', (int) $link['term_id'], 'name', $this->lang);
            }
            if ($text !== null) {
                $link['text'] = $text;
            }
        }

        return $links;
    }

    public function schema(mixed $graph): mixed
    {
        if (!is_array($graph)) {
            return $graph;
        }
        array_walk_recursive($graph, function (mixed &$value): void {
            if (is_string($value)) {
                $value = $this->replaceCopyUrl($value);
            }
        });
        $graph = $this->urls->localizeDeep($graph, $this->lang);
        $name = $this->translatedName();
        $description = $this->translatedDescription();
        foreach ($graph as &$piece) {
            if (!is_array($piece) || !in_array($piece['@type'] ?? '', ['WebPage', 'CollectionPage', 'ItemPage', 'SearchResultsPage'], true)) {
                continue;
            }
            if ($name !== null) {
                $piece['name'] = $name . ' - ' . get_bloginfo('name');
            }
            if ($description !== null) {
                $piece['description'] = $description;
            }
            $piece['inLanguage'] = str_replace('_', '-', determine_locale());
        }

        return $graph;
    }

    private function translatedName(): ?string
    {
        $object = get_queried_object();
        if ($object instanceof \WP_Post) {
            return $this->postName($object->ID);
        }
        if ($object instanceof \WP_Term && $object->taxonomy === 'product_cat') {
            return $this->repository->value('product_cat', $object->term_id, 'name', $this->lang);
        }

        return null;
    }

    private function translatedDescription(): ?string
    {
        $object = get_queried_object();
        $text = null;
        if ($object instanceof \WP_Post && $object->post_type === 'product') {
            $text = $this->repository->value('product', $object->ID, 'short_description', $this->lang)
                ?? $this->repository->value('product', $object->ID, 'name', $this->lang);
        } elseif ($object instanceof \WP_Post && $object->post_type === 'page') {
            $copy = $this->copyId($object->ID);
            $meta = $copy > 0 ? (string) get_post_meta($copy, '_yoast_wpseo_metadesc', true) : '';
            $text = $meta !== '' && !str_contains($meta, '%%') && $meta !== (string) get_post_meta($object->ID, '_yoast_wpseo_metadesc', true) ? $meta : null;
        } elseif ($object instanceof \WP_Term && $object->taxonomy === 'product_cat') {
            $text = $this->repository->value('product_cat', $object->term_id, 'description', $this->lang);
        }
        if ($text === null) {
            return null;
        }
        $text = trim(preg_replace('/\s+/', ' ', wp_strip_all_tags($text)));

        return mb_strlen($text) > self::DESCRIPTION_LENGTH ? rtrim(mb_substr($text, 0, self::DESCRIPTION_LENGTH - 1)) . '…' : $text;
    }

    /** Translated name of a product, or the title of a page's language copy. */
    private function postName(int $postId): ?string
    {
        $type = get_post_type($postId);
        if ($type === 'product') {
            return $this->repository->value('product', $postId, 'name', $this->lang);
        }
        if ($type === 'page') {
            $copy = $this->copyId($postId);
            if ($copy > 0) {
                return (string) get_post_field('post_title', $copy, 'raw');
            }
            // The breadcrumb may already point at the copy itself (main query swap).
            if (get_post_status($postId) === 'private') {
                return (string) get_post_field('post_title', $postId, 'raw');
            }

            return $this->repository->value('page', $postId, 'title', $this->lang);
        }

        return null;
    }

    /** @return array{0:int,1:int}|null [original page id, copy id] when a copy is being shown */
    private function swappedCopy(): ?array
    {
        $object = get_queried_object();
        if (!$object instanceof \WP_Post || $object->post_type !== 'page') {
            return null;
        }
        $copy = $this->copyId($object->ID);

        return $copy > 0 && (int) get_the_ID() === $copy ? [$object->ID, $copy] : null;
    }

    /** Yoast builds URLs of the private copy (?page_id=N); point them at the original. */
    private function replaceCopyUrl(string $value): string
    {
        $pair = $this->swappedCopy();
        if ($pair === null) {
            return $value;
        }
        $original = (string) get_permalink($pair[0]);
        // Yoast stores a private page's URL as ?page_id=N; it may also use the permalink.
        $value = (string) preg_replace('#https?://[^\s"\'<>]*[?&]page_id=' . $pair[1] . '(?![0-9])[^\s"\'<>\#]*#', $original, $value);
        $copyUrl = (string) get_permalink($pair[1]);

        return $copyUrl !== '' && str_contains($value, $copyUrl) ? str_replace($copyUrl, $original, $value) : $value;
    }

    private function copyId(int $pageId): int
    {
        return (int) $this->repository->value('page', $pageId, 'copy', $this->lang);
    }
}
