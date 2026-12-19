<?php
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

declare( strict_types=1 );

namespace JaamStore\Admin\MetaBoxes;

use JaamStore\Admin\ThemeOptions\OptionsSchema;

/**
 * Service pages meta box.
 */
class ServicePagesMetaBox {

	use FieldRenderer;

	// قالب‌ها در فاز ۷ ساخته شدند و در SYSTEM_PAGES قالب می‌گیرند؛ این نگاشت
	// تشخیص «قالب انتخاب‌شده» است و فعال‌سازی متاباکس همان قالب (فاز ۲).
	public const TEMPLATES = array(
		'faq'      => 'page-templates/template-faq.php',
		'terms'    => 'page-templates/template-terms.php',
		'licenses' => 'page-templates/template-licenses.php',
		'contact'  => 'page-templates/template-contact.php',
	);

	/**
	 * Register.
	 *
	 * @return void
	 */
	public static function register(): void {
		add_action( 'add_meta_boxes_page', array( __CLASS__, 'add_boxes' ) );
		add_action( 'save_post_page', array( __CLASS__, 'save' ), 10 );
	}

	/**
	 * Add boxes.
	 *
	 * @return void
	 */
	public static function add_boxes(): void {
		$boxes = array(
			'faq'      => __( 'سوالات متداول جم استور', 'jaamstore' ),
			'terms'    => __( 'قوانین و مقررات جم استور', 'jaamstore' ),
			'licenses' => __( 'مجوزهای فروشگاه', 'jaamstore' ),
			'contact'  => __( 'ارتباط با ما', 'jaamstore' ),
		);
		foreach ( $boxes as $kind => $title ) {
			add_meta_box(
				'jaam-service-' . $kind,
				$title,
				array( __CLASS__, 'render_' . $kind ),
				'page',
				'normal',
				'default'
			);
		}
	}

	/**
	 * Meta.
	 *
	 * @param int    $id Value.
	 * @param string $key Key.
	 * @return mixed
	 */
	private static function meta( int $id, string $key ) {
		$value = get_post_meta( $id, $key, true );
		return false === $value ? '' : $value;
	}

	/**
	 * Current template.
	 *
	 * @param int $post_id Post id.
	 * @return string
	 */
	private static function current_template( int $post_id ): string {
		if ( ! function_exists( 'get_page_template_slug' ) ) {
			return '';
		}
		return (string) get_page_template_slug( $post_id );
	}

	/**
	 * Template note.
	 *
	 * @param int    $post_id Post id.
	 * @param string $kind Kind.
	 * @return string|null
	 */
	private static function template_note( int $post_id, string $kind ): ?string {
		if ( self::current_template( $post_id ) === self::TEMPLATES[ $kind ] ) {
			return null;
		}
		$names = array(
			'faq'      => 'خدمات مشتریان: سوالات متداول',
			'terms'    => 'خدمات مشتریان: قوانین و مقررات',
			'licenses' => 'خدمات مشتریان: مجوزهای فروشگاه',
			'contact'  => 'خدمات مشتریان: ارتباط با ما',
		);
		return '<p class="jaam-template-note" data-jaam-template-note>'
			. esc_html(
				sprintf(
					/* translators: %s: نام قالب برگه */
					__( 'این بخش وقتی فعال می‌شود که از باکس «قالب برگه» گزینه «%s» انتخاب شده باشد.', 'jaamstore' ),
					$names[ $kind ]
				)
			)
			. '</p>';
	}

	/**
	 * Nonce html.
	 *
	 * @return string
	 */
	/* ---------------- FAQ ---------------- */

	/**
	 * Render faq.
	 *
	 * @param mixed $post Post.
	 * @return void
	 */
	public static function render_faq( $post ): void {
		$id = (int) $post->ID;
		echo wp_nonce_field( 'jaam_service_meta', 'jaam_service_nonce', true, false ); // phpcs:ignore WordPress.Security.EscapeOutput -- خروجی wp_nonce_field استاندارد هسته.
		$note               = self::template_note( $id, 'faq' );
		$is_active_template = null === $note;

		$i        = new self();
		$sections = self::meta( $id, '_jaam_faq_sections' );
		$sections = is_array( $sections ) ? $sections : array();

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
				$base      = '_jaam_faq_sections[' . $idx . ']';
				$out       = $i->repeater_text( $base . '[title]', __( 'عنوان بخش', 'jaamstore' ), self::safe_str( $section['title'] ?? '' ), true );
				$questions = isset( $section['questions'] ) && is_array( $section['questions'] ) ? $section['questions'] : array();
				$out      .= $i->repeater(
					'jaam-faq-questions-' . $idx,
					__( 'پرسش‌های این بخش', 'jaamstore' ),
					$questions,
					static function ( string $qidx, array $question ) use ( $i, $base ): string {
						$qbase = $base . '[questions][' . $qidx . ']';
						return $i->repeater_text( $qbase . '[q]', __( 'عنوان پرسش', 'jaamstore' ), self::safe_str( $question['q'] ?? '' ), true )
							. $i->field_textarea( $qbase . '[a]', __( 'متن پاسخ', 'jaamstore' ), self::safe_str( $question['a'] ?? '' ) );
					},
					__( 'افزودن پرسش به این بخش', 'jaamstore' ),
					array(
						'q' => '',
						'a' => '',
					),
					true
				);
				return $out;
			},
			__( 'افزودن بخش سوالات', 'jaamstore' ),
			array(
				'title'     => '',
				'questions' => array(),
			)
		);
		$html .= '</div></div>';
		echo $html; // phpcs:ignore WordPress.Security.EscapeOutput -- خروجی HTML داخلی قالب که در همان‌جا escape می‌شود.
	}

	/* ---------------- قوانین ---------------- */

	/**
	 * Render terms.
	 *
	 * @param mixed $post Post.
	 * @return void
	 */
	public static function render_terms( $post ): void {
		$id = (int) $post->ID;
		echo wp_nonce_field( 'jaam_service_meta', 'jaam_service_nonce', true, false ); // phpcs:ignore WordPress.Security.EscapeOutput -- خروجی wp_nonce_field استاندارد هسته.
		$note               = self::template_note( $id, 'terms' );
		$is_active_template = null === $note;

		$i     = new self();
		$items = self::meta( $id, '_jaam_terms_items' );
		$items = is_array( $items ) ? $items : array();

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
			array(
				'title' => '',
				'body'  => '',
			)
		);
		$html .= '</div></div>';
		echo $html; // phpcs:ignore WordPress.Security.EscapeOutput -- خروجی HTML داخلی قالب که در همان‌جا escape می‌شود.
	}

	/* ---------------- مجوزها ---------------- */

	/**
	 * Render licenses.
	 *
	 * @param mixed $post Post.
	 * @return void
	 */
	public static function render_licenses( $post ): void {
		$id = (int) $post->ID;
		echo wp_nonce_field( 'jaam_service_meta', 'jaam_service_nonce', true, false ); // phpcs:ignore WordPress.Security.EscapeOutput -- خروجی wp_nonce_field استاندارد هسته.
		$note               = self::template_note( $id, 'licenses' );
		$is_active_template = null === $note;

		$i      = new self();
		$badges = self::meta( $id, '_jaam_licenses_badges' );
		$badges = is_array( $badges ) ? $badges : array();

		$html = '<div class="jaam-metabox' . ( $is_active_template ? '' : ' jaam-service-inactive' ) . '" data-jaam-service-box="licenses">';
		if ( null !== $note ) {
			$html .= $note;
		}
		$html .= '<div class="jaam-service-fields">';
		$html .= $i->field_text( '_jaam_licenses_title', __( 'عنوان کارت مجوزها', 'jaamstore' ), self::safe_str( self::meta( $id, '_jaam_licenses_title' ) ), array(), __( 'پیش‌فرض: مجوزهای شرکت همراه جم اسپادانا', 'jaamstore' ) );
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
			array(
				'title' => '',
				'image' => '',
				'html'  => '',
			)
		);
		$html .= '</div></div>';
		echo $html; // phpcs:ignore WordPress.Security.EscapeOutput -- خروجی HTML داخلی قالب که در همان‌جا escape می‌شود.
	}

	/* ---------------- ارتباط با ما ---------------- */

	/**
	 * Render contact.
	 *
	 * @param mixed $post Post.
	 * @return void
	 */
	public static function render_contact( $post ): void {
		$id = (int) $post->ID;
		echo wp_nonce_field( 'jaam_service_meta', 'jaam_service_nonce', true, false ); // phpcs:ignore WordPress.Security.EscapeOutput -- خروجی wp_nonce_field استاندارد هسته.
		$note               = self::template_note( $id, 'contact' );
		$is_active_template = null === $note;

		$i        = new self();
		$channels = self::meta( $id, '_jaam_contact_channels' );
		$channels = is_array( $channels ) ? $channels : array();

		$html = '<div class="jaam-metabox' . ( $is_active_template ? '' : ' jaam-service-inactive' ) . '" data-jaam-service-box="contact">';
		if ( null !== $note ) {
			$html .= $note;
		}
		$html         .= '<div class="jaam-service-fields">';
		$html         .= '<p class="description">' . esc_html__( 'اطلاعات تماس، آدرس و کد پستی از تب ۲ داشبورد جم استور خوانده می‌شود؛ موارد زیر فقط برای سفارشی‌سازی همین برگه است.', 'jaamstore' ) . '</p>';
		$contact_image = self::safe_str( self::meta( $id, '_jaam_contact_image' ) );
		if ( '' === $contact_image ) {
			$contact_image = 'store:gear';
		}
		$html .= $i->field_image( '_jaam_contact_image', __( 'تصویر کارت فروشگاه', 'jaamstore' ), $contact_image, __( 'پیش‌فرض آرت‌ورک استودیویی gear است؛ می‌توانید عکس واقعی مغازه را آپلود کنید.', 'jaamstore' ) );
		$html .= $i->field_textarea( '_jaam_contact_map_iframe', __( 'کد iframe نقشه (گوگل‌مپ / نشان / بلد)', 'jaamstore' ), self::safe_str( self::meta( $id, '_jaam_contact_map_iframe' ) ), array(), __( 'فقط مدیران سایت می‌توانند iframe ذخیره کنند.', 'jaamstore' ) );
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
			array(
				'label' => '',
				'value' => '',
				'url'   => '',
			)
		);
		$html .= '</div></div>';
		echo $html; // phpcs:ignore WordPress.Security.EscapeOutput -- خروجی HTML داخلی قالب که در همان‌جا escape می‌شود.
	}

	/* ---------------- sanitize ---------------- */

	/**
	 * Clean text.
	 *
	 * @param mixed $value Value.
	 * @return string
	 */
	private static function clean_text( $value ): string {
		$value = is_scalar( $value ) ? (string) $value : '';
		return function_exists( 'sanitize_text_field' ) ? sanitize_text_field( $value ) : trim( strip_tags( $value ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.strip_tags_strip_tags -- مسیر جایگزین فقط وقتی sanitize_text_field در دسترس نیست.
	}

	/**
	 * Clean textarea.
	 *
	 * @param mixed $value Value.
	 * @return string
	 */
	private static function clean_textarea( $value ): string {
		$value = is_scalar( $value ) ? (string) $value : '';
		if ( function_exists( 'wp_kses_post' ) ) {
			return wp_kses_post( $value );
		}
		return trim( strip_tags( $value ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.strip_tags_strip_tags -- مسیر جایگزین فقط وقتی wp_kses_post در دسترس نیست.
	}

	/**
	 * HTML_trusted نمادها/iframe: فقط برای manage_options و با allowlist محدود.
	 *
	 * @param mixed $value Value.
	 * @param bool  $can_manage Can manage.
	 * @return string
	 */
	public static function sanitize_trusted_html( $value, bool $can_manage = false ): string {
		$value = is_scalar( $value ) ? (string) $value : '';
		if ( '' === trim( $value ) ) {
			return '';
		}
		if ( ! $can_manage ) {
			return self::clean_textarea( $value );
		}
		if ( function_exists( 'wp_kses' ) ) {
			$allowed           = function_exists( 'wp_kses_allowed_html' ) ? wp_kses_allowed_html( 'post' ) : array();
			$allowed['script'] = array(
				'src'     => true,
				'type'    => true,
				'charset' => true,
				'async'   => true,
				'defer'   => true,
			);
			$allowed['iframe'] = array(
				'src'             => true,
				'width'           => true,
				'height'          => true,
				'style'           => true,
				'title'           => true,
				'loading'         => true,
				'referrerpolicy'  => true,
				'allowfullscreen' => true,
				'frameborder'     => true,
			);
			$allowed['div']    = array_merge(
				isset( $allowed['div'] ) && is_array( $allowed['div'] ) ? $allowed['div'] : array(),
				array(
					'id'    => true,
					'class' => true,
					'style' => true,
				)
			);
			return wp_kses( $value, $allowed );
		}
		return trim( strip_tags( $value, '<a><img><div><span><script><iframe>' ) );
	}

	/**
	 * Sanitize faq sections.
	 *
	 * @param mixed $rows Rows.
	 * @return array<mixed>
	 */
	public static function sanitize_faq_sections( $rows ): array {
		if ( ! is_array( $rows ) ) {
			return array();
		}
		$out = array();
		foreach ( $rows as $section ) {
			if ( ! is_array( $section ) ) {
				continue;
			}
			$title     = isset( $section['title'] ) ? self::clean_text( $section['title'] ) : '';
			$questions = array();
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
					$questions[] = array(
						'q' => $q,
						'a' => $a,
					);
				}
			}
			if ( '' === $title && ! $questions ) {
				continue;
			}
			$out[] = array(
				'title'     => $title,
				'questions' => $questions,
			);
		}
		return $out;
	}

	/**
	 * Sanitize terms items.
	 *
	 * @param mixed $rows Rows.
	 * @return array<mixed>
	 */
	public static function sanitize_terms_items( $rows ): array {
		if ( ! is_array( $rows ) ) {
			return array();
		}
		$out = array();
		foreach ( $rows as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}
			$title = isset( $row['title'] ) ? self::clean_text( $row['title'] ) : '';
			$body  = isset( $row['body'] ) ? self::clean_textarea( $row['body'] ) : '';
			if ( '' === $title && '' === $body ) {
				continue;
			}
			$out[] = array(
				'title' => $title,
				'body'  => $body,
			);
		}
		return $out;
	}

	/**
	 * Sanitize badges.
	 *
	 * @param mixed $rows Rows.
	 * @param bool  $can_manage Can manage.
	 * @return array<mixed>
	 */
	public static function sanitize_badges( $rows, bool $can_manage = false ): array {
		if ( ! is_array( $rows ) ) {
			return array();
		}
		$out = array();
		foreach ( $rows as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}
			$title = isset( $row['title'] ) ? self::clean_text( $row['title'] ) : '';
			$image = isset( $row['image'] ) ? OptionsSchema::sanitize_image_value( $row['image'] ) : '';
			$html  = isset( $row['html'] ) ? self::sanitize_trusted_html( $row['html'], $can_manage ) : '';
			if ( '' === $title && '' === $image && '' === $html ) {
				continue;
			}
			$out[] = array(
				'title' => $title,
				'image' => $image,
				'html'  => $html,
			);
		}
		return $out;
	}

	/**
	 * Sanitize channels.
	 *
	 * @param mixed $rows Rows.
	 * @return array<mixed>
	 */
	public static function sanitize_channels( $rows ): array {
		if ( ! is_array( $rows ) ) {
			return array();
		}
		$out = array();
		foreach ( $rows as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}
			$label   = isset( $row['label'] ) ? self::clean_text( $row['label'] ) : '';
			$value   = isset( $row['value'] ) ? self::clean_text( $row['value'] ) : '';
			$url_raw = isset( $row['url'] ) ? trim( self::safe_str( $row['url'] ) ) : '';
			$url     = '';
			if ( '' !== $url_raw ) {
				$url = function_exists( 'sanitize_url' ) ? sanitize_url( $url_raw ) : ( function_exists( 'esc_url' ) ? esc_url( $url_raw ) : $url_raw );
			}
			if ( '' === $label && '' === $value ) {
				continue;
			}
			$out[] = array(
				'label' => $label,
				'value' => $value,
				'url'   => $url,
			);
		}
		return $out;
	}

	/* ---------------- save ---------------- */

	/**
	 * Save.
	 *
	 * @param int $post_id Post id.
	 * @return void
	 */
	public static function save( int $post_id ): void {
		if ( ! isset( $_POST['jaam_service_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['jaam_service_nonce'] ) ), 'jaam_service_meta' ) ) {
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
		$template = isset( $_POST['page_template'] ) && ! is_array( $_POST['page_template'] ) ? sanitize_text_field( wp_unslash( $_POST['page_template'] ) ) : '';
		if ( '' === $template || 'default' === $template ) {
			$template = self::current_template( $post_id );
		}

		$can_manage = current_user_can( 'manage_options' );

		if ( self::TEMPLATES['faq'] === $template ) {
			$faq = self::sanitize_faq_sections( isset( $_POST['_jaam_faq_sections'] ) ? wp_unslash( $_POST['_jaam_faq_sections'] ) : null ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- پاک‌سازی تک‌تک فیلدها در sanitize_faq_sections انجام می‌شود.
			update_post_meta( $post_id, '_jaam_faq_sections', $faq );
		} elseif ( self::TEMPLATES['terms'] === $template ) {
			update_post_meta( $post_id, '_jaam_terms_notice', self::clean_textarea( isset( $_POST['_jaam_terms_notice'] ) ? wp_unslash( $_POST['_jaam_terms_notice'] ) : null ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- پاک‌سازی در clean_textarea انجام می‌شود.
			update_post_meta( $post_id, '_jaam_terms_items', self::sanitize_terms_items( isset( $_POST['_jaam_terms_items'] ) ? wp_unslash( $_POST['_jaam_terms_items'] ) : null ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- پاک‌سازی تک‌تک فیلدها در sanitize_terms_items انجام می‌شود.
		} elseif ( self::TEMPLATES['licenses'] === $template ) {
			$title = self::clean_text( isset( $_POST['_jaam_licenses_title'] ) ? wp_unslash( $_POST['_jaam_licenses_title'] ) : null ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- پاک‌سازی در clean_text انجام می‌شود.
			update_post_meta( $post_id, '_jaam_licenses_title', '' !== $title ? $title : 'مجوزهای شرکت همراه جم اسپادانا' );
			update_post_meta( $post_id, '_jaam_licenses_text', self::clean_textarea( isset( $_POST['_jaam_licenses_text'] ) ? wp_unslash( $_POST['_jaam_licenses_text'] ) : null ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- پاک‌سازی در clean_textarea انجام می‌شود.
			update_post_meta( $post_id, '_jaam_licenses_badges', self::sanitize_badges( isset( $_POST['_jaam_licenses_badges'] ) ? wp_unslash( $_POST['_jaam_licenses_badges'] ) : null, $can_manage ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- پاک‌سازی در sanitize_badges انجام می‌شود.
		} elseif ( self::TEMPLATES['contact'] === $template ) {
			$image = OptionsSchema::sanitize_image_value( isset( $_POST['_jaam_contact_image'] ) ? wp_unslash( $_POST['_jaam_contact_image'] ) : null ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- پاک‌سازی مقدار تصویر در sanitize_image_value انجام می‌شود.
			update_post_meta( $post_id, '_jaam_contact_image', '' !== $image ? $image : 'store:gear' );
			update_post_meta( $post_id, '_jaam_contact_map_iframe', self::sanitize_trusted_html( isset( $_POST['_jaam_contact_map_iframe'] ) ? wp_unslash( $_POST['_jaam_contact_map_iframe'] ) : null, $can_manage ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- پاک‌سازی HTML در sanitize_trusted_html انجام می‌شود.
			update_post_meta( $post_id, '_jaam_contact_channels', self::sanitize_channels( isset( $_POST['_jaam_contact_channels'] ) ? wp_unslash( $_POST['_jaam_contact_channels'] ) : null ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- پاک‌سازی تک‌تک فیلدها در sanitize_channels انجام می‌شود.
		}
	}

	/* ---------------- getterها ---------------- */

	/**
	 * Faq sections.
	 *
	 * @param int $post_id Post id.
	 * @return array<mixed>
	 */
	public static function faq_sections( int $post_id ): array {
		$value = self::meta( $post_id, '_jaam_faq_sections' );
		return is_array( $value ) ? $value : array();
	}

	/**
	 * Terms notice.
	 *
	 * @param int $post_id Post id.
	 * @return string
	 */
	public static function terms_notice( int $post_id ): string {
		return self::safe_str( self::meta( $post_id, '_jaam_terms_notice' ) );
	}

	/**
	 * Terms items.
	 *
	 * @param int $post_id Post id.
	 * @return array<mixed>
	 */
	public static function terms_items( int $post_id ): array {
		$value = self::meta( $post_id, '_jaam_terms_items' );
		return is_array( $value ) ? $value : array();
	}

	/**
	 * Licenses title.
	 *
	 * @param int $post_id Post id.
	 * @return string
	 */
	public static function licenses_title( int $post_id ): string {
		$value = trim( self::safe_str( self::meta( $post_id, '_jaam_licenses_title' ) ) );
		return '' !== $value ? $value : 'مجوزهای شرکت همراه جم اسپادانا';
	}

	/**
	 * Licenses text.
	 *
	 * @param int $post_id Post id.
	 * @return string
	 */
	public static function licenses_text( int $post_id ): string {
		return self::safe_str( self::meta( $post_id, '_jaam_licenses_text' ) );
	}

	/**
	 * Licenses badges.
	 *
	 * @param int $post_id Post id.
	 * @return array<mixed>
	 */
	public static function licenses_badges( int $post_id ): array {
		$value = self::meta( $post_id, '_jaam_licenses_badges' );
		return is_array( $value ) ? $value : array();
	}

	/**
	 * Contact image value.
	 *
	 * @param int $post_id Post id.
	 * @return string
	 */
	public static function contact_image_value( int $post_id ): string {
		$value = trim( self::safe_str( self::meta( $post_id, '_jaam_contact_image' ) ) );
		return '' !== $value ? $value : 'store:gear';
	}

	/**
	 * Contact map iframe.
	 *
	 * @param int $post_id Post id.
	 * @return string
	 */
	public static function contact_map_iframe( int $post_id ): string {
		return self::safe_str( self::meta( $post_id, '_jaam_contact_map_iframe' ) );
	}

	/**
	 * Contact channels.
	 *
	 * @param int $post_id Post id.
	 * @return array<mixed>
	 */
	public static function contact_channels( int $post_id ): array {
		$value = self::meta( $post_id, '_jaam_contact_channels' );
		return is_array( $value ) ? $value : array();
	}
}
