<?php
/**
 * Server-side wiring of the uploaded-SVG canon (JS-P1-T32; plan 01/03
 * §4.1/§4.6; fix round 1 merchant D5 / security S-1, fix round 2
 * security S2-1/S2-2/S2-9/S2-10, merchant R2).
 *
 * SvgSanitizer::authorize() is the pure decision; this class is the
 * WordPress enforcement around it:
 *
 * - SVG is never a general upload type: upload_mimes strips svg/svgz
 *   (any key casing/whitespace, any SVG mime value, even if another
 *   plugin added them), and the upload/sideload prefilters +
 *   wp_check_filetype_and_ext reject SVG by name/type for EVERY role,
 *   admin included. Mime comparison is normalised everywhere: the
 *   parameter part (`; charset=...`) is cut, case/whitespace folded,
 *   and `image/svg` counts as SVG, so a parameterised or alias mime
 *   cannot slip a renamed file past one hook while another sees it.
 * - Selecting an existing SVG attachment is gated the same way:
 *   authorize_selection() for callers, and add/update post+term
 *   metadata guards (including the *_by_mid variants, whose argument
 *   order differs) so a direct request setting a product thumbnail/
 *   gallery or category thumbnail to an SVG attachment is refused on
 *   every meta-write path, not only update_*. Meta values are scanned
 *   recursively: scalar id, comma list and nested arrays alike.
 * - The one allowed path is the panel logo field calling
 *   handle_logo_upload() directly (never wp_handle_upload / the media
 *   frame): capability gate first (derived from the logged-in user
 *   when one exists, never trusted from the caller alone), then
 *   sanitize, then atomic write to a `.svg` target. The sanitize+store
 *   step is private; there is no public "write this SVG anywhere"
 *   API. Errors return Persian catalog text (ErrorMessages), never
 *   codes.
 * - Customizer parallel path is closed (merchant D5): the panel logo
 *   field is the single logo source. customize_register runs at
 *   priority 999, after WP_Customize_Manager::register_controls()
 *   (priority 10, added by the manager constructor after
 *   plugins_loaded), so remove_control/remove_setting('custom_logo')
 *   actually removes the registered control instead of running before
 *   it exists (S2-2). The removal only runs while the jaamstore theme
 *   (or a child of it) is active: the deny gate registers before the
 *   core guards and must not reach into a foreign theme's Customizer
 *   on a degraded/multisite install (fix round 3, architect #2). The
 *   deny hooks themselves (upload/meta/option) stay registered in
 *   every degrade state — that exception is deliberate and documented
 *   in jaamstore-core.php.
 * - Meta identity is judged the way the database and downstream code
 *   see it, not as the literal request string (fix round 3, S3-1):
 *   meta keys are case/whitespace-normalised before the guard (the
 *   utf8mb4_unicode_520_ci collation matched `_Thumbnail_ID` and
 *   `'_thumbnail_id '` to the existing row live), values on image
 *   keys must be pure int/digit-string ids (`'40abc'` was cast to 40
 *   downstream), and attachment identity is verified from the
 *   attachment file itself, never from stored/caller mime alone (a
 *   fake `image/png` or empty mime on a `.svg` file landed live).
 *   Unknown identity on an image key fails closed.
 * - Option/theme_mod identity (S3-2): site_icon/site_logo options and
 *   custom_logo/header_image theme mods cannot receive an SVG
 *   attachment either; the panel logo field stays the single source.
 * - Fix round 4 (WP-woo #1, security S4-1/S4-2/S4-6): there is NO
 *   `pre_add_option` filter in WordPress 7.2 (verified in
 *   wp-includes/option.php) — the round-3 guard on it was dead and
 *   add_option('site_icon', $svg) stored live. The add path is now
 *   guarded on the hooks WP actually fires: sanitize_option_{$name}
 *   (exact names; the value is made safe before any insert),
 *   the generic `add_option` action (every spelling, including
 *   collation variants like síte_icon that no exact-name filter
 *   sees; schedules an earliest-priority rollback on
 *   add_option_{$name}, the first post-insert hook) and
 *   `added_option` as a second line. Option names are normalised
 *   with the same collation folding as meta keys. Attachment
 *   identity on disk is fail-closed: raster requires raster magic
 *   bytes, gzip/unknown markup is never raster, and the whole file
 *   (size-capped) is scanned for an <svg> root in UTF-8/16/32.
 *   User/comment meta get the same image-key matrix as post/term.
 *
 * Registration: core bootstrap calls register() at plugins_loaded
 * BEFORE its multisite/version/Woo/theme guards, and only the deny
 * hooks below are registered there — no domain service, no HPOS
 * declaration, no version constant. A degraded core therefore still
 * defends against another plugin enabling SVG uploads (S2-9), while
 * the guard order for everything else is unchanged; the post-guard
 * path does not register it a second time. The
 * deny path is PHP 7.4-safe (no str_* helpers) because the version
 * guard is one of the degrade reasons.
 */

declare(strict_types=1);

namespace JaamStoreCore\Media;

use JaamStoreCore\Support\ErrorMessages;

final class SvgUploadGate
{
	public const CONTEXT_LOGO    = 'logo-field';
	public const CONTEXT_MEDIA   = 'media-library';
	public const CONTEXT_PRODUCT = 'product-image';

	/** Capabilities consulted for the logo-field decision. */
	private const CAPS = [
		'manage_options', 'jaam_upload_logo_svg',
		'jaam_manage_storefront', 'upload_files',
	];

	/**
	 * Blocked adds seen by sanitize_option_{$name}, awaiting the
	 * add_option action of the same request (fix round 4): the
	 * sanitized value is already safe, so the action needs this
	 * marker to schedule the rollback that removes the safe-value
	 * row add_option() is about to insert.
	 *
	 * @var array<string, int> normalised option name => count
	 */
	private static array $pending_blocked_adds = [];

	/** Mime spellings that all mean "this is an SVG" (S2-1). */
	private const SVG_MIMES = [
		'image/svg+xml', 'image/svg', 'image/x-svg',
		'image/svg+xml-compressed',
	];

	public static function register(): void
	{
		// Late priority: strip SVG even if another plugin enabled it.
		add_filter('upload_mimes', [self::class, 'strip_svg_mimes'], 999);
		add_filter('wp_handle_upload_prefilter', [self::class, 'reject_svg_upload']);
		add_filter('wp_handle_sideload_prefilter', [self::class, 'reject_svg_upload']);
		add_filter('wp_check_filetype_and_ext', [self::class, 'reject_svg_filetype'], 10, 4);
		// Every meta-write path (S2-1): add_* (fresh key via
		// add_post_meta bypassed the update-only guard), update_* and
		// the *_by_mid variants (meta_id, value, key order).
		add_filter('add_post_metadata', [self::class, 'guard_post_image_meta'], 10, 5);
		add_filter('update_post_metadata', [self::class, 'guard_post_image_meta'], 10, 5);
		add_filter('add_term_metadata', [self::class, 'guard_term_image_meta'], 10, 5);
		add_filter('update_term_metadata', [self::class, 'guard_term_image_meta'], 10, 5);
		add_filter('update_post_metadata_by_mid', [self::class, 'guard_post_image_meta_by_mid'], 10, 4);
		add_filter('update_term_metadata_by_mid', [self::class, 'guard_term_image_meta_by_mid'], 10, 4);
		// User/comment meta: same image-key matrix (S4-6). An avatar/
		// thumbnail-like key on those tables was a parallel SVG path
		// (update_user_meta('thumbnail_id', $svg) stored live).
		add_filter('add_user_metadata', [self::class, 'guard_user_image_meta'], 10, 5);
		add_filter('update_user_metadata', [self::class, 'guard_user_image_meta'], 10, 5);
		add_filter('add_comment_metadata', [self::class, 'guard_comment_image_meta'], 10, 5);
		add_filter('update_comment_metadata', [self::class, 'guard_comment_image_meta'], 10, 5);
		add_filter('update_user_metadata_by_mid', [self::class, 'guard_user_image_meta_by_mid'], 10, 4);
		add_filter('update_comment_metadata_by_mid', [self::class, 'guard_comment_image_meta_by_mid'], 10, 4);
		// Option/theme_mod identity (S3-2, mechanism corrected in fix
		// round 4): direct update_option / add_option / set_theme_mod
		// must not become a parallel SVG logo/icon path. WordPress
		// 7.2 has NO pre_add_option filter; add_option() fires
		// sanitize_option_{$option} (via sanitize_option()), then the
		// add_option action before the insert, then
		// add_option_{$option} and added_option after it.
		// pre_update_option (generic) covers every spelling on the
		// update path; sanitize_option_* makes the exact-name add
		// value safe pre-insert; the add_option action covers
		// collation spellings (síte_icon) no exact filter can see.
		add_filter('pre_update_option', [self::class, 'guard_image_option'], 999, 3);
		foreach (['site_icon', 'site_logo', 'custom_logo',
			'header_image', 'header_image_data'] as $image_option) {
			add_filter('sanitize_option_' . $image_option,
				[self::class, 'guard_image_option_sanitize'], 999, 3);
			// Read-side defence: a pre-existing SVG row (however it
			// landed) is hidden on get_option() of the exact name.
			add_filter('option_' . $image_option,
				[self::class, 'guard_image_option_read'], 999, 2);
		}
		add_action('add_option', [self::class, 'guard_image_option_add'], 999, 2);
		add_action('added_option', [self::class, 'guard_image_option_added'], -9999, 2);
		add_filter('theme_mod_custom_logo', [self::class, 'guard_custom_logo_mod'], 999);
		add_filter('theme_mod_header_image', [self::class, 'guard_header_image_mod'], 999);
		add_filter('theme_mod_header_image_data', [self::class, 'guard_header_image_data_mod'], 999);
		// Priority 999: after register_controls() (10) has created the
		// custom_logo control/setting, or the removal is a no-op (S2-2).
		add_action('customize_register', [self::class, 'close_customizer_logo'], 999);
	}

	// --- deny hooks: every non-logo-field path, both roles -------------

	/**
	 * Strip SVG from the allowed-mime map however it was added: key
	 * casing/whitespace (`'SVG'`, `' svg '`) and any SVG mime value
	 * under an innocent key both go (S2-1).
	 *
	 * @param array<string, string> $mimes
	 * @return array<string, string>
	 */
	public static function strip_svg_mimes(array $mimes): array
	{
		foreach (array_keys($mimes) as $key) {
			// Pipe keys (`svg|png` => image/png) are one entry covering
			// several extensions in WP's mime map: if ANY part is
			// svg/svgz the whole entry goes, or wp_check_filetype()
			// resolves x.svg through the surviving pipe (S3-2).
			$parts = explode('|', (string) $key);
			$is_svg_key = false;
			foreach ($parts as $part) {
				$normalised = strtolower(trim($part, " \t\n\r\0\x0B."));
				if (in_array($normalised, ['svg', 'svgz'], true)) {
					$is_svg_key = true;
					break;
				}
			}
			if ($is_svg_key
				|| self::is_svg_mime(is_string($mimes[$key]) ? $mimes[$key] : '')) {
				unset($mimes[$key]);
			}
		}
		return $mimes;
	}

	/**
	 * Upload/sideload prefilter: an SVG reaching the generic WordPress
	 * upload handler is by definition not the logo field (that path
	 * calls handle_logo_upload() directly), so it is always refused.
	 *
	 * @param array<string, mixed> $file $_FILES-shaped entry.
	 * @return array<string, mixed>
	 */
	public static function reject_svg_upload(array $file): array
	{
		if (self::looks_like_svg(
			is_string($file['name'] ?? null) ? $file['name'] : '',
			is_string($file['type'] ?? null) ? $file['type'] : ''
		)) {
			$file['error'] = ErrorMessages::message('svg_forbidden_context');
		}
		return $file;
	}

	/**
	 * @param array{ext?: mixed, type?: mixed, proper_filename?: mixed} $data
	 * @param mixed $file
	 * @param mixed $filename
	 * @param mixed $mimes
	 * @return array{ext: mixed, type: mixed, proper_filename: mixed}
	 */
	public static function reject_svg_filetype(array $data, $file = null, $filename = null, $mimes = null): array
	{
		$ext  = is_string($data['ext'] ?? null)
			? strtolower(trim($data['ext'], " \t\n\r\0\x0B.")) : '';
		$type = is_string($data['type'] ?? null) ? $data['type'] : '';
		if (in_array($ext, ['svg', 'svgz'], true) || self::is_svg_mime($type)
			|| (is_string($filename) && self::looks_like_svg($filename, ''))) {
			$data['ext']  = false;
			$data['type'] = false;
		}
		return $data;
	}

	/**
	 * Direct-request guard for add/update post meta: setting a
	 * thumbnail or gallery to an SVG attachment is refused (returning
	 * non-null short-circuits the meta write). The value is scanned
	 * recursively — scalar, comma list, nested array (S2-1).
	 * Non-image meta and raster images pass through.
	 *
	 * @param mixed $check
	 * @param mixed $object_id
	 * @param mixed $meta_key
	 * @param mixed $meta_value
	 * @param mixed $prev_value
	 * @return mixed
	 */
	/** Image-bearing meta keys guarded on every meta table (S4-6). */
	private const IMAGE_META_KEYS = [
		'_thumbnail_id', 'thumbnail_id', '_product_image_gallery',
		'avatar_id', '_avatar_id',
	];

	public static function guard_post_image_meta($check, $object_id = null, $meta_key = null, $meta_value = null, $prev_value = null)
	{
		return self::guard_image_meta($check, $meta_key, $meta_value);
	}

	/**
	 * One image-key matrix for post/term/user/comment meta (S4-6):
	 * add_* and update_* share this; *_by_mid resolves the row key
	 * first. Returning false short-circuits the meta write.
	 *
	 * @param mixed $check
	 * @param mixed $meta_key
	 * @param mixed $meta_value
	 * @return mixed
	 */
	private static function guard_image_meta($check, $meta_key, $meta_value)
	{
		if (null !== $check || !is_string($meta_key)) {
			return $check;
		}
		if (in_array(self::normalize_meta_key($meta_key),
				self::IMAGE_META_KEYS, true)
			&& self::value_blocks_image_meta($meta_value)) {
			return false;
		}
		return $check;
	}

	/**
	 * User meta (S4-6): avatar/thumbnail-like keys, add + update.
	 *
	 * @param mixed $check
	 * @param mixed $object_id
	 * @param mixed $meta_key
	 * @param mixed $meta_value
	 * @param mixed $prev_value
	 * @return mixed
	 */
	public static function guard_user_image_meta($check, $object_id = null, $meta_key = null, $meta_value = null, $prev_value = null)
	{
		return self::guard_image_meta($check, $meta_key, $meta_value);
	}

	/**
	 * Comment meta (S4-6): same matrix, add + update.
	 *
	 * @param mixed $check
	 * @param mixed $object_id
	 * @param mixed $meta_key
	 * @param mixed $meta_value
	 * @param mixed $prev_value
	 * @return mixed
	 */
	public static function guard_comment_image_meta($check, $object_id = null, $meta_key = null, $meta_value = null, $prev_value = null)
	{
		return self::guard_image_meta($check, $meta_key, $meta_value);
	}

	/**
	 * Meta-key identity as the database sees it (S3-1): the
	 * utf8mb4_unicode_520_ci collation is case-insensitive and ignores
	 * trailing spaces, so `_Thumbnail_ID` / `'_thumbnail_id '` update
	 * the existing `_thumbnail_id` row. Normalise before judging, in
	 * every guard including by_mid rename targets.
	 */
	private static function normalize_meta_key(string $meta_key): string
	{
		$key = trim($meta_key, " \t\n\r\0\x0B");
		// The _ci collation is also accent/width-insensitive, so fold
		// accented/fullwidth spellings to ASCII before judging.
		if (function_exists('iconv')) {
			$folded = iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $key);
			if (is_string($folded) && '' !== $folded) {
				$key = $folded;
			}
		}
		return (string) preg_replace('/[^a-z0-9_]/', '', strtolower($key));
	}

	/**
	 * Category thumbnail (WooCommerce term meta), add + update.
	 *
	 * @param mixed $check
	 * @param mixed $object_id
	 * @param mixed $meta_key
	 * @param mixed $meta_value
	 * @param mixed $prev_value
	 * @return mixed
	 */
	public static function guard_term_image_meta($check, $object_id = null, $meta_key = null, $meta_value = null, $prev_value = null)
	{
		return self::guard_image_meta($check, $meta_key, $meta_value);
	}

	/**
	 * update_post_metadata_by_mid: WP passes ($check, $meta_id,
	 * $meta_value, $meta_key) — key last, unlike update_* (S2-1).
	 *
	 * @param mixed $check
	 * @param mixed $meta_id
	 * @param mixed $meta_value
	 * @param mixed $meta_key
	 * @return mixed
	 */
	public static function guard_post_image_meta_by_mid($check, $meta_id = null, $meta_value = null, $meta_key = null)
	{
		return self::guard_post_image_meta(
			$check,
			null,
			self::resolve_by_mid_key('post', $meta_id, $meta_key),
			$meta_value,
			null
		);
	}

	/**
	 * The normal by_mid call omits $meta_key (WP default false = keep
	 * the row's original key), so the guard must resolve that original
	 * key from the meta row or the image-key check never fires
	 * (live bypass found in fix-round-2 integration). An explicit
	 * string key is the rename target and is judged as-is. When the
	 * row cannot be resolved WP itself will fail the update, so the
	 * value passes through untouched.
	 *
	 * @param mixed $meta_id
	 * @param mixed $meta_key
	 */
	private static function resolve_by_mid_key(string $meta_type, $meta_id, $meta_key): ?string
	{
		if (is_string($meta_key)) {
			return $meta_key;
		}
		if (is_numeric($meta_id) && function_exists('get_metadata_by_mid')) {
			$row = get_metadata_by_mid($meta_type, (int) $meta_id);
			if (is_object($row) && isset($row->meta_key) && is_string($row->meta_key)) {
				return $row->meta_key;
			}
		}
		return null;
	}

	/**
	 * update_term_metadata_by_mid: same by_mid argument order.
	 *
	 * @param mixed $check
	 * @param mixed $meta_id
	 * @param mixed $meta_value
	 * @param mixed $meta_key
	 * @return mixed
	 */
	public static function guard_term_image_meta_by_mid($check, $meta_id = null, $meta_value = null, $meta_key = null)
	{
		return self::guard_term_image_meta(
			$check,
			null,
			self::resolve_by_mid_key('term', $meta_id, $meta_key),
			$meta_value,
			null
		);
	}

	/**
	 * update_user_metadata_by_mid: same by_mid argument order (S4-6).
	 *
	 * @param mixed $check
	 * @param mixed $meta_id
	 * @param mixed $meta_value
	 * @param mixed $meta_key
	 * @return mixed
	 */
	public static function guard_user_image_meta_by_mid($check, $meta_id = null, $meta_value = null, $meta_key = null)
	{
		return self::guard_image_meta(
			$check,
			self::resolve_by_mid_key('user', $meta_id, $meta_key),
			$meta_value
		);
	}

	/**
	 * update_comment_metadata_by_mid: same by_mid order (S4-6).
	 *
	 * @param mixed $check
	 * @param mixed $meta_id
	 * @param mixed $meta_value
	 * @param mixed $meta_key
	 * @return mixed
	 */
	public static function guard_comment_image_meta_by_mid($check, $meta_id = null, $meta_value = null, $meta_key = null)
	{
		return self::guard_image_meta(
			$check,
			self::resolve_by_mid_key('comment', $meta_id, $meta_key),
			$meta_value
		);
	}

	/**
	 * Option-name identity as the database sees it (S4-1): the
	 * option_name column carries the same utf8mb4_unicode_520_ci
	 * collation as meta_key, so update_option('síte_icon', $svg)
	 * wrote the site_icon row live while the guard compared the
	 * literal string. Same folding as meta keys: trim, iconv
	 * transliteration (accents/fullwidth), drop everything that is
	 * not [a-z0-9_]. 'síte_icon', 'ｓite_icon', "site_icon\u{00A0}",
	 * combining-acute and ZWJ spellings all fold to 'site_icon';
	 * 'theme_mods_jaamstoré' folds to a theme_mods_* name.
	 */
	private static function normalize_option_name(string $option): string
	{
		return self::normalize_meta_key($option);
	}

	/** Option names holding an image attachment id. */
	private const IMAGE_ID_OPTIONS = ['site_icon', 'site_logo', 'custom_logo'];

	/**
	 * Would storing $value under normalised option $name put an SVG
	 * (or unverifiable) image identity there? theme_mods_* is judged
	 * by its custom_logo/header_image/header_image_data entries.
	 *
	 * @param mixed $value
	 */
	private static function option_value_blocks(string $name, $value): bool
	{
		if (in_array($name, self::IMAGE_ID_OPTIONS, true)) {
			// 0/''/false clears the icon/logo and stays allowed;
			// anything else must be a verified raster attachment id.
			return !(0 === $value || '0' === $value || '' === $value
				|| false === $value || null === $value)
				&& self::value_blocks_image_meta($value);
		}
		if ('header_image' === $name || 'header_image_data' === $name) {
			return self::header_value_blocks($value);
		}
		if (0 === strpos($name, 'theme_mods_') && is_array($value)) {
			foreach (['custom_logo', 'header_image', 'header_image_data'] as $key) {
				if (!array_key_exists($key, $value)) {
					continue;
				}
				$blocked = 'custom_logo' === $key
					? self::value_blocks_image_meta($value[$key])
					: self::header_value_blocks($value[$key]);
				if ($blocked) {
					return true;
				}
			}
		}
		return false;
	}

	/**
	 * The safe form of $value for normalised option $name: a blocked
	 * id/header value reverts to $old_value (previous raster
	 * survives); blocked theme_mods entries revert per-key, the rest
	 * of the mods array is untouched.
	 *
	 * @param mixed $value
	 * @param mixed $old_value
	 * @return mixed
	 */
	private static function option_value_safe(string $name, $value, $old_value)
	{
		if (in_array($name, self::IMAGE_ID_OPTIONS, true)
			|| 'header_image' === $name || 'header_image_data' === $name) {
			return self::option_value_blocks($name, $value)
				? $old_value : $value;
		}
		if (0 === strpos($name, 'theme_mods_') && is_array($value)) {
			$old = is_array($old_value) ? $old_value : [];
			foreach (['custom_logo', 'header_image', 'header_image_data'] as $key) {
				if (!array_key_exists($key, $value)) {
					continue;
				}
				$blocked = 'custom_logo' === $key
					? self::value_blocks_image_meta($value[$key])
					: self::header_value_blocks($value[$key]);
				if ($blocked) {
					if (array_key_exists($key, $old)) {
						$value[$key] = $old[$key];
					} else {
						unset($value[$key]);
					}
				}
			}
		}
		return $value;
	}

	/**
	 * Option identity on the update path (S3-2, spelling-closed in
	 * S4-1): site_icon / site_logo / custom_logo hold an attachment
	 * id; header_image(_data) a URL/id shape; theme_mods_* holds
	 * custom_logo/header_image inside an array. A blocked value
	 * reverts to the old value, so the previous raster icon/logo
	 * survives the refused write. The generic pre_update_option
	 * filter fires for EVERY spelling, so collation variants are
	 * judged after normalisation here.
	 *
	 * WP generic `pre_update_option` order is ($value, $option,
	 * $old_value) — NOT the per-option filter's ($value, $old_value,
	 * $option). Live integration r3 caught the swapped assumption:
	 * unit tests called the method directly in the wrong order while
	 * real update_option('site_icon', $svg) sailed through.
	 *
	 * @param mixed $value
	 * @param mixed $option
	 * @param mixed $old_value
	 * @return mixed
	 */
	public static function guard_image_option($value, $option = null, $old_value = null)
	{
		if (!is_string($option)) {
			return $value;
		}
		$name = self::normalize_option_name($option);
		// The update path is fully handled here; a pending-add marker
		// left by sanitize_option_* for this same write must not leak
		// into a later, unrelated add_option() of the same name.
		unset(self::$pending_blocked_adds[$name]);
		return self::option_value_safe($name, $value, $old_value);
	}

	/**
	 * sanitize_option_{site_icon,site_logo,custom_logo,header_image,
	 * header_image_data} (fix round 4): sanitize_option() is the
	 * first thing both add_option() and update_option() call, and
	 * this per-name filter is the only pre-insert value filter the
	 * add path has (there is no pre_add_option in WP 7.2). A blocked
	 * value is replaced by the currently stored value (false when
	 * the option does not exist yet), so the SVG id never reaches
	 * the database even transiently on the exact-name path, and a
	 * pending marker tells the add_option action to roll back the
	 * safe-value row. On the update path guard_image_option()
	 * clears the marker again.
	 *
	 * @param mixed $value
	 * @param mixed $option
	 * @param mixed $original_value
	 * @return mixed
	 */
	public static function guard_image_option_sanitize($value, $option = null, $original_value = null)
	{
		if (!is_string($option)) {
			return $value;
		}
		$name = self::normalize_option_name($option);
		if (!self::option_value_blocks($name, $value)) {
			return $value;
		}
		self::$pending_blocked_adds[$name] =
			(self::$pending_blocked_adds[$name] ?? 0) + 1;
		$old = function_exists('get_option') ? get_option($option) : false;
		return self::option_value_safe($name, $value, $old);
	}

	/**
	 * option_{site_icon,...} read guard (fix round 4): a blocked
	 * stored value is hidden as false on read, so a row that landed
	 * before this gate (or through a path outside WP's option API)
	 * never renders as the site icon/logo.
	 *
	 * @param mixed $value
	 * @param mixed $option
	 * @return mixed
	 */
	public static function guard_image_option_read($value, $option = null)
	{
		if (!is_string($option)) {
			return $value;
		}
		$name = self::normalize_option_name($option);
		return self::option_value_blocks($name, $value) ? false : $value;
	}

	/**
	 * The generic `add_option` action (fix round 4): fires inside
	 * add_option() after sanitize_option() and the existence check,
	 * immediately before the INSERT, for every option spelling —
	 * including collation variants (síte_icon, theme_mods_jaamstoré)
	 * that no exact-name sanitize filter ever sees. An action cannot
	 * veto the insert, so a blocked add schedules a rollback on
	 * add_option_{$option} at the earliest priority: that hook is
	 * the first code to run after the insert+cache write, and the
	 * rollback deletes the row (or, for theme_mods_*, rewrites it
	 * without the blocked entries) before added_option or any
	 * normal-priority callback observes it. Net storage: no SVG row
	 * remains, and a later legitimate add_option() still works.
	 *
	 * @param mixed $option
	 * @param mixed $value Sanitized value about to be inserted.
	 */
	public static function guard_image_option_add($option = null, $value = null): void
	{
		if (!is_string($option)) {
			return;
		}
		$name = self::normalize_option_name($option);
		$pending = (self::$pending_blocked_adds[$name] ?? 0) > 0;
		if ($pending) {
			self::$pending_blocked_adds[$name]--;
			if (0 === self::$pending_blocked_adds[$name]) {
				unset(self::$pending_blocked_adds[$name]);
			}
		}
		if (!$pending && !self::option_value_blocks($name, $value)) {
			return;
		}
		$rollback = static function () use ($option, $name, &$rollback): void {
			if (function_exists('remove_action')) {
				remove_action('add_option_' . $option, $rollback, -9999);
			}
			self::rollback_blocked_option_add($option, $name);
		};
		add_action('add_option_' . $option, $rollback, -9999);
	}

	/**
	 * `added_option` second line (fix round 4): if a blocked raw
	 * value somehow reached storage (dynamic rollback hook removed
	 * by other code, future WP sequence change), delete/rewrite it
	 * here at the earliest priority. Exact-name adds arrive already
	 * sanitized safe and are handled by the dynamic rollback, so
	 * this only fires on a genuinely blocked stored value.
	 *
	 * @param mixed $option
	 * @param mixed $value
	 */
	public static function guard_image_option_added($option = null, $value = null): void
	{
		if (!is_string($option)) {
			return;
		}
		$name = self::normalize_option_name($option);
		if (self::option_value_blocks($name, $value)) {
			self::rollback_blocked_option_add($option, $name);
		}
	}

	/**
	 * Undo a blocked add_option() insert. The stored value is
	 * re-judged first: a stale pending marker must never delete a
	 * legitimate raster row that a later add stored. theme_mods_*
	 * keeps its unblocked entries (rewritten safe); image options
	 * lose the row entirely, restoring "option does not exist".
	 */
	private static function rollback_blocked_option_add(string $option, string $name): void
	{
		if (!function_exists('get_option') || !function_exists('delete_option')) {
			return;
		}
		$stored = get_option($option);
		if (0 === strpos($name, 'theme_mods_') && is_array($stored)) {
			$safe = self::option_value_safe($name, $stored, []);
			if ($safe === $stored) {
				return; // Nothing blocked stored: leave it alone.
			}
			if ([] === $safe || !function_exists('update_option')) {
				delete_option($option);
			} else {
				update_option($option, $safe);
			}
			return;
		}
		$clearing = false === $stored || null === $stored
			|| 0 === $stored || '0' === $stored || '' === $stored;
		if ($clearing || self::option_value_blocks($name, $stored)) {
			delete_option($option);
		}
	}

	/**
	 * theme_mod_custom_logo filter (S3-2). It fires on get_theme_mod()
	 * as well as set_theme_mod(), so a pre-existing SVG logo is hidden
	 * on read too; a blocked write stores false (no logo) rather than
	 * the SVG id. Raster ids pass untouched.
	 *
	 * @param mixed $value
	 * @return mixed
	 */
	public static function guard_custom_logo_mod($value)
	{
		if (false === $value || 0 === $value || '0' === $value || '' === $value) {
			return $value;
		}
		return self::value_blocks_image_meta($value) ? false : $value;
	}

	/**
	 * theme_mod_header_image: a URL (or the 'remove-header' sentinel).
	 * An .svg/.svgz URL never becomes the header image.
	 *
	 * @param mixed $value
	 * @return mixed
	 */
	public static function guard_header_image_mod($value)
	{
		return self::header_value_blocks($value) ? '' : $value;
	}

	/**
	 * theme_mod_header_image_data: object/array carrying attachment_id
	 * and/or url; either identity being SVG blocks the whole value.
	 *
	 * @param mixed $value
	 * @return mixed
	 */
	public static function guard_header_image_data_mod($value)
	{
		return self::header_value_blocks($value) ? false : $value;
	}

	/** @param mixed $value Header image URL or header_image_data shape. */
	private static function header_value_blocks($value): bool
	{
		if (is_string($value)) {
			if ('' === $value || 'remove-header' === $value) {
				return false;
			}
			$path = parse_url(trim($value), PHP_URL_PATH);
			$path = is_string($path) ? rawurldecode($path) : $value;
			return (bool) preg_match('/\.svgz?$/i', rtrim($path, ". \t\n\r\0\x0B"));
		}
		if (is_object($value) || is_array($value)) {
			$data = (array) $value;
			if (isset($data['attachment_id'])
				&& self::value_blocks_image_meta($data['attachment_id'])) {
				return true;
			}
			if (isset($data['url']) && self::header_value_blocks($data['url'])) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Close the Customizer parallel logo path; panel field wins. Only
	 * while the jaamstore theme (or its child) is active — the deny
	 * gate registers before the core guards, and removing another
	 * theme's control on a degraded/multisite install is a side effect
	 * outside the deny contract (fix round 3, architect #2). The deny
	 * hooks themselves stay registered in every state.
	 */
	public static function close_customizer_logo($manager): void
	{
		if (!function_exists('get_template') || 'jaamstore' !== get_template()) {
			return;
		}
		if (is_object($manager) && method_exists($manager, 'remove_control')) {
			$manager->remove_control('custom_logo');
		}
		if (is_object($manager) && method_exists($manager, 'remove_setting')) {
			$manager->remove_setting('custom_logo');
		}
	}

	// --- the one allowed path: panel logo field ------------------------

	/**
	 * Selection gate for an existing attachment (canon §4.1): an SVG may
	 * be re-selected only as the store's own logo, in the logo field,
	 * by an authorized user. Product/category/banner/media selection of
	 * any SVG is refused for seller and admin alike.
	 *
	 * Identity is read from the attachment itself, never trusted from
	 * the caller (S3-1: `image/png` passed for an SVG attachment in
	 * product context). $mime_type remains in the signature for the
	 * phase-2 caller contract but is only a hint: when the attachment
	 * can be resolved, its file/mime identity decides; when it cannot,
	 * selection fails closed outside the own-logo case. A verified
	 * raster attachment is not this gate's concern and passes.
	 *
	 * @param string[] $capabilities
	 */
	public static function authorize_selection(
		string $context,
		string $mime_type,
		int $attachment_id,
		?int $logo_attachment_id,
		array $capabilities
	): bool {
		$identity = $attachment_id > 0
			? self::attachment_identity($attachment_id)
			: 'unknown';
		if ('raster' === $identity) {
			return true; // Verified non-SVG attachment.
		}
		// SVG or unverifiable: only the store's own logo, re-selected
		// in the logo field by an authorized user, may pass. A caller
		// claiming a raster mime for an SVG/unknown attachment does
		// not change this (the hint is deliberately not consulted
		// when identity says otherwise).
		return self::CONTEXT_LOGO === $context
			&& null !== $logo_attachment_id
			&& $attachment_id === $logo_attachment_id
			&& $attachment_id > 0
			&& SvgSanitizer::authorize($context, $capabilities);
	}

	/**
	 * Logo-field upload handler. The panel (phase 2) passes the
	 * $_FILES entry, the current user's capabilities and the target
	 * path of the stored logo; this gate authorizes, sanitizes and
	 * atomically replaces, preserving the previous logo on any failure.
	 *
	 * Trust rules (S2-10): when a WordPress user is logged in, the
	 * capability decision uses THAT user's capabilities — the caller's
	 * array cannot inflate them. The target must be a `.svg` path
	 * confined under the WP uploads directory (S3-5).
	 * `size` must be the integer $_FILES size and match the bytes read.
	 * The $reader seam bypasses is_uploaded_file(), so it only works
	 * with the explicit $allow_test_reader flag (unit fixtures); a
	 * production caller passing a reader without the flag is refused.
	 *
	 * @param array<string, mixed> $file $_FILES-shaped entry.
	 * @param string[] $capabilities
	 * @param null|callable(string): (string|false) $reader Test seam.
	 * @return array{ok: bool, errors: string[], message: string, removed: string[]}
	 */
	public static function handle_logo_upload(
		array $file,
		array $capabilities,
		string $target_path,
		?callable $reader = null,
		bool $allow_test_reader = false
	): array {
		if (function_exists('get_current_user_id') && get_current_user_id() > 0) {
			$capabilities = self::current_capabilities();
		}
		if (!SvgSanitizer::authorize(self::CONTEXT_LOGO, $capabilities)) {
			return self::failure('svg_forbidden_capability');
		}
		if (!self::is_svg_target($target_path)) {
			return self::failure('upload_invalid');
		}
		$name = is_string($file['name'] ?? null) ? trim($file['name']) : '';
		if (!preg_match('/^[^\/\\\\]+\.svg$/i', $name)) {
			return self::failure('root_not_svg');
		}
		$error = $file['error'] ?? UPLOAD_ERR_NO_FILE;
		if (!is_int($error) || UPLOAD_ERR_OK !== $error) {
			return self::failure('upload_invalid');
		}
		$size = $file['size'] ?? null;
		if (!is_int($size) || $size < 0) {
			return self::failure('upload_invalid'); // Non-numeric size: no guess.
		}
		if ($size > SvgSanitizer::MAX_BYTES) {
			return self::failure('too_large');
		}
		if (null !== $reader && !$allow_test_reader) {
			return self::failure('upload_invalid');
		}
		$tmp = is_string($file['tmp_name'] ?? null) ? $file['tmp_name'] : '';
		$reader ??= static function (string $path) {
			return is_uploaded_file($path) ? file_get_contents($path) : false;
		};
		$contents = '' !== $tmp ? $reader($tmp) : false;
		if (!is_string($contents) || '' === $contents
			|| strlen($contents) !== $size) {
			return self::failure('upload_invalid');
		}

		return self::process_logo_svg($contents, $capabilities, $target_path);
	}

	/**
	 * Sanitize + atomic store. Private (S2-10): the only public entry
	 * is handle_logo_upload(), which validates caps, name, size and
	 * target extension first; this step re-checks caps and target so
	 * no future internal caller can skip them either.
	 *
	 * @param string[] $capabilities
	 * @return array{ok: bool, errors: string[], message: string, removed: string[]}
	 */
	private static function process_logo_svg(string $contents, array $capabilities, string $target_path): array
	{
		if (!SvgSanitizer::authorize(self::CONTEXT_LOGO, $capabilities)) {
			return self::failure('svg_forbidden_capability');
		}
		if (!self::is_svg_target($target_path)) {
			return self::failure('upload_invalid');
		}
		$result = SvgSanitizer::sanitize($contents);
		if (!$result['ok'] || null === $result['svg']) {
			return self::failure($result['errors'][0] ?? 'upload_invalid', $result['errors']);
		}
		if (!SvgSanitizer::write_atomically($target_path, $result['svg'])) {
			return self::failure('svg_write_failed');
		}

		return ['ok' => true, 'errors' => [], 'message' => '', 'removed' => $result['removed']];
	}

	/** Whole-file identity scan cap: beyond this, non-raster = unknown. */
	private const IDENTITY_SCAN_CAP = 16777216; // 16 MiB.

	/**
	 * Raster magic bytes (S4-2): the only evidence that calls a file
	 * on disk "raster". PNG/JPEG/GIF/WebP signatures, AVIF/HEIF ftyp
	 * brands, BMP (with reserved bytes zero) and ICO/CUR. A disguised
	 * SVG/HTML/gzip file has none of these, however long its comment
	 * preamble or innocent its name/mime.
	 */
	private static function has_raster_magic(string $head): bool
	{
		if (0 === strpos($head, "\x89PNG\r\n\x1A\n")) {
			return true;
		}
		if (0 === strpos($head, "\xFF\xD8\xFF")) {
			return true; // JPEG SOI + marker.
		}
		if (0 === strpos($head, 'GIF87a') || 0 === strpos($head, 'GIF89a')) {
			return true;
		}
		if (strlen($head) >= 12 && 'RIFF' === substr($head, 0, 4)
			&& 'WEBP' === substr($head, 8, 4)) {
			return true;
		}
		if (strlen($head) >= 12 && 'ftyp' === substr($head, 4, 4)
			&& in_array(substr($head, 8, 4),
				['avif', 'avis', 'mif1', 'mif2', 'heic', 'heix', 'heif'], true)) {
			return true;
		}
		if (strlen($head) >= 26 && 'BM' === substr($head, 0, 2)
			&& "\0\0\0\0" === substr($head, 6, 4)) {
			return true; // BMP: reserved bytes must be zero.
		}
		return 0 === strpos($head, "\0\0\x01\0")
			|| 0 === strpos($head, "\0\0\x02\0"); // ICO / CUR.
	}

	/**
	 * Does this byte string contain an <svg> root/tag anywhere, in
	 * UTF-8, UTF-16LE/BE or UTF-32LE/BE (S4-2)? The round-3 sniff
	 * read 4096 bytes and skipped at most 8 preamble constructs, so
	 * a 5000-byte comment, 12 comments/PIs, BOM+padding, UTF-16 or
	 * an HTML document wrapping <svg onload> all counted as raster
	 * and landed on a product thumbnail live. Identity now scans
	 * the whole file (IDENTITY_SCAN_CAP) and any <svg> anywhere is
	 * SVG identity, whatever wraps it.
	 */
	private static function contains_svg_root(string $bytes): bool
	{
		if (1 === preg_match('/<svg[\s>\/]/i', $bytes)) {
			return true;
		}
		// UTF-16LE: < \0 s \0 v \0 g \0 ; UTF-16BE mirrored.
		if (1 === preg_match('/<\x00[sS]\x00[vV]\x00[gG]\x00/', $bytes)
			|| 1 === preg_match('/\x00<\x00[sS]\x00[vV]\x00[gG]/', $bytes)) {
			return true;
		}
		// UTF-32LE/BE.
		return 1 === preg_match(
			'/<\x00\x00\x00[sS]\x00\x00\x00[vV]\x00\x00\x00[gG]\x00\x00\x00/',
			$bytes
		) || 1 === preg_match(
			'/\x00\x00\x00<\x00\x00\x00[sS]\x00\x00\x00[vV]\x00\x00\x00[gG]/',
			$bytes
		);
	}

	/**
	 * Identity of a file that exists on disk (S4-2), fail-closed:
	 * gzip magic is unknown (a disguised .svgz is never raster),
	 * raster magic is raster, an <svg> root anywhere in the whole
	 * file (size-capped scan) is SVG, and everything else — HTML,
	 * text, truncated or oversized non-raster — is unknown. Callers
	 * refuse unknown on image keys, so no preamble length, encoding
	 * or wrapper can talk its way into "raster".
	 *
	 * @return 'svg'|'raster'|'unknown'
	 */
	private static function disk_identity(string $file): string
	{
		$head = file_get_contents($file, false, null, 0, 65536);
		if (!is_string($head) || '' === $head) {
			return 'unknown';
		}
		if (0 === strpos($head, "\x1F\x8B")) {
			return 'unknown'; // gzip: disguised svgz until proven else.
		}
		if (self::has_raster_magic($head)) {
			return 'raster';
		}
		$size = filesize($file);
		$bytes = $head;
		if (false !== $size && $size > strlen($head)) {
			$whole = file_get_contents(
				$file, false, null, 0, self::IDENTITY_SCAN_CAP
			);
			if (is_string($whole)) {
				$bytes = $whole;
			}
		}
		return self::contains_svg_root($bytes) ? 'svg' : 'unknown';
	}

	/** @return string[] Capabilities of the current WP user, if any. */
	public static function current_capabilities(): array
	{
		if (!function_exists('current_user_can')) {
			return [];
		}
		return array_values(array_filter(
			self::CAPS,
			static fn(string $cap): bool => (bool) current_user_can($cap)
		));
	}

	// --- helpers --------------------------------------------------------

	/** Cut parameters, fold case/whitespace: `Image/SVG+XML ; charset=x` → `image/svg+xml`. */
	private static function normalize_mime(string $mime): string
	{
		$semicolon = strpos($mime, ';');
		if (false !== $semicolon) {
			$mime = substr($mime, 0, $semicolon);
		}
		return strtolower(trim($mime));
	}

	private static function is_svg_mime(string $mime): bool
	{
		return in_array(self::normalize_mime($mime), self::SVG_MIMES, true);
	}

	private static function looks_like_svg(string $name, string $type): bool
	{
		// Trailing dots/spaces are stripped by some filesystems
		// (`x.svg.` / `x.svg ` still land as SVG there).
		$name = rtrim(trim($name), ". \t\n\r\0\x0B");
		return self::is_svg_mime($type)
			|| (bool) preg_match('/\.svgz?$/i', $name);
	}

	/**
	 * Stored-logo target (S3-5): plain `.svg` filename, no NUL, and
	 * confined under the WordPress uploads directory — the phase-2
	 * caller contract ("target under uploads") is enforced here, not
	 * trusted: `../escape.svg` wrote outside the destination folder
	 * in the audit probe. The parent directory is realpath-resolved
	 * (symlinked parents cannot escape), and an existing target that
	 * is a symlink to outside uploads is refused too. Without a
	 * resolvable uploads base the write fails closed.
	 */
	private static function is_svg_target(string $target_path): bool
	{
		if ('' === $target_path || false !== strpos($target_path, "\0")) {
			return false;
		}
		$base = basename(str_replace('\\', '/', $target_path));
		if (!preg_match('/^[^.][^\/\\\\]*\.svg$/i', $base)) {
			return false;
		}
		$uploads = self::uploads_base_dir();
		if (null === $uploads) {
			return false;
		}
		$parent = realpath(dirname($target_path));
		if (false === $parent || !self::path_is_within($parent, $uploads)) {
			return false;
		}
		if (file_exists($target_path) || is_link($target_path)) {
			$real = realpath($target_path);
			if (false === $real || !self::path_is_within($real, $uploads)) {
				return false;
			}
		}
		return true;
	}

	/** Realpath of the WP uploads base dir, or null when unresolvable. */
	private static function uploads_base_dir(): ?string
	{
		$basedir = null;
		if (function_exists('wp_upload_dir')) {
			$uploads = wp_upload_dir(null, false);
			if (is_array($uploads) && is_string($uploads['basedir'] ?? null)) {
				$basedir = $uploads['basedir'];
			}
		} elseif (defined('WP_CONTENT_DIR')) {
			$basedir = WP_CONTENT_DIR . '/uploads';
		}
		if (!is_string($basedir) || '' === $basedir) {
			return null;
		}
		$real = realpath($basedir);
		return false === $real ? null : $real;
	}

	private static function path_is_within(string $path, string $base): bool
	{
		$path = rtrim(str_replace('\\', '/', $path), '/');
		$base = rtrim(str_replace('\\', '/', $base), '/');
		return $path === $base || 0 === strpos($path, $base . '/');
	}

	/**
	 * Must this value be refused on an image key (thumbnail/gallery/
	 * icon/logo)? Scalar id, comma-separated gallery string and nested
	 * arrays are all scanned (S2-1). Strict value grammar (S3-1):
	 * only a pure int or digit-string is an attachment id — `'40abc'`,
	 * `40.9`, `+40`, `true` and objects are refused outright instead
	 * of being cast downstream (`(int) '40abc'` landed the SVG live).
	 * Clearing values (null/false/''/0/'0', empty array/gallery part)
	 * pass. A valid id passes only when the attachment identity is a
	 * verified raster; SVG and unverifiable ids fail closed.
	 *
	 * @param mixed $value
	 */
	private static function value_blocks_image_meta($value): bool
	{
		if (is_array($value)) {
			foreach ($value as $item) {
				if (self::value_blocks_image_meta($item)) {
					return true;
				}
			}
			return false;
		}
		if (null === $value || false === $value || 0 === $value) {
			return false; // Clearing the image.
		}
		if (is_string($value)) {
			$value = trim($value);
			if ('' === $value || '0' === $value) {
				return false;
			}
			if (false !== strpos($value, ',')) {
				foreach (explode(',', $value) as $item) {
					if (self::value_blocks_image_meta(trim($item))) {
						return true;
					}
				}
				return false;
			}
			if (!preg_match('/^\d+$/', $value) || strlen($value) > 18) {
				return true; // Not a pure digit-string id.
			}
			$value = (int) $value;
			if (0 === $value) {
				return false;
			}
		}
		if (!is_int($value) || $value < 0) {
			return true; // Float/bool/object/negative: corrupt, refuse.
		}
		return 'raster' !== self::attachment_identity($value);
	}

	/**
	 * Attachment identity from the attachment itself (S3-1), never
	 * from stored mime alone: a migrated/foreign SVG attachment with
	 * fake `image/png` or empty post_mime_type landed as a product
	 * thumbnail live. Evidence, strongest first:
	 *
	 * 1. The attached file on disk (S4-2): bytes decide — raster
	 *    magic is raster, an <svg> root anywhere in the whole file
	 *    (UTF-8/16/32, any preamble) is SVG, gzip/HTML/anything
	 *    else is unknown. A known path with a missing/unreadable
	 *    file is unknown too; extension alone verifies nothing.
	 * 2. wp_check_filetype() on the file name when available: an
	 *    SVG type there is SVG even if the extension was disguised.
	 * 3. Stored mime: SVG spellings are SVG; a known image/* raster
	 *    mime with no file evidence is raster only when the mime is
	 *    a concrete raster type, never empty/unknown.
	 *
	 * Anything else is 'unknown' and callers fail closed.
	 *
	 * @return 'svg'|'raster'|'unknown'
	 */
	private static function attachment_identity(int $attachment_id): string
	{
		$mime = '';
		if (function_exists('get_post_mime_type')) {
			$stored = get_post_mime_type($attachment_id);
			$mime = is_string($stored) ? self::normalize_mime($stored) : '';
		}
		$file = '';
		if (function_exists('get_attached_file')) {
			$attached = get_attached_file($attachment_id);
			$file = is_string($attached) ? $attached : '';
		}
		if ('' === $file && function_exists('get_post_meta')) {
			$meta = get_post_meta($attachment_id, '_wp_attached_file', true);
			$file = is_string($meta) ? $meta : '';
		}
		if ('' === $file && function_exists('get_post')) {
			$post = get_post($attachment_id);
			if (is_object($post) && isset($post->guid) && is_string($post->guid)) {
				$path = parse_url($post->guid, PHP_URL_PATH);
				$file = is_string($path) ? rawurldecode($path) : '';
			}
		}
		$extension = '';
		if ('' !== $file) {
			$base = basename(str_replace('\\', '/', $file));
			$base = rtrim($base, ". \t\n\r\0\x0B");
			if (preg_match('/\.([a-z0-9]+)$/i', $base, $m)) {
				$extension = strtolower($m[1]);
			}
			if (function_exists('wp_check_filetype')) {
				$checked = wp_check_filetype($base);
				$checked_type = is_array($checked) && is_string($checked['type'] ?? null)
					? $checked['type'] : '';
				if (self::is_svg_mime($checked_type)) {
					return 'svg';
				}
			}
		}
		// An .svg/.svgz name or SVG mime is SVG identity whatever
		// the bytes claim (raster bytes behind an .svg name still
		// serve as image/svg+xml by extension on stock servers).
		if (in_array($extension, ['svg', 'svgz'], true)
			|| in_array($mime, self::SVG_MIMES, true)) {
			return 'svg';
		}
		// Disk evidence beats both extension and stored mime (S4-2):
		// a readable file is judged by its bytes alone — raster
		// magic, an <svg> root anywhere, or unknown fail-closed. A
		// raster name/mime over SVG/HTML/gzip bytes is not raster,
		// and neither is a known path whose file cannot be read
		// (extension-only "verification" was the round-3 hole).
		if ('' !== $file && is_file($file) && is_readable($file)) {
			return self::disk_identity($file);
		}
		if ('' !== $file) {
			// A path is known but the file is missing/unreadable:
			// no magic bytes can be verified, so identity is
			// unknown and image keys refuse it (S4-2).
			return 'unknown';
		}
		$raster_mimes = [
			'image/jpeg', 'image/png', 'image/gif', 'image/webp',
			'image/avif', 'image/bmp', 'image/x-icon',
			'image/vnd.microsoft.icon',
		];
		if (in_array($mime, $raster_mimes, true)) {
			// No file evidence reachable at all (e.g. offloaded
			// media with no local path/guid): a concrete raster
			// mime is the only evidence and it is not an SVG
			// spelling. Empty/unknown mime never passes.
			return 'raster';
		}
		return 'unknown';
	}

	/**
	 * @param string[]|null $errors
	 * @return array{ok: bool, errors: string[], message: string, removed: string[]}
	 */
	private static function failure(string $code, ?array $errors = null): array
	{
		return [
			'ok'      => false,
			'errors'  => $errors ?? [$code],
			'message' => ErrorMessages::message($code),
			'removed' => [],
		];
	}
}
