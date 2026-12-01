<?php
/**
 * set-seo: the SEO title, meta description and focus keyword of a page,
 * written into the SEO plugin the site uses.
 *
 * @package Blockive
 */

if (!defined('ABSPATH')) {
	exit; // Exit if accessed directly.
}

class Bpafb_Mcp_Set_Seo_Ability extends Bpafb_Mcp_Ability
{
	const TITLE_MAX       = 60;
	const DESCRIPTION_MAX = 160;

	protected function get_slug()
	{
		return 'set-seo';
	}

	protected function get_label()
	{
		return __('Set SEO Title & Description', 'blockive-premium-addon-for-block');
	}

	protected function get_description()
	{
		return __('Sets the SEO title, meta description and (optionally) focus keyword of a page or post in the SEO plugin the site uses (Yoast SEO, Rank Math, SEOPress, The SEO Framework or Slim SEO). Write them for every page you build: title up to 60 characters, description up to 160, both about that page. Returns the previous values. Without an SEO plugin it changes nothing and says which plugin to suggest.', 'blockive-premium-addon-for-block');
	}

	protected function get_input_schema()
	{
		return [
			'type'       => 'object',
			'required'   => ['post_id'],
			'properties' => [
				'post_id'       => ['type' => 'integer'],
				'title'         => ['type' => 'string', 'description' => 'SEO title shown in search results (up to 60 characters).'],
				'description'   => ['type' => 'string', 'description' => 'Meta description (up to 160 characters).'],
				'focus_keyword' => ['type' => 'string', 'description' => 'Main keyword (Yoast, Rank Math, SEOPress).'],
			],
		];
	}

	protected function get_annotations()
	{
		return ['readonly' => false, 'idempotent' => true, 'destructive' => false];
	}

	/**
	 * Post meta keys per SEO plugin: [title, description, focus keyword].
	 *
	 * @return array<string, array{label: string, active: bool, keys: array}>
	 */
	public static function plugins()
	{
		return [
			'yoast'    => ['label' => 'Yoast SEO', 'active' => defined('WPSEO_VERSION'), 'keys' => ['_yoast_wpseo_title', '_yoast_wpseo_metadesc', '_yoast_wpseo_focuskw']],
			'rankmath' => ['label' => 'Rank Math', 'active' => class_exists('RankMath'), 'keys' => ['rank_math_title', 'rank_math_description', 'rank_math_focus_keyword']],
			'seopress' => ['label' => 'SEOPress', 'active' => defined('SEOPRESS_VERSION'), 'keys' => ['_seopress_titles_title', '_seopress_titles_desc', '_seopress_analysis_target_kw']],
			'tsf'      => ['label' => 'The SEO Framework', 'active' => defined('THE_SEO_FRAMEWORK_VERSION'), 'keys' => ['_genesis_title', '_genesis_description', '']],
			'slimseo'  => ['label' => 'Slim SEO', 'active' => defined('SLIM_SEO_VER'), 'keys' => ['slim_seo', 'slim_seo', '']],
		];
	}

	public function execute($input = [])
	{
		$post = $this->editable_post($input['post_id'] ?? 0);
		if (is_wp_error($post)) {
			return $post;
		}

		$plugin = null;
		foreach (self::plugins() as $id => $p) {
			if ($p['active']) {
				$plugin = ['id' => $id] + $p;
				break;
			}
		}
		if (!$plugin) {
			return [
				'status'  => 'error',
				'message' => 'No SEO plugin is active, so there is nowhere to save an SEO title and description. Suggest the user installs Yoast SEO or Rank Math (both free), then call set-seo again.',
			];
		}

		$values = [
			'title'         => isset($input['title']) ? sanitize_text_field($input['title']) : null,
			'description'   => isset($input['description']) ? sanitize_textarea_field($input['description']) : null,
			'focus_keyword' => isset($input['focus_keyword']) ? sanitize_text_field($input['focus_keyword']) : null,
		];
		if (null === $values['title'] && null === $values['description'] && null === $values['focus_keyword']) {
			return $this->bad_request(__('Give a title, a description or a focus_keyword.', 'blockive-premium-addon-for-block'));
		}

		$warnings = [];
		if (null !== $values['title'] && mb_strlen($values['title']) > self::TITLE_MAX) {
			$warnings[] = sprintf('The title has %d characters; search engines cut it after about %d.', mb_strlen($values['title']), self::TITLE_MAX);
		}
		if (null !== $values['description'] && mb_strlen($values['description']) > self::DESCRIPTION_MAX) {
			$warnings[] = sprintf('The description has %d characters; search engines cut it after about %d.', mb_strlen($values['description']), self::DESCRIPTION_MAX);
		}

		$before = self::read($post->ID, $plugin);
		self::write($post->ID, $plugin, $values, $warnings);

		// Yoast keeps its own index of each post: re-save so it picks up the new values.
		if ('yoast' === $plugin['id']) {
			wp_update_post(['ID' => $post->ID]);
		}

		return [
			'status'   => 'success',
			'post_id'  => $post->ID,
			'plugin'   => $plugin['label'],
			'before'   => $before,
			'after'    => self::read($post->ID, $plugin),
			'warnings' => $warnings,
		];
	}

	/**
	 * @param int   $post_id
	 * @param array $plugin
	 * @return array{title: string, description: string, focus_keyword: string}
	 */
	private static function read($post_id, array $plugin)
	{
		list($title_key, $desc_key, $kw_key) = $plugin['keys'];
		if ('slimseo' === $plugin['id']) {
			$data = (array) get_post_meta($post_id, 'slim_seo', true);
			return ['title' => (string) ($data['title'] ?? ''), 'description' => (string) ($data['description'] ?? ''), 'focus_keyword' => ''];
		}
		return [
			'title'         => (string) get_post_meta($post_id, $title_key, true),
			'description'   => (string) get_post_meta($post_id, $desc_key, true),
			'focus_keyword' => '' !== $kw_key ? (string) get_post_meta($post_id, $kw_key, true) : '',
		];
	}

	/**
	 * @param int      $post_id
	 * @param array    $plugin
	 * @param array    $values   null = leave as it is.
	 * @param string[] $warnings
	 */
	private static function write($post_id, array $plugin, array $values, array &$warnings)
	{
		list($title_key, $desc_key, $kw_key) = $plugin['keys'];

		if ('slimseo' === $plugin['id']) {
			$data = (array) get_post_meta($post_id, 'slim_seo', true);
			foreach (['title', 'description'] as $field) {
				if (null !== $values[$field]) {
					$data[$field] = $values[$field];
				}
			}
			update_post_meta($post_id, 'slim_seo', $data);
		} else {
			if (null !== $values['title']) {
				update_post_meta($post_id, $title_key, $values['title']);
			}
			if (null !== $values['description']) {
				update_post_meta($post_id, $desc_key, $values['description']);
			}
		}

		if (null !== $values['focus_keyword']) {
			if ('' !== $kw_key) {
				update_post_meta($post_id, $kw_key, $values['focus_keyword']);
			} else {
				$warnings[] = $plugin['label'] . ' has no focus keyword field; it was not saved.';
			}
		}
	}
}
