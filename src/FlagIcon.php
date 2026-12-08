<?php

namespace CbI18n;

/**
 * Small inline SVG flags for the language selector. Emoji flags are not
 * available everywhere (Windows, some Android browsers show "BR", "NL").
 */
final class FlagIcon
{
    private const SVG = '<svg class="cb-i18n-flag-icon" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 30 20" width="24" height="16" aria-hidden="true" focusable="false">%s</svg>';

    /** country code => SVG body drawn on a 30x20 canvas */
    private const FLAGS = [
        'BR' => '<rect width="30" height="20" fill="#009C3B"/><path d="M15 2.5 27 10 15 17.5 3 10z" fill="#FFDF00"/><circle cx="15" cy="10" r="4.2" fill="#002776"/>',
        'NL' => '<rect width="30" height="20" fill="#21468B"/><rect width="30" height="13.33" fill="#FFF"/><rect width="30" height="6.67" fill="#AE1C28"/>',
        'GB' => '<rect width="30" height="20" fill="#012169"/><path d="M0 0 30 20M30 0 0 20" stroke="#FFF" stroke-width="4"/><path d="M0 0 30 20M30 0 0 20" stroke="#C8102E" stroke-width="1.6"/><path d="M15 0v20M0 10h30" stroke="#FFF" stroke-width="6"/><path d="M15 0v20M0 10h30" stroke="#C8102E" stroke-width="3.6"/>',
    ];

    public static function svg(string $locale): string
    {
        $country = strtoupper(substr($locale, -2));
        if (!isset(self::FLAGS[$country])) {
            return '<span class="cb-i18n-flag-code">' . htmlspecialchars($country, ENT_QUOTES, 'UTF-8') . '</span>';
        }

        return sprintf(self::SVG, self::FLAGS[$country]);
    }
}
