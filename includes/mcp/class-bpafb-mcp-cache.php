<?php
/**
 * Clears page caches after the AI changes something, so the user sees the
 * change on the live site straight away.
 *
 * Runs after every successful editing ability (see
 * Bpafb_Mcp_Ability::execute_guarded()). A change to a published Blockive
 * Template (header, footer, post layout) shows on many pages, so it clears
 * the whole site cache; draft templates clear nothing.
 *
 * Each cache plugin is called only when it is active, through its own
 * public API. Other caches can hook `bpafb/mcp/purge_cache`.
 *
 * @package Blockive
 */

if (!defined('ABSPATH')) {
	exit; // Exit if accessed directly.
}

final class Bpafb_Mcp_Cache
{
	/**
	 * Purges what an ability changed.
	 *
	 * @param array $input  Ability input.
	 * @param mixed $result Ability result.
	 * @return string[] Names of the caches that were cleared.
	 */
	public static function after_change(array $input, $result)
	{
		if (is_wp_error($result) || (is_array($result) && 'error' === ($result['status'] ?? ''))) {
			return [];
		}

		$ids = self::changed_ids($input, is_array($result) ? $result : []);
		$all = false;
		$posts = [];
		foreach ($ids as $id) {
			$post = get_post($id);
			if (!$post) {
				continue;
			}
			clean_post_cache($id);
			if (Bpafb_Mcp_Templates::POST_TYPE === $post->post_type) {
				// A draft template is not on the site yet; a trashed one just left it.
				$all = $all || in_array($post->post_status, ['publish', 'trash'], true);
			} elseif ('auto-draft' !== $post->post_status) {
				// Also trashed or unpublished pages, so their old copy is not served.
				$posts[] = $id;
			}
		}

		if ($all) {
			return self::purge_all();
		}
		return $posts ? self::purge_posts($posts) : [];
	}

	/**
	 * Post ids an ability touched, from its input and its result.
	 *
	 * @param array $input
	 * @param array $result
	 * @return int[]
	 */
	public static function changed_ids(array $input, array $result)
	{
		$ids = [];
		foreach (['post_id', 'template_id', 'page_id', 'header_footer_id'] as $key) {
			foreach ([$input, $result] as $source) {
				if (!empty($source[$key]) && is_numeric($source[$key])) {
					$ids[] = (int) $source[$key];
				}
			}
		}
		foreach (['ids', 'post_ids'] as $key) {
			if (!empty($input[$key]) && is_array($input[$key])) {
				$ids = array_merge($ids, array_map('intval', $input[$key]));
			}
		}
		return array_values(array_unique(array_filter($ids)));
	}

	/**
	 * @param int[] $ids Published post ids.
	 * @return string[] Caches cleared.
	 */
	public static function purge_posts(array $ids)
	{
		$done = [];
		foreach ($ids as $id) {
			if (function_exists('rocket_clean_post')) {
				rocket_clean_post($id);
				$done[] = 'WP Rocket';
			}
			if (defined('LSCWP_V')) {
				do_action('litespeed_purge_post', $id);
				$done[] = 'LiteSpeed Cache';
			}
			if (function_exists('w3tc_flush_post')) {
				w3tc_flush_post($id);
				$done[] = 'W3 Total Cache';
			}
			if (function_exists('wp_cache_post_change')) {
				wp_cache_post_change($id);
				$done[] = 'WP Super Cache';
			}
			if (function_exists('wpfc_clear_post_cache_by_id')) {
				wpfc_clear_post_cache_by_id($id);
				$done[] = 'WP Fastest Cache';
			}
			if (class_exists('Cache_Enabler')) {
				do_action('cache_enabler_clear_page_cache_by_post', $id);
				$done[] = 'Cache Enabler';
			}
			if (function_exists('sg_cachepress_purge_cache')) {
				sg_cachepress_purge_cache(get_permalink($id));
				$done[] = 'SiteGround Speed Optimizer';
			}
			if (defined('WPHB_VERSION')) {
				do_action('wphb_clear_page_cache', $id);
				$done[] = 'Hummingbird';
			}
			if (class_exists('WpeCommon') && method_exists('WpeCommon', 'purge_varnish_cache')) {
				WpeCommon::purge_varnish_cache($id);
				$done[] = 'WP Engine';
			}
		}

		// No per-page purge in these: clear everything.
		if (class_exists('Breeze_PurgeCache')) {
			do_action('breeze_clear_all_cache');
			$done[] = 'Breeze';
		}
		if (defined('NGINX_HELPER_BASEPATH')) {
			do_action('rt_nginx_helper_purge_all');
			$done[] = 'Nginx Helper';
		}

		/**
		 * Lets other caches clear these posts.
		 *
		 * @param int[] $ids
		 */
		do_action('bpafb/mcp/purge_cache', $ids);

		return array_values(array_unique($done));
	}

	/**
	 * @return string[] Caches cleared.
	 */
	public static function purge_all()
	{
		$done = [];
		if (function_exists('rocket_clean_domain')) {
			rocket_clean_domain();
			$done[] = 'WP Rocket';
		}
		if (defined('LSCWP_V')) {
			do_action('litespeed_purge_all');
			$done[] = 'LiteSpeed Cache';
		}
		if (function_exists('w3tc_flush_all')) {
			w3tc_flush_all();
			$done[] = 'W3 Total Cache';
		}
		if (function_exists('wp_cache_clear_cache')) {
			wp_cache_clear_cache();
			$done[] = 'WP Super Cache';
		}
		if (function_exists('wpfc_clear_all_cache')) {
			wpfc_clear_all_cache(true);
			$done[] = 'WP Fastest Cache';
		}
		if (class_exists('Cache_Enabler')) {
			do_action('cache_enabler_clear_complete_cache');
			$done[] = 'Cache Enabler';
		}
		if (function_exists('sg_cachepress_purge_everything')) {
			sg_cachepress_purge_everything();
			$done[] = 'SiteGround Speed Optimizer';
		}
		if (defined('WPHB_VERSION')) {
			do_action('wphb_clear_page_cache');
			$done[] = 'Hummingbird';
		}
		if (class_exists('WpeCommon') && method_exists('WpeCommon', 'purge_varnish_cache')) {
			WpeCommon::purge_varnish_cache();
			$done[] = 'WP Engine';
		}
		if (class_exists('Breeze_PurgeCache')) {
			do_action('breeze_clear_all_cache');
			$done[] = 'Breeze';
		}
		if (defined('NGINX_HELPER_BASEPATH')) {
			do_action('rt_nginx_helper_purge_all');
			$done[] = 'Nginx Helper';
		}

		/** This action is documented in purge_posts(). Empty = the whole site. */
		do_action('bpafb/mcp/purge_cache', []);

		return array_values(array_unique($done));
	}
}
