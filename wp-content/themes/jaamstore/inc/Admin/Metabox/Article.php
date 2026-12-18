<?php
declare(strict_types=1);

namespace JaamStore\Admin\Metabox;

/**
 * Magazine article metabox (JS-P2-T39, T40): featured flag with the
 * other-featured warning, megamenu short title, manual reading time,
 * TOC toggle + heading hint, card preview.
 */
final class Article
{
    /**
     * @param array<string,mixed> $values decoded values by meta key
     * @param array{title?:string,category?:string,other_featured_title?:string,heading_count?:int} $context
     * @param array<string,string[]> $errors
     * @param string[] $warnings
     */
    public static function render(array $values, array $context = [], array $errors = [], array $warnings = []): string
    {
        $err = static fn (string $key): array => $errors[$key] ?? [];
        $featured = !empty($values['_jaam_is_featured_post']);
        $reading = $values['_jaam_reading_time'] ?? null;

        $html = '<div class="jaam-metabox">' . Fields::nonce() . Fields::summary($errors, $warnings);
        $html .= Fields::checkbox('_jaam_is_featured_post',
            'مقاله ویژه (کارت عریض بالای مجله)', $featured,
            ['errors' => $err('_jaam_is_featured_post')]);
        if ($featured && !empty($context['other_featured_title'])) {
            $html .= '<p class="jaam-metabox-warning" role="status">'
                . esc_html(sprintf(
                    __('مقاله ویژه دیگری هم هست: «%s». در سایت جدیدترین مقاله ویژه نمایش داده می‌شود.', 'jaamstore'),
                    (string) $context['other_featured_title']
                )) . '</p>';
        }
        $html .= Fields::text('_jaam_menu_short_title', 'عنوان کوتاه مگامنو',
            (string) ($values['_jaam_menu_short_title'] ?? ''), [
                'max' => 64, 'errors' => $err('_jaam_menu_short_title'),
                'hint' => 'اختیاری؛ خالی یعنی عنوان اصلی مقاله.',
            ]);
        $html .= Fields::text('_jaam_reading_time', 'زمان مطالعه دستی (دقیقه)',
            null === $reading ? '' : (string) $reading, [
                'type' => 'number', 'errors' => $err('_jaam_reading_time'),
                'hint' => 'اختیاری و عدد مثبت؛ خالی یعنی محاسبه خودکار از متن.',
            ]);
        $html .= Fields::checkbox('_jaam_enable_toc', 'فهرست مطالب خودکار',
            !isset($values['_jaam_enable_toc']) || !empty($values['_jaam_enable_toc']),
            ['errors' => $err('_jaam_enable_toc')]);
        if (isset($context['heading_count']) && (int) $context['heading_count'] < 2) {
            $html .= '<p class="description">'
                . esc_html__('برای فهرست مطالب دست‌کم دو تیتر H2 در متن بگذارید.', 'jaamstore')
                . '</p>';
        }
        // Card preview (JS-P2-T40).
        $html .= '<div class="jaam-card-preview" data-jaam-article-preview aria-hidden="true">'
            . '<strong>' . esc_html((string) ($context['title'] ?? 'عنوان مقاله')) . '</strong>'
            . '<span>' . esc_html((string) ($context['category'] ?? '')) . '</span>'
            . ($featured ? '<span>' . esc_html__('ویژه', 'jaamstore') . '</span>' : '')
            . (null !== $reading
                ? '<span>' . esc_html(sprintf(__('%s دقیقه مطالعه', 'jaamstore'), (string) $reading)) . '</span>'
                : '')
            . '</div>';
        return $html . '</div>';
    }
}
