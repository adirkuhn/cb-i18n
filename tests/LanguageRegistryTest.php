<?php

use CbI18n\Language;
use CbI18n\LanguageRegistry;
use PHPUnit\Framework\TestCase;

final class LanguageRegistryTest extends TestCase
{
    private function registry(): LanguageRegistry
    {
        return LanguageRegistry::fromArray([
            ['code' => 'nl', 'name' => 'Nederlands', 'locale' => 'nl_NL', 'state' => 'hidden'],
            ['code' => 'en', 'name' => 'English', 'locale' => 'en_GB', 'state' => 'live'],
            ['code' => 'es', 'name' => 'Español', 'locale' => 'es_ES', 'state' => 'off'],
        ]);
    }

    public function test_portuguese_is_the_fixed_default_language(): void
    {
        $default = $this->registry()->default();

        $this->assertSame('pt', $default->code);
        $this->assertSame('pt_BR', $default->locale);
        $this->assertSame(Language::LIVE, $default->state);
    }

    public function test_visitors_can_use_live_languages_only(): void
    {
        $this->assertSame(['en'], $this->registry()->routableCodes(false));
    }

    public function test_admins_can_also_use_hidden_languages(): void
    {
        $this->assertSame(['nl', 'en'], $this->registry()->routableCodes(true));
    }

    public function test_off_languages_are_never_routable(): void
    {
        $this->assertNotContains('es', $this->registry()->routableCodes(true));
    }

    public function test_find_returns_language_or_null(): void
    {
        $registry = $this->registry();

        $this->assertSame('nl_NL', $registry->find('nl')?->locale);
        $this->assertSame('pt_BR', $registry->find('pt')?->locale);
        $this->assertNull($registry->find('fr'));
    }

    public function test_invalid_rows_are_skipped(): void
    {
        $registry = LanguageRegistry::fromArray([
            ['code' => 'NL!', 'name' => 'Bad', 'locale' => 'nl_NL', 'state' => 'live'],
            ['code' => 'pt', 'name' => 'Duplicate default', 'locale' => 'pt_PT', 'state' => 'live'],
            ['code' => 'de', 'name' => 'Deutsch', 'locale' => 'de_DE', 'state' => 'unknown'],
            'not an array',
        ]);

        $this->assertSame([], $registry->routableCodes(true));
        $this->assertSame('pt_BR', $registry->default()->locale);
    }

    public function test_to_array_round_trips_extra_languages(): void
    {
        $rows = $this->registry()->toArray();

        $this->assertSame($rows, LanguageRegistry::fromArray($rows)->toArray());
        $this->assertCount(3, $rows);
    }
}
