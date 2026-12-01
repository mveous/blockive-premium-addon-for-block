<?php
/**
 * Integration layer: forms (Blockive's own Form block first, then other
 * form plugins), safe shortcodes, custom CSS checks, and importing images
 * into the Media Library.
 *
 * @package Blockive
 */

if (!defined('ABSPATH')) {
	exit; // Exit if accessed directly.
}

class Bpafb_Mcp_Integrations
{
	/* ------------------------------------------------------------------
	 * Form plugins
	 * ------------------------------------------------------------------ */

	/**
	 * @return bool Whether the Blockive Form block (Blockive Pro) is on this site.
	 */
	public static function has_form_block()
	{
		return WP_Block_Type_Registry::get_instance()->is_registered(Bpafb_Mcp_Block_Catalog::NS . 'form');
	}

	/**
	 * @return array[] id => label, slug, active, can_create, shortcode
	 */
	public static function form_plugins()
	{
		$plugins = [];
		if (self::has_form_block()) {
			$plugins['blockive'] = ['label' => 'Blockive Form block (built in)', 'slug' => '', 'active' => true, 'can_create' => true, 'shortcode' => ''];
		}
		return $plugins + [
			'cf7'        => ['label' => 'Contact Form 7', 'slug' => 'contact-form-7', 'active' => class_exists('WPCF7_ContactForm'), 'can_create' => true, 'shortcode' => '[contact-form-7 id="%d"]'],
			'mveous'     => ['label' => 'Mveous Contact Form', 'slug' => 'mveous-contact-form', 'active' => class_exists('Mveous_CF_Form'), 'can_create' => class_exists('Mveous_CF_Form') && method_exists('Mveous_CF_Form', 'create'), 'shortcode' => '[mveous_contact_form id="%d"]'],
			'wpforms'    => ['label' => 'WPForms', 'slug' => 'wpforms-lite', 'active' => function_exists('wpforms'), 'can_create' => false, 'shortcode' => '[wpforms id="%d"]'],
			'fluent'     => ['label' => 'Fluent Forms', 'slug' => 'fluentform', 'active' => defined('FLUENTFORM') || function_exists('wpFluentForm'), 'can_create' => false, 'shortcode' => '[fluentform id="%d"]'],
			'ninja'      => ['label' => 'Ninja Forms', 'slug' => 'ninja-forms', 'active' => class_exists('Ninja_Forms'), 'can_create' => false, 'shortcode' => '[ninja_form id=%d]'],
			'forminator' => ['label' => 'Forminator', 'slug' => 'forminator', 'active' => class_exists('Forminator'), 'can_create' => false, 'shortcode' => '[forminator_form id="%d"]'],
		];
	}

	/**
	 * @return array[]
	 */
	public static function form_plugin_status()
	{
		if (!function_exists('get_plugins')) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		$dirs = [];
		foreach (array_keys(get_plugins()) as $file) {
			$dirs[dirname($file)] = true;
		}
		$out = [];
		foreach (self::form_plugins() as $id => $p) {
			$status = $p['active'] ? 'active' : ('' !== $p['slug'] && isset($dirs[$p['slug']]) ? 'installed_inactive' : 'missing');
			$out[]  = [
				'plugin'                   => $id,
				'label'                    => $p['label'],
				'status'                   => $status,
				'can_create_forms_with_ai' => $p['can_create'] && 'active' === $status,
			];
		}
		return $out;
	}

	/**
	 * Forms that already exist: Blockive Form blocks on any post, and the
	 * forms of active form plugins.
	 *
	 * @return array[]
	 */
	public static function list_forms()
	{
		global $wpdb;
		$out = [];

		// Blockive forms are indexed as `_bpafb_form_{id}` post meta when their post is saved.
		$rows = $wpdb->get_results($wpdb->prepare("SELECT post_id, meta_key, meta_value FROM {$wpdb->postmeta} WHERE meta_key LIKE %s LIMIT 100", $wpdb->esc_like('_bpafb_form_') . '%'), ARRAY_A); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- read-only index lookup; no API lists these.
		foreach ((array) $rows as $row) {
			$post = get_post((int) $row['post_id']);
			if (!$post || 'trash' === $post->post_status || !current_user_can('edit_post', $post->ID)) {
				continue;
			}
			$config = maybe_unserialize($row['meta_value']);
			$out[]  = [
				'plugin'   => 'blockive',
				'label'    => 'Blockive Form',
				'form_id'  => substr($row['meta_key'], strlen('_bpafb_form_')),
				'title'    => is_array($config) && !empty($config['name']) ? $config['name'] : 'Form',
				'on_post'  => ['id' => $post->ID, 'title' => $post->post_title, 'type' => $post->post_type],
				'email_to' => is_array($config) && !empty($config['emailTo']) ? $config['emailTo'] : '(site admin email)',
				'fields'   => is_array($config) && !empty($config['fields']) ? count($config['fields']) : 0,
			];
		}

		foreach (self::form_plugins() as $id => $p) {
			if (!$p['active'] || 'blockive' === $id) {
				continue;
			}
			$found = [];
			switch ($id) {
				case 'cf7':
				case 'wpforms':
				case 'forminator':
					$type = ['cf7' => 'wpcf7_contact_form', 'wpforms' => 'wpforms', 'forminator' => 'forminator_forms'][$id];
					foreach (get_posts(['post_type' => $type, 'post_status' => 'publish', 'numberposts' => 50]) as $post) {
						$found[] = [$post->ID, $post->post_title];
					}
					break;
				case 'mveous':
					if (function_exists('mveous_cf_get_table')) {
						$table = mveous_cf_get_table('forms');
						foreach ((array) $wpdb->get_results($wpdb->prepare("SELECT id, title FROM %i WHERE status = 'publish' ORDER BY id DESC LIMIT 50", $table), ARRAY_A) as $r) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- read-only list of another plugin's forms.
							$found[] = [(int) $r['id'], $r['title']];
						}
					}
					break;
				case 'fluent':
				case 'ninja':
					$table = $wpdb->prefix . ('fluent' === $id ? 'fluentform_forms' : 'nf3_forms');
					if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $table)) === $table) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery
						foreach ((array) $wpdb->get_results($wpdb->prepare('SELECT id, title FROM %i ORDER BY id DESC LIMIT 50', $table), ARRAY_A) as $r) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery
							$found[] = [(int) $r['id'], $r['title']];
						}
					}
					break;
			}
			foreach ($found as $f) {
				$out[] = ['plugin' => $id, 'label' => $p['label'], 'form_id' => $f[0], 'title' => $f[1], 'shortcode' => sprintf($p['shortcode'], $f[0])];
			}
		}
		return $out;
	}

	/**
	 * Accepts only a plain, registered shortcode with simple attributes.
	 *
	 * @param string $shortcode
	 * @return string|WP_Error
	 */
	public static function safe_shortcode($shortcode)
	{
		$shortcode = trim((string) $shortcode);
		if (!preg_match('/^\[([a-z0-9_-]+)((?:\s+[a-z0-9_-]+=(?:"[^"\]\[<>]*"|\d+))*)\]$/i', $shortcode, $m)) {
			return new WP_Error('invalid_input', __('That is not a plain shortcode like [name id="5"].', 'blockive-premium-addon-for-block'), ['status' => 400]);
		}
		if (!shortcode_exists($m[1])) {
			/* translators: %s: shortcode tag. */
			return new WP_Error('invalid_input', sprintf(__('The shortcode "%s" is not registered. Is its plugin active?', 'blockive-premium-addon-for-block'), $m[1]), ['status' => 400]);
		}
		return $shortcode;
	}

	/**
	 * Blockive Form block node from a simple field list.
	 *
	 * @param string $title
	 * @param array  $fields    Each: type, label, required, options, width.
	 * @param string $recipient
	 * @param array  $extra     submit_text, success_message, redirect_url, button_color.
	 * @return array AI node for the "form" block.
	 */
	public static function blockive_form_node($title, array $fields, $recipient, array $extra = [])
	{
		$types   = class_exists('Bpafb_Pro_Forms') ? Bpafb_Pro_Forms::FIELD_TYPES : ['text', 'email', 'textarea', 'url', 'tel', 'number', 'date', 'select', 'radio', 'checkbox', 'acceptance', 'hidden'];
		$aliases = ['name' => 'text', 'phone' => 'tel', 'message' => 'textarea', 'subject' => 'text', 'website' => 'url', 'consent' => 'acceptance'];
		$out     = [];
		$used    = [];

		if (empty($fields)) {
			$fields = [
				['type' => 'name', 'label' => 'Name', 'required' => true, 'width' => '50'],
				['type' => 'email', 'label' => 'Email', 'required' => true, 'width' => '50'],
				['type' => 'textarea', 'label' => 'Message', 'required' => true],
			];
		}

		foreach ($fields as $i => $f) {
			$f     = (array) $f;
			$given = strtolower((string) ($f['type'] ?? 'text'));
			$type  = isset($aliases[$given]) ? $aliases[$given] : $given;
			$type  = in_array($type, $types, true) ? $type : 'text';
			$label = sanitize_text_field($f['label'] ?? ucfirst($given));
			$id    = sanitize_key(!empty($f['id']) ? $f['id'] : ('name' === $given ? 'name' : ($label ? sanitize_title($label) : 'field-' . ($i + 1))));
			if ('' === $id || isset($used[$id])) {
				$id .= '-' . ($i + 1);
			}
			$used[$id] = true;
			$field     = [
				'id'       => $id,
				'type'     => $type,
				'label'    => $label,
				'required' => !empty($f['required']),
				'width'    => isset($f['width']) && in_array((string) $f['width'], ['25', '33', '50', '66', '75', '100'], true) ? (string) $f['width'] : '100',
			];
			if ('textarea' === $type) {
				$field['rows'] = 5;
			}
			if (in_array($type, ['select', 'radio', 'checkbox'], true)) {
				$field['options'] = implode("\n", array_map('sanitize_text_field', (array) ($f['options'] ?? ['Option 1', 'Option 2'])));
			}
			if (!empty($f['placeholder'])) {
				$field['placeholder'] = sanitize_text_field($f['placeholder']);
			}
			$out[] = $field;
		}

		$attrs = [
			'formName'    => sanitize_text_field($title),
			'fields'      => $out,
			'emailTo'     => sanitize_email($recipient),
			'actionEmail' => true,
			'actionSave'  => true,
		];
		if (!empty($extra['submit_text'])) {
			$attrs['submitText'] = sanitize_text_field($extra['submit_text']);
		}
		if (!empty($extra['success_message'])) {
			$attrs['successMessage'] = sanitize_text_field($extra['success_message']);
		}
		if (!empty($extra['redirect_url'])) {
			$attrs['actionRedirect'] = true;
			$attrs['redirectUrl']    = esc_url_raw($extra['redirect_url']);
		}
		if (!empty($extra['button_color'])) {
			$attrs['buttonBgColor'] = sanitize_text_field($extra['button_color']);
		}
		return ['block' => 'form', 'attrs' => $attrs];
	}

	/**
	 * Creates a form in a plugin that allows it.
	 *
	 * @param string $plugin    cf7|mveous
	 * @param string $title
	 * @param array  $fields
	 * @param string $recipient
	 * @return array|WP_Error [ plugin, form_id, shortcode ]
	 */
	public static function create_plugin_form($plugin, $title, array $fields, $recipient)
	{
		$plugins = self::form_plugins();
		if (!isset($plugins[$plugin]) || !$plugins[$plugin]['active']) {
			return new WP_Error('bpafb_not_found', __('That form plugin is not active.', 'blockive-premium-addon-for-block'), ['status' => 409]);
		}
		if (!$plugins[$plugin]['can_create']) {
			/* translators: %s: form plugin name. */
			return new WP_Error('not_supported', sprintf(__('%s forms cannot be created by AI. Ask the user to create the form in the plugin, then use list-forms and insert-form.', 'blockive-premium-addon-for-block'), $plugins[$plugin]['label']), ['status' => 409]);
		}
		if (empty($fields)) {
			$fields = [
				['type' => 'name', 'label' => 'Name', 'required' => true],
				['type' => 'email', 'label' => 'Email', 'required' => true],
				['type' => 'textarea', 'label' => 'Message', 'required' => true],
			];
		}
		return 'mveous' === $plugin ? self::create_mveous($title, $fields, $recipient) : self::create_cf7($title, $fields, $recipient);
	}

	private static function create_mveous($title, array $fields, $recipient)
	{
		$map  = ['name' => 'name', 'email' => 'email', 'phone' => 'phone', 'tel' => 'phone', 'text' => 'subject', 'subject' => 'subject', 'textarea' => 'message', 'message' => 'message', 'select' => 'select', 'checkbox' => 'checkbox'];
		$out  = [];
		$used = [];
		foreach ($fields as $i => $f) {
			$f    = (array) $f;
			$type = $map[strtolower((string) ($f['type'] ?? 'text'))] ?? 'subject';
			$id   = 'field_' . $type . (isset($used[$type]) ? '_' . $i : '');
			$used[$type] = true;
			$field = ['id' => $id, 'type' => $type, 'label' => sanitize_text_field($f['label'] ?? ucfirst($type)), 'placeholder' => '', 'required' => !empty($f['required'])];
			if ('select' === $type && !empty($f['options'])) {
				$field['options'] = array_map(static function ($o) {
					return ['label' => sanitize_text_field($o), 'value' => sanitize_title($o)];
				}, (array) $f['options']);
			}
			$out[] = $field;
		}
		$id = Mveous_CF_Form::create(['title' => $title, 'fields' => $out, 'settings' => ['notification_to' => [$recipient]]]);
		if (is_wp_error($id) || !$id) {
			return is_wp_error($id) ? $id : new WP_Error('bpafb_create_failed', __('The form plugin could not create the form.', 'blockive-premium-addon-for-block'), ['status' => 500]);
		}
		return ['plugin' => 'mveous', 'form_id' => (int) $id, 'shortcode' => '[mveous_contact_form id="' . (int) $id . '"]'];
	}

	private static function create_cf7($title, array $fields, $recipient)
	{
		$markup = '';
		$body   = '';
		foreach ($fields as $i => $f) {
			$f     = (array) $f;
			$type  = strtolower((string) ($f['type'] ?? 'text'));
			$label = sanitize_text_field($f['label'] ?? ucfirst($type));
			$name  = 'field-' . ($i + 1) . '-' . sanitize_key($label);
			$req   = !empty($f['required']) ? '*' : '';
			$tag   = ['email' => 'email', 'phone' => 'tel', 'tel' => 'tel', 'textarea' => 'textarea', 'message' => 'textarea', 'checkbox' => 'checkbox', 'select' => 'select'][$type] ?? 'text';
			$extra = 'select' === $tag || 'checkbox' === $tag ? ' ' . implode(' ', array_map(static function ($o) {
				return '"' . str_replace('"', '', sanitize_text_field($o)) . '"';
			}, (array) ($f['options'] ?? ['Yes']))) : '';
			$markup .= '<label>' . esc_html($label) . "\n    [" . $tag . $req . ' ' . $name . $extra . "]</label>\n\n";
			$body   .= $label . ': [' . $name . "]\n";
		}
		$markup .= '[submit "Send"]';

		$id = wp_insert_post(['post_type' => 'wpcf7_contact_form', 'post_title' => sanitize_text_field($title), 'post_status' => 'publish'], true);
		if (is_wp_error($id)) {
			return $id;
		}
		$host = wp_parse_url(home_url(), PHP_URL_HOST);
		update_post_meta($id, '_form', $markup);
		update_post_meta($id, '_mail', ['active' => true, 'subject' => '[_site_title] New message', 'sender' => '[_site_title] <wordpress@' . $host . '>', 'recipient' => $recipient, 'body' => $body, 'additional_headers' => '', 'attachments' => '', 'use_html' => false, 'exclude_blank' => false]);
		update_post_meta($id, '_messages', []);
		update_post_meta($id, '_additional_settings', '');
		update_post_meta($id, '_locale', get_locale());

		return ['plugin' => 'cf7', 'form_id' => (int) $id, 'shortcode' => '[contact-form-7 id="' . (int) $id . '"]'];
	}

	/**
	 * Options to put to the user for one need.
	 *
	 * @param string $need
	 * @return array
	 */
	public static function options_for($need)
	{
		$need = sanitize_key($need);

		if ('contact_form' === $need || 'form' === $need) {
			$plugins = self::form_plugin_status();
			$builtin = self::has_form_block();
			return [
				'need'           => 'contact_form',
				'recommended'    => $builtin ? 'blockive' : 'cf7',
				'installed'      => array_values(wp_list_filter($plugins, ['status' => 'active'])),
				'others'         => array_values(wp_list_filter($plugins, ['status' => 'active'], 'NOT')),
				'existing_forms' => self::list_forms(),
				'question'       => $builtin
					? 'Blockive has its own form block that emails you and saves every message in WordPress, so no extra plugin is needed. Should I use it? Which fields do you want, and which email address should receive the messages?'
					: 'I can build the form with Contact Form 7 (free; install and activate it first if it is missing). Which fields do you want, and which email address should receive the messages?',
			];
		}

		$cap = Bpafb_Mcp_Site_Planner::capabilities();
		if (!isset($cap[$need])) {
			return ['need' => $need, 'error' => 'Unknown need. Use one of: contact_form, ' . implode(', ', array_diff(array_keys($cap), ['contact_form'])) . '.'];
		}
		$row = Bpafb_Mcp_Site_Planner::check_capabilities([$need]);
		$row = $row[0];

		return [
			'need'     => $need,
			'status'   => $row['status'],
			'detail'   => $row,
			'question' => in_array($row['status'], ['active', 'builtin'], true)
				? 'It is ready. Should I connect it to the page? If a plugin form is needed, give me its shortcode or id.'
				: sprintf('This site has no %s yet. Should I plan around %s? You install it (%s), then give me its shortcode or ids so I can place it.', $cap[$need]['label'], $cap[$need]['suggest']['name'], $row['action']),
		];
	}

	/* ------------------------------------------------------------------
	 * CSS
	 * ------------------------------------------------------------------ */

	/**
	 * @param string $css
	 * @return string|WP_Error
	 */
	public static function sanitize_css($css)
	{
		$css = trim((string) $css);
		if ('' === $css || strlen($css) > 20000) {
			return new WP_Error('invalid_input', __('CSS is empty or larger than 20 KB.', 'blockive-premium-addon-for-block'), ['status' => 400]);
		}
		if (preg_match('/<|@import|expression\s*\(|javascript:|behavior\s*:|-moz-binding|url\(\s*[\'"]?\s*(?!https?:|\/|#|data:image\/(?:png|jpe?g|gif|webp|svg\+xml))/i', $css)) {
			return new WP_Error('invalid_input', __('That CSS contains something not allowed (tags, @import, scripts, or unsafe url()).', 'blockive-premium-addon-for-block'), ['status' => 400]);
		}
		if (substr_count($css, '{') !== substr_count($css, '}')) {
			return new WP_Error('invalid_input', __('CSS braces do not match.', 'blockive-premium-addon-for-block'), ['status' => 400]);
		}
		return $css;
	}

	/* ------------------------------------------------------------------
	 * Images
	 * ------------------------------------------------------------------ */

	/**
	 * Downloads an image the user supplied (https URL) into the Media
	 * Library. Only image types are accepted; wp_safe_remote_get() refuses
	 * private / internal addresses.
	 *
	 * @param string $url
	 * @param string $alt
	 * @param int    $post_id Attach to this post (0 = none).
	 * @return array|WP_Error [ id, url, alt ]
	 */
	public static function import_image($url, $alt = '', $post_id = 0)
	{
		if (!current_user_can('upload_files')) {
			return new WP_Error('bpafb_forbidden', __('Your role cannot add files to the site.', 'blockive-premium-addon-for-block'), ['status' => 403]);
		}
		$url = esc_url_raw(trim((string) $url), ['https', 'http']);
		if ('' === $url) {
			return new WP_Error('invalid_input', __('A valid image URL is required.', 'blockive-premium-addon-for-block'), ['status' => 400]);
		}
		$path = (string) wp_parse_url($url, PHP_URL_PATH);
		if (!preg_match('/\.(jpe?g|png|gif|webp|avif|svg)$/i', $path) && false === strpos($url, 'images.unsplash.com') && false === strpos($url, 'images.pexels.com')) {
			return new WP_Error('invalid_input', __('The URL must point to an image file (jpg, png, gif, webp, avif).', 'blockive-premium-addon-for-block'), ['status' => 400]);
		}

		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/media.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';

		$tmp = download_url($url, 30, false);
		if (is_wp_error($tmp)) {
			return $tmp;
		}
		$name = sanitize_file_name(basename($path));
		if (!preg_match('/\.(jpe?g|png|gif|webp|avif)$/i', $name)) {
			$name .= '.jpg';
		}
		$check = wp_check_filetype_and_ext($tmp, $name);
		if (empty($check['type']) || 0 !== strpos($check['type'], 'image/')) {
			wp_delete_file($tmp);
			return new WP_Error('invalid_input', __('That file is not an image this site accepts.', 'blockive-premium-addon-for-block'), ['status' => 400]);
		}
		$id = media_handle_sideload(['name' => $name, 'tmp_name' => $tmp], (int) $post_id);
		if (is_wp_error($id)) {
			wp_delete_file($tmp);
			return $id;
		}
		if ('' !== $alt) {
			update_post_meta($id, '_wp_attachment_image_alt', sanitize_text_field($alt));
		}
		return ['id' => (int) $id, 'url' => (string) wp_get_attachment_url($id), 'alt' => (string) $alt];
	}
}
