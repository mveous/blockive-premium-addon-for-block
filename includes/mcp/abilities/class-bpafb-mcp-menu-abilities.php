<?php
/**
 * Menu abilities: create or update a WordPress menu (Appearance, Menus).
 *
 * @package Blockive
 */

if (!defined('ABSPATH')) {
	exit; // Exit if accessed directly.
}

/**
 * save-menu
 */
class Bpafb_Mcp_Save_Menu_Ability extends Bpafb_Mcp_Ability
{
	const MAX_ITEMS = 60;
	const MAX_DEPTH = 3;

	protected function get_slug()
	{
		return 'save-menu';
	}

	protected function get_label()
	{
		return __('Save Menu', 'blockive-premium-addon-for-block');
	}

	protected function get_description()
	{
		return __('Creates a WordPress menu, or replaces the items of an existing one (menu_id, or the same name), and can show it in a theme menu location. Each item is a page (page_id, the link follows the page) or a custom link (url), with optional children for dropdowns. Use the pages you built, so the menu links to them. Existing items of that menu are replaced, so read get-site-information first and keep what the user still wants.', 'blockive-premium-addon-for-block');
	}

	protected function get_input_schema()
	{
		$item = [
			'type'       => 'object',
			'properties' => [
				'title'    => ['type' => 'string', 'description' => 'Label. Optional for pages (the page title is used).'],
				'page_id'  => ['type' => 'integer', 'description' => 'A page or post id. Use this for pages on this site.'],
				'url'      => ['type' => 'string', 'description' => 'A custom link: full URL, "/path" or "#section".'],
				'new_tab'  => ['type' => 'boolean'],
				'children' => ['type' => 'array', 'items' => ['type' => 'object'], 'description' => 'Dropdown items, same shape (up to 3 levels).'],
			],
		];

		return [
			'type'       => 'object',
			'required'   => ['items'],
			'properties' => [
				'menu_id'  => ['type' => 'integer', 'description' => 'Menu to update. Omit to find the menu by name, or create it.'],
				'name'     => ['type' => 'string', 'description' => 'Menu name, e.g. "Main menu". Required when menu_id is omitted.'],
				'items'    => ['type' => 'array', 'items' => $item, 'minItems' => 1, 'maxItems' => self::MAX_ITEMS],
				'location' => ['type' => 'string', 'description' => 'Theme menu location to show it in (see get-site-information menu_locations), e.g. "primary".'],
			],
		];
	}

	protected function get_annotations()
	{
		return $this->write_annotations(true);
	}

	public function check_permission()
	{
		return current_user_can('edit_theme_options');
	}

	public function execute($input = [])
	{
		$items = isset($input['items']) && is_array($input['items']) ? $input['items'] : [];
		if (empty($items)) {
			return $this->bad_request(__('Give at least one menu item.', 'blockive-premium-addon-for-block'));
		}
		if ($this->count_items($items) > self::MAX_ITEMS) {
			/* translators: %d: maximum number of menu items. */
			return $this->bad_request(sprintf(__('A menu can have at most %d items.', 'blockive-premium-addon-for-block'), self::MAX_ITEMS));
		}

		$menu = $this->find_or_create_menu($input);
		if (is_wp_error($menu)) {
			return $menu;
		}
		$menu_id = (int) $menu['id'];

		$warnings = [];
		if (!$menu['created']) {
			foreach ((array) wp_get_nav_menu_items($menu_id, ['post_status' => 'any']) as $old) {
				wp_delete_post($old->ID, true);
			}
		}
		$position = 0;
		$added    = $this->add_items($menu_id, $items, 0, 1, $position, $warnings);

		$location = isset($input['location']) ? sanitize_key($input['location']) : '';
		$available = get_registered_nav_menus();
		if ('' !== $location) {
			if (isset($available[$location])) {
				$locations              = get_nav_menu_locations();
				$locations[$location] = $menu_id;
				set_theme_mod('nav_menu_locations', $locations);
			} else {
				$warnings[] = $available
					? sprintf('The theme has no "%s" menu location. Locations: %s.', $location, implode(', ', array_keys($available)))
					: 'This theme has no classic menu locations (block themes place menus with the Navigation block).';
				$location = '';
			}
		}

		return [
			'status'          => 'success',
			'menu_id'         => $menu_id,
			'name'            => $menu['name'],
			'created'         => $menu['created'],
			'items'           => $added,
			'location'        => $location,
			'menu_locations'  => $available,
			'warnings'        => $warnings,
			'next'            => 'To show it in the Blockive header, pass menu_id to create-header-footer, or add core/navigation-link items with the same links.',
		];
	}

	/**
	 * @param array $input
	 * @return array|WP_Error {id, name, created}
	 */
	private function find_or_create_menu(array $input)
	{
		if (!empty($input['menu_id'])) {
			$menu = wp_get_nav_menu_object((int) $input['menu_id']);
			if (!$menu) {
				return $this->not_found(__('No menu with that menu_id. Use get-site-information to list menus.', 'blockive-premium-addon-for-block'));
			}
			return ['id' => (int) $menu->term_id, 'name' => $menu->name, 'created' => false];
		}

		$name = isset($input['name']) ? sanitize_text_field($input['name']) : '';
		if ('' === $name) {
			return $this->bad_request(__('Give the menu a name, or pass menu_id to update an existing menu.', 'blockive-premium-addon-for-block'));
		}
		$menu = wp_get_nav_menu_object($name);
		if ($menu) {
			return ['id' => (int) $menu->term_id, 'name' => $menu->name, 'created' => false];
		}
		$id = wp_create_nav_menu($name);
		if (is_wp_error($id)) {
			return $id;
		}
		return ['id' => (int) $id, 'name' => $name, 'created' => true];
	}

	/**
	 * Adds items (and their children) to a menu.
	 *
	 * @param int      $menu_id
	 * @param array    $items
	 * @param int      $parent   Parent menu item id.
	 * @param int      $depth
	 * @param int      $position Running menu order.
	 * @param string[] $warnings
	 * @return int Items added.
	 */
	private function add_items($menu_id, array $items, $parent, $depth, &$position, array &$warnings)
	{
		$added = 0;
		foreach ($items as $item) {
			if (!is_array($item)) {
				continue;
			}
			$title = isset($item['title']) ? sanitize_text_field($item['title']) : '';
			$args  = [
				'menu-item-title'     => $title,
				'menu-item-status'    => 'publish',
				'menu-item-parent-id' => (int) $parent,
				'menu-item-position'  => ++$position,
				'menu-item-target'    => !empty($item['new_tab']) ? '_blank' : '',
			];

			if (!empty($item['page_id'])) {
				$post = get_post((int) $item['page_id']);
				if (!$post || !is_post_type_viewable($post->post_type)) {
					$warnings[] = sprintf('Skipped "%s": page_id %d does not exist.', $title, (int) $item['page_id']);
					--$position;
					continue;
				}
				if ('publish' !== $post->post_status) {
					$warnings[] = sprintf('"%s" links to a %s page; it shows in the menu once the page is published.', '' !== $title ? $title : $post->post_title, $post->post_status);
				}
				$args['menu-item-type']      = 'post_type';
				$args['menu-item-object']    = $post->post_type;
				$args['menu-item-object-id'] = $post->ID;
			} elseif (!empty($item['url'])) {
				$url = (string) $item['url'];
				$url = 0 === strpos($url, '#') ? '#' . sanitize_title(substr($url, 1)) : esc_url_raw($url);
				if ('' === $url || '' === $title) {
					$warnings[] = 'Skipped an item without a valid url and title.';
					--$position;
					continue;
				}
				$args['menu-item-type'] = 'custom';
				$args['menu-item-url']  = $url;
			} else {
				$warnings[] = sprintf('Skipped "%s": give page_id or url.', $title);
				--$position;
				continue;
			}

			$item_id = wp_update_nav_menu_item($menu_id, 0, $args);
			if (is_wp_error($item_id)) {
				$warnings[] = $item_id->get_error_message();
				continue;
			}
			++$added;

			if (!empty($item['children']) && is_array($item['children'])) {
				if ($depth >= self::MAX_DEPTH) {
					$warnings[] = sprintf('Dropdowns go %d levels deep at most; the children of "%s" were left out.', self::MAX_DEPTH, $title);
				} else {
					$added += $this->add_items($menu_id, $item['children'], (int) $item_id, $depth + 1, $position, $warnings);
				}
			}
		}
		return $added;
	}

	/**
	 * @param array $items
	 * @return int Items including children.
	 */
	private function count_items(array $items)
	{
		$n = 0;
		foreach ($items as $item) {
			++$n;
			if (is_array($item) && !empty($item['children']) && is_array($item['children'])) {
				$n += $this->count_items($item['children']);
			}
		}
		return $n;
	}
}
