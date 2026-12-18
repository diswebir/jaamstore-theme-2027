<?php
/**
 * Minimal WordPress function stubs for unit tests that run without a WP
 * bootstrap (live-WP suites are JS-P0-T49/T52). Only escaping helpers the
 * ui template-parts use; behaviour mirrors WP for the cases under test.
 * Guarded so a real WP bootstrap, if ever loaded first, wins.
 */

declare(strict_types=1);

if (!defined('ABSPATH')) {
	define('ABSPATH', '/tmp/');
}

if (!function_exists('apply_filters')) {
	// Honours the same test overrides FixRound1ATest defines, so
	// load order between stub files cannot change behaviour
	// (template heads filter jaamstore_theme_color).
	function apply_filters(string $tag, $value, ...$args)
	{
		if (isset($GLOBALS['jaam_a_filters'])
			&& array_key_exists($tag, $GLOBALS['jaam_a_filters'])) {
			$override = $GLOBALS['jaam_a_filters'][$tag];
			return is_callable($override) ? $override($value, ...$args) : $override;
		}
		if (!empty($GLOBALS['jaam_test_filter_override'])) {
			return $GLOBALS['jaam_test_filter_override'];
		}
		return $value;
	}
}
if (!function_exists('esc_html')) {
	function esc_html(string $text): string
	{
		return htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
	}
}
if (!function_exists('esc_attr')) {
	function esc_attr(string $text): string
	{
		return htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
	}
}
if (!function_exists('esc_url')) {
	function esc_url(string $url): string
	{
		$url = trim($url);
		if ('' === $url) {
			return '';
		}
		if (str_starts_with($url, '/') || str_starts_with($url, '#')
			|| preg_match('#^(?:https?|mailto|tel):#i', $url)) {
			return htmlspecialchars($url, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
		}
		return '';
	}
}
if (!function_exists('__')) {
	function __(string $text, string $domain = 'default'): string
	{
		return $text;
	}
}
if (!function_exists('esc_html__')) {
	function esc_html__(string $text, string $domain = 'default'): string
	{
		return esc_html($text);
	}
}
if (!function_exists('esc_attr__')) {
	function esc_attr__(string $text, string $domain = 'default'): string
	{
		return esc_attr($text);
	}
}
if (!function_exists('wp_kses')) {
	/**
	 * Test-only wp_kses mirror: keeps whitelisted tags/attributes,
	 * drops script/style/etc. with their content, strips event/style
	 * attributes and non-whitelisted URL schemes. Production uses the
	 * real WordPress wp_kses(); this stub only needs to be faithful
	 * for the slot cases under test.
	 *
	 * Entity preservation (fix round 3, S3-4): real wp_kses emits
	 * numeric/named entities in attribute values VERBATIM
	 * (type="pass&#119;ord" stays exactly that; the browser decodes
	 * it). A DOMDocument stub decodes them, which hid the slot
	 * narrowing bypass from unit tests. Entities are therefore
	 * placeholder-protected before parsing and restored afterwards,
	 * so the stub models production wp_kses output shape. URL scheme
	 * checks still judge the decoded value, like wp_kses does.
	 *
	 * @param array<string, array<string, bool>> $allowed
	 * @param string[] $protocols
	 */
	function wp_kses(string $html, array $allowed, array $protocols = []): string
	{
		$entities = [];
		$html = (string) preg_replace_callback(
			'/&(?:#[0-9]+|#x[0-9a-fA-F]+|[a-zA-Z][a-zA-Z0-9]+);/',
			static function (array $m) use (&$entities): string {
				$token = "\u{E000}" . count($entities) . "\u{E001}";
				$entities[$token] = $m[0];
				return $token;
			},
			$html
		);
		$previous = libxml_use_internal_errors(true);
		$doc      = new DOMDocument();
		$doc->loadHTML('<?xml encoding="UTF-8"><div id="jaam-kses-root">' . $html . '</div>');
		libxml_clear_errors();
		libxml_use_internal_errors($previous);
		$root = $doc->getElementById('jaam-kses-root');
		if (null === $root) {
			return '';
		}
		$render = static function (DOMNode $node) use (&$render, $allowed, $protocols, $entities): string {
			if (XML_TEXT_NODE === $node->nodeType) {
				return htmlspecialchars($node->textContent, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
			}
			if (XML_ELEMENT_NODE !== $node->nodeType) {
				return '';
			}
			$tag = strtolower($node->nodeName);
			if (in_array($tag, ['script', 'style', 'iframe', 'object', 'embed', 'form'], true)
				&& !isset($allowed[$tag])) {
				return ''; // Dangerous containers drop with their content.
			}
			$inner = '';
			foreach ($node->childNodes ?? [] as $child) {
				$inner .= $render($child);
			}
			if (!isset($allowed[$tag])) {
				return $inner; // Unknown tag: keep text, drop the tag.
			}
			$attrs = '';
			foreach ($node->attributes ?? [] as $attr) {
				$name = strtolower($attr->nodeName);
				if (!isset($allowed[$tag][$name])) {
					continue;
				}
				$value = $attr->nodeValue ?? '';
				if (in_array($name, ['href', 'src', 'action'], true)) {
					// Scheme judged on the entity-decoded value
					// (wp_kses behaviour); the emitted value keeps
					// its entities verbatim.
					$decoded = html_entity_decode(
						strtr($value, $entities),
						ENT_QUOTES | ENT_HTML5,
						'UTF-8'
					);
					$clean = trim(preg_replace('/[\x00-\x20\x7F]/', '', $decoded) ?? '');
					if (preg_match('/^([a-z][a-z0-9+.-]*):/i', $clean, $m)
						&& !in_array(strtolower($m[1]), $protocols, true)) {
						continue;
					}
					$value = trim(preg_replace('/[\x00-\x20\x7F]/', '', $value) ?? '');
				}
				$attrs .= ' ' . $name . '="'
					. htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '"';
			}
			if (in_array($tag, ['img', 'input', 'br', 'hr'], true)) {
				return '<' . $tag . $attrs . '>';
			}
			return '<' . $tag . $attrs . '>' . $inner . '</' . $tag . '>';
		};
		$out = '';
		foreach ($root->childNodes ?? [] as $child) {
			$out .= $render($child);
		}
		return strtr($out, $entities);
	}
}

if (!function_exists('get_template_part')) {
	/** Unit stub: include the theme template part with $args, like WP. */
	function get_template_part(string $slug, ?string $name = null, array $args = []): void
	{
		$theme = dirname(__DIR__, 2) . '/wp-content/themes/jaamstore';
		require_once $theme . '/inc/UI/Icons.php';
		require_once $theme . '/inc/UI/SlotHtml.php';
		$file = $theme . '/' . $slug . (null !== $name && '' !== $name ? '-' . $name : '') . '.php';
		if (is_readable($file)) {
			include $file;
		}
	}
}

/*
 * Fix round 3 stubs (agent B): attachment identity, uploads base,
 * asset roots, sidebar/enqueue recording, transients. Each reads a
 * $GLOBALS['jaam_test_*'] fixture so tests model the WP state they
 * judge; defaults mirror a stock single-site install.
 */
if (!function_exists('get_template')) {
	function get_template(): string
	{
		return $GLOBALS['jaam_test_template'] ?? 'jaamstore';
	}
}
if (!function_exists('is_multisite')) {
	function is_multisite(): bool
	{
		return !empty($GLOBALS['jaam_test_multisite']);
	}
}
if (!function_exists('wp_upload_dir')) {
	/** @return array{basedir: string, baseurl: string} */
	function wp_upload_dir($time = null, bool $create_dir = true, bool $refresh_cache = false): array
	{
		return [
			'basedir' => $GLOBALS['jaam_test_uploads_dir'] ?? sys_get_temp_dir(),
			'baseurl' => 'https://example.test/wp-content/uploads',
		];
	}
}
if (!function_exists('includes_url')) {
	function includes_url(string $path = ''): string
	{
		$base = $GLOBALS['jaam_test_includes_url'] ?? 'https://example.test/wp-includes/';
		return $base . ltrim($path, '/');
	}
	function plugins_url(string $path = ''): string
	{
		$base = $GLOBALS['jaam_test_plugins_url'] ?? 'https://example.test/wp-content/plugins/';
		return $base . ltrim($path, '/');
	}
	function content_url(string $path = ''): string
	{
		$base = $GLOBALS['jaam_test_content_url'] ?? 'https://example.test/wp-content/';
		return $base . ltrim($path, '/');
	}
}
if (!function_exists('get_attached_file')) {
	function get_attached_file(int $id): string|false
	{
		return $GLOBALS['jaam_test_attached_files'][$id] ?? false;
	}
	function get_post_meta(int $id, string $key, bool $single = false)
	{
		return $GLOBALS['jaam_test_post_meta'][$id][$key] ?? '';
	}
	function get_post(int $id): object|null
	{
		return $GLOBALS['jaam_test_posts'][$id] ?? null;
	}
	function wp_check_filetype(string $filename): array
	{
		// Stock WP mime map shape for the extensions under test; a
		// pipe-key entry added by another plugin is modelled through
		// jaam_test_filetypes when a test needs it.
		if (isset($GLOBALS['jaam_test_filetypes'][$filename])) {
			return $GLOBALS['jaam_test_filetypes'][$filename];
		}
		$ext = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
		$types = [
			'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg',
			'png' => 'image/png', 'gif' => 'image/gif',
			'webp' => 'image/webp',
		];
		return isset($types[$ext])
			? ['ext' => $ext, 'type' => $types[$ext]]
			: ['ext' => false, 'type' => false];
	}
}
if (!function_exists('register_sidebar')) {
	function register_sidebar(array $args): string
	{
		$GLOBALS['jaam_test_sidebars'][] = $args;
		return (string) ($args['id'] ?? '');
	}
}
if (!function_exists('wp_enqueue_style')) {
	function wp_enqueue_style(string $handle, string $src = '', array $deps = [], $ver = false): void
	{
		$GLOBALS['jaam_test_enqueued_styles'][$handle] = [$src, $deps, $ver];
	}
	function wp_enqueue_script(string $handle, string $src = '', array $deps = [], $ver = false, $args = []): void
	{
		$GLOBALS['jaam_test_enqueued_scripts'][$handle] = [$src, $deps, $ver];
	}
	function wp_dequeue_style(string $handle): void
	{
		$GLOBALS['jaam_test_dequeued'][] = 'style:' . $handle;
	}
	function wp_deregister_style(string $handle): void
	{
		$GLOBALS['jaam_test_dequeued'][] = 'deregister-style:' . $handle;
	}
	function wp_dequeue_script(string $handle): void
	{
		$GLOBALS['jaam_test_dequeued'][] = 'script:' . $handle;
	}
	function wp_deregister_script(string $handle): void
	{
		$GLOBALS['jaam_test_dequeued'][] = 'deregister-script:' . $handle;
	}
	function has_site_icon(): bool
	{
		return !empty($GLOBALS['jaam_test_has_site_icon']);
	}
}
if (!function_exists('get_transient')) {
	function get_transient(string $key)
	{
		$GLOBALS['jaam_test_transient_reads'] =
			($GLOBALS['jaam_test_transient_reads'] ?? 0) + 1;
		return $GLOBALS['jaam_test_transients'][$key] ?? false;
	}
	function set_transient(string $key, $value, int $expiration = 0): bool
	{
		$GLOBALS['jaam_test_transients'][$key] = $value;
		$GLOBALS['jaam_test_transient_writes'] =
			($GLOBALS['jaam_test_transient_writes'] ?? 0) + 1;
		return true;
	}
	function delete_transient(string $key): bool
	{
		unset($GLOBALS['jaam_test_transients'][$key]);
		return true;
	}
}
if (!function_exists('wc_get_page_permalink')) {
	function wc_get_page_permalink(string $page): string|false
	{
		return $GLOBALS['jaam_test_shop_permalink'] ?? false;
	}
}

/*
 * Fix round 4 stubs (agent A): option store, locate_template and
 * sidebar rendering. The option store models the
 * utf8mb4_unicode_520_ci collation of wp_options.option_name:
 * get/delete/update by a collation variant (síte_icon) find the
 * row stored under another spelling (site_icon), exactly as the
 * live database did in audit round 4 (S4-1).
 */
if (!function_exists('jaam_test_option_fold')) {
	function jaam_test_option_fold(string $option): string
	{
		$key = trim($option, " \t\n\r\0\x0B");
		if (function_exists('iconv')) {
			$folded = iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $key);
			if (is_string($folded) && '' !== $folded) {
				$key = $folded;
			}
		}
		return (string) preg_replace('/[^a-z0-9_]/', '', strtolower($key));
	}
	function jaam_test_option_key(string $option): ?string
	{
		$store = $GLOBALS['jaam_test_options'] ?? [];
		if (array_key_exists($option, $store)) {
			return $option;
		}
		$fold = jaam_test_option_fold($option);
		foreach (array_keys($store) as $key) {
			if (jaam_test_option_fold((string) $key) === $fold) {
				return (string) $key;
			}
		}
		return null;
	}
	function get_option(string $option, $default = false)
	{
		$key = jaam_test_option_key($option);
		return null === $key
			? $default
			: $GLOBALS['jaam_test_options'][$key];
	}
	function update_option(string $option, $value, $autoload = null): bool
	{
		$key = jaam_test_option_key($option) ?? $option;
		$GLOBALS['jaam_test_options'][$key] = $value;
		return true;
	}
	function delete_option(string $option): bool
	{
		$key = jaam_test_option_key($option);
		if (null === $key) {
			return false;
		}
		unset($GLOBALS['jaam_test_options'][$key]);
		return true;
	}
}
if (!function_exists('get_queried_object_id')) {
	function get_queried_object_id(): int
	{
		return (int) ($GLOBALS['jaam_test_queried_id'] ?? 0);
	}
}
if (!function_exists('locate_template')) {
	/** Child-first template lookup, modelled by a fixture map. */
	function locate_template($template_names, bool $load = false, bool $load_once = true, array $args = []): string
	{
		foreach ((array) $template_names as $name) {
			if (isset($GLOBALS['jaam_test_locate_template'][$name])) {
				return $GLOBALS['jaam_test_locate_template'][$name];
			}
		}
		$theme = dirname(__DIR__, 2) . '/wp-content/themes/jaamstore';
		foreach ((array) $template_names as $name) {
			if (is_readable($theme . '/' . $name)) {
				return $theme . '/' . $name;
			}
		}
		return '';
	}
}
if (!function_exists('is_active_sidebar')) {
	function is_active_sidebar($index): bool
	{
		return !empty($GLOBALS['jaam_test_active_sidebars'][$index]);
	}
	function dynamic_sidebar($index = 1): bool
	{
		$html = $GLOBALS['jaam_test_active_sidebars'][$index] ?? '';
		if ('' === $html) {
			return false;
		}
		echo $html;
		return true;
	}
}
if (!function_exists('esc_attr_e')) {
	function esc_attr_e(string $text, string $domain = 'default'): void
	{
		echo esc_attr($text);
	}
}
if (!defined('OBJECT')) {
    define('OBJECT', 'OBJECT');
}
if (!function_exists('wp_timezone')) {
    function wp_timezone(): DateTimeZone
    {
        return new DateTimeZone(
            (string) ($GLOBALS['jaam_test_timezone'] ?? 'UTC'));
    }
}
if (!function_exists('get_comment')) {
    function get_comment(int $id): object|null
    {
        return $GLOBALS['jaam_test_comments'][$id] ?? null;
    }
}
if (!function_exists('get_page_by_path')) {
    function get_page_by_path(string $path, $output = null, $postType = 'page'): object|null
    {
        foreach ((array) ($GLOBALS['jaam_test_posts'] ?? []) as $post) {
            if (is_object($post)
                && $path === (string) ($post->post_name ?? '')
                && 'trash' !== (string) ($post->post_status ?? '')) {
                return $post;
            }
        }
        return null;
    }
}

if (!function_exists('user_can')) {
	function user_can($user, string $cap): bool
	{
		$id = is_object($user) ? (int) ($user->ID ?? 0) : (int) $user;
		return in_array($cap, $GLOBALS['jaam_test_user_caps'][$id] ?? [], true);
	}
}
if (!function_exists('get_post_field')) {
	function get_post_field(string $field, $id = 0)
	{
		return $GLOBALS['jaam_test_post_fields'][(int) $id][$field] ?? '';
	}
}
