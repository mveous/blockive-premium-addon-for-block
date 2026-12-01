<?php
/**
 * Blog post abilities: list, read, create, update, delete posts; categories,
 * tags, featured images; importing images into the Media Library.
 *
 * @package Blockive
 */

if (!defined('ABSPATH')) {
	exit; // Exit if accessed directly.
}

/**
 * Shared post helpers.
 */
abstract class Bpafb_Mcp_Post_Ability extends Bpafb_Mcp_Content_Ability
{
	/**
	 * @param WP_Post $post
	 * @return array
	 */
	protected function post_details(WP_Post $post)
	{
		$row               = $this->post_row($post);
		$row['excerpt']    = $post->post_excerpt;
		$row['date']       = $post->post_date_gmt;
		$row['categories'] = wp_get_post_categories($post->ID, ['fields' => 'names']);
		$row['tags']       = wp_get_post_tags($post->ID, ['fields' => 'names']);
		$thumb             = get_post_thumbnail_id($post->ID);
		$row['featured_image'] = $thumb ? ['id' => (int) $thumb, 'url' => (string) wp_get_attachment_url($thumb)] : null;
		return $row;
	}

	/**
	 * Body content as blocks: either Blockive nodes ("blocks") or HTML /
	 * plain text ("content") that is converted to blocks.
	 *
	 * @param array    $input
	 * @param string[] $warnings
	 * @return array|WP_Error|null Parsed blocks, or null when no content was given.
	 */
	protected function body_blocks(array $input, array &$warnings, array $existing = [])
	{
		$nodes = null;
		if (!empty($input['blocks']) && is_array($input['blocks'])) {
			$nodes = $input['blocks'];
		} elseif (isset($input['content']) && '' !== trim((string) $input['content'])) {
			$nodes = Bpafb_Mcp_Html_Converter::fragment((string) $input['content']);
			if (is_wp_error($nodes)) {
				return $nodes;
			}
		}
		if (null === $nodes) {
			return null;
		}
		Bpafb_Mcp_Block_Tree::begin($existing);
		return Bpafb_Mcp_Block_Tree::build($nodes, $warnings, ['post_type' => 'post']);
	}

	/**
	 * @param int   $post_id
	 * @param array $input categories / tags (names or ids).
	 */
	protected function apply_terms($post_id, array $input)
	{
		if (isset($input['categories'])) {
			$ids = [];
			foreach ((array) $input['categories'] as $cat) {
				if (is_numeric($cat)) {
					$ids[] = (int) $cat;
					continue;
				}
				$term = get_term_by('name', (string) $cat, 'category');
				if (!$term && current_user_can('manage_categories')) {
					$made = wp_insert_term(sanitize_text_field($cat), 'category');
					$term = is_wp_error($made) ? null : get_term($made['term_id'], 'category');
				}
				if ($term) {
					$ids[] = (int) $term->term_id;
				}
			}
			wp_set_post_categories($post_id, $ids);
		}
		if (isset($input['tags'])) {
			wp_set_post_tags($post_id, array_map('sanitize_text_field', (array) $input['tags']));
		}
	}
}

/**
 * list-posts
 */
class Bpafb_Mcp_List_Posts_Ability extends Bpafb_Mcp_Post_Ability
{
	protected function get_slug()
	{
		return 'list-posts';
	}

	protected function get_label()
	{
		return __('List Posts', 'blockive-premium-addon-for-block');
	}

	protected function get_description()
	{
		return __('Lists blog posts with categories, tags and featured image. Filter by status, search, category. Read-only.', 'blockive-premium-addon-for-block');
	}

	protected function get_input_schema()
	{
		return [
			'type'       => 'object',
			'properties' => [
				'status'   => ['type' => 'string', 'enum' => ['any', 'publish', 'draft', 'pending', 'private', 'future'], 'default' => 'any'],
				'search'   => ['type' => 'string'],
				'category' => ['type' => 'string'],
				'per_page' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 100, 'default' => 20],
				'page'     => ['type' => 'integer', 'minimum' => 1, 'default' => 1],
			],
		];
	}

	public function execute($input = [])
	{
		$status = isset($input['status']) ? sanitize_key($input['status']) : 'any';
		$args   = [
			'post_type'      => 'post',
			'post_status'    => 'any' === $status ? ['publish', 'draft', 'pending', 'private', 'future'] : $status,
			's'              => isset($input['search']) ? sanitize_text_field($input['search']) : '',
			'posts_per_page' => isset($input['per_page']) ? min(100, max(1, (int) $input['per_page'])) : 20,
			'paged'          => isset($input['page']) ? max(1, (int) $input['page']) : 1,
		];
		if (!empty($input['category'])) {
			$args['category_name'] = sanitize_title($input['category']);
		}
		$q = new WP_Query($args);
		return ['items' => array_map([$this, 'post_details'], $q->posts), 'total' => (int) $q->found_posts];
	}
}

/**
 * get-post
 */
class Bpafb_Mcp_Get_Post_Ability extends Bpafb_Mcp_Post_Ability
{
	protected function get_slug()
	{
		return 'get-post';
	}

	protected function get_label()
	{
		return __('Get Post', 'blockive-premium-addon-for-block');
	}

	protected function get_description()
	{
		return __('Returns one blog post: details, categories, tags, featured image and its block tree. Read-only.', 'blockive-premium-addon-for-block');
	}

	protected function get_input_schema()
	{
		return ['type' => 'object', 'required' => ['post_id'], 'properties' => ['post_id' => $this->post_id_prop()]];
	}

	public function execute($input = [])
	{
		$post = $this->editable_post($input['post_id'] ?? 0);
		if (is_wp_error($post)) {
			return $post;
		}
		$row         = $this->post_details($post);
		$row['tree'] = Bpafb_Mcp_Block_Tree::to_tree($this->load_blocks($post));
		return $row;
	}
}

/**
 * create-post
 */
class Bpafb_Mcp_Create_Post_Ability extends Bpafb_Mcp_Post_Ability
{
	protected function get_slug()
	{
		return 'create-post';
	}

	protected function get_label()
	{
		return __('Create Post', 'blockive-premium-addon-for-block');
	}

	protected function get_description()
	{
		return __('Creates a blog post (draft by default). Body as "content" (HTML or plain text; converted to blocks - headings become Blockive headings, lists Blockive icon lists) or as "blocks". Optional excerpt, categories / tags (names, created if missing), featured_image_id. Publishing needs confirm_publish true after the user said yes.', 'blockive-premium-addon-for-block');
	}

	protected function get_input_schema()
	{
		return [
			'type'       => 'object',
			'required'   => ['title'],
			'properties' => [
				'title'             => ['type' => 'string'],
				'content'           => ['type' => 'string'],
				'blocks'            => ['type' => 'array', 'items' => self::node_schema()],
				'excerpt'           => ['type' => 'string'],
				'status'            => ['type' => 'string', 'enum' => ['draft', 'pending', 'publish', 'private', 'future'], 'default' => 'draft'],
				'date'              => ['type' => 'string', 'description' => 'For "future": Y-m-d H:i:s (site time).'],
				'slug'              => ['type' => 'string'],
				'categories'        => ['type' => 'array', 'items' => ['type' => ['string', 'integer']]],
				'tags'              => ['type' => 'array', 'items' => ['type' => 'string']],
				'featured_image_id' => ['type' => 'integer'],
				'confirm_publish'   => ['type' => 'boolean'],
			],
		];
	}

	protected function get_annotations()
	{
		return $this->write_annotations();
	}

	public function check_permission()
	{
		return current_user_can('edit_posts');
	}

	public function execute($input = [])
	{
		$status = isset($input['status']) ? sanitize_key($input['status']) : 'draft';
		$gate   = Bpafb_Mcp_Security::check_publish($status, $input);
		if (is_wp_error($gate)) {
			return $gate;
		}
		$warnings = [];
		$blocks   = $this->body_blocks($input, $warnings);
		if (is_wp_error($blocks)) {
			return $blocks;
		}
		$args = [
			'post_type'    => 'post',
			'post_title'   => sanitize_text_field($input['title'] ?? ''),
			'post_status'  => $status,
			'post_content' => wp_slash(Bpafb_Mcp_Block_Tree::serialize((array) $blocks)),
			'post_excerpt' => isset($input['excerpt']) ? sanitize_textarea_field($input['excerpt']) : '',
		];
		if (!empty($input['slug'])) {
			$args['post_name'] = sanitize_title($input['slug']);
		}
		if ('future' === $status && !empty($input['date'])) {
			$args['post_date'] = sanitize_text_field($input['date']);
		}
		$id = wp_insert_post($args, true);
		if (is_wp_error($id)) {
			return $id;
		}
		$this->apply_terms($id, $input);
		if (!empty($input['featured_image_id']) && wp_attachment_is_image((int) $input['featured_image_id'])) {
			set_post_thumbnail($id, (int) $input['featured_image_id']);
		}
		Bpafb_Mcp_Editor_Heal::mark($id);
		return ['status' => 'success', 'warnings' => $warnings] + $this->post_details(get_post($id));
	}
}

/**
 * update-post
 */
class Bpafb_Mcp_Update_Post_Ability extends Bpafb_Mcp_Post_Ability
{
	protected function get_slug()
	{
		return 'update-post';
	}

	protected function get_label()
	{
		return __('Update Post', 'blockive-premium-addon-for-block');
	}

	protected function get_description()
	{
		return __('Updates a blog post: title, excerpt, slug, status (publishing needs confirm_publish), categories, tags, featured image, and optionally replaces the body ("content" or "blocks"). For small changes inside the body use update-block.', 'blockive-premium-addon-for-block');
	}

	protected function get_input_schema()
	{
		return [
			'type'       => 'object',
			'required'   => ['post_id'],
			'properties' => [
				'post_id'           => $this->post_id_prop(),
				'title'             => ['type' => 'string'],
				'content'           => ['type' => 'string'],
				'blocks'            => ['type' => 'array', 'items' => self::node_schema()],
				'excerpt'           => ['type' => 'string'],
				'slug'              => ['type' => 'string'],
				'status'            => ['type' => 'string', 'enum' => ['draft', 'pending', 'publish', 'private', 'future']],
				'categories'        => ['type' => 'array', 'items' => ['type' => ['string', 'integer']]],
				'tags'              => ['type' => 'array', 'items' => ['type' => 'string']],
				'featured_image_id' => ['type' => 'integer'],
				'confirm_publish'   => ['type' => 'boolean'],
			],
		];
	}

	protected function get_annotations()
	{
		return $this->write_annotations();
	}

	public function execute($input = [])
	{
		$post = $this->editable_post($input['post_id'] ?? 0, ['post']);
		if (is_wp_error($post)) {
			return $post;
		}
		$args = ['ID' => $post->ID];
		if (!empty($input['status'])) {
			$gate = Bpafb_Mcp_Security::check_publish(sanitize_key($input['status']), $input);
			if (is_wp_error($gate)) {
				return $gate;
			}
			$args['post_status'] = sanitize_key($input['status']);
		}
		foreach (['title' => 'post_title', 'slug' => 'post_name', 'excerpt' => 'post_excerpt'] as $in => $field) {
			if (isset($input[$in])) {
				$args[$field] = 'slug' === $in ? sanitize_title($input[$in]) : ('excerpt' === $in ? sanitize_textarea_field($input[$in]) : sanitize_text_field($input[$in]));
			}
		}
		$warnings = [];
		$blocks   = $this->body_blocks($input, $warnings);
		if (is_wp_error($blocks)) {
			return $blocks;
		}
		if (null !== $blocks) {
			$args['post_content'] = wp_slash(Bpafb_Mcp_Block_Tree::serialize($blocks));
		}
		$done = wp_update_post($args, true);
		if (is_wp_error($done)) {
			return $done;
		}
		$this->apply_terms($post->ID, $input);
		if (!empty($input['featured_image_id']) && wp_attachment_is_image((int) $input['featured_image_id'])) {
			set_post_thumbnail($post->ID, (int) $input['featured_image_id']);
		}
		if (null !== $blocks) {
			Bpafb_Mcp_Editor_Heal::mark($post->ID);
		}
		return ['status' => 'success', 'warnings' => $warnings] + $this->post_details(get_post($post->ID));
	}
}

/**
 * delete-post
 */
class Bpafb_Mcp_Delete_Post_Ability extends Bpafb_Mcp_Post_Ability
{
	protected function get_slug()
	{
		return 'delete-post';
	}

	protected function get_label()
	{
		return __('Delete Post', 'blockive-premium-addon-for-block');
	}

	protected function get_description()
	{
		return __('Moves a blog post to the trash (restorable). Needs the user\'s explicit yes: confirm_delete true.', 'blockive-premium-addon-for-block');
	}

	protected function get_input_schema()
	{
		return ['type' => 'object', 'required' => ['post_id', 'confirm_delete'], 'properties' => ['post_id' => $this->post_id_prop(), 'confirm_delete' => ['type' => 'boolean']]];
	}

	protected function get_annotations()
	{
		return $this->write_annotations(true);
	}

	public function execute($input = [])
	{
		$gate = Bpafb_Mcp_Security::check_delete($input);
		if (is_wp_error($gate)) {
			return $gate;
		}
		$post = $this->editable_post($input['post_id'] ?? 0, ['post']);
		if (is_wp_error($post)) {
			return $post;
		}
		if (!current_user_can('delete_post', $post->ID)) {
			return new WP_Error('bpafb_forbidden', __('You are not allowed to delete this post.', 'blockive-premium-addon-for-block'), ['status' => 403]);
		}
		return wp_trash_post($post->ID) ? ['status' => 'success', 'post_id' => $post->ID, 'trashed' => true] : new WP_Error('bpafb_delete_failed', __('Could not move it to the trash.', 'blockive-premium-addon-for-block'), ['status' => 500]);
	}
}

/**
 * assign-terms (categories and tags in one call).
 */
class Bpafb_Mcp_Assign_Terms_Ability extends Bpafb_Mcp_Post_Ability
{
	protected function get_slug()
	{
		return 'assign-terms';
	}

	protected function get_label()
	{
		return __('Assign Categories and Tags', 'blockive-premium-addon-for-block');
	}

	protected function get_description()
	{
		return __('Sets a post\'s categories (names or ids; missing ones are created when allowed) and / or tags. Replaces the current ones.', 'blockive-premium-addon-for-block');
	}

	protected function get_input_schema()
	{
		return [
			'type'       => 'object',
			'required'   => ['post_id'],
			'properties' => [
				'post_id'    => $this->post_id_prop(),
				'categories' => ['type' => 'array', 'items' => ['type' => ['string', 'integer']]],
				'tags'       => ['type' => 'array', 'items' => ['type' => 'string']],
			],
		];
	}

	protected function get_annotations()
	{
		return ['readonly' => false, 'idempotent' => true, 'destructive' => false];
	}

	public function execute($input = [])
	{
		$post = $this->editable_post($input['post_id'] ?? 0, ['post']);
		if (is_wp_error($post)) {
			return $post;
		}
		$this->apply_terms($post->ID, $input);
		return ['status' => 'success'] + $this->post_details(get_post($post->ID));
	}
}

/**
 * set-featured-image
 */
class Bpafb_Mcp_Set_Featured_Image_Ability extends Bpafb_Mcp_Post_Ability
{
	protected function get_slug()
	{
		return 'set-featured-image';
	}

	protected function get_label()
	{
		return __('Set Featured Image', 'blockive-premium-addon-for-block');
	}

	protected function get_description()
	{
		return __('Sets the featured image of a post or page from a Media Library image id, or from an image URL the user supplied (imported first). image_id 0 removes it.', 'blockive-premium-addon-for-block');
	}

	protected function get_input_schema()
	{
		return [
			'type'       => 'object',
			'required'   => ['post_id'],
			'properties' => [
				'post_id'   => $this->post_id_prop(),
				'image_id'  => ['type' => 'integer'],
				'image_url' => ['type' => 'string'],
				'alt'       => ['type' => 'string'],
			],
		];
	}

	protected function get_annotations()
	{
		return ['readonly' => false, 'idempotent' => true, 'destructive' => false];
	}

	public function execute($input = [])
	{
		$post = $this->editable_post($input['post_id'] ?? 0);
		if (is_wp_error($post)) {
			return $post;
		}
		$id = isset($input['image_id']) ? (int) $input['image_id'] : -1;
		if (!empty($input['image_url'])) {
			$imported = Bpafb_Mcp_Integrations::import_image($input['image_url'], $input['alt'] ?? '', $post->ID);
			if (is_wp_error($imported)) {
				return $imported;
			}
			$id = $imported['id'];
		}
		if (0 === $id) {
			delete_post_thumbnail($post->ID);
			return ['status' => 'success', 'post_id' => $post->ID, 'featured_image' => null];
		}
		if ($id < 0 || !wp_attachment_is_image($id)) {
			return $this->bad_request(__('Pass image_id of an image in the Media Library, or image_url.', 'blockive-premium-addon-for-block'));
		}
		set_post_thumbnail($post->ID, $id);
		return ['status' => 'success', 'post_id' => $post->ID, 'featured_image' => ['id' => $id, 'url' => (string) wp_get_attachment_url($id)]];
	}
}

/**
 * import-image
 */
class Bpafb_Mcp_Import_Image_Ability extends Bpafb_Mcp_Post_Ability
{
	protected function get_slug()
	{
		return 'import-image';
	}

	protected function get_label()
	{
		return __('Import Image', 'blockive-premium-addon-for-block');
	}

	protected function get_description()
	{
		return __('Copies an image the USER gave you (a public https URL) into the Media Library and returns its id and local URL, to use in image blocks, backgrounds and featured images. Never invent image URLs.', 'blockive-premium-addon-for-block');
	}

	protected function get_input_schema()
	{
		return [
			'type'       => 'object',
			'required'   => ['url'],
			'properties' => [
				'url'     => ['type' => 'string'],
				'alt'     => ['type' => 'string'],
				'post_id' => ['type' => 'integer', 'description' => 'Attach to this page / post (optional).'],
			],
		];
	}

	protected function get_annotations()
	{
		return $this->write_annotations();
	}

	public function check_permission()
	{
		return current_user_can('upload_files');
	}

	public function execute($input = [])
	{
		$result = Bpafb_Mcp_Integrations::import_image($input['url'] ?? '', $input['alt'] ?? '', isset($input['post_id']) ? (int) $input['post_id'] : 0);
		return is_wp_error($result) ? $result : ['status' => 'success'] + $result;
	}
}

/**
 * list-media
 */
class Bpafb_Mcp_List_Media_Ability extends Bpafb_Mcp_Post_Ability
{
	protected function get_slug()
	{
		return 'list-media';
	}

	protected function get_label()
	{
		return __('List Media', 'blockive-premium-addon-for-block');
	}

	protected function get_description()
	{
		return __('Lists images already in the Media Library (id, URL, alt, size), so you can use real images instead of placeholders. Read-only.', 'blockive-premium-addon-for-block');
	}

	protected function get_input_schema()
	{
		return [
			'type'       => 'object',
			'properties' => [
				'search'   => ['type' => 'string'],
				'per_page' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 100, 'default' => 40],
			],
		];
	}

	public function execute($input = [])
	{
		$items = [];
		foreach (get_posts([
			'post_type'      => 'attachment',
			'post_mime_type' => 'image',
			'post_status'    => 'inherit',
			's'              => isset($input['search']) ? sanitize_text_field($input['search']) : '',
			'posts_per_page' => isset($input['per_page']) ? min(100, max(1, (int) $input['per_page'])) : 40,
		]) as $att) {
			$meta    = wp_get_attachment_metadata($att->ID);
			$items[] = [
				'id'     => $att->ID,
				'url'    => (string) wp_get_attachment_url($att->ID),
				'title'  => $att->post_title,
				'alt'    => (string) get_post_meta($att->ID, '_wp_attachment_image_alt', true),
				'width'  => isset($meta['width']) ? (int) $meta['width'] : 0,
				'height' => isset($meta['height']) ? (int) $meta['height'] : 0,
			];
		}
		return ['items' => $items];
	}
}
