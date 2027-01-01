<?php

define('DB_NAME', getenv('DB_NAME') ?: 'kirki_ecommerce');
define('DB_USER', getenv('DB_USER') ?: 'wordpress');
define('DB_PASSWORD', getenv('DB_PASSWORD') ?: 'wordpress');
define('DB_HOST', getenv('DB_HOST') ?: 'mariadb');
define('DB_CHARSET', 'utf8mb4');
define('DB_COLLATE', '');

define('AUTH_KEY',         'dev-docker-auth-key-change-me');
define('SECURE_AUTH_KEY',  'dev-docker-secure-auth-key-change-me');
define('LOGGED_IN_KEY',    'dev-docker-logged-in-key-change-me');
define('NONCE_KEY',        'dev-docker-nonce-key-change-me');
define('AUTH_SALT',        'dev-docker-auth-salt-change-me');
define('SECURE_AUTH_SALT', 'dev-docker-secure-auth-salt-change-me');
define('LOGGED_IN_SALT',   'dev-docker-logged-in-salt-change-me');
define('NONCE_SALT',       'dev-docker-nonce-salt-change-me');

$table_prefix = 'wp_';

define('WP_DEBUG', true);
define('WP_DEBUG_LOG', '/var/www/html/wp-content/plugins/kirki-ecommerce/wordpress-debug.log');
define('WP_DEBUG_DISPLAY', true);
define('SCRIPT_DEBUG', true);
define('WP_ENVIRONMENT_TYPE', 'local');

$wp_url = getenv('WP_URL') ?: 'http://localhost:20100';
define('WP_HOME', $wp_url);
define('WP_SITEURL', $wp_url);
define('KECOM_WEBHOOK_BASE_URL', getenv('KECOM_WEBHOOK_BASE_URL') ?: 'http://localhost:20100');

// If we're behind a proxy server and using HTTPS, we need to alert WordPress of that fact
// see also https://wordpress.org/support/article/administration-over-ssl/#using-a-reverse-proxy
$enable_proxy = getenv('ENABLE_PROXY') ?: 'off';
if ($enable_proxy === 'on' && isset($_SERVER['HTTP_X_FORWARDED_PROTO']) && strpos($_SERVER['HTTP_X_FORWARDED_PROTO'], 'https') !== false) {
    $_SERVER['HTTPS'] = 'on';
}

define('KECOM_VITE_DEV_SERVER', 'http://localhost:' . (getenv('VITE_PORT') ?: '5173'));

define('FS_METHOD', 'direct');

// Set by `npm run payments:local`. Empty means the cloud catalog.
if (getenv('KIRKI_ECOMMERCE_PAYMENT_CATALOG_URL')) {
    define('KIRKI_ECOMMERCE_PAYMENT_CATALOG_URL', getenv('KIRKI_ECOMMERCE_PAYMENT_CATALOG_URL'));
}

if (! defined('ABSPATH')) {
    define('ABSPATH', __DIR__ . '/');
}

require_once ABSPATH . 'wp-settings.php';
