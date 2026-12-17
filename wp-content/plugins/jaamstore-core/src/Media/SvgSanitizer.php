<?php
/**
 * The single uploaded-SVG canon of the whole plan (JS-P1-T32; plan 01/03 §4).
 *
 * Only caller: the panel logo field (tab 1), capability jaam_upload_logo_svg
 * for the shop manager (with jaam_manage_storefront) and manage_options for
 * the admin, both through that same field. SVG upload through the media
 * library or any product/category/banner field is rejected server-side for
 * both roles; upload_files alone is never an SVG permission. This class is
 * the only sanitizer implementation: the theme never prints raw uploaded
 * contents and renders the cleaned logo with <img> only (§4.5).
 *
 * Policy is reject-whole-file, not silent repair, for every dangerous
 * family in §4.4. Unknown harmless elements/attributes are removed and
 * reported in `removed`. The cleaned DOM is re-serialized, re-parsed and
 * re-verified; only that output may be stored, never the submitted file.
 * Error values are machine codes: user-facing Persian text comes from the
 * phase-8 error catalog (ErrorMessages), not from here.
 */

declare(strict_types=1);

namespace JaamStoreCore\Media;

final class SvgSanitizer
{
	public const MAX_BYTES     = 262144; // 256KB (§4.3).
	public const MAX_DIMENSION = 2048;   // width/height/viewBox units (§4.3).
	// Transform scale bound (fix round 2, S2-7): a logo never needs to
	// scale its canvas by more than this; scale(1e9) is a raster bomb
	// behind a capped root, not artwork.
	public const MAX_SCALE = 100.0;

	/** Presence of any of these rejects the whole file (§4.4). */
	private const REJECT_ELEMENTS = [
		'script', 'foreignobject', 'iframe', 'embed', 'object', 'audio', 'video',
		'animate', 'animatetransform', 'animatemotion', 'animatecolor',
		'set', 'discard', 'mpath', 'feimage',
		'handler', 'listener',
	];

	/** Drawing elements that may remain. */
	private const ALLOWED_ELEMENTS = [
		'svg', 'g', 'defs', 'symbol', 'use', 'path', 'circle', 'ellipse', 'rect',
		'line', 'polyline', 'polygon', 'text', 'tspan', 'title', 'desc',
		'clippath', 'mask', 'pattern', 'lineargradient', 'radialgradient', 'stop',
		'marker', 'filter', 'fegaussianblur', 'feoffset', 'femerge', 'femergenode',
		'fecolormatrix', 'fecomposite', 'feflood', 'feblend', 'a',
	];

	/** Attributes that may remain (lowercase local names). */
	private const ALLOWED_ATTRS = [
		'id', 'class', 'transform', 'opacity', 'color', 'visibility', 'display',
		'overflow', 'fill', 'fill-opacity', 'fill-rule', 'stroke', 'stroke-width',
		'stroke-linecap', 'stroke-linejoin', 'stroke-dasharray', 'stroke-dashoffset',
		'stroke-miterlimit', 'stroke-opacity', 'clip-rule', 'clip-path', 'mask',
		'filter', 'd', 'cx', 'cy', 'r', 'rx', 'ry', 'x', 'y', 'x1', 'y1', 'x2', 'y2',
		'width', 'height', 'points', 'viewbox', 'preserveaspectratio', 'xmlns',
		'href', 'gradientunits', 'gradienttransform', 'spreadmethod', 'fx', 'fy',
		'stop-color', 'stop-opacity', 'offset', 'patternunits', 'patterntransform',
		'patterncontentunits', 'markerwidth', 'markerheight', 'refx', 'refy',
		'orient', 'markerunits', 'text-anchor', 'font-family', 'font-size',
		'font-weight', 'font-style', 'letter-spacing', 'dominant-baseline',
		'alignment-baseline', 'stddeviation', 'in', 'in2', 'result', 'mode',
		'operator', 'k1', 'k2', 'k3', 'k4', 'values', 'type', 'flood-color',
		'flood-opacity', 'clippathunits', 'maskunits', 'maskcontentunits',
		'role', 'aria-label', 'aria-hidden', 'focusable', 'xml:space',
		'pathlength', 'textlength', 'lengthadjust', 'startoffset', 'side',
	];

	/**
	 * Upload-context gate (§4.1). Pure decision so it is unit-testable
	 * without WordPress; the WP handler (panel save) supplies real
	 * capability checks and must call this before touching the file.
	 *
	 * @param string[] $capabilities Capabilities the current user holds.
	 */
	public static function authorize(string $context, array $capabilities): bool
	{
		if ('logo-field' !== $context) {
			return false; // Media library, product, category, banner: always no.
		}
		$has = static fn(string $cap): bool => in_array($cap, $capabilities, true);

		return $has('manage_options')
			|| ($has('jaam_upload_logo_svg') && $has('jaam_manage_storefront'));
	}

	/**
	 * @return array{ok: bool, svg: ?string, errors: string[], removed: string[]}
	 */
	public static function sanitize(string $svg): array
	{
		$fail = static fn(string $code): array => [
			'ok' => false, 'svg' => null, 'errors' => [$code], 'removed' => [],
		];

		if ('' === trim($svg)) {
			return $fail('empty');
		}
		if (strlen($svg) > self::MAX_BYTES) {
			return $fail('too_large');
		}
		// XXE / Billion Laughs: any DOCTYPE or ENTITY rejects the file,
		// before the parser ever sees it (§4.4). The byte check covers
		// UTF-8/ASCII and UTF-16LE/BE encodings (fix round 1, S-2: a
		// UTF-16 DOCTYPE previously slipped past the ASCII regex), and
		// the post-parse $doc->doctype check below is encoding-proof.
		// An XML comment that merely mentions <!DOCTYPE is not one
		// (S2-7 false positive): strip comments for the byte check.
		// The post-parse $doc->doctype check stays authoritative, and
		// a real DOCTYPE after a comment still matches below.
		$byte_check = (string) preg_replace('/<!--.*?-->/s', '', $svg);
		if (preg_match('/<!DOCTYPE|<!ENTITY/i', $byte_check)
			|| str_contains($svg, self::utf16('<!DOCTYPE', false))
			|| str_contains($svg, self::utf16('<!DOCTYPE', true))
			|| str_contains($svg, self::utf16('<!ENTITY', false))
			|| str_contains($svg, self::utf16('<!ENTITY', true))) {
			return $fail('doctype_forbidden');
		}

		$doc = self::parse($svg);
		if (null === $doc || null === $doc->documentElement) {
			return $fail('malformed_xml');
		}
		if (null !== $doc->doctype) {
			return $fail('doctype_forbidden');
		}
		$root = $doc->documentElement;
		if ('svg' !== strtolower($root->localName ?? $root->nodeName)) {
			return $fail('root_not_svg'); // Content sniffing, not extension/MIME.
		}
		// Root namespace: a foreign namespace (e.g. XHTML) is not an SVG
		// logo and rejects; a missing namespace is normalized by adding
		// the SVG xmlns so the stored file renders as <img>, reported
		// in `removed` as 'xmlns-added' (never silent).
		$root_ns = $root->namespaceURI ?? '';
		if ('' !== $root_ns && 'http://www.w3.org/2000/svg' !== $root_ns) {
			return $fail('root_namespace_invalid');
		}
		$removed = [];
		if ('' === $root_ns && !$root->hasAttribute('xmlns')) {
			$root->setAttribute('xmlns', 'http://www.w3.org/2000/svg');
			$removed[] = 'xmlns-added';
		}
		// Comment/PI outside the root (e.g. an xml-stylesheet PI) never
		// reach the stored output; report the drop like inner ones.
		foreach ($doc->childNodes ?? [] as $sibling) {
			if ($sibling === $root) {
				continue;
			}
			if (XML_COMMENT_NODE === $sibling->nodeType) {
				$removed[] = 'comment';
			} elseif (XML_PI_NODE === $sibling->nodeType) {
				$removed[] = 'processing-instruction';
			}
		}

		$dimension_error = self::check_dimensions($root)
			?? self::check_element_dimensions($root);
		if (null !== $dimension_error) {
			return $fail($dimension_error);
		}

		$error = self::walk($root, $removed);
		if (null !== $error) {
			return $fail($error);
		}
		// Shadow-tree accumulation (S4-3): use/symbol/pattern
		// references multiply the referencing element's scale/font
		// by the referenced subtree's, outside the DOM ancestor
		// chain walk() caps.
		$error = self::check_shadow_accumulation($root);
		if (null !== $error) {
			return $fail($error);
		}

		$clean = $doc->saveXML($root);
		if (false === $clean || '' === $clean) {
			return $fail('serialize_failed');
		}

		// Re-parse and re-verify the exact bytes that would be stored.
		$verify = self::parse($clean);
		if (null === $verify || null === $verify->documentElement
			|| 'svg' !== strtolower($verify->documentElement->localName ?? '')) {
			return $fail('verify_failed');
		}
		$recheck_removed = [];
		if (null !== self::walk($verify->documentElement, $recheck_removed)
			|| null !== self::check_shadow_accumulation($verify->documentElement)) {
			return $fail('verify_failed');
		}

		return ['ok' => true, 'svg' => $clean, 'errors' => [], 'removed' => $removed];
	}

	/**
	 * Atomic replacement (§4.3): the previous logo survives any failure.
	 * Writes a temp file in the target directory, then rename()s over the
	 * target; never delete-then-upload.
	 *
	 * Fix round 1 (S-3): the input is re-sanitized here and only the
	 * verified-clean output is written (a caller passing raw upload
	 * bytes cannot store them); the byte count written is checked so a
	 * partial write (full disk) never replaces the previous logo.
	 *
	 * Fix round 2 (S2-4): the final mode is CLAMPED, not preserved —
	 * `(previous & 0664) | 0644`. A legacy 0600 logo becomes
	 * web-readable 0644 instead of 403ing forever on split-user
	 * hosts, a 0777 logo loses world-write/exec, and a deliberate
	 * group-writable 0664 stays 0664. A NUL byte or directory target
	 * returns false (no ValueError, no leaked rename warning), and
	 * the directory is fsynced after rename so the replacement itself
	 * is durable across a crash, not only the file bytes.
	 */
	public static function write_atomically(string $target_path, string $clean_svg): bool
	{
		if ('' === $target_path || str_contains($target_path, "\0")
			|| is_dir($target_path)) {
			return false; // Invalid target: false, never ValueError/warning.
		}
		$verified = self::sanitize($clean_svg);
		if (!$verified['ok'] || null === $verified['svg']) {
			return false;
		}
		$bytes = $verified['svg'];

		$dir = dirname($target_path);
		if (!is_dir($dir) || !is_writable($dir)) {
			return false;
		}
		$tmp = tempnam($dir, '.jaam-logo-');
		if (false === $tmp) {
			return false;
		}
		$handle = fopen($tmp, 'wb');
		if (false === $handle) {
			@unlink($tmp);
			return false;
		}
		$written = 0;
		$length  = strlen($bytes);
		while ($written < $length) {
			$chunk = fwrite($handle, substr($bytes, $written));
			if (false === $chunk || 0 === $chunk) {
				break;
			}
			$written += $chunk;
		}
		$flushed = fflush($handle);
		if (function_exists('fsync')) {
			@fsync($handle);
		}
		fclose($handle);
		if (!$flushed || $written !== $length) {
			@unlink($tmp); // Partial write: previous logo stays.
			return false;
		}
		$previous_mode = file_exists($target_path)
			? (int) fileperms($target_path) & 0777
			: 0644;
		$mode = ($previous_mode & 0664) | 0644; // Clamp (S2-4), see above.
		if (!chmod($tmp, $mode)) {
			@unlink($tmp);
			return false;
		}
		if (!@rename($tmp, $target_path)) {
			@unlink($tmp);
			return false;
		}
		// Durability of the rename itself: fsync the directory entry.
		// Best-effort — some filesystems refuse directory fsync, and
		// the logo is already correctly in place either way.
		if (function_exists('fsync')) {
			$dir_handle = @fopen($dir, 'r');
			if (false !== $dir_handle) {
				@fsync($dir_handle);
				fclose($dir_handle);
			}
		}

		return true;
	}

	/** Encode an ASCII needle as UTF-16LE/BE bytes for the DOCTYPE check. */
	private static function utf16(string $ascii, bool $big_endian): string
	{
		$out = '';
		foreach (str_split($ascii) as $char) {
			$out .= $big_endian ? "\0" . $char : $char . "\0";
		}
		return $out;
	}

	private static function parse(string $xml): ?\DOMDocument
	{
		$previous = libxml_use_internal_errors(true);
		$doc      = new \DOMDocument();
		// No network, no entity expansion, no DTD loading.
		$ok = $doc->loadXML($xml, LIBXML_NONET | LIBXML_COMPACT);
		libxml_clear_errors();
		libxml_use_internal_errors($previous);

		return $ok ? $doc : null;
	}

	/**
	 * One length parser for root and elements (fix round 3, S3-3).
	 * The full numeric grammar browsers accept is parsed — sign,
	 * `.5`, exponent (`1e5`) — and absolute units are converted to px
	 * (in/cm/mm/q/pt/pc) BEFORE the cap, so `2000in` cannot hide
	 * behind a small-looking number. Percent and relative units are
	 * reported separately for the caller to cap or refuse; anything
	 * unparseable returns null and callers fail closed (never the old
	 * regex-miss `continue` that stored `width="1e5"` verbatim).
	 *
	 * @return array{kind: string, value: float, unit: string}|null kind: px|percent|relative|keyword
	 */
	private static function parse_length(string $raw): ?array
	{
		$value = trim($raw);
		if (preg_match('/^[a-z][a-z\-]*$/i', $value)) {
			return ['kind' => 'keyword', 'value' => 0.0, 'unit' => ''];
		}
		if (!preg_match(
			'/^([+-]?(?:\d+(?:\.\d*)?|\.\d+)(?:[eE][+-]?\d+)?)(%|[a-z]+)?$/i',
			$value,
			$m
		)) {
			return null;
		}
		$number = (float) $m[1];
		if (!is_finite($number)) {
			return null;
		}
		$unit = strtolower($m[2] ?? '');
		$absolute = [
			'' => 1.0, 'px' => 1.0, 'in' => 96.0, 'cm' => 96.0 / 2.54,
			'mm' => 96.0 / 25.4, 'q' => 96.0 / 101.6,
			'pt' => 96.0 / 72.0, 'pc' => 16.0,
		];
		if (isset($absolute[$unit])) {
			return ['kind' => 'px', 'value' => $number * $absolute[$unit], 'unit' => $unit];
		}
		if ('%' === $unit) {
			return ['kind' => 'percent', 'value' => $number, 'unit' => '%'];
		}
		if (in_array($unit, ['em', 'rem', 'ex', 'ch', 'vw', 'vh',
			'vmin', 'vmax', 'svw', 'svh', 'lvw', 'lvh', 'dvw', 'dvh',
			'lh', 'rlh'], true)) {
			return ['kind' => 'relative', 'value' => $number, 'unit' => $unit];
		}
		return null; // Unknown unit: fail closed.
	}

	/** Plain SVG number (sign/.5/exponent), or null when malformed. */
	private static function parse_number(string $raw): ?float
	{
		$value = trim($raw);
		if (!preg_match('/^[+-]?(?:\d+(?:\.\d*)?|\.\d+)(?:[eE][+-]?\d+)?$/', $value)) {
			return null;
		}
		$number = (float) $value;
		return is_finite($number) ? $number : null;
	}

	private static function check_dimensions(\DOMElement $root): ?string
	{
		foreach (['width', 'height'] as $attr) {
			if (!$root->hasAttribute($attr)) {
				continue;
			}
			$length = self::parse_length($root->getAttribute($attr));
			if (null === $length || 'keyword' === $length['kind']
				|| 'relative' === $length['kind']) {
				// em/vw/auto/...: relative to an unknown viewport,
				// no silent rewrite (root contract since round 2).
				return 'dimension_invalid';
			}
			if ($length['value'] <= 0.0) {
				return 'dimension_invalid'; // width/height=0 is no logo.
			}
			$cap = 'percent' === $length['kind'] ? 100.0 : self::MAX_DIMENSION;
			if ($length['value'] > $cap) {
				return 'dimension_too_large';
			}
		}

		if ($root->hasAttribute('viewBox')) {
			$parts = preg_split('/[\s,]+/', trim($root->getAttribute('viewBox')));
			if (false === $parts || 4 !== count($parts)) {
				return 'dimension_invalid';
			}
			$numbers = [];
			foreach ($parts as $part) {
				$number = self::parse_number($part);
				if (null === $number) {
					return 'dimension_invalid';
				}
				$numbers[] = $number;
			}
			if ($numbers[2] <= 0 || $numbers[3] <= 0) {
				return 'dimension_invalid';
			}
			if ($numbers[2] > self::MAX_DIMENSION
				|| $numbers[3] > self::MAX_DIMENSION
				|| abs($numbers[0]) > self::MAX_DIMENSION
				|| abs($numbers[1]) > self::MAX_DIMENSION) {
				return 'dimension_too_large';
			}
		}

		return null;
	}

	/**
	 * Dimension cap for non-root elements (S2-7, grammar-closed in
	 * S3-3): width/height (rect, use, pattern, mask, filter),
	 * markerWidth/Height, r/rx/ry and textLength obey MAX_DIMENSION
	 * after unit conversion; percent is capped at 100; relative
	 * units (em/vw/...) and keywords on geometry fail closed because
	 * their px value depends on a viewport/font the cap cannot see.
	 * font-size/stroke-width/letter-spacing use the same parser
	 * (relative font units capped at 10x, percent font at 1000%).
	 * Transform scale is capped cumulatively along the ancestor
	 * chain ($ancestor_scale), matrix shear/translate and
	 * stdDeviation/dx/dy are bounded too.
	 */
	private static function check_element_dimensions(
		\DOMElement $el,
		float $ancestor_scale = 1.0,
		float $ancestor_font = 16.0,
		float $root_font = 16.0,
		?float $own_font = null
	): ?string {
		$own_font ??= self::font_size_effective($el, $ancestor_font, $root_font);
		foreach (['width', 'height', 'markerWidth', 'markerHeight',
			'r', 'rx', 'ry', 'textLength'] as $attr) {
			if (!$el->hasAttribute($attr)) {
				continue;
			}
			$length = self::parse_length($el->getAttribute($attr));
			if (null === $length || 'keyword' === $length['kind']
				|| 'relative' === $length['kind']) {
				return 'dimension_invalid';
			}
			$zero_invalid = in_array($attr, ['width', 'height', 'r'], true);
			if ($length['value'] < 0.0
				|| (0.0 === $length['value'] && $zero_invalid)) {
				return 'dimension_invalid';
			}
			// Filter/mask regions legitimately exceed 100% (the SVG
			// default filter region is 120%); cap those at 1000%.
			$element = strtolower($el->localName ?? $el->nodeName);
			$cap = 'percent' === $length['kind']
				? (in_array($element, ['filter', 'mask'], true)
					&& in_array($attr, ['width', 'height'], true) ? 1000.0 : 100.0)
				: self::MAX_DIMENSION;
			if ($length['value'] > $cap) {
				return 'dimension_too_large';
			}
		}
		// A giant font/stroke is the same raster bomb in other clothes.
		// Relative font sizes ACCUMULATE down the ancestor chain
		// (S4-3): six nested 10em / 1000% or thirty `larger` each
		// passed the single-value cap while the effective size was
		// astronomical. The effective px size is capped, and
		// em-based stroke/letter-spacing is judged against the
		// accumulated font it multiplies.
		if ($own_font > self::MAX_DIMENSION) {
			return 'dimension_too_large';
		}
		foreach (['font-size', 'stroke-width', 'letter-spacing'] as $attr) {
			if (!$el->hasAttribute($attr)) {
				continue;
			}
			$raw = trim($el->getAttribute($attr));
			if ('font-size' === $attr && in_array(strtolower($raw), [
				'xx-small', 'x-small', 'small', 'medium', 'large',
				'x-large', 'xx-large', 'smaller', 'larger',
			], true)) {
				continue; // Effective size already capped above.
			}
			if ('letter-spacing' === $attr && 'normal' === strtolower($raw)) {
				continue;
			}
			$length = self::parse_length($raw);
			if (null === $length || 'keyword' === $length['kind']) {
				return 'dimension_invalid';
			}
			$cap = 'percent' === $length['kind']
				? ('font-size' === $attr ? 1000.0 : 100.0)
				: ('relative' === $length['kind'] ? 10.0 : self::MAX_DIMENSION);
			if (abs($length['value']) > $cap) {
				return 'dimension_too_large';
			}
			if ('letter-spacing' !== $attr && $length['value'] < 0.0) {
				return 'dimension_invalid';
			}
			if ('font-size' !== $attr && 'relative' === $length['kind']) {
				$base = 'rem' === $length['unit'] ? $root_font : $own_font;
				if (abs($length['value']) * $base > self::MAX_DIMENSION) {
					return 'dimension_too_large';
				}
			}
			if ('letter-spacing' === $attr && 'percent' === $length['kind']
				&& abs($length['value']) / 100.0 * $own_font > self::MAX_DIMENSION) {
				return 'dimension_too_large';
			}
		}
		if ($el->hasAttribute('stroke-miterlimit')) {
			$limit = self::parse_number($el->getAttribute('stroke-miterlimit'));
			if (null === $limit || $limit < 1.0) {
				return 'dimension_invalid';
			}
			if ($limit > 100.0) {
				return 'dimension_too_large'; // Miter spike = limit x stroke.
			}
		}
		// Filter primitives: blur radius and offset are raster work.
		if ($el->hasAttribute('stdDeviation')) {
			$parts = preg_split('/[\s,]+/', trim($el->getAttribute('stdDeviation')));
			if (false === $parts || count($parts) > 2) {
				return 'dimension_invalid';
			}
			foreach ($parts as $part) {
				$deviation = self::parse_number($part);
				if (null === $deviation || $deviation < 0.0) {
					return 'dimension_invalid';
				}
				if ($deviation > self::MAX_DIMENSION) {
					return 'dimension_too_large';
				}
			}
		}
		foreach (['dx', 'dy'] as $attr) {
			if (!$el->hasAttribute($attr)) {
				continue;
			}
			$length = self::parse_length($el->getAttribute($attr));
			if (null === $length || 'px' !== $length['kind']) {
				return 'dimension_invalid';
			}
			if (abs($length['value']) > self::MAX_DIMENSION) {
				return 'dimension_too_large';
			}
		}
		foreach (['transform', 'gradientTransform', 'patternTransform'] as $attr) {
			if (!$el->hasAttribute($attr)) {
				continue;
			}
			$parsed = self::parse_transform($el->getAttribute($attr));
			if (null === $parsed) {
				return 'dimension_invalid';
			}
			if (null !== $parsed['error']) {
				return $parsed['error'];
			}
			// Cumulative cap: nested scale(100) x6 is a 10^12 canvas
			// behind a capped root, not artwork (S3-3).
			if ($ancestor_scale * $parsed['scale'] > self::MAX_SCALE) {
				return 'dimension_too_large';
			}
		}
		return null;
	}

	/**
	 * Scale factor of an element's own transforms (1.0 when absent):
	 * transform, patternTransform and gradientTransform all multiply
	 * the content they apply to (S4-3: patternTransform scale(100)
	 * over content scale(100) was an effective 10000 the DOM chain
	 * never multiplied).
	 */
	private static function element_transform_factor(\DOMElement $el): float
	{
		$factor = 1.0;
		foreach (['transform', 'patternTransform', 'gradientTransform'] as $attr) {
			if (!$el->hasAttribute($attr)) {
				continue;
			}
			$parsed = self::parse_transform($el->getAttribute($attr));
			if (null !== $parsed) {
				$factor *= $parsed['scale'];
			}
		}
		return $factor;
	}

	/**
	 * Effective font size in px for an element, given the inherited
	 * size and the root size (S4-3). em/ex/ch/%/larger/smaller
	 * multiply the inherited size and therefore accumulate; rem
	 * multiplies the root; absolute lengths and size keywords set
	 * it; viewport units are estimated against the dimension cap
	 * (fail-safe upper bound). No font-size attribute inherits.
	 * Invalid values inherit here and are rejected by
	 * check_element_dimensions().
	 */
	private static function font_size_effective(
		\DOMElement $el,
		float $ancestor_font,
		float $root_font
	): float {
		if (!$el->hasAttribute('font-size')) {
			return $ancestor_font;
		}
		$raw = strtolower(trim($el->getAttribute('font-size')));
		$keywords = [
			'xx-small' => 9.0, 'x-small' => 10.0, 'small' => 13.0,
			'medium' => 16.0, 'large' => 18.0, 'x-large' => 24.0,
			'xx-large' => 32.0,
		];
		if (isset($keywords[$raw])) {
			return $keywords[$raw];
		}
		if ('larger' === $raw) {
			return $ancestor_font * 1.2;
		}
		if ('smaller' === $raw) {
			return $ancestor_font / 1.2;
		}
		$length = self::parse_length($raw);
		if (null === $length || 'keyword' === $length['kind']) {
			return $ancestor_font;
		}
		if ('px' === $length['kind']) {
			return max(0.0, $length['value']);
		}
		if ('percent' === $length['kind']) {
			return $ancestor_font * $length['value'] / 100.0;
		}
		// Relative units.
		switch ($length['unit']) {
			case 'rem':
				return $root_font * $length['value'];
			case 'em':
			case 'ex':
			case 'ch':
				return $ancestor_font * $length['value'];
			case 'lh':
			case 'rlh':
				return $ancestor_font * 1.2 * $length['value'];
			default: // vw/vh/vmin/vmax and small/large variants.
				return self::MAX_DIMENSION * $length['value'] / 100.0;
		}
	}

	/**
	 * Elements this element pulls in by reference: <use> and
	 * gradient/pattern href inheritance, plus url(#id) paint/clip/
	 * mask/filter references. Their content renders in this
	 * element's shadow tree, inheriting its scale and font.
	 *
	 * @param array<string, \DOMElement> $ids
	 * @return \DOMElement[]
	 */
	private static function reference_targets(\DOMElement $el, array $ids): array
	{
		$targets = [];
		$name = strtolower($el->localName ?? $el->nodeName);
		if (in_array($name, ['use', 'lineargradient', 'radialgradient',
			'pattern', 'symbol'], true)) {
			foreach (['href', 'xlink:href'] as $attr) {
				$value = trim($el->getAttribute($attr));
				if (1 === preg_match('/^#([A-Za-z_][A-Za-z0-9_.\-]*)$/', $value, $m)
					&& isset($ids[$m[1]])) {
					$targets[] = $ids[$m[1]];
				}
			}
		}
		foreach (['fill', 'stroke', 'clip-path', 'mask', 'filter'] as $attr) {
			$value = $el->getAttribute($attr);
			if ('' !== $value
				&& preg_match_all('/url\(\s*#([A-Za-z_][A-Za-z0-9_.\-]*)\s*\)/', $value, $mm)) {
				foreach ($mm[1] as $id) {
					if (isset($ids[$id])) {
						$targets[] = $ids[$id];
					}
				}
			}
		}
		return $targets;
	}

	/**
	 * Largest scale multiplier inside a referenced subtree, relative
	 * to the referencing element (S4-3): own transforms times the
	 * largest child/reference multiplier, recursively, with cycle
	 * detection (a use cycle is refused, never recursed forever).
	 *
	 * @param array<string, \DOMElement> $ids
	 * @param array<int, bool> $stack
	 * @param array<int, float> $memo
	 */
	private static function subtree_max_scale(
		\DOMElement $el,
		array $ids,
		array $stack,
		array &$memo
	): float {
		$key = spl_object_id($el);
		if (isset($stack[$key])) {
			return INF; // Reference cycle: fail closed.
		}
		if (isset($memo[$key])) {
			return $memo[$key];
		}
		$stack[$key] = true;
		$best = 1.0;
		foreach ($el->childNodes ?? [] as $child) {
			if (XML_ELEMENT_NODE === $child->nodeType) {
				$best = max($best,
					self::subtree_max_scale($child, $ids, $stack, $memo));
			}
		}
		foreach (self::reference_targets($el, $ids) as $target) {
			$best = max($best,
				self::subtree_max_scale($target, $ids, $stack, $memo));
		}
		$result = self::element_transform_factor($el) * $best;
		if (is_finite($result)) {
			$memo[$key] = $result;
		}
		return $result;
	}

	/**
	 * Largest effective font size inside a referenced subtree when
	 * it inherits $inherited_font from the referencing element
	 * (S4-3 shadow font accumulation), cycle-safe.
	 *
	 * @param array<string, \DOMElement> $ids
	 * @param array<int, bool> $stack
	 */
	private static function subtree_max_font(
		\DOMElement $el,
		float $inherited_font,
		float $root_font,
		array $ids,
		array $stack
	): float {
		$key = spl_object_id($el);
		if (isset($stack[$key])) {
			return INF;
		}
		$stack[$key] = true;
		$own = self::font_size_effective($el, $inherited_font, $root_font);
		$best = $own;
		foreach ($el->childNodes ?? [] as $child) {
			if (XML_ELEMENT_NODE === $child->nodeType) {
				$best = max($best, self::subtree_max_font(
					$child, $own, $root_font, $ids, $stack
				));
			}
		}
		foreach (self::reference_targets($el, $ids) as $target) {
			$best = max($best, self::subtree_max_font(
				$target, $own, $root_font, $ids, $stack
			));
		}
		return $best;
	}

	/**
	 * Shadow-tree accumulation cap (S4-3): every reference site is
	 * judged by referencing-element scale/font times the referenced
	 * subtree's own accumulation. The DOM walk alone saw
	 * <g transform=scale(100)><use href=#b/></g> and #b's inner
	 * scale(100) as two legal 100s; rendered, they are 10000.
	 * Symbol chains and pattern/gradient/clip/mask/filter
	 * references take the same path. Returns an error code or null.
	 */
	private static function check_shadow_accumulation(\DOMElement $root): ?string
	{
		$ids = [];
		$collect = static function (\DOMNode $node) use (&$collect, &$ids): void {
			if ($node instanceof \DOMElement) {
				$id = trim($node->getAttribute('id'));
				if ('' !== $id && !isset($ids[$id])) {
					$ids[$id] = $node;
				}
			}
			foreach ($node->childNodes ?? [] as $child) {
				$collect($child);
			}
		};
		$collect($root);
		$root_font = self::font_size_effective($root, 16.0, 16.0);
		$memo = [];
		$visit = function (
			\DOMElement $el,
			float $ancestor_scale,
			float $ancestor_font
		) use (&$visit, $ids, $root_font, &$memo): ?string {
			$scale = $ancestor_scale * self::element_transform_factor($el);
			$font = self::font_size_effective($el, $ancestor_font, $root_font);
			if ($scale > self::MAX_SCALE || $font > self::MAX_DIMENSION) {
				return 'dimension_too_large';
			}
			foreach (self::reference_targets($el, $ids) as $target) {
				if ($scale * self::subtree_max_scale($target, $ids, [], $memo)
					> self::MAX_SCALE) {
					return 'dimension_too_large';
				}
				if (self::subtree_max_font($target, $font, $root_font, $ids, [])
					> self::MAX_DIMENSION) {
					return 'dimension_too_large';
				}
			}
			foreach ($el->childNodes ?? [] as $child) {
				if (XML_ELEMENT_NODE === $child->nodeType) {
					$error = $visit($child, $scale, $font);
					if (null !== $error) {
						return $error;
					}
				}
			}
			return null;
		};
		return $visit($root, 1.0, 16.0);
	}

	/**
	 * Parse a transform list fully (S3-3): every function must be a
	 * known SVG transform with well-formed numeric arguments, or the
	 * file is refused — the old regex only looked at scale()/matrix()
	 * a/d, so matrix shear (b/c = 1e9), translate(1e9) and unknown
	 * functions were stored verbatim. Returns the composed scale
	 * factor (max singular value) for the cumulative cap.
	 *
	 * @return array{scale: float, error: ?string}|null null = malformed
	 */
	private static function parse_transform(string $transform): ?array
	{
		$rest = trim($transform);
		if ('' === $rest) {
			return ['scale' => 1.0, 'error' => null];
		}
		$scale = 1.0;
		while ('' !== $rest) {
			if (!preg_match('/^([a-zA-Z]+)\s*\(\s*([^)]*)\)\s*,?\s*/', $rest, $m)) {
				return null;
			}
			$name = strtolower($m[1]);
			$args = '' === trim($m[2])
				? []
				: (preg_split('/[\s,]+/', trim($m[2])) ?: []);
			$rest = substr($rest, strlen($m[0]));
			$numbers = [];
			$units = [];
			foreach ($args as $arg) {
				// translate/matrix offsets may carry absolute units;
				// scale/rotate/skew factors must be unitless numbers.
				$length = self::parse_length($arg);
				if (null === $length || 'px' !== $length['kind']) {
					return null;
				}
				$numbers[] = $length['value'];
				$units[] = $length['unit'];
			}
			$unitless = static function (array $indexes) use ($units): bool {
				foreach ($indexes as $index) {
					if (isset($units[$index]) && '' !== $units[$index]) {
						return false;
					}
				}
				return true;
			};
			switch ($name) {
				case 'scale':
					if (count($numbers) < 1 || count($numbers) > 2
						|| !$unitless([0, 1])) {
						return null;
					}
					$factor = max(abs($numbers[0]), abs($numbers[1] ?? $numbers[0]));
					if ($factor > self::MAX_SCALE) {
						return ['scale' => $factor, 'error' => 'dimension_too_large'];
					}
					$scale *= $factor;
					break;
				case 'matrix':
					if (6 !== count($numbers) || !$unitless([0, 1, 2, 3])) {
						return null;
					}
					[$a, $b, $c, $d, $e, $f] = $numbers;
					// Largest singular value: shear counts, not only a/d.
					$trace = $a * $a + $b * $b + $c * $c + $d * $d;
					$det = $a * $d - $b * $c;
					$factor = sqrt(max(0.0,
						($trace + sqrt(max(0.0, $trace * $trace - 4 * $det * $det))) / 2));
					if ($factor > self::MAX_SCALE
						|| abs($e) > self::MAX_DIMENSION
						|| abs($f) > self::MAX_DIMENSION) {
						return ['scale' => $factor, 'error' => 'dimension_too_large'];
					}
					$scale *= $factor;
					break;
				case 'translate':
					if (count($numbers) < 1 || count($numbers) > 2) {
						return null;
					}
					foreach ($numbers as $offset) {
						if (abs($offset) > self::MAX_DIMENSION) {
							return ['scale' => 1.0, 'error' => 'dimension_too_large'];
						}
					}
					break;
				case 'rotate':
					if (!in_array(count($numbers), [1, 3], true)
						|| !$unitless([0])) {
						return null;
					}
					foreach (array_slice($numbers, 1) as $center) {
						if (abs($center) > self::MAX_DIMENSION) {
							return ['scale' => 1.0, 'error' => 'dimension_too_large'];
						}
					}
					break;
				case 'skewx':
				case 'skewy':
					if (1 !== count($numbers) || !$unitless([0])) {
						return null;
					}
					$factor = abs(tan(deg2rad($numbers[0])));
					if (!is_finite($factor) || $factor > self::MAX_SCALE) {
						return ['scale' => $factor, 'error' => 'dimension_too_large'];
					}
					$scale *= max(1.0, $factor);
					break;
				default:
					return null; // Unknown transform function: refuse.
			}
			if ($scale > self::MAX_SCALE) {
				return ['scale' => $scale, 'error' => 'dimension_too_large'];
			}
		}
		return ['scale' => $scale, 'error' => null];
	}

	/**
	 * Depth-first whitelist walk. Returns an error code to reject the
	 * whole file, or null after cleaning in place.
	 *
	 * @param string[] $removed
	 */
	private static function walk(
		\DOMNode $node,
		array &$removed,
		bool $is_root = true,
		float $ancestor_scale = 1.0,
		float $ancestor_font = 16.0,
		?float $root_font = null
	): ?string {
		if ($is_root && $node instanceof \DOMElement) {
			// The root's own transform seeds the cumulative scale
			// cap, and its font-size seeds relative accumulation.
			$ancestor_scale *= self::element_transform_factor($node);
			$root_font = self::font_size_effective($node, 16.0, 16.0);
			$ancestor_font = $root_font;
			$dimension_error = self::check_element_dimensions(
				$node, 1.0, 16.0, $root_font, $root_font
			);
			if (null !== $dimension_error) {
				return $dimension_error;
			}
		}
		$root_font ??= 16.0;
		// Snapshot: the tree mutates during the walk.
		$children = [];
		foreach ($node->childNodes ?? [] as $child) {
			$children[] = $child;
		}

		foreach ($children as $child) {
			if (XML_COMMENT_NODE === $child->nodeType || XML_PI_NODE === $child->nodeType) {
				$removed[] = XML_COMMENT_NODE === $child->nodeType ? 'comment' : 'processing-instruction';
				$node->removeChild($child);
				continue;
			}
			if (XML_ELEMENT_NODE !== $child->nodeType) {
				continue; // Text/CDATA inside title/desc/text stays.
			}

			/** @var \DOMElement $child */
			$name = strtolower($child->localName ?? $child->nodeName);
			if (in_array($name, self::REJECT_ELEMENTS, true)) {
				return 'element_forbidden:' . $name;
			}
			if ('style' === $name) {
				$css = $child->textContent;
				if (self::css_is_dangerous($css)) {
					return 'style_forbidden';
				}
				$removed[] = 'element:style';
				$node->removeChild($child);
				continue;
			}
			$child_ns = $child->namespaceURI ?? '';
			if ('' !== $child_ns && 'http://www.w3.org/2000/svg' !== $child_ns
				&& !in_array($name, self::REJECT_ELEMENTS, true)) {
				// Foreign-namespace element: not drawing content. A
				// dangerous descendant still rejects the whole file.
				$nested = self::find_forbidden($child);
				if (null !== $nested) {
					return $nested;
				}
				$removed[] = 'element:' . $name;
				$node->removeChild($child);
				continue;
			}
			if ('svg' === $name || 'symbol' === $name) {
				// Nested <svg>/<symbol> dimensions obey the same cap as
				// the root (§4.3); an oversized inner canvas rejects.
				$dimension_error = self::check_dimensions($child);
				if (null !== $dimension_error) {
					return $dimension_error;
				}
			}
			// Every other canvas-like element obeys the same cap
			// (S2-7): <rect>/<use>/<pattern>/<marker>/<filter> width
			// 99999 behind a capped root is still a raster bomb.
			$child_font = self::font_size_effective(
				$child, $ancestor_font, $root_font
			);
			$dimension_error = self::check_element_dimensions(
				$child, $ancestor_scale, $ancestor_font, $root_font, $child_font
			);
			if (null !== $dimension_error) {
				return $dimension_error;
			}
			if (!in_array($name, self::ALLOWED_ELEMENTS, true)) {
				// A dangerous descendant inside an unknown wrapper still
				// rejects the file; check before dropping the subtree.
				$nested = self::find_forbidden($child);
				if (null !== $nested) {
					return $nested;
				}
				$removed[] = 'element:' . $name;
				$node->removeChild($child);
				continue;
			}

			$error = self::clean_attrs($child, $removed);
			if (null !== $error) {
				return $error;
			}
			$error = self::walk(
				$child,
				$removed,
				false,
				$ancestor_scale * self::element_transform_factor($child),
				$child_font,
				$root_font
			);
			if (null !== $error) {
				return $error;
			}
		}

		if ($is_root && $node instanceof \DOMElement) {
			return self::clean_attrs($node, $removed);
		}

		return null;
	}

	private static function find_forbidden(\DOMNode $node): ?string
	{
		// The unknown element itself may carry the dangerous attribute
		// (e.g. <image href="https://...">), not only its descendants.
		if ($node instanceof \DOMElement) {
			foreach ($node->attributes ?? [] as $attr) {
				$attr_name = strtolower($attr->localName ?? $attr->nodeName);
				if (str_starts_with($attr_name, 'on')) {
					return 'event_handler_forbidden';
				}
				if ('href' === $attr_name
					&& !preg_match('/^#[A-Za-z_][A-Za-z0-9_.\-]*$/', trim($attr->nodeValue ?? ''))) {
					return 'href_forbidden';
				}
				if ('style' === $attr_name && self::css_is_dangerous($attr->nodeValue ?? '')) {
					return 'style_forbidden';
				}
			}
		}
		foreach ($node->childNodes ?? [] as $child) {
			if (XML_ELEMENT_NODE === $child->nodeType) {
				$name = strtolower($child->localName ?? $child->nodeName);
				if (in_array($name, self::REJECT_ELEMENTS, true)) {
					return 'element_forbidden:' . $name;
				}
				foreach ($child->attributes ?? [] as $attr) {
					$attr_name = strtolower($attr->localName ?? $attr->nodeName);
					if (str_starts_with($attr_name, 'on')) {
						return 'event_handler_forbidden';
					}
					if ('href' === $attr_name
						&& !preg_match('/^#[A-Za-z_][A-Za-z0-9_.\-]*$/', trim($attr->nodeValue ?? ''))) {
						return 'href_forbidden';
					}
					if ('style' === $attr_name && self::css_is_dangerous($attr->nodeValue ?? '')) {
						return 'style_forbidden';
					}
				}
				if ('style' === $name && self::css_is_dangerous($child->textContent)) {
					return 'style_forbidden';
				}
				$nested = self::find_forbidden($child);
				if (null !== $nested) {
					return $nested;
				}
			}
		}

		return null;
	}

	/**
	 * @param string[] $removed
	 */
	private static function clean_attrs(\DOMElement $el, array &$removed): ?string
	{

		$attrs = [];
		foreach ($el->attributes ?? [] as $attr) {
			$attrs[] = $attr;
		}

		foreach ($attrs as $attr) {
			$raw_name = $attr->nodeName;
			$name     = strtolower($attr->localName ?? $raw_name);
			$value    = $attr->nodeValue ?? '';

			if (str_starts_with($name, 'on')) {
				return 'event_handler_forbidden';
			}
			if ('style' === $name) {
				if (self::css_is_dangerous($value)) {
					return 'style_forbidden';
				}
				$removed[] = 'attr:style';
				$el->removeAttributeNode($attr);
				continue;
			}
			if ('href' === $name) {
				// <use>, <a>, image-like refs: in-document fragment only.
				if (!preg_match('/^#[A-Za-z_][A-Za-z0-9_.\-]*$/', trim($value))) {
					return 'href_forbidden';
				}
				continue;
			}
			if (!in_array($name, self::ALLOWED_ATTRS, true)
				&& 'xlink:href' !== strtolower($raw_name)
				&& !str_starts_with(strtolower($raw_name), 'xmlns:')) {
				$removed[] = 'attr:' . $name;
				$el->removeAttributeNode($attr);
				continue;
			}
			if (preg_match('/(?:javascript|vbscript|data)\s*:/i', $value)
				|| preg_match('/expression\s*\(/i', $value)) {
				return 'attr_value_forbidden';
			}
			if (str_contains($value, '\\') && self::css_is_dangerous($value)) {
				return 'attr_value_forbidden'; // CSS-escaped url()/scheme.
			}
			if (preg_match_all('/url\(\s*([^)]*)\)/i', $value, $urls)) {
				foreach ($urls[1] as $target) {
					$target = trim($target, " \t\n\r\"'");
					if (!preg_match('/^#[A-Za-z_][A-Za-z0-9_.\-]*$/', $target)) {
						return 'url_forbidden'; // fill/stroke/filter/clip/mask refs.
					}
				}
			}
			if (in_array($name, ['fill', 'stroke', 'stop-color', 'flood-color', 'color'], true)
				&& !self::color_is_valid(trim($value))) {
				$removed[] = 'attr:' . $name;
				$el->removeAttributeNode($attr);
				continue;
			}
			if ('id' === $name && !preg_match('/^[A-Za-z_][A-Za-z0-9_.\-]*$/', trim($value))) {
				$removed[] = 'attr:id';
				$el->removeAttributeNode($attr);
				continue;
			}
			if ('class' === $name && !preg_match('/^[A-Za-z0-9_\- ]+$/', trim($value))) {
				$removed[] = 'attr:class';
				$el->removeAttributeNode($attr);
				continue;
			}
		}

		return null;
	}

	/** Decode CSS escapes so '@\\69mport' cannot hide from the checks. */
	private static function css_unescape(string $css): string
	{
		$css = (string) preg_replace('#/\*.*?\*/#s', '', $css);
		$css = (string) preg_replace_callback(
			'/\\\\([0-9a-fA-F]{1,6})\s?/',
			static fn(array $m): string => mb_chr((int) hexdec($m[1]), 'UTF-8') ?: '',
			$css
		);
		return (string) preg_replace('/\\\\(.)/s', '$1', $css);
	}

	private static function css_is_dangerous(string $css): bool
	{
		$css = self::css_unescape($css);
		if (preg_match('/@import|expression\s*\(|(?:javascript|vbscript)\s*:/i', $css)) {
			return true;
		}
		if (preg_match_all('/url\(\s*([^)]*)\)/i', $css, $urls)) {
			foreach ($urls[1] as $target) {
				$target = trim($target, " \t\n\r\"'");
				if (!preg_match('/^#[A-Za-z_][A-Za-z0-9_.\-]*$/', $target)) {
					return true;
				}
			}
		}

		return false;
	}

	private static function color_is_valid(string $value): bool
	{
		if (in_array(strtolower($value), ['none', 'currentcolor', 'transparent', 'inherit'], true)) {
			return true;
		}
		if (preg_match('/^#[0-9a-fA-F]{3,8}$/', $value)) {
			return true;
		}
		if (preg_match('/^(?:rgb|rgba|hsl|hsla)\([0-9.,%\s\/]+\)$/i', $value)) {
			return true;
		}
		if (preg_match('/^url\(#[A-Za-z_][A-Za-z0-9_.\-]*\)$/', $value)) {
			return true;
		}

		return (bool) preg_match('/^[a-zA-Z]+$/', $value); // Named color.
	}
}
