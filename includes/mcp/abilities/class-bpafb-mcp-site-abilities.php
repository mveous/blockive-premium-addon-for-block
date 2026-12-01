<?php
/**
 * Site information abilities. All read-only.
 *
 * @package Blockive
 */

if (!defined('ABSPATH')) {
	exit; // Exit if accessed directly.
}

/**
 * get-site-information
 */
class Bpafb_Mcp_Get_Site_Information_Ability extends Bpafb_Mcp_Ability
{
	protected function get_slug()
	{
		return 'get-site-information';
	}

	protected function get_label()
	{
		return __('Get Site Information', 'blockive-premium-addon-for-block');
	}

	protected function get_description()
	{
		return __('Site name, tagline, address, language, logo, homepage / blog page, permalink setting the WordPress menus and the theme menu locations (create or change menus with save-menu). Read-only.', 'blockive-premium-addon-for-block');
	}

	protected function get_input_schema()
	{
		return ['type' => 'object', 'properties' => new stdClass()];
	}

	public function execute($input = [])
	{
		$menus = [];
		foreach (wp_get_nav_menus() as $menu) {
			$items   = wp_get_nav_menu_items($menu->term_id);
			$menus[] = [
				'menu_id' => (int) $menu->term_id,
				'name'    => $menu->name,
				'items'   => array_map(static function ($i) {
					return $i->title . ' -> ' . $i->url;
				}, array_slice((array) $items, 0, 20)),
			];
		}
		$logo = (int) get_theme_mod('custom_logo');
		return [
			'name'          => get_bloginfo('name'),
			'tagline'       => get_bloginfo('description'),
			'url'           => home_url('/'),
			'admin_email'   => current_user_can('manage_options') ? get_option('admin_email') : '',
			'language'      => get_locale(),
			'timezone'      => wp_timezone_string(),
			'logo'          => $logo ? ['id' => $logo, 'url' => (string) wp_get_attachment_url($logo)] : null,
			'front_page'    => 'page' === get_option('show_on_front') ? (int) get_option('page_on_front') : 'latest posts',
			'posts_page'    => (int) get_option('page_for_posts'),
			'permalinks'    => (string) get_option('permalink_structure'),
			'menus'         => $menus,
			'menu_locations' => array_map(static function ($label, $slug) {
				return ['location' => $slug, 'label' => $label, 'menu_id' => (int) (get_nav_menu_locations()[$slug] ?? 0)];
			}, get_registered_nav_menus(), array_keys(get_registered_nav_menus())),
			'counts'        => ['pages' => (int) wp_count_posts('page')->publish, 'posts' => (int) wp_count_posts('post')->publish],
		];
	}
}

/**
 * get-active-theme
 */
class Bpafb_Mcp_Get_Active_Theme_Ability extends Bpafb_Mcp_Ability
{
	protected function get_slug()
	{
		return 'get-active-theme';
	}

	protected function get_label()
	{
		return __('Get Active Theme', 'blockive-premium-addon-for-block');
	}

	protected function get_description()
	{
		return __('The active theme, whether it is a block theme, and its page templates (slugs for create-page page_template, e.g. a full-width / blank template for landing pages). Blockive header / footer templates replace the theme\'s own on any theme. Read-only.', 'blockive-premium-addon-for-block');
	}

	protected function get_input_schema()
	{
		return ['type' => 'object', 'properties' => new stdClass()];
	}

	public function execute($input = [])
	{
		$theme     = wp_get_theme();
		$templates = [];
		foreach ((array) $theme->get_page_templates(null, 'page') as $file => $name) {
			$templates[] = ['slug' => $file, 'name' => $name];
		}
		if (wp_is_block_theme() && function_exists('get_block_templates')) {
			foreach (get_block_templates([], 'wp_template') as $t) {
				if (!empty($t->is_custom) || in_array($t->slug, ['page', 'blank', 'page-no-title', 'page-wide', 'page-full-width'], true)) {
					$templates[] = ['slug' => $t->slug, 'name' => $t->title];
				}
			}
		}
		return [
			'name'           => $theme->get('Name'),
			'version'        => $theme->get('Version'),
			'parent'         => $theme->parent() ? $theme->parent()->get('Name') : '',
			'block_theme'    => wp_is_block_theme(),
			'page_templates' => $templates,
			'note'           => 'For landing pages pick a full-width / no-title template if the theme has one; Blockive containers set their own widths.',
		];
	}
}

/**
 * get-active-plugins
 */
class Bpafb_Mcp_Get_Active_Plugins_Ability extends Bpafb_Mcp_Ability
{
	protected function get_slug()
	{
		return 'get-active-plugins';
	}

	protected function get_label()
	{
		return __('Get Active Plugins', 'blockive-premium-addon-for-block');
	}

	protected function get_description()
	{
		return __('Active plugins (name, version) so you know what the site can do (WooCommerce, forms, SEO...). Read-only.', 'blockive-premium-addon-for-block');
	}

	protected function get_input_schema()
	{
		return ['type' => 'object', 'properties' => new stdClass()];
	}

	public function execute($input = [])
	{
		if (!function_exists('get_plugins')) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		$out = [];
		foreach (get_plugins() as $file => $data) {
			if (is_plugin_active($file)) {
				$out[] = ['name' => $data['Name'], 'version' => $data['Version'], 'slug' => dirname($file)];
			}
		}
		return ['plugins' => $out];
	}
}

/**
 * get-post-types
 */
class Bpafb_Mcp_Get_Post_Types_Ability extends Bpafb_Mcp_Ability
{
	protected function get_slug()
	{
		return 'get-post-types';
	}

	protected function get_label()
	{
		return __('Get Post Types', 'blockive-premium-addon-for-block');
	}

	protected function get_description()
	{
		return __('Content types of the site (page, post, product, events, ...) with counts, and which ones the block tools can edit. Read-only.', 'blockive-premium-addon-for-block');
	}

	protected function get_input_schema()
	{
		return ['type' => 'object', 'properties' => new stdClass()];
	}

	public function execute($input = [])
	{
		$editable = Bpafb_Mcp_Content_Ability::content_types();
		$out      = [];
		foreach (get_post_types(['public' => true], 'objects') as $type) {
			if ('attachment' === $type->name) {
				continue;
			}
			$counts = wp_count_posts($type->name);
			$out[]  = ['name' => $type->name, 'label' => $type->label, 'published' => isset($counts->publish) ? (int) $counts->publish : 0, 'block_tools' => in_array($type->name, $editable, true), 'has_archive' => (bool) $type->has_archive];
		}
		$out[] = ['name' => Bpafb_Mcp_Templates::POST_TYPE, 'label' => 'Blockive Templates', 'published' => (int) wp_count_posts(Bpafb_Mcp_Templates::POST_TYPE)->publish, 'block_tools' => true, 'has_archive' => false];
		return ['post_types' => $out];
	}
}

/**
 * get-taxonomies
 */
class Bpafb_Mcp_Get_Taxonomies_Ability extends Bpafb_Mcp_Ability
{
	protected function get_slug()
	{
		return 'get-taxonomies';
	}

	protected function get_label()
	{
		return __('Get Taxonomies', 'blockive-premium-addon-for-block');
	}

	protected function get_description()
	{
		return __('Categories, tags and other taxonomies with their terms (ids, names, counts) - for post grids. Read-only.', 'blockive-premium-addon-for-block');
	}

	protected function get_input_schema()
	{
		return ['type' => 'object', 'properties' => ['taxonomy' => ['type' => 'string']]];
	}

	public function execute($input = [])
	{
		$only = isset($input['taxonomy']) ? sanitize_key($input['taxonomy']) : '';
		$out  = [];
		foreach (get_taxonomies(['public' => true], 'objects') as $tax) {
			if ('' !== $only && $only !== $tax->name) {
				continue;
			}
			$terms = get_terms(['taxonomy' => $tax->name, 'hide_empty' => false, 'number' => 50]);
			$out[] = [
				'name'       => $tax->name,
				'label'      => $tax->label,
				'post_types' => $tax->object_type,
				'terms'      => is_wp_error($terms) ? [] : array_map(static function ($t) {
					return ['id' => $t->term_id, 'name' => $t->name, 'slug' => $t->slug, 'count' => $t->count];
				}, $terms),
			];
		}
		return ['taxonomies' => $out];
	}
}

/**
 * get-website-capabilities
 */
class Bpafb_Mcp_Get_Website_Capabilities_Ability extends Bpafb_Mcp_Ability
{
	protected function get_slug()
	{
		return 'get-website-capabilities';
	}

	protected function get_label()
	{
		return __('Get Website Capabilities', 'blockive-premium-addon-for-block');
	}

	protected function get_description()
	{
		return __('What this connection may do here: read, edit drafts, publish (after the user\'s yes), delete, add custom CSS, upload images, manage templates. Call it when a tool says something is not allowed. Read-only.', 'blockive-premium-addon-for-block');
	}

	protected function get_input_schema()
	{
		return ['type' => 'object', 'properties' => new stdClass()];
	}

	public function execute($input = [])
	{
		$tpl = get_post_type_object(Bpafb_Mcp_Templates::POST_TYPE);
		return [
			'can_read'             => true,
			'can_edit'             => Bpafb_Mcp_Module::are_mutations_enabled() && Bpafb_Mcp_OAuth::edit_allowed(),
			'editing_switch'       => Bpafb_Mcp_Module::are_mutations_enabled() ? 'on' : 'off (site owner: Blockive Templates, MCP, "Let AI Edit Content")',
			'connection_read_only' => !Bpafb_Mcp_OAuth::edit_allowed(),
			'can_publish'          => Bpafb_Mcp_Security::publishing_allowed() && current_user_can('publish_pages'),
			'publish_rule'         => 'Only after the user says yes, with confirm_publish true.',
			'can_delete'           => current_user_can('delete_pages'),
			'delete_rule'          => 'Only after the user says yes, with confirm_delete true. Items go to the trash.',
			'can_add_custom_css'   => current_user_can('unfiltered_html'),
			'can_upload_images'    => current_user_can('upload_files'),
			'can_manage_templates' => $tpl ? current_user_can($tpl->cap->edit_posts) : false,
			'user'                 => wp_get_current_user()->user_login,
			'via'                  => Bpafb_Mcp_OAuth::via_label() ?: 'application password',
		];
	}
}

/**
 * get-global-styles
 */
class Bpafb_Mcp_Get_Global_Styles_Ability extends Bpafb_Mcp_Ability
{
	protected function get_slug()
	{
		return 'get-global-styles';
	}

	protected function get_label()
	{
		return __('Get Global Styles', 'blockive-premium-addon-for-block');
	}

	protected function get_description()
	{
		return __('The site\'s design tokens from theme.json / Global Styles: colour palette, gradients, font families and font sizes, content / wide widths, plus fonts added in Blockive Custom Fonts. Use these colours and fonts so new pages match the site. Read-only.', 'blockive-premium-addon-for-block');
	}

	protected function get_input_schema()
	{
		return ['type' => 'object', 'properties' => new stdClass()];
	}

	public function execute($input = [])
	{
		$settings = function_exists('wp_get_global_settings') ? wp_get_global_settings() : [];
		$pick     = static function ($list) {
			$out = [];
			foreach (['theme', 'custom', 'default'] as $origin) {
				if (!empty($list[$origin]) && is_array($list[$origin])) {
					foreach ($list[$origin] as $item) {
						$out[] = $item + ['origin' => $origin];
					}
				}
			}
			return $out;
		};
		$styles = function_exists('wp_get_global_styles') ? wp_get_global_styles() : [];

		$custom_fonts = [];
		foreach ((array) apply_filters('bpafb/mcp/custom_fonts', []) as $font) {
			if (is_array($font) && !empty($font['family'])) {
				$custom_fonts[$font['family']] = true;
			}
		}
		$custom_fonts = array_keys($custom_fonts);

		return [
			'palette'       => array_slice($pick($settings['color']['palette'] ?? []), 0, 40),
			'gradients'     => array_slice($pick($settings['color']['gradients'] ?? []), 0, 20),
			'font_families' => array_map(static function ($f) {
				return ['slug' => $f['slug'] ?? '', 'name' => $f['name'] ?? '', 'family' => $f['fontFamily'] ?? '', 'origin' => $f['origin']];
			}, $pick($settings['typography']['fontFamilies'] ?? [])),
			'font_sizes'    => $pick($settings['typography']['fontSizes'] ?? []),
			'layout'        => $settings['layout'] ?? [],
			'body'          => [
				'background' => $styles['color']['background'] ?? '',
				'text'       => $styles['color']['text'] ?? '',
				'font'       => $styles['typography']['fontFamily'] ?? '',
			],
			'blockive_custom_fonts' => $custom_fonts,
			'note'          => 'Blockive blocks take colours as hex / rgba values (e.g. bgColor "#4f46e5") and font families by name in their *FontFamily attributes.',
		];
	}
}
