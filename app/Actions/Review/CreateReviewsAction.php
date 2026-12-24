<?php

namespace Kirki\Ecommerce\App\Actions\Review;

defined('ABSPATH') || exit;

use Kirki\Ecommerce\App\Constants\Hooks\DevHookNames;
use Kirki\Ecommerce\App\DTO\Review\CreateReviewDTO;
use Kirki\Ecommerce\App\Models\Review;
use Kirki\Ecommerce\App\Services\ReviewEligibilityService;
use Kirki\Ecommerce\App\Services\ReviewService;
use Kirki\Ecommerce\Framework\Exceptions\HttpException;
use Kirki\Ecommerce\Framework\Supports\Facades\DB;
use Kirki\Ecommerce\Framework\Wordpress\ActionHook;
use Throwable;

use function Kirki\Ecommerce\Framework\user;

/**
 * Writes the reviews of a logged-in customer, one per product, all or none.
 *
 * @since 1.1.0
 */
class CreateReviewsAction
{
    /** @var ReviewEligibilityService */
    protected $eligibility_service;

    /** @var ReviewService */
    protected $review_service;

    /**
     * Set up the action.
     *
     * @since 1.1.0
     *
     * @param ReviewEligibilityService $eligibility_service Decides who may review and finds the verified purchase.
     * @param ReviewService            $review_service      Stores the reviews.
     */
    public function __construct(ReviewEligibilityService $eligibility_service, ReviewService $review_service)
    {
        $this->eligibility_service = $eligibility_service;
        $this->review_service = $review_service;
    }

    /**
     * Write one review for each entry in one transaction, then fire the created hook for each.
     *
     * Each entry passes the eligibility rule on its own. The author name and email come from the account,
     * and a verified entry links to the most recent delivered order item of its product. When one entry
     * fails, nothing is stored.
     *
     * @since 1.1.0
     *
     * @param int               $user_id WordPress user ID of the logged-in customer.
     * @param CreateReviewDTO[] $entries Entries with `product_id`, `rating`, `title` and `content`.
     * @return Review[]
     * @throws HttpException When an entry is refused (401, 403, 404, 409).
     * @throws Throwable     When a database error rolls the transaction back.
     */
    public function execute(int $user_id, array $entries)
    {
        $account = user($user_id);
        $author_name = $account->get_display_name() ?: $account->get_username();
        $author_email = $account->get_email();

        DB::begin_transaction();

        try {
            $reviews = [];

            foreach ($entries as $entry) {
                $eligibility = $this->eligibility_service->check((int) $entry->product_id, $user_id);
                $this->eligibility_service->assert_can_review($eligibility);

                $entry->user_id = $user_id;
                $entry->author_name = $author_name;
                $entry->author_email = $author_email;
                $entry->order_item_id = $eligibility->order_item_id;

                $reviews[] = $this->review_service->create($entry, $eligibility->would_be_verified);
            }

            DB::commit();
        } catch (Throwable $exception) {
            DB::rollback();

            throw $exception;
        }

        foreach ($reviews as $review) {
            ActionHook::fire(DevHookNames::REVIEW_CREATED, $review);
        }

        return $reviews;
    }
}
