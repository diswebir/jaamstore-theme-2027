<?php
/**
 * فوتر موقت قالب — فوتر کامل ۴ ستونه در فاز ۴ ساخته می‌شود (از همین تنظیمات تب ۱ و ۲ تغذیه خواهد شد).
 *
 * @package JaamStore
 */

use JaamStore\UI\Icons;

$copyright = (string) jaam_option( 'general', 'copyright_text', '' );
$back_to_top = (bool) jaam_option( 'general', 'back_to_top', true );
?>
<footer class="footer">
	<div class="wrap">
		<?php if ( $back_to_top ) : ?>
			<div class="footer-head">
				<div class="footer-head-actions">
					<a class="back-top" href="#top"><?php esc_html_e( 'بازگشت به بالا', 'jaamstore' ); ?> <?php echo Icons::get( 'arrow-up', 16 ); // phpcs:ignore WordPress.Security.EscapeOutput ?></a>
				</div>
			</div>
		<?php endif; ?>
		<?php if ( '' !== $copyright ) : ?>
			<div class="footer-end"><?php echo esc_html( $copyright ); ?></div>
		<?php endif; ?>
	</div>
</footer>
<?php get_template_part( 'template-parts/ui/toast' ); ?>
<?php wp_footer(); ?>
</body>
</html>
