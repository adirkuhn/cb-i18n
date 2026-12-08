<?php

namespace CbI18n\WordPress;

use CbI18n\Infrastructure\TranslationRepository;
use CbI18n\Language;
use CbI18n\LanguageRegistry;
use CbI18n\TranslationStatus;

/**
 * Translations → Overview: one card per language with progress, what still
 * needs work, quick links and a go-live checklist.
 */
final class OverviewPage
{
    public const SLUG = 'cb-i18n';

    public function __construct(
        private readonly LanguageRegistry $registry,
        private readonly TranslationRepository $repository,
        private readonly TranslationInventory $inventory,
    ) {
    }

    public function render(): void
    {
        AdminUi::header('Translations', 'Language versions of the shop. Products keep one record and one stock; only the texts are translated.');
        $languages = $this->registry->extra();
        if ($languages === []) {
            AdminUi::notice('No extra languages yet. Add one under Translations → Languages.', 'warning');
            AdminUi::footer();
            return;
        }
        echo '<div class="cbi-cards">';
        foreach ($languages as $language) {
            $this->card($language);
        }
        echo '</div>';
        AdminUi::footer();
    }

    private function card(Language $language): void
    {
        $translate = fn(array $args) => add_query_arg($args + ['page' => TranslationListPage::SLUG, 'lang' => $language->code], admin_url('admin.php'));
        $summaries = [];
        foreach (TranslationInventory::TYPES as $type => $label) {
            $summaries[$type] = $this->inventory->summary($type, $language->code);
        }
        $themeTexts = $this->repository->fields('theme_mod', 0, $language->code);
        $pluginTexts = array_filter((array) (get_option(PluginTextTranslator::OPTION, [])[$language->code] ?? []), fn($v) => trim((string) $v) !== '');
        $homeCopy = (int) $this->repository->value('page', (int) get_option('page_on_front'), 'copy', $language->code);
        $copies = count($this->repository->translatedObjects('page', 'copy', $language->code));

        echo '<section class="cbi-card">';
        printf('<h2>%s <code>/%s/</code>%s</h2>', esc_html($language->name), esc_html($language->code), AdminUi::stateBadge($language->state));
        printf('<p class="cbi-sub">Locale %s · %s</p>', esc_html($language->locale), $language->state === Language::OFF ? 'not reachable' : '<a href="' . esc_url(home_url('/' . $language->code . '/')) . '" target="_blank">View site</a>');

        echo '<h3>Progress</h3>';
        foreach (TranslationInventory::TYPES as $type => $label) {
            AdminUi::progress($summaries[$type]['translated'], $summaries[$type]['total'], $label);
        }
        AdminUi::progress(count($themeTexts), count(ThemeTextTranslator::MODS), 'Theme texts');

        echo '<h3>Needs attention</h3><div class="cbi-links">';
        foreach (TranslationInventory::TYPES as $type => $label) {
            foreach ([TranslationStatus::MISSING => 'missing', TranslationStatus::OUTDATED => 'outdated'] as $status => $word) {
                $count = $summaries[$type][$status];
                if ($count > 0) {
                    printf('<a class="button" href="%s">%d %s %s</a>', esc_url($translate(['type' => $type, 'status' => $status])), $count, esc_html(strtolower($label)), esc_html($word));
                }
            }
        }
        printf('<a class="button" href="%s">Review AI translations</a>', esc_url($translate(['type' => 'product'])));
        printf('<a class="button" href="%s">Site texts (%d plugin texts)</a>', esc_url(admin_url('admin.php?page=' . SiteTextsPage::SLUG)), count($pluginTexts));
        echo '</div>';

        echo '<h3>Go-live checklist</h3><ul class="cbi-checklist">';
        $products = $summaries['product'];
        $this->check($products['total'] > 0 && $products['missing'] === 0, sprintf('All products have a name (%d missing)', $products['missing']));
        $this->check($summaries['product_cat']['missing'] <= 2, sprintf('Categories translated (%d missing)', $summaries['product_cat']['missing']));
        $this->check($homeCopy > 0, $homeCopy > 0 ? sprintf('Homepage copy exists (<a href="%s">edit</a>) · %d page copies', esc_url((string) get_edit_post_link($homeCopy)), $copies) : 'Homepage copy: open the homepage and use “Create copy”');
        $this->check(count($themeTexts) >= count(ThemeTextTranslator::MODS), 'Theme texts translated');
        $this->check(false, 'Rebuild the FiboSearch index (WooCommerce → FiboSearch → Indexer)');
        $this->check(false, 'Test order through /' . $language->code . '/ (then refund)');
        $this->check($language->state === Language::LIVE, $language->state === Language::LIVE ? 'Live for visitors' : 'Switch to Live under Languages');
        echo '</ul></section>';
    }

    /** @param string $html trusted markup built above */
    private function check(bool $done, string $html): void
    {
        printf('<li><span class="dashicons %s"></span><span>%s</span></li>', $done ? 'dashicons-yes-alt' : 'dashicons-marker', wp_kses_post($html));
    }
}
