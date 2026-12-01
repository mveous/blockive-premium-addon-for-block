<?php
/**
 * Reads an HTML design and rebuilds it as Blockive blocks: every section
 * becomes a Blockive Container, headings / buttons / cards / FAQs / lists
 * / forms become the matching Blockive blocks, plain text becomes core
 * paragraphs. The design's <header> and <footer> come back separately so
 * they can go into Blockive Header / Footer templates.
 *
 * Scripts, iframes and inline event handlers are never copied.
 *
 * @package Blockive
 */

if (!defined('ABSPATH')) {
	exit; // Exit if accessed directly.
}

class Bpafb_Mcp_Html_Converter
{
	const MAX_HTML = 600000;

	/**
	 * @var string[] What could not be converted, for the user.
	 */
	private static $not_converted = [];

	/**
	 * @var array<string,string> CSS class => background colour, from <style>.
	 */
	private static $class_bg = [];

	/**
	 * @param string $html
	 * @return DOMDocument|WP_Error
	 */
	private static function load($html)
	{
		$html = (string) $html;
		if ('' === trim($html)) {
			return new WP_Error('invalid_input', __('html is empty.', 'blockive-premium-addon-for-block'), ['status' => 400]);
		}
		if (strlen($html) > self::MAX_HTML) {
			return new WP_Error('invalid_input', __('The HTML is larger than 600 KB. Send one page at a time.', 'blockive-premium-addon-for-block'), ['status' => 400]);
		}
		$dom  = new DOMDocument();
		$prev = libxml_use_internal_errors(true);
		$dom->loadHTML('<?xml encoding="utf-8"?>' . $html, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
		libxml_clear_errors();
		libxml_use_internal_errors($prev);
		return $dom;
	}

	/**
	 * Overview of a design: sections, texts, colours, fonts, what needs the user.
	 *
	 * @param string $html
	 * @return array|WP_Error
	 */
	public static function analyze($html)
	{
		$dom = self::load($html);
		if (is_wp_error($dom)) {
			return $dom;
		}
		$xp = new DOMXPath($dom);

		$sections = [];
		foreach (self::top_sections($dom) as $i => $el) {
			$headings = [];
			foreach ($xp->query('.//h1|.//h2|.//h3', $el) as $h) {
				$headings[] = trim($h->textContent);
				if (count($headings) >= 3) {
					break;
				}
			}
			$sections[] = [
				'index'      => $i,
				'tag'        => $el->nodeName,
				'id'         => $el->getAttribute('id'),
				'class'      => $el->getAttribute('class'),
				'role'       => self::guess_role($el),
				'headings'   => $headings,
				'suggested'  => self::suggest_blocks($el, $xp),
			];
		}

		$colors = [];
		preg_match_all('/#[0-9a-fA-F]{6}\b|#[0-9a-fA-F]{3}\b|rgba?\([^)]+\)/', $html, $m);
		foreach ($m[0] as $c) {
			$c          = strtolower($c);
			$colors[$c] = isset($colors[$c]) ? $colors[$c] + 1 : 1;
		}
		arsort($colors);

		$fonts = [];
		if (preg_match_all('/font-family\s*:\s*([^;}"]+)/i', $html, $fm)) {
			foreach ($fm[1] as $f) {
				$fonts[trim($f)] = true;
			}
		}

		$images = [];
		foreach ($dom->getElementsByTagName('img') as $img) {
			$images[] = $img->getAttribute('src');
		}

		return [
			'title'        => ($t = $dom->getElementsByTagName('title')->item(0)) ? trim($t->textContent) : '',
			'sections'     => $sections,
			'has_header'   => $dom->getElementsByTagName('header')->length > 0 || $dom->getElementsByTagName('nav')->length > 0,
			'has_footer'   => $dom->getElementsByTagName('footer')->length > 0,
			'colors'       => array_slice(array_keys($colors), 0, 12),
			'fonts'        => array_slice(array_keys($fonts), 0, 6),
			'images'       => array_slice(array_values(array_unique($images)), 0, 40),
			'forms'        => $dom->getElementsByTagName('form')->length,
			'scripts'      => $dom->getElementsByTagName('script')->length,
			'iframes'      => $dom->getElementsByTagName('iframe')->length,
			'next'         => 'Call convert-html-to-blocks with the same html, then create-page (draft) + save-page with the returned "blocks". Put "header" / "footer" into create-template kind header / footer.',
			'javascript'   => [
				'note'                   => 'Scripts are never copied. Replace their effects with Blockive blocks:',
				'suggested_replacements' => ['sliders/carousels' => 'slides / nested-carousel / media-carousel', 'tabs' => 'tabs', 'accordions/FAQ' => 'faq / accordion', 'counters' => 'funfact', 'countdowns' => 'countdown-timer', 'popups' => 'create-template kind popup', 'animations on scroll' => 'bpafbAnimationType on any block', 'mobile menu' => 'menu / mega-menu (built-in toggle) or off-canvas'],
			],
		];
	}

	/**
	 * Converts a design to Blockive block nodes.
	 *
	 * @param string $html
	 * @return array|WP_Error { blocks, header, footer, not_converted, needs_user }
	 */
	public static function convert($html)
	{
		$dom = self::load($html);
		if (is_wp_error($dom)) {
			return $dom;
		}
		self::$not_converted = [];
		self::read_styles($dom);
		$xp = new DOMXPath($dom);

		foreach (['script', 'noscript', 'template'] as $tag) {
			$list = $dom->getElementsByTagName($tag);
			if ($list->length) {
				self::$not_converted[] = $list->length . ' <' . $tag . '> element(s) (never copied; use Blockive blocks for their effect).';
			}
			while ($list->length) {
				$list->item(0)->parentNode->removeChild($list->item(0));
			}
		}

		$header = [];
		$footer = [];
		$blocks = [];
		foreach (self::top_sections($dom) as $el) {
			$role = self::guess_role($el);
			if ('header' === $role && empty($header)) {
				$header = [self::section($el, $xp, 'header')];
				continue;
			}
			if ('footer' === $role && empty($footer)) {
				$footer = [self::section($el, $xp, 'footer')];
				continue;
			}
			$node = self::section($el, $xp, $role);
			if (!empty($node['inner'])) {
				$blocks[] = $node;
			}
		}

		$blocks = self::replace_missing_blocks($blocks);
		$header = self::replace_missing_blocks($header);
		$footer = self::replace_missing_blocks($footer);

		$needs = [];
		$json  = wp_json_encode([$blocks, $header, $footer]);
		if (false !== strpos((string) $json, '"block":"form"')) {
			$needs[] = 'Forms were converted to the Blockive Form block. Ask the user which email address should receive the messages (emailTo).';
		}
		if (false !== strpos((string) $json, '"url":"#"') || false !== strpos((string) $json, '"link":"#"')) {
			$needs[] = 'Some links point to "#". Ask the user for the real links or page names.';
		}

		return [
			'blocks'        => $blocks,
			'header'        => $header,
			'footer'        => $footer,
			'not_converted' => array_values(array_unique(self::$not_converted)),
			'needs_user'    => $needs,
			'next'          => 'create-page (draft) then save-page with "blocks". Header / footer: create-template kind "header" / "footer" with content = these blocks (add core/site-logo, core/navigation and a copyright paragraph where the design has a logo / menu / copyright). Then validate-blocks and preview-page.',
		];
	}

	/**
	 * Converts an article body (paragraphs, headings, lists, images) to a
	 * flat list of blocks, without wrapping each part in a section.
	 *
	 * @param string $html
	 * @return array[]|WP_Error
	 */
	public static function fragment($html)
	{
		if (false === strpos((string) $html, '<')) {
			$html = wpautop(esc_html((string) $html));
		}
		$dom = self::load($html);
		if (is_wp_error($dom)) {
			return $dom;
		}
		self::$not_converted = [];
		self::read_styles($dom);
		$body = $dom->getElementsByTagName('body')->item(0);
		return $body ? self::replace_missing_blocks(self::convert_children($body, new DOMXPath($dom))) : [];
	}

	/**
	 * Swaps blocks this site does not have (Pro-only blocks such as
	 * icon-list, blockquote, form, google-maps, video-playlist) for core
	 * blocks, or drops them with a note in not_converted.
	 *
	 * @param array[] $nodes
	 * @return array[]
	 */
	private static function replace_missing_blocks(array $nodes)
	{
		$out = [];
		foreach ($nodes as $node) {
			if (!is_array($node) || empty($node['block'])) {
				continue;
			}
			if (!empty($node['inner']) && is_array($node['inner'])) {
				$node['inner'] = self::replace_missing_blocks($node['inner']);
			}
			if ('' !== Bpafb_Mcp_Block_Catalog::resolve($node['block'])) {
				$out[] = $node;
				continue;
			}

			$attrs = isset($node['attrs']) && is_array($node['attrs']) ? $node['attrs'] : [];
			switch ($node['block']) {
				case 'icon-list':
					$items = [];
					foreach ((array) ($attrs['items'] ?? []) as $item) {
						$text    = (string) ($item['text'] ?? '');
						$items[] = [
							'block' => 'core/list-item',
							'attrs' => ['content' => !empty($item['url']) ? '<a href="' . esc_url($item['url']) . '">' . $text . '</a>' : $text],
						];
					}
					if ($items) {
						$out[] = ['block' => 'core/list', 'attrs' => [], 'inner' => $items];
					}
					break;
				case 'blockquote':
					$out[] = [
						'block' => 'core/quote',
						'attrs' => ['citation' => (string) ($attrs['author'] ?? '')],
						'inner' => [['block' => 'core/paragraph', 'attrs' => ['content' => (string) ($attrs['content'] ?? '')]]],
					];
					break;
				case 'video-playlist':
					$url = isset($attrs['items'][0]['url']) ? (string) $attrs['items'][0]['url'] : '';
					if ('' !== $url) {
						$out[] = ['block' => 'video', 'attrs' => ['videoUrl' => $url]];
					}
					break;
				case 'form':
					self::$not_converted[] = 'A form was left out. Ask the user which email should get the messages, then use create-form (plugin "cf7") and insert-form.';
					break;
				default:
					self::$not_converted[] = sprintf('The "%s" block is not available on this site and was left out.', $node['block']);
					if (!empty($node['inner'])) {
						$out = array_merge($out, $node['inner']);
					}
			}
		}
		return $out;
	}

	/* ------------------------------------------------------------------
	 * Structure
	 * ------------------------------------------------------------------ */

	/**
	 * The design's top-level sections: children of <main> or <body>,
	 * unwrapping single wrapper divs.
	 *
	 * @param DOMDocument $dom
	 * @return DOMElement[]
	 */
	private static function top_sections(DOMDocument $dom)
	{
		$body = $dom->getElementsByTagName('body')->item(0);
		if (!$body) {
			return [];
		}
		$root = $body;
		// Unwrap a lone wrapper (<div id="app">, <div class="page">...).
		for ($i = 0; $i < 3; $i++) {
			$kids = self::element_children($root);
			if (1 === count($kids) && in_array($kids[0]->nodeName, ['div', 'main'], true)) {
				$root = $kids[0];
				continue;
			}
			break;
		}
		$out = [];
		foreach (self::element_children($root) as $el) {
			if ('main' === $el->nodeName) {
				foreach (self::element_children($el) as $child) {
					$out[] = $child;
				}
				continue;
			}
			$out[] = $el;
		}
		return $out;
	}

	/**
	 * @param DOMNode $node
	 * @return DOMElement[]
	 */
	private static function element_children(DOMNode $node)
	{
		$out = [];
		foreach ($node->childNodes as $child) {
			if ($child instanceof DOMElement && !in_array($child->nodeName, ['script', 'style', 'link', 'meta'], true)) {
				$out[] = $child;
			}
		}
		return $out;
	}

	private static function guess_role(DOMElement $el)
	{
		$tag  = $el->nodeName;
		$hint = strtolower($el->getAttribute('id') . ' ' . $el->getAttribute('class'));
		if ('header' === $tag || 'nav' === $tag || preg_match('/\b(header|navbar|topbar|site-nav)\b/', $hint)) {
			return 'header';
		}
		if ('footer' === $tag || preg_match('/\bfooter\b/', $hint)) {
			return 'footer';
		}
		foreach (['hero', 'faq', 'pricing', 'testimonial', 'team', 'contact', 'feature', 'service', 'stats', 'gallery', 'about', 'cta', 'blog'] as $role) {
			if (false !== strpos($hint, $role)) {
				return $role;
			}
		}
		return 'section';
	}

	private static function suggest_blocks(DOMElement $el, DOMXPath $xp)
	{
		$out = ['container'];
		if ($xp->query('.//h1|.//h2|.//h3', $el)->length) {
			$out[] = 'heading';
		}
		if ($xp->query('.//form', $el)->length) {
			$out[] = 'form';
		}
		if ($xp->query('.//details|.//*[contains(@class,"faq")]', $el)->length) {
			$out[] = 'faq';
		}
		if ($xp->query('.//*[contains(@class,"price") or contains(@class,"plan")]', $el)->length) {
			$out[] = 'pricing-table';
		}
		if ($xp->query('.//a[contains(@class,"btn") or contains(@class,"button")]|.//button', $el)->length) {
			$out[] = 'button';
		}
		if (self::find_card_group($el)) {
			$out[] = 'icon-box / image-box (cards)';
		}
		return $out;
	}

	/**
	 * Reads simple ".class { background: #hex }" rules from <style>.
	 *
	 * @param DOMDocument $dom
	 */
	private static function read_styles(DOMDocument $dom)
	{
		self::$class_bg = [];
		foreach ($dom->getElementsByTagName('style') as $style) {
			if (preg_match_all('/\.([a-zA-Z0-9_-]+)\s*\{([^}]*)\}/', $style->textContent, $m, PREG_SET_ORDER)) {
				foreach ($m as $rule) {
					if (preg_match('/background(?:-color)?\s*:\s*(#[0-9a-fA-F]{3,8}|rgba?\([^)]+\))/i', $rule[2], $c)) {
						self::$class_bg[$rule[1]] = $c[1];
					}
					if (preg_match('/background(?:-image)?\s*:\s*((?:linear|radial)-gradient\([^;]+\))/i', $rule[2], $g)) {
						self::$class_bg[$rule[1]] = trim($g[1]);
					}
				}
			}
		}
	}

	/**
	 * Background of an element from its inline style or a known class.
	 *
	 * @param DOMElement $el
	 * @return string
	 */
	private static function background(DOMElement $el)
	{
		$style = $el->getAttribute('style');
		if (preg_match('/background(?:-image)?\s*:\s*((?:linear|radial)-gradient\([^;]+\))/i', $style, $g)) {
			return trim($g[1]);
		}
		if (preg_match('/background(?:-color)?\s*:\s*(#[0-9a-fA-F]{3,8}|rgba?\([^)]+\))/i', $style, $c)) {
			return $c[1];
		}
		foreach (preg_split('/\s+/', $el->getAttribute('class')) as $class) {
			if ('' !== $class && isset(self::$class_bg[$class])) {
				return self::$class_bg[$class];
			}
		}
		return '';
	}

	/**
	 * Background image URL from an inline style.
	 *
	 * @param DOMElement $el
	 * @return string
	 */
	private static function background_image(DOMElement $el)
	{
		if (preg_match('/background(?:-image)?\s*:[^;]*url\(\s*[\'"]?([^\'")]+)[\'"]?\s*\)/i', $el->getAttribute('style'), $m)) {
			return esc_url_raw($m[1]);
		}
		return '';
	}

	/**
	 * Adds background attributes to a container's attrs.
	 *
	 * @param array      $attrs
	 * @param DOMElement $el
	 * @return array
	 */
	private static function with_background(array $attrs, DOMElement $el)
	{
		$img = self::background_image($el);
		$bg  = self::background($el);
		if ('' !== $img) {
			$attrs['bpafbContainerBgType']       = 'image';
			$attrs['bpafbContainerBgImageUrl']   = $img;
			$attrs['bpafbContainerOverlayColor'] = 'rgba(0,0,0,0.45)';
		} elseif (false !== strpos($bg, 'gradient')) {
			$attrs['bpafbContainerBgType']     = 'gradient';
			$attrs['bpafbContainerBgGradient'] = $bg;
		} elseif ('' !== $bg) {
			$attrs['bpafbContainerBgColor'] = $bg;
		}
		return $attrs;
	}

	/**
	 * One top-level section as a full-width outer container with a boxed
	 * inner container (so backgrounds run edge to edge).
	 *
	 * @param DOMElement $el
	 * @param DOMXPath   $xp
	 * @param string     $role
	 * @return array
	 */
	private static function section(DOMElement $el, DOMXPath $xp, $role)
	{
		$inner = self::convert_children($el, $xp);
		$is_bar = in_array($role, ['header'], true);

		$attrs = self::with_background([
			'contentWidth'                => 'boxed',
			'direction'                   => $is_bar ? 'row' : 'column',
			'alignItems'                  => $is_bar ? 'center' : 'stretch',
			'justifyContent'              => $is_bar ? 'space-between' : 'flex-start',
			'wrap'                        => $is_bar ? 'wrap' : 'nowrap',
			'gap'                         => $is_bar ? 16 : 24,
			'bpafbContainerPaddingTop'    => $is_bar ? 16 : ('footer' === $role ? 48 : 80),
			'bpafbContainerPaddingBottom' => $is_bar ? 16 : ('footer' === $role ? 32 : 80),
			'bpafbContainerPaddingLeft'   => 20,
			'bpafbContainerPaddingRight'  => 20,
		], $el);
		$id = sanitize_html_class($el->getAttribute('id'));
		if ('' !== $id) {
			$attrs['bpafbHtmlId'] = $id;
		}
		if ('hero' === $role) {
			$attrs['minHeight']      = 520;
			$attrs['justifyContent'] = 'center';
		}
		return ['block' => 'container', 'attrs' => $attrs, 'inner' => $inner];
	}

	/**
	 * @param DOMElement $el
	 * @param DOMXPath   $xp
	 * @return array[]
	 */
	private static function convert_children(DOMElement $el, DOMXPath $xp, $depth = 0)
	{
		$out = [];
		if ($depth > 8) {
			return $out;
		}

		$cards   = self::find_card_group($el);
		$kids    = self::element_children($el);
		$details = [];
		foreach ($kids as $child) {
			if ('details' === $child->nodeName) {
				$details[] = $child;
			}
		}
		foreach ($kids as $child) {
			// Consecutive <details> become one FAQ block.
			if (count($details) > 1 && 'details' === $child->nodeName) {
				if ($child === $details[0]) {
					$out[] = self::faq($details);
				}
				continue;
			}
			if ($cards && in_array($child, $cards['items'], true)) {
				if ($child === $cards['items'][0]) {
					$out[] = self::card_row($cards['items'], $xp);
				}
				continue;
			}
			foreach (self::convert_element($child, $xp, $depth) as $node) {
				$out[] = $node;
			}
		}

		// Loose text directly in this element.
		foreach ($el->childNodes as $child) {
			if ($child instanceof DOMText && '' !== trim($child->textContent) && strlen(trim($child->textContent)) > 2) {
				$out[] = ['block' => 'core/paragraph', 'attrs' => ['content' => esc_html(trim($child->textContent))]];
			}
		}
		return $out;
	}

	/**
	 * @param DOMElement $el
	 * @param DOMXPath   $xp
	 * @param int        $depth
	 * @return array[] Zero or more nodes.
	 */
	private static function convert_element(DOMElement $el, DOMXPath $xp, $depth)
	{
		$tag   = $el->nodeName;
		$class = strtolower($el->getAttribute('class'));

		if (preg_match('/^h([1-6])$/', $tag, $m)) {
			$attrs = ['content' => self::inline_html($el), 'level' => (int) $m[1]];
			$align = self::text_align($el);
			if ($align) {
				$attrs['alignment'] = $align;
			}
			return [['block' => 'heading', 'attrs' => $attrs]];
		}
		if ('p' === $tag || 'span' === $tag && '' !== trim($el->textContent) && 0 === self::count_blocks($el)) {
			if ('' === trim($el->textContent)) {
				return [];
			}
			// A paragraph holding only a button-like link is a button.
			$links = $el->getElementsByTagName('a');
			if (1 === $links->length && trim($links->item(0)->textContent) === trim($el->textContent) && self::is_button($links->item(0))) {
				return [self::button($links->item(0))];
			}
			return [['block' => 'core/paragraph', 'attrs' => ['content' => self::inline_html($el)]]];
		}
		if ('a' === $tag) {
			if (self::is_button($el) || '' !== trim($el->textContent)) {
				return [self::button($el)];
			}
			return [];
		}
		if ('button' === $tag) {
			return [self::button($el)];
		}
		if ('img' === $tag) {
			return [self::image($el)];
		}
		if ('figure' === $tag) {
			$img = $el->getElementsByTagName('img')->item(0);
			return $img ? [self::image($img, $el->getElementsByTagName('figcaption')->item(0))] : [];
		}
		if (in_array($tag, ['ul', 'ol'], true)) {
			return [self::icon_list($el, $class)];
		}
		if ('form' === $tag) {
			return [self::form($el)];
		}
		if ('details' === $tag) {
			return [self::faq([$el])];
		}
		if ('blockquote' === $tag) {
			$cite = $el->getElementsByTagName('cite')->item(0);
			return [['block' => 'blockquote', 'attrs' => ['content' => esc_html(trim(str_replace($cite ? $cite->textContent : '', '', $el->textContent))), 'author' => $cite ? esc_html(trim($cite->textContent)) : '']]];
		}
		if ('video' === $tag) {
			$src = $el->getAttribute('src');
			if ('' === $src && ($s = $el->getElementsByTagName('source')->item(0))) {
				$src = $s->getAttribute('src');
			}
			return '' !== $src ? [['block' => 'video', 'attrs' => ['videoUrl' => esc_url_raw($src), 'controls' => true]]] : [];
		}
		if ('iframe' === $tag) {
			$src = $el->getAttribute('src');
			if (preg_match('#google\.[a-z.]+/maps#', $src)) {
				self::$not_converted[] = 'A Google Map iframe became a google-maps block: set its "address".';
				return [['block' => 'google-maps', 'attrs' => ['address' => '']]];
			}
			if (preg_match('#youtube\.com|youtu\.be|vimeo\.com#', $src)) {
				return [['block' => 'video-playlist', 'attrs' => ['items' => [['title' => 'Video', 'url' => esc_url_raw($src)]]]]];
			}
			self::$not_converted[] = 'An iframe (' . esc_url_raw($src) . ') was not copied.';
			return [];
		}
		if ('table' === $tag) {
			self::$not_converted[] = 'A <table> was not converted; rebuild it with pricing-table or price-list, or ask the user.';
			return [];
		}
		if ('svg' === $tag) {
			self::$not_converted[] = 'An inline SVG icon was not copied; Blockive blocks use Font Awesome icons (e.g. "fa-solid fa-star").';
			return [];
		}
		if ('hr' === $tag) {
			return [['block' => 'core/separator', 'attrs' => []]];
		}
		if (preg_match('/\bfaq\b|accordion/', $class) && $xp->query('.//details|.//*[contains(@class,"question")]', $el)->length) {
			return [self::faq_from_container($el, $xp)];
		}

		// Generic box: a container with its children.
		if (in_array($tag, ['div', 'section', 'article', 'aside', 'nav', 'header', 'footer', 'main', 'li'], true)) {
			$kids = self::convert_children($el, $xp, $depth + 1);
			if (empty($kids)) {
				return [];
			}
			$visual = '' !== self::background($el) || '' !== self::background_image($el);
			if (1 === count($kids) && !$visual) {
				return $kids;
			}
			$row   = self::looks_like_row($el);
			$attrs = self::with_background([
				'contentWidth' => 'full',
				'direction'    => $row ? 'row' : 'column',
				'wrap'         => $row ? 'wrap' : 'nowrap',
				'gap'          => $row ? 24 : 16,
				'alignItems'   => $row ? 'center' : 'stretch',
			], $el);
			if ($visual) {
				$attrs['bpafbContainerPaddingTop']    = 24;
				$attrs['bpafbContainerPaddingBottom'] = 24;
				$attrs['bpafbContainerPaddingLeft']   = 24;
				$attrs['bpafbContainerPaddingRight']  = 24;
				$attrs['bpafbContainerBorderRadius']  = 12;
			}
			return [['block' => 'container', 'attrs' => $attrs, 'inner' => $kids]];
		}

		if ('' !== trim($el->textContent)) {
			return [['block' => 'core/paragraph', 'attrs' => ['content' => self::inline_html($el)]]];
		}
		return [];
	}

	private static function count_blocks(DOMElement $el)
	{
		$n = 0;
		foreach (self::element_children($el) as $child) {
			if (in_array($child->nodeName, ['div', 'p', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'ul', 'ol', 'img', 'section'], true)) {
				$n++;
			}
		}
		return $n;
	}

	/**
	 * A flex / grid row in the design ("row", "grid", "cols", "d-flex", or display:flex inline).
	 *
	 * @param DOMElement $el
	 * @return bool
	 */
	private static function looks_like_row(DOMElement $el)
	{
		$class = strtolower($el->getAttribute('class'));
		$style = strtolower($el->getAttribute('style'));
		if (preg_match('/\b(row|grid|cols?|columns|d-flex|flex|inline|nav|menu|buttons|actions|btns)\b/', $class)) {
			return !preg_match('/flex-col|flex-column/', $class);
		}
		return false !== strpos($style, 'display:flex') || false !== strpos($style, 'display: flex') || false !== strpos($style, 'display:grid') || false !== strpos($style, 'display: grid');
	}

	/**
	 * Inline HTML of an element, keeping only safe inline tags.
	 *
	 * @param DOMElement $el
	 * @return string
	 */
	private static function inline_html(DOMElement $el)
	{
		$html = '';
		foreach ($el->childNodes as $child) {
			$html .= $el->ownerDocument->saveHTML($child);
		}
		$html = wp_kses($html, ['strong' => [], 'b' => [], 'em' => [], 'i' => [], 'br' => [], 'span' => ['style' => true], 'a' => ['href' => true, 'target' => true, 'rel' => true], 'u' => [], 'mark' => [], 'small' => [], 'sup' => [], 'sub' => [], 'code' => []]);
		return trim(preg_replace('/\s+/', ' ', $html));
	}

	private static function text_align(DOMElement $el)
	{
		if (preg_match('/text-align\s*:\s*(left|center|right)/i', $el->getAttribute('style'), $m)) {
			return strtolower($m[1]);
		}
		if (preg_match('/\btext-(center|left|right)\b/', $el->getAttribute('class'), $m)) {
			return $m[1];
		}
		return '';
	}

	/* ------------------------------------------------------------------
	 * Components
	 * ------------------------------------------------------------------ */

	private static function is_button(DOMElement $a)
	{
		$hint = strtolower($a->getAttribute('class') . ' ' . $a->getAttribute('role'));
		return 'button' === $a->nodeName || (bool) preg_match('/\b(btn|button|cta)\b|btn-|button-/', $hint);
	}

	private static function button(DOMElement $el)
	{
		$href  = 'a' === $el->nodeName ? $el->getAttribute('href') : '';
		$attrs = [
			'text'      => esc_html(trim(preg_replace('/\s+/', ' ', $el->textContent))),
			'url'       => '' !== $href ? esc_url_raw($href) : '#',
			'alignment' => 'left',
		];
		if ('_blank' === $el->getAttribute('target')) {
			$attrs['linkTarget'] = true;
		}
		$bg = self::background($el);
		if ('' !== $bg && false === strpos($bg, 'gradient')) {
			$attrs['bgColor'] = $bg;
		}
		if (preg_match('/(?:^|;)\s*color\s*:\s*(#[0-9a-fA-F]{3,8}|rgba?\([^)]+\)|white|black)/i', $el->getAttribute('style'), $m)) {
			$attrs['textColor'] = $m[1];
		}
		if (preg_match('/\b(outline|ghost|secondary)\b/', strtolower($el->getAttribute('class')))) {
			$attrs['bgColor']    = 'transparent';
			$attrs['borderType'] = 'solid';
			$attrs['borderWidth'] = 2;
		}
		return ['block' => 'button', 'attrs' => $attrs];
	}

	private static function image(DOMElement $img, $caption = null)
	{
		$src   = esc_url_raw($img->getAttribute('src'));
		$attrs = ['url' => $src, 'alt' => sanitize_text_field($img->getAttribute('alt'))];
		if ($caption instanceof DOMElement) {
			$attrs['caption'] = esc_html(trim($caption->textContent));
		}
		if ('' === $src || 0 === strpos($src, 'data:')) {
			self::$not_converted[] = 'An image without a usable URL was kept empty; ask the user for it (or import-image).';
		}
		return ['block' => 'core/image', 'attrs' => $attrs];
	}

	private static function icon_list(DOMElement $list, $class)
	{
		$items = [];
		foreach (self::element_children($list) as $li) {
			if ('li' !== $li->nodeName) {
				continue;
			}
			$a       = $li->getElementsByTagName('a')->item(0);
			$items[] = [
				'text'   => esc_html(trim(preg_replace('/\s+/', ' ', $li->textContent))),
				'icon'   => $a ? '' : 'fa-solid fa-check',
				'url'    => $a ? esc_url_raw($a->getAttribute('href')) : '',
				'newTab' => $a && '_blank' === $a->getAttribute('target'),
			];
		}
		$attrs = ['items' => $items];
		if (preg_match('/\b(nav|menu|inline|links|social|horizontal)\b/', $class) || ($list->parentNode instanceof DOMElement && 'nav' === $list->parentNode->nodeName)) {
			$attrs['layout'] = 'inline';
		}
		return ['block' => 'icon-list', 'attrs' => $attrs];
	}

	private static function form(DOMElement $form)
	{
		$fields = [];
		$labels = [];
		foreach ($form->getElementsByTagName('label') as $label) {
			if ($label->getAttribute('for')) {
				$labels[$label->getAttribute('for')] = trim($label->textContent);
			}
		}
		$submit = 'Send';
		foreach (['input', 'textarea', 'select'] as $tag) {
			foreach ($form->getElementsByTagName($tag) as $input) {
				$type = 'textarea' === $tag ? 'textarea' : ('select' === $tag ? 'select' : strtolower($input->getAttribute('type') ?: 'text'));
				if (in_array($type, ['submit', 'button'], true)) {
					$submit = $input->getAttribute('value') ?: $submit;
					continue;
				}
				if (in_array($type, ['hidden', 'password', 'file', 'image', 'reset'], true)) {
					continue;
				}
				$id    = $input->getAttribute('id');
				$label = isset($labels[$id]) ? $labels[$id] : ($input->getAttribute('placeholder') ?: ($input->getAttribute('name') ?: ucfirst($type)));
				$field = ['type' => 'checkbox' === $type ? 'acceptance' : $type, 'label' => $label, 'required' => $input->hasAttribute('required')];
				if ('select' === $tag) {
					$opts = [];
					foreach ($input->getElementsByTagName('option') as $o) {
						if ('' !== trim($o->textContent)) {
							$opts[] = trim($o->textContent);
						}
					}
					$field['options'] = $opts;
				}
				$fields[] = $field;
			}
		}
		foreach ($form->getElementsByTagName('button') as $b) {
			if ('' !== trim($b->textContent)) {
				$submit = trim($b->textContent);
			}
		}
		$node = Bpafb_Mcp_Integrations::blockive_form_node('Contact form', $fields, '', ['submit_text' => $submit]);
		return $node;
	}

	private static function faq(array $details)
	{
		$items = [];
		foreach ($details as $i => $d) {
			$summary = $d->getElementsByTagName('summary')->item(0);
			$q       = $summary ? trim($summary->textContent) : '';
			$a       = trim(str_replace($q, '', $d->textContent));
			$items[] = ['id' => (string) ($i + 1), 'title' => esc_html($q), 'content' => esc_html(preg_replace('/\s+/', ' ', $a))];
		}
		return ['block' => 'faq', 'attrs' => ['items' => $items]];
	}

	private static function faq_from_container(DOMElement $el, DOMXPath $xp)
	{
		$details = $xp->query('.//details', $el);
		if ($details->length) {
			return self::faq(iterator_to_array($details));
		}
		$items = [];
		foreach ($xp->query('.//*[contains(@class,"question")]', $el) as $i => $q) {
			$answer = $q->nextSibling;
			while ($answer && !($answer instanceof DOMElement)) {
				$answer = $answer->nextSibling;
			}
			$items[] = ['id' => (string) ($i + 1), 'title' => esc_html(trim($q->textContent)), 'content' => $answer ? esc_html(trim(preg_replace('/\s+/', ' ', $answer->textContent))) : ''];
		}
		return ['block' => 'faq', 'attrs' => ['items' => $items]];
	}

	/**
	 * Finds 2+ sibling elements with the same structure (feature cards,
	 * services, plans) directly inside $el, or inside its only grid child.
	 *
	 * @param DOMElement $el
	 * @return array|null { items: DOMElement[] }
	 */
	private static function find_card_group(DOMElement $el)
	{
		$kids = self::element_children($el);
		if (count($kids) < 2) {
			return null;
		}
		$sig = [];
		foreach ($kids as $k) {
			if (!in_array($k->nodeName, ['div', 'article', 'li', 'a'], true)) {
				continue;
			}
			$has_h   = $k->getElementsByTagName('h3')->length + $k->getElementsByTagName('h4')->length + $k->getElementsByTagName('h2')->length > 0;
			$has_txt = $k->getElementsByTagName('p')->length > 0;
			if (!$has_h || !$has_txt) {
				continue;
			}
			$key         = $k->nodeName . '|' . trim(preg_replace('/\d+/', '', strtolower($k->getAttribute('class'))));
			$sig[$key][] = $k;
		}
		foreach ($sig as $items) {
			if (count($items) >= 2) {
				return ['items' => $items];
			}
		}
		return null;
	}

	/**
	 * A row of cards: icon-box when the card has an icon, image-box when
	 * it has an image, pricing-table when it looks like a price plan.
	 *
	 * @param DOMElement[] $items
	 * @param DOMXPath     $xp
	 * @return array
	 */
	private static function card_row(array $items, DOMXPath $xp)
	{
		$first_text = strtolower($items[0]->textContent);
		if (preg_match('/[$€£₹]\s?\d|\/\s?(mo|month|year)/', $first_text)) {
			return self::pricing($items);
		}

		$per_row  = min(4, count($items));
		$width    = round(100 / $per_row - 3.5, 1);
		$children = [];
		foreach ($items as $card) {
			$h     = $xp->query('.//h2|.//h3|.//h4', $card)->item(0);
			$p     = $xp->query('.//p', $card)->item(0);
			$img   = $card->getElementsByTagName('img')->item(0);
			$icon  = $xp->query('.//i[contains(@class,"fa")]', $card)->item(0);
			$link  = $card->getElementsByTagName('a')->item(0);
			$title = $h ? self::inline_html($h) : '';
			$desc  = $p ? self::inline_html($p) : '';

			if ($img) {
				$node = ['block' => 'image-box', 'attrs' => ['imageUrl' => esc_url_raw($img->getAttribute('src')), 'imageAlt' => sanitize_text_field($img->getAttribute('alt')), 'title' => $title, 'description' => $desc, 'imagePosition' => 'top']];
				if ($link) {
					$node['attrs']['linkUrl']  = esc_url_raw($link->getAttribute('href'));
					$node['attrs']['linkText'] = esc_html(trim($link->textContent));
				}
			} else {
				$node = ['block' => 'icon-box', 'attrs' => ['icon' => $icon ? sanitize_text_field($icon->getAttribute('class')) : 'fas fa-star', 'title' => $title, 'description' => $desc, 'iconPosition' => 'top']];
				if ($link) {
					$node['attrs']['url'] = esc_url_raw($link->getAttribute('href'));
				}
			}
			$node['attrs']['bpafbContainerWidth']     = $width;
			$node['attrs']['bpafbContainerWidthUnit'] = '%';
			$children[] = $node;
		}
		return ['block' => 'container', 'attrs' => ['contentWidth' => 'full', 'direction' => 'row', 'wrap' => 'wrap', 'gap' => 24, 'justifyContent' => 'center', 'directionMobile' => 'column'], 'inner' => $children];
	}

	private static function pricing(array $items)
	{
		$tables = [];
		foreach ($items as $i => $card) {
			$text     = preg_replace('/\s+/', ' ', $card->textContent);
			$h        = $card->getElementsByTagName('h3')->item(0) ?: $card->getElementsByTagName('h2')->item(0) ?: $card->getElementsByTagName('h4')->item(0);
			$price    = preg_match('/([$€£₹])\s?(\d+(?:[.,]\d+)?)/', $text, $pm) ? $pm : ['', '$', ''];
			$period   = preg_match('/\/\s?(mo|month|year|yr)\b/i', $text, $per) ? '/ ' . $per[1] : '';
			$features = [];
			foreach ($card->getElementsByTagName('li') as $j => $li) {
				$features[] = ['id' => (string) ($j + 1), 'text' => esc_html(trim($li->textContent)), 'active' => true];
			}
			$link     = $card->getElementsByTagName('a')->item(0) ?: $card->getElementsByTagName('button')->item(0);
			$featured = (bool) preg_match('/\b(featured|popular|recommended|highlight)\b/i', $card->getAttribute('class') . ' ' . $text);
			$tables[] = [
				'id'            => (string) ($i + 1),
				'title'         => $h ? esc_html(trim($h->textContent)) : 'Plan ' . ($i + 1),
				'subtitle'      => '',
				'image'         => '',
				'isFeatured'    => $featured,
				'featuredBadge' => 'Most Popular',
				'currency'      => $price[1],
				'price'         => $price[2],
				'period'        => $period,
				'buttonText'    => $link ? esc_html(trim($link->textContent)) : 'Get started',
				'buttonUrl'     => $link && 'a' === $link->nodeName ? esc_url_raw($link->getAttribute('href')) : '#',
				'features'      => $features,
			];
		}
		return ['block' => 'pricing-table', 'attrs' => ['tables' => $tables, 'columns' => min(4, count($tables))]];
	}
}
