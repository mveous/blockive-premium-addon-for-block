<?php
/**
 * Site-building knowledge: which sections a kind of website needs, which
 * Blockive block builds each one, which Blockive Templates the site
 * should have, and which other plugins the finished site depends on.
 *
 * Read-only. Nothing here installs or activates anything.
 *
 * @package Blockive
 */

if (!defined('ABSPATH')) {
	exit; // Exit if accessed directly.
}

class Bpafb_Mcp_Site_Planner
{
	/**
	 * Extra functionality a site can need, how to detect it, what to suggest.
	 *
	 * @return array<string,array>
	 */
	public static function capabilities()
	{
		return [
			'contact_form'   => [
				'label'      => 'Contact / lead form',
				'why'        => 'Any site that wants enquiries needs a working form.',
				'builtin'    => 'Blockive Form block (emails, saved submissions, redirect, webhook) - no extra plugin needed.',
				'detect'     => ['contact-form-7', 'mveous-contact-form', 'wpforms-lite', 'wpforms', 'fluentform', 'ninja-forms', 'forminator'],
				'suggest'    => ['slug' => '', 'name' => 'Blockive Form block (built in)'],
				'how_to_use' => 'Insert a "form" block (create-form builds one) and set emailTo to the address the user gives.',
			],
			'email_delivery' => [
				'label'      => 'Reliable email delivery (SMTP)',
				'why'        => 'WordPress mail often lands in spam or never arrives; form notifications need SMTP.',
				'detect'     => ['wp-mail-smtp', 'fluent-smtp', 'post-smtp'],
				'suggest'    => ['slug' => 'fluent-smtp', 'name' => 'FluentSMTP / WP Mail SMTP'],
				'how_to_use' => 'Install, connect a mailbox or mail service, send a test email.',
			],
			'shop'           => [
				'label'      => 'Online shop (WooCommerce)',
				'why'        => 'Selling products needs a store, cart and checkout. Blockive has Products, Add to Cart, Menu Cart and Archive Products blocks for it.',
				'detect'     => ['woocommerce'],
				'suggest'    => ['slug' => 'woocommerce', 'name' => 'WooCommerce'],
				'how_to_use' => 'Install and run the setup wizard, add products, then use the Blockive products / tb-menu-cart / tb-archive-products blocks.',
			],
			'booking'        => [
				'label'      => 'Bookings / appointments',
				'why'        => 'Salons, clinics, consultants and restaurants usually need online booking.',
				'detect'     => ['bookly-responsive-appointment-booking-tool', 'ameliabooking', 'simply-schedule-appointments', 'amelia'],
				'suggest'    => ['slug' => 'bookly-responsive-appointment-booking-tool', 'name' => 'Bookly or Amelia'],
				'how_to_use' => 'Configure services, then embed the booking form with a core/shortcode block.',
			],
			'newsletter'     => [
				'label'      => 'Newsletter sign-up',
				'why'        => 'Collects emails for launches and updates.',
				'builtin'    => 'Blockive MailChimp block (needs a Mailchimp form action URL) or a Blockive Form with a webhook.',
				'detect'     => ['mailchimp-for-wp', 'fluent-crm', 'mailpoet', 'newsletter'],
				'suggest'    => ['slug' => 'mailpoet', 'name' => 'MailPoet / Mailchimp for WP'],
				'how_to_use' => 'Use the Blockive mailchimp block with the list\'s form action URL, or embed a plugin form with core/shortcode.',
			],
			'seo'            => [
				'label'      => 'SEO (titles, meta, sitemap)',
				'why'        => 'Meta titles/descriptions, XML sitemap, social previews. (Blockive FAQ adds FAQ schema by itself.)',
				'detect'     => ['wordpress-seo', 'seo-by-rank-math', 'all-in-one-seo-pack', 'wp-seopress'],
				'suggest'    => ['slug' => 'wordpress-seo', 'name' => 'Yoast SEO or Rank Math'],
				'how_to_use' => 'Install, run its wizard, then fill the SEO title and description per page.',
			],
			'analytics'      => [
				'label'      => 'Analytics',
				'why'        => 'Shows visitors and which sections convert.',
				'detect'     => ['google-site-kit', 'google-analytics-for-wordpress', 'independent-analytics'],
				'suggest'    => ['slug' => 'google-site-kit', 'name' => 'Site Kit by Google'],
				'how_to_use' => 'Install and connect the Google account (or paste a tracking snippet in Blockive Site Tools, Custom Code).',
			],
			'cache'          => [
				'label'      => 'Caching / speed',
				'why'        => 'Faster pages; recommended before launch on a live host.',
				'detect'     => ['wp-rocket', 'litespeed-cache', 'w3-total-cache', 'wp-super-cache', 'wp-fastest-cache', 'sg-cachepress'],
				'suggest'    => ['slug' => 'litespeed-cache', 'name' => 'LiteSpeed Cache / WP Super Cache'],
				'how_to_use' => 'Install and enable page caching (skip on local development sites).',
			],
			'security'       => [
				'label'      => 'Security',
				'why'        => 'Login protection and firewall for a live site.',
				'detect'     => ['wordfence', 'solid-security', 'better-wp-security', 'all-in-one-wp-security-and-firewall'],
				'suggest'    => ['slug' => 'wordfence', 'name' => 'Wordfence / Solid Security'],
				'how_to_use' => 'Install and enable the firewall and login limits (live sites).',
			],
		];
	}

	/**
	 * Section plans per kind of website (Blockive short block names;
	 * "core/..." only where no Blockive block exists, i.e. body text).
	 *
	 * @return array<string,array>
	 */
	public static function plans()
	{
		$templates_site = ['header', 'footer'];
		$templates_blog = ['header', 'footer', 'single (post)', 'archive', 'search', '404'];

		return [
			'saas'       => [
				'label'        => 'SaaS / product / app landing page',
				'capabilities' => ['contact_form', 'email_delivery', 'seo', 'analytics'],
				'templates'    => $templates_site,
				'sections'     => [
					['id' => 'hero', 'blocks' => ['container', 'animated-headline', 'heading', 'core/paragraph', 'button'], 'note' => 'h1 + one sentence + two buttons in a row container; product image with core/image or image-box.'],
					['id' => 'logos', 'blocks' => ['media-carousel', 'gallery'], 'note' => 'Only if real logo images exist; otherwise skip.'],
					['id' => 'features', 'blocks' => ['icon-box'], 'note' => '3 or 6 icon boxes in row containers.'],
					['id' => 'stats', 'blocks' => ['funfact'], 'note' => 'Real numbers only.'],
					['id' => 'how-it-works', 'blocks' => ['icon-box', 'tabs'], 'note' => '3-4 numbered steps.'],
					['id' => 'testimonials', 'blocks' => ['testimonial-carousel', 'reviews'], 'note' => 'Placeholders clearly marked if no real quotes.'],
					['id' => 'pricing', 'blocks' => ['pricing-table'], 'note' => 'Mark one plan featured. Never invent prices.'],
					['id' => 'faq', 'blocks' => ['faq'], 'note' => '4-6 questions (FAQ schema added automatically).'],
					['id' => 'cta', 'blocks' => ['call-to-action', 'countdown-timer'], 'note' => 'Closing call to action.'],
					['id' => 'contact', 'blocks' => ['form'], 'note' => 'Ask the user which email receives messages.'],
				],
			],
			'business'   => [
				'label'        => 'Local business / service company',
				'capabilities' => ['contact_form', 'email_delivery', 'seo', 'analytics'],
				'templates'    => $templates_site,
				'sections'     => [
					['id' => 'hero', 'blocks' => ['slides', 'container', 'heading', 'button'], 'note' => 'slides with a photo, or a container with bpafbContainerBgImageUrl + overlay.'],
					['id' => 'services', 'blocks' => ['icon-box', 'image-box', 'flip-box'], 'note' => 'Cards in row containers.'],
					['id' => 'about', 'blocks' => ['heading', 'core/paragraph', 'icon-list', 'core/image'], 'note' => 'Story + key benefits list.'],
					['id' => 'stats', 'blocks' => ['funfact'], 'note' => 'Years, clients, projects.'],
					['id' => 'team', 'blocks' => ['team'], 'note' => 'Optional.'],
					['id' => 'testimonials', 'blocks' => ['testimonial-carousel', 'reviews'], 'note' => ''],
					['id' => 'pricing', 'blocks' => ['pricing-table', 'price-list'], 'note' => 'If prices are public.'],
					['id' => 'faq', 'blocks' => ['faq'], 'note' => ''],
					['id' => 'contact', 'blocks' => ['form', 'icon-list', 'google-maps', 'business-hours'], 'note' => 'Form + phone/email/address list + map + hours.'],
				],
			],
			'restaurant' => [
				'label'        => 'Restaurant / cafe',
				'capabilities' => ['booking', 'contact_form', 'seo', 'analytics'],
				'templates'    => $templates_site,
				'sections'     => [
					['id' => 'hero', 'blocks' => ['slides', 'animated-headline', 'button'], 'note' => 'Food photo.'],
					['id' => 'menu', 'blocks' => ['price-list', 'tabs'], 'note' => 'One price-list per course, optionally in tabs.'],
					['id' => 'gallery', 'blocks' => ['gallery'], 'note' => 'Needs photos.'],
					['id' => 'reviews', 'blocks' => ['reviews', 'testimonial-carousel'], 'note' => ''],
					['id' => 'offer', 'blocks' => ['call-to-action', 'countdown-timer'], 'note' => 'Optional promo.'],
					['id' => 'visit', 'blocks' => ['business-hours', 'google-maps', 'icon-list', 'form'], 'note' => 'Reservations: Blockive form or booking plugin via core/shortcode.'],
				],
			],
			'portfolio'  => [
				'label'        => 'Portfolio / agency / studio',
				'capabilities' => ['contact_form', 'seo', 'analytics'],
				'templates'    => $templates_site,
				'sections'     => [
					['id' => 'hero', 'blocks' => ['animated-headline', 'core/paragraph', 'button'], 'note' => ''],
					['id' => 'work', 'blocks' => ['portfolio', 'gallery', 'image-accordion'], 'note' => 'portfolio needs posts / projects with featured images.'],
					['id' => 'services', 'blocks' => ['icon-box', 'flip-box'], 'note' => ''],
					['id' => 'process', 'blocks' => ['icon-box'], 'note' => 'Numbered steps.'],
					['id' => 'clients', 'blocks' => ['media-carousel', 'testimonial-carousel'], 'note' => ''],
					['id' => 'contact', 'blocks' => ['form', 'social-icons'], 'note' => ''],
				],
			],
			'blog'       => [
				'label'        => 'Blog / magazine / news',
				'capabilities' => ['seo', 'newsletter', 'analytics', 'cache'],
				'templates'    => $templates_blog,
				'sections'     => [
					['id' => 'featured', 'blocks' => ['loop-carousel', 'post-grid'], 'note' => 'Needs published posts.'],
					['id' => 'latest', 'blocks' => ['loop-grid', 'post-grid'], 'note' => 'loop-grid + a loop-item template for full design control.'],
					['id' => 'categories', 'blocks' => ['category-list', 'loop-filter'], 'note' => ''],
					['id' => 'newsletter', 'blocks' => ['mailchimp', 'form'], 'note' => ''],
					['id' => 'single-post template', 'blocks' => ['tb-post-title', 'tb-post-meta', 'tb-featured-image', 'tb-post-content', 'tb-author-box', 'share-buttons', 'tb-related-posts', 'tb-post-comments'], 'note' => 'create-template kind "single", post_type "post".'],
				],
			],
			'shop'       => [
				'label'        => 'Online shop / product launch',
				'capabilities' => ['shop', 'email_delivery', 'seo', 'analytics', 'cache'],
				'templates'    => ['header (with tb-menu-cart)', 'footer', 'archive (tb-archive-products)', 'search', '404'],
				'sections'     => [
					['id' => 'hero', 'blocks' => ['slides', 'call-to-action'], 'note' => 'Product image.'],
					['id' => 'categories', 'blocks' => ['product-categories'], 'note' => 'Needs WooCommerce.'],
					['id' => 'products', 'blocks' => ['products'], 'note' => 'source latest / sale / featured / best_selling.'],
					['id' => 'offer', 'blocks' => ['countdown-timer', 'call-to-action'], 'note' => 'Sale deadline.'],
					['id' => 'reviews', 'blocks' => ['reviews'], 'note' => ''],
					['id' => 'faq', 'blocks' => ['faq'], 'note' => 'Shipping / returns.'],
				],
			],
			'event'      => [
				'label'        => 'Event / webinar / course',
				'capabilities' => ['contact_form', 'newsletter', 'email_delivery', 'analytics'],
				'templates'    => $templates_site,
				'sections'     => [
					['id' => 'hero', 'blocks' => ['heading', 'countdown-timer', 'button'], 'note' => 'Countdown to the event date.'],
					['id' => 'agenda', 'blocks' => ['tabs', 'accordion', 'icon-list'], 'note' => 'Schedule per day.'],
					['id' => 'speakers', 'blocks' => ['team'], 'note' => 'Needs photos.'],
					['id' => 'tickets', 'blocks' => ['pricing-table'], 'note' => ''],
					['id' => 'faq', 'blocks' => ['faq'], 'note' => ''],
					['id' => 'venue', 'blocks' => ['google-maps', 'form'], 'note' => 'Registration form.'],
				],
			],
		];
	}

	/**
	 * @param string $site_type Free text.
	 * @return string Plan id, defaulting to "business".
	 */
	public static function resolve_plan_id($site_type)
	{
		$site_type = strtolower(trim((string) $site_type));
		if ('' === $site_type) {
			return 'business';
		}
		$aliases = [
			'restaurant' => ['restaurant', 'cafe', 'coffee', 'food', 'bar', 'bakery', 'menu', 'pizza'],
			'blog'       => ['blog', 'magazine', 'news', 'article', 'journal'],
			'event'      => ['event', 'webinar', 'conference', 'course', 'workshop', 'summit', 'wedding'],
			'portfolio'  => ['portfolio', 'agency', 'studio', 'freelance', 'designer', 'photograph', 'artist'],
			'shop'       => ['shop', 'store', 'ecommerce', 'e-commerce', 'woocommerce', 'sell', 'product launch'],
			'saas'       => ['saas', 'software', 'app', 'startup', 'product', 'platform', 'tool', 'ai '],
			'business'   => ['business', 'service', 'company', 'clinic', 'salon', 'lawyer', 'local', 'consult', 'repair', 'gym', 'dentist', 'plumber'],
		];
		foreach ($aliases as $id => $needles) {
			foreach ($needles as $needle) {
				if (false !== strpos($site_type, $needle)) {
					return $id;
				}
			}
		}
		return 'business';
	}

	/**
	 * Reports which capabilities are covered.
	 *
	 * @param string[] $ids Capability ids; empty = all.
	 * @return array[]
	 */
	public static function check_capabilities(array $ids = [])
	{
		if (!function_exists('get_plugins')) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		$all       = self::capabilities();
		$installed = get_plugins();
		$ids       = empty($ids) ? array_keys($all) : array_values(array_intersect(array_keys($all), $ids));
		$report    = [];

		foreach ($ids as $id) {
			$cap      = $all[$id];
			$found    = '';
			$inactive = '';
			foreach ($installed as $file => $data) {
				if (!in_array(strtok($file, '/'), $cap['detect'], true)) {
					continue;
				}
				if (is_plugin_active($file)) {
					$found = $data['Name'];
					break;
				}
				$inactive = $data['Name'];
			}

			if ('' !== $found) {
				$status = 'active';
			} elseif (!empty($cap['builtin'])) {
				$status = 'builtin';
			} elseif ('' !== $inactive) {
				$status = 'installed_inactive';
			} else {
				$status = 'missing';
			}

			$row = [
				'capability' => $id,
				'label'      => $cap['label'],
				'status'     => $status,
				'plugin'     => '' !== $found ? $found : $inactive,
				'why'        => $cap['why'],
				'how_to_use' => $cap['how_to_use'],
			];
			if (!empty($cap['builtin'])) {
				$row['builtin'] = $cap['builtin'];
			}
			if (in_array($status, ['missing', 'installed_inactive'], true)) {
				$row['recommended'] = $cap['suggest']['name'];
				$row['action_url']  = 'installed_inactive' === $status ? admin_url('plugins.php') : admin_url('plugin-install.php?s=' . rawurlencode($cap['suggest']['slug']) . '&tab=search&type=term');
				$row['action']      = 'installed_inactive' === $status ? 'Activate it on the Plugins page.' : 'Install and activate it (the site owner must do this; the MCP server never installs plugins).';
			}
			$report[] = $row;
		}
		return $report;
	}

	/**
	 * What the blocks of a plan need beyond Blockive itself.
	 *
	 * @param string[] $blocks Short names.
	 * @return array[]
	 */
	public static function block_needs(array $blocks)
	{
		$out = [];
		foreach (array_unique($blocks) as $short) {
			if (0 === strpos($short, 'core/')) {
				continue;
			}
			$g = Bpafb_Mcp_Block_Guide::get($short);
			if (empty($g['needs'])) {
				continue;
			}
			$needs = (array) $g['needs'];
			if (in_array('published posts', $needs, true)) {
				$counts = wp_count_posts('post');
				if (isset($counts->publish) && (int) $counts->publish > 0) {
					$needs = array_values(array_diff($needs, ['published posts']));
				}
			}
			if ($needs) {
				$out[] = ['block' => $short, 'needs' => implode(', ', $needs), 'note' => (string) $g['tips']];
			}
		}
		return $out;
	}
}
