<?php

namespace Kirki\Ecommerce\App\Services;

defined('ABSPATH') || exit;

use Kirki\Ecommerce\App\Models\ReviewReply;
use Kirki\Ecommerce\Framework\Exceptions\NotFoundException;
use Kirki\Ecommerce\Framework\Http\Response;

use function Kirki\Ecommerce\Framework\throw_if;

/**
 * Stores, changes and removes the store replies to product reviews.
 *
 * This service only talks to the database. The action that calls it fires the developer hook.
 *
 * @since 1.0.4
 */
class ReviewReplyService
{
    /**
     * Find a reply of a review.
     *
     * A reply of another review answers the same 404 as a missing one.
     *
     * @since 1.0.4
     *
     * @param int $review_id Review ID.
     * @param int $reply_id  Reply ID.
     * @return ReviewReply
     * @throws NotFoundException When the reply does not exist or belongs to another review.
     */
    protected function find_or_fail(int $review_id, int $reply_id)
    {
        $reply = ReviewReply::where(['id' => $reply_id, 'review_id' => $review_id])->first();

        throw_if(!$reply, __('Reply not found.', 'kirki-ecommerce'), NotFoundException::class, Response::NOT_FOUND);

        return $reply;
    }

    /**
     * Store a reply to a review.
     *
     * @since 1.0.4
     *
     * @param int    $review_id Review ID of the review that is answered.
     * @param int    $user_id   WordPress user ID of the administrator who writes the reply.
     * @param string $content   The reply text.
     * @return ReviewReply
     */
    public function create(int $review_id, int $user_id, string $content)
    {
        return ReviewReply::create([
            'review_id' => $review_id,
            'user_id' => $user_id > 0 ? $user_id : null,
            'content' => trim($content),
        ]);
    }

    /**
     * Change the text of a reply.
     *
     * @since 1.0.4
     *
     * @param int    $review_id Review ID.
     * @param int    $reply_id  Reply ID.
     * @param string $content   The new text.
     * @return ReviewReply The saved reply.
     * @throws NotFoundException When the reply does not exist or belongs to another review.
     */
    public function update(int $review_id, int $reply_id, string $content)
    {
        $reply = $this->find_or_fail($review_id, $reply_id);

        $reply->update(['content' => trim($content)]);

        return $reply;
    }

    /**
     * Delete a reply. The other replies of the review stay.
     *
     * @since 1.0.4
     *
     * @param int $review_id Review ID.
     * @param int $reply_id  Reply ID.
     * @return void
     * @throws NotFoundException When the reply does not exist or belongs to another review.
     */
    public function delete(int $review_id, int $reply_id)
    {
        $this->find_or_fail($review_id, $reply_id)->delete();
    }
}
