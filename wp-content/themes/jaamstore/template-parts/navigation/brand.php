<?php
/**
 * Masthead / footer brand: logo mark + brand name (panel identity).
 *
 * @package JaamStore
 */

use JaamStore\Bootstrap;
use JaamStore\UI\Icons;

$identity = Bootstrap::settings('identity');
$name = trim((string) ($identity['name'] ?? '')) !== '' ? (string) $identity['name'] : 'جم استور';
?>
<a class="brand" href="<?php echo esc_url(home_url('/')); ?>" aria-label="<?php echo esc_attr($name . '، صفحه اصلی'); ?>">
	<?php echo Icons::get('brand', 52); ?>
	<strong><?php echo esc_html($name); ?></strong>
</a>
