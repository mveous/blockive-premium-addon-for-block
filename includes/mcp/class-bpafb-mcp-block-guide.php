<?php
/**
 * Hand-written knowledge about each Blockive block: what it is for, which
 * page section it belongs in, what it needs, and a small working example.
 * block.json says WHAT a block's settings are; this says WHEN to use it.
 *
 * @package Blockive
 */

if (!defined('ABSPATH')) {
	exit; // Exit if accessed directly.
}

class Bpafb_Mcp_Block_Guide
{
	/**
	 * Core block -> the Blockive block to use instead.
	 *
	 * @var array<string,string>
	 */
	const CORE_TO_BLOCKIVE = [
		'core/heading'      => 'heading',
		'core/button'       => 'button',
		'core/buttons'      => 'button',
		'core/group'        => 'container',
		'core/columns'      => 'container',
		'core/column'       => 'container',
		'core/cover'        => 'container (bpafbContainerBgType "image") or call-to-action',
		'core/media-text'   => 'image-box or call-to-action',
		'core/gallery'      => 'gallery',
		'core/quote'        => 'blockquote',
		'core/pullquote'    => 'blockquote',
		'core/details'      => 'accordion or faq',
		'core/social-links' => 'social-icons',
		'core/latest-posts' => 'post-grid or loop-grid',
		'core/query'        => 'loop-grid',
		'core/navigation'   => 'menu or mega-menu',
		'core/search'       => 'tb-search-form',
		'core/video'        => 'video',
		'core/site-logo'    => 'tb-site-logo',
		'core/site-title'   => 'tb-site-title',
		'core/post-title'   => 'tb-post-title',
		'core/post-content' => 'tb-post-content',
		'core/table'        => 'pricing-table (plans) or price-list (menus)',
	];

	/**
	 * Block -> what to use instead when it is not on this site (for
	 * example a Pro-only block on a site with only the free plugin).
	 *
	 * @var array<string,string>
	 */
	const FALLBACKS = [
		'icon-list'            => 'core/list',
		'testimonial-carousel' => 'testimonial',
		'reviews'              => 'testimonial',
		'form'                 => 'contact-form-7',
		'mega-menu'            => 'core/navigation',
		'menu'                 => 'core/navigation',
		'tb-site-logo'         => 'core/site-logo',
		'tb-site-title'        => 'core/site-title',
		'tb-copyright'         => 'core/paragraph',
		'tb-search-form'       => 'core/search',
		'blockquote'           => 'core/quote',
		'call-to-action'       => 'container',
		'slides'               => 'container',
		'flip-box'             => 'icon-box',
		'animated-headline'    => 'heading',
		'gallery'              => 'core/gallery',
		'media-carousel'       => 'core/gallery',
		'price-list'           => 'pricing-table',
		'video-playlist'       => 'video',
		'loop-grid'            => 'post-grid',
	];

	/**
	 * Keeps only blocks this site has, swapping missing ones for their
	 * fallback (see FALLBACKS).
	 *
	 * @param string[] $blocks Short or full block names.
	 * @return string[]
	 */
	public static function available(array $blocks)
	{
		$out = [];
		foreach ($blocks as $block) {
			if ('' === Bpafb_Mcp_Block_Catalog::resolve($block) && isset(self::FALLBACKS[$block])) {
				$block = self::FALLBACKS[$block];
			}
			if ('' !== Bpafb_Mcp_Block_Catalog::resolve($block)) {
				$out[] = $block;
			}
		}
		return array_values(array_unique($out));
	}

	/**
	 * CORE_TO_BLOCKIVE, limited to Blockive blocks this site has.
	 *
	 * @return array<string,string>
	 */
	public static function core_alternatives()
	{
		static $out = null;
		if (null !== $out) {
			return $out;
		}
		$out = [];
		foreach (self::CORE_TO_BLOCKIVE as $core => $alt) {
			if ('' !== Bpafb_Mcp_Block_Catalog::resolve(strtok($alt, ' '))) {
				$out[$core] = $alt;
			}
		}
		return $out;
	}

	/**
	 * @return array<string,array> short name => guide.
	 */
	public static function all()
	{
		static $guides = null;
		if (null !== $guides) {
			return $guides;
		}

		$g = static function ($group, $use_for, $needs = [], $tips = '', $aliases = [], $example = null) {
			return [
				'group'   => $group,
				'use_for' => $use_for,
				'needs'   => $needs,
				'tips'    => $tips,
				'aliases' => $aliases,
				'example' => $example,
			];
		};

		$guides = [
			// Layout.
			'container' => $g('layout', 'EVERY section and every row/column of a page. A flexbox box that holds any blocks; nest containers for rows of cards.', [], 'Section: {"contentWidth":"boxed","direction":"column","gap":24,"bpafbContainerPaddingTop":80,"bpafbContainerPaddingBottom":80,"bpafbHtmlId":"features"}. Row of 3 cards: inner container {"direction":"row","wrap":"wrap","gap":24} whose child containers get {"containerWidth":30,"containerWidthUnit":"%","containerWidthMobile":100} (other blocks: bpafbContainerWidth 30 + bpafbContainerWidthUnit "%"). Use contentWidth "full" for edge-to-edge backgrounds. Background via bpafbContainerBgColor / bpafbContainerBgGradient / bpafbContainerBgImageUrl.', ['section', 'row', 'column', 'columns', 'wrapper', 'group', 'flex', 'layout'], ['block' => 'container', 'attrs' => ['contentWidth' => 'boxed', 'direction' => 'column', 'gap' => 24, 'bpafbContainerPaddingTop' => 80, 'bpafbContainerPaddingBottom' => 80], 'inner' => [['block' => 'heading', 'attrs' => ['content' => 'Our services', 'level' => 2, 'alignment' => 'center']]]]),
			'nested-carousel' => $g('layout', 'A carousel whose slides hold ANY blocks (hero slides with buttons, feature cards).', [], 'Children must be nested-carousel-slide blocks; put any blocks inside each slide.', ['carousel', 'slider'], ['block' => 'nested-carousel', 'attrs' => ['slidesPerView' => 1], 'inner' => [['block' => 'nested-carousel-slide', 'inner' => [['block' => 'heading', 'attrs' => ['content' => 'Slide one']]]]]]),
			'nested-carousel-slide' => $g('layout', 'One slide of a Nested Carousel. Holds any blocks.', [], 'Only inside nested-carousel.'),
			'off-canvas' => $g('layout', 'A slide-in side panel (mobile menu, cart, filters) opened by its trigger button or by a link to "#" + panelId.', [], 'Put the menu or content blocks inside it.', ['drawer', 'sidebar', 'panel', 'mobile menu']),
			'template' => $g('layout', 'Shows a saved Blockive "Section" template (reusable section edited once, updated everywhere).', ['a Section template id (list-templates kind "section")'], 'Create the section first with create-template kind "section".', ['reusable', 'section template', 'global section']),

			// Text.
			'heading' => $g('text', 'Every headline and section title (h1-h6).', [], 'One h1 per page (hero). Section titles level 2. Attributes: content (HTML allowed: <strong>, <em>, <br>, <span>), level 1-6, alignment left|center|right, link.', ['title', 'headline', 'h1', 'h2', 'h3'], ['block' => 'heading', 'attrs' => ['content' => 'Grow faster with Acme', 'level' => 1, 'alignment' => 'center']]),
			'animated-headline' => $g('text', 'A hero headline with a hand-drawn highlight or rotating words ("We build fast | secure | modern sites").', [], 'style "highlight" + highlightedText, or style "rotate" + rotatingText (one phrase per line).', ['rotating text', 'typing', 'highlight']),
			'drop-caps' => $g('text', 'An article intro paragraph with a large first letter.', [], '', ['drop cap', 'first letter']),
			'blockquote' => $g('text', 'A highlighted quotation with author (and optional tweet button).', [], '', ['quote', 'citation']),
			'code-highlight' => $g('text', 'A code sample with syntax colouring and copy button (docs, developer sites).', [], '', ['code', 'snippet', 'syntax']),
			'table-of-contents' => $g('text', 'Linked list of the page headings for long articles / docs.', [], 'Best in a single-post template or a long page.', ['toc', 'contents']),

			// Buttons & icons.
			'button' => $g('action', 'Every call-to-action button (hero CTA, card links, pricing CTAs).', [], 'text, url, alignment left|center|right|justify, bgColor, textColor, borderRadius, showIcon + icon (Font Awesome class) + iconPosition. Two buttons side by side: put both in a container {"direction":"row","gap":12}.', ['cta', 'link button', 'call to action'], ['block' => 'button', 'attrs' => ['text' => 'Get started', 'url' => '#contact', 'alignment' => 'left', 'bgColor' => '#4f46e5', 'textColor' => '#ffffff', 'borderRadius' => 8]]),
			'icon' => $g('action', 'A single icon (decorative or linked).', [], 'icon is a Font Awesome class such as "fa-solid fa-rocket".', ['font awesome', 'symbol']),
			'icon-list' => $g('content', 'Feature bullet lists, contact details (phone, email, address) and footer link lists.', [], 'items: [{"text":"Call us: 555-0100","icon":"fa-solid fa-phone","url":"tel:5550100","newTab":false}]. layout "inline" for a horizontal link row (footer / header menus).', ['list', 'bullets', 'features list', 'contact info', 'links'], ['block' => 'icon-list', 'attrs' => ['items' => [['text' => 'Free shipping', 'icon' => 'fa-solid fa-check', 'url' => '', 'newTab' => false], ['text' => '30-day returns', 'icon' => 'fa-solid fa-check', 'url' => '', 'newTab' => false]]]]),
			'social-icons' => $g('action', 'Social profile icons (header, footer, contact, team).', ['real profile URLs'], 'items: [{"id":"1","network":"facebook","icon":"fab fa-facebook-f","link":"https://facebook.com/acme","color":"#1877F2"}]. Never invent profile URLs; use "#" and tell the user.', ['social', 'facebook', 'instagram', 'linkedin', 'twitter', 'x']),
			'share-buttons' => $g('action', 'Buttons to share the current page (blog posts, single-post templates).', [], '', ['share', 'social share']),
			'floating-buttons' => $g('action', 'A floating WhatsApp / phone / email contact button in a corner of every page.', ['a real phone number or address'], 'Best placed once in the footer template.', ['whatsapp', 'chat button', 'sticky contact']),

			// Cards & features.
			'icon-box' => $g('features', 'Feature / service / benefit cards with an icon, title and text.', [], 'Use 3-4 in a row container. icon is a Font Awesome class.', ['feature', 'service', 'benefit', 'card', 'icon card'], ['block' => 'icon-box', 'attrs' => ['icon' => 'fas fa-bolt', 'title' => 'Fast setup', 'description' => 'Go live in minutes, not weeks.', 'iconPosition' => 'top']]),
			'image-box' => $g('features', 'Cards with an image, title, text and link (services with photos, articles, team highlights).', ['image URLs'], '', ['image card', 'card with image', 'service card']),
			'flip-box' => $g('features', 'A card that flips on hover to reveal more text and a button.', [], '', ['flip card', 'hover card']),
			'call-to-action' => $g('cta', 'A promo box with image, heading, text and button (banner, closing CTA).', [], 'skin "cover" puts text over the image.', ['cta box', 'banner', 'promo']),
			'hotspot' => $g('features', 'An image with clickable pins explaining parts of it (product tours).', ['an image URL'], '', ['image pins', 'tooltip image']),
			'image-accordion' => $g('features', 'Expanding image panels (destinations, categories, portfolio teasers).', ['image URLs'], '', ['expanding images']),
			'image-comparison' => $g('features', 'Before / after image slider.', ['two image URLs'], '', ['before after']),

			// Hero & sliders.
			'slides' => $g('hero', 'Full-width hero slider with background images, heading, text and buttons.', ['background image URLs (or bgColor)'], 'One slide is a fine static hero. slides: [{"heading":"...","description":"...","buttonText":"...","url":"#","bgColor":"#111827","bgImageUrl":""}].', ['hero', 'slider', 'banner']),
			'media-carousel' => $g('media', 'Image / video carousel with lightbox.', ['image or video URLs'], '', ['image carousel', 'image slider']),
			'gallery' => $g('media', 'Image gallery (grid, masonry, justified) with filter tabs and lightbox.', ['image URLs / ids'], '', ['photos', 'masonry', 'portfolio images', 'images']),
			'video' => $g('media', 'A self-hosted video (MP4 URL).', ['a video URL'], 'For YouTube/Vimeo use video-playlist.', ['mp4']),
			'video-playlist' => $g('media', 'A video player with a list of YouTube / Vimeo / MP4 videos.', ['video URLs'], '', ['youtube', 'vimeo', 'playlist']),
			'lottie' => $g('media', 'A Lottie / animated graphic.', ['a Lottie JSON or MP4 URL'], '', ['animation']),

			// Social proof.
			'testimonial' => $g('social-proof', 'Customer testimonials slider (simple).', [], 'Never invent real-sounding names for a real business; use clear placeholders and tell the user.', ['review', 'testimonials', 'quotes']),
			'testimonial-carousel' => $g('social-proof', 'Customer quotes carousel with images and skins (richer than testimonial).', [], '', ['testimonials', 'quotes carousel']),
			'reviews' => $g('social-proof', 'Review cards with star ratings and source icons (Google, Yelp style).', [], '', ['ratings', 'stars', 'google reviews']),
			'funfact' => $g('stats', 'Animated counters (customers, years, projects).', [], 'items: [{"id":"1","number":"1200","prefix":"","suffix":"+","title":"Happy clients"}].', ['counter', 'stats', 'numbers'], ['block' => 'funfact', 'attrs' => ['columns' => 3, 'items' => [['id' => '1', 'number' => '1200', 'prefix' => '', 'suffix' => '+', 'title' => 'Happy clients'], ['id' => '2', 'number' => '15', 'prefix' => '', 'suffix' => '', 'title' => 'Years'], ['id' => '3', 'number' => '98', 'prefix' => '', 'suffix' => '%', 'title' => 'Satisfaction']]]]),
			'progress-bar' => $g('stats', 'A skill / progress bar with percentage.', [], '', ['skill bar', 'percentage']),
			'pie-chart' => $g('stats', 'Pie / donut chart of a few values.', [], '', ['chart', 'donut']),
			'team' => $g('about', 'Team member cards (photo, name, role, bio).', ['photos (optional)'], '', ['staff', 'people', 'members']),
			'business-hours' => $g('contact', 'Opening hours table (restaurants, shops, clinics).', ['real opening hours'], '', ['opening hours', 'schedule']),

			// Interactive content.
			'accordion' => $g('content', 'Collapsible items (details, specs, any Q&A without SEO markup).', [], 'items: [{"id":"1","title":"...","content":"..."}].', ['collapse', 'toggle', 'expand']),
			'faq' => $g('faq', 'FAQ section. Adds FAQPage schema for Google automatically. Prefer this over accordion for questions.', [], 'items: [{"id":"1","title":"Question?","content":"Answer."}].', ['questions', 'faq', 'q&a'], ['block' => 'faq', 'attrs' => ['items' => [['id' => '1', 'title' => 'How long does setup take?', 'content' => 'Most customers are live within a day.'], ['id' => '2', 'title' => 'Can I cancel any time?', 'content' => 'Yes, there is no contract.']]]]),
			'tabs' => $g('content', 'Tabbed content (feature groups, plans by audience).', [], 'items: [{"id":"1","title":"Tab","content":"HTML text"}].', ['tab']),
			'countdown-timer' => $g('cta', 'Countdown to a date (launch, sale, event) or evergreen timer.', ['the target date'], 'targetDate like "2026-12-31T23:59".', ['countdown', 'timer', 'launch']),
			'progress-tracker' => $g('content', 'Reading-progress bar at the top of long articles.', [], '', ['reading progress', 'scroll progress']),

			// Pricing.
			'pricing-table' => $g('pricing', 'Pricing plans side by side (1-4 plans), with features and a button. Mark one isFeatured.', ['real prices'], 'tables: [{"id":"1","title":"Pro","subtitle":"...","isFeatured":true,"featuredBadge":"Most popular","currency":"$","price":"29","period":"/ month","buttonText":"Start","buttonUrl":"#","features":[{"id":"1","text":"10 users","active":true}]}]. Never invent prices.', ['plans', 'pricing', 'price table', 'packages']),
			'price-list' => $g('pricing', 'Menu-style price list (restaurant menu, salon services) with dotted leaders.', ['real prices'], '', ['menu', 'food menu', 'services list', 'price menu']),

			// Forms & contact.
			'form' => $g('contact', 'Contact / lead / quote form. Built into Blockive: sends email, saves submissions, redirect, webhook. Use it for every form unless the user wants another plugin.', ['the email address that receives messages (emailTo) - ask the user'], 'fields: [{"id":"name","type":"text","label":"Name","required":true,"width":"50"}]. Types: text,email,textarea,url,tel,number,date,select,radio,checkbox,acceptance,hidden. Use create-form to build one.', ['contact form', 'lead form', 'enquiry', 'quote form', 'signup']),
			'contact-form-7' => $g('contact', 'Shows a Contact Form 7 form (only when CF7 is active).', ['a CF7 form id'], '', ['cf7']),
			'mailchimp' => $g('contact', 'Newsletter sign-up box posting to a Mailchimp form action URL.', ['the Mailchimp form action URL'], '', ['newsletter', 'subscribe', 'email signup']),
			'google-maps' => $g('contact', 'Map of an address or place. No API key needed.', ['the real address'], '', ['map', 'location', 'directions']),
			'facebook-embed' => $g('social-proof', 'Facebook page / post / video embed (loads after consent).', ['a Facebook URL'], '', ['facebook']),
			'link-in-bio' => $g('content', 'A mobile "link in bio" profile page (photo, bio, link buttons).', [], 'Usually the only block on its page.', ['linktree', 'bio links']),

			// Navigation (headers).
			'menu' => $g('navigation', 'The site menu in a header template (uses a WordPress menu, with mobile toggle).', ['a WordPress menu (menuId) - get-site-information lists menus'], 'If no menu exists, use mega-menu (items are set directly) or icon-list layout "inline".', ['navigation', 'nav', 'header menu']),
			'mega-menu' => $g('navigation', 'Header menu whose items are set directly in the block (no WP menu needed); items can open dropdown templates.', [], 'items: [{"id":"1","title":"Home","link":"/","linkNewTab":false,"hasDropdown":false,"templateId":0}].', ['menu', 'navigation', 'nav']),
			'loop-filter' => $g('navigation', 'Category buttons that filter a Loop Grid / Carousel / Portfolio on the same page.', [], 'targetUid = the bpafbUid of the grid.', ['filter']),

			// Posts & dynamic content.
			'post-grid' => $g('blog', 'Latest posts grid (blog page, news section).', ['published posts'], '', ['blog', 'posts', 'news', 'articles', 'latest posts']),
			'loop-grid' => $g('blog', 'Any post type in a grid, each item designed with a Loop Item template (most flexible archive).', ['a Loop Item template (create-template kind "loop-item")'], '', ['archive', 'query', 'posts grid']),
			'loop-carousel' => $g('blog', 'Any post type in a carousel, items from a Loop Item template.', ['a Loop Item template'], '', ['posts carousel']),
			'portfolio' => $g('blog', 'Filterable image grid of posts / projects.', ['posts with featured images'], '', ['projects', 'work']),
			'category-list' => $g('blog', 'List or grid of categories / terms.', [], '', ['categories', 'terms']),
			'products' => $g('shop', 'WooCommerce products grid (latest, sale, featured, by category).', ['WooCommerce'], '', ['shop', 'woocommerce', 'store']),
			'product-categories' => $g('shop', 'WooCommerce product categories with images.', ['WooCommerce'], '', ['shop categories']),
			'add-to-cart' => $g('shop', 'An Add to Cart button for one product on any page.', ['WooCommerce and a product id'], '', ['buy button']),
		];

		// Template Builder blocks (tb-*): they show the current post / site.
		$tb = [
			'tb-site-logo'                => ['header', 'The site logo, linked home. Use in every header template.', ['logo', 'brand']],
			'tb-site-title'               => ['header', 'The site title text (header without a logo).', ['site name']],
			'tb-site-tagline'             => ['header', 'The site tagline.', []],
			'tb-search-form'              => ['header', 'Search bar / search icon overlay (headers, 404, search templates).', ['search']],
			'tb-menu-cart'                => ['header', 'WooCommerce cart icon with mini cart (shop headers).', ['cart']],
			'tb-login'                    => ['header', 'Login / logout link or login form.', ['login', 'account']],
			'tb-copyright'                => ['footer', 'Footer copyright line with the current year ({year}, {site_title}).', ['copyright']],
			'tb-sitemap'                  => ['footer', 'Link columns of pages / posts / categories (footers, 404).', ['sitemap', 'footer links']],
			'tb-page-title'               => ['single', 'Title of whatever is viewed (page, archive, search, 404).', ['page title', 'archive title']],
			'tb-post-title'               => ['single', 'Current post title (single-post templates).', ['post title']],
			'tb-post-content'             => ['single', 'Current post content (single templates). REQUIRED in a single template.', ['content']],
			'tb-post-excerpt'             => ['single', 'Current post excerpt (loop items).', ['excerpt']],
			'tb-featured-image'           => ['single', 'Current post featured image.', ['featured image', 'thumbnail']],
			'tb-featured-video'           => ['single', 'Current post featured video.', []],
			'tb-post-meta'                => ['single', 'Row of author / date / categories / reading time.', ['meta']],
			'tb-author'                   => ['single', 'Current post author name.', []],
			'tb-author-avatar'            => ['single', 'Current post author avatar.', []],
			'tb-author-box'               => ['single', 'Author bio box at the end of posts.', ['author bio']],
			'tb-breadcrumbs'              => ['single', 'Home > Category > Title breadcrumb.', ['breadcrumb']],
			'tb-categories'               => ['single', 'Current post categories.', []],
			'tb-tags'                     => ['single', 'Current post tags.', []],
			'tb-publish-date'             => ['single', 'Current post publish date.', ['date']],
			'tb-modified-date'            => ['single', 'Current post last-modified date.', []],
			'tb-reading-time'             => ['single', 'Estimated reading time.', []],
			'tb-comments-count'           => ['single', 'Comment count.', []],
			'tb-post-comments'            => ['single', 'Comments list and form (single-post templates).', ['comments']],
			'tb-previous-next-navigation' => ['single', 'Previous / next post links.', []],
			'tb-related-posts'            => ['single', 'Related posts grid / slider below a post.', ['related']],
			'tb-archive-posts'            => ['archive', 'The posts of the archive / search being viewed, with pagination. REQUIRED in archive and search templates.', ['archive', 'blog list']],
			'tb-archive-products'         => ['archive', 'WooCommerce shop / category product listing (product archive templates).', ['shop archive']],
		];
		foreach ($tb as $short => $row) {
			$guides[$short] = $g('template:' . $row[0], $row[1], [], 'Only works inside a Blockive Template (create-template).', $row[2]);
		}

		return $guides;
	}

	/**
	 * @param string $short Short Blockive block name.
	 * @return array Always has every key.
	 */
	public static function get($short)
	{
		$all = self::all();
		$row = isset($all[$short]) ? $all[$short] : null;

		return [
			'group'   => $row ? $row['group'] : 'other',
			'use_for' => $row ? $row['use_for'] : '',
			'needs'   => $row ? $row['needs'] : [],
			'tips'    => $row ? $row['tips'] : '',
			'aliases' => $row ? $row['aliases'] : [],
			'example' => $row ? $row['example'] : null,
		];
	}

	/**
	 * Design component -> Blockive block, for map-design-to-blocks.
	 *
	 * @return array<string,string[]>
	 */
	public static function component_map()
	{
		return array_map([self::class, 'available'], [
			'section'      => ['container'],
			'row'          => ['container'],
			'columns'      => ['container'],
			'hero'         => ['container', 'heading', 'animated-headline', 'button', 'slides'],
			'heading'      => ['heading'],
			'title'        => ['heading'],
			'text'         => ['core/paragraph'],
			'paragraph'    => ['core/paragraph'],
			'button'       => ['button'],
			'cta'          => ['call-to-action', 'button'],
			'image'        => ['core/image', 'image-box'],
			'card'         => ['icon-box', 'image-box', 'flip-box'],
			'feature'      => ['icon-box'],
			'features'     => ['icon-box', 'icon-list'],
			'service'      => ['icon-box', 'image-box'],
			'list'         => ['icon-list'],
			'stats'        => ['funfact', 'progress-bar'],
			'counter'      => ['funfact'],
			'testimonial'  => ['testimonial-carousel', 'testimonial', 'reviews'],
			'review'       => ['reviews'],
			'logos'        => ['media-carousel', 'gallery'],
			'team'         => ['team'],
			'pricing'      => ['pricing-table'],
			'menu-prices'  => ['price-list'],
			'faq'          => ['faq'],
			'accordion'    => ['accordion'],
			'tabs'         => ['tabs'],
			'gallery'      => ['gallery'],
			'carousel'     => ['nested-carousel', 'media-carousel'],
			'slider'       => ['slides', 'nested-carousel'],
			'video'        => ['video', 'video-playlist'],
			'form'         => ['form'],
			'contact'      => ['form', 'icon-list', 'google-maps'],
			'newsletter'   => ['mailchimp', 'form'],
			'map'          => ['google-maps'],
			'hours'        => ['business-hours'],
			'countdown'    => ['countdown-timer'],
			'social'       => ['social-icons'],
			'navigation'   => ['mega-menu', 'menu'],
			'nav'          => ['mega-menu', 'menu'],
			'logo'         => ['tb-site-logo'],
			'blog'         => ['post-grid', 'loop-grid'],
			'posts'        => ['post-grid', 'loop-grid'],
			'quote'        => ['blockquote'],
			'timeline'     => ['icon-list', 'container'],
			'steps'        => ['icon-box'],
			'process'      => ['icon-box'],
			'copyright'    => ['tb-copyright'],
			'search'       => ['tb-search-form'],
			'products'     => ['products'],
			'whatsapp'     => ['floating-buttons'],
			'comparison'   => ['image-comparison', 'pricing-table'],
			'chart'        => ['pie-chart'],
			'code'         => ['code-highlight'],
		]);
	}
}
