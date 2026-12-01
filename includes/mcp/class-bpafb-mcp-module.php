<?php
/**
 * Blockive's own MCP server for the block editor.
 *
 * Server: POST /wp-json/blockive/mcp (Streamable HTTP, JSON-RPC). It is
 * built on the WordPress Abilities API and the `wordpress/mcp-adapter`
 * library (bundled; see Bpafb_Mcp_Loader).
 *
 * Read-only abilities (discovery, reading pages, previews) are on whenever
 * the server is on. Abilities that change content are registered only
 * after the site owner turns on "Let AI Edit Content" on the MCP screen
 * (or via the `bpafb/mcp/mutations_enabled` filter).
 *
 * @package Blockive
 */

if (!defined('ABSPATH')) {
	exit; // Exit if accessed directly.
}

class Bpafb_Mcp_Module
{
	const CATEGORY         = 'blockive';
	const MUTATIONS_FILTER = 'bpafb/mcp/mutations_enabled';
	const ENABLED_OPTION   = 'bpafb_mcp_enabled';
	const ENABLED_FILTER   = 'bpafb/mcp/enabled';
	const SERVER_ID        = 'blockive-mcp-server';
	const SERVER_NAMESPACE = 'blockive';
	const SERVER_ROUTE     = 'mcp';

	/**
	 * @var Bpafb_Mcp_Module|null
	 */
	private static $instance = null;

	/**
	 * @var Bpafb_Mcp_Ability[]
	 */
	private $abilities = [];

	/**
	 * @var Bpafb_Mcp_Ability[]
	 */
	private $prompt_abilities = [];

	/**
	 * @return Bpafb_Mcp_Module
	 */
	public static function instance()
	{
		if (null === self::$instance) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	public function __construct()
	{
		self::$instance = $this;

		add_action('wp_abilities_api_categories_init', [$this, 'register_category']);
		add_action('wp_abilities_api_init', [$this, 'register_abilities']);

		if (self::is_active()) {
			\WP\MCP\Core\McpAdapter::instance();
			add_action('mcp_adapter_init', [$this, 'register_server']);
			add_filter('mcp_adapter_prompt_name', [$this, 'filter_prompt_name'], 10, 2);
		}
	}

	/**
	 * @return bool Whether the Abilities API and the MCP adapter are both available.
	 */
	public static function is_active()
	{
		return function_exists('wp_register_ability') && class_exists('\WP\MCP\Core\McpAdapter');
	}

	/**
	 * @return bool Whether the MCP server should exist (on by default).
	 */
	public static function is_enabled()
	{
		$on = '1' === (string) get_option(self::ENABLED_OPTION, '1');
		return (bool) apply_filters(self::ENABLED_FILTER, $on); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- prefixed constant.
	}

	/**
	 * @return bool Whether abilities that change content are available (off by default).
	 */
	public static function are_mutations_enabled()
	{
		if (class_exists('Bpafb_Mcp_Admin_Page')) {
			return Bpafb_Mcp_Admin_Page::are_mutations_enabled();
		}
		return (bool) apply_filters(self::MUTATIONS_FILTER, false); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- prefixed constant.
	}

	/**
	 * @return Bpafb_Mcp_Ability[]
	 */
	public function get_abilities()
	{
		if (!empty($this->abilities)) {
			return $this->abilities;
		}

		$this->abilities = [
			// Start here.
			new Bpafb_Mcp_Get_Build_Guide_Ability(),
			new Bpafb_Mcp_Check_Requirements_Ability(),
			// Blocks.
			new Bpafb_Mcp_List_Blocks_Ability(),
			new Bpafb_Mcp_Get_Block_Schema_Ability(),
			new Bpafb_Mcp_Search_Blocks_Ability(),
			new Bpafb_Mcp_Get_Block_Defaults_Ability(),
			new Bpafb_Mcp_Get_Block_Styles_Schema_Ability(),
			new Bpafb_Mcp_Map_Design_Ability(),
			// Site.
			new Bpafb_Mcp_Get_Site_Information_Ability(),
			new Bpafb_Mcp_Get_Active_Theme_Ability(),
			new Bpafb_Mcp_Get_Active_Plugins_Ability(),
			new Bpafb_Mcp_Get_Post_Types_Ability(),
			new Bpafb_Mcp_Get_Taxonomies_Ability(),
			new Bpafb_Mcp_Get_Website_Capabilities_Ability(),
			new Bpafb_Mcp_Get_Global_Styles_Ability(),
			// Reading content.
			new Bpafb_Mcp_List_Pages_Ability(),
			new Bpafb_Mcp_Get_Page_Ability(),
			new Bpafb_Mcp_Get_Page_Tree_Ability(),
			new Bpafb_Mcp_Validate_Blocks_Ability(),
			new Bpafb_Mcp_Preview_Page_Ability(),
			new Bpafb_Mcp_List_Revisions_Ability(),
			new Bpafb_Mcp_List_Templates_Ability(),
			new Bpafb_Mcp_List_Posts_Ability(),
			new Bpafb_Mcp_Get_Post_Ability(),
			new Bpafb_Mcp_List_Media_Ability(),
			// Design & integrations.
			new Bpafb_Mcp_Analyze_Html_Ability(),
			new Bpafb_Mcp_Convert_Html_Ability(),
			new Bpafb_Mcp_Get_Integration_Options_Ability(),
			new Bpafb_Mcp_List_Forms_Ability(),
			// Other sites.
			new Bpafb_Mcp_List_Remote_Sites_Ability(),
			new Bpafb_Mcp_Test_Remote_Site_Ability(),
			new Bpafb_Mcp_Remote_List_Content_Ability(),
		];

		if (static::are_mutations_enabled()) {
			$this->abilities = array_merge($this->abilities, [
				new Bpafb_Mcp_Create_Page_Ability(),
				new Bpafb_Mcp_Save_Page_Ability(),
				new Bpafb_Mcp_Add_Container_Ability(),
				new Bpafb_Mcp_Insert_Block_Ability(),
				new Bpafb_Mcp_Update_Block_Ability(),
				new Bpafb_Mcp_Move_Block_Ability(),
				new Bpafb_Mcp_Duplicate_Block_Ability(),
				new Bpafb_Mcp_Delete_Block_Ability(),
				new Bpafb_Mcp_Add_Custom_Css_Ability(),
				new Bpafb_Mcp_Update_Page_Ability(),
				new Bpafb_Mcp_Duplicate_Page_Ability(),
				new Bpafb_Mcp_Delete_Page_Ability(),
				new Bpafb_Mcp_Restore_Revision_Ability(),
				new Bpafb_Mcp_Create_Template_Ability(),
				new Bpafb_Mcp_Update_Template_Ability(),
				new Bpafb_Mcp_Create_Header_Footer_Ability(),
				new Bpafb_Mcp_Publish_Content_Ability(),
				new Bpafb_Mcp_Create_Form_Ability(),
				new Bpafb_Mcp_Insert_Form_Ability(),
				new Bpafb_Mcp_Create_Post_Ability(),
				new Bpafb_Mcp_Update_Post_Ability(),
				new Bpafb_Mcp_Delete_Post_Ability(),
				new Bpafb_Mcp_Assign_Terms_Ability(),
				new Bpafb_Mcp_Set_Featured_Image_Ability(),
				new Bpafb_Mcp_Import_Image_Ability(),
				new Bpafb_Mcp_Remote_Create_Draft_Ability(),
			]);
		}

		return $this->abilities;
	}

	/**
	 * @return Bpafb_Mcp_Ability[]
	 */
	public function get_prompt_abilities()
	{
		if (empty($this->prompt_abilities)) {
			$this->prompt_abilities = [
				new Bpafb_Mcp_Build_Website_Prompt(),
				new Bpafb_Mcp_Check_Site_Prompt(),
				new Bpafb_Mcp_Block_Guide_Prompt(),
				new Bpafb_Mcp_Make_It_Work_Prompt(),
			];
		}
		return $this->prompt_abilities;
	}

	/**
	 * Short prompt names ("build-website" instead of "blockive-build-website").
	 *
	 * @param string $name
	 * @param mixed  $ability
	 * @return string
	 */
	public function filter_prompt_name($name, $ability)
	{
		$prefix = Bpafb_Mcp_Ability::ABILITY_PREFIX;
		if (is_object($ability) && method_exists($ability, 'get_name') && 0 === strpos($ability->get_name(), $prefix)) {
			return substr($ability->get_name(), strlen($prefix));
		}
		return $name;
	}

	/**
	 * The MCP "instructions" sent to the client when it connects.
	 *
	 * @return string
	 */
	public static function get_server_instructions()
	{
		return implode("\n", [
			'Blockive builds WordPress block-editor (Gutenberg) pages with the Blockive block set (free + Pro) and the Blockive Template Builder.',
			'To build or redesign a website/page: FIRST call blockive-get-build-guide (pass the site type) and follow its workflow. It also reports which plugins are missing.',
			'Block priority: Blockive blocks (source "blockive") first - container for every section/row/column, heading, button, icon-box, image-box, icon-list, funfact, pricing-table, faq, tabs, testimonial-carousel, team, form, mega-menu. WordPress core blocks only where no Blockive block fits (core/paragraph for body text, core/image for single images). Never use core/html for content or layout.',
			'Templates priority: the header, footer, single-post layout, archives, search, 404 and popups ALWAYS go into Blockive Templates (blockive-create-header-footer / blockive-create-template), never into page content. Check blockive-list-templates first to avoid duplicates. Template Builder blocks (tb-site-logo, tb-post-content, tb-archive-posts, tb-copyright...) belong only in templates.',
			'Use blockive-list-blocks to see every block, blockive-search-blocks to find one, and blockive-get-block-schema before using a block (exact attribute names, list item shapes, example). Never guess attribute names.',
			'Blocks are sent as {"block":"heading","attrs":{...},"inner":[...]}. Static block HTML is generated for you. Every Blockive block also takes the shared Advanced attributes (bpafbContainerPadding*, bpafbContainerBgColor / Gradient / ImageUrl, border, shadow, bpafbAnimationType, bpafbHtmlId) - see blockive-get-block-styles-schema.',
			'Forms must WORK: the Blockive form block sends email and saves submissions with no extra plugin (blockive-create-form). ASK THE USER which email address receives messages; never pick an email, plugin or form yourself. Other plugins: blockive-get-integration-options, then insert-form.',
			'Everything starts as a draft. The user may be in a plain chat with no admin access, so do it all from here: when the pages and templates are built, summarise in two or three lines and ask once "Shall I publish it now?". Only after a clear yes call blockive-publish-content ONCE with every id (pages and templates) and confirm_publish true, then give the live links. If publishing is switched off the tool says so; then give the edit links. Deleting also needs the user\'s yes (confirm_delete).',
			'To EDIT an existing page: blockive-list-pages for the post_id, blockive-get-page-tree for element_ids, then update-block / insert-block / move-block / duplicate-block / delete-block; finish with blockive-validate-blocks and blockive-preview-page. Change only what was asked.',
			'Talk to the user in plain words: no tool names, no JSON. Never invent image URLs, prices, phone numbers, emails or reviews of real people. You cannot install plugins: tell the user what to install.',
			'Slash commands: build-website, check-site, make-it-work, block-guide.',
		]);
	}

	/**
	 * @return array[] Metadata of every exposed ability (admin screen).
	 */
	public function get_tools_metadata()
	{
		$items = [];
		foreach ($this->get_abilities() as $ability) {
			$items[] = [
				'id'           => $ability->get_id(),
				'slug'         => $ability->get_slug_name(),
				'label'        => $ability->get_label_text(),
				'description'  => $ability->get_description_text(),
				'input_schema' => $ability->get_input_schema_array(),
				'mutating'     => $ability->is_mutating(),
				'annotations'  => $ability->get_annotations_array(),
			];
		}
		return $items;
	}

	public function register_category()
	{
		if (!function_exists('wp_register_ability_category')) {
			return;
		}
		wp_register_ability_category(self::CATEGORY, [
			'label'       => __('Blockive', 'blockive-premium-addon-for-block'),
			'description' => __('Build and edit block-editor pages with Blockive blocks and templates.', 'blockive-premium-addon-for-block'),
		]);
	}

	/**
	 * Registers every ability (each still checks permissions on every call).
	 */
	public function register_abilities()
	{
		if (!self::is_active()) {
			return;
		}
		foreach ($this->get_abilities() as $ability) {
			$ability->register();
		}
		foreach ($this->get_prompt_abilities() as $ability) {
			$ability->register();
		}
	}

	/**
	 * Creates the Blockive MCP server (on `mcp_adapter_init`).
	 *
	 * @param \WP\MCP\Core\McpAdapter $adapter
	 */
	public function register_server($adapter)
	{
		if (!self::is_enabled() || !($adapter instanceof \WP\MCP\Core\McpAdapter)) {
			return;
		}

		$tools = [];
		foreach ($this->get_abilities() as $ability) {
			$tools[] = $ability->get_id();
		}
		$prompts = [];
		foreach ($this->get_prompt_abilities() as $ability) {
			$prompts[] = $ability->get_id();
		}

		$result = $adapter->create_server(
			self::SERVER_ID,
			self::SERVER_NAMESPACE,
			self::SERVER_ROUTE,
			__('Blockive MCP', 'blockive-premium-addon-for-block'),
			self::get_server_instructions(),
			defined('BPAFB_VERSION') ? BPAFB_VERSION : '0.0.0',
			[\WP\MCP\Transport\HttpTransport::class],
			\WP\MCP\Infrastructure\ErrorHandling\ErrorLogMcpErrorHandler::class,
			\WP\MCP\Infrastructure\Observability\NullMcpObservabilityHandler::class,
			$tools,
			[],
			$prompts
		);

		if (is_wp_error($result) && defined('WP_DEBUG') && WP_DEBUG) {
			// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- debug-only diagnostics.
			error_log(sprintf('[Blockive MCP] Server registration failed: %s', $result->get_error_message()));
		}
	}
}
