<?php
/**
 * Saved markup for the WordPress core blocks the AI may use as a fallback
 * (paragraphs, images, lists, ...). Blockive blocks are always preferred;
 * these exist for content no Blockive block covers, mainly body text.
 *
 * The markup follows core's own save() output, so the editor opens these
 * blocks without "invalid content" warnings.
 *
 * @package Blockive
 */

if (!defined('ABSPATH')) {
	exit; // Exit if accessed directly.
}

class Bpafb_Mcp_Core_Markup
{
	/**
	 * @var string[]
	 */
	const SUPPORTED = [
		'core/paragraph', 'core/heading', 'core/image', 'core/list', 'core/list-item', 'core/quote',
		'core/buttons', 'core/button', 'core/spacer', 'core/separator', 'core/group', 'core/columns',
		'core/column', 'core/html', 'core/shortcode',
	];

	/**
	 * @param string $name
	 * @return bool
	 */
	public static function supports($name)
	{
		return in_array($name, self::SUPPORTED, true);
	}

	/**
	 * @param string $text
	 * @return string
	 */
	private static function attr($text)
	{
		return esc_attr((string) $text);
	}

	/**
	 * Classes for a text-align attribute.
	 *
	 * @param array $a
	 * @return string[]
	 */
	private static function align_classes(array $a, $key = 'textAlign')
	{
		$out = [];
		$val = isset($a[$key]) ? $a[$key] : (isset($a['align']) && in_array($a['align'], ['left', 'center', 'right'], true) ? $a['align'] : '');
		if ($val && in_array($val, ['left', 'center', 'right'], true)) {
			$out[] = 'has-text-align-' . $val;
		}
		return $out;
	}

	/**
	 * @param string[] $classes
	 * @return string
	 */
	private static function class_attr(array $classes)
	{
		$classes = array_values(array_filter(array_unique($classes), 'strlen'));
		return $classes ? ' class="' . self::attr(implode(' ', $classes)) . '"' : '';
	}

	/**
	 * innerContent parts for a core block.
	 *
	 * @param string $name
	 * @param array  $a     Attributes; for rich-text blocks "content" holds the HTML.
	 * @param int    $inner Number of inner blocks.
	 * @return array|null Parts (null = inner block slot), or null if unsupported.
	 */
	public static function inner_content($name, array &$a, $inner = 0)
	{
		$slots = $inner > 0 ? array_fill(0, $inner, null) : [];
		$extra = isset($a['className']) ? preg_split('/\s+/', trim((string) $a['className'])) : [];
		$id    = !empty($a['anchor']) ? ' id="' . self::attr($a['anchor']) . '"' : '';

		switch ($name) {
			case 'core/paragraph':
				$content = isset($a['content']) ? (string) $a['content'] : '';
				unset($a['content']);
				return ['<p' . $id . self::class_attr(array_merge(self::align_classes($a, 'align'), $extra)) . '>' . $content . '</p>'];

			case 'core/heading':
				$content = isset($a['content']) ? (string) $a['content'] : '';
				$level   = isset($a['level']) ? max(1, min(6, (int) $a['level'])) : 2;
				unset($a['content']);
				return ['<h' . $level . $id . self::class_attr(array_merge(['wp-block-heading'], self::align_classes($a), $extra)) . '>' . $content . '</h' . $level . '>'];

			case 'core/image':
				$url     = isset($a['url']) ? esc_url($a['url']) : '';
				$alt     = isset($a['alt']) ? (string) $a['alt'] : '';
				$size    = !empty($a['sizeSlug']) ? $a['sizeSlug'] : 'full';
				$classes = array_merge(['wp-block-image', 'size-' . $size], !empty($a['align']) ? ['align' . $a['align']] : [], $extra);
				$img     = '<img src="' . $url . '" alt="' . self::attr($alt) . '"' . (!empty($a['id']) ? ' class="wp-image-' . (int) $a['id'] . '"' : '') . '/>';
				if (!empty($a['href'])) {
					$img = '<a href="' . esc_url($a['href']) . '">' . $img . '</a>';
				}
				$caption = !empty($a['caption']) ? '<figcaption class="wp-element-caption">' . $a['caption'] . '</figcaption>' : '';
				unset($a['url'], $a['alt'], $a['caption'], $a['href']);
				return ['<figure' . $id . self::class_attr($classes) . '>' . $img . $caption . '</figure>'];

			case 'core/list':
				$tag = !empty($a['ordered']) ? 'ol' : 'ul';
				return array_merge(['<' . $tag . $id . self::class_attr(array_merge(['wp-block-list'], $extra)) . '>'], $slots, ['</' . $tag . '>']);

			case 'core/list-item':
				$content = isset($a['content']) ? (string) $a['content'] : '';
				unset($a['content']);
				return $inner > 0
					? array_merge(['<li>' . $content], $slots, ['</li>'])
					: ['<li>' . $content . '</li>'];

			case 'core/quote':
				$cite = !empty($a['citation']) ? '<cite>' . $a['citation'] . '</cite>' : '';
				unset($a['citation']);
				return array_merge(['<blockquote' . $id . self::class_attr(array_merge(['wp-block-quote'], $extra)) . '>'], $slots, [$cite . '</blockquote>']);

			case 'core/buttons':
				return array_merge(['<div' . $id . self::class_attr(array_merge(['wp-block-buttons'], $extra)) . '>'], $slots, ['</div>']);

			case 'core/button':
				$text = isset($a['text']) ? (string) $a['text'] : '';
				$href = !empty($a['url']) ? ' href="' . esc_url($a['url']) . '"' : '';
				$tgt  = !empty($a['linkTarget']) ? ' target="' . self::attr($a['linkTarget']) . '"' . ('_blank' === $a['linkTarget'] ? ' rel="noreferrer noopener"' : '') : '';
				unset($a['text']);
				return ['<div' . self::class_attr(array_merge(['wp-block-button'], $extra)) . '><a class="wp-block-button__link wp-element-button"' . $href . $tgt . '>' . $text . '</a></div>'];

			case 'core/spacer':
				$height = isset($a['height']) ? (string) $a['height'] : '100px';
				if (is_numeric($height)) {
					$height .= 'px';
					$a['height'] = $height;
				}
				return ['<div style="height:' . self::attr($height) . '" aria-hidden="true"' . self::class_attr(array_merge(['wp-block-spacer'], $extra)) . '></div>'];

			case 'core/separator':
				return ['<hr' . self::class_attr(array_merge(['wp-block-separator', 'has-alpha-channel-opacity'], $extra)) . '/>'];

			case 'core/group':
				$tag = !empty($a['tagName']) && preg_match('/^(div|section|header|footer|main|aside|article)$/', $a['tagName']) ? $a['tagName'] : 'div';
				return array_merge(['<' . $tag . $id . self::class_attr(array_merge(['wp-block-group'], $extra)) . '>'], $slots, ['</' . $tag . '>']);

			case 'core/columns':
				return array_merge(['<div' . $id . self::class_attr(array_merge(['wp-block-columns'], $extra)) . '>'], $slots, ['</div>']);

			case 'core/column':
				$style = !empty($a['width']) ? ' style="flex-basis:' . self::attr($a['width']) . '"' : '';
				return array_merge(['<div' . self::class_attr(array_merge(['wp-block-column'], $extra)) . $style . '>'], $slots, ['</div>']);

			case 'core/html':
				$content = isset($a['content']) ? (string) $a['content'] : '';
				unset($a['content']);
				return [$content];

			case 'core/shortcode':
				$text = isset($a['text']) ? (string) $a['text'] : '';
				unset($a['text']);
				return [$text];
		}

		return null;
	}
}
