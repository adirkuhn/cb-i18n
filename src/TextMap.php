<?php

namespace CbI18n;

/**
 * Exact-text translations (Portuguese => other language) for texts that
 * plugins store in their settings instead of translation files.
 */
final class TextMap
{
    /** @var array<string,string> trimmed source => translation */
    private array $map = [];

    /** @param array<string,string> $map */
    public function __construct(array $map)
    {
        foreach ($map as $source => $translation) {
            if (is_string($translation) && trim($translation) !== '' && trim((string) $source) !== '') {
                $this->map[trim((string) $source)] = $translation;
            }
        }
    }

    public function isEmpty(): bool
    {
        return $this->map === [];
    }

    /** Replaces strings (also nested in arrays) whose whole trimmed value is a known source text. */
    public function replaceExact(mixed $value): mixed
    {
        if (is_string($value)) {
            return $this->map[trim($value)] ?? $value;
        }
        if (is_array($value)) {
            foreach ($value as $key => $item) {
                $value[$key] = $this->replaceExact($item);
            }
        }

        return $value;
    }

    /**
     * Replaces known texts that form the whole text of an HTML element or the
     * whole value of a title/aria-label/placeholder/alt attribute.
     */
    public function replaceInHtml(string $html): string
    {
        if ($this->map === []) {
            return $html;
        }
        $html = (string) preg_replace_callback('/>([^<>]+)</u', function (array $m): string {
            $text = html_entity_decode($m[1], ENT_QUOTES, 'UTF-8');
            $translated = $this->map[trim($text)] ?? null;

            return $translated === null ? $m[0] : '>' . str_replace(trim($m[1]), self::escape($translated), $m[1]) . '<';
        }, $html);

        return (string) preg_replace_callback('/\b(title|aria-label|placeholder|alt)="([^"]*)"/u', function (array $m): string {
            $translated = $this->map[trim(html_entity_decode($m[2], ENT_QUOTES, 'UTF-8'))] ?? null;

            return $translated === null ? $m[0] : $m[1] . '="' . self::escape($translated) . '"';
        }, $html);
    }

    /** htmlspecialchars that works without WordPress loaded (unit tests, SHORTINIT). */
    private static function escape(string $text): string
    {
        return htmlspecialchars($text, ENT_QUOTES, 'UTF-8', false);
    }
}
