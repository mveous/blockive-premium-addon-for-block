<?php
/**
 * Block-level editing: insert, update, move, duplicate and delete single
 * blocks inside a page, addressed by element_id (from get-page-tree).
 *
 * @package Blockive
 */

if (!defined('ABSPATH')) {
	exit; // Exit if accessed directly.
}

/**
 * Shared element helpers.
 */
abstract class Bpafb_Mcp_Element_Ability extends Bpafb_Mcp_Content_Ability
{
	protected function get_annotations()
	{
		return $this->write_annotations();
	}

	/**
	 * @return array
	 */
	protected function element_prop()
	{
		return ['type' => 'string', 'description' => 'element_id from get-page-tree: a Blockive block uid (e.g. "k3f9a2bc") or a path like "0.2.1".'];
	}

	/**
	 * @param array  $blocks
	 * @param string $element_id
	 * @return int[]|WP_Error
	 */
	protected function locate(array $blocks, $element_id)
	{
		$path = Bpafb_Mcp_Block_Tree::locate($blocks, $element_id);
		if (null === $path) {
			return $this->not_found(sprintf(
				/* translators: %s: element id. */
				__('No block with element_id "%s". Call get-page-tree for current element_ids (paths change after moves).', 'blockive-premium-addon-for-block'),
				$element_id
			));
		}
		return $path;
	}

	/**
	 * Resolves where new blocks go.
	 *
	 * @param array $blocks
	 * @param array $input  parent_id, position, before, after.
	 * @return array|WP_Error [ parent_path(int[]), index(int) ]
	 */
	protected function target(array $blocks, array $input)
	{
		foreach (['before' => 0, 'after' => 1] as $key => $offset) {
			if (!empty($input[$key])) {
				$path = $this->locate($blocks, $input[$key]);
				if (is_wp_error($path)) {
					return $path;
				}
				$index = array_pop($path);
				return [$path, $index + $offset];
			}
		}

		$parent = isset($input['parent_id']) ? trim((string) $input['parent_id']) : 'document';
		$path   = [];
		if ('' !== $parent && 'document' !== $parent && 'root' !== $parent) {
			$path = $this->locate($blocks, $parent);
			if (is_wp_error($path)) {
				return $path;
			}
			$block = Bpafb_Mcp_Block_Tree::get($blocks, $path);
			if (!Bpafb_Mcp_Block_Tree::can_nest((string) $block['blockName'])) {
				return $this->bad_request(sprintf(
					/* translators: %s: block name. */
					__('"%s" cannot hold other blocks. Insert into a container (or use before / after).', 'blockive-premium-addon-for-block'),
					Bpafb_Mcp_Block_Catalog::short_name($block['blockName'])
				));
			}
		}
		$siblings = empty($path) ? $blocks : Bpafb_Mcp_Block_Tree::get($blocks, $path)['innerBlocks'];
		$position = isset($input['position']) ? (int) $input['position'] : -1;
		$index    = ($position < 0 || $position > count($siblings)) ? count($siblings) : $position;
		return [$path, $index];
	}

	/**
	 * @param array $blocks
	 * @param int[] $parent_path
	 * @return string Full name of the parent block ('' at top level).
	 */
	protected function parent_name(array $blocks, array $parent_path)
	{
		if (empty($parent_path)) {
			return '';
		}
		$block = Bpafb_Mcp_Block_Tree::get($blocks, $parent_path);
		return $block ? (string) $block['blockName'] : '';
	}

	/**
	 * Builds nodes for a given parent (so parent rules are checked).
	 */
	protected function build_for(array $nodes, array $blocks, array $parent_path, WP_Post $post, array &$warnings)
	{
		Bpafb_Mcp_Block_Tree::begin($blocks);
		return Bpafb_Mcp_Block_Tree::build($nodes, $warnings, ['post_type' => $post->post_type], $this->parent_name($blocks, $parent_path), count($parent_path));
	}

	/**
	 * @param int[] $parent_path
	 * @param int   $index
	 * @return string
	 */
	protected static function path_string(array $parent_path, $index)
	{
		return implode('.', array_merge($parent_path, [$index]));
	}
}

/**
 * insert-block
 */
class Bpafb_Mcp_Insert_Block_Ability extends Bpafb_Mcp_Element_Ability
{
	protected function get_slug()
	{
		return 'insert-block';
	}

	protected function get_label()
	{
		return __('Insert Block', 'blockive-premium-addon-for-block');
	}

	protected function get_description()
	{
		return __('Inserts one block ("block") or several ("blocks") into a page: inside a container (parent_id = its element_id, position = index, -1 = end), at the top level (parent_id "document"), or next to a block (before / after = element_id). Blockive blocks first; call get-block-schema before using a block the first time. Returns the new element_ids.', 'blockive-premium-addon-for-block');
	}

	protected function get_input_schema()
	{
		return [
			'type'       => 'object',
			'required'   => ['post_id'],
			'properties' => [
				'post_id'   => $this->post_id_prop(),
				'block'     => self::node_schema(),
				'blocks'    => ['type' => 'array', 'items' => self::node_schema()],
				'parent_id' => ['type' => 'string', 'default' => 'document'],
				'position'  => ['type' => 'integer', 'default' => -1],
				'before'    => $this->element_prop(),
				'after'     => $this->element_prop(),
			],
		];
	}

	public function execute($input = [])
	{
		$post = $this->editable_post($input['post_id'] ?? 0, self::content_types());
		if (is_wp_error($post)) {
			return $post;
		}
		$nodes = !empty($input['blocks']) ? (array) $input['blocks'] : (!empty($input['block']) ? [$input['block']] : []);
		if (empty($nodes)) {
			return $this->bad_request(__('Pass "block" or "blocks".', 'blockive-premium-addon-for-block'));
		}

		$blocks = $this->load_blocks($post);
		$target = $this->target($blocks, $input);
		if (is_wp_error($target)) {
			return $target;
		}
		list($parent_path, $index) = $target;

		$warnings = [];
		$new      = $this->build_for($nodes, $blocks, $parent_path, $post, $warnings);
		if (is_wp_error($new)) {
			return $new;
		}

		$blocks = Bpafb_Mcp_Block_Tree::modify_children($blocks, $parent_path, static function ($siblings) use ($index, $new) {
			array_splice($siblings, $index, 0, $new);
			return $siblings;
		});

		$ids = [];
		foreach ($new as $i => $block) {
			$ids[] = !empty($block['attrs']['bpafbUid']) ? $block['attrs']['bpafbUid'] : self::path_string($parent_path, $index + $i);
		}
		return $this->save_blocks($post, $blocks, $warnings, [
			'element_ids' => $ids,
			'inserted'    => Bpafb_Mcp_Block_Tree::to_tree($new, false, implode('.', $parent_path)),
		]);
	}
}

/**
 * add-container
 */
class Bpafb_Mcp_Add_Container_Ability extends Bpafb_Mcp_Element_Ability
{
	protected function get_slug()
	{
		return 'add-container';
	}

	protected function get_label()
	{
		return __('Add Container (Section)', 'blockive-premium-addon-for-block');
	}

	protected function get_description()
	{
		return __('Adds a Blockive Container: a page section (parent_id "document") or a row / column inside another container. Simple options (direction, gap, padding, background, css_id) are mapped to the container\'s attributes; pass "children" to fill it at once. Returns its element_id.', 'blockive-premium-addon-for-block');
	}

	protected function get_input_schema()
	{
		return [
			'type'       => 'object',
			'required'   => ['post_id'],
			'properties' => [
				'post_id'          => $this->post_id_prop(),
				'parent_id'        => ['type' => 'string', 'default' => 'document'],
				'position'         => ['type' => 'integer', 'default' => -1],
				'direction'        => ['type' => 'string', 'enum' => ['row', 'column'], 'default' => 'column'],
				'wrap'             => ['type' => 'boolean', 'default' => false],
				'width'            => ['type' => 'string', 'enum' => ['boxed', 'full'], 'default' => 'boxed'],
				'boxed_width'      => ['type' => 'integer', 'description' => 'Max content width in px (boxed).'],
				'gap'              => ['type' => 'integer'],
				'padding'          => ['type' => 'object', 'description' => '{"top":80,"bottom":80,"left":20,"right":20} in px.'],
				'background_color' => ['type' => 'string'],
				'background_image' => ['type' => 'string', 'description' => 'Image URL (from the Media Library / import-image).'],
				'overlay_color'    => ['type' => 'string'],
				'gradient'         => ['type' => 'string'],
				'align_items'      => ['type' => 'string', 'enum' => ['flex-start', 'center', 'flex-end', 'stretch']],
				'justify_content'  => ['type' => 'string', 'enum' => ['flex-start', 'center', 'flex-end', 'space-between', 'space-around', 'space-evenly']],
				'min_height'       => ['type' => 'integer'],
				'css_id'           => ['type' => 'string', 'description' => 'Anchor for menu links, e.g. "pricing".'],
				'child_width'      => ['type' => 'number', 'description' => 'For a column inside a row: width in % (e.g. 30 for 3 per row).'],
				'attrs'            => ['type' => 'object', 'description' => 'Any other container attributes (see get-block-schema container).'],
				'children'         => ['type' => 'array', 'items' => self::node_schema()],
			],
		];
	}

	public function execute($input = [])
	{
		$attrs = [
			'contentWidth' => isset($input['width']) ? $input['width'] : 'boxed',
			'direction'    => isset($input['direction']) ? $input['direction'] : 'column',
		];
		if (!empty($input['wrap'])) {
			$attrs['wrap'] = 'wrap';
		}
		if (!empty($input['boxed_width'])) {
			$attrs['boxedWidth'] = (int) $input['boxed_width'];
		}
		if (isset($input['gap'])) {
			$attrs['gap']       = (int) $input['gap'];
			$attrs['rowGap']    = (int) $input['gap'];
			$attrs['columnGap'] = (int) $input['gap'];
		}
		if (!empty($input['padding']) && is_array($input['padding'])) {
			foreach (['top', 'right', 'bottom', 'left'] as $side) {
				if (isset($input['padding'][$side])) {
					$attrs['bpafbContainerPadding' . ucfirst($side)] = (float) $input['padding'][$side];
				}
			}
		}
		if (!empty($input['background_image'])) {
			$attrs['bpafbContainerBgType']     = 'image';
			$attrs['bpafbContainerBgImageUrl'] = esc_url_raw($input['background_image']);
			if (!empty($input['overlay_color'])) {
				$attrs['bpafbContainerOverlayColor'] = $input['overlay_color'];
			}
		} elseif (!empty($input['gradient'])) {
			$attrs['bpafbContainerBgType']     = 'gradient';
			$attrs['bpafbContainerBgGradient'] = $input['gradient'];
		} elseif (!empty($input['background_color'])) {
			$attrs['bpafbContainerBgColor'] = $input['background_color'];
		}
		if (!empty($input['align_items'])) {
			$attrs['alignItems'] = $input['align_items'];
		}
		if (!empty($input['justify_content'])) {
			$attrs['justifyContent'] = $input['justify_content'];
		}
		if (!empty($input['min_height'])) {
			$attrs['minHeight'] = (int) $input['min_height'];
		}
		if (!empty($input['css_id'])) {
			$attrs['bpafbHtmlId'] = sanitize_html_class($input['css_id']);
		}
		if (!empty($input['child_width'])) {
			$attrs['containerWidth']     = (float) $input['child_width'];
			$attrs['containerWidthUnit'] = '%';
		}
		if (!empty($input['attrs']) && is_array($input['attrs'])) {
			$attrs = array_merge($attrs, $input['attrs']);
		}

		$inserter = new Bpafb_Mcp_Insert_Block_Ability();
		return $inserter->execute([
			'post_id'   => $input['post_id'] ?? 0,
			'parent_id' => $input['parent_id'] ?? 'document',
			'position'  => $input['position'] ?? -1,
			'block'     => ['block' => 'container', 'attrs' => $attrs, 'inner' => isset($input['children']) ? (array) $input['children'] : []],
		]);
	}
}

/**
 * update-block
 */
class Bpafb_Mcp_Update_Block_Ability extends Bpafb_Mcp_Element_Ability
{
	protected function get_slug()
	{
		return 'update-block';
	}

	protected function get_label()
	{
		return __('Update Block', 'blockive-premium-addon-for-block');
	}

	protected function get_description()
	{
		return __('Changes one block: "attrs" are merged into its attributes (remove_attrs resets keys to default; replace true replaces all attributes). "inner" replaces its child blocks. The block\'s saved HTML is regenerated. Change only what was asked.', 'blockive-premium-addon-for-block');
	}

	protected function get_input_schema()
	{
		return [
			'type'       => 'object',
			'required'   => ['post_id', 'element_id'],
			'properties' => [
				'post_id'      => $this->post_id_prop(),
				'element_id'   => $this->element_prop(),
				'attrs'        => ['type' => 'object'],
				'remove_attrs' => ['type' => 'array', 'items' => ['type' => 'string']],
				'replace'      => ['type' => 'boolean', 'default' => false],
				'inner'        => ['type' => 'array', 'items' => self::node_schema()],
			],
		];
	}

	public function execute($input = [])
	{
		$post = $this->editable_post($input['post_id'] ?? 0, self::content_types());
		if (is_wp_error($post)) {
			return $post;
		}
		$blocks = $this->load_blocks($post);
		$path   = $this->locate($blocks, $input['element_id'] ?? '');
		if (is_wp_error($path)) {
			return $path;
		}
		$block = Bpafb_Mcp_Block_Tree::get($blocks, $path);
		$name  = (string) $block['blockName'];
		if ('' === $name) {
			return $this->bad_request(__('That is classic HTML, not a block. Replace it with blocks (insert-block + delete-block).', 'blockive-premium-addon-for-block'));
		}

		$warnings = [];
		$new      = Bpafb_Mcp_Block_Tree::sanitize_attrs($name, isset($input['attrs']) && is_array($input['attrs']) ? $input['attrs'] : [], $warnings);
		$inner    = null;
		if (isset($input['inner']) && is_array($input['inner'])) {
			if (!Bpafb_Mcp_Block_Tree::can_nest($name)) {
				return $this->bad_request(__('This block cannot hold other blocks.', 'blockive-premium-addon-for-block'));
			}
			Bpafb_Mcp_Block_Tree::begin($blocks);
			$inner = Bpafb_Mcp_Block_Tree::build($input['inner'], $warnings, ['post_type' => $post->post_type], $name, count($path));
			if (is_wp_error($inner)) {
				return $inner;
			}
		}
		$remove  = isset($input['remove_attrs']) ? array_map('strval', (array) $input['remove_attrs']) : [];
		$replace = !empty($input['replace']);
		$static_unknown = Bpafb_Mcp_Block_Catalog::is_static($name) && !Bpafb_Mcp_Core_Markup::supports($name)
			&& !(Bpafb_Mcp_Block_Catalog::is_blockive($name) && Bpafb_Mcp_Static_Markup::supports(Bpafb_Mcp_Block_Catalog::short_name($name)));
		if ($static_unknown && !empty($new)) {
			$warnings[] = 'This block keeps its own HTML which this server cannot rebuild; the attributes are saved and the editor will refresh the block when the page is opened.';
		}

		$blocks = Bpafb_Mcp_Block_Tree::modify_block($blocks, $path, static function ($block) use ($new, $remove, $replace, $inner) {
			$uid   = isset($block['attrs']['bpafbUid']) ? $block['attrs']['bpafbUid'] : null;
			$attrs = $replace ? $new : array_merge((array) $block['attrs'], $new);
			foreach ($remove as $key) {
				unset($attrs[$key]);
			}
			if ($uid && empty($attrs['bpafbUid'])) {
				$attrs['bpafbUid'] = $uid;
			}
			$block['attrs'] = $attrs;
			if (null !== $inner) {
				$block['innerBlocks'] = $inner;
			}
			return Bpafb_Mcp_Block_Tree::refresh($block);
		});

		$updated = Bpafb_Mcp_Block_Tree::get($blocks, $path);
		return $this->save_blocks($post, $blocks, $warnings, [
			'element_id' => !empty($updated['attrs']['bpafbUid']) ? $updated['attrs']['bpafbUid'] : implode('.', $path),
			'block'      => Bpafb_Mcp_Block_Tree::to_tree([$updated], true, implode('.', array_slice($path, 0, -1)))[0],
		]);
	}
}

/**
 * move-block
 */
class Bpafb_Mcp_Move_Block_Ability extends Bpafb_Mcp_Element_Ability
{
	protected function get_slug()
	{
		return 'move-block';
	}

	protected function get_label()
	{
		return __('Move Block', 'blockive-premium-addon-for-block');
	}

	protected function get_description()
	{
		return __('Moves a block (with its children) into another container (parent_id + position), to the top level (parent_id "document"), or next to another block (before / after).', 'blockive-premium-addon-for-block');
	}

	protected function get_input_schema()
	{
		return [
			'type'       => 'object',
			'required'   => ['post_id', 'element_id'],
			'properties' => [
				'post_id'    => $this->post_id_prop(),
				'element_id' => $this->element_prop(),
				'parent_id'  => ['type' => 'string'],
				'position'   => ['type' => 'integer', 'default' => -1],
				'before'     => $this->element_prop(),
				'after'      => $this->element_prop(),
			],
		];
	}

	public function execute($input = [])
	{
		$post = $this->editable_post($input['post_id'] ?? 0, self::content_types());
		if (is_wp_error($post)) {
			return $post;
		}
		$blocks = $this->load_blocks($post);
		$from   = $this->locate($blocks, $input['element_id'] ?? '');
		if (is_wp_error($from)) {
			return $from;
		}
		$moving = Bpafb_Mcp_Block_Tree::get($blocks, $from);
		$uid    = isset($moving['attrs']['bpafbUid']) ? (string) $moving['attrs']['bpafbUid'] : '';

		// Refuse moving a block into itself.
		foreach (['parent_id', 'before', 'after'] as $key) {
			if (!empty($input[$key]) && 'document' !== $input[$key]) {
				$t = Bpafb_Mcp_Block_Tree::locate($blocks, $input[$key]);
				if ($t && array_slice($t, 0, count($from)) === $from) {
					return $this->bad_request(__('A block cannot be moved inside itself.', 'blockive-premium-addon-for-block'));
				}
			}
		}

		// Take it out, then resolve the target in the remaining tree (paths
		// of later siblings shift, so targets must be given as uids or
		// paths that are valid after removal).
		$index  = array_pop($from);
		$blocks = Bpafb_Mcp_Block_Tree::modify_children($blocks, $from, static function ($siblings) use ($index) {
			array_splice($siblings, $index, 1);
			return $siblings;
		});
		$target = $this->target($blocks, $input + ['parent_id' => 'document']);
		if (is_wp_error($target)) {
			return $target;
		}
		list($parent_path, $to) = $target;
		$type = Bpafb_Mcp_Block_Catalog::type((string) $moving['blockName']);
		if ($type && !empty($type->parent) && !in_array($this->parent_name($blocks, $parent_path), (array) $type->parent, true)) {
			return $this->bad_request(__('This block can only live inside its own parent block type.', 'blockive-premium-addon-for-block'));
		}
		$blocks = Bpafb_Mcp_Block_Tree::modify_children($blocks, $parent_path, static function ($siblings) use ($to, $moving) {
			array_splice($siblings, $to, 0, [$moving]);
			return $siblings;
		});
		return $this->save_blocks($post, $blocks, [], ['element_id' => '' !== $uid ? $uid : self::path_string($parent_path, $to)]);
	}
}

/**
 * duplicate-block
 */
class Bpafb_Mcp_Duplicate_Block_Ability extends Bpafb_Mcp_Element_Ability
{
	protected function get_slug()
	{
		return 'duplicate-block';
	}

	protected function get_label()
	{
		return __('Duplicate Block', 'blockive-premium-addon-for-block');
	}

	protected function get_description()
	{
		return __('Copies a block (with its children) right after itself, with fresh uids. Handy for repeating cards or sections, then edit the copy with update-block.', 'blockive-premium-addon-for-block');
	}

	protected function get_input_schema()
	{
		return [
			'type'       => 'object',
			'required'   => ['post_id', 'element_id'],
			'properties' => [
				'post_id'    => $this->post_id_prop(),
				'element_id' => $this->element_prop(),
				'copies'     => ['type' => 'integer', 'minimum' => 1, 'maximum' => 10, 'default' => 1],
			],
		];
	}

	public function execute($input = [])
	{
		$post = $this->editable_post($input['post_id'] ?? 0, self::content_types());
		if (is_wp_error($post)) {
			return $post;
		}
		$blocks = $this->load_blocks($post);
		$path   = $this->locate($blocks, $input['element_id'] ?? '');
		if (is_wp_error($path)) {
			return $path;
		}
		$source = Bpafb_Mcp_Block_Tree::get($blocks, $path);
		$copies = isset($input['copies']) ? max(1, min(10, (int) $input['copies'])) : 1;
		Bpafb_Mcp_Block_Tree::begin($blocks);
		$new = [];
		for ($i = 0; $i < $copies; $i++) {
			$new[] = Bpafb_Mcp_Block_Tree::reassign_uids($source);
		}
		$index  = array_pop($path);
		$blocks = Bpafb_Mcp_Block_Tree::modify_children($blocks, $path, static function ($siblings) use ($index, $new) {
			array_splice($siblings, $index + 1, 0, $new);
			return $siblings;
		});
		$ids = [];
		foreach ($new as $i => $b) {
			$ids[] = !empty($b['attrs']['bpafbUid']) ? $b['attrs']['bpafbUid'] : self::path_string($path, $index + 1 + $i);
		}
		return $this->save_blocks($post, $blocks, [], ['element_ids' => $ids]);
	}
}

/**
 * delete-block
 */
class Bpafb_Mcp_Delete_Block_Ability extends Bpafb_Mcp_Element_Ability
{
	protected function get_slug()
	{
		return 'delete-block';
	}

	protected function get_label()
	{
		return __('Delete Block', 'blockive-premium-addon-for-block');
	}

	protected function get_description()
	{
		return __('Removes one block (and its children) from a page. A revision is kept, so restore-revision can undo it.', 'blockive-premium-addon-for-block');
	}

	protected function get_input_schema()
	{
		return [
			'type'       => 'object',
			'required'   => ['post_id', 'element_id'],
			'properties' => [
				'post_id'    => $this->post_id_prop(),
				'element_id' => $this->element_prop(),
			],
		];
	}

	protected function get_annotations()
	{
		return $this->write_annotations(true);
	}

	public function execute($input = [])
	{
		$post = $this->editable_post($input['post_id'] ?? 0, self::content_types());
		if (is_wp_error($post)) {
			return $post;
		}
		$blocks = $this->load_blocks($post);
		$path   = $this->locate($blocks, $input['element_id'] ?? '');
		if (is_wp_error($path)) {
			return $path;
		}
		$removed = Bpafb_Mcp_Block_Tree::get($blocks, $path);
		$index   = array_pop($path);
		$blocks  = Bpafb_Mcp_Block_Tree::modify_children($blocks, $path, static function ($siblings) use ($index) {
			array_splice($siblings, $index, 1);
			return $siblings;
		});
		return $this->save_blocks($post, $blocks, [], ['removed' => Bpafb_Mcp_Block_Catalog::short_name((string) $removed['blockName'])]);
	}
}

/**
 * add-custom-css
 */
class Bpafb_Mcp_Add_Custom_Css_Ability extends Bpafb_Mcp_Element_Ability
{
	protected function get_slug()
	{
		return 'add-custom-css';
	}

	protected function get_label()
	{
		return __('Add Custom CSS to a Block', 'blockive-premium-addon-for-block');
	}

	protected function get_description()
	{
		return __('Adds CSS for one Blockive block only (its Advanced, Custom CSS setting), for effects no block setting can do. Write "selector" for the block itself, e.g. "selector:hover{transform:translateY(-4px)} selector .bpafb-icon-box-title{letter-spacing:.02em}". Needs the unfiltered_html capability. No @import, scripts or tags.', 'blockive-premium-addon-for-block');
	}

	protected function get_input_schema()
	{
		return [
			'type'       => 'object',
			'required'   => ['post_id', 'element_id', 'css'],
			'properties' => [
				'post_id'    => $this->post_id_prop(),
				'element_id' => $this->element_prop(),
				'css'        => ['type' => 'string'],
				'mode'       => ['type' => 'string', 'enum' => ['append', 'replace'], 'default' => 'append'],
			],
		];
	}

	public function execute($input = [])
	{
		if (!current_user_can('unfiltered_html')) {
			return new WP_Error('bpafb_forbidden', __('Your role cannot add custom CSS (unfiltered_html is needed).', 'blockive-premium-addon-for-block'), ['status' => 403]);
		}
		$css = Bpafb_Mcp_Integrations::sanitize_css($input['css'] ?? '');
		if (is_wp_error($css)) {
			return $css;
		}
		$post = $this->editable_post($input['post_id'] ?? 0, self::content_types());
		if (is_wp_error($post)) {
			return $post;
		}
		$blocks = $this->load_blocks($post);
		$path   = $this->locate($blocks, $input['element_id'] ?? '');
		if (is_wp_error($path)) {
			return $path;
		}
		$block = Bpafb_Mcp_Block_Tree::get($blocks, $path);
		if (!Bpafb_Mcp_Block_Catalog::is_blockive((string) $block['blockName'])) {
			return $this->bad_request(__('Custom CSS works on Blockive blocks. Wrap the content in a Blockive container and add the CSS there.', 'blockive-premium-addon-for-block'));
		}
		$mode   = isset($input['mode']) && 'replace' === $input['mode'] ? 'replace' : 'append';
		$blocks = Bpafb_Mcp_Block_Tree::modify_block($blocks, $path, static function ($block) use ($css, $mode) {
			if (empty($block['attrs']['bpafbUid'])) {
				$block['attrs']['bpafbUid'] = Bpafb_Mcp_Block_Tree::new_uid();
			}
			$old = isset($block['attrs']['bpafbCustomCss']) ? (string) $block['attrs']['bpafbCustomCss'] : '';
			$block['attrs']['bpafbCustomCss'] = 'append' === $mode && '' !== trim($old) ? $old . "\n" . $css : $css;
			return Bpafb_Mcp_Block_Tree::refresh($block);
		});
		$updated = Bpafb_Mcp_Block_Tree::get($blocks, $path);
		return $this->save_blocks($post, $blocks, [], ['element_id' => $updated['attrs']['bpafbUid'], 'scoped_to' => '.bpafb-uid-' . $updated['attrs']['bpafbUid']]);
	}
}
