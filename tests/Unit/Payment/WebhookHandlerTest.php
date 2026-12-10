<?php

namespace Kirki\Ecommerce\Tests\Unit\Payment;

use Kirki\Ecommerce\App\Payment\PaymentProvider;
use Kirki\Ecommerce\Tests\Unit\TestCase;

class WebhookHandlerTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $GLOBALS['kirki_test_deprecated'] = [];
    }

    public function test_a_provider_with_only_the_old_method_still_handles_the_webhook(): void
    {
        $provider = new class extends PaymentProvider {
            public function __construct()
            {
            }

            public function webhook()
            {
                return false;
            }
        };

        $this->assertFalse($provider->handle_webhook());
        $this->assertCount(1, $GLOBALS['kirki_test_deprecated']);
    }

    public function test_a_provider_with_only_the_new_method_answers_the_old_one_too(): void
    {
        $provider = new class extends PaymentProvider {
            public function __construct()
            {
            }

            public function handle_webhook()
            {
                return false;
            }
        };

        $this->assertFalse($provider->handle_webhook());
        $this->assertSame([], $GLOBALS['kirki_test_deprecated']);
        $this->assertFalse($provider->webhook());
        $this->assertCount(1, $GLOBALS['kirki_test_deprecated']);
    }

    public function test_a_provider_with_neither_method_reports_success_without_a_notice(): void
    {
        $provider = new class extends PaymentProvider {
            public function __construct()
            {
            }
        };

        $this->assertTrue($provider->handle_webhook());
        $this->assertSame([], $GLOBALS['kirki_test_deprecated']);
    }

    public function test_an_old_method_that_calls_its_parent_does_not_loop(): void
    {
        $provider = new class extends PaymentProvider {
            public $runs = 0;

            public function __construct()
            {
            }

            public function webhook()
            {
                $this->runs++;

                return parent::webhook();
            }
        };

        $this->assertTrue($provider->handle_webhook());
        $this->assertSame(1, $provider->runs);
    }
}
