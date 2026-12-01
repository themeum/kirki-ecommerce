<?php

defined('ABSPATH') || exit;

use Kirki\Ecommerce\App\Services\OnlinePaymentService;

use function Kirki\Ecommerce\Framework\migrator;

return [
    'before_each' => function () {
        migrator()->run();
    },
    '1.0.0' => function () {
        // Nothing to do here
        // We need to keep it for running the migrator
    },
    '1.0.1' => function () {
        //
    },
    '1.0.2' => function () {
        //
    },
    '1.0.3' => function () {
        //
    },
    '1.0.4' => function () {
        (new OnlinePaymentService())->move_legacy_plugins();
    }
];
