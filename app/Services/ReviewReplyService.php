<?php

namespace Kirki\Ecommerce\App\Services;

defined('ABSPATH') || exit;

use Kirki\Ecommerce\App\Models\ReviewReply;
use Kirki\Ecommerce\Framework\Exceptions\NotFoundException;
use Kirki\Ecommerce\Framework\Http\Response;

use function Kirki\Ecommerce\Framework\throw_if;

/**
 * Stores and removes the store reply of a product review.
 *
 * A review has at most one reply. This service only talks to the database. The action that calls it fires the
 * developer hook.
 *
 * @since 1.1.0
 */
class ReviewReplyService
{
    /**
     * Find the reply of a review, which is its oldest reply when old data holds more than one.
     *
     * @since 1.1.0
     *
     * @param int $review_id Review ID.
     * @return ReviewReply|null
     */
    public function find_for_review(int $review_id)
    {
        return ReviewReply::where('review_id', $review_id)->order_by('id', 'asc')->first();
    }

    /**
     * Write the reply of a review: create it when the review has none, or replace its text.
     *
     * @since 1.1.0
     *
     * @param int    $review_id Review ID of the review that is answered.
     * @param int    $user_id   WordPress user ID of the administrator who writes the reply.
     * @param string $content   The reply text.
     * @return array{0: ReviewReply, 1: bool} The reply, and whether it was created.
     */
    public function upsert(int $review_id, int $user_id, string $content)
    {
        $values = [
            'user_id' => $user_id > 0 ? $user_id : null,
            'content' => trim($content),
        ];

        $reply = $this->find_for_review($review_id);

        if ($reply) {
            $reply->update($values);

            return [$reply, false];
        }

        return [ReviewReply::create(array_merge(['review_id' => $review_id], $values)), true];
    }

    /**
     * Delete the reply of a review.
     *
     * @since 1.1.0
     *
     * @param int $review_id Review ID.
     * @return void
     * @throws NotFoundException When the review has no reply.
     */
    public function delete_for_review(int $review_id)
    {
        $reply = $this->find_for_review($review_id);

        throw_if(!$reply, __('Reply not found.', 'kirki-ecommerce'), NotFoundException::class, Response::NOT_FOUND);

        $reply->delete();
    }
}
