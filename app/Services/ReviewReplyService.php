<?php

namespace Kirki\Ecommerce\App\Services;

defined('ABSPATH') || exit;

use Kirki\Ecommerce\App\Constants\Review\ReviewReplyAuthor;
use Kirki\Ecommerce\App\Models\ReviewReply;
use Kirki\Ecommerce\Framework\Exceptions\NotFoundException;
use Kirki\Ecommerce\Framework\Http\Response;

use function Kirki\Ecommerce\Framework\throw_if;

/**
 * Stores, changes and removes the replies to product reviews, from the store or from the review author.
 *
 * This service only talks to the database. The action that calls it fires the developer hook.
 *
 * @since 1.1.0
 */
class ReviewReplyService
{
    /**
     * Find a reply of a review.
     *
     * A reply of another review, or of another author type when one is given, answers the same 404 as a missing one.
     *
     * @since 1.1.0
     *
     * @param int         $review_id   Review ID.
     * @param int         $reply_id    Reply ID.
     * @param string|null $author_type A ReviewReplyAuthor value the reply must have; null takes any.
     * @return ReviewReply
     * @throws NotFoundException When the reply does not exist, belongs to another review, or has another author type.
     */
    protected function find_or_fail(int $review_id, int $reply_id, ?string $author_type = null)
    {
        $where = ['id' => $reply_id, 'review_id' => $review_id];

        if ($author_type !== null) {
            $where['author_type'] = $author_type;
        }

        $reply = ReviewReply::where($where)->first();

        throw_if(!$reply, __('Reply not found.', 'kirki-ecommerce'), NotFoundException::class, Response::NOT_FOUND);

        return $reply;
    }

    /**
     * Store a reply to a review.
     *
     * @since 1.1.0
     *
     * @param int    $review_id   Review ID of the review that is answered.
     * @param int    $user_id     WordPress user ID of the user who writes the reply.
     * @param string $content     The reply text.
     * @param string $author_type A ReviewReplyAuthor value.
     * @return ReviewReply
     */
    public function create(int $review_id, int $user_id, string $content, string $author_type = ReviewReplyAuthor::STORE)
    {
        return ReviewReply::create([
            'review_id' => $review_id,
            'user_id' => $user_id > 0 ? $user_id : null,
            'author_type' => $author_type,
            'content' => trim($content),
        ]);
    }

    /**
     * Change the text of a reply. Each author changes only the replies of its own author type.
     *
     * @since 1.1.0
     *
     * @param int    $review_id   Review ID.
     * @param int    $reply_id    Reply ID.
     * @param string $content     The new text.
     * @param string $author_type A ReviewReplyAuthor value the reply must have.
     * @return ReviewReply The saved reply.
     * @throws NotFoundException When the reply does not exist, belongs to another review, or has another author type.
     */
    public function update(int $review_id, int $reply_id, string $content, string $author_type = ReviewReplyAuthor::STORE)
    {
        $reply = $this->find_or_fail($review_id, $reply_id, $author_type);

        $reply->update(['content' => trim($content)]);

        return $reply;
    }

    /**
     * Delete a reply. The other replies of the review stay.
     *
     * @since 1.1.0
     *
     * @param int         $review_id   Review ID.
     * @param int         $reply_id    Reply ID.
     * @param string|null $author_type A ReviewReplyAuthor value the reply must have; null (an administrator) takes any.
     * @return void
     * @throws NotFoundException When the reply does not exist, belongs to another review, or has another author type.
     */
    public function delete(int $review_id, int $reply_id, ?string $author_type = null)
    {
        $this->find_or_fail($review_id, $reply_id, $author_type)->delete();
    }
}
