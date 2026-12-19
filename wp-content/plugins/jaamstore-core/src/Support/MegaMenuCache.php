<?php
declare(strict_types=1);

namespace JaamStoreCore\Support;

use JaamStoreCore\Catalog\MegaMenuResolver;
use JaamStoreCore\Options\OptionsSchema;
use JaamStoreCore\Options\OptionsStore;

/**
 * MegaMenu DTO cache (plan 04/02 JS-P4-T17, §3.4): object cache
 * (transient fallback) under jaam_megamenu_dto_v{schema}_{hash},
 * hash over tab-3/2 config + generation; TTL cap 12h is this DTO's
 * documented exception, primary invalidation is event-driven
 * (register()). Warm hit = zero DTO queries. Cold build is
 * single-flight: one builder holds the atomic lock, waiters poll
 * 10ms up to 100ms, then degrade-build uncached under the phase-3
 * degrade caps (4 concurrent / 20 per minute per key). The DTO
 * never carries user data, so one entry serves every visitor.
 */
final class MegaMenuCache
{
    public const TTL = 43200; // 12h cap (§3.4 exception)
    private const LOCK_TTL = 5;
    private const WAIT_MS = 100;
    private const POLL_MS = 10;
    private const DEGRADE_CONCURRENT = 4;
    private const DEGRADE_PER_MINUTE = 20;
    private const GENERATION_KEY = 'jaam_megamenu_generation';

    /** @var callable():array */
    private $builder;
    /** @var callable():string */
    private $configHash;
    /** @var callable(int):void */
    private $sleeper;

    /**
     * @param object $store get/set/add/delete (wp_cache or transient)
     * @param callable():array $builder builds the DTO (cold only)
     * @param callable():string $configHash tab-3+tab-2 fingerprint
     */
    public function __construct(
        private readonly object $store,
        callable $builder,
        callable $configHash,
        private readonly int $schemaVersion = OptionsSchema::SCHEMA_VERSION,
        ?callable $sleeper = null,
    ) {
        $this->builder = $builder;
        $this->configHash = $configHash;
        $this->sleeper = $sleeper ?? static function (int $ms): void {
            usleep($ms * 1000);
        };
    }

    public function key(): string
    {
        $generation = (int) ($this->store->get(self::GENERATION_KEY) ?? 0);
        $hash = hash('sha256', ($this->configHash)() . '|' . $generation);
        return 'jaam_megamenu_dto_v' . $this->schemaVersion . '_' . substr($hash, 0, 32);
    }

    /** @return array{sections:list<array<string,mixed>>} */
    public function dto(): array
    {
        $key = $this->key();
        $hit = $this->store->get($key);
        if (is_array($hit) && isset($hit['sections'])) {
            return $hit;
        }
        // Lock/slot/rate keys use the phase-3 atomic store
        // naming (jaam_lock_*/jaam_deg_*) so CacheWpStore's
        // INSERT IGNORE option-row lock decides races when
        // there is no persistent object cache (fix round 1).
        $lock = 'jaam_lock_' . hash('sha256', $key);
        $token = bin2hex(random_bytes(8));
        if ($this->store->add($lock, $token, self::LOCK_TTL)) {
            try {
                $dto = ($this->builder)();
                $this->store->set($key, $dto, self::TTL);
                return $dto;
            } finally {
                if ($this->store->get($lock) === $token) {
                    $this->store->delete($lock);
                }
            }
        }
        // Waiter: poll briefly for the builder's result.
        for ($waited = 0; $waited < self::WAIT_MS; $waited += self::POLL_MS) {
            ($this->sleeper)(self::POLL_MS);
            $hit = $this->store->get($key);
            if (is_array($hit) && isset($hit['sections'])) {
                return $hit;
            }
        }
        // Degrade: direct uncached build under the §3.4 caps; over
        // the caps serve an empty (never stale-generation) menu.
        $slot = $this->degradeSlot($key);
        if (null === $slot) {
            return ['sections' => []];
        }
        try {
            return ($this->builder)();
        } finally {
            $this->store->delete($slot);
        }
    }

    /**
     * Atomic degrade admission (fix round 1, security/WP audit):
     * the slot keys CHECKED are the slot keys WRITTEN, claimed
     * with atomic add() (the old code counted _degrade_slot_i
     * but wrote _degrade_<pid>, so the 4-concurrent cap never
     * tripped), and the per-minute rate is an atomic incr()
     * when the store offers it. Slot first, rate second: a
     * request with no slot must not burn the minute budget.
     * Returns the claimed slot key, or null when capped.
     */
    private function degradeSlot(string $key): ?string
    {
        $hash = hash('sha256', $key);
        $slot = null;
        $token = bin2hex(random_bytes(8));
        for ($i = 0; $i < self::DEGRADE_CONCURRENT; $i++) {
            $candidate = 'jaam_deg_' . $hash . '_' . $i;
            if (null === $this->store->get($candidate)
                && $this->store->add($candidate, $token, self::LOCK_TTL)) {
                $slot = $candidate;
                break;
            }
        }
        if (null === $slot) {
            return null;
        }
        $minute = 'jaam_deg_rate_' . $hash . '_' . intdiv(time(), 60);
        if (method_exists($this->store, 'incr')) {
            $rate = $this->store->incr($minute, 120);
            if (null === $rate || $rate > self::DEGRADE_PER_MINUTE) {
                $this->store->delete($slot);
                return null;
            }
        } else {
            $count = (int) ($this->store->get($minute) ?? 0);
            if ($count >= self::DEGRADE_PER_MINUTE) {
                $this->store->delete($slot);
                return null;
            }
            $this->store->set($minute, $count + 1, 120);
        }
        return $slot;
    }

    /** Event invalidation: bump generation (old key orphaned, TTL'd). */
    public function invalidate(string $reason = ''): void
    {
        // Never skip (phase-4 fix round 2, WP audit 4): a loser
        // that skips assumes the winner's bump covers its change,
        // but its change may postdate the winner's bump AND the
        // DTO rebuilt on the new generation — staleness would
        // then live out the 12h TTL. The generation lives in the
        // same store key() reads (transient/object cache), so
        // the bump is: under the lock, current+1; lock held by a
        // concurrent bumper, still write a fresh unique
        // generation (microtime+random, > current). Any later
        // overwrite only orphans a key and forces a rebuild —
        // it can never resurrect a stale DTO, whose key is a
        // generation nobody points at anymore.
        $lock = 'jaam_lock_megamenu_generation';
        $token = bin2hex(random_bytes(8));
        if ($this->store->add($lock, $token, self::LOCK_TTL)) {
            try {
                $current = (int) ($this->store->get(self::GENERATION_KEY) ?? 0);
                $this->store->set(self::GENERATION_KEY, $current + 1, 0);
            } finally {
                if ($this->store->get($lock) === $token) {
                    $this->store->delete($lock);
                }
            }
        } else {
            $current = (int) ($this->store->get(self::GENERATION_KEY) ?? 0);
            $unique = (int) (microtime(true) * 1000) * 1000000
                + random_int(0, 999999);
            $this->store->set(self::GENERATION_KEY,
                max($current + 1, $unique), 0);
        }
        if (function_exists('do_action')) {
            do_action('jaam_megamenu_invalidated', $reason);
        }
    }

    /**
     * WP wiring: DTO value = object cache when persistent, else
     * transient; lock/slot/rate keys (jaam_lock_ / jaam_deg_)
     * go through the phase-3 CacheWpStore atomic option-row
     * lock (INSERT IGNORE) + atomic incr, so single-flight and
     * degrade caps hold without a persistent object cache.
     */
    public static function make(): self
    {
        $wpdb = $GLOBALS['wpdb'] ?? null;
        $atomic = is_object($wpdb)
            && class_exists('JaamStoreCore\\Catalog\\CacheWpStore')
            ? new \JaamStoreCore\Catalog\CacheWpStore($wpdb) : null;
        $store = new class($atomic) {
            public function __construct(private readonly ?object $atomic) {}
            private function isLockKey(string $k): bool
            {
                return str_starts_with($k, 'jaam_lock_')
                    || str_starts_with($k, 'jaam_deg_');
            }
            public function get(string $k): mixed
            {
                if ($this->isLockKey($k) && null !== $this->atomic) {
                    return $this->atomic->get($k);
                }
                if (function_exists('wp_using_ext_object_cache') && wp_using_ext_object_cache()) {
                    $found = false;
                    $v = wp_cache_get($k, 'jaamstore', false, $found);
                    return $found ? $v : null;
                }
                $v = get_transient($k);
                return false === $v ? null : $v;
            }
            public function set(string $k, mixed $v, int $ttl): bool
            {
                if (function_exists('wp_using_ext_object_cache') && wp_using_ext_object_cache()) {
                    return (bool) wp_cache_set($k, $v, 'jaamstore', $ttl);
                }
                return (bool) set_transient($k, $v, $ttl > 0 ? $ttl
                    : (defined('YEAR_IN_SECONDS') ? YEAR_IN_SECONDS : 31536000));
            }
            public function add(string $k, mixed $v, int $ttl): bool
            {
                if (null !== $this->atomic) {
                    return $this->atomic->add($k, $v, $ttl);
                }
                if (function_exists('wp_using_ext_object_cache') && wp_using_ext_object_cache()) {
                    return (bool) wp_cache_add($k, $v, 'jaamstore', $ttl);
                }
                if (false !== get_transient($k)) {
                    return false;
                }
                return (bool) set_transient($k, $v, $ttl);
            }
            public function incr(string $k, int $ttl): ?int
            {
                return null !== $this->atomic
                    ? $this->atomic->incr($k, $ttl) : null;
            }
            public function delete(string $k): bool
            {
                if ($this->isLockKey($k) && null !== $this->atomic) {
                    $this->atomic->delete($k);
                    return true;
                }
                if (function_exists('wp_using_ext_object_cache') && wp_using_ext_object_cache()) {
                    return (bool) wp_cache_delete($k, 'jaamstore');
                }
                return (bool) delete_transient($k);
            }
        };
        return new self(
            $store,
            static fn (): array => MegaMenuResolver::fromWordPress(
                OptionsStore::make()->get())->resolve(),
            static function (): string {
                $v = OptionsStore::make()->get();
                return hash('sha256', (string) json_encode([
                    $v['megamenu_groups'] ?? [], $v['consult_mobile'] ?? '',
                    $v['landline_phone'] ?? '', $v['filter_attributes'] ?? [],
                    $v['megamenu_empty_badge_enabled'] ?? true,
                ]));
            }
        );
    }

    /** §3.4 invalidation events — exactly these, nothing broader. */
    public static function register(): void
    {
        if (!function_exists('add_action')) {
            return;
        }
        $bump = static function (string $reason): void {
            self::make()->invalidate($reason);
        };
        // One DTO source for desktop + mobile drawer (step 3 seam).
        if (function_exists('add_filter')) {
            add_filter('jaamstore_megamenu_groups',
                static fn (): array => self::make()->dto()['sections']);
            add_filter('jaamstore_megamenu_dto',
                static fn (): array => self::make()->dto());
        }
        add_action('update_option_' . OptionsSchema::OPTION_NAME,
            static fn () => $bump('options'));
        // Referenced manual links can point at ANY public
        // taxonomy archive (fix round 3, WP audit 1), so term
        // slug edit/delete/create bumps for every public
        // taxonomy — judged at fire time (register() runs on
        // before_woocommerce_init, before custom taxonomies
        // register on init). Unknown taxonomy (already
        // unregistered) bumps too: invalidation fails safe.
        $publicTaxonomy = static function ($taxonomy): bool {
            if (!is_string($taxonomy) || '' === $taxonomy) {
                return false;
            }
            if (!function_exists('get_taxonomy')) {
                return true;
            }
            $obj = get_taxonomy($taxonomy);
            return !is_object($obj) || !empty($obj->public);
        };
        foreach (['created_term', 'edited_term', 'delete_term'] as $hook) {
            add_action($hook, static function ($termId, $ttId, $taxonomy) use ($bump, $publicTaxonomy): void {
                if ($publicTaxonomy($taxonomy)) {
                    $bump('term_' . $taxonomy);
                }
            }, 10, 3);
        }
        // Product/article category reassignment (fix round 1,
        // WP audit 2): counts + magazine columns change without
        // any status transition or term edit.
        add_action('set_object_terms',
            static function ($objectId, $terms, $ttIds, $taxonomy) use ($bump, $publicTaxonomy): void {
                if ($publicTaxonomy($taxonomy)) {
                    $bump('set_object_terms');
                }
            }, 10, 4);
        // Promo image alt + URL-shape options.
        add_action('updated_post_meta',
            static function ($metaId, $objectId, $metaKey) use ($bump): void {
                if ('_wp_attachment_image_alt' === $metaKey) {
                    $bump('promo_alt');
                }
            }, 10, 3);
        // URL-shape options (fix round 3, WP audit 1): rewrite
        // bases + Woo permalinks + account page and every
        // account-endpoint slug reshape referenced manual
        // links. add_option_ too: the first-ever set of e.g.
        // category_base/woocommerce_permalinks is an add, and
        // update_option_{$option} never fires for it.
        foreach (['permalink_structure', 'home', 'siteurl',
            'page_for_posts', 'category_base', 'tag_base',
            'woocommerce_permalinks', 'woocommerce_shop_page_id',
            'woocommerce_myaccount_page_id',
            'woocommerce_myaccount_orders_endpoint',
            'woocommerce_myaccount_view_order_endpoint',
            'woocommerce_myaccount_downloads_endpoint',
            'woocommerce_myaccount_edit_address_endpoint',
            'woocommerce_myaccount_edit_account_endpoint',
            'woocommerce_myaccount_payment_methods_endpoint',
            'woocommerce_myaccount_add_payment_method_endpoint',
            'woocommerce_myaccount_delete_payment_method_endpoint',
            'woocommerce_myaccount_set_default_payment_method_endpoint',
            'woocommerce_myaccount_lost_password_endpoint',
            'woocommerce_logout_endpoint'] as $option) {
            add_action('update_option_' . $option,
                static fn () => $bump('option_' . $option));
            add_action('add_option_' . $option,
                static fn () => $bump('option_' . $option));
        }
        // Publish-state changes + slug edits of anything a
        // manual link can reference: product/article/page
        // (page: fix round 2, security — publish->draft/private
        // must not keep its permalink in the cached DTO) and
        // any public CPT (fix round 3). Product slug edits
        // were missing from post_updated (WP audit 1).
        $publicType = static function ($post): bool {
            if (!is_object($post) || !is_string($post->post_type ?? null)) {
                return false;
            }
            if (in_array($post->post_type, ['product', 'post', 'page'], true)) {
                return true;
            }
            if (!function_exists('get_post_type_object')) {
                return false;
            }
            $obj = get_post_type_object($post->post_type);
            return is_object($obj) && !empty($obj->public);
        };
        add_action('transition_post_status',
            static function ($new, $old, $post) use ($bump, $publicType): void {
                if ($publicType($post)
                    && ('publish' === $new) !== ('publish' === $old)) {
                    $bump('post_status');
                }
            }, 10, 3);
        add_action('post_updated',
            static function ($id, $after, $before) use ($bump, $publicType): void {
                if (is_object($after) && 'publish' === $after->post_status
                    && $publicType($after)) {
                    $bump('post_updated');
                }
            }, 10, 3);
        add_action('deleted_post', static fn () => $bump('deleted_post'));
        // Author-archive manual links (fix round 3): the target
        // vanishes on user deletion and moves on nicename edit.
        add_action('deleted_user', static fn () => $bump('deleted_user'));
        add_action('profile_update', static fn () => $bump('profile_update'));
    }
}
