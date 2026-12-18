<?php
/**
 * Live search bar: combobox + suggestion pills + results panel.
 * The panel is server-rendered (hidden) so `/` and focus open it without a
 * round-trip; navigation.js drives the live catalog lookup (180 ms debounce).
 *
 * @package JaamStore
 */

use JaamStore\Bootstrap;
use JaamStore\Setup\Permalinks;
use JaamStore\UI\Icons;

$header  = Bootstrap::settings('header');
$placeholder = trim((string) ($header['placeholder'] ?? '')) !== '' ? (string) $header['placeholder'] : 'جستجو در جم استور';
$shop = Permalinks::links(['url' => '/shop'])['url'];
$shop = is_string($shop) && $shop !== '' ? $shop : home_url('/');
$suggestions = is_array($header['suggestions'] ?? null) ? $header['suggestions'] : [];
?>
<div class="header-search" data-search-bar>
	<form class="search-field" role="search" method="get" action="<?php echo esc_url($shop); ?>" data-search-form data-shop="<?php echo esc_url($shop); ?>">
		<button class="search-submit" type="submit" data-search-submit aria-label="جستجو">
			<?php echo Icons::get('search', 22); ?>
		</button>
		<input
			type="search"
			name="q"
			data-search-input
			maxlength="100"
			autocomplete="off"
			placeholder="<?php echo esc_attr($placeholder); ?>"
			role="combobox"
			aria-expanded="false"
			aria-controls="search-results"
			aria-haspopup="dialog"
			aria-label="جستجو در فروشگاه"
			enterkeyhint="search"
		>
		<kbd data-search-slash>/</kbd>
		<button class="icon-button" type="button" data-search-clear hidden aria-label="بستن جستجو">
			<?php echo Icons::get('x', 18); ?>
		</button>
	</form>
	<div class="search-panel" id="search-results" role="dialog" aria-label="پیشنهادهای جستجو" data-search-panel hidden>
		<div data-search-empty>
			<h3><?php echo Icons::get('trending-up', 19); ?> جستجوهای پیشنهادی</h3>
			<div class="search-pills">
				<?php foreach ($suggestions as $suggestion) : ?>
					<?php
					$suggestion = is_array($suggestion) ? $suggestion : [];
					$label = trim((string) ($suggestion['title'] ?? ''));
					$q     = trim((string) ($suggestion['q'] ?? '')) !== '' ? (string) $suggestion['q'] : $label;
					if ($label === '' || $q === '') {
						continue;
					}
					?>
					<a href="<?php echo esc_url($shop . '?q=' . rawurlencode($q)); ?>">
						<?php echo esc_html($label); ?>
						<?php echo Icons::get('arrow-up-left', 15); ?>
					</a>
				<?php endforeach; ?>
			</div>
			<a class="search-all" href="<?php echo esc_url($shop); ?>">
				همه محصولات فروشگاه
				<?php echo Icons::get('arrow-left', 17); ?>
			</a>
		</div>
		<div data-search-results hidden>
			<div class="search-pills" data-search-cats></div>
			<p class="lookup-state" role="status" data-search-loading hidden>
				<?php echo Icons::get('loader-circle', 18, ['class' => 'spin']); ?>
				در حال جستجو…
			</p>
			<div class="lookup-state" data-search-none hidden>
				<?php echo Icons::get('search', 17); ?>
				نتیجه‌ای پیدا نشد. نام دیگری را امتحان کنید.
			</div>
			<button class="lookup-state" type="button" data-search-retry hidden>
				<?php echo Icons::get('refresh-ccw', 18); ?>
				تلاش دوباره
			</button>
			<div data-search-items></div>
			<a class="search-all" data-search-all hidden href="<?php echo esc_url($shop); ?>">
				مشاهده همه نتایج <span data-search-total></span>
				<?php echo Icons::get('corner-down-left', 17); ?>
			</a>
		</div>
	</div>
</div>
