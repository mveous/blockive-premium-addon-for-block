<?php
/**
 * What blocks exist and what their settings are, for the AI.
 *
 * Everything is read live from the block type registry (block.json), so
 * the MCP server always describes exactly the blocks this site has - no
 * hand-kept copy of the attributes that could drift out of date.
 *
 * Priority (see Bpafb_Mcp_Module::get_server_instructions()):
 *   1. Blockive blocks - every block of the free plugin and of Pro (they
 *      share one namespace, and Pro contains all free blocks).
 *   2. WordPress core blocks, only where no Blockive block fits.
 *
 * @package Blockive
 */

if (!defined('ABSPATH')) {
	exit; // Exit if accessed directly.
}

class Bpafb_Mcp_Block_Catalog
{
	const NS = 'blockive-premium-addon-for-block/';

	/**
	 * Blocks that also ship in the free "Blockive - Premium Addon For
	 * Block" plugin. Everything else in the namespace is Pro-only.
	 *
	 * @var string[]
	 */
	const FREE_BLOCKS = [
		'accordion', 'business-hours', 'button', 'category-list', 'contact-form-7', 'container', 'countdown-timer', 'drop-caps',
		'faq', 'funfact', 'heading', 'icon-box', 'image-accordion', 'image-box', 'image-comparison', 'lottie',
		'mailchimp', 'pie-chart', 'post-grid', 'pricing-table', 'progress-bar', 'social-icons', 'tabs', 'team',
		'testimonial', 'video', 'tb-author', 'tb-author-avatar', 'tb-breadcrumbs', 'tb-categories',
		'tb-comments-count', 'tb-featured-image', 'tb-featured-video', 'tb-modified-date', 'tb-post-content',
		'tb-post-meta', 'tb-post-title', 'tb-previous-next-navigation', 'tb-publish-date', 'tb-reading-time',
		'tb-related-posts', 'tb-tags',
	];

	/**
	 * Blocks that hold other blocks (their save() is only the inner blocks,
	 * or a wrapper around them).
	 *
	 * @var string[]
	 */
	const CONTAINER_BLOCKS = ['container', 'nested-carousel', 'nested-carousel-slide', 'off-canvas'];

	/**
	 * Core blocks the MCP server can write markup for itself. Other core
	 * blocks can still be used by passing their saved HTML in "html".
	 *
	 * @var array<string,string> name => use for.
	 */
	const CORE_BLOCKS = [
		'core/paragraph'  => 'Body text. Use for every plain paragraph (no Blockive "text" block exists).',
		'core/image'      => 'A single image (url, alt, optional link). Blockive Image Box / Gallery / Hotspot cover richer image needs.',
		'core/list'       => 'Bulleted or numbered list (inner core/list-item blocks). Prefer Blockive Icon List for feature/contact lists.',
		'core/list-item'  => 'One item inside core/list.',
		'core/heading'    => 'Fallback only. Use Blockive Heading instead.',
		'core/buttons'    => 'Fallback only. Use Blockive Button instead.',
		'core/button'     => 'Fallback only (inside core/buttons). Use Blockive Button instead.',
		'core/quote'      => 'Fallback only. Use Blockive Blockquote or Testimonial instead.',
		'core/spacer'     => 'Vertical empty space (height in px).',
		'core/separator'  => 'A horizontal line.',
		'core/group'      => 'Fallback only. Use the Blockive Container instead.',
		'core/columns'    => 'Fallback only. Use a Blockive Container with direction "row" instead.',
		'core/column'     => 'Fallback only (inside core/columns).',
		'core/shortcode'  => 'Places a plugin shortcode, e.g. a booking or newsletter form.',
		'core/html'       => 'LAST RESORT for a small embed (iframe) no block can do. Never for layout or content.',
		'core/navigation' => 'Theme menu (block themes). In Blockive headers prefer the Blockive Menu or Mega Menu block.',
		'core/embed'      => 'YouTube / Vimeo / social embeds by URL (pass "html" or use Blockive Video / Video Playlist).',
	];

	/**
	 * The shared "Advanced" tab every Blockive block has. These are
	 * rendered on the server (Blockive_Premium_Addon_For_Block::
	 * bpafb_render_block_container), so they work on any Blockive block
	 * the AI writes.
	 *
	 * @return array<string,array>
	 */
	public static function advanced_attributes()
	{
		$n = 'number';
		$s = 'string';
		$b = 'boolean';
		$sides = [];
		foreach (['Padding', 'Margin'] as $box) {
			foreach (['Top', 'Right', 'Bottom', 'Left'] as $side) {
				foreach (['', 'Tablet', 'Mobile'] as $device) {
					$sides['bpafbContainer' . $box . $side . $device] = ['type' => $n, 'description' => strtolower($box) . ' ' . strtolower($side) . ($device ? ' on ' . strtolower($device) : '') . ' (unit from bpafbContainer' . $box . 'Unit)'];
				}
			}
		}

		return array_merge(
			[
				'bpafbContainerPaddingUnit' => ['type' => $s, 'enum' => ['px', '%', 'em', 'rem'], 'default' => 'px'],
				'bpafbContainerMarginUnit'  => ['type' => $s, 'enum' => ['px', '%', 'em', 'rem'], 'default' => 'px'],
			],
			$sides,
			[
				'bpafbContainerBgType'          => ['type' => $s, 'enum' => ['color', 'gradient', 'image'], 'default' => 'color', 'description' => 'Background kind for the block wrapper.'],
				'bpafbContainerBgColor'         => ['type' => $s, 'description' => 'Background colour, e.g. #f8fafc.'],
				'bpafbContainerBgGradient'      => ['type' => $s, 'description' => 'CSS gradient, e.g. linear-gradient(135deg,#4f46e5,#9333ea). Needs bpafbContainerBgType "gradient".'],
				'bpafbContainerBgImageUrl'      => ['type' => $s, 'description' => 'Background image URL (Media Library). Needs bpafbContainerBgType "image".'],
				'bpafbContainerBgImageId'       => ['type' => $n],
				'bpafbContainerBgImageSize'     => ['type' => $s, 'enum' => ['auto', 'cover', 'contain'], 'default' => 'cover'],
				'bpafbContainerOverlayColor'    => ['type' => $s, 'description' => 'Overlay colour over a background image, e.g. rgba(0,0,0,0.5).'],
				'bpafbContainerBorderStyle'     => ['type' => $s, 'enum' => ['none', 'solid', 'dashed', 'dotted', 'double'], 'default' => 'none'],
				'bpafbContainerBorderWidth'     => ['type' => $n],
				'bpafbContainerBorderColor'     => ['type' => $s],
				'bpafbContainerBorderRadius'    => ['type' => $n, 'description' => 'Corner radius in px.'],
				'bpafbContainerBoxShadow'       => ['type' => $b],
				'bpafbContainerShadowColor'     => ['type' => $s],
				'bpafbContainerShadowBlur'      => ['type' => $n],
				'bpafbContainerShadowSpread'    => ['type' => $n],
				'bpafbContainerHoverBoxShadow'  => ['type' => $b],
				'bpafbContainerWidth'           => ['type' => $n, 'description' => 'Max width of the block wrapper (unit from bpafbContainerWidthUnit).'],
				'bpafbContainerWidthUnit'       => ['type' => $s, 'enum' => ['px', '%', 'rem', 'em', 'vw']],
				'bpafbContainerAlign'           => ['type' => $s, 'enum' => ['left', 'center', 'right']],
				'bpafbContainerMinHeight'       => ['type' => $n],
				'bpafbContainerMaxHeight'       => ['type' => $n],
				'bpafbZIndex'                   => ['type' => $n],
				'bpafbPosition'                 => ['type' => $s, 'enum' => ['static', 'relative', 'absolute', 'fixed', 'sticky']],
				'bpafbHideDesktop'              => ['type' => $b],
				'bpafbHideTablet'               => ['type' => $b],
				'bpafbHideMobile'               => ['type' => $b],
				'bpafbAnimationType'            => ['type' => $s, 'description' => 'Entrance animation on scroll, e.g. fadeIn, fadeInUp, fadeInLeft, zoomIn. "none" for none.', 'default' => 'none'],
				'bpafbAnimationDuration'        => ['type' => $n, 'default' => 800],
				'bpafbAnimationDelay'           => ['type' => $n, 'default' => 100],
				'bpafbHoverAnimation'           => ['type' => $s, 'description' => 'e.g. grow, shrink, float, pulse. "none" for none.', 'default' => 'none'],
				'bpafbHtmlId'                   => ['type' => $s, 'description' => 'HTML id (anchor) of the block, e.g. "pricing" so a menu link "#pricing" scrolls to it.'],
				'bpafbHtmlClasses'              => ['type' => $s, 'description' => 'Extra CSS classes.'],
				'bpafbCustomCss'                => ['type' => $s, 'description' => 'Custom CSS for this block only; write "selector" for the block itself, e.g. "selector:hover{transform:scale(1.02)}". Needs the unfiltered_html capability (use the add-custom-css tool).'],
				'bpafbUid'                      => ['type' => $s, 'description' => 'Set automatically. Do not change; it is also the block\'s element_id.'],
			]
		);
	}

	/**
	 * @return string[] Disabled Blockive blocks (Site Tools, Element Manager).
	 */
	public static function disabled_blocks()
	{
		$option = class_exists('Bpafb_Site_Tools') ? Bpafb_Site_Tools::OPTION_DISABLED : 'bpafb_disabled_blocks';
		return array_values(array_filter(array_map('strval', (array) get_option($option, []))));
	}

	/**
	 * @param string $name Full block name.
	 * @return bool
	 */
	public static function is_blockive($name)
	{
		return 0 === strpos((string) $name, self::NS);
	}

	/**
	 * @param string $name Full block name.
	 * @return string Short name ("heading") for Blockive blocks, the full name otherwise.
	 */
	public static function short_name($name)
	{
		return self::is_blockive($name) ? substr($name, strlen(self::NS)) : (string) $name;
	}

	/**
	 * Accepts "heading", "blockive/heading", "blockive-premium-addon-for-
	 * block/heading", "core/paragraph" or "paragraph" (core) and returns the
	 * registered full block name, or '' when no such block exists.
	 *
	 * @param string $name
	 * @return string
	 */
	public static function resolve($name)
	{
		$name = strtolower(trim((string) $name));
		if ('' === $name) {
			return '';
		}
		$registry = WP_Block_Type_Registry::get_instance();

		if (0 === strpos($name, 'blockive/')) {
			$name = self::NS . substr($name, 9);
		}
		if (false !== strpos($name, '/')) {
			return $registry->is_registered($name) ? $name : '';
		}
		if ($registry->is_registered(self::NS . $name)) {
			return self::NS . $name;
		}
		if ($registry->is_registered('core/' . $name)) {
			return 'core/' . $name;
		}
		return '';
	}

	/**
	 * @return WP_Block_Type[] name => type, Blockive blocks only.
	 */
	public static function blockive_types()
	{
		$out = [];
		foreach (WP_Block_Type_Registry::get_instance()->get_all_registered() as $name => $type) {
			if (self::is_blockive($name)) {
				$out[$name] = $type;
			}
		}
		ksort($out);
		return $out;
	}

	/**
	 * @param string $name Full block name.
	 * @return WP_Block_Type|null
	 */
	public static function type($name)
	{
		return WP_Block_Type_Registry::get_instance()->get_registered($name);
	}

	/**
	 * Static blocks store their HTML in the post (their save() runs in the
	 * browser); dynamic blocks render on the server from their attributes.
	 *
	 * @param string $name
	 * @return bool
	 */
	public static function is_static($name)
	{
		$type = self::type($name);
		return $type && !$type->is_dynamic();
	}

	/**
	 * @param string $short Short Blockive name.
	 * @return string "free" or "pro".
	 */
	public static function tier($short)
	{
		return in_array($short, self::FREE_BLOCKS, true) ? 'free' : 'pro';
	}

	/**
	 * @param string $short Short Blockive name.
	 * @return bool Whether the block only works inside a Blockive Template (tb-*).
	 */
	public static function is_template_only($short)
	{
		return 0 === strpos($short, 'tb-');
	}

	/**
	 * @param string $short
	 * @return bool
	 */
	public static function is_container($short)
	{
		return in_array($short, self::CONTAINER_BLOCKS, true);
	}

	/**
	 * One-line row for list-blocks.
	 *
	 * @param WP_Block_Type $type
	 * @return array
	 */
	public static function summary(WP_Block_Type $type)
	{
		$short = self::short_name($type->name);
		$guide = Bpafb_Mcp_Block_Guide::get($short);
		$row   = [
			'block'    => $short,
			'name'     => $type->name,
			'title'    => (string) $type->title,
			'source'   => 'blockive',
			'tier'     => self::tier($short),
			'use_for'  => $guide['use_for'] ?: (string) $type->description,
			'group'    => $guide['group'],
			'kind'     => self::is_static($type->name) ? 'static' : 'dynamic',
			'nests'    => self::is_container($short),
		];
		if ($guide['needs']) {
			$row['needs'] = $guide['needs'];
		}
		if (self::is_template_only($short)) {
			$row['only_in'] = 'Blockive Templates (header, footer, single, archive, loop item)';
		}
		if (!empty($type->parent)) {
			$row['parent'] = array_map([__CLASS__, 'short_name'], (array) $type->parent);
		}
		if (in_array($type->name, self::disabled_blocks(), true)) {
			$row['disabled'] = true;
		}
		return $row;
	}

	/**
	 * All Blockive blocks, one row each.
	 *
	 * @param bool $include_disabled
	 * @return array[]
	 */
	public static function list_blockive($include_disabled = false)
	{
		$out = [];
		foreach (self::blockive_types() as $type) {
			$row = self::summary($type);
			if (!$include_disabled && !empty($row['disabled'])) {
				continue;
			}
			$out[] = $row;
		}
		return $out;
	}

	/**
	 * The core blocks offered as a fallback.
	 *
	 * @return array[]
	 */
	public static function list_core()
	{
		$registry = WP_Block_Type_Registry::get_instance();
		$out      = [];
		foreach (self::CORE_BLOCKS as $name => $use_for) {
			if (!$registry->is_registered($name)) {
				continue;
			}
			$out[] = [
				'block'   => $name,
				'title'   => (string) $registry->get_registered($name)->title,
				'source'  => 'core',
				'use_for' => $use_for,
				'markup'  => Bpafb_Mcp_Core_Markup::supports($name) ? 'automatic' : 'pass "html"',
			];
		}
		return $out;
	}

	/**
	 * Turns a block.json attribute definition into an AI-friendly schema.
	 *
	 * @param array $def
	 * @return array
	 */
	private static function describe_attribute(array $def)
	{
		$row = ['type' => isset($def['type']) ? $def['type'] : 'string'];
		if (array_key_exists('default', $def)) {
			$row['default'] = $def['default'];
		}
		if (!empty($def['enum'])) {
			$row['enum'] = $def['enum'];
		}
		if ('array' === $row['type'] && !empty($def['default'][0]) && is_array($def['default'][0])) {
			$row['item_shape'] = array_map(
				static function ($v) {
					return is_array($v) ? (wp_is_numeric_array($v) ? 'array' : 'object') : gettype($v);
				},
				$def['default'][0]
			);
		}
		return $row;
	}

	/**
	 * Groups attribute keys so the AI can find the right one quickly.
	 *
	 * @param string $key
	 * @return string content|style|responsive|layout
	 */
	private static function attribute_group($key)
	{
		if (preg_match('/(Tablet|Mobile)$/', $key)) {
			return 'responsive';
		}
		if (preg_match('/(Color|Bg|Background|Font|LineHeight|LetterSpacing|TextTransform|TextDecoration|Shadow|Border|Radius|Opacity|Size|Unit|Weight|Spacing|Padding|Gap|Width|Height)/', $key)) {
			return 'style';
		}
		return 'content';
	}

	/**
	 * Full schema of one block.
	 *
	 * @param string $name           Full block name.
	 * @param bool   $include_style  Include style and responsive attributes.
	 * @return array|WP_Error
	 */
	public static function schema($name, $include_style = true)
	{
		$type = self::type($name);
		if (!$type) {
			return new WP_Error('bpafb_not_found', __('Unknown block. Use list-blocks for valid names.', 'blockive-premium-addon-for-block'), ['status' => 404]);
		}

		$blockive = self::is_blockive($name);
		$short    = self::short_name($name);
		$advanced = $blockive ? self::advanced_attributes() : [];
		$groups   = ['content' => [], 'style' => [], 'responsive' => []];

		foreach ((array) $type->attributes as $key => $def) {
			if ($blockive && (isset($advanced[$key]) || 0 === strpos($key, 'bpafb'))) {
				continue;
			}
			if (in_array($key, ['lock', 'metadata'], true)) {
				continue;
			}
			$group = self::attribute_group($key);
			if (!$include_style && 'content' !== $group) {
				continue;
			}
			$groups[$group][$key] = self::describe_attribute((array) $def);
		}

		$out = [
			'block'       => $short,
			'name'        => $name,
			'title'       => (string) $type->title,
			'description' => (string) $type->description,
			'source'      => $blockive ? 'blockive' : 'core',
			'kind'        => $type->is_dynamic() ? 'dynamic (rendered on the server from its attributes)' : 'static (HTML is generated for you from the attributes)',
			'attributes'  => array_filter($groups),
		];

		if (!empty($type->supports)) {
			$out['supports'] = array_keys(array_filter((array) $type->supports));
		}
		if (!empty($type->parent)) {
			$out['parent'] = (array) $type->parent;
		}
		if ($blockive) {
			$guide        = Bpafb_Mcp_Block_Guide::get($short);
			$out['tier']  = self::tier($short);
			$out['usage'] = $guide;
			$out['nests'] = self::is_container($short);
			$out['advanced_attributes_note'] = 'Every Blockive block also accepts the shared Advanced attributes (padding, margin, background, border, shadow, animation, visibility, HTML id). See get-block-styles-schema.';
			if (self::is_template_only($short)) {
				$out['only_in'] = 'Blockive Templates. It shows the current post / site data, so it does nothing useful on a normal page.';
			}
		}

		return $out;
	}

	/**
	 * Default value of every attribute (what the block looks like if
	 * nothing is set).
	 *
	 * @param string $name
	 * @return array
	 */
	public static function defaults($name)
	{
		$type = self::type($name);
		$out  = [];
		if (!$type) {
			return $out;
		}
		foreach ((array) $type->attributes as $key => $def) {
			if (is_array($def) && array_key_exists('default', $def)) {
				$out[$key] = $def['default'];
			}
		}
		return $out;
	}

	/**
	 * Free-text search over names, titles, descriptions, keywords and the
	 * curated guide.
	 *
	 * @param string $query
	 * @param int    $limit
	 * @return array[]
	 */
	public static function search($query, $limit = 10)
	{
		$words = array_filter(preg_split('/[^a-z0-9]+/', strtolower((string) $query)));
		if (empty($words)) {
			return [];
		}

		$scored = [];
		foreach (self::blockive_types() as $name => $type) {
			$short = self::short_name($name);
			$guide = Bpafb_Mcp_Block_Guide::get($short);
			$hay   = strtolower(implode(' ', array_merge(
				[$short, (string) $type->title, (string) $type->description, $guide['use_for'], $guide['group'], implode(' ', (array) $guide['aliases'])],
				(array) $type->keywords
			)));
			$score = 0;
			foreach ($words as $w) {
				if (false !== strpos($short, $w)) {
					$score += 5;
				}
				if (false !== strpos(strtolower((string) $type->title), $w)) {
					$score += 4;
				}
				if (in_array($w, (array) $guide['aliases'], true)) {
					$score += 6;
				}
				$score += substr_count($hay, $w);
			}
			if ($score > 0) {
				if (in_array($name, self::disabled_blocks(), true)) {
					$score -= 3;
				}
				$scored[] = ['score' => $score, 'row' => self::summary($type)];
			}
		}

		usort($scored, static function ($a, $b) {
			return $b['score'] <=> $a['score'];
		});

		return array_map(static function ($s) {
			return $s['row'];
		}, array_slice($scored, 0, max(1, (int) $limit)));
	}
}
