<?php
namespace JaamStore\Admin\MetaBoxes;
use JaamStore\Admin\ThemeOptions\OptionsSchema;

final class CategoryTermMeta {
    public static function fields(): array {
        return [
            'cat_art'=>['تصویر گوی','image'], 'orb_style'=>['استایل گوی','select','orange',OptionsSchema::ORBS],
            'cord'=>['سیم مکمل شارژر','toggle'], 'fallback_img'=>['تصویر محصولات بدون عکس','image'],
            'short_label'=>['عنوان کوتاه • پیش‌فرض بدون پیشوند گوشی'], 'show_orb'=>['نمایش در گوی‌های صفحه اصلی','toggle'],
            'orb_order'=>['ترتیب نمایش','number',0],
        ];
    }
}
