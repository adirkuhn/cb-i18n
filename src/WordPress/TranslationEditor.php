<?php

namespace CbI18n\WordPress;

use CbI18n\Infrastructure\TranslationRepository;
use CbI18n\Language;
use CbI18n\LanguageRegistry;
use CbI18n\TranslationStatus;

/**
 * Translation fields on the product edit screen and the product category
 * edit screen, one block per configured (non-off) language.
 */
final class TranslationEditor
{
    private const NONCE = 'cb_i18n_translations';

    public function __construct(private readonly LanguageRegistry $registry, private readonly TranslationRepository $repository)
    {
    }

    public function register(): void
    {
        add_action('add_meta_boxes_product', function (): void {
            add_meta_box('cb-i18n-translations', 'Translations', [$this, 'renderProductBox'], 'product', 'normal', 'default');
        });
        add_action('save_post_product', [$this, 'saveProduct'], 20, 2);
        add_action('product_cat_edit_form_fields', [$this, 'renderCategoryFields'], 20, 1);
        add_action('edited_product_cat', [$this, 'saveCategory'], 20, 1);
    }

    public function renderProductBox(\WP_Post $post): void
    {
        if ($this->languages() === []) {
            echo '<p>No extra languages yet. Add one under WooCommerce → Translations.</p>';
            return;
        }
        wp_nonce_field(self::NONCE, self::NONCE);
        echo '<table class="form-table"><tbody>';
        $this->renderRows('product', $post->ID, $this->productSources($post));
        echo '</tbody></table>';
    }

    public function renderCategoryFields(\WP_Term $term): void
    {
        if ($this->languages() === []) {
            return;
        }
        wp_nonce_field(self::NONCE, self::NONCE);
        $this->renderRows('product_cat', $term->term_id, ['name' => $term->name, 'description' => $term->description]);
    }

    public function saveProduct(int $postId, \WP_Post $post): void
    {
        if (wp_is_post_autosave($postId) || wp_is_post_revision($postId) || !current_user_can('edit_post', $postId)) {
            return;
        }
        $this->saveFromRequest('product', $postId, $this->productSources($post));
    }

    public function saveCategory(int $termId): void
    {
        $term = get_term($termId, 'product_cat');
        if (!$term instanceof \WP_Term || !current_user_can('edit_term', $termId)) {
            return;
        }
        $this->saveFromRequest('product_cat', $termId, ['name' => $term->name, 'description' => $term->description]);
    }

    /** @param array<string,string> $sources field => current Portuguese text */
    private function renderRows(string $type, int $id, array $sources): void
    {
        foreach ($this->languages() as $language) {
            $stored = $this->repository->fields($type, $id, $language->code);
            foreach (TranslatableFields::FIELDS[$type] as $field => [$label, $multiline]) {
                $value = $stored[$field]['value'] ?? '';
                $status = TranslationStatus::of($value, $stored[$field]['source_hash'] ?? null, $sources[$field] ?? '');
                $name = sprintf('cb_i18n[%s][%s]', $language->code, $field);
                echo '<tr class="form-field"><th scope="row"><label>' . esc_html($language->name . ' — ' . $label) . '</label><br>' . StatusBadge::html($status) . '</th><td>';
                if ($multiline) {
                    echo '<textarea name="' . esc_attr($name) . '" rows="3" style="width:100%">' . esc_textarea($value) . '</textarea>';
                } else {
                    echo '<input type="text" name="' . esc_attr($name) . '" value="' . esc_attr($value) . '" style="width:100%">';
                }
                echo '<p class="description">Portuguese: ' . esc_html(wp_trim_words(wp_strip_all_tags($sources[$field] ?? ''), 30)) . '</p></td></tr>';
            }
        }
    }

    /** @param array<string,string> $sources */
    private function saveFromRequest(string $type, int $id, array $sources): void
    {
        if (!isset($_POST[self::NONCE]) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST[self::NONCE])), self::NONCE)) {
            return;
        }
        $input = (array) wp_unslash($_POST['cb_i18n'] ?? []);
        $writer = new TranslationWriter($this->repository);
        foreach ($this->languages() as $language) {
            if (isset($input[$language->code]) && is_array($input[$language->code])) {
                $writer->save($type, $id, $language->code, $input[$language->code], $sources, 'user:' . get_current_user_id());
            }
        }
    }

    /** @return array<string,string> */
    private function productSources(\WP_Post $post): array
    {
        return ['name' => $post->post_title, 'short_description' => $post->post_excerpt];
    }

    /** @return list<Language> */
    private function languages(): array
    {
        return array_values(array_filter($this->registry->extra(), fn(Language $l) => $l->state !== Language::OFF));
    }
}
