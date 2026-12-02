<?php

namespace Kirki\Ecommerce\App\Actions\Review;

defined('ABSPATH') || exit;

use Kirki\Ecommerce\App\Constants\Hooks\DevHookNames;
use Kirki\Ecommerce\App\DTO\Review\CreateReviewDTO;
use Kirki\Ecommerce\App\Models\Review;
use Kirki\Ecommerce\App\Services\ReviewEligibilityService;
use Kirki\Ecommerce\App\Services\ReviewService;
use Kirki\Ecommerce\Framework\Exceptions\HttpException;
use Kirki\Ecommerce\Framework\Http\Response;
use Kirki\Ecommerce\Framework\Wordpress\ActionHook;

use function Kirki\Ecommerce\Framework\throw_if;
use function Kirki\Ecommerce\Framework\user;

/**
 * Writes one product review after the visitor passes the eligibility rule.
 *
 * @since 1.0.4
 */
class CreateReviewAction
{
    /** @var ReviewEligibilityService */
    protected $eligibility_service;

    /** @var ReviewService */
    protected $review_service;

    /**
     * Set up the action.
     *
     * @since 1.0.4
     *
     * @param ReviewEligibilityService $eligibility_service Decides who may review.
     * @param ReviewService            $review_service      Stores the review.
     */
    public function __construct(ReviewEligibilityService $eligibility_service, ReviewService $review_service)
    {
        $this->eligibility_service = $eligibility_service;
        $this->review_service = $review_service;
    }

    /**
     * Write a review for a product and fire the created hook.
     *
     * @since 1.0.4
     *
     * @param CreateReviewDTO $dto Review data.
     * @return Review
     * @throws HttpException When the visitor cannot review (401, 403, 404, 409) or a guest sends no name or email (422).
     */
    public function execute(CreateReviewDTO $dto)
    {
        $review = $this->create($dto);

        ActionHook::fire(DevHookNames::REVIEW_CREATED, $review);

        return $review;
    }

    /**
     * Write a review for a product without firing the created hook.
     *
     * A logged-in user's name and email come from the account. The review is verified when the user has a
     * delivered purchase of the product. A caller that writes several reviews in one transaction fires the
     * hook itself after the commit.
     *
     * @since 1.0.4
     *
     * @param CreateReviewDTO $dto Review data.
     * @return Review
     * @throws HttpException When the visitor cannot review (401, 403, 404, 409) or a guest sends no name or email (422).
     */
    public function create(CreateReviewDTO $dto)
    {
        $eligibility = $this->eligibility_service->check((int) $dto->product_id, (int) $dto->user_id);
        $this->eligibility_service->assert_can_review($eligibility);

        $this->resolve_author($dto);

        throw_if(
            $this->review_service->email_has_reviewed((int) $dto->product_id, (string) $dto->author_email),
            __('You have already reviewed this product.', 'kirki-ecommerce'),
            HttpException::class,
            Response::CONFLICT
        );

        $order_item_id = $dto->order_item_id ?: $eligibility->order_item_id;
        $dto->order_item_id = $order_item_id ? (int) $order_item_id : null;

        return $this->review_service->create($dto, $eligibility->would_be_verified || !empty($dto->order_item_id));
    }

    /**
     * Fill the author name and email: from the account for a user, from the request for a guest.
     *
     * @since 1.0.4
     *
     * @param CreateReviewDTO $dto Review data being completed.
     * @return void
     * @throws HttpException When a guest sends no name or no email.
     */
    protected function resolve_author(CreateReviewDTO $dto)
    {
        if ($dto->user_id > 0) {
            $account = user((int) $dto->user_id);
            $dto->author_name = $account->get_display_name() ?: $account->get_username();
            $dto->author_email = $account->get_email();

            return;
        }

        throw_if(
            trim((string) $dto->author_name) === '' || trim((string) $dto->author_email) === '',
            __('Name and email are required.', 'kirki-ecommerce'),
            HttpException::class,
            Response::UNPROCESSABLE_ENTITY
        );
    }
}
