<?php
/**
 * Base class for Blockive MCP abilities.
 *
 * Wraps the WordPress Abilities API (wp_register_ability()) so each ability
 * only has to describe its own id, schema, and execute() logic. Every call
 * goes through execute_guarded(): the module kill-switch, rate limiting, the
 * "Let AI edit content" switch, read-only OAuth connections, the block
 * editor's post lock, and the audit log.
 *
 * @package Blockive
 */

if (!defined('ABSPATH')) {
	exit; // Exit if accessed directly.
}

abstract class Bpafb_Mcp_Ability
{
	const ABILITY_PREFIX = 'blockive/';

	/**
	 * @var string|null
	 */
	private $cached_id = null;

	/**
	 * Short, unique slug for this ability, e.g. "list-blocks".
	 *
	 * @return string
	 */
	abstract protected function get_slug();

	/**
	 * @return string
	 */
	abstract protected function get_label();

	/**
	 * Description shown to the AI. Says exactly what the ability does.
	 *
	 * @return string
	 */
	abstract protected function get_description();

	/**
	 * @return array JSON Schema for the input.
	 */
	abstract protected function get_input_schema();

	/**
	 * Runs the ability.
	 *
	 * @param array $input Input matching get_input_schema().
	 * @return array|WP_Error
	 */
	abstract public function execute($input = []);

	/**
	 * @return array JSON Schema for the output.
	 */
	protected function get_output_schema()
	{
		return ['type' => 'object'];
	}

	/**
	 * @return string Full ability id, namespaced under blockive/.
	 */
	public function get_id()
	{
		if (null === $this->cached_id) {
			$this->cached_id = self::ABILITY_PREFIX . $this->get_slug();
		}
		return $this->cached_id;
	}

	public function get_slug_name()
	{
		return $this->get_slug();
	}

	public function get_label_text()
	{
		return $this->get_label();
	}

	public function get_description_text()
	{
		return $this->get_description();
	}

	public function get_input_schema_array()
	{
		return $this->get_input_schema();
	}

	public function get_annotations_array()
	{
		return $this->get_annotations();
	}

	/**
	 * @return bool Whether this ability changes site content.
	 */
	public function is_mutating()
	{
		$annotations = $this->get_annotations();
		return empty($annotations['readonly']);
	}

	/**
	 * Read-only abilities: anyone who can edit posts may use them.
	 * Mutating abilities override this with a stricter check.
	 *
	 * @return bool
	 */
	public function check_permission()
	{
		return current_user_can('edit_posts');
	}

	/**
	 * @return array Side-effect annotations. Read-only by default.
	 */
	protected function get_annotations()
	{
		return [
			'readonly'    => true,
			'idempotent'  => true,
			'destructive' => false,
		];
	}

	/**
	 * Annotations for abilities that write.
	 *
	 * @param bool $destructive
	 * @return array
	 */
	protected function write_annotations($destructive = false)
	{
		return [
			'readonly'    => false,
			'idempotent'  => false,
			'destructive' => (bool) $destructive,
		];
	}

	/**
	 * @param string $message
	 * @return WP_Error
	 */
	protected function bad_request($message)
	{
		return new WP_Error('invalid_input', $message, ['status' => 400]);
	}

	/**
	 * @param string $message
	 * @return WP_Error
	 */
	protected function not_found($message)
	{
		return new WP_Error('bpafb_not_found', $message, ['status' => 404]);
	}

	/**
	 * Loads a post the current user may edit.
	 *
	 * @param int      $post_id
	 * @param string[] $types   Allowed post types; empty = any type with the block editor.
	 * @return WP_Post|WP_Error
	 */
	protected function editable_post($post_id, array $types = [])
	{
		$post = get_post((int) $post_id);
		if (!$post || 'trash' === $post->post_status || 'revision' === $post->post_type) {
			return $this->not_found(__('Post not found. Use list-pages or list-posts for valid ids.', 'blockive-premium-addon-for-block'));
		}
		if (!empty($types) && !in_array($post->post_type, $types, true)) {
			return $this->bad_request(sprintf(
				/* translators: 1: post type, 2: allowed post types. */
				__('This tool works on %2$s, not on "%1$s".', 'blockive-premium-addon-for-block'),
				$post->post_type,
				implode(', ', $types)
			));
		}
		if (!current_user_can('edit_post', $post->ID)) {
			return new WP_Error('bpafb_forbidden', __('You are not allowed to edit this item.', 'blockive-premium-addon-for-block'), ['status' => 403]);
		}
		return $post;
	}

	/**
	 * The block editor locks a post while someone has it open. Writing to
	 * it underneath them would be lost on their next save, so a mutation is
	 * refused while another user holds the lock.
	 *
	 * @param array $input
	 * @return WP_Error|null
	 */
	protected function check_post_lock(array $input)
	{
		$post_id = isset($input['post_id']) ? (int) $input['post_id'] : 0;
		if ($post_id <= 0 || !empty($input['ignore_lock'])) {
			return null;
		}
		if (!function_exists('wp_check_post_lock')) {
			require_once ABSPATH . 'wp-admin/includes/post.php';
		}
		$locked_by = wp_check_post_lock($post_id);
		if (!$locked_by) {
			return null;
		}
		$user = get_userdata($locked_by);
		return new WP_Error(
			'post_locked',
			sprintf(
				/* translators: %s: user display name. */
				__('%s has this page open in the block editor right now. Ask them to save and close it first (changes made now would be lost on their next save), or call again with ignore_lock true if the user confirms.', 'blockive-premium-addon-for-block'),
				$user ? $user->display_name : __('Another user', 'blockive-premium-addon-for-block')
			),
			['status' => 409]
		);
	}

	/**
	 * Guarded execution: the only callback the Abilities API ever calls.
	 *
	 * @param array $input
	 * @return array|WP_Error
	 */
	final public function execute_guarded($input = [])
	{
		$input = is_array($input) ? $input : [];

		if (!Bpafb_Mcp_Module::is_enabled()) {
			return new WP_Error('mcp_disabled', __('Blockive MCP is currently disabled on this site.', 'blockive-premium-addon-for-block'), ['status' => 403]);
		}

		$is_mutating = $this->is_mutating();

		$limited = Bpafb_Mcp_Security::rate_limit($is_mutating);
		if (is_wp_error($limited)) {
			return $limited;
		}

		if ($is_mutating) {
			if (!Bpafb_Mcp_Module::are_mutations_enabled()) {
				return new WP_Error('mutations_disabled', __('Editing is turned off in Blockive MCP settings. The site owner can turn on "Let AI Edit Content" in Blockive Templates, MCP.', 'blockive-premium-addon-for-block'), ['status' => 403]);
			}
			if (!Bpafb_Mcp_OAuth::edit_allowed()) {
				return new WP_Error('read_only_connection', __('This connection was approved as read-only. The site owner can reconnect it with editing allowed.', 'blockive-premium-addon-for-block'), ['status' => 403]);
			}
			$lock = $this->check_post_lock($input);
			if (is_wp_error($lock)) {
				return $lock;
			}
		}

		try {
			$result = $this->execute($input);
		} catch (\Throwable $e) {
			$result = new WP_Error('bpafb_mcp_error', sprintf(
				/* translators: %s: error message. */
				__('The tool failed: %s', 'blockive-premium-addon-for-block'),
				$e->getMessage()
			), ['status' => 500]);
		}

		if ($is_mutating) {
			Bpafb_Mcp_Security::audit($this->get_id(), $input, $result);

			$cleared = Bpafb_Mcp_Cache::after_change($input, $result);
			if ($cleared && is_array($result)) {
				$result['cache_cleared'] = $cleared;
			}
		}

		return $result;
	}

	/**
	 * Registers this ability with the WordPress Abilities API.
	 */
	public function register()
	{
		if (!function_exists('wp_register_ability')) {
			return;
		}

		wp_register_ability(
			$this->get_id(),
			[
				'label'               => $this->get_label(),
				'description'         => $this->get_description(),
				'category'            => Bpafb_Mcp_Module::CATEGORY,
				'input_schema'        => $this->get_input_schema(),
				'output_schema'       => $this->get_output_schema(),
				'execute_callback'    => [$this, 'execute_guarded'],
				'permission_callback' => [$this, 'check_permission'],
				'meta'                => $this->get_meta(),
			]
		);
	}

	/**
	 * @return array Ability meta (MCP exposure, annotations).
	 */
	protected function get_meta()
	{
		return [
			'annotations'  => $this->get_annotations(),
			'mcp'          => ['public' => Bpafb_Mcp_Module::is_enabled()],
			'show_in_rest' => true,
		];
	}
}
