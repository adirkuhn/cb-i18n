<?php

namespace CbI18n\Infrastructure;

/**
 * Stores translations in {prefix}cb_translations, one row per
 * object/field/language. Reads are cached for the request and can be
 * primed in bulk so list pages cost one query.
 */
final class TranslationRepository
{
    public const DB_VERSION = '1';
    private const VERSION_OPTION = 'cb_i18n_db_version';

    /** @var array<string, array<string, array{value:string, source_hash:?string}>> "type:id:lang" => field => row */
    private array $cache = [];

    public function __construct(private readonly \wpdb $db)
    {
    }

    public function table(): string
    {
        return $this->db->prefix . 'cb_translations';
    }

    /** Creates or upgrades the table once per schema version. */
    public function install(): void
    {
        if (get_option(self::VERSION_OPTION) === self::DB_VERSION) {
            return;
        }
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        $charset = $this->db->get_charset_collate();
        dbDelta("CREATE TABLE {$this->table()} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            object_type VARCHAR(32) NOT NULL,
            object_id BIGINT UNSIGNED NOT NULL,
            field VARCHAR(32) NOT NULL,
            lang VARCHAR(8) NOT NULL,
            value LONGTEXT NOT NULL,
            source_hash CHAR(32) NULL,
            updated_at DATETIME NOT NULL,
            updated_by VARCHAR(32) NOT NULL DEFAULT '',
            PRIMARY KEY  (id),
            UNIQUE KEY object_field_lang (object_type, object_id, field, lang),
            KEY lang_type (lang, object_type)
        ) $charset;");
        update_option(self::VERSION_OPTION, self::DB_VERSION, true);
    }

    /** @return array<string, array{value:string, source_hash:?string}> field => row */
    public function fields(string $type, int $id, string $lang): array
    {
        $key = "$type:$id:$lang";
        if (!isset($this->cache[$key])) {
            $this->prime($type, [$id], $lang);
        }

        return $this->cache[$key] ?? [];
    }

    public function value(string $type, int $id, string $field, string $lang): ?string
    {
        $value = $this->fields($type, $id, $lang)[$field]['value'] ?? null;

        return $value === null || trim($value) === '' ? null : $value;
    }

    /** @param list<int> $ids */
    public function prime(string $type, array $ids, string $lang): void
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids), fn($id) => $id >= 0 && !isset($this->cache["$type:$id:$lang"]))));
        if ($ids === []) {
            return;
        }
        foreach ($ids as $id) {
            $this->cache["$type:$id:$lang"] = [];
        }
        $placeholders = implode(',', array_fill(0, count($ids), '%d'));
        $rows = $this->db->get_results($this->db->prepare(
            "SELECT object_id, field, value, source_hash FROM {$this->table()} WHERE object_type = %s AND lang = %s AND object_id IN ($placeholders)",
            $type,
            $lang,
            ...$ids
        ), ARRAY_A) ?: [];
        foreach ($rows as $row) {
            $this->cache["$type:{$row['object_id']}:$lang"][$row['field']] = ['value' => (string) $row['value'], 'source_hash' => $row['source_hash']];
        }
    }

    /** @return array<int,string> object id => last update (GMT, Y-m-d H:i:s) of objects that have this field translated */
    public function translatedObjects(string $type, string $field, string $lang): array
    {
        $rows = $this->db->get_results($this->db->prepare(
            "SELECT object_id, updated_at FROM {$this->table()} WHERE object_type = %s AND field = %s AND lang = %s AND value <> ''",
            $type,
            $field,
            $lang
        ), ARRAY_A) ?: [];
        $objects = [];
        foreach ($rows as $row) {
            $objects[(int) $row['object_id']] = (string) $row['updated_at'];
        }

        return $objects;
    }

    /** Reverse lookup, e.g. which page a language copy belongs to. */
    public function objectIdByValue(string $type, string $field, string $lang, string $value): ?int
    {
        $id = $this->db->get_var($this->db->prepare(
            "SELECT object_id FROM {$this->table()} WHERE object_type = %s AND field = %s AND lang = %s AND value = %s LIMIT 1",
            $type,
            $field,
            $lang,
            $value
        ));

        return $id === null ? null : (int) $id;
    }

    /** Saves a translation; an empty value deletes it. */
    public function save(string $type, int $id, string $field, string $lang, string $value, ?string $sourceHash, string $by): void
    {
        unset($this->cache["$type:$id:$lang"]);
        if (trim($value) === '') {
            $this->db->delete($this->table(), ['object_type' => $type, 'object_id' => $id, 'field' => $field, 'lang' => $lang], ['%s', '%d', '%s', '%s']);
            return;
        }
        $this->db->query($this->db->prepare(
            "INSERT INTO {$this->table()} (object_type, object_id, field, lang, value, source_hash, updated_at, updated_by)
             VALUES (%s, %d, %s, %s, %s, %s, %s, %s)
             ON DUPLICATE KEY UPDATE value = VALUES(value), source_hash = VALUES(source_hash), updated_at = VALUES(updated_at), updated_by = VALUES(updated_by)",
            $type, $id, $field, $lang, $value, (string) $sourceHash, current_time('mysql', true), $by
        ));
    }
}
