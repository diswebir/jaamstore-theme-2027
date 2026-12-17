<?php
declare(strict_types=1);
namespace JaamStore\Admin\MetaBoxes;
use JaamStore\Admin\ThemeOptions\OptionsSchema;

/** Configure product category artwork and ordering. */
final class CategoryTermMeta
{
    /**
     * @return array<string,mixed>
     */
    public static function fields(): array
    {
        return [
            'cat_art' => ['label' => __('تصویر گوی', 'jaamstore'), 'type' => 'image'],
            'orb_style' => [
                'label' => __('استایل گوی', 'jaamstore'),
                'type' => 'select',
                'initial' => 'orange',
                'rules' => OptionsSchema::orbs(),
            ],
            'cord' => ['label' => __('سیم مکمل شارژر', 'jaamstore'), 'type' => 'toggle'],
            'fallback_img' => ['label' => __('تصویر محصولات بدون عکس', 'jaamstore'), 'type' => 'image'],
            'short_label' => ['label' => __('عنوان کوتاه • پیش‌فرض بدون پیشوند گوشی', 'jaamstore')],
            'show_orb' => ['label' => __('نمایش در گوی‌های صفحه اصلی', 'jaamstore'), 'type' => 'toggle'],
            'orb_order' => ['label' => __('ترتیب نمایش', 'jaamstore'), 'type' => 'number', 'initial' => 0],
        ];
    }
}
