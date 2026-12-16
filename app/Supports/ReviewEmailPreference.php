<?php

namespace Kirki\Ecommerce\App\Supports;

defined('ABSPATH') || exit;

use Kirki\Ecommerce\App\Wordpress\User;
use Kirki\Ecommerce\Framework\Route;

/**
 * Signed links that let a customer stop and start the review request emails without a login.
 *
 * @since 1.1.0
 */
class ReviewEmailPreference
{
    /**
     * Get the address of the page where a customer stops or starts the emails.
     *
     * @since 1.1.0
     *
     * @param int $user_id WordPress user ID.
     * @return string
     */
    public static function get_url(int $user_id)
    {
        return Route::site_url('review_emails', ['id' => $user_id, 'token' => static::sign($user_id)]);
    }

    /**
     * Find the user of a link.
     *
     * @since 1.1.0
     *
     * @param int    $user_id WordPress user ID from the link.
     * @param string $token   Signature from the link.
     * @return User|null Null when the signature is wrong or the user does not exist.
     */
    public static function find_user(int $user_id, string $token)
    {
        if (!hash_equals(static::sign($user_id), $token)) {
            return null;
        }

        $user = new User($user_id);

        return $user->get_id() ? $user : null;
    }

    /**
     * Sign a user ID for this purpose only.
     *
     * @since 1.1.0
     *
     * @param int $user_id WordPress user ID.
     * @return string
     */
    protected static function sign(int $user_id)
    {
        return wp_hash('kecom_review_emails|' . $user_id);
    }
}
