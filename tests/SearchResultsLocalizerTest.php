<?php

use CbI18n\SearchResultsLocalizer;
use CbI18n\UrlLanguage;
use PHPUnit\Framework\TestCase;

final class SearchResultsLocalizerTest extends TestCase
{
    public function test_translates_names_and_prefixes_urls(): void
    {
        $output = ['suggestions' => [
            ['post_id' => 2761, 'value' => 'Farofa Tradicional Da Terrinha 400g', 'url' => 'https://cantinhobrasileiro.nl/produtos/farofa/', 'type' => 'product'],
            ['post_id' => 99, 'value' => 'Sem tradução', 'url' => 'https://cantinhobrasileiro.nl/produtos/x/', 'type' => 'product'],
            ['term_id' => 537, 'taxonomy' => 'product_cat', 'value' => 'Natal', 'url' => 'https://cantinhobrasileiro.nl/produtos-categoria/natal/', 'type' => 'taxonomy'],
            ['value' => '', 'url' => 'https://cantinhobrasileiro.nl/?s=farofa&post_type=product&dgwt_wcas=1', 'type' => 'more_products'],
            ['value' => '', 'type' => 'headline'],
        ], 'total' => 4];

        $localizer = new SearchResultsLocalizer(new UrlLanguage('https://cantinhobrasileiro.nl'), 'nl');
        $result = $localizer->localize(
            $output,
            fn(array $ids) => [2761 => 'Farofa traditioneel Da Terrinha 400g'],
            fn(array $ids) => [537 => 'Kerst'],
        );

        $s = $result['suggestions'];
        $this->assertSame('Farofa traditioneel Da Terrinha 400g', $s[0]['value']);
        $this->assertSame('https://cantinhobrasileiro.nl/nl/produtos/farofa/', $s[0]['url']);
        $this->assertSame('Sem tradução', $s[1]['value']);
        $this->assertSame('https://cantinhobrasileiro.nl/nl/produtos/x/', $s[1]['url']);
        $this->assertSame('Kerst', $s[2]['value']);
        $this->assertSame('https://cantinhobrasileiro.nl/nl/produtos-categoria/natal/', $s[2]['url']);
        $this->assertSame('https://cantinhobrasileiro.nl/nl/?s=farofa&post_type=product&dgwt_wcas=1', $s[3]['url']);
        $this->assertSame(['value' => '', 'type' => 'headline'], $s[4]);
        $this->assertSame(4, $result['total']);
    }

    public function test_lookups_receive_only_the_ids_present(): void
    {
        $seen = [];
        $localizer = new SearchResultsLocalizer(new UrlLanguage('https://cantinhobrasileiro.nl'), 'nl');
        $localizer->localize(
            ['suggestions' => [['post_id' => 5, 'value' => 'a', 'type' => 'product'], ['post_id' => 7, 'value' => 'b', 'type' => 'product']]],
            function (array $ids) use (&$seen) { $seen['products'] = $ids; return []; },
            function (array $ids) use (&$seen) { $seen['terms'] = $ids; return []; },
        );

        $this->assertSame([5, 7], $seen['products']);
        $this->assertArrayNotHasKey('terms', $seen, 'no category lookup (no query) when no categories are listed');
    }

    public function test_output_without_suggestions_is_returned_unchanged(): void
    {
        $localizer = new SearchResultsLocalizer(new UrlLanguage('https://cantinhobrasileiro.nl'), 'nl');

        $this->assertSame(['total' => 0], $localizer->localize(['total' => 0], fn() => [], fn() => []));
    }
}
