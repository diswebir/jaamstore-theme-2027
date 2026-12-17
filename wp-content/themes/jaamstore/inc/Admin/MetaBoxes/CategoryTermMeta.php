<?php
declare(strict_types=1);
namespace JaamStore\Admin\MetaBoxes;
use JaamStore\Admin\ThemeOptions\OptionsSchema;

/** Configure product category artwork and ordering. */
final class CategoryTermMeta {

    /**
     * Describe editor fields, choices and defaults.
     *
     * @return array<string,mixed>
     */
    public static function fields(): array {
        return array(
            'cat_art'      => array(
                'label' => __( 'تصویر گوی', 'jaamstore' ),
                'type'  => 'image',
            ),
            'orb_style'    => array(
                'label'   => __( 'استایل گوی', 'jaamstore' ),
                'type'    => 'select',
                'initial' => 'orange',
                'rules'   => OptionsSchema::orbs(),
            ),
            'cord'         => array(
                'label' => __( 'سیم مکمل شارژر', 'jaamstore' ),
                'type'  => 'toggle',
            ),
            'fallback_img' => array(
                'label' => __( 'تصویر محصولات بدون عکس', 'jaamstore' ),
                'type'  => 'image',
            ),
            'short_label'  => array( 'label' => __( 'عنوان کوتاه • پیش‌فرض بدون پیشوند گوشی', 'jaamstore' ) ),
            'show_orb'     => array(
                'label' => __( 'نمایش در گوی‌های صفحه اصلی', 'jaamstore' ),
                'type'  => 'toggle',
            ),
            'orb_order'    => array(
                'label'   => __( 'ترتیب نمایش', 'jaamstore' ),
                'type'    => 'number',
                'initial' => 0,
            ),
        );
    }
}
