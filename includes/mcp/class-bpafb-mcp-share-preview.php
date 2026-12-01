<?php
/**
 * Share links for drafts: a secret link that lets anyone see one draft page
 * or post until the link expires, without logging in. The AI hands it to the
 * user in the chat so they can check a page on any device before publishing.
 *
 * Only a hash of the secret is stored. A shared view is marked noindex and
 * not cached, and the link stops working when it expires, is revoked, or the
 * post is published (the normal address works then).
 *
 * @package Blockive
 */

if (!defined('ABSPATH')) {
	exit; // Exit if accessed directly.
}

final class Bpafb_Mcp_Share_Preview
{
	const QUERY_VAR    = 'bpafb_share';
	const META_HASH    = '_bpafb_mcp_share_hash';
	const META_EXPIRES = '_bpafb_mcp_share_expires';

	const DEFAULT_HOURS = 48;
	const MAX_HOURS     = 168;

	/**
	 * Statuses a share link can show (never trash or auto-draft).
	 */
	const STATUSES = ['draft', 'pending', 'future', 'private'];

	public static function init()
	{
		add_action('pre_get_posts', [__CLASS__, 'allow_shared_post']);
	}

	/**
	 * Creates (or replaces) the share link of a post.
	 *
	 * @param WP_Post $post
	 * @param int     $hours
	 * @return array{url: string, expires: string}
	 */
	public static function create(WP_Post $post, $hours = self::DEFAULT_HOURS)
	{
		$hours   = max(1, min(self::MAX_HOURS, (int) $hours));
		$key     = wp_generate_password(32, false, false);
		$expires = time() + $hours * HOUR_IN_SECONDS;

		update_post_meta($post->ID, self::META_HASH, hash('sha256', $key));
		update_post_meta($post->ID, self::META_EXPIRES, $expires);

		$id_var = 'page' === $post->post_type ? 'page_id' : 'p';
		$args   = [$id_var => $post->ID, self::QUERY_VAR => $key];
		if (!in_array($post->post_type, ['post', 'page'], true)) {
			$args['post_type'] = $post->post_type;
		}

		return [
			'url'     => add_query_arg($args, home_url('/')),
			'expires' => gmdate('c', $expires),
		];
	}

	/**
	 * @param int $post_id
	 */
	public static function revoke($post_id)
	{
		delete_post_meta($post_id, self::META_HASH);
		delete_post_meta($post_id, self::META_EXPIRES);
	}

	/**
	 * Front end: when the main query asks for one post with a valid share
	 * key, let it include that post's unpublished statuses.
	 *
	 * @param WP_Query $query
	 */
	public static function allow_shared_post($query)
	{
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- a share link is opened by visitors; the secret key is the check.
		if (is_admin() || !$query->is_main_query() || empty($_GET[self::QUERY_VAR])) {
			return;
		}
		$key     = sanitize_text_field(wp_unslash($_GET[self::QUERY_VAR]));
		$post_id = isset($_GET['page_id']) ? absint($_GET['page_id']) : (isset($_GET['p']) ? absint($_GET['p']) : 0);
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
		if (!$post_id || '' === $key || !self::is_valid($post_id, $key)) {
			return;
		}

		$query->set('post_status', array_merge(['publish'], self::STATUSES));

		// A shared draft must never land in a page cache or a search index.
		if (!defined('DONOTCACHEPAGE')) {
			define('DONOTCACHEPAGE', true);
		}
		nocache_headers();
		add_filter('wp_robots', 'wp_robots_no_robots');
	}

	/**
	 * @param int    $post_id
	 * @param string $key
	 * @return bool
	 */
	private static function is_valid($post_id, $key)
	{
		$post = get_post($post_id);
		if (!$post || !in_array($post->post_status, self::STATUSES, true) || !is_post_type_viewable($post->post_type)) {
			return false;
		}
		$hash    = (string) get_post_meta($post_id, self::META_HASH, true);
		$expires = (int) get_post_meta($post_id, self::META_EXPIRES, true);

		return '' !== $hash && $expires > time() && hash_equals($hash, hash('sha256', $key));
	}
}
