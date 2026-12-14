<?php

namespace Kirki\Ecommerce\Tests\Integration;

use Kirki\Ecommerce\App\Models\Order;
use Kirki\Ecommerce\App\Wordpress\User;
use Kirki\Ecommerce\Tests\Support\RestTestCase;

class EmailVerificationTest extends RestTestCase
{
    /**
     * A verification link that was sent before an email change cannot verify
     * the new address, so the guest orders of another buyer stay unattached.
     *
     * @return void
     * @since 1.0.4
     */
    public function test_pending_link_cannot_claim_guest_orders_after_email_change(): void
    {
        $victim_email = $this->unique_email();
        $user = $this->create_unverified_user($this->unique_email());
        $victim_order = $this->create_guest_order($victim_email);

        $token = $user->generate_verification_token();

        $this->change_email($user, $victim_email);

        $this->assertFalse($user->verify_email_by_token($token));
        $this->assertFalse($user->email_verified());
        $this->assertEmpty(Order::find($victim_order->id)->customer_id);
    }

    /**
     * An email change deletes the pending token and its time stamps.
     *
     * @return void
     * @since 1.0.4
     */
    public function test_email_change_clears_the_pending_token(): void
    {
        $user = $this->create_unverified_user($this->unique_email());
        $user->generate_verification_token();

        $this->change_email($user, $this->unique_email());

        $this->assertEmpty($user->get_email_verification_token());
        $this->assertEmpty($user->get_email_verification_sent_at());
        $this->assertTrue($user->is_email_verification_expired());
    }

    /**
     * A verified user who changes the email must verify the new address.
     *
     * @return void
     * @since 1.0.4
     */
    public function test_verified_user_becomes_unverified_after_email_change(): void
    {
        $user = $this->create_unverified_user($this->unique_email());
        $user->mark_email_as_verified();
        $this->assertTrue($user->email_verified());

        $this->change_email($user, $this->unique_email());

        $this->assertFalse($user->email_verified());
    }

    /**
     * A profile update that keeps the same email changes neither the pending
     * token nor the verified state.
     *
     * @return void
     * @since 1.0.4
     */
    public function test_profile_update_without_email_change_keeps_verification_state(): void
    {
        $email = $this->unique_email();
        $pending_user = $this->create_unverified_user($email);
        $token = $pending_user->generate_verification_token();

        wp_update_user(['ID' => $pending_user->get_id(), 'first_name' => 'Changed']);

        $this->assertSame($token, $pending_user->get_email_verification_token());

        $verified_user = $this->create_unverified_user($this->unique_email());
        $verified_user->mark_email_as_verified();

        wp_update_user(['ID' => $verified_user->get_id(), 'first_name' => 'Changed']);

        $this->assertTrue($verified_user->email_verified());
    }

    /**
     * After an email change the user verifies the new address with a new link,
     * and the guest orders placed with that address attach to the user.
     *
     * @return void
     * @since 1.0.4
     */
    public function test_new_link_after_email_change_verifies_and_merges_orders(): void
    {
        $new_email = $this->unique_email();
        $user = $this->create_unverified_user($this->unique_email());
        $order = $this->create_guest_order($new_email);

        $user->generate_verification_token();
        $this->change_email($user, $new_email);

        $new_token = $user->generate_verification_token();

        $this->assertTrue($user->verify_email_by_token($new_token));
        $this->assertTrue($user->email_verified());
        $this->assertNotEmpty(Order::find($order->id)->customer_id);
    }

    /**
     * A token is accepted only for the address it was sent to, even when the
     * email changes without the profile_update hook running (a direct write).
     *
     * @return void
     * @since 1.0.4
     */
    public function test_token_is_rejected_when_the_email_changed_without_the_reset_hook(): void
    {
        $victim_email = $this->unique_email();
        $user = $this->create_unverified_user($this->unique_email());
        $victim_order = $this->create_guest_order($victim_email);

        $token = $user->generate_verification_token();

        global $wpdb;
        $wpdb->update($wpdb->users, ['user_email' => $victim_email], ['ID' => $user->get_id()]);
        clean_user_cache($user->get_id());
        $user = new User($user->get_id());

        $this->assertSame($victim_email, $user->get_email());
        $this->assertFalse($user->verify_email_by_token($token));
        $this->assertFalse($user->email_verified());
        $this->assertEmpty(Order::find($victim_order->id)->customer_id);
    }

    /**
     * A token that has no recorded address, such as a link sent before the
     * address was recorded, is rejected.
     *
     * @return void
     * @since 1.0.4
     */
    public function test_token_without_a_recorded_address_is_rejected(): void
    {
        $user = $this->create_unverified_user($this->unique_email());
        $token = $user->generate_verification_token();

        delete_user_meta($user->get_id(), User::META_EMAIL_VERIFICATION_EMAIL);

        $this->assertFalse($user->verify_email_by_token($token));
        $this->assertFalse($user->email_verified());
    }

    /**
     * A change of letter case only does not break a valid link.
     *
     * @return void
     * @since 1.0.4
     */
    public function test_token_still_verifies_when_only_the_letter_case_of_the_email_differs(): void
    {
        $user = $this->create_unverified_user($this->unique_email());
        $token = $user->generate_verification_token();

        update_user_meta($user->get_id(), User::META_EMAIL_VERIFICATION_EMAIL, strtoupper($user->get_email()));

        $this->assertTrue($user->verify_email_by_token($token));
    }

    /**
     * The recorded address is the email at the time the token was made, and it
     * is deleted with the token.
     *
     * @return void
     * @since 1.0.4
     */
    public function test_recorded_address_is_the_current_email_and_is_cleared_with_the_token(): void
    {
        $email = $this->unique_email();
        $user = $this->create_unverified_user($email);

        $user->generate_verification_token();
        $this->assertSame($email, $user->get_email_verification_email());

        $user->clear_email_verification_token();
        $this->assertEmpty($user->get_email_verification_email());
    }

    /**
     * Build an email address that no other test has used.
     *
     * @return string
     * @since 1.0.4
     */
    protected function unique_email(): string
    {
        return 'verify-' . strtolower(wp_generate_password(10, false)) . '@example.com';
    }

    /**
     * Create a customer-role WordPress user whose email is not verified.
     *
     * @param string $email User email.
     *
     * @return User
     * @since 1.0.4
     */
    protected function create_unverified_user(string $email): User
    {
        $user_id = (int) static::factory()->user->create(['user_email' => $email]);

        return new User($user_id);
    }

    /**
     * Change a user's email the way the core REST API does, through wp_update_user().
     *
     * @param User   $user  User to change.
     * @param string $email New email.
     *
     * @return void
     * @since 1.0.4
     */
    protected function change_email(User $user, string $email): void
    {
        wp_update_user(['ID' => $user->get_id(), 'user_email' => $email]);
    }

    /**
     * Create an order placed as a guest under the given email.
     *
     * @param string $email Email the order was placed with.
     *
     * @return Order
     * @since 1.0.4
     */
    protected function create_guest_order(string $email): Order
    {
        return Order::create([
            'customer_email' => $email,
            'currency_code' => 'USD',
            'base_currency_code' => 'USD',
        ]);
    }
}
