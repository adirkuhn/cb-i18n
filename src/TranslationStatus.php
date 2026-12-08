<?php

namespace CbI18n;

/**
 * Whether a translation exists and still matches its Portuguese source.
 *
 * Each translation stores a hash of the Portuguese text it was made from;
 * when the Portuguese text changes, the translation becomes outdated.
 */
final class TranslationStatus
{
    public const MISSING = 'missing';
    public const TRANSLATED = 'translated';
    public const OUTDATED = 'outdated';

    public static function hash(string $source): string
    {
        return md5(trim(str_replace("\r\n", "\n", $source)));
    }

    public static function of(?string $value, ?string $sourceHash, string $currentSource): string
    {
        if ($value === null || trim($value) === '') {
            return self::MISSING;
        }

        return $sourceHash === self::hash($currentSource) ? self::TRANSLATED : self::OUTDATED;
    }

    /**
     * One status for an object with several fields: the worst field wins.
     *
     * @param list<string> $statuses
     */
    public static function combine(array $statuses): string
    {
        foreach ([self::MISSING, self::OUTDATED] as $worst) {
            if (in_array($worst, $statuses, true)) {
                return $worst;
            }
        }

        return self::TRANSLATED;
    }

    /**
     * The source hash to store on save. It only moves to the current source
     * when the translation itself was written or changed.
     */
    public static function nextHash(string $newValue, ?string $oldValue, ?string $oldHash, string $currentSource): ?string
    {
        if ($oldValue !== null && $newValue === $oldValue) {
            return $oldHash;
        }

        return self::hash($currentSource);
    }
}
