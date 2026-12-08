<?php

use CbI18n\Integrations\CachePurgeUrls;
use CbI18n\Language;
use CbI18n\LanguageRegistry;
use CbI18n\UrlLanguage;
use PHPUnit\Framework\TestCase;

final class CachePurgeUrlsTest extends TestCase
{
    private function purge(array $languages): CachePurgeUrls
    {
        return new CachePurgeUrls(LanguageRegistry::fromArray($languages), new UrlLanguage('https://cantinhobrasileiro.nl'));
    }

    private const LIVE = [
        ['code' => 'nl', 'name' => 'Nederlands', 'locale' => 'nl_NL', 'state' => Language::LIVE],
        ['code' => 'en', 'name' => 'English', 'locale' => 'en_GB', 'state' => Language::LIVE],
    ];

    public function test_adds_the_url_of_every_live_language(): void
    {
        $this->assertSame([
            'https://cantinhobrasileiro.nl/produtos/farofa/',
            'https://cantinhobrasileiro.nl/nl/produtos/farofa/',
            'https://cantinhobrasileiro.nl/en/produtos/farofa/',
            'https://cantinhobrasileiro.nl/',
            'https://cantinhobrasileiro.nl/nl/',
            'https://cantinhobrasileiro.nl/en/',
        ], $this->purge(self::LIVE)->expand(['https://cantinhobrasileiro.nl/produtos/farofa/', 'https://cantinhobrasileiro.nl/']));
    }

    public function test_a_url_built_during_a_language_request_also_purges_the_portuguese_page(): void
    {
        $this->assertSame([
            'https://cantinhobrasileiro.nl/loja/',
            'https://cantinhobrasileiro.nl/nl/loja/',
            'https://cantinhobrasileiro.nl/en/loja/',
        ], $this->purge(self::LIVE)->expand(['https://cantinhobrasileiro.nl/nl/loja/']));
    }

    public function test_hidden_languages_are_not_cached_so_not_purged(): void
    {
        $languages = [self::LIVE[0], ['code' => 'en', 'name' => 'English', 'locale' => 'en_GB', 'state' => Language::HIDDEN]];

        $this->assertSame(
            ['https://cantinhobrasileiro.nl/loja/', 'https://cantinhobrasileiro.nl/nl/loja/'],
            $this->purge($languages)->expand(['https://cantinhobrasileiro.nl/en/loja/'])
        );
    }

    public function test_leaves_other_hosts_unprefixed_paths_and_non_strings_alone(): void
    {
        $this->assertSame(
            ['https://cdn.example.com/x/', 'https://cantinhobrasileiro.nl/wp-json/wc/store/', 'https://cantinhobrasileiro.nl/product-sitemap.xml'],
            $this->purge(self::LIVE)->expand(['https://cdn.example.com/x/', 'https://cantinhobrasileiro.nl/wp-json/wc/store/', 'https://cantinhobrasileiro.nl/product-sitemap.xml', 42, null])
        );
    }

    public function test_without_live_languages_the_list_is_unchanged(): void
    {
        $this->assertSame(['https://cantinhobrasileiro.nl/loja/'], $this->purge([])->expand(['https://cantinhobrasileiro.nl/loja/']));
    }
}
