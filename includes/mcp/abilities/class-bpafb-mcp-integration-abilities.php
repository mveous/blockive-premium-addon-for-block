<?php
/**
 * Integration abilities: forms and "make it work" helpers.
 *
 * @package Blockive
 */

if (!defined('ABSPATH')) {
	exit; // Exit if accessed directly.
}

/**
 * get-integration-options
 */
class Bpafb_Mcp_Get_Integration_Options_Ability extends Bpafb_Mcp_Ability
{
	protected function get_slug()
	{
		return 'get-integration-options';
	}

	protected function get_label()
	{
		return __('Get Integration Options', 'blockive-premium-addon-for-block');
	}

	protected function get_description()
	{
		return __('For one need (contact_form, newsletter, booking, shop, seo, analytics, email_delivery, cache, security) returns what is already on the site, what is built into Blockive, and the exact question to ask the user. ASK THE USER before choosing a plugin, form or email address. Read-only.', 'blockive-premium-addon-for-block');
	}

	protected function get_input_schema()
	{
		return [
			'type'       => 'object',
			'required'   => ['need'],
			'properties' => ['need' => ['type' => 'string', 'enum' => ['contact_form', 'newsletter', 'booking', 'shop', 'seo', 'analytics', 'email_delivery', 'cache', 'security']]],
		];
	}

	public function execute($input = [])
	{
		return Bpafb_Mcp_Integrations::options_for($input['need'] ?? '');
	}
}

/**
 * list-forms
 */
class Bpafb_Mcp_List_Forms_Ability extends Bpafb_Mcp_Ability
{
	protected function get_slug()
	{
		return 'list-forms';
	}

	protected function get_label()
	{
		return __('List Forms', 'blockive-premium-addon-for-block');
	}

	protected function get_description()
	{
		return __('Forms that already exist: forms of active form plugins (with shortcodes) and, with Blockive Pro, Blockive Form blocks on any page. Read-only.', 'blockive-premium-addon-for-block');
	}

	protected function get_input_schema()
	{
		return ['type' => 'object', 'properties' => new stdClass()];
	}

	public function execute($input = [])
	{
		return ['forms' => Bpafb_Mcp_Integrations::list_forms(), 'plugins' => Bpafb_Mcp_Integrations::form_plugin_status()];
	}
}

/**
 * create-form
 */
class Bpafb_Mcp_Create_Form_Ability extends Bpafb_Mcp_Element_Ability
{
	protected function get_slug()
	{
		return 'create-form';
	}

	protected function get_label()
	{
		return __('Create Form', 'blockive-premium-addon-for-block');
	}

	protected function get_description()
	{
		if (Bpafb_Mcp_Integrations::has_form_block()) {
			return __('Creates a working form. plugin "blockive" (recommended, no extra plugin): builds a Blockive Form block - pass post_id (+ parent_id / before / after) to place it right away, or omit post_id to get the block node back. plugin "cf7" or "mveous": creates the form in that plugin and returns its id / shortcode (place it with insert-form). recipient_email is REQUIRED and must come from the user.', 'blockive-premium-addon-for-block');
		}
		return __('Creates a working form in Contact Form 7 (plugin "cf7", must be active) or Mveous Contact Form (plugin "mveous") and returns its id / shortcode. Place it with insert-form. recipient_email is REQUIRED and must come from the user.', 'blockive-premium-addon-for-block');
	}

	/**
	 * @return string[] Form plugins this ability can create forms in.
	 */
	private function plugins()
	{
		return Bpafb_Mcp_Integrations::has_form_block() ? ['blockive', 'cf7', 'mveous'] : ['cf7', 'mveous'];
	}

	protected function get_input_schema()
	{
		return [
			'type'       => 'object',
			'required'   => ['recipient_email'],
			'properties' => [
				'plugin'          => ['type' => 'string', 'enum' => $this->plugins(), 'default' => $this->plugins()[0]],
				'title'           => ['type' => 'string', 'default' => 'Contact form'],
				'fields'          => ['type' => 'array', 'items' => ['type' => 'object'], 'description' => '[{"type":"name|email|tel|text|textarea|select|radio|checkbox|acceptance|date|number|url","label":"Name","required":true,"width":"50","options":["A","B"]}]. Empty = name, email, message.'],
				'recipient_email' => ['type' => 'string'],
				'submit_text'     => ['type' => 'string'],
				'success_message' => ['type' => 'string'],
				'redirect_url'    => ['type' => 'string'],
				'button_color'    => ['type' => 'string'],
				'post_id'         => ['type' => 'integer'],
				'parent_id'       => ['type' => 'string'],
				'position'        => ['type' => 'integer'],
				'before'          => ['type' => 'string'],
				'after'           => ['type' => 'string'],
			],
		];
	}

	public function execute($input = [])
	{
		$email = sanitize_email($input['recipient_email'] ?? '');
		if (!is_email($email)) {
			return $this->bad_request(__('recipient_email must be a valid email address. Ask the user where messages should go.', 'blockive-premium-addon-for-block'));
		}
		$plugin = isset($input['plugin']) ? sanitize_key($input['plugin']) : $this->plugins()[0];
		if (!in_array($plugin, $this->plugins(), true)) {
			return $this->bad_request(sprintf('plugin must be one of: %s.', implode(', ', $this->plugins())));
		}
		$title  = sanitize_text_field($input['title'] ?? 'Contact form');
		$fields = isset($input['fields']) && is_array($input['fields']) ? $input['fields'] : [];

		if ('blockive' !== $plugin) {
			$made = Bpafb_Mcp_Integrations::create_plugin_form($plugin, $title, $fields, $email);
			if (is_wp_error($made)) {
				return $made;
			}
			$made['status'] = 'success';
			$made['next']   = 'Place it with insert-form (plugin "' . $plugin . '", form_id ' . $made['form_id'] . ').';
			return $made;
		}

		$node = Bpafb_Mcp_Integrations::blockive_form_node($title, $fields, $email, $input);
		if (empty($input['post_id'])) {
			return ['status' => 'success', 'plugin' => 'blockive', 'block' => $node, 'next' => 'Insert this node with insert-block (or save-page), e.g. inside the contact section container.'];
		}
		$inserter = new Bpafb_Mcp_Insert_Block_Ability();
		$result   = $inserter->execute(array_merge(array_intersect_key($input, array_flip(['post_id', 'parent_id', 'position', 'before', 'after'])), ['block' => $node]));
		if (is_array($result)) {
			$result['plugin'] = 'blockive';
			$result['note']   = 'Submissions are emailed to ' . $email . ' and saved under Blockive Templates, Form Submissions. Recommend an SMTP plugin so mail is delivered.';
		}
		return $result;
	}
}

/**
 * insert-form
 */
class Bpafb_Mcp_Insert_Form_Ability extends Bpafb_Mcp_Element_Ability
{
	protected function get_slug()
	{
		return 'insert-form';
	}

	protected function get_label()
	{
		return __('Insert Form', 'blockive-premium-addon-for-block');
	}

	protected function get_description()
	{
		return __('Places an existing plugin form on a page: Contact Form 7 uses the Blockive Contact Form 7 block; other plugins (WPForms, Fluent Forms, Ninja, Forminator, Mveous) use a core/shortcode block. Pass plugin + form_id (from list-forms / create-form), or a plain shortcode. For a new Blockive form use create-form.', 'blockive-premium-addon-for-block');
	}

	protected function get_input_schema()
	{
		return [
			'type'       => 'object',
			'required'   => ['post_id'],
			'properties' => [
				'post_id'   => ['type' => 'integer'],
				'plugin'    => ['type' => 'string'],
				'form_id'   => ['type' => 'integer'],
				'shortcode' => ['type' => 'string'],
				'title'     => ['type' => 'string', 'description' => 'Optional heading shown above (CF7 block).'],
				'parent_id' => ['type' => 'string'],
				'position'  => ['type' => 'integer'],
				'before'    => ['type' => 'string'],
				'after'     => ['type' => 'string'],
			],
		];
	}

	public function execute($input = [])
	{
		$plugin = isset($input['plugin']) ? sanitize_key($input['plugin']) : '';
		$node   = null;

		if ('cf7' === $plugin && !empty($input['form_id']) && '' !== Bpafb_Mcp_Block_Catalog::resolve('contact-form-7')) {
			$node = ['block' => 'contact-form-7', 'attrs' => ['formId' => (string) absint($input['form_id']), 'showTitle' => !empty($input['title']), 'title' => sanitize_text_field($input['title'] ?? '')]];
		} else {
			$shortcode = '';
			if (!empty($input['shortcode'])) {
				$shortcode = Bpafb_Mcp_Integrations::safe_shortcode($input['shortcode']);
			} elseif ('' !== $plugin && !empty($input['form_id'])) {
				$plugins = Bpafb_Mcp_Integrations::form_plugins();
				if (empty($plugins[$plugin]['shortcode'])) {
					return $this->bad_request(__('Unknown form plugin. Use list-forms.', 'blockive-premium-addon-for-block'));
				}
				$shortcode = sprintf($plugins[$plugin]['shortcode'], absint($input['form_id']));
			}
			if (is_wp_error($shortcode)) {
				return $shortcode;
			}
			if ('' === $shortcode) {
				return $this->bad_request(__('Pass plugin + form_id, or shortcode.', 'blockive-premium-addon-for-block'));
			}
			$node = ['block' => 'core/shortcode', 'attrs' => ['text' => $shortcode]];
		}

		$inserter = new Bpafb_Mcp_Insert_Block_Ability();
		return $inserter->execute(array_merge(array_intersect_key($input, array_flip(['post_id', 'parent_id', 'position', 'before', 'after'])), ['block' => $node]));
	}
}
