<?php
declare(strict_types=1);
namespace JaamStore\Navigation;

use JaamStore\Bootstrap;

/**
 * Builds the mega-menu model from the panel's header tab and caches it in a
 * transient (invalidated on panel save, post save and term changes so the
 * performance checklist's "cached megamenu" requirement holds).
 *
 * Resolution order per group:
 *  - blog groups in auto mode  → dynamic «موضوعات» + «آخرین مقالات» columns;
 *  - auto mode with a parent   → one column per direct child category
 *                                («بدون محصول» note for empty children);
 *  - configured columns        → the panel's manual columns;
 *  - nothing                   → empty columns; the promo card still renders.
 */
final class MegaMenuResolver
{
    private const TRANSIENT = 'jaam_mega_menu_v1';

    public static function boot(): void
    {
        foreach (['added_option', 'updated_option', 'deleted_option'] as $hook) {
            add_action($hook, static function (string $key): void {
                if ($key === 'jaam_header') self::flush();
            });
        }
        add_action('save_post', static function (): void {
            self::flush();
        });
        foreach (['created_term', 'edited_term', 'delete_term'] as $hook) {
            add_action($hook, static function (): void {
                self::flush();
            });
        }
    }

    public static function flush(): void
    {
        delete_transient(self::TRANSIENT);
    }

    /** @return list<array<string, mixed>> */
    public static function groups(): array
    {
        $cached = get_transient(self::TRANSIENT);
        if (is_array($cached)) {
            return $cached;
        }
        $groups = self::resolve();
        set_transient(self::TRANSIENT, $groups, WEEK_IN_SECONDS);

        return $groups;
    }

    /** @return list<array<string, mixed>> */
    private static function resolve(): array
    {
        $header = Bootstrap::settings('header');
        $rows = is_array($header['mega'] ?? null) ? $header['mega'] : [];
        $emptyNote = !array_key_exists('empty_note', $header) || !empty($header['empty_note']);
        $out = [];
        foreach ($rows as $row) {
            if (!is_array($row) || trim((string) ($row['title'] ?? '')) === '') {
                continue;
            }
            $url = (string) ($row['url'] ?? '');
            $style = sanitize_key((string) ($row['style'] ?? ''));
            $id = $style !== '' && $style !== 'promo' ? preg_replace('/^promo-/', '', $style) : 'group-' . (count($out) + 1);
            $blog = self::isBlogUrl($url);
            $mode = ($row['mode'] ?? 'auto') === 'manual' ? 'manual' : 'auto';
            $columns = self::columns($row, $mode, $blog, $emptyNote);
            $promoTitle = trim((string) ($row['promo'] ?? '')) !== '' ? (string) $row['promo'] : (string) $row['title'];
            $destination = trim((string) ($row['destination'] ?? '')) !== '' ? (string) $row['destination'] : $url;
            $out[] = [
                'id' => (string) $id,
                'title' => (string) $row['title'],
                'icon' => sanitize_key((string) ($row['icon'] ?? 'chevron-down')),
                'style' => $style,
                'url' => $url,
                'blog' => $blog,
                'bar' => !array_key_exists('bar', $row) || !empty($row['bar']),
                'columns' => $columns,
                'promo' => [
                    'label' => trim((string) ($row['badge'] ?? '')),
                    'title' => $promoTitle,
                    'image' => (string) ($row['image'] ?? ''),
                    'href' => $destination,
                ],
            ];
        }

        return $out;
    }

    private static function isBlogUrl(string $url): bool
    {
        $path = (string) wp_parse_url($url, PHP_URL_PATH);
        $path = rtrim(rawurldecode($path), '/');

        return (bool) preg_match('~(?:^|/)(?:blog|news)(?:/|$)~u', $path);
    }

    /** @return list<array<string, mixed>> */
    private static function columns(array $row, string $mode, bool $blog, bool $emptyNote): array
    {
        $configured = self::configured(is_array($row['columns'] ?? null) ? $row['columns'] : []);
        if ($blog && $mode === 'auto') {
            return self::journalColumns();
        }
        $parent = (int) ($row['parent'] ?? 0);
        if ($mode === 'auto' && $parent > 0) {
            $children = self::childColumns($parent, $emptyNote);
            if ($children !== []) {
                return $children;
            }
        }
        if ($configured !== []) {
            return $configured;
        }
        if ($blog) {
            return self::journalColumns();
        }

        return [];
    }

    /** @return list<array<string, mixed>> */
    private static function configured(array $cols): array
    {
        $out = [];
        foreach ($cols as $col) {
            if (!is_array($col) || trim((string) ($col['title'] ?? '')) === '') {
                continue;
            }
            $links = [];
            foreach (is_array($col['links'] ?? null) ? $col['links'] : [] as $link) {
                if (!is_array($link)) {
                    continue;
                }
                $title = trim((string) ($link['title'] ?? ''));
                $url = trim((string) ($link['url'] ?? ''));
                $termId = (int) ($link['category'] ?? 0);
                $pageId = (int) ($link['page'] ?? 0);
                if ($termId > 0) {
                    $term = get_term($termId, 'product_cat');
                    if ($term instanceof \WP_Term) {
                        $link = $url !== '' ? $url : get_term_link($term);
                        if (!is_wp_error($link)) {
                            $url = (string) $link;
                        }
                        $title = $title !== '' ? $title : $term->name;
                    }
                }
                if ($pageId > 0) {
                    $page = get_post($pageId);
                    if ($page instanceof \WP_Post && $page->post_status === 'publish') {
                        $url = $url !== '' ? $url : (string) get_permalink($page);
                        $title = $title !== '' ? $title : get_the_title($page);
                    }
                }
                if ($title === '' || $url === '') {
                    continue;
                }
                $links[] = ['title' => $title, 'url' => $url, 'empty' => false];
            }
            $out[] = ['title' => (string) $col['title'], 'href' => '', 'links' => $links, 'empty' => false];
        }

        return $out;
    }

    /** @return list<array<string, mixed>> */
    private static function childColumns(int $parent, bool $emptyNote): array
    {
        $children = get_terms([
            'taxonomy' => 'product_cat',
            'parent' => $parent,
            'hide_empty' => false,
            'orderby' => 'menu_order name',
            'order' => 'ASC',
            'number' => 6,
        ]);
        if (is_wp_error($children) || $children === []) {
            return [];
        }
        $out = [];
        foreach ($children as $child) {
            $href = get_term_link($child);
            $href = is_wp_error($href) ? '' : $href;
            $grand = get_terms([
                'taxonomy' => 'product_cat',
                'parent' => $child->term_id,
                'hide_empty' => false,
                'orderby' => 'menu_order name',
                'order' => 'ASC',
                'number' => 14,
            ]);
            $links = [];
            if (!is_wp_error($grand)) {
                foreach ($grand as $leaf) {
                    $leafHref = get_term_link($leaf);
                    if (is_wp_error($leafHref)) {
                        continue;
                    }
                    $links[] = [
                        'title' => $leaf->name,
                        'url' => $leafHref,
                        'empty' => $emptyNote && (int) $leaf->count === 0,
                    ];
                }
            }
            if ($links === []) {
                // Childless subcategory: link to itself, with the empty note.
                $links[] = [
                    'title' => $child->name,
                    'url' => $href,
                    'empty' => $emptyNote && (int) $child->count === 0,
                ];
            }
            $out[] = [
                'title' => $child->name,
                'href' => $href,
                'links' => $links,
                'empty' => false,
            ];
        }

        return $out;
    }

    /** @return list<array<string, mixed>> */
    private static function journalColumns(): array
    {
        $columns = [];
        $topics = get_categories([
            'taxonomy' => 'category',
            'hide_empty' => false,
            'number' => 6,
            'orderby' => 'count',
            'order' => 'DESC',
        ]);
        $topicLinks = [];
        foreach ($topics as $topic) {
            $href = get_category_link($topic);
            if ($href === null || $href === false || is_wp_error($href)) {
                continue;
            }
            $topicLinks[] = ['title' => $topic->name, 'url' => (string) $href, 'empty' => false];
        }
        if ($topicLinks !== []) {
            $columns[] = ['title' => 'موضوعات', 'href' => '', 'links' => $topicLinks, 'empty' => false];
        }
        $posts = get_posts([
            'numberposts' => 4,
            'post_status' => 'publish',
            'orderby' => 'date',
            'order' => 'DESC',
        ]);
        $postLinks = [];
        foreach ($posts as $post) {
            $postLinks[] = ['title' => get_the_title($post), 'url' => (string) get_permalink($post), 'empty' => false];
        }
        if ($postLinks !== []) {
            $columns[] = ['title' => 'آخرین مقالات', 'href' => '', 'links' => $postLinks, 'empty' => false];
        }

        return $columns;
    }
}
