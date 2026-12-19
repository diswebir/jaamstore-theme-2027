<?php
/**
 * Inline SVG icon registry (JS-P1-T30, JS-P1-T31; plan 01/03 §3).
 *
 * One source, two consumers: the storefront and the classic-panel icon
 * picker (phase 2, via all_choices()). No icon font, no network request.
 * Uploaded merchant logos never pass through here as markup: they are
 * sanitized in core (SvgSanitizer, plan 01/03 §4) and rendered with <img>
 * by brand() below.
 */

declare(strict_types=1);

namespace JaamStore\UI;

final class Icons
{
	/** Attributes a caller may add to an icon; everything else is dropped. */
	private const ATTR_WHITELIST = ['class', 'id', 'aria-label', 'role'];

	/** @var array<string, array{label: string, inner: string}>|null */
	private static ?array $data = null;

	/** @return array<string, array{label: string, inner: string}> */
	private static function data(): array
	{
		if (null === self::$data) {
			/** @var array<string, array{label: string, inner: string}> $data */
			$data       = require __DIR__ . '/icons-data.php';
			self::$data = $data;
		}

		return self::$data;
	}

	public static function exists(string $name): bool
	{
		return isset(self::data()[$name]) || 'brand-mark' === $name || 'apple-mark' === $name;
	}

	/**
	 * Decorative by default (aria-hidden, focusable=false); the accessible
	 * name comes from adjacent text or the button's own aria-label.
	 * An explicit aria-label in $attrs makes the icon itself named
	 * (role="img" unless a role is given). Unknown name => empty string
	 * (plus a debug log), never a PHP error and never a random icon:
	 * corrupt panel data must degrade, not fatal (README C4).
	 *
	 * @param array<string, string> $attrs Whitelisted attributes only.
	 */
	public static function get(string $name, int $size = 20, array $attrs = []): string
	{
		if ('brand-mark' === $name) {
			return self::brand_mark($size, $attrs);
		}
		if ('apple-mark' === $name) {
			return self::apple_mark($size, $attrs);
		}

		$data = self::data();
		if (!isset($data[$name])) {
			if (\defined('WP_DEBUG') && WP_DEBUG) {
				// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- debug-only diagnostic for corrupt panel data.
				error_log('jaamstore: unknown icon "' . $name . '"');
			}
			return '';
		}

		$size  = max(1, min(512, $size));
		$extra = self::whitelisted_attrs($attrs, 'jaam-icon jaam-icon--' . $name);

		return '<svg width="' . $size . '" height="' . $size . '" viewBox="0 0 24 24" fill="none"'
			. ' stroke="currentColor" stroke-width="1.85" stroke-linecap="round" stroke-linejoin="round"'
			. $extra . '>' . $data[$name]['inner'] . '</svg>';
	}

	/**
	 * Panel-picker contract (phase 2): every registry icon with its Persian
	 * label and a ready 20px SVG. Brand/Apple marks are not picker choices.
	 *
	 * @return array<string, array{label: string, svg: string}>
	 */
	public static function all_choices(): array
	{
		$choices = [];
		foreach (self::data() as $name => $icon) {
			$choices[$name] = ['label' => $icon['label'], 'svg' => self::get($name, 20)];
		}

		return $choices;
	}

	/**
	 * Yellow diamond brand mark, verbatim from refrence Brand()
	 * (navigation.tsx). Fill-based special icon: exempt from the stroke
	 * rule, bound by the same escape/size contract.
	 *
	 * @param array<string, string> $attrs
	 */
	public static function brand_mark(int $size = 52, array $attrs = []): string
	{
		$size   = max(1, min(512, $size));
		$height = (int) round($size * 47 / 52);
		$extra  = self::whitelisted_attrs($attrs, 'jaam-brand-mark');

		return '<svg width="' . $size . '" height="' . $height . '" viewBox="0 0 54 48" fill="none"' . $extra . '>'
			. '<path fill="#FFD510" d="M13.5 3H41c1.2 0 2 .45 2.6 1.3l8.3 11.3a3 3 0 0 1-.1 3.65L29 45a2.7 2.7 0 0 1-4.1-.03L2.3 19.28a3 3 0 0 1-.12-3.66L10.7 4.3C11.3 3.5 12.3 3 13.5 3Z"/>'
			. '<path d="M4.2 18H18l9 26-22.8-26Zm45.8 0H36l-9 26 23-26Z" fill="#FFB800"/>'
			. '<path d="m12.8 3 5.4 14.2L27 3l9 14.2L41.7 3H12.8Z" fill="#FFE971"/>'
			. '<path d="m3.8 16.8 46.6.1M12.4 3.2l5.3 13.6 9.3 27 9.6-27 5.2-13.6M17.7 16.8 27 3l9.6 13.8" stroke="white" stroke-width="1.7" stroke-linejoin="round"/>'
			. '</svg>';
	}

	/**
	 * AppleMark, verbatim from refrence home.tsx (34x39, viewBox 0 0 36 42).
	 *
	 * @param array<string, string> $attrs
	 */
	public static function apple_mark(int $size = 34, array $attrs = []): string
	{
		$size   = max(1, min(512, $size));
		$height = (int) round($size * 39 / 34);
		$extra  = self::whitelisted_attrs($attrs, 'apple-mark');

		return '<svg width="' . $size . '" height="' . $height . '" viewBox="0 0 36 42" fill="currentColor"' . $extra . '>'
			. '<path d="M29.4 22.19c.05-3.23 1.78-6.22 4.57-7.91a9.99 9.99 0 0 0-7.84-4.3c-3.32-.34-6.5 1.97-8.18 1.97-1.7 0-4.3-1.93-7.08-1.87a10.45 10.45 0 0 0-8.84 5.34C-1.8 21.98 1.07 31.8 4.72 37.1c1.82 2.58 3.94 5.31 6.72 5.21 2.7-.1 3.72-1.73 6.98-1.73 3.23 0 4.18 1.73 6.98 1.66 2.91-.04 4.77-2.59 6.53-5.2a21.39 21.39 0 0 0 3.01-6.13 9.29 9.29 0 0 1-5.54-8.72ZM23.83 6.49A9.32 9.32 0 0 0 25.91 0a9.62 9.62 0 0 0-6.14 3.1 8.87 8.87 0 0 0-2.13 6.32 7.92 7.92 0 0 0 6.19-2.93Z" transform="scale(.99 .96)"/>'
			. '</svg>';
	}

	/**
	 * Brand lockup (JS-P1-T31): uploaded merchant/admin logo replaces the
	 * default mark. The uploaded file is only ever an <img> (plan 01/03
	 * §4.5); its raw contents are never printed inline. Caller supplies
	 * dynamic values (site name, home URL, logo URL from panel settings);
	 * nothing store-specific is hardcoded here (README C1).
	 *
	 * Logo URL policy (fix round 1 security S-4, fix round 2 S2-5):
	 * the logo is the sanitized file from the panel logo field on THIS
	 * site (plan 01/03 §4.5). Only an uploads/theme-images path is
	 * accepted — site-relative, or http(s) on the same ORIGIN (scheme
	 * + host + port) as home_url. Any other relative path
	 * (/wp-admin/admin-ajax.php?action=..., traversal tails) would
	 * turn every page view into an authenticated GET of the caller's
	 * choosing, and a same-host different-port/scheme URL is a
	 * different origin; both fall back to the default mark, as does
	 * an external https logo (hotlink/tracking, bypassing the core
	 * sanitizer path). Query/fragment are refused: the stored logo
	 * file needs neither. Callers with an absolute uploads URL must
	 * pass the absolute home_url() so the origin can be verified.
	 * Non-string $args values degrade to empty/default.
	 *
	 * @param array{logo_url?: string, name?: string, home_url?: string, aria_label?: string} $args
	 */
	public static function brand(array $args = []): string
	{
		$str      = static fn($value, string $default = ''): string => is_string($value) ? trim($value) : $default;
		$name     = $str($args['name'] ?? null);
		$home_url = self::safe_url($str($args['home_url'] ?? null, '/'));
		$logo_url = self::safe_logo_url($str($args['logo_url'] ?? null), $home_url);
		$label    = $str($args['aria_label'] ?? null);

		if ('' !== $logo_url) {
			// srcset candidates pass the SAME logo-path policy
			// per candidate (phase-4 fix round 1, SEO audit 5:
			// thumbnail + srcset instead of a 300px medium for
			// a 52x47 slot). No fetchpriority: the decorative
			// mark must not compete with the page LCP image
			// (fix round 2, SEO audit 4).
			$srcset = '';
			foreach (explode(',', $str($args['logo_srcset'] ?? null)) as $candidate) {
				$parts = preg_split('/\s+/', trim($candidate)) ?: [];
				$candidateUrl = self::safe_logo_url((string) ($parts[0] ?? ''), $home_url);
				$descriptor = (string) ($parts[1] ?? '');
				if ('' !== $candidateUrl
					&& 1 === preg_match('/^[0-9]+[wx]$/', $descriptor)) {
					$srcset .= ('' !== $srcset ? ', ' : '')
						. $candidateUrl . ' ' . $descriptor;
				}
			}
			$mark = '<img class="brand-logo" src="' . self::esc($logo_url) . '"'
				. ('' !== $srcset
					? ' srcset="' . self::esc($srcset) . '" sizes="52px"' : '')
				. ' alt="" width="52" height="47" decoding="async">';
		} else {
			$mark = self::brand_mark(52);
		}

		$inner = $mark . ('' !== $name ? '<strong>' . self::esc($name) . '</strong>' : '');
		if ('' === $home_url) {
			return '<span class="brand">' . $inner . '</span>';
		}

		$aria = '' !== $label ? ' aria-label="' . self::esc($label) . '"' : '';

		return '<a class="brand" href="' . self::esc($home_url) . '"' . $aria . '>' . $inner . '</a>';
	}

	/**
	 * @param array<string, string> $attrs
	 */
	private static function whitelisted_attrs(array $attrs, string $base_class): string
	{
		$clean = [];
		foreach (self::ATTR_WHITELIST as $key) {
			if (isset($attrs[$key]) && is_string($attrs[$key]) && '' !== trim($attrs[$key])) {
				$clean[$key] = trim($attrs[$key]);
			}
		}

		$class = $base_class . (isset($clean['class']) ? ' ' . $clean['class'] : '');
		$html  = ' class="' . self::esc($class) . '"';

		if (isset($clean['id'])) {
			$html .= ' id="' . self::esc($clean['id']) . '"';
		}
		if (isset($clean['aria-label'])) {
			$html .= ' role="' . self::esc($clean['role'] ?? 'img') . '"'
				. ' aria-label="' . self::esc($clean['aria-label']) . '"';
		} else {
			$html .= ' aria-hidden="true"';
			if (isset($clean['role'])) {
				$html .= ' role="' . self::esc($clean['role']) . '"';
			}
		}

		return $html . ' focusable="false"';
	}

	/**
	 * Only http(s) and site-relative URLs may reach href/src.
	 *
	 * Browsers treat backslash as slash and strip tab/LF/CR inside
	 * URLs, so '/\evil.test', '/<TAB>/evil.test' and
	 * 'https://good.test<LF>@evil.test' all resolve cross-host
	 * (security S-4). Any control character, whitespace or backslash
	 * anywhere rejects the URL, as do protocol-relative '//' and
	 * userinfo ('@' in the authority).
	 */
	private static function safe_url(string $url): string
	{
		$url = trim($url);
		if ('' === $url || preg_match('/[\x00-\x20\x7F\\\\]/', $url)) {
			return '';
		}
		if (str_starts_with($url, '/')) {
			return str_starts_with($url, '//') ? '' : $url;
		}
		if (preg_match('~^https?://([^/?#]+)~i', $url, $m)
			&& !str_contains($m[1], '@')
			&& false !== parse_url($url, PHP_URL_HOST)) {
			return $url;
		}

		return '';
	}

	/**
	 * Logo: uploads/theme-images path only, site-relative or same
	 * origin (scheme+host+port) as home_url (S2-5).
	 */
	private static function safe_logo_url(string $url, string $home_url): string
	{
		$url = trim($url);
		// Relative uploads path without a leading slash
		// (wp-content/uploads/logo.svg) is the same stored logo
		// (S3-5 availability edge); it still must pass is_logo_path.
		if ('' !== $url && !str_starts_with($url, '/')
			&& !preg_match('/^[a-z][a-z0-9+.\-]*:/i', $url)
			&& !preg_match('/[\x00-\x20\x7F\\\\]/', $url)) {
			return self::is_logo_path($url) ? $url : '';
		}
		$url = self::safe_url($url);
		if ('' === $url) {
			return '';
		}
		if (str_starts_with($url, '/')) {
			return self::is_logo_path($url) ? $url : '';
		}
		// Absolute: same origin as home, then the same path rule.
		$logo = parse_url($url);
		$home = parse_url($home_url);
		if (!is_array($logo) || !is_array($home)
			|| !isset($logo['scheme'], $logo['host'], $home['scheme'], $home['host'])) {
			return '';
		}
		$origin = static fn(array $parts): string => strtolower($parts['scheme'])
			. '://' . strtolower($parts['host'])
			. ':' . (string) ($parts['port']
				?? ('https' === strtolower($parts['scheme']) ? 443 : 80));
		if ($origin($logo) !== $origin($home)) {
			return ''; // Different scheme/port/host: default mark.
		}
		return self::is_logo_path((string) ($logo['path'] ?? '')) ? $url : '';
	}

	/**
	 * A stored-logo path: under an uploads directory (WP uploads, any
	 * install prefix) or the theme images directory, image extension,
	 * no query/fragment, no traversal or encoded separators.
	 */
	private static function is_logo_path(string $path): bool
	{
		// No query/fragment, no path parameters, no percent-encoding
		// anywhere (S3-5): the stored logo file name never needs it,
		// and encoded separators/NUL/double-encoding
		// (logo.svg%00.png, %252e%252e/wp-admin/x.svg, logo.svg;.png)
		// only exist to make one layer see a different path than
		// another. A literal '%' or ';' in the path is refused, not
		// decoded-and-trusted.
		if ('' === $path || str_contains($path, '?') || str_contains($path, '#')
			|| str_contains($path, '%') || str_contains($path, ';')
			|| preg_match('/[\x00-\x20\x7F\\\\]/', $path)) {
			return false;
		}
		if (preg_match('#(?:^|/)\.\.?(?:/|$)#', $path)) {
			return false; // Traversal / dot segments.
		}
		if (!preg_match('/\.(?:svg|png|jpe?g|webp|gif|avif)$/i', $path)) {
			return false;
		}
		// uploads/assets segments are judged case-insensitively: a
		// case-variant install path is the same directory on the
		// filesystems that serve it (S3-5 availability edge).
		return (bool) preg_match('#(?:^|/)uploads/#i', $path)
			|| false !== stripos($path, '/assets/images/');
	}

	private static function esc(string $value): string
	{
		return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
	}
}
