<?php

namespace CbI18n;

/**
 * A site language. Its code doubles as the URL prefix (/nl/), except for the
 * default language, which has no prefix.
 */
final class Language
{
    public const OFF = 'off';
    public const HIDDEN = 'hidden';
    public const LIVE = 'live';
    public const STATES = [self::OFF, self::HIDDEN, self::LIVE];

    public function __construct(
        public readonly string $code,
        public readonly string $name,
        public readonly string $locale,
        public readonly string $state,
    ) {
    }

    /** Hidden languages are only reachable by admins; live ones by everyone. */
    public function isRoutableFor(bool $isAdmin): bool
    {
        return $this->state === self::LIVE || ($isAdmin && $this->state === self::HIDDEN);
    }

    /**
     * Emoji flag of the locale's country (pt_BR → 🇧🇷). No longer used by the
     * selector (FlagIcon SVGs instead); kept so code cached by OPcache that
     * still calls it never breaks.
     */
    public function flag(): string
    {
        $flag = '';
        foreach (str_split(strtoupper(substr($this->locale, -2))) as $letter) {
            $flag .= mb_chr(0x1F1E6 + ord($letter) - ord('A'), 'UTF-8');
        }

        return $flag;
    }

    /** @return array{code:string,name:string,locale:string,state:string} */
    public function toArray(): array
    {
        return ['code' => $this->code, 'name' => $this->name, 'locale' => $this->locale, 'state' => $this->state];
    }
}
