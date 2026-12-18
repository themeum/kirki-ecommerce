<?php

namespace Kirki\Ecommerce\Tests\Unit\Payment;

use Kirki\Ecommerce\Payments\PayhereSignature;
use Kirki\Ecommerce\Tests\Unit\TestCase;

require_once dirname(__DIR__, 3) . '/payments/kirki-ecommerce-payhere/src/PayhereSignature.php';

/**
 * The expected values were computed outside the class with `openssl md5` on the formulas of the
 * PayHere Checkout API documentation, for the secret "test-secret-<a>" (digest D554D3D2...C226).
 */
class PayhereSignatureTest extends TestCase
{
    const MERCHANT = '1211149';
    const ORDER = '7-aabbccddeeff';
    const SECRET = 'test-secret-<a>';

    public function test_checkout_hash_matches_the_documented_formula(): void
    {
        $this->assertSame('D3051DD2BACE4935F363BC9AE0BDEB2C', PayhereSignature::checkout_hash(static::MERCHANT, static::ORDER, '1050.50', 'LKR', static::SECRET));
        $this->assertSame('AB1900056E9F199BAE9B17D5EACC8768', PayhereSignature::checkout_hash(static::MERCHANT, static::ORDER, '1000.00', 'LKR', static::SECRET));
    }

    public function test_notification_signature_matches_the_documented_formula(): void
    {
        $this->assertSame('4E9FA78B2D7AF681916EA23557DA46E6', PayhereSignature::notification_signature(static::MERCHANT, static::ORDER, '1050.50', 'LKR', '2', static::SECRET));
        $this->assertSame('6DAC5ED585E60D796A3B0BB5297E2F60', PayhereSignature::notification_signature(static::MERCHANT, static::ORDER, '1050.50', 'LKR', '-2', static::SECRET));
    }

    public function test_the_amount_is_hashed_as_posted_and_never_reformatted(): void
    {
        $as_posted = PayhereSignature::notification_signature(static::MERCHANT, static::ORDER, '1050.5', 'LKR', '2', static::SECRET);

        $this->assertSame('68FEAB257E70489066C67BE1D6D1074A', $as_posted);
        $this->assertNotSame(PayhereSignature::notification_signature(static::MERCHANT, static::ORDER, '1050.50', 'LKR', '2', static::SECRET), $as_posted);
    }

    public function test_a_lower_case_signature_still_matches(): void
    {
        $expected = PayhereSignature::notification_signature(static::MERCHANT, static::ORDER, '1050.50', 'LKR', '2', static::SECRET);

        $this->assertTrue(PayhereSignature::matches($expected, strtolower($expected)));
    }

    /**
     * @dataProvider changed_values
     */
    public function test_any_changed_value_fails_the_check(string $merchant, string $order, string $amount, string $currency, string $status, string $secret): void
    {
        $expected = PayhereSignature::notification_signature($merchant, $order, $amount, $currency, $status, $secret);
        $received = PayhereSignature::notification_signature(static::MERCHANT, static::ORDER, '1050.50', 'LKR', '2', static::SECRET);

        $this->assertFalse(PayhereSignature::matches($expected, $received));
    }

    public function changed_values(): array
    {
        return [
            'merchant' => ['1211150', static::ORDER, '1050.50', 'LKR', '2', static::SECRET],
            'order' => [static::MERCHANT, '7-aabbccddee00', '1050.50', 'LKR', '2', static::SECRET],
            'amount' => [static::MERCHANT, static::ORDER, '1050.51', 'LKR', '2', static::SECRET],
            'currency' => [static::MERCHANT, static::ORDER, '1050.50', 'USD', '2', static::SECRET],
            'status' => [static::MERCHANT, static::ORDER, '1050.50', 'LKR', '-2', static::SECRET],
            'secret' => [static::MERCHANT, static::ORDER, '1050.50', 'LKR', '2', 'another-secret'],
        ];
    }

    public function test_a_missing_signature_never_matches(): void
    {
        $expected = PayhereSignature::notification_signature(static::MERCHANT, static::ORDER, '1050.50', 'LKR', '2', static::SECRET);

        $this->assertFalse(PayhereSignature::matches($expected, ''));
        $this->assertFalse(PayhereSignature::matches('', ''));
    }
}
