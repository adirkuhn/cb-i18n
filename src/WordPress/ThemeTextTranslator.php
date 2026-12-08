<?php

namespace CbI18n\WordPress;

use CbI18n\Infrastructure\TranslationRepository;
use CbI18n\Language;
use CbI18n\LanguageRegistry;
use CbI18n\TranslationStatus;

/**
 * Text typed into Bacola's theme options (top bar, footer, copyright), which
 * Loco cannot translate. Stored as ('theme_mod', 0, <mod name>, lang) and
 * served through the theme_mod_<name> filters.
 */
final class ThemeTextTranslator
{
    public const MODS = [
        'bacola_top_header_text' => 'Top bar notice',
        'bacola_top_header_content_text' => 'Top bar store address',
        'bacola_header_mini_cart_notice' => 'Mini cart notice',
        'bacola_footer_subscribe_subtitle' => 'Footer subscribe title',
        'bacola_footer_subscribe_desc' => 'Footer subscribe text',
        'bacola_footer_phone_subtitle' => 'Footer opening hours',
        'bacola_copyright' => 'Copyright',
    ];
    private const NONCE = 'cb_i18n_save_theme_texts';

    public function __construct(private readonly LanguageRegistry $registry, private readonly TranslationRepository $repository)
    {
    }

    public function registerFrontEnd(string $lang): void
    {
        foreach (array_keys(self::MODS) as $mod) {
            add_filter('theme_mod_' . $mod, fn(mixed $value): mixed => $this->repository->value('theme_mod', 0, $mod, $lang) ?? $value);
        }
    }

    public function registerAdmin(): void
    {
        add_action('admin_post_' . self::NONCE, [$this, 'save']);
    }

    /** Rendered at the bottom of the Languages screen. */
    public function render(): void
    {
        $languages = array_values(array_filter($this->registry->extra(), fn(Language $l) => $l->state !== Language::OFF));
        if ($languages === []) {
            return;
        }
        echo '<h2>Theme texts</h2><p>Text typed into the theme options (Appearance → Customize). Leave empty to show the Portuguese text. Basic HTML is allowed.</p>';
        echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '"><input type="hidden" name="action" value="' . esc_attr(self::NONCE) . '">';
        wp_nonce_field(self::NONCE);
        echo '<table class="widefat striped" style="max-width:1100px"><thead><tr><th style="width:18%">Option</th><th style="width:30%">Portuguese</th>';
        foreach ($languages as $language) {
            echo '<th>' . esc_html($language->name) . '</th>';
        }
        echo '</tr></thead><tbody>';
        foreach (self::MODS as $mod => $label) {
            $source = (string) get_theme_mod($mod, '');
            echo '<tr><td>' . esc_html($label) . '</td><td><code style="white-space:pre-wrap">' . esc_html($source) . '</code></td>';
            foreach ($languages as $language) {
                $stored = $this->repository->fields('theme_mod', 0, $language->code)[$mod] ?? null;
                $status = TranslationStatus::of($stored['value'] ?? null, $stored['source_hash'] ?? null, $source);
                printf(
                    '<td><textarea name="texts[%s][%s]" rows="2" style="width:100%%">%s</textarea>%s</td>',
                    esc_attr($language->code),
                    esc_attr($mod),
                    esc_textarea((string) ($stored['value'] ?? '')),
                    StatusBadge::html($status)
                );
            }
            echo '</tr>';
        }
        echo '</tbody></table>';
        submit_button('Save theme texts');
        echo '</form>';
    }

    public function save(): void
    {
        if (!current_user_can('manage_woocommerce')) {
            wp_die('Not allowed.', 403);
        }
        check_admin_referer(self::NONCE);
        $input = (array) wp_unslash($_POST['texts'] ?? []);
        foreach ($this->registry->extra() as $language) {
            foreach (array_keys(self::MODS) as $mod) {
                if (!isset($input[$language->code][$mod])) {
                    continue;
                }
                $value = wp_kses_post((string) $input[$language->code][$mod]);
                $stored = $this->repository->fields('theme_mod', 0, $language->code)[$mod] ?? null;
                if ($value === (string) ($stored['value'] ?? '')) {
                    continue;
                }
                $hash = TranslationStatus::nextHash($value, $stored['value'] ?? null, $stored['source_hash'] ?? null, (string) get_theme_mod($mod, ''));
                $this->repository->save('theme_mod', 0, $mod, $language->code, $value, $hash, 'user:' . get_current_user_id());
            }
        }
        wp_safe_redirect(add_query_arg(['page' => SiteTextsPage::SLUG, 'tab' => 'theme', 'saved' => 1], admin_url('admin.php')));
        exit;
    }
}
