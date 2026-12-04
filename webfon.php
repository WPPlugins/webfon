<?php
/**
 * Plugin Name:       Webfon
 * Description:       Voice and video calls, live chat and an AI agent on your site. Visitors call you from the browser: no app, no phone number.
 * Version:           1.0.2
 * Requires at least: 6.3
 * Requires PHP:      7.4
 * Author:            Webfon
 * Author URI:        https://webfon.io
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       webfon
 */

defined('ABSPATH') || exit;

add_action('admin_init', function () {
    register_setting('webfon', 'webfon_provider_id', ['sanitize_callback' => 'webfon_sanitize_provider_id']);
    register_setting('webfon', 'webfon_secret_key', ['sanitize_callback' => 'sanitize_text_field']);
    register_setting('webfon', 'webfon_exclude', ['sanitize_callback' => 'webfon_sanitize_exclude']);
    register_setting('webfon', 'webfon_api_url', ['sanitize_callback' => 'webfon_sanitize_api_url']);
    register_setting('webfon', 'webfon_gravatar', ['type' => 'boolean', 'sanitize_callback' => 'rest_sanitize_boolean']);
    // Its field shows with WooCommerce alone; registered without it, saving the page would clear it.
    if (class_exists('WooCommerce')) {
        register_setting('webfon', 'webfon_tool_secret', ['sanitize_callback' => 'webfon_sanitize_tool_secret']);
    }
});

add_filter('plugin_action_links_' . plugin_basename(__FILE__), function ($links) {
    return ['settings' => '<a href="' . esc_url(admin_url('options-general.php?page=webfon')) . '">' . esc_html__('Settings', 'webfon') . '</a>'] + $links;
});

// The AI agent's tools on a WooCommerce store; they read its orders through WooCommerce's own API alone (HPOS).
add_action('plugins_loaded', function () {
    if (class_exists('WooCommerce')) {
        require __DIR__ . '/tools.php';
    }
});
add_action('before_woocommerce_init', function () {
    if (class_exists(\Automattic\WooCommerce\Utilities\FeaturesUtil::class)) {
        \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility('custom_order_tables', __FILE__, true);
        \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility('cart_checkout_blocks', __FILE__, true);
    }
});

function webfon_sanitize_provider_id($value)
{
    $value = trim((string) $value);
    if ('' === $value || wp_is_uuid($value)) {
        return $value;
    }
    add_settings_error('webfon_provider_id', 'invalid', __('The Provider ID is a UUID: copy it from the Webfon panel.', 'webfon'));

    return get_option('webfon_provider_id', '');
}

/** An http(s) address, kept without the trailing slash: the widget appends /v1/… to it. */
function webfon_sanitize_api_url($value)
{
    $value = untrailingslashit(trim((string) $value));
    $url = wp_parse_url($value);
    if ('' === $value || (in_array($url['scheme'] ?? '', ['http', 'https'], true) && !empty($url['host']))) {
        return esc_url_raw($value);
    }
    add_settings_error('webfon_api_url', 'invalid', __('The API URL is an http(s) address, such as https://api.webfon.io.', 'webfon'));

    return get_option('webfon_api_url', '');
}

/** The AI agent's signing secret as the Webfon panel shows it: whsec_ and the key in base64. */
function webfon_sanitize_tool_secret($value)
{
    $value = trim((string) $value);
    if ('' === $value || (0 === strpos($value, 'whsec_') && base64_decode(substr($value, 6), true))) {
        return $value;
    }
    add_settings_error('webfon_tool_secret', 'invalid', __('The signing secret starts with whsec_: copy it from the Webfon panel.', 'webfon'));

    return get_option('webfon_tool_secret', '');
}

/** One path per line; a pasted address keeps only its path. */
function webfon_sanitize_exclude($value)
{
    $paths = [];
    foreach (preg_split('/\R/', (string) $value) as $line) {
        if ('' !== trim($line)) {
            $paths[] = webfon_path(trim($line));
        }
    }

    return implode("\n", array_unique($paths));
}

/** An address's path, decoded (/ürün, not /%C3%BCr%C3%BCn): what the exclusion list holds and compares. */
function webfon_path($url)
{
    return '/' . ltrim(sanitize_text_field(rawurldecode((string) wp_parse_url($url, PHP_URL_PATH))), '/');
}

/** Whether this page is on the exclusion list: * matches anything, a trailing slash is ignored. */
function webfon_excluded()
{
    // esc_url_raw, not sanitize_text_field: that strips %XX, so /%C3%BCr%C3%BCn would no longer be /ürün.
    $path = untrailingslashit(webfon_path(esc_url_raw(wp_unslash($_SERVER['REQUEST_URI'] ?? ''))));
    foreach (array_filter(explode("\n", (string) get_option('webfon_exclude'))) as $pattern) {
        $pattern = untrailingslashit($pattern);
        if (fnmatch($pattern, $path) || fnmatch($pattern, $path . '/')) {
            return true;
        }
    }

    return false;
}

add_action('admin_menu', function () {
    add_options_page('Webfon', 'Webfon', 'manage_options', 'webfon', 'webfon_settings_page');
});

add_action('admin_enqueue_scripts', function ($hook) {
    if ('settings_page_webfon' === $hook) {
        wp_enqueue_style('webfon-admin', plugins_url('admin.css', __FILE__), [], (string) filemtime(__DIR__ . '/admin.css'));
    }
});

function webfon_panel_url()
{
    return untrailingslashit(apply_filters('webfon_panel_url', 'https://panel.webfon.io'));
}

/**
 * The panel's Kurulum page for this site: its address and this settings page to come back to; with WooCommerce, the
 * ticked AI agent tools (webfon_tools_sent()) as the base64url of their JSON in the fragment, which reaches no server,
 * so its length meets no server's limit.
 */
function webfon_connect_url()
{
    $url = webfon_panel_url() . '/client/connect?' . http_build_query([
        'site' => home_url('/'),
        'return' => admin_url('options-general.php?page=webfon'),
        'state' => wp_create_nonce('webfon_connect'),
    ]);
    $tools = class_exists('WooCommerce') ? webfon_tools_sent() : [];

    return $tools ? $url . '#tools=' . rtrim(strtr(base64_encode(wp_json_encode($tools, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)), '+/', '-_'), '=') : $url;
}

// Connect and Reconnect: the AI agent tools ticked are kept (their routes alone answer), then the panel opens with them.
// By the page, not a Location header: with the tools the address runs past 10 KB, past nginx's default FastCGI buffer.
add_action('admin_post_webfon_connect', function () {
    if (!current_user_can('manage_options')) {
        wp_die(esc_html__('You cannot connect this site to Webfon.', 'webfon'), 403);
    }
    check_admin_referer('webfon_connect_tools', 'webfon_connect_nonce');
    if (class_exists('WooCommerce')) {
        $ticked = array_map('sanitize_key', (array) wp_unslash($_POST['webfon_tools'] ?? []));
        update_option('webfon_tools', array_values(array_intersect(array_column(webfon_tools(), 'name'), $ticked)));
    }
    nocache_headers();
    printf(
        '<!DOCTYPE html><meta charset="utf-8"><meta http-equiv="refresh" content="0;url=%1$s"><title>Webfon</title><p><a href="%1$s">%2$s</a></p>',
        esc_url(webfon_connect_url()),
        esc_html__('Continue to the Webfon panel', 'webfon')
    );
    exit;
});

/**
 * Kurulum's code, from the panel: wfn_ and the base64url of a JSON object, the provider (`pid`), its secret key (`sk`),
 * the AI agent's signing secret when the agent took this site's tools (`ts`) and the API's address (`api`, kept empty
 * when it is the widget's own default).
 */
function webfon_apply_code(string $code): bool
{
    $data = 0 === strpos($code, 'wfn_') ? json_decode((string) base64_decode(strtr(substr($code, 4), '-_', '+/')), true) : null;
    if (!is_array($data) || !wp_is_uuid((string) ($data['pid'] ?? ''))) {
        return false;
    }
    update_option('webfon_provider_id', $data['pid']);
    update_option('webfon_secret_key', sanitize_text_field((string) ($data['sk'] ?? '')));
    // The widget's AI agent's signing secret: an empty one when it has none (the one held goes), none when the panel's
    // user may not see it (the one held stays).
    if (array_key_exists('ts', $data)) {
        '' === (string) $data['ts'] ? delete_option('webfon_tool_secret') : update_option('webfon_tool_secret', sanitize_text_field((string) $data['ts']));
    }
    $api = untrailingslashit(esc_url_raw((string) ($data['api'] ?? '')));
    update_option('webfon_api_url', 'https://api.webfon.io' === $api ? '' : $api);

    return true;
}

// The code back from the panel (its return, GET) or pasted (POST), on this page alone; the state is the Kurulum
// button's nonce, so no link another sends connects the site to their provider. Redirected so the code leaves the
// address: to the page alone when taken (the card shows the connection), with a notice when not.
add_action('admin_init', function () {
    if ('webfon' !== sanitize_key(wp_unslash($_GET['page'] ?? '')) || !isset($_REQUEST['webfon_code']) || !current_user_can('manage_options')) {
        return;
    }
    $state = sanitize_text_field(wp_unslash($_REQUEST['state'] ?? ''));
    $done = wp_verify_nonce($state, 'webfon_connect') && webfon_apply_code(sanitize_text_field(wp_unslash($_REQUEST['webfon_code'])));
    wp_safe_redirect(admin_url('options-general.php?page=webfon' . ($done ? '' : '&webfon_connected=0')));
    exit;
}, 20);

// Disconnect: the connection's values go (the widget, custom login and the AI agent's tools with them); Hide on pages
// is the site's own and stays for a reconnect.
add_action('admin_init', function () {
    if ('webfon' !== sanitize_key(wp_unslash($_GET['page'] ?? '')) || !isset($_POST['webfon_disconnect']) || !current_user_can('manage_options')) {
        return;
    }
    check_admin_referer('webfon_disconnect', 'webfon_disconnect');
    foreach (['webfon_provider_id', 'webfon_secret_key', 'webfon_tool_secret', 'webfon_api_url'] as $option) {
        delete_option($option);
    }
    wp_safe_redirect(admin_url('options-general.php?page=webfon&webfon_connected=off'));
    exit;
}, 20);

/**
 * Whether the connection is still Webfon's, asked on each visit of the settings page: the provider, and the secret key
 * and signing secret held, sent as their SHA-256 alone. False: Webfon has no active provider of that ID. Null: Webfon did
 * not answer. Else ['name' => the provider's, 'secret_key' => current, 'agent' => the widget has an AI agent,
 * 'tool_secret' => current].
 */
function webfon_connection()
{
    $hash = fn($option) => '' === ($value = (string) get_option($option, '')) ? '' : hash('sha256', $value);
    $response = wp_remote_post((get_option('webfon_api_url') ?: 'https://api.webfon.io') . '/v1/public/provider/' . rawurlencode((string) get_option('webfon_provider_id')) . '/connection', [
        'timeout' => 5,
        'headers' => ['Content-Type' => 'application/json'],
        'body' => wp_json_encode(['sk' => $hash('webfon_secret_key'), 'ts' => $hash('webfon_tool_secret')]),
    ]);
    $status = wp_remote_retrieve_response_code($response);
    if (404 === $status) {
        return false;
    }
    $data = 200 === $status ? (json_decode(wp_remote_retrieve_body($response), true)['data'] ?? null) : null;

    return is_array($data) ? $data : null;
}

/** A line of the connection card: what works on the site, and how. $text is HTML, a link at most. */
function webfon_check(string $state, string $title, string $text)
{
    printf(
        '<li class="is-%1$s"><span class="dashicons dashicons-%2$s" aria-hidden="true"></span><strong>%3$s</strong><span>%4$s</span></li>',
        esc_attr($state),
        esc_attr(['on' => 'yes-alt', 'off' => 'remove', 'warning' => 'warning'][$state]),
        esc_html($title),
        wp_kses($text, ['a' => ['href' => [], 'target' => [], 'rel' => []]])
    );
}

/** Connect's and Reconnect's form: with WooCommerce, the AI agent tools it sends, ticked as last kept. */
function webfon_connect_fields()
{
    echo '<input type="hidden" name="action" value="webfon_connect">';
    wp_nonce_field('webfon_connect_tools', 'webfon_connect_nonce');
    if (!class_exists('WooCommerce')) {
        return;
    }
    $ticked = webfon_tools_ticked();
    ?>
    <fieldset class="webfon-tools">
        <legend><?php esc_html_e('AI agent tools', 'webfon'); ?></legend>
        <p><?php esc_html_e('Connecting adds the ticked ones to your provider\'s AI agent in the Webfon panel; the site answers those alone.', 'webfon'); ?></p>
        <div>
            <?php foreach (webfon_tools() as $tool) : ?>
                <label><input type="checkbox" name="webfon_tools[]" value="<?php echo esc_attr($tool['name']); ?>"<?php checked(in_array($tool['name'], $ticked, true)); ?>> <?php echo esc_html($tool['label']); ?></label>
            <?php endforeach; ?>
        </div>
    </fieldset>
    <?php
}

function webfon_settings_page()
{
    $provider_id = (string) get_option('webfon_provider_id', '');
    // Display alone: the admin_init handler above took the code and checked its nonce.
    $connected = isset($_GET['webfon_connected']) ? sanitize_key(wp_unslash($_GET['webfon_connected'])) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
    $notice = [
        '0' => ['error', __('The connection code was not taken: connect again, or paste the code the Webfon panel shows.', 'webfon')],
        'off' => ['success', __('Disconnected from Webfon: the widget is off the site.', 'webfon')],
    ][$connected] ?? null;
    ?>
    <div class="wrap webfon">
        <div class="webfon-header">
            <img src="<?php echo esc_url(plugins_url('logo.svg', __FILE__)); ?>" width="32" height="32" alt="">
            <h1>Webfon</h1>
            <div class="webfon-actions">
                <?php if ('' !== $provider_id) : ?>
                    <button type="submit" form="webfon-connect" class="button"><?php esc_html_e('Reconnect', 'webfon'); ?></button>
                    <form method="post" action="<?php echo esc_url(admin_url('options-general.php?page=webfon')); ?>"
                          onsubmit="return confirm(<?php echo esc_attr(wp_json_encode(__('Disconnect this site from Webfon? The widget leaves the site, and signed-in users and the AI agent stop working until you connect again.', 'webfon'))); ?>)">
                        <?php wp_nonce_field('webfon_disconnect', 'webfon_disconnect'); ?>
                        <?php submit_button(__('Disconnect', 'webfon'), 'secondary webfon-disconnect', 'webfon_disconnect_submit', false); ?>
                    </form>
                <?php endif; ?>
                <a class="button" href="<?php echo esc_url(webfon_panel_url()); ?>" target="_blank" rel="noopener"
                   title="<?php esc_attr_e('Webfon panel', 'webfon'); ?>" aria-label="<?php esc_attr_e('Webfon panel', 'webfon'); ?>">
                    <span class="dashicons dashicons-external" aria-hidden="true"></span>
                </a>
            </div>
        </div>
        <hr class="wp-header-end">
        <?php if ($notice) : ?>
            <div class="notice notice-<?php echo esc_attr($notice[0]); ?> is-dismissible"><p><?php echo esc_html($notice[1]); ?></p></div>
        <?php endif; ?>

        <div class="card webfon-connection<?php echo '' === $provider_id ? ' webfon-welcome' : ''; ?>">
            <?php if ('' === $provider_id) : ?>
                <h2><?php esc_html_e('Connect your site to Webfon', 'webfon'); ?></h2>
                <p><?php esc_html_e('Sign in to the Webfon Panel and choose the provider you want to connect to this site. You come back to this screen when the connection is complete.', 'webfon'); ?></p>
                <form id="webfon-connect" method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                    <?php webfon_connect_fields(); ?>
                    <button type="submit" class="button button-primary button-hero"><?php esc_html_e('Connect with Webfon', 'webfon'); ?></button>
                </form>
            <?php else : ?>
                <?php $check = webfon_connection(); // What changed in the Webfon panel since the last connection: a Reconnect brings it. ?>
                <div class="webfon-status">
                    <span class="webfon-dot" aria-hidden="true"></span>
                    <div>
                        <h2><?php esc_html_e('Connected', 'webfon'); ?></h2>
                        <?php // The provider's name as Webfon has it now; its ID when Webfon did not answer. ?>
                        <p><?php esc_html_e('Provider', 'webfon'); ?>
                            <?php if (is_array($check) && '' !== (string) ($check['name'] ?? '')) : ?>
                                <strong><?php echo esc_html($check['name']); ?></strong>
                            <?php else : ?>
                                <code><?php echo esc_html($provider_id); ?></code>
                            <?php endif; ?>
                        </p>
                    </div>
                </div>
                <ul class="webfon-checks">
                    <?php
                    if (false === $check) {
                        webfon_check('warning', __('Provider', 'webfon'), esc_html__('Webfon has no active provider of this ID: it was deleted or switched off. Reconnect to choose one.', 'webfon'));
                    } elseif (null === $check) {
                        webfon_check('warning', __('Connection', 'webfon'), esc_html__('Webfon could not be asked whether this connection is current; the lines below are as last connected.', 'webfon'));
                    }
                    webfon_check('on', __('Chat widget', 'webfon'), esc_html(get_option('webfon_exclude')
                        ? __('Shows on every page but the ones under Hide on pages.', 'webfon')
                        : __('Shows on every page of the site.', 'webfon'))
                        . ' <a href="' . esc_url(home_url('/')) . '" target="_blank" rel="noopener">' . esc_html__('View site', 'webfon') . '</a>');
                    if (!get_option('webfon_secret_key')) {
                        webfon_check('off', __('Signed-in users', 'webfon'), esc_html__('Chat as anonymous visitors: no secret key is set.', 'webfon'));
                    } elseif (is_array($check) && !$check['secret_key']) {
                        webfon_check('warning', __('Signed-in users', 'webfon'), esc_html__('The provider\'s secret key changed in Webfon: signed-in users cannot chat as themselves until you reconnect.', 'webfon'));
                    } else {
                        webfon_check('on', __('Signed-in users', 'webfon'), esc_html__('Chat as themselves: their name, email address, avatar, language and WooCommerce billing phone are sent to Webfon.', 'webfon'));
                    }
                    if (class_exists('WooCommerce')) {
                        if (!get_option('webfon_tool_secret') && is_array($check) && $check['agent']) {
                            webfon_check('warning', __('AI agent', 'webfon'), esc_html__('This site\'s provider has an AI agent now: reconnect to link it.', 'webfon'));
                        } elseif (!get_option('webfon_tool_secret')) {
                            webfon_check('off', __('AI agent', 'webfon'), esc_html__('Not linked. Reconnect once this site\'s provider has an AI agent in the Webfon panel.', 'webfon'));
                        } elseif (is_array($check) && !$check['tool_secret']) {
                            webfon_check('warning', __('AI agent', 'webfon'), $check['agent']
                                ? esc_html__('The provider\'s AI agent or its signing secret changed in Webfon: its calls are refused until you reconnect.', 'webfon')
                                : esc_html__('This site\'s provider has no AI agent any more: reconnect.', 'webfon'));
                        } else {
                            webfon_check('on', __('AI agent', 'webfon'), esc_html__('Answers with the tools ticked below; reconnect after changing them.', 'webfon'));
                        }
                    }
                    ?>
                </ul>
                <form id="webfon-connect" method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                    <?php webfon_connect_fields(); ?>
                </form>
            <?php endif; ?>
            <details class="webfon-code">
                <summary><?php esc_html_e('Have a connection code?', 'webfon'); ?></summary>
                <form method="post" action="<?php echo esc_url(admin_url('options-general.php?page=webfon')); ?>">
                    <input type="hidden" name="state" value="<?php echo esc_attr(wp_create_nonce('webfon_connect')); ?>">
                    <input name="webfon_code" type="text" class="regular-text code" placeholder="wfn_…" required aria-label="<?php esc_attr_e('Connection code', 'webfon'); ?>">
                    <?php submit_button(__('Connect', 'webfon'), 'secondary', 'webfon_apply', false); ?>
                </form>
            </details>
        </div>

        <?php // novalidate: a field the browser refuses inside the closed Advanced would stop the save unseen; the sanitize callbacks check them. ?>
        <form method="post" action="options.php" novalidate>
            <?php settings_fields('webfon'); ?>
            <div class="card">
                <h2><label for="webfon_exclude"><?php esc_html_e('Hide on pages', 'webfon'); ?></label></h2>
                <p><?php esc_html_e('The widget stays off these pages. One address per line, the part after the domain or the full address; * matches anything: /checkout* hides the checkout and the order confirmation, / is the home page alone.', 'webfon'); ?></p>
                <textarea name="webfon_exclude" id="webfon_exclude" rows="4" class="large-text code"
                          placeholder="/checkout*&#10;/cart"><?php echo esc_textarea(get_option('webfon_exclude', '')); ?></textarea>
            </div>
            <div class="card">
                <h2><?php esc_html_e('Avatars', 'webfon'); ?></h2>
                <p><label><input name="webfon_gravatar" id="webfon_gravatar" type="checkbox" value="1"<?php checked((bool) get_option('webfon_gravatar')); ?>>
                    <?php esc_html_e('Send signed-in users\' Gravatar photos', 'webfon'); ?></label></p>
                <p class="description">
                    <?php esc_html_e('Off by default. When on, the plugin asks Gravatar (by Automattic) once a day whether a signed-in user has a photo, sending the hash of their email address, so that Webfon shows the photo to your agents.', 'webfon'); ?>
                    <a href="https://wordpress.com/tos/" target="_blank" rel="noopener"><?php esc_html_e('Terms of service', 'webfon'); ?></a> ·
                    <a href="https://automattic.com/privacy/" target="_blank" rel="noopener"><?php esc_html_e('Privacy policy', 'webfon'); ?></a>
                </p>
            </div>
            <details class="card webfon-advanced">
                <summary>
                    <h2><?php esc_html_e('Advanced', 'webfon'); ?></h2>
                    <span><?php esc_html_e('The connection\'s values, filled in when you connect.', 'webfon'); ?></span>
                </summary>
                <div class="webfon-advanced-body">
                    <table class="form-table" role="presentation">
                        <tr>
                            <th scope="row"><label for="webfon_provider_id"><?php esc_html_e('Provider ID', 'webfon'); ?></label></th>
                            <td>
                                <input name="webfon_provider_id" id="webfon_provider_id" type="text" class="regular-text code"
                                       value="<?php echo esc_attr($provider_id); ?>">
                                <p class="description"><?php esc_html_e('Webfon panel → Providers → your provider → General → ID. Give each site a provider of its own: the signed-in users of two sites sharing one would be one Webfon customer per user ID.', 'webfon'); ?></p>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row"><label for="webfon_secret_key"><?php esc_html_e('Secret key', 'webfon'); ?></label></th>
                            <td>
                                <input name="webfon_secret_key" id="webfon_secret_key" type="password" class="regular-text code"
                                       autocomplete="new-password" value="<?php echo esc_attr(get_option('webfon_secret_key', '')); ?>">
                                <p class="description"><?php esc_html_e('Webfon panel → Providers → your provider → Credentials → Secret Key. Empty, everyone chats as an anonymous visitor. A key renewed in the panel goes here too, or reconnect: until then signed-in users cannot chat as themselves.', 'webfon'); ?></p>
                            </td>
                        </tr>
                        <?php if (class_exists('WooCommerce')) : ?>
                        <tr>
                            <th scope="row"><label for="webfon_tool_secret"><?php esc_html_e('Signing secret', 'webfon'); ?></label></th>
                            <td>
                                <input name="webfon_tool_secret" id="webfon_tool_secret" type="password" class="regular-text code"
                                       autocomplete="new-password" value="<?php echo esc_attr(get_option('webfon_tool_secret', '')); ?>">
                                <p class="description"><?php esc_html_e('Webfon panel → AI Agents → your agent → Edit AI Agent → General → Signing Secret: with it the AI agent reaches signed-in customers\' orders. A secret renewed in the panel goes here too, or reconnect.', 'webfon'); ?></p>
                            </td>
                        </tr>
                        <?php endif; ?>
                        <tr>
                            <th scope="row"><label for="webfon_api_url"><?php esc_html_e('API URL', 'webfon'); ?></label></th>
                            <td>
                                <input name="webfon_api_url" id="webfon_api_url" type="url" class="regular-text code"
                                       placeholder="https://api.webfon.io" value="<?php echo esc_attr(get_option('webfon_api_url', '')); ?>">
                                <p class="description"><?php esc_html_e('Leave it empty for Webfon\'s own servers; fill it in only when Webfon gives you another address.', 'webfon'); ?></p>
                            </td>
                        </tr>
                    </table>
                </div>
            </details>
            <?php submit_button(); ?>
        </form>
    </div>
    <?php
}

add_action('wp_enqueue_scripts', function () {
    $provider_id = get_option('webfon_provider_id');
    if (!$provider_id || webfon_excluded()) {
        return;
    }

    wp_enqueue_script('webfon', 'https://assets.webfon.io/sdk.js', [], null, ['strategy' => 'async']);

    $config = 'window.WebfonConfig = ' . wp_json_encode(array_filter(['providerId' => $provider_id, 'apiUrl' => get_option('webfon_api_url')])) . ";\n";
    // Signed-out pages get no getToken: the widget then drops a member token it cached, so a sign-out
    // shows on the next page.
    if (get_option('webfon_secret_key') && is_user_logged_in()) {
        $config .= sprintf(
            <<<'JS'
WebfonConfig.getToken = async ({jkt}) => {
  const res = await fetch(%s, {
    method: 'POST',
    headers: {'Content-Type': 'application/json', 'X-WP-Nonce': %s},
    body: JSON.stringify({jkt}),
  });
  if (res.status >= 500) throw new Error('webfon token: ' + res.status); // a failure, not a sign-out
  return res.ok ? (await res.json()).token : null;
};
JS,
            wp_json_encode(rest_url('webfon/v1/token')),
            wp_json_encode(wp_create_nonce('wp_rest'))
        );
    }
    wp_add_inline_script('webfon', $config, 'before');
});

// The X-WP-Nonce above is what admits the user here: WordPress answers REST requests from any origin
// with credentials, and without the nonce it treats the request as signed out.
add_action('rest_api_init', function () {
    register_rest_route('webfon/v1', '/token', [
        'methods' => 'POST',
        'callback' => 'webfon_token',
        'permission_callback' => 'is_user_logged_in',
    ]);
});

/** The signed-in user as a Webfon member: the socket token the widget connects with (custom login). */
function webfon_token(WP_REST_Request $request)
{
    $secret = (string) get_option('webfon_secret_key');
    $jkt = (string) $request->get_param('jkt');
    if ('' === $secret || !preg_match('/^[A-Za-z0-9_-]{43}$/', $jkt)) {
        return new WP_Error('webfon_bad_request', 'Bad request', ['status' => 400]);
    }

    $user = wp_get_current_user();
    $now = time();
    $claims = array_filter([
        'pid' => get_option('webfon_provider_id'),
        'uid' => (string) $user->ID, // the AI agent's tools find the user by it ({external_id})
        'type' => 'user',
        'cnf' => ['jkt' => $jkt],
        'name' => $user->display_name ?: $user->user_login,
        'email' => $user->user_email,
        'phone' => get_user_meta($user->ID, 'billing_phone', true), // WooCommerce; Webfon keeps only +<country code> numbers
        'avatar' => webfon_avatar($user->ID),
        'language' => explode('_', get_user_locale($user))[0],
        'iat' => $now,
        'exp' => $now + 2 * HOUR_IN_SECONDS,
    ]);

    return ['token' => webfon_jwt($claims, $secret)];
}

/**
 * The user's avatar, or null when Gravatar has none: WordPress's address always draws a placeholder. None while the
 * site shows no avatars (Settings → Discussion), nor from Gravatar until the owner ticks Send signed-in users' Gravatar
 * photos. Gravatar's answer is kept a day in the user's meta, as the token is asked for on every page.
 */
function webfon_avatar(int $user_id): ?string
{
    if (!get_option('show_avatars')) {
        return null;
    }
    $url = get_avatar_url($user_id, ['default' => '404', 'scheme' => 'https']);
    if (!$url || false === strpos($url, 'gravatar.com/')) {
        return $url ?: null; // a local-avatar plugin's own file
    }
    if (!get_option('webfon_gravatar')) {
        return null;
    }

    $seen = get_user_meta($user_id, 'webfon_avatar', true);
    if (!is_array($seen) || $seen['url'] !== $url || $seen['at'] < time() - DAY_IN_SECONDS) {
        $found = 200 === wp_remote_retrieve_response_code(wp_remote_head($url, ['timeout' => 3]));
        $seen = ['url' => $url, 'found' => $found, 'at' => time()];
        update_user_meta($user_id, 'webfon_avatar', $seen);
    }

    return $seen['found'] ? $url : null;
}

/** HS256 JWT. */
function webfon_jwt(array $claims, string $secret): string
{
    $b64 = fn(string $data): string => rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    $unsigned = $b64('{"alg":"HS256","typ":"JWT"}') . '.' . $b64(wp_json_encode($claims));

    return $unsigned . '.' . $b64(hash_hmac('sha256', $unsigned, $secret, true));
}
