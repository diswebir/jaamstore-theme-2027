<?php
declare(strict_types=1);
namespace JaamStore\Admin\MetaBoxes;

/** Define per-product display and selling overrides. */
final class ProductMetaBox
{
    /**
     * @return array<string,mixed>
     */
    public static function fields(): array
    {
        return [
            'short_name' => ['label' => __('نام کوتاه کارت • پیش‌فرض از عنوان محصول', 'jaamstore')],
            'caption' => ['label' => __('زیرعنوان • پیش‌فرض از حافظه و رم', 'jaamstore')],
            'price_mode' => [
                'label' => __('روش فروش', 'jaamstore'),
                'type' => 'select',
                'initial' => 'auto',
                'rules' => ['auto' => __( 'خودکار بر اساس قیمت و موجودی', 'jaamstore' ), 'inquiry' => __( 'فقط استعلام تلفنی', 'jaamstore' )],
            ],
            'colors' => [
                'label' => __('رنگ‌ها • در صورت خالی بودن از ویژگی رنگ', 'jaamstore'),
                'type' => 'rows',
                'initial' => [],
                'rules' => [
                    'title' => ['label' => __('نام رنگ', 'jaamstore')],
                    'color' => [
                        'label' => __('کد رنگ', 'jaamstore'),
                        'type' => 'color',
                        'initial' => '#242630',
                    ],
                ],
            ],
            'warranty' => ['label' => __('گارانتی', 'jaamstore')],
            'in_box' => ['label' => __('اقلام همراه کالا', 'jaamstore')],
            'custom_specs' => [
                'label' => __('مشخصات فنی', 'jaamstore'),
                'type' => 'rows',
                'initial' => [],
                'rules' => [
                    'group' => ['label' => __('گروه مشخصات', 'jaamstore'), 'type' => 'spec'],
                    'title' => ['label' => __('ویژگی', 'jaamstore')],
                    'value' => ['label' => __('مقدار', 'jaamstore')],
                ],
            ],
        ];
    }
}
