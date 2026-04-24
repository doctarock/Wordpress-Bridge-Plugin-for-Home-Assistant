<?php
/**
 * Plugin Name: Nova Site Bridge
 * Plugin URI: https://example.com/
 * Description: Authenticated REST bridge for Nova to create and update posts, inspect diagnostics, run health checks, manage plugins, and monitor site health from the observer.
 * Version: 0.4.0
 * Author: Nova
 * License: GPL-2.0-or-later
 */

if (!defined('ABSPATH')) {
	exit;
}

define('NOVA_SITE_BRIDGE_OPTION', 'nova_site_bridge_settings');
define('NOVA_SITE_BRIDGE_MONITOR_STATE_OPTION', 'nova_site_bridge_monitor_state');
define('NOVA_SITE_BRIDGE_NAMESPACE', 'nova-bridge/v1');
define('NOVA_SITE_BRIDGE_MAX_CLOCK_SKEW', 300);
define('NOVA_SITE_BRIDGE_MONITOR_HOOK', 'nova_site_bridge_monitor_event');

function nova_site_bridge_require_admin_includes() {
	if (!function_exists('get_plugins')) {
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
	}
	if (!class_exists('Plugin_Upgrader')) {
		require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';
	}
	if (!function_exists('download_url')) {
		require_once ABSPATH . 'wp-admin/includes/file.php';
	}
	if (!function_exists('media_handle_sideload')) {
		require_once ABSPATH . 'wp-admin/includes/media.php';
	}
	if (!function_exists('wp_generate_attachment_metadata')) {
		require_once ABSPATH . 'wp-admin/includes/image.php';
	}
}

function nova_site_bridge_default_settings() {
	return array(
		'key_id' => '',
		'shared_secret' => '',
		'monitor_enabled' => 0,
		'monitor_interval' => 'hourly',
		'monitor_auto_update_plugins' => 0,
		'monitor_auto_recover' => 0,
		'monitor_recovery_deactivate_plugins' => '',
	);
}

function nova_site_bridge_allowed_monitor_intervals() {
	return array(
		'fifteen_minutes' => 'Every 15 minutes',
		'hourly' => 'Hourly',
		'twicedaily' => 'Twice daily',
		'daily' => 'Daily',
	);
}

function nova_site_bridge_parse_plugin_list($value) {
	if (is_array($value)) {
		$items = $value;
	} else {
		$items = preg_split('/[\r\n,]+/', (string) $value);
	}
	$plugins = array();
	foreach ((array) $items as $item) {
		$plugin_file = sanitize_text_field(trim((string) $item));
		if ($plugin_file !== '') {
			$plugins[] = $plugin_file;
		}
	}
	return array_values(array_unique($plugins));
}

function nova_site_bridge_get_settings() {
	$saved = get_option(NOVA_SITE_BRIDGE_OPTION, array());
	if (!is_array($saved)) {
		$saved = array();
	}
	return array_merge(nova_site_bridge_default_settings(), $saved);
}

function nova_site_bridge_update_settings($input) {
	$current = nova_site_bridge_get_settings();
	$allowed_intervals = nova_site_bridge_allowed_monitor_intervals();
	$monitor_interval = sanitize_key((string) ($input['monitor_interval'] ?? $current['monitor_interval']));
	if (!isset($allowed_intervals[$monitor_interval])) {
		$monitor_interval = (string) $current['monitor_interval'];
	}
	$next = array(
		'key_id' => sanitize_text_field($input['key_id'] ?? $current['key_id']),
		'shared_secret' => trim(wp_unslash($input['shared_secret'] ?? $current['shared_secret'])),
		'monitor_enabled' => empty($input['monitor_enabled']) ? 0 : 1,
		'monitor_interval' => $monitor_interval ?: 'hourly',
		'monitor_auto_update_plugins' => empty($input['monitor_auto_update_plugins']) ? 0 : 1,
		'monitor_auto_recover' => empty($input['monitor_auto_recover']) ? 0 : 1,
		'monitor_recovery_deactivate_plugins' => implode("\n", nova_site_bridge_parse_plugin_list($input['monitor_recovery_deactivate_plugins'] ?? $current['monitor_recovery_deactivate_plugins'])),
	);
	nova_site_bridge_sync_monitor_schedule($next);
	return $next;
}

function nova_site_bridge_register_settings() {
	register_setting(
		'nova_site_bridge',
		NOVA_SITE_BRIDGE_OPTION,
		array(
			'type' => 'array',
			'sanitize_callback' => 'nova_site_bridge_update_settings',
			'default' => nova_site_bridge_default_settings(),
		)
	);

	add_settings_section(
		'nova_site_bridge_main',
		'Connection',
		function () {
			echo '<p>Use the same key ID and shared secret in the observer `save_wordpress_site` tool.</p>';
		},
		'nova-site-bridge'
	);

	add_settings_field(
		'nova_site_bridge_key_id',
		'Key ID',
		'nova_site_bridge_render_key_id_field',
		'nova-site-bridge',
		'nova_site_bridge_main'
	);

	add_settings_field(
		'nova_site_bridge_shared_secret',
		'Shared Secret',
		'nova_site_bridge_render_shared_secret_field',
		'nova-site-bridge',
		'nova_site_bridge_main'
	);

	add_settings_section(
		'nova_site_bridge_monitor',
		'Site Monitor',
		function () {
			echo '<p>Run scheduled health checks with optional plugin updates and guided recovery inside WordPress.</p>';
		},
		'nova-site-bridge'
	);

	add_settings_field(
		'nova_site_bridge_monitor_enabled',
		'Enable Monitor',
		'nova_site_bridge_render_monitor_enabled_field',
		'nova-site-bridge',
		'nova_site_bridge_monitor'
	);

	add_settings_field(
		'nova_site_bridge_monitor_interval',
		'Monitor Interval',
		'nova_site_bridge_render_monitor_interval_field',
		'nova-site-bridge',
		'nova_site_bridge_monitor'
	);

	add_settings_field(
		'nova_site_bridge_monitor_auto_update_plugins',
		'Auto Update Plugins',
		'nova_site_bridge_render_monitor_auto_update_plugins_field',
		'nova-site-bridge',
		'nova_site_bridge_monitor'
	);

	add_settings_field(
		'nova_site_bridge_monitor_auto_recover',
		'Auto Recovery',
		'nova_site_bridge_render_monitor_auto_recover_field',
		'nova-site-bridge',
		'nova_site_bridge_monitor'
	);

	add_settings_field(
		'nova_site_bridge_monitor_recovery_deactivate_plugins',
		'Suspect Plugins',
		'nova_site_bridge_render_monitor_recovery_deactivate_plugins_field',
		'nova-site-bridge',
		'nova_site_bridge_monitor'
	);
}
add_action('admin_init', 'nova_site_bridge_register_settings');

function nova_site_bridge_render_key_id_field() {
	$settings = nova_site_bridge_get_settings();
	printf(
		'<input type="text" class="regular-text" name="%s[key_id]" value="%s" autocomplete="off" />',
		esc_attr(NOVA_SITE_BRIDGE_OPTION),
		esc_attr($settings['key_id'])
	);
}

function nova_site_bridge_render_shared_secret_field() {
	$settings = nova_site_bridge_get_settings();
	printf(
		'<input type="password" class="regular-text" name="%s[shared_secret]" value="%s" autocomplete="new-password" />',
		esc_attr(NOVA_SITE_BRIDGE_OPTION),
		esc_attr($settings['shared_secret'])
	);
	echo '<p class="description">Keep this long and random. Nova signs each request with this secret.</p>';
}

function nova_site_bridge_render_monitor_enabled_field() {
	$settings = nova_site_bridge_get_settings();
	printf(
		'<label><input type="checkbox" name="%s[monitor_enabled]" value="1" %s /> Enable scheduled monitoring and repair checks</label>',
		esc_attr(NOVA_SITE_BRIDGE_OPTION),
		checked(!empty($settings['monitor_enabled']), true, false)
	);
}

function nova_site_bridge_render_monitor_interval_field() {
	$settings = nova_site_bridge_get_settings();
	$current = (string) ($settings['monitor_interval'] ?? 'hourly');
	$options = nova_site_bridge_allowed_monitor_intervals();
	printf('<select name="%s[monitor_interval]">', esc_attr(NOVA_SITE_BRIDGE_OPTION));
	foreach ($options as $value => $label) {
		printf(
			'<option value="%s" %s>%s</option>',
			esc_attr($value),
			selected($current, $value, false),
			esc_html($label)
		);
	}
	echo '</select>';
}

function nova_site_bridge_render_monitor_auto_update_plugins_field() {
	$settings = nova_site_bridge_get_settings();
	printf(
		'<label><input type="checkbox" name="%s[monitor_auto_update_plugins]" value="1" %s /> Install available plugin updates during monitor runs</label>',
		esc_attr(NOVA_SITE_BRIDGE_OPTION),
		checked(!empty($settings['monitor_auto_update_plugins']), true, false)
	);
}

function nova_site_bridge_render_monitor_auto_recover_field() {
	$settings = nova_site_bridge_get_settings();
	printf(
		'<label><input type="checkbox" name="%s[monitor_auto_recover]" value="1" %s /> If health checks fail, attempt guided recovery</label>',
		esc_attr(NOVA_SITE_BRIDGE_OPTION),
		checked(!empty($settings['monitor_auto_recover']), true, false)
	);
	echo '<p class="description">Recovery only deactivates plugins listed below. It will not guess which plugins to disable.</p>';
}

function nova_site_bridge_render_monitor_recovery_deactivate_plugins_field() {
	$settings = nova_site_bridge_get_settings();
	printf(
		'<textarea name="%s[monitor_recovery_deactivate_plugins]" rows="6" cols="60" class="large-text code">%s</textarea>',
		esc_attr(NOVA_SITE_BRIDGE_OPTION),
		esc_textarea((string) ($settings['monitor_recovery_deactivate_plugins'] ?? ''))
	);
	echo '<p class="description">Enter one plugin file per line, for example <code>query-monitor/query-monitor.php</code>.</p>';
}

function nova_site_bridge_monitor_state_defaults() {
	return array(
		'lastRunAt' => '',
		'lastSource' => '',
		'ok' => null,
		'initialHealth' => array(),
		'finalHealth' => array(),
		'actions' => array(),
		'notes' => array(),
	);
}

function nova_site_bridge_get_monitor_state() {
	$saved = get_option(NOVA_SITE_BRIDGE_MONITOR_STATE_OPTION, array());
	if (!is_array($saved)) {
		$saved = array();
	}
	return array_merge(nova_site_bridge_monitor_state_defaults(), $saved);
}

function nova_site_bridge_update_monitor_state($state) {
	$current = nova_site_bridge_get_monitor_state();
	$next = array_merge($current, is_array($state) ? $state : array());
	update_option(NOVA_SITE_BRIDGE_MONITOR_STATE_OPTION, $next, false);
	return $next;
}

function nova_site_bridge_register_cron_schedules($schedules) {
	if (!isset($schedules['fifteen_minutes'])) {
		$schedules['fifteen_minutes'] = array(
			'interval' => 15 * MINUTE_IN_SECONDS,
			'display' => 'Every 15 minutes',
		);
	}
	return $schedules;
}
add_filter('cron_schedules', 'nova_site_bridge_register_cron_schedules');

function nova_site_bridge_sync_monitor_schedule($settings = null) {
	if ($settings === null) {
		$settings = nova_site_bridge_get_settings();
	}
	$settings = is_array($settings) ? $settings : nova_site_bridge_get_settings();
	$enabled = !empty($settings['monitor_enabled']);
	$interval = sanitize_key((string) ($settings['monitor_interval'] ?? 'hourly'));
	$allowed_intervals = nova_site_bridge_allowed_monitor_intervals();
	if (!isset($allowed_intervals[$interval])) {
		$interval = 'hourly';
	}
	$scheduled_timestamp = wp_next_scheduled(NOVA_SITE_BRIDGE_MONITOR_HOOK);
	if (!$enabled) {
		if ($scheduled_timestamp) {
			wp_unschedule_event($scheduled_timestamp, NOVA_SITE_BRIDGE_MONITOR_HOOK);
		}
		return;
	}
	if ($scheduled_timestamp) {
		$current_schedule = wp_get_scheduled_event(NOVA_SITE_BRIDGE_MONITOR_HOOK);
		if ($current_schedule && !empty($current_schedule->schedule) && $current_schedule->schedule !== $interval) {
			wp_unschedule_event($scheduled_timestamp, NOVA_SITE_BRIDGE_MONITOR_HOOK);
			$scheduled_timestamp = false;
		}
	}
	if (!$scheduled_timestamp) {
		wp_schedule_event(time() + MINUTE_IN_SECONDS, $interval, NOVA_SITE_BRIDGE_MONITOR_HOOK);
	}
}
add_action('init', 'nova_site_bridge_sync_monitor_schedule');

function nova_site_bridge_add_settings_page() {
	add_options_page(
		'Nova Site Bridge',
		'Nova Site Bridge',
		'manage_options',
		'nova-site-bridge',
		'nova_site_bridge_render_settings_page'
	);
}
add_action('admin_menu', 'nova_site_bridge_add_settings_page');

function nova_site_bridge_render_settings_page() {
	if (!current_user_can('manage_options')) {
		return;
	}
	$monitor_state = nova_site_bridge_get_monitor_state();
	?>
	<div class="wrap">
		<h1>Nova Site Bridge</h1>
		<form method="post" action="options.php">
			<?php
			settings_fields('nova_site_bridge');
			do_settings_sections('nova-site-bridge');
			submit_button();
			?>
		</form>
		<p><strong>Observer site ID suggestion:</strong> <?php echo esc_html(parse_url(home_url('/'), PHP_URL_HOST)); ?></p>
		<p><strong>Base URL:</strong> <?php echo esc_html(home_url('/')); ?></p>
		<h2>Monitor Status</h2>
		<p><strong>Last run:</strong> <?php echo esc_html($monitor_state['lastRunAt'] ? $monitor_state['lastRunAt'] : 'Never'); ?></p>
		<p><strong>Last source:</strong> <?php echo esc_html($monitor_state['lastSource'] ? $monitor_state['lastSource'] : 'Not available'); ?></p>
		<p><strong>Healthy:</strong> <?php echo $monitor_state['ok'] === null ? 'Unknown' : ($monitor_state['ok'] ? 'Yes' : 'No'); ?></p>
		<?php if (!empty($monitor_state['notes']) && is_array($monitor_state['notes'])) : ?>
			<h3>Recent Notes</h3>
			<ul>
				<?php foreach ($monitor_state['notes'] as $note) : ?>
					<li><?php echo esc_html((string) $note); ?></li>
				<?php endforeach; ?>
			</ul>
		<?php endif; ?>
	</div>
	<?php
}

function nova_site_bridge_activate_plugin() {
	nova_site_bridge_sync_monitor_schedule();
}
register_activation_hook(__FILE__, 'nova_site_bridge_activate_plugin');

function nova_site_bridge_deactivate_plugin() {
	$scheduled_timestamp = wp_next_scheduled(NOVA_SITE_BRIDGE_MONITOR_HOOK);
	if ($scheduled_timestamp) {
		wp_unschedule_event($scheduled_timestamp, NOVA_SITE_BRIDGE_MONITOR_HOOK);
	}
}
register_deactivation_hook(__FILE__, 'nova_site_bridge_deactivate_plugin');

function nova_site_bridge_build_signature($timestamp, $method, $request_path, $raw_body, $shared_secret) {
	$base = trim((string) $timestamp) . '.' . strtoupper((string) $method) . '.' . trim((string) $request_path) . '.' . (string) $raw_body;
	return hash_hmac('sha256', $base, (string) $shared_secret);
}

function nova_site_bridge_validate_request(WP_REST_Request $request) {
	$settings = nova_site_bridge_get_settings();
	$key_id = (string) ($settings['key_id'] ?? '');
	$shared_secret = (string) ($settings['shared_secret'] ?? '');
	if ($key_id === '' || $shared_secret === '') {
		return new WP_Error('nova_bridge_not_configured', 'Nova Site Bridge is not configured yet.', array('status' => 503));
	}

	$header_key = trim((string) $request->get_header('x-nova-key'));
	$header_timestamp = trim((string) $request->get_header('x-nova-timestamp'));
	$header_signature = trim((string) $request->get_header('x-nova-signature'));

	if ($header_key === '' || $header_timestamp === '' || $header_signature === '') {
		return new WP_Error('nova_bridge_missing_auth', 'Missing Nova authentication headers.', array('status' => 401));
	}
	if (!hash_equals($key_id, $header_key)) {
		return new WP_Error('nova_bridge_bad_key', 'Key ID did not match.', array('status' => 403));
	}
	if (!ctype_digit($header_timestamp)) {
		return new WP_Error('nova_bridge_bad_timestamp', 'Timestamp must be a unix epoch string.', array('status' => 401));
	}
	if (abs(time() - (int) $header_timestamp) > NOVA_SITE_BRIDGE_MAX_CLOCK_SKEW) {
		return new WP_Error('nova_bridge_clock_skew', 'Timestamp outside allowed window.', array('status' => 401));
	}

	$request_path = '/' . ltrim(rest_get_url_prefix() . '/' . ltrim($request->get_route(), '/'), '/');
	$expected_signature = nova_site_bridge_build_signature(
		$header_timestamp,
		$request->get_method(),
		$request_path,
		(string) $request->get_body(),
		$shared_secret
	);
	if (!hash_equals($expected_signature, $header_signature)) {
		return new WP_Error('nova_bridge_bad_signature', 'Signature mismatch.', array('status' => 403));
	}

	return true;
}

function nova_site_bridge_permission_callback(WP_REST_Request $request) {
	$result = nova_site_bridge_validate_request($request);
	if (is_wp_error($result)) {
		return $result;
	}
	return true;
}

function nova_site_bridge_normalize_post_status($status) {
	$status = strtolower(trim((string) $status));
	$allowed = array('draft', 'publish', 'private', 'pending', 'future');
	return in_array($status, $allowed, true) ? $status : 'draft';
}

function nova_site_bridge_resolve_terms($terms, $taxonomy) {
	if (!taxonomy_exists($taxonomy)) {
		return array();
	}
	if (!is_array($terms)) {
		$terms = array();
	}
	$resolved = array();
	foreach ($terms as $term) {
		if (is_numeric($term)) {
			$resolved[] = (int) $term;
			continue;
		}
		$name = trim((string) $term);
		if ($name === '') {
			continue;
		}
		$existing = get_term_by('name', $name, $taxonomy);
		if (!$existing) {
			$created = wp_insert_term($name, $taxonomy);
			if (is_wp_error($created)) {
				continue;
			}
			$resolved[] = (int) $created['term_id'];
			continue;
		}
		$resolved[] = (int) $existing->term_id;
	}
	return array_values(array_unique(array_filter($resolved)));
}

function nova_site_bridge_build_post_payload(WP_Post $post) {
	$featured_image_id = get_post_thumbnail_id($post->ID);
	return array(
		'id' => (int) $post->ID,
		'postType' => (string) $post->post_type,
		'status' => (string) $post->post_status,
		'title' => get_the_title($post),
		'slug' => (string) $post->post_name,
		'editUrl' => get_edit_post_link($post->ID, 'raw'),
		'viewUrl' => get_permalink($post->ID),
		'excerpt' => (string) $post->post_excerpt,
		'featuredImageId' => $featured_image_id ? (int) $featured_image_id : 0,
		'featuredImageUrl' => $featured_image_id ? wp_get_attachment_image_url($featured_image_id, 'full') : '',
	);
}

function nova_site_bridge_normalize_image_spec($value) {
	if (is_numeric($value)) {
		return array('id' => (int) $value);
	}
	if (is_string($value)) {
		$url = esc_url_raw(trim($value));
		return $url !== '' ? array('url' => $url) : null;
	}
	if (!is_array($value)) {
		return null;
	}
	$image_id = isset($value['id']) ? (int) $value['id'] : (isset($value['imageId']) ? (int) $value['imageId'] : 0);
	$url = esc_url_raw(trim((string) ($value['url'] ?? $value['src'] ?? '')));
	$alt = sanitize_text_field((string) ($value['alt'] ?? $value['imageAlt'] ?? ''));
	$caption = sanitize_text_field((string) ($value['caption'] ?? ''));
	$title = sanitize_text_field((string) ($value['title'] ?? ''));
	if ($image_id <= 0 && $url === '') {
		return null;
	}
	return array_filter(
		array(
			'id' => $image_id > 0 ? $image_id : 0,
			'url' => $url,
			'alt' => $alt,
			'caption' => $caption,
			'title' => $title,
		),
		static function ($entry) {
			return $entry !== '' && $entry !== 0 && $entry !== null;
		}
	);
}

function nova_site_bridge_normalize_image_list($value) {
	if (!is_array($value)) {
		return array();
	}
	$images = array();
	foreach ($value as $entry) {
		$normalized = nova_site_bridge_normalize_image_spec($entry);
		if ($normalized) {
			$images[] = $normalized;
		}
	}
	return $images;
}

function nova_site_bridge_render_text_block($text) {
	$text = trim((string) $text);
	if ($text === '') {
		return '';
	}
	if (strpos($text, '<') !== false) {
		return wp_kses_post($text);
	}
	return wpautop(esc_html($text));
}

function nova_site_bridge_resolve_media_item($image, $post_id = 0) {
	$spec = nova_site_bridge_normalize_image_spec($image);
	if (!$spec) {
		return null;
	}
	if (!empty($spec['id'])) {
		$attachment = get_post((int) $spec['id']);
		if ($attachment && $attachment->post_type === 'attachment') {
			if (!empty($spec['alt'])) {
				update_post_meta((int) $attachment->ID, '_wp_attachment_image_alt', sanitize_text_field($spec['alt']));
			}
			return array(
				'id' => (int) $attachment->ID,
				'url' => wp_get_attachment_image_url((int) $attachment->ID, 'full'),
				'alt' => !empty($spec['alt']) ? sanitize_text_field($spec['alt']) : (string) get_post_meta((int) $attachment->ID, '_wp_attachment_image_alt', true),
				'caption' => !empty($spec['caption']) ? sanitize_text_field($spec['caption']) : (string) $attachment->post_excerpt,
				'title' => !empty($spec['title']) ? sanitize_text_field($spec['title']) : (string) $attachment->post_title,
			);
		}
	}
	if (empty($spec['url'])) {
		return new WP_Error('nova_bridge_image_missing', 'Image URL or attachment ID is required.', array('status' => 400));
	}
	nova_site_bridge_require_admin_includes();
	$tmp = download_url($spec['url'], 30);
	if (is_wp_error($tmp)) {
		return $tmp;
	}
	$filename = wp_basename(parse_url($spec['url'], PHP_URL_PATH) ?: 'nova-image');
	if ($filename === '') {
		$filename = 'nova-image';
	}
	$file_array = array(
		'name' => sanitize_file_name($filename),
		'tmp_name' => $tmp,
	);
	$attachment_id = media_handle_sideload(
		$file_array,
		(int) $post_id,
		(string) ($spec['title'] ?? $spec['caption'] ?? '')
	);
	if (is_wp_error($attachment_id)) {
		@unlink($tmp);
		return $attachment_id;
	}
	if (!empty($spec['alt'])) {
		update_post_meta((int) $attachment_id, '_wp_attachment_image_alt', sanitize_text_field($spec['alt']));
	}
	if (!empty($spec['caption']) || !empty($spec['title'])) {
		wp_update_post(
			array(
				'ID' => (int) $attachment_id,
				'post_excerpt' => !empty($spec['caption']) ? sanitize_text_field($spec['caption']) : '',
				'post_title' => !empty($spec['title']) ? sanitize_text_field($spec['title']) : get_the_title((int) $attachment_id),
			)
		);
	}
	return array(
		'id' => (int) $attachment_id,
		'url' => wp_get_attachment_image_url((int) $attachment_id, 'full'),
		'alt' => !empty($spec['alt']) ? sanitize_text_field($spec['alt']) : (string) get_post_meta((int) $attachment_id, '_wp_attachment_image_alt', true),
		'caption' => !empty($spec['caption']) ? sanitize_text_field($spec['caption']) : '',
		'title' => !empty($spec['title']) ? sanitize_text_field($spec['title']) : get_the_title((int) $attachment_id),
	);
}

function nova_site_bridge_render_media_figure($media_item) {
	if (!is_array($media_item) || empty($media_item['url'])) {
		return '';
	}
	$caption = trim((string) ($media_item['caption'] ?? ''));
	$title = trim((string) ($media_item['title'] ?? ''));
	$html = '<figure class="nova-bridge-figure">';
	$html .= sprintf(
		'<img src="%s" alt="%s" />',
		esc_url((string) $media_item['url']),
		esc_attr((string) ($media_item['alt'] ?? ''))
	);
	if ($caption !== '' || $title !== '') {
		$html .= '<figcaption>' . esc_html($caption !== '' ? $caption : $title) . '</figcaption>';
	}
	$html .= '</figure>';
	return $html;
}

function nova_site_bridge_run_health_checks() {
	$checks = array();
	$targets = array(
		array(
			'id' => 'home',
			'label' => 'Homepage',
			'url' => home_url('/'),
		),
		array(
			'id' => 'rest',
			'label' => 'REST API index',
			'url' => rest_url('/'),
		),
		array(
			'id' => 'bridge',
			'label' => 'Nova bridge site endpoint',
			'url' => rest_url(NOVA_SITE_BRIDGE_NAMESPACE . '/site'),
		),
		array(
			'id' => 'login',
			'label' => 'Login page',
			'url' => wp_login_url(),
		),
	);

	foreach ($targets as $target) {
		$response = wp_remote_get(
			$target['url'],
			array(
				'timeout' => 15,
				'redirection' => 3,
				'headers' => array(
					'Cache-Control' => 'no-cache',
				),
			)
		);
		if (is_wp_error($response)) {
			$checks[] = array(
				'id' => $target['id'],
				'label' => $target['label'],
				'url' => $target['url'],
				'ok' => false,
				'statusCode' => 0,
				'error' => $response->get_error_message(),
			);
			continue;
		}
		$status_code = (int) wp_remote_retrieve_response_code($response);
		$checks[] = array(
			'id' => $target['id'],
			'label' => $target['label'],
			'url' => $target['url'],
			'ok' => $status_code >= 200 && $status_code < 400,
			'statusCode' => $status_code,
			'error' => '',
		);
	}

	$ok = true;
	foreach ($checks as $check) {
		if (empty($check['ok'])) {
			$ok = false;
			break;
		}
	}

	return array(
		'ok' => $ok,
		'checks' => $checks,
	);
}

function nova_site_bridge_build_diagnostics_payload() {
	nova_site_bridge_require_admin_includes();
	$plugins = nova_site_bridge_collect_plugin_inventory();
	$active_count = 0;
	$update_count = 0;
	foreach ($plugins as $plugin) {
		if (!empty($plugin['active'])) {
			$active_count += 1;
		}
		if (!empty($plugin['updateAvailable'])) {
			$update_count += 1;
		}
	}
	$theme = wp_get_theme();
	return array(
		'site' => array(
			'name' => get_bloginfo('name'),
			'homeUrl' => home_url('/'),
			'wpVersion' => get_bloginfo('version'),
			'phpVersion' => PHP_VERSION,
			'timezone' => wp_timezone_string(),
			'language' => get_bloginfo('language'),
		),
		'theme' => array(
			'name' => $theme->get('Name'),
			'version' => $theme->get('Version'),
			'stylesheet' => $theme->get_stylesheet(),
		),
		'plugins' => array(
			'activeCount' => $active_count,
			'updateCount' => $update_count,
			'items' => $plugins,
		),
		'debug' => array(
			'wpDebug' => defined('WP_DEBUG') ? (bool) WP_DEBUG : false,
			'wpDebugLog' => defined('WP_DEBUG_LOG') ? WP_DEBUG_LOG : false,
			'wpDebugDisplay' => defined('WP_DEBUG_DISPLAY') ? WP_DEBUG_DISPLAY : false,
			'logTail' => nova_site_bridge_tail_debug_log(),
		),
	);
}

function nova_site_bridge_execute_monitor_job($source = 'scheduled') {
	$settings = nova_site_bridge_get_settings();
	$initial_health = nova_site_bridge_run_health_checks();
	$actions = array();
	$notes = array();
	$final_health = $initial_health;

	if (!empty($settings['monitor_auto_update_plugins'])) {
		$update_request = new WP_REST_Request('POST', '/' . NOVA_SITE_BRIDGE_NAMESPACE . '/plugins/update');
		$update_request->set_body_params(array('all' => true));
		$update_request->set_json_params(array('all' => true));
		$update_result = nova_site_bridge_handle_plugins_update($update_request);
		if (is_wp_error($update_result)) {
			$notes[] = 'Plugin auto-update failed: ' . $update_result->get_error_message();
		} else {
			$update_data = $update_result instanceof WP_REST_Response ? $update_result->get_data() : (array) $update_result;
			$actions[] = array(
				'action' => 'autoUpdatePlugins',
				'result' => $update_data,
			);
			$notes[] = 'Plugin auto-update completed.';
		}
		$final_health = nova_site_bridge_run_health_checks();
	}

	if (!empty($settings['monitor_auto_recover']) && empty($final_health['ok'])) {
		$suspect_plugins = nova_site_bridge_parse_plugin_list($settings['monitor_recovery_deactivate_plugins'] ?? '');
		if (!$suspect_plugins) {
			$notes[] = 'Health checks failed, but no suspect plugins are configured for auto-recovery.';
		}
		foreach ($suspect_plugins as $plugin_file) {
			$manage_request = new WP_REST_Request('POST', '/' . NOVA_SITE_BRIDGE_NAMESPACE . '/plugins/manage');
			$manage_request->set_body_params(array('plugin' => $plugin_file, 'action' => 'deactivate'));
			$manage_request->set_json_params(array('plugin' => $plugin_file, 'action' => 'deactivate'));
			$manage_result = nova_site_bridge_handle_plugins_manage($manage_request);
			if (is_wp_error($manage_result)) {
				$actions[] = array(
					'action' => 'deactivateSuspectPlugin',
					'plugin' => $plugin_file,
					'ok' => false,
					'error' => $manage_result->get_error_message(),
				);
				continue;
			}
			$actions[] = array(
				'action' => 'deactivateSuspectPlugin',
				'plugin' => $plugin_file,
				'ok' => true,
			);
			$notes[] = 'Deactivated suspect plugin ' . $plugin_file . ' during auto-recovery.';
			$final_health = nova_site_bridge_run_health_checks();
			if (!empty($final_health['ok'])) {
				$notes[] = 'Health checks recovered after deactivating ' . $plugin_file . '.';
				break;
			}
		}
	}

	$state = array(
		'lastRunAt' => current_time('mysql'),
		'lastSource' => (string) $source,
		'ok' => !empty($final_health['ok']),
		'initialHealth' => $initial_health,
		'finalHealth' => $final_health,
		'actions' => $actions,
		'notes' => $notes,
		'diagnostics' => nova_site_bridge_build_diagnostics_payload(),
	);
	nova_site_bridge_update_monitor_state($state);
	return $state;
}

function nova_site_bridge_handle_monitor_event() {
	nova_site_bridge_execute_monitor_job('scheduled');
}
add_action(NOVA_SITE_BRIDGE_MONITOR_HOOK, 'nova_site_bridge_handle_monitor_event');

function nova_site_bridge_handle_site() {
	return rest_ensure_response(
		array(
			'ok' => true,
			'site' => array(
				'name' => get_bloginfo('name'),
				'url' => home_url('/'),
				'wpVersion' => get_bloginfo('version'),
				'pluginVersion' => '0.4.0',
			),
		)
	);
}

function nova_site_bridge_build_structured_post_content($params, $post_id = 0) {
	$layout = isset($params['layout']) && is_array($params['layout']) ? $params['layout'] : array();
	$intro = trim((string) ($layout['intro'] ?? $params['intro'] ?? ''));
	$conclusion = trim((string) ($layout['conclusion'] ?? $params['conclusion'] ?? ''));
	$call_to_action = trim((string) ($layout['callToAction'] ?? $layout['cta'] ?? $params['callToAction'] ?? ''));
	$sections = isset($layout['sections']) && is_array($layout['sections'])
		? $layout['sections']
		: (isset($params['sections']) && is_array($params['sections']) ? $params['sections'] : array());
	$inline_images = isset($layout['inlineImages']) && is_array($layout['inlineImages'])
		? $layout['inlineImages']
		: (isset($params['inlineImages']) && is_array($params['inlineImages']) ? $params['inlineImages'] : array());
	$body_content = isset($params['content']) ? (string) $params['content'] : '';

	$pieces = array();
	if ($intro !== '') {
		$pieces[] = '<div class="nova-bridge-intro">' . nova_site_bridge_render_text_block($intro) . '</div>';
	}
	if (trim($body_content) !== '') {
		$pieces[] = '<div class="nova-bridge-body">' . wp_kses_post($body_content) . '</div>';
	}
	foreach ($sections as $section) {
		if (!is_array($section)) {
			continue;
		}
		$heading = sanitize_text_field((string) ($section['heading'] ?? $section['title'] ?? ''));
		$section_body = trim((string) ($section['body'] ?? $section['content'] ?? ''));
		$section_html = trim((string) ($section['html'] ?? ''));
		$section_piece = '<section class="nova-bridge-section">';
		if ($heading !== '') {
			$section_piece .= '<h2>' . esc_html($heading) . '</h2>';
		}
		if ($section_html !== '') {
			$section_piece .= wp_kses_post($section_html);
		} elseif ($section_body !== '') {
			$section_piece .= nova_site_bridge_render_text_block($section_body);
		}
		$primary_image = nova_site_bridge_resolve_media_item($section['image'] ?? $section['imageUrl'] ?? null, $post_id);
		if (is_wp_error($primary_image)) {
			return $primary_image;
		}
		if ($primary_image) {
			$section_piece .= nova_site_bridge_render_media_figure($primary_image);
		}
		foreach (nova_site_bridge_normalize_image_list($section['gallery'] ?? $section['images'] ?? array()) as $gallery_image) {
			$gallery_media = nova_site_bridge_resolve_media_item($gallery_image, $post_id);
			if (is_wp_error($gallery_media)) {
				return $gallery_media;
			}
			if ($gallery_media) {
				$section_piece .= nova_site_bridge_render_media_figure($gallery_media);
			}
		}
		$section_piece .= '</section>';
		$pieces[] = $section_piece;
	}
	foreach (nova_site_bridge_normalize_image_list($inline_images) as $image_spec) {
		$media_item = nova_site_bridge_resolve_media_item($image_spec, $post_id);
		if (is_wp_error($media_item)) {
			return $media_item;
		}
		if ($media_item) {
			$pieces[] = nova_site_bridge_render_media_figure($media_item);
		}
	}
	if ($conclusion !== '') {
		$pieces[] = '<div class="nova-bridge-conclusion">' . nova_site_bridge_render_text_block($conclusion) . '</div>';
	}
	if ($call_to_action !== '') {
		$pieces[] = '<div class="nova-bridge-callout">' . nova_site_bridge_render_text_block($call_to_action) . '</div>';
	}
	$structured_html = trim(implode("\n\n", array_filter($pieces)));
	return array(
		'html' => $structured_html !== '' ? $structured_html : $body_content,
		'usedStructuredLayout' => $structured_html !== '',
	);
}

function nova_site_bridge_collect_plugin_inventory() {
	nova_site_bridge_require_admin_includes();
	wp_update_plugins();
	$plugins = get_plugins();
	$updates = get_site_transient('update_plugins');
	$active_plugins = (array) get_option('active_plugins', array());
	$inventory = array();
	foreach ($plugins as $plugin_file => $plugin_data) {
		$update_data = isset($updates->response[$plugin_file]) ? $updates->response[$plugin_file] : null;
		$inventory[] = array(
			'plugin' => (string) $plugin_file,
			'name' => (string) ($plugin_data['Name'] ?? $plugin_file),
			'version' => (string) ($plugin_data['Version'] ?? ''),
			'active' => in_array($plugin_file, $active_plugins, true),
			'updateAvailable' => !empty($update_data),
			'newVersion' => $update_data && !empty($update_data->new_version) ? (string) $update_data->new_version : '',
			'author' => wp_strip_all_tags((string) ($plugin_data['AuthorName'] ?? $plugin_data['Author'] ?? '')),
		);
	}
	usort(
		$inventory,
		static function ($left, $right) {
			return strcasecmp((string) ($left['name'] ?? ''), (string) ($right['name'] ?? ''));
		}
	);
	return $inventory;
}

function nova_site_bridge_tail_debug_log($max_lines = 80, $max_chars = 20000) {
	$debug_log_path = WP_CONTENT_DIR . '/debug.log';
	if (!file_exists($debug_log_path) || !is_readable($debug_log_path)) {
		return array(
			'path' => $debug_log_path,
			'exists' => file_exists($debug_log_path),
			'lines' => array(),
		);
	}
	$size = filesize($debug_log_path);
	$offset = max(0, (int) $size - (int) $max_chars);
	$handle = fopen($debug_log_path, 'rb');
	if (!$handle) {
		return array(
			'path' => $debug_log_path,
			'exists' => true,
			'lines' => array(),
		);
	}
	if ($offset > 0) {
		fseek($handle, $offset);
	}
	$content = stream_get_contents($handle);
	fclose($handle);
	$lines = preg_split('/\r\n|\r|\n/', (string) $content);
	$lines = array_values(array_filter(array_map('trim', $lines), static function ($line) {
		return $line !== '';
	}));
	if (count($lines) > $max_lines) {
		$lines = array_slice($lines, -1 * $max_lines);
	}
	return array(
		'path' => $debug_log_path,
		'exists' => true,
		'lines' => $lines,
	);
}

function nova_site_bridge_handle_diagnostics() {
	return rest_ensure_response(
		array(
			'ok' => true,
			'diagnostics' => nova_site_bridge_build_diagnostics_payload(),
		)
	);
}

function nova_site_bridge_handle_health() {
	return rest_ensure_response(
		array(
			'ok' => true,
			'health' => nova_site_bridge_run_health_checks(),
		)
	);
}

function nova_site_bridge_handle_monitor_status() {
	return rest_ensure_response(
		array(
			'ok' => true,
			'monitor' => array(
				'settings' => nova_site_bridge_get_settings(),
				'state' => nova_site_bridge_get_monitor_state(),
				'nextRunAt' => wp_next_scheduled(NOVA_SITE_BRIDGE_MONITOR_HOOK) ? gmdate('c', (int) wp_next_scheduled(NOVA_SITE_BRIDGE_MONITOR_HOOK)) : '',
			),
		)
	);
}

function nova_site_bridge_handle_monitor_run() {
	return rest_ensure_response(
		array(
			'ok' => true,
			'monitor' => nova_site_bridge_execute_monitor_job('manual'),
		)
	);
}

function nova_site_bridge_handle_plugins_list() {
	return rest_ensure_response(
		array(
			'ok' => true,
			'plugins' => nova_site_bridge_collect_plugin_inventory(),
		)
	);
}

function nova_site_bridge_handle_plugins_update(WP_REST_Request $request) {
	nova_site_bridge_require_admin_includes();
	$params = $request->get_json_params();
	if (!is_array($params)) {
		$params = array();
	}
	$requested_plugins = array();
	if (!empty($params['all'])) {
		foreach (nova_site_bridge_collect_plugin_inventory() as $plugin) {
			if (!empty($plugin['updateAvailable']) && !empty($plugin['plugin'])) {
				$requested_plugins[] = (string) $plugin['plugin'];
			}
		}
	} else {
		$input = $params['plugins'] ?? array();
		if (is_string($input)) {
			$input = array_map('trim', explode(',', $input));
		}
		foreach ((array) $input as $plugin) {
			$plugin_file = sanitize_text_field((string) $plugin);
			if ($plugin_file !== '') {
				$requested_plugins[] = $plugin_file;
			}
		}
	}
	$requested_plugins = array_values(array_unique($requested_plugins));
	if (!$requested_plugins) {
		return rest_ensure_response(array('ok' => true, 'updated' => array(), 'failed' => array(), 'message' => 'No plugin updates were requested or available.'));
	}
	wp_clean_plugins_cache(false);
	wp_update_plugins();
	$skin = new Automatic_Upgrader_Skin();
	$upgrader = new Plugin_Upgrader($skin);
	$result = $upgrader->bulk_upgrade($requested_plugins);
	$updated = array();
	$failed = array();
	foreach ($requested_plugins as $plugin_file) {
		$entry_result = is_array($result) && array_key_exists($plugin_file, $result) ? $result[$plugin_file] : false;
		if ($entry_result && !is_wp_error($entry_result)) {
			$updated[] = array('plugin' => $plugin_file, 'ok' => true);
		} else {
			$failed[] = array('plugin' => $plugin_file, 'ok' => false, 'error' => is_wp_error($entry_result) ? $entry_result->get_error_message() : 'Update failed.');
		}
	}
	return rest_ensure_response(array('ok' => true, 'updated' => $updated, 'failed' => $failed));
}

function nova_site_bridge_handle_plugins_manage(WP_REST_Request $request) {
	nova_site_bridge_require_admin_includes();
	$params = $request->get_json_params();
	if (!is_array($params)) {
		$params = array();
	}
	$plugin = sanitize_text_field((string) ($params['plugin'] ?? ''));
	$action = strtolower(trim((string) ($params['action'] ?? '')));
	if ($plugin === '') {
		return new WP_Error('nova_bridge_plugin_required', 'plugin is required.', array('status' => 400));
	}
	if (!in_array($action, array('activate', 'deactivate'), true)) {
		return new WP_Error('nova_bridge_plugin_action_required', 'action must be activate or deactivate.', array('status' => 400));
	}
	if ($action === 'activate') {
		$result = activate_plugin($plugin);
		if (is_wp_error($result)) {
			return new WP_Error('nova_bridge_plugin_activate_failed', $result->get_error_message(), array('status' => 500));
		}
	} else {
		deactivate_plugins($plugin, false, false);
	}
	foreach (nova_site_bridge_collect_plugin_inventory() as $plugin_entry) {
		if ((string) ($plugin_entry['plugin'] ?? '') === $plugin) {
			return rest_ensure_response(array('ok' => true, 'plugin' => $plugin_entry));
		}
	}
	return rest_ensure_response(array('ok' => true, 'plugin' => array('plugin' => $plugin, 'active' => $action === 'activate')));
}

function nova_site_bridge_handle_recover(WP_REST_Request $request) {
	nova_site_bridge_require_admin_includes();
	$params = $request->get_json_params();
	if (!is_array($params)) {
		$params = array();
	}

	$update_all = !empty($params['updateAllPlugins']);
	$update_plugins = array();
	$deactivate_plugins = array();
	$activate_plugins = array();
	$log = array();

	foreach ((array) ($params['updatePlugins'] ?? array()) as $plugin) {
		$plugin_file = sanitize_text_field((string) $plugin);
		if ($plugin_file !== '') {
			$update_plugins[] = $plugin_file;
		}
	}
	foreach ((array) ($params['deactivatePlugins'] ?? array()) as $plugin) {
		$plugin_file = sanitize_text_field((string) $plugin);
		if ($plugin_file !== '') {
			$deactivate_plugins[] = $plugin_file;
		}
	}
	foreach ((array) ($params['activatePlugins'] ?? array()) as $plugin) {
		$plugin_file = sanitize_text_field((string) $plugin);
		if ($plugin_file !== '') {
			$activate_plugins[] = $plugin_file;
		}
	}

	$before_diagnostics = nova_site_bridge_handle_diagnostics();
	$before_health = nova_site_bridge_run_health_checks();

	if ($update_all || !empty($update_plugins)) {
		$update_request = new WP_REST_Request('POST', '/' . NOVA_SITE_BRIDGE_NAMESPACE . '/plugins/update');
		$update_request->set_body_params(
			array(
				'all' => $update_all,
				'plugins' => $update_plugins,
			)
		);
		$update_request->set_json_params(
			array(
				'all' => $update_all,
				'plugins' => $update_plugins,
			)
		);
		$update_result = nova_site_bridge_handle_plugins_update($update_request);
		if (is_wp_error($update_result)) {
			return $update_result;
		}
		$update_data = $update_result instanceof WP_REST_Response ? $update_result->get_data() : (array) $update_result;
		$log[] = array(
			'action' => 'updatePlugins',
			'result' => $update_data,
		);
	}

	foreach ($deactivate_plugins as $plugin_file) {
		$manage_request = new WP_REST_Request('POST', '/' . NOVA_SITE_BRIDGE_NAMESPACE . '/plugins/manage');
		$manage_request->set_body_params(array('plugin' => $plugin_file, 'action' => 'deactivate'));
		$manage_request->set_json_params(array('plugin' => $plugin_file, 'action' => 'deactivate'));
		$manage_result = nova_site_bridge_handle_plugins_manage($manage_request);
		if (is_wp_error($manage_result)) {
			$log[] = array(
				'action' => 'deactivatePlugin',
				'plugin' => $plugin_file,
				'ok' => false,
				'error' => $manage_result->get_error_message(),
			);
			continue;
		}
		$log[] = array(
			'action' => 'deactivatePlugin',
			'plugin' => $plugin_file,
			'ok' => true,
		);
	}

	foreach ($activate_plugins as $plugin_file) {
		$manage_request = new WP_REST_Request('POST', '/' . NOVA_SITE_BRIDGE_NAMESPACE . '/plugins/manage');
		$manage_request->set_body_params(array('plugin' => $plugin_file, 'action' => 'activate'));
		$manage_request->set_json_params(array('plugin' => $plugin_file, 'action' => 'activate'));
		$manage_result = nova_site_bridge_handle_plugins_manage($manage_request);
		if (is_wp_error($manage_result)) {
			$log[] = array(
				'action' => 'activatePlugin',
				'plugin' => $plugin_file,
				'ok' => false,
				'error' => $manage_result->get_error_message(),
			);
			continue;
		}
		$log[] = array(
			'action' => 'activatePlugin',
			'plugin' => $plugin_file,
			'ok' => true,
		);
	}

	$after_diagnostics = nova_site_bridge_handle_diagnostics();
	$after_health = nova_site_bridge_run_health_checks();

	$before_diagnostics_data = $before_diagnostics instanceof WP_REST_Response ? $before_diagnostics->get_data() : (array) $before_diagnostics;
	$after_diagnostics_data = $after_diagnostics instanceof WP_REST_Response ? $after_diagnostics->get_data() : (array) $after_diagnostics;

	return rest_ensure_response(
		array(
			'ok' => true,
			'recovery' => array(
				'beforeDiagnostics' => $before_diagnostics_data['diagnostics'] ?? array(),
				'afterDiagnostics' => $after_diagnostics_data['diagnostics'] ?? array(),
				'beforeHealth' => $before_health,
				'afterHealth' => $after_health,
				'actions' => $log,
			),
		)
	);
}

function nova_site_bridge_handle_upsert_post(WP_REST_Request $request) {
	$params = $request->get_json_params();
	if (!is_array($params)) {
		$params = array();
	}

	$post_id = isset($params['postId']) ? (int) $params['postId'] : 0;
	$slug = sanitize_title((string) ($params['slug'] ?? ''));
	$post_type = sanitize_key((string) ($params['postType'] ?? 'post'));
	if ($post_type === '') {
		$post_type = 'post';
	}

	$existing = null;
	if ($post_id > 0) {
		$existing = get_post($post_id);
		if (!$existing) {
			return new WP_Error('nova_bridge_post_missing', 'The requested postId does not exist.', array('status' => 404));
		}
		$post_type = $existing->post_type;
	} elseif ($slug !== '') {
		$existing = get_page_by_path($slug, OBJECT, $post_type);
	}

	$title = trim((string) ($params['title'] ?? ''));
	$structured_content = nova_site_bridge_build_structured_post_content($params, $existing ? (int) $existing->ID : 0);
	if (is_wp_error($structured_content)) {
		return $structured_content;
	}
	$content = isset($structured_content['html']) ? (string) $structured_content['html'] : (isset($params['content']) ? (string) $params['content'] : null);
	$excerpt = isset($params['excerpt']) ? (string) $params['excerpt'] : null;

	if (!$existing && $title === '') {
		return new WP_Error('nova_bridge_title_required', 'title is required when creating a new post.', array('status' => 400));
	}
	if (!$existing && ($content === null || trim($content) === '')) {
		return new WP_Error('nova_bridge_content_required', 'content is required when creating a new post.', array('status' => 400));
	}

	$postarr = array(
		'post_type' => $post_type,
		'post_status' => nova_site_bridge_normalize_post_status($params['status'] ?? ($existing ? $existing->post_status : 'draft')),
	);
	if ($existing) {
		$postarr['ID'] = (int) $existing->ID;
	}
	if ($title !== '') {
		$postarr['post_title'] = $title;
	}
	if ($content !== null) {
		$postarr['post_content'] = $content;
	}
	if ($excerpt !== null) {
		$postarr['post_excerpt'] = $excerpt;
	}
	if ($slug !== '') {
		$postarr['post_name'] = $slug;
	}

	$result = wp_insert_post(wp_slash($postarr), true, true);
	if (is_wp_error($result)) {
		return new WP_Error('nova_bridge_post_write_failed', $result->get_error_message(), array('status' => 500));
	}

	$categories = array_key_exists('categories', $params) ? nova_site_bridge_resolve_terms($params['categories'], 'category') : null;
	$tags = array_key_exists('tags', $params) ? nova_site_bridge_resolve_terms($params['tags'], 'post_tag') : null;
	if (is_array($categories)) {
		wp_set_post_terms((int) $result, $categories, 'category', false);
	}
	if (is_array($tags)) {
		wp_set_post_terms((int) $result, $tags, 'post_tag', false);
	}
	if (array_key_exists('featuredImage', $params)) {
		$featured_image = nova_site_bridge_resolve_media_item($params['featuredImage'], (int) $result);
		if (is_wp_error($featured_image)) {
			return $featured_image;
		}
		if ($featured_image && !empty($featured_image['id'])) {
			set_post_thumbnail((int) $result, (int) $featured_image['id']);
		}
	}
	if (!empty($params['meta']) && is_array($params['meta'])) {
		foreach ($params['meta'] as $meta_key => $meta_value) {
			$normalized_key = sanitize_key((string) $meta_key);
			if ($normalized_key === '') {
				continue;
			}
			if (is_scalar($meta_value) || $meta_value === null) {
				update_post_meta((int) $result, $normalized_key, $meta_value);
			}
		}
	}

	$post = get_post((int) $result);
	return rest_ensure_response(
		array(
			'ok' => true,
			'post' => nova_site_bridge_build_post_payload($post),
		)
	);
}

function nova_site_bridge_register_routes() {
	register_rest_route(
		NOVA_SITE_BRIDGE_NAMESPACE,
		'/site',
		array(
			'methods' => WP_REST_Server::READABLE,
			'callback' => 'nova_site_bridge_handle_site',
			'permission_callback' => 'nova_site_bridge_permission_callback',
		)
	);

	register_rest_route(
		NOVA_SITE_BRIDGE_NAMESPACE,
		'/diagnostics',
		array(
			'methods' => WP_REST_Server::READABLE,
			'callback' => 'nova_site_bridge_handle_diagnostics',
			'permission_callback' => 'nova_site_bridge_permission_callback',
		)
	);

	register_rest_route(
		NOVA_SITE_BRIDGE_NAMESPACE,
		'/health',
		array(
			'methods' => WP_REST_Server::READABLE,
			'callback' => 'nova_site_bridge_handle_health',
			'permission_callback' => 'nova_site_bridge_permission_callback',
		)
	);

	register_rest_route(
		NOVA_SITE_BRIDGE_NAMESPACE,
		'/monitor',
		array(
			'methods' => WP_REST_Server::READABLE,
			'callback' => 'nova_site_bridge_handle_monitor_status',
			'permission_callback' => 'nova_site_bridge_permission_callback',
		)
	);

	register_rest_route(
		NOVA_SITE_BRIDGE_NAMESPACE,
		'/monitor/run',
		array(
			'methods' => WP_REST_Server::CREATABLE,
			'callback' => 'nova_site_bridge_handle_monitor_run',
			'permission_callback' => 'nova_site_bridge_permission_callback',
		)
	);

	register_rest_route(
		NOVA_SITE_BRIDGE_NAMESPACE,
		'/plugins',
		array(
			'methods' => WP_REST_Server::READABLE,
			'callback' => 'nova_site_bridge_handle_plugins_list',
			'permission_callback' => 'nova_site_bridge_permission_callback',
		)
	);

	register_rest_route(
		NOVA_SITE_BRIDGE_NAMESPACE,
		'/plugins/update',
		array(
			'methods' => WP_REST_Server::CREATABLE,
			'callback' => 'nova_site_bridge_handle_plugins_update',
			'permission_callback' => 'nova_site_bridge_permission_callback',
		)
	);

	register_rest_route(
		NOVA_SITE_BRIDGE_NAMESPACE,
		'/plugins/manage',
		array(
			'methods' => WP_REST_Server::CREATABLE,
			'callback' => 'nova_site_bridge_handle_plugins_manage',
			'permission_callback' => 'nova_site_bridge_permission_callback',
		)
	);

	register_rest_route(
		NOVA_SITE_BRIDGE_NAMESPACE,
		'/recover',
		array(
			'methods' => WP_REST_Server::CREATABLE,
			'callback' => 'nova_site_bridge_handle_recover',
			'permission_callback' => 'nova_site_bridge_permission_callback',
		)
	);

	register_rest_route(
		NOVA_SITE_BRIDGE_NAMESPACE,
		'/posts/upsert',
		array(
			'methods' => WP_REST_Server::CREATABLE,
			'callback' => 'nova_site_bridge_handle_upsert_post',
			'permission_callback' => 'nova_site_bridge_permission_callback',
		)
	);
}
add_action('rest_api_init', 'nova_site_bridge_register_routes');
