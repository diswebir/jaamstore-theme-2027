<?php
declare(strict_types=1);
namespace JaamStore\Store;

use JaamStore\Catalog\ProductAdapter;

/**
 * Selections that survive refresh and devices: one row per visitor, one 90 day
 * HttpOnly cookie as the key, and a user_id binding so a signed in customer
 * keeps the same lists on phone and desktop.
 */
final class Session
{
    public const COOKIE = 'jaam_session';
    public const DAYS = 90;
    public const LIMITS = ['favorites' => 100, 'compare' => 4, 'cart' => 50];

    private static ?string $id = null;

    public static function boot(): void
    {
        add_action('after_switch_theme', [self::class, 'install']);
        add_action('init', [self::class, 'install'], 4);
    }

    public static function install(): bool
    {
        global $wpdb;
        if ((int) get_option('jaam_sessions_schema') === 1) {
            return true;
        }
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        $table = $wpdb->prefix . 'jaam_sessions';
        dbDelta("CREATE TABLE $table (
            session_id char(36) NOT NULL,
            user_id bigint unsigned NOT NULL DEFAULT 0,
            data longtext NOT NULL,
            updated_at datetime NOT NULL,
            PRIMARY KEY  (session_id),
            KEY user_id (user_id)
        ) ENGINE=InnoDB " . $wpdb->get_charset_collate() . ';');
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $wpdb->esc_like($table))) !== $table) {
            return false;
        }
        update_option('jaam_sessions_schema', 1);
        return true;
    }

    public static function id(): string
    {
        if (self::$id !== null) {
            return self::$id;
        }
        $raw = isset($_COOKIE[self::COOKIE]) && is_string($_COOKIE[self::COOKIE]) ? wp_unslash($_COOKIE[self::COOKIE]) : '';
        $id = preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{12}$/', $raw)
            ? $raw : wp_generate_uuid4();
        if ($id !== $raw) {
            self::cookie($id);
        }
        return self::$id = $id;
    }

    private static function cookie(string $id): void
    {
        if (PHP_SAPI === 'cli' || headers_sent()) {
            return;
        }
        setcookie(self::COOKIE, $id, [
            'expires' => time() + self::DAYS * 86400,
            'path' => '/',
            'secure' => is_ssl(),
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
    }

    /** Read the row behind the cookie, merged with the canonical row of a signed in user. */
    public static function read(): array
    {
        if (!self::install()) {
            return self::normalize([]);
        }
        global $wpdb;
        $table = $wpdb->prefix . 'jaam_sessions';
        $id = self::id();
        $user = get_current_user_id();
        $local = $wpdb->get_row($wpdb->prepare("SELECT data, user_id FROM $table WHERE session_id = %s", $id), ARRAY_A);
        $data = self::decode(is_array($local) ? $local['data'] : null);
        $merged = false;
        if ($user) {
            $canonical = $wpdb->get_row($wpdb->prepare(
                "SELECT session_id, data FROM $table WHERE user_id = %d AND session_id <> %s ORDER BY updated_at DESC LIMIT 1",
                $user,
                $id
            ), ARRAY_A);
            if (is_array($canonical)) {
                $data = self::merge(self::decode($canonical['data']), $data);
                $wpdb->query($wpdb->prepare("DELETE FROM $table WHERE session_id = %s", $canonical['session_id']));
                $merged = true;
            }
        }
        $state = self::normalize($data);
        if ($merged || $state !== $data) {
            self::save($id, $state, $user);
        }
        return $state;
    }

    /** Persist a fresh selection set for this visitor. */
    public static function write(array $raw): array
    {
        $state = self::normalize($raw);
        if (self::install()) {
            $id = self::id();
            self::save($id, $state, get_current_user_id());
            self::cookie($id);
        }
        return $state;
    }

    private static function save(string $id, array $state, int $user): void
    {
        global $wpdb;
        $table = $wpdb->prefix . 'jaam_sessions';
        $wpdb->query($wpdb->prepare(
            "INSERT INTO $table (session_id, user_id, data, updated_at) VALUES (%s, %d, %s, %s)
             ON DUPLICATE KEY UPDATE user_id = VALUES(user_id), data = VALUES(data), updated_at = VALUES(updated_at)",
            $id,
            $user,
            wp_json_encode($state),
            gmdate('Y-m-d H:i:s')
        ));
    }

    private static function decode($raw): array
    {
        if (!is_string($raw) || $raw === '') {
            return [];
        }
        $data = json_decode($raw, true);
        return is_array($data) ? $data : [];
    }

    /**
     * Keep only real, published products and clamp every list to its ceiling.
     * Cart lines also require a live price and stock, so a sold out item leaves
     * the session on the next read instead of surprising the customer later.
     */
    public static function normalize(array $raw, ?callable $exists = null, ?callable $orderable = null): array
    {
        $exists ??= [self::class, 'productExists'];
        $orderable ??= [self::class, 'productOrderable'];
        $clean = ['favorites' => [], 'compare' => [], 'cart' => []];
        foreach (['favorites', 'compare'] as $list) {
            $ids = [];
            foreach ((array) ($raw[$list] ?? []) as $entry) {
                $id = self::identifier($entry);
                if ($id !== null && !in_array($id, $ids, true)) {
                    $ids[] = $id;
                }
            }
            $kept = self::existing($ids, $exists);
            foreach ($kept as $id) {
                if (count($clean[$list]) >= self::LIMITS[$list]) {
                    break;
                }
                $clean[$list][] = self::present($id, (array) ($raw[$list] ?? []));
            }
        }
        $lines = [];
        $seen = [];
        foreach ((array) ($raw['cart'] ?? []) as $entry) {
            $id = self::identifier($entry);
            if ($id === null || isset($seen[$id]) || count($lines) >= self::LIMITS['cart']) {
                continue;
            }
            // Bare ids carry no quantity; $entry[1] on a string reads a character ("15" → 5).
            $quantity = is_array($entry) && is_scalar($entry['quantity'] ?? null) ? (int) $entry['quantity'] : 1;
            if (!$orderable($id)) {
                continue;
            }
            $seen[$id] = true;
            $lines[] = ['id' => $id, 'quantity' => max(1, min(20, $quantity))];
        }
        $clean['cart'] = $lines;
        return $clean;
    }

    /** Union two normalized sets: the canonical side keeps its order first. */
    public static function merge(array $first, array $second, ?callable $exists = null, ?callable $orderable = null): array
    {
        $a = self::normalize($first, $exists, $orderable);
        $b = self::normalize($second, $exists, $orderable);
        $out = ['favorites' => [], 'compare' => [], 'cart' => []];
        foreach (['favorites', 'compare'] as $list) {
            foreach (array_merge($a[$list], $b[$list]) as $item) {
                if (!in_array($item['id'], array_column($out[$list], 'id'), true)) {
                    $out[$list][] = $item;
                }
            }
            $out[$list] = array_slice($out[$list], 0, self::LIMITS[$list]);
        }
        $cart = $a['cart'];
        $known = array_column($cart, 'id');
        foreach ($b['cart'] as $line) {
            if (!in_array($line['id'], $known, true) && count($cart) < self::LIMITS['cart']) {
                $cart[] = $line;
                $known[] = $line['id'];
            }
        }
        $out['cart'] = $cart;
        return $out;
    }

    /** Accept {id}, {product:{id}} or a bare identifier. */
    private static function identifier($entry): ?int
    {
        if (is_int($entry) || (is_string($entry) && ctype_digit($entry))) {
            $id = (int) $entry;
        } elseif (is_array($entry)) {
            $raw = $entry['id'] ?? $entry['product']['id'] ?? null;
            if (!is_int($raw) && !(is_string($raw) && ctype_digit($raw))) {
                return null;
            }
            $id = (int) $raw;
        } else {
            return null;
        }
        return $id > 0 ? $id : null;
    }

    /** Resolve stored objects back to ids for the lists, keeping the freshest copy. */
    private static function present(int $id, array $source): array
    {
        foreach ((array) $source as $entry) {
            if (is_array($entry) && (int) ($entry['id'] ?? $entry['product']['id'] ?? 0) === $id) {
                return ['id' => $id] + $entry;
            }
        }
        return ['id' => $id];
    }

    /** One cached query resolves every id; tests may inject their own check instead. */
    private static function existing(array $ids, ?callable $exists): array
    {
        if (!$ids) {
            return [];
        }
        if ($exists !== null) {
            return array_values(array_filter($ids, $exists));
        }
        $found = get_posts([
            'post_type' => 'product',
            'post_status' => 'publish',
            'post__in' => $ids,
            'fields' => 'ids',
            'numberposts' => -1,
            'orderby' => 'include',
        ]);
        $known = array_flip(array_map('intval', (array) $found));
        return array_values(array_filter($ids, static fn($id) => isset($known[$id])));
    }

    public static function productExists(int $id): bool
    {
        return get_post_type($id) === 'product' && get_post_status($id) === 'publish';
    }

    public static function productOrderable(int $id): bool
    {
        if (!function_exists('wc_get_product') || get_post_status($id) !== 'publish') {
            return false;
        }
        $product = wc_get_product($id);
        if (!$product) {
            return false;
        }
        $data = ProductAdapter::read($product);
        return !empty($data['canOrder']);
    }

    /** Push the session cart into WooCommerce only while online payment is active. */
    public static function syncWooCommerce(): void
    {
        if (Orders::mode() !== 'online' || !function_exists('WC') || !WC()->cart) {
            return;
        }
        $state = self::read();
        $cart = WC()->cart;
        $known = [];
        foreach ($cart->get_cart() as $line) {
            $known[(int) $line['data']->get_id()] = max(1, (int) $line['quantity']);
        }
        foreach ($state['cart'] as $line) {
            if (isset($known[$line['id']])) {
                continue;
            }
            try {
                $cart->add_to_cart($line['id'], $line['quantity']);
            } catch (\Throwable $invalid) {
                continue;
            }
        }
        $mirrored = [];
        foreach ($cart->get_cart() as $line) {
            $id = (int) $line['data']->get_id();
            if (self::productOrderable($id)) {
                $mirrored[] = ['id' => $id, 'quantity' => max(1, min(20, (int) $line['quantity']))];
            }
        }
        if ($mirrored !== $state['cart']) {
            self::write(['favorites' => $state['favorites'], 'compare' => $state['compare'], 'cart' => $mirrored]);
        }
    }
}
