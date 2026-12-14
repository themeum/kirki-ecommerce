<?php

namespace Kirki\Ecommerce\Tests\Integration;

use Kirki\Ecommerce\App\Payment\LegacyPaymentGateways;
use WP_UnitTestCase;

class LegacyPaymentGatewaysTest extends WP_UnitTestCase
{
    public function test_old_slug_is_found_only_for_released_gateways(): void
    {
        $this->assertSame('kirki-stripe', LegacyPaymentGateways::old_slug('kirki-ecommerce-stripe'));
        $this->assertNull(LegacyPaymentGateways::old_slug('kirki-ecommerce-pro'));
        $this->assertNull(LegacyPaymentGateways::old_slug('kirki-stripe'));
        $this->assertSame('kirki-ecommerce-stripe', LegacyPaymentGateways::new_slug('kirki-stripe'));
    }

    public function test_an_old_slug_icon_url_points_at_the_new_folder(): void
    {
        $this->assertSame(
            plugins_url('kirki-ecommerce-stripe/assets/logo.svg'),
            LegacyPaymentGateways::icon_url(plugins_url('kirki-stripe/assets/logo.svg'))
        );
    }

    public function test_other_icon_urls_stay_the_same(): void
    {
        $urls = [
            plugins_url('kirki-ecommerce-stripe/assets/logo.svg'),
            plugins_url('kirki-ecommerce/app/Payment/Providers/logo.svg'),
            plugins_url('kirki-pro/assets/logo.svg'),
            'https://cdn.example.com/kirki-stripe/assets/logo.svg',
            '',
        ];

        foreach ($urls as $url) {
            $this->assertSame($url, LegacyPaymentGateways::icon_url($url), $url);
        }

        $this->assertNull(LegacyPaymentGateways::icon_url(null));
    }
}
