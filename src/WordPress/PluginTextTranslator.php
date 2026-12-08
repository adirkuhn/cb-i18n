<?php

namespace CbI18n\WordPress;

use CbI18n\Language;
use CbI18n\LanguageRegistry;
use CbI18n\TextMap;

/**
 * Texts that plugins keep in their own settings (wishlist button, loyalty
 * messages, search placeholder, product badges, cookie banner) rather than
 * in translation files. Stored in the option cb_i18n_texts as
 * [lang => [Portuguese text => translation]] and swapped on language pages.
 */
final class PluginTextTranslator
{
    public const OPTION = 'cb_i18n_texts';
    private const NONCE = 'cb_i18n_save_plugin_texts';

    /** Settings whose text values are translated (exact match on the whole value). */
    private const SETTINGS = [
        'tinvwl-add_to_wishlist', 'tinvwl-add_to_wishlist_catalog', 'tinvwl-product_table',
        'tinvwl-table', 'tinvwl-general',
        'wlr_settings', 'dgwt_wcas_settings', 'commerceos_woo_settings',
        'blogdescription',
        // Checkout: privacy/terms texts, payment gateways, shipping method titles.
        'woocommerce_checkout_privacy_policy_text', 'woocommerce_registration_privacy_policy_text',
        'woocommerce_checkout_terms_and_conditions_checkbox_text',
        'woocommerce_stripe_ideal_settings', 'woocommerce_stripe_bancontact_settings', 'woocommerce_stripe_klarna_settings',
        'woocommerce_revolut_cc_settings', 'woocommerce_revolut_pay_settings',
        'woocommerce_free_shipping_114_settings',
        // Frozen delivery: notices, method name and checkout texts.
        'cb_frozen_delivery_settings',
    ];
    private const META_KEYS = ['_klb_product_badge_text'];

    public function __construct(private readonly LanguageRegistry $registry)
    {
    }

    public function registerFrontEnd(string $lang): void
    {
        $map = new TextMap((array) (get_option(self::OPTION, [])[$lang] ?? []));
        if ($map->isEmpty()) {
            return;
        }
        foreach (self::SETTINGS as $option) {
            add_filter('option_' . $option, fn(mixed $value): mixed => $map->replaceExact($value), 20);
        }
        $reading = false;
        add_filter('get_post_metadata', function (mixed $value, mixed $objectId, mixed $key, mixed $single) use ($map, &$reading): mixed {
            if ($reading || $value !== null || !in_array($key, self::META_KEYS, true)) {
                return $value;
            }
            // get_metadata_raw() runs this filter again; the guard lets it read the stored value.
            $reading = true;
            $raw = get_metadata_raw('post', (int) $objectId, (string) $key, (bool) $single);
            $reading = false;
            if ($raw === null) {
                return null;
            }

            return $single ? [$map->replaceExact($raw)] : $map->replaceExact($raw);
        }, 20, 4);
        // The theme reads badges through WooCommerce product meta, which has its own filter.
        foreach (self::META_KEYS as $key) {
            add_filter('woocommerce_product_get_' . $key, fn(mixed $value): mixed => $map->replaceExact($value), 20);
        }
        foreach (['cmplz_banner_html', 'cmplz_manage_consent_html'] as $hook) {
            add_filter($hook, fn(mixed $html): mixed => is_string($html) ? $map->replaceInHtml($html) : $html, 20);
        }
    }

    public function registerAdmin(): void
    {
        add_action('admin_post_' . self::NONCE, [$this, 'save']);
    }

    /** Rendered on the Languages screen. */
    public function render(): void
    {
        $languages = array_values(array_filter($this->registry->extra(), fn(Language $l) => $l->state !== Language::OFF));
        if ($languages === []) {
            return;
        }
        $stored = (array) get_option(self::OPTION, []);
        $sources = [];
        foreach ($stored as $map) {
            foreach (array_keys((array) $map) as $source) {
                $sources[$source] = true;
            }
        }
        $sources = array_keys($sources);
        sort($sources);
        $sources[] = '';
        echo '<h2>Plugin texts</h2><p>Texts that plugins keep in their own settings (wishlist, loyalty points, search box, product badges, cookie banner). The Portuguese text must match the setting exactly. Add a new row at the bottom; clear the Portuguese text to remove a row.</p>';
        echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '"><input type="hidden" name="action" value="' . esc_attr(self::NONCE) . '">';
        wp_nonce_field(self::NONCE);
        echo '<table class="widefat striped" style="max-width:1100px"><thead><tr><th style="width:40%">Portuguese</th>';
        foreach ($languages as $language) {
            echo '<th>' . esc_html($language->name) . '</th>';
        }
        echo '</tr></thead><tbody>';
        foreach ($sources as $i => $source) {
            echo '<tr><td><textarea name="rows[' . (int) $i . '][source]" rows="2" style="width:100%">' . esc_textarea($source) . '</textarea></td>';
            foreach ($languages as $language) {
                printf('<td><textarea name="rows[%d][%s]" rows="2" style="width:100%%">%s</textarea></td>', (int) $i, esc_attr($language->code), esc_textarea((string) ($stored[$language->code][$source] ?? '')));
            }
            echo '</tr>';
        }
        echo '</tbody></table>';
        submit_button('Save plugin texts');
        echo '</form>';
    }

    public function save(): void
    {
        if (!current_user_can('manage_woocommerce')) {
            wp_die('Not allowed.', 403);
        }
        check_admin_referer(self::NONCE);
        $texts = [];
        foreach ((array) wp_unslash($_POST['rows'] ?? []) as $row) {
            $source = trim(wp_kses_post((string) ($row['source'] ?? '')));
            if ($source === '') {
                continue;
            }
            foreach ($this->registry->extra() as $language) {
                $texts[$language->code][$source] = trim(wp_kses_post((string) ($row[$language->code] ?? '')));
            }
        }
        update_option(self::OPTION, $texts, true);
        wp_safe_redirect(add_query_arg(['page' => SiteTextsPage::SLUG, 'tab' => 'plugins', 'saved' => 1], admin_url('admin.php')));
        exit;
    }
}
