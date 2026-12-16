<?php
declare(strict_types=1);
namespace JaamStore\Admin;
final class MetaBoxes
{
    const SERVICES = [
        'template-contact.php' => 'contact_page',
        'template-licenses.php' => 'licenses',
        'template-faq.php' => 'faq',
        'template-terms.php' => 'terms',
    ];
    public static function boot(): void
    {
        add_action('add_meta_boxes', function (): void {
            foreach (
                [
                    'product' => 'تنظیمات نمایشی و مشخصات جم استور',
                    'post' => 'تنظیمات مقاله جم استور',
                    'page' => 'خدمات مشتریان جم استور',
                ]
                as $type => $label
            ) {
                add_meta_box(
                    'jaam-meta',
                    $label,
                    function (\WP_Post $post): void {
                        wp_nonce_field('jaam_meta', 'jaam_nonce');
                        foreach ($post->post_type === 'page' ? self::SERVICES : [$post->post_type] as $tab) {
                            self::form($tab, $post->ID);
                        }
                    },
                    $type,
                    $type === 'post' ? 'side' : 'normal',
                );
            }
        });
        add_action(
            'save_post',
            function (int $id, \WP_Post $post): void {
                if (
                    !in_array($post->post_type, ['product', 'post', 'page']) ||
                    wp_is_post_revision($id) ||
                    wp_is_post_autosave($id) ||
                    !current_user_can('edit_post', $id)
                ) {
                    return;
                }
                $template = $_POST['page_template'] ?? '';
                if (!is_string($template)) return;
                $tab =
                    $post->post_type === 'page'
                        ? self::SERVICES[basename($template)] ?? ''
                        : $post->post_type;
                self::save($tab, $id);
            },
            5,
            2,
        );
        add_action('product_cat_add_form_fields', function (): void {
            wp_nonce_field('jaam_meta', 'jaam_nonce');
            self::form('product_cat', 0);
        });
        add_action('product_cat_edit_form_fields', function (\WP_Term $term): void {
            echo '<tr><th>جم استور</th><td>';
            wp_nonce_field('jaam_meta', 'jaam_nonce');
            self::form('product_cat', $term->term_id);
            echo '</td></tr>';
        });
        foreach (['created', 'edited'] as $event) {
            add_action($event . '_product_cat', function (int $id): void {
                if (current_user_can('edit_term', $id)) {
                    self::save('product_cat', $id);
                }
            });
        }
    }
    public static function form(string $tab, int $id): void
    {
        $values = Content::values($tab, $id);
        if ($tab === 'licenses' && !current_user_can('manage_options')) {
            unset($values['licenses']);
        }
        Panel::mount($tab, $values);
    }
    public static function save(string $tab, int $id): void
    {
        if (!$tab || !wp_verify_nonce($_POST['jaam_nonce'] ?? '', 'jaam_meta')) {
            return;
        }
        $raw = $_POST['jaam_fields'][$tab] ?? '';
        if (!is_string($raw)) {
            return;
        }
        $data = json_decode(wp_unslash($raw), true);
        if (!is_array($data)) {
            return;
        }
        foreach (Schema::clean(Schema::fields($tab), $data) as $key => $v) {
            if (!array_key_exists($key, $data)) {
                continue;
            }
            if ($key === 'licenses' && !current_user_can('manage_options')) {
                continue;
            }
            update_metadata($tab === 'product_cat' ? 'term' : 'post', $id, '_jaam_' . $key, wp_slash($v));
        }
    }
    public static function minutes(int $id): int
    {
        return (int) get_post_meta($id, '_jaam_reading_time', true) ?:
            max(
                1,
                (int) ceil(
                    count(
                        preg_split(
                            '/\s+/u',
                            wp_strip_all_tags(preg_replace('~</(?:p|li|h[1-6]|div)>|<br\s*/?>~i', ' ', get_post_field('post_content', $id))),
                            -1,
                            PREG_SPLIT_NO_EMPTY,
                        ),
                    ) / 200,
                ),
            );
    }
}
