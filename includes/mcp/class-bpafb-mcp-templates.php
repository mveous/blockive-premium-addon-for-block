<?php
/**
 * Blockive Template Builder, for the AI: list, create and configure
 * Blockive Templates (the `blockive_template` post type) - headers,
 * footers and single-post layouts. Blockive Pro adds more kinds through
 * the `bpafb/mcp/template_kinds` filter.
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
		$kinds = [
			'header' => ['label' => 'Header', 'shown_by' => 'the entire site', 'must_contain' => 'core/site-logo (or core/site-title), a core/navigation menu, and usually a button', 'tip' => 'Replaces the theme header on any theme. One container row: logo left, menu center/right, CTA button right.'],
			'footer' => ['label' => 'Footer', 'shown_by' => 'the entire site', 'must_contain' => 'about text, link columns (core/list), contact details, social-icons and a copyright line', 'tip' => 'Replaces the theme footer on any theme.'],
			'single' => ['label' => 'Single post / page layout', 'shown_by' => 'post_type ("post" or "page"), all items of that type', 'must_contain' => 'tb-post-content (the post body), usually tb-post-title, tb-featured-image, tb-post-meta', 'tip' => 'Designs how every blog post (or every page) looks.'],
		];

		/**
		 * Template kinds the AI may create. Blockive Pro adds archive,
		 * search, 404, popup, loop items and more.
		 *
		 * @param array<string,array> $kinds
		 */
		return (array) apply_filters('bpafb/mcp/template_kinds', $kinds);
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
			$allowed = (array) apply_filters('bpafb_free_template_types', Bpafb_Template_Post_Type::FREE_TEMPLATE_TYPES);
			if ('' === $type || !post_type_exists($type) || !in_array($type, $allowed, true)) {
				if ('' !== $type && 'post' !== $type) {
					$warnings[] = sprintf('Single templates can target only: %s. Used "post".', implode(', ', $allowed));
				}
				$type = 'post';
			}
			update_post_meta($id, self::META_TYPE, $type);
			$ids   = isset($args['ids']) ? array_values(array_filter(array_map('absint', (array) $args['ids']))) : [];
			$scope = isset($args['scope']) && 'specific' === $args['scope'] ? 'specific' : (empty($ids) ? 'all' : 'specific');
			if ('specific' === $scope && !Bpafb_Template_Display_Conditions::is_specific_scope_enabled()) {
				$warnings[] = 'This template applies to all items of its post type (choosing specific posts needs Blockive Pro).';
				$scope = 'all';
				$ids   = [];
			}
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

		/**
		 * Lets Blockive Pro save the settings of its own template kinds
		 * (popup triggers and so on).
		 *
		 * @param int      $id
		 * @param string   $kind
		 * @param array    $args
		 */
		do_action('bpafb/mcp/save_template_settings', $id, $kind, $args);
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
		$has_any = static function (array $list) use ($names) {
			foreach ($list as $block) {
				if (isset($names[$block])) {
					return true;
				}
			}
			return false;
		};
		if ('header' === $kind && !$has_any(['tb-site-logo', 'tb-site-title', 'core/site-logo', 'core/site-title'])) {
			$out[] = 'The header has no site logo or site title (core/site-logo / core/site-title).';
		}
		if ('header' === $kind && !$has_any(['menu', 'mega-menu', 'icon-list', 'core/navigation'])) {
			$out[] = 'The header has no menu (core/navigation).';
		}
		return $out;
	}
}
