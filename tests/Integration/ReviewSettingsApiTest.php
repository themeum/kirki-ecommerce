<?php

namespace Kirki\Ecommerce\Tests\Integration;

use Kirki\Ecommerce\App\Constants\OptionKeys;
use Kirki\Ecommerce\App\Constants\Review\ReviewModeration;
use Kirki\Ecommerce\App\Constants\Review\ReviewPermission;
use Kirki\Ecommerce\Tests\Support\RestTestCase;

class ReviewSettingsApiTest extends RestTestCase
{
    /**
     * Build a valid product settings payload with the given overrides.
     *
     * @param array<string, mixed> $overrides Keys to change.
     * @return array<string, mixed>
     * @since 1.1.0
     */
    protected function product_payload(array $overrides = []): array
    {
        return [
            'key' => OptionKeys::PRODUCT_SETTINGS,
            'data' => array_merge([
                'weight_unit' => 'kg',
                'dimension_unit' => 'cm',
                'is_enabled_reviews' => true,
                'is_enabled_star_ratings' => true,
                'low_stock_threshold' => 0,
            ], $overrides),
        ];
    }

    /**
     * Review settings read their defaults when the store never saved them.
     *
     * @return void
     * @since 1.1.0
     */
    public function test_review_settings_have_defaults(): void
    {
        $payload = $this->assert_api_success($this->request('GET', 'settings/' . OptionKeys::PRODUCT_SETTINGS));

        $this->assertSame(ReviewPermission::VERIFIED_BUYERS, $payload['data']['review_permission']);
        $this->assertSame(ReviewModeration::MANUAL, $payload['data']['review_moderation']);
    }

    /**
     * Valid review settings are stored and read back.
     *
     * @return void
     * @since 1.1.0
     */
    public function test_valid_review_settings_are_saved(): void
    {
        $response = $this->request('PUT', 'settings', $this->product_payload([
            'review_permission' => ReviewPermission::LOGGED_IN,
            'review_moderation' => ReviewModeration::AUTO,
        ]));

        $payload = $this->assert_api_success($response);
        $this->assertSame(ReviewPermission::LOGGED_IN, $payload['data']['review_permission']);
        $this->assertSame(ReviewModeration::AUTO, $payload['data']['review_moderation']);

        $read = $this->assert_api_success($this->request('GET', 'settings/' . OptionKeys::PRODUCT_SETTINGS));
        $this->assertSame(ReviewPermission::LOGGED_IN, $read['data']['review_permission']);
        $this->assertSame(ReviewModeration::AUTO, $read['data']['review_moderation']);
    }

    /**
     * An unknown permission value, the removed `anyone` included, is refused and the stored value stays.
     *
     * @return void
     * @since 1.1.0
     */
    public function test_unknown_review_permission_returns_422_and_keeps_value(): void
    {
        $this->assert_api_success($this->request('PUT', 'settings', $this->product_payload([
            'review_permission' => ReviewPermission::VERIFIED_BUYERS,
        ])));

        foreach (['everyone', 'anyone'] as $value) {
            $response = $this->request('PUT', 'settings', $this->product_payload([
                'review_permission' => $value,
            ]));
            $this->assert_validation_error($response);
        }

        $read = $this->assert_api_success($this->request('GET', 'settings/' . OptionKeys::PRODUCT_SETTINGS));
        $this->assertSame(ReviewPermission::VERIFIED_BUYERS, $read['data']['review_permission']);
    }

    /**
     * An unknown moderation value is refused.
     *
     * @return void
     * @since 1.1.0
     */
    public function test_unknown_review_moderation_returns_422(): void
    {
        $response = $this->request('PUT', 'settings', $this->product_payload([
            'review_moderation' => 'maybe',
        ]));

        $this->assert_validation_error($response);
    }

    /**
     * The existing review switches keep their meaning and stored values.
     *
     * @return void
     * @since 1.1.0
     */
    public function test_existing_review_switches_are_unchanged(): void
    {
        $this->assert_api_success($this->request('PUT', 'settings', $this->product_payload([
            'is_enabled_reviews' => false,
            'is_enabled_star_ratings' => false,
        ])));

        $read = $this->assert_api_success($this->request('GET', 'settings/' . OptionKeys::PRODUCT_SETTINGS));
        $this->assertFalse($read['data']['is_enabled_reviews']);
        $this->assertFalse($read['data']['is_enabled_star_ratings']);
    }

    /**
     * The admin form does not send the old star ratings switch, so a save without it passes and keeps the stored value.
     *
     * @return void
     * @since 1.1.0
     */
    public function test_save_without_star_ratings_switch_keeps_stored_value(): void
    {
        $this->assert_api_success($this->request('PUT', 'settings', $this->product_payload(['is_enabled_star_ratings' => true])));

        $payload = $this->product_payload(['is_enabled_reviews' => false]);
        unset($payload['data']['is_enabled_star_ratings']);
        $saved = $this->assert_api_success($this->request('PUT', 'settings', $payload));

        $this->assertFalse($saved['data']['is_enabled_reviews']);
        $this->assertTrue($saved['data']['is_enabled_star_ratings']);
    }
}
