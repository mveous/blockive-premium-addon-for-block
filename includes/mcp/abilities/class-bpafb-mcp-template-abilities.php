<?php
/**
 * Blockive Template Builder abilities.
 *
 * @package Blockive
 */

if (!defined('ABSPATH')) {
	exit; // Exit if accessed directly.
}

/**
 * list-templates
 */
class Bpafb_Mcp_List_Templates_Ability extends Bpafb_Mcp_Content_Ability
{
	protected function get_slug()
	{
		return 'list-templates';
	}

	protected function get_label()
	{
		return __('List Blockive Templates', 'blockive-premium-addon-for-block');
	}

	protected function get_description()
	{
		return __('Lists Blockive Templates (header, footer, single, archive, search, 404, popup, loop-item, mega-menu-item, section) with their display conditions and status, plus what every kind is for and must contain. Check this before creating a header or footer so you do not make duplicates. Read-only.', 'blockive-premium-addon-for-block');
	}

	protected function get_input_schema()
	{
		return [
			'type'       => 'object',
			'properties' => [
				'kind'   => ['type' => 'string', 'enum' => array_merge([''], array_keys(Bpafb_Mcp_Templates::kinds())), 'default' => ''],
				'status' => ['type' => 'string', 'enum' => ['any', 'publish', 'draft'], 'default' => 'any'],
			],
		];
	}

	public function execute($input = [])
	{
		$kind = isset($input['kind']) ? sanitize_key($input['kind']) : '';
		return [
			'templates'       => Bpafb_Mcp_Templates::list_templates($kind, isset($input['status']) ? sanitize_key($input['status']) : 'any'),
			'kinds'           => Bpafb_Mcp_Templates::kinds(),
			'condition_types' => Bpafb_Mcp_Templates::RULE_TYPES,
			'note'            => 'Templates only show on the site once published. Header / footer replace the theme\'s own on block and classic themes.',
		];
	}
}

/**
 * create-template
 */
class Bpafb_Mcp_Create_Template_Ability extends Bpafb_Mcp_Content_Ability
{
	protected function get_slug()
	{
		return 'create-template';
	}

	protected function get_label()
	{
		return __('Create Blockive Template', 'blockive-premium-addon-for-block');
	}

	protected function get_description()
	{
		return __('Creates a Blockive Template (draft) of any kind - header, footer, single (post layout), archive, search, 404, popup, loop-item, mega-menu-item, section - with its display conditions, and optionally fills it with "blocks" right away. Conditions: ["entire_site"], ["singular:page"], ["post_type_archive:post"], ["taxonomy_archive:category"], ["search"], ["404"], ["logged_in"], ["user_role:administrator"]. Single templates use post_type (+ ids). Template Builder blocks (tb-site-logo, tb-post-title, tb-post-content, tb-archive-posts, tb-copyright, ...) belong here.', 'blockive-premium-addon-for-block');
	}

	protected function get_input_schema()
	{
		return [
			'type'       => 'object',
			'required'   => ['kind', 'title'],
			'properties' => [
				'kind'         => ['type' => 'string', 'enum' => array_keys(Bpafb_Mcp_Templates::kinds())],
				'title'        => ['type' => 'string'],
				'conditions'   => ['type' => 'array', 'items' => ['type' => ['string', 'object']], 'description' => 'Display conditions (header, footer, archive, search, 404, popup). Default: entire_site for header/footer/popup.'],
				'post_type'    => ['type' => 'string', 'description' => 'For kind "single": the post type it designs (post, page, product, ...).'],
				'ids'          => ['type' => 'array', 'items' => ['type' => 'integer'], 'description' => 'For kind "single": only these posts (empty = all of the type).'],
				'priority'     => ['type' => 'integer', 'description' => 'Lower wins when two templates match equally.'],
				'width'        => ['type' => 'string', 'enum' => ['full', 'content', 'wide', 'custom'], 'description' => 'Header / footer width.'],
				'custom_width' => ['type' => 'integer'],
				'popup'        => ['type' => 'object', 'description' => '{"trigger_type":"page_load|scroll|click|exit_intent|element|inactivity","trigger_value":"5","frequency":"always|session|days","frequency_days":7}'],
				'blocks'       => ['type' => 'array', 'items' => self::node_schema()],
				'status'       => ['type' => 'string', 'enum' => ['draft', 'publish'], 'default' => 'draft'],
				'confirm_publish' => ['type' => 'boolean'],
			],
		];
	}

	protected function get_annotations()
	{
		return $this->write_annotations();
	}

	public function check_permission()
	{
		$obj = get_post_type_object(Bpafb_Mcp_Templates::POST_TYPE);
		return $obj ? current_user_can($obj->cap->create_posts) : current_user_can('edit_pages');
	}

	public function execute($input = [])
	{
		$kind  = isset($input['kind']) ? sanitize_key($input['kind']) : '';
		$kinds = Bpafb_Mcp_Templates::kinds();
		if (!isset($kinds[$kind])) {
			return $this->bad_request(sprintf('kind must be one of: %s.', implode(', ', array_keys($kinds))));
		}
		if ('single' !== $kind && class_exists('Bpafb_Pro_Template_Kinds') && !Bpafb_Pro_Template_Kinds::is_kind_available($kind)) {
			return $this->bad_request(__('The blocks that place this kind are turned off in Site Tools, Element Manager.', 'blockive-premium-addon-for-block'));
		}
		$status = isset($input['status']) ? sanitize_key($input['status']) : 'draft';
		$gate   = Bpafb_Mcp_Security::check_publish($status, $input);
		if (is_wp_error($gate)) {
			return $gate;
		}

		$warnings = [];
		$blocks   = [];
		if (!empty($input['blocks'])) {
			Bpafb_Mcp_Block_Tree::begin();
			$blocks = Bpafb_Mcp_Block_Tree::build((array) $input['blocks'], $warnings, ['post_type' => Bpafb_Mcp_Templates::POST_TYPE]);
			if (is_wp_error($blocks)) {
				return $blocks;
			}
		}

		$existing = [];
		if (in_array($kind, ['header', 'footer'], true)) {
			$existing = Bpafb_Mcp_Templates::list_templates($kind);
		}

		$id = wp_insert_post([
			'post_type'    => Bpafb_Mcp_Templates::POST_TYPE,
			'post_title'   => sanitize_text_field($input['title'] ?? ucfirst($kind)),
			'post_status'  => $status,
			'post_content' => wp_slash(Bpafb_Mcp_Block_Tree::serialize($blocks)),
		], true);
		if (is_wp_error($id)) {
			return $id;
		}
		Bpafb_Mcp_Templates::save_settings($id, $kind, $input, $warnings);
		Bpafb_Mcp_Editor_Heal::mark($id);

		if ($existing) {
			$warnings[] = sprintf('There are already %d %s template(s) (%s). The one with the more specific condition / lower priority wins; unpublish the old one if this replaces it.', count($existing), $kind, implode(', ', wp_list_pluck($existing, 'template_id')));
		}

		$post   = get_post($id);
		$result = $this->save_blocks($post, $blocks, $warnings, [
			'template_id' => $id,
			'template'    => Bpafb_Mcp_Templates::describe($post),
			'needs'       => $kinds[$kind]['must_contain'],
			'next'        => empty($blocks)
				? 'Fill it with save-page (post_id = template_id). It is a draft and shows on the site once published (publish-content, after the user says yes).'
				: 'It is a draft and shows on the site once published (publish-content, after the user says yes).',
		]);
		return $result;
	}
}

/**
 * update-template
 */
class Bpafb_Mcp_Update_Template_Ability extends Bpafb_Mcp_Content_Ability
{
	protected function get_slug()
	{
		return 'update-template';
	}

	protected function get_label()
	{
		return __('Update Blockive Template Settings', 'blockive-premium-addon-for-block');
	}

	protected function get_description()
	{
		return __('Changes a Blockive Template\'s title, display conditions, single-template post type / ids, priority, header/footer width or popup trigger. Content is edited with save-page and the block tools.', 'blockive-premium-addon-for-block');
	}

	protected function get_input_schema()
	{
		return [
			'type'       => 'object',
			'required'   => ['template_id'],
			'properties' => [
				'template_id'  => ['type' => 'integer'],
				'title'        => ['type' => 'string'],
				'conditions'   => ['type' => 'array', 'items' => ['type' => ['string', 'object']]],
				'post_type'    => ['type' => 'string'],
				'ids'          => ['type' => 'array', 'items' => ['type' => 'integer']],
				'priority'     => ['type' => 'integer'],
				'width'        => ['type' => 'string', 'enum' => ['full', 'content', 'wide', 'custom']],
				'custom_width' => ['type' => 'integer'],
				'popup'        => ['type' => 'object'],
			],
		];
	}

	protected function get_annotations()
	{
		return $this->write_annotations();
	}

	public function execute($input = [])
	{
		$post = $this->editable_post($input['template_id'] ?? 0, [Bpafb_Mcp_Templates::POST_TYPE]);
		if (is_wp_error($post)) {
			return $post;
		}
		if (!empty($input['title'])) {
			wp_update_post(['ID' => $post->ID, 'post_title' => sanitize_text_field($input['title'])]);
		}
		$kind     = (string) get_post_meta($post->ID, Bpafb_Mcp_Templates::META_KIND, true);
		$kind     = '' === $kind ? 'single' : $kind;
		$warnings = [];
		Bpafb_Mcp_Templates::save_settings($post->ID, $kind, $input, $warnings);
		return ['status' => 'success', 'warnings' => $warnings, 'template' => Bpafb_Mcp_Templates::describe(get_post($post->ID))];
	}
}

/**
 * create-header-footer: a shortcut with a ready starting layout.
 */
class Bpafb_Mcp_Create_Header_Footer_Ability extends Bpafb_Mcp_Content_Ability
{
	protected function get_slug()
	{
		return 'create-header-footer';
	}

	protected function get_label()
	{
		return __('Create Header / Footer', 'blockive-premium-addon-for-block');
	}

	protected function get_description()
	{
		return __('Creates the site header or footer as a Blockive Template (shown on the entire site once published, on any theme). With starter true it is pre-filled: header = site logo + menu (links you pass in menu_items) + a button; footer = about text, link list, contact list, social icons, copyright. Adjust it afterwards with the block tools. Returns header_footer_id.', 'blockive-premium-addon-for-block');
	}

	protected function get_input_schema()
	{
		return [
			'type'       => 'object',
			'required'   => ['type'],
			'properties' => [
				'type'        => ['type' => 'string', 'enum' => ['header', 'footer']],
				'title'       => ['type' => 'string'],
				'starter'     => ['type' => 'boolean', 'default' => true],
				'menu_items'  => ['type' => 'array', 'items' => ['type' => 'object'], 'description' => '[{"title":"Home","link":"/"},{"title":"Pricing","link":"#pricing"}]'],
				'button'      => ['type' => 'object', 'description' => '{"text":"Get started","url":"#contact"}'],
				'about'       => ['type' => 'string', 'description' => 'Footer: one or two sentences about the business.'],
				'contact'     => ['type' => 'array', 'items' => ['type' => 'string'], 'description' => 'Footer: real phone / email / address lines.'],
				'colors'      => ['type' => 'object', 'description' => '{"background":"#0f172a","text":"#e2e8f0","accent":"#4f46e5"}'],
				'conditions'  => ['type' => 'array', 'items' => ['type' => ['string', 'object']]],
				'blocks'      => ['type' => 'array', 'items' => self::node_schema(), 'description' => 'Your own content instead of the starter.'],
			],
		];
	}

	protected function get_annotations()
	{
		return $this->write_annotations();
	}

	public function check_permission()
	{
		$obj = get_post_type_object(Bpafb_Mcp_Templates::POST_TYPE);
		return $obj ? current_user_can($obj->cap->create_posts) : current_user_can('edit_pages');
	}

	/**
	 * @param array $input
	 * @return array[] Nodes.
	 */
	private function starter($input)
	{
		$type   = $input['type'];
		$colors = isset($input['colors']) && is_array($input['colors']) ? $input['colors'] : [];
		$bg     = isset($colors['background']) ? $colors['background'] : ('header' === $type ? '#ffffff' : '#0f172a');
		$text   = isset($colors['text']) ? $colors['text'] : ('header' === $type ? '#0f172a' : '#cbd5e1');
		$accent = isset($colors['accent']) ? $colors['accent'] : '#4f46e5';
		$items  = [];
		foreach ((array) ($input['menu_items'] ?? []) as $i => $item) {
			$item    = (array) $item;
			$items[] = ['id' => (string) ($i + 1), 'title' => sanitize_text_field($item['title'] ?? ('Item ' . ($i + 1))), 'link' => esc_url_raw($item['link'] ?? '#'), 'linkNewTab' => false, 'hasDropdown' => false, 'templateId' => 0];
		}
		if (empty($items)) {
			foreach (get_pages(['number' => 5, 'sort_column' => 'menu_order']) as $i => $page) {
				$items[] = ['id' => (string) ($i + 1), 'title' => $page->post_title, 'link' => get_permalink($page), 'linkNewTab' => false, 'hasDropdown' => false, 'templateId' => 0];
			}
		}

		if ('header' === $type) {
			$button = isset($input['button']) && is_array($input['button']) ? $input['button'] : ['text' => __('Contact us', 'blockive-premium-addon-for-block'), 'url' => '#contact'];
			$logo   = get_theme_mod('custom_logo') ? ['block' => 'tb-site-logo', 'attrs' => ['width' => 140]] : ['block' => 'tb-site-title', 'attrs' => ['tagName' => 'p', 'textColor' => $text]];
			return [[
				'block' => 'container',
				'attrs' => ['contentWidth' => 'boxed', 'direction' => 'row', 'alignItems' => 'center', 'justifyContent' => 'space-between', 'wrap' => 'wrap', 'gap' => 16, 'bpafbContainerBgColor' => $bg, 'bpafbContainerPaddingTop' => 16, 'bpafbContainerPaddingBottom' => 16, 'bpafbContainerPaddingLeft' => 20, 'bpafbContainerPaddingRight' => 20],
				'inner' => [
					$logo,
					['block' => 'mega-menu', 'attrs' => ['items' => $items, 'itemColor' => $text, 'itemHoverColor' => $accent]],
					['block' => 'button', 'attrs' => ['text' => sanitize_text_field($button['text'] ?? 'Contact us'), 'url' => esc_url_raw($button['url'] ?? '#contact'), 'bgColor' => $accent, 'textColor' => '#ffffff', 'borderRadius' => 8, 'alignment' => 'right']],
				],
			]];
		}

		$links = [];
		foreach ($items as $item) {
			$links[] = ['text' => $item['title'], 'icon' => 'fa-solid fa-angle-right', 'url' => $item['link'], 'newTab' => false];
		}
		$contact = [];
		$icons   = ['fa-solid fa-phone', 'fa-solid fa-envelope', 'fa-solid fa-location-dot'];
		foreach ((array) ($input['contact'] ?? []) as $i => $line) {
			$line      = sanitize_text_field($line);
			$url       = is_email($line) ? 'mailto:' . $line : (preg_match('/^\+?[\d\s()-]{6,}$/', $line) ? 'tel:' . preg_replace('/[^\d+]/', '', $line) : '');
			$contact[] = ['text' => $line, 'icon' => is_email($line) ? $icons[1] : ('' !== $url ? $icons[0] : $icons[2]), 'url' => $url, 'newTab' => false];
		}
		$column = static function ($title, array $inner) use ($text) {
			return ['block' => 'container', 'attrs' => ['contentWidth' => 'full', 'direction' => 'column', 'gap' => 12, 'containerWidth' => 31, 'containerWidthUnit' => '%'], 'inner' => array_merge([['block' => 'heading', 'attrs' => ['content' => $title, 'level' => 4, 'bpafbContainerMarginBottom' => 4]]], $inner)];
		};
		return [[
			'block' => 'container',
			'attrs' => ['contentWidth' => 'boxed', 'direction' => 'column', 'gap' => 32, 'bpafbContainerBgColor' => $bg, 'bpafbContainerPaddingTop' => 56, 'bpafbContainerPaddingBottom' => 28, 'bpafbContainerPaddingLeft' => 20, 'bpafbContainerPaddingRight' => 20],
			'inner' => [
				['block' => 'container', 'attrs' => ['contentWidth' => 'full', 'direction' => 'row', 'wrap' => 'wrap', 'gap' => 32, 'justifyContent' => 'space-between', 'directionMobile' => 'column'], 'inner' => [
					$column(get_bloginfo('name'), [['block' => 'core/paragraph', 'attrs' => ['content' => esc_html($input['about'] ?? get_bloginfo('description'))]], ['block' => 'social-icons', 'attrs' => ['alignment' => 'left']]]),
					$column(__('Links', 'blockive-premium-addon-for-block'), [['block' => 'icon-list', 'attrs' => ['items' => $links ?: [['text' => 'Home', 'icon' => 'fa-solid fa-angle-right', 'url' => '/', 'newTab' => false]], 'textColor' => $text, 'iconColor' => $accent]]]),
					$column(__('Contact', 'blockive-premium-addon-for-block'), [['block' => 'icon-list', 'attrs' => ['items' => $contact ?: [['text' => get_option('admin_email'), 'icon' => 'fa-solid fa-envelope', 'url' => 'mailto:' . get_option('admin_email'), 'newTab' => false]], 'textColor' => $text, 'iconColor' => $accent]]]),
				]],
				['block' => 'core/separator', 'attrs' => []],
				['block' => 'tb-copyright', 'attrs' => ['content' => '© {year} {site_title}. ' . __('All rights reserved.', 'blockive-premium-addon-for-block'), 'textAlign' => 'center', 'textColor' => $text]],
			],
		]];
	}

	public function execute($input = [])
	{
		$type = isset($input['type']) && 'footer' === $input['type'] ? 'footer' : 'header';
		$args = [
			'kind'       => $type,
			'title'      => !empty($input['title']) ? $input['title'] : ('header' === $type ? __('Site Header', 'blockive-premium-addon-for-block') : __('Site Footer', 'blockive-premium-addon-for-block')),
			'conditions' => isset($input['conditions']) ? $input['conditions'] : ['entire_site'],
			'status'     => 'draft',
		];
		if (!empty($input['blocks'])) {
			$args['blocks'] = $input['blocks'];
		} elseif (!isset($input['starter']) || $input['starter']) {
			$args['blocks'] = $this->starter(['type' => $type] + $input);
		}
		$creator = new Bpafb_Mcp_Create_Template_Ability();
		$result  = $creator->execute($args);
		if (is_array($result) && isset($result['template_id'])) {
			$result['header_footer_id'] = $result['template_id'];
			if (empty($input['contact']) && 'footer' === $type) {
				$result['warnings'][] = 'The footer contact list uses the admin email as a placeholder. Ask the user for the real phone / email / address and update it.';
			}
			$result['warnings'][] = 'Social icons link to "#" until the user gives profile URLs.';
		}
		return $result;
	}
}
