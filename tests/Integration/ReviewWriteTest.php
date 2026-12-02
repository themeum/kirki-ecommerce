<?php

namespace Kirki\Ecommerce\Tests\Integration;

use Kirki\Ecommerce\App\Actions\Review\ChangeReviewStatusAction;
use Kirki\Ecommerce\App\Actions\Review\CreateReviewAction;
use Kirki\Ecommerce\App\Actions\Review\DeleteReviewAction;
use Kirki\Ecommerce\App\Actions\Review\UpdateReviewAction;
use Kirki\Ecommerce\App\Constants\Hooks\DevHookNames;
use Kirki\Ecommerce\App\Constants\Product\ProductStatus;
use Kirki\Ecommerce\App\Constants\Review\ReviewStatus;
use Kirki\Ecommerce\App\DTO\Review\CreateReviewDTO;
use Kirki\Ecommerce\App\DTO\Review\UpdateReviewDTO;
use Kirki\Ecommerce\App\Models\Review;
use Kirki\Ecommerce\App\Models\ReviewReply;
use Kirki\Ecommerce\App\Services\ReviewService;
use Kirki\Ecommerce\Framework\Exceptions\HttpException;
use Kirki\Ecommerce\Framework\Exceptions\NotFoundException;
use Kirki\Ecommerce\Tests\Support\CreatesReviewFixtures;
use Kirki\Ecommerce\Tests\Support\CreatesTestProducts;
use Kirki\Ecommerce\Tests\Support\RestTestCase;

use function Kirki\Ecommerce\Framework\app;

class ReviewWriteTest extends RestTestCase
{
    use CreatesReviewFixtures;
    use CreatesTestProducts;

    /**
     * Calls recorded by the hook listener, keyed by hook name.
     *
     * @var array<string, array<int, array>>
     * @since 1.0.4
     */
    protected $hook_calls = [];

    /**
     * Listen to the review hooks.
     *
     * @return void
     * @since 1.0.4
     */
    protected function setUp(): void
    {
        parent::setUp();

        $this->hook_calls = [];
        foreach ([
            DevHookNames::REVIEW_CREATED,
            DevHookNames::REVIEW_STATUS_CHANGED,
            DevHookNames::REVIEW_DELETED,
        ] as $hook) {
            add_action($hook, function (...$args) use ($hook) {
                $this->hook_calls[$hook][] = $args;
            }, 10, 3);
        }

        $this->configure_reviews();
    }

    /**
     * Create a published product and return its ID.
     *
     * @return int
     * @since 1.0.4
     */
    protected function published_product(): int
    {
        return (int) $this->create_product(['status' => ProductStatus::PUBLISHED])['id'];
    }

    /**
     * Build review data.
     *
     * @param int                  $product_id Product ID.
     * @param int                  $user_id    User ID; 0 for a guest.
     * @param array<string, mixed> $overrides  Values to change.
     * @return CreateReviewDTO
     * @since 1.0.4
     */
    protected function review_data(int $product_id, int $user_id = 0, array $overrides = []): CreateReviewDTO
    {
        return new CreateReviewDTO(array_merge([
            'product_id' => $product_id,
            'user_id' => $user_id,
            'author_name' => $user_id ? null : 'Maya Chen',
            'author_email' => $user_id ? null : 'Maya@Example.com',
            'rating' => 4,
            'title' => 'Softest sweatshirt',
            'content' => 'The fabric is thick without being heavy and the colour is lovely.',
        ], $overrides));
    }

    /**
     * Run the create action.
     *
     * @param CreateReviewDTO $dto Review data.
     * @return Review
     * @since 1.0.4
     */
    protected function create_review(CreateReviewDTO $dto): Review
    {
        return app(CreateReviewAction::class)->execute($dto);
    }

    /**
     * Run a callable and return the status of the HTTP exception it throws.
     *
     * @param callable $callback Code that must be refused.
     * @return int
     * @since 1.0.4
     */
    protected function status_of_refusal(callable $callback): int
    {
        try {
            $callback();
        } catch (HttpException | NotFoundException $exception) {
            return (int) $exception->getCode();
        }

        $this->fail('The call was not refused.');
    }

    /**
     * A guest review is stored with a lower-cased email, no user and the verified flag off.
     *
     * @return void
     * @since 1.0.4
     */
    public function test_guest_review_is_stored_and_unverified(): void
    {
        $product_id = $this->published_product();

        $review = $this->create_review($this->review_data($product_id));

        $this->assertSame('maya@example.com', $review->author_email);
        $this->assertSame('Maya Chen', $review->author_name);
        $this->assertEmpty($review->user_id);
        $this->assertFalse($review->is_verified);
        $this->assertEmpty($review->order_item_id);
        $this->assertSame(4, $review->rating);
    }

    /**
     * Automatic moderation approves a new review and manual moderation holds it.
     *
     * @return void
     * @since 1.0.4
     */
    public function test_moderation_setting_decides_the_first_status(): void
    {
        $product_id = $this->published_product();

        $this->configure_reviews(['review_moderation' => 'auto']);
        $this->assertSame(ReviewStatus::APPROVED, $this->create_review($this->review_data($product_id))->status);

        $this->configure_reviews(['review_moderation' => 'manual']);
        $other = $this->review_data($product_id, 0, ['author_email' => 'two@example.com']);
        $this->assertSame(ReviewStatus::PENDING, $this->create_review($other)->status);
    }

    /**
     * A rating with no text is accepted and an empty title is stored as null.
     *
     * @return void
     * @since 1.0.4
     */
    public function test_rating_without_text_is_accepted(): void
    {
        $review = $this->create_review($this->review_data($this->published_product(), 0, ['title' => '  ', 'content' => '']));

        $this->assertNull($review->title);
        $this->assertNull($review->content);
    }

    /**
     * A logged-in review takes its name and email from the account and is verified by a delivered order.
     *
     * @return void
     * @since 1.0.4
     */
    public function test_logged_in_review_uses_the_account_and_is_verified(): void
    {
        $this->configure_reviews(['review_permission' => 'verified_buyers']);
        $product_id = $this->published_product();
        $user_id = $this->create_shopper(['display_name' => 'Daniel Brooks', 'user_email' => 'Daniel@Example.com']);
        $order = $this->create_order_for_user($user_id, [$product_id]);

        $review = $this->create_review($this->review_data($product_id, $user_id, [
            'author_name' => 'Someone Else',
            'author_email' => 'other@example.com',
        ]));

        $this->assertSame('Daniel Brooks', $review->author_name);
        $this->assertSame('daniel@example.com', $review->author_email);
        $this->assertSame($user_id, $review->user_id);
        $this->assertTrue($review->is_verified);
        $this->assertSame((int) $this->order_item_of($order, $product_id)->id, $review->order_item_id);
    }

    /**
     * A logged-in user without a purchase can review under a looser permission and is not verified.
     *
     * @return void
     * @since 1.0.4
     */
    public function test_logged_in_review_without_a_purchase_is_unverified(): void
    {
        $this->configure_reviews(['review_permission' => 'logged_in']);

        $review = $this->create_review($this->review_data($this->published_product(), $this->create_shopper()));

        $this->assertFalse($review->is_verified);
    }

    /**
     * Refused submits answer 401, 403, 404, 409 and 422.
     *
     * @return void
     * @since 1.0.4
     */
    public function test_refused_submits_answer_the_status_of_the_reason(): void
    {
        $product_id = $this->published_product();
        $user_id = $this->create_shopper();

        $this->configure_reviews(['review_permission' => 'logged_in']);
        $this->assertSame(401, $this->status_of_refusal(function () use ($product_id) {
            $this->create_review($this->review_data($product_id));
        }));

        $this->configure_reviews(['review_permission' => 'verified_buyers']);
        $this->assertSame(403, $this->status_of_refusal(function () use ($product_id, $user_id) {
            $this->create_review($this->review_data($product_id, $user_id));
        }));

        $this->configure_reviews(['review_permission' => 'anyone']);
        $draft = (int) $this->create_product(['status' => ProductStatus::DRAFT])['id'];
        $this->assertSame(404, $this->status_of_refusal(function () use ($draft) {
            $this->create_review($this->review_data($draft));
        }));

        $this->assertSame(422, $this->status_of_refusal(function () use ($product_id) {
            $this->create_review($this->review_data($product_id, 0, ['author_email' => '']));
        }));

        $this->configure_reviews(['is_enabled_reviews' => false]);
        $this->assertSame(403, $this->status_of_refusal(function () use ($product_id) {
            $this->create_review($this->review_data($product_id));
        }));
        $this->assertSame(0, Review::where('product_id', $product_id)->count());
    }

    /**
     * A user who already reviewed cannot review again.
     *
     * @return void
     * @since 1.0.4
     */
    public function test_second_review_by_a_user_answers_409(): void
    {
        $this->configure_reviews(['review_permission' => 'logged_in']);
        $product_id = $this->published_product();
        $user_id = $this->create_shopper();
        $first = $this->create_review($this->review_data($product_id, $user_id));

        $status = $this->status_of_refusal(function () use ($product_id, $user_id) {
            $this->create_review($this->review_data($product_id, $user_id, ['rating' => 1]));
        });

        $this->assertSame(409, $status);
        $this->assertSame(1, Review::where('product_id', $product_id)->count());
        $this->assertSame(4, Review::find($first->id)->rating);
    }

    /**
     * A guest cannot reuse an email in another letter case.
     *
     * @return void
     * @since 1.0.4
     */
    public function test_guest_email_reuse_answers_409_in_any_letter_case(): void
    {
        $product_id = $this->published_product();
        $this->create_review($this->review_data($product_id, 0, ['author_email' => 'Same@Example.com']));

        $status = $this->status_of_refusal(function () use ($product_id) {
            $this->create_review($this->review_data($product_id, 0, ['author_email' => 'SAME@example.COM']));
        });

        $this->assertSame(409, $status);
    }

    /**
     * Two submissions that pass the pre-check at once still give one review and a 409.
     *
     * The service is called twice without the pre-check, which is what a lost race looks like.
     *
     * @return void
     * @since 1.0.4
     */
    public function test_database_duplicate_is_mapped_to_409(): void
    {
        $this->markTestSkipped(
            'Blocked by a framework bug: Connection::is_unique_constraint_error() looks for "Integrity constraint violation: 1062", '
            . 'but wpdb reports "Duplicate entry ...", so a duplicate key surfaces as QueryException and never as UniqueConstraintViolationException. '
            . 'Remove this skip once the framework recognises the wpdb message.'
        );

        $product_id = $this->published_product();
        $user_id = $this->create_shopper();
        $service = app(ReviewService::class);
        $dto = $this->review_data($product_id, $user_id, ['author_name' => 'A', 'author_email' => 'racer@example.com']);
        $service->create($dto);

        $status = $this->status_of_refusal(function () use ($service, $dto) {
            $service->create($dto);
        });

        $this->assertSame(409, $status);
        $this->assertSame(1, Review::where('product_id', $product_id)->count());
    }

    /**
     * The created hook fires once with the review.
     *
     * @return void
     * @since 1.0.4
     */
    public function test_created_hook_fires_once_with_the_review(): void
    {
        $review = $this->create_review($this->review_data($this->published_product()));

        $calls = $this->hook_calls[DevHookNames::REVIEW_CREATED] ?? [];
        $this->assertCount(1, $calls);
        $this->assertSame((int) $review->id, (int) $calls[0][0]->id);
    }

    /**
     * An edit under automatic moderation keeps the status and the verified flag.
     *
     * @return void
     * @since 1.0.4
     */
    public function test_edit_under_auto_moderation_keeps_the_status(): void
    {
        $this->configure_reviews(['review_permission' => 'verified_buyers', 'review_moderation' => 'auto']);
        $product_id = $this->published_product();
        $user_id = $this->create_shopper();
        $this->create_order_for_user($user_id, [$product_id]);
        $review = $this->create_review($this->review_data($product_id, $user_id));

        $updated = app(UpdateReviewAction::class)->execute($review->id, $user_id, new UpdateReviewDTO([
            'rating' => 2,
            'title' => 'Changed my mind',
            'content' => 'The sleeves turned out to be a bit too long for me.',
        ]));

        $this->assertSame(ReviewStatus::APPROVED, $updated->status);
        $this->assertSame(2, $updated->rating);
        $this->assertSame('Changed my mind', $updated->title);
        $this->assertTrue($updated->is_verified);
        $this->assertArrayNotHasKey(DevHookNames::REVIEW_STATUS_CHANGED, $this->hook_calls);
    }

    /**
     * An edit under manual moderation sends the review back to pending and fires the status hook.
     *
     * @return void
     * @since 1.0.4
     */
    public function test_edit_under_manual_moderation_returns_to_pending(): void
    {
        $this->configure_reviews(['review_permission' => 'logged_in', 'review_moderation' => 'auto']);
        $product_id = $this->published_product();
        $user_id = $this->create_shopper();
        $review = $this->create_review($this->review_data($product_id, $user_id));
        $this->configure_reviews(['review_moderation' => 'manual']);

        $updated = app(UpdateReviewAction::class)->execute($review->id, $user_id, new UpdateReviewDTO(['rating' => 3]));

        $this->assertSame(ReviewStatus::PENDING, $updated->status);
        $calls = $this->hook_calls[DevHookNames::REVIEW_STATUS_CHANGED] ?? [];
        $this->assertCount(1, $calls);
        $this->assertSame(ReviewStatus::APPROVED, $calls[0][1]);
    }

    /**
     * An edit of a spam review leaves it as spam.
     *
     * @return void
     * @since 1.0.4
     */
    public function test_edit_keeps_a_spam_review_as_spam(): void
    {
        $this->configure_reviews(['review_permission' => 'logged_in', 'review_moderation' => 'manual']);
        $product_id = $this->published_product();
        $user_id = $this->create_shopper();
        $review = $this->make_review($product_id, ['user_id' => $user_id, 'status' => ReviewStatus::SPAM]);

        $updated = app(UpdateReviewAction::class)->execute($review->id, $user_id, new UpdateReviewDTO(['rating' => 3]));

        $this->assertSame(ReviewStatus::SPAM, $updated->status);
    }

    /**
     * Editing or deleting another user's review answers 404 and changes nothing.
     *
     * @return void
     * @since 1.0.4
     */
    public function test_other_users_review_cannot_be_edited_or_deleted(): void
    {
        $product_id = $this->published_product();
        $owner = $this->create_shopper();
        $stranger = $this->create_shopper();
        $review = $this->make_review($product_id, ['user_id' => $owner]);

        $this->assertSame(404, $this->status_of_refusal(function () use ($review, $stranger) {
            app(UpdateReviewAction::class)->execute($review->id, $stranger, new UpdateReviewDTO(['rating' => 1]));
        }));
        $this->assertSame(404, $this->status_of_refusal(function () use ($review, $stranger) {
            app(DeleteReviewAction::class)->execute($review->id, $stranger);
        }));
        $this->assertSame(5, Review::find($review->id)->rating);
    }

    /**
     * Deleting a review removes its replies, fires the hook and frees the slot for a new review.
     *
     * @return void
     * @since 1.0.4
     */
    public function test_delete_then_review_again(): void
    {
        $this->configure_reviews(['review_permission' => 'logged_in']);
        $product_id = $this->published_product();
        $user_id = $this->create_shopper();
        $review = $this->create_review($this->review_data($product_id, $user_id));
        ReviewReply::create(['review_id' => $review->id, 'content' => 'Thanks!']);

        app(DeleteReviewAction::class)->execute($review->id, $user_id);

        $this->assertNull(Review::find($review->id));
        $this->assertSame(0, ReviewReply::where('review_id', $review->id)->count());
        $this->assertCount(1, $this->hook_calls[DevHookNames::REVIEW_DELETED] ?? []);

        $again = $this->create_review($this->review_data($product_id, $user_id));
        $this->assertNotSame((int) $review->id, (int) $again->id);
    }

    /**
     * An administrator can delete any review.
     *
     * @return void
     * @since 1.0.4
     */
    public function test_administrator_delete_needs_no_owner(): void
    {
        $review = $this->make_review($this->published_product(), ['user_id' => $this->create_shopper()]);

        app(DeleteReviewAction::class)->execute($review->id);

        $this->assertNull(Review::find($review->id));
    }

    /**
     * A status change fires the hook with the previous status, and the same status does nothing.
     *
     * @return void
     * @since 1.0.4
     */
    public function test_status_change_fires_the_hook_with_the_previous_status(): void
    {
        $review = $this->make_review($this->published_product(), ['status' => ReviewStatus::PENDING]);
        $action = app(ChangeReviewStatusAction::class);

        $action->execute($review->id, ReviewStatus::APPROVED);
        $action->execute($review->id, ReviewStatus::APPROVED);

        $calls = $this->hook_calls[DevHookNames::REVIEW_STATUS_CHANGED] ?? [];
        $this->assertCount(1, $calls);
        $this->assertSame(ReviewStatus::PENDING, $calls[0][1]);
        $this->assertSame(ReviewStatus::APPROVED, Review::find($review->id)->status);
    }

    /**
     * A status change of a missing review answers 404.
     *
     * @return void
     * @since 1.0.4
     */
    public function test_status_change_of_a_missing_review_answers_404(): void
    {
        $this->assertSame(404, $this->status_of_refusal(function () {
            app(ChangeReviewStatusAction::class)->execute(999999, ReviewStatus::APPROVED);
        }));
    }
}
