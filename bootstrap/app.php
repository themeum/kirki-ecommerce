<?php

use Kirki\Ecommerce\Framework\Application;
use Kirki\Ecommerce\Framework\Wordpress\Extension;

defined('ABSPATH') || exit;

$app = Application::configure(KIRKI_ECOMMERCE_PLUGIN_PATH)
    ->use_prefix(KIRKI_ECOMMERCE_PREFIX)
    ->use_version(KIRKI_ECOMMERCE_VERSION)
    ->use_app_mode(KIRKI_ECOMMERCE_MODE)
    ->use_routing(KIRKI_ECOMMERCE_PLUGIN_PATH . 'routes/site.php')
    ->use_routing(KIRKI_ECOMMERCE_PLUGIN_PATH . 'routes/api.php');

if (Extension::is_active('kirki/kirki.php')) {
    $app->use_routing(KIRKI_ECOMMERCE_PLUGIN_PATH . 'kirki/routes/api.php');
}

return $app->boot();
