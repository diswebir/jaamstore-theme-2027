<?php
/**
 * Mobile drawer: home button, panel shortcuts, mega accordions, help links.
 *
 * @package JaamStore
 */

use JaamStore\Bootstrap;
use JaamStore\Catalog\Normalizer;
use JaamStore\Navigation\MegaMenuResolver;
use JaamStore\Setup\Permalinks;
use JaamStore\UI\Icons;

$header = Bootstrap::settings('header');
$groups = MegaMenuResolver::groups();
$rows   = is_array($header['mobile'] ?? null) ? $header['mobile'] : [];
$contact = Bootstrap::settings('contact');
$mobile = trim((string) ($contact['mobile'] ?? ''));
$supportLabel = Normalizer::phone($mobile);
$tel = Normalizer::tel($mobile);

$roleUrl = static function (string $role): string {
    $url = Permalinks::links(['url' => '/' . $role])['url'];

    return is_string($url) ? $url : '';
};

$iconFor = static function (string $url): string {
    $path = (string) wp_parse_url($url, PHP_URL_PATH);
    if (str_contains($path, 'shop')) {
        return 'shopping-bag';
    }
    if (str_contains($path, 'blog')) {
        return 'book-open';
    }
    if (str_contains($path, 'compare')) {
        return 'arrow-right-left';
    }
    if (str_contains($path, 'daily-price') || str_contains($path, 'price')) {
        return 'list-filter';
    }
    if (str_contains($path, 'faq')) {
        return 'info';
    }

    return 'layout-grid';
};

$help = [
    ['پیگیری سفارش', 'tracing', 'package-check'],
    ['سوالات متداول', 'faq', 'info'],
    ['قوانین و مقررات', 'terms', 'clipboard'],
    ['مجوزهای فروشگاه', 'licenses', 'file-badge'],
    ['ارتباط با ما', 'contact', 'send'],
];
$categoriesUrl = $roleUrl('categories') ?: home_url('/');
?>
<dialog class="modal phone-drawer" id="jaam-drawer" aria-labelledby="jaam-drawer-title" data-drawer>
	<div class="modal-inside">
		<div class="modal-title">
			<h2 id="jaam-drawer-title">منوی جم استور</h2>
			<button type="button" class="icon-button" data-close aria-label="بستن پنجره">
				<?php echo Icons::get('x', 22); ?>
			</button>
		</div>
		<div class="drawer-body" data-drawer-body>
			<div class="drawer-shortcuts">
				<a href="<?php echo esc_url(home_url('/')); ?>">
					<?php echo Icons::get('home', 17); ?>
					بازگشت به خانه
				</a>
				<?php foreach ($rows as $row) : ?>
					<?php
					if (!is_array($row) || empty($row['enabled'])) {
						continue;
					}
					$url = (string) ($row['url'] ?? '');
					$label = trim((string) ($row['title'] ?? ''));
					if ($url === '' || $label === '') {
						continue;
					}
					?>
					<a href="<?php echo esc_url($url); ?>">
						<?php echo Icons::get($iconFor($url), 17); ?>
						<?php echo esc_html($label); ?>
					</a>
				<?php endforeach; ?>
			</div>
			<h3>دسته‌بندی کالاها</h3>
			<?php foreach ($groups as $group) : ?>
				<div class="drawer-group">
					<button type="button" aria-expanded="false" data-drawer-group="<?php echo esc_attr((string) $group['id']); ?>">
						<?php echo Icons::get((string) $group['icon'], 21); ?>
						<?php echo esc_html((string) $group['title']); ?>
						<?php echo Icons::get('chevron-down', 18); ?>
					</button>
					<div class="drawer-child" data-drawer-child="<?php echo esc_attr((string) $group['id']); ?>" hidden>
						<a href="<?php echo esc_url((string) $group['url']); ?>">
							<?php echo $group['blog'] ? 'تمام مقالات' : 'همه محصولات این دسته'; ?>
							<?php echo Icons::get('arrow-left', 16); ?>
						</a>
						<?php if ($group['columns'] !== []) : ?>
							<div class="menu-cols">
								<?php foreach ($group['columns'] as $column) : ?>
									<div class="menu-column">
										<h3><?php echo esc_html((string) $column['title']); ?></h3>
										<?php foreach ($column['links'] as $link) : ?>
											<a href="<?php echo esc_url((string) $link['url']); ?>">
												<?php echo esc_html((string) $link['title']); ?>
												<?php if (!empty($link['empty'])) : ?>
													<small>بدون محصول</small>
												<?php endif; ?>
											</a>
										<?php endforeach; ?>
									</div>
								<?php endforeach; ?>
							</div>
						<?php endif; ?>
					</div>
				</div>
			<?php endforeach; ?>
			<h3>خدمات مشتریان</h3>
			<?php foreach ($help as [$label, $role, $icon]) : ?>
				<?php $url = $roleUrl($role); ?>
				<?php if ($url === '') : ?>
					<?php continue; ?>
				<?php endif; ?>
				<a class="drawer-info" href="<?php echo esc_url($url); ?>">
					<?php echo esc_html($label); ?>
					<?php echo Icons::get('chevron-left', 16); ?>
				</a>
			<?php endforeach; ?>
			<?php if ($mobile !== '') : ?>
				<a class="drawer-call" href="tel:<?php echo esc_attr($tel); ?>">
					<?php echo Icons::get('headset', 19); ?> مشاوره خرید <b dir="ltr"><?php echo esc_html($supportLabel); ?></b>
				</a>
			<?php endif; ?>
		</div>
	</div>
</dialog>
