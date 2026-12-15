<?php
namespace JaamStore\Catalog;

use JaamStore\Bootstrap;

/** Keep batch state server-side. A retried request resumes from the last completed ID. */
final class Rebuild
{
    private const VERSION = 3;
    private const SIZE = 30;
    private const STATE = 'jaam_catalog_rebuild';
    private const STAMP = 'jaam_catalog_stamp';

    private static function signature(): string
    {
        $map = array_intersect_key(
            Bootstrap::settings('shop'),
            array_flip(['brand', 'storage', 'ram', 'color']),
        );
        return hash('sha256', serialize([self::VERSION, get_option('woocommerce_currency'), $map]));
    }

    public static function required(): bool
    {
        return function_exists('wc_get_product') && get_option(self::STAMP) !== self::signature();
    }

    public static function batch(string $run): array
    {
        global $wpdb;
        $signature = self::signature();
        if ($run === '') {
            $state = ['run' => wp_generate_uuid4(), 'signature' => $signature, 'last' => 0, 'processed' => 0];
            delete_option(self::STAMP);
            delete_transient('jaam_counts');
            wc_delete_product_transients();
        } else {
            $state = get_transient(self::STATE);
            if (!$state || $state['run'] !== $run || $state['signature'] !== $signature) {
                throw new \RuntimeException(
                    'نوبت بازسازی یا تنظیمات تغییر کرده است. بازسازی را دوباره آغاز کنید.',
                );
            }
        }
        $ids = $wpdb->get_col(
            $wpdb->prepare(
                "SELECT ID FROM {$wpdb->posts} WHERE post_type='product' AND post_status='publish' AND ID > %d ORDER BY ID LIMIT %d",
                $state['last'],
                self::SIZE + 1,
            ),
        );
        if ($wpdb->last_error) {
            throw new \RuntimeException('خواندن محصولات انجام نشد.');
        }
        $more = count($ids) > self::SIZE;
        $ids = array_slice($ids, 0, self::SIZE);
        if ($ids) {
            _prime_post_caches($ids, true, true);
        }
        foreach ($ids as $id) {
            if (!ProductAdapter::index($id)) {
                throw new \RuntimeException('ایندکس محصول شمارهٔ ' . $id . ' کامل نشد. محصول را بررسی و دوباره تلاش کنید.');
            }
            $state['last'] = (int) $id;
            $state['processed']++;
        }
        if ($more) {
            if (!set_transient(self::STATE, $state, HOUR_IN_SECONDS)) {
                throw new \RuntimeException('ذخیرهٔ وضعیت بازسازی انجام نشد.');
            }
        } else {
            delete_transient(self::STATE);
            update_option(self::STAMP, $signature, false);
            if (self::required()) throw new \RuntimeException('ثبت نسخهٔ نهایی ایندکس انجام نشد.');
        }
        return ['run' => $state['run'], 'processed' => $state['processed'], 'more' => $more];
    }
}
