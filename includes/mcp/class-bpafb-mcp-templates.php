<?php
/**
 * Blockive Template Builder, for the AI: list, create and configure
 * Blockive Templates (the `blockive_template` post type) - headers,
 * footers, single-post layouts, archives, search, 404, popups, loop items,
 * mega-menu dropdowns and reusable sections.
 *
 * Uses the same post meta the Template Builder's own editor panels write,
 * so a template made here opens and works exactly like one made by hand.
 *
 * @package Blockive
 */

if (!defined('ABSPATH')) {
	exit; // Exit if accessed directly.
}

class Bpafb_Mcp_Templates
{
	const POST_TYPE   = 'blockive_template';
	const META_KIND   = '_bpafb_template_kind';
	const META_RULES  = '_bpafb_display_condition_rules';
	const META_TYPE   = '_bpafb_template_type';
	const META_SCOPE  = '_bpafb_display_condition_scope';
	const META_IDS    = '_bpafb_display_condition_ids';
	const META_PRIO   = '_bpafb_template_priority';
	const META_LAYOUT = '_bpafb_header_footer_layout';

	const RULE_TYPES = ['entire_site', 'singular', 'post_type_archive', 'taxonomy_archive', 'author_archive', 'date_archive', 'search', '404', 'user_role', 'logged_in', 'logged_out'];

	/**
	 * What each kind is, how it is shown, and which blocks it must contain.
	 *
	 * @return array<string,array>
	 */
	public static function kinds()
	{
		return [
			'header'         => ['label' => 'Header', 'shown_by' => 'display conditions (usually entire_site)', 'must_contain' => 'tb-site-logo (or tb-site-title), a menu (menu / mega-menu), and usually a button', 'tip' => 'Replaces the theme header on any theme. One container row: logo left, menu center/right, CTA button right.'],
			'footer'         => ['label' => 'Footer', 'shown_by' => 'display conditions (usually entire_site)', 'must_contain' => 'about text, link columns (icon-list / tb-sitemap), contact details, social-icons, tb-copyright', 'tip' => 'Replaces the theme footer on any theme.'],
			'single'         => ['label' => 'Single post / page layout', 'shown_by' => 'post_type (e.g. "post") + scope "all" or specific ids', 'must_contain' => 'tb-post-content (the post body), usually tb-post-title, tb-featured-image, tb-post-meta', 'tip' => 'Designs how every blog post (or product, or CPT item) looks.'],
			'archive'        => ['label' => 'Archive (blog / category / tag list)', 'shown_by' => 'display conditions (post_type_archive, taxonomy_archive, author_archive, date_archive)', 'must_contain' => 'tb-page-title and tb-archive-posts', 'tip' => 'For the blog index page use the condition post_type_archive with value "post".'],
			'search'         => ['label' => 'Search results', 'shown_by' => 'condition search', 'must_contain' => 'tb-page-title, tb-search-form, tb-archive-posts', 'tip' => ''],
			'404'            => ['label' => '404 page', 'shown_by' => 'condition 404', 'must_contain' => 'a heading, tb-search-form and a button home', 'tip' => ''],
			'popup'          => ['label' => 'Popup', 'shown_by' => 'display conditions + a trigger (page_load, scroll, click, exit_intent, element, inactivity)', 'must_contain' => 'any blocks (newsletter form, offer, CTA)', 'tip' => 'Set popup.trigger_type and popup.trigger_value (seconds for page_load/inactivity, % for scroll, CSS selector for click/element).'],
			'loop-item'      => ['label' => 'Loop item (one card of a Loop Grid / Carousel)', 'shown_by' => 'placed by loop-grid / loop-carousel (templateId)', 'must_contain' => 'tb-featured-image, tb-post-title, tb-post-excerpt / tb-post-meta', 'tip' => 'Build the card, then insert a loop-grid with templateId = this template id.'],
			'mega-menu-item' => ['label' => 'Mega menu dropdown', 'shown_by' => 'placed by a mega-menu item (templateId)', 'must_contain' => 'any blocks (columns of links, images)', 'tip' => ''],
			'section'        => ['label' => 'Reusable section', 'shown_by' => 'placed by the "template" block (templateId)', 'must_contain' => 'any blocks', 'tip' => 'Edit once, updates everywhere it is placed.'],
		];
	}

	/**
	 * @param string $kind
	 * @return bool Whether the kind uses rule-based display conditions.
	 */
	public static function uses_rules($kind)
	{
		return in_array($kind, ['header', 'footer', 'archive', 'search', '404', 'popup'], true);
	}

	/**
	 * Turns loose input into stored rules. Accepts objects
	 * {type, value, postType} or strings: "entire_site", "search", "404",
	 * "logged_in", "singular" (all singular), "singular:page" (all pages),
	 * "singular:page:12" (one page), "post_type_archive:post",
	 * "taxonomy_archive:category" or "taxonomy_archive:category:5",
	 * "author_archive", "user_role:administrator".
	 *
	 * @param mixed    $conditions
	 * @param string[] $warnings
	 * @return array[]
	 */
	public static function normalize_rules($conditions, array &$warnings)
	{
		$rules = [];
		foreach ((array) $conditions as $c) {
			if (is_string($c)) {
				$parts = explode(':', trim($c));
				$type  = sanitize_key($parts[0]);
				$rule  = ['type' => $type, 'value' => ''];
				if ('singular' === $type) {
					$rule['postType'] = isset($parts[1]) ? sanitize_key($parts[1]) : '';
					$rule['value']    = isset($parts[2]) ? (string) absint($parts[2]) : '';
				} elseif ('taxonomy_archive' === $type) {
					$rule['value'] = isset($parts[1]) ? sanitize_key($parts[1]) . (isset($parts[2]) ? ':' . absint($parts[2]) : '') : '';
				} elseif (isset($parts[1])) {
					$rule['value'] = sanitize_text_field($parts[1]);
				}
			} elseif (is_array($c)) {
				$rule = [
					'type'  => isset($c['type']) ? sanitize_key($c['type']) : '',
					'value' => isset($c['value']) ? sanitize_text_field((string) $c['value']) : '',
				];
				if ('singular' === $rule['type']) {
					$rule['postType'] = isset($c['postType']) ? sanitize_key($c['postType']) : (isset($c['post_type']) ? sanitize_key($c['post_type']) : '');
				}
			} else {
				continue;
			}
			if ('404' === $rule['type'] || in_array($rule['type'], self::RULE_TYPES, true)) {
				$rules[] = $rule;
			} else {
				$warnings[] = sprintf('Unknown condition "%s" skipped. Use: %s.', $rule['type'], implode(', ', self::RULE_TYPES));
			}
		}
		return $rules;
	}

	/**
	 * @param WP_Post $post
	 * @return array
	 */
	public static function describe(WP_Post $post)
	{
		$kind = (string) get_post_meta($post->ID, self::META_KIND, true);
		$kind = '' === $kind ? 'single' : $kind;
		$row  = [
			'template_id' => $post->ID,
			'title'       => $post->post_title,
			'kind'        => $kind,
			'status'      => $post->post_status,
			'edit_url'    => get_edit_post_link($post->ID, 'raw'),
			'is_live'     => 'publish' === $post->post_status,
			'modified'    => $post->post_modified,
		];
		if (self::uses_rules($kind)) {
			$rules = get_post_meta($post->ID, self::META_RULES, true);
			$rules = is_array($rules) ? $rules : [];
			if (empty($rules) && in_array($kind, ['header', 'footer'], true)) {
				$rules = [['type' => 'entire_site', 'value' => '']];
			}
			$row['conditions'] = $rules;
		} elseif ('single' === $kind) {
			$row['post_type'] = (string) get_post_meta($post->ID, self::META_TYPE, true) ?: 'post';
			$row['scope']     = (string) get_post_meta($post->ID, self::META_SCOPE, true) ?: 'specific';
			$row['ids']       = array_map('intval', (array) get_post_meta($post->ID, self::META_IDS, true));
		}
		$row['priority'] = (int) get_post_meta($post->ID, self::META_PRIO, true);
		if ('popup' === $kind) {
			$row['popup'] = [
				'trigger_type'  => (string) get_post_meta($post->ID, '_bpafb_popup_trigger_type', true),
				'trigger_value' => (string) get_post_meta($post->ID, '_bpafb_popup_trigger_value', true),
				'frequency'     => (string) get_post_meta($post->ID, '_bpafb_popup_frequency', true),
			];
		}
		return $row;
	}

	/**
	 * @param string $kind   Kind filter, '' for all.
	 * @param string $status any|publish|draft
	 * @return array[]
	 */
	public static function list_templates($kind = '', $status = 'any')
	{
		$args = [
			'post_type'      => self::POST_TYPE,
			'post_status'    => 'any' === $status ? ['publish', 'draft', 'pending', 'private', 'future'] : $status,
			'posts_per_page' => 100,
			'orderby'        => 'modified',
			'order'          => 'DESC',
			'no_found_rows'  => true,
		];
		if ('' !== $kind) {
			$args['meta_query'] = 'single' === $kind // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- small admin-only list.
				? ['relation' => 'OR', ['key' => self::META_KIND, 'value' => 'single'], ['key' => self::META_KIND, 'compare' => 'NOT EXISTS'], ['key' => self::META_KIND, 'value' => '']]
				: [['key' => self::META_KIND, 'value' => $kind]];
		}
		return array_map([__CLASS__, 'describe'], get_posts($args));
	}

	/**
	 * Saves kind, conditions and options on a template.
	 *
	 * @param int      $id
	 * @param string   $kind
	 * @param array    $args     conditions, post_type, scope, ids, priority, popup, width.
	 * @param string[] $warnings
	 */
	public static function save_settings($id, $kind, array $args, array &$warnings)
	{
		update_post_meta($id, self::META_KIND, $kind);

		if (self::uses_rules($kind)) {
			$conditions = isset($args['conditions']) ? $args['conditions'] : null;
			if (null === $conditions) {
				$defaults   = ['header' => ['entire_site'], 'footer' => ['entire_site'], 'search' => ['search'], '404' => ['404'], 'archive' => ['post_type_archive:post'], 'popup' => ['entire_site']];
				$conditions = $defaults[$kind];
			}
			update_post_meta($id, self::META_RULES, self::normalize_rules($conditions, $warnings));
		}

		if ('single' === $kind) {
			$type = isset($args['post_type']) ? sanitize_key($args['post_type']) : (string) get_post_meta($id, self::META_TYPE, true);
			if ('' === $type || !post_type_exists($type)) {
				$type = 'post';
			}
			update_post_meta($id, self::META_TYPE, $type);
			$ids   = isset($args['ids']) ? array_values(array_filter(array_map('absint', (array) $args['ids']))) : [];
			$scope = isset($args['scope']) && 'specific' === $args['scope'] ? 'specific' : (empty($ids) ? 'all' : 'specific');
			update_post_meta($id, self::META_SCOPE, $scope);
			update_post_meta($id, self::META_IDS, $ids);
		}

		if (isset($args['priority'])) {
			update_post_meta($id, self::META_PRIO, (int) $args['priority']);
		}

		if (in_array($kind, ['header', 'footer'], true) && !empty($args['width'])) {
			$width = in_array($args['width'], ['full', 'content', 'wide', 'custom'], true) ? $args['width'] : 'full';
			$value = ['width' => $width];
			if ('custom' === $width && !empty($args['custom_width'])) {
				$value['customWidth'] = (int) $args['custom_width'];
			}
			update_post_meta($id, self::META_LAYOUT, $value);
		}

		if ('popup' === $kind && !empty($args['popup']) && is_array($args['popup'])) {
			$p     = $args['popup'];
			$types = class_exists('Bpafb_Pro_Popup_Builder') ? Bpafb_Pro_Popup_Builder::TRIGGER_TYPES : ['page_load', 'scroll', 'click', 'exit_intent', 'element', 'inactivity'];
			if (!empty($p['trigger_type']) && in_array($p['trigger_type'], $types, true)) {
				update_post_meta($id, '_bpafb_popup_trigger_type', $p['trigger_type']);
			}
			if (isset($p['trigger_value'])) {
				update_post_meta($id, '_bpafb_popup_trigger_value', sanitize_text_field((string) $p['trigger_value']));
			}
			if (!empty($p['frequency']) && in_array($p['frequency'], ['always', 'session', 'days'], true)) {
				update_post_meta($id, '_bpafb_popup_frequency', $p['frequency']);
			}
			if (isset($p['frequency_days'])) {
				update_post_meta($id, '_bpafb_popup_frequency_days', absint($p['frequency_days']));
			}
		}
	}

	/**
	 * Checks a template's content holds what its kind needs.
	 *
	 * @param string $kind
	 * @param array  $blocks Parsed blocks.
	 * @return string[] Warnings.
	 */
	public static function check_content($kind, array $blocks)
	{
		$names = [];
		Bpafb_Mcp_Block_Tree::walk($blocks, static function ($block) use (&$names) {
			if (!empty($block['blockName'])) {
				$names[Bpafb_Mcp_Block_Catalog::short_name($block['blockName'])] = true;
			}
		});
		$need = [
			'single'  => ['tb-post-content'],
			'archive' => ['tb-archive-posts'],
			'search'  => ['tb-archive-posts'],
			'header'  => [],
			'footer'  => [],
		];
		$out = [];
		foreach (isset($need[$kind]) ? $need[$kind] : [] as $block) {
			if (!isset($names[$block])) {
				$out[] = sprintf('The %s template should contain "%s", otherwise the real content is not shown.', $kind, $block);
			}
		}
		if ('header' === $kind && !isset($names['tb-site-logo']) && !isset($names['tb-site-title'])) {
			$out[] = 'The header has no tb-site-logo or tb-site-title.';
		}
		if ('header' === $kind && !isset($names['menu']) && !isset($names['mega-menu']) && !isset($names['icon-list'])) {
			$out[] = 'The header has no menu (menu / mega-menu).';
		}
		if ('footer' === $kind && !isset($names['tb-copyright'])) {
			$out[] = 'The footer has no tb-copyright line.';
		}
		return $out;
	}
}
