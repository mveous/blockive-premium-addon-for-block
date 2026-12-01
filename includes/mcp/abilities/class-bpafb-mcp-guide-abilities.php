<?php
/**
 * get-build-guide and check-requirements: the entry points for "build me a
 * website" and "what does my site still need".
 *
 * @package Blockive
 */

if (!defined('ABSPATH')) {
	exit; // Exit if accessed directly.
}

/**
 * get-build-guide
 */
class Bpafb_Mcp_Get_Build_Guide_Ability extends Bpafb_Mcp_Ability
{
	protected function get_slug()
	{
		return 'get-build-guide';
	}

	protected function get_label()
	{
		return __('Get Blockive Build Guide', 'blockive-premium-addon-for-block');
	}

	protected function get_description()
	{
		return __('CALL THIS FIRST when asked to build or redesign a website or page. Returns the build workflow and rules, a section-by-section plan mapping each section to the right Blockive block for the site type (saas, business, restaurant, portfolio, blog, shop, event), which Blockive Templates (header, footer, single, archive...) the site needs, what each block needs, and which plugins are installed or missing. Read-only.', 'blockive-premium-addon-for-block');
	}

	protected function get_input_schema()
	{
		return [
			'type'       => 'object',
			'properties' => [
				'site_type' => ['type' => 'string', 'description' => 'What is being built in plain words, e.g. "SaaS landing page", "coffee shop", "photography portfolio".'],
			],
		];
	}

	/**
	 * @return string[]
	 */
	public static function workflow()
	{
		return [
			'1. get-build-guide (site type), then list-blocks. Check list-templates for an existing header / footer and get-site-information for menus, logo and theme.',
			'2. Tell the user in one short message which sections and Blockive blocks you will use, and what is missing (photos, real prices, phone, email for the form). Do not block on optional items; build with clearly marked placeholders and list them at the end.',
			'3. create-page (draft). You can pass the whole page as "blocks" at once, or build it step by step.',
			'4. Every section is a Blockive "container" at the top level: {"block":"container","attrs":{"contentWidth":"boxed","direction":"column","gap":24,"bpafbContainerPaddingTop":80,"bpafbContainerPaddingBottom":80,"bpafbHtmlId":"pricing"}, "inner":[...]}. Give each section a bpafbHtmlId matching its menu anchor. Backgrounds: bpafbContainerBgColor, bpafbContainerBgGradient (bpafbContainerBgType "gradient"), or bpafbContainerBgImageUrl (bpafbContainerBgType "image") + bpafbContainerOverlayColor. Use contentWidth "full" with an inner boxed container for edge-to-edge colour bands.',
			'5. Rows of cards: an inner container {"direction":"row","wrap":"wrap","gap":24,"directionMobile":"column"} holding the cards; give each card bpafbContainerWidth 30 + bpafbContainerWidthUnit "%" for 3 per row (22 for 4, 47 for 2). Cards that hold several blocks are containers with containerWidth 30, containerWidthUnit "%" and containerWidthMobile 100.',
			'6. Call get-block-schema before using a block for the first time (exact attribute names, list item shapes, example). Use Blockive blocks: heading, button, icon-box, image-box, funfact, pricing-table, faq, tabs, testimonial, team, ... core/paragraph for body text, core/list for lists and core/image for single images.',
			'7. A whole website needs a menu, a header and a footer. First save-menu with the pages you built (and the theme menu location from get-site-information), then create-header-footer (type "header" with that menu_id, then "footer"), or create-template kind header / footer with your own blocks (core/site-logo or core/site-title, core/navigation, button; footer: about text, core/list link columns, contact details, social-icons, a copyright paragraph). Never put the header or footer inside page content. Blogs also get a single (post) template.',
			'8. Contact forms: create-form builds a Contact Form 7 form (the user must install and activate Contact Form 7 first), then insert-form places it. Ask the user which email receives the messages; never invent one.',
			'9. Check: validate-blocks and preview-page. Fix with update-block (element_id from the result / get-page-tree). Change only what is wrong. Then set-seo for every page you built (title up to 60 characters, description up to 160).',
			'10. From an HTML design: analyze-html, convert-html-to-blocks, then create-page + save-page with "blocks", and create-template for its "header" / "footer". Improve leftovers with Blockive blocks (search-blocks).',
			'11. Finish: tell the user in two or three plain lines what you built and give a share-preview link for the main page (it opens without logging in, also on a phone), then ask once "Shall I publish it now?". Only after a clear yes call publish-content ONCE with the ids of all pages and templates and confirm_publish true, then give the live links. Then list what they still need to do (real images, prices, links, plugins). If publishing is switched off, give the edit links instead.',
		];
	}

	/**
	 * @return string[]
	 */
	public static function rules()
	{
		return [
			'BLOCKIVE FIRST, ALWAYS: every heading = Blockive heading, every button = Blockive button, sections / rows / columns = Blockive container, cards = icon-box / image-box, counters = funfact, FAQ = faq, pricing = pricing-table, tabs = tabs, testimonials = testimonial. A core block is allowed only when no Blockive block fits (body paragraphs, lists, a single image, a spacer, the site logo and navigation menu).',
			'Only use blocks that list-blocks returns. Blocks that are not listed are not installed on this site.',
			'Header, footer and single-post designs ALWAYS go into Blockive Templates (create-template / create-header-footer), never into page content. Template Builder blocks (tb-*) belong only in single templates.',
			'Never use core/html for content or layout. Build real blocks.',
			'Match the user\'s content, section order, copy and colours. Do not invent facts, prices, phone numbers, addresses, emails, social profile URLs or testimonials of real people; use clearly marked placeholders and list them.',
			'Images: use URLs the user gave (import-image copies them into the Media Library), images already on the site (list-media), or skip the image. Never invent image URLs.',
			'Icons are Font Awesome 6 classes, e.g. "fa-solid fa-bolt", "fa-solid fa-shield-halved", "fa-brands fa-instagram".',
			'One h1 per page (the hero headline); section titles level 2; card titles level 3.',
			'Blocks go inside containers; containers can nest. Only the container holds other Blockive blocks.',
			'Everything is built as a draft. Publishing and deleting need the user\'s explicit yes.',
		];
	}

	public function execute($input = [])
	{
		$plan_id = Bpafb_Mcp_Site_Planner::resolve_plan_id($input['site_type'] ?? '');
		$plans   = Bpafb_Mcp_Site_Planner::plans();
		$plan    = $plans[$plan_id];

		$all      = [];
		$sections = [];
		foreach ($plan['sections'] as $section) {
			$available  = Bpafb_Mcp_Block_Guide::available($section['blocks']);
			$all        = array_merge($all, $available);
			$sections[] =['section' => $section['id'], 'blocks' => $available, 'note' => $section['note']];
		}

		$plugins = Bpafb_Mcp_Site_Planner::check_capabilities($plan['capabilities']);
		$tell    = [];
		foreach ($plugins as $row) {
			if (in_array($row['status'], ['missing', 'installed_inactive'], true)) {
				$tell[] = sprintf('%s: %s. Suggested: %s.', $row['label'], 'installed_inactive' === $row['status'] ? 'installed but not active' : 'not installed', $row['recommended']);
			}
		}
		$needs = Bpafb_Mcp_Site_Planner::block_needs($all);
		foreach ($needs as $n) {
			$tell[] = sprintf('%s needs %s.', $n['block'], $n['needs']);
		}

		$existing = [];
		foreach (['header', 'footer'] as $kind) {
			foreach (Bpafb_Mcp_Templates::list_templates($kind) as $t) {
				$existing[] = $kind . ' #' . $t['template_id'] . ' "' . $t['title'] . '" (' . $t['status'] . ')';
			}
		}

		$catalog = [];
		foreach (Bpafb_Mcp_Block_Catalog::list_blockive() as $row) {
			if (0 !== strpos($row['block'], 'tb-')) {
				$catalog[] = ['block' => $row['block'], 'use_for' => $row['use_for']];
			}
		}

		return [
			'plan_id'             => $plan_id,
			'plan_label'          => $plan['label'],
			'workflow'            => self::workflow(),
			'rules'               => self::rules(),
			'sections'            => $sections,
			'templates_needed'    => array_values(array_filter($plan['templates'], static function ($t) {
				return isset(Bpafb_Mcp_Templates::kinds()[strtok($t, ' ')]);
			})),
			'existing_templates'  => $existing,
			'block_requirements'  => $needs,
			'plugin_requirements' => $plugins,
			'tell_the_user'       => $tell,
			'blockive_catalog'    => $catalog,
			'core_to_blockive'    => Bpafb_Mcp_Block_Guide::core_alternatives(),
			'available_plans'     => array_keys($plans),
		];
	}
}

/**
 * check-requirements
 */
class Bpafb_Mcp_Check_Requirements_Ability extends Bpafb_Mcp_Ability
{
	protected function get_slug()
	{
		return 'check-requirements';
	}

	protected function get_label()
	{
		return __('Check Site Requirements', 'blockive-premium-addon-for-block');
	}

	protected function get_description()
	{
		return __('Checks what a kind of website needs beyond Blockive (form delivery, shop, bookings, newsletter, SEO, analytics, cache, security) and reports what is ready, built in, installed but off, or missing - with links for the site owner. The MCP server never installs plugins. Read-only.', 'blockive-premium-addon-for-block');
	}

	protected function get_input_schema()
	{
		return ['type' => 'object', 'properties' => ['site_type' => ['type' => 'string']]];
	}

	public function execute($input = [])
	{
		$caps = [];
		if (!empty($input['site_type'])) {
			$plans = Bpafb_Mcp_Site_Planner::plans();
			$caps  = $plans[Bpafb_Mcp_Site_Planner::resolve_plan_id($input['site_type'])]['capabilities'];
		}
		$theme = wp_get_theme();
		return [
			'blockive'     => ['version' => BPAFB_VERSION, 'blocks' => count(Bpafb_Mcp_Block_Catalog::blockive_types()), 'disabled_blocks' => Bpafb_Mcp_Block_Catalog::disabled_blocks()],
			'wordpress'    => get_bloginfo('version'),
			'theme'        => ['name' => $theme->get('Name'), 'block_theme' => wp_is_block_theme()],
			'capabilities' => Bpafb_Mcp_Site_Planner::check_capabilities($caps),
			'forms'        => Bpafb_Mcp_Integrations::form_plugin_status(),
			'mcp'          => [
				'editing_enabled'    => Bpafb_Mcp_Module::are_mutations_enabled(),
				'publishing_allowed' => Bpafb_Mcp_Security::publishing_allowed(),
			],
			'permalinks'   => (bool) get_option('permalink_structure'),
		];
	}
}
