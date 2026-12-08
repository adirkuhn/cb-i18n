<?php

namespace CbI18n\WordPress;

use CbI18n\Language;
use CbI18n\LanguageRegistry;

/**
 * WooCommerce → Translations: manage the extra site languages.
 */
final class LanguagesPage
{
    public const SLUG = 'cb-i18n-languages';
    private const NONCE = 'cb_i18n_save_languages';

    public function __construct(private readonly LanguageRegistry $registry)
    {
    }

    public function register(): void
    {
        add_action('admin_post_' . self::NONCE, [$this, 'save']);
    }

    public function save(): void
    {
        if (!current_user_can('manage_woocommerce')) {
            wp_die('Not allowed.', 403);
        }
        check_admin_referer(self::NONCE);

        $rows = [];
        foreach ((array) ($_POST['languages'] ?? []) as $row) {
            $row = array_map(static fn($v) => sanitize_text_field(wp_unslash((string) $v)), (array) $row);
            if (($row['code'] ?? '') === '') {
                continue;
            }
            $rows[] = $row;
        }
        $registry = LanguageRegistry::fromArray($rows);
        update_option(Plugin::OPTION, $registry->toArray(), true);

        $skipped = count($rows) - count($registry->toArray());
        wp_safe_redirect(add_query_arg(['page' => self::SLUG, 'saved' => 1, 'skipped' => $skipped], admin_url('admin.php')));
        exit;
    }

    public function render(): void
    {
        $rows = $this->registry->toArray();
        $rows[] = ['code' => '', 'name' => '', 'locale' => '', 'state' => Language::OFF];
        $states = [Language::OFF => 'Off', Language::HIDDEN => 'Hidden · admins only', Language::LIVE => 'Live'];
        AdminUi::header('Languages', 'Portuguese (pt_BR) is the default and keeps the current URLs. Each extra language is served under /<code>/.');
        if (isset($_GET['saved'])) {
            $skipped = (int) ($_GET['skipped'] ?? 0);
            AdminUi::notice('Saved.' . ($skipped > 0 ? " $skipped invalid row(s) were skipped." : ''), $skipped > 0 ? 'warning' : 'success');
        }
        ?>
        <div class="cbi-section">
            <h2>States</h2>
            <p><?php echo AdminUi::stateBadge(Language::OFF); ?> not reachable · <?php echo AdminUi::stateBadge(Language::HIDDEN); ?> works for logged-in shop managers only, not indexed, not cached · <?php echo AdminUi::stateBadge(Language::LIVE); ?> visible to everyone, language selector, hreflang and sitemap on.</p>
            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                <input type="hidden" name="action" value="<?php echo esc_attr(self::NONCE); ?>">
                <?php wp_nonce_field(self::NONCE); ?>
                <table class="widefat cbi-table">
                    <thead><tr><th>Code (URL prefix)</th><th>Name</th><th>WordPress locale</th><th>State</th></tr></thead>
                    <tbody>
                    <tr><td><code>pt</code> · no prefix</td><td>Português</td><td><code>pt_BR</code></td><td><?php echo AdminUi::stateBadge(Language::LIVE); ?> default</td></tr>
                    <?php foreach ($rows as $i => $row) : ?>
                        <tr>
                            <td><input name="languages[<?php echo (int) $i; ?>][code]" value="<?php echo esc_attr($row['code']); ?>" placeholder="<?php echo $row['code'] === '' ? 'add: es' : ''; ?>" maxlength="2" size="4" pattern="[a-z]{2}"></td>
                            <td><input name="languages[<?php echo (int) $i; ?>][name]" value="<?php echo esc_attr($row['name']); ?>" placeholder="Español"></td>
                            <td><input name="languages[<?php echo (int) $i; ?>][locale]" value="<?php echo esc_attr($row['locale']); ?>" placeholder="es_ES" size="8" pattern="[a-z]{2}_[A-Z]{2}"></td>
                            <td><select name="languages[<?php echo (int) $i; ?>][state]">
                                <?php foreach ($states as $value => $label) : ?>
                                    <option value="<?php echo esc_attr($value); ?>" <?php selected($row['state'], $value); ?>><?php echo esc_html($label); ?></option>
                                <?php endforeach; ?>
                            </select></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
                <p class="description">The last row adds a language. Clear a code to remove that language. Upload its Loco Translate files and translate before switching it to Live.</p>
                <?php submit_button('Save languages'); ?>
            </form>
        </div>
        <?php
        AdminUi::footer();
    }
}
