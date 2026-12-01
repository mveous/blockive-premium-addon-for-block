<?php
/**
 * share-preview: a link anyone can open to see a draft before it is published.
 *
 * @package Blockive
 */

if (!defined('ABSPATH')) {
	exit; // Exit if accessed directly.
}

class Bpafb_Mcp_Share_Preview_Ability extends Bpafb_Mcp_Ability
{
	protected function get_slug()
	{
		return 'share-preview';
	}

	protected function get_label()
	{
		return __('Share Draft Preview', 'blockive-premium-addon-for-block');
	}

	protected function get_description()
	{
		return __('Makes a secret link that lets anyone see a DRAFT page or post without logging in, until it expires (default 48 hours, at most 7 days). Give it to the user so they can check the page on their phone or send it to a colleague before you publish. Making a new link replaces the old one; revoke true turns it off. Published pages do not need it.', 'blockive-premium-addon-for-block');
	}

	protected function get_input_schema()
	{
		return [
			'type'       => 'object',
			'required'   => ['post_id'],
			'properties' => [
				'post_id' => ['type' => 'integer'],
				'hours'   => ['type' => 'integer', 'minimum' => 1, 'maximum' => Bpafb_Mcp_Share_Preview::MAX_HOURS, 'default' => Bpafb_Mcp_Share_Preview::DEFAULT_HOURS],
				'revoke'  => ['type' => 'boolean', 'description' => 'Turn the link off instead of making one.'],
			],
		];
	}

	protected function get_annotations()
	{
		return $this->write_annotations();
	}

	public function execute($input = [])
	{
		$post = $this->editable_post($input['post_id'] ?? 0);
		if (is_wp_error($post)) {
			return $post;
		}

		if (!empty($input['revoke'])) {
			Bpafb_Mcp_Share_Preview::revoke($post->ID);
			return ['status' => 'success', 'post_id' => $post->ID, 'revoked' => true];
		}

		if ('publish' === $post->post_status) {
			return ['status' => 'success', 'post_id' => $post->ID, 'url' => get_permalink($post), 'note' => 'This page is already published; its normal address works for everyone.'];
		}
		if (!in_array($post->post_status, Bpafb_Mcp_Share_Preview::STATUSES, true) || !is_post_type_viewable($post->post_type)) {
			return $this->bad_request(__('Only draft, pending, scheduled or private pages and posts can be shared.', 'blockive-premium-addon-for-block'));
		}

		$link = Bpafb_Mcp_Share_Preview::create($post, isset($input['hours']) ? (int) $input['hours'] : Bpafb_Mcp_Share_Preview::DEFAULT_HOURS);

		return [
			'status'  => 'success',
			'post_id' => $post->ID,
			'url'     => $link['url'],
			'expires' => $link['expires'],
			'note'    => 'Anyone with this link can see the draft until it expires. It is not indexed by search engines.',
		];
	}
}
