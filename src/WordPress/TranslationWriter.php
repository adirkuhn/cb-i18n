<?php

namespace CbI18n\WordPress;

use CbI18n\Infrastructure\TranslationRepository;
use CbI18n\TranslationStatus;

/**
 * Saves submitted translations for one object and language, keeping the
 * source hash rules (see TranslationStatus::nextHash). Unchanged fields are
 * not written.
 */
final class TranslationWriter
{
    public function __construct(private readonly TranslationRepository $repository)
    {
    }

    /**
     * @param array<string,string> $input field => raw submitted value (unslashed)
     * @param array<string,string> $sources field => current Portuguese text
     * @return int number of fields written
     */
    public function save(string $type, int $id, string $lang, array $input, array $sources, string $by): int
    {
        $stored = $this->repository->fields($type, $id, $lang);
        $written = 0;
        foreach (TranslatableFields::FIELDS[$type] as $field => $definition) {
            if (!array_key_exists($field, $input)) {
                continue;
            }
            $value = TranslatableFields::sanitize($type, $field, (string) $input[$field]);
            $oldValue = $stored[$field]['value'] ?? null;
            if ($value === (string) $oldValue) {
                continue;
            }
            $hash = TranslationStatus::nextHash($value, $oldValue, $stored[$field]['source_hash'] ?? null, $sources[$field] ?? '');
            $this->repository->save($type, $id, $field, $lang, $value, $hash, $by);
            $written++;
        }

        return $written;
    }
}
