<?php
declare(strict_types=1);
namespace JaamStore\Admin\MetaBoxes;

/** Describe the four service page editors. */
final class ServicePagesMetaBox
{
    /**
     * @return array<string,mixed>
     */
    public static function fields(): array
    {
        return [
            'faq' => [
                __( 'سوالات متداول', 'jaamstore' ),
                [
                    'faq_sections' => [
                        'label' => __('بخش‌های پرسش و پاسخ', 'jaamstore'),
                        'type' => 'rows',
                        'initial' => [],
                        'rules' => [
                            'title' => ['label' => __('موضوع', 'jaamstore')],
                            'questions' => [
                                'label' => __('پرسش‌ها', 'jaamstore'),
                                'type' => 'rows',
                                'initial' => [],
                                'rules' => [
                                    'title' => ['label' => __('پرسش', 'jaamstore')],
                                    'answer' => ['label' => __('پاسخ', 'jaamstore'), 'type' => 'rich'],
                                ],
                            ],
                        ],
                    ],
                ],
            ],
            'terms' => [
                __( 'قوانین و مقررات', 'jaamstore' ),
                [
                    'terms_notice' => ['label' => __('هشدار بالای صفحه', 'jaamstore'), 'type' => 'area'],
                    'clauses' => [
                        'label' => __('بندهای قوانین • خالی برای استفاده از تیترهای متن برگه', 'jaamstore'),
                        'type' => 'rows',
                        'initial' => [],
                        'rules' => [
                            'title' => ['label' => __('سرفصل', 'jaamstore')],
                            'body' => ['label' => __('متن بند', 'jaamstore'), 'type' => 'rich'],
                        ],
                    ],
                ],
            ],
            'licenses' => [
                __( 'مجوزهای فروشگاه', 'jaamstore' ),
                [
                    'license_icon' => ['label'=>__('آیکون کارت','jaamstore'),'type'=>'icon','initial'=>'file-badge'],
                    'license_title' => [
                        'label' => __('عنوان کارت', 'jaamstore'),
                        'type' => 'text',
                        'initial' => __( 'مجوزهای فروشگاه', 'jaamstore' ),
                    ],
                    'license_description' => ['label' => __('توضیحات', 'jaamstore'), 'type' => 'area'],
                    'badges' => [
                        'label' => __('اینماد، ساماندهی و اتحادیه', 'jaamstore'),
                        'type' => 'rows',
                        'initial' => [],
                        'rules' => [
                            'title' => ['label' => __('نام مجوز', 'jaamstore')],
                            'image' => ['label' => __('تصویر', 'jaamstore'), 'type' => 'image'],
                            'html' => [
                                'label' => __('کد نماد (پیوند و تصویر امن)', 'jaamstore'),
                                'type' => 'badge',
                            ],
                        ],
                    ],
                ],
            ],
            'contact' => [
                __( 'ارتباط با ما • اطلاعات اصلی از تنظیمات تماس جم استور', 'jaamstore' ),
                [
                    'location_title' => ['label'=>__('عنوان مکان','jaamstore'),'initial'=>__( 'نشانی فروشگاه', 'jaamstore' )],
                    'contact_art' => [
                        'label' => __('تصویر فروشگاه', 'jaamstore'),
                        'type' => 'image',
                        'initial' => 'store/gear.webp',
                    ],
                    'map_embed' => [
                        'label' => __('کد iframe گوگل، نشان یا بلد', 'jaamstore'),
                        'type' => 'map',
                    ],
                    'channels' => [
                        'label' => __('شعب و راه‌های ارتباطی', 'jaamstore'),
                        'type' => 'rows',
                        'initial' => [],
                        'rules' => [
                            'title' => ['label' => __('عنوان', 'jaamstore')],
                            'details' => ['label' => __('ساعات کار و نشانی', 'jaamstore'), 'type' => 'area'],
                            'url' => ['label' => __('لینک', 'jaamstore'), 'type' => 'url'],
                        ],
                    ],
                ],
            ],
        ];
    }
}
