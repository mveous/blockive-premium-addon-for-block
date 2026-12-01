<?php
/**
 * Design abilities: read an HTML design and convert it to Blockive blocks.
 *
 * @package Blockive
 */

if (!defined('ABSPATH')) {
	exit; // Exit if accessed directly.
}

/**
 * analyze-html
 */
class Bpafb_Mcp_Analyze_Html_Ability extends Bpafb_Mcp_Ability
{
	protected function get_slug()
	{
		return 'analyze-html';
	}

	protected function get_label()
	{
		return __('Analyze HTML Design', 'blockive-premium-addon-for-block');
	}

	protected function get_description()
	{
		return __('Reads an HTML design (a page the user pasted or a site to rebuild): its sections with suggested Blockive blocks, header / footer, colours, fonts, images, forms and scripts. Use before convert-html-to-blocks to plan with the user. Read-only.', 'blockive-premium-addon-for-block');
	}

	protected function get_input_schema()
	{
		return ['type' => 'object', 'required' => ['html'], 'properties' => ['html' => ['type' => 'string']]];
	}

	public function execute($input = [])
	{
		return Bpafb_Mcp_Html_Converter::analyze($input['html'] ?? '');
	}
}

/**
 * convert-html-to-blocks
 */
class Bpafb_Mcp_Convert_Html_Ability extends Bpafb_Mcp_Ability
{
	protected function get_slug()
	{
		return 'convert-html-to-blocks';
	}

	protected function get_label()
	{
		return __('Convert HTML to Blockive Blocks', 'blockive-premium-addon-for-block');
	}

	protected function get_description()
	{
		return __('Converts an HTML design to Blockive blocks: each section becomes a Container (with its background), headings / buttons / card rows / FAQs / price plans / lists / forms become the matching Blockive blocks, text becomes core paragraphs. Returns "blocks" for save-page plus "header" and "footer" for Blockive Templates, and what could not be converted. Nothing is saved. Read-only.', 'blockive-premium-addon-for-block');
	}

	protected function get_input_schema()
	{
		return ['type' => 'object', 'required' => ['html'], 'properties' => ['html' => ['type' => 'string']]];
	}

	public function execute($input = [])
	{
		$result = Bpafb_Mcp_Html_Converter::convert($input['html'] ?? '');
		if (is_wp_error($result)) {
			return $result;
		}
		// Dry-run validation, so problems show up before saving.
		$warnings = [];
		Bpafb_Mcp_Block_Tree::begin();
		$built = Bpafb_Mcp_Block_Tree::build($result['blocks'], $warnings, ['post_type' => 'page']);
		$result['check'] = is_wp_error($built)
			? ['valid' => false, 'error' => $built->get_error_message()]
			: ['valid' => true, 'blocks' => count($built), 'warnings' => array_values(array_unique($warnings))];
		return $result;
	}
}
