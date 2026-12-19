<?php
declare(strict_types=1);
namespace JaamStore\Admin\ThemeOptions;

/** Only named font stacks and enumerated metrics may enter the stylesheet. */
final class Typography {
	private const STACKS  = array(
		'vazir'  => 'Vazirmatn,Tahoma,sans-serif',
		'sans'   => 'JaamSans,Vazirmatn,sans-serif',
		'naskh'  => 'JaamNaskh,Vazirmatn,serif',
		'system' => 'system-ui,Tahoma,sans-serif',
		'tahoma' => 'Tahoma,Arial,sans-serif',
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
		$fonts  = $auto + array(
			'vazir'  => __( 'وزیرمتن', 'jaamstore' ),
			'sans'   => __( 'نوتو سنس عربی', 'jaamstore' ),
			'naskh'  => __( 'نوتو نسخ عربی', 'jaamstore' ),
			'system' => __( 'فونت سیستم', 'jaamstore' ),
			'tahoma' => 'Tahoma',
		);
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
				'stacks' => self::STACKS,
			);
		}
		return $result;
	}

	/** Resolve the local font for the first paint. */
	public static function preload(): string {
		return match ( jaam_settings( 'typography' )['base']['family'] ) {
			'sans'=>'noto-sans/font.woff2',
			'naskh'=>'noto-naskh/font.woff2',
			'system', 'tahoma'=>'',
			default=>'vazirmatn/vazirmatn-arabic-wght-normal.woff2',
		};
	}

	/** Keep untouched breakpoints and components on their native responsive rules. */
	public static function css(): string {
		$css = '';
		foreach ( jaam_settings( 'typography' ) as $key => $style ) {
			$selector = self::TARGETS[ $key ];
			$stack    = self::STACKS[ $style['family'] ] ?? '';
			$props    = $stack ? 'font-family:' . $stack . ';' : '';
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
		return $css;
	}
}
