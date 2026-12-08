<?php

namespace CbI18n;

/**
 * The supported languages: Portuguese as the fixed default plus the extra
 * languages configured by the shop owner.
 */
final class LanguageRegistry
{
    public const DEFAULT_CODE = 'pt';

    /** @param array<string, Language> $extra keyed by code */
    private function __construct(private readonly Language $default, private readonly array $extra)
    {
    }

    /** Builds the registry from stored rows, skipping anything invalid. */
    public static function fromArray(array $rows): self
    {
        $extra = [];
        foreach ($rows as $row) {
            $language = self::languageFrom($row);
            if ($language !== null && !isset($extra[$language->code])) {
                $extra[$language->code] = $language;
            }
        }

        return new self(new Language(self::DEFAULT_CODE, 'Português', 'pt_BR', Language::LIVE), $extra);
    }

    public function default(): Language
    {
        return $this->default;
    }

    public function find(string $code): ?Language
    {
        return $code === self::DEFAULT_CODE ? $this->default : ($this->extra[$code] ?? null);
    }

    /** @return list<Language> extra languages in configured order */
    public function extra(): array
    {
        return array_values($this->extra);
    }

    /** @return list<string> codes that may appear as a URL prefix for this visitor */
    public function routableCodes(bool $isAdmin): array
    {
        $codes = [];
        foreach ($this->extra as $language) {
            if ($language->isRoutableFor($isAdmin)) {
                $codes[] = $language->code;
            }
        }

        return $codes;
    }

    /** @return list<array{code:string,name:string,locale:string,state:string}> */
    public function toArray(): array
    {
        return array_map(static fn(Language $l) => $l->toArray(), array_values($this->extra));
    }

    private static function languageFrom(mixed $row): ?Language
    {
        if (!is_array($row)) {
            return null;
        }
        $code = (string) ($row['code'] ?? '');
        $locale = (string) ($row['locale'] ?? '');
        $state = (string) ($row['state'] ?? '');
        $name = trim((string) ($row['name'] ?? ''));

        $valid = preg_match('/^[a-z]{2}$/', $code) === 1
            && $code !== self::DEFAULT_CODE
            && preg_match('/^[a-z]{2}_[A-Z]{2}$/', $locale) === 1
            && in_array($state, Language::STATES, true)
            && $name !== '';

        return $valid ? new Language($code, $name, $locale, $state) : null;
    }
}
