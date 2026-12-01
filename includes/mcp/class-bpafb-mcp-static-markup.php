<?php
/**
 * Server-side copies of the save() functions of Blockive's static blocks.
 *
 * A static block keeps its HTML inside the post. That HTML is normally made
 * by the block's save() function in the browser (src/<block>/save.js). An
 * AI working over MCP never opens the editor, so without this the page would
 * render empty on the live site. Each method below produces the same markup
 * its save.js does, following @wordpress/element's serializer rules (style
 * objects, boolean / aria / data attributes, JavaScript truthiness).
 *
 * If a future save.js change makes this markup drift, the editor shows the
 * block as needing an update; Bpafb_Mcp_Editor_Heal then rebuilds it
 * from its attributes automatically, so nothing is ever lost.
 *
 * KEEP IN SYNC with src/<block>/save.js.
 *
 * @package Blockive
 */

if (!defined('ABSPATH')) {
	exit; // Exit if accessed directly.
}

class Bpafb_Mcp_Static_Markup
{
	const FREE_DOMAIN = 'blockive-premium-addon-for-block';

	/**
	 * CSS properties written as plain numbers (no "px"): the exact list of
	 * @wordpress/element's serializer (CSS_PROPERTIES_SUPPORTS_UNITLESS),
	 * which differs from React's (e.g. "flex: 1" is saved as "flex:1px").
	 *
	 * @var string[]
	 */
	const UNITLESS = [
		'animation', 'animationIterationCount', 'baselineShift', 'borderImageOutset', 'borderImageSlice',
		'borderImageWidth', 'columnCount', 'cx', 'cy', 'fillOpacity', 'flexGrow', 'flexShrink', 'floodOpacity',
		'fontWeight', 'gridColumnEnd', 'gridColumnStart', 'gridRowEnd', 'gridRowStart', 'lineHeight', 'opacity',
		'order', 'orphans', 'r', 'rx', 'ry', 'shapeImageThreshold', 'stopOpacity', 'strokeDasharray',
		'strokeDashoffset', 'strokeMiterlimit', 'strokeOpacity', 'strokeWidth', 'tabSize', 'widows', 'x', 'y',
		'zIndex', 'zoom',
	];

	/**
	 * HTML boolean attributes: written bare when true, left out when false.
	 *
	 * @var string[]
	 */
	const BOOLEAN_ATTRS = [
		'allowfullscreen', 'allowpaymentrequest', 'allowusermedia', 'async', 'autofocus', 'autoplay', 'checked',
		'controls', 'default', 'defer', 'disabled', 'download', 'formnovalidate', 'hidden', 'ismap', 'itemscope',
		'loop', 'multiple', 'muted', 'nomodule', 'novalidate', 'open', 'playsinline', 'readonly', 'required',
		'reversed', 'selected', 'typemustmatch',
	];

	const VOID_TAGS = ['area', 'base', 'br', 'col', 'command', 'embed', 'hr', 'img', 'input', 'keygen', 'link', 'meta', 'param', 'source', 'track', 'wbr'];

	/**
	 * Methods for each static block (short name => method).
	 *
	 * @var array<string,string>
	 */
	const RENDERERS = [
		'accordion'             => 'accordion',
		'business-hours'        => 'business_hours',
		'button'                => 'button',
		'contact-form-7'        => 'contact_form_7',
		'countdown-timer'       => 'countdown_timer',
		'drop-caps'             => 'drop_caps',
		'faq'                   => 'faq',
		'funfact'               => 'funfact',
		'heading'               => 'heading',
		'icon-box'              => 'icon_box',
		'image-accordion'       => 'image_accordion',
		'image-box'             => 'image_box',
		'image-comparison'      => 'image_comparison',
		'lottie'                => 'lottie',
		'mailchimp'             => 'mailchimp',
		'nested-carousel-slide' => 'nested_carousel_slide',
		'pie-chart'             => 'pie_chart',
		'pricing-table'         => 'pricing_table',
		'progress-bar'          => 'progress_bar',
		'social-icons'          => 'social_icons',
		'tabs'                  => 'tabs',
		'team'                  => 'team',
		'testimonial'           => 'testimonial',
		'video'                 => 'video',
	];

	/**
	 * @var string Short name of the block being rendered.
	 */
	private static $current = '';

	/**
	 * @param string $short Short Blockive name.
	 * @return bool
	 */
	public static function supports($short)
	{
		return isset(self::RENDERERS[$short]);
	}

	/**
	 * Saved markup for one static Blockive block.
	 *
	 * @param string $short  Short Blockive name.
	 * @param array  $attrs  Attributes as stored (defaults are merged in here).
	 * @param int    $inner  Number of inner blocks (only nested-carousel-slide has any).
	 * @return string[]|null innerContent parts (strings; null marks where each
	 *                       inner block goes), or null when this block is not static.
	 */
	public static function inner_content($short, array $attrs, $inner = 0)
	{
		if (!self::supports($short)) {
			return null;
		}

		$name  = Bpafb_Mcp_Block_Catalog::NS . $short;
		$attrs = array_merge(Bpafb_Mcp_Block_Catalog::defaults($name), $attrs);

		self::$current = $short;
		$method        = self::RENDERERS[$short];

		if ('nested-carousel-slide' === $short) {
			$open  = self::open_tag('div', self::block_props($attrs, ['className' => self::ncs_class($attrs)]));
			$parts = [$open];
			for ($i = 0; $i < $inner; $i++) {
				$parts[] = null;
			}
			$parts[] = '</div>';
			return $parts;
		}

		$html = (string) self::$method($attrs);
		return [$html];
	}

	/* ------------------------------------------------------------------
	 * JavaScript semantics
	 * ------------------------------------------------------------------ */

	/**
	 * JavaScript truthiness ("0" is truthy, [] is truthy, 0 / "" / null are not).
	 *
	 * @param mixed $v
	 * @return bool
	 */
	public static function truthy($v)
	{
		if (null === $v || false === $v || '' === $v) {
			return false;
		}
		if (is_int($v) || is_float($v)) {
			return 0 != $v && !is_nan((float) $v); // phpcs:ignore Universal.Operators.StrictComparisons.LooseNotEqual
		}
		return true;
	}

	/**
	 * A value as JavaScript prints it inside a template literal.
	 *
	 * @param mixed $v
	 * @return string
	 */
	public static function js($v)
	{
		if (null === $v) {
			return 'undefined';
		}
		if (true === $v) {
			return 'true';
		}
		if (false === $v) {
			return 'false';
		}
		if (is_float($v)) {
			if (floor($v) == $v && abs($v) < 1e15) { // phpcs:ignore Universal.Operators.StrictComparisons.LooseEqual
				return (string) (int) $v;
			}
			return rtrim(rtrim(sprintf('%.15F', $v), '0'), '.');
		}
		if (is_array($v)) {
			return implode(',', array_map([__CLASS__, 'js'], $v));
		}
		return (string) $v;
	}

	/**
	 * `a || b`.
	 *
	 * @param mixed $a
	 * @param mixed $b
	 * @return mixed
	 */
	private static function o($a, $b)
	{
		return self::truthy($a) ? $a : $b;
	}

	/**
	 * Value of a destructured attribute with a default (`{ x = 'px' }`):
	 * the default applies only when the value is undefined.
	 *
	 * @param array  $a
	 * @param string $key
	 * @param mixed  $default
	 * @return mixed
	 */
	private static function d(array $a, $key, $default)
	{
		return array_key_exists($key, $a) && null !== $a[$key] ? $a[$key] : $default;
	}

	/**
	 * @param array  $a
	 * @param string $key
	 * @return mixed
	 */
	private static function v(array $a, $key)
	{
		return array_key_exists($key, $a) ? $a[$key] : null;
	}

	/**
	 * Same rules as src/utils/safe-url.js getSafeUrl().
	 *
	 * @param mixed    $url
	 * @param string[] $protocols
	 * @param bool     $allow_anchor
	 * @return mixed
	 */
	public static function safe_url($url, array $protocols = ['http:', 'https:', 'mailto:', 'tel:'], $allow_anchor = true)
	{
		if (!self::truthy($url)) {
			return $url;
		}
		$stripped = str_replace(["\t", "\n", "\r"], '', trim((string) $url));
		if (0 === strpos($stripped, '/') || ($allow_anchor && 0 === strpos($stripped, '#'))) {
			return $url;
		}
		if (!preg_match('/^([a-zA-Z][a-zA-Z0-9+.\-]*:)/', $stripped, $m)) {
			return $url;
		}
		return in_array(strtolower($m[1]), $protocols, true) ? $url : '';
	}

	/* ------------------------------------------------------------------
	 * Element serializer (@wordpress/element rules)
	 * ------------------------------------------------------------------ */

	/**
	 * @param array $style Property => value, in insertion order.
	 * @return string|null
	 */
	private static function style_string(array $style)
	{
		$parts = [];
		foreach ($style as $prop => $value) {
			if (null === $value) {
				continue;
			}
			$name = 0 === strpos($prop, '--') ? $prop : strtolower(preg_replace('/([A-Z])/', '-$1', $prop));
			if ((is_int($value) || is_float($value)) && 0 != $value && 0 !== strpos($prop, '--') && !in_array($prop, self::UNITLESS, true)) { // phpcs:ignore Universal.Operators.StrictComparisons.LooseNotEqual
				$value = self::js($value) . 'px';
			} else {
				$value = self::js($value);
			}
			$parts[] = $name . ':' . $value;
		}
		return empty($parts) ? null : implode(';', $parts);
	}

	/**
	 * @param array $attrs
	 * @return string
	 */
	private static function attr_string(array $attrs)
	{
		$out = '';
		foreach ($attrs as $key => $value) {
			if (null === $value || 'key' === $key || 'children' === $key) {
				continue;
			}
			$name = 'className' === $key ? 'class' : ('htmlFor' === $key ? 'for' : $key);
			if (!preg_match('/^(viewBox|preserveAspectRatio)$/', $name)) {
				$name = strtolower($name);
			}
			if ('style' === $name && is_array($value)) {
				$value = self::style_string($value);
				if (null === $value) {
					continue;
				}
			}
			$is_boolean = in_array($name, self::BOOLEAN_ATTRS, true);
			if ($is_boolean && false === $value) {
				continue;
			}
			$meaningful = $is_boolean || 0 === strpos($name, 'data-') || 0 === strpos($name, 'aria-') || in_array($name, ['contenteditable', 'draggable', 'spellcheck'], true);
			if (is_bool($value) && !$meaningful) {
				continue;
			}
			$out .= ' ' . $name;
			if ($is_boolean) {
				continue;
			}
			$out .= '="' . str_replace(['&', '"'], ['&amp;', '&quot;'], self::js($value)) . '"';
		}
		return $out;
	}

	/**
	 * Plain text child (escaped like @wordpress/escape-html escapeHTML()).
	 *
	 * @param mixed $text
	 * @return string
	 */
	private static function t($text)
	{
		if (null === $text || false === $text || true === $text) {
			return '';
		}
		return str_replace(['&', '<'], ['&amp;', '&lt;'], self::js($text));
	}

	/**
	 * @param string $tag
	 * @param array  $attrs
	 * @return string
	 */
	private static function open_tag($tag, array $attrs)
	{
		return '<' . $tag . self::attr_string($attrs) . '>';
	}

	/**
	 * An element. $children are already-serialized HTML strings.
	 *
	 * @param string          $tag
	 * @param array           $attrs
	 * @param string|string[] $children
	 * @return string
	 */
	private static function el($tag, array $attrs = [], $children = [])
	{
		if (in_array($tag, self::VOID_TAGS, true)) {
			return '<' . $tag . self::attr_string($attrs) . '/>';
		}
		$children = is_array($children) ? implode('', $children) : (string) $children;
		return self::open_tag($tag, $attrs) . $children . '</' . $tag . '>';
	}

	/**
	 * RichText.Content: the value is HTML and is printed as-is.
	 *
	 * @param string|null $tag
	 * @param array       $attrs
	 * @param mixed       $value
	 * @return string
	 */
	private static function rich($tag, array $attrs, $value)
	{
		$value = null === $value ? '' : (string) $value;
		return $tag ? self::el($tag, $attrs, $value) : $value;
	}

	/**
	 * useBlockProps.save(): the generated block class, the custom class
	 * name, and the block supports (align, anchor, colour, typography).
	 *
	 * @param array $a     Block attributes.
	 * @param array $props className, style and other props.
	 * @return array
	 */
	private static function block_props(array $a, array $props = [])
	{
		$classes = ['wp-block-blockive-premium-addon-for-block-' . self::$current];
		if (!empty($props['className'])) {
			$classes = array_merge($classes, preg_split('/\s+/', trim($props['className'])));
		}
		if (!empty($a['className'])) {
			$classes = array_merge($classes, preg_split('/\s+/', trim($a['className'])));
		}
		if (!empty($a['align']) && in_array($a['align'], ['wide', 'full', 'left', 'center', 'right'], true)) {
			$classes[] = 'align' . $a['align'];
		}

		$style = isset($props['style']) && is_array($props['style']) ? $props['style'] : [];
		$sup   = isset($a['style']) && is_array($a['style']) ? $a['style'] : [];

		$type     = Bpafb_Mcp_Block_Catalog::type(Bpafb_Mcp_Block_Catalog::NS . self::$current);
		$supports = $type && is_array($type->supports) ? $type->supports : [];

		// Colour support (only when the block declares it; some blocks
		// have their own "textColor" attribute that is not this support).
		if (!empty($supports['color'])) {
			if (!empty($a['textColor'])) {
				$classes[] = 'has-text-color';
				$classes[] = 'has-' . sanitize_html_class($a['textColor']) . '-color';
			} elseif (!empty($sup['color']['text'])) {
				$classes[] = 'has-text-color';
				$style['color'] = $sup['color']['text'];
			}
			if (!empty($sup['elements']['link']['color']['text'])) {
				$classes[] = 'has-link-color';
			}
		}

		// Typography support.
		if (!empty($supports['typography'])) {
			if (!empty($a['fontSize']) && is_string($a['fontSize'])) {
				$classes[] = 'has-' . sanitize_html_class($a['fontSize']) . '-font-size';
			}
			if (!empty($a['fontFamily']) && is_string($a['fontFamily'])) {
				$classes[] = 'has-' . sanitize_html_class($a['fontFamily']) . '-font-family';
			}
			if (!empty($sup['typography']) && is_array($sup['typography'])) {
				foreach (['fontSize', 'lineHeight', 'fontWeight', 'fontStyle', 'textTransform', 'textDecoration', 'letterSpacing'] as $key) {
					if (isset($sup['typography'][$key]) && '' !== $sup['typography'][$key]) {
						$style[$key] = (string) $sup['typography'][$key];
					}
				}
			}
		}

		$out = ['className' => implode(' ', array_values(array_unique(array_filter($classes, 'strlen'))))];
		if (!empty($a['anchor']) && !empty($supports['anchor'])) {
			$out['id'] = $a['anchor'];
		}
		if (!empty($style)) {
			$out['style'] = $style;
		}
		foreach ($props as $key => $value) {
			if (!in_array($key, ['className', 'style'], true)) {
				$out[$key] = $value;
			}
		}
		return $out;
	}

	/* ------------------------------------------------------------------
	 * Shared style helpers (src/components/*)
	 * ------------------------------------------------------------------ */

	private static function shadow($enabled, $color, $blur, $spread)
	{
		if (!self::truthy($enabled)) {
			return 'none';
		}
		$color  = null === $color ? 'rgba(0,0,0,0.15)' : $color;
		$blur   = null === $blur ? 15 : $blur;
		$spread = null === $spread ? 0 : $spread;
		return '0 4px ' . self::js($blur) . 'px ' . self::js($spread) . 'px ' . self::js($color);
	}

	/**
	 * getTypographyStyles(values, prefix).
	 *
	 * @param array  $v      fontFamily, fontSize, fontSizeUnit, ...
	 * @param string $prefix
	 * @return array
	 */
	private static function typography(array $v, $prefix)
	{
		$s  = [];
		$fu = null === self::v($v, 'fontSizeUnit') ? 'px' : $v['fontSizeUnit'];
		$lu = null === self::v($v, 'letterSpacingUnit') ? 'px' : $v['letterSpacingUnit'];
		if (self::truthy(self::v($v, 'fontFamily'))) {
			$s[$prefix . '-font-family'] = $v['fontFamily'];
		}
		if (null !== self::v($v, 'fontSize')) {
			$s[$prefix . '-font-size'] = self::js($v['fontSize']) . self::js($fu);
		}
		if (self::truthy(self::v($v, 'fontWeight'))) {
			$s[$prefix . '-font-weight'] = $v['fontWeight'];
		}
		if (null !== self::v($v, 'lineHeight')) {
			$s[$prefix . '-line-height'] = $v['lineHeight'];
		}
		if (null !== self::v($v, 'letterSpacing')) {
			$s[$prefix . '-letter-spacing'] = self::js($v['letterSpacing']) . self::js($lu);
		}
		if (self::truthy(self::v($v, 'textTransform'))) {
			$s[$prefix . '-text-transform'] = $v['textTransform'];
		}
		if (self::truthy(self::v($v, 'textDecoration'))) {
			$s[$prefix . '-text-decoration'] = $v['textDecoration'];
		}
		return $s;
	}

	/**
	 * Typography values for attributes named with a prefix ("title" =>
	 * titleFontFamily, titleFontSize, ...).
	 *
	 * @param array  $a
	 * @param string $p
	 * @return array
	 */
	private static function typo_attrs(array $a, $p)
	{
		$keys = ['FontFamily', 'FontSize', 'FontSizeUnit', 'FontWeight', 'LineHeight', 'LetterSpacing', 'LetterSpacingUnit', 'TextTransform', 'TextDecoration'];
		$out  = [];
		foreach ($keys as $k) {
			$out[lcfirst($k)] = self::v($a, $p . $k);
		}
		return $out;
	}

	/**
	 * getBorderStyles(values, prefix).
	 *
	 * @param array  $a
	 * @param string $prefix
	 * @return array
	 */
	private static function border(array $a, $prefix)
	{
		$s    = [];
		$type = null === self::v($a, 'borderType') ? 'none' : $a['borderType'];
		$wu   = null === self::v($a, 'borderWidthUnit') ? 'px' : $a['borderWidthUnit'];
		$ru   = null === self::v($a, 'borderRadiusUnit') ? 'px' : $a['borderRadiusUnit'];
		if (self::truthy($type) && 'none' !== $type) {
			$s[$prefix . '-border-style'] = $type;
			if (null !== self::v($a, 'borderWidth')) {
				$s[$prefix . '-border-width'] = self::js($a['borderWidth']) . self::js($wu);
			}
			if (self::truthy(self::v($a, 'borderColor'))) {
				$s[$prefix . '-border-color'] = $a['borderColor'];
			}
		} else {
			$s[$prefix . '-border-style'] = 'none';
		}
		if (null !== self::v($a, 'borderRadius')) {
			$s[$prefix . '-border-radius'] = self::js($a['borderRadius']) . self::js($ru);
		}
		return $s;
	}

	private static function animate_class(array $a)
	{
		$type = self::v($a, 'animationType');
		return 'none' !== $type ? 'bpafb-animate-' . self::js($type) : '';
	}

	/* ------------------------------------------------------------------
	 * Blocks
	 * ------------------------------------------------------------------ */

	private static function heading(array $a)
	{
		$style = [];
		if (self::truthy(self::v($a, 'alignment'))) {
			$style['textAlign'] = $a['alignment'];
		}
		$x = self::v($a, 'textShadowX');
		$y = self::v($a, 'textShadowY');
		$b = self::v($a, 'textShadowBlur');
		if (self::truthy($x) || self::truthy($y) || self::truthy($b)) {
			$style['textShadow'] = self::js(self::o($x, 0)) . 'px ' . self::js(self::o($y, 0)) . 'px ' . self::js(self::o($b, 0)) . 'px ' . self::js(self::o(self::v($a, 'textShadowColor'), '#000'));
		}
		$blend = self::v($a, 'blendMode');
		if (self::truthy($blend) && 'normal' !== $blend) {
			$style['mixBlendMode'] = $blend;
		}
		if ('none' !== self::v($a, 'animationType')) {
			$style['animationDuration'] = self::v($a, 'animationDuration');
			$style['animationDelay']    = self::v($a, 'animationDelay');
		}

		$link    = self::safe_url(self::v($a, 'link'));
		// A linked heading's root element is the <a>, so the editor cannot
		// read an "anchor" id or custom class back from the <h*>: leave them out, as the
		// editor would (use bpafbHtmlId for anchors instead).
		$props   = self::block_props(self::truthy($link) ? array_diff_key($a, ['anchor' => 1, 'className' => 1]) : $a, ['className' => self::animate_class($a), 'style' => $style]);
		$tag     = 'h' . self::js(self::v($a, 'level'));
		$content = self::rich($tag, $props, self::v($a, 'content'));

		if (self::truthy($link)) {
			$target = self::v($a, 'linkTarget');
			return self::el('a', [
				'href'   => $link,
				'target' => $target,
				'rel'    => '_blank' === $target ? 'noopener noreferrer' : null,
				'style'  => ['textDecoration' => 'none'],
			], $content);
		}
		return $content;
	}

	private static function button(array $a)
	{
		$align = self::v($a, 'alignment');
		$style = [
			'--bpafb-btn-text-color'       => self::v($a, 'textColor'),
			'--bpafb-btn-bg-color'         => self::v($a, 'bgColor'),
			'--bpafb-btn-text-color-hover' => self::v($a, 'textColorHover'),
			'--bpafb-btn-bg-color-hover'   => self::v($a, 'bgColorHover'),
			'--bpafb-btn-badge-text-color' => self::v($a, 'badgeTextColor'),
			'--bpafb-btn-badge-bg-color'   => self::v($a, 'badgeBgColor'),
			'--bpafb-btn-icon-spacing'     => self::js(self::v($a, 'iconSpacing')) . 'px',
			'--bpafb-btn-width'            => 'full' === self::v($a, 'buttonWidth') ? '100%' : 'auto',
			'--bpafb-btn-justify'          => 'left' === $align ? 'flex-start' : ('right' === $align ? 'flex-end' : ('justify' === $align ? 'stretch' : 'center')),
			'--bpafb-btn-border-color-hover' => self::v($a, 'borderColorHover'),
			'--bpafb-btn-shadow'           => self::shadow(self::v($a, 'boxShadow'), self::v($a, 'shadowColor'), self::v($a, 'shadowBlur'), self::v($a, 'shadowSpread')),
			'--bpafb-btn-shadow-hover'     => self::shadow(self::v($a, 'hoverBoxShadow'), self::v($a, 'hoverShadowColor'), self::v($a, 'hoverShadowBlur'), self::v($a, 'hoverShadowSpread')),
		];
		$style = array_merge(
			$style,
			self::typography(['fontFamily' => self::v($a, 'fontFamily'), 'fontSize' => self::v($a, 'fontSize'), 'fontSizeUnit' => self::d($a, 'fontSizeUnit', 'px'), 'fontWeight' => self::v($a, 'fontWeight'), 'lineHeight' => self::v($a, 'lineHeight'), 'letterSpacing' => self::v($a, 'letterSpacing'), 'letterSpacingUnit' => self::d($a, 'letterSpacingUnit', 'px'), 'textTransform' => self::v($a, 'textTransform'), 'textDecoration' => self::v($a, 'textDecoration')], '--bpafb-btn-text'),
			self::border(['borderType' => self::v($a, 'borderType'), 'borderWidth' => self::v($a, 'borderWidth'), 'borderWidthUnit' => self::d($a, 'borderWidthUnit', 'px'), 'borderRadius' => self::v($a, 'borderRadius'), 'borderRadiusUnit' => self::d($a, 'borderRadiusUnit', 'px'), 'borderColor' => self::v($a, 'borderColor')], '--bpafb-btn')
		);

		$props = self::block_props($a, ['className' => 'bpafb-button-wrapper bpafb-button-align-' . self::js($align), 'style' => $style]);

		$icon     = self::v($a, 'icon');
		$show     = self::truthy(self::v($a, 'showIcon'));
		$position = self::v($a, 'iconPosition');
		$inner    = '';
		if (self::truthy(self::v($a, 'badgeText'))) {
			$inner .= self::el('span', ['className' => 'bpafb-button-badge'], self::t($a['badgeText']));
		}
		if ($show && 'left' === $position && self::truthy($icon)) {
			$inner .= self::el('i', ['className' => self::js($icon) . ' bpafb-button-icon bpafb-button-icon--left']);
		}
		if (self::truthy(self::v($a, 'text'))) {
			$inner .= self::rich('span', ['className' => 'bpafb-button-text'], $a['text']);
		}
		if ($show && 'right' === $position && self::truthy($icon)) {
			$inner .= self::el('i', ['className' => self::js($icon) . ' bpafb-button-icon bpafb-button-icon--right']);
		}
		$inner = self::el('span', ['className' => 'bpafb-button-inner'], $inner);

		$url    = self::safe_url(self::v($a, 'url'));
		$target = self::truthy(self::v($a, 'linkTarget'));
		$link   = self::truthy($url)
			? self::el('a', ['href' => $url, 'className' => 'bpafb-button-link', 'target' => $target ? '_blank' : null, 'rel' => $target ? 'noopener noreferrer' : null], $inner)
			: self::el('div', ['className' => 'bpafb-button-link'], $inner);

		return self::el('div', $props, $link);
	}

	private static function icon_box(array $a)
	{
		$bw    = self::v($a, 'iconBorderWidth');
		$style = [
			'--bpafb-ib-icon-size'         => self::js(self::v($a, 'iconSize')) . 'px',
			'--bpafb-ib-icon-color'        => self::v($a, 'iconColor'),
			'--bpafb-ib-icon-color-hover'  => self::v($a, 'iconColorHover'),
			'--bpafb-ib-icon-bg'           => self::v($a, 'iconBgColor'),
			'--bpafb-ib-icon-bg-hover'     => self::v($a, 'iconBgColorHover'),
			'--bpafb-ib-icon-padding'      => self::js(self::v($a, 'iconPadding')) . 'px',
			'--bpafb-ib-icon-radius'       => self::js(self::v($a, 'iconBorderRadius')) . 'px',
			'--bpafb-ib-title-color'       => self::v($a, 'titleColor'),
			'--bpafb-ib-title-color-hover' => self::v($a, 'titleColorHover'),
			'--bpafb-ib-desc-color'        => self::v($a, 'descColor'),
			'--bpafb-ib-box-bg'            => self::v($a, 'boxBgColor'),
			'--bpafb-ib-box-bg-hover'      => self::v($a, 'boxBgColorHover'),
			'--bpafb-ib-alignment'         => self::v($a, 'boxAlignment'),
			'--bpafb-ib-icon-border-color' => self::v($a, 'iconBorderColor'),
			'--bpafb-ib-icon-border-width' => self::truthy($bw) ? self::js($bw) . 'px' : null,
			'--bpafb-ib-icon-border-style' => self::v($a, 'iconBorderStyle'),
			'--bpafb-ib-shadow'            => self::shadow(self::v($a, 'boxShadow'), self::v($a, 'shadowColor'), self::v($a, 'shadowBlur'), self::v($a, 'shadowSpread')),
			'--bpafb-ib-shadow-hover'      => self::shadow(self::v($a, 'hoverBoxShadow'), self::v($a, 'hoverShadowColor'), self::v($a, 'hoverShadowBlur'), self::v($a, 'hoverShadowSpread')),
		];
		$style = array_merge(
			$style,
			self::typography(self::typo_attrs($a, 'title'), '--bpafb-ib-title'),
			self::typography(self::typo_attrs($a, 'desc'), '--bpafb-ib-desc'),
			self::border($a, '--bpafb-ib-box')
		);

		$props = self::block_props($a, ['className' => 'bpafb-icon-box-wrapper bpafb-icon-box--' . self::js(self::v($a, 'iconPosition')), 'style' => $style]);

		$content = '';
		if (self::truthy(self::v($a, 'icon'))) {
			$content .= self::el('div', ['className' => 'bpafb-icon-box-icon-wrapper'], self::el('i', ['className' => self::js($a['icon']) . ' bpafb-icon-box-icon']));
		}
		$text = '';
		if (self::truthy(self::v($a, 'title'))) {
			$text .= self::rich(self::js(self::v($a, 'titleTag')), ['className' => 'bpafb-icon-box-title'], $a['title']);
		}
		if (self::truthy(self::v($a, 'description'))) {
			$text .= self::rich('div', ['className' => 'bpafb-icon-box-description'], $a['description']);
		}
		$content .= self::el('div', ['className' => 'bpafb-icon-box-content'], $text);

		$url = self::safe_url(self::v($a, 'url'));
		if (self::truthy($url)) {
			$target  = self::truthy(self::v($a, 'linkTarget'));
			$content = self::el('a', ['href' => $url, 'className' => 'bpafb-icon-box-link', 'target' => $target ? '_blank' : null, 'rel' => $target ? 'noopener noreferrer' : null], $content);
		}
		return self::el('div', $props, $content);
	}

	private static function image_box(array $a)
	{
		$valign = self::v($a, 'verticalAlign');
		$style  = [
			'--bpafb-imgbox-img-radius'        => self::js(self::v($a, 'imageRadius')) . 'px',
			'--bpafb-imgbox-title-color'       => self::v($a, 'titleColor'),
			'--bpafb-imgbox-title-color-hover' => self::v($a, 'titleColorHover'),
			'--bpafb-imgbox-desc-color'        => self::v($a, 'descColor'),
			'--bpafb-imgbox-link-color'        => self::v($a, 'linkColor'),
			'--bpafb-imgbox-link-color-hover'  => self::v($a, 'linkColorHover'),
			'--bpafb-imgbox-box-bg'            => self::v($a, 'boxBgColor'),
			'--bpafb-imgbox-box-bg-hover'      => self::v($a, 'boxBgColorHover'),
			'--bpafb-imgbox-spacing'           => self::js(self::v($a, 'imageSpacing')) . 'px',
			'--bpafb-imgbox-align'             => self::v($a, 'contentAlign'),
			'--bpafb-imgbox-valign'            => 'top' === $valign ? 'flex-start' : ('bottom' === $valign ? 'flex-end' : 'center'),
			'--bpafb-imgbox-img-width'         => self::v($a, 'imageSize'),
		];
		$props = self::block_props($a, ['className' => 'bpafb-image-box-wrapper bpafb-image-box--' . self::js(self::v($a, 'imagePosition')), 'style' => $style]);

		$content = '';
		if (self::truthy(self::v($a, 'imageUrl'))) {
			$content .= self::el('div', ['className' => 'bpafb-image-box-img-wrapper'], self::el('img', ['src' => $a['imageUrl'], 'alt' => self::v($a, 'imageAlt'), 'className' => 'bpafb-image-box-img']));
		}
		$text = '';
		if (self::truthy(self::v($a, 'title'))) {
			$text .= self::rich(self::js(self::v($a, 'titleTag')), ['className' => 'bpafb-image-box-title'], $a['title']);
		}
		if (self::truthy(self::v($a, 'description'))) {
			$text .= self::rich('div', ['className' => 'bpafb-image-box-description'], $a['description']);
		}
		if (self::truthy(self::v($a, 'linkUrl')) && self::truthy(self::v($a, 'linkText'))) {
			$text .= self::rich('div', ['className' => 'bpafb-image-box-link'], $a['linkText']);
		}
		$content .= self::el('div', ['className' => 'bpafb-image-box-content'], $text);

		$url = self::safe_url(self::v($a, 'linkUrl'));
		if (self::truthy($url)) {
			$target  = self::truthy(self::v($a, 'linkTarget'));
			$content = self::el('a', ['href' => $url, 'className' => 'bpafb-image-box-link-wrapper', 'target' => $target ? '_blank' : null, 'rel' => $target ? 'noopener noreferrer' : null], $content);
		}
		return self::el('div', $props, $content);
	}

	/**
	 * Accordion and FAQ share the same toggle icons.
	 *
	 * @param string $icon   plus-minus|chevron|angle|none
	 * @param string $prefix bpafb-accordion|bpafb-faq
	 * @return string
	 */
	private static function toggle_icons($icon, $prefix)
	{
		$pairs = ['plus-minus' => ['fa-plus', 'fa-minus'], 'chevron' => ['fa-chevron-down', 'fa-chevron-up'], 'angle' => ['fa-angle-down', 'fa-angle-up']];
		if ('none' === $icon || !isset($pairs[$icon])) {
			return '';
		}
		return self::el('span', ['className' => $prefix . '-icon bpafb-icon-open'], self::el('i', ['className' => 'fas ' . $pairs[$icon][0]]))
			. self::el('span', ['className' => $prefix . '-icon bpafb-icon-close', 'style' => ['display' => 'none']], self::el('i', ['className' => 'fas ' . $pairs[$icon][1]]));
	}

	private static function accordion(array $a)
	{
		$normal = self::shadow(self::v($a, 'boxShadow'), self::v($a, 'shadowColor'), self::v($a, 'shadowBlur'), self::v($a, 'shadowSpread'));
		$hover  = self::shadow(self::v($a, 'hoverBoxShadow'), self::v($a, 'hoverShadowColor'), self::v($a, 'hoverShadowBlur'), self::v($a, 'hoverShadowSpread'));
		$style  = array_merge(
			[
				'--bpafb-accordion-title-color'        => self::v($a, 'titleColor'),
				'--bpafb-accordion-title-active-color' => self::v($a, 'titleActiveColor'),
				'--bpafb-accordion-title-bg'           => self::v($a, 'titleBgColor'),
				'--bpafb-accordion-content-color'      => self::v($a, 'contentColor'),
				'--bpafb-accordion-content-bg'         => self::v($a, 'contentBgColor'),
			],
			self::typography(self::typo_attrs($a, 'title'), '--bpafb-accordion-title'),
			self::border($a, '--bpafb-accordion')
		);
		if ('none' !== $normal) {
			$style['--bpafb-accordion-shadow'] = $normal;
		}
		if ('none' !== $hover) {
			$style['--bpafb-accordion-shadow-hover'] = $hover;
		}
		if ('none' !== self::v($a, 'animationType')) {
			$style['animationDuration'] = self::v($a, 'animationDuration');
			$style['animationDelay']    = self::v($a, 'animationDelay');
		}
		$props = self::block_props($a, ['className' => 'bpafb-accordion-wrapper ' . self::animate_class($a), 'style' => $style]);

		$html  = '';
		$icon  = self::v($a, 'icon');
		$ialign = self::v($a, 'iconAlign');
		foreach (array_values((array) self::v($a, 'items')) as $i => $item) {
			$item  = (array) $item;
			$first = 0 === $i;
			$id    = self::truthy(self::v($item, 'id')) ? $item['id'] : $i;
			$icons = self::toggle_icons($icon, 'bpafb-accordion');
			$head  = ('left' === $ialign ? $icons : '') . self::rich('span', ['className' => 'bpafb-accordion-title'], self::v($item, 'title')) . ('right' === $ialign ? $icons : '');
			$html .= self::el('div', ['className' => 'bpafb-accordion-item ' . ($first ? 'active' : '')], [
				self::el('div', ['className' => 'bpafb-accordion-header flex-align-' . self::js($ialign), 'role' => 'button', 'tabIndex' => '0', 'aria-expanded' => $first, 'aria-controls' => 'bpafb-accordion-content-' . self::js($id)], $head),
				self::el('div', ['className' => 'bpafb-accordion-content', 'id' => 'bpafb-accordion-content-' . self::js($id), 'style' => ['display' => $first ? 'block' : 'none']], self::rich('p', [], self::v($item, 'content'))),
			]);
		}
		return self::el('div', $props, $html);
	}

	private static function faq(array $a)
	{
		$style = [
			'--bpafb-faq-title-color'        => self::v($a, 'titleColor'),
			'--bpafb-faq-title-active-color' => self::v($a, 'titleActiveColor'),
			'--bpafb-faq-title-bg'           => self::v($a, 'titleBgColor'),
			'--bpafb-faq-content-color'      => self::v($a, 'contentColor'),
			'--bpafb-faq-content-bg'         => self::v($a, 'contentBgColor'),
		];
		if (self::truthy(self::v($a, 'titleColorHover'))) {
			$style['--bpafb-faq-title-color-hover'] = $a['titleColorHover'];
		}
		if (self::truthy(self::v($a, 'titleBgColorHover'))) {
			$style['--bpafb-faq-title-bg-hover'] = $a['titleBgColorHover'];
		}
		$style['--bpafb-faq-shadow']       = self::shadow(self::v($a, 'boxShadow'), self::v($a, 'shadowColor'), self::v($a, 'shadowBlur'), self::v($a, 'shadowSpread'));
		$style['--bpafb-faq-shadow-hover'] = self::shadow(self::v($a, 'hoverBoxShadow'), self::v($a, 'hoverShadowColor'), self::v($a, 'hoverShadowBlur'), self::v($a, 'hoverShadowSpread'));
		$style = array_merge($style, self::typography(self::typo_attrs($a, 'question'), '--bpafb-faq-title'), self::border($a, '--bpafb-faq'));
		if ('none' !== self::v($a, 'animationType')) {
			$style['animationDuration'] = self::v($a, 'animationDuration');
			$style['animationDelay']    = self::v($a, 'animationDelay');
		}
		$props = self::block_props($a, ['className' => 'bpafb-faq-wrapper ' . self::animate_class($a), 'style' => $style]);

		$html = '';
		if (self::truthy(self::v($a, 'headingText'))) {
			$html .= self::rich(self::js(self::v($a, 'headingTag')), ['className' => 'bpafb-faq-main-heading', 'style' => ['textAlign' => self::v($a, 'headingAlign'), 'color' => self::v($a, 'headingColor'), 'marginBottom' => '20px']], $a['headingText']);
		}
		$icon   = self::v($a, 'icon');
		$ialign = self::v($a, 'iconAlign');
		foreach (array_values((array) self::v($a, 'items')) as $i => $item) {
			$item  = (array) $item;
			$first = 0 === $i;
			$id    = self::truthy(self::v($item, 'id')) ? $item['id'] : $i;
			$icons = self::toggle_icons($icon, 'bpafb-faq');
			$head  = ('left' === $ialign ? $icons : '') . self::rich(self::js(self::v($a, 'titleTag')), ['className' => 'bpafb-faq-title'], self::v($item, 'title')) . ('right' === $ialign ? $icons : '');
			$html .= self::el('div', ['className' => 'bpafb-faq-item ' . ($first ? 'active' : '')], [
				self::el('div', ['className' => 'bpafb-faq-header flex-align-' . self::js($ialign), 'role' => 'button', 'tabIndex' => '0', 'aria-expanded' => $first, 'aria-controls' => 'bpafb-faq-content-' . self::js($id)], $head),
				self::el('div', ['className' => 'bpafb-faq-content', 'id' => 'bpafb-faq-content-' . self::js($id), 'style' => ['display' => $first ? 'block' : 'none']], self::rich('p', [], self::v($item, 'content'))),
			]);
		}
		return self::el('div', $props, $html);
	}

	private static function tabs(array $a)
	{
		$style = [
			'--bpafb-tab-bg'           => self::v($a, 'tabBgColor'),
			'--bpafb-tab-active-bg'    => self::v($a, 'tabActiveColor'),
			'--bpafb-tab-text'         => self::v($a, 'textColor'),
			'--bpafb-tab-active-text'  => self::v($a, 'textActiveColor'),
			'--bpafb-tab-content-bg'   => self::v($a, 'contentBgColor'),
			'--bpafb-tab-content-text' => self::v($a, 'contentTextColor'),
			'--bpafb-tab-radius'       => self::js(self::v($a, 'tabBorderRadius')) . 'px',
		];
		$props = self::block_props($a, ['className' => 'bpafb-tabs-wrapper', 'style' => $style]);
		$uid   = self::js(self::v($a, 'bpafbUid'));
		$items = array_values((array) self::v($a, 'items'));

		$nav = '';
		$panes = '';
		foreach ($items as $i => $item) {
			$item  = (array) $item;
			$first = 0 === $i;
			$key   = self::js(self::truthy(self::v($item, 'id')) ? $item['id'] : $i);
			$tab   = 'bpafb-tab-' . $uid . '-' . $key;
			$panel = 'bpafb-tabpanel-' . $uid . '-' . $key;
			$nav  .= self::el('div', ['id' => $tab, 'className' => 'bpafb-tab-pill ' . ($first ? 'active' : ''), 'role' => 'tab', 'tabIndex' => 0, 'aria-selected' => $first, 'aria-controls' => $panel],
				self::el('div', ['style' => ['flex' => 1, 'textAlign' => 'center']], self::rich('span', ['className' => 'bpafb-tab-title'], self::v($item, 'title'))));
			$panes .= self::el('div', ['id' => $panel, 'className' => 'bpafb-tab-pane ' . ($first ? 'active' : ''), 'role' => 'tabpanel', 'aria-labelledby' => $tab],
				self::rich('div', ['className' => 'bpafb-tab-content-text'], self::v($item, 'content')));
		}

		return self::el('div', $props, [
			self::el('div', ['className' => 'bpafb-tabs-nav-track', 'role' => 'tablist'], $nav),
			self::el('div', ['className' => 'bpafb-tabs-content-area'], $panes),
		]);
	}

	private static function pricing_table(array $a)
	{
		$bbw   = self::v($a, 'buttonBorderWidth');
		$bbr   = self::v($a, 'buttonBorderRadius');
		$bw    = self::v($a, 'borderWidth');
		$br    = self::v($a, 'borderRadius');
		$style = [
			'--bpafb-pt-header-bg'             => self::o(self::v($a, 'headerBgColor'), '#4f46e5'),
			'--bpafb-pt-header-title-color'    => self::o(self::v($a, 'headerTitleColor'), '#ffffff'),
			'--bpafb-pt-header-subtitle-color' => self::o(self::v($a, 'headerSubtitleColor'), '#ffffff'),
			'--bpafb-pt-price-color'           => self::o(self::v($a, 'priceColor'), '#0f172a'),
			'--bpafb-pt-feature-text'          => self::o(self::v($a, 'featureTextColor'), '#475569'),
			'--bpafb-pt-button-bg'             => self::o(self::v($a, 'buttonBgColor'), '#4f46e5'),
			'--bpafb-pt-button-text'           => self::o(self::v($a, 'buttonTextColor'), '#ffffff'),
			'--bpafb-pt-btn-border-color'      => self::o(self::v($a, 'buttonBorderColor'), 'transparent'),
			'--bpafb-pt-btn-border-width'      => self::js(null !== $bbw ? $bbw : 0) . 'px',
			'--bpafb-pt-btn-border-radius'     => self::js(null !== $bbr ? $bbr : 50) . 'px',
			'--bpafb-pt-badge-bg'              => self::o(self::v($a, 'badgeBgColor'), 'linear-gradient(135deg, #ef4444, #b91c1c)'),
			'--bpafb-pt-badge-color'           => self::o(self::v($a, 'badgeTextColor'), '#ffffff'),
			'--bpafb-pt-box-bg'                => self::o(self::v($a, 'boxBgColor'), '#ffffff'),
			'--bpafb-pt-borderColor'           => self::o(self::v($a, 'borderColor'), '#f1f5f9'),
			'--bpafb-pt-borderWidth'           => self::js(null !== $bw ? $bw : 1) . 'px',
			'--bpafb-pt-borderRadius'          => self::js(null !== $br ? $br : 16) . 'px',
			'--bpafb-pt-columns'               => self::v($a, 'columns'),
			'--bpafb-pt-column-gap'            => self::js(self::v($a, 'columnGap')) . 'px',
		];
		$props = self::block_props($a, ['className' => 'bpafb-pricing-wrapper align' . self::js(self::o(self::v($a, 'alignment'), 'center')), 'style' => $style]);

		$per_table = [
			'headerBgColor' => '--bpafb-pt-header-bg', 'headerTitleColor' => '--bpafb-pt-header-title-color', 'headerSubtitleColor' => '--bpafb-pt-header-subtitle-color',
			'priceColor' => '--bpafb-pt-price-color', 'featureTextColor' => '--bpafb-pt-feature-text', 'buttonBgColor' => '--bpafb-pt-button-bg',
			'buttonTextColor' => '--bpafb-pt-button-text', 'buttonBorderColor' => '--bpafb-pt-btn-border-color', 'badgeBgColor' => '--bpafb-pt-badge-bg',
			'badgeTextColor' => '--bpafb-pt-badge-color', 'boxBgColor' => '--bpafb-pt-box-bg',
		];

		$layout = self::o(self::v($a, 'layoutStyle'), 'style1');
		$grid   = '';
		$tables = self::v($a, 'tables');
		if (self::truthy($tables)) {
			foreach ((array) $tables as $table) {
				$table  = (array) $table;
				$tstyle = [];
				foreach ($per_table as $key => $var) {
					if (self::truthy(self::v($table, $key))) {
						$tstyle[$var] = $table[$key];
					}
				}
				$featured = self::truthy(self::v($table, 'isFeatured'));
				$card     = '';
				if ($featured) {
					$card .= self::el('div', ['className' => 'bpafb-pricing-badge'], self::t(self::v($table, 'featuredBadge')));
				}
				$card .= self::el('div', ['className' => 'bpafb-pricing-header'], [
					self::rich('h3', ['className' => 'bpafb-pricing-title'], self::v($table, 'title')),
					self::rich('p', ['className' => 'bpafb-pricing-subtitle'], self::v($table, 'subtitle')),
				]);
				if (self::truthy(self::v($table, 'image'))) {
					$card .= self::el('div', ['className' => 'bpafb-pricing-image-wrap', 'style' => ['margin' => '20px 0']], self::el('img', ['src' => $table['image'], 'alt' => 'Pricing Plan', 'style' => ['maxWidth' => '100%', 'height' => 'auto', 'display' => 'block', 'margin' => '0 auto']]));
				}
				$card .= self::el('div', ['className' => 'bpafb-pricing-price-area'], [
					self::el('span', ['className' => 'bpafb-pricing-currency'], self::t(self::v($table, 'currency'))),
					self::rich('span', ['className' => 'bpafb-pricing-amount'], self::v($table, 'price')),
					self::el('span', ['className' => 'bpafb-pricing-period'], self::t(self::v($table, 'period'))),
				]);
				$features = '';
				if (self::truthy(self::v($table, 'features'))) {
					foreach ((array) $table['features'] as $feature) {
						$feature = (array) $feature;
						$active  = self::truthy(self::v($feature, 'active'));
						$features .= self::el('li', ['className' => $active ? 'active' : 'inactive'], [
							self::el('i', ['className' => self::js(self::o(self::v($feature, 'icon'), $active ? 'fas fa-check' : 'fas fa-times'))]),
							self::rich('span', [], self::v($feature, 'text')),
						]);
					}
				}
				$card .= self::el('ul', ['className' => 'bpafb-pricing-features'], $features);
				$card .= self::el('div', ['className' => 'bpafb-pricing-footer'], self::el('a', ['href' => self::o(self::safe_url(self::v($table, 'buttonUrl')), '#'), 'className' => 'bpafb-pricing-button'], self::rich(null, [], self::v($table, 'buttonText'))));

				$grid .= self::el('div', [
					'className' => 'bpafb-pricing-table bpafb-pricing-' . self::js($layout) . ' ' . ($featured ? 'is-featured' : '') . ' ' . (self::truthy(self::v($a, 'boxShadow')) ? 'has-shadow' : ''),
					'style'     => $tstyle,
				], $card);
			}
		}
		return self::el('div', $props, self::el('div', ['className' => 'bpafb-pricing-grid'], $grid));
	}

	private static function testimonial(array $a)
	{
		$style = [
			'--bpafb-testimonial-text-color'     => self::v($a, 'textColor'),
			'--bpafb-testimonial-desc-color'     => self::v($a, 'descColor'),
			'--bpafb-testimonial-position-color' => self::v($a, 'positionColor'),
			'--bpafb-testimonial-bg-color'       => self::v($a, 'bgColor'),
			'--bpafb-arrow-color'                => self::v($a, 'arrowColor'),
			'--bpafb-arrow-bg-color'             => self::v($a, 'arrowBgColor'),
			'--bpafb-card-border-width'          => self::js(self::v($a, 'cardBorderWidth')) . 'px',
			'--bpafb-card-border-radius'         => self::js(self::v($a, 'cardBorderRadius')) . 'px',
			'--bpafb-card-border-color'          => self::v($a, 'cardBorderColor'),
			'--bpafb-card-box-shadow'            => self::truthy(self::v($a, 'enableBoxShadow')) ? self::js(self::v($a, 'boxShadowHOffset')) . 'px ' . self::js(self::v($a, 'boxShadowVOffset')) . 'px ' . self::js(self::v($a, 'boxShadowBlur')) . 'px ' . self::js(self::v($a, 'boxShadowSpread')) . 'px ' . self::js(self::v($a, 'boxShadowColor')) : 'none',
			'--bpafb-dot-color'                  => self::v($a, 'dotColor'),
			'--bpafb-active-dot-color'           => self::v($a, 'activeDotColor'),
		];
		$props = self::block_props($a, [
			'className' => 'bpafb-testimonial-wrapper bpafb-testimonial-' . self::js(self::v($a, 'style')) . ' bpafb-image-pos-' . self::js(self::v($a, 'imagePosition')) . ' bpafb-image-style-' . self::js(self::v($a, 'imageStyle')) . ' bpafb-text-align-' . self::js(self::v($a, 'textAlign')),
			'style'     => $style,
		]);

		$items = array_values((array) self::v($a, 'testimonials'));
		$html  = '';
		foreach ($items as $i => $t) {
			$t     = (array) $t;
			$inner = '';
			if (self::truthy(self::v($a, 'showImage')) && self::truthy(self::v($t, 'image'))) {
				$inner .= self::el('img', ['src' => $t['image'], 'alt' => self::v($t, 'name'), 'className' => 'bpafb-testimonial-image']);
			}
			$wrap = self::el('p', ['className' => 'bpafb-testimonial-content'], self::t(self::v($t, 'content')));
			if (self::truthy(self::v($a, 'showRating'))) {
				$rating = self::v($t, 'rating');
				$stars  = '';
				$count  = is_numeric($rating) ? max(0, (int) $rating) : 1;
				for ($s = 0; $s < $count; $s++) {
					$stars .= self::el('span', ['className' => 'bpafb-star', 'aria-hidden' => 'true'], '★');
				}
				$wrap .= self::el('div', ['className' => 'bpafb-testimonial-rating', 'role' => 'img', 'aria-label' => self::js($rating) . ' ' . __('out of 5 stars', self::FREE_DOMAIN)], $stars); // phpcs:ignore WordPress.WP.I18n.TextDomainMismatch -- matches the free plugin's save.js string.
			}
			$wrap  .= self::el('p', ['className' => 'bpafb-testimonial-name'], self::t(self::v($t, 'name')));
			$wrap  .= self::el('p', ['className' => 'bpafb-testimonial-designation'], self::t(self::v($t, 'designation')));
			$inner .= self::el('div', ['className' => 'bpafb-testimonial-text-wrap'], $wrap);
			$html  .= self::el('div', ['className' => 'bpafb-testimonial-item ' . (0 === $i ? 'active' : ''), 'data-index' => $i], $inner);
		}

		if (self::truthy(self::v($a, 'showArrows'))) {
			$arrow = self::v($a, 'arrowIcon');
			$html .= self::el('button', ['className' => 'bpafb-arrow bpafb-prev', 'type' => 'button', 'aria-label' => __('Previous testimonial', self::FREE_DOMAIN)], 'chevron' === $arrow ? '‹' : ('long-arrow' === $arrow ? '←' : '❮')); // phpcs:ignore WordPress.WP.I18n.TextDomainMismatch
			$html .= self::el('button', ['className' => 'bpafb-arrow bpafb-next', 'type' => 'button', 'aria-label' => __('Next testimonial', self::FREE_DOMAIN)], 'chevron' === $arrow ? '›' : ('long-arrow' === $arrow ? '→' : '❯')); // phpcs:ignore WordPress.WP.I18n.TextDomainMismatch
		}
		if (self::truthy(self::v($a, 'showDots'))) {
			$dots = '';
			foreach ($items as $i => $unused) {
				$dots .= self::el('button', ['className' => 'bpafb-dot ' . (0 === $i ? 'active' : ''), 'type' => 'button', 'data-index' => $i, 'aria-label' => __('Go to testimonial', self::FREE_DOMAIN) . ' ' . ($i + 1)]); // phpcs:ignore WordPress.WP.I18n.TextDomainMismatch
			}
			$html .= self::el('div', ['className' => 'bpafb-testimonial-dots'], $dots);
		}
		if (self::truthy(self::v($a, 'autoPlay'))) {
			$html .= self::el('button', ['type' => 'button', 'className' => 'bpafb-testimonial-autoplay-toggle', 'aria-pressed' => 'false', 'aria-label' => __('Pause automatic slideshow', self::FREE_DOMAIN)], self::el('span', ['className' => 'bpafb-autoplay-icon', 'aria-hidden' => 'true'], '⏸')); // phpcs:ignore WordPress.WP.I18n.TextDomainMismatch
		}

		$slider = self::el('div', [
			'className'           => 'bpafb-testimonial-slider',
			'data-show-dots'      => self::v($a, 'showDots'),
			'data-show-arrows'    => self::v($a, 'showArrows'),
			'data-autoplay'       => self::v($a, 'autoPlay'),
			'data-autoplay-speed' => self::v($a, 'autoPlaySpeed'),
			'data-infinite-loop'  => self::v($a, 'infiniteLoop'),
		], $html);

		return self::el('div', $props, $slider);
	}

	private static function team(array $a)
	{
		$style = [
			'--bpafb-team-text-color'     => self::v($a, 'textColor'),
			'--bpafb-team-desc-color'     => self::v($a, 'descColor'),
			'--bpafb-team-position-color' => self::v($a, 'positionColor'),
			'--bpafb-team-bg-color'       => self::v($a, 'bgColor'),
			'--bpafb-team-columns'        => self::v($a, 'columns'),
			'--bpafb-team-column-gap'     => self::js(self::v($a, 'columnGap')) . 'px',
			'--bpafb-card-border-width'   => self::js(self::v($a, 'cardBorderWidth')) . 'px',
			'--bpafb-card-border-radius'  => self::js(self::v($a, 'cardBorderRadius')) . 'px',
			'--bpafb-card-border-color'   => self::v($a, 'cardBorderColor'),
			'--bpafb-card-box-shadow'     => self::truthy(self::v($a, 'enableBoxShadow')) ? self::js(self::v($a, 'boxShadowHOffset')) . 'px ' . self::js(self::v($a, 'boxShadowVOffset')) . 'px ' . self::js(self::v($a, 'boxShadowBlur')) . 'px ' . self::js(self::v($a, 'boxShadowSpread')) . 'px ' . self::js(self::v($a, 'boxShadowColor')) : 'none',
			'--bpafb-image-border-width'  => self::js(self::v($a, 'imageBorderWidth')) . 'px',
			'--bpafb-image-border-color'  => self::v($a, 'imageBorderColor'),
		];
		$props = self::block_props($a, ['className' => 'bpafb-team-wrapper bpafb-image-style-' . self::js(self::v($a, 'imageStyle')), 'style' => $style]);

		$cards = '';
		foreach ((array) self::v($a, 'members') as $m) {
			$m    = (array) $m;
			$card = '';
			if (self::truthy(self::v($a, 'showImage')) && self::truthy(self::v($m, 'image'))) {
				$card .= self::el('img', ['src' => $m['image'], 'alt' => self::v($m, 'name'), 'className' => 'bpafb-team-image']);
			}
			$card  .= self::el('h3', ['className' => 'bpafb-team-name'], self::t(self::v($m, 'name')));
			$card  .= self::el('p', ['className' => 'bpafb-team-role'], self::t(self::v($m, 'role')));
			$card  .= self::el('p', ['className' => 'bpafb-team-bio'], self::t(self::v($m, 'bio')));
			$cards .= self::el('div', ['className' => 'bpafb-team-card'], $card);
		}
		return self::el('div', $props, self::el('div', ['className' => 'bpafb-team-grid'], $cards));
	}

	private static function business_hours(array $a)
	{
		$style = array_merge(
			[
				'--bpafb-bh-title-color'           => self::v($a, 'titleColor'),
				'--bpafb-bh-container-bg'          => self::v($a, 'containerBgColor'),
				'--bpafb-bh-item-bg'               => self::v($a, 'itemBgColor'),
				'--bpafb-bh-item-text-color'       => self::v($a, 'itemTextColor'),
				'--bpafb-bh-today-bg'              => self::v($a, 'todayBgColor'),
				'--bpafb-bh-today-text-color'      => self::v($a, 'todayTextColor'),
				'--bpafb-bh-closed-color'          => self::v($a, 'closedColor'),
				'--bpafb-bh-item-bg-hover'         => self::v($a, 'itemBgColorHover'),
				'--bpafb-bh-item-text-color-hover' => self::v($a, 'itemTextColorHover'),
				'--bpafb-bh-shadow'                => self::shadow(self::v($a, 'boxShadow'), self::v($a, 'shadowColor'), self::v($a, 'shadowBlur'), self::v($a, 'shadowSpread')),
				'--bpafb-bh-shadow-hover'          => self::shadow(self::v($a, 'hoverBoxShadow'), self::v($a, 'hoverShadowColor'), self::v($a, 'hoverShadowBlur'), self::v($a, 'hoverShadowSpread')),
			],
			self::typography(self::typo_attrs($a, 'day'), '--bpafb-bh-day'),
			self::typography(self::typo_attrs($a, 'time'), '--bpafb-bh-time'),
			self::border($a, '--bpafb-bh-container')
		);
		$props = self::block_props($a, ['className' => 'bpafb-business-hours-wrapper', 'style' => $style, 'data-highlight-today' => self::truthy(self::v($a, 'highlightToday')) ? 'true' : 'false']);

		$format = self::v($a, 'timeFormat');
		$fmt    = static function ($time) use ($format) {
			if (!self::truthy($time)) {
				return '';
			}
			if ('12' === $format) {
				$parts = explode(':', (string) $time);
				$hrs   = isset($parts[0]) ? $parts[0] : '';
				$min   = isset($parts[1]) ? $parts[1] : '';
				if ('' === $hrs || '' === $min) {
					return $time;
				}
				$suffix = 'AM';
				$h      = (int) $hrs;
				if ($h >= 12) {
					$suffix = 'PM';
					if ($h > 12) {
						$h -= 12;
					}
				}
				if (0 === $h) {
					$h = 12;
				}
				return str_pad((string) $h, 2, '0', STR_PAD_LEFT) . ':' . $min . ' ' . $suffix;
			}
			return $time;
		};
		$labels = ['monday' => 'Monday', 'tuesday' => 'Tuesday', 'wednesday' => 'Wednesday', 'thursday' => 'Thursday', 'friday' => 'Friday', 'saturday' => 'Saturday', 'sunday' => 'Sunday'];

		$container = '';
		if (self::truthy(self::v($a, 'title'))) {
			$container .= self::rich('h3', ['className' => 'bpafb-business-hours-title'], $a['title']);
		}
		$list = '';
		foreach ((array) self::v($a, 'hours') as $hour) {
			$hour = (array) $hour;
			$day  = self::v($hour, 'day');
			$time = self::truthy(self::v($hour, 'isClosed'))
				? self::el('span', ['className' => 'bpafb-business-hours-time closed'], self::t(self::v($hour, 'closedText')))
				: self::el('span', ['className' => 'bpafb-business-hours-time'], self::t($fmt(self::v($hour, 'openTime'))) . ' - ' . self::t($fmt(self::v($hour, 'closeTime'))));
			$list .= self::el('div', ['className' => 'bpafb-business-hours-item', 'data-day' => $day], self::el('span', ['className' => 'bpafb-business-hours-day'], self::t(isset($labels[$day]) ? $labels[$day] : $day)) . $time);
		}
		$container .= self::el('div', ['className' => 'bpafb-business-hours-list'], $list);

		return self::el('div', $props, self::el('div', ['className' => 'bpafb-business-hours-container'], $container));
	}

	private static function countdown_timer(array $a)
	{
		$block = 'block' === self::v($a, 'styleType');
		$gap   = self::v($a, 'gap');
		$style = [
			'--bpafb-cd-gap'          => null !== $gap ? self::js($gap) . 'px' : '20px',
			'--bpafb-cd-box-bg'       => $block ? self::o(self::v($a, 'boxBgColor'), 'transparent') : 'transparent',
			'--bpafb-cd-borderWidth'  => $block ? self::js(self::o(self::v($a, 'boxBorderWidth'), 0)) . 'px' : '0px',
			'--bpafb-cd-borderColor'  => $block ? self::o(self::v($a, 'boxBorderColor'), 'transparent') : 'transparent',
			'--bpafb-cd-borderRadius' => $block ? self::js(self::o(self::v($a, 'boxBorderRadius'), 0)) . 'px' : '0px',
			'--bpafb-cd-number-color' => self::o(self::v($a, 'numberColor'), 'inherit'),
			'--bpafb-cd-label-color'  => self::o(self::v($a, 'labelColor'), 'inherit'),
		];
		if ('none' !== self::v($a, 'animationType')) {
			$style['animationDuration'] = self::o(self::v($a, 'animationDuration'), '1s');
			$style['animationDelay']    = self::o(self::v($a, 'animationDelay'), '0s');
		}
		$props = self::block_props($a, ['className' => 'bpafb-countdown-style-' . self::js(self::v($a, 'styleType')) . ' align' . self::js(self::v($a, 'alignment')) . ' ' . self::animate_class($a), 'style' => $style]);

		$evergreen = 'evergreen' === self::v($a, 'timerType');
		if (!$evergreen && !self::truthy(self::v($a, 'targetDate'))) {
			return '';
		}

		$wrapper = [
			'className'        => 'bpafb-countdown-wrapper',
			'data-target-date' => $evergreen ? null : self::v($a, 'targetDate'),
		];
		if ($evergreen) {
			$h = self::v($a, 'evergreenHours');
			$m = self::v($a, 'evergreenMinutes');
			$wrapper['data-evergreen']    = (string) max(60, (((int) self::o($h, 0)) * 60 + (int) self::o($m, 0)) * 60);
			$wrapper['data-evergreen-id'] = self::truthy(self::v($a, 'evergreenId')) ? $a['evergreenId'] : null;
		} elseif (is_int(self::v($a, 'targetTimestamp')) || is_float(self::v($a, 'targetTimestamp'))) {
			$wrapper['data-target-time'] = self::js($a['targetTimestamp']);
		}
		$expire = self::v($a, 'expireAction');
		if (self::truthy($expire) && 'none' !== $expire) {
			$wrapper['data-expire-action'] = $expire;
			if ('redirect' === $expire) {
				$wrapper['data-expire-redirect'] = self::truthy(self::v($a, 'expireRedirect')) ? $a['expireRedirect'] : null;
			}
		}
		$wrapper['role']       = 'timer';
		$wrapper['aria-live']  = 'off';
		$wrapper['aria-label'] = __('Countdown timer', self::FREE_DOMAIN); // phpcs:ignore WordPress.WP.I18n.TextDomainMismatch

		$items = '';
		foreach (['days' => 'Days', 'hours' => 'Hours', 'minutes' => 'Minutes', 'seconds' => 'Seconds'] as $key => $label) {
			if (self::truthy(self::v($a, 'show' . $label))) {
				$items .= self::el('div', ['className' => 'bpafb-countdown-item bpafb-cd-' . $key], [
					self::el('div', ['className' => 'bpafb-countdown-number'], '00'),
					self::el('div', ['className' => 'bpafb-countdown-label'], self::t(self::v($a, 'label' . $label))),
				]);
			}
		}
		$html = self::el('div', $wrapper, $items);
		if ('message' === $expire) {
			$html .= self::el('div', ['className' => 'bpafb-countdown-expired', 'hidden' => true], self::t(self::v($a, 'expireMessage')));
		}
		return self::el('div', $props, $html);
	}

	private static function drop_caps(array $a)
	{
		$view   = self::v($a, 'view');
		$shape  = self::v($a, 'shape');
		$radius = self::v($a, 'borderRadius');
		$style  = [
			'textAlign'               => self::v($a, 'alignment'),
			'--bpafb-dc-space'        => self::js(self::v($a, 'space')) . 'px',
			'--bpafb-dc-pd'           => self::js(self::v($a, 'dropCapPadding')) . 'px',
			'--bpafb-dc-color'        => self::o(self::v($a, 'secondaryColor'), 'inherit'),
			'--bpafb-dc-bg'           => 'stacked' === $view ? self::o(self::v($a, 'primaryColor'), '#000') : 'transparent',
			'--bpafb-dc-border-width' => 'framed' === $view ? self::js(self::v($a, 'borderWidth')) . 'px' : '0px',
			'--bpafb-dc-border-style' => self::o(self::v($a, 'borderType'), 'solid'),
			'--bpafb-dc-border-color' => self::o(self::v($a, 'primaryColor'), '#000'),
			'--bpafb-dc-radius'       => (is_numeric($radius) && $radius > 0) ? self::js($radius) . 'px' : ('circle' === $shape ? '50%' : ('rounded' === $shape ? '5px' : '0')),
			'--bpafb-dc-shadow'       => self::shadow(self::v($a, 'boxShadow'), self::v($a, 'shadowColor'), self::v($a, 'shadowBlur'), self::v($a, 'shadowSpread')),
			'--bpafb-dc-shadow-hover' => self::shadow(self::v($a, 'hoverBoxShadow'), self::v($a, 'hoverShadowColor'), self::v($a, 'hoverShadowBlur'), self::v($a, 'hoverShadowSpread')),
		];
		$style = array_merge($style, self::typography([
			'fontFamily' => self::v($a, 'fontFamily'), 'fontSize' => self::v($a, 'size'), 'fontSizeUnit' => self::d($a, 'sizeUnit', 'px'), 'fontWeight' => self::v($a, 'fontWeight'),
			'lineHeight' => self::v($a, 'lineHeight'), 'letterSpacing' => self::v($a, 'letterSpacing'), 'letterSpacingUnit' => self::d($a, 'letterSpacingUnit', 'px'),
			'textTransform' => self::v($a, 'textTransform'), 'textDecoration' => self::v($a, 'textDecoration'),
		], '--bpafb-dc-letter'));
		$props = self::block_props($a, ['className' => 'has-drop-cap is-view-' . self::js($view) . ' is-shape-' . self::js($shape), 'style' => $style]);
		return self::rich('p', $props, self::v($a, 'content'));
	}

	private static function funfact(array $a)
	{
		$columns = self::v($a, 'columns');
		$props   = self::block_props($a, ['className' => 'bpafb-funfact-wrapper bpafb-columns-' . self::js($columns)]);
		unset($props['style']);
		$props['data-duration'] = self::o(self::v($a, 'duration'), 1000);
		$props['style']         = ['--bpafb-funfact-columns' => self::o($columns, 3), '--bpafb-funfact-gap' => self::js(self::v($a, 'gap')) . 'px'];

		$color = self::v($a, 'numberColor');
		$items = '';
		foreach ((array) self::o(self::v($a, 'items'), []) as $item) {
			$item   = (array) $item;
			$number = self::el('div', ['className' => 'bpafb-funfact-number'], [
				self::el('span', ['className' => 'bpafb-funfact-prefix', 'style' => ['color' => $color]], self::t(self::o(self::v($item, 'prefix'), ''))),
				self::el('span', ['className' => 'bpafb-funfact-counter', 'data-count' => self::o(self::v($item, 'number'), '0'), 'style' => ['color' => $color]], '0'),
				self::el('span', ['className' => 'bpafb-funfact-suffix', 'style' => ['color' => $color]], self::t(self::o(self::v($item, 'suffix'), ''))),
			]);
			$title  = self::el('h3', ['className' => 'bpafb-funfact-title', 'style' => ['color' => self::v($a, 'textColor')]], self::t(self::o(self::v($item, 'title'), '')));
			$items .= self::el('div', ['className' => 'bpafb-funfact-item'], self::el('div', ['className' => 'bpafb-funfact-content'], $number . $title));
		}
		return self::el('div', $props, $items);
	}

	private static function progress_bar(array $a)
	{
		$h     = self::v($a, 'barHeight');
		$r     = self::v($a, 'borderRadius');
		$style = [
			'--bpafb-pb-height'        => self::js(null !== $h ? $h : 18) . 'px',
			'--bpafb-pb-radius'        => self::js(null !== $r ? $r : 50) . 'px',
			'--bpafb-pb-title-color'   => self::o(self::v($a, 'titleColor'), '#1e293b'),
			'--bpafb-pb-percent-color' => self::o(self::v($a, 'percentageColor'), '#1e293b'),
			'--bpafb-pb-track-bg'      => self::o(self::v($a, 'trackColor'), '#f1f5f9'),
			'--bpafb-pb-inner-text'    => self::o(self::v($a, 'innerTextColor'), '#ffffff'),
			'textAlign'                => self::o(self::v($a, 'alignment'), 'left'),
		];
		$bar   = self::v($a, 'barColor');
		$fill  = ['width' => self::js(self::v($a, 'percentage')) . '%'];
		if (self::truthy($bar) && false !== strpos((string) $bar, 'gradient')) {
			$fill['backgroundImage'] = $bar;
		} else {
			$fill['backgroundColor'] = self::o($bar, '#4f46e5');
		}

		$layout   = self::v($a, 'layoutStyle');
		$pct      = self::v($a, 'percentage');
		$show_pct = self::truthy(self::v($a, 'displayPercentage'));
		$striped  = self::truthy(self::v($a, 'isStriped'));
		$animated = self::truthy(self::v($a, 'isAnimated'));
		$title    = self::v($a, 'title');

		$html = '';
		if ('standard' === $layout) {
			$head = self::rich('span', ['className' => 'bpafb-pb-title'], $title);
			if ($show_pct) {
				$head .= self::el('span', ['className' => 'bpafb-pb-percentage'], self::el('span', ['className' => 'bpafb-pb-number'], self::t($pct)) . '%');
			}
			$html .= self::el('div', ['className' => 'bpafb-pb-header'], $head);
		}
		$fill_inner = '';
		if ('inside' === $layout) {
			$c = self::rich('span', ['className' => 'bpafb-pb-inner-title'], $title);
			if ($show_pct) {
				$c .= self::el('span', ['className' => 'bpafb-pb-inner-percent'], self::el('span', ['className' => 'bpafb-pb-number', 'style' => ['opacity' => $animated ? 0 : 1]], self::t($pct)) . '%');
			}
			$fill_inner = self::el('div', ['className' => 'bpafb-pb-inner-content'], $c);
		}
		$html .= self::el('div', [
			'className'     => 'bpafb-pb-track',
			'role'          => 'progressbar',
			'aria-valuenow' => $pct,
			'aria-valuemin' => 0,
			'aria-valuemax' => 100,
			'aria-label'    => self::o($title, __('Progress', self::FREE_DOMAIN)), // phpcs:ignore WordPress.WP.I18n.TextDomainMismatch
		], self::el('div', ['className' => 'bpafb-pb-fill ' . ($striped ? 'bpafb-pb-striped' : '') . ' ' . ($striped && $animated ? 'bpafb-pb-striped-animated' : ''), 'style' => $fill], $fill_inner));

		$wrapper = self::el('div', [
			'className'              => 'bpafb-progress-bar-wrapper bpafb-pb-style-' . self::js(self::o($layout, 'standard')),
			'style'                  => $style,
			'data-blockive-progress' => true,
			'data-percentage'        => $pct,
			'data-duration'          => self::o(self::v($a, 'animationDuration'), 1500),
		], $html);

		return self::el('div', self::block_props($a), $wrapper);
	}

	private static function social_icons(array $a)
	{
		$props = self::block_props($a, ['className' => 'bpafb-social-icons-wrapper bpafb-align-' . self::js(self::v($a, 'alignment')) . ' bpafb-social-shape-' . self::js(self::v($a, 'shape')) . ' bpafb-social-hover-' . self::js(self::v($a, 'hoverAnimation'))]);
		$items = array_values((array) self::v($a, 'items'));
		$size  = self::v($a, 'iconSize');
		$pad   = self::v($a, 'iconPadding');
		$custom = 'custom' === self::v($a, 'colorType');
		$html  = '';
		$last  = count($items) - 1;
		foreach ($items as $i => $item) {
			$item = (array) $item;
			$dim  = self::js((is_numeric($size) ? $size : 0) + ((is_numeric($pad) ? $pad : 0) * 2)) . 'px';
			$html .= self::el('a', [
				'href'       => self::o(self::safe_url(self::v($item, 'link')), '#'),
				'className'  => 'bpafb-social-icon-item',
				'target'     => '_blank',
				'rel'        => 'noopener noreferrer',
				'style'      => [
					'backgroundColor' => $custom ? self::v($a, 'customPrimaryColor') : self::v($item, 'color'),
					'color'           => $custom ? self::v($a, 'customSecondaryColor') : '#ffffff',
					'fontSize'        => self::js($size) . 'px',
					'padding'         => self::js($pad) . 'px',
					'marginRight'     => $i === $last ? 0 : self::js(self::v($a, 'iconSpacing')) . 'px',
					'width'           => $dim,
					'height'          => $dim,
				],
				'aria-label' => 'Visit our ' . self::js(self::v($item, 'network')),
			], self::el('i', ['className' => self::v($item, 'icon')]));
		}
		return self::el('div', $props, $html);
	}

	private static function image_accordion(array $a)
	{
		$style = [
			'--bpafb-image-accordion-title-color'   => self::v($a, 'titleColor'),
			'--bpafb-image-accordion-content-color' => self::v($a, 'contentColor'),
			'--bpafb-image-accordion-overlay-opacity' => self::v($a, 'overlayOpacity'),
			'--bpafb-image-accordion-animation'     => self::v($a, 'animationDuration'),
			'--bpafb-image-accordion-height'        => self::v($a, 'height'),
			'--bpafb-image-accordion-bg-size'       => self::v($a, 'imageSize'),
			'--bpafb-image-accordion-bg-position'   => self::v($a, 'imagePosition'),
		];
		$props = self::block_props($a, ['className' => 'bpafb-image-accordion-wrapper', 'style' => $style]);
		$html  = '';
		foreach (array_values((array) self::v($a, 'items')) as $i => $item) {
			$item    = (array) $item;
			$img     = self::v($item, 'imageUrl');
			$content = '';
			if (self::truthy(self::v($a, 'showTitle'))) {
				$content .= self::el('h3', [], self::t(self::v($item, 'title')));
			}
			if (self::truthy(self::v($a, 'showContent'))) {
				$content .= self::el('p', [], self::t(self::v($item, 'content')));
			}
			$html .= self::el('div', [
				'className'    => 'bpafb-image-accordion-item ' . (0 === $i ? 'active' : ''),
				'role'         => 'button',
				'tabIndex'     => '0',
				'aria-current' => 0 === $i ? 'true' : 'false',
				'style'        => ['backgroundImage' => self::truthy($img) ? 'url(' . self::js(self::safe_url($img, ['http:', 'https:', 'mailto:', 'tel:'], false)) . ')' : 'none'],
			], self::el('div', ['className' => 'bpafb-image-accordion-content'], $content));
		}
		return self::el('div', $props, self::el('div', ['className' => 'bpafb-image-accordion'], $html));
	}

	private static function image_comparison(array $a)
	{
		$before = self::v($a, 'beforeImage');
		$after  = self::v($a, 'afterImage');
		$pos    = self::v($a, 'sliderPosition');
		$labels = self::truthy(self::v($a, 'showLabels'));
		$props  = self::block_props($a, [
			'className'           => 'bpafb-image-comparison',
			'style'               => [
				'height'                 => self::v($a, 'height'),
				'--bpafb-label-color'    => self::v($a, 'labelColor'),
				'--bpafb-label-bg'       => self::v($a, 'labelBackgroundColor'),
				'--bpafb-separator-color' => self::v($a, 'separatorColor'),
				'--bpafb-arrow-color'    => self::v($a, 'arrowColor'),
			],
			'data-position'       => $pos,
			'data-label-position' => self::v($a, 'labelPosition'),
		]);

		$html  = self::el('div', [
			'className'  => 'bpafb-comparison-image after-image',
			'style'      => ['backgroundImage' => self::truthy($after) ? 'url(' . self::js($after) . ')' : 'none'],
			'role'       => 'img',
			'aria-label' => self::o(self::v($a, 'afterLabel'), __('After image', self::FREE_DOMAIN)), // phpcs:ignore WordPress.WP.I18n.TextDomainMismatch
		], $labels ? self::el('span', ['className' => 'bpafb-label after-label'], self::t(self::v($a, 'afterLabel'))) : '');
		$html .= self::el('div', [
			'className'  => 'bpafb-comparison-image before-image',
			'style'      => ['backgroundImage' => self::truthy($before) ? 'url(' . self::js($before) . ')' : 'none', 'clipPath' => 'inset(0 ' . self::js(100 - (is_numeric($pos) ? $pos : 0)) . '% 0 0)'],
			'role'       => 'img',
			'aria-label' => self::o(self::v($a, 'beforeLabel'), __('Before image', self::FREE_DOMAIN)), // phpcs:ignore WordPress.WP.I18n.TextDomainMismatch
		], $labels ? self::el('span', ['className' => 'bpafb-label before-label'], self::t(self::v($a, 'beforeLabel'))) : '');
		if (self::truthy($before)) {
			$html .= self::el('img', ['src' => $before, 'alt' => '', 'style' => ['visibility' => 'hidden', 'display' => 'block', 'width' => '100%', 'height' => 'auto', 'pointerEvents' => 'none']]);
		}
		$html .= self::el('div', [
			'className'        => 'bpafb-comparison-handle',
			'style'            => ['left' => self::js($pos) . '%'],
			'role'             => 'slider',
			'tabIndex'         => 0,
			'aria-orientation' => 'horizontal',
			'aria-valuenow'    => $pos,
			'aria-valuemin'    => 0,
			'aria-valuemax'    => 100,
			'aria-label'       => __('Image comparison slider', self::FREE_DOMAIN), // phpcs:ignore WordPress.WP.I18n.TextDomainMismatch
		], self::el('span', ['className' => 'bpafb-handle-icon']));

		return self::el('div', $props, $html);
	}

	private static function lottie(array $a)
	{
		$map   = ['left' => 'flex-start', 'center' => 'center', 'right' => 'flex-end'];
		$align = self::v($a, 'align');
		$props = self::block_props($a, ['className' => 'bpafb-lottie-wrapper', 'style' => ['display' => 'flex', 'justifyContent' => isset($map[$align]) ? $map[$align] : 'center']]);
		$url   = self::v($a, 'animationUrl');
		$link  = self::safe_url(self::v($a, 'linkUrl'));
		$fit   = ['width' => '100%', 'height' => '100%', 'objectFit' => 'contain'];

		$media = '';
		if (self::truthy($url)) {
			$media = false !== strpos((string) $url, '.mp4')
				? self::el('video', ['src' => $url, 'autoPlay' => true, 'loop' => true, 'muted' => true, 'playsInline' => true, 'style' => $fit])
				: self::el('img', ['src' => $url, 'alt' => __('Animation', self::FREE_DOMAIN), 'style' => $fit]); // phpcs:ignore WordPress.WP.I18n.TextDomainMismatch
			if (self::truthy($link)) {
				$new   = self::truthy(self::v($a, 'linkTarget'));
				$media = self::el('a', ['href' => $link, 'target' => $new ? '_blank' : '_self', 'rel' => $new ? 'noopener noreferrer' : null, 'style' => ['display' => 'block', 'width' => '100%', 'height' => '100%']], $media);
			}
		}
		return self::el('div', $props, self::el('div', ['className' => 'bpafb-lottie-container', 'style' => ['width' => self::v($a, 'width'), 'height' => self::v($a, 'height')]], $media));
	}

	private static function mailchimp(array $a)
	{
		$title_color = self::v($a, 'titleColor');
		$sub_color   = self::v($a, 'subtitleColor');
		$in_bg       = self::v($a, 'inputBgColor');
		$in_r        = self::v($a, 'inputBorderRadius');
		$in_w        = self::v($a, 'inputBorderWidth');
		$in_c        = self::v($a, 'inputBorderColor');

		$custom = [];
		if (self::truthy(self::v($a, 'buttonHoverBgColor'))) {
			$custom['--bpafb-mailchimp-btn-hover-bg'] = $a['buttonHoverBgColor'];
		}
		if (self::truthy(self::v($a, 'buttonHoverTextColor'))) {
			$custom['--bpafb-mailchimp-btn-hover-text'] = $a['buttonHoverTextColor'];
		}

		$icon = '';
		if (self::truthy(self::v($a, 'showInputIcon'))) {
			$icon = self::el('div', ['className' => 'bpafb-mailchimp-input-icon', 'style' => [
				'backgroundColor' => self::v($a, 'inputIconBgColor'),
				'color'           => self::v($a, 'inputIconColor'),
				'padding'         => '0 15px',
				'display'         => 'flex',
				'alignItems'      => 'center',
				'justifyContent'  => 'center',
				'borderRight'     => self::js($in_w) . 'px solid ' . self::js($in_c),
			]], '<svg width="20" height="20" viewBox="0 0 24 24" fill="currentColor"><path d="M20 4H4c-1.1 0-1.99.9-1.99 2L2 18c0 1.1.9 2 2 2h16c1.1 0 2-.9 2-2V6c0-1.1-.9-2-2-2zm0 4l-8 5-8-5V6l8 5 8-5v2z"></path></svg>');
		}
		$placeholder = self::v($a, 'placeholderText');
		$input       = self::el('input', [
			'type'        => 'email',
			'name'        => 'EMAIL',
			'className'   => 'bpafb-mailchimp-input',
			'placeholder' => $placeholder,
			'aria-label'  => self::o($placeholder, __('Email address', self::FREE_DOMAIN)), // phpcs:ignore WordPress.WP.I18n.TextDomainMismatch
			'style'       => ['backgroundColor' => 'transparent', 'borderRadius' => 0, 'border' => 'none'],
			'required'    => true,
		]);
		$input_wrap = self::el('div', ['className' => 'bpafb-mailchimp-input-wrapper', 'style' => [
			'display'         => 'flex',
			'border'          => self::js($in_w) . 'px solid ' . self::js($in_c),
			'borderRadius'    => self::js($in_r) . 'px',
			'overflow'        => 'hidden',
			'backgroundColor' => self::o($in_bg, '#ffffff'),
			'flex'            => 1,
		]], $icon . $input);

		$btn_icon = self::truthy(self::v($a, 'showButtonIcon')) ? '<svg style="margin-right:8px" width="18" height="18" viewBox="0 0 24 24" fill="currentColor"><path d="M9 16.2L4.8 12l-1.4 1.4L9 19 21 7l-1.4-1.4L9 16.2z"></path></svg>' : '';
		$button   = self::el('button', ['type' => 'submit', 'className' => 'bpafb-mailchimp-button', 'style' => [
			'backgroundColor' => self::truthy(self::v($a, 'buttonBgColor')) ? $a['buttonBgColor'] : null,
			'color'           => self::truthy(self::v($a, 'buttonTextColor')) ? $a['buttonTextColor'] : null,
			'borderRadius'    => self::js(self::v($a, 'buttonBorderRadius')) . 'px',
			'border'          => self::js(self::v($a, 'buttonBorderWidth')) . 'px solid ' . self::js(self::v($a, 'buttonBorderColor')),
		]], $btn_icon . self::t(self::v($a, 'buttonText')));

		$form = self::el('form', [
			'className' => 'bpafb-mailchimp-form',
			'action'    => self::o(self::safe_url(self::v($a, 'formAction')), '#'),
			'method'    => 'post',
			'target'    => '_blank',
			'rel'       => 'noopener noreferrer',
			'style'     => ['gap' => self::js(self::v($a, 'formGap')) . 'px'],
		], $input_wrap . $button);

		$content = self::el('div', ['className' => 'bpafb-mailchimp-content', 'style' => !empty($custom) ? $custom : null], [
			self::el('h2', ['className' => 'bpafb-mailchimp-title', 'style' => self::truthy($title_color) ? ['color' => $title_color] : null], self::t(self::v($a, 'title'))),
			self::el('p', ['className' => 'bpafb-mailchimp-subtitle', 'style' => self::truthy($sub_color) ? ['color' => $sub_color] : null], self::t(self::v($a, 'subtitle'))),
			$form,
		]);

		return self::el('div', self::block_props($a, ['className' => 'bpafb-mailchimp-wrapper']), $content);
	}

	private static function contact_form_7(array $a)
	{
		$id   = preg_replace('/[^0-9]/', '', (string) self::o(self::v($a, 'formId'), ''));
		$html = '';
		if (self::truthy(self::v($a, 'showTitle'))) {
			$html .= self::el('h2', ['className' => 'bpafb-cf7-title', 'style' => ['color' => self::v($a, 'titleColor')]], self::t(self::v($a, 'title')));
			if (self::truthy(self::v($a, 'description'))) {
				$html .= self::el('p', ['className' => 'bpafb-cf7-description', 'style' => ['color' => self::v($a, 'descriptionColor')]], self::t($a['description']));
			}
		}
		$html .= self::el('div', ['className' => 'bpafb-cf7-form-wrapper'], '' !== $id ? self::t('[contact-form-7 id="' . $id . '"]') : '');
		return self::el('div', self::block_props($a, ['className' => 'bpafb-contact-form-7-wrapper']), $html);
	}

	private static function pie_chart(array $a)
	{
		$config = [];
		foreach (['chartData', 'legendPosition', 'cutout', 'borderWidth', 'borderColor', 'animationSpeed'] as $key) {
			if (null !== self::v($a, $key)) {
				$config[$key] = $a[$key];
			}
		}
		$summary = [];
		foreach ((array) self::o(self::v($a, 'chartData'), []) as $item) {
			$item      = (array) $item;
			$summary[] = self::js(self::v($item, 'label')) . ': ' . self::js(self::v($item, 'value'));
		}
		$label = __('Pie chart', self::FREE_DOMAIN); // phpcs:ignore WordPress.WP.I18n.TextDomainMismatch
		if (!empty($summary)) {
			$label .= ': ' . implode(', ', $summary);
		}
		$canvas = self::el('canvas', [
			'className'         => 'bpafb-chart-js-canvas',
			'data-chart-config' => wp_json_encode($config, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
			'role'              => 'img',
			'aria-label'        => $label,
		]);
		$props = self::block_props($a, ['className' => 'align' . self::js(self::v($a, 'alignment'))]);
		return self::el('div', $props, self::el('div', ['className' => 'bpafb-pie-chart-wrapper'], $canvas));
	}

	private static function video(array $a)
	{
		$props = self::block_props($a, ['className' => 'bpafb-video-container', 'style' => ['width' => self::v($a, 'width'), 'height' => self::v($a, 'height')]]);
		$url   = self::v($a, 'videoUrl');
		$html  = '';
		if (self::truthy($url)) {
			$autoplay = self::truthy(self::v($a, 'autoplay'));
			$html     = self::el('video', [
				'controls' => self::truthy(self::v($a, 'controls')) ? true : null,
				'autoPlay' => $autoplay ? true : null,
				'loop'     => self::truthy(self::v($a, 'loop')) ? true : null,
				'muted'    => $autoplay ? true : null,
				'style'    => ['width' => '100%', 'height' => '100%', 'objectFit' => 'contain'],
			], self::el('source', ['src' => self::safe_url($url, ['http:', 'https:'], false)]) . 'Your browser does not support the video tag.');
		}
		return self::el('div', $props, $html);
	}

	private static function ncs_class(array $a)
	{
		$v = self::v($a, 'verticalAlign');
		return 'bpafb-nested-carousel-slide' . (self::truthy($v) ? ' is-vertically-aligned-' . self::js($v) : '');
	}
}
