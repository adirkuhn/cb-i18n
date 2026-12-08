<?php

namespace CbI18n\WordPress;

use CbI18n\Infrastructure\TranslationRepository;
use CbI18n\Integrations\CachePurgeUrls;
use CbI18n\Integrations\FiboSearch;
use CbI18n\Integrations\Yoast;
use CbI18n\Integrations\YoastSitemap;
use CbI18n\Language;
use CbI18n\LanguageRegistry;
use CbI18n\UrlLanguage;
use CbI18n\WooCommerce\ContentTranslator;
use CbI18n\WooCommerce\OrderLanguage;

/**
 * Wires language routing into WordPress.
 *
 * A request to /nl/... is rewritten to /... before WordPress parses it, the
 * locale switches to the language's locale, and every front-end link gets
 * the /nl/ prefix back. Requests without a prefix are left untouched.
 */
final class Plugin
{
    public const OPTION = 'cb_i18n_languages';

    private ?Language $current = null;
    private string $originalUri = '';
    private bool $parsingRequest = false;

    private function __construct(
        private readonly LanguageRegistry $registry,
        private readonly UrlLanguage $urls,
        private readonly TranslationRepository $repository,
    ) {
    }

    public static function boot(): void
    {
        global $wpdb;
        $registry = LanguageRegistry::fromArray((array) get_option(self::OPTION, []));
        $repository = new TranslationRepository($wpdb);

        if (is_admin()) {
            add_action('admin_init', [$repository, 'install']);
            (new TranslationEditor($registry, $repository))->register();
            (new PageCopies($registry, $repository))->registerAdmin();
            (new MenuTranslator($registry, $repository))->registerAdmin();

            $inventory = new TranslationInventory($repository);
            $languages = new LanguagesPage($registry);
            $translate = new TranslationListPage($registry, $repository, $inventory);
            $themeTexts = new ThemeTextTranslator($registry, $repository);
            $pluginTexts = new PluginTextTranslator($registry);
            foreach ([$languages, $translate] as $page) {
                $page->register();
            }
            $themeTexts->registerAdmin();
            $pluginTexts->registerAdmin();
            (new AdminMenu(
                new OverviewPage($registry, $repository, $inventory),
                $translate,
                new SiteTextsPage($themeTexts, $pluginTexts),
                $languages,
            ))->register();
        }

        if ($registry->extra() !== []) {
            // The search index is rebuilt in background requests (admin-ajax, cron).
            (new FiboSearch($registry, $repository))->registerIndexer();
        }

        // Sitemaps are fetched without a language prefix; only live languages get one.
        (new YoastSitemap($registry, $repository, new UrlLanguage(home_url())))->register();

        // Page cache purges run in any request (wp-admin, REST saves, cron, checkout).
        (new CachePurgeUrls($registry, new UrlLanguage(home_url())))->register();

        // AJAX and REST calls from a language page (admin-ajax.php and /wp-json/ have
        // no prefix) take the language of the page that made them, e.g. CommerceOS
        // recommendations (AJAX) and its product widgets (REST).
        if ((wp_doing_ajax() || self::isRestRequest()) && $registry->extra() !== []) {
            $plugin = new self($registry, new UrlLanguage(home_url()), $repository);
            $canSeeHidden = is_user_logged_in() && current_user_can('manage_woocommerce');
            $referer = esc_url_raw(wp_unslash((string) ($_SERVER['HTTP_REFERER'] ?? '')));
            $code = $plugin->urls->languageOfUrl($referer, $registry->routableCodes($canSeeHidden));
            $plugin->current = $code === null ? null : $registry->find($code);
            (new OrderLanguage($registry, $plugin->current?->code))->register();
            if ($plugin->current !== null) {
                $plugin->registerHooks();
            }
            return;
        }

        $frontEnd = !is_admin() && !wp_doing_cron() && !(defined('WP_CLI') && WP_CLI);
        $isAdmin = $frontEnd && is_user_logged_in() && current_user_can('manage_woocommerce');
        $routable = $frontEnd ? $registry->routableCodes($isAdmin) : [];
        if ($routable === []) {
            // Emails can be sent from any request (payment webhooks, wp-admin, cron).
            if ($registry->extra() !== []) {
                (new OrderLanguage($registry, null))->register();
            }
            return;
        }

        $plugin = new self($registry, new UrlLanguage(home_url()), $repository);
        $plugin->detect($routable);
        (new OrderLanguage($registry, $plugin->current?->code))->register();
        if ($plugin->current !== null) {
            $plugin->registerHooks();
        }
        $plugin->registerSwitcher($routable);
        Yoast::registerHreflang($registry, $plugin->urls, $plugin->currentUrl());
    }

    /** REST_REQUEST is only defined later (parse_request); detect by URI at plugins_loaded. */
    private static function isRestRequest(): bool
    {
        $path = (string) parse_url((string) ($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_PATH);
        $base = rtrim((string) parse_url(home_url(), PHP_URL_PATH), '/');

        return str_starts_with($path, $base . '/' . trim(rest_get_url_prefix(), '/') . '/') || isset($_GET['rest_route']);
    }

    private function currentUrl(): string
    {
        return (is_ssl() ? 'https://' : 'http://') . ($_SERVER['HTTP_HOST'] ?? '') . $this->originalUri;
    }

    /** @param list<string> $routable */
    private function detect(array $routable): void
    {
        $uri = (string) ($_SERVER['REQUEST_URI'] ?? '');
        $this->originalUri = $uri;
        [$code, $stripped] = $this->urls->detect($uri, $routable);
        if ($code === null) {
            return;
        }

        $this->current = $this->registry->find($code);
        $_SERVER['REQUEST_URI'] = $stripped;
    }

    /** @param list<string> $routable */
    private function registerSwitcher(array $routable): void
    {
        $languages = [$this->registry->default()];
        foreach ($routable as $code) {
            $languages[] = $this->registry->find($code);
        }
        $knownCodes = array_map(static fn(Language $l) => $l->code, $this->registry->extra());
        (new LanguageSwitcher($languages, $this->current ?? $this->registry->default(), $this->urls, $knownCodes, $this->currentUrl()))->register();
    }

    private function registerHooks(): void
    {
        // Give way while something switched locale on purpose (e.g. an email).
        // The switcher is only created after plugins_loaded; before that nothing is switched.
        $locale = fn(string $locale): string => isset($GLOBALS['wp_locale_switcher']) && is_locale_switched() ? $locale : $this->current->locale;
        add_filter('locale', $locale, 99);
        add_filter('determine_locale', $locale, 99);

        add_filter('home_url', [$this, 'localizeHomeUrl'], 10, 3);
        add_filter('do_parse_request', function (mixed $parse): mixed {
            $this->parsingRequest = true;
            return $parse;
        }, 1);
        add_action('parse_request', function (): void {
            $this->parsingRequest = false;
        }, -1000);
        add_filter('wp_nav_menu_objects', [$this, 'localizeMenuItems']);
        add_filter('redirect_canonical', [$this, 'preventSelfRedirect']);
        add_filter('wp_redirect', [$this, 'localizeRedirect'], 1);
        add_action('send_headers', [$this, 'protectHiddenLanguage']);

        (new ContentTranslator($this->repository, $this->current->code))->register();
        (new PageCopies($this->registry, $this->repository))->registerFrontEnd($this->current->code);
        (new MenuTranslator($this->registry, $this->repository))->registerFrontEnd($this->current->code);
        (new ThemeTextTranslator($this->registry, $this->repository))->registerFrontEnd($this->current->code);
        (new PluginTextTranslator($this->registry))->registerFrontEnd($this->current->code);
        if (defined('WPSEO_VERSION')) {
            (new Yoast($this->repository, $this->urls, $this->current->code))->register();
        }
    }

    public function localizeHomeUrl(string $url, string $path = '', ?string $scheme = null): string
    {
        // While WordPress parses the request it strips home_url()'s path from the
        // URI; a prefixed home ("/en") would also cut "en" off slugs like "entregas".
        if ($this->parsingRequest || $scheme === 'rest') {
            return $url;
        }

        return $this->urls->localize($url, $this->current->code);
    }

    /** Custom menu links are stored as full URLs, so home_url never sees them. */
    public function localizeMenuItems(array $items): array
    {
        foreach ($items as $item) {
            if (isset($item->url) && is_string($item->url)) {
                $item->url = $this->urls->localize($item->url, $this->current->code);
            }
        }

        return $items;
    }

    /**
     * Some redirects are built from the request URI, which no longer has the
     * prefix (e.g. the trailing-slash fix /nl/loja -> /loja/). Keep the language.
     */
    public function localizeRedirect(mixed $location): mixed
    {
        return is_string($location) ? $this->urls->localize($location, $this->current->code) : $location;
    }

    /**
     * WordPress compares the canonical URL (with prefix) to the request URI
     * it saw (without prefix); without this it would redirect to itself.
     */
    public function preventSelfRedirect(mixed $redirectUrl): mixed
    {
        if (!is_string($redirectUrl) || $redirectUrl === '') {
            return $redirectUrl;
        }
        $requested = (is_ssl() ? 'https://' : 'http://') . ($_SERVER['HTTP_HOST'] ?? '') . $this->originalUri;

        return rtrim($redirectUrl, '/') === rtrim($requested, '/') ? false : $redirectUrl;
    }

    /** Until a language is live, keep its pages out of search engines and page caches. */
    public function protectHiddenLanguage(): void
    {
        if ($this->current->state === Language::LIVE) {
            return;
        }
        if (!defined('DONOTCACHEPAGE')) {
            define('DONOTCACHEPAGE', true);
        }
        header('X-Robots-Tag: noindex, nofollow', true);
        nocache_headers();
    }
}
