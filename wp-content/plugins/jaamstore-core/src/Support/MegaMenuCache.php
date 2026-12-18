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
        $lock = $key . '_lock';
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
        if (!$this->degradeSlot($key)) {
            return ['sections' => []];
        }
        try {
            return ($this->builder)();
        } finally {
            $this->store->delete($key . '_degrade_' . getmypid());
        }
    }

    private function degradeSlot(string $key): bool
    {
        $minute = $key . '_degrade_minute_' . intdiv(time(), 60);
        $count = (int) ($this->store->get($minute) ?? 0);
        if ($count >= self::DEGRADE_PER_MINUTE) {
            return false;
        }
        $slots = 0;
        for ($i = 0; $i < self::DEGRADE_CONCURRENT; $i++) {
            if (null !== $this->store->get($key . '_degrade_slot_' . $i)) {
                $slots++;
            }
        }
        if ($slots >= self::DEGRADE_CONCURRENT) {
            return false;
        }
        $this->store->set($minute, $count + 1, 120);
        $this->store->add($key . '_degrade_' . getmypid(), 1, self::LOCK_TTL);
        return true;
    }

    /** Event invalidation: bump generation (old key orphaned, TTL'd). */
    public function invalidate(string $reason = ''): void
    {
        $current = (int) ($this->store->get(self::GENERATION_KEY) ?? 0);
        $this->store->set(self::GENERATION_KEY, $current + 1, 0);
        if (function_exists('do_action')) {
            do_action('jaam_megamenu_invalidated', $reason);
        }
    }

    /** WP wiring: store = object cache when persistent, else transient. */
    public static function make(): self
    {
        $store = new class {
            public function get(string $k): mixed
            {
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
                return (bool) set_transient($k, $v, $ttl > 0 ? $ttl : YEAR_IN_SECONDS);
            }
            public function add(string $k, mixed $v, int $ttl): bool
            {
                if (function_exists('wp_using_ext_object_cache') && wp_using_ext_object_cache()) {
                    return (bool) wp_cache_add($k, $v, 'jaamstore', $ttl);
                }
                // Transient fallback atomicity is best-effort here; the
                // governing atomic INSERT IGNORE lock is CacheCatalog's
                // phase-3 seam — see B.md open item for integration.
                if (false !== get_transient($k)) {
                    return false;
                }
                return (bool) set_transient($k, $v, $ttl);
            }
            public function delete(string $k): bool
            {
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
        foreach (['created_term', 'edited_term', 'delete_term'] as $hook) {
            add_action($hook, static function ($termId, $ttId, $taxonomy) use ($bump): void {
                if ('product_cat' === $taxonomy) {
                    $bump('product_cat');
                }
            }, 10, 3);
        }
        // Product/article publish-state changes + page slug edits.
        add_action('transition_post_status',
            static function ($new, $old, $post) use ($bump): void {
                if (is_object($post) && in_array($post->post_type, ['product', 'post'], true)
                    && ('publish' === $new) !== ('publish' === $old)) {
                    $bump('post_status');
                }
            }, 10, 3);
        add_action('post_updated',
            static function ($id, $after, $before) use ($bump): void {
                if (is_object($after) && 'publish' === $after->post_status
                    && in_array($after->post_type, ['post', 'page'], true)) {
                    $bump('post_updated');
                }
            }, 10, 3);
        add_action('deleted_post', static fn () => $bump('deleted_post'));
    }
}
