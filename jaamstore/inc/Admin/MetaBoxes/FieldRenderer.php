<?php
/**
 * رندر مشترک فیلدهای کلاسیک ادمین (پنل تنظیمات + متاباکس‌ها).
 *
 * قراردادهای JS در assets/js/admin-panel.js:
 * - .jaam-image-field + .jaam-media-btn/.jaam-studio-btn/.jaam-studio-grid
 * - .jaam-icon-option + .jaam-icon-value
 * - [data-jaam-repeater] + template[data-jaam-repeater-template] + __INDEX__/__QINDEX__
 * - [data-jaam-ajax-select] (.jaam-ajax-input/.jaam-ajax-value/.jaam-ajax-results)
 *
 * @package JaamStore
 * @subpackage Admin\MetaBoxes
 */

declare( strict_types=1 );

namespace JaamStore\Admin\MetaBoxes;

use JaamStore\Admin\ThemeOptions\StudioPresets;
use JaamStore\UI\Icons;

/**
 * Field renderer.
 */
trait FieldRenderer {

	/**
	 * رشته امن از مقدار احتمالاً خراب دیتابیس: آرایه/آبجکت هرگز cast نمی‌شود
	 * (هشدار «Array to string conversion» و نمایش "Array" در فرم ادمین).
	 *
	 * @param mixed  $value Value.
	 * @param string $default_value Default value.
	 * @return string
	 */
	protected static function safe_str( $value, string $default_value = '' ): string {
		return is_scalar( $value ) ? (string) $value : $default_value;
	}

	/**
	 * Esc attr str.
	 *
	 * @param string $value Value.
	 * @return string
	 */
	private function esc_attr_str( string $value ): string {
		return function_exists( 'esc_attr' ) ? esc_attr( $value ) : htmlspecialchars( $value, ENT_QUOTES, 'UTF-8' );
	}

	/**
	 * Attrs to string.
	 *
	 * @param array<mixed> $attrs Attrs.
	 * @return string
	 */
	private function attrs_to_string( array $attrs ): string {
		$out = '';
		foreach ( $attrs as $attr => $value ) {
			if ( null === $value || false === $value ) {
				continue;
			}
			$out .= ' ' . $attr . '="' . $this->esc_attr_str( self::safe_str( $value ) ) . '"';
		}
		return $out;
	}

	/**
	 * Field text.
	 *
	 * @param string       $name Name.
	 * @param string       $label Label.
	 * @param string       $value Value.
	 * @param array<mixed> $attrs Attrs.
	 * @param string       $description Description.
	 * @return string
	 */
	protected function field_text( string $name, string $label, string $value = '', array $attrs = array(), string $description = '' ): string {
		$type = isset( $attrs['type'] ) ? (string) $attrs['type'] : 'text';
		unset( $attrs['type'] );
		if ( 'number' === $type ) {
			// مقدار ذخیره‌شده با ارقام فارسی (۱۲) در ورودی number خالی دیده می‌شود؛ لاتین شود.
			$value = \JaamStore\Catalog\Normalizer::latin_digits( $value );
		}
		$html  = '<div class="jaam-field">';
		$html .= '<label for="' . $this->esc_attr_str( 'f-' . preg_replace( '/[^a-zA-Z0-9_\-]/', '-', $name ) ) . '">' . esc_html( $label ) . '</label>';
		$html .= '<input type="' . $this->esc_attr_str( $type ) . '" name="' . $this->esc_attr_str( $name ) . '" id="' . $this->esc_attr_str( 'f-' . preg_replace( '/[^a-zA-Z0-9_\-]/', '-', $name ) ) . '" value="' . $this->esc_attr_str( $value ) . '"' . $this->attrs_to_string( $attrs ) . '>';
		if ( '' !== $description ) {
			$html .= '<p class="description">' . esc_html( $description ) . '</p>';
		}
		$html .= '</div>';
		return $html;
	}

	/**
	 * Field textarea.
	 *
	 * @param string       $name Name.
	 * @param string       $label Label.
	 * @param string       $value Value.
	 * @param array<mixed> $attrs Attrs.
	 * @param string       $description Description.
	 * @return string
	 */
	protected function field_textarea( string $name, string $label, string $value = '', array $attrs = array(), string $description = '' ): string {
		$html  = '<div class="jaam-field">';
		$html .= '<label for="' . $this->esc_attr_str( 'f-' . preg_replace( '/[^a-zA-Z0-9_\-]/', '-', $name ) ) . '">' . esc_html( $label ) . '</label>';
		$html .= '<textarea name="' . $this->esc_attr_str( $name ) . '" id="' . $this->esc_attr_str( 'f-' . preg_replace( '/[^a-zA-Z0-9_\-]/', '-', $name ) ) . '"' . $this->attrs_to_string( $attrs ) . '>' . esc_textarea( $value ) . '</textarea>';
		if ( '' !== $description ) {
			$html .= '<p class="description">' . esc_html( $description ) . '</p>';
		}
		$html .= '</div>';
		return $html;
	}

	/**
	 * Field select.
	 *
	 * @param string       $name Name.
	 * @param string       $label Label.
	 * @param string       $value Value.
	 * @param array<mixed> $options Options.
	 * @param string       $description Description.
	 * @return string
	 */
	protected function field_select( string $name, string $label, string $value = '', array $options = array(), string $description = '' ): string {
		// مقدار ذخیره‌شده خارج از گزینه‌های فعلی (قدیمی/سفارشی) گم نمی‌شود و بی‌صدا
		// با اولین گزینه جایگزین نمی‌گردد؛ به‌عنوان گزینه اضطراری اضافه می‌شود.
		if ( '' !== $value && ! array_key_exists( $value, $options ) ) {
			$options[ $value ] = $value;
		}
		$html  = '<div class="jaam-field">';
		$html .= '<label for="' . $this->esc_attr_str( 'f-' . preg_replace( '/[^a-zA-Z0-9_\-]/', '-', $name ) ) . '">' . esc_html( $label ) . '</label>';
		$html .= '<select name="' . $this->esc_attr_str( $name ) . '" id="' . $this->esc_attr_str( 'f-' . preg_replace( '/[^a-zA-Z0-9_\-]/', '-', $name ) ) . '">';
		foreach ( $options as $opt_value => $opt_label ) {
			$html .= '<option value="' . $this->esc_attr_str( (string) $opt_value ) . '"' . selected( $value, (string) $opt_value, false ) . '>' . esc_html( self::safe_str( $opt_label ) ) . '</option>';
		}
		$html .= '</select>';
		if ( '' !== $description ) {
			$html .= '<p class="description">' . esc_html( $description ) . '</p>';
		}
		$html .= '</div>';
		return $html;
	}

	/**
	 * Field toggle.
	 *
	 * @param string $name Name.
	 * @param string $label Label.
	 * @param bool   $checked Checked.
	 * @param string $description Description.
	 * @return string
	 */
	protected function field_toggle( string $name, string $label, bool $checked = false, string $description = '' ): string {
		$html  = '<div class="jaam-field">';
		$html .= '<label class="jaam-toggle"><input type="checkbox" name="' . $this->esc_attr_str( $name ) . '" value="1"' . checked( $checked, true, false ) . '> ' . esc_html( $label ) . '</label>';
		if ( '' !== $description ) {
			$html .= '<p class="description">' . esc_html( $description ) . '</p>';
		}
		$html .= '</div>';
		return $html;
	}

	/**
	 * فیلد تصویر یکپارچه: پیش‌نمایش + رسانه وردپرس + گالری استودیویی.
	 * مقدار hidden می‌تواند store:slug، fallback:file، شناسه رسانه یا URL باشد.
	 *
	 * @param string $name Name.
	 * @param string $label Label.
	 * @param string $value Value.
	 * @param string $description Description.
	 * @return string
	 */
	protected function field_image( string $name, string $label, string $value = '', string $description = '' ): string {
		$url   = StudioPresets::resolve_image_value( $value );
		$html  = '<div class="jaam-field jaam-image-field" data-jaam-image-field>';
		$html .= '<span class="jaam-field-label">' . esc_html( $label ) . '</span>';
		$html .= '<input type="hidden" name="' . $this->esc_attr_str( $name ) . '" class="jaam-image-value" value="' . $this->esc_attr_str( $value ) . '">';
		$html .= '<img class="jaam-image-preview" src="' . esc_url( $url ) . '" alt="">';
		$html .= '<div class="jaam-image-actions">';
		$html .= '<button type="button" class="button jaam-media-btn">' . esc_html__( 'آپلود / انتخاب از رسانه وردپرس', 'jaamstore' ) . '</button>';
		$html .= '<button type="button" class="button jaam-studio-btn">' . esc_html__( 'انتخاب از گالری استودیویی', 'jaamstore' ) . '</button>';
		$html .= '<button type="button" class="button jaam-danger jaam-image-remove">' . esc_html__( 'حذف تصویر', 'jaamstore' ) . '</button>';
		$html .= '</div>';
		$html .= '<div class="jaam-studio-grid" hidden>';
		foreach ( StudioPresets::picker_items() as $item ) {
			$selected = ( $item['value'] === $value ) ? ' is-selected' : '';
			$html    .= '<button type="button" class="jaam-studio-item' . $selected . '" data-value="' . $this->esc_attr_str( $item['value'] ) . '" data-url="' . esc_url( $item['url'] ) . '" title="' . $this->esc_attr_str( $item['label'] ) . '">';
			$html    .= '<img src="' . esc_url( $item['url'] ) . '" alt="" loading="lazy"><small>' . esc_html( $item['label'] ) . '</small>';
			$html    .= '</button>';
		}
		$html .= '</div>';
		if ( '' !== $description ) {
			$html .= '<p class="description">' . esc_html( $description ) . '</p>';
		}
		$html .= '</div>';
		// اگر تصویر اولیه دارد، کلاس has-image روی wrapper لازم است (CSS نمایش پیش‌نمایش).
		if ( '' !== $url ) {
			$html = str_replace( 'jaam-image-field"', 'jaam-image-field has-image"', $html );
		}
		return $html;
	}

	/**
	 * انتخابگر بصری آیکون Lucide (شبکه دکمه‌ای + hidden).
	 *
	 * @param string $name Name.
	 * @param string $label Label.
	 * @param string $value Value.
	 * @return string
	 */
	protected function field_icon_picker( string $name, string $label, string $value = '' ): string {
		$normalized = Icons::normalize_name( $value );
		$html       = '<div class="jaam-field">';
		$html      .= '<span class="jaam-field-label">' . esc_html( $label ) . '</span>';
		$html      .= '<input type="hidden" name="' . $this->esc_attr_str( $name ) . '" class="jaam-icon-value" value="' . $this->esc_attr_str( $normalized ) . '">';
		$html      .= '<div class="jaam-icon-select" data-jaam-icon-picker>';
		foreach ( Icons::all_choices() as $key => $choice ) {
			$selected = ( $key === $normalized ) ? ' is-selected' : '';
			$html    .= '<button type="button" class="jaam-icon-option' . $selected . '" data-value="' . $this->esc_attr_str( $key ) . '" title="' . $this->esc_attr_str( $choice['label'] ) . '" aria-label="' . $this->esc_attr_str( $choice['label'] ) . '">' . $choice['svg'] . '</button>'; // phpcs:ignore WordPress.Security.EscapeOutput -- SVG داخلی قالب.
		}
		$html .= '</div>';
		$html .= '</div>';
		return $html;
	}

	/**
	 * انتخاب محصول/دسته با جستجوی AJAX (hidden شناسه + ورودی جستجو + چیپ انتخاب).
	 *
	 * @param string $name Name.
	 * @param string $label Label.
	 * @param string $type Type.
	 * @param int    $selected_id Selected id.
	 * @param string $selected_title Selected title.
	 * @param string $placeholder Placeholder.
	 * @return string
	 */
	protected function field_ajax_select( string $name, string $label, string $type, int $selected_id = 0, string $selected_title = '', string $placeholder = '' ): string {
		if ( '' === $placeholder ) {
			$placeholder = 'products' === $type ? 'نام محصول را تایپ کنید…' : 'نام دسته را تایپ کنید…';
		}
		$html         = '<div class="jaam-field">';
		$html        .= '<span class="jaam-field-label">' . esc_html( $label ) . '</span>';
		$html        .= '<div class="jaam-ajax-select" data-jaam-ajax-select="' . $this->esc_attr_str( $type ) . '">';
		$html        .= '<input type="hidden" name="' . $this->esc_attr_str( $name ) . '" class="jaam-ajax-value" value="' . (int) $selected_id . '">';
		$html        .= '<input type="search" class="jaam-ajax-input" placeholder="' . $this->esc_attr_str( $placeholder ) . '" value="' . $this->esc_attr_str( $selected_title ) . '" autocomplete="off">';
		$html        .= '<div class="jaam-ajax-results" role="listbox"></div>';
		$html        .= '</div>';
		$chosen_class = $selected_id > 0 ? ' is-visible' : '';
		$html        .= '<span class="jaam-ajax-chosen' . $chosen_class . '"><span class="jaam-ajax-chosen-text">' . esc_html( $selected_title ) . '</span><button type="button" aria-label="' . esc_attr__( 'حذف انتخاب', 'jaamstore' ) . '">×</button></span>';
		$html        .= '</div>';
		return $html;
	}

	/**
	 * ساختار تکرارگر مرتب‌شونده.
	 *
	 * @param string       $id Value.
	 * @param string       $title Title.
	 * @param array<mixed> $items Items.
	 * @param callable     $item_renderer fn(string $index, array<mixed> $item): string — بدنه آیتم.
	 * @param string       $add_label Add label.
	 * @param array<mixed> $empty_item Empty item.
	 * @param bool         $nested Nested.
	 * @return string
	 */
	protected function repeater( string $id, string $title, array $items, callable $item_renderer, string $add_label = '', array $empty_item = array(), bool $nested = false ): string {
		if ( '' === $add_label ) {
			$add_label = __( 'افزودن آیتم جدید', 'jaamstore' );
		}
		$html      = '<div class="jaam-field">';
		$html     .= '<div class="jaam-repeater" data-jaam-repeater id="' . $this->esc_attr_str( $id ) . '">';
		$html     .= '<div class="jaam-repeater-head"><strong>' . esc_html( $title ) . '</strong>';
		$add_attrs = $nested ? ' data-jaam-repeater-add data-jaam-nested-add' : ' data-jaam-repeater-add';
		$html     .= '<button type="button" class="button jaam-repeater-add-btn"' . $add_attrs . '>+ ' . esc_html( $add_label ) . '</button>';
		$html     .= '</div>';
		$html     .= '<div class="jaam-repeater-items">';
		foreach ( $items as $index => $item ) {
			$html .= $this->repeater_item( (string) call_user_func( $item_renderer, (string) $index, is_array( $item ) ? $item : array() ) );
		}
		$html .= '</div>';
		// قالب آیتم جدید برای JS (جای‌نگهدار __INDEX__).
		$html .= '<template data-jaam-repeater-template>' . $this->repeater_item( (string) call_user_func( $item_renderer, '__INDEX__', $empty_item ) ) . '</template>';
		$html .= '</div></div>';
		return $html;
	}

	/**
	 * Repeater item.
	 *
	 * @param string $body_html Body html.
	 * @return string
	 */
	protected function repeater_item( string $body_html ): string {
		$html  = '<div class="jaam-repeater-item" data-jaam-repeater-item>';
		$html .= '<div class="jaam-repeater-bar">';
		$html .= '<span data-jaam-drag-handle title="' . esc_attr__( 'برای جابه‌جایی بکشید', 'jaamstore' ) . '" aria-hidden="true">⠿</span>';
		$html .= '<span class="jaam-item-title"></span>';
		$html .= '<button type="button" class="jaam-item-move" data-jaam-move-up aria-label="' . esc_attr__( 'جابه‌جایی به بالا', 'jaamstore' ) . '">' . Icons::get( 'chevron-up', 16 ) . '</button>'; // phpcs:ignore WordPress.Security.EscapeOutput -- خروجی HTML داخلی قالب که در همان‌جا escape می‌شود.
		$html .= '<button type="button" class="jaam-item-move" data-jaam-move-down aria-label="' . esc_attr__( 'جابه‌جایی به پایین', 'jaamstore' ) . '">' . Icons::get( 'chevron-down', 16 ) . '</button>'; // phpcs:ignore WordPress.Security.EscapeOutput -- خروجی HTML داخلی قالب که در همان‌جا escape می‌شود.
		$html .= '<button type="button" class="jaam-item-collapse" aria-label="' . esc_attr__( 'جمع‌کردن / باز کردن', 'jaamstore' ) . '">' . Icons::get( 'chevron-down', 16 ) . '</button>'; // phpcs:ignore WordPress.Security.EscapeOutput -- خروجی HTML داخلی قالب که در همان‌جا escape می‌شود.
		$html .= '<button type="button" class="jaam-item-remove" aria-label="' . esc_attr__( 'حذف آیتم', 'jaamstore' ) . '">' . Icons::get( 'trash-2', 16 ) . '</button>'; // phpcs:ignore WordPress.Security.EscapeOutput -- خروجی HTML داخلی قالب که در همان‌جا escape می‌شود.
		$html .= '</div>';
		$html .= '<div class="jaam-repeater-body">' . $body_html . '</div>';
		$html .= '</div>';
		return $html;
	}

	/**
	 * فیلد متنی داخل ردیف تکرارگر با data-jaam-item-title-source روی اولین فیلد مهم.
	 *
	 * @param string $name Name.
	 * @param string $label Label.
	 * @param string $value Value.
	 * @param bool   $is_title_source Is title source.
	 * @return string
	 */
	protected function repeater_text( string $name, string $label, string $value = '', bool $is_title_source = false ): string {
		$attrs = $is_title_source ? array( 'data-jaam-item-title-source' => '1' ) : array();
		return $this->field_text( $name, $label, $value, $attrs );
	}

	/**
	 * Subsection.
	 *
	 * @param string $title Title.
	 * @param string $body_html Body html.
	 * @return string
	 */
	protected function subsection( string $title, string $body_html ): string {
		return '<div class="jaam-subsection"><h3>' . esc_html( $title ) . '</h3>' . $body_html . '</div>';
	}
}
