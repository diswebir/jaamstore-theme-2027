<?php
/**
 * Desktop navigation row + mega menu (server-rendered, JS toggles).
 *
 * Order mirrors the reference: all-categories trigger, shop link, product
 * group buttons, tail links (price/compare), then blog group buttons.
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
$rows   = is_array($header['desktop'] ?? null) ? $header['desktop'] : [];

// Raw role URLs drive comparisons (rows carry the same rewritten value);
// the fallback is only for hrefs so an unresolved role never links to "".
$roleRaw = static function (string $role): string {
    $url = Permalinks::links(['url' => '/' . $role])['url'];

    return is_string($url) ? $url : '';
};
$roleUrl = static function (string $role) use ($roleRaw): string {
    $url = $roleRaw($role);

    return $url !== '' ? $url : home_url('/');
};
$categoriesRaw = $roleRaw('categories');
$categoriesUrl = $categoriesRaw !== '' ? $categoriesRaw : home_url('/');
$dailyRaw      = $roleRaw('daily-price');
$compareRaw    = $roleRaw('compare');

$triggerRow = null;
$linkRows   = [];
foreach ($rows as $row) {
    if (!is_array($row) || empty($row['enabled'])) {
        continue;
    }
    $url = (string) ($row['url'] ?? '');
    if ($triggerRow === null && $url === $categoriesRaw) {
        $triggerRow = $row;
        continue;
    }
    $linkRows[] = $row;
}
$storeRow = $linkRows === [] ? null : array_shift($linkRows);

$nonBlog = [];
$blog    = [];
foreach ($groups as $group) {
    if ($group['blog']) {
        $blog[] = $group;
    } else {
        $nonBlog[] = $group;
    }
}
// The bar shows only the groups the panel flags; the rail keeps every group.
$barNonBlog = array_values(array_filter($nonBlog, static fn (array $group): bool => $group['bar']));
$barBlog    = array_values(array_filter($blog, static fn (array $group): bool => $group['bar']));

$navButton = static function (array $group): string {
    $classes = 'nav-choice';
    $icon    = Icons::get((string) $group['icon'], 18);
    $label   = esc_html((string) $group['title']);

    return '<button type="button" class="' . $classes . '" data-mega-trigger="' . esc_attr((string) $group['id']) . '" aria-expanded="false" aria-controls="mega-menu">'
        . $icon . $label . Icons::get('chevron-down', 15) . '</button>';
};

$contact  = Bootstrap::settings('contact');
$mobile   = trim((string) ($contact['mobile'] ?? ''));
$supportLabel = Normalizer::phone($mobile);
$tel = Normalizer::tel($mobile);
?>
<nav class="desktop-nav" aria-label="منوی اصلی" data-mega-nav>
	<div class="wrap nav-inner">
		<div class="nav-row">
			<button type="button" class="nav-choice category-trigger" data-mega-trigger="all" aria-expanded="false" aria-controls="mega-menu">
				<?php echo Icons::get('menu', 20); ?>
				<?php echo esc_html($triggerRow !== null ? (string) $triggerRow['title'] : 'دسته‌بندی کالاها'); ?>
				<?php echo Icons::get('chevron-down', 15); ?>
			</button>
			<?php if ($storeRow !== null) : ?>
				<a class="store-nav" href="<?php echo esc_url((string) $storeRow['url']); ?>" data-nav-close>
					<?php echo esc_html((string) $storeRow['title']); ?>
				</a>
			<?php endif; ?>
			<?php foreach ($barNonBlog as $group) : ?>
				<?php echo $navButton($group); ?>
			<?php endforeach; ?>
			<?php foreach ($linkRows as $row) : ?>
				<?php
				$url   = (string) $row['url'];
				$class = $url === $dailyRaw ? 'price-nav' : ($url === $compareRaw ? 'compare-nav' : 'nav-link');
				?>
				<a class="<?php echo esc_attr($class); ?>" href="<?php echo esc_url($url); ?>" data-nav-close>
					<?php if ($class === 'compare-nav') : ?>
						<?php echo Icons::get('arrow-right-left', 18); ?>
					<?php endif; ?>
					<?php echo esc_html((string) $row['title']); ?>
					<?php if ($class === 'compare-nav') : ?>
						<i data-count="compare" hidden></i>
					<?php endif; ?>
				</a>
			<?php endforeach; ?>
			<?php foreach ($barBlog as $group) : ?>
				<?php echo $navButton($group); ?>
			<?php endforeach; ?>
		</div>
		<?php if ($mobile !== '') : ?>
			<a dir="rtl" class="support" href="tel:<?php echo esc_attr($tel); ?>">
				<span>مشاوره خرید</span>
				<b dir="ltr"><?php echo esc_html($supportLabel); ?></b>
				<?php echo Icons::get('headset', 22); ?>
			</a>
		<?php endif; ?>
		<div class="mega-container" data-mega-container hidden>
			<div id="mega-menu" class="mega-menu" role="region" aria-label="دسته‌بندی فروشگاه" data-mega-menu>
				<div class="mega-rail" data-mega-rail>
					<?php foreach ($groups as $group) : ?>
						<button type="button" data-mega-rail-trigger="<?php echo esc_attr((string) $group['id']); ?>" aria-pressed="false">
							<?php echo Icons::get((string) $group['icon'], 20); ?>
							<?php echo esc_html((string) $group['title']); ?>
							<?php echo Icons::get('chevron-left', 15); ?>
						</button>
					<?php endforeach; ?>
					<a href="<?php echo esc_url($categoriesUrl); ?>">
						<?php echo Icons::get('grid-2x2', 17); ?>
						همه دسته‌بندی‌ها
					</a>
				</div>
				<?php foreach ($groups as $group) : ?>
					<div class="mega-content" data-mega-section="<?php echo esc_attr((string) $group['id']); ?>" hidden>
						<div class="mega-heading">
							<a href="<?php echo esc_url((string) $group['url']); ?>">
								<?php echo esc_html($group['blog'] ? 'همه مقاله‌ها' : 'همه ' . $group['title']); ?>
								<?php echo Icons::get('arrow-left', 17); ?>
							</a>
							<button type="button" class="icon-button" data-mega-close aria-label="بستن منو">
								<?php echo Icons::get('x', 19); ?>
							</button>
						</div>
						<div class="mega-groups">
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
							<a class="menu-promo <?php echo esc_attr((string) $group['style']); ?>" href="<?php echo esc_url((string) $group['promo']['href']); ?>">
								<?php if ($group['promo']['label'] !== '') : ?>
									<span><?php echo esc_html((string) $group['promo']['label']); ?></span>
								<?php endif; ?>
								<b><?php echo esc_html((string) $group['promo']['title']); ?></b>
								<?php if ($group['promo']['image'] !== '') : ?>
									<img src="<?php echo esc_url((string) $group['promo']['image']); ?>" alt="">
								<?php endif; ?>
								<span>
									مشاهده <?php echo $group['blog'] ? 'مقاله' : 'مدل‌ها'; ?>
									<?php echo Icons::get('arrow-left', 16); ?>
								</span>
							</a>
						</div>
					</div>
				<?php endforeach; ?>
			</div>
		</div>
	</div>
</nav>
