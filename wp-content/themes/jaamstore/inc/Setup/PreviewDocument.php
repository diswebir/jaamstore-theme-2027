<?php
declare(strict_types=1);

namespace JaamStore\Setup;

/**
 * Front preview document for the classic panel iframe (JS-P2-T13,
 * plan 02/01 §5.1): ?jaam_preview=1 renders a non-navigable
 * snapshot of the visual sections with the front CSS bundle, so
 * the panel iframe's real 390×844 / 1440×900 viewport drives the
 * front media queries. Contract:
 *  - logged-in users with a panel capability only (403 otherwise);
 *  - every interactive element carries tabindex="-1" and clicks
 *    are swallowed — the iframe is exactly one Tab stop;
 *  - unsaved form data arrives by same-origin postMessage and is
 *    applied only when origin AND the preview nonce match
 *    (nonce action jaam_panel_preview, same as the panel embeds);
 *    applied values go through textContent on whitelisted slots;
 *  - nothing is saved here, ever.
 * Full front sections land in phases 4–5; this document renders
 * the header/home slots the panel edits today (brand, search
 * placeholder, megamenu groups, hero slides, home section order)
 * from core options when core is present, defaults otherwise.
 */
final class PreviewDocument
{
    public const NONCE_ACTION = 'jaam_panel_preview';

    /**
     * Capabilities that may open the preview: derived from the
     * panel view caps (which derive from CapabilityMatrix),
     * never a second list (fix round 3, architect C1).
     *
     * @return string[]
     */
    private static function capabilities(): array
    {
        return class_exists('JaamStore\\Admin\\Panel')
            ? \JaamStore\Admin\Panel::viewCapabilities()
            : ['manage_options'];
    }

    public static function register(): void
    {
        add_action('template_redirect', [self::class, 'maybeRender']);
    }

    public static function isPreviewRequest(array $get): bool
    {
        return isset($get['jaam_preview']) && '1' === (string) $get['jaam_preview'];
    }

    /** @param string[] $caps */
    public static function canPreview(array $caps): bool
    {
        return [] !== array_intersect(self::capabilities(), $caps);
    }

    public static function maybeRender(): void
    {
        if (!self::isPreviewRequest($_GET)) { // phpcs:ignore -- read-only flag
            return;
        }
        $caps = [];
        if (function_exists('current_user_can')) {
            foreach (self::capabilities() as $cap) {
                if (current_user_can($cap)) {
                    $caps[] = $cap;
                }
            }
        }
        if (!self::canPreview($caps)) {
            if (function_exists('status_header')) {
                status_header(403);
            }
            echo '<!DOCTYPE html><html lang="fa" dir="rtl"><head><meta charset="utf-8">'
                . '<title>پیش‌نمایش</title></head><body><p>'
                . esc_html__('دسترسی به پیش‌نمایش برای شما مجاز نیست.', 'jaamstore')
                . '</p></body></html>';
            exit;
        }
        if (function_exists('nocache_headers')) {
            nocache_headers();
        }
        header('X-Robots-Tag: noindex, nofollow');
        echo self::renderHtml(self::optionValues(), self::previewNonce(), self::bundleUrl());
        exit;
    }

    private static function previewNonce(): string
    {
        return function_exists('wp_create_nonce')
            ? wp_create_nonce(self::NONCE_ACTION) : '';
    }

    /**
     * Font-aware home bundle with a version query (fix round 2,
     * seo-perf §9): previously always the font variant with no
     * ?ver=, so a missing font file 404'd inside the preview and
     * bundle updates could sit in browser cache indefinitely.
     * Enqueue::bundlePath picks -nofont while the font is absent.
     */
    private static function bundleUrl(): string
    {
        if (!function_exists('get_template_directory_uri')) {
            return '';
        }
        $bundle = class_exists(Enqueue::class)
            ? Enqueue::bundlePath('home')
            : 'assets/css/bundles/bundle-home-nofont.css';
        $version = class_exists(Enqueue::class)
            ? Enqueue::ASSET_VERSION : '1';
        if (function_exists('get_template_directory')) {
            $path = get_template_directory() . '/' . $bundle;
            if (is_readable($path)) {
                $version = (string) filemtime($path);
            }
        }
        return get_template_directory_uri() . '/' . $bundle
            . '?ver=' . rawurlencode($version);
    }

    /** @return array<string,mixed> decoded core options or [] */
    private static function optionValues(): array
    {
        if (!class_exists('JaamStoreCore\\Options\\OptionsStore')
            || !isset($GLOBALS['wpdb'])) {
            return [];
        }
        try {
            return \JaamStoreCore\Options\OptionsStore::make()->get();
        } catch (\Throwable) {
            return [];
        }
    }

    /**
     * Visible link destination (fix round 3, merchant §3): the
     * preview is non-navigable, so the target URL is shown as
     * text the merchant can verify; empty says so plainly.
     */
    private static function destinationHtml(string $url): string
    {
        if ('' === trim($url)) {
            return ' <span class="jaam-preview-destination">مقصد لینک: تنظیم نشده</span>';
        }
        return ' <span class="jaam-preview-destination">مقصد لینک: '
            . '<span dir="ltr">' . esc_html($url) . '</span></span>';
    }

    /**
     * Hero image URL from the stored image value: attachment
     * (id) beats studio preset, same precedence as the panel.
     *
     * @param array<string,mixed> $image
     */
    private static function imageUrl(array $image): string
    {
        $id = (int) ($image['id'] ?? 0);
        if ($id > 0 && function_exists('wp_get_attachment_image_url')) {
            $url = wp_get_attachment_image_url($id, 'large');
            if (is_string($url) && '' !== $url) {
                return $url;
            }
        }
        $preset = (string) ($image['preset'] ?? '');
        if ('' !== $preset && function_exists('get_template_directory_uri')) {
            return get_template_directory_uri() . '/assets/images/' . $preset;
        }
        return is_string($image['url'] ?? null) ? $image['url'] : '';
    }

    /**
     * Banner/brand rows with image + destination (fix round 4):
     * side/dual banners and brands were name-only in preview.
     *
     * @param array<int,mixed> $rows
     */
    private static function bannerHtml(array $rows, string $slot, string $title): string
    {
        $html = '<section data-preview-banners="' . esc_attr($slot) . '"><h3>'
            . esc_html($title) . '</h3>';
        foreach ($rows as $row) {
            if (!is_array($row)) {
                continue;
            }
            $image = is_array($row['image'] ?? null) ? $row['image'] : [];
            $url = self::imageUrl($image);
            $name = (string) ($row['title'] ?? $row['name'] ?? '');
            $html .= '<div class="jaam-preview-banner">'
                . ('' !== $url
                    ? '<img class="jaam-preview-hero-image" src="' . esc_url($url)
                        . '" alt="' . esc_attr((string) ($image['alt'] ?? '')) . '">'
                    : '<p>تصویر این بنر انتخاب نشده است.</p>')
                . '<strong>' . esc_html($name) . '</strong>'
                . ('' !== (string) ($row['subtitle'] ?? '')
                    ? '<p>' . esc_html((string) $row['subtitle']) . '</p>' : '')
                . self::destinationHtml((string) ($row['url'] ?? ''))
                . '</div>';
        }
        return $html . '</section>';
    }

    /** Labelled value or honest «تنظیم نشده» (identity/contact). */
    private static function labelledHtml(string $label, string $key, array $values, bool $ltr = false): string
    {
        $value = trim((string) ($values[$key] ?? ''));
        return '<p>' . esc_html($label) . ': '
            . '<span data-preview-field="' . esc_attr($key) . '"'
            . ($ltr ? ' dir="ltr"' : '') . '>'
            . esc_html('' !== $value ? $value : 'تنظیم نشده (در سایت نشان داده نمی‌شود)')
            . '</span></p>';
    }

    /**
     * Pure render (unit-tested): interactive elements are
     * tabindex="-1"; the inline script verifies origin + nonce
     * before applying any unsaved field value.
     *
     * @param array<string,mixed> $values
     */
    public static function renderHtml(array $values, string $nonce, string $bundleUrl): string
    {
        $brand = (string) ($values['brand_name'] ?? 'جم استور');
        $placeholder = (string) ($values['search_placeholder'] ?? 'جستجوی محصول…');
        $groups = is_array($values['megamenu_groups'] ?? null)
            ? $values['megamenu_groups'] : [];
        $slides = is_array($values['hero_slides'] ?? null)
            ? $values['hero_slides'] : [];
        $sections = is_array($values['home_sections'] ?? null)
            ? $values['home_sections'] : [];

        $html = '<!DOCTYPE html><html lang="fa" dir="rtl"><head><meta charset="utf-8">'
            . '<meta name="viewport" content="width=device-width, initial-scale=1">'
            . '<meta name="robots" content="noindex, nofollow">'
            . '<title>پیش‌نمایش جم استور</title>';
        if ('' !== $bundleUrl) {
            $html .= '<link rel="stylesheet" href="' . esc_url($bundleUrl) . '">';
        }
        // Persian section names (fix round 2): raw keys never
        // reach the merchant; same map drives the live script.
        $sectionLabels = [
            'hero' => 'اسلایدر هیرو',
            'side_banners' => 'بنرهای کنار اسلایدر',
            'category_orbs' => 'گوی‌های دسته‌بندی',
            'rail_1' => 'ردیف اول محصولات',
            'dual_banners' => 'بنرهای دوگانه',
            'brands' => 'خرید بر اساس برند',
            'rail_2' => 'ردیف دوم محصولات',
            'magazine_benefits' => 'تازه‌های مجله و مزیت‌ها',
        ];
        // Preview-only bits (hero image + link destination, fix
        // round 3) are not in the front bundle; keep them inline.
        $html .= '<style>.jaam-preview-hero-image{display:block;max-width:100%;height:auto}'
            . '.jaam-preview-destination{display:block;font-size:.85em;opacity:.85}</style>';
        $html .= '</head><body class="jaam-preview-doc">'
            . '<header class="jaam-preview-header">'
            . '<a href="#" tabindex="-1" aria-disabled="true" data-preview-field="brand_name">'
            . esc_html($brand) . '</a>'
            . '<form role="search"><input type="search" tabindex="-1" readonly'
            . ' data-preview-placeholder="search_placeholder" placeholder="'
            . esc_attr($placeholder) . '"></form>'
            . '<nav aria-label="مگامنو"><ul data-preview-megamenu>';
        foreach ($groups as $group) {
            if (!is_array($group) || '' === (string) ($group['title'] ?? '')) {
                continue;
            }
            $html .= '<li><a href="#" tabindex="-1" aria-disabled="true">'
                . esc_html((string) $group['title']) . '</a>'
                . self::destinationHtml((string) ($group['view_all_url'] ?? ''));
            foreach ((array) ($group['columns'] ?? []) as $column) {
                if (!is_array($column)) {
                    continue;
                }
                $html .= '<div class="jaam-preview-column"><strong>'
                    . esc_html((string) ($column['title'] ?? '')) . '</strong><ul>';
                foreach ((array) ($column['links'] ?? []) as $link) {
                    $label = is_array($link) ? (string) ($link['label'] ?? '') : '';
                    if ('' !== $label) {
                        $html .= '<li><a href="#" tabindex="-1" aria-disabled="true">'
                            . esc_html($label) . '</a>'
                            . self::destinationHtml((string) ($link['url'] ?? ''))
                            . '</li>';
                    }
                }
                $html .= '</ul></div>';
            }
            $html .= '</li>';
        }
        $html .= '</ul></nav></header><main><div data-preview-hero>';
        foreach ($slides as $slide) {
            if (!is_array($slide)) {
                continue;
            }
            $image = is_array($slide['image'] ?? null) ? $slide['image'] : [];
            $imageUrl = self::imageUrl($image);
            $html .= '<section class="jaam-preview-hero">'
                . ('' !== $imageUrl
                    ? '<img class="jaam-preview-hero-image" src="' . esc_url($imageUrl)
                        . '" alt="' . esc_attr((string) ($image['alt'] ?? '')) . '">'
                    : '<p class="jaam-preview-hero-empty">تصویر هیرو انتخاب نشده است.</p>')
                . '<h2>' . esc_html((string) ($slide['title'] ?? '')) . '</h2><p>'
                . esc_html((string) ($slide['subtitle'] ?? '')) . '</p>'
                . '<button type="button" tabindex="-1" aria-disabled="true">'
                . esc_html((string) ($slide['button_text'] ?? '')) . '</button>'
                . self::destinationHtml((string) ($slide['url'] ?? ''))
                . '</section>';
        }
        $html .= '</div><ol class="jaam-preview-sections" data-preview-sections>';
        foreach ($sections as $section) {
            if (!is_array($section) || empty($section['enabled'])) {
                continue;
            }
            $key = (string) ($section['key'] ?? '');
            $html .= '<li>' . esc_html($sectionLabels[$key] ?? $key) . '</li>';
        }
        $html .= '</ol>'
            . self::bannerHtml(
                is_array($values['hero_side_banners'] ?? null) ? $values['hero_side_banners'] : [],
                'hero_side_banners', 'بنرهای کنار اسلایدر')
            . self::bannerHtml(
                is_array($values['dual_banners'] ?? null) ? $values['dual_banners'] : [],
                'dual_banners', 'بنرهای دوگانه')
            . self::bannerHtml(
                is_array($values['brand_items'] ?? null) ? $values['brand_items'] : [],
                'brand_items', 'خرید بر اساس برند');
        // Identity + contact preview (fix round 4, merchant):
        // logo/brand/footer and contact channels, empty stated.
        $logo = is_array($values['logo_image'] ?? null) ? $values['logo_image'] : [];
        $logoUrl = self::imageUrl($logo);
        $html .= '<section data-preview-identity><h3>هویت برند</h3>'
            . ('' !== $logoUrl
                ? '<img class="jaam-preview-hero-image" data-preview-logo src="'
                    . esc_url($logoUrl) . '" alt="لوگوی فروشگاه">'
                : '<p data-preview-logo-empty>لوگو انتخاب نشده است؛ نشان پیش‌فرض قالب دیده می‌شود.</p>')
            . self::labelledHtml('نام برند', 'brand_name', $values)
            . self::labelledHtml('درباره فروشگاه (فوتر)', 'about_text', $values)
            . self::labelledHtml('متن پایین فوتر', 'footer_copyright', $values)
            . '</section><section data-preview-contact><h3>اطلاعات تماس</h3>'
            . self::labelledHtml('موبایل مشاوره خرید', 'consult_mobile', $values, true)
            . self::labelledHtml('تلفن ثابت', 'landline_phone', $values, true)
            . self::labelledHtml('ایمیل تماس', 'contact_email', $values, true)
            . self::labelledHtml('نشانی فروشگاه', 'store_address', $values)
            . self::labelledHtml('کد پستی', 'postal_code', $values, true)
            . self::labelledHtml('ساعت کاری', 'working_hours', $values);
        foreach ([
            'social_instagram' => 'اینستاگرام', 'social_telegram' => 'تلگرام',
            'social_whatsapp' => 'واتساپ', 'social_eitaa' => 'ایتا',
            'social_rubika' => 'روبیکا', 'map_url' => 'لینک مسیریابی نقشه',
        ] as $key => $label) {
            $html .= self::labelledHtml($label, $key, $values, true);
        }
        $html .= '</section></main>'
            . '<script>(function(){var nonce='
            . json_encode($nonce)
            . ';var imgBase='
            . json_encode(function_exists('get_template_directory_uri')
                ? get_template_directory_uri() . '/assets/images/' : '')
            . ';var labels=' . json_encode($sectionLabels, JSON_UNESCAPED_UNICODE)
            . ';document.addEventListener("click",function(e){e.preventDefault();},true);'
            . 'function rows(v){return Array.isArray(v)?v:(v&&typeof v==="object"?Object.values(v):[]);}'
            . 'function el(tag,text){var n=document.createElement(tag);n.textContent=text||"";return n;}'
            . 'function link(text){var a=el("a",text);a.href="#";a.tabIndex=-1;'
            . 'a.setAttribute("aria-disabled","true");return a;}'
            // Visible destination (fix round 3): text only,
            // never a navigable href from unsaved data.
            . 'function dest(url){var sp=el("span",url?("مقصد لینک: "+url):"مقصد لینک: تنظیم نشده");'
            . 'sp.className="jaam-preview-destination";return sp;}'
            . 'window.addEventListener("message",function(event){'
            . 'if(event.origin!==window.location.origin)return;'
            . 'var data=event.data||{};'
            . 'if(data.type!=="jaam-preview"||!nonce||data.nonce!==nonce)return;'
            . 'var fields=data.fields||{};'
            . 'document.querySelectorAll("[data-preview-field]").forEach(function(n){'
            . 'var key=n.getAttribute("data-preview-field");'
            . 'if(typeof fields[key]==="string")n.textContent=fields[key]||'
            . '(key==="brand_name"?"جم استور":"تنظیم نشده (در سایت نشان داده نمی‌شود)");});'
            // Live logo (fix round 4): panel enriches image.url.
            . 'var logoImg=document.querySelector("[data-preview-logo]");'
            . 'var logoEmpty=document.querySelector("[data-preview-logo-empty]");'
            . 'if(fields.logo_image!==undefined){var li=fields.logo_image||{};'
            . 'var lsrc=li.url||(li.preset?imgBase+li.preset:"");'
            . 'if(lsrc&&/^(https?:\/\/|\/)/.test(lsrc)){'
            . 'if(!logoImg){logoImg=document.createElement("img");'
            . 'logoImg.className="jaam-preview-hero-image";'
            . 'logoImg.setAttribute("data-preview-logo","");logoImg.alt="لوگوی فروشگاه";'
            . 'document.querySelector("[data-preview-identity]")?.appendChild(logoImg);}'
            . 'logoImg.src=lsrc;logoImg.hidden=false;if(logoEmpty)logoEmpty.hidden=true;}'
            . 'else{if(logoImg)logoImg.hidden=true;if(logoEmpty)logoEmpty.hidden=false;}}'
            // Live banners/brands: image + title + destination.
            . '["hero_side_banners","dual_banners","brand_items"].forEach(function(slot){'
            . 'var box=document.querySelector("[data-preview-banners=\""+slot+"\"]");'
            . 'if(!box||fields[slot]===undefined)return;'
            . 'var heading=box.querySelector("h3");box.textContent="";'
            . 'if(heading)box.appendChild(heading);'
            . 'rows(fields[slot]).forEach(function(row){if(!row)return;'
            . 'var div=el("div");div.className="jaam-preview-banner";'
            . 'var im2=row.image||{};var src2=im2.url||(im2.preset?imgBase+im2.preset:"");'
            . 'if(src2&&/^(https?:\/\/|\/)/.test(src2)){var pic=document.createElement("img");'
            . 'pic.className="jaam-preview-hero-image";pic.src=src2;pic.alt=im2.alt||"";div.appendChild(pic);}'
            . 'else{div.appendChild(el("p","تصویر این بنر انتخاب نشده است."));}'
            . 'div.appendChild(el("strong",row.title||row.name||""));'
            . 'if(row.subtitle)div.appendChild(el("p",row.subtitle));'
            . 'div.appendChild(dest(row.url||""));box.appendChild(div);});});'
            . 'document.querySelectorAll("[data-preview-placeholder]").forEach(function(n){'
            . 'var key=n.getAttribute("data-preview-placeholder");'
            . 'if(typeof fields[key]==="string")n.placeholder=fields[key];});'
            // Live megamenu: groups + columns + links rebuilt with
            // textContent only (unsaved HTML never injected).
            . 'var menu=document.querySelector("[data-preview-megamenu]");'
            . 'if(menu&&fields.megamenu_groups!==undefined){menu.textContent="";'
            . 'rows(fields.megamenu_groups).forEach(function(group){'
            . 'if(!group||!group.title)return;var li=el("li");li.appendChild(link(group.title));'
            . 'li.appendChild(dest(group.view_all_url||""));'
            . 'rows(group.columns).forEach(function(column){'
            . 'var div=el("div");div.className="jaam-preview-column";'
            . 'div.appendChild(el("strong",column.title||""));var ul=el("ul");'
            . 'rows(column.links).forEach(function(item){'
            . 'if(item&&item.label){var itemLi=el("li");itemLi.appendChild(link(item.label));'
            . 'itemLi.appendChild(dest(item.url||""));'
            . 'ul.appendChild(itemLi);}});div.appendChild(ul);li.appendChild(div);});'
            . 'menu.appendChild(li);});}'
            // Live hero: every slide, not only the first title.
            . 'var hero=document.querySelector("[data-preview-hero]");'
            . 'if(hero&&fields.hero_slides!==undefined){hero.textContent="";'
            . 'rows(fields.hero_slides).forEach(function(slide){'
            . 'if(!slide)return;var sec=el("section");sec.className="jaam-preview-hero";'
            // Hero image live (fix round 3): panel enriches
            // image.url from its DOM preview (attachment), or
            // the studio preset resolves against imgBase. Only
            // http(s)/relative URLs are assigned to src.
            . 'var img=slide.image||{};var src=img.url||(img.preset?imgBase+img.preset:"");'
            . 'if(src&&/^(https?:\/\/|\/)/.test(src)){var im=document.createElement("img");'
            . 'im.className="jaam-preview-hero-image";im.src=src;im.alt=img.alt||"";sec.appendChild(im);}'
            . 'else{sec.appendChild(el("p","تصویر هیرو انتخاب نشده است."));}'
            . 'sec.appendChild(el("h2",slide.title||""));'
            . 'sec.appendChild(el("p",slide.subtitle||""));'
            . 'var btn=el("button",slide.button_text||"");btn.type="button";btn.tabIndex=-1;'
            . 'btn.setAttribute("aria-disabled","true");sec.appendChild(btn);'
            . 'sec.appendChild(dest(slide.url||""));'
            . 'hero.appendChild(sec);});}'
            // Live home sections: order + enabled, Persian names.
            . 'var list=document.querySelector("[data-preview-sections]");'
            . 'if(list&&fields.home_sections!==undefined){list.textContent="";'
            . 'rows(fields.home_sections).forEach(function(section){'
            . 'if(!section||!(section.enabled===true||section.enabled==="1"||section.enabled===1))return;'
            . 'list.appendChild(el("li",labels[section.key]||section.key||""));});}'
            . '});})();</script>'
            . '</body></html>';
        return $html;
    }
}
