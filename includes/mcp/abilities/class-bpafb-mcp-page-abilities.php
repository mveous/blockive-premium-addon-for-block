<?php
/**
 * Page abilities: list / read / validate / preview pages, and create /
 * save / update / duplicate / delete / publish them. Pages are block-editor
 * content (post_content); every write keeps a revision.
 *
 * @package Blockive
 */

if (!defined('ABSPATH')) {
	exit; // Exit if accessed directly.
}

/**
 * Shared helpers for abilities that read or write block content.
 */
abstract class Bpafb_Mcp_Content_Ability extends Bpafb_Mcp_Ability
{
	/**
	 * Post types the content tools work on: pages, posts, Blockive
	 * Templates, and any other public type that uses the block editor.
	 *
	 * @return string[]
	 */
	public static function content_types()
	{
		$types = ['page', 'post', Bpafb_Mcp_Templates::POST_TYPE];
		foreach (get_post_types(['show_in_rest' => true, 'public' => true], 'names') as $type) {
			if ('attachment' !== $type && post_type_supports($type, 'editor') && use_block_editor_for_post_type($type)) {
				$types[] = $type;
			}
		}
		return array_values(array_unique($types));
	}

	/**
	 * @return array JSON schema of one AI block node.
	 */
	public static function node_schema()
	{
		return [
			'type'        => 'object',
			'description' => 'A block: {"block":"heading","attrs":{"content":"Hello","level":2},"inner":[...]}. "block" is a Blockive short name (container, heading, button, icon-box, ...) or a core name (core/paragraph, core/image). "inner" holds child blocks for container / nested-carousel / off-canvas.',
			'properties'  => [
				'block' => ['type' => 'string'],
				'attrs' => ['type' => 'object'],
				'inner' => ['type' => 'array', 'items' => ['type' => 'object']],
				'html'  => ['type' => 'string', 'description' => 'Only for a core block this server cannot write markup for.'],
			],
			'required'    => ['block'],
		];
	}

	/**
	 * @param WP_Post $post
	 * @return array Parsed blocks.
	 */
	protected function load_blocks(WP_Post $post)
	{
		return Bpafb_Mcp_Block_Tree::parse($post->post_content);
	}

	/**
	 * Writes blocks back to a post (as the same status it has) and returns
	 * a short report: validation, element ids, links.
	 *
	 * @param WP_Post  $post
	 * @param array    $blocks
	 * @param string[] $warnings
	 * @param array    $extra    Extra result fields.
	 * @return array|WP_Error
	 */
	protected function save_blocks(WP_Post $post, array $blocks, array $warnings = [], array $extra = [])
	{
		$content = Bpafb_Mcp_Block_Tree::serialize($blocks);
		$done    = wp_update_post(['ID' => $post->ID, 'post_content' => wp_slash($content)], true);
		if (is_wp_error($done)) {
			return $done;
		}
		Bpafb_Mcp_Editor_Heal::mark($post->ID);

		$check = Bpafb_Mcp_Block_Tree::validate($blocks, $post->post_type);
		if (Bpafb_Mcp_Templates::POST_TYPE === $post->post_type) {
			$kind = (string) get_post_meta($post->ID, Bpafb_Mcp_Templates::META_KIND, true);
			$warnings = array_merge($warnings, Bpafb_Mcp_Templates::check_content('' === $kind ? 'single' : $kind, $blocks));
		}

		return array_merge(
			[
				'status'      => 'success',
				'post_id'     => $post->ID,
				'post_status' => get_post_status($post->ID),
				'blocks'      => $check['stats']['blocks'],
				'warnings'    => array_values(array_unique(array_merge($warnings, $check['errors'], $check['warnings']))),
				'suggestions' => $check['suggestions'],
				'edit_url'    => get_edit_post_link($post->ID, 'raw'),
				'preview_url' => get_preview_post_link($post->ID),
			],
			$extra
		);
	}

	/**
	 * @param WP_Post $post
	 * @return array
	 */
	protected function post_row(WP_Post $post)
	{
		return [
			'post_id'     => $post->ID,
			'title'       => $post->post_title,
			'type'        => $post->post_type,
			'status'      => $post->post_status,
			'slug'        => $post->post_name,
			'url'         => 'publish' === $post->post_status ? get_permalink($post) : '',
			'edit_url'    => get_edit_post_link($post->ID, 'raw'),
			'modified'    => $post->post_modified_gmt,
			'uses_blocks' => has_blocks($post->post_content),
			'built_by_ai' => (bool) get_post_meta($post->ID, Bpafb_Mcp_Editor_Heal::META, true),
		];
	}

	/**
	 * Common post_id input property.
	 *
	 * @return array
	 */
	protected function post_id_prop()
	{
		return ['type' => 'integer', 'description' => 'Page / post / Blockive Template id (from list-pages, list-posts, list-templates, create-page).'];
	}
}

/**
 * list-pages
 */
class Bpafb_Mcp_List_Pages_Ability extends Bpafb_Mcp_Content_Ability
{
	protected function get_slug()
	{
		return 'list-pages';
	}

	protected function get_label()
	{
		return __('List Pages', 'blockive-premium-addon-for-block');
	}

	protected function get_description()
	{
		return __('Lists pages (or any block-editor post type) with id, title, status, links and whether the AI built them. Use it to find the post_id before editing. Read-only.', 'blockive-premium-addon-for-block');
	}

	protected function get_input_schema()
	{
		return [
			'type'       => 'object',
			'properties' => [
				'post_type' => ['type' => 'string', 'default' => 'page'],
				'status'    => ['type' => 'string', 'enum' => ['any', 'publish', 'draft', 'pending', 'private', 'future'], 'default' => 'any'],
				'search'    => ['type' => 'string'],
				'per_page'  => ['type' => 'integer', 'minimum' => 1, 'maximum' => 100, 'default' => 50],
				'page'      => ['type' => 'integer', 'minimum' => 1, 'default' => 1],
			],
		];
	}

	public function execute($input = [])
	{
		$type = isset($input['post_type']) ? sanitize_key($input['post_type']) : 'page';
		if (!in_array($type, self::content_types(), true)) {
			return $this->bad_request(sprintf('post_type must be one of: %s.', implode(', ', self::content_types())));
		}
		$status = isset($input['status']) ? sanitize_key($input['status']) : 'any';
		$query  = new WP_Query([
			'post_type'      => $type,
			'post_status'    => 'any' === $status ? ['publish', 'draft', 'pending', 'private', 'future'] : $status,
			's'              => isset($input['search']) ? sanitize_text_field($input['search']) : '',
			'posts_per_page' => isset($input['per_page']) ? min(100, max(1, (int) $input['per_page'])) : 50,
			'paged'          => isset($input['page']) ? max(1, (int) $input['page']) : 1,
			'orderby'        => 'modified',
			'order'          => 'DESC',
		]);
		return [
			'items'       => array_map([$this, 'post_row'], $query->posts),
			'total'       => (int) $query->found_posts,
			'front_page'  => (int) get_option('page_on_front'),
			'posts_page'  => (int) get_option('page_for_posts'),
		];
	}
}

/**
 * get-page
 */
class Bpafb_Mcp_Get_Page_Ability extends Bpafb_Mcp_Content_Ability
{
	protected function get_slug()
	{
		return 'get-page';
	}

	protected function get_label()
	{
		return __('Get Page', 'blockive-premium-addon-for-block');
	}

	protected function get_description()
	{
		return __('Returns one page / post / template: title, status, slug, page template, and its block tree with element_ids (pass include_tree false for just the details). Read-only.', 'blockive-premium-addon-for-block');
	}

	protected function get_input_schema()
	{
		return [
			'type'       => 'object',
			'required'   => ['post_id'],
			'properties' => [
				'post_id'      => $this->post_id_prop(),
				'include_tree' => ['type' => 'boolean', 'default' => true],
			],
		];
	}

	public function execute($input = [])
	{
		$post = $this->editable_post($input['post_id'] ?? 0);
		if (is_wp_error($post)) {
			return $post;
		}
		$row             = $this->post_row($post);
		$row['template'] = (string) get_page_template_slug($post);
		$row['excerpt']  = $post->post_excerpt;
		if (Bpafb_Mcp_Templates::POST_TYPE === $post->post_type) {
			$row['blockive_template'] = Bpafb_Mcp_Templates::describe($post);
		}
		if (!isset($input['include_tree']) || $input['include_tree']) {
			$row['tree'] = Bpafb_Mcp_Block_Tree::to_tree($this->load_blocks($post));
		}
		return $row;
	}
}

/**
 * get-page-tree
 */
class Bpafb_Mcp_Get_Page_Tree_Ability extends Bpafb_Mcp_Content_Ability
{
	protected function get_slug()
	{
		return 'get-page-tree';
	}

	protected function get_label()
	{
		return __('Get Page Block Tree', 'blockive-premium-addon-for-block');
	}

	protected function get_description()
	{
		return __('The block tree of a page with an element_id for every block (a Blockive block\'s uid, or a path like "0.2.1"). Use element_ids with insert-block, update-block, move-block, duplicate-block and delete-block. compact true leaves out attributes. Read-only.', 'blockive-premium-addon-for-block');
	}

	protected function get_input_schema()
	{
		return [
			'type'       => 'object',
			'required'   => ['post_id'],
			'properties' => [
				'post_id' => $this->post_id_prop(),
				'compact' => ['type' => 'boolean', 'default' => false],
			],
		];
	}

	public function execute($input = [])
	{
		$post = $this->editable_post($input['post_id'] ?? 0);
		if (is_wp_error($post)) {
			return $post;
		}
		return [
			'post_id' => $post->ID,
			'title'   => $post->post_title,
			'tree'    => Bpafb_Mcp_Block_Tree::to_tree($this->load_blocks($post), empty($input['compact'])),
		];
	}
}

/**
 * validate-blocks
 */
class Bpafb_Mcp_Validate_Blocks_Ability extends Bpafb_Mcp_Content_Ability
{
	protected function get_slug()
	{
		return 'validate-blocks';
	}

	protected function get_label()
	{
		return __('Validate Blocks', 'blockive-premium-addon-for-block');
	}

	protected function get_description()
	{
		return __('Checks a saved page (post_id) or a block list you plan to save (blocks): unknown or disabled blocks, wrong nesting, missing HTML, h1 count, empty containers, forms without a recipient, core blocks that have a Blockive replacement, placeholder links. Read-only.', 'blockive-premium-addon-for-block');
	}

	protected function get_input_schema()
	{
		return [
			'type'       => 'object',
			'properties' => [
				'post_id'   => $this->post_id_prop(),
				'blocks'    => ['type' => 'array', 'items' => self::node_schema()],
				'post_type' => ['type' => 'string', 'default' => 'page'],
			],
		];
	}

	public function execute($input = [])
	{
		if (!empty($input['post_id'])) {
			$post = $this->editable_post($input['post_id']);
			if (is_wp_error($post)) {
				return $post;
			}
			$result = Bpafb_Mcp_Block_Tree::validate($this->load_blocks($post), $post->post_type);
			if (Bpafb_Mcp_Templates::POST_TYPE === $post->post_type) {
				$kind               = (string) get_post_meta($post->ID, Bpafb_Mcp_Templates::META_KIND, true);
				$result['warnings'] = array_merge($result['warnings'], Bpafb_Mcp_Templates::check_content('' === $kind ? 'single' : $kind, $this->load_blocks($post)));
			}
			return $result;
		}
		if (empty($input['blocks']) || !is_array($input['blocks'])) {
			return $this->bad_request(__('Pass post_id or blocks.', 'blockive-premium-addon-for-block'));
		}
		$type     = isset($input['post_type']) ? sanitize_key($input['post_type']) : 'page';
		$warnings = [];
		Bpafb_Mcp_Block_Tree::begin();
		$blocks = Bpafb_Mcp_Block_Tree::build($input['blocks'], $warnings, ['post_type' => $type]);
		if (is_wp_error($blocks)) {
			return ['valid' => false, 'errors' => [$blocks->get_error_message()], 'warnings' => $warnings, 'suggestions' => [], 'stats' => []];
		}
		$result             = Bpafb_Mcp_Block_Tree::validate($blocks, $type);
		$result['warnings'] = array_merge($warnings, $result['warnings']);
		return $result;
	}
}

/**
 * preview-page
 */
class Bpafb_Mcp_Preview_Page_Ability extends Bpafb_Mcp_Content_Ability
{
	protected function get_slug()
	{
		return 'preview-page';
	}

	protected function get_label()
	{
		return __('Preview Page', 'blockive-premium-addon-for-block');
	}

	protected function get_description()
	{
		return __('Renders a page on the server the way visitors see it and returns a readable outline (headings, text, buttons, links, images per section) plus the preview and edit links, so you can check the result without a browser. Read-only.', 'blockive-premium-addon-for-block');
	}

	protected function get_input_schema()
	{
		return [
			'type'       => 'object',
			'required'   => ['post_id'],
			'properties' => [
				'post_id'     => $this->post_id_prop(),
				'include_html' => ['type' => 'boolean', 'default' => false, 'description' => 'Also return the rendered HTML (first 60 KB).'],
			],
		];
	}

	public function execute($input = [])
	{
		$post = $this->editable_post($input['post_id'] ?? 0);
		if (is_wp_error($post)) {
			return $post;
		}

		global $wp_query;
		$saved_post  = isset($GLOBALS['post']) ? $GLOBALS['post'] : null;
		$GLOBALS['post'] = $post; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- needed so dynamic blocks see the previewed post; restored below.
		setup_postdata($post);
		$html = do_blocks($post->post_content);
		$html = do_shortcode($html);
		wp_reset_postdata();
		$GLOBALS['post'] = $saved_post; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited

		$outline = [];
		$dom     = new DOMDocument();
		$prev    = libxml_use_internal_errors(true);
		$dom->loadHTML('<?xml encoding="utf-8"?><div id="bpafb-root">' . $html . '</div>', LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
		libxml_clear_errors();
		libxml_use_internal_errors($prev);
		$xp = new DOMXPath($dom);
		foreach (iterator_to_array($xp->query('//style|//script|//noscript')) as $junk) {
			$junk->parentNode->removeChild($junk);
		}
		$root = $xp->query('//*[@id="bpafb-root"]')->item(0);
		if ($root) {
			foreach ($root->childNodes as $section) {
				if (!$section instanceof DOMElement || 'style' === $section->nodeName || 'script' === $section->nodeName) {
					continue;
				}
				$row = ['tag' => $section->nodeName, 'class' => wp_html_excerpt($section->getAttribute('class'), 120, '')];
				foreach ($xp->query('.//h1|.//h2|.//h3|.//h4', $section) as $h) {
					$row['headings'][] = $h->nodeName . ': ' . trim($h->textContent);
				}
				foreach ($xp->query('.//a', $section) as $a) {
					$text = trim(preg_replace('/\s+/', ' ', $a->textContent));
					if ('' !== $text) {
						$row['links'][] = $text . ' -> ' . $a->getAttribute('href');
					}
					if (count($row['links'] ?? []) >= 12) {
						break;
					}
				}
				foreach ($xp->query('.//img', $section) as $img) {
					$row['images'][] = $img->getAttribute('src');
				}
				$text        = trim(preg_replace('/\s+/', ' ', $section->textContent));
				$row['text'] = wp_html_excerpt($text, 400, '...');
				if ('' === $text && empty($row['images'])) {
					$row['warning'] = 'This part renders empty.';
				}
				$outline[] = $row;
			}
		}

		$out = [
			'post_id'     => $post->ID,
			'title'       => $post->post_title,
			'status'      => $post->post_status,
			'preview_url' => get_preview_post_link($post),
			'edit_url'    => get_edit_post_link($post->ID, 'raw'),
			'live_url'    => 'publish' === $post->post_status ? get_permalink($post) : '',
			'outline'     => $outline,
			'bytes'       => strlen($html),
		];
		if (!empty($input['include_html'])) {
			$out['html'] = substr($html, 0, 60000);
		}
		return $out;
	}
}

/**
 * list-revisions
 */
class Bpafb_Mcp_List_Revisions_Ability extends Bpafb_Mcp_Content_Ability
{
	protected function get_slug()
	{
		return 'list-revisions';
	}

	protected function get_label()
	{
		return __('List Revisions', 'blockive-premium-addon-for-block');
	}

	protected function get_description()
	{
		return __('Lists saved revisions of a page (newest first) so a change can be undone with restore-revision. Read-only.', 'blockive-premium-addon-for-block');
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
		$items = [];
		foreach (wp_get_post_revisions($post->ID, ['posts_per_page' => 30]) as $rev) {
			$author  = get_userdata($rev->post_author);
			$items[] = ['revision_id' => $rev->ID, 'date' => $rev->post_modified_gmt, 'author' => $author ? $author->display_name : '', 'autosave' => wp_is_post_autosave($rev) ? true : false];
		}
		return ['post_id' => $post->ID, 'revisions' => $items];
	}
}

/**
 * create-page
 */
class Bpafb_Mcp_Create_Page_Ability extends Bpafb_Mcp_Content_Ability
{
	protected function get_slug()
	{
		return 'create-page';
	}

	protected function get_label()
	{
		return __('Create Page', 'blockive-premium-addon-for-block');
	}

	protected function get_description()
	{
		return __('Creates a new page (draft by default) and optionally fills it at once with "blocks" (Blockive blocks first: container sections with heading, button, icon-box, faq, pricing-table, form, ...). Returns post_id and the element_ids. page_template "full-width" style slugs depend on the theme; get-active-theme lists them.', 'blockive-premium-addon-for-block');
	}

	protected function get_input_schema()
	{
		return [
			'type'       => 'object',
			'required'   => ['title'],
			'properties' => [
				'title'           => ['type' => 'string'],
				'blocks'          => ['type' => 'array', 'items' => self::node_schema()],
				'status'          => ['type' => 'string', 'enum' => ['draft', 'pending', 'publish', 'private'], 'default' => 'draft'],
				'slug'            => ['type' => 'string'],
				'parent_id'       => ['type' => 'integer'],
				'page_template'   => ['type' => 'string', 'description' => 'Theme page template slug, e.g. "page-no-title" or a block theme template like "blank".'],
				'post_type'       => ['type' => 'string', 'default' => 'page'],
				'set_as_homepage' => ['type' => 'boolean', 'default' => false, 'description' => 'Make it the front page (needs confirm_publish and a published page).'],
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
		return current_user_can('edit_pages') || current_user_can('edit_posts');
	}

	public function execute($input = [])
	{
		$type = isset($input['post_type']) ? sanitize_key($input['post_type']) : 'page';
		if (!in_array($type, self::content_types(), true) || Bpafb_Mcp_Templates::POST_TYPE === $type) {
			return $this->bad_request(__('Use create-template for Blockive Templates; post_type must be a page or post type.', 'blockive-premium-addon-for-block'));
		}
		$obj = get_post_type_object($type);
		if (!$obj || !current_user_can($obj->cap->create_posts)) {
			return new WP_Error('bpafb_forbidden', __('You are not allowed to create this content type.', 'blockive-premium-addon-for-block'), ['status' => 403]);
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
			$blocks = Bpafb_Mcp_Block_Tree::build((array) $input['blocks'], $warnings, ['post_type' => $type]);
			if (is_wp_error($blocks)) {
				return $blocks;
			}
		}

		$args = [
			'post_type'    => $type,
			'post_title'   => sanitize_text_field($input['title'] ?? ''),
			'post_status'  => $status,
			'post_content' => wp_slash(Bpafb_Mcp_Block_Tree::serialize($blocks)),
		];
		if (!empty($input['slug'])) {
			$args['post_name'] = sanitize_title($input['slug']);
		}
		if (!empty($input['parent_id'])) {
			$args['post_parent'] = absint($input['parent_id']);
		}
		$id = wp_insert_post($args, true);
		if (is_wp_error($id)) {
			return $id;
		}
		if (!empty($input['page_template'])) {
			update_post_meta($id, '_wp_page_template', sanitize_text_field($input['page_template']));
		}
		Bpafb_Mcp_Editor_Heal::mark($id);

		$extra = [];
		if (!empty($input['set_as_homepage'])) {
			if ('publish' === $status && !empty($input['confirm_publish']) && current_user_can('manage_options')) {
				update_option('show_on_front', 'page');
				update_option('page_on_front', $id);
				$extra['homepage'] = true;
			} else {
				$warnings[] = 'Not set as homepage: that needs the page published (status "publish" with confirm_publish true, after the user agreed) and an administrator.';
			}
		}

		$post   = get_post($id);
		$result = $this->save_blocks($post, $blocks, $warnings, $extra);
		if (!is_wp_error($result)) {
			$result['tree'] = Bpafb_Mcp_Block_Tree::to_tree($blocks, false);
			$result['next'] = 'draft' === $status
				? 'Built as a draft. When everything is done, ask the user "Shall I publish it now?" and call publish-content only after a clear yes.'
				: '';
		}
		return $result;
	}
}

/**
 * save-page
 */
class Bpafb_Mcp_Save_Page_Ability extends Bpafb_Mcp_Content_Ability
{
	protected function get_slug()
	{
		return 'save-page';
	}

	protected function get_label()
	{
		return __('Save Page Content', 'blockive-premium-addon-for-block');
	}

	protected function get_description()
	{
		return __('Replaces (mode "replace") or extends (mode "append" / "prepend") the whole content of a page, post or Blockive Template with "blocks". The page keeps its status; a revision is saved first. Use after create-page / create-template or convert-html-to-blocks.', 'blockive-premium-addon-for-block');
	}

	protected function get_input_schema()
	{
		return [
			'type'       => 'object',
			'required'   => ['post_id', 'blocks'],
			'properties' => [
				'post_id' => $this->post_id_prop(),
				'blocks'  => ['type' => 'array', 'items' => self::node_schema()],
				'mode'    => ['type' => 'string', 'enum' => ['replace', 'append', 'prepend'], 'default' => 'replace'],
				'title'   => ['type' => 'string', 'description' => 'Optional new title.'],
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
		$mode     = isset($input['mode']) ? $input['mode'] : 'replace';
		$existing = 'replace' === $mode ? [] : $this->load_blocks($post);
		$warnings = [];

		Bpafb_Mcp_Block_Tree::begin($existing);
		$blocks = Bpafb_Mcp_Block_Tree::build((array) ($input['blocks'] ?? []), $warnings, ['post_type' => $post->post_type]);
		if (is_wp_error($blocks)) {
			return $blocks;
		}
		if ('append' === $mode) {
			$blocks = array_merge($existing, $blocks);
		} elseif ('prepend' === $mode) {
			$blocks = array_merge($blocks, $existing);
		}
		if (!empty($input['title'])) {
			wp_update_post(['ID' => $post->ID, 'post_title' => sanitize_text_field($input['title'])]);
		}
		$result = $this->save_blocks($post, $blocks, $warnings);
		if (!is_wp_error($result)) {
			$result['tree'] = Bpafb_Mcp_Block_Tree::to_tree($blocks, false);
		}
		return $result;
	}
}

/**
 * update-page
 */
class Bpafb_Mcp_Update_Page_Ability extends Bpafb_Mcp_Content_Ability
{
	protected function get_slug()
	{
		return 'update-page';
	}

	protected function get_label()
	{
		return __('Update Page Details', 'blockive-premium-addon-for-block');
	}

	protected function get_description()
	{
		return __('Changes a page\'s title, slug, excerpt, parent, menu order or page template, or its status (publishing needs the user\'s yes: confirm_publish true). Content is not touched; use save-page or the block tools for that.', 'blockive-premium-addon-for-block');
	}

	protected function get_input_schema()
	{
		return [
			'type'       => 'object',
			'required'   => ['post_id'],
			'properties' => [
				'post_id'         => $this->post_id_prop(),
				'title'           => ['type' => 'string'],
				'slug'            => ['type' => 'string'],
				'excerpt'         => ['type' => 'string'],
				'status'          => ['type' => 'string', 'enum' => ['draft', 'pending', 'publish', 'private']],
				'parent_id'       => ['type' => 'integer'],
				'menu_order'      => ['type' => 'integer'],
				'page_template'   => ['type' => 'string'],
				'confirm_publish' => ['type' => 'boolean'],
			],
		];
	}

	protected function get_annotations()
	{
		return $this->write_annotations();
	}

	public function execute($input = [])
	{
		$post = $this->editable_post($input['post_id'] ?? 0, self::content_types());
		if (is_wp_error($post)) {
			return $post;
		}
		$args = ['ID' => $post->ID];
		if (isset($input['title'])) {
			$args['post_title'] = sanitize_text_field($input['title']);
		}
		if (isset($input['slug'])) {
			$args['post_name'] = sanitize_title($input['slug']);
		}
		if (isset($input['excerpt'])) {
			$args['post_excerpt'] = sanitize_textarea_field($input['excerpt']);
		}
		if (isset($input['parent_id'])) {
			$args['post_parent'] = absint($input['parent_id']);
		}
		if (isset($input['menu_order'])) {
			$args['menu_order'] = (int) $input['menu_order'];
		}
		if (!empty($input['status'])) {
			$status = sanitize_key($input['status']);
			$gate   = Bpafb_Mcp_Security::check_publish($status, $input);
			if (is_wp_error($gate)) {
				return $gate;
			}
			if ('publish' === $status && !current_user_can('publish_post', $post->ID)) {
				return new WP_Error('bpafb_forbidden', __('You are not allowed to publish this item.', 'blockive-premium-addon-for-block'), ['status' => 403]);
			}
			$args['post_status'] = $status;
		}
		$done = wp_update_post($args, true);
		if (is_wp_error($done)) {
			return $done;
		}
		if (isset($input['page_template'])) {
			update_post_meta($post->ID, '_wp_page_template', sanitize_text_field($input['page_template']));
		}
		return ['status' => 'success'] + $this->post_row(get_post($post->ID));
	}
}

/**
 * duplicate-page
 */
class Bpafb_Mcp_Duplicate_Page_Ability extends Bpafb_Mcp_Content_Ability
{
	protected function get_slug()
	{
		return 'duplicate-page';
	}

	protected function get_label()
	{
		return __('Duplicate Page', 'blockive-premium-addon-for-block');
	}

	protected function get_description()
	{
		return __('Copies a page, post or Blockive Template (content, template, Blockive template settings) into a new draft with fresh block uids.', 'blockive-premium-addon-for-block');
	}

	protected function get_input_schema()
	{
		return [
			'type'       => 'object',
			'required'   => ['post_id'],
			'properties' => [
				'post_id' => $this->post_id_prop(),
				'title'   => ['type' => 'string'],
			],
		];
	}

	protected function get_annotations()
	{
		return $this->write_annotations();
	}

	public function execute($input = [])
	{
		$post = $this->editable_post($input['post_id'] ?? 0, self::content_types());
		if (is_wp_error($post)) {
			return $post;
		}
		$blocks = $this->load_blocks($post);
		Bpafb_Mcp_Block_Tree::begin($blocks);
		foreach ($blocks as $i => $block) {
			$blocks[$i] = Bpafb_Mcp_Block_Tree::reassign_uids($block);
		}
		$id = wp_insert_post([
			'post_type'    => $post->post_type,
			'post_title'   => !empty($input['title']) ? sanitize_text_field($input['title']) : $post->post_title . ' (copy)',
			'post_status'  => 'draft',
			'post_content' => wp_slash(Bpafb_Mcp_Block_Tree::serialize($blocks)),
			'post_excerpt' => $post->post_excerpt,
			'post_parent'  => $post->post_parent,
		], true);
		if (is_wp_error($id)) {
			return $id;
		}
		foreach (get_post_meta($post->ID) as $key => $values) {
			if ('_wp_page_template' === $key || 0 === strpos($key, '_bpafb_')) {
				if (0 === strpos($key, '_bpafb_form_')) {
					continue;
				}
				update_post_meta($id, $key, maybe_unserialize($values[0]));
			}
		}
		// Re-index Blockive forms with their new ids.
		wp_update_post(['ID' => $id]);
		Bpafb_Mcp_Editor_Heal::mark($id);
		return ['status' => 'success'] + $this->post_row(get_post($id));
	}
}

/**
 * delete-page
 */
class Bpafb_Mcp_Delete_Page_Ability extends Bpafb_Mcp_Content_Ability
{
	protected function get_slug()
	{
		return 'delete-page';
	}

	protected function get_label()
	{
		return __('Delete Page', 'blockive-premium-addon-for-block');
	}

	protected function get_description()
	{
		return __('Moves a page, post or Blockive Template to the trash (it can be restored from the Trash). Needs the user\'s explicit yes: tell them exactly what will be removed, then call with confirm_delete true.', 'blockive-premium-addon-for-block');
	}

	protected function get_input_schema()
	{
		return [
			'type'       => 'object',
			'required'   => ['post_id', 'confirm_delete'],
			'properties' => [
				'post_id'        => $this->post_id_prop(),
				'confirm_delete' => ['type' => 'boolean'],
			],
		];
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
		$post = $this->editable_post($input['post_id'] ?? 0, self::content_types());
		if (is_wp_error($post)) {
			return $post;
		}
		if (!current_user_can('delete_post', $post->ID)) {
			return new WP_Error('bpafb_forbidden', __('You are not allowed to delete this item.', 'blockive-premium-addon-for-block'), ['status' => 403]);
		}
		if ((int) get_option('page_on_front') === $post->ID) {
			return $this->bad_request(__('This is the site\'s homepage. Choose another homepage first (Settings, Reading).', 'blockive-premium-addon-for-block'));
		}
		$done = wp_trash_post($post->ID);
		return $done ? ['status' => 'success', 'post_id' => $post->ID, 'trashed' => true, 'restore' => admin_url('edit.php?post_status=trash&post_type=' . $post->post_type)] : new WP_Error('bpafb_delete_failed', __('Could not move it to the trash.', 'blockive-premium-addon-for-block'), ['status' => 500]);
	}
}

/**
 * restore-revision
 */
class Bpafb_Mcp_Restore_Revision_Ability extends Bpafb_Mcp_Content_Ability
{
	protected function get_slug()
	{
		return 'restore-revision';
	}

	protected function get_label()
	{
		return __('Restore Revision', 'blockive-premium-addon-for-block');
	}

	protected function get_description()
	{
		return __('Puts a page back to an earlier revision (from list-revisions). The current version is kept as a revision too, so this can be undone.', 'blockive-premium-addon-for-block');
	}

	protected function get_input_schema()
	{
		return [
			'type'       => 'object',
			'required'   => ['post_id', 'revision_id'],
			'properties' => [
				'post_id'     => $this->post_id_prop(),
				'revision_id' => ['type' => 'integer'],
			],
		];
	}

	protected function get_annotations()
	{
		return $this->write_annotations();
	}

	public function execute($input = [])
	{
		$post = $this->editable_post($input['post_id'] ?? 0, self::content_types());
		if (is_wp_error($post)) {
			return $post;
		}
		$rev = wp_get_post_revision(absint($input['revision_id'] ?? 0));
		if (!$rev || (int) $rev->post_parent !== $post->ID) {
			return $this->not_found(__('That revision does not belong to this page.', 'blockive-premium-addon-for-block'));
		}
		$done = wp_restore_post_revision($rev->ID);
		if (!$done) {
			return new WP_Error('bpafb_restore_failed', __('Could not restore the revision.', 'blockive-premium-addon-for-block'), ['status' => 500]);
		}
		Bpafb_Mcp_Editor_Heal::mark($post->ID);
		return ['status' => 'success', 'post_id' => $post->ID, 'restored' => $rev->ID, 'edit_url' => get_edit_post_link($post->ID, 'raw')];
	}
}

/**
 * publish-content
 */
class Bpafb_Mcp_Publish_Content_Ability extends Bpafb_Mcp_Content_Ability
{
	protected function get_slug()
	{
		return 'publish-content';
	}

	protected function get_label()
	{
		return __('Publish Content', 'blockive-premium-addon-for-block');
	}

	protected function get_description()
	{
		return __('Publishes drafts you built: pages, posts and Blockive Templates (header, footer, single, archive, popup...). IMPORTANT: ask the user in the chat first ("Shall I publish it now?"); call this only after a clear yes, with confirm_publish true. Publish everything in ONE call so the header and footer go live with the pages. Returns the live links.', 'blockive-premium-addon-for-block');
	}

	protected function get_input_schema()
	{
		return [
			'type'       => 'object',
			'required'   => ['ids', 'confirm_publish'],
			'properties' => [
				'ids'             => ['type' => 'array', 'items' => ['type' => 'integer'], 'minItems' => 1, 'maxItems' => 30],
				'confirm_publish' => ['type' => 'boolean', 'description' => 'Only true after the user explicitly said yes to publishing.'],
			],
		];
	}

	protected function get_annotations()
	{
		return ['readonly' => false, 'idempotent' => true, 'destructive' => false];
	}

	public function check_permission()
	{
		return current_user_can('publish_pages') || current_user_can('publish_posts');
	}

	public function execute($input = [])
	{
		$gate = Bpafb_Mcp_Security::check_publish('publish', $input);
		if (is_wp_error($gate)) {
			return $gate;
		}
		$ids = array_slice(array_values(array_unique(array_filter(array_map('absint', (array) ($input['ids'] ?? []))))), 0, 30);
		if (empty($ids)) {
			return $this->bad_request(__('ids is required.', 'blockive-premium-addon-for-block'));
		}

		$types   = self::content_types();
		$results = [];
		foreach ($ids as $id) {
			$post = get_post($id);
			if (!$post || !in_array($post->post_type, $types, true)) {
				$results[] = ['id' => $id, 'status' => 'skipped', 'reason' => 'Not a page, post or Blockive Template.'];
				continue;
			}
			if (!current_user_can('publish_post', $id) && !current_user_can('edit_post', $id)) {
				$results[] = ['id' => $id, 'status' => 'skipped', 'reason' => 'No permission to publish this item.'];
				continue;
			}
			$row = ['id' => $id, 'title' => $post->post_title, 'type' => $post->post_type];
			if ('publish' === $post->post_status) {
				$row['status'] = 'already_published';
			} else {
				$done = wp_update_post(['ID' => $id, 'post_status' => 'publish'], true);
				if (is_wp_error($done)) {
					$row['status'] = 'failed';
					$row['reason'] = $done->get_error_message();
					$results[]     = $row;
					continue;
				}
				$row['status'] = 'published';
			}
			if ('' === trim($post->post_content)) {
				$row['warning'] = 'It has no content yet: fill it with save-page.';
			}
			if (Bpafb_Mcp_Templates::POST_TYPE === $post->post_type) {
				$t               = Bpafb_Mcp_Templates::describe(get_post($id));
				$row['shows_as'] = $t['kind'] . (isset($t['conditions']) ? ' on ' . implode(', ', wp_list_pluck($t['conditions'], 'type')) : '');
			} else {
				$row['url'] = get_permalink($id);
			}
			$results[] = $row;
		}
		return ['status' => 'success', 'results' => $results, 'home' => home_url('/')];
	}
}
