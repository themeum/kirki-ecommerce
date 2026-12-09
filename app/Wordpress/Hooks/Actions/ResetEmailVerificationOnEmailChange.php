<?php

namespace Kirki\Ecommerce\App\Wordpress\Hooks\Actions;

defined('ABSPATH') || exit;

use Kirki\Ecommerce\App\Constants\Hooks\WPHookNames;
use Kirki\Ecommerce\Framework\Wordpress\Constants\HookTypes;
use Kirki\Ecommerce\Framework\Wordpress\BaseHook;

use function Kirki\Ecommerce\Framework\user;

/**
 * Cancels a pending email verification when a WordPress user's email changes.
 *
 * A verification link proves one address. Once the address changes, the old link and the
 * verified state no longer prove the new address, so a guest order merge cannot run for it.
 *
 * @since 1.0.4
 */
class ResetEmailVerificationOnEmailChange extends BaseHook
{
    /**
     * @inheritDoc
     *
     * @since 1.0.4
     */
    public function get_name()
    {
        return WPHookNames::PROFILE_UPDATE;
    }

    /**
     * @inheritDoc
     *
     * @since 1.0.4
     */
    public function get_type()
    {
        return HookTypes::ACTION;
    }

    /**
     * @inheritDoc
     *
     * @since 1.0.4
     */
    public function get_args_count()
    {
        return 2;
    }

    /**
     * Delete the pending verification token and mark the email as unverified when the email changed.
     *
     * Runs on the `profile_update` action, which fires with the user's ID and their previous
     * data. Does nothing when the email is unchanged.
     *
     * @since 1.0.4
     *
     * @param mixed ...$args Hook arguments: the user ID and their old \WP_User data.
     * @return void
     */
    public function handle(...$args)
    {
        [$user_id, $old_user_data] = $args;

        $user = user($user_id);

        if (empty($user->get_id()) || ($user->get_email() === $old_user_data->user_email)) {
            return;
        }

        $user->clear_email_verification_token();

        if ($user->email_verified()) {
            $user->mark_email_as_unverified();
        }
    }
}
