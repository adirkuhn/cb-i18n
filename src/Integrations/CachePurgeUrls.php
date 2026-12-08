<?php

namespace CbI18n\Integrations;

use CbI18n\Language;
use CbI18n\LanguageRegistry;
use CbI18n\UrlLanguage;

/**
 * AKantio Cache stores /nl/loja/ and /loja/ as separate pages. When it purges
 * a page, every live language version of that page is purged with it.
 *
 * Contract of the akache filter: the first argument is the list of URLs to
 * purge; the filter returns that list. Other arguments are not used here.
 */
final class CachePurgeUrls
{
    public const FILTER = 'akantio_cache_purge_urls';

    public function __construct(
        private readonly LanguageRegistry $registry,
        private readonly UrlLanguage $urls,
    ) {
    }

    public function register(): void
    {
        if ($this->liveCodes() !== []) {
            add_filter(self::FILTER, fn(mixed $urls): array => $this->expand(is_array($urls) ? $urls : []));
        }
    }

    /**
     * Each URL in its Portuguese form plus one URL per live language. A URL
     * built during a language request (already prefixed) is reduced to its
     * Portuguese form first. Non-string entries are dropped.
     *
     * @param array<mixed> $urls
     * @return list<string>
     */
    public function expand(array $urls): array
    {
        $knownCodes = array_map(static fn(Language $l): string => $l->code, $this->registry->extra());
        $liveCodes = $this->liveCodes();

        $expanded = [];
        foreach ($urls as $url) {
            if (!is_string($url)) {
                continue;
            }
            $plain = $this->urls->switchTo($url, null, $knownCodes);
            $expanded[] = $plain;
            foreach ($liveCodes as $code) {
                $expanded[] = $this->urls->localize($plain, $code);
            }
        }

        return array_values(array_unique($expanded));
    }

    /** @return list<string> */
    private function liveCodes(): array
    {
        return $this->registry->routableCodes(false);
    }
}
