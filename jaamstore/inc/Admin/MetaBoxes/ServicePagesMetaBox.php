<?php
declare( strict_types=1 );
/**
 * متاباکس‌های کلاسیک برگه‌های خدماتی (FAQ، قوانین، مجوزها، ارتباط با ما).
 *
 * پلن فاز ۲ گام ۳: به محض انتخاب یکی از ۴ قالب خدماتی در باکس «قالب برگه»,
 * متاباکس اختصاصی همان برگه فعال می‌شود (در غیر این صورت راهنما نشان داده
 * می‌شود و داده قالب‌های دیگر دست نخورده می‌ماند).
 *
 * @package JaamStore
 * @subpackage Admin\MetaBoxes
 */

namespace JaamStore\Admin\MetaBoxes;

use JaamStore\Admin\ThemeOptions\OptionsSchema;

class ServicePagesMetaBox {

	use FieldRenderer;

	// قالب‌ها در فاز ۷ ساخته شدند و در SYSTEM_PAGES قالب می‌گیرند؛ این نگاشت
	// تشخیص «قالب انتخاب‌شده» است و فعال‌سازی متاباکس همان قالب (فاز ۲).
	public const TEMPLATES = [
		'faq' => 'page-templates/template-faq.php',
		'terms' => 'page-templates/template-terms.php',
		'licenses' => 'page-templates/template-licenses.php',
		'contact' => 'page-templates/template-contact.php',
	];

	public static function register(): void {
		add_action( 'add_meta_boxes_page', [ __CLASS__, 'add_boxes' ] );
		add_action( 'save_post_page', [ __CLASS__, 'save' ], 10 );
	}

	public static function add_boxes(): void {
		$boxes = [
			'faq' => __( 'سوالات متداول جم استور', 'jaamstore' ),
			'terms' => __( 'قوانین و مقررات جم استور', 'jaamstore' ),
			'licenses' => __( 'مجوزهای فروشگاه', 'jaamstore' ),
			'contact' => __( 'ارتباط با ما', 'jaamstore' ),
		];
		foreach ( $boxes as $kind => $title ) {
			add_meta_box(
				'jaam-service-' . $kind,
				$title,
				[ __CLASS__, 'render_' . $kind ],
				'page',
				'normal',
				'default'
			);
		}
	}

	private static function meta( int $id, string $key ) {
		$value = get_post_meta( $id, $key, true );
		return false === $value ? '' : $value;
	}

	private static function current_template( int $post_id ): string {
		if ( ! function_exists( 'get_page_template_slug' ) ) {
			return '';
		}
		return (string) get_page_template_slug( $post_id );
	}

	private static function template_note( int $post_id, string $kind ): ?string {
		if ( self::current_template( $post_id ) === self::TEMPLATES[ $kind ] ) {
			return null;
		}
		$names = [
			'faq' => 'خدمات مشتریان: سوالات متداول',
			'terms' => 'خدمات مشتریان: قوانین و مقررات',
			'licenses' => 'خدمات مشتریان: مجوزهای فروشگاه',
			'contact' => 'خدمات مشتریان: ارتباط با ما',
		];
		return '<p class="jaam-template-note" data-jaam-template-note>'
			. esc_html__(
				sprintf(
					/* translators: %s: نام قالب برگه */
					'این بخش وقتی فعال می‌شود که از باکس «قالب برگه» گزینه «%s» انتخاب شده باشد.',
					$names[ $kind ]
				),
				'jaamstore'
			)
			. '</p>';
	}

	private static function nonce_html(): string {
		return wp_nonce_field( 'jaam_service_meta', 'jaam_service_nonce', true, false );
	}

	/* ---------------- FAQ ---------------- */

	public static function render_faq( $post ): void {
		$id = (int) $post->ID;
		echo self::nonce_html(); // phpcs:ignore WordPress.Security.EscapeOutput
		$note = self::template_note( $id, 'faq' );
		$is_active_template = null === $note;

		$i = new self();
		$sections = self::meta( $id, '_jaam_faq_sections' );
		$sections = is_array( $sections ) ? $sections : [];

		$html = '<div class="jaam-metabox' . ( $is_active_template ? '' : ' jaam-service-inactive' ) . '" data-jaam-service-box="faq">';
		if ( null !== $note ) {
			$html .= $note;
		}
		$html .= '<div class="jaam-service-fields">';
		$html .= '<p class="description">' . esc_html__( 'هر بخش (مثل «راهنمای خرید و سفارش» یا «ارسال و گارانتی») چند پرسش دارد؛ ترتیب بخش‌ها و پرسش‌ها با درگ‌کردن عنوان‌ها عوض می‌شود و در فرانت‌اند به آکاردئون با جستجوی زنده تبدیل می‌شوند.', 'jaamstore' ) . '</p>';
		$html .= $i->repeater(
			'jaam-faq-sections',
			__( 'بخش‌های سوالات متداول', 'jaamstore' ),
			$sections,
			static function ( string $idx, array $section ) use ( $i ): string {
				$base = '_jaam_faq_sections[' . $idx . ']';
				$out = $i->repeater_text( $base . '[title]', __( 'عنوان بخش', 'jaamstore' ), self::safe_str( $section['title'] ?? '' ), true );
				$questions = isset( $section['questions'] ) && is_array( $section['questions'] ) ? $section['questions'] : [];
				$out .= $i->repeater(
					'jaam-faq-questions-' . $idx,
					__( 'پرسش‌های این بخش', 'jaamstore' ),
					$questions,
					static function ( string $qidx, array $question ) use ( $i, $base ): string {
						$qbase = $base . '[questions][' . $qidx . ']';
						return $i->repeater_text( $qbase . '[q]', __( 'عنوان پرسش', 'jaamstore' ), self::safe_str( $question['q'] ?? '' ), true )
							. $i->field_textarea( $qbase . '[a]', __( 'متن پاسخ', 'jaamstore' ), self::safe_str( $question['a'] ?? '' ) );
					},
					__( 'افزودن پرسش به این بخش', 'jaamstore' ),
					[ 'q' => '', 'a' => '' ],
					true
				);
				return $out;
			},
			__( 'افزودن بخش سوالات', 'jaamstore' ),
			[ 'title' => '', 'questions' => [] ]
		);
		$html .= '</div></div>';
		echo $html; // phpcs:ignore WordPress.Security.EscapeOutput
	}

	/* ---------------- قوانین ---------------- */

	public static function render_terms( $post ): void {
		$id = (int) $post->ID;
		echo self::nonce_html(); // phpcs:ignore WordPress.Security.EscapeOutput
		$note = self::template_note( $id, 'terms' );
		$is_active_template = null === $note;

		$i = new self();
		$items = self::meta( $id, '_jaam_terms_items' );
		$items = is_array( $items ) ? $items : [];

		$html = '<div class="jaam-metabox' . ( $is_active_template ? '' : ' jaam-service-inactive' ) . '" data-jaam-service-box="terms">';
		if ( null !== $note ) {
			$html .= $note;
		}
		$html .= '<div class="jaam-service-fields">';
		$html .= $i->field_textarea( '_jaam_terms_notice', __( 'متن کادر هشدار زرد بالای صفحه', 'jaamstore' ), self::safe_str( self::meta( $id, '_jaam_terms_notice' ) ) );
		$html .= '<p class="description">' . esc_html__( 'اگر تکرارگر بندها خالی باشد، در فرانت‌اند متن ویرایشگر کلاسیک برگه بر اساس تیترهای H2/H3 به آکاردئون تبدیل می‌شود.', 'jaamstore' ) . '</p>';
		$html .= $i->repeater(
			'jaam-terms-items',
			__( 'بندهای قوانین', 'jaamstore' ),
			$items,
			static function ( string $idx, array $row ) use ( $i ): string {
				$base = '_jaam_terms_items[' . $idx . ']';
				return $i->repeater_text( $base . '[title]', __( 'عنوان سرفصل قانون', 'jaamstore' ), self::safe_str( $row['title'] ?? '' ), true )
					. $i->field_textarea( $base . '[body]', __( 'متن کامل بند', 'jaamstore' ), self::safe_str( $row['body'] ?? '' ) );
			},
			__( 'افزودن بند قانون', 'jaamstore' ),
			[ 'title' => '', 'body' => '' ]
		);
		$html .= '</div></div>';
		echo $html; // phpcs:ignore WordPress.Security.EscapeOutput
	}

	/* ---------------- مجوزها ---------------- */

	public static function render_licenses( $post ): void {
		$id = (int) $post->ID;
		echo self::nonce_html(); // phpcs:ignore WordPress.Security.EscapeOutput
		$note = self::template_note( $id, 'licenses' );
		$is_active_template = null === $note;

		$i = new self();
		$badges = self::meta( $id, '_jaam_licenses_badges' );
		$badges = is_array( $badges ) ? $badges : [];

		$html = '<div class="jaam-metabox' . ( $is_active_template ? '' : ' jaam-service-inactive' ) . '" data-jaam-service-box="licenses">';
		if ( null !== $note ) {
			$html .= $note;
		}
		$html .= '<div class="jaam-service-fields">';
		$html .= $i->field_text( '_jaam_licenses_title', __( 'عنوان کارت مجوزها', 'jaamstore' ), self::safe_str( self::meta( $id, '_jaam_licenses_title' ) ), [], __( 'پیش‌فرض: مجوزهای شرکت همراه جم اسپادانا', 'jaamstore' ) );
		$html .= $i->field_textarea( '_jaam_licenses_text', __( 'متن توضیحی کارت', 'jaamstore' ), self::safe_str( self::meta( $id, '_jaam_licenses_text' ) ) );
		$html .= '<p class="description">' . esc_html__( 'کد HTML نمادها (اینماد، نشان ملی ثبت، اتحادیه کسب‌وکارهای مجازی) فقط توسط مدیران سایت (manage_options) ذخیره می‌شود و در چیدمان کارت مجوزها نمایش داده می‌شود.', 'jaamstore' ) . '</p>';
		$html .= $i->repeater(
			'jaam-licenses-badges',
			__( 'نمادها و مجوزها', 'jaamstore' ),
			$badges,
			static function ( string $idx, array $row ) use ( $i ): string {
				$base = '_jaam_licenses_badges[' . $idx . ']';
				return $i->repeater_text( $base . '[title]', __( 'عنوان نماد', 'jaamstore' ), self::safe_str( $row['title'] ?? '' ), true )
					. $i->field_image( $base . '[image]', __( 'تصویر نماد (اختیاری)', 'jaamstore' ), self::safe_str( $row['image'] ?? '' ) )
					. $i->field_textarea( $base . '[html]', __( 'کد HTML نماد', 'jaamstore' ), self::safe_str( $row['html'] ?? '' ) );
			},
			__( 'افزودن نماد', 'jaamstore' ),
			[ 'title' => '', 'image' => '', 'html' => '' ]
		);
		$html .= '</div></div>';
		echo $html; // phpcs:ignore WordPress.Security.EscapeOutput
	}

	/* ---------------- ارتباط با ما ---------------- */

	public static function render_contact( $post ): void {
		$id = (int) $post->ID;
		echo self::nonce_html(); // phpcs:ignore WordPress.Security.EscapeOutput
		$note = self::template_note( $id, 'contact' );
		$is_active_template = null === $note;

		$i = new self();
		$channels = self::meta( $id, '_jaam_contact_channels' );
		$channels = is_array( $channels ) ? $channels : [];

		$html = '<div class="jaam-metabox' . ( $is_active_template ? '' : ' jaam-service-inactive' ) . '" data-jaam-service-box="contact">';
		if ( null !== $note ) {
			$html .= $note;
		}
		$html .= '<div class="jaam-service-fields">';
		$html .= '<p class="description">' . esc_html__( 'اطلاعات تماس، آدرس و کد پستی از تب ۲ داشبورد جم استور خوانده می‌شود؛ موارد زیر فقط برای سفارشی‌سازی همین برگه است.', 'jaamstore' ) . '</p>';
		$contact_image = self::safe_str( self::meta( $id, '_jaam_contact_image' ) );
		if ( '' === $contact_image ) {
			$contact_image = 'store:gear';
		}
		$html .= $i->field_image( '_jaam_contact_image', __( 'تصویر کارت فروشگاه', 'jaamstore' ), $contact_image, __( 'پیش‌فرض آرت‌ورک استودیویی gear است؛ می‌توانید عکس واقعی مغازه را آپلود کنید.', 'jaamstore' ) );
		$html .= $i->field_textarea( '_jaam_contact_map_iframe', __( 'کد iframe نقشه (گوگل‌مپ / نشان / بلد)', 'jaamstore' ), self::safe_str( self::meta( $id, '_jaam_contact_map_iframe' ) ), [], __( 'فقط مدیران سایت می‌توانند iframe ذخیره کنند.', 'jaamstore' ) );
		$html .= $i->repeater(
			'jaam-contact-channels',
			__( 'کانال‌های ارتباطی اضافه (شعب دیگر، ساعات کاری و…)', 'jaamstore' ),
			$channels,
			static function ( string $idx, array $row ) use ( $i ): string {
				$base = '_jaam_contact_channels[' . $idx . ']';
				return $i->repeater_text( $base . '[label]', __( 'عنوان کانال', 'jaamstore' ), self::safe_str( $row['label'] ?? '' ), true )
					. $i->field_text( $base . '[value]', __( 'مقدار نمایشی', 'jaamstore' ), self::safe_str( $row['value'] ?? '' ) )
					. $i->field_text( $base . '[url]', __( 'لینک (اختیاری)', 'jaamstore' ), self::safe_str( $row['url'] ?? '' ) );
			},
			__( 'افزودن کانال ارتباطی', 'jaamstore' ),
			[ 'label' => '', 'value' => '', 'url' => '' ]
		);
		$html .= '</div></div>';
		echo $html; // phpcs:ignore WordPress.Security.EscapeOutput
	}

	/* ---------------- sanitize ---------------- */

	private static function clean_text( $value ): string {
		$value = is_scalar( $value ) ? (string) $value : '';
		return function_exists( 'sanitize_text_field' ) ? sanitize_text_field( $value ) : trim( strip_tags( $value ) );
	}

	private static function clean_textarea( $value ): string {
		$value = is_scalar( $value ) ? (string) $value : '';
		if ( function_exists( 'wp_kses_post' ) ) {
			return wp_kses_post( $value );
		}
		return trim( strip_tags( $value ) );
	}

	/** HTML_trusted نمادها/iframe: فقط برای manage_options و با allowlist محدود. */
	public static function sanitize_trusted_html( $value, bool $can_manage = false ): string {
		$value = is_scalar( $value ) ? (string) $value : '';
		if ( '' === trim( $value ) ) {
			return '';
		}
		if ( ! $can_manage ) {
			return self::clean_textarea( $value );
		}
		if ( function_exists( 'wp_kses' ) ) {
			$allowed = function_exists( 'wp_kses_allowed_html' ) ? wp_kses_allowed_html( 'post' ) : [];
			$allowed['script'] = [ 'src' => true, 'type' => true, 'charset' => true, 'async' => true, 'defer' => true ];
			$allowed['iframe'] = [ 'src' => true, 'width' => true, 'height' => true, 'style' => true, 'title' => true, 'loading' => true, 'referrerpolicy' => true, 'allowfullscreen' => true, 'frameborder' => true ];
			$allowed['div'] = array_merge( isset( $allowed['div'] ) && is_array( $allowed['div'] ) ? $allowed['div'] : [], [ 'id' => true, 'class' => true, 'style' => true ] );
			return wp_kses( $value, $allowed );
		}
		return trim( strip_tags( $value, '<a><img><div><span><script><iframe>' ) );
	}

	public static function sanitize_faq_sections( $rows ): array {
		if ( ! is_array( $rows ) ) {
			return [];
		}
		$out = [];
		foreach ( $rows as $section ) {
			if ( ! is_array( $section ) ) {
				continue;
			}
			$title = isset( $section['title'] ) ? self::clean_text( $section['title'] ) : '';
			$questions = [];
			if ( isset( $section['questions'] ) && is_array( $section['questions'] ) ) {
				foreach ( $section['questions'] as $question ) {
					if ( ! is_array( $question ) ) {
						continue;
					}
					$q = isset( $question['q'] ) ? self::clean_text( $question['q'] ) : '';
					$a = isset( $question['a'] ) ? self::clean_textarea( $question['a'] ) : '';
					if ( '' === $q ) {
						continue;
					}
					$questions[] = [ 'q' => $q, 'a' => $a ];
				}
			}
			if ( '' === $title && ! $questions ) {
				continue;
			}
			$out[] = [ 'title' => $title, 'questions' => $questions ];
		}
		return $out;
	}

	public static function sanitize_terms_items( $rows ): array {
		if ( ! is_array( $rows ) ) {
			return [];
		}
		$out = [];
		foreach ( $rows as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}
			$title = isset( $row['title'] ) ? self::clean_text( $row['title'] ) : '';
			$body = isset( $row['body'] ) ? self::clean_textarea( $row['body'] ) : '';
			if ( '' === $title && '' === $body ) {
				continue;
			}
			$out[] = [ 'title' => $title, 'body' => $body ];
		}
		return $out;
	}

	public static function sanitize_badges( $rows, bool $can_manage = false ): array {
		if ( ! is_array( $rows ) ) {
			return [];
		}
		$out = [];
		foreach ( $rows as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}
			$title = isset( $row['title'] ) ? self::clean_text( $row['title'] ) : '';
			$image = isset( $row['image'] ) ? OptionsSchema::sanitize_image_value( $row['image'] ) : '';
			$html = isset( $row['html'] ) ? self::sanitize_trusted_html( $row['html'], $can_manage ) : '';
			if ( '' === $title && '' === $image && '' === $html ) {
				continue;
			}
			$out[] = [ 'title' => $title, 'image' => $image, 'html' => $html ];
		}
		return $out;
	}

	public static function sanitize_channels( $rows ): array {
		if ( ! is_array( $rows ) ) {
			return [];
		}
		$out = [];
		foreach ( $rows as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}
			$label = isset( $row['label'] ) ? self::clean_text( $row['label'] ) : '';
			$value = isset( $row['value'] ) ? self::clean_text( $row['value'] ) : '';
			$url_raw = isset( $row['url'] ) ? trim( self::safe_str( $row['url'] ?? '' ) ) : '';
			$url = '';
			if ( '' !== $url_raw ) {
				$url = function_exists( 'sanitize_url' ) ? sanitize_url( $url_raw ) : ( function_exists( 'esc_url' ) ? esc_url( $url_raw ) : $url_raw );
			}
			if ( '' === $label && '' === $value ) {
				continue;
			}
			$out[] = [ 'label' => $label, 'value' => $value, 'url' => $url ];
		}
		return $out;
	}

	/* ---------------- save ---------------- */

	public static function save( int $post_id ): void {
		$nonce_raw = isset( $_POST['jaam_service_nonce'] ) ? wp_unslash( $_POST['jaam_service_nonce'] ) : null;
		if ( ! is_scalar( $nonce_raw ) || ! wp_verify_nonce( sanitize_text_field( (string) $nonce_raw ), 'jaam_service_meta' ) ) {
			return;
		}
		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
			return;
		}
		if ( function_exists( 'wp_is_post_autosave' ) && wp_is_post_autosave( $post_id ) ) {
			return;
		}
		if ( function_exists( 'wp_is_post_revision' ) && wp_is_post_revision( $post_id ) ) {
			return;
		}
		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}

		// قالب انتخاب‌شده در همین درخواست (پیش از ذخیره) ملاک است تا داده قالب دیگر پاک نشود.
		$template = '';
		if ( isset( $_POST['page_template'] ) ) {
			$template_raw = wp_unslash( $_POST['page_template'] );
			$template = is_scalar( $template_raw ) ? sanitize_text_field( (string) $template_raw ) : '';
		}
		if ( '' === $template || 'default' === $template ) {
			$template = self::current_template( $post_id );
		}

		$can_manage = current_user_can( 'manage_options' );
		$posted = static function ( string $key ) {
			return isset( $_POST[ $key ] ) ? wp_unslash( $_POST[ $key ] ) : null;
		};

		if ( self::TEMPLATES['faq'] === $template ) {
			$faq = self::sanitize_faq_sections( $posted( '_jaam_faq_sections' ) );
			update_post_meta( $post_id, '_jaam_faq_sections', $faq );
		} elseif ( self::TEMPLATES['terms'] === $template ) {
			update_post_meta( $post_id, '_jaam_terms_notice', self::clean_textarea( $posted( '_jaam_terms_notice' ) ) );
			update_post_meta( $post_id, '_jaam_terms_items', self::sanitize_terms_items( $posted( '_jaam_terms_items' ) ) );
		} elseif ( self::TEMPLATES['licenses'] === $template ) {
			$title = self::clean_text( $posted( '_jaam_licenses_title' ) );
			update_post_meta( $post_id, '_jaam_licenses_title', '' !== $title ? $title : 'مجوزهای شرکت همراه جم اسپادانا' );
			update_post_meta( $post_id, '_jaam_licenses_text', self::clean_textarea( $posted( '_jaam_licenses_text' ) ) );
			update_post_meta( $post_id, '_jaam_licenses_badges', self::sanitize_badges( $posted( '_jaam_licenses_badges' ), $can_manage ) );
		} elseif ( self::TEMPLATES['contact'] === $template ) {
			$image = OptionsSchema::sanitize_image_value( $posted( '_jaam_contact_image' ) );
			update_post_meta( $post_id, '_jaam_contact_image', '' !== $image ? $image : 'store:gear' );
			update_post_meta( $post_id, '_jaam_contact_map_iframe', self::sanitize_trusted_html( $posted( '_jaam_contact_map_iframe' ), $can_manage ) );
			update_post_meta( $post_id, '_jaam_contact_channels', self::sanitize_channels( $posted( '_jaam_contact_channels' ) ) );
		}
	}

	/* ---------------- getterها ---------------- */

	public static function faq_sections( int $post_id ): array {
		$value = self::meta( $post_id, '_jaam_faq_sections' );
		return is_array( $value ) ? $value : [];
	}

	public static function terms_notice( int $post_id ): string {
		return self::safe_str( self::meta( $post_id, '_jaam_terms_notice' ) );
	}

	public static function terms_items( int $post_id ): array {
		$value = self::meta( $post_id, '_jaam_terms_items' );
		return is_array( $value ) ? $value : [];
	}

	public static function licenses_title( int $post_id ): string {
		$value = trim( self::safe_str( self::meta( $post_id, '_jaam_licenses_title' ) ) );
		return '' !== $value ? $value : 'مجوزهای شرکت همراه جم اسپادانا';
	}

	public static function licenses_text( int $post_id ): string {
		return self::safe_str( self::meta( $post_id, '_jaam_licenses_text' ) );
	}

	public static function licenses_badges( int $post_id ): array {
		$value = self::meta( $post_id, '_jaam_licenses_badges' );
		return is_array( $value ) ? $value : [];
	}

	public static function contact_image_value( int $post_id ): string {
		$value = trim( self::safe_str( self::meta( $post_id, '_jaam_contact_image' ) ) );
		return '' !== $value ? $value : 'store:gear';
	}

	public static function contact_map_iframe( int $post_id ): string {
		return self::safe_str( self::meta( $post_id, '_jaam_contact_map_iframe' ) );
	}

	public static function contact_channels( int $post_id ): array {
		$value = self::meta( $post_id, '_jaam_contact_channels' );
		return is_array( $value ) ? $value : [];
	}
}
