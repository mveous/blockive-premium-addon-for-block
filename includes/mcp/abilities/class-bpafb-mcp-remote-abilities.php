<?php
/**
 * Remote site abilities (other WordPress sites the owner connected).
 *
 * @package Blockive
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Remote site tools. The AI only ever sees a site_id and a name, never a
 * credential, and can only do what the connection's scopes allow.
 */
abstract class Bpafb_Mcp_Remote_Ability extends Bpafb_Mcp_Ability {

	protected function get_output_schema() {
		return array( 'type' => 'object' );
	}

	/** Remote connections are an administrator feature. */
	public function check_permission() {
		return current_user_can( 'manage_options' );
	}
}

class Bpafb_Mcp_List_Remote_Sites_Ability extends Bpafb_Mcp_Remote_Ability {

	protected function get_slug() {
		return 'list-remote-sites';
	}

	protected function get_label() {
		return __( 'List Remote Sites', 'blockive-premium-addon-for-block' );
	}

	protected function get_description() {
		return __( 'Lists the OTHER WordPress sites the owner connected for AI help (name, address, permissions, last test). These are separate from this site. Credentials are never shown. Read-only.', 'blockive-premium-addon-for-block' );
	}

	protected function get_input_schema() {
		return array( 'type' => 'object', 'properties' => new stdClass() );
	}

	public function execute( $input = array() ) {
		return array( 'sites' => Bpafb_Mcp_Remote_Sites::list_sites(), 'note' => 'Add or remove sites in Blockive Templates, MCP, Other WordPress Sites.' );
	}
}

class Bpafb_Mcp_Test_Remote_Site_Ability extends Bpafb_Mcp_Remote_Ability {

	protected function get_slug() {
		return 'test-remote-site';
	}

	protected function get_label() {
		return __( 'Test Remote Site', 'blockive-premium-addon-for-block' );
	}

	protected function get_description() {
		return __( 'Checks that a connected remote site accepts its stored credential. Read-only on the remote site.', 'blockive-premium-addon-for-block' );
	}

	protected function get_input_schema() {
		return array( 'type' => 'object', 'required' => array( 'site_id' ), 'properties' => array( 'site_id' => array( 'type' => 'string' ) ) );
	}

	public function execute( $input = array() ) {
		return Bpafb_Mcp_Remote_Sites::test( sanitize_key( $input['site_id'] ?? '' ) );
	}
}

class Bpafb_Mcp_Remote_List_Content_Ability extends Bpafb_Mcp_Remote_Ability {

	protected function get_slug() {
		return 'remote-list-content';
	}

	protected function get_label() {
		return __( 'List Remote Content', 'blockive-premium-addon-for-block' );
	}

	protected function get_description() {
		return __( 'Lists pages or posts on a connected remote site (id, title, status, link). Read-only.', 'blockive-premium-addon-for-block' );
	}

	protected function get_input_schema() {
		return array(
			'type'       => 'object',
			'required'   => array( 'site_id' ),
			'properties' => array(
				'site_id' => array( 'type' => 'string' ),
				'type'    => array( 'type' => 'string', 'enum' => array( 'pages', 'posts' ), 'default' => 'pages' ),
				'search'  => array( 'type' => 'string' ),
			),
		);
	}

	public function execute( $input = array() ) {
		$type = in_array( $input['type'] ?? 'pages', array( 'pages', 'posts' ), true ) ? $input['type'] : 'pages';
		$args = array( 'per_page' => 20, 'context' => 'edit', 'status' => 'any' );
		if ( ! empty( $input['search'] ) ) {
			$args['search'] = sanitize_text_field( $input['search'] );
		}

		$res = Bpafb_Mcp_Remote_Sites::request( sanitize_key( $input['site_id'] ?? '' ), 'GET', $type, $args );
		if ( is_wp_error( $res ) ) {
			return $res;
		}

		return array(
			'items' => array_map(
				static function ( $p ) {
					return array(
						'id'     => $p['id'] ?? 0,
						'title'  => $p['title']['raw'] ?? ( $p['title']['rendered'] ?? '' ),
						'status' => $p['status'] ?? '',
						'link'   => $p['link'] ?? '',
					);
				},
				$res
			),
		);
	}
}

class Bpafb_Mcp_Remote_Create_Draft_Ability extends Bpafb_Mcp_Remote_Ability {

	protected function get_slug() {
		return 'remote-create-draft';
	}

	protected function get_label() {
		return __( 'Create Remote Draft', 'blockive-premium-addon-for-block' );
	}

	protected function get_description() {
		return __( 'Creates a DRAFT page or post on a connected remote site (needs the "draft" permission on that connection). Always a draft; it cannot publish. Content: "blocks" (Blockive / core block nodes, built into block markup here; Blockive blocks render on the remote site only if it has Blockive) or plain HTML in "content".', 'blockive-premium-addon-for-block' );
	}

	protected function get_input_schema() {
		return array(
			'type'       => 'object',
			'required'   => array( 'site_id', 'title' ),
			'properties' => array(
				'site_id' => array( 'type' => 'string' ),
				'type'    => array( 'type' => 'string', 'enum' => array( 'pages', 'posts' ), 'default' => 'posts' ),
				'title'   => array( 'type' => 'string' ),
				'content' => array( 'type' => 'string' ),
				'blocks'  => array( 'type' => 'array', 'items' => array( 'type' => 'object' ) ),
			),
		);
	}

	protected function get_annotations() {
		return array( 'readonly' => false, 'idempotent' => false, 'destructive' => false );
	}

	public function execute( $input = array() ) {
		$type = in_array( $input['type'] ?? 'posts', array( 'pages', 'posts' ), true ) ? $input['type'] : 'posts';

		$content = wp_kses_post( $input['content'] ?? '' );
		if ( ! empty( $input['blocks'] ) && is_array( $input['blocks'] ) ) {
			$warnings = array();
			Bpafb_Mcp_Block_Tree::begin();
			$blocks = Bpafb_Mcp_Block_Tree::build( $input['blocks'], $warnings, array( 'post_type' => 'pages' === $type ? 'page' : 'post' ) );
			if ( is_wp_error( $blocks ) ) {
				return $blocks;
			}
			$content = Bpafb_Mcp_Block_Tree::serialize( $blocks );
		}

		$res = Bpafb_Mcp_Remote_Sites::request(
			sanitize_key( $input['site_id'] ?? '' ),
			'POST',
			$type,
			array(
				'title'   => sanitize_text_field( $input['title'] ?? '' ),
				'content' => $content,
				'status'  => 'draft',
			)
		);
		if ( is_wp_error( $res ) ) {
			return $res;
		}

		return array( 'status' => 'success', 'remote_id' => $res['id'] ?? 0, 'link' => $res['link'] ?? '', 'draft' => true );
	}
}
