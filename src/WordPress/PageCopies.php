<?php

namespace CbI18n\WordPress;

use CbI18n\Infrastructure\TranslationRepository;
use CbI18n\Language;
use CbI18n\LanguageRegistry;

/**
 * One copy of a content page per language (home, entregas, contato, ...).
 *
 * Copies are private pages, so they are never reachable or indexed at their
 * own address. On /nl/<page>/ the main query's page is swapped for its Dutch
 * copy; everything else (URL, queried object, WooCommerce page checks) keeps
 * pointing at the Portuguese page. Stored as ('page', pt id, 'copy', lang).
 */
final class PageCopies
{
    private const ACTION = 'cb_i18n_create_page_copy';
    private const SKIP_META = ['_edit_lock', '_edit_last', '_wp_old_slug', '_elementor_css', '_elementor_page_assets', '_elementor_element_cache'];

    private bool $swapped = false;

    public function __construct(private readonly LanguageRegistry $registry, private readonly TranslationRepository $repository)
    {
    }

    /** Front end, on a request in a non-default language. */
    public function registerFrontEnd(string $lang): void
    {
        add_filter('the_posts', function (mixed $posts, mixed $query) use ($lang): mixed {
            return $this->swapForCopy($posts, $query, $lang);
        }, 20, 2);
        add_filter('private_title_format', fn(string $format): string => $this->swapped ? '%s' : $format);
    }

    /** Admin: the "Language copies" box on pages and the create action. */
    public function registerAdmin(): void
    {
        add_action('add_meta_boxes_page', function (): void {
            add_meta_box('cb-i18n-page-copies', 'Language copies', [$this, 'renderBox'], 'page', 'side', 'default');
        });
        add_action('admin_post_' . self::ACTION, [$this, 'createCopy']);
    }

    public function swapForCopy(mixed $posts, mixed $query, string $lang): mixed
    {
        if (!$query instanceof \WP_Query || !$query->is_main_query() || !is_array($posts) || count($posts) !== 1) {
            return $posts;
        }
        $page = $posts[0];
        if (!$page instanceof \WP_Post || $page->post_type !== 'page') {
            return $posts;
        }
        $copy = $this->copyOf($page->ID, $lang);
        if ($copy === null) {
            return $posts;
        }
        $this->swapped = true;
        // WP_Query would take the queried object from the first post (the copy);
        // keep it on the original so is_page(), is_cart(), is_checkout() still match.
        $query->queried_object = $page;
        $query->queried_object_id = $page->ID;

        return [$copy];
    }

    public function renderBox(\WP_Post $post): void
    {
        $original = $this->originalOf($post->ID);
        if ($original !== null) {
            echo '<p>This is a language copy of <a href="' . esc_url(get_edit_post_link($original->ID)) . '">' . esc_html($original->post_title) . '</a>. Keep it <strong>Private</strong>: it is shown at the translated address only.</p>';
            return;
        }
        $languages = array_filter($this->registry->extra(), fn(Language $l) => $l->state !== Language::OFF);
        if ($languages === []) {
            echo '<p>No extra languages yet.</p>';
            return;
        }
        echo '<ul>';
        foreach ($languages as $language) {
            $copy = $this->copyOf($post->ID, $language->code);
            echo '<li><strong>' . esc_html($language->name) . ':</strong> ';
            if ($copy !== null) {
                echo '<a href="' . esc_url(get_edit_post_link($copy->ID)) . '">Edit copy</a>';
            } elseif ($post->post_status === 'publish') {
                $url = wp_nonce_url(add_query_arg(['action' => self::ACTION, 'post' => $post->ID, 'lang' => $language->code], admin_url('admin-post.php')), self::ACTION . $post->ID . $language->code);
                echo '<a class="button button-small" href="' . esc_url($url) . '">Create copy</a>';
            } else {
                echo 'publish this page first';
            }
            echo '</li>';
        }
        echo '</ul>';
    }

    public function createCopy(): void
    {
        $postId = (int) ($_GET['post'] ?? 0);
        $lang = sanitize_key((string) ($_GET['lang'] ?? ''));
        check_admin_referer(self::ACTION . $postId . $lang);
        $page = get_post($postId);
        $language = $this->registry->find($lang);
        if (!$page instanceof \WP_Post || $page->post_type !== 'page' || $language === null || $lang === LanguageRegistry::DEFAULT_CODE || !current_user_can('edit_post', $postId) || !current_user_can('publish_pages')) {
            wp_die('Cannot create this copy.', 403);
        }
        $existing = $this->copyOf($postId, $lang);
        if ($existing !== null) {
            wp_safe_redirect(get_edit_post_link($existing->ID, 'raw'));
            exit;
        }

        $copyId = wp_insert_post(wp_slash([
            'post_type' => 'page',
            'post_status' => 'private',
            // Same title to start with (visitors see it); translate it in the copy.
            'post_title' => $page->post_title,
            'post_content' => $page->post_content,
            'post_excerpt' => $page->post_excerpt,
            'post_author' => get_current_user_id(),
            'menu_order' => $page->menu_order,
            'comment_status' => 'closed',
            'ping_status' => 'closed',
        ]), true);
        if (is_wp_error($copyId)) {
            wp_die(esc_html($copyId->get_error_message()));
        }
        foreach (get_post_meta($postId) as $key => $values) {
            if (in_array($key, self::SKIP_META, true)) {
                continue;
            }
            foreach ($values as $value) {
                add_post_meta($copyId, $key, wp_slash(maybe_unserialize($value)));
            }
        }
        $this->repository->save('page', $postId, 'copy', $lang, (string) $copyId, null, 'user:' . get_current_user_id());

        wp_safe_redirect(get_edit_post_link($copyId, 'raw'));
        exit;
    }

    private function copyOf(int $pageId, string $lang): ?\WP_Post
    {
        $copyId = (int) $this->repository->value('page', $pageId, 'copy', $lang);
        $copy = $copyId > 0 ? get_post($copyId) : null;

        return $copy instanceof \WP_Post && $copy->post_type === 'page' && in_array($copy->post_status, ['private', 'publish'], true) ? $copy : null;
    }

    private function originalOf(int $copyId): ?\WP_Post
    {
        foreach ($this->registry->extra() as $language) {
            $originalId = $this->repository->objectIdByValue('page', 'copy', $language->code, (string) $copyId);
            if ($originalId !== null) {
                $original = get_post($originalId);
                return $original instanceof \WP_Post ? $original : null;
            }
        }

        return null;
    }
}
