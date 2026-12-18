<?php
/**
 * Site header shell (JS-P4-T01; plan 04/01 §3.1).
 * Masthead only: mobile hamburger (opens the step-3 drawer dialog
 * #jaam-mobile-drawer via ui/modal.js [data-modal-open]), brand,
 * live-search combobox, header actions. The desktop megamenu row
 * (step 2) is rendered directly below the masthead (integration E). No reference
 * demo download bar/button. All content is dynamic: panel values
 * are read once here and passed to the template parts.
 *
 * @package JaamStore
 */

declare(strict_types=1);

use JaamStore\Admin\CoreOptions;
use JaamStore\Navigation\ShellNav;
use JaamStore\UI\Icons;

if (!defined('ABSPATH')) {
	exit;
}

$jaam_header_values = [];
if (class_exists(CoreOptions::class)) {
	$jaam_header_values = CoreOptions::values()['values'] ?? [];
}
$jaam_header_values = is_array($jaam_header_values) ? $jaam_header_values : [];
$jaam_search_query  = isset($_GET['s']) && is_string($_GET['s']) // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only search term echo, escaped in search-bar.php.
	? sanitize_text_field(wp_unslash($_GET['s'])) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
?>
<!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
<meta charset="<?php bloginfo('charset'); ?>">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="theme-color" content="<?php echo esc_attr(apply_filters('jaamstore_theme_color', '#ffda20')); ?>">
<?php wp_head(); ?>
</head>
<body <?php body_class(); ?>>
<?php wp_body_open(); ?>
<a class="skip-link" href="#main"><?php esc_html_e('پرش به محتوای اصلی', 'jaamstore'); ?></a>
<header class="site-header">
	<div class="wrap masthead">
		<button type="button" class="icon-button mobile-menu-button"
			data-modal-open="jaam-mobile-drawer" data-drawer-opener
			aria-label="<?php esc_attr_e('باز کردن منو', 'jaamstore'); ?>"
			aria-expanded="false" aria-controls="jaam-mobile-drawer">
			<?php echo Icons::get('menu', 24); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- registry SVG. ?>
		</button>
		<?php get_template_part('template-parts/navigation/brand', null, ['values' => $jaam_header_values]); ?>
		<?php
		get_template_part('template-parts/navigation/search-bar', null, [
			'values' => $jaam_header_values,
			'query'  => $jaam_search_query,
		]);
		?>
		<?php get_template_part('template-parts/navigation/header-actions'); ?>
	</div>
	<?php
	// Desktop nav bar + megamenu (phase-4 step 2, integration E):
	// DTO from MegaMenuCache inside the part; nav links from the
	// classic desktop_bar menu, consult/compare from panel + filters.
	get_template_part('template-parts/navigation/desktop-megamenu', null, [
		'nav_links' => ShellNav::desktopNavLinks(),
		'consult'   => [
			'label' => __('مشاوره خرید', 'jaamstore'),
			'phone' => is_string($jaam_header_values['consult_mobile'] ?? null)
				? $jaam_header_values['consult_mobile'] : '',
		],
		'compare'   => [
			'label' => __('مقایسه', 'jaamstore'),
			'url'   => ShellNav::pageUrl('compare'),
			'count' => (int) apply_filters('jaamstore_compare_count', 0),
		],
		'all_categories_url' => ShellNav::pageUrl('categories'),
	]);
	?>
</header>
