<?php

namespace CbI18n\WordPress;

use CbI18n\FlagIcon;
use CbI18n\Language;
use CbI18n\LanguageRegistry;
use CbI18n\UrlLanguage;

/**
 * Language dropdown in Bacola's language slots: the desktop top bar
 * (top-right-menu) and the mobile side-menu footer (canvas-bottom).
 * Links keep the visitor on the same page.
 */
final class LanguageSwitcher
{
    private const LOCATIONS = ['top-right-menu', 'canvas-bottom'];

    /** @param list<Language> $languages languages this visitor can use, default first */
    public function __construct(
        private readonly array $languages,
        private readonly Language $current,
        private readonly UrlLanguage $urls,
        private readonly array $knownCodes,
        private readonly string $currentUrl,
    ) {
    }

    /** Store notice bar (the row with the store, WhatsApp and Instagram icons). */
    private const MOBILE_SLOT = '#<div class="top-info">#';

    public function register(): void
    {
        add_filter('pre_wp_nav_menu', [$this, 'render'], 10, 2);
        // Bacola prints the store notice bar (priority 20) and the header (30) in
        // bacola_main_header with no hook inside them; capture both and insert the flag.
        add_action('bacola_main_header', static fn() => ob_start(), 19);
        add_action('bacola_main_header', [$this, 'insertMobileFlag'], 31);
        add_action('wp_footer', [$this, 'mobileFlagAssets']);
    }

    /**
     * Phones/tablets: a flag at the top-left corner of the store notice bar, on
     * the same line as its store, WhatsApp and Instagram icons, opening a
     * native <details> dropdown. Server-side, so it needs no script. Hidden from 75rem up, where
     * the top-bar selector is shown instead.
     */
    public function insertMobileFlag(): void
    {
        $header = (string) ob_get_clean();
        $flag = $this->mobileFlagHtml();
        echo preg_replace_callback(self::MOBILE_SLOT, static fn(array $m): string => $m[0] . $flag, $header, 1) ?? $header; // phpcs:ignore WordPress.Security.EscapeOutput -- theme output, flag escaped in mobileFlagHtml()
    }

    private function mobileFlagHtml(): string
    {
        $items = '';
        foreach ($this->languages as $language) {
            $target = $this->urls->switchTo($this->currentUrl, $language->code === LanguageRegistry::DEFAULT_CODE ? null : $language->code, $this->knownCodes);
            $items .= sprintf(
                '<li><a href="%s" hreflang="%s" lang="%s"%s>%s %s</a></li>',
                esc_url($target),
                esc_attr(str_replace('_', '-', $language->locale)),
                esc_attr(str_replace('_', '-', $language->locale)),
                $language->code === $this->current->code ? ' class="current" aria-current="true"' : '',
                FlagIcon::svg($language->locale), // static SVG markup
                esc_html($language->name)
            );
        }

        return sprintf(
            '<div class="cb-i18n-flag"><details><summary aria-label="%s">%s</summary><ul>%s</ul></details></div>',
            esc_attr('Language: ' . $this->current->name),
            FlagIcon::svg($this->current->locale), // static SVG markup
            $items
        );
    }

    /** Styles, plus closing the dropdown on a tap elsewhere (nice to have; works without it). */
    public function mobileFlagAssets(): void
    {
        ?>
        <style>
            .store-notice .container{position:relative}
            /* The header (z-index 1001, later in the page) would cover the open dropdown; lift the bar above it. */
            .store-notice:has(.cb-i18n-flag details[open]),.store-notice.cb-i18n-open{z-index:1002}
            .store-notice .cb-i18n-flag{position:absolute;left:1rem;top:50%;transform:translateY(-50%);z-index:1002}
            @media screen and (min-width:75rem){.store-notice .cb-i18n-flag{display:none}}
            .cb-i18n-flag details{position:relative}
            .cb-i18n-flag summary{list-style:none;cursor:pointer;display:flex;align-items:center;line-height:1}
            .cb-i18n-flag-icon{display:block;flex:none;border-radius:2px;box-shadow:0 0 0 1px rgba(0,0,0,.15)}
            .cb-i18n-flag-code{font-size:.75rem;font-weight:700}
            .cb-i18n-flag summary::-webkit-details-marker{display:none}
            .cb-i18n-flag ul{position:absolute;left:0;top:calc(100% + .5rem);display:block;min-width:11rem;margin:0;padding:.375rem 0;list-style:none;text-align:left;background:#fff;border:1px solid #e3e4e6;border-radius:.5rem;box-shadow:0 .375rem 1.125rem rgba(0,0,0,.12)}
            .cb-i18n-flag a{display:flex;gap:.5rem;align-items:center;padding:.5rem .875rem;color:#202435;font-size:.875rem;white-space:nowrap;text-decoration:none}
            .cb-i18n-flag a.current{font-weight:600;background:#f3f4f7}
        </style>
        <script>
            document.querySelectorAll('.cb-i18n-flag details').forEach(function (details) {
                details.addEventListener('toggle', function () {
                    var bar = details.closest('.store-notice');
                    if (bar) { bar.classList.toggle('cb-i18n-open', details.open); }
                });
            });
            document.addEventListener('click', function (event) {
                document.querySelectorAll('.cb-i18n-flag details[open]').forEach(function (details) {
                    if (!details.contains(event.target)) { details.open = false; }
                });
            });
        </script>
        <?php
    }

    public function render(mixed $output, mixed $args): mixed
    {
        if (!is_object($args) || !in_array($args->theme_location ?? '', self::LOCATIONS, true)) {
            return $output;
        }

        $items = '';
        foreach ($this->languages as $language) {
            $target = $this->urls->switchTo($this->currentUrl, $language->code === LanguageRegistry::DEFAULT_CODE ? null : $language->code, $this->knownCodes);
            $items .= sprintf(
                '<li class="menu-item%s"><a href="%s" hreflang="%s" lang="%s">%s</a></li>',
                $language->code === $this->current->code ? ' current-menu-item' : '',
                esc_url($target),
                esc_attr(str_replace('_', '-', $language->locale)),
                esc_attr(str_replace('_', '-', $language->locale)),
                esc_html($language->name)
            );
        }

        // A non-null return replaces the menu; wp_nav_menu echoes it when asked to.
        return sprintf(
            '<ul class="menu cb-i18n-switcher"><li class="menu-item menu-item-has-children"><a href="#" aria-haspopup="true">%s</a><ul class="sub-menu">%s</ul></li></ul>',
            esc_html(strtoupper($this->current->code) . ' · ' . $this->current->name),
            $items
        );
    }
}
