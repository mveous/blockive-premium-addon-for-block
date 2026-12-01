<?php
/**
 * Block discovery abilities: which blocks exist, what each is for, and its
 * exact attributes. All read-only.
 *
 * @package Blockive
 */

if (!defined('ABSPATH')) {
	exit; // Exit if accessed directly.
}

/**
 * list-blocks
 */
class Bpafb_Mcp_List_Blocks_Ability extends Bpafb_Mcp_Ability
{
	protected function get_slug()
	{
		return 'list-blocks';
	}

	protected function get_label()
	{
		return __('List Blockive Blocks', 'blockive-premium-addon-for-block');
	}

	protected function get_description()
	{
		return __('Lists every Blockive block (source "blockive", only the ones installed on this site) with what it is for, its page-section group, what it needs, and whether it holds other blocks - then the WordPress core blocks allowed as a fallback (source "core"). ALWAYS use a Blockive block when one fits; core blocks only for body text (core/paragraph), single images (core/image) or what no Blockive block covers. Read-only.', 'blockive-premium-addon-for-block');
	}

	protected function get_input_schema()
	{
		return [
			'type'       => 'object',
			'properties' => [
				'group'            => ['type' => 'string', 'description' => 'Only one group, e.g. layout, text, action, features, hero, social-proof, stats, pricing, faq, contact, navigation, blog, shop, media, template:header, template:single.'],
				'include_core'     => ['type' => 'boolean', 'default' => true],
				'include_template' => ['type' => 'boolean', 'default' => true, 'description' => 'Include Template Builder blocks (tb-*).'],
				'include_disabled' => ['type' => 'boolean', 'default' => false],
			],
		];
	}

	public function execute($input = [])
	{
		$rows  = Bpafb_Mcp_Block_Catalog::list_blockive(!empty($input['include_disabled']));
		$group = isset($input['group']) ? sanitize_text_field($input['group']) : '';
		if ('' !== $group) {
			$rows = array_values(array_filter($rows, static function ($r) use ($group) {
				return $r['group'] === $group || 0 === strpos($r['group'], $group . ':');
			}));
		}
		if (isset($input['include_template']) && !$input['include_template']) {
			$rows = array_values(array_filter($rows, static function ($r) {
				return 0 !== strpos($r['block'], 'tb-');
			}));
		}
		$out = [
			'priority' => 'Blockive blocks first (source "blockive"); core blocks only where no Blockive block fits.',
			'blockive' => $rows,
			'count'    => count($rows),
		];
		if (!isset($input['include_core']) || $input['include_core']) {
			$out['core_fallback']    = Bpafb_Mcp_Block_Catalog::list_core();
			$out['core_to_blockive'] = Bpafb_Mcp_Block_Guide::core_alternatives();
		}
		$out['next'] = 'Call get-block-schema for each block before using it the first time.';
		return $out;
	}
}

/**
 * get-block-schema
 */
class Bpafb_Mcp_Get_Block_Schema_Ability extends Bpafb_Mcp_Ability
{
	protected function get_slug()
	{
		return 'get-block-schema';
	}

	protected function get_label()
	{
		return __('Get Block Schema', 'blockive-premium-addon-for-block');
	}

	protected function get_description()
	{
		return __('The exact attributes of one block (name, type, default, allowed values, item shape for lists like items/tables/slides), grouped into content / style / responsive, plus usage tips and a working example node. Never guess attribute names - read them here. Read-only.', 'blockive-premium-addon-for-block');
	}

	protected function get_input_schema()
	{
		return [
			'type'       => 'object',
			'required'   => ['block'],
			'properties' => [
				'block'         => ['type' => 'string', 'description' => 'e.g. "heading", "pricing-table", "core/paragraph".'],
				'include_style' => ['type' => 'boolean', 'default' => true],
			],
		];
	}

	public function execute($input = [])
	{
		$name = Bpafb_Mcp_Block_Catalog::resolve($input['block'] ?? '');
		if ('' === $name) {
			$guess = Bpafb_Mcp_Block_Catalog::search((string) ($input['block'] ?? ''), 3);
			return $this->not_found(sprintf('Unknown block "%s".%s', $input['block'] ?? '', $guess ? ' Closest: ' . implode(', ', wp_list_pluck($guess, 'block')) . '.' : ''));
		}
		return Bpafb_Mcp_Block_Catalog::schema($name, !isset($input['include_style']) || $input['include_style']);
	}
}

/**
 * search-blocks
 */
class Bpafb_Mcp_Search_Blocks_Ability extends Bpafb_Mcp_Ability
{
	protected function get_slug()
	{
		return 'search-blocks';
	}

	protected function get_label()
	{
		return __('Search Blocks', 'blockive-premium-addon-for-block');
	}

	protected function get_description()
	{
		return __('Finds the Blockive block for a need in plain words ("pricing plans", "opening hours", "logo slider", "contact form", "faq"). Returns the best matches. Read-only.', 'blockive-premium-addon-for-block');
	}

	protected function get_input_schema()
	{
		return [
			'type'       => 'object',
			'required'   => ['query'],
			'properties' => [
				'query' => ['type' => 'string'],
				'limit' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 20, 'default' => 6],
			],
		];
	}

	public function execute($input = [])
	{
		$results = Bpafb_Mcp_Block_Catalog::search($input['query'] ?? '', isset($input['limit']) ? (int) $input['limit'] : 6);
		return [
			'results' => $results,
			'note'    => empty($results) ? 'No Blockive block matched. Try other words, or use a container with core/paragraph / core/image.' : 'Use the first result unless another fits better; then get-block-schema.',
		];
	}
}

/**
 * get-block-defaults
 */
class Bpafb_Mcp_Get_Block_Defaults_Ability extends Bpafb_Mcp_Ability
{
	protected function get_slug()
	{
		return 'get-block-defaults';
	}

	protected function get_label()
	{
		return __('Get Block Defaults', 'blockive-premium-addon-for-block');
	}

	protected function get_description()
	{
		return __('The default value of every attribute of a block (what it looks like when you set nothing), including the default list items. Read-only.', 'blockive-premium-addon-for-block');
	}

	protected function get_input_schema()
	{
		return ['type' => 'object', 'required' => ['block'], 'properties' => ['block' => ['type' => 'string']]];
	}

	public function execute($input = [])
	{
		$name = Bpafb_Mcp_Block_Catalog::resolve($input['block'] ?? '');
		if ('' === $name) {
			return $this->not_found(__('Unknown block. Use list-blocks.', 'blockive-premium-addon-for-block'));
		}
		$defaults = Bpafb_Mcp_Block_Catalog::defaults($name);
		foreach (array_keys($defaults) as $key) {
			if (0 === strpos($key, 'bpafb')) {
				unset($defaults[$key]);
			}
		}
		return ['block' => Bpafb_Mcp_Block_Catalog::short_name($name), 'defaults' => $defaults];
	}
}

/**
 * get-block-styles-schema
 */
class Bpafb_Mcp_Get_Block_Styles_Schema_Ability extends Bpafb_Mcp_Ability
{
	protected function get_slug()
	{
		return 'get-block-styles-schema';
	}

	protected function get_label()
	{
		return __('Get Block Styles Schema', 'blockive-premium-addon-for-block');
	}

	protected function get_description()
	{
		return __('The style options of a block: its own colour / typography / border attributes, its tablet and mobile (responsive) attributes, and the shared Advanced attributes every Blockive block has (padding, margin, background colour / gradient / image, border, radius, shadow, width, entrance animation, hide on device, HTML id). Read-only.', 'blockive-premium-addon-for-block');
	}

	protected function get_input_schema()
	{
		return ['type' => 'object', 'properties' => ['block' => ['type' => 'string', 'description' => 'Optional; leave empty for only the shared Advanced attributes.']]];
	}

	public function execute($input = [])
	{
		$out = [
			'advanced' => Bpafb_Mcp_Block_Catalog::advanced_attributes(),
			'notes'    => [
				'Spacing values are numbers in px unless bpafbContainerPaddingUnit / bpafbContainerMarginUnit say otherwise.',
				'Tablet / Mobile variants (e.g. bpafbContainerPaddingTopMobile) override on those screens (tablet <= 1024px, mobile <= 767px).',
				'Container layout (direction, gap, justifyContent, alignItems, wrap) also has Tablet / Mobile variants on the container block itself, e.g. directionMobile "column".',
			],
		];
		if (!empty($input['block'])) {
			$name = Bpafb_Mcp_Block_Catalog::resolve($input['block']);
			if ('' === $name) {
				return $this->not_found(__('Unknown block. Use list-blocks.', 'blockive-premium-addon-for-block'));
			}
			$schema = Bpafb_Mcp_Block_Catalog::schema($name, true);
			if (!is_wp_error($schema)) {
				$out['block']      = $schema['block'];
				$out['style']      = isset($schema['attributes']['style']) ? $schema['attributes']['style'] : [];
				$out['responsive'] = isset($schema['attributes']['responsive']) ? $schema['attributes']['responsive'] : [];
			}
			if (!Bpafb_Mcp_Block_Catalog::is_blockive($name)) {
				unset($out['advanced']);
				$out['notes'] = ['Core blocks do not have Blockive\'s Advanced attributes. Wrap them in a Blockive container to style the area.'];
			}
		}
		return $out;
	}
}

/**
 * map-design-to-blocks
 */
class Bpafb_Mcp_Map_Design_Ability extends Bpafb_Mcp_Ability
{
	protected function get_slug()
	{
		return 'map-design-to-blocks';
	}

	protected function get_label()
	{
		return __('Map Design to Blockive Blocks', 'blockive-premium-addon-for-block');
	}

	protected function get_description()
	{
		return __('Given the components of a design (["hero","features","pricing","faq","contact form","footer"] or free text), returns the Blockive block to use for each and why, so you can show the user the plan before building. Read-only.', 'blockive-premium-addon-for-block');
	}

	protected function get_input_schema()
	{
		return [
			'type'       => 'object',
			'required'   => ['components'],
			'properties' => ['components' => ['type' => 'array', 'items' => ['type' => 'string']]],
		];
	}

	public function execute($input = [])
	{
		$map = Bpafb_Mcp_Block_Guide::component_map();
		$out = [];
		foreach ((array) ($input['components'] ?? []) as $component) {
			$text  = strtolower(trim((string) $component));
			$picks = [];
			foreach ($map as $key => $blocks) {
				if (false !== strpos($text, $key)) {
					$picks = $blocks;
					break;
				}
			}
			if (empty($picks)) {
				$picks = wp_list_pluck(Bpafb_Mcp_Block_Catalog::search($text, 2), 'block');
			}
			$rows = [];
			foreach ($picks as $short) {
				$g      = 0 === strpos($short, 'core/') ? ['use_for' => Bpafb_Mcp_Block_Catalog::CORE_BLOCKS[$short] ?? ''] : Bpafb_Mcp_Block_Guide::get($short);
				$rows[] = ['block' => $short, 'why' => $g['use_for']];
			}
			$out[] = ['component' => $component, 'use' => $rows, 'wrap_in' => 'container (one section per component)'];
		}
		return ['mapping' => $out, 'next' => 'Tell the user the mapping in plain words, then get-block-schema for each block and build.'];
	}
}
