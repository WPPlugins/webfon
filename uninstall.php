<?php

defined('WP_UNINSTALL_PLUGIN') || exit;

delete_option('webfon_provider_id');
delete_option('webfon_secret_key');
delete_option('webfon_exclude');
delete_option('webfon_api_url');
delete_option('webfon_tool_secret');
delete_option('webfon_tools');
delete_option('webfon_gravatar');
delete_metadata('user', 0, 'webfon_avatar', '', true);
