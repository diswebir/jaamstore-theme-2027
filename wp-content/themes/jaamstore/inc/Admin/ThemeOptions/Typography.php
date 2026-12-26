<?php
declare(strict_types=1);
namespace JaamStore\Admin\ThemeOptions;

/** Only named font stacks and enumerated metrics may enter the stylesheet. */
final class Typography {
	private const STACKS = array(
		'vazir'    => 'Vazirmatn,Tahoma,sans-serif',
		'lalezar'  => 'JaamLalezar,Vazirmatn,sans-serif',
		'sahel'    => 'JaamSahel,Vazirmatn,sans-serif',
		'shabnam'  => 'JaamShabnam,Vazirmatn,sans-serif',
		'samim'    => 'JaamSamim,Vazirmatn,sans-serif',
		'parastoo' => 'JaamParastoo,Vazirmatn,serif',
		'gandom'   => 'JaamGandom,Vazirmatn,sans-serif',
		'kufi'     => 'JaamKufi,Vazirmatn,sans-serif',
		'rubik'    => 'JaamRubik,Vazirmatn,sans-serif',
		'changa'   => 'JaamChanga,Vazirmatn,sans-serif',
		'baloo'    => 'JaamBaloo,Vazirmatn,sans-serif',
		'messiri'  => 'JaamMessiri,Vazirmatn,sans-serif',
		'markazi'  => 'JaamMarkazi,Vazirmatn,serif',
		'sans'     => 'JaamSans,Vazirmatn,sans-serif',
		'naskh'    => 'JaamNaskh,Vazirmatn,serif',
		'system'   => 'system-ui,Tahoma,sans-serif',
		'tahoma'   => 'Tahoma,Arial,sans-serif',
	);

	private const PRELOADS = array(
		'lalezar'  => 'lalezar/font.woff2',
		'sahel'    => 'sahel/sahel-400.woff2',
		'shabnam'  => 'shabnam/shabnam-400.woff2',
		'samim'    => 'samim/samim-400.woff2',
		'parastoo' => 'parastoo/parastoo-400.woff2',
		'gandom'   => 'gandom/font.woff2',
		'kufi'     => 'noto-kufi/font.woff2',
		'rubik'    => 'rubik/font.woff2',
		'changa'   => 'changa/font.woff2',
		'baloo'    => 'baloo/font.woff2',
		'messiri'  => 'el-messiri/font.woff2',
		'markazi'  => 'markazi/font.woff2',
		'sans'     => 'noto-sans/font.woff2',
		'naskh'    => 'noto-naskh/font.woff2',
		'system'   => '',
		'tahoma'   => '',
	);

	private const TARGETS = array(
		'base'    => 'body',
		'heading' => 'body :is(h1,h2,h3,h4,h5,h6)',
		'menu'    => 'body :is(.nav-row,.drawer-services,.mobile-bottom) :is(a,button,span),body .site-header :is(.account-link,.nav-choice,.frame-links a)',
		'card'    => 'body .product-card .card-data h3',
		'price'   => 'body .money b,body .detail-price .money b,body .lookup-price',
		'article' => 'body .article-body,body .article-body :is(p,li,blockquote),body .article-preview p',
		'actions' => 'body :is(.button,.add-button,.single_add_to_cart_button)',
		'forms'   => 'body :is(input,select,textarea)',
		'footer'  => 'body .footer :is(a,p,h3,.frame-item,.footer-end)',
	);

	/**
	 * Map all allowed built-in and uploaded custom font keys to CSS stacks.
	 *
	 * @return array<string,string>
	 */
	public static function stacks(): array {
		return self::STACKS + CustomFonts::stacks();
	}

	/**
	 * Map all allowed built-in and uploaded custom font keys to labels.
	 *
	 * @return array<string,string>
	 */
	public static function choices(): array {
		return array(
			'vazir'    => __( 'وزیرمتن', 'jaamstore' ),
			'lalezar'  => __( 'لاله‌زار (تیتر)', 'jaamstore' ),
			'sahel'    => __( 'ساحل', 'jaamstore' ),
			'shabnam'  => __( 'شبنم', 'jaamstore' ),
			'samim'    => __( 'صمیم', 'jaamstore' ),
			'parastoo' => __( 'پرستو', 'jaamstore' ),
			'gandom'   => __( 'گندم', 'jaamstore' ),
			'kufi'     => __( 'نوتو کوفی', 'jaamstore' ),
			'rubik'    => __( 'روبیک', 'jaamstore' ),
			'changa'   => __( 'چانگا', 'jaamstore' ),
			'baloo'    => __( 'بالو', 'jaamstore' ),
			'messiri'  => __( 'المسیری', 'jaamstore' ),
			'markazi'  => __( 'مرکزی (تحریری)', 'jaamstore' ),
			'sans'     => __( 'نوتو سنس عربی', 'jaamstore' ),
			'naskh'    => __( 'نوتو نسخ عربی', 'jaamstore' ),
			'system'   => __( 'فونت سیستم', 'jaamstore' ),
			'tahoma'   => 'Tahoma',
		) + CustomFonts::choices();
	}

	/** @return array<string,mixed> */
	public static function fields(): array {
		$labels = array(
			'base'    => __( 'متن پایه سایت', 'jaamstore' ),
			'heading' => __( 'تیترها', 'jaamstore' ),
			'menu'    => __( 'منو و ناوبری', 'jaamstore' ),
			'card'    => __( 'نام محصول در کارت', 'jaamstore' ),
			'price'   => __( 'مبلغ و قیمت', 'jaamstore' ),
			'article' => __( 'متن مجله', 'jaamstore' ),
			'actions' => __( 'دکمه‌های عملیاتی', 'jaamstore' ),
			'forms'   => __( 'ورودی‌های فرم', 'jaamstore' ),
			'footer'  => __( 'متن فوتر', 'jaamstore' ),
		);
		$auto   = array( 'auto' => __( 'پیش‌فرض قالب', 'jaamstore' ) );
		$fonts  = $auto + self::choices();
		$stacks = self::stacks();
		$result = array();
		foreach ( $labels as $key => $label ) {
			$sizes = $auto;
			foreach ( range( 12, 'heading' === $key ? 44 : 24 ) as $px ) {
				$sizes[ 'v' . $px ] = $px . ' px';
			}
			$controls = array(
				'family'  => array( __( 'خانواده فونت', 'jaamstore' ), $fonts ),
				'weight'  => array(
					__( 'ضخامت', 'jaamstore' ),
					$auto + array(
						'v400' => '400',
						'v500' => '500',
						'v600' => '600',
						'v700' => '700',
						'v800' => '800',
						'v900' => '900',
					),
				),
				'desktop' => array( __( 'اندازه دسکتاپ', 'jaamstore' ), $sizes ),
				'mobile'  => array( __( 'اندازه موبایل و تبلت', 'jaamstore' ), $sizes ),
				'leading' => array(
					__( 'ارتفاع خط', 'jaamstore' ),
					$auto + array(
						'v140' => '1.4',
						'v160' => '1.6',
						'v180' => '1.8',
						'v200' => '2',
						'v220' => '2.2',
						'v240' => '2.4',
					),
				),
				'words'   => array(
					__( 'فاصله واژه‌ها', 'jaamstore' ),
					$auto + array(
						'v0' => '0 px',
						'v1' => '1 px',
						'v2' => '2 px',
						'v3' => '3 px',
					),
				),
			);
			$rules    = array();
			foreach ( $controls as $name => [$title, $choices] ) {
				$rules[ $name ] = array(
					'type'    => 'select',
					'initial' => 'auto',
					'label'   => $title,
					'rules'   => $choices,
				);
			}
			$result[ $key ] = array(
				'type'   => 'group',
				'label'  => $label,
				'rules'  => $rules,
				'stacks' => $stacks,
			);
		}
		return $result;
	}

	/** Resolve the local bundled font path for the first paint. */
	public static function preload(): string {
		$family = (string) jaam_settings( 'typography' )['base']['family'];
		if ( isset( self::PRELOADS[ $family ] ) ) {
			return self::PRELOADS[ $family ];
		}
		if ( str_starts_with( $family, 'cf_' ) ) {
			return '';
		}
		return 'vazirmatn/vazirmatn-arabic-wght-normal.woff2';
	}

	/** Resolve the full URL of the WOFF2 font to preload (bundled or uploaded). */
	public static function preload_url(): string {
		$family = (string) jaam_settings( 'typography' )['base']['family'];
		if ( str_starts_with( $family, 'cf_' ) ) {
			return CustomFonts::preload_url( $family );
		}
		$file = self::preload();
		return '' !== $file ? get_theme_file_uri( 'assets/fonts/' . $file ) : '';
	}

	/** Keep untouched breakpoints and components on their native responsive rules. */
	public static function css(): string {
		$stacks = self::stacks();
		$used   = array();
		$css    = '';
		foreach ( jaam_settings( 'typography' ) as $key => $style ) {
			$selector = self::TARGETS[ $key ];
			$family   = (string) $style['family'];
			if ( str_starts_with( $family, 'cf_' ) && isset( $stacks[ $family ] ) ) {
				$used[] = $family;
			}
			$stack = $stacks[ $family ] ?? '';
			$props = $stack ? 'font-family:' . $stack . ';' : '';
			foreach ( array(
				'weight'  => 'font-weight',
				'leading' => 'line-height',
				'words'   => 'word-spacing',
			) as $metric => $property ) {
				if ( 'auto' !== $style[ $metric ] ) {
					$value  = (int) substr( $style[ $metric ], 1 );
					$props .= $property . ':' . ( 'leading' === $metric ? $value / 100 : $value ) . ( 'words' === $metric ? 'px;' : ';' );
				}
			}
			if ( $props ) {
				$css .= $selector . '{' . $props . '}';
			}
			foreach ( array(
				'desktop' => 'min-width:960px',
				'mobile'  => 'max-width:959px',
			) as $device => $query ) {
				if ( 'auto' !== $style[ $device ] ) {
					$css .= '@media(' . $query . '){' . $selector . '{font-size:' . (int) substr( $style[ $device ], 1 ) . 'px}}';
				}
			}
		}
		return ( $used ? CustomFonts::css( array_values( array_unique( $used ) ) ) : '' ) . $css;
	}
}
