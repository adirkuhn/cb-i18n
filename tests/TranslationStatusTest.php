<?php

use CbI18n\TranslationStatus;
use PHPUnit\Framework\TestCase;

final class TranslationStatusTest extends TestCase
{
    public function test_no_value_is_missing(): void
    {
        $this->assertSame(TranslationStatus::MISSING, TranslationStatus::of(null, null, 'Farofa'));
        $this->assertSame(TranslationStatus::MISSING, TranslationStatus::of('   ', TranslationStatus::hash('Farofa'), 'Farofa'));
    }

    public function test_value_with_matching_source_is_translated(): void
    {
        $this->assertSame(TranslationStatus::TRANSLATED, TranslationStatus::of('Farofa (NL)', TranslationStatus::hash('Farofa'), 'Farofa'));
    }

    public function test_source_changed_since_translation_is_outdated(): void
    {
        $this->assertSame(TranslationStatus::OUTDATED, TranslationStatus::of('Farofa (NL)', TranslationStatus::hash('Farofa'), 'Farofa Yoki 400g'));
        $this->assertSame(TranslationStatus::OUTDATED, TranslationStatus::of('Farofa (NL)', null, 'Farofa'));
    }

    public function test_hash_ignores_surrounding_whitespace_and_line_endings(): void
    {
        $this->assertSame(TranslationStatus::hash("Farofa\r\nYoki "), TranslationStatus::hash("Farofa\nYoki"));
    }

    public function test_combine_reports_the_worst_field(): void
    {
        $this->assertSame(TranslationStatus::MISSING, TranslationStatus::combine([TranslationStatus::TRANSLATED, TranslationStatus::MISSING, TranslationStatus::OUTDATED]));
        $this->assertSame(TranslationStatus::OUTDATED, TranslationStatus::combine([TranslationStatus::TRANSLATED, TranslationStatus::OUTDATED]));
        $this->assertSame(TranslationStatus::TRANSLATED, TranslationStatus::combine([TranslationStatus::TRANSLATED, TranslationStatus::TRANSLATED]));
        $this->assertSame(TranslationStatus::TRANSLATED, TranslationStatus::combine([]));
    }

    public function test_next_hash_only_moves_when_the_translation_changes(): void
    {
        $old = TranslationStatus::hash('Farofa');

        // Owner edits Portuguese only: keep the old hash so the row turns outdated.
        $this->assertSame($old, TranslationStatus::nextHash('Farofa (NL)', 'Farofa (NL)', $old, 'Farofa Yoki'));
        // Translation edited (or new): it now matches the current Portuguese.
        $this->assertSame(TranslationStatus::hash('Farofa Yoki'), TranslationStatus::nextHash('Yoki farofa', 'Farofa (NL)', $old, 'Farofa Yoki'));
        $this->assertSame(TranslationStatus::hash('Farofa'), TranslationStatus::nextHash('Farofa (NL)', null, null, 'Farofa'));
    }
}
