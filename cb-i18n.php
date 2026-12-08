<?php
/**
 * Plugin Name: CB i18n
 * Description: Language versions of the shop (/nl/, /en/, /es/) without duplicating products. Settings: WooCommerce → Translations.
 * Version: 0.1.0
 * Requires PHP: 8.1
 * WC requires at least: 8.0
 */

defined('ABSPATH') || exit;

require_once __DIR__ . '/autoload.php';

add_action('before_woocommerce_init', static function (): void {
    if (class_exists(\Automattic\WooCommerce\Utilities\FeaturesUtil::class)) {
        \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility('custom_order_tables', __FILE__, true);
    }
});

// Priority 1: the request URI must be rewritten before other plugins and
// WordPress itself read it, and before text domains load at init.
add_action('plugins_loaded', static fn() => \CbI18n\WordPress\Plugin::boot(), 1);
