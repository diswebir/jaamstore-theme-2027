<?php
/**
 * Sanitizer for the *_html slots of the ui template-parts (fix round 1
 * security S-6, fix round 2 security S2-3; plan 01/03 §5: component
 * output is escaped).
 *
 * A slot is markup a caller template builds (slider controls, modal
 * content, page-head actions). It is never printed raw. Two layers:
 *
 * 1. wp_kses() with the explicit whitelist below (script/event/style
 *    sinks and javascript: URLs cannot reach the page). Inline
 *    registry icons (Icons::get) survive through the svg/path/...
 *    whitelist; uploaded SVG markup never belongs in a slot
 *    (plan 01/03 §4.5: <img> only).
 * 2. A narrowing post-pass for what wp_kses does NOT model (S2-3):
 *    wp_kses happily kept an external <form action="https://evil">
 *    with password/hidden inputs (phishing/CSRF if user data ever
 *    reaches a slot), protocol-relative //evil href/src/action, and
 *    <path fill="url(https://evil/x)"> (fill is not a URI attribute
 *    to wp_kses). The post-pass removes: form actions that are not
 *    same-site relative, password/hidden inputs entirely,
 *    protocol-relative URL attributes, and fill/stroke/clip-path/
 *    mask/filter url(...) references that are not url(#id).
 *    Attribute values are entity-decoded BEFORE every narrowing
 *    check (fix round 3, S3-4): real wp_kses preserves numeric
 *    entities verbatim, so type="pass&#119;ord" and
 *    href="&#47;&#47;evil" reached the browser as password /
 *    protocol-relative while a literal regex saw neither; CSS
 *    escapes (fill="u\72l(...)") are unescaped the same way.
 *    Backslashes are normalised to slashes before every URL
 *    judgement (fix round 4, S4-4): browsers parse
 *    https:/\evil.test and https:\\evil.test as
 *    https://evil.test, so an external <img src> in backslash
 *    form survived the literal https?:// host check live.
 *
 * Without wp_kses (standalone fixture) the fallback parses the markup
 * with DOMDocument and applies the same whitelist + narrowing, so
 * real attribute parsing decides — the old regex fallback required
 * whitespace before an attribute and let
 * `<a class="x"href="javascript:...">` through verbatim (S2-3).
 */

declare(strict_types=1);

namespace JaamStore\UI;

final class SlotHtml
{
	/** @var array<string, string[]> tag => allowed attributes */
	private const ALLOWED = [
		'a'        => ['href', 'class', 'id', 'title', 'rel', 'aria-label'],
		'button'   => ['type', 'class', 'id', 'aria-label', 'disabled',
			'data-action', 'data-target', 'data-modal-open', 'data-modal-close',
			'data-initial-focus'],
		'span'     => ['class', 'id', 'role', 'aria-label', 'aria-hidden'],
		'div'      => ['class', 'id', 'role', 'aria-label', 'aria-hidden'],
		'p'        => ['class', 'id'],
		'strong'   => ['class'],
		'small'    => ['class'],
		'em'       => ['class'],
		'ul'       => ['class', 'id'],
		'ol'       => ['class', 'id'],
		'li'       => ['class'],
		'img'      => ['src', 'alt', 'class', 'width', 'height', 'loading'],
		'form'     => ['action', 'method', 'class', 'id'],
		'label'    => ['for', 'class'],
		'input'    => ['type', 'name', 'id', 'class', 'value', 'placeholder',
			'required', 'checked', 'disabled', 'autocomplete', 'inputmode',
			'aria-label', 'aria-describedby', 'min', 'max', 'step', 'pattern'],
		'select'   => ['name', 'id', 'class', 'required', 'disabled', 'aria-label'],
		'option'   => ['value', 'selected', 'disabled'],
		'textarea' => ['name', 'id', 'class', 'rows', 'placeholder', 'required',
			'aria-label', 'aria-describedby'],
		'fieldset' => ['class', 'id'],
		'legend'   => ['class'],
		'svg'      => ['class', 'width', 'height', 'viewbox', 'fill', 'stroke',
			'stroke-width', 'stroke-linecap', 'stroke-linejoin', 'role',
			'aria-label', 'aria-hidden', 'focusable'],
		'path'     => ['d', 'fill', 'stroke', 'stroke-width', 'stroke-linecap',
			'stroke-linejoin'],
		'circle'   => ['cx', 'cy', 'r', 'fill', 'stroke', 'stroke-width'],
		'rect'     => ['x', 'y', 'width', 'height', 'rx', 'fill', 'stroke'],
		'line'     => ['x1', 'y1', 'x2', 'y2', 'stroke', 'stroke-width'],
		'polyline' => ['points', 'fill', 'stroke', 'stroke-width'],
		'polygon'  => ['points', 'fill', 'stroke', 'stroke-width'],
	];

	/** Only these URL schemes may appear in slot href/src/action. */
	private const PROTOCOLS = ['http', 'https', 'mailto', 'tel'];

	/** Input types a slot may never carry (credential/token capture). */
	private const FORBIDDEN_INPUT_TYPES = ['password', 'hidden', 'file', 'image'];

	/** Presentation attributes whose url(...) must be a fragment. */
	private const URL_ATTRS = ['fill', 'stroke', 'clip-path', 'mask', 'filter'];

	public static function sanitize(string $html): string
	{
		if ('' === trim($html)) {
			return '';
		}
		if (function_exists('wp_kses')) {
			$allowed = [];
			foreach (self::ALLOWED as $tag => $attrs) {
				$allowed[$tag] = array_fill_keys($attrs, true);
			}
			$clean = wp_kses($html, $allowed, self::PROTOCOLS);
		} else {
			$clean = self::dom_filter($html);
		}
		return self::narrow($clean);
	}

	/**
	 * Narrowing post-pass over normalised markup (both wp_kses and the
	 * DOM fallback emit double-quoted attributes). Removes what the
	 * whitelist alone cannot express (S2-3); see file header.
	 */
	/**
	 * Decode HTML entities the way the browser will before judging a
	 * value (S3-4): numeric (&#119; / &#x77;), named, and repeated
	 * encoding up to a fixed point, so no encoding layer hides the
	 * real type/URL from the narrowing checks.
	 */
	private static function decode_entities(string $value): string
	{
		for ($i = 0; $i < 3; $i++) {
			$decoded = html_entity_decode($value, ENT_QUOTES | ENT_HTML5, 'UTF-8');
			// Semicolon-less numeric references (&#100 at the end of
			// an attribute value) are also decoded by browsers.
			$decoded = (string) preg_replace_callback(
				'/&#([0-9]+);?|&#[xX]([0-9a-fA-F]+);?/',
				static fn(array $m): string => mb_chr(
					(int) ('' !== ($m[1] ?? '') ? $m[1] : hexdec($m[2])),
					'UTF-8'
				) ?: '',
				$decoded
			);
			if ($decoded === $value) {
				break;
			}
			$value = $decoded;
		}
		return $value;
	}

	/** Decode CSS escapes (`u\72l`, `\75rl`) before url() checks. */
	private static function css_unescape(string $value): string
	{
		$value = (string) preg_replace('#/\*.*?\*/#s', '', $value);
		$value = (string) preg_replace_callback(
			'/\\\\([0-9a-fA-F]{1,6})\s?/',
			static fn(array $m): string => mb_chr((int) hexdec($m[1]), 'UTF-8') ?: '',
			$value
		);
		return (string) preg_replace('/\\\\(.)/s', '$1', $value);
	}

	private static function narrow(string $html): string
	{
		// Password/hidden/file/image inputs: drop the whole element.
		// The type value is entity-decoded first: wp_kses preserves
		// type="pass&#119;ord" verbatim and the browser reads it as
		// password (S3-4, proven live).
		$html = (string) preg_replace_callback(
			'/<input\b[^>]*>/i',
			static function (array $m): string {
				if (preg_match('/\btype\s*=\s*"([^"]*)"/i', $m[0], $t)
					&& in_array(
						strtolower(trim(self::decode_entities($t[1]))),
						self::FORBIDDEN_INPUT_TYPES,
						true
					)) {
					return '';
				}
				return $m[0];
			},
			$html
		);
		// Form action: same-site relative only, and never into
		// wp-admin (S3-4 residual decision): a slot form cannot carry
		// the hidden nonce/action fields admin-post.php requires
		// (hidden inputs are dropped above), so an admin action in a
		// slot is only a CSRF/phishing shape. An absolute,
		// protocol-relative or admin action is dropped; the form then
		// submits to the current page instead.
		$html = (string) preg_replace_callback(
			'/(<form\b[^>]*?)\saction\s*=\s*"([^"]*)"/i',
			static function (array $m): string {
				// Backslash-normalised before judging (S4-4):
				// \wp-admin\admin-post.php is an admin action to
				// the browser, whatever the literal string says.
				$action = str_replace('\\', '/',
					self::decode_entities($m[2]));
				$path = parse_url(trim($action), PHP_URL_PATH);
				$path = is_string($path) ? rawurldecode($path) : '';
				if (preg_match('#(?:^|/)wp-admin(?:/|$)#i', $path)) {
					return $m[1];
				}
				return self::is_relative_url($action) ? $m[0] : $m[1];
			},
			$html
		);
		// Protocol-relative (and backslash) href/src: //evil.test has
		// no scheme for wp_kses to reject, but browsers resolve it
		// cross-host — including entity-encoded &#47;&#47;evil, which
		// wp_kses preserves verbatim (S3-4). Values are decoded before
		// judging. External <img src> is dropped too (tracking/
		// hotlink; same-host absolute media URLs and relative paths
		// stay). The attribute goes; the element/text stays.
		$html = (string) preg_replace_callback(
			'/\s(href|src)\s*=\s*"([^"]*)"/i',
			static function (array $m): string {
				$value = trim(self::decode_entities($m[2]));
				// Browsers treat backslash as slash in special-scheme
				// URLs (S4-4): normalise before judging, so
				// https:/\evil.test, https:\\evil.test and the
				// entity form https:/&#92;evil.test are seen as the
				// https://evil.test the browser fetches. The same
				// normalisation exposes \/evil and /\evil as
				// protocol-relative.
				$compact = str_replace('\\', '/',
					(string) preg_replace('/[\x00-\x20\x7F]/', '', $value));
				if (str_starts_with($compact, '//')) {
					return '';
				}
				if ('src' === strtolower($m[1])
					&& preg_match('~^https?:~i', $compact)) {
					// An absolute http(s) src must be the canonical
					// scheme://host form on the home host. Any other
					// shape (https:/host, https:host, https:///host)
					// is dropped fail-closed: browsers resolve
					// several of them cross-host.
					if (!preg_match('~^https?://([^/?#]+)~i', $compact, $host)) {
						return '';
					}
					$home_host = function_exists('home_url')
						? parse_url((string) home_url('/'), PHP_URL_HOST)
						: null;
					$src_host = strtolower((string) preg_replace(
						'/:\d+$/', '', $host[1]
					));
					// Userinfo (https://home@evil) is not the home host.
					if (str_contains($host[1], '@')) {
						$src_host = strtolower((string) preg_replace(
							'/:\d+$/', '',
							substr($host[1], strrpos($host[1], '@') + 1)
						));
					}
					if (!is_string($home_host)
						|| strtolower($home_host) !== $src_host) {
						return '';
					}
				}
				return $m[0];
			},
			$html
		);
		// fill/stroke/... url(...) references: fragment only, judged
		// after entity decoding AND CSS unescaping (S3-4:
		// fill="u\72l(https://evil)" survived both paths).
		foreach (self::URL_ATTRS as $attr) {
			$html = (string) preg_replace_callback(
				'/\s' . preg_quote($attr, '/') . '\s*=\s*"([^"]*)"/i',
				static function (array $m) use ($attr): string {
					$value = self::css_unescape(self::decode_entities($m[1]));
					if (preg_match_all('/url\(\s*([^)]*)\)/i', $value, $urls)) {
						foreach ($urls[1] as $target) {
							$target = trim($target, " \t\n\r\"'");
							if (!preg_match('/^#[A-Za-z_][A-Za-z0-9_.\-]*$/', $target)) {
								return ''; // External paint server: drop attr.
							}
						}
					}
					return ' ' . $attr . '="' . $m[1] . '"';
				},
				$html
			);
		}
		return $html;
	}

	/** Same-site relative URL: /path, path, ?query, #fragment, empty. */
	private static function is_relative_url(string $url): bool
	{
		$url = trim($url);
		if ('' === $url) {
			return true;
		}
		if (preg_match('/[\x00-\x20\x7F\\\\]/', $url)) {
			return false;
		}
		if (str_starts_with($url, '//')) {
			return false;
		}
		// Any scheme (https:, javascript:, data:) is not relative.
		return !preg_match('/^[a-z][a-z0-9+.\-]*:/i', $url);
	}

	/**
	 * No-WordPress fallback: real DOM parsing with the same whitelist,
	 * so attribute adjacency (`class="x"href=...`), quoting tricks and
	 * case variations are decided by a parser, not a regex (S2-3).
	 * Dangerous containers drop with their content; unknown tags keep
	 * their (filtered) children as text/markup.
	 */
	private static function dom_filter(string $html): string
	{
		$previous = libxml_use_internal_errors(true);
		$doc      = new \DOMDocument();
		$doc->loadHTML('<?xml encoding="UTF-8"><div id="jaam-slot-root">' . $html . '</div>');
		libxml_clear_errors();
		libxml_use_internal_errors($previous);
		$root = $doc->getElementById('jaam-slot-root');
		if (null === $root) {
			return '';
		}
		$render = static function (\DOMNode $node) use (&$render): string {
			if (XML_TEXT_NODE === $node->nodeType) {
				return htmlspecialchars($node->textContent, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
			}
			if (XML_ELEMENT_NODE !== $node->nodeType) {
				return '';
			}
			$tag = strtolower($node->nodeName);
			if (in_array($tag, ['script', 'style', 'iframe', 'object', 'embed'], true)) {
				return '';
			}
			$inner = '';
			foreach ($node->childNodes ?? [] as $child) {
				$inner .= $render($child);
			}
			if (!isset(self::ALLOWED[$tag])) {
				return $inner;
			}
			$attrs = '';
			foreach ($node->attributes ?? [] as $attr) {
				$name = strtolower($attr->nodeName);
				if (!in_array($name, self::ALLOWED[$tag], true)) {
					continue;
				}
				$value = $attr->nodeValue ?? '';
				if (in_array($name, ['href', 'src', 'action'], true)) {
					$clean = trim((string) preg_replace('/[\x00-\x20\x7F]/', '', $value));
					if (preg_match('/^([a-z][a-z0-9+.\-]*):/i', $clean, $m)
						&& !in_array(strtolower($m[1]), self::PROTOCOLS, true)) {
						continue;
					}
					$value = $clean;
				}
				$attrs .= ' ' . $name . '="'
					. htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '"';
			}
			if (in_array($tag, ['img', 'input'], true)) {
				return '<' . $tag . $attrs . '>';
			}
			return '<' . $tag . $attrs . '>' . $inner . '</' . $tag . '>';
		};
		$out = '';
		foreach ($root->childNodes ?? [] as $child) {
			$out .= $render($child);
		}
		return $out;
	}
}
