<?php
/**
 * Loads Blockive's MCP (Model Context Protocol) integration: the bundled
 * `wordpress/mcp-adapter` library, every MCP class, and the classes that
 * hook themselves into WordPress.
 *
 * Unlike an Elementor add-on, Blockive cannot borrow the adapter library
 * from a page builder, so a copy ships in includes/mcp/vendor. It is only
 * used when no other copy is already loaded (the canonical "MCP Adapter"
 * plugin, Elementor, or another plugin that bundles it): PHP cannot load
 * the same class twice, and the first copy is always the one in charge.
 *
 * The WordPress Abilities API itself (`wp_register_ability()`) is part of
 * WordPress core since 6.9. On older WordPress versions the module stays
 * off and the MCP screen explains why.
 *
 * @package Blockive
 */

if (!defined('ABSPATH')) {
	exit; // Exit if accessed directly.
}

final class Bpafb_Mcp_Loader
{
	/**
	 * @var bool
	 */
	private static $booted = false;

	/**
	 * Loads and starts everything. Runs on `plugins_loaded`, from the main
	 * plugin bootstrap, so every other plugin's autoloader is registered by
	 * now and the "is a copy already loaded?" check below is reliable.
	 */
	public static function boot()
	{
		if (self::$booted) {
			return;
		}
		self::$booted = true;

		self::load_library();
		self::load_files();

		new Bpafb_Mcp_Module();
		new Bpafb_Mcp_Admin_Page();
		new Bpafb_Mcp_OAuth();
		Bpafb_Mcp_Editor_Heal::init();
		Bpafb_Mcp_Share_Preview::init();
	}

	/**
	 * Makes the MCP adapter classes available.
	 */
	private static function load_library()
	{
		if (class_exists('\WP\MCP\Core\McpAdapter')) {
			return;
		}

		$base = __DIR__ . '/vendor/wordpress/';
		$map  = [
			'WP\\McpSchema\\' => $base . 'php-mcp-schema/src/',
			'WP\\MCP\\'       => $base . 'mcp-adapter/includes/',
		];

		spl_autoload_register(
			static function ($class) use ($map) {
				foreach ($map as $prefix => $dir) {
					if (0 !== strpos($class, $prefix)) {
						continue;
					}
					$file = $dir . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
					if (is_readable($file)) {
						require_once $file;
					}
					return;
				}
			}
		);

		if (!defined('WP_MCP_DIR')) {
			define('WP_MCP_DIR', $base . 'mcp-adapter/');
		}

		// Starting it the way the MCP Adapter plugin does (instead of only
		// calling McpAdapter::instance()) defines WP_MCP_VERSION, so the
		// adapter does not log a "bundled copy" deprecation notice.
		if (!defined('WP_MCP_VERSION') && class_exists('\WP\MCP\Plugin')) {
			\WP\MCP\Plugin::instance();
		}
	}

	/**
	 * Requires every MCP class file, in dependency order.
	 */
	private static function load_files()
	{
		$files = [
			'class-bpafb-mcp-security.php',
			'class-bpafb-mcp-cache.php',
			'class-bpafb-mcp-share-preview.php',
			'class-bpafb-mcp-oauth.php',
			'class-bpafb-mcp-ability.php',
			'class-bpafb-mcp-block-catalog.php',
			'class-bpafb-mcp-block-guide.php',
			'class-bpafb-mcp-static-markup.php',
			'class-bpafb-mcp-core-markup.php',
			'class-bpafb-mcp-block-tree.php',
			'class-bpafb-mcp-templates.php',
			'class-bpafb-mcp-site-planner.php',
			'class-bpafb-mcp-integrations.php',
			'class-bpafb-mcp-html-converter.php',
			'class-bpafb-mcp-editor-heal.php',
			'abilities/class-bpafb-mcp-block-abilities.php',
			'abilities/class-bpafb-mcp-guide-abilities.php',
			'abilities/class-bpafb-mcp-site-abilities.php',
			'abilities/class-bpafb-mcp-page-abilities.php',
			'abilities/class-bpafb-mcp-element-abilities.php',
			'abilities/class-bpafb-mcp-template-abilities.php',
			'abilities/class-bpafb-mcp-post-abilities.php',
			'abilities/class-bpafb-mcp-menu-abilities.php',
			'abilities/class-bpafb-mcp-share-abilities.php',
			'abilities/class-bpafb-mcp-seo-abilities.php',
			'abilities/class-bpafb-mcp-integration-abilities.php',
			'abilities/class-bpafb-mcp-design-abilities.php',
			'abilities/class-bpafb-mcp-prompt-abilities.php',
			'class-bpafb-mcp-module.php',
			'class-bpafb-mcp-admin-page.php',
			'class-bpafb-mcp-connect-files.php',
		];

		foreach ($files as $file) {
			require_once __DIR__ . '/' . $file;
		}
	}
}
