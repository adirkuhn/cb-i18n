<?php

namespace CbI18n\WordPress;

/**
 * The "Translations" admin menu (own top-level entry, right after
 * WooCommerce/Products) with Overview, Translate, Site texts and Languages.
 */
final class AdminMenu
{
    private const CAPABILITY = 'manage_woocommerce';

    public function __construct(
        private readonly OverviewPage $overview,
        private readonly TranslationListPage $translate,
        private readonly SiteTextsPage $siteTexts,
        private readonly LanguagesPage $languages,
    ) {
    }

    public function register(): void
    {
        add_action('admin_menu', [$this, 'menu']);
        add_action('admin_head', [$this, 'styles']);
    }

    public function menu(): void
    {
        add_menu_page('Translations', 'Translations', self::CAPABILITY, OverviewPage::SLUG, [$this->overview, 'render'], 'dashicons-translation', 57);
        add_submenu_page(OverviewPage::SLUG, 'Translations overview', 'Overview', self::CAPABILITY, OverviewPage::SLUG, [$this->overview, 'render']);
        add_submenu_page(OverviewPage::SLUG, 'Translate', 'Translate', self::CAPABILITY, TranslationListPage::SLUG, [$this->translate, 'render']);
        add_submenu_page(OverviewPage::SLUG, 'Site texts', 'Site texts', self::CAPABILITY, SiteTextsPage::SLUG, [$this->siteTexts, 'render']);
        add_submenu_page(OverviewPage::SLUG, 'Languages', 'Languages', self::CAPABILITY, LanguagesPage::SLUG, [$this->languages, 'render']);
    }

    public function styles(): void
    {
        $page = sanitize_key((string) ($_GET['page'] ?? ''));
        if (in_array($page, [OverviewPage::SLUG, TranslationListPage::SLUG, SiteTextsPage::SLUG, LanguagesPage::SLUG], true)) {
            AdminUi::styles();
        }
    }
}
