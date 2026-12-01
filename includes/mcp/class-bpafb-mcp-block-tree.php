<?php
/**
 * Turns the simple block trees the AI sends into real block-editor content,
 * and real content back into a tree the AI can read and address.
 *
 * AI node format (every tool that takes blocks uses it):
 *
 *     {
 *       "block": "heading",            // Blockive short name, "blockive/heading", or "core/paragraph"
 *       "attrs": { "content": "Hi", "level": 2 },
 *       "inner": [ ...nodes... ],      // for container, nested-carousel(-slide), off-canvas, core/group, ...
 *       "html":  "..."                 // only for core blocks this server cannot write markup for
 *     }
 *
 * Element ids: a Blockive block is addressed by its bpafbUid (stable across
 * edits). Any block can also be addressed by its path, e.g. "0.2.1" = first
 * top-level block, its third child, that block's second child. Paths change
 * when blocks move, so re-read the tree after structural edits.
 *
 * @package Blockive
 */

if (!defined('ABSPATH')) {
	exit; // Exit if accessed directly.
}

class Bpafb_Mcp_Block_Tree
{
	/**
	 * Attributes every block may carry.
	 *
	 * @var string[]
	 */
	const GLOBAL_ATTRS = ['className', 'anchor', 'lock', 'metadata'];

	/**
	 * Max depth / count, so a runaway tree cannot exhaust memory.
	 */
	const MAX_DEPTH  = 12;
	const MAX_BLOCKS = 1500;

	/**
	 * @var string[] uids already used in the content being built.
	 */
	private static $used_uids = [];

	/**
	 * @var int
	 */
	private static $count = 0;

	/* ------------------------------------------------------------------
	 * Building content from AI nodes
	 * ------------------------------------------------------------------ */

	/**
	 * Starts a build: remembers the uids already in $existing so new blocks
	 * never reuse one.
	 *
	 * @param array $existing Parsed blocks already on the page.
	 */
	public static function begin(array $existing = [])
	{
		self::$used_uids = [];
		self::$count     = 0;
		self::walk($existing, static function ($block) {
			if (!empty($block['attrs']['bpafbUid'])) {
				self::$used_uids[(string) $block['attrs']['bpafbUid']] = true;
			}
		});
	}

	/**
	 * @return string A new 8-character block uid (same format as the editor's).
	 */
	public static function new_uid()
	{
		do {
			$uid = substr(str_shuffle('abcdefghijklmnopqrstuvwxyz0123456789'), 0, 1) . substr(bin2hex(random_bytes(6)), 0, 7);
		} while (isset(self::$used_uids[$uid]));
		self::$used_uids[$uid] = true;
		return $uid;
	}

	/**
	 * Accepts a few spellings so small differences never fail a call.
	 *
	 * @param mixed $node
	 * @return array|null
	 */
	public static function normalize_node($node)
	{
		if (is_string($node)) {
			$decoded = json_decode($node, true);
			$node    = is_array($decoded) ? $decoded : null;
		}
		if (!is_array($node)) {
			return null;
		}
		$block = '';
		foreach (['block', 'name', 'blockName', 'type', 'widget'] as $key) {
			if (!empty($node[$key]) && is_string($node[$key])) {
				$block = $node[$key];
				break;
			}
		}
		$attrs = [];
		foreach (['attrs', 'attributes', 'settings'] as $key) {
			if (isset($node[$key]) && is_array($node[$key])) {
				$attrs = $node[$key];
				break;
			}
		}
		$inner = [];
		foreach (['inner', 'innerBlocks', 'children', 'elements', 'blocks'] as $key) {
			if (isset($node[$key]) && is_array($node[$key])) {
				$inner = $node[$key];
				break;
			}
		}
		return [
			'block' => $block,
			'attrs' => $attrs,
			'inner' => array_values($inner),
			'html'  => isset($node['html']) && is_string($node['html']) ? $node['html'] : null,
		];
	}

	/**
	 * Builds parsed-block arrays (as parse_blocks() returns them) from AI nodes.
	 *
	 * @param array    $nodes
	 * @param string[] $warnings Collected warnings (by reference).
	 * @param array    $context  post_type of the target, for template-only checks.
	 * @param string   $parent   Full name of the parent block, '' at the top.
	 * @param int      $depth
	 * @return array|WP_Error
	 */
	public static function build(array $nodes, array &$warnings, array $context = [], $parent = '', $depth = 0)
	{
		if ($depth > self::MAX_DEPTH) {
			return new WP_Error('invalid_input', __('Blocks are nested too deeply (max 12 levels).', 'blockive-premium-addon-for-block'), ['status' => 400]);
		}

		$out = [];
		foreach (array_values($nodes) as $i => $raw) {
			$block = self::build_one($raw, $warnings, $context, $parent, $depth, $i);
			if (is_wp_error($block)) {
				return $block;
			}
			if (null !== $block) {
				$out[] = $block;
			}
		}
		return $out;
	}

	/**
	 * @return array|WP_Error|null Null when the node is skipped (with a warning).
	 */
	private static function build_one($raw, array &$warnings, array $context, $parent, $depth, $index)
	{
		if (++self::$count > self::MAX_BLOCKS) {
			return new WP_Error('invalid_input', __('Too many blocks in one call (max 1500). Save the page in parts.', 'blockive-premium-addon-for-block'), ['status' => 400]);
		}

		$node = self::normalize_node($raw);
		if (null === $node || '' === $node['block']) {
			$warnings[] = sprintf('Skipped item %d: it has no "block" name.', $index);
			return null;
		}

		$name = Bpafb_Mcp_Block_Catalog::resolve($node['block']);
		if ('' === $name) {
			$suggest = Bpafb_Mcp_Block_Catalog::search($node['block'], 1);
			return new WP_Error(
				'invalid_input',
				sprintf(
					/* translators: 1: block name, 2: suggestion. */
					__('Unknown block "%1$s".%2$s Use list-blocks or search-blocks for valid names.', 'blockive-premium-addon-for-block'),
					$node['block'],
					$suggest ? ' Did you mean "' . $suggest[0]['block'] . '"?' : ''
				),
				['status' => 400]
			);
		}

		$type     = Bpafb_Mcp_Block_Catalog::type($name);
		$blockive = Bpafb_Mcp_Block_Catalog::is_blockive($name);
		$short    = Bpafb_Mcp_Block_Catalog::short_name($name);

		if (!empty($type->parent) && !in_array($parent, (array) $type->parent, true)) {
			return new WP_Error('invalid_input', sprintf(
				/* translators: 1: block, 2: allowed parents. */
				__('"%1$s" can only be placed inside %2$s.', 'blockive-premium-addon-for-block'),
				$short,
				implode(' or ', array_map(['Bpafb_Mcp_Block_Catalog', 'short_name'], (array) $type->parent))
			), ['status' => 400]);
		}
		if ($blockive && in_array($name, Bpafb_Mcp_Block_Catalog::disabled_blocks(), true)) {
			$warnings[] = sprintf('"%s" is turned off in Site Tools, Element Manager. It still renders, but the site owner hid it from the editor; consider another block.', $short);
		}
		if ($blockive && Bpafb_Mcp_Block_Catalog::is_template_only($short) && !empty($context['post_type']) && Bpafb_Mcp_Template_Type::POST_TYPE !== $context['post_type']) {
			$warnings[] = sprintf('"%s" shows the current post / site data and is meant for Blockive Templates (create-template), not a normal %s.', $short, $context['post_type']);
		}
		if (!$blockive && isset(Bpafb_Mcp_Block_Guide::core_alternatives()[$name])) {
			$warnings[] = sprintf('%s used; the Blockive alternative is "%s". Prefer Blockive blocks.', $name, Bpafb_Mcp_Block_Guide::core_alternatives()[$name]);
		}

		$attrs = self::sanitize_attrs($name, $node['attrs'], $warnings);

		if ($blockive) {
			if (empty($attrs['bpafbUid']) || isset(self::$used_uids[(string) $attrs['bpafbUid']])) {
				$attrs['bpafbUid'] = self::new_uid();
			} else {
				self::$used_uids[(string) $attrs['bpafbUid']] = true;
			}
			if ('form' === $short && empty($attrs['formId'])) {
				$attrs['formId'] = substr(strtolower(bin2hex(random_bytes(5))), 0, 10);
			}
		}

		$inner = [];
		if (!empty($node['inner'])) {
			$inner = self::build($node['inner'], $warnings, $context, $name, $depth + 1);
			if (is_wp_error($inner)) {
				return $inner;
			}
		}

		$block = [
			'blockName'    => $name,
			'attrs'        => $attrs,
			'innerBlocks'  => $inner,
			'innerHTML'    => '',
			'innerContent' => [],
		];

		$done = self::render($block, $node['html']);
		if (is_wp_error($done)) {
			return $done;
		}
		return $done;
	}

	/**
	 * Checks attributes against the block's own schema: unknown keys are
	 * dropped, simple types are coerced ("12" to 12), HTML strings lose
	 * scripts and event handlers.
	 *
	 * @param string   $name
	 * @param array    $attrs
	 * @param string[] $warnings
	 * @return array
	 */
	public static function sanitize_attrs($name, array $attrs, array &$warnings)
	{
		$type     = Bpafb_Mcp_Block_Catalog::type($name);
		$defs     = $type ? (array) $type->attributes : [];
		$blockive = Bpafb_Mcp_Block_Catalog::is_blockive($name);
		$advanced = $blockive ? Bpafb_Mcp_Block_Catalog::advanced_attributes() : [];
		$out      = [];
		$dropped  = [];

		foreach ($attrs as $key => $value) {
			$key = (string) $key;
			if (isset($defs[$key])) {
				$def = (array) $defs[$key];
			} elseif (isset($advanced[$key])) {
				$def = $advanced[$key];
			} elseif (in_array($key, self::GLOBAL_ATTRS, true) || ('style' === $key && is_array($value))) {
				$def = ['type' => is_array($value) ? 'object' : 'string'];
			} else {
				$dropped[] = $key;
				continue;
			}

			$value = self::coerce($value, isset($def['type']) ? $def['type'] : null);
			if (null === $value) {
				$dropped[] = $key . ' (wrong type)';
				continue;
			}
			if (!empty($def['enum']) && !in_array($value, $def['enum'], true)) {
				$warnings[] = sprintf('%s: "%s" is not one of %s; the default is used.', $key, is_scalar($value) ? $value : 'value', implode(', ', array_map('strval', $def['enum'])));
				continue;
			}
			if ('bpafbCustomCss' === $key && !current_user_can('unfiltered_html')) {
				$warnings[] = 'bpafbCustomCss was removed: your role cannot add custom CSS.';
				continue;
			}
			$out[$key] = ('core/html' === $name && 'content' === $key) || 'bpafbCustomCss' === $key ? $value : self::clean_html_deep($value);
		}

		if ($dropped) {
			$warnings[] = sprintf('Ignored unknown settings for "%s": %s. Call get-block-schema for valid attribute names.', Bpafb_Mcp_Block_Catalog::short_name($name), implode(', ', $dropped));
		}
		return $out;
	}

	/**
	 * @param mixed        $value
	 * @param string|array $type JSON schema type(s).
	 * @return mixed Null when it cannot be coerced.
	 */
	private static function coerce($value, $type)
	{
		if (null === $type || is_array($type)) {
			return $value;
		}
		switch ($type) {
			case 'number':
				if (is_int($value) || is_float($value)) {
					return $value;
				}
				return is_numeric($value) ? $value + 0 : null;
			case 'integer':
				return is_numeric($value) ? (int) $value : null;
			case 'boolean':
				if (is_bool($value)) {
					return $value;
				}
				if (in_array($value, ['true', '1', 1, 'yes', 'on'], true)) {
					return true;
				}
				if (in_array($value, ['false', '0', 0, 'no', 'off', ''], true)) {
					return false;
				}
				return null;
			case 'string':
				if (is_string($value)) {
					return $value;
				}
				return is_scalar($value) ? (string) $value : null;
			case 'array':
				if (is_string($value)) {
					$decoded = json_decode($value, true);
					return is_array($decoded) ? array_values($decoded) : null;
				}
				return is_array($value) ? array_values($value) : null;
			case 'object':
				if (is_string($value)) {
					$decoded = json_decode($value, true);
					return is_array($decoded) ? $decoded : null;
				}
				return is_array($value) ? $value : null;
		}
		return $value;
	}

	/**
	 * Strips scripts / event handlers from HTML-looking strings anywhere in a value.
	 *
	 * @param mixed $value
	 * @return mixed
	 */
	private static function clean_html_deep($value)
	{
		if (is_array($value)) {
			foreach ($value as $k => $v) {
				$value[$k] = self::clean_html_deep($v);
			}
			return $value;
		}
		if (is_string($value) && false !== strpos($value, '<')) {
			return wp_kses_post($value);
		}
		return $value;
	}

	/**
	 * (Re)generates innerHTML / innerContent of one block from its
	 * attributes and inner blocks.
	 *
	 * @param array       $block Parsed block (by reference is not needed; returns it).
	 * @param string|null $html  Saved HTML given by the AI for unsupported static blocks.
	 * @return array|WP_Error
	 */
	public static function render(array $block, $html = null)
	{
		$name     = $block['blockName'];
		$short    = Bpafb_Mcp_Block_Catalog::short_name($name);
		$count    = count($block['innerBlocks']);
		$blockive = Bpafb_Mcp_Block_Catalog::is_blockive($name);
		$parts    = null;

		if ($blockive && Bpafb_Mcp_Static_Markup::supports($short)) {
			$parts = Bpafb_Mcp_Static_Markup::inner_content($short, $block['attrs'], $count);
		} elseif (Bpafb_Mcp_Core_Markup::supports($name)) {
			$attrs = $block['attrs'];
			$parts = Bpafb_Mcp_Core_Markup::inner_content($name, $attrs, $count);
			$block['attrs'] = $attrs;
		} elseif (!Bpafb_Mcp_Block_Catalog::is_static($name)) {
			// Dynamic: only the inner blocks are saved (InnerBlocks.Content or nothing).
			$parts = $count ? array_fill(0, $count, null) : [];
		} elseif (null !== $html && '' !== $html) {
			$html  = current_user_can('unfiltered_html') ? $html : wp_kses_post($html);
			$parts = $count ? self::split_wrapper($html, $count) : [$html];
		} else {
			return new WP_Error('invalid_input', sprintf(
				/* translators: %s: block name. */
				__('"%s" stores its own HTML and this server cannot write it. Pass its saved markup in "html", or use a Blockive block instead.', 'blockive-premium-addon-for-block'),
				$name
			), ['status' => 400]);
		}

		$block['attrs']        = self::strip_defaults($name, $block['attrs']);
		$block['innerContent'] = $parts;
		$block['innerHTML']    = implode('', array_filter($parts, 'is_string'));
		return $block;
	}

	/**
	 * Splits "<div ...>...</div>" into an opening and a closing part with
	 * an inner-block slot for each child.
	 *
	 * @param string $html
	 * @param int    $count
	 * @return array
	 */
	private static function split_wrapper($html, $count)
	{
		$pos = strrpos($html, '</');
		if (false === $pos) {
			return array_merge([$html], array_fill(0, $count, null));
		}
		return array_merge([substr($html, 0, $pos)], array_fill(0, $count, null), [substr($html, $pos)]);
	}

	/**
	 * Leaves out attributes equal to their default, as the editor does.
	 *
	 * @param string $name
	 * @param array  $attrs
	 * @return array
	 */
	public static function strip_defaults($name, array $attrs)
	{
		$defaults = Bpafb_Mcp_Block_Catalog::defaults($name);
		if (Bpafb_Mcp_Block_Catalog::is_blockive($name)) {
			foreach (Bpafb_Mcp_Block_Catalog::advanced_attributes() as $key => $def) {
				if (array_key_exists('default', $def) && !array_key_exists($key, $defaults)) {
					$defaults[$key] = $def['default'];
				}
			}
		}
		foreach ($attrs as $key => $value) {
			if ('bpafbUid' === $key || 'formId' === $key) {
				continue;
			}
			if (array_key_exists($key, $defaults) && $defaults[$key] === $value) {
				unset($attrs[$key]);
			}
		}
		return $attrs;
	}

	/**
	 * Regenerates a parsed block after its attributes or inner blocks changed.
	 * Blocks this server cannot write markup for keep their HTML, with the
	 * inner-block slots rebuilt.
	 *
	 * @param array $block
	 * @return array
	 */
	public static function refresh(array $block)
	{
		$name = (string) $block['blockName'];
		if ('' === $name) {
			return $block;
		}
		$short    = Bpafb_Mcp_Block_Catalog::short_name($name);
		$blockive = Bpafb_Mcp_Block_Catalog::is_blockive($name);
		// Core wrappers (group, columns, list, ...) may carry editor-made
		// classes and styles in their HTML: keep it, only rebuild the slots.
		$core_leaf = !$blockive && Bpafb_Mcp_Core_Markup::supports($name) && !self::can_nest($name);
		$can       = ($blockive && Bpafb_Mcp_Static_Markup::supports($short))
			|| $core_leaf
			|| !Bpafb_Mcp_Block_Catalog::is_static($name);

		if ($can && $core_leaf) {
			// Core rich-text attributes live in the HTML; read them back first.
			$block['attrs'] = array_merge(self::core_sourced_attrs($block), $block['attrs']);
		}
		if ($can) {
			$rendered = self::render($block);
			return is_wp_error($rendered) ? $block : $rendered;
		}

		// Keep the HTML, rebuild the slots for the current inner blocks.
		$prefix = '';
		$suffix = '';
		$seen   = false;
		foreach ((array) $block['innerContent'] as $part) {
			if (null === $part) {
				$seen   = true;
				$suffix = '';
				continue;
			}
			if ($seen) {
				$suffix .= $part;
			} else {
				$prefix .= $part;
			}
		}
		$count = count($block['innerBlocks']);
		if (!$seen && $count) {
			$parts = self::split_wrapper($prefix, $count);
		} else {
			$parts = array_merge('' !== $prefix ? [$prefix] : [], $count ? array_fill(0, $count, null) : [], '' !== $suffix ? [$suffix] : []);
		}
		$block['innerContent'] = $parts;
		$block['innerHTML']    = implode('', array_filter($parts, 'is_string'));
		return $block;
	}

	/**
	 * The attributes core keeps inside the HTML (paragraph text, image
	 * url, ...), read back from saved markup so an update can rebuild it.
	 *
	 * @param array $block
	 * @return array
	 */
	private static function core_sourced_attrs(array $block)
	{
		$html = (string) $block['innerHTML'];
		$out  = [];
		switch ($block['blockName']) {
			case 'core/paragraph':
				if (preg_match('#<p[^>]*>(.*)</p>#s', $html, $m)) {
					$out['content'] = $m[1];
				}
				break;
			case 'core/heading':
				if (preg_match('#<h[1-6][^>]*>(.*)</h[1-6]>#s', $html, $m)) {
					$out['content'] = $m[1];
				}
				break;
			case 'core/list-item':
				if (preg_match('#<li[^>]*>(.*?)(</li>|$)#s', $html, $m)) {
					$out['content'] = $m[1];
				}
				break;
			case 'core/image':
				if (preg_match('#<img[^>]*src="([^"]*)"#', $html, $m)) {
					$out['url'] = html_entity_decode($m[1]);
				}
				if (preg_match('#<img[^>]*alt="([^"]*)"#', $html, $m)) {
					$out['alt'] = html_entity_decode($m[1]);
				}
				if (preg_match('#<a[^>]*href="([^"]*)"#', $html, $m)) {
					$out['href'] = html_entity_decode($m[1]);
				}
				if (preg_match('#<figcaption[^>]*>(.*)</figcaption>#s', $html, $m)) {
					$out['caption'] = $m[1];
				}
				break;
			case 'core/button':
				if (preg_match('#<a[^>]*>(.*)</a>#s', $html, $m)) {
					$out['text'] = $m[1];
				}
				if (preg_match('#<a[^>]*href="([^"]*)"#', $html, $m)) {
					$out['url'] = html_entity_decode($m[1]);
				}
				break;
			case 'core/quote':
				if (preg_match('#<cite[^>]*>(.*)</cite>#s', $html, $m)) {
					$out['citation'] = $m[1];
				}
				break;
			case 'core/html':
			case 'core/shortcode':
				$out['core/html' === $block['blockName'] ? 'content' : 'text'] = $html;
				break;
		}
		return $out;
	}

	/* ------------------------------------------------------------------
	 * Reading content
	 * ------------------------------------------------------------------ */

	/**
	 * parse_blocks() without the empty whitespace "blocks" between real ones.
	 *
	 * @param string $content
	 * @return array
	 */
	public static function parse($content)
	{
		$blocks = parse_blocks((string) $content);
		return self::drop_whitespace($blocks);
	}

	private static function drop_whitespace(array $blocks)
	{
		$out = [];
		foreach ($blocks as $block) {
			if (empty($block['blockName']) && '' === trim((string) $block['innerHTML'])) {
				continue;
			}
			if (!empty($block['innerBlocks'])) {
				$block['innerBlocks'] = self::drop_whitespace($block['innerBlocks']);
			}
			$out[] = $block;
		}
		return $out;
	}

	/**
	 * @param array $blocks Parsed blocks.
	 * @return string post_content.
	 */
	public static function serialize(array $blocks)
	{
		$out = [];
		foreach ($blocks as $block) {
			$out[] = empty($block['blockName']) ? (string) $block['innerHTML'] : serialize_block($block);
		}
		return implode("\n\n", $out);
	}

	/**
	 * Calls $fn for every block, depth first.
	 *
	 * @param array    $blocks
	 * @param callable $fn     fn( array $block, string $path ).
	 * @param string   $prefix
	 */
	public static function walk(array $blocks, callable $fn, $prefix = '')
	{
		foreach (array_values($blocks) as $i => $block) {
			$path = '' === $prefix ? (string) $i : $prefix . '.' . $i;
			$fn($block, $path);
			if (!empty($block['innerBlocks'])) {
				self::walk($block['innerBlocks'], $fn, $path);
			}
		}
	}

	/**
	 * Short readable text of a block (for trees and validation).
	 *
	 * @param array $block
	 * @return string
	 */
	public static function text_of(array $block)
	{
		$attrs = (array) $block['attrs'];
		foreach (['content', 'title', 'text', 'heading', 'beforeText', 'formName', 'name', 'address', 'code'] as $key) {
			if (!empty($attrs[$key]) && is_string($attrs[$key])) {
				return wp_html_excerpt(wp_strip_all_tags($attrs[$key]), 80, '...');
			}
		}
		foreach (['items', 'tables', 'slides', 'members', 'testimonials'] as $key) {
			if (!empty($attrs[$key]) && is_array($attrs[$key])) {
				return count($attrs[$key]) . ' ' . $key;
			}
		}
		$text = trim(preg_replace('/\s+/', ' ', wp_strip_all_tags((string) $block['innerHTML'])));
		return wp_html_excerpt($text, 80, '...');
	}

	/**
	 * Tree for the AI.
	 *
	 * @param array  $blocks
	 * @param bool   $with_attrs Include each block's (non-default) attributes.
	 * @param string $prefix
	 * @return array[]
	 */
	public static function to_tree(array $blocks, $with_attrs = true, $prefix = '')
	{
		$out = [];
		foreach (array_values($blocks) as $i => $block) {
			$path = '' === $prefix ? (string) $i : $prefix . '.' . $i;
			$name = (string) $block['blockName'];
			$node = [
				'element_id' => !empty($block['attrs']['bpafbUid']) ? (string) $block['attrs']['bpafbUid'] : $path,
				'path'       => $path,
				'block'      => '' === $name ? 'classic-html' : Bpafb_Mcp_Block_Catalog::short_name($name),
			];
			$text = self::text_of($block);
			if ('' !== $text) {
				$node['text'] = $text;
			}
			if ($with_attrs) {
				$attrs = [];
				foreach ((array) $block['attrs'] as $key => $value) {
					if ('bpafbUid' === $key) {
						continue;
					}
					if (is_string($value) && strlen($value) > 400) {
						$value = substr($value, 0, 400) . '...';
					}
					$attrs[$key] = $value;
				}
				if ($attrs) {
					$node['attrs'] = $attrs;
				}
			}
			if (!empty($block['innerBlocks'])) {
				$node['inner'] = self::to_tree($block['innerBlocks'], $with_attrs, $path);
			}
			$out[] = $node;
		}
		return $out;
	}

	/**
	 * Finds a block by bpafbUid or path.
	 *
	 * @param array  $blocks
	 * @param string $element_id
	 * @return int[]|null Index path, e.g. [0, 2, 1].
	 */
	public static function locate(array $blocks, $element_id)
	{
		$element_id = trim((string) $element_id);
		if ('' === $element_id) {
			return null;
		}
		$found = null;
		self::walk($blocks, static function ($block, $path) use ($element_id, &$found) {
			if (null === $found && !empty($block['attrs']['bpafbUid']) && (string) $block['attrs']['bpafbUid'] === $element_id) {
				$found = array_map('intval', explode('.', $path));
			}
		});
		if (null !== $found) {
			return $found;
		}
		if (preg_match('/^\d+(\.\d+)*$/', $element_id)) {
			$path = array_map('intval', explode('.', $element_id));
			return null !== self::get($blocks, $path) ? $path : null;
		}
		return null;
	}

	/**
	 * @param array $blocks
	 * @param int[] $path
	 * @return array|null
	 */
	public static function get(array $blocks, array $path)
	{
		$level = $blocks;
		$block = null;
		foreach ($path as $i) {
			if (!isset($level[$i])) {
				return null;
			}
			$block = $level[$i];
			$level = isset($block['innerBlocks']) ? $block['innerBlocks'] : [];
		}
		return $block;
	}

	/**
	 * Applies $fn to the list of blocks that contains $path (the parent's
	 * innerBlocks, or the top level) and refreshes every ancestor's markup.
	 *
	 * @param array    $blocks
	 * @param int[]    $parent_path Path of the parent block ([] = top level).
	 * @param callable $fn          fn( array $siblings ): array.
	 * @return array Updated blocks.
	 */
	public static function modify_children(array $blocks, array $parent_path, callable $fn)
	{
		if (empty($parent_path)) {
			return array_values($fn($blocks));
		}
		$i = array_shift($parent_path);
		if (!isset($blocks[$i])) {
			return $blocks;
		}
		$block                = $blocks[$i];
		$block['innerBlocks'] = self::modify_children($block['innerBlocks'], $parent_path, $fn);
		$blocks[$i]           = self::refresh($block);
		return $blocks;
	}

	/**
	 * Replaces one block (and refreshes its ancestors).
	 *
	 * @param array    $blocks
	 * @param int[]    $path
	 * @param callable $fn     fn( array $block ): array.
	 * @return array
	 */
	public static function modify_block(array $blocks, array $path, callable $fn)
	{
		$index  = array_pop($path);
		return self::modify_children($blocks, $path, static function ($siblings) use ($index, $fn) {
			if (isset($siblings[$index])) {
				$siblings[$index] = $fn($siblings[$index]);
			}
			return $siblings;
		});
	}

	/**
	 * Whether a block can hold other blocks.
	 *
	 * @param string $name
	 * @return bool
	 */
	public static function can_nest($name)
	{
		if (Bpafb_Mcp_Block_Catalog::is_blockive($name)) {
			return Bpafb_Mcp_Block_Catalog::is_container(Bpafb_Mcp_Block_Catalog::short_name($name));
		}
		return in_array($name, ['core/group', 'core/columns', 'core/column', 'core/list', 'core/quote', 'core/buttons', 'core/cover', 'core/details', 'core/list-item', 'core/media-text'], true);
	}

	/**
	 * Gives every Blockive block in a copied subtree a fresh uid (so
	 * duplicates never share Custom CSS scopes or element ids).
	 *
	 * @param array $block
	 * @return array
	 */
	public static function reassign_uids(array $block)
	{
		if (Bpafb_Mcp_Block_Catalog::is_blockive((string) $block['blockName'])) {
			$block['attrs']['bpafbUid'] = self::new_uid();
			if ('form' === Bpafb_Mcp_Block_Catalog::short_name($block['blockName'])) {
				$block['attrs']['formId'] = substr(bin2hex(random_bytes(5)), 0, 10);
			}
		}
		foreach ($block['innerBlocks'] as $i => $child) {
			$block['innerBlocks'][$i] = self::reassign_uids($child);
		}
		return self::refresh($block);
	}

	/* ------------------------------------------------------------------
	 * Validation
	 * ------------------------------------------------------------------ */

	/**
	 * Checks content for problems before / after saving.
	 *
	 * @param array  $blocks
	 * @param string $post_type
	 * @return array { errors, warnings, suggestions, stats }
	 */
	public static function validate(array $blocks, $post_type = 'page')
	{
		$errors      = [];
		$warnings    = [];
		$suggestions = [];
		$stats       = ['blocks' => 0, 'blockive' => 0, 'core' => 0, 'h1' => 0, 'placeholders' => 0];
		$disabled    = Bpafb_Mcp_Block_Catalog::disabled_blocks();
		$registry    = WP_Block_Type_Registry::get_instance();
		$is_template = Bpafb_Mcp_Template_Type::POST_TYPE === $post_type;
		$parents     = [];

		self::walk($blocks, static function ($block, $path) use (&$errors, &$warnings, &$suggestions, &$stats, $disabled, $registry, $is_template, &$parents) {
			$name = (string) $block['blockName'];
			$parents[$path] = $name;
			if ('' === $name) {
				$warnings[] = $path . ': classic HTML outside any block. Rebuild it with blocks.';
				return;
			}
			$stats['blocks']++;
			if (!$registry->is_registered($name)) {
				$errors[] = $path . ': "' . $name . '" is not a registered block (its plugin may be inactive).';
				return;
			}
			$short    = Bpafb_Mcp_Block_Catalog::short_name($name);
			$blockive = Bpafb_Mcp_Block_Catalog::is_blockive($name);
			$attrs    = (array) $block['attrs'];
			$blockive ? $stats['blockive']++ : $stats['core']++;

			$type = $registry->get_registered($name);
			if (!empty($type->parent)) {
				$parent_path = false === strrpos($path, '.') ? '' : substr($path, 0, strrpos($path, '.'));
				$parent_name = '' === $parent_path ? '' : (isset($parents[$parent_path]) ? $parents[$parent_path] : '');
				if (!in_array($parent_name, (array) $type->parent, true)) {
					$errors[] = $path . ': "' . $short . '" must be inside ' . implode(' or ', (array) $type->parent) . '.';
				}
			}
			if ($blockive && in_array($name, $disabled, true)) {
				$warnings[] = $path . ': "' . $short . '" is turned off in Site Tools, Element Manager.';
			}
			if ($blockive && !$is_template && Bpafb_Mcp_Block_Catalog::is_template_only($short)) {
				$warnings[] = $path . ': "' . $short . '" is a Template Builder block; on a normal page it only shows this page\'s own data.';
			}
			if (!$blockive && isset(Bpafb_Mcp_Block_Guide::core_alternatives()[$name])) {
				$suggestions[] = $path . ': replace ' . $name . ' with Blockive "' . Bpafb_Mcp_Block_Guide::core_alternatives()[$name] . '".';
			}
			if ('core/html' === $name) {
				$warnings[] = $path . ': core/html block. Use real blocks for content and layout.';
			}
			if (('heading' === $short && (int) ($attrs['level'] ?? 2) === 1) || ('core/heading' === $name && 1 === (int) ($attrs['level'] ?? 2))) {
				$stats['h1']++;
			}
			if (Bpafb_Mcp_Block_Catalog::is_container($short) && 'nested-carousel-slide' !== $short && empty($block['innerBlocks'])) {
				$warnings[] = $path . ': empty ' . $short . '.';
			}
			if ('form' === $short && (!isset($attrs['actionEmail']) || $attrs['actionEmail']) && empty($attrs['emailTo'])) {
				$warnings[] = $path . ': form has no emailTo, so messages go to the site admin email. Ask the user which address should receive them.';
			}
			if ('core/image' === $name && false === strpos((string) $block['innerHTML'], 'src="http') && false === strpos((string) $block['innerHTML'], 'src="/')) {
				$warnings[] = $path . ': image without a URL.';
			}
			$json = wp_json_encode($attrs);
			if (false !== strpos((string) $json, '"#"') || false !== strpos((string) $json, 'example.com')) {
				$stats['placeholders']++;
			}
			if ($blockive && Bpafb_Mcp_Static_Markup::supports($short) && '' === trim((string) $block['innerHTML']) && 'countdown-timer' !== $short) {
				$errors[] = $path . ': "' . $short . '" has no saved HTML and will show nothing on the live site. Re-save it with update-block or save-page.';
			}
		});

		if (!$is_template && 'page' === $post_type) {
			if (0 === $stats['h1']) {
				$suggestions[] = 'No h1 heading. Give the hero headline level 1.';
			} elseif ($stats['h1'] > 1) {
				$warnings[] = $stats['h1'] . ' h1 headings. Use one h1 (the hero) and level 2 for section titles.';
			}
		}
		if ($stats['placeholders'] > 0) {
			$suggestions[] = $stats['placeholders'] . ' blocks still have placeholder links ("#" / example.com). List them for the user.';
		}

		return [
			'valid'       => empty($errors),
			'errors'      => $errors,
			'warnings'    => $warnings,
			'suggestions' => $suggestions,
			'stats'       => $stats,
		];
	}
}

/**
 * Small constant holder so the tree does not need the template class loaded first.
 */
class Bpafb_Mcp_Template_Type
{
	const POST_TYPE = 'blockive_template';
}
