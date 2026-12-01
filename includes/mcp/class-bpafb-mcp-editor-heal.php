<?php
/**
 * Safety net for blocks written over MCP.
 *
 * Static Blockive blocks keep their HTML in the post. The MCP server writes
 * that HTML itself (Bpafb_Mcp_Static_Markup), but if it ever differs
 * from what the block's save() makes in the browser - for example after a
 * block update - the editor would show "This block contains unexpected or
 * invalid content". On posts the AI built or edited, this script rebuilds
 * every such Blockive block from its own attributes the moment the editor
 * opens, so the person never sees a warning and nothing is lost.
 *
 * @package Blockive
 */

if (!defined('ABSPATH')) {
	exit; // Exit if accessed directly.
}

class Bpafb_Mcp_Editor_Heal
{
	/** Post meta set on every post an MCP tool wrote. */
	const META = '_bpafb_mcp_built';

	public static function init()
	{
		add_action('enqueue_block_editor_assets', [__CLASS__, 'enqueue']);
		add_action('init', [__CLASS__, 'register_meta']);
	}

	public static function register_meta()
	{
		register_meta('post', self::META, [
			'type'          => 'integer',
			'single'        => true,
			'show_in_rest'  => false,
			'auth_callback' => static function ($allowed, $meta_key, $post_id) {
				return current_user_can('edit_post', $post_id);
			},
		]);
	}

	/**
	 * Marks a post as written by the AI (time of the last write).
	 *
	 * @param int $post_id
	 */
	public static function mark($post_id)
	{
		if ($post_id > 0) {
			update_post_meta($post_id, self::META, time());
		}
	}

	public static function enqueue()
	{
		$post_id = 0;
		if (isset($_GET['post'])) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only screen check.
			$post_id = absint(wp_unslash($_GET['post'])); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		}
		if ($post_id <= 0 || !get_post_meta($post_id, self::META, true)) {
			return;
		}

		wp_enqueue_script(
			'bpafb-mcp-editor-heal',
			BPAFB_URL . 'assets/js/mcp-editor-heal.js',
			['wp-blocks', 'wp-data', 'wp-block-editor', 'wp-dom-ready', 'wp-notices', 'wp-i18n'],
			BPAFB_VERSION,
			true
		);
		wp_localize_script('bpafb-mcp-editor-heal', 'bpafbMcpHeal', [
			'namespace' => Bpafb_Mcp_Block_Catalog::NS,
			'message'   => __('Blockive refreshed %d AI-built block(s) to the latest version. Save the page to keep it.', 'blockive-premium-addon-for-block'),
		]);
	}
}
