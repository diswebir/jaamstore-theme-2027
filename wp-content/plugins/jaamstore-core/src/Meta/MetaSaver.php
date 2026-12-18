<?php
declare(strict_types=1);

namespace JaamStoreCore\Meta;

/**
 * Secure meta saving (JS-P2-T26, T46).
 *
 * Guards, in order: autosave/revision never touches meta; nonce must
 * verify; the user must be able to edit that exact post/term;
 * unregistered keys are never written; sensitive fields (raw badge
 * code, map iframe) and guarded fields (terms/contact) sent by a
 * lesser role are IGNORED — previous value kept, rest of the save
 * proceeds, field reported in warnings[] (01 §7.1 field capability).
 * A field that fails validation is not written (previous value kept)
 * and its Persian error is reported; valid sibling fields still save.
 * Only keys present in the input are touched, so switching a page
 * template never wipes another template's data (JS-P2-T41).
 * Empty sensitive raw fields (trust-badge code, map iframe) mean
 * NO CHANGE server-side (fix-round-2 integration): the badge box
 * always renders empty because the stored value is an extracted
 * struct, so an unrelated save must never delete it. Deleting
 * needs the explicit clear flag `<key>_clear` = 1 in the same
 * input; a non-empty new value wins over the clear flag.
 *
 * WordPress calls go through injectable callables so unit tests run
 * without a WP bootstrap; production defaults use the real functions.
 */
final class MetaSaver
{
    public const NONCE_ACTION = 'jaamstore_meta_save';
    public const NONCE_FIELD = 'jaam_meta_nonce';
    public const INPUT_FIELD = 'jaam_meta';

    /** @var array<string,callable> */
    private array $deps;

    /** @param array<string,callable> $deps overrides for tests */
    public function __construct(array $deps = [])
    {
        $this->deps = $deps;
    }

    private function dep(string $name, callable $fallback): callable
    {
        return $this->deps[$name] ?? $fallback;
    }

    /**
     * @param array<string,mixed> $input raw jaam_meta[...] values
     * @param array{nonce?:string,autosave?:bool,is_revision?:bool} $request
     * @return array{saved:string[],errors:array<string,string[]>,warnings:string[],skipped:bool}
     */
    public function savePost(int $postId, string $postType, array $input, array $request): array
    {
        $context = match ($postType) {
            'product' => 'product',
            'post' => 'post',
            'page' => 'page',
            default => null,
        };
        if (null === $context) {
            return $this->result([], [], [], true);
        }
        $guard = $this->guard($request, 'edit_post', $postId);
        if (null !== $guard) {
            return $guard;
        }
        // Service-page boundary (T55): seller meta only on FAQ /
        // licenses pages; contact/terms/non-service denied even
        // if the meta-cap layer were bypassed.
        if ('page' === $context && isset($request['page_template'])) {
            $can = $this->dep('current_user_can', static fn (string $cap, int $id = 0): bool =>
                function_exists('current_user_can') && current_user_can($cap, $id));
            if (!$can('manage_options', 0)
                && !in_array(basename((string) $request['page_template']),
                    ['faq', 'licenses', 'page-faq.php', 'page-licenses.php',
                     'template-faq.php', 'template-licenses.php'], true)) {
                return $this->result([], ['_capability' => [
                    \JaamStoreCore\Support\ErrorMessages::message('meta_page_forbidden'),
                ]], [], false);
            }
        }
        return $this->save(
            $context,
            $input,
            fn (string $key, mixed $value) => $this->writePostMeta($postId, $key, $value)
        );
    }

    /**
     * @param array<string,mixed> $input
     * @param array{nonce?:string,autosave?:bool,is_revision?:bool} $request
     * @return array{saved:string[],errors:array<string,string[]>,warnings:string[],skipped:bool}
     */
    public function saveTerm(int $termId, array $input, array $request): array
    {
        // edit_term meta-cap (fix round 1): seller holds
        // edit_product_terms, not manage_product_terms.
        $guard = $this->guard($request, 'edit_term', $termId);
        if (null !== $guard) {
            return $guard;
        }
        return $this->save(
            'term',
            $input,
            fn (string $key, mixed $value) => $this->writeTermMeta($termId, $key, $value)
        );
    }

    /** @return array{saved:string[],errors:array<string,string[]>,warnings:string[],skipped:bool}|null */
    private function guard(array $request, string $capability, int $objectId): ?array
    {
        if (!empty($request['autosave']) || !empty($request['is_revision'])) {
            return $this->result([], [], [], true);
        }
        $verify = $this->dep('verify_nonce', static fn (string $nonce): bool =>
            function_exists('wp_verify_nonce') && (bool) wp_verify_nonce($nonce, self::NONCE_ACTION));
        if (!$verify((string) ($request['nonce'] ?? ''))) {
            return $this->result([], ['_nonce' => [\JaamStoreCore\Support\ErrorMessages::message('meta_nonce_expired')]], [], false);
        }
        $can = $this->dep('current_user_can', static fn (string $cap, int $id = 0): bool =>
            function_exists('current_user_can') && current_user_can($cap, $id));
        if (!$can($capability, $objectId)) {
            return $this->result([], ['_capability' => [\JaamStoreCore\Support\ErrorMessages::message('meta_capability_denied')]], [], false);
        }
        return null;
    }

    /**
     * @param array<string,mixed> $input
     * @param callable(string,mixed):bool $write value null = delete
     */
    private function save(string $context, array $input, callable $write): array
    {
        $can = $this->dep('current_user_can', static fn (string $cap, int $id = 0): bool =>
            function_exists('current_user_can') && current_user_can($cap, $id));
        $allowed = MetaRegistry::keysFor($context);
        // Explicit-clear flags for the empty=no-change fields are
        // control keys, not meta: consume them before the loop so
        // they never warn as unknown fields.
        $clearFlags = [];
        foreach (['_jaam_trust_badge_raw', '_jaam_contact_map_iframe'] as $clearKey) {
            $flag = $input[$clearKey . '_clear'] ?? null;
            $clearFlags[$clearKey] = in_array($flag, [1, '1', true, 'yes'], true);
            unset($input[$clearKey . '_clear']);
        }
        $saved = [];
        $errors = [];
        $warnings = [];
        foreach ($input as $key => $raw) {
            $key = (string) $key;
            if (!in_array($key, $allowed, true)) {
                $safeKey = (string) preg_replace('/[^A-Za-z0-9_-]/', '', $key);
                $warnings[] = \JaamStoreCore\Support\ErrorMessages::message('meta_unknown_field_ignored', ['field' => $safeKey]);
                continue;
            }
            $def = MetaRegistry::definition($key) ?? [];
            $needsAdmin = !empty($def['sensitive']) || 'manage_options' === ($def['guard'] ?? '');
            if ($needsAdmin && !$can('manage_options', 0)) {
                // Field capability (01 §7.1): ignore, keep previous,
                // save the rest, report in warnings[].
                $warnings[] = \JaamStoreCore\Support\ErrorMessages::message('meta_sensitive_ignored', ['label' => (string) $def['label']]);
                $audited = class_exists(\JaamStoreCore\Roles\AuditLog::class)
                    && function_exists('get_current_user_id')
                    && \JaamStoreCore\Roles\AuditLog::record(
                        'sensitive_field_ignored', (int) get_current_user_id(),
                        ['field' => $key, 'context' => $context], 'meta');
                if (!$audited) {
                    // The sensitive value is still ignored (never
                    // saved), but the missing audit row is an
                    // explicit error, not a silent hole (B4).
                    $errors[$key] = [\JaamStoreCore\Support\ErrorMessages::message('meta_sensitive_audit_failed')];
                }
                continue;
            }
            if (array_key_exists($key, $clearFlags)
                && (!is_string($raw) || '' === trim($raw))
                && !$clearFlags[$key]) {
                continue; // empty sensitive raw = no change, kept
            }
            $result = MetaRegistry::validate($key, $raw);
            $warnings = array_merge($warnings, $result['warnings']);
            if (!$result['ok']) {
                $errors[$key] = $result['errors'];
                continue; // previous value kept, never half-written
            }
            if (!$write($key, $result['value'])) {
                $errors[$key] = [\JaamStoreCore\Support\ErrorMessages::message('meta_save_failed', ['label' => (string) $def['label']])];
                continue;
            }
            $saved[] = $key;
        }
        return $this->result($saved, $errors, $warnings, false);
    }

    private function writePostMeta(int $postId, string $key, mixed $value): bool
    {
        $update = $this->dep('update_post_meta', static function (int $id, string $k, mixed $v): mixed {
            return function_exists('update_post_meta') ? update_post_meta($id, $k, $v) : true;
        });
        $delete = $this->dep('delete_post_meta', static function (int $id, string $k): mixed {
            return function_exists('delete_post_meta') ? delete_post_meta($id, $k) : true;
        });
        $result = null === $value ? $delete($postId, $key) : $update($postId, $key, $value);
        if (false !== $result) {
            return true;
        }
        // WP returns false for "unchanged" too: verify by read-back
        // before reporting failure (fix round 1 honesty).
        if (function_exists('get_post_meta') && !isset($this->deps['update_post_meta'])) {
            $stored = get_post_meta($postId, $key, true);
            return null === $value ? '' === $stored : $stored == $value; // phpcs:ignore loose compare for stored scalars
        }
        return false;
    }

    private function writeTermMeta(int $termId, string $key, mixed $value): bool
    {
        $update = $this->dep('update_term_meta', static function (int $id, string $k, mixed $v): mixed {
            return function_exists('update_term_meta') ? update_term_meta($id, $k, $v) : true;
        });
        $delete = $this->dep('delete_term_meta', static function (int $id, string $k): mixed {
            return function_exists('delete_term_meta') ? delete_term_meta($id, $k) : true;
        });
        $result = null === $value ? $delete($termId, $key) : $update($termId, $key, $value);
        if (false !== $result) {
            return true;
        }
        if (function_exists('get_term_meta') && !isset($this->deps['update_term_meta'])) {
            $stored = get_term_meta($termId, $key, true);
            return null === $value ? '' === $stored : $stored == $value; // phpcs:ignore loose compare
        }
        return false;
    }

    private function result(array $saved, array $errors, array $warnings, bool $skipped): array
    {
        return ['saved' => $saved, 'errors' => $errors, 'warnings' => $warnings, 'skipped' => $skipped];
    }

    /**
     * Read one meta value through the decoder (corrupt data never
     * fatals, C4). Returns effective value + Persian warnings.
     *
     * @return array{value:mixed,warnings:string[]}
     */
    public static function readPost(int $postId, string $key): array
    {
        $raw = function_exists('get_post_meta') ? get_post_meta($postId, $key, true) : '';
        return MetaRegistry::decode($key, $raw);
    }

    /** @return array{value:mixed,warnings:string[]} */
    public static function readTerm(int $termId, string $key): array
    {
        $raw = function_exists('get_term_meta') ? get_term_meta($termId, $key, true) : '';
        return MetaRegistry::decode($key, $raw);
    }
}
