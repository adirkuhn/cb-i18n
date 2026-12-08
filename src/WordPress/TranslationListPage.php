<?php

namespace CbI18n\WordPress;

use CbI18n\Infrastructure\TranslationRepository;
use CbI18n\Language;
use CbI18n\LanguageRegistry;
use CbI18n\TranslationStatus;

/**
 * Translations → Translate: products, categories or page titles with their
 * status in one language, filters, progress and inline editing.
 */
final class TranslationListPage
{
    public const SLUG = 'cb-i18n-translate';
    private const NONCE = 'cb_i18n_save_list';
    private const PER_PAGE = 50;

    public function __construct(
        private readonly LanguageRegistry $registry,
        private readonly TranslationRepository $repository,
        private readonly TranslationInventory $inventory,
    ) {
    }

    public function register(): void
    {
        add_action('admin_post_' . self::NONCE, [$this, 'save']);
    }

    public function save(): void
    {
        if (!current_user_can('manage_woocommerce')) {
            wp_die('Not allowed.', 403);
        }
        check_admin_referer(self::NONCE);
        $type = $this->type((string) ($_POST['type'] ?? ''));
        $lang = sanitize_key((string) ($_POST['lang'] ?? ''));
        if ($this->registry->find($lang) === null || $lang === LanguageRegistry::DEFAULT_CODE) {
            wp_die('Unknown language.', 400);
        }
        $writer = new TranslationWriter($this->repository);
        $written = 0;
        foreach ((array) wp_unslash($_POST['rows'] ?? []) as $id => $fields) {
            $id = (int) $id;
            if ($id > 0 && is_array($fields)) {
                $written += $writer->save($type, $id, $lang, $fields, TranslatableFields::sources($type, $id), 'user:' . get_current_user_id());
            }
        }
        $back = esc_url_raw(wp_unslash((string) ($_POST['back'] ?? '')));
        wp_safe_redirect(add_query_arg('saved', $written, $back !== '' ? $back : admin_url('admin.php?page=' . self::SLUG)));
        exit;
    }

    public function render(): void
    {
        $languages = array_values(array_filter($this->registry->extra(), fn(Language $l) => $l->state !== Language::OFF));
        AdminUi::header('Translate', 'Edit translations straight in the table. Only changed fields are saved; empty means the Portuguese text is shown.');
        if ($languages === []) {
            AdminUi::notice('Add a language first under Translations → Languages.', 'warning');
            AdminUi::footer();
            return;
        }

        $type = $this->type((string) ($_GET['type'] ?? 'product'));
        $language = $this->registry->find(sanitize_key((string) ($_GET['lang'] ?? ''))) ?? $languages[0];
        $status = sanitize_key((string) ($_GET['status'] ?? ''));
        $search = sanitize_text_field(wp_unslash((string) ($_GET['s'] ?? '')));
        $category = (int) ($_GET['cat'] ?? 0);
        $inStock = !empty($_GET['instock']);
        $page = max(1, (int) ($_GET['paged'] ?? 1));

        $all = $this->inventory->rows($type, $language->code, $search, $category, $inStock);
        $counts = array_count_values(array_column($all, 'status'));
        $rows = in_array($status, [TranslationStatus::MISSING, TranslationStatus::OUTDATED, TranslationStatus::TRANSLATED], true)
            ? array_values(array_filter($all, fn($r) => $r['status'] === $status))
            : $all;
        $total = count($rows);
        $pages = max(1, (int) ceil($total / self::PER_PAGE));
        $page = min($page, $pages);
        $rows = array_slice($rows, ($page - 1) * self::PER_PAGE, self::PER_PAGE);

        $args = array_filter(['page' => self::SLUG, 'type' => $type, 'lang' => $language->code, 'status' => $status, 's' => $search, 'cat' => $category ?: null, 'instock' => $inStock ? 1 : null], fn($v) => $v !== null && $v !== '');
        $url = fn(array $change = []) => add_query_arg(array_filter($change + $args, fn($v) => $v !== null && $v !== ''), admin_url('admin.php'));

        if (isset($_GET['saved'])) {
            AdminUi::notice(sprintf('%d field(s) saved.', (int) $_GET['saved']), 'success');
        }

        // Type tabs + language switch.
        echo '<nav class="nav-tab-wrapper cbi-tabs">';
        foreach (TranslationInventory::TYPES as $key => $label) {
            printf('<a href="%s" class="nav-tab%s">%s</a>', esc_url($url(['type' => $key, 'status' => null, 'cat' => null, 'instock' => null, 'paged' => null])), $key === $type ? ' nav-tab-active' : '', esc_html($label));
        }
        if (count($languages) > 1) {
            echo '<span class="cbi-tabs-right">';
            foreach ($languages as $l) {
                printf('<a class="button%s" href="%s">%s</a> ', $l->code === $language->code ? ' button-primary' : '', esc_url($url(['lang' => $l->code, 'paged' => null])), esc_html($l->name));
            }
            echo '</span>';
        }
        echo '</nav>';

        $done = (int) ($counts[TranslationStatus::TRANSLATED] ?? 0);
        $sum = array_sum($counts);
        echo '<div class="cbi-progress-row">';
        AdminUi::progress($done, $sum, sprintf('%s · %s', $language->name, TranslationInventory::TYPES[$type]));
        echo '</div>';

        // Status filter with counts.
        echo '<ul class="subsubsub">';
        $filters = ['' => ['All', $sum], TranslationStatus::MISSING => ['Missing', $counts[TranslationStatus::MISSING] ?? 0], TranslationStatus::OUTDATED => ['Outdated', $counts[TranslationStatus::OUTDATED] ?? 0], TranslationStatus::TRANSLATED => ['Translated', $done]];
        $links = [];
        foreach ($filters as $key => [$label, $count]) {
            $links[] = sprintf('<li><a href="%s"%s>%s <span class="count">(%d)</span></a></li>', esc_url($url(['status' => $key ?: null, 'paged' => null])), $key === $status ? ' class="current"' : '', esc_html($label), (int) $count);
        }
        echo implode(' | ', $links) . '</ul>';

        // Search + filters.
        echo '<form method="get" class="cbi-filters">';
        foreach (['page' => self::SLUG, 'type' => $type, 'lang' => $language->code, 'status' => $status] as $k => $v) {
            printf('<input type="hidden" name="%s" value="%s">', esc_attr($k), esc_attr($v));
        }
        if ($type === 'product') {
            wp_dropdown_categories(['taxonomy' => 'product_cat', 'name' => 'cat', 'selected' => $category, 'show_option_all' => 'All categories', 'hierarchical' => true, 'hide_empty' => false, 'value_field' => 'term_id']);
            printf('<label class="cbi-check"><input type="checkbox" name="instock" value="1"%s> In stock only</label>', checked($inStock, true, false));
        }
        printf('<input type="search" name="s" value="%s" placeholder="Search Portuguese text">', esc_attr($search));
        submit_button('Filter', 'secondary', '', false);
        echo '</form>';

        $this->pagination($page, $pages, $total, $url);

        // Editable table.
        echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '">';
        printf('<input type="hidden" name="action" value="%s"><input type="hidden" name="type" value="%s"><input type="hidden" name="lang" value="%s"><input type="hidden" name="back" value="%s">', esc_attr(self::NONCE), esc_attr($type), esc_attr($language->code), esc_attr($url(['paged' => $page])));
        wp_nonce_field(self::NONCE);
        echo '<table class="widefat cbi-table"><thead><tr>';
        if ($type !== 'page') {
            echo '<th class="cbi-col-thumb"></th>';
        }
        echo '<th class="cbi-col-source">Portuguese</th><th class="cbi-col-status">Status</th>';
        foreach (TranslatableFields::FIELDS[$type] as [$label]) {
            echo '<th>' . esc_html($language->name . ' · ' . $label) . '</th>';
        }
        echo '</tr></thead><tbody>';
        foreach ($rows as $row) {
            echo '<tr>';
            if ($type !== 'page') {
                $thumb = $row['thumb'] > 0 ? wp_get_attachment_image_url($row['thumb'], 'thumbnail') : '';
                echo '<td class="cbi-col-thumb">' . ($thumb ? '<img src="' . esc_url($thumb) . '" alt="" loading="lazy">' : '<span class="cbi-thumb-empty"></span>') . '</td>';
            }
            $name = $row['sources']['name'] ?? $row['sources']['title'] ?? '';
            printf('<td class="cbi-col-source"><a class="cbi-source-name" href="%s">%s</a><span class="cbi-meta">%s</span></td>', esc_url($row['edit']), esc_html($name), esc_html($row['meta']));
            echo '<td class="cbi-col-status">' . StatusBadge::html($row['status']) . ($row['updated_by'] === 'claude' ? '<span class="cbi-meta">AI · review</span>' : '') . '</td>';
            foreach (TranslatableFields::FIELDS[$type] as $field => [$label, $multiline]) {
                $name = sprintf('rows[%d][%s]', $row['id'], $field);
                $value = $row['values'][$field] ?? '';
                $source = (string) ($row['sources'][$field] ?? '');
                echo '<td>';
                if ($multiline) {
                    printf('<textarea name="%s" rows="2" placeholder="%s">%s</textarea>', esc_attr($name), esc_attr($source === '' ? '—' : wp_trim_words(wp_strip_all_tags($source), 18)), esc_textarea($value));
                } else {
                    printf('<input type="text" name="%s" value="%s" placeholder="%s">', esc_attr($name), esc_attr($value), esc_attr($source));
                }
                echo '</td>';
            }
            echo '</tr>';
        }
        if ($rows === []) {
            echo '<tr><td colspan="5" class="cbi-empty">Nothing to show for this filter.</td></tr>';
        }
        echo '</tbody></table>';
        echo '<div class="cbi-savebar"><span>Changes are saved for this page only.</span>';
        submit_button('Save changes', 'primary', 'submit', false);
        echo '</div></form>';

        $this->pagination($page, $pages, $total, $url);
        AdminUi::footer();
    }

    private function pagination(int $page, int $pages, int $total, callable $url): void
    {
        echo '<div class="tablenav"><div class="tablenav-pages"><span class="displaying-num">' . esc_html(sprintf('%d items', $total)) . '</span>';
        if ($pages > 1) {
            echo paginate_links(['base' => $url(['paged' => '%#%']), 'format' => '', 'current' => $page, 'total' => $pages, 'prev_text' => '‹', 'next_text' => '›']); // phpcs:ignore WordPress.Security.EscapeOutput -- core output
        }
        echo '</div></div>';
    }

    private function type(string $type): string
    {
        return array_key_exists($type, TranslationInventory::TYPES) ? $type : 'product';
    }
}
