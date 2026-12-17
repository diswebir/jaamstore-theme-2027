<?php
declare(strict_types=1);

namespace JaamStore\Setup;

/**
 * Zero Gutenberg matrix (step 1 §4, rows 1–6 and 9) and the professional
 * Persian classic editor (§4.1). Row 7 (front asset dequeue) lives in
 * Enqueue; row 8 (classic cart / two-mode checkout) in WooCompat.
 *
 * No Classic Editor / Disable Gutenberg plugin is involved: every
 * surface is closed with core filters at priority 100 so a plugin
 * re-enabling the block editor at a lower priority cannot win.
 */
final class ClassicMode
{
    /** Post types whose admin screens are block-only and stay hidden. */
    private const HIDDEN_BLOCK_TYPES = ['wp_block', 'wp_template', 'wp_template_part'];

    public static function register(): void
    {
        // Row 1+2: posts, pages, every CPT and WooCommerce products.
        // WooCommerce 11.3.2 has no separate product-editor filter
        // (verified against the pinned source); product editing follows
        // the post-type path, so these two filters cover it. No guessed
        // filter name is invented.
        add_filter('use_block_editor_for_post_type', '__return_false', 100);
        add_filter('use_block_editor_for_post', '__return_false', 100);
        add_filter('gutenberg_can_edit_post', '__return_false', 100);
        add_filter('gutenberg_can_edit_post_type', '__return_false', 100);

        // Row 3: classic widgets screen. Note the filter name is NOT
        // use_block_editor_for_* (README C2).
        add_filter('use_widgets_block_editor', '__return_false', 100);

        // Row 5, pinned WP 7.2 semantics (script-loader.php:3035-3051):
        // should_load_separate_core_block_assets=false means "load ALL
        // core block assets whether rendered or not"; true means
        // on-demand, per rendered block. A classic theme in 7.2 gets
        // true at priority 0 from
        // wp_load_classic_theme_block_styles_on_demand(). We pin true
        // explicitly (and the matching on-demand filter) so nothing is
        // enqueued for blocks that never render; the explicit Enqueue
        // deregister list then removes the per-block handles of any
        // legacy block content that does render (row 9 stays readable
        // without block CSS/JS).
        add_filter('should_load_separate_core_block_assets', '__return_true', 100);
        add_filter('should_load_block_assets_on_demand', '__return_true', 100);

        // Row 5: no core block patterns are offered.
        add_action('after_setup_theme', [self::class, 'remove_pattern_support'], 20);
    }

    /** Admin-only surfaces; called by Bootstrap only under is_admin(). */
    public static function register_admin(): void
    {
        // Row 4+5: hide Site Editor / Patterns / synced-pattern menus.
        add_action('admin_menu', [self::class, 'hide_block_menus'], 999);

        // Row 4+5: direct access is blocked with a clear Persian
        // message instead of a white screen or a raw error.
        add_action('admin_init', [self::class, 'block_direct_access']);

        // Row 6: no block-directory install suggestions in admin.
        remove_action('enqueue_block_editor_assets', 'wp_enqueue_editor_block_directory_assets');

        // §4.1 TinyMCE: editor stylesheet + second toolbar row open +
        // the theme's table plugin (WP 7.2 bundles no table plugin).
        add_action('admin_init', [self::class, 'editor_style']);
        add_filter('mce_buttons_2', [self::class, 'toolbar_row_two']);
        add_filter('tiny_mce_before_init', [self::class, 'tinymce_init']);
        add_filter('mce_external_plugins', [self::class, 'tinymce_external_plugins']);
    }

    public static function remove_pattern_support(): void
    {
        remove_theme_support('core-block-patterns');
    }

    public static function hide_block_menus(): void
    {
        remove_submenu_page('themes.php', 'site-editor.php');
        remove_submenu_page('themes.php', 'edit.php?post_type=wp_block');
        foreach (self::HIDDEN_BLOCK_TYPES as $type) {
            remove_menu_page('edit.php?post_type=' . $type);
        }
    }

    /**
     * Pure routing decision for block_direct_access() (JS-P1-T13
     * automation share): site-editor.php always; list/new screens of
     * hidden block types; and post.php?action=edit for an existing
     * hidden-type post (the edit surface round 1 left open).
     */
    public static function is_blocked_admin_screen(
        string $pagenow,
        string $post_type,
        string $edited_post_type
    ): bool {
        if ('site-editor.php' === $pagenow) {
            return true;
        }
        if (in_array($pagenow, ['edit.php', 'post-new.php'], true)) {
            return in_array($post_type, self::HIDDEN_BLOCK_TYPES, true);
        }
        if ('post.php' === $pagenow) {
            return in_array($edited_post_type, self::HIDDEN_BLOCK_TYPES, true);
        }
        return false;
    }

    public static function block_direct_access(): void
    {
        global $pagenow;

        // Read-only routing checks; no state changes, no nonce needed.
        $type = isset($_GET['post_type']) ? sanitize_key(wp_unslash($_GET['post_type'])) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        $edited_type = '';
        if ('post.php' === $pagenow && isset($_GET['post'])) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
            $post_id = absint(wp_unslash($_GET['post'])); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
            $edited_type = $post_id > 0 ? (string) get_post_type($post_id) : '';
        }

        if (!self::is_blocked_admin_screen((string) $pagenow, $type, $edited_type)) {
            return;
        }

        // No phase-2 panel promise (merchant D4): until the panel
        // exists the message names only the classic editor.
        wp_die(
            esc_html__('ویرایشگر بلوکی و ویرایشگر سایت در قالب جم استور غیرفعال‌اند. همه ویرایش‌ها از ویرایشگر کلاسیک انجام می‌شود.', 'jaamstore'),
            esc_html__('دسترسی غیرمجاز', 'jaamstore'),
            ['response' => 403]
        );
    }

    /**
     * Editor stylesheet is owned by the step-2 design system
     * (assets/css/editor-style.css, Vazirmatn + RTL + line-height 2).
     * Wiring only: registered when the file exists so a missing step-2
     * asset never 404s inside TinyMCE.
     */
    public static function editor_style(): void
    {
        // Fix round 1 (agent B): editor bundle inlines fonts+tokens
        // conditionally; while the font file is absent the -nofont
        // variant has no @font-face, so TinyMCE never requests a
        // missing font. Fix round 2 (agent A): the fallback is complete
        // in BOTH font states — previously font-present fell back to
        // editor-style.css alone (tokens only, silently fontless) and
        // font-absent loaded no editor style at all. The editor has no
        // README §7 route cap, so the three-file fallback is in budget;
        // fonts.css joins only when the font file exists (no 404).
        $bundle = Enqueue::bundlePath('editor');
        if (is_readable(get_template_directory() . '/' . $bundle)) {
            add_editor_style(self::versioned_editor_style($bundle));
            return;
        }
        if (Enqueue::fontPresent()
            && is_readable(get_template_directory() . '/assets/css/fonts.css')) {
            add_editor_style(self::versioned_editor_style('assets/css/fonts.css'));
        }
        if (is_readable(get_template_directory() . '/assets/css/tokens.css')) {
            add_editor_style(self::versioned_editor_style('assets/css/tokens.css'));
        }
        if (is_readable(get_template_directory() . '/assets/css/editor-style.css')) {
            add_editor_style(self::versioned_editor_style('assets/css/editor-style.css'));
        }
    }

    /**
     * Cache-busted editor stylesheet URL (fix round 3, WP-woo #10):
     * add_editor_style() with a relative path emits an unversioned
     * URL, so after a theme upgrade the admin browser can keep the
     * stale editor CSS. An absolute URL with ?ver=filemtime is
     * passed through get_editor_stylesheets() as an external style
     * (a relative path with a query string would fail its
     * file_exists check and be dropped).
     */
    private static function versioned_editor_style(string $relative): string
    {
        $path = get_template_directory() . '/' . $relative;
        $version = is_readable($path) ? (string) filemtime($path) : Enqueue::ASSET_VERSION;
        return get_template_directory_uri() . '/' . $relative . '?ver=' . $version;
    }

    /**
     * Second toolbar row (§4.1): headings (article TOC is built from
     * H2/H3), text colour, paste-as-text, table, lists and alignments.
     * Existing buttons are kept; missing ones are appended once. The
     * 'table' button is provided by tinymce_external_plugins() below —
     * a button without its plugin would be inert. No block button is
     * ever added. Add-media / classic gallery stay.
     *
     * @param string[] $buttons
     * @return string[]
     */
    public static function toolbar_row_two(array $buttons): array
    {
        $wanted = [
            'formatselect',
            'forecolor',
            'pastetext',
            'table',
            'bullist',
            'numlist',
            'removeformat',
            'charmap',
            'outdent',
            'indent',
            'undo',
            'redo',
            'wp_help',
        ];
        foreach ($wanted as $button) {
            if (!in_array($button, $buttons, true)) {
                $buttons[] = $button;
            }
        }
        return $buttons;
    }

    /**
     * The theme's minimal TinyMCE table plugin (assets/js/
     * tinymce-table.js): WordPress 7.2 ships no table plugin, so §4.1's
     * table button needs this external plugin to do anything.
     *
     * @param array<string,string> $plugins
     * @return array<string,string>
     */
    public static function tinymce_external_plugins(array $plugins): array
    {
        $plugin = get_template_directory() . '/assets/js/tinymce-table.js';
        if (is_readable($plugin)) {
            // ?ver=filemtime: no stale table plugin after upgrade
            // (fix round 3, WP-woo #10).
            $plugins['jaamtable'] = get_template_directory_uri()
                . '/assets/js/tinymce-table.js?ver=' . (string) filemtime($plugin);
        }
        return $plugins;
    }

    /**
     * @param array<string,mixed> $init
     * @return array<string,mixed>
     */
    public static function tinymce_init(array $init): array
    {
        // Second row visible by default instead of behind the toggle.
        $init['wordpress_adv_hidden'] = false;
        // Persian editing is RTL regardless of the admin locale choice.
        $init['directionality'] = 'rtl';
        return $init;
    }
}
