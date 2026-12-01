<?php
/**
 * MCP prompts: slash commands in clients such as Claude Code
 * (/mcp__blockive__build-website). A prompt returns a message for the
 * model to act on; it changes nothing by itself.
 *
 * @package Blockive
 */

if (!defined('ABSPATH')) {
	exit; // Exit if accessed directly.
}

abstract class Bpafb_Mcp_Prompt_Ability extends Bpafb_Mcp_Ability
{
	/**
	 * @param string $text
	 * @return array
	 */
	protected function message($text)
	{
		return [
			'messages' => [
				[
					'role'    => 'user',
					'content' => ['type' => 'text', 'text' => $text],
				],
			],
		];
	}

	protected function get_meta()
	{
		$meta              = parent::get_meta();
		$meta['mcp']['type'] = 'prompt';
		return $meta;
	}
}

/**
 * /build-website
 */
class Bpafb_Mcp_Build_Website_Prompt extends Bpafb_Mcp_Prompt_Ability
{
	protected function get_slug()
	{
		return 'build-website';
	}

	protected function get_label()
	{
		return __('Build a website', 'blockive-premium-addon-for-block');
	}

	protected function get_description()
	{
		return __('Describe the website you want (or paste an HTML design). The AI plans it with Blockive blocks and templates first, checks what the site still needs, builds the pages, header and footer as drafts and gives you a checklist.', 'blockive-premium-addon-for-block');
	}

	protected function get_input_schema()
	{
		return [
			'type'       => 'object',
			'properties' => [
				'brief' => ['type' => 'string', 'description' => 'What the website is for: business, audience, sections, colours, tone.'],
				'html'  => ['type' => 'string', 'description' => 'Optional HTML design to reproduce.'],
			],
		];
	}

	public function execute($input = [])
	{
		$brief = trim((string) ($input['brief'] ?? ''));
		$html  = trim((string) ($input['html'] ?? ''));
		$lines = [
			'Build a website on this WordPress site with the blockive tools (block editor / Gutenberg).',
			'',
			'' !== $brief ? 'What to build: ' . $brief : 'What to build: not specified. Ask the user ONE short question about the business and the sections they want, then continue.',
		];
		if ('' !== $html) {
			$lines[] = '';
			$lines[] = 'Reproduce this HTML design faithfully (same sections, order, copy and colours) as real Blockive blocks: analyze-html, convert-html-to-blocks, create-page + save-page, and put its header / footer into Blockive Templates (create-template). Then replace leftovers with Blockive blocks:';
			$lines[] = $html;
		}
		$lines[] = '';
		$lines[] = 'Workflow:';
		foreach (Bpafb_Mcp_Get_Build_Guide_Ability::workflow() as $step) {
			$lines[] = $step;
		}
		$lines[] = '';
		$lines[] = 'Rules:';
		foreach (Bpafb_Mcp_Get_Build_Guide_Ability::rules() as $rule) {
			$lines[] = '- ' . $rule;
		}
		$lines[] = '';
		$lines[] = 'Start now by calling blockive-get-build-guide with a site_type that matches the request.';
		return $this->message(implode("\n", $lines));
	}
}

/**
 * /check-site
 */
class Bpafb_Mcp_Check_Site_Prompt extends Bpafb_Mcp_Prompt_Ability
{
	protected function get_slug()
	{
		return 'check-site';
	}

	protected function get_label()
	{
		return __('Check what the site needs', 'blockive-premium-addon-for-block');
	}

	protected function get_description()
	{
		return __('Checks what your kind of website needs (forms, shop, SEO, email delivery, analytics) and which Blockive Templates are missing, and tells you what to do.', 'blockive-premium-addon-for-block');
	}

	protected function get_input_schema()
	{
		return ['type' => 'object', 'properties' => ['site_type' => ['type' => 'string']]];
	}

	public function execute($input = [])
	{
		$type = trim((string) ($input['site_type'] ?? ''));
		return $this->message(
			'Call blockive-check-requirements' . ('' !== $type ? ' with site_type "' . $type . '"' : '') . ' and blockive-list-templates. ' .
			'Then explain in plain, non-technical words: (1) what is ready (a placed Contact Form 7 form counts as a working contact form), (2) each plugin the site owner still needs to install or activate and why, with the link from the result, (3) which Blockive Templates are missing (header, footer, and for blogs a single post template), (4) the order to do it in. ' .
			'You cannot install plugins; do not claim you did. Offer to build the missing templates and pages.'
		);
	}
}

/**
 * /block-guide
 */
class Bpafb_Mcp_Block_Guide_Prompt extends Bpafb_Mcp_Prompt_Ability
{
	protected function get_slug()
	{
		return 'block-guide';
	}

	protected function get_label()
	{
		return __('Block guide', 'blockive-premium-addon-for-block');
	}

	protected function get_description()
	{
		return __('Explains what each Blockive block is for, where on a page to use it, and what it needs.', 'blockive-premium-addon-for-block');
	}

	protected function get_input_schema()
	{
		return ['type' => 'object', 'properties' => ['block' => ['type' => 'string', 'description' => 'Optional block name, e.g. "pricing-table". Empty = overview.']]];
	}

	public function execute($input = [])
	{
		$block = sanitize_text_field($input['block'] ?? '');
		if ('' !== $block) {
			return $this->message('Call blockive-get-block-schema for "' . $block . '" and explain it to the user: what it is for, where on a page to put it, what it needs, its main settings, and one example. Keep it short and practical.');
		}
		return $this->message('Call blockive-list-blocks. Present the Blockive blocks grouped by page section (layout, hero, features, stats, pricing, FAQ, social proof, contact, navigation, blog, shop, templates), one line each from use_for, and flag the ones that need images, real data or a plugin. Mention the core fallback blocks briefly. Offer to build a page with them.');
	}
}

/**
 * /make-it-work
 */
class Bpafb_Mcp_Make_It_Work_Prompt extends Bpafb_Mcp_Prompt_Ability
{
	protected function get_slug()
	{
		return 'make-it-work';
	}

	protected function get_label()
	{
		return __('Make the site work', 'blockive-premium-addon-for-block');
	}

	protected function get_description()
	{
		return __('Finds the forms, sign-ups, bookings and shop parts on a page that are not connected yet, asks you which option and email address to use, and connects them.', 'blockive-premium-addon-for-block');
	}

	protected function get_input_schema()
	{
		return ['type' => 'object', 'properties' => ['page' => ['type' => 'string', 'description' => 'Page title or id. Empty = ask.']]];
	}

	public function execute($input = [])
	{
		$page = trim((string) ($input['page'] ?? ''));
		return $this->message(
			'Make the ' . ('' !== $page ? 'page "' . $page . '"' : 'page the user means (use blockive-list-pages and ask if unclear)') . ' fully functional. ' .
			'1) blockive-get-page-tree and blockive-validate-blocks to find contact sections without a working form, placeholder links ("#"), buttons that go nowhere, missing images, and parts that need a plugin (booking, shop, newsletter). ' .
			'2) For each need call blockive-get-integration-options and ask the user ONE grouped question: which option for each, the email address that should receive form messages, and the real links. Never choose a plugin or an email address for them. ' .
			'3) Act on the answers: update-block (emailTo, links), create-form (Blockive form, or CF7 / Mveous) and insert-form for plugin forms. For plugins you cannot create forms in, tell the user exactly what to create and what to send you. ' .
			'4) You cannot install plugins: tell the user what to install and wait. ' .
			'5) Finish with blockive-validate-blocks and a short checklist: what works now and what still needs the user (SMTP so mail is delivered, a test submission, real images).'
		);
	}
}
