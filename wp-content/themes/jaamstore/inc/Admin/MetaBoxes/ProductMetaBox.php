<?php
declare(strict_types=1);
namespace JaamStore\Admin\MetaBoxes;

/** Define per-product display and selling overrides. */
final class ProductMetaBox {

    /**
     * Describe editor fields, choices and defaults.
     *
     * @return array<string,mixed>
     */
    public static function fields(): array {
        return array(
            'short_name'   => array( 'label' => __( 'نام کوتاه کارت • پیش‌فرض از عنوان محصول', 'jaamstore' ) ),
            'caption'      => array( 'label' => __( 'زیرعنوان • پیش‌فرض از حافظه و رم', 'jaamstore' ) ),
            'price_mode'   => array(
                'label'   => __( 'روش فروش', 'jaamstore' ),
                'type'    => 'select',
                'initial' => 'auto',
                'rules'   => array(
                    'auto'    => __( 'خودکار بر اساس قیمت و موجودی', 'jaamstore' ),
                    'inquiry' => __( 'فقط استعلام تلفنی', 'jaamstore' ),
                ),
            ),
            'colors'       => array(
                'label'   => __( 'رنگ‌ها • در صورت خالی بودن از ویژگی رنگ', 'jaamstore' ),
                'type'    => 'rows',
                'initial' => array(),
                'rules'   => array(
                    'title' => array( 'label' => __( 'نام رنگ', 'jaamstore' ) ),
                    'color' => array(
                        'label'   => __( 'کد رنگ', 'jaamstore' ),
                        'type'    => 'color',
                        'initial' => '#242630',
                    ),
                ),
            ),
            'warranty'     => array( 'label' => __( 'گارانتی', 'jaamstore' ) ),
            'in_box'       => array( 'label' => __( 'اقلام همراه کالا', 'jaamstore' ) ),
            'custom_specs' => array(
                'label'   => __( 'مشخصات فنی', 'jaamstore' ),
                'type'    => 'rows',
                'initial' => array(),
                'rules'   => array(
                    'group' => array(
                        'label' => __( 'گروه مشخصات', 'jaamstore' ),
                        'type'  => 'spec',
                    ),
                    'title' => array( 'label' => __( 'ویژگی', 'jaamstore' ) ),
                    'value' => array( 'label' => __( 'مقدار', 'jaamstore' ) ),
                ),
            ),
        );
    }
}
