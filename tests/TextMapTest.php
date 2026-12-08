<?php

use CbI18n\TextMap;
use PHPUnit\Framework\TestCase;

final class TextMapTest extends TestCase
{
    private TextMap $map;

    protected function setUp(): void
    {
        $this->map = new TextMap([
            'Adicionar a lista de desejos' => 'Aan verlanglijst toevoegen',
            'Faça seu pedido e ganhe {wlr_cart_points} {wlr_points_label}' => 'Bestel en verdien {wlr_cart_points} {wlr_points_label}',
            'Aceitar' => 'Accepteren',
            'Gerenciar consentimento' => 'Toestemming beheren',
            'Ignored empty' => '',
        ]);
    }

    public function test_replaces_exact_strings_in_nested_settings(): void
    {
        $settings = ['text' => 'Adicionar a lista de desejos', 'icon' => 'heart', 'deep' => ['msg' => 'Faça seu pedido e ganhe {wlr_cart_points} {wlr_points_label}'], 'count' => 3];

        $this->assertSame(
            ['text' => 'Aan verlanglijst toevoegen', 'icon' => 'heart', 'deep' => ['msg' => 'Bestel en verdien {wlr_cart_points} {wlr_points_label}'], 'count' => 3],
            $this->map->replaceExact($settings)
        );
    }

    public function test_exact_match_ignores_surrounding_whitespace_but_not_partial_text(): void
    {
        $this->assertSame('Accepteren', $this->map->replaceExact('  Aceitar '));
        $this->assertSame('Aceitar tudo', $this->map->replaceExact('Aceitar tudo'));
    }

    public function test_empty_translations_are_not_used(): void
    {
        $this->assertSame('Ignored empty', $this->map->replaceExact('Ignored empty'));
    }

    public function test_replace_in_html_swaps_text_between_tags_and_in_attributes_only(): void
    {
        $html = '<div class="Aceitar"><span>Gerenciar consentimento</span><button aria-label="Aceitar">Aceitar</button><p>Aceitar tudo</p></div>';

        $this->assertSame(
            '<div class="Aceitar"><span>Toestemming beheren</span><button aria-label="Accepteren">Accepteren</button><p>Aceitar tudo</p></div>',
            $this->map->replaceInHtml($html)
        );
    }

    public function test_non_strings_pass_through(): void
    {
        $this->assertSame(false, $this->map->replaceExact(false));
        $this->assertSame(null, $this->map->replaceExact(null));
    }
}
