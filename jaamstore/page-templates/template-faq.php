<?php
/**
 * Template Name: سوالات متداول
 *
 * صفحه «سوالات متداول» (Questions رفرنس — service.tsx): جستجوی زنده، ۶ پرسش
 * آماده رفرنس (با نشانی از تنظیمات تماس) و بخش‌های تکرارگر متاباکس
 * `_jaam_faq_sections`؛ اگر تکرارگر خالی باشد محتوای ویرایشگر کلاسیک برگه.
 *
 * @package JaamStore
 */

use JaamStore\Admin\MetaBoxes\ServicePagesMetaBox;
use JaamStore\UI\Icons;

get_header();

$faq_post_id = get_the_ID();
$address     = (string) jaam_option( 'contact', 'address', '' );
$sections    = ServicePagesMetaBox::faq_sections( $faq_post_id );

$help = array(
	array(
		__( 'چطور محصولات را کنار هم مقایسه کنم؟', 'jaamstore' ),
		__( 'روی نماد دو پیکان روی کارت محصول بزنید. در صفحه مقایسه می‌توانید تا چهار کالا را با نام مدل جستجو و اضافه کنید. گزینه «فقط تفاوت‌ها» ویژگی‌های یکسان را کنار می‌گذارد.', 'jaamstore' ),
	),
	array(
		__( 'چگونه درخواست سفارش ثبت کنم؟', 'jaamstore' ),
		__( 'محصول دارای قیمت را به سبد خرید اضافه کنید. پس از بررسی تعداد، مشخصات تحویل‌گیرنده را وارد کنید. این مرحله پرداخت آنلاین نیست و فقط یک درخواست ثبت می‌شود.', 'jaamstore' ),
	),
	array(
		__( 'چطور درخواستم را پیگیری کنم؟', 'jaamstore' ),
		__( 'کد پیگیری و شماره موبایلی را که هنگام ثبت وارد کرده‌اید در بخش پیگیری سفارش بنویسید. برای سفارش‌های سایت اصلی با پشتیبانی تماس بگیرید.', 'jaamstore' ),
	),
	array(
		__( 'قیمت‌ها و موجودی به‌روز هستند؟', 'jaamstore' ),
		__( 'قیمت‌ها و وضعیت موجودی مربوط به آرشیو فروشگاه‌اند. برای تأیید مبلغ و موجودی با پشتیبانی تماس بگیرید.', 'jaamstore' ),
	),
	array(
		__( 'آیا خرید حضوری امکان‌پذیر است؟', 'jaamstore' ),
		// translators: %s: نشانی فروشگاه از تنظیمات تماس.
		sprintf( __( 'بله، نشانی فروشگاه: %s.', 'jaamstore' ), $address ),
	),
	array(
		__( 'کالا چگونه ارسال می‌شود؟', 'jaamstore' ),
		__( 'شیوه ارسال با توجه به نشانی شما و هماهنگی فروشگاه انتخاب می‌شود. برای اطلاع از زمان تحویل و هزینه پست یا تیپاکس با فروشگاه تماس بگیرید.', 'jaamstore' ),
	),
);

$faq_details = static function ( string $question, string $answer ): void {
	?>
	<details data-jaam-faq-item data-jaam-search-text="<?php echo esc_attr( $question . ' ' . $answer ); ?>">
		<summary>
			<?php echo esc_html( $question ); ?>
			<?php echo Icons::get( 'chevron-down', 20 ); // phpcs:ignore WordPress.Security.EscapeOutput -- SVG داخلی قالب. ?>
		</summary>
		<p><?php echo esc_html( $answer ); ?></p>
	</details>
	<?php
};

ob_start();
?>
<div>
	<label class="input-search">
		<?php echo Icons::get( 'search', 20 ); // phpcs:ignore WordPress.Security.EscapeOutput -- SVG داخلی قالب. ?>
		<input
			type="search"
			aria-label="<?php esc_attr_e( 'جستجو در سوالات', 'jaamstore' ); ?>"
			placeholder="<?php esc_attr_e( 'جستجو در سوالات', 'jaamstore' ); ?>"
			data-jaam-faq-search
		>
	</label>

	<section data-jaam-faq-section>
		<div class="faq-list">
			<?php foreach ( $help as $pair ) : ?>
				<?php $faq_details( $pair[0], $pair[1] ); ?>
			<?php endforeach; ?>
		</div>
	</section>

	<?php if ( $sections ) : ?>
		<?php foreach ( $sections as $section ) : ?>
			<section data-jaam-faq-section>
				<?php if ( '' !== (string) ( $section['title'] ?? '' ) ) : ?>
					<h2><?php echo esc_html( (string) $section['title'] ); ?></h2>
				<?php endif; ?>
				<div class="faq-list">
					<?php foreach ( (array) ( $section['questions'] ?? array() ) as $question ) : ?>
						<?php $faq_details( (string) ( $question['q'] ?? '' ), (string) ( $question['a'] ?? '' ) ); ?>
					<?php endforeach; ?>
				</div>
			</section>
		<?php endforeach; ?>
	<?php else : ?>
		<?php
		$editor_content = get_the_content();
		if ( '' !== trim( $editor_content ) ) :
			?>
			<div class="article-body">
				<?php echo apply_filters( 'the_content', $editor_content ); // phpcs:ignore WordPress.Security.EscapeOutput -- محتوای ادیتور کلاسیک پس از فیلتر وردپرس. ?>
			</div>
		<?php endif; ?>
	<?php endif; ?>

	<p class="lookup-state" data-jaam-faq-noresult hidden>
		<?php echo Icons::get( 'search-x', 20 ); // phpcs:ignore WordPress.Security.EscapeOutput -- SVG داخلی قالب. ?>
		<?php esc_html_e( 'سوالی با این عبارت پیدا نشد.', 'jaamstore' ); ?>
	</p>
</div>
<?php
$service_content = (string) ob_get_clean();
?>
<main id="main-content">
	<div class="wrap inner-page service-page">
		<?php
		get_template_part(
			'template-parts/ui/crumbs',
			null,
			array(
				'items' => array( __( 'سوالات متداول', 'jaamstore' ) ),
				'auto'  => false,
			)
		);

		get_template_part(
			'template-parts/ui/page-head',
			null,
			array( 'title' => __( 'سوالات متداول', 'jaamstore' ) )
		);

		get_template_part(
			'template-parts/services/service-layout',
			null,
			array(
				'kind'         => 'faq',
				'content_html' => $service_content,
			)
		);
		?>
	</div>
</main>

<?php get_footer(); ?>
