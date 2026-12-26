<?php
/** Test GitHub Releases inline theme updater and settings inside WordPress without modifying the live site. */
use JaamStore\Setup\ThemeUpdater;

if ( ! defined( 'ABSPATH' ) ) {
	throw new RuntimeException( 'Run via wp eval-file' );
}
require_once ABSPATH . 'wp-admin/includes/file.php';
require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';

$checks = 0;
$expect = static function ( bool $condition, string $label ) use ( &$checks ): void {
	if ( ! $condition ) {
		throw new RuntimeException( 'FAIL: ' . $label );
	}
	$checks++;
};

$saved_transient = get_site_transient( 'jaam_theme_release_v1' );
$saved_options   = get_site_option( ThemeUpdater::OPTIONS_KEY, null );
$saved_updates   = get_site_transient( 'update_themes' );
$mock_response   = null;
$mock_checksum   = null;
$mock_redirects  = array();
$seen_headers    = array();
$filter          = static function ( $pre, $args, $url ) use ( &$mock_response, &$mock_checksum, &$mock_redirects, &$seen_headers ) {
	$seen_headers[ $url ] = $args['headers'] ?? array();
	if ( isset( $mock_redirects[ $url ] ) ) {
		return $mock_redirects[ $url ];
	}
	if ( str_contains( $url, 'api.github.com/repos/diswebir/jaamstore-theme-2027/releases' ) ) {
		return $mock_response;
	}
	if ( str_ends_with( $url, '.sha256' ) ) {
		return $mock_checksum;
	}
	return $pre;
};
add_filter( 'pre_http_request', $filter, 10, 3 );

try {
	$release_json = static function ( string $tag, string $zip_url, string $sha_url = '', bool $draft = false, bool $prerelease = false ): array {
		$version = ltrim( $tag, 'v' );
		$assets  = array(
			array(
				'name'                 => 'jaamstore-' . $version . '.zip',
				'browser_download_url' => $zip_url,
			),
		);
		if ( '' !== $sha_url ) {
			$assets[] = array(
				'name'                 => 'jaamstore-' . $version . '.zip.sha256',
				'browser_download_url' => $sha_url,
			);
		}
		return array(
			'tag_name'   => $tag,
			'html_url'   => 'https://github.com/diswebir/jaamstore-theme-2027/releases/tag/' . $tag,
			'draft'      => $draft,
			'prerelease' => $prerelease,
			'assets'     => $assets,
		);
	};
	$http_ok = static fn( array $body ): array => array(
		'response' => array(
			'code'    => 200,
			'message' => 'OK',
		),
		'body'     => (string) wp_json_encode( $body ),
	);

	// 1. SemVer 2.0.0 comparator (including prerelease edge cases where PHP version_compare fails).
	$expect( ThemeUpdater::compare_semver( '1.3.0-preview.1', '1.3.0' ) < 0, 'SemVer preview < stable' );
	$expect( ThemeUpdater::compare_semver( '1.3.0-0', '1.3.0' ) < 0, 'SemVer -0 < stable' );
	$expect( ThemeUpdater::compare_semver( '1.3.0-alpha.10', '1.3.0-alpha.2' ) > 0, 'SemVer numeric prerelease order' );
	$expect( ThemeUpdater::compare_semver( '1.3.0-alpha.1', '1.3.0-alpha.beta' ) < 0, 'SemVer numeric < alphanumeric' );
	$expect( ThemeUpdater::compare_semver( '1.3.0-rc.1', '1.2.0' ) > 0, 'SemVer rc > older stable' );
	$expect( 0 === ThemeUpdater::compare_semver( '1.2.0', '1.2.0' ), 'SemVer equality' );

	// 2. Newer stable release injects into transient->response.
	update_site_option(
		ThemeUpdater::OPTIONS_KEY,
		array(
			'enabled'       => true,
			'channel'       => 'stable',
			'interval'      => 6,
			'verify_sha256' => true,
		)
	);
	ThemeUpdater::clear_cache();
	$mock_response = $http_ok(
		$release_json(
			'v9.9.9',
			'https://github.com/diswebir/jaamstore-theme-2027/releases/download/v9.9.9/jaamstore-9.9.9.zip',
			'https://github.com/diswebir/jaamstore-theme-2027/releases/download/v9.9.9/jaamstore-9.9.9.zip.sha256'
		)
	);
	$t = ThemeUpdater::inject_update( (object) array( 'checked' => array( 'jaamstore' => '1.2.0' ) ) );
	$expect( isset( $t->response['jaamstore'] ) && '9.9.9' === $t->response['jaamstore']['new_version'], 'newer release populates response' );
	$expect( ! isset( $t->no_update['jaamstore'] ), 'newer release clears no_update' );

	// 3. Same or older release moves to no_update (enables WP auto-update toggle).
	ThemeUpdater::clear_cache();
	$mock_response = $http_ok(
		$release_json( 'v1.2.0', 'https://github.com/diswebir/jaamstore-theme-2027/releases/download/v1.2.0/jaamstore-1.2.0.zip' )
	);
	$t = ThemeUpdater::inject_update( (object) array( 'checked' => array( 'jaamstore' => '1.2.0' ) ) );
	$expect( ! isset( $t->response['jaamstore'] ) && isset( $t->no_update['jaamstore'] ), 'current release populates no_update' );

	// 4. Reject prerelease on stable channel, drafts, HTTP URLs, and non-GitHub hosts.
	foreach ( array(
		'prerelease' => $http_ok( $release_json( 'v9.9.9', 'https://github.com/diswebir/jaamstore-theme-2027/releases/download/v9.9.9/jaamstore-9.9.9.zip', '', false, true ) ),
		'draft'      => $http_ok( $release_json( 'v9.9.9', 'https://github.com/diswebir/jaamstore-theme-2027/releases/download/v9.9.9/jaamstore-9.9.9.zip', '', true, false ) ),
		'http_url'   => $http_ok( $release_json( 'v9.9.9', 'http://github.com/diswebir/jaamstore-theme-2027/releases/download/v9.9.9/jaamstore-9.9.9.zip' ) ),
		'evil_host'  => $http_ok( $release_json( 'v9.9.9', 'https://evil.example/jaamstore-9.9.9.zip' ) ),
	) as $label => $bad ) {
		ThemeUpdater::clear_cache();
		$mock_response = $bad;
		$expect( null === ThemeUpdater::latest(), 'reject ' . $label );
	}

	// 5. Reject unsafe redirects to non-GitHub hosts.
	ThemeUpdater::clear_cache();
	$evil_redirect = 'https://api.github.com/repos/diswebir/jaamstore-theme-2027/releases/latest';
	$mock_redirects[ $evil_redirect ] = array(
		'response' => array(
			'code'    => 302,
			'message' => 'Found',
		),
		'headers'  => array( 'location' => 'https://evil.example/payload.json' ),
		'body'     => '',
	);
	$expect( null === ThemeUpdater::latest(), 'reject redirect to non-GitHub host' );
	$mock_redirects = array();

	// 6. Prerelease channel picks highest non-draft SemVer release (including rc).
	update_site_option(
		ThemeUpdater::OPTIONS_KEY,
		array(
			'enabled'       => true,
			'channel'       => 'prerelease',
			'interval'      => 12,
			'verify_sha256' => true,
		)
	);
	ThemeUpdater::clear_cache();
	$mock_response = $http_ok(
		array(
			$release_json( 'v1.2.0', 'https://github.com/diswebir/jaamstore-theme-2027/releases/download/v1.2.0/jaamstore-1.2.0.zip' ),
			$release_json( 'v1.3.0-preview.1', 'https://github.com/diswebir/jaamstore-theme-2027/releases/download/v1.3.0-preview.1/jaamstore-1.3.0-preview.1.zip', '', false, true ),
			$release_json( 'v1.3.0-rc.1', 'https://github.com/diswebir/jaamstore-theme-2027/releases/download/v1.3.0-rc.1/jaamstore-1.3.0-rc.1.zip', '', false, true ),
			$release_json( 'v2.0.0', 'https://github.com/diswebir/jaamstore-theme-2027/releases/download/v2.0.0/jaamstore-2.0.0.zip', '', true, false ),
		)
	);
	$pre = ThemeUpdater::latest();
	$expect( is_array( $pre ) && '1.3.0-rc.1' === $pre['version'] && true === $pre['prerelease'], 'prerelease channel picks highest non-draft release' );

	// 7. Disabled setting clears BOTH response and no_update.
	update_site_option(
		ThemeUpdater::OPTIONS_KEY,
		array(
			'enabled'       => false,
			'channel'       => 'stable',
			'interval'      => 6,
			'verify_sha256' => true,
		)
	);
	$t = ThemeUpdater::inject_update(
		(object) array(
			'checked'   => array( 'jaamstore' => '1.2.0' ),
			'response'  => array( 'jaamstore' => array( 'new_version' => '9.9.9' ) ),
			'no_update' => array( 'jaamstore' => array( 'new_version' => '1.2.0' ) ),
		)
	);
	$expect( ! isset( $t->response['jaamstore'] ) && ! isset( $t->no_update['jaamstore'] ), 'disabled updater clears response and no_update' );

	// 8. Negative caching on API failure (500).
	update_site_option(
		ThemeUpdater::OPTIONS_KEY,
		array(
			'enabled'       => true,
			'channel'       => 'stable',
			'interval'      => 6,
			'verify_sha256' => true,
		)
	);
	ThemeUpdater::clear_cache();
	$mock_response = array(
		'response' => array(
			'code'    => 500,
			'message' => 'Error',
		),
		'body'     => '',
	);
	$expect( null === ThemeUpdater::latest(), 'HTTP 500 returns null' );
	$neg = get_site_transient( 'jaam_theme_release_v1' );
	$expect( is_array( $neg ) && 'error' === ( $neg['status'] ?? '' ) && is_int( $neg['checked_at'] ?? null ), 'HTTP 500 stores negative cache with timestamp' );

	// 9. Fail-closed verification when API unavailable, URL disallowed, URL stale, SHA missing, or SHA mismatch.
	$pkg_url     = 'https://github.com/diswebir/jaamstore-theme-2027/releases/download/v9.9.9/jaamstore-9.9.9.zip';
	$old_pkg_url = 'https://github.com/diswebir/jaamstore-theme-2027/releases/download/v9.9.8/jaamstore-9.9.8.zip';
	$sha_url     = 'https://github.com/diswebir/jaamstore-theme-2027/releases/download/v9.9.9/jaamstore-9.9.9.zip.sha256';
	$upgrader    = new WP_Upgrader();
	$res_evil    = ThemeUpdater::verify_download( false, 'https://evil.example/jaamstore-9.9.9.zip', $upgrader, array( 'theme' => 'jaamstore' ) );
	$expect( is_wp_error( $res_evil ) && 'jaam_disallowed_package' === $res_evil->get_error_code(), 'disallowed package host blocked' );

	$res_unavail = ThemeUpdater::verify_download( false, $pkg_url, $upgrader, array( 'theme' => 'jaamstore' ) );
	$expect( is_wp_error( $res_unavail ) && 'jaam_release_unavailable' === $res_unavail->get_error_code(), 'fail-closed when GitHub API unavailable' );

	$zip_payload = 'fake-zip-payload-for-sha-test';
	$good_sha    = hash( 'sha256', $zip_payload );
	$bad_sha     = str_repeat( '0', 64 );
	$dl_filter   = static function ( $pre, $args, $url ) use ( $pkg_url, $zip_payload ) {
		if ( $url === $pkg_url && ! empty( $args['filename'] ) ) {
			file_put_contents( $args['filename'], $zip_payload );
			return array(
				'response' => array(
					'code'    => 200,
					'message' => 'OK',
				),
				'body'     => '',
				'filename' => $args['filename'],
			);
		}
		return $pre;
	};
	add_filter( 'pre_http_request', $dl_filter, 20, 3 );
	ThemeUpdater::clear_cache();
	$mock_response = $http_ok( $release_json( 'v9.9.9', $pkg_url, $sha_url ) );
	$res_stale     = ThemeUpdater::verify_download( false, $old_pkg_url, $upgrader, array( 'theme' => 'jaamstore' ) );
	$expect( is_wp_error( $res_stale ) && 'jaam_stale_package' === $res_stale->get_error_code(), 'stale package URL rejected when enforced' );

	$mock_checksum = array(
		'response' => array(
			'code'    => 200,
			'message' => 'OK',
		),
		'body'     => $good_sha . "  jaamstore-9.9.9.zip\n",
	);
	$res_ok = ThemeUpdater::verify_download( false, $pkg_url, $upgrader, array( 'theme' => 'jaamstore' ) );
	$expect( is_string( $res_ok ) && is_file( $res_ok ), 'matching SHA-256 returns downloaded file' );
	if ( is_string( $res_ok ) ) {
		wp_delete_file( $res_ok );
	}
	$mock_checksum['body'] = $bad_sha . "  jaamstore-9.9.9.zip\n";
	$res_bad = ThemeUpdater::verify_download( false, $pkg_url, $upgrader, array( 'theme' => 'jaamstore' ) );
	$expect( is_wp_error( $res_bad ) && 'jaam_checksum_mismatch' === $res_bad->get_error_code(), 'mismatched SHA-256 blocked with WP_Error' );

	ThemeUpdater::clear_cache();
	$mock_response = $http_ok( $release_json( 'v9.9.9', $pkg_url ) );
	$res_missing   = ThemeUpdater::verify_download( false, $pkg_url, $upgrader, array( 'theme' => 'jaamstore' ) );
	$expect( is_wp_error( $res_missing ) && 'jaam_checksum_missing' === $res_missing->get_error_code(), 'missing SHA-256 blocked when enforced' );

	update_site_option(
		ThemeUpdater::OPTIONS_KEY,
		array(
			'enabled'       => true,
			'channel'       => 'stable',
			'interval'      => 6,
			'verify_sha256' => false,
		)
	);
	$res_skip = ThemeUpdater::verify_download( false, $pkg_url, $upgrader, array( 'theme' => 'jaamstore' ) );
	$expect( is_string( $res_skip ) && is_file( $res_skip ), 'missing SHA-256 allowed when verification disabled' );
	if ( is_string( $res_skip ) ) {
		wp_delete_file( $res_skip );
	}
	remove_filter( 'pre_http_request', $dl_filter, 20 );

	// 10. after_upgrade() clears cache for BOTH single-theme and bulk upgrades.
	set_site_transient( 'jaam_theme_release_v1', array( 'status' => 'error', 'checked_at' => time() ), HOUR_IN_SECONDS );
	ThemeUpdater::after_upgrade( $upgrader, array( 'type' => 'theme', 'theme' => 'jaamstore' ) );
	$expect( false === get_site_transient( 'jaam_theme_release_v1' ), 'after_upgrade clears cache on single theme upgrade' );
	set_site_transient( 'jaam_theme_release_v1', array( 'status' => 'error', 'checked_at' => time() ), HOUR_IN_SECONDS );
	ThemeUpdater::after_upgrade( $upgrader, array( 'type' => 'theme', 'themes' => array( 'jaamstore' ) ) );
	$expect( false === get_site_transient( 'jaam_theme_release_v1' ), 'after_upgrade clears cache on bulk theme upgrade' );

	// 11. normalize_source accepts jaamstore/ and rejects wrong theme folder.
	$src_ok = ThemeUpdater::normalize_source( '/tmp/jaamstore/', '/tmp/', $upgrader, array( 'theme' => 'jaamstore' ) );
	$expect( '/tmp/jaamstore/' === $src_ok, 'normalize_source preserves jaamstore/' );
	$tmp_root = wp_tempnam( 'jaam-src' );
	wp_delete_file( $tmp_root );
	wp_mkdir_p( $tmp_root . '/wrong-theme' );
	file_put_contents( $tmp_root . '/wrong-theme/style.css', "/*\nTheme Name: Wrong\nText Domain: other\n*/\n" );
	$src_bad = ThemeUpdater::normalize_source( $tmp_root . '/wrong-theme/', $tmp_root . '/', $upgrader, array( 'theme' => 'jaamstore' ) );
	$expect( is_wp_error( $src_bad ) && 'jaam_invalid_package' === $src_bad->get_error_code(), 'normalize_source rejects wrong text domain' );
	wp_delete_file( $tmp_root . '/wrong-theme/style.css' );
	rmdir( $tmp_root . '/wrong-theme' );
	rmdir( $tmp_root );

	// 12. settings_panel() renders form controls without errors.
	ob_start();
	ThemeUpdater::settings_panel( true );
	$panel_html = (string) ob_get_clean();
	$expect( str_contains( $panel_html, 'name="action" value="jaam_updater_save"' ) && str_contains( $panel_html, 'name="check_now" value="1"' ), 'settings panel renders form and check-now action' );

	// 13. Live read-only check against GitHub Releases (if reachable).
	update_site_option(
		ThemeUpdater::OPTIONS_KEY,
		array(
			'enabled'       => true,
			'channel'       => 'stable',
			'interval'      => 6,
			'verify_sha256' => true,
		)
	);
	remove_filter( 'pre_http_request', $filter, 10 );
	ThemeUpdater::clear_cache();
	$live = ThemeUpdater::latest( true );
	if ( is_array( $live ) ) {
		echo "LIVE GitHub release detected: v{$live['version']} ({$live['package']})\n";
		$expect( '' !== $live['checksum'], 'live release exposes SHA-256 asset' );
	} else {
		echo "LIVE GitHub release unreachable (skipped network assertion)\n";
	}
	echo "{$checks} theme updater checks passed\n";
} finally {
	remove_filter( 'pre_http_request', $filter, 10 );
	if ( false === $saved_transient ) {
		delete_site_transient( 'jaam_theme_release_v1' );
	} else {
		set_site_transient( 'jaam_theme_release_v1', $saved_transient, HOUR_IN_SECONDS );
	}
	if ( null === $saved_options || false === $saved_options ) {
		delete_site_option( ThemeUpdater::OPTIONS_KEY );
	} else {
		update_site_option( ThemeUpdater::OPTIONS_KEY, $saved_options );
	}
	if ( false === $saved_updates ) {
		delete_site_transient( 'update_themes' );
	} else {
		set_site_transient( 'update_themes', $saved_updates );
	}
}
