<?php

use CbI18n\FlagIcon;
use PHPUnit\Framework\TestCase;

final class FlagIconTest extends TestCase
{
    public function test_known_countries_render_an_inline_svg_flag(): void
    {
        foreach (['pt_BR' => '#009C3B', 'nl_NL' => '#21468B', 'en_GB' => '#012169'] as $locale => $colour) {
            $svg = FlagIcon::svg($locale);
            $this->assertStringStartsWith('<svg', $svg, $locale);
            $this->assertStringContainsString($colour, $svg, $locale);
        }
    }

    public function test_unknown_country_falls_back_to_the_letter_code(): void
    {
        $this->assertSame('<span class="cb-i18n-flag-code">ES</span>', FlagIcon::svg('es_ES'));
    }
}
