<?php
declare(strict_types=1);

namespace JaamStoreCore\Meta;

/**
 * Hook registration for meta saving (core owns storage; the theme
 * only renders the classic metabox forms). Save errors/warnings are
 * stashed in a short transient so the metabox can show the Persian
 * summary next to the fields after the redirect.
 */
final class MetaService
{
    public static function register(): void
    {
        if (!function_exists('add_action')) {
            return;
        }
        add_action('init', [self::class, 'registerMeta']);
        add_action('save_post', [self::class, 'onSavePost'], 20, 2);
        add_action('created_product_cat', [self::class, 'onSaveTerm']);
        add_action('edited_product_cat', [self::class, 'onSaveTerm']);
    }

    /**
     * register_post_meta/register_term_meta with sanitize + auth
     * callbacks (fix round 1): direct meta writes are validated,
     * REST-hidden, capability-checked.
     */
    public static function registerMeta(): void
    {
        foreach (MetaRegistry::definitions() as $key => $def) {
            $args = MetaRegistry::registrationArgs($key);
            if ('term' === ($def['context'] ?? '')) {
                if (function_exists('register_term_meta')) {
                    register_term_meta('product_cat', $key, $args);
                }
            } elseif (function_exists('register_post_meta')) {
                $postType = match ($def['context'] ?? '') {
                    'product' => 'product',
                    'post' => 'post',
                    default => 'page',
                };
                register_post_meta($postType, $key, $args);
            }
        }
    }

    public static function onSavePost(int $postId, mixed $post = null): void
    {
        $input = self::input();
        if (null === $input) {
            return;
        }
        $postType = is_object($post) && isset($post->post_type)
            ? (string) $post->post_type
            : (function_exists('get_post_type') ? (string) get_post_type($postId) : '');
        $result = (new MetaSaver())->savePost($postId, $postType, $input, [
            'page_template' => function_exists('get_page_template_slug')
                ? (string) get_page_template_slug($postId) : '',
            'nonce' => self::nonce(),
            'autosave' => defined('DOING_AUTOSAVE') && DOING_AUTOSAVE,
            'is_revision' => 'revision' === $postType
                || (function_exists('wp_is_post_revision') && (bool) wp_is_post_revision($postId)),
        ]);
        self::stash('post', $postId, $result);
    }

    public static function onSaveTerm(int $termId): void
    {
        $input = self::input();
        if (null === $input) {
            return;
        }
        $result = (new MetaSaver())->saveTerm($termId, $input, [
            'nonce' => self::nonce(),
            'autosave' => false,
            'is_revision' => false,
        ]);
        self::stash('term', $termId, $result);
    }

    /** @return array<string,mixed>|null null when our form was not submitted */
    private static function input(): ?array
    {
        if (!isset($_POST[MetaSaver::INPUT_FIELD]) || !is_array($_POST[MetaSaver::INPUT_FIELD])) {
            return null;
        }
        $raw = function_exists('wp_unslash')
            ? wp_unslash($_POST[MetaSaver::INPUT_FIELD])
            : $_POST[MetaSaver::INPUT_FIELD];
        return is_array($raw) ? $raw : null;
    }

    private static function nonce(): string
    {
        $nonce = $_POST[MetaSaver::NONCE_FIELD] ?? '';
        if (function_exists('wp_unslash')) {
            $nonce = wp_unslash($nonce);
        }
        return is_string($nonce) ? $nonce : '';
    }

    private static function stash(string $type, int $objectId, array $result): void
    {
        if (([] === $result['errors'] && [] === $result['warnings'])
            || !function_exists('set_transient')
            || !function_exists('get_current_user_id')) {
            return;
        }
        set_transient(
            'jaam_meta_result_' . get_current_user_id() . '_' . $type . '_' . $objectId,
            ['errors' => $result['errors'], 'warnings' => $result['warnings']],
            120
        );
    }

    /**
     * Consume stashed save errors/warnings for the metabox summary.
     * $type separates post/term ids (term 5 never lands on product
     * 5). Theme interface: takeResult($id, 'post'|'term').
     */
    public static function takeResult(int $objectId, string $type = 'post'): array
    {
        if (!function_exists('get_transient') || !function_exists('get_current_user_id')) {
            return ['errors' => [], 'warnings' => []];
        }
        $key = 'jaam_meta_result_' . get_current_user_id() . '_' . $type . '_' . $objectId;
        $value = get_transient($key);
        if (function_exists('delete_transient')) {
            delete_transient($key);
        }
        return is_array($value)
            ? ['errors' => $value['errors'] ?? [], 'warnings' => $value['warnings'] ?? []]
            : ['errors' => [], 'warnings' => []];
    }
}
