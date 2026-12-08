<?php

namespace CbI18n\WordPress;

/**
 * Translations → Site texts: theme option texts and plugin setting texts.
 */
final class SiteTextsPage
{
    public const SLUG = 'cb-i18n-texts';

    public function __construct(private readonly ThemeTextTranslator $themeTexts, private readonly PluginTextTranslator $pluginTexts)
    {
    }

    public function render(): void
    {
        AdminUi::header('Site texts', 'Texts typed into the theme options and into plugin settings, which translation files cannot reach.');
        if (isset($_GET['saved'])) {
            AdminUi::notice('Saved.', 'success');
        }
        $tab = ($_GET['tab'] ?? '') === 'plugins' ? 'plugins' : 'theme';
        echo '<nav class="nav-tab-wrapper cbi-tabs">';
        foreach (['theme' => 'Theme texts', 'plugins' => 'Plugin texts'] as $key => $label) {
            printf('<a class="nav-tab%s" href="%s">%s</a>', $key === $tab ? ' nav-tab-active' : '', esc_url(add_query_arg(['page' => self::SLUG, 'tab' => $key], admin_url('admin.php'))), esc_html($label));
        }
        echo '</nav><div class="cbi-section">';
        $tab === 'plugins' ? $this->pluginTexts->render() : $this->themeTexts->render();
        echo '</div>';
        AdminUi::footer();
    }
}
