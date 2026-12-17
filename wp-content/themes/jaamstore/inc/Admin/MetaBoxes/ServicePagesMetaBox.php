<?php
declare(strict_types=1);
namespace JaamStore\Admin\MetaBoxes;

/** Describe the four service page editors. */
final class ServicePagesMetaBox {

    /**
     * Describe editor fields, choices and defaults.
     *
     * @return array<string,mixed>
     */
    public static function fields(): array {
        return array(
            'faq'      => array(
                __( 'سوالات متداول', 'jaamstore' ),
                array(
                    'faq_sections' => array(
                        'label'   => __( 'بخش‌های پرسش و پاسخ', 'jaamstore' ),
                        'type'    => 'rows',
                        'initial' => array(),
                        'rules'   => array(
                            'title'     => array( 'label' => __( 'موضوع', 'jaamstore' ) ),
                            'questions' => array(
                                'label'   => __( 'پرسش‌ها', 'jaamstore' ),
                                'type'    => 'rows',
                                'initial' => array(),
                                'rules'   => array(
                                    'title'  => array( 'label' => __( 'پرسش', 'jaamstore' ) ),
                                    'answer' => array(
                                        'label' => __( 'پاسخ', 'jaamstore' ),
                                        'type'  => 'rich',
                                    ),
                                ),
                            ),
                        ),
                    ),
                ),
            ),
            'terms'    => array(
                __( 'قوانین و مقررات', 'jaamstore' ),
                array(
                    'terms_notice' => array(
                        'label' => __( 'هشدار بالای صفحه', 'jaamstore' ),
                        'type'  => 'area',
                    ),
                    'clauses'      => array(
                        'label'   => __( 'بندهای قوانین • خالی برای استفاده از تیترهای متن برگه', 'jaamstore' ),
                        'type'    => 'rows',
                        'initial' => array(),
                        'rules'   => array(
                            'title' => array( 'label' => __( 'سرفصل', 'jaamstore' ) ),
                            'body'  => array(
                                'label' => __( 'متن بند', 'jaamstore' ),
                                'type'  => 'rich',
                            ),
                        ),
                    ),
                ),
            ),
            'licenses' => array(
                __( 'مجوزهای فروشگاه', 'jaamstore' ),
                array(
                    'license_icon'        => array(
                        'label'   => __( 'آیکون کارت', 'jaamstore' ),
                        'type'    => 'icon',
                        'initial' => 'file-badge',
                    ),
                    'license_title'       => array(
                        'label'   => __( 'عنوان کارت', 'jaamstore' ),
                        'type'    => 'text',
                        'initial' => __( 'مجوزهای فروشگاه', 'jaamstore' ),
                    ),
                    'license_description' => array(
                        'label' => __( 'توضیحات', 'jaamstore' ),
                        'type'  => 'area',
                    ),
                    'badges'              => array(
                        'label'   => __( 'اینماد، ساماندهی و اتحادیه', 'jaamstore' ),
                        'type'    => 'rows',
                        'initial' => array(),
                        'rules'   => array(
                            'title' => array( 'label' => __( 'نام مجوز', 'jaamstore' ) ),
                            'image' => array(
                                'label' => __( 'تصویر', 'jaamstore' ),
                                'type'  => 'image',
                            ),
                            'html'  => array(
                                'label' => __( 'کد نماد (پیوند و تصویر امن)', 'jaamstore' ),
                                'type'  => 'badge',
                            ),
                        ),
                    ),
                ),
            ),
            'contact'  => array(
                __( 'ارتباط با ما • اطلاعات اصلی از تنظیمات تماس جم استور', 'jaamstore' ),
                array(
                    'location_title' => array(
                        'label'   => __( 'عنوان مکان', 'jaamstore' ),
                        'initial' => __( 'نشانی فروشگاه', 'jaamstore' ),
                    ),
                    'contact_art'    => array(
                        'label'   => __( 'تصویر فروشگاه', 'jaamstore' ),
                        'type'    => 'image',
                        'initial' => 'store/gear.webp',
                    ),
                    'map_embed'      => array(
                        'label' => __( 'کد iframe گوگل، نشان یا بلد', 'jaamstore' ),
                        'type'  => 'map',
                    ),
                    'channels'       => array(
                        'label'   => __( 'شعب و راه‌های ارتباطی', 'jaamstore' ),
                        'type'    => 'rows',
                        'initial' => array(),
                        'rules'   => array(
                            'title'   => array( 'label' => __( 'عنوان', 'jaamstore' ) ),
                            'details' => array(
                                'label' => __( 'ساعات کار و نشانی', 'jaamstore' ),
                                'type'  => 'area',
                            ),
                            'url'     => array(
                                'label' => __( 'لینک', 'jaamstore' ),
                                'type'  => 'url',
                            ),
                        ),
                    ),
                ),
            ),
        );
    }
}
