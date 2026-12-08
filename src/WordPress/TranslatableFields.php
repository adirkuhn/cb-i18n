<?php

namespace CbI18n\WordPress;

/**
 * Which fields are translated per object type, and their Portuguese source text.
 */
final class TranslatableFields
{
    /** type => field => [label, multiline] */
    public const FIELDS = [
        'product' => ['name' => ['Name', false], 'short_description' => ['Short description', true]],
        'product_cat' => ['name' => ['Name', false], 'description' => ['Description', true]],
        'page' => ['title' => ['Title', false]],
    ];

    /** @return array<string,string> field => current Portuguese text */
    public static function sources(string $type, int $id): array
    {
        if ($type === 'product') {
            $post = get_post($id);
            return $post instanceof \WP_Post ? ['name' => $post->post_title, 'short_description' => $post->post_excerpt] : [];
        }
        if ($type === 'page') {
            $post = get_post($id);
            return $post instanceof \WP_Post ? ['title' => $post->post_title] : [];
        }
        $term = get_term($id, 'product_cat');

        return $term instanceof \WP_Term ? ['name' => $term->name, 'description' => $term->description] : [];
    }

    public static function sanitize(string $type, string $field, string $raw): string
    {
        return self::FIELDS[$type][$field][1] ? wp_kses_post($raw) : sanitize_text_field($raw);
    }
}
