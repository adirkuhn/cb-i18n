<?php

namespace CbI18n\WooCommerce;

use CbI18n\Infrastructure\TranslationRepository;

/**
 * Shows product and category translations on front-end pages of a
 * non-default language, falling back to Portuguese when one is missing.
 * Stored data is never changed; order lines keep the Portuguese name.
 */
final class ContentTranslator
{
    public function __construct(private readonly TranslationRepository $repository, private readonly string $lang)
    {
    }

    public function register(): void
    {
        add_filter('the_posts', [$this, 'primeProducts'], 10, 1);
        add_filter('woocommerce_product_get_name', [$this, 'productName'], 10, 2);
        add_filter('woocommerce_product_get_short_description', [$this, 'productShortDescription'], 10, 2);
        add_filter('the_title', [$this, 'postTitle'], 10, 2);
        add_filter('get_term', [$this, 'term'], 10, 2);
        add_filter('get_terms', [$this, 'terms'], 10, 1);
        add_filter('get_the_terms', [$this, 'terms'], 10, 1);
        // WooCommerce breadcrumbs and wc_get_product_terms() load terms this way.
        add_filter('wp_get_object_terms', [$this, 'terms'], 10, 1);
        // wc_get_product_terms() may come from the object cache; this filter runs after it.
        add_filter('woocommerce_get_product_terms', [$this, 'terms'], 10, 1);
        add_action('woocommerce_checkout_create_order_line_item', [$this, 'keepPortugueseOrderLine'], 10, 4);
    }

    /** One query for all products of a listing instead of one per product. */
    public function primeProducts(mixed $posts): mixed
    {
        if (is_array($posts)) {
            $ids = [];
            foreach ($posts as $post) {
                if ($post instanceof \WP_Post && $post->post_type === 'product') {
                    $ids[] = $post->ID;
                }
            }
            $this->repository->prime('product', $ids, $this->lang);
        }

        return $posts;
    }

    public function productName(mixed $name, mixed $product): mixed
    {
        return $this->productField($name, $product, 'name');
    }

    public function productShortDescription(mixed $text, mixed $product): mixed
    {
        return $this->productField($text, $product, 'short_description');
    }

    public function postTitle(mixed $title, mixed $postId = 0): mixed
    {
        $postId = (int) $postId;
        $type = $postId > 0 ? get_post_type($postId) : null;
        if ($type === 'product') {
            return $this->repository->value('product', $postId, 'name', $this->lang) ?? $title;
        }
        if ($type === 'page') {
            return $this->repository->value('page', $postId, 'title', $this->lang) ?? $title;
        }

        return $title;
    }

    public function term(mixed $term, mixed $taxonomy = ''): mixed
    {
        if (!$term instanceof \WP_Term || $term->taxonomy !== 'product_cat') {
            return $term;
        }
        $name = $this->repository->value('product_cat', $term->term_id, 'name', $this->lang);
        $description = $this->repository->value('product_cat', $term->term_id, 'description', $this->lang);
        if ($name === null && $description === null) {
            return $term;
        }
        // Clone so a shared cached term object is never altered.
        $term = clone $term;
        $term->name = $name ?? $term->name;
        $term->description = $description ?? $term->description;

        return $term;
    }

    public function terms(mixed $terms): mixed
    {
        if (!is_array($terms)) {
            return $terms;
        }
        $ids = [];
        foreach ($terms as $term) {
            if ($term instanceof \WP_Term && $term->taxonomy === 'product_cat') {
                $ids[] = $term->term_id;
            }
        }
        $this->repository->prime('product_cat', $ids, $this->lang);

        return array_map(fn($term) => $this->term($term), $terms);
    }

    public function keepPortugueseOrderLine(mixed $item, mixed $cartItemKey, mixed $values, mixed $order): void
    {
        if ($item instanceof \WC_Order_Item_Product) {
            $item->set_name(get_post_field('post_title', $item->get_variation_id() ?: $item->get_product_id()));
        }
    }

    private function productField(mixed $original, mixed $product, string $field): mixed
    {
        if (!$product instanceof \WC_Product || $product->is_type('variation')) {
            return $original;
        }

        return $this->repository->value('product', $product->get_id(), $field, $this->lang) ?? $original;
    }
}
