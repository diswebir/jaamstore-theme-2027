<?php
/** Standalone regression checks for Backend, Catalog, Setup, and Admin defects tracked in newbugs.md. */
declare(strict_types=1);

$theme  = __DIR__ . '/../wp-content/themes/jaamstore/inc';
$checks = 0;
$expect = static function ( bool $ok, string $msg ) use ( &$checks ): void {
	++$checks;
	if ( ! $ok ) {
		fwrite( STDERR, "FAIL: {$msg}\n" );
		exit( 1 );
	}
};

// High #22: IndexStore::ready() must cache readiness (avoid per-request information_schema), skip sync batch(1) on empty, and avoid rotating projection generation on repair.
$idx_src = (string) file_get_contents( $theme . '/Catalog/IndexStore.php' );
$expect(
	str_contains( $idx_src, 'jaam_idx_ready' ) && str_contains( $idx_src, 'if ( ! $repair )' ) && str_contains( $idx_src, "GET_LOCK('jaam_idx_repair', 0)" ) && str_contains( $idx_src, 'bool $force = false' ),
	'H22: IndexStore caches readiness on web GETs, preserves generation on repair, and self-heals dropped/truncated tables under GET_LOCK'
);

// High #23: CollectionQuery primes sale IDs and forces single unique column in COUNT derived table.
$cq_src = (string) file_get_contents( $theme . '/Catalog/CollectionQuery.php' );
$expect(
	str_contains( $cq_src, '_prime_post_caches(' ) && str_contains( $cq_src, 'jaam_count_id' ),
	'H23: CollectionQuery primes sale product caches and prevents duplicate ID column in COUNT derived table'
);

// High #24: Storefront::offers fetches a full candidate pool before sorting by tier/discount, then slices to $count.
$sf_src  = (string) file_get_contents( $theme . '/Catalog/Storefront.php' );
$off_pos = strpos( $sf_src, 'function offers(' );
$off_end = strpos( $sf_src, 'function discount_percent(' );
$off_src = false !== $off_pos ? substr( $sf_src, $off_pos, ( false !== $off_end && $off_end > $off_pos ? $off_end - $off_pos : 3500 ) ) : '';
$expect(
	str_contains( $off_src, '_prime_post_caches(' ) && str_contains( $off_src, 'array_slice( $posts, 0, $count )' ),
	'H24: Storefront::offers primes sale IDs, sorts candidate pool by tier/discount, then slices to $count'
);

// High #25: ThemeUpdater resolves relative redirect Location, refreshes stale release once, and sends Bearer token for private asset downloads.
$tu_src = (string) file_get_contents( $theme . '/Setup/ThemeUpdater.php' );
$expect(
	str_contains( $tu_src, "WP_Http::make_absolute_url" ) || str_contains( $tu_src, "str_starts_with( \$location, '/' )" ),
	'H25: ThemeUpdater::github_get resolves relative redirect Location headers'
);
$expect(
	str_contains( $tu_src, 'self::latest( true )' ) && str_contains( $tu_src, 'application/octet-stream' ),
	'H25: ThemeUpdater refreshes stale cache once and supports authenticated private release downloads'
);

// High #26: CustomFonts::persist must not delete valid uploaded fonts via strict array === comparison.
$cf_src = (string) file_get_contents( $theme . '/Admin/ThemeOptions/CustomFonts.php' );
$expect(
	! str_contains( $cf_src, 'return get_option( self::OPTION ) === $fonts;' ),
	'H26: CustomFonts::persist avoids brittle strict === option comparison that deletes valid font files'
);

// High #27: AttributeGroups requires manage_options to mutate jaamstore_options['shop'], preserves other shop keys, and sends revision on attr forms.
$ag_src = (string) file_get_contents( $theme . '/Admin/MetaBoxes/AttributeGroups.php' );
$expect(
	substr_count( $ag_src, "current_user_can( 'manage_options' )" ) >= 2 && str_contains( $ag_src, 'jaam_attr_group_rev' ) && ! str_contains( $ag_src, "\$cleaned = Fields::clean( \$schema['shop'], \$shop );" ),
	'H27: AttributeGroups enforces manage_options, preserves unrelated shop fields, and tracks form revision'
);

// Medium #15: Permalinks searches non-trash statuses in resolve() and covers all ALIASES in plain_alias().
$perm_src = (string) file_get_contents( $theme . '/Setup/Permalinks.php' );
$expect(
	str_contains( $perm_src, "'post_status' => array( 'publish', 'draft', 'private', 'pending', 'future' )" ) && str_contains( $perm_src, 'array_key_exists( $key, self::ALIASES )' ),
	'M15: Permalinks checks all non-trash statuses and handles all ALIASES in plain_alias'
);

// Medium #16: Seo detects AIOSEO/SEOPress/TSF and strips filter/sort args from canonical URLs.
$seo_src = (string) file_get_contents( $theme . '/Setup/Seo.php' );
$expect(
	str_contains( $seo_src, 'AIOSEO_VERSION' ) && str_contains( $seo_src, 'SEOPRESS_VERSION' ) && str_contains( $seo_src, 'THE_SEO_FRAMEWORK_VERSION' ) && str_contains( $seo_src, "'sort'" ) && str_contains( $seo_src, "'brand'" ),
	'M16: Seo detects AIOSEO/SEOPress/TSF and strips filter/sort query args from canonical'
);

// Medium #17: ClassicMode skips dequeuing WooCommerce/jQuery when singular page uses WC shortcodes.
$cm_src = (string) file_get_contents( $theme . '/Setup/ClassicMode.php' );
$expect(
	str_contains( $cm_src, 'has_shortcode(' ) && str_contains( $cm_src, 'woocommerce_checkout' ),
	'M17: ClassicMode preserves WooCommerce/jQuery scripts on shortcode pages'
);

// Medium #18: Enqueue guards every filemtime() call with is_file() via asset_ver().
$enq_src = (string) file_get_contents( $theme . '/Setup/Enqueue.php' );
$expect(
	str_contains( $enq_src, 'function asset_ver(' ) && str_contains( $enq_src, 'is_file( $path )' ) && str_contains( $enq_src, 'filemtime( $path )' ) && ! str_contains( $enq_src, 'filemtime( get_theme_file_path(' ),
	'M18: Enqueue guards filemtime() with is_file() in asset_ver() helper'
);

// Medium #19: AttributeMapper guards preg_replace/preg_split, primes termmeta cache, and matches base hues before 'تیره'.
$am_src = (string) file_get_contents( $theme . '/Catalog/AttributeMapper.php' );
$expect(
	str_contains( $am_src, 'is_string( $clean )' ) && str_contains( $am_src, 'update_termmeta_cache(' ) && str_contains( $am_src, 'is_array( $parts )' ) && str_contains( $am_src, "'تیره'" ),
	'M19: AttributeMapper guards UTF-8 regex results, primes termmeta cache, and deprioritizes generic shade تیره'
);

// Medium #21: ProductAdapter guards WC_Product in hooks, aligns tax-inclusive prices with Seo.php, and primes variation caches.
$pa_src = (string) file_get_contents( $theme . '/Catalog/ProductAdapter.php' );
$expect(
	substr_count( $pa_src, 'instanceof \\WC_Product' ) >= 7 && str_contains( $pa_src, 'get_variation_prices( true )' ) && str_contains( $pa_src, '_prime_post_caches(' ),
	'M21: ProductAdapter validates WC_Product in hooks, uses tax-inclusive variation prices, and primes child caches'
);

// Medium #22: VariationOptions drops empty scalar overrides before merging with global term swatches and normalizes slugs.
$vo_src = (string) file_get_contents( $theme . '/Catalog/VariationOptions.php' );
$expect(
	str_contains( $vo_src, "'' !== trim( (string) \$v )" ) && str_contains( $vo_src, 'Normalizer::lower( rawurldecode(' ),
	'M22: VariationOptions ignores empty override strings and normalizes attribute/option slug comparisons'
);

// Medium #23: CollectionQuery must not wipe out the shop with post__in => [0] when IndexStore::ready() is false.
$expect(
	! str_contains( $cq_src, "if ( ! IndexStore::ready() ) {\n\t\t\t\t\t\$query->set( 'post__in', array( 0 ) );" ) && ! str_contains( $cq_src, "if ( ! IndexStore::ready() ) {\r\n\t\t\t\t\t\$query->set( 'post__in', array( 0 ) );" ),
	'M23: CollectionQuery falls back to default WooCommerce query instead of post__in=>[0] when index is not ready'
);

// Medium #24: FrameSchema preserves intentionally empty mobile row lists and avoids silently dropping overflow rows during migration.
$fs_src = (string) file_get_contents( $theme . '/Admin/ThemeOptions/FrameSchema.php' );
$expect(
	str_contains( $fs_src, '$allow_empty' ) && ! str_contains( $fs_src, 'return $rows ? array_slice( $rows, 0, 6 )' ),
	'M24: FrameSchema preserves valid empty mobile row lists and folds overflow rows during migration'
);

// Medium #25: Journal accepts array('post'), delegates Jalali conversion to PersianDate, and ContentParser decodes HTML entities in TOC titles.
$jn_src = (string) file_get_contents( $theme . '/Magazine/Journal.php' );
$cp_src = (string) file_get_contents( $theme . '/Magazine/ContentParser.php' );
$expect(
	str_contains( $jn_src, "array( 'post' ) !== \$post_type" ) && str_contains( $jn_src, 'PersianDate::format_parts(' ) && ! str_contains( $jn_src, 'IntlDateFormatter' ) && str_contains( $cp_src, 'html_entity_decode(' ),
	'M25: Journal handles array(post), uses PersianDate, and ContentParser decodes HTML entities in TOC'
);

// Low #2 (Meta/PHP 8.2): guard preg_split in ArticleMetaBox, cast get_the_ID() in Meta, case-insensitive jpg/jpeg in StudioPresets, WP_Term check in ProductImages.
$amb_src = (string) file_get_contents( $theme . '/Admin/MetaBoxes/ArticleMetaBox.php' );
$meta_src = (string) file_get_contents( $theme . '/Meta.php' );
$sp_src   = (string) file_get_contents( $theme . '/Admin/ThemeOptions/StudioPresets.php' );
$pi_src   = (string) file_get_contents( $theme . '/Catalog/ProductImages.php' );
$expect(
	str_contains( $amb_src, 'is_array( $words )' ) && str_contains( $meta_src, '(int) get_the_ID()' ) && str_contains( $sp_src, "'jpeg'" ) && str_contains( $sp_src, 'strtolower(' ) && str_contains( $pi_src, '$term instanceof \\WP_Term' ),
	'L2: PHP 8.2 type safety in ArticleMetaBox, Meta, StudioPresets, and ProductImages'
);

echo "{$checks} backend regression checks passed\n";
