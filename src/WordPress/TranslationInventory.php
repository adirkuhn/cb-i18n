<?php

namespace CbI18n\WordPress;

use CbI18n\Infrastructure\TranslationRepository;
use CbI18n\TranslationStatus;

/**
 * What can be translated and how far each item is, per language. Shared by
 * the Translate list and the Overview so both always agree.
 */
final class TranslationInventory
{
    public const TYPES = ['product' => 'Products', 'product_cat' => 'Categories', 'page' => 'Page titles'];

    public function __construct(private readonly TranslationRepository $repository)
    {
    }

    /**
     * Rows with their status in one language. Products are sorted by total
     * sales so best sellers come first.
     *
     * @return list<array{id:int, edit:string, meta:string, thumb:int, sources:array<string,string>, values:array<string,string>, status:string, updated_by:string}>
     */
    public function rows(string $type, string $lang, string $search = '', int $category = 0, bool $inStock = false): array
    {
        global $wpdb;
        $stored = [];
        foreach ($wpdb->get_results($wpdb->prepare(
            "SELECT object_id, field, value, source_hash, updated_by FROM {$this->repository->table()} WHERE object_type = %s AND lang = %s",
            $type,
            $lang
        ), ARRAY_A) ?: [] as $r) {
            $stored[(int) $r['object_id']][$r['field']] = $r;
        }

        $items = match ($type) {
            'product' => $this->products($search, $category, $inStock),
            'page' => $this->pages($search, array_keys($stored)),
            default => $this->categories($search),
        };
        $rows = [];
        foreach ($items as $item) {
            $statuses = [];
            $values = [];
            $by = '';
            foreach (TranslatableFields::FIELDS[$type] as $field => $definition) {
                $source = (string) ($item['sources'][$field] ?? '');
                $row = $stored[$item['id']][$field] ?? null;
                $values[$field] = (string) ($row['value'] ?? '');
                $by = $by !== '' ? $by : (string) ($row['updated_by'] ?? '');
                // Sources without visible text (e.g. "&nbsp;") need no translation.
                $visible = trim(html_entity_decode(wp_strip_all_tags($source), ENT_QUOTES, 'UTF-8'), " \t\n\r\0\x0B\xC2\xA0");
                if ($visible !== '' || $row !== null) {
                    $statuses[] = TranslationStatus::of($row['value'] ?? null, $row['source_hash'] ?? null, $source);
                }
            }
            $rows[] = $item + ['values' => $values, 'status' => TranslationStatus::combine($statuses), 'updated_by' => $by];
        }

        return $rows;
    }

    /** @return array{total:int, translated:int, outdated:int, missing:int} */
    public function summary(string $type, string $lang): array
    {
        $counts = array_count_values(array_column($this->rows($type, $lang), 'status'));

        return [
            'total' => array_sum($counts),
            'translated' => (int) ($counts[TranslationStatus::TRANSLATED] ?? 0),
            'outdated' => (int) ($counts[TranslationStatus::OUTDATED] ?? 0),
            'missing' => (int) ($counts[TranslationStatus::MISSING] ?? 0),
        ];
    }

    /** @return list<array{id:int, edit:string, meta:string, thumb:int, sources:array<string,string>}> */
    private function products(string $search, int $category, bool $inStock): array
    {
        global $wpdb;
        $where = "p.post_type = 'product' AND p.post_status = 'publish'";
        $args = [];
        if ($search !== '') {
            $where .= ' AND p.post_title LIKE %s';
            $args[] = '%' . $wpdb->esc_like($search) . '%';
        }
        if ($category > 0) {
            $terms = array_merge([$category], array_map('intval', (array) get_term_children($category, 'product_cat')));
            $where .= ' AND p.ID IN (SELECT tr.object_id FROM ' . $wpdb->term_relationships . ' tr JOIN ' . $wpdb->term_taxonomy . " tt ON tt.term_taxonomy_id = tr.term_taxonomy_id WHERE tt.taxonomy = 'product_cat' AND tt.term_id IN (" . implode(',', array_fill(0, count($terms), '%d')) . '))';
            array_push($args, ...$terms);
        }
        if ($inStock) {
            $where .= " AND COALESCE(st.meta_value, 'instock') = 'instock'";
        }
        $sql = "SELECT p.ID, p.post_title, p.post_excerpt, CAST(COALESCE(sa.meta_value, 0) AS SIGNED) AS sales, COALESCE(st.meta_value, '') AS stock, CAST(COALESCE(th.meta_value, 0) AS UNSIGNED) AS thumb
                FROM {$wpdb->posts} p
                LEFT JOIN {$wpdb->postmeta} sa ON sa.post_id = p.ID AND sa.meta_key = 'total_sales'
                LEFT JOIN {$wpdb->postmeta} st ON st.post_id = p.ID AND st.meta_key = '_stock_status'
                LEFT JOIN {$wpdb->postmeta} th ON th.post_id = p.ID AND th.meta_key = '_thumbnail_id'
                WHERE $where ORDER BY sales DESC, p.post_title ASC";
        $results = $wpdb->get_results($args === [] ? $sql : $wpdb->prepare($sql, ...$args), ARRAY_A) ?: [];

        return array_map(static fn($r) => [
            'id' => (int) $r['ID'],
            'edit' => (string) get_edit_post_link((int) $r['ID'], 'raw'),
            'meta' => sprintf('%d sold · %s', (int) $r['sales'], $r['stock'] === 'outofstock' ? 'out of stock' : 'in stock'),
            'thumb' => (int) $r['thumb'],
            'sources' => ['name' => (string) $r['post_title'], 'short_description' => (string) $r['post_excerpt']],
        ], $results);
    }

    /** @return list<array{id:int, edit:string, meta:string, thumb:int, sources:array<string,string>}> */
    private function categories(string $search): array
    {
        $terms = get_terms(['taxonomy' => 'product_cat', 'hide_empty' => false, 'search' => $search, 'orderby' => 'name']);
        if (!is_array($terms)) {
            return [];
        }

        return array_map(static fn(\WP_Term $t) => [
            'id' => $t->term_id,
            'edit' => (string) get_edit_term_link($t->term_id, 'product_cat'),
            'meta' => sprintf('%d products', $t->count),
            'thumb' => (int) get_term_meta($t->term_id, 'thumbnail_id', true),
            'sources' => ['name' => $t->name, 'description' => $t->description],
        ], $terms);
    }

    /**
     * Published pages a visitor can reach: indexable pages, WooCommerce pages,
     * and any page that already has a translation. Leftover noindex
     * duplicates are left out.
     *
     * @param list<int> $translatedIds
     * @return list<array{id:int, edit:string, meta:string, thumb:int, sources:array<string,string>}>
     */
    private function pages(string $search, array $translatedIds): array
    {
        $woo = function_exists('wc_get_page_id') ? array_map('wc_get_page_id', ['shop', 'cart', 'checkout', 'myaccount']) : [];
        $pages = get_posts(['post_type' => 'page', 'post_status' => 'publish', 'numberposts' => -1, 's' => $search, 'orderby' => 'title', 'order' => 'ASC']);
        $pages = array_filter($pages, static fn(\WP_Post $p) => get_post_meta($p->ID, '_yoast_wpseo_meta-robots-noindex', true) !== '1'
            || in_array($p->ID, $woo, true) || in_array($p->ID, $translatedIds, true));

        return array_values(array_map(static fn(\WP_Post $p) => [
            'id' => $p->ID,
            'edit' => (string) get_edit_post_link($p->ID, 'raw'),
            'meta' => '/' . get_page_uri($p) . '/',
            'thumb' => 0,
            'sources' => ['title' => $p->post_title],
        ], $pages));
    }
}
