<?php

namespace CbI18n\WordPress;

use CbI18n\TranslationStatus;

/** Coloured status label used on the admin screens. */
final class StatusBadge
{
    private const STYLES = [
        TranslationStatus::MISSING => ['#b32d2e', 'Missing'],
        TranslationStatus::TRANSLATED => ['#007017', 'Translated'],
        TranslationStatus::OUTDATED => ['#996800', 'Outdated'],
    ];

    public static function html(string $status): string
    {
        [$color, $label] = self::STYLES[$status] ?? ['#50575e', $status];

        return '<span style="color:' . $color . ';font-weight:600">' . esc_html($label) . '</span>';
    }
}
