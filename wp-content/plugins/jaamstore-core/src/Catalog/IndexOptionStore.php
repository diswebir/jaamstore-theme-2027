<?php
declare(strict_types=1);

namespace JaamStoreCore\Catalog;

/**
 * Atomic array-option storage for catalog core state (phase-3
 * fix round 1, builder A): backfill state, pending-single queue,
 * brand warnings and the index log are read-modify-write state
 * shared across requests, so a plain get_option/update_option
 * pair loses concurrent updates (audit A6 / wp-woo 6,8).
 *
 * With $wpdb available every mutation is a binary-compare CAS on
 * the option row (same discipline as CacheWpStore locks, §3.4):
 * SELECT the raw value, mutate, UPDATE ... WHERE BINARY
 * option_name AND BINARY option_value = the value just read;
 * zero affected rows means a concurrent writer won, so the
 * mutation is re-applied on the fresh value. A missing row is
 * created with INSERT IGNORE (exactly one creator wins).
 * Without $wpdb (unit context) it falls back to the option API.
 */
final class IndexOptionStore
{
    private const MAX_CAS_ATTEMPTS = 10;

    private ?object $wpdb;

    public function __construct(?object $wpdb = null)
    {
        $this->wpdb = $wpdb ?? ($GLOBALS['wpdb'] ?? null);
        if (!is_object($this->wpdb)
            || !method_exists($this->wpdb, 'query')
            || !method_exists($this->wpdb, 'prepare')
            || !method_exists($this->wpdb, 'get_var')
            || empty($this->wpdb->options)) {
            $this->wpdb = null;
        }
    }

    /** Current value (fresh row read under CAS storage). */
    public function read(string $name, mixed $default = []): mixed
    {
        if (null !== $this->wpdb) {
            $raw = $this->rawRow($name);
            if (null === $raw) {
                return $default;
            }
            $value = @unserialize($raw, ['allowed_classes' => false]);
            return false === $value && 'b:0;' !== $raw ? $default : $value;
        }
        return function_exists('get_option')
            ? get_option($name, $default) : $default;
    }

    /**
     * Atomic read-modify-write. The mutator receives the current
     * value and returns [newValue, result]; returning the current
     * value unchanged performs no write. On CAS contention the
     * mutator runs again on the fresh value, so it must be pure.
     *
     * @param callable(mixed):array{0:mixed,1:mixed} $mutator
     * @throws \RuntimeException when the write cannot land
     */
    public function mutate(string $name, callable $mutator): mixed
    {
        if (null === $this->wpdb) {
            $current = $this->read($name, []);
            [$next, $result] = $mutator($current);
            if ($next !== $current && function_exists('update_option')) {
                update_option($name, $next, false);
            }
            return $result;
        }
        for ($attempt = 0; $attempt < self::MAX_CAS_ATTEMPTS; $attempt++) {
            $raw = $this->rawRow($name);
            $current = null === $raw ? []
                : @unserialize($raw, ['allowed_classes' => false]);
            if (false === $current && 'b:0;' !== (string) $raw) {
                $current = [];
            }
            [$next, $result] = $mutator($current);
            if ($next === $current) {
                return $result;
            }
            $serialized = serialize($next);
            if (null === $raw) {
                $won = $this->wpdb->query($this->wpdb->prepare(
                    "INSERT IGNORE INTO {$this->wpdb->options}"
                    . " (option_name, option_value, autoload)"
                    . " VALUES (%s, %s, 'off')",
                    $name, $serialized));
            } else {
                $won = $this->wpdb->query($this->wpdb->prepare(
                    "UPDATE {$this->wpdb->options} SET option_value = %s"
                    . ' WHERE BINARY option_name = %s'
                    . ' AND BINARY option_value = %s',
                    $serialized, $name, $raw));
            }
            if (false === $won) {
                throw new \RuntimeException(
                    'catalog option write failed: ' . $name);
            }
            if (1 === (int) $won) {
                $this->invalidateCache($name);
                return $result;
            }
            // Concurrent writer won: re-apply on the fresh value.
        }
        throw new \RuntimeException(
            'catalog option CAS contention: ' . $name);
    }

    public function delete(string $name): void
    {
        if (null !== $this->wpdb) {
            $this->wpdb->query($this->wpdb->prepare(
                "DELETE FROM {$this->wpdb->options}"
                . ' WHERE BINARY option_name = %s', $name));
            $this->invalidateCache($name);
            return;
        }
        if (function_exists('delete_option')) {
            delete_option($name);
        }
    }

    private function rawRow(string $name): ?string
    {
        $raw = $this->wpdb->get_var($this->wpdb->prepare(
            "SELECT option_value FROM {$this->wpdb->options}"
            . ' WHERE BINARY option_name = %s', $name));
        return null === $raw ? null : (string) $raw;
    }

    private function invalidateCache(string $name): void
    {
        if (function_exists('wp_cache_delete')) {
            wp_cache_delete($name, 'options');
            wp_cache_delete('alloptions', 'options');
            wp_cache_delete('notoptions', 'options');
        }
    }
}
