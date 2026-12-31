<?php
declare(strict_types=1);
namespace JaamStore\Admin\ThemeOptions;

/** Additional classic controls, kept separate from the catalog's data mappings. */
final class Customization {
	/**
	 * @param array<string,string> $titles
	 * @return array<string,mixed>
	 */
	private static function labels( string $label, array $titles ): array {
		$rules = array();
		foreach ( $titles as $key => $title ) {
			$rules[ $key ] = array(
				'label'   => $title,
				'initial' => $title,
			);
		}
		return array(
			'type'  => 'group',
			'label' => $label,
			'rules' => $rules,
		);
	}

	/**
	 * Build dropdown definitions for selecting a product card design per storefront section.
	 *
	 * @return array<string,array<string,mixed>>
	 */
	private static function card_fields(): array {
		$designs = array(
			'classic'  => __( 'پیش‌فرض (طرح رفرنس)', 'jaamstore' ),
			'modern'   => __( 'طرح ۱ — مینیمال مدرن', 'jaamstore' ),
			'commerce' => __( 'طرح ۲ — پرکنتراست فروشگاهی', 'jaamstore' ),
			'compact'  => __( 'طرح ۴ — فشرده و اسکن‌پذیر', 'jaamstore' ),
			'dark'     => __( 'دارک پریمیوم (تیره طلایی)', 'jaamstore' ),
			'ticket'   => __( 'بلیت مشخصات فنی', 'jaamstore' ),
			'tray'     => __( 'لایه‌دار شناور', 'jaamstore' ),
		);
		$scoped  = array( 'inherit' => __( 'پیروی از پیش‌فرض کل سایت', 'jaamstore' ) ) + $designs;
		$fields  = array(
			'default' => array(
				'label'   => __( 'طرح پیش‌فرض کل سایت', 'jaamstore' ),
				'type'    => 'select',
				'initial' => 'classic',
				'rules'   => $designs,
			),
		);
		foreach ( array(
			'home_first'           => __( 'ریل اول صفحه اصلی', 'jaamstore' ),
			'home_second'          => __( 'ریل دوم صفحه اصلی', 'jaamstore' ),
			'archive'              => __( 'فروشگاه و دسته‌بندی‌ها', 'jaamstore' ),
			'search'               => __( 'نتایج جستجو', 'jaamstore' ),
			'related'              => __( 'محصولات مشابه صفحه محصول', 'jaamstore' ),
			'wishlist'             => __( 'صفحه علاقه‌مندی‌ها', 'jaamstore' ),
			'wishlist_recommended' => __( 'پیشنهادهای صفحه علاقه‌مندی‌ها', 'jaamstore' ),
		) as $key => $label ) {
			$fields[ $key ] = array(
				'label'   => $label,
				'type'    => 'select',
				'initial' => 'inherit',
				'rules'   => $scoped,
			);
		}
		return $fields;
	}

	/** @return array<string,array<string,mixed>> */
	public static function fields(): array {
		$colors = array();
		foreach ( array(
			'yellow'       => __( 'رنگ اصلی', 'jaamstore' ),
			'yellow-hover' => __( 'رنگ اصلی هنگام اشاره', 'jaamstore' ),
			'cream'        => __( 'پس‌زمینه ملایم', 'jaamstore' ),
			'lemon'        => __( 'تأکید روشن', 'jaamstore' ),
			'ink'          => __( 'عنوان‌ها', 'jaamstore' ),
			'text'         => __( 'متن اصلی', 'jaamstore' ),
			'secondary'    => __( 'متن فرعی', 'jaamstore' ),
			'gray'         => __( 'خاکستری', 'jaamstore' ),
			'line'         => __( 'حاشیه‌ها', 'jaamstore' ),
			'light'        => __( 'سطوح روشن', 'jaamstore' ),
			'green'        => __( 'موفقیت', 'jaamstore' ),
			'alert'        => __( 'خطا', 'jaamstore' ),
			'background'   => __( 'پس‌زمینه سایت', 'jaamstore' ),
			'notice'       => __( 'پس‌زمینه نوار اعلان', 'jaamstore' ),
			'notice_text'  => __( 'متن نوار اعلان', 'jaamstore' ),
		) as $key => $title ) {
			$colors[ $key ] = array(
				'type'  => 'color',
				'label' => $title,
			);
		}
		return array(
			'appearance' => array(
				'palette'          => array(
					'label' => __( 'رنگ‌ها • خالی برای پیش‌فرض قالب', 'jaamstore' ),
					'type'  => 'group',
					'rules' => $colors,
				),
				'width'            => array(
					'label'   => __( 'حداکثر عرض سایت', 'jaamstore' ),
					'type'    => 'select',
					'initial' => 'v1352',
					'rules'   => array(
						'v1152' => '1152',
						'v1280' => '1280',
						'v1352' => '1352',
						'v1440' => '1440',
						'v1600' => '1600',
					),
				),
				'size'             => array(
					'label'   => __( 'اندازه پایه متن', 'jaamstore' ),
					'type'    => 'select',
					'initial' => 'v15',
					'rules'   => array(
						'v14' => '14',
						'v15' => '15',
						'v16' => '16',
						'v17' => '17',
						'v18' => '18',
					),
				),
				'radius'           => array(
					'label'   => __( 'گردی گوشه‌ها', 'jaamstore' ),
					'type'    => 'select',
					'initial' => 'v18',
					'rules'   => array(
						'v0'  => '0',
						'v8'  => '8',
						'v12' => '12',
						'v18' => '18',
						'v24' => '24',
					),
				),
				'gap'              => array(
					'label'   => __( 'فاصله بخش‌ها', 'jaamstore' ),
					'type'    => 'select',
					'initial' => 'v18',
					'rules'   => array(
						'v12' => '12',
						'v16' => '16',
						'v18' => '18',
						'v24' => '24',
						'v32' => '32',
					),
				),
				'columns'          => array(
					'label'   => __( 'ستون محصولات دسکتاپ', 'jaamstore' ),
					'type'    => 'select',
					'initial' => 'v4',
					'rules'   => array(
						'v3' => '3',
						'v4' => '4',
						'v5' => '5',
					),
				),
				'related_posts'    => array(
					'label'   => __( 'تعداد مطالب مرتبط', 'jaamstore' ),
					'type'    => 'select',
					'initial' => 'v3',
					'rules'   => array(
						'v0' => '0',
						'v2' => '2',
						'v3' => '3',
						'v4' => '4',
						'v6' => '6',
					),
				),
				'related_products' => array(
					'label'   => __( 'تعداد محصولات مشابه', 'jaamstore' ),
					'type'    => 'select',
					'initial' => 'v8',
					'rules'   => array(
						'v0'  => '0',
						'v4'  => '4',
						'v6'  => '6',
						'v8'  => '8',
						'v10' => '10',
						'v12' => '12',
					),
				),
				'features'         => array(
					'label'   => __( 'تعداد ویژگی‌های اصلی', 'jaamstore' ),
					'type'    => 'select',
					'initial' => 'v6',
					'rules'   => array(
						'v0' => '0',
						'v2' => '2',
						'v4' => '4',
						'v6' => '6',
					),
				),
				'crumbs'           => array(
					'label'   => __( 'نمایش مسیر راهنما', 'jaamstore' ),
					'type'    => 'toggle',
					'initial' => true,
				),
				'page_title'       => array(
					'label'   => __( 'عنوان برگه‌های معمولی', 'jaamstore' ),
					'type'    => 'toggle',
					'initial' => true,
				),
				'footer'           => array(
					'label'   => __( 'نمایش پابرگ', 'jaamstore' ),
					'type'    => 'toggle',
					'initial' => true,
				),
				'swatches'         => array(
					'label'   => __( 'نمایش رنگ‌ها روی کارت محصول', 'jaamstore' ),
					'type'    => 'toggle',
					'initial' => true,
				),
				'caption'          => array(
					'label'   => __( 'زیرعنوان کارت محصول', 'jaamstore' ),
					'type'    => 'toggle',
					'initial' => true,
				),
				'cards'            => array(
					'label' => __( 'طرح کارت محصول در هر بخش', 'jaamstore' ),
					'type'  => 'group',
					'rules' => self::card_fields(),
				),
				'comments'         => array(
					'label'   => __( 'دیدگاه‌های مقاله', 'jaamstore' ),
					'type'    => 'toggle',
					'initial' => true,
				),
				'toc'              => array(
					'label'   => __( 'فهرست مطالب مقاله', 'jaamstore' ),
					'type'    => 'toggle',
					'initial' => true,
				),
			),
			'labels'     => array(
				'general'  => self::labels(
					__( 'سربرگ، پابرگ و جستجو', 'jaamstore' ),
					array(
						'account'    => __( 'حساب کاربری', 'jaamstore' ),
						'back'       => __( 'بازگشت به بالا', 'jaamstore' ),
						'quick'      => __( 'دسترسی سریع', 'jaamstore' ),
						'services'   => __( 'خدمات مشتریان', 'jaamstore' ),
						'support'    => __( 'پشتیبانی و مشاوره', 'jaamstore' ),
						'all'        => __( 'مشاهده همه', 'jaamstore' ),
						'search'     => __( 'نتایج جستجو', 'jaamstore' ),
						'products'   => __( 'محصولات', 'jaamstore' ),
						'articles'   => __( 'مقالات مجله', 'jaamstore' ),
						'missing'    => __( 'صفحه پیدا نشد', 'jaamstore' ),
						'home'       => __( 'بازگشت به خانه', 'jaamstore' ),
						'categories' => __( 'همه دسته‌ها', 'jaamstore' ),
					)
				),
				'catalog'  => self::labels(
					__( 'کاتالوگ و محصول', 'jaamstore' ),
					array(
						'filters'     => __( 'فیلترها', 'jaamstore' ),
						'clear'       => __( 'حذف همه', 'jaamstore' ),
						'available'   => __( 'فقط محصولات موجود', 'jaamstore' ),
						'apply'       => __( 'اعمال فیلترها', 'jaamstore' ),
						'sku'         => __( 'کد کالا:', 'jaamstore' ),
						'features'    => __( 'ویژگی‌های اصلی', 'jaamstore' ),
						'spec_link'   => __( 'مشاهده مشخصات کامل', 'jaamstore' ),
						'promise'     => __( 'تضمین اصالت کالا · ارسال به سراسر ایران', 'jaamstore' ),
						'inquiry'     => __( 'استعلام از فروشگاه', 'jaamstore' ),
						'specs'       => __( 'مشخصات فنی', 'jaamstore' ),
						'about'       => __( 'درباره محصول', 'jaamstore' ),
						'similar'     => __( 'محصولات مشابه', 'jaamstore' ),
						'compare'     => __( 'پیشنهادهای مقایسه', 'jaamstore' ),
						'wishlist'    => __( 'هنوز محصولی نشان نکرده‌اید', 'jaamstore' ),
						'recommended' => __( 'محصولات پیشنهادی', 'jaamstore' ),
					)
				),
				'customer' => self::labels(
					__( 'حساب، سبد، سفارش و ارتباط', 'jaamstore' ),
					array(
						'orders'        => __( 'سفارش‌های من', 'jaamstore' ),
						'tracking_code' => __( 'کد پیگیری یا شماره سفارش', 'jaamstore' ),
						'track'         => __( 'پیگیری سفارش', 'jaamstore' ),
						'cart'          => __( 'سبد خرید', 'jaamstore' ),
						'delivery'      => __( 'مشخصات تحویل', 'jaamstore' ),
						'submit'        => __( 'ثبت درخواست سفارش', 'jaamstore' ),
						'empty'         => __( 'سبد خرید خالی است', 'jaamstore' ),
						'empty_hint'    => __( 'برای افزودن کالا به فروشگاه بروید.', 'jaamstore' ),
						'store'         => __( 'مشاهده فروشگاه', 'jaamstore' ),
						'summary'       => __( 'خلاصه سفارش', 'jaamstore' ),
						'checkout'      => __( 'ادامه خرید و تسویه', 'jaamstore' ),
						'return_cart'   => __( 'بازگشت به سبد خرید', 'jaamstore' ),
						'copy'          => __( 'کپی کد پیگیری', 'jaamstore' ),
						'map'           => __( 'مسیریابی روی نقشه', 'jaamstore' ),
						'branch'        => __( 'ارتباط با شعبه', 'jaamstore' ),
					)
				),
				'journal'  => self::labels(
					__( 'مجله', 'jaamstore' ),
					array(
						'size'      => __( 'اندازه متن', 'jaamstore' ),
						'toc'       => __( 'فهرست مطالب', 'jaamstore' ),
						'all_posts' => __( 'همه مقاله‌ها', 'jaamstore' ),
						'related'   => __( 'مطالب مرتبط', 'jaamstore' ),
					)
				),
			),
			'placements' => array(
				'items' => array(
					'label' => __( 'افزودن محتوای مرتب‌شونده • عنوان، متن یا تصویر را وارد کنید', 'jaamstore' ),
					'type'  => 'rows',
					'rules' => array(
						'enabled'  => array(
							'label'   => __( 'نمایش', 'jaamstore' ),
							'type'    => 'toggle',
							'initial' => true,
						),
						'position' => array(
							'label'   => __( 'جایگاه', 'jaamstore' ),
							'type'    => 'select',
							'initial' => 'notice',
							'rules'   => array(
								'notice'  => __( 'نوار اعلان بالای هدر', 'jaamstore' ),
								'header'  => __( 'زیر هدر', 'jaamstore' ),
								'footer'  => __( 'بالای پابرگ', 'jaamstore' ),
								'buy'     => __( 'داخل جعبه خرید محصول', 'jaamstore' ),
								'article' => __( 'پایان مقاله', 'jaamstore' ),
							),
						),
						'scope'    => array(
							'label'   => __( 'محدوده نمایش', 'jaamstore' ),
							'type'    => 'select',
							'initial' => 'all',
							'rules'   => array(
								'all'     => __( 'همه سایت', 'jaamstore' ),
								'home'    => __( 'صفحه اصلی', 'jaamstore' ),
								'shop'    => __( 'فروشگاه و دسته محصولات', 'jaamstore' ),
								'product' => __( 'محصول', 'jaamstore' ),
								'blog'    => __( 'مجله و مقاله', 'jaamstore' ),
								'search'  => __( 'جستجو', 'jaamstore' ),
								'pages'   => __( 'برگه‌ها', 'jaamstore' ),
								'missing' => __( 'خطای ۴۰۴', 'jaamstore' ),
							),
						),
						'page'     => array(
							'label' => __( 'فقط در این برگه • اختیاری', 'jaamstore' ),
							'type'  => 'page',
						),
						'title'    => array( 'label' => __( 'عنوان', 'jaamstore' ) ),
						'body'     => array(
							'label' => __( 'محتوا', 'jaamstore' ),
							'type'  => 'rich',
						),
						'image'    => array(
							'label' => __( 'تصویر', 'jaamstore' ),
							'type'  => 'image',
						),
						'button'   => array( 'label' => __( 'متن دکمه', 'jaamstore' ) ),
						'url'      => array(
							'label' => __( 'نشانی دکمه', 'jaamstore' ),
							'type'  => 'url',
						),
					),
				),
			),
		);
	}
}
