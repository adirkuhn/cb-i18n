<?php

namespace CbI18n\WordPress;

use CbI18n\Infrastructure\TranslationRepository;
use CbI18n\Language;
use CbI18n\LanguageRegistry;

/**
 * Translated labels for menu items, stored as ('nav_menu_item', id, 'title', lang).
 *
 * Items that use their object's own name (no custom label) need nothing:
 * WordPress reads the name through get_term/the_title, which are already
 * translated. Only custom labels need a translation here.
 */
final class MenuTranslator
{
    private const NONCE = 'cb_i18n_menu_items';

    public function __construct(private readonly LanguageRegistry $registry, private readonly TranslationRepository $repository)
    {
    }

    public function registerFrontEnd(string $lang): void
    {
        add_filter('wp_nav_menu_objects', function (array $items) use ($lang): array {
            $this->repository->prime('nav_menu_item', array_map(static fn($i) => (int) ($i->ID ?? 0), $items), $lang);
            foreach ($items as $item) {
                $title = $this->repository->value('nav_menu_item', (int) ($item->ID ?? 0), 'title', $lang);
                if ($title !== null) {
                    $item->title = $title;
                }
            }

            return $items;
        }, 5);
    }

    public function registerAdmin(): void
    {
        add_action('wp_nav_menu_item_custom_fields', [$this, 'renderFields'], 10, 2);
        add_action('wp_update_nav_menu_item', [$this, 'save'], 10, 2);
    }

    public function renderFields(mixed $itemId, mixed $item): void
    {
        $itemId = (int) $itemId;
        static $nonceDone = false;
        if (!$nonceDone) {
            wp_nonce_field(self::NONCE, self::NONCE);
            $nonceDone = true;
        }
        foreach ($this->languages() as $language) {
            $value = $this->repository->value('nav_menu_item', $itemId, 'title', $language->code) ?? '';
            printf(
                '<p class="description description-wide"><label>%s<br><input type="text" class="widefat" name="cb_i18n_menu[%d][%s]" value="%s" placeholder="%s"></label></p>',
                esc_html('Label — ' . $language->name),
                $itemId,
                esc_attr($language->code),
                esc_attr($value),
                esc_attr('Leave empty to use the translated page/category name')
            );
        }
    }

    public function save(mixed $menuId, mixed $itemId): void
    {
        $itemId = (int) $itemId;
        if (!current_user_can('edit_theme_options') || !isset($_POST[self::NONCE]) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST[self::NONCE])), self::NONCE)) {
            return;
        }
        $input = (array) wp_unslash($_POST['cb_i18n_menu'][$itemId] ?? []);
        foreach ($this->languages() as $language) {
            if (!array_key_exists($language->code, $input)) {
                continue;
            }
            $value = sanitize_text_field((string) $input[$language->code]);
            if ($value !== ($this->repository->value('nav_menu_item', $itemId, 'title', $language->code) ?? '')) {
                $this->repository->save('nav_menu_item', $itemId, 'title', $language->code, $value, null, 'user:' . get_current_user_id());
            }
        }
    }

    /** @return list<Language> */
    private function languages(): array
    {
        return array_values(array_filter($this->registry->extra(), fn(Language $l) => $l->state !== Language::OFF));
    }
}
