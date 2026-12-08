<?php

namespace CbI18n;

/**
 * Reads and writes the language prefix in site URLs: /nl/loja/ <-> /loja/.
 */
final class UrlLanguage
{
    /** Paths under these first segments are never language-prefixed. */
    private const UNPREFIXED = ['wp-json', 'wp-admin', 'wp-content', 'wp-includes', 'wp-login.php', 'xmlrpc.php', 'robots.txt', 'feed'];

    private readonly string $scheme;
    private readonly string $host;
    private readonly string $basePath;

    public function __construct(string $homeUrl)
    {
        $parts = parse_url($homeUrl) ?: [];
        $this->scheme = (string) ($parts['scheme'] ?? 'https');
        $this->host = strtolower((string) ($parts['host'] ?? ''));
        $this->basePath = rtrim((string) ($parts['path'] ?? ''), '/');
    }

    /**
     * Splits a request URI into its language and the URI WordPress should see.
     *
     * @param list<string> $routableCodes
     * @return array{0: ?string, 1: string}
     */
    public function detect(string $requestUri, array $routableCodes): array
    {
        $base = $this->basePath . '/';
        if (!str_starts_with($requestUri, $base)) {
            return [null, $requestUri];
        }

        foreach ($routableCodes as $code) {
            $rest = substr($requestUri, strlen($base));
            if ($rest === $code || str_starts_with($rest, $code . '/') || str_starts_with($rest, $code . '?')) {
                $remainder = ltrim(substr($rest, strlen($code)), '/');
                return [$code, $base . $remainder];
            }
        }

        return [null, $requestUri];
    }

    /**
     * Language of a page on this site, from its URL prefix (e.g. the Referer of
     * an AJAX call). Null for other hosts, unprefixed pages or unknown codes.
     *
     * @param list<string> $routableCodes
     */
    public function languageOfUrl(string $url, array $routableCodes): ?string
    {
        $parts = parse_url($url);
        if (!is_array($parts) || $this->host === '' || strtolower((string) ($parts['host'] ?? '')) !== $this->host) {
            return null;
        }
        [$code] = $this->detect((string) ($parts['path'] ?? '/'), $routableCodes);

        return $code;
    }

    /** Applies localize() to every string in nested arrays (e.g. a schema graph). */
    public function localizeDeep(array $data, ?string $code): array
    {
        array_walk_recursive($data, function (mixed &$value) use ($code): void {
            if (is_string($value) && str_starts_with($value, 'http')) {
                $value = $this->localize($value, $code);
            }
        });

        return $data;
    }

    /**
     * The same page in another language; null means the default language.
     *
     * @param list<string> $knownCodes every extra language code (any state)
     */
    public function switchTo(string $url, ?string $code, array $knownCodes): string
    {
        $parts = parse_url($url);
        if (!is_array($parts) || !isset($parts['host'])) {
            return $url;
        }
        $path = (string) ($parts['path'] ?? '/');
        [, $plainPath] = $this->detect($path === '' ? '/' : $path, $knownCodes);
        $plain = $parts['scheme'] . '://' . $parts['host']
            . (isset($parts['port']) ? ':' . $parts['port'] : '')
            . $plainPath
            . (isset($parts['query']) ? '?' . $parts['query'] : '')
            . (isset($parts['fragment']) ? '#' . $parts['fragment'] : '');

        return $this->localize($plain, $code);
    }

    /**
     * Adds the language prefix to a front-end URL of this site: absolute, or
     * root-relative ("/loja/") as WordPress returns for the 'relative' scheme.
     */
    public function localize(string $url, ?string $code): string
    {
        if ($code === null || $url === '') {
            return $url;
        }

        $parts = parse_url($url);
        if (!is_array($parts)) {
            return $url;
        }
        $relative = !isset($parts['host']) && str_starts_with($url, '/') && !str_starts_with($url, '//');
        if (!$relative && ($this->host === '' || strtolower((string) ($parts['host'] ?? '')) !== $this->host)) {
            return $url;
        }

        $path = (string) ($parts['path'] ?? '');
        if ($this->basePath !== '' && !str_starts_with($path . '/', $this->basePath . '/')) {
            return $url;
        }

        $rest = ltrim(substr($path, strlen($this->basePath)), '/');
        $first = explode('/', $rest, 2)[0];
        if ($first === $code || in_array($first, self::UNPREFIXED, true) || str_ends_with($first, '.xml')) {
            return $url;
        }

        $newPath = $this->basePath . '/' . $code . '/' . $rest;
        $origin = $relative ? '' : $parts['scheme'] . '://' . $parts['host'] . (isset($parts['port']) ? ':' . $parts['port'] : '');

        return $origin
            . $newPath
            . (isset($parts['query']) ? '?' . $parts['query'] : '')
            . (isset($parts['fragment']) ? '#' . $parts['fragment'] : '');
    }
}
