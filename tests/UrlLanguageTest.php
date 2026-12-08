<?php

use CbI18n\UrlLanguage;
use PHPUnit\Framework\TestCase;

final class UrlLanguageTest extends TestCase
{
    private UrlLanguage $urls;

    protected function setUp(): void
    {
        $this->urls = new UrlLanguage('https://cantinhobrasileiro.nl');
    }

    public function test_detect_strips_a_routable_prefix(): void
    {
        $this->assertSame(['nl', '/produtos/farofa/'], $this->urls->detect('/nl/produtos/farofa/', ['nl']));
        $this->assertSame(['nl', '/'], $this->urls->detect('/nl/', ['nl']));
        $this->assertSame(['nl', '/'], $this->urls->detect('/nl', ['nl']));
        $this->assertSame(['nl', '/?wc-ajax=checkout'], $this->urls->detect('/nl/?wc-ajax=checkout', ['nl']));
        $this->assertSame(['nl', '/loja/?orderby=price'], $this->urls->detect('/nl/loja/?orderby=price', ['nl']));
    }

    public function test_detect_ignores_unknown_or_partial_prefixes(): void
    {
        $this->assertSame([null, '/produtos/farofa/'], $this->urls->detect('/produtos/farofa/', ['nl']));
        $this->assertSame([null, '/nl/produtos/'], $this->urls->detect('/nl/produtos/', []));
        $this->assertSame([null, '/nlx/'], $this->urls->detect('/nlx/', ['nl']));
        $this->assertSame([null, '/en/'], $this->urls->detect('/en/', ['nl']));
    }

    public function test_detect_works_under_a_subdirectory_home(): void
    {
        $urls = new UrlLanguage('https://example.com/shop');

        $this->assertSame(['nl', '/shop/loja/'], $urls->detect('/shop/nl/loja/', ['nl']));
        $this->assertSame([null, '/nl/loja/'], $urls->detect('/nl/loja/', ['nl']));
    }

    public function test_localize_adds_prefix_to_front_end_urls(): void
    {
        $this->assertSame('https://cantinhobrasileiro.nl/nl/produtos/farofa/', $this->urls->localize('https://cantinhobrasileiro.nl/produtos/farofa/', 'nl'));
        $this->assertSame('https://cantinhobrasileiro.nl/nl/', $this->urls->localize('https://cantinhobrasileiro.nl/', 'nl'));
        $this->assertSame('https://cantinhobrasileiro.nl/nl/', $this->urls->localize('https://cantinhobrasileiro.nl', 'nl'));
        $this->assertSame('https://cantinhobrasileiro.nl/nl/?wc-ajax=%%endpoint%%', $this->urls->localize('https://cantinhobrasileiro.nl/?wc-ajax=%%endpoint%%', 'nl'));
        $this->assertSame('https://cantinhobrasileiro.nl/nl/finalizar-compra/pedido-recebido/123/?key=wc_order_x', $this->urls->localize('https://cantinhobrasileiro.nl/finalizar-compra/pedido-recebido/123/?key=wc_order_x', 'nl'));
        $this->assertSame('http://cantinhobrasileiro.nl/nl/loja/', $this->urls->localize('http://cantinhobrasileiro.nl/loja/', 'nl'));
    }

    public function test_localize_adds_prefix_to_root_relative_paths(): void
    {
        // WooCommerce builds its AJAX endpoint with home_url('/', 'relative').
        $this->assertSame('/nl/?wc-ajax=%%endpoint%%', $this->urls->localize('/?wc-ajax=%%endpoint%%', 'nl'));
        $this->assertSame('/nl/loja/', $this->urls->localize('/loja/', 'nl'));
        $this->assertSame('/nl/', $this->urls->localize('/', 'nl'));
        $this->assertSame('/nl/loja/', $this->urls->localize('/nl/loja/', 'nl'));
    }

    public function test_switch_to_moves_a_url_between_languages(): void
    {
        $nl = 'https://cantinhobrasileiro.nl/nl/produtos/farofa/?x=1#top';
        $pt = 'https://cantinhobrasileiro.nl/produtos/farofa/?x=1#top';

        $this->assertSame($pt, $this->urls->switchTo($nl, null, ['nl', 'en']));
        $this->assertSame('https://cantinhobrasileiro.nl/en/produtos/farofa/?x=1#top', $this->urls->switchTo($nl, 'en', ['nl', 'en']));
        $this->assertSame($nl, $this->urls->switchTo($pt, 'nl', ['nl', 'en']));
        $this->assertSame('https://cantinhobrasileiro.nl/', $this->urls->switchTo('https://cantinhobrasileiro.nl/nl/', null, ['nl']));
    }

    public function test_localize_deep_prefixes_site_urls_inside_nested_data(): void
    {
        $graph = [
            '@graph' => [
                ['@type' => 'WebPage', '@id' => 'https://cantinhobrasileiro.nl/loja/', 'url' => 'https://cantinhobrasileiro.nl/loja/', 'name' => 'Loja', 'wordCount' => 12],
                ['@type' => 'ImageObject', 'url' => 'https://cantinhobrasileiro.nl/wp-content/uploads/x.png'],
                ['@type' => 'Organization', 'sameAs' => ['https://instagram.com/cantinho', 'https://cantinhobrasileiro.nl/#organization']],
            ],
        ];

        $result = $this->urls->localizeDeep($graph, 'nl');

        $this->assertSame('https://cantinhobrasileiro.nl/nl/loja/', $result['@graph'][0]['@id']);
        $this->assertSame('https://cantinhobrasileiro.nl/nl/loja/', $result['@graph'][0]['url']);
        $this->assertSame('Loja', $result['@graph'][0]['name']);
        $this->assertSame(12, $result['@graph'][0]['wordCount']);
        $this->assertSame('https://cantinhobrasileiro.nl/wp-content/uploads/x.png', $result['@graph'][1]['url']);
        $this->assertSame('https://instagram.com/cantinho', $result['@graph'][2]['sameAs'][0]);
        $this->assertSame('https://cantinhobrasileiro.nl/nl/#organization', $result['@graph'][2]['sameAs'][1]);
    }

    public function test_language_of_referer_reads_the_prefix_of_a_same_site_page(): void
    {
        $this->assertSame('nl', $this->urls->languageOfUrl('https://cantinhobrasileiro.nl/nl/produtos/farofa/', ['nl', 'en']));
        $this->assertSame('en', $this->urls->languageOfUrl('https://cantinhobrasileiro.nl/en/', ['nl', 'en']));
        $this->assertNull($this->urls->languageOfUrl('https://cantinhobrasileiro.nl/produtos/farofa/', ['nl', 'en']));
        $this->assertNull($this->urls->languageOfUrl('https://cantinhobrasileiro.nl/wp-admin/admin.php?page=x', ['nl', 'en']));
        $this->assertNull($this->urls->languageOfUrl('https://evil.example/nl/', ['nl', 'en']), 'other sites never set the language');
        $this->assertNull($this->urls->languageOfUrl('https://cantinhobrasileiro.nl/nl/', []), 'only routable languages');
        $this->assertNull($this->urls->languageOfUrl('', ['nl']));
    }

    public function test_localize_is_idempotent(): void
    {
        $once = $this->urls->localize('https://cantinhobrasileiro.nl/loja/', 'nl');

        $this->assertSame($once, $this->urls->localize($once, 'nl'));
    }

    public function test_localize_leaves_non_page_urls_alone(): void
    {
        foreach ([
            'https://cantinhobrasileiro.nl/wp-json/wc/store/v1/cart',
            'https://cantinhobrasileiro.nl/wp-admin/admin-ajax.php',
            'https://cantinhobrasileiro.nl/wp-content/uploads/2026/11/x.webp',
            'https://cantinhobrasileiro.nl/wp-includes/js/jquery.js',
            'https://cantinhobrasileiro.nl/wp-login.php',
            'https://cantinhobrasileiro.nl/xmlrpc.php',
            'https://cantinhobrasileiro.nl/sitemap_index.xml',
            'https://cantinhobrasileiro.nl/robots.txt',
            'https://cantinhobrasileiro.nl/feed/',
            'https://other.example/loja/',
            '//other.example/loja/',
            '/wp-json/wc/store/v1/cart',
            'loja/',
            '',
        ] as $url) {
            $this->assertSame($url, $this->urls->localize($url, 'nl'), $url);
        }
    }

    public function test_localize_without_language_returns_url_unchanged(): void
    {
        $this->assertSame('https://cantinhobrasileiro.nl/loja/', $this->urls->localize('https://cantinhobrasileiro.nl/loja/', null));
    }
}
