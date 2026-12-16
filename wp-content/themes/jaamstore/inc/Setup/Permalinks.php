<?php
namespace JaamStore\Setup;

/** Stable role keys, independent of mutable public slugs. */
final class Permalinks
{
    const PAGES = [
        'shop' => 'فروشگاه',
        'categories' => 'همه دسته‌بندی‌ها',
        'daily-price' => 'لیست قیمت موبایل',
        'compare' => 'مقایسه محصولات',
        'wishlist' => 'علاقه‌مندی‌ها',
        'cart' => 'سبد خرید',
        'checkout' => 'ثبت سفارش',
        'tracing' => 'پیگیری سفارش',
        'my_account' => 'حساب کاربری',
        'blog' => 'مجله جم',
        'faq' => 'سوالات متداول',
        'terms' => 'قوانین و مقررات',
        'licenses' => 'مجوزهای فروشگاه',
        'contact' => 'ارتباط با ما',
    ];
    const ALIASES = [
        'وبلاگ' => 'blog', 'ارتباط-با-ما' => 'contact', 'سوالات-متداول' => 'faq',
        'قوانین-و-مقررات' => 'terms', 'مجوز-ها' => 'licenses', 'لیست-علاقه-مندی' => 'wishlist',
        'مقایسه' => 'compare', 'my-account' => 'my_account', 'product-category' => 'categories',
    ];

    public static function option(string $role): string
    {
        return match ($role) {
            'blog' => 'page_for_posts',
            'shop', 'checkout', 'cart' => 'woocommerce_' . $role . '_page_id',
            'my_account' => 'woocommerce_myaccount_page_id',
            default => 'jaam_page_' . $role,
        };
    }

    private static function find(string $role): ?\WP_Post
    {
        $id = (int) get_option(self::option($role));
        $page = $id > 0 ? get_post($id) : null;
        if ($page && $page->post_type === 'page' && !in_array($page->post_status, ['trash','auto-draft'])) {
            return $page;
        }
        foreach ([$role, ...array_keys(self::ALIASES, $role, true)] as $slug) {
            $page = get_page_by_path($slug, OBJECT, ['page']);
            if ($page && !in_array($page->post_status, ['trash','auto-draft'])) {
                return $page;
            }
        }
        return null;
    }

    private static array $urls = [];
    public static function reset(): void { self::$urls = []; }

    public static function url(string $role): string
    {
        $role = self::ALIASES[$role] ?? $role;
        if (!isset(self::PAGES[$role])) return '';
        return self::$urls[$role] ??= self::resolve($role);
    }

    private static function resolve(string $role): string
    {
        $page = self::find($role);
        if (!$page || $page->post_status !== 'publish') return '';
        if ((int) get_option(self::option($role)) !== $page->ID) {
            foreach (array_keys(self::PAGES) as $other) {
                if ((int) get_option(self::option($other)) === $page->ID) return '';
            }
        }
        return (string) get_permalink($page);
    }

    // Resolve only known internal paths. Never rewrite uploaded media or external destinations.
    public static function links(array $values): array
    {
        foreach ($values as $key => $value) {
            if (is_array($value)) {
                $values[$key] = self::links($value);
            } elseif (in_array($key, ['url','destination'], true) && is_string($value)
                && preg_match('~^/([^/?#]+)/?([?#].*)?$~uD', $value, $parts)) {
                $role = rawurldecode($parts[1]);
                if (!isset(self::PAGES[$role]) && !isset(self::ALIASES[$role])) continue;
                $url = self::url($role);
                if (!$url) {
                    $values[$key] = '';
                    continue;
                }
                $suffix = $parts[2] ?? '';
                if (str_contains($url, '?') && str_starts_with($suffix, '?')) $suffix[0] = '&';
                $values[$key] = $url . $suffix;
            }
        }
        return $values;
    }

    public static function redirect(): void
    {
        global $wp;
        if (!is_404() || !in_array($_SERVER['REQUEST_METHOD'] ?? '', ['GET','HEAD'], true)) return;
        $path = rawurldecode(trim($wp->request, '/'));
        $url = self::url($path);
        if (!$url) return;
        $target = rawurldecode(trim((string) wp_parse_url($url, PHP_URL_PATH), '/'));
        $source = rawurldecode(trim((string) wp_parse_url(home_url('/'.$wp->request), PHP_URL_PATH), '/'));
        if ($source === $target) return;
        $query = wp_unslash($_SERVER['QUERY_STRING'] ?? '');
        if ($query !== '') $url .= (str_contains($url, '?') ? '&' : '?') . $query;
        if (wp_safe_redirect($url, 302, 'JaamStore')) exit;
    }

    public static function provision(): array
    {
        $report = [];
        // A renamed page may now occupy another role's default slug. The saved ID wins.
        $owners = [];
        foreach (array_keys(self::PAGES) as $role) {
            $id = (int) get_option(self::option($role));
            if ($id > 0) $owners[$id][] = $role;
        }
        foreach (self::PAGES as $role => $title) {
            $page = self::find($role);
            if ($page && !empty(array_diff($owners[$page->ID] ?? [], [$role]))) {
                $report[$title] = 'این برگه قبلاً به نقش دیگری متصل است؛ نامک و شناسه را بررسی کنید.';
                continue;
            }
            if ($page && ($page->post_status !== 'publish' || !current_user_can('edit_post', $page->ID)
                || $page->ID === (int) get_option('page_on_front'))) {
                $report[$title] = 'نیاز به بررسی وضعیت، دسترسی یا برگه نخست';
                continue;
            }
            $id = $page ? $page->ID : wp_insert_post([
                'post_type'=>'page', 'post_title'=>$title, 'post_name'=>$role, 'post_status'=>'publish',
            ], true);
            if (!$id || is_wp_error($id)) {
                $report[$title] = 'خطا در ساخت';
                continue;
            }
            $owners[$id][] = $role;
            $report[$title] = $page ? 'اتصال موجود' : 'ساخته شد';
            if (!in_array($role, ['blog','shop'], true)) {
                $template = 'page-templates/template-' . ($role === 'my_account' ? 'account' : $role) . '.php';
                $current = get_page_template_slug($id);
                if (!$current && (!locate_template($template) || !update_post_meta($id, '_wp_page_template', $template))) {
                    $report[$title] = 'خطا در اتصال قالب';
                    continue;
                }
                if ($current && $current !== $template) $report[$title] = 'قالب سفارشی موجود حفظ شد';
            }
            $option = self::option($role);
            update_option($option, $id);
            if ((int) get_option($option) !== $id) $report[$title] = 'خطا در اتصال برگه';
        }
        return $report;
    }
}
