<?php
declare(strict_types=1);
namespace JaamStore\Seo;

use JaamStore\Bootstrap;

/**
 * Technical SEO head tags: the `%s | نام_برند` title comes from
 * document_title_parts, while description, canonical and OpenGraph render
 * here. As soon as Yoast SEO or Rank Math is installed the whole module —
 * including JSON-LD — stops output so `<head>` never carries duplicates.
 */
final class Seo
{
    public static function boot(): void
    {
        add_action('wp_head', [self::class, 'meta'], 1);
        JsonLd::boot();
    }

    /** An SEO plugin owns the head when Yoast or Rank Math is present. */
    public static function pluginActive(): bool
    {
        return defined('WPSEO_VERSION')
            || class_exists('WPSEO_Options')
            || defined('RANK_MATH_VERSION')
            || function_exists('rank_math');
    }

    /** Meta description: product short description → excerpt/content → identity about. */
    public static function description(): string
    {
        $id = function_exists('get_queried_object_id') ? get_queried_object_id() : 0;
        if (function_exists('is_singular') && is_singular('product')) {
            $text = '';
            $post = get_post($id);
            if ($post) {
                $text = wp_strip_all_tags((string) $post->post_excerpt);
            }
            if ($text === '' && function_exists('wc_get_product')) {
                $product = wc_get_product($id);
                if ($product) {
                    $text = wp_strip_all_tags((string) $product->get_short_description());
                }
            }
            if ($text !== '') {
                return wp_trim_words($text, 30, '…');
            }
        }
        if (function_exists('is_singular') && (is_singular('post') || is_singular('page'))) {
            $post = get_post($id);
            if ($post) {
                $text = wp_strip_all_tags((string) $post->post_excerpt);
                if ($text === '') {
                    $text = wp_strip_all_tags((string) $post->post_content);
                }
                if ($text !== '') {
                    return wp_trim_words($text, 30, '…');
                }
            }
        }
        $about = trim((string) (Bootstrap::settings('identity')['about'] ?? ''));
        return $about !== '' ? wp_trim_words($about, 30, '…') : '';
    }

    /** Canonical URL: permalink for singular views, clean path elsewhere (no paged). */
    public static function canonical(): string
    {
        if (function_exists('is_singular') && is_singular()) {
            $id = function_exists('get_queried_object_id') ? get_queried_object_id() : 0;
            $url = get_permalink($id);
            return $url ? (string) $url : '';
        }
        if (function_exists('is_front_page') && is_front_page()) {
            return home_url('/');
        }
        $request = isset($_SERVER['REQUEST_URI']) && is_string($_SERVER['REQUEST_URI'])
            ? $_SERVER['REQUEST_URI']
            : '/';
        // Paginated archives canonicalise to their first page.
        $path = preg_replace('~/page/\d+/?$~', '/', explode('?', $request)[0]);
        return home_url($path === null || $path === '' ? '/' : $path);
    }

    /** OpenGraph set with the required `og:locale="fa_IR"`. */
    public static function og(): array
    {
        $identity = Bootstrap::settings('identity');
        $type = 'website';
        if (function_exists('is_singular')) {
            if (is_singular('product')) {
                $type = 'product';
            } elseif (is_singular('post')) {
                $type = 'article';
            }
        }
        $out = [
            'og:locale' => 'fa_IR',
            'og:type' => $type,
            'og:site_name' => (string) ($identity['name'] ?? ''),
            'og:title' => wp_get_document_title(),
            'og:description' => self::description(),
            'og:url' => self::canonical(),
        ];
        $image = self::ogImage();
        if ($image !== '') {
            $out['og:image'] = $image;
        }
        return array_filter($out, static fn (string $value): bool => $value !== '');
    }

    /** Product gallery → article thumbnail → brand logo. */
    public static function ogImage(): string
    {
        $id = function_exists('get_queried_object_id') ? get_queried_object_id() : 0;
        if (function_exists('is_singular') && is_singular()) {
            if (function_exists('get_the_post_thumbnail_url')) {
                $image = get_the_post_thumbnail_url($id, 'large');
                if (is_string($image) && $image !== '') {
                    return $image;
                }
            }
            if (function_exists('is_singular') && is_singular('product') && function_exists('wc_get_product')) {
                $product = wc_get_product($id);
                if ($product && method_exists($product, 'get_gallery_image_ids')) {
                    foreach ((array) $product->get_gallery_image_ids() as $imageId) {
                        $url = wp_get_attachment_image_url((int) $imageId, 'large');
                        if (is_string($url) && $url !== '') {
                            return $url;
                        }
                    }
                }
            }
        }
        $identity = Bootstrap::settings('identity');
        $logo = (string) ($identity['logo'] ?? '');
        return $logo !== '' ? $logo : (string) ($identity['favicon'] ?? '');
    }

    public static function meta(): void
    {
        if (self::pluginActive()) {
            return;
        }
        $description = self::description();
        if ($description !== '') {
            printf("<meta name=\"description\" content=\"%s\">\n", esc_attr($description));
        }
        $canonical = self::canonical();
        if ($canonical !== '') {
            printf("<link rel=\"canonical\" href=\"%s\">\n", esc_url($canonical));
        }
        foreach (self::og() as $property => $content) {
            printf("<meta property=\"%s\" content=\"%s\">\n", esc_attr($property), esc_attr($content));
        }
    }
}
